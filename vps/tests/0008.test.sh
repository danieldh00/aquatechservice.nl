#!/usr/bin/env bash
# Tests 0008 with fake `docker` and `systemctl` and a local git repository: install, second run, rollback and the tunnel.
# Run (as root): bash vps/tests/0008.test.sh
set -euo pipefail
SCRIPTS="$(cd "$(dirname "$0")/../scripts" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin" "$WORK/containers" "$WORK/files" "$WORK/units" "$WORK/origin/vps/scripts" "$WORK/site"
export FAKE="$WORK" PATH="$WORK/bin:$PATH" SITE_DIR="$WORK/site" SYSTEMD_DIR="$WORK/units" APP_URL=https://test.example.com TEST_HOST=test.example.com TUNNEL_TRIES=1 WAIT_LIMIT=1 MEMINFO="$WORK/meminfo" BUILD_PAUSE=0
echo 'MemAvailable: 3000000 kB' >"$WORK/meminfo"
printf 'Size Avail\n60000M 20000M\n' >"$WORK/df"

cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE/docker"
# A container is a file <service>-<number> with its release in it.
release() { sed -n 's/^RELEASE=//p' "$SITE_DIR/.env"; }
is_broken() { case "$1" in "$(cat "$FAKE/broken" 2>/dev/null || echo none)"*) return 0 ;; *) return 1 ;; esac; }
create() { local n; n="$(cat "$FAKE/number" 2>/dev/null || echo 0)"; echo $((n + 1)) >"$FAKE/number"; release >"$FAKE/containers/$1-$((n + 1))"; echo "$1-$((n + 1))"; }
here() { ls "$FAKE/containers" | grep "^$1-" || true; }
case "$*" in
  *' ps '*' --quiet '* | *' ps --quiet '*) here "${*: -1}" ;;
  inspect*Health*) if [ -e "$FAKE/hangs" ] && [ "$(cat "$FAKE/hangs")" = "${*: -1}" ]; then echo unhealthy; elif is_broken "$(cat "$FAKE/containers/${*: -1}")"; then echo unhealthy; else echo healthy; fi ;;
  inspect*release*) cat "$FAKE/containers/${*: -1}" ;;
  inspect*config-hash*) echo "$(cat "$FAKE/containers/${*: -1}.hash" 2>/dev/null || echo one)" ;;
  *' config --hash tunnel') echo "tunnel $(cat "$FAKE/hash" 2>/dev/null || echo one)" ;;
  'stop '* | 'rm '*) [ "$1" = stop ] || rm -f "$FAKE/containers/${*: -1}" ;;
  'restart '*) rm -f "$FAKE/hangs" ;;
  'logs --timestamps '*) echo "log of ${*: -1}" ;;
  'image ls '*) cat "$FAKE/images" 2>/dev/null || true ;;
  *pg_database_size*) cat "$FAKE/dbsize" 2>/dev/null || echo 5 ;;
  *' du -sm '*) echo 3 ;;
  *' exec -T db psql -qX '*) cat >"$FAKE/emptied" ;;
  *'-type f -delete'*) touch "$FAKE/files-gone" ;;
  *' run --detach --no-deps web') create web ;;
  *' --no-recreate --scale '*) create "${*: -1}" >/dev/null ;;
  *' PG_VERSION'* | *'/PG_VERSION'*) echo 17 ;;
  info*) echo "$FAKE" ;;
  *' build --builder aquatechservice') echo x >>"$FAKE/builds"; [ ! -e "$FAKE/failbuild" ] || exit 1; if [ -e "$FAKE/failonce" ]; then rm "$FAKE/failonce"; exit 1; fi; grep '^APP_IMAGE=' "$SITE_DIR/.env" >"$FAKE/built" ;;
  *' up '*web) if [ -e "$FAKE/hangs" ]; then exit 1; fi; for service in db app ssr web; do [ -n "$(here $service)" ] || create $service >/dev/null; done; if is_broken "$(release)"; then exit 1; fi ;;
  *' up '*tunnel) [ -n "$(here tunnel)" ] || create tunnel >/dev/null ;;
  *' pg_dump '*) [ ! -e "$FAKE/faildump" ] || exit 1; echo dump ;;
  *' run --rm --no-deps '*'exec tar -C storage/app -cf'*) tar -C "$FAKE/files" -cf - . ;;
  *' run --rm --no-deps '*) tar -tf - >"$FAKE/restored" ;;
  *'DROP SCHEMA'*) cat >"$FAKE/restored-db"; if [ -e "$FAKE/cutoff" ]; then kill -9 "$PPID"; fi ;;
  *' cms:gebruiker '*) echo "Wachtwoord: geheim123" ;;
  *'select value from settings'*) cat "$FAKE/window" 2>/dev/null || true ;;
  'exec web-'*)
    bad="$(cat "$FAKE/bad" 2>/dev/null || true)"
    if [ -n "$bad" ] && [[ "$*" == *"8080$bad" ]]; then echo '  HTTP/1.1 500 Internal Server Error'; exit 1; fi
    echo '  HTTP/1.1 200 OK'
    if [[ "$*" != *'Host: aquatechservice.nl '* ]] || [ -e "$FAKE/noindex" ]; then echo '  X-Robots-Tag: noindex, nofollow'; fi
    echo '<div data-server-rendered="true">' ;;
  *' logs --no-log-prefix tunnel') if [ -e "$FAKE/names" ]; then printf 'INF Updated to new configuration config="{\\"ingress\\":['; for name in $(cat "$FAKE/names"); do printf '{\\"hostname\\":\\"%s\\",\\"service\\":\\"http://web:8080\\"},' "$name"; done; printf '{\\"service\\":\\"http_status:404\\"}]}" version=1\n'; fi ;;
