<?php

namespace Tests\Feature\Inventory;

use App\Domain\Inventory\Actions\RecordStockMovement;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class RecordStockMovementTest extends TestCase
{
    use RefreshDatabase;

    private int $actorId;

    public function test_receipt_and_issue_create_a_balanced_append_only_chain(): void
    {
        [$organization, $product, $batch, $warehouse, $technician] = $this->inventoryContext();
        $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt',
            'quantity' => '10.0000',
            'unit_code' => 'ml',
            'idempotency_key' => 'receipt-001',
        ]);

        $issued = $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'from_location_id' => $warehouse->id,
            'to_location_id' => $technician->id,
            'movement_type' => 'issue',
            'quantity' => '3.5000',
            'unit_code' => 'ml',
            'idempotency_key' => 'issue-001',
        ]);

        $this->assertSame('issue', $issued->movement_type);
        $this->assertSame(2, StockMovement::count());
        $this->assertSame(2, AuditEvent::where('action', 'stock.movement.posted')->count());
        $balance = StockBalance::where('stock_location_id', $warehouse->id)->sole();
        $this->assertTrue(BigDecimal::of((string) $balance->quantity)->isEqualTo('6.5'));
    }

    public function test_retried_idempotency_key_does_not_duplicate_stock(): void
    {
        [$organization, $product, $batch, $warehouse] = $this->inventoryContext();
        $data = [
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt',
            'quantity' => '10',
            'unit_code' => 'ml',
            'idempotency_key' => 'offline-command-001',
        ];

        $first = $this->record($data);
        $retry = $this->record($data);

        $this->assertSame($first->id, $retry->id);
        $this->assertSame(1, StockMovement::count());
        $this->assertSame(1, AuditEvent::where('action', 'stock.movement.posted')->count());
    }

    public function test_expired_batch_cannot_be_issued(): void
    {
        [$organization, $product, $batch, $warehouse, $technician] = $this->inventoryContext();
        $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt',
            'quantity' => '10',
            'unit_code' => 'ml',
            'idempotency_key' => 'receipt-expired',
        ]);
        $batch->update(['expires_on' => today()->subDay()]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Expired stock cannot be issued or consumed.');

        $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'from_location_id' => $warehouse->id,
            'to_location_id' => $technician->id,
            'movement_type' => 'issue',
            'quantity' => '1',
            'unit_code' => 'ml',
            'idempotency_key' => 'issue-expired',
        ]);
    }

    public function test_issue_cannot_exceed_source_balance(): void
    {
        [$organization, $product, $batch, $warehouse, $technician] = $this->inventoryContext();
        $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt',
            'quantity' => '2',
            'unit_code' => 'ml',
            'idempotency_key' => 'receipt-low',
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Insufficient stock');

        $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'from_location_id' => $warehouse->id,
            'to_location_id' => $technician->id,
            'movement_type' => 'issue',
            'quantity' => '3',
            'unit_code' => 'ml',
            'idempotency_key' => 'issue-too-high',
        ]);
    }

    public function test_cross_organization_location_is_rejected(): void
    {
        [$organization, $product, $batch] = $this->inventoryContext();
        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $otherWarehouse = StockLocation::create([
            'organization_id' => $other->id,
            'type' => 'warehouse',
            'code' => 'OTHER',
            'name' => 'Other Warehouse',
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('another organization');

        $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $otherWarehouse->id,
            'movement_type' => 'receipt',
            'quantity' => '1',
            'unit_code' => 'ml',
            'idempotency_key' => 'cross-org',
        ]);
    }

    public function test_posted_movement_cannot_be_changed_or_deleted(): void
    {
        [$organization, $product, $batch, $warehouse] = $this->inventoryContext();
        $movement = $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt',
            'quantity' => '1',
            'unit_code' => 'ml',
            'idempotency_key' => 'immutable-001',
        ]);

        try {
            $movement->update(['quantity' => '99']);
            $this->fail('Expected stock movement update to be rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $movement->delete();
    }

    public function test_same_idempotency_key_with_changed_payload_is_rejected(): void
    {
        [$organization, $product, $batch, $warehouse] = $this->inventoryContext();
        $base = [
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt',
            'quantity' => '10',
            'unit_code' => 'ml',
            'idempotency_key' => 'same-key',
        ];
        $this->record($base);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('different stock command');

        $this->record([...$base, 'quantity' => '11']);
    }

    public function test_movement_must_use_product_base_unit(): void
    {
        [$organization, $product, $batch, $warehouse] = $this->inventoryContext();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('product base unit');

        $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt',
            'quantity' => '1',
            'unit_code' => 'kg',
            'idempotency_key' => 'wrong-unit',
        ]);
    }

    public function test_quantity_cannot_exceed_ledger_scale(): void
    {
        [$organization, $product, $batch, $warehouse] = $this->inventoryContext();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('4 decimal digits');

        $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt',
            'quantity' => '0.00004',
            'unit_code' => 'ml',
            'idempotency_key' => 'too-precise',
        ]);
    }

    public function test_required_expiry_cannot_be_missing(): void
    {
        [$organization, $product, $batch, $warehouse] = $this->inventoryContext();
        $batch->update(['expires_on' => null]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('requires a batch expiry');

        $this->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt',
            'quantity' => '1',
            'unit_code' => 'ml',
            'idempotency_key' => 'missing-expiry',
        ]);
    }

    /** @return array{Organization, Product, ProductBatch, StockLocation, StockLocation} */
    private function inventoryContext(): array
    {
        $organization = Organization::create(['name' => 'Nature Pest Services', 'slug' => 'nature-pest']);
        $actor = User::factory()->create();
        $organization->users()->attach($actor, ['role' => 'inventory_manager']);
        $this->actorId = $actor->id;
        $product = Product::create([
            'organization_id' => $organization->id,
            'sku' => 'CHEM-001',
            'name' => 'Test Treatment',
            'base_unit' => 'ml',
            'requires_batch' => true,
            'requires_expiry' => true,
        ]);
        $batch = ProductBatch::create([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'lot_number' => 'LOT-001',
            'expires_on' => today()->addMonth(),
        ]);
        $warehouse = StockLocation::create([
            'organization_id' => $organization->id,
            'type' => 'warehouse',
            'code' => 'MAIN',
            'name' => 'Main Warehouse',
        ]);
        $technician = StockLocation::create([
            'organization_id' => $organization->id,
            'type' => 'technician',
            'code' => 'TECH-001',
            'name' => 'Technician Kit',
        ]);

        return [$organization, $product, $batch, $warehouse, $technician];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function record(array $data): StockMovement
    {
        return app(RecordStockMovement::class)->record([
            'actor_id' => $this->actorId,
            'source_type' => 'test',
            'source_id' => 'inventory-test',
            ...$data,
        ]);
    }
}
