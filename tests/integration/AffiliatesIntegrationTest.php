<?php

/**
 * End-to-end integration tests for HearthWrite Self-Serve Affiliates:
 * - Migration 0014 & idempotent schema install
 * - Self-serve link creation (auto + custom + reserved/duplicate guards)
 * - ?ref= cookie capture, first-touch preservation, self-click block, IP click dedupe
 * - user_register signup attribution & email self-referral block
 * - Stripe subscription/ember commission math, 365d window, one-time ember bonus, idempotency
 * - 30-day hold maturation, refund/dispute voiding, auto-tier graduation (and admin pin)
 * - Stripe Connect payout reservation, $50 min enforcement, transfer failure rollback & success
 */
final class AffiliatesIntegrationTest extends HearthwriteTestCase {

    /** @var int */
    private $aff_user_id;

    /** @var int */
    private $aff2_user_id;

    /** @var int */
    private $buyer_user_id;

    public function set_up() {
        parent::set_up();
        delete_option('hw_affiliates_db_version');
        hw_affiliates_install();
        hw_affiliates_tables_ready(false, true);

        $this->aff_user_id = (int) self::factory()->user->create([
            'user_login' => 'creator_one',
            'user_email' => 'creator1@example.com',
        ]);
        $this->aff2_user_id = (int) self::factory()->user->create([
            'user_login' => 'creator_two',
            'user_email' => 'creator2@example.com',
        ]);
        $this->buyer_user_id = (int) self::factory()->user->create([
            'user_login' => 'referred_reader',
            'user_email' => 'reader1@example.com',
        ]);

        unset($_COOKIE[HW_AFF_COOKIE_NAME]);
        remove_all_filters('hw_affiliate_partner_threshold');
        remove_all_filters('hw_affiliate_payout_min_cents');
        remove_all_filters('hw_affiliate_execute_stripe_transfer');
        remove_all_filters('hw_stripe_connect_enabled');
    }

    public function tear_down() {
        unset($_COOKIE[HW_AFF_COOKIE_NAME]);
        remove_all_filters('hw_affiliate_partner_threshold');
        remove_all_filters('hw_affiliate_payout_min_cents');
        remove_all_filters('hw_affiliate_execute_stripe_transfer');
        remove_all_filters('hw_stripe_connect_enabled');
        parent::tear_down();
    }

    public function test_migration_0014_installs_both_tables(): void {
        $migrations = hw_schema_discover_migrations();
        $this->assertArrayHasKey(14, $migrations);
        $notes = call_user_func($migrations[14]['up']);
        $this->assertSame(['hw_affiliate_links', 'hw_affiliate_commissions'], $notes['tables']);
        $this->assertTrue(hw_affiliates_tables_ready());
    }

    public function test_self_serve_link_creation_custom_auto_reserved_and_duplicate(): void {
        // Reserved rejected.
        $res_reserved = hw_affiliate_create_link_for_user($this->aff_user_id, 'admin');
        $this->assertFalse($res_reserved['ok']);
        $this->assertSame('reserved_code', $res_reserved['code']);

        // Custom code succeeds immediately.
        $created = hw_affiliate_create_link_for_user(
            $this->aff_user_id,
            'BookClub_42',
            'YouTube',
            'https://youtube.com/@bookclub42'
        );
        $this->assertTrue($created['ok']);
        $this->assertTrue($created['created']);
        $this->assertSame('bookclub_42', $created['state']['code']);
        $this->assertSame('YouTube', $created['state']['platform']);
        $this->assertSame('https://youtube.com/@bookclub42', $created['state']['channel_url']);

        // Re-calling for same user is idempotent.
        $again = hw_affiliate_create_link_for_user($this->aff_user_id, 'different_code');
        $this->assertTrue($again['ok']);
        $this->assertFalse($again['created']);
        $this->assertSame('bookclub_42', $again['state']['code']);

        // Another user cannot take the same code.
        $dup = hw_affiliate_create_link_for_user($this->aff2_user_id, 'bookclub_42');
        $this->assertFalse($dup['ok']);
        $this->assertSame('code_taken', $dup['code']);

        // Another user with empty custom_code gets auto-generated code immediately.
        $auto = hw_affiliate_create_link_for_user($this->aff2_user_id);
        $this->assertTrue($auto['ok']);
        $this->assertTrue($auto['created']);
        $this->assertMatchesRegularExpression('/^[a-z0-9_-]{3,24}$/', $auto['state']['code']);
    }

