<?php

namespace App\Domain\Audit\Support;

use App\Domain\Inventory\Support\MaterialAccounting;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Database-level controls for the append-only ledgers and tenant boundaries.
 *
 * Eloquent guards stop ordinary application writes, but privileged SQL,
 * imports, and future services bypass them. The triggers generated here are
 * the last line of defence: ledger rows can never be updated or deleted, and
 * a ledger row can never be inserted under a different organization than
 * the parent record it describes. The same definitions drive the
 * `naturepest:verify-integrity` command so the deployed database can be
 * audited against what the code expects.
 */
final class LedgerIntegrity
{
    /**
     * Append-only tables and the parent that fixes their organization.
     *
     * @var array<string, array{parent: string, column: string}|null>
     */
    public const LEDGERS = [
        'audit_events' => null,
        'export_jobs' => null,
        'stock_movements' => ['parent' => 'products', 'column' => 'product_id'],
        'barcode_scan_events' => ['parent' => 'barcode_tokens', 'column' => 'barcode_token_id'],
        'visit_material_events' => ['parent' => 'visit_material_allocations', 'column' => 'visit_material_allocation_id'],
        'equipment_custody_events' => ['parent' => 'equipment_assets', 'column' => 'equipment_asset_id'],
        'equipment_service_events' => ['parent' => 'equipment_assets', 'column' => 'equipment_asset_id'],
        'job_document_custody_events' => ['parent' => 'job_documents', 'column' => 'job_document_id'],
        'work_order_events' => ['parent' => 'work_orders', 'column' => 'work_order_id'],
        'service_visit_events' => ['parent' => 'service_visits', 'column' => 'service_visit_id'],
        'service_visit_versions' => ['parent' => 'service_visits', 'column' => 'service_visit_id'],
        'appointment_status_history' => ['parent' => 'appointments', 'column' => 'appointment_id'],
        'visit_attachments' => ['parent' => 'service_visits', 'column' => 'service_visit_id'],
        'sync_receipts' => null,
    ];

    /**
     * Projection tables whose organization must match a parent record.
     *
     * @var array<string, array{parent: string, column: string}>
     */
    public const TENANT_LINKS = [
        'service_sites' => ['parent' => 'clients', 'column' => 'client_id'],
        'appointments' => ['parent' => 'clients', 'column' => 'client_id'],
        'work_orders' => ['parent' => 'appointments', 'column' => 'appointment_id'],
        'service_visits' => ['parent' => 'work_orders', 'column' => 'work_order_id'],
        'visit_material_allocations' => ['parent' => 'work_orders', 'column' => 'work_order_id'],
        'job_documents' => ['parent' => 'branches', 'column' => 'branch_id'],
        'product_batches' => ['parent' => 'products', 'column' => 'product_id'],
        'stock_balances' => ['parent' => 'stock_locations', 'column' => 'stock_location_id'],
        'barcode_tokens' => ['parent' => 'products', 'column' => 'product_id'],
    ];

    /** @return list<string> */
    public static function ledgerTables(): array
    {
        return array_keys(self::LEDGERS);
    }

    /**
     * @param  list<string>|null  $only
     * @return array<string, array{parent: string, column: string}|null>
     */
    private static function ledgers(?array $only): array
    {
        return $only === null ? self::LEDGERS : array_intersect_key(self::LEDGERS, array_flip($only));
    }

    public static function supports(string $driver): bool
    {
        return in_array($driver, ['sqlite', 'mysql', 'mariadb'], true);
    }

    /**
     * @param  list<string>|null  $only  Restrict to these tables (used by later migrations that add a ledger).
     * @return list<string>
     */
    public static function createStatements(string $driver, ?array $only = null): array
    {
        $statements = [];

        foreach (self::ledgers($only) as $table => $link) {
            foreach (['update', 'delete'] as $operation) {
                $statements[] = self::immutabilityTrigger($driver, $table, $operation);
            }
            if ($link !== null) {
                $statements[] = self::tenantTrigger($driver, $table, $link['parent'], $link['column']);
            }
        }

        return array_values(array_filter($statements));
    }

    /**
     * Execute generated trigger DDL. PDO is used directly because the statements are
     * assembled from the ledger map rather than written as literal strings.
     *
     * @param  list<string>  $statements
     */
    public static function apply(Connection $connection, array $statements): void
    {
        foreach ($statements as $statement) {
            $connection->getPdo()->exec($statement);
        }
    }

    /**
     * @param  list<string>|null  $only
     * @return list<string>
     */
    public static function dropStatements(string $driver, ?array $only = null): array
    {
        $statements = [];

        foreach (self::ledgers($only) as $table => $link) {
            $statements[] = "drop trigger if exists {$table}_immutable_update";
            $statements[] = "drop trigger if exists {$table}_immutable_delete";
            if ($link !== null) {
                $statements[] = "drop trigger if exists {$table}_tenant_insert";
            }
        }

        return $statements;
    }