esac
SH
printf '#!/bin/sh\necho "$*" >>"$FAKE/systemctl"\n' >"$WORK/bin/systemctl"
printf '#!/bin/sh\ncat "$FAKE/df"\n' >"$WORK/bin/df"
# The hour comes from the test; `date +%H` is only used for the window.
printf '#!/bin/sh\nif [ "$*" = +%%H ] && [ -e "$FAKE/hour" ]; then cat "$FAKE/hour"; else exec /bin/date "$@"; fi\n' >"$WORK/bin/date"
unset INVOCATION_ID
chmod +x "$WORK/bin/"*
cp "$SCRIPTS/lib.sh" "$SCRIPTS/0008-nieuwe-site-bijwerken.sh" "$WORK/origin/vps/scripts/"
repo() { git -C "$WORK/origin" -c user.name=test -c user.email=test@example.com "$@"; }
# Until the part about develop, main is another name for the same branch.
repo init -q -b develop; repo add -A; repo commit -qm one; repo symbolic-ref refs/heads/main refs/heads/develop
git clone -q --depth 1 "file://$WORK/origin" "$WORK/site/repo"

fail() { echo "FAIL: $*" >&2; cat "$WORK/out" >&2; exit 1; }
run() { bash "$WORK/site/repo/vps/scripts/0008-nieuwe-site-bijwerken.sh" "$@" >"$WORK/out" 2>&1; }
says() { grep -qF -- "$1" "$WORK/out" || fail "expected: $1"; }
json() { jq -c -r "$2" "$WORK/site/update/status/$1.json"; }
version() { cat "$WORK/site/versie"; }
running() { ls "$WORK/containers" | grep -E "^(app|ssr|web)-" | tr '\n' ' '; }
only_version() { # one container of each, all of this commit
  [ "$(running | wc -w)" = 3 ] && [ "$(cut -c1-12 "$WORK/containers/"{app,ssr,web}-* | sort -u)" = "${1:0:12}" ] && [ ! -e "$WORK/site/.env.vorige" ]
}

run --dry-run || fail "dry run"
[ ! -e "$WORK/site/.env" ] && [ ! -e "$WORK/site/secrets" ] && [ ! -e "$WORK/systemctl" ] || fail "the dry run changed something"
echo "ok dry run changes nothing"

