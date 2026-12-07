#!/usr/bin/env bash
set -euo pipefail

# Run on the VPS as root (or with sudo) after cloning/pulling dtm_isp from GitHub.
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

install -m 0755 "$ROOT_DIR/mysql-backend-watchdog.sh" /usr/local/sbin/mysql-backend-watchdog.sh
install -m 0644 "$ROOT_DIR/mysql-backend-watchdog.service" /etc/systemd/system/mysql-backend-watchdog.service
install -m 0644 "$ROOT_DIR/mysql-backend-watchdog.timer" /etc/systemd/system/mysql-backend-watchdog.timer

systemctl daemon-reload
systemctl enable --now mysql-backend-watchdog.timer
systemctl start mysql-backend-watchdog.service || true

echo "Watchdog installed."
systemctl list-timers mysql-backend-watchdog.timer --no-pager