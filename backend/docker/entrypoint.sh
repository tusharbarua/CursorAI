#!/bin/sh
set -eu

mkdir -p \
    storage/app/backups/db \
    storage/app/backups/documents \
    storage/app/documents \
    storage/app/images \
    storage/app/private \
    storage/app/public \
    storage/app/uploads-temp \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Production Dokploy deploys run `compose up` only — the optional `release` profile
# is not executed automatically. Bootstrap the database from the API container on boot.
if [ "${BOOTSTRAP_DATABASE:-false}" = "true" ]; then
    echo "[alektra-entrypoint] Applying pending migrations…"
    php artisan migrate --force --no-interaction

    echo "[alektra-entrypoint] Ensuring production master data…"
    php artisan db:seed --class=ProductionMasterDataSeeder --force --no-interaction
    php artisan permission:cache-reset --no-interaction || true
    php artisan storage:link --no-interaction || true
fi

php artisan config:cache --no-interaction
php artisan event:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

exec "$@"
