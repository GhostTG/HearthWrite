<?php
/**
 * Split module from HearthWriteEmbers.php:
 * - Account spending freeze & dispute deficit debt tracking (MONETIZATION-SPEC §6.7)
 * - FIFO unspent purchased Ember calculation & 14-day self-serve unspent pack refund
 * - SQL-paginated, filterable wallet ledger queries & CSV statement export
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/* -------------------------------------------------------------------------
 * Spending freeze & deficit debt (chargebacks / refund shortfalls)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_embers_user_is_frozen')) {
    /**
     * @param int $user_id
     * @return bool
     */
    function hw_embers_user_is_frozen($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('get_user_meta')) {
            return false;
        }
        return (string) get_user_meta($user_id, 'hw_embers_frozen', true) === '1';
    }
}

if (!function_exists('hw_embers_user_freeze')) {
    /**
     * Freeze Ember spends, peer gifts, top-ups, and payouts pending dispute review.
     *
     * @param int                 $user_id
     * @param string              $reason
     * @param array<string,mixed> $context
     * @return void
     */
    function hw_embers_user_freeze($user_id, $reason = 'stripe_dispute', array $context = []) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('update_user_meta')) {
            return;
        }
        update_user_meta($user_id, 'hw_embers_frozen', '1');
        update_user_meta($user_id, 'hw_embers_freeze_reason', sanitize_key((string) $reason));
        update_user_meta($user_id, 'hw_embers_freeze_at', function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'));
        if ($context !== []) {
            update_user_meta($user_id, 'hw_embers_freeze_context', $context);
        }
        if (function_exists('do_action')) {
            do_action('hw_embers_account_frozen', $user_id, $reason, $context);
        }
    }
}

if (!function_exists('hw_embers_user_unfreeze')) {
    /**
     * @param int $user_id
     * @return void
     */
    function hw_embers_user_unfreeze($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('delete_user_meta')) {
            return;
        }
        delete_user_meta($user_id, 'hw_embers_frozen');
        delete_user_meta($user_id, 'hw_embers_freeze_reason');
        delete_user_meta($user_id, 'hw_embers_freeze_at');
        delete_user_meta($user_id, 'hw_embers_freeze_context');
    }
}

if (!function_exists('hw_embers_user_debt')) {
    /**
     * Deficit debt (Embers) owed by a buyer after a dispute/refund on already-spent Embers.
     *
     * @param int $user_id
     * @return int
     */
    function hw_embers_user_debt($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('get_user_meta')) {
            return 0;
        }
        return absint(get_user_meta($user_id, 'hw_embers_deficit_debt', true));
    }
}

if (!function_exists('hw_embers_record_deficit_debt')) {
    /**
     * Idempotently record chargeback/refund shortfall debt on a buyer account.
     *
     * @param int                 $user_id
     * @param int                 $shortfall_embers
     * @param string              $ref
     * @param array<string,mixed> $meta
     * @return int New total debt in Embers.
     */
    function hw_embers_record_deficit_debt($user_id, $shortfall_embers, $ref, array $meta = []) {
        $user_id = absint($user_id);
        $shortfall_embers = max(0, (int) $shortfall_embers);
        $ref = sanitize_text_field((string) $ref);
        if ($user_id <= 0 || $shortfall_embers <= 0 || $ref === '' || !function_exists('get_user_meta')) {
            return hw_embers_user_debt($user_id);
        }
        $seen = get_user_meta($user_id, 'hw_embers_deficit_refs', true);
        if (!is_array($seen)) {
            $seen = [];
        }
        if (isset($seen[$ref])) {
            return hw_embers_user_debt($user_id);
        }
        $total = hw_embers_user_debt($user_id) + $shortfall_embers;
        $seen[$ref] = [
            'embers' => $shortfall_embers,
            'at' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'meta' => $meta,
        ];
        update_user_meta($user_id, 'hw_embers_deficit_debt', $total);
        update_user_meta($user_id, 'hw_embers_deficit_refs', $seen);
        return $total;
    }
}

