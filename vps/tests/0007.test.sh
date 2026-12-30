#!/usr/bin/env bash
# Tests 0007 with fake `ssh` and `curl`: dry run, refusals, install, short command, clean-up and what crosses the connection.
# Run (as root): bash vps/tests/0007.test.sh
set -euo pipefail
SCRIPTS="$(cd "$(dirname "$0")/../scripts" && pwd)"; SOURCE="$SCRIPTS/0007-nieuwe-site-apps01.sh"; SCRIPT="$SOURCE"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin"
export SCRIPTS FAKE="$WORK" KEY_DIR="$WORK/key" SYSTEMD_DIR="$WORK/units" PATH="$WORK/bin:$PATH" SITE_COMMAND="$WORK/aquatechservice-site" OLD_SCRIPT="$WORK/site-vm.sh" OLD_SNIPPET="$WORK/old.yaml" SITE_WAIT_STEP=0

cat >"$WORK/bin/ssh" <<'SH'
#!/usr/bin/env bash
case " $* " in *' -O exit '*) exit 0 ;; esac
line="${*: -1}"; target="${*: -2:1}"
# These really run, on a folder that plays the VPS. The key for the back-ups can only start what is in authorized_keys.
if [[ "$*" == *"$KEY_DIR/sleutel"* ]]; then
  [ ! -e "$FAKE/offline" ] || exit 255
  case "$*" in *' rsync '*) asked="rsync ${*#* rsync }"; while [[ "$asked" == *' rsync '* ]]; do asked="rsync ${asked#* rsync }"; done ;; *) asked="$line" ;; esac
  command="$(sed -n 's/^restrict,command="\(.*\)" ssh-ed25519 .*/\1/p' "$FAKE/home/.ssh/authorized_keys" | sed 's/\\"/"/g')"
  SITE_DIR="$FAKE/vps" SSH_ORIGINAL_COMMAND="$asked" exec bash -c "${command//\/opt\/aquatechservice-site\/repo\/vps\/scripts/$SCRIPTS}"
fi
if [[ "$line" == *' -xpf '* ]]; then echo "$target kopie" >>"$FAKE/ssh-live"; eval "${line//\/opt\/aquatechservice-site/$FAKE/vps}"; exit; fi
input="$(cat)"
echo "$target $line" >>"$FAKE/ssh-live"
echo "$line" >>"$FAKE/ssh"
[ ! -e "$FAKE/offline" ] || { echo 'Permission denied' >&2; exit 255; }
case "$line $input" in
  *authorized_keys*) eval "$line" <<<"$input" ;;
  *--send-back-ups*) [ ! -e "$FAKE/oldversion" ] ;;
  *'rsync --version'*) eval "$line" <<<"$input" ;;
  'cat '*app_key*) cat "$FAKE/vps/secrets/app_key" ;;
  *'test -s '*tunnel_token*) [ -s "$FAKE/token" ] ;;
  *'test -d '*) [ -e "$FAKE/repo" ] ;;
  *tunnel_token*) printf '%s' "$input" >"$FAKE/token" ;;
  *MemAvailable*) echo 'Nu vrij:     3000 MB geheugen, 20G schijf (60% vol)' ;;
  *'git clone'*) touch "$FAKE/repo" ;;
  *--check*) echo 'geen update' ;;
  *'test -s '*versie*) [ -e "$FAKE/repo" ] ;;
  *--restore*) [ ! -e "$FAKE/failrestore" ] ;;
  'mv -f '*) eval "${line//\/opt\/aquatechservice-site/$FAKE/vps}" ;;
  *0008*) echo 'versie abc draait'; [ ! -e "$FAKE/failinstall" ] ;;
