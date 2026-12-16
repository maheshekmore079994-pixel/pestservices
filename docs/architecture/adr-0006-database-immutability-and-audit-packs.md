# ADR 0006: Database-level immutability, tenant triggers, and sealed audit packs

- Status: accepted
- Date: 2026-12-16

## Context

ADR 0002 made the inventory and visit ledgers append-only, but until now the guarantee lived only in Eloquent model hooks. Anything that bypasses the models (a privileged SQL console, an import script, a future reporting service, or a compromised deployment credential) could still rewrite posted evidence or insert a row under the wrong organization. The production gate also required a representative restore rehearsal and an audit-pack export that an external auditor can verify without trusting the application.

## Decision

1. **The database enforces the ledger rules.** A single definition (`App\Domain\Audit\Support\LedgerIntegrity`) generates, for every append-only table, a `BEFORE UPDATE` and a `BEFORE DELETE` trigger that aborts the statement (`RAISE(ABORT)` on SQLite, `SIGNAL SQLSTATE '45000'` on MySQL/MariaDB) and, for every ledger with a parent record, a `BEFORE INSERT` trigger that aborts when the row's `organization_id` differs from the parent's. The same definition drives the drop statements, the expected-trigger list, and the verification command, so code and schema cannot drift apart silently. Protected tables: `audit_events`, `export_jobs`, `stock_movements`, `barcode_scan_events`, `visit_material_events`, `equipment_custody_events`, `equipment_service_events`, `job_document_custody_events`, `work_order_events`, `service_visit_events`, `service_visit_versions`, `appointment_status_history`.

2. **Integrity is verifiable on demand.** `php artisan naturepest:verify-integrity` fails (non-zero exit) when any expected trigger is missing, any ledger or projection row crosses a tenant boundary, a reversal does not match its original, a stock balance differs from the signed sum of its movements or is negative, a reconciled allocation does not satisfy `issued = effective final outcomes`, or a visit's current version does not carry the stored evidence hash. Deployments run it as a gate.

3. **Restores are rehearsed, not assumed.** `php artisan naturepest:restore-rehearsal --restored=<connection>` compares every ledger and tenant table between the live database and a restored copy by row count and by a SHA-256 over primary keys, and then runs the full integrity verification on the copy. A backup taken without `--triggers` therefore fails certification. The procedure is written down in `docs/runbooks/backup-restore.md`.

4. **Audit packs are sealed and recorded.** `reports.export` holders can generate a ZIP for a period of at most one year containing one CSV per ledger table (all columns, rows ordered by time then id), a current stock-balance snapshot, `integrity.json` (the verification verdict at generation time), and `manifest.json` carrying a SHA-256 for every file. The pack's own SHA-256, size, period, requester, and manifest are appended to the `export_jobs` ledger (itself trigger-protected), an audit event records the export, and every download is audited and sent with an `X-Content-SHA256` header. Downloads expire after seven days; the ledger row never does.

5. **Reports are read models over the ledgers.** The `/reports` workspace replaces the placeholder with technician variance, batch traceability, expiry watch, exception queues, the live integrity verdict, and the export ledger. Every figure uses `MaterialAccounting` so superseded outcomes are excluded consistently with the domain.

## Consequences

- Ordinary application code is unaffected: it already never updates or deletes ledger rows. Tests that previously relied on raw SQL to mutate ledgers must instead post compensating records.
- `RefreshDatabase` installs the triggers in SQLite, so the whole suite runs under the same controls as production.
- Trigger DDL is generated, so it is executed through PDO rather than Laravel's literal-string query helpers; the migration and tests share `LedgerIntegrity::apply` for that purpose.
- `appointment_status_history` previously cascaded on appointment delete; with the delete trigger an appointment with history can no longer be deleted, which matches the product rule that operational records are cancelled, never erased.
- Remaining production gates after this decision: attachment evidence with hashes and malware controls, the encrypted offline outbox, and package-unit conversion evidence.
