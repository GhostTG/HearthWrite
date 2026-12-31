<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ChapterAdRevshareTest extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when('absint')->alias(static function ($v): int {
            return abs((int) $v);
        });
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteChapterAdRevshare.php';
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_qualified_view_rules(): void {
        $browserUa = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36';

        // Valid chapter_top and chapter_bottom views qualify
        $this->assertTrue(hw_chapter_ad_impression_is_qualified('chapter_top', 10, 5, false, $browserUa));
        $this->assertTrue(hw_chapter_ad_impression_is_qualified('chapter_bottom', 0, 5, false, $browserUa));

        // browse_native and home_native never qualify
        $this->assertFalse(hw_chapter_ad_impression_is_qualified('browse_native', 10, 5, false, $browserUa));
        $this->assertFalse(hw_chapter_ad_impression_is_qualified('home_native', 10, 5, false, $browserUa));

        // Premium readers excluded
        $this->assertFalse(hw_chapter_ad_impression_is_qualified('chapter_top', 10, 5, true, $browserUa));

        // Author self-views excluded
        $this->assertFalse(hw_chapter_ad_impression_is_qualified('chapter_top', 5, 5, false, $browserUa));

        // Bots and empty UA excluded
        $this->assertFalse(hw_chapter_ad_impression_is_qualified('chapter_top', 0, 5, false, ''));
        $this->assertFalse(hw_chapter_ad_impression_is_qualified('chapter_top', 0, 5, false, 'Googlebot/2.1'));
        $this->assertFalse(hw_chapter_ad_impression_is_qualified('chapter_top', 0, 5, false, 'curl/8.4.0'));
    }

    public function test_prorata_70_percent_share_math(): void {
        $calc = hw_ad_revshare_calculate_shares(10000, [
            11 => 300,
            22 => 100,
        ]);
        $this->assertSame(10000, $calc['net_adsense_cents']);
        $this->assertSame(7000, $calc['author_pool_cents']);
        $this->assertSame(3000, $calc['platform_cents']);
        $this->assertSame(400, $calc['total_views']);
        $this->assertCount(2, $calc['shares']);
        $this->assertSame(11, $calc['shares'][0]['author_id']);
        $this->assertSame(5250, $calc['shares'][0]['embers']);
        $this->assertSame(22, $calc['shares'][1]['author_id']);
        $this->assertSame(1750, $calc['shares'][1]['embers']);
    }

    public function test_settlement_is_idempotent_with_adrev_key(): void {
        $seen = [];
        $writes = [];
        Functions\when('hw_ledger_write')->alias(static function (array $entry) use (&$seen, &$writes): array {
            $k = (string) ($entry['key'] ?? '');
            if (isset($seen[$k])) {
                return ['ok' => true, 'duplicate' => true];
            }
            $seen[$k] = true;
            $writes[] = $entry;
            return ['ok' => true, 'duplicate' => false];
        });

        $first = hw_ad_revshare_settle_period('2026-11', 20000, false, [7 => 750, 8 => 250]);
        $replay = hw_ad_revshare_settle_period('2026-11', 20000, false, [7 => 750, 8 => 250]);

        $this->assertTrue($first['ok']);
        $this->assertSame(2, $first['credited_authors']);
        $this->assertSame(14000, $first['credited_embers']);
        $this->assertTrue($replay['ok']);
        $this->assertSame(0, $replay['credited_authors']);
        $this->assertSame(2, $replay['duplicates']);
        $this->assertCount(2, $writes);
        $this->assertSame('adrev:2026-11:7', $writes[0]['key']);
        $this->assertSame('ad_revshare_credit', $writes[0]['entry_type']);
        $this->assertSame('embers', $writes[0]['account_type']);
        $this->assertTrue(!empty($writes[0]['meta']['hard']));
        $this->assertSame(10500, $writes[0]['amount']);
        $this->assertSame('adrev:2026-11:8', $writes[1]['key']);
        $this->assertSame('embers', $writes[1]['account_type']);
        $this->assertSame(3500, $writes[1]['amount']);
    }

    public function test_client_fill_hook_ignores_unfilled_and_invalid_slots(): void {
        Functions\when('sanitize_key')->alias(static function ($s): string {
            return strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $s));
        });
        $unfilled = hw_chapter_ad_record_fill_view('chapter_top', 55, false);
        $this->assertTrue($unfilled['ok']);
        $this->assertFalse($unfilled['recorded']);
        $this->assertSame('unfilled', $unfilled['reason']);

        $badSlot = hw_chapter_ad_record_fill_view('home_native', 55, true);
        $this->assertFalse($badSlot['ok']);
        $this->assertFalse($badSlot['recorded']);
    }
}
