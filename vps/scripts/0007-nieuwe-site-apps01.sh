#!/usr/bin/env bash
# VPS task 0007: the new site as separate Docker containers on the VM apps01, next to the Hub. The one command for everything.
# Runs as root ON THE PROXMOX HOST and needs no other file of this repository. Over ssh it clones this repository on apps01 and
# starts 0008 there, which builds and starts the site and installs a timer for new versions. Nothing of the Hub is touched: the
# site is a compose project of its own (`aquatechservice-site`) with its own networks, volumes, secrets and tunnel.
# Usage:      bash 0007-nieuwe-site-apps01.sh [--dry-run] [--yes] [--token]
#                 [status|controleren|bijwerken|back-up|terugzetten <back-up>|gebruiker <e-mail>|leegmaken]
#               --dry-run    show the plan and the free space of apps01; changes nothing
#               --yes        no question before installing
#               --token      ask for the tunnel token again (a new tunnel)
#               status       show the version, the containers and the public address; changes nothing
#               controleren  look whether there is a new version; installs nothing
#               bijwerken    install the newest version now, instead of waiting for the timer
#               back-up      back up the database and the uploaded files now; every night it goes by itself
#               terugzetten  put a back-up back; the name is in the list that a wrong name gives
#               gebruiker    make a user for the admin, or give one a new password; shows the password once
#               leegmaken    only the test site: remove requests, photos, users, secrets and back-ups, and make a new key
#             It puts a copy of itself on the host, so afterwards `aquatechservice-site controleren` is enough. That copy never
#             changes by itself: new code only reaches apps01, not the host.
# Settings:   environment, all optional: APPS01_SSH (daniel@apps01, with sudo without a password), SITE_HOST,
#             TUNNEL_TOKEN_FILE (instead of the question).
# Live:       `--live` does the same on the VPS of Aquatechshop, for aquatechservice.nl itself: next to the shop and the Hub there, with a
#             tunnel of its own. It asks for the SSH address once (or LIVE_SSH) and keeps it in /etc/aquatechservice-live on this host.
#             Its command is `aquatechservice-live`, with the same actions except leegmaken, and three more for copies of its back-ups here:
#               kopie-instellen          fetch the back-ups every night from now on, and once at once. Makes an ssh key that can only
#                                        read back-ups. COPY_DIR (/var/lib/aquatechservice-kopie) can be a mounted share.
#                                        Installs rsync on the VPS when it is not there.
#               kopie                    fetch them now (what the timer does)
#               kopie-terugzetten <name> put a copy on the VPS, with the key that belongs to it, also on a new VPS after an install
# Copies:     COPY_DIR holds personal data, only for root: a folder per back-up, a file that did not change is a hard link. Kept for 30 days,
#             and always the last three. The VPS cannot change or remove them. The app_key is apart, in KEY_DIR (/etc/aquatechservice-kopie).
#             /health on the site gives an alarm when no copy was fetched for three days.
# Idempotent: yes; running it again goes on where it stopped and installs the newest version.
# Undo:       on apps01: systemctl disable --now aquatechservice-site.timer; docker compose -p aquatechservice-site down
#             (with --volumes the database goes too); docker buildx rm aquatechservice; remove /opt/aquatechservice-site.
#             The copies: systemctl disable --now aquatechservice-kopie.timer here, and the line `aquatechservice-kopie` in authorized_keys on the VPS.
set -euo pipefail

REPO_URL="https://github.com/danieldh00/aquatechservice.nl.git"
LIVE_FILE="${LIVE_FILE:-/etc/aquatechservice-live}"
SITE_DIR="/opt/aquatechservice-site"
KEY_DIR="${KEY_DIR:-/etc/aquatechservice-kopie}"
SYSTEMD_DIR="${SYSTEMD_DIR:-/etc/systemd/system}"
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
    leegmaken) ACTION=empty ;;
    kopie) ACTION=fetch ;;
    kopie-instellen) ACTION=fetch-setup ;;
    kopie-terugzetten) ACTION=send; VALUE="${2:-}"; [ -n "$VALUE" ] || die "gebruik: kopie-terugzetten <naam van de back-up>"; shift ;;
    overzetten) die "'overzetten' bestaat niet meer: live heeft eigen aanvragen. Een kopie terugzetten kan met kopie-terugzetten" ;;
    terugzetten) ACTION=restore; VALUE="${2:-}"; [ -n "$VALUE" ] || die "gebruik: terugzetten <naam van de back-up>"; shift ;;
    gebruiker) ACTION=user; VALUE="${2:-}"; [ -n "$VALUE" ] || die "gebruik: gebruiker <e-mailadres>"; shift ;;
    *) die "onbekende optie: $1 (gebruik status, controleren, bijwerken, back-up, terugzetten, gebruiker, leegmaken, kopie, kopie-instellen, kopie-terugzetten, --live, --dry-run, --yes of --token)" ;;
  esac
  shift