    public function test_ref_visit_cookie_first_touch_self_click_and_click_dedupe(): void {
        hw_affiliate_create_link_for_user($this->aff_user_id, 'alpha_ref');
        hw_affiliate_create_link_for_user($this->aff2_user_id, 'beta_ref');

        // Self-click blocked.
        $self = hw_affiliate_process_ref_visit('alpha_ref', [
            'current_user_id' => $this->aff_user_id,
            'ip' => '203.0.113.10',
            'send_cookie' => false,
        ]);
        $this->assertFalse($self['tracked']);
        $this->assertSame('self_click', $self['reason']);

        // Guest visit sets cookie & increments click count once.
        $now = time();
        $first = hw_affiliate_process_ref_visit('alpha_ref', [
            'current_user_id' => 0,
            'existing_cookie' => '',
            'ip' => '203.0.113.11',
            'now' => $now,
            'send_cookie' => false,
        ]);
        $this->assertTrue($first['tracked']);
        $this->assertTrue($first['cookie_set']);
        $this->assertTrue($first['click_counted']);
        $cookie_a = (string) ($first['cookie_value'] ?? '');
        $this->assertNotNull(hw_affiliate_parse_cookie($cookie_a, $now));

        // Immediate refresh from same IP does NOT double-count click and preserves first-touch cookie.
        $refresh = hw_affiliate_process_ref_visit('alpha_ref', [
            'current_user_id' => 0,
            'existing_cookie' => $cookie_a,
            'ip' => '203.0.113.11',
            'now' => $now + 5,
            'send_cookie' => false,
        ]);
        $this->assertTrue($refresh['tracked']);
        $this->assertFalse($refresh['cookie_set']);
        $this->assertFalse($refresh['click_counted']);
        $this->assertSame('first_touch_preserved', $refresh['reason']);

        $link_a = hw_affiliate_get_link_by_code('alpha_ref');
        $this->assertSame(1, $link_a['clicks_count']);

        // Visiting affiliate B while holding valid cookie A preserves cookie A.
        $second_aff = hw_affiliate_process_ref_visit('beta_ref', [
            'current_user_id' => 0,
            'existing_cookie' => $cookie_a,
            'ip' => '203.0.113.11',
            'now' => $now + 10,
            'send_cookie' => false,
        ]);
        $this->assertTrue($second_aff['tracked']);
        $this->assertFalse($second_aff['cookie_set']);
        $this->assertSame('first_touch_preserved', $second_aff['reason']);

        // Suspended link is ignored.
        hw_affiliates_admin_toggle_status($link_a['id']);
        $suspended_visit = hw_affiliate_process_ref_visit('alpha_ref', [
            'current_user_id' => 0,
            'existing_cookie' => '',
            'ip' => '203.0.113.99',
            'send_cookie' => false,
        ]);
        $this->assertFalse($suspended_visit['tracked']);
        $this->assertSame('inactive_or_unknown', $suspended_visit['reason']);
    }

    public function test_signup_attribution_and_self_referral_email_block(): void {
        hw_affiliate_create_link_for_user($this->aff_user_id, 'signup_ref');
        $now = time();
        $cookie = hw_affiliate_sign_cookie('signup_ref', $now);

        // Self-referral alias email blocked.
        $alias_uid = (int) self::factory()->user->create([
            'user_login' => 'creator_one_alt',
            'user_email' => 'creator1+alt@example.com',
        ]);
        $blocked = hw_affiliate_attribute_signup($alias_uid, $cookie, $now + 30);
        $this->assertFalse($blocked['attributed']);
        $this->assertSame('self_referral_blocked', $blocked['reason']);
        $this->assertEmpty(get_user_meta($alias_uid, '_hw_referred_by', true));

        // Legitimate new user attributed via cookie.
        $ok = hw_affiliate_attribute_signup($this->buyer_user_id, $cookie, $now + 60);
        $this->assertTrue($ok['attributed']);
        $this->assertSame($this->aff_user_id, (int) get_user_meta($this->buyer_user_id, '_hw_referred_by', true));
        $this->assertSame('signup_ref', (string) get_user_meta($this->buyer_user_id, '_hw_referred_code', true));
        $this->assertSame($now + 60, (int) get_user_meta($this->buyer_user_id, '_hw_referred_at', true));

        $link = hw_affiliate_get_link_by_code('signup_ref');
        $this->assertSame(1, $link['signups_count']);
    }

