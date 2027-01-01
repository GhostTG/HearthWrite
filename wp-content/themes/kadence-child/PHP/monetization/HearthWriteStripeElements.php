<?php
/**
 * On-site checkout with the Stripe Payment Element (no redirect to stripe.com).
 *
 * Flow (deferred intent):
 *   1. The browser mounts the Payment Element with the amount from hwCheckout config.
 *   2. On Pay, the browser validates the form, then calls hw_checkout_create.
 *      The server re-prices from its own config (never trusts the client), creates a
 *      PaymentIntent (Ember pack) or an incomplete Subscription (Premium), and returns
 *      the client secret.
 *   3. The browser confirms with Stripe.js. Card data never touches this server.
 *   4. The browser calls hw_checkout_confirm. The server re-reads the object from
 *      Stripe, checks it belongs to this user, and fulfills.
 *   5. The webhook (payment_intent.succeeded / invoice.paid) fulfills the same object
 *      as a backstop. Both paths use the same ledger key, so credits never double.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_checkout_stripe_mode')) {
    /** 'live' or 'test', from the secret key prefix. Used to keep cached Price IDs per mode. */
    function hw_checkout_stripe_mode(): string {
        $sk = function_exists('hw_stripe_secret_key') ? (string) hw_stripe_secret_key() : '';
        return strpos($sk, 'sk_live_') === 0 || strpos($sk, 'rk_live_') === 0 ? 'live' : 'test';
    }
}

/* -------------------------------------------------------------------------
 * Pricing (server is the only source of truth)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_checkout_ember_quote')) {
    /**
     * @return array{pack_id:string,title:string,embers:int,listed_cents:int,fee_cents:int,total_cents:int}|null
     */
    function hw_checkout_ember_quote(string $pack_id) {
        $pack_id = sanitize_key((string) $pack_id);
        $pack = function_exists('hw_ember_pack') ? hw_ember_pack($pack_id) : null;
        if (!$pack) {
            return null;
        }
        $embers = max(0, (int) ($pack['embers'] ?? 0));
        $listed = max(50, (int) ($pack['amount_cents'] ?? 0));
        if ($embers <= 0) {
            return null;
        }
        $fee = function_exists('hw_monetization_buyer_fee_cents') ? (int) hw_monetization_buyer_fee_cents($listed) : 0;
        return [
            'pack_id' => $pack_id,
            'title' => (string) ($pack['label'] ?? __('Embers', 'default')),
            'embers' => $embers,
            'listed_cents' => $listed,
            'fee_cents' => $fee,
            'total_cents' => $listed + $fee,
        ];
    }
}

if (!function_exists('hw_checkout_plan_quote')) {
    /**
     * @return array{plan_slug:string,title:string,price_cents:int,interval:string}|null
     */
    function hw_checkout_plan_quote(string $plan_slug, string $interval = 'month') {
        $plan_slug = sanitize_key((string) $plan_slug);
        if ($plan_slug === 'premium') {
            $plan_slug = 'reader_premium';
        }
        $interval = sanitize_key((string) $interval) === 'year' ? 'year' : 'month';
        $plan = function_exists('hw_subscription_plan') ? hw_subscription_plan($plan_slug) : null;
        if (!$plan || !empty($plan['perks']['organic_ranking'])) {
            return null;
        }
        if ($interval === 'year') {
            $cents = max(100, (int) ($plan['annual_price_cents'] ?? ($plan_slug === 'author_premium' ? 9999 : 4999)));
        } else {
            $cents = max(100, (int) ($plan['price_cents'] ?? ($plan_slug === 'author_premium' ? 999 : 499)));
        }
        return [
            'plan_slug' => $plan_slug,
            'title' => (string) ($plan['label'] ?? $plan_slug),
            'price_cents' => $cents,
            'interval' => $interval,
        ];
    }
}

if (!function_exists('hw_checkout_client_items')) {
    /**
     * Display data for the checkout window. Amounts are re-checked server-side on create.
     *
     * @return array<string,array<string,mixed>>
     */
    function hw_checkout_client_items() {
        $items = [];
        if (function_exists('hw_ember_packs')) {
            foreach (array_keys(hw_ember_packs()) as $pack_id) {
                $q = hw_checkout_ember_quote($pack_id);
                if ($q) {
                    $items['embers:' . $q['pack_id']] = array_merge($q, ['mode' => 'payment']);
                }
            }
        }
        foreach (['reader_premium', 'author_premium'] as $slug) {
            foreach (['month', 'year'] as $iv) {
                $q = hw_checkout_plan_quote($slug, $iv);
                if ($q) {
                    $entry = array_merge($q, [
                        'mode' => 'subscription',
                        'total_cents' => $q['price_cents'],
                    ]);
                    $items['premium:' . $q['plan_slug'] . ':' . $iv] = $entry;
                    if ($iv === 'month') {
                        $items['premium:' . $q['plan_slug']] = $entry;
                    }
                }
            }
        }
        return $items;
    }
}

