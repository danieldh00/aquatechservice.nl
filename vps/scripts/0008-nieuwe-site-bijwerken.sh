#!/usr/bin/env bash
# VPS task 0008: install or update the new site (ops/) on the Docker server this runs on; 0007 starts it on apps01.
# Makes the secrets, builds the images from the followed branch, starts the containers
# and checks the pages. When the new version does not work, the previous one comes back. A timer repeats this every 15 minutes.
# Usage:      sudo ./0008-nieuwe-site-bijwerken.sh [--dry-run] [--force] [--check] [--status]
#                                                    [--backup] [--restore <back-up>] [--user <e-mail>]
#               --force   build again, also when there is no new commit or when this commit failed before
#               --check   only look whether there is a new version; installs nothing
#               --status  show the version, the containers and the tunnel; changes nothing
#               --backup  back up the database and the uploaded files now (--backup-nightly: the same, for the timer)
#               --restore put a back-up back (a name from <SITE_DIR>/back-ups), after a back-up of what is there now
#               --requested do what the admin of the site asked for; started by aquatechservice-site-request.path
#               --user    make a user for the admin, or a new password; the password is shown once and stored nowhere
# Neighbours: the Hub runs on the same server. The site is a compose project of its own; images are built in a builder with a
#             limit on memory and CPU, and only with enough memory and disk to spare. Nothing global is pruned.
# Settings:   SITE_DIR (/opt/aquatechservice-site). In <SITE_DIR>/.env: APP_URL and BRANCH (default main).
#             <SITE_DIR>/secrets/tunnel_token: token of the Cloudflare tunnel; without it the site runs but is not public.
# Admin:      <SITE_DIR>/update/status/ is mounted read-only in the app: status.json (running version, newest version and the changes
#             in between) and run.json (the last update: step and result). <SITE_DIR>/update/request/ is the only place where the app
#             can write: a file `check` or `update` there starts --requested. Only its name counts, so the app has no rights on
#             Docker or on this machine and cannot choose what gets installed.
# Back-ups:   <SITE_DIR>/back-ups/<time>-<kind>/ with database.dump (pg_dump, custom format) and, except before an update,
#             files/: storage/app of the site, so the images of the admin and the photos of visitors (personal data).
#             A file that did not change is a hard link to the previous back-up. Kept: 14 nightly, 10 before an update, 5 others,
#             and nothing older than 30 days. Passwords in the settings are encrypted with secrets/app_key: without that file they are lost.
#             They are on the same disk as the site, so they do not replace the back-up of the whole VM.
# Idempotent: yes; secrets and the database are never replaced.
# Undo:       systemctl disable --now aquatechservice-site.timer aquatechservice-site-backup.timer aquatechservice-site-request.path; docker compose -p aquatechservice-site down;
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
BACKUPS="$SITE_DIR/back-ups"
STATUS_DIR="$SITE_DIR/update/status"
REQUESTS="$SITE_DIR/update/request"
APP_UID=82
SERVICES=(db app ssr web)
BUILDER=aquatechservice
BUILDKIT_IMAGE="moby/buildkit:v0.35.2@sha256:806a47f64ca083ba5729962932a9a5221cce2caf09948e20e671161835091f0c"
BUILD_MEMORY_MB=1024
# Besides the host of APP_URL, the tunnel may only serve these.
REAL_HOSTS=(aquatechservice.nl www.aquatechservice.nl)

compose() {
  local files=(-f "$REPO_DIR/ops/compose.yaml")
  if [ -s "$SECRETS/tunnel_token" ]; then files+=(-f "$REPO_DIR/ops/compose.tunnel.yaml"); fi
  # Not in a version from before this file, and not before make_settings made the folders.
  if [ -f "$REPO_DIR/ops/compose.update.yaml" ] && [ -n "$(env_get UPDATE_DIR "$ENV_FILE")" ]; then files+=(-f "$REPO_DIR/ops/compose.update.yaml"); fi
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
    install -d -m 0755 "$SITE_DIR/update" "$STATUS_DIR"
    install -d -m 0755 -o "$APP_UID" -g "$APP_UID" "$REQUESTS"
    set_kv "$ENV_FILE" UPDATE_DIR "$SITE_DIR/update"
  fi
  make_secret app_key base64: 32
  make_secret db_password '' 24
}

