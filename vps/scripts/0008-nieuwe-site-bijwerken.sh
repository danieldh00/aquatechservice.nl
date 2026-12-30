#!/usr/bin/env bash
# VPS task 0008: install or update the new site (ops/) on the Docker server this runs on; 0007 starts it on apps01.
# Makes the secrets, builds the images from the followed branch, starts the new containers next to the running ones and checks the
# pages there. Only then the visitors go to the new version and the old containers stop; when it does not work they never saw it.
# A timer repeats this every 15 minutes. The real site then only installs something at night (see Window); by hand it always can.
# Usage:      sudo ./0008-nieuwe-site-bijwerken.sh [--dry-run] [--force] [--check] [--status]
#                                                    [--backup] [--restore <back-up>] [--user <e-mail>] [--empty]
#               --force   build again, also when there is no new commit or when this commit failed before
#               --check   only look whether there is a new version; installs nothing
#               --status  show the version, the containers and the tunnel; changes nothing
#               --backup  back up the database and the uploaded files now (--backup-nightly: the same, for the timer)
#               --restore put a back-up back (a name from <SITE_DIR>/back-ups), after a back-up of what is there now
#               --requested do what the admin of the site asked for; started by aquatechservice-site-request.path
#               --user    make a user for the admin, or a new password; the password is shown once and stored nowhere
#               --empty   only the test site: remove the requests, photos, users, secrets, sessions and back-ups, and make a new app_key
#               --send-back-ups <command>: what the key of the Proxmox host may do over ssh (0007, kopie-instellen): read the back-ups with
#                         rsync, and say that it has them. Nothing else.
# Neighbours: the Hub runs on the same server. The site is a compose project of its own; images are built in a builder with a
#             limit on memory and CPU, and only with enough memory and disk to spare. Nothing global is pruned.
# Settings:   SITE_DIR (/opt/aquatechservice-site). In <SITE_DIR>/.env: APP_URL.
#             The branch follows from that address: the real site gets `main` (what was released), any other address `develop`.
#             <SITE_DIR>/secrets/tunnel_token: token of the Cloudflare tunnel; without it the site runs but is not public.
# Admin:      <SITE_DIR>/update/status/ is mounted read-only in the app: status.json (running version, newest version and the changes
#             in between) and run.json (the last update: step and result). <SITE_DIR>/update/request/ is the only place where the app
#             can write: a file `check` or `update` there starts --requested. Only its name counts, so the app has no rights on
#             Docker or on this machine and cannot choose what gets installed.
# Window:     the setting update_window in the database, from the screen Versie en updates: `altijd`, or two hours in Dutch time such
#             as 02-05. Without it 02-05 for the real site and always for another address. Only the start has to be in the window.
# Releases:   every start of a version is a release, <commit>-<time>, in .env and as a label on its containers. While the next one
#             starts, .env.vorige holds the settings of the release that serves the visitors; a run that was cut off is undone with it.
# Back-ups:   <SITE_DIR>/back-ups/<time>-<kind>/ with database.dump (pg_dump, custom format) and, except before an update,
#             files/: storage/app of the site, so the images of the admin and the photos of visitors (personal data).
#             A file that did not change is a hard link to the previous back-up. Kept: 14 nightly, 10 before an update, 5 others,
#             and nothing older than 30 days. A back-up that would leave less than 10% of the disk free is not made.
#             <SITE_DIR>/update/status/backup.json tells the app when the last good one was. Passwords in the settings are encrypted with secrets/app_key: without that file they are lost.
#             They are on the same disk as the site. The Proxmox host fetches the ones of the real site every night (0007).
# Security:   the first round of a week in the window builds the version that runs again, with the updates of Alpine, nginx and PHP
#             extensions of that week (WEEK in .env). A container that hangs is started again by the next round.
# Logs:       those of a container go to <SITE_DIR>/logs before it is removed: 14 days, at most 60 files, only for root (addresses of visitors).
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
PREVIOUS="$SITE_DIR/.env.vorige"
BACKUPS="$SITE_DIR/back-ups"
LOGS="$SITE_DIR/logs"
RESTORING="$SITE_DIR/.herstel"
STATUS_DIR="$SITE_DIR/update/status"
REQUESTS="$SITE_DIR/update/request"
APP_UID=82
SERVICES=(db app ssr web)
BUILDER=aquatechservice
BUILDKIT_IMAGE="moby/buildkit:v0.35.2@sha256:806a47f64ca083ba5729962932a9a5221cce2caf09948e20e671161835091f0c"
BUILD_MEMORY_MB=1024
# Besides the host of APP_URL, the tunnel may only serve these.
REAL_HOSTS=(aquatechservice.nl www.aquatechservice.nl)
# The only address where --empty works.
TEST_HOST="${TEST_HOST:-aquatechservice.den-hollander.com}"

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

is_real_site() {
  local host
  host="$(env_get APP_URL "$ENV_FILE")"; host="${host:-${APP_URL:-}}"; host="${host#*://}"
  case "${host%%/*}" in "${REAL_HOSTS[0]}" | "${REAL_HOSTS[1]}") return 0 ;; *) return 1 ;; esac
}
# Not a setting on purpose: the real site can never follow work that nobody approved.
followed_branch() { if is_real_site; then echo main; else echo develop; fi; }

