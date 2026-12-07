<?php
/**
 * Embers ledger escrow + poster budgets (Jobs Board).
 *
 * Public currency: Embers (`HearthWriteEmbers.php`). Legacy helpers remain
 * as `hw_hearthcoin_*` aliases for Jobs Board escrow code (`hw_calling_*` tables).
 *
 * @see docs/quest-board-system.md
 * @see docs/monetization-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_HEARTHCOIN_DB_VERSION')) {
    define('HW_HEARTHCOIN_DB_VERSION', '1.0.0');
}

if (!defined('HW_HEARTHCOIN_CURRENCY')) {
    define('HW_HEARTHCOIN_CURRENCY', 'HCN');
}

if (!function_exists('hw_hearthcoin_enabled')) {
    function hw_hearthcoin_enabled() {
        return function_exists('hw_embers_enabled') ? hw_embers_enabled() : (bool) apply_filters('hw_hearthcoin_enabled', true);
    }
}

if (!function_exists('hw_hearthcoin_install_tables')) {
    function hw_hearthcoin_install_tables() {
        if (get_option('hw_hearthcoin_db_v') === HW_HEARTHCOIN_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $escrows = $wpdb->prefix . 'hw_hearthcoin_escrows';
        dbDelta("CREATE TABLE {$escrows} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            calling_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            poster_id BIGINT UNSIGNED NOT NULL,
            claimer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            amount INT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'held',
            idempotency_key VARCHAR(191) NOT NULL DEFAULT '',
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            settled_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_idempotency (idempotency_key),
            KEY idx_poster (poster_id, status),
            KEY idx_calling (calling_id),
            KEY idx_status (status)
        ) {$charset};");
        update_option('hw_hearthcoin_db_v', HW_HEARTHCOIN_DB_VERSION);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_hearthcoin_ledger_table')) {
    function hw_hearthcoin_ledger_table() {
        return function_exists('hw_monetization_table')
            ? hw_monetization_table('hw_ledger_entries')
            : $GLOBALS['wpdb']->prefix . 'hw_ledger_entries';
    }
}

if (!function_exists('hw_hearthcoin_poster_daily_cap')) {
    function hw_hearthcoin_poster_daily_cap($user_id = 0) {
        return max(0, (int) apply_filters('hw_calling_poster_daily_budget_cap', 500, absint($user_id)));
    }
}

if (!function_exists('hw_hearthcoin_poster_weekly_cap')) {
    function hw_hearthcoin_poster_weekly_cap($user_id = 0) {
        return max(0, (int) apply_filters('hw_calling_poster_weekly_budget_cap', 2000, absint($user_id)));
    }
}

if (!function_exists('hw_hearthcoin_listing_fee')) {
    function hw_hearthcoin_listing_fee($user_id = 0) {
        return max(0, (int) apply_filters('hw_calling_listing_fee_coins', 2, absint($user_id)));
    }
}

if (!function_exists('hw_hearthcoin_stake_min')) {
    function hw_hearthcoin_stake_min() {
        return max(1, (int) apply_filters('hw_calling_stake_min_coins', 5));
    }
}

if (!function_exists('hw_hearthcoin_stake_max')) {
    function hw_hearthcoin_stake_max() {
        return max(hw_hearthcoin_stake_min(), (int) apply_filters('hw_calling_stake_max_coins', 200));
    }
}

if (!function_exists('hw_hearthcoin_budget_period_key')) {
    function hw_hearthcoin_budget_period_key($period) {
        return $period === 'weekly' ? current_time('oW') : current_time('Y-m-d');
    }
}

if (!function_exists('hw_hearthcoin_budget_meta_key')) {
    function hw_hearthcoin_budget_meta_key($period) {
        return $period === 'weekly' ? 'hw_calling_budget_weekly' : 'hw_calling_budget_daily';
    }
}

if (!function_exists('hw_hearthcoin_poster_budget_spent')) {
    function hw_hearthcoin_poster_budget_spent($user_id, $period = 'daily') {
        $user_id = absint($user_id);
        $period = $period === 'weekly' ? 'weekly' : 'daily';
        if ($user_id <= 0) {
            return 0;
        }
        $raw = get_user_meta($user_id, hw_hearthcoin_budget_meta_key($period), true);
        if (!is_array($raw)) {
            return 0;
        }
        $key = hw_hearthcoin_budget_period_key($period);
        if (($raw['period_key'] ?? '') !== $key) {
            return 0;
        }
        return max(0, (int) ($raw['spent'] ?? 0));
    }
}

if (!function_exists('hw_hearthcoin_poster_budget_remaining')) {
    function hw_hearthcoin_poster_budget_remaining($user_id, $period = 'daily') {
        $user_id = absint($user_id);
        $period = $period === 'weekly' ? 'weekly' : 'daily';
        $cap = $period === 'weekly'
            ? hw_hearthcoin_poster_weekly_cap($user_id)
            : hw_hearthcoin_poster_daily_cap($user_id);
        return max(0, $cap - hw_hearthcoin_poster_budget_spent($user_id, $period));
    }
}

if (!function_exists('hw_hearthcoin_poster_budget_consume')) {
    /**
     * @return bool
     */
    function hw_hearthcoin_poster_budget_consume($user_id, $amount, $period = 'both') {
        $user_id = absint($user_id);
        $amount = max(0, (int) $amount);
        if ($user_id <= 0 || $amount <= 0) {
            return true;
        }
        $periods = $period === 'both' ? ['daily', 'weekly'] : [$period === 'weekly' ? 'weekly' : 'daily'];
        foreach ($periods as $p) {
            $remaining = hw_hearthcoin_poster_budget_remaining($user_id, $p);
            if ($amount > $remaining) {
                return false;
            }
        }
        foreach ($periods as $p) {
            $meta_key = hw_hearthcoin_budget_meta_key($p);
            $key = hw_hearthcoin_budget_period_key($p);
            $raw = get_user_meta($user_id, $meta_key, true);
            if (!is_array($raw) || ($raw['period_key'] ?? '') !== $key) {
                $raw = ['period_key' => $key, 'spent' => 0];
            }
            $raw['spent'] = max(0, (int) ($raw['spent'] ?? 0)) + $amount;
            update_user_meta($user_id, $meta_key, $raw);
        }
        return true;
    }
}