/* -------------------------------------------------------------------------
 * Stripe helpers
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_checkout_customer')) {
    /** Customer for this user; drops a stale cached ID (e.g. after a key/account switch). */
    function hw_checkout_customer(int $user_id, bool $force_new = false): string {
        $user_id = absint($user_id);
        if ($force_new) {
            delete_user_meta($user_id, 'hw_stripe_customer_id');
        }
        return function_exists('hw_stripe_ensure_customer') ? (string) hw_stripe_ensure_customer($user_id) : '';
    }
}

if (!function_exists('hw_checkout_request_with_customer')) {
    /**
     * POST with a customer, retrying once with a fresh customer when Stripe says it does not exist.
     *
     * @param array<string,mixed> $body
     * @return array{ok:bool,status:int,data:array<string,mixed>,error:string}
     */
    function hw_checkout_request_with_customer(int $user_id, string $path, array $body, string $idem_prefix) {
        $customer = hw_checkout_customer($user_id);
        if ($customer === '') {
            return ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'no_customer'];
        }
        $body['customer'] = $customer;
        $res = hw_stripe_api_request('POST', $path, $body, $idem_prefix . wp_generate_password(12, false));
        if (empty($res['ok']) && stripos((string) $res['error'], 'No such customer') !== false) {
            $customer = hw_checkout_customer($user_id, true);
            if ($customer === '') {
                return $res;
            }
            $body['customer'] = $customer;
            $res = hw_stripe_api_request('POST', $path, $body, $idem_prefix . wp_generate_password(12, false));
        }
        return $res;
    }
}

if (!function_exists('hw_checkout_plan_price_id')) {
    /**
     * Recurring Price for a plan. Uses an admin-set Price ID when present; otherwise finds
     * or creates one by lookup key and caches it per Stripe mode.
     */
    function hw_checkout_plan_price_id(string $plan_slug, string $interval = 'month'): string {
        $interval = sanitize_key((string) $interval) === 'year' ? 'year' : 'month';
        $quote = hw_checkout_plan_quote($plan_slug, $interval);
        if (!$quote) {
            return '';
        }
        $slug = $quote['plan_slug'];
        if ($interval === 'month') {
            $admin = function_exists('hw_stripe_subscription_price_id') ? (string) hw_stripe_subscription_price_id($slug) : '';
            if ($admin !== '') {
                return $admin;
            }
        }
        $mode = hw_checkout_stripe_mode();
        $lookup = 'hw_' . $slug . '_' . $interval . '_' . $quote['price_cents'];
        $cache = get_option('hw_stripe_plan_price_cache', []);
        $cache = is_array($cache) ? $cache : [];
        if (!empty($cache[$mode][$lookup])) {
            return (string) $cache[$mode][$lookup];
        }
        $found = hw_stripe_api_request('GET', 'prices', [
            'lookup_keys' => [$lookup],
            'active' => 'true',
            'limit' => 1,
        ]);
        $price_id = '';
        if (!empty($found['ok']) && !empty($found['data']['data'][0]['id'])) {
            $price_id = (string) $found['data']['data'][0]['id'];
        } elseif ($interval === 'month') {
            $legacy_lookup = 'hw_' . $slug . '_monthly_' . $quote['price_cents'];
            $legacy = hw_stripe_api_request('GET', 'prices', [
                'lookup_keys' => [$legacy_lookup],
                'active' => 'true',
                'limit' => 1,
            ]);
            if (!empty($legacy['ok']) && !empty($legacy['data']['data'][0]['id'])) {
                $price_id = (string) $legacy['data']['data'][0]['id'];
            } else {
                $product = hw_stripe_api_request('POST', 'products', [
                    'name' => 'HearthWrite ' . $quote['title'],
                    'metadata' => ['plan_slug' => $slug],
                ], 'hw_prod_' . $mode . '_' . $slug);
                if (empty($product['ok']) || empty($product['data']['id'])) {
                    return '';
                }
                $price = hw_stripe_api_request('POST', 'prices', [
                    'product' => (string) $product['data']['id'],
                    'unit_amount' => $quote['price_cents'],
                    'currency' => 'usd',
                    'recurring' => ['interval' => 'month'],
                    'lookup_key' => $lookup,
                    'metadata' => ['plan_slug' => $slug, 'billing_interval' => 'month'],
                ], 'hw_price_' . $mode . '_' . $lookup);
                if (empty($price['ok']) || empty($price['data']['id'])) {
                    return '';
                }
                $price_id = (string) $price['data']['id'];
            }
        } else {
            // Annual prices must exist in Stripe with lookup key hw_{slug}_year_{cents}; fail gracefully if absent.
            return '';
        }
        $cache[$mode][$lookup] = $price_id;
        update_option('hw_stripe_plan_price_cache', $cache, false);
        return $price_id;
    }
}