# May the timer install something now? What the app saved only counts when it looks like a window.
update_window() {
  local window
  window="$(compose exec -T db psql -U app -d aquatechservice -Atc "select value from settings where name = 'update_window'" </dev/null 2>/dev/null || true)"
  if [[ "$window" =~ ^(altijd|([01][0-9]|2[0-3])-([01][0-9]|2[0-3]))$ ]]; then echo "$window"; return 0; fi
  if is_real_site; then echo 02-05; else echo altijd; fi
}
in_window() { # <window>
  local now from until
  if [ "$1" = altijd ]; then return 0; fi
  # The rule for Dutch time itself, because without the time zone files a name silently means UTC.
  now=$((10#$(TZ='CET-1CEST,M3.5.0,M10.5.0/3' date +%H))); from=$((10#${1%-*})); until=$((10#${1#*-}))
  if [ "$from" -lt "$until" ]; then [ "$now" -ge "$from" ] && [ "$now" -lt "$until" ]
  else [ "$now" -ge "$from" ] || [ "$now" -lt "$until" ]; fi
}

# A build in a container with limits: when it needs more, only the build fails. It stops afterwards; its cache stays.
build_images() {
  local result=0 _
  docker buildx inspect "$BUILDER" >/dev/null 2>&1 || docker buildx create --name "$BUILDER" --driver docker-container \
    --driver-opt "image=$BUILDKIT_IMAGE,memory=${BUILD_MEMORY_MB}m,memory-swap=$((BUILD_MEMORY_MB * 2))m,cpu-period=100000,cpu-quota=100000,cpu-shares=128,default-load=true" >/dev/null || return 1
  # A download can fail; what was built already comes from the cache the next time.
  for _ in 1 2 3; do
    result=0; compose build --builder "$BUILDER" || result=$?
    if [ "$result" = 0 ]; then break; fi
    sleep "${BUILD_PAUSE:-20}"
  done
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
# Not between two and three: that hour does not exist in the night the clock goes forward.
OnCalendar=*-*-* 01:40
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

# From here on until end_release or undo_release, .env describes a release that has no visitors yet.
begin_release() { # <commit>
  local release
  release="${1:0:12}-$(date +%s)"
  # Two releases with one name could not be told apart.
  while [ "$release" = "$(env_get RELEASE "$ENV_FILE")" ]; do sleep 1; release="${1:0:12}-$(date +%s)"; done
  if [ -s "$SITE_DIR/versie" ]; then cp -p "$ENV_FILE" "$PREVIOUS"; fi
  set_kv "$ENV_FILE" RELEASE "$release"
}
use_version() { # <commit>
  begin_release "$1"
  git -C "$REPO_DIR" checkout --quiet --force --detach "$1"
  set_kv "$ENV_FILE" WEEK "$(this_week)"
  # A name of its own per release, so that building a version again leaves the images of the running containers alone.
  set_kv "$ENV_FILE" APP_IMAGE "aquatechservice-app:$(env_get RELEASE "$ENV_FILE")"
  set_kv "$ENV_FILE" WEB_IMAGE "aquatechservice-web:$(env_get RELEASE "$ENV_FILE")"
}
# The layers with packages are only built again when this changes (ARG WEEK in ops/docker/*/Dockerfile).
this_week() { date -u +%G-%V; }
# One try a day, so that a build that fails does not repeat every quarter of an hour.
refresh_is_due() { [ "$(env_get WEEK "$ENV_FILE")" != "$(this_week)" ] && [ "$(cat "$SITE_DIR/ververst" 2>/dev/null || true)" != "$(date -u +%F)" ]; }
end_release() { rm -f "$PREVIOUS"; remove_others; }
undo_release() {
  local release
  mv -f "$PREVIOUS" "$ENV_FILE"
  release="$(env_get RELEASE "$ENV_FILE")"
  git -C "$REPO_DIR" checkout --quiet --force --detach "${release%%-*}" 2>/dev/null || git -C "$REPO_DIR" checkout --quiet --force --detach "$(cat "$SITE_DIR/versie")"
  remove_others
}

# The containers of app, ssr and web that are not of the release in .env. First web, so that nothing new comes in for the others;
# every container finishes its running requests. Without a web container of the release in .env they are all there is: they stay.
remove_others() {
  local release service id own='' others=()
  release="$(env_get RELEASE "$ENV_FILE")"
  for service in web app ssr; do
    for id in $(compose ps --all --quiet "$service"); do
      if [ "$(docker inspect --format '{{index .Config.Labels "nl.aquatechservice.release"}}' "$id")" = "${release:-local}" ]; then
        [ "$service" != web ] || own="$id"
      else others+=("$id"); fi
    done
  done
  if [ -z "$own" ]; then return 0; fi
  for id in ${others[@]+"${others[@]}"}; do
    docker stop "$id" >/dev/null || continue
    save_log "$id"; docker rm "$id" >/dev/null || true
  done
}

# Removing a container removes its log. Never a reason to stop an update.
save_log() { # <container>
  local file
  file="$LOGS/$(date -u +%Y%m%d-%H%M%S)-${1:0:12}.log.gz"
  install -d -m 0700 "$LOGS"
  { docker inspect --format '{{.Name}} {{.Config.Image}}' "$1"; docker logs --timestamps "$1" 2>&1 | tail -c 20000000; } | gzip >"$file" || rm -f "$file"
  find "$LOGS" -type f -mtime +14 -delete || true
  while read -r file; do rm -f "$LOGS/$file"; done < <(find "$LOGS" -type f -printf '%f\n' | sort | head -n -60)
}

wait_healthy() { # <seconds> <container>
  local end=$((SECONDS + ${WAIT_LIMIT:-$1}))
  until [ "$(docker inspect --format '{{.State.Health.Status}}' "$2" 2>/dev/null)" = healthy ]; do
    [ "$SECONDS" -lt "$end" ] || return 1
    sleep 1
  done
}

# Starts one more container of a service, with the settings of now, and waits until it works. The ones that run stay as they are.
add_container() { # <service> <seconds>
  local before id
  before="$(compose ps --all --quiet "$1")"
  compose up --detach --no-deps --no-recreate --scale "$1=$(($(grep -c . <<<"$before" || true) + 1))" "$1" || return 1
  id="$(compose ps --all --quiet "$1" | grep -vxF -e "${before:-none}" | head -n 1)"
  [ -n "$id" ] && wait_healthy "$2" "$id"
}

# The release in .env next to the one that runs. The tunnel looks for the name `web`, so visitors only come once the last container
# starts; before that a web container without that name shows whether the pages work. Only a change in the settings of the
# database restarts the database; the pages in the cache do not need it.
start_release() {
  local trial result=0
  compose up --detach --wait --wait-timeout 60 db && add_container app 180 && add_container ssr 60 || return 1
  trial="$(compose run --detach --no-deps web)" || return 1
  if wait_healthy 60 "$trial" && page_works "$trial"; then fill_cache "$trial"; else result=1; docker logs --tail 10 "$trial" 2>&1 | cut -c1-300; fi
  docker rm --force "$trial" >/dev/null || true
  [ "$result" = 0 ] && add_container web 60
}

# Asks for every page of the sitemap, so that visitors get them from the cache. Never a reason to stop an update.
fill_cache() { # <web container>
  local host
  host="$(env_get APP_URL "$ENV_FILE")"; host="${host#*://}"
  # shellcheck disable=SC2016 # runs in the container
  timeout 180 docker exec "$1" sh -c 'get() { wget -qO - --header "Host: $1" --header "X-Forwarded-Proto: https" "http://127.0.0.1:8080$2"; }
    get "$1" /sitemap.xml | sed -n "s#.*<loc>[a-z]*://[^/<]*\([^<]*\)</loc>.*#\1#p" | sed "s/&amp;/\&/g" | while read -r path; do get "$1" "${path:-/}" >/dev/null; done' sh "${host%%/*}" >/dev/null 2>&1 \
    || log "niet alle pagina's staan klaar in de cache; ze worden gemaakt bij het eerste bezoek"
}

# Through nginx, PHP, the database and the Vue server. The address with ?check does not come from the page cache. The test address must
# tell search engines to stay away, and the real one never may.
site_works() {
  local id
  id="$(compose ps --quiet web | head -n 1)"
  [ -n "$id" ] && page_works "$id"
}
page_works() { # <web container>
  local host path page noindex
  host="$(env_get APP_URL "$ENV_FILE")"; host="${host#*://}"
  for path in / '/contact?check' '/offerte-aanvragen?check'; do
    # The two streams become one in the container; Docker would pass them on in any order.
    # shellcheck disable=SC2016 # runs in the container
    page="$(docker exec "$1" sh -c 'exec wget -qSO - --header "$1" "$2" 2>&1' sh "Host: ${host%%/*}" "http://127.0.0.1:8080$path")" \
      && [[ "$(head -n 1 <<<"$page")" == *' 200'* ]] && grep -qF 'data-server-rendered="true"' <<<"$page" \
      || { log "$path antwoordt niet goed"; return 1; }
    noindex=0
    if grep -qiE '^ *X-Robots-Tag:.*noindex|<meta name="robots" content="[^"]*noindex' <<<"$page"; then noindex=1; fi
    if is_real_site; then [ "$noindex" = 0 ] || { log "$path is afgeschermd voor zoekmachines, en dat mag op het echte adres niet"; return 1; }
    else [ "$noindex" = 1 ] || { log "$path is niet afgeschermd voor zoekmachines"; return 1; }; fi
  done
}

# What should run already, or the first install.
start_site() { remove_others; compose up --detach --wait --wait-timeout 180 "${SERVICES[@]}" && site_works; }
# Docker only starts a container again when it stops, not when it hangs.
keep_site() { start_site || { restart_hanging && site_works; }; }
restart_hanging() {
  local service id found=1
  for service in ssr app web; do
    for id in $(compose ps --quiet "$service"); do
      [ "$(docker inspect --format '{{.State.Health.Status}}' "$id")" = unhealthy ] || continue
      docker restart --time 10 "$id" >/dev/null && wait_healthy 90 "$id" || return 1
      found=0
    done
  done
  return "$found"
}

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

# The disk is shared: when it is full, the databases of the neighbours stop too. For a moment all files are there twice.
room_for_back_up() { # <kind>
  local need total free
  need="$(compose exec -T db psql -U app -d aquatechservice -Atc "select pg_database_size('aquatechservice') / 1048576 + 1" </dev/null 2>/dev/null)" || return 1
  if [ "$1" != update ]; then need="$need + $(in_app 'du -sm storage/app | cut -f1' </dev/null)" || return 1; fi
  [[ "$need" =~ ^[0-9]+(\ \+\ [0-9]+)?$ ]] || return 1
  read -r total free < <(df --output=size,avail -BM "$BACKUPS" | tail -n 1 | tr -d M)
  if [ $((free - (need))) -lt $((total / 10)) ]; then
    log "te weinig schijfruimte voor een back-up: $free MB vrij, nodig is $((need)) MB en daarna moet 10% ($((total / 10)) MB) over zijn"; return 1
  fi
}

# A back-up only gets its name when it is complete, and what is not complete goes away at once. Before an update only the database:
# an update does not touch the files.
LAST_BACK_UP='' PARTIAL=''
back_up() { # <nacht|update|herstel|hand> [back-up that has to stay]
  local result=0
  install -d -m 0700 "$BACKUPS"
  PARTIAL="$BACKUPS/.bezig"; rm -rf "$PARTIAL"
  make_back_up "$1" || result=1
  rm -rf "$PARTIAL"; PARTIAL=''
  # The one before an update waits until there is something to install, or builds that fail push the good ones out.
  if [ "$result" = 0 ] && [ "$1" != update ]; then drop_old_back_ups "$1" "${2:-}"; fi
  return "$result"
}
make_back_up() { # <kind>
  local name
  name="$(date -u +%Y%m%d-%H%M%S)-$1"
  while [ -e "$BACKUPS/$name" ]; do sleep 1; name="$(date -u +%Y%m%d-%H%M%S)-$1"; done
  compose up --detach --wait --wait-timeout 60 db >/dev/null 2>&1 || return 1
  room_for_back_up "$1" || return 1
  mkdir "$PARTIAL" || return 1
  compose exec -T db pg_dump -U app -Fc aquatechservice >"$PARTIAL/database.dump" || return 1
  compose exec -T db pg_restore --list <"$PARTIAL/database.dump" >/dev/null || return 1
  if [ "$1" != update ]; then back_up_files "$PARTIAL" || return 1; fi
  mv "$PARTIAL" "$BACKUPS/$name" || return 1
  LAST_BACK_UP="$name"
  log "back-up gemaakt: $name ($(du -sh "$BACKUPS/$name" | cut -f1))"
}
drop_old_back_ups() { # <kind> [back-up that has to stay]
  local keep old oldest
  case "$1" in nacht) keep=14 ;; update) keep=10 ;; *) keep=5 ;; esac
  oldest="$(date -u -d '30 days ago' +%Y%m%d)"
  while read -r old; do [ "$old" = "${2:-}" ] || rm -rf "${BACKUPS:?}/$old"; done \
    < <(list_back_ups "$1" | head -n "-$keep"; list_back_ups | awk -v oldest="$oldest" 'substr($0, 1, 8) < oldest')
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
  if [ -f "$PREVIOUS" ]; then log "de vorige update is afgebroken; die wordt eerst ongedaan gemaakt"; undo_release; fi
}

# A new major version of PostgreSQL cannot read the files of the old one: the database would not start.
require_same_postgres() { # <commit>
  local have want
  # shellcheck disable=SC2016 # runs in the container
  have="$(compose exec -T db sh -c 'cat "$PGDATA/PG_VERSION"' </dev/null 2>/dev/null || true)"
  want="$(git -C "$REPO_DIR" show "$1:ops/compose.yaml" 2>/dev/null | sed -n 's#.*/postgres:\([0-9]*\).*#\1#p' || true)"
  if [ -n "$have" ] && [ -n "$want" ] && [ "$have" != "$want" ]; then
    die "deze versie wil PostgreSQL $want en de database is van $have; dat gaat niet vanzelf. Er is niets bijgewerkt"
  fi
}

# The database goes back in one transaction: it is replaced completely or not at all. The app migrates an older one when it starts,
# so a new release of the same version follows; when this is cut off in between, the next round does that (finish_restore). The site stays up. Files are put back over what is there; newer ones stay.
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
  : >"$RESTORING"
  # shellcheck disable=SC2016 # runs in the container
  compose exec -T db sh -c 'set -o pipefail; { echo "SET client_min_messages = warning; SET lock_timeout = 20000; BEGIN; DROP SCHEMA public CASCADE; CREATE SCHEMA public AUTHORIZATION pg_database_owner;"
    pg_restore -f - && echo "COMMIT;"; } | psql -qX -v ON_ERROR_STOP=1 -U app -d aquatechservice >/dev/null' <"$from/database.dump" || back=1
  [ "$back" = 0 ] || rm -f "$RESTORING"
  [ "$back" = 0 ] || die "terugzetten van de database mislukt; de site draait door met de database die er stond (bestanden uit de back-up zijn wel teruggezet)"
  begin_release "$(cat "$SITE_DIR/versie")"
  if ! start_release; then undo_release; rm -f "$RESTORING"; die "de database staat terug, maar de site start er niet goed mee; kijk met --status"; fi
  end_release; rm -f "$RESTORING"
  log "back-up $1 staat terug en de site werkt"
  log "LET OP: aanvragen en andere gegevens die na deze back-up zijn verwijderd, staan er weer. Verwijder ze opnieuw, zeker als iemand daarom heeft gevraagd"
}
finish_restore() {
  [ -e "$RESTORING" ] || return 0
  log "het terugzetten van een back-up is afgebroken; de site start opnieuw met de database die er nu staat"
  rm -f "$RESTORING"; begin_release "$(cat "$SITE_DIR/versie")"
  if start_release; then end_release; else undo_release; log "LET OP: dat lukt niet; zet zelf een back-up terug"; fi
}

# For a machine that keeps copies elsewhere. The ssh server starts this with the command that the other side asked for; rsync itself
# refuses to write. The host says `klaar` after checking what it got, with the sha256 of its copy of app_key: without the right key the
# back-ups are not complete, so then it does not count.
send_back_ups() { # <command>
  local config="$SITE_DIR/rsyncd.conf"
  case "$1" in
    "klaar $(sha256sum <"$SECRETS/app_key" | cut -d' ' -f1)") write_back_up_status offsiteAt ;;
    'klaar '*) echo 'de sleutel van de site is veranderd sinds kopie-instellen' >&2; exit 1 ;;
    'rsync --server --daemon .')
      require_cmd rsync
      printf '%s\n' 'use chroot = no' 'uid = 0' 'gid = 0' '[back-ups]' "path = $BACKUPS" 'read only = yes' 'list = no' 'exclude = .*' | write_file "$config"
      exec rsync --server --daemon --config="$config" . ;;
    *) echo 'deze sleutel kan alleen back-ups ophalen' >&2; exit 1 ;;
  esac
}
write_file() { # <file>: only for root, replaced in one step
  local tmp
  tmp="$(mktemp "$1.XXXXXX")"; cat >"$tmp"; mv -f "$tmp" "$1"
}