esac
SH
printf '#!/bin/sh\nprintf "HTTP/2 200 \\r\\nx-robots-tag: noindex, nofollow\\r\\n"\n' >"$WORK/bin/curl"
printf '#!/bin/sh\necho "$2:x:0:0::$FAKE/home:/bin/sh"\n' >"$WORK/bin/getent"
printf '#!/bin/sh\necho "$*" >>"$FAKE/systemctl"\n' >"$WORK/bin/systemctl"
printf '#!/bin/sh\ncat "$FAKE/df"; [ ! -e "$FAKE/df-next" ] || mv "$FAKE/df-next" "$FAKE/df"\n' >"$WORK/bin/df"; printf 'Size Avail\n60000M 20000M\n' >"$WORK/df"
mkdir "$WORK/units"
chmod +x "$WORK/bin/"*
fail() { echo "FAIL: $*" >&2; cat "$WORK/out" >&2; exit 1; }
run() { bash "$SCRIPT" "$@" >"$WORK/out" 2>&1; }
says() { grep -qF -- "$1" "$WORK/out" || fail "expected: $1"; }
unchanged() { if [ -e "$WORK/repo" ] || [ -e "$WORK/token" ] || [ -e "$SITE_COMMAND" ]; then fail "something changed"; fi; }
printf 'cloudflared service install %s\n' "$(printf '{"a":"0000000000000000","t":"00000000-0000-4000-8000-000000000000","s":"AAAA"}' | base64 -w0)" >"$WORK/tokenfile"
export TUNNEL_TOKEN_FILE="$WORK/tokenfile"

run --dry-run || fail "dry run"
says '3000 MB geheugen'; says 'er is niets veranderd'; unchanged; [ "$(wc -l <"$WORK/ssh")" = 1 ] || fail "the dry run did more than look"
echo "ok dry run only looks"

if run </dev/null; then fail "went on without a yes"; fi; unchanged
if run bijwerken; then fail "updated what is not there"; fi; says 'nog niet op apps01'; unchanged
echo onzin >"$WORK/bad"; if TUNNEL_TOKEN_FILE="$WORK/bad" run --yes; then fail "bad token"; fi; says 'geen geldig tunnel-token'; unchanged
touch "$WORK/offline"; if run --yes; then fail "no connection"; fi; says 'niet te gebruiken'; unchanged; rm "$WORK/offline"
echo "ok refuses without a yes, site, token or connection"

printf '# VPS task 0007: the old one\n' >"$OLD_SCRIPT"; printf 'hostname: something-else\n' >"$OLD_SNIPPET"
run --yes || fail "install"
says 'KLAAR: https://aquatechservice.den-hollander.com'
grep -q '^sudo -n env APP_URL=https://aquatechservice.den-hollander.com bash ' "$WORK/ssh" || fail "0008 not started"
grep -q 'aquatechservice.nl.git develop' "$WORK/ssh" || fail "the test site follows develop"
grep -qE '^eyJ[A-Za-z0-9+/=]+$' "$WORK/token" || fail "token"
if grep -qF "$(cat "$WORK/token")" "$WORK/ssh" "$WORK/out"; then fail "the token shows up in arguments or output"; fi
[ ! -e "$OLD_SCRIPT" ] && [ -e "$OLD_SNIPPET" ] || fail "clean-up"
cmp -s "$SOURCE" "$SITE_COMMAND" || fail "the command is not on the host"
echo "ok install, token only over stdin, old files gone"

SCRIPT="$SITE_COMMAND"; unset TUNNEL_TOKEN_FILE
run controleren || fail "controleren"; says 'geen update'
run bijwerken || fail "bijwerken"; says 'versie abc draait'
run status || fail "status"
touch "$WORK/failinstall"; if run bijwerken; then fail "hid a failure"; fi; says 'mislukt'; rm "$WORK/failinstall"
run gebruiker beheer@example.com || fail "gebruiker"; grep -q -- '--user beheer@example.com $' "$WORK/ssh" || fail "user not passed on"
run back-up || fail "back-up"; grep -q -- '--backup $' "$WORK/ssh" || fail "back-up not passed on"
if run gebruiker; then fail "user without an address"; fi
if run terugzetten 20270101-024000-nacht </dev/null; then fail "restored without a yes"; fi
if grep -q -- '--restore' "$WORK/ssh"; then fail "restored without a yes"; fi
run --yes terugzetten 20270101-024000-nacht || fail "terugzetten"; grep -q -- '--restore 20270101-024000-nacht $' "$WORK/ssh" || fail "restore not passed on"
run --yes leegmaken || fail "leegmaken"; grep -q -- '--empty $' "$WORK/ssh" || fail "empty not passed on"
if run kopie-instellen; then fail "copies of the test site"; fi; says 'alleen van live'
echo "ok short command checks, updates and reports a failure"