if (!function_exists('hw_hearthcoin_poster_budget_restore')) {
    function hw_hearthcoin_poster_budget_restore($user_id, $amount) {
        $user_id = absint($user_id);
        $amount = max(0, (int) $amount);
        if ($user_id <= 0 || $amount <= 0) {
            return;
        }
        foreach (['daily', 'weekly'] as $p) {
            $meta_key = hw_hearthcoin_budget_meta_key($p);
            $key = hw_hearthcoin_budget_period_key($p);
            $raw = get_user_meta($user_id, $meta_key, true);
            if (!is_array($raw) || ($raw['period_key'] ?? '') !== $key) {
                continue;
            }
            $raw['spent'] = max(0, (int) ($raw['spent'] ?? 0) - $amount);
            update_user_meta($user_id, $meta_key, $raw);
        }
    }
}

if (!function_exists('hw_hearthcoin_poster_budget_can_spend')) {
    function hw_hearthcoin_poster_budget_can_spend($user_id, $amount) {
        $amount = max(0, (int) $amount);
        return $amount <= hw_hearthcoin_poster_budget_remaining($user_id, 'daily')
            && $amount <= hw_hearthcoin_poster_budget_remaining($user_id, 'weekly');
    }
}

if (!function_exists('hw_hearthcoin_ledger_write')) {
    /**
     * @return array{ok:bool,duplicate:bool,entry_id:int,error:string}
     */
    function hw_hearthcoin_ledger_write($user_id, $entry_type, $amount, $ref = '', $meta = []) {
        if (function_exists('hw_embers_ledger_write')) {
            return hw_embers_ledger_write($user_id, $entry_type, $amount, $ref, $meta);
        }
        return ['ok' => false, 'duplicate' => false, 'entry_id' => 0, 'error' => 'ledger_unavailable'];
    }
}

if (!function_exists('hw_hearthcoin_balance')) {
    function hw_hearthcoin_balance($user_id = 0) {
        return function_exists('hw_embers_balance') ? hw_embers_balance($user_id) : 0;
    }
}

if (!function_exists('hw_hearthcoin_grant')) {
    /**
     * @return array{ok:bool,balance:int,duplicate:bool}
     */
    function hw_hearthcoin_grant($user_id, $amount, $reason = 'grant', $ref = '') {
        if (function_exists('hw_embers_grant')) {
            $r = hw_embers_grant($user_id, $amount, $reason, $ref);
            return [
                'ok' => !empty($r['ok']),
                'balance' => (int) ($r['balance'] ?? 0),
                'duplicate' => !empty($r['duplicate']),
            ];
        }
        return ['ok' => false, 'balance' => 0, 'duplicate' => false];
    }
}

