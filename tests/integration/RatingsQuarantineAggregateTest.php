<?php

/**
 * Quarantined reviews stay out of public rating_weighted aggregates.
 */
final class RatingsQuarantineAggregateTest extends HearthwriteTestCase {

    public function test_quarantined_review_is_excluded_from_weighted_recalc() {
        $author_id = (int) self::factory()->user->create();
        $rater_id = (int) self::factory()->user->create();
        $story_id = $this->make_story(['post_author' => $author_id]);

        $this->become_user($rater_id);
        $review_id = (int) self::factory()->post->create([
            'post_type' => 'story_interaction',
            'post_status' => 'publish',
            'post_author' => $rater_id,
            'post_title' => 'Quarantined review',
        ]);
        update_post_meta($review_id, 'story', $story_id);
        update_post_meta($review_id, 'interaction_type', 'review');
        update_post_meta($review_id, 'interaction_rating_overall', 5);
        update_post_meta($review_id, 'interaction_rating_writing', 5);
        update_post_meta($review_id, 'interaction_rating_story', 5);
        update_post_meta($review_id, 'interaction_rating_characters', 5);
        update_post_meta($review_id, 'interaction_rating_worldbuilding', 5);
        update_post_meta($review_id, 'interaction_rating_pacing', 5);

        hw_ratings_mark_review_quarantined($story_id, $review_id);
        $this->assertTrue(hw_ratings_review_is_quarantined($review_id, $story_id));

        $result = hw_recalculate_story_ratings($story_id);
        $this->assertTrue(!empty($result['ok']));
        $this->assertSame(0, (int) ($result['rating_count'] ?? -1));
        $this->assertSame(0.0, (float) get_post_meta($story_id, 'rating_weighted', true));
    }
}