if (!function_exists('hw_checkout_subscription_row_active')) {
    /** True only when this user has a real active subscription row (admins are not treated as subscribers here). */
    function hw_checkout_subscription_row_active(int $user_id, string $plan_slug): bool {
        global $wpdb;
        $t = function_exists('hw_monetization_table') ? hw_monetization_table('hw_subscriptions') : '';
        if ($t === '' || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return false;
        }
        $slug = sanitize_key((string) $plan_slug);
        if ($slug === 'reader_premium') {
            return 'active' === $wpdb->get_var($wpdb->prepare(
                "SELECT status FROM %i WHERE user_id=%d AND plan_slug IN ('reader_premium', 'premium') AND status='active' LIMIT 1",
                $t,
                absint($user_id)
            ));
        }
        return 'active' === $wpdb->get_var($wpdb->prepare(
            'SELECT status FROM %i WHERE user_id=%d AND plan_slug=%s LIMIT 1',
            $t,
            absint($user_id),
            $slug
        ));
    }
}

/* -------------------------------------------------------------------------
 * Create
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_checkout_create_ember_intent')) {
    /**
     * @return array{ok:bool,error:string,client_secret?:string,ref?:string}
     */
    function hw_checkout_create_ember_intent(int $user_id, string $pack_id, bool $terms_ack) {
        $quote = hw_checkout_ember_quote($pack_id);
        if (!$quote) {
            return ['ok' => false, 'error' => 'unknown_pack'];
        }
        if (!$terms_ack) {
            return ['ok' => false, 'error' => 'terms_required'];
        }
        if (function_exists('hw_embers_user_is_frozen') && hw_embers_user_is_frozen($user_id)) {
            return ['ok' => false, 'error' => 'account_frozen'];
        }
        $res = hw_checkout_request_with_customer($user_id, 'payment_intents', [
            'amount' => $quote['total_cents'],
            'currency' => 'usd',
            // Payment methods come from Dashboard settings (dynamic payment methods).
            'automatic_payment_methods' => ['enabled' => true],
            'description' => sprintf('HearthWrite Embers: %s (%s)', $quote['title'], number_format($quote['embers'])),
            'metadata' => [
                'user_id' => (string) absint($user_id),
                'pack_id' => $quote['pack_id'],
                'ember_amount' => (string) $quote['embers'],
                'listed_cents' => (string) $quote['listed_cents'],
                'buyer_fee_cents' => (string) $quote['fee_cents'],
                'hw_kind' => 'ember_pack',
                'hw_channel' => 'elements',
                'refund_terms_ack' => '1',
                'refund_terms_ack_at' => gmdate('c'),
            ],
        ], 'hw_pi_' . absint($user_id) . '_');
        if (empty($res['ok']) || empty($res['data']['client_secret'])) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'intent_failed')];
        }
        return [
            'ok' => true,
            'error' => '',
            'client_secret' => (string) $res['data']['client_secret'],
            'ref' => (string) $res['data']['id'],
        ];
    }
}

