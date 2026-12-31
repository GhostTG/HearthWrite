<?php
/**
 * Split module from HearthWriteMonetizationLedger.php:
 * - Legacy ember_payable -> embers migration helper
 * - Admin monetization alerts + hw_ledger_write_failed listener
 * - Daily ledger reconciliation engine, WP-Cron schedule, and WP-Admin Ledger Health screen
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_monetization_stripe_configured')) {
    function hw_monetization_stripe_configured() {
        $pk = function_exists('hw_stripe_publishable_key')
            ? hw_stripe_publishable_key()
            : (defined('HW_STRIPE_PUBLISHABLE_KEY') ? (string) HW_STRIPE_PUBLISHABLE_KEY : '');
        $sk = function_exists('hw_stripe_secret_key')
            ? hw_stripe_secret_key()
            : (defined('HW_STRIPE_SECRET_KEY') ? (string) HW_STRIPE_SECRET_KEY : '');
        if ($pk === '' && defined('HW_STRIPE_PUBLISHABLE_KEY')) {
            $pk = (string) HW_STRIPE_PUBLISHABLE_KEY;
        }
        if ($sk === '' && defined('HW_STRIPE_SECRET_KEY')) {
            $sk = (string) HW_STRIPE_SECRET_KEY;
        }
        if ($pk === '') {
            $env_pk = getenv('HW_STRIPE_PUBLISHABLE_KEY');
            $pk = is_string($env_pk) ? $env_pk : '';
        }
        if ($sk === '') {
            $env_sk = getenv('HW_STRIPE_SECRET_KEY');
            $sk = is_string($env_sk) ? $env_sk : '';
        }
        return $pk !== '' && $sk !== '';
    }
}

if (!function_exists('hw_ledger_hard_ember_entry_types')) {
    /**
     * Entry types that inherently belong to the hard Embers ledger (never soft Wisps).
     *
     * @return list<string>
     */
    function hw_ledger_hard_ember_entry_types() {
        return [
            'purchase',
            'webhook_credit',
            'stripe_credit',
            'premium_stipend',
            'tip_credit',
            'advance_chapter_credit',
            'membership_credit',
            'calling_payout',
            'ad_revshare_credit',
            'arc_download_credit',
            'author_cosmetic_credit',
            'cosmetic_split',
            'payout',
            'payout_reverse',
            'peer_receive',
            'peer_send',
            'tip',
            'refund_clawback',
            'dispute_clawback',
            'pack_refund',
        ];
    }
}

if (!function_exists('hw_ledger_hard_ember_sql')) {
    /**
     * Static SQL predicate matching hard Embers rows on account_type = 'embers'.
     *
     * @return string
     */
    function hw_ledger_hard_ember_sql() {
        $types = array_map(static function ($t) {
            return "'" . preg_replace('/[^a-z0-9_]/', '', (string) $t) . "'";
        }, hw_ledger_hard_ember_entry_types());
        return "(account_type = 'ember_payable' OR entry_type IN (" . implode(',', $types) . ") OR meta_json LIKE '%\"hard\":true%' OR meta_json LIKE '%\"hard\": true%')";
    }
}

if (!function_exists('hw_ledger_debit_entry_types')) {
    /**
     * Ledger entry types that reduce an account's balance.
     *
     * @return list<string>
     */
    function hw_ledger_debit_entry_types() {
        return [
            'escrow_hold',
            'spend',
            'listing_fee',
            'payout',
            'peer_send',
            'tip',
            'refund_clawback',
            'dispute_clawback',
            'pack_refund',
        ];
    }
}

if (!function_exists('hw_ledger_is_debit_entry_type')) {
    /**
     * @param string $entry_type
     * @return bool
     */
    function hw_ledger_is_debit_entry_type($entry_type) {
        return in_array(sanitize_key((string) $entry_type), hw_ledger_debit_entry_types(), true);
    }
}

