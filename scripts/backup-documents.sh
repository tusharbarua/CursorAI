#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="${1:-./backups/documents}"
mkdir -p "$BACKUP_DIR"

docker compose -f docker/docker-compose.prod.yml exec -T api \
  php artisan backup:documents --path="/var/www/backend/storage/app/backups/documents"

echo "Document backup command completed. Copy archives from backend storage/backups/documents if needed."