done
[ "$(id -u)" = 0 ] || die "draai als root op de Proxmox-host"
for tool in ssh curl base64; do command -v "$tool" >/dev/null 2>&1 || die "'$tool' ontbreekt"; done
if [ "$LIVE" = 1 ]; then
  [ "$ACTION" != empty ] || die "'leegmaken' kan alleen op de testsite"
  SITE_HOST=aquatechservice.nl BRANCH=main SERVER=VPS NEIGHBOURS='de shop en de Hub'
  COMMAND="${SITE_COMMAND:-/usr/local/sbin/aquatechservice-live}"
  SSH_TARGET="${LIVE_SSH:-$(cat "$LIVE_FILE" 2>/dev/null || true)}"
  if [ -z "$SSH_TARGET" ]; then
    printf 'SSH-adres van de VPS waar Aquatechshop op draait (gebruiker@adres): ' >&2
    { read -r SSH_TARGET </dev/tty; } 2>/dev/null || die "geen terminal om te vragen; geef LIVE_SSH=gebruiker@adres mee"
  fi
else
  case "$ACTION" in fetch* | send) die "de kopieën zijn er alleen van live; gebruik aquatechservice-live" ;; esac
  SITE_HOST="${SITE_HOST:-aquatechservice.den-hollander.com}" BRANCH=develop SERVER=apps01 NEIGHBOURS='de Hub' SSH_TARGET="${APPS01_SSH:-daniel@apps01}"
  COMMAND="${SITE_COMMAND:-/usr/local/sbin/aquatechservice-site}"
fi
[[ "$SITE_HOST" =~ ^[a-z0-9][a-z0-9.-]+$ ]] || die "SITE_HOST ongeldig"
[[ "$SSH_TARGET" =~ ^[a-z_][a-z0-9_-]*@[A-Za-z0-9.-]+$ ]] || die "het SSH-adres moet de vorm gebruiker@host hebben"
# One connection for all commands, so a password is asked once.
SOCKETS="$(mktemp -d)"
hang_up() {
  ssh -o ControlPath="$SOCKETS/%C" -O exit "$SSH_TARGET" </dev/null >/dev/null 2>&1 || true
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
  log "voortaan op deze host: $(basename "$COMMAND") status, controleren, bijwerken, back-up, terugzetten of gebruiker, en $([ "$LIVE" = 1 ] && echo 'kopie-instellen, kopie en kopie-terugzetten' || echo leegmaken)"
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
  remote env "APP_URL=https://$SITE_HOST" bash "$UPDATE" </dev/null \
    || die "installeren op $SERVER is mislukt; zie de regels hierboven. Opnieuw proberen: hetzelfde commando"
}

# ---------- copies of the back-ups of live ----------
copy_dir() { cat "$KEY_DIR/map" 2>/dev/null || true; }
list_copies() { find "$(copy_dir)" -mindepth 1 -maxdepth 1 -type d -name '[0-9]*' -printf '%f\n' 2>/dev/null | sort; }
# With the key for the back-ups only, without questions, so that a timer can do it. The VPS has to be the one this host already knows.
KEY_OPTIONS=(-i "$KEY_DIR/sleutel" -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -o ControlPath=none -o ConnectTimeout=15 -o ServerAliveInterval=30)
FETCH=(rsync --timeout=300 --no-human-readable -e "ssh ${KEY_OPTIONS[*]}")
fetch() { "${FETCH[@]}" "$@"; }
# Does 10% of the disk stay free, also after this many MB more?
room_for() { # <folder> <MB>
  local total free
  read -r total free < <(df --output=size,avail -BM "$1" | tail -n 1 | tr -d M)
  [ $((free - $2)) -ge $((total / 10)) ]
}
# The size that the VPS gives in advance is only its word: stop as soon as the disk really gets too full.
fetch_with_room() { # <folder> <rsync arguments>
  local folder="$1" pid; shift
  "${FETCH[@]}" "$@" </dev/null 9>&- & pid=$! # without the lock, so that nothing can hold it after a stop
  while kill -0 "$pid" 2>/dev/null; do
    if ! room_for "$folder" 0; then kill "$pid" 2>/dev/null || true; wait "$pid" || true; return 1; fi
    sleep 1
  done
  wait "$pid" && room_for "$folder" 0
}

