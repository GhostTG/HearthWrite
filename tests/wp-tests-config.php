<?php
/**
 * WordPress test-suite configuration for Hearthwrite integration tests.
 *
 * DANGER: the WordPress test installer runs `DROP TABLE` across every core table
 * in this database on each run. `DB_NAME` below MUST be a throwaway database.
 * The guard at the bottom of this file refuses to boot if it matches the site
 * database from wp-config.php.
 *
 * Override any value with an environment variable (see tests/README.md).
 */

if (!function_exists('hw_tests_env')) {
    /**
     * Read an environment variable with a fallback default.
     *
     * @param string $name
     * @param string $default
     * @return string
     */
    function hw_tests_env($name, $default) {
        $value = getenv($name);
        return ($value === false || $value === '') ? $default : $value;
    }
}

$hw_tests_repo_root = dirname(__DIR__);

if (!defined('ABSPATH')) {
    define('ABSPATH', $hw_tests_repo_root . '/');
}

// Throwaway database. Never point this at the site database.
define('DB_NAME', hw_tests_env('HW_TEST_DB_NAME', 'hearthwrite_tests'));
define('DB_USER', hw_tests_env('HW_TEST_DB_USER', 'root'));
define('DB_PASSWORD', hw_tests_env('HW_TEST_DB_PASSWORD', ''));
define('DB_HOST', hw_tests_env('HW_TEST_DB_HOST', '127.0.0.1'));
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

$table_prefix = hw_tests_env('HW_TEST_TABLE_PREFIX', 'wptests_');

define('WP_TESTS_DOMAIN', hw_tests_env('HW_TEST_DOMAIN', 'hearthwrite.test'));
define('WP_TESTS_EMAIL', 'admin@hearthwrite.test');
define('WP_TESTS_TITLE', 'Hearthwrite Test Suite');
// The test suite shells out to install WordPress; reuse the running binary
// rather than assuming `php` is on PATH (it is not, under XAMPP).
define('WP_PHP_BINARY', hw_tests_env('HW_TEST_PHP_BINARY', PHP_BINARY));

define('WP_DEBUG', true);
define('WP_DEBUG_LOG', false);
define('WP_DEBUG_DISPLAY', false);
define('SCRIPT_DEBUG', false);

// Hearthwrite loads its PHP from the child theme, never from WPCode, under test.
if (!defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP')) {
    define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', true);
}

// Keep monetization writes off in tests unless a test opts in explicitly.
if (!defined('HW_PAID_CHAPTERS_ENABLED')) {
    define('HW_PAID_CHAPTERS_ENABLED', false);
}

/**
 * Safety guard: the test installer drops every core table in DB_NAME. If that
 * name matches the live site database, abort loudly instead of destroying it.
 */
$hw_tests_site_config = $hw_tests_repo_root . '/wp-config.php';
if (is_readable($hw_tests_site_config)) {
    $hw_tests_site_src = (string) file_get_contents($hw_tests_site_config);
    if (preg_match("/define\(\s*'DB_NAME'\s*,\s*'([^']+)'/", $hw_tests_site_src, $hw_tests_m)) {
        if (strcasecmp($hw_tests_m[1], DB_NAME) === 0) {
            fwrite(STDERR, PHP_EOL
                . 'ABORT: the integration test database (' . DB_NAME . ') is the same as the' . PHP_EOL
                . 'site database in wp-config.php. The WordPress test installer would drop' . PHP_EOL
                . 'every table in it. Set HW_TEST_DB_NAME to a throwaway database.' . PHP_EOL
                . 'See tests/README.md.' . PHP_EOL . PHP_EOL);
            exit(1);
        }
    }
}
unset($hw_tests_site_config, $hw_tests_site_src, $hw_tests_m);
