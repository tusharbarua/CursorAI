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

php artisan config:cache --no-interaction
php artisan event:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

exec "$@"
