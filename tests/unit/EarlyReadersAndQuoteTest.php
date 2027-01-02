<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

/**
 * Unit tests for Wave 4B:
 * - Founding Reader threshold (ch <= 10, <= 30d debut window, ch 11 + > 30d false)
 * - Write-once first_read_chapter_num stamp guard & SHOW COLUMNS installer guard
 * - 30-day author milestone thank-you cooldown, plain-text validation & notification dispatch
 * - Strict gam_firewall isolation & <= 450 LOC budget on HearthWriteEarlyReaders.php
 * - Zero raw hex, rgb/rgba, or literal pixel border-radius in new Wave 4B Clay CSS
 */
final class EarlyReadersAndQuoteTest extends HearthwriteUnitTestCase {

    protected function set_up(): void {
        parent::set_up();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('wp_unslash')->returnArg();
        Functions\when('sanitize_text_field')->alias(static fn($s): string => trim((string) $s));
        Functions\when('sanitize_key')->alias(static function ($key): string {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key) ?? '');
        });
        Functions\when('wp_strip_all_tags')->alias(static fn($s): string => strip_tags((string) $s));
        Functions\when('hw_table_name')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
        Functions\when('hw_tracking_table')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
        Functions\when('hw_table_exists')->justReturn(true);
        Functions\when('hw_now_mysql')->justReturn('2027-01-02 00:00:00');
        Functions\when('hw_schema_is_current')->justReturn(true);
    }

    protected function tear_down(): void {
        unset($GLOBALS['wpdb']);
        $_POST = [];
        parent::tear_down();
    }

    private function themePath(string $rel): string {
        return dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/' . ltrim($rel, '/');
    }

    /**
     * @param array<string,callable> $handlers
     */
    private function makeFakeWpdb(array $handlers = []): object {
        return new class($handlers) {
            public string $prefix = 'wp_';
            public string $posts = 'wp_posts';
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

            public function get_var(string $sql) {
                $this->queries[] = $sql;
                return isset($this->handlers['get_var']) ? ($this->handlers['get_var'])($sql) : null;
            }

            public function get_col(string $sql): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_col']) ? (array) ($this->handlers['get_col'])($sql) : [];
            }

            public function query(string $sql) {
                $this->queries[] = $sql;
                return isset($this->handlers['query']) ? ($this->handlers['query'])($sql) : 1;
            }
        };
    }

    public function test_founding_reader_thresholds_pure_and_db_backed(): void {
        require_once $this->themePath('PHP/story-reader/HearthWriteEarlyReaders.php');

        $debut = strtotime('2026-01-01 00:00:00 UTC');

        // Pure predicate checks:
        // 1. Chapter <= 10 qualifies regardless of debut timestamp.
        $this->assertTrue(hw_early_readers_evaluate_founding(1, $debut + (90 * DAY_IN_SECONDS), $debut));
        $this->assertTrue(hw_early_readers_evaluate_founding(10, $debut + (180 * DAY_IN_SECONDS), $debut));

        // 2. Debut window <= 30 days qualifies even if first chapter is > 10.
        $this->assertTrue(hw_early_readers_evaluate_founding(15, $debut + (10 * DAY_IN_SECONDS), $debut));
        $this->assertTrue(hw_early_readers_evaluate_founding(0, $debut + (30 * DAY_IN_SECONDS), $debut));

        // 3. Chapter 11 AND > 30 days after debut is strictly false.
        $this->assertFalse(hw_early_readers_evaluate_founding(11, $debut + (31 * DAY_IN_SECONDS), $debut));
        $this->assertFalse(hw_early_readers_evaluate_founding(0, $debut + (45 * DAY_IN_SECONDS), $debut));
        $this->assertFalse(hw_early_readers_evaluate_founding(0, 0, $debut));

        // DB-backed check via hw_reader_is_founding_reader():
        Functions\when('get_post')->alias(static function (int $id): object {
            return (object) [
                'ID' => $id,
                'post_type' => 'story',
                'post_author' => 99,
                'post_date_gmt' => '2026-01-01 00:00:00',
            ];
        });

        // Case A: chapter 10 -> true without needing debut match.
        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) {
                if (str_contains($sql, 'first_read_chapter_num')) {
                    return '10';
                }
                return '2026-09-01 00:00:00';
            },
        ]);
        $this->assertTrue(hw_reader_is_founding_reader(42, 7, 'user_7'));

        // Case B: chapter 11 + 15 days after debut -> true (debut window).
        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) {
                if (str_contains($sql, 'first_read_chapter_num')) {
                    return '11';
                }
                return '2026-01-16 00:00:00';
            },
        ]);
        $this->assertTrue(hw_reader_is_founding_reader(42, 8, 'user_8'));

        // Case C: chapter 11 + 31 days after debut -> false.
        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) {
                if (str_contains($sql, 'first_read_chapter_num')) {
                    return '11';
                }
                return '2026-02-01 00:00:01';
            },
        ]);
        $this->assertFalse(hw_reader_is_founding_reader(42, 9, 'user_9'));
    }

    public function test_write_once_stamp_guard_and_installer_show_columns_guard(): void {
        require_once $this->themePath('PHP/story-reader/HearthWriteEarlyReaders.php');

        // 1. Installer runs SHOW COLUMNS and adds column when absent.
        $options = [];
        Functions\when('get_option')->alias(static function ($k, $d = '') use (&$options) {
            return $options[$k] ?? $d;
        });
        Functions\when('update_option')->alias(static function ($k, $v) use (&$options): bool {
            $options[$k] = $v;
            return true;
        });

        $wpdbInstall = $this->makeFakeWpdb([
            'get_var' => static fn(string $sql) => str_contains($sql, 'SHOW COLUMNS') ? null : null,
            'query' => static fn(string $sql) => 1,
        ]);
        $GLOBALS['wpdb'] = $wpdbInstall;
        $this->assertTrue(hw_early_readers_install(true));
        $hasShow = false;
        $hasAlter = false;
        foreach ($wpdbInstall->queries as $q) {
            if (str_contains($q, 'SHOW COLUMNS FROM wp_hw_reader_interactions')) {
                $hasShow = true;
            }
            if (str_contains($q, 'ALTER TABLE wp_hw_reader_interactions ADD COLUMN first_read_chapter_num SMALLINT UNSIGNED NOT NULL DEFAULT 0')) {
                $hasAlter = true;
            }
        }
        $this->assertTrue($hasShow, 'Installer must check SHOW COLUMNS first');
        $this->assertTrue($hasAlter, 'Installer must ALTER TABLE when column is missing');

        // 2. Installer skips ALTER TABLE when column already exists.
        $wpdbExisting = $this->makeFakeWpdb([
            'get_var' => static fn(string $sql) => str_contains($sql, 'SHOW COLUMNS') ? 'first_read_chapter_num' : null,
        ]);
        $GLOBALS['wpdb'] = $wpdbExisting;
        $this->assertTrue(hw_early_readers_install(true));
        foreach ($wpdbExisting->queries as $q) {
            $this->assertStringNotContainsString('ALTER TABLE', $q);
        }

        // 3. Write-once stamp: first completion stamps chapter 4; subsequent completion (ch 22) is blocked.
        $storedChapter = 0;
        $writeCount = 0;
        $wpdbStamp = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) use (&$storedChapter) {
                if (str_contains($sql, 'MAX(first_read_chapter_num)')) {
                    return (string) $storedChapter;
                }
                return null;
            },
            'query' => static function (string $sql) use (&$storedChapter, &$writeCount) {
                if (str_starts_with($sql, 'UPDATE wp_hw_reader_interactions') && preg_match('/first_read_chapter_num = (\d+)/', $sql, $m)) {
                    $writeCount++;
                    if ($storedChapter === 0) {
                        $storedChapter = (int) $m[1];
                        return 1;
                    }
                    return 0;
                }
                return 0;
            },
        ]);
        $GLOBALS['wpdb'] = $wpdbStamp;

        $this->assertTrue(hw_early_readers_stamp_first_chapter(42, 'user_12', 4, 12));
        $this->assertSame(4, $storedChapter);
        $this->assertSame(1, $writeCount);

        // Second attempt must be rejected by write-once guard without issuing UPDATE/INSERT.
        $this->assertFalse(hw_early_readers_stamp_first_chapter(42, 'user_12', 22, 12));
        $this->assertSame(4, $storedChapter);
        $this->assertSame(1, $writeCount);
    }

    public function test_author_milestone_thank_you_validation_cooldown_and_dispatch(): void {
        require_once $this->themePath('PHP/story-reader/HearthWriteEarlyReaders.php');

        // 1. Plain-text message validation (10..320 chars, zero HTML).
        $tooShort = hw_early_readers_sanitize_thank_you_message('<b>Hi!</b>');
        $this->assertFalse($tooShort['ok']);

        $tooLong = hw_early_readers_sanitize_thank_you_message(str_repeat('a', 321));
        $this->assertFalse($tooLong['ok']);

        $valid = hw_early_readers_sanitize_thank_you_message("  <b>Thank you</b> for reading from day one! \n");
        $this->assertTrue($valid['ok']);
        $this->assertSame('Thank you for reading from day one!', $valid['message']);
        $this->assertStringNotContainsString('<', $valid['message']);

        // 2. 30-day cooldown check.
        $meta = [];
        Functions\when('get_post_meta')->alias(static function ($id, $key, $single = true) use (&$meta) {
            return $meta[$id][$key] ?? '';
        });
        Functions\when('update_post_meta')->alias(static function ($id, $key, $val) use (&$meta): bool {
            $meta[$id][$key] = $val;
            return true;
        });

        $now = strtotime('2027-01-02 12:00:00 UTC');
        $cdFresh = hw_early_readers_thank_you_cooldown(101, $now);
        $this->assertTrue($cdFresh['allowed']);

        $meta[101]['hw_milestone_thanks_last_gmt'] = gmdate('Y-m-d H:i:s', $now - (10 * DAY_IN_SECONDS));
        $cdBlocked = hw_early_readers_thank_you_cooldown(101, $now);
        $this->assertFalse($cdBlocked['allowed']);
        $this->assertSame(20, $cdBlocked['days_remaining']);

        $meta[101]['hw_milestone_thanks_last_gmt'] = gmdate('Y-m-d H:i:s', $now - (31 * DAY_IN_SECONDS));
        $cdExpired = hw_early_readers_thank_you_cooldown(101, $now);
        $this->assertTrue($cdExpired['allowed']);

        // 3. End-to-end AJAX dispatch + 429 on immediate second call.
        $meta[101] = [];
        $sentNotifs = [];
        $responses = [];

        $currentUserId = 5;
        Functions\when('check_ajax_referer')->justReturn(1);
        Functions\when('get_current_user_id')->alias(static function () use (&$currentUserId): int {
            return $currentUserId;
        });
        Functions\when('get_post')->alias(static fn(int $id): object => (object) [
            'ID' => $id,
            'post_type' => 'story',
            'post_author' => 5,
            'post_date_gmt' => '2026-12-20 00:00:00',
        ]);
        Functions\when('get_the_title')->justReturn('Ember Chronicle');
        Functions\when('get_permalink')->justReturn('https://example.test/story/ember-chronicle/');
        Functions\when('get_the_author_meta')->justReturn('Tre Author');
        Functions\when('hw_user_block_either_way')->alias(static fn(int $a, int $b): bool => $b === 14);
        Functions\when('hw_notifications_insert')->alias(
            static function (string $rk, string $type, int $sid, int $cid, array $payload) use (&$sentNotifs): int {
                $sentNotifs[] = ['rk' => $rk, 'type' => $type, 'story_id' => $sid, 'payload' => $payload];
                return count($sentNotifs);
            }
        );
        Functions\when('wp_send_json_success')->alias(static function ($data = null) use (&$responses): void {
            $responses[] = ['ok' => true, 'status' => 200, 'data' => $data];
        });
        Functions\when('wp_send_json_error')->alias(static function ($data = null, $status = 400) use (&$responses): void {
            $responses[] = ['ok' => false, 'status' => (int) $status, 'data' => $data];
        });

        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_col' => static function (string $sql): array {
                if (str_contains($sql, 'first_read_chapter_num')) {
                    // Includes author (5), blocked user (14), and two valid founding readers (11, 12).
                    return ['5', '11', '12', '14'];
                }
                if (str_contains($sql, 'hw_tracking_marks')) {
                    return ['user_12', 'user_13'];
                }
                return [];
            },
        ]);

        $_POST = [
            'nonce' => 'valid',
            'story_id' => '101',
            'message' => 'Thank you all for walking with this story from the very first chapters!',
        ];

        hw_ajax_author_milestone_thank_you();

        $this->assertCount(1, $responses);
        $this->assertTrue($responses[0]['ok']);
        $this->assertSame(3, $responses[0]['data']['sent_count'], 'Author (5) and blocked user (14) must be excluded; 11, 12, 13 notified');
        $this->assertNotEmpty($responses[0]['data']['next_allowed_gmt']);
        $this->assertSame('author_milestone_thanks', $sentNotifs[0]['type']);
        $this->assertNotEmpty($meta[101]['hw_milestone_thanks_last_gmt']);

        // Immediate retry must fail with 429 and days_remaining = 30.
        hw_ajax_author_milestone_thank_you();
        $this->assertCount(2, $responses);
        $this->assertFalse($responses[1]['ok']);
        $this->assertSame(429, $responses[1]['status']);
        $this->assertSame(30, $responses[1]['data']['days_remaining']);

        // Non-owner / non-collaborator must be denied with 403.
        $currentUserId = 777;
        Functions\when('hw_story_user_can_edit_drafts')->justReturn(false);
        hw_ajax_author_milestone_thank_you();
        $this->assertCount(3, $responses);
        $this->assertFalse($responses[2]['ok']);
        $this->assertSame(403, $responses[2]['status']);
    }

    public function test_discussion_fan_profile_exposes_founding_reader_flag(): void {
        require_once $this->themePath('PHP/story-reader/HearthWriteEarlyReaders.php');
        require_once $this->themePath('PHP/story-reader/HearthWriteChapterDiscussion.php');

        Functions\when('hw_home_get_story_chapter_count')->justReturn(20);
        Functions\when('get_post')->alias(static fn(int $id): object => (object) [
            'ID' => $id,
            'post_type' => 'story',
            'post_author' => 99,
            'post_date_gmt' => '2026-01-01 00:00:00',
        ]);

        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) {
                if (str_contains($sql, 'first_read_chapter_num')) {
                    return '3';
                }
                if (str_contains($sql, 'hw_tracking_marks')) {
                    return '5';
                }
                if (str_contains($sql, 'interaction_value')) {
                    return 'reading';
                }
                return '1';
            },
        ]);

        $fan = hw_chapter_discussion_reader_fan_profile(42, 12, 'user_12');
        $this->assertArrayHasKey('founding_reader', $fan);
        $this->assertTrue($fan['founding_reader']);
    }

    public function test_gam_firewall_isolation_loc_cap_and_zero_raw_hex_in_wave4b_css(): void {
        $phpPath = $this->themePath('PHP/story-reader/HearthWriteEarlyReaders.php');
        $this->assertFileIsReadable($phpPath);
        $phpSrc = (string) file_get_contents($phpPath);
        $lines = substr_count($phpSrc, "\n") + 1;
        $this->assertLessThanOrEqual(450, $lines, "HearthWriteEarlyReaders.php must stay <= 450 LOC (got {$lines})");

        $forbidden = [
            'hw_reader_xp',
            'hw_author_xp',
            'hw_reader_tier_slug',
            'hw_author_tier_slug',
            'hw_user_badges',
            'hw_streaks',
            'hw_gam_award(',
        ];
        foreach ($forbidden as $token) {
            $this->assertStringNotContainsString(
                $token,
                $phpSrc,
                "gam_firewall violation: HearthWriteEarlyReaders.php must not reference {$token}"
            );
        }

        // Verify Wave 4B CSS block has ZERO raw hex, ZERO rgb()/rgba(), ZERO literal pixel border-radius.
        $cssPath = $this->themePath('CSS/HearthWriteReaderClay.css');
        $cssSrc = (string) file_get_contents($cssPath);
        $marker = '/* ---------- Wave 4B:';
        $pos = strpos($cssSrc, $marker);
        $this->assertNotFalse($pos, 'Wave 4B CSS section must exist in HearthWriteReaderClay.css');
        $wave4bCss = substr($cssSrc, (int) $pos);

        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $wave4bCss, 'Wave 4B CSS must contain zero raw hex');
        $this->assertDoesNotMatchRegularExpression('/\brgba?\s*\(/i', $wave4bCss, 'Wave 4B CSS must contain zero rgb()/rgba()');
        $this->assertDoesNotMatchRegularExpression('/border-radius\s*:\s*\d+(?:px|rem|em|%)/i', $wave4bCss, 'Wave 4B CSS must use token variables for border-radius');
        $this->assertStringContainsString('.hw-founding-chip', $wave4bCss);
        $this->assertStringContainsString('.hw-quote-pill', $wave4bCss);
        $this->assertStringContainsString('.hw-quote-modal', $wave4bCss);

        // Verify QuoteCard JS exists and contains required interactive surfaces.
        $jsPath = $this->themePath('JS/HearthWriteQuoteCard.js');
        $this->assertFileIsReadable($jsPath);
        $jsSrc = (string) file_get_contents($jsPath);
        $this->assertStringContainsString('hw-quote-pill', $jsSrc);
        $this->assertStringContainsString('hw-quote-modal', $jsSrc);
        $this->assertStringContainsString('Quote in comment', $jsSrc);
        $this->assertStringContainsString('Share quote card', $jsSrc);
        $this->assertStringContainsString('Spoiler veil', $jsSrc);
        $this->assertStringContainsString('Download PNG', $jsSrc);
        $this->assertStringContainsString('Copy image', $jsSrc);
    }
}
