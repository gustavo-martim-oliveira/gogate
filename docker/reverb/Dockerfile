FROM composer:2 AS vendor

WORKDIR /app

COPY admin/composer.json admin/composer.lock ./
RUN composer install --no-scripts --prefer-dist --optimize-autoloader --ignore-platform-reqs

FROM php:8.4-cli-alpine

RUN apk add --no-cache \
        icu-dev \
        libzip-dev \
        postgresql-dev \
        postgresql-client \
        linux-headers \
        tzdata \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        posix \
        sockets \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

WORKDIR /var/www/html

COPY admin/ .
COPY --from=vendor /app/vendor ./vendor

RUN mkdir -p storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 8081

CMD ["php", "artisan", "reverb:start", "--host=0.0.0.0", "--port=8081"]
