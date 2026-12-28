<?php
/**
 * Wisps — soft (earned) currency.
 *
 * Ledger: account_type `wisps`, currency `WSP`.
 * Legacy soft Embers / HearthCoin rows are migrated into Wisps (see hw_wisps_migrate_soft_balances).
 *
 * @see docs/monetization-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_WISPS_CURRENCY')) {
    define('HW_WISPS_CURRENCY', 'WSP');
}

if (!defined('HW_WISPS_ACCOUNT')) {
    define('HW_WISPS_ACCOUNT', 'wisps');
}

if (!function_exists('hw_wisps_enabled')) {
    function hw_wisps_enabled() {
        return (bool) apply_filters('hw_wisps_enabled', true);
    }
}

if (!function_exists('hw_wisps_label')) {
    function hw_wisps_label($plural = true) {
        return $plural ? __('Wisps', 'default') : __('Wisp', 'default');
    }
}

if (!function_exists('hw_wisps_ledger_table')) {
    function hw_wisps_ledger_table() {
        return function_exists('hw_monetization_table')
            ? hw_monetization_table('hw_ledger_entries')
            : $GLOBALS['wpdb']->prefix . 'hw_ledger_entries';
    }
}

if (!function_exists('hw_wisps_soft_account_types')) {
    /** @return list<string> */
    function hw_wisps_soft_account_types() {
        // After migration, only wisps remains; dual-read keeps legacy until migrate runs.
        return ['wisps', 'hearthcoin', 'embers'];
    }
}

if (!function_exists('hw_wisps_soft_currencies')) {
    /** @return list<string> */
    function hw_wisps_soft_currencies() {
        return ['WSP', 'HCN', 'EMB'];
    }
}

if (!function_exists('hw_wisps_migrate_soft_balances')) {
    /**
     * Idempotent: re-label pre-cutover soft Embers/HCN rows as Wisps.
     * Skips rows already marked hard (meta.hard / purchase entry types).
     */
    function hw_wisps_migrate_soft_balances() {
        $done = function_exists('hw_boot_flag_get')
            ? hw_boot_flag_get('wisps_soft_migrated_v1', 'hw_wisps_soft_migrated_v1', '')
            : get_option('hw_wisps_soft_migrated_v1');
        if ($done === '1') {
            return true;
        }
        global $wpdb;
        $tbl = hw_wisps_ledger_table();
        $tbl_ok = function_exists('hw_table_exists')
            ? hw_table_exists($tbl)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$tbl_ok) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i
                SET account_type = 'wisps', currency = 'WSP'
                WHERE account_type IN ('embers', 'hearthcoin')
                AND currency IN ('EMB', 'HCN')
                AND entry_type NOT IN ('purchase', 'webhook_credit', 'stripe_credit', 'premium_stipend')
                AND (meta_json IS NULL OR (meta_json NOT LIKE %s AND meta_json NOT LIKE %s))",
                $tbl,
                '%"hard":true%',
                '%"hard": true%'
            )
        );
        update_option('hw_wisps_soft_migrated_v1', '1', true);
        if (function_exists('hw_boot_flag_set')) {
            hw_boot_flag_set('wisps_soft_migrated_v1', '1');
        }
        return true;
    }
}

add_action('init', static function () {
    if (function_exists('hw_wisps_migrate_soft_balances')) {
        hw_wisps_migrate_soft_balances();
    }
}, 25);

if (!function_exists('hw_wisps_daily_earn_cap')) {
    function hw_wisps_daily_earn_cap($user_id = 0) {
        $fallback = function_exists('hw_embers_daily_earn_cap') ? 25 : 25;
        return max(0, (int) apply_filters('hw_wisps_daily_earn_cap', $fallback, absint($user_id)));
    }
}

if (!function_exists('hw_wisps_daily_visit_amount')) {
    function hw_wisps_daily_visit_amount($user_id = 0) {
        return max(0, (int) apply_filters('hw_wisps_daily_visit_amount', 5, absint($user_id)));
    }
}

