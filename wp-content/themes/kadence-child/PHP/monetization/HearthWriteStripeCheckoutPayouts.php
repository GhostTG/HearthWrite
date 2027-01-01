<?php
/**
 * Split module from HearthWriteStripeCheckout.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_stripe_handle_checkout_session_completed')) {
    /**
     * @param array<string,mixed> $session
     * @return mixed
     * @param mixed $event_id
     */
    function hw_stripe_handle_checkout_session_completed(array $session, $event_id) {
        $meta = isset($session['metadata']) && is_array($session['metadata']) ? $session['metadata'] : [];
        $kind = sanitize_key((string) ($meta['hw_kind'] ?? ''));
        $user_id = absint($meta['user_id'] ?? 0);
        if ($user_id <= 0) {
            return false;
        }
        $mode = (string) ($session['mode'] ?? '');
        $payment_status = strtolower((string) ($session['payment_status'] ?? ''));
        $currency = strtolower((string) ($session['currency'] ?? ''));
        if ($currency !== '' && $currency !== 'usd') {
            return false;
        }
        if ($kind === 'ember_pack' || ($mode === 'payment' && isset($meta['ember_amount']))) {
            if ($payment_status !== 'paid') {
                return false;
            }
            $amount = absint($meta['ember_amount'] ?? 0);
            if ($amount <= 0) {
                return false;
            }
            $pack_id = sanitize_key((string) ($meta['pack_id'] ?? ''));
            if ($pack_id !== '' && function_exists('hw_checkout_ember_quote')) {
                $quote = hw_checkout_ember_quote($pack_id);
                if (is_array($quote) && isset($session['amount_total']) && absint($session['amount_total']) < (int) ($quote['listed_cents'] ?? 0)) {
                    return false;
                }
            }
            $pi_id = sanitize_text_field((string) ($session['payment_intent'] ?? ''));
            $ref = $pi_id !== '' ? ('stripe:pi:' . $pi_id) : ('stripe:' . sanitize_text_field((string) $event_id));
            $result = hw_embers_credit_purchase($user_id, $amount, $ref, [
                'pack_id' => $pack_id,
                'session_id' => sanitize_text_field((string) ($session['id'] ?? '')),
            ]);
            $fulfilled = !empty($result['ok']) || !empty($result['duplicate']);
            if ($fulfilled) {
                $gross_cents = absint($meta['listed_cents'] ?? 0);
                if ($gross_cents <= 0) {
                    $gross_cents = absint($session['amount_total'] ?? 0);
                }
                if ($gross_cents <= 0 && $pack_id !== '' && function_exists('hw_ember_pack')) {
                    $pack = hw_ember_pack($pack_id);
                    $gross_cents = absint($pack['amount_cents'] ?? 0);
                }
                do_action('hw_stripe_ember_pack_fulfilled', [
                    'user_id' => $user_id,
                    'pack_id' => $pack_id,
                    'embers' => $amount,
                    'gross_cents' => $gross_cents,
                    'provider_event_id' => $ref,
                    'payment_intent_id' => $pi_id,
                    'session_id' => sanitize_text_field((string) ($session['id'] ?? '')),
                    'event_id' => sanitize_text_field((string) $event_id),
                    'channel' => 'checkout',
                ]);
            }
            return $fulfilled;
        }
        if ($kind === 'premium_subscription' || $mode === 'subscription') {
            if (!in_array($payment_status, ['paid', 'no_payment_required'], true)) {
                return false;
            }
            $plan_slug = sanitize_key((string) ($meta['plan_slug'] ?? 'reader_premium'));
            if ($plan_slug === 'premium') {
                $plan_slug = 'reader_premium';
            }
            $customer = sanitize_text_field((string) ($session['customer'] ?? ''));
            $sub_id = sanitize_text_field((string) ($session['subscription'] ?? ''));
            if ($customer !== '') {
                update_user_meta($user_id, 'hw_stripe_customer_id', $customer);
            }
            $upserted = hw_subscription_upsert($user_id, $plan_slug, 'active', [
                'stripe_customer_id' => $customer,
                'stripe_subscription_id' => $sub_id,
            ]);
            if ($upserted && $payment_status === 'paid' && in_array($plan_slug, ['reader_premium', 'author_premium'], true)) {
                $invoice_id = sanitize_text_field((string) ($session['invoice'] ?? ''));
                $amount_total = absint($session['amount_total'] ?? 0);
                if ($invoice_id !== '' && $amount_total > 0) {
                    do_action('hw_stripe_subscription_paid', [
                        'user_id' => $user_id,
                        'plan_slug' => $plan_slug,
                        'gross_cents' => $amount_total,
                        'provider_event_id' => 'stripe:inv:' . $invoice_id,
                        'invoice_id' => $invoice_id,
                        'subscription_id' => $sub_id,
                        'payment_intent_id' => sanitize_text_field((string) ($session['payment_intent'] ?? '')),
                        'event_id' => sanitize_text_field((string) $event_id),
                        'channel' => 'checkout',
                    ]);
                }
            }
            return $upserted;
        }
        return false;
    }
}

