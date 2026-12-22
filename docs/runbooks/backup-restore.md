# Runbook: backup, restore rehearsal, and integrity certification

Owner: operations lead. Review cadence: monthly, and before every production deployment.

The ledgers (stock movements, visit material events, visit versions, custody events, audit events, export jobs) are append-only. A backup is only useful if a restore reproduces every ledger row and re-installs the database-level controls that protect them. This runbook produces that evidence.

## 1. Nightly backup (MySQL, production)

```bash
mysqldump --single-transaction --quick --routines --triggers \
  --set-gtid-purged=OFF \
  -h "$DB_HOST" -u "$DB_BACKUP_USER" -p"$DB_BACKUP_PASSWORD" "$DB_DATABASE" \
  | gzip > "backups/naturepest-$(date -u +%Y%m%dT%H%M%SZ).sql.gz"
sha256sum backups/naturepest-*.sql.gz > backups/SHA256SUMS
```

- `--single-transaction` gives a consistent snapshot without locking the ledgers.
- `--triggers` is mandatory. Without it the restored copy has no immutability or tenant triggers and the rehearsal below fails by design.
- The backup user needs `SELECT, SHOW VIEW, TRIGGER, LOCK TABLES` only. It must never hold `UPDATE` or `DELETE`.
- Copy the archive and `SHA256SUMS` to off-host storage. Keep 35 daily and 12 monthly archives.

## 2. Restore rehearsal (monthly)

1. Create a scratch schema on the staging MySQL server:

    ```sql
    CREATE DATABASE naturepest_restored CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    ```

2. Restore the newest archive into it:

    ```bash
    sha256sum -c backups/SHA256SUMS --ignore-missing
    gunzip -c backups/naturepest-<stamp>.sql.gz | mysql -h "$DB_HOST" -u root -p naturepest_restored
    ```

3. Point the application's shipped `restored` connection at the copy. In `.env` on the staging host:

    ```dotenv
    DB_RESTORED_DATABASE=naturepest_restored
    ```

    Override `DB_RESTORED_HOST`, port, username, password, or SSL CA only when the restored copy uses different connection credentials. The source credentials are inherited by default.

4. Run the rehearsal against the live database and the copy:

    ```bash
    php artisan naturepest:restore-rehearsal --restored=restored --json > restore-rehearsal-$(date -u +%Y%m%d).json
    ```

    The command compares every ledger and tenant table by row count and by a SHA-256 over its primary keys, then runs the full integrity verification on the restored copy. Exit code `0` means certified. Any other exit code means the backup is not trustworthy.

5. File the JSON output with the month's audit evidence and drop the scratch schema.

If live writes occurred between the backup and the rehearsal, row counts legitimately differ. Rehearse against a read replica frozen at the backup time, or accept only the ledger tables whose newest `occurred_at` predates the backup stamp.

## 3. Integrity verification (every deployment, and weekly)

```bash
php artisan naturepest:verify-integrity
```

Checks performed:

- every immutability trigger (`<table>_immutable_update`, `<table>_immutable_delete`) and tenant trigger (`<table>_tenant_insert`) is installed;
- no ledger or projection row points at a parent in a different organization;
- stock reversals keep the original product, quantity, and organization;
- every stock balance equals the signed sum of its movements and is not negative;
- every reconciled allocation satisfies `issued = effective final outcomes`;
- every visit's current version belongs to that visit and carries the stored evidence hash.

A non-zero exit code blocks the deployment. Investigate with the per-check counts in `--json` output. Never "fix" a violation by editing a ledger row: post a linked compensating record through the application.

## 4. Audit pack as restore evidence

The reports workspace (`/reports`) produces a sealed audit pack for any period. Each pack embeds `integrity.json` (the same verdict as section 3) and `manifest.json` with a SHA-256 per file; the pack's own SHA-256 is written to the `export_jobs` ledger and to the `reports.audit_pack.exported` audit event. Generate a pack immediately after every certified rehearsal so the restored copy can later be compared file-by-file.

## 5. Least privilege for the application user

The application's MySQL user needs `SELECT, INSERT, UPDATE, DELETE` on projection tables only. Grant `SELECT, INSERT` on the ledger tables; the triggers refuse `UPDATE`/`DELETE` even for users who hold them, but the grant should match the policy so an audit of `SHOW GRANTS` and the triggers agree. Migrations run under a separate deploy user that holds `TRIGGER` and `ALTER`.

## 6. Local development (SQLite)

SQLite installs the same triggers through the migration and `naturepest:verify-integrity` runs unchanged. A rehearsal against a file copy works by adding a `restored` SQLite connection whose `database` is the copied file.