if (!function_exists('hw_hearthcoin_can_debit')) {
    function hw_hearthcoin_can_debit($user_id, $amount) {
        return function_exists('hw_embers_can_debit') ? hw_embers_can_debit($user_id, $amount) : false;
    }
}

if (!function_exists('hw_hearthcoin_jobs_payout_split')) {
    /**
     * Split a Jobs Board stake into worker credit + platform fee (default 15%).
     *
     * @return array{creator:int,platform:int,gross:int,bps:int}
     */
    function hw_hearthcoin_jobs_payout_split($gross) {
        $bps = function_exists('hw_monetization_fee_bps_jobs') ? hw_monetization_fee_bps_jobs() : 1500;
        if (function_exists('hw_monetization_split_amount')) {
            return hw_monetization_split_amount((int) $gross, $bps);
        }
        $gross = max(0, (int) $gross);
        $platform = (int) floor(($gross * $bps) / 10000);
        return [
            'creator' => $gross - $platform,
            'platform' => $platform,
            'gross' => $gross,
            'bps' => $bps,
        ];
    }
}

if (!function_exists('hw_hearthcoin_jobs_credit_payout')) {
    /**
     * Credit worker 85% + platform 15% for a released Jobs stake slot/amount.
     *
     * @param array<string,mixed> $meta
     * @return array{ok:bool,message:string,split:array{creator:int,platform:int,gross:int,bps:int}}
     */
    function hw_hearthcoin_jobs_credit_payout($claimer_id, $gross, $ref_base, array $meta = []) {
        $claimer_id = absint($claimer_id);
        $gross = max(0, (int) $gross);
        $split = hw_hearthcoin_jobs_payout_split($gross);
        $empty = ['ok' => false, 'message' => __('Release failed.', 'default'), 'split' => $split];
        if ($claimer_id <= 0 || $gross <= 0) {
            $empty['message'] = __('Invalid release.', 'default');
            return $empty;
        }

        $creator = (int) $split['creator'];
        $platform = (int) $split['platform'];
        $meta = array_merge($meta, [
            'stream' => 'jobs',
            'fee_bps' => (int) $split['bps'],
            'gross' => $gross,
        ]);

        if ($creator > 0) {
            $credit = hw_hearthcoin_ledger_write($claimer_id, 'escrow_release', $creator, $ref_base, $meta);
            if (empty($credit['ok'])) {
                return $empty;
            }
        }

        if ($platform > 0 && function_exists('hw_ledger_write')) {
            $plat_id = function_exists('hw_monetization_platform_account_id')
                ? hw_monetization_platform_account_id()
                : 0;
            $fee = hw_ledger_write([
                'account_type' => 'platform',
                'account_id' => $plat_id,
                'entry_type' => 'platform_fee',
                'amount' => $platform,
                'currency' => defined('HW_EMBERS_CURRENCY') ? HW_EMBERS_CURRENCY : 'EMB',
                'key' => $ref_base . '_platform_fee',
                'meta' => array_merge($meta, ['hard' => true]),
            ]);
            if (empty($fee['ok'])) {
                return ['ok' => false, 'message' => __('Platform fee failed.', 'default'), 'split' => $split];
            }
        }

        return ['ok' => true, 'message' => '', 'split' => $split];
    }
}

