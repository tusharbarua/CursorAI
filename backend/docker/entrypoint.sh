#!/bin/sh
set -eu

mkdir -p \
    storage/app/backups/db \
    storage/app/backups/documents \
    storage/app/documents \
    storage/app/images \
    storage/app/private/quotations \
    storage/app/public/quotation-templates \
    storage/app/uploads-temp \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Fail fast if the baked-in public/storage link or persistent volume is missing.
# Do not run `php artisan storage:link` here — public/ is not writable by www-data.
/usr/local/bin/alektra-validate-storage

# Production Dokploy deploys run `compose up` only — the optional `release` profile
# is not executed automatically. Bootstrap the database from the API container on boot.
if [ "${BOOTSTRAP_DATABASE:-false}" = "true" ]; then
    echo "[alektra-entrypoint] Applying pending migrations…"
    php artisan migrate --force --no-interaction

    echo "[alektra-entrypoint] Ensuring production master data…"
    set +e
    php artisan db:seed --class=ProductionMasterDataSeeder --force --no-interaction
    seed_status=$?
    set -e
    if [ "$seed_status" -ne 0 ]; then
        echo "[alektra-entrypoint] WARNING: ProductionMasterDataSeeder exited with status $seed_status; continuing startup"
    fi

    php artisan permission:cache-reset --no-interaction 2>/dev/null || php artisan cache:forget spatie.permission.cache --no-interaction 2>/dev/null || true
fi

php artisan config:cache --no-interaction
php artisan event:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

exec "$@"