    public function test_commissions_window_ember_once_idempotency_voiding_and_tier_graduation(): void {
        $created = hw_affiliate_create_link_for_user($this->aff_user_id, 'comm_ref');
        $link_id = (int) $created['state']['link']['id'];

        $signup_ts = time() - (10 * DAY_IN_SECONDS);
        $cookie = hw_affiliate_sign_cookie('comm_ref', $signup_ts);
        hw_affiliate_attribute_signup($this->buyer_user_id, $cookie, $signup_ts);

        // 1. Reader Premium ($4.99) at Standard tier -> 20% = 100 cents.
        $r1 = hw_affiliate_record_commission([
            'referred_user_id' => $this->buyer_user_id,
            'event_type' => 'reader_premium',
            'provider_event_id' => 'stripe:inv:in_reader_m1',
            'gross_cents' => 499,
            'secondary_refs' => ['ch_reader_m1', 'pi_reader_m1'],
            'now' => $signup_ts + DAY_IN_SECONDS,
        ]);
        $this->assertTrue($r1['ok']);
        $this->assertFalse($r1['duplicate']);
        $this->assertSame(2000, $r1['rate_bps']);
        $this->assertSame(100, $r1['commission_cents']);

        // Replay of exact provider_event_id is idempotent.
        $r1_dup = hw_affiliate_record_commission([
            'referred_user_id' => $this->buyer_user_id,
            'event_type' => 'reader_premium',
            'provider_event_id' => 'stripe:inv:in_reader_m1',
            'gross_cents' => 499,
            'now' => $signup_ts + DAY_IN_SECONDS,
        ]);
        $this->assertTrue($r1_dup['ok']);
        $this->assertTrue($r1_dup['duplicate']);

        // 2. Author Premium ($9.99) outside 365-day window is rejected.
        $expired = hw_affiliate_record_commission([
            'referred_user_id' => $this->buyer_user_id,
            'event_type' => 'author_premium',
            'provider_event_id' => 'stripe:inv:in_author_late',
            'gross_cents' => 999,
            'now' => $signup_ts + (366 * DAY_IN_SECONDS),
        ]);
        $this->assertFalse($expired['ok']);
        $this->assertSame('window_expired', $expired['reason']);

        // 3. First Ember Pack Bonus ($24.99) -> 10% = 250 cents; second Ember pack blocked.
        $e1 = hw_affiliate_record_commission([
            'referred_user_id' => $this->buyer_user_id,
            'event_type' => 'ember_pack',
            'provider_event_id' => 'stripe:pi:pi_emb_first',
            'gross_cents' => 2499,
            'now' => $signup_ts + (2 * DAY_IN_SECONDS),
        ]);
        $this->assertTrue($e1['ok']);
        $this->assertSame(1000, $e1['rate_bps']);
        $this->assertSame(250, $e1['commission_cents']);

        $e2 = hw_affiliate_record_commission([
            'referred_user_id' => $this->buyer_user_id,
            'event_type' => 'ember_pack',
            'provider_event_id' => 'stripe:pi:pi_emb_second',
            'gross_cents' => 4999,
            'now' => $signup_ts + (3 * DAY_IN_SECONDS),
        ]);
        $this->assertFalse($e2['ok']);
        $this->assertSame('ember_bonus_already_awarded', $e2['reason']);

        // 4. Refund webhook voids pending commission via secondary charge reference!
        hw_affiliate_on_stripe_risk_event('charge.refunded', [
            'id' => 'ch_reader_m1',
            'payment_intent' => 'pi_reader_m1',
        ], 'evt_refund_1');

        $state_after_refund = hw_affiliate_get_dashboard_state($this->aff_user_id);
        $this->assertSame(250, $state_after_refund['stats']['pending_cents']);
        $this->assertSame(1, $state_after_refund['stats']['conversions']);

        // 5. Auto-tier graduation at threshold (verify default = 25, test with threshold = 2).
        $this->assertSame(25, hw_affiliate_partner_threshold());
        add_filter('hw_affiliate_partner_threshold', static fn() => 2);

        $buyer2 = (int) self::factory()->user->create(['user_email' => 'reader2@example.com']);
        hw_affiliate_attribute_signup($buyer2, $cookie, $signup_ts);
        $r_b2 = hw_affiliate_record_commission([
            'referred_user_id' => $buyer2,
            'event_type' => 'author_premium',
            'provider_event_id' => 'stripe:inv:in_b2_m1',
            'gross_cents' => 999,
            'now' => $signup_ts + (4 * DAY_IN_SECONDS),
        ]);
        $this->assertTrue($r_b2['ok']);
        $this->assertSame(2500, $r_b2['rate_bps']); // Standard 25% on conversion #2

        // Link should now be auto-promoted to Partner (2 distinct conversions >= threshold 2)!
        $promoted_link = hw_affiliate_get_link_by_id($link_id);
        $this->assertSame('partner', $promoted_link['tier']);
        $this->assertSame(2, $promoted_link['conversions_count']);

        // Next renewal earns Partner rate (30% = 3000 bps -> 300 cents)!
        $r_b2_m2 = hw_affiliate_record_commission([
            'referred_user_id' => $buyer2,
            'event_type' => 'author_premium',
            'provider_event_id' => 'stripe:inv:in_b2_m2',
            'gross_cents' => 999,
            'now' => $signup_ts + (35 * DAY_IN_SECONDS),
        ]);
        $this->assertTrue($r_b2_m2['ok']);
        $this->assertSame(3000, $r_b2_m2['rate_bps']);
        $this->assertSame(300, $r_b2_m2['commission_cents']);

        // Admin pin to standard blocks auto-re-promotion.
        hw_affiliates_admin_toggle_tier($link_id);
        $this->assertSame('standard', hw_affiliate_get_link_by_id($link_id)['tier']);
        hw_affiliate_sync_link_conversions_and_tier($link_id);
        $this->assertSame('standard', hw_affiliate_get_link_by_id($link_id)['tier']);
    }

