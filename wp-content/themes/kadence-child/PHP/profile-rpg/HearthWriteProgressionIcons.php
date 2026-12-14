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

if (!function_exists('hw_progression_ceramic_emblem_slug')) {
    /**
     * Map any Gamification v4 badge family key to its die-cut Satin Glazed Ceramic WebP emblem slug.
     * Mirrors frontend/src/shared/h3/badgeSymbols.ts.
     */
    function hw_progression_ceramic_emblem_slug($family, $locked = false) {
        if ($locked) {
            return 'lock';
        }
        $key = sanitize_key((string) $family);
        static $available = [
            'reader_chapters' => 'reader_chapters',
            'reader_completions' => 'reader_completions',
            'reader_streak' => 'reader_streak',
            'reader_explorer' => 'reader_explorer',
            'reader_reviewer' => 'reader_reviewer',
            'reader_community' => 'reader_community',
            'reader_prompts' => 'reader_prompts',
            'reader_prompt_votes' => 'reader_prompt_votes',
            'reader_prompt_streak' => 'reader_prompt_streak',
            'reader_prompt_place' => 'reader_prompt_place',
            'author_chapters' => 'author_chapters',
            'author_readers' => 'author_readers',
            'author_followers' => 'author_followers',
            'author_cadence' => 'author_cadence',
            'author_community' => 'author_community',
            'author_stories' => 'author_stories',
            // Aliases for upcoming v4 LDS / Laurel families until Phase 3-4 emblems ship.
            'author_writing_streak' => 'reader_streak',
            'author_prompts' => 'reader_prompts',
            'author_prompt_votes' => 'reader_prompt_votes',
            'author_prompt_streak' => 'reader_prompt_streak',
            'author_studio_play' => 'reader_reviewer',
            'laurel_finished_work' => 'reader_prompt_place',
            'laurel_prompt' => 'reader_prompt_place',
            'laurel_readers' => 'author_readers',
            'laurel_followers' => 'author_followers',
            // Live Phase 3 LDS Hexagon Craft Proof medallions.
            'lds_pov' => 'lds_pov',
            'lds_continuity' => 'lds_continuity',
            'lds_revision' => 'lds_revision',
            'lds_dialogue' => 'lds_dialogue',
            'lds_form' => 'lds_form',
            'lds_mechanics' => 'lds_revision',
            'lds_structure' => 'lds_form',
            'lds_editorial' => 'lds_pov',
            'lock' => 'lock',
        ];
        return $available[$key] ?? 'reader_chapters';
    }
}

if (!function_exists('hw_progression_render_faceted_seal')) {
    /**
     * Render a Gamification v4 Satin Glazed Ceramic & Metal Inlay bespoke badge seal.
     * Unlocked badges render their unique per-achievement tier WebP (`badges/{slug}-t{1..4}.webp`);
     * locked badges render the shape-coded frame (`circle|hex|oct`) + ceramic padlock.
     *
     * @param string $family Badge family key (falls back to reader_chapters).
     * @param 'circle'|'hex'|'oct' $shape Silhouette class (Milestone, Craft Proof, Laurel).
     * @param int $tier 0..4 (1=Bronze, 2=Silver, 3=Gold, 4=Ember)
     * @param bool $locked
     * @param int $size Pixel size.
     */
    function hw_progression_render_faceted_seal($family, $shape = 'circle', $tier = 1, $locked = false, $size = 78) {
        $shape = in_array($shape, ['circle', 'hex', 'oct'], true) ? $shape : 'circle';
        $tier = max(1, min(4, (int) ($tier > 0 ? $tier : 1)));
        $size = max(28, min(256, (int) $size));
        $base_uri = trailingslashit(get_stylesheet_directory_uri()) . 'assets/progression/ceramic/';

        if ($locked) {
            $frame_url = $base_uri . 'frames/' . $shape . '-t1.webp';
            $lock_url = $base_uri . 'emblems/lock.webp';
            $lock_size = (int) round($size * 0.44);
            $style = 'width:' . (int) $size . 'px;height:' . (int) $size . 'px;';

            return '<span class="hw-ceramic-seal hw-ceramic-seal--' . esc_attr($shape) . ' is-locked" style="' . esc_attr($style) . '" aria-hidden="true">'
                . '<img class="hw-ceramic-seal__frame" src="' . esc_url($frame_url) . '" alt="" width="' . (int) $size . '" height="' . (int) $size . '" loading="lazy" decoding="async" />'
                . '<img class="hw-ceramic-seal__emblem" src="' . esc_url($lock_url) . '" alt="" width="' . (int) $lock_size . '" height="' . (int) $lock_size . '" loading="lazy" decoding="async" />'
                . '</span>';
        }

        $slug = hw_progression_ceramic_emblem_slug($family, false);
        $badge_url = $base_uri . 'badges/' . $slug . '-t' . $tier . '.webp';
        $style = 'width:' . (int) $size . 'px;height:' . (int) $size . 'px;--hw-seal-mask:url(\'' . esc_url($badge_url) . '\');';

        return '<span class="hw-ceramic-seal hw-ceramic-seal--' . esc_attr($shape) . ' is-t' . (int) $tier . '" style="' . esc_attr($style) . '" aria-hidden="true">'
            . '<img class="hw-ceramic-seal__art" src="' . esc_url($badge_url) . '" alt="" width="' . (int) $size . '" height="' . (int) $size . '" loading="lazy" decoding="async" />'
            . '</span>';
    }
}
