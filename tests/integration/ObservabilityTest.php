<?php

/**
 * Locks the logging channel's contract.
 *
 * Two properties matter more than the record's exact shape. First, the level
 * threshold has to actually suppress, or a production host pays for debug
 * chatter on every request. Second, a sink that throws must not surface: a
 * logger that can break a page request is worse than no logger at all.
 */
final class ObservabilityTest extends HearthwriteTestCase {

    /** @var array<int, array<string,mixed>> */
    private $captured = [];

    public function set_up() {
        parent::set_up();

        $this->captured = [];
        remove_all_filters('hw_log_min_level');
        remove_all_filters('hw_log_file_path');
        remove_all_filters('hw_slow_request_sample_rate');

        // The bundled sinks write to disk and to the PHP error log; neither is
        // what these tests are about.
        remove_action('hw_log_record', 'hw_log_file_sink', 10);
        remove_action('hw_log_record', 'hw_log_error_log_sink', 20);

        add_action('hw_log_record', function ($record) {
            $this->captured[] = $record;
        });
    }

    public function tear_down() {
        remove_all_actions('hw_log_record');
        remove_all_filters('hw_log_min_level');
        remove_all_filters('hw_log_file_path');
        add_action('hw_log_record', 'hw_log_file_sink', 10, 1);
        add_action('hw_log_record', 'hw_log_error_log_sink', 20, 1);
        parent::tear_down();
    }

    private function min_level($level) {
        add_filter('hw_log_min_level', static function () use ($level) {
            return $level;
        });
    }

    /* --------------------------------------------------------------------
       Threshold
    -------------------------------------------------------------------- */

    public function test_a_record_at_the_threshold_is_kept() {
        $this->min_level('warning');

        $this->assertTrue(hw_log('warning', 'test', 'kept'));
        $this->assertCount(1, $this->captured);
    }

    public function test_a_record_below_the_threshold_is_dropped() {
        $this->min_level('warning');

        $this->assertFalse(hw_log('debug', 'test', 'dropped'));
        $this->assertSame([], $this->captured);
    }

    public function test_a_record_above_the_threshold_is_kept() {
        $this->min_level('warning');

        $this->assertTrue(hw_log('critical', 'test', 'kept'));
        $this->assertCount(1, $this->captured);
    }

    public function test_an_unknown_level_is_refused_rather_than_assumed_severe() {
        $this->min_level('debug');

        // Guessing would let a typo either spam or vanish. Refusing is visible
        // to the caller through the return value.
        $this->assertFalse(hw_log('verbose', 'test', 'nope'));
        $this->assertSame([], $this->captured);
    }

    public function test_an_unknown_threshold_falls_back_instead_of_muting_everything() {
        $this->min_level('nonsense');

        // A bad filter value must not silently disable logging.
        $this->assertTrue(hw_log('critical', 'test', 'kept'));
    }

    /* --------------------------------------------------------------------
       Record shape
    -------------------------------------------------------------------- */

    public function test_a_record_carries_level_channel_message_and_context() {
        $this->min_level('debug');
        hw_log('info', 'ledger', 'Something happened', ['amount' => 42]);

        $record = $this->captured[0];

        $this->assertSame('info', $record['level']);
        $this->assertSame('ledger', $record['channel']);
        $this->assertSame('Something happened', $record['message']);
        $this->assertSame(['amount' => 42], $record['context']);
        $this->assertNotEmpty($record['ts']);
    }

    /**
     * Channels are identifiers a grep or a `jq` filter will be written against,
     * so they are normalized rather than passed through.
     */
    public function test_the_channel_is_normalized_to_a_key() {
        $this->min_level('debug');
        hw_log('info', 'Snapshot_Home', 'x');

        $this->assertSame('snapshot_home', $this->captured[0]['channel']);
    }

    public function test_records_from_one_request_share_a_request_id() {
        $this->min_level('debug');
        hw_log('info', 'test', 'first');
        hw_log('info', 'test', 'second');

        $this->assertSame(
            $this->captured[0]['request_id'],
            $this->captured[1]['request_id'],
            'Records cannot be correlated to one request.'
        );
        $this->assertNotEmpty($this->captured[0]['request_id']);
    }

