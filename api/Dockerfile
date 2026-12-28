# API de Plannio - PHP 8.4

# Etapa 1: dependencias con PHP 8.4 y extensiones necesarias
FROM php:8.4-cli-alpine AS vendor

RUN apk add --no-cache \
    postgresql-libs \
    libsodium \
    icu-libs \
    libzip \
    $PHPIZE_DEPS \
    postgresql-dev \
    libsodium-dev \
    icu-dev \
    libzip-dev \
    linux-headers \
 && docker-php-ext-install pdo_pgsql sodium intl zip pcntl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./

RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader

# Etapa 2: aplicación Laravel
FROM php:8.4-fpm-alpine AS app

# ffmpeg lee la duración de los videos y prepara el formato que pide cada red (p. ej. JPEG para Instagram).
RUN apk add --no-cache postgresql-libs libsodium icu-libs libzip fcgi ffmpeg \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS postgresql-dev libsodium-dev icu-dev libzip-dev linux-headers \
 && docker-php-ext-install pdo_pgsql sodium intl zip pcntl opcache \
 && pecl install redis && docker-php-ext-enable redis \
 && apk del .build

WORKDIR /var/www/api

COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY docker/plannio.ini /usr/local/etc/php/conf.d/zz-plannio.ini

RUN mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && APP_ENV=local php artisan package:discover --ansi \
 && chown -R www-data:www-data storage bootstrap/cache

USER www-data
EXPOSE 9000
CMD ["php-fpm"]
