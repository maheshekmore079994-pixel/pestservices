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
        Schema::create('visit_attachments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('service_visit_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('kind', 32);
            $table->string('original_name');
            $table->string('mime_type', 120);
            $table->string('extension', 16);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('disk', 32);
            $table->string('storage_path');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('caption', 500)->nullable();
            $table->foreignUlid('supersedes_id')->nullable()->constrained('visit_attachments')->restrictOnDelete();
            $table->string('scan_status', 16);
            $table->string('scan_engine', 64);
            $table->json('scan_findings')->nullable();
            $table->timestampTz('device_captured_at')->nullable();
            $table->timestampTz('uploaded_at');
            $table->string('idempotency_key', 120);
            $table->string('request_fingerprint', 64)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key']);
            $table->unique('supersedes_id');
            $table->index(['service_visit_id', 'uploaded_at']);
            $table->index(['organization_id', 'sha256']);
        });

        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (LedgerIntegrity::supports($driver)) {
            LedgerIntegrity::apply($connection, LedgerIntegrity::dropStatements($driver, ['visit_attachments']));
            LedgerIntegrity::apply($connection, LedgerIntegrity::createStatements($driver, ['visit_attachments']));
        }
    }

    public function down(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (LedgerIntegrity::supports($driver)) {
            LedgerIntegrity::apply($connection, LedgerIntegrity::dropStatements($driver, ['visit_attachments']));
        }

        Schema::dropIfExists('visit_attachments');
    }
};
