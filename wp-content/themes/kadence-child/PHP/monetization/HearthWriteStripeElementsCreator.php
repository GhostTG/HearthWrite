<?php
/**
 * Wave 2A — Card-direct Stripe Elements checkout & webhooks for:
 *   - Native Author Memberships (90/10 recurring Stripe subscriptions)
 *   - Card-direct Reader Tips (90/10 Stripe PaymentIntents)
 *
 * All ledger credits are idempotent via hw_ledger_write() idempotency_key
 * and guarded by MySQL GET_LOCK so webhook replays and confirm races never double-credit.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_creator_membership_split')) {
    /**
     * Compute 90/10 creator membership split in Embers, respecting absorb_fee.
     *
     * When absorb_fee is false, the buyer pays price_cents + buyer_fee_cents
     * and the creator receives 90% of embers_per_month.
     * When absorb_fee is true, the buyer pays price_cents and Stripe's
     * processing fee (converted to Embers) is deducted from the creator share
     * (never below 0).
     *
     * @return array{creator:int,platform:int,fee_embers:int,fee_cents:int,total_cents:int,bps:int}
     */
    function hw_creator_membership_split(int $embers_per_month, int $price_cents, bool $absorb_fee): array {
        $embers_per_month = max(0, $embers_per_month);
        $price_cents = max(0, $price_cents);
        $bps = function_exists('hw_monetization_fee_bps_memberships')
            ? (int) hw_monetization_fee_bps_memberships()
            : 1000;
        $split = function_exists('hw_monetization_split_amount')
            ? hw_monetization_split_amount($embers_per_month, $bps)
            : [
                'creator' => $embers_per_month - (int) round(($embers_per_month * $bps) / 10000),
                'platform' => (int) round(($embers_per_month * $bps) / 10000),
                'bps' => $bps,
            ];
        $fee_cents = function_exists('hw_monetization_buyer_fee_cents')
            ? (int) hw_monetization_buyer_fee_cents($price_cents)
            : 0;
        $unit = function_exists('hw_ember_cents') ? max(1, (int) hw_ember_cents()) : 1;
        $fee_embers = $absorb_fee ? (int) ceil($fee_cents / $unit) : 0;
        $creator = max(0, (int) ($split['creator'] ?? 0) - $fee_embers);
        $total_cents = $absorb_fee ? $price_cents : ($price_cents + $fee_cents);

        return [
            'creator' => $creator,
            'platform' => (int) ($split['platform'] ?? 0),
            'fee_embers' => $fee_embers,
            'fee_cents' => $fee_cents,
            'total_cents' => $total_cents,
            'bps' => $bps,
        ];
    }
}

if (!function_exists('hw_checkout_author_membership_quote')) {
    /**
     * Server-side authoritative quote for a card-direct author membership tier.
     *
     * @return array<string,mixed>|null
     */
    function hw_checkout_author_membership_quote(int $author_id, string $tier_slug) {
        if ($author_id <= 0 || !function_exists('hw_author_membership_get_tiers')) {
            return null;
        }
        $tier_slug = sanitize_key($tier_slug);
        $tiers = hw_author_membership_get_tiers($author_id);
        $tier = null;
        foreach ($tiers as $t) {
            if (($t['slug'] ?? '') === $tier_slug) {
                $tier = $t;
                break;
            }
        }
        if ($tier === null) {
            return null;
        }
        $embers = max(100, (int) ($tier['embers'] ?? 500));
        $unit = function_exists('hw_ember_cents') ? max(1, (int) hw_ember_cents()) : 1;
        $price_cents = max(100, (int) ($tier['price_cents'] ?? ($embers * $unit)));
        $absorb_fee = !empty($tier['absorb_fee']);
        $split = hw_creator_membership_split($embers, $price_cents, $absorb_fee);

        return [
            'author_id' => $author_id,
            'tier_slug' => $tier_slug,
            'title' => (string) ($tier['title'] ?? ''),
            'embers_per_month' => $embers,
            'price_cents' => $price_cents,
            'absorb_fee' => $absorb_fee,
            'fee_cents' => $absorb_fee ? 0 : (int) $split['fee_cents'],
            'total_cents' => (int) $split['total_cents'],
            'creator_embers' => (int) $split['creator'],
        ];
    }
}

