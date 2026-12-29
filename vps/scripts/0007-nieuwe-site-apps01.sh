#!/usr/bin/env bash
# VPS task 0007: the new site as separate Docker containers on the VM apps01, next to the Hub. The one command for everything.
# Runs as root ON THE PROXMOX HOST and needs no other file of this repository. Over ssh it clones this repository on apps01 and
# starts 0008 there, which builds and starts the site and installs a timer for new versions. Nothing of the Hub is touched: the
# site is a compose project of its own (`aquatechservice-site`) with its own networks, volumes, secrets and tunnel.
# Usage:      bash 0007-nieuwe-site-apps01.sh [--dry-run] [--yes] [--token]
#                 [status|controleren|bijwerken|back-up|terugzetten <back-up>|gebruiker <e-mail>]
#               --dry-run    show the plan and the free space of apps01; changes nothing
#               --yes        no question before installing
#               --token      ask for the tunnel token again (a new tunnel)
#               status       show the version, the containers and the public address; changes nothing
#               controleren  look whether there is a new version; installs nothing
#               bijwerken    install the newest version now, instead of waiting for the timer
#               back-up      back up the database and the uploaded files now; every night it goes by itself
#               terugzetten  put a back-up back; the name is in the list that a wrong name gives
#               gebruiker    make a user for the admin, or give one a new password; shows the password once
#             It puts a copy of itself on the host, so afterwards `aquatechservice-site controleren` is enough. That copy never
#             changes by itself: new code only reaches apps01, not the host.
# Settings:   environment, all optional: APPS01_SSH (daniel@apps01, with sudo without a password), SITE_HOST, SITE_BRANCH,
#             TUNNEL_TOKEN_FILE (instead of the question).
# Live:       `--live` does the same on the VPS of Aquatechshop, for aquatechservice.nl itself: next to the shop and the Hub there, with a
#             tunnel of its own. It asks for the SSH address once (or LIVE_SSH) and keeps it in /etc/aquatechservice-live on this host.
#             Its command is `aquatechservice-live`, with the same actions and one more:
#               overzetten   replace the database, the uploaded files and the key of the live site by those of apps01
# Idempotent: yes; running it again goes on where it stopped and installs the newest version.
# Undo:       on apps01: systemctl disable --now aquatechservice-site.timer; docker compose -p aquatechservice-site down
#             (with --volumes the database goes too); docker buildx rm aquatechservice; remove /opt/aquatechservice-site.
set -euo pipefail

REPO_URL="https://github.com/danieldh00/aquatechservice.nl.git"
BRANCH="${SITE_BRANCH:-main}"
TEST_TARGET="${APPS01_SSH:-daniel@apps01}"
LIVE_FILE="${LIVE_FILE:-/etc/aquatechservice-live}"
SITE_DIR="/opt/aquatechservice-site"
UPDATE="$SITE_DIR/repo/vps/scripts/0008-nieuwe-site-bijwerken.sh"

log() { printf '[%s] %s\n' "$(date '+%H:%M:%S')" "$*"; }
die() { log "FOUT: $*" >&2; exit 1; }

DRY_RUN=0 YES="${YES:-0}" ACTION=install NEW_TOKEN=0 TOKEN='' VALUE='' LIVE=0
[ "$(basename "$0")" != aquatechservice-live ] || LIVE=1
while [ $# -gt 0 ]; do
  case "$1" in
    --dry-run) DRY_RUN=1 ;;
    --yes) YES=1 ;;
    --token) NEW_TOKEN=1 ;;
    --live) LIVE=1 ;;
    status | --status) ACTION=status ;;
    controleren) ACTION=check ;;
    bijwerken) ACTION=update ;;
    back-up) ACTION=backup ;;
    overzetten) ACTION=copy ;;
    terugzetten) ACTION=restore; VALUE="${2:-}"; [ -n "$VALUE" ] || die "gebruik: terugzetten <naam van de back-up>"; shift ;;
    gebruiker) ACTION=user; VALUE="${2:-}"; [ -n "$VALUE" ] || die "gebruik: gebruiker <e-mailadres>"; shift ;;
    *) die "onbekende optie: $1 (gebruik status, controleren, bijwerken, back-up, terugzetten, gebruiker, --live, --dry-run, --yes of --token)" ;;
  esac
  shift
done
[ "$(id -u)" = 0 ] || die "draai als root op de Proxmox-host"
for tool in ssh curl base64; do command -v "$tool" >/dev/null 2>&1 || die "'$tool' ontbreekt"; done
if [ "$LIVE" = 1 ]; then
  SITE_HOST=aquatechservice.nl SERVER=VPS NEIGHBOURS='de shop en de Hub'
  COMMAND="${SITE_COMMAND:-/usr/local/sbin/aquatechservice-live}"
  SSH_TARGET="${LIVE_SSH:-$(cat "$LIVE_FILE" 2>/dev/null || true)}"
  if [ -z "$SSH_TARGET" ]; then
    printf 'SSH-adres van de VPS waar Aquatechshop op draait (gebruiker@adres): ' >&2
    { read -r SSH_TARGET </dev/tty; } 2>/dev/null || die "geen terminal om te vragen; geef LIVE_SSH=gebruiker@adres mee"
  fi
