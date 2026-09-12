#!/usr/bin/env bash
# Ping WP-Cron on a schedule (crontab every 5–15 minutes).
# Example crontab:
#   */5 * * * * /path/to/WordPressWebsite/infra/bin/hw-cron-ping.sh
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
BASE_URL="${HW_BASE_URL:-}"
if [[ -z "$BASE_URL" && -f "$ROOT/infra/config/urls.local.json" ]]; then
  BASE_URL="$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["base_url"] ?? "";' "$ROOT/infra/config/urls.local.json")"
fi
BASE_URL="${BASE_URL:-http://localhost/WordPressWebsite}"
BASE_URL="${BASE_URL%/}"
URL="${BASE_URL}/wp-cron.php?doing_wp_cron=1"
echo "Pinging ${URL}"
curl -fsS -m 120 "$URL" >/dev/null
echo "OK"
