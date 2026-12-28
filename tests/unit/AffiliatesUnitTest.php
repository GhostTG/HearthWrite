<?php

use Brain\Monkey;
use Brain\Monkey\Functions;

/**
 * Pure-unit tests for Self-Serve Affiliate validation, HMAC cookie signing,
 * email self-referral normalization, locked commission math, and Stripe hook emission.
 */
final class AffiliatesUnitTest extends HearthwriteUnitTestCase {

    public static function set_up_before_class() {
        parent::set_up_before_class();
        if (!defined('ARRAY_A')) {
            define('ARRAY_A', 'ARRAY_A');
        }
        if (!defined('DAY_IN_SECONDS')) {
            define('DAY_IN_SECONDS', 86400);
        }
        if (!defined('HOUR_IN_SECONDS')) {
            define('HOUR_IN_SECONDS', 3600);
        }
        Monkey\setUp();
        Functions\when('add_action')->justReturn(true);
        Functions\when('add_filter')->justReturn(true);
        self::require_module('HearthWriteMonetizationLedger.php');
        self::require_module('HearthWriteStripeCheckout.php');
        self::require_module('HearthWriteStripeElements.php');
        self::require_module('HearthWriteAffiliates.php');
        Monkey\tearDown();
    }

    private function stub_common_wp_helpers(): void {
        Functions\when('absint')->alias(static fn($v) => abs((int) $v));
        Functions\when('sanitize_text_field')->alias(static fn($v) => trim((string) $v));
        Functions\when('sanitize_key')->alias(static fn($v) => strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)));
        Functions\when('esc_url_raw')->alias(static function ($url, $protocols = null) {
            $url = trim((string) $url);
            if (!preg_match('#^https?://#i', $url)) {
                return '';
            }
            return $url;
        });
        Functions\when('apply_filters')->alias(static fn($tag, $value) => $value);
        Functions\when('wp_salt')->justReturn('unit_test_auth_salt_1234567890');
        Functions\when('__')->returnArg();
        Functions\when('get_option')->justReturn([]);
    }

    public function test_code_validation_enforces_regex_and_reserved_blocklist(): void {
        $this->stub_common_wp_helpers();

        $good = hw_affiliate_validate_code('BookTube_2026-Ok');
        $this->assertTrue($good['ok']);
        $this->assertSame('booktube_2026-ok', $good['code']);

        // Too short, too long, invalid characters.
        $this->assertFalse(hw_affiliate_validate_code('ab')['ok']);
        $this->assertSame('invalid_code', hw_affiliate_validate_code('ab')['error']);
        $this->assertFalse(hw_affiliate_validate_code(str_repeat('a', 25))['ok']);
        $this->assertFalse(hw_affiliate_validate_code('bad code!')['ok']);
        $this->assertFalse(hw_affiliate_validate_code('../etc')['ok']);

        // Reserved handles blocked.
        foreach (['admin', 'hearthwrite', 'support', 'staff', 'official', 'root', 'api', 'login', 'register', 'studio', 'premium'] as $word) {
            $res = hw_affiliate_validate_code($word);
            $this->assertFalse($res['ok'], "Expected {$word} to be reserved");
            $this->assertSame('reserved_code', $res['error']);
        }
    }

    public function test_platform_and_channel_url_validation(): void {
        $this->stub_common_wp_helpers();

        // Optional empty values allowed.
        $this->assertTrue(hw_affiliate_validate_platform('')['ok']);
        $this->assertTrue(hw_affiliate_validate_channel_url('')['ok']);

        // Allowlisted platform accepted, arbitrary rejected.
        $this->assertTrue(hw_affiliate_validate_platform('YouTube')['ok']);
        $this->assertFalse(hw_affiliate_validate_platform('RandomSpamSite')['ok']);

        // Valid http(s) URL accepted; unsafe or malformed rejected.
        $this->assertTrue(hw_affiliate_validate_channel_url('https://youtube.com/@fantasyreader')['ok']);
        $this->assertFalse(hw_affiliate_validate_channel_url('javascript:alert(1)')['ok']);
        $this->assertFalse(hw_affiliate_validate_channel_url('ftp://example.com/file')['ok']);
        $this->assertFalse(hw_affiliate_validate_channel_url('not-a-url')['ok']);
        $this->assertFalse(hw_affiliate_validate_channel_url('https://example.com/' . str_repeat('a', 300))['ok']);
    }

    public function test_email_normalization_and_self_referral_block(): void {
        $this->stub_common_wp_helpers();

        $this->assertSame('writer@gmail.com', hw_affiliate_normalize_email('W.r.i.t.e.r+aff@googlemail.com'));
        $this->assertSame('writer@gmail.com', hw_affiliate_normalize_email('writer@gmail.com'));
        $this->assertSame('alice@example.org', hw_affiliate_normalize_email('Alice+alt@example.org'));

        $users = [
            10 => (object) ['ID' => 10, 'user_email' => 'author@gmail.com'],
            11 => (object) ['ID' => 11, 'user_email' => 'a.u.t.h.o.r+alt@googlemail.com'],
            12 => (object) ['ID' => 12, 'user_email' => 'reader@example.com'],
        ];
        Functions\when('get_userdata')->alias(static fn($id) => $users[(int) $id] ?? false);

        // Same user_id blocked.
        $this->assertTrue(hw_affiliate_is_self_referral(10, 10));
        // Same normalized Gmail address blocked.
        $this->assertTrue(hw_affiliate_is_self_referral(10, 11));
        // Missing user fails closed.
        $this->assertTrue(hw_affiliate_is_self_referral(10, 999));
        // Distinct user and distinct email allowed.
        $this->assertFalse(hw_affiliate_is_self_referral(10, 12));
    }

    public function test_hmac_cookie_signing_and_tamper_rejection(): void {
        $this->stub_common_wp_helpers();

        $now = 1766700000;
        $signed = hw_affiliate_sign_cookie('my_channel', $now);
        $parsed = hw_affiliate_parse_cookie($signed, $now + 3600);
        $this->assertNotNull($parsed);
        $this->assertSame('my_channel', $parsed['code']);
        $this->assertSame($now, $parsed['ts']);

        // Tampered code rejected.
        $parts = explode('.', $signed);
        $this->assertNull(hw_affiliate_parse_cookie('other_code.' . $parts[1] . '.' . $parts[2], $now + 10));

        // Tampered timestamp rejected.
        $this->assertNull(hw_affiliate_parse_cookie($parts[0] . '.' . ($now + 1) . '.' . $parts[2], $now + 10));

        // Tampered signature rejected.
        $bad_sig = substr($parts[2], 0, -1) . ($parts[2][63] === 'a' ? 'b' : 'a');
        $this->assertNull(hw_affiliate_parse_cookie($parts[0] . '.' . $parts[1] . '.' . $bad_sig, $now + 10));

        // Expired (> 30 days) rejected.
        $this->assertNull(hw_affiliate_parse_cookie($signed, $now + (31 * DAY_IN_SECONDS)));

        // Future-dated (> 5 min ahead) rejected.
        $future = hw_affiliate_sign_cookie('my_channel', $now + 600);
        $this->assertNull(hw_affiliate_parse_cookie($future, $now));
    }

    public function test_locked_commission_rates_and_cent_rounding(): void {
        $this->assertSame(2000, hw_affiliate_commission_rate_bps('reader_premium', 'standard'));
        $this->assertSame(2500, hw_affiliate_commission_rate_bps('reader_premium', 'partner'));
        $this->assertSame(2500, hw_affiliate_commission_rate_bps('author_premium', 'standard'));
        $this->assertSame(3000, hw_affiliate_commission_rate_bps('author_premium', 'partner'));
        $this->assertSame(1000, hw_affiliate_commission_rate_bps('ember_pack', 'standard'));
        $this->assertSame(1000, hw_affiliate_commission_rate_bps('ember_pack', 'partner'));
        $this->assertSame(0, hw_affiliate_commission_rate_bps('unknown', 'partner'));

        // Locked pricing math: $4.99 Reader, $9.99 Author, $24.99 Ember pack.
        $this->assertSame(100, hw_affiliate_calculate_commission_cents(499, 2000));
        $this->assertSame(125, hw_affiliate_calculate_commission_cents(499, 2500));
        $this->assertSame(250, hw_affiliate_calculate_commission_cents(999, 2500));
        $this->assertSame(300, hw_affiliate_calculate_commission_cents(999, 3000));
        $this->assertSame(250, hw_affiliate_calculate_commission_cents(2499, 1000));
        $this->assertSame(0, hw_affiliate_calculate_commission_cents(0, 2000));
    }

    public function test_stripe_checkout_and_invoice_hooks_emit_affiliate_events(): void {
        $this->stub_common_wp_helpers();
        Functions\when('hw_stripe_secret_key')->justReturn('sk_test_unit');
        Functions\when('hw_embers_credit_purchase')->justReturn(['ok' => true, 'duplicate' => false]);
        Functions\when('hw_subscription_upsert')->justReturn(true);
        Functions\when('update_user_meta')->justReturn(true);

        $fired = [];
        Functions\when('do_action')->alias(static function ($hook, ...$args) use (&$fired) {
            $fired[$hook][] = $args;
        });

        // 1. Hosted checkout Ember pack.
        $ok_emb = hw_stripe_handle_checkout_session_completed([
            'id' => 'cs_emb_1',
            'mode' => 'payment',
            'payment_status' => 'paid',
            'currency' => 'usd',
            'payment_intent' => 'pi_emb_99',
            'amount_total' => 2602,
            'metadata' => [
                'hw_kind' => 'ember_pack',
                'user_id' => '42',
                'pack_id' => 'ember_2500',
                'ember_amount' => '2500',
                'listed_cents' => '2499',
            ],
        ], 'evt_cs_1');
        $this->assertTrue($ok_emb);
        $this->assertArrayHasKey('hw_stripe_ember_pack_fulfilled', $fired);
        $emb_ctx = $fired['hw_stripe_ember_pack_fulfilled'][0][0];
        $this->assertSame(42, $emb_ctx['user_id']);
        $this->assertSame(2499, $emb_ctx['gross_cents']);
        $this->assertSame('stripe:pi:pi_emb_99', $emb_ctx['provider_event_id']);

        // 2. Invoice paid webhook for Author Premium renewal.
        $ok_inv = hw_stripe_payment_webhook_event(false, [
            'id' => 'evt_inv_1',
            'livemode' => false,
            'data' => [
                'object' => [
                    'id' => 'in_author_1',
                    'subscription' => 'sub_author_1',
                    'customer' => 'cus_1',
                    'amount_paid' => 999,
                    'payment_intent' => 'pi_sub_1',
                    'charge' => 'ch_sub_1',
                    'parent' => [
                        'subscription_details' => [
                            'subscription' => 'sub_author_1',
                            'metadata' => [
                                'user_id' => '42',
                                'plan_slug' => 'author_premium',
                            ],
                        ],
                    ],
                ],
            ],
        ], 'invoice.paid');
        $this->assertTrue($ok_inv);
        $this->assertArrayHasKey('hw_stripe_subscription_paid', $fired);
        $sub_ctx = $fired['hw_stripe_subscription_paid'][0][0];
        $this->assertSame(42, $sub_ctx['user_id']);
        $this->assertSame('author_premium', $sub_ctx['plan_slug']);
        $this->assertSame(999, $sub_ctx['gross_cents']);
        $this->assertSame('stripe:inv:in_author_1', $sub_ctx['provider_event_id']);
    }
}
