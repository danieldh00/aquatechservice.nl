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
php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan view:cache --quiet

if [ "${1:-app}" = app ]; then
  # There is one app container, so nothing else migrates at the same time.
  php artisan migrate --force
  # The pages may look different with this version.
  mkdir -p storage/framework/cache/pages
  php artisan cache:clear pages --quiet
  # Keeps Google Search Console and the figures of Microsoft Clarity up to date. What goes wrong is in the log, and the next round tries again.
  while sleep 900; do
    php artisan search-console:bijwerken || true
    php artisan clarity:bijwerken || true
  done &
  exec php-fpm --nodaemonize
fi
exec "$@"
