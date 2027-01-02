<?php
/**
 * 0028 — Reader Belonging tables: public followable curated shelves
 * (`hw_reader_list_follows`, `hw_reader_lists` slug/follower columns) and
 * early-reader founding cohort state.
 *
 * Creates / alters:
 * - hw_reader_list_follows
 * - hw_reader_lists (adds slug, follower_count, idx_public_followers if missing)
 * - Early-reader tables/columns via hw_early_readers_install() when available
 */

return [
    'label' => 'Reader belonging: public followable curated shelves & early-reader founding cohort',
    'up' => static function () {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';

        if (!function_exists('hw_public_shelves_install') && is_readable($theme . '/core/HearthWritePublicShelves.php')) {
            require_once $theme . '/core/HearthWritePublicShelves.php';
        }
        if (!function_exists('hw_early_readers_install') && is_readable($theme . '/story-reader/HearthWriteEarlyReaders.php')) {
            require_once $theme . '/story-reader/HearthWriteEarlyReaders.php';
        }

        $ran = [];

        if (function_exists('hw_public_shelves_install')) {
            if (function_exists('delete_option')) {
                delete_option('hw_public_shelves_db_v');
            }
            hw_public_shelves_install();
            $ran[] = 'hw_public_shelves_install';
        }

        if (function_exists('hw_early_readers_install')) {
            if (function_exists('delete_option')) {
                delete_option('hw_early_readers_db_v');
            }
            hw_early_readers_install();
            $ran[] = 'hw_early_readers_install';
        }

        return [
            'installers' => $ran,
            'tables' => [
                'hw_reader_list_follows',
            ],
        ];
    },
];