printf 'Size Avail\n60000M 17000M\n' >"$WORK/df"; if run; then fail "too little disk"; fi; says 'uitgesteld'
printf 'Size Avail\n60000M 20000M\n' >"$WORK/df"; echo 'MemAvailable: 1200000 kB' >"$WORK/meminfo"; if run; then fail "too little memory"; fi; says 'uitgesteld'
echo 'MemAvailable: 3000000 kB' >"$WORK/meminfo"; [ ! -e "$WORK/built" ] || fail "built without room"
echo "ok waits when the build would get in the way of the Hub"

run || fail "install"
one="$(repo rev-parse HEAD)"; [ "$(version)" = "$one" ] || fail "version"; says 'nog geen tunnel-token'
[ "$(json status .current.commit)" = "$one" ] && [ "$(json status .available.commit)" = "$one" ] && [ "$(json status .changes)" = '[]' ] && [ "$(json status .current.number)" = 0.0.1 ] || fail "status file"
[ "$(json run .state)" = "done" ] && [ "$(json run .step)" = start ] || fail "run file"
[ "$(stat -c %a "$WORK/site/secrets")" = 700 ] || fail "secrets folder"
grep -q 'enable --now aquatechservice-site.timer aquatechservice-site-backup.timer aquatechservice-site-request.path' "$WORK/systemctl" || fail "timer"
before="$(cat "$WORK/site/secrets/"*)"; rm "$WORK/built"
run || fail "second run"; says 'al bij'
[ ! -e "$WORK/built" ] && [ "$(cat "$WORK/site/secrets/"*)" = "$before" ] || fail "built again or changed the secrets"
echo "ok install, and a second run builds nothing"

repo commit -q --allow-empty -m two; two="$(repo rev-parse HEAD)"
run --check || fail "check"; says "update beschikbaar: 0.0.2 (two); nu draait 0.0.1"
[ "$(version)" = "$one" ] && [ ! -e "$WORK/built" ] && [ "$(json status .available.commit)" = "$two" ] && [ "$(json status '.changes[0].title')" = two ] || fail "checking installed something"
echo "ok checking only looks"
echo "${two:0:12}" >"$WORK/broken"; before="$(running)"
if run; then fail "a broken version passed"; fi; says 'draait gewoon door'
[ "$(version)" = "$one" ] && grep -q "aquatechservice-app:${one:0:12}" "$WORK/site/.env" || fail "rollback"
[ "$(running)" = "$before" ] && only_version "$one" || fail "the running containers were touched for a broken version"
[ "$(git -C "$WORK/site/repo" rev-parse HEAD)" = "$one" ] || fail "the files of the previous version are not back"
rm "$WORK/built"; run || fail "skip"; says 'werkte eerder niet'; [ ! -e "$WORK/built" ] || fail "built the broken version again"
run --check || fail "check"; says 'werkte eerder niet'; [ "$(json status .failed)" = "$two" ] && [ "$(json run .state)" = failed ] && json run .message | grep -q 'draait gewoon door' || fail "failed version in the status file"
rm "$WORK/broken"; repo commit -q --allow-empty -m three
kept="$(ls "$WORK/site/back-ups")"; rm -f "$WORK/builds"
touch "$WORK/failbuild"; if run; then fail "a failed build passed"; fi; says 'draait gewoon door'; [ "$(version)" = "$one" ] || fail "failed build"
[ "$(wc -l <"$WORK/builds")" = 3 ] && [ "$(ls "$WORK/site/back-ups")" = "$kept" ] || fail "a failed build is tried three times and leaves no back-up"
rm "$WORK/failbuild"; touch "$WORK/failonce"; run || fail "next version"; [ "$(version)" = "$(repo rev-parse HEAD)" ] && only_version "$(version)" || fail "next version"
echo "ok goes back when a version is broken, and on with the next; tries a failed build again"

