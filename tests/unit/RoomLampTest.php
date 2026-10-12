<?php

use Brain\Monkey;

/**
 * Lamp save on hw_ui_theme_save. Room off keeps the previous payload.
 */
final class RoomLampTest extends HearthwriteUnitTestCase {

    /** @var array<string, string> */
    private $store = [];

    protected function tear_down() {
        $this->store = [];
        parent::tear_down();
    }

    public function test_action_nonce_and_registry_limit_stay(): void {
        $root = dirname(__DIR__, 2);
        $theme = file_get_contents($root . '/wp-content/themes/kadence-child/PHP/HearthWriteUiTheme.php');
        $registry = file_get_contents($root . '/wp-content/themes/kadence-child/PHP/HearthWriteAjaxRegistry.php');
        $nav = file_get_contents($root . '/wp-content/themes/kadence-child/JS/HearthWriteGlobalNav.js');
        $this->assertIsString($theme);
        $this->assertIsString($registry);
        $this->assertIsString($nav);
        $this->assertSame(1, substr_count($theme, "add_action('wp_ajax_hw_ui_theme_save'"));
        $this->assertStringNotContainsString('wp_ajax_nopriv_hw_ui_theme_save', $theme);
        $this->assertStringContainsString("check_ajax_referer('hw_story_nonce', 'nonce')", $theme);
        $this->assertStringContainsString("'hw_ui_theme_save' => ['limit' => 30]", $registry);
        $this->assertStringContainsString('fd.append("action", "hw_ui_theme_save");', $nav);
        $this->assertStringContainsString('fd.append("theme", pack);', $nav);
        $this->assertStringContainsString('fd.append("scheme", nextScheme);', $nav);
        $this->assertStringContainsString('fd.append("room_time", next);', $nav);
        $room_gate = strpos($nav, 'getAttribute("data-hw-room") === "1"');
        $legacy_theme = strpos($nav, 'fd.append("theme", pack);');
        $this->assertIsInt($room_gate);
        $this->assertIsInt($legacy_theme);
        $this->assertLessThan($legacy_theme, $room_gate);
    }

    public function test_flag_off_cinder_folds_and_ignores_room_time(): void {
        $this->boot();
        $result = hw_ui_theme_save_apply(7, false, [
            'theme' => 'cinder',
            'has_room_time' => true,
            'room_time' => 'night',
        ]);

        $this->assertSame(['theme' => 'ember', 'scheme' => 'dark'], $result);
        $this->assertSame('ember', $this->store['hw_ui_theme']);
        $this->assertSame('dark', $this->store['hw_ui_scheme']);
        $this->assertArrayNotHasKey('hw_room_time', $this->store);
    }

    public function test_flag_off_scheme_toggle_payload_has_no_room_time_key(): void {
        $this->boot();
        $result = hw_ui_theme_save_apply(7, false, [
            'theme' => 'ember',
            'has_scheme' => true,
            'scheme' => 'dark',
            'has_room_time' => true,
            'room_time' => 'dusk',
        ]);

        $this->assertSame(['theme', 'scheme'], array_keys($result));
        $this->assertSame('ember', $result['theme']);
        $this->assertSame('dark', $result['scheme']);
        $this->assertArrayNotHasKey('hw_room_time', $this->store);
    }

    public function test_room_on_stores_cinder_and_reports_room_time(): void {
        $this->boot();
        $result = hw_ui_theme_save_apply(7, true, [
            'theme' => 'cinder',
            'has_room_time' => true,
            'room_time' => 'night',
        ]);

        $this->assertSame('cinder', $result['theme']);
        $this->assertSame('dark', $result['scheme']);
        $this->assertSame('night', $result['room_time']);
        $this->assertSame('cinder', $this->store['hw_ui_theme']);
        $this->assertSame('dark', $this->store['hw_ui_scheme']);
        $this->assertSame('night', $this->store['hw_room_time']);
    }

    public function test_room_on_lamp_only_keeps_stored_cinder(): void {
        $this->boot(['hw_ui_theme' => 'cinder', 'hw_ui_scheme' => 'dark']);
        $result = hw_ui_theme_save_apply(7, true, [
            'has_room_time' => true,
            'room_time' => 'dusk',
        ]);

        $this->assertSame('cinder', $result['theme']);
        $this->assertSame('dusk', $result['room_time']);
        $this->assertSame('cinder', $this->store['hw_ui_theme']);
        $this->assertSame('dusk', $this->store['hw_room_time']);
    }

    public function test_room_on_rejects_invalid_room_time(): void {
        $this->boot();
        $result = hw_ui_theme_save_apply(7, true, [
            'theme' => 'midnight',
            'has_room_time' => true,
            'room_time' => 'noon',
        ]);

        $this->assertSame('midnight', $result['theme']);
        $this->assertSame('auto', $result['room_time']);
        $this->assertArrayNotHasKey('hw_room_time', $this->store);
        $this->assertSame('midnight', $this->store['hw_ui_theme']);
    }

    /**
     * @param array<string, string> $meta
     * @return void
     */
    private function boot(array $meta = []) {
        $this->load_ui_theme();
        $this->store = $meta;
        $store = &$this->store;
        Monkey\Functions\when('absint')->alias(static function ($value) {
            return abs((int) $value);
        });
        Monkey\Functions\when('sanitize_key')->alias(static function ($key) {
            $key = strtolower((string) $key);
            $clean = preg_replace('/[^a-z0-9_\-]/', '', $key);
            return is_string($clean) ? $clean : '';
        });
        Monkey\Functions\when('wp_unslash')->returnArg(1);
        Monkey\Functions\when('__')->returnArg(1);
        Monkey\Functions\when('get_user_meta')->alias(static function ($user_id, $key, $single = true) use (&$store) {
            unset($user_id, $single);
            return $store[$key] ?? '';
        });
        Monkey\Functions\when('update_user_meta')->alias(static function ($user_id, $key, $value) use (&$store) {
            unset($user_id);
            $store[$key] = $value;
            return true;
        });
    }

    /**
     * @return void
     */
    private function load_ui_theme() {
        if (function_exists('hw_ui_theme_save_apply')) {
            return;
        }
        Monkey\Functions\when('add_action')->justReturn(true);
        Monkey\Functions\when('add_filter')->justReturn(true);
        self::require_module('HearthWriteUiTheme.php');
    }
}