make_timer() {
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] timers aanzetten: bijwerken elk kwartier, back-up elke nacht, verzoeken uit het beheer"; return 0; fi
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
  cat >"$SYSTEMD_DIR/aquatechservice-site-backup.service" <<UNIT
[Unit]
Description=New aquatechservice.nl site: back up the database and the files
After=docker.service
[Service]
Type=oneshot
ExecStart=$VPS_DIR/scripts/0008-nieuwe-site-bijwerken.sh --backup-nightly
TimeoutStartSec=3600
UNIT
  cat >"$SYSTEMD_DIR/aquatechservice-site-backup.timer" <<UNIT
[Unit]
Description=New aquatechservice.nl site: back-up every night
[Timer]
OnCalendar=*-*-* 02:40
Persistent=true
[Install]
WantedBy=timers.target
UNIT
  cat >"$SYSTEMD_DIR/aquatechservice-site-request.service" <<UNIT
[Unit]
Description=New aquatechservice.nl site: do what the admin asked for
After=network-online.target docker.service
StartLimitIntervalSec=60
StartLimitBurst=10
[Service]
Type=oneshot
ExecStart=$VPS_DIR/scripts/0008-nieuwe-site-bijwerken.sh --requested
TimeoutStartSec=7200
UNIT
  cat >"$SYSTEMD_DIR/aquatechservice-site-request.path" <<UNIT
[Unit]
Description=New aquatechservice.nl site: watch for requests of the admin
[Path]
PathExists=$REQUESTS/check
PathExists=$REQUESTS/update
[Install]
WantedBy=multi-user.target
UNIT
  systemctl daemon-reload
  # After too many requests in a minute systemd stops watching; this starts it again.
  systemctl reset-failed aquatechservice-site-request.service aquatechservice-site-request.path >/dev/null 2>&1 || true
  systemctl enable --now aquatechservice-site.timer aquatechservice-site-backup.timer aquatechservice-site-request.path >/dev/null 2>&1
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

# A container for one command on the volume of the app, so it also works when the app itself does not start.
in_app() { compose run --rm --no-deps -T --entrypoint sh app -c "$1" 2>/dev/null; }

# Copies the uploaded files out of the volume. A file that is the same as in the previous back-up becomes a hard link.
back_up_files() { # <folder>
  local previous file
  previous="$(find "$BACKUPS" -mindepth 2 -maxdepth 2 -type d -name files -not -path '*/.*' | sort | tail -n 1)"
  mkdir "$1/files" || return 1
  in_app 'exec tar -C storage/app -cf - .' </dev/null \
    | tar -C "$1/files" --no-same-owner --no-same-permissions -xf - || return 1
  find "$1/files" ! -type f ! -type d -delete
  [ -n "$previous" ] || return 0
  while IFS= read -r -d '' file; do
    if [ -f "$previous/$file" ] && cmp -s "$previous/$file" "$1/files/$file"; then ln -f "$previous/$file" "$1/files/$file"; fi
  done < <(cd "$1/files" && find . -type f -print0)
}

