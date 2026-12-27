FROM php:8.4-fpm-alpine

RUN apk add --no-cache icu-libs libpq \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev \
    && docker-php-ext-install -j"$(nproc)" intl opcache pcntl pdo_pgsql pgsql \
    && yes '' | pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY infra/docker/php/php.ini /usr/local/etc/php/conf.d/99-app.ini

RUN mkdir -p /var/www/backend/var/cache /var/www/backend/var/log /var/www/backend/var/share \
    && chmod -R 777 /var/www/backend/var

WORKDIR /var/www/backend

EXPOSE 9000
