<?php

use App\Domain\Audit\Support\LedgerIntegrity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (! LedgerIntegrity::supports($driver)) {
            return;
        }

        LedgerIntegrity::apply($connection, LedgerIntegrity::dropStatements($driver));
        LedgerIntegrity::apply($connection, LedgerIntegrity::createStatements($driver));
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
