<?php
/**
 * 0014 — Self-Serve Affiliates (links & commission ledger tables).
 *
 * Adds:
 * - hw_affiliate_links (per-user referral code, tier, status, click/signup/conversion counters)
 * - hw_affiliate_commissions (idempotent Stripe commission ledger with 30-day hold & payouts)
 */

return [
    'label' => 'Self-Serve Affiliates links and commission ledger tables',
    'up' => static function () {
        if (!function_exists('hw_affiliates_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteAffiliates.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_affiliates_install')) {
            throw new RuntimeException('hw_affiliates_install() is unavailable');
        }
        delete_option('hw_affiliates_db_version');
        hw_affiliates_install();

        return [
            'installers' => ['hw_affiliates_install'],
            'tables' => ['hw_affiliate_links', 'hw_affiliate_commissions'],
        ];
    },
];
