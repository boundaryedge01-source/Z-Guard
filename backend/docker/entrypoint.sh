#!/bin/sh
# Container web: siapkan storage, migrasi database pusat + semua tenant, cache konfigurasi.
# Container queue/scheduler cukup menjalankan perintahnya (migrasi dilakukan container web).
set -e

cd /app

if [ "$1" = "frankenphp" ]; then
    mkdir -p storage/app/public storage/app/private storage/framework/cache storage/framework/sessions \
        storage/framework/views storage/logs
    php artisan storage:link --force >/dev/null 2>&1 || true

    if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
        php artisan migrate --force
        php artisan tenants:migrate --force
    fi
fi

php artisan optimize >/dev/null

exec docker-php-entrypoint "$@"
