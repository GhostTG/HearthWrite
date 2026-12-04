<?php

use Brain\Monkey;

/**
 * hw_room_partial() and hw_room_defs_once(): flag gate, one defs sprite, cache key.
 */
final class RoomPartialTest extends HearthwriteUnitTestCase {

    /** @var array<string,mixed> */
    private $cache = [];

    /** @var int */
    private $cache_sets = 0;

    public static function set_up_before_class() {
        parent::set_up_before_class();
        self::require_module('HearthWriteRoom.php');
    }

    protected function tear_down() {
        $_GET = [];
        $this->cache = [];
        $this->cache_sets = 0;
        if (function_exists('hw_room_reset_request_cache')) {
            hw_room_reset_request_cache();
        }
        parent::tear_down();
    }

    public function test_flag_off_prints_nothing(): void {
        $this->boot(false);
        $this->expectOutputString('');
        hw_room_defs_once();
        hw_room_partial('paper-note');
        hw_room_partial('paper-ticket');
        hw_room_partial('mark-lamp');
    }

    public function test_two_partials_print_defs_once(): void {
        $this->boot(true);
        ob_start();
        hw_room_partial('paper-note');
        hw_room_partial('paper-ticket', ['class' => 'is-pinned']);
        $html = (string) ob_get_clean();

        $this->assertSame(1, substr_count($html, 'data-hw-defs="1"'));
        $this->assertSame(1, substr_count($html, 'data-hw-partial="paper-note"'));
        $this->assertSame(1, substr_count($html, 'data-hw-partial="paper-ticket"'));
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'aria-hidden="true"'));
        $this->assertStringContainsString('class="hw-paper hw-paper-ticket is-pinned"', $html);
        $this->assertSame(0, substr_count($html, '<script'));
        $this->assertSame(3, $this->cache_sets);
    }

    public function test_second_request_uses_the_versioned_cache(): void {
        $this->boot(true);
        ob_start();
        hw_room_partial('paper-tag');
        ob_end_clean();
        hw_room_reset_request_cache();
        $this->boot(true);
        ob_start();
        hw_room_partial('paper-tag');
        ob_end_clean();
        $this->assertSame(2, $this->cache_sets);
    }

    public function test_unsafe_names_and_missing_partials_print_nothing(): void {
        $this->boot(true);
        $this->expectOutputString('');
        hw_room_partial('../hw-defs');
        hw_room_partial('paper-note.svg');
        hw_room_partial('scene-home');
    }

    public function test_tint_marks_are_sixty_four_and_hidden(): void {
        $names = ['vessel', 'lamp', 'shelf', 'door', 'hearth', 'desk'];
        $root = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/assets/room/dist/partials/';
        foreach ($names as $name) {
            $svg = file_get_contents($root . 'mark-' . $name . '.svg');
            $this->assertIsString($svg);
            $this->assertStringContainsString('width="64"', $svg);
            $this->assertStringContainsString('height="64"', $svg);
            $this->assertStringContainsString('viewBox="0 0 64 64"', $svg);
            $this->assertStringContainsString('aria-hidden="true"', $svg);
            $this->assertStringContainsString('data-hw-partial="mark-' . $name . '"', $svg);
            $this->assertStringNotContainsString('#', $svg);
            $this->assertStringNotContainsString('<text', $svg);
            $this->assertStringNotContainsString('<animate', $svg);
            $this->assertStringNotContainsString('book', strtolower($svg));
        }

        $this->boot(true);
        ob_start();
        hw_room_partial('mark-shelf');
        hw_room_partial('mark-lamp', ['class' => 'is-quiet']);
        $html = (string) ob_get_clean();
        $this->assertSame(1, substr_count($html, 'data-hw-defs="1"'));
        $this->assertSame(1, substr_count($html, 'data-hw-partial="mark-shelf"'));
        $this->assertSame(1, substr_count($html, 'data-hw-partial="mark-lamp"'));
        $this->assertStringContainsString('is-quiet', $html);
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'aria-hidden="true"'));
    }

    public function test_unsafe_class_is_dropped(): void {
        $this->boot(true);
        ob_start();
        hw_room_partial('paper-note', ['class' => 'ok" onload="1']);
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('onload', $html);
        $this->assertStringContainsString('data-hw-partial="paper-note"', $html);
        $this->assertStringNotContainsString('ok"', $html);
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
        $cache = &$this->cache;
        $sets = &$this->cache_sets;
        Monkey\Functions\when('wp_cache_get')->alias(static function ($key, $group = '') use (&$cache) {
            $id = (string) $group . '|' . (string) $key;
            return array_key_exists($id, $cache) ? $cache[$id] : false;
        });
        Monkey\Functions\when('wp_cache_set')->alias(static function ($key, $value, $group = '') use (&$cache, &$sets) {
            $cache[(string) $group . '|' . (string) $key] = $value;
            $sets++;
            return true;
        });
    }
}