/* -------------------------------------------------------------------------
 * FIFO unspent purchase calculation & 14-day self-serve unspent pack refund
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_embers_refund_window_days')) {
    /** @return int */
    function hw_embers_refund_window_days() {
        return max(1, (int) apply_filters('hw_embers_refund_window_days', 14));
    }
}

if (!function_exists('hw_embers_compute_unspent_for_purchase')) {
    /**
     * Pure FIFO calculation of remaining unspent purchased Embers for a specific
     * purchase ledger row, given the user's chronological hard-Ember rows.
     *
     * Spends count first-in, first-out against the oldest purchased top-up (MONETIZATION-SPEC §6.7).
     * Creator payouts (`entry_type = 'payout'` or `spend` with `meta.reason = 'payout'`) draw from
     * creator earnings and do not consume purchased packs.
     *
     * @param array<string,mixed>            $purchase_row
     * @param array<int,array<string,mixed>> $user_ledger_rows
     * @return int
     */
    function hw_embers_compute_unspent_for_purchase(array $purchase_row, array $user_ledger_rows) {
        $target_id = absint($purchase_row['id'] ?? 0);
        if ($target_id <= 0) {
            return 0;
        }
        $rows = $user_ledger_rows;
        usort($rows, static function ($a, $b) {
            return absint($a['id'] ?? 0) <=> absint($b['id'] ?? 0);
        });

        $lots = [];
        $prior_reversals_by_id = [];
        $prior_reversals_by_pi = [];
        $total_spends = 0;

        foreach ($rows as $row) {
            $id = absint($row['id'] ?? 0);
            $type = sanitize_key((string) ($row['entry_type'] ?? ''));
            $amt = max(0, (int) ($row['amount_cents'] ?? 0));
            if ($amt <= 0) {
                continue;
            }
            $meta = [];
            if (!empty($row['meta_json']) && is_string($row['meta_json'])) {
                $decoded = json_decode($row['meta_json'], true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }
            $reason = sanitize_key((string) ($meta['reason'] ?? ''));

            if (in_array($type, ['purchase', 'stripe_credit', 'webhook_credit'], true)) {
                $source = sanitize_key((string) ($meta['source'] ?? ''));
                if (strpos($source, 'stipend') !== false) {
                    continue;
                }
                $pi = sanitize_text_field((string) ($meta['payment_intent'] ?? ''));
                if ($pi === '' && strpos((string) ($row['idempotency_key'] ?? ''), 'stripe:pi:') === 0) {
                    $pi = substr((string) $row['idempotency_key'], strlen('stripe:pi:'));
                }
                $lots[$id] = [
                    'id' => $id,
                    'amount' => $amt,
                    'remaining' => $amt,
                    'pi' => $pi,
                ];
                continue;
            }

            if (in_array($type, ['pack_refund', 'refund_clawback', 'dispute_clawback'], true)) {
                $pid = absint($meta['purchase_entry_id'] ?? 0);
                $pi = sanitize_text_field((string) ($meta['payment_intent'] ?? ''));
                if ($pid > 0) {
                    $prior_reversals_by_id[$pid] = ($prior_reversals_by_id[$pid] ?? 0) + $amt;
                } elseif ($pi !== '') {
                    $prior_reversals_by_pi[$pi] = ($prior_reversals_by_pi[$pi] ?? 0) + $amt;
                }
                continue;
            }

            if ($type === 'grant' && $reason === 'pack_refund_reverse') {
                $pid = absint($meta['purchase_entry_id'] ?? 0);
                $pi = sanitize_text_field((string) ($meta['payment_intent'] ?? ''));
                if ($pid > 0) {
                    $prior_reversals_by_id[$pid] = max(0, ($prior_reversals_by_id[$pid] ?? 0) - $amt);
                } elseif ($pi !== '') {
                    $prior_reversals_by_pi[$pi] = max(0, ($prior_reversals_by_pi[$pi] ?? 0) - $amt);
                }
                continue;
            }

            if ($type === 'payout' || ($type === 'spend' && $reason === 'payout')) {
                continue;
            }

            if (in_array($type, ['spend', 'tip', 'peer_send', 'escrow_hold', 'listing_fee'], true)) {
                $total_spends += $amt;
            } elseif ($type === 'escrow_refund') {
                $total_spends = max(0, $total_spends - $amt);
            }
        }

        if (!isset($lots[$target_id])) {
            return 0;
        }

        $spends_left = $total_spends;
        foreach ($lots as $id => &$lot) {
            $rev = (int) ($prior_reversals_by_id[$id] ?? 0);
            if ($rev === 0 && $lot['pi'] !== '' && !empty($prior_reversals_by_pi[$lot['pi']])) {
                $rev = (int) $prior_reversals_by_pi[$lot['pi']];
            }
            $lot['remaining'] = max(0, $lot['remaining'] - $rev);
            if ($spends_left > 0 && $lot['remaining'] > 0) {
                $consumed = min($lot['remaining'], $spends_left);
                $lot['remaining'] -= $consumed;
                $spends_left -= $consumed;
            }
        }
        unset($lot);

        return max(0, (int) $lots[$target_id]['remaining']);
    }
}

if (!function_exists('hw_embers_user_hard_ledger_rows')) {
    /**
     * Fetch all hard-Ember ledger rows for a user in chronological order.
     *
     * @param int $user_id
     * @return list<array<string,mixed>>
     */
    function hw_embers_user_hard_ledger_rows($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0 || !is_object($wpdb)) {
            return [];
        }
        $tbl = hw_embers_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return [];
        }
        $hard_sql = function_exists('hw_ledger_hard_ember_sql')
            ? hw_ledger_hard_ember_sql()
            : "(entry_type IN ('purchase','webhook_credit','stripe_credit','premium_stipend') OR meta_json LIKE '%\"hard\":true%' OR meta_json LIKE '%\"hard\": true%')";
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $hard_sql is static SQL.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, account_type, account_id, entry_type, amount_cents, currency, idempotency_key, meta_json, created_at
             FROM %i
             WHERE account_id = %d
               AND account_type IN ('embers', 'ember_payable')
               AND {$hard_sql}
             ORDER BY id ASC",
            $tbl,
            $user_id
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_embers_refundable_packs')) {
    /**
     * List purchased Ember packs within the 14-day window whose Embers are 100% unspent (FIFO).
     *
     * @param int      $user_id
     * @param int|null $now_ts Optional timestamp override for testing.
     * @return list<array{entry_id:int,pack_id:string,embers:int,listed_cents:int,payment_intent:string,created_at:string,expires_at:string,test_checkout:bool}>
     */
    function hw_embers_refundable_packs($user_id, $now_ts = null) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || hw_embers_user_is_frozen($user_id)) {
            return [];
        }
        $rows = hw_embers_user_hard_ledger_rows($user_id);
        if ($rows === []) {
            return [];
        }
        $bal = function_exists('hw_embers_balance') ? (int) hw_embers_balance($user_id) : 0;
        $now = $now_ts !== null ? (int) $now_ts : (function_exists('current_time') ? (int) current_time('timestamp') : time());
        $window_sec = hw_embers_refund_window_days() * DAY_IN_SECONDS;

        $eligible = [];
        foreach ($rows as $row) {
            $type = sanitize_key((string) ($row['entry_type'] ?? ''));
            if (!in_array($type, ['purchase', 'stripe_credit', 'webhook_credit'], true)) {
                continue;
            }
            $amt = max(0, (int) ($row['amount_cents'] ?? 0));
            if ($amt <= 0 || $amt > $bal) {
                continue;
            }
            $meta = [];
            if (!empty($row['meta_json']) && is_string($row['meta_json'])) {
                $decoded = json_decode($row['meta_json'], true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }
            $source = sanitize_key((string) ($meta['source'] ?? ''));
            if (strpos($source, 'stipend') !== false) {
                continue;
            }
            $created_str = (string) ($row['created_at'] ?? '');
            $created_ts = $created_str !== '' ? (int) strtotime($created_str) : 0;
            if ($created_ts <= 0 || ($now - $created_ts) > $window_sec) {
                continue;
            }
            $pi = sanitize_text_field((string) ($meta['payment_intent'] ?? ''));
            if ($pi === '' && strpos((string) ($row['idempotency_key'] ?? ''), 'stripe:pi:') === 0) {
                $pi = substr((string) $row['idempotency_key'], strlen('stripe:pi:'));
            }
            $is_test = !empty($meta['test_checkout']);
            if ($pi === '' && !$is_test) {
                continue;
            }
            $unspent = hw_embers_compute_unspent_for_purchase($row, $rows);
            if ($unspent < $amt) {
                continue;
            }
            $pack_id = sanitize_key((string) ($meta['pack_id'] ?? ''));
            $listed_cents = absint($meta['listed_cents'] ?? 0);
            if ($listed_cents <= 0 && $pack_id !== '' && function_exists('hw_ember_pack')) {
                $pack = hw_ember_pack($pack_id);
                $listed_cents = absint($pack['amount_cents'] ?? 0);
            }
            if ($listed_cents <= 0) {
                $listed_cents = $amt;
            }
            $eligible[] = [
                'entry_id' => absint($row['id'] ?? 0),
                'pack_id' => $pack_id,
                'embers' => $amt,
                'listed_cents' => $listed_cents,
                'payment_intent' => $pi,
                'created_at' => $created_str,
                'expires_at' => gmdate('Y-m-d', $created_ts + $window_sec),
                'test_checkout' => $is_test,
            ];
        }
        return array_reverse($eligible);
    }
}

