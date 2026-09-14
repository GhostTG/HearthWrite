<?php
/**
 * Embers — hard (purchased) currency.
 *
 * Public product name: Embers. Ledger account_type `embers`, currency `EMB`.
 * Soft/earned balances live on Wisps (`HearthWriteWisps.php`). Legacy soft Embers
 * rows are migrated to Wisps on init.
 *
 * @see docs/monetization-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_EMBERS_CURRENCY')) {
    define('HW_EMBERS_CURRENCY', 'EMB');
}

if (!defined('HW_EMBERS_ACCOUNT')) {
    define('HW_EMBERS_ACCOUNT', 'embers');
}

if (!function_exists('hw_embers_enabled')) {
    function hw_embers_enabled() {
        return (bool) apply_filters('hw_embers_enabled', true);
    }
}

if (!function_exists('hw_embers_label')) {
    /**
     * @return string User-facing currency name.
     */
    function hw_embers_label($plural = true) {
        return $plural ? __('Embers', 'default') : __('Ember', 'default');
    }
}

if (!function_exists('hw_embers_currency_code')) {
    function hw_embers_currency_code() {
        return HW_EMBERS_CURRENCY;
    }
}

if (!function_exists('hw_embers_ledger_table')) {
    function hw_embers_ledger_table() {
        return function_exists('hw_monetization_table')
            ? hw_monetization_table('hw_ledger_entries')
            : $GLOBALS['wpdb']->prefix . 'hw_ledger_entries';
    }
}

if (!function_exists('hw_embers_legacy_account_types')) {
    /** Hard Embers account types only (post-Wisps cutover). @return list<string> */
    function hw_embers_legacy_account_types() {
        return ['embers'];
    }
}

if (!function_exists('hw_embers_legacy_currencies')) {
    /** @return list<string> */
    function hw_embers_legacy_currencies() {
        return ['EMB'];
    }
}

if (!function_exists('hw_embers_credit_purchase')) {
    /**
     * Credit hard Embers from a verified payment (webhook / checkout).
     *
     * @param array<string,mixed> $meta
     * @return array{ok:bool,balance:int,duplicate:bool,error:string}
     */
    function hw_embers_credit_purchase($user_id, $amount, $ref, array $meta = []) {
        $user_id = absint($user_id);
        $amount = max(0, (int) $amount);
        if ($user_id <= 0 || $amount <= 0 || $ref === '') {
            return ['ok' => false, 'balance' => 0, 'duplicate' => false, 'error' => 'invalid'];
        }
        $w = hw_embers_ledger_write($user_id, 'purchase', $amount, $ref, array_merge(['source' => 'purchase'], $meta));
        return [
            'ok' => !empty($w['ok']),
            'balance' => hw_embers_balance($user_id),
            'duplicate' => !empty($w['duplicate']),
            'error' => (string) ($w['error'] ?? ''),
        ];
    }
}

if (!function_exists('hw_embers_daily_earn_cap')) {
    function hw_embers_daily_earn_cap($user_id = 0) {
        return max(0, (int) apply_filters('hw_embers_daily_earn_cap', 25, absint($user_id)));
    }
}

if (!function_exists('hw_embers_daily_visit_amount')) {
    function hw_embers_daily_visit_amount($user_id = 0) {
        return max(0, (int) apply_filters('hw_embers_daily_visit_amount', 5, absint($user_id)));
    }
}

if (!function_exists('hw_embers_gift_hearth_amount')) {
    function hw_embers_gift_hearth_amount($user_id = 0) {
        return max(1, (int) apply_filters('hw_embers_gift_hearth_amount', 5, absint($user_id)));
    }
}

if (!function_exists('hw_embers_daily_earned')) {
    function hw_embers_daily_earned($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        $tbl = hw_embers_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return 0;
        }
        $types = hw_embers_legacy_account_types();
        $currencies = hw_embers_legacy_currencies();
        $type_placeholders = implode(',', array_fill(0, count($types), '%s'));
        $cur_placeholders = implode(',', array_fill(0, count($currencies), '%s'));
        $day = current_time('Y-m-d');
        $sql = "SELECT COALESCE(SUM(amount_cents), 0) FROM {$tbl}
            WHERE account_id=%d
            AND account_type IN ({$type_placeholders})
            AND currency IN ({$cur_placeholders})
            AND entry_type IN ('grant','escrow_refund','escrow_release')
            AND amount_cents > 0
            AND DATE(created_at)=%s";
        $params = array_merge([$user_id], $types, $currencies, [$day]);
        return max(0, (int) $wpdb->get_var($wpdb->prepare($sql, $params)));
    }
}

if (!function_exists('hw_embers_daily_earn_remaining')) {
    function hw_embers_daily_earn_remaining($user_id) {
        return max(0, hw_embers_daily_earn_cap($user_id) - hw_embers_daily_earned($user_id));
    }
}

