#!/usr/bin/env bash
# VPS task 0007: the new site in a VM of its own on the Proxmox host. This is the one command that sets everything up.
# Runs as root ON THE PROXMOX HOST and needs no other file of this repository. It creates the VM (Debian 13), waits for the
# guest agent, asks for the token of the Cloudflare tunnel and starts 0008 inside the VM: Docker, PostgreSQL, the site, the
# tunnel and a timer that installs every new version of the branch.
# Usage:      bash 0007-proxmox-site-vm.sh [--dry-run] [--yes] [--token] [status|controleren|bijwerken]
#               --dry-run  check the host and show the plan; changes nothing
#               --yes      no question before creating the VM
#               --token    ask for the tunnel token again (a new tunnel)
#               status       show the VM and the site; changes nothing (also --status)
#               controleren  look whether there is a new version; installs nothing
#               bijwerken    install the newest version now, instead of waiting for the timer in the VM
#             It puts a copy of itself on the host, so afterwards `aquatechservice-site controleren` is enough. That copy never
#             changes by itself: new code only reaches the VM, not the host.
# Settings:   environment, all optional: SITE_HOST, SITE_BRANCH, SITE_VM_NAME, SITE_VMID, SITE_STORAGE, SITE_BRIDGE, SITE_VLAN,
#             SITE_MEMORY_MB (2048), SITE_CORES (2), SITE_DISK_GB (30), TUNNEL_TOKEN_FILE (instead of the question).
#             Storage, bridge and VLAN follow the VM apps01 when it exists, otherwise local-lvm and vmbr0.
# Existing:   only the VM with this name AND the tag `aquatechservice` is ever touched. On the host itself: the command above, a
#             cloud-init file, a firewall file for this VM, and the content type `snippets` on storage `local` when that is off.
# Idempotent: yes; with the VM there it goes on where it stopped and installs the newest version.
# Undo:       qm stop <id> && qm destroy <id> --purge; delete the tunnel in Cloudflare.
set -euo pipefail

REPO_URL="https://github.com/danieldh00/aquatechservice.nl.git"
SITE_HOST="${SITE_HOST:-aquatechservice.den-hollander.com}"
BRANCH="${SITE_BRANCH:-main}"
NAME="${SITE_VM_NAME:-aquatechservice01}"
MEMORY_MB="${SITE_MEMORY_MB:-2048}"
CORES="${SITE_CORES:-2}"
DISK_GB="${SITE_DISK_GB:-30}"
SNIPPET_STORAGE="${SITE_SNIPPET_STORAGE:-local}"
SNIPPET_DIR="${SITE_SNIPPET_DIR:-/var/lib/vz/snippets}"
FW_DIR="${SITE_FW_DIR:-/etc/pve/firewall}"
IMAGE_BASE="${SITE_IMAGE_BASE:-https://cloud.debian.org/images/cloud/trixie/latest}"
IMAGE_FILE="debian-13-genericcloud-amd64.qcow2"
TAG="aquatechservice"
COMMAND="${SITE_COMMAND:-/usr/local/sbin/aquatechservice-site}"
GUEST_DIR="/opt/aquatechservice-site"
WAIT_STEP="${SITE_WAIT_STEP:-10}"
CREATED=0 VMID='' STORAGE='' BRIDGE='' VLAN=''

log() { printf '[%s] %s\n' "$(date '+%H:%M:%S')" "$*"; }
die() { log "FOUT: $*" >&2; exit 1; }

DRY_RUN=0 YES="${YES:-0}" ACTION=install NEW_TOKEN=0
for argument in "$@"; do
  case "$argument" in
    --dry-run) DRY_RUN=1 ;;
    --yes) YES=1 ;;
    status | --status) ACTION=status ;;
    controleren) ACTION=check ;;
    bijwerken) ACTION=update ;;
    --token) NEW_TOKEN=1 ;;
    *) die "onbekende optie: $argument (gebruik status, controleren, bijwerken, --dry-run, --yes of --token)" ;;
  esac
done

[ "$(id -u)" = 0 ] || die "draai als root op de Proxmox-host"
for tool in qm pvesm pvesh curl perl sha512sum base64; do command -v "$tool" >/dev/null 2>&1 || die "'$tool' ontbreekt: dit draait op de Proxmox-host"; done
[[ "$SITE_HOST" =~ ^[a-z0-9][a-z0-9.-]+$ ]] || die "SITE_HOST ongeldig"
[[ "$BRANCH" =~ ^[A-Za-z0-9][A-Za-z0-9._/-]*$ ]] || die "SITE_BRANCH ongeldig"
[[ "$NAME" =~ ^[A-Za-z0-9][A-Za-z0-9-]*$ ]] || die "SITE_VM_NAME ongeldig"
for value in "$MEMORY_MB" "$CORES" "$DISK_GB"; do [[ "$value" =~ ^[0-9]+$ ]] || die "SITE_MEMORY_MB, SITE_CORES en SITE_DISK_GB zijn getallen"; done

