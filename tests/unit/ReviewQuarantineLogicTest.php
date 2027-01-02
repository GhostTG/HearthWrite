<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

/**
 * Pure unit tests for Wave 1B:
 * - Schema v25 + Migration 0025 + hw_moderation_appeals registration
 * - Persistent discovery_quarantined column/index, column map, sticky upsert & setter
 * - Ratings quarantine reads & store-handle marking
 * - Commons Trust D11 quality-only formula, eligible voter gate, and gam_firewall isolation
 */
final class ReviewQuarantineLogicTest extends HearthwriteUnitTestCase {

    protected function set_up() {
        parent::set_up();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }
        if (!defined('HOUR_IN_SECONDS')) {
            define('HOUR_IN_SECONDS', 3600);
        }

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('add_action')->justReturn(true);
        Functions\when('apply_filters')->alias(static function (string $hook, $value) {
            return $value;
        });
        Functions\when('sanitize_text_field')->returnArg();
        Functions\when('sanitize_key')->alias(static function ($key): string {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key) ?? '');
        });
        Functions\when('wp_kses_post')->returnArg();
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('current_time')->justReturn('2027-01-02 04:00:00');
        Functions\when('hw_now_mysql')->justReturn('2027-01-02 04:00:00');
        Functions\when('hw_table_name')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
    }

    /**
     * @param array<string,callable> $overrides
     */
    private function makeFakeWpdb(array $overrides = []): object {
        return new class($overrides) {
            public string $prefix = 'wp_';
            public int $insert_id = 0;
            /** @var array<int,array<string,mixed>> */
            public array $inserts = [];
            /** @var array<int,array<string,mixed>> */
            public array $updates = [];
            /** @var array<string,callable> */
            private array $overrides;

            /** @param array<string,callable> $overrides */
            public function __construct(array $overrides) {
                $this->overrides = $overrides;
            }

            public function get_charset_collate(): string {
                return 'DEFAULT CHARACTER SET utf8mb4';
            }

            public function prepare(string $query, ...$args): string {
                if (count($args) === 1 && is_array($args[0])) {
                    $args = $args[0];
                }
                $i = 0;
                return (string) preg_replace_callback('/%[isdf]/', static function (array $m) use ($args, &$i): string {
                    $v = $args[$i++] ?? '';
                    if ($m[0] === '%d') {
                        return (string) ((int) $v);
                    }
                    if ($m[0] === '%f') {
                        return (string) ((float) $v);
                    }
                    if ($m[0] === '%i') {
                        return '`' . preg_replace('/[^a-zA-Z0-9_]/', '', (string) $v) . '`';
                    }
                    return "'" . addslashes((string) $v) . "'";
                }, $query);
            }

            public function get_var(string $sql) {
                return isset($this->overrides['get_var']) ? ($this->overrides['get_var'])($sql) : null;
            }

            public function get_row(string $sql, $output = ARRAY_A) {
                return isset($this->overrides['get_row']) ? ($this->overrides['get_row'])($sql, $output) : null;
            }

            public function get_results(string $sql, $output = ARRAY_A): array {
                return isset($this->overrides['get_results']) ? (array) ($this->overrides['get_results'])($sql, $output) : [];
            }

            public function get_col(string $sql, int $x = 0): array {
                return isset($this->overrides['get_col']) ? (array) ($this->overrides['get_col'])($sql, $x) : [];
            }

            public function insert(string $table, array $data, $format = null) {
                $this->insert_id++;
                $this->inserts[] = ['table' => $table, 'data' => $data];
                return 1;
            }

            public function update(string $table, array $data, array $where, $format = null, $where_format = null) {
                $this->updates[] = ['table' => $table, 'data' => $data, 'where' => $where];
                return 1;
            }
        };
    }

    public function test_schema_v25_migration_0025_and_known_tables(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/core/HearthWriteSchema.php';

        $this->assertGreaterThanOrEqual(25, (int) HW_SCHEMA_VERSION);
        $known = hw_schema_known_tables();
        $this->assertArrayHasKey('hw_story_reviews', $known);
        $this->assertArrayHasKey('hw_moderation_appeals', $known);
        $this->assertTrue($known['hw_moderation_appeals']);

        $migration_path = dirname(__DIR__, 2) . '/infra/migrations/0025-hardening-integrity.php';
        $this->assertFileExists($migration_path);
        $spec = require $migration_path;
        $this->assertIsArray($spec);
        $this->assertIsString($spec['label'] ?? null);
        $this->assertIsCallable($spec['up'] ?? null);

        $deleted_options = [];
        $boot_flags = [];
        Functions\when('delete_option')->alias(static function (string $opt) use (&$deleted_options): bool {
            $deleted_options[] = $opt;
            return true;
        });
        Functions\when('get_option')->alias(static function (string $opt, $default = false) {
            if ($opt === 'hw_review_store_version') {
                return defined('HW_REVIEW_STORE_VERSION') ? HW_REVIEW_STORE_VERSION : '1.2.0';
            }
            if ($opt === 'hw_moderation_db_v') {
                return defined('HW_MODERATION_DB_VERSION') ? HW_MODERATION_DB_VERSION : '1.0.0';
            }
            return $default;
        });
        Functions\when('update_option')->alias(static function (string $opt, $val) use (&$boot_flags): bool {
            if ($opt === 'hw_boot_flags' && is_array($val)) {
                $boot_flags = $val;
            }
            return true;
        });

        // Stub hw_moderation_install only if not yet loaded, so unit test stays free of wp-admin/includes/upgrade.php.
        if (!function_exists('hw_moderation_install')) {
            Functions\when('hw_moderation_install')->justReturn(null);
        }

        $result = ($spec['up'])();
        $this->assertContains('hw_review_store_version', $deleted_options);
        $this->assertContains('hw_moderation_db_v', $deleted_options);
        $this->assertContains($boot_flags['moderation_db_v'] ?? null, ['', '1.1.0']);
        $this->assertSame(['hw_review_store_install', 'hw_moderation_install'], $result['installers'] ?? null);
        $this->assertSame(['hw_story_reviews', 'hw_moderation_appeals'], $result['tables'] ?? null);
    }

    public function test_review_store_version_ddl_and_column_map(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReviewStore.php';

        $this->assertSame('1.2.0', (string) HW_REVIEW_STORE_VERSION);
        $cols = hw_review_store_columns();
        $this->assertSame('discovery_quarantined', $cols['hw_calling_score_quarantined'] ?? null);

        $src = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReviewStore.php'
        );
        $this->assertStringContainsString('discovery_quarantined TINYINT(1) NOT NULL DEFAULT 0', $src);
        $this->assertStringContainsString('KEY idx_story_quarantined (story_id, discovery_quarantined)', $src);
    }

    public function test_review_upsert_auto_computes_and_preserves_sticky_quarantine(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReviewStore.php';

        $allowed = false;
        $is_admin = false;
        $stored_row = null;

        Functions\when('is_user_logged_in')->justReturn(true);
        Functions\when('get_current_user_id')->justReturn(55);
        Functions\when('current_user_can')->alias(static function (string $cap) use (&$is_admin): bool {
            return $cap === 'manage_options' && $is_admin;
        });
        Functions\when('hw_discovery_ingest_allowed')->alias(static function () use (&$allowed): bool {
            return $allowed;
        });

        $wpdb = $this->makeFakeWpdb([
            'get_row' => static function (string $sql) use (&$stored_row) {
                return $stored_row;
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        // 1. Insert while quarantined -> persists discovery_quarantined = 1.
        $handle = hw_review_upsert(101, 'user_55', ['rating_overall' => 5.0]);
        $this->assertSame(HW_REVIEW_ID_BASE + 1, $handle);
        $this->assertCount(1, $wpdb->inserts);
        $this->assertSame(1, $wpdb->inserts[0]['data']['discovery_quarantined'] ?? null);

        // Simulate persisted row now in DB.
        $stored_row = [
            'id' => 1,
            'review_id' => $handle,
            'story_id' => 101,
            'reader_key' => 'user_55',
            'user_id' => 55,
            'interaction_post_id' => 0,
            'discovery_quarantined' => 1,
        ];

        // 2. Claim settles so ingest is now allowed; reader edits review -> stays quarantined (sticky).
        $allowed = true;
        $wpdb->updates = [];
        hw_review_upsert(101, 'user_55', ['rating_overall' => 4.5]);
        $this->assertSame(1, $wpdb->updates[0]['data']['discovery_quarantined'] ?? null);

        // 3. Non-admin explicitly passing discovery_quarantined = 0 cannot clear sticky quarantine.
        $wpdb->updates = [];
        hw_review_upsert(101, 'user_55', ['discovery_quarantined' => 0]);
        $this->assertSame(1, $wpdb->updates[0]['data']['discovery_quarantined'] ?? null);

        // 4. Admin explicitly clearing discovery_quarantined = 0 succeeds.
        $is_admin = true;
        $wpdb->updates = [];
        hw_review_upsert(101, 'user_55', ['discovery_quarantined' => 0]);
        $this->assertSame(0, $wpdb->updates[0]['data']['discovery_quarantined'] ?? null);
    }

    public function test_review_store_set_quarantined_and_ratings_quarantine_reads(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReviewStore.php';
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteRatings.php';

        $store_handle = HW_REVIEW_ID_BASE + 77;
        $row_state = [
            'id' => 77,
            'review_id' => $store_handle,
            'story_id' => 300,
            'user_id' => 9,
            'reader_key' => 'user_9',
            'discovery_quarantined' => '0',
        ];

        $wpdb = $this->makeFakeWpdb([
            'get_row' => static function () use (&$row_state) {
                return $row_state;
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $meta_store = [];
        Functions\when('get_post_meta')->alias(static function ($id, $key, $single = false) use (&$meta_store) {
            unset($single);
            return $meta_store[$id . ':' . $key] ?? '';
        });
        Functions\when('update_post_meta')->alias(static function ($id, $key, $val) use (&$meta_store) {
            $meta_store[$id . ':' . $key] = $val;
            return true;
        });
        Functions\when('get_post_field')->justReturn(1);

        $this->assertFalse(hw_review_store_set_quarantined(0, true));
        $this->assertFalse(hw_ratings_review_is_quarantined($store_handle, 0));

        // Mark quarantined via Ratings helper -> updates store column + story meta list.
        hw_ratings_mark_review_quarantined(300, $store_handle);
        $this->assertNotEmpty($wpdb->updates);
        $this->assertSame(['discovery_quarantined' => 1], $wpdb->updates[0]['data']);
        $this->assertSame(['review_id' => $store_handle], $wpdb->updates[0]['where']);
        $this->assertSame([$store_handle], $meta_store['300:hw_rating_quarantined_review_ids'] ?? null);

        // Reads both string '1' and integer 1 directly from store row (even with $story_id = 0).
        $row_state['discovery_quarantined'] = '1';
        hw_review_get($store_handle, true);
        $this->assertTrue(hw_ratings_review_is_quarantined($store_handle, 0));

        $row_state['discovery_quarantined'] = 1;
        hw_review_get($store_handle, true);
        $this->assertTrue(hw_ratings_review_is_quarantined($store_handle, 0));
    }

    public function test_commons_trust_d11_quality_only_formula_voter_gate_and_firewall(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/social/HearthWriteCommunityReputation.php';

        // D11: raw topics, replies, reactions contribute 0; only net_votes * 2 contributes.
        $this->assertSame(0, hw_community_score_from_parts(25, 100, 0, 500));
        $this->assertSame(24, hw_community_score_from_parts(25, 100, 12, 500));
        $this->assertSame(0, hw_community_score_from_parts(10, 10, -4, 10));
        $this->assertSame(5000, hw_community_score_from_parts(0, 0, 3000, 0));

        // Arena participation remains isolated (0).
        $this->assertSame(0, hw_community_trust_arena_participation_bonus(42));

        // Account age bonus caps at 36.
        $users = [
            10 => (object) ['ID' => 10, 'user_registered' => gmdate('Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS)],
            11 => (object) ['ID' => 11, 'user_registered' => gmdate('Y-m-d H:i:s', time() - 15 * DAY_IN_SECONDS)],
            12 => (object) ['ID' => 12, 'user_registered' => gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)],
            13 => (object) ['ID' => 13, 'user_registered' => gmdate('Y-m-d H:i:s', time() - 1000 * DAY_IN_SECONDS)],
        ];
        $verified = [
            10 => '1',
            11 => '0', // explicitly unverified
            12 => '1',
            13 => '1',
        ];
        Functions\when('get_userdata')->alias(static fn($id) => $users[(int) $id] ?? null);
        Functions\when('user_can')->justReturn(false);
        Functions\when('get_user_meta')->alias(static function ($uid, $key, $single = false) use ($verified) {
            unset($single);
            return $key === 'hw_email_verified' ? ($verified[(int) $uid] ?? '') : '';
        });

        // Voter eligibility gate:
        $this->assertFalse(hw_community_trust_voter_is_eligible(0, 99), 'Guests are ineligible');
        $this->assertFalse(hw_community_trust_voter_is_eligible(12, 12), 'Self-votes are ineligible');
        $this->assertFalse(hw_community_trust_voter_is_eligible(10, 99), 'Accounts < 7 days old are ineligible');
        $this->assertFalse(hw_community_trust_voter_is_eligible(11, 99), 'Unverified email accounts are ineligible');
        $this->assertTrue(hw_community_trust_voter_is_eligible(12, 99), 'Verified accounts >= 7 days old are eligible');
        $this->assertSame(36, hw_community_trust_account_age_bonus(13), 'Account age bonus must cap at 36');

        // Review & chapter comment net votes only count eligible voters.
        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_var' => static function (string $sql): string {
                if (str_contains($sql, 'hw_story_reviews')) {
                    return 'wp_hw_story_reviews';
                }
                if (str_contains($sql, 'hw_review_votes')) {
                    return 'wp_hw_review_votes';
                }
                if (str_contains($sql, 'hw_chapter_comments')) {
                    return 'wp_hw_chapter_comments';
                }
                if (str_contains($sql, 'hw_chapter_comment_votes')) {
                    return 'wp_hw_chapter_comment_votes';
                }
                return '';
            },
            'get_results' => static function (): array {
                return [
                    ['user_id' => 10, 'net_vote' => 5], // young account -> excluded
                    ['user_id' => 11, 'net_vote' => 4], // unverified -> excluded
                    ['user_id' => 12, 'net_vote' => 3], // eligible -> +3
                    ['user_id' => 13, 'net_vote' => 2], // eligible -> +2
                ];
            },
        ]);
        $this->assertSame(5, hw_community_trust_review_net_votes(99));
        $this->assertSame(5, hw_community_trust_chapter_comment_net_votes(99));

        // gam_firewall: Commons Trust must stay 100% isolated from XP, badges, and streaks.
        $rep_src = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/social/HearthWriteCommunityReputation.php'
        );
        foreach ([
            'hw_reader_xp',
            'hw_author_xp',
            'hw_reader_tier_slug',
            'hw_author_tier_slug',
            'hw_user_badges',
            'hw_streaks',
            'hw_gam_award(',
        ] as $forbidden) {
            $this->assertStringNotContainsString(
                $forbidden,
                $rep_src,
                'HearthWriteCommunityReputation.php must remain isolated from ' . $forbidden
            );
        }
    }
}
