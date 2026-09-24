<?php
/**
 * PHPUnit bootstrap for the pure-unit suite.
 *
 * No WordPress is loaded here. WordPress functions are mocked with Brain Monkey,
 * so only Hearthwrite code that is (or can be made) free of a live WP runtime
 * belongs in tests/unit/.
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Child-theme modules guard on ABSPATH; satisfy it without booting WordPress.
if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

require_once __DIR__ . '/lib/HearthwriteUnitTestCase.php';