# The test site started as a copy of the real one. This takes away what belongs to customers and what gives access; the content of the
# pages stays. The back-ups go too, because they hold the same.
empty_site() {
  # Only what is surely the test site: an address that is missing or written in another way counts as the real one.
  if is_real_site || [ "$(env_get APP_URL "$ENV_FILE")" != "https://$TEST_HOST" ]; then die "dit is de echte site, of het adres is niet zeker; leegmaken kan alleen op https://$TEST_HOST"; fi
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] aanvragen, foto's, gebruikers, geheimen, sessies en back-ups verwijderen en een nieuwe sleutel maken"; return 0; fi
  take_lock 600
  compose exec -T db psql -qX -v ON_ERROR_STOP=1 -U app -d aquatechservice >/dev/null <<'SQL' || die "leegmaken van de database mislukt; er is niets verwijderd"
SET lock_timeout = 20000;
BEGIN;
DELETE FROM contact_requests;
DELETE FROM deleted_old_contact_requests;
DELETE FROM users;
DELETE FROM settings WHERE name NOT IN ('update_window', 'contact_subject', 'contact_send_copy', 'contact_copy_subject', 'contact_copy_text');
COMMIT;
SQL
  # The cache can hold a sign-in at Microsoft that was not finished.
  in_app 'for folder in storage/app/private storage/framework/sessions storage/framework/cache; do [ ! -d "$folder" ] || find "$folder" -type f -delete || exit 1; done' </dev/null \
    || die "de database is leeg, maar de bestanden verwijderen is mislukt; probeer het opnieuw"
  rm -f "$SECRETS/app_key"; make_secret app_key base64: 32
  begin_release "$(cat "$SITE_DIR/versie")"
  if ! start_release; then undo_release; die "alles is leeg, maar de site start er niet goed mee; probeer het opnieuw"; fi
  end_release
  rm -f "$SECRETS"/app_key.*
  rm -rf "$BACKUPS" "$LOGS"
  log "de testsite is leeg: geen aanvragen, foto's, gebruikers, geheimen en back-ups meer, en een eigen sleutel"
  log "maak nu een gebruiker (aquatechservice-site gebruiker <e-mail>) en vul Microsoft 365 en de ontvangers opnieuw in"
}

