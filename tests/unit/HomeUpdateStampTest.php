<?php

use Brain\Monkey\Functions;

/**
 * Latest updates date stamp: real chapter timestamps only, relative label plus absolute title.
 */
final class HomeUpdateStampTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        if (!defined('ABSPATH')) {
            define('ABSPATH', '/');
        }
        if (!defined('MINUTE_IN_SECONDS')) {
            define('MINUTE_IN_SECONDS', 60);
        }
        if (!defined('HOUR_IN_SECONDS')) {
            define('HOUR_IN_SECONDS', 3600);
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }
        if (!defined('WEEK_IN_SECONDS')) {
            define('WEEK_IN_SECONDS', 604800);
        }
        self::require_module('HearthWriteHomeCardExtras.php');
    }

    protected function set_up() {
        parent::set_up();
        Functions\when('__')->returnArg();
        Functions\when('current_time')->justReturn(1700000000);
        Functions\when('get_option')->justReturn('F j, Y');
        Functions\when('wp_date')->alias(static function ($format, $timestamp) {
            return gmdate((string) $format, (int) $timestamp);
        });
        Functions\when('human_time_diff')->justReturn('3 weeks');
    }

    public function test_zero_timestamp_is_blank(): void {
        $stamp = hw_home_update_stamp(0);
        $this->assertSame('', $stamp['label']);
        $this->assertSame('', $stamp['title']);
    }

    public function test_two_days_is_compact_with_absolute_title(): void {
        $ts = 1700000000 - (2 * DAY_IN_SECONDS);
        $stamp = hw_home_update_stamp($ts);
        $this->assertSame('2d ago', $stamp['label']);
        $this->assertSame(gmdate('F j, Y', $ts), $stamp['title']);
    }

    public function test_pre_1970_timestamp_is_kept(): void {
        $stamp = hw_home_update_stamp(-1000);
        $this->assertNotSame('', $stamp['label']);
        $this->assertSame(gmdate('F j, Y', -1000), $stamp['title']);
    }

    public function test_latest_chapter_row_reads_post_date_gmt(): void {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/HearthWriteDiscoveryHelpers.php');
        $fn = strstr($src, 'function hw_home_get_latest_published_chapter_row');
        $this->assertIsString($fn);
        $body = strstr((string) $fn, 'function hw_home_get_first_published_chapter_row', true);
        $this->assertIsString($body);
        $this->assertStringContainsString("get_post_time('U', true", (string) $body);
        $this->assertStringNotContainsString('post_modified', (string) $body);
    }
}
