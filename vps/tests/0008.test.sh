#!/usr/bin/env bash
# Tests 0008 with fake `docker` and `systemctl` and a local git repository: install, second run, rollback and the tunnel.
# Run (as root): bash vps/tests/0008.test.sh
set -euo pipefail
SCRIPTS="$(cd "$(dirname "$0")/../scripts" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin" "$WORK/files" "$WORK/units" "$WORK/origin/vps/scripts" "$WORK/site"
export FAKE="$WORK" PATH="$WORK/bin:$PATH" SITE_DIR="$WORK/site" SYSTEMD_DIR="$WORK/units" APP_URL=https://test.example.com TUNNEL_TRIES=1 MEMINFO="$WORK/meminfo"
echo 'MemAvailable: 3000000 kB' >"$WORK/meminfo"
printf 'Size Avail\n60000M 20000M\n' >"$WORK/df"

cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE/docker"
case "$*" in
  info*) echo "$FAKE" ;;
  *' build --builder aquatechservice') [ ! -e "$FAKE/failbuild" ] || exit 1; grep '^APP_IMAGE=' "$SITE_DIR/.env" >"$FAKE/built" ;;
  *' up '*web) if grep -qsF "$(cat "$FAKE/broken" 2>/dev/null || echo none)" "$SITE_DIR/.env"; then exit 1; fi ;;
  *' pg_dump '*) [ ! -e "$FAKE/faildump" ] || exit 1; echo dump ;;
  *' run --rm --no-deps '*'exec tar -C storage/app -cf'*) tar -C "$FAKE/files" -cf - . ;;
  *' run --rm --no-deps '*) tar -tf - >"$FAKE/restored" ;;
  *'DROP SCHEMA'*) cat >"$FAKE/restored-db" ;;
  *' cms:gebruiker '*) echo "Wachtwoord: geheim123" ;;
  *' exec -T web '*) printf '  X-Robots-Tag: noindex, nofollow\n<div data-server-rendered="true">\n' ;;
  *' logs --no-log-prefix tunnel') if [ -e "$FAKE/names" ]; then printf 'INF Updated to new configuration config="{\\"ingress\\":['; for name in $(cat "$FAKE/names"); do printf '{\\"hostname\\":\\"%s\\",\\"service\\":\\"http://web:8080\\"},' "$name"; done; printf '{\\"service\\":\\"http_status:404\\"}]}" version=1\n'; fi ;;
esac
SH
printf '#!/bin/sh\necho "$*" >>"$FAKE/systemctl"\n' >"$WORK/bin/systemctl"
printf '#!/bin/sh\ncat "$FAKE/df"\n' >"$WORK/bin/df"
chmod +x "$WORK/bin/"*
cp "$SCRIPTS/lib.sh" "$SCRIPTS/0008-nieuwe-site-bijwerken.sh" "$WORK/origin/vps/scripts/"
repo() { git -C "$WORK/origin" -c user.name=test -c user.email=test@example.com "$@"; }
repo init -q -b main; repo add -A; repo commit -qm one
git clone -q --depth 1 "file://$WORK/origin" "$WORK/site/repo"

fail() { echo "FAIL: $*" >&2; cat "$WORK/out" >&2; exit 1; }
run() { bash "$WORK/site/repo/vps/scripts/0008-nieuwe-site-bijwerken.sh" "$@" >"$WORK/out" 2>&1; }
says() { grep -qF -- "$1" "$WORK/out" || fail "expected: $1"; }
json() { jq -c -r "$2" "$WORK/site/update/status/$1.json"; }
version() { cat "$WORK/site/versie"; }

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
echo "${two:0:12}" >"$WORK/broken"
if run; then fail "a broken version passed"; fi; says 'draait weer'
[ "$(version)" = "$one" ] && grep -q "aquatechservice-app:${one:0:12}" "$WORK/site/.env" || fail "rollback"
[ "$(git -C "$WORK/site/repo" rev-parse HEAD)" = "$one" ] || fail "the files of the previous version are not back"
rm "$WORK/built"; run || fail "skip"; says 'werkte eerder niet'; [ ! -e "$WORK/built" ] || fail "built the broken version again"
run --check || fail "check"; says 'werkte eerder niet'; [ "$(json status .failed)" = "$two" ] && [ "$(json run .state)" = failed ] && json run .message | grep -q 'draait weer' || fail "failed version in the status file"
rm "$WORK/broken"; repo commit -q --allow-empty -m three
touch "$WORK/failbuild"; if run; then fail "a failed build passed"; fi; says 'draait weer'; [ "$(version)" = "$one" ] || fail "failed build"
rm "$WORK/failbuild"; run || fail "next version"; [ "$(version)" = "$(repo rev-parse HEAD)" ] || fail "next version"
echo "ok goes back when a version is broken, and on with the next; tries a failed build again"

printf token >"$WORK/site/secrets/tunnel_token"; echo test.example.com >"$WORK/names"
run || fail "tunnel"; says 'tunnel actief voor test.example.com'; grep -q -- '--force-recreate --no-deps tunnel' "$WORK/docker" || fail "a new token needs a new container"
echo test.example.com aquatechservice.nl www.aquatechservice.nl >"$WORK/names"
run || fail "tunnel with the real site"; says 'tunnel actief voor aquatechservice.nl test.example.com www.aquatechservice.nl'
[ -s "$WORK/site/secrets/tunnel_token" ] || fail "refused the real site"
echo "ok the tunnel can also serve the real site"
echo test.example.com other.example.com >"$WORK/names"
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
echo "ok backs up before an update and by itself, keeps 14 nights, stores a file once"

if run --restore ../../etc; then fail "strange name"; fi; says "$first"; [ ! -e "$WORK/restored-db" ] || fail "restored"
run --restore "$first" || fail "restore"; says 'staat terug'; [ "$(cat "$WORK/restored-db")" = dump ] && grep -q '1.png' "$WORK/restored" || fail "restore"
[ -n "$(list herstel)" ] || fail "no back-up before the restore"
oldest="$(list herstel)"; for day in 1 2 3 4; do cp -r "$backups/$oldest" "$backups/2099010$day-000000-herstel"; done
echo oldest >"$backups/$oldest/database.dump"; run --restore "$oldest" || fail "restore of the oldest"
[ "$(cat "$WORK/restored-db")" = oldest ] || fail "the oldest back-up was gone before it was put back"
if run --user 'x y'; then fail "strange address"; fi; run --user beheer@example.com || fail "user"; says 'geheim123'
if grep -rqsF geheim123 "$WORK/site"; then fail "the password is stored"; fi
echo "ok restores, and makes a user"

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

if grep -E '^(image|builder|system|volume|network|container) prune|^(rm|stop|kill) ' "$WORK/docker"; then fail "touched something that is not of the site"; fi
if grep -E '^compose ' "$WORK/docker" | grep -v -- "--env-file $WORK/site/.env"; then fail "compose without the settings of the site"; fi
echo "ok nothing global is cleaned up"
