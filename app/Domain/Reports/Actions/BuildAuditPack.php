<?php

namespace App\Domain\Reports\Actions;

use App\Domain\Audit\Support\LedgerIntegrity;
use App\Models\AuditEvent;
use App\Models\ExportJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Builds a self-verifying audit pack: one CSV per append-only ledger for the
 * requested period, a current stock-balance snapshot, the database integrity
 * verdict, and a manifest carrying a SHA-256 for every file. The pack itself
 * is recorded in the append-only export_jobs ledger with its own hash.
 */
class BuildAuditPack
{
    public const DISK = 'local';

    public const RETENTION_DAYS = 7;

    /**
     * Ledger tables included in the pack with the column that places a row in time.
     *
     * @var array<string, string>
     */
    public const LEDGER_TIME_COLUMNS = [
        'audit_events' => 'occurred_at',
        'stock_movements' => 'occurred_at',
        'barcode_scan_events' => 'occurred_at',
        'visit_material_events' => 'occurred_at',
        'equipment_custody_events' => 'occurred_at',
        'equipment_service_events' => 'performed_at',
        'job_document_custody_events' => 'occurred_at',
        'work_order_events' => 'occurred_at',
        'service_visit_events' => 'occurred_at',
        'service_visit_versions' => 'submitted_at',
        'appointment_status_history' => 'occurred_at',
        'visit_attachments' => 'uploaded_at',
        'sync_receipts' => 'processed_at',
        'export_jobs' => 'created_at',
        'payment_entries' => 'received_at',
        'cash_declarations' => 'declared_at',
        'cash_declaration_payments' => 'created_at',
        'cash_settlements' => 'settled_at',
        'expense_decisions' => 'decided_at',
        'finance_period_locks' => 'occurred_at',
        'finance_documents' => 'created_at',
        'finance_document_lines' => 'created_at',
        'expenses' => 'created_at',
    ];

    /**
     * @param  array{organization_id: string, requested_by: int, period_start: string, period_end: string, request_id?: string|null}  $data
     */
    public function handle(array $data): ExportJob
    {
        $organizationId = $data['organization_id'];
        $start = Carbon::parse($data['period_start'])->startOfDay();
        $end = Carbon::parse($data['period_end'])->endOfDay();

        if ($end->lessThan($start)) {
            throw new RuntimeException('The audit period must end on or after it starts.');
        }

        $jobId = (string) str()->ulid();
        $generatedAt = now();
        $files = [];
        $temporary = tempnam(sys_get_temp_dir(), 'audit-pack-');

        if ($temporary === false) {
            throw new RuntimeException('Unable to allocate a temporary file for the audit pack.');
        }

        $zip = new ZipArchive;

        if ($zip->open($temporary, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to open the audit pack archive for writing.');
        }

        try {
            foreach (self::LEDGER_TIME_COLUMNS as $table => $timeColumn) {
                $csv = $this->ledgerCsv($table, $timeColumn, $organizationId, $start, $end);
                $files["ledgers/{$table}.csv"] = $this->addFile($zip, "ledgers/{$table}.csv", $csv['content'], $csv['rows']);
            }

            $balances = $this->balancesCsv($organizationId);
            $files['snapshots/stock_balances.csv'] = $this->addFile($zip, 'snapshots/stock_balances.csv', $balances['content'], $balances['rows']);

            $integrity = $this->integrity();
            $integrityJson = $this->json($integrity);
            $files['integrity.json'] = $this->addFile($zip, 'integrity.json', $integrityJson, null);

            $manifest = [
                'export_job_id' => $jobId,
                'kind' => 'audit_pack',
                'organization_id' => $organizationId,
                'requested_by' => $data['requested_by'],
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'generated_at' => $generatedAt->toIso8601String(),
                'timezone' => 'UTC',
                'hash_algorithm' => 'sha256',
                'files' => $files,
                'integrity' => ['healthy' => $integrity['healthy'], 'missing_triggers' => count($integrity['triggers']['missing']), 'violations' => array_sum($integrity['violations'])],
            ];
            $manifestJson = $this->json($manifest);
            $zip->addFromString('manifest.json', $manifestJson);
            $zip->close();

            $fileName = sprintf('audit-pack-%s-%s-%s.zip', $start->toDateString(), $end->toDateString(), substr($jobId, -8));
            $storagePath = "exports/{$organizationId}/{$jobId}.zip";
            $handle = fopen($temporary, 'rb');

            if ($handle === false) {
                throw new RuntimeException('Unable to read the generated audit pack.');
            }

            Storage::disk(self::DISK)->put($storagePath, $handle);
            fclose($handle);
            $size = filesize($temporary);
            $hash = hash_file('sha256', $temporary);

            if ($size === false || $hash === false) {
                throw new RuntimeException('Unable to fingerprint the generated audit pack.');
            }
        } finally {
            @unlink($temporary);
        }

        return DB::transaction(function () use ($jobId, $organizationId, $data, $start, $end, $storagePath, $fileName, $size, $hash, $manifest, $integrity, $generatedAt): ExportJob {
            $job = ExportJob::create([
                'id' => $jobId,
                'organization_id' => $organizationId,
                'requested_by' => $data['requested_by'],
                'kind' => 'audit_pack',
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'disk' => self::DISK,
                'storage_path' => $storagePath,
                'file_name' => $fileName,
                'size_bytes' => $size,
                'sha256' => $hash,
                'manifest' => [
                    'files' => $manifest['files'],
                    'integrity' => $integrity,
                    'generated_at' => $generatedAt->toIso8601String(),
                ],
                'request_id' => $data['request_id'] ?? null,
                'expires_at' => $generatedAt->copy()->addDays(self::RETENTION_DAYS),
                'created_at' => $generatedAt,
            ]);

            AuditEvent::create([
                'organization_id' => $organizationId,
                'actor_id' => $data['requested_by'],
                'action' => 'reports.audit_pack.exported',
                'auditable_type' => $job->getMorphClass(),
                'auditable_id' => $job->id,
                'result' => 'success',
                'request_id' => $data['request_id'] ?? null,
                'source' => 'web',
                'occurred_at' => now(),
                'metadata' => [
                    'period_start' => $start->toDateString(),
                    'period_end' => $end->toDateString(),
                    'sha256' => $hash,
                    'size_bytes' => $size,
                    'integrity_healthy' => $integrity['healthy'],
                ],
            ]);

            return $job;
        });
    }

    /**
     * @return array{healthy: bool, driver: string, verified_at: string, triggers: array{expected: int, installed: int, missing: list<string>}, violations: array<string, int>}
     */
    public function integrity(): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $expected = LedgerIntegrity::expectedTriggerNames();
        $installed = LedgerIntegrity::supports($driver) ? LedgerIntegrity::installedTriggerNames($connection) : [];
        $missing = array_values(array_diff($expected, $installed));
        $violations = LedgerIntegrity::violations($connection);

        return [
            'healthy' => LedgerIntegrity::supports($driver) && $missing === [] && array_sum($violations) === 0,
            'driver' => $driver,
            'verified_at' => now()->toIso8601String(),
            'triggers' => ['expected' => count($expected), 'installed' => count(array_intersect($expected, $installed)), 'missing' => $missing],
            'violations' => $violations,
        ];
    }

