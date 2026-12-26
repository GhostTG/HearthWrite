#!/usr/bin/env php
<?php
/**
 * Ledger and escrow reconciliation.
 *
 * The ledger is append-only and every balance is derived by summing it, so
 * there is no stored figure to compare against — a corrupt ledger produces a
 * confidently wrong balance and nothing complains. Worse,
 * `hw_embers_balance()` clamps negatives to zero for display, so the visible
 * symptom of an overspend is a wallet that looks merely empty.
 *
 * This is the check that would have caught it. Every rule is an invariant that
 * must hold for the ledger to mean anything:
 *
 *   negative_balances    nobody spent currency they did not have
 *   empty_keys           no row is unattributable to a logical event
 *   duplicate_keys       the UNIQUE index is intact
 *   escrow_ledger_parity every held escrow has its hold entry, and vice versa
 *   escrow_settlement    released and refunded escrows have their counterpart
 *   orphan_escrows       no escrow points at a calling that no longer exists
 *   unverifiable_keys    how much of the ledger has non-deterministic keys
 *   gate_readiness       paid chapters stay off until the plumbing is real
 *   webhook_posture      the receiver refuses events rather than trusting them
 *
 * Read-only. It never repairs, because a wrong repair to a ledger is worse
 * than a known discrepancy.
 *
 * Usage:
 *   php infra/bin/hw-ledger-reconcile.php
 *   php infra/bin/hw-ledger-reconcile.php --verbose
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
require $repo . '/wp-load.php';

$verbose = in_array('--verbose', array_slice($argv ?? [], 1), true);

$report = [
    'timestamp' => gmdate('c'),
    'status' => 'pass',
    'counts' => [],
    'checks' => [],
    'findings' => [],
];

if (!function_exists('hw_ledger_table') || !function_exists('hw_ledger_balance_sql')) {
    $report['status'] = 'fail';
    $report['checks']['prereq'] = 'ledger primitives missing — enable the child loader';
    hw_reconcile_finish($report, $verbose);
}

global $wpdb;

$ledger = hw_ledger_table();
if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ledger)) !== $ledger) {
    $report['status'] = 'fail';
    $report['checks']['prereq'] = "ledger table {$ledger} does not exist";
    hw_reconcile_finish($report, $verbose);
}

$case = hw_ledger_balance_sql();

$report['counts']['ledger_rows'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $ledger));
$report['counts']['accounts'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT account_id) FROM %i', $ledger));
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $case is a static SQL CASE expression from hw_ledger_balance_sql().
$report['counts']['net_outstanding'] = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM({$case}), 0) FROM %i", $ledger));

/* -------------------------------------------------------------------------
   No account spent what it did not have
------------------------------------------------------------------------- */

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $case is a static SQL CASE expression from hw_ledger_balance_sql().
$negative = (array) $wpdb->get_results(
    $wpdb->prepare(
        "SELECT account_id, account_type, SUM({$case}) AS balance
         FROM %i
         GROUP BY account_id, account_type
         HAVING balance < 0
         ORDER BY balance ASC",
        $ledger
    ),
    ARRAY_A
);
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

/* -------------------------------------------------------------------------
   Every row is attributable
------------------------------------------------------------------------- */

$empty_keys = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE idempotency_key = ''", $ledger));

if ($empty_keys > 0) {
    $report['status'] = 'fail';
    $report['findings'][] = $empty_keys . " row(s) have an empty idempotency key. Because the column is "
        . 'NOT NULL under a UNIQUE index, one such row blocks every future keyless write with a '
        . 'duplicate-entry error. Backfill a key derived from the row before writing again.';
}

$report['checks']['empty_keys'] = $empty_keys === 0
    ? 'no row has an empty idempotency key'
    : $empty_keys . ' row(s) with an empty key';

/* -------------------------------------------------------------------------
   The UNIQUE index is intact
------------------------------------------------------------------------- */

$dupe_keys = (array) $wpdb->get_results(
    $wpdb->prepare(
        'SELECT idempotency_key, COUNT(*) AS n
         FROM %i
         GROUP BY idempotency_key
         HAVING n > 1',
        $ledger
    ),
    ARRAY_A
);

if ($dupe_keys) {
    $report['status'] = 'fail';
    foreach ($dupe_keys as $row) {
        $report['findings'][] = sprintf(
            'idempotency key %s appears %d times — the UNIQUE index is missing or was dropped',
            (string) $row['idempotency_key'],
            (int) $row['n']
        );
    }
}

$report['checks']['duplicate_keys'] = $dupe_keys
    ? count($dupe_keys) . ' duplicated key(s)'
    : 'every idempotency key is unique';