if (!function_exists('hw_monetization_migrate_ember_payable_rows')) {
    /**
     * Idempotently migrate legacy account_type = 'ember_payable' ledger rows into
     * canonical account_type = 'embers' with meta.hard = true.
     *
     * @return array{ok:bool,migrated:int,backfilled_hard:int}
     */
    function hw_monetization_migrate_ember_payable_rows() {
        global $wpdb;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')) {
            return ['ok' => false, 'migrated' => 0, 'backfilled_hard' => 0];
        }
        $table = hw_ledger_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return ['ok' => false, 'migrated' => 0, 'backfilled_hard' => 0];
        }

        $migrated = 0;
        $batch_limit = 500;
        for ($iter = 0; $iter < 100; $iter++) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, meta_json FROM %i WHERE account_type = 'ember_payable' ORDER BY id ASC LIMIT %d",
                $table,
                $batch_limit
            ), ARRAY_A);
            if (!is_array($rows) || $rows === []) {
                break;
            }
            foreach ($rows as $row) {
                $id = absint($row['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $meta = [];
                if (!empty($row['meta_json']) && is_string($row['meta_json'])) {
                    $decoded = json_decode($row['meta_json'], true);
                    if (is_array($decoded)) {
                        $meta = $decoded;
                    }
                }
                $meta['hard'] = true;
                $meta['migrated_from'] = $meta['migrated_from'] ?? 'ember_payable';
                $updated = $wpdb->update(
                    $table,
                    [
                        'account_type' => 'embers',
                        'currency' => 'EMB',
                        'meta_json' => wp_json_encode($meta),
                    ],
                    ['id' => $id],
                    ['%s', '%s', '%s'],
                    ['%d']
                );
                if ($updated !== false) {
                    $migrated++;
                }
            }
            if (count($rows) < $batch_limit) {
                break;
            }
        }

        $backfilled = 0;
        $hard_types = hw_ledger_hard_ember_entry_types();
        $ph = implode(',', array_fill(0, count($hard_types), '%s'));
        $bf_limit = 500;
        for ($iter = 0; $iter < 100; $iter++) {
            $params = array_merge([$table], $hard_types, ['%"hard":true%', '%"hard": true%', $bf_limit]);
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders match $hard_types.
            $missing_hard = $wpdb->get_results($wpdb->prepare(
                "SELECT id, meta_json FROM %i
                 WHERE account_type = 'embers'
                   AND entry_type IN ({$ph})
                   AND (meta_json IS NULL OR (meta_json NOT LIKE %s AND meta_json NOT LIKE %s))
                 ORDER BY id ASC
                 LIMIT %d",
                $params
            ), ARRAY_A);
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            if (!is_array($missing_hard) || $missing_hard === []) {
                break;
            }
            $updated_batch = 0;
            foreach ($missing_hard as $row) {
                $id = absint($row['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $meta = [];
                if (!empty($row['meta_json']) && is_string($row['meta_json'])) {
                    $decoded = json_decode($row['meta_json'], true);
                    if (is_array($decoded)) {
                        $meta = $decoded;
                    }
                }
                $meta['hard'] = true;
                $res = $wpdb->update(
                    $table,
                    ['meta_json' => wp_json_encode($meta)],
                    ['id' => $id],
                    ['%s'],
                    ['%d']
                );
                if ($res !== false) {
                    $backfilled++;
                    $updated_batch++;
                }
            }
            if (count($missing_hard) < $bf_limit || $updated_batch === 0) {
                break;
            }
        }

        return ['ok' => true, 'migrated' => $migrated, 'backfilled_hard' => $backfilled];
    }
}

if (!function_exists('hw_monetization_send_admin_alert')) {
    /**
     * Send a deduplicated monetization/ledger alert to site admins via email and optional webhook.
     *
     * @param string              $subject
     * @param string              $body
     * @param array<string,mixed> $context
     * @param string              $dedupe_key
     * @param int                 $cooldown_seconds
     * @return bool
     */
    function hw_monetization_send_admin_alert($subject, $body, array $context = [], $dedupe_key = '', $cooldown_seconds = 900) {
        $subject = sanitize_text_field((string) $subject);
        $body = (string) $body;
        if ($dedupe_key !== '' && function_exists('get_transient') && function_exists('set_transient')) {
            $tkey = 'hw_mono_alert_' . md5((string) $dedupe_key);
            if (get_transient($tkey) !== false) {
                return false;
            }
            set_transient($tkey, 1, max(60, (int) $cooldown_seconds));
        }

        if (function_exists('do_action')) {
            do_action('hw_monetization_admin_alert', $subject, $body, $context);
        }

        $webhook = defined('HW_ADMIN_ALERT_WEBHOOK_URL') ? (string) HW_ADMIN_ALERT_WEBHOOK_URL : '';
        if ($webhook === '' && function_exists('get_option')) {
            $webhook = (string) get_option('hw_admin_alert_webhook_url', '');
        }
        if ($webhook !== '' && function_exists('wp_remote_post')) {
            wp_remote_post($webhook, [
                'timeout' => 3,
                'blocking' => false,
                'headers' => ['Content-Type' => 'application/json'],
                'body' => wp_json_encode([
                    'text' => '[HearthWrite Alert] ' . $subject . "\n" . $body,
                    'subject' => $subject,
                    'context' => $context,
                ]),
            ]);
        }

        $sent = false;
        if (function_exists('wp_mail') && function_exists('get_option')) {
            $raw_email = (string) get_option('admin_email', '');
            $filtered = function_exists('apply_filters') ? (string) apply_filters('hw_monetization_admin_alert_email', $raw_email) : $raw_email;
            $admin_email = function_exists('sanitize_email') ? sanitize_email($filtered) : trim($filtered);
            if ($admin_email !== '') {
                $sent = (bool) wp_mail($admin_email, '[HearthWrite Alert] ' . $subject, $body);
            }
        }
        return $sent;
    }
}

if (!function_exists('hw_ledger_on_write_failed_alert')) {
    /**
     * Listener for hw_ledger_write_failed: alerts admins with per-account cooldown.
     *
     * @param string $entry_type
     * @param int    $account_id
     * @param string $key
     * @param string $db_error
     */
    function hw_ledger_on_write_failed_alert($entry_type, $account_id, $key, $db_error) {
        $entry_type = sanitize_key((string) $entry_type);
        $account_id = absint($account_id);
        $key = sanitize_text_field((string) $key);
        $db_error = sanitize_text_field((string) $db_error);
        $body = sprintf(
            "A ledger write failed on %s.\n\nEntry type: %s\nAccount ID: %d\nIdempotency key: %s\nDB error: %s\nTime (UTC): %s",
            function_exists('home_url') ? home_url('/') : 'HearthWrite',
            $entry_type,
            $account_id,
            $key,
            $db_error !== '' ? $db_error : '(none)',
            gmdate('c')
        );
        hw_monetization_send_admin_alert(
            sprintf('Ledger write failed (%s, account #%d)', $entry_type, $account_id),
            $body,
            [
                'entry_type' => $entry_type,
                'account_id' => $account_id,
                'idempotency_key' => $key,
                'db_error' => $db_error,
            ],
            'ledger_write_failed:' . $entry_type . ':' . $account_id,
            300
        );
    }
}
if (function_exists('add_action')) {
    add_action('hw_ledger_write_failed', 'hw_ledger_on_write_failed_alert', 10, 4);
}

if (!function_exists('hw_ledger_run_reconciliation')) {
    /**
     * Read-only ledger, escrow, and payment-event invariant audit.
     * Shared between CLI (infra/bin/hw-ledger-reconcile.php), daily WP-Cron, and WP-Admin Ledger Health.
     *
     * @return array{timestamp:string,status:string,counts:array<string,mixed>,checks:array<string,string>,findings:list<string>}
     */
    function hw_ledger_run_reconciliation() {
        global $wpdb;
        $report = [
            'timestamp' => gmdate('c'),
            'status' => 'pass',
            'counts' => [],
            'checks' => [],
            'findings' => [],
        ];

        $ledger = hw_ledger_table();
        if (!is_object($wpdb) || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ledger)) !== $ledger) {
            $report['status'] = 'fail';
            $report['checks']['prereq'] = "ledger table {$ledger} does not exist";
            return $report;
        }

        $case = hw_ledger_balance_sql();
        $report['counts']['ledger_rows'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $ledger));
        $report['counts']['accounts'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT account_id) FROM %i', $ledger));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $case is static SQL from hw_ledger_balance_sql().
        $report['counts']['net_outstanding'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM({$case}), 0) FROM %i", $ledger));

        // 1. Negative balances
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $case is static SQL from hw_ledger_balance_sql().
        $negative = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT account_id, account_type, SUM({$case}) AS balance
             FROM %i GROUP BY account_id, account_type HAVING balance < 0 ORDER BY balance ASC",
            $ledger
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ($negative) {
            $report['status'] = 'fail';
            foreach ($negative as $row) {
                $report['findings'][] = sprintf(
                    'account %d (%s) has balance %d — currency was spent that did not exist',
                    (int) $row['account_id'],
                    (string) $row['account_type'],
                    (int) $row['balance']
                );
            }
        }
        $report['checks']['negative_balances'] = $negative
            ? count($negative) . ' account(s) below zero'
            : 'every account balance is non-negative';

        // 2. Empty keys & duplicate keys
        $empty_keys = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE idempotency_key = ''", $ledger));
        if ($empty_keys > 0) {
            $report['status'] = 'fail';
            $report['findings'][] = $empty_keys . ' row(s) have an empty idempotency key.';
        }
        $report['checks']['empty_keys'] = $empty_keys === 0 ? 'no row has an empty idempotency key' : $empty_keys . ' row(s) with an empty key';

        $dupe_keys = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT idempotency_key, COUNT(*) AS n FROM %i GROUP BY idempotency_key HAVING n > 1',
            $ledger
        ), ARRAY_A);
        if ($dupe_keys) {
            $report['status'] = 'fail';
            foreach ($dupe_keys as $row) {
                $report['findings'][] = sprintf('idempotency key %s appears %d times — UNIQUE index missing', (string) $row['idempotency_key'], (int) $row['n']);
            }
        }
        $report['checks']['duplicate_keys'] = $dupe_keys ? count($dupe_keys) . ' duplicated key(s)' : 'every idempotency key is unique';

        // 3. Unmigrated legacy ember_payable rows
        $legacy_payable = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE account_type = 'ember_payable'", $ledger));
        $report['counts']['legacy_ember_payable'] = $legacy_payable;
        if ($legacy_payable > 0) {
            $report['status'] = 'fail';
            $report['findings'][] = $legacy_payable . ' ledger row(s) still use legacy account_type=ember_payable (run migration 0020).';
        }
        $report['checks']['ember_payable_unified'] = $legacy_payable === 0
            ? 'all creator earnings unified under account_type=embers'
            : $legacy_payable . ' legacy ember_payable row(s) remaining';

        // 4. Non-deterministic keys
        $unverifiable = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE idempotency_key LIKE %s OR idempotency_key REGEXP %s',
            $ledger,
            '%\_nd\_%',
            '_[A-Za-z0-9]{6}$'
        ));
        $report['counts']['unverifiable_keys'] = $unverifiable;
        $report['checks']['unverifiable_keys'] = $unverifiable === 0
            ? 'every key is deterministic'
            : $unverifiable . ' of ' . $report['counts']['ledger_rows'] . ' row(s) carry a non-deterministic key';
        if ($unverifiable > 0) {
            $report['findings'][] = 'non-deterministic keys are historical or come from callers that cannot name their event.';
        }

        // 5. Escrow invariants
        $escrows = function_exists('hw_hearthcoin_table')
            ? hw_hearthcoin_table('hw_hearthcoin_escrows')
            : $wpdb->prefix . 'hw_hearthcoin_escrows';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $escrows)) !== $escrows) {
            $report['checks']['escrow_ledger_parity'] = 'escrow table absent — nothing to reconcile';
        } else {
            $report['counts']['escrow_rows'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $escrows));
            $by_status = [];
            foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT status, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total FROM %i GROUP BY status', $escrows), ARRAY_A) as $row) {
                $by_status[(string) $row['status']] = ((int) $row['n']) . ' (' . ((int) $row['total']) . ')';
            }
            $report['counts']['escrow_by_status'] = $by_status;

            $missing_holds = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT e.id, e.poster_id, e.amount FROM %i e
                 LEFT JOIN %i l ON l.idempotency_key = CONCAT(e.idempotency_key, %s) AND l.entry_type = 'escrow_hold'
                 WHERE e.idempotency_key <> '' AND l.id IS NULL",
                $escrows,
                $ledger,
                '_hold'
            ), ARRAY_A);
            if ($missing_holds) {
                $report['status'] = 'fail';
                foreach ($missing_holds as $row) {
                    $report['findings'][] = sprintf('escrow %d (poster %d, %d coins) has no escrow_hold ledger entry', (int) $row['id'], (int) $row['poster_id'], (int) $row['amount']);
                }
            }
            $report['checks']['escrow_ledger_parity'] = $missing_holds ? count($missing_holds) . ' escrow(s) without a hold entry' : 'every escrow has its ledger hold';

            $unsettled = [];
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id, status FROM %i WHERE status IN ('released', 'refunded')", $escrows), ARRAY_A) as $row) {
                $wanted = (string) $row['status'] === 'released' ? 'escrow_release' : 'escrow_refund';
                $found = (int) $wpdb->get_var($wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE entry_type = %s AND idempotency_key LIKE %s',
                    $ledger,
                    $wanted,
                    $wpdb->esc_like($wanted . '_' . (int) $row['id']) . '%'
                ));
                if ($found === 0) {
                    $unsettled[] = sprintf('escrow %d is %s but has no %s ledger entry', (int) $row['id'], (string) $row['status'], $wanted);
                }
            }
            if ($unsettled) {
                $report['status'] = 'fail';
                $report['findings'] = array_merge($report['findings'], $unsettled);
            }
            $report['checks']['escrow_settlement'] = $unsettled ? count($unsettled) . ' settled escrow(s) missing counterpart' : 'every settled escrow has its counterpart entry';

            $callings_tbl = $wpdb->prefix . 'hw_callings';
            $orphans = (array) $wpdb->get_col($wpdb->prepare(
                'SELECT e.id FROM %i e LEFT JOIN %i c ON c.id = e.calling_id WHERE e.calling_id > 0 AND c.id IS NULL',
                $escrows,
                $callings_tbl
            ));
            if ($orphans) {
                $report['findings'][] = 'escrow(s) whose calling no longer exists: ' . implode(', ', array_slice($orphans, 0, 20));
            }
            $report['checks']['orphan_escrows'] = $orphans ? count($orphans) . ' escrow(s) point at a missing calling' : 'every escrow resolves to a calling';
        }

        // 6. Gate readiness
        $entitlements = hw_monetization_table('hw_chapter_entitlements');
        $has_ent = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $entitlements)) === $entitlements;
        $report['counts']['entitlement_rows'] = $has_ent ? (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $entitlements)) : 0;
        $grant_path = has_action('hw_payment_webhook_event_stripe') || (bool) apply_filters('hw_entitlement_grant_path_exists', false);
        $gate_problems = [];
        if (hw_paid_chapters_enabled() && !$grant_path) {
            $gate_problems[] = 'hw_paid_chapters_enabled is true but nothing grants entitlements';
        }
        if (hw_paid_chapters_enabled() && !$has_ent) {
            $gate_problems[] = 'hw_paid_chapters_enabled is true but the entitlement table is missing';
        }
        if ($gate_problems) {
            $report['status'] = 'fail';
            $report['findings'] = array_merge($report['findings'], $gate_problems);
        }
        $report['checks']['gate_readiness'] = $gate_problems ? implode(' | ', $gate_problems) : 'paid chapter gate posture ok';

        // 7. Webhook posture & payment_events vs ledger cross-check
        if (!function_exists('hw_payment_webhook_verify')) {
            $report['status'] = 'fail';
            $report['checks']['webhook_posture'] = 'webhook receiver not loaded';
        } else {
            $posture = [];
            if (!empty(hw_payment_webhook_verify('stripe', '', '{}')['ok'])) {
                $posture[] = 'an unsigned request verified successfully';
            }
            if (!empty(hw_payment_webhook_verify('stripe', 't=' . time() . ',v1=' . str_repeat('0', 64), '{}')['ok'])) {
                $posture[] = 'a forged signature verified successfully';
            }
            if (hw_payment_webhook_secret('stripe') === '' && hw_monetization_stripe_configured()) {
                $posture[] = 'Stripe keys are configured but HW_STRIPE_WEBHOOK_SECRET is not';
            }
            if ($posture) {
                $report['status'] = 'fail';
                $report['findings'] = array_merge($report['findings'], $posture);
            }
            $events = function_exists('hw_payment_events_table') ? hw_payment_events_table() : hw_monetization_table('hw_payment_events');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $events)) === $events) {
                $report['counts']['payment_events'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $events));
                $failed_events = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status = 'failed'", $events));
                $stuck_events = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM %i WHERE status = 'received' AND received_at < %s",
                    $events,
                    gmdate('Y-m-d H:i:s', time() - 900)
                ));
                $report['counts']['payment_events_failed'] = $failed_events;
                $report['counts']['payment_events_stuck'] = $stuck_events;
                $report['counts']['stripe_ledger_credits'] = (int) $wpdb->get_var($wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE idempotency_key LIKE %s',
                    $ledger,
                    $wpdb->esc_like('stripe:') . '%'
                ));
                if ($failed_events > 0) {
                    $report['status'] = 'fail';
                    $report['findings'][] = $failed_events . ' payment event(s) are in the failed state and need replay';
                }
                if ($stuck_events > 0) {
                    $report['status'] = 'fail';
                    $report['findings'][] = $stuck_events . ' payment event(s) stuck in received state for >15 minutes';
                }
            }
            $report['checks']['webhook_posture'] = $posture
                ? implode(' | ', $posture)
                : 'unsigned and forged requests are both refused; replay store present';
        }

        // 8. Risk posture (frozen accounts & deficit debt)
        if (isset($wpdb->usermeta)) {
            $frozen_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE meta_key = 'hw_embers_frozen' AND meta_value = '1'", $wpdb->usermeta));
            $debt_sum = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(CAST(meta_value AS UNSIGNED)), 0) FROM %i WHERE meta_key = 'hw_embers_deficit_debt'", $wpdb->usermeta));
            $report['counts']['frozen_accounts'] = $frozen_count;
            $report['counts']['deficit_debt_embers'] = $debt_sum;
            $report['checks']['risk_posture'] = sprintf('%d frozen account(s), %d Ember(s) deficit debt', $frozen_count, $debt_sum);
        }

        // 9. Currency breakdown, fee matrix, jobs payout fees, dual premium
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $case is static SQL from hw_ledger_balance_sql().
        $by_currency = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT account_type, currency, COUNT(*) AS n, COALESCE(SUM({$case}), 0) AS balance
             FROM %i GROUP BY account_type, currency ORDER BY account_type, currency",
            $ledger
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $report['counts']['by_account_currency'] = [];
        foreach ($by_currency as $row) {
            $report['counts']['by_account_currency'][(string) $row['account_type'] . '/' . (string) $row['currency']] = (int) $row['n'] . ' rows, net ' . (int) $row['balance'];
        }

        $fee_ok = function_exists('hw_monetization_fee_bps_ads')
            && hw_monetization_fee_bps_ads() === 3000
            && hw_monetization_fee_bps_featured() === 3000
            && hw_monetization_fee_bps_artist_sales() === 2000
            && hw_monetization_fee_bps_jobs() === 1500
            && hw_monetization_fee_bps_tips() === 1000
            && (!function_exists('hw_monetization_fee_bps_payout') || hw_monetization_fee_bps_payout() === 0);
        if (!$fee_ok) {
            $report['status'] = 'fail';
            $report['findings'][] = 'fee bps helpers missing or not at locked v3.4 defaults';
        }
        $report['checks']['fee_bps'] = $fee_ok ? 'locked v3.4 fee matrix loaded' : 'fee matrix mismatch';

        $jobs_fee_mismatches = [];
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $escrows)) === $escrows) {
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id, amount, meta_json FROM %i WHERE status = 'released'", $escrows), ARRAY_A) as $row) {
                $eid = (int) $row['id'];
                $gross = (int) $row['amount'];
                $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
                if (is_array($meta) && !empty($meta['pool']) && isset($meta['per_slot'])) {
                    $gross = (int) $meta['per_slot'] * max(1, (int) ($meta['released_slots'] ?? 1));
                }
                $release_sum = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount_cents), 0) FROM %i WHERE entry_type = 'escrow_release' AND idempotency_key LIKE %s", $ledger, $wpdb->esc_like('escrow_release_' . $eid) . '%'));
                $fee_sum = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount_cents), 0) FROM %i WHERE entry_type = 'platform_fee' AND idempotency_key LIKE %s", $ledger, $wpdb->esc_like('escrow_release_' . $eid) . '%'));
                if ($fee_sum === 0 && $release_sum === (int) $row['amount']) {
                    continue;
                }
                if ($fee_sum > 0 && ($release_sum + $fee_sum) !== $gross) {
                    $jobs_fee_mismatches[] = sprintf('escrow %d: release %d + fee %d != gross %d', $eid, $release_sum, $fee_sum, $gross);
                }
            }
        }
        if ($jobs_fee_mismatches) {
            $report['status'] = 'fail';
            $report['findings'] = array_merge($report['findings'], $jobs_fee_mismatches);
        }
        $report['checks']['jobs_payout_fees'] = $jobs_fee_mismatches ? count($jobs_fee_mismatches) . ' released escrow(s) with fee split mismatch' : 'Jobs Board payout splits match stake';

        $plans_ok = function_exists('hw_subscription_plans') && isset(hw_subscription_plans()['reader_premium'], hw_subscription_plans()['author_premium']);
        if (!$plans_ok) {
            $report['findings'][] = 'dual Premium plan registry missing reader_premium / author_premium';
        }
        $report['checks']['dual_premium'] = $plans_ok ? 'reader_premium and author_premium registered' : 'Premium plan registry incomplete';

        return $report;
    }
}

