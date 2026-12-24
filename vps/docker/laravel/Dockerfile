ARG PHP_VERSION=8.3
FROM composer:2 AS composer
FROM php:${PHP_VERSION}-fpm-alpine
RUN set -eux; \
    apk add --no-cache icu-libs libzip libpng libjpeg-turbo freetype libwebp oniguruma; \
    apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev libwebp-dev oniguruma-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli bcmath intl zip gd exif pcntl opcache; \
    apk del .build; \
    # uid 33 like Debian's www-data, so the WordPress and Laravel site folders share one owner.
    sed -i 's/^www-data:x:82:82/www-data:x:33:33/' /etc/passwd; \
    sed -i 's/^www-data:x:82:/www-data:x:33:/' /etc/group
COPY --from=composer /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
