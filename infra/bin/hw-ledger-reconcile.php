#!/usr/bin/env php
<?php
/**
 * Ledger and escrow reconciliation CLI.
 *
 * Delegates to `hw_ledger_run_reconciliation()` in HearthWriteMonetizationLedger.php
 * so CLI runs, daily WP-Cron checks, and the WP-Admin Ledger Health dashboard all
 * evaluate the exact same invariants:
 *
 *   negative_balances    nobody spent currency they did not have
 *   empty_keys           no row is unattributable to a logical event
 *   duplicate_keys       the UNIQUE index is intact
 *   ember_payable_unified zero legacy account_type=ember_payable rows remain
 *   escrow_ledger_parity every held escrow has its hold entry, and vice versa
 *   escrow_settlement    released and refunded escrows have their counterpart
 *   orphan_escrows       no escrow points at a calling that no longer exists
 *   unverifiable_keys    how much of the ledger has non-deterministic keys
 *   gate_readiness       paid chapters stay off until the plumbing is real
 *   webhook_posture      the receiver refuses events rather than trusting them + payment_events vs ledger
 *   risk_posture         frozen accounts & deficit debt tracking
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

if (!function_exists('hw_ledger_run_reconciliation')) {
    hw_reconcile_finish([
        'timestamp' => gmdate('c'),
        'status' => 'fail',
        'counts' => [],
        'checks' => ['prereq' => 'ledger primitives missing — enable the child loader'],
        'findings' => ['hw_ledger_run_reconciliation() is unavailable'],
    ], $verbose);
}

$report = hw_ledger_run_reconciliation();
update_option('hw_ledger_reconcile_last_report', $report, false);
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

    foreach ((array) ($report['counts'] ?? []) as $key => $value) {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $k => $v) {
                $parts[] = is_int($k) ? (string) $v : "{$k}={$v}";
            }
            printf("  %-24s %s\n", (string) $key, implode(' ', $parts) ?: '(none)');
            continue;
        }
        printf("  %-24s %s\n", (string) $key, (string) $value);
    }

    echo "\n";
    foreach ((array) ($report['checks'] ?? []) as $id => $detail) {
        printf("  [%s] %s\n", str_pad((string) $id, 22), (string) $detail);
    }

    if (!empty($report['findings'])) {
        echo "\nFindings:\n";
        foreach ((array) $report['findings'] as $finding) {
            echo "  - {$finding}\n";
        }
    }

    if ($verbose) {
        echo "\n" . wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    echo "\nWrote {$path}\n";
    exit(($report['status'] ?? 'fail') === 'pass' ? 0 : 1);
}