if (!function_exists('hw_wisps_daily_earned')) {
    function hw_wisps_daily_earned($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        $tbl = hw_wisps_ledger_table();
        $tbl_ok = function_exists('hw_table_exists')
            ? hw_table_exists($tbl)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$tbl_ok) {
            return 0;
        }
        $day = current_time('Y-m-d');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return max(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount_cents), 0) FROM %i
            WHERE account_id=%d AND account_type=%s AND currency=%s
            AND entry_type IN ('grant','escrow_refund','escrow_release')
            AND amount_cents > 0 AND DATE(created_at)=%s",
            $tbl,
            $user_id,
            HW_WISPS_ACCOUNT,
            HW_WISPS_CURRENCY,
            $day
        )));
    }
}

if (!function_exists('hw_wisps_daily_earn_remaining')) {
    function hw_wisps_daily_earn_remaining($user_id) {
        return max(0, hw_wisps_daily_earn_cap($user_id) - hw_wisps_daily_earned($user_id));
    }
}

if (!function_exists('hw_wisps_ledger_write')) {
    /**
     * @param array<string,mixed> $meta
     * @return array{ok:bool,duplicate:bool,entry_id:int,error:string}
     */
    function hw_wisps_ledger_write($user_id, $entry_type, $amount, $ref = '', $meta = []) {
        if (!hw_wisps_enabled() || !function_exists('hw_ledger_write')) {
            return ['ok' => false, 'duplicate' => false, 'entry_id' => 0, 'error' => 'wisps_disabled'];
        }
        $meta = (array) $meta;
        $meta['kind'] = 'soft';
        return hw_ledger_write([
            'account_type' => HW_WISPS_ACCOUNT,
            'account_id' => $user_id,
            'entry_type' => $entry_type,
            'amount' => $amount,
            'currency' => HW_WISPS_CURRENCY,
            'key' => $ref,
            'meta' => $meta,
        ]);
    }
}

if (!function_exists('hw_wisps_balance')) {
    function hw_wisps_balance($user_id = 0) {
        global $wpdb;
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        if ($user_id <= 0 || !hw_wisps_enabled() || !function_exists('hw_ledger_balance_sql')) {
            return 0;
        }
        $tbl = hw_wisps_ledger_table();
        $tbl_ok = function_exists('hw_table_exists')
            ? hw_table_exists($tbl)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$tbl_ok) {
            return 0;
        }
        $types = hw_wisps_soft_account_types();
        $currencies = hw_wisps_soft_currencies();
        $type_ph = implode(',', array_fill(0, count($types), '%s'));
        $cur_ph = implode(',', array_fill(0, count($currencies), '%s'));
        $case = hw_ledger_balance_sql();
        // Exclude hard Embers rows still on account_type=embers with hard meta / purchase types.
        $sql = "SELECT COALESCE(SUM({$case}), 0) FROM %i
            WHERE account_id=%d
            AND account_type IN ({$type_ph})
            AND currency IN ({$cur_ph})
            AND NOT (
                account_type = 'embers'
                AND (
                    entry_type IN ('purchase','webhook_credit','stripe_credit','premium_stipend')
                    OR meta_json LIKE '%\"hard\":true%'
                    OR meta_json LIKE '%\"hard\": true%'
                )
            )";
        $params = array_merge([$tbl, $user_id], $types, $currencies);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- dynamic IN (...) placeholders and static $case bound via $params.
        return max(0, (int) $wpdb->get_var($wpdb->prepare($sql, $params)));
    }
}

