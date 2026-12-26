<?php
/**
 * Split module from HearthWriteAffiliates.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/* -------------------------------------------------------------------------
 * Signup Attribution (user_register hook)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_attribute_signup')) {
    /** @return array{attributed:bool,reason:string,affiliate_user_id:int,link_id:int,code:string} */
    function hw_affiliate_attribute_signup(int $new_user_id, string $raw_cookie = '', int $now = 0): array {
        $new_user_id = absint($new_user_id);
        $none = static fn(string $reason): array => [
            'attributed' => false, 'reason' => $reason, 'affiliate_user_id' => 0, 'link_id' => 0, 'code' => '',
        ];
        if ($new_user_id <= 0) {
            return $none('invalid_user');
        }
        if (!hw_affiliates_tables_ready()) {
            return $none('tables_missing');
        }
        if ((int) get_user_meta($new_user_id, '_hw_referred_by', true) > 0) {
            return $none('already_attributed');
        }
        $cookie = $raw_cookie !== '' ? $raw_cookie : hw_affiliate_read_cookie_raw();
        if ($cookie === '') {
            return $none('no_cookie');
        }
        $now = $now > 0 ? $now : time();
        $parsed = hw_affiliate_parse_cookie($cookie, $now);
        if ($parsed === null) {
            return $none('invalid_cookie');
        }
        $link = hw_affiliate_get_link_by_code($parsed['code']);
        if ($link === null || $link['status'] !== 'active') {
            return $none('inactive_or_unknown');
        }
        if (hw_affiliate_is_self_referral($link['user_id'], $new_user_id)) {
            return $none('self_referral_blocked');
        }

        update_user_meta($new_user_id, '_hw_referred_by', $link['user_id']);
        update_user_meta($new_user_id, '_hw_referred_link_id', $link['id']);
        update_user_meta($new_user_id, '_hw_referred_code', $link['code']);
        update_user_meta($new_user_id, '_hw_referred_at', $now);

        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET signups_count = signups_count + 1, updated_at = %s WHERE id = %d AND status = 'active'",
            hw_affiliates_links_table(),
            gmdate('Y-m-d H:i:s', $now),
            $link['id']
        ));

        return [
            'attributed' => true,
            'reason' => 'attributed',
            'affiliate_user_id' => $link['user_id'],
            'link_id' => $link['id'],
            'code' => $link['code'],
        ];
    }
}

if (!function_exists('hw_affiliate_on_user_register')) {
    function hw_affiliate_on_user_register(int $user_id): void {
        hw_affiliate_attribute_signup($user_id);
    }
}
add_action('user_register', 'hw_affiliate_on_user_register', 10, 1);

/* -------------------------------------------------------------------------
 * Commission Engine, Auto-Tier Graduation, Maturation & Refund Voiding
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_commission_rate_bps')) {
    function hw_affiliate_commission_rate_bps(string $event_type, string $tier = 'standard'): int {
        $is_partner = ($tier === 'partner');
        if ($event_type === 'reader_premium') {
            return $is_partner ? 2500 : 2000;
        }
        if ($event_type === 'author_premium') {
            return $is_partner ? 3000 : 2500;
        }
        return $event_type === 'ember_pack' ? 1000 : 0;
    }
}

if (!function_exists('hw_affiliate_calculate_commission_cents')) {
    function hw_affiliate_calculate_commission_cents(int $gross_cents, int $rate_bps): int {
        if ($gross_cents <= 0 || $rate_bps <= 0) {
            return 0;
        }
        return max(0, min($gross_cents, (int) round(($gross_cents * $rate_bps) / 10000)));
    }
}

if (!function_exists('hw_affiliate_normalize_event_id')) {
    function hw_affiliate_normalize_event_id(string $raw): string {
        $clean = trim(sanitize_text_field($raw));
        if ($clean === '' || strlen($clean) <= 128) {
            return $clean;
        }
        return substr($clean, 0, 95) . '_' . substr(hash('sha256', $clean), 0, 32);
    }
}

if (!function_exists('hw_affiliate_sync_link_conversions_and_tier')) {
    /** @return array{conversions_count:int,tier:string,promoted:bool} */
    function hw_affiliate_sync_link_conversions_and_tier(int $link_id, int $now = 0): array {
        $link_id = absint($link_id);
        $link = $link_id > 0 ? hw_affiliate_get_link_by_id($link_id) : null;
        if ($link === null) {
            return ['conversions_count' => 0, 'tier' => 'standard', 'promoted' => false];
        }
        global $wpdb;
        $now = $now > 0 ? $now : time();
        $distinct = max(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT referred_user_id) FROM %i WHERE link_id = %d AND status != 'voided'",
            hw_affiliates_commissions_table(),
            $link_id
        )));
        $tier = $link['tier'];
        $promoted = false;
        if (
            $link['status'] === 'active'
            && $tier === 'standard'
            && (string) get_user_meta($link['user_id'], '_hw_aff_tier_pinned', true) !== 'standard'
            && $distinct >= hw_affiliate_partner_threshold()
        ) {
            $tier = 'partner';
            $promoted = true;
        }
        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET conversions_count = %d, tier = %s, updated_at = %s WHERE id = %d',
            hw_affiliates_links_table(),
            $distinct,
            $tier,
            gmdate('Y-m-d H:i:s', $now),
            $link_id
        ));
        return ['conversions_count' => $distinct, 'tier' => $tier, 'promoted' => $promoted];
    }
}

