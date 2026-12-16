<?php
/**
 * HearthWrite progress rounding — PHP mirror of JS/HearthWriteProgress.js.
 *
 * Rule: floor, clamped to 0..100, with a 1e-6 epsilon for float noise.
 * Never rounds up, so progress is never overstated; 100 only when complete.
 * Keep identical to window.HWProgress in JS/HearthWriteProgress.js.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_progress_pct')) {
    function hw_progress_pct($value): int
    {
        $n = is_numeric($value) ? (float) $value : 0.0;
        if (!is_finite($n) || $n <= 0) {
            return 0;
        }
        if ($n >= 100) {
            return 100;
        }
        return (int) min(100, max(0, floor($n + 1e-6)));
    }
}

if (!function_exists('hw_progress_book_pct')) {
    /**
     * Book % = ((ord - 1) + frac) / total * 100. $ord is 1-based, $frac 0..1.
     */
    function hw_progress_book_pct($ord, $total, $frac = 0): int
    {
        $t = (int) $total;
        if ($t <= 0) {
            return 0;
        }
        $o = max(1, (int) $ord);
        $f = min(1.0, max(0.0, (float) $frac));
        return hw_progress_pct((($o - 1) + $f) / $t * 100);
    }
}

if (!function_exists('hw_progress_register_script')) {
    /**
     * Registers the shared JS helper (handle 'kchw-hw-progress') and returns the handle.
     */
    function hw_progress_register_script(): string
    {
        $handle = 'kchw-hw-progress';
        if (!wp_script_is($handle, 'registered')) {
            $rel = 'JS/HearthWriteProgress.js';
            $uri = function_exists('kchw_hw_child_asset_uri') ? kchw_hw_child_asset_uri($rel) : get_stylesheet_directory_uri() . '/' . $rel;
            $ver = function_exists('kchw_hw_child_asset_ver') ? kchw_hw_child_asset_ver($rel) : '1';
            wp_register_script($handle, $uri, [], $ver, true);
        }
        return $handle;
    }
}
