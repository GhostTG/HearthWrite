<?php
/**
 * 0027 — Creative Moat tables: native author shout-out swaps, beta circles/redlines,
 * and spoiler-gated story arc recaps.
 *
 * Creates / alters:
 * - hw_author_shoutouts
 * - hw_beta_circles
 * - hw_beta_circle_members
 * - hw_beta_notes (adds note_kind, suggested_text, resolution_state columns if missing)
 * - hw_story_arc_recaps
 */

return [
    'label' => 'Creative moat: author shout-out swaps, beta circles/redlines & story arc recaps',
    'up' => static function () {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';

        if (!function_exists('hw_shoutouts_install') && is_readable($theme . '/studio/HearthWriteShoutouts.php')) {
            require_once $theme . '/studio/HearthWriteShoutouts.php';
        }
        if (!function_exists('hw_beta_preview_install_tables') && is_readable($theme . '/studio/HearthWriteBetaPreview.php')) {
            require_once $theme . '/studio/HearthWriteBetaPreview.php';
        }
        if (!function_exists('hw_beta_circles_install') && is_readable($theme . '/studio/HearthWriteBetaCircles.php')) {
            require_once $theme . '/studio/HearthWriteBetaCircles.php';
        }
        if (!function_exists('hw_reader_codex_install') && is_readable($theme . '/story-reader/HearthWriteReaderCodex.php')) {
            require_once $theme . '/story-reader/HearthWriteReaderCodex.php';
        }

        $ran = [];

        if (function_exists('hw_shoutouts_install')) {
            if (function_exists('delete_option')) {
                delete_option('hw_shoutouts_db_v');
            }
            hw_shoutouts_install();
            $ran[] = 'hw_shoutouts_install';
        }

        if (function_exists('hw_beta_preview_install_tables')) {
            hw_beta_preview_install_tables();
        }

        if (function_exists('hw_beta_circles_install')) {
            if (function_exists('delete_option')) {
                delete_option('hw_beta_circles_db_v');
            }
            hw_beta_circles_install();
            $ran[] = 'hw_beta_circles_install';
        }

        if (function_exists('hw_reader_codex_install')) {
            if (function_exists('delete_option')) {
                delete_option('hw_reader_codex_db_v');
            }
            hw_reader_codex_install();
            $ran[] = 'hw_reader_codex_install';
        }

        return [
            'installers' => $ran,
            'tables' => [
                'hw_author_shoutouts',
                'hw_beta_circles',
                'hw_beta_circle_members',
                'hw_story_arc_recaps',
            ],
        ];
    },
];
