# syntax=docker/dockerfile:1
#
# The production image for Coolify (Dockerfile build pack): Nginx, PHP-FPM, Horizon and
# the scheduler in one container under supervisord, listening on port 8080, so Coolify can
# replace it with a rolling update gated by the health check below. Reasons and the setup
# in Coolify: docs/adr/0008-deployment-coolify-cloudflare.md and docs/RUNBOOK.md.

ARG PHP_VERSION=8.4
ARG NODE_VERSION=24
# The MariaDB server's version: backups use this client's mariadb-dump (ADR 0008).
ARG MARIADB_VERSION=12.3

# --- PHP runtime with the extensions and image tools the app needs --------------------
FROM php:${PHP_VERSION}-fpm-bookworm AS base

ARG MARIADB_VERSION

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

# redis is pinned: 6.4.0 asks about a new serializer that install-php-extensions answers wrongly.
# mariadb-client comes from MariaDB's own signed repository: Debian 12 ships 10.11.
RUN install-php-extensions bcmath exif gd imagick intl opcache pcntl pdo_mysql redis-6.3.0 zip \
    && curl -fsSL https://supplychain.mariadb.com/mariadb-keyring-2019.gpg -o /usr/share/keyrings/mariadb-keyring.gpg \
    && echo "deb [signed-by=/usr/share/keyrings/mariadb-keyring.gpg] https://dlm.mariadb.com/repo/mariadb-server/${MARIADB_VERSION}/repo/debian bookworm main" \
        > /etc/apt/sources.list.d/mariadb.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends \
        nginx supervisor curl ca-certificates mariadb-client \
        jpegoptim optipng pngquant gifsicle webp libavif-bin libheif1 \
        libmagickcore-6.q16-6-extra \
        python3 python3-venv \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default /usr/local/etc/php-fpm.d/zz-docker.conf

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-sarh.ini

# Reads photos of drivers' papers (reader/, ADR 0010); the queue starts it once per photo.
COPY reader/requirements.txt /tmp/reader-requirements.txt
RUN python3 -m venv /opt/reader \
    && /opt/reader/bin/pip install --no-cache-dir --disable-pip-version-check -r /tmp/reader-requirements.txt \
    && rm /tmp/reader-requirements.txt

WORKDIR /var/www/html

# --- Composer packages (no dev) ---------------------------------------------------------
FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
# The scripts publish Filament's assets (public/js/filament, public/css/filament).
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && composer run-script post-autoload-dump

# --- Front-end build ---------------------------------------------------------------------
FROM node:${NODE_VERSION}-bookworm-slim AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# The front-end reads two things from vendor/: Livewire's ES module (resources/js/app.js)
# and Laravel's pagination views (Tailwind sources in resources/css/app.css).
COPY --from=vendor /var/www/html/vendor/livewire/livewire/dist vendor/livewire/livewire/dist
COPY --from=vendor /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build

# --- Final image ---------------------------------------------------------------------------
FROM base AS app

COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/www.conf
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/sarh-entrypoint
COPY --from=vendor --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build

RUN ln -sfn ../storage/app/public public/storage \
    && chmod +x /usr/local/bin/sarh-entrypoint \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 8080

# /up answers 200 only when the app, the database and Redis respond (AppServiceProvider).
HEALTHCHECK --interval=15s --timeout=5s --start-period=60s --retries=3 \
    CMD curl --fail --silent --show-error http://127.0.0.1:8080/up > /dev/null || exit 1

ENTRYPOINT ["sarh-entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisor/supervisord.conf"]
