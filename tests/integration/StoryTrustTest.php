<?php

/**
 * Locks story trust discovery eligibility without the staff UI.
 */
final class StoryTrustTest extends HearthwriteTestCase {

    private function eligible_story($author_id) {
        $story_id = $this->make_story([
            'post_author' => $author_id,
            'post_title' => 'Eligible Trust Story',
        ]);
        update_post_meta($story_id, 'hw_story_synopsis', 'A synopsis long enough for the gate.');
        update_post_meta($story_id, 'hw_story_content_rating', 'teen');
        $cover_id = (int) self::factory()->attachment->create(['post_parent' => $story_id]);
        update_post_meta($story_id, 'cover_image_id', $cover_id);
        $chapter_id = $this->make_chapter($story_id, [
            'post_author' => $author_id,
            'post_content' => str_repeat('word ', 50),
            'post_title' => 'Chapter One',
            'post_status' => 'publish',
        ]);
        update_post_meta($chapter_id, 'story', $story_id);
        return $story_id;
    }

    public function test_a_young_account_is_blocked_from_discovery_on_originals() {
        $user_id = (int) self::factory()->user->create([
            'user_registered' => gmdate('Y-m-d H:i:s', time() - HOUR_IN_SECONDS),
        ]);
        $story_id = $this->eligible_story($user_id);

        $this->assertTrue(hw_story_trust_is_young_account($user_id));
        $this->assertFalse(hw_story_trust_account_discovery_ok($user_id, $story_id));

        $eligible = hw_story_discovery_eligible($story_id);
        $this->assertContains('new_account_discovery_delay', $eligible['reasons']);
        $this->assertSame([], hw_story_trust_filter_ids([$story_id]));
    }

    public function test_an_aged_account_passes_the_young_account_check() {
        $user_id = (int) self::factory()->user->create([
            'user_registered' => gmdate('Y-m-d H:i:s', time() - 48 * HOUR_IN_SECONDS),
        ]);

        $this->assertFalse(hw_story_trust_is_young_account($user_id));
        $this->assertTrue(hw_story_trust_account_discovery_ok($user_id, 0));
    }

    public function test_a_verified_import_from_a_young_account_is_discovery_ok() {
        $user_id = (int) self::factory()->user->create([
            'user_registered' => gmdate('Y-m-d H:i:s', time() - HOUR_IN_SECONDS),
        ]);
        $story_id = $this->eligible_story($user_id);
        update_post_meta($story_id, 'hw_create_story_mode', 'import');
        update_post_meta($story_id, 'hw_import_ownership_status', 'proof_verified');

        $this->assertTrue(hw_story_trust_account_discovery_ok($user_id, $story_id));
    }

    public function test_originality_blocked_stories_are_filtered_out() {
        $user_id = (int) self::factory()->user->create([
            'user_registered' => gmdate('Y-m-d H:i:s', time() - 48 * HOUR_IN_SECONDS),
        ]);
        $story_id = $this->eligible_story($user_id);
        update_post_meta($story_id, 'hw_originality_status', 'blocked');

        $eligible = hw_story_discovery_eligible($story_id);
        $this->assertFalse($eligible['ok']);
        $this->assertContains('originality_blocked', $eligible['reasons']);
        $this->assertSame([], hw_story_trust_filter_ids([$story_id]));
    }
}
