<?php
/**
 * Self-Serve Affiliates CLI end-to-end verification against local WordPress + MariaDB.
 *
 * Cleans up every synthetic user, link, commission, and transient in a finally block
 * so the local database stays spotless.
 *
 * Usage:
 *   php tests/affiliates-cli-verify.php
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$hw_aff_repo_root = dirname(__DIR__);
$hw_aff_wp_load = $hw_aff_repo_root . '/wp-load.php';
if (!is_readable($hw_aff_wp_load)) {
    $fallback = '/home/tre/dev/HearthWrite/wp-load.php';
    if (is_readable($fallback)) {
        $hw_aff_wp_load = $fallback;
    } else {
        fwrite(STDERR, "ERROR: Could not locate wp-load.php\n");
        exit(2);
    }
}

if (!isset($_SERVER['HTTP_HOST'])) {
    $_SERVER['HTTP_HOST'] = 'localhost';
}
if (!isset($_SERVER['REQUEST_URI'])) {
    $_SERVER['REQUEST_URI'] = '/WordPressWebsite/';
}
if (!isset($_SERVER['REMOTE_ADDR'])) {
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
}

require_once $hw_aff_wp_load;
require_once ABSPATH . 'wp-admin/includes/user.php';

// Ensure we test the current checkout's affiliate module and migration.
$hw_aff_module = $hw_aff_repo_root . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteAffiliates.php';
if (!function_exists('hw_affiliates_install') && is_readable($hw_aff_module)) {
    require_once $hw_aff_module;
}

$hw_aff_passed = 0;
$hw_aff_failed = 0;
$hw_aff_assert = static function (bool $cond, string $label) use (&$hw_aff_passed, &$hw_aff_failed): void {
    if ($cond) {
        $hw_aff_passed++;
        fwrite(STDOUT, "[PASS] {$label}\n");
    } else {
        $hw_aff_failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
};

$hw_aff_created_users = [];
$hw_aff_created_link_ids = [];
$hw_aff_created_comm_ids = [];
$hw_aff_transients = [];

$hw_aff_prev_pk = getenv('HW_STRIPE_PUBLISHABLE_KEY');
$hw_aff_prev_sk = getenv('HW_STRIPE_SECRET_KEY');

try {
    // 1. Run migration 0014 idempotently (without bumping hw_schema_version outside migrate CLI).
    $migration_file = $hw_aff_repo_root . '/infra/migrations/0014-affiliates.php';
    $migration = require $migration_file;
    $notes = is_array($migration) && isset($migration['up']) && is_callable($migration['up'])
        ? call_user_func($migration['up'])
        : [];
    $hw_aff_assert(
        is_array($notes) && ($notes['tables'] ?? []) === ['hw_affiliate_links', 'hw_affiliate_commissions'],
        '0014-affiliates.php migration ran cleanly'
    );
    $hw_aff_assert(hw_affiliates_tables_ready(), 'hw_affiliate_links and hw_affiliate_commissions tables exist');

    // Create isolated synthetic test users.
    $suffix = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
    $aff1_id = (int) wp_insert_user([
        'user_login' => 'hw_aff_t1_' . $suffix,
        'user_pass' => wp_generate_password(20, true, true),
        'user_email' => 'hw-aff-t1-' . $suffix . '@example.test',
        'display_name' => 'Aff Tester One',
    ]);
    $aff2_id = (int) wp_insert_user([
        'user_login' => 'hw_aff_t2_' . $suffix,
        'user_pass' => wp_generate_password(20, true, true),
        'user_email' => 'hw-aff-t2-' . $suffix . '@example.test',
        'display_name' => 'Aff Tester Two',
    ]);
    $self_alias_id = (int) wp_insert_user([
        'user_login' => 'hw_aff_self_' . $suffix,
        'user_pass' => wp_generate_password(20, true, true),
        'user_email' => 'hw-aff-t1-' . $suffix . '+alt@example.test',
        'display_name' => 'Self Alias',
    ]);
    $hw_aff_created_users = array_values(array_filter([$aff1_id, $aff2_id, $self_alias_id], static fn($id) => $id > 0));
    $hw_aff_assert(count($hw_aff_created_users) === 3, 'Created 3 synthetic users');

    // 2. Self-serve link creation (reserved rejected, custom created, duplicate rejected, auto created).
    $reserved = hw_affiliate_create_link_for_user($aff1_id, 'hearthwrite');
    $hw_aff_assert(empty($reserved['ok']) && ($reserved['code'] ?? '') === 'reserved_code', 'Reserved code rejected');

    $code1 = 'aff1_' . $suffix;
    $create1 = hw_affiliate_create_link_for_user($aff1_id, $code1, 'YouTube', 'https://youtube.com/@afftester');
    $link1_id = (int) ($create1['state']['link']['id'] ?? 0);
    if ($link1_id > 0) {
        $hw_aff_created_link_ids[] = $link1_id;
    }
    $hw_aff_assert(!empty($create1['ok']) && !empty($create1['created']) && ($create1['state']['code'] ?? '') === $code1, 'Custom self-serve link created');

    $dup_code = hw_affiliate_create_link_for_user($aff2_id, $code1);
    $hw_aff_assert(empty($dup_code['ok']) && ($dup_code['code'] ?? '') === 'code_taken', 'Duplicate custom code rejected with 409');

    $create2 = hw_affiliate_create_link_for_user($aff2_id, '');
    $link2_id = (int) ($create2['state']['link']['id'] ?? 0);
    if ($link2_id > 0) {
        $hw_aff_created_link_ids[] = $link2_id;
    }
    $code2 = (string) ($create2['state']['code'] ?? '');
    $hw_aff_assert(!empty($create2['ok']) && preg_match('/^[a-z0-9_-]{3,24}$/', $code2) === 1, 'Auto-generated affiliate code created');

    // 3. ?ref= tracking: self-click blocked, guest click counted once, refresh deduped, first-touch preserved.
    $test_ip = '198.51.100.' . random_int(10, 240);
    $hw_aff_transients[] = 'hw_aff_clk_' . substr(hash('sha256', $link1_id . '|' . $test_ip . '|' . hw_affiliate_cookie_secret()), 0, 24);
    $hw_aff_transients[] = 'hw_aff_clk_' . substr(hash('sha256', $link2_id . '|' . $test_ip . '|' . hw_affiliate_cookie_secret()), 0, 24);

    $self_click = hw_affiliate_process_ref_visit($code1, ['current_user_id' => $aff1_id, 'ip' => $test_ip, 'send_cookie' => false]);
    $hw_aff_assert(!$self_click['tracked'] && $self_click['reason'] === 'self_click', 'Self-click blocked');

    $now = time();
    $v1 = hw_affiliate_process_ref_visit($code1, ['current_user_id' => 0, 'existing_cookie' => '', 'ip' => $test_ip, 'now' => $now, 'send_cookie' => false]);
    $cookie1 = (string) ($v1['cookie_value'] ?? '');
    $v1_refresh = hw_affiliate_process_ref_visit($code1, ['current_user_id' => 0, 'existing_cookie' => $cookie1, 'ip' => $test_ip, 'now' => $now + 5, 'send_cookie' => false]);
    $v2_other = hw_affiliate_process_ref_visit($code2, ['current_user_id' => 0, 'existing_cookie' => $cookie1, 'ip' => $test_ip, 'now' => $now + 10, 'send_cookie' => false]);
    $link1_after_click = hw_affiliate_get_link_by_id($link1_id);

    $hw_aff_assert(
        $v1['tracked'] && $v1['cookie_set'] && $v1['click_counted']
        && !$v1_refresh['click_counted'] && !$v1_refresh['cookie_set']
        && !$v2_other['cookie_set'] && $v2_other['reason'] === 'first_touch_preserved'
        && ($link1_after_click['clicks_count'] ?? 0) === 1,
        'Cookie capture, click dedupe, and first-touch preservation verified'
    );

    // 4. Signup attribution via real user_register hook + self-referral email block.
    $self_reg = hw_affiliate_attribute_signup($self_alias_id, $cookie1, $now + 15);
    $hw_aff_assert(!$self_reg['attributed'] && $self_reg['reason'] === 'self_referral_blocked', 'Email +tag self-referral blocked at signup');

    $_COOKIE[HW_AFF_COOKIE_NAME] = $cookie1;
    $buyer1_id = (int) wp_insert_user([
        'user_login' => 'hw_aff_b1_' . $suffix,
        'user_pass' => wp_generate_password(20, true, true),
        'user_email' => 'hw-aff-b1-' . $suffix . '@example.test',
        'display_name' => 'Referred Buyer One',
    ]);
    unset($_COOKIE[HW_AFF_COOKIE_NAME]);
    if ($buyer1_id > 0) {
        $hw_aff_created_users[] = $buyer1_id;
    }
    $hw_aff_assert(
        (int) get_user_meta($buyer1_id, '_hw_referred_by', true) === $aff1_id
        && (string) get_user_meta($buyer1_id, '_hw_referred_code', true) === $code1
        && (hw_affiliate_get_link_by_id($link1_id)['signups_count'] ?? 0) === 1,
        'Real wp_insert_user/user_register hook attributed buyer and incremented signups_count'
    );

    // 5. Stripe commissions: Reader Premium 20%, idempotency, First Ember Pack 10% once, refund voiding.
    $c_reader = hw_affiliate_record_commission([
        'referred_user_id' => $buyer1_id,
        'event_type' => 'reader_premium',
        'provider_event_id' => 'stripe:inv:in_cli_r1_' . $suffix,
        'gross_cents' => 499,
        'secondary_refs' => ['ch_cli_r1_' . $suffix],
        'now' => $now + 60,
    ]);
    if ($c_reader['commission_id'] > 0) {
        $hw_aff_created_comm_ids[] = $c_reader['commission_id'];
    }
    $hw_aff_transients[] = hw_affiliate_tx_lookup_key('ch_cli_r1_' . $suffix);

    $c_reader_dup = hw_affiliate_record_commission([
        'referred_user_id' => $buyer1_id,
        'event_type' => 'reader_premium',
        'provider_event_id' => 'stripe:inv:in_cli_r1_' . $suffix,
        'gross_cents' => 499,
        'now' => $now + 65,
    ]);
    $hw_aff_assert(
        $c_reader['ok'] && $c_reader['rate_bps'] === 2000 && $c_reader['commission_cents'] === 100
        && $c_reader_dup['ok'] && $c_reader_dup['duplicate'],
        'Reader Premium 20% commission recorded & UNIQUE(provider_event_id) deduplicated'
    );

    $c_ember1 = hw_affiliate_record_commission([
        'referred_user_id' => $buyer1_id,
        'event_type' => 'ember_pack',
        'provider_event_id' => 'stripe:pi:pi_cli_e1_' . $suffix,
        'gross_cents' => 2499,
        'now' => $now + 70,
    ]);
    if ($c_ember1['commission_id'] > 0) {
        $hw_aff_created_comm_ids[] = $c_ember1['commission_id'];
    }
    $c_ember2 = hw_affiliate_record_commission([
        'referred_user_id' => $buyer1_id,
        'event_type' => 'ember_pack',
        'provider_event_id' => 'stripe:pi:pi_cli_e2_' . $suffix,
        'gross_cents' => 4999,
        'now' => $now + 75,
    ]);
    $hw_aff_assert(
        $c_ember1['ok'] && $c_ember1['rate_bps'] === 1000 && $c_ember1['commission_cents'] === 250
        && !$c_ember2['ok'] && $c_ember2['reason'] === 'ember_bonus_already_awarded',
        'First Ember Pack 10% bonus awarded strictly once per referred buyer'
    );

    // Void Reader Premium via charge.refunded hook.
    do_action('hw_stripe_risk_event', 'charge.refunded', ['id' => 'ch_cli_r1_' . $suffix], 'evt_cli_ref_' . $suffix);
    $st_after_void = hw_affiliate_get_dashboard_state($aff1_id);
    $hw_aff_assert(($st_after_void['stats']['pending_cents'] ?? -1) === 250, 'Refund webhook voided pending Reader Premium commission');

    // 6. Auto-tier graduation at threshold + Partner 30% Author Premium + 30-day maturation + Stripe payout.
    $thr_cb = static fn() => 2;
    add_filter('hw_affiliate_partner_threshold', $thr_cb);

    $buyer2_id = (int) wp_insert_user([
        'user_login' => 'hw_aff_b2_' . $suffix,
        'user_pass' => wp_generate_password(20, true, true),
        'user_email' => 'hw-aff-b2-' . $suffix . '@example.test',
        'display_name' => 'Referred Buyer Two',
    ]);
    if ($buyer2_id > 0) {
        $hw_aff_created_users[] = $buyer2_id;
    }
    $old_ts = $now - (40 * DAY_IN_SECONDS);
    $old_cookie = hw_affiliate_sign_cookie($code1, $old_ts);
    hw_affiliate_attribute_signup($buyer2_id, $old_cookie, $old_ts);

    $c_mature = hw_affiliate_record_commission([
        'referred_user_id' => $buyer2_id,
        'event_type' => 'author_premium',
        'provider_event_id' => 'stripe:inv:in_cli_a1_' . $suffix,
        'gross_cents' => 24000,
        'now' => $old_ts + DAY_IN_SECONDS,
    ]);
    if ($c_mature['commission_id'] > 0) {
        $hw_aff_created_comm_ids[] = $c_mature['commission_id'];
    }
    remove_filter('hw_affiliate_partner_threshold', $thr_cb);

    $hw_aff_assert(
        $c_mature['ok'] && $c_mature['commission_cents'] === 6000
        && (hw_affiliate_get_link_by_id($link1_id)['tier'] ?? '') === 'partner',
        'Auto-tier graduation promoted standard -> partner at threshold'
    );

    $c_partner_sub = hw_affiliate_record_commission([
        'referred_user_id' => $buyer2_id,
        'event_type' => 'author_premium',
        'provider_event_id' => 'stripe:inv:in_cli_a2_' . $suffix,
        'gross_cents' => 999,
        'now' => $now + 80,
    ]);
    if ($c_partner_sub['commission_id'] > 0) {
        $hw_aff_created_comm_ids[] = $c_partner_sub['commission_id'];
    }
    $hw_aff_assert(
        $c_partner_sub['ok'] && $c_partner_sub['rate_bps'] === 3000 && $c_partner_sub['commission_cents'] === 300,
        'Partner tier Author Premium earns 30% (3000 bps)'
    );

    // Mature 30d hold -> payable ($60.00), execute mocked Stripe Transfer, verify double-payout block.
    $promoted_cnt = hw_affiliate_promote_mature_commissions($aff1_id);
    $hw_aff_assert($promoted_cnt === 1, '30-day maturation promoted mature commission to payable');

    update_user_meta($aff1_id, 'hw_stripe_connect_account_id', 'acct_cli_' . $suffix);
    putenv('HW_STRIPE_PUBLISHABLE_KEY=pk_test_cli');
    putenv('HW_STRIPE_SECRET_KEY=sk_test_cli');
    $http_cb = static function ($pre, $args, $url) use ($suffix) {
        if (strpos((string) $url, 'api.stripe.com/v1/accounts/acct_cli_' . $suffix) !== false) {
            return [
                'response' => ['code' => 200],
                'body' => wp_json_encode(['id' => 'acct_cli_' . $suffix, 'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true]),
            ];
        }
        return $pre;
    };
    add_filter('pre_http_request', $http_cb, 10, 3);

    $fail_cb = static fn($pre, $payload, $batch) => ['ok' => false, 'error' => 'simulated_stripe_error', 'data' => []];
    add_filter('hw_affiliate_execute_stripe_transfer', $fail_cb, 10, 3);
    $payout_fail = hw_affiliate_request_payout_for_user($aff1_id);
    remove_filter('hw_affiliate_execute_stripe_transfer', $fail_cb, 10);

    $ok_cb = static fn($pre, $payload, $batch) => ['ok' => true, 'data' => ['id' => 'tr_cli_ok_' . $suffix]];
    add_filter('hw_affiliate_execute_stripe_transfer', $ok_cb, 10, 3);
    $payout_ok = hw_affiliate_request_payout_for_user($aff1_id);
    remove_filter('hw_affiliate_execute_stripe_transfer', $ok_cb, 10);
    $payout_again = hw_affiliate_request_payout_for_user($aff1_id);
    remove_filter('pre_http_request', $http_cb, 10);

    $hw_aff_assert(
        empty($payout_fail['ok']) && ($payout_fail['code'] ?? '') === 'transfer_failed'
        && !empty($payout_ok['ok']) && ($payout_ok['transfer_id'] ?? '') === 'tr_cli_ok_' . $suffix
        && ($payout_ok['state']['stats']['paid_cents'] ?? 0) === 6000
        && ($payout_ok['state']['stats']['payable_cents'] ?? -1) === 0
        && empty($payout_again['ok']) && ($payout_again['code'] ?? '') === 'below_minimum',
        'Payout rollback on Stripe failure, success finalization, and double-payout block verified'
    );

    // 7. Duplicate replay secondary_refs caching + late dispute voiding unpaid matured payable row (without voiding paid row).
    $c_late_first = hw_affiliate_record_commission([
        'referred_user_id' => $buyer2_id,
        'event_type' => 'reader_premium',
        'provider_event_id' => 'stripe:inv:in_cli_late_' . $suffix,
        'gross_cents' => 499,
        'secondary_refs' => ['in_cli_late_' . $suffix],
        'now' => $old_ts + (2 * DAY_IN_SECONDS),
    ]);
    if ($c_late_first['commission_id'] > 0) {
        $hw_aff_created_comm_ids[] = $c_late_first['commission_id'];
    }
    $c_late_dup = hw_affiliate_record_commission([
        'referred_user_id' => $buyer2_id,
        'event_type' => 'reader_premium',
        'provider_event_id' => 'stripe:inv:in_cli_late_' . $suffix,
        'gross_cents' => 499,
        'secondary_refs' => ['in_cli_late_' . $suffix, 'ch_cli_late_' . $suffix, 'pi_cli_late_' . $suffix],
        'now' => $old_ts + (2 * DAY_IN_SECONDS) + 5,
    ]);
    $hw_aff_transients[] = hw_affiliate_tx_lookup_key('in_cli_late_' . $suffix);
    $hw_aff_transients[] = hw_affiliate_tx_lookup_key('ch_cli_late_' . $suffix);
    $hw_aff_transients[] = hw_affiliate_tx_lookup_key('pi_cli_late_' . $suffix);

    $matured_late = hw_affiliate_promote_mature_commissions($aff1_id);
    $payable_before_dispute = (int) (hw_affiliate_get_dashboard_state($aff1_id)['stats']['payable_cents'] ?? 0);

    // Late charge.dispute.created carrying ONLY charge + payment_intent (no invoice) must void unpaid payable row.
    do_action('hw_stripe_risk_event', 'charge.dispute.created', [
        'id' => 'dp_cli_late_' . $suffix,
        'charge' => 'ch_cli_late_' . $suffix,
        'payment_intent' => 'pi_cli_late_' . $suffix,
    ], 'evt_cli_disp_late_' . $suffix);

    // Dispute against already-paid invoice must NOT alter paid_cents.
    do_action('hw_stripe_risk_event', 'charge.dispute.created', [
        'id' => 'dp_cli_paid_' . $suffix,
        'invoice' => 'in_cli_a1_' . $suffix,
    ], 'evt_cli_disp_paid_' . $suffix);

    $st_after_late_dispute = hw_affiliate_get_dashboard_state($aff1_id);
    $hw_aff_assert(
        $c_late_first['ok'] && $c_late_dup['ok'] && $c_late_dup['duplicate']
        && $matured_late === 1 && $payable_before_dispute > 0
        && ($st_after_late_dispute['stats']['payable_cents'] ?? -1) === 0
        && ($st_after_late_dispute['stats']['paid_cents'] ?? 0) === 6000,
        'Duplicate replay secondary_refs + late dispute voiding unpaid payable (preserving paid) verified'
    );

    // 8. Admin suspend & reactivate kill-switch.
    $susp = hw_affiliates_admin_toggle_status($link1_id);
    $react = hw_affiliates_admin_toggle_status($link1_id);
    $hw_aff_assert($susp === 'suspended' && $react === 'active', 'Admin suspend/reactivate kill-switch verified');
} finally {
    putenv($hw_aff_prev_pk !== false ? "HW_STRIPE_PUBLISHABLE_KEY={$hw_aff_prev_pk}" : 'HW_STRIPE_PUBLISHABLE_KEY');
    putenv($hw_aff_prev_sk !== false ? "HW_STRIPE_SECRET_KEY={$hw_aff_prev_sk}" : 'HW_STRIPE_SECRET_KEY');

    global $wpdb;
    if ($hw_aff_created_comm_ids !== [] && function_exists('hw_affiliates_commissions_table')) {
        $ct = hw_affiliates_commissions_table();
        foreach ($hw_aff_created_comm_ids as $cid) {
            $wpdb->delete($ct, ['id' => (int) $cid], ['%d']);
        }
    }
    if ($hw_aff_created_link_ids !== [] && function_exists('hw_affiliates_links_table')) {
        $lt = hw_affiliates_links_table();
        foreach ($hw_aff_created_link_ids as $lid) {
            $wpdb->delete($lt, ['id' => (int) $lid], ['%d']);
        }
    }
    foreach ($hw_aff_transients as $tk) {
        delete_transient($tk);
    }
    foreach ($hw_aff_created_users as $uid) {
        wp_delete_user((int) $uid);
    }
}

fwrite(STDOUT, sprintf("\nSummary: %d passed, %d failed (all synthetic rows cleaned up).\n", $hw_aff_passed, $hw_aff_failed));
exit($hw_aff_failed > 0 ? 1 : 0);