if (!function_exists('hw_hearthcoin_escrow_hold')) {
    /**
     * Lock stake from poster for a calling. Consumes poster budget.
     *
     * @return array{ok:bool,escrow_id:int,message:string}
     */
    function hw_hearthcoin_escrow_hold($poster_id, $calling_id, $amount, $idempotency_key = '') {
        global $wpdb;
        $poster_id = absint($poster_id);
        $calling_id = absint($calling_id);
        $amount = max(0, (int) $amount);
        if ($poster_id <= 0 || $amount <= 0) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Invalid escrow request.', 'default')];
        }
        if ($amount < hw_hearthcoin_stake_min() || $amount > hw_hearthcoin_stake_max()) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Stake is outside allowed limits.', 'default')];
        }
        if (!hw_hearthcoin_poster_budget_can_spend($poster_id, $amount)) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Reward budget exceeded for this period.', 'default')];
        }
        if (!hw_hearthcoin_can_debit($poster_id, $amount)) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Insufficient Embers.', 'default')];
        }
        $fee = hw_hearthcoin_listing_fee($poster_id);
        $total_debit = $amount + $fee;
        if (!hw_hearthcoin_can_debit($poster_id, $total_debit)) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Insufficient Embers (including listing fee).', 'default')];
        }
        if (!hw_hearthcoin_poster_budget_consume($poster_id, $amount)) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Could not reserve reward budget.', 'default')];
        }

        $idempotency_key = $idempotency_key !== ''
            ? sanitize_text_field($idempotency_key)
            : 'escrow_hold_' . $calling_id . '_' . $poster_id . '_' . wp_generate_password(8, false);

        $tbl = $wpdb->prefix . 'hw_hearthcoin_escrows';
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE idempotency_key=%s LIMIT 1",
            $tbl,
            $idempotency_key
        ));
        if ($existing > 0) {
            return ['ok' => true, 'escrow_id' => $existing, 'message' => ''];
        }

        $hold_ref = $idempotency_key . '_hold';
        $hold = hw_hearthcoin_ledger_write($poster_id, 'escrow_hold', $amount, $hold_ref, [
            'calling_id' => $calling_id,
        ]);
        if (empty($hold['ok'])) {
            hw_hearthcoin_poster_budget_restore($poster_id, $amount);
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Escrow hold failed.', 'default')];
        }
        if ($fee > 0) {
            hw_hearthcoin_ledger_write($poster_id, 'listing_fee', $fee, $idempotency_key . '_fee', [
                'calling_id' => $calling_id,
            ]);
        }

        $wpdb->insert(
            $tbl,
            [
                'calling_id' => $calling_id,
                'poster_id' => $poster_id,
                'claimer_id' => 0,
                'amount' => $amount,
                'status' => 'held',
                'idempotency_key' => $idempotency_key,
                'meta_json' => wp_json_encode(['listing_fee' => $fee]),
                'created_at' => current_time('mysql'),
                'settled_at' => null,
            ],
            ['%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s']
        );
        $escrow_id = (int) $wpdb->insert_id;
        if ($escrow_id <= 0) {
            hw_hearthcoin_poster_budget_restore($poster_id, $amount);
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Escrow record failed.', 'default')];
        }
        return ['ok' => true, 'escrow_id' => $escrow_id, 'message' => ''];
    }
}

if (!function_exists('hw_hearthcoin_escrow_get')) {
    function hw_hearthcoin_escrow_get($escrow_id) {
        global $wpdb;
        $escrow_id = absint($escrow_id);
        if ($escrow_id <= 0) {
            return null;
        }
        $tbl = $wpdb->prefix . 'hw_hearthcoin_escrows';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $tbl, $escrow_id), ARRAY_A);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_hearthcoin_escrow_release')) {
    /**
     * @return array{ok:bool,message:string}
     */
    function hw_hearthcoin_escrow_release($escrow_id, $claimer_id) {
        global $wpdb;
        $escrow_id = absint($escrow_id);
        $claimer_id = absint($claimer_id);
        $row = hw_hearthcoin_escrow_get($escrow_id);
        if (!$row || ($row['status'] ?? '') !== 'held') {
            return ['ok' => false, 'message' => __('Escrow not available.', 'default')];
        }
        $amount = (int) ($row['amount'] ?? 0);
        $poster_id = (int) ($row['poster_id'] ?? 0);
        if ($claimer_id <= 0 || $amount <= 0) {
            return ['ok' => false, 'message' => __('Invalid release.', 'default')];
        }
        $ref = 'escrow_release_' . $escrow_id . '_' . $claimer_id;
        $payout = hw_hearthcoin_jobs_credit_payout($claimer_id, $amount, $ref, [
            'escrow_id' => $escrow_id,
            'poster_id' => $poster_id,
        ]);
        if (empty($payout['ok'])) {
            return ['ok' => false, 'message' => (string) ($payout['message'] ?? __('Release failed.', 'default'))];
        }
        $tbl = $wpdb->prefix . 'hw_hearthcoin_escrows';
        $wpdb->update(
            $tbl,
            [
                'status' => 'released',
                'claimer_id' => $claimer_id,
                'settled_at' => current_time('mysql'),
                'meta_json' => wp_json_encode(array_merge(hw_hearthcoin_escrow_meta($row), [
                    'payout_split' => $payout['split'] ?? [],
                ])),
            ],
            ['id' => $escrow_id],
            ['%s', '%d', '%s', '%s'],
            ['%d']
        );
        return ['ok' => true, 'message' => ''];
    }
}

