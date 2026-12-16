#!/usr/bin/env bash
# Disposable WordPress for the clay route walker.
#
# CI and the local rehearsal both call this script. It never reads Tre's
# wp-config and it refuses database port 3306 unless GITHUB_ACTIONS is set
# (the Actions service container publishes MySQL on 3306 inside the runner).
#
#   HW_CI_DB_PORT=3399 HW_CI_WP_DIR=$HOME/hw-work/ci-rehearsal/wp \
#     bash infra/scripts/ci/boot-clay-ci-wp.sh
#   bash infra/scripts/ci/boot-clay-ci-wp.sh --serve
#
# --serve does not install anything. It runs the built-in server in the
# foreground. Start it from the same shell step as the walker so the process
# stays alive for the walk.
set -euo pipefail

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
REPO=$(cd "$SCRIPT_DIR/../../.." && pwd)
ROUTER="$REPO/infra/scripts/ci/php-builtin-router.php"

: "${HW_CI_WP_DIR:?Set HW_CI_WP_DIR}"
mkdir -p "$HW_CI_WP_DIR"
HW_CI_WP_DIR=$(cd "$HW_CI_WP_DIR" && pwd)

if [ "${1:-}" = "--serve" ]; then
  exec env PHP_CLI_SERVER_WORKERS=4 \
    php -S 127.0.0.1:8080 -t "$HW_CI_WP_DIR" "$ROUTER"
fi

: "${HW_CI_DB_HOST:=127.0.0.1}"
: "${HW_CI_DB_PORT:?Set HW_CI_DB_PORT}"
: "${HW_CI_DB_USER:=root}"
: "${HW_CI_DB_PASSWORD:=}"
: "${HW_CI_DB_NAME:=hearthwrite_ci}"
: "${HW_CI_SITE_URL:=http://127.0.0.1:8080}"

HW_CI_SITE_URL=${HW_CI_SITE_URL%/}
: "${HW_CI_AUTH_DIR:=$HW_CI_WP_DIR/.ci-auth}"

log() { printf '%s %s\n' "$(date +%H:%M:%S)" "$*"; }

if [ "$HW_CI_DB_PORT" = "3306" ] && [ -z "${GITHUB_ACTIONS:-}" ]; then
  echo "Refusing database port 3306 outside GitHub Actions. That port is the site database." >&2
  exit 2
fi

case "$HW_CI_SITE_URL" in
  http://127.0.0.1:8080) ;;
  *)
    echo "Refusing site URL $HW_CI_SITE_URL (clay CI uses http://127.0.0.1:8080)." >&2
    exit 2
    ;;
esac