# The password goes to the terminal of whoever asks, not to a log.
make_user() { # <e-mail>
  [[ "$1" =~ ^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$ && "$1" != -* ]] || die "geen geldig e-mailadres: $1"
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] gebruiker $1 maken"; return 0; fi
  compose exec -T app php artisan cms:gebruiker "$1" || die "gebruiker maken mislukt"
}

# Cloudflare lets a tunnel run twice, so the new container connects before the old one says goodbye.
tunnel_changed() {
  local id
  id="$(compose ps --quiet tunnel | head -n 1)"
  [ -n "$id" ] && [ "$(compose config --hash tunnel | cut -d' ' -f2)" != "$(docker inspect --format '{{index .Config.Labels "com.docker.compose.config-hash"}}' "$id")" ]
}
renew_tunnel() {
  local before id keep=new
  before="$(compose ps --all --quiet tunnel)"
  add_container tunnel 90 || keep=old
  for id in $(compose ps --all --quiet tunnel); do
    if grep -qxF "$id" <<<"$before"; then [ "$keep" = new ] || continue; else [ "$keep" = old ] || continue; fi
    docker stop "$id" >/dev/null && docker rm "$id" >/dev/null || true
  done
  [ "$keep" = new ] || log "LET OP: de nieuwe tunnel-container maakt geen verbinding; de vorige blijft draaien"
}

