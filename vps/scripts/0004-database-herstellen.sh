#!/usr/bin/env bash
# VPS task 0004: restore the database of one site from a dump in ONE go.
# Usage:      sudo ./0004-database-herstellen.sh --site <laravel|wordpress> --dump FILE [--yes] [--dry-run]
#             FILE: .sql, .sql.gz, .sql.bz2, .sql.xz or a .zip holding one .sql (packaging is detected from the content).
#             --yes  required to replace a database that already has tables.
#             --dry-run  reads the dump and reports what would happen; changes nothing and needs no running stack.
# Needs:      0002 done (database container running).
# What it does: ensures database + user, takes a safety dump of the current content, drops and recreates the database,
#             imports the cleaned dump (CREATE DATABASE/USE lines, DEFINER=, MySQL 8 collation fixed), verifies tables,
#             and puts the safety dump back when the import fails.
# Idempotent: yes; restoring the same dump twice gives the same result.
# Rollback:   the safety dump is <stack>/back-ups/voor-herstel/<db>-<stamp>.sql.gz (valid input for this script).
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

SITE="" DUMP="" YES=0
while [ $# -gt 0 ]; do
  case "$1" in
    --site) SITE="${2:-}"; shift ;;
    --dump) DUMP="${2:-}"; shift ;;
    --yes) YES=1 ;;
    --dry-run) DRY_RUN=1 ;;
    *) die "onbekende optie: $1" ;;
  esac
  shift
done
[ -f "$DUMP" ] || die "--dump ontbreekt of bestaat niet"
require_cmd gzip bzip2 xz unzip
[ "$DRY_RUN" = 1 ] || require_root
use_stack
check_site "$SITE"

format="$(dump_format "$DUMP")"
log "dump: $DUMP ($format, $(du -h -- "$DUMP" | cut -f1)) -> database $DB_NAME"

# One read pass of the raw dump: sanity check and a report of what gets cleaned.
stats="$(dump_stream "$DUMP" | LC_ALL=C awk '
  /^CREATE TABLE/ {t++} /^(INSERT|REPLACE)/ {i++} /^(CREATE DATABASE|USE `)/ {d++}
  !/^(INSERT|REPLACE)/ && /DEFINER=/ {f++} !/^(INSERT|REPLACE)/ && /utf8mb4_0900_/ {c++}
  END {printf "%d %d %d %d %d", t, i, d, f, c}')"
read -r tables inserts dbl definers collations <<<"$stats"
log "in dump: $tables tabellen, $inserts INSERT-regels; opgeschoond: $dbl database-regels, $definers DEFINER, $collations MySQL8-collations"
[ "$tables" -gt 0 ] || die "geen CREATE TABLE in de dump: geen geldige mysqldump?"
if [ "$DRY_RUN" = 1 ]; then
  log "[dry-run] zou database $DB_NAME opnieuw aanmaken (na veiligheidsdump) en de dump importeren; niets gewijzigd"
  exit 0
fi

dc ps --status running --format '{{.Service}}' | grep -qx db || die "database-container draait niet (draai 0002)"
db_ensure

existing="$(db_root -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME'")"
safety=""
if [ "$existing" -gt 0 ]; then
  [ "$YES" = 1 ] || die "database $DB_NAME heeft al $existing tabellen; voeg --yes toe om te vervangen"
  install -d -m 0750 "$STACK_DIR/back-ups/voor-herstel"
  safety="$STACK_DIR/back-ups/voor-herstel/$DB_NAME-$(stamp).sql.gz"
  log "veiligheidsdump van huidige database: $safety"
  db_root_dump --single-transaction --routines --triggers --events "$DB_NAME" | gzip >"$safety"
fi

import() { # stdin = cleaned SQL
  db_root --default-character-set=utf8mb4 --max-allowed-packet=256M \
    --init-command="SET unique_checks=0, foreign_key_checks=0" "$DB_NAME"
}
reset_db() { db_root -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;"; }

log "database leegmaken en importeren"
reset_db
if ! { dump_stream "$DUMP" | clean_sql | import; }; then
  log "IMPORT MISLUKT"
  if [ -n "$safety" ]; then
    log "vorige database terugzetten uit $safety"
    reset_db; gzip -dc "$safety" | import || die "terugzetten mislukt; veiligheidsdump staat nog in $safety"
    die "import mislukt; vorige database is teruggezet"
  fi
  die "import mislukt; database $DB_NAME staat (deels) leeg"
fi

got="$(db_root -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME'")"
[ "$got" -gt 0 ] || die "na import geen tabellen in $DB_NAME"
log "klaar: $got tabellen in $DB_NAME ($tables verwacht). Volgende: 0005 (configureren)"