# A back-up only gets its name when it is complete. Before an update only the database: an update does not touch the files.
back_up() { # <nacht|update|herstel|hand> [back-up that has to stay]
  local name partial keep old oldest
  name="$(date -u +%Y%m%d-%H%M%S)-$1"; partial="$BACKUPS/.bezig"
  while [ -e "$BACKUPS/$name" ]; do sleep 1; name="$(date -u +%Y%m%d-%H%M%S)-$1"; done
  install -d -m 0700 "$BACKUPS"; rm -rf "$partial"; mkdir "$partial"
  compose up --detach --wait --wait-timeout 60 db >/dev/null 2>&1 || return 1
  compose exec -T db pg_dump -U app -Fc aquatechservice >"$partial/database.dump" || return 1
  compose exec -T db pg_restore --list <"$partial/database.dump" >/dev/null || return 1
  if [ "$1" != update ]; then back_up_files "$partial" || return 1; fi
  mv "$partial" "$BACKUPS/$name" || return 1
  case "$1" in nacht) keep=14 ;; update) keep=10 ;; *) keep=5 ;; esac
  oldest="$(date -u -d '30 days ago' +%Y%m%d)"
  while read -r old; do [ "$old" = "${2:-}" ] || rm -rf "${BACKUPS:?}/$old"; done \
    < <(list_back_ups "$1" | head -n "-$keep"; list_back_ups | awk -v oldest="$oldest" 'substr($0, 1, 8) < oldest')
  log "back-up gemaakt: $name ($(du -sh "$BACKUPS/$name" | cut -f1))"
}
list_back_ups() { # [kind]: oldest first
  find "$BACKUPS" -mindepth 1 -maxdepth 1 -type d -name "[0-9]*-${1:-*}" -printf '%f\n' 2>/dev/null | sort
}

take_lock() { # <seconds to wait>
  exec 9>"$SITE_DIR/.lock"
  flock -w "$1" 9 || die "er loopt al een update of back-up"
  # With the lock in hand nothing else runs, so an open run was cut off, for example by a restart of the server.
  if run_is_open; then
    RUN_KIND="$(sed -n 's/.*"kind":"\([a-z]*\)".*/\1/p' "$STATUS_DIR/run.json")"; RUN_START="$(sed -n 's/.*"startedAt":"\([^"]*\)".*/\1/p' "$STATUS_DIR/run.json")"
    write_run failed "$(run_step)" 'afgebroken, bijvoorbeeld door een herstart van de server'; RUN_KIND=''
  fi
}

# The database goes back in one transaction: it is replaced completely or not at all. The app migrates an older one when it starts.
# Files are put back over what is there; newer ones stay.
restore() { # <back-up>
  local from="$BACKUPS/$1" back=0
  if [[ ! "$1" =~ ^[0-9]{8}-[0-9]{6}-[a-z]+$ ]] || [ ! -s "$from/database.dump" ]; then
    die "geen back-up met de naam '$1'. Aanwezig: $(list_back_ups | tr '\n' ' ')"
  fi
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] back-up $1 terugzetten, na een back-up van wat er nu staat"; return 0; fi
  take_lock 600
  back_up herstel "$1" || die "back-up van de huidige stand mislukt; er is niets teruggezet"
  if [ -d "$from/files" ]; then
    tar -C "$from/files" -cf - . | in_app 'exec tar -C storage/app -xof -' \
      || die "bestanden terugzetten mislukt; de database is niet veranderd"
  fi
  compose stop web app
  # shellcheck disable=SC2016 # runs in the container
  compose exec -T db sh -c 'set -o pipefail; { echo "SET client_min_messages = warning; BEGIN; DROP SCHEMA public CASCADE; CREATE SCHEMA public AUTHORIZATION pg_database_owner;"
    pg_restore -f - && echo "COMMIT;"; } | psql -qX -v ON_ERROR_STOP=1 -U app -d aquatechservice >/dev/null' <"$from/database.dump" || back=1
  start_site || die "de site start niet goed na het terugzetten; kijk met --status"
  [ "$back" = 0 ] || die "terugzetten van de database mislukt; de site draait weer met de database die er stond (bestanden uit de back-up zijn wel teruggezet)"
  log "back-up $1 staat terug en de site werkt"
}

# The password goes to the terminal of whoever asks, not to a log.
make_user() { # <e-mail>
  [[ "$1" =~ ^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$ && "$1" != -* ]] || die "geen geldig e-mailadres: $1"
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] gebruiker $1 maken"; return 0; fi
  compose exec -T app php artisan cms:gebruiker "$1" || die "gebruiker maken mislukt"
}