if (!function_exists('hw_wisps_grant')) {
    /**
     * @return array{ok:bool,balance:int,duplicate:bool,granted:int}
     */
    function hw_wisps_grant($user_id, $amount, $reason = 'grant', $ref = '', $extra_meta = []) {
        $user_id = absint($user_id);
        $amount = max(0, (int) $amount);
        $reason = sanitize_key((string) $reason);
        if ($user_id <= 0 || $amount <= 0) {
            return ['ok' => false, 'balance' => hw_wisps_balance($user_id), 'duplicate' => false, 'granted' => 0];
        }
        if ($ref === '' && function_exists('hw_ledger_key')) {
            $ref = hw_ledger_key(['wsp', 'grant', $reason, $user_id, 'nd', wp_generate_password(10, false)]);
        }
        $meta = array_merge(
            ['reason' => $reason],
            is_array($extra_meta) ? $extra_meta : []
        );
        $w = hw_wisps_ledger_write($user_id, 'grant', $amount, $ref, $meta);
        return [
            'ok' => !empty($w['ok']),
            'balance' => hw_wisps_balance($user_id),
            'duplicate' => !empty($w['duplicate']),
            'granted' => !empty($w['duplicate']) ? 0 : $amount,
        ];
    }
}

if (!function_exists('hw_wisps_try_earn')) {
    /**
     * @return array{ok:bool,balance:int,granted:int,capped:bool,duplicate:bool}
     */
    function hw_wisps_try_earn($user_id, $amount, $reason = 'earn', $ref = '') {
        $user_id = absint($user_id);
        $amount = max(0, (int) $amount);
        $empty = ['ok' => false, 'balance' => hw_wisps_balance($user_id), 'granted' => 0, 'capped' => false, 'duplicate' => false];
        if ($user_id <= 0 || $amount <= 0 || !hw_wisps_enabled()) {
            return $empty;
        }
        $room = hw_wisps_daily_earn_remaining($user_id);
        if ($room <= 0) {
            return ['ok' => false, 'balance' => hw_wisps_balance($user_id), 'granted' => 0, 'capped' => true, 'duplicate' => false];
        }
        $grant = min($amount, $room);
        if ($ref === '') {
            $ref = function_exists('hw_ledger_key')
                ? hw_ledger_key(['wsp', 'earn', sanitize_key($reason), $user_id, 'nd', wp_generate_password(8, false)])
                : ('wsp_earn_' . $user_id . '_' . time());
        }
        $result = hw_wisps_grant($user_id, $grant, $reason, $ref);
        return [
            'ok' => !empty($result['ok']),
            'balance' => (int) ($result['balance'] ?? 0),
            'granted' => (int) ($result['granted'] ?? 0),
            'capped' => $grant < $amount,
            'duplicate' => !empty($result['duplicate']),
        ];
    }
}

if (!function_exists('hw_wisps_spend')) {
    /**
     * @return array{ok:bool,balance:int,message:string,duplicate?:bool}
     */
    function hw_wisps_spend($user_id, $amount, $reason = 'spend', $ref = '', $extra_meta = []) {
        $user_id = absint($user_id);
        $amount = max(0, (int) $amount);
        $reason = sanitize_key((string) $reason);
        $fail = ['ok' => false, 'balance' => hw_wisps_balance($user_id), 'message' => __('Insufficient Wisps.', 'default')];
        if ($user_id <= 0 || $amount <= 0 || !function_exists('hw_ledger_debit')) {
            $fail['message'] = __('Invalid spend.', 'default');
            return $fail;
        }
        if (function_exists('hw_wisps_migrate_soft_balances')) {
            hw_wisps_migrate_soft_balances();
        }
        if ($ref === '') {
            $ref = function_exists('hw_ledger_key')
                ? hw_ledger_key(['wsp', 'spend', $reason, $user_id, 'nd', wp_generate_password(8, false)])
                : ('wsp_spend_' . $user_id . '_' . time());
        }
        $meta = array_merge(
            ['reason' => $reason, 'kind' => 'soft'],
            is_array($extra_meta) ? $extra_meta : []
        );
        $result = hw_ledger_debit([
            'account_type' => HW_WISPS_ACCOUNT,
            'account_id' => $user_id,
            'entry_type' => 'spend',
            'amount' => $amount,
            'currency' => HW_WISPS_CURRENCY,
            'key' => $ref,
            'meta' => $meta,
            // Dual-read soft history; exclude hard Embers rows still on account_type=embers.
            'account_types' => hw_wisps_soft_account_types(),
            'currencies' => hw_wisps_soft_currencies(),
            'balance_extra' => "NOT (
                account_type = 'embers'
                AND (
                    entry_type IN ('purchase','webhook_credit','stripe_credit','premium_stipend')
                    OR meta_json LIKE '%\"hard\":true%'
                    OR meta_json LIKE '%\"hard\": true%'
                )
            )",
        ]);
        if (empty($result['ok'])) {
            return [
                'ok' => false,
                'balance' => hw_wisps_balance($user_id),
                'message' => ($result['error'] ?? '') === 'insufficient_funds'
                    ? __('Insufficient Wisps.', 'default')
                    : __('Spend failed.', 'default'),
            ];
        }
        return [
            'ok' => true,
            'balance' => hw_wisps_balance($user_id),
            'message' => '',
            'duplicate' => !empty($result['duplicate']),
        ];
    }
}

