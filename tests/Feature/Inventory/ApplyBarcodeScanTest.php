<?php

namespace Tests\Feature\Inventory;

use App\Domain\Inventory\Actions\ApplyBarcodeScan;
use App\Models\BarcodeScanEvent;
use App\Models\BarcodeToken;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplyBarcodeScanTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $storekeeper;

    private User $technician;

    private BarcodeToken $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::create(['name' => 'Nature Pest Services', 'slug' => 'nature-pest']);
        $this->storekeeper = User::factory()->create();
        $this->technician = User::factory()->create();
        $this->organization->users()->attach($this->storekeeper, ['role' => 'inventory_manager']);
        $this->organization->users()->attach($this->technician, ['role' => 'technician']);
        $product = Product::create([
            'organization_id' => $this->organization->id,
            'sku' => 'GEL-001',
            'name' => 'Treatment Gel',
            'base_unit' => 'g',
            'requires_batch' => true,
            'requires_expiry' => true,
        ]);
        $batch = ProductBatch::create([
            'organization_id' => $this->organization->id,
            'product_id' => $product->id,
            'lot_number' => 'LOT-GEL-001',
            'expires_on' => today()->addMonths(6),
        ]);
        $this->token = BarcodeToken::create([
            'organization_id' => $this->organization->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'code' => 'NPS-TOKEN-0001',
            'quantity' => '5',
            'unit_code' => 'g',
        ]);
    }

    public function test_token_can_be_issued_and_consumed_once(): void
    {
        $issued = $this->scan('issued', 'scan-issue-1', ['assigned_to' => $this->technician->id]);
        $consumed = $this->scan('consumed', 'scan-consume-1', ['actor_id' => $this->technician->id]);

        $this->assertSame('available', $issued->from_status);
        $this->assertSame('issued', $consumed->from_status);
        $this->assertSame('consumed', $this->token->fresh()->status);
        $this->assertNotNull($this->token->fresh()->consumed_at);
        $this->assertSame(2, BarcodeScanEvent::count());
    }

    public function test_offline_retry_does_not_duplicate_scan_event(): void
    {
        $first = $this->scan('issued', 'offline-scan-1', ['assigned_to' => $this->technician->id]);
        $retry = $this->scan('issued', 'offline-scan-1', ['assigned_to' => $this->technician->id]);

        $this->assertSame($first->id, $retry->id);
        $this->assertSame(1, BarcodeScanEvent::count());
    }

    public function test_same_scan_key_with_changed_payload_is_rejected(): void
    {
        $this->scan('issued', 'offline-scan-2', ['assigned_to' => $this->technician->id]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('different scan command');

        $this->scan('voided', 'offline-scan-2');
    }

    public function test_consumed_token_cannot_be_consumed_again(): void
    {
        $this->scan('issued', 'scan-issue-2', ['assigned_to' => $this->technician->id]);
        $this->scan('consumed', 'scan-consume-2', ['actor_id' => $this->technician->id]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('is not allowed');

        $this->scan('consumed', 'scan-consume-duplicate', ['actor_id' => $this->technician->id]);
    }

    public function test_expired_batch_token_cannot_be_issued(): void
    {
        $this->token->batch()->update(['expires_on' => today()->subDay()]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('expired barcode batch');

        $this->scan('issued', 'scan-expired', ['assigned_to' => $this->technician->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function scan(string $status, string $idempotencyKey, array $overrides = []): BarcodeScanEvent
    {
        return app(ApplyBarcodeScan::class)->apply([
            'organization_id' => $this->organization->id,
            'code' => $this->token->code,
            'to_status' => $status,
            'actor_id' => $this->storekeeper->id,
            'source_type' => 'visit',
            'source_id' => 'VISIT-001',
            'idempotency_key' => $idempotencyKey,
            ...$overrides,
        ]);
    }
}
