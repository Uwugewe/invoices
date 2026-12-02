FROM php:8.4-fpm-alpine

ARG UID=1000
ARG GID=1000

RUN apk add --no-cache icu-libs libpq libzip git unzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev libzip-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql bcmath opcache pcntl zip \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini

# Run as the host UID/GID so files created by composer/artisan in the bind mount
# are not owned by root.
RUN addgroup -g ${GID} app \
    && adduser -D -u ${UID} -G app app \
    && sed -i 's/^user = .*/;user = app/; s/^group = .*/;group = app/' /usr/local/etc/php-fpm.d/www.conf

USER app
WORKDIR /var/www/backend