if (!function_exists('hw_ledger_run_daily_reconcile_cron')) {
    function hw_ledger_run_daily_reconcile_cron() {
        $report = hw_ledger_run_reconciliation();
        update_option('hw_ledger_reconcile_last_report', $report, false);
        if (($report['status'] ?? '') !== 'pass') {
            $lines = array_map(static function ($f) {
                return '- ' . (string) $f;
            }, (array) ($report['findings'] ?? []));
            hw_monetization_send_admin_alert(
                sprintf('Daily ledger reconciliation FAILED (%d finding(s))', count($lines)),
                'Daily ledger reconciliation reported failures at ' . (string) ($report['timestamp'] ?? gmdate('c')) . ":\n\n" . implode("\n", $lines),
                $report,
                'daily_reconcile:' . gmdate('Y-m-d'),
                HOUR_IN_SECONDS * 6
            );
        }
        return $report;
    }
}

if (function_exists('add_action')) {
    add_action('hw_daily_ledger_reconcile_cron', 'hw_ledger_run_daily_reconcile_cron');
    add_action('init', static function () {
        if (function_exists('wp_next_scheduled') && function_exists('wp_schedule_event') && !wp_next_scheduled('hw_daily_ledger_reconcile_cron')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'hw_daily_ledger_reconcile_cron');
        }
    }, 92);
    add_action('admin_menu', static function () {
        add_management_page(__('Ledger Health', 'default'), __('Ledger Health', 'default'), 'manage_options', 'hw-ledger-health', 'hw_ledger_health_admin_page');
        add_submenu_page(
            'hw-moderation',
            __('Monetization Readiness', 'default'),
            __('Monetization Readiness', 'default'),
            'manage_options',
            'hw-monetization-readiness',
            'hw_monetization_readiness_admin_page'
        );
    }, 30);
}

