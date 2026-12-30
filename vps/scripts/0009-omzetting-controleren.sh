#!/usr/bin/env bash
# VPS task 0009: checks every known address of the site from outside; for the switch of aquatechservice.nl to the new site.
# Usage:      ./0009-omzetting-controleren.sh [--dry-run] <test|oud|nieuw>
#               test   the new site on its test address, before the switch
#               oud    aquatechservice.nl and www, still on the old site: before the switch and after going back
#               nieuw  aquatechservice.nl and www on the new site: after the switch
#             Every address of old-site/sitemap.xml, the files in css, img, pdf and storage, the redirects, http and a page that does
#             not exist; on the new site also the header of its page cache, the canonical and noindex. Sends no form and no mail.
# Settings:   TEST_HOST (aquatechservice.den-hollander.com), WAIT (seconds between requests, default 0).
# Idempotent: yes, it only reads. Needs no root and runs anywhere with curl and this repository.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

ROOT="$(cd "$VPS_DIR/.." && pwd)"
REAL=aquatechservice.nl
MODE=''
while [ $# -gt 0 ]; do
  case "$1" in
    --dry-run) DRY_RUN=1 ;;
    test | oud | nieuw) MODE="$1" ;;
    *) die "onbekende optie: $1 (gebruik test, oud, nieuw of --dry-run)" ;;
  esac
  shift
done
case "$MODE" in
  test) HOSTS=("${TEST_HOST:-aquatechservice.den-hollander.com}") ;;
  oud | nieuw) HOSTS=("$REAL" "www.$REAL") ;;
  *) die "kies test, oud of nieuw" ;;
esac
require_cmd curl

mapfile -t PAGES < <(grep -oE '<loc>[^<]+' "$ROOT/old-site/sitemap.xml" | sed -E "s#<loc>https?://(www\.)?$REAL##; s#&amp;#\&#g; s/&#039;/'/g; s# #%20#g; s#^\$#/#" | grep -vxE '/quotation|/levering/producten' | sort -u)
mapfile -t FILES < <(cd "$ROOT" && find css img pdf storage -type f | sed 's# #%20#g; s#^#/#' | sort)
[ "${#PAGES[@]}" -gt 0 ] && [ "${#FILES[@]}" -gt 0 ] || die "geen adressen gevonden in $ROOT"
if [ "$DRY_RUN" = 1 ]; then log "[dry-run] ${#PAGES[@]} pagina's en ${#FILES[@]} bestanden nakijken op ${HOSTS[*]}"; exit 0; fi

WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
errors=0 count=0
wrong() { log "FOUT: $*"; errors=$((errors + 1)); }
# Sets `status`; headers and body are in the files.
ask() { # <url>
  count=$((count + 1)); sleep "${WAIT:-0}"
  status="$(curl -sS --globoff --suppress-connect-headers --retry 2 -m 30 -D "$HEADERS" -o "$BODY" -w '%{http_code}' "$1" 2>/dev/null || true)"
}
header() { sed -n "s/^$1: *//Ip" "$HEADERS" | tail -n 1 | tr -d '\r'; }
redirects() { # <url> <status> <target>: the new site may leave out the host
  local to origin; origin="${1%%://*}://$(cut -d/ -f1 <<<"${1#*://}")"
  ask "$1"; to="$(header location)"
  [[ "$to" != /* ]] || to="$origin$to"
  [ "$status" = "$2" ] && [ "${to%/}" = "${3%/}" ] || wrong "$1 geeft $status ${to:-zonder doel}, verwacht $2 $3"
}

check() { # <host>
  local host="$1" site path to canonical own
  HEADERS="$WORK/$host.headers"; BODY="$WORK/$host.body"
  log "$host nakijken"
  site="https://$host"
  for path in "${PAGES[@]}"; do
    ask "$site$path"
    # Since 2026-12-30 the new site has these pages under /beregening/. In one step, or search engines lose the way.
    if [ "$MODE" != oud ] && [[ "$path" == /hvtberegening/* ]]; then
      to="$(header location)"
      [ "$status" = 301 ] && [[ "$to" == /beregening/* ]] || { wrong "$site$path geeft $status ${to:-zonder doel}, verwacht 301 naar /beregening/"; continue; }
      path="$to"; ask "$site$path"
    fi
    [ "$status" = 200 ] || { wrong "$site$path geeft $status"; continue; }
    [ "$path" != /login ] || continue
    if grep -q '<title>One moment, please' "$BODY"; then wrong "$site$path: botcontrole van de oude hosting, geen echt antwoord"; continue; fi
    if [ "$MODE" = oud ]; then
      [ -z "$(header x-page-cache)" ] || wrong "$site$path komt van de nieuwe site"
    else
      [ -n "$(header x-page-cache)" ] || wrong "$site$path komt niet van de nieuwe site"
      grep -qF 'data-server-rendered="true"' "$BODY" || wrong "$site$path is niet op de server opgebouwd"
      canonical="$(grep -oE '<link rel="canonical" href="[^"]*' "$BODY" | sed 's/.*"//')"
      own="$([ "$MODE" = nieuw ] && echo "https://$REAL" || echo "$site")"
      [[ "$canonical" == "$own"* ]] || wrong "$site$path heeft canonical '${canonical:-geen}'"
      if [ "$MODE" = nieuw ]; then
        [ -z "$(header x-robots-tag)" ] || wrong "$site$path is afgeschermd voor zoekmachines"
      else
        [[ "$(header x-robots-tag)" == noindex* ]] || wrong "$site$path is niet afgeschermd voor zoekmachines"
      fi
    fi
  done
  for path in "${FILES[@]}"; do
    ask "$site$path"
    [ "$status" = 200 ] || wrong "$site$path geeft $status"
  done
  for path in /robots.txt /sitemap.xml /favicon.ico; do ask "$site$path"; [ "$status" = 200 ] || wrong "$site$path geeft $status"; done
  redirects "$site/quotation" 302 "$site/offerte-aanvragen"
  redirects "$site/levering/producten" 302 "$site/levering-producten"
  redirects "$site/over-ons/" 301 "$site/over-ons"
  redirects "$site/hvtberegening/bestaat-niet" 302 "$site"
  ask "$site/bestaat-niet"; [ "$status" = 404 ] || wrong "$site/bestaat-niet geeft $status, verwacht 404"
  [ "$MODE" = test ] || redirects "http://$host/over-ons" 301 "$site/over-ons"
  if [ "$errors" = 0 ]; then log "$host: alle $count verzoeken zijn goed"; else log "$host: $errors fouten in $count verzoeken"; return 1; fi
}

# The hosts at the same time, each in its own shell with its own files and counters.
jobs=() failed=0
for host in "${HOSTS[@]}"; do check "$host" & jobs+=("$!"); done
for job in "${jobs[@]}"; do wait "$job" || failed=1; done
[ "$failed" = 0 ] || die "niet alles is goed; zie de regels hierboven"
log "KLAAR: alles is goed"