if (!function_exists('hw_checkout_author_membership_price_id')) {
    /**
     * Find or create a recurring monthly Stripe Price for an author membership tier.
     */
    function hw_checkout_author_membership_price_id(int $author_id, string $tier_slug, int $total_cents, string $title = ''): string {
        if ($author_id <= 0 || $tier_slug === '' || $total_cents < 100 || !function_exists('hw_stripe_api_request')) {
            return '';
        }
        $lookup = 'hw_am_' . $author_id . '_' . sanitize_key($tier_slug) . '_' . $total_cents;
        $mode = function_exists('hw_checkout_stripe_mode') ? hw_checkout_stripe_mode() : 'test';
        $cache_key = 'hw_stripe_am_price_' . $mode . '_' . md5($lookup);
        $cached = get_option($cache_key, '');
        if (is_string($cached) && strpos($cached, 'price_') === 0) {
            return $cached;
        }
        $found = hw_stripe_api_request('GET', 'prices', [
            'lookup_keys' => [$lookup],
            'active' => 'true',
            'limit' => 1,
        ]);
        if (!empty($found['ok']) && !empty($found['data']['data'][0]['id'])) {
            $pid = sanitize_text_field((string) $found['data']['data'][0]['id']);
            update_option($cache_key, $pid, false);
            return $pid;
        }
        $author_name = (string) get_the_author_meta('display_name', $author_id);
        $prod_name = trim(($author_name !== '' ? $author_name . ' — ' : '') . ($title !== '' ? $title : $tier_slug));
        $created = hw_stripe_api_request('POST', 'prices', [
            'currency' => 'usd',
            'unit_amount' => $total_cents,
            'recurring' => ['interval' => 'month'],
            'lookup_key' => $lookup,
            'transfer_lookup_key' => 'true',
            'product_data' => [
                'name' => 'HearthWrite Membership · ' . $prod_name,
            ],
            'metadata' => [
                'kind' => 'author_membership',
                'author_id' => (string) $author_id,
                'tier_slug' => sanitize_key($tier_slug),
            ],
        ], 'am_price_' . $mode . '_' . md5($lookup));
        if (empty($created['ok']) || empty($created['data']['id'])) {
            return '';
        }
        $pid = sanitize_text_field((string) $created['data']['id']);
        update_option($cache_key, $pid, false);
        return $pid;
    }
}

if (!function_exists('hw_checkout_create_author_membership_subscription')) {
    /**
     * Create an incomplete Stripe Subscription for Payment Element confirmation.
     *
     * @return array<string,mixed>
     */
    function hw_checkout_create_author_membership_subscription(int $user_id, int $author_id, string $tier_slug, bool $terms_ack): array {
        if (!$terms_ack) {
            return ['ok' => false, 'error' => 'terms'];
        }
        if ($user_id <= 0 || $author_id <= 0 || $user_id === $author_id) {
            return ['ok' => false, 'error' => 'bad_item'];
        }
        $q = hw_checkout_author_membership_quote($author_id, $tier_slug);
        if (!$q) {
            return ['ok' => false, 'error' => 'bad_item'];
        }
        $price_id = hw_checkout_author_membership_price_id(
            $author_id,
            $q['tier_slug'],
            (int) $q['total_cents'],
            (string) $q['title']
        );
        if ($price_id === '' || !function_exists('hw_checkout_request_with_customer')) {
            return ['ok' => false, 'error' => 'stripe'];
        }
        $meta = [
            'kind' => 'author_membership',
            'user_id' => (string) $user_id,
            'author_id' => (string) $author_id,
            'tier_slug' => (string) $q['tier_slug'],
            'embers_per_month' => (string) $q['embers_per_month'],
            'price_cents' => (string) $q['price_cents'],
            'absorb_fee' => !empty($q['absorb_fee']) ? '1' : '0',
        ];
        $res = hw_checkout_request_with_customer($user_id, 'subscriptions', [
            'items' => [['price' => $price_id]],
            'payment_behavior' => 'default_incomplete',
            'payment_settings' => ['save_default_payment_method' => 'on_subscription'],
            'expand' => ['latest_invoice.payment_intent'],
            'metadata' => $meta,
        ], 'am_sub_' . $user_id . '_' . $author_id . '_' . $q['tier_slug']);
        if (empty($res['ok'])) {
            return ['ok' => false, 'error' => 'stripe'];
        }
        $sub = (array) $res['data'];
        $secret = (string) ($sub['latest_invoice']['payment_intent']['client_secret'] ?? '');
        if ($secret === '' || empty($sub['id'])) {
            return ['ok' => false, 'error' => 'stripe'];
        }
        return [
            'ok' => true,
            'client_secret' => $secret,
            'ref' => (string) $sub['id'],
            'quote' => $q,
        ];
    }
}

