<?php

namespace Tests\Feature;

use App\Domain\Audit\Support\LedgerIntegrity;
use App\Domain\Inventory\Actions\RecordStockMovement;
use App\Models\Organization;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LedgerIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_expected_trigger_is_installed_by_the_migration(): void
    {
        $installed = LedgerIntegrity::installedTriggerNames();

        $this->assertSame([], array_values(array_diff(LedgerIntegrity::expectedTriggerNames(), $installed)));
        $this->assertCount(
            count(LedgerIntegrity::LEDGERS) * 2
                + count(array_filter(LedgerIntegrity::LEDGERS))
                + count(LedgerIntegrity::FINANCE_PROTECTION_TRIGGERS),
            LedgerIntegrity::expectedTriggerNames(),
        );
    }

    public function test_database_rejects_raw_updates_and_deletes_on_ledger_rows(): void
    {
        [$organization, $product, $warehouse] = $this->context();
        $movement = $this->receive($organization, $product, $warehouse, '10.0000', 'receipt-1');

        try {
            DB::table('stock_movements')->where('id', $movement->id)->update(['quantity' => '999.0000']);
            $this->fail('Raw update on a ledger table was not blocked by the database.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('ledger_immutable:stock_movements', $exception->getMessage());
        }

        try {
            DB::table('audit_events')->delete();
            $this->fail('Raw delete on the audit ledger was not blocked by the database.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('ledger_immutable:audit_events', $exception->getMessage());
        }

        $this->assertTrue(BigDecimal::of((string) StockMovement::query()->findOrFail($movement->id)->quantity)->isEqualTo('10'));
    }

    public function test_database_rejects_ledger_rows_that_cross_tenant_boundaries(): void
    {
        [$organization, $product, $warehouse] = $this->context();
        $other = Organization::create(['name' => 'Other Pest Co', 'slug' => 'other-pest']);

        try {
            DB::table('stock_movements')->insert([
                'id' => (string) str()->ulid(),
                'organization_id' => $other->id,
                'product_id' => $product->id,
                'to_location_id' => $warehouse->id,
                'movement_type' => 'receipt',
                'quantity' => '1.0000',
                'unit_code' => 'ml',
                'occurred_at' => now(),
                'actor_id' => User::factory()->create()->id,
                'idempotency_key' => 'cross-tenant',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A ledger row for another organization was accepted.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('tenant_mismatch:stock_movements', $exception->getMessage());
        }

        $this->assertSame(0, StockMovement::query()->where('organization_id', $other->id)->count());
    }

    public function test_verify_command_passes_on_a_consistent_ledger_and_fails_on_balance_drift(): void
    {
        [$organization, $product, $warehouse] = $this->context();
        $this->receive($organization, $product, $warehouse, '10.0000', 'receipt-1');

        $this->artisan('naturepest:verify-integrity')->assertSuccessful();
        $this->assertSame(0, array_sum(LedgerIntegrity::violations()));

        StockBalance::query()->where('stock_location_id', $warehouse->id)->update(['quantity' => '4.0000']);

        $violations = LedgerIntegrity::violations();
        $this->assertSame(1, $violations['balance:stock_balances']);
        $this->artisan('naturepest:verify-integrity --json')
            ->expectsOutputToContain('"healthy": false')
            ->assertFailed();
    }

    public function test_verify_command_reports_missing_triggers(): void
    {
        DB::unprepared('drop trigger if exists audit_events_immutable_delete');

        $this->artisan('naturepest:verify-integrity')
            ->expectsOutputToContain('audit_events_immutable_delete')
            ->assertFailed();

        LedgerIntegrity::apply(DB::connection(), array_values(array_filter(
            LedgerIntegrity::createStatements('sqlite'),
            fn (string $statement) => str_contains($statement, 'audit_events_immutable_delete'),
        )));

        $this->artisan('naturepest:verify-integrity')->assertSuccessful();
    }

    /** @return array{0: Organization, 1: Product, 2: StockLocation} */
    private function context(): array
    {
        $organization = Organization::create(['name' => 'Nature Pest Services', 'slug' => 'nature-pest']);
        $product = Product::create([
            'organization_id' => $organization->id,
            'sku' => 'CHEM-001',
            'name' => 'Test Treatment',
            'base_unit' => 'ml',
            'requires_batch' => false,
            'requires_expiry' => false,
        ]);
        $warehouse = StockLocation::create([
            'organization_id' => $organization->id,
            'type' => 'warehouse',
            'code' => 'MAIN',
            'name' => 'Main Warehouse',
        ]);

        return [$organization, $product, $warehouse];
    }

    private function receive(Organization $organization, Product $product, StockLocation $warehouse, string $quantity, string $key): StockMovement
    {
        $actor = User::factory()->create();
        $organization->users()->attach($actor, ['role' => 'inventory_manager']);

        return app(RecordStockMovement::class)->record([
            'source_type' => 'test',
            'source_id' => 'integrity-test',
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt',
            'quantity' => $quantity,
            'unit_code' => 'ml',
            'idempotency_key' => $key,
            'actor_id' => $actor->id,
        ]);
    }
}