if (!function_exists('hw_embers_ledger_write')) {
    /**
     * Append an Embers ledger entry.
     *
     * Thin adapter over `hw_ledger_write()`, which owns the append rules —
     * mandatory idempotency key, UNIQUE index as the authority on duplicates.
     * This function used to contain its own copy of those rules, and its copy
     * accepted an empty key and misreported a lost race as a failure.
     *
     * @param int                 $user_id
     * @param string              $entry_type
     * @param int                 $amount
     * @param string              $ref   Idempotency key. Required.
     * @param array<string,mixed> $meta
     * @return array{ok:bool,duplicate:bool,entry_id:int,error:string}
     */
    function hw_embers_ledger_write($user_id, $entry_type, $amount, $ref = '', $meta = []) {
        if (!hw_embers_enabled()) {
            return ['ok' => false, 'duplicate' => false, 'entry_id' => 0, 'error' => 'embers_disabled'];
        }

        return hw_ledger_write([
            'account_type' => HW_EMBERS_ACCOUNT,
            'account_id' => $user_id,
            'entry_type' => $entry_type,
            'amount' => $amount,
            'currency' => HW_EMBERS_CURRENCY,
            'key' => $ref,
            'meta' => array_merge(['hard' => true], (array) $meta),
        ]);
    }
}

if (!function_exists('hw_embers_fallback_key')) {
    /**
     * Last-resort idempotency key for a caller that supplied none.
     *
     * A random suffix makes the write unique but not idempotent, so a retry or
     * a double-submit records the movement twice. Every caller that can name
     * its event should pass a deterministic `$ref` built with
     * `hw_ledger_key()`; this exists so a caller that cannot is still written
     * rather than dropped.
     *
     * It is one named function instead of five inline `wp_generate_password()`
     * calls so `hw-ledger-reconcile.php` can recognize the pattern and report
     * how much of the ledger is unverifiable.
     *
     * @param string $kind
     * @param string $reason
     * @param int    $user_id
     * @return string
     */
    function hw_embers_fallback_key($kind, $reason, $user_id) {
        return hw_ledger_key([
            'emb',
            $kind,
            $reason,
            (int) $user_id,
            // Marks the key as non-deterministic for the reconciler.
            'nd',
            wp_generate_password(10, false),
        ]);
    }
}

if (!function_exists('hw_embers_balance')) {
    function hw_embers_balance($user_id = 0) {
        global $wpdb;
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        if ($user_id <= 0 || !hw_embers_enabled()) {
            return 0;
        }
        $tbl = hw_embers_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return 0;
        }
        $types = hw_embers_legacy_account_types();
        $currencies = hw_embers_legacy_currencies();
        $type_placeholders = implode(',', array_fill(0, count($types), '%s'));
        $cur_placeholders = implode(',', array_fill(0, count($currencies), '%s'));
        // Signed-amount CASE shared with hw_ledger_debit() and the
        // reconciliation CLI, so a spend cannot be authorized against one
        // definition of "balance" and audited against another.
        $case = hw_ledger_balance_sql();
        // Hard wallet only: purchased / hard-tagged Embers. Soft grants live on Wisps.
        $sql = "SELECT COALESCE(SUM({$case}), 0) FROM {$tbl}
        WHERE account_id=%d
        AND account_type IN ({$type_placeholders})
        AND currency IN ({$cur_placeholders})
        AND (
            entry_type IN ('purchase','webhook_credit','stripe_credit','premium_stipend')
            OR meta_json LIKE '%\"hard\":true%'
            OR meta_json LIKE '%\"hard\": true%'
        )";
        $params = array_merge([$user_id], $types, $currencies);

        // Clamped for display only. hw_ledger_raw_balance() is the auditable
        // figure — a negative balance here would render as an empty wallet.
        return max(0, (int) $wpdb->get_var($wpdb->prepare($sql, $params)));
    }
}

if (!function_exists('hw_embers_can_debit')) {
    function hw_embers_can_debit($user_id, $amount) {
        return hw_embers_balance($user_id) >= max(0, (int) $amount);
    }
}

if (!function_exists('hw_embers_grant')) {
    /**
     * @return array{ok:bool,balance:int,duplicate:bool,granted:int}
     */
    function hw_embers_grant($user_id, $amount, $reason = 'grant', $ref = '') {
        $user_id = absint($user_id);
        $amount = max(0, (int) $amount);
        $reason = sanitize_key((string) $reason);
        if ($user_id <= 0 || $amount <= 0) {
            return ['ok' => false, 'balance' => hw_embers_balance($user_id), 'duplicate' => false, 'granted' => 0];
        }
        $ref = $ref !== '' ? $ref : hw_embers_fallback_key('grant', $reason, $user_id);
        $w = hw_embers_ledger_write($user_id, 'grant', $amount, $ref, ['reason' => $reason]);
        return [
            'ok' => !empty($w['ok']),
            'balance' => hw_embers_balance($user_id),
            'duplicate' => !empty($w['duplicate']),
            'granted' => !empty($w['duplicate']) ? 0 : $amount,
        ];
    }
}