# A token of another tunnel would take part of the visitors of the sites behind it, so look at what the tunnel serves.
start_tunnel() {
  local host names='' strange _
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
  strange="$(grep -vxF -e "$host" -e "${REAL_HOSTS[0]}" -e "${REAL_HOSTS[1]}" <<<"$names" || true)"
  if [ -n "$strange" ]; then
    compose rm --stop --force tunnel >/dev/null 2>&1 || true
    rm -f "$SECRETS/tunnel_token"
    die "dit token hoort bij een tunnel met een ander adres ($(tr '\n' ' ' <<<"$strange")); tunnel gestopt en token verwijderd. Maak een eigen tunnel met alleen $host, ${REAL_HOSTS[0]} en ${REAL_HOSTS[1]}"
  fi
  if [ -z "$names" ]; then
    log "LET OP: de tunnel heeft nog geen adres of geen verbinding. Zet in Cloudflare bij de tunnel $host -> http://web:8080"; return 0
  fi
  log "tunnel actief voor $(paste -sd ' ' <<<"$names")"
}

# Keeps the images of the current and the previous version.
clean_up() {
  local tag
  while read -r tag; do
    case "$tag" in *":${1:0:12}" | *":${2:0:12}") ;; *) docker image rm "$tag" >/dev/null 2>&1 || true ;; esac
  done < <(docker image ls --format '{{.Repository}}:{{.Tag}}' | grep -E '^aquatechservice-(app|web):[0-9a-f]{12}$' || true)
}