echo 'not ours' >"$WORK/other"; SCRIPT="$SOURCE"
SITE_COMMAND="$WORK/other" run --yes || fail "run"; says 'niet vervangen'; [ "$(cat "$WORK/other")" = 'not ours' ] || fail "replaced a foreign file"
echo "ok leaves a foreign command alone"

# The live site on the VPS.
SCRIPT="$SOURCE"; rm -f "$WORK/repo" "$WORK/token" "$WORK/ssh-live"
export TUNNEL_TOKEN_FILE="$WORK/tokenfile" SITE_COMMAND="$WORK/bin/aquatechservice-live" LIVE_FILE="$WORK/live"
if run --live overzetten; then fail "live can be replaced by the test site"; fi; says 'bestaat niet meer'
if run --live --yes </dev/null; then fail "no address"; fi; says 'LIVE_SSH'
export LIVE_SSH=root@vps.example.com
if run --live --yes leegmaken; then fail "emptied live"; fi; says 'alleen op de testsite'
if run --live kopie; then fail "copied without a set-up"; fi; says 'kopie-instellen'
run --live --dry-run || fail "dry run"; says 'naast de shop en de Hub'; [ ! -e "$LIVE_FILE" ] || fail "the dry run saved the address"
run --live --yes || fail "live"; says 'gaat nog naar de oude hosting'
grep -q '^root@vps.example.com env APP_URL=https://aquatechservice.nl bash ' "$WORK/ssh-live" || fail "0008 not started on the VPS"
grep -q 'aquatechservice.nl.git main' "$WORK/ssh-live" || fail "live follows main"
if grep -q apps01 "$WORK/ssh-live"; then fail "touched apps01"; fi
unset LIVE_SSH; SCRIPT="$SITE_COMMAND"; [ "$(stat -c %a "$LIVE_FILE")" = 600 ] || fail "address file"
echo "ok installs the live site on the VPS, and nothing can empty or replace it by the test site"

