#!/usr/bin/env bash
# VPS task 0006: install a systemd timer that runs back-up.sh every night at 02:30.
# Usage:      sudo ./0006-back-up-plannen.sh [--dry-run] [--remove]
# Idempotent: rewrites the two unit files and enables the timer; --remove disables and deletes them.
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

REMOVE=0
for a in "$@"; do
  case "$a" in --dry-run) DRY_RUN=1 ;; --remove) REMOVE=1 ;; *) die "onbekende optie: $a" ;; esac
done
[ "$DRY_RUN" = 1 ] || require_root
unit=/etc/systemd/system
if [ "$REMOVE" = 1 ]; then
  run systemctl disable --now aquatechservice-back-up.timer
  run rm -f "$unit/aquatechservice-back-up.service" "$unit/aquatechservice-back-up.timer"
  run systemctl daemon-reload; exit 0
fi
if [ "$DRY_RUN" = 1 ]; then log "[dry-run] units schrijven naar $unit en timer activeren"; exit 0; fi
cat >"$unit/aquatechservice-back-up.service" <<UNIT
[Unit]
Description=Aquatech Service back-up (databases en sites)
[Service]
Type=oneshot
Environment=STACK_DIR=$STACK_DIR
ExecStart=$VPS_DIR/scripts/back-up.sh
UNIT
cat >"$unit/aquatechservice-back-up.timer" <<UNIT
[Unit]
Description=Aquatech Service back-up, nachtelijk
[Timer]
OnCalendar=*-*-* 02:30:00
Persistent=true
RandomizedDelaySec=300
[Install]
WantedBy=timers.target
UNIT
systemctl daemon-reload
systemctl enable --now aquatechservice-back-up.timer
log "timer actief: $(systemctl list-timers aquatechservice-back-up.timer --no-pager | sed -n 2p)"
