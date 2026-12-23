<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            // Capability token for the client portal link (ADR 0012). Null = no link issued yet.
            $table->string('portal_token', 64)->nullable()->unique()->after('status');
            $table->timestampTz('portal_token_issued_at')->nullable()->after('portal_token');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropUnique(['portal_token']);
            $table->dropColumn(['portal_token', 'portal_token_issued_at']);
        });
    }
};
