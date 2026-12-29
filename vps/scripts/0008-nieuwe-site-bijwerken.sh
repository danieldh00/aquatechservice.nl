#!/usr/bin/env bash
# VPS task 0008: install or update the new site (ops/) on the Docker server this runs on; 0007 starts it on apps01.
# Makes the secrets, builds the images from the followed branch, starts the containers
# and checks the pages. When the new version does not work, the previous one comes back. A timer repeats this every 15 minutes.
# Usage:      sudo ./0008-nieuwe-site-bijwerken.sh [--dry-run] [--force] [--check] [--status]
#               --force   build again, also when there is no new commit or when this commit failed before
#               --check   only look whether there is a new version; installs nothing
#               --status  show the version, the containers and the tunnel; changes nothing
# Neighbours: the Hub runs on the same server. The site is a compose project of its own; images are built in a builder with a
#             limit on memory and CPU, and only with enough memory and disk to spare. Nothing global is pruned.
# Settings:   SITE_DIR (/opt/aquatechservice-site). In <SITE_DIR>/.env: APP_URL and BRANCH (default main).
#             <SITE_DIR>/secrets/tunnel_token: token of the Cloudflare tunnel; without it the site runs but is not public.
# Status:     <SITE_DIR>/update/status/status.json holds the running and the available version after every check and update.
#             The admin can show it later from a read-only mount; it never needs rights on Docker or on this machine.
# Idempotent: yes; secrets and the database are never replaced.
# Undo:       systemctl disable --now aquatechservice-site.timer; docker compose -p aquatechservice-site down;
#             docker buildx rm aquatechservice
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

# sudo and the timer can have another home or none; Docker keeps the builder there.
export HOME=/root
SITE_DIR="${SITE_DIR:-/opt/aquatechservice-site}"
SYSTEMD_DIR="${SYSTEMD_DIR:-/etc/systemd/system}"
REPO_DIR="$(cd "$VPS_DIR/.." && pwd)"
ENV_FILE="$SITE_DIR/.env"
SECRETS="$SITE_DIR/secrets"
SERVICES=(db app ssr web)
BUILDER=aquatechservice
BUILDKIT_IMAGE="moby/buildkit:v0.35.2@sha256:806a47f64ca083ba5729962932a9a5221cce2caf09948e20e671161835091f0c"
BUILD_MEMORY_MB=1024

compose() {
  local files=(-f "$REPO_DIR/ops/compose.yaml")
  if [ -s "$SECRETS/tunnel_token" ]; then files+=(-f "$REPO_DIR/ops/compose.tunnel.yaml"); fi
  docker compose --env-file "$ENV_FILE" "${files[@]}" "$@"
}

# Stops before anything changes when the build would get in the way of the Hub. The Hub itself refuses updates with less than
# 20% of the disk free, so that much stays free, after the 5 GB a build can take.
require_room() {
  local dir total free memory
  dir="$(docker info --format '{{.DockerRootDir}}')"
  read -r total free < <(df --output=size,avail -BM "$dir" | tail -n 1 | tr -d M)
  [ $((free - 5120)) -ge $((total / 5)) ] || die "uitgesteld: maar $free MB schijfruimte vrij; na het bouwen moet 20% ($((total / 5)) MB) over zijn voor de Hub"
  memory="$(awk '/^MemAvailable:/ { print int($2 / 1024) }' "${MEMINFO:-/proc/meminfo}")"
  [ "$memory" -ge $((BUILD_MEMORY_MB + 512)) ] || die "uitgesteld: maar $memory MB geheugen beschikbaar, nodig is $((BUILD_MEMORY_MB + 512)) MB om te bouwen zonder de Hub te hinderen"
}

# A build in a container with limits: when it needs more, only the build fails. It stops afterwards; its cache stays.
build_images() {
  local result=0
  docker buildx inspect "$BUILDER" >/dev/null 2>&1 || docker buildx create --name "$BUILDER" --driver docker-container \
    --driver-opt "image=$BUILDKIT_IMAGE,memory=${BUILD_MEMORY_MB}m,memory-swap=$((BUILD_MEMORY_MB * 2))m,cpu-period=100000,cpu-quota=100000,cpu-shares=128,default-load=true" >/dev/null || return 1
  compose build --builder "$BUILDER" || result=$?
  docker buildx prune --builder "$BUILDER" --force --filter until=72h >/dev/null 2>&1 || true
  docker buildx stop "$BUILDER" >/dev/null 2>&1 || true
  return "$result"
}

# The containers run as other users, so the files are readable; the folder is not.
make_secret() { # <name> <prefix> <bytes>
  if [ -s "$SECRETS/$1" ]; then return 0; fi
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] geheim $1 maken"; return 0; fi
  printf '%s%s' "$2" "$(head -c "$3" /dev/urandom | base64 -w0)" >"$SECRETS/$1"
  chmod 0444 "$SECRETS/$1"
}

