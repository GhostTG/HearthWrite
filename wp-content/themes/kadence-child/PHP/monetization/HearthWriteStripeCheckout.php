<?php
/**
 * Stripe Checkout Sessions, Customer Portal, Connect Express, and webhook fulfillment.
 *
 * Fail closed without HW_STRIPE_* constants. Credits Embers / subscriptions only
 * after verified webhook dispatch (see HearthWritePaymentWebhooks.php).
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/* -------------------------------------------------------------------------
 * Config maps
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_stripe_secret_key')) {
    function hw_stripe_secret_key() {
        if (function_exists('hw_secret')) {
            return hw_secret('HW_STRIPE_SECRET_KEY');
        }
        if (defined('HW_STRIPE_SECRET_KEY') && (string) HW_STRIPE_SECRET_KEY !== '') {
            return (string) HW_STRIPE_SECRET_KEY;
        }
        $env = getenv('HW_STRIPE_SECRET_KEY');
        return is_string($env) ? $env : '';
    }
}

if (!function_exists('hw_stripe_publishable_key')) {
    function hw_stripe_publishable_key() {
        if (function_exists('hw_secret_client_value')) {
            return hw_secret_client_value('HW_STRIPE_PUBLISHABLE_KEY');
        }
        if (defined('HW_STRIPE_PUBLISHABLE_KEY') && (string) HW_STRIPE_PUBLISHABLE_KEY !== '') {
            return (string) HW_STRIPE_PUBLISHABLE_KEY;
        }
        $env = getenv('HW_STRIPE_PUBLISHABLE_KEY');
        return is_string($env) ? $env : '';
    }
}

if (!function_exists('hw_embers_test_checkout_enabled')) {
    /**
     * Local/QA instant Ember pack credit (no Stripe). Never on when live Stripe keys exist.
     */
    function hw_embers_test_checkout_enabled() {
        if (function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured()) {
            return false;
        }
        if (defined('HW_EMBERS_TEST_CHECKOUT') && HW_EMBERS_TEST_CHECKOUT) {
            return true;
        }
        return (bool) apply_filters('hw_embers_test_checkout_enabled', false);
    }
}

if (!function_exists('hw_embers_checkout_available')) {
    function hw_embers_checkout_available() {
        if (function_exists('hw_monetization_stripe_configured') && hw_monetization_stripe_configured()) {
            return true;
        }
        return function_exists('hw_embers_test_checkout_enabled') && hw_embers_test_checkout_enabled();
    }
}

if (!function_exists('hw_embers_fulfill_test_pack')) {
    /**
     * @return array{ok:bool,balance:int,message:string,wallet?:array<string,mixed>}
     */
    function hw_embers_fulfill_test_pack($user_id, $pack_id) {
        $user_id = absint($user_id);
        $pack = function_exists('hw_ember_pack') ? hw_ember_pack($pack_id) : null;
        $fail = ['ok' => false, 'balance' => 0, 'message' => __('Could not complete test purchase.', 'default')];
        if ($user_id <= 0 || !$pack || !hw_embers_test_checkout_enabled()) {
            return $fail;
        }
        $amount = max(0, (int) ($pack['embers'] ?? 0));
        if ($amount <= 0 || !function_exists('hw_embers_credit_purchase')) {
            return $fail;
        }
        $ref = function_exists('hw_ledger_key')
            ? hw_ledger_key(['emb', 'test_pack', $user_id, sanitize_key((string) $pack_id), wp_generate_password(10, false)])
            : ('emb_test_' . $user_id . '_' . time());
        $result = hw_embers_credit_purchase($user_id, $amount, $ref, [
            'pack_id' => sanitize_key((string) $pack_id),
            'test_checkout' => true,
            'hard' => true,
        ]);
        if (empty($result['ok']) && empty($result['duplicate'])) {
            $fail['message'] = (string) ($result['message'] ?? $fail['message']);
            $fail['balance'] = function_exists('hw_embers_balance') ? hw_embers_balance($user_id) : 0;
            return $fail;
        }
        return [
            'ok' => true,
            'balance' => function_exists('hw_embers_balance') ? hw_embers_balance($user_id) : 0,
            'message' => __('Test purchase credited — no card charged.', 'default'),
            'wallet' => function_exists('hw_embers_wallet_summary') ? hw_embers_wallet_summary($user_id) : [],
        ];
    }
}