else
  [ "$ACTION" != copy ] || die "'overzetten' kan alleen met --live"
  SITE_HOST="${SITE_HOST:-aquatechservice.den-hollander.com}" SERVER=apps01 NEIGHBOURS='de Hub' SSH_TARGET="$TEST_TARGET"
  COMMAND="${SITE_COMMAND:-/usr/local/sbin/aquatechservice-site}"
fi
[[ "$SITE_HOST" =~ ^[a-z0-9][a-z0-9.-]+$ ]] || die "SITE_HOST ongeldig"
[[ "$BRANCH" =~ ^[A-Za-z0-9][A-Za-z0-9._/-]*$ ]] || die "SITE_BRANCH ongeldig"
for target in "$SSH_TARGET" "$TEST_TARGET"; do
  [[ "$target" =~ ^[a-z_][a-z0-9_-]*@[A-Za-z0-9.-]+$ ]] || die "het SSH-adres moet de vorm gebruiker@host hebben"
done
# One connection for all commands, so a password is asked once.
SOCKETS="$(mktemp -d)"
hang_up() {
  local target
  for target in "$SSH_TARGET" "$TEST_TARGET"; do ssh -o ControlPath="$SOCKETS/%C" -O exit "$target" </dev/null >/dev/null 2>&1 || true; done
  rm -rf "$SOCKETS"
}
trap hang_up EXIT

# Runs a command as root on the server (apps01, or the VPS with --live); stdin goes along.
remote() {
  local line
  printf -v line '%q ' "$@"
  if [ "${SSH_TARGET%%@*}" != root ]; then line="sudo -n $line"; fi
  # shellcheck disable=SC2029 # built here, runs there
  ssh -o ControlMaster=auto -o ControlPath="$SOCKETS/%C" -o ControlPersist=60 -o ConnectTimeout=15 -o ServerAliveInterval=30 -o ServerAliveCountMax=20 "$SSH_TARGET" "$line"
}

# Read only: can we get in, is Docker there, how much room is left.
look_at_server() {
  remote bash -s <<'REMOTE' || die "$SERVER is niet te gebruiken via $SSH_TARGET (zie hierboven). Ander adres: $([ "$LIVE" = 1 ] && echo LIVE_SSH || echo APPS01_SSH)=gebruiker@host"
for tool in docker git flock curl; do command -v "$tool" >/dev/null || { echo "'$tool' ontbreekt op deze server" >&2; exit 1; }; done
docker compose version >/dev/null && docker buildx version >/dev/null || exit 1
root="$(docker info --format '{{.DockerRootDir}}')"
echo "Nu vrij:     $(awk '/^MemAvailable:/ { print int($2 / 1024) }' /proc/meminfo) MB geheugen, $(df -h --output=avail,pcent "$root" | awk 'NR == 2 { print $1 " schijf (" $2 " vol)" }')"
REMOTE
}

confirm() {
  local answer=''
  [ "$YES" != 1 ] || return 0
  printf "Typ 'ja' om %s: " "$1" >&2
  { read -r answer </dev/tty; } 2>/dev/null || die "geen terminal om te bevestigen; gebruik --yes"
  [ "$answer" = ja ] || { echo "Afgebroken; er is niets veranderd."; exit 0; }
}

read_token() {
  if [ -n "${TUNNEL_TOKEN_FILE:-}" ]; then TOKEN="$(tr -d '[:space:]' <"$TUNNEL_TOKEN_FILE")"
  else
    printf 'Token van de Cloudflare-tunnel %s (niet die van een andere site; Enter = later; je ziet niets tijdens het plakken): ' "$([ "$LIVE" = 1 ] && echo aquatechservice-live || echo aquatechservice)" >&2
    { read -rs TOKEN </dev/tty; } 2>/dev/null || true; echo >&2
  fi
  if [ -z "$TOKEN" ]; then log "geen token: de site is straks nog niet van buiten bereikbaar; draai dit commando later opnieuw"; return 0; fi
  # Cloudflare shows the token at the end of an install command; with the whole line pasted only the token counts.
  if [[ "$TOKEN" =~ (eyJ[A-Za-z0-9+/=_-]{50,})$ ]]; then TOKEN="${BASH_REMATCH[1]}"; else TOKEN=''; fi
  grep -qs '"t":"' <<<"$(base64 -d <<<"$TOKEN" 2>/dev/null | tr -d '\0' || true)" || die "dat is geen geldig tunnel-token (het begint met eyJ); er is niets veranderd"
}
# Over stdin, so it is never in a list of processes.
send_token() {
  [ -n "$TOKEN" ] || return 0
  # shellcheck disable=SC2016 # expands on apps01
  printf '%s' "$TOKEN" | remote bash -c 'install -d -m 0700 "$1" && cat >"$1/.nieuw" && chmod 0444 "$1/.nieuw" && mv -f "$1/.nieuw" "$1/tunnel_token"' bash "$SITE_DIR/secrets" \
    || die "token opslaan op $SERVER mislukt"
  log "tunnel-token opgeslagen op $SERVER"
}