if (!function_exists('hw_embers_refund_unspent_pack')) {
    /**
     * Self-serve 14-day refund for a completely unspent Ember pack.
     * Returns only the listed pack price (buyer processing fee is non-refundable per §6.7).
     *
     * @param int $user_id
     * @param int $entry_id
     * @return array{ok:bool,message:string,error?:string,refunded_embers?:int,refunded_cents?:int,refund_id?:string,wallet?:array<string,mixed>}
     */
    function hw_embers_refund_unspent_pack($user_id, $entry_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $entry_id = absint($entry_id);
        if ($user_id <= 0 || $entry_id <= 0) {
            return ['ok' => false, 'error' => 'invalid_request', 'message' => __('Invalid refund request.', 'default')];
        }
        if (hw_embers_user_is_frozen($user_id)) {
            return ['ok' => false, 'error' => 'account_frozen', 'message' => __('Account is under review. Contact support.', 'default')];
        }

        $lock_name = 'hw_ember_refund_' . $user_id;
        $got_lock = is_object($wpdb) && method_exists($wpdb, 'get_var')
            ? (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock_name))
            : 1;
        if ($got_lock !== 1) {
            return ['ok' => false, 'error' => 'lock_timeout', 'message' => __('Please wait a moment and try again.', 'default')];
        }

        try {
            $packs = hw_embers_refundable_packs($user_id);
            $target = null;
            foreach ($packs as $p) {
                if ((int) $p['entry_id'] === $entry_id) {
                    $target = $p;
                    break;
                }
            }
            if ($target === null) {
                return [
                    'ok' => false,
                    'error' => 'not_eligible',
                    'message' => __('This Ember pack is no longer eligible for self-serve refund (must be completely unspent and within 14 days).', 'default'),
                ];
            }

            $amount = (int) $target['embers'];
            $listed_cents = (int) $target['listed_cents'];
            $pi = (string) $target['payment_intent'];
            $hard_rows = hw_embers_user_hard_ledger_rows($user_id);
            $rev_stats = hw_embers_purchase_reversal_stats($entry_id, $pi, $hard_rows, $user_id);
            if ($rev_stats['net_pack_refund'] > 0) {
                return [
                    'ok' => true,
                    'refunded_embers' => $amount,
                    'refunded_cents' => $listed_cents,
                    'refund_id' => '',
                    'message' => __('Refund already processed.', 'default'),
                    'wallet' => function_exists('hw_embers_wallet_summary') ? hw_embers_wallet_summary($user_id) : [],
                ];
            }
            $attempt = max(1, (int) $rev_stats['pack_refund_attempts'] + 1);
            $key = $attempt === 1 ? ('pack_refund:' . $entry_id) : ('pack_refund:' . $entry_id . ':a' . $attempt);
            $stripe_idem = $attempt === 1 ? ('hw_pack_refund_' . $entry_id) : ('hw_pack_refund_' . $entry_id . '_a' . $attempt);
            $hard_sql = function_exists('hw_ledger_hard_ember_sql')
                ? hw_ledger_hard_ember_sql()
                : "(entry_type IN ('purchase','webhook_credit','stripe_credit','premium_stipend') OR meta_json LIKE '%\"hard\":true%' OR meta_json LIKE '%\"hard\": true%')";

            $debit = hw_ledger_debit([
                'account_type' => defined('HW_EMBERS_ACCOUNT') ? HW_EMBERS_ACCOUNT : 'embers',
                'account_id' => $user_id,
                'entry_type' => 'pack_refund',
                'amount' => $amount,
                'currency' => defined('HW_EMBERS_CURRENCY') ? HW_EMBERS_CURRENCY : 'EMB',
                'key' => $key,
                'meta' => [
                    'hard' => true,
                    'reason' => 'pack_refund',
                    'source' => 'self_serve_14d_refund',
                    'purchase_entry_id' => $entry_id,
                    'payment_intent' => $pi,
                    'listed_cents' => $listed_cents,
                    'attempt' => $attempt,
                ],
                'account_types' => hw_embers_legacy_account_types(),
                'currencies' => hw_embers_legacy_currencies(),
                'balance_extra' => $hard_sql,
            ]);
            if (empty($debit['ok'])) {
                return [
                    'ok' => false,
                    'error' => (string) ($debit['error'] ?? 'debit_failed'),
                    'message' => __('Could not reserve Embers for refund.', 'default'),
                ];
            }
            if (!empty($debit['duplicate'])) {
                return [
                    'ok' => true,
                    'refunded_embers' => $amount,
                    'refunded_cents' => $listed_cents,
                    'refund_id' => '',
                    'message' => __('Refund already processed.', 'default'),
                    'wallet' => function_exists('hw_embers_wallet_summary') ? hw_embers_wallet_summary($user_id) : [],
                ];
            }

            $reverse_meta = [
                'reason' => 'pack_refund_reverse',
                'hard' => true,
                'purchase_entry_id' => $entry_id,
                'payment_intent' => $pi,
                'attempt' => $attempt,
            ];
            $refund_id = '';
            if ($pi !== '' && empty($target['test_checkout'])) {
                if (!function_exists('hw_stripe_api_request')) {
                    hw_embers_ledger_write($user_id, 'grant', $amount, $key . ':reverse', $reverse_meta);
                    return ['ok' => false, 'error' => 'stripe_unavailable', 'message' => __('Payment processor unavailable.', 'default')];
                }
                $res = hw_stripe_api_request('POST', 'refunds', [
                    'payment_intent' => $pi,
                    'amount' => $listed_cents,
                    'reason' => 'requested_by_customer',
                    'metadata' => [
                        'hw_source' => 'self_serve_14d_refund',
                        'user_id' => (string) $user_id,
                        'purchase_entry_id' => (string) $entry_id,
                    ],
                ], $stripe_idem);
                if (empty($res['ok'])) {
                    hw_embers_ledger_write($user_id, 'grant', $amount, $key . ':reverse', $reverse_meta);
                    return [
                        'ok' => false,
                        'error' => (string) ($res['error'] ?? 'stripe_refund_failed'),
                        'message' => __('Stripe could not complete the refund. Your Embers were restored.', 'default'),
                    ];
                }
                $refund_id = sanitize_text_field((string) ($res['data']['id'] ?? ''));
            }

            return [
                'ok' => true,
                'refunded_embers' => $amount,
                'refunded_cents' => $listed_cents,
                'refund_id' => $refund_id,
                'message' => sprintf(
                    /* translators: 1: USD amount, 2: Embers count */
                    __('Refunded %1$s (%2$s unspent Embers). Processing fees are non-refundable.', 'default'),
                    '$' . number_format($listed_cents / 100, 2),
                    number_format_i18n($amount)
                ),
                'wallet' => function_exists('hw_embers_wallet_summary') ? hw_embers_wallet_summary($user_id) : [],
            ];
        } finally {
            if (is_object($wpdb) && method_exists($wpdb, 'get_var')) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
            }
        }
    }
}