# The new web container is healthy before the old one stops, and web stops before app.
last="$(grep -nE ' --scale web=2 ' "$WORK/docker" | tail -n1 | cut -d: -f1)"; old="$(tr ' ' '\n' <<<"$before" | grep web)"
[ "$(tail -n "+$last" "$WORK/docker" | grep '^stop ' | head -n1)" = "stop $old" ] && ! head -n "$last" "$WORK/docker" | grep -q "^stop $old$" || fail "order of the switch"
echo "ok visitors only go to a new version that works"
[ "$(stat -c %a "$WORK/site/logs")" = 700 ] && zcat "$WORK/site/logs/"*.gz | grep -qxF "log of $old" || fail "log of a removed container"
for number in $(seq 1 70); do touch "$WORK/site/logs/20200101-000000-$number.log.gz"; done; touch -d '20 days ago' "$WORK/site/logs/20990101-000000-old.log.gz"
release="$(sed -n 's/^RELEASE=//p' "$WORK/site/.env")"
printf 'aquatechservice-app:%s\naquatechservice-app:0123456789ab-1\naquatechservice-web:%s-1\nother:0123456789ab\n' "$release" "${release%-*}" >"$WORK/images"
repo commit -q --allow-empty -m logs; run || fail "clean-up of logs"; [ "$(ls "$WORK/site/logs" | wc -l)" = 60 ] && [ ! -e "$WORK/site/logs/20990101-000000-old.log.gz" ] || fail "clean-up of logs"
grep -qx 'image rm aquatechservice-app:0123456789ab-1' "$WORK/docker" && grep -qx "image rm aquatechservice-web:${release%-*}-1" "$WORK/docker" || fail "old images stay"
if grep -qxE "image rm (other:.*|aquatechservice-app:$release)" "$WORK/docker"; then fail "removed an image that is needed"; fi; rm "$WORK/images"
echo "ok keeps the logs of old containers for a while, and removes old images"
for page in '/contact?check' '/offerte-aanvragen?check'; do
  repo commit -q --allow-empty -m "bad $page"; before="$(version)"; echo "$page" >"$WORK/bad"
  # The version that runs has the same page, so it does not answer well either.
  if run; then fail "installed a version with a broken $page"; fi; says "$page antwoordt niet goed"; [ "$(version)" = "$before" ] || fail "broken $page"
  rm "$WORK/bad"
done
repo commit -q --allow-empty -m good; run || fail "after the broken pages"
echo "ok a version with a broken form does not get in"
web="$(ls "$WORK/containers" | grep web)"; echo "$web" >"$WORK/hangs"; run || fail "a container that hangs"; grep -qx "restart --time 10 $web" "$WORK/docker" && [ ! -e "$WORK/hangs" ] || fail "a container that hangs"
echo "ok starts a container that hangs again"
repo commit -q --allow-empty -m cut; cp "$WORK/site/.env" "$WORK/site/.env.vorige"; sed -i "s/^RELEASE=.*/RELEASE=cutoff-1/" "$WORK/site/.env"; echo cutoff-1 >"$WORK/containers/app-999"
run || fail "after a cut off update"; says 'afgebroken'; only_version "$(repo rev-parse HEAD)" || fail "leftovers of a cut off update"
mkdir -p "$WORK/origin/ops"; echo 'image: x/postgres:18-alpine' >"$WORK/origin/ops/compose.yaml"; repo add -A; repo commit -qm postgres; before="$(running)"
if run; then fail "another PostgreSQL"; fi; says 'PostgreSQL 18'; [ "$(running)" = "$before" ] || fail "another PostgreSQL"
repo rm -qrf ops; repo commit -qm back; run || fail "PostgreSQL back"
echo "ok cleans up a cut off update, and refuses another PostgreSQL"

