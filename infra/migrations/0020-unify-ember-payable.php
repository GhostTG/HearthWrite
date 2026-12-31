<?php
/**
 * 0020 — Unify legacy `ember_payable` ledger rows into canonical `embers` account.
 *
 * Resolves the split-brain where creator earnings from Author Cosmetics, Completed
 * Arc Downloads, Chapter Ad Revshare, and Stripe Creator tips/memberships were
 * credited to `account_type = 'ember_payable'` while Wallet balances, Studio totals,
 * and Stripe Connect payouts read/debit `account_type = 'embers'`.
 *
 * Idempotent: safe to re-run at any time.
 */

return [
    'label' => 'Unify legacy ember_payable ledger entries into canonical embers account',
    'up' => static function () {
        if (!function_exists('hw_monetization_migrate_ember_payable_rows')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteMonetizationLedger.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_monetization_migrate_ember_payable_rows')) {
            throw new RuntimeException('hw_monetization_migrate_ember_payable_rows() is unavailable');
        }

        $res = hw_monetization_migrate_ember_payable_rows();
        return [
            'migrated_ember_payable' => (int) ($res['migrated'] ?? 0),
            'backfilled_hard_meta' => (int) ($res['backfilled_hard'] ?? 0),
            'tables' => ['hw_ledger_entries'],
        ];
    },
];
