# PostgreSQL Production Deployment

## Supported topology

Alektra ERP targets PostgreSQL 16 through Laravel's `pgsql` connection. Production uses a Dokploy-managed database reached over its internal hostname. PostgreSQL is not part of `compose.dokploy.yml` and must not publish port `5432`.

Laravel reads `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, and `DB_SSLMODE`. `DB_URL` is supported by `config/database.php`; `DATABASE_URL` is not used unless it is explicitly mapped to `DB_URL`.

## Repository audit

The migration set uses Laravel's PostgreSQL-compatible schema builder and PostgreSQL SQL where raw statements are required. Financial columns are stored as `numeric`/Laravel `decimal`, not binary floating-point columns. Foreign keys and uniqueness constraints are present on organization-scoped business records, and migration permission synchronization now tolerates a fresh database before roles are seeded.

Queue support tables (`jobs`, `job_batches`, and `failed_jobs`) are created by a forward migration so failed Redis jobs can be retained and inspected.

Known application-level limitation: some PHP resources and calculations cast decimal values to `float`. PostgreSQL remains exact, but exceptionally large or high-precision values can lose display/calculation precision in PHP or JavaScript. New financial calculations should use decimal strings plus BCMath or an audited money value object.

Production release does not run the demo `DatabaseSeeder`. It is non-idempotent and contains sample business data. Demo seeding requires `SEED_ADMIN_EMAIL` and a runtime `SEED_ADMIN_PASSWORD` of at least 12 characters.

Master product categories are version-controlled and applied safely via:

```bash
php artisan migrate --force --no-interaction
php artisan db:seed --class=ProductCategoryMasterSeeder --force --no-interaction
# or:
php artisan alektra:seed-product-categories
```

`ProductCategoryMasterSeeder` is idempotent: it creates missing categories, corrects names/slugs for known codes, restores soft-deleted master rows, and does not delete products, quotations, or other user data.

## Required pre-release checks

Use a disposable PostgreSQL 16 database, never the production database:

```bash
export APP_ENV=testing
export DB_DATABASE=alektra_erp_test
php artisan migrate:fresh --force
php artisan test
```

The destructive-command guard permits destructive commands only when `APP_ENV` is `local` or `testing`. Confirm the database name is disposable before running the command.

For production:

```bash
php artisan migrate:status
bash scripts/predeploy-check.sh
php artisan migrate --force --no-interaction
```

Review every pending migration before release, including lock duration, table rewrites, index creation, nullable-to-required changes, and backfill runtime. Large tables may require a separately planned online migration.

## Backup

Install PostgreSQL 16 client tools on the trusted backup runner. Export the production connection variables without printing them, then run:

```bash
export BACKUP_DIR=/srv/backups/alektra/postgres
export BACKUP_RETENTION_DAYS=14
bash scripts/backup-postgres.sh
```

The script:

- uses `set -Eeuo pipefail` and restrictive file permissions;
- creates a compressed custom-format dump without ownership or ACL statements;
- writes to a temporary file and publishes it only after `pg_restore --list` succeeds;
- writes a SHA-256 checksum;
- prunes only matching dump/checksum files older than the configured retention period.

Copy every validated backup and checksum to encrypted off-host storage. A backup is not considered usable until a restore rehearsal succeeds.

## Restore rehearsal and disaster recovery

Create a new empty managed PostgreSQL database and a least-privilege owner. Never point the restore script at the live database.

```bash
export DB_DATABASE=alektra_erp_restore_test
export RESTORE_CONFIRM="RESTORE alektra_erp_restore_test"
bash scripts/restore-postgres.sh /srv/backups/alektra/postgres/alektra_erp_YYYYMMDDTHHMMSSZ.dump
```

The restore script verifies the checksum when present, validates the archive, confirms the target has no user tables, and restores in one transaction with `--exit-on-error`. Afterward:

```bash
php artisan migrate:status
php artisan about
```

Point a temporary application deployment at the restored database and run authenticated smoke tests. Destroy the temporary deployment only after recording restore duration and validation results.

## Upload and document recovery

When local storage drivers are used, `/var/www/backend/storage/app` lives in Docker volume `alektra_app_storage`. Back up that volume off-host independently of PostgreSQL and restore it to the same path with ownership matching the runtime user.

When S3-compatible storage is used, enable bucket versioning, server-side encryption, and lifecycle retention. The application archive command intentionally refuses non-local disks; use provider replication/versioning for object storage.

Database and file backups must be taken within a coordinated maintenance window if records and attachments require point-in-time consistency.

## Release failure policy

- Do not run migration rollback automatically.
- Prefer a reviewed forward corrective migration.
- If full rollback is unavoidable, deploy the previous application release against a newly restored database.
- Preserve the failed database and all logs for reconciliation.
- Never drop, truncate, reseed, or overwrite the production database as an incident shortcut.

## Repository verification record

On 2026-07-15 the full migration chain completed on a fresh disposable PostgreSQL 16 database. The production `release` service applied all migrations without seeding. The Laravel suite then passed 16 tests and 50 assertions against PostgreSQL.

The backup script produced a validated custom-format dump and checksum. The restore script verified that checksum, restored into a separate empty rehearsal database in one transaction, and the restored schema contained all 116 migration records. These results validate repository behavior only; a separate rehearsal with production-size data is still required to measure downtime and storage needs.
