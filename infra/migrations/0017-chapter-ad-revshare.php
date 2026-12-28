<?php
/**
 * 0017 — 70% Net Chapter Ad Revenue Share tables.
 *
 * Adds:
 * - hw_chapter_ad_impressions (qualified chapter_top / chapter_bottom daily views)
 * - hw_ad_revenue_periods (monthly AdSense net revenue settlement ledger)
 */

return [
    'label' => 'Chapter Ad Revenue Share tables (70% net author pool)',
    'up' => static function () {
        if (!function_exists('hw_chapter_ad_revshare_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/monetization/HearthWriteChapterAdRevshare.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_chapter_ad_revshare_install')) {
            throw new RuntimeException('hw_chapter_ad_revshare_install() is unavailable');
        }
        delete_option('hw_chapter_ad_revshare_db_version');
        hw_chapter_ad_revshare_install();

        return [
            'installers' => ['hw_chapter_ad_revshare_install'],
            'tables' => ['hw_chapter_ad_impressions', 'hw_ad_revenue_periods'],
        ];
    },
];
