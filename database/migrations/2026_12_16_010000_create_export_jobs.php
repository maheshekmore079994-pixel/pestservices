<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_jobs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('kind', 32);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('disk', 32);
            $table->string('storage_path');
            $table->string('file_name');
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->json('manifest');
            $table->string('request_id', 120)->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_jobs');
    }
};
