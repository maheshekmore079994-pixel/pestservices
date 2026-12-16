<?php

use App\Domain\Audit\Support\LedgerIntegrity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_registrations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('device_id', 64);
            $table->string('label', 255)->nullable();
            $table->string('platform', 120)->nullable();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->unsignedInteger('batches_received')->default(0);
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revoked_reason')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'user_id', 'device_id']);
            $table->index(['organization_id', 'last_seen_at']);
        });

        Schema::create('sync_receipts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('device_registration_id')->constrained()->restrictOnDelete();
            $table->string('command_id', 64);
            $table->string('command_type', 64);
            $table->string('status', 16);
            $table->text('message')->nullable();
            $table->string('result_type')->nullable();
            $table->string('result_id', 64)->nullable();
            $table->char('request_fingerprint', 64);
            $table->timestampTz('device_captured_at')->nullable();
            $table->timestampTz('device_queued_at')->nullable();
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at');
            $table->json('metadata')->nullable();
            $table->unique(['organization_id', 'command_id']);
            $table->index(['organization_id', 'processed_at']);
            $table->index(['device_registration_id', 'processed_at']);
        });

        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (LedgerIntegrity::supports($driver)) {
            LedgerIntegrity::apply($connection, LedgerIntegrity::dropStatements($driver, ['sync_receipts']));
            LedgerIntegrity::apply($connection, LedgerIntegrity::createStatements($driver, ['sync_receipts']));
        }
    }

    public function down(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (LedgerIntegrity::supports($driver)) {
            LedgerIntegrity::apply($connection, LedgerIntegrity::dropStatements($driver, ['sync_receipts']));
        }

        Schema::dropIfExists('sync_receipts');
        Schema::dropIfExists('device_registrations');
    }
};