if (!function_exists('hw_hearthcoin_escrow_refund')) {
    /**
     * @return array{ok:bool,message:string}
     */
    function hw_hearthcoin_escrow_refund($escrow_id) {
        global $wpdb;
        $escrow_id = absint($escrow_id);
        $row = hw_hearthcoin_escrow_get($escrow_id);
        if (!$row || ($row['status'] ?? '') !== 'held') {
            return ['ok' => false, 'message' => __('Escrow not refundable.', 'default')];
        }
        $amount = (int) ($row['amount'] ?? 0);
        $poster_id = (int) ($row['poster_id'] ?? 0);
        if ($poster_id <= 0 || $amount <= 0) {
            return ['ok' => false, 'message' => __('Invalid refund.', 'default')];
        }
        $ref = 'escrow_refund_' . $escrow_id;
        $credit = hw_hearthcoin_ledger_write($poster_id, 'escrow_refund', $amount, $ref, [
            'escrow_id' => $escrow_id,
        ]);
        if (empty($credit['ok'])) {
            return ['ok' => false, 'message' => __('Refund failed.', 'default')];
        }
        hw_hearthcoin_poster_budget_restore($poster_id, $amount);
        $tbl = $wpdb->prefix . 'hw_hearthcoin_escrows';
        $wpdb->update(
            $tbl,
            [
                'status' => 'refunded',
                'settled_at' => current_time('mysql'),
            ],
            ['id' => $escrow_id],
            ['%s', '%s'],
            ['%d']
        );
        return ['ok' => true, 'message' => ''];
    }
}

if (!function_exists('hw_hearthcoin_escrow_hold_pool')) {
    /**
     * Hold per_slot * slots for a multi-claimer job. Listing fee charged once.
     *
     * @return array{ok:bool,escrow_id:int,message:string}
     */
    function hw_hearthcoin_escrow_hold_pool($poster_id, $calling_id, $per_slot, $slots, $idempotency_key = '') {
        $poster_id = absint($poster_id);
        $calling_id = absint($calling_id);
        $per_slot = max(0, (int) $per_slot);
        $slots = max(1, min(10, (int) $slots));
        $total = $per_slot * $slots;
        $max_pool = hw_hearthcoin_stake_max() * $slots;
        if ($per_slot < hw_hearthcoin_stake_min() || $per_slot > hw_hearthcoin_stake_max()) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Per-person reward is outside allowed limits.', 'default')];
        }
        if ($total <= 0 || $total > $max_pool) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Total stake pool is invalid.', 'default')];
        }

        // Temporarily widen max for pool hold by filtering stake max check via internal path.
        $hold = hw_hearthcoin_escrow_hold_internal($poster_id, $calling_id, $total, $idempotency_key, [
            'per_slot' => $per_slot,
            'slots' => $slots,
            'released_slots' => 0,
            'refunded_slots' => 0,
            'pool' => 1,
        ]);
        return $hold;
    }
}

if (!function_exists('hw_hearthcoin_escrow_hold_internal')) {
    /**
     * @param array<string,mixed> $meta
     * @return array{ok:bool,escrow_id:int,message:string}
     */
    function hw_hearthcoin_escrow_hold_internal($poster_id, $calling_id, $amount, $idempotency_key = '', array $meta = []) {
        global $wpdb;
        $poster_id = absint($poster_id);
        $calling_id = absint($calling_id);
        $amount = max(0, (int) $amount);
        if ($poster_id <= 0 || $amount <= 0) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Invalid escrow request.', 'default')];
        }
        if (!hw_hearthcoin_poster_budget_can_spend($poster_id, $amount)) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Reward budget exceeded for this period.', 'default')];
        }
        $fee = hw_hearthcoin_listing_fee($poster_id);
        $total_debit = $amount + $fee;
        if (!hw_hearthcoin_can_debit($poster_id, $total_debit)) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Insufficient Embers (including listing fee).', 'default')];
        }
        if (!hw_hearthcoin_poster_budget_consume($poster_id, $amount)) {
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Could not reserve reward budget.', 'default')];
        }

        $idempotency_key = $idempotency_key !== ''
            ? sanitize_text_field($idempotency_key)
            : 'escrow_hold_' . $calling_id . '_' . $poster_id . '_' . wp_generate_password(8, false);

        $tbl = $wpdb->prefix . 'hw_hearthcoin_escrows';
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE idempotency_key=%s LIMIT 1",
            $tbl,
            $idempotency_key
        ));
        if ($existing > 0) {
            return ['ok' => true, 'escrow_id' => $existing, 'message' => ''];
        }

        $hold_ref = $idempotency_key . '_hold';
        $hold = hw_hearthcoin_ledger_write($poster_id, 'escrow_hold', $amount, $hold_ref, [
            'calling_id' => $calling_id,
        ]);
        if (empty($hold['ok'])) {
            hw_hearthcoin_poster_budget_restore($poster_id, $amount);
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Escrow hold failed.', 'default')];
        }
        if ($fee > 0) {
            hw_hearthcoin_ledger_write($poster_id, 'listing_fee', $fee, $idempotency_key . '_fee', [
                'calling_id' => $calling_id,
            ]);
        }

        $meta = array_merge(['listing_fee' => $fee], $meta);
        $wpdb->insert(
            $tbl,
            [
                'calling_id' => $calling_id,
                'poster_id' => $poster_id,
                'claimer_id' => 0,
                'amount' => $amount,
                'status' => 'held',
                'idempotency_key' => $idempotency_key,
                'meta_json' => wp_json_encode($meta),
                'created_at' => current_time('mysql'),
                'settled_at' => null,
            ],
            ['%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s']
        );
        $escrow_id = (int) $wpdb->insert_id;
        if ($escrow_id <= 0) {
            hw_hearthcoin_poster_budget_restore($poster_id, $amount);
            return ['ok' => false, 'escrow_id' => 0, 'message' => __('Escrow record failed.', 'default')];
        }
        return ['ok' => true, 'escrow_id' => $escrow_id, 'message' => ''];
    }
}