if (!function_exists('hw_checkout_create_subscription')) {
    /**
     * @return array{ok:bool,error:string,client_secret?:string,ref?:string}
     */
    function hw_checkout_create_subscription(int $user_id, string $plan_slug, bool $terms_ack, string $interval = 'month') {
        $interval = sanitize_key((string) $interval) === 'year' ? 'year' : 'month';
        $quote = hw_checkout_plan_quote($plan_slug, $interval);
        if (!$quote) {
            return ['ok' => false, 'error' => 'unknown_plan'];
        }
        if (!$terms_ack) {
            return ['ok' => false, 'error' => 'terms_required'];
        }
        if (function_exists('hw_embers_user_is_frozen') && hw_embers_user_is_frozen($user_id)) {
            return ['ok' => false, 'error' => 'account_frozen'];
        }
        if (hw_checkout_subscription_row_active($user_id, $quote['plan_slug'])) {
            return ['ok' => false, 'error' => 'already_active'];
        }
        $price_id = hw_checkout_plan_price_id($quote['plan_slug'], $interval);
        if ($price_id === '') {
            return ['ok' => false, 'error' => 'price_unavailable'];
        }
        $meta = [
            'user_id' => (string) absint($user_id),
            'plan_slug' => $quote['plan_slug'],
            'billing_interval' => $interval,
            'hw_kind' => 'premium_subscription',
            'hw_channel' => 'elements',
            'renewal_terms_ack' => '1',
            'renewal_terms_ack_at' => gmdate('c'),
        ];
        $body = [
            'items' => [['price' => $price_id]],
            'payment_behavior' => 'default_incomplete',
            'payment_settings' => [
                'save_default_payment_method' => 'on_subscription',
            ],
            'metadata' => $meta,
            'expand' => ['latest_invoice.confirmation_secret'],
        ];
        $res = hw_checkout_request_with_customer($user_id, 'subscriptions', $body, 'hw_sub_' . absint($user_id) . '_');
        if (empty($res['ok']) && stripos((string) $res['error'], 'confirmation_secret') !== false) {
            // Older account API versions: the secret lives on the invoice's PaymentIntent.
            $body['expand'] = ['latest_invoice.payment_intent'];
            $res = hw_checkout_request_with_customer($user_id, 'subscriptions', $body, 'hw_sub_' . absint($user_id) . '_');
        }
        if (empty($res['ok'])) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'subscription_failed')];
        }
        $inv = isset($res['data']['latest_invoice']) && is_array($res['data']['latest_invoice']) ? $res['data']['latest_invoice'] : [];
        $secret = (string) ($inv['confirmation_secret']['client_secret'] ?? ($inv['payment_intent']['client_secret'] ?? ''));
        if ($secret === '') {
            return ['ok' => false, 'error' => 'no_client_secret'];
        }
        return [
            'ok' => true,
            'error' => '',
            'client_secret' => $secret,
            'ref' => (string) ($res['data']['id'] ?? ''),
        ];
    }
}

/* -------------------------------------------------------------------------
 * Fulfill (shared by the confirm call and the webhook)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_checkout_fulfill_ember_intent')) {
    /**
     * Credit Embers for a succeeded on-site PaymentIntent. Idempotent on the intent ID.
     *
     * @param array<string,mixed> $pi
     * @return array{ok:bool,error:string,duplicate?:bool,user_id?:int}
     */
    function hw_checkout_fulfill_ember_intent(array $pi) {
        $meta = isset($pi['metadata']) && is_array($pi['metadata']) ? $pi['metadata'] : [];
        if (($meta['hw_kind'] ?? '') !== 'ember_pack' || ($meta['hw_channel'] ?? '') !== 'elements') {
            return ['ok' => false, 'error' => 'not_ember_pack'];
        }
        if (($pi['status'] ?? '') !== 'succeeded') {
            return ['ok' => false, 'error' => 'not_succeeded'];
        }
        $currency = strtolower((string) ($pi['currency'] ?? ''));
        if ($currency !== 'usd') {
            return ['ok' => false, 'error' => 'currency_mismatch'];
        }
        if (array_key_exists('livemode', $pi) && function_exists('hw_checkout_stripe_mode')) {
            if ((bool) $pi['livemode'] !== (hw_checkout_stripe_mode() === 'live')) {
                return ['ok' => false, 'error' => 'mode_mismatch'];
            }
        }
        $user_id = absint($meta['user_id'] ?? 0);
        $embers = absint($meta['ember_amount'] ?? 0);
        $expected = absint($meta['listed_cents'] ?? 0) + absint($meta['buyer_fee_cents'] ?? 0);
        $received = absint($pi['amount_received'] ?? ($pi['amount'] ?? 0));
        $pi_id = sanitize_text_field((string) ($pi['id'] ?? ''));
        if ($user_id <= 0 || $embers <= 0 || $pi_id === '' || $expected <= 0 || $received < $expected) {
            return ['ok' => false, 'error' => 'amount_mismatch'];
        }
        $result = hw_embers_credit_purchase($user_id, $embers, 'stripe:pi:' . $pi_id, [
            'pack_id' => sanitize_key((string) ($meta['pack_id'] ?? '')),
            'payment_intent' => $pi_id,
            'listed_cents' => absint($meta['listed_cents'] ?? 0),
            'buyer_fee_cents' => absint($meta['buyer_fee_cents'] ?? 0),
            'hard' => true,
        ]);
        $fulfilled = !empty($result['ok']) || !empty($result['duplicate']);
        if ($fulfilled) {
            $listed_cents = absint($meta['listed_cents'] ?? 0);
            do_action('hw_stripe_ember_pack_fulfilled', [
                'user_id' => $user_id,
                'pack_id' => sanitize_key((string) ($meta['pack_id'] ?? '')),
                'embers' => $embers,
                'gross_cents' => $listed_cents > 0 ? $listed_cents : $received,
                'provider_event_id' => 'stripe:pi:' . $pi_id,
                'payment_intent_id' => $pi_id,
                'charge_id' => sanitize_text_field((string) ($pi['latest_charge'] ?? '')),
                'channel' => 'elements',
            ]);
        }
        return [
            'ok' => $fulfilled,
            'error' => (string) ($result['error'] ?? ''),
            'duplicate' => !empty($result['duplicate']),
            'user_id' => $user_id,
        ];
    }
}

