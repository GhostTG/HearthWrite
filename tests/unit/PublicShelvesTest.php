<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

if (!class_exists('WP_Error')) {
    class WP_Error {
        public string $code;
        public string $message;
        /** @var mixed */
        public $data;
        /** @param mixed $data */
        public function __construct(string $code = '', string $message = '', $data = '') {
            $this->code = $code;
            $this->message = $message;
            $this->data = $data;
        }
        public function get_error_code(): string {
            return $this->code;
        }
        public function get_error_message(): string {
            return $this->message;
        }
        /** @return mixed */
        public function get_error_data() {
            return $this->data;
        }
    }
}

/**
 * Unit tests for Wave 4A:
 * - Schema v28, migration 0028, manifest & AJAX registry coverage, <= 650 LOC check
 * - Follow toggle: private & self-owned rejection, insert/delete + recalculated follower_count
 * - Deterministic slug & /shelves/{user_nicename}/{slug}/ URL generation
 * - Story featured shelves filtering (>= 3 published stories, verified curator, max 4) + quiet Clay HTML
 * - Clay curated shelf renderer (Follow + bookmark SVG, no "Like", no raw hex)
 * - Taste Neighbors opt-in privacy preference (default-off)
 * - gam_firewall isolation from XP/badges/streaks
 */
final class PublicShelvesTest extends HearthwriteUnitTestCase {

    private static bool $module_loaded = false;

