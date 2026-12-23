# Image produksi Z-Guard: FrankenPHP (PHP 8.3 + Caddy, HTTPS otomatis) berisi aplikasi Laravel.
# Image yang sama dipakai untuk web, queue worker, dan scheduler (lihat compose.production.yaml).
FROM dunglas/frankenphp:1-php8.3

RUN install-php-extensions pdo_mysql gd intl zip bcmath exif pcntl opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
# filament:assets menerbitkan CSS/JS panel admin (termasuk tema zguard-panel.css); tidak ada di git.
RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && mkdir -p storage/app/public storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan filament:assets

COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-zguard.ini
COPY docker/Caddyfile docker/Caddyfile.tunnel /etc/frankenphp/
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/zguard-entrypoint

ENV APP_ENV=production

ENTRYPOINT ["zguard-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
