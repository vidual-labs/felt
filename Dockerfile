# syntax=docker/dockerfile:1

# --- Frontend assets -------------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
COPY app ./app
RUN npm run build

# --- PHP dependencies ------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative

# --- Runtime ---------------------------------------------------------------
FROM php:8.3-cli-bookworm AS app

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libicu-dev libzip-dev libpng-dev libfreetype6-dev libjpeg62-turbo-dev unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip gd bcmath pcntl opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/felt.ini

WORKDIR /var/www/felt
COPY --from=vendor /app /var/www/felt
COPY --from=assets /app/public/build /var/www/felt/public/build
COPY docker/entrypoint.sh /usr/local/bin/felt-entrypoint

RUN chmod +x /usr/local/bin/felt-entrypoint \
    && useradd --create-home --uid 1000 felt \
    && mkdir -p storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R felt:felt storage bootstrap/cache

USER felt
EXPOSE 8000
ENTRYPOINT ["felt-entrypoint"]
CMD ["web"]
