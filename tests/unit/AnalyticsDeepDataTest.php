<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

/**
 * Unit tests for Wave 2A Deep Author Analytics:
 * - Schema v26, migration 0026, reader store & manifest registration
 * - hw_track_chapter_dropoff AJAX registry & nonce contract
 * - Attribution sanitizer, drop-off clamping, owner exclusion & conversion hooks
 * - Decile bucket math & honest low-sample gates across all 6 deep read helpers
 */
final class AnalyticsDeepDataTest extends HearthwriteUnitTestCase {

    protected function setUp(): void {
        parent::setUp();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('sanitize_text_field')->alias(static fn($s): string => trim(strip_tags((string) $s)));
        Functions\when('sanitize_key')->alias(static function ($key): string {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key) ?? '');
        });
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('hw_now_mysql')->justReturn('2027-01-02 12:00:00');
        Functions\when('hw_table_name')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
        Functions\when('hw_table_exists')->justReturn(true);
        Functions\when('get_the_title')->alias(static fn($id): string => 'Arc Title #' . (int) $id);
        Functions\when('wp_timezone')->alias(static fn(): DateTimeZone => new DateTimeZone('UTC'));
    }

    protected function tearDown(): void {
        unset($GLOBALS['wpdb']);
        parent::tearDown();
    }

    /**
     * @param array<string,callable> $handlers
     */
    private function makeFakeWpdb(array $handlers = []): object {
        return new class($handlers) {
            public string $prefix = 'wp_';
            /** @var list<string> */
            public array $queries = [];
            /** @var array<string,callable> */
            private array $handlers;

            /** @param array<string,callable> $handlers */
            public function __construct(array $handlers) {
                $this->handlers = $handlers;
            }

            public function prepare(string $query, ...$args): string {
                if (count($args) === 1 && is_array($args[0])) {
                    $args = $args[0];
                }
                $i = 0;
                return (string) preg_replace_callback('/%[idsf]/', static function (array $m) use ($args, &$i): string {
                    $val = $args[$i++] ?? '';
                    if ($m[0] === '%i') {
                        return (string) $val;
                    }
                    if ($m[0] === '%d') {
                        return (string) (int) $val;
                    }
                    if ($m[0] === '%f') {
                        return (string) (float) $val;
                    }
                    return "'" . addslashes((string) $val) . "'";
                }, $query);
            }

            public function query(string $sql) {
                $this->queries[] = $sql;
                return isset($this->handlers['query']) ? ($this->handlers['query'])($sql) : 1;
            }

            public function get_var(string $sql) {
                $this->queries[] = $sql;
                return isset($this->handlers['get_var']) ? ($this->handlers['get_var'])($sql) : null;
            }

            public function get_col(string $sql): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_col']) ? (array) ($this->handlers['get_col'])($sql) : [];
            }

            public function get_results(string $sql, $output = null): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_results']) ? (array) ($this->handlers['get_results'])($sql) : [];
            }
        };
    }

    public function test_schema_v26_migration_0026_reader_stores_manifest_and_ajax_registry(): void {
        $root = dirname(__DIR__, 2);
        require_once $root . '/wp-content/themes/kadence-child/PHP/core/HearthWriteSchema.php';
        require_once $root . '/wp-content/themes/kadence-child/PHP/core/HearthWriteReaderStores.php';
        require_once $root . '/wp-content/themes/kadence-child/PHP/core/HearthWriteAjaxRegistry.php';
        $manifest = require $root . '/wp-content/themes/kadence-child/PHP/manifest.php';

        $this->assertGreaterThanOrEqual(26, (int) HW_SCHEMA_VERSION);

        $known = hw_schema_known_tables();
        $this->assertArrayHasKey('hw_chapter_dropoff_buckets', $known);
        $this->assertArrayHasKey('hw_tracking_session_attribution', $known);

        $installers = hw_schema_installers();
        $this->assertArrayHasKey('hw_analytics_deep_install', $installers);
        $this->assertSame(2, $installers['hw_analytics_deep_install']['tables']);

        $stores = hw_reader_keyed_stores();
        $this->assertArrayHasKey('hw_tracking_session_attribution', $stores);
        $this->assertSame('reassign', $stores['hw_tracking_session_attribution']['strategy']);

        $this->assertSame('studio/HearthWriteAnalyticsDeepData.php', $manifest['HearthWriteAnalyticsDeepData.php'] ?? null);
        $this->assertSame('studio/HearthWriteAnalyticsDeepRender.php', $manifest['HearthWriteAnalyticsDeepRender.php'] ?? null);

        $desc = hw_ajax_descriptor('hw_track_chapter_dropoff');
        $this->assertNotNull($desc);
        $this->assertTrue($desc['mutating']);
        $this->assertSame('guest', $desc['auth']);
        $this->assertSame('hw_story_nonce', $desc['nonce']);
        $this->assertSame(120, $desc['limit']);
        $this->assertSame(60, $desc['window']);

        $mig = require $root . '/infra/migrations/0026-deep-analytics.php';
        $this->assertIsCallable($mig['up'] ?? null);

        $deep_file = $root . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteAnalyticsDeepData.php';
        $src = (string) file_get_contents($deep_file);
        $lines = count(file($deep_file) ?: []);
        $this->assertLessThanOrEqual(750, $lines, 'HearthWriteAnalyticsDeepData.php must stay <= 750 lines');
        $this->assertStringContainsString("check_ajax_referer('hw_story_nonce', 'nonce')", $src);
        $this->assertStringContainsString("add_action('wp_ajax_hw_track_chapter_dropoff'", $src);
        $this->assertStringContainsString("add_action('wp_ajax_nopriv_hw_track_chapter_dropoff'", $src);
        foreach (['hw_reader_xp', 'hw_author_xp', 'hw_user_badges', 'hw_streaks', 'hw_gam_award(', 'hw_lds_evidence'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $src);
        }
    }

    public function test_attribution_sanitizer_and_dropoff_recording_clamps_and_writes(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteAnalyticsDeepData.php';

        $clean = hw_analytics_deep_sanitize_attribution([
            'session_id' => '  hw_abc-123!@#  ',
            'utm_source' => '  Reddit<script>  ',
            'utm_medium' => 'SOCIAL/Paid',
            'utm_campaign' => str_repeat('a', 120),
            'promo_campaign_id' => '42',
        ]);
        $this->assertSame('hw_abc-123', $clean['session_id']);
        $this->assertSame('reddit', $clean['utm_source']);
        $this->assertSame('social/paid', $clean['utm_medium']);
        $this->assertSame(80, strlen($clean['utm_campaign']));
        $this->assertSame(42, $clean['promo_campaign_id']);

        $wpdb = $this->makeFakeWpdb();
        $GLOBALS['wpdb'] = $wpdb;

        $res = hw_analytics_deep_record_dropoff(10, 101, 2, 5, 999999, 'guest_xyz', [
            'session_id' => 'sess_01',
            'utm_source' => 'discord',
            'utm_medium' => 'community',
            'utm_campaign' => 'launch',
            'promo_campaign_id' => 0,
        ]);
        $this->assertTrue($res['recorded']);
        $this->assertTrue($res['attributed']);
        $this->assertSame(5, $res['max_bucket'], 'max_bucket must be promoted >= exit_bucket');
        $this->assertSame(5, $res['exit_bucket']);
        $this->assertSame(300000, $res['dwell_ms'], 'dwell_ms must clamp at 300000');
        $this->assertCount(2, $wpdb->queries);
        $this->assertStringContainsString('wp_hw_chapter_dropoff_buckets', $wpdb->queries[0]);
        $this->assertStringContainsString('INSERT IGNORE INTO wp_hw_tracking_session_attribution', $wpdb->queries[1]);

        // Conversion hooks: ch2 ignored, ch3 updates reached_ch3; non-follow ignored, follow updates converted_follow
        Functions\when('hw_tracking_chapter_order')->alias(static fn($cid): int => (int) $cid === 103 ? 3 : 2);
        hw_analytics_deep_on_chapter_completed(10, 102, 'guest_xyz', true);
        $this->assertCount(2, $wpdb->queries);
        hw_analytics_deep_on_chapter_completed(10, 103, 'guest_xyz', true);
        $this->assertCount(3, $wpdb->queries);
        $this->assertStringContainsString('SET reached_ch3 = 1', $wpdb->queries[2]);

        Functions\when('hw_tracking_reader_key')->justReturn('guest_xyz');
        hw_analytics_deep_on_interaction_event(10, 'like', 'added', 1);
        $this->assertCount(3, $wpdb->queries);
        hw_analytics_deep_on_interaction_event(10, 'follow', 'added', 2);
        $this->assertCount(4, $wpdb->queries);
        $this->assertStringContainsString('SET converted_follow = 1', $wpdb->queries[3]);

        // Owner/co-author exclusion
        Functions\when('get_post_field')->alias(static fn($f, $id): int => 7);
        $this->assertTrue(hw_analytics_deep_is_excluded_reader(10, 'user_7', 7));
        $this->assertFalse(hw_analytics_deep_is_excluded_reader(10, 'user_99', 99));
    }

    public function test_dropoff_bucket_math_and_low_sample_gate(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteAnalyticsDeepData.php';

        $low = hw_ad_deep_build_dropoff_buckets([
            ['bucket_idx' => 0, 'reach_count' => 9, 'exit_count' => 5, 'dwell_ms_sum' => 25000],
            ['bucket_idx' => 1, 'reach_count' => 4, 'exit_count' => 4, 'dwell_ms_sum' => 20000],
        ], 10);
        $this->assertFalse($low['available']);
        $this->assertSame('low_sample', $low['reason']);
        $this->assertSame(9, $low['total_exits']);
        $this->assertNull($low['peak_bucket']);
        $this->assertCount(10, $low['buckets']);

        $ok = hw_ad_deep_build_dropoff_buckets([
            ['bucket_idx' => 0, 'reach_count' => 20, 'exit_count' => 4, 'dwell_ms_sum' => 20000],
            ['bucket_idx' => 3, 'reach_count' => 16, 'exit_count' => 10, 'dwell_ms_sum' => 125000],
            ['bucket_idx' => 9, 'reach_count' => 6, 'exit_count' => 6, 'dwell_ms_sum' => 60000],
        ], 10);
        $this->assertTrue($ok['available']);
        $this->assertSame(20, $ok['total_exits']);
        $this->assertSame(3, $ok['peak_bucket']);
        $this->assertSame(50.0, $ok['buckets'][3]['exit_pct']);
        $this->assertSame(12.5, $ok['buckets'][3]['avg_dwell_s']);
        $this->assertSame('30–40%', $ok['buckets'][3]['label']);
    }

    public function test_arc_rollup_release_velocity_binge_attribution_and_entity_gates(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteAnalyticsDeepData.php';

        // 1. Low-sample gates with empty DB & < 5 chapters
        $GLOBALS['wpdb'] = $this->makeFakeWpdb();
        Functions\when('hw_ad_get_story_chapter_ids_ordered')->justReturn([201, 202, 203]);
        Functions\when('get_post_meta')->justReturn(0);
        Functions\when('get_post_time')->justReturn(0);

        $this->assertFalse(hw_ad_deep_arc_rollup(10)['available']);
        $this->assertFalse(hw_ad_deep_release_velocity(10)['available']);
        $this->assertFalse(hw_ad_deep_binge_and_silent(10)['available']);
        $this->assertFalse(hw_ad_deep_attribution_funnel(10, 30)['available']);
        $this->assertFalse(hw_ad_deep_entity_engagement(10)['available']);
    }

    public function test_deep_read_helpers_happy_paths_above_thresholds(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteAnalyticsDeepData.php';

        $chapters = [301, 302, 303, 304, 305];
        Functions\when('hw_ad_get_story_chapter_ids_ordered')->justReturn($chapters);

        // Publish timestamps: Mon 12:00 UTC, Wed 15:00 UTC, Fri 18:00 UTC, Mon 12:00 UTC, Wed 15:00 UTC
        $pub_ts = [
            301 => strtotime('2026-12-07 12:00:00 UTC'),
            302 => strtotime('2026-12-09 15:00:00 UTC'),
            303 => strtotime('2026-12-11 18:00:00 UTC'),
            304 => strtotime('2026-12-14 12:00:00 UTC'),
            305 => strtotime('2026-12-16 15:00:00 UTC'),
        ];
        Functions\when('get_post_time')->alias(static fn($fmt, $gmt, $cid): int => (int) ($pub_ts[(int) $cid] ?? 0));

        $meta = [
            301 => ['chapter_volume_id' => 1, 'chapter_arc_id' => 11, 'hw_chapter_unique_opens' => 100, 'hw_chapter_completion_rate' => 0.80, 'hw_chapter_word_count' => 1200],
            302 => ['chapter_volume_id' => 1, 'chapter_arc_id' => 11, 'hw_chapter_unique_opens' => 80, 'hw_chapter_completion_rate' => 75.0, 'hw_chapter_word_count' => 2000],
            303 => ['chapter_volume_id' => 1, 'chapter_arc_id' => 11, 'hw_chapter_unique_opens' => 60, 'hw_chapter_completion_rate' => 0.70, 'hw_chapter_word_count' => 3000],
            304 => ['chapter_volume_id' => 1, 'chapter_arc_id' => 12, 'hw_chapter_unique_opens' => 50, 'hw_chapter_completion_rate' => 0.85, 'hw_chapter_word_count' => 4500],
            305 => ['chapter_volume_id' => 1, 'chapter_arc_id' => 12, 'hw_chapter_unique_opens' => 45, 'hw_chapter_completion_rate' => 0.90, 'hw_chapter_word_count' => 2200],
        ];
        Functions\when('get_post_meta')->alias(static fn($cid, $key) => $meta[(int) $cid][$key] ?? '');

        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_results' => static function (string $sql) use ($pub_ts): array {
                if (str_contains($sql, 'wp_hw_chapter_comments')) {
                    return [
                        ['chapter_id' => 301, 'cnt' => 6],
                        ['chapter_id' => 302, 'cnt' => 3],
                        ['chapter_id' => 303, 'cnt' => 3],
                    ];
                }
                if (str_contains($sql, 'wp_hw_tracking_events') && str_contains($sql, 'MIN(created_at)')) {
                    return [
                        ['chapter_id' => 301, 'reader_key' => 'u1', 'first_open' => gmdate('Y-m-d H:i:s', $pub_ts[301] + 3600)],
                        ['chapter_id' => 301, 'reader_key' => 'u2', 'first_open' => gmdate('Y-m-d H:i:s', $pub_ts[301] + 7200)],
                        ['chapter_id' => 301, 'reader_key' => 'u3', 'first_open' => gmdate('Y-m-d H:i:s', $pub_ts[301] + 100000)],
                        ['chapter_id' => 304, 'reader_key' => 'u1', 'first_open' => gmdate('Y-m-d H:i:s', $pub_ts[304] + 3600)],
                        ['chapter_id' => 304, 'reader_key' => 'u2', 'first_open' => gmdate('Y-m-d H:i:s', $pub_ts[304] + 7200)],
                        ['chapter_id' => 304, 'reader_key' => 'u3', 'first_open' => gmdate('Y-m-d H:i:s', $pub_ts[304] + 10800)],
                        ['chapter_id' => 302, 'reader_key' => 'u1', 'first_open' => gmdate('Y-m-d H:i:s', $pub_ts[302] + 3600)],
                    ];
                }
                if (str_contains($sql, 'wp_hw_tracking_sessions')) {
                    $rows = [];
                    for ($i = 1; $i <= 5; $i++) {
                        $rows[] = [
                            'reader_key' => 'binge_' . $i,
                            'sess_cnt' => 1,
                            'first_binge_at' => gmdate('Y-m-d H:i:s', $pub_ts[304] - 3600),
                        ];
                    }
                    return $rows;
                }
                if (str_contains($sql, 'wp_hw_tracking_events') && str_contains($sql, 'created_at >=')) {
                    return [
                        ['reader_key' => 'binge_1', 'created_at' => gmdate('Y-m-d H:i:s', $pub_ts[304] + 3600)],
                        ['reader_key' => 'binge_2', 'created_at' => gmdate('Y-m-d H:i:s', $pub_ts[304] + 86400)],
                        ['reader_key' => 'binge_3', 'created_at' => gmdate('Y-m-d H:i:s', $pub_ts[304] + 2 * 86400)],
                    ];
                }
                if (str_contains($sql, 'wp_hw_tracking_session_attribution')) {
                    return [
                        ['source_key' => 'reddit', 'sessions' => 10, 'ch3_count' => 6, 'follow_count' => 3],
                        ['source_key' => 'promo:7', 'sessions' => 5, 'ch3_count' => 2, 'follow_count' => 1],
                    ];
                }
                if (str_contains($sql, 'wp_hw_story_manager_links')) {
                    return [
                        ['entity_id' => 91, 'name' => 'Elena', 'entity_type' => 'character', 'chapter_id' => 301],
                        ['entity_id' => 91, 'name' => 'Elena', 'entity_type' => 'character', 'chapter_id' => 302],
                        ['entity_id' => 91, 'name' => 'Elena', 'entity_type' => 'character', 'chapter_id' => 303],
                        ['entity_id' => 92, 'name' => 'Minor NPC', 'entity_type' => 'character', 'chapter_id' => 304],
                    ];
                }
                return [];
            },
            'get_col' => static function (string $sql): array {
                if (str_contains($sql, 'wp_hw_tracking_state')) {
                    return ['u_silent_1', 'u_silent_2', 'u_vocal_1'];
                }
                if (str_contains($sql, 'wp_hw_chapter_comments')) {
                    return ['u_vocal_1'];
                }
                return [];
            },
        ]);

        $arc = hw_ad_deep_arc_rollup(10);
        $this->assertTrue($arc['available']);
        $this->assertCount(2, $arc['arcs']);
        $this->assertCount(4, $arc['length_bands']);
        $this->assertNotNull($arc['cadence_note']);
        $this->assertSame(80.0, $arc['arcs'][0]['avg_opens']);

        $vel = hw_ad_deep_release_velocity(10);
        $this->assertTrue($vel['available']);
        $this->assertSame('Mon', $vel['best_weekday']);
        $this->assertSame('12:00–15:00', $vel['best_window_label']);
        $this->assertCount(7, $vel['weekday_series']);

        $binge = hw_ad_deep_binge_and_silent(10);
        $this->assertTrue($binge['available']);
        $this->assertTrue($binge['binge_available']);
        $this->assertSame(60.0, $binge['binge_to_wait_pct']);
        $this->assertSame(2, $binge['silent_loyalists']);
        $this->assertSame(3, $binge['loyal_readers_total']);

        $funnel = hw_ad_deep_attribution_funnel(10, 0);
        $this->assertTrue($funnel['available']);
        $this->assertSame(15, $funnel['total_sessions']);
        $this->assertSame('reddit', $funnel['sources'][0]['source']);
        $this->assertSame(60.0, $funnel['sources'][0]['ch3_rate']);
        $this->assertSame('promo:7', $funnel['sources'][1]['source']);

        $ent = hw_ad_deep_entity_engagement(10);
        $this->assertTrue($ent['available']);
        $this->assertCount(1, $ent['entities'], 'Entity with < 3 linked chapters must be gated out');
        $this->assertSame('Elena', $ent['entities'][0]['name']);
        $this->assertSame(3, $ent['entities'][0]['chapters']);
        $this->assertSame(75.0, $ent['entities'][0]['avg_completion_pct']);
    }
}