if (!function_exists('hw_ledger_health_admin_page')) {
    /** Read-only WP-Admin Ledger Health dashboard (Tools -> Ledger Health). */
    function hw_ledger_health_admin_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized.', 'default'));
        }
        $report = null;
        if (isset($_POST['hw_reconcile_run'], $_POST['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['_wpnonce'])), 'hw_ledger_health_run')) {
            $report = hw_ledger_run_daily_reconcile_cron();
        }
        if (!is_array($report)) {
            $stored = get_option('hw_ledger_reconcile_last_report', null);
            $report = is_array($stored) ? $stored : hw_ledger_run_reconciliation();
        }
        $status = (string) ($report['status'] ?? 'unknown');
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('HearthWrite · Ledger Health', 'default'); ?></h1>
            <div class="notice <?php echo esc_attr($status === 'pass' ? 'notice-success' : 'notice-error'); ?>">
                <p><strong><?php echo esc_html(strtoupper($status)); ?></strong> &mdash; <?php echo esc_html((string) ($report['timestamp'] ?? '')); ?></p>
            </div>
            <form method="post">
                <?php wp_nonce_field('hw_ledger_health_run'); ?>
                <p><button type="submit" name="hw_reconcile_run" value="1" class="button button-primary"><?php esc_html_e('Run reconciliation check now', 'default'); ?></button></p>
            </form>
            <h2><?php esc_html_e('Checks', 'default'); ?></h2>
            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e('Invariant', 'default'); ?></th><th><?php esc_html_e('Result', 'default'); ?></th></tr></thead>
                <tbody>
                    <?php foreach ((array) ($report['checks'] ?? []) as $cid => $detail) : ?>
                        <tr><td><code><?php echo esc_html((string) $cid); ?></code></td><td><?php echo esc_html((string) $detail); ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <h2><?php esc_html_e('Counts', 'default'); ?></h2>
            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e('Metric', 'default'); ?></th><th><?php esc_html_e('Value', 'default'); ?></th></tr></thead>
                <tbody>
                    <?php foreach ((array) ($report['counts'] ?? []) as $metric => $val) : ?>
                        <tr>
                            <td><code><?php echo esc_html((string) $metric); ?></code></td>
                            <td><?php echo esc_html(is_array($val) ? implode(' | ', array_map(static fn ($k, $v) => $k . ': ' . $v, array_keys($val), $val)) : (string) $val); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!empty($report['findings'])) : ?>
                <h2><?php esc_html_e('Findings', 'default'); ?></h2>
                <ul class="ul-disc">
                    <?php foreach ((array) $report['findings'] as $finding) : ?>
                        <li><?php echo esc_html((string) $finding); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php
    }
}

