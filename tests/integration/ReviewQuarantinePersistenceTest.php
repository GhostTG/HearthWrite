<?php

/**
 * Verifies persistent discovery_quarantined storage on hw_story_reviews and
 * sticky exclusion from public story ratings without breaking "my rating" reads.
 */
final class ReviewQuarantinePersistenceTest extends HearthwriteTestCase {

    /** @var int */
    private $author_id;

    /** @var int */
    private $story_id;

    /** @var int */
    private $quarantined_user_id;

    /** @var int */
    private $clean_user_id;

    public function set_up() {
        parent::set_up();
        $this->author_id = (int) self::factory()->user->create();
        $this->quarantined_user_id = (int) self::factory()->user->create();
        $this->clean_user_id = (int) self::factory()->user->create();
        $this->story_id = $this->make_story(['post_author' => $this->author_id]);

        remove_all_filters('hw_calling_score_quarantine');
        remove_all_filters('hw_discovery_ingest_allowed');
        if (function_exists('hw_discovery_ingest_flush_cache')) {
            hw_discovery_ingest_flush_cache();
        }
    }

    public function tear_down() {
        remove_all_filters('hw_calling_score_quarantine');
        remove_all_filters('hw_discovery_ingest_allowed');
        if (function_exists('hw_discovery_ingest_flush_cache')) {
            hw_discovery_ingest_flush_cache();
        }
        parent::tear_down();
    }

    private function quarantine_user_on_story(int $user_id, int $story_id): void {
        add_filter('hw_calling_score_quarantine', static function ($q, $uid, $sid) use ($user_id, $story_id) {
            return ((int) $uid === $user_id && (int) $sid === $story_id) ? true : $q;
        }, 10, 3);
        if (function_exists('hw_discovery_ingest_flush_cache')) {
            hw_discovery_ingest_flush_cache();
        }
    }

    public function test_quarantined_review_persists_in_store_and_survives_settlement(): void {
        $this->quarantine_user_on_story($this->quarantined_user_id, $this->story_id);
        $this->become_user($this->quarantined_user_id);

        $reader_key = 'user_' . $this->quarantined_user_id;
        $q_handle = hw_review_upsert($this->story_id, $reader_key, [
            'rating_overall' => 5.0,
            'rating_story' => 5.0,
            'review_html' => '<p>Incentivized claim review.</p>',
        ]);
        $this->assertGreaterThanOrEqual(HW_REVIEW_ID_BASE, $q_handle);

        $row = hw_review_get($q_handle, true);
        $this->assertNotEmpty($row);
        $this->assertSame(1, (int) ($row['discovery_quarantined'] ?? 0));
        $this->assertTrue(hw_ratings_review_is_quarantined($q_handle, $this->story_id));

        // Claim settles -> quarantine filter removed -> reader edits review.
        remove_all_filters('hw_calling_score_quarantine');
        hw_discovery_ingest_flush_cache();

        hw_review_upsert($this->story_id, $reader_key, [
            'rating_overall' => 4.5,
            'review_html' => '<p>Edited after settlement.</p>',
        ]);
        $after_edit = hw_review_get($q_handle, true);
        $this->assertSame(1, (int) ($after_edit['discovery_quarantined'] ?? 0), 'Quarantine flag must remain sticky after settlement');

        // Even without story-level postmeta, store row column enforces quarantine.
        delete_post_meta($this->story_id, 'hw_rating_quarantined_review_ids');
        $this->assertTrue(hw_ratings_review_is_quarantined($q_handle, $this->story_id));

        // Add one clean 3.0 review so public recalc must reflect ONLY the clean review.
        $this->become_user($this->clean_user_id);
        $clean_handle = hw_review_upsert($this->story_id, 'user_' . $this->clean_user_id, [
            'rating_overall' => 3.0,
            'rating_story' => 3.0,
            'review_html' => '<p>Organic reader review.</p>',
        ]);
        $clean_row = hw_review_get($clean_handle, true);
        $this->assertSame(0, (int) ($clean_row['discovery_quarantined'] ?? 1));

        $result = hw_recalculate_story_ratings($this->story_id);
        $this->assertTrue(!empty($result['ok']));
        $this->assertSame(1, (int) ($result['rating_count'] ?? -1));
        $this->assertSame(3.0, (float) ($result['breakdown']['overall']['raw'] ?? 0.0));

        // "My rating" reads for the quarantined reader remain intact ("stored, not scored").
        $my_review = hw_review_find($this->story_id, $reader_key);
        $this->assertNotEmpty($my_review);
        $this->assertSame(4.5, (float) $my_review['rating_overall']);
    }

    public function test_mark_review_quarantined_updates_store_handle_column(): void {
        $this->become_user($this->clean_user_id);
        $handle = hw_review_upsert($this->story_id, 'user_' . $this->clean_user_id, [
            'rating_overall' => 5.0,
            'review_html' => '<p>Flagged later.</p>',
        ]);
        $this->assertSame(0, (int) hw_review_field($handle, 'hw_calling_score_quarantined'));

        hw_ratings_mark_review_quarantined($this->story_id, $handle);
        $row = hw_review_get($handle, true);
        $this->assertSame(1, (int) ($row['discovery_quarantined'] ?? 0));
        $this->assertTrue(hw_ratings_review_is_quarantined($handle, 0));

        $result = hw_recalculate_story_ratings($this->story_id);
        $this->assertSame(0, (int) ($result['rating_count'] ?? -1));
        $this->assertSame(0.0, (float) get_post_meta($this->story_id, 'hw_rating_overall_sum', true));
    }

    public function test_admin_can_explicitly_clear_quarantine_flag(): void {
        $this->quarantine_user_on_story($this->quarantined_user_id, $this->story_id);
        $this->become_user($this->quarantined_user_id);

        $reader_key = 'user_' . $this->quarantined_user_id;
        $handle = hw_review_upsert($this->story_id, $reader_key, [
            'rating_overall' => 4.0,
        ]);
        $this->assertSame(1, (int) hw_review_field($handle, 'hw_calling_score_quarantined'));

        $admin_id = (int) self::factory()->user->create(['role' => 'administrator']);
        $this->become_user($admin_id);
        hw_review_upsert($this->story_id, $reader_key, ['discovery_quarantined' => 0]);

        $row = hw_review_get($handle, true);
        $this->assertSame(0, (int) ($row['discovery_quarantined'] ?? 1));
    }
}
