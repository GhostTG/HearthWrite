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

if (!function_exists('hw_progression_a1_symbol_map')) {
    /**
     * Gamification v4 — A1 Faceted Relief two-tone vector paths (viewBox 0 0 64 64).
     * Mirrors frontend/src/shared/h3/badgeSymbols.ts.
     *
     * @return array<string, array{hi:list<string>,lo:list<string>,core?:list<string>}>
     */
    function hw_progression_a1_symbol_map() {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = [
            'reader_chapters' => [
                'hi' => ['M16 24 L29 27 V43 L16 40 Z', 'M19 21 L29 24 V26 L19 23 Z'],
                'lo' => ['M48 24 L35 27 V43 L48 40 Z', 'M45 21 L35 24 V26 L45 23 Z', 'M30.5 28 H33.5 V43 H30.5 Z'],
                'core' => ['M32 16 L35.5 20.5 L32 25 L28.5 20.5 Z'],
            ],
            'reader_completions' => [
                'hi' => ['M21 17 H32 V47 H21 L19 45 V19 Z', 'M24 22 H32 V26 H24 Z'],
                'lo' => ['M32 17 H43 L45 19 V45 L43 47 H32 Z', 'M32 22 H40 V26 H32 Z'],
                'core' => ['M41 29 H47 V35 H41 Z', 'M32 32 L35 35.5 L32 39 L29 35.5 Z'],
            ],
            'reader_streak' => [
                'hi' => ['M32 15 L24 29 L27 38 L32 41 V15 Z', 'M17 43 L32 46 V49 L17 46 Z'],
                'lo' => ['M32 15 L40 29 L37 38 L32 41 V15 Z', 'M47 43 L32 46 V49 L47 46 Z'],
                'core' => ['M32 25 L35.5 31.5 L32 36.5 L28.5 31.5 Z'],
            ],
            'reader_explorer' => [
                'hi' => ['M32 14 L35 29 L32 32 L29 29 Z', 'M14 32 L29 29 L32 32 L29 35 Z', 'M21 21 L29 27 L27 29 Z'],
                'lo' => ['M32 50 L35 35 L32 32 L29 35 Z', 'M50 32 L35 29 L32 32 L35 35 Z', 'M43 43 L35 37 L37 35 Z'],
                'core' => ['M32 28 L36 32 L32 36 L28 32 Z'],
            ],
            'reader_reviewer' => [
                'hi' => ['M41 17 L45 21 L29 37 L25 33 Z', 'M17 22 H31 V25 H17 Z', 'M17 28 H26 V31 H17 Z'],
                'lo' => ['M45 21 L47 23 L31 39 L29 37 Z', 'M25 33 L31 39 L20 44 Z', 'M17 44 H45 V47 H17 Z'],
                'core' => ['M43 16 L47 20 L43 24 L39 20 Z'],
            ],
            'reader_community' => [
                'hi' => ['M16 20 H36 V34 H24 L19 39 V34 H16 Z'],
                'lo' => ['M28 29 H48 V43 H45 V48 L40 43 H28 Z'],
                'core' => ['M32 27 L36 31 L32 35 L28 31 Z'],
            ],
            'author_chapters' => [
                'hi' => ['M18 19 H46 V25 H18 Z', 'M21 27 H32 V45 H21 Z'],
                'lo' => ['M32 27 H43 V45 H32 Z', 'M16 45 H48 V48 H16 Z'],
                'core' => ['M32 31 L36 35.5 L32 40 L28 35.5 Z'],
            ],
            'author_writing_streak' => [
                'hi' => ['M20 45 V30 L26 20 H32 V24 H28 L24 31 V45 Z', 'M32 25 L27 34 L32 41 V25 Z'],
                'lo' => ['M44 45 V30 L38 20 H32 V24 H36 L40 31 V45 Z', 'M32 25 L37 34 L32 41 V25 Z', 'M17 45 H47 V48 H17 Z'],
                'core' => ['M32 30 L35 34 L32 38 L29 34 Z'],
            ],
            'author_cadence' => [
                'hi' => ['M29 17 H32 V45 H21 Z'],
                'lo' => ['M32 17 H35 L43 45 H32 Z', 'M18 45 H46 V48 H18 Z'],
                'core' => ['M32 42 L43 22 L46 24 L35 44 Z', 'M41 21 L45 24 L42 28 L38 25 Z'],
            ],
            'author_stories' => [
                'hi' => ['M20 18 H32 V46 H20 Z', 'M17 23 H23 V26 H17 Z', 'M17 31 H23 V34 H17 Z', 'M17 39 H23 V42 H17 Z'],
                'lo' => ['M32 18 H40 V46 H32 Z'],
                'core' => ['M37 26 L46 18 L48 21 L39 29 Z', 'M45 16 L49 20 L45 24 L41 20 Z'],
            ],
            'reader_prompts' => [
                'hi' => ['M17 21 H47 L32 33 Z', 'M17 24 L32 35 V44 H17 Z'],
                'lo' => ['M47 24 L32 35 V44 H47 Z'],
                'core' => ['M32 29 L37 34 L32 39 L27 34 Z'],
            ],
            'reader_prompt_votes' => [
                'hi' => ['M30 15 H34 V24 H30 Z', 'M15 30 H24 V34 H15 Z', 'M19 19 L26 24 L24 26 L19 19 Z', 'M45 19 L40 26 L38 24 Z'],
                'lo' => ['M30 40 H34 V49 H30 Z', 'M40 30 H49 V34 H40 Z', 'M45 45 L38 40 L40 38 Z', 'M19 45 L24 38 L26 40 Z'],
                'core' => ['M32 25 L39 32 L32 39 L25 32 Z'],
            ],
            'reader_prompt_streak' => [
                'hi' => ['M18 30 H24 V46 H18 Z', 'M29 24 H32 V46 H29 Z', 'M40 30 H43 V46 H40 Z'],
                'lo' => ['M21 30 H24 V46 H21 Z', 'M32 24 H35 V46 H32 Z', 'M43 30 H46 V46 H43 Z'],
                'core' => ['M21 21 L23.5 25 L21 28.5 L18.5 25 Z', 'M32 15 L35 19.5 L32 23.5 L29 19.5 Z', 'M43 21 L45.5 25 L43 28.5 L40.5 25 Z'],
            ],
            'reader_prompt_place' => [
                'hi' => ['M32 14 L24 30 L29 41 H32 V14 Z', 'M17 24 L23 28 L20 33 L15 29 Z', 'M18 35 L24 38 L22 42 L16 39 Z'],
                'lo' => ['M32 14 L40 30 L35 41 H32 V14 Z', 'M47 24 L41 28 L44 33 L49 29 Z', 'M46 35 L40 38 L42 42 L48 39 Z', 'M24 44 H40 V47 H24 Z'],
                'core' => ['M32 25 L35.5 29.5 L32 34 L28.5 29.5 Z'],
            ],
            'author_community' => [
                'hi' => ['M19 46 V28 L27 19 H32 V24 H29 L24 29 V46 Z', 'M26 46 V34 L29 31 H32 V46 Z'],
                'lo' => ['M45 46 V28 L37 19 H32 V24 H35 L40 29 V46 Z', 'M38 46 V34 L35 31 H32 V46 Z', 'M16 46 H48 V49 H16 Z'],
                'core' => ['M32 23 L35.5 26.5 L32 30 L28.5 26.5 Z'],
            ],
            'author_readers' => [
                'hi' => ['M32 16 L18 32 L32 48 V43 L22.5 32 L32 21 Z', 'M32 23 L24.5 32 L32 41 V37 L28 32 L32 27 Z'],
                'lo' => ['M32 16 L46 32 L32 48 V43 L41.5 32 L32 21 Z', 'M32 23 L39.5 32 L32 41 V37 L36 32 L32 27 Z'],
                'core' => ['M32 27 L37 32 L32 37 L27 32 Z'],
            ],
            'author_followers' => [
                'hi' => ['M32 16 L16 32 L32 48 V42 L22 32 L32 22 Z'],
                'lo' => ['M32 16 L48 32 L32 48 V42 L42 32 L32 22 Z'],
                'core' => ['M32 24 L40 32 L32 40 L24 32 Z'],
            ],
            'lds_mechanics' => [
                'hi' => ['M21 18 H43 V24 H32 V42 H29 V24 H21 Z', 'M25 42 H32 V46 H25 Z'],
                'lo' => ['M32 24 H35 V42 H32 Z', 'M32 42 H39 V46 H32 Z'],
                'core' => ['M32 14 L35 17.5 L32 21 L29 17.5 Z'],
            ],
            'lds_pov' => [
                'hi' => ['M14 32 L24 22 H32 V26 H25 L19 32 L25 38 H32 V42 H24 Z'],
                'lo' => ['M50 32 L40 22 H32 V26 H39 L45 32 L39 38 H32 V42 H40 Z'],
                'core' => ['M32 26 L38 32 L32 38 L26 32 Z'],
            ],
            'lds_continuity' => [
                'hi' => ['M26 22 L34 27 V37 L26 42 L18 37 V27 Z M26 26 L21.5 29 V35 L26 38 L30.5 35 V29 Z'],
                'lo' => ['M38 22 L46 27 V37 L38 42 L30 37 V27 Z M38 26 L33.5 29 V35 L38 38 L42.5 35 V29 Z'],
                'core' => ['M32 28 L35.5 32 L32 36 L28.5 32 Z'],
            ],
            'lds_revision' => [
                'hi' => ['M28 18 H34 V46 H30 V33 H26 L21 28 V23 L26 18 Z'],
                'lo' => ['M36 18 H40 V46 H36 Z'],
                'core' => ['M20 42 L44 20 L47 23 L23 45 Z'],
            ],
            'laurel_finished_work' => [
                'hi' => ['M32 15 L25 29 L29 37 H32 V15 Z', 'M16 25 L26 30 V43 L16 39 Z', 'M14 29 L19 32 V36 L14 33 Z'],
                'lo' => ['M32 15 L39 29 L35 37 H32 V15 Z', 'M48 25 L38 30 V43 L48 39 Z', 'M50 29 L45 32 V36 L50 33 Z', 'M22 43 L32 47 L42 43 V46 L32 50 L22 46 Z'],
                'core' => ['M32 24 L35.5 28.5 L32 33 L28.5 28.5 Z'],
            ],
            'lock' => [
                'hi' => ['M26 29 V24 C26 20.5 28.5 18 32 18 V21 C30.2 21 29 22.3 29 24 V29 Z', 'M22 29 H32 V45 H22 Z'],
                'lo' => ['M38 29 V24 C38 20.5 35.5 18 32 18 V21 C33.8 21 35 22.3 35 24 V29 Z', 'M32 29 H42 V45 H32 Z'],
            ],
        ];
        return $map;
    }
}

