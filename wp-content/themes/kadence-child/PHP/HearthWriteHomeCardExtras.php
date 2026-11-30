<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Relative "… ago" label for home update rows (real timestamps only).
 *
 * @param int|string $timestamp Unix timestamp.
 */
function hw_home_format_relative_ago($timestamp): string {
    $ts = (int) $timestamp;
    if ($ts <= 0) {
        return '';
    }
    $now = (int) current_time('timestamp');
    if ($now < $ts) {
        $now = $ts;
    }
    $delta = $now - $ts;
    if ($delta < 60) {
        return __('just now', 'default');
    }
    return sprintf(
        /* translators: %s: human time difference, e.g. "3 hours" */
        __('%s ago', 'default'),
        human_time_diff($ts, $now)
    );
}