if (!function_exists('hw_affiliate_tx_lookup_key')) {
    function hw_affiliate_tx_lookup_key(string $ref): string {
        return 'hw_aff_tx_' . substr(hash('sha256', trim($ref)), 0, 24);
    }
}

if (!function_exists('hw_affiliate_record_commission')) {
    /**
     * @param array{referred_user_id:int,event_type:string,provider_event_id:string,gross_cents:int,secondary_refs?:list<string>,now?:int} $args
     * @return array{ok:bool,duplicate:bool,commission_id:int,commission_cents:int,rate_bps:int,reason:string}
     */
    function hw_affiliate_record_commission(array $args): array {
        $fail = static fn(string $reason): array => [
            'ok' => false, 'duplicate' => false, 'commission_id' => 0, 'commission_cents' => 0, 'rate_bps' => 0, 'reason' => $reason,
        ];
        if (!hw_affiliates_tables_ready()) {
            return $fail('tables_missing');
        }
        $referred_user_id = absint($args['referred_user_id'] ?? 0);
        $event_type = sanitize_key((string) ($args['event_type'] ?? ''));
        $provider_event_id = hw_affiliate_normalize_event_id((string) ($args['provider_event_id'] ?? ''));
        $gross_cents = absint($args['gross_cents'] ?? 0);
        $now = !empty($args['now']) ? (int) $args['now'] : time();

        if ($referred_user_id <= 0 || $gross_cents <= 0 || $provider_event_id === '') {
            return $fail('invalid_input');
        }
        if (!in_array($event_type, ['reader_premium', 'author_premium', 'ember_pack'], true)) {
            return $fail('unsupported_event_type');
        }

        $affiliate_user_id = absint(get_user_meta($referred_user_id, '_hw_referred_by', true));
        $referred_at = (int) get_user_meta($referred_user_id, '_hw_referred_at', true);
        if ($affiliate_user_id <= 0 || $referred_at <= 0) {
            return $fail('not_referred');
        }
        if (hw_affiliate_is_self_referral($affiliate_user_id, $referred_user_id)) {
            return $fail('self_referral_blocked');
        }

        $link_id = absint(get_user_meta($referred_user_id, '_hw_referred_link_id', true));
        $link = $link_id > 0 ? hw_affiliate_get_link_by_id($link_id) : null;
        if ($link === null || $link['user_id'] !== $affiliate_user_id) {
            $link = hw_affiliate_get_link_by_user($affiliate_user_id);
        }
        if ($link === null || $link['status'] !== 'active') {
            return $fail('affiliate_inactive');
        }

        if ($event_type === 'reader_premium' || $event_type === 'author_premium') {
            if ($now < ($referred_at - 60) || ($now - $referred_at) > (HW_AFF_SUB_WINDOW_DAYS * DAY_IN_SECONDS)) {
                return $fail('window_expired');
            }
        }

        $rate_bps = hw_affiliate_commission_rate_bps($event_type, $link['tier']);
        $commission_cents = hw_affiliate_calculate_commission_cents($gross_cents, $rate_bps);
        if ($rate_bps <= 0 || $commission_cents <= 0) {
            return $fail('zero_commission');
        }

        global $wpdb;
        $table = hw_affiliates_commissions_table();
        $secondary_refs = isset($args['secondary_refs']) && is_array($args['secondary_refs']) ? $args['secondary_refs'] : [];
        $cache_secondary_refs = static function (int $cid) use ($secondary_refs): void {
            if ($cid <= 0) {
                return;
            }
            foreach ($secondary_refs as $sref) {
                $clean = trim(sanitize_text_field((string) $sref));
                if ($clean !== '') {
                    set_transient(hw_affiliate_tx_lookup_key($clean), $cid, 45 * DAY_IN_SECONDS);
                }
            }
        };
        $ember_lock = '';
        if ($event_type === 'ember_pack') {
            $ember_lock = 'hw_aff_emb_' . $referred_user_id;
            if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $ember_lock)) !== 1) {
                return $fail('lock_timeout');
            }
        }

        try {
            if ($event_type === 'ember_pack') {
                $existing_event = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE provider_event_id = %s LIMIT 1', $table, $provider_event_id));
                if ($existing_event > 0) {
                    $cache_secondary_refs($existing_event);
                    return ['ok' => true, 'duplicate' => true, 'commission_id' => $existing_event, 'commission_cents' => 0, 'rate_bps' => $rate_bps, 'reason' => 'duplicate'];
                }
                $prior_ember = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM %i WHERE referred_user_id = %d AND event_type = 'ember_pack' AND status != 'voided' LIMIT 1",
                    $table,
                    $referred_user_id
                ));
                if ($prior_ember > 0) {
                    return $fail('ember_bonus_already_awarded');
                }
            }

            $suppressed = $wpdb->suppress_errors(true);
            $inserted = $wpdb->insert(
                $table,
                [
                    'affiliate_user_id' => $affiliate_user_id,
                    'referred_user_id' => $referred_user_id,
                    'link_id' => $link['id'],
                    'event_type' => $event_type,
                    'provider_event_id' => $provider_event_id,
                    'gross_cents' => $gross_cents,
                    'rate_bps' => $rate_bps,
                    'commission_cents' => $commission_cents,
                    'status' => 'pending',
                    'available_at' => gmdate('Y-m-d H:i:s', $now + (HW_AFF_HOLD_DAYS * DAY_IN_SECONDS)),
                    'paid_at' => null,
                    'payout_ref' => '',
                    'created_at' => gmdate('Y-m-d H:i:s', $now),
                ],
                ['%d', '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s']
            );
            $wpdb->suppress_errors($suppressed);

            if (!$inserted) {
                $existing = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE provider_event_id = %s LIMIT 1', $table, $provider_event_id));
                if ($existing > 0) {
                    $cache_secondary_refs($existing);
                    return ['ok' => true, 'duplicate' => true, 'commission_id' => $existing, 'commission_cents' => 0, 'rate_bps' => $rate_bps, 'reason' => 'duplicate'];
                }
                return $fail('insert_failed');
            }

            $commission_id = (int) $wpdb->insert_id;
            $cache_secondary_refs($commission_id);

            hw_affiliate_sync_link_conversions_and_tier($link['id'], $now);

            return [
                'ok' => true,
                'duplicate' => false,
                'commission_id' => $commission_id,
                'commission_cents' => $commission_cents,
                'rate_bps' => $rate_bps,
                'reason' => 'recorded',
            ];
        } finally {
            if ($ember_lock !== '') {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $ember_lock));
            }
        }
    }
}

