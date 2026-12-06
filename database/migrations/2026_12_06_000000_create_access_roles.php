<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_roles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->json('permissions');
            $table->string('status', 24)->default('active');
            $table->timestamps();
            $table->unique(['organization_id', 'key']);
            $table->unique(['organization_id', 'name']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_roles');
    }
};