# Copies of its back-ups, with the real rsync and the real 0008 behind the key. What has to go is moved aside.
vps="$WORK/vps/back-ups"; map="$WORK/copies"; mkdir -p "$vps" "$WORK/vps/secrets" "$WORK/home/.ssh" "$WORK/aside"; echo old >"$WORK/vps/secrets/app_key"; echo x >"$WORK/vps/versie"
printf 'ssh-ed25519 AAAA somebody' >"$WORK/home/.ssh/authorized_keys"
night() { date -u -d "$1" +%Y%m%d-%H%M%S-nacht; }
back_up() { mkdir -p "$vps/$1/files/public"; echo "PGDMP $1" >"$vps/$1/database.dump"; echo photo >"$vps/$1/files/public/a b.png"; touch -d '2026-01-01' "$vps/$1/files/public/a b.png"; }
no_back_ups() { mv "$vps" "$(mktemp -d "$WORK/aside/XXXXXX")"; mkdir "$vps"; }
one="$(night '30 hours ago')"; two="$(night '6 hours ago')"; back_up "$one"; back_up "$two"
back_up "${two/nacht/update}"; mkdir "$vps/.bezig"; back_up 20990101-000000-nacht; back_up "$(night '40 days ago')"
touch "$WORK/oldversion"; if run --yes kopie-instellen; then fail "set up with an old version"; fi; says 'nog niet klaar'; rm "$WORK/oldversion"; [ ! -e "$KEY_DIR" ] || fail "set up with an old version"
if run kopie-instellen </dev/null; then fail "set up without a yes"; fi; run --dry-run kopie-instellen || fail "dry run"; [ ! -e "$KEY_DIR" ] || fail "changed something"
mkdir "$WORK/other-folder"; echo x >"$WORK/other-folder/file"; if COPY_DIR="$WORK/other-folder" run --yes kopie-instellen; then fail "used a folder of somebody else"; fi; says 'niet leeg'
# A VPS without rsync gets it, only after the yes.
printf '#!/bin/sh\n[ ! -e "$FAKE/norsync" ] || exit 127\nexec %s "$@"\n' "$(command -v rsync)" >"$WORK/bin/rsync"
printf '#!/bin/sh\n[ ! -e "$FAKE/noapt" ] || exit 100\ncase "$*" in *install*rsync*) rm -f "$FAKE/norsync" ;; esac\n' >"$WORK/bin/apt-get"; chmod +x "$WORK/bin/rsync" "$WORK/bin/apt-get"
touch "$WORK/norsync" "$WORK/noapt"; if COPY_DIR="$map" run --yes kopie-instellen; then fail "set up without rsync"; fi; says 'rsync installeren op de VPS is mislukt'; [ ! -e "$map" ] || fail "set up without rsync"; rm "$WORK/noapt"
COPY_DIR="$map" run --yes kopie-instellen || fail "set up"; says 'KLAAR'; [ ! -e "$WORK/norsync" ] || fail "rsync not installed"
copies() { find "$map" -mindepth 1 -maxdepth 1 -name '[0-9]*' -printf '%f\n' | sort | tr '\n' ' '; }
[ "$(copies)" = "$one $two " ] && [ "$map/$one/files/public/a b.png" -ef "$map/$two/files/public/a b.png" ] || fail "copies: $(copies)"
[ "$(stat -c %a "$map" "$map/$two" "$map/$two/database.dump" "$KEY_DIR" "$KEY_DIR/app_key" "$KEY_DIR/sleutel" | tr '\n' ' ')" = '700 700 600 700 600 600 ' ] || fail "rights"
[ "$(cat "$KEY_DIR/app_key")" = old ] && ! grep -rqx old "$map" || fail "the key is not apart from the copies"
grep -qF 'enable --now aquatechservice-kopie.timer' "$WORK/systemctl" && grep -qF "ExecStart=$SITE_COMMAND kopie" "$WORK/units/aquatechservice-kopie.service" || fail "timer"
offsite() { sed -n 's/.*"offsiteAt":"\([^"]*\)".*/\1/p' "$WORK/vps/update/status/backup.json"; }
[ -n "$(offsite)" ] || fail "the site does not know about the copy"
run --yes kopie-instellen || fail "set up again"; [ "$(grep -c aquatechservice-kopie "$WORK/home/.ssh/authorized_keys")" = 1 ] && grep -qx 'ssh-ed25519 AAAA somebody' "$WORK/home/.ssh/authorized_keys" || fail "authorized_keys"
echo "ok fetches the back-ups of live, once each, and leaves other keys alone"

by_key() { ssh -i "$KEY_DIR/sleutel" root@vps.example.com "$@" </dev/null >"$WORK/out" 2>&1; }
for command in id 'cat /etc/shadow' 'rsync --server --sender . /' 'rsync --server --daemon . ; id' 'klaar $(id)' '--empty'; do
  if by_key "$command"; then fail "the key can do: $command"; fi
done
if rsync -e "ssh -i $KEY_DIR/sleutel" "$WORK/df" root@vps.example.com::back-ups/new >"$WORK/out" 2>&1; then fail "the key can write"; fi; [ ! -e "$vps/new" ] || fail "the key can write"
rsync -r -e "ssh -i $KEY_DIR/sleutel" root@vps.example.com::back-ups/../secrets/ "$WORK/leak" >"$WORK/out" 2>&1 || true
[ -z "$(find "$WORK/leak" -type f 2>/dev/null)" ] || fail "the key can read more than the back-ups"
echo "ok the key can only read back-ups"