if (!function_exists('hw_checkout_credit_reader_stipend')) {
    /** Monthly Premium Embers stipend (200 EMB Reader / 300 EMB Author), once per paid invoice. */
    function hw_checkout_credit_reader_stipend(int $user_id, string $invoice_id, string $subscription_id = '', string $plan_slug = 'reader_premium'): bool {
        $user_id = absint($user_id);
        $invoice_id = sanitize_text_field((string) $invoice_id);
        $plan_slug = sanitize_key((string) $plan_slug);
        if ($plan_slug === '' || $plan_slug === 'premium') {
            $plan_slug = 'reader_premium';
        }
        if ($user_id <= 0 || $invoice_id === '' || (!function_exists('hw_embers_ledger_write') && !function_exists('hw_embers_credit_purchase'))) {
            return false;
        }
        $plan = function_exists('hw_subscription_plan') ? hw_subscription_plan($plan_slug) : null;
        $fallback = $plan_slug === 'author_premium' ? 300 : 200;
        $default = (int) ($plan['perks']['monthly_embers_stipend_amount'] ?? $fallback);
        $stipend = max(0, (int) apply_filters('hw_stripe_reader_premium_monthly_embers', $default, $user_id, $plan_slug));
        if ($stipend <= 0) {
            return false;
        }
        $meta = [
            'source' => $plan_slug . '_stipend',
            'plan_slug' => $plan_slug,
            'invoice_id' => $invoice_id,
            'subscription_id' => sanitize_text_field((string) $subscription_id),
            'hard' => true,
        ];
        $r = function_exists('hw_embers_ledger_write')
            ? hw_embers_ledger_write($user_id, 'premium_stipend', $stipend, 'stripe:stipend:' . $invoice_id, $meta)
            : hw_embers_credit_purchase($user_id, $stipend, 'stripe:stipend:' . $invoice_id, $meta);
        return !empty($r['ok']) || !empty($r['duplicate']);
    }
}

if (!function_exists('hw_checkout_subscription_period_end')) {
    /**
     * current_period_end moved from the subscription to its items in newer API versions.
     * @param array<string,mixed> $sub
     */
    function hw_checkout_subscription_period_end(array $sub): int {
        $end = (int) ($sub['current_period_end'] ?? 0);
        if ($end <= 0 && isset($sub['items']['data'][0]['current_period_end'])) {
            $end = (int) $sub['items']['data'][0]['current_period_end'];
        }
        return $end;
    }
}

if (!function_exists('hw_checkout_fulfill_subscription')) {
    /**
     * Activate Premium for an active subscription object. Idempotent.
     *
     * @param array<string,mixed> $sub
     * @return array{ok:bool,error:string,pending?:bool}
     */
    function hw_checkout_fulfill_subscription(array $sub, int $expected_user_id = 0) {
        $meta = isset($sub['metadata']) && is_array($sub['metadata']) ? $sub['metadata'] : [];
        $user_id = absint($meta['user_id'] ?? 0);
        $plan_slug = sanitize_key((string) ($meta['plan_slug'] ?? ''));
        if ($user_id <= 0 || $plan_slug === '' || ($expected_user_id > 0 && $user_id !== absint($expected_user_id))) {
            return ['ok' => false, 'error' => 'not_yours'];
        }
        $status = sanitize_key((string) ($sub['status'] ?? ''));
        if (!in_array($status, ['active', 'trialing'], true)) {
            return ['ok' => false, 'error' => 'not_active', 'pending' => in_array($status, ['incomplete'], true)];
        }
        $end = hw_checkout_subscription_period_end($sub);
        $ok = hw_subscription_upsert($user_id, $plan_slug, 'active', [
            'stripe_customer_id' => sanitize_text_field((string) ($sub['customer'] ?? '')),
            'stripe_subscription_id' => sanitize_text_field((string) ($sub['id'] ?? '')),
            'current_period_end' => function_exists('hw_stripe_period_end_mysql') ? hw_stripe_period_end_mysql($end) : null,
        ]);
        $inv = $sub['latest_invoice'] ?? null;
        if ($ok && in_array($plan_slug, ['reader_premium', 'author_premium'], true) && is_array($inv) && ($inv['status'] ?? '') === 'paid') {
            hw_checkout_credit_reader_stipend($user_id, (string) ($inv['id'] ?? ''), (string) ($sub['id'] ?? ''), $plan_slug);
            $inv_id = sanitize_text_field((string) ($inv['id'] ?? ''));
            $inv_paid = absint($inv['amount_paid'] ?? ($inv['total'] ?? 0));
            if ($inv_id !== '' && $inv_paid > 0) {
                $inv_pi = is_array($inv['payment_intent'] ?? null)
                    ? (string) ($inv['payment_intent']['id'] ?? '')
                    : (string) ($inv['payment_intent'] ?? '');
                do_action('hw_stripe_subscription_paid', [
                    'user_id' => $user_id,
                    'plan_slug' => $plan_slug,
                    'gross_cents' => $inv_paid,
                    'provider_event_id' => 'stripe:inv:' . $inv_id,
                    'invoice_id' => $inv_id,
                    'subscription_id' => sanitize_text_field((string) ($sub['id'] ?? '')),
                    'payment_intent_id' => sanitize_text_field($inv_pi),
                    'charge_id' => sanitize_text_field((string) ($inv['charge'] ?? '')),
                    'channel' => 'elements',
                ]);
            }
        }
        return ['ok' => (bool) $ok, 'error' => $ok ? '' : 'upsert_failed'];
    }
}