if (!function_exists('hw_checkout_credit_author_membership_renewal')) {
    /**
     * Idempotently credit 90% (respecting absorb_fee) of an author membership
     * renewal invoice into the author's withdrawable ember_payable ledger.
     *
     * @return array{ok:bool,credited:int,duplicate?:bool,error?:string}
     */
    function hw_checkout_credit_author_membership_renewal(
        int $author_id,
        int $member_user_id,
        string $tier_slug,
        int $price_cents,
        int $embers_per_month,
        bool $absorb_fee,
        string $invoice_id,
        string $subscription_id = ''
    ): array {
        if ($author_id <= 0 || $member_user_id <= 0 || $author_id === $member_user_id || $invoice_id === '') {
            return ['ok' => false, 'credited' => 0, 'error' => 'invalid_args'];
        }
        if (!function_exists('hw_ledger_write')) {
            return ['ok' => false, 'credited' => 0, 'error' => 'ledger_unavailable'];
        }
        $split = hw_creator_membership_split($embers_per_month, $price_cents, $absorb_fee);
        $creator_embers = (int) $split['creator'];
        if ($creator_embers <= 0) {
            return ['ok' => true, 'credited' => 0];
        }

        global $wpdb;
        $lock_name = 'hw_am_credit_' . md5($invoice_id);
        $got_lock = is_object($wpdb) && method_exists($wpdb, 'get_var')
            ? (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name))
            : 1;
        try {
            $idem_key = 'stripe:am_inv:' . sanitize_text_field($invoice_id);
            $write = hw_ledger_write([
                'account_id' => $author_id,
                'account_type' => 'embers',
                'currency' => 'EMB',
                'amount' => $creator_embers,
                'entry_type' => 'membership_credit',
                'key' => $idem_key,
                'meta' => [
                    'hard' => true,
                    'ref_type' => 'author_membership',
                    'ref_id' => $subscription_id !== '' ? $subscription_id : $invoice_id,
                    'member_user_id' => $member_user_id,
                    'tier_slug' => sanitize_key($tier_slug),
                    'gross_embers' => $embers_per_month,
                    'price_cents' => $price_cents,
                    'absorb_fee' => $absorb_fee,
                    'platform_embers' => (int) $split['platform'],
                    'fee_embers' => (int) $split['fee_embers'],
                    'invoice_id' => $invoice_id,
                    'billing_method' => 'stripe',
                ],
            ]);
            if (empty($write['ok'])) {
                return ['ok' => false, 'credited' => 0, 'error' => (string) ($write['error'] ?? 'ledger_failed')];
            }
            return [
                'ok' => true,
                'credited' => !empty($write['duplicate']) ? 0 : $creator_embers,
                'duplicate' => !empty($write['duplicate']),
            ];
        } finally {
            if ($got_lock === 1 && is_object($wpdb) && method_exists($wpdb, 'get_var')) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
            }
        }
    }
}