if (!function_exists('hw_embers_try_earn')) {
    /**
     * Soft earn is Wisps — keep signature for BC and forward.
     *
     * @return array{ok:bool,balance:int,granted:int,capped:bool,duplicate:bool}
     */
    function hw_embers_try_earn($user_id, $amount, $reason = 'earn', $ref = '') {
        if (function_exists('hw_wisps_try_earn')) {
            $r = hw_wisps_try_earn($user_id, $amount, $reason, $ref);
            // Expose Wisps balance under legacy key for callers that only check "granted".
            return $r;
        }
        return ['ok' => false, 'balance' => 0, 'granted' => 0, 'capped' => false, 'duplicate' => false];
    }
}

if (!function_exists('hw_embers_spend')) {
    /**
     * @return array{ok:bool,balance:int,message:string}
     */
    function hw_embers_spend($user_id, $amount, $reason = 'spend', $ref = '', $extra_meta = []) {
        $user_id = absint($user_id);
        $amount = max(0, (int) $amount);
        $reason = sanitize_key((string) $reason);
        $fail = ['ok' => false, 'balance' => hw_embers_balance($user_id), 'message' => __('Insufficient Embers.', 'default')];
        if ($user_id <= 0 || $amount <= 0) {
            $fail['message'] = __('Invalid spend.', 'default');
            return $fail;
        }
        if (!hw_embers_enabled()) {
            $fail['message'] = __('Embers are unavailable.', 'default');
            return $fail;
        }

        $ref = $ref !== '' ? $ref : hw_embers_fallback_key('spend', $reason, $user_id);
        $meta = array_merge(
            ['reason' => $reason, 'hard' => true],
            is_array($extra_meta) ? $extra_meta : []
        );

        // The funds check is inside the INSERT rather than a separate
        // hw_embers_can_debit() call above it. Read-then-write let two
        // concurrent spends both pass the check and both write.
        $result = hw_ledger_debit([
            'account_type' => HW_EMBERS_ACCOUNT,
            'account_id' => $user_id,
            'entry_type' => 'spend',
            'amount' => $amount,
            'currency' => HW_EMBERS_CURRENCY,
            'key' => $ref,
            'meta' => $meta,
            'account_types' => hw_embers_legacy_account_types(),
            'currencies' => hw_embers_legacy_currencies(),
            'balance_extra' => "(entry_type IN ('purchase','webhook_credit','stripe_credit','premium_stipend') OR meta_json LIKE '%\"hard\":true%' OR meta_json LIKE '%\"hard\": true%')",
        ]);

        if (empty($result['ok'])) {
            $message = ($result['error'] ?? '') === 'insufficient_funds'
                ? __('Insufficient Embers.', 'default')
                : __('Spend failed.', 'default');
            return ['ok' => false, 'balance' => hw_embers_balance($user_id), 'message' => $message];
        }

        return [
            'ok' => true,
            'balance' => hw_embers_balance($user_id),
            'message' => '',
            'duplicate' => !empty($result['duplicate']),
        ];
    }
}

if (!function_exists('hw_wallet_peer_display_name')) {
    /**
     * @param int $user_id
     */
    function hw_wallet_peer_display_name($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return '';
        }
        $user = get_userdata($user_id);
        if (!$user) {
            return '';
        }
        $name = trim((string) $user->display_name);
        if ($name === '') {
            $name = (string) $user->user_login;
        }
        return $name;
    }
}

if (!function_exists('hw_wallet_peer_activity_label')) {
    /**
     * @param string               $currency_plural Embers|Wisps
     * @param string               $direction       send|receive|refund
     * @param array<string,mixed>  $meta
     */
    function hw_wallet_peer_activity_label($currency_plural, $direction, $meta = []) {
        $currency_plural = (string) $currency_plural;
        $direction = sanitize_key((string) $direction);
        $meta = is_array($meta) ? $meta : [];
        if ($direction === 'refund') {
            return sprintf(
                /* translators: %s: currency name */
                __('%s transfer restored', 'default'),
                $currency_plural
            );
        }
        $other_id = $direction === 'send'
            ? absint($meta['to_user_id'] ?? 0)
            : absint($meta['from_user_id'] ?? 0);
        $other = function_exists('hw_wallet_peer_display_name')
            ? hw_wallet_peer_display_name($other_id)
            : '';
        if ($direction === 'send') {
            if ($other !== '') {
                return sprintf(
                    /* translators: 1: currency name, 2: display name */
                    __('Sent %1$s to %2$s', 'default'),
                    $currency_plural,
                    $other
                );
            }
            return sprintf(
                /* translators: %s: currency name */
                __('Sent %s to a member', 'default'),
                $currency_plural
            );
        }
        if ($other !== '') {
            return sprintf(
                /* translators: 1: currency name, 2: display name */
                __('Received %1$s from %2$s', 'default'),
                $currency_plural,
                $other
            );
        }
        return sprintf(
            /* translators: %s: currency name */
            __('Received %s from a member', 'default'),
            $currency_plural
        );
    }
}

