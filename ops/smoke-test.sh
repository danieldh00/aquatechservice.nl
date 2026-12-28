#!/usr/bin/env bash
# Builds the images, starts the whole stack with throwaway secrets, asks for a few pages and removes everything again.
# Usage: ops/smoke-test.sh            SKIP_BUILD=1 uses images that are already there.
set -euo pipefail
cd "$(dirname "$0")"

STACK_NAME="aquatechservice-smoke-$$"
SECRETS_DIR="$(mktemp -d)"
export STACK_NAME SECRETS_DIR APP_URL=http://localhost:8080
printf 'base64:%s' "$(head -c 32 /dev/urandom | base64)" > "$SECRETS_DIR/app_key"
head -c 24 /dev/urandom | base64 | tr -d '\n' > "$SECRETS_DIR/db_password"
chmod 0755 "$SECRETS_DIR"
chmod 0444 "$SECRETS_DIR"/*

cleanup() {
  status=$?
  [ "$status" = 0 ] || docker compose logs --tail 30 || true
  docker compose down --volumes --timeout 5 >/dev/null 2>&1 || true
  rm -rf "$SECRETS_DIR"
  exit "$status"
}
trap cleanup EXIT

[ -n "${SKIP_BUILD:-}" ] || docker compose build
docker compose up --detach --wait --wait-timeout 120

get() { docker compose exec -T web wget -qO - "http://127.0.0.1:8080$1"; }
# expect <address> <text>
expect() {
  local body
  body="$(get "$1")"
  if grep -qF -- "$2" <<< "$body"; then echo "ok    $1"; else echo "WRONG $1: '$2' is missing" >&2; exit 1; fi
}

expect / 'data-server-rendered="true"'
expect /over-ons '<title data-inertia>Over Aquatech Service</title>'
expect '/diensten/water-&-pomptechniek' 'Op zoek naar een waterpomp?'
expect /sitemap.xml '<loc>https://aquatechservice.nl/contact</loc>'
expect /robots.txt 'Sitemap:'
docker compose exec -T web wget -qSO /dev/null http://127.0.0.1:8080/css/style.css 2>&1 | grep -qi 'X-Robots-Tag: noindex' \
  || { echo 'WRONG no noindex outside aquatechservice.nl' >&2; exit 1; }
echo 'ok    noindex outside aquatechservice.nl'
expect /css/style.css 'service_block'
asset="$(get / | grep -oE '/build/assets/app-[^"]+\.js' | head -1)"
expect "$asset" 'function'
docker compose exec -T app sh -c 'DB_PASSWORD=$(cat "$DB_PASSWORD_FILE") php -r "new PDO(\"pgsql:host=db;dbname=aquatechservice\", \"app\", getenv(\"DB_PASSWORD\"));"'
echo 'ok    PostgreSQL'
docker stats --no-stream --format '{{.Name}} {{.MemUsage}}' $(docker compose ps -q)
