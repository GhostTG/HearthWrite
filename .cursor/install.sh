#!/usr/bin/env bash
#
# Hearthwrite Cloud Agent — environment install (idempotent).
#
# Brings up a full local WordPress stack for the Kadence-child Hearthwrite theme:
#   PHP 8.2, MariaDB, WordPress core, parent Kadence theme, Pods + WPCode plugins,
#   the child theme (from this repo), and a small demo content seed.
#
# WordPress core, plugins, parent theme, wp-config.php, and uploads are gitignored
# (see .gitignore) — this script installs them into the repo root at setup time.
#
# Safe to re-run: every step is guarded so a warm snapshot re-runs quickly.
set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$REPO"

DB_NAME="hearthwrite"
DB_USER="hw"
DB_PASS="hearthwrite"          # local dev-only DB credential
DB_HOST="127.0.0.1"            # TCP (avoids unix-socket path ambiguity across bases)
SITE_URL="http://localhost:8080"
WPCLI="wp --allow-root --path=${REPO}"

log() { printf '\n\033[1;36m[install] %s\033[0m\n' "$*"; }

# Start MariaDB and block until it accepts connections (root via socket).
# Returns non-zero if the daemon never becomes ready.
hw_start_mariadb() {
  sudo install -d -o mysql -g mysql /run/mysqld 2>/dev/null || true
  sudo service mariadb start >/dev/null 2>&1 || sudo service mysql start >/dev/null 2>&1 || true
  local i
  for i in $(seq 1 60); do
    if sudo mariadb -e "SELECT 1" >/dev/null 2>&1; then return 0; fi
    sleep 1
  done
  return 1
}

# ---------------------------------------------------------------------------
# 1. System packages (PHP 8.2 + extensions, MariaDB). Guarded on php version.
# ---------------------------------------------------------------------------
need_php() { ! command -v php >/dev/null 2>&1 || ! php -v 2>/dev/null | grep -q 'PHP 8.2'; }
if need_php; then
  log "Installing PHP 8.2 + MariaDB via apt"
  export DEBIAN_FRONTEND=noninteractive
  sudo add-apt-repository -y ppa:ondrej/php >/dev/null 2>&1 || true
  sudo apt-get update -qq
  sudo apt-get install -y -qq \
    php8.2-cli php8.2-mysql php8.2-gd php8.2-curl php8.2-mbstring php8.2-xml \
    php8.2-zip php8.2-intl php8.2-bcmath php8.2-imagick php8.2-soap \
    mariadb-server mariadb-client
  sudo update-alternatives --install /usr/bin/php php /usr/bin/php8.2 82 >/dev/null 2>&1 || true
else
  log "PHP 8.2 already present ($(php -v | head -1))"
fi

# ---------------------------------------------------------------------------
# 2. WP-CLI
# ---------------------------------------------------------------------------
if ! command -v wp >/dev/null 2>&1; then
  log "Installing WP-CLI"
  curl -sS -o /tmp/wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
  chmod +x /tmp/wp-cli.phar
  sudo mv /tmp/wp-cli.phar /usr/local/bin/wp
else
  log "WP-CLI already present ($(wp --allow-root --version 2>/dev/null | head -1))"
fi

# ---------------------------------------------------------------------------
# 3. MariaDB running + database/user
# ---------------------------------------------------------------------------
log "Ensuring MariaDB is running"
if ! hw_start_mariadb; then
  echo "[install] FATAL: MariaDB did not become ready" >&2
  sudo tail -n 40 /var/log/mysql/error.log 2>/dev/null || true
  exit 1
fi
# Grant for both socket (localhost) and TCP (127.0.0.1 / any host) connections.
sudo mariadb -e "CREATE DATABASE IF NOT EXISTS ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'%' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${DB_USER}'@'%';
FLUSH PRIVILEGES;"
# Verify the exact path WordPress will use (TCP as the app user) before proceeding.
if ! php -r '$e=mysqli_connect_errno(); $c=@mysqli_connect($argv[1],$argv[2],$argv[3],$argv[4],3306); exit($c?0:1);' \
     "$DB_HOST" "$DB_USER" "$DB_PASS" "$DB_NAME" 2>/dev/null; then
  echo "[install] FATAL: cannot connect to MySQL over TCP as ${DB_USER}@${DB_HOST}" >&2
  exit 1
fi
log "MariaDB reachable over TCP as ${DB_USER}@${DB_HOST}"

# ---------------------------------------------------------------------------
# 4. WordPress core (skip default wp-content: the child theme lives in-repo)
# ---------------------------------------------------------------------------
if [ ! -f "${REPO}/wp-load.php" ]; then
  log "Downloading WordPress core"
  $WPCLI core download --skip-content
  # Core download ships a stock wp-config-sample.php; keep the repo's customized one.
  git -C "${REPO}" checkout -- wp-config-sample.php 2>/dev/null || true
else
  log "WordPress core already downloaded"
fi