if (!function_exists('hw_embers_activity_label')) {
    function hw_embers_activity_label($entry_type, $meta = []) {
        $reason = sanitize_key((string) ($meta['reason'] ?? ''));
        $embers = function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default');
        if ($reason === 'peer_send') {
            return function_exists('hw_wallet_peer_activity_label')
                ? hw_wallet_peer_activity_label($embers, 'send', $meta)
                : __('Sent Embers to a member', 'default');
        }
        if ($reason === 'peer_receive' || sanitize_key((string) $entry_type) === 'peer_receive') {
            return function_exists('hw_wallet_peer_activity_label')
                ? hw_wallet_peer_activity_label($embers, 'receive', $meta)
                : __('Received Embers from a member', 'default');
        }
        if ($reason === 'peer_refund' || $reason === 'peer_reverse') {
            return function_exists('hw_wallet_peer_activity_label')
                ? hw_wallet_peer_activity_label($embers, 'refund', $meta)
                : __('Ember transfer restored', 'default');
        }
        $map = [
            'daily_visit' => __('Daily hearth visit', 'default'),
            'engagement' => __('Reading engagement', 'default'),
            'hearth_gift' => __('Offered to the Hearth', 'default'),
            'dev_grant' => __('Developer grant', 'default'),
            'grant' => __('Ember grant', 'default'),
        ];
        if ($reason !== '' && isset($map[$reason])) {
            return $map[$reason];
        }
        switch (sanitize_key((string) $entry_type)) {
            case 'grant':
                return __('Earned Embers', 'default');
            case 'spend':
                return __('Spent Embers', 'default');
            case 'listing_fee':
                return __('Jobs Board listing fee', 'default');
            case 'escrow_hold':
                return __('Jobs Board stake held', 'default');
            case 'escrow_release':
                return __('Jobs Board reward received', 'default');
            case 'escrow_refund':
                return __('Jobs Board stake returned', 'default');
            case 'platform_fee':
                return __('Platform fee', 'default');
            case 'purchase':
            case 'webhook_credit':
            case 'stripe_credit':
                return __('Purchased Embers', 'default');
            default:
                return __('Ember activity', 'default');
        }
    }
}

if (!function_exists('hw_embers_recent_activity')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_embers_recent_activity($user_id, $limit = 12) {
        global $wpdb;
        $user_id = absint($user_id);
        $limit = max(1, min(50, (int) $limit));
        if ($user_id <= 0) {
            return [];
        }
        $tbl = hw_embers_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return [];
        }
        $types = hw_embers_legacy_account_types();
        $currencies = hw_embers_legacy_currencies();
        $type_placeholders = implode(',', array_fill(0, count($types), '%s'));
        $cur_placeholders = implode(',', array_fill(0, count($currencies), '%s'));
        $sql = "SELECT id, entry_type, amount_cents, meta_json, created_at FROM {$tbl}
            WHERE account_id=%d
            AND account_type IN ({$type_placeholders})
            AND currency IN ({$cur_placeholders})
            ORDER BY id DESC LIMIT %d";
        $params = array_merge([$user_id], $types, $currencies, [$limit]);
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
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'entry_type' => $type,
                'amount' => $signed,
                'label' => hw_embers_activity_label($type, $meta),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_embers_wallet_summary')) {
    /**
     * @return array<string,mixed>
     */
    function hw_embers_wallet_summary($user_id = 0) {
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        $summary = [
            'enabled' => hw_embers_enabled(),
            'label' => hw_embers_label(true),
            'label_singular' => hw_embers_label(false),
            'kind' => 'hard',
            'balance' => hw_embers_balance($user_id),
            'wisps' => function_exists('hw_wisps_balance') ? hw_wisps_balance($user_id) : 0,
            'wisps_label' => function_exists('hw_wisps_label') ? hw_wisps_label(true) : 'Wisps',
            'earn_cap' => [
                'cap' => function_exists('hw_wisps_daily_earn_cap') ? hw_wisps_daily_earn_cap($user_id) : hw_embers_daily_earn_cap($user_id),
                'earned' => function_exists('hw_wisps_daily_earned') ? hw_wisps_daily_earned($user_id) : hw_embers_daily_earned($user_id),
                'remaining' => function_exists('hw_wisps_daily_earn_remaining') ? hw_wisps_daily_earn_remaining($user_id) : hw_embers_daily_earn_remaining($user_id),
            ],
            'gift_hearth_amount' => hw_embers_gift_hearth_amount($user_id),
            'transfer_default_amount' => hw_embers_gift_hearth_amount($user_id),
            'recent' => (static function ($uid) {
                $embers = hw_embers_recent_activity($uid, 8);
                $wisps = function_exists('hw_wisps_recent_activity') ? hw_wisps_recent_activity($uid, 8) : [];
                $merged = array_merge($embers, $wisps);
                usort($merged, static function ($a, $b) {
                    return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
                });
                return array_slice($merged, 0, 8);
            })($user_id),
        ];
        if (function_exists('hw_hearthcoin_poster_daily_cap')) {
            $summary['budget_daily'] = [
                'cap' => hw_hearthcoin_poster_daily_cap($user_id),
                'spent' => function_exists('hw_hearthcoin_poster_budget_spent')
                    ? hw_hearthcoin_poster_budget_spent($user_id, 'daily')
                    : 0,
                'remaining' => function_exists('hw_hearthcoin_poster_budget_remaining')
                    ? hw_hearthcoin_poster_budget_remaining($user_id, 'daily')
                    : 0,
            ];
            $summary['budget_weekly'] = [
                'cap' => hw_hearthcoin_poster_weekly_cap($user_id),
                'spent' => function_exists('hw_hearthcoin_poster_budget_spent')
                    ? hw_hearthcoin_poster_budget_spent($user_id, 'weekly')
                    : 0,
                'remaining' => function_exists('hw_hearthcoin_poster_budget_remaining')
                    ? hw_hearthcoin_poster_budget_remaining($user_id, 'weekly')
                    : 0,
            ];
            $summary['stake_min'] = hw_hearthcoin_stake_min();
            $summary['stake_max'] = hw_hearthcoin_stake_max();
            $summary['listing_fee'] = hw_hearthcoin_listing_fee($user_id);
        }
        return $summary;
    }
}

