<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visit_material_events', function (Blueprint $table) {
            $table->foreignUlid('correction_of_id')
                ->nullable()
                ->after('decision_of_id')
                ->constrained('visit_material_events')
                ->restrictOnDelete();
            $table->foreignUlid('reversal_of_id')
                ->nullable()
                ->after('correction_of_id')
                ->constrained('visit_material_events')
                ->restrictOnDelete();
            $table->unique('reversal_of_id');
            $table->index('correction_of_id');
        });

        Schema::table('barcode_scan_events', function (Blueprint $table) {
            $table->foreignUlid('reversal_of_id')
                ->nullable()
                ->after('source_id')
                ->constrained('barcode_scan_events')
                ->restrictOnDelete();
            $table->unique('reversal_of_id');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unique('reversal_of_id');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropUnique(['reversal_of_id']);
        });

        Schema::table('barcode_scan_events', function (Blueprint $table) {
            $table->dropUnique(['reversal_of_id']);
            $table->dropConstrainedForeignId('reversal_of_id');
        });

        Schema::table('visit_material_events', function (Blueprint $table) {
            $table->dropUnique(['reversal_of_id']);
            $table->dropConstrainedForeignId('reversal_of_id');
            $table->dropIndex(['correction_of_id']);
            $table->dropConstrainedForeignId('correction_of_id');
        });
    }
};
