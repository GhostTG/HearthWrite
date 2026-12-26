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
    $page = max(1, isset($_POST['page']) ? absint($_POST['page']) : 1);
    $per = 20;
    $uid = get_current_user_id();
    $summary = function_exists('hw_embers_wallet_summary') ? hw_embers_wallet_summary($uid) : [];
    $recent = isset($summary['recent']) && is_array($summary['recent']) ? $summary['recent'] : [];
    // Summary already returns a short recent list; paginate client-side for v1.
    $offset = ($page - 1) * $per;
    $slice = array_slice($recent, $offset, $per);
    wp_send_json_success([
        'entries' => array_values($slice),
        'page' => $page,
        'has_more' => count($recent) > ($offset + $per),
        'wallet' => $summary,
    ]);
});

