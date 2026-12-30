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
headers="$(docker compose exec -T web wget -qSO - --header 'Host: 127.0.0.1:1234' http://127.0.0.1:8080/over-ons 2>&1)"
{ grep -qi 'X-Page-Cache: hit' <<< "$headers" && ! grep -qF '127.0.0.1:1234' <<< "$headers"; } || { echo "WRONG a port in the address makes another page" >&2; exit 1; }
echo 'ok    page cache'
# The addresses and file names from before the company was called Aquatech Service: one step, also with a slash at the end.
moved() { # <old path> <new path>
  local answer; answer="$(docker compose exec -T web wget -qSO /dev/null "http://127.0.0.1:8080$1" 2>&1 || true)"
  { [ "$(grep -c 'HTTP/1.1 30' <<< "$answer")" = 1 ] && grep -qiE "^ *Location: ${2//\?/\\?}\s*$" <<< "$answer"; } || { echo "WRONG $1 does not go to $2: $answer" >&2; exit 1; }
}
moved '/hvtberegening/zwolle/?a=b' '/beregening/zwolle?a=b'
moved "/hvtberegening/'t%20harde" /beregening/t-harde
moved '/pdf/Privacyverklaring%20HVT%20Beregening.pdf?a=b' '/pdf/privacyverklaring-aquatech-service.pdf?a=b'
moved '/pdf/Algemene%20voorwaarden%20HVT%20Beregening.pdf' /pdf/algemene-voorwaarden-aquatech-service.pdf
echo 'ok    old addresses'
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
# Kept first, mailed by the background of the app container, here right away; without settings that ends in an error with the request.
answer="$(docker compose exec -T web wget -qO - --header 'Accept: application/json' \
  --post-data 'first_name=Smoke&last_name=Test&email=smoke@example.com&message=Test' \
  http://127.0.0.1:8080/contact/vraag/indienen)"
grep -qF 'bedankt' <<< "$answer" || { echo 'WRONG the answer of the contact form' >&2; exit 1; }
docker compose exec -T app php artisan aanvragen:mailen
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
expect /health '"status":"ok"'
refused="$(docker compose exec -T web curl -s -o /dev/null -w '%{http_code}' -H 'Authorization: Bearer guess' http://127.0.0.1:8080/health/logs)"
[ "$refused" = 401 ] || { echo "WRONG the log for the status monitor: $refused" >&2; exit 1; }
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
expect /release local
release="$(docker compose exec -T web curl -s -o /dev/null -w '%{http_code}' -H 'Host: aquatechservice.nl' http://127.0.0.1:8080/release)"
[ "$release" = 404 ] || { echo 'WRONG the real address tells its version' >&2; exit 1; }

# From here on somebody means harm (docs/abuse-checks.md). A container of its own, on the side of the tunnel.
attack() { # <shell script>
  docker run --rm --init --network "${STACK_NAME}_edge" --entrypoint sh "${WEB_IMAGE:-aquatechservice-web:local}" -c "$1"
}
# Every container has an end to its memory and its log, or one of them takes the server down with it.
docker compose config --format json | jq -e 'all(.services[]; (.mem_limit | tonumber) > 0 and .logging.options["max-size"] != null and .logging.options["max-file"] != null)' >/dev/null \
  || { echo 'WRONG a container without a limit on its memory or log' >&2; exit 1; }
echo 'ok    limits of the containers'

# Uploads that hardly move, from ten visitors: more than there are PHP workers. Everybody else still gets a page that is not in the cache.
attack 'head -c 1000000 /dev/zero > /tmp/slow
  for visitor in 1 2 3 4 5 6 7 8 9 10; do for path in contact/vraag/indienen contact/vraag/indienen login bezoek; do
    curl -s -o /dev/null --limit-rate 1k -H "Cf-Connecting-Ip: 198.51.100.$visitor" -F "photo=@/tmp/slow" "http://web:8080/$path" &
  done; done
  sleep 2
  jobs | grep -c Running > /tmp/slow-running; [ "$(cat /tmp/slow-running)" -ge 20 ] || { echo "only $(cat /tmp/slow-running) slow uploads" >&2; exit 1; }
  for try in 1 2 3; do curl -sf -m 10 -o /dev/null "http://web:8080/contact?slow=$try" || exit 1; done' \
  || { echo 'WRONG slow uploads stop the site' >&2; exit 1; }
