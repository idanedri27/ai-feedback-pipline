FROM php:8.2-fpm-alpine

# pdo_pgsql for Postgres; libpq is the runtime lib it needs.
RUN apk add --no-cache postgresql-dev \
    && docker-php-ext-install pdo pdo_pgsql pcntl

# Composer from the official image.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --optimize-autoloader --no-scripts
COPY . .
