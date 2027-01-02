<?php
/**
 * 0025 — Integrity hardening: persistent review discovery quarantine & moderation appeals.
 *
 * Updates:
 * - hw_story_reviews: adds discovery_quarantined TINYINT(1) and idx_story_quarantined
 * - hw_moderation_appeals: ensures moderation appeals table is installed via hw_moderation_install()
 */

return [
    'label' => 'Integrity hardening: review discovery quarantine and moderation appeals',
    'up' => static function () {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        if (!function_exists('hw_review_store_install') && is_readable($theme . '/story-reader/HearthWriteReviewStore.php')) {
            require_once $theme . '/story-reader/HearthWriteReviewStore.php';
        }
        if (!function_exists('hw_moderation_install') && is_readable($theme . '/core/HearthWriteModeration.php')) {
            require_once $theme . '/core/HearthWriteModeration.php';
        }

        $ran = [];
        if (function_exists('hw_review_store_install')) {
            delete_option('hw_review_store_version');
            hw_review_store_install();
            $ran[] = 'hw_review_store_install';
        }
        if (function_exists('hw_moderation_install')) {
            delete_option('hw_moderation_db_v');
            if (function_exists('hw_boot_flag_set')) {
                hw_boot_flag_set('moderation_db_v', '');
            }
            hw_moderation_install();
            $ran[] = 'hw_moderation_install';
        }

        return [
            'installers' => $ran,
            'tables' => ['hw_story_reviews', 'hw_moderation_appeals'],
        ];
    },
];
