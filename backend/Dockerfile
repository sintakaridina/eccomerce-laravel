FROM php:8.4-fpm-alpine AS base

RUN apk add --no-cache \
    git curl zip unzip libpq-dev oniguruma-dev \
    && docker-php-ext-install pdo_mysql pdo_pgsql pgsql bcmath pcntl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY composer.json ./
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-scripts \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
EXPOSE 9000

CMD ["php-fpm"]
