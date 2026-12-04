<?php

use Brain\Monkey;

/**
 * Room flag precedence, surface allow-list, and flag-off no-op stamps.
 */
final class RoomFlagTest extends HearthwriteUnitTestCase {

    /** @var string */
    private $theme_dir = '';

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteRoom.php');
    }

    protected function tear_down() {
        $_GET = [];
        if (function_exists('hw_room_reset_request_cache')) {
            hw_room_reset_request_cache();
        }
        if ($this->theme_dir !== '' && is_dir($this->theme_dir)) {
            $this->remove_tree($this->theme_dir);
            $this->theme_dir = '';
        }
        parent::tear_down();
    }

    public function test_functions_php_loads_room_after_ui_theme_unconditionally(): void {
        $functions = file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/functions.php');
        $this->assertIsString($functions);
        $ui = strpos($functions, "kchw_hw_require_child_php('HearthWriteUiTheme.php')");
        $room = strpos($functions, "kchw_hw_require_child_php('HearthWriteRoom.php')");
        $this->assertIsInt($ui);
        $this->assertIsInt($room);
        $this->assertGreaterThan($ui, $room);
        $this->assertStringContainsString("if (!function_exists('hw_room_ui_enabled'))", $functions);
    }

    public function test_flag_off_by_default(): void {
        $this->boot();
        $this->assertFalse(hw_room_ui_enabled());
        $this->assertFalse(hw_room_surface_enabled('story'));
    }

    public function test_admin_query_turns_room_on_and_zero_is_off(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $this->assertTrue(hw_room_ui_enabled());

        $this->boot(['manage_options' => true, 'hw_room' => '0']);
        $this->assertFalse(hw_room_ui_enabled());
    }

    public function test_guest_query_is_ignored_and_invalid_value_falls_through(): void {
        $this->boot(['hw_room' => '1']);
        $this->assertFalse(hw_room_ui_enabled());

        $this->boot([
            'manage_options' => true,
            'hw_room' => 'yes',
            'logged_in' => true,
            'user_id' => 4,
            'beta' => '1',
        ]);
        $this->assertTrue(hw_room_ui_enabled());
    }

    public function test_logged_in_user_without_debug_cannot_use_query(): void {
        $this->boot(['logged_in' => true, 'user_id' => 4, 'hw_room' => '1']);
        $this->assertNull(hw_room_query_override());
        $this->assertFalse(hw_room_ui_enabled());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_debug_logged_in_user_may_use_query(): void {
        define('WP_DEBUG', true);
        $this->boot(['logged_in' => true, 'user_id' => 4, 'hw_room' => '1']);
        $this->assertTrue(hw_room_ui_qa_allowed());
        $this->assertTrue(hw_room_ui_enabled());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_any_visitor_constant_lets_a_guest_use_query(): void {
        define('HW_ROOM_QA_ANY_VISITOR', true);
        $this->boot(['hw_room' => '1']);
        $this->assertTrue(hw_room_ui_enabled());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_query_zero_beats_constant_and_constant_beats_meta(): void {
        define('HW_ROOM_UI', true);
        $this->boot(['manage_options' => true, 'hw_room' => '0', 'logged_in' => true, 'user_id' => 2, 'beta' => '1']);
        $this->assertFalse(hw_room_ui_enabled());

        hw_room_reset_request_cache();
        $_GET = [];
        $this->assertTrue(hw_room_ui_enabled());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_constant_off_beats_beta_meta(): void {
        define('HW_ROOM_UI', false);
        $this->boot(['logged_in' => true, 'user_id' => 2, 'beta' => '1']);
        $this->assertFalse(hw_room_ui_enabled());
    }

    public function test_beta_meta_on_and_explicit_off_beats_filter(): void {
        $this->boot(['logged_in' => true, 'user_id' => 8, 'beta' => '1']);
        $this->assertTrue(hw_room_ui_enabled());

        $this->boot([
            'logged_in' => true,
            'user_id' => 8,
            'beta' => '0',
            'filters' => ['hw_room_ui_enabled' => static function () {
                return true;
            }],
        ]);
        $this->assertFalse(hw_room_ui_enabled());
    }

    public function test_missing_meta_uses_filter_default_off(): void {
        $this->boot([
            'logged_in' => true,
            'user_id' => 8,
            'beta' => '',
            'filters' => ['hw_room_ui_enabled' => static function () {
                return true;
            }],
        ]);
        $this->assertTrue(hw_room_ui_enabled());

        $this->boot(['logged_in' => true, 'user_id' => 8, 'beta' => '']);
        $this->assertFalse(hw_room_ui_enabled());
    }

    public function test_wp_admin_is_off_unless_ajax(): void {
        $this->boot(['is_admin' => true, 'manage_options' => true, 'hw_room' => '1']);
        $this->assertFalse(hw_room_ui_enabled());

        $this->boot(['is_admin' => true, 'ajax' => true, 'manage_options' => true, 'hw_room' => '1']);
        $this->assertTrue(hw_room_ui_enabled());
    }

    public function test_enabled_result_is_cached_for_the_request(): void {
        $this->boot(['logged_in' => true, 'user_id' => 3, 'beta' => '1']);
        $this->assertTrue(hw_room_ui_enabled());
        $_GET['hw_room'] = '0';
        $this->assertTrue(hw_room_ui_enabled());
        hw_room_reset_request_cache();
        $this->boot(['manage_options' => true, 'hw_room' => '0']);
        $this->assertFalse(hw_room_ui_enabled());
    }

    public function test_every_surface_defaults_on_only_while_the_room_is_on(): void {
        $this->boot();
        $this->assertFalse(hw_room_surface_enabled('home'));

        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $this->assertTrue(hw_room_surface_default('story'));
        $this->assertTrue(hw_room_surface_enabled('Home'));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_surfaces_constant_parses_a_comma_list(): void {
        define('HW_ROOM_SURFACES', 'Home, story');
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $this->assertTrue(hw_room_surface_default('home'));
        $this->assertTrue(hw_room_surface_enabled('story'));
        $this->assertFalse(hw_room_surface_enabled('explore'));

        $this->boot();
        $this->assertFalse(hw_room_surface_enabled('home'));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_empty_surfaces_constant_allows_none(): void {
        define('HW_ROOM_SURFACES', '');
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $this->assertFalse(hw_room_surface_default('home'));
        $this->assertFalse(hw_room_surface_enabled('story'));
    }

    public function test_surface_filter_can_turn_a_default_off(): void {
        $this->boot([
            'manage_options' => true,
            'hw_room' => '1',
            'filters' => ['hw_room_surface_enabled' => static function () {
                return false;
            }],
        ]);
        $this->assertFalse(hw_room_surface_enabled('home'));
    }

    public function test_beta_does_not_enable_room_paint_on_shipped_hubs(): void {
        $this->boot(['logged_in' => true, 'user_id' => 1, 'beta' => '1']);
        Monkey\Functions\when('hw_collections_react_shell_active')->justReturn(true);
        Monkey\Functions\when('hw_explore_react_shell_active')->justReturn(false);
        $this->assertSame('beta', hw_room_ui_enablement_source());
        $this->assertTrue(hw_room_ui_enabled());
        $this->assertFalse(hw_room_surface_enabled('collections'));
        $this->assertFalse(hw_room_surface_enabled('explore'));
        $this->assertFalse(hw_room_request_paint_enabled());

        // Batch 2: even QA query / HW_ROOM_UI cannot remount Room on Explore/Collections hubs.
        hw_room_reset_request_cache();
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        Monkey\Functions\when('hw_explore_react_shell_active')->justReturn(true);
        Monkey\Functions\when('hw_collections_react_shell_active')->justReturn(false);
        $this->assertSame('query', hw_room_ui_enablement_source());
        $this->assertFalse(hw_room_surface_enabled('explore'));
        $this->assertFalse(hw_room_surface_enabled('collections'));
        $this->assertFalse(hw_room_request_paint_enabled());
    }

    public function test_hooks_register_after_ui_theme_and_enqueue_late(): void {
        $seen = [];
        Monkey\Functions\when('add_filter')->alias(static function ($hook, $callback, $priority = 10) use (&$seen) {
            $seen[] = [$hook, $callback, (int) $priority];
            return true;
        });
        Monkey\Functions\when('add_action')->alias(static function ($hook, $callback, $priority = 10) use (&$seen) {
            $seen[] = [$hook, $callback, (int) $priority];
            return true;
        });
        hw_room_register_hooks();
        $this->assertContains(['language_attributes', 'hw_room_language_attributes', 21], $seen);
        $this->assertContains(['body_class', 'hw_room_body_class', 10], $seen);
        $this->assertContains(['wp_enqueue_scripts', 'hw_room_enqueue_tokens', 11], $seen);
        $this->assertContains(['wp_enqueue_scripts', 'hw_room_enqueue_kit', 12], $seen);
        $this->assertContains(['wp_enqueue_scripts', 'hw_room_enqueue_scene_tokens', 11], $seen);
        $this->assertContains(['wp_head', 'hw_room_preload_cormorant', 1], $seen);
    }

    public function test_flag_off_does_not_stamp_enqueue_or_preload(): void {
        $this->boot();
        Monkey\Functions\expect('wp_enqueue_style')->never();
        $html = 'lang="en-US"';
        $this->assertSame($html, hw_room_language_attributes($html));
        $classes = ['home', 'wp-theme-kadence'];
        $this->assertSame($classes, hw_room_body_class($classes));
        hw_room_enqueue_tokens();
        hw_room_enqueue_kit();
        Monkey\Functions\when('is_front_page')->justReturn(true);
        hw_room_enqueue_scene_tokens();
        $this->expectOutputString('');
        hw_room_print_boot_script();
        hw_room_preload_cormorant();
    }

    public function test_flag_on_stamps_html_and_body_without_duplicating(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $this->assertSame(
            'lang="en-US" data-hw-scheme="dark" data-hw-fx="full" data-hw-room="1"',
            hw_room_language_attributes('lang="en-US"')
        );
        $this->assertSame(
            'lang="en-US" data-hw-room="1" data-hw-scheme="dark" data-hw-fx="full"',
            hw_room_language_attributes('lang="en-US" data-hw-room="1"')
        );
        $this->assertSame(
            ['home', 'hw-room'],
            hw_room_body_class(['home', 'hw-room'])
        );
        $this->assertSame(['single-story', 'hw-room'], hw_room_body_class(['single-story']));
    }

    public function test_admin_screen_is_not_stamped(): void {
        $this->boot(['is_admin' => true, 'manage_options' => true, 'hw_room' => '1']);
        $html = 'lang="en-US" class="wp-toolbar"';
        $this->assertSame($html, hw_room_language_attributes($html));
        $this->assertSame(['wp-admin'], hw_room_body_class(['wp-admin']));
    }

    public function test_enqueue_handle_depends_on_controls_only_when_on(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $calls = [];
        Monkey\Functions\when('wp_enqueue_style')->alias(static function () use (&$calls) {
            $calls[] = func_get_args();
        });
        hw_room_enqueue_tokens();
        $this->assertSame([
            [
                'kchw-hw-room-tokens',
                'https://example.test/CSS/HearthWriteRoomTokens.css',
                ['kchw-hw-controls'],
                'test-ver',
            ],
        ], $calls);
    }

    public function test_kit_sheet_follows_tokens_only_when_on(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $calls = [];
        Monkey\Functions\when('wp_enqueue_style')->alias(static function () use (&$calls) {
            $calls[] = func_get_args();
        });
        hw_room_enqueue_kit();
        $this->assertSame([
            [
                'kchw-hw-room',
                'https://example.test/CSS/HearthWriteRoom.css',
                ['kchw-hw-room-tokens'],
                'test-ver',
            ],
        ], $calls);
    }

    public function test_generated_scene_selectors_target_html_not_the_body_class(): void {
        $css = file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/assets/room/dist/room-tokens.css');
        $this->assertIsString($css);
        $this->assertStringContainsString('do not edit', $css);
        $this->assertDoesNotMatchRegularExpression('/\.hw-room\[data-hw-theme/', $css);
        $count = preg_match_all(
            '/:root\[data-hw-room="1"\]\[data-hw-theme="(ember|cinder|midnight|parchment)"\]\[data-hw-time="(day|dusk|night)"\]\{/',
            $css,
            $matches
        );
        $this->assertSame(12, $count);
        $pairs = [];
        foreach ($matches[1] as $index => $pack) {
            $pairs[] = $pack . '/' . $matches[2][$index];
        }
        sort($pairs);
        $expected = [];
        foreach (['cinder', 'ember', 'midnight', 'parchment'] as $pack) {
            foreach (['day', 'dusk', 'night'] as $time) {
                $expected[] = $pack . '/' . $time;
            }
        }
        $this->assertSame($expected, $pairs);
        $this->assertStringContainsString('--hw-room-wall-a:', $css);
        $this->assertStringContainsString('--hw-spine-0:', $css);
        $this->assertStringContainsString('--hw-spine-11:', $css);
        $this->assertStringContainsString('--hw-lamp:', $css);
        $this->assertStringContainsString('--hw-fire:', $css);
        $this->assertDoesNotMatchRegularExpression('/--hw-room-wall:/', $css);
    }

    public function test_scene_tokens_enqueue_on_home_with_the_manifest_version(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        Monkey\Functions\when('is_front_page')->justReturn(true);
        $this->stub_scene_dist('abc123def0');
        $calls = [];
        Monkey\Functions\when('wp_enqueue_style')->alias(static function () use (&$calls) {
            $calls[] = func_get_args();
        });
        hw_room_enqueue_scene_tokens();
        $this->assertSame([
            [
                'kchw-hw-room-scene-tokens',
                'https://example.test/assets/room/dist/room-tokens.css',
                [],
                'abc123def0',
            ],
        ], $calls);
    }

    public function test_scene_tokens_enqueue_on_auth_library_and_weekly_prompt(): void {
        $cases = [
            'auth' => static function () {
                Monkey\Functions\when('hw_auth_is_page')->justReturn(true);
            },
            'library' => static function () {
                Monkey\Functions\when('is_page')->alias(static function ($slug) {
                    return $slug === 'library';
                });
            },
            'weekly-prompt' => static function () {
                Monkey\Functions\when('hw_arena_request_is_hub')->justReturn(true);
            },
        ];
        foreach ($cases as $mark => $prime) {
            $this->boot(['manage_options' => true, 'hw_room' => '1']);
            $prime();
            $this->stub_scene_dist('abc123def0');
            $calls = [];
            Monkey\Functions\when('wp_enqueue_style')->alias(static function () use (&$calls) {
                $calls[] = func_get_args();
            });
            hw_room_enqueue_scene_tokens();
            $this->assertCount(1, $calls, $mark);
            $this->assertSame('kchw-hw-room-scene-tokens', $calls[0][0], $mark);
        }
    }

    public function test_scene_tokens_are_not_requested_off_flag_or_off_scene(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $this->stub_scene_dist('abc123def0');
        $off_scene = [];
        Monkey\Functions\when('wp_enqueue_style')->alias(static function () use (&$off_scene) {
            $off_scene[] = func_get_args();
        });
        hw_room_enqueue_scene_tokens();
        $this->assertSame([], $off_scene);

        $this->boot();
        Monkey\Functions\when('is_front_page')->justReturn(true);
        $this->stub_scene_dist('abc123def0');
        $flag_off = [];
        Monkey\Functions\when('wp_enqueue_style')->alias(static function () use (&$flag_off) {
            $flag_off[] = func_get_args();
        });
        hw_room_enqueue_scene_tokens();
        $this->assertSame([], $flag_off);
    }

    public function test_scene_tokens_skip_when_the_manifest_version_is_unusable(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        Monkey\Functions\when('is_front_page')->justReturn(true);
        $this->stub_scene_dist('not-a-version');
        $calls = [];
        Monkey\Functions\when('wp_enqueue_style')->alias(static function () use (&$calls) {
            $calls[] = func_get_args();
        });
        hw_room_enqueue_scene_tokens();
        $this->assertSame([], $calls);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_scene_tokens_skip_when_the_surface_allow_list_excludes_it(): void {
        define('HW_ROOM_SURFACES', 'story');
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        Monkey\Functions\when('is_front_page')->justReturn(true);
        $this->stub_scene_dist('abc123def0');
        $calls = [];
        Monkey\Functions\when('wp_enqueue_style')->alias(static function () use (&$calls) {
            $calls[] = func_get_args();
        });
        hw_room_enqueue_scene_tokens();
        $this->assertSame([], $calls);
    }

    public function test_cormorant_parser_keeps_latin_600_and_skips_ext_and_italic(): void {
        $css = <<<'CSS'
@font-face {
  font-family: 'Cormorant Garamond';
  font-style: italic;
  font-weight: 400;
  src: url(../assets/fonts/cormorant-400-italic-latin.woff2) format('woff2');
  unicode-range: U+0000-00FF;
}
@font-face {
  font-family: "Cormorant Garamond";
  font-style: normal;
  font-weight: 600;
  src: url(../assets/fonts/cormorant-600-latin.woff2) format('woff2');
  unicode-range: U+0000-00FF, U+0131;
}
@font-face {
  font-family: 'Cormorant Garamond';
  font-style: normal;
  font-weight: 600;
  src: url(../assets/fonts/cormorant-600-ext.woff2) format('woff2');
  unicode-range: U+0100-024F;
}
CSS;
        $this->assertSame(
            'assets/fonts/cormorant-600-latin.woff2',
            hw_room_cormorant_600_latin_relative_from_css($css)
        );
        $this->assertSame('', hw_room_cormorant_600_latin_relative_from_css(''));
    }

    public function test_preload_is_absent_until_the_latin_file_is_readable(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $this->stub_theme_with_font(false);
        $this->expectOutputString('');
        hw_room_preload_cormorant();
    }

    public function test_preload_prints_only_the_readable_latin_face_when_on(): void {
        $this->boot(['manage_options' => true, 'hw_room' => '1']);
        $this->stub_theme_with_font(true);
        $this->expectOutputString(
            '<link rel="preload" href="https://example.test/assets/fonts/cormorant-600-latin.woff2" as="font" type="font/woff2" crossorigin="anonymous">' . "\n"
        );
        hw_room_preload_cormorant();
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
        if (array_key_exists('hw_room', $state)) {
            $_GET['hw_room'] = $state['hw_room'];
        }
        Monkey\Functions\when('is_admin')->justReturn(!empty($state['is_admin']));
        Monkey\Functions\when('wp_doing_ajax')->justReturn(!empty($state['ajax']));
        Monkey\Functions\when('is_user_logged_in')->justReturn(!empty($state['logged_in']));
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
        Monkey\Functions\when('current_user_can')->alias(static function ($cap) use ($state) {
            return $cap === 'manage_options' && !empty($state['manage_options']);
        });
        Monkey\Functions\when('get_current_user_id')->justReturn((int) ($state['user_id'] ?? 0));
        $beta = array_key_exists('beta', $state) ? $state['beta'] : '';
        Monkey\Functions\when('get_user_meta')->alias(static function ($user_id, $key, $single) use ($beta) {
            unset($user_id, $single);
            return $key === 'hw_room_beta' ? $beta : '';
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
        Monkey\Functions\when('esc_url')->returnArg(1);
    }

    /**
     * @param bool $write_font
     * @return void
     */
    /**
     * @param string $version
     * @return void
     */
    private function stub_scene_dist($version) {
        if ($this->theme_dir !== '' && is_dir($this->theme_dir)) {
            $this->remove_tree($this->theme_dir);
            $this->theme_dir = '';
        }
        $this->theme_dir = sys_get_temp_dir() . '/hw-room-scene-' . bin2hex(random_bytes(4));
        mkdir($this->theme_dir . '/assets/room/dist', 0777, true);
        file_put_contents($this->theme_dir . '/assets/room/dist/room-tokens.css', "/* do not edit */\n");
        file_put_contents(
            $this->theme_dir . '/assets/room/dist/manifest.json',
            json_encode(['version' => $version, 'files' => []])
        );
        Monkey\Functions\when('get_stylesheet_directory')->justReturn($this->theme_dir);
        Monkey\Functions\when('get_stylesheet_directory_uri')->justReturn('https://example.test');
    }

    /**
     * @param bool $write_font
     * @return void
     */
    private function stub_theme_with_font($write_font) {
        $this->theme_dir = sys_get_temp_dir() . '/hw-room-flag-' . bin2hex(random_bytes(4));
        mkdir($this->theme_dir . '/CSS', 0777, true);
        mkdir($this->theme_dir . '/assets/fonts', 0777, true);
        $css = <<<'CSS'
@font-face {
  font-family: 'Cormorant Garamond';
  font-style: normal;
  font-weight: 600;
  src: url(../assets/fonts/cormorant-600-latin.woff2) format('woff2');
  unicode-range: U+0000-00FF, U+0131;
}
CSS;
        file_put_contents($this->theme_dir . '/CSS/HearthWriteFonts.css', $css);
        if ($write_font) {
            file_put_contents($this->theme_dir . '/assets/fonts/cormorant-600-latin.woff2', 'x');
        }
        $dir = $this->theme_dir;
        Monkey\Functions\when('get_stylesheet_directory')->justReturn($dir);
        Monkey\Functions\when('get_stylesheet_directory_uri')->justReturn('https://example.test');
        hw_room_reset_request_cache();
    }

    /**
     * @param string $dir
     * @return void
     */
    private function remove_tree($dir) {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->remove_tree($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}

if (!function_exists('kchw_hw_child_asset_uri')) {
    /**
     * @param string $relative
     * @return string
     */
    function kchw_hw_child_asset_uri($relative) {
        return 'https://example.test/' . ltrim((string) $relative, '/');
    }
}

if (!function_exists('kchw_hw_child_asset_ver')) {
    /**
     * @param string $relative
     * @return string
     */
    function kchw_hw_child_asset_ver($relative) {
        unset($relative);
        return 'test-ver';
    }
}