if (!function_exists('hw_progression_render_faceted_seal')) {
    /**
     * Render a Gamification v4 A1 Faceted Relief SVG seal.
     *
     * @param string $family Badge family key (falls back to reader_chapters).
     * @param 'circle'|'hex'|'oct' $shape Silhouette class (Milestone, Craft Proof, Laurel).
     * @param int $tier 0..4
     * @param bool $locked
     * @param int $size Pixel size.
     */
    function hw_progression_render_faceted_seal($family, $shape = 'circle', $tier = 1, $locked = false, $size = 64) {
        $shape = in_array($shape, ['circle', 'hex', 'oct'], true) ? $shape : 'circle';
        $tier = max(0, min(4, (int) $tier));
        $size = max(24, min(256, (int) $size));
        $symbols = hw_progression_a1_symbol_map();
        $key = $locked ? 'lock' : sanitize_key((string) $family);
        $glyph = $symbols[$key] ?? $symbols['reader_chapters'];
        $state_class = $locked ? 'is-locked' : 'is-t' . max(1, $tier);

        if ($shape === 'circle') {
            $frame = '<path class="hw-a1-hi" d="M 11.5 52.5 A 29 29 0 0 1 52.5 11.5 L 48.3 15.7 A 23 23 0 0 0 15.7 48.3 Z"/>'
                . '<path class="hw-a1-lo" d="M 52.5 11.5 A 29 29 0 0 1 11.5 52.5 L 15.7 48.3 A 23 23 0 0 0 48.3 15.7 Z"/>'
                . '<circle class="hw-a1-well" cx="32" cy="32" r="23"/>';
        } elseif ($shape === 'hex') {
            $frame = '<polygon class="hw-a1-hi" points="32,3 57,17.5 51.8,20.5 32,9.2 12.2,20.5 12.2,43.5 7,46.5 7,17.5"/>'
                . '<polygon class="hw-a1-lo" points="57,17.5 57,46.5 32,61 7,46.5 12.2,43.5 32,54.8 51.8,43.5 51.8,20.5"/>'
                . '<polygon class="hw-a1-well" points="32,9.2 51.8,20.5 51.8,43.5 32,54.8 12.2,43.5 12.2,20.5"/>';
        } else {
            $frame = '<polygon class="hw-a1-hi" points="20,3 44,3 41.6,8.6 22.4,8.6 8.6,22.4 8.6,41.6 3,44 3,20"/>'
                . '<polygon class="hw-a1-lo" points="44,3 61,20 61,44 44,61 20,61 3,44 8.6,41.6 22.4,55.4 41.6,55.4 55.4,41.6 55.4,22.4 41.6,8.6"/>'
                . '<polygon class="hw-a1-well" points="22.4,8.6 41.6,8.6 55.4,22.4 55.4,41.6 41.6,55.4 22.4,55.4 8.6,41.6 8.6,22.4"/>';
        }

        $paths = '';
        foreach ($glyph['hi'] as $d) {
            $paths .= '<path class="hw-a1-hi" d="' . esc_attr($d) . '" fill-rule="evenodd"/>';
        }
        foreach ($glyph['lo'] as $d) {
            $paths .= '<path class="hw-a1-lo" d="' . esc_attr($d) . '" fill-rule="evenodd"/>';
        }
        if (!$locked && !empty($glyph['core'])) {
            foreach ($glyph['core'] as $d) {
                $paths .= '<path class="hw-a1-core" d="' . esc_attr($d) . '"/>';
            }
        }

        return '<span class="hw-a1-seal hw-a1-seal--' . esc_attr($shape) . ' ' . esc_attr($state_class) . '" style="width:' . (int) $size . 'px;height:' . (int) $size . 'px;" aria-hidden="true">'
            . '<svg viewBox="0 0 64 64" width="' . (int) $size . '" height="' . (int) $size . '" fill="none" xmlns="http://www.w3.org/2000/svg">'
            . $frame . $paths
            . '</svg></span>';
    }
}
