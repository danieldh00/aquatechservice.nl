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
# Only a page that the ssr container rendered is kept, so this tests both.
headers="$(docker compose exec -T web wget -qSO /dev/null http://127.0.0.1:8080/over-ons 2>&1)"
grep -qi 'X-Page-Cache: hit' <<< "$headers" || { echo "WRONG /over-ons does not come from the cache" >&2; exit 1; }
! grep -qi 'Set-Cookie' <<< "$headers" || { echo "WRONG the public site sets a cookie" >&2; exit 1; }
echo 'ok    page cache'
expect /login 'LoginPage'
# First the whole answer, then grep: in a pipe `grep -q` stops at the first hit, and with pipefail the broken pipe of the command
# before it then fails the test now and then.
made="$(docker compose exec -T app php artisan cms:gebruiker smoke@example.com)"
grep -q Wachtwoord <<< "$made" || { echo 'WRONG cms:gebruiker' >&2; exit 1; }
docker compose exec -T app php artisan search-console:bijwerken
# An image from the CMS is on the volume of `app`, one of the old site in the image of `web`.
docker compose exec -T app sh -c 'mkdir -p storage/app/public/images && echo smoke-image > storage/app/public/images/1_smoke.png'
expect /storage/images/1_smoke.png smoke-image
expect /storage/images/1716884972_hvt-beregening-beregeningstechniek.webp WEBP
# Kept first, mailed after the answer; without settings that ends in an error with the request.
answer="$(docker compose exec -T web wget -qO - --header 'Accept: application/json' \
  --post-data 'first_name=Smoke&last_name=Test&email=smoke@example.com&message=Test' \
  http://127.0.0.1:8080/contact/vraag/indienen)"
grep -qF 'bedankt' <<< "$answer" || { echo 'WRONG the answer of the contact form' >&2; exit 1; }
sleep 1
[ "$(docker compose exec -T db psql -U app -d aquatechservice -Atc 'select count(mail_error) from contact_requests')" = 1 ] \
  || { echo 'WRONG the contact form' >&2; exit 1; }
echo 'ok    contact form'
# upload <address> <megabytes>: the status of a form with a photo of that size.
upload() {
  docker compose exec -T web sh -c 'head -c "$2"000000 /dev/zero > /tmp/photo.png; curl -s -o /dev/null -w "%{http_code}" -H "Accept: application/json" \
    -F "photo=@/tmp/photo.png" "http://127.0.0.1:8080$1"; rm /tmp/photo.png' sh "$1" "$2"
}
# 422 is Laravel, that got all of it and misses the other fields; 413 is nginx.
[ "$(upload /contact/vraag/indienen 9)" = 422 ] || { echo 'WRONG a photo with the contact form' >&2; exit 1; }
[ "$(upload /contact/vraag/indienen 14)" = 413 ] || { echo 'WRONG a photo that is too large' >&2; exit 1; }
[ "$(upload /login 2)" = 413 ] || { echo 'WRONG a large request to another address' >&2; exit 1; }
echo 'ok    uploads'
docker compose exec -T app php artisan cache:opruimen
expect /robots.txt 'Sitemap:'
headers="$(docker compose exec -T web wget -qSO /dev/null http://127.0.0.1:8080/css/style.css 2>&1)"
grep -qi 'X-Robots-Tag: noindex' <<< "$headers" || { echo 'WRONG no noindex outside aquatechservice.nl' >&2; exit 1; }
echo 'ok    noindex outside aquatechservice.nl'
# What only counts on the real address. Over the address of the container, because only a private network is a trusted sender.
for host in aquatechservice.nl www.aquatechservice.nl; do
  headers="$(docker compose exec -T web sh -c 'wget -qSO /dev/null --header "Host: $1" --header "Cf-Connecting-Ip: 203.0.113.9" \
    "http://$(hostname -i | cut -d" " -f1):8080/over-ons?smoke"' sh "$host" 2>&1)"
  grep -q ' 200' <<< "$headers" || { echo "WRONG $host does not answer" >&2; exit 1; }
  ! grep -qi 'X-Robots-Tag' <<< "$headers" || { echo "WRONG $host is hidden from search engines" >&2; exit 1; }
done
log="$(docker compose logs --no-log-prefix web)"
grep -q '^203\.0\.113\.9 .*"GET /over-ons"' <<< "$log" || { echo 'WRONG the address of the visitor' >&2; exit 1; }
echo 'ok    aquatechservice.nl is for search engines, and visitors keep their own address'
expect /css/style.css 'service_block'
asset="$(get / | grep -oE '/build/assets/app-[^"]+\.js' | sed -n 1p)"
expect "$asset" 'function'
# What a page from before an update asks for: the web container keeps the built files of earlier releases on a volume.
docker compose exec -T web sh -c 'echo earlier-build > /srv/kept/build/assets/earlier.js'
expect /build/assets/earlier.js earlier-build
docker stats --no-stream --format '{{.Name}} {{.MemUsage}}' $(docker compose ps -q)