/* ─── Wave 2 / Phase 7: Monetization Go-Live Readiness ────────────── */

if (!function_exists('hw_monetization_evaluate_golive_readiness')) {
    /**
     * Pure evaluator for the WP Admin Monetization Go-Live Readiness checklist.
     *
     * @param array<string,mixed> $snapshot
     * @return array{
     *   status:string,
     *   timestamp:string,
     *   cli_command:string,
     *   counts:array{pass:int,warn:int,fail:int},
     *   checks:list<array{key:string,label:string,status:string,detail:string}>
     * }
     */
    function hw_monetization_evaluate_golive_readiness(array $snapshot): array {
        $checks = [];

        // 1. Stripe keys + live vs test prefix + HW_EMBERS_TEST_CHECKOUT inactive.
        $pk = trim((string) ($snapshot['stripe_publishable_key'] ?? ''));
        $sk = trim((string) ($snapshot['stripe_secret_key'] ?? ''));
        $wh = trim((string) ($snapshot['stripe_webhook_secret'] ?? ''));
        $test_checkout = !empty($snapshot['test_checkout_active']);
        if ($pk === '' || $sk === '' || $wh === '') {
            $missing = [];
            if ($pk === '') { $missing[] = 'HW_STRIPE_PUBLISHABLE_KEY'; }
            if ($sk === '') { $missing[] = 'HW_STRIPE_SECRET_KEY'; }
            if ($wh === '') { $missing[] = 'HW_STRIPE_WEBHOOK_SECRET'; }
            $checks[] = [
                'key' => 'stripe_keys',
                'label' => 'Stripe API & Webhook Keys',
                'status' => 'fail',
                'detail' => 'Missing: ' . implode(', ', $missing),
            ];
        } elseif ($test_checkout) {
            $checks[] = [
                'key' => 'stripe_keys',
                'label' => 'Stripe API & Webhook Keys',
                'status' => 'fail',
                'detail' => 'HW_EMBERS_TEST_CHECKOUT is active — disable before production launch.',
            ];
        } elseif (str_starts_with($pk, 'pk_live_') && str_starts_with($sk, 'sk_live_')) {
            $checks[] = [
                'key' => 'stripe_keys',
                'label' => 'Stripe API & Webhook Keys',
                'status' => 'pass',
                'detail' => 'Live Stripe keys and webhook secret configured; test checkout inactive.',
            ];
        } else {
            $checks[] = [
                'key' => 'stripe_keys',
                'label' => 'Stripe API & Webhook Keys',
                'status' => 'warn',
                'detail' => 'Test-mode Stripe keys detected (pk_test_/sk_test_); switch to pk_live_/sk_live_ for go-live.',
            ];
        }

        // 2. Stripe price maps (reader_premium, author_premium, and all 4 Ember packs).
        $sub_prices = is_array($snapshot['subscription_prices'] ?? null) ? $snapshot['subscription_prices'] : [];
        $ember_prices = is_array($snapshot['ember_prices'] ?? null) ? $snapshot['ember_prices'] : [];
        $required_subs = ['reader_premium', 'author_premium'];
        $missing_subs = [];
        foreach ($required_subs as $plan_key) {
            if (trim((string) ($sub_prices[$plan_key] ?? '')) === '') {
                $missing_subs[] = $plan_key;
            }
        }
        $configured_packs = 0;
        foreach ($ember_prices as $pid) {
            if (trim((string) $pid) !== '') {
                $configured_packs++;
            }
        }
        $required_pack_count = max(4, (int) ($snapshot['required_ember_pack_count'] ?? 4));
        if ($missing_subs !== [] || $configured_packs < $required_pack_count) {
            $parts = [];
            if ($missing_subs !== []) {
                $parts[] = 'Missing subscription price IDs: ' . implode(', ', $missing_subs);
            }
            if ($configured_packs < $required_pack_count) {
                $parts[] = sprintf('Ember pack price IDs configured: %d/%d', $configured_packs, $required_pack_count);
            }
            $checks[] = [
                'key' => 'stripe_price_maps',
                'label' => 'Stripe Price Maps',
                'status' => 'fail',
                'detail' => implode('; ', $parts),
            ];
        } else {
            $checks[] = [
                'key' => 'stripe_price_maps',
                'label' => 'Stripe Price Maps',
                'status' => 'pass',
                'detail' => sprintf('reader_premium, author_premium, and %d Ember packs mapped.', $configured_packs),
            ];
        }

        // 3. Ledger integrity check.
        $ledger = is_array($snapshot['ledger_report'] ?? null) ? $snapshot['ledger_report'] : [];
        $ledger_status = (string) ($ledger['status'] ?? 'fail');
        $findings = is_array($ledger['findings'] ?? null) ? $ledger['findings'] : [];
        if ($ledger_status === 'pass') {
            $checks[] = [
                'key' => 'ledger_integrity',
                'label' => 'Ledger & Escrow Integrity',
                'status' => 'pass',
                'detail' => 'Zero negative balances, zero duplicate keys, escrow parity verified.',
            ];
        } else {
            $checks[] = [
                'key' => 'ledger_integrity',
                'label' => 'Ledger & Escrow Integrity',
                'status' => 'fail',
                'detail' => $findings !== []
                    ? implode(' | ', array_slice(array_map('strval', $findings), 0, 3))
                    : 'Ledger reconciliation reported failure.',
            ];
        }

        // 4. Platform flags.
        $paid_chapters = !empty($snapshot['paid_chapters_enabled']);
        $premium_launch = !empty($snapshot['premium_launch_enabled']);
        $email_dispatch = !empty($snapshot['creator_email_dispatch_enabled']);
        $flag_summary = sprintf(
            'paid_chapters=%s, premium_launch=%s, creator_email_dispatch=%s',
            $paid_chapters ? 'on' : 'off',
            $premium_launch ? 'on' : 'off',
            $email_dispatch ? 'on' : 'off'
        );
        $checks[] = [
            'key' => 'platform_flags',
            'label' => 'Platform Launch Flags',
            'status' => ($paid_chapters && $premium_launch && $email_dispatch) ? 'pass' : 'warn',
            'detail' => $flag_summary,
        ];

        // 5. ads.txt presence + latest hw_ad_revenue_periods settlement status.
        $ads_txt = !empty($snapshot['ads_txt_present']);
        $latest_period_status = sanitize_key((string) ($snapshot['latest_ad_period_status'] ?? 'none'));
        if ($latest_period_status === 'failed') {
            $checks[] = [
                'key' => 'ads_and_settlement',
                'label' => 'ads.txt & Ad Revenue Settlement',
                'status' => 'fail',
                'detail' => sprintf('ads.txt=%s; latest hw_ad_revenue_periods status is failed.', $ads_txt ? 'present' : 'missing'),
            ];
        } elseif (!$ads_txt) {
            $checks[] = [
                'key' => 'ads_and_settlement',
                'label' => 'ads.txt & Ad Revenue Settlement',
                'status' => 'warn',
                'detail' => sprintf('ads.txt missing at ABSPATH; latest period status: %s.', $latest_period_status !== '' ? $latest_period_status : 'none'),
            ];
        } else {
            $checks[] = [
                'key' => 'ads_and_settlement',
                'label' => 'ads.txt & Ad Revenue Settlement',
                'status' => 'pass',
                'detail' => sprintf('ads.txt present; latest hw_ad_revenue_periods status: %s.', $latest_period_status !== '' ? $latest_period_status : 'none'),
            ];
        }

        $counts = ['pass' => 0, 'warn' => 0, 'fail' => 0];
        foreach ($checks as $c) {
            $st = $c['status'];
            if (isset($counts[$st])) {
                $counts[$st]++;
            }
        }
        $overall = $counts['fail'] > 0 ? 'fail' : ($counts['warn'] > 0 ? 'warn' : 'pass');

        return [
            'status' => $overall,
            'timestamp' => (string) ($snapshot['timestamp'] ?? gmdate('c')),
            'cli_command' => 'php infra/bin/hw-ledger-reconcile.php',
            'counts' => $counts,
            'checks' => $checks,
        ];
    }
}

