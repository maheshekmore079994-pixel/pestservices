<?php

namespace App\Console\Commands;

use App\Domain\Audit\Support\LedgerIntegrity;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Proves that a restored backup is a faithful copy of the live ledgers.
 *
 * The restored database is attached as a second connection (see
 * docs/runbooks/backup-restore.md). Every ledger table is compared by row
 * count and by an order-independent SHA-256 over its primary keys, and the
 * restored copy must also pass the full integrity verification so a backup
 * that silently lost its triggers is never certified.
 */
class RehearseRestore extends Command
{
    protected $signature = 'naturepest:restore-rehearsal
        {--restored=restored : Connection name of the restored copy}
        {--source= : Connection name of the live database (defaults to the default connection)}
        {--json : Emit machine-readable output}';

    protected $description = 'Compare a restored database copy against the live ledgers and verify its integrity controls';

    public function handle(): int
    {
        $sourceName = $this->option('source');
        $sourceName = is_string($sourceName) && $sourceName !== '' ? $sourceName : (string) config('database.default');
        $restoredName = (string) $this->option('restored');

        try {
            $source = DB::connection($sourceName);
            $restored = DB::connection($restoredName);
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $tables = [...LedgerIntegrity::ledgerTables(), ...array_keys(LedgerIntegrity::TENANT_LINKS), 'organizations', 'users', 'products', 'work_orders'];
        $tables = array_values(array_unique($tables));
        $comparison = [];
        $mismatches = [];

        foreach ($tables as $table) {
            if (! Schema::connection($restoredName)->hasTable($table)) {
                $comparison[$table] = ['source' => $this->fingerprint($source, $table), 'restored' => null, 'match' => false];
                $mismatches[] = $table;

                continue;
            }

            $live = $this->fingerprint($source, $table);
            $copy = $this->fingerprint($restored, $table);
            $match = $live === $copy;
            $comparison[$table] = ['source' => $live, 'restored' => $copy, 'match' => $match];

            if (! $match) {
                $mismatches[] = $table;
            }
        }

        $driver = $restored->getDriverName();
        $expected = LedgerIntegrity::expectedTriggerNames();
        $installed = LedgerIntegrity::supports($driver) ? LedgerIntegrity::installedTriggerNames($restored) : [];
        $missing = array_values(array_diff($expected, $installed));
        $violations = LedgerIntegrity::violations($restored);
        $failedChecks = array_keys(array_filter($violations, fn (int $count) => $count > 0));
        $certified = $mismatches === [] && $missing === [] && $failedChecks === [] && LedgerIntegrity::supports($driver);

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'certified' => $certified,
                'source' => $sourceName,
                'restored' => $restoredName,
                'driver' => $driver,
                'rehearsed_at' => now()->toIso8601String(),
                'tables' => $comparison,
                'mismatches' => $mismatches,
                'missing_triggers' => $missing,
                'violations' => $violations,
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return $certified ? self::SUCCESS : self::FAILURE;
        }

        $this->components->info("Restore rehearsal: {$sourceName} -> {$restoredName} ({$driver})");

        foreach ($comparison as $table => $result) {
            $sourceRows = $result['source']['rows'];
            $restoredRows = $result['restored']['rows'] ?? 'missing';
            $this->components->twoColumnDetail(
                $table,
                $result['match'] ? "<fg=green>{$sourceRows} rows, keys match</>" : "<fg=red>{$sourceRows} live vs {$restoredRows} restored</>",
            );
        }

        $this->components->twoColumnDetail('Immutability and tenant triggers on restored copy', count(array_intersect($expected, $installed)).' / '.count($expected));

        foreach ($missing as $trigger) {
            $this->components->twoColumnDetail("  missing {$trigger}", '<fg=red>MISSING</>');
        }

        foreach ($failedChecks as $check) {
            $this->components->twoColumnDetail("  {$check}", "<fg=red>{$violations[$check]}</>");
        }

        if ($certified) {
            $this->components->success('Restored copy matches the live ledgers and passes every integrity control.');
        } else {
            $this->components->error('Restored copy is NOT certified. Record the mismatches above and repeat the restore.');
        }

        return $certified ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{rows: int, keys_sha256: string} */
    private function fingerprint(Connection $connection, string $table): array
    {
        $rows = (int) $connection->table($table)->count();
        $hash = hash_init('sha256');

        foreach ($connection->table($table)->orderBy('id')->cursor() as $row) {
            hash_update($hash, (string) ((array) $row)['id']."\n");
        }

        return ['rows' => $rows, 'keys_sha256' => hash_final($hash)];
    }
}
