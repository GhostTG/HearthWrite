<?php
/**
 * 0018 — 90% DRM-Free Completed-Arc Downloads tables.
 *
 * Adds:
 * - hw_arc_products (story_id, volume_id, author_id, price_cents, price_embers, absorb_fee, status)
 * - hw_arc_purchases (product_id, user_id, payment_ref, created_at)
 */

return [
    'label' => 'Completed-Arc DRM-Free EPUB products & purchases (90/10)',
    'up' => static function () {
        if (!function_exists('hw_arc_downloads_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteArcDownloads.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_arc_downloads_install')) {
            throw new RuntimeException('hw_arc_downloads_install() is unavailable');
        }
        delete_option('hw_arc_downloads_db_version');
        hw_arc_downloads_install();

        return [
            'installers' => ['hw_arc_downloads_install'],
            'tables' => ['hw_arc_products', 'hw_arc_purchases'],
        ];
    },
];
