# Shared helpers for the VPS scripts. Sourced, not executed.
# shellcheck shell=bash

VPS_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DRY_RUN=0

log() { printf '[%s] %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
die() { log "FOUT: $*" >&2; exit 1; }
require_cmd() { local c; for c in "$@"; do command -v "$c" >/dev/null 2>&1 || die "'$c' ontbreekt"; done; }
require_root() { [ "$(id -u)" = 0 ] || die "draai als root (sudo)"; }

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
