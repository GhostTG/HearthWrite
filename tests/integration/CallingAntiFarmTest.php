<?php

/**
 * Locks calling anti-farm quarantine through the real claim store, not only the filter.
 *
 * DiscoveryIngestTest covers the chokepoint writers under a forced filter.
 * This suite proves the claim/quarantine data path feeds that same gate.
 */
final class CallingAntiFarmTest extends HearthwriteTestCase {

    /** @var int */
    private $story_id;

    /** @var int */
    private $user_id;

    public function set_up() {
        parent::set_up();
        $this->story_id = $this->make_story();
        $this->user_id = (int) self::factory()->user->create();
        $this->become_user($this->user_id);
        remove_all_filters('hw_calling_score_quarantine');
        if (function_exists('hw_discovery_ingest_flush_cache')) {
            hw_discovery_ingest_flush_cache();
        }
    }

    public function tear_down() {
        remove_all_filters('hw_calling_score_quarantine');
        parent::tear_down();
    }

    private function claim_story($status = 'claimed') {
        $this->assertTrue(function_exists('hw_calling_save_user_claims'));
        hw_calling_save_user_claims($this->user_id, [
            [
                'story_id' => $this->story_id,
                'status' => $status,
                'quarantine_until' => 0,
            ],
        ]);
        if (function_exists('hw_discovery_ingest_flush_cache')) {
            hw_discovery_ingest_flush_cache();
        }
    }

    public function test_an_active_claim_quarantines_the_claimer_on_that_story() {
        $this->claim_story('claimed');

        $this->assertTrue(hw_calling_score_quarantine($this->user_id, $this->story_id));
        $this->assertFalse(hw_discovery_ingest_allowed($this->user_id, $this->story_id, 'claim_probe'));
    }

    public function test_quarantine_does_not_spill_to_other_stories() {
        $this->claim_story('claimed');
        $other = $this->make_story(['post_title' => 'Other Story']);

        $this->assertFalse(hw_calling_score_quarantine($this->user_id, $other));
        $this->assertTrue(hw_discovery_ingest_allowed($this->user_id, $other, 'claim_probe'));
    }

    public function test_post_settle_cooldown_still_quarantines() {
        $until = time() + DAY_IN_SECONDS;
        hw_calling_save_user_claims($this->user_id, [
            [
                'story_id' => $this->story_id,
                'status' => 'settled',
                'quarantine_until' => $until,
            ],
        ]);
        hw_discovery_ingest_flush_cache();

        $this->assertTrue(hw_calling_score_quarantine($this->user_id, $this->story_id));
    }

    public function test_peer_posting_defaults_on_and_is_filterable() {
        delete_option('hw_calling_peer_posting_enabled');
        $this->assertTrue(hw_calling_peer_posting_enabled());

        add_filter('hw_calling_peer_posting_enabled', '__return_false');
        $this->assertFalse(hw_calling_peer_posting_enabled());
        remove_filter('hw_calling_peer_posting_enabled', '__return_false');

        update_option('hw_calling_peer_posting_enabled', 0);
        $this->assertFalse(hw_calling_peer_posting_enabled());
        delete_option('hw_calling_peer_posting_enabled');
    }
}