printf token >"$WORK/site/secrets/tunnel_token"; echo test.example.com >"$WORK/names"
run || fail "tunnel"; says 'tunnel actief voor test.example.com'; grep -q -- '--force-recreate --no-deps tunnel' "$WORK/docker" || fail "a new token needs a new container"
echo test.example.com aquatechservice.nl www.aquatechservice.nl >"$WORK/names"
run || fail "tunnel with the real site"; says 'tunnel actief voor aquatechservice.nl test.example.com www.aquatechservice.nl'
[ -s "$WORK/site/secrets/tunnel_token" ] || fail "refused the real site"
echo "ok the tunnel can also serve the real site"
tunnel="$(ls "$WORK/containers" | grep tunnel)"; run || fail "tunnel again"; [ "$(ls "$WORK/containers" | grep tunnel)" = "$tunnel" ] || fail "restarted the tunnel for nothing"
echo two >"$WORK/hash"; run || fail "new settings of the tunnel"; new="$(ls "$WORK/containers" | grep tunnel)"; [ "$new" != "$tunnel" ] && [ "$(wc -w <<<"$new")" = 1 ] || fail "new settings of the tunnel"
rm "$WORK/hash"; echo "ok the next tunnel connects before the old one stops"
echo test.example.com other.example.com >"$WORK/names"
run || fail "a name was added to a tunnel that works"; says 'LET OP: de tunnel heeft ook een ander adres: other.example.com'
[ -s "$WORK/site/secrets/tunnel_token" ] && [ -n "$(ls "$WORK/containers" | grep tunnel)" ] && ! grep -q ' rm --stop --force tunnel$' "$WORK/docker" || fail "stopped a tunnel that works"
echo "ok a name that is added later does not stop the tunnel"
# A foreign token that shows no names in the first round is still a new one in the next.
printf other >"$WORK/site/secrets/tunnel_token"; mv "$WORK/names" "$WORK/later"; run || fail "token without names"; says 'nog geen adres'; mv "$WORK/later" "$WORK/names"
if run; then fail "accepted the tunnel of another site"; fi; says 'ander adres'
grep -q ' rm --stop --force tunnel$' "$WORK/docker" && [ ! -e "$WORK/site/secrets/tunnel_token" ] || fail "tunnel not stopped"
echo "ok refuses the tunnel of another site"

backups="$WORK/site/back-ups"
list() { find "$backups" -mindepth 1 -maxdepth 1 -name "*-$1" -printf "%f\n"; }
[ -n "$(list update)" ] || fail "no back-up before the update"
repo commit -q --allow-empty -m four; touch "$WORK/faildump"; rm -f "$WORK/built"; before="$(version)"
if run; then fail "updated without a back-up"; fi; says 'er is niets bijgewerkt'; [ "$(version)" = "$before" ] && [ ! -e "$WORK/built" ] || fail "updated without a back-up"
rm "$WORK/faildump"; echo one >"$WORK/files/1.png"; echo two >"$WORK/files/2 b.png"
run --backup || fail "back-up"; first="$(list hand)"; echo new >"$WORK/files/2 b.png"; sleep 1
run --backup-nightly || fail "nightly back-up"; night="$(list nacht)"
[ "$(stat -c %a "$backups")" = 700 ] && [ "$backups/$first/files/1.png" -ef "$backups/$night/files/1.png" ] || fail "the same file is there twice"
[ "$(cat "$backups/$first/files/2 b.png")" = two ] && [ "$(cat "$backups/$night/files/2 b.png")" = new ] || fail "files"
for day in $(seq 1 19); do mkdir "$backups/$(date -u -d "$day days ago" +%Y%m%d)-024000-nacht"; done
mkdir "$backups/20260101-120000-hand"
sleep 1; run --backup-nightly || fail "nightly back-up"; [ "$(list nacht | wc -l)" = 14 ] && [ -d "$backups/$first" ] && [ ! -e "$backups/20260101-120000-hand" ] || fail "clean-up of back-ups"
state() { json backup ".$1"; }
[ -n "$(state nightlyAt)" ] && [ -z "$(state failedAt)" ] && [ -z "$(state offsiteAt)" ] || fail "back-up status"
good="$(state nightlyAt)"; count="$(ls -A "$backups")"
printf 'Size Avail\n60000M 6007M\n' >"$WORK/df"; if run --backup-nightly; then fail "filled the disk"; fi; says 'te weinig schijfruimte'
[ "$(ls -A "$backups")" = "$count" ] && [ "$(state nightlyAt)" = "$good" ] && [ -n "$(state failedAt)" ] || fail "no room"
printf 'Size Avail\n60000M 20000M\n' >"$WORK/df"; touch "$WORK/faildump"; if run --backup; then fail "hid a failed dump"; fi; rm "$WORK/faildump"
[ "$(ls -A "$backups")" = "$count" ] || fail "half a back-up stays"
echo nonsense >"$WORK/dbsize"; if run --backup; then fail "went on without knowing the size"; fi; rm "$WORK/dbsize"
sleep 1; run --backup-nightly || fail "back-up after a failure"; [ -z "$(state failedAt)" ] || fail "failure stays"
echo "ok a back-up never fills the disk and leaves nothing half"
echo "ok backs up before an update and by itself, keeps 14 nights, stores a file once"