if (!function_exists('hw_stripe_subscription_row_by_id')) {
    /**
     * @return array{user_id?:int|string,plan_slug?:string}
     * @param mixed $sub_id
     */
    function hw_stripe_subscription_row_by_id($sub_id) {
        global $wpdb;
        $sub_id = sanitize_text_field((string) $sub_id);
        $t = hw_monetization_table('hw_subscriptions');
        if ($sub_id === '' || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT user_id, plan_slug FROM %i WHERE stripe_subscription_id=%s LIMIT 1',
            $t,
            $sub_id
        ), ARRAY_A);
        return is_array($row) ? $row : [];
    }
}

if (!function_exists('hw_stripe_handle_subscription_object')) {
    /**
     * @param array<string,mixed> $sub
     * @return mixed
     * @param mixed $deleted
     */
    function hw_stripe_handle_subscription_object(array $sub, $deleted = false) {
        $meta = isset($sub['metadata']) && is_array($sub['metadata']) ? $sub['metadata'] : [];
        $user_id = absint($meta['user_id'] ?? 0);
        $plan_slug = sanitize_key((string) ($meta['plan_slug'] ?? 'reader_premium'));
        if ($plan_slug === 'premium') {
            $plan_slug = 'reader_premium';
        }
        if ($user_id <= 0) {
            // Fallback: look up by stripe_subscription_id.
            global $wpdb;
            $t = hw_monetization_table('hw_subscriptions');
            $sub_id = sanitize_text_field((string) ($sub['id'] ?? ''));
            if ($sub_id !== '' && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT user_id, plan_slug FROM %i WHERE stripe_subscription_id=%s LIMIT 1",
                    $t,
                    $sub_id
                ), ARRAY_A);
                if ($row) {
                    $user_id = absint($row['user_id'] ?? 0);
                    $plan_slug = sanitize_key((string) ($row['plan_slug'] ?? $plan_slug));
                }
            }
        }
        if ($user_id <= 0 || $plan_slug === '') {
            return false;
        }
        $status_raw = $deleted ? 'canceled' : sanitize_key((string) ($sub['status'] ?? 'inactive'));
        $active_statuses = ['active', 'trialing'];
        $status = in_array($status_raw, $active_statuses, true) ? 'active' : 'inactive';
        if (in_array($status_raw, ['canceled', 'unpaid', 'incomplete_expired'], true)) {
            $status = 'inactive';
        }
        $period_end = hw_stripe_period_end_mysql((int) ($sub['current_period_end'] ?? ($sub['items']['data'][0]['current_period_end'] ?? 0)));
        return hw_subscription_upsert($user_id, $plan_slug, $status, [
            'stripe_customer_id' => sanitize_text_field((string) ($sub['customer'] ?? '')),
            'stripe_subscription_id' => sanitize_text_field((string) ($sub['id'] ?? '')),
            'current_period_end' => $period_end,
        ]);
    }
}