if (!function_exists('hw_checkout_fulfill_author_membership_subscription')) {
    /**
     * Fulfill an active/trialing Stripe author membership subscription and credit its paid invoice.
     *
     * @param array<string,mixed> $sub
     * @return array<string,mixed>
     */
    function hw_checkout_fulfill_author_membership_subscription(array $sub, int $expected_user_id = 0): array {
        $meta = is_array($sub['metadata'] ?? null) ? $sub['metadata'] : [];
        if (($meta['kind'] ?? '') !== 'author_membership') {
            return ['ok' => false, 'error' => 'bad_kind'];
        }
        $user_id = absint($meta['user_id'] ?? 0);
        $author_id = absint($meta['author_id'] ?? 0);
        $tier_slug = sanitize_key((string) ($meta['tier_slug'] ?? 'supporter'));
        $embers = max(100, absint($meta['embers_per_month'] ?? 500));
        $price_cents = max(100, absint($meta['price_cents'] ?? $embers));
        $absorb_fee = (string) ($meta['absorb_fee'] ?? '0') === '1';

        if ($user_id <= 0 || $author_id <= 0 || $user_id === $author_id) {
            return ['ok' => false, 'error' => 'bad_meta'];
        }
        if ($expected_user_id > 0 && $user_id !== $expected_user_id) {
            return ['ok' => false, 'error' => 'not_yours'];
        }
        $status = (string) ($sub['status'] ?? '');
        if (!in_array($status, ['active', 'trialing'], true)) {
            return ['ok' => false, 'error' => 'not_active', 'pending' => $status === 'incomplete'];
        }

        $sub_id = sanitize_text_field((string) ($sub['id'] ?? ''));
        $end = function_exists('hw_checkout_subscription_period_end')
            ? (int) hw_checkout_subscription_period_end($sub)
            : (int) ($sub['current_period_end'] ?? (time() + 30 * DAY_IN_SECONDS));
        $renews_at = $end > 0 ? gmdate('Y-m-d H:i:s', $end) : gmdate('Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS);
        $cancel_at_end = !empty($sub['cancel_at_period_end']);

        if (function_exists('hw_author_membership_upsert_stripe')) {
            hw_author_membership_upsert_stripe([
                'author_id' => $author_id,
                'member_user_id' => $user_id,
                'tier_slug' => $tier_slug,
                'embers_per_month' => $embers,
                'price_cents' => $price_cents,
                'absorb_fee' => $absorb_fee,
                'cancel_at_period_end' => $cancel_at_end,
                'stripe_subscription_id' => $sub_id,
                'status' => 'active',
                'renews_at' => $renews_at,
            ]);
        }

        $inv = is_array($sub['latest_invoice'] ?? null) ? $sub['latest_invoice'] : null;
        if ($inv !== null && ($inv['status'] ?? '') === 'paid' && !empty($inv['id'])) {
            hw_checkout_credit_author_membership_renewal(
                $author_id,
                $user_id,
                $tier_slug,
                $price_cents,
                $embers,
                $absorb_fee,
                (string) $inv['id'],
                $sub_id
            );
        }

        return ['ok' => true, 'subscription_id' => $sub_id, 'renews_at' => $renews_at];
    }
}

if (!function_exists('hw_checkout_create_tip_intent')) {
    /**
     * Create a Stripe Elements PaymentIntent for a card-direct 90/10 author tip.
     *
     * @return array<string,mixed>|WP_Error
     */
    function hw_checkout_create_tip_intent(int $user_id, int $story_id, int $amount_cents, string $note = '', bool $terms_ack = true) {
        if ($user_id <= 0 || $story_id <= 0 || get_post_type($story_id) !== 'story') {
            return new WP_Error('bad_story', __('Invalid story.', 'default'));
        }
        $author_id = (int) get_post_field('post_author', $story_id);
        if ($author_id <= 0 || $author_id === $user_id) {
            return new WP_Error('self_tip', __('You cannot tip your own story.', 'default'));
        }
        if ($amount_cents < 100 || $amount_cents > 50000) {
            return new WP_Error('bad_amount', __('Card tips must be between $1.00 and $500.00.', 'default'));
        }
        if (!function_exists('hw_checkout_request_with_customer')) {
            return new WP_Error('stripe_unavailable', __('Card checkout unavailable.', 'default'));
        }
        $unit = function_exists('hw_ember_cents') ? max(1, (int) hw_ember_cents()) : 1;
        $embers = max(1, (int) round($amount_cents / $unit));
        $fee_cents = function_exists('hw_monetization_buyer_fee_cents')
            ? (int) hw_monetization_buyer_fee_cents($amount_cents)
            : 0;
        $total_cents = $amount_cents + $fee_cents;
        $clean_note = function_exists('mb_substr') ? mb_substr(sanitize_textarea_field($note), 0, 280) : substr(sanitize_textarea_field($note), 0, 280);

        $res = hw_checkout_request_with_customer($user_id, 'payment_intents', [
            'amount' => $total_cents,
            'currency' => 'usd',
            'automatic_payment_methods' => ['enabled' => 'true'],
            'description' => sprintf('HearthWrite Tip — Story #%d', $story_id),
            'metadata' => [
                'kind' => 'author_tip',
                'user_id' => (string) $user_id,
                'author_id' => (string) $author_id,
                'story_id' => (string) $story_id,
                'amount_cents' => (string) $amount_cents,
                'ember_amount' => (string) $embers,
                'note' => $clean_note,
                'terms_ack' => $terms_ack ? '1' : '0',
            ],
        ], 'tip_pi_' . $user_id . '_' . $story_id . '_' . $amount_cents);

        if (empty($res['ok']) || empty($res['data']['client_secret']) || empty($res['data']['id'])) {
            return new WP_Error('stripe_failed', __('Could not start card tip checkout.', 'default'));
        }
        return [
            'ok' => true,
            'client_secret' => (string) $res['data']['client_secret'],
            'ref' => (string) $res['data']['id'],
            'amount_cents' => $amount_cents,
            'fee_cents' => $fee_cents,
            'total_cents' => $total_cents,
            'embers' => $embers,
        ];
    }
}

if (!function_exists('hw_checkout_fulfill_tip_intent')) {
    /**
     * Idempotently credit 90% of a succeeded card-direct tip PaymentIntent to author's ember_payable.
     *
     * @param array<string,mixed> $pi
     * @return array{ok:bool,credited?:int,duplicate?:bool,error?:string}
     */
    function hw_checkout_fulfill_tip_intent(array $pi): array {
        $meta = is_array($pi['metadata'] ?? null) ? $pi['metadata'] : [];
        if (($meta['kind'] ?? '') !== 'author_tip') {
            return ['ok' => false, 'error' => 'bad_kind'];
        }
        if (($pi['status'] ?? '') !== 'succeeded') {
            return ['ok' => false, 'error' => 'not_succeeded'];
        }
        $pi_id = sanitize_text_field((string) ($pi['id'] ?? ''));
        $user_id = absint($meta['user_id'] ?? 0);
        $author_id = absint($meta['author_id'] ?? 0);
        $story_id = absint($meta['story_id'] ?? 0);
        $embers = absint($meta['ember_amount'] ?? 0);
        if ($pi_id === '' || $user_id <= 0 || $author_id <= 0 || $user_id === $author_id || $embers <= 0) {
            return ['ok' => false, 'error' => 'bad_meta'];
        }
        if (!function_exists('hw_ledger_write')) {
            return ['ok' => false, 'error' => 'ledger_unavailable'];
        }
        $bps = function_exists('hw_monetization_fee_bps_tips') ? (int) hw_monetization_fee_bps_tips() : 1000;
        $split = function_exists('hw_monetization_split_amount')
            ? hw_monetization_split_amount($embers, $bps)
            : [
                'creator' => $embers - (int) round(($embers * $bps) / 10000),
                'platform' => (int) round(($embers * $bps) / 10000),
            ];
        $creator = (int) ($split['creator'] ?? 0);

        global $wpdb;
        $lock_name = 'hw_tip_credit_' . md5($pi_id);
        $got_lock = is_object($wpdb) && method_exists($wpdb, 'get_var')
            ? (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name))
            : 1;
        try {
            $write = hw_ledger_write([
                'account_id' => $author_id,
                'account_type' => 'embers',
                'currency' => 'EMB',
                'amount' => $creator,
                'entry_type' => 'tip_credit',
                'key' => 'stripe:tip_pi:' . $pi_id,
                'meta' => [
                    'hard' => true,
                    'ref_type' => 'story_tip',
                    'ref_id' => (string) $story_id,
                    'from_user_id' => $user_id,
                    'story_id' => $story_id,
                    'gross_embers' => $embers,
                    'platform_embers' => (int) ($split['platform'] ?? 0),
                    'note' => sanitize_textarea_field((string) ($meta['note'] ?? '')),
                    'payment_intent_id' => $pi_id,
                    'billing_method' => 'stripe',
                ],
            ]);
            if (empty($write['ok'])) {
                return ['ok' => false, 'error' => (string) ($write['error'] ?? 'ledger_failed')];
            }
            return [
                'ok' => true,
                'credited' => !empty($write['duplicate']) ? 0 : $creator,
                'duplicate' => !empty($write['duplicate']),
            ];
        } finally {
            if ($got_lock === 1 && is_object($wpdb) && method_exists($wpdb, 'get_var')) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
            }
        }
    }
}