# A VPS that was taken over cannot spoil what is here.
echo spoiled >"$vps/$one/database.dump"; mv "$vps/$two" "$WORK/aside/"; three="$(night '5 hours ago')"; back_up "$three"; ln -s /etc/passwd "$vps/$three/files/link"; run kopie || fail "fetch"
[ "$(copies)" = "$one $two $three " ] && grep -q PGDMP "$map/$one/database.dump" && [ ! -L "$map/$three/files/link" ] || fail "spoiled"
bad="$(night '4 hours ago')"; back_up "$bad"; echo nonsense >"$vps/$bad/database.dump"; before="$(copies)"
if run kopie; then fail "took a broken database"; fi; says 'geen goede database'; [ "$(copies)" = "$before" ] && [ ! -e "$map/.bezig" ] || fail "kept a broken one"; back_up "$bad"
printf 'Size Avail\n60000M 5999M\n' >"$WORK/df"; if run kopie; then fail "filled the disk"; fi; says 'te weinig ruimte'; [ "$(copies)" = "$before" ] || fail "filled the disk"
printf 'Size Avail\n60000M 20000M\n' >"$WORK/df"; printf 'Size Avail\n60000M 5999M\n' >"$WORK/df-next"
if run kopie; then fail "believed the size that the VPS gave"; fi; says 'werd te vol'; [ "$(copies)" = "$before" ] && [ ! -e "$map/.bezig" ] || fail "kept what did not fit"
printf 'Size Avail\n60000M 20000M\n' >"$WORK/df"; run kopie || fail "fetch again"
mkdir "$map/20200101-000000-nacht"; run kopie || fail "old copies"; [ ! -e "$map/20200101-000000-nacht" ] || fail "old copies stay"
touch "$WORK/offline"; if run kopie; then fail "hid that the VPS is away"; fi; rm "$WORK/offline"
echo new >"$WORK/vps/secrets/app_key"; sed -i 's/"offsiteAt":"[^"]*"/"offsiteAt":""/' "$WORK/vps/update/status/backup.json"
if run kopie; then fail "another key"; fi; says 'sleutel van de site is veranderd'; [ -z "$(offsite)" ] || fail "counted a copy without the right key"; echo old >"$WORK/vps/secrets/app_key"
mv "$map/.kopie" "$map/.weg"; if run kopie; then fail "share is not there"; fi; says 'gekoppeld'; mv "$map/.weg" "$map/.kopie"
# Another folder for the copies, with only old ones, and a VPS that makes no new back-ups.
real="$map"; map="$WORK/old-copies"; mkdir "$map"; touch "$map/.kopie"; echo "$map" >"$KEY_DIR/map"; no_back_ups
for day in 60 50 45 40; do mkdir "$map/$(night "$day days ago")"; done
if run kopie; then fail "the VPS makes no back-ups any more"; fi; says 'te oud'; [ "$(copies | wc -w)" = 3 ] || fail "threw away the last copies"
map="$real"; echo "$map" >"$KEY_DIR/map"
echo "ok a VPS that is broken or taken over does not spoil the copies, and it is no secret when they stop"

echo fresh >"$WORK/vps/secrets/app_key"; key() { cat "$WORK/vps/secrets/app_key"; }
if run kopie-terugzetten "$two" </dev/null; then fail "without a yes"; fi
if run --yes kopie-terugzetten ../../etc; then fail "strange name"; fi; says "$two"; [ "$(key)" = fresh ] || fail "changed something"
touch "$WORK/failrestore"; if run --yes kopie-terugzetten "$two"; then fail "hid a failed restore"; fi; says 'vorige sleutel staat terug'; [ "$(key)" = fresh ] || fail "key gone"; rm "$WORK/failrestore"
run --yes kopie-terugzetten "$two" || fail "kopie-terugzetten"; says 'KLAAR'
grep -q "^root@vps.example.com .*--restore $two" "$WORK/ssh-live" && [ "$(key)" = old ] && [ -s "$vps/$two/files/public/a b.png" ] || fail "received"
grep -qx fresh "$WORK/vps/secrets/"app_key.* && [ ! -e "$WORK/vps/.kopie" ] || fail "received"
echo "ok puts a copy back on the VPS, with its key"