if (!function_exists('hw_embers_purchase_reversal_stats')) {
    /**
     * Compute net prior reversals, clawbacks, deficit debt, and self-serve refund attempts
     * for a specific purchase ledger entry (so webhook replays and multi-partial refunds
     * never double-count or falsely freeze an already-reversed purchase).
     *
     * @param int                            $purchase_id
     * @param string                         $pi_id
     * @param array<int,array<string,mixed>> $rows
     * @param int                            $user_id
     * @param string                         $event_id
     * @return array{net_pack_refund:int,pack_refund_attempts:int,prior_clawed:int,prior_deficit:int,total_accounted:int,event_seen:bool}
     */
    function hw_embers_purchase_reversal_stats($purchase_id, $pi_id, array $rows, $user_id = 0, $event_id = '') {
        $purchase_id = absint($purchase_id);
        $pi_id = sanitize_text_field((string) $pi_id);
        $user_id = absint($user_id);
        $event_id = sanitize_text_field((string) $event_id);

        $pack_refund_sum = 0;
        $pack_refund_rev = 0;
        $pack_attempts = 0;
        $prior_clawed = 0;
        $event_seen = false;

        foreach ($rows as $row) {
            $type = sanitize_key((string) ($row['entry_type'] ?? ''));
            $amt = max(0, (int) ($row['amount_cents'] ?? 0));
            $key = (string) ($row['idempotency_key'] ?? '');
            $meta = [];
            if (!empty($row['meta_json']) && is_string($row['meta_json'])) {
                $dec = json_decode($row['meta_json'], true);
                if (is_array($dec)) {
                    $meta = $dec;
                }
            }
            $row_pid = absint($meta['purchase_entry_id'] ?? 0);
            $row_pi = sanitize_text_field((string) ($meta['payment_intent'] ?? ''));
            $matches = ($purchase_id > 0 && $row_pid === $purchase_id)
                || ($row_pid === 0 && $pi_id !== '' && $row_pi === $pi_id)
                || ($purchase_id > 0 && strpos($key, 'pack_refund:' . $purchase_id) === 0);

            if ($event_id !== '' && !empty($meta['event_id']) && (string) $meta['event_id'] === $event_id) {
                $event_seen = true;
            }
            if (!$matches) {
                continue;
            }
            if ($type === 'pack_refund') {
                $pack_refund_sum += $amt;
                $pack_attempts++;
            } elseif ($type === 'grant' && sanitize_key((string) ($meta['reason'] ?? '')) === 'pack_refund_reverse') {
                $pack_refund_rev += $amt;
            } elseif ($type === 'refund_clawback' || $type === 'dispute_clawback') {
                $prior_clawed += $amt;
            }
        }

        $prior_deficit = 0;
        if ($user_id > 0 && function_exists('get_user_meta')) {
            $refs = get_user_meta($user_id, 'hw_embers_deficit_refs', true);
            if (is_array($refs)) {
                foreach ($refs as $ref_entry) {
                    if (!is_array($ref_entry)) {
                        continue;
                    }
                    $rm = is_array($ref_entry['meta'] ?? null) ? $ref_entry['meta'] : [];
                    if ($event_id !== '' && (string) ($rm['event_id'] ?? '') === $event_id) {
                        $event_seen = true;
                    }
                    if ($purchase_id > 0 && absint($rm['purchase_entry_id'] ?? 0) === $purchase_id) {
                        $prior_deficit += max(0, (int) ($ref_entry['embers'] ?? 0));
                    }
                }
            }
        }

        $net_pack = max(0, $pack_refund_sum - $pack_refund_rev);
        return [
            'net_pack_refund' => $net_pack,
            'pack_refund_attempts' => $pack_attempts,
            'prior_clawed' => $prior_clawed,
            'prior_deficit' => $prior_deficit,
            'total_accounted' => $net_pack + $prior_clawed + $prior_deficit,
            'event_seen' => $event_seen,
        ];
    }
}