if (!function_exists('hw_embers_try_daily_visit_grant')) {
    /**
     * Soft daily visit grant → Wisps.
     *
     * @return array{ok:bool,granted:int,balance:int,duplicate:bool}
     */
    function hw_embers_try_daily_visit_grant($user_id) {
        if (function_exists('hw_wisps_try_daily_visit_grant')) {
            return hw_wisps_try_daily_visit_grant($user_id);
        }
        return ['ok' => false, 'granted' => 0, 'balance' => 0, 'duplicate' => false];
    }
}

if (!function_exists('hw_embers_gift_hearth')) {
    /**
     * Soft-loop spend sink — offer Wisps to the communal hearth.
     *
     * @return array{ok:bool,balance:int,message:string}
     */
    function hw_embers_gift_hearth($user_id, $amount = 0) {
        $user_id = absint($user_id);
        $amount = $amount > 0 ? (int) $amount : (function_exists('hw_embers_gift_hearth_amount') ? hw_embers_gift_hearth_amount($user_id) : 5);
        if (function_exists('hw_wisps_spend')) {
            $ref = function_exists('hw_ledger_key')
                ? hw_ledger_key(['wsp_hearth_gift', $user_id, 'bal', hw_wisps_balance($user_id), 'amt', $amount])
                : ('wsp_hearth_gift_' . $user_id . '_' . time());
            return hw_wisps_spend($user_id, $amount, 'hearth_gift', $ref);
        }
        return ['ok' => false, 'balance' => 0, 'message' => __('Wisps unavailable.', 'default')];
    }
}

if (!function_exists('hw_embers_on_xp_granted')) {
    /** Soft XP bonus → Wisps (BC wrapper). */
    function hw_embers_on_xp_granted($user_id, $track, $amount, $reason, $total) {
        if (function_exists('hw_wisps_on_xp_granted')) {
            hw_wisps_on_xp_granted($user_id, $track, $amount, $reason, $total);
        }
    }
}
add_action('hw_progression_xp_granted', 'hw_embers_on_xp_granted', 10, 5);