/* -------------------------------------------------------------------------
 * Webhook: on-site Ember packs
 * ---------------------------------------------------------------------- */

add_filter('hw_payment_webhook_event_stripe', static function ($handled, $payload, $event_type) {
    if ($handled || $event_type !== 'payment_intent.succeeded' || !is_array($payload)) {
        return $handled;
    }
    $pi = isset($payload['data']['object']) && is_array($payload['data']['object']) ? $payload['data']['object'] : [];
    $meta = isset($pi['metadata']) && is_array($pi['metadata']) ? $pi['metadata'] : [];
    if (($meta['hw_channel'] ?? '') !== 'elements') {
        // Checkout Session and subscription invoices are handled elsewhere; acknowledge.
        return true;
    }
    $r = hw_checkout_fulfill_ember_intent($pi);
    return !empty($r['ok']);
}, 5, 3);

/* -------------------------------------------------------------------------
 * AJAX
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_checkout_error_message')) {
    function hw_checkout_error_message(string $code): string {
        $map = [
            'terms_required' => __('Please accept the terms to continue.', 'default'),
            'already_active' => __('You already have this plan.', 'default'),
            'unknown_pack' => __('That pack is no longer available.', 'default'),
            'unknown_plan' => __('That plan is no longer available.', 'default'),
            'not_succeeded' => __('Payment did not go through.', 'default'),
            'not_yours' => __('This payment does not belong to your account.', 'default'),
            'account_frozen' => __('Ember purchases are temporarily frozen pending account review.', 'default'),
        ];
        return $map[$code] ?? __('Payment could not be completed. You were not charged.', 'default');
    }
}

add_action('wp_ajax_hw_checkout_create', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    if (!function_exists('hw_monetization_stripe_configured') || !hw_monetization_stripe_configured()) {
        wp_send_json_error(['message' => __('Payments are not available right now.', 'default')], 503);
    }
    $kind = isset($_POST['kind']) ? sanitize_key(wp_unslash((string) $_POST['kind'])) : '';
    $id = isset($_POST['item']) ? sanitize_key(wp_unslash((string) $_POST['item'])) : '';
    $ack = isset($_POST['terms']) && sanitize_text_field(wp_unslash((string) $_POST['terms'])) === '1';
    $uid = get_current_user_id();
    if ($kind === 'embers') {
        $r = hw_checkout_create_ember_intent($uid, $id, $ack);
    } elseif ($kind === 'premium') {
        $interval = isset($_POST['interval']) ? sanitize_key(wp_unslash((string) $_POST['interval'])) : 'month';
        $r = hw_checkout_create_subscription($uid, $id, $ack, $interval);
    } elseif ($kind === 'author_membership' && function_exists('hw_checkout_create_author_membership_subscription')) {
        $author_id = isset($_POST['author_id']) ? absint(wp_unslash($_POST['author_id'])) : 0;
        $r = hw_checkout_create_author_membership_subscription($uid, $author_id, $id, $ack);
    } elseif ($kind === 'author_tip' && function_exists('hw_checkout_create_tip_intent')) {
        $story_id = isset($_POST['story_id']) ? absint(wp_unslash($_POST['story_id'])) : 0;
        $amount_cents = isset($_POST['amount_cents']) ? absint(wp_unslash($_POST['amount_cents'])) : 0;
        $note = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash((string) $_POST['note'])) : '';
        $tip_res = hw_checkout_create_tip_intent($uid, $story_id, $amount_cents, $note, $ack);
        $r = is_wp_error($tip_res) ? ['ok' => false, 'error' => $tip_res->get_error_code()] : $tip_res;
    } elseif ($kind === 'arc_download' && function_exists('hw_checkout_create_arc_intent')) {
        $product_id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
        $r = hw_checkout_create_arc_intent($uid, $product_id, $ack);
    } else {
        $r = ['ok' => false, 'error' => 'bad_kind'];
    }
    if (empty($r['ok'])) {
        wp_send_json_error(['message' => hw_checkout_error_message((string) $r['error']), 'error' => (string) $r['error']], 400);
    }
    wp_send_json_success(['client_secret' => $r['client_secret'], 'ref' => $r['ref']]);
});

add_action('wp_ajax_hw_checkout_confirm', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $kind = isset($_POST['kind']) ? sanitize_key(wp_unslash((string) $_POST['kind'])) : '';
    $ref = isset($_POST['ref']) ? sanitize_text_field(wp_unslash((string) $_POST['ref'])) : '';
    $uid = get_current_user_id();
    if ($ref === '' || !preg_match('/^(pi|sub)_[A-Za-z0-9]+$/', $ref)) {
        wp_send_json_error(['message' => hw_checkout_error_message('bad_ref')], 400);
    }
    if ($kind === 'embers' && strpos($ref, 'pi_') === 0) {
        $res = hw_stripe_api_request('GET', 'payment_intents/' . rawurlencode($ref));
        $pi = !empty($res['ok']) ? (array) $res['data'] : [];
        if ($pi === [] || absint($pi['metadata']['user_id'] ?? 0) !== $uid) {
            wp_send_json_error(['message' => hw_checkout_error_message('not_yours')], 403);
        }
        if (($pi['status'] ?? '') === 'processing') {
            wp_send_json_success(['pending' => true, 'message' => __('Payment is processing. Embers will appear shortly.', 'default')]);
        }
        $r = hw_checkout_fulfill_ember_intent($pi);
        if (empty($r['ok'])) {
            wp_send_json_error(['message' => hw_checkout_error_message((string) $r['error'])], 400);
        }
        wp_send_json_success([
            'message' => sprintf(
                /* translators: %s: number of Embers */
                __('%s Embers added.', 'default'),
                number_format_i18n(absint($pi['metadata']['ember_amount'] ?? 0))
            ),
            'wallet' => function_exists('hw_embers_wallet_summary') ? hw_embers_wallet_summary($uid) : null,
        ]);
    }
    if ($kind === 'premium' && strpos($ref, 'sub_') === 0) {
        $res = hw_stripe_api_request('GET', 'subscriptions/' . rawurlencode($ref), ['expand' => ['latest_invoice']]);
        $sub = !empty($res['ok']) ? (array) $res['data'] : [];
        if ($sub === []) {
            wp_send_json_error(['message' => hw_checkout_error_message('not_found')], 400);
        }
        $r = hw_checkout_fulfill_subscription($sub, $uid);
        if (empty($r['ok'])) {
            if (!empty($r['pending'])) {
                wp_send_json_success(['pending' => true, 'message' => __('Payment is processing. Premium will activate shortly.', 'default')]);
            }
            wp_send_json_error(['message' => hw_checkout_error_message((string) $r['error'])], 400);
        }
        wp_send_json_success(['message' => __('Premium is active.', 'default')]);
    }
    if ($kind === 'author_membership' && strpos($ref, 'sub_') === 0 && function_exists('hw_checkout_fulfill_author_membership_subscription')) {
        $res = hw_stripe_api_request('GET', 'subscriptions/' . rawurlencode($ref), ['expand' => ['latest_invoice']]);
        $sub = !empty($res['ok']) ? (array) $res['data'] : [];
        if ($sub === []) {
            wp_send_json_error(['message' => hw_checkout_error_message('not_found')], 400);
        }
        $r = hw_checkout_fulfill_author_membership_subscription($sub, $uid);
        if (empty($r['ok'])) {
            if (!empty($r['pending'])) {
                wp_send_json_success(['pending' => true, 'message' => __('Payment is processing. Membership will activate shortly.', 'default')]);
            }
            wp_send_json_error(['message' => hw_checkout_error_message((string) $r['error'])], 400);
        }
        wp_send_json_success(['message' => __('Membership is active.', 'default')]);
    }
    if ($kind === 'author_tip' && strpos($ref, 'pi_') === 0 && function_exists('hw_checkout_fulfill_tip_intent')) {
        $res = hw_stripe_api_request('GET', 'payment_intents/' . rawurlencode($ref));
        $pi = !empty($res['ok']) ? (array) $res['data'] : [];
        if ($pi === [] || absint($pi['metadata']['user_id'] ?? 0) !== $uid) {
            wp_send_json_error(['message' => hw_checkout_error_message('not_yours')], 403);
        }
        if (($pi['status'] ?? '') === 'processing') {
            wp_send_json_success(['pending' => true, 'message' => __('Tip is processing.', 'default')]);
        }
        $r = hw_checkout_fulfill_tip_intent($pi);
        if (empty($r['ok'])) {
            wp_send_json_error(['message' => hw_checkout_error_message((string) $r['error'])], 400);
        }
        wp_send_json_success(['message' => __('Tip sent. Thank you for supporting the author!', 'default')]);
    }
    if ($kind === 'arc_download' && strpos($ref, 'pi_') === 0 && function_exists('hw_checkout_fulfill_arc_intent')) {
        $res = hw_stripe_api_request('GET', 'payment_intents/' . rawurlencode($ref));
        $pi = !empty($res['ok']) ? (array) $res['data'] : [];
        if ($pi === [] || absint($pi['metadata']['user_id'] ?? 0) !== $uid) {
            wp_send_json_error(['message' => hw_checkout_error_message('not_yours')], 403);
        }
        $r = hw_checkout_fulfill_arc_intent($pi);
        if (empty($r['ok'])) {
            wp_send_json_error(['message' => hw_checkout_error_message((string) ($r['error'] ?? 'error'))], 400);
        }
        wp_send_json_success(['message' => __('Completed arc unlocked. Ready in Library -> Downloads.', 'default')]);
    }
    wp_send_json_error(['message' => hw_checkout_error_message('bad_kind')], 400);
});

