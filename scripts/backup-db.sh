#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="${1:-./backups/db}"
mkdir -p "$BACKUP_DIR"

docker compose -f docker/docker-compose.prod.yml exec -T postgres \
  pg_dump -U "${DB_USERNAME:-alektra}" "${DB_DATABASE:-alektra_erp}" \
  | gzip > "${BACKUP_DIR}/backup_$(date +%F_%H%M%S).sql.gz"

echo "Database backup completed in ${BACKUP_DIR}"