# Every back-up goes to a folder of its own that only gets its name when it is complete. What comes from the VPS is not trusted: only
# names of back-ups, no links or devices, never over a copy that is there, and never more than fits.
fetch_copies() {
  local map names name last size newest oldest today count=0
  map="$(copy_dir)"
  if [ -z "$map" ] || [ ! -s "$KEY_DIR/sleutel" ]; then die "de kopie is nog niet ingesteld; draai eerst kopie-instellen"; fi
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] nieuwe back-ups van de VPS ophalen naar $map"; return 0; fi
  # A share that is not mounted is an empty folder: do not fill the disk of the host instead.
  [ -e "$map/.kopie" ] || die "$map is niet de map van de kopieën; is de schijf of share wel gekoppeld?"
  exec 9>"$KEY_DIR/.lock"; flock -n 9 || die "er wordt al een kopie opgehaald"
  rm -rf "$map/.bezig"
  names="$(fetch "$SSH_TARGET::back-ups/" </dev/null)" || die "de VPS geeft de lijst met back-ups niet"
  today="$(date -u -d tomorrow +%Y%m%d)"; oldest="$(date -u -d '30 days ago' +%Y%m%d)"
  names="$(awk '{ print $NF }' <<<"$names" | grep -E '^[0-9]{8}-[0-9]{6}-(nacht|hand)$' | awk -v from="$oldest" -v to="$today" 'substr($0, 1, 8) >= from && substr($0, 1, 8) <= to' | sort || true)"
  for name in $names; do
    [ ! -e "$map/$name" ] || continue
    last="$(list_copies | tail -n 1)"
    set -- -rt --no-links --no-devices --no-specials --chmod=D700,F600 ${last:+"--link-dest=$map/$last"} "$SSH_TARGET::back-ups/$name/" "$map/.bezig/"
    size="$(fetch --dry-run --stats "$@" </dev/null | sed -n 's/^Total transferred file size: \([0-9]*\) bytes.*/\1/p' || true)"
    [[ "$size" =~ ^[0-9]+$ ]] || die "de grootte van back-up $name is niet te bepalen"
    room_for "$map" $((size / 1048576)) || die "te weinig ruimte in $map voor $name: nodig is $((size / 1048576)) MB en daarna moet 10% over zijn"
    fetch_with_room "$map" "$@" || { rm -rf "$map/.bezig"; die "back-up $name ophalen mislukt, of de schijf werd te vol"; }
    [ "$(head -c 5 "$map/.bezig/database.dump" 2>/dev/null)" = PGDMP ] || { rm -rf "$map/.bezig"; die "back-up $name heeft geen goede database"; }
    mv "$map/.bezig" "$map/$name"; count=$((count + 1)); log "opgehaald: $name"
  done
  # Old ones only go by their date, never because the VPS does not have them any more.
  while read -r name; do rm -rf "${map:?}/$name"; done < <(list_copies | head -n -3 | awk -v oldest="$oldest" 'substr($0, 1, 8) < oldest')
  newest="$(list_copies | grep -- '-nacht$' | tail -n 1 || true)"
  if [ -z "$newest" ] || [ "${newest%-nacht}" \< "$(date -u -d '36 hours ago' +%Y%m%d-%H%M%S)" ]; then die "de laatste nachtelijke back-up van de VPS is te oud: ${newest:-geen}"; fi
  # shellcheck disable=SC2029 # the fingerprint is of the copy here
  ssh "${KEY_OPTIONS[@]}" "$SSH_TARGET" "klaar $(sha256sum <"$KEY_DIR/app_key" | cut -d' ' -f1)" </dev/null \
    || die "de back-ups zijn er, maar de VPS keurt de kopie niet goed (zie hierboven); draai kopie-instellen opnieuw"
  log "kopie bij: $count nieuw, $(list_copies | wc -l) bewaard in $map, nieuwste $newest"
}

