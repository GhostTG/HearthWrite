<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

/**
 * Pure unit tests for Wave 2 Phase 6:
 * - Schema v24 + Migration 0024 + all 6 Wave-2 tables + manifest registration
 * - Multi-Book Series context, landing HTML, hero strip, continuation card, BookSeries JSON-LD, CRUD & Follow
 * - Co-Author & Editor strict capability matrix (editor denied publish; only owner manages monetization)
 * - Invite / Update-Split (<= 9000 bps cap, pending reset, audit log)
 * - Exact-integer revenue split disbursement via hw_ledger_write() with zero rounding drift
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class SeriesAndCollaboratorsTest extends HearthwriteUnitTestCase {

    protected function setUp(): void {
        parent::setUp();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('sanitize_text_field')->returnArg();
        Functions\when('sanitize_title')->alias(static function ($s): string {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', trim((string) $s)) ?? '');
            return trim($slug, '-');
        });
        Functions\when('sanitize_key')->alias(static function ($key): string {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key) ?? '');
        });
        Functions\when('wp_strip_all_tags')->alias(static fn($s): string => strip_tags((string) $s));
        Functions\when('wp_kses_post')->alias(static fn($s): string => strip_tags((string) $s, '<p><br><strong><em><a>'));
        Functions\when('wpautop')->alias(static fn($s): string => '<p>' . trim((string) $s) . '</p>');
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('wp_json_encode')->alias(static fn($v): string => (string) json_encode($v));
        Functions\when('current_time')->justReturn('2026-12-29 12:00:00');
        Functions\when('hw_now_mysql')->justReturn('2026-12-29 12:00:00');
        Functions\when('hw_table_name')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
        Functions\when('hw_table_exists')->justReturn(true);
        Functions\when('home_url')->alias(static fn(string $path = ''): string => 'https://example.test' . $path);
        Functions\when('admin_url')->alias(static fn(string $path = ''): string => 'https://example.test/wp-admin/' . $path);
        Functions\when('wp_create_nonce')->justReturn('test-nonce');
        Functions\when('number_format_i18n')->alias(static fn($n, $dec = 0): string => number_format((float) $n, (int) $dec));
        Functions\when('get_the_title')->alias(static fn($id): string => 'Book Title #' . (int) $id);
        Functions\when('get_permalink')->alias(static fn($id): string => 'https://example.test/story/' . (int) $id . '/');
        Functions\when('get_the_author_meta')->alias(static fn($f, $uid): string => 'Author #' . (int) $uid);
        Functions\when('get_author_posts_url')->alias(static fn($uid): string => 'https://example.test/author/' . (int) $uid . '/');
        Functions\when('get_post_meta')->justReturn(12000);
        Functions\when('get_post_thumbnail_id')->justReturn(0);
        Functions\when('wp_get_attachment_image_url')->justReturn('');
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

    public function test_schema_v24_migration_0024_and_manifest_registration(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/core/HearthWriteSchema.php';
        $manifest = require dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/manifest.php';

        $this->assertGreaterThanOrEqual(24, (int) HW_SCHEMA_VERSION);
        $known = hw_schema_known_tables();
        foreach ([
            'hw_beta_preview_links',
            'hw_beta_notes',
            'hw_author_webhooks',
            'hw_series',
            'hw_series_items',
            'hw_story_collaborators',
        ] as $tbl) {
            $this->assertArrayHasKey($tbl, $known, "Missing table {$tbl} in hw_schema_known_tables()");
        }

        $installers = hw_schema_installers();
        $this->assertArrayHasKey('hw_beta_preview_install_tables', $installers);
        $this->assertArrayHasKey('hw_author_webhooks_install_tables', $installers);
        $this->assertArrayHasKey('hw_series_install', $installers);
        $this->assertArrayHasKey('hw_collaborators_install', $installers);

        $this->assertSame('studio/HearthWriteBetaPreview.php', $manifest['HearthWriteBetaPreview.php'] ?? null);
        $this->assertSame('studio/HearthWriteAuthorWebhooks.php', $manifest['HearthWriteAuthorWebhooks.php'] ?? null);
        $this->assertSame('discovery/HearthWriteSeries.php', $manifest['HearthWriteSeries.php'] ?? null);
        $this->assertSame('studio/HearthWriteCollaborators.php', $manifest['HearthWriteCollaborators.php'] ?? null);

        $mig = require dirname(__DIR__, 2) . '/infra/migrations/0024-series-and-collaborators.php';
        $this->assertIsCallable($mig['up'] ?? null);
    }

    public function test_series_context_hero_strip_continue_card_and_landing_html(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/discovery/HearthWriteSeries.php';
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/core/HearthWriteStructuredDataBuilders.php';

        Functions\when('get_user_meta')->justReturn([]);

        $series_row = [
            'id' => 10,
            'author_id' => 7,
            'slug' => 'ember-chronicles',
            'title' => 'The Ember Chronicles',
            'synopsis' => '<p>A three-book epic.</p>',
            'cover_id' => 0,
            'status' => 'ongoing',
        ];
        $items = [
            ['id' => 1, 'series_id' => 10, 'story_id' => 101, 'book_order' => 1, 'entry_label' => 'Book 1', 'created_at' => '2026-12-01 00:00:00'],
            ['id' => 2, 'series_id' => 10, 'story_id' => 102, 'book_order' => 2, 'entry_label' => 'Book 2', 'created_at' => '2026-12-02 00:00:00'],
            ['id' => 3, 'series_id' => 10, 'story_id' => 103, 'book_order' => 3, 'entry_label' => 'Book 3', 'created_at' => '2026-12-03 00:00:00'],
        ];

        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_row' => static function (string $sql) use ($series_row, $items): ?array {
                if (str_contains($sql, 'hw_series_items')) {
                    foreach ($items as $it) {
                        if (str_contains($sql, 'story_id = ' . $it['story_id'])) {
                            return $it;
                        }
                    }
                    return null;
                }
                return $series_row;
            },
            'get_results' => static fn(): array => $items,
        ]);

        $ctx = hw_story_series_context(102);
        $this->assertNotNull($ctx);
        $this->assertSame('The Ember Chronicles', $ctx['title']);
        $this->assertSame(2, $ctx['position']);
        $this->assertSame(3, $ctx['total_books']);
        $this->assertSame(101, $ctx['prev_story']['story_id']);
        $this->assertSame(103, $ctx['next_story']['story_id']);

        $strip = hw_series_story_hero_strip_html(102);
        $this->assertStringContainsString('Part of Series', $strip);
        $this->assertStringContainsString('Book 2 of 3', $strip);

        $cont = hw_series_continue_card_html(102);
        $this->assertStringContainsString('Continue the series', $cont);
        $this->assertStringContainsString('Book Title #103', $cont);
        $this->assertSame('', hw_series_continue_card_html(103));

        $books = hw_series_get_items(10);
        $landing = hw_series_render_landing_html($series_row, $books, 99);
        $this->assertStringContainsString('Start Book 1', $landing);
        $this->assertStringContainsString('Follow Series', $landing);
        $this->assertStringNotContainsString('Like Series', $landing);

        $ld = hw_sd_build_book_series_schema([
            'name' => 'The Ember Chronicles',
            'url' => 'https://example.test/series/ember-chronicles/',
            'author_name' => 'Author #7',
            'status' => 'ongoing',
            'books' => $books,
        ]);
        $this->assertSame('BookSeries', $ld['@type']);
        $this->assertSame(3, $ld['numberOfItems']);
        $this->assertCount(3, $ld['hasPart']);
    }

    public function test_collaborator_capability_matrix_is_strictly_enforced(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteCollaborators.php';

        $story = (object) ['ID' => 42, 'post_type' => 'story', 'post_author' => 7];
        Functions\when('get_post')->alias(static fn($id) => (int) $id === 42 ? $story : null);

        $roles = [
            10 => 'co_author',
            20 => 'editor',
        ];
        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) use ($roles): string {
                if (preg_match('/user_id = (\d+)/', $sql, $m)) {
                    return $roles[(int) $m[1]] ?? '';
                }
                return '';
            },
        ]);

        // Owner
        $this->assertSame('owner', hw_story_user_role(42, 7));
        $this->assertTrue(hw_story_user_can_edit_drafts(42, 7));
        $this->assertTrue(hw_story_user_can_publish(42, 7));
        $this->assertTrue(hw_story_user_can_manage_monetization(42, 7));

        // Co-Author
        $this->assertSame('co_author', hw_story_user_role(42, 10));
        $this->assertTrue(hw_story_user_can_edit_drafts(42, 10));
        $this->assertTrue(hw_story_user_can_publish(42, 10));
        $this->assertFalse(hw_story_user_can_manage_monetization(42, 10));

        // Editor: drafts ONLY; strictly denied publish and monetization
        $this->assertSame('editor', hw_story_user_role(42, 20));
        $this->assertTrue(hw_story_user_can_edit_drafts(42, 20));
        $this->assertFalse(hw_story_user_can_publish(42, 20));
        $this->assertFalse(hw_story_user_can_manage_monetization(42, 20));

        // Unrelated user
        $this->assertSame('none', hw_story_user_role(42, 99));
        $this->assertFalse(hw_story_user_can_edit_drafts(42, 99));
        $this->assertFalse(hw_story_user_can_publish(42, 99));
        $this->assertFalse(hw_story_user_can_manage_monetization(42, 99));
    }

    public function test_collab_invite_and_split_update_enforce_9000_bps_cap_and_reset_pending(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteCollaborators.php';

        $story = (object) ['ID' => 42, 'post_type' => 'story', 'post_author' => 7];
        Functions\when('get_post')->alias(static fn($id) => (int) $id === 42 ? $story : null);

        $audits = [];
        Functions\when('hw_account_audit_log')->alias(static function ($uid, $action, $meta) use (&$audits): void {
            $audits[] = ['uid' => $uid, 'action' => $action, 'meta' => $meta];
        });

        $wpdb = $this->makeFakeWpdb([
            'get_var' => static function (string $sql): int {
                if (str_contains($sql, 'SUM(revenue_share_bps)')) {
                    return 6000;
                }
                return 0;
            },
            'get_row' => static fn(): array => [
                'id' => 5,
                'role' => 'co_author',
                'revenue_share_bps' => 3000,
            ],
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        // 6000 existing + 3500 = 9500 > 9000 cap -> rejected
        $over = hw_collab_invite_member(42, 7, 11, 'co_author', 3500);
        $this->assertFalse($over['ok']);
        $this->assertSame(400, $over['status']);

        // 6000 + 3000 = 9000 -> accepted, logged
        $ok = hw_collab_invite_member(42, 7, 11, 'co_author', 3000);
        $this->assertTrue($ok['ok']);
        $this->assertSame('pending', $ok['status']);

        // Update split resets status to pending and logs audit
        $upd = hw_collab_update_member_split(42, 7, 11, 2500);
        $this->assertTrue($upd['ok']);
        $this->assertSame('pending', $upd['status']);
        $this->assertSame('pending', $wpdb->updates[0]['data']['status']);
        $this->assertNull($wpdb->updates[0]['data']['accepted_at']);
        $this->assertSame('collab_update_split', end($audits)['action']);
    }

    public function test_revenue_split_disbursement_guarantees_exact_integer_sum(): void {
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteCollaborators.php';

        $story = (object) ['ID' => 42, 'post_type' => 'story', 'post_author' => 7];
        Functions\when('get_post')->alias(static fn($id) => (int) $id === 42 ? $story : null);

        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_results' => static fn(): array => [
                ['id' => 1, 'story_id' => 42, 'user_id' => 10, 'role' => 'co_author', 'revenue_share_bps' => 3333, 'status' => 'accepted', 'created_at' => '', 'accepted_at' => ''],
                ['id' => 2, 'story_id' => 42, 'user_id' => 11, 'role' => 'co_author', 'revenue_share_bps' => 3333, 'status' => 'accepted', 'created_at' => '', 'accepted_at' => ''],
            ],
        ]);

        $ledger_entries = [];
        Functions\when('hw_ledger_write')->alias(static function (array $entry) use (&$ledger_entries): array {
            $ledger_entries[] = $entry;
            return ['ok' => true, 'duplicate' => false, 'entry_id' => count($ledger_entries), 'error' => ''];
        });

        $res = hw_collab_distribute_creator_embers(42, 101, 'tip:tx_999', 'tip_creator_credit', ['source' => 'tip']);
        $this->assertTrue($res['ok']);
        $this->assertCount(3, $ledger_entries);

        // Co-author 10: intdiv(101 * 3333, 10000) = 33
        // Co-author 11: intdiv(101 * 3333, 10000) = 33
        // Primary owner 7 gets remainder: 101 - 66 = 35
        // Exact sum = 35 + 33 + 33 = 101 (zero rounding drift!)
        $sum = array_sum(array_column($ledger_entries, 'amount'));
        $this->assertSame(101, $sum);
        $this->assertSame(7, $ledger_entries[0]['account_id']);
        $this->assertSame(35, $ledger_entries[0]['amount']);
        $this->assertSame('tip:tx_999:split:7', $ledger_entries[0]['key']);
        $this->assertSame('tip:tx_999:split:10', $ledger_entries[1]['key']);
        $this->assertSame('tip:tx_999:split:11', $ledger_entries[2]['key']);
    }
}
