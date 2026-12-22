<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 10)->default('en')->after('email');
            $table->string('preferred_timezone', 64)->default('Asia/Kolkata')->after('locale');
        });

        Schema::create('organizations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('slug')->unique();
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->char('currency', 3)->default('INR');
            $table->string('default_locale', 10)->default('en');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignUlid('current_organization_id')->nullable()->after('preferred_timezone')->constrained('organizations')->nullOnDelete();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 32);
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->json('address')->nullable();
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('organization_user', function (Blueprint $table) {
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 64);
            $table->json('permissions')->nullable();
            $table->timestamp('joined_at')->useCurrent();
            $table->primary(['organization_id', 'user_id']);
        });

        Schema::create('branch_user', function (Blueprint $table) {
            $table->foreignUlid('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 64);
            $table->json('permissions')->nullable();
            $table->primary(['branch_id', 'user_id']);
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('type', 32)->default('residential');
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('tax_id', 64)->nullable();
            $table->json('billing_address')->nullable();
            $table->unsignedSmallInteger('credit_terms_days')->default(0);
            $table->string('status', 32)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'name']);
        });

        Schema::create('service_sites', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('client_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('address_line_1');
            $table->string('address_line_2')->nullable();
            $table->string('city', 120);
            $table->string('state', 120)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->char('country_code', 2)->default('IN');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->text('access_instructions')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'client_id']);
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('client_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('service_site_id')->constrained()->restrictOnDelete();
            $table->string('appointment_number', 40);
            $table->string('status', 32)->default('scheduled');
            $table->timestampTz('scheduled_start');
            $table->timestampTz('scheduled_end');
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->string('service_type', 120);
            $table->string('priority', 16)->default('normal');
            $table->text('instructions')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'appointment_number']);
            $table->index(['organization_id', 'status', 'scheduled_start']);
            $table->index(['assigned_to', 'scheduled_start']);
        });

        Schema::create('appointment_status_history', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('appointment_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->text('reason')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->json('metadata')->nullable();
            $table->index(['organization_id', 'appointment_id', 'occurred_at'], 'appointment_status_trace_idx');
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 120);
            $table->string('auditable_type')->nullable();
            $table->string('auditable_id', 64)->nullable();
            $table->string('result', 32)->default('success');
            $table->text('reason')->nullable();
            $table->ulid('correlation_id')->nullable();
            $table->string('request_id', 120)->nullable();
            $table->string('idempotency_key', 120)->nullable();
            $table->string('source', 32)->default('web');
            $table->timestampTz('device_captured_at')->nullable();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->json('metadata')->nullable();
            $table->char('previous_hash', 64)->nullable();
            $table->char('event_hash', 64)->nullable();
            $table->index(['organization_id', 'occurred_at']);
            $table->index(['organization_id', 'auditable_type', 'auditable_id']);
            $table->unique(['organization_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('appointment_status_history');
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('service_sites');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('branch_user');
        Schema::dropIfExists('organization_user');
        Schema::dropIfExists('branches');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_organization_id');
        });

        Schema::dropIfExists('organizations');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['locale', 'preferred_timezone']);
        });
    }
};
