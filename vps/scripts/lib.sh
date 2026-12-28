# Shared helpers for the VPS scripts. Sourced, not executed.
# shellcheck shell=bash

VPS_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
STACK_DIR="${STACK_DIR:-/opt/aquatechservice}"
DRY_RUN=0

log() { printf '[%s] %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
die() { log "FOUT: $*" >&2; exit 1; }
require_cmd() { local c; for c in "$@"; do command -v "$c" >/dev/null 2>&1 || die "'$c' ontbreekt"; done; }
require_root() { [ "$(id -u)" = 0 ] || die "draai als root (sudo)"; }

# Runs a command, or only prints it with --dry-run.
run() {
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] $*"; else "$@"; fi
}

# Reads one KEY from an env file without sourcing it.
env_get() {
  local key="$1" file="$2" line
  line="$(grep -E "^${key}=" "$file" 2>/dev/null | tail -n1)" || true
  line="${line#*=}"; line="${line%\"}"; line="${line#\"}"
  printf '%s' "$line"
}

# Sets KEY=VALUE in an env-style file: replaces the line, or appends it. Values must not contain newlines. The file is
# replaced in one step and keeps its mode and owner; the value goes through the environment because awk -v eats backslashes.
set_kv() {
  local file="$1" key="$2" value="$3" tmp
  tmp="$(mktemp "${file}.XXXXXX")"
  if grep -qE "^${key}=" "$file" 2>/dev/null; then
    KV_VALUE="$value" awk -v k="$key" 'BEGIN{FS=OFS="="} $1==k {print k "=" ENVIRON["KV_VALUE"]; next} {print}' "$file" >"$tmp"
  else
    { cat "$file" 2>/dev/null || true; printf '%s=%s\n' "$key" "$value"; } >"$tmp"
  fi
  if [ -e "$file" ]; then chmod --reference="$file" "$tmp"; chown --reference="$file" "$tmp"; fi
  mv -f "$tmp" "$file"
}

use_stack() {
  [ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0002-stack-aanmaken.sh"
  SITES_DIR="$(env_get SITES_DIR "$STACK_DIR/.env")"
  SECRETS_DIR="$(env_get SECRETS_DIR "$STACK_DIR/.env")"
  [ -n "$SITES_DIR" ] && [ -n "$SECRETS_DIR" ] || die "SITES_DIR/SECRETS_DIR ontbreken in $STACK_DIR/.env"
}

# docker compose for this stack (project aquatechservice, .env of the stack).
dc() { docker compose --env-file "$STACK_DIR/.env" -f "$VPS_DIR/compose.yaml" "$@"; }

check_site() {
  case "${1:-}" in laravel | wordpress) SITE="$1" ;; *) die "--site moet laravel of wordpress zijn" ;; esac
  if [ "$SITE" = wordpress ]; then
    DB_NAME="$(env_get WP_DB_NAME "$STACK_DIR/.env")"; DB_USER="$(env_get WP_DB_USER "$STACK_DIR/.env")"
    DB_SECRET="$SECRETS_DIR/db_wordpress_password"
  else
    DB_NAME="$(env_get LARAVEL_DB_NAME "$STACK_DIR/.env")"; DB_USER="$(env_get LARAVEL_DB_USER "$STACK_DIR/.env")"
    DB_SECRET="$SECRETS_DIR/db_laravel_password"
  fi
  [[ "$DB_NAME" =~ ^[A-Za-z0-9_]+$ && "$DB_USER" =~ ^[A-Za-z0-9_]+$ ]] || die "ongeldige database- of gebruikersnaam in .env"
  [ -s "$DB_SECRET" ] || die "geheim $DB_SECRET ontbreekt; draai 0002-stack-aanmaken.sh"
}

# MariaDB client as root inside the db container (password read in the container, never on a command line).
db_root() {
  dc exec -T db sh -c 'MYSQL_PWD="$(cat /run/secrets/db_root_password)" exec "$0" -uroot "$@"' mariadb "$@"
}
db_root_dump() {
  dc exec -T db sh -c 'MYSQL_PWD="$(cat /run/secrets/db_root_password)" exec "$0" -uroot "$@"' mariadb-dump "$@"
}

# Creates the database and its user when missing and (re)sets the password and grants. Idempotent.
db_ensure() {
  local pw; pw="$(cat "$DB_SECRET")"
  db_root <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'%' IDENTIFIED BY '$pw';
ALTER USER '$DB_USER'@'%' IDENTIFIED BY '$pw';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'%';
FLUSH PRIVILEGES;
SQL
}

# Opens a dump on stdout whatever its packaging: plain .sql, .gz, .bz2, .xz or a .zip with one .sql file.
dump_format() {
  local magic; magic="$(head -c 4 "$1" | od -An -tx1 | tr -d ' \n')"
  case "$magic" in
    1f8b*) echo gzip ;; 425a68*) echo bzip2 ;; fd377a58) echo xz ;; 504b0304) echo zip ;; *) echo plain ;;
  esac
}
dump_stream() {
  case "$(dump_format "$1")" in
    gzip) gzip -dc -- "$1" ;;
    bzip2) bzip2 -dc -- "$1" ;;
    xz) xz -dc -- "$1" ;;
    zip)
      local entries
      entries="$(unzip -Z1 -- "$1" | grep -iE '\.sql$' || true)"
      [ "$(printf '%s\n' "$entries" | grep -c .)" = 1 ] || die "zip moet precies één .sql-bestand bevatten (gevonden: $(printf '%s\n' "$entries" | grep -c .))"
      unzip -p -- "$1" "$entries" ;;
    *) cat -- "$1" ;;
  esac
}

# Makes a dump importable into MariaDB under our own database and user (byte-safe, LC_ALL=C):
#  - drops CREATE DATABASE / USE lines (the target database is chosen by the importer)
#  - drops DEFINER=... (the old users do not exist here)
#  - maps MySQL 8 collation utf8mb4_0900_ai_ci to one MariaDB knows
# INSERT/REPLACE lines are never touched, so data containing these words stays intact.
clean_sql() {
  LC_ALL=C sed -E \
    -e '/^(CREATE DATABASE|USE `)/d' \
    -e '/^(INSERT|REPLACE)/!{
      s#/\*!50013 DEFINER=[^*]*\*/##g
      s#DEFINER=`[^`]*`@`[^`]*`##g
      s#DEFINER=[^ ]+@[^ ]+##g
      s#utf8mb4_0900_ai_ci#utf8mb4_unicode_520_ci#g
      s#utf8mb4_0900_as_cs#utf8mb4_bin#g
    }'
}

stamp() { date -u +%Y%m%dT%H%M%SZ; }