    public function test_30_day_hold_maturation_and_stripe_connect_payout_lifecycle(): void {
        hw_affiliate_create_link_for_user($this->aff_user_id, 'payout_ref');
        $old_ts = time() - (40 * DAY_IN_SECONDS);
        $cookie = hw_affiliate_sign_cookie('payout_ref', $old_ts);
        hw_affiliate_attribute_signup($this->buyer_user_id, $cookie, $old_ts);

        // Seed a mature commission of $60.00 (6000 cents, Author Premium annual $240 * 25% = $60).
        $rec = hw_affiliate_record_commission([
            'referred_user_id' => $this->buyer_user_id,
            'event_type' => 'author_premium',
            'provider_event_id' => 'stripe:inv:in_mature_60',
            'gross_cents' => 24000,
            'now' => $old_ts + DAY_IN_SECONDS, // available_at = 9 days ago!
        ]);
        $this->assertTrue($rec['ok']);
        $this->assertSame(6000, $rec['commission_cents']);

        // Promote mature commissions flips pending -> payable.
        $promoted = hw_affiliate_promote_mature_commissions($this->aff_user_id);
        $this->assertSame(1, $promoted);
        $state = hw_affiliate_get_dashboard_state($this->aff_user_id);
        $this->assertSame(0, $state['stats']['pending_cents']);
        $this->assertSame(6000, $state['stats']['payable_cents']);

        // Without Stripe configured, payout returns connect_disabled cleanly.
        $no_stripe = hw_affiliate_request_payout_for_user($this->aff_user_id);
        $this->assertFalse($no_stripe['ok']);
        $this->assertSame('connect_disabled', $no_stripe['code']);

        // Stub Stripe Connect configured + onboarded, test failed transfer rolls back reservation.
        add_filter('hw_affiliate_payout_min_cents', static fn() => 5000);
        update_user_meta($this->aff_user_id, 'hw_stripe_connect_account_id', 'acct_test_aff_1');

        $orig_pre = static function ($pre, $args, $url) {
            if (strpos((string) $url, 'api.stripe.com/v1/accounts/acct_test_aff_1') !== false) {
                return [
                    'response' => ['code' => 200],
                    'body' => wp_json_encode([
                        'id' => 'acct_test_aff_1',
                        'charges_enabled' => true,
                        'payouts_enabled' => true,
                        'details_submitted' => true,
                    ]),
                ];
            }
            return $pre;
        };
        add_filter('pre_http_request', $orig_pre, 10, 3);

        // Temporarily expose test keys via env so hw_monetization_stripe_configured() returns true.
        $prev_pk = getenv('HW_STRIPE_PUBLISHABLE_KEY');
        $prev_sk = getenv('HW_STRIPE_SECRET_KEY');
        putenv('HW_STRIPE_PUBLISHABLE_KEY=pk_test_aff');
        putenv('HW_STRIPE_SECRET_KEY=sk_test_aff');

        try {
            // 1. Failed transfer releases reservation so payable stays 6000.
            $fail_cb = static fn($pre, $payload, $batch) => ['ok' => false, 'error' => 'insufficient_platform_balance', 'data' => []];
            add_filter('hw_affiliate_execute_stripe_transfer', $fail_cb, 10, 3);
            $failed = hw_affiliate_request_payout_for_user($this->aff_user_id);
            remove_filter('hw_affiliate_execute_stripe_transfer', $fail_cb, 10);
            $this->assertFalse($failed['ok']);
            $this->assertSame('transfer_failed', $failed['code']);
            $this->assertSame(6000, hw_affiliate_get_dashboard_state($this->aff_user_id)['stats']['payable_cents']);

            // 2. Successful transfer marks rows paid with payout_ref & paid_at.
            $ok_cb = static fn($pre, $payload, $batch) => ['ok' => true, 'data' => ['id' => 'tr_aff_success_1']];
            add_filter('hw_affiliate_execute_stripe_transfer', $ok_cb, 10, 3);
            $paid = hw_affiliate_request_payout_for_user($this->aff_user_id);
            remove_filter('hw_affiliate_execute_stripe_transfer', $ok_cb, 10);

            $this->assertTrue($paid['ok']);
            $this->assertSame('tr_aff_success_1', $paid['transfer_id']);
            $this->assertSame(6000, $paid['amount_cents']);
            $this->assertSame(0, $paid['state']['stats']['payable_cents']);
            $this->assertSame(6000, $paid['state']['stats']['paid_cents']);

            // 3. Second payout call immediately fails below_minimum (zero double-pay!).
            $second = hw_affiliate_request_payout_for_user($this->aff_user_id);
            $this->assertFalse($second['ok']);
            $this->assertSame('below_minimum', $second['code']);

            // 4. Late dispute against already-paid commission MUST NOT void paid row.
            hw_affiliate_on_stripe_risk_event('charge.dispute.created', ['invoice' => 'in_mature_60'], 'evt_disp_paid');
            $this->assertSame(6000, hw_affiliate_get_dashboard_state($this->aff_user_id)['stats']['paid_cents']);
        } finally {
            remove_filter('pre_http_request', $orig_pre, 10);
            putenv($prev_pk !== false ? "HW_STRIPE_PUBLISHABLE_KEY={$prev_pk}" : 'HW_STRIPE_PUBLISHABLE_KEY');
            putenv($prev_sk !== false ? "HW_STRIPE_SECRET_KEY={$prev_sk}" : 'HW_STRIPE_SECRET_KEY');
        }
    }