set_up_copies() {
  local map="${COPY_DIR:-$(copy_dir)}" public
  map="${map:-/var/lib/aquatechservice-kopie}"
  [[ "$map" =~ ^/[A-Za-z0-9._/-]+$ ]] || die "COPY_DIR ongeldig"
  for tool in rsync ssh-keygen flock systemctl; do command -v "$tool" >/dev/null 2>&1 || die "'$tool' ontbreekt op deze host"; done
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] sleutel maken, op de VPS toelaten voor alleen back-ups, en elke nacht ophalen naar $map"; return 0; fi
  remote bash -s -- "$UPDATE" <<'REMOTE' || die "de VPS is nog niet klaar voor kopieën (zie hierboven)"
grep -q -- '--send-back-ups' "$1" || { echo 'de versie op de VPS kent de kopieën nog niet; werk live eerst bij' >&2; exit 1; }
REMOTE
  confirm "de back-ups van live elke nacht op te halen naar $map op deze host"
  remote bash -s <<'REMOTE' || die "rsync installeren op de VPS is mislukt (zie hierboven); er is verder niets veranderd"
rsync --version >/dev/null 2>&1 || { export DEBIAN_FRONTEND=noninteractive; apt-get -qq update && apt-get -qq install --yes --no-install-recommends rsync >/dev/null && rsync --version >/dev/null; }
REMOTE
  install -d -m 0700 "$KEY_DIR"
  if [ ! -e "$map/.kopie" ]; then
    if [ -d "$map" ] && [ -n "$(ls -A "$map")" ]; then die "$map is niet leeg; kies een eigen map met COPY_DIR"; fi
    install -d -m 0700 "$map"; : >"$map/.kopie"
  fi
  [ -s "$KEY_DIR/sleutel" ] || ssh-keygen -q -t ed25519 -N '' -C aquatechservice-kopie -f "$KEY_DIR/sleutel"
  public="$(cut -d' ' -f1,2 "$KEY_DIR/sleutel.pub")"
  # `restrict`: no terminal, no tunnels. Whatever the key asks for, only 0008 --send-back-ups starts. Other keys stay as they are.
  remote bash -s -- "${SSH_TARGET%%@*}" "$UPDATE" "$public" <<'REMOTE' || die "de sleutel toelaten op de VPS is mislukt"
set -euo pipefail
home="$(getent passwd "$1" | cut -d: -f6)"; file="$home/.ssh/authorized_keys"
[ -d "$home" ] || exit 1
[ -d "$home/.ssh" ] || install -d -m 0700 -o "$1" -g "$(id -g "$1")" "$home/.ssh"
[ -e "$file" ] || install -m 0600 -o "$1" -g "$(id -g "$1")" /dev/null "$file"
tmp="$(mktemp "$file.XXXXXX")"
grep -v ' aquatechservice-kopie$' "$file" >"$tmp" || true
if [ -s "$tmp" ] && [ -n "$(tail -c 1 "$tmp")" ]; then echo >>"$tmp"; fi
if [ "$1" = root ]; then sudo=''; else sudo='sudo -n '; fi
printf 'restrict,command="%s%s --send-back-ups \\"$SSH_ORIGINAL_COMMAND\\"" %s aquatechservice-kopie\n' "$sudo" "$2" "$3" >>"$tmp"
chmod --reference="$file" "$tmp"; chown --reference="$file" "$tmp"; mv -f "$tmp" "$file"
REMOTE
  # Without this key the passwords in a back-up are lost. It stays out of the folder with the copies.
  (umask 077; remote cat "$SITE_DIR/secrets/app_key" </dev/null >"$KEY_DIR/.app_key"; [ -s "$KEY_DIR/.app_key" ]) || die "de sleutel van de site ophalen is mislukt"
  mv -f "$KEY_DIR/.app_key" "$KEY_DIR/app_key"
  printf '%s\n' "$map" >"$KEY_DIR/map"
  printf '%s\n' "$SSH_TARGET" >"$LIVE_FILE"; chmod 0600 "$LIVE_FILE"
  install_command
  cat >"$SYSTEMD_DIR/aquatechservice-kopie.service" <<UNIT
[Unit]
Description=aquatechservice.nl: fetch the back-ups of the live site
Wants=network-online.target
After=network-online.target
[Service]
Type=oneshot
ExecStart=$COMMAND kopie
TimeoutStartSec=7200
UNIT
  cat >"$SYSTEMD_DIR/aquatechservice-kopie.timer" <<UNIT
