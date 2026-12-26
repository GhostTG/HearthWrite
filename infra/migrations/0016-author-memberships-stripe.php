<?php
/**
 * 0016 — Extend hw_author_memberships for card-direct Stripe subscriptions.
 *
 * Adds:
 * - stripe_subscription_id (VARCHAR(128))
 * - billing_method (VARCHAR(16): 'stripe' | 'embers')
 * - price_cents (INT UNSIGNED)
 * - absorb_fee (TINYINT(1) UNSIGNED)
 * - cancel_at_period_end (TINYINT(1) UNSIGNED)
 * - idx_stripe_sub index on (stripe_subscription_id)
 *
 * Idempotent: safe to run multiple times via dbDelta + guarded column checks.
 */

return [
    'label' => 'Extend hw_author_memberships for Stripe recurring billing (90/10)',
    'up' => static function () {
        if (!function_exists('hw_author_memberships_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteAdvanceChapters.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_author_memberships_install')) {
            throw new RuntimeException('hw_author_memberships_install() is unavailable');
        }
        delete_option('hw_author_memberships_db_version');
        hw_author_memberships_install();

        return [
            'installers' => ['hw_author_memberships_install'],
            'tables' => ['hw_author_memberships'],
        ];
    },
];