    /** @return array{content: string, rows: int} */
    private function ledgerCsv(string $table, string $timeColumn, string $organizationId, Carbon $start, Carbon $end): array
    {
        $columns = Schema::getColumnListing($table);
        $rows = DB::table($table)
            ->where('organization_id', $organizationId)
            ->whereBetween($timeColumn, [$start, $end])
            ->orderBy($timeColumn)
            ->orderBy('id')
            ->cursor();

        return $this->csv($columns, $rows);
    }

    /** @return array{content: string, rows: int} */
    private function balancesCsv(string $organizationId): array
    {
        $rows = DB::table('stock_balances')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->join('stock_locations', 'stock_locations.id', '=', 'stock_balances.stock_location_id')
            ->leftJoin('product_batches', 'product_batches.id', '=', 'stock_balances.product_batch_id')
            ->where('stock_balances.organization_id', $organizationId)
            ->orderBy('products.sku')
            ->orderBy('stock_locations.code')
            ->orderBy('product_batches.lot_number')
            ->get([
                'stock_balances.id', 'products.sku', 'products.name as product_name', 'products.base_unit',
                'stock_locations.code as location_code', 'stock_locations.name as location_name',
                'product_batches.lot_number', 'product_batches.expires_on', 'stock_balances.quantity', 'stock_balances.updated_at',
            ]);

        return $this->csv(
            ['id', 'sku', 'product_name', 'base_unit', 'location_code', 'location_name', 'lot_number', 'expires_on', 'quantity', 'updated_at'],
            $rows,
        );
    }

    /**
     * @param  list<string>  $columns
     * @param  iterable<int, object>  $rows
     * @return array{content: string, rows: int}
     */
    private function csv(array $columns, iterable $rows): array
    {
        $stream = fopen('php://temp', 'w+');

        if ($stream === false) {
            throw new RuntimeException('Unable to open a CSV buffer.');
        }

        fputcsv($stream, $columns, ',', '"', '');
        $count = 0;

        foreach ($rows as $row) {
            $values = (array) $row;
            $line = [];

            foreach ($columns as $column) {
                $value = $values[$column] ?? null;
                $line[] = is_scalar($value) || $value === null ? $value : json_encode($value, JSON_THROW_ON_ERROR);
            }

            fputcsv($stream, $line, ',', '"', '');
            $count++;
        }

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return ['content' => $content === false ? '' : $content, 'rows' => $count];
    }

    /** @return array{sha256: string, bytes: int, rows: int|null} */
    private function addFile(ZipArchive $zip, string $name, string $content, ?int $rows): array
    {
        $zip->addFromString($name, $content);

        return ['sha256' => hash('sha256', $content), 'bytes' => strlen($content), 'rows' => $rows];
    }

    /** @param array<string, mixed> $value */
    private function json(array $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }
}
