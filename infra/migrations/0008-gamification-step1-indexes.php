<?php
/**
 * 0008 — Gamification Step 1 indexes.
 *
 * Adds:
 * - hw_tracking_state (reader_key, completed)
 * - hw_reader_interactions (reader_key, interaction_type)
 *
 * No new tables. Runs the existing installers after clearing their
 * per-module version options so dbDelta can add the keys.
 */

return [
    'label' => 'Gamification Step 1 reader indexes',
    'up' => static function () {
        $ran = [];

        if (!function_exists('hw_tracking_install_tables')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteTracking1.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_tracking_install_tables')) {
            throw new RuntimeException('hw_tracking_install_tables() is unavailable');
        }
        delete_option('hw_tracking_storage_version');
        hw_tracking_install_tables();
        $ran[] = 'hw_tracking_install_tables';

        if (!function_exists('hw_install_scalable_tables')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/core/HearthWriteCoreFoundation.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_install_scalable_tables')) {
            throw new RuntimeException('hw_install_scalable_tables() is unavailable');
        }
        delete_option('hw_scalable_storage_version');
        hw_install_scalable_tables();
        $ran[] = 'hw_install_scalable_tables';

        return [
            'installers' => $ran,
            'indexes' => [
                'hw_tracking_state.idx_reader_completed',
                'hw_reader_interactions.idx_reader_type',
            ],
        ];
    },
];
