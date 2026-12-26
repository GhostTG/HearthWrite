<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PremiumPerkParityTest extends TestCase {
    public static function setUpBeforeClass(): void {
        require_once __DIR__ . '/../../wp-content/themes/kadence-child/PHP/monetization/HearthWritePremiumPerks.php';
    }

    public function testMonthlyStreakFreezeRespectsTwoBankCapAndIdempotency(): void {
        $state = ['current' => 5, 'longest' => 5, 'freezes' => 1, 'freezes_earned_total' => 1];
        $r1 = hw_premium_apply_monthly_freeze_to_state($state, '2026-11', '2026-12', 2);
        $this->assertTrue($r1['granted']);
        $this->assertSame(2, $r1['state']['freezes']);

        // Same month is idempotent
        $r2 = hw_premium_apply_monthly_freeze_to_state($r1['state'], '2026-12', '2026-12', 2);
        $this->assertFalse($r2['granted']);
        $this->assertSame('already_granted', $r2['reason']);

        // Next month at 2-bank cap does not exceed 2
        $r3 = hw_premium_apply_monthly_freeze_to_state($r1['state'], '2026-12', '2027-01', 2);
        $this->assertFalse($r3['granted']);
        $this->assertSame('bank_full', $r3['reason']);
        $this->assertSame(2, $r3['state']['freezes']);
    }

    public function testQuarterKeyFormat(): void {
        $this->assertSame('2026-Q1', hw_premium_current_quarter_key(gmmktime(0, 0, 0, 2, 15, 2026)));
        $this->assertSame('2026-Q4', hw_premium_current_quarter_key(gmmktime(0, 0, 0, 12, 26, 2026)));
    }

    public function testEffectiveImpressionCostBaseWithoutAuthorPremium(): void {
        $this->assertSame(12, hw_ad_campaign_effective_impression_cost(12, 0));
        $this->assertSame(1, hw_ad_campaign_effective_impression_cost(0, 0));
    }

    public function testFreeCustomShelfCapDefaultIsFive(): void {
        \Brain\Monkey\setUp();
        try {
            \Brain\Monkey\Functions\when('get_current_user_id')->justReturn(0);
            $this->assertSame(5, HW_FREE_CUSTOM_LIST_CAP);
            $this->assertSame(5, hw_premium_custom_shelf_cap(0));
        } finally {
            \Brain\Monkey\tearDown();
        }
    }

    public function testPremiumPageCopyRemovesOrganicReserveJargon(): void {
        $src = (string) file_get_contents(__DIR__ . '/../../wp-content/themes/kadence-child/PHP/monetization/HearthWritePremium.php');
        $this->assertStringNotContainsString('30% organic reserve', $src);
        $this->assertStringNotContainsString('2-bank cap', $src);
        $this->assertStringNotContainsString('70/30 split', $src);
        $this->assertStringContainsString('10% off Studio promotion campaigns', $src);
    }
}
