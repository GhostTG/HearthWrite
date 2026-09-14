<?php
/**
 * Progression v2 icons — always loaded (Embers wallet, nav-adjacent fire motif).
 * Seals / medals / path panels stay in HearthWriteProgressionRender.php (lazy).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_progression_visual_v2_enabled')) {
    /**
     * Toggle v2 progression UI. Filter or define HW_PROGRESSION_VISUAL_V2.
     */
    function hw_progression_visual_v2_enabled($user_id = 0) {
        if (defined('HW_PROGRESSION_VISUAL_V2')) {
            return (bool) HW_PROGRESSION_VISUAL_V2;
        }
        return (bool) apply_filters('hw_progression_visual_v2_enabled', true, absint($user_id));
    }
}

if (!function_exists('hw_progression_motif_map')) {
    /** Stroke motifs for seals/medals — cream line art matching medal metals via currentColor. */
    function hw_progression_motif_map() {
        return [
            'book' => 'motif-book.svg',
            'bookmark' => 'motif-bookmark.svg',
            'calendar' => 'motif-calendar.svg',
            'campfire' => 'motif-campfire.svg',
            'chart' => 'motif-chart.svg',
            'chat' => 'motif-chat.svg',
            'compass' => 'motif-compass.svg',
            'eye' => 'motif-eye.svg',
            'feather' => 'motif-feather.svg',
            'fire' => 'motif-fire.svg',
            'heart' => 'motif-heart.svg',
            'lock' => 'motif-lock.svg',
            'moon' => 'motif-moon.svg',
            'quill' => 'motif-quill.svg',
            'sparkles' => 'motif-sparkles.svg',
            'star' => 'motif-star.svg',
            'sunrise' => 'motif-sunrise.svg',
            'tree' => 'motif-tree.svg',
            'trophy' => 'motif-trophy.svg',
            'users' => 'motif-users.svg',
        ];
    }
}

if (!function_exists('hw_progression_render_icon')) {
    function hw_progression_render_icon($name) {
        $name = sanitize_key((string) $name);
        static $svg_cache = [];
        $map = hw_progression_motif_map();
        if (isset($map[$name])) {
            if (!isset($svg_cache[$name])) {
                $path = get_stylesheet_directory() . '/assets/progression/icons/' . $map[$name];
                $raw = is_readable($path) ? (string) file_get_contents($path) : '';
                if ($raw !== '' && preg_match('/<svg\b[^>]*>.*<\/svg>/is', $raw, $m)) {
                    $svg = $m[0];
                    $svg = preg_replace('/\s(width|height)="[^"]*"/i', '', $svg, 2);
                    // Prefer currentColor so medal metals tint the motif (file default is parchment cream for <img>).
                    $svg = str_replace(['stroke="#FFF4E8"', "stroke='#FFF4E8'", 'fill="#FFF4E8"', "fill='#FFF4E8'"], ['stroke="currentColor"', 'stroke="currentColor"', 'fill="currentColor"', 'fill="currentColor"'], $svg);
                    $svg_cache[$name] = $svg;
                } else {
                    $svg_cache[$name] = '';
                }
            }
            if ($svg_cache[$name] !== '') {
                return '<span class="hw-prog-icon hw-prog-icon--' . esc_attr($name) . '" aria-hidden="true">' . $svg_cache[$name] . '</span>';
            }
        }
        if (function_exists('hw_icon')) {
            return hw_icon($name, 'hw-prog-icon');
        }
        if (function_exists('hw_profile_icon')) {
            return hw_profile_icon($name);
        }
        return '';
    }
}