if (!function_exists('hw_wisps_try_daily_visit_grant')) {
    function hw_wisps_try_daily_visit_grant($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !hw_wisps_enabled()) {
            return ['ok' => false, 'granted' => 0, 'balance' => 0, 'duplicate' => false];
        }
        $amount = hw_wisps_daily_visit_amount($user_id);
        if ($amount <= 0) {
            return ['ok' => false, 'granted' => 0, 'balance' => hw_wisps_balance($user_id), 'duplicate' => false];
        }
        $ref = 'wsp_daily_visit_' . $user_id . '_' . current_time('Y-m-d');
        $earn = hw_wisps_try_earn($user_id, $amount, 'daily_visit', $ref);
        return [
            'ok' => !empty($earn['ok']),
            'granted' => (int) ($earn['granted'] ?? 0),
            'balance' => (int) ($earn['balance'] ?? 0),
            'duplicate' => !empty($earn['duplicate']),
        ];
    }
}

if (!function_exists('hw_wisps_on_xp_granted')) {
    function hw_wisps_on_xp_granted($user_id, $track, $amount, $reason, $total) {
        $user_id = absint($user_id);
        $amount = (int) $amount;
        if ($user_id <= 0 || $amount <= 0 || !hw_wisps_enabled()) {
            return;
        }
        $bonus = max(1, min(3, (int) floor($amount / 10)));
        $ref = function_exists('hw_ledger_key')
            ? hw_ledger_key([
                'wsp_xp',
                sanitize_key((string) $reason),
                sanitize_key((string) $track),
                $user_id,
                'total',
                (int) $total,
            ])
            : ('wsp_xp_' . $user_id . '_' . (int) $total);
        hw_wisps_try_earn($user_id, $bonus, 'engagement', $ref);
    }
}

// Hooked via hw_embers_on_xp_granted → hw_wisps_on_xp_granted (single path).

if (!function_exists('hw_wisps_lookup_user')) {
    /**
     * Resolve a recipient by username / nicename for peer transfers.
     *
     * @return array{ok:bool,user?:array<string,mixed>,message?:string}
     */
    function hw_wisps_lookup_user($query, $viewer_id = 0) {
        $query = sanitize_user(wp_unslash((string) $query), true);
        $query = ltrim(trim($query), '@');
        $viewer_id = absint($viewer_id);
        if ($query === '') {
            return ['ok' => false, 'message' => __('Enter a username.', 'default')];
        }

        $user = get_user_by('login', $query);
        if (!$user) {
            $user = get_user_by('slug', sanitize_title($query));
        }
        if (!$user && function_exists('username_exists')) {
            $maybe_id = username_exists($query);
            if ($maybe_id) {
                $user = get_user_by('id', (int) $maybe_id);
            }
        }
        if (!$user instanceof WP_User) {
            return ['ok' => false, 'message' => __('No Hearthwrite member found with that username.', 'default')];
        }

        $uid = (int) $user->ID;
        if ($viewer_id > 0 && $uid === $viewer_id) {
            return ['ok' => false, 'message' => __('You cannot send Wisps to yourself.', 'default')];
        }
        if ($viewer_id > 0 && function_exists('hw_user_block_either_way') && hw_user_block_either_way($viewer_id, $uid)) {
            return ['ok' => false, 'message' => __('You cannot send Wisps to this member.', 'default')];
        }

        $story_count = (int) count_user_posts($uid, 'story', true);
        $joined = '';
        if (!empty($user->user_registered)) {
            $joined = date_i18n(get_option('date_format'), strtotime((string) $user->user_registered));
        }
        $profile_url = function_exists('hw_profile_url_for_user')
            ? hw_profile_url_for_user($uid)
            : get_author_posts_url($uid);

        return [
            'ok' => true,
            'user' => [
                'id' => $uid,
                'login' => (string) $user->user_login,
                'display_name' => (string) ($user->display_name ?: $user->user_login),
                'avatar' => get_avatar_url($uid, ['size' => 96]),
                'profile_url' => (string) $profile_url,
                'story_count' => $story_count,
                'joined' => $joined,
            ],
        ];
    }
}

