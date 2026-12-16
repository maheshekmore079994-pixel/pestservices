<?php

use App\Domain\Audit\Support\LedgerIntegrity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (! LedgerIntegrity::supports($driver)) {
            return;
        }

        // Ledgers introduced by later migrations install their own triggers when they are created.
        $present = array_values(array_filter(LedgerIntegrity::ledgerTables(), fn (string $table): bool => Schema::hasTable($table)));

        LedgerIntegrity::apply($connection, LedgerIntegrity::dropStatements($driver, $present));
        LedgerIntegrity::apply($connection, LedgerIntegrity::createStatements($driver, $present));
    }

    public function down(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (! LedgerIntegrity::supports($driver)) {
            return;
        }

        LedgerIntegrity::apply($connection, LedgerIntegrity::dropStatements($driver));
    }
};
