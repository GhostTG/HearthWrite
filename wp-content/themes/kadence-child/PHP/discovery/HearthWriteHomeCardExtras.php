<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Relative "… ago" label for home update rows (real timestamps only).
 *
 * @param int|string $timestamp Unix timestamp (prefer chapter post_date_gmt via get_post_time U,true).
 * @param bool       $compact   When true: 2h ago / 3d ago; otherwise WP human_time_diff phrasing.
 */
function hw_home_format_relative_ago($timestamp, $compact = false): string {
    // Allow pre-1970 chapter post_date_gmt (negative Unix); only zero is "missing".
    if ($timestamp === '' || $timestamp === null || (int) $timestamp === 0) {
        return '';
    }
    $ts = (int) $timestamp;
    $now = (int) current_time('timestamp');
    if ($now < $ts) {
        $now = $ts;
    }
    $delta = $now - $ts;
    if ($delta < 60) {
        return __('just now', 'default');
    }
    // Compact only for recent windows; older (incl. classics) keep human_time_diff.
    if ($compact) {
        if ($delta < HOUR_IN_SECONDS) {
            $m = max(1, (int) floor($delta / MINUTE_IN_SECONDS));
            return sprintf(/* translators: %d: minutes */ __('%dm ago', 'default'), $m);
        }
        if ($delta < DAY_IN_SECONDS) {
            $h = max(1, (int) floor($delta / HOUR_IN_SECONDS));
            return sprintf(/* translators: %d: hours */ __('%dh ago', 'default'), $h);
        }
        if ($delta < WEEK_IN_SECONDS) {
            $d = max(1, (int) floor($delta / DAY_IN_SECONDS));
            return sprintf(/* translators: %d: days */ __('%dd ago', 'default'), $d);
        }
    }
    return sprintf(
        /* translators: %s: human time difference, e.g. "3 hours" */
        __('%s ago', 'default'),
        human_time_diff($ts, $now)
    );
}

/**
 * Relative label plus absolute title for a real chapter timestamp.
 * Zero is missing. Negative Unix times (pre-1970 classics) stay valid.
 *
 * @param int|string $timestamp
 * @return array{label:string,title:string}
 */
function hw_home_update_stamp($timestamp): array {
    $empty = ['label' => '', 'title' => ''];
    if ($timestamp === '' || $timestamp === null || (int) $timestamp === 0) {
        return $empty;
    }
    $ts = (int) $timestamp;
    $label = function_exists('hw_home_format_relative_ago') ? hw_home_format_relative_ago($ts, true) : '';
    $fmt = function_exists('get_option') ? (string) get_option('date_format') : '';
    if ($fmt === '') {
        $fmt = 'F j, Y';
    }
    $title = function_exists('wp_date') ? (string) wp_date($fmt, $ts) : '';
    return ['label' => $label, 'title' => $title];
}

