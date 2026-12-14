<?php
/**
 * 0009 — Gamification v4 Phase 2: Hardened Ledger & Daily Streaks / Freezes.
 *
 * Adds:
 * - hw_progression_totals (authoritative per-track XP + 7-day anti-demotion grace)
 * - hw_streaks (read / write / prompt streaks + banked freezes + earned graces)
 * - hw_streak_freeze_purchases (monthly shared cap ledger across Wisps & Embers)
 * - hw_progression_log columns (award_class, day_key) + user_track_day_reason index
 */

return [
    'label' => 'Gamification v4 hardened ledger and streak freeze tables',
    'up' => static function () {
        if (!function_exists('hw_progression_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteProgression.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_progression_install')) {
            throw new RuntimeException('hw_progression_install() is unavailable');
        }
        delete_option('hw_progression_db_version');
        hw_progression_install();

        return [
            'installers' => ['hw_progression_install'],
            'tables' => [
                'hw_progression_log',
                'hw_progression_totals',
                'hw_streaks',
                'hw_streak_freeze_purchases',
            ],
        ];
    },
];
