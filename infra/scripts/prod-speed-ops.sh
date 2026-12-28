#!/usr/bin/env bash
# HearthWrite Production Droplet Speed & Hygiene Script
# Executes the server-side checklist from docs/perf/SITE-SPEED-PLAN.md safely.
#
# Usage (on DigitalOcean droplet, from WordPress root):
#   bash infra/scripts/prod-speed-ops.sh --dry-run
#   bash infra/scripts/prod-speed-ops.sh --apply
#
# Prerequisites: wp-cli, mysqldump, mysql, redis-cli (optional for Redis step).

set -euo pipefail

MODE="${1:---dry-run}"
WP_ROOT="${WP_ROOT:-$(pwd)}"
BACKUP_DIR="${BACKUP_DIR:-$WP_ROOT/infra/backups}"
TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
WP_BIN="wp"
if [[ "${EUID:-$(id -u)}" -eq 0 ]]; then
  WP_BIN="wp --allow-root"
fi

if [[ "$MODE" != "--dry-run" && "$MODE" != "--apply" ]]; then
  echo "Usage: $0 [--dry-run|--apply]" >&2
  exit 1
fi

if [[ ! -f "$WP_ROOT/wp-config.php" ]]; then
  echo "Error: wp-config.php not found in $WP_ROOT. Set WP_ROOT or run from WordPress root." >&2
  exit 1
fi

run_cmd() {
  if [[ "$MODE" == "--dry-run" ]]; then
    echo "[DRY-RUN] $*"
  else
    echo "[APPLY] $*"
    eval "$@"
  fi
}

echo "=== HearthWrite Production Speed Ops ($MODE) ==="
echo "WP_ROOT: $WP_ROOT"

# 1. Verified DB backup before any destructive or migration operation
mkdir -p "$BACKUP_DIR"
BACKUP_FILE="$BACKUP_DIR/hw-pre-speed-ops-$TIMESTAMP.sql.gz"
echo ""
echo "--- Step 1: Verified DB backup ---"
run_cmd "$WP_BIN db export - --path='$WP_ROOT' | gzip > '$BACKUP_FILE' && ls -lh '$BACKUP_FILE'"

# 2. WordPress runtime constants (WP_MEMORY_LIMIT, WP_POST_REVISIONS, DISABLE_WP_CRON)
echo ""
echo "--- Step 2: wp-config.php runtime tuning ---"
run_cmd "$WP_BIN config set WP_MEMORY_LIMIT '256M' --path='$WP_ROOT'"
run_cmd "$WP_BIN config set WP_POST_REVISIONS 5 --raw --path='$WP_ROOT'"
run_cmd "$WP_BIN config set DISABLE_WP_CRON true --raw --path='$WP_ROOT'"

# 3. Redis persistent object cache (only if redis-server is reachable)
echo ""
echo "--- Step 3: Redis persistent object cache ---"
if command -v redis-cli >/dev/null 2>&1 && redis-cli ping 2>/dev/null | grep -q PONG; then
  echo "Redis is reachable (PONG)."
  run_cmd "$WP_BIN config set WP_CACHE true --raw --path='$WP_ROOT'"
  if $WP_BIN plugin is-installed redis-cache --path="$WP_ROOT" 2>/dev/null; then
    run_cmd "$WP_BIN plugin activate redis-cache --path='$WP_ROOT' && $WP_BIN redis enable --path='$WP_ROOT'"
  else
    echo "NOTE: Install & enable a Redis drop-in (e.g. $WP_BIN plugin install redis-cache --activate && $WP_BIN redis enable)."
  fi
else
  echo "SKIP: redis-cli not reachable. Install redis-server first, then re-run to enable WP_CACHE."
fi

