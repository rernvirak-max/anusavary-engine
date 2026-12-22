#!/bin/sh
set -e

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is required" >&2
    exit 1
fi

php artisan config:cache
php artisan route:cache

# API runs as www-data; the queue worker writes derivatives as root.
# Hand the shared volume back to www-data so thumb/web stay readable.
if [ -d storage/app/private ]; then
    chown -R www-data:www-data storage bootstrap/cache || true
fi

exec "$@"