if (!function_exists('hw_ember_packs')) {
    /**
     * Purchasable Ember packs. stripe_price_id may be empty until configured.
     *
     * @return array<string,array{label:string,embers:int,amount_cents:int,stripe_price_id:string}>
     */
    function hw_ember_packs() {
        $defaults = [
            'ember_500' => [
                'label' => __('Spark', 'default'),
                'embers' => 500,
                'amount_cents' => 499,
                'stripe_price_id' => '',
            ],
            'ember_1000' => [
                'label' => __('Kindling', 'default'),
                'embers' => 1000,
                'amount_cents' => 999,
                'stripe_price_id' => '',
            ],
            'ember_2500' => [
                'label' => __('Hearthfire', 'default'),
                'embers' => 2500,
                'amount_cents' => 2499,
                'stripe_price_id' => '',
            ],
            'ember_5000' => [
                'label' => __('Bonfire', 'default'),
                'embers' => 5000,
                'amount_cents' => 4999,
                'stripe_price_id' => '',
            ],
        ];
        $stored = get_option('hw_ember_packs', []);
        if (is_array($stored) && $stored !== []) {
            // Migrate only the former one-cent-per-Ember prices, not custom prices.
            foreach ($defaults as $pack_id => $pack) {
                $legacy_cents = $pack['embers'];
                if (in_array($stored[$pack_id]['amount_cents'] ?? null, [$legacy_cents, (string) $legacy_cents], true)) {
                    $stored[$pack_id]['amount_cents'] = $pack['amount_cents'];
                }
            }
            $defaults = array_replace_recursive($defaults, $stored);
        }
        $price_map = get_option('hw_stripe_ember_price_ids', []);
        if (is_array($price_map)) {
            foreach ($price_map as $pack_id => $price_id) {
                $pack_id = sanitize_key((string) $pack_id);
                if ($pack_id !== '' && isset($defaults[$pack_id])) {
                    $defaults[$pack_id]['stripe_price_id'] = sanitize_text_field((string) $price_id);
                }
            }
        }
        return (array) apply_filters('hw_ember_packs', $defaults);
    }
}

if (!function_exists('hw_ember_pack')) {
    /**
     * @return array{label:string,embers:int,amount_cents:int,stripe_price_id:string}|null
     */
    function hw_ember_pack($pack_id) {
        $pack_id = sanitize_key((string) $pack_id);
        $packs = hw_ember_packs();
        return isset($packs[$pack_id]) && is_array($packs[$pack_id]) ? $packs[$pack_id] : null;
    }
}

if (!function_exists('hw_stripe_subscription_price_id')) {
    function hw_stripe_subscription_price_id($plan_slug) {
        $plan_slug = sanitize_key((string) $plan_slug);
        $map = get_option('hw_stripe_subscription_price_ids', []);
        if (!is_array($map)) {
            $map = [];
        }
        $from_option = isset($map[$plan_slug]) ? sanitize_text_field((string) $map[$plan_slug]) : '';
        $filtered = (string) apply_filters('hw_stripe_subscription_price_id', $from_option, $plan_slug);
        return $filtered;
    }
}

if (!function_exists('hw_stripe_connect_configured')) {
    function hw_stripe_connect_configured() {
        return hw_monetization_stripe_configured()
            && (bool) apply_filters('hw_stripe_connect_enabled', true);
    }
}

/* -------------------------------------------------------------------------
 * Stripe HTTP
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_stripe_api_request')) {
    /**
     * @param array<string,mixed> $body
     * @return array{ok:bool,status:int,data:array<string,mixed>,error:string}
     */
    function hw_stripe_api_request($method, $path, array $body = [], $idempotency_key = '') {
        $secret = hw_stripe_secret_key();
        if ($secret === '') {
            return ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'stripe_unconfigured'];
        }
        $method = strtoupper((string) $method);
        $url = 'https://api.stripe.com/v1/' . ltrim((string) $path, '/');
        $headers = [
            'Authorization' => 'Bearer ' . $secret,
            'Content-Type' => 'application/x-www-form-urlencoded',
        ];
        if ($idempotency_key !== '') {
            $headers['Idempotency-Key'] = substr((string) $idempotency_key, 0, 255);
        }
        $args = [
            'method' => $method,
            'timeout' => 30,
            'headers' => $headers,
        ];
        if ($method !== 'GET' && $body !== []) {
            $args['body'] = hw_stripe_encode_body($body);
        } elseif ($method === 'GET' && $body !== []) {
            $url = add_query_arg($body, $url);
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return ['ok' => false, 'status' => 0, 'data' => [], 'error' => $response->get_error_message()];
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        $raw = (string) wp_remote_retrieve_body($response);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = [];
        }
        if ($status < 200 || $status >= 300) {
            $msg = isset($data['error']['message']) ? (string) $data['error']['message'] : 'stripe_http_' . $status;
            return ['ok' => false, 'status' => $status, 'data' => $data, 'error' => $msg];
        }
        return ['ok' => true, 'status' => $status, 'data' => $data, 'error' => ''];
    }
}

if (!function_exists('hw_stripe_encode_body')) {
    /**
     * Flatten nested arrays the way Stripe's form encoder expects.
     *
     * @param array<string,mixed> $body
     * @return array<string,string>
     */
    function hw_stripe_encode_body(array $body, $prefix = '') {
        $out = [];
        foreach ($body as $key => $value) {
            $full = $prefix === '' ? (string) $key : $prefix . '[' . $key . ']';
            if (is_array($value)) {
                $out = array_merge($out, hw_stripe_encode_body($value, $full));
            } elseif (is_bool($value)) {
                $out[$full] = $value ? 'true' : 'false';
            } elseif ($value === null) {
                continue;
            } else {
                $out[$full] = (string) $value;
            }
        }
        return $out;
    }
}