if (!function_exists('hw_affiliate_promote_mature_commissions')) {
    function hw_affiliate_promote_mature_commissions(int $affiliate_user_id = 0, ?string $now_utc = null): int {
        if (!hw_affiliates_tables_ready()) {
            return 0;
        }
        global $wpdb;
        $table = hw_affiliates_commissions_table();
        $affiliate_user_id = absint($affiliate_user_id);

        if ($now_utc !== null && $now_utc !== '') {
            $res = $affiliate_user_id > 0
                ? $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'payable' WHERE affiliate_user_id = %d AND status = 'pending' AND available_at <= %s", $table, $affiliate_user_id, $now_utc))
                : $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'payable' WHERE status = 'pending' AND available_at <= %s", $table, $now_utc));
            return $res === false ? 0 : (int) $res;
        }

        $res = $affiliate_user_id > 0
            ? $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'payable' WHERE affiliate_user_id = %d AND status = 'pending' AND available_at <= UTC_TIMESTAMP()", $table, $affiliate_user_id))
            : $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'payable' WHERE status = 'pending' AND available_at <= UTC_TIMESTAMP()", $table));
        return $res === false ? 0 : (int) $res;
    }
}

if (!function_exists('hw_affiliate_void_commissions_for_refs')) {
    /**
     * Void matching pending commissions for refunded/disputed provider references.
     *
     * @param list<string> $refs
     */
    function hw_affiliate_void_commissions_for_refs(array $refs): int {
        if (!hw_affiliates_tables_ready() || $refs === []) {
            return 0;
        }
        $candidates = [];
        $ids = [];
        foreach ($refs as $ref) {
            $clean = trim(sanitize_text_field((string) $ref));
            if ($clean === '') {
                continue;
            }
            $candidates[] = hw_affiliate_normalize_event_id($clean);
            if (strpos($clean, 'pi_') === 0) {
                $candidates[] = hw_affiliate_normalize_event_id('stripe:pi:' . $clean);
            } elseif (strpos($clean, 'in_') === 0) {
                $candidates[] = hw_affiliate_normalize_event_id('stripe:inv:' . $clean);
            } elseif (strpos($clean, 'ch_') === 0) {
                $candidates[] = hw_affiliate_normalize_event_id('stripe:ch:' . $clean);
            } elseif (strpos($clean, 'evt_') === 0) {
                $candidates[] = hw_affiliate_normalize_event_id('stripe:' . $clean);
                $candidates[] = hw_affiliate_normalize_event_id('stripe:evt:' . $clean);
            }
            $mapped_id = (int) get_transient(hw_affiliate_tx_lookup_key($clean));
            if ($mapped_id > 0) {
                $ids[] = $mapped_id;
            }
        }
        $candidates = array_values(array_unique(array_filter($candidates)));
        $ids = array_values(array_unique($ids));
        if ($candidates === [] && $ids === []) {
            return 0;
        }

        global $wpdb;
        $table = hw_affiliates_commissions_table();
        $matched_rows = [];

        if ($candidates !== []) {
            $placeholders = implode(',', array_fill(0, count($candidates), '%s'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- dynamic IN (...) placeholders bound via array_merge
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, link_id FROM %i WHERE (status = 'pending' OR (status = 'payable' AND payout_ref = '')) AND provider_event_id IN ({$placeholders})",
                    array_merge([$table], $candidates)
                ),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            foreach ((array) $rows as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $matched_rows[(int) $row['id']] = (int) ($row['link_id'] ?? 0);
                }
            }
        }

        if ($ids !== []) {
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- dynamic IN (...) placeholders bound via array_merge
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, link_id FROM %i WHERE (status = 'pending' OR (status = 'payable' AND payout_ref = '')) AND id IN ({$placeholders})",
                    array_merge([$table], $ids)
                ),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            foreach ((array) $rows as $row) {
                if (is_array($row) && !empty($row['id'])) {
                    $matched_rows[(int) $row['id']] = (int) ($row['link_id'] ?? 0);
                }
            }
        }

        if ($matched_rows === []) {
            return 0;
        }

        $void_ids = array_keys($matched_rows);
        $placeholders = implode(',', array_fill(0, count($void_ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- dynamic IN (...) placeholders bound via array_merge
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = 'voided' WHERE (status = 'pending' OR (status = 'payable' AND payout_ref = '')) AND id IN ({$placeholders})",
                array_merge([$table], $void_ids)
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

        foreach (array_unique(array_values($matched_rows)) as $link_id) {
            hw_affiliate_sync_link_conversions_and_tier((int) $link_id);
        }

        return $updated === false ? 0 : (int) $updated;
    }
}

/* -------------------------------------------------------------------------
 * Stripe Fulfillment & Refund/Dispute Hook Listeners
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_on_ember_pack_fulfilled')) {
    /** @param array<string,mixed> $ctx */
    function hw_affiliate_on_ember_pack_fulfilled(array $ctx): void {
        $user_id = absint($ctx['user_id'] ?? 0);
        $gross_cents = absint($ctx['gross_cents'] ?? 0);
        $provider_event_id = sanitize_text_field((string) ($ctx['provider_event_id'] ?? ''));
        if ($user_id <= 0 || $gross_cents <= 0 || $provider_event_id === '') {
            return;
        }
        $secondary = [];
        foreach (['payment_intent_id', 'charge_id', 'session_id', 'event_id'] as $key) {
            if (!empty($ctx[$key])) {
                $secondary[] = (string) $ctx[$key];
            }
        }
        hw_affiliate_record_commission([
            'referred_user_id' => $user_id,
            'event_type' => 'ember_pack',
            'provider_event_id' => $provider_event_id,
            'gross_cents' => $gross_cents,
            'secondary_refs' => $secondary,
        ]);
    }
}
add_action('hw_stripe_ember_pack_fulfilled', 'hw_affiliate_on_ember_pack_fulfilled', 10, 1);

if (!function_exists('hw_affiliate_on_subscription_paid')) {
    /** @param array<string,mixed> $ctx */
    function hw_affiliate_on_subscription_paid(array $ctx): void {
        $user_id = absint($ctx['user_id'] ?? 0);
        $plan_slug = sanitize_key((string) ($ctx['plan_slug'] ?? ''));
        if ($plan_slug === 'premium') {
            $plan_slug = 'reader_premium';
        }
        $gross_cents = absint($ctx['gross_cents'] ?? 0);
        $provider_event_id = sanitize_text_field((string) ($ctx['provider_event_id'] ?? ''));
        if ($user_id <= 0 || $gross_cents <= 0 || $provider_event_id === '' || !in_array($plan_slug, ['reader_premium', 'author_premium'], true)) {
            return;
        }
        $secondary = [];
        foreach (['invoice_id', 'payment_intent_id', 'charge_id', 'event_id'] as $key) {
            if (!empty($ctx[$key])) {
                $secondary[] = (string) $ctx[$key];
            }
        }
        hw_affiliate_record_commission([
            'referred_user_id' => $user_id,
            'event_type' => $plan_slug,
            'provider_event_id' => $provider_event_id,
            'gross_cents' => $gross_cents,
            'secondary_refs' => $secondary,
        ]);
    }
}
add_action('hw_stripe_subscription_paid', 'hw_affiliate_on_subscription_paid', 10, 1);

if (!function_exists('hw_affiliate_on_stripe_risk_event')) {
    /** @param array<string,mixed> $object */
    function hw_affiliate_on_stripe_risk_event(string $type, array $object, string $event_id = ''): void {
        if (!in_array($type, ['charge.refunded', 'charge.dispute.created'], true)) {
            return;
        }
        $refs = [];
        foreach (['id', 'charge', 'payment_intent', 'invoice'] as $field) {
            if (!empty($object[$field]) && is_string($object[$field])) {
                $refs[] = $object[$field];
            }
        }
        $meta = isset($object['metadata']) && is_array($object['metadata']) ? $object['metadata'] : [];
        foreach (['provider_event_id', 'invoice_id', 'payment_intent_id', 'event_id'] as $mfield) {
            if (!empty($meta[$mfield]) && is_string($meta[$mfield])) {
                $refs[] = $meta[$mfield];
            }
        }
        if ($refs !== []) {
            hw_affiliate_void_commissions_for_refs($refs);
        }
    }
}
add_action('hw_stripe_risk_event', 'hw_affiliate_on_stripe_risk_event', 10, 3);

/* -------------------------------------------------------------------------
 * Dashboard State, Self-Serve Link Creation, Profile Update & Payouts
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_affiliate_commission_totals_for_user')) {
    /** @return array{pending_cents:int,payable_cents:int,paid_cents:int} */
    function hw_affiliate_commission_totals_for_user(int $affiliate_user_id): array {
        $out = ['pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];
        if ($affiliate_user_id <= 0 || !hw_affiliates_tables_ready()) {
            return $out;
        }
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT status, COALESCE(SUM(commission_cents), 0) AS total_cents
             FROM %i WHERE affiliate_user_id = %d AND status IN ('pending', 'payable', 'paid') GROUP BY status",
            hw_affiliates_commissions_table(),
            $affiliate_user_id
        ), ARRAY_A);
        foreach ((array) $rows as $row) {
            $st = (string) ($row['status'] ?? '');
            $val = max(0, (int) ($row['total_cents'] ?? 0));
            if (isset($out[$st . '_cents'])) {
                $out[$st . '_cents'] = $val;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_affiliate_connect_summary')) {
    /** @return array{configured:bool,account_id:string,onboarded:bool,charges_enabled:bool,payouts_enabled:bool,details_submitted:bool,message:string} */
    function hw_affiliate_connect_summary(int $user_id): array {
        $configured = function_exists('hw_stripe_connect_configured') && hw_stripe_connect_configured();
        if (function_exists('hw_stripe_connect_status_summary')) {
            $summary = hw_stripe_connect_status_summary($user_id);
            return [
                'configured' => $configured,
                'account_id' => (string) ($summary['account_id'] ?? ''),
                'onboarded' => !empty($summary['onboarded']),
                'charges_enabled' => !empty($summary['charges_enabled']),
                'payouts_enabled' => !empty($summary['payouts_enabled']),
                'details_submitted' => !empty($summary['details_submitted']),
                'message' => (string) ($summary['message'] ?? ''),
            ];
        }
        return [
            'configured' => false, 'account_id' => '', 'onboarded' => false,
            'charges_enabled' => false, 'payouts_enabled' => false, 'details_submitted' => false,
            'message' => __('Stripe Connect payouts are not configured in this environment yet.', 'default'),
        ];
    }
}

if (!function_exists('hw_affiliate_get_dashboard_state')) {
    /** @return array<string,mixed> */
    function hw_affiliate_get_dashboard_state(int $user_id = 0): array {
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        $threshold = hw_affiliate_partner_threshold();
        $min_payout = hw_affiliate_payout_min_cents();
        $link = $user_id > 0 ? hw_affiliate_get_link_by_user($user_id) : null;
        if ($link !== null) {
            hw_affiliate_promote_mature_commissions($user_id);
        }
        $totals = $link !== null
            ? hw_affiliate_commission_totals_for_user($user_id)
            : ['pending_cents' => 0, 'payable_cents' => 0, 'paid_cents' => 0];
        $tier = $link !== null ? $link['tier'] : 'standard';
        $status = $link !== null ? $link['status'] : 'none';
        $connect = $user_id > 0 ? hw_affiliate_connect_summary($user_id) : [
            'configured' => false, 'account_id' => '', 'onboarded' => false,
            'charges_enabled' => false, 'payouts_enabled' => false, 'details_submitted' => false, 'message' => '',
        ];

        return [
            'has_link' => $link !== null,
            'link' => $link !== null ? [
                'id' => $link['id'], 'user_id' => $link['user_id'], 'code' => $link['code'],
                'status' => $link['status'], 'tier' => $link['tier'],
                'platform' => $link['platform'], 'channel_url' => $link['channel_url'],
                'created_at' => $link['created_at'], 'updated_at' => $link['updated_at'],
            ] : null,
            'code' => $link !== null ? $link['code'] : '',
            'referral_url' => $link !== null ? hw_affiliate_build_url($link['code'], '/') : '',
            'targets' => [
                'home' => home_url('/'),
                'founding' => home_url('/founding-authors/'),
                'explore' => home_url('/explore/'),
                'premium' => home_url('/premium/'),
            ],
            'status' => $status,
            'tier' => $tier,
            'rates' => [
                'reader_pct' => $tier === 'partner' ? 25 : 20,
                'author_pct' => $tier === 'partner' ? 30 : 25,
                'ember_bonus_pct' => 10,
            ],
            'stats' => [
                'clicks' => $link !== null ? $link['clicks_count'] : 0,
                'signups' => $link !== null ? $link['signups_count'] : 0,
                'conversions' => $link !== null ? $link['conversions_count'] : 0,
                'pending_cents' => $totals['pending_cents'],
                'payable_cents' => $totals['payable_cents'],
                'paid_cents' => $totals['paid_cents'],
                'tier' => $tier,
                'status' => $status,
                'partner_threshold' => $threshold,
                'payout_min_cents' => $min_payout,
            ],
            'platform' => $link !== null ? $link['platform'] : '',
            'channel_url' => $link !== null ? $link['channel_url'] : '',
            'suggested_code' => ($link === null && $user_id > 0) ? hw_affiliate_suggest_code($user_id) : '',
            'allowed_platforms' => hw_affiliate_allowed_platforms(),
            'stripe_connect' => $connect,
            'can_request_payout' => $link !== null
                && $status === 'active'
                && $totals['payable_cents'] >= $min_payout
                && !empty($connect['configured'])
                && !empty($connect['payouts_enabled']),
        ];
    }
}

if (!function_exists('hw_affiliate_create_link_for_user')) {
    /** @return array{ok:bool,created?:bool,status_code:int,code?:string,message:string,state?:array<string,mixed>} */
    function hw_affiliate_create_link_for_user(int $user_id, string $custom_code = '', string $platform = '', string $channel_url = ''): array {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !get_userdata($user_id)) {
            return ['ok' => false, 'status_code' => 401, 'code' => 'login_required', 'message' => __('Please sign in to create an affiliate link.', 'default')];
        }
        if (!hw_affiliates_tables_ready(true)) {
            return ['ok' => false, 'status_code' => 503, 'code' => 'tables_unavailable', 'message' => __('Affiliate system is initializing. Please try again shortly.', 'default')];
        }
        $existing = hw_affiliate_get_link_by_user($user_id);
        if ($existing !== null) {
            if ($existing['status'] !== 'active') {
                return [
                    'ok' => false, 'status_code' => 403, 'code' => 'suspended',
                    'message' => __('Your affiliate link is currently suspended. Contact support for details.', 'default'),
                    'state' => hw_affiliate_get_dashboard_state($user_id),
                ];
            }
            return [
                'ok' => true, 'created' => false, 'status_code' => 200,
                'message' => __('Your affiliate link is already active.', 'default'),
                'state' => hw_affiliate_get_dashboard_state($user_id),
            ];
        }

        $plat_res = hw_affiliate_validate_platform($platform);
        if (empty($plat_res['ok'])) {
            return ['ok' => false, 'status_code' => 400, 'code' => 'invalid_platform', 'message' => __('Please choose a valid platform option.', 'default')];
        }
        $url_res = hw_affiliate_validate_channel_url($channel_url);
        if (empty($url_res['ok'])) {
            return ['ok' => false, 'status_code' => 400, 'code' => 'invalid_url', 'message' => __('Please enter a valid http(s) channel or site URL.', 'default')];
        }

        $custom_trimmed = trim($custom_code);
        if ($custom_trimmed !== '') {
            $code_res = hw_affiliate_validate_code($custom_trimmed);
            if (empty($code_res['ok'])) {
                $err = $code_res['error'];
                $msg = $err === 'reserved_code'
                    ? __('That handle is reserved. Please pick another handle.', 'default')
                    : __('Handle must be 3–24 characters using letters, numbers, hyphens, or underscores.', 'default');
                return ['ok' => false, 'status_code' => 400, 'code' => $err, 'message' => $msg];
            }
            $code = $code_res['code'];
            if (hw_affiliate_get_link_by_code($code) !== null) {
                return ['ok' => false, 'status_code' => 409, 'code' => 'code_taken', 'message' => __('That referral handle is already taken. Try another.', 'default')];
            }
        } else {
            $code = hw_affiliate_generate_unique_code($user_id);
        }

        global $wpdb;
        $now_mysql = gmdate('Y-m-d H:i:s');
        $suppressed = $wpdb->suppress_errors(true);
        $inserted = $wpdb->insert(
            hw_affiliates_links_table(),
            [
                'user_id' => $user_id, 'code' => $code, 'status' => 'active', 'tier' => 'standard',
                'platform' => $plat_res['platform'], 'channel_url' => $url_res['url'],
                'clicks_count' => 0, 'signups_count' => 0, 'conversions_count' => 0,
                'created_at' => $now_mysql, 'updated_at' => $now_mysql,
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s']
        );
        $wpdb->suppress_errors($suppressed);

        if (!$inserted) {
            if (hw_affiliate_get_link_by_user($user_id) !== null) {
                return ['ok' => true, 'created' => false, 'status_code' => 200, 'message' => __('Your affiliate link is live.', 'default'), 'state' => hw_affiliate_get_dashboard_state($user_id)];
            }
            if (hw_affiliate_get_link_by_code($code) !== null) {
                return ['ok' => false, 'status_code' => 409, 'code' => 'code_taken', 'message' => __('That referral handle is already taken. Try another.', 'default')];
            }
            return ['ok' => false, 'status_code' => 500, 'code' => 'create_failed', 'message' => __('Could not create your affiliate link right now. Please try again.', 'default')];
        }

        return [
            'ok' => true, 'created' => true, 'status_code' => 200,
            'message' => __('Your affiliate link is live.', 'default'),
            'state' => hw_affiliate_get_dashboard_state($user_id),
        ];
    }
}
