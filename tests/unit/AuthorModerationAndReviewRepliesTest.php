<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

/**
 * Pure unit tests for Phase 3:
 * - Schema migration 0022 + HW_SCHEMA_VERSION 22 + hw_story_comment_mutes registration
 * - Author chapter-comment moderation (hide/restore, pin max-1, story-scoped mute, audit log)
 * - Studio Community recent chapter comments inbox & muted commenters queries
 * - Author review reply (ownership, UGC-ban, 1,500 char cap, wp_kses_post, in-app notify, delete)
 * - Author review bomb-dispute enqueue with diagnostic meta_json (progress_ratio, reviewer_trust_score, account_age_days)
 * - Story Page Reviews tab renders Author response cleanly
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class AuthorModerationAndReviewRepliesTest extends HearthwriteUnitTestCase {

    protected function setUp(): void {
        parent::setUp();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('sanitize_text_field')->returnArg();
        Functions\when('wp_strip_all_tags')->alias(static fn($s): string => strip_tags((string) $s));
        Functions\when('wp_kses_post')->alias(static fn($s): string => strip_tags((string) $s, '<p><br><strong><em><a>'));
        Functions\when('wpautop')->alias(static fn($s): string => '<p>' . trim((string) $s) . '</p>');
        Functions\when('wp_unslash')->returnArg();
        Functions\when('sanitize_key')->alias(static function ($key): string {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key) ?? '');
        });
        Functions\when('sanitize_html_class')->alias(static function ($cls): string {
            return preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $cls) ?? '';
        });
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('wp_json_encode')->alias(static fn($v): string => (string) json_encode($v));
        Functions\when('wp_html_excerpt')->alias(static fn($s, $len, $more = ''): string => mb_substr((string) $s, 0, (int) $len) . $more);
        Functions\when('current_time')->justReturn('2026-12-29 12:00:00');
        Functions\when('hw_now_mysql')->justReturn('2026-12-29 12:00:00');
        Functions\when('hw_table_name')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
        Functions\when('hw_table_exists')->justReturn(true);
        Functions\when('number_format_i18n')->alias(static fn($n): string => number_format((float) $n));
        Functions\when('get_option')->alias(static fn($k, $d = false) => $k === 'date_format' ? 'M j, Y' : $d);
        Functions\when('date_i18n')->alias(static fn($fmt, $ts) => date((string) $fmt, (int) $ts));
        Functions\when('get_the_title')->alias(static fn($id): string => 'Title #' . (int) $id);
        Functions\when('get_permalink')->alias(static fn($id): string => 'https://example.test/post/' . (int) $id);
        Functions\when('get_the_author_meta')->alias(static fn($f, $uid): string => 'User #' . (int) $uid);
        Functions\when('get_avatar_url')->justReturn('');
    }

    protected function tearDown(): void {
        unset($GLOBALS['wpdb']);
        parent::tearDown();
    }

    /**
     * Minimal fake $wpdb capturing SQL queries, inserts, updates, deletes.
     *
     * @param array<string,callable> $handlers
     */
    private function makeFakeWpdb(array $handlers = []): object {
        return new class($handlers) {
            public string $prefix = 'wp_';
            /** @var list<string> */
            public array $queries = [];
            /** @var list<array{table:string,data:array<string,mixed>}> */
            public array $inserts = [];
            /** @var list<array{table:string,data:array<string,mixed>,where:array<string,mixed>}> */
            public array $updates = [];
            /** @var list<array{table:string,where:array<string,mixed>}> */
            public array $deletes = [];
            public int $insert_id = 0;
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

            public function get_row(string $sql, $output = null) {
                $this->queries[] = $sql;
                return isset($this->handlers['get_row']) ? ($this->handlers['get_row'])($sql) : null;
            }

            public function get_results(string $sql, $output = null): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_results']) ? (array) ($this->handlers['get_results'])($sql) : [];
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

            public function delete(string $table, array $where, $where_format = null) {
                $this->deletes[] = ['table' => $table, 'where' => $where];
                return 1;
            }
        };
    }

    public function test_schema_version_is_22_and_migration_0022_is_valid(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/core/HearthWriteSchema.php';

        $this->assertSame(22, (int) HW_SCHEMA_VERSION);
        $known = hw_schema_known_tables();
        $this->assertArrayHasKey('hw_story_comment_mutes', $known);
        $this->assertTrue($known['hw_story_comment_mutes']);

        $migration_path = dirname(__DIR__, 2) . '/infra/migrations/0022-author-comment-moderation-and-review-replies.php';
        $this->assertFileExists($migration_path);
        $spec = require $migration_path;
        $this->assertIsArray($spec);
        $this->assertIsString($spec['label'] ?? null);
        $this->assertIsCallable($spec['up'] ?? null);
    }

    public function test_chapter_comment_hide_restore_and_audit_logging(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteChapterDiscussionHandlers.php';

        $story_post = (object) ['ID' => 42, 'post_type' => 'story', 'post_author' => 7];
        Functions\when('get_post')->alias(static fn($id) => (int) $id === 42 ? $story_post : null);
        Functions\when('user_can')->justReturn(false);

        $audit_calls = [];
        Functions\when('hw_moderation_audit_log')->alias(static function ($qid, $actor, $action, $meta) use (&$audit_calls): int {
            $audit_calls[] = ['actor' => $actor, 'action' => $action, 'meta' => $meta];
            return 1;
        });

        $wpdb = $this->makeFakeWpdb([
            'get_row' => static fn(): array => [
                'id' => 101,
                'chapter_id' => 500,
                'story_id' => 42,
                'user_id' => 99,
                'status' => 'approved',
                'is_pinned' => 1,
            ],
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        // Non-owner is blocked
        $denied = hw_chapter_discussion_author_moderate_comment(101, 88);
        $this->assertFalse($denied['ok']);
        $this->assertSame(403, $denied['status']);

        // Owner toggles approved -> author_hidden (also clears pin)
        $res = hw_chapter_discussion_author_moderate_comment(101, 7);
        $this->assertTrue($res['ok']);
        $this->assertSame('author_hidden', $res['status']);
        $this->assertFalse($res['is_pinned']);
        $this->assertCount(1, $wpdb->updates);
        $this->assertSame('author_hidden', $wpdb->updates[0]['data']['status']);
        $this->assertSame(0, $wpdb->updates[0]['data']['is_pinned']);
        $this->assertSame(7, $wpdb->updates[0]['data']['moderated_by']);
        $this->assertCount(1, $audit_calls);
        $this->assertSame('author_hide_chapter_comment', $audit_calls[0]['action']);
    }

    public function test_chapter_comment_pin_enforces_max_one_pinned_per_chapter(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteChapterDiscussionHandlers.php';

        $story_post = (object) ['ID' => 42, 'post_type' => 'story', 'post_author' => 7];
        Functions\when('get_post')->alias(static fn($id) => (int) $id === 42 ? $story_post : null);
        Functions\when('user_can')->justReturn(false);

        $wpdb = $this->makeFakeWpdb([
            'get_row' => static fn(): array => [
                'id' => 102,
                'chapter_id' => 500,
                'story_id' => 42,
                'user_id' => 99,
                'status' => 'approved',
                'is_pinned' => 0,
            ],
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $res = hw_chapter_discussion_author_pin_comment(102, 7, true);
        $this->assertTrue($res['ok']);
        $this->assertTrue($res['is_pinned']);
        // First update unpins existing pinned comments on chapter 500; second pins comment 102.
        $this->assertCount(2, $wpdb->updates);
        $this->assertSame(['chapter_id' => 500, 'is_pinned' => 1], $wpdb->updates[0]['where']);
        $this->assertSame(0, $wpdb->updates[0]['data']['is_pinned']);
        $this->assertSame(['id' => 102], $wpdb->updates[1]['where']);
        $this->assertSame(1, $wpdb->updates[1]['data']['is_pinned']);
    }

    public function test_story_comment_mute_is_scoped_to_story_and_blocks_self_mute(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteChapterDiscussionHandlers.php';

        $story_post = (object) ['ID' => 42, 'post_type' => 'story', 'post_author' => 7];
        Functions\when('get_post')->alias(static fn($id) => (int) $id === 42 ? $story_post : null);
        Functions\when('user_can')->justReturn(false);

        $muted_pairs = [];
        $wpdb = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) use (&$muted_pairs) {
                if (preg_match('/story_id = (\d+) AND muted_user_id = (\d+)/', $sql, $m)) {
                    $key = $m[1] . ':' . $m[2];
                    return !empty($muted_pairs[$key]) ? 1 : 0;
                }
                return 0;
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        // Self-mute rejected
        $self = hw_chapter_discussion_author_mute_commenter(42, 7, 7, true);
        $this->assertFalse($self['ok']);
        $this->assertSame(400, $self['status']);

        // Mute user 99 on story 42
        $res = hw_chapter_discussion_author_mute_commenter(42, 99, 7, true, 'Spam');
        $this->assertTrue($res['ok']);
        $this->assertTrue($res['muted']);
        $this->assertCount(2, $wpdb->inserts);
        $this->assertSame('wp_hw_story_comment_mutes', $wpdb->inserts[0]['table']);
        $this->assertSame('wp_hw_moderation_audit', $wpdb->inserts[1]['table']);
        $this->assertSame('author_mute_story_commenter', $wpdb->inserts[1]['data']['action_key']);
        $muted_pairs['42:99'] = true;

        $this->assertTrue(hw_chapter_discussion_is_user_muted_on_story(42, 99));
        $this->assertFalse(hw_chapter_discussion_is_user_muted_on_story(43, 99));

        // Unmute user 99 on story 42
        $unmute = hw_chapter_discussion_author_mute_commenter(42, 99, 7, false);
        $this->assertTrue($unmute['ok']);
        $this->assertFalse($unmute['muted']);
        $this->assertCount(1, $wpdb->deletes);
    }

    public function test_author_review_reply_validation_notify_and_delete(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReviewStore.php';

        $story_post = (object) ['ID' => 42, 'post_type' => 'story', 'post_author' => 7];
        Functions\when('get_post')->alias(static fn($id) => (int) $id === 42 ? $story_post : null);
        Functions\when('user_can')->justReturn(false);

        $ugc_banned = false;
        Functions\when('hw_moderation_user_is_ugc_banned')->alias(static function () use (&$ugc_banned): bool {
            return $ugc_banned;
        });

        $notifs = [];
        Functions\when('hw_notifications_insert')->alias(static function ($rk, $type, $sid, $cid, $payload) use (&$notifs): int {
            $notifs[] = ['reader_key' => $rk, 'type' => $type, 'story_id' => $sid, 'payload' => $payload];
            return 1;
        });

        $review_row = [
            'id' => 5,
            'review_id' => 1000000005,
            'story_id' => 42,
            'reader_key' => 'user_55',
            'user_id' => 55,
            'rating_overall' => 4.0,
            'review_html' => '<p>Great pacing.</p>',
            'author_reply_html' => '',
            'author_reply_at' => null,
            'author_reply_by' => 0,
        ];
        $wpdb = $this->makeFakeWpdb([
            'get_row' => static function () use (&$review_row): array {
                return $review_row;
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        // Non-owner blocked
        $denied = hw_review_save_author_reply(1000000005, 99, 'Thanks!');
        $this->assertFalse($denied['ok']);
        $this->assertSame(403, $denied['status']);

        // UGC-banned owner blocked
        $ugc_banned = true;
        $banned = hw_review_save_author_reply(1000000005, 7, 'Thanks!');
        $this->assertFalse($banned['ok']);
        $this->assertSame('ugc_banned', $banned['code']);
        $ugc_banned = false;

        // Too long (> 1500 chars) blocked
        $too_long = hw_review_save_author_reply(1000000005, 7, str_repeat('a', 1501));
        $this->assertFalse($too_long['ok']);
        $this->assertSame('reply_too_long', $too_long['code']);

        // Valid first reply saves, sanitizes script tags, and notifies reviewer
        $ok = hw_review_save_author_reply(1000000005, 7, '<p>Thank you!<script>alert(1)</script></p>');
        $this->assertTrue($ok['ok']);
        $this->assertStringNotContainsString('<script>', (string) $ok['author_reply_html']);
        $this->assertCount(1, $notifs);
        $this->assertSame('user_55', $notifs[0]['reader_key']);
        $this->assertSame('review_author_reply', $notifs[0]['type']);

        // Edit does not duplicate notification
        $review_row['author_reply_html'] = $ok['author_reply_html'];
        $edit = hw_review_save_author_reply(1000000005, 7, '<p>Updated thank you!</p>');
        $this->assertTrue($edit['ok']);
        $this->assertCount(1, $notifs);

        // Delete clears author_reply columns
        $del = hw_review_save_author_reply(1000000005, 7, '', true);
        $this->assertTrue($del['ok']);
        $this->assertTrue($del['deleted']);
        $last_update = end($wpdb->updates);
        $this->assertNull($last_update['data']['author_reply_html']);
        $this->assertSame(0, $last_update['data']['author_reply_by']);
    }

    public function test_author_review_dispute_enqueues_diagnostic_meta(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReviewStore.php';

        $story_post = (object) ['ID' => 42, 'post_type' => 'story', 'post_author' => 7];
        Functions\when('get_post')->alias(static fn($id) => (int) $id === 42 ? $story_post : null);
        Functions\when('user_can')->justReturn(false);
        Functions\when('hw_moderation_user_is_ugc_banned')->justReturn(false);
        Functions\when('hw_get_user_story_progress_ratio')->justReturn(0.0);
        Functions\when('hw_get_reviewer_trust_score')->justReturn(0.62);
        Functions\when('get_userdata')->alias(static fn(): object => (object) ['user_registered' => date('Y-m-d H:i:s', time() - (3 * DAY_IN_SECONDS))]);
        Functions\when('hw_moderation_table')->alias(static fn(string $s): string => 'wp_' . $s);

        $enqueued = [];
        Functions\when('hw_moderation_enqueue')->alias(static function (array $args) use (&$enqueued): int {
            $enqueued[] = $args;
            return 77;
        });

        $wpdb = $this->makeFakeWpdb([
            'get_row' => static fn(): array => [
                'id' => 9,
                'review_id' => 1000000009,
                'story_id' => 42,
                'reader_key' => 'user_66',
                'user_id' => 66,
                'rating_overall' => 1.0,
                'review_html' => '<p>Drive-by 1-star.</p>',
            ],
            'get_var' => static fn(): int => 0,
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $res = hw_review_dispute_bomb(1000000009, 7, 'Coordinated 1-star bomb');
        $this->assertTrue($res['ok']);
        $this->assertSame(77, $res['queue_id']);
        $this->assertCount(1, $enqueued);
        $item = $enqueued[0];
        $this->assertSame('review_bomb_dispute', $item['source']);
        $this->assertSame('story_review', $item['content_type']);
        $this->assertSame('review:1000000009', $item['content_ref']);
        $this->assertSame(0.0, $item['meta']['progress_ratio']);
        $this->assertSame(0.62, $item['meta']['reviewer_trust_score']);
        $this->assertSame(3, $item['meta']['account_age_days']);
    }

    public function test_story_page_review_card_renders_author_response(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteStoryClayTabs.php';
        Functions\when('hw_hero_clean_score')->alias(static fn($v): string => number_format((float) $v, 1));
        Functions\when('hw_hero_star_text')->justReturn('★★★★☆');

        $html = hw_story_clay_review_card(42, [
            'review_id' => 1000000005,
            'overall' => 4.0,
            'text' => '<p>Loved the ending.</p>',
            'user_id' => 55,
            'updated_at' => '2026-12-29 12:00:00',
            'date_label' => 'Dec 29, 2026',
            'net_score' => 3,
            'author_reply_html' => '<p>Glad you enjoyed it!</p>',
            'author_reply_date_label' => 'Dec 29, 2026',
        ], ['reader_vote' => 0, 'chapters_read' => 5]);

        $this->assertStringContainsString('Author response', $html);
        $this->assertStringContainsString('Glad you enjoyed it!', $html);
    }

    public function test_studio_community_recent_comments_and_mutes_queries(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteAuthorDashboardCommunity.php';

        $wpdb = $this->makeFakeWpdb([
            'get_results' => static function (string $sql): array {
                if (str_contains($sql, 'hw_chapter_comments')) {
                    return [[
                        'id' => 201,
                        'chapter_id' => 500,
                        'story_id' => 42,
                        'user_id' => 99,
                        'content' => 'Great twist!',
                        'status' => 'approved',
                        'is_pinned' => 1,
                        'created_at' => '2026-12-29 11:00:00',
                    ]];
                }
                if (str_contains($sql, 'hw_story_comment_mutes')) {
                    return [[
                        'id' => 11,
                        'story_id' => 42,
                        'muted_user_id' => 88,
                        'muted_by' => 7,
                        'reason' => 'Spoilers',
                        'created_at' => '2026-12-29 10:00:00',
                    ]];
                }
                return [];
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $comments = hw_ad_community_recent_chapter_comments([42], 30);
        $this->assertCount(1, $comments);
        $this->assertSame(201, $comments[0]['id']);
        $this->assertTrue($comments[0]['is_pinned']);

        $mutes = hw_ad_community_muted_commenters([42], 50);
        $this->assertCount(1, $mutes);
        $this->assertSame(88, $mutes[0]['muted_user_id']);
        $this->assertSame('Spoilers', $mutes[0]['reason']);
    }
}