if (!function_exists('hw_hearthcoin_escrow_meta')) {
    /**
     * @return array<string,mixed>
     */
    function hw_hearthcoin_escrow_meta(array $row) {
        $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
        return is_array($meta) ? $meta : [];
    }
}

if (!function_exists('hw_hearthcoin_escrow_row_remaining')) {
    /**
     * Embers still held on one escrow row.
     *
     * `amount` is the original pool. A pool that has released or refunded
     * slots keeps `status = held` until the last slot settles, so the
     * remainder is the unsettled slots. A pool with no per-slot math is
     * the full amount only while nothing has settled; a partial that cannot
     * be split is 0 rather than a guessed number.
     *
     * @param array<string,mixed> $row
     */
    function hw_hearthcoin_escrow_row_remaining(array $row) {
        $amount = max(0, (int) ($row['amount'] ?? 0));
        $meta = isset($row['meta']) && is_array($row['meta'])
            ? $row['meta']
            : hw_hearthcoin_escrow_meta($row);
        if (empty($meta['pool'])) {
            return $amount;
        }
        $per_slot = max(0, (int) ($meta['per_slot'] ?? 0));
        $slots = max(0, (int) ($meta['slots'] ?? 0));
        $released = max(0, (int) ($meta['released_slots'] ?? 0));
        $refunded = max(0, (int) ($meta['refunded_slots'] ?? 0));
        if ($per_slot <= 0 || $slots <= 0) {
            if ($released === 0 && $refunded === 0) {
                return $amount;
            }
            return 0;
        }
        $open = max(0, $slots - $released - $refunded);
        return $per_slot * $open;
    }
}

if (!function_exists('hw_hearthcoin_escrow_held_summary')) {
    /**
     * Hard Embers still held for this poster, and how many jobs they sit on.
     *
     * Read-only. Counts a held escrow only when its ledger hold is still
     * currency EMB / account embers. Pre-cutover stakes re-labeled as Wisps
     * are not Embers. Listing fees are spent and are not included. One pool
     * is one job.
     *
     * @return array{amount:int,jobs:int}
     */
    function hw_hearthcoin_escrow_held_summary($user_id = 0) {
        global $wpdb;
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        $empty = ['amount' => 0, 'jobs' => 0];
        if ($user_id <= 0) {
            return $empty;
        }
        $escrows = $wpdb->prefix . 'hw_hearthcoin_escrows';
        $ledger = function_exists('hw_hearthcoin_ledger_table')
            ? hw_hearthcoin_ledger_table()
            : $wpdb->prefix . 'hw_ledger_entries';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $escrows)) !== $escrows) {
            return $empty;
        }
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ledger)) !== $ledger) {
            return $empty;
        }
        $currency = defined('HW_EMBERS_CURRENCY') ? HW_EMBERS_CURRENCY : 'EMB';
        $account = defined('HW_EMBERS_ACCOUNT') ? HW_EMBERS_ACCOUNT : 'embers';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT e.amount, e.meta_json
             FROM %i e
             INNER JOIN %i l
               ON l.idempotency_key = CONCAT(e.idempotency_key, %s)
              AND l.entry_type = %s
              AND l.account_id = e.poster_id
              AND l.currency = %s
              AND l.account_type = %s
             WHERE e.poster_id = %d
               AND e.status = %s
               AND e.idempotency_key <> ''",
            $escrows,
            $ledger,
            '_hold',
            'escrow_hold',
            $currency,
            $account,
            $user_id,
            'held'
        ), ARRAY_A);
        if (!is_array($rows)) {
            return $empty;
        }
        $amount = 0;
        $jobs = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $remaining = hw_hearthcoin_escrow_row_remaining($row);
            if ($remaining <= 0) {
                continue;
            }
            $amount += $remaining;
            $jobs++;
        }
        return ['amount' => $amount, 'jobs' => $jobs];
    }
}

