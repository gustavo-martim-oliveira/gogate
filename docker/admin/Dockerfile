FROM node:22-alpine AS assets

WORKDIR /app

ARG VITE_REVERB_APP_KEY=gogate-local-reverb-key
ARG VITE_REVERB_HOST=localhost
ARG VITE_REVERB_PORT=8081
ARG VITE_REVERB_SCHEME=http

ENV VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY}
ENV VITE_REVERB_HOST=${VITE_REVERB_HOST}
ENV VITE_REVERB_PORT=${VITE_REVERB_PORT}
ENV VITE_REVERB_SCHEME=${VITE_REVERB_SCHEME}

COPY admin/package.json admin/package-lock.json* ./
RUN npm install --no-audit --no-fund

COPY admin/ .
RUN npm run build

FROM composer:2 AS vendor

WORKDIR /app

COPY admin/composer.json admin/composer.lock ./
RUN composer install --no-scripts --prefer-dist --optimize-autoloader --ignore-platform-reqs

FROM php:8.4-fpm-alpine

RUN apk add --no-cache \
        nginx \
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
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && mkdir -p /run/nginx /var/www/html

WORKDIR /var/www/html

COPY admin/ .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY docker/admin/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/admin/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 8000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