make_settings() {
  if [ "$DRY_RUN" = 0 ]; then
    install -d -m 0755 "$SITE_DIR"; install -d -m 0700 "$SECRETS"
    [ -f "$ENV_FILE" ] || install -m 0600 /dev/null "$ENV_FILE"
    [ -n "$(env_get APP_URL "$ENV_FILE")" ] || set_kv "$ENV_FILE" APP_URL "${APP_URL:?APP_URL ontbreekt}"
    [ -n "$(env_get BRANCH "$ENV_FILE")" ] || set_kv "$ENV_FILE" BRANCH "${BRANCH:-main}"
    set_kv "$ENV_FILE" SECRETS_DIR "$SECRETS"
  fi
  make_secret app_key base64: 32
  make_secret db_password '' 24
}

make_timer() {
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] timer aquatechservice-site.timer aanzetten (elk kwartier)"; return 0; fi
  cat >"$SYSTEMD_DIR/aquatechservice-site.service" <<UNIT
[Unit]
Description=New aquatechservice.nl site: install the newest version
Wants=network-online.target
After=network-online.target docker.service
[Service]
Type=oneshot
ExecStart=$VPS_DIR/scripts/0008-nieuwe-site-bijwerken.sh
TimeoutStartSec=3600
UNIT
  cat >"$SYSTEMD_DIR/aquatechservice-site.timer" <<UNIT
[Unit]
Description=New aquatechservice.nl site: look for a new version every 15 minutes
[Timer]
OnCalendar=*:12/15
RandomizedDelaySec=60
[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload
  systemctl enable --now aquatechservice-site.timer >/dev/null 2>&1
}

use_version() { # <commit>
  git -C "$REPO_DIR" checkout --quiet --force --detach "$1"
  set_kv "$ENV_FILE" APP_IMAGE "aquatechservice-app:${1:0:12}"
  set_kv "$ENV_FILE" WEB_IMAGE "aquatechservice-web:${1:0:12}"
}

