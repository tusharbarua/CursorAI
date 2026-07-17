# Dokploy Production Deployment

Target: `erp.alektraepc.com` on Hostinger VPS `200.97.170.22`.

DNS currently resolves the target hostname to `200.97.170.22`. Reconfirm it immediately before enabling the certificate.

## 1. Prerequisites

- Dokploy and its Traefik proxy are healthy.
- Ports `80/tcp` and `443/tcp` are open only for Traefik.
- PostgreSQL and Redis ports are not publicly allowed by the VPS firewall.
- The Git repository and `main` branch contain the approved release commit.
- A backup destination outside the application container is mounted and monitored.

Do not copy any local `.env`, SQL dump, incident-backup directory, or upload directory into the Git repository or image.

## 2. Create managed PostgreSQL

In Dokploy, open the production project and create a PostgreSQL database:

1. Choose PostgreSQL 16.
2. Set database name `alektra_erp` and application user `alektra_app`.
3. Reuse the approved production credentials if the database already exists. Do not regenerate or replace them during application deployment.
4. Disable public/external port exposure.
5. Confirm the database is attached to Dokploy's external `dokploy-network`. The Compose file attaches `api`, `worker`, `scheduler`, and `release` to that same network.
6. Record the exact internal hostname shown by Dokploy as `DB_HOST`; never infer it from the display label or use `localhost` from an application container.
7. Set `DB_SSLMODE=require` when the managed database endpoint supports TLS; otherwise use `prefer` only on the private Dokploy network.

Do not seed an existing production database.

## 3. Create the Compose application

In the Dokploy production project:

1. Select **Create Service > Compose**.
2. Select the Git provider/repository for Alektra ERP.
3. Set branch to `main`.
4. Set Compose path to `compose.dokploy.yml`.
5. Keep automatic TLS and public routing out of the Compose YAML; Traefik owns both.
6. Paste the variables from `docker/.env.production.example` into Dokploy's Environment panel and replace every placeholder.
7. Treat `APP_KEY`, `DB_PASSWORD`, `REDIS_PASSWORD`, `MAIL_PASSWORD`, and all `AWS_*` credentials as secrets. Never use them as Docker build arguments.
8. Set `APP_BUILD_ID` to the deployed Git commit SHA and rebuild whenever a `NEXT_PUBLIC_*` value changes.

Generate `APP_KEY` once with `php artisan key:generate --show`. Retain it in the secret store across all deployments; changing it invalidates encrypted application data and sessions.

The external Docker network named `dokploy-network` must already exist; Dokploy creates it. Do not rename it or ask Compose to create a separate network with that name.

## 4. Configure persistent storage

The Compose project creates two stable Docker volumes:

- `alektra_app_storage` initialized by `storage-init`, mounted at `/var/www/backend/storage/app` in `api`, `worker`, `scheduler`, and `release`, and read-only at the same path in `gateway`.
- `alektra_redis_data` mounted at `/data` in Redis.

The one-shot `storage-init` service runs `alektra-init-storage-volume` as root before dependent services start. It assigns ownership to `www-data` (UID 82), sets the image-layer parent `storage/` to `755` (so Nginx can reach the volume), `storage/app` to `751`, public dirs/files to `755`/`644`, and private to `750`. It then probes filesystem access as numeric UID/GID `101:101` via `su-exec` (no `nginx` passwd entry required). A successful exit is expected; do not configure it to restart continuously. Never use mode `777`.

`public/storage -> /var/www/backend/storage/app/public` is created at **image build time** in both the API and gateway images. Do not run `php artisan storage:link` at runtime — `public/` is not writable by `www-data`, and the API entrypoint validates the baked-in symlink plus volume writability on every start.

Do not create duplicate Dokploy mounts for those paths. Confirm both volumes exist after the first deployment and never use `docker compose down --volumes`. Include `alektra_app_storage` in off-host VPS backups.

For S3-compatible storage, use private buckets, bucket versioning, server-side encryption, least-privilege credentials, and signed downloads. Change the disk variables only after copying and validating existing objects.

## 5. Configure the domain