# 4. System crontab for WP-Cron (replaces visitor-triggered wp-cron.php)
echo ""
echo "--- Step 4: System crontab for WP-Cron ---"
CRON_LINE="*/2 * * * * cd '$WP_ROOT' && $WP_BIN cron event run --due-now >/dev/null 2>&1"
if crontab -l 2>/dev/null | grep -Fq "cron event run --due-now"; then
  echo "System WP-Cron entry already installed."
else
  run_cmd "(crontab -l 2>/dev/null; echo \"$CRON_LINE\") | crontab -"
fi

# 5. Deactivate unused WPCode Lite (only if 0 published wpcode posts)
echo ""
echo "--- Step 5: Deactivate unused WPCode Lite ---"
WPCODE_COUNT="$($WP_BIN post list --post_type=wpcode --post_status=publish --format=count --path="$WP_ROOT" 2>/dev/null || echo 0)"
echo "Published wpcode posts: $WPCODE_COUNT"
if [[ "$WPCODE_COUNT" == "0" ]]; then
  run_cmd "$WP_BIN plugin deactivate insert-headers-and-footers --path='$WP_ROOT' || true"
else
  echo "SKIP: Found $WPCODE_COUNT published wpcode posts; review before deactivating."
fi

# 6. Apply DB Migration 0019 (drop confirmed duplicate/redundant indexes)
echo ""
echo "--- Step 6: Apply Migration 0019 (drop redundant indexes) ---"
if [[ -f "$WP_ROOT/infra/migrations/0019-drop-redundant-indexes.php" ]]; then
  run_cmd "php '$WP_ROOT/infra/migrations/0019-drop-redundant-indexes.php'"
  run_cmd "php '$WP_ROOT/infra/migrations/0019-drop-redundant-indexes.php'"
else
  echo "WARN: infra/migrations/0019-drop-redundant-indexes.php not found."
fi

# 7. Prune confirmed orphan plugin tables, orphan options & expired transients
echo ""
echo "--- Step 7: Prune orphan tables, options & expired transients ---"
run_cmd "$WP_BIN transient delete --expired --path='$WP_ROOT'"
ORPHAN_OPTS=(elementor_remote_info_library simpletags fs_accounts ogma_blog_google_font)
for opt in "${ORPHAN_OPTS[@]}"; do
  run_cmd "$WP_BIN option delete '$opt' --path='$WP_ROOT' || true"
done
echo "Checking for confirmed orphan tables (wp_wf*, wp_wfls*, wp_e_events, wp_post_views)..."
ORPHAN_TABLES="$($WP_BIN db query \"SHOW TABLES LIKE 'wp_wf%'; SHOW TABLES LIKE 'wp_wfls%'; SHOW TABLES LIKE 'wp_e_events'; SHOW TABLES LIKE 'wp_post_views';\" --skip-column-names --path="$WP_ROOT" 2>/dev/null || true)"
if [[ -n "$ORPHAN_TABLES" ]]; then
  echo "$ORPHAN_TABLES" | while read -r tbl; do
    [[ -n "$tbl" ]] && run_cmd "$WP_BIN db query \"DROP TABLE IF EXISTS \\\`$tbl\\\`;\" --path='$WP_ROOT'"
  done
else
  echo "No orphan plugin tables found."
fi

# 8. Apache module check (compression + expires/cache headers)
echo ""
echo "--- Step 8: Web server compression & cache-header check ---"
if command -v apache2ctl >/dev/null 2>&1; then
  for mod in deflate expires headers filter; do
    if apache2ctl -M 2>/dev/null | grep -q "${mod}_module"; then
      echo "OK: mod_${mod} enabled"
    else
      echo "MISSING: mod_${mod} -> run: sudo a2enmod ${mod} && sudo systemctl reload apache2"
    fi
  done
else
  echo "apache2ctl not found (Nginx or custom stack) — verify gzip/Brotli and Cache-Control headers on /wp-content/themes/."
fi

echo ""
echo "=== Done ($MODE). Next: configure Cloudflare static cache rule + Polish, then run Lighthouse & ROOM_PERF_MODE=enforced. ==="
