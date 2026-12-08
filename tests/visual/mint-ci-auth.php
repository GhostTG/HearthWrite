<?php
/**
 * Playwright storageState for the disposable clay CI site.
 *
 *   HW_WP_LOAD=... HW_CI_SITE_URL=http://127.0.0.1:8080 \
 *     php tests/visual/mint-ci-auth.php guest /tmp/guest.json
 *     php tests/visual/mint-ci-auth.php hw_ci_reader /tmp/reader.json
 *
 * Same approach as infra/bin/hw-playwright-auth.php: wp_generate_auth_cookie
 * for the logged_in scheme. The site URL comes from the environment so this
 * never reads Tre's urls.local.json.
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$login = $argv[1] ?? '';
$out = $argv[2] ?? '';
if ($login === '' || $out === '') {
    fwrite(STDERR, "Usage: mint-ci-auth.php <login|guest> <out.json>\n");
    exit(1);
}

$base = getenv('HW_CI_SITE_URL');
if (!is_string($base) || $base === '') {
    $base = 'http://127.0.0.1:8080';
}
$host = parse_url($base, PHP_URL_HOST);
if (!is_string($host) || ($host !== '127.0.0.1' && $host !== 'localhost')) {
    fwrite(STDERR, "Refusing to mint cookies for host {$host}\n");
    exit(2);
}

$cookies = [];
if ($login !== 'guest') {
    $wp_load = getenv('HW_WP_LOAD');
    if (!is_string($wp_load) || $wp_load === '') {
        $wp_load = dirname(__DIR__, 2) . '/wp-load.php';
    }
    if (!is_file($wp_load)) {
        fwrite(STDERR, "WordPress not found at {$wp_load}\n");
        exit(1);
    }
    require $wp_load;

    $user = get_user_by('login', $login);
    if (!$user instanceof WP_User) {
        fwrite(STDERR, "No user {$login}\n");
        exit(1);
    }
    if ((int) $user->ID === 1) {
        fwrite(STDERR, "Refusing to mint a session for user 1.\n");
        exit(2);
    }
    $expiration = time() + WEEK_IN_SECONDS;
    if (!defined('LOGGED_IN_COOKIE')) {
        fwrite(STDERR, "WordPress did not define the logged-in cookie.\n");
        exit(1);
    }
    $cookie_name = LOGGED_IN_COOKIE;
    $cookies[] = [
        'name' => $cookie_name,
        'value' => wp_generate_auth_cookie((int) $user->ID, $expiration, 'logged_in'),
        'domain' => $host,
        'path' => '/',
        'expires' => $expiration,
        'httpOnly' => true,
        'secure' => false,
        'sameSite' => 'Lax',
    ];
}

$dir = dirname($out);
if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
    fwrite(STDERR, "Cannot create {$dir}\n");
    exit(1);
}

$state = ['cookies' => $cookies, 'origins' => []];
file_put_contents($out, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo json_encode(['status' => 'ok', 'login' => $login, 'out' => $out], JSON_UNESCAPED_SLASHES) . "\n";
