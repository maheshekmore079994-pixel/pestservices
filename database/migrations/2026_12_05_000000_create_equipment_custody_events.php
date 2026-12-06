<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment_custody_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('equipment_asset_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->string('event_type', 32);
            $table->foreignId('from_custodian_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('to_custodian_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('from_stock_location_id')->nullable()->constrained('stock_locations')->restrictOnDelete();
            $table->foreignUlid('to_stock_location_id')->nullable()->constrained('stock_locations')->restrictOnDelete();
            $table->string('condition_before', 32);
            $table->string('condition_after', 32);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('device_captured_at')->nullable();
            $table->timestampTz('occurred_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['organization_id', 'equipment_asset_id', 'occurred_at'], 'equipment_custody_trace_idx');
            $table->index(['organization_id', 'to_custodian_user_id', 'occurred_at'], 'equipment_custodian_trace_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_custody_events');
    }
};
