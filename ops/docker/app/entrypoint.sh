#!/bin/sh
# First argument picks the role: `app` (PHP-FPM, default), `ssr` (renders the Vue pages) or any other command.
# Secrets come as files: <NAME>_FILE=/run/secrets/... sets <NAME>.
set -eu

if [ "${1:-app}" = ssr ]; then
  exec node bootstrap/ssr/ssr.mjs
fi

for var in APP_KEY DB_PASSWORD; do
  eval "file=\${${var}_FILE:-}"
  if [ -n "$file" ]; then
    [ -r "$file" ] || { echo "entrypoint: ${var}_FILE=$file is not readable" >&2; exit 1; }
    export "$var=$(cat "$file")"
  fi
done

# Built at start, because they depend on the environment of the container.
mkdir -p "${VIEW_COMPILED_PATH:-storage/framework/views}"
php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan view:cache --quiet

if [ "${1:-app}" = app ]; then
  # Updates start one new app container, so nothing else migrates at the same time. The one of the previous release still
  # serves visitors now: a migration has to work with its code too.
  php artisan migrate --force
  # The pages of earlier releases are of no use to this one; the release that still runs makes its own again.
  mkdir -p storage/framework/cache/pages
  php artisan cache:clear pages --quiet
  # Every quarter of an hour: clears expired files of the cache, and keeps Google Search Console and the figures of Microsoft
  # Clarity up to date. What goes wrong is in the log, and the next round tries again.
  # /health looks at the time of this file to see that the rounds still run.
  touch storage/framework/background-round
  while sleep 900; do
    php artisan cache:opruimen --quiet || true
    php artisan search-console:bijwerken || true
    php artisan clarity:bijwerken || true
    touch storage/framework/background-round
  done &
  # The mails of the contact form, apart from the rounds: a slow one of those must not hold a request.
  while sleep 30; do
    php artisan aanvragen:mailen || true
  done &
  # The same requests to the AquaTech Hub, once it is connected.
  while sleep 30; do
    php artisan aanvragen:doorsturen || true
  done &
  exec php-fpm --nodaemonize
fi
exec "$@"