/* -------------------------------------------------------------------------
 * Customer + subscription helpers
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_stripe_customer_id_for_user')) {
    function hw_stripe_customer_id_for_user($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return '';
        }
        return (string) get_user_meta($user_id, 'hw_stripe_customer_id', true);
    }
}

if (!function_exists('hw_stripe_ensure_customer')) {
    function hw_stripe_ensure_customer($user_id) {
        $user_id = absint($user_id);
        $existing = hw_stripe_customer_id_for_user($user_id);
        if ($existing !== '') {
            return $existing;
        }
        $user = get_userdata($user_id);
        if (!$user) {
            return '';
        }
        $res = hw_stripe_api_request('POST', 'customers', [
            'email' => (string) $user->user_email,
            'name' => (string) $user->display_name,
            'metadata' => [
                'user_id' => (string) $user_id,
            ],
        ], 'hw_cust_' . $user_id);
        if (empty($res['ok']) || empty($res['data']['id'])) {
            return '';
        }
        $cid = (string) $res['data']['id'];
        update_user_meta($user_id, 'hw_stripe_customer_id', $cid);
        return $cid;
    }
}

if (!function_exists('hw_subscription_upsert')) {
    /**
     * @param array<string,mixed> $fields
     * @return bool
     */
    function hw_subscription_upsert($user_id, $plan_slug, $status, array $fields = []) {
        global $wpdb;
        $user_id = absint($user_id);
        $plan_slug = sanitize_key((string) $plan_slug);
        $status = sanitize_key((string) $status);
        if ($user_id <= 0 || $plan_slug === '' || $status === '') {
            return false;
        }
        $t = hw_monetization_table('hw_subscriptions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            update_user_meta($user_id, 'hw_' . $plan_slug . '_active', $status === 'active' ? '1' : '');
            if ($plan_slug === 'reader_premium') {
                update_user_meta($user_id, 'hw_premium_active', $status === 'active' ? '1' : '');
            }
            return true;
        }
        $now = current_time('mysql');
        $has_cust = isset($fields['stripe_customer_id']);
        $has_sub = isset($fields['stripe_subscription_id']);
        $has_end = array_key_exists('current_period_end', $fields);
        $customer_id = $has_cust ? sanitize_text_field((string) $fields['stripe_customer_id']) : '';
        $subscription_id = $has_sub ? sanitize_text_field((string) $fields['stripe_subscription_id']) : '';
        $period_end = ($has_end && $fields['current_period_end'])
            ? sanitize_text_field((string) $fields['current_period_end'])
            : null;

        // Atomic UPSERT against UNIQUE KEY uniq_user_plan (user_id, plan_slug) avoids
        // first-insert races between hw_checkout_confirm and concurrent Stripe webhooks.
        $update_parts = ['status = VALUES(status)', 'updated_at = VALUES(updated_at)'];
        if ($has_cust) {
            $update_parts[] = 'stripe_customer_id = VALUES(stripe_customer_id)';
        }
        if ($has_sub) {
            $update_parts[] = 'stripe_subscription_id = VALUES(stripe_subscription_id)';
        }
        if ($has_end) {
            $update_parts[] = 'current_period_end = VALUES(current_period_end)';
        }
        $update_sql = implode(', ', $update_parts);

        if ($period_end === null) {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $update_sql is built from static column literals.
            $result = $wpdb->query($wpdb->prepare(
                "INSERT INTO %i (user_id, plan_slug, status, stripe_customer_id, stripe_subscription_id, current_period_end, created_at, updated_at)
                 VALUES (%d, %s, %s, %s, %s, NULL, %s, %s)
                 ON DUPLICATE KEY UPDATE {$update_sql}",
                $t,
                $user_id,
                $plan_slug,
                $status,
                $customer_id,
                $subscription_id,
                $now,
                $now
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        } else {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $update_sql is built from static column literals.
            $result = $wpdb->query($wpdb->prepare(
                "INSERT INTO %i (user_id, plan_slug, status, stripe_customer_id, stripe_subscription_id, current_period_end, created_at, updated_at)
                 VALUES (%d, %s, %s, %s, %s, %s, %s, %s)
                 ON DUPLICATE KEY UPDATE {$update_sql}",
                $t,
                $user_id,
                $plan_slug,
                $status,
                $customer_id,
                $subscription_id,
                $period_end,
                $now,
                $now
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
        return false !== $result;
    }
}

/* -------------------------------------------------------------------------
 * Checkout session builders
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_stripe_create_checkout_session')) {
    /**
     * @param array<string,mixed> $params
     * @return array{ok:bool,url:string,id:string,error:string}
     */
    function hw_stripe_create_checkout_session(array $params) {
        $idem_key = 'hw_cs_' . wp_generate_password(16, false, false);
        $res = hw_stripe_api_request('POST', 'checkout/sessions', $params, $idem_key);
        if (empty($res['ok'])) {
            return ['ok' => false, 'url' => '', 'id' => '', 'error' => (string) ($res['error'] ?? 'checkout_failed')];
        }
        return [
            'ok' => true,
            'url' => (string) ($res['data']['url'] ?? ''),
            'id' => (string) ($res['data']['id'] ?? ''),
            'error' => '',
        ];
    }
}

if (!function_exists('hw_stripe_create_premium_checkout_session')) {
    /**
     * @return array{ok:bool,url:string,id:string,error:string,coming_soon?:bool}
     */
    function hw_stripe_create_premium_checkout_session($user_id, $plan_slug, string $interval = 'month') {
        $user_id = absint($user_id);
        $plan_slug = sanitize_key((string) $plan_slug);
        if ($plan_slug === 'premium') {
            $plan_slug = 'reader_premium';
        }
        $interval = sanitize_key((string) $interval) === 'year' ? 'year' : 'month';
        $plan = hw_subscription_plan($plan_slug);
        if (!$plan) {
            return ['ok' => false, 'url' => '', 'id' => '', 'error' => 'unknown_plan'];
        }
        $perks = (array) ($plan['perks'] ?? []);
        if (!empty($perks['organic_ranking'])) {
            return ['ok' => false, 'url' => '', 'id' => '', 'error' => 'invalid_plan'];
        }
        if (!hw_monetization_stripe_configured()) {
            return ['ok' => false, 'url' => '', 'id' => '', 'error' => 'coming_soon', 'coming_soon' => true];
        }
        if (function_exists('hw_checkout_subscription_row_active') && hw_checkout_subscription_row_active($user_id, $plan_slug)) {
            return ['ok' => false, 'url' => '', 'id' => '', 'error' => 'already_active'];
        }
        $price_id = $interval === 'month' ? hw_stripe_subscription_price_id($plan_slug) : '';
        $customer = hw_stripe_ensure_customer($user_id);
        $success = add_query_arg('sub', 'success', home_url('/premium/'));
        $cancel = add_query_arg('sub', 'cancel', home_url('/premium/'));
        if ($price_id !== '') {
            $line_items = [
                ['price' => $price_id, 'quantity' => 1],
            ];
        } else {
            if ($interval === 'year') {
                $unit_amount = max(100, (int) ($plan['annual_price_cents'] ?? ($plan_slug === 'author_premium' ? 9999 : 4999)));
            } else {
                $unit_amount = max(100, (int) ($plan['price_cents'] ?? ($plan_slug === 'author_premium' ? 999 : 499)));
            }
            $line_items = [
                [
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => $unit_amount,
                        'recurring' => ['interval' => $interval],
                        'product_data' => [
                            'name' => sprintf('HearthWrite %s (%s)', (string) ($plan['label'] ?? ucfirst(str_replace('_', ' ', $plan_slug))), $interval === 'year' ? 'Annual' : 'Monthly'),
                            'metadata' => [
                                'plan_slug' => $plan_slug,
                                'billing_interval' => $interval,
                            ],
                        ],
                    ],
                    'quantity' => 1,
                ],
            ];
        }
        $body = [
            'mode' => 'subscription',
            'success_url' => $success,
            'cancel_url' => $cancel,
            'client_reference_id' => 'premium_' . $user_id . '_' . $plan_slug,
            'line_items' => $line_items,
            'metadata' => [
                'user_id' => (string) $user_id,
                'plan_slug' => $plan_slug,
                'hw_kind' => 'premium_subscription',
            ],
            'subscription_data' => [
                'metadata' => [
                    'user_id' => (string) $user_id,
                    'plan_slug' => $plan_slug,
                    'hw_kind' => 'premium_subscription',
                ],
            ],
        ];
        if ($customer !== '') {
            $body['customer'] = $customer;
        }
        return hw_stripe_create_checkout_session($body);
    }
}

if (!function_exists('hw_stripe_create_embers_checkout_session')) {
    /**
     * @return array{ok:bool,url:string,id:string,error:string,coming_soon?:bool}
     */
    function hw_stripe_create_embers_checkout_session($user_id, $pack_id) {
        $user_id = absint($user_id);
        $pack = hw_ember_pack($pack_id);
        if (!$pack) {
            return ['ok' => false, 'url' => '', 'id' => '', 'error' => 'unknown_pack'];
        }
        if (function_exists('hw_embers_user_is_frozen') && hw_embers_user_is_frozen($user_id)) {
            return ['ok' => false, 'url' => '', 'id' => '', 'error' => 'account_frozen'];
        }
        if (!hw_monetization_stripe_configured()) {
            if (function_exists('hw_embers_test_checkout_enabled') && hw_embers_test_checkout_enabled()) {
                $fulfilled = function_exists('hw_embers_fulfill_test_pack')
                    ? hw_embers_fulfill_test_pack($user_id, $pack_id)
                    : ['ok' => false];
                if (!empty($fulfilled['ok'])) {
                    return [
                        'ok' => true,
                        'url' => '',
                        'id' => 'test_' . sanitize_key((string) $pack_id),
                        'error' => '',
                        'fulfilled' => true,
                        'message' => (string) ($fulfilled['message'] ?? ''),
                        'wallet' => $fulfilled['wallet'] ?? null,
                        'balance' => (int) ($fulfilled['balance'] ?? 0),
                    ];
                }
            }
            return ['ok' => false, 'url' => '', 'id' => '', 'error' => 'coming_soon', 'coming_soon' => true];
        }
        $price_id = (string) ($pack['stripe_price_id'] ?? '');
        $embers = max(0, (int) ($pack['embers'] ?? 0));
        if ($embers <= 0) {
            return ['ok' => false, 'url' => '', 'id' => '', 'error' => 'invalid_pack'];
        }
        $customer = hw_stripe_ensure_customer($user_id);
        $success = add_query_arg('purchase', 'success', home_url('/wallet/'));
        $cancel = add_query_arg('purchase', 'cancel', home_url('/wallet/'));
        $product_name = sprintf(
            /* translators: 1: pack label, 2: ember count */
            __('%1$s — %2$s Embers', 'default'),
            (string) ($pack['label'] ?? __('Embers', 'default')),
            number_format_i18n($embers)
        );
        $listed_amount = max(50, (int) ($pack['amount_cents'] ?? $embers));
        $buyer_fee = function_exists('hw_monetization_buyer_fee_cents')
            ? (int) hw_monetization_buyer_fee_cents($listed_amount)
            : 0;
        $body = [
            'mode' => 'payment',
            'success_url' => $success,
            'cancel_url' => $cancel,
            'client_reference_id' => 'embers_' . $user_id . '_' . sanitize_key((string) $pack_id),
            'metadata' => [
                'user_id' => (string) $user_id,
                'pack_id' => sanitize_key((string) $pack_id),
                'ember_amount' => (string) $embers,
                'listed_cents' => (string) $listed_amount,
                'buyer_fee_cents' => (string) $buyer_fee,
                'hw_kind' => 'ember_pack',
            ],
        ];
        if ($price_id !== '') {
            $body['line_items'] = [
                ['price' => $price_id, 'quantity' => 1],
            ];
        } else {
            $body['line_items'] = [
                [
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => $listed_amount,
                        'product_data' => [
                            'name' => $product_name,
                            'metadata' => [
                                'pack_id' => sanitize_key((string) $pack_id),
                                'ember_amount' => (string) $embers,
                            ],
                        ],
                    ],
                    'quantity' => 1,
                ],
            ];
            if ($buyer_fee > 0) {
                $body['line_items'][] = [
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => $buyer_fee,
                        'product_data' => [
                            'name' => __('Payment processing fee', 'default'),
                        ],
                    ],
                    'quantity' => 1,
                ];
            }
        }
        if ($customer !== '') {
            $body['customer'] = $customer;
        }
        return hw_stripe_create_checkout_session($body);
    }
}

