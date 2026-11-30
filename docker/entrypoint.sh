#!/bin/sh
set -e

# Cached at boot, not build: config cache bakes in the runtime env vars
php artisan optimize
php artisan filament:optimize

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
fi

# Caches above were written as root; Apache workers run as www-data
if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data storage bootstrap/cache
fi

exec "$@"
