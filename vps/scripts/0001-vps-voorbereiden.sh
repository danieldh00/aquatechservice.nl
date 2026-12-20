#!/usr/bin/env bash
# VPS task 0001: prepare a fresh Debian/Ubuntu VPS (Docker, tools, firewall, timezone).
# Usage:      sudo ./0001-vps-voorbereiden.sh [--dry-run] [--no-firewall]
# Needs:      root, apt. Asks nothing.
# Idempotent: installs only what is missing; ufw rules are re-applied unchanged.
# Rollback:   `ufw disable`; remove packages by hand. Nothing else is changed.
# Firewall:   default deny incoming, allow the SSH port. The stack publishes no ports (Cloudflare tunnel).
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

FIREWALL=1
for a in "$@"; do
  case "$a" in
    --dry-run) DRY_RUN=1 ;;
    --no-firewall) FIREWALL=0 ;;
    *) die "onbekende optie: $a" ;;
  esac
done
[ "$DRY_RUN" = 1 ] || require_root
export DEBIAN_FRONTEND=noninteractive

log "pakketten bijwerken en installeren"
run apt-get update -qq
run apt-get install -y -qq ca-certificates curl git openssl unzip bzip2 xz-utils gzip rsync cron unattended-upgrades

if ! command -v docker >/dev/null 2>&1 || ! docker compose version >/dev/null 2>&1; then
  log "Docker installeren (distributiepakketten)"
  run apt-get install -y -qq docker.io
  run apt-get install -y -qq docker-compose-v2 || run apt-get install -y -qq docker-compose-plugin \
    || die "geen docker compose-plugin beschikbaar in apt; installeer de officiële Docker-repository (docs.docker.com/engine/install)"
fi
run systemctl enable --now docker

log "tijdzone Europe/Amsterdam"
run timedatectl set-timezone Europe/Amsterdam

if [ "$FIREWALL" = 1 ]; then
  ssh_port="$(sshd -T 2>/dev/null | awk '$1=="port" {print $2; exit}')" || true
  ssh_port="${ssh_port:-22}"
  log "firewall: alleen SSH (poort $ssh_port) binnen"
  run apt-get install -y -qq ufw
  run ufw default deny incoming
  run ufw default allow outgoing
  run ufw allow "${ssh_port}/tcp"
  run ufw --force enable
fi

log "klaar; volgende stap: 0002-stack-aanmaken.sh"