if (!function_exists('hw_stripe_payment_webhook_event')) {
    /**
     * @param bool                $handled
     * @param array<string,mixed> $payload
     * @param string              $event_type
     * @return mixed
     */
    function hw_stripe_payment_webhook_event($handled, $payload, $event_type) {
        if ($handled) {
            return true;
        }
        if (!is_array($payload)) {
            return false;
        }
        if (array_key_exists('livemode', $payload) && function_exists('hw_checkout_stripe_mode')) {
            $expected_live = hw_checkout_stripe_mode() === 'live';
            if ((bool) $payload['livemode'] !== $expected_live) {
                return false;
            }
        }
        $event_id = sanitize_text_field((string) ($payload['id'] ?? ''));
        $type = sanitize_text_field((string) $event_type);
        $object = [];
        if (isset($payload['data']['object']) && is_array($payload['data']['object'])) {
            $object = $payload['data']['object'];
        }

        if ($type === 'checkout.session.completed' || $type === 'checkout.session.async_payment_succeeded') {
            return hw_stripe_handle_checkout_session_completed($object, $event_id);
        }
        if ($type === 'invoice.paid') {
            // Newer API versions moved the subscription link under parent.subscription_details.
            $details = isset($object['parent']['subscription_details']) && is_array($object['parent']['subscription_details'])
                ? $object['parent']['subscription_details']
                : [];
            $sub_id = sanitize_text_field((string) ($object['subscription'] ?? ($details['subscription'] ?? '')));
            if ($sub_id === '') {
                return true; // One-off invoice; nothing to fulfill here.
            }
            $meta = isset($details['metadata']) && is_array($details['metadata']) ? $details['metadata'] : [];
            if ($meta === [] && isset($object['lines']['data'][0]['metadata']) && is_array($object['lines']['data'][0]['metadata'])) {
                $meta = $object['lines']['data'][0]['metadata'];
            }
            $period_end = (int) ($object['lines']['data'][0]['period']['end'] ?? 0);
            $ok = hw_stripe_handle_subscription_object([
                'id' => $sub_id,
                'status' => 'active',
                'customer' => (string) ($object['customer'] ?? ''),
                'current_period_end' => $period_end,
                'metadata' => $meta,
            ]);
            $user_id = absint($meta['user_id'] ?? 0);
            $plan_slug = sanitize_key((string) ($meta['plan_slug'] ?? ''));
            if ($user_id <= 0 || $plan_slug === '') {
                $row = hw_stripe_subscription_row_by_id($sub_id);
                $user_id = $user_id > 0 ? $user_id : absint($row['user_id'] ?? 0);
                $plan_slug = $plan_slug !== '' ? $plan_slug : sanitize_key((string) ($row['plan_slug'] ?? ''));
            }
            if ($plan_slug === 'premium') {
                $plan_slug = 'reader_premium';
            }
            // Monthly Premium Ember stipend (200 EMB Reader / 300 EMB Author), once per paid invoice.
            if ($ok && in_array($plan_slug, ['reader_premium', 'author_premium'], true) && $user_id > 0 && function_exists('hw_checkout_credit_reader_stipend')) {
                hw_checkout_credit_reader_stipend($user_id, (string) ($object['id'] ?? $event_id), $sub_id, $plan_slug);
            }
            if ($ok && in_array($plan_slug, ['reader_premium', 'author_premium'], true) && $user_id > 0) {
                $invoice_id = sanitize_text_field((string) ($object['id'] ?? ''));
                $amount_paid = absint($object['amount_paid'] ?? ($object['total'] ?? 0));
                if ($amount_paid > 0) {
                    do_action('hw_stripe_subscription_paid', [
                        'user_id' => $user_id,
                        'plan_slug' => $plan_slug,
                        'gross_cents' => $amount_paid,
                        'provider_event_id' => $invoice_id !== '' ? ('stripe:inv:' . $invoice_id) : ('stripe:evt:' . $event_id),
                        'invoice_id' => $invoice_id,
                        'subscription_id' => $sub_id,
                        'payment_intent_id' => sanitize_text_field((string) ($object['payment_intent'] ?? '')),
                        'charge_id' => sanitize_text_field((string) ($object['charge'] ?? '')),
                        'event_id' => $event_id,
                        'channel' => 'invoice_paid',
                    ]);
                }
            }
            return $ok;
        }
        if ($type === 'customer.subscription.updated') {
            return hw_stripe_handle_subscription_object($object, false);
        }
        if ($type === 'customer.subscription.deleted') {
            return hw_stripe_handle_subscription_object($object, true);
        }
        if ($type === 'transfer.created' || $type === 'transfer.updated') {
            return true;
        }
        if ($type === 'transfer.reversed' || $type === 'transfer.failed' || $type === 'charge.refunded' || $type === 'charge.dispute.created') {
            if (function_exists('hw_log')) {
                hw_log('error', 'stripe_risk_event', 'Stripe risk event received', [
                    'event_type' => $type,
                    'event_id' => $event_id,
                    'object_id' => sanitize_text_field((string) ($object['id'] ?? '')),
                ]);
            }
            if (function_exists('hw_stripe_handle_risk_event')) {
                hw_stripe_handle_risk_event($type, $object, $event_id);
            }
            do_action('hw_stripe_risk_event', $type, $object, $event_id);
            return true;
        }
        return false;
    }
}
add_filter('hw_payment_webhook_event_stripe', 'hw_stripe_payment_webhook_event', 10, 3);

