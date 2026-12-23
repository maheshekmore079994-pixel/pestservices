<?php

namespace Tests\Feature\Inventory;

use App\Domain\Inventory\Actions\RecordStockMovement;
use App\Models\AuditEvent;
use App\Models\BarcodeToken;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InventoryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_owner_sees_scoped_catalogue_balances_expiry_and_movements(): void
    {
        [$user, $organization, $branch] = $this->member('owner');
        $warehouse = $this->location($organization, $branch);
        $product = $this->product($organization);
        $batch = $this->batch($organization, $product, ['expires_on' => today()->addDays(20)]);
        $this->receipt($user, $organization, $product, $batch, $warehouse, '5.25', 'seed-receipt');

        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $otherProduct = $this->product($other, ['sku' => 'OTHER-1', 'name' => 'Hidden product']);
        $this->batch($other, $otherProduct);

        $this->actingAs($user)
            ->get(route('inventory.index', ['search' => 'Gel', 'expiry' => 'expiring_30']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/index', false)
                ->has('products.data', 1)
                ->where('products.data.0.id', $product->id)
                ->where('products.data.0.totalQuantity', '5.2500')
                ->where('products.data.0.batches.0.lotNumber', $batch->lot_number)
                ->where('products.data.0.batches.0.quantity', '5.2500')
                ->where('metrics.expiringIn30Days', 1)
                ->where('filters.search', 'Gel')
                ->where('permissions.receive', true));

        $this->actingAs($user)
            ->get(route('inventory.movements.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/movements', false)
                ->has('movements.data', 1)
                ->where('movements.data.0.type', 'receipt')
                ->where('movements.data.0.product.sku', $product->sku));
    }

    public function test_stock_filter_hides_products_with_nothing_on_hand(): void
    {
        [$user, $organization, $branch] = $this->member('owner');
        $warehouse = $this->location($organization, $branch);
        $stocked = $this->product($organization);
        $batch = $this->batch($organization, $stocked);
        $this->receipt($user, $organization, $stocked, $batch, $warehouse, '2', 'stocked-receipt');
        $legacy = $this->product($organization, ['sku' => 'LEGACY-001', 'name' => 'Old workbook item']);

        $this->actingAs($user)
            ->get(route('inventory.index', ['stock' => 'in_stock']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/index', false)
                ->has('products.data', 1)
                ->where('products.data.0.id', $stocked->id)
                ->where('filters.stock', 'in_stock'));

        $this->actingAs($user)
            ->get(route('inventory.index', ['stock' => 'empty']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.id', $legacy->id));
    }

    public function test_permissions_are_deny_by_default(): void
    {
        [$user] = $this->member('auditor', []);

        $this->actingAs($user)->get(route('inventory.index'))->assertForbidden();
        $this->actingAs($user)->post(route('inventory.products.store'), $this->validProductPayload())->assertForbidden();
    }

    public function test_explicit_view_permission_does_not_grant_mutation(): void
    {
        [$user] = $this->member('auditor', ['inventory.view']);

        $this->actingAs($user)->get(route('inventory.index'))->assertOk();
        $this->actingAs($user)->post(route('inventory.products.store'), $this->validProductPayload())->assertForbidden();
    }

    public function test_owner_can_create_product_and_location_with_audit_events(): void
    {
        [$user, $organization, $branch] = $this->member('owner');

        $this->actingAs($user)
            ->post(route('inventory.products.store'), $this->validProductPayload(['sku' => ' gel-200 ']))
            ->assertRedirect(route('inventory.index'));
        $this->actingAs($user)
            ->post(route('inventory.locations.store'), [
                'branch_id' => $branch->id,
                'type' => 'warehouse',
                'code' => ' main ',
                'name' => 'Main Warehouse',
            ])->assertRedirect(route('inventory.index'));

        $this->assertDatabaseHas('products', ['organization_id' => $organization->id, 'sku' => 'GEL-200']);
        $this->assertDatabaseHas('stock_locations', ['organization_id' => $organization->id, 'code' => 'MAIN']);
        $this->assertDatabaseHas('audit_events', ['organization_id' => $organization->id, 'action' => 'product.created']);
        $this->assertDatabaseHas('audit_events', ['organization_id' => $organization->id, 'action' => 'stock.location.created']);
    }

    public function test_receipt_creates_batch_movement_balance_and_is_retry_safe(): void
    {
        [$user, $organization, $branch] = $this->member('owner');
        $warehouse = $this->location($organization, $branch);
        $product = $this->product($organization);
        $payload = $this->validReceiptPayload($product, $warehouse, ['idempotency_key' => 'receipt-web-001']);

        $this->actingAs($user)->post(route('inventory.receipts.store'), $payload)->assertRedirect(route('inventory.index'));
        $this->actingAs($user)->post(route('inventory.receipts.store'), $payload)->assertRedirect(route('inventory.index'));

        $batch = ProductBatch::query()->sole();
        $this->assertSame(1, StockMovement::query()->count());
        $this->assertSame(1, StockBalance::query()->count());
        $this->assertTrue(BigDecimal::of((string) StockBalance::query()->sole()->quantity)->isEqualTo('12.5'));
        $this->assertTrue(BigDecimal::of((string) $batch->quantity_received)->isEqualTo('0'));
        $this->assertSame(1, AuditEvent::query()->where('action', 'product.batch.created')->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'stock.movement.posted')->count());
    }

    public function test_receipt_retry_with_changed_quantity_is_rejected(): void
    {
        [$user, $organization, $branch] = $this->member('owner');
        $warehouse = $this->location($organization, $branch);
        $product = $this->product($organization);
        $payload = $this->validReceiptPayload($product, $warehouse, ['idempotency_key' => 'receipt-web-002']);

        $this->actingAs($user)->post(route('inventory.receipts.store'), $payload);
        $this->actingAs($user)
            ->from(route('inventory.index'))
            ->post(route('inventory.receipts.store'), [...$payload, 'quantity' => '13'])
            ->assertRedirect(route('inventory.index'))
            ->assertSessionHasErrors('receipt');

        $this->assertSame(1, StockMovement::query()->count());
    }

    public function test_receipt_requires_expiry_and_canonical_unit(): void
    {
        [$user, $organization, $branch] = $this->member('owner');
        $warehouse = $this->location($organization, $branch);
        $product = $this->product($organization);

        $this->actingAs($user)
            ->post(route('inventory.receipts.store'), $this->validReceiptPayload($product, $warehouse, ['expires_on' => null]))
            ->assertSessionHasErrors('expires_on');
        $this->actingAs($user)
            ->post(route('inventory.receipts.store'), $this->validReceiptPayload($product, $warehouse, ['unit_code' => 'kg']))
            ->assertSessionHasErrors('unit_code');

        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_expired_stock_must_enter_quarantine_as_quarantined(): void
    {
        [$user, $organization, $branch] = $this->member('owner');
        $warehouse = $this->location($organization, $branch);
        $quarantine = $this->location($organization, $branch, ['type' => 'quarantine', 'code' => 'QUAR']);
        $product = $this->product($organization);
        $expired = ['manufactured_on' => today()->subYear()->toDateString(), 'expires_on' => today()->subDay()->toDateString()];

        $this->actingAs($user)
            ->post(route('inventory.receipts.store'), $this->validReceiptPayload($product, $warehouse, $expired))
            ->assertSessionHasErrors('expires_on');
        $this->actingAs($user)
            ->post(route('inventory.receipts.store'), $this->validReceiptPayload($product, $quarantine, [...$expired, 'batch_status' => 'quarantined', 'idempotency_key' => 'expired-quarantine']))
            ->assertRedirect(route('inventory.index'));

        $this->assertDatabaseHas('product_batches', ['status' => 'quarantined']);
        $this->assertSame($quarantine->id, StockMovement::query()->sole()->to_location_id);
    }

    public function test_foreign_and_unassigned_branch_locations_are_rejected(): void
    {
        [$user, $organization, $branch] = $this->member('storekeeper', ['inventory.view', 'inventory.receive']);
        $allowed = $this->location($organization, $branch);
        $product = $this->product($organization);
        $otherBranch = Branch::create(['organization_id' => $organization->id, 'name' => 'Other', 'code' => 'OTH']);
        $otherLocation = $this->location($organization, $otherBranch, ['code' => 'OTHER-WH']);

        $this->actingAs($user)
            ->post(route('inventory.receipts.store'), $this->validReceiptPayload($product, $otherLocation))
            ->assertSessionHasErrors('destination_location_id');

        $otherOrganization = Organization::create(['name' => 'Foreign', 'slug' => 'foreign']);
        $foreignBranch = Branch::create(['organization_id' => $otherOrganization->id, 'name' => 'Foreign', 'code' => 'FOR']);
        $foreignLocation = $this->location($otherOrganization, $foreignBranch, ['code' => 'FOREIGN-WH']);
        $this->actingAs($user)
            ->post(route('inventory.receipts.store'), $this->validReceiptPayload($product, $foreignLocation))
            ->assertSessionHasErrors('destination_location_id');

        $this->assertSame(0, StockMovement::query()->count());
        $this->assertNotSame($allowed->id, $otherLocation->id);
    }

    public function test_branch_scoped_staff_do_not_see_other_branch_batches_or_expiry_metrics(): void
    {
        [$user, $organization, $branch] = $this->member('storekeeper', ['inventory.view']);
        $allowedLocation = $this->location($organization, $branch);
        $otherBranch = Branch::create(['organization_id' => $organization->id, 'name' => 'Other', 'code' => 'OTH']);
        $otherLocation = $this->location($organization, $otherBranch, ['code' => 'OTHER-WH']);
        $product = $this->product($organization);
        $allowedBatch = $this->batch($organization, $product, ['lot_number' => 'LOT-ALLOWED', 'expires_on' => today()->addDays(10)]);
        $hiddenBatch = $this->batch($organization, $product, ['lot_number' => 'LOT-HIDDEN', 'expires_on' => today()->addDays(5)]);
        $this->receipt($user, $organization, $product, $allowedBatch, $allowedLocation, '2', 'allowed-receipt');
        $this->receipt($user, $organization, $product, $hiddenBatch, $otherLocation, '4', 'hidden-receipt');

        $this->actingAs($user)
            ->get(route('inventory.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/index', false)
                ->has('products.data', 1)
                ->has('products.data.0.batches', 1)
                ->where('products.data.0.batches.0.id', $allowedBatch->id)
                ->where('products.data.0.totalQuantity', '2.0000')
                ->where('metrics.expiringIn30Days', 1)
                ->has('options.locations', 1)
                ->where('options.locations.0.id', $allowedLocation->id));
    }

    public function test_base_unit_cannot_change_after_posting_stock(): void
    {
        [$user, $organization, $branch] = $this->member('owner');
        $warehouse = $this->location($organization, $branch);
        $product = $this->product($organization);
        $batch = $this->batch($organization, $product);
        $this->receipt($user, $organization, $product, $batch, $warehouse, '1', 'posted-before-update');

        $this->actingAs($user)
            ->put(route('inventory.products.update', $product), $this->validProductPayload(['sku' => $product->sku, 'base_unit' => 'kg']))
            ->assertStatus(409);

        $this->assertSame('g', $product->fresh()->base_unit);
    }

    public function test_barcode_lookup_is_permission_and_tenant_scoped(): void
    {
        [$owner, $organization] = $this->member('owner');
        $product = $this->product($organization);
        $batch = $this->batch($organization, $product);
        $token = BarcodeToken::create([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'code' => 'NPS-TOKEN-900',
            'quantity' => '2',
            'unit_code' => 'g',
        ]);

        $this->actingAs($owner)
            ->getJson(route('inventory.barcodes.lookup', ['code' => $token->code]))
            ->assertOk()
            ->assertJsonPath('token.product.sku', $product->sku)
            ->assertJsonPath('token.batch.lotNumber', $batch->lot_number);

        [$foreignOwner] = $this->member('owner', [], 'foreign-organization');
        $this->actingAs($foreignOwner)
            ->getJson(route('inventory.barcodes.lookup', ['code' => $token->code]))
            ->assertNotFound();
    }

    public function test_barcode_registry_is_tenant_scoped_and_administrator_only(): void
    {
        [$owner, $organization] = $this->member('owner');
        $product = $this->product($organization);
        $token = BarcodeToken::create([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'code' => 'NPS-TOKEN-901',
            'quantity' => '1',
            'unit_code' => 'g',
        ]);
        $other = Organization::create(['name' => 'Other', 'slug' => 'barcode-other']);
        $otherProduct = $this->product($other, ['sku' => 'OTHER-BARCODE']);
        BarcodeToken::create([
            'organization_id' => $other->id,
            'product_id' => $otherProduct->id,
            'code' => 'HIDDEN-TOKEN',
            'quantity' => '1',
            'unit_code' => 'g',
        ]);

        $this->actingAs($owner)
            ->get(route('inventory.barcodes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/barcodes', false)
                ->has('tokens.data', 1)
                ->where('tokens.data.0.id', $token->id));

        [$storekeeper] = $this->member(
            'inventory_storekeeper',
            ['inventory.barcodes.lookup'],
            'barcode-storekeeper',
        );
        $this->actingAs($storekeeper)
            ->get(route('inventory.barcodes.index'))
            ->assertForbidden();
    }

    /** @return array{User, Organization, Branch} */
    private function member(string $role, array $permissions = [], string $slug = 'nature-pest'): array
    {
        $organization = Organization::create(['name' => ucfirst(str_replace('-', ' ', $slug)), 'slug' => $slug]);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head Office', 'code' => 'HO']);
        $user = User::factory()->create(['email_verified_at' => now(), 'current_organization_id' => $organization->id]);
        $organization->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions)]);
        $branch->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions)]);

        return [$user, $organization, $branch];
    }

    private function product(Organization $organization, array $overrides = []): Product
    {
        return Product::create([
            'organization_id' => $organization->id,
            'sku' => 'GEL-100',
            'name' => 'Cockroach Gel',
            'type' => 'chemical',
            'base_unit' => 'g',
            'requires_batch' => true,
            'requires_expiry' => true,
            'status' => 'active',
            ...$overrides,
        ]);
    }

    private function batch(Organization $organization, Product $product, array $overrides = []): ProductBatch
    {
        return ProductBatch::create([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'lot_number' => 'LOT-GEL-100',
            'manufactured_on' => today()->subMonth(),
            'expires_on' => today()->addMonths(6),
            'status' => 'available',
            'currency' => 'INR',
            ...$overrides,
        ]);
    }

    private function location(Organization $organization, Branch $branch, array $overrides = []): StockLocation
    {
        return StockLocation::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'type' => 'warehouse',
            'code' => 'MAIN',
            'name' => 'Main Warehouse',
            'is_active' => true,
            ...$overrides,
        ]);
    }

    /** @return array<string, mixed> */
    private function validProductPayload(array $overrides = []): array
    {
        return [
            'sku' => 'GEL-100',
            'name' => 'Cockroach Gel',
            'type' => 'chemical',
            'base_unit' => 'g',
            'requires_batch' => true,
            'requires_expiry' => true,
            'status' => 'active',
            ...$overrides,
        ];
    }

    /** @return array<string, mixed> */
    private function validReceiptPayload(Product $product, StockLocation $location, array $overrides = []): array
    {
        return [
            'product_id' => $product->id,
            'destination_location_id' => $location->id,
            'lot_number' => 'LOT-WEB-001',
            'manufactured_on' => today()->subMonth()->toDateString(),
            'expires_on' => today()->addYear()->toDateString(),
            'batch_status' => 'available',
            'quantity' => '12.5000',
            'unit_code' => $product->base_unit,
            'unit_cost_minor' => 1250,
            'currency' => 'INR',
            'supplier_reference' => 'PO-1001',
            'reason' => 'Opening verified receipt',
            'idempotency_key' => 'browser-receipt-'.str()->ulid(),
            ...$overrides,
        ];
    }

    private function receipt(User $actor, Organization $organization, Product $product, ProductBatch $batch, StockLocation $location, string $quantity, string $key): StockMovement
    {
        return app(RecordStockMovement::class)->record([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'to_location_id' => $location->id,
            'movement_type' => 'receipt',
            'quantity' => $quantity,
            'unit_code' => $product->base_unit,
            'idempotency_key' => $key,
            'actor_id' => $actor->id,
            'source_type' => 'test',
            'source_id' => 'test-receipt',
        ]);
    }
}
