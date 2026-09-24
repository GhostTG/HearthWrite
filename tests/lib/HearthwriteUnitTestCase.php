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
     * Require a child-theme PHP module for unit testing.
     *
     * Only pass modules that define pure helpers; anything that calls WordPress
     * at include time belongs in the integration suite instead.
     *
     * @param string $basename
     * @return void
     */
    protected static function require_module($basename) {
        $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/' . $basename;
        if (!is_readable($path)) {
            self::fail('Module not readable: ' . $basename);
        }
        require_once $path;
    }
}