# ---------- the VM from the host ----------
# Runs a bash script (stdin) as root in the VM through the guest agent: no SSH, no password. Prints its output.
guest() {
  local answer
  answer="$(qm guest exec "$VMID" --pass-stdin 1 --timeout 60 -- bash -s)" || return 125
  perl -MJSON::PP -e 'local $/; my $r = decode_json(<STDIN>); binmode STDOUT, ":utf8"; binmode STDERR, ":utf8";
    print $r->{"out-data"} // ""; print STDERR $r->{"err-data"} // ""; exit($r->{exited} ? ($r->{exitcode} // 1) : 124);' <<<"$answer"
}
guest_file() { # <path>: stdin becomes this file, in a folder only root can open
  local answer
  # shellcheck disable=SC2016 # expands in the VM
  answer="$(qm guest exec "$VMID" --pass-stdin 1 --timeout 60 -- bash -c 'install -d -m 0700 "${1%/*}" && cat >"$1.nieuw" && chmod 0444 "$1.nieuw" && mv -f "$1.nieuw" "$1"' bash "$1")" || return 1
  perl -MJSON::PP -e 'local $/; exit(decode_json(<STDIN>)->{exitcode} // 1)' <<<"$answer"
}

find_vm() {
  local id
  id="$(qm list | awk -v n="$NAME" 'NR > 1 && $2 == n { print $1 }')"
  [ -n "$id" ] || return 1
  [[ "$id" =~ ^[0-9]+$ ]] || die "er zijn meer VM's met de naam $NAME"
  qm config "$id" | grep -qE "^tags: (.*;)?$TAG(;|\$)" || die "VM $id heet al $NAME, maar is niet door dit script gemaakt; er wordt niets aangepast. Kies een andere naam met SITE_VM_NAME"
  VMID="$id"
}

# ---------- creating the VM ----------
choose_settings() {
  local apps net0 storages free
  VMID="${SITE_VMID:-$(pvesh get /cluster/nextid --output-format json | tr -d '"')}"
  [[ "$VMID" =~ ^[0-9]{3,9}$ ]] || die "geen geldig VM-id"
  if qm status "$VMID" >/dev/null 2>&1; then die "VM-id $VMID bestaat al"; fi

  # The network and storage that already work for the VM of the Hub; that VM is only read.
  apps="$(qm list | awk 'NR > 1 && $2 == "apps01" { print $1; exit }')"
  net0=''; STORAGE="${SITE_STORAGE:-}"
  if [ -n "$apps" ]; then
    net0="$(qm config "$apps" | sed -n 's/^net0: //p')"
    [ -n "$STORAGE" ] || STORAGE="$(qm config "$apps" | sed -nE 's/^(scsi0|virtio0): ([^:]+):.*/\2/p' | head -n1)"
  fi
  BRIDGE="${SITE_BRIDGE:-$(sed -nE 's/.*bridge=([^,]+).*/\1/p' <<<"$net0")}"; BRIDGE="${BRIDGE:-vmbr0}"
  VLAN="${SITE_VLAN:-$(sed -nE 's/.*,tag=([0-9]+).*/\1/p' <<<"$net0")}"
  STORAGE="${STORAGE:-local-lvm}"
  [[ "$BRIDGE" =~ ^[A-Za-z0-9_.-]+$ ]] || die "SITE_BRIDGE ongeldig"
  [[ "$VLAN" =~ ^[0-9]*$ ]] || die "SITE_VLAN ongeldig"

  storages="$(pvesm status --content images)"
  free="$(awk -v s="$STORAGE" '$1 == s && $3 == "active" { print int($6 / 1048576) }' <<<"$storages")"
  [ -n "$free" ] || { printf '%s\n' "$storages" >&2; die "opslag $STORAGE is er niet voor VM-schijven; kies er een uit de lijst met SITE_STORAGE"; }
  # A full pool stops every VM on it, so keep some space.
  [ "$free" -ge $((DISK_GB + 10)) ] || die "opslag $STORAGE heeft $free GB vrij, nodig is $((DISK_GB + 10)) GB (schijf + 10 GB marge)"
  free="$(awk '/^MemAvailable:/ { print int($2 / 1024) }' "${SITE_MEMINFO:-/proc/meminfo}")"
  [ "$free" -ge $((MEMORY_MB + 1024)) ] || die "de host heeft $free MB geheugen beschikbaar, nodig is $((MEMORY_MB + 1024)) MB (VM + 1 GB marge). Maak eerst geheugen vrij; apps01 mag er geen last van krijgen"
}

snippets_on() { pvesh get "/storage/$SNIPPET_STORAGE" --output-format json | perl -MJSON::PP -e 'local $/; print decode_json(<STDIN>)->{content} // ""'; }

show_plan() {
  local content; content="$(snippets_on)"
  cat <<PLAN

Nieuwe VM:   $NAME (id $VMID), Debian 13, $CORES vCPU, $MEMORY_MB MB geheugen, $DISK_GB GB schijf op $STORAGE
Netwerk:     $BRIDGE${VLAN:+, VLAN $VLAN}, DHCP; van buiten alleen via een eigen Cloudflare-tunnel
In de VM:    Docker met losse containers voor PostgreSQL, PHP, SSR, nginx en de tunnel
Site:        https://$SITE_HOST, volgt branch $BRANCH (elk kwartier), niet voor zoekmachines
Op de host:  het commando $(basename "$COMMAND"), $SNIPPET_DIR/$NAME.yaml en $FW_DIR/$VMID.fw$([[ ",$content," == *,snippets,* ]] || printf '; inhoudstype snippets aan op opslag %s' "$SNIPPET_STORAGE")
Bestaande VM's, containers en tunnels blijven ongemoeid.

PLAN
}

confirm() {
  local answer=''
  [ "$YES" != 1 ] || return 0
  printf "Typ 'ja' om de VM te maken: " >&2
  { read -r answer </dev/tty; } 2>/dev/null || die "geen terminal om te bevestigen; gebruik --yes"
  [ "$answer" = ja ] || { echo "Afgebroken; er is niets veranderd."; exit 0; }
}

# A file of somebody else with that name stays.
install_command() {
  if [ ! -f "$0" ] || [ "$0" -ef "$COMMAND" ]; then return 0; fi
  if [ -e "$COMMAND" ] && ! grep -q '^# VPS task 0007:' "$COMMAND"; then log "LET OP: $COMMAND bestaat al en is niet van dit script; niet vervangen"; return 0; fi
  install -m 0755 "$0" "$COMMAND"
  log "voortaan op deze host: $(basename "$COMMAND") status, controleren of bijwerken"
}

create_vm() {
  local content net
  WORK="$(mktemp -d /var/tmp/aquatechservice.XXXXXX)"; trap 'rm -rf "$WORK"' EXIT
  log "Debian-image ophalen en controleren"
  curl -fsSL -m 1200 "$IMAGE_BASE/$IMAGE_FILE" -o "$WORK/$IMAGE_FILE" || die "image ophalen mislukt"
  curl -fsSL -m 60 "$IMAGE_BASE/SHA512SUMS" -o "$WORK/SHA512SUMS" || die "SHA512SUMS ophalen mislukt"
  (cd "$WORK" && grep "  $IMAGE_FILE\$" SHA512SUMS | sha512sum -c --status -) || die "de controlesom van het image klopt niet"

  content="$(snippets_on)"
  if [[ ",$content," != *,snippets,* ]]; then
    log "inhoudstype snippets aanzetten op opslag $SNIPPET_STORAGE"
    pvesm set "$SNIPPET_STORAGE" --content "${content:+$content,}snippets"
  fi
  install -d "$SNIPPET_DIR"
  # Only the guest agent; the rest goes through it. No login user, no password and nothing secret in this file.
  cat >"$SNIPPET_DIR/$NAME.yaml" <<YAML
#cloud-config
hostname: $NAME
users: []
ssh_pwauth: false
timezone: Europe/Amsterdam
package_update: true
packages: [qemu-guest-agent, unattended-upgrades]
runcmd:
  - [systemctl, start, qemu-guest-agent]
YAML

  # Nothing comes in. Out: the internet and DNS, not the home network; the site is public, so it must not lead there.
  {
    printf '[OPTIONS]\nenable: 1\ndhcp: 1\npolicy_in: DROP\npolicy_out: ACCEPT\n\n[RULES]\n'
    printf 'OUT ACCEPT -p udp -dport 53\nOUT ACCEPT -p tcp -dport 53\n'
    for net in 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16 100.64.0.0/10 169.254.0.0/16; do printf 'OUT DROP -dest %s\n' "$net"; done
    for net in 2000::/3 fe80::/10 fc00::/7; do printf 'OUT REJECT -dest %s\n' "$net"; done
  } >"$FW_DIR/$VMID.fw"
  grep -q '^enable: 1' "$FW_DIR/cluster.fw" 2>/dev/null \
    || log "LET OP: de cluster-firewall staat uit, dus de VM kan bij je thuisnetwerk (Datacenter > Firewall > Options)"

  log "VM $VMID maken"
  # The cloud-init drive is on scsi: the kernel of this image has no driver for ide.
  qm create "$VMID" --name "$NAME" --tags "$TAG" --description "New aquatechservice.nl site (vps/scripts/0007-proxmox-site-vm.sh)" \
    --ostype l26 --cpu host --cores "$CORES" --memory "$MEMORY_MB" --agent enabled=1 --onboot 1 \
    --net0 "virtio,bridge=$BRIDGE,firewall=1${VLAN:+,tag=$VLAN}" --serial0 socket --vga serial0 \
    --scsihw virtio-scsi-pci --scsi0 "$STORAGE:0,import-from=$WORK/$IMAGE_FILE,discard=on" --scsi1 "$STORAGE:cloudinit" \
    --boot order=scsi0 --ipconfig0 ip=dhcp --cicustom "user=$SNIPPET_STORAGE:snippets/$NAME.yaml" >/dev/null
  qm disk resize "$VMID" scsi0 "${DISK_GB}G" >/dev/null \
    || { qm destroy "$VMID" --purge >/dev/null; die "schijf vergroten mislukt; de half gemaakte VM $VMID is verwijderd"; }
}

wait_for_agent() {
  local _
  if ! qm status "$VMID" | grep -q running; then log "VM $VMID starten"; qm start "$VMID" >/dev/null; fi
  for _ in $(seq 1 90); do
    if qm guest cmd "$VMID" ping >/dev/null 2>&1; then return 0; fi
    sleep "$WAIT_STEP"
  done
  die "VM $VMID antwoordt niet na een kwartier. Kijk met 'qm terminal $VMID' of hij internet en een IP-adres heeft, en draai dit commando opnieuw"
}

# ---------- the site in the VM ----------
# Asked before the VM is made, so nobody has to wait for the question.
TOKEN=''
read_token() {
  if [ -n "${TUNNEL_TOKEN_FILE:-}" ]; then TOKEN="$(tr -d '[:space:]' <"$TUNNEL_TOKEN_FILE")"
  else
    printf 'Token van de NIEUWE Cloudflare-tunnel (niet die van apps01; Enter = later; je ziet niets tijdens het plakken): ' >&2
    { read -rs TOKEN </dev/tty; } 2>/dev/null || true; echo >&2
  fi
  if [ -z "$TOKEN" ]; then log "geen token: de site is straks nog niet van buiten bereikbaar; draai dit commando later opnieuw"; return 0; fi
  # Cloudflare shows the token at the end of an install command; with the whole line pasted only the token counts.
  if [[ "$TOKEN" =~ (eyJ[A-Za-z0-9+/=_-]{50,})$ ]]; then TOKEN="${BASH_REMATCH[1]}"; else TOKEN=''; fi
  grep -qs '"t":"' <<<"$(base64 -d <<<"$TOKEN" 2>/dev/null | tr -d '\0' || true)" || die "dat is geen geldig tunnel-token (het begint met eyJ); er is niets veranderd"
}
send_token() {
  [ -n "$TOKEN" ] || return 0
  printf '%s' "$TOKEN" | guest_file "$GUEST_DIR/secrets/tunnel_token" || die "token opslaan in de VM mislukt"
  log "tunnel-token opgeslagen in de VM"
}

# As a systemd unit, because it takes longer than the guest agent waits.
start_install() {
  guest <<GUEST || die "de installatie in de VM start niet"
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive
if ! command -v git >/dev/null || ! command -v curl >/dev/null; then systemctl is-active --quiet site-git || systemd-run --quiet --collect --unit site-git bash -c 'apt-get -o DPkg::Lock::Timeout=600 update -q && apt-get -o DPkg::Lock::Timeout=600 install -y -q git curl ca-certificates'; fi
state="\$(systemctl show -p ActiveState --value site-installeren)"
[ "\$state" != activating ] || exit 0
systemctl reset-failed site-installeren 2>/dev/null || true
# Asking for it by hand means trying again, also a version that failed before.
rm -f /run/site-installeren.klaar $GUEST_DIR/mislukt
date '+%F %T' >/run/site-installeren.begin
systemd-run --quiet --unit site-installeren --property Type=oneshot --no-block --expand-environment=no --setenv HOME=/root --setenv APP_URL=https://$SITE_HOST --setenv BRANCH=$BRANCH bash -c '
  set -e
  for _ in \$(seq 1 120); do command -v git >/dev/null && command -v curl >/dev/null && break; sleep 5; done
  install -d $GUEST_DIR
  [ -d $GUEST_DIR/repo/.git ] || { rm -rf $GUEST_DIR/repo; git clone --quiet --depth 1 --branch $BRANCH $REPO_URL $GUEST_DIR/repo; }
  $GUEST_DIR/repo/vps/scripts/0008-nieuwe-site-bijwerken.sh
  touch /run/site-installeren.klaar'
GUEST
}

wait_for_install() {
  local state='' _ line shown=''
  log "de nieuwste versie installeren in de VM (de eerste keer een minuut of tien)"
  for _ in $(seq 1 360); do
    # The first word is the state; then the last message of 0008.
    state="$(guest <<<'if [ -e /run/site-installeren.klaar ]; then echo klaar; elif systemctl is-failed --quiet site-installeren; then echo mislukt; else echo bezig; fi; journalctl -q -u site-installeren --since "$(cat /run/site-installeren.begin)" -o cat | grep "^\[20" | tail -n 1' 2>/dev/null || true)"
    line="$(sed -n '2s/^\[[^]]*\] //p' <<<"$state")"
    if [ -n "$line" ] && [ "$line" != "$shown" ]; then log "VM: $line"; shown="$line"; fi
    case "$state" in
      klaar*) return 0 ;;
      mislukt*)
        guest <<<'journalctl -q -u site-installeren -o cat -n 40 | cut -c1-300' || true
        die "de installatie in de VM is mislukt; zie de regels hierboven. Opnieuw proberen: hetzelfde commando" ;;
    esac
    sleep "$WAIT_STEP"
  done
  die "de installatie is na een uur nog niet klaar; kijk met --status"
}

