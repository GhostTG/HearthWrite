<?php
/**
 * 0002 — Story art tab tables.
 *
 * Fan submissions stay in hw_art_submissions. Public gallery rows are only
 * inserted into hw_story_art_tab on explicit author approval.
 */

return [
    'label' => 'Story art submissions and public art tab',
    'up' => static function () {
        if (!function_exists('hw_story_art_install')) {
            throw new RuntimeException('hw_story_art_install() is unavailable');
        }
        hw_story_art_install();
        return ['tables' => ['hw_art_submissions', 'hw_story_art_tab']];
    },
];