# Through nginx, PHP and the Vue server; the test address must also tell search engines to stay away.
site_works() {
  local host page
  host="$(env_get APP_URL "$ENV_FILE")"; host="${host#*://}"
  page="$(compose exec -T web wget -qSO - --header "Host: ${host%%/*}" http://127.0.0.1:8080/ 2>&1)" || return 1
  grep -qF 'data-server-rendered="true"' <<<"$page" || return 1
  case "$host" in
    aquatechservice.nl* | www.aquatechservice.nl*) ;;
    *) grep -qi '^ *X-Robots-Tag: noindex' <<<"$page" ;;
  esac
}

start_site() { compose up --detach --wait --wait-timeout 180 "${SERVICES[@]}" && site_works; }

# A token of another tunnel would take part of the visitors of the sites behind it, so look at what the tunnel serves.
start_tunnel() {
  local host names='' _
  if [ ! -s "$SECRETS/tunnel_token" ]; then log "LET OP: nog geen tunnel-token, de site is niet van buiten bereikbaar"; return 0; fi
  host="$(env_get APP_URL "$ENV_FILE")"; host="${host#*://}"
  # A new token is a new file behind the same mount: only a new container reads it.
  if [ "$(sha256sum <"$SECRETS/tunnel_token")" != "$(cat "$SITE_DIR/tunnel" 2>/dev/null || true)" ]; then
    compose up --detach --force-recreate --no-deps tunnel; sha256sum <"$SECRETS/tunnel_token" >"$SITE_DIR/tunnel"
  else
    compose up --detach --no-deps tunnel
  fi
  for _ in $(seq 1 "${TUNNEL_TRIES:-20}"); do
    names="$(compose logs --no-log-prefix tunnel 2>&1 | grep 'Updated to new configuration' | tail -n1 | grep -oE 'hostname\\*":\\*"[^"\\]+' | sed 's/.*"//' | sort -u || true)"
    [ -z "$names" ] || break
    sleep 2
  done
  if [ -n "$names" ] && [ "$names" != "$host" ]; then
    compose rm --stop --force tunnel >/dev/null 2>&1 || true
    rm -f "$SECRETS/tunnel_token"
    die "dit token hoort bij een tunnel met een ander adres ($(tr '\n' ' ' <<<"$names")); tunnel gestopt en token verwijderd. Maak een eigen tunnel met alleen $host"
  fi
  if [ -z "$names" ]; then
    log "LET OP: de tunnel heeft nog geen adres of geen verbinding. Zet in Cloudflare bij de tunnel $host -> http://web:8080"; return 0
  fi
  log "tunnel actief voor $host"
}

# Keeps the images of the current and the previous version.
clean_up() {
  local tag
  while read -r tag; do
    case "$tag" in *":${1:0:12}" | *":${2:0:12}") ;; *) docker image rm "$tag" >/dev/null 2>&1 || true ;; esac
  done < <(docker image ls --format '{{.Repository}}:{{.Tag}}' | grep -E '^aquatechservice-(app|web):[0-9a-f]{12}$' || true)
}

# For the admin of the site; only commits and times, so nothing needs escaping.
write_status() { # <available commit>
  local dir="$SITE_DIR/update/status" tmp
  install -d -m 0755 "$SITE_DIR/update" "$dir"
  tmp="$(mktemp "$dir/.status.XXXXXX")"
  printf '{"current":"%s","available":"%s","failed":"%s","checkedAt":"%s"}\n' "$(cat "$SITE_DIR/versie" 2>/dev/null || true)" "$1" \
    "$(cat "$SITE_DIR/mislukt" 2>/dev/null || true)" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" >"$tmp"
  chmod 0644 "$tmp"; mv -f "$tmp" "$dir/status.json"
}

fetch_newest() { # <branch>: prints the commit
  git -C "$REPO_DIR" fetch --quiet --depth 1 origin "$1" || die "GitHub is niet bereikbaar"
  git -C "$REPO_DIR" rev-parse FETCH_HEAD
}

check_version() {
  local new current
  [ -f "$ENV_FILE" ] || die "de site is hier nog niet ingericht"
  exec 9>"$SITE_DIR/.lock"
  flock -n 9 || { log "er loopt nu een update; kijk zo nog eens"; return 0; }
  new="$(fetch_newest "$(env_get BRANCH "$ENV_FILE")")"
  current="$(cat "$SITE_DIR/versie" 2>/dev/null || true)"
  write_status "$new"
  if [ "$new" = "$current" ]; then log "geen update: ${new:0:12} is de nieuwste versie"; return 0; fi
  log "update beschikbaar: ${new:0:12} ($(git -C "$REPO_DIR" log -1 --format=%s "$new")); nu draait ${current:0:12}"
  if [ "$new" = "$(cat "$SITE_DIR/mislukt" 2>/dev/null || true)" ]; then log "LET OP: deze versie werkte eerder niet en wordt niet vanzelf geïnstalleerd"; fi
}

show_status() {
  [ -f "$ENV_FILE" ] || die "de site is hier nog niet ingericht"
  log "versie: $(cat "$SITE_DIR/versie" 2>/dev/null || echo geen) (branch $(env_get BRANCH "$ENV_FILE"))"
  if [ -s "$SITE_DIR/mislukt" ]; then log "LET OP: versie $(cat "$SITE_DIR/mislukt") werkte niet en wordt overgeslagen"; fi
  compose ps --all --format 'table {{.Service}}\t{{.Status}}'
  if site_works; then log "de site antwoordt"; else die "de site antwoordt niet goed"; fi
}

main() {
  local force=0 action=update argument branch current new built=0
  for argument in "$@"; do
    case "$argument" in --dry-run) DRY_RUN=1 ;; --force) force=1 ;; --check) action=check ;; --status) action=status ;; *) die "onbekende optie: $argument" ;; esac
  done
  require_root; require_cmd git flock docker
  if [ "$action" = status ]; then show_status; return; fi
  if [ "$action" = check ]; then check_version; return; fi

  if [ "$DRY_RUN" = 0 ]; then
    install -d -m 0755 "$SITE_DIR"
    exec 9>"$SITE_DIR/.lock"
    flock -w "${LOCK_WAIT:-3000}" 9 || die "er loopt al een update"
  fi
  make_settings; make_timer

  branch="$(env_get BRANCH "$ENV_FILE")"; branch="${branch:-${BRANCH:-main}}"
  if [ "$DRY_RUN" = 1 ]; then
    new="$(git -C "$REPO_DIR" ls-remote origin "refs/heads/$branch" | cut -f1)"
    log "[dry-run] versie ${new:-onbekend} van $branch bouwen en starten (nu: $(cat "$SITE_DIR/versie" 2>/dev/null || echo geen))"
    return
  fi
  new="$(fetch_newest "$branch")"
  current="$(cat "$SITE_DIR/versie" 2>/dev/null || true)"
  write_status "$new"

  if [ "$force" = 0 ] && [ "$new" = "$current" ]; then
    start_site >/dev/null 2>&1 || die "de site antwoordt niet goed; kijk met --status"
    start_tunnel; log "al bij: ${new:0:12}"; return
  fi
  if [ "$force" = 0 ] && [ "$new" = "$(cat "$SITE_DIR/mislukt" 2>/dev/null || true)" ]; then
    log "versie ${new:0:12} werkte eerder niet; wacht op een nieuwere (of --force)"; return
  fi

  require_room
  log "versie ${new:0:12} bouwen"
  use_version "$new"
  if build_images && built=1 && start_site; then
    printf '%s\n' "$new" >"$SITE_DIR/versie"; rm -f "$SITE_DIR/mislukt"; write_status "$new"
    log "versie ${new:0:12} draait"
    clean_up "$new" "${current:-$new}"
    start_tunnel
    return
  fi
  compose logs --tail 30 app ssr web 2>&1 | cut -c1-300 || true
  # Skipped from now on. Not after a failed build: that can be a download that works the next time.
  if [ "$built" = 1 ]; then printf '%s\n' "$new" >"$SITE_DIR/mislukt"; write_status "$new"; fi
  if [ -n "$current" ] && [ "$current" != "$new" ]; then
    use_version "$current"
    start_site || die "versie ${new:0:12} werkt niet en de vorige start ook niet"
    die "versie ${new:0:12} werkt niet; de vorige (${current:0:12}) draait weer"
  fi
  die "versie ${new:0:12} start niet goed; zie de regels hierboven"
}
main "$@"
