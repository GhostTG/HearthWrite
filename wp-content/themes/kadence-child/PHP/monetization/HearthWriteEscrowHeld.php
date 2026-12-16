<?php
/**
 * Read-only currency still held on Jobs Board escrow.
 *
 * Pool rows keep the original amount until every slot settles, so the
 * remainder is the unsettled slots. Each held row is classified by its
 * ledger hold: EMB/embers or WSP/wisps. No matching hold is excluded.
 * Listing fees are spent. Escrow tables are installed via
 * hw_schema_installers(); see HearthWriteSchema.php.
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
     * Remainder of open holds, split by the ledger hold's currency.
     *
     * `amount` / `jobs` stay the hard-Ember totals. `wisps` / `wisps_jobs`
     * are WSP/wisps holds. Any other currency, or a row with no matching
     * hold, is left out.
     *
     * @return array{amount:int,jobs:int,wisps:int,wisps_jobs:int}
     */
    function hw_hearthcoin_escrow_held_summary(int $user_id = 0): array {
        global $wpdb;
        $user_id = $user_id > 0 ? $user_id : get_current_user_id();
        $empty = ['amount' => 0, 'jobs' => 0, 'wisps' => 0, 'wisps_jobs' => 0];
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
        $ember_currency = defined('HW_EMBERS_CURRENCY') ? HW_EMBERS_CURRENCY : 'EMB';
        $ember_account = defined('HW_EMBERS_ACCOUNT') ? HW_EMBERS_ACCOUNT : 'embers';
        $wisp_currency = defined('HW_WISPS_CURRENCY') ? HW_WISPS_CURRENCY : 'WSP';
        $wisp_account = defined('HW_WISPS_ACCOUNT') ? HW_WISPS_ACCOUNT : 'wisps';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT e.id, e.amount, e.meta_json, l.currency, l.account_type FROM %i e
             INNER JOIN %i l
               ON l.idempotency_key = CONCAT(e.idempotency_key, %s)
              AND l.entry_type = %s AND l.account_id = e.poster_id
             WHERE e.poster_id = %d AND e.status = %s AND e.idempotency_key <> ''",
            $escrows,
            $ledger,
            '_hold',
            'escrow_hold',
            $user_id,
            'held'
        ), ARRAY_A);
        if (!is_array($rows)) {
            return $empty;
        }
        $amount = 0;
        $jobs = 0;
        $wisps = 0;
        $wisps_jobs = 0;
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0 && isset($seen[$id])) {
                continue;
            }
            $currency = strtoupper((string) ($row['currency'] ?? ''));
            $account = strtolower((string) ($row['account_type'] ?? ''));
            $bucket = '';
            if ($currency === $ember_currency && $account === $ember_account) {
                $bucket = 'embers';
            } elseif ($currency === $wisp_currency && $account === $wisp_account) {
                $bucket = 'wisps';
            }
            if ($bucket === '') {
                continue;
            }
            $remaining = hw_hearthcoin_escrow_row_remaining($row);
            if ($remaining <= 0) {
                continue;
            }
            if ($id > 0) {
                $seen[$id] = true;
            }
            if ($bucket === 'wisps') {
                $wisps += $remaining;
                $wisps_jobs++;
            } else {
                $amount += $remaining;
                $jobs++;
            }
        }
        return [
            'amount' => $amount,
            'jobs' => $jobs,
            'wisps' => $wisps,
            'wisps_jobs' => $wisps_jobs,
        ];
    }
}

if (!function_exists('hw_embers_wallet_attach_escrow')) {
    /**
     * Copy the read-only held split onto a wallet summary.
     *
     * @param array<string,mixed> $summary
     * @return array<string,mixed>
     */
    function hw_embers_wallet_attach_escrow(array $summary, int $user_id): array {
        $held = hw_hearthcoin_escrow_held_summary($user_id);
        $summary['escrow_held'] = max(0, (int) ($held['amount'] ?? 0));
        $summary['escrow_jobs'] = max(0, (int) ($held['jobs'] ?? 0));
        $summary['escrow_wisps_held'] = max(0, (int) ($held['wisps'] ?? 0));
        $summary['escrow_wisps_jobs'] = max(0, (int) ($held['wisps_jobs'] ?? 0));
        return $summary;
    }
}
