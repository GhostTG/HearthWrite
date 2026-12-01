<?php

/**
 * Reading streak must not tick from login or Home — only from real reading.
 */
final class StreakTouchSourcesTest extends HearthwriteTestCase {

    /** @var int */
    private $user_id;

    public function set_up() {
        parent::set_up();
        $this->user_id = (int) self::factory()->user->create();
        $this->become_user($this->user_id);
        delete_user_meta($this->user_id, 'hw_reader_streak_days');
        delete_user_meta($this->user_id, 'hw_reader_streak_last_day');
        delete_user_meta($this->user_id, 'hw_reader_streak_longest');
        delete_user_meta($this->user_id, 'hw_reader_streak_day_log');
    }

    public function test_home_ritual_is_read_only(): void {
        $this->assertTrue(function_exists('hw_home_get_reading_ritual'));
        $before = (int) get_user_meta($this->user_id, 'hw_reader_streak_days', true);
        $ritual = hw_home_get_reading_ritual(0, '');
        $after = (int) get_user_meta($this->user_id, 'hw_reader_streak_days', true);
        $last = (string) get_user_meta($this->user_id, 'hw_reader_streak_last_day', true);

        $this->assertSame($before, $after);
        $this->assertSame('', $last);
        $this->assertSame(0, (int) ($ritual['streak_days'] ?? -1));
    }

    public function test_wp_login_hook_does_not_touch_streak(): void {
        $user = get_user_by('id', $this->user_id);
        $this->assertInstanceOf(WP_User::class, $user);
        do_action('wp_login', $user->user_login, $user);

        $this->assertSame(0, (int) get_user_meta($this->user_id, 'hw_reader_streak_days', true));
        $this->assertSame('', (string) get_user_meta($this->user_id, 'hw_reader_streak_last_day', true));
    }

    public function test_chapter_completion_still_ticks_streak(): void {
        $this->assertTrue(function_exists('hw_reader_streak_touch'));
        $days = hw_reader_streak_touch($this->user_id);
        $this->assertSame(1, $days);
        $this->assertSame(1, (int) get_user_meta($this->user_id, 'hw_reader_streak_days', true));
        $this->assertNotSame('', (string) get_user_meta($this->user_id, 'hw_reader_streak_last_day', true));
    }
}
