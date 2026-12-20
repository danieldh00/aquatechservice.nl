#!/usr/bin/env bash
# VPS task 0005: point a restored site at the new database and finish it.
# Usage:      sudo ./0005-site-configureren.sh --site <laravel|wordpress> [--url https://<host>] [--old-url https://<old host>] [--composer] [--dry-run]
#   wordpress: patches DB_NAME/DB_USER/DB_PASSWORD/DB_HOST in wp-config.php; with --url and --old-url runs
#              `wp search-replace` over all tables (serialized data safe) and sets home/siteurl.
#   laravel:   sets DB_* in .env (created from .env.example when missing), APP_URL with --url, creates the storage
#              folders, links storage; --composer runs `composer install --no-dev` when vendor/ is missing.
#              APP_KEY is never generated: take it from the old site's .env (needed for sessions and encrypted data).
# Needs:      0002, 0003 and 0004 done.
# Idempotent: yes; a config file is saved once as <file>.voor-herstel before the first change.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

SITE="" URL="" OLD_URL="" COMPOSER=0
while [ $# -gt 0 ]; do
  case "$1" in
    --site) SITE="${2:-}"; shift ;;
    --url) URL="${2:-}"; shift ;;
    --old-url) OLD_URL="${2:-}"; shift ;;
    --composer) COMPOSER=1 ;;
    --dry-run) DRY_RUN=1 ;;
    *) die "onbekende optie: $1" ;;
  esac
  shift
done
for u in "$URL" "$OLD_URL"; do [ -z "$u" ] || [[ "$u" =~ ^https?://[A-Za-z0-9._:/-]+$ ]] || die "ongeldige URL: $u"; done
[ "$DRY_RUN" = 1 ] || require_root
use_stack
check_site "$SITE"
pw="$(cat "$DB_SECRET")"
dir="$SITES_DIR/$SITE"
[ -d "$dir" ] || die "$dir ontbreekt; draai 0003"

save_once() { [ -e "$1.voor-herstel" ] || run cp -p "$1" "$1.voor-herstel"; }

configure_wordpress() {
  local cfg="$dir/wp-config.php" key val
  if [ -f "$cfg" ]; then
    save_once "$cfg"
    if [ "$DRY_RUN" = 1 ]; then log "[dry-run] wp-config.php: DB_NAME=$DB_NAME DB_USER=$DB_USER DB_HOST=db"
    else
      for kv in "DB_NAME=$DB_NAME" "DB_USER=$DB_USER" "DB_PASSWORD=$pw" "DB_HOST=db"; do
        key="${kv%%=*}"; val="${kv#*=}"
        grep -qE "define\( *['\"]$key['\"]" "$cfg" || die "define('$key') niet gevonden in wp-config.php"
        sed -E -i "s#(define\( *['\"]$key['\"] *, *)['\"][^'\"]*['\"]#\1'$val'#" "$cfg"
      done
      log "wp-config.php wijst naar database $DB_NAME"
    fi
  else
    log "geen wp-config.php: de WordPress-container maakt er één uit de omgevingsvariabelen"
  fi
  if [ -n "$URL" ] && [ -n "$OLD_URL" ]; then
    log "search-replace $OLD_URL -> $URL"
    run dc run --rm wpcli wp --path=/var/www/html search-replace "$OLD_URL" "$URL" --all-tables --skip-columns=guid
    run dc run --rm wpcli wp --path=/var/www/html option update home "$URL"
    run dc run --rm wpcli wp --path=/var/www/html option update siteurl "$URL"
  fi
  run dc up -d wordpress
}

configure_laravel() {
  local env="$dir/.env"
  if [ ! -f "$env" ]; then
    [ -f "$dir/.env.example" ] || die "geen .env en geen .env.example in $dir"
    run cp "$dir/.env.example" "$env"; log ".env aangemaakt uit .env.example: vul APP_KEY van de oude site in"
  fi
  save_once "$env"
  if [ "$DRY_RUN" != 1 ]; then
    set_kv "$env" DB_CONNECTION mysql; set_kv "$env" DB_HOST db; set_kv "$env" DB_PORT 3306
    set_kv "$env" DB_DATABASE "$DB_NAME"; set_kv "$env" DB_USERNAME "$DB_USER"; set_kv "$env" DB_PASSWORD "$pw"
    [ -z "$URL" ] || set_kv "$env" APP_URL "$URL"
    chown 33:33 "$env"; chmod 0640 "$env"
    grep -qE '^APP_KEY=.+' "$env" || log "WAARSCHUWING: APP_KEY is leeg; zet de sleutel van de oude site (nooit een nieuwe genereren)"
  fi
  run install -d -o 33 -g 33 "$dir/storage/framework/cache" "$dir/storage/framework/sessions" "$dir/storage/framework/views" "$dir/storage/logs" "$dir/bootstrap/cache"
  run chown -R 33:33 "$dir/storage" "$dir/bootstrap/cache"
  if [ "$COMPOSER" = 1 ] && [ ! -d "$dir/vendor" ]; then
    run dc run --rm --user 33:33 laravel composer install --no-dev --optimize-autoloader --no-interaction
  fi
  [ -d "$dir/vendor" ] || [ "$DRY_RUN" = 1 ] || log "WAARSCHUWING: vendor/ ontbreekt; draai opnieuw met --composer"
  run dc run --rm --user 33:33 laravel php artisan storage:link --force
  run dc up -d laravel laravel-web
  run dc restart laravel
}

"configure_$SITE"
log "klaar. Controle: docker compose -p aquatechservice ps ; routeer de hostnaam in Cloudflare (zie README)"
