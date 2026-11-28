<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ServiceOperationsSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_foundation_tables_and_tenant_keys_exist(): void
    {
        foreach (['organizations', 'branches', 'clients', 'service_sites', 'appointments', 'appointment_status_history', 'audit_events', 'products', 'product_batches', 'stock_locations', 'stock_balances', 'stock_movements', 'barcode_tokens', 'barcode_scan_events', 'equipment_assets'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected {$table} table to exist.");
        }

        $this->assertTrue(Schema::hasColumns('clients', ['organization_id', 'code', 'status']));
        $this->assertTrue(Schema::hasColumns('appointments', ['organization_id', 'branch_id', 'service_site_id', 'status']));
        $this->assertTrue(Schema::hasColumns('audit_events', ['organization_id', 'actor_id', 'action', 'idempotency_key', 'occurred_at']));
        $this->assertTrue(Schema::hasColumns('stock_movements', ['organization_id', 'product_batch_id', 'from_location_id', 'to_location_id', 'idempotency_key']));
        $this->assertTrue(Schema::hasColumns('barcode_tokens', ['organization_id', 'product_batch_id', 'code', 'quantity', 'status']));
        $this->assertTrue(Schema::hasColumns('barcode_scan_events', ['organization_id', 'barcode_token_id', 'from_status', 'to_status', 'idempotency_key']));
    }
}
