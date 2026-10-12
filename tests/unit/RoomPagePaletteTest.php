<?php

use Brain\Monkey;

/**
 * Page palette inline style: flag gate, pack rules, and sanitizer.
 */
final class RoomPagePaletteTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteRoom.php');
    }

    protected function tear_down() {
        $_GET = [];
        $_COOKIE = [];
        if (function_exists('hw_room_reset_request_cache')) {
            hw_room_reset_request_cache();
        }
        parent::tear_down();
    }

    public function test_flag_off_returns_empty_style(): void {
        $this->boot();
        $style = hw_room_pg_style_attr($this->palette(), 'ember_light');
        $this->assertSame('', $style);
    }

    public function test_ember_day_uses_light_background_and_rgb_twins(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1', 'hw_room_time' => 'day']);
        $style = hw_room_pg_style_attr($this->palette(), 'ember');
        $this->assertStringContainsString('--hw-pg-bg:' . $this->hex('112233'), $style);
        $this->assertStringContainsString('--hw-pg-bg-rgb:17, 34, 51', $style);
        $this->assertStringNotContainsString($this->hex('010203'), $style);
        $this->assertStringContainsString('--hw-pg-accent:' . $this->hex('445566'), $style);
        $this->assertStringContainsString('--hw-pg-on-accent:' . $this->hex('fff6e8'), $style);
        $this->assertOnlyPageChannels($style);
    }

    public function test_ember_dusk_uses_dark_background(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1', 'hw_room_time' => 'dusk']);
        $style = hw_room_pg_style_attr($this->palette(), 'ember');
        $this->assertStringContainsString('--hw-pg-bg:' . $this->hex('010203'), $style);
        $this->assertStringNotContainsString($this->hex('112233'), $style);
        $this->assertStringContainsString('--hw-pg-accent:' . $this->hex('778899'), $style);
    }

    public function test_explicit_light_key_ignores_the_clock(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1', 'hw_room_time' => 'night']);
        $style = hw_room_pg_style_attr($this->palette(), 'ember_light');
        $this->assertStringContainsString('--hw-pg-bg:' . $this->hex('112233'), $style);
        $this->assertStringContainsString('--hw-pg-accent:' . $this->hex('445566'), $style);
    }

    public function test_flat_background_can_replace_the_ember_cover(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $palette = $this->palette();
        $palette['bg'] = $this->hex('abcdef');
        $style = hw_room_pg_style_attr($palette, 'ember_light');
        $this->assertStringContainsString('--hw-pg-bg:' . $this->hex('abcdef'), $style);
        $this->assertStringNotContainsString($this->hex('112233'), $style);

        $cinder = hw_room_pg_style_attr($palette, 'cinder');
        $this->assertStringNotContainsString('--hw-pg-bg', $cinder);
    }

    public function test_other_packs_keep_the_pack_background(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1', 'hw_room_time' => 'day']);
        $style = hw_room_pg_style_attr($this->palette(), 'cinder');
        $this->assertStringNotContainsString('--hw-pg-bg', $style);
        $this->assertStringContainsString('--hw-pg-tint:' . $this->hex('aabbcc'), $style);
        $this->assertStringContainsString('--hw-pg-tint-rgb:170, 187, 204', $style);
        $this->assertStringContainsString('--hw-pg-accent:' . $this->hex('223344'), $style);
        $this->assertStringNotContainsString('--hw-pg-on-accent', $style);
        $this->assertStringNotContainsString('--hw-pg-text', $style);
        $this->assertOnlyPageChannels($style);
    }

    public function test_null_accent_is_omitted_so_the_token_wins(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $palette = $this->palette();
        $palette['accents']['midnight'] = null;
        $palette['on_accents']['midnight'] = null;
        $style = hw_room_pg_style_attr($palette, 'midnight');
        $this->assertStringContainsString('--hw-pg-tint:', $style);
        $this->assertStringNotContainsString('--hw-pg-accent', $style);
        $this->assertStringNotContainsString('--hw-pg-bg', $style);
    }

    public function test_rejected_values_cannot_escape_the_style(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $style = hw_room_pg_style_attr([
            'bg_light' => $this->hex('112233'),
            'tint' => $this->hex('aabbcc') . ';background:url(https://example.test/a)',
            'accents' => ['ember_light' => 'red'],
            'on_accents' => ['ember_light' => 'var(--hw-pg-accent)'],
            'text' => $this->hex('111111'),
        ], 'ember_light');
        $this->assertStringContainsString('--hw-pg-bg:' . $this->hex('112233'), $style);
        $this->assertStringNotContainsString('url(', $style);
        $this->assertStringNotContainsString('background', $style);
        $this->assertStringNotContainsString('var(', $style);
        $this->assertStringNotContainsString('--hw-pg-accent', $style);
        $this->assertStringNotContainsString('--hw-pg-text', $style);
        $this->assertSame('', hw_room_pg_style_attr(['tint' => 'expression(alert(1))'], 'cinder'));
        $this->assertSame('', hw_room_pg_style_attr($this->palette(), 'unknown'));
    }

    /**
     * Asset helpers are defined by another test file after Patchwork, so they
     * cannot be redefined in-process. This test defines them itself.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_kit_enqueues_after_tokens_only_when_on(): void {
        $this->boot();
        $off = [];
        $this->mockKitEnqueue($off);
        hw_room_enqueue_kit();
        $this->assertSame([], $off);

        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $on = [];
        $this->mockKitEnqueue($on);
        hw_room_enqueue_kit();
        $this->assertSame([
            [
                'kchw-hw-room',
                'http://example.test/CSS/HearthWriteRoom.css',
                ['kchw-hw-room-tokens'],
                '1',
            ],
        ], $on);
    }

    /**
     * @param array<int, array<int, mixed>> $calls
     */
    private function mockKitEnqueue(array &$calls): void {
        Monkey\Functions\when('kchw_hw_child_asset_uri')->alias(static function (string $relative): string {
            return 'http://example.test/' . $relative;
        });
        Monkey\Functions\when('kchw_hw_child_asset_ver')->justReturn('1');
        Monkey\Functions\when('wp_enqueue_style')->alias(static function () use (&$calls): void {
            $calls[] = func_get_args();
        });
    }

    /**
     * @param array<string, mixed> $state
     */
    private function boot(array $state = []): void {
        Monkey\tearDown();
        Monkey\setUp();
        hw_room_reset_request_cache();
        $_GET = [];
        $_COOKIE = [];
        if (array_key_exists('hw_room', $state)) {
            $_GET['hw_room'] = $state['hw_room'];
        }
        if (array_key_exists('hw_room_time', $state)) {
            $_GET['hw_room_time'] = $state['hw_room_time'];
        }
        Monkey\Functions\when('is_admin')->justReturn(false);
        Monkey\Functions\when('wp_doing_ajax')->justReturn(false);
        Monkey\Functions\when('is_user_logged_in')->justReturn(false);
        Monkey\Functions\when('current_user_can')->alias(static function ($cap) use ($state) {
            return $cap === 'manage_options' && !empty($state['manage_options']);
        });
        Monkey\Functions\when('wp_unslash')->returnArg(1);
        Monkey\Functions\when('sanitize_text_field')->alias(static function ($value) {
            return is_scalar($value) ? trim((string) $value) : '';
        });
        Monkey\Functions\when('apply_filters')->returnArg(2);
    }

    /**
     * @return array<string, mixed>
     */
    private function palette(): array {
        return [
            'v' => 2,
            'tint' => $this->hex('aabbcc'),
            'bg_dark' => $this->hex('010203'),
            'bg_light' => $this->hex('112233'),
            'accents' => [
                'ember_dark' => $this->hex('778899'),
                'ember_light' => $this->hex('445566'),
                'cinder' => $this->hex('223344'),
                'midnight' => $this->hex('556677'),
                'parchment' => $this->hex('8899aa'),
            ],
            'on_accents' => [
                'ember_dark' => $this->hex('221100'),
                'ember_light' => $this->hex('fff6e8'),
                'cinder' => null,
                'midnight' => $this->hex('001122'),
                'parchment' => $this->hex('221100'),
            ],
        ];
    }

    private function hex(string $digits): string {
        return '#' . strtolower($digits);
    }

    private function assertOnlyPageChannels(string $style): void {
        $this->assertNotSame('', $style);
        foreach (explode(';', $style) as $part) {
            $this->assertStringStartsWith('--hw-pg-', $part);
            $this->assertMatchesRegularExpression(
                '/^--hw-pg-[a-z0-9-]+:(?:#[0-9a-f]{6}|[0-9]{1,3}, [0-9]{1,3}, [0-9]{1,3})$/',
                $part
            );
        }
    }
}
