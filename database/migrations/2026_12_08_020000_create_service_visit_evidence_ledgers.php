<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_visits', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('work_order_id')->unique()->constrained()->restrictOnDelete();
            $table->string('status', 32)->default('in_progress');
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('started_at');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('completed_at')->nullable();
            $table->char('current_evidence_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'branch_id', 'status']);
        });

        Schema::create('service_visit_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('service_visit_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->foreignUlid('previous_version_id')->nullable()->constrained('service_visit_versions')->restrictOnDelete();
            $table->json('evidence');
            $table->char('evidence_hash', 64);
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('device_captured_at')->nullable();
            $table->timestampTz('submitted_at');
            $table->timestamps();
            $table->unique(['service_visit_id', 'revision']);
            $table->unique(['service_visit_id', 'evidence_hash']);
        });

        Schema::table('service_visits', function (Blueprint $table) {
            $table->foreignUlid('current_version_id')->nullable()->after('current_evidence_hash')
                ->constrained('service_visit_versions')->restrictOnDelete();
        });

        Schema::create('service_visit_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('service_visit_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('service_visit_version_id')->nullable()->constrained()->restrictOnDelete();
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
            $table->unique(['organization_id', 'idempotency_key']);
            $table->index(['service_visit_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_visit_events');
        Schema::table('service_visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_version_id');
        });
        Schema::dropIfExists('service_visit_versions');
        Schema::dropIfExists('service_visits');
    }
};
