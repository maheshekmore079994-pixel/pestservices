<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_material_allocations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('product_batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('source_location_id')->constrained('stock_locations')->restrictOnDelete();
            $table->foreignUlid('custody_location_id')->constrained('stock_locations')->restrictOnDelete();
            $table->foreignUlid('barcode_token_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->decimal('issued_quantity', 16, 4);
            $table->string('unit_code', 16);
            $table->foreignUlid('issued_movement_id')->nullable()->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->string('status', 24)->default('open');
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('issued_at');
            $table->timestampTz('reconciled_at')->nullable();
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key'], 'visit_material_allocation_idempotency_unique');
            $table->index(['organization_id', 'branch_id', 'status'], 'visit_material_allocation_queue_idx');
            $table->index(['work_order_id', 'status']);
        });

        Schema::create('visit_material_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('visit_material_allocation_id')->constrained()->restrictOnDelete();
            $table->string('event_type', 32);
            $table->decimal('quantity', 16, 4)->nullable();
            $table->string('unit_code', 16)->nullable();
            $table->foreignUlid('destination_location_id')->nullable()->constrained('stock_locations')->restrictOnDelete();
            $table->foreignUlid('stock_movement_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignUlid('decision_of_id')->nullable()->constrained('visit_material_events')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('device_captured_at')->nullable();
            $table->timestampTz('occurred_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key'], 'visit_material_event_idempotency_unique');
            $table->unique('decision_of_id');
            $table->index(['visit_material_allocation_id', 'occurred_at'], 'visit_material_event_trace_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_material_events');
        Schema::dropIfExists('visit_material_allocations');
    }
};