echo 'ok    slow uploads'
# One IPv6 network is one visitor, however its addresses are written: with four at once the others are refused.
answers="$(attack 'head -c 1000000 /dev/zero > /tmp/slow
  for host in 1 2 3 4 5 6; do
    curl -s -o /dev/null -m 3 --limit-rate 1k -w "%{http_code}\n" -H "Cf-Connecting-Ip: 2001:db8:1::$host:c:d" -F "photo=@/tmp/slow" http://web:8080/contact/vraag/indienen &
  done; wait')"
grep -qx 429 <<< "$answers" || { echo 'WRONG an IPv6 network counts as many visitors' >&2; exit 1; }
echo 'ok    one IPv6 network is one visitor'

# An image of the CMS that many visitors read slowly, one of them with forty requests at once: the others still get theirs. What waits for them is on the disk, up to a number, and not in the memory of nginx.
docker compose exec -T app sh -c 'head -c 10000000 /dev/urandom > storage/app/public/images/large.png'
answers="$(attack 'large=http://web:8080/storage/images/large.png
  read_slowly() { for i in $(seq 1 "$2"); do curl -s -o /dev/null -w "$1 %{http_code}\n" --limit-rate 20k -m 10 -H "Cf-Connecting-Ip: 198.51.100.$1" $large & done; }
  { read_slowly 1 40; sleep 3; read_slowly 2 15; read_slowly 3 15; read_slowly 4 15; } > /tmp/codes
  sleep 4; curl -sf -m 10 -o /dev/null "http://web:8080/contact?images" || echo "no page"; wait
  grep -c "^1 200" /tmp/codes; grep -c "^[234] 200" /tmp/codes; grep -c " 429" /tmp/codes')"
[ "$(tr '\n' ' ' <<< "$answers")" = '30 30 25 ' ] || { echo "WRONG slow readers: $answers" >&2; exit 1; }
log="$(docker compose logs --no-log-prefix web)"
! grep -q 'exited on signal' <<< "$log" || { echo 'WRONG nginx ran out of its memory' >&2; exit 1; }
echo 'ok    slow readers'

# Many visitors at once on pages that are not in the cache: slower is fine, an error is not.
answers="$(attack 'curl -s --parallel --parallel-max 40 -m 45 -o /dev/null -w "%{http_code}\n" "http://web:8080/contact?busy=[1-120]" | sort | uniq -c')"
[ "$(tr -s ' ' <<< "$answers")" = ' 120 200' ] || { echo "WRONG many visitors at once: $answers" >&2; exit 1; }
echo 'ok    many visitors at once'

# Other ways to ask for the same page may not each leave a copy on the disk.
kept() { docker compose exec -T app sh -c 'find storage/framework/cache/pages -type f | wc -l'; }
get /diensten >/dev/null
before="$(kept)"
attack 'for path in "%64iensten" "d%69ensten" "di%65nsten" "die%6esten" "/diensten" "diensten/" "Diensten" "diensten?a=1" "diensten?b=2" "hvtberegening/%25" "hvtberegening/_" "hvtberegening/zwolle" "beregening/Zwolle" "beregening/zwolle?a=1" "beregening/bestaat-niet"; do
  curl -s -o /dev/null "http://web:8080/$path"; curl -s -o /dev/null -H "Accept-Language: $path" -H "Cookie: a=$path" "http://web:8080/$path"; done'
[ "$(kept)" = "$before" ] || { echo "WRONG the page cache went from $before to $(kept) files" >&2; exit 1; }
echo 'ok    page cache does not grow'

for id in $(docker compose ps --all --quiet); do
  state="$(docker inspect --format '{{.Name}} {{.State.Status}} restarts={{.RestartCount}} oom={{.State.OOMKilled}}' "$id")"
  [[ "$state" == *' running restarts=0 oom=false' ]] || { echo "WRONG after the abuse: $state" >&2; exit 1; }
done
echo 'ok    every container is still up'
docker stats --no-stream --format '{{.Name}} {{.MemUsage}}' $(docker compose ps -q)
