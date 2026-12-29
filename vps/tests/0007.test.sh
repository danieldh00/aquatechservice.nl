#!/usr/bin/env bash
# Tests 0007 with fake `ssh` and `curl`: dry run, refusals, install, short command, clean-up and what crosses the connection.
# Run (as root): bash vps/tests/0007.test.sh
set -euo pipefail
SOURCE="$(cd "$(dirname "$0")/../scripts" && pwd)/0007-nieuwe-site-apps01.sh"; SCRIPT="$SOURCE"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin"
export FAKE="$WORK" PATH="$WORK/bin:$PATH" SITE_COMMAND="$WORK/aquatechservice-site" OLD_SCRIPT="$WORK/site-vm.sh" OLD_SNIPPET="$WORK/old.yaml" SITE_WAIT_STEP=0

cat >"$WORK/bin/ssh" <<'SH'
#!/usr/bin/env bash
case " $* " in *' -O exit '*) exit 0 ;; esac
line="${*: -1}"; target="${*: -2:1}"
# This one really runs, on a folder that plays the VPS.
if [[ "$line" == *' -xpf '* ]]; then echo "$target overzetten" >>"$FAKE/ssh-live"; eval "${line//\/opt\/aquatechservice-site/$FAKE/vps}"; exit; fi
input="$(cat)"
echo "$target $line" >>"$FAKE/ssh-live"
echo "$line" >>"$FAKE/ssh"
[ ! -e "$FAKE/offline" ] || { echo 'Permission denied' >&2; exit 255; }
case "$line $input" in
  *'test -s '*tunnel_token*) [ -s "$FAKE/token" ] ;;
  *'test -d '*) [ -e "$FAKE/repo" ] ;;
  *tunnel_token*) printf '%s' "$input" >"$FAKE/token" ;;
  *MemAvailable*) echo 'Nu vrij:     3000 MB geheugen, 20G schijf (60% vol)' ;;
  *'git clone'*) touch "$FAKE/repo" ;;
  *--check*) echo 'geen update' ;;
  *'test -s '*versie*) [ -e "$FAKE/repo" ] ;;
  *'find '*-hand*) printf '20261229-100000-hand\n20261229-120000-hand\n' ;;
  *' tar '*' -cf '*) tar -C "$FAKE/site" -cf - back-ups/20261229-120000-hand secrets/app_key ;;
  *--restore*) [ ! -e "$FAKE/failrestore" ] ;;
  'mv -f '*) eval "${line//\/opt\/aquatechservice-site/$FAKE/vps}" ;;
  *0008*) echo 'versie abc draait'; [ ! -e "$FAKE/failinstall" ] ;;
esac
SH
printf '#!/bin/sh\nprintf "HTTP/2 200 \\r\\nx-robots-tag: noindex, nofollow\\r\\n"\n' >"$WORK/bin/curl"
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
echo "ok short command checks, updates and reports a failure"

echo 'not ours' >"$WORK/other"; SCRIPT="$SOURCE"
SITE_COMMAND="$WORK/other" run --yes || fail "run"; says 'niet vervangen'; [ "$(cat "$WORK/other")" = 'not ours' ] || fail "replaced a foreign file"
echo "ok leaves a foreign command alone"

# The live site on the VPS.
SCRIPT="$SOURCE"; rm -f "$WORK/repo" "$WORK/token" "$WORK/ssh-live"
export TUNNEL_TOKEN_FILE="$WORK/tokenfile" SITE_COMMAND="$WORK/bin/aquatechservice-live" LIVE_FILE="$WORK/live"
if run overzetten; then fail "copied to the test site"; fi; says 'alleen met --live'
if run --live --yes </dev/null; then fail "no address"; fi; says 'LIVE_SSH'
export LIVE_SSH=root@vps.example.com
if run --live --yes overzetten; then fail "copied to nothing"; fi; says 'nog niet op de VPS'
run --live --dry-run || fail "dry run"; says 'naast de shop en de Hub'; [ ! -e "$LIVE_FILE" ] || fail "the dry run saved the address"
run --live --yes || fail "live"; says 'gaat nog naar de oude hosting'
grep -q '^root@vps.example.com env APP_URL=https://aquatechservice.nl bash ' "$WORK/ssh-live" || fail "0008 not started on the VPS"
grep -q 'aquatechservice.nl.git main' "$WORK/ssh-live" || fail "live follows main"
if grep -q apps01 "$WORK/ssh-live"; then fail "touched apps01"; fi
unset LIVE_SSH; SCRIPT="$SITE_COMMAND"; [ "$(stat -c %a "$LIVE_FILE")" = 600 ] || fail "address file"
mkdir -p "$WORK/site/back-ups/20261229-120000-hand" "$WORK/site/secrets"; echo dump >"$WORK/site/back-ups/20261229-120000-hand/database.dump"; echo key >"$WORK/site/secrets/app_key"
mkdir -p "$WORK/vps/secrets"; echo old >"$WORK/vps/secrets/app_key"; key() { cat "$WORK/vps/secrets/app_key"; }
if run overzetten </dev/null; then fail "copied without a yes"; fi; [ "$(key)" = old ] || fail "copied without a yes"
touch "$WORK/failrestore"; if run overzetten --yes; then fail "hid a failed restore"; fi; says 'oude sleutel staat terug'; [ "$(key)" = old ] || fail "old key gone"
rm "$WORK/failrestore"; ln -s database.dump "$WORK/site/back-ups/20261229-120000-hand/link"
if run overzetten --yes; then fail "took a link along"; fi; [ "$(key)" = old ] && [ ! -e "$WORK/vps/back-ups/20261229-120000-hand/link" ] || fail "took a link along"
rm "$WORK/site/back-ups/20261229-120000-hand/link"
run overzetten --yes || fail "overzetten"; says 'inhoud, instellingen en aanvragen'
grep -q 'daniel@apps01 .*--backup' "$WORK/ssh-live" && grep -q '^root@vps.example.com .*--restore 20261229-120000-hand' "$WORK/ssh-live" || fail "wrong server"
if grep -E '^daniel@apps01 .*(--restore|overzetten)' "$WORK/ssh-live"; then fail "wrote to apps01"; fi
[ "$(key)" = key ] && [ -s "$WORK/vps/back-ups/20261229-120000-hand/database.dump" ] && grep -qx old "$WORK/vps/secrets/"app_key.* && [ ! -e "$WORK/vps/.overzetten" ] || fail "received"
echo "ok installs the live site on the VPS and takes the data of apps01 along"