/* -------------------------------------------------------------------------
 * Embers activity label mapper (all entry types & spend reasons)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_embers_activity_label')) {
    /**
     * @param string              $entry_type
     * @param array<string,mixed> $meta
     * @return string
     */
    function hw_embers_activity_label($entry_type, $meta = []) {
        $reason = sanitize_key((string) ($meta['reason'] ?? ''));
        $embers = function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default');
        $type_key = sanitize_key((string) $entry_type);
        if ($reason === 'peer_send' || $type_key === 'peer_send') {
            return function_exists('hw_wallet_peer_activity_label')
                ? hw_wallet_peer_activity_label($embers, 'send', $meta)
                : __('Sent Embers to a member', 'default');
        }
        if ($reason === 'peer_receive' || $type_key === 'peer_receive') {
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
            'payout' => __('Creator payout', 'default'),
            'payout_reverse' => __('Creator payout reversed', 'default'),
            'tip' => __('Tipped an author', 'default'),
            'cosmetic_purchase' => __('Purchased cosmetic', 'default'),
            'cosmetic_refund' => __('Cosmetic refund', 'default'),
            'atlas_pack_purchase' => __('Purchased Atlas pack', 'default'),
            'ad_campaign' => __('Story promotion campaign', 'default'),
            'ad_community' => __('Community story boost', 'default'),
            'campaign_cancel' => __('Promotion campaign refund', 'default'),
            'campaign_expiry' => __('Promotion campaign refund', 'default'),
            'advance_chapter_unlock' => __('Unlocked advance chapter', 'default'),
            'author_membership_join' => __('Author membership', 'default'),
            'arc_download_purchase' => __('Purchased completed arc (EPUB)', 'default'),
            'streak_freeze_purchase' => __('Purchased streak freeze', 'default'),
            'pack_refund' => __('Unspent Ember pack refund', 'default'),
            'pack_refund_reverse' => __('Pack refund reversed', 'default'),
        ];
        if ($reason !== '' && isset($map[$reason])) {
            return $map[$reason];
        }
        switch ($type_key) {
            case 'grant':
                return __('Ember grant', 'default');
            case 'spend':
                return __('Spent Embers', 'default');
            case 'premium_stipend':
                return __('Monthly Premium Ember stipend', 'default');
            case 'tip':
                return __('Tipped an author', 'default');
            case 'tip_credit':
                return __('Received a reader tip', 'default');
            case 'advance_chapter_credit':
                return __('Advance chapter earnings', 'default');
            case 'membership_credit':
                return __('Author membership earnings', 'default');
            case 'calling_payout':
                return __('Jobs Board payout', 'default');
            case 'ad_revshare_credit':
                return __('Chapter ad revenue share', 'default');
            case 'arc_download_credit':
                return __('Completed arc EPUB earnings', 'default');
            case 'author_cosmetic_credit':
            case 'cosmetic_split':
                return __('Story cosmetic earnings (70%)', 'default');
            case 'payout':
                return __('Creator payout', 'default');
            case 'payout_reverse':
                return __('Creator payout reversed', 'default');
            case 'refund_clawback':
                return __('Refund reversal', 'default');
            case 'dispute_clawback':
                return __('Chargeback reversal', 'default');
            case 'pack_refund':
                return __('Unspent Ember pack refund', 'default');
            case 'listing_fee':
                return __('Jobs Board listing fee', 'default');
            case 'escrow_hold':
                return __('Jobs Board stake held', 'default');
            case 'escrow_release':
                return __('Jobs Board reward received', 'default');
            case 'escrow_refund':
                return __('Refunded to wallet', 'default');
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
