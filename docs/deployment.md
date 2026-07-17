# Deployment Guide — Alektra Renewable ERP

## Prerequisites

- Docker 24+ and Docker Compose v2
- 4 GB RAM minimum (8 GB recommended for production)
- Domain + SSL certificate (production)
- PHP 8.3 with extensions: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `json`, `mbstring`, `openssl`, `pdo`, `pdo_pgsql`, `tokenizer`, `xml`, `zip`
- Composer 2.7+
- Node.js 22 LTS and npm 10+
- PostgreSQL 16+
- Redis 7+

## Quick Start (Docker)

```powershell
cd C:\Users\Dell\Projects\alektra-renewable-erp\docker
copy .env.example .env
# Edit .env: APP_KEY, DB_PASSWORD, secrets

cd ..\backend
composer install
php artisan key:generate
# Copy generated APP_KEY to docker/.env

cd ..\docker
docker compose up -d --build
docker compose exec api php artisan migrate --seed
# Prefer baking the link in the image; runtime storage:link needs write access to public/.
docker compose exec -u root api php artisan storage:link
```

Access:
- **Web UI:** http://localhost
- **API:** http://localhost/api/v1
- **MinIO Console:** http://localhost:9001

Default login: `admin@alektra.com.bd` / `password`

## Environment Variables

| Variable | Description |
|----------|-------------|
| APP_KEY | Laravel encryption key |
| DB_* | PostgreSQL credentials |
| REDIS_HOST | Cache & queue |
| AWS_* | S3/MinIO document storage |
| MAIL_* | SMTP for notifications |

## Production Checklist

1. Set `APP_ENV=production`, `APP_DEBUG=false`
2. Use managed PostgreSQL (RDS) with automated backups
3. Redis cluster for cache + queues
4. S3 bucket with versioning for documents
5. Nginx SSL via Let's Encrypt or ALB
6. Horizon or multiple `queue:work` replicas
7. `php artisan config:cache route:cache view:cache`
8. Rate limiting at edge (Cloudflare/AWS WAF)
9. Scheduled backups: `pg_dump` daily to S3
10. Log aggregation (CloudWatch/Datadog)

## Hostinger VPS Notes

- Keep `APP_ENV=production`, `APP_DEBUG=false`, and `APP_TIMEZONE=Asia/Dhaka`.
- Use HTTPS-only domain values: `APP_URL=https://erp.alektraepc.com`, `FRONTEND_URL=https://erp.alektraepc.com`, and `NEXT_PUBLIC_APP_URL=https://erp.alektraepc.com`.
- Ensure writable paths for runtime user: `backend/storage`, `backend/bootstrap/cache`, and backup directories if enabled.
- Keep all user uploads on private storage paths; do not expose `backend/storage/app/private` via web server aliasing.
- Run production caches after each release: `php artisan config:cache && php artisan route:cache && php artisan view:cache`.

## GitHub Webhook Deployment Safety (Future)

- Webhook endpoint must verify `X-Hub-Signature-256` with a secret stored in `WEBHOOK_SECRET` (never in code).
- Trigger deployment only when the payload branch is `refs/heads/main` (or your chosen production branch).
- Reject non-POST requests, invalid signatures, and missing delivery IDs.
- Deployment script should be fixed-path and non-interactive (no dynamic command construction from payload).
- Recommended flow: `git fetch --prune` -> `git checkout <prod-branch>` -> `git reset --hard origin/<prod-branch>` on a dedicated deploy clone only.
- Run guarded release steps: `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `npm ci && npm run build` (or Docker build), cache warmup, service restart.
- Write webhook/deploy logs to dedicated files and rotate them; include delivery ID, commit SHA, status, and duration.
- Protect endpoint by IP allowlist/WAF where possible, plus app-level signature verification.

## Services Topology

```
Internet → Nginx (SSL) → Next.js (frontend)
                      → PHP-FPM (Laravel API)
                      → PostgreSQL
                      → Redis (cache + queue)
                      → S3/MinIO (files)
Worker containers → Redis queue → email/PDF jobs
Scheduler → artisan schedule (payment reminders, alerts)
```

## Backup Strategy

```bash
# Database
docker compose exec postgres pg_dump -U alektra alektra_erp | gzip > backup_$(date +%F).sql.gz

# Upload to S3
aws s3 cp backup_*.sql.gz s3://alektra-backups/db/

# Documents: enable S3 versioning on alektra-documents bucket
```

## Scaling

| Component | Scale approach |
|-----------|----------------|
| API | Horizontal PHP-FPM replicas behind Nginx |
| Workers | Increase worker container count |
| Frontend | CDN for static assets; multiple Next.js instances |
| Database | Read replicas for reporting queries |
| Redis | Redis Cluster for HA |

## CI/CD (recommended)

1. GitHub Actions: lint → test → build images → push ECR
2. Deploy to ECS/Kubernetes or single VM with compose
3. Run migrations in release job before traffic shift

## Production Compose

```powershell
cd docker
copy .env.example .env
# Set APP_KEY, DB_PASSWORD, REDIS_PASSWORD, AWS_* , NEXT_PUBLIC_API_URL=https://erp.alektraepc.com/api/v1
# Place TLS certs in docker/nginx/certs/fullchain.pem and privkey.pem

docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec api php artisan migrate --force
docker compose -f docker-compose.prod.yml exec api php artisan config:cache route:cache view:cache
```

## Backup & Disaster Recovery

```bash
# Daily DB backup (also scheduled via artisan at 02:00)
./scripts/backup-db.sh

# Document archive backup (03:00 schedule)
./scripts/backup-documents.sh

# Restore database
./scripts/restore-db.sh backups/db/backup_YYYY-MM-DD_HHMMSS.sql.gz
```

Rollback migrations in production only after DB restore snapshot. Never run `migrate:rollback` on live financial data without backup verification.

## Monitoring

- Health: `GET /api/v1/health`
- Queue status (auth): `GET /api/v1/health/queue`
- Storage quota (auth): `GET /api/v1/system/storage`
- Laravel Telescope (staging only)
- Queue failed jobs: `php artisan queue:failed`
- PostgreSQL slow query log

## Troubleshooting

| Issue | Fix |
|-------|-----|
| 502 from Nginx | Check `api` container, PHP-FPM logs |
| CORS errors | Set `SANCTUM_STATEFUL_DOMAINS`, `FRONTEND_URL` in `.env` |
| Permission denied storage | `chmod -R 775 storage` inside api container |
| Queue not processing | Ensure worker container running, Redis reachable |