/* -------------------------------------------------------------------------
 * AJAX
 * ---------------------------------------------------------------------- */

add_action('wp_ajax_hw_create_premium_checkout', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $plan_slug = isset($_POST['plan_slug']) ? sanitize_key(wp_unslash((string) $_POST['plan_slug'])) : 'reader_premium';
    $interval = isset($_POST['billing_interval']) ? sanitize_key(wp_unslash((string) $_POST['billing_interval'])) : 'month';
    $result = hw_stripe_create_premium_checkout_session(get_current_user_id(), $plan_slug, $interval);
    if (!empty($result['coming_soon']) || ($result['error'] ?? '') === 'coming_soon') {
        wp_send_json_error([
            'message' => __('Premium checkout is coming soon. External author support links are available today.', 'default'),
            'coming_soon' => true,
            'plan_slug' => $plan_slug,
        ], 503);
    }
    if (empty($result['ok']) || empty($result['url'])) {
        $msg = __('Could not start checkout.', 'default');
        if (($result['error'] ?? '') === 'price_unconfigured') {
            $msg = __('Stripe Price IDs are not configured for this plan.', 'default');
        }
        wp_send_json_error(['message' => $msg, 'error' => (string) ($result['error'] ?? ''), 'plan_slug' => $plan_slug], 501);
    }
    wp_send_json_success(['url' => $result['url'], 'session_id' => $result['id']]);
}, 5);

add_action('wp_ajax_hw_create_embers_checkout', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $pack_id = isset($_POST['pack_id']) ? sanitize_key(wp_unslash((string) $_POST['pack_id'])) : '';
    $result = hw_stripe_create_embers_checkout_session(get_current_user_id(), $pack_id);
    if (!empty($result['fulfilled'])) {
        wp_send_json_success([
            'fulfilled' => true,
            'message' => (string) ($result['message'] ?? __('Test purchase credited — no card charged.', 'default')),
            'wallet' => $result['wallet'] ?? null,
            'balance' => (int) ($result['balance'] ?? 0),
        ]);
    }
    if (!empty($result['coming_soon']) || ($result['error'] ?? '') === 'coming_soon') {
        wp_send_json_error([
            'message' => __('Ember purchases need Stripe keys in wp-config.php (or HW_EMBERS_TEST_CHECKOUT for local QA).', 'default'),
            'coming_soon' => true,
        ], 503);
    }
    if (empty($result['ok']) || empty($result['url'])) {
        wp_send_json_error([
            'message' => __('Could not start Ember checkout.', 'default'),
            'error' => (string) ($result['error'] ?? ''),
        ], 501);
    }
    wp_send_json_success(['url' => $result['url'], 'session_id' => $result['id']]);
});

add_action('wp_ajax_hw_create_billing_portal', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $result = hw_stripe_create_billing_portal_session(get_current_user_id());
    if (empty($result['ok']) || empty($result['url'])) {
        wp_send_json_error([
            'message' => __('Billing portal unavailable.', 'default'),
            'error' => (string) ($result['error'] ?? ''),
        ], 501);
    }
    wp_send_json_success(['url' => $result['url']]);
});

add_action('wp_ajax_hw_connect_onboard', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $result = hw_stripe_connect_onboard_link(get_current_user_id());
    if (empty($result['ok']) || empty($result['url'])) {
        wp_send_json_error([
            'message' => __('Could not start Stripe Connect onboarding.', 'default'),
            'error' => (string) ($result['error'] ?? ''),
        ], 501);
    }
    wp_send_json_success(['url' => $result['url']]);
});

add_action('wp_ajax_hw_connect_status', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    wp_send_json_success([
        'status' => hw_stripe_connect_status_summary(get_current_user_id()),
        'withdrawable' => hw_stripe_withdrawable_embers(get_current_user_id()),
    ]);
});