[Unit]
Description=aquatechservice.nl: fetch the back-ups of the live site every night
[Timer]
OnCalendar=*-*-* 05:30
RandomizedDelaySec=600
Persistent=true
[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload; systemctl enable --now aquatechservice-kopie.timer
  log "de eerste kopie ophalen"
  fetch_copies
  log "KLAAR: elke nacht om half zes haalt deze host de nieuwe back-ups op"
}

# For when the VPS or its disk is lost. The VPS gets the copy as a back-up of its own and puts it back with 0008, after a back-up of what it
# has. The key goes along: passwords and MFA in the database are encrypted with it.
send_copy() { # <back-up>
  local map old
  map="$(copy_dir)"
  if [[ ! "$1" =~ ^[0-9]{8}-[0-9]{6}-(nacht|hand)$ ]] || [ -z "$map" ] || [ ! -s "$map/$1/database.dump" ]; then
    die "geen kopie met de naam '$1'. Aanwezig: $([ -z "$map" ] || list_copies | tr '\n' ' ')"
  fi
  [ -s "$KEY_DIR/app_key" ] || die "$KEY_DIR/app_key ontbreekt"
  if [ "$DRY_RUN" = 1 ]; then log "[dry-run] kopie $1 en de sleutel naar $SSH_TARGET sturen en terugzetten"; return 0; fi
  remote test -s "$SITE_DIR/versie" </dev/null || die "de site staat nog niet op de VPS; draai dit script eerst zonder 'kopie-terugzetten'"
  confirm "alle inhoud en aanvragen op $SSH_TARGET te vervangen door de kopie $1"
  old="app_key.$(date -u +%Y%m%d-%H%M%S)"
  # shellcheck disable=SC2016 # expands on the VPS
  tar -cf - -C "$map" "$1" -C "$KEY_DIR" app_key \
    | remote bash -c 'set -e; umask 077; new="$1/.kopie"; rm -rf "$new"; mkdir "$new"
        tar -C "$new" --no-same-owner -xpf - "$2" app_key
        [ -z "$(find "$new" ! -type f ! -type d)" ] && [ -s "$new/$2/database.dump" ] && [ -s "$new/app_key" ] || { echo "onverwachte inhoud" >&2; rm -rf "$new"; exit 1; }
        install -d -m 0700 "$1/back-ups"; rm -rf "$1/back-ups/$2"; mv "$new/$2" "$1/back-ups/$2"
        cp -p "$1/secrets/app_key" "$1/secrets/$3"; chmod 0444 "$new/app_key"; mv -f "$new/app_key" "$1/secrets/app_key"
        rm -rf "$new"' bash "$SITE_DIR" "$1" "$old" \
    || die "versturen mislukt; de database op de VPS is niet veranderd"
  if ! remote bash "$UPDATE" --restore "$1" </dev/null; then
    remote mv -f "$SITE_DIR/secrets/$old" "$SITE_DIR/secrets/app_key" </dev/null || log "LET OP: zet op de VPS secrets/$old terug als secrets/app_key"
    die "terugzetten op de VPS mislukt; zie de regels hierboven. De vorige sleutel staat terug"
  fi
  log "KLAAR: de kopie $1 staat op $SSH_TARGET. Is het een nieuwe VPS, draai dan kopie-instellen opnieuw"
}

show_copies() {
  if [ -z "$(copy_dir)" ]; then log "LET OP: er is nog geen kopie van de back-ups buiten de VPS; draai kopie-instellen"; return 0; fi
  log "kopieën buiten de VPS: $(list_copies | wc -l) in $(copy_dir), nieuwste $(list_copies | tail -n 1 | grep . || echo geen)"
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
  status) remote bash "$UPDATE" --status </dev/null; [ "$LIVE" = 0 ] || show_copies; check_public; exit 0 ;;
  fetch) fetch_copies; exit 0 ;;
  fetch-setup) set_up_copies; exit 0 ;;
  send) send_copy "$VALUE"; exit 0 ;;
  check) remote bash "$UPDATE" --check </dev/null; exit 0 ;;
  backup | user | restore | empty)
    options=(); if [ "$DRY_RUN" = 1 ]; then options=(--dry-run); fi
    if [ "$ACTION" = restore ] && [ "$DRY_RUN" = 0 ]; then confirm "de database van de site te vervangen door $VALUE"; fi
    if [ "$ACTION" = empty ] && [ "$DRY_RUN" = 0 ]; then confirm "alle aanvragen, foto's, gebruikers, geheimen en back-ups van de testsite te verwijderen"; fi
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