if (!function_exists('hw_embers_render_wallet_card')) {
    /**
     * Wallet aside for profile Progress tab (self only).
     */
    function hw_embers_render_wallet_card($user_id, $is_self = true) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !$is_self || !hw_embers_enabled()) {
            return '';
        }
        hw_embers_try_daily_visit_grant($user_id);
        $wallet = hw_embers_wallet_summary($user_id);
        $balance = (int) ($wallet['balance'] ?? 0);
        $wisps = (int) ($wallet['wisps'] ?? 0);
        $wisps_label = (string) ($wallet['wisps_label'] ?? __('Wisps', 'default'));
        $earn = (array) ($wallet['earn_cap'] ?? []);
        $gift = (int) ($wallet['gift_hearth_amount'] ?? 5);
        $recent = (array) ($wallet['recent'] ?? []);
        $can_gift = $wisps >= $gift;

        ob_start();
        ?>
        <section class="hw-prog-aside-card hw-embers-wallet" data-hw-embers-wallet>
            <div class="hw-prog-aside-card__head">
                <?php if (function_exists('hw_progression_render_icon')) {
                    echo hw_progression_render_icon('fire'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } ?>
                <h3><?php echo esc_html(hw_embers_label(true)); ?></h3>
            </div>
            <p class="hw-embers-wallet__balance" aria-live="polite">
                <?php if (function_exists('hw_icon')) : ?>
                    <span class="hw-embers-wallet__glyph" aria-hidden="true"><?php echo hw_icon('fire'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <?php endif; ?>
                <span class="hw-embers-wallet__num" data-hw-embers-balance><?php echo esc_html((string) $balance); ?></span>
                <span class="hw-embers-wallet__unit"><?php echo esc_html(hw_embers_label(true)); ?></span>
            </p>
            <p class="hw-embers-wallet__balance hw-embers-wallet__balance--wisps" aria-live="polite">
                <?php if (function_exists('hw_icon')) : ?>
                    <span class="hw-embers-wallet__glyph hw-embers-wallet__glyph--wisp" aria-hidden="true"><?php echo hw_icon('wisp'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <?php endif; ?>
                <span class="hw-embers-wallet__num" data-hw-wisps-balance><?php echo esc_html((string) $wisps); ?></span>
                <span class="hw-embers-wallet__unit"><?php echo esc_html($wisps_label); ?></span>
            </p>
            <p class="hw-embers-wallet__hint"><?php esc_html_e('Embers are purchased. Wisps are earned — use them for overlay boosts or send them to other members.', 'default'); ?></p>
            <div class="hw-embers-wallet__cap" role="status">
                <span><?php esc_html_e('Wisps earn today', 'default'); ?></span>
                <span data-hw-embers-earn-remaining><?php echo esc_html((string) (int) ($earn['remaining'] ?? 0)); ?></span>
                <span class="hw-embers-wallet__cap-sep">/</span>
                <span><?php echo esc_html((string) (int) ($earn['cap'] ?? 0)); ?></span>
            </div>
            <form class="hw-embers-wallet__transfer" data-hw-wisps-transfer novalidate>
                <h4 class="hw-embers-wallet__transfer-title"><?php esc_html_e('Send Wisps', 'default'); ?></h4>
                <label class="hw-embers-wallet__field">
                    <span><?php esc_html_e('Recipient username', 'default'); ?></span>
                    <input
                        type="text"
                        name="username"
                        data-hw-wisps-username
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="<?php esc_attr_e('username', 'default'); ?>"
                        maxlength="60"
                    />
                </label>
                <div class="hw-embers-wallet__lookup" data-hw-wisps-lookup hidden></div>
                <label class="hw-embers-wallet__field">
                    <span><?php esc_html_e('Amount', 'default'); ?></span>
                    <input
                        type="number"
                        name="amount"
                        data-hw-wisps-amount
                        min="1"
                        max="500"
                        step="1"
                        value="<?php echo esc_attr((string) max(1, $gift)); ?>"
                        <?php echo $can_gift ? '' : 'disabled'; ?>
                    />
                </label>
                <p class="hw-embers-wallet__tos">
                    <?php esc_html_e('By sending, you confirm you have the right recipient. All Wisp transfers are final and cannot be reversed by Hearthwrite support.', 'default'); ?>
                </p>
                <label class="hw-embers-wallet__confirm">
                    <input type="checkbox" data-hw-wisps-tos />
                    <span><?php esc_html_e('I understand transfers are final and I verified the recipient.', 'default'); ?></span>
                </label>
                <button
                    type="submit"
                    class="hw-embers-wallet__gift"
                    data-hw-wisps-send
                    disabled
                >
                    <?php esc_html_e('Send Wisps', 'default'); ?>
                </button>
                <p class="hw-embers-wallet__msg" data-hw-embers-msg hidden></p>
            </form>
            <?php if ($recent) : ?>
                <ul class="hw-embers-wallet__activity" aria-label="<?php esc_attr_e('Recent Ember activity', 'default'); ?>">
                    <?php foreach ($recent as $row) : ?>
                        <li>
                            <span class="hw-embers-wallet__activity-label"><?php echo esc_html((string) ($row['label'] ?? '')); ?></span>
                            <span class="hw-embers-wallet__activity-amt<?php echo ((int) ($row['amount'] ?? 0) < 0) ? ' is-spend' : ' is-earn'; ?>">
                                <?php echo esc_html(((int) ($row['amount'] ?? 0) < 0 ? '' : '+') . (string) (int) ($row['amount'] ?? 0)); ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p class="hw-embers-wallet__hint">
                <a href="<?php echo esc_url(home_url('/wallet/')); ?>"><?php esc_html_e('Open Wallet', 'default'); ?></a>
                <?php esc_html_e(' for packs, ledger, and payouts.', 'default'); ?>
            </p>
        </section>
        <?php
        return ob_get_clean();
    }
}

add_action('wp_ajax_hw_embers_wallet', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Log in required.', 'default')], 403);
    }
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    hw_embers_try_daily_visit_grant($uid);
    wp_send_json_success(['wallet' => hw_embers_wallet_summary($uid)]);
});

