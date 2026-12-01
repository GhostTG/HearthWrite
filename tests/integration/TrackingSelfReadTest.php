<?php

/**
 * Authors must not count as unique readers of their own stories (gamification §5.3).
 */
final class TrackingSelfReadTest extends HearthwriteTestCase {

    /** @var int */
    private $author_id;

    /** @var int */
    private $story_id;

    /** @var int */
    private $chapter_id;

    public function set_up() {
        parent::set_up();
        $this->author_id = (int) self::factory()->user->create();
        $this->story_id = $this->make_story(['post_author' => $this->author_id]);
        $this->chapter_id = $this->make_chapter($this->story_id, ['post_author' => $this->author_id]);
        update_post_meta($this->chapter_id, 'story', $this->story_id);
        if (function_exists('hw_tracking_install_tables')) {
            delete_option('hw_tracking_storage_version');
            hw_tracking_install_tables();
        }
    }

    public function test_author_open_does_not_add_unique_reader_marks_or_counts(): void {
        $rk = $this->become_user($this->author_id);
        $this->assertTrue(function_exists('hw_tracking_record_chapter_open'));

        hw_tracking_record_chapter_open($this->chapter_id, $this->story_id, $rk);

        global $wpdb;
        $marks = hw_tracking_table('hw_tracking_marks');
        $story_marks = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$marks}
             WHERE story_id = %d AND mark_type = 'hw_story_unique_reader_keys' AND reader_key = %s",
            $this->story_id,
            $rk
        ));
        $chapter_marks = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$marks}
             WHERE chapter_id = %d AND mark_type = 'hw_chapter_unique_reader_keys' AND reader_key = %s",
            $this->chapter_id,
            $rk
        ));

        $this->assertSame(0, $story_marks);
        $this->assertSame(0, $chapter_marks);
        $this->assertSame(0, $this->meta_int($this->story_id, 'hw_story_unique_reader_count'));
        $this->assertSame(0, $this->meta_int($this->chapter_id, 'hw_chapter_unique_reader_count'));
    }

    public function test_other_reader_still_counts(): void {
        $reader_id = (int) self::factory()->user->create();
        $rk = $this->become_user($reader_id);

        hw_tracking_record_chapter_open($this->chapter_id, $this->story_id, $rk);

        $this->assertSame(1, $this->meta_int($this->story_id, 'hw_story_unique_reader_count'));
        $this->assertSame(1, $this->meta_int($this->chapter_id, 'hw_chapter_unique_reader_count'));
    }

    public function test_recount_excludes_author_self_marks(): void {
        global $wpdb;
        $marks = hw_tracking_table('hw_tracking_marks');
        $rk = 'user_' . $this->author_id;
        $now = current_time('mysql');
        $wpdb->insert($marks, [
            'story_id' => $this->story_id,
            'chapter_id' => 0,
            'reader_key' => $rk,
            'mark_type' => 'hw_story_unique_reader_keys',
            'created_at' => $now,
        ]);
        $other = 'user_' . (int) self::factory()->user->create();
        $wpdb->insert($marks, [
            'story_id' => $this->story_id,
            'chapter_id' => 0,
            'reader_key' => $other,
            'mark_type' => 'hw_story_unique_reader_keys',
            'created_at' => $now,
        ]);
        update_post_meta($this->story_id, 'hw_story_unique_reader_count', 2);

        $out = hw_tracking_recount_story_unique_readers($this->story_id);
        $this->assertSame(1, (int) $out['story_unique']);
        $this->assertSame(1, $this->meta_int($this->story_id, 'hw_story_unique_reader_count'));
    }

    public function test_cleanup_is_idempotent_and_removes_self_marks(): void {
        global $wpdb;
        $marks = hw_tracking_table('hw_tracking_marks');
        $rk = 'user_' . $this->author_id;
        $now = current_time('mysql');
        $wpdb->insert($marks, [
            'story_id' => $this->story_id,
            'chapter_id' => 0,
            'reader_key' => $rk,
            'mark_type' => 'hw_story_unique_reader_keys',
            'created_at' => $now,
        ]);
        update_post_meta($this->story_id, 'hw_story_unique_reader_count', 1);
        delete_option('hw_tracking_self_reader_cleanup_v');

        $first = hw_tracking_cleanup_self_readers(['force' => true]);
        $this->assertSame('ok', $first['status']);
        $this->assertGreaterThanOrEqual(1, (int) $first['deleted']);
        $this->assertSame(0, $this->meta_int($this->story_id, 'hw_story_unique_reader_count'));
        $this->assertSame(1, (int) get_option('hw_tracking_self_reader_cleanup_v', 0));

        $second = hw_tracking_cleanup_self_readers([]);
        $this->assertTrue(!empty($second['skipped']));
        $this->assertSame(0, (int) $second['deleted']);
    }
}
