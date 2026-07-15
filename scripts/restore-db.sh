#!/usr/bin/env bash
set -euo pipefail

BACKUP_FILE="${1:?Usage: restore-db.sh path/to/backup.sql.gz}"

gunzip -c "$BACKUP_FILE" | docker compose -f docker/docker-compose.prod.yml exec -T postgres \
  psql -U "${DB_USERNAME:-alektra}" "${DB_DATABASE:-alektra_erp}"

echo "Database restore completed from ${BACKUP_FILE}"
