<?php
/**
 * 0005 — Story trust reports: multi-reason column.
 *
 * Expands hw_trust_reports beyond stolen-work-only filings so hate speech,
 * harassment, spam, and related reasons can be stored and reviewed.
 */

return [
    'label' => 'Trust report reasons column',
    'up' => static function () {
        if (!function_exists('hw_story_trust_ensure_reports_table')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/story-reader/HearthWriteStoryTrust.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_story_trust_ensure_reports_table')) {
            throw new RuntimeException('hw_story_trust_ensure_reports_table() is unavailable');
        }
        delete_option('hw_trust_reports_db_ver');
        hw_story_trust_ensure_reports_table();
        return ['tables' => ['hw_trust_reports']];
    },
];