# ---------------------------------------------------------------------------
# 5. wp-config.php (+ Hearthwrite loader flag + debug settings)
# ---------------------------------------------------------------------------
if [ ! -f "${REPO}/wp-config.php" ]; then
  log "Creating wp-config.php"
  $WPCLI config create --dbname="${DB_NAME}" --dbuser="${DB_USER}" --dbpass="${DB_PASS}" \
    --dbhost="${DB_HOST}" --dbprefix=wp_ --skip-check --force
fi
$WPCLI config set DB_HOST "${DB_HOST}" --type=constant >/dev/null
$WPCLI config set KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP true --raw --type=constant >/dev/null
$WPCLI config set WP_DEBUG true --raw --type=constant >/dev/null
$WPCLI config set WP_DEBUG_LOG true --raw --type=constant >/dev/null
$WPCLI config set WP_DEBUG_DISPLAY false --raw --type=constant >/dev/null

# ---------------------------------------------------------------------------
# 6. Install the site
# ---------------------------------------------------------------------------
if ! $WPCLI core is-installed >/dev/null 2>&1; then
  log "Installing WordPress site"
  $WPCLI core install --url="${SITE_URL}" --title="Hearthwrite Dev" \
    --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
else
  log "WordPress site already installed"
fi

# ---------------------------------------------------------------------------
# 7. Parent theme + required plugins (Pods, WPCode)
# ---------------------------------------------------------------------------
$WPCLI theme is-installed kadence >/dev/null 2>&1 || { log "Installing Kadence parent theme"; $WPCLI theme install kadence; }
$WPCLI plugin is-installed pods >/dev/null 2>&1 || { log "Installing Pods"; $WPCLI plugin install pods; }
$WPCLI plugin is-installed insert-headers-and-footers >/dev/null 2>&1 || { log "Installing WPCode"; $WPCLI plugin install insert-headers-and-footers; }
$WPCLI plugin activate pods insert-headers-and-footers >/dev/null 2>&1 || true
$WPCLI theme activate kadence-child >/dev/null 2>&1 || true

# ---------------------------------------------------------------------------
# 8. Pods CPTs / taxonomy (DB-managed on prod; registered here for dev) + content
# ---------------------------------------------------------------------------
log "Seeding Pods definitions + demo content (idempotent)"
$WPCLI eval-file "${REPO}/.cursor/dev/seed-pods.php" >/dev/null
$WPCLI eval-file "${REPO}/.cursor/dev/seed-content.php" >/dev/null

# ---------------------------------------------------------------------------
# 9. Permalinks, host pages, front page, snapshots
# ---------------------------------------------------------------------------
$WPCLI rewrite structure '/%postname%/' >/dev/null 2>&1 || true

ensure_page() { # slug title content
  local id
  id="$($WPCLI post list --post_type=page --name="$1" --field=ID --format=ids 2>/dev/null | tr -d '\357\273\277' | tr -d '[:space:]')"
  if [ -z "$id" ]; then
    id="$($WPCLI post create --post_type=page --post_status=publish --post_title="$2" --post_name="$1" --post_content="$3" --porcelain 2>/dev/null | tr -d '\357\273\277' | tr -d '[:space:]')"
  fi
  echo "$id"
}
HOME_ID="$(ensure_page home 'Home' '[hearthwrite_homepage]')"
ensure_page explore 'Explore' '[hearthwrite_explore]' >/dev/null
if [ -n "$HOME_ID" ]; then
  $WPCLI option update show_on_front page >/dev/null
  $WPCLI option update page_on_front "$HOME_ID" >/dev/null
fi
$WPCLI rewrite flush >/dev/null 2>&1 || true

log "Building homepage + collections snapshots"
$WPCLI eval 'if(function_exists("hw_home_build_snapshot_v1")) hw_home_build_snapshot_v1(true); if(function_exists("hw_collections_cron_rebuild_snapshot")) hw_collections_cron_rebuild_snapshot();' >/dev/null 2>&1 || true

# ---------------------------------------------------------------------------
# 10. Local infra config
# ---------------------------------------------------------------------------
if [ ! -f "${REPO}/infra/config/urls.local.json" ]; then
  log "Writing infra/config/urls.local.json"
  STORY_ID="$($WPCLI post list --post_type=story --numberposts=1 --field=ID --format=ids 2>/dev/null | tr -d '\357\273\277' | tr -d '[:space:]')"
  CH_ID="$($WPCLI post list --post_type=chapter --numberposts=1 --field=ID --format=ids 2>/dev/null | tr -d '\357\273\277' | tr -d '[:space:]')"
  cat > "${REPO}/infra/config/urls.local.json" <<JSON
{
  "base_url": "${SITE_URL}",
  "paths": { "home": "/", "explore": "/explore/", "collections": "/collections/", "studio": "/studio/" },
  "sample_story_id": ${STORY_ID:-0},
  "sample_chapter_id": ${CH_ID:-0},
  "expected_assets": [
    "wp-content/themes/kadence-child/CSS/HearthWriteHomepage.css",
    "wp-content/themes/kadence-child/JS/HearthWriteExplore.js",
    "wp-content/themes/kadence-child/CSS/HearthWriteChapterReader.css",
    "wp-content/themes/kadence-child/JS/HearthWriteChapterReader.js"
  ]
}
JSON
fi

log "Install complete. Site: ${SITE_URL} (admin/admin)"
