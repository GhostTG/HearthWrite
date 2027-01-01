<?php

use Brain\Monkey;
use Brain\Monkey\Functions;

/**
 * Pure-unit tests for Wave 2 monetization hardening invariants:
 * - Ledger SQL credit coverage (advance_chapter_credit, membership_credit)
 * - Stripe webhook duplicate timestamp rejection
 * - Elements PaymentIntent currency / livemode / amount verification
 * - Checkout Session payment_status & currency gating
 * - Webhook livemode & risk-event dispatch
 * - Author membership advance_access tier enforcement
 */
final class MonetizationHardeningTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        Monkey\setUp();
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        self::require_module('HearthWriteMonetizationLedger.php');
        self::require_module('HearthWritePaymentWebhooks.php');
        self::require_module('HearthWriteStripeCheckout.php');
        self::require_module('HearthWriteStripeElements.php');
        self::require_module('HearthWriteAdvanceChapters.php');
        Monkey\tearDown();
    }

    public function test_ledger_balance_sql_includes_advance_and_membership_credits(): void {
        $sql = hw_ledger_balance_sql();
        $this->assertStringContainsString("WHEN 'advance_chapter_credit' THEN amount_cents", $sql);
        $this->assertStringContainsString("WHEN 'membership_credit' THEN amount_cents", $sql);
        $this->assertStringContainsString("WHEN 'spend' THEN -amount_cents", $sql);
    }

    public function test_stripe_v1_verifier_rejects_duplicate_timestamp_headers(): void {
        $secret = 'whsec_test_secret_12345';
        $body = '{"id":"evt_1","type":"payment_intent.succeeded"}';
        $now = 1700000000;
        $sig = hash_hmac('sha256', $now . '.' . $body, $secret);

        $good = hw_payment_webhook_verify_stripe_v1("t={$now},v1={$sig}", $body, $secret, 300, $now);
        $this->assertTrue($good['ok']);

        $dup = hw_payment_webhook_verify_stripe_v1("t=1600000000,t={$now},v1={$sig}", $body, $secret, 300, $now);
        $this->assertFalse($dup['ok']);
        $this->assertSame('duplicate_timestamp', $dup['reason']);
    }

    public function test_elements_fulfill_rejects_non_usd_and_livemode_mismatch_and_underpayment(): void {
        Functions\when('absint')->alias(static fn($v) => abs((int) $v));
        Functions\when('sanitize_text_field')->alias(static fn($v) => trim((string) $v));
        Functions\when('sanitize_key')->alias(static fn($v) => strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)));
        Functions\when('hw_stripe_secret_key')->justReturn('sk_test_12345');

        $base_pi = [
            'id' => 'pi_test_123',
            'status' => 'succeeded',
            'currency' => 'usd',
            'livemode' => false,
            'amount_received' => 545,
            'metadata' => [
                'hw_kind' => 'ember_pack',
                'hw_channel' => 'elements',
                'user_id' => '7',
                'pack_id' => 'pouch',
                'ember_amount' => '500',
                'listed_cents' => '500',
                'buyer_fee_cents' => '45',
            ],
        ];

        // Non-USD currency rejected.
        $eur = $base_pi;
        $eur['currency'] = 'eur';
        $res_eur = hw_checkout_fulfill_ember_intent($eur);
        $this->assertFalse($res_eur['ok']);
        $this->assertSame('currency_mismatch', $res_eur['error']);

        // Live-mode payload against test secret key rejected.
        $live = $base_pi;
        $live['livemode'] = true;
        $res_live = hw_checkout_fulfill_ember_intent($live);
        $this->assertFalse($res_live['ok']);
        $this->assertSame('mode_mismatch', $res_live['error']);

        // Underpayment rejected.
        $short = $base_pi;
        $short['amount_received'] = 100;
        $res_short = hw_checkout_fulfill_ember_intent($short);
        $this->assertFalse($res_short['ok']);
        $this->assertSame('amount_mismatch', $res_short['error']);

        // Valid USD test-mode intent credits via shared stripe:pi:{id} key.
        Functions\expect('hw_embers_credit_purchase')
            ->once()
            ->with(7, 500, 'stripe:pi:pi_test_123', \Mockery::type('array'))
            ->andReturn(['ok' => true, 'duplicate' => false]);

        $ok = hw_checkout_fulfill_ember_intent($base_pi);
        $this->assertTrue($ok['ok']);
        $this->assertFalse($ok['duplicate']);
    }

    public function test_checkout_session_completed_rejects_unpaid_async_and_non_usd(): void {
        Functions\when('absint')->alias(static fn($v) => abs((int) $v));
        Functions\when('sanitize_text_field')->alias(static fn($v) => trim((string) $v));
        Functions\when('sanitize_key')->alias(static fn($v) => strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)));

        Functions\expect('hw_embers_credit_purchase')->never();

        $unpaid = [
            'id' => 'cs_test_1',
            'mode' => 'payment',
            'payment_status' => 'unpaid',
            'currency' => 'usd',
            'metadata' => ['hw_kind' => 'ember_pack', 'user_id' => '9', 'ember_amount' => '500'],
        ];
        $this->assertFalse(hw_stripe_handle_checkout_session_completed($unpaid, 'evt_1'));

        $non_usd = [
            'id' => 'cs_test_2',
            'mode' => 'payment',
            'payment_status' => 'paid',
            'currency' => 'gbp',
            'metadata' => ['hw_kind' => 'ember_pack', 'user_id' => '9', 'ember_amount' => '500'],
        ];
        $this->assertFalse(hw_stripe_handle_checkout_session_completed($non_usd, 'evt_2'));
    }

    public function test_webhook_event_rejects_livemode_mismatch_and_fires_risk_hook(): void {
        Functions\when('absint')->alias(static fn($v) => abs((int) $v));
        Functions\when('sanitize_text_field')->alias(static fn($v) => trim((string) $v));
        Functions\when('sanitize_email')->returnArg(1);
        Functions\when('apply_filters')->alias(static fn($hook, $val) => $val);
        Functions\when('get_transient')->justReturn(false);
        Functions\when('set_transient')->justReturn(true);
        Functions\when('get_option')->alias(static fn($k, $d = '') => $k === 'admin_email' ? 'admin@test.local' : $d);
        Functions\when('wp_mail')->justReturn(true);
        Functions\when('wp_remote_post')->justReturn([]);
        Functions\when('hw_stripe_secret_key')->justReturn('sk_test_12345');

        // Live event against test key must be rejected.
        $mismatch = hw_stripe_payment_webhook_event(false, [
            'id' => 'evt_live_1',
            'livemode' => true,
            'data' => ['object' => ['id' => 'tr_1']],
        ], 'transfer.created');
        $this->assertFalse($mismatch);

        // Risk events fire hw_stripe_risk_event action and return true.
        $fired = false;
        Functions\when('do_action')->alias(static function ($hook) use (&$fired) {
            if ($hook === 'hw_stripe_risk_event') {
                $fired = true;
            }
        });
        $ok = hw_stripe_payment_webhook_event(false, [
            'id' => 'evt_test_2',
            'livemode' => false,
            'data' => ['object' => ['id' => 'ch_refund_1']],
        ], 'charge.refunded');
        $this->assertTrue($ok);
        $this->assertTrue($fired);
    }

    public function test_author_membership_advance_access_respects_tier_flag(): void {
        global $wpdb;
        $wpdb = new class {
            public string $prefix = 'wp_';
            public string $tier_to_return = 'supporter';
            /**
             * @param string $sql
             * @param mixed  ...$args
             * @return string
             */
            public function prepare($sql, ...$args) { return $sql; }
            /**
             * @param string $sql
             * @return string
             */
            public function get_var($sql) { return 'wp_hw_author_memberships'; }
            /**
             * @param string $sql
             * @param string $out
             * @return array<string, mixed>
             */
            public function get_row($sql, $out = ARRAY_A) {
                return [
                    'id' => 11,
                    'tier_slug' => $this->tier_to_return,
                    'embers_per_month' => 500,
                    'renews_at' => '2099-01-01 00:00:00',
                ];
            }
        };

        Functions\when('current_time')->justReturn('2026-12-22 10:00:00');
        Functions\when('absint')->alias(static fn($v) => abs((int) $v));
        Functions\when('sanitize_text_field')->alias(static fn($v) => trim((string) $v));
        Functions\when('sanitize_key')->alias(static fn($v) => strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)));
        Functions\when('get_user_meta')->justReturn([
            ['slug' => 'supporter', 'title' => 'Supporter', 'embers' => 500, 'perk' => 'Badge', 'advance_access' => false],
            ['slug' => 'patron', 'title' => 'Patron', 'embers' => 1500, 'perk' => 'Early chapters', 'advance_access' => true],
        ]);

        // Supporter tier has advance_access=false -> denied!
        $this->assertFalse(hw_author_membership_has_advance_access(42, 7));

        // Patron tier has advance_access=true -> allowed!
        $wpdb->tier_to_return = 'patron';
        $this->assertTrue(hw_author_membership_has_advance_access(42, 7));

        // Author always has access to own chapters.
        $this->assertTrue(hw_author_membership_has_advance_access(7, 7));
    }
}
