<?php

/**
 * Guards the integration harness itself: if this fails, every other
 * integration test result is meaningless.
 */
final class BootstrapTest extends HearthwriteTestCase {

    public function test_hearthwrite_modules_are_loaded() {
        $this->assertTrue(function_exists('hw_table_name'), 'CoreFoundation did not load');
        $this->assertTrue(function_exists('hw_ajax_track_chapter_open'), 'Tracking1 did not load');
        $this->assertTrue(function_exists('hw_calculate_story_metrics'), 'MetricsEngine did not load');
        $this->assertTrue(function_exists('hw_rate_limit_allow'), 'RateLimit did not load');
        $this->assertTrue(function_exists('hw_calling_score_quarantine'), 'QuestBoard did not load');
    }

    public function test_scalable_tables_exist() {
        global $wpdb;
        foreach (['hw_reader_interactions', 'hw_review_votes', 'hw_chapter_likes', 'hw_reader_lists'] as $suffix) {
            $table = hw_table_name($suffix);
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
            $this->assertSame($table, $found, $suffix . ' was not installed');
        }
    }

    public function test_story_and_chapter_post_types_are_available() {
        $this->assertTrue(post_type_exists('story'));
        $this->assertTrue(post_type_exists('chapter'));

        $story_id = $this->make_story();
        $chapter_id = $this->make_chapter($story_id);

        $this->assertSame('story', get_post_type($story_id));
        $this->assertSame($story_id, $this->meta_int($chapter_id, 'chapter_story'));
    }

    public function test_reader_key_follows_current_identity() {
        $guest = $this->become_guest('bootstrap');
        $this->assertSame($guest, hw_current_user_or_guest_key());

        $user_id = self::factory()->user->create();
        $this->assertSame($this->become_user($user_id), hw_current_user_or_guest_key());
    }
}