if (!function_exists('hw_wisps_transfer')) {
    /**
     * Peer Wisp transfer — debit sender, credit recipient. Final once both ledger rows land.
     *
     * @return array{ok:bool,balance:int,message:string,to_balance?:int,transfer_id?:string}
     */
    function hw_wisps_transfer($from_id, $to_id, $amount) {
        $from_id = absint($from_id);
        $to_id = absint($to_id);
        $amount = max(0, (int) $amount);
        $max = max(1, (int) apply_filters('hw_wisps_transfer_max', 500, $from_id, $to_id));
        $fail = [
            'ok' => false,
            'balance' => hw_wisps_balance($from_id),
            'message' => __('Transfer failed.', 'default'),
        ];

        if ($from_id <= 0 || $to_id <= 0 || $amount <= 0) {
            $fail['message'] = __('Enter a valid amount and recipient.', 'default');
            return $fail;
        }
        if ($from_id === $to_id) {
            $fail['message'] = __('You cannot send Wisps to yourself.', 'default');
            return $fail;
        }
        if ($amount > $max) {
            $fail['message'] = sprintf(
                /* translators: %d: max transfer amount */
                __('Transfers are limited to %d Wisps at a time.', 'default'),
                $max
            );
            return $fail;
        }
        if (!hw_wisps_enabled() || !function_exists('hw_wisps_spend') || !function_exists('hw_wisps_grant')) {
            $fail['message'] = __('Wisps transfers are unavailable.', 'default');
            return $fail;
        }
        if (function_exists('hw_user_block_either_way') && hw_user_block_either_way($from_id, $to_id)) {
            $fail['message'] = __('You cannot send Wisps to this member.', 'default');
            return $fail;
        }
        if (!get_userdata($to_id)) {
            $fail['message'] = __('Recipient not found.', 'default');
            return $fail;
        }
        if (hw_wisps_balance($from_id) < $amount) {
            $fail['message'] = __('Insufficient Wisps.', 'default');
            return $fail;
        }

        $transfer_id = function_exists('wp_generate_uuid4')
            ? wp_generate_uuid4()
            : ('xfer_' . $from_id . '_' . $to_id . '_' . time() . '_' . wp_generate_password(6, false));

        $out_key = function_exists('hw_ledger_key')
            ? hw_ledger_key(['wsp_xfer_out', $transfer_id])
            : ('wsp_xfer_out_' . $transfer_id);
        $in_key = function_exists('hw_ledger_key')
            ? hw_ledger_key(['wsp_xfer_in', $transfer_id])
            : ('wsp_xfer_in_' . $transfer_id);

        $peer_meta = [
            'to_user_id' => $to_id,
            'from_user_id' => $from_id,
            'kind' => 'soft',
        ];

        $debit = hw_wisps_spend($from_id, $amount, 'peer_send', $out_key, $peer_meta);
        if (empty($debit['ok'])) {
            return [
                'ok' => false,
                'balance' => (int) ($debit['balance'] ?? hw_wisps_balance($from_id)),
                'message' => (string) ($debit['message'] ?? __('Insufficient Wisps.', 'default')),
            ];
        }

        $credit = hw_wisps_grant($to_id, $amount, 'peer_receive', $in_key, $peer_meta);
        if (empty($credit['ok']) || !empty($credit['duplicate'])) {
            // Best-effort reverse so the sender is not left short if credit fails.
            $refund_key = function_exists('hw_ledger_key')
                ? hw_ledger_key(['wsp_xfer_refund', $transfer_id])
                : ('wsp_xfer_refund_' . $transfer_id);
            hw_wisps_grant($from_id, $amount, 'peer_refund', $refund_key);
            return [
                'ok' => false,
                'balance' => hw_wisps_balance($from_id),
                'message' => __('Could not deliver Wisps. Your balance was restored.', 'default'),
            ];
        }

        /**
         * Fires after a successful peer Wisp transfer.
         *
         * @param int    $from_id
         * @param int    $to_id
         * @param int    $amount
         * @param string $transfer_id
         */
        do_action('hw_wisps_transferred', $from_id, $to_id, $amount, $transfer_id);

        return [
            'ok' => true,
            'balance' => hw_wisps_balance($from_id),
            'to_balance' => hw_wisps_balance($to_id),
            'transfer_id' => $transfer_id,
            'message' => '',
        ];
    }
}