check_public() {
  local headers
  headers="$(curl -sS -m 20 -o /dev/null -D - "https://$SITE_HOST/" 2>/dev/null || true)"
  if grep -qE '^HTTP/[0-9.]+ 200' <<<"$headers" && grep -qi '^x-robots-tag: noindex' <<<"$headers"; then
    log "KLAAR: https://$SITE_HOST werkt en is afgeschermd voor zoekmachines"
  else
    log "De site draait in VM $VMID, maar https://$SITE_HOST antwoordt nog niet goed ($(head -n1 <<<"${headers:-geen antwoord}" | tr -d '\r')). Controleer in Cloudflare bij de tunnel: $SITE_HOST -> http://web:8080"
  fi
}

# ---------- main ----------
if [ "$ACTION" = status ]; then
  find_vm || die "VM $NAME bestaat nog niet"
  qm status "$VMID"
  guest <<<"$GUEST_DIR/repo/vps/scripts/0008-nieuwe-site-bijwerken.sh --status"
  check_public
  exit 0
fi
if [ "$ACTION" = check ]; then
  find_vm || die "VM $NAME bestaat nog niet"
  guest <<<"$GUEST_DIR/repo/vps/scripts/0008-nieuwe-site-bijwerken.sh --check"
  exit 0
fi
if find_vm; then
  log "VM $VMID ($NAME) bestaat al: alleen de site bijwerken"
  [ "$DRY_RUN" = 0 ] || { log "[dry-run] starten als hij uit staat, token vragen als dat ontbreekt, nieuwste versie van $BRANCH installeren"; exit 0; }
elif [ "$ACTION" = update ]; then die "VM $NAME bestaat nog niet; draai dit script eerst zonder 'bijwerken'"
else
  choose_settings
  show_plan
  [ "$DRY_RUN" = 0 ] || { log "[dry-run] er is niets veranderd"; exit 0; }
  confirm
  read_token
  create_vm
  CREATED=1
fi
install_command
wait_for_agent
if [ "$ACTION" = install ] && [ -z "$TOKEN" ] && [ "$CREATED" = 0 ]; then
  if [ "$NEW_TOKEN" = 1 ] || ! guest <<<"test -s $GUEST_DIR/secrets/tunnel_token"; then read_token; fi
fi
send_token
start_install
wait_for_install
check_public