if (!function_exists('hw_stripe_creator_webhook_event')) {
    /**
     * Handle Stripe webhook events for card-direct author memberships and tips:
     *   - payment_intent.succeeded (kind = author_tip)
     *   - invoice.paid (author_membership renewal -> 90% ember_payable credit)
     *   - customer.subscription.deleted (cancel author_membership)
     *   - invoice.payment_failed (mark author_membership past_due)
     *
     * @param mixed               $handled
     * @param array<string,mixed> $payload
     * @param string              $event_type
     * @return mixed
     */
    function hw_stripe_creator_webhook_event($handled, $payload, $event_type) {
        if ($handled === true || !is_array($payload)) {
            return $handled;
        }
        $obj = is_array($payload['data']['object'] ?? null) ? $payload['data']['object'] : [];
        if ($obj === []) {
            return $handled;
        }

        if ($event_type === 'payment_intent.succeeded') {
            $meta = is_array($obj['metadata'] ?? null) ? $obj['metadata'] : [];
            if (($meta['kind'] ?? '') === 'author_tip') {
                $r = hw_checkout_fulfill_tip_intent($obj);
                return !empty($r['ok']);
            }
            if (($meta['kind'] ?? '') === 'arc_download' && function_exists('hw_checkout_fulfill_arc_intent')) {
                $r = hw_checkout_fulfill_arc_intent($obj);
                return !empty($r['ok']);
            }
            return $handled;
        }

        if ($event_type === 'invoice.paid') {
            $sub_id = sanitize_text_field((string) ($obj['subscription'] ?? ''));
            $meta = is_array($obj['subscription_details']['metadata'] ?? null)
                ? $obj['subscription_details']['metadata']
                : (is_array($obj['lines']['data'][0]['metadata'] ?? null) ? $obj['lines']['data'][0]['metadata'] : []);
            $row = ($sub_id !== '' && function_exists('hw_author_membership_find_by_stripe_sub'))
                ? hw_author_membership_find_by_stripe_sub($sub_id)
                : null;
            if (($meta['kind'] ?? '') !== 'author_membership' && $row === null) {
                return $handled;
            }
            $author_id = absint($meta['author_id'] ?? ($row['author_id'] ?? 0));
            $member_id = absint($meta['user_id'] ?? ($row['member_user_id'] ?? 0));
            $tier_slug = sanitize_key((string) ($meta['tier_slug'] ?? ($row['tier_slug'] ?? 'supporter')));
            $embers = max(100, absint($meta['embers_per_month'] ?? ($row['embers_per_month'] ?? 500)));
            $price_cents = max(100, absint($meta['price_cents'] ?? ($row['price_cents'] ?? $embers)));
            $absorb_fee = isset($meta['absorb_fee'])
                ? ((string) $meta['absorb_fee'] !== '0' && !empty($meta['absorb_fee']))
                : !empty($row['absorb_fee']);
            $period_end = (int) ($obj['lines']['data'][0]['period']['end'] ?? (time() + 30 * DAY_IN_SECONDS));
            $renews_at = gmdate('Y-m-d H:i:s', $period_end > 0 ? $period_end : (time() + 30 * DAY_IN_SECONDS));

            if (function_exists('hw_author_membership_upsert_stripe') && $author_id > 0 && $member_id > 0) {
                hw_author_membership_upsert_stripe([
                    'author_id' => $author_id,
                    'member_user_id' => $member_id,
                    'tier_slug' => $tier_slug,
                    'embers_per_month' => $embers,
                    'price_cents' => $price_cents,
                    'absorb_fee' => $absorb_fee,
                    'cancel_at_period_end' => false,
                    'stripe_subscription_id' => $sub_id,
                    'status' => 'active',
                    'renews_at' => $renews_at,
                ]);
            }
            $inv_id = sanitize_text_field((string) ($obj['id'] ?? ''));
            $credit = hw_checkout_credit_author_membership_renewal(
                $author_id,
                $member_id,
                $tier_slug,
                $price_cents,
                $embers,
                $absorb_fee,
                $inv_id,
                $sub_id
            );
            return !empty($credit['ok']);
        }

        if ($event_type === 'customer.subscription.deleted') {
            $sub_id = sanitize_text_field((string) ($obj['id'] ?? ''));
            $meta = is_array($obj['metadata'] ?? null) ? $obj['metadata'] : [];
            $row = ($sub_id !== '' && function_exists('hw_author_membership_find_by_stripe_sub'))
                ? hw_author_membership_find_by_stripe_sub($sub_id)
                : null;
            if (($meta['kind'] ?? '') !== 'author_membership' && $row === null) {
                return $handled;
            }
            if ($sub_id !== '' && function_exists('hw_author_membership_update_stripe_status')) {
                hw_author_membership_update_stripe_status($sub_id, 'canceled', false);
            }
            return true;
        }

        if ($event_type === 'invoice.payment_failed') {
            $sub_id = sanitize_text_field((string) ($obj['subscription'] ?? ''));
            $meta = is_array($obj['subscription_details']['metadata'] ?? null)
                ? $obj['subscription_details']['metadata']
                : [];
            $row = ($sub_id !== '' && function_exists('hw_author_membership_find_by_stripe_sub'))
                ? hw_author_membership_find_by_stripe_sub($sub_id)
                : null;
            if (($meta['kind'] ?? '') !== 'author_membership' && $row === null) {
                return $handled;
            }
            if ($sub_id !== '' && function_exists('hw_author_membership_update_stripe_status')) {
                hw_author_membership_update_stripe_status($sub_id, 'past_due', null);
            }
            return true;
        }

        return $handled;
    }
}
add_filter('hw_payment_webhook_event_stripe', 'hw_stripe_creator_webhook_event', 8, 3);