# A token of another tunnel would take part of the visitors of the sites behind it, so look at what the tunnel serves. Only a token that
# never showed the right names is refused: one that did stays, whatever somebody adds to that tunnel later.
start_tunnel() {
  local host names='' strange token known=1 _
  if [ ! -s "$SECRETS/tunnel_token" ]; then log "LET OP: nog geen tunnel-token, de site is niet van buiten bereikbaar"; return 0; fi
  host="$(env_get APP_URL "$ENV_FILE")"; host="${host#*://}"
  # A new token is a new file behind the same mount: only a new container reads it.
  token="$(sha256sum <"$SECRETS/tunnel_token")"
  if [ "$token" != "$(cat "$SITE_DIR/tunnel" 2>/dev/null || true)" ]; then
    known=0; compose up --detach --force-recreate --no-deps tunnel
  elif tunnel_changed; then renew_tunnel
  else
    compose up --detach --no-deps tunnel
  fi
  for _ in $(seq 1 "${TUNNEL_TRIES:-20}"); do
    names="$(compose logs --no-log-prefix tunnel 2>&1 | grep 'Updated to new configuration' | tail -n1 | grep -oE 'hostname\\*":\\*"[^"\\]+' | sed 's/.*"//' | sort -u || true)"
    [ -z "$names" ] || break
    sleep 2
  done
  strange="$(grep -vxF -e "$host" -e "${REAL_HOSTS[0]}" -e "${REAL_HOSTS[1]}" <<<"$names" || true)"
  if [ -n "$strange" ] && [ "$known" = 1 ]; then
    log "LET OP: de tunnel heeft ook een ander adres: $(tr '\n' ' ' <<<"$strange"). De tunnel blijft draaien; haal dat adres weg in Cloudflare als het hier niet hoort"
  elif [ -n "$strange" ]; then
    compose rm --stop --force tunnel >/dev/null 2>&1 || true
    rm -f "$SECRETS/tunnel_token"
    die "dit token hoort bij een tunnel met een ander adres ($(tr '\n' ' ' <<<"$strange")); tunnel gestopt en token verwijderd. Maak een eigen tunnel met alleen $host, ${REAL_HOSTS[0]} en ${REAL_HOSTS[1]}"
  fi
  if [ -z "$names" ]; then
    log "LET OP: de tunnel heeft nog geen adres of geen verbinding. Zet in Cloudflare bij de tunnel $host -> http://web:8080"; return 0
  fi
  printf '%s\n' "$token" >"$SITE_DIR/tunnel"
  log "tunnel actief voor $(paste -sd ' ' <<<"$names")"
}