if (!function_exists('hw_stripe_create_billing_portal_session')) {
    /**
     * @return array{ok:bool,url:string,error:string}
     */
    function hw_stripe_create_billing_portal_session($user_id) {
        $user_id = absint($user_id);
        if (!hw_monetization_stripe_configured()) {
            return ['ok' => false, 'url' => '', 'error' => 'coming_soon'];
        }
        $customer = hw_stripe_ensure_customer($user_id);
        if ($customer === '') {
            return ['ok' => false, 'url' => '', 'error' => 'no_customer'];
        }
        $res = hw_stripe_api_request('POST', 'billing_portal/sessions', [
            'customer' => $customer,
            'return_url' => home_url('/premium/'),
        ]);
        if (empty($res['ok'])) {
            return ['ok' => false, 'url' => '', 'error' => (string) ($res['error'] ?? 'portal_failed')];
        }
        return ['ok' => true, 'url' => (string) ($res['data']['url'] ?? ''), 'error' => ''];
    }
}

/* -------------------------------------------------------------------------
 * Connect Express + payouts
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_stripe_connect_account_id')) {
    function hw_stripe_connect_account_id($user_id) {
        return (string) get_user_meta(absint($user_id), 'hw_stripe_connect_account_id', true);
    }
}

if (!function_exists('hw_stripe_connect_status_summary')) {
    /**
     * @return array{account_id:string,onboarded:bool,charges_enabled:bool,payouts_enabled:bool,details_submitted:bool,message:string}
     */
    function hw_stripe_connect_status_summary($user_id) {
        $account_id = hw_stripe_connect_account_id($user_id);
        $summary = [
            'account_id' => $account_id,
            'onboarded' => false,
            'charges_enabled' => false,
            'payouts_enabled' => false,
            'details_submitted' => false,
            'message' => '',
        ];
        if (!hw_stripe_connect_configured()) {
            $summary['message'] = __('Creator payouts are not configured yet.', 'default');
            return $summary;
        }
        if ($account_id === '') {
            $summary['message'] = __('Connect Stripe to withdraw creator earnings.', 'default');
            return $summary;
        }
        $res = hw_stripe_api_request('GET', 'accounts/' . rawurlencode($account_id));
        if (empty($res['ok'])) {
            $summary['message'] = __('Could not refresh Connect status.', 'default');
            return $summary;
        }
        $data = $res['data'];
        $summary['charges_enabled'] = !empty($data['charges_enabled']);
        $summary['payouts_enabled'] = !empty($data['payouts_enabled']);
        $summary['details_submitted'] = !empty($data['details_submitted']);
        $summary['onboarded'] = $summary['details_submitted'] && $summary['payouts_enabled'];
        $summary['message'] = $summary['onboarded']
            ? __('Payouts ready.', 'default')
            : __('Finish Stripe onboarding to enable payouts.', 'default');
        return $summary;
    }
}