if (!function_exists('hw_checkout_handle_card_tip_ajax')) {
    /**
     * Handle card-direct Stripe Elements tip checkout from wp_ajax_hw_send_tip.
     */
    function hw_checkout_handle_card_tip_ajax(int $story_id, int $tip_amount): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $amount_cents = isset($_POST['amount_cents']) ? absint(wp_unslash($_POST['amount_cents'])) : 0;
        if ($amount_cents <= 0 && $tip_amount > 0) {
            $unit = function_exists('hw_ember_cents') ? (int) hw_ember_cents() : 1;
            $amount_cents = $tip_amount * max(1, $unit);
        }
        if ($amount_cents < 100 || $amount_cents > 50000) {
            wp_send_json_error(['message' => __('Card tips must be between $1.00 and $500.00.', 'default')], 400);
        }
        $note = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash((string) $_POST['note'])) : '';
        $note = function_exists('mb_substr') ? mb_substr($note, 0, 280) : substr($note, 0, 280);
        $terms_ack = !empty($_POST['terms_ack']);
        $res = hw_checkout_create_tip_intent(get_current_user_id(), $story_id, $amount_cents, $note, $terms_ack);
        if (is_wp_error($res)) {
            wp_send_json_error(['message' => $res->get_error_message(), 'code' => $res->get_error_code()], 400);
        }
        wp_send_json_success($res);
    }
}
