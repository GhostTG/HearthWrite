<?php
/**
 * PHPUnit bootstrap for the Hearthwrite WordPress integration suite.
 *
 * Boots real WordPress against a throwaway database (see tests/wp-tests-config.php),
 * then loads the child-theme PHP modules so `hw_*` functions and hooks are live.
 */

$hw_root = dirname(__DIR__);

require_once $hw_root . '/vendor/autoload.php';

// wp-phpunit sets WP_PHPUNIT__DIR from its autoloaded __loaded.php.
$hw_tests_dir = getenv('WP_PHPUNIT__DIR');
if (!$hw_tests_dir) {
    $hw_tests_dir = $hw_root . '/vendor/wp-phpunit/wp-phpunit';
}

if (!getenv('WP_PHPUNIT__TESTS_CONFIG')) {
    putenv('WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php');
}

if (!is_readable($hw_tests_dir . '/includes/functions.php')) {
    fwrite(STDERR, 'Could not find the WordPress test library at ' . $hw_tests_dir . PHP_EOL
        . 'Run: php composer.phar install' . PHP_EOL);
    exit(1);
}

require_once $hw_tests_dir . '/includes/functions.php';
require_once __DIR__ . '/lib/hearthwrite-modules.php';

// Load Hearthwrite before `init` so its hooks and table installers register.
tests_add_filter('muplugins_loaded', 'hw_tests_load_modules');

// Pods-owned post types do not exist in the test database; register stand-ins
// early enough that module `init` callbacks and the post factory both see them.
tests_add_filter('init', 'hw_tests_register_stub_post_types', 0);

require $hw_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/lib/HearthwriteTestCase.php';