    protected function set_up(): void {
        parent::set_up();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('sanitize_text_field')->alias(static fn($s): string => trim(strip_tags((string) $s)));
        Functions\when('wp_strip_all_tags')->alias(static fn($s): string => trim(strip_tags((string) $s)));
        Functions\when('sanitize_key')->alias(static fn($k): string => strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $k)));
        Functions\when('sanitize_title')->alias(static function ($s): string {
            $s = strtolower(trim((string) $s));
            $s = (string) preg_replace('/[^a-z0-9]+/', '-', $s);
            return trim($s, '-');
        });
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('is_wp_error')->alias(static fn($v): bool => $v instanceof WP_Error);
        Functions\when('hw_now_mysql')->justReturn('2027-01-02 12:00:00');
        Functions\when('hw_table_name')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
        Functions\when('hw_table_exists')->justReturn(true);
        Functions\when('home_url')->alias(static fn(string $path = ''): string => 'https://hearthwrite.test' . $path);
        Functions\when('admin_url')->alias(static fn(string $path = ''): string => 'https://hearthwrite.test/wp-admin/' . ltrim($path, '/'));
        Functions\when('wp_create_nonce')->justReturn('test-nonce-123');
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('apply_filters')->alias(static fn(string $tag, $val) => $val);

        if (!self::$module_loaded) {
            require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/core/HearthWritePublicShelves.php';
            self::$module_loaded = true;
        }
    }

    protected function tear_down(): void {
        unset($GLOBALS['wpdb']);
        parent::tear_down();
    }

    /**
     * @param array<string,callable> $handlers
     */
    private function makeFakeWpdb(array $handlers = []): object {
        return new class($handlers) {
            public string $prefix = 'wp_';
            public string $posts = 'wp_posts';
            public int $insert_id = 0;
            /** @var list<string> */
            public array $queries = [];
            /** @var list<array{table:string,data:array<string,mixed>}> */
            public array $inserts = [];
            /** @var list<array{table:string,data:array<string,mixed>,where:array<string,mixed>}> */
            public array $updates = [];
            /** @var list<array{table:string,where:array<string,mixed>}> */
            public array $deletes = [];
            /** @var array<string,callable> */
            private array $handlers;

            /** @param array<string,callable> $handlers */
            public function __construct(array $handlers) {
                $this->handlers = $handlers;
            }

            public function get_charset_collate(): string {
                return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
            }

            public function prepare(string $query, ...$args): string {
                if (count($args) === 1 && is_array($args[0])) {
                    $args = $args[0];
                }
                $i = 0;
                return (string) preg_replace_callback('/%[idsf]/', static function (array $m) use ($args, &$i): string {
                    $val = $args[$i++] ?? '';
                    if ($m[0] === '%i') return (string) $val;
                    if ($m[0] === '%d') return (string) (int) $val;
                    if ($m[0] === '%f') return (string) (float) $val;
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

            public function get_row(string $sql, $output = null) {
                $this->queries[] = $sql;
                return isset($this->handlers['get_row']) ? ($this->handlers['get_row'])($sql) : null;
            }

            public function get_results(string $sql, $output = null): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_results']) ? (array) ($this->handlers['get_results'])($sql) : [];
            }

            /** @param array<string,mixed> $data */
            public function insert(string $table, array $data, $format = null) {
                $this->inserts[] = ['table' => $table, 'data' => $data];
                $this->insert_id++;
                return isset($this->handlers['insert']) ? ($this->handlers['insert'])($table, $data) : 1;
            }

            /**
             * @param array<string,mixed> $data
             * @param array<string,mixed> $where
             */
            public function update(string $table, array $data, array $where, $format = null, $where_format = null) {
                $this->updates[] = ['table' => $table, 'data' => $data, 'where' => $where];
                return isset($this->handlers['update']) ? ($this->handlers['update'])($table, $data, $where) : 1;
            }

            /** @param array<string,mixed> $where */
            public function delete(string $table, array $where, $where_format = null) {
                $this->deletes[] = ['table' => $table, 'where' => $where];
                return isset($this->handlers['delete']) ? ($this->handlers['delete'])($table, $where) : 1;
            }
        };
    }

    public function test_schema_v28_migration_0028_manifest_ajax_registry_and_line_limit(): void {
        $root = dirname(__DIR__, 2);
        require_once $root . '/wp-content/themes/kadence-child/PHP/core/HearthWriteSchema.php';
        require_once $root . '/wp-content/themes/kadence-child/PHP/core/HearthWriteAjaxRegistry.php';
        hw_ajax_registry_flush_cache();
        $manifest = require $root . '/wp-content/themes/kadence-child/PHP/manifest.php';

        $this->assertGreaterThanOrEqual(28, (int) HW_SCHEMA_VERSION);

        $known = hw_schema_known_tables();
        $this->assertArrayHasKey('hw_reader_list_follows', $known);

        $installers = hw_schema_installers();
        foreach (['hw_public_shelves_install', 'hw_early_readers_install'] as $fn) {
            $this->assertArrayHasKey($fn, $installers, 'Missing schema installer: ' . $fn);
            $this->assertTrue($installers[$fn]['lazy'], $fn . ' must be registered as lazy');
        }

        $this->assertSame('core/HearthWritePublicShelves.php', $manifest['HearthWritePublicShelves.php'] ?? null);
        $this->assertSame('story-reader/HearthWriteEarlyReaders.php', $manifest['HearthWriteEarlyReaders.php'] ?? null);

        $expected_ajax = [
            'hw_toggle_list_follow' => [true, 'login', 'hw_story_nonce', 60, 60],
            'hw_public_shelves_for_story' => [false, 'guest', 'hw_story_nonce', 120, 60],
            'hw_save_taste_neighbors_pref' => [true, 'login', 'hw_story_nonce', 20, 3600],
            'hw_author_milestone_thank_you' => [true, 'login', 'hw_story_nonce', 5, 3600],
        ];
        foreach ($expected_ajax as $action => [$mut, $auth, $nonce, $limit, $window]) {
            $desc = hw_ajax_descriptor($action);
            $this->assertNotNull($desc, 'Missing AJAX descriptor: ' . $action);
            $this->assertSame($mut, $desc['mutating'], $action . ' mutating');
            $this->assertSame($auth, $desc['auth'], $action . ' auth');
            $this->assertSame($nonce, $desc['nonce'], $action . ' nonce');
            $this->assertSame($limit, $desc['limit'], $action . ' limit');
            $this->assertSame($window, $desc['window'], $action . ' window');
        }

        $migration_file = $root . '/infra/migrations/0028-reader-belonging.php';
        $this->assertFileIsReadable($migration_file);
        $migration = require $migration_file;
        $this->assertIsArray($migration);
        $this->assertArrayHasKey('label', $migration);
        $this->assertIsCallable($migration['up'] ?? null);

        $shelves_path = $root . '/wp-content/themes/kadence-child/PHP/core/HearthWritePublicShelves.php';
        $lines = count(file($shelves_path) ?: []);
        $this->assertLessThanOrEqual(650, $lines, 'HearthWritePublicShelves.php must stay <= 650 LOC');
    }

    public function test_migration_0028_installs_follows_table_and_safely_alters_reader_lists(): void {
        $ddl_captured = [];
        Functions\when('get_option')->justReturn('');
        Functions\when('delete_option')->justReturn(true);
        Functions\when('update_option')->justReturn(true);
        Functions\when('dbDelta')->alias(static function (string $sql) use (&$ddl_captured): array {
            $ddl_captured[] = $sql;
            return [];
        });

        $wpdb = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) {
                if (str_contains($sql, 'SHOW TABLES LIKE')) return 'wp_hw_reader_lists';
                if (str_contains($sql, 'SHOW COLUMNS')) return null;
                return null;
            },
            'get_results' => static fn(string $sql): array => [],
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $migration = require dirname(__DIR__, 2) . '/infra/migrations/0028-reader-belonging.php';
        $notes = ($migration['up'])();

        $this->assertContains('hw_public_shelves_install', $notes['installers'] ?? []);
        $this->assertCount(1, $ddl_captured);
        $this->assertStringContainsString('hw_reader_list_follows', $ddl_captured[0]);
        $this->assertStringContainsString('PRIMARY KEY (list_id, user_id)', $ddl_captured[0]);
        $this->assertStringContainsString('KEY idx_user (user_id)', $ddl_captured[0]);

        $alters = array_values(array_filter($wpdb->queries, static fn(string $q): bool => str_starts_with($q, 'ALTER TABLE')));
        $this->assertGreaterThanOrEqual(3, count($alters));
        $this->assertStringContainsString("ADD COLUMN slug VARCHAR(120) NOT NULL DEFAULT ''", $alters[0]);
        $this->assertStringContainsString('ADD COLUMN follower_count INT UNSIGNED NOT NULL DEFAULT 0', $alters[1]);
        $this->assertStringContainsString('ADD KEY idx_public_followers (is_public, follower_count)', $alters[2]);

        // Second pass when columns and index already exist must issue zero ALTER statements.
        $wpdb_existing = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) {
                if (str_contains($sql, 'SHOW TABLES LIKE')) return 'wp_hw_reader_lists';
                if (str_contains($sql, 'SHOW COLUMNS')) return 'present';
                return null;
            },
            'get_results' => static fn(string $sql): array => [['Key_name' => 'idx_public_followers']],
        ]);
        $GLOBALS['wpdb'] = $wpdb_existing;
        $added_second = hw_public_shelves_ensure_list_columns();
        $this->assertSame([], $added_second);
        $alters_second = array_filter($wpdb_existing->queries, static fn(string $q): bool => str_starts_with($q, 'ALTER TABLE'));
        $this->assertCount(0, $alters_second);
    }

    public function test_follow_toggle_rejects_private_and_self_and_recalculates_follower_count(): void {
        // 1. Private list must be refused.
        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_row' => static fn(string $sql): array => [
                'id' => 15,
                'reader_key' => 'user_9',
                'is_public' => 0,
                'follower_count' => 0,
            ],
        ]);
        $private_res = hw_public_shelf_toggle_follow(15, 22);
        $this->assertInstanceOf(WP_Error::class, $private_res);
        $this->assertSame('private_shelf', $private_res->get_error_code());

        // 2. Self-owned public list must be refused.
        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_row' => static fn(string $sql): array => [
                'id' => 16,
                'reader_key' => 'user_22',
                'is_public' => 1,
                'follower_count' => 3,
            ],
        ]);
        $self_res = hw_public_shelf_toggle_follow(16, 22);
        $this->assertInstanceOf(WP_Error::class, $self_res);
        $this->assertSame('self_follow', $self_res->get_error_code());

        // 3. Valid follow -> insert + count=1, then unfollow -> delete + count=0.
        $follows = [];
        $wpdb = $this->makeFakeWpdb([
            'get_row' => static fn(string $sql): array => [
                'id' => 20,
                'reader_key' => 'user_9',
                'is_public' => 1,
                'follower_count' => count($follows),
            ],
            'get_var' => static function (string $sql) use (&$follows) {
                if (str_contains($sql, 'SELECT 1 FROM')) {
                    return isset($follows['20:22']) ? '1' : null;
                }
                if (str_contains($sql, 'SELECT COUNT(*)')) {
                    return (string) count($follows);
                }
                return null;
            },
            'insert' => static function (string $table, array $data) use (&$follows): int {
                $follows[$data['list_id'] . ':' . $data['user_id']] = true;
                return 1;
            },
            'delete' => static function (string $table, array $where) use (&$follows): int {
                unset($follows[$where['list_id'] . ':' . $where['user_id']]);
                return 1;
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $on = hw_public_shelf_toggle_follow(20, 22);
        $this->assertIsArray($on);
        $this->assertTrue($on['following']);
        $this->assertSame(1, $on['follower_count']);
        $this->assertSame(1, $wpdb->updates[0]['data']['follower_count'] ?? null);

        $off = hw_public_shelf_toggle_follow(20, 22);
        $this->assertIsArray($off);
        $this->assertFalse($off['following']);
        $this->assertSame(0, $off['follower_count']);
        $this->assertSame(0, $wpdb->updates[1]['data']['follower_count'] ?? null);
    }

    public function test_deterministic_slug_and_url_generation(): void {
        $stored_slug = '';
        $wpdb = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) use (&$stored_slug) {
                return str_contains($sql, 'SELECT slug') ? $stored_slug : null;
            },
            'update' => static function (string $table, array $data) use (&$stored_slug): int {
                $stored_slug = (string) ($data['slug'] ?? '');
                return 1;
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $slug1 = hw_public_shelf_ensure_slug(42, 'Cozy Alchemy & Tea!');
        $this->assertSame('cozy-alchemy-tea-42', $slug1);
        $this->assertSame('cozy-alchemy-tea-42', $stored_slug);
        $this->assertCount(1, $wpdb->updates);

        // Calling again returns persisted slug without re-updating.
        $slug2 = hw_public_shelf_ensure_slug(42, 'Renamed Shelf');
        $this->assertSame('cozy-alchemy-tea-42', $slug2);
        $this->assertCount(1, $wpdb->updates);

        // Fallback on empty label.
        $this->assertSame('shelf-99', hw_public_shelf_build_slug(99, '!!!'));

        Functions\when('get_user_by')->alias(static function (string $field, $value) {
            if ($field === 'id' && (int) $value === 7) {
                return (object) ['ID' => 7, 'user_nicename' => 'elara-vane', 'user_login' => 'elara'];
            }
            return false;
        });

        $url = hw_public_shelf_url(7, $slug1);
        $this->assertSame('https://hearthwrite.test/shelves/elara-vane/cozy-alchemy-tea-42/', $url);
    }

    public function test_story_featured_shelves_filters_min_three_stories_and_verified_curator(): void {
        $users = [
            10 => (object) ['ID' => 10, 'user_nicename' => 'verified-curator', 'user_login' => 'vcur', 'display_name' => 'Verified Curator'],
            11 => (object) ['ID' => 11, 'user_nicename' => 'unverified-curator', 'user_login' => 'ucur', 'display_name' => 'Unverified Curator'],
        ];
        Functions\when('get_user_by')->alias(static fn(string $field, $val) => $users[(int) $val] ?? false);
        Functions\when('get_user_meta')->alias(static function (int $uid, string $key) {
            if ($key === 'hw_email_verified') {
                return $uid === 10 ? '1' : '0';
            }
            return '';
        });

        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_results' => static fn(string $sql): array => [
                // Too few stories (< 3) -> excluded.
                ['id' => 1, 'reader_key' => 'user_10', 'label' => 'Short Shelf', 'description' => '', 'slug' => 'short-shelf-1', 'follower_count' => 12, 'published_story_count' => 2],
                // Unverified curator -> excluded.
                ['id' => 2, 'reader_key' => 'user_11', 'label' => 'Unverified Picks', 'description' => '', 'slug' => 'unverified-picks-2', 'follower_count' => 9, 'published_story_count' => 5],
                // Guest key -> excluded.
                ['id' => 3, 'reader_key' => 'guest_abc', 'label' => 'Guest Picks', 'description' => '', 'slug' => 'guest-picks-3', 'follower_count' => 8, 'published_story_count' => 4],
                // Eligible shelf -> included.
                ['id' => 4, 'reader_key' => 'user_10', 'label' => 'Lanternlit Fantasy', 'description' => 'Warm slow-burn tales', 'slug' => 'lanternlit-fantasy-4', 'follower_count' => 7, 'published_story_count' => 5],
            ],
        ]);

        $shelves = hw_public_shelves_for_story(501, 4);
        $this->assertCount(1, $shelves);
        $this->assertSame(4, $shelves[0]['id']);
        $this->assertSame('Lanternlit Fantasy', $shelves[0]['label']);
        $this->assertSame('https://hearthwrite.test/shelves/verified-curator/lanternlit-fantasy-4/', $shelves[0]['url']);

        $html = hw_public_shelves_featured_row_html(501);
        $this->assertStringContainsString('Featured on reader shelves', $html);
        $this->assertStringContainsString('Lanternlit Fantasy', $html);
        $this->assertStringNotContainsString('Short Shelf', $html);
        $this->assertStringNotContainsString('Unverified Picks', $html);

        // Empty result must omit HTML cleanly.
        $GLOBALS['wpdb'] = $this->makeFakeWpdb(['get_results' => static fn(): array => []]);
        $this->assertSame('', hw_public_shelves_featured_row_html(501));
    }

    public function test_clay_shelf_page_renderer_follows_design_locks(): void {
        $GLOBALS['wpdb'] = $this->makeFakeWpdb(['get_var' => static fn(): ?string => null]);
        $shelf = [
            'id' => 4,
            'label' => 'Lanternlit Fantasy',
            'description' => 'Warm slow-burn fantasy serials.',
            'curator_id' => 10,
            'curator_name' => 'Elara Vane',
            'curator_url' => 'https://hearthwrite.test/profile/elara-vane/',
            'follower_count' => 14,
            'stories' => [
                [
                    'id' => 101,
                    'title' => 'The Copper Apothecary',
                    'url' => 'https://hearthwrite.test/story/copper-apothecary/',
                    'author_name' => 'M. Solis',
                    'cover' => '',
                    'note' => 'Best autumn craft worldbuilding on the site.',
                ],
            ],
        ];

        $viewer_html = hw_public_shelf_render_page_html($shelf, 22);
        $this->assertStringContainsString('Lanternlit Fantasy', $viewer_html);
        $this->assertStringContainsString('Elara Vane', $viewer_html);
        $this->assertStringContainsString('Warm slow-burn fantasy serials.', $viewer_html);
        $this->assertStringContainsString('Best autumn craft worldbuilding on the site.', $viewer_html);
        $this->assertStringContainsString('Follow', $viewer_html);
        $this->assertStringContainsString('M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z', $viewer_html);
        $this->assertDoesNotMatchRegularExpression('/\blike\b/i', $viewer_html);
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,6}\b/', $viewer_html);

        // Owner view must omit the Follow button.
        $owner_html = hw_public_shelf_render_page_html($shelf, 10);
        $this->assertStringNotContainsString('data-hw-shelf-follow-label', $owner_html);
        $this->assertStringNotContainsString('hw-public-shelf__actions', $owner_html);
    }

    public function test_taste_neighbors_opt_in_defaults_off_and_saves_cleanly(): void {
        $meta_store = [];
        Functions\when('get_user_meta')->alias(static function (int $uid, string $key) use (&$meta_store): string {
            return (string) ($meta_store[$uid][$key] ?? '');
        });
        Functions\when('update_user_meta')->alias(static function (int $uid, string $key, $val) use (&$meta_store): bool {
            $meta_store[$uid][$key] = (string) $val;
            return true;
        });

        // Default off for unset user and guest.
        $this->assertFalse(hw_user_taste_neighbors_opted_in(0));
        $this->assertFalse(hw_user_taste_neighbors_opted_in(44));

        // Guest save refused.
        $guest_err = hw_save_user_taste_neighbors_pref(0, '1');
        $this->assertInstanceOf(WP_Error::class, $guest_err);

        // Opt in -> true.
        $on = hw_save_user_taste_neighbors_pref(44, '1');
        $this->assertIsArray($on);
        $this->assertTrue($on['enabled']);
        $this->assertSame('1', $on['value']);
        $this->assertTrue(hw_user_taste_neighbors_opted_in(44));

        // Opt out -> false.
        $off = hw_save_user_taste_neighbors_pref(44, '0');
        $this->assertIsArray($off);
        $this->assertFalse($off['enabled']);
        $this->assertSame('0', $off['value']);
        $this->assertFalse(hw_user_taste_neighbors_opted_in(44));
    }

    public function test_gam_firewall_public_shelves_isolated_from_xp_and_badges(): void {
        $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/core/HearthWritePublicShelves.php';
        $src = (string) file_get_contents($path);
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
            $this->assertStringNotContainsString($token, $src, 'HearthWritePublicShelves.php must not reference ' . $token);
        }
    }
}
