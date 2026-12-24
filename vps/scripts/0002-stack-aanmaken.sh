#!/usr/bin/env bash
# VPS task 0002: create the stack folder, secrets and .env, build the images and start the stack.
# Usage:      sudo [TUNNEL_TOKEN=<token> | --tunnel-token-file FILE] [PHP_VERSION=8.3] ./0002-stack-aanmaken.sh [--dry-run] [--cron]
#             --cron   also start the Laravel scheduler (schedule:work)
# Needs:      0001 done; run from the checked-out repo (vps/scripts).
# Idempotent: existing secrets and .env are never overwritten; a new tunnel token replaces only the token file.
#             Re-running rebuilds the image and re-applies `up -d`.
# Rollback:   `docker compose -p aquatechservice down` (keeps data); `down -v` also wipes the databases.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

TOKEN_FILE="" CRON=0
while [ $# -gt 0 ]; do
  case "$1" in
    --dry-run) DRY_RUN=1 ;;
    --cron) CRON=1 ;;
    --tunnel-token-file) TOKEN_FILE="${2:?bestand ontbreekt}"; shift ;;
    *) die "onbekende optie: $1" ;;
  esac
  shift
done
[ "$DRY_RUN" = 1 ] || require_root
require_cmd docker openssl
docker compose version >/dev/null 2>&1 || die "docker compose-plugin ontbreekt (draai 0001)"

SECRETS_DIR="$STACK_DIR/secrets"; SITES_DIR="$STACK_DIR/sites"
log "mappen onder $STACK_DIR"
run install -d -m 0750 "$STACK_DIR" "$SITES_DIR" "$SITES_DIR/laravel" "$SITES_DIR/wordpress" "$STACK_DIR/back-ups" "$STACK_DIR/tmp"
run install -d -m 0700 "$SECRETS_DIR"
run chown 33:33 "$SITES_DIR/laravel" "$SITES_DIR/wordpress"

secret() {
  local file="$SECRETS_DIR/$1"
  if [ -s "$file" ]; then log "geheim $1 bestaat al"; return 0; fi
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] geheim $1 aanmaken"; return 0; fi
  ( umask 077; openssl rand -hex 24 >"$file" ); chmod 0444 "$file"; log "geheim $1 aangemaakt"
}
secret db_root_password
secret db_wordpress_password
secret db_laravel_password

# Tunnel token: from the environment or a file; an empty placeholder keeps compose happy while the tunnel is off.
if [ "$DRY_RUN" != 1 ]; then
  token=""
  if [ -n "$TOKEN_FILE" ]; then token="$(tr -d '[:space:]' <"$TOKEN_FILE")"
  elif [ -n "${TUNNEL_TOKEN:-}" ]; then token="$(printf '%s' "$TUNNEL_TOKEN" | tr -d '[:space:]')"; fi
  if [ -n "$token" ]; then
    ( umask 077; printf '%s' "$token" >"$SECRETS_DIR/tunnel_token" ); chmod 0444 "$SECRETS_DIR/tunnel_token"; log "tunnel-token opgeslagen"
  elif [ ! -e "$SECRETS_DIR/tunnel_token" ]; then
    ( umask 077; : >"$SECRETS_DIR/tunnel_token" ); chmod 0444 "$SECRETS_DIR/tunnel_token"; log "tunnel-token leeg: tunnel blijft uit"
  fi
fi

if [ ! -f "$STACK_DIR/.env" ]; then
  log ".env aanmaken"
  if [ "$DRY_RUN" != 1 ]; then
    ( umask 077
      sed -e "s#^STACK_DIR=.*#STACK_DIR=$STACK_DIR#" -e "s#^SECRETS_DIR=.*#SECRETS_DIR=$SECRETS_DIR#" \
          -e "s#^SITES_DIR=.*#SITES_DIR=$SITES_DIR#" "$VPS_DIR/.env.example" >"$STACK_DIR/.env" )
    if [ -n "${PHP_VERSION:-}" ]; then
      [[ "$PHP_VERSION" =~ ^[0-9]+\.[0-9]+$ ]] || die "PHP_VERSION moet x.y zijn"
      set_kv "$STACK_DIR/.env" PHP_VERSION "$PHP_VERSION"
      set_kv "$STACK_DIR/.env" WORDPRESS_VERSION "6-php${PHP_VERSION}-apache"
    fi
  fi
else
  log ".env bestaat al; niet gewijzigd"
fi

if [ "$DRY_RUN" != 1 ]; then
  profiles=""
  [ -s "$SECRETS_DIR/tunnel_token" ] && profiles="tunnel"
  [ "$CRON" = 1 ] && profiles="${profiles:+$profiles,}cron"
  set_kv "$STACK_DIR/.env" COMPOSE_PROFILES "$profiles"
  use_stack
  dc config -q || die "compose-configuratie ongeldig"
fi

log "images bouwen en starten"
if [ "$DRY_RUN" = 1 ]; then
  log "[dry-run] docker compose build + up -d"
else
  # The Laravel container needs a docroot; an empty one is fine until 0003 restores the files.
  dc build --pull laravel
  dc up -d
  log "wachten op database"
  for _ in $(seq 1 60); do
    [ "$(dc ps --format '{{.Health}}' db 2>/dev/null)" = healthy ] && break
    sleep 2
  done
  [ "$(dc ps --format '{{.Health}}' db 2>/dev/null)" = healthy ] || die "database werd niet gezond; zie: docker compose -p aquatechservice logs db"
fi
log "klaar. Volgende: 0003 (bestanden) en 0004 (database) per site, dan 0005 (configureren)"
