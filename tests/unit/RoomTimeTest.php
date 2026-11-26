<?php

use Brain\Monkey;

/**
 * Room time, scheme and pack boot. Flag off stays a no-op.
 */
final class RoomTimeTest extends HearthwriteUnitTestCase {

    protected function tear_down() {
        $_GET = [];
        $_COOKIE = [];
        unset($GLOBALS['hw_unit_ui_theme']);
        if (function_exists('hw_room_reset_request_cache')) {
            hw_room_reset_request_cache();
        }
        parent::tear_down();
    }

    public function test_hour_boundaries_and_preference_override(): void {
        $this->boot();
        $cases = [
            4 => 'night',
            5 => 'dusk',
            6 => 'day',
            16 => 'day',
            17 => 'dusk',
            20 => 'dusk',
            21 => 'night',
            0 => 'night',
            23 => 'night',
        ];
        foreach ($cases as $hour => $expected) {
            $this->assertSame($expected, hw_room_resolve_time('auto', (int) $hour));
        }
        $this->assertSame('night', hw_room_resolve_time('night', 10));
        $this->assertSame('day', hw_room_resolve_time('day', 23));
        $this->assertSame('dusk', hw_room_resolve_time('dusk', 8));
    }

    public function test_bounds_filter_moves_dawn_and_rejects_a_bad_map(): void {
        $this->boot([
            'filters' => [
                'hw_room_time_bounds' => static function () {
                    return ['day' => 8, 'dusk' => 18, 'night' => 22];
                },
            ],
        ]);
        $this->assertSame('dusk', hw_room_resolve_time('auto', 7));
        $this->assertSame('day', hw_room_resolve_time('auto', 8));
        $this->assertSame('dusk', hw_room_resolve_time('auto', 21));
        $this->assertSame('night', hw_room_resolve_time('auto', 22));

        $this->boot([
            'filters' => [
                'hw_room_time_bounds' => static function () {
                    return 'nope';
                },
            ],
        ]);
        $this->assertSame('dusk', hw_room_resolve_time('auto', 5));
        $this->assertSame('day', hw_room_resolve_time('auto', 6));
    }

    public function test_preference_order_is_qa_then_meta_then_guest_cookie(): void {
        $this->boot([
            'manage_options' => true,
            'logged_in' => true,
            'user_id' => 9,
            'meta' => ['hw_room_time' => 'night'],
            'hw_room_time' => 'day',
            'cookie_time' => 'dusk',
        ]);
        $this->assertSame('day', hw_room_time_pref());

        $this->boot([
            'logged_in' => true,
            'user_id' => 9,
            'meta' => ['hw_room_time' => 'night'],
            'hw_room_time' => 'day',
            'cookie_time' => 'dusk',
        ]);
        $this->assertSame('night', hw_room_time_pref());

        $this->boot([
            'logged_in' => true,
            'user_id' => 9,
            'cookie_time' => 'day',
        ]);
        $this->assertSame('auto', hw_room_time_pref());

        $this->boot(['cookie_time' => 'night']);
        $this->assertSame('night', hw_room_time_pref());

        $this->boot(['hw_room_time' => 'day']);
        $this->assertSame('auto', hw_room_time_pref());
    }

