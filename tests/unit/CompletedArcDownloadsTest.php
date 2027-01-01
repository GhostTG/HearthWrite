<?php
declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class CompletedArcDownloadsTest extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when('absint')->alias(static function ($v): int {
            return abs((int) $v);
        });
        Functions\when('sanitize_text_field')->alias(static function ($s): string {
            return trim((string) $s);
        });
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteMonetizationFees.php';
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteArcDownloads.php';
        require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteStripeCheckout.php';
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_90_10_arc_split_with_and_without_absorb_fee(): void {
        Functions\when('apply_filters')->alias(static function ($h, $v) {
            return $v;
        });
        $buyerPays = hw_arc_download_split(500, 499, false);
        $this->assertSame(450, $buyerPays['creator']);
        $this->assertSame(50, $buyerPays['platform']);
        $this->assertSame(0, $buyerPays['fee_embers']);
        $this->assertGreaterThan(499, $buyerPays['total_cents']);

        $authorAbsorbs = hw_arc_download_split(500, 499, true);
        $this->assertSame(499, $authorAbsorbs['total_cents']);
        $this->assertSame(50, $authorAbsorbs['platform']);
        $this->assertGreaterThan(0, $authorAbsorbs['fee_embers']);
        $this->assertSame(450 - $authorAbsorbs['fee_embers'], $authorAbsorbs['creator']);
    }

    public function test_signed_download_url_verification(): void {
        $now = 1800000000;
        $exp = $now + 900;
        $sig = hw_arc_sign_token(12, 34, $exp);

        $this->assertTrue(hw_arc_verify_download_signature(12, 34, $exp, $sig, $now));
        $this->assertFalse(hw_arc_verify_download_signature(12, 99, $exp, $sig, $now), 'Wrong user must fail');
        $this->assertFalse(hw_arc_verify_download_signature(13, 34, $exp, $sig, $now), 'Wrong purchase must fail');
        $this->assertFalse(hw_arc_verify_download_signature(12, 34, $exp, $sig, $exp + 1), 'Expired token must fail');
    }

    public function test_stripe_arc_fulfillment_credits_90_percent_idempotently(): void {
        $seen = [];
        $writes = [];
        Functions\when('apply_filters')->alias(static function ($h, $v) {
            return $v;
        });
        Functions\when('hw_ledger_write')->alias(static function (array $entry) use (&$seen, &$writes): array {
            $k = (string) ($entry['key'] ?? '');
            if (isset($seen[$k])) {
                return ['ok' => true, 'duplicate' => true];
            }
            $seen[$k] = true;
            $writes[] = $entry;
            return ['ok' => true, 'duplicate' => false];
        });

        $pi = [
            'id' => 'pi_arc_777',
            'status' => 'succeeded',
            'metadata' => [
                'kind' => 'arc_download',
                'user_id' => '60',
                'product_id' => '5',
                'author_id' => '12',
                'story_id' => '88',
                'volume_id' => '1',
                'price_cents' => '500',
                'price_embers' => '500',
                'absorb_fee' => '0',
            ],
        ];

        $r1 = hw_checkout_fulfill_arc_intent($pi);
        $r2 = hw_checkout_fulfill_arc_intent($pi);

        $this->assertTrue($r1['ok']);
        $this->assertSame(450, $r1['credited']);
        $this->assertTrue($r2['ok']);
        $this->assertSame(0, $r2['credited']);
        $this->assertCount(1, $writes);
        $this->assertSame(12, $writes[0]['account_id']);
        $this->assertSame('embers', $writes[0]['account_type']);
        $this->assertSame('arc_download_credit', $writes[0]['entry_type']);
        $this->assertSame(450, $writes[0]['amount']);
        $this->assertTrue(!empty($writes[0]['meta']['hard']));
        $this->assertSame('arc:stripe_pi:pi_arc_777', $writes[0]['key']);
    }

    public function test_arc_download_credit_is_withdrawable_while_purchased_packs_are_not(): void {
        $rows = [
            ['entry_type' => 'purchase', 'amount_cents' => 5000, 'meta_json' => '{"hard":true}'],
            ['entry_type' => 'arc_download_credit', 'amount_cents' => 450, 'meta_json' => ''],
        ];
        $this->assertSame(450, hw_stripe_compute_withdrawable_from_rows($rows));
    }
}
