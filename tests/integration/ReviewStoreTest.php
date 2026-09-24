<?php

/**
 * Locks the review store, which is what makes retiring the CPT possible.
 *
 * A review is the one interaction type the table could not already represent:
 * six ratings, a recommend tri-state, an HTML body and vote tallies. Retiring
 * the CPT without a real home for those would have silently dropped them.
 *
 * Two things here are load-bearing beyond simple round-tripping:
 *
 *   - `review_id` is a public handle. It appears in hw_review_votes rows and in
 *     rendered markup, so a migrated review must keep the post ID it was
 *     already known by, and a new review must not collide with a future post ID.
 *   - `hw_review_field()` is the compatibility seam. Every legacy read site
 *     still names the meta keys it always named, so the map from meta key to
 *     column has to stay exact.
 */
final class ReviewStoreTest extends HearthwriteTestCase {

    /** @var int */
    private $story_id;

    /** @var int */
    private $user_id;

    public function set_up() {
        parent::set_up();
        $this->story_id = $this->make_story();
        $this->user_id = (int) self::factory()->user->create();
        $this->become_user($this->user_id);
    }

    /**
     * @return array<string,mixed>
     */
    private function payload(array $overrides = []) {
        return array_merge([
            'rating_overall' => 4.5,
            'rating_story' => 5.0,
            'rating_characters' => 4.0,
            'rating_worldbuilding' => 3.5,
            'rating_writing' => 5.0,
            'rating_pacing' => 4.0,
            'recommend' => 1,
            'review_html' => '<p>A careful, patient book.</p>',
        ], $overrides);
    }

    public function test_a_review_round_trips_every_field() {
        $handle = hw_review_upsert($this->story_id, 'user_' . $this->user_id, $this->payload());
        $this->assertGreaterThan(0, $handle);

        $row = hw_review_get($handle, true);
        $this->assertNotEmpty($row);
        $this->assertSame(4.5, (float) $row['rating_overall']);
        $this->assertSame(5.0, (float) $row['rating_story']);
        $this->assertSame(4.0, (float) $row['rating_characters']);
        $this->assertSame(3.5, (float) $row['rating_worldbuilding']);
        $this->assertSame(5.0, (float) $row['rating_writing']);
        $this->assertSame(4.0, (float) $row['rating_pacing']);
        $this->assertSame(1, (int) $row['recommend']);
        $this->assertSame('<p>A careful, patient book.</p>', (string) $row['review_html']);
        $this->assertSame($this->user_id, (int) $row['user_id']);
    }

    public function test_a_store_issued_handle_cannot_collide_with_a_post_id() {
        $handle = hw_review_upsert($this->story_id, 'user_' . $this->user_id, $this->payload());

        // Handles above the base identify their own storage without a lookup,
        // which is what lets hw_review_get() serve both backends.
        $this->assertGreaterThanOrEqual(HW_REVIEW_ID_BASE, $handle);
        $this->assertTrue(hw_review_is_store_handle($handle));
    }

    public function test_upsert_updates_in_place_rather_than_duplicating() {
        $reader = 'user_' . $this->user_id;
        $first = hw_review_upsert($this->story_id, $reader, $this->payload());
        $second = hw_review_upsert($this->story_id, $reader, $this->payload([
            'rating_overall' => 2.0,
            'review_html' => '<p>Revised on a second read.</p>',
        ]));

        $this->assertSame($first, $second, 'A revision must keep the original handle.');
        $this->assertSame(1, hw_review_store_count($this->story_id));

        $row = hw_review_get($first, true);
        $this->assertSame(2.0, (float) $row['rating_overall']);
        $this->assertSame('<p>Revised on a second read.</p>', (string) $row['review_html']);
    }

    public function test_unanswered_recommend_is_not_stored_as_a_no() {
        $handle = hw_review_upsert($this->story_id, 'user_' . $this->user_id, $this->payload([
            'recommend' => -1,
        ]));

        $row = hw_review_get($handle, true);
        $this->assertSame(-1, (int) $row['recommend']);

        // The CPT stored '' for "not answered". Anything else would count an
        // unanswered review as a negative recommendation in the aggregates.
        $this->assertSame('', hw_review_field($handle, 'interaction_recommend'));
    }