/* -------------------------------------------------------------------------
 * Assets (Wallet + Premium)
 * ---------------------------------------------------------------------- */

add_action('wp_enqueue_scripts', static function () {
    if (is_admin() || !is_user_logged_in()) {
        return;
    }
    $on_page = (function_exists('hw_wallet_is_page') && hw_wallet_is_page())
        || (function_exists('hw_premium_is_page') && hw_premium_is_page())
        || is_singular('story')
        || is_singular('chapter')
        || is_page(['cosmetics', 'studio'])
        || (function_exists('hw_is_profile_page') && hw_is_profile_page())
        || (bool) apply_filters('hw_checkout_should_enqueue', false);
    if (!$on_page || !function_exists('hw_monetization_stripe_configured') || !hw_monetization_stripe_configured()) {
        return;
    }
    $dir = trailingslashit(get_stylesheet_directory());
    $uri = trailingslashit(get_stylesheet_directory_uri());
    $css = $dir . 'CSS/HearthWriteCheckout.css';
    $js = $dir . 'JS/HearthWriteCheckout.js';
    if (!is_readable($css) || !is_readable($js)) {
        return;
    }
    // Stripe.js must load from js.stripe.com (PCI). Never bundle or self-host it.
    wp_enqueue_script('stripe-js', 'https://js.stripe.com/v3/', [], null, true);
    wp_enqueue_style('hw-checkout', $uri . 'CSS/HearthWriteCheckout.css', [], (string) filemtime($css));
    wp_enqueue_script('hw-checkout', $uri . 'JS/HearthWriteCheckout.js', ['stripe-js'], (string) filemtime($js), true);
    wp_localize_script('hw-checkout', 'hwCheckout', [
        'ajax' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('hw_story_nonce'),
        'pk' => function_exists('hw_stripe_publishable_key') ? hw_stripe_publishable_key() : '',
        'items' => hw_checkout_client_items(),
        'i18n' => [
            'buyEmbers' => __('Buy Embers', 'default'),
            'fee' => __('Processing fee', 'default'),
            'total' => __('Total', 'default'),
            'perMonth' => __('/ month', 'default'),
            'perYear' => __('/ year', 'default'),
            'dueToday' => __('Due today', 'default'),
            'pay' => __('Pay %s', 'default'),
            'subscribe' => __('Subscribe · %s / month', 'default'),
            'subscribeYear' => __('Subscribe · %s / year', 'default'),
            'processing' => __('Processing…', 'default'),
            'close' => __('Close', 'default'),
            'done' => __('Done', 'default'),
            'emberTerms' => __("Unspent Embers can be refunded within 14 days. Spent Embers can't be refunded. The processing fee is non-refundable.", 'default'),
            'planTerms' => __('I agree to be charged %s every month until I cancel in Manage billing.', 'default'),
            'planTermsYear' => __('I agree to be charged %s every year until I cancel in Manage billing.', 'default'),
            'termsRequired' => __('Please accept the terms to continue.', 'default'),
            'error' => __('Payment could not be completed. You were not charged.', 'default'),
            'loadError' => __('Checkout could not load. Refresh and try again.', 'default'),
            'shortfallNote' => __('You need %s more Embers to continue. Pick a pack below — your action will resume automatically.', 'default'),
            'choosePack' => __('Choose Ember pack', 'default'),
        ],
    ]);
}, 50);