json_text() { # <text>
  local text
  text="$(tr -d '\000-\037' <<<"$1")"; text="${text//\\/\\\\}"
  printf '"%s"' "${text//\"/\\\"}"
}
# The number people see, such as 1.0.12: the file VERSION and how many merges came after the last change of that file. So every
# merge has its own number without anybody raising it. Needs the whole history; without it the commit.
number_of() { # <commit>
  local base start range="$1"
  [ -n "$1" ] || { echo geen; return 0; }
  if [ "$(git -C "$REPO_DIR" rev-parse --is-shallow-repository)" = true ] || ! git -C "$REPO_DIR" cat-file -e "$1^{commit}" 2>/dev/null; then
    echo "${1:0:12}"; return 0
  fi
  base="$(git -C "$REPO_DIR" show "$1:VERSION" 2>/dev/null | tr -d '[:space:]' || true)"
  if [[ "$base" =~ ^[0-9]+\.[0-9]+$ ]]; then
    start="$(git -C "$REPO_DIR" log --first-parent -n 1 --format=%H "$1" -- VERSION)"; range="$start..$1"
  else base=0.0; fi # from before the file
  echo "$base.$(git -C "$REPO_DIR" rev-list --count --first-parent "$range")"
}
json_version() { # <commit>: a merged pull request has its title in the body of the merge
  local subject title
  subject="$(git -C "$REPO_DIR" log -1 --format=%s "$1" 2>/dev/null)" || { printf null; return 0; }
  title="$subject"
  if [[ "$subject" =~ ^Merge\ pull\ request\ \#[0-9]+\  ]]; then
    title="$(git -C "$REPO_DIR" log -1 --format=%b "$1" | grep -m1 . || echo "$subject")"
  fi
  printf '{"commit":"%s","number":"%s","date":"%s","title":%s}' "$1" "$(number_of "$1")" "$(git -C "$REPO_DIR" log -1 --format=%cI "$1")" "$(json_text "$title")"
}
write_json() { # <file>: replaces it in one step, so the admin never reads half a file
  local tmp
  install -d -m 0755 "$SITE_DIR/update" "$STATUS_DIR"
  tmp="$(mktemp "$STATUS_DIR/.$1.XXXXXX")"
  cat >"$tmp"; chmod 0644 "$tmp"; mv -f "$tmp" "$STATUS_DIR/$1"
}
now() { date -u +%Y-%m-%dT%H:%M:%SZ; }

write_status() { # <newest commit>
  local current changes='' commit
  current="$(cat "$SITE_DIR/versie" 2>/dev/null || true)"
  if [ -n "$current" ] && [ "$current" != "$1" ]; then
    while read -r commit; do changes+="${changes:+,}$(json_version "$commit")"; done \
      < <(git -C "$REPO_DIR" log --first-parent -n 20 --format=%H "$1" "^$current" 2>/dev/null || true)
  fi
  printf '{"current":%s,"available":%s,"changes":[%s],"failed":"%s","checkedAt":"%s"}\n' "$([ -z "$current" ] && printf null || json_version "$current")" \
    "$(json_version "$1")" "$changes" "$(cat "$SITE_DIR/mislukt" 2>/dev/null || true)" "$(now)" | write_json status.json
}

# The update that runs or ran last. It starts when there is something to do or to answer; the quarterly look alone is not one.
RUN_KIND='' RUN_START=''
write_run() { # <running|done|failed> <step> [message]
  [ -n "$RUN_KIND" ] || return 0
  printf '{"kind":"%s","state":"%s","step":"%s","startedAt":"%s","changedAt":"%s","message":%s}\n' "$RUN_KIND" "$1" "$2" "$RUN_START" "$(now)" \
    "$(json_text "${3:-}")" | write_json run.json
}
start_run() { RUN_KIND="$1"; RUN_START="$(now)"; write_run running "$2"; } # <check|update> <step>
run_is_open() { grep -qs '"state":"running"' "$STATUS_DIR/run.json"; }
# Also from a subshell; the file knows whether the run already has an end.
die() { log "FOUT: $*" >&2; write_run failed "$(run_step)" "$*"; exit 1; }
run_step() { sed -n 's/.*"step":"\([a-z]*\)".*/\1/p' "$STATUS_DIR/run.json" 2>/dev/null || true; }
at_exit() { if [ -n "$RUN_KIND" ] && run_is_open; then write_run failed "$(run_step)" 'onverwacht gestopt; kijk op apps01 met journalctl -u aquatechservice-site-request'; fi; }

fetch_newest() { # <branch>: prints the commit; with the whole history, for the version number and the list of changes
  local depth=()
  if [ "$(git -C "$REPO_DIR" rev-parse --is-shallow-repository)" = true ]; then depth=(--unshallow); fi
  git -C "$REPO_DIR" fetch --quiet ${depth[@]+"${depth[@]}"} origin "$1" || die "GitHub is niet bereikbaar"
  git -C "$REPO_DIR" rev-parse FETCH_HEAD
}

check_version() { # [requested]: with the lock already in hand
  local new current
  [ -f "$ENV_FILE" ] || die "de site is hier nog niet ingericht"
  if [ "${1:-}" != requested ]; then
    exec 9>"$SITE_DIR/.lock"
    flock -n 9 || { log "er loopt nu een update; kijk zo nog eens"; return 0; }
  fi
  new="$(fetch_newest "$(env_get BRANCH "$ENV_FILE")")"
  current="$(cat "$SITE_DIR/versie" 2>/dev/null || true)"
  write_status "$new"
  if [ "$new" = "$current" ]; then log "geen update: $(number_of "$new") is de nieuwste versie"; return 0; fi
  log "update beschikbaar: $(number_of "$new") ($(git -C "$REPO_DIR" log -1 --format=%s "$new")); nu draait $(number_of "$current")"
  if [ "$new" = "$(cat "$SITE_DIR/mislukt" 2>/dev/null || true)" ]; then log "LET OP: deze versie werkte eerder niet en wordt niet vanzelf geïnstalleerd"; fi
}

show_status() {
  local current
  [ -f "$ENV_FILE" ] || die "de site is hier nog niet ingericht"
  current="$(cat "$SITE_DIR/versie" 2>/dev/null || true)"
  log "versie: $(number_of "$current") (commit ${current:0:12}, branch $(env_get BRANCH "$ENV_FILE"))"
  if [ -s "$SITE_DIR/mislukt" ]; then log "LET OP: versie $(number_of "$(cat "$SITE_DIR/mislukt")") werkte niet en wordt overgeslagen"; fi
  log "laatste back-up: $(list_back_ups nacht | tail -n 1 | grep . || echo 'nog geen van de nacht') ($(list_back_ups | wc -l) bewaard in $BACKUPS)"
  compose ps --all --format 'table {{.Service}}\t{{.Status}}'
  if site_works; then log "de site antwoordt"; else die "de site antwoordt niet goed"; fi
}

main() {
  trap at_exit EXIT
  local force=0 action=update value='' branch current new number built=0
  while [ $# -gt 0 ]; do
    case "$1" in
      --dry-run) DRY_RUN=1 ;;
      --force) force=1 ;;
      --check | --status | --backup | --backup-nightly | --requested) action="${1#--}" ;;
      --restore | --user) action="${1#--}"; value="${2:-}"; [ -n "$value" ] || die "$1 heeft een waarde nodig"; shift ;;
      *) die "onbekende optie: $1" ;;
    esac
    shift
  done
  require_root; require_cmd git flock docker
  if [ "$action" = status ]; then show_status; return; fi
  if [ "$action" = check ]; then check_version; return; fi
  if [ "$action" = requested ]; then
    [ -s "$SITE_DIR/versie" ] || die "de site is hier nog niet ingericht"
    if [ "$DRY_RUN" = 1 ]; then log "[dry-run] verzoek uit het beheer uitvoeren: $(ls "$REQUESTS" 2>/dev/null | tr '\n' ' ')"; return; fi
    take_lock 3000
    # First the run, then the request away: in between the admin always sees one of the two. It is the app that writes here, so
    # it can be anything with that name, also a folder.
    if [ -e "$REQUESTS/update" ] || [ -L "$REQUESTS/update" ]; then
      start_run update check; rm -rf "${REQUESTS:?}/update" "${REQUESTS:?}/check"
      rm -f "$SITE_DIR/mislukt"
    else
      start_run check check; rm -rf "${REQUESTS:?}/check"
      check_version requested; write_run "done" check
      return
    fi
  elif [ "$action" != update ]; then
    [ -s "$SITE_DIR/versie" ] || die "de site is hier nog niet ingericht"
    case "$action" in
      restore) restore "$value" ;;
      user) make_user "$value" ;;
      backup | backup-nightly)
        if [ "$DRY_RUN" = 1 ]; then log "[dry-run] back-up maken in $BACKUPS"; return; fi
        take_lock 3000
        back_up "$([ "$action" = backup ] && echo hand || echo nacht)" || die "back-up mislukt" ;;
    esac
    return
  fi

  if [ "$DRY_RUN" = 0 ] && [ "$action" != requested ]; then
    install -d -m 0755 "$SITE_DIR"
    take_lock "${LOCK_WAIT:-3000}"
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
  number="$(number_of "$new")"

  if [ "$force" = 0 ] && [ "$new" = "$current" ]; then
    start_site >/dev/null 2>&1 || die "de site antwoordt niet goed; kijk met --status"
    start_tunnel; log "al bij: $number"; write_run "done" check 'dit was al de nieuwste versie'; return
  fi
  if [ "$force" = 0 ] && [ "$new" = "$(cat "$SITE_DIR/mislukt" 2>/dev/null || true)" ]; then
    log "versie $number werkte eerder niet; wacht op een nieuwere (of --force)"; return
  fi

  [ -n "$RUN_KIND" ] || start_run update check
  require_room
  write_run running backup
  if [ -n "$current" ]; then back_up update || die "back-up vóór de update mislukt; er is niets bijgewerkt"; fi
  log "versie $number bouwen"
  write_run running build
  use_version "$new"
  if build_images && built=1 && write_run running start && start_site; then
    printf '%s\n' "$new" >"$SITE_DIR/versie"; rm -f "$SITE_DIR/mislukt"; write_status "$new"
    log "versie $number draait"
    clean_up "$new" "${current:-$new}"
    start_tunnel
    write_run "done" start
    return
  fi
  compose logs --tail 30 app ssr web 2>&1 | cut -c1-300 || true
  # Skipped from now on. Not after a failed build: that can be a download that works the next time.
  if [ "$built" = 1 ]; then printf '%s\n' "$new" >"$SITE_DIR/mislukt"; write_status "$new"; fi
  if [ -n "$current" ] && [ "$current" != "$new" ]; then
    use_version "$current"
    start_site || die "versie $number werkt niet en de vorige start ook niet"
    die "versie $number werkt niet; de vorige ($(number_of "$current")) draait weer"
  fi
  die "versie $number start niet goed; zie de regels hierboven"
}
main "$@"
