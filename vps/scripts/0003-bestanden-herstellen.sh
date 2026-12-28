#!/usr/bin/env bash
# VPS task 0003: restore the files (code/docroot) of one site from an archive (.zip, .tar, .tar.gz, .tgz, .tar.bz2, .tar.xz).
# Usage:      sudo ./0003-bestanden-herstellen.sh --site <laravel|wordpress> --archive FILE [--subdir PATH] [--dry-run]
#             --subdir  folder inside the archive that holds the site (e.g. httpdocs); default: the archive root, or its only
#                       top-level folder when there is nothing else.
# Needs:      0002 done.
# Idempotent: re-running replaces the site folder with the archive content; the old folder is first moved to
#             <stack>/back-ups/voor-herstel/, so nothing is lost.
# Rollback:   move the folder back from <stack>/back-ups/voor-herstel/.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

SITE="" ARCHIVE="" SUBDIR=""
while [ $# -gt 0 ]; do
  case "$1" in
    --site) SITE="${2:-}"; shift ;;
    --archive) ARCHIVE="${2:-}"; shift ;;
    --subdir) SUBDIR="${2:-}"; shift ;;
    --dry-run) DRY_RUN=1 ;;
    *) die "onbekende optie: $1" ;;
  esac
  shift
done
[ -f "$ARCHIVE" ] || die "--archive ontbreekt of bestaat niet"
[[ "$SUBDIR" != /* && "$SUBDIR" != *..* ]] || die "--subdir moet een relatief pad zonder .. zijn"
[ "$DRY_RUN" = 1 ] || require_root
use_stack
check_site "$SITE"

case "$ARCHIVE" in
  *.zip) require_cmd unzip; list() { unzip -Z1 -- "$ARCHIVE"; }; extract() { unzip -q -o -- "$ARCHIVE" -d "$1"; } ;;
  *.tar | *.tar.gz | *.tgz | *.tar.bz2 | *.tar.xz) list() { tar -tf "$ARCHIVE"; }; extract() { tar -xf "$ARCHIVE" -C "$1" --no-same-owner; } ;;
  *) die "onbekend archiefformaat (verwacht .zip, .tar, .tar.gz, .tgz, .tar.bz2 of .tar.xz)" ;;
esac

# Reject absolute paths and path traversal before extracting anything.
if list | grep -qE '(^/|(^|/)\.\.(/|$))'; then die "archief bevat absolute paden of '..'; afgebroken"; fi
count="$(list | grep -c .)"; log "archief: $count items"
[ "$count" -gt 0 ] || die "archief is leeg"

target="$SITES_DIR/$SITE"
work="$STACK_DIR/tmp/bestanden-$SITE-$$"
if [ "$DRY_RUN" = 1 ]; then
  log "[dry-run] uitpakken naar $work, oude map naar back-ups/voor-herstel, nieuwe map op $target (subdir: ${SUBDIR:-auto})"
  exit 0
fi

trap 'rm -rf "$work"' EXIT
install -d -m 0750 "$work"
extract "$work"

src="$work"
if [ -n "$SUBDIR" ]; then
  src="$work/$SUBDIR"; [ -d "$src" ] || die "subdir '$SUBDIR' niet gevonden in het archief"
else
  shopt -s nullglob dotglob
  entries=("$work"/*)
  shopt -u nullglob dotglob
  if [ "${#entries[@]}" = 1 ] && [ -d "${entries[0]}" ]; then src="${entries[0]}"; log "enige map in archief gebruikt: ${entries[0]##*/}"; fi
fi
case "$SITE" in
  wordpress) [ -e "$src/wp-config.php" ] || [ -d "$src/wp-content" ] || die "geen wp-config.php of wp-content in $src; gebruik --subdir" ;;
  laravel) [ -f "$src/artisan" ] || die "geen artisan in $src; gebruik --subdir (de map met artisan, niet public/)" ;;
esac

backup="$STACK_DIR/back-ups/voor-herstel"; install -d -m 0750 "$backup"
if [ -n "$(ls -A "$target" 2>/dev/null)" ]; then
  mv "$target" "$backup/$SITE-bestanden-$(stamp)"; log "oude map verplaatst naar $backup"
fi
# 0002 creates the folder empty; without this the site would be moved into it, one level too deep.
if [ -d "$target" ]; then rmdir "$target"; fi
mv -T "$src" "$target"
chown -R 33:33 "$target"
find "$target" -type d -exec chmod 0755 {} +
find "$target" -type f -exec chmod 0644 {} +
[ -f "$target/wp-config.php" ] && chmod 0640 "$target/wp-config.php"
[ -f "$target/.env" ] && chmod 0640 "$target/.env"
log "bestanden van $SITE hersteld in $target. Volgende: 0004 (database) en 0005 (configureren)"