if run --restore ../../etc; then fail "strange name"; fi; says "$first"; [ ! -e "$WORK/restored-db" ] || fail "restored"
rm -f "$WORK/docker"; run --restore "$first" || fail "restore"; if grep -E ' (stop|down)( |$)' "$WORK/docker"; then fail "the restore stops the site"; fi; only_version "$(version)" || fail "containers after the restore"; says 'staat terug'; [ "$(cat "$WORK/restored-db")" = dump ] && grep -q '1.png' "$WORK/restored" || fail "restore"
[ -n "$(list herstel)" ] || fail "no back-up before the restore"
oldest="$(list herstel)"; for day in 1 2 3 4; do cp -r "$backups/$oldest" "$backups/2099010$day-000000-herstel"; done
echo oldest >"$backups/$oldest/database.dump"; run --restore "$oldest" || fail "restore of the oldest"
[ "$(cat "$WORK/restored-db")" = oldest ] || fail "the oldest back-up was gone before it was put back"
[ ! -e "$WORK/site/.herstel" ] || fail "marker of the restore stays"
touch "$WORK/cutoff"; if run --restore "$oldest"; then fail "cut off restore"; fi; rm "$WORK/cutoff"; [ -e "$WORK/site/.herstel" ] || fail "no marker"
before="$(running)"; run || fail "after a cut off restore"; says 'terugzetten van een back-up is afgebroken'; [ "$(running)" != "$before" ] && only_version "$(version)" && [ ! -e "$WORK/site/.herstel" ] || fail "after a cut off restore"
if run --user 'x y'; then fail "strange address"; fi; run --user beheer@example.com || fail "user"; says 'geheim123'
if grep -rqsF geheim123 "$WORK/site"; then fail "the password is stored"; fi
echo "ok restores, and makes a user"

by_timer() { INVOCATION_ID=x run; }
repo commit -q --allow-empty -m night; night="$(repo rev-parse HEAD)"; before="$(version)"
sed -i 's#^APP_URL=.*#APP_URL=https://aquatechservice.nl#' "$WORK/site/.env"
for hour in 01 05 08 13; do echo "$hour" >"$WORK/hour"; by_timer || fail "outside the window"; says 'tussen 02:00 en 05:00 uur'; [ "$(version)" = "$before" ] || fail "updated at $hour"; done
[ "$(json status .available.commit)" = "$night" ] || fail "the admin does not see the version that waits"
echo 23-04 >"$WORK/window"; echo 22 >"$WORK/hour"; by_timer || fail "own window"; says 'tussen 23:00 en 04:00 uur'; [ "$(version)" = "$before" ] || fail "own window"
echo "99-1; rm" >"$WORK/window"; by_timer || fail "strange window"; says 'tussen 02:00 en 05:00 uur'
echo 08-09 >"$WORK/window"; echo 08 >"$WORK/hour"; by_timer || fail "in the window"; [ "$(version)" = "$night" ] || fail "not updated in the window"
rm "$WORK/window"; echo 13 >"$WORK/hour"; repo commit -q --allow-empty -m hand; run || fail "by hand"; [ "$(version)" = "$(repo rev-parse HEAD)" ] || fail "by hand has to work at any time"
sed -i 's#^APP_URL=.*#APP_URL=https://test.example.com#' "$WORK/site/.env"; repo commit -q --allow-empty -m day; by_timer || fail "test site"; [ "$(version)" = "$(repo rev-parse HEAD)" ] || fail "the test site waits"
rm "$WORK/hour"
# The same version once a week with new packages, in the window.
address() { sed -i "s#^APP_URL=.*#APP_URL=https://$1#" "$WORK/site/.env"; }
old_week() { sed -i 's/^WEEK=.*/WEEK=2020-01/' "$WORK/site/.env"; rm -f "$WORK/site/ververst" "$WORK/built"; }
by_timer || fail "same week"; before="$(running)"; address aquatechservice.nl; old_week; echo 13 >"$WORK/hour"; by_timer || fail "refresh"; [ "$(running)" = "$before" ] || fail "refreshed outside the window"
echo 03 >"$WORK/hour"; same="$(version)"; by_timer || fail "refresh"; says 'beveiligingsupdates'; [ "$(running)" != "$before" ] && [ "$(version)" = "$same" ] && only_version "$same" || fail "not refreshed"
before="$(running)"; rm "$WORK/built"; by_timer || fail "refreshed"; [ "$(running)" = "$before" ] && [ ! -e "$WORK/built" ] || fail "refreshed twice"
old_week; touch "$WORK/failbuild"; if by_timer; then fail "hid a failed refresh"; fi; says 'draait gewoon door'; rm "$WORK/failbuild" "$WORK/builds"
by_timer || fail "after a failed refresh"; says 'al bij'; [ ! -e "$WORK/builds" ] && [ "$(running)" = "$before" ] && [ ! -e "$WORK/site/mislukt" ] || fail "a failed refresh is tried once a day"
touch "$WORK/noindex"; repo commit -q --allow-empty -m hidden; if run; then fail "hid the real site from search engines"; fi; says 'afgeschermd voor zoekmachines'; [ "$(version)" = "$same" ] || fail "noindex on the real site"
rm "$WORK/noindex"; repo commit -q --allow-empty -m shown; run || fail "after noindex"; address test.example.com; rm "$WORK/hour"
echo "ok builds the same version once a week for new packages, and never hides the real site from search engines"
echo "ok the timer updates the real site only in its window, by hand always"

