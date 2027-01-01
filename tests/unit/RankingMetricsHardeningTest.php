<?php

use Brain\Monkey;
use Brain\Monkey\Functions;

/**
 * Pure-unit tests for System 3 (Ranking & Metrics Engine) hardening:
 * 1. Fresh Ink eligibility array-truthiness fix, >30d expiry clearing, and
 *    viewport-only impression accounting.
 * 2. Cold-story decay sweep & 7d follow/review refresh (>50% decay after 14 idle days).
 * 3. Story owner self-read exclusion across opens, uniques, retention, recent,
 *    completions, milestones, sessions, and chapter/story read time.
 * 4. Time-ping wall-clock clamping and ingest quarantine enforcement.
 * 5. Guest reader weighting (0.35 vs 1.0) & hourly IP+UA deduplication.
 * 6. Benchmark pack non-zero population, single-pass metric refresh, and
 *    copy/trust-filter invariants.
 */
final class RankingMetricsHardeningTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!defined('MINUTE_IN_SECONDS')) {
            define('MINUTE_IN_SECONDS', 60);
        }
        if (!defined('HOUR_IN_SECONDS')) {
            define('HOUR_IN_SECONDS', 3600);
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }
        if (!defined('YEAR_IN_SECONDS')) {
            define('YEAR_IN_SECONDS', 31536000);
        }

        Monkey\setUp();
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('add_shortcode')->justReturn(true);

        self::require_module('HearthWriteHelpers.php');
        self::require_module('HearthWriteDiscoveryIngest.php');
        self::require_module('HearthWriteCoreads.php');
        self::require_module('HearthWriteRankingBenchmarks.php');
        self::require_module('HearthWriteRankings.php');
        self::require_module('HearthWriteStatsTaxonomy.php');
        self::require_module('HearthWriteMetricsEngine.php');
        self::require_module('HearthWriteTracking1.php');

        Monkey\tearDown();
    }

    /**
     * Common WordPress sanitization/helper stubs for tests.
     */
    private function stubBasicWpHelpers(): void {
        Functions\when('absint')->alias(static fn($v) => abs((int) $v));
        Functions\when('sanitize_key')->alias(static fn($v) => strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)));
        Functions\when('sanitize_text_field')->alias(static fn($v) => trim((string) $v));
        Functions\when('wp_unslash')->alias(static fn($v) => $v);
        Functions\when('wp_salt')->justReturn('unit_test_salt_v1');
        Functions\when('wp_get_referer')->justReturn('');
        Functions\when('update_meta_cache')->justReturn(true);
        Functions\when('_prime_post_caches')->justReturn(null);
        Functions\when('apply_filters')->alias(static fn($tag, $val) => $val);
        Functions\when('do_action')->justReturn(null);
        Functions\when('__')->alias(static fn($text) => $text);
    }

    public function test_fresh_ink_eligibility_rejects_blocked_and_zero_chapter_stories_and_clears_expired(): void {
        $this->stubBasicWpHelpers();

        $meta = [
            101 => ['hw_fresh_ink_score' => 88.0], // expired >30d story
            201 => ['hw_story_unique_reader_count' => 4, 'hw_fresh_ink_impressions' => 10, 'hw_retention_chapter_3_rate' => 0.6], // eligible
            202 => ['hw_story_unique_reader_count' => 0, 'hw_fresh_ink_impressions' => 0, 'hw_fresh_ink_score' => 50.0], // 0 chapters -> ineligible
            203 => ['hw_story_unique_reader_count' => 2, 'hw_fresh_ink_impressions' => 0, 'hw_fresh_ink_score' => 60.0], // originality blocked -> ineligible
        ];
        $deleted = [];
        $transients = [];

        // Return array ['ok' => bool, 'reasons' => [...]] matching real hw_story_discovery_eligible().
        Functions\when('hw_story_discovery_eligible')->alias(static function ($sid): array {
            if ((int) $sid === 201) {
                return ['ok' => true, 'reasons' => []];
            }
            if ((int) $sid === 202) {
                return ['ok' => false, 'reasons' => ['no_live_chapter']];
            }
            return ['ok' => false, 'reasons' => ['originality_blocked']];
        });
        Functions\when('hw_story_discovery_eligible_bool')->alias(static function ($sid): bool {
            $r = hw_story_discovery_eligible($sid);
            return !empty($r['ok']);
        });

        $this->assertTrue(hw_fresh_ink_story_is_eligible(201));
        $this->assertFalse(hw_fresh_ink_story_is_eligible(202));
        $this->assertFalse(hw_fresh_ink_story_is_eligible(203));

        Functions\when('get_posts')->alias(static function (array $args): array {
            if (!empty($args['date_query'][0]['before'])) {
                return [101]; // expired >30d
            }
            return [201, 202, 203]; // recent <=30d candidates
        });
        Functions\when('get_post_meta')->alias(static function ($id, $key = '', $single = false) use (&$meta) {
            return $meta[$id][$key] ?? '';
        });
        Functions\when('update_post_meta')->alias(static function ($id, $key, $val) use (&$meta) {
            $meta[$id][$key] = $val;
            return true;
        });
        Functions\when('delete_post_meta')->alias(static function ($id, $key) use (&$meta, &$deleted) {
            unset($meta[$id][$key]);
            $deleted[] = [$id, $key];
            return true;
        });
        Functions\when('set_transient')->alias(static function ($k, $v) use (&$transients) {
            $transients[$k] = $v;
            return true;
        });
        Functions\when('get_transient')->alias(static function ($k) use (&$transients) {
            return $transients[$k] ?? false;
        });

        $ordered = hw_fresh_ink_refresh_scores(12);

        $this->assertSame([201], $ordered);
        $this->assertArrayNotHasKey('hw_fresh_ink_score', $meta[101], 'Expired >30d score must be cleared');
        $this->assertArrayNotHasKey('hw_fresh_ink_score', $meta[202], '0-chapter ineligible story must be cleared');
        $this->assertArrayNotHasKey('hw_fresh_ink_score', $meta[203], 'Blocked story must be cleared');
        $this->assertGreaterThan(0.0, (float) $meta[201]['hw_fresh_ink_score']);

        // Calling hw_fresh_ink_story_ids(4, true) must NOT burn impressions on server render/cron.
        $ids = hw_fresh_ink_story_ids(4, true);
        $this->assertSame([201], $ids);
        $this->assertSame(10, (int) $meta[201]['hw_fresh_ink_impressions']);

        // Real viewport impression records once per viewer+story+day and dedupes repeat on same day.
        Functions\when('get_post_type')->justReturn('story');
        Functions\when('get_post_status')->justReturn('publish');
        Functions\when('get_post_field')->alias(static fn($field, $id) => $field === 'post_author' ? 77 : '');

        $owner_imp = hw_fresh_ink_record_viewport_impression(201, 'user_77', '20261229');
        $this->assertFalse($owner_imp['recorded']);
        $this->assertSame('owner_excluded', $owner_imp['reason']);
        $this->assertSame(10, (int) $meta[201]['hw_fresh_ink_impressions']);

        $first_imp = hw_fresh_ink_record_viewport_impression(201, 'user_99', '20261229');
        $this->assertTrue($first_imp['recorded']);
        $this->assertSame(11, (int) $meta[201]['hw_fresh_ink_impressions']);

        $dup_imp = hw_fresh_ink_record_viewport_impression(201, 'user_99', '20261229');
        $this->assertFalse($dup_imp['recorded']);
        $this->assertTrue($dup_imp['deduped']);
        $this->assertSame(11, (int) $meta[201]['hw_fresh_ink_impressions']);
    }

    public function test_cold_story_decay_drops_momentum_and_breakout_over_50_percent_after_14_idle_days(): void {
        $this->stubBasicWpHelpers();
        global $wpdb;

        $story_id = 301;
        $now = 1750000000;
        $chapter_ts = $now - (2 * DAY_IN_SECONDS);

        $meta = [
            $story_id => [
                'hw_story_unique_reader_count' => 80,
                'hw_story_weighted_unique_readers' => 80.0,
                'follow_count' => 25,
                'rating_count' => 10,
                'rating_weighted' => 4.6,
                'recommend_percent' => 90.0,
                'hw_story_completed_reader_count' => 30,
                'hw_retention_chapter_3_rate' => 0.75,
                'hw_avg_chapters_per_session' => 3.5,
                'hw_recent_open_count_7d' => 140,
                'hw_recent_unique_reader_count_7d' => 45,
                'hw_recent_weighted_unique_7d' => 45.0,
                'hw_prev_unique_reader_count_7d' => 10,
                'hw_recent_completion_count_7d' => 22,
                'hw_recent_follow_count_7d' => 12,
                'hw_recent_review_count_7d' => 4,
                'hw_story_chapter_ids' => [3001, 3002, 3003],
            ],
        ];
        $options = ['gmt_offset' => 0, 'hw_tracking_cold_decay_cursor' => 0];
        $transients = [
            'hw_discovery_benchmarks' => [
                'unique_readers_p75' => 50.0,
                'recent_readers_p75' => 20.0,
            ],
        ];
        $current_now = $now;

        Functions\when('get_post_type')->justReturn('story');
        Functions\when('get_post_status')->justReturn('publish');
        Functions\when('get_post_meta')->alias(static function ($id, $key = '', $single = false) use (&$meta) {
            return $meta[$id][$key] ?? '';
        });
        Functions\when('update_post_meta')->alias(static function ($id, $key, $val) use (&$meta) {
            $meta[$id][$key] = $val;
            return true;
        });
        Functions\when('get_option')->alias(static function ($k, $default = false) use (&$options) {
            return array_key_exists($k, $options) ? $options[$k] : $default;
        });
        Functions\when('update_option')->alias(static function ($k, $v) use (&$options) {
            $options[$k] = $v;
            return true;
        });
        Functions\when('get_transient')->alias(static function ($k) use (&$transients) {
            return $transients[$k] ?? false;
        });
        Functions\when('set_transient')->alias(static function ($k, $v) use (&$transients) {
            $transients[$k] = $v;
            return true;
        });
        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('wp_get_object_terms')->justReturn([]);
        Functions\when('current_time')->alias(static function ($type) use (&$current_now) {
            return $type === 'timestamp' ? $current_now : gmdate('Y-m-d H:i:s', $current_now);
        });
        Functions\when('get_post_time')->alias(static function ($fmt, $gmt, $id) use ($now, $chapter_ts) {
            if ((int) $id === 301) {
                return $now - (20 * DAY_IN_SECONDS);
            }
            return $chapter_ts - ((3003 - (int) $id) * 3 * DAY_IN_SECONDS);
        });

        // Peak scores while story is hot.
        hw_tracking_recalc_discovery($story_id);
        $peak_momentum = (float) $meta[$story_id]['hw_momentum_score'];
        $peak_breakout = (float) $meta[$story_id]['hw_breakout_score'];
        $peak_consistency = (float) $meta[$story_id]['hw_consistency_score'];

        $this->assertGreaterThan(40.0, $peak_momentum, 'Hot story should have substantial momentum');
        $this->assertGreaterThan(40.0, $peak_breakout, 'Hot story should have substantial breakout score');

        // Advance clock by 14 idle days with zero recent events in hw_tracking_events.
        $current_now = $now + (14 * DAY_IN_SECONDS);
        $wpdb = new class {
            public string $prefix = 'wp_';
            public string $posts = 'wp_posts';
            public string $postmeta = 'wp_postmeta';
            public function prepare($query, ...$args) {
                return $query;
            }
            public function get_col($sql) {
                return [301];
            }
            public function get_row($sql, $output = ARRAY_A) {
                return [
                    'open_count' => 0,
                    'open_unique' => 0,
                    'open_unique_auth' => 0,
                    'open_unique_guest' => 0,
                    'prev_open_unique' => 0,
                    'comp_count' => 0,
                    'follow_24h' => 0,
                    'follow_3d' => 0,
                    'follow_7d' => 0,
                    'review_24h' => 0,
                    'review_3d' => 0,
                    'review_7d' => 0,
                ];
            }
            public function get_results($sql, $output = ARRAY_A) {
                return [];
            }
        };

        Functions\when('hw_build_lock_acquire')->justReturn('lock_tok_1');
        Functions\when('hw_build_lock_release')->justReturn(true);

        $res = hw_tracking_run_cold_story_decay_sweep(50);

        $this->assertSame('ok', $res['status']);
        $this->assertSame(1, $res['processed']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_recent_follow_count_7d']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_recent_review_count_7d']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_recent_open_count_7d']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_recent_unique_reader_count_7d']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_recent_completion_count_7d']);

        $decayed_momentum = (float) $meta[$story_id]['hw_momentum_score'];
        $decayed_breakout = (float) $meta[$story_id]['hw_breakout_score'];
        $decayed_consistency = (float) $meta[$story_id]['hw_consistency_score'];

        $this->assertLessThan($peak_momentum * 0.5, $decayed_momentum, 'Momentum must drop >50% after 14 idle days');
        $this->assertSame(0.0, $decayed_momentum);
        $this->assertSame(0.0, $decayed_breakout);
        $this->assertLessThan($peak_consistency, $decayed_consistency, 'Consistency must decay as days since latest chapter increase');
    }

    public function test_story_owner_self_reads_increment_zero_public_counters(): void {
        $this->stubBasicWpHelpers();
        global $wpdb;

        $story_id = 400;
        $chapter_id = 401;
        $author_id = 42;
        $owner_key = 'user_' . $author_id;
        $now = 1750001000;

        $meta = [
            $story_id => [
                'hw_story_unique_reader_count' => 0,
                'hw_total_time_spent_seconds' => 0,
                'hw_retention_chapter_1_count' => 0,
                'hw_total_sessions' => 0,
                'hw_story_completed_reader_count' => 0,
                'hw_story_scroll_90_count' => 0,
            ],
            $chapter_id => [
                'story' => $story_id,
                'hw_chapter_open_count' => 0,
                'hw_chapter_unique_reader_count' => 0,
                'hw_chapter_completion_count' => 0,
                'hw_total_time_spent_seconds' => 0,
                'hw_scroll_90_count' => 0,
            ],
        ];
        $options = ['gmt_offset' => 0];
        $db_writes = [];

        $wpdb = new class($db_writes) {
            public string $prefix = 'wp_';
            private array $writes;
            public function __construct(array &$writes) {
                $this->writes = &$writes;
            }
            public function prepare($query, ...$args) {
                return $query . ' :: ' . json_encode($args);
            }
            public function query($sql) {
                $this->writes[] = (string) $sql;
                return 1;
            }
            public function get_row($sql, $output = ARRAY_A) {
                return null;
            }
            public function get_var($sql) {
                return 0;
            }
        };

        Functions\when('get_post_type')->alias(static fn($id) => (int) $id === $chapter_id ? 'chapter' : 'story');
        Functions\when('get_post_field')->alias(static fn($field, $id) => $field === 'post_author' ? $author_id : '');
        Functions\when('get_post_meta')->alias(static function ($id, $key = '', $single = false) use (&$meta) {
            return $meta[$id][$key] ?? '';
        });
        Functions\when('update_post_meta')->alias(static function ($id, $key, $val) use (&$meta) {
            $meta[$id][$key] = $val;
            return true;
        });
        Functions\when('get_option')->alias(static fn($k, $d = false) => $options[$k] ?? $d);
        Functions\when('current_time')->justReturn($now);
        Functions\when('get_current_user_id')->justReturn($author_id);
        Functions\when('hw_get_or_create_interaction')->justReturn(9001);
        Functions\when('hw_story_get_chapter_meta_rows')->justReturn([['ID' => $chapter_id]]);
        Functions\when('check_ajax_referer')->justReturn(true);
        Functions\when('hw_current_user_or_guest_key')->justReturn($owner_key);

        $json_response = null;
        Functions\when('wp_send_json_success')->alias(static function ($payload) use (&$json_response) {
            $json_response = $payload;
        });

        // 1. Chapter open by story owner.
        $open_res = hw_tracking_record_chapter_open($chapter_id, $story_id, $owner_key, 'sess_owner', $now);
        $this->assertSame(0, (int) $open_res['opens']);
        $this->assertSame(0, (int) $meta[$chapter_id]['hw_chapter_open_count']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_story_unique_reader_count']);
        $this->assertSame(0, (int) $meta[$chapter_id]['hw_chapter_unique_reader_count']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_retention_chapter_1_count']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_total_sessions']);

        // 2. Direct calls to retention, recent, return, complete, milestone by story owner.
        hw_tracking_retention($story_id, $owner_key, 1, $now);
        hw_tracking_recent($story_id, $owner_key, 'open', $now, true);
        hw_tracking_return($story_id, 9001, $owner_key, $now - (2 * DAY_IN_SECONDS), $now);
        $completed = hw_tracking_complete($story_id, $chapter_id, 9001, $owner_key, $now);
        $milestone = hw_tracking_milestone($story_id, $chapter_id, 9001, $owner_key, 90, $now);

        $this->assertFalse($completed);
        $this->assertFalse($milestone);
        $this->assertSame(0, (int) $meta[$story_id]['hw_retention_chapter_1_count']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_story_completed_reader_count']);
        $this->assertSame(0, (int) $meta[$chapter_id]['hw_chapter_completion_count']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_story_scroll_90_count']);
        $this->assertSame(0, (int) $meta[$chapter_id]['hw_scroll_90_count']);

        // Verify zero writes to hw_tracking_events or hw_tracking_marks.
        foreach ($db_writes as $sql) {
            $this->assertStringNotContainsString('hw_tracking_events', $sql);
            $this->assertStringNotContainsString('hw_tracking_marks', $sql);
            $this->assertStringNotContainsString('hw_tracking_sessions', $sql);
        }

        // 3. Chapter time ping by story owner.
        $_POST = [
            'chapter_id' => $chapter_id,
            'story_id' => $story_id,
            'seconds' => 60,
            'session_id' => 'sess_owner',
        ];
        hw_ajax_track_chapter_time();
        $_POST = [];

        $this->assertIsArray($json_response);
        $this->assertSame(0, (int) $json_response['seconds_added']);
        $this->assertSame('owner', $json_response['excluded']);
        $this->assertSame(0, (int) $meta[$chapter_id]['hw_total_time_spent_seconds']);
        $this->assertSame(0, (int) $meta[$story_id]['hw_total_time_spent_seconds']);
    }

    public function test_time_ping_wall_clock_clamping_blocks_spoofed_bursts_and_registers_ingest_writer(): void {
        // Rapid spoofed 300s ping only 2s after previous ping -> clamped to 2 + 10 = 12s.
        $this->assertSame(12, hw_tracking_clamp_ping_seconds(300, 1000, 1002, 10, 300));
        // Normal 45s flush after 45s wall time -> passes through completely.
        $this->assertSame(45, hw_tracking_clamp_ping_seconds(45, 1000, 1045, 10, 300));
        // Same-second duplicate with 0 grace -> clamped to 0.
        $this->assertSame(0, hw_tracking_clamp_ping_seconds(300, 1000, 1000, 0, 300));
        // Clock skew far in past -> clamped to 0.
        $this->assertSame(0, hw_tracking_clamp_ping_seconds(120, 1050, 1000, 10, 300));
        // Exceeding hard per-ping ceiling clamps to 300.
        $this->assertSame(300, hw_tracking_clamp_ping_seconds(999, 1000, 2000, 10, 300));
        // Zero/negative requested seconds -> 0.
        $this->assertSame(0, hw_tracking_clamp_ping_seconds(0, 1000, 1200, 10, 300));
        $this->assertSame(0, hw_tracking_clamp_ping_seconds(-5, 1000, 1200, 10, 300));

        // Verify ingest registry accurately tracks hw_ajax_track_chapter_time.
        $this->stubBasicWpHelpers();
        $writers = hw_discovery_ingest_writers();
        $this->assertArrayHasKey('hw_ajax_track_chapter_time', $writers);
        $this->assertSame('chapter_time', $writers['hw_ajax_track_chapter_time']);
    }

    public function test_guest_weighting_and_hourly_dedup_discount_cookie_farming(): void {
        $this->stubBasicWpHelpers();

        $this->assertSame(1.0, hw_tracking_reader_weight('user_42'));
        $this->assertSame(0.35, hw_tracking_reader_weight('guest_abc123'));
        $this->assertSame(0.0, hw_tracking_reader_weight(''));

        $k1 = hw_tracking_guest_hourly_dedup_key(55, '203.0.113.10', 'Mozilla/5.0', '2026122901');
        $k2 = hw_tracking_guest_hourly_dedup_key(55, '203.0.113.10', 'Mozilla/5.0', '2026122901');
        $k_next_hour = hw_tracking_guest_hourly_dedup_key(55, '203.0.113.10', 'Mozilla/5.0', '2026122902');
        $k_other_story = hw_tracking_guest_hourly_dedup_key(56, '203.0.113.10', 'Mozilla/5.0', '2026122901');

        $this->assertSame($k1, $k2);
        $this->assertNotSame($k1, $k_next_hour);
        $this->assertNotSame($k1, $k_other_story);

        $transients = [];
        Functions\when('get_transient')->alias(static function ($k) use (&$transients) {
            return $transients[$k] ?? false;
        });
        Functions\when('set_transient')->alias(static function ($k, $v) use (&$transients) {
            $transients[$k] = $v;
            return true;
        });

        // First guest cookie on IP+UA in hour is allowed.
        $this->assertTrue(hw_tracking_guest_hourly_dedup_allowed(55, 'guest_one', '203.0.113.10', 'BotUA', '2026122901'));
        // Same guest reading chapter 2 in same hour is still allowed.
        $this->assertTrue(hw_tracking_guest_hourly_dedup_allowed(55, 'guest_one', '203.0.113.10', 'BotUA', '2026122901'));
        // Cookie-cleared fresh guest key from same IP+UA in same hour is blocked.
        $this->assertFalse(hw_tracking_guest_hourly_dedup_allowed(55, 'guest_two', '203.0.113.10', 'BotUA', '2026122901'));
        // Logged-in user is never blocked by guest dedup.
        $this->assertTrue(hw_tracking_guest_hourly_dedup_allowed(55, 'user_99', '203.0.113.10', 'BotUA', '2026122901'));

        // Weighted discovery scoring: 10 authenticated readers (10.0) outrank 10 guests (3.5).
        $now = 1750002000;
        $meta = [
            501 => [
                'hw_story_unique_reader_count' => 10,
                'hw_story_weighted_unique_readers' => 10.0,
                'hw_recent_open_count_7d' => 20,
                'hw_recent_unique_reader_count_7d' => 10,
                'hw_recent_weighted_unique_7d' => 10.0,
                'hw_prev_unique_reader_count_7d' => 2,
                'rating_weighted' => 4.5,
                'hw_retention_chapter_3_rate' => 0.7,
            ],
            502 => [
                'hw_story_unique_reader_count' => 10,
                'hw_story_weighted_unique_readers' => 3.5,
                'hw_recent_open_count_7d' => 20,
                'hw_recent_unique_reader_count_7d' => 10,
                'hw_recent_weighted_unique_7d' => 3.5,
                'hw_prev_unique_reader_count_7d' => 2,
                'rating_weighted' => 4.5,
                'hw_retention_chapter_3_rate' => 0.7,
            ],
        ];
        $transients['hw_discovery_benchmarks'] = [
            'unique_readers_p75' => 25.0,
            'recent_readers_p75' => 15.0,
        ];
        Functions\when('get_post_type')->justReturn('story');
        Functions\when('get_post_meta')->alias(static function ($id, $key = '', $single = false) use (&$meta) {
            return $meta[$id][$key] ?? '';
        });
        Functions\when('update_post_meta')->alias(static function ($id, $key, $val) use (&$meta) {
            $meta[$id][$key] = $val;
            return true;
        });
        Functions\when('get_option')->justReturn([]);
        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('wp_get_object_terms')->justReturn([]);
        Functions\when('current_time')->justReturn($now);
        Functions\when('get_post_time')->justReturn($now - (10 * DAY_IN_SECONDS));

        hw_tracking_recalc_discovery(501);
        hw_tracking_recalc_discovery(502);

        $this->assertGreaterThan(
            (float) $meta[502]['hw_momentum_score'],
            (float) $meta[501]['hw_momentum_score'],
            'Authenticated readership must earn strictly higher momentum than discounted guest clicks'
        );
        $this->assertGreaterThan(
            (float) $meta[502]['hw_unique_reader_confidence'],
            (float) $meta[501]['hw_unique_reader_confidence']
        );
    }

    public function test_time_ping_handler_clamps_and_respects_ingest_quarantine(): void {
        $this->stubBasicWpHelpers();
        global $wpdb;

        $story_id = 600;
        $chapter_id = 601;
        $pid = 9600;
        $now = 1750005000;
        $two_seconds_ago = gmdate('Y-m-d H:i:s', $now - 2);

        $meta = [
            $story_id => ['hw_total_time_spent_seconds' => 100],
            $chapter_id => ['story' => $story_id, 'hw_total_time_spent_seconds' => 40],
            $pid => [
                'interaction_story' => $story_id,
                'total_time_spent_seconds' => 40,
                'last_time_ping_at' => $two_seconds_ago,
            ],
        ];
        $transients = [];
        $queries = [];
        $wpdb = new class($queries) {
            public string $prefix = 'wp_';
            private array $queries;
            public function __construct(array &$queries) {
                $this->queries = &$queries;
            }
            public function prepare($q, ...$a) {
                return $q . ' :: ' . json_encode($a);
            }
            public function query($sql) {
                $this->queries[] = (string) $sql;
                return 1;
            }
            public function get_row($sql, $output = ARRAY_A) {
                return null;
            }
            public function get_var($sql) {
                return 0;
            }
            public function esc_like($text) {
                return addcslashes((string) $text, '_%\\');
            }
            public function get_charset_collate() {
                return 'DEFAULT CHARSET=utf8mb4';
            }
        };

        Functions\when('check_ajax_referer')->justReturn(true);
        Functions\when('get_post_type')->alias(static fn($id) => (int) $id === $chapter_id ? 'chapter' : 'story');
        Functions\when('get_post_field')->alias(static fn($field, $id) => $field === 'post_author' ? 11 : '');
        Functions\when('get_post_meta')->alias(static function ($id, $key = '', $single = false) use (&$meta) {
            return $meta[$id][$key] ?? '';
        });
        Functions\when('update_post_meta')->alias(static function ($id, $key, $val) use (&$meta) {
            $meta[$id][$key] = $val;
            return true;
        });
        Functions\when('get_option')->alias(static fn($k, $d = false) => $k === 'gmt_offset' ? 0 : $d);
        Functions\when('update_option')->justReturn(true);
        Functions\when('get_transient')->alias(static function ($k) use (&$transients) {
            return $transients[$k] ?? false;
        });
        Functions\when('set_transient')->alias(static function ($k, $v) use (&$transients) {
            $transients[$k] = $v;
            return true;
        });
        Functions\when('current_time')->justReturn($now);
        Functions\when('get_current_user_id')->justReturn(88);
        Functions\when('hw_current_user_or_guest_key')->justReturn('user_88');
        Functions\when('hw_get_or_create_interaction')->justReturn($pid);

        $response = null;
        Functions\when('wp_send_json_success')->alias(static function ($payload) use (&$response) {
            $response = $payload;
        });

        // 1. Spoofed 300s ping 2s after last ping gets clamped to 12s.
        hw_discovery_ingest_flush_cache();
        $_POST = ['chapter_id' => $chapter_id, 'story_id' => $story_id, 'seconds' => 300, 'session_id' => 's1'];
        hw_ajax_track_chapter_time();
        $_POST = [];

        $this->assertSame(12, (int) $response['seconds_added']);
        $this->assertSame(52, (int) $meta[$chapter_id]['hw_total_time_spent_seconds']);
        $this->assertSame(112, (int) $meta[$story_id]['hw_total_time_spent_seconds']);

        // 2. Quarantined reader (hw_discovery_ingest_allowed filter returns false) does NOT add public totals.
        $meta[$pid]['last_time_ping_ts'] = $now - 60;
        $meta[$pid]['last_time_ping_at'] = gmdate('Y-m-d H:i:s', $now - 60);
        hw_discovery_ingest_flush_cache();
        Functions\when('apply_filters')->alias(static function ($tag, $val) {
            if ($tag === 'hw_discovery_ingest_allowed') {
                return false;
            }
            return $val;
        });

        $_POST = ['chapter_id' => $chapter_id, 'story_id' => $story_id, 'seconds' => 45, 'session_id' => 's1'];
        hw_ajax_track_chapter_time();
        $_POST = [];

        $this->assertSame(45, (int) $response['seconds_added']);
        $this->assertSame(52, (int) $meta[$chapter_id]['hw_total_time_spent_seconds'], 'Quarantined ping must not increment chapter public total');
        $this->assertSame(112, (int) $meta[$story_id]['hw_total_time_spent_seconds'], 'Quarantined ping must not increment story public total');
    }

    public function test_benchmark_pack_uses_nonzero_population_and_single_pass_refresh_matches_full_build(): void {
        $this->stubBasicWpHelpers();
        $transients = [];
        Functions\when('current_time')->justReturn('2026-12-29 02:00:00');
        Functions\when('set_transient')->alias(static function ($k, $v) use (&$transients) {
            $transients[$k] = $v;
            return true;
        });

        // 7 unread/idle stories + 3 active stories: non-zero population prevents p50/p75 collapse to 0.
        $rows = [];
        for ($i = 1; $i <= 7; $i++) {
            $rows[$i] = [
                'hw_story_unique_reader_count' => 0,
                'follow_count' => 0,
                'rating_count' => 0,
                'rating_weighted' => 0.0,
                'hw_recent_unique_reader_count_7d' => 0,
                'hw_recent_open_count_7d' => 0,
                'hw_popularity_score' => 0.0,
            ];
        }
        $rows[8] = ['hw_story_unique_reader_count' => 20, 'follow_count' => 5, 'rating_count' => 3, 'rating_weighted' => 4.2, 'hw_recent_unique_reader_count_7d' => 10, 'hw_recent_open_count_7d' => 25, 'hw_popularity_score' => 0.0];
        $rows[9] = ['hw_story_unique_reader_count' => 60, 'follow_count' => 15, 'rating_count' => 8, 'rating_weighted' => 4.5, 'hw_recent_unique_reader_count_7d' => 30, 'hw_recent_open_count_7d' => 70, 'hw_popularity_score' => 0.0];
        $rows[10] = ['hw_story_unique_reader_count' => 100, 'follow_count' => 30, 'rating_count' => 12, 'rating_weighted' => 4.8, 'hw_recent_unique_reader_count_7d' => 50, 'hw_recent_open_count_7d' => 120, 'hw_popularity_score' => 0.0];

        $pack = hw_ranking_build_benchmark_pack($rows);

        $this->assertSame(3, (int) $pack['profiles']['readers']['count']);
        $this->assertSame(60.0, (float) $pack['profiles']['readers']['p50']);
        $this->assertSame(80.0, (float) $pack['profiles']['readers']['p75']);
        $this->assertSame(30.0, (float) $pack['profiles']['recent_unique_7d']['p50']);
        $this->assertSame(40.0, (float) $pack['profiles']['recent_unique_7d']['p75']);

        // Single-pass popularity refresh produces identical popularity_stored profile/sorted as full rebuild.
        $pop_vals = [];
        foreach ($rows as $sid => $row) {
            $pop = hw_ranking_popularity_from_benchmarks($row, $pack);
            $rows[$sid]['hw_popularity_score'] = $pop;
            $pop_vals[] = (float) $pop;
        }
        $single_pass = hw_ranking_refresh_benchmark_pack_metric($pack, 'popularity_stored', $pop_vals);
        $full_rebuild = hw_ranking_build_benchmark_pack($rows);

        $this->assertSame($full_rebuild['profiles']['popularity_stored'], $single_pass['profiles']['popularity_stored']);
        $this->assertSame($full_rebuild['sorted']['popularity_stored'], $single_pass['sorted']['popularity_stored']);

        // Syncing hw_discovery_benchmarks from profiles writes consistent non-zero values + recent_readers_max.
        hw_ranking_sync_discovery_transient_from_profiles($single_pass['profiles']);
        $this->assertArrayHasKey('hw_discovery_benchmarks', $transients);
        $this->assertSame(80.0, (float) $transients['hw_discovery_benchmarks']['unique_readers_p75']);
        $this->assertSame(40.0, (float) $transients['hw_discovery_benchmarks']['recent_readers_p75']);
        $this->assertSame(50.0, (float) $transients['hw_discovery_benchmarks']['recent_readers_max']);
    }

    public function test_consistency_copy_and_snapshot_structural_guardrails(): void {
        $this->stubBasicWpHelpers();

        $defs = hw_rankings_category_defs();
        $cons = array_values(array_filter($defs, static fn($d) => ($d['id'] ?? '') === 'consistency'));
        $this->assertNotEmpty($cons);
        $this->assertStringContainsString('60-day published chapter cadence', (string) $cons[0]['blurb']);
        $this->assertStringNotContainsString('not publish cadence', (string) $cons[0]['blurb']);

        Functions\when('get_post_meta')->justReturn(0);
        $summary = hw_stats_public_summary(10);
        $this->assertStringContainsString('60-day published chapter cadence', (string) $summary['rising_alias']['blurb']);

        // Collections snapshot trusts filter + single-pass benchmark build.
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/discovery/';
        $coll_src = (string) file_get_contents($theme . 'HearthWriteCollectionsSnapshot.php');
        $home_src = (string) file_get_contents($theme . 'HearthWriteHomeSnapshot.php');
        $bench_src = (string) file_get_contents($theme . 'HearthWriteRankingBenchmarks.php');

        $this->assertStringContainsString('hw_story_trust_filter_ids($story_ids)', $coll_src);
        $this->assertSame(1, substr_count($coll_src, 'hw_ranking_build_benchmark_pack($rows)'));
        $this->assertSame(1, substr_count($home_src, 'hw_ranking_build_benchmark_pack($rows)'));
        $this->assertStringNotContainsString('$bench_pre', $coll_src);
        $this->assertStringNotContainsString('$bench_pre', $home_src);
        $this->assertStringNotContainsString('!function_exists(\'hw_score_to_stored\') { return max', $bench_src);
    }
}