if (!function_exists('hw_stripe_connect_onboard_link')) {
    /**
     * @param int    $user_id
     * @param string $return_base Optional return URL override (defaults to Studio payouts tab).
     * @return array{ok:bool,url:string,error:string}
     */
    function hw_stripe_connect_onboard_link($user_id, $return_base = '') {
        $user_id = absint($user_id);
        if (!hw_stripe_connect_configured()) {
            return ['ok' => false, 'url' => '', 'error' => 'connect_disabled'];
        }
        $account_id = hw_stripe_connect_account_id($user_id);
        if ($account_id === '') {
            $user = get_userdata($user_id);
            $create = hw_stripe_api_request('POST', 'accounts', [
                'type' => 'express',
                'email' => $user ? (string) $user->user_email : '',
                'capabilities' => [
                    'transfers' => ['requested' => 'true'],
                ],
                'metadata' => [
                    'user_id' => (string) $user_id,
                ],
            ], 'hw_connect_' . $user_id);
            if (empty($create['ok']) || empty($create['data']['id'])) {
                return ['ok' => false, 'url' => '', 'error' => (string) ($create['error'] ?? 'account_create_failed')];
            }
            $account_id = (string) $create['data']['id'];
            update_user_meta($user_id, 'hw_stripe_connect_account_id', $account_id);
        }
        $custom_return = is_string($return_base) && $return_base !== '' ? esc_url_raw($return_base) : '';
        $payout_return_base = $custom_return !== ''
            ? $custom_return
            : (function_exists('hw_author_dashboard_panel_url')
                ? add_query_arg('hw_mono_tab', 'payouts', hw_author_dashboard_panel_url('monetization'))
                : home_url('/wallet/#payouts'));
        $link = hw_stripe_api_request('POST', 'account_links', [
            'account' => $account_id,
            'refresh_url' => add_query_arg('payout', 'refresh', $payout_return_base),
            'return_url' => add_query_arg('payout', 'return', $payout_return_base),
            'type' => 'account_onboarding',
        ]);
        if (empty($link['ok'])) {
            return ['ok' => false, 'url' => '', 'error' => (string) ($link['error'] ?? 'link_failed')];
        }
        return ['ok' => true, 'url' => (string) ($link['data']['url'] ?? ''), 'error' => ''];
    }
}

