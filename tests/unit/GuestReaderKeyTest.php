<?php

use Brain\Monkey\Functions;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class GuestReaderKeyTest extends HearthwriteUnitTestCase {

    protected function set_up() {
        parent::set_up();
        Functions\when('add_action')->justReturn(null);
        Functions\when('add_shortcode')->justReturn(null);
        Functions\when('wp_unslash')->returnArg();
        Functions\when('sanitize_text_field')->returnArg();
        self::require_module('HearthWriteCoreFoundation.php');

        if (!defined('YEAR_IN_SECONDS')) {
            define('YEAR_IN_SECONDS', 31536000);
        }
        if (!defined('COOKIEPATH')) {
            define('COOKIEPATH', '/');
        }
        if (!defined('COOKIE_DOMAIN')) {
            define('COOKIE_DOMAIN', '');
        }
    }

    protected function tear_down() {
        unset($_COOKIE['hw_guest_key']);
        parent::tear_down();
    }

    public function test_valid_guest_key_is_preserved() {
        $key = 'guest_12345678-1234-1234-1234-123456789abc';
        $_COOKIE['hw_guest_key'] = $key;
        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\expect('wp_generate_uuid4')->never();

        $this->assertSame($key, hw_current_user_or_guest_key());
    }

    public function test_member_key_in_guest_cookie_is_replaced() {
        $_COOKIE['hw_guest_key'] = 'user_42';
        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\when('wp_generate_uuid4')->justReturn('abcdef12-3456-7890-abcd-ef1234567890');

        $key = hw_current_user_or_guest_key();

        $this->assertSame('guest_abcdef12-3456-7890-abcd-ef1234567890', $key);
        $this->assertSame($key, $_COOKIE['hw_guest_key']);
    }

    public function test_logged_in_user_key_never_comes_from_cookie() {
        $_COOKIE['hw_guest_key'] = 'user_42';
        Functions\when('is_user_logged_in')->justReturn(true);
        Functions\when('get_current_user_id')->justReturn(13);

        $this->assertSame('user_13', hw_current_user_or_guest_key());
    }
}