if (!function_exists('hw_hearthcoin_escrow_release_slot')) {
    /**
     * Release one slot from a pool escrow (or full release for legacy single-slot).
     *
     * @return array{ok:bool,message:string}
     */
    function hw_hearthcoin_escrow_release_slot($escrow_id, $claimer_id) {
        global $wpdb;
        $escrow_id = absint($escrow_id);
        $claimer_id = absint($claimer_id);
        $row = hw_hearthcoin_escrow_get($escrow_id);
        if (!$row || ($row['status'] ?? '') !== 'held') {
            return ['ok' => false, 'message' => __('Escrow not available.', 'default')];
        }
        $meta = hw_hearthcoin_escrow_meta($row);
        $is_pool = !empty($meta['pool']);
        if (!$is_pool) {
            return hw_hearthcoin_escrow_release($escrow_id, $claimer_id);
        }

        $per_slot = max(0, (int) ($meta['per_slot'] ?? 0));
        $slots = max(1, (int) ($meta['slots'] ?? 1));
        $released = max(0, (int) ($meta['released_slots'] ?? 0));
        $refunded = max(0, (int) ($meta['refunded_slots'] ?? 0));
        if ($per_slot <= 0 || ($released + $refunded) >= $slots) {
            return ['ok' => false, 'message' => __('No escrow slots remaining.', 'default')];
        }

        $ref = 'escrow_release_' . $escrow_id . '_slot_' . ($released + 1) . '_' . $claimer_id;
        $payout = hw_hearthcoin_jobs_credit_payout($claimer_id, $per_slot, $ref, [
            'escrow_id' => $escrow_id,
            'poster_id' => (int) ($row['poster_id'] ?? 0),
            'slot' => $released + 1,
        ]);
        if (empty($payout['ok'])) {
            return ['ok' => false, 'message' => (string) ($payout['message'] ?? __('Release failed.', 'default'))];
        }

        $meta['released_slots'] = $released + 1;
        $meta['payout_split'] = $payout['split'] ?? [];
        $done = ((int) $meta['released_slots'] + $refunded) >= $slots;
        $tbl = $wpdb->prefix . 'hw_hearthcoin_escrows';
        $wpdb->update(
            $tbl,
            [
                'meta_json' => wp_json_encode($meta),
                'claimer_id' => $claimer_id,
                'status' => $done ? 'released' : 'held',
                'settled_at' => $done ? current_time('mysql') : null,
            ],
            ['id' => $escrow_id],
            ['%s', '%d', '%s', '%s'],
            ['%d']
        );
        return ['ok' => true, 'message' => ''];
    }
}

if (!function_exists('hw_hearthcoin_escrow_refund_slot')) {
    /**
     * Refund one slot back to poster (reject / unused).
     *
     * @return array{ok:bool,message:string}
     */
    function hw_hearthcoin_escrow_refund_slot($escrow_id) {
        global $wpdb;
        $escrow_id = absint($escrow_id);
        $row = hw_hearthcoin_escrow_get($escrow_id);
        if (!$row || ($row['status'] ?? '') !== 'held') {
            return ['ok' => false, 'message' => __('Escrow not refundable.', 'default')];
        }
        $meta = hw_hearthcoin_escrow_meta($row);
        $is_pool = !empty($meta['pool']);
        if (!$is_pool) {
            return hw_hearthcoin_escrow_refund($escrow_id);
        }

        $per_slot = max(0, (int) ($meta['per_slot'] ?? 0));
        $slots = max(1, (int) ($meta['slots'] ?? 1));
        $released = max(0, (int) ($meta['released_slots'] ?? 0));
        $refunded = max(0, (int) ($meta['refunded_slots'] ?? 0));
        if ($per_slot <= 0 || ($released + $refunded) >= $slots) {
            return ['ok' => false, 'message' => __('No escrow slots remaining.', 'default')];
        }

        $poster_id = (int) ($row['poster_id'] ?? 0);
        $ref = 'escrow_refund_' . $escrow_id . '_slot_' . ($refunded + 1);
        $credit = hw_hearthcoin_ledger_write($poster_id, 'escrow_refund', $per_slot, $ref, [
            'escrow_id' => $escrow_id,
        ]);
        if (empty($credit['ok'])) {
            return ['ok' => false, 'message' => __('Refund failed.', 'default')];
        }
        hw_hearthcoin_poster_budget_restore($poster_id, $per_slot);

        $meta['refunded_slots'] = $refunded + 1;
        $done = ($released + (int) $meta['refunded_slots']) >= $slots;
        $tbl = $wpdb->prefix . 'hw_hearthcoin_escrows';
        $wpdb->update(
            $tbl,
            [
                'meta_json' => wp_json_encode($meta),
                'status' => $done ? 'refunded' : 'held',
                'settled_at' => $done ? current_time('mysql') : null,
            ],
            ['id' => $escrow_id],
            ['%s', '%s', '%s'],
            ['%d']
        );
        return ['ok' => true, 'message' => ''];
    }
}