if (!function_exists('hw_stripe_withdrawable_entry_types')) {
    /**
     * Creator-earned ledger credit entry types eligible for cash-out.
     * Purchased Ember packs and monthly Premium stipends are deliberately excluded.
     *
     * @return string[]
     */
    function hw_stripe_withdrawable_entry_types() {
        return [
            'tip_credit',
            'advance_chapter_credit',
            'membership_credit',
            'calling_payout',
            'ad_revshare_credit',
            'arc_download_credit',
            'author_cosmetic_credit',
            'cosmetic_split',
            'payout_reverse',
        ];
    }
}

if (!function_exists('hw_stripe_compute_withdrawable_from_rows')) {
    /**
     * Pure calculation of withdrawable Embers from ledger rows.
     *
     * @param array<int,array<string,mixed>> $rows
     */
    function hw_stripe_compute_withdrawable_from_rows(array $rows): int {
        $credit_types = hw_stripe_withdrawable_entry_types();
        $total = 0;
        foreach ($rows as $row) {
            $type = (string) ($row['entry_type'] ?? '');
            $amt = max(0, (int) ($row['amount_cents'] ?? 0));
            if ($amt <= 0) {
                continue;
            }
            if (in_array($type, $credit_types, true)) {
                $total += $amt;
                continue;
            }
            if ($type === 'grant') {
                $meta_raw = (string) ($row['meta_json'] ?? '');
                if ($meta_raw !== '' && strpos($meta_raw, 'payout_reverse') !== false) {
                    $meta = json_decode($meta_raw, true);
                    if (is_array($meta) && ($meta['reason'] ?? '') === 'payout_reverse') {
                        $total += $amt;
                    }
                }
                continue;
            }
            if ($type === 'spend') {
                $meta_raw = (string) ($row['meta_json'] ?? '');
                if ($meta_raw !== '' && strpos($meta_raw, 'payout') !== false) {
                    $meta = json_decode($meta_raw, true);
                    if (is_array($meta) && ($meta['reason'] ?? '') === 'payout') {
                        $total -= $amt;
                    }
                }
                continue;
            }
            if ($type === 'payout' || $type === 'escrow_hold') {
                $total -= $amt;
            }
        }
        return max(0, $total);
    }
}

if (!function_exists('hw_stripe_withdrawable_embers')) {
    /**
     * Embers available to withdraw: ONLY creator-earned ledger credits minus
     * payout debits and active holds. Purchased packs and Premium stipends
     * are never withdrawable.
     */
    function hw_stripe_withdrawable_embers($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        $tbl = function_exists('hw_embers_ledger_table')
            ? hw_embers_ledger_table()
            : (function_exists('hw_ledger_table') ? hw_ledger_table() : ($wpdb->prefix . 'hw_monetization_ledger'));
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return 0;
        }
        $credit_types = hw_stripe_withdrawable_entry_types();
        $query_types = array_merge($credit_types, ['grant', 'payout', 'escrow_hold', 'spend']);
        $type_placeholders = implode(',', array_fill(0, count($query_types), '%s'));
        $params = array_merge([$tbl, $user_id], $query_types);
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders match $query_types.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT entry_type, amount_cents, meta_json
                 FROM %i
                 WHERE account_id = %d
                   AND account_type IN ('embers', 'ember_payable')
                   AND entry_type IN ({$type_placeholders})",
                $params
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $bal = hw_stripe_compute_withdrawable_from_rows(is_array($rows) ? $rows : []);
        return max(0, (int) apply_filters('hw_stripe_withdrawable_embers', $bal, $user_id));
    }
}