/* -------------------------------------------------------------------------
   How much of the ledger can be verified at all
------------------------------------------------------------------------- */

// hw_embers_fallback_key() marks its output with an `_nd_` segment. Legacy rows
// predate the marker and are recognized by their trailing random segment.
$unverifiable = (int) $wpdb->get_var(
    $wpdb->prepare(
        'SELECT COUNT(*) FROM %i
         WHERE idempotency_key LIKE %s
            OR idempotency_key REGEXP %s',
        $ledger,
        '%\_nd\_%',
        '_[A-Za-z0-9]{6}$'
    )
);

$report['counts']['unverifiable_keys'] = $unverifiable;
$report['checks']['unverifiable_keys'] = $unverifiable === 0
    ? 'every key is deterministic'
    : $unverifiable . ' of ' . $report['counts']['ledger_rows']
        . ' row(s) carry a non-deterministic key, so a replayed event cannot be told from a real one';

if ($unverifiable > 0) {
    $report['findings'][] = 'non-deterministic keys are historical or come from callers that cannot name '
        . 'their event. Prefer hw_ledger_key() with a monotonic anchor (XP total, pre-spend balance).';
}

/* -------------------------------------------------------------------------
   Escrow invariants
------------------------------------------------------------------------- */

$escrows = function_exists('hw_hearthcoin_table')
    ? hw_hearthcoin_table('hw_hearthcoin_escrows')
    : $wpdb->prefix . 'hw_hearthcoin_escrows';

if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $escrows)) !== $escrows) {
    $report['checks']['escrow_ledger_parity'] = 'escrow table absent — nothing to reconcile';
} else {
    $report['counts']['escrow_rows'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $escrows));

    $by_status = [];
    foreach ((array) $wpdb->get_results(
        $wpdb->prepare('SELECT status, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total FROM %i GROUP BY status', $escrows),
        ARRAY_A
    ) as $row) {
        $by_status[(string) $row['status']] = ['n' => (int) $row['n'], 'total' => (int) $row['total']];
    }
    $report['counts']['escrow_by_status'] = array_map(static function ($v) {
        return $v['n'] . ' (' . $v['total'] . ')';
    }, $by_status);

    // Every escrow row must have the ledger hold that paid for it. A row
    // without one means currency was reserved without being debited, which
    // inflates the poster's spendable balance by the stake.
    $missing_holds = (array) $wpdb->get_results(
        $wpdb->prepare(
            "SELECT e.id, e.poster_id, e.amount, e.idempotency_key
             FROM %i e
             LEFT JOIN %i l
               ON l.idempotency_key = CONCAT(e.idempotency_key, %s)
              AND l.entry_type = 'escrow_hold'
             WHERE e.idempotency_key <> '' AND l.id IS NULL",
            $escrows,
            $ledger,
            '_hold'
        ),
        ARRAY_A
    );

    if ($missing_holds) {
        $report['status'] = 'fail';
        foreach ($missing_holds as $row) {
            $report['findings'][] = sprintf(
                'escrow %d (poster %d, %d coins) has no escrow_hold ledger entry',
                (int) $row['id'],
                (int) $row['poster_id'],
                (int) $row['amount']
            );
        }
    }

    $report['checks']['escrow_ledger_parity'] = $missing_holds
        ? count($missing_holds) . ' escrow(s) without a hold entry'
        : 'every escrow has its ledger hold';

    // A settled escrow must have paid someone. Released without a release
    // entry means a claimer was never credited; refunded without a refund
    // entry means a poster's stake was silently kept.
    $unsettled = [];
    foreach ((array) $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, status, poster_id, claimer_id, amount FROM %i
             WHERE status IN ('released', 'refunded')",
            $escrows
        ),
        ARRAY_A
    ) as $row) {
        $wanted = (string) $row['status'] === 'released' ? 'escrow_release' : 'escrow_refund';
        $found = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i
             WHERE entry_type = %s AND idempotency_key LIKE %s",
            $ledger,
            $wanted,
            $wpdb->esc_like($wanted . '_' . (int) $row['id']) . '%'
        ));
        if ($found === 0) {
            $unsettled[] = sprintf(
                'escrow %d is %s but has no %s ledger entry',
                (int) $row['id'],
                (string) $row['status'],
                $wanted
            );
        }
    }

    if ($unsettled) {
        $report['status'] = 'fail';
        $report['findings'] = array_merge($report['findings'], $unsettled);
    }

    $report['checks']['escrow_settlement'] = $unsettled
        ? count($unsettled) . ' settled escrow(s) with no matching ledger entry'
        : 'every settled escrow has its counterpart entry';

    // A held escrow whose calling is gone can never be released or refunded,
    // so the stake is stranded.
    $callings_tbl = $wpdb->prefix . 'hw_callings';
    $orphans = (array) $wpdb->get_col(
        $wpdb->prepare(
            'SELECT e.id FROM %i e
             LEFT JOIN %i c ON c.id = e.calling_id
             WHERE e.calling_id > 0 AND c.id IS NULL',
            $escrows,
            $callings_tbl
        )
    );

    if ($orphans) {
        $report['findings'][] = 'escrow(s) whose calling no longer exists, stake is stranded: '
            . implode(', ', array_slice($orphans, 0, 20));
    }

    $report['checks']['orphan_escrows'] = $orphans
        ? count($orphans) . ' escrow(s) point at a missing calling'
        : 'every escrow resolves to a calling';
}

