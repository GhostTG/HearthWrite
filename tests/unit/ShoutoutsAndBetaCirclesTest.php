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
 * Unit tests for Wave 3A:
 * - Schema v27, migration 0027, manifest & AJAX registry coverage
 * - Author Shout-Out Swaps: mutual-consent transitions, self-swap rejection, HMAC click & Ch. 1 start attribution, Clay card HTML
 * - Beta Circles & Redlines: safe redline ALTER guard, circle CRUD/sharing/notifications, redline + Jobs Board packets, resolution & credit footer
 * - Hard Discovery Quarantine & gam_firewall isolation
 */
final class ShoutoutsAndBetaCirclesTest extends HearthwriteUnitTestCase {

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
        Functions\when('sanitize_text_field')->alias(static fn($s): string => trim(strip_tags((string) $s)));
        Functions\when('wp_strip_all_tags')->alias(static fn($s): string => trim(strip_tags((string) $s)));
        Functions\when('sanitize_key')->alias(static fn($k): string => strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $k)));
        Functions\when('sanitize_title')->alias(static fn($k): string => strtolower((string) preg_replace('/[^a-z0-9\-]/i', '-', (string) $k)));
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('is_wp_error')->alias(static fn($v): bool => $v instanceof WP_Error);
        Functions\when('hw_now_mysql')->justReturn('2027-01-02 12:00:00');
        Functions\when('hw_table_name')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
        Functions\when('hw_table_exists')->justReturn(true);
        Functions\when('wp_salt')->justReturn('unit-test-hw-shoutout-secret-salt-2027');
        Functions\when('add_action')->justReturn(true);
        Functions\when('apply_filters')->alias(static fn(string $tag, $val) => $val);
        Functions\when('add_query_arg')->alias(static function (array $params, string $url): string {
            return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
        });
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

            public function get_row(string $sql, $output = null) {
                $this->queries[] = $sql;
                return isset($this->handlers['get_row']) ? ($this->handlers['get_row'])($sql) : null;
            }

            public function get_col(string $sql): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_col']) ? (array) ($this->handlers['get_col'])($sql) : [];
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

    public function test_schema_v27_migration_0027_manifest_ajax_registry_and_line_limits(): void {
        $root = dirname(__DIR__, 2);
        require_once $root . '/wp-content/themes/kadence-child/PHP/core/HearthWriteSchema.php';
        require_once $root . '/wp-content/themes/kadence-child/PHP/core/HearthWriteAjaxRegistry.php';
        hw_ajax_registry_flush_cache();
        $manifest = require $root . '/wp-content/themes/kadence-child/PHP/manifest.php';

        $this->assertGreaterThanOrEqual(27, (int) HW_SCHEMA_VERSION);

        $known = hw_schema_known_tables();
        foreach (['hw_author_shoutouts', 'hw_beta_circles', 'hw_beta_circle_members', 'hw_story_arc_recaps'] as $tbl) {
            $this->assertArrayHasKey($tbl, $known, 'Missing known table: ' . $tbl);
        }

        $installers = hw_schema_installers();
        foreach (['hw_shoutouts_install', 'hw_beta_circles_install', 'hw_reader_codex_install'] as $fn) {
            $this->assertArrayHasKey($fn, $installers, 'Missing schema installer: ' . $fn);
            $this->assertTrue($installers[$fn]['lazy'], $fn . ' must be registered as lazy');
        }

        $this->assertSame('studio/HearthWriteShoutouts.php', $manifest['HearthWriteShoutouts.php'] ?? null);
        $this->assertSame('studio/HearthWriteBetaCircles.php', $manifest['HearthWriteBetaCircles.php'] ?? null);
        $this->assertSame('story-reader/HearthWriteReaderCodex.php', $manifest['HearthWriteReaderCodex.php'] ?? null);

        $expected_ajax = [
            'hw_shoutout_invite' => [true, 'login', 'hw_story_nonce', 20, 3600],
            'hw_shoutout_respond' => [true, 'login', 'hw_story_nonce', 30, 3600],
            'hw_shoutout_end' => [true, 'login', 'hw_story_nonce', 30, 3600],
            'hw_shoutout_list' => [false, 'login', 'hw_story_nonce', 60, 60],
            'hw_beta_circle_save' => [true, 'login', 'hw_story_nonce', 30, 3600],
            'hw_beta_circle_share' => [true, 'login', 'hw_story_nonce', 20, 3600],
            'hw_beta_note_resolve_redline' => [true, 'login', 'hw_story_nonce', 60, 60],
            'hw_beta_redline_list' => [false, 'login', 'hw_story_nonce', 60, 60],
            'hw_reader_codex_payload' => [false, 'guest', 'hw_story_nonce', 120, 60],
            'hw_arc_recap_save' => [true, 'login', 'hw_story_nonce', 30, 3600],
            'hw_arena_promote_to_story' => [true, 'login', 'hw_arena_nonce', 5, 3600],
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

        $mig = require $root . '/infra/migrations/0027-creative-moat.php';
        $this->assertIsCallable($mig['up'] ?? null);

        foreach (['HearthWriteShoutouts.php', 'HearthWriteBetaCircles.php'] as $mod) {
            $path = $root . '/wp-content/themes/kadence-child/PHP/studio/' . $mod;
            $lines = count(file($path) ?: []);
            $this->assertLessThanOrEqual(650, $lines, $mod . ' must stay <= 650 lines (actual: ' . $lines . ')');
            $src = (string) file_get_contents($path);
            $this->assertStringContainsString("check_ajax_referer('hw_story_nonce', 'nonce')", $src);
        }
    }

    public function test_shoutout_mutual_consent_self_swap_rejection_and_notifications(): void {
        self::require_module('HearthWriteShoutouts.php');

        $stories = [
            101 => (object) ['ID' => 101, 'post_type' => 'story', 'post_status' => 'publish', 'post_author' => 10],
            202 => (object) ['ID' => 202, 'post_type' => 'story', 'post_status' => 'publish', 'post_author' => 20],
            303 => (object) ['ID' => 303, 'post_type' => 'story', 'post_status' => 'draft', 'post_author' => 30],
        ];
        Functions\when('get_post')->alias(static fn($id) => $stories[(int) $id] ?? null);
        Functions\when('user_can')->justReturn(false);

        $notifications = [];
        Functions\when('hw_notifications_insert')->alias(static function (string $rk, string $type, int $sid, int $cid, array $payload) use (&$notifications): int {
            $notifications[] = ['reader_key' => $rk, 'type' => $type, 'story_id' => $sid, 'payload' => $payload];
            return count($notifications);
        });

        // Self-swap rejected immediately.
        $self = hw_shoutout_create_invite(10, 101, 101, 'Check this out!');
        $this->assertInstanceOf(WP_Error::class, $self);
        $this->assertSame('self_swap', $self->get_error_code());

        // Non-owner rejected.
        $unauth = hw_shoutout_create_invite(99, 101, 202, 'Pitch');
        $this->assertInstanceOf(WP_Error::class, $unauth);
        $this->assertSame('forbidden', $unauth->get_error_code());

        // Draft target rejected.
        $draft = hw_shoutout_create_invite(10, 101, 303, 'Pitch');
        $this->assertInstanceOf(WP_Error::class, $draft);
        $this->assertSame('invalid_target', $draft->get_error_code());

        // Valid invite sanitizes pitch (strips HTML, <= 180 chars) & emits invite notification.
        $stored_row = null;
        $wpdb = $this->makeFakeWpdb([
            'get_row' => static function () use (&$stored_row) {
                return $stored_row;
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $long_html_pitch = '<b>Loved</b> this <script>alert(1)</script>' . str_repeat('x', 220);
        $created = hw_shoutout_create_invite(10, 101, 202, $long_html_pitch, 'both');
        $this->assertIsArray($created);
        $this->assertSame('pending', $created['status']);
        $this->assertSame('both', $created['placement']);
        $this->assertLessThanOrEqual(180, strlen($created['pitch_line']));
        $this->assertStringNotContainsString('<script>', $created['pitch_line']);
        $this->assertStringNotContainsString('<b>', $created['pitch_line']);
        $this->assertCount(1, $notifications);
        $this->assertSame('user_20', $notifications[0]['reader_key']);
        $this->assertSame('shoutout_invite', $notifications[0]['type']);

        // Simulate stored pending row.
        $stored_row = [
            'id' => 1,
            'requester_story_id' => 101,
            'target_story_id' => 202,
            'requester_user_id' => 10,
            'target_user_id' => 20,
            'status' => 'pending',
        ];

        // Requester cannot self-accept an invite addressed to story 202.
        $bad_accept = hw_shoutout_respond_invite(10, 1, 'accept');
        $this->assertInstanceOf(WP_Error::class, $bad_accept);
        $this->assertSame('forbidden', $bad_accept->get_error_code());

        // Target owner accepts -> active + accepted notification to requester.
        $accepted = hw_shoutout_respond_invite(20, 1, 'accept');
        $this->assertIsArray($accepted);
        $this->assertSame('active', $accepted['status']);
        $this->assertNotEmpty($accepted['accepted_at']);
        $this->assertCount(2, $notifications);
        $this->assertSame('user_10', $notifications[1]['reader_key']);
        $this->assertSame('shoutout_accepted', $notifications[1]['type']);

        // Cannot re-answer an already active swap.
        $stored_row['status'] = 'active';
        $re_answer = hw_shoutout_respond_invite(20, 1, 'decline');
        $this->assertInstanceOf(WP_Error::class, $re_answer);
        $this->assertSame('invalid_state', $re_answer->get_error_code());

        // Either participant can end an active swap.
        $ended = hw_shoutout_end_swap(10, 1);
        $this->assertIsArray($ended);
        $this->assertSame('ended', $ended['status']);
        $this->assertNotEmpty($ended['ended_at']);
    }

    public function test_shoutout_hmac_click_ch1_start_attribution_and_clay_card(): void {
        self::require_module('HearthWriteShoutouts.php');

        $sig_ab = hw_shoutout_sign_params(42, 'ab');
        $this->assertSame(24, strlen($sig_ab));
        $this->assertTrue(hw_shoutout_verify_signature(42, 'ab', $sig_ab));
        $this->assertFalse(hw_shoutout_verify_signature(42, 'ba', $sig_ab));
        $this->assertFalse(hw_shoutout_verify_signature(43, 'ab', $sig_ab));
        $this->assertFalse(hw_shoutout_verify_signature(42, 'ab', 'deadbeefdeadbeefdeadbeef'));

        $url = hw_shoutout_build_signed_url('https://hearthwrite.test/story/beta-tale/', 42, 'ab');
        $this->assertStringContainsString('hw_so=42', $url);
        $this->assertStringContainsString('hw_so_dir=ab', $url);
        $this->assertStringContainsString('hw_so_sig=' . $sig_ab, $url);

        $wpdb = $this->makeFakeWpdb([
            'get_row' => static fn(): array => [
                'id' => 42,
                'requester_story_id' => 101,
                'target_story_id' => 202,
                'status' => 'active',
            ],
            'get_results' => static fn(): array => [[
                'id' => 42,
                'requester_story_id' => 101,
                'target_story_id' => 202,
                'pitch_line' => 'Slow-burn cozy fantasy <img src=x onerror=alert(1)>',
            ]],
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        // Invalid signature rejected.
        $bad_click = hw_shoutout_record_click(42, 'ab', '000000000000000000000000', 202);
        $this->assertFalse($bad_click['recorded']);
        $this->assertSame('invalid_signature', $bad_click['reason']);

        // Story mismatch rejected.
        $wrong_story = hw_shoutout_record_click(42, 'ab', $sig_ab, 999);
        $this->assertFalse($wrong_story['recorded']);
        $this->assertSame('story_mismatch', $wrong_story['reason']);

        // Valid click increments clicks_a_to_b and returns signed 7-day cookie.
        $good_click = hw_shoutout_record_click(42, 'ab', $sig_ab, 202);
        $this->assertTrue($good_click['recorded']);
        $cookie = (string) ($good_click['cookie_value'] ?? '');
        $parsed = hw_shoutout_parse_cookie($cookie);
        $this->assertNotNull($parsed);
        $this->assertSame(42, $parsed['shoutout_id']);
        $this->assertSame('ab', $parsed['dir']);
        $this->assertSame(202, $parsed['target_story_id']);
        $this->assertNull(hw_shoutout_parse_cookie($cookie . 'tamper'));
        $this->assertStringContainsString('clicks_a_to_b = clicks_a_to_b + 1', implode("\n", $wpdb->queries));

        // Chapter 1 start attribution increments once and deduplicates on reload.
        Functions\when('get_post_meta')->alias(static fn(int $cid, string $key) => ($key === 'chapter_number' && $cid === 501) ? 1 : 2);

        $ch2 = hw_shoutout_record_ch1_start(202, 502, $cookie);
        $this->assertFalse($ch2['recorded']);
        $this->assertSame('not_chapter_one', $ch2['reason']);

        $ch1 = hw_shoutout_record_ch1_start(202, 501, $cookie);
        $this->assertTrue($ch1['recorded']);
        $this->assertStringContainsString('ch1_starts_a_to_b = ch1_starts_a_to_b + 1', implode("\n", $wpdb->queries));

        $dup = hw_shoutout_record_ch1_start(202, 501, $cookie, (string) $ch1['seen_cookie']);
        $this->assertFalse($dup['recorded']);
        $this->assertSame('already_counted', $dup['reason']);

        // Clay card renders escaped HTML with "Author recommends" and zero inline hex/style.
        Functions\when('get_post_status')->justReturn('publish');
        Functions\when('get_permalink')->justReturn('https://hearthwrite.test/story/partner/');
        Functions\when('get_the_title')->justReturn('Partner Chronicle');
        Functions\when('get_post_field')->justReturn(20);
        Functions\when('get_the_author_meta')->justReturn('Elena Vance');
        Functions\when('get_the_post_thumbnail_url')->justReturn('https://hearthwrite.test/cover.webp');

        $html = hw_shoutout_render_card_html(101, 'chapter_footer');
        $this->assertStringContainsString('hw-shoutout-card', $html);
        $this->assertStringContainsString('Author recommends', $html);
        $this->assertStringContainsString('Partner Chronicle', $html);
        $this->assertStringContainsString('hw_so=42', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('style=', $html);
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $html);
    }

    public function test_beta_circles_crud_redline_alter_sharing_resolution_and_credit_footer(): void {
        self::require_module('HearthWriteBetaCircles.php');

        $stories = [
            101 => (object) ['ID' => 101, 'post_type' => 'story', 'post_status' => 'publish', 'post_author' => 10],
            501 => (object) ['ID' => 501, 'post_type' => 'chapter', 'post_status' => 'draft', 'post_author' => 10],
        ];
        $users = [
            31 => (object) ['ID' => 31, 'user_login' => 'mira', 'display_name' => 'Mira Thorne'],
            32 => (object) ['ID' => 32, 'user_login' => 'devon', 'display_name' => 'Devon Ash'],
        ];
        Functions\when('get_post')->alias(static fn($id) => $stories[(int) $id] ?? null);
        Functions\when('get_post_meta')->alias(static fn(int $id, string $key) => ($id === 501 && $key === 'story') ? 101 : '');
        Functions\when('user_can')->justReturn(false);
        Functions\when('get_user_by')->alias(static function (string $field, $val) use ($users) {
            foreach ($users as $u) {
                if (($field === 'id' && $u->ID === (int) $val) || ($field === 'login' && $u->user_login === (string) $val)) {
                    return $u;
                }
            }
            return false;
        });
        Functions\when('get_userdata')->alias(static fn(int $uid) => $users[$uid] ?? false);
        Functions\when('get_the_title')->alias(static fn(int $id) => $id === 101 ? 'Hearth Chronicles' : 'Chapter 1 Draft');

        // 1. Safe SHOW COLUMNS guard before ALTER TABLE on hw_beta_notes.
        $alter_wpdb = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) {
                if (str_starts_with($sql, 'SHOW TABLES LIKE')) {
                    return 'wp_hw_beta_notes';
                }
                if (str_contains($sql, "LIKE 'note_kind'")) {
                    return 'note_kind'; // Already exists — must NOT alter.
                }
                return null;
            },
        ]);
        $GLOBALS['wpdb'] = $alter_wpdb;
        $added = hw_beta_circles_ensure_redline_columns();
        $this->assertSame(['suggested_text', 'resolution_state'], $added);

        // 2. Circle CRUD (create + add by user_id and login + credit_opt_in + remove).
        $circle_wpdb = $this->makeFakeWpdb([
            'get_results' => static fn(string $sql): array => str_contains($sql, 'wp_hw_beta_circle_members')
                ? [
                    ['id' => 1, 'circle_id' => 1, 'story_id' => 101, 'user_id' => 31, 'credit_opt_in' => 1, 'added_at' => '2027-01-02 12:00:00'],
                    ['id' => 2, 'circle_id' => 1, 'story_id' => 101, 'user_id' => 32, 'credit_opt_in' => 0, 'added_at' => '2027-01-02 12:00:00'],
                ]
                : [],
        ]);
        $GLOBALS['wpdb'] = $circle_wpdb;

        $unauth = hw_beta_circle_save_data(99, 101, ['name' => 'Alpha']);
        $this->assertInstanceOf(WP_Error::class, $unauth);
        $this->assertSame('forbidden', $unauth->get_error_code());

        $saved = hw_beta_circle_save_data(10, 101, [
            'name' => 'Core Beta Squad',
            'add_members' => [
                ['user_id' => 31, 'credit_opt_in' => true],
                ['login' => 'devon', 'credit_opt_in' => false],
            ],
            'remove_user_ids' => [44],
        ]);
        $this->assertIsArray($saved);
        $this->assertSame('Core Beta Squad', $saved['name']);
        $this->assertCount(2, $saved['members']);
        $this->assertCount(1, $circle_wpdb->deletes);
        $this->assertSame(['circle_id' => 1, 'user_id' => 44], $circle_wpdb->deletes[0]['where']);

        // 3. Circle share mints /beta/{token}/ links & emits beta_draft_shared notifications.
        $shared_notifs = [];
        Functions\when('hw_beta_link_create')->alias(static fn(int $aid, int $sid, int $cid, array $opts): array => [
            'id' => 700,
            'url' => 'https://hearthwrite.test/beta/abcdef0123456789abcdef0123456789/',
            'expires_at' => '2027-01-16 12:00:00',
        ]);
        Functions\when('hw_notifications_insert')->alias(static function (string $rk, string $type, int $sid, int $cid, array $payload) use (&$shared_notifs): int {
            $shared_notifs[] = ['reader_key' => $rk, 'type' => $type, 'story_id' => $sid, 'chapter_id' => $cid, 'payload' => $payload];
            return count($shared_notifs);
        });

        $share_wpdb = $this->makeFakeWpdb([
            'get_row' => static fn(): array => ['id' => 1, 'story_id' => 101, 'name' => 'Core Beta Squad'],
            'get_results' => static fn(): array => [
                ['id' => 1, 'circle_id' => 1, 'story_id' => 101, 'user_id' => 31, 'credit_opt_in' => 1, 'added_at' => '2027-01-02 12:00:00'],
                ['id' => 2, 'circle_id' => 1, 'story_id' => 101, 'user_id' => 32, 'credit_opt_in' => 0, 'added_at' => '2027-01-02 12:00:00'],
            ],
        ]);
        $GLOBALS['wpdb'] = $share_wpdb;

        $shared = hw_beta_circle_share_chapter(10, 1, 101, 501);
        $this->assertIsArray($shared);
        $this->assertSame(2, $shared['shared_count']);
        $this->assertStringContainsString('/beta/', $shared['shares'][0]['url']);
        $this->assertCount(2, $shared_notifs);
        $this->assertSame('beta_draft_shared', $shared_notifs[0]['type']);
        $this->assertSame('user_31', $shared_notifs[0]['reader_key']);

        // 4. Unified redline list includes note_kind/suggested_text/resolution_state + Jobs Board critique packets.
        $list_wpdb = $this->makeFakeWpdb([
            'get_results' => static function (string $sql): array {
                if (str_contains($sql, 'wp_hw_beta_notes')) {
                    return [[
                        'id' => 88,
                        'link_id' => 700,
                        'story_id' => 101,
                        'chapter_id' => 501,
                        'paragraph_index' => 3,
                        'paragraph_quote' => 'He stepped into the forge.',
                        'reviewer_user_id' => 31,
                        'reviewer_name' => 'Mira Thorne',
                        'note_text' => 'Tighten verb choice.',
                        'note_kind' => 'redline',
                        'suggested_text' => 'He strode into the forge.',
                        'resolution_state' => 'open',
                        'status' => 'open',
                        'created_at' => '2027-01-02 12:00:00',
                        'resolved_at' => null,
                    ]];
                }
                if (str_contains($sql, 'wp_hw_calling_claims')) {
                    return [[
                        'claim_id' => 901,
                        'calling_id' => 55,
                        'claimer_id' => 32,
                        'claim_status' => 'settled',
                        'evidence_json' => json_encode(['text' => 'Strong opening hook; tighten midpoint dialogue.']),
                        'settled_at' => '2027-01-02 11:00:00',
                        'updated_at' => '2027-01-02 11:00:00',
                        'template_key' => 'beta_read',
                        'title' => 'Ch. 1 Pacing Check',
                        'story_id' => 101,
                        'chapter_id' => 501,
                    ]];
                }
                return [];
            },
            'get_row' => static fn(): array => ['id' => 88, 'story_id' => 101, 'chapter_id' => 501],
        ]);
        $GLOBALS['wpdb'] = $list_wpdb;

        $redlines = hw_beta_redline_list_for_chapter(10, 101, 501);
        $this->assertIsArray($redlines);
        $this->assertCount(1, $redlines['notes']);
        $this->assertSame('redline', $redlines['notes'][0]['note_kind']);
        $this->assertSame('He strode into the forge.', $redlines['notes'][0]['suggested_text']);
        $this->assertSame('open', $redlines['notes'][0]['resolution_state']);
        $this->assertCount(1, $redlines['job_packets']);
        $this->assertSame('beta_read', $redlines['job_packets'][0]['template_key']);
        $this->assertSame('Strong opening hook; tighten midpoint dialogue.', $redlines['job_packets'][0]['summary_text']);

        // 5. Redline resolution validates state & capability.
        $bad_state = hw_beta_note_resolve_redline_state(10, 88, 'bogus');
        $this->assertInstanceOf(WP_Error::class, $bad_state);
        $this->assertSame('invalid_state', $bad_state->get_error_code());

        $bad_actor = hw_beta_note_resolve_redline_state(99, 88, 'accepted');
        $this->assertInstanceOf(WP_Error::class, $bad_actor);
        $this->assertSame('forbidden', $bad_actor->get_error_code());

        $resolved = hw_beta_note_resolve_redline_state(10, 88, 'accepted');
        $this->assertIsArray($resolved);
        $this->assertSame('accepted', $resolved['resolution_state']);
        $this->assertSame('resolved', $resolved['status']);

        // 6. Credit footer renders opted-in names and returns '' when empty.
        $GLOBALS['wpdb'] = $this->makeFakeWpdb(['get_col' => static fn(): array => [31]]);
        $footer = hw_beta_circle_credit_footer_html(101);
        $this->assertStringContainsString('hw-beta-credits', $footer);
        $this->assertStringContainsString('Mira Thorne', $footer);
        $this->assertStringNotContainsString('style=', $footer);

        $GLOBALS['wpdb'] = $this->makeFakeWpdb(['get_col' => static fn(): array => []]);
        $this->assertSame('', hw_beta_circle_credit_footer_html(101));
    }

    public function test_hard_discovery_quarantine_and_gam_firewall_isolation(): void {
        $root = dirname(__DIR__, 2);
        $files = [
            $root . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteShoutouts.php',
            $root . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteBetaCircles.php',
        ];
        $forbidden = [
            'hw_tracking_recalc_discovery',
            'hw_momentum_score',
            'hw_calculate_story_metrics',
            'hw_reader_xp',
            'hw_author_xp',
            'hw_reader_tier_slug',
            'hw_author_tier_slug',
            'hw_user_badges',
            'hw_streaks',
            'hw_gam_award(',
            'hw_lds_evidence',
        ];
        foreach ($files as $file) {
            $src = (string) file_get_contents($file);
            foreach ($forbidden as $token) {
                $this->assertStringNotContainsString($token, $src, basename($file) . ' must stay quarantined from ' . $token);
            }
        }
    }
}
