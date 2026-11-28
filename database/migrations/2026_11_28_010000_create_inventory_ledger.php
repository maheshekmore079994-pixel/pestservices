<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->string('sku', 64);
            $table->string('name');
            $table->string('type', 32)->default('consumable');
            $table->string('base_unit', 16);
            $table->boolean('requires_batch')->default(true);
            $table->boolean('requires_expiry')->default(false);
            $table->string('status', 32)->default('active');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'sku']);
            $table->index(['organization_id', 'name']);
        });

        Schema::create('product_batches', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_id')->constrained()->restrictOnDelete();
            $table->string('lot_number', 120);
            $table->date('manufactured_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('status', 32)->default('available');
            $table->decimal('quantity_received', 16, 4)->default(0);
            $table->unsignedBigInteger('unit_cost_minor')->nullable();
            $table->char('currency', 3)->default('INR');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'product_id', 'lot_number']);
            $table->index(['organization_id', 'expires_on', 'status']);
        });

        Schema::create('stock_locations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 32);
            $table->string('code', 64);
            $table->string('name');
            $table->foreignId('custodian_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('batch_key', 26);
            $table->foreignUlid('stock_location_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 16, 4)->default(0);
            $table->timestamps();
            $table->unique(
                ['organization_id', 'product_id', 'batch_key', 'stock_location_id'],
                'stock_balances_identity_unique',
            );
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('from_location_id')->nullable()->constrained('stock_locations')->restrictOnDelete();
            $table->foreignUlid('to_location_id')->nullable()->constrained('stock_locations')->restrictOnDelete();
            $table->string('movement_type', 32);
            $table->decimal('quantity', 16, 4);
            $table->string('unit_code', 16);
            $table->timestampTz('occurred_at');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('source_type', 120);
            $table->string('source_id', 64);
            $table->foreignUlid('reversal_of_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'product_id', 'product_batch_id', 'occurred_at'], 'stock_movements_trace_idx');
            $table->index(['organization_id', 'from_location_id', 'occurred_at'], 'stock_movements_from_idx');
            $table->index(['organization_id', 'to_location_id', 'occurred_at'], 'stock_movements_to_idx');
        });

        Schema::create('barcode_tokens', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('code', 160);
            $table->decimal('quantity', 16, 4);
            $table->string('unit_code', 16);
            $table->string('status', 32)->default('available');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source_type', 120)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->timestampTz('last_scanned_at')->nullable();
            $table->timestampTz('consumed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status', 'assigned_to']);
        });

        Schema::create('barcode_scan_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('barcode_token_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('from_status', 32);
            $table->string('to_status', 32);
            $table->string('source_type', 120);
            $table->string('source_id', 64);
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('device_captured_at')->nullable();
            $table->timestampTz('occurred_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'barcode_token_id', 'occurred_at'], 'barcode_scan_trace_idx');
        });

        Schema::create('equipment_assets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('stock_location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('asset_code', 80);
            $table->string('name');
            $table->string('category', 80);
            $table->string('serial_number', 120)->nullable();
            $table->string('status', 32)->default('available');
            $table->string('condition', 32)->default('good');
            $table->foreignId('custodian_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('maintenance_due_on')->nullable();
            $table->date('calibration_due_on')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'asset_code']);
            $table->index(['organization_id', 'status', 'custodian_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_assets');
        Schema::dropIfExists('barcode_scan_events');
        Schema::dropIfExists('barcode_tokens');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('stock_locations');
        Schema::dropIfExists('product_batches');
        Schema::dropIfExists('products');
    }
};
