<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment_assets', function (Blueprint $table) {
            $table->string('manufacturer')->nullable()->after('category');
            $table->string('model_number', 120)->nullable()->after('manufacturer');
            $table->date('purchased_on')->nullable()->after('serial_number');
            $table->date('warranty_expires_on')->nullable()->after('purchased_on');
            $table->text('notes')->nullable()->after('calibration_due_on');
        });

        Schema::create('equipment_service_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('equipment_asset_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('equipment_custody_event_id')
                ->unique()
                ->constrained('equipment_custody_events')
                ->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->string('service_type', 32);
            $table->timestampTz('performed_at');
            $table->string('provider')->nullable();
            $table->string('reference_number', 120)->nullable();
            $table->unsignedBigInteger('cost_minor')->nullable();
            $table->char('currency', 3)->default('INR');
            $table->string('condition_before', 32);
            $table->string('condition_after', 32);
            $table->date('next_due_on')->nullable();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('device_captured_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(
                ['organization_id', 'equipment_asset_id', 'performed_at'],
                'equipment_service_trace_idx',
            );
            $table->index(
                ['organization_id', 'service_type', 'next_due_on'],
                'equipment_service_due_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_service_events');

        Schema::table('equipment_assets', function (Blueprint $table) {
            $table->dropColumn([
                'manufacturer', 'model_number', 'purchased_on', 'warranty_expires_on', 'notes',
            ]);
        });
    }
};