if (!function_exists('hw_wisps_recent_activity')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_wisps_recent_activity($user_id, $limit = 8) {
        global $wpdb;
        $user_id = absint($user_id);
        $limit = max(1, min(50, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_wisps_ledger_table')) {
            return [];
        }
        $tbl = hw_wisps_ledger_table();
        $tbl_ok = function_exists('hw_table_exists')
            ? hw_table_exists($tbl)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$tbl_ok) {
            return [];
        }
        $types = hw_wisps_soft_account_types();
        $currencies = hw_wisps_soft_currencies();
        $type_ph = implode(',', array_fill(0, count($types), '%s'));
        $cur_ph = implode(',', array_fill(0, count($currencies), '%s'));
        $sql = "SELECT id, entry_type, amount_cents, meta_json, created_at FROM %i
            WHERE account_id=%d
            AND account_type IN ({$type_ph})
            AND currency IN ({$cur_ph})
            ORDER BY id DESC LIMIT %d";
        $params = array_merge([$tbl, $user_id], $types, $currencies, [$limit]);
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- dynamic IN (...) placeholders bound via $params.
        $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $meta = [];
            if (!empty($row['meta_json'])) {
                $decoded = json_decode((string) $row['meta_json'], true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }
            $type = (string) ($row['entry_type'] ?? '');
            $amount = (int) ($row['amount_cents'] ?? 0);
            $signed = in_array($type, ['spend', 'escrow_hold', 'listing_fee'], true) ? -$amount : $amount;
            $reason = sanitize_key((string) ($meta['reason'] ?? ''));
            $wisps = function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default');
            if ($reason === 'peer_send') {
                $label = function_exists('hw_wallet_peer_activity_label')
                    ? hw_wallet_peer_activity_label($wisps, 'send', $meta)
                    : __('Sent Wisps to a member', 'default');
            } elseif ($reason === 'peer_receive') {
                $label = function_exists('hw_wallet_peer_activity_label')
                    ? hw_wallet_peer_activity_label($wisps, 'receive', $meta)
                    : __('Received Wisps from a member', 'default');
            } elseif ($reason === 'peer_refund') {
                $label = function_exists('hw_wallet_peer_activity_label')
                    ? hw_wallet_peer_activity_label($wisps, 'refund', $meta)
                    : __('Wisp transfer restored', 'default');
            } else {
                $label_map = [
                    'hearth_gift' => __('Offered to the Hearth', 'default'),
                    'daily_visit' => __('Daily hearth visit', 'default'),
                    'engagement' => __('Reading engagement', 'default'),
                ];
                $label = $label_map[$reason] ?? ($signed < 0 ? __('Spent Wisps', 'default') : __('Earned Wisps', 'default'));
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'currency' => 'wisps',
                'entry_type' => $type,
                'amount' => $signed,
                'label' => $label,
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        return $out;
    }
}

