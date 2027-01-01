<?php

use Brain\Monkey\Functions;

/**
 * Production Google AdSense wiring:
 * - Publisher ID & per-surface slot IDs (MONETIZATION-SPEC.md v3.4)
 * - Script loader gating (public frontend only, suppressed for reader_premium)
 * - Discovery native units (browse_native, home_native) + reader_premium suppression
 * - Chapter word-count cap (< 1,500 => 1 unit [chapter_bottom]; >= 1,500 => 2 units)
 */
final class ExternalAdsAdSenseTest extends HearthwriteUnitTestCase {

    private static bool $loaded = false;

    protected function setUp(): void {
        parent::setUp();

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('sanitize_text_field')->returnArg();
        Functions\when('sanitize_key')->alias(static function ($key): string {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key) ?? '');
        });
        Functions\when('absint')->alias(static function ($v): int {
            return abs((int) $v);
        });
        Functions\when('esc_url_raw')->returnArg();
        Functions\when('home_url')->alias(static function (string $path = ''): string {
            return 'https://hearthwrite.test' . $path;
        });

        if (!self::$loaded) {
            if (!defined('ABSPATH')) {
                define('ABSPATH', dirname(__DIR__, 2) . '/');
            }
            require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteExternalAds.php';
            self::$loaded = true;
        }
    }

    public function test_publisher_and_slot_ids_match_production_mapping(): void {
        $this->assertSame('ca-pub-7226725756957696', hw_adsense_publisher_id());
        $this->assertSame('2839960213', hw_adsense_slot_id('chapter_top'));
        $this->assertSame('2390890732', hw_adsense_slot_id('chapter_bottom'));
        $this->assertSame('5483957933', hw_adsense_slot_id('browse_native'));
        $this->assertSame('4170876266', hw_adsense_slot_id('home_native'));
        $this->assertSame('', hw_adsense_slot_id('nonexistent_slot'));
    }

    public function test_script_loader_gating_public_vs_admin_ajax_and_premium(): void {
        Functions\when('get_option')->alias(static function (string $name, $default = false) {
            return $name === 'hw_external_ads_enabled' ? true : $default;
        });
        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('is_admin')->justReturn(false);
        Functions\when('wp_doing_ajax')->justReturn(false);
        Functions\when('wp_doing_cron')->justReturn(false);
        Functions\when('wp_is_json_request')->justReturn(false);
        Functions\when('wp_parse_url')->alias(static function (string $url, int $component = -1) {
            return parse_url($url, $component);
        });

        $this->assertTrue(hw_adsense_should_load_script());

        // wp-admin must never load AdSense.
        Functions\when('is_admin')->justReturn(true);
        $this->assertFalse(hw_adsense_should_load_script());

        // AJAX must never load AdSense.
        Functions\when('is_admin')->justReturn(false);
        Functions\when('wp_doing_ajax')->justReturn(true);
        $this->assertFalse(hw_adsense_should_load_script());

        // Reader Premium must never load AdSense.
        Functions\when('wp_doing_ajax')->justReturn(false);
        Functions\when('hw_user_has_reader_premium')->justReturn(true);
        $this->assertFalse(hw_adsense_should_load_script(42));
    }

    public function test_discovery_units_map_browse_native_and_home_native(): void {
        Functions\when('get_option')->alias(static function (string $name, $default = false) {
            return $name === 'hw_external_ad_units' ? [] : $default;
        });

        $explore = hw_external_ad_units('explore');
        $this->assertCount(1, $explore);
        $this->assertSame('ca-pub-7226725756957696', $explore[0]['ad_client']);
        $this->assertSame('5483957933', $explore[0]['ad_slot']);
        $this->assertSame('browse_native', $explore[0]['network_unit']);

        $collections = hw_external_ad_units('collections');
        $this->assertCount(1, $collections);
        $this->assertSame('5483957933', $collections[0]['ad_slot']);

        $home = hw_external_ad_units('home');
        $this->assertCount(1, $home);
        $this->assertSame('ca-pub-7226725756957696', $home[0]['ad_client']);
        $this->assertSame('4170876266', $home[0]['ad_slot']);
        $this->assertSame('home_native', $home[0]['network_unit']);
    }

    public function test_chapter_word_count_cap_and_reader_premium_suppression(): void {
        Functions\when('get_option')->alias(static function (string $name, $default = false) {
            return $name === 'hw_external_ads_enabled' ? true : $default;
        });
        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('hw_user_has_reader_premium')->justReturn(false);

        // < 1,500 words => 1 unit (chapter_bottom only).
        $this->assertSame(['chapter_bottom'], hw_chapter_ad_slots_for_word_count(0));
        $this->assertSame(['chapter_bottom'], hw_chapter_ad_slots_for_word_count(850));
        $this->assertSame(['chapter_bottom'], hw_chapter_ad_slots_for_word_count(1499));
        $this->assertSame('', hw_chapter_render_ad_slot('chapter_top', 1499, 101));
        $bot_short = hw_chapter_render_ad_slot('chapter_bottom', 1499, 101);
        $this->assertStringContainsString('data-ad-client="ca-pub-7226725756957696"', $bot_short);
        $this->assertStringContainsString('data-ad-slot="2390890732"', $bot_short);

        // >= 1,500 words => 2 units (chapter_top + chapter_bottom).
        $this->assertSame(['chapter_top', 'chapter_bottom'], hw_chapter_ad_slots_for_word_count(1500));
        $this->assertSame(['chapter_top', 'chapter_bottom'], hw_chapter_ad_slots_for_word_count(3200));
        $top_long = hw_chapter_render_ad_slot('chapter_top', 1500, 101);
        $this->assertStringContainsString('data-ad-client="ca-pub-7226725756957696"', $top_long);
        $this->assertStringContainsString('data-ad-slot="2839960213"', $top_long);

        // Reader Premium => 0 external chapter ads regardless of word count.
        Functions\when('hw_user_has_reader_premium')->justReturn(true);
        $this->assertSame([], hw_chapter_ad_slots_for_word_count(3200, 77));
        $this->assertSame('', hw_chapter_render_ad_slot('chapter_top', 3200, 101, 77));
        $this->assertSame('', hw_chapter_render_ad_slot('chapter_bottom', 3200, 101, 77));
    }

    public function test_external_ads_disabled_option_suppresses_all_slots(): void {
        Functions\when('get_option')->alias(static function (string $name, $default = false) {
            return $name === 'hw_external_ads_enabled' ? false : $default;
        });
        Functions\when('get_current_user_id')->justReturn(0);

        $this->assertTrue(hw_external_ads_suppressed_for_user(0));
        $this->assertSame([], hw_chapter_ad_slots_for_word_count(2500));
    }

    public function test_chapter_reader_render_wires_top_and_bottom_slots_only(): void {
        $src = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteChapterReaderRender.php'
        );
        $this->assertStringContainsString("hw_chapter_render_ad_slot('chapter_top'", $src);
        $this->assertStringContainsString("hw_chapter_render_ad_slot('chapter_bottom'", $src);
        $this->assertStringNotContainsString('chapter_mid', $src);
    }
}