    public function test_a_record_identifies_the_acting_user() {
        $this->min_level('debug');
        $user_id = (int) self::factory()->user->create();
        $this->become_user($user_id);

        hw_log('info', 'test', 'x');

        $this->assertSame($user_id, $this->captured[0]['user_id']);
    }

    /**
     * The log accumulates over time, so it must not become a store of
     * request-identifying data by default.
     */
    public function test_a_record_does_not_capture_the_client_address() {
        $this->min_level('debug');
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';

        hw_log('info', 'test', 'x');
        $encoded = (string) wp_json_encode($this->captured[0]);

        $this->assertStringNotContainsString('203.0.113.9', $encoded);
    }

    /* --------------------------------------------------------------------
       Resilience
    -------------------------------------------------------------------- */

    public function test_the_file_sink_writes_one_json_object_per_line() {
        $path = wp_tempnam('hw-log-test');
        add_filter('hw_log_file_path', static function () use ($path) {
            return $path;
        });
        $this->min_level('debug');

        hw_log_file_sink(['level' => 'info', 'channel' => 'test', 'message' => 'one']);
        hw_log_file_sink(['level' => 'info', 'channel' => 'test', 'message' => 'two']);

        $lines = array_values(array_filter(explode("\n", (string) file_get_contents($path))));
        unlink($path);

        $this->assertCount(2, $lines);
        $this->assertSame('one', json_decode($lines[0], true)['message']);
        $this->assertSame('two', json_decode($lines[1], true)['message']);
    }

    public function test_the_file_sink_survives_an_unwritable_path() {
        add_filter('hw_log_file_path', static function () {
            return '';
        });

        // Reaching the end of this method is the assertion: an escaping
        // exception here would become a fatal on a live request.
        $this->expectNotToPerformAssertions();

        hw_log_file_sink(['level' => 'error', 'channel' => 'test', 'message' => 'x']);
    }

    /* --------------------------------------------------------------------
       Slow request sampling
    -------------------------------------------------------------------- */

    public function test_sampling_is_off_by_default() {
        $this->assertSame(0.0, hw_slow_request_sample_rate());
        $this->assertFalse(hw_slow_request_should_sample());
    }

    public function test_a_full_sample_rate_always_samples() {
        add_filter('hw_slow_request_sample_rate', static function () {
            return 1.0;
        });

        $this->assertTrue(hw_slow_request_should_sample());
    }

    public function test_the_sample_rate_is_clamped_to_a_fraction() {
        add_filter('hw_slow_request_sample_rate', static function () {
            return 7.5;
        });

        $this->assertSame(1.0, hw_slow_request_sample_rate());
    }

    public function test_a_request_within_budget_reports_nothing() {
        $this->min_level('debug');
        add_filter('hw_slow_request_query_budget', static function () {
            return 1000000;
        });
        add_filter('hw_slow_request_ms_budget', static function () {
            return 1000000;
        });

        hw_slow_request_report();

        $this->assertSame([], $this->captured);
    }

    public function test_a_request_over_its_query_budget_is_reported() {
        $this->min_level('debug');
        add_filter('hw_slow_request_query_budget', static function () {
            return 0;
        });
        add_filter('hw_slow_request_ms_budget', static function () {
            return 1000000;
        });

        hw_slow_request_report();

        $this->assertCount(1, $this->captured);
        $this->assertSame('perf', $this->captured[0]['channel']);
        $this->assertSame('queries', $this->captured[0]['context']['over']);
        $this->assertGreaterThan(0, $this->captured[0]['context']['queries']);
    }

    public function test_the_worst_queries_are_ranked_slowest_first() {
        $ranked = hw_slow_request_worst_queries([
            ['SELECT 1', 0.001, 'fast_caller'],
            ['SELECT 2', 0.500, 'slow_caller'],
            ['SELECT 3', 0.050, 'middling_caller'],
        ], 2);

        $this->assertCount(2, $ranked);
        $this->assertSame(500.0, $ranked[0]['ms']);
        $this->assertSame('slow_caller', $ranked[0]['caller']);
        $this->assertSame(50.0, $ranked[1]['ms']);
    }

    public function test_a_malformed_query_row_is_skipped_rather_than_fatal() {
        $ranked = hw_slow_request_worst_queries([
            'not an array',
            ['SELECT 1', 0.002, 'caller'],
        ]);

        $this->assertCount(1, $ranked);
    }
}