add_action('wp_ajax_hw_request_payout', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $amount = isset($_POST['amount']) ? absint($_POST['amount']) : 0;
    $result = hw_stripe_request_payout(get_current_user_id(), $amount);
    if (empty($result['ok'])) {
        wp_send_json_error([
            'message' => __('Payout failed.', 'default'),
            'error' => (string) ($result['error'] ?? ''),
            'balance' => (int) ($result['balance'] ?? 0),
        ], 400);
    }
    wp_send_json_success([
        'transfer_id' => $result['transfer_id'],
        'balance' => $result['balance'],
        'wallet' => function_exists('hw_embers_wallet_summary')
            ? hw_embers_wallet_summary(get_current_user_id())
            : null,
    ]);
});

add_action('wp_ajax_hw_wallet_ledger', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $page = max(1, isset($_POST['page']) ? absint(wp_unslash($_POST['page'])) : 1);
    $per_page = max(1, min(50, isset($_POST['per_page']) ? absint(wp_unslash($_POST['per_page'])) : 20));
    $currency = isset($_POST['currency']) ? sanitize_key(wp_unslash((string) $_POST['currency'])) : 'all';
    $direction = isset($_POST['direction']) ? sanitize_key(wp_unslash((string) $_POST['direction'])) : 'all';
    $date_range = isset($_POST['date_range']) ? sanitize_key(wp_unslash((string) $_POST['date_range'])) : 'all';
    $uid = get_current_user_id();

    if (function_exists('hw_wallet_query_ledger')) {
        $result = hw_wallet_query_ledger($uid, [
            'page' => $page,
            'per_page' => $per_page,
            'currency' => $currency,
            'direction' => $direction,
            'date_range' => $date_range,
        ]);
        $result['wallet'] = function_exists('hw_embers_wallet_summary') ? hw_embers_wallet_summary($uid) : null;
        wp_send_json_success($result);
    }

    $summary = function_exists('hw_embers_wallet_summary') ? hw_embers_wallet_summary($uid) : [];
    $recent = isset($summary['recent']) && is_array($summary['recent']) ? $summary['recent'] : [];
    $offset = ($page - 1) * $per_page;
    $slice = array_slice($recent, $offset, $per_page);
    wp_send_json_success([
        'entries' => array_values($slice),
        'total' => count($recent),
        'page' => $page,
        'per_page' => $per_page,
        'total_pages' => max(1, (int) ceil(count($recent) / $per_page)),
        'has_more' => count($recent) > ($offset + $per_page),
        'wallet' => $summary,
    ]);
});

add_action('wp_ajax_hw_wallet_ledger_csv', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_die(esc_html__('Login required', 'default'), '', ['response' => 401]);
    }
    $uid = get_current_user_id();
    $currency = isset($_REQUEST['currency']) ? sanitize_key(wp_unslash((string) $_REQUEST['currency'])) : 'all';
    $direction = isset($_REQUEST['direction']) ? sanitize_key(wp_unslash((string) $_REQUEST['direction'])) : 'all';
    $date_range = isset($_REQUEST['date_range']) ? sanitize_key(wp_unslash((string) $_REQUEST['date_range'])) : 'all';
    $data = function_exists('hw_wallet_query_ledger')
        ? hw_wallet_query_ledger($uid, [
            'page' => 1,
            'per_page' => 2000,
            'currency' => $currency,
            'direction' => $direction,
            'date_range' => $date_range,
        ])
        : ['entries' => []];
    $csv = function_exists('hw_wallet_ledger_build_csv')
        ? hw_wallet_ledger_build_csv((array) ($data['entries'] ?? []))
        : '';
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $filename = 'hearthwrite-wallet-statement-' . gmdate('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download stream
    exit;
});

add_action('wp_ajax_hw_refund_unspent_pack', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $entry_id = isset($_POST['entry_id']) ? absint(wp_unslash($_POST['entry_id'])) : 0;
    if (!function_exists('hw_embers_refund_unspent_pack')) {
        wp_send_json_error(['message' => __('Refund service unavailable.', 'default')], 503);
    }
    $res = hw_embers_refund_unspent_pack(get_current_user_id(), $entry_id);
    if (empty($res['ok'])) {
        wp_send_json_error([
            'message' => (string) ($res['message'] ?? __('Could not refund Ember pack.', 'default')),
            'error' => (string) ($res['error'] ?? ''),
        ], 400);
    }
    wp_send_json_success($res);
});