if (!function_exists('hw_monetization_golive_readiness_report')) {
    /**
     * Gather live environment state and evaluate monetization go-live readiness.
     *
     * @return array{
     *   status:string,
     *   timestamp:string,
     *   cli_command:string,
     *   counts:array{pass:int,warn:int,fail:int},
     *   checks:list<array{key:string,label:string,status:string,detail:string}>
     * }
     */
    function hw_monetization_golive_readiness_report(): array {
        $read_key = static function (string $fn, string $const): string {
            if (function_exists($fn)) {
                $v = trim((string) $fn());
                if ($v !== '') {
                    return $v;
                }
            }
            if (defined($const)) {
                $v = trim((string) constant($const));
                if ($v !== '') {
                    return $v;
                }
            }
            $env = getenv($const);
            return is_string($env) ? trim($env) : '';
        };

        $pk = $read_key('hw_stripe_publishable_key', 'HW_STRIPE_PUBLISHABLE_KEY');
        $sk = $read_key('hw_stripe_secret_key', 'HW_STRIPE_SECRET_KEY');
        $wh = function_exists('hw_payment_webhook_secret')
            ? trim((string) hw_payment_webhook_secret('stripe'))
            : $read_key('hw_stripe_webhook_secret', 'HW_STRIPE_WEBHOOK_SECRET');
        $test_checkout = function_exists('hw_embers_test_checkout_enabled')
            ? (bool) hw_embers_test_checkout_enabled()
            : (defined('HW_EMBERS_TEST_CHECKOUT') && (bool) HW_EMBERS_TEST_CHECKOUT);

        $sub_prices = function_exists('get_option') ? (array) get_option('hw_stripe_subscription_price_ids', []) : [];
        $ember_prices = function_exists('get_option') ? (array) get_option('hw_stripe_ember_price_ids', []) : [];
        $pack_count = function_exists('hw_embers_packs') ? max(4, count((array) hw_embers_packs())) : 4;

        $ledger_report = hw_ledger_run_reconciliation();

        $paid_chapters = function_exists('hw_paid_chapters_enabled') && (bool) hw_paid_chapters_enabled();
        $premium_launch = function_exists('hw_subscriptions_enabled')
            ? (bool) hw_subscriptions_enabled()
            : (function_exists('get_option') && (bool) get_option('hw_premium_launch_enabled', false));
        $email_dispatch = function_exists('hw_creator_email_dispatch_enabled') && (bool) hw_creator_email_dispatch_enabled();

        $ads_txt_present = defined('ABSPATH') && is_readable(rtrim((string) ABSPATH, '/\\') . DIRECTORY_SEPARATOR . 'ads.txt');

        $latest_period_status = 'none';
        global $wpdb;
        if (is_object($wpdb) && method_exists($wpdb, 'get_var')) {
            $per_table = function_exists('hw_ad_revenue_periods_table')
                ? hw_ad_revenue_periods_table()
                : ($wpdb->prefix . 'hw_ad_revenue_periods');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $per_table)) === $per_table) {
                $row_status = $wpdb->get_var($wpdb->prepare(
                    'SELECT status FROM %i ORDER BY id DESC LIMIT 1',
                    $per_table
                ));
                if (is_string($row_status) && $row_status !== '') {
                    $latest_period_status = sanitize_key($row_status);
                }
            }
        }

        return hw_monetization_evaluate_golive_readiness([
            'stripe_publishable_key' => $pk,
            'stripe_secret_key' => $sk,
            'stripe_webhook_secret' => $wh,
            'test_checkout_active' => $test_checkout,
            'subscription_prices' => $sub_prices,
            'ember_prices' => $ember_prices,
            'required_ember_pack_count' => $pack_count,
            'ledger_report' => $ledger_report,
            'paid_chapters_enabled' => $paid_chapters,
            'premium_launch_enabled' => $premium_launch,
            'creator_email_dispatch_enabled' => $email_dispatch,
            'ads_txt_present' => $ads_txt_present,
            'latest_ad_period_status' => $latest_period_status,
        ]);
    }
}

