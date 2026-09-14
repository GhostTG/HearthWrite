<?php
/**
 * Emit Playwright storageState for a local admin (CLI only).
 * Usage: php infra/bin/hw-playwright-auth.php [out.json]
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
require $repo . '/wp-load.php';

$users = get_users([
    'role' => 'administrator',
    'number' => 1,
    'orderby' => 'ID',
    'order' => 'ASC',
]);
if (!$users) {
    fwrite(STDERR, "No administrator user found\n");
    exit(2);
}

$user = $users[0];
$user_id = (int) $user->ID;
$expiration = time() + WEEK_IN_SECONDS;
$scheme = 'logged_in';
$cookie_name = defined('LOGGED_IN_COOKIE') ? LOGGED_IN_COOKIE : 'wordpress_logged_in_' . COOKIEHASH;
$cookie_value = wp_generate_auth_cookie($user_id, $expiration, $scheme);

$base = 'http://localhost/WordPressWebsite';
$local = $repo . '/infra/config/urls.local.json';
if (is_readable($local)) {
    $cfg = json_decode((string) file_get_contents($local), true);
    if (!empty($cfg['base_url'])) {
        $base = rtrim((string) $cfg['base_url'], '/');
    }
}

$host = parse_url($base, PHP_URL_HOST) ?: 'localhost';
$path = parse_url($base, PHP_URL_PATH);
$path = is_string($path) && $path !== '' ? rtrim($path, '/') . '/' : '/';

$state = [
    'cookies' => [
        [
            'name' => $cookie_name,
            'value' => $cookie_value,
            'domain' => $host,
            'path' => $path,
            'expires' => $expiration,
            'httpOnly' => true,
            'secure' => false,
            'sameSite' => 'Lax',
        ],
    ],
    'origins' => [],
];

$out = $argv[1] ?? ($repo . '/infra/browser/.auth/admin.json');
$dir = dirname($out);
if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
    fwrite(STDERR, "Cannot create {$dir}\n");
    exit(2);
}

file_put_contents($out, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

echo json_encode([
    'status' => 'ok',
    'user' => $user->user_login,
    'user_id' => $user_id,
    'wp_debug' => (defined('WP_DEBUG') && WP_DEBUG) ? 1 : 0,
    'out' => $out,
    'theme_meta' => (string) get_user_meta($user_id, 'hw_ui_theme', true),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