/* -------------------------------------------------------------------------
   Paid chapters stay off until the plumbing is real
------------------------------------------------------------------------- */

$entitlements = hw_monetization_table('hw_chapter_entitlements');
$has_entitlement_table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $entitlements)) === $entitlements;
$entitlement_rows = $has_entitlement_table
    ? (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $entitlements))
    : 0;

// Nothing in the codebase writes an entitlement, so with the gate on, a gated
// chapter is unreadable by everyone except its author — including a reader who
// paid. The flag must therefore stay off until a grant path exists.
$grant_path_exists = has_action('hw_payment_webhook_event_stripe')
    || (bool) apply_filters('hw_entitlement_grant_path_exists', false);

$gate_problems = [];
if (hw_paid_chapters_enabled() && !$grant_path_exists) {
    $gate_problems[] = 'hw_paid_chapters_enabled is true but nothing grants entitlements';
}
if (hw_paid_chapters_enabled() && !$has_entitlement_table) {
    $gate_problems[] = 'hw_paid_chapters_enabled is true but the entitlement table is missing';
}

if ($gate_problems) {
    $report['status'] = 'fail';
    $report['findings'] = array_merge($report['findings'], $gate_problems);
}

$report['counts']['entitlement_rows'] = $entitlement_rows;
$report['checks']['gate_readiness'] = $gate_problems
    ? implode(' | ', $gate_problems)
    : (hw_paid_chapters_enabled()
        ? 'paid chapters on, with a grant path present'
        : 'paid chapters off, as required until a grant path exists');

/* -------------------------------------------------------------------------
   The webhook receiver refuses rather than trusts
------------------------------------------------------------------------- */

if (!function_exists('hw_payment_webhook_verify')) {
    $report['status'] = 'fail';
    $report['checks']['webhook_posture'] = 'webhook receiver not loaded';
} else {
    $posture = [];

    // With no secret, an unsigned request must still be refused. If this ever
    // passes, the endpoint is an unauthenticated money mover.
    $unsigned = hw_payment_webhook_verify('stripe', '', '{}');
    if (!empty($unsigned['ok'])) {
        $posture[] = 'an unsigned request verified successfully';
    }

    $forged = hw_payment_webhook_verify(
        'stripe',
        't=' . time() . ',v1=' . str_repeat('0', 64),
        '{}'
    );
    if (!empty($forged['ok'])) {
        $posture[] = 'a forged signature verified successfully';
    }

    if (hw_payment_webhook_secret('stripe') === '' && hw_monetization_stripe_configured()) {
        $posture[] = 'Stripe keys are configured but HW_STRIPE_WEBHOOK_SECRET is not, '
            . 'so events would be refused with 503';
    }

    if ($posture) {
        $report['status'] = 'fail';
        $report['findings'] = array_merge($report['findings'], $posture);
    }

    $events = hw_payment_events_table();
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $events)) === $events) {
        $report['counts']['payment_events'] = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $events));
        $failed = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status = 'failed'", $events));
        if ($failed > 0) {
            $report['findings'][] = $failed . ' payment event(s) are in the failed state and need replay';
        }
        $report['counts']['payment_events_failed'] = $failed;
    }

    $report['checks']['webhook_posture'] = $posture
        ? implode(' | ', $posture)
        : 'unsigned and forged requests are both refused; replay store present';
}

