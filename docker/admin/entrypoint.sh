#!/bin/sh
set -eu

cd /var/www/html

mkdir -p storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

php artisan package:discover --ansi --no-interaction >/dev/null 2>&1 || true

php-fpm -D
exec nginx -g "daemon off;"
