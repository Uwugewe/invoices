FROM php:8.4-fpm-alpine

ARG UID=1000
ARG GID=1000

RUN apk add --no-cache icu-libs libpq libzip git unzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev libzip-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql bcmath opcache pcntl zip \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini

# Run as the host UID/GID (set in .env, see README) so the container can write to the bind
# mount and files created by composer/artisan belong to the host user. The GID may already
# exist in the image (e.g. 20 on macOS); then the user joins that group.
RUN group="$(getent group ${GID} | cut -d: -f1)" \
    && if [ -z "$group" ]; then addgroup -g ${GID} app && group=app; fi \
    && adduser -D -u ${UID} -G "$group" app \
    && sed -i 's/^user = .*/;user = app/; s/^group = .*/;group = app/' /usr/local/etc/php-fpm.d/www.conf

USER app
WORKDIR /var/www/backend
