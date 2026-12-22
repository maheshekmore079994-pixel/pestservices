<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('appointment_id')->constrained()->restrictOnDelete();
            $table->string('work_order_number', 48);
            $table->string('status', 32)->default('draft');
            $table->foreignId('primary_technician_id')->constrained('users')->restrictOnDelete();
            $table->string('document_mode', 16)->default('digital');
            $table->json('required_document_types');
            $table->json('appointment_snapshot');
            $table->char('snapshot_hash', 64);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('issued_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('custody_reconciled_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'work_order_number']);
            $table->index(['appointment_id', 'status']);
            $table->index(['organization_id', 'branch_id', 'status']);
            $table->index(['primary_technician_id', 'status']);
        });

        Schema::create('work_order_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('work_order_id')->constrained()->restrictOnDelete();
            $table->string('event_type', 32);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('device_captured_at')->nullable();
            $table->timestampTz('occurred_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key'], 'work_order_event_idempotency_unique');
            $table->index(['organization_id', 'work_order_id', 'occurred_at'], 'work_order_event_trace_idx');
        });

        Schema::create('job_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->string('document_type', 32);
            $table->string('code_original', 120);
            $table->string('code_normalized', 120);
            $table->string('status', 32)->default('available');
            $table->foreignUlid('work_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('custodian_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('registered_by')->constrained('users')->restrictOnDelete();
            $table->json('source_metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'code_normalized']);
            $table->index(['organization_id', 'branch_id', 'status']);
            $table->index(['work_order_id', 'document_type']);
            $table->index(['custodian_user_id', 'status']);
        });

        Schema::create('job_document_custody_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('job_document_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('work_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('event_type', 32);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('from_custodian_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('to_custodian_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->string('idempotency_key', 120);
            $table->char('request_fingerprint', 64);
            $table->timestampTz('device_captured_at')->nullable();
            $table->timestampTz('occurred_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key'], 'job_document_event_idempotency_unique');
            $table->index(['organization_id', 'job_document_id', 'occurred_at'], 'job_document_event_trace_idx');
            $table->index(['organization_id', 'work_order_id', 'occurred_at'], 'job_document_work_order_trace_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_document_custody_events');
        Schema::dropIfExists('job_documents');
        Schema::dropIfExists('work_order_events');
        Schema::dropIfExists('work_orders');
    }
};
