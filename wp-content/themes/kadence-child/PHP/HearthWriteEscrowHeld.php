<?php
/**
 * Read-only Embers still held on Jobs Board escrow.
 *
 * Pool rows keep the original amount until every slot settles, so the
 * remainder is the unsettled slots. A hold counts only when its ledger
 * row is still hard Embers. Listing fees are spent. Escrow tables are
 * installed via hw_schema_installers(); see HearthWriteSchema.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_hearthcoin_escrow_row_remaining')) {
    /**
     * @param array<string,mixed> $row
     */
    function hw_hearthcoin_escrow_row_remaining(array $row): int {
        $amount = max(0, (int) ($row['amount'] ?? 0));
        $meta = isset($row['meta']) && is_array($row['meta'])
            ? $row['meta']
            : (function_exists('hw_hearthcoin_escrow_meta') ? hw_hearthcoin_escrow_meta($row) : []);
        if (empty($meta['pool'])) {
            return $amount;
        }
        $per_slot = max(0, (int) ($meta['per_slot'] ?? 0));
        $slots = max(0, (int) ($meta['slots'] ?? 0));
        $released = max(0, (int) ($meta['released_slots'] ?? 0));
        $refunded = max(0, (int) ($meta['refunded_slots'] ?? 0));
        if ($per_slot <= 0 || $slots <= 0) {
            return ($released === 0 && $refunded === 0) ? $amount : 0;
        }
        return $per_slot * max(0, $slots - $released - $refunded);
    }
}

if (!function_exists('hw_hearthcoin_escrow_held_summary')) {
    /**
     * @return array{amount:int,jobs:int}
     */
    function hw_hearthcoin_escrow_held_summary(int $user_id = 0): array {
        global $wpdb;
        $user_id = $user_id > 0 ? $user_id : get_current_user_id();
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
            "SELECT e.amount, e.meta_json FROM %i e
             INNER JOIN %i l
               ON l.idempotency_key = CONCAT(e.idempotency_key, %s)
              AND l.entry_type = %s AND l.account_id = e.poster_id
              AND l.currency = %s AND l.account_type = %s
             WHERE e.poster_id = %d AND e.status = %s AND e.idempotency_key <> ''",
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
