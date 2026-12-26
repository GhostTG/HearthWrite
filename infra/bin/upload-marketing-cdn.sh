#!/usr/bin/env bash
# Upload HearthWrite marketing binaries (assets/marketing/) to Cloudflare R2 or DigitalOcean Spaces.
# Usage:
#   CDN_BUCKET=hearthwrite-media CDN_ENDPOINT=https://<account>.r2.cloudflarestorage.com ./infra/bin/upload-marketing-cdn.sh [--dry-run]
#
# After verifying public HTTPS access, set HW_MARKETING_CDN_BASE_URL in wp-config.php (or option hw_marketing_cdn_base_url):
#   define('HW_MARKETING_CDN_BASE_URL', 'https://cdn.hearthwrite.com/marketing/');
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
SRC_DIR="${ROOT_DIR}/wp-content/themes/kadence-child/assets/marketing"
CDN_BUCKET="${CDN_BUCKET:-}"
CDN_PREFIX="${CDN_PREFIX:-marketing}"
CDN_ENDPOINT="${CDN_ENDPOINT:-}"
DRY_RUN=""

if [[ "${1:-}" == "--dry-run" ]]; then
  DRY_RUN="--dryrun"
fi

if [[ -z "${CDN_BUCKET}" || -z "${CDN_ENDPOINT}" ]]; then
  echo "ERROR: Set CDN_BUCKET and CDN_ENDPOINT before running." >&2
  echo "Example: CDN_BUCKET=hearthwrite-media CDN_ENDPOINT=https://<account>.r2.cloudflarestorage.com $0 --dry-run" >&2
  exit 1
fi

if [[ ! -d "${SRC_DIR}" ]]; then
  echo "ERROR: Source directory not found: ${SRC_DIR}" >&2
  exit 1
fi

if command -v aws >/dev/null 2>&1; then
  echo "Syncing ${SRC_DIR} -> s3://${CDN_BUCKET}/${CDN_PREFIX}/ via aws-cli..."
  aws s3 sync "${SRC_DIR}/" "s3://${CDN_BUCKET}/${CDN_PREFIX}/"     --endpoint-url "${CDN_ENDPOINT}"     --cache-control "public, max-age=31536000, immutable"     --acl public-read     ${DRY_RUN}
elif command -v rclone >/dev/null 2>&1; then
  RCLONE_DRY="${DRY_RUN:+--dry-run}"
  echo "Syncing ${SRC_DIR} -> r2:${CDN_BUCKET}/${CDN_PREFIX} via rclone..."
  rclone copy "${SRC_DIR}/" "r2:${CDN_BUCKET}/${CDN_PREFIX}" --progress ${RCLONE_DRY}
else
  echo "ERROR: Neither aws CLI nor rclone is installed." >&2
  exit 1
fi

echo "Done. Verify public URLs, then configure HW_MARKETING_CDN_BASE_URL in wp-config.php."