/* -------------------------------------------------------------------------
 * Automated chargeback / refund reversal & admin risk alerts (SPEC §6.7)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_stripe_find_ember_purchase_entry')) {
    /**
     * Find the original Ember purchase ledger row for a Stripe PaymentIntent or Charge.
     *
     * @param string $pi_id
     * @param string $charge_id
     * @return array<string,mixed>|null
     */
    function hw_stripe_find_ember_purchase_entry($pi_id, $charge_id = '') {
        global $wpdb;
        $pi_id = sanitize_text_field((string) $pi_id);
        $charge_id = sanitize_text_field((string) $charge_id);
        if (($pi_id === '' && $charge_id === '') || !is_object($wpdb) || !method_exists($wpdb, 'get_row')) {
            return null;
        }
        $tbl = function_exists('hw_embers_ledger_table') ? hw_embers_ledger_table() : ($wpdb->prefix . 'hw_ledger_entries');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return null;
        }
        if ($pi_id !== '') {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT id, account_id, account_type, entry_type, amount_cents, idempotency_key, meta_json, created_at
                 FROM %i
                 WHERE idempotency_key = %s
                   AND entry_type IN ('purchase', 'stripe_credit', 'webhook_credit')
                 LIMIT 1",
                $tbl,
                'stripe:pi:' . $pi_id
            ), ARRAY_A);
            if (is_array($row)) {
                return $row;
            }
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT id, account_id, account_type, entry_type, amount_cents, idempotency_key, meta_json, created_at
                 FROM %i
                 WHERE account_type = 'embers'
                   AND entry_type IN ('purchase', 'stripe_credit', 'webhook_credit')
                   AND meta_json LIKE %s
                 ORDER BY id DESC LIMIT 1",
                $tbl,
                '%' . $wpdb->esc_like($pi_id) . '%'
            ), ARRAY_A);
            if (is_array($row)) {
                return $row;
            }
        }
        if ($charge_id !== '') {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT id, account_id, account_type, entry_type, amount_cents, idempotency_key, meta_json, created_at
                 FROM %i
                 WHERE account_type = 'embers'
                   AND entry_type IN ('purchase', 'stripe_credit', 'webhook_credit')
                   AND meta_json LIKE %s
                 ORDER BY id DESC LIMIT 1",
                $tbl,
                '%' . $wpdb->esc_like($charge_id) . '%'
            ), ARRAY_A);
            if (is_array($row)) {
                return $row;
            }
        }
        return null;
    }
}

