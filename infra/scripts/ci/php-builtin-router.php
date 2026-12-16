<?php
/**
 * Router for `php -S` so pretty permalinks reach WordPress.
 *
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8080 -t "$HW_CI_WP_DIR" infra/scripts/ci/php-builtin-router.php
 *
 * Existing files are served by the built-in server. Everything else is index.php.
 */
if (PHP_SAPI !== 'cli-server') {
    fwrite(STDERR, "php-builtin-router.php is for the PHP built-in server.\n");
    exit(1);
}

// WordPress is not loaded yet, so the usual unslash/sanitize helpers do not exist.
$docroot = isset($_SERVER['DOCUMENT_ROOT']) ? (string) $_SERVER['DOCUMENT_ROOT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
$uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
$path = parse_url($uri, PHP_URL_PATH);
$path = is_string($path) ? $path : '/';
$file = $docroot . $path;
if ($path !== '/' && is_file($file)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $docroot . '/index.php';
require $docroot . '/index.php';