if (!function_exists('hw_stripe_request_payout')) {
    /**
     * Debit Embers and create a Stripe Transfer to the connected account.
     *
     * @param array<string,mixed> $opts
     * @return array{ok:bool,error:string,transfer_id:string,balance:int}
     */
    function hw_stripe_request_payout($user_id, $amount_embers, array $opts = []) {
        $user_id = absint($user_id);
        $amount_embers = max(0, (int) $amount_embers);
        $min = isset($opts['min_embers_override'])
            ? max(1, (int) $opts['min_embers_override'])
            : (function_exists('hw_stripe_payout_min_embers')
                ? hw_stripe_payout_min_embers($user_id)
                : max(1, (int) apply_filters('hw_stripe_payout_min_embers', 2000, $user_id)));
        if ($user_id <= 0 || $amount_embers < $min) {
            return ['ok' => false, 'error' => 'below_minimum', 'transfer_id' => '', 'balance' => 0];
        }
        if (function_exists('hw_embers_user_is_frozen') && hw_embers_user_is_frozen($user_id)) {
            return ['ok' => false, 'error' => 'account_frozen', 'transfer_id' => '', 'balance' => 0];
        }
        $status = hw_stripe_connect_status_summary($user_id);
        if (empty($status['onboarded']) || $status['account_id'] === '') {
            return ['ok' => false, 'error' => 'not_onboarded', 'transfer_id' => '', 'balance' => 0];
        }
        $available = hw_stripe_withdrawable_embers($user_id);
        if ($amount_embers > $available) {
            return ['ok' => false, 'error' => 'insufficient_funds', 'transfer_id' => '', 'balance' => $available];
        }
        // 1 Ember ≈ $0.01 USD for transfer (filterable).
        $cents_per_ember = max(1, (int) apply_filters('hw_stripe_cents_per_ember', 1, $user_id));
        $gross_cents = $amount_embers * $cents_per_ember;
        $bps = isset($opts['fee_bps_override'])
            ? max(0, (int) $opts['fee_bps_override'])
            : (function_exists('hw_monetization_fee_bps_payout')
                ? (int) hw_monetization_fee_bps_payout()
                : 0);
        if (!empty($opts['zero_fee'])) {
            $transfer_cents = max(1, $gross_cents);
            $early_fee_cents = 0;
        } elseif (function_exists('hw_monetization_payout_net_cents')) {
            $payout_calc = hw_monetization_payout_net_cents($gross_cents, $amount_embers, $user_id);
            $transfer_cents = max(1, (int) $payout_calc['creator']);
            $early_fee_cents = (int) $payout_calc['early_fee_cents'];
        } else {
            $split = function_exists('hw_monetization_split_amount')
                ? hw_monetization_split_amount($gross_cents, $bps)
                : ['creator' => $gross_cents, 'platform' => 0];
            $transfer_cents = max(1, (int) ($split['creator'] ?? $gross_cents));
            $early_fee_cents = 0;
        }
        $ref = !empty($opts['idempotency_key'])
            ? sanitize_text_field((string) $opts['idempotency_key'])
            : ('payout:' . $user_id . ':' . time() . ':' . wp_generate_password(8, false));
        $hard_sql = function_exists('hw_ledger_hard_ember_sql')
            ? hw_ledger_hard_ember_sql()
            : "(entry_type IN ('purchase','webhook_credit','stripe_credit','premium_stipend') OR meta_json LIKE '%\"hard\":true%' OR meta_json LIKE '%\"hard\": true%')";
        $debit = function_exists('hw_ledger_debit')
            ? hw_ledger_debit([
                'account_type' => defined('HW_EMBERS_ACCOUNT') ? HW_EMBERS_ACCOUNT : 'embers',
                'account_id' => $user_id,
                'entry_type' => 'payout',
                'amount' => $amount_embers,
                'currency' => defined('HW_EMBERS_CURRENCY') ? HW_EMBERS_CURRENCY : 'EMB',
                'key' => $ref,
                'meta' => [
                    'reason' => 'payout',
                    'hard' => true,
                    'fee_bps' => $bps,
                    'early_fee_cents' => $early_fee_cents,
                    'transfer_cents' => $transfer_cents,
                ],
                'account_types' => function_exists('hw_embers_legacy_account_types') ? hw_embers_legacy_account_types() : ['embers'],
                'currencies' => function_exists('hw_embers_legacy_currencies') ? hw_embers_legacy_currencies() : ['EMB'],
                'balance_extra' => $hard_sql,
            ])
            : ['ok' => false, 'error' => 'no_ledger'];
        if (empty($debit['ok'])) {
            return [
                'ok' => false,
                'error' => (string) ($debit['error'] ?? ($debit['message'] ?? 'debit_failed')),
                'transfer_id' => '',
                'balance' => function_exists('hw_embers_balance') ? (int) hw_embers_balance($user_id) : 0,
            ];
        }
        $transfer = hw_stripe_api_request('POST', 'transfers', [
            'amount' => $transfer_cents,
            'currency' => 'usd',
            'destination' => $status['account_id'],
            'metadata' => [
                'user_id' => (string) $user_id,
                'ember_amount' => (string) $amount_embers,
                'ledger_ref' => $ref,
                'fee_bps' => (string) $bps,
                'early_fee_cents' => (string) $early_fee_cents,
            ],
        ], $ref);
        if (empty($transfer['ok'])) {
            // Best-effort reverse: credit back as payout_reverse so withdrawable quota restores accurately.
            if (function_exists('hw_embers_ledger_write')) {
                hw_embers_ledger_write($user_id, 'payout_reverse', $amount_embers, $ref . ':reverse', [
                    'reason' => 'payout_reverse',
                    'hard' => true,
                ]);
            } elseif (function_exists('hw_embers_grant')) {
                hw_embers_grant($user_id, $amount_embers, 'payout_reverse', $ref . ':reverse');
            }
            return [
                'ok' => false,
                'error' => (string) ($transfer['error'] ?? 'transfer_failed'),
                'transfer_id' => '',
                'balance' => function_exists('hw_embers_balance') ? (int) hw_embers_balance($user_id) : 0,
            ];
        }
        return [
            'ok' => true,
            'error' => '',
            'transfer_id' => (string) ($transfer['data']['id'] ?? ''),
            'balance' => function_exists('hw_embers_balance') ? (int) hw_embers_balance($user_id) : 0,
        ];
    }
}

