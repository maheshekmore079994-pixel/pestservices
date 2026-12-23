<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duty_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('device_id', 64)->nullable();
            $table->string('status', 12)->default('on_duty');
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_reason', 32)->nullable();
            $table->decimal('start_latitude', 9, 6)->nullable();
            $table->decimal('start_longitude', 9, 6)->nullable();
            $table->decimal('end_latitude', 9, 6)->nullable();
            $table->decimal('end_longitude', 9, 6)->nullable();
            $table->unsignedInteger('ping_count')->default(0);
            $table->timestampTz('last_ping_at')->nullable();
            $table->decimal('last_latitude', 9, 6)->nullable();
            $table->decimal('last_longitude', 9, 6)->nullable();
            $table->decimal('last_accuracy_m', 8, 1)->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'user_id', 'status'], 'duty_sessions_user_status_idx');
            $table->index(['organization_id', 'started_at'], 'duty_sessions_started_idx');
        });

        Schema::create('location_pings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('duty_session_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('service_visit_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('source', 16);
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->decimal('accuracy_m', 8, 1)->nullable();
            $table->decimal('speed_mps', 6, 2)->nullable();
            $table->timestampTz('captured_at');
            $table->timestampTz('received_at');
            $table->index(['organization_id', 'user_id', 'captured_at'], 'location_pings_user_time_idx');
            $table->index(['duty_session_id', 'captured_at'], 'location_pings_session_time_idx');
            $table->index(['organization_id', 'captured_at'], 'location_pings_retention_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_pings');
        Schema::dropIfExists('duty_sessions');
    }
};
