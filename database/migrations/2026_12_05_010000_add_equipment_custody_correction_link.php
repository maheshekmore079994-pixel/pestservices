<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment_custody_events', function (Blueprint $table) {
            $table->foreignUlid('reversal_of_id')
                ->nullable()
                ->after('equipment_asset_id')
                ->constrained('equipment_custody_events')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('equipment_custody_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reversal_of_id');
        });
    }
};