    public function test_duplicate_replay_caches_secondary_refs_and_late_dispute_voids_unpaid_payable(): void {
        hw_affiliate_create_link_for_user($this->aff_user_id, 'dispute_ref');
        $old_ts = time() - (35 * DAY_IN_SECONDS);
        $cookie = hw_affiliate_sign_cookie('dispute_ref', $old_ts);
        hw_affiliate_attribute_signup($this->buyer_user_id, $cookie, $old_ts);

        // 1. Checkout-first insert WITHOUT charge_id / payment_intent_id.
        $first = hw_affiliate_record_commission([
            'referred_user_id' => $this->buyer_user_id,
            'event_type' => 'reader_premium',
            'provider_event_id' => 'stripe:inv:in_dup_dispute',
            'gross_cents' => 499,
            'secondary_refs' => ['in_dup_dispute'],
            'now' => $old_ts + DAY_IN_SECONDS,
        ]);
        $this->assertTrue($first['ok']);
        $this->assertFalse($first['duplicate']);

        // 2. invoice.paid duplicate arrives with charge_id + payment_intent_id; must still cache secondary_refs!
        $dup = hw_affiliate_record_commission([
            'referred_user_id' => $this->buyer_user_id,
            'event_type' => 'reader_premium',
            'provider_event_id' => 'stripe:inv:in_dup_dispute',
            'gross_cents' => 499,
            'secondary_refs' => ['in_dup_dispute', 'ch_dup_dispute', 'pi_dup_dispute'],
            'now' => $old_ts + DAY_IN_SECONDS + 5,
        ]);
        $this->assertTrue($dup['ok']);
        $this->assertTrue($dup['duplicate']);

        // 3. Commission matures pending -> payable (unpaid, payout_ref = '').
        $this->assertSame(1, hw_affiliate_promote_mature_commissions($this->aff_user_id));
        $this->assertSame(100, hw_affiliate_get_dashboard_state($this->aff_user_id)['stats']['payable_cents']);

        // 4. Late charge.dispute.created (carries ONLY charge + payment_intent, no invoice) voids unpaid payable row!
        hw_affiliate_on_stripe_risk_event('charge.dispute.created', [
            'id' => 'dp_late_1',
            'charge' => 'ch_dup_dispute',
            'payment_intent' => 'pi_dup_dispute',
        ], 'evt_disp_late_1');

        $after = hw_affiliate_get_dashboard_state($this->aff_user_id);
        $this->assertSame(0, $after['stats']['payable_cents']);
        $this->assertSame(0, $after['stats']['pending_cents']);
        $this->assertSame(0, $after['stats']['conversions']);
    }
}
