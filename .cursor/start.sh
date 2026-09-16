#!/usr/bin/env bash
#
# Hearthwrite Cloud Agent — per-boot start.
#
# Reconciles the MariaDB daemon on each boot and waits until it accepts
# connections. The PHP dev server runs as a visible `terminals` process
# (see .cursor/environment.json) so its logs stay inspectable.
set -euo pipefail

log() { printf '\033[1;36m[start] %s\033[0m\n' "$*"; }

log "Starting MariaDB"
sudo service mariadb start >/dev/null 2>&1 || sudo service mysql start >/dev/null 2>&1 || true

for i in $(seq 1 30); do
  if sudo mariadb -e "SELECT 1" >/dev/null 2>&1; then
    log "MariaDB is accepting connections"
    exit 0
  fi
  sleep 1
done

log "MariaDB did not become ready in time" >&2
exit 1
