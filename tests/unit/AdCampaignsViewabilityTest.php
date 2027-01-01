<?php
declare(strict_types=1);

use Brain\Monkey\Functions;

/**
 * Pure unit tests for System 7 (Studio Ads / Story Boosts):
 * - Realistic CPM pricing & Author Premium 10% discount
 * - Signed imp_token / click_token HMAC verification, tamper & expiry rejection
 * - Guest viewer_key isolation (never collapses to 0)
 * - Context targeting (genre / tag / search), daily pacing & weighted rotation
 * - Zero server-side ghost billing in mix_promos() and mix_home_hero()
 * - Atomic viewability billing, bot rejection & daily frequency cap
 * - 0-impression 100% gross cancel refund vs post-delivery unspent refund
 * - Hourly expiry refund cron
 * - Click tracking & 7-day follow/Ch.1 read attribution
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class AdCampaignsViewabilityTest extends HearthwriteUnitTestCase {

    private static bool $loaded = false;

    protected function setUp(): void {
        parent::setUp();

        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!defined('HOUR_IN_SECONDS')) {
            define('HOUR_IN_SECONDS', 3600);
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();
        Functions\when('sanitize_text_field')->returnArg();
        Functions\when('wp_strip_all_tags')->alias(static fn($s): string => strip_tags((string) $s));
        Functions\when('wp_unslash')->returnArg();
        Functions\when('sanitize_key')->alias(static function ($key): string {
            return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key) ?? '');
        });
        Functions\when('absint')->alias(static fn($v): int => abs((int) $v));
        Functions\when('wp_json_encode')->alias(static fn($v): string => (string) json_encode($v));
        Functions\when('wp_salt')->justReturn('unit-test-auth-salt-99887766');
        Functions\when('wp_trim_words')->alias(static fn($text): string => trim((string) $text));
        Functions\when('number_format_i18n')->alias(static fn($n): string => number_format((float) $n));
        Functions\when('get_option')->alias(static function (string $name, $default = false) {
            return $name === 'hw_marketplace_db_v' ? '1.2.0' : $default;
        });
        Functions\when('hw_marketplace_table')->alias(static fn(string $s): string => 'wp_' . ltrim($s, '_'));
        Functions\when('hw_table_exists')->justReturn(true);
        Functions\when('add_query_arg')->alias(static function ($k, $v, $url): string {
            $sep = str_contains((string) $url, '?') ? '&' : '?';
            return (string) $url . $sep . rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
        });

        $_COOKIE = [];
        $_SERVER['REMOTE_ADDR'] = '203.0.113.42';
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36';

        if (!self::$loaded) {
            require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteAdCampaigns.php';
            self::$loaded = true;
        }
    }

    protected function tearDown(): void {
        unset($GLOBALS['wpdb']);
        $_COOKIE = [];
        parent::tearDown();
    }

    /**
     * Minimal fake $wpdb capturing SQL queries, inserts, and updates.
     *
     * @param array<string,mixed> $handlers
     */
    private function makeFakeWpdb(array $handlers = []): object {
        return new class($handlers) {
            /** @var list<string> */
            public array $queries = [];
            /** @var list<array{table:string,data:array<string,mixed>}> */
            public array $inserts = [];
            /** @var list<array{table:string,data:array<string,mixed>,where:array<string,mixed>}> */
            public array $updates = [];
            public int $insert_id = 0;
            /** @var array<string,mixed> */
            private array $handlers;

            /** @param array<string,mixed> $handlers */
            public function __construct(array $handlers) {
                $this->handlers = $handlers;
            }

            public function prepare(string $query, ...$args): string {
                if (count($args) === 1 && is_array($args[0])) {
                    $args = $args[0];
                }
                $i = 0;
                return (string) preg_replace_callback('/%[isdf]/', static function (array $m) use ($args, &$i): string {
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
                return isset($this->handlers['get_var']) ? ($this->handlers['get_var'])($sql) : 0;
            }

            public function get_row(string $sql, $output = null) {
                $this->queries[] = $sql;
                return isset($this->handlers['get_row']) ? ($this->handlers['get_row'])($sql) : null;
            }

            public function get_results(string $sql, $output = null): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_results']) ? (array) ($this->handlers['get_results'])($sql) : [];
            }

            public function get_col(string $sql): array {
                $this->queries[] = $sql;
                return isset($this->handlers['get_col']) ? (array) ($this->handlers['get_col'])($sql) : [];
            }

            public function query(string $sql): int {
                $this->queries[] = $sql;
                return isset($this->handlers['query']) ? (int) ($this->handlers['query'])($sql) : 1;
            }

            public function insert(string $table, array $data, $format = null): int {
                $this->inserts[] = ['table' => $table, 'data' => $data];
                $this->insert_id++;
                return 1;
            }

            public function update(string $table, array $data, array $where, $format = null, $where_format = null): int {
                $this->updates[] = ['table' => $table, 'data' => $data, 'where' => $where];
                return 1;
            }
        };
    }

    public function test_realistic_cpm_pricing_and_author_premium_ten_percent_discount(): void {
        $placements = hw_ad_campaign_placements();
        $this->assertSame(150, $placements['search_boost']['cpm_embers']);
        $this->assertSame(220, $placements['in_feed_card']['cpm_embers']);
        $this->assertSame(280, $placements['genre_rail']['cpm_embers']);
        $this->assertSame(500, $placements['homepage_featured']['cpm_embers']);
        $this->assertSame(220, $placements['in_feed_card']['cost_micro_per_imp']);

        Functions\when('hw_user_has_author_premium')->alias(static fn(int $uid): bool => $uid === 77);

        $this->assertSame(220, hw_ad_campaign_effective_cpm(220, 0));
        $this->assertSame(220, hw_ad_campaign_effective_cpm(220, 12));
        $this->assertSame(198, hw_ad_campaign_effective_cpm(220, 77));
        $this->assertSame(450, hw_ad_campaign_effective_cpm(500, 77));

        // 500 gross Embers => 350 working Embers => ~1,590 viewable impressions (or 1,767 with Author Premium).
        $this->assertSame(1590, hw_ad_campaign_estimated_impressions(350, 220));
        $this->assertSame(1767, hw_ad_campaign_estimated_impressions(350, 198));
        // 1,000 impressions at 220 mEMB == exactly 220 Embers (zero rounding loss).
        $this->assertSame(220, (int) ((1000 * 220) / HW_AD_MICRO_PER_EMBER));
    }

    public function test_signed_tokens_verify_valid_and_reject_tampered_wrong_kind_and_expired(): void {
        $now = 1770000000;
        $imp = hw_ad_sign_token([
            'bid_id' => 15,
            'slot_id' => 2,
            'story_id' => 99,
            'surface' => 'explore',
            'viewer_key' => 'g_abc123def456',
            'kind' => 'imp',
            'exp' => $now + 1800,
        ]);

        $verified = hw_ad_verify_token($imp, 'imp', $now + 60);
        $this->assertIsArray($verified);
        $this->assertSame(15, $verified['bid_id']);
        $this->assertSame(99, $verified['story_id']);
        $this->assertSame('explore', $verified['surface']);
        $this->assertSame('g_abc123def456', $verified['viewer_key']);
        $this->assertSame('imp', $verified['kind']);

        // Kind mismatch rejected.
        $this->assertNull(hw_ad_verify_token($imp, 'click', $now + 60));

        // Expired token rejected.
        $this->assertNull(hw_ad_verify_token($imp, 'imp', $now + 1801));

        // Tampered payload or signature rejected.
        $tampered = substr($imp, 0, 10) . (substr($imp, 10, 1) === 'a' ? 'b' : 'a') . substr($imp, 11);
        $this->assertNull(hw_ad_verify_token($tampered, 'imp', $now + 60));
        $this->assertNull(hw_ad_verify_token($imp . 'x', 'imp', $now + 60));
    }

    public function test_guest_viewer_key_isolation_never_collapses_to_zero(): void {
        Functions\when('get_current_user_id')->justReturn(0);

        $this->assertSame('u_42', hw_ad_viewer_key(42));

        $_SERVER['REMOTE_ADDR'] = '198.51.100.10';
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 GuestA';
        $guestA = hw_ad_viewer_key(0);

        $_SERVER['REMOTE_ADDR'] = '198.51.100.11';
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 GuestA';
        $guestB = hw_ad_viewer_key(0);

        $this->assertStringStartsWith('g_', $guestA);
        $this->assertStringStartsWith('g_', $guestB);
        $this->assertNotSame('0', $guestA);
        $this->assertNotSame($guestA, $guestB);

        // Signed hw_ad_vk cookie takes precedence; forged cookie is ignored.
        $cid = '0123456789abcdef01234567';
        $sig = substr(hash_hmac('sha256', 'vk:' . $cid, hw_ad_token_secret()), 0, 16);
        $_COOKIE[HW_AD_VIEWER_COOKIE] = $cid . '.' . $sig;
        $this->assertSame('g_' . $cid, hw_ad_viewer_key(0));

        $_COOKIE[HW_AD_VIEWER_COOKIE] = $cid . '.forgedsignature00';
        $this->assertSame($guestB, hw_ad_viewer_key(0));
    }

    public function test_daily_pacing_throttling_and_weighted_rotation(): void {
        $now = 1770000000;
        $end = gmdate('Y-m-d H:i:s', $now + (7 * DAY_IN_SECONDS));
        $dto = [
            'id' => 1,
            'story_id' => 101,
            'remaining_micro_embers' => 700000,
            'cost_micro_per_imp' => 220,
            'period_end' => $end,
            'days' => 7,
        ];

        $fresh = hw_ad_campaign_daily_pacing_weight($dto, 0, $now);
        $this->assertSame(7, $fresh['days_left']);
        $this->assertSame(100.0, $fresh['daily_target_embers']);
        $this->assertFalse($fresh['throttled']);

        // 455 * 220 mEMB = 100.1 Embers >= 100.0 daily target => throttled.
        $paced = hw_ad_campaign_daily_pacing_weight($dto, 455, $now);
        $this->assertTrue($paced['throttled']);

        // Weighted pick prefers unthrottled campaigns even when throttled one has higher raw weight.
        $c1 = ['id' => 1, 'story_id' => 101, '_weight' => 500.0, '_throttled' => true];
        $c2 = ['id' => 2, 'story_id' => 102, '_weight' => 10.0, '_throttled' => false];
        $c3 = ['id' => 3, 'story_id' => 103, '_weight' => 90.0, '_throttled' => false];

        $pickLow = hw_ad_campaign_weighted_pick([$c1, $c2, $c3], 1, static fn(): float => 0.05);
        $this->assertCount(1, $pickLow);
        $this->assertSame(2, $pickLow[0]['id']);

        $pickHigh = hw_ad_campaign_weighted_pick([$c1, $c2, $c3], 1, static fn(): float => 0.90);
        $this->assertSame(3, $pickHigh[0]['id']);

        // Falls back to throttled candidate only when fewer unthrottled candidates exist than $limit.
        $pickFallback = hw_ad_campaign_weighted_pick([$c1, $c2], 2, static fn(): float => 0.10);
        $this->assertCount(2, $pickFallback);
        $this->assertSame([2, 1], array_column($pickFallback, 'id'));
    }

    public function test_genre_tag_and_search_targeting_relevance(): void {
        $fantasyRail = [
            'placement' => 'genre_rail',
            'story_id' => 10,
            'story_title' => 'Ashes of the Citadel',
            '_story_genres' => ['fantasy'],
            '_story_tags' => ['progression'],
        ];
        $scifiRail = [
            'placement' => 'genre_rail',
            'story_id' => 11,
            'story_title' => 'Orbital Drift',
            '_story_genres' => ['sci-fi'],
            '_story_tags' => ['space-opera'],
        ];
        $this->assertSame(3.0, hw_ad_campaign_relevance_score($fantasyRail, ['genre' => ['fantasy']]));
        $this->assertSame(0.0, hw_ad_campaign_relevance_score($scifiRail, ['genre' => ['fantasy']]));

        $searchBid = [
            'placement' => 'search_boost',
            'story_id' => 12,
            'story_title' => 'Cinder Crown',
            'target_keywords' => 'dragon hearth litrpg',
            '_story_genres' => ['fantasy'],
            '_story_tags' => ['litrpg'],
        ];
        $this->assertSame(3.0, hw_ad_campaign_relevance_score($searchBid, ['search' => 'dragon']));
        $this->assertSame(2.5, hw_ad_campaign_relevance_score($searchBid, ['tags' => ['litrpg']]));
        $this->assertSame(0.0, hw_ad_campaign_relevance_score($searchBid, ['search' => 'cyberpunk']));

        $targetedFeed = [
            'placement' => 'in_feed_card',
            'story_id' => 13,
            'target_genres' => ['romance'],
            '_story_genres' => ['romance'],
            '_story_tags' => [],
        ];
        $this->assertSame(2.0, hw_ad_campaign_relevance_score($targetedFeed, ['genre' => ['romance']]));
        $this->assertSame(0.0, hw_ad_campaign_relevance_score($targetedFeed, ['genre' => ['horror']]));
    }

    public function test_mix_promos_and_mix_home_hero_never_bill_server_side(): void {
        $now = time();
        $exploreRow = [
            'id' => 55,
            'slot_id' => 1,
            'bidder_id' => 10,
            'story_id' => 201,
            'amount_embers' => 350,
            'remaining_micro_embers' => 350000,
            'impressions' => 0,
            'clicks' => 0,
            'attributed_follows' => 0,
            'attributed_reads' => 0,
            'status' => 'open',
            'period_start' => gmdate('Y-m-d H:i:s', $now - 3600),
            'period_end' => gmdate('Y-m-d H:i:s', $now + (7 * DAY_IN_SECONDS)),
            'meta_json' => json_encode([
                'source' => 'author',
                'placement' => 'in_feed_card',
                'tier' => 'silver',
                'days' => 7,
                'gross_embers' => 500,
                'remaining_embers' => 350,
                'micro_initialized' => true,
                'cpm_embers' => 220,
                'cost_micro_per_imp' => 220,
                'hook' => 'A blacksmith steals a dying star.',
                'target_genres' => ['fantasy'],
            ]),
            'created_at' => gmdate('Y-m-d H:i:s', $now - 3600),
        ];
        $homeRow = $exploreRow;
        $homeRow['id'] = 56;
        $homeRow['slot_id'] = 4;
        $homeRow['meta_json'] = json_encode([
            'source' => 'author',
            'placement' => 'homepage_featured',
            'tier' => 'gold',
            'days' => 7,
            'gross_embers' => 1500,
            'remaining_embers' => 1050,
            'micro_initialized' => true,
            'cpm_embers' => 500,
            'cost_micro_per_imp' => 500,
            'hook' => 'Featured epic.',
        ]);

        $wpdb = $this->makeFakeWpdb([
            'get_results' => static function (string $sql) use ($exploreRow, $homeRow): array {
                if (str_contains($sql, 'wp_hw_ad_bids')) {
                    return [$exploreRow, $homeRow];
                }
                return [];
            },
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('get_post_type')->justReturn('story');
        Functions\when('get_post_status')->justReturn('publish');
        Functions\when('get_post_meta')->alias(static fn($id, $key) => $key === 'hw_story_content_rating' ? 'teen' : 'ongoing');
        Functions\when('get_the_title')->justReturn('Starforge');
        Functions\when('get_permalink')->justReturn('https://hearthwrite.test/story/starforge/');
        Functions\when('get_the_post_thumbnail_url')->justReturn('https://hearthwrite.test/cover.webp');
        Functions\when('get_post_field')->justReturn('');
        Functions\when('wp_get_post_terms')->justReturn(['fantasy']);
        Functions\when('hw_home_get_story_card_data')->justReturn(['id' => 201, 'title' => 'Starforge', 'url' => 'https://hearthwrite.test/story/starforge/']);
        Functions\when('hw_home_get_story_chapter_count')->justReturn(14);

        $mixed = hw_ad_campaigns_mix_promos([['id' => 'organic-1', 'title' => 'Weekly Prompt']], 'explore', ['genre' => ['fantasy']]);
        $this->assertCount(2, $mixed);
        $this->assertSame(55, $mixed[0]['campaign_id']);
        $this->assertSame('A blacksmith steals a dying star.', $mixed[0]['hook']);
        $this->assertSame('A blacksmith steals a dying star.', $mixed[0]['excerpt']);
        $this->assertNotNull(hw_ad_verify_token($mixed[0]['imp_token'], 'imp'));
        $this->assertNotNull(hw_ad_verify_token($mixed[0]['click_token'], 'click'));

        $hero = hw_ad_campaigns_mix_home_hero(['hero_slides' => [['story' => ['id' => 999], 'label' => 'Featured']]]);
        $this->assertCount(2, $hero['hero_slides']);
        $this->assertSame(56, $hero['hero_slides'][1]['campaign_id']);
        $this->assertNotNull(hw_ad_verify_token($hero['hero_slides'][1]['imp_token'], 'imp'));

        // Critical SEV-0 invariant: ZERO DB inserts or updates during JSON generation!
        $this->assertSame([], $wpdb->inserts);
        $this->assertSame([], $wpdb->updates);
        foreach ($wpdb->queries as $q) {
            $this->assertStringNotContainsString('UPDATE ', $q);
            $this->assertStringNotContainsString('INSERT ', $q);
        }
    }

    public function test_viewable_impression_beacon_bills_atomically_and_blocks_bots_and_freq_cap(): void {
        $now = time();
        $row = [
            'id' => 88,
            'slot_id' => 1,
            'bidder_id' => 10,
            'story_id' => 201,
            'amount_embers' => 350,
            'remaining_micro_embers' => 350000,
            'impressions' => 0,
            'status' => 'open',
            'period_start' => gmdate('Y-m-d H:i:s', $now - 600),
            'period_end' => gmdate('Y-m-d H:i:s', $now + DAY_IN_SECONDS),
            'meta_json' => json_encode([
                'source' => 'author',
                'placement' => 'in_feed_card',
                'remaining_embers' => 350,
                'micro_initialized' => true,
                'cpm_embers' => 220,
                'cost_micro_per_imp' => 220,
            ]),
        ];

        $dailyCount = 0;
        $wpdb = $this->makeFakeWpdb([
            'get_var' => static function () use (&$dailyCount): int {
                return $dailyCount;
            },
            'get_row' => static function (string $sql) use ($row): array {
                if (str_contains($sql, 'SELECT remaining_micro_embers')) {
                    return ['remaining_micro_embers' => 349780, 'impressions' => 1, 'amount_embers' => 350, 'story_id' => 201];
                }
                return $row;
            },
            'query' => static fn(): int => 1,
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $transients = [];
        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('get_transient')->alias(static function (string $k) use (&$transients) {
            return $transients[$k] ?? false;
        });
        Functions\when('set_transient')->alias(static function (string $k, $v) use (&$transients): bool {
            $transients[$k] = $v;
            return true;
        });

        $tok = hw_ad_sign_token([
            'bid_id' => 88,
            'slot_id' => 1,
            'story_id' => 201,
            'surface' => 'explore',
            'viewer_key' => 'g_reader001',
            'kind' => 'imp',
        ]);

        // Bot UA rejected cleanly with zero billing.
        $botRes = hw_ad_record_viewable_impression($tok, 'explore', 'Googlebot/2.1 (+http://www.google.com/bot.html)');
        $this->assertTrue($botRes['ok']);
        $this->assertFalse($botRes['billed']);
        $this->assertSame('bot', $botRes['reason']);

        // Human viewable impression bills atomically (350,000 - 220 = 349,780 mEMB => 349 Embers).
        $okRes = hw_ad_record_viewable_impression($tok, 'explore', 'Mozilla/5.0 (Windows NT 10.0)');
        $this->assertTrue($okRes['ok']);
        $this->assertTrue($okRes['billed']);
        $this->assertSame(349, $okRes['remaining_embers']);
        $this->assertCount(1, $wpdb->inserts);
        $this->assertSame('g_reader001', $wpdb->inserts[0]['data']['viewer_key']);

        // Replaying the exact same imp_token is deduped.
        $dupRes = hw_ad_record_viewable_impression($tok, 'explore', 'Mozilla/5.0 (Windows NT 10.0)');
        $this->assertFalse($dupRes['billed']);
        $this->assertSame('duplicate_token', $dupRes['reason']);

        // Fresh token after hitting daily cap (2/day) is suppressed.
        $dailyCount = 2;
        $tok2 = hw_ad_sign_token([
            'bid_id' => 88,
            'slot_id' => 1,
            'story_id' => 201,
            'surface' => 'explore',
            'viewer_key' => 'g_reader001',
            'kind' => 'imp',
            'exp' => time() + 1700,
        ]);
        $capRes = hw_ad_record_viewable_impression($tok2, 'explore', 'Mozilla/5.0 (Windows NT 10.0)');
        $this->assertFalse($capRes['billed']);
        $this->assertSame('freq_cap', $capRes['reason']);
    }

    public function test_cancel_refunds_100_percent_gross_at_zero_impressions_vs_unspent_after_delivery(): void {
        $ledgerWrites = [];
        Functions\when('hw_embers_ledger_write')->alias(static function ($uid, $type, $amt, $key, $meta) use (&$ledgerWrites): array {
            $ledgerWrites[] = ['uid' => $uid, 'type' => $type, 'amt' => $amt, 'reason' => $meta['reason'] ?? ''];
            return ['ok' => true];
        });
        Functions\when('hw_embers_balance')->justReturn(5000);
        Functions\when('hw_ledger_key')->alias(static fn(array $parts): string => implode(':', $parts));
        Functions\when('get_the_title')->justReturn('Test Story');
        Functions\when('get_permalink')->justReturn('https://hearthwrite.test/story/test/');

        $zeroRow = [
            'id' => 301,
            'bidder_id' => 42,
            'story_id' => 10,
            'amount_embers' => 350,
            'remaining_micro_embers' => 350000,
            'impressions' => 0,
            'clicks' => 0,
            'status' => 'open',
            'period_start' => gmdate('Y-m-d H:i:s', time() - 300),
            'period_end' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
            'meta_json' => json_encode([
                'source' => 'author',
                'placement' => 'in_feed_card',
                'gross_embers' => 500,
                'remaining_embers' => 350,
                'micro_initialized' => true,
                'cpm_embers' => 220,
            ]),
        ];
        $GLOBALS['wpdb'] = $this->makeFakeWpdb(['get_row' => static fn(): array => $zeroRow, 'query' => static fn(): int => 1]);

        $resZero = hw_ad_campaign_set_status(42, 301, 'cancel');
        $this->assertTrue($resZero['ok']);
        $this->assertSame(500, $resZero['refunded_embers']);
        $this->assertSame(500, $ledgerWrites[0]['amt']);
        $this->assertSame('campaign_cancel_full', $ledgerWrites[0]['reason']);

        $deliveredRow = $zeroRow;
        $deliveredRow['id'] = 302;
        $deliveredRow['impressions'] = 497;
        $deliveredRow['remaining_micro_embers'] = 240700;
        $GLOBALS['wpdb'] = $this->makeFakeWpdb(['get_row' => static fn(): array => $deliveredRow, 'query' => static fn(): int => 1]);

        $resPartial = hw_ad_campaign_set_status(42, 302, 'cancel');
        $this->assertTrue($resPartial['ok']);
        $this->assertSame(240, $resPartial['refunded_embers']);
        $this->assertSame(240, $ledgerWrites[1]['amt']);
        $this->assertSame('campaign_cancel', $ledgerWrites[1]['reason']);
    }

    public function test_expiry_cron_ends_expired_campaigns_and_refunds_unspent_or_full_gross(): void {
        $refunds = [];
        Functions\when('hw_embers_ledger_write')->alias(static function ($uid, $type, $amt, $key, $meta) use (&$refunds): array {
            $refunds[] = ['uid' => $uid, 'amt' => $amt, 'reason' => $meta['reason'] ?? '', 'cid' => $meta['campaign_id'] ?? 0];
            return ['ok' => true];
        });
        Functions\when('hw_ledger_key')->alias(static fn(array $parts): string => implode(':', $parts));

        $past = gmdate('Y-m-d H:i:s', time() - 3600);
        $expiredRows = [
            [
                'id' => 401,
                'bidder_id' => 11,
                'amount_embers' => 350,
                'remaining_micro_embers' => 350000,
                'impressions' => 0,
                'status' => 'open',
                'period_end' => $past,
                'meta_json' => json_encode(['source' => 'author', 'gross_embers' => 500, 'micro_initialized' => true]),
            ],
            [
                'id' => 402,
                'bidder_id' => 12,
                'amount_embers' => 350,
                'remaining_micro_embers' => 339000,
                'impressions' => 50,
                'status' => 'paused',
                'period_end' => $past,
                'meta_json' => json_encode(['source' => 'author', 'gross_embers' => 500, 'micro_initialized' => true]),
            ],
            [
                'id' => 403,
                'bidder_id' => 13,
                'amount_embers' => 70,
                'remaining_micro_embers' => 70000,
                'impressions' => 0,
                'status' => 'open',
                'period_end' => $past,
                'meta_json' => json_encode(['source' => 'community', 'gross_embers' => 100, 'micro_initialized' => true]),
            ],
        ];
        $GLOBALS['wpdb'] = $this->makeFakeWpdb([
            'get_results' => static fn(): array => $expiredRows,
            'query' => static fn(): int => 1,
        ]);

        $stats = hw_ad_campaigns_expire_and_refund();
        $this->assertSame(['expired' => 3, 'refunded_campaigns' => 2, 'refunded_embers' => 839], $stats);
        $this->assertCount(2, $refunds);
        $this->assertSame(500, $refunds[0]['amt']);
        $this->assertSame(339, $refunds[1]['amt']);
    }

    public function test_click_tracking_and_seven_day_follow_read_attribution(): void {
        $transients = [];
        Functions\when('get_current_user_id')->justReturn(7);
        Functions\when('get_transient')->alias(static function (string $k) use (&$transients) {
            return $transients[$k] ?? false;
        });
        Functions\when('set_transient')->alias(static function (string $k, $v) use (&$transients): bool {
            $transients[$k] = $v;
            return true;
        });

        $existingEvents = [];
        $wpdb = $this->makeFakeWpdb([
            'get_var' => static function (string $sql) use (&$existingEvents): int {
                if (str_contains($sql, 'SELECT slot_id')) {
                    return 2;
                }
                foreach (['click', 'follow', 'ch1_read'] as $ev) {
                    if (str_contains($sql, "event_type = '{$ev}'") && !empty($existingEvents[$ev])) {
                        return 1;
                    }
                }
                return 0;
            },
            'get_row' => static fn(): array => ['clicks' => 1, 'meta_json' => '{}'],
            'query' => static fn(): int => 1,
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $clickTok = hw_ad_sign_token([
            'bid_id' => 91,
            'slot_id' => 2,
            'story_id' => 505,
            'surface' => 'collections',
            'viewer_key' => 'u_7',
            'kind' => 'click',
        ]);

        $click = hw_ad_record_click($clickTok, 'collections', 'Mozilla/5.0');
        $this->assertTrue($click['ok']);
        $this->assertTrue($click['recorded']);
        $existingEvents['click'] = true;

        $map = hw_ad_get_attribution_map('u_7');
        $this->assertArrayHasKey('505', $map);
        $this->assertSame(91, $map['505']['bid_id']);

        $this->assertTrue(hw_ad_attribute_conversion(505, 'follow', 'u_7'));
        $existingEvents['follow'] = true;
        $this->assertFalse(hw_ad_attribute_conversion(505, 'follow', 'u_7'));

        $this->assertTrue(hw_ad_attribute_conversion(505, 'ch1_read', 'u_7'));
        $existingEvents['ch1_read'] = true;
        $this->assertFalse(hw_ad_attribute_conversion(505, 'ch1_read', 'u_7'));

        $joinedQueries = implode("\n", $wpdb->queries);
        $this->assertStringContainsString('SET attributed_follows = attributed_follows + 1', $joinedQueries);
        $this->assertStringContainsString('SET attributed_reads = attributed_reads + 1', $joinedQueries);
    }

    public function test_story_ad_eligibility_rejects_explicit_stories(): void {
        Functions\when('get_post_type')->justReturn('story');
        Functions\when('get_post_status')->justReturn('publish');
        Functions\when('get_post_meta')->alias(static fn($id, $key) => $id === 666 ? 'explicit' : 'teen');

        $this->assertFalse(hw_ad_story_is_ad_eligible(666));
        $this->assertTrue(hw_ad_story_is_ad_eligible(777));
    }

    public function test_campaign_topup_adds_working_micro_embers_and_reactivates_spent_campaign(): void {
        Functions\when('hw_monetization_fee_bps_ads')->justReturn(3000);
        Functions\when('hw_monetization_split_amount')->alias(static function (int $amt, int $bps): array {
            $fee = (int) floor(($amt * $bps) / 10000);
            return ['creator' => $amt - $fee, 'platform' => $fee];
        });
        Functions\when('hw_embers_spend')->justReturn(['ok' => true, 'balance' => 4500]);
        Functions\when('hw_embers_balance')->justReturn(4500);
        Functions\when('hw_ledger_write')->justReturn(['ok' => true]);
        Functions\when('hw_ledger_key')->alias(static fn(array $parts): string => implode(':', $parts));
        Functions\when('get_the_title')->justReturn('Topped Story');
        Functions\when('get_permalink')->justReturn('https://hearthwrite.test/story/topped/');

        $spentRow = [
            'id' => 501,
            'bidder_id' => 42,
            'story_id' => 88,
            'amount_embers' => 350,
            'remaining_micro_embers' => 100,
            'impressions' => 1590,
            'clicks' => 20,
            'attributed_follows' => 4,
            'attributed_reads' => 9,
            'status' => 'spent',
            'period_start' => gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS),
            'period_end' => gmdate('Y-m-d H:i:s', time() + (5 * DAY_IN_SECONDS)),
            'meta_json' => json_encode([
                'source' => 'author',
                'placement' => 'in_feed_card',
                'gross_embers' => 500,
                'remaining_embers' => 0,
                'micro_initialized' => true,
                'cpm_embers' => 220,
                'cost_micro_per_imp' => 220,
            ]),
        ];
        $afterRow = $spentRow;
        $afterRow['amount_embers'] = 490;
        $afterRow['remaining_micro_embers'] = 140100;
        $afterRow['status'] = 'open';

        $calls = 0;
        $wpdb = $this->makeFakeWpdb([
            'get_row' => static function () use (&$calls, $spentRow, $afterRow): array {
                $calls++;
                return $calls === 1 ? $spentRow : $afterRow;
            },
            'query' => static fn(): int => 1,
        ]);
        $GLOBALS['wpdb'] = $wpdb;

        $res = hw_ad_campaign_topup(42, 501, 200);
        $this->assertTrue($res['ok']);
        $this->assertSame('open', $res['campaign']['status']);
        $this->assertSame(140, $res['campaign']['remaining_embers']);
        $this->assertSame(700, $res['campaign']['gross_embers']);
        $this->assertSame(4, $res['campaign']['attributed_follows']);
        $this->assertSame(9, $res['campaign']['attributed_reads']);
    }

    public function test_community_boost_blocks_explicit_and_ineligible_stories(): void {
        Functions\when('get_post_type')->justReturn('story');
        Functions\when('get_post_status')->justReturn('publish');
        Functions\when('get_post_meta')->alias(static function ($id, $key = '') {
            if ($key === 'hw_story_content_rating') {
                return ((int) $id === 666) ? 'explicit' : 'teen';
            }
            return '';
        });
        Functions\when('hw_story_discovery_eligible_bool')->alias(static fn($id): bool => (int) $id === 777);

        $this->assertFalse(hw_ad_campaign_story_is_boostable(666));
        $this->assertFalse(hw_ad_campaign_story_is_boostable(888));
        $this->assertTrue(hw_ad_campaign_story_is_boostable(777));

        $explicitRes = hw_ad_campaign_contribute(10, 666, 100);
        $this->assertFalse($explicitRes['ok']);
        $this->assertStringContainsString('Explicit', $explicitRes['message']);

        $ineligibleRes = hw_ad_campaign_contribute(10, 888, 100);
        $this->assertFalse($ineligibleRes['ok']);
    }

    public function test_viewability_beacon_suppresses_premium_and_owner_on_token_uid_and_sends_nonce(): void {
        Functions\when('get_current_user_id')->justReturn(0);
        Functions\when('hw_user_has_reader_premium')->alias(static fn($uid): bool => (int) $uid === 55);
        Functions\when('get_post_field')->alias(static fn($field, $post_id) => $field === 'post_author' ? 77 : '');

        $premTok = hw_ad_sign_token([
            'bid_id' => 91,
            'slot_id' => 1,
            'story_id' => 300,
            'surface' => 'explore',
            'viewer_key' => 'u_55',
            'kind' => 'imp',
        ]);
        $premRes = hw_ad_record_viewable_impression($premTok, 'explore', 'Mozilla/5.0');
        $this->assertTrue($premRes['ok']);
        $this->assertFalse($premRes['billed']);
        $this->assertSame('premium_suppressed', $premRes['reason']);

        $ownerTok = hw_ad_sign_token([
            'bid_id' => 91,
            'slot_id' => 1,
            'story_id' => 300,
            'surface' => 'explore',
            'viewer_key' => 'u_77',
            'kind' => 'imp',
        ]);
        $ownerRes = hw_ad_record_viewable_impression($ownerTok, 'explore', 'Mozilla/5.0');
        $this->assertTrue($ownerRes['ok']);
        $this->assertFalse($ownerRes['billed']);
        $this->assertSame('owner_suppressed', $ownerRes['reason']);

        $beaconSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/frontend/src/lib/adViewabilityBeacon.ts');
        $extAdsSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteExternalAds.php');
        $this->assertStringContainsString('X-WP-Nonce', $beaconSrc);
        $this->assertStringContainsString('X-WP-Nonce', $extAdsSrc);
        $this->assertStringContainsString("wp_create_nonce('wp_rest')", $extAdsSrc);
    }
}
