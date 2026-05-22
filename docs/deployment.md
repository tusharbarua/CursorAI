# Deployment Guide — Alektra Renewable ERP

## Prerequisites

- Docker 24+ and Docker Compose v2
- 4 GB RAM minimum (8 GB recommended for production)
- Domain + SSL certificate (production)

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
docker compose exec api php artisan storage:link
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
# Set APP_KEY, DB_PASSWORD, REDIS_PASSWORD, AWS_* , NEXT_PUBLIC_API_URL=https://erp.alektra.com.bd/api/v1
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