    public function test_legacy_meta_keys_still_resolve_through_the_field_accessor() {
        $handle = hw_review_upsert($this->story_id, 'user_' . $this->user_id, $this->payload());

        $this->assertSame(4.5, (float) hw_review_field($handle, 'interaction_rating_overall'));
        $this->assertSame(3.5, (float) hw_review_field($handle, 'interaction_rating_worldbuilding'));
        $this->assertSame($this->story_id, (int) hw_review_field($handle, 'interaction_story'));
        $this->assertSame('user_' . $this->user_id, (string) hw_review_field($handle, 'hw_reader_key'));
        $this->assertSame('review', (string) hw_review_field($handle, 'interaction_type'));
    }

    public function test_a_legacy_cpt_review_stays_readable_through_the_same_accessor() {
        $post_id = $this->make_legacy_review();

        // The read-only hold depends on this: a review written before the
        // migration must resolve through the identical call sites.
        $this->assertSame(3.0, (float) hw_review_field($post_id, 'interaction_rating_overall'));
        $this->assertSame('<p>Legacy body.</p>', (string) hw_review_field($post_id, 'interaction_review'));
        $this->assertFalse(hw_review_is_store_handle($post_id));

        $row = hw_review_get($post_id, true);
        $this->assertSame($post_id, (int) $row['review_id']);
        $this->assertSame($post_id, (int) $row['interaction_post_id']);
    }

    public function test_a_migrated_review_keeps_its_legacy_handle() {
        $post_id = $this->make_legacy_review();

        $handle = hw_review_upsert(
            $this->story_id,
            'user_' . $this->user_id,
            $this->payload(),
            $post_id
        );

        // Not HW_REVIEW_ID_BASE + n: hw_review_votes rows already point at the
        // post ID, so changing the handle would orphan every existing vote.
        $this->assertSame($post_id, $handle);
    }

    public function test_the_store_wins_when_both_backends_hold_the_same_review() {
        $post_id = $this->make_legacy_review();
        hw_review_upsert($this->story_id, 'user_' . $this->user_id, $this->payload(), $post_id);

        $row = hw_review_get($post_id, true);
        $this->assertSame(4.5, (float) $row['rating_overall'], 'Store row must shadow the stale CPT meta.');
    }

    public function test_delete_removes_the_row_and_the_handle_stops_resolving() {
        $handle = hw_review_upsert($this->story_id, 'user_' . $this->user_id, $this->payload());
        $this->assertTrue(hw_review_delete($handle));
        $this->assertEmpty(hw_review_get($handle, true));
        $this->assertSame(0, hw_review_store_count($this->story_id));
    }

    public function test_vote_counts_are_stored_on_the_review_row() {
        $handle = hw_review_upsert($this->story_id, 'user_' . $this->user_id, $this->payload());
        hw_review_set_vote_counts($handle, 7, 2);

        $this->assertSame(7, (int) hw_review_field($handle, 'hw_review_upvote_count'));
        $this->assertSame(2, (int) hw_review_field($handle, 'hw_review_downvote_count'));
        $this->assertSame(5, (int) hw_review_field($handle, 'hw_review_net_score'));
    }

    public function test_cards_come_back_newest_first_across_both_backends() {
        $legacy = $this->make_legacy_review(['post_date' => '2020-01-01 00:00:00']);

        $other_user = (int) self::factory()->user->create();
        hw_review_upsert($this->story_id, 'user_' . $other_user, $this->payload());

        $cards = hw_review_cards($this->story_id, 10);
        $this->assertCount(2, $cards);

        $handles = array_map(static function ($card) {
            return (int) $card['review_id'];
        }, $cards);
        $this->assertSame($legacy, end($handles), 'The 2020 review must sort last.');
    }

    /**
     * A review as the CPT stored it, before the store existed.
     *
     * @param array<string,mixed> $args
     * @return int
     */
    private function make_legacy_review(array $args = []) {
        $post_id = (int) self::factory()->post->create(array_merge([
            'post_type' => 'story_interaction',
            'post_status' => 'publish',
            'post_title' => 'Legacy review',
        ], $args));

        update_post_meta($post_id, 'interaction_type', 'review');
        update_post_meta($post_id, 'interaction_story', $this->story_id);
        update_post_meta($post_id, 'hw_reader_key', 'user_' . $this->user_id);
        update_post_meta($post_id, 'hw_user_id', $this->user_id);
        update_post_meta($post_id, 'interaction_rating_overall', '3.0');
        update_post_meta($post_id, 'interaction_review', '<p>Legacy body.</p>');

        return $post_id;
    }
}
