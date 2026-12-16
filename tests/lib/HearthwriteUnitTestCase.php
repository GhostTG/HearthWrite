<?php

use Brain\Monkey;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Base class for pure-unit tests: Brain Monkey set up and torn down per test,
 * with no WordPress bootstrap.
 */
abstract class HearthwriteUnitTestCase extends TestCase {

    protected function set_up() {
        parent::set_up();
        Monkey\setUp();
    }

    protected function tear_down() {
        Monkey\tearDown();
        parent::tear_down();
    }

    /**
     * Resolve a child-theme PHP module filename through PHP/manifest.php.
     *
     * @param string $basename
     * @return string
     */
    protected static function resolve_module($basename) {
        $php_dir = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        if (!function_exists('kchw_hw_resolve_php_path')) {
            $manifest = $php_dir . '/manifest.php';
            if (is_readable($manifest)) {
                require_once $manifest;
            }
        }
        if (function_exists('kchw_hw_resolve_php_path')) {
            return kchw_hw_resolve_php_path((string) $basename);
        }
        return $php_dir . '/' . ltrim((string) $basename, '/\\');
    }

    /**
     * Require a child-theme PHP module for unit testing.
     *
     * Only pass modules that define pure helpers; anything that calls WordPress
     * at include time belongs in the integration suite instead.
     *
     * @param string $basename
     * @return void
     */
    protected static function require_module($basename) {
        $path = self::resolve_module($basename);
        if (!is_readable($path)) {
            self::fail('Module not readable: ' . $basename);
        }
        require_once $path;
    }
}
