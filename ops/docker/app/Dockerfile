# syntax=mirror.gcr.io/docker/dockerfile:1
# Laravel (PHP-FPM) and, with the command `ssr`, the Node server that renders the Vue pages.
# Build from the repo root: docker build -f ops/docker/app/Dockerfile .

FROM mirror.gcr.io/library/php:8.5-fpm-alpine@sha256:63f9ff562ce08e04f67ea19cf55d278e27a2995d0b452528f339627a74af2c7f AS base
# apk upgrade: security fixes released after the base image.
RUN set -eux; \
    apk upgrade --no-cache; \
    apk add --no-cache libpq nodejs; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev; \
    docker-php-ext-install -j"$(nproc)" pdo_pgsql; \
    apk del .build-deps; \
    rm -rf /tmp/* /usr/src/php*
WORKDIR /var/www/html

FROM mirror.gcr.io/library/node:24-alpine@sha256:0b019592717d952c939500c73f855a8441f7b6d0b9ad4b4cdcaf086c7de477c4 AS pages
WORKDIR /build/frontend
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY frontend/ ./
RUN npm run build-only

FROM base AS vendor
COPY --from=mirror.gcr.io/library/composer:2@sha256:7300b1d7254fa3d1db0d6b30f006f7898fc768f28db6720607cb66e59566032f /usr/bin/composer /usr/bin/composer
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
COPY backend/ ./
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative && rm -f bootstrap/cache/*.php

FROM base AS runtime
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr SITE_CAPTURED_PATH=/var/www/captured
COPY ops/docker/app/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY ops/docker/app/fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY ops/docker/app/entrypoint.sh /usr/local/bin/app-entrypoint
COPY --from=vendor /var/www/html /var/www/html
# Laravel reads the names of the built files here; nginx serves the files themselves.
COPY --from=pages /build/backend/public/build/manifest.json /var/www/html/public/build/manifest.json
COPY --from=pages /build/backend/bootstrap/ssr /var/www/html/bootstrap/ssr
# The captured pages, until the content comes from the database.
COPY index.html sitemap.xml /var/www/captured/
COPY contact /var/www/captured/contact
COPY diensten /var/www/captured/diensten
COPY hvtberegening /var/www/captured/hvtberegening
COPY levering-producten /var/www/captured/levering-producten
COPY offerte-aanvragen /var/www/captured/offerte-aanvragen
COPY over-ons /var/www/captured/over-ons
COPY project /var/www/captured/project
COPY projecten /var/www/captured/projecten
COPY sitemap /var/www/captured/sitemap
# The code is read-only for the runtime user; only storage/ and bootstrap/cache/ are writable.
RUN chmod 0755 /usr/local/bin/app-entrypoint && chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 9000
ENTRYPOINT ["app-entrypoint"]
CMD ["app"]
