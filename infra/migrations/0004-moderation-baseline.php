<?php
/**
 * 0004 — Phase 1 moderation baseline (operator queue + audit trail).
 *
 * Central review queue for screening holds, text/pattern flags, and flat
 * user reports (weight defaults to 1 for Phase 2). Durable audit log for
 * approve/remove/ban actions (Phase 3 will reuse the same trail).
 */

return [
    'label' => 'Moderation baseline queue + audit',
    'up' => static function () {
        if (!function_exists('hw_moderation_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/core/HearthWriteModeration.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_moderation_install')) {
            throw new RuntimeException('hw_moderation_install() is unavailable');
        }
        delete_option('hw_moderation_db_v');
        hw_moderation_install();
        return ['tables' => ['hw_moderation_queue', 'hw_moderation_audit']];
    },
];
