<?php

/**
 * Locks the discovery ingest boundary.
 *
 * The bug this guards: before the chokepoint existed, a quarantined follow
 * skipped follow_count in hw_ajax_toggle_interaction but still reached
 * hw_interaction_event, and from there hw_tracking_record_recent_story_event()
 * and hw_tracking_recalc_discovery(). The quarantine looked enforced and was not.
 */
final class DiscoveryIngestTest extends HearthwriteTestCase {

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
        remove_all_filters('hw_discovery_ingest_allowed');
    }

    public function tear_down() {
        remove_all_filters('hw_calling_score_quarantine');
        remove_all_filters('hw_discovery_ingest_allowed');
        parent::tear_down();
    }

    /**
     * Force quarantine for this user/story via the documented filter.
     */
    private function quarantine() {
        add_filter('hw_calling_score_quarantine', function ($q, $user_id, $story_id) {
            return ((int) $user_id === $this->user_id && (int) $story_id === $this->story_id) ? true : $q;
        }, 10, 3);
        hw_discovery_ingest_flush_cache();
    }

    public function test_gate_allows_a_clean_reader() {
        $this->assertTrue(hw_discovery_ingest_allowed($this->user_id, $this->story_id, 'test'));
    }

    public function test_gate_blocks_a_quarantined_reader() {
        $this->quarantine();
        $this->assertFalse(hw_discovery_ingest_evaluate($this->user_id, $this->story_id));
    }

    public function test_gate_is_scoped_to_the_claimed_story() {
        $this->quarantine();
        $other = $this->make_story(['post_title' => 'Unclaimed Story']);
        $this->assertTrue(hw_discovery_ingest_evaluate($this->user_id, $other));
    }

    public function test_gate_rejects_an_invalid_story() {
        $this->assertFalse(hw_discovery_ingest_allowed($this->user_id, 0, 'test'));
    }

    public function test_cron_context_is_never_quarantined() {
        $this->quarantine();
        wp_set_current_user(0);
        $this->assertTrue(hw_discovery_ingest_current_allowed($this->story_id, 'recalc'));
    }

    public function test_blocked_events_fire_an_observability_action() {
        $this->quarantine();
        $seen = [];
        add_action('hw_discovery_ingest_blocked', function ($user_id, $story_id, $context) use (&$seen) {
            $seen[] = $context;
        }, 10, 3);

        hw_discovery_ingest_allowed($this->user_id, $this->story_id, 'unit_probe');

        $this->assertSame(['unit_probe'], $seen);
    }

    /**
     * The leak itself: the interaction event fan-out must not run for a
     * quarantined reader.
     */
    public function test_quarantined_interaction_event_writes_no_discovery_meta() {
        $this->quarantine();

        hw_tracking_handle_interaction_event($this->story_id, 'follow', 'added', 0);

        $this->assertSame(0, $this->meta_int($this->story_id, 'hw_recent_follow_count_24h'));
        $this->assertSame(0, $this->meta_int($this->story_id, 'hw_recent_follow_count_7d'));
        $this->assertSame('', get_post_meta($this->story_id, 'hw_momentum_score', true));
        $this->assertSame('', get_post_meta($this->story_id, 'hw_metrics_dirty', true));
    }

    public function test_clean_interaction_event_does_write_discovery_meta() {
        hw_tracking_handle_interaction_event($this->story_id, 'follow', 'added', 0);

        $this->assertSame(1, $this->meta_int($this->story_id, 'hw_recent_follow_count_24h'));
        $this->assertSame(1, $this->meta_int($this->story_id, 'hw_recent_follow_count_7d'));
        // recalc ran, so the derived score meta now exists (0.0 is a valid score).
        $this->assertNotSame('', get_post_meta($this->story_id, 'hw_momentum_score', true));
    }

    public function test_quarantined_chapter_open_keeps_reader_progress_but_not_counters() {
        $chapter_id = $this->make_chapter($this->story_id);
        $reader_key = 'user_' . $this->user_id;
        $this->quarantine();

        hw_tracking_record_chapter_open($chapter_id, $this->story_id, $reader_key, '', time());

        // Not scored.
        $this->assertSame(0, $this->meta_int($chapter_id, 'hw_chapter_open_count'));
        $this->assertSame(0, $this->meta_int($this->story_id, 'hw_story_unique_reader_count'));

        // But the reader's own progress is intact — this is the "stored, not
        // scored" contract. Silently dropping it would read as data loss.
        $state = hw_tracking_state_row($this->story_id, $chapter_id, $reader_key);
        $this->assertNotEmpty($state, 'reader progress row must still be written');
        $this->assertNotEmpty($state['opened_at'] ?? '');
    }

    public function test_clean_chapter_open_increments_counters() {
        $chapter_id = $this->make_chapter($this->story_id);
        $reader_key = 'user_' . $this->user_id;

        $result = hw_tracking_record_chapter_open($chapter_id, $this->story_id, $reader_key, '', time());

        $this->assertSame(1, $this->meta_int($chapter_id, 'hw_chapter_open_count'));
        $this->assertSame(1, $result['opens'], 'returned open count must match stored meta');
        $this->assertSame(1, $this->meta_int($this->story_id, 'hw_story_unique_reader_count'));
    }

    public function test_quarantined_completion_still_fires_progression_event() {
        $chapter_id = $this->make_chapter($this->story_id);
        $reader_key = 'user_' . $this->user_id;
        $pid = hw_tracking_ensure_progress_interaction($this->story_id);
        $this->quarantine();

        $fired = 0;
        add_action('hw_tracking_chapter_completed', function () use (&$fired) {
            $fired++;
        });

        hw_tracking_complete($this->story_id, $chapter_id, $pid, $reader_key, time());

        $this->assertSame(1, $fired, 'progression must not be penalised by a discovery quarantine');
        $this->assertSame(0, $this->meta_int($chapter_id, 'hw_chapter_completion_count'));
        $this->assertSame($chapter_id, $this->meta_int($pid, 'last_completed_chapter_id'));
    }

    /**
     * Coverage contract: every writer named in the registry must actually call
     * the gate. This is what makes the audit list executable instead of prose.
     */
    public function test_every_registered_writer_consults_the_gate() {
        $missing = [];
        foreach (hw_discovery_ingest_writers() as $function => $context) {
            $this->assertTrue(
                function_exists($function),
                "Registered discovery writer {$function} does not exist"
            );

            $reflection = new ReflectionFunction($function);
            $file = (string) $reflection->getFileName();
            $lines = file($file);
            $body = implode('', array_slice(
                (array) $lines,
                $reflection->getStartLine() - 1,
                $reflection->getEndLine() - $reflection->getStartLine() + 1
            ));

            if (strpos($body, 'hw_discovery_ingest_') === false) {
                $missing[] = $function;
            }
        }

        $this->assertSame([], $missing, 'Discovery writers that no longer consult the ingest gate');
    }

    public function test_legacy_audit_list_now_derives_from_the_registry() {
        $this->assertSame(
            array_keys(hw_discovery_ingest_writers()),
            hw_calling_attribution_writer_audit_list()
        );
    }
}
