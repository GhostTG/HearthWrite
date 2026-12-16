<?php
/**
 * 0011 — Solo Writing Activities ("The Studio") Private Output Archive.
 *
 * Adds:
 * - hw_activity_outputs (private solo writing activity outputs + Story Manager export ref)
 */

return [
    'label' => 'Solo Studio writing activities output archive',
    'up' => static function () {
        if (!function_exists('hw_studio_activities_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteStudioActivities.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_studio_activities_install')) {
            throw new RuntimeException('hw_studio_activities_install() is unavailable');
        }
        delete_option('hw_studio_activities_db_version');
        hw_studio_activities_install();

        return [
            'installers' => ['hw_studio_activities_install'],
            'tables' => ['hw_activity_outputs'],
        ];
    },
];
