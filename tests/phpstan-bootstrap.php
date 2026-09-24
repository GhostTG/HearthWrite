<?php
/**
 * PHPStan bootstrap: declares constants that Hearthwrite modules read but that
 * are defined outside the analysed tree (wp-config.php, Pods, WPCode).
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

if (!defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP')) {
    define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', true);
}

if (!defined('HW_PAID_CHAPTERS_ENABLED')) {
    define('HW_PAID_CHAPTERS_ENABLED', false);
}