if (!function_exists('hw_embers_peer_transfer')) {
    /**
     * Peer Ember gift — debit sender full amount; credit recipient after platform fee.
     *
     * @return array{ok:bool,balance:int,message:string,split?:array{creator:int,platform:int,gross:int,bps:int},transfer_id?:string}
     */
    function hw_embers_peer_transfer($from_id, $to_id, $amount) {
        $from_id = absint($from_id);
        $to_id = absint($to_id);
        $amount = max(0, (int) $amount);
        $max = max(1, (int) apply_filters('hw_embers_transfer_max', 5000, $from_id, $to_id));
        $fail = [
            'ok' => false,
            'balance' => hw_embers_balance($from_id),
            'message' => __('Transfer failed.', 'default'),
        ];
        if ($from_id <= 0 || $to_id <= 0 || $amount <= 0) {
            $fail['message'] = __('Enter a valid amount and recipient.', 'default');
            return $fail;
        }
        if ($from_id === $to_id) {
            $fail['message'] = __('You cannot send Embers to yourself.', 'default');
            return $fail;
        }
        if ($amount > $max) {
            $fail['message'] = sprintf(
                /* translators: %d: max transfer amount */
                __('Transfers are limited to %d Embers at a time.', 'default'),
                $max
            );
            return $fail;
        }
        if (!hw_embers_enabled()) {
            $fail['message'] = __('Embers transfers are unavailable.', 'default');
            return $fail;
        }
        if (function_exists('hw_user_block_either_way') && hw_user_block_either_way($from_id, $to_id)) {
            $fail['message'] = __('You cannot send Embers to this member.', 'default');
            return $fail;
        }
        $bps = function_exists('hw_monetization_fee_bps_peer_embers')
            ? (int) hw_monetization_fee_bps_peer_embers()
            : 500;
        $split = function_exists('hw_monetization_split_amount')
            ? hw_monetization_split_amount($amount, $bps)
            : ['creator' => $amount, 'platform' => 0, 'gross' => $amount, 'bps' => $bps];
        $ref = function_exists('hw_ledger_key')
            ? hw_ledger_key(['emb', 'peer', $from_id, $to_id, $amount, 'nd', wp_generate_password(8, false)])
            : ('emb_peer_' . $from_id . '_' . $to_id . '_' . time());
        $meta = [
            'to_user_id' => $to_id,
            'from_user_id' => $from_id,
            'fee_bps' => (int) $split['bps'],
            'hard' => true,
            'stream' => 'peer_embers',
            'reason' => 'peer_send',
        ];
        $debit = hw_embers_spend($from_id, $amount, 'peer_send', $ref . '_debit', $meta);
        if (empty($debit['ok'])) {
            $fail['message'] = (string) ($debit['message'] ?? __('Insufficient Embers.', 'default'));
            $fail['balance'] = (int) ($debit['balance'] ?? 0);
            return $fail;
        }
        if ((int) $split['creator'] > 0) {
            $credit_meta = $meta;
            $credit_meta['reason'] = 'peer_receive';
            $credit = hw_embers_ledger_write($to_id, 'peer_receive', (int) $split['creator'], $ref . '_credit', $credit_meta);
            if (empty($credit['ok'])) {
                if (function_exists('hw_embers_grant')) {
                    hw_embers_grant($from_id, $amount, 'peer_reverse', $ref . '_reverse');
                }
                $fail['message'] = __('Could not credit the recipient.', 'default');
                return $fail;
            }
        }
        if ((int) $split['platform'] > 0 && function_exists('hw_ledger_write')) {
            hw_ledger_write([
                'account_type' => 'platform',
                'account_id' => function_exists('hw_monetization_platform_account_id')
                    ? hw_monetization_platform_account_id()
                    : 0,
                'entry_type' => 'platform_fee',
                'amount' => (int) $split['platform'],
                'currency' => HW_EMBERS_CURRENCY,
                'key' => $ref . '_platform_fee',
                'meta' => $meta,
            ]);
        }
        return [
            'ok' => true,
            'balance' => hw_embers_balance($from_id),
            'message' => '',
            'split' => $split,
            'transfer_id' => $ref,
        ];
    }
}

