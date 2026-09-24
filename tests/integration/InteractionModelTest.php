<?php

/**
 * Locks the story_interaction retirement.
 *
 * The dual model wrote every interaction twice: a CPT post with meta, and a row
 * in hw_reader_interactions. Phase 2.2 stops the CPT write per type. The risk is
 * not the write — it is that removal used to work by side effect. Callers ran
 * `wp_delete_post()` and relied on before_delete_post to clear the table row and
 * decrement the counters. With no post to delete, an unfollow would appear to
 * succeed while the row and the counter stayed. These tests assert the two paths
 * produce identical observable state.
 */
final class InteractionModelTest extends HearthwriteTestCase {

    /** @var int */
    private $story_id;

    /** @var int */
    private $user_id;

    /** @var string */
    private $reader_key;

    public function set_up() {
        parent::set_up();
        $this->story_id = $this->make_story();
        $this->user_id = (int) self::factory()->user->create();
        $this->reader_key = $this->become_user($this->user_id);
        delete_option('hw_interactions_cpt_writes');
        remove_all_filters('hw_interactions_cpt_writes_enabled');
        remove_all_filters('hw_interactions_cpt_types');
    }

    public function tear_down() {
        delete_option('hw_interactions_cpt_writes');
        remove_all_filters('hw_interactions_cpt_writes_enabled');
        remove_all_filters('hw_interactions_cpt_types');
        parent::tear_down();
    }

    private function disable_cpt_writes() {
        update_option('hw_interactions_cpt_writes', '0', false);
    }

    /* --------------------------------------------------------------------
       The flag
    -------------------------------------------------------------------- */

    public function test_writes_stay_on_until_the_backfill_verifies() {
        // Unset, not '1'. An install that never ran the backfill must keep both
        // writes rather than silently degrade to a table-only model.
        $this->assertSame('', get_option('hw_interactions_cpt_writes', ''));
        $this->assertTrue(hw_interactions_cpt_writes_enabled('follow'));
    }

    public function test_chapter_progress_keeps_writing_after_the_flip() {
        $this->disable_cpt_writes();

        // hw_tracking_state is keyed per chapter, not per reader-story, so
        // progress has no table home yet. It must not be retired by a flag that
        // was flipped for the types that do.
        $this->assertTrue(hw_interactions_cpt_writes_enabled('chapter_progress'));
        $this->assertFalse(hw_interactions_cpt_writes_enabled('follow'));
        $this->assertContains('chapter_progress', hw_interactions_cpt_types());
    }

    public function test_every_type_has_a_declared_home() {
        $homes = hw_interaction_type_homes();

        foreach (['follow', 'favorite', 'reader_status', 'view', 'list', 'review'] as $type) {
            $this->assertArrayHasKey($type, $homes);
            $this->assertNotSame('', (string) $homes[$type]['table'], "{$type} needs a target table.");
        }

        // Keyed on a chapter and a review respectively, so they carry no story
        // id. A verifier that assumed hw_reader_interactions for everything
        // would report them as permanent gaps.
        $this->assertSame('hw_chapter_likes', $homes['chapter_like']['table']);
        $this->assertSame('chapter_id', $homes['chapter_like']['key']);
        $this->assertSame('hw_review_votes', $homes['review_vote']['table']);
        $this->assertSame('review_id', $homes['review_vote']['key']);

        // Still CPT-only, and says so with an empty target rather than by omission.
        $this->assertSame('', (string) $homes['chapter_progress']['table']);
    }

    public function test_rating_is_mapped_as_a_legacy_review() {
        $homes = hw_interaction_type_homes();
        $this->assertSame('hw_story_reviews', $homes['rating']['table']);
    }

    /* --------------------------------------------------------------------
       Writes
    -------------------------------------------------------------------- */

    public function test_a_follow_still_lands_in_the_table_with_writes_off() {
        $this->disable_cpt_writes();
        hw_create_interaction($this->story_id, 'follow');

        $row = hw_db_get_interaction($this->story_id, 'follow', $this->reader_key);
        $this->assertNotEmpty($row);
        $this->assertSame(0, (int) $row['interaction_post_id'], 'No post should have been created.');
    }

    public function test_a_follow_still_creates_a_post_with_writes_on() {
        hw_create_interaction($this->story_id, 'follow');

        $row = hw_db_get_interaction($this->story_id, 'follow', $this->reader_key);
        $this->assertNotEmpty($row);
        $this->assertGreaterThan(0, (int) $row['interaction_post_id']);
        $this->assertSame('story_interaction', get_post_type((int) $row['interaction_post_id']));
    }

