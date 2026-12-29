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
# Idempotent: yes; running it again goes on where it stopped and installs the newest version.
# Undo:       on apps01: systemctl disable --now aquatechservice-site.timer; docker compose -p aquatechservice-site down
#             (with --volumes the database goes too); docker buildx rm aquatechservice; remove /opt/aquatechservice-site.
set -euo pipefail

REPO_URL="https://github.com/danieldh00/aquatechservice.nl.git"
SITE_HOST="${SITE_HOST:-aquatechservice.den-hollander.com}"
BRANCH="${SITE_BRANCH:-main}"
SSH_TARGET="${APPS01_SSH:-daniel@apps01}"
COMMAND="${SITE_COMMAND:-/usr/local/sbin/aquatechservice-site}"
SITE_DIR="/opt/aquatechservice-site"
UPDATE="$SITE_DIR/repo/vps/scripts/0008-nieuwe-site-bijwerken.sh"

log() { printf '[%s] %s\n' "$(date '+%H:%M:%S')" "$*"; }
die() { log "FOUT: $*" >&2; exit 1; }

DRY_RUN=0 YES="${YES:-0}" ACTION=install NEW_TOKEN=0 TOKEN='' VALUE=''
while [ $# -gt 0 ]; do
  case "$1" in
    --dry-run) DRY_RUN=1 ;;
    --yes) YES=1 ;;
    --token) NEW_TOKEN=1 ;;
    status | --status) ACTION=status ;;
    controleren) ACTION=check ;;
    bijwerken) ACTION=update ;;
    back-up) ACTION=backup ;;
    terugzetten) ACTION=restore; VALUE="${2:-}"; [ -n "$VALUE" ] || die "gebruik: terugzetten <naam van de back-up>"; shift ;;
    gebruiker) ACTION=user; VALUE="${2:-}"; [ -n "$VALUE" ] || die "gebruik: gebruiker <e-mailadres>"; shift ;;
    *) die "onbekende optie: $1 (gebruik status, controleren, bijwerken, back-up, terugzetten, gebruiker, --dry-run, --yes of --token)" ;;
  esac
  shift
done
[ "$(id -u)" = 0 ] || die "draai als root op de Proxmox-host"
for tool in ssh curl base64; do command -v "$tool" >/dev/null 2>&1 || die "'$tool' ontbreekt"; done
[[ "$SITE_HOST" =~ ^[a-z0-9][a-z0-9.-]+$ ]] || die "SITE_HOST ongeldig"
[[ "$BRANCH" =~ ^[A-Za-z0-9][A-Za-z0-9._/-]*$ ]] || die "SITE_BRANCH ongeldig"
[[ "$SSH_TARGET" =~ ^[a-z_][a-z0-9_-]*@[A-Za-z0-9.-]+$ ]] || die "APPS01_SSH moet de vorm gebruiker@host hebben"

# Runs a command as root on apps01; stdin goes along.
remote() {
  local line
  printf -v line '%q ' "$@"
  if [ "${SSH_TARGET%%@*}" != root ]; then line="sudo -n $line"; fi
  # shellcheck disable=SC2029 # built here, runs there
  ssh -o ConnectTimeout=15 -o ServerAliveInterval=30 -o ServerAliveCountMax=20 "$SSH_TARGET" "$line"
}

# Read only: can we get in, is Docker there, how much room is left.
look_at_server() {
  remote bash -s <<'REMOTE' || die "apps01 is niet te gebruiken via $SSH_TARGET (zie hierboven). Ander adres: APPS01_SSH=gebruiker@host"
for tool in docker git flock curl; do command -v "$tool" >/dev/null || { echo "'$tool' ontbreekt op apps01" >&2; exit 1; }; done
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
    printf 'Token van de Cloudflare-tunnel aquatechservice (niet die van de Hub; Enter = later; je ziet niets tijdens het plakken): ' >&2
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
    || die "token opslaan op apps01 mislukt"
  log "tunnel-token opgeslagen op apps01"
}

# A file of somebody else with that name stays.
install_command() {
  if [ ! -f "$0" ] || [ "$0" -ef "$COMMAND" ]; then return 0; fi
  if [ -e "$COMMAND" ] && ! grep -q '^# VPS task 0007:' "$COMMAND"; then log "LET OP: $COMMAND bestaat al en is niet van dit script; niet vervangen"; return 0; fi
  install -m 0755 "$0" "$COMMAND"
  log "voortaan op deze host: $(basename "$COMMAND") status, controleren, bijwerken, back-up, terugzetten of gebruiker"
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
  remote bash -s -- "$SITE_DIR" "$REPO_URL" "$BRANCH" <<'REMOTE' || die "de bestanden op apps01 klaarzetten is mislukt"
set -euo pipefail
install -d -m 0755 "$1"
rm -f "$1/mislukt"
[ -d "$1/repo/.git" ] || { rm -rf "$1/repo"; git clone --quiet --depth 1 --branch "$3" "$2" "$1/repo"; }
REMOTE
  log "nieuwste versie bouwen en starten op apps01 (de eerste keer een minuut of tien)"
  remote env "APP_URL=https://$SITE_HOST" "BRANCH=$BRANCH" bash "$UPDATE" </dev/null \
    || die "installeren op apps01 is mislukt; zie de regels hierboven. Opnieuw proberen: hetzelfde commando"
}

check_public() {
  local headers='' _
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
  check) remote bash "$UPDATE" --check </dev/null; exit 0 ;;
  backup | user | restore)
    options=(); if [ "$DRY_RUN" = 1 ]; then options=(--dry-run); fi
    if [ "$ACTION" = restore ] && [ "$DRY_RUN" = 0 ]; then confirm "de database van de site te vervangen door $VALUE"; fi
    remote bash "$UPDATE" ${options[@]+"${options[@]}"} "--$ACTION" ${VALUE:+"$VALUE"} </dev/null; exit 0 ;;
  update) remote test -d "$SITE_DIR/repo/.git" </dev/null || die "de site staat nog niet op apps01; draai dit script eerst zonder 'bijwerken'" ;;
esac

if [ "$ACTION" = install ]; then
  cat <<PLAN

Server:      $SSH_TARGET, naast de Hub; van de Hub verandert er niets
Containers:  eigen compose-project aquatechservice-site: PostgreSQL, PHP, SSR, nginx en de tunnel
Site:        https://$SITE_HOST, volgt branch $BRANCH (elk kwartier), niet voor zoekmachines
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
  remove_leftovers
fi
install_command
install_site
check_public