add_action('wp_ajax_hw_wisps_lookup_user', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Log in required.', 'default')], 403);
    }
    check_ajax_referer('hw_story_nonce', 'nonce');
    $query = isset($_POST['username']) ? (string) wp_unslash($_POST['username']) : '';
    $result = function_exists('hw_wisps_lookup_user')
        ? hw_wisps_lookup_user($query, get_current_user_id())
        : ['ok' => false, 'message' => __('Lookup unavailable.', 'default')];
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['message'] ?? __('Not found.', 'default'))], 404);
    }
    wp_send_json_success(['user' => $result['user']]);
});

add_action('wp_ajax_hw_wisps_transfer', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Log in required.', 'default')], 403);
    }
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $to_id = isset($_POST['to_user_id']) ? absint($_POST['to_user_id']) : 0;
    $amount = isset($_POST['amount']) ? absint($_POST['amount']) : 0;
    $accepted = !empty($_POST['tos_accepted']);
    if (!$accepted) {
        wp_send_json_error([
            'message' => __('Confirm that transfers are final before sending.', 'default'),
            'wallet' => hw_embers_wallet_summary($uid),
        ], 400);
    }
    $result = function_exists('hw_wisps_transfer')
        ? hw_wisps_transfer($uid, $to_id, $amount)
        : ['ok' => false, 'message' => __('Transfers unavailable.', 'default')];
    if (empty($result['ok'])) {
        wp_send_json_error([
            'message' => (string) ($result['message'] ?? __('Transfer failed.', 'default')),
            'wallet' => hw_embers_wallet_summary($uid),
        ], 400);
    }
    $to = get_userdata($to_id);
    $name = $to ? (string) ($to->display_name ?: $to->user_login) : __('member', 'default');
    wp_send_json_success([
        'message' => sprintf(
            /* translators: 1: amount, 2: recipient display name */
            __('Sent %1$d Wisps to %2$s.', 'default'),
            $amount,
            $name
        ),
        'wallet' => hw_embers_wallet_summary($uid),
        'transfer_id' => (string) ($result['transfer_id'] ?? ''),
    ]);
});

add_action('wp_ajax_hw_embers_transfer', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Log in required.', 'default')], 403);
    }
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $to_id = isset($_POST['to_user_id']) ? absint($_POST['to_user_id']) : 0;
    $amount = isset($_POST['amount']) ? absint($_POST['amount']) : 0;
    $accepted = !empty($_POST['tos_accepted']);
    if (!$accepted) {
        wp_send_json_error([
            'message' => __('Confirm that transfers are final before sending.', 'default'),
            'wallet' => hw_embers_wallet_summary($uid),
        ], 400);
    }
    $result = function_exists('hw_embers_peer_transfer')
        ? hw_embers_peer_transfer($uid, $to_id, $amount)
        : ['ok' => false, 'message' => __('Transfers unavailable.', 'default')];
    if (empty($result['ok'])) {
        wp_send_json_error([
            'message' => (string) ($result['message'] ?? __('Transfer failed.', 'default')),
            'wallet' => hw_embers_wallet_summary($uid),
            'split' => $result['split'] ?? null,
        ], 400);
    }
    $to = get_userdata($to_id);
    $name = $to ? (string) ($to->display_name ?: $to->user_login) : __('member', 'default');
    $credited = (int) (($result['split']['creator'] ?? $amount));
    wp_send_json_success([
        'message' => sprintf(
            /* translators: 1: amount credited, 2: recipient display name */
            __('Sent %1$d Embers to %2$s (after fee).', 'default'),
            $credited,
            $name
        ),
        'wallet' => hw_embers_wallet_summary($uid),
        'split' => $result['split'] ?? null,
        'transfer_id' => (string) ($result['transfer_id'] ?? ''),
    ]);
});

/** @deprecated Soft sink retained for BC; UI now uses peer transfers. */
add_action('wp_ajax_hw_embers_gift_hearth', static function () {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Log in required.', 'default')], 403);
    }
    check_ajax_referer('hw_story_nonce', 'nonce');
    wp_send_json_error([
        'message' => __('Hearth offerings have been replaced by member Wisp transfers.', 'default'),
        'wallet' => hw_embers_wallet_summary(get_current_user_id()),
    ], 410);
});

if (defined('WP_DEBUG') && WP_DEBUG && is_admin()) {
    add_action('wp_ajax_hw_embers_dev_grant', static function () {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Forbidden'], 403);
        }
        check_ajax_referer('hw_quest_board', 'nonce');
        $uid = isset($_POST['user_id']) ? absint($_POST['user_id']) : get_current_user_id();
        $amount = isset($_POST['amount']) ? absint($_POST['amount']) : 100;
        $result = hw_embers_grant($uid, $amount, 'dev_grant', 'emb_dev_' . $uid . '_' . time());
        if (empty($result['ok'])) {
            wp_send_json_error(['message' => 'Grant failed']);
        }
        wp_send_json_success(['wallet' => hw_embers_wallet_summary($uid)]);
    });
}