case "$HW_CI_WP_DIR" in
  /home/tre/dev/HearthWrite|/home/tre/dev/HearthWrite/*)
    echo "Refusing to boot inside the live site tree." >&2
    exit 2
    ;;
esac

if [ ! -f "$REPO/composer.lock" ]; then
  echo "composer.lock not found at $REPO" >&2
  exit 1
fi

WP_VERSION=$(php -r '
  $lock = json_decode((string) file_get_contents($argv[1]), true);
  $packages = array_merge($lock["packages"] ?? [], $lock["packages-dev"] ?? []);
  foreach ($packages as $package) {
    if (($package["name"] ?? "") === "wp-phpunit/wp-phpunit") {
      echo ltrim((string) $package["version"], "v");
      exit(0);
    }
  }
  fwrite(STDERR, "wp-phpunit version missing from composer.lock\n");
  exit(1);
' "$REPO/composer.lock")

log "WordPress $WP_VERSION into $HW_CI_WP_DIR"

if [ ! -f "$HW_CI_WP_DIR/wp-settings.php" ]; then
  tmp=$(mktemp -d)
  trap 'rm -rf "$tmp"' EXIT
  curl -fsSL -o "$tmp/wordpress.tar.gz" "https://wordpress.org/wordpress-${WP_VERSION}.tar.gz"
  tar -xzf "$tmp/wordpress.tar.gz" -C "$tmp"
  rsync -a --exclude 'wp-content' "$tmp/wordpress/" "$HW_CI_WP_DIR/"
  rm -rf "$tmp"
  trap - EXIT
fi

if [ ! -f "$HW_CI_WP_DIR/wp-settings.php" ]; then
  echo "WordPress core missing after extract." >&2
  exit 1
fi

mkdir -p \
  "$HW_CI_WP_DIR/wp-content/themes" \
  "$HW_CI_WP_DIR/wp-content/plugins" \
  "$HW_CI_WP_DIR/wp-content/uploads" \
  "$HW_CI_WP_DIR/wp-content/upgrade"
chmod 777 "$HW_CI_WP_DIR/wp-content/uploads" "$HW_CI_WP_DIR/wp-content/upgrade"

theme_dest="$HW_CI_WP_DIR/wp-content/themes/kadence-child"
theme_src="$REPO/wp-content/themes/kadence-child"
if [ ! -e "$theme_dest" ]; then
  ln -s "$theme_src" "$theme_dest"
else
  linked=$(readlink -f "$theme_dest")
  source=$(readlink -f "$theme_src")
  if [ "$linked" != "$source" ]; then
    echo "kadence-child at $theme_dest is not this repo." >&2
    exit 1
  fi
fi

log "database ${HW_CI_DB_HOST}:${HW_CI_DB_PORT}/${HW_CI_DB_NAME}"
HW_CI_DB_HOST="$HW_CI_DB_HOST" \
HW_CI_DB_PORT="$HW_CI_DB_PORT" \
HW_CI_DB_USER="$HW_CI_DB_USER" \
HW_CI_DB_PASSWORD="$HW_CI_DB_PASSWORD" \
HW_CI_DB_NAME="$HW_CI_DB_NAME" \
php -r '
  $m = mysqli_init();
  $ok = $m->real_connect(
    getenv("HW_CI_DB_HOST"),
    getenv("HW_CI_DB_USER"),
    getenv("HW_CI_DB_PASSWORD"),
    "",
    (int) getenv("HW_CI_DB_PORT")
  );
  if (!$ok) {
    fwrite(STDERR, "database connection failed\n");
    exit(1);
  }
  $name = $m->real_escape_string((string) getenv("HW_CI_DB_NAME"));
  if (!$m->query("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    fwrite(STDERR, "CREATE DATABASE failed\n");
    exit(1);
  }
'

WPCLI_PHAR="${TMPDIR:-/tmp}/hw-clay-wp-cli.phar"
if [ ! -f "$WPCLI_PHAR" ]; then
  log "downloading wp-cli"
  curl -fsSL -o "$WPCLI_PHAR" https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
fi
wp() { php "$WPCLI_PHAR" --path="$HW_CI_WP_DIR" "$@"; }

if [ ! -f "$HW_CI_WP_DIR/wp-config.php" ]; then
  wp config create \
    --dbname="$HW_CI_DB_NAME" \
    --dbuser="$HW_CI_DB_USER" \
    --dbpass="$HW_CI_DB_PASSWORD" \
    --dbhost="${HW_CI_DB_HOST}:${HW_CI_DB_PORT}" \
    --skip-check
fi

wp config set WP_DEBUG true --raw
wp config set WP_DEBUG_DISPLAY false --raw
wp config set WP_DEBUG_LOG false --raw
wp config set WP_HOME "$HW_CI_SITE_URL"
wp config set WP_SITEURL "$HW_CI_SITE_URL"

if ! wp core is-installed >/dev/null 2>&1; then
  log "installing WordPress"
  admin_pass=$(php -r 'echo bin2hex(random_bytes(16));')
  wp core install \
    --url="$HW_CI_SITE_URL" \
    --title="Hearthwrite CI" \
    --admin_user=hw_ci_admin \
    --admin_password="$admin_pass" \
    --admin_email=ci-admin@invalid.test \
    --skip-email
  unset admin_pass
fi

if ! wp theme is-installed kadence >/dev/null 2>&1; then
  log "installing Kadence"
  wp theme install kadence
fi
if ! wp plugin is-installed pods >/dev/null 2>&1; then
  log "installing Pods"
  wp plugin install pods --activate
else
  wp plugin activate pods >/dev/null
fi
wp theme activate kadence-child
wp rewrite structure '/%postname%/' --hard

export HW_WP_LOAD="$HW_CI_WP_DIR/wp-load.php"
export HW_CI_SITE_URL
log "seeding CI users"
php -d memory_limit=512M "$REPO/tests/visual/seed-ci-users.php"
log "seeding room fixtures"
php -d memory_limit=512M "$REPO/infra/bin/hw-room-fixtures.php" --yes
wp rewrite flush --hard

mkdir -p "$HW_CI_AUTH_DIR"
log "minting storage states"
php "$REPO/tests/visual/mint-ci-auth.php" guest "$HW_CI_AUTH_DIR/guest.json"
php "$REPO/tests/visual/mint-ci-auth.php" hw_ci_reader "$HW_CI_AUTH_DIR/reader.json"
php "$REPO/tests/visual/mint-ci-auth.php" hw_ci_creator "$HW_CI_AUTH_DIR/creator.json"

log "boot complete auth=$HW_CI_AUTH_DIR"