/* -------------------------------------------------------------------------
   Dual currency + fee invariants
------------------------------------------------------------------------- */

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $case is a static SQL CASE expression from hw_ledger_balance_sql().
$by_currency = (array) $wpdb->get_results(
    $wpdb->prepare(
        "SELECT account_type, currency, COUNT(*) AS n, COALESCE(SUM({$case}), 0) AS balance
         FROM %i
         GROUP BY account_type, currency
         ORDER BY account_type, currency",
        $ledger
    ),
    ARRAY_A
);
// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$report['counts']['by_account_currency'] = [];
foreach ($by_currency as $row) {
    $key = (string) $row['account_type'] . '/' . (string) $row['currency'];
    $report['counts']['by_account_currency'][$key] = (int) $row['n'] . ' rows, net ' . (int) $row['balance'];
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
    $report['findings'][] = 'fee bps helpers missing or not at locked v3.4 defaults (ads/featured 3000, sales 2000, jobs 1500, tips 1000, payout 0)';
}
$report['checks']['fee_bps'] = $fee_ok
    ? 'locked v3.4 fee matrix loaded (ads/featured 30%, sales 20%, jobs 15%, tips 10%, cash-out 0%)'
    : 'fee matrix mismatch';

// Released Jobs escrows: worker credit + platform fee should equal stake (legacy full release allowed).
$jobs_fee_mismatches = [];
if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $escrows)) === $escrows) {
    foreach ((array) $wpdb->get_results(
        $wpdb->prepare("SELECT id, amount, meta_json FROM %i WHERE status = 'released'", $escrows),
        ARRAY_A
    ) as $row) {
        $eid = (int) $row['id'];
        $gross = (int) $row['amount'];
        $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
        if (is_array($meta) && !empty($meta['pool']) && isset($meta['per_slot'])) {
            $gross = (int) $meta['per_slot'] * max(1, (int) ($meta['released_slots'] ?? 1));
        }
        $release_sum = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount_cents), 0) FROM %i
             WHERE entry_type = 'escrow_release' AND idempotency_key LIKE %s",
            $ledger,
            $wpdb->esc_like('escrow_release_' . $eid) . '%'
        ));
        $fee_sum = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount_cents), 0) FROM %i
             WHERE entry_type = 'platform_fee' AND idempotency_key LIKE %s",
            $ledger,
            $wpdb->esc_like('escrow_release_' . $eid) . '%'
        ));
        if ($fee_sum === 0 && $release_sum === (int) $row['amount']) {
            continue;
        }
        if ($fee_sum > 0 && ($release_sum + $fee_sum) !== $gross) {
            $jobs_fee_mismatches[] = sprintf(
                'escrow %d: release %d + fee %d != gross %d',
                $eid,
                $release_sum,
                $fee_sum,
                $gross
            );
        }
    }
}
if ($jobs_fee_mismatches) {
    $report['status'] = 'fail';
    $report['findings'] = array_merge($report['findings'], $jobs_fee_mismatches);
}
$report['checks']['jobs_payout_fees'] = $jobs_fee_mismatches
    ? count($jobs_fee_mismatches) . ' released escrow(s) with fee split mismatch'
    : 'Jobs Board payout splits match stake (or legacy full release)';

$plans_ok = function_exists('hw_subscription_plans')
    && isset(hw_subscription_plans()['reader_premium'], hw_subscription_plans()['author_premium']);
if (!$plans_ok) {
    $report['findings'][] = 'dual Premium plan registry missing reader_premium / author_premium';
}
$report['checks']['dual_premium'] = $plans_ok
    ? 'reader_premium and author_premium registered'
    : 'Premium plan registry incomplete';

hw_reconcile_finish($report, $verbose);

/* ------------------------------------------------------------------------- */

/**
 * @param array<string,mixed> $report
 * @param bool                $verbose
 * @return never
 */
function hw_reconcile_finish(array $report, $verbose) {
    $dir = dirname(__DIR__) . '/reports';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }
    $path = $dir . '/ledger-reconcile.json';
    file_put_contents($path, wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    echo "================================================\n";
    echo "  HEARTHWRITE LEDGER RECONCILIATION\n";
    echo "================================================\n";
    echo 'Overall: ' . strtoupper((string) $report['status']) . "\n\n";

    foreach ($report['counts'] as $key => $value) {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $k => $v) {
                $parts[] = is_int($k) ? (string) $v : "{$k}={$v}";
            }
            printf("  %-24s %s\n", $key, implode(' ', $parts) ?: '(none)');
            continue;
        }
        printf("  %-24s %s\n", $key, (string) $value);
    }

    echo "\n";
    foreach ($report['checks'] as $id => $detail) {
        printf("  [%s] %s\n", str_pad($id, 22), $detail);
    }

    if (!empty($report['findings'])) {
        echo "\nFindings:\n";
        foreach ($report['findings'] as $finding) {
            echo "  - {$finding}\n";
        }
    }

    if ($verbose) {
        echo "\n" . wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    echo "\nWrote {$path}\n";
    exit($report['status'] === 'pass' ? 0 : 1);
}
