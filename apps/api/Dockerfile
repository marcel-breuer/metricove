# Vendor sources are platform-independent PHP (no scripts, no autoloader), so
# resolve them on the native builder platform instead of under QEMU.
FROM --platform=$BUILDPLATFORM serversideup/php:8.6-cli-bookworm AS vendor

WORKDIR /var/www/html

COPY apps/api/composer.json apps/api/composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --no-autoloader \
    --prefer-dist

FROM serversideup/php:8.6-fpm-bookworm AS runtime

LABEL org.opencontainers.image.source="https://github.com/marcel-breuer/metricove"

USER root
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl gnupg poppler-utils tesseract-ocr tesseract-ocr-eng tesseract-ocr-deu \
    && curl --fail --silent --show-error https://www.postgresql.org/media/keys/ACCC4CF8.asc | gpg --dearmor -o /usr/share/keyrings/postgresql.gpg \
    && echo 'deb [signed-by=/usr/share/keyrings/postgresql.gpg] https://apt.postgresql.org/pub/repos/apt bookworm-pgdg main' > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client-17 \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions pdo_pgsql redis

# The base image ships PHP-FPM with OPcache off, which recompiles the framework on
# every request. validate_timestamps stays off: code is baked into the image, so
# do not bind-mount sources over this stage. CLI (worker, scheduler, artisan) stays
# off: a per-process cache only adds compile time and memory there.
ENV PHP_OPCACHE_ENABLE=1
RUN echo 'opcache.enable_cli=0' > /usr/local/etc/php/conf.d/zzz-metricove-opcache-cli.ini

WORKDIR /var/www/html

COPY --chown=www-data:www-data apps/api/app ./app
COPY --chown=www-data:www-data apps/api/bootstrap ./bootstrap
COPY --chown=www-data:www-data apps/api/config ./config
COPY --chown=www-data:www-data apps/api/database ./database
COPY --chown=www-data:www-data apps/api/public ./public
COPY --chown=www-data:www-data apps/api/resources ./resources
COPY --chown=www-data:www-data apps/api/routes ./routes
COPY --chown=www-data:www-data apps/api/storage ./storage
COPY --chown=www-data:www-data apps/api/artisan ./artisan
COPY --chown=www-data:www-data apps/api/composer.json ./composer.json
COPY --from=vendor --chown=www-data:www-data /var/www/html/vendor ./vendor

RUN mkdir -p \
        bootstrap/cache \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && chown -R www-data:www-data bootstrap/cache storage \
    && chmod -R u+rwX,go-rwx bootstrap/cache storage

USER www-data
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction --no-scripts \
    && php artisan package:discover --ansi --no-interaction

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 CMD ["php-fpm-healthcheck"]

FROM serversideup/php:8.6-cli-bookworm AS test

WORKDIR /var/www/html

USER root
RUN apt-get update \
    && apt-get install -y --no-install-recommends poppler-utils tesseract-ocr tesseract-ocr-eng tesseract-ocr-deu \
    && rm -rf /var/lib/apt/lists/*

COPY --chown=www-data:www-data apps/api/ ./
COPY --chown=www-data:www-data docs/ /var/docs/
COPY --chown=www-data:www-data README.md /var/README.md

USER www-data
RUN touch .env \
    && composer install \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --no-scripts \
    && composer dump-autoload --no-interaction --no-scripts \
    && php artisan package:discover --ansi --no-interaction \
    && composer test