if (!function_exists('hw_stripe_handle_risk_event')) {
    /**
     * Automated handler for Stripe charge.refunded, charge.dispute.created,
     * and transfer.reversed / transfer.failed risk events.
     *
     * Per MONETIZATION-SPEC §6.7:
     * - Claws back ONLY unspent purchased Embers (FIFO); never claws back creator earnings.
     * - Records any already-spent shortfall as deficit debt on the buyer.
     * - Freezes Ember spending on disputed accounts (and refunds with deficit).
     * - Sends deduplicated admin alert.
     *
     * @param string              $type
     * @param array<string,mixed> $object
     * @param string              $event_id
     * @return array{ok:bool,handled:string,user_id?:int,clawed_back?:int,deficit?:int,frozen?:bool}
     */
    function hw_stripe_handle_risk_event($type, array $object, $event_id = '') {
        $type = sanitize_text_field((string) $type);
        $event_id = sanitize_text_field((string) $event_id);
        $object_id = sanitize_text_field((string) ($object['id'] ?? ''));

        if ($type === 'transfer.reversed' || $type === 'transfer.failed') {
            if (function_exists('hw_monetization_send_admin_alert')) {
                hw_monetization_send_admin_alert(
                    sprintf('Stripe creator transfer issue (%s)', $type),
                    sprintf("Event: %s\nType: %s\nTransfer ID: %s\nAmount cents: %d", $event_id, $type, $object_id, absint($object['amount'] ?? 0)),
                    ['event_type' => $type, 'event_id' => $event_id, 'object_id' => $object_id],
                    'stripe_risk:' . $type . ':' . ($event_id ?: $object_id),
                    3600
                );
            }
            return ['ok' => true, 'handled' => 'transfer_alerted'];
        }

        if ($type !== 'charge.refunded' && $type !== 'charge.dispute.created') {
            return ['ok' => false, 'handled' => 'unsupported'];
        }

        $is_dispute = ($type === 'charge.dispute.created');
        $pi_id = sanitize_text_field((string) ($object['payment_intent'] ?? ''));
        $charge_id = $is_dispute
            ? sanitize_text_field((string) ($object['charge'] ?? ''))
            : $object_id;

        // Skip duplicate clawback when charge.refunded echoes our own 14-day self-serve refund.
        if (!$is_dispute) {
            $refunds_data = isset($object['refunds']['data']) && is_array($object['refunds']['data'])
                ? $object['refunds']['data']
                : [];
            foreach ($refunds_data as $rf) {
                if (is_array($rf) && (($rf['metadata']['hw_source'] ?? '') === 'self_serve_14d_refund')) {
                    return ['ok' => true, 'handled' => 'self_serve_refund_already_debited'];
                }
            }
        }

        $purchase = hw_stripe_find_ember_purchase_entry($pi_id, $charge_id);
        if (!is_array($purchase)) {
            if (function_exists('hw_monetization_send_admin_alert')) {
                hw_monetization_send_admin_alert(
                    sprintf('Stripe %s (no matching Ember pack)', $type),
                    sprintf("Event: %s\nObject: %s\nPaymentIntent: %s\nCharge: %s\nAmount cents: %d", $event_id, $object_id, $pi_id, $charge_id, absint($object['amount_refunded'] ?? ($object['amount'] ?? 0))),
                    ['event_type' => $type, 'event_id' => $event_id, 'object_id' => $object_id, 'pi_id' => $pi_id],
                    'stripe_risk:' . $type . ':' . ($event_id ?: $object_id),
                    3600
                );
            }
            return ['ok' => true, 'handled' => 'no_ember_purchase_found'];
        }

        $user_id = absint($purchase['account_id'] ?? 0);
        $purchase_id = absint($purchase['id'] ?? 0);
        $purchase_embers = max(0, (int) ($purchase['amount_cents'] ?? 0));
        if ($user_id <= 0 || $purchase_embers <= 0) {
            return ['ok' => false, 'handled' => 'invalid_purchase_row'];
        }

        $rows = function_exists('hw_embers_user_hard_ledger_rows') ? hw_embers_user_hard_ledger_rows($user_id) : [$purchase];
        $rev_stats = function_exists('hw_embers_purchase_reversal_stats')
            ? hw_embers_purchase_reversal_stats($purchase_id, $pi_id, $rows, $user_id, $event_id)
            : ['net_pack_refund' => 0, 'prior_clawed' => 0, 'prior_deficit' => 0, 'total_accounted' => 0, 'event_seen' => false];

        if (!empty($rev_stats['event_seen'])) {
            return ['ok' => true, 'handled' => 'already_processed', 'user_id' => $user_id, 'clawed_back' => 0, 'deficit' => 0, 'frozen' => function_exists('hw_embers_user_is_frozen') && hw_embers_user_is_frozen($user_id)];
        }

        $purchase_meta = [];
        if (!empty($purchase['meta_json']) && is_string($purchase['meta_json'])) {
            $dec = json_decode($purchase['meta_json'], true);
            if (is_array($dec)) {
                $purchase_meta = $dec;
            }
        }
        $listed_cents = absint($purchase_meta['listed_cents'] ?? 0);
        $gross_cents = absint($object['amount'] ?? $listed_cents);
        $impact_cents = $is_dispute
            ? absint($object['amount'] ?? $gross_cents)
            : absint($object['amount_refunded'] ?? $gross_cents);

        $base_cents = max(1, $listed_cents > 0 ? $listed_cents : $gross_cents);
        $cumulative_target = ($impact_cents >= $base_cents)
            ? $purchase_embers
            : min($purchase_embers, (int) round(($purchase_embers * $impact_cents) / $base_cents));
        $remaining_target = max(0, $cumulative_target - (int) $rev_stats['total_accounted']);

        if ($remaining_target <= 0) {
            return ['ok' => true, 'handled' => 'already_reversed', 'user_id' => $user_id, 'clawed_back' => 0, 'deficit' => 0, 'frozen' => function_exists('hw_embers_user_is_frozen') && hw_embers_user_is_frozen($user_id)];
        }

        $unspent_purchased = function_exists('hw_embers_compute_unspent_for_purchase')
            ? hw_embers_compute_unspent_for_purchase($purchase, $rows)
            : 0;
        $current_balance = function_exists('hw_embers_balance') ? (int) hw_embers_balance($user_id) : $unspent_purchased;
        $clawback = min($remaining_target, $unspent_purchased, $current_balance);
        $clawed_actual = 0;
        $event_key_id = $event_id !== '' ? $event_id : $object_id;

        if ($clawback > 0 && function_exists('hw_ledger_debit')) {
            $hard_sql = function_exists('hw_ledger_hard_ember_sql')
                ? hw_ledger_hard_ember_sql()
                : "(account_type = 'ember_payable' OR entry_type IN ('purchase','webhook_credit','stripe_credit','premium_stipend') OR meta_json LIKE '%\"hard\":true%' OR meta_json LIKE '%\"hard\": true%')";
            $debit = hw_ledger_debit([
                'account_type' => defined('HW_EMBERS_ACCOUNT') ? HW_EMBERS_ACCOUNT : 'embers',
                'account_id' => $user_id,
                'entry_type' => $is_dispute ? 'dispute_clawback' : 'refund_clawback',
                'amount' => $clawback,
                'currency' => defined('HW_EMBERS_CURRENCY') ? HW_EMBERS_CURRENCY : 'EMB',
                'key' => 'risk:' . $type . ':' . $event_key_id . ':clawback',
                'meta' => [
                    'hard' => true,
                    'event_type' => $type,
                    'event_id' => $event_id,
                    'object_id' => $object_id,
                    'payment_intent' => $pi_id,
                    'charge_id' => $charge_id,
                    'purchase_entry_id' => $purchase_id,
                ],
                'account_types' => function_exists('hw_embers_legacy_account_types') ? hw_embers_legacy_account_types() : ['embers', 'ember_payable'],
                'currencies' => function_exists('hw_embers_legacy_currencies') ? hw_embers_legacy_currencies() : ['EMB'],
                'balance_extra' => $hard_sql,
            ]);
            if (!empty($debit['duplicate'])) {
                return ['ok' => true, 'handled' => 'duplicate_clawback', 'user_id' => $user_id, 'clawed_back' => 0, 'deficit' => 0, 'frozen' => function_exists('hw_embers_user_is_frozen') && hw_embers_user_is_frozen($user_id)];
            }
            if (!empty($debit['ok'])) {
                $clawed_actual = $clawback;
            }
        }

        $deficit = max(0, $remaining_target - $clawed_actual);
        if ($deficit > 0 && function_exists('hw_embers_record_deficit_debt')) {
            hw_embers_record_deficit_debt(
                $user_id,
                $deficit,
                'risk:' . $type . ':' . $event_key_id,
                ['event_id' => $event_id, 'payment_intent' => $pi_id, 'purchase_entry_id' => $purchase_id]
            );
        }

        $frozen = false;
        if (($is_dispute || $deficit > 0) && function_exists('hw_embers_user_freeze')) {
            hw_embers_user_freeze($user_id, $is_dispute ? 'stripe_dispute' : 'refund_deficit', [
                'event_type' => $type,
                'event_id' => $event_id,
                'object_id' => $object_id,
                'payment_intent' => $pi_id,
                'clawed_back' => $clawed_actual,
                'deficit_embers' => $deficit,
            ]);
            $frozen = true;
        }

        if (function_exists('hw_monetization_send_admin_alert')) {
            hw_monetization_send_admin_alert(
                sprintf('Stripe %s processed for user #%d', $type, $user_id),
                sprintf(
                    "Event: %s (%s)\nUser ID: #%d\nPurchase entry: #%d (%d Embers)\nClawed back (unspent): %d Embers\nDeficit debt recorded: %d Embers\nAccount frozen: %s\nPaymentIntent: %s",
                    $type,
                    $event_id,
                    $user_id,
                    $purchase_id,
                    $purchase_embers,
                    $clawed_actual,
                    $deficit,
                    $frozen ? 'YES' : 'NO',
                    $pi_id
                ),
                [
                    'event_type' => $type,
                    'event_id' => $event_id,
                    'user_id' => $user_id,
                    'purchase_entry_id' => $purchase_id,
                    'clawed_back' => $clawed_actual,
                    'deficit' => $deficit,
                    'frozen' => $frozen,
                ],
                'stripe_risk:' . $type . ':' . $event_key_id,
                3600
            );
        }

        return [
            'ok' => true,
            'handled' => 'reversed',
            'user_id' => $user_id,
            'clawed_back' => $clawed_actual,
            'deficit' => $deficit,
            'frozen' => $frozen,
        ];
    }
}

