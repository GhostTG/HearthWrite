<?php

use Brain\Monkey\Functions;

/**
 * Pure-unit tests for Wave 3B:
 * - Spoiler-safe Reader Codex (allowlist stripping, chapter gating, server-side progress clamp)
 * - Returning-reader >14-day recap threshold & rendering
 * - Personalized catch-up WPM clamping (120..450, fallback 225)
 * - Weekly Prompt -> Story promotion ownership, idempotency, and once-only voter notifications
 */
final class ReaderCodexAndPromoteTest extends HearthwriteUnitTestCase {

    private static bool $modules_loaded = false;

    protected function set_up() {
        parent::set_up();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!defined('OBJECT')) {
            define('OBJECT', 'OBJECT');
        }
        if (!class_exists('WP_Error')) {
            eval('class WP_Error {
                private string $code;
                private string $message;
                public function __construct($code = "", $message = "") {
                    $this->code = (string) $code;
                    $this->message = (string) $message;
                }
                public function get_error_code(): string { return $this->code; }
                public function get_error_message(): string { return $this->message; }
            }');
        }

        if (!self::$modules_loaded) {
            // Stub add_action/add_filter before requiring HearthWriteLibraryStats.php which hooks at include time.
            Functions\when('add_action')->justReturn(true);
            Functions\when('add_filter')->justReturn(true);

            $root = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
            require_once $root . '/story-reader/HearthWriteReaderCodex.php';
            require_once $root . '/story-reader/HearthWriteLibraryStats.php';
            require_once $root . '/content/HearthWriteArenaPromote.php';
            self::$modules_loaded = true;
        }

        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('sanitize_text_field')->alias(static fn($s): string => trim((string) $s));
        Functions\when('sanitize_textarea_field')->alias(static fn($s): string => trim((string) $s));
        Functions\when('sanitize_key')->alias(static fn($s): string => strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $s)));
        Functions\when('wp_strip_all_tags')->alias(static fn($s): string => trim(strip_tags((string) $s)));
        Functions\when('wp_kses_post')->alias(static fn($s): string => (string) $s);
        Functions\when('wpautop')->alias(static fn($s): string => '<p>' . (string) $s . '</p>');
        Functions\when('esc_html')->alias(static fn($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'));
        Functions\when('esc_html__')->alias(static fn($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'));
        Functions\when('esc_attr')->alias(static fn($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'));
        Functions\when('esc_attr__')->alias(static fn($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'));
        Functions\when('esc_url')->alias(static fn($s): string => (string) $s);
        Functions\when('__')->alias(static fn($s): string => (string) $s);
        Functions\when('is_wp_error')->alias(static fn($v): bool => $v instanceof WP_Error);
        Functions\when('home_url')->alias(static fn(string $path = ''): string => 'https://hearthwrite.test' . $path);
        Functions\when('add_query_arg')->alias(static function ($args, $url) {
            return $url . '?' . http_build_query($args);
        });
    }

    protected function tear_down() {
        $GLOBALS['wpdb'] = null;
        parent::tear_down();
    }

    /**
     * Build a minimal mock $wpdb object supporting prepare(), get_results(), get_col(), get_var(), get_row(), update().
     *
     * @param array<string,mixed> $responses
     */
    private function makeWpdb(array $responses = []): object {
        return new class($responses) {
            public string $prefix = 'wp_';
            public string $posts = 'wp_posts';
            public string $postmeta = 'wp_postmeta';
            /** @var array<string,mixed> */
            private array $responses;
            /** @var list<string> */
            public array $queries = [];

            /** @param array<string,mixed> $responses */
            public function __construct(array $responses) {
                $this->responses = $responses;
            }

            public function prepare(string $query, ...$args): string {
                $flat = (count($args) === 1 && is_array($args[0])) ? $args[0] : $args;
                $i = 0;
                $rendered = (string) preg_replace_callback('/%[isdf]/', static function (array $m) use ($flat, &$i): string {
                    $val = $flat[$i++] ?? '';
                    return $m[0] === '%s' ? "'" . (string) $val . "'" : (string) $val;
                }, $query);
                $this->queries[] = $rendered;
                return $rendered;
            }

            public function esc_like(string $text): string {
                return $text;
            }

            public function get_var(string $sql) {
                if (isset($this->responses['get_var']) && is_callable($this->responses['get_var'])) {
                    return ($this->responses['get_var'])($sql);
                }
                return $this->responses['get_var'] ?? null;
            }

            public function get_col(string $sql): array {
                if (isset($this->responses['get_col']) && is_callable($this->responses['get_col'])) {
                    return (array) ($this->responses['get_col'])($sql);
                }
                return (array) ($this->responses['get_col'] ?? []);
            }

            public function get_results(string $sql, $output = OBJECT): array {
                if (isset($this->responses['get_results']) && is_callable($this->responses['get_results'])) {
                    return (array) ($this->responses['get_results'])($sql);
                }
                return (array) ($this->responses['get_results'] ?? []);
            }

            public function get_row(string $sql, $output = OBJECT) {
                if (isset($this->responses['get_row']) && is_callable($this->responses['get_row'])) {
                    return ($this->responses['get_row'])($sql);
                }
                return $this->responses['get_row'] ?? null;
            }

            public function update(string $table, array $data, array $where, $format = null, $where_format = null): int {
                return 1;
            }
        };
    }

    public function test_codex_strips_private_notes_invisible_entities_and_future_spoilers(): void {
        $rows = [
            // Hidden entity (reader_visible false) -> must NEVER appear.
            [
                'id' => 10,
                'story_id' => 7,
                'entity_type' => 'character',
                'name' => 'Secret Betrayer',
                'summary' => 'Hidden villain',
                'body' => 'AUTHOR SECRET: kills the king in Ch 40.',
                'attrs' => json_encode([
                    'reader_visible' => false,
                    'unlock_chapter_num' => 0,
                    'author_notes' => 'Top secret plot twist',
                ]),
            ],
            // Public intro entity (unlock 0) with mixed facts, appearances, and private notes.
            [
                'id' => 11,
                'story_id' => 7,
                'entity_type' => 'character',
                'name' => 'Lyra Vale',
                'summary' => 'Apprentice cartographer.',
                'body' => 'PRIVATE BODY: secretly royal heir in Ch 25.',
                'attrs' => json_encode([
                    'reader_visible' => true,
                    'unlock_chapter_num' => 0,
                    'role' => 'Protagonist',
                    'author_notes' => 'PRIVATE NOTE: dies in Book 2',
                    'private_notes' => 'Do not show readers',
                    'secrets' => 'Hidden bloodline',
                    'facts' => [
                        ['label' => 'Home', 'text' => 'Port Ashen', 'unlock_chapter_num' => 0],
                        ['label' => 'Mentor', 'text' => 'Trained by Master Orin', 'unlock_chapter_num' => 3],
                        ['label' => 'Twist', 'text' => 'Actually the Empress', 'unlock_chapter_num' => 12],
                        ['label' => 'Internal', 'text' => 'Author reminder', 'unlock_chapter_num' => 0, 'private' => true],
                    ],
                    'appearances' => [
                        ['chapter_num' => 1, 'label' => 'Opening'],
                        ['chapter_num' => 3, 'label' => 'Guild Hall'],
                        ['chapter_num' => 9, 'label' => 'Future Battle'],
                    ],
                ]),
            ],
            // Future entity unlocked only at Ch 8 -> hidden at Ch 3.
            [
                'id' => 12,
                'story_id' => 7,
                'entity_type' => 'location',
                'name' => 'Sunken Spire',
                'summary' => 'Discovered late in Arc 2.',
                'attrs' => json_encode([
                    'reader_visible' => '1',
                    'unlock_chapter_num' => 8,
                ]),
            ],
        ];

        $GLOBALS['wpdb'] = $this->makeWpdb([
            'get_var' => static fn(string $sql) => str_contains($sql, 'SHOW TABLES') ? 'wp_hw_story_manager_entities' : null,
            'get_results' => $rows,
        ]);

        // Reader at Chapter 3: should see Lyra Vale with Ch 0 and Ch 3 facts only, NEVER Ch 12/Ch 9/Ch 8 or private notes.
        $entries = hw_reader_codex_entries_for_reader(7, 3);
        $this->assertCount(1, $entries);
        $lyra = $entries[0];
        $this->assertSame('Lyra Vale', $lyra['name']);
        $this->assertCount(2, $lyra['facts']);
        $this->assertSame(['Port Ashen', 'Trained by Master Orin'], array_column($lyra['facts'], 'text'));
        $this->assertCount(2, $lyra['appearances']);
        $this->assertSame([1, 3], array_column($lyra['appearances'], 'chapter_num'));

        $serialized = (string) json_encode($entries);
        $this->assertStringNotContainsString('Secret Betrayer', $serialized);
        $this->assertStringNotContainsString('Sunken Spire', $serialized);
        $this->assertStringNotContainsString('Actually the Empress', $serialized);
        $this->assertStringNotContainsString('Future Battle', $serialized);
        $this->assertStringNotContainsString('PRIVATE BODY', $serialized);
        $this->assertStringNotContainsString('PRIVATE NOTE', $serialized);
        $this->assertStringNotContainsString('Do not show readers', $serialized);
        $this->assertStringNotContainsString('Hidden bloodline', $serialized);
        $this->assertStringNotContainsString('Author reminder', $serialized);

        // Guest at Chapter 0: sees public intro entity with unlock_chapter_num == 0 facts only.
        $guest_entries = hw_reader_codex_entries_for_reader(7, 0);
        $this->assertCount(1, $guest_entries);
        $this->assertCount(1, $guest_entries[0]['facts']);
        $this->assertSame('Port Ashen', $guest_entries[0]['facts'][0]['text']);
        $this->assertSame([], $guest_entries[0]['appearances']);
    }

    public function test_codex_server_max_chapter_clamps_unverified_client_requests(): void {
        Functions\when('hw_table_exists')->justReturn(true);
        Functions\when('hw_story_get_chapter_meta_rows')->justReturn([
            ['ID' => 101],
            ['ID' => 102],
            ['ID' => 103],
            ['ID' => 104],
            ['ID' => 105],
        ]);
        Functions\when('is_user_logged_in')->justReturn(false);

        // Server progress has reader opening Ch 2 (ID 102) in hw_tracking_state.
        $GLOBALS['wpdb'] = $this->makeWpdb([
            'get_col' => static fn(string $sql): array => str_contains($sql, 'hw_tracking_state') ? [102] : [],
        ]);

        // Unverified client asks for Ch 99 -> clamped strictly to server max 2.
        $this->assertSame(2, hw_reader_codex_reader_max_chapter(7, 'user_55', 99));
        // Voluntary downward clamp (Ch 1 <= 2) is respected.
        $this->assertSame(1, hw_reader_codex_reader_max_chapter(7, 'user_55', 1));
        // Guest with empty reader_key -> strictly 0 even if client sends 50.
        $this->assertSame(0, hw_reader_codex_reader_max_chapter(7, '', 50));
    }

    public function test_returning_reader_recap_strictly_requires_over_14_days_gap(): void {
        $now = strtotime('2027-02-01 12:00:00');

        // Brand-new Ch 1 reader (no prior timestamp) -> never shown.
        $this->assertFalse(hw_reader_is_returning_after_gap(null, $now));
        $this->assertFalse(hw_reader_is_returning_after_gap('', $now));

        // Active reader (1 day ago) & boundary (exactly 14 days ago) -> NOT shown.
        $this->assertFalse(hw_reader_is_returning_after_gap('2027-01-31 12:00:00', $now));
        $this->assertFalse(hw_reader_is_returning_after_gap('2027-01-18 12:00:00', $now));

        // Strictly > 14 days (14 days + 1 second, and 30 days) -> SHOWN.
        $this->assertTrue(hw_reader_is_returning_after_gap('2027-01-18 11:59:59', $now));
        $this->assertTrue(hw_reader_is_returning_after_gap('2027-01-02 12:00:00', $now));

        // End-to-end HTML check: active reader gets '', returning reader gets dismissible <aside class="hw-rd-recap">.
        Functions\when('hw_table_exists')->justReturn(true);
        Functions\when('current_time')->justReturn($now);
        Functions\when('get_post_meta')->justReturn(0);

        $GLOBALS['wpdb'] = $this->makeWpdb([
            'get_var' => '2027-01-30 10:00:00',
            'get_results' => [
                ['scope_type' => 'chapter', 'scope_id' => 205, 'recap_text' => 'Previously in the harbor…'],
            ],
        ]);
        $this->assertSame('', hw_reader_returning_recap_html(7, 205, 'user_9'));

        $GLOBALS['wpdb'] = $this->makeWpdb([
            'get_var' => '2027-01-01 10:00:00',
            'get_results' => [
                ['scope_type' => 'volume', 'scope_id' => 12, 'recap_text' => 'Volume recap'],
                ['scope_type' => 'chapter', 'scope_id' => 205, 'recap_text' => 'Previously in the harbor…'],
            ],
        ]);
        $html = hw_reader_returning_recap_html(7, 205, 'user_9');
        $this->assertStringContainsString('<aside class="hw-rd-recap"', $html);
        $this->assertStringContainsString('Previously in the harbor…', $html);
        $this->assertStringContainsString('data-hw-rd-recap-dismiss', $html);
    }

    public function test_personalized_wpm_clamping_and_225_fallback(): void {
        // Fewer than 3 qualified samples (1 sample too short < 20s) -> fallback 225.
        $fallback = hw_reader_personal_wpm_from_samples([
            ['word_count' => 1000, 'active_seconds' => 200],
            ['word_count' => 1000, 'active_seconds' => 10], // ignored (< 20s)
            ['word_count' => 1200, 'active_seconds' => 240],
        ]);
        $this->assertSame(225, $fallback['wpm']);
        $this->assertFalse($fallback['personalized']);

        // Ultra-slow samples (~60 wpm) -> clamped to 120.
        $slow = hw_reader_personal_wpm_from_samples([
            ['word_count' => 600, 'active_seconds' => 600],
            ['word_count' => 500, 'active_seconds' => 600],
            ['word_count' => 700, 'active_seconds' => 600],
        ]);
        $this->assertSame(120, $slow['wpm']);
        $this->assertTrue($slow['personalized']);

        // Ultra-fast samples (~900 wpm) -> clamped to 450.
        $fast = hw_reader_personal_wpm_from_samples([
            ['word_count' => 3000, 'active_seconds' => 200],
            ['word_count' => 3600, 'active_seconds' => 240],
            ['word_count' => 2700, 'active_seconds' => 180],
        ]);
        $this->assertSame(450, $fast['wpm']);
        $this->assertTrue($fast['personalized']);

        // Normal median (~300 wpm) via DB query + catch-up minutes calculation.
        Functions\when('hw_table_exists')->justReturn(true);
        $GLOBALS['wpdb'] = $this->makeWpdb([
            'get_results' => [
                ['chapter_id' => 1, 'active_seconds' => 200, 'word_count' => 1000], // 300 wpm
                ['chapter_id' => 2, 'active_seconds' => 180, 'word_count' => 900],  // 300 wpm
                ['chapter_id' => 3, 'active_seconds' => 240, 'word_count' => 1200], // 300 wpm
            ],
        ]);
        $this->assertSame(300, hw_reader_personal_wpm('user_42'));
        $catchup = hw_reader_personalized_catchup_minutes(7, 'user_42', 7500);
        $this->assertSame(300, $catchup['wpm']);
        $this->assertSame(25, $catchup['minutes']);
        $this->assertTrue($catchup['personalized']);
        $this->assertSame('25 min', $catchup['label']);
    }

    public function test_arena_promote_enforces_ownership_idempotency_and_once_only_voter_notify(): void {
        $entries = [
            501 => ['id' => 501, 'prompt_id' => 88, 'user_id' => 17, 'status' => 'published', 'title' => 'Ash & Lantern', 'content' => 'The lantern flared.', 'word_count' => 3, 'linked_story_id' => 0],
            502 => ['id' => 502, 'prompt_id' => 88, 'user_id' => 17, 'status' => 'draft', 'title' => 'Unfinished', 'content' => 'Draft text', 'word_count' => 2, 'linked_story_id' => 0],
        ];
        $post_meta = [];
        $inserted_posts = [];
        $next_post_id = 900;

        Functions\when('hw_arena_get_submission')->alias(static function (int $id) use (&$entries) {
            return $entries[$id] ?? null;
        });
        Functions\when('get_post_meta')->alias(static function ($pid, $key, $single = false) use (&$post_meta) {
            return $post_meta[(int) $pid][(string) $key] ?? '';
        });
        Functions\when('update_post_meta')->alias(static function ($pid, $key, $val) use (&$post_meta): bool {
            $post_meta[(int) $pid][(string) $key] = $val;
            return true;
        });
        Functions\when('get_post_type')->alias(static function ($pid) use (&$inserted_posts) {
            return $inserted_posts[(int) $pid]['post_type'] ?? '';
        });
        Functions\when('get_post_status')->alias(static function ($pid) use (&$inserted_posts) {
            return $inserted_posts[(int) $pid]['post_status'] ?? '';
        });
        Functions\when('wp_insert_post')->alias(static function (array $args) use (&$inserted_posts, &$next_post_id): int {
            $id = ++$next_post_id;
            $inserted_posts[$id] = $args;
            return $id;
        });
        Functions\when('current_time')->justReturn('2027-02-01 12:00:00');
        $GLOBALS['wpdb'] = $this->makeWpdb(['get_var' => null]);

        // 1. Wrong user cannot promote someone else's entry.
        $wrong_user = hw_arena_promote_entry_to_story(501, 999);
        $this->assertInstanceOf(WP_Error::class, $wrong_user);
        $this->assertSame('forbidden', $wrong_user->get_error_code());
        $this->assertCount(0, $inserted_posts);

        // 2. Owner cannot promote an unpublished draft entry.
        $draft_err = hw_arena_promote_entry_to_story(502, 17);
        $this->assertInstanceOf(WP_Error::class, $draft_err);
        $this->assertSame('forbidden', $draft_err->get_error_code());
        $this->assertCount(0, $inserted_posts);

        // 3. Owner promotes published entry -> creates draft story + draft Chapter 1 and stamps meta.
        $first = hw_arena_promote_entry_to_story(501, 17);
        $this->assertIsArray($first);
        $this->assertFalse($first['already_promoted']);
        $this->assertSame(901, $first['story_id']);
        $this->assertSame(902, $first['chapter_id']);
        $this->assertSame('https://hearthwrite.test/studio/?hw_dashboard=manage&story_id=901', $first['edit_url']);
        $this->assertSame(501, $post_meta[901]['hw_origin_prompt_entry_id']);
        $this->assertSame(88, $post_meta[901]['hw_origin_prompt_id']);
        $this->assertCount(2, $inserted_posts);

        // 4. Re-promoting the same entry is idempotent (zero new posts created).
        $second = hw_arena_promote_entry_to_story(501, 17);
        $this->assertIsArray($second);
        $this->assertTrue($second['already_promoted']);
        $this->assertSame(901, $second['story_id']);
        $this->assertCount(2, $inserted_posts);

        // 5. Draft -> publish of Chapter 1 notifies prompt voters once only.
        $notified_keys = [];
        Functions\when('get_post_field')->justReturn(17);
        Functions\when('get_the_title')->justReturn('Ash & Lantern');
        Functions\when('get_permalink')->justReturn('https://hearthwrite.test/story/ash-and-lantern/');
        Functions\when('hw_notifications_insert')->alias(static function (string $rk) use (&$notified_keys): int {
            $notified_keys[] = $rk;
            return count($notified_keys);
        });
        $GLOBALS['wpdb'] = $this->makeWpdb(['get_col' => [21, 22, 17]]); // 17 is story author -> excluded.

        $chapter_post = (object) ['ID' => 902, 'post_type' => 'chapter'];
        $sent_first = hw_arena_promote_on_chapter_publish('publish', 'draft', $chapter_post);
        $this->assertSame(2, $sent_first);
        $this->assertSame(['user_21', 'user_22'], $notified_keys);
        $this->assertSame('1', $post_meta[901]['hw_origin_prompt_notified']);

        // Second transition is blocked by hw_origin_prompt_notified once-only guard.
        $sent_second = hw_arena_promote_on_chapter_publish('publish', 'draft', $chapter_post);
        $this->assertSame(0, $sent_second);
        $this->assertCount(2, $notified_keys);
    }
}