    public function test_invalid_tz_is_rejected_and_a_listed_zone_is_kept(): void {
        $this->boot();
        foreach (['../etc/passwd', 'Not/AZone', 'utc', 'America/New_York/../x', ''] as $bad) {
            $_COOKIE['hw_tz'] = $bad;
            $this->assertSame('', hw_room_tz_cookie(), $bad);
        }
        $_COOKIE['hw_tz'] = ['UTC'];
        $this->assertSame('', hw_room_tz_cookie());

        $_COOKIE['hw_tz'] = 'UTC';
        $this->assertSame('UTC', hw_room_tz_cookie());
        $expected = (int) (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('G');
        $this->assertSame($expected, hw_room_clock_hour());

        unset($_COOKIE['hw_tz']);
        $this->assertNull(hw_room_clock_hour());
        $this->assertSame('dusk', hw_room_time_resolved());
    }

    public function test_pack_scheme_map_and_cinder_only_while_room_is_on(): void {
        $this->assertSame('light', hw_room_scheme_for('ember', 'day'));
        $this->assertSame('dark', hw_room_scheme_for('ember', 'dusk'));
        $this->assertSame('dark', hw_room_scheme_for('ember', 'night'));
        $this->assertSame('dark', hw_room_scheme_for('cinder', 'day'));
        $this->assertSame('dark', hw_room_scheme_for('midnight', 'day'));
        $this->assertSame('dark', hw_room_scheme_for('parchment', 'night'));

        $GLOBALS['hw_unit_ui_theme'] = 'ember';
        $this->boot([
            'logged_in' => true,
            'user_id' => 3,
            'meta' => ['hw_ui_theme' => 'cinder'],
        ]);
        $this->assertSame('ember', hw_room_pack_current());

        $this->boot([
            'manage_options' => true,
            'hw_room' => '1',
            'logged_in' => true,
            'user_id' => 3,
            'meta' => ['hw_ui_theme' => 'cinder'],
            'hw_room_time' => 'day',
        ]);
        $this->assertSame('cinder', hw_room_pack_current());
        $this->assertSame('dark', hw_room_scheme_for(hw_room_pack_current(), hw_room_time_resolved()));

        $this->boot([
            'manage_options' => true,
            'hw_room' => '1',
            'cookie_theme' => 'cinder',
        ]);
        $this->assertSame('cinder', hw_room_pack_current());

        $this->boot([
            'manage_options' => true,
            'hw_room' => '1',
            'logged_in' => true,
            'user_id' => 3,
            'meta' => ['hw_ui_theme' => 'cinder'],
            'hw_theme' => 'midnight',
        ]);
        $this->assertSame('midnight', hw_room_pack_current());
    }

    public function test_flag_off_source_is_unchanged_and_prints_no_script(): void {
        $this->boot(['cookie_theme' => 'cinder', 'cookie_time' => 'night', 'hw_tz' => 'UTC']);
        $html = 'lang="en-US" data-hw-theme="ember" data-hw-scheme="light" data-hw-time="day"';
        $this->assertSame($html, hw_room_language_attributes($html));
        $this->expectOutputString('');
        hw_room_print_boot_script();
    }

    public function test_non_scene_pages_drop_time_and_scene_pages_keep_it(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1', 'hw_room_time' => 'night']);
        $html = 'lang="en-US" data-hw-theme="midnight" data-hw-scheme="light" data-hw-time="day"';
        $stamped = hw_room_language_attributes($html);
        $this->assertStringNotContainsString('data-hw-time=', $stamped);
        $this->assertStringContainsString('data-hw-scheme="dark"', $stamped);
        $this->assertStringContainsString('data-hw-theme="midnight"', $stamped);
        $this->assertStringContainsString('data-hw-fx="full"', $stamped);

        Monkey\Functions\when('is_front_page')->justReturn(true);
        $home = hw_room_language_attributes('lang="en-US"');
        $this->assertStringContainsString('data-hw-time="night"', $home);
        $this->assertStringContainsString('data-hw-scheme="dark"', $home);

        Monkey\Functions\when('is_front_page')->justReturn(false);
        Monkey\Functions\when('hw_auth_is_page')->justReturn(true);
        $this->assertStringContainsString('data-hw-time="night"', hw_room_language_attributes('lang="en-US"'));

        Monkey\Functions\when('hw_auth_is_page')->justReturn(false);
        Monkey\Functions\when('is_page')->alias(static function ($slug) {
            return $slug === 'library';
        });
        $this->assertStringContainsString('data-hw-time="night"', hw_room_language_attributes('lang="en-US"'));

        Monkey\Functions\when('is_page')->justReturn(false);
        Monkey\Functions\when('hw_arena_request_is_hub')->justReturn(true);
        $this->assertStringContainsString('data-hw-time="night"', hw_room_language_attributes('lang="en-US"'));
    }

    public function test_ember_day_is_light_and_cinder_restamp_forces_dark(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1', 'hw_room_time' => 'day']);
        $day = hw_room_language_attributes('lang="en-US" data-hw-theme="ember" data-hw-scheme="dark"');
        $this->assertStringContainsString('data-hw-scheme="light"', $day);
        $this->assertStringContainsString('data-hw-theme="ember"', $day);

        $this->boot([
            'manage_options' => true,
            'hw_room' => '1',
            'logged_in' => true,
            'user_id' => 3,
            'meta' => ['hw_ui_theme' => 'cinder'],
            'hw_room_time' => 'day',
        ]);
        $cinder = hw_room_language_attributes('lang="en-US" data-hw-theme="ember" data-hw-scheme="light"');
        $this->assertStringContainsString('data-hw-theme="cinder"', $cinder);
        $this->assertStringContainsString('data-hw-scheme="dark"', $cinder);
        $this->assertStringNotContainsString('data-hw-theme="ember"', $cinder);
    }

    public function test_fx_qa_locks_and_boot_script_does_not_touch_the_reader(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1', 'hw_fx' => 'off', 'hw_room_time' => 'night']);
        $html = hw_room_language_attributes('lang="en-US"');
        $this->assertStringContainsString('data-hw-fx="off"', $html);
        $script = hw_room_boot_script();
        $this->assertStringContainsString('"fxLock":true', $script);
        $this->assertStringContainsString('"pref":"night"', $script);
        $this->assertStringContainsString('hw-ivory-hub-canvas', $script);
        $this->assertStringContainsString('pageshow', $script);
        $this->assertStringContainsString('SameSite=Lax', $script);
        $this->assertStringContainsString('Max-Age=31536000', $script);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $script);
        $this->assertStringContainsString('prefers-reduced-transparency: reduce', $script);
        $this->assertStringContainsString('prefers-contrast: more', $script);
        $this->assertStringContainsString('saveData', $script);
        $this->assertStringContainsString('deviceMemory', $script);
        $this->assertStringContainsString('hardwareConcurrency', $script);
        $this->assertStringNotContainsString('setThemeFromSiteScheme', $script);
        $this->assertStringNotContainsString('hw-reader-theme', $script);
        $this->assertStringNotContainsString('localStorage', $script);
        $this->assertStringContainsString('id="hw-room-boot"', $script);

        $this->boot(['manage_options' => true, 'hw_room' => '1', 'hw_fx' => 'nope']);
        $this->assertStringContainsString('data-hw-fx="full"', hw_room_language_attributes('lang="en-US"'));
        $this->assertStringContainsString('"fxLock":false', hw_room_boot_script());
    }

