<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

if (!class_exists('WP_Error')) {
    class WP_Error {
        public string $code;
        public string $message;
        public function __construct($code = '', $message = '') {
            $this->code = (string) $code;
            $this->message = (string) $message;
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
    }
}

/**
 * Pure-unit test suite for System 9: Weekly Prompts.
 */
final class WeeklyPromptsTest extends HearthwriteUnitTestCase {

    private static bool $modules_loaded = false;
    private ?string $prev_request_uri = null;
    private ?string $prev_request_action = null;

    protected function set_up() {
        parent::set_up();
        $this->prev_request_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : null;
        $this->prev_request_action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : null;
        unset($_SERVER['REQUEST_URI'], $_REQUEST['action']);
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }
        if (!defined('HOUR_IN_SECONDS')) {
            define('HOUR_IN_SECONDS', 3600);
        }
        if (!defined('WEEK_IN_SECONDS')) {
            define('WEEK_IN_SECONDS', 604800);
        }
        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }

        Functions\when('__')->returnArg(1);
        Functions\when('esc_html')->returnArg(1);
        Functions\when('esc_url')->returnArg(1);
        Functions\when('esc_attr')->returnArg(1);
        Functions\when('absint')->alias(static function ($v): int {
            return abs((int) $v);
        });
        Functions\when('sanitize_key')->alias(static function ($s): string {
            return strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $s));
        });
        Functions\when('sanitize_text_field')->alias(static function ($s): string {
            return trim(strip_tags((string) $s));
        });
        Functions\when('wp_strip_all_tags')->alias(static function ($s): string {
            return trim(strip_tags((string) $s));
        });
        Functions\when('wp_kses_post')->alias(static function ($s): string {
            return strip_tags((string) $s, '<p><br><strong><em><hr><a>');
        });
        Functions\when('wpautop')->alias(static function ($s): string {
            return '<p>' . trim((string) $s) . '</p>';
        });
        Functions\when('wp_json_encode')->alias(static function ($v) {
            return json_encode($v);
        });
        Functions\when('is_wp_error')->alias(static function ($thing): bool {
            return $thing instanceof WP_Error;
        });
        Functions\when('is_admin')->justReturn(false);
        Functions\when('wp_doing_ajax')->justReturn(false);
        Functions\when('home_url')->alias(static function ($path = ''): string {
            return 'https://hearthwrite.test/' . ltrim((string) $path, '/');
        });
        Functions\when('add_query_arg')->alias(static function ($a, $b = '', $c = ''): string {
            if (is_array($a)) {
                $url = (string) $b;
                $sep = strpos($url, '?') !== false ? '&' : '?';
                return $url . $sep . http_build_query($a);
            }
            $url = (string) $c;
            $sep = strpos($url, '?') !== false ? '&' : '?';
            return $url . $sep . rawurlencode((string) $a) . '=' . rawurlencode((string) $b);
        });
        Functions\when('wp_unslash')->returnArg(1);
        Functions\when('hw_author_dashboard_panel_url')->alias(static function ($panel = '', $extra = []): string {
            $url = 'https://hearthwrite.test/studio/?hw_dashboard=' . rawurlencode((string) $panel);
            if (is_array($extra) && $extra) {
                $url .= '&' . http_build_query($extra);
            }
            return $url;
        });
        Functions\when('hw_table_name')->alias(static function ($name): string {
            return 'wp_' . (string) $name;
        });
        Functions\when('hw_community_table')->alias(static function ($name): string {
            return 'wp_' . (string) $name;
        });

        if (!self::$modules_loaded) {
            self::require_module('HearthWriteArena.php');
            self::require_module('HearthWriteArenaAjax.php');
            self::$modules_loaded = true;
        }
    }

    protected function tear_down() {
        unset($GLOBALS['wpdb']);
        if ($this->prev_request_uri !== null) {
            $_SERVER['REQUEST_URI'] = $this->prev_request_uri;
        } else {
            unset($_SERVER['REQUEST_URI']);
        }
        if ($this->prev_request_action !== null) {
            $_REQUEST['action'] = $this->prev_request_action;
        } else {
            unset($_REQUEST['action']);
        }
        parent::tear_down();
    }

    public function test_security_capabilities_and_no_edit_posts_leak(): void {
        $base = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/content/';
        $adminSrc = (string) file_get_contents($base . 'HearthWriteArenaAdmin.php');
        $ajaxSrc = (string) file_get_contents($base . 'HearthWriteArenaAjax.php');

        $this->assertStringNotContainsString("'edit_posts'", $adminSrc);
        $this->assertStringNotContainsString("'edit_posts'", $ajaxSrc);
        $this->assertStringContainsString("'edit_others_posts'", $adminSrc);
        $this->assertStringContainsString("current_user_can('edit_others_posts')", $ajaxSrc);
    }

    public function test_ugc_ban_blocks_weekly_prompt_submissions(): void {
        Functions\when('hw_moderation_user_is_ugc_banned')->alias(static function ($uid): bool {
            return (int) $uid === 77;
        });

        $banned = hw_arena_user_can_submit(77);
        $this->assertFalse($banned['ok']);
        $this->assertNotSame('', $banned['message']);

        $ok = hw_arena_user_can_submit(42);
        $this->assertTrue($ok['ok']);
    }

    public function test_report_submission_fans_into_unified_moderation_queue(): void {
        $captured = null;
        Functions\when('current_time')->alias(static function ($type = 'mysql') {
            return $type === 'timestamp' ? strtotime('2026-12-28 12:00:00') : '2026-12-28 12:00:00';
        });
        Functions\when('get_post')->justReturn((object) ['ID' => 11, 'post_title' => 'Test Prompt']);
        Functions\when('get_the_title')->justReturn('Test Prompt');
        Functions\when('hw_moderation_report_create')->alias(static function (...$args) use (&$captured) {
            $captured = $args;
            return ['ok' => true, 'queue_id' => 901, 'message' => ''];
        });

        $GLOBALS['wpdb'] = new class {
            public int $insert_id = 55;
            public function prepare($sql, ...$args) { return $sql; }
            public function get_row($sql, $output = ARRAY_A) {
                return [
                    'id' => 301,
                    'prompt_id' => 11,
                    'user_id' => 9,
                    'title' => 'Suspect Entry',
                    'content' => 'Spammy body text here.',
                    'status' => 'published',
                ];
            }
            public function get_var($sql) { return 0; }
            public function insert($table, $data, $fmt = null) { return 1; }
        };

        $report_id = hw_arena_report_submission(301, 22, 'Spam or self-promotion');
        $this->assertSame(55, $report_id);
        $this->assertIsArray($captured);
        $this->assertSame(22, $captured[0]);
        $this->assertSame('prompt_submission', $captured[1]);
        $this->assertSame('prompt_submission:301', $captured[2]);
        $this->assertSame('Spam or self-promotion', $captured[3]);
        $this->assertSame(9, $captured[5]['subject_user_id']);
        $this->assertSame(301, $captured[5]['submission_id']);
    }

    public function test_home_card_cache_invalidates_v5_transient(): void {
        $deleted = [];
        Functions\when('delete_transient')->alias(static function ($key) use (&$deleted): bool {
            $deleted[] = (string) $key;
            return true;
        });

        hw_arena_bust_home_card_cache();
        $this->assertContains('hw_arena_home_card_v5', $deleted);

        // Verify Data and Admin modules no longer contain stale bare deletes.
        $base = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/content/';
        foreach (['HearthWriteArenaData.php', 'HearthWriteArenaAdmin.php', 'HearthWriteArena.php'] as $f) {
            $src = (string) file_get_contents($base . $f);
            $this->assertStringContainsString('hw_arena_home_card_v5', $src, $f . ' must invalidate v5 cache key');
        }
    }

    public function test_xp_grants_use_author_track_and_lifetime_placement_without_cap_clip(): void {
        $awards = [];
        $notifications = [];
        Functions\when('get_option')->justReturn([]);
        Functions\when('get_post_meta')->alias(static function ($pid, $key) {
            if ($key === 'hw_prompt_points_enabled') {
                return '1';
            }
            if ($key === 'hw_prompt_status') {
                return 'closed';
            }
            return '';
        });
        Functions\when('current_time')->alias(static function ($type = 'mysql') {
            return $type === 'timestamp' ? strtotime('2026-12-28 12:00:00') : '2026-12-28 12:00:00';
        });
        Functions\when('hw_gam_award')->alias(static function ($uid, $track, $reason, $ref, $opts = []) use (&$awards): array {
            $awards[] = compact('uid', 'track', 'reason', 'ref', 'opts');
            return ['ok' => true, 'granted' => (int) ($opts['amount'] ?? 0)];
        });
        Functions\when('hw_notifications_insert')->alias(static function ($rk, $type, $a, $b, $payload) use (&$notifications) {
            $notifications[] = compact('rk', 'type', 'payload');
        });
        Functions\when('hw_progression_award_badge')->justReturn(true);
        Functions\when('hw_progression_evaluate_families')->justReturn([]);
        Functions\when('get_user_meta')->justReturn('');
        Functions\when('update_user_meta')->justReturn(true);

        $GLOBALS['wpdb'] = new class {
            public function prepare($sql, ...$args) { return $sql; }
            public function insert($t, $d, $f = null) { return 1; }
            public function update($t, $d, $w, $f = null, $wf = null) { return 1; }
            public function query($sql) { return 1; }
            public function get_var($sql) { return 5; }
        };

        // 1. Prompt submit -> author track, prompt_submit
        hw_arena_progress_on_submit(10, 101, 5);
        $this->assertSame('author', $awards[0]['track']);
        $this->assertSame('prompt_submit', $awards[0]['reason']);
        $this->assertSame(40, $awards[0]['opts']['amount']);

        // 2. Prompt vote -> reader prompt_vote + author lifetime prompt_votes_received + entry deep-link
        hw_arena_progress_on_vote(10, 101, 9, 5);
        $this->assertSame('reader', $awards[1]['track']);
        $this->assertSame('prompt_vote', $awards[1]['reason']);
        $this->assertSame('author', $awards[2]['track']);
        $this->assertSame('prompt_votes_received', $awards[2]['reason']);
        $this->assertSame('lifetime', $awards[2]['opts']['class']);
        $this->assertSame('arena_vote_received', $notifications[0]['type']);
        $this->assertStringContainsString('hw_arena_entry=101', $notifications[0]['payload']['url']);

        // 3. 1st place placement -> full 200 XP on author track, lifetime class, deep-linked
        hw_arena_progress_on_prompt_close(10, [
            ['rank' => 1, 'user_id' => 5, 'submission_id' => 101, 'vote_count' => 18],
        ]);
        $placement = $awards[3];
        $this->assertSame('author', $placement['track']);
        $this->assertSame('prompt_placement', $placement['reason']);
        $this->assertSame(200, $placement['opts']['amount']);
        $this->assertSame('lifetime', $placement['opts']['class']);

        $placeNotif = $notifications[1];
        $this->assertSame('arena_placement', $placeNotif['type']);
        $this->assertStringContainsString('hw_arena_entry=101', $placeNotif['payload']['url']);
    }

    public function test_leaderboards_honor_opt_out_meta(): void {
        Functions\when('get_user_meta')->alias(static function ($uid, $key) {
            if ($key === 'hw_leaderboard_opt_out' && (int) $uid === 2) {
                return '1';
            }
            return '';
        });
        Functions\when('get_userdata')->alias(static function ($uid) {
            return (object) ['ID' => $uid, 'display_name' => 'Writer ' . $uid];
        });
        Functions\when('hw_profile_url_for_user')->alias(static function ($uid): string {
            return 'https://hearthwrite.test/profile/?user=' . $uid;
        });

        $GLOBALS['wpdb'] = new class {
            public function prepare($sql, ...$args) { return $sql; }
            public function get_results($sql, $output = ARRAY_A) {
                return [
                    ['user_id' => 1, 'vote_total' => 40, 'response_count' => 4],
                    ['user_id' => 2, 'vote_total' => 35, 'response_count' => 3],
                    ['user_id' => 3, 'vote_total' => 20, 'response_count' => 2],
                ];
            }
        };

        $rows = hw_arena_build_alltime_leaderboard(10);
        $this->assertCount(2, $rows);
        $this->assertSame([1, 3], array_column($rows, 'user_id'));
        $this->assertSame([1, 2], array_column($rows, 'rank'));
    }

    public function test_fair_shuffle_surfaces_low_vote_entries_deterministically(): void {
        $seedA = hw_arena_fair_shuffle_seed(55, 10);
        $seedA2 = hw_arena_fair_shuffle_seed(55, 10);
        $seedB = hw_arena_fair_shuffle_seed(55, 11);

        $this->assertSame($seedA, $seedA2);
        $this->assertNotSame($seedA, $seedB);

        $entries = [
            ['id' => 1, 'vote_count' => 12],
            ['id' => 2, 'vote_count' => 0],
            ['id' => 3, 'vote_count' => 3],
            ['id' => 4, 'vote_count' => 0],
            ['id' => 5, 'vote_count' => 0],
        ];
        $sorted = hw_arena_fair_sort_entries($entries, $seedA);
        // Zero-vote entries always surface before 3-vote and 12-vote entries.
        $this->assertSame([0, 0, 0, 3, 12], array_column($sorted, 'vote_count'));
        // Deterministic repeat call produces identical tie-break order.
        $this->assertSame($sorted, hw_arena_fair_sort_entries($entries, $seedA));
    }

    public function test_hydrate_comment_counts_runs_single_batched_query(): void {
        $db = new class {
            public int $queries = 0;
            public function prepare($sql, ...$args) { return $sql; }
            public function get_var($sql) { return 'wp_hw_community_topics'; }
            public function get_results($sql, $output = ARRAY_A) {
                $this->queries++;
                return [
                    ['scope_id' => 10, 'c' => 4],
                    ['scope_id' => 12, 'c' => 7],
                ];
            }
        };
        $GLOBALS['wpdb'] = $db;

        $hydrated = hw_arena_hydrate_comment_counts([
            ['id' => 10, 'title' => 'A'],
            ['id' => 11, 'title' => 'B'],
            ['id' => 12, 'title' => 'C'],
        ]);

        $this->assertSame(1, $db->queries);
        $this->assertSame(4, $hydrated[0]['comment_count']);
        $this->assertSame(0, $hydrated[1]['comment_count']);
        $this->assertSame(7, $hydrated[2]['comment_count']);
    }

    public function test_expand_to_serial_creates_draft_story_chapter1_and_is_idempotent(): void {
        $posts = [];
        $meta = [];
        $nextId = 500;
        $updatedSub = null;

        Functions\when('hw_moderation_user_is_ugc_banned')->justReturn(false);
        Functions\when('current_time')->alias(static function ($type = 'mysql') {
            return $type === 'timestamp' ? strtotime('2026-12-28 12:00:00') : '2026-12-28 12:00:00';
        });
        Functions\when('get_option')->justReturn('1');
        Functions\when('wp_insert_post')->alias(static function (array $args) use (&$posts, &$nextId): int {
            $id = $nextId++;
            $posts[$id] = $args;
            return $id;
        });
        Functions\when('update_post_meta')->alias(static function ($id, $k, $v) use (&$meta): bool {
            $meta[$id][$k] = $v;
            return true;
        });
        Functions\when('get_post_meta')->alias(static function ($id, $k) use (&$meta) {
            return $meta[$id][$k] ?? '';
        });
        Functions\when('get_post_type')->alias(static function ($id) use (&$posts): string {
            return (string) ($posts[$id]['post_type'] ?? '');
        });
        Functions\when('get_post_status')->alias(static function ($id) use (&$posts): string {
            return (string) ($posts[$id]['post_status'] ?? '');
        });

        $GLOBALS['wpdb'] = new class($updatedSub) {
            public $updated;
            public int $linked = 0;
            public function __construct(&$ref) { $this->updated = &$ref; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_row($sql, $output = ARRAY_A) {
                return [
                    'id' => 88,
                    'prompt_id' => 14,
                    'user_id' => 7,
                    'title' => 'Lanterns Over Oakhaven',
                    'content' => "The **harbor** grew quiet.\n\n***\n\n*She stepped aboard.*",
                    'status' => 'published',
                    'word_count' => 7,
                    'linked_story_id' => $this->linked,
                    'content_warnings' => 'dark_themes',
                ];
            }
            public function update($table, $data, $where, $fmt = null, $wfmt = null) {
                $this->updated = $data;
                if (isset($data['linked_story_id'])) {
                    $this->linked = (int) $data['linked_story_id'];
                }
                return 1;
            }
        };

        $res = hw_arena_expand_submission_to_serial(88, 7);
        $this->assertIsArray($res);
        $this->assertFalse($res['existing']);
        $this->assertSame(500, $res['story_id']);
        $this->assertSame(501, $res['chapter_id']);
        $this->assertStringContainsString('hw_dashboard=manage', $res['redirect']);
        $this->assertStringContainsString('story_id=500', $res['redirect']);
        $this->assertSame('story', $posts[500]['post_type']);
        $this->assertSame('draft', $posts[500]['post_status']);
        $this->assertSame('chapter', $posts[501]['post_type']);
        $this->assertSame(500, $meta[501]['story']);
        $this->assertSame(14, $meta[500]['hw_born_from_prompt_id']);
        $this->assertSame(88, $meta[500]['hw_born_from_submission_id']);
        $this->assertSame(500, $updatedSub['linked_story_id']);

        // Second call returns existing expanded story idempotently without creating another.
        $repeat = hw_arena_expand_submission_to_serial(88, 7);
        $this->assertTrue($repeat['existing']);
        $this->assertSame(500, $repeat['story_id']);
        $this->assertCount(2, $posts);

        // Born-from-prompt badge renders link to entry with prompt number
        $badge = hw_arena_born_from_prompt_badge_html(500);
        $this->assertStringContainsString('Born from Weekly Prompt #', $badge);
        $this->assertStringContainsString('hw_arena_entry=88', $badge);
    }

    public function test_withdraw_submission_removes_votes_and_busts_caches(): void {
        $deletedVotes = [];
        $updatedSub = null;
        $busted = [];

        Functions\when('current_time')->justReturn('2026-12-28 12:00:00');
        Functions\when('get_post_meta')->alias(static function ($pid, $k) {
            return $k === 'hw_prompt_status' ? 'active' : '';
        });
        Functions\when('update_post_meta')->justReturn(true);
        Functions\when('delete_transient')->alias(static function ($k) use (&$busted): bool {
            $busted[] = (string) $k;
            return true;
        });

        $GLOBALS['wpdb'] = new class($deletedVotes, $updatedSub) {
            public $dv;
            public $us;
            public function __construct(&$dv, &$us) { $this->dv = &$dv; $this->us = &$us; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_row($sql, $output = ARRAY_A) {
                return ['id' => 70, 'prompt_id' => 12, 'user_id' => 8, 'status' => 'published'];
            }
            public function delete($table, $where, $fmt = null) {
                $this->dv[] = [$table, $where];
                return 1;
            }
            public function update($table, $data, $where, $fmt = null, $wfmt = null) {
                if (isset($data['status'])) {
                    $this->us = $data;
                }
                return 1;
            }
            public function get_var($sql) { return 12; }
        };

        $ok = hw_arena_withdraw_submission(70, 8);
        $this->assertTrue($ok);
        $this->assertSame('withdrawn', $updatedSub['status']);
        $this->assertNotEmpty($deletedVotes);
        $this->assertContains('hw_arena_home_card_v5', $busted);
        $this->assertContains('hw_arena_lb_12', $busted);
        $this->assertContains('hw_arena_lb_alltime', $busted);

        // Non-owner cannot withdraw
        $err = hw_arena_withdraw_submission(70, 999);
        $this->assertInstanceOf(WP_Error::class, $err);
    }

    public function test_writer_formatting_warnings_and_15_min_grace_window(): void {
        Functions\when('get_option')->justReturn([]);

        $html = hw_arena_format_entry_html("Hello **world** and *stars*.\n\n***\n\n<script>alert(1)</script>Next.");
        $this->assertStringContainsString('<strong>world</strong>', $html);
        $this->assertStringContainsString('<em>stars</em>', $html);
        $this->assertStringContainsString('wp2-scene-break', $html);
        $this->assertStringNotContainsString('<script>', $html);

        $cw = hw_arena_sanitize_content_warnings(['violence', 'bogus_tag', 'spoilers', 'violence']);
        $this->assertSame(['violence', 'spoilers'], $cw);

        $subTs = strtotime('2026-12-28 12:00:00');
        $sub = ['status' => 'published', 'submitted_at' => '2026-12-28 12:00:00'];
        $within = hw_arena_can_edit_published($sub, 'active', $subTs + 600);
        $this->assertTrue($within['allowed']);
        $this->assertSame(300, $within['seconds_left']);

        $expired = hw_arena_can_edit_published($sub, 'active', $subTs + 901);
        $this->assertFalse($expired['allowed']);

        $closed = hw_arena_can_edit_published($sub, 'closed', $subTs + 60);
        $this->assertFalse($closed['allowed']);
    }

    public function test_batched_live_alerts_remove_300_cap_and_24h_draft_nudge_is_idempotent(): void {
        $transients = [];
        $scheduled = [];
        $notified = [];
        $claimed = [];

        Functions\when('get_transient')->alias(static function ($k) use (&$transients) {
            return $transients[$k] ?? false;
        });
        Functions\when('set_transient')->alias(static function ($k, $v) use (&$transients): bool {
            $transients[$k] = $v;
            return true;
        });
        Functions\when('delete_transient')->alias(static function ($k) use (&$transients): bool {
            unset($transients[$k]);
            return true;
        });
        Functions\when('wp_schedule_single_event')->alias(static function ($ts, $hook, $args) use (&$scheduled): bool {
            $scheduled[] = [$hook, $args];
            return true;
        });
        Functions\when('get_post')->justReturn((object) ['ID' => 33, 'post_title' => 'Winter Prompt']);
        Functions\when('get_the_title')->justReturn('Winter Prompt');
        Functions\when('hw_notifications_insert')->alias(static function ($rk, $type, $a, $b, $payload) use (&$notified) {
            $notified[] = [$rk, $type, $payload];
        });
        Functions\when('get_user_meta')->justReturn('');
        Functions\when('current_time')->alias(static function ($type) {
            return $type === 'timestamp' ? strtotime('2026-12-28 12:00:00') : '2026-12-28 12:00:00';
        });

        // 450 recipients -> first batch sends 200 and schedules offset 200 (no 300 cap!).
        $all = range(1, 450);
        $transients['hw_arena_live_queue_33'] = $all;
        $sent1 = hw_arena_dispatch_live_notify_batch(33, 0, 200);
        $this->assertSame(200, $sent1);
        $this->assertCount(1, $scheduled);
        $this->assertSame('hw_arena_notify_live_batch', $scheduled[0][0]);
        $this->assertSame([33, 200, 200], $scheduled[0][1]);

        $sent2 = hw_arena_dispatch_live_notify_batch(33, 200, 200);
        $this->assertSame(200, $sent2);
        $sent3 = hw_arena_dispatch_live_notify_batch(33, 400, 200);
        $this->assertSame(50, $sent3);
        $this->assertArrayNotHasKey('hw_arena_live_queue_33', $transients);

        // 24h draft deadline window check
        $now = strtotime('2026-12-28 12:00:00');
        $this->assertTrue(hw_arena_prompt_in_deadline_window('2026-12-29 06:00:00', $now));
        $this->assertFalse(hw_arena_prompt_in_deadline_window('2026-12-30 12:00:00', $now));
        $this->assertFalse(hw_arena_prompt_in_deadline_window('2026-12-28 11:00:00', $now));

        // Draft nudge idempotency
        Functions\when('get_posts')->justReturn([(object) ['ID' => 33, 'post_title' => 'Winter Prompt']]);
        Functions\when('get_post_meta')->alias(static function ($id, $k) {
            if ($k === 'hw_prompt_status') {
                return 'active';
            }
            if ($k === 'hw_prompt_ends_at') {
                return '2026-12-29 04:00:00';
            }
            return '';
        });
        $GLOBALS['wpdb'] = new class($claimed) {
            public $claimed;
            public function __construct(&$c) { $this->claimed = &$c; }
            public function prepare($sql, ...$args) { return $sql; }
            public function get_results($sql, $output = ARRAY_A) {
                return [['id' => 91, 'user_id' => 19, 'title' => 'My WIP']];
            }
            public function insert($t, $data, $f = null) {
                $k = $data['user_id'] . ':' . $data['event_key'] . ':' . $data['ref_key'];
                if (isset($this->claimed[$k])) {
                    return false;
                }
                $this->claimed[$k] = true;
                return 1;
            }
        };

        $this->assertSame(1, hw_arena_send_draft_deadline_nudges($now));
        $this->assertSame(0, hw_arena_send_draft_deadline_nudges($now));
    }

    public function test_52_prompt_rotation_bank_and_css_clay_token_hygiene(): void {
        $catalog = hw_arena_rotation_catalog();
        $this->assertCount(52, $catalog);
        $this->assertSame('The Last Message', $catalog[0]['title']);
        $this->assertSame('The Thing They Left Behind', $catalog[1]['title']);
        $this->assertSame('The Wrong Door', $catalog[51]['title']);
        $this->assertSame(1, hw_arena_rotation_next_index($catalog, 'The Last Message'));
        $this->assertSame(0, hw_arena_rotation_next_index($catalog, 'The Wrong Door'));

        $titles = array_column($catalog, 'title');
        $this->assertCount(52, array_unique($titles), 'All 52 prompt titles must be unique');
        foreach ($catalog as $row) {
            $this->assertNotSame('', trim((string) $row['content']));
            $this->assertNotSame('', trim((string) $row['theme']));
        }

        // CSS must have zero raw hex or rgba() literals
        $css = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/CSS/HearthWriteArena.css'
        );
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b|rgba?\(/', $css);

        // JS must not use window.prompt()
        $js = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/JS/HearthWriteArena.js'
        );
        $this->assertStringNotContainsString('window.prompt', $js);
        $this->assertStringContainsString('renderAlltimeLeaderboard', $js);
        $this->assertStringContainsString('showToast', $js);
    }
}