requests="$WORK/site/update/request"
[ "$(stat -c %u "$requests")" = 82 ] && [ "$(stat -c %u "$WORK/site/update/status")" = 0 ] || fail "rights of the folders"
repo checkout -q -b feature; repo commit -q --allow-empty -m work; repo checkout -q main
repo merge -q --no-ff feature -m 'Merge pull request #7 from x/feature' -m 'Say "hello" \ there'; new="$(repo rev-parse HEAD)"; before="$(version)"; rm -f "$WORK/built"
touch "$requests/check"; run --requested || fail "requested check"
[ "$(version)" = "$before" ] && [ ! -e "$requests/check" ] && [ ! -e "$WORK/built" ] || fail "a check installed something"
[ "$(json run '.kind + .state')" = checkdone ] && [ "$(json status '.changes[0] | .title')" = 'Say "hello" \ there' ] || fail "changes"
echo "$new" >"$WORK/site/mislukt"; mkdir "$requests/update"; run --requested || fail "requested update"
[ "$(version)" = "$new" ] && [ -z "$(ls "$requests")" ] && [ "$(json run '.kind + .state')" = updatedone ] || fail "requested update"
started="$(json run .startedAt)"; run || fail "quiet run"; [ "$(json run .startedAt)" = "$started" ] || fail "a run without news replaced the last update"
touch "$requests/update"; run --requested || fail "update without news"; json run .message | grep -q 'al de nieuwste' || fail "update without news"
echo '{"kind":"update","state":"running","step":"build","startedAt":"2026-01-01T00:00:00Z"}' >"$WORK/site/update/status/run.json"
run || fail "after a cut off run"; [ "$(json run '.state + .step + .startedAt')" = failedbuild2026-01-01T00:00:00Z ] || fail "an old run stays open"
echo "ok does what the admin asks, tells how it goes, and closes a run that was cut off"

echo 2.4 >"$WORK/origin/VERSION"; repo add -A; repo commit -qm 'raise the version'; run || fail "new VERSION"; says 'versie 2.4.0 draait'
repo checkout -q feature; repo commit -q --allow-empty -m a; repo commit -q --allow-empty -m b; repo checkout -q main; repo merge -q --no-ff feature -m merge
run --check || fail "check"; says 'update beschikbaar: 2.4.1 (merge); nu draait 2.4.0'
[ "$(json status '.current.number + " " + .available.number')" = '2.4.0 2.4.1' ] || fail "numbers in the status file"
run --status || fail "status"; says 'versie: 2.4.0 (commit '
echo "ok gives every merge its own number"

