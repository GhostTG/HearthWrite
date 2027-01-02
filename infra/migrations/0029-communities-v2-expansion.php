<?php
/**
 * 0029 — Dark-Launched Communities v2 Expansion tables:
 * Reading Clubs (`hw_community_reading_clubs`, `hw_community_club_checkpoints`)
 * and Hearth Sprints (`hw_community_sprints`, `hw_community_sprint_entries`).
 *
 * All runtime endpoints and onboarding hooks remain dark-launched (flag OFF
 * by default via `hw_communities_v2_expansion_enabled()`).
 */

return [
    'label' => 'Communities v2 expansion (dark-launched): reading clubs, checkpoints & hearth sprints',
    'up' => static function () {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';

        if (!function_exists('hw_social_reading_clubs_install') && is_readable($theme . '/social/HearthWriteSocialReadingClubs.php')) {
            require_once $theme . '/social/HearthWriteSocialReadingClubs.php';
        }
        if (!function_exists('hw_social_sprints_install') && is_readable($theme . '/social/HearthWriteSocialSprints.php')) {
            require_once $theme . '/social/HearthWriteSocialSprints.php';
        }

        $ran = [];

        if (function_exists('hw_social_reading_clubs_install')) {
            if (function_exists('delete_option')) {
                delete_option('hw_social_reading_clubs_db_v');
            }
            hw_social_reading_clubs_install();
            $ran[] = 'hw_social_reading_clubs_install';
        }

        if (function_exists('hw_social_sprints_install')) {
            if (function_exists('delete_option')) {
                delete_option('hw_social_sprints_db_v');
            }
            hw_social_sprints_install();
            $ran[] = 'hw_social_sprints_install';
        }

        return [
            'installers' => $ran,
            'tables' => [
                'hw_community_reading_clubs',
                'hw_community_club_checkpoints',
                'hw_community_sprints',
                'hw_community_sprint_entries',
            ],
        ];
    },
];
