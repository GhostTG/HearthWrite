<?php
/**
 * 0007 — Story Manager planning tables (entities, notes, links).
 *
 * Manuscript chapters stay on the chapter CPT. These tables hold private
 * planning objects for one story. Brief and chapter intent stay in post meta.
 */

return [
    'label' => 'Story Manager entities, notes, and links',
    'up' => static function () {
        if (!function_exists('hw_story_manager_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/studio/HearthWriteStoryManager.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_story_manager_install')) {
            throw new RuntimeException('hw_story_manager_install() is unavailable');
        }
        delete_option('hw_story_manager_db_v');
        hw_story_manager_install();
        return [
            'tables' => [
                'hw_story_manager_entities',
                'hw_story_manager_notes',
                'hw_story_manager_links',
            ],
        ];
    },
];
