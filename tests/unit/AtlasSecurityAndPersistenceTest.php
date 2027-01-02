<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

if (!class_exists('WP_Error')) {
    class WP_Error {
        public string $code;
        public string $message;
        /** @var mixed */
        public $data = null;

        /** @param mixed $data */
        public function __construct($code = '', $message = '', $data = null) {
            $this->code = (string) $code;
            $this->message = (string) $message;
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

        /** @param mixed $data */
        public function add_data($data, $code = ''): void {
            $this->data = $data;
        }
    }
}

if (!class_exists('WP_Post')) {
    #[\AllowDynamicProperties]
    class WP_Post {
        public int $ID = 0;
        public string $post_type = 'story';
        public string $post_status = 'publish';
        public string $post_author = '1';
        public string $post_name = '';
        public string $post_content = '';
    }
}

if (!class_exists('WP_Query')) {
    class WP_Query {
        /** @var array<int,mixed> */
        public array $posts = [];
        public function __construct($args = []) {}
    }
}

final class AtlasSecurityAndPersistenceTest extends HearthwriteUnitTestCase {
    public static function setUpBeforeClass(): void {
        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }
        if (!function_exists('add_action')) {
            function add_action($hook, $cb, $prio = 10, $args = 1) {}
        }
        if (!function_exists('add_filter')) {
            function add_filter($hook, $cb, $prio = 10, $args = 1) {}
        }
        require_once __DIR__ . '/../../wp-content/themes/kadence-child/PHP/monetization/HearthWriteAtlasPacks.php';
        require_once __DIR__ . '/../../wp-content/themes/kadence-child/PHP/studio/HearthWriteStoryManagerMaps.php';
        require_once __DIR__ . '/../../wp-content/themes/kadence-child/PHP/story-reader/HearthWriteReaderAtlas.php';
    }

    protected function setUp(): void {
        parent::setUp();
        Functions\when('sanitize_key')->alias(static function ($k): string {
            return strtolower((string) preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $k));
        });
        Functions\when('sanitize_text_field')->alias(static function ($s): string {
            return trim(strip_tags((string) $s));
        });
        Functions\when('sanitize_textarea_field')->alias(static function ($s): string {
            return trim(strip_tags((string) $s));
        });
        Functions\when('sanitize_title')->alias(static function ($s): string {
            return strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', (string) $s), '-'));
        });
        Functions\when('wp_kses_post')->alias(static function ($s): string {
            return (string) $s;
        });
        Functions\when('wp_unslash')->alias(static function ($v) {
            return $v;
        });
        Functions\when('absint')->alias(static function ($n): int {
            return abs((int) $n);
        });
        Functions\when('esc_url_raw')->alias(static function ($u): string {
            return (string) $u;
        });
        Functions\when('esc_attr')->alias(static function ($s): string {
            return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        });
        Functions\when('esc_html')->alias(static function ($s): string {
            return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        });
        Functions\when('__')->alias(static function ($s): string {
            return (string) $s;
        });
        Functions\when('wp_json_encode')->alias(static function ($data, $flags = 0) {
            return json_encode($data, (int) $flags);
        });
        Functions\when('is_wp_error')->alias(static function ($thing): bool {
            return $thing instanceof WP_Error;
        });
        Functions\when('current_time')->justReturn('2027-01-01 00:00:00');
        Functions\when('home_url')->alias(static fn($p = ''): string => 'https://hearthwrite.test' . $p);
        Functions\when('hw_story_manager_table')->alias(static fn(string $s): string => 'wp_' . $s);
        Functions\when('hw_story_manager_entity_types')->justReturn(['map', 'map_marker', 'location', 'character', 'plot_thread', 'outline_item', 'timeline_event']);
        Functions\when('hw_story_manager_endpoint_belongs')->justReturn(true);
        Functions\when('hw_story_manager_conflict')->justReturn(true);
    }

    public function testMapEntitlementCheckEnforcedOnBothCreateAndUpdate(): void {
        global $wpdb;
        $prevWpdb = $wpdb ?? null;
        $existingRow = [
            'updated_at' => '2027-01-01 00:00:00',
            'entity_type' => 'map',
            'attrs' => json_encode(['map_setting' => 'fantasy', 'preset' => 'world']),
        ];
        $wpdb = new class($existingRow) {
            public string $prefix = 'wp_';
            /** @var array<string,mixed> */
            public $rowRef;
            /** @param array<string,mixed> $rowRef */
            public function __construct(&$rowRef) {
                $this->rowRef = &$rowRef;
            }
            public function prepare($query, ...$args): string {
                return (string) $query;
            }
            public function get_row($sql, $output = ARRAY_A) {
                return $this->rowRef;
            }
        };

        $ownedMeta = [];
        Functions\when('get_current_user_id')->justReturn(42);
        Functions\when('get_user_meta')->alias(static function () use (&$ownedMeta) {
            return $ownedMeta;
        });
        Functions\when('hw_user_has_author_premium')->justReturn(false);

        try {
            // 1. Create with locked setting fails with atlas_pack_locked
            $createLocked = hw_story_manager_prepare_entity(7, [
                'id' => 0,
                'entity_type' => 'map',
                'name' => 'Starport',
                'attrs' => ['map_setting' => 'scifi', 'preset' => 'city'],
            ]);
            $this->assertInstanceOf(WP_Error::class, $createLocked);
            $this->assertSame('atlas_pack_locked', $createLocked->get_error_code());

            // 2. Update from fantasy -> locked scifi setting MUST be blocked
            $updateSettingBypass = hw_story_manager_prepare_entity(7, [
                'id' => 10,
                'entity_type' => 'map',
                'name' => 'Sneaky Starport',
                'attrs' => ['map_setting' => 'scifi', 'preset' => 'world'],
            ]);
            $this->assertInstanceOf(WP_Error::class, $updateSettingBypass);
            $this->assertSame('atlas_pack_locked', $updateSettingBypass->get_error_code());

            // 3. Update from world -> locked dungeon preset MUST be blocked
            $updatePresetBypass = hw_story_manager_prepare_entity(7, [
                'id' => 10,
                'entity_type' => 'map',
                'name' => 'Sneaky Cavern',
                'attrs' => ['map_setting' => 'fantasy', 'preset' => 'dungeon'],
            ]);
            $this->assertInstanceOf(WP_Error::class, $updatePresetBypass);
            $this->assertSame('atlas_pack_locked', $updatePresetBypass->get_error_code());

            // 4. Keeping an already-saved legacy/lapsed-premium setting is allowed
            $existingRow['attrs'] = json_encode(['map_setting' => 'scifi', 'preset' => 'city']);
            $keepSaved = hw_story_manager_prepare_entity(7, [
                'id' => 10,
                'entity_type' => 'map',
                'name' => 'Renamed Legacy Starport',
                'attrs' => ['map_setting' => 'scifi', 'preset' => 'city'],
            ]);
            $this->assertIsArray($keepSaved);
            $this->assertSame(10, $keepSaved['id']);

            // 5. Once user owns atlas-scifi, switching fantasy -> scifi succeeds
            $existingRow['attrs'] = json_encode(['map_setting' => 'fantasy', 'preset' => 'world']);
            $ownedMeta = ['atlas-scifi'];
            $unlockedUpdate = hw_story_manager_prepare_entity(7, [
                'id' => 10,
                'entity_type' => 'map',
                'name' => 'Unlocked Starport',
                'attrs' => ['map_setting' => 'scifi', 'preset' => 'city'],
            ]);
            $this->assertIsArray($unlockedUpdate);
        } finally {
            $wpdb = $prevWpdb;
        }
    }

    public function testSanitizeAttrsHardensJsonFieldsAndRejectsMalformedOrOversizedPayloads(): void {
        Functions\when('get_current_user_id')->justReturn(42);
        Functions\when('get_user_meta')->justReturn([]);
        Functions\when('hw_user_has_author_premium')->justReturn(false);

        $rawOps = json_encode([
            [
                'id' => 'op_1:abc',
                'gid' => 'stroke-9',
                'k' => 'world_road',
                'x' => 0.41234,
                'y' => 0.75555,
                'r' => 0.05,
                's' => 0.85,
                'rot' => 45.2,
                'pts' => [[0.1, 0.2], [0.4, 0.8]],
                'a' => 'fan_thatched_cottage',
                'evil_html' => '<script>alert(1)</script>',
            ],
        ]);
        $rawLayers = json_encode([
            'terrain' => ['visible' => true, 'opacity' => 1.5],
            'grid' => ['visible' => false, 'opacity' => 0.4],
            'injected' => ['visible' => true, 'opacity' => 1],
        ]);
        $rawFeatures = json_encode([
            'rivers' => true,
            'contours' => '0',
            'unknown_key' => true,
        ]);

        $sanitized = hw_story_manager_sanitize_attrs([
            'sculpt_ops' => $rawOps,
            'layers' => $rawLayers,
            'features' => $rawFeatures,
        ]);

        $decodedOps = json_decode($sanitized['sculpt_ops'], true);
        $this->assertIsArray($decodedOps);
        $this->assertCount(1, $decodedOps);
        $this->assertSame('world_road', $decodedOps[0]['k']);
        $this->assertSame('op_1:abc', $decodedOps[0]['id']);
        $this->assertSame(0.412, $decodedOps[0]['x']);
        $this->assertSame(45, $decodedOps[0]['rot']);
        $this->assertSame('fan_thatched_cottage', $decodedOps[0]['a']);
        $this->assertArrayNotHasKey('evil_html', $decodedOps[0]);

        $decodedLayers = json_decode($sanitized['layers'], true);
        $this->assertSame(['visible' => true, 'opacity' => 1], $decodedLayers['terrain']);
        $this->assertSame(['visible' => false, 'opacity' => 0.4], $decodedLayers['grid']);
        $this->assertArrayNotHasKey('injected', $decodedLayers);

        $decodedFeatures = json_decode($sanitized['features'], true);
        $this->assertTrue($decodedFeatures['rivers']);
        $this->assertFalse($decodedFeatures['contours']);
        $this->assertArrayNotHasKey('unknown_key', $decodedFeatures);

        // Malformed JSON in sculpt_ops returns clean WP_Error instead of silent corruption
        $malformed = hw_story_manager_prepare_entity(7, [
            'id' => 0,
            'entity_type' => 'map',
            'name' => 'Broken Map',
            'attrs' => ['sculpt_ops' => '{not valid json'],
        ]);
        $this->assertInstanceOf(WP_Error::class, $malformed);
        $this->assertSame('invalid_json', $malformed->get_error_code());

        // Single-entity payload exceeding 256 KB returns payload_too_large (413)
        $huge = str_repeat('a', 262200);
        $tooLarge = hw_story_manager_prepare_entity(7, [
            'id' => 0,
            'entity_type' => 'map',
            'name' => 'Huge Map',
            'attrs' => $huge,
        ]);
        $this->assertInstanceOf(WP_Error::class, $tooLarge);
        $this->assertSame('payload_too_large', $tooLarge->get_error_code());
    }

    public function testCommitBatchUsesTransactionAndRollsBackOnMidBatchFailure(): void {
        global $wpdb;
        $prevWpdb = $wpdb ?? null;

        Functions\when('get_current_user_id')->justReturn(42);
        Functions\when('get_user_meta')->justReturn([]);
        Functions\when('hw_user_has_author_premium')->justReturn(false);
        Functions\when('hw_story_manager_format_entity')->alias(static fn($row) => $row);
        Functions\when('wp_cache_set')->justReturn(true);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('wp_rand')->justReturn(1234);

        $failSecond = false;
        $queries = [];
        $insertCount = 0;
        $wpdb = new class($failSecond, $queries, $insertCount) {
            public string $prefix = 'wp_';
            public int $insert_id = 0;
            /** @var bool */
            public $failSecondRef;
            /** @var string[] */
            public $queriesRef;
            /** @var int */
            public $insertCountRef;
            public function __construct(&$failSecond, &$queries, &$insertCount) {
                $this->failSecondRef = &$failSecond;
                $this->queriesRef = &$queries;
                $this->insertCountRef = &$insertCount;
            }
            public function query($sql) {
                $this->queriesRef[] = (string) $sql;
                return true;
            }
            public function prepare($query, ...$args): string {
                return (string) $query;
            }
            public function insert($table, $data) {
                $this->insertCountRef++;
                if ($this->failSecondRef && $this->insertCountRef === 2) {
                    return false;
                }
                $this->insert_id = $this->insertCountRef;
                return 1;
            }
            public function update($table, $data, $where) {
                return 1;
            }
            public function get_row($sql, $output = ARRAY_A) {
                return ['id' => $this->insert_id, 'story_id' => 7, 'entity_type' => 'map', 'name' => 'Map ' . $this->insert_id];
            }
        };

        try {
            // 1. Happy path commits transaction
            $res = hw_story_manager_commit_batch(7, [
                ['entity_type' => 'map', 'name' => 'Map A'],
                ['entity_type' => 'map', 'name' => 'Map B'],
            ]);
            $this->assertIsArray($res);
            $this->assertCount(2, $res);
            $this->assertSame(['START TRANSACTION', 'COMMIT'], $queries);

            // 2. Second write failure triggers ROLLBACK and returns WP_Error
            $queries = [];
            $insertCount = 0;
            $failSecond = true;
            $failed = hw_story_manager_commit_batch(7, [
                ['entity_type' => 'map', 'name' => 'Map A'],
                ['entity_type' => 'map', 'name' => 'Map B'],
            ]);
            $this->assertInstanceOf(WP_Error::class, $failed);
            $this->assertSame('batch_write_failed', $failed->get_error_code());
            $this->assertSame(['START TRANSACTION', 'ROLLBACK'], $queries);
        } finally {
            $wpdb = $prevWpdb;
        }
    }

    public function testAtlasPackPurchaseIsIdempotentLockedAndProratesAllGenresBundle(): void {
        $owned = [];
        $transients = [];
        $spendCalls = [];
        $spendResult = ['ok' => true, 'balance' => 500, 'message' => ''];

        Functions\when('get_user_meta')->alias(static function () use (&$owned) {
            return $owned;
        });
        Functions\when('update_user_meta')->alias(static function ($uid, $key, $val) use (&$owned): bool {
            $owned = (array) $val;
            return true;
        });
        Functions\when('hw_user_has_author_premium')->justReturn(false);
        Functions\when('hw_embers_can_debit')->justReturn(true);
        Functions\when('get_transient')->alias(static function ($key) use (&$transients) {
            return $transients[$key] ?? false;
        });
        Functions\when('set_transient')->alias(static function ($key, $val) use (&$transients): bool {
            $transients[$key] = $val;
            return true;
        });
        Functions\when('delete_transient')->alias(static function ($key) use (&$transients): bool {
            unset($transients[$key]);
            return true;
        });
        Functions\when('hw_embers_spend')->alias(static function ($uid, $price, $reason, $ref, $meta = []) use (&$spendCalls, &$spendResult) {
            $spendCalls[] = ['uid' => $uid, 'price' => $price, 'reason' => $reason, 'ref' => $ref, 'meta' => $meta];
            return $spendResult;
        });

        // 1. Concurrent lock blocks double-click without calling hw_embers_spend
        $transients['hw_atlas_pack_lock_42_atlas-scifi'] = 1;
        $lockedRes = hw_atlas_packs_purchase(42, 'atlas-scifi');
        $this->assertFalse($lockedRes['ok']);
        $this->assertSame('purchase_in_progress', $lockedRes['error']);
        $this->assertCount(0, $spendCalls);
        unset($transients['hw_atlas_pack_lock_42_atlas-scifi']);

        // 2. Failed array spend response MUST reject purchase (not treat truthy array as success)
        $spendResult = ['ok' => false, 'balance' => 100, 'message' => 'Insufficient Embers.'];
        $failRes = hw_atlas_packs_purchase(42, 'atlas-scifi');
        $this->assertFalse($failRes['ok']);
        $this->assertSame('insufficient_embers', $failRes['error']);
        $this->assertSame([], $owned);
        $this->assertArrayNotHasKey('hw_atlas_pack_lock_42_atlas-scifi', $transients);

        // 3. Deterministic idempotent ref (user + pack, no timestamp)
        $spendCalls = [];
        $spendResult = ['ok' => true, 'balance' => 1500, 'message' => ''];
        $okRes = hw_atlas_packs_purchase(42, 'atlas-scifi');
        $this->assertTrue($okRes['ok']);
        $this->assertSame('atlas_pack:42:atlas-scifi', $spendCalls[0]['ref']);
        $this->assertSame(500, $spendCalls[0]['price']);

        // 4. Owning 2 of 5 packs prorates atlas-all-genres from 1,500 EMB down to 900 EMB
        $owned = ['atlas-scifi', 'atlas-dungeon'];
        $state = hw_atlas_packs_user_state(42);
        $bundle = null;
        foreach ($state['packs'] as $p) {
            if ($p['id'] === 'atlas-all-genres') {
                $bundle = $p;
                break;
            }
        }
        $this->assertIsArray($bundle);
        $this->assertSame(900, $bundle['price_embers']);
        $this->assertSame(1500, $bundle['original_price_embers']);
        $this->assertTrue($bundle['prorated']);
        $this->assertSame(600, $bundle['savings_embers']);

        // 5. Purchasing prorated bundle charges 900 EMB (never full 1,500 EMB) and unlocks all 5
        $spendCalls = [];
        $bundleRes = hw_atlas_packs_purchase(42, 'atlas-all-genres');
        $this->assertTrue($bundleRes['ok']);
        $this->assertCount(1, $spendCalls);
        $this->assertSame(900, $spendCalls[0]['price']);
        $this->assertSame('atlas_pack:42:atlas-all-genres', $spendCalls[0]['ref']);
        $this->assertContains('atlas-historical', $owned);
        $this->assertContains('atlas-post-apoc', $owned);
    }

    public function testReaderAtlasUnpromotedSummaryPopoverCleanupRateLimitAndCacheInvalidation(): void {
        global $wpdb;
        $prevWpdb = $wpdb ?? null;
        $entityQueryCount = 0;

        $wpdb = new class($entityQueryCount) {
            public string $prefix = 'wp_';
            /** @var int */
            public $countRef;
            public function __construct(&$countRef) {
                $this->countRef = &$countRef;
            }
            public function prepare($query, ...$args): string {
                return (string) $query;
            }
            public function get_var($sql) {
                return 'wp_hw_story_manager_entities';
            }
            public function get_row($sql, $output = ARRAY_A) {
                return ['max_u' => '2027-01-01 00:00:00', 'cnt' => 2];
            }
            public function get_col($sql): array {
                return [json_encode(['reader_visible' => '1'])];
            }
            public function get_results($sql, $output = ARRAY_A): array {
                if (strpos((string) $sql, 'entity_type IN') !== false) {
                    $this->countRef++;
                    return [
                        [
                            'id' => 10,
                            'entity_type' => 'map',
                            'parent_id' => 0,
                            'name' => 'Coastline',
                            'summary' => 'Main world map',
                            'media_id' => 0,
                            'sort_order' => 0,
                            'attrs' => json_encode(['reader_visible' => '1', 'preset' => 'world']),
                        ],
                        [
                            'id' => 11,
                            'entity_type' => 'map_marker',
                            'parent_id' => 10,
                            'name' => 'Old Lighthouse',
                            'summary' => '<b>Abandoned</b> beacon overlooking the reef.',
                            'media_id' => 0,
                            'sort_order' => 1,
                            'attrs' => json_encode(['kind' => 'pin', 'x' => 30, 'y' => 40]),
                        ],
                    ];
                }
                return [];
            }
        };

        $post = new WP_Post();
        $post->ID = 88;
        $post->post_type = 'story';
        $post->post_status = 'publish';

        $cache = [];
        $transients = [];
        $loggedIn = false;

        Functions\when('get_post')->justReturn($post);
        Functions\when('post_password_required')->justReturn(false);
        Functions\when('is_user_logged_in')->alias(static function () use (&$loggedIn): bool {
            return $loggedIn;
        });
        Functions\when('wp_cache_get')->alias(static function ($key) use (&$cache) {
            return $cache[$key] ?? false;
        });
        Functions\when('wp_cache_set')->alias(static function ($key, $val) use (&$cache): bool {
            $cache[$key] = $val;
            return true;
        });
        Functions\when('get_transient')->alias(static function ($key) use (&$transients) {
            return $transients[$key] ?? false;
        });
        Functions\when('set_transient')->alias(static function ($key, $val) use (&$transients): bool {
            $transients[$key] = $val;
            return true;
        });
        Functions\when('wp_rand')->alias(static function (): int {
            static $n = 1000;
            return ++$n;
        });
        Functions\when('is_admin')->justReturn(false);
        Functions\when('is_singular')->justReturn(false);

        try {
            // 1. Unpromoted marker includes sanitized summary in Reader Atlas payload
            $payload1 = hw_reader_atlas_get_cached_payload(88, 0);
            $this->assertSame(1, $entityQueryCount);
            $this->assertSame('Abandoned beacon overlooking the reef.', $payload1['maps'][0]['markers'][0]['summary']);

            // 2. Second request serves from cache without hitting entities table
            $payload2 = hw_reader_atlas_get_cached_payload(88, 0);
            $this->assertSame(1, $entityQueryCount);
            $this->assertSame('Abandoned beacon overlooking the reef.', $payload2['maps'][0]['markers'][0]['summary']);

            // 3. Invalidating story cache forces a fresh rebuild
            hw_reader_atlas_invalidate_cache(88);
            $payload3 = hw_reader_atlas_get_cached_payload(88, 0);
            $this->assertSame(2, $entityQueryCount);
            $this->assertSame('Old Lighthouse', $payload3['maps'][0]['markers'][0]['name']);

            // 4. Pin mentions fall back to marker summary when location is null & popover omits eyebrow kicker
            hw_reader_atlas_pin_mention_store(null, true);
            $linked = hw_reader_atlas_linkify_pin_mentions('<p>They reached [[map:old-lighthouse]].</p>', 88, 0);
            $this->assertStringContainsString('data-hw-atlas-pin="old-lighthouse"', $linked);
            $stored = hw_reader_atlas_pin_mention_store();
            $this->assertSame('Abandoned beacon overlooking the reef.', $stored['88:old-lighthouse']['summary']);

            ob_start();
            hw_reader_atlas_render_pin_popover_runtime();
            $runtimeHtml = (string) ob_get_clean();
            hw_reader_atlas_pin_mention_store(null, true);
            $this->assertStringNotContainsString('hw-atlas-pin-pop__map', $runtimeHtml);
            $this->assertStringContainsString('ms[j].summary', $runtimeHtml);

            // 5. Guest rate limiter blocks after 60 requests in window
            $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
            $transients = [];
            for ($i = 0; $i < 60; $i++) {
                $this->assertTrue(hw_reader_atlas_rate_limit_allow());
            }
            $this->assertFalse(hw_reader_atlas_rate_limit_allow());
        } finally {
            $wpdb = $prevWpdb;
            unset($_SERVER['REMOTE_ADDR']);
        }
    }
}
