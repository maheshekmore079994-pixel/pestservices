<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            // Position of this stop in the assigned technician's day (1 = first). Null = not planned;
            // the phone then falls back to scheduled time. Planning never changes scheduled times.
            $table->unsignedSmallInteger('route_sequence')->nullable()->after('assigned_to');
            $table->timestampTz('route_planned_at')->nullable()->after('route_sequence');
            // Plain column on purpose: a foreign key would force SQLite to rebuild a trigger-protected table.
            $table->unsignedBigInteger('route_planned_by')->nullable()->after('route_planned_at');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn(['route_sequence', 'route_planned_at', 'route_planned_by']);
        });
    }
};
