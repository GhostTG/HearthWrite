<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class PayoutIsolationTest extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteStripeCheckout.php';
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_purchased_packs_and_stipends_are_never_withdrawable(): void {
        $rows = [
            ['entry_type' => 'purchase', 'amount_cents' => 5000, 'meta_json' => '{"hard":true}'],
            ['entry_type' => 'stripe_credit', 'amount_cents' => 2500, 'meta_json' => '{"hard":true}'],
            ['entry_type' => 'webhook_credit', 'amount_cents' => 1000, 'meta_json' => ''],
            ['entry_type' => 'premium_stipend', 'amount_cents' => 300, 'meta_json' => ''],
            ['entry_type' => 'grant', 'amount_cents' => 500, 'meta_json' => '{"reason":"promo"}'],
        ];
        $this->assertSame(0, hw_stripe_compute_withdrawable_from_rows($rows));
    }

    public function test_creator_earned_credits_minus_payouts_and_holds_are_withdrawable(): void {
        $rows = [
            ['entry_type' => 'purchase', 'amount_cents' => 10000, 'meta_json' => '{"hard":true}'],
            ['entry_type' => 'tip_credit', 'amount_cents' => 900, 'meta_json' => ''],
            ['entry_type' => 'advance_chapter_credit', 'amount_cents' => 400, 'meta_json' => ''],
            ['entry_type' => 'membership_credit', 'amount_cents' => 1800, 'meta_json' => ''],
            ['entry_type' => 'calling_payout', 'amount_cents' => 1500, 'meta_json' => ''],
            ['entry_type' => 'ad_revshare_credit', 'amount_cents' => 700, 'meta_json' => ''],
            ['entry_type' => 'arc_download_credit', 'amount_cents' => 900, 'meta_json' => ''],
            ['entry_type' => 'author_cosmetic_credit', 'amount_cents' => 350, 'meta_json' => ''],
            ['entry_type' => 'payout_reverse', 'amount_cents' => 200, 'meta_json' => ''],
            ['entry_type' => 'grant', 'amount_cents' => 100, 'meta_json' => '{"reason":"payout_reverse"}'],
            ['entry_type' => 'payout', 'amount_cents' => 1000, 'meta_json' => ''],
            ['entry_type' => 'escrow_hold', 'amount_cents' => 250, 'meta_json' => ''],
        ];
        $this->assertSame(5600, hw_stripe_compute_withdrawable_from_rows($rows));
    }

    public function test_withdrawable_clamps_to_zero(): void {
        $rows = [
            ['entry_type' => 'tip_credit', 'amount_cents' => 100, 'meta_json' => ''],
            ['entry_type' => 'payout', 'amount_cents' => 500, 'meta_json' => ''],
        ];
        $this->assertSame(0, hw_stripe_compute_withdrawable_from_rows($rows));
    }

    public function test_withdrawable_subtracts_historical_spend_payouts_and_supports_cosmetic_split(): void {
        $rows = [
            ['entry_type' => 'tip_credit', 'amount_cents' => 3000, 'meta_json' => '{"hard":true}'],
            ['entry_type' => 'cosmetic_split', 'amount_cents' => 700, 'meta_json' => '{"hard":true}'],
            // Historical payout recorded as entry_type='spend' with meta.reason='payout'
            ['entry_type' => 'spend', 'amount_cents' => 2000, 'meta_json' => '{"reason":"payout","hard":true}'],
            // Regular cosmetic spend must NOT be confused with a payout debit here
            ['entry_type' => 'spend', 'amount_cents' => 300, 'meta_json' => '{"reason":"cosmetic_purchase","hard":true}'],
            // Canonical payout debit
            ['entry_type' => 'payout', 'amount_cents' => 500, 'meta_json' => '{"reason":"payout","hard":true}'],
        ];
        $this->assertSame(1200, hw_stripe_compute_withdrawable_from_rows($rows));
    }

    public function test_monthly_auto_payout_cron_defaults_off(): void {
        Functions\when('get_option')->justReturn(false);
        $res = hw_stripe_run_monthly_creator_payouts('2026-12');
        $this->assertTrue($res['ok']);
        $this->assertSame('disabled', $res['skipped']);
        $this->assertSame(0, $res['processed']);
    }
}
