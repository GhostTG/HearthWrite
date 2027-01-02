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
 * Unit tests for Wave 5A — Dark-Launched Communities v2 Expansion (Schema v29):
 * 1. Default flag-OFF: hw_communities_v2_expansion_enabled() === false, boot payload exposes
 *    features.communitiesV2 === false, all 7 AJAX handlers fail closed with 404 feature_disabled,
 *    onboarding matchmaker returns [] and render outputs exact 4 steps.
 * 2. Admin QA preview (?hw_comm_v2=1) enables ONLY for manage_options (never for non-admins).
 * 3. Flag-ON happy paths: Reading Clubs & spoiler-veil checkpoint unlock via hw_tracking_marks,
 *    Hearth Sprints lifecycle (lobby -> running -> debrief -> ended) & word delta clamp <= 15000,
 *    Schema v29 + migration 0029 + manifest + AJAX registry + <= 650 LOC, onboarding Step 5,
 *    and strict gam_firewall isolation.
 */
final class CommunitiesV2FlaggedTest extends HearthwriteUnitTestCase {

    private static bool $modules_loaded = false;

    protected function set_up(): void {
        parent::set_up();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }

        $_GET = [];
        $_POST = [];
        $_REQUEST = [];

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('wp_unslash')->alias(static fn($v) => $v);
        Functions\when('sanitize_text_field')->alias(static fn($s): string => trim(strip_tags((string) $s)));
        Functions\when('sanitize_textarea_field')->alias(static fn($s): string => trim(strip_tags((string) $s)));
        Functions\when('wp_strip_all_tags')->alias(static fn($s): string => trim(strip_tags((string) $s)));
        Functions\when('sanitize_key')->alias(static fn($k): string => strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $k)));
        Functions\when('sanitize_title')->alias(static function ($s): string {
            $s = strtolower(trim((string) $s));
            $s = (string) preg_replace('/[^a-z0-9]+/', '-', $s);
            return trim($s, '-');
        });
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('is_wp_error')->alias(static fn($v): bool => $v instanceof WP_Error);
        Functions\when('wp_trim_words')->alias(static fn(string $t): string => trim($t));
        Functions\when('wp_kses')->alias(static fn(string $html): string => $html);
        Functions\when('get_option')->alias(static fn(string $key, $default = false) => $default);
        Functions\when('number_format_i18n')->alias(static fn($n): string => number_format((float) $n));
        Functions\when('hw_now_mysql')->justReturn('2027-01-02 12:00:00');
        Functions\when('current_time')->alias(static fn(string $type = 'mysql') => $type === 'timestamp' ? strtotime('2027-01-02 12:00:00 UTC') : '2027-01-02 12:00:00');
        Functions\when('hw_table_name')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
        Functions\when('hw_social_v2_table')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
        Functions\when('hw_table_exists')->justReturn(true);
        Functions\when('rest_url')->alias(static fn(string $path = ''): string => 'https://hearthwrite.test/wp-json/' . ltrim($path, '/'));
        Functions\when('home_url')->alias(static fn(string $path = ''): string => 'https://hearthwrite.test' . $path);
        Functions\when('admin_url')->alias(static fn(string $path = ''): string => 'https://hearthwrite.test/wp-admin/' . ltrim($path, '/'));
        Functions\when('wp_login_url')->justReturn('https://hearthwrite.test/wp-login.php');
        Functions\when('wp_create_nonce')->justReturn('test-nonce-123');
        Functions\when('add_query_arg')->alias(static fn(string $k, string $v, string $url): string => $url . '?' . $k . '=' . $v);
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        Functions\when('add_shortcode')->justReturn(true);
        Functions\when('apply_filters')->alias(static fn(string $tag, $val) => $val);
        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('current_user_can')->justReturn(false);

        if (!self::$modules_loaded) {
            $php = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
            require_once $php . '/core/HearthWriteSchema.php';
            require_once $php . '/core/HearthWriteAjaxRegistry.php';
            require_once $php . '/manifest.php';
            require_once $php . '/social/HearthWriteSocialReact.php';
            require_once $php . '/social/HearthWriteSocialReadingClubs.php';
            require_once $php . '/social/HearthWriteSocialSprints.php';
            require_once $php . '/story-reader/HearthWriteReaderOnboardingData.php';
            require_once $php . '/story-reader/HearthWriteReaderOnboardingRender.php';
            self::$modules_loaded = true;
        }
    }

    protected function tear_down(): void {
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
        unset($GLOBALS['wpdb']);
        parent::tear_down();
    }

    /** @param array<string,callable> $handlers */
    private function makeFakeWpdb(array $handlers = []): object {
        return new class($handlers) {
            public string $prefix = 'wp_';
            public string $posts = 'wp_posts';
            public string $postmeta = 'wp_postmeta';
            public int $insert_id = 0;
            /** @var list<string> */
            public array $queries = [];
            /** @var list<array{table:string,data:array<string,mixed>}> */
            public array $inserts = [];
            /** @var list<array{table:string,data:array<string,mixed>,where:array<string,mixed>}> */
            public array $updates = [];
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
                    return "'" . str_replace("'", "\\'", (string) $val) . "'";
                }, $query);
            }

            /** @return mixed */
            public function get_var(string $sql) {
                $this->queries[] = $sql;
                return isset($this->handlers['get_var']) ? ($this->handlers['get_var'])($sql) : null;
            }

            /** @return mixed */
            public function get_row(string $sql, string $output = ARRAY_A) {
                $this->queries[] = $sql;
                return isset($this->handlers['get_row']) ? ($this->handlers['get_row'])($sql, $output) : null;
            }

            /** @return array<int,mixed> */
            public function get_results(string $sql, string $output = ARRAY_A): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_results']) ? (array) ($this->handlers['get_results'])($sql, $output) : [];
            }

            /** @return array<int,mixed> */
            public function get_col(string $sql): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_col']) ? (array) ($this->handlers['get_col'])($sql) : [];
            }

            /** @param array<string,mixed> $data @param mixed $format */
            public function insert(string $table, array $data, $format = null): int {
                $this->insert_id++;
                $this->inserts[] = ['table' => $table, 'data' => $data];
                return 1;
            }

            /** @param array<string,mixed> $data @param array<string,mixed> $where @param mixed $format @param mixed $where_format */
            public function update(string $table, array $data, array $where, $format = null, $where_format = null): int {
                $this->updates[] = ['table' => $table, 'data' => $data, 'where' => $where];
                return 1;
            }
        };
    }

    public function test_default_flag_off_boot_payload_ajax_fail_closed_and_onboarding_untouched(): void {
        $this->assertFalse(hw_communities_v2_expansion_enabled());

        $boot = hw_social_boot_common();
        $this->assertArrayHasKey('features', $boot);
        $this->assertSame(['communitiesV2' => false], $boot['features']);

        $captured = [];
        Functions\when('wp_send_json_error')->alias(static function ($data = null, $status_code = null) use (&$captured): void {
            $captured[] = ['data' => $data, 'status' => $status_code];
        });

        $handlers = [
            'hw_ajax_community_club_list',
            'hw_ajax_community_club_save',
            'hw_ajax_community_club_checkpoint_save',
            'hw_ajax_community_sprint_list',
            'hw_ajax_community_sprint_start',
            'hw_ajax_community_sprint_join',
            'hw_ajax_community_sprint_log',
        ];
        foreach ($handlers as $fn) {
            $fn();
        }

        $this->assertCount(7, $captured);
        foreach ($captured as $idx => $res) {
            $this->assertSame(404, $res['status'], 'Handler #' . $idx . ' must fail closed with 404 when OFF');
            $this->assertSame('feature_disabled', $res['data']['code'] ?? null);
        }

        // Onboarding matchmaker returns empty and Step 5 is completely absent when OFF.
        $this->assertSame([], hw_reader_onboarding_matched_communities(42, 3));
        $this->assertSame('', hw_reader_onboarding_step5_html(42, 5, '/library/', '/explore/', '/skip/', '/ajax', 'n'));

        Functions\when('hw_homepage_genre_entry_tiles')->justReturn([
            ['slug' => 'fantasy', 'name' => 'Fantasy', 'icon' => 'genre-fantasy'],
        ]);
        Functions\when('hw_profile_reader_genre_prefs')->justReturn(['fantasy']);
        Functions\when('taxonomy_exists')->justReturn(false);
        Functions\when('get_posts')->justReturn([]);
        Functions\when('get_transient')->justReturn(false);

        $wpdb = $this->makeFakeWpdb();
        $GLOBALS['wpdb'] = $wpdb;

        $html = hw_reader_onboarding_render(42, 1);
        $this->assertStringContainsString('Step <b>1</b> of 4', $html);
        $this->assertStringNotContainsString('data-hw-reader-onboard-step="5"', $html);
        $this->assertStringNotContainsString('data-step-sub-5', $html);
        $this->assertStringNotContainsString('Join a hall', $html);
        foreach ($wpdb->queries as $q) {
            $this->assertStringNotContainsString('hw_communities', $q, 'Flag-OFF onboarding must not query hw_communities');
        }
    }

    public function test_admin_qa_preview_flag_enables_for_manage_options_only(): void {
        $_GET['hw_comm_v2'] = '1';

        // Non-admin cannot unlock preview via query param.
        Functions\when('current_user_can')->justReturn(false);
        $this->assertFalse(hw_communities_v2_expansion_enabled());
        $this->assertFalse(hw_social_boot_common()['features']['communitiesV2']);

        // Admin with manage_options CAN preview via ?hw_comm_v2=1.
        Functions\when('current_user_can')->alias(static fn(string $cap): bool => $cap === 'manage_options');
        $this->assertTrue(hw_communities_v2_expansion_enabled());
        $this->assertTrue(hw_social_boot_common()['features']['communitiesV2']);

        // Admin passing ?hw_comm_v2=0 forces OFF.
        $_GET['hw_comm_v2'] = '0';
        $this->assertFalse(hw_communities_v2_expansion_enabled());
    }

    public function test_schema_v29_migration_manifest_registry_and_file_size_caps(): void {
        $this->assertGreaterThanOrEqual(29, (int) HW_SCHEMA_VERSION);

        $known = hw_schema_known_tables();
        foreach ([
            'hw_community_reading_clubs',
            'hw_community_club_checkpoints',
            'hw_community_sprints',
            'hw_community_sprint_entries',
        ] as $tbl) {
            $this->assertArrayHasKey($tbl, $known, 'Missing known table: ' . $tbl);
        }

        $installers = hw_schema_installers();
        $this->assertArrayHasKey('hw_social_reading_clubs_install', $installers);
        $this->assertTrue($installers['hw_social_reading_clubs_install']['lazy']);
        $this->assertArrayHasKey('hw_social_sprints_install', $installers);
        $this->assertTrue($installers['hw_social_sprints_install']['lazy']);

        $manifest = kchw_hw_php_manifest();
        $this->assertSame('social/HearthWriteSocialReadingClubs.php', $manifest['HearthWriteSocialReadingClubs.php'] ?? null);
        $this->assertSame('social/HearthWriteSocialSprints.php', $manifest['HearthWriteSocialSprints.php'] ?? null);

        hw_ajax_registry_flush_cache();
        $registry = hw_ajax_action_registry();
        $expected = [
            'hw_community_club_list' => ['mutating' => false, 'auth' => 'guest', 'limit' => 120, 'window' => 60],
            'hw_community_club_save' => ['mutating' => true, 'auth' => 'login', 'limit' => 20, 'window' => 3600],
            'hw_community_club_checkpoint_save' => ['mutating' => true, 'auth' => 'login', 'limit' => 40, 'window' => 3600],
            'hw_community_sprint_list' => ['mutating' => false, 'auth' => 'guest', 'limit' => 120, 'window' => 60],
            'hw_community_sprint_start' => ['mutating' => true, 'auth' => 'login', 'limit' => 15, 'window' => 3600],
            'hw_community_sprint_join' => ['mutating' => true, 'auth' => 'login', 'limit' => 60, 'window' => 60],
            'hw_community_sprint_log' => ['mutating' => true, 'auth' => 'login', 'limit' => 60, 'window' => 60],
        ];
        foreach ($expected as $action => $spec) {
            $this->assertArrayHasKey($action, $registry, 'Missing AJAX action: ' . $action);
            $this->assertSame($spec['mutating'], $registry[$action]['mutating']);
            $this->assertSame($spec['auth'], $registry[$action]['auth']);
            $this->assertSame('hw_story_nonce', $registry[$action]['nonce']);
            $this->assertSame($spec['limit'], $registry[$action]['limit']);
            $this->assertSame($spec['window'], $registry[$action]['window']);
        }

        $mig_file = dirname(__DIR__, 2) . '/infra/migrations/0029-communities-v2-expansion.php';
        $this->assertFileIsReadable($mig_file);
        $mig = require $mig_file;
        $this->assertIsArray($mig);
        $this->assertIsCallable($mig['up'] ?? null);

        $php = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/social';
        foreach (['HearthWriteSocialReadingClubs.php', 'HearthWriteSocialSprints.php'] as $file) {
            $lines = count(file($php . '/' . $file) ?: []);
            $this->assertLessThanOrEqual(650, $lines, $file . ' must stay <= 650 LOC');
        }
    }

    public function test_reading_club_save_and_checkpoint_spoiler_veil_progress_unlock(): void {
        Functions\when('apply_filters')->alias(static function (string $tag, $val) {
            return $tag === 'hw_communities_v2_expansion_enabled' ? true : $val;
        });
        $this->assertTrue(hw_communities_v2_expansion_enabled());

        // Rejects users without manage_events capability.
        Functions\when('hw_social_community_user_can')->alias(static fn(int $cid, int $uid, string $cap): bool => $uid === 7 && $cap === 'manage_events');
        $denied = hw_social_reading_club_save(10, 99, ['story_id' => 50, 'title' => 'Autumn Read']);
        $this->assertInstanceOf(WP_Error::class, $denied);
        $this->assertSame('forbidden', $denied->get_error_code());

        // Rejects non-published story.
        Functions\when('get_post')->alias(static function (int $id) {
            if ($id === 50) return (object) ['ID' => 50, 'post_type' => 'story', 'post_status' => 'publish'];
            if ($id === 51) return (object) ['ID' => 51, 'post_type' => 'story', 'post_status' => 'draft'];
            return null;
        });
        Functions\when('get_the_title')->justReturn('Lantern of Ash');
        Functions\when('get_permalink')->justReturn('https://hearthwrite.test/story/lantern-of-ash/');

        $draft_err = hw_social_reading_club_save(10, 7, ['story_id' => 51, 'title' => 'Draft Club']);
        $this->assertInstanceOf(WP_Error::class, $draft_err);
        $this->assertSame('invalid_story', $draft_err->get_error_code());

        // Creates club for authorized manager with published story.
        $wpdb = $this->makeFakeWpdb([
            'get_results' => static function (string $sql): array {
                if (str_contains($sql, 'hw_community_reading_clubs')) {
                    return [[
                        'id' => 1, 'community_id' => 10, 'story_id' => 50, 'creator_id' => 7,
                        'title' => 'Autumn Buddy Read', 'description' => 'Read together',
                        'status' => 'active', 'created_at' => '2027-01-01 00:00:00', 'updated_at' => '2027-01-01 00:00:00',
                    ]];
                }
                if (str_contains($sql, 'hw_community_club_checkpoints')) {
                    return [
                        ['id' => 11, 'club_id' => 1, 'community_id' => 10, 'title' => 'Chapters 1–2', 'prompt_body' => 'First impressions?', 'target_chapter_id' => 102, 'target_chapter_num' => 2, 'discussion_post_id' => 0, 'sort_order' => 1],
                        ['id' => 12, 'club_id' => 1, 'community_id' => 10, 'title' => 'Chapter 5 Twist', 'prompt_body' => 'Did you expect the betrayal?', 'target_chapter_id' => 105, 'target_chapter_num' => 5, 'discussion_post_id' => 0, 'sort_order' => 2],
                    ];
                }
                return [];
            },
            'get_col' => static function (string $sql): array {
                if (str_contains($sql, 'hw_tracking_marks')) {
                    return [101, 102, 103]; // Reader finished up to Chapter 3 (ID 103)
                }
                return [];
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $club = hw_social_reading_club_save(10, 7, ['story_id' => 50, 'title' => 'Autumn Buddy Read']);
        $this->assertIsArray($club);
        $this->assertSame(1, $club['id']);
        $this->assertSame(50, $club['story_id']);

        Functions\when('hw_story_get_chapter_meta_rows')->justReturn([
            ['ID' => 101], ['ID' => 102], ['ID' => 103], ['ID' => 104], ['ID' => 105],
        ]);
        $listed = hw_social_reading_clubs_list(10, 42, 20);
        $this->assertCount(1, $listed);
        $cps = $listed[0]['checkpoints'];
        $this->assertCount(2, $cps);
        $this->assertTrue($cps[0]['unlocked_by_progress'], 'Checkpoint ch 2 must be unlocked for reader at ch 3');
        $this->assertFalse($cps[1]['unlocked_by_progress'], 'Checkpoint ch 5 must remain veiled for reader at ch 3');
    }

    public function test_hearth_sprint_lifecycle_membership_and_word_delta_clamp(): void {
        $base = strtotime('2027-01-02 12:00:00 UTC');
        $sprint = [
            'status' => 'lobby',
            'starts_at' => gmdate('Y-m-d H:i:s', $base + 120),   // starts in 2m
            'ends_at' => gmdate('Y-m-d H:i:s', $base + 1320),    // 20m sprint ends at +22m
        ];
        $this->assertSame('lobby', hw_social_sprint_resolve_state($sprint, $base));
        $this->assertSame('running', hw_social_sprint_resolve_state($sprint, $base + 300));
        $this->assertSame('debrief', hw_social_sprint_resolve_state($sprint, $base + 1500)); // +3m after end (within 10m debrief)
        $this->assertSame('ended', hw_social_sprint_resolve_state($sprint, $base + 1921));   // >10m after end

        // Word-count delta math & clamp <= 15000.
        $this->assertSame(0, hw_social_sprint_compute_delta(1200, 900));
        $this->assertSame(750, hw_social_sprint_compute_delta(1000, 1750));
        $this->assertSame(15000, hw_social_sprint_compute_delta(100, 999999));

        // Membership + duration allowlist + log delta clamp.
        Functions\when('hw_social_membership_get')->alias(static function (int $cid, int $uid) {
            return ($cid === 10 && $uid === 7) ? ['community_id' => 10, 'user_id' => 7, 'status' => 'active'] : null;
        });

        $non_member = hw_social_sprint_start(10, 99, ['duration_minutes' => 20], $base);
        $this->assertInstanceOf(WP_Error::class, $non_member);
        $this->assertSame('forbidden', $non_member->get_error_code());

        $bad_dur = hw_social_sprint_start(10, 7, ['duration_minutes' => 45], $base);
        $this->assertInstanceOf(WP_Error::class, $bad_dur);
        $this->assertSame('invalid_duration', $bad_dur->get_error_code());

        $running_row = [
            'id' => 1, 'community_id' => 10, 'host_id' => 7, 'title' => '20-Minute Hearth Sprint',
            'duration_minutes' => 20, 'status' => 'running',
            'starts_at' => gmdate('Y-m-d H:i:s', $base),
            'ends_at' => gmdate('Y-m-d H:i:s', $base + 1200),
        ];
        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_row' => static function (string $sql) use ($running_row) {
                if (str_contains($sql, 'hw_community_sprints')) return $running_row;
                if (str_contains($sql, 'hw_community_sprint_entries') && str_contains($sql, 'COUNT(*)')) {
                    return ['participants' => 1, 'total_words' => 15000];
                }
                if (str_contains($sql, 'hw_community_sprint_entries')) {
                    return ['id' => 2, 'sprint_id' => 1, 'community_id' => 10, 'user_id' => 7, 'start_words' => 500, 'story_id' => 0];
                }
                return null;
            },
        ]);

        $started = hw_social_sprint_start(10, 7, ['duration_minutes' => 20, 'start_words' => 500], $base);
        $this->assertIsArray($started);
        $this->assertSame('running', $started['state']);
        $this->assertSame(20, $started['duration_minutes']);

        $logged = hw_social_sprint_log(1, 7, ['end_words' => 80000, 'note' => 'Finished chapter!'], $base + 1260);
        $this->assertIsArray($logged);
        $this->assertSame('debrief', $logged['state']);
        $this->assertSame(15000, $logged['words_written']);
    }

    public function test_flag_on_onboarding_matchmaker_and_step5_render(): void {
        Functions\when('apply_filters')->alias(static function (string $tag, $val) {
            return $tag === 'hw_communities_v2_expansion_enabled' ? true : $val;
        });
        Functions\when('hw_profile_reader_genre_prefs')->justReturn(['fantasy']);
        Functions\when('hw_homepage_genre_entry_tiles')->justReturn([
            ['slug' => 'fantasy', 'name' => 'Fantasy', 'icon' => 'genre-fantasy'],
        ]);
        Functions\when('taxonomy_exists')->justReturn(false);
        Functions\when('get_posts')->justReturn([]);
        Functions\when('get_transient')->justReturn(false);

        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_results' => static function (string $sql): array {
                if (str_contains($sql, 'hw_communities')) {
                    return [
                        ['id' => 1, 'slug' => 'romance-writers', 'name' => 'Romance Writers', 'description' => 'Love stories', 'category_key' => 'genres', 'member_count' => 80, 'settings' => '{"genre_slug":"romance"}', 'updated_at' => '2027-01-01 00:00:00'],
                        ['id' => 2, 'slug' => 'fantasy-writers', 'name' => 'Fantasy Writers', 'description' => 'Realms and magic', 'category_key' => 'genres', 'member_count' => 50, 'settings' => '{"genre_slug":"fantasy"}', 'updated_at' => '2027-01-02 00:00:00'],
                    ];
                }
                if (str_contains($sql, 'hw_community_prompts')) {
                    return [['community_id' => 2, 'n' => 2]];
                }
                if (str_contains($sql, 'hw_social_posts')) {
                    return [['community_id' => 2, 'last_at' => '2027-01-02 10:00:00']];
                }
                return [];
            },
            'get_col' => static fn(): array => [],
        ]);

        $matched = hw_reader_onboarding_matched_communities(42, 3);
        $this->assertCount(2, $matched);
        $this->assertSame('fantasy-writers', $matched[0]['slug']);
        $this->assertTrue($matched[0]['genre_matched']);
        $this->assertSame(2, $matched[0]['open_prompts']);

        $html = hw_reader_onboarding_render(42, 5);
        $this->assertStringContainsString('Step <b>5</b> of 5', $html);
        $this->assertStringContainsString('data-hw-reader-onboard-step="5"', $html);
        $this->assertStringContainsString('Join a hall', $html);
        $this->assertStringContainsString('Skip for now', $html);
        $this->assertStringContainsString('data-ajax-action="hw_social_community_join"', $html);
        $this->assertStringContainsString('Fantasy Writers', $html);
    }

    public function test_wave5a_modules_respect_gam_firewall_isolation(): void {
        $php = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        $files = [
            $php . '/social/HearthWriteSocialReadingClubs.php',
            $php . '/social/HearthWriteSocialSprints.php',
            $php . '/story-reader/HearthWriteReaderOnboardingData.php',
        ];
        $forbidden = [
            'hw_gam_',
            'hw_streaks',
            'hw_reader_xp',
            'hw_author_xp',
            'hw_reader_tier_slug',
            'hw_author_tier_slug',
            'hw_user_badges',
            'hw_lds_evidence',
        ];
        foreach ($files as $path) {
            $src = (string) file_get_contents($path);
            foreach ($forbidden as $token) {
                $this->assertStringNotContainsString($token, $src, basename($path) . ' must not reference ' . $token);
            }
        }
    }
}
