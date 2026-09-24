<?php
/**
 * 0003 — Story art NSFW self-tag column.
 *
 * Submitters can mark fan art NSFW. Public gallery blurs those images until
 * a viewer chooses to reveal them. Does not replace automated screening.
 */

return [
    'label' => 'Story art NSFW flag on submissions',
    'up' => static function () {
        if (!function_exists('hw_story_art_install')) {
            throw new RuntimeException('hw_story_art_install() is unavailable');
        }
        // Force re-run: install early-returns when option matches; bump is in 1.1.0.
        delete_option('hw_story_art_db_v');
        hw_story_art_install();
        return ['tables' => ['hw_art_submissions'], 'columns' => ['is_nsfw']];
    },
];