    public function test_boot_hook_is_head_priority_zero(): void {
        $seen = [];
        Monkey\Functions\when('add_filter')->justReturn(true);
        Monkey\Functions\when('add_action')->alias(static function ($hook, $callback, $priority = 10) use (&$seen) {
            $seen[] = [$hook, $callback, (int) $priority];
            return true;
        });
        hw_room_register_hooks();
        $this->assertContains(['wp_head', 'hw_room_print_boot_script', 0], $seen);
    }

    /**
     * @param array<string, mixed> $state
     * @return void
     */
    private function boot(array $state = []) {
        Monkey\tearDown();
        Monkey\setUp();
        hw_room_reset_request_cache();
        $_GET = [];
        $_COOKIE = [];
        foreach (['hw_room', 'hw_room_time', 'hw_theme', 'hw_fx'] as $key) {
            if (array_key_exists($key, $state)) {
                $_GET[$key] = $state[$key];
            }
        }
        if (array_key_exists('cookie_time', $state)) {
            $_COOKIE['hw_room_time'] = $state['cookie_time'];
        }
        if (array_key_exists('cookie_theme', $state)) {
            $_COOKIE['hw_ui_theme_guest'] = $state['cookie_theme'];
        }
        if (array_key_exists('hw_tz', $state)) {
            $_COOKIE['hw_tz'] = $state['hw_tz'];
        }
        Monkey\Functions\when('is_admin')->justReturn(false);
        Monkey\Functions\when('wp_doing_ajax')->justReturn(false);
        Monkey\Functions\when('is_front_page')->justReturn(false);
        Monkey\Functions\when('hw_homepage_is_bleed_page')->justReturn(false);
        Monkey\Functions\when('hw_auth_is_page')->justReturn(false);
        Monkey\Functions\when('hw_library_is_page')->justReturn(false);
        Monkey\Functions\when('is_page')->justReturn(false);
        Monkey\Functions\when('hw_arena_request_is_hub')->justReturn(false);
        Monkey\Functions\when('hw_collections_react_shell_active')->justReturn(
            !empty($state['collections_react_shell'])
        );
        Monkey\Functions\when('hw_explore_react_shell_active')->justReturn(
            !empty($state['explore_react_shell'])
        );
        Monkey\Functions\when('is_user_logged_in')->justReturn(!empty($state['logged_in']));
        Monkey\Functions\when('current_user_can')->alias(static function ($cap) use ($state) {
            return $cap === 'manage_options' && !empty($state['manage_options']);
        });
        Monkey\Functions\when('get_current_user_id')->justReturn((int) ($state['user_id'] ?? 0));
        $meta = isset($state['meta']) && is_array($state['meta']) ? $state['meta'] : [];
        Monkey\Functions\when('get_user_meta')->alias(static function ($user_id, $key, $single = true) use ($meta) {
            unset($user_id, $single);
            return $meta[$key] ?? '';
        });
        Monkey\Functions\when('wp_unslash')->returnArg(1);
        Monkey\Functions\when('sanitize_text_field')->alias(static function ($value) {
            return is_scalar($value) ? trim((string) $value) : '';
        });
        $filters = isset($state['filters']) && is_array($state['filters']) ? $state['filters'] : [];
        Monkey\Functions\when('apply_filters')->alias(static function ($hook, $value) use ($filters) {
            if (isset($filters[$hook]) && is_callable($filters[$hook])) {
                return $filters[$hook]($value);
            }
            return $value;
        });
    }
}

if (!function_exists('hw_ui_theme_current')) {
    /**
     * Stand-in for the legacy fold. Tests set $GLOBALS['hw_unit_ui_theme'].
     *
     * @return string
     */
    function hw_ui_theme_current() {
        return isset($GLOBALS['hw_unit_ui_theme']) ? (string) $GLOBALS['hw_unit_ui_theme'] : 'ember';
    }
}
