#!/usr/bin/env bash
# Backup of both databases and both site folders into <stack>/back-ups/dagelijks/<stamp>/.
# Usage:      sudo ./back-up.sh [--keep DAYS] [--dry-run]
# The database dumps are .sql.gz files that 0004-database-herstellen.sh restores as they are.
# Idempotent: every run writes a new timestamped folder and prunes folders older than --keep (default 14). The folder is
# called <stamp>.partial until it is complete; a failed run removes it and prunes nothing.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

KEEP=14
while [ $# -gt 0 ]; do
  case "$1" in
    --keep) KEEP="${2:-}"; shift ;;
    --dry-run) DRY_RUN=1 ;;
    *) die "onbekende optie: $1" ;;
  esac
  shift
done
[[ "$KEEP" =~ ^[0-9]+$ ]] || die "--keep moet een getal zijn"
[ "$DRY_RUN" = 1 ] || require_root
use_stack
root="$STACK_DIR/back-ups/dagelijks"; final="$root/$(stamp)"; out="$final.partial"
log "back-up naar $final"
[ "$DRY_RUN" = 1 ] || trap 'rm -rf "$out"' EXIT
run install -d -m 0750 "$out"
for s in wordpress laravel; do
  check_site "$s"
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] dump $DB_NAME en tar van $SITES_DIR/$s"; continue; fi
  db_root_dump --single-transaction --routines --triggers --events "$DB_NAME" | gzip >"$out/$DB_NAME.sql.gz"
  [ -s "$out/$DB_NAME.sql.gz" ] || die "lege dump voor $DB_NAME"
  tar -czf "$out/$s-bestanden.tar.gz" -C "$SITES_DIR" "$s"
done
run chmod -R go-rwx "$out"
run mv -T "$out" "$final"
log "oude back-ups (>$KEEP dagen) opruimen"
run find "$root" -mindepth 1 -maxdepth 1 -type d -mtime "+$KEEP" -exec rm -rf {} +
log "klaar"
