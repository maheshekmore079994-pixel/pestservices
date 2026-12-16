<?php

namespace App\Console\Commands;

use App\Domain\Audit\Support\LedgerIntegrity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class VerifyLedgerIntegrity extends Command
{
    protected $signature = 'naturepest:verify-integrity {--json : Emit machine-readable output}';

    protected $description = 'Verify database-level ledger immutability triggers, tenant boundaries, stock balances, and reconciliation equations';

    public function handle(): int
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $expected = LedgerIntegrity::expectedTriggerNames();
        $installed = LedgerIntegrity::supports($driver) ? LedgerIntegrity::installedTriggerNames($connection) : [];
        $missing = array_values(array_diff($expected, $installed));
        $violations = LedgerIntegrity::violations($connection);
        $failed = array_filter($violations, fn (int $count) => $count > 0);
        $healthy = $missing === [] && $failed === [] && LedgerIntegrity::supports($driver);

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'driver' => $driver,
                'healthy' => $healthy,
                'triggers' => ['expected' => count($expected), 'installed' => count(array_intersect($expected, $installed)), 'missing' => $missing],
                'violations' => $violations,
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return $healthy ? self::SUCCESS : self::FAILURE;
        }

        $this->components->info("Ledger integrity on {$driver}");

        if (! LedgerIntegrity::supports($driver)) {
            $this->components->error("Driver {$driver} has no database-level immutability triggers; production must run MySQL.");
        }

        $this->components->twoColumnDetail('Immutability and tenant triggers', count(array_intersect($expected, $installed)).' / '.count($expected));
        foreach ($missing as $trigger) {
            $this->components->twoColumnDetail("  missing {$trigger}", '<fg=red>MISSING</>');
        }
        foreach ($violations as $name => $count) {
            $this->components->twoColumnDetail($name, $count === 0 ? '<fg=green>0</>' : "<fg=red>{$count}</>");
        }

        if ($healthy) {
            $this->components->success('Every ledger control is installed and no violations were found.');
        } else {
            $this->components->error('Integrity verification failed. Do not certify this database for production use.');
        }

        return $healthy ? self::SUCCESS : self::FAILURE;
    }
}