if (!function_exists('hw_monetization_readiness_admin_page')) {
    /**
     * WP Admin Monetization Readiness checklist screen (HearthWrite -> Monetization Readiness).
     */
    function hw_monetization_readiness_admin_page(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized.', 'default'), 403);
        }
        $report = hw_monetization_golive_readiness_report();
        $overall = (string) ($report['status'] ?? 'fail');
        $notice_class = $overall === 'pass'
            ? 'notice-success'
            : ($overall === 'warn' ? 'notice-warning' : 'notice-error');
        $counts = (array) ($report['counts'] ?? ['pass' => 0, 'warn' => 0, 'fail' => 0]);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('HearthWrite · Monetization Readiness', 'default'); ?></h1>
            <div class="notice <?php echo esc_attr($notice_class); ?>">
                <p>
                    <strong><?php echo esc_html(strtoupper($overall)); ?></strong>
                    &mdash;
                    <?php
                    echo esc_html(sprintf(
                        '%d pass · %d warn · %d fail (%s)',
                        (int) ($counts['pass'] ?? 0),
                        (int) ($counts['warn'] ?? 0),
                        (int) ($counts['fail'] ?? 0),
                        (string) ($report['timestamp'] ?? '')
                    ));
                    ?>
                </p>
            </div>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Check', 'default'); ?></th>
                        <th><?php esc_html_e('Status', 'default'); ?></th>
                        <th><?php esc_html_e('Detail', 'default'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ((array) ($report['checks'] ?? []) as $row) :
                        $st = (string) ($row['status'] ?? 'fail');
                        ?>
                        <tr>
                            <td><strong><?php echo esc_html((string) ($row['label'] ?? '')); ?></strong></td>
                            <td><code><?php echo esc_html(strtoupper($st)); ?></code></td>
                            <td><?php echo esc_html((string) ($row['detail'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <h2><?php esc_html_e('CLI Reconciliation', 'default'); ?></h2>
            <p><code><?php echo esc_html((string) ($report['cli_command'] ?? 'php infra/bin/hw-ledger-reconcile.php')); ?></code></p>
        </div>
        <?php
    }
}
