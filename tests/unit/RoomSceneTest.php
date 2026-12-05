<?php

use Brain\Monkey;

/**
 * hw_room_scene(): flag gate, aspect box, reserved slots, flame mark, layer filter.
 */
final class RoomSceneTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteRoom.php');
    }

    protected function tear_down() {
        $_GET = [];
        unset($_SERVER['HTTP_SAVE_DATA']);
        if (function_exists('hw_room_reset_request_cache')) {
            hw_room_reset_request_cache();
        }
        parent::tear_down();
    }

    public function test_flag_off_prints_nothing(): void {
        $this->boot(false);
        $this->expectOutputString('');
        hw_room_scene('home');
        hw_room_scene('home-phone');
    }

    public function test_home_is_a_fixed_box_with_clear_slots_and_one_flame_mark(): void {
        $this->boot(true);
        ob_start();
        hw_room_scene('home');
        $html = (string) ob_get_clean();

        $this->assertSame(1, substr_count($html, 'data-hw-defs="1"'));
        $this->assertSame(1, substr_count($html, 'data-hw-scene="home"'));
        $this->assertStringContainsString('style="aspect-ratio:1440 / 900"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertSame(3, substr_count($html, 'class="hw-room-flame"'));
        $this->assertSame(1, substr_count($html, 'data-hw-reserved="greet"'));
        $this->assertStringContainsString('data-hw-box="62,116,470,150"', $html);
        $this->assertSame(0, substr_count($html, '<script'));
        $this->assertLessThanOrEqual(200, substr_count($html, 'filter='));
        $this->assertReservedClear($html);
        $this->assertSame(1, substr_count($html, 'data-hw-prop="bookstack"'));
        $this->assertSame(1, substr_count($html, 'data-hw-prop-kind="svg"'));
        $this->assertStringContainsString('viewBox="1013 606 71 28"', $html);
        $this->assertStringContainsString('width="71"', $html);
        $this->assertStringContainsString('height="28"', $html);
        $this->assertStringNotContainsString('<picture', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_phone_scene_uses_the_phone_box(): void {
        $this->boot(true);
        ob_start();
        hw_room_scene('home-phone', ['class' => 'is-phone']);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('data-hw-scene="home-phone"', $html);
        $this->assertStringContainsString('is-phone', $html);
        $this->assertStringContainsString('style="aspect-ratio:390 / 844"', $html);
        $this->assertSame(0, substr_count($html, 'hw-room-flame'));
        $this->assertStringContainsString('data-hw-reserved="greet"', $html);
        $this->assertStringNotContainsString('data-hw-prop', $html);
    }

    public function test_unknown_scene_and_unsafe_class_stay_quiet(): void {
        $this->boot(true);
        ob_start();
        hw_room_scene('auth');
        hw_room_scene('../home');
        hw_room_scene('home', ['class' => 'ok" onload="1']);
        $html = (string) ob_get_clean();
        $this->assertSame(1, substr_count($html, 'data-hw-scene="home"'));
        $this->assertStringNotContainsString('onload', $html);
    }

    public function test_layers_drop_the_lamp_and_the_fire(): void {
        $this->boot(true);
        ob_start();
        hw_room_scene('home', ['layers' => ['wall', 'window'], 'reserved' => []]);
        $html = (string) ob_get_clean();
        $this->assertSame(1, substr_count($html, 'data-hw-layer="wall"'));
        $this->assertSame(1, substr_count($html, 'data-hw-layer="window"'));
        $this->assertSame(0, substr_count($html, 'data-hw-layer="lamp"'));
        $this->assertSame(0, substr_count($html, 'data-hw-layer="fire"'));
        $this->assertSame(0, substr_count($html, 'data-hw-reserved'));
        $this->assertStringNotContainsString('data-hw-prop', $html);
    }

    public function test_fx_off_and_save_data_use_the_svg_fallback(): void {
        $this->boot(true);
        $_GET['hw_fx'] = 'off';
        ob_start();
        hw_room_scene('home');
        $off = (string) ob_get_clean();
        $this->assertStringContainsString('data-hw-prop-kind="svg"', $off);
        $this->assertStringNotContainsString('<picture', $off);

        $_GET['hw_fx'] = 'full';
        $_SERVER['HTTP_SAVE_DATA'] = 'on';
        ob_start();
        hw_room_scene('home');
        $saved = (string) ob_get_clean();
        $this->assertStringContainsString('data-hw-prop-kind="svg"', $saved);
        $this->assertStringNotContainsString('<img', $saved);
    }

    public function test_picture_has_explicit_size_and_async_decoding(): void {
        Monkey\Functions\when('esc_url')->returnArg(1);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="1013 606 71 28" width="71" height="28" aria-hidden="true"></svg>';
        $html = hw_room_bookstack_html(
            ['x' => 1013, 'y' => 606, 'w' => 71, 'h' => 28],
            $svg,
            1440,
            900,
            [
                'webp' => 'https://example.test/bookstack.webp',
                'avif' => 'https://example.test/bookstack.avif',
                'width' => 320,
                'height' => 160,
                'box' => ['x' => 1008, 'y' => 597, 'w' => 84, 'h' => 41],
            ]
        );
        $this->assertStringContainsString('<picture class="hw-room-scene__prop-raster"', $html);
        $this->assertStringContainsString('type="image/avif"', $html);
        $this->assertStringContainsString('srcset="https://example.test/bookstack.avif"', $html);
        $this->assertStringContainsString('src="https://example.test/bookstack.webp"', $html);
        $this->assertStringContainsString('width="320"', $html);
        $this->assertStringContainsString('height="160"', $html);
        $this->assertStringContainsString('decoding="async"', $html);
        $this->assertStringContainsString('hw-room-scene__prop-fallback', $html);
        $this->assertStringContainsString('viewBox="1013 606 71 28"', $html);
        $this->assertStringNotContainsString('<script', $html);

        $fallback = hw_room_bookstack_html(
            ['x' => 1013, 'y' => 606, 'w' => 71, 'h' => 28],
            $svg,
            1440,
            900,
            [
                'webp' => 'javascript:alert(1)',
                'avif' => '',
                'width' => 320,
                'height' => 160,
                'box' => ['x' => 1008, 'y' => 597, 'w' => 84, 'h' => 41],
            ]
        );
        $this->assertStringNotContainsString('<picture', $fallback);
        $this->assertStringContainsString('data-hw-prop-kind="svg"', $fallback);
        $this->assertStringNotContainsString('javascript:', $fallback);
    }

    /**
     * @param string $html
     * @return void
     */
    private function assertReservedClear($html) {
        preg_match_all('/data-hw-reserved="([a-z0-9-]+)" data-hw-box="(\d+),(\d+),(\d+),(\d+)"/', $html, $slots, PREG_SET_ORDER);
        $this->assertNotEmpty($slots);
        $reserved = [];
        foreach ($slots as $slot) {
            $reserved[] = [(int) $slot[2], (int) $slot[3], (int) $slot[4], (int) $slot[5]];
        }
        $busy = [];
        if (preg_match_all('/data-hw-layer="[^"]+" data-hw-box="(\d+),(\d+),(\d+),(\d+)"/', $html, $found, PREG_SET_ORDER)) {
            foreach ($found as $box) {
                $busy[] = [(int) $box[1], (int) $box[2], (int) $box[3], (int) $box[4]];
            }
        }
        $this->assertNotEmpty($busy);
        foreach ($reserved as $slot) {
            foreach ($busy as $block) {
                $w = min($slot[0] + $slot[2], $block[0] + $block[2]) - max($slot[0], $block[0]);
                $h = min($slot[1] + $slot[3], $block[1] + $block[3]) - max($slot[1], $block[1]);
                $this->assertFalse($w > 0.5 && $h > 0.5);
            }
        }
    }

    /**
     * @param bool $on
     * @return void
     */
    private function boot($on) {
        Monkey\tearDown();
        Monkey\setUp();
        hw_room_reset_request_cache();
        $_GET = $on ? ['hw_room' => '1'] : [];
        Monkey\Functions\when('is_admin')->justReturn(false);
        Monkey\Functions\when('wp_doing_ajax')->justReturn(false);
        Monkey\Functions\when('is_user_logged_in')->justReturn(false);
        Monkey\Functions\when('current_user_can')->justReturn($on);
        Monkey\Functions\when('wp_unslash')->returnArg(1);
        Monkey\Functions\when('sanitize_text_field')->alias(static function ($value) {
            return is_scalar($value) ? trim((string) $value) : '';
        });
        Monkey\Functions\when('get_stylesheet_directory')->justReturn(
            dirname(__DIR__, 2) . '/wp-content/themes/kadence-child'
        );
        Monkey\Functions\when('wp_cache_get')->justReturn(false);
        Monkey\Functions\when('wp_cache_set')->justReturn(true);
        Monkey\Functions\when('esc_url')->returnArg(1);
    }
}