# Keeps the images of the current and the previous release.
clean_up() { # <release> [previous release]
  local tag
  while read -r tag; do
    case "$tag" in *":$1" | *":${2:-$1}") ;; *) docker image rm "$tag" >/dev/null 2>&1 || true ;; esac
  done < <(docker image ls --format '{{.Repository}}:{{.Tag}}' | grep -E '^aquatechservice-(app|web):[0-9a-f]{12}(-[0-9]+)?$' || true)
}

json_text() { # <text>
  local text
  text="$(tr -d '\000-\037' <<<"$1")"; text="${text//\\/\\\\}"
  printf '"%s"' "${text//\"/\\\"}"
}
# The number people see, such as 1.0.12: the file VERSION and how many merges came after the last change of that file. So every
# merge to main (a release) has its own number without anybody raising it. Needs the whole history; without it the commit.
# The test site shows for what is not released yet the next number and how many merges to develop it has: 1.0.13-test.2.
number_of() { # <commit>
  local base start range="$1" main=refs/remotes/origin/main release
  [ -n "$1" ] || { echo geen; return 0; }
  if [ "$(git -C "$REPO_DIR" rev-parse --is-shallow-repository)" = true ] || ! git -C "$REPO_DIR" cat-file -e "$1^{commit}" 2>/dev/null; then
    echo "${1:0:12}"; return 0
  fi
  base="$(git -C "$REPO_DIR" show "$1:VERSION" 2>/dev/null | tr -d '[:space:]' || true)"
  if ! is_real_site && git -C "$REPO_DIR" cat-file -e "$main^{commit}" 2>/dev/null \
    && ! git -C "$REPO_DIR" rev-list --first-parent "$main" | grep -xF "$1" >/dev/null; then
    # Released: the number of the first release that has it.
    while read -r release; do
      if git -C "$REPO_DIR" merge-base --is-ancestor "$1" "$release"; then number_of "$release"; return 0; fi
    done < <(git -C "$REPO_DIR" rev-list --first-parent --reverse "$1..$main")
    release="$(number_of "$(git -C "$REPO_DIR" rev-parse "$main")")"
    if [[ "$base" =~ ^[0-9]+\.[0-9]+$ ]] && [ "$base" != "${release%.*}" ]; then release="$base.0"
    else release="${release%.*}.$((${release##*.} + 1))"; fi
    echo "$release-test.$(git -C "$REPO_DIR" rev-list --count --first-parent "$main..$1")"; return 0
  fi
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

# For the monitoring in the app: the time of the last good nightly back-up, of a failure after it, and of the last copy elsewhere.
write_back_up_status() { # <nightlyAt|failedAt|offsiteAt>
  local name value line=''
  for name in nightlyAt failedAt offsiteAt; do
    value="$(sed -n "s/.*\"$name\":\"\([^\"]*\)\".*/\1/p" "$STATUS_DIR/backup.json" 2>/dev/null || true)"
    if [ "$name" = "$1" ]; then value="$(now)"; elif [ "$name" = failedAt ] && [ "$1" = nightlyAt ]; then value=''; fi
    # From before this file there can be back-ups already.
    if [ "$name" = nightlyAt ] && [ -z "$value" ]; then
      value="$(list_back_ups nacht | tail -n 1 | sed -nE 's/^(....)(..)(..)-(..)(..)(..)-nacht$/\1-\2-\3T\4:\5:\6Z/p')"
    fi
    line+="${line:+,}\"$name\":\"$value\""
  done
  printf '{%s}\n' "$line" | write_json backup.json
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
at_exit() {
  if [ -n "$PARTIAL" ]; then rm -rf "$PARTIAL"; fi
  if [ -n "$RUN_KIND" ] && run_is_open; then write_run failed "$(run_step)" 'onverwacht gestopt; kijk op apps01 met journalctl -u aquatechservice-site-request'; fi
}

# Prints the newest commit of the followed branch, with the whole history, for the version number and the list of changes. It never goes
# back: a branch that does not have the running version yet (develop, after a direct change of main) has nothing new.
fetch_newest() {
  local depth=() branch new current
  branch="$(followed_branch)"
  if [ "$(git -C "$REPO_DIR" rev-parse --is-shallow-repository)" = true ]; then depth=(--unshallow); fi
  git -C "$REPO_DIR" fetch --quiet ${depth[@]+"${depth[@]}"} origin "$branch" || die "GitHub is niet bereikbaar"
  new="$(git -C "$REPO_DIR" rev-parse FETCH_HEAD)"
  # For the version number; the clone of the first install only knows its own branch.
  if [ "$branch" != main ]; then git -C "$REPO_DIR" fetch --quiet origin +refs/heads/main:refs/remotes/origin/main || die "GitHub is niet bereikbaar"; fi
  current="$(cat "$SITE_DIR/versie" 2>/dev/null || true)"
  if [ -n "$current" ] && git -C "$REPO_DIR" cat-file -e "$current^{commit}" 2>/dev/null && ! git -C "$REPO_DIR" merge-base --is-ancestor "$current" "$new"; then
    log "branch $branch heeft de versie die nu draait nog niet; er wordt niets ouders geïnstalleerd" >&2; new="$current"
  fi
  echo "$new"
}

check_version() { # [requested]: with the lock already in hand
  local new current
  [ -f "$ENV_FILE" ] || die "de site is hier nog niet ingericht"
  if [ "${1:-}" != requested ]; then
    exec 9>"$SITE_DIR/.lock"
    flock -n 9 || { log "er loopt nu een update; kijk zo nog eens"; return 0; }
  fi
  new="$(fetch_newest)"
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
  log "versie: $(number_of "$current") (commit ${current:0:12}, branch $(followed_branch))"
  if [ -s "$SITE_DIR/mislukt" ]; then log "LET OP: versie $(number_of "$(cat "$SITE_DIR/mislukt")") werkte niet en wordt overgeslagen"; fi
  log "laatste back-up: $(list_back_ups nacht | tail -n 1 | grep . || echo 'nog geen van de nacht') ($(list_back_ups | wc -l) bewaard in $BACKUPS)"
  compose ps --all --format 'table {{.Service}}\t{{.Status}}'
  if site_works; then log "de site antwoordt"; else die "de site antwoordt niet goed"; fi
}

main() {
  trap at_exit EXIT
  local force=0 action=update value='' branch current new number built=0 window refresh=0 release
  while [ $# -gt 0 ]; do
    case "$1" in
      --dry-run) DRY_RUN=1 ;;
      --force) force=1 ;;
      --check | --status | --backup | --backup-nightly | --requested | --empty) action="${1#--}" ;;
      --restore | --user | --send-back-ups) action="${1#--}"; value="${2:-}"; [ -n "$value" ] || die "$1 heeft een waarde nodig"; shift ;;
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
      empty) empty_site ;;
      send-back-ups) send_back_ups "$value" ;;
      backup | backup-nightly)
        if [ "$DRY_RUN" = 1 ]; then log "[dry-run] back-up maken in $BACKUPS"; return; fi
        take_lock 3000
        if [ "$action" = backup ]; then back_up hand || die "back-up mislukt"
        elif back_up nacht; then write_back_up_status nightlyAt
        else write_back_up_status failedAt; die "back-up mislukt"; fi ;;
    esac
    return
  fi

  if [ "$DRY_RUN" = 0 ] && [ "$action" != requested ]; then
    install -d -m 0755 "$SITE_DIR"
    take_lock "${LOCK_WAIT:-3000}"
  fi
  make_settings; make_timer

  if [ "$DRY_RUN" = 1 ]; then
    branch="$(followed_branch)"
    new="$(git -C "$REPO_DIR" ls-remote origin "refs/heads/$branch" | cut -f1)"
    log "[dry-run] versie ${new:-onbekend} van $branch bouwen en starten (nu: $(cat "$SITE_DIR/versie" 2>/dev/null || echo geen))"
    return
  fi
  finish_restore
  new="$(fetch_newest)"
  current="$(cat "$SITE_DIR/versie" 2>/dev/null || true)"
  write_status "$new"
  number="$(number_of "$new")"

  if [ "$force" = 0 ] && [ "$action" = update ] && [ "$new" = "$current" ] && [ -n "${INVOCATION_ID:-}" ] && refresh_is_due && in_window "$(update_window)"; then
    refresh=1; date -u +%F >"$SITE_DIR/ververst"; log "deze week nog niet gebouwd: $number opnieuw bouwen met de beveiligingsupdates"
  fi
  if [ "$force" = 0 ] && [ "$refresh" = 0 ] && [ "$new" = "$current" ]; then
    keep_site >/dev/null 2>&1 || die "de site antwoordt niet goed; kijk met --status"
    start_tunnel; log "al bij: $number"; write_run "done" check 'dit was al de nieuwste versie'; return
  fi
  if [ "$force" = 0 ] && [ "$refresh" = 0 ] && [ "$new" = "$(cat "$SITE_DIR/mislukt" 2>/dev/null || true)" ]; then
    log "versie $number werkte eerder niet; wacht op een nieuwere (of --force)"; return
  fi

  # systemd sets INVOCATION_ID for what a timer starts; over ssh it is not there. A request from the admin is --requested.
  if [ "$force" = 0 ] && [ "$refresh" = 0 ] && [ "$action" = update ] && [ -n "$current" ] && [ -n "${INVOCATION_ID:-}" ]; then
    window="$(update_window)"
    if ! in_window "$window"; then
      keep_site >/dev/null 2>&1 || die "de site antwoordt niet goed; kijk met --status"
      start_tunnel; log "versie $number staat klaar; de site werkt zichzelf bij tussen ${window%-*}:00 en ${window#*-}:00 uur"; return
    fi
  fi

  [ -n "$RUN_KIND" ] || start_run update check
  require_room
  require_same_postgres "$new"
  write_run running backup
  if [ -n "$current" ]; then back_up update || die "back-up vóór de update mislukt; er is niets bijgewerkt"; fi
  log "versie $number bouwen"
  write_run running build
  # The release that built the images; after a restore RELEASE is a later one.
  release="$(env_get APP_IMAGE "$ENV_FILE")"; release="${release##*:}"
  use_version "$new"
  if build_images && built=1 && drop_old_back_ups update && write_run running start && if [ -n "$current" ]; then start_release; else start_site; fi; then
    rm -f "$PREVIOUS"; printf '%s\n' "$new" >"$SITE_DIR/versie"; end_release; rm -f "$SITE_DIR/mislukt"; write_status "$new"
    log "versie $number draait"
    clean_up "$(env_get RELEASE "$ENV_FILE")" "$release"
    start_tunnel
    write_run "done" start
    return
  fi
  compose logs --tail 30 app ssr web 2>&1 | cut -c1-300 || true
  # Skipped from now on. Not after a failed build: that can be a download that works the next time. Then nothing was installed either,
  # so the back-up is of no use. And not the version that runs, when only its packages are new.
  if [ "$built" = 0 ] && [ -n "$LAST_BACK_UP" ]; then rm -rf "${BACKUPS:?}/$LAST_BACK_UP"; fi
  if [ "$built" = 1 ] && [ "$new" != "$current" ]; then printf '%s\n' "$new" >"$SITE_DIR/mislukt"; write_status "$new"; fi
  if [ -n "$current" ]; then
    undo_release
    start_site || die "versie $number werkt niet en de vorige antwoordt ook niet goed"
    die "versie $number werkt niet; de vorige ($(number_of "$current")) draait gewoon door"
  fi
  die "versie $number start niet goed; zie de regels hierboven"
}
main "$@"