    /* --------------------------------------------------------------------
       Removal parity: the actual risk
    -------------------------------------------------------------------- */

    public function test_removal_clears_the_table_row_on_the_table_only_path() {
        $this->disable_cpt_writes();
        hw_create_interaction($this->story_id, 'follow');

        $this->assertTrue(hw_remove_interaction($this->story_id, 'follow', $this->reader_key));
        $this->assertEmpty(hw_db_get_interaction($this->story_id, 'follow', $this->reader_key));
    }

    public function test_removal_still_deletes_the_legacy_post_when_one_exists() {
        hw_create_interaction($this->story_id, 'follow');
        $post_id = (int) hw_db_get_interaction($this->story_id, 'follow', $this->reader_key)['interaction_post_id'];

        $this->assertTrue(hw_remove_interaction($this->story_id, 'follow', $this->reader_key));
        $this->assertNull(get_post($post_id));
        $this->assertEmpty(hw_db_get_interaction($this->story_id, 'follow', $this->reader_key));
    }

    public function test_both_removal_paths_fire_the_interaction_event() {
        $seen = [];
        add_action('hw_interaction_event', function ($story_id, $type, $action) use (&$seen) {
            if ($action === 'removed') {
                $seen[] = $type;
            }
        }, 10, 3);

        hw_create_interaction($this->story_id, 'follow');
        hw_remove_interaction($this->story_id, 'follow', $this->reader_key);

        $this->disable_cpt_writes();
        hw_create_interaction($this->story_id, 'favorite');
        hw_remove_interaction($this->story_id, 'favorite', $this->reader_key);

        remove_all_actions('hw_interaction_event');
        $this->assertSame(['follow', 'favorite'], $seen);
    }

    public function test_removing_a_shelf_status_decrements_the_same_counter_either_way() {
        hw_set_int_meta($this->story_id, 'reading_count', 5);

        hw_db_upsert_interaction($this->story_id, 'reader_status', $this->reader_key, 'reading', 0);
        hw_remove_interaction($this->story_id, 'reader_status', $this->reader_key);

        // The status is read from interaction_value, not from post meta, which
        // is what lets the decrement work with no post in play.
        $this->assertSame(4, hw_get_int_meta($this->story_id, 'reading_count'));
    }

    public function test_removing_a_review_deletes_the_store_row() {
        $this->disable_cpt_writes();

        $handle = hw_review_upsert($this->story_id, $this->reader_key, [
            'rating_overall' => 4.0,
            'review_html' => '<p>Body.</p>',
        ]);
        hw_db_upsert_interaction($this->story_id, 'review', $this->reader_key, '', 0);

        $this->assertTrue(hw_remove_interaction($this->story_id, 'review', $this->reader_key));
        $this->assertEmpty(hw_review_get($handle, true));
        $this->assertEmpty(hw_db_get_interaction($this->story_id, 'review', $this->reader_key));
    }

    public function test_removing_something_absent_reports_failure_rather_than_succeeding_silently() {
        $this->disable_cpt_writes();
        $this->assertFalse(hw_remove_interaction($this->story_id, 'follow', $this->reader_key));
    }

    /* --------------------------------------------------------------------
       Reads
    -------------------------------------------------------------------- */

    public function test_shelf_status_reads_from_the_table() {
        $this->disable_cpt_writes();
        hw_db_upsert_interaction($this->story_id, 'reader_status', $this->reader_key, 'finished', 0);

        $this->assertSame('finished', hw_reader_status_value($this->story_id, $this->reader_key));
    }

    public function test_shelf_status_falls_back_to_legacy_meta() {
        $post_id = (int) self::factory()->post->create([
            'post_type' => 'story_interaction',
            'post_status' => 'publish',
        ]);
        update_post_meta($post_id, 'interaction_reader_status', 'reading');

        // A row written before interaction_value was populated. The fallback is
        // what makes the one-release read-only hold safe.
        hw_db_upsert_interaction($this->story_id, 'reader_status', $this->reader_key, '', $post_id);

        $this->assertSame('reading', hw_reader_status_value($this->story_id, $this->reader_key));
    }

    public function test_metrics_count_interactions_from_the_table() {
        $this->disable_cpt_writes();

        foreach (['guest_a', 'guest_b', 'guest_c'] as $key) {
            hw_db_upsert_interaction($this->story_id, 'follow', $key, '', 0);
        }

        $this->assertSame(3, hw_metric_count_interactions($this->story_id, 'follow'));
    }
}