# A file of somebody else with that name stays.
install_command() {
  if [ ! -f "$0" ] || [ "$0" -ef "$COMMAND" ]; then return 0; fi
  if [ -e "$COMMAND" ] && ! grep -q '^# VPS task 0007:' "$COMMAND"; then log "LET OP: $COMMAND bestaat al en is niet van dit script; niet vervangen"; return 0; fi
  install -m 0755 "$0" "$COMMAND"
  log "voortaan op deze host: $(basename "$COMMAND") status, controleren, bijwerken, back-up, terugzetten of gebruiker$([ "$LIVE" = 0 ] || echo ', en overzetten')"
}

# Files of the first version of this task, which made a VM of its own (that VM is gone, 2026-12-29).
remove_leftovers() {
  local file
  for file in "${OLD_SCRIPT:-/root/site-vm.sh}" "${OLD_SNIPPET:-/var/lib/vz/snippets/aquatechservice01.yaml}"; do
    if grep -qsE '^(# VPS task 0007:|hostname: aquatechservice01$)' "$file"; then rm -f "$file"; log "opgeruimd: $file"; fi
  done
}

install_site() {
  # A version that failed before is tried again when somebody asks for it.
  remote bash -s -- "$SITE_DIR" "$REPO_URL" "$BRANCH" <<'REMOTE' || die "de bestanden op $SERVER klaarzetten is mislukt"
set -euo pipefail
install -d -m 0755 "$1"
rm -f "$1/mislukt"
[ -d "$1/repo/.git" ] || { rm -rf "$1/repo"; git clone --quiet --depth 1 --branch "$3" "$2" "$1/repo"; }
# The newest updater does this update too. The timer always updates with the script of the version that runs.
git -C "$1/repo" fetch --quiet origin "$3"
git -C "$1/repo" checkout --quiet FETCH_HEAD -- vps/scripts
REMOTE
  log "nieuwste versie bouwen en starten op $SERVER (de eerste keer een minuut of tien)"
  remote env "APP_URL=https://$SITE_HOST" "BRANCH=$BRANCH" bash "$UPDATE" </dev/null \
    || die "installeren op $SERVER is mislukt; zie de regels hierboven. Opnieuw proberen: hetzelfde commando"
}

# From apps01 to the VPS through this host, without a file in between. The key goes along: the connection with Microsoft 365 is
# encrypted with it. The live site gets the back-up as one of its own and puts it back with 0008, after a back-up of what it has.
copy_data() {
  local name live="$SSH_TARGET" old
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] database, bestanden en sleutel van apps01 naar de VPS overzetten"; return 0; fi
  remote test -s "$SITE_DIR/versie" </dev/null || die "de site staat nog niet op de VPS; draai dit script eerst zonder 'overzetten'"
  confirm 'alle inhoud en aanvragen van de live site te vervangen door die van apps01'
  SSH_TARGET="$TEST_TARGET"
  remote bash "$UPDATE" --backup </dev/null || die "back-up op apps01 mislukt; er is niets overgezet"
  name="$(remote find "$SITE_DIR/back-ups" -mindepth 1 -maxdepth 1 -type d -name '[0-9]*-hand' -printf '%f\n' </dev/null | sort | tail -n 1)"
  [[ "$name" =~ ^[0-9]{8}-[0-9]{6}-hand$ ]] || die "geen back-up gevonden op apps01; er is niets overgezet"
  SSH_TARGET="$live"
  # Only the two expected things come out of the stream, in an empty folder, without links. The old key stays next to the new one:
  # an older back-up of the live site needs it, and it comes back when the restore fails.
  old="app_key.$(date -u +%Y%m%d-%H%M%S)"
  # shellcheck disable=SC2016 # expands on the VPS
  (SSH_TARGET="$TEST_TARGET"; remote tar -C "$SITE_DIR" -cf - "back-ups/$name" secrets/app_key </dev/null) \
    | remote bash -c 'set -e; umask 077; new="$1/.overzetten"; rm -rf "$new"; mkdir "$new"
        tar -C "$new" --no-same-owner -xpf - "back-ups/$2" secrets/app_key
        [ -z "$(find "$new" ! -type f ! -type d)" ] && [ -s "$new/back-ups/$2/database.dump" ] && [ -s "$new/secrets/app_key" ] || { echo "onverwachte inhoud van apps01" >&2; rm -rf "$new"; exit 1; }
        install -d -m 0700 "$1/back-ups"; rm -rf "$1/back-ups/$2"; mv "$new/back-ups/$2" "$1/back-ups/$2"
        cp -p "$1/secrets/app_key" "$1/secrets/$3"; chmod 0444 "$new/secrets/app_key"; mv -f "$new/secrets/app_key" "$1/secrets/app_key"
        rm -rf "$new"' bash "$SITE_DIR" "$name" "$old" \
    || die "overzetten mislukt; de database van de live site is niet veranderd. Draai 'overzetten' opnieuw"
  if ! remote bash "$UPDATE" --restore "$name" </dev/null; then
    remote mv -f "$SITE_DIR/secrets/$old" "$SITE_DIR/secrets/app_key" </dev/null || log "LET OP: zet op de VPS secrets/$old terug als secrets/app_key"
    die "terugzetten op de VPS mislukt; zie de regels hierboven. De oude sleutel staat terug; draai 'overzetten' opnieuw"
  fi
  log "KLAAR: de live site heeft de inhoud, instellingen en aanvragen van apps01"
}

