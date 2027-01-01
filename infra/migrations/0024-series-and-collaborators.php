<?php
/**
 * 0024 — Multi-book series and story co-author / editor collaborators.
 *
 * Creates:
 * - hw_series
 * - hw_series_items
 * - hw_story_collaborators
 */

return [
    'label' => 'Multi-book series and story collaborators',
    'up' => static function () {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        if (!function_exists('hw_series_install') && is_readable($theme . '/discovery/HearthWriteSeries.php')) {
            require_once $theme . '/discovery/HearthWriteSeries.php';
        }
        if (!function_exists('hw_collaborators_install') && is_readable($theme . '/studio/HearthWriteCollaborators.php')) {
            require_once $theme . '/studio/HearthWriteCollaborators.php';
        }

        $ran = [];
        if (function_exists('hw_series_install')) {
            delete_option('hw_series_db_v');
            hw_series_install();
            $ran[] = 'hw_series_install';
        }
        if (function_exists('hw_collaborators_install')) {
            delete_option('hw_collaborators_db_v');
            hw_collaborators_install();
            $ran[] = 'hw_collaborators_install';
        }

        return [
            'installers' => $ran,
            'tables' => ['hw_series', 'hw_series_items', 'hw_story_collaborators'],
        ];
    },
];