In the Compose application's **Domains** section add:

- Domain: `erp.alektraepc.com`
- Service: `gateway`
- Container port: `8080`
- Path: `/`
- HTTPS: enabled
- Certificate provider: Dokploy/Traefik Let's Encrypt
- HTTP-to-HTTPS redirect: enabled

Do not configure Certbot, Let's Encrypt, ports `80/443`, or certificate files inside Nginx. Do not expose `frontend:3000`, `api:9000`, or `redis:6379` as domains or host ports.

After certificate issuance, confirm the certificate subject is `erp.alektraepc.com` and the HTTP URL redirects to HTTPS.

## 6. First release

Run the following from a trusted deployment shell with the production environment loaded:

```bash
bash scripts/predeploy-check.sh
docker compose -f compose.dokploy.yml build --pull
docker compose -f compose.dokploy.yml up -d gateway frontend api worker scheduler redis
docker compose -f compose.dokploy.yml --profile release run --rm release
bash scripts/postdeploy-smoke-test.sh
```

If Dokploy provides a service terminal but not a project command runner, open the `api` container terminal and run exactly:

```bash
php artisan migrate:status
php artisan migrate --force --no-interaction
```

Never substitute `migrate:fresh`, `migrate:refresh`, `db:wipe`, or the full demo `db:seed`.

The release profile applies schema migrations plus the production-safe category master seeder only:

```bash
php artisan migrate --force --no-interaction
php artisan db:seed --class=ProductCategoryMasterSeeder --force --no-interaction
```

## 7. Verify runtime services

In Dokploy, confirm:

- `gateway`, `frontend`, `api`, `worker`, `scheduler`, and `redis` are running; `storage-init` exited successfully.
- `gateway`, `frontend`, `api`, and `redis` health checks are healthy.
- Worker logs show queue processing without repeated crashes.
- Scheduler logs show the scheduler loop without overlapping duplicate instances.
- API and application logs appear on stdout/stderr and contain no credentials.
- `/up` returns HTTP 200.
- `/api/v1/health` returns HTTP 200 with database, Redis, and storage checks healthy.
- An authenticated upload survives an application rebuild.

## 8. Deploy updates

1. Confirm the release commit is on `main`.
2. Run `scripts/predeploy-check.sh`; retain the validated dump and checksum off-host.
3. Trigger a Dokploy rebuild/deploy (rebuild the `api` image so entrypoint changes apply).
4. On each deploy the `api` container runs pending migrations and the idempotent `ProductCategoryMasterSeeder` automatically (`BOOTSTRAP_DATABASE=true` in `compose.dokploy.yml`). Check `api` logs for `[alektra-entrypoint] Ensuring product category master data…`.
5. Restart the worker so it loads the new code.
6. Run `scripts/postdeploy-smoke-test.sh` and a representative authenticated workflow.

Optional manual one-off (same as API boot bootstrap):

```bash
docker compose -f compose.dokploy.yml exec api php artisan migrate --force --no-interaction
docker compose -f compose.dokploy.yml exec api php artisan db:seed --class=ProductCategoryMasterSeeder --force --no-interaction
```

Or the legacy release profile:

```bash
docker compose -f compose.dokploy.yml --profile release run --rm release
```

Do not enable unattended deployment until backup verification, migration review, smoke tests, and rollback ownership are automated.

## 9. Rollback

For application-only failure, redeploy the prior Git commit and restart all services. Do not automatically run migration `down()` methods.

For an incompatible schema change, enter a maintenance window and choose one reviewed option:

- Apply a forward corrective migration.
- Point the previous app release at a separately restored empty database created from the pre-deploy dump.

Never restore over the live non-empty database. Keep the failed database intact until reconciliation is complete.

## 10. Resource baseline

Start with at least 4 vCPU, 8 GB RAM, and sufficient SSD capacity for database growth, images, uploads, Docker layers, and two backup generations. Monitor memory, disk, queue latency, PostgreSQL connections, and response latency before applying container limits. Reserve capacity for Traefik, Dokploy, PostgreSQL, and image builds.
