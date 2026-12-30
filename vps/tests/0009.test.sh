#!/usr/bin/env bash
# Tests 0009 with a fake `curl` that plays the old or the new site. Run: bash vps/tests/0009.test.sh
set -euo pipefail
SCRIPT="$(cd "$(dirname "$0")/../scripts" && pwd)/0009-omzetting-controleren.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir "$WORK/bin"; export FAKE="$WORK" PATH="$WORK/bin:$PATH"
cat >"$WORK/bin/curl" <<'SH'
#!/usr/bin/env bash
while [ $# -gt 0 ]; do
  case "$1" in -D) headers="$2"; shift ;; -o) body="$2"; shift ;; -w | -m | --retry) shift ;; -*) ;; *) url="$1" ;; esac
  shift
done
echo "$url" >>"$FAKE/urls"
host="${url#*://}"; host="${host%%/*}"; path="/${url#*://*/}"; status=200; to=''; new=1; robots=''; origin=https://aquatechservice.nl
[ ! -e "$FAKE/old" ] || new=0
case "$host" in *den-hollander.com) robots='noindex, nofollow'; origin="https://$host" ;; esac
[ ! -e "$FAKE/noindex" ] || robots=noindex
case "$path" in
  /quotation) status=302 to=/offerte-aanvragen ;;
  /levering/producten) status=302 to=/levering-producten ;;
  /over-ons/) status=301 to="https://$host/over-ons" ;;
  /hvtberegening/bestaat-niet) status=302 to=/ ;;
  /hvtberegening/*) [ "$new" = 0 ] || { status=301; to="/$(cat "$FAKE/folder" 2>/dev/null || echo beregening)/${path##*/}"; } ;;
  /bestaat-niet) status=404 ;;
  "$(cat "$FAKE/gone" 2>/dev/null)") status=404 ;;
esac
case "$url" in http://*) status=301 to="https://$host$path" ;; esac
{ printf 'HTTP/2 %s\r\n' "$status"; [ -z "$to" ] || printf 'Location: %s\r\n' "$to"
  [ "$new" = 0 ] || printf 'X-Page-Cache: hit\r\n'; [ -z "$robots" ] || printf 'X-Robots-Tag: %s\r\n' "$robots"; } >"$headers"
if [ "$new" = 1 ]; then printf '<link rel="canonical" href="%s%s"><div data-server-rendered="true">' "$origin" "$path"; else echo '<html>'; fi >"$body"
printf '%s' "$status"
SH
chmod +x "$WORK/bin/curl"
fail() { echo "FAIL: $*" >&2; cat "$WORK/out" >&2; exit 1; }
run() { bash "$SCRIPT" "$@" >"$WORK/out" 2>&1; }
says() { grep -qF -- "$1" "$WORK/out" || fail "expected: $1"; }

if run; then fail "no choice"; fi; run --dry-run nieuw || fail "dry run"; [ ! -e "$WORK/urls" ] || fail "the dry run asked for a page"
run test || fail "test"; says 'KLAAR'
run nieuw || fail "nieuw"; says 'www.aquatechservice.nl: alle'
grep -qxF "https://aquatechservice.nl/hvtberegening/'t%20harde" "$WORK/urls" || fail "an address with a quote"
if run oud; then fail "took the new site for the old one"; fi; says 'komt van de nieuwe site'
echo "ok checks the test site and the real one"
touch "$WORK/noindex"; if run nieuw; then fail "noindex on the real site"; fi; says 'afgeschermd'; rm "$WORK/noindex"
echo /contact >"$WORK/gone"; if run nieuw; then fail "missed a page"; fi; says 'https://www.aquatechservice.nl/contact geeft 404'; rm "$WORK/gone"
touch "$WORK/old"; run oud || fail "oud"; if run nieuw; then fail "took the old site for the new one"; fi; says 'komt niet van de nieuwe site'
echo contact >"$WORK/folder"; rm "$WORK/old"; if run nieuw; then fail "missed a wrong redirect"; fi; says "verwacht 301 naar /beregening/"
echo "ok sees noindex, a page that is gone and the wrong site"
