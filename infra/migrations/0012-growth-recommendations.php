<?php
/**
 * 0012 — Hearth Recommendations (native author cross-promotion + mutual swaps).
 *
 * Adds:
 * - hw_story_recommendations (max 3 active recs per story, optional mutual swap requests, click attribution)
 */

return [
    'label' => 'Hearth Recommendations author cross-promotion table',
    'up' => static function () {
        if (!function_exists('hw_story_recs_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/discovery/HearthWriteStoryRecs.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_story_recs_install')) {
            throw new RuntimeException('hw_story_recs_install() is unavailable');
        }
        delete_option('hw_story_recs_db_version');
        hw_story_recs_install();

        return [
            'installers' => ['hw_story_recs_install'],
            'tables' => ['hw_story_recommendations'],
        ];
    },
];