check_public() {
  local headers='' _
  if [ "$LIVE" = 1 ]; then
    headers="$(curl -sS -m 20 -o /dev/null -D - "https://$SITE_HOST/" 2>/dev/null || true)"
    if grep -qi '^x-page-cache:' <<<"$headers"; then log "KLAAR: https://$SITE_HOST komt van de nieuwe site"
    else log "de nieuwe site draait op de VPS; https://$SITE_HOST gaat nog naar de oude hosting tot DNS is omgezet"; fi
    return 0
  fi
  for _ in 1 2 3 4 5 6; do
    headers="$(curl -sS -m 20 -o /dev/null -D - "https://$SITE_HOST/" 2>/dev/null || true)"
    if grep -qE '^HTTP/[0-9.]+ 200' <<<"$headers" && grep -qi '^x-robots-tag: noindex' <<<"$headers"; then
      log "KLAAR: https://$SITE_HOST werkt en is afgeschermd voor zoekmachines"; return 0
    fi
    sleep "${SITE_WAIT_STEP:-5}"
  done
  log "LET OP: https://$SITE_HOST antwoordt niet goed ($(head -n1 <<<"${headers:-geen antwoord}" | tr -d '\r')). Controleer in Cloudflare bij de tunnel: $SITE_HOST -> http://web:8080"
}

# ---------- main ----------
case "$ACTION" in
  status) remote bash "$UPDATE" --status </dev/null; check_public; exit 0 ;;
  copy) copy_data; exit 0 ;;
  check) remote bash "$UPDATE" --check </dev/null; exit 0 ;;
  backup | user | restore)
    options=(); if [ "$DRY_RUN" = 1 ]; then options=(--dry-run); fi
    if [ "$ACTION" = restore ] && [ "$DRY_RUN" = 0 ]; then confirm "de database van de site te vervangen door $VALUE"; fi
    remote bash "$UPDATE" ${options[@]+"${options[@]}"} "--$ACTION" ${VALUE:+"$VALUE"} </dev/null; exit 0 ;;
  update) remote test -d "$SITE_DIR/repo/.git" </dev/null || die "de site staat nog niet op $SERVER; draai dit script eerst zonder 'bijwerken'" ;;
esac

if [ "$ACTION" = install ]; then
  cat <<PLAN

Server:      $SSH_TARGET, naast $NEIGHBOURS; daarvan verandert er niets
Containers:  eigen compose-project aquatechservice-site: PostgreSQL, PHP, SSR, nginx en de tunnel
Site:        https://$SITE_HOST, volgt branch $BRANCH (elk kwartier)$([ "$LIVE" = 1 ] || echo ', niet voor zoekmachines')
Bouwen:      in een aparte container met hooguit 1 GB geheugen en 1 CPU; bij te weinig ruimte gaat het niet door
PLAN
  look_at_server
  echo
fi
[ "$DRY_RUN" = 0 ] || { log "[dry-run] er is niets veranderd"; exit 0; }
if [ "$ACTION" = install ]; then
  confirm 'te installeren'
  if [ "$NEW_TOKEN" = 1 ] || ! remote test -s "$SITE_DIR/secrets/tunnel_token" </dev/null; then read_token; fi
  send_token
  if [ "$LIVE" = 1 ]; then printf '%s\n' "$SSH_TARGET" >"$LIVE_FILE"; chmod 0600 "$LIVE_FILE"; else remove_leftovers; fi
fi
install_command
install_site
check_public