if (!function_exists('hw_stripe_run_monthly_creator_payouts')) {
    /**
     * Monthly automatic Stripe Connect Express payout cron for onboarded creators
     * with >= 5,000 withdrawable Embers ($50+, 0% fee).
     *
     * Guarded behind site option hw_auto_payouts_enabled (defaults OFF) so no
     * real transfers run until explicitly enabled by the site owner.
     *
     * @return array{ok:bool,skipped?:string,processed:int,succeeded:int,failed:int,period:string}
     */
    function hw_stripe_run_monthly_creator_payouts(string $period_ym = '') {
        $ym = preg_match('/^\d{4}-\d{2}$/', $period_ym)
            ? $period_ym
            : gmdate('Y-m');
        if (!get_option('hw_auto_payouts_enabled', false)) {
            return ['ok' => true, 'skipped' => 'disabled', 'processed' => 0, 'succeeded' => 0, 'failed' => 0, 'period' => $ym];
        }
        if (!function_exists('hw_monetization_stripe_configured') || !hw_monetization_stripe_configured()) {
            return ['ok' => false, 'skipped' => 'stripe_unconfigured', 'processed' => 0, 'succeeded' => 0, 'failed' => 0, 'period' => $ym];
        }
        global $wpdb;
        $threshold = max(5000, (int) apply_filters('hw_monthly_auto_payout_min_embers', 5000));
        $user_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT user_id FROM %i WHERE meta_key = %s AND meta_value <> ''",
            $wpdb->usermeta,
            'hw_stripe_connect_account_id'
        ));
        $processed = 0;
        $succeeded = 0;
        $failed = 0;
        foreach ((array) $user_ids as $uid_raw) {
            $uid = absint($uid_raw);
            if ($uid <= 0) {
                continue;
            }
            $idem = 'auto_payout:' . $ym . ':' . $uid;
            $last_ym = (string) get_user_meta($uid, 'hw_auto_payout_last_ym', true);
            if ($last_ym === $ym) {
                continue;
            }
            $avail = hw_stripe_withdrawable_embers($uid);
            if ($avail < $threshold) {
                continue;
            }
            $status = hw_stripe_connect_status_summary($uid);
            if (empty($status['onboarded']) || $status['account_id'] === '') {
                continue;
            }
            $processed++;
            $res = hw_stripe_request_payout($uid, $avail, [
                'idempotency_key' => $idem,
                'min_embers_override' => $threshold,
                'fee_bps_override' => 0,
                'zero_fee' => true,
            ]);
            if (!empty($res['ok'])) {
                update_user_meta($uid, 'hw_auto_payout_last_ym', $ym);
                $succeeded++;
            } else {
                $failed++;
                if (function_exists('hw_log')) {
                    hw_log('error', 'stripe', 'Monthly auto-payout failed', [
                        'user_id' => $uid,
                        'period' => $ym,
                        'embers' => $avail,
                        'error' => (string) ($res['error'] ?? 'unknown'),
                    ]);
                }
            }
        }
        return ['ok' => $failed === 0, 'processed' => $processed, 'succeeded' => $succeeded, 'failed' => $failed, 'period' => $ym];
    }
}
add_action('hw_monthly_creator_payout_cron', static function (): void { hw_stripe_run_monthly_creator_payouts(); });

add_action('init', static function () {
    if (!wp_next_scheduled('hw_monthly_creator_payout_cron')) {
        wp_schedule_event(strtotime('first day of next month 06:00:00 UTC') ?: (time() + DAY_IN_SECONDS), 'monthly', 'hw_monthly_creator_payout_cron');
    }
}, 90);

/* -------------------------------------------------------------------------
 * Webhook fulfillment
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_stripe_period_end_mysql')) {
    function hw_stripe_period_end_mysql($unix) {
        $unix = (int) $unix;
        if ($unix <= 0) {
            return null;
        }
        return gmdate('Y-m-d H:i:s', $unix);
    }
}

require_once __DIR__ . '/HearthWriteStripeCheckoutPayouts.php';