if (!function_exists('hw_hearthcoin_escrow_refund_remaining_slots')) {
    /**
     * Refund unused pool slots back to the poster.
     *
     * Keeps `$keep_held` slots reserved for active claims that must still settle.
     * Never refunds slots already released to claimers.
     *
     * @return array{ok:bool,message:string,refunded?:int}
     */
    function hw_hearthcoin_escrow_refund_remaining_slots($escrow_id, $keep_held = 0) {
        $escrow_id = absint($escrow_id);
        $keep_held = max(0, (int) $keep_held);
        $row = hw_hearthcoin_escrow_get($escrow_id);
        if (!$row) {
            return ['ok' => false, 'message' => __('Escrow not found.', 'default')];
        }
        if (($row['status'] ?? '') !== 'held') {
            return ['ok' => true, 'message' => '', 'refunded' => 0];
        }

        $meta = hw_hearthcoin_escrow_meta($row);
        if (empty($meta['pool'])) {
            if ($keep_held > 0) {
                return ['ok' => true, 'message' => '', 'refunded' => 0];
            }
            $full = hw_hearthcoin_escrow_refund($escrow_id);
            if (empty($full['ok'])) {
                return $full;
            }
            return ['ok' => true, 'message' => '', 'refunded' => 1];
        }

        $slots = max(1, (int) ($meta['slots'] ?? 1));
        $released = max(0, (int) ($meta['released_slots'] ?? 0));
        $refunded = max(0, (int) ($meta['refunded_slots'] ?? 0));
        $still_held = max(0, $slots - $released - $refunded);
        $to_refund = max(0, $still_held - $keep_held);
        $done = 0;
        for ($i = 0; $i < $to_refund; $i++) {
            $one = hw_hearthcoin_escrow_refund_slot($escrow_id);
            if (empty($one['ok'])) {
                return [
                    'ok' => false,
                    'message' => $one['message'] ?? __('Partial refund failed.', 'default'),
                    'refunded' => $done,
                ];
            }
            $done++;
        }
        return ['ok' => true, 'message' => '', 'refunded' => $done];
    }
}

if (!function_exists('hw_hearthcoin_wallet_summary')) {
    /**
     * @return array<string,mixed>
     */
    function hw_hearthcoin_wallet_summary($user_id = 0) {
        if (function_exists('hw_embers_wallet_summary')) {
            return hw_embers_wallet_summary($user_id);
        }
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        return [
            'enabled' => hw_hearthcoin_enabled(),
            'balance' => hw_hearthcoin_balance($user_id),
            'budget_daily' => [
                'cap' => hw_hearthcoin_poster_daily_cap($user_id),
                'spent' => hw_hearthcoin_poster_budget_spent($user_id, 'daily'),
                'remaining' => hw_hearthcoin_poster_budget_remaining($user_id, 'daily'),
            ],
            'budget_weekly' => [
                'cap' => hw_hearthcoin_poster_weekly_cap($user_id),
                'spent' => hw_hearthcoin_poster_budget_spent($user_id, 'weekly'),
                'remaining' => hw_hearthcoin_poster_budget_remaining($user_id, 'weekly'),
            ],
            'stake_min' => hw_hearthcoin_stake_min(),
            'stake_max' => hw_hearthcoin_stake_max(),
            'listing_fee' => hw_hearthcoin_listing_fee($user_id),
        ];
    }
}
