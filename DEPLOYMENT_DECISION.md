# Deployment Decision: Dokploy Compose

## Decision

Deploy Alektra ERP from `compose.dokploy.yml` as one Dokploy Compose application. Dokploy/Traefik owns public ports, TLS certificates, redirects, and certificate renewal. The application exposes only the `gateway` service on internal port `8080`.

The runtime contains:

- `gateway`: non-root Nginx, routing `/api/*` and `/up` to PHP-FPM and all other requests to Next.js.
- `frontend`: non-root Next.js 15 standalone server on port `3000`.
- `api`: non-root PHP 8.3 FPM process on port `9000`.
- `worker`: dedicated Laravel Redis queue worker with graceful shutdown.
- `scheduler`: dedicated Laravel scheduler process.
- `storage-init`: one-shot root helper that initializes the persistent volume, then exits before non-root Laravel services start.
- `redis`: authenticated Redis 7 with append-only persistence.
- `release`: manually invoked migration service in the `release` profile.
- PostgreSQL: an external Dokploy-managed PostgreSQL 16 database. It is never published by this Compose project.

## Why Compose

The ERP requires multiple independently supervised processes, persistent Redis state, shared application uploads, deterministic image builds, and an explicit one-off release action. A single Dockerfile deployment would either combine unrelated processes or leave the worker and scheduler unmanaged. Kubernetes would add operational complexity that is not justified for one Hostinger VPS.

## Persistence

`app_storage` persists `/var/www/backend/storage/app` and is shared read/write by Laravel services and read-only by Nginx. This protects local uploads and generated files across image replacement. `redis_data` persists Redis append-only data.

The preferred long-term document-storage option is an S3-compatible private bucket with versioning and lifecycle policies. Until that migration is completed, the Dokploy `app_storage` volume is mandatory and must be included in VPS backups. Logs go to container stderr and are intentionally not stored in the application volume.

## Release and rollback contract

Production deployment never runs `migrate:fresh`, `migrate:refresh`, `db:wipe`, or automatic seeders. The release sequence is:

1. Create and validate a PostgreSQL backup.
2. Build and start the new immutable images.
3. Run the `release` profile once with `php artisan migrate --force`.
4. Restart long-running workers and run external smoke tests.

Application rollback means redeploying the preceding Git commit/image. Database migrations are forward-only by default; schema rollback is performed only after migration-specific review. A full database restore always targets a newly created empty database and requires a maintenance window.

## Security boundaries

Only Traefik reaches Nginx. PHP-FPM, Next.js, Redis, and PostgreSQL have no host-published ports. Nginx preserves Traefik forwarding headers, Laravel validates trusted hosts, and API authorization remains authoritative. Browser bearer tokens are session-scoped rather than stored persistently.

## Rejected alternatives

- The existing development Compose files bundle PostgreSQL/MinIO, publish ports, and contain local defaults; they are not production deployment definitions.
- A manual host installation is not deterministic and complicates rollback.
- TLS inside Nginx would conflict with Dokploy's Traefik certificate lifecycle.