    /** @return list<string> */
    public static function expectedTriggerNames(): array
    {
        $names = [];

        foreach (self::LEDGERS as $table => $link) {
            $names[] = "{$table}_immutable_update";
            $names[] = "{$table}_immutable_delete";
            if ($link !== null) {
                $names[] = "{$table}_tenant_insert";
            }
        }

        return $names;
    }

    /** @return list<string> */
    public static function installedTriggerNames(?Connection $connection = null): array
    {
        $connection ??= DB::connection();
        $driver = $connection->getDriverName();

        $rows = match ($driver) {
            'sqlite' => $connection->select("select name from sqlite_master where type = 'trigger'"),
            'mysql', 'mariadb' => $connection->select('select trigger_name as name from information_schema.triggers where trigger_schema = database()'),
            default => [],
        };

        return array_values(array_map(fn (object $row): string => (string) ((array) $row)['name'], $rows));
    }

    private static function immutabilityTrigger(string $driver, string $table, string $operation): ?string
    {
        $name = "{$table}_immutable_{$operation}";
        $event = strtoupper($operation);
        $message = "ledger_immutable:{$table}";

        return match ($driver) {
            'sqlite' => "create trigger {$name} before {$event} on {$table} begin select raise(abort, '{$message}'); end",
            'mysql', 'mariadb' => "create trigger {$name} before {$event} on {$table} for each row signal sqlstate '45000' set message_text = '{$message}'",
            default => null,
        };
    }

    private static function tenantTrigger(string $driver, string $table, string $parent, string $column): ?string
    {
        $name = "{$table}_tenant_insert";
        $message = "tenant_mismatch:{$table}";
        $lookup = "(select organization_id from {$parent} where {$parent}.id = new.{$column})";

        return match ($driver) {
            'sqlite' => "create trigger {$name} before insert on {$table} when new.organization_id is not {$lookup} begin select raise(abort, '{$message}'); end",
            'mysql', 'mariadb' => "create trigger {$name} before insert on {$table} for each row begin if new.organization_id <> {$lookup} or {$lookup} is null then signal sqlstate '45000' set message_text = '{$message}'; end if; end",
            default => null,
        };
    }

    /**
     * Named violation queries. Each returns the number of offending rows.
     *
     * @return array<string, string>
     */
    public static function checks(): array
    {
        $checks = [];

        foreach ([...self::LEDGERS, ...self::TENANT_LINKS] as $table => $link) {
            if ($link === null) {
                continue;
            }
            $checks["tenant:{$table}"] = "select count(*) as aggregate from {$table} child"
                ." join {$link['parent']} parent on parent.id = child.{$link['column']}"
                .' where parent.organization_id <> child.organization_id';
        }

        $checks['reversal:stock_movements'] = 'select count(*) as aggregate from stock_movements child'
            .' join stock_movements original on original.id = child.reversal_of_id'
            .' where original.organization_id <> child.organization_id'
            .' or original.product_id <> child.product_id'
            .' or original.quantity <> child.quantity';
        $checks['reversal:visit_material_events'] = 'select count(*) as aggregate from visit_material_events child'
            .' join visit_material_events original on original.id = child.reversal_of_id'
            .' where original.visit_material_allocation_id <> child.visit_material_allocation_id'
            .' or original.quantity <> child.quantity';
        $checks['balance:stock_balances'] = 'select count(*) as aggregate from stock_balances b'
            .' where b.quantity <> ('
            ."coalesce((select sum(m.quantity) from stock_movements m where m.to_location_id = b.stock_location_id and m.product_id = b.product_id and coalesce(m.product_batch_id, 'NO_BATCH') = b.batch_key), 0)"
            ." - coalesce((select sum(m.quantity) from stock_movements m where m.from_location_id = b.stock_location_id and m.product_id = b.product_id and coalesce(m.product_batch_id, 'NO_BATCH') = b.batch_key), 0))";
        $checks['balance:negative'] = 'select count(*) as aggregate from stock_balances where quantity < 0';
        $checks['equation:reconciled_allocations'] = 'select count(*) as aggregate from visit_material_allocations'
            ." where status = 'reconciled' and issued_quantity <> ".MaterialAccounting::EFFECTIVE_TOTAL_FOR_ALLOCATION_SQL;
        $checks['visit:current_version'] = 'select count(*) as aggregate from service_visits v'
            .' join service_visit_versions ver on ver.id = v.current_version_id'
            .' where ver.service_visit_id <> v.id or ver.evidence_hash <> v.current_evidence_hash';

        return $checks;
    }

    /**
     * Run every check and return the violation counts keyed by check name.
     *
     * @return array<string, int>
     */
    public static function violations(?Connection $connection = null): array
    {
        $connection ??= DB::connection();
        $results = [];

        foreach (self::checks() as $name => $sql) {
            $row = (array) $connection->selectOne($sql);
            $results[$name] = (int) ($row['aggregate'] ?? 0);
        }

        return $results;
    }
}