# The test site follows develop and the real site main.
released="$(repo rev-parse develop)"; repo symbolic-ref -d refs/heads/main; repo branch main "$released"; repo checkout -q develop
run || fail "before a release"; repo commit -q --allow-empty -m new; repo commit -q --allow-empty -m newer; test="$(repo rev-parse HEAD)"
address aquatechservice.nl; run --check || fail "check of the real site"; says 'geen update: 2.4.1'
address test.example.com; run || fail "develop"; [ "$(version)" = "$test" ] || fail "the test site does not follow develop"; says 'versie 2.4.2-test.2 draait'
repo checkout -q main; repo merge -q --no-ff develop -m 'Merge pull request #9 from x/release' -m 'Release: new'; release="$(repo rev-parse main)"
run --check || fail "check after the release"; says 'geen update: 2.4.2 is'
repo checkout -q develop; repo commit -q --allow-empty -m later; run --check || fail "after the release"; says 'update beschikbaar: 2.4.3-test.1 (later); nu draait 2.4.2'
address aquatechservice.nl; run || fail "release"; [ "$(version)" = "$release" ] || fail "the real site does not follow main"; says 'versie 2.4.2 draait'
address test.example.com; rm -f "$WORK/built"; run || fail "develop without the running version"; says 'niets ouders'; [ "$(version)" = "$release" ] && [ ! -e "$WORK/built" ] || fail "went back"
repo merge -q --no-ff main -m sync; run || fail "develop with the running version"; [ "$(version)" = "$(repo rev-parse develop)" ] || fail "develop with the running version"
echo "ok the test site follows develop, the real site only gets what was released"

address aquatechservice.nl; before="$(cat "$WORK/site/secrets/app_key")"; echo old >"$WORK/site/secrets/app_key.20261229-000000"
if run --empty; then fail "emptied the real site"; fi; says 'echte site'
for wrong in '' 'APP_URL=' 'APP_URL=https://aquatechservice.nl.' 'APP_URL=https://aquatechservice.nl:443' 'APP_URL=https://aquatechservic.nl' 'APP_URL=https://test.example.com.aquatechservice.nl'; do
  sed -i "s#^APP_URL=.*#$wrong#" "$WORK/site/.env"; if run --empty; then fail "emptied with: $wrong"; fi; says 'adres is niet zeker'
  sed -i '/^APP_URL=/d; /^$/d' "$WORK/site/.env"; echo 'APP_URL=x' >>"$WORK/site/.env"
done
address test.example.com; run --dry-run --empty || fail "dry run"
[ ! -e "$WORK/emptied" ] && [ -d "$backups" ] && [ "$(cat "$WORK/site/secrets/app_key")" = "$before" ] || fail "emptied something"
run --empty || fail "empty"; grep -q 'DELETE FROM contact_requests;' "$WORK/emptied" && [ -e "$WORK/files-gone" ] || fail "empty"
[ "$(cat "$WORK/site/secrets/app_key")" != "$before" ] && [ ! -e "$WORK/site/secrets/app_key.20261229-000000" ] && [ -s "$WORK/site/secrets/db_password" ] && [ ! -e "$backups" ] && only_version "$(version)" || fail "after emptying"
run || fail "after emptying"
echo "ok empties the test site, never the real one"

if grep -vE '^image rm aquatechservice-' "$WORK/docker" | grep -E '^(image|builder|system|volume|network|container) prune|^image rm|^(rm|stop|kill|restart) ' | grep -vE '^(stop|rm|rm --force) (app|ssr|web|tunnel)-[0-9]+$|^restart --time 10 web-[0-9]+$'; then fail "touched something that is not of the site"; fi
if grep -E '^compose ' "$WORK/docker" | grep -v -- "--env-file $WORK/site/.env"; then fail "compose without the settings of the site"; fi
echo "ok nothing global is cleaned up"
