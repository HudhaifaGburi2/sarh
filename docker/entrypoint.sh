#!/bin/sh
# Prepares the container on every start, then runs the given command (supervisord).
# Never runs route:cache or optimize: they break the localized routes (ADR 0001).
set -eu
cd /var/www/html

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
    exit 1
fi

# storage/app is the persistent volume (photos, documents, health results). On a fresh
# volume, create its folders and give them to the web user.
if [ "$(stat -c %U storage/app)" != "www-data" ]; then
    chown -R www-data:www-data storage/app
fi
mkdir -p storage/app/public/media storage/app/private
chown www-data:www-data storage/app/public storage/app/public/media storage/app/private

# su keeps the environment (Coolify's variables) but resets PATH: call PHP by its path.
artisan() {
    su -s /bin/sh -c "/usr/local/bin/php artisan $*" www-data
}

artisan config:cache
artisan event:cache
artisan view:cache
artisan route:trans:cache
artisan filament:optimize

# Coolify starts the new container while the old one still serves: migrations must keep
# the previous release working. SARH_MIGRATE=false skips them (for example on a replica).
if [ "${SARH_MIGRATE:-true}" = "true" ]; then
    artisan migrate --force --isolated
fi

# The page cache (storage/framework/cache/responses) lives inside the container, so a new
# release always starts with an empty one.

exec "$@"
