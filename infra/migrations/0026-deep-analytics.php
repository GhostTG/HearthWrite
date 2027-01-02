<?php
/**
 * 0026 — Deep author analytics tables: chapter drop-off decile buckets and session attribution.
 *
 * Creates:
 * - hw_chapter_dropoff_buckets
 * - hw_tracking_session_attribution
 */

return [
    'label' => 'Deep author analytics: chapter drop-off buckets and session attribution',
    'up' => static function () {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        if (!function_exists('hw_analytics_deep_install') && is_readable($theme . '/studio/HearthWriteAnalyticsDeepData.php')) {
            require_once $theme . '/studio/HearthWriteAnalyticsDeepData.php';
        }

        $ran = [];
        if (function_exists('hw_analytics_deep_install')) {
            delete_option('hw_analytics_deep_db_v');
            hw_analytics_deep_install();
            $ran[] = 'hw_analytics_deep_install';
        }

        return [
            'installers' => $ran,
            'tables' => ['hw_chapter_dropoff_buckets', 'hw_tracking_session_attribution'],
        ];
    },
];
