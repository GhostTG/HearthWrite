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

if (!function_exists('hw_progression_badge_meta')) {
    /**
     * Map any Gamification v5 badge family key to its 3D sculptural SVG centerpiece,
     * per-line center-well engraving pattern, and default silhouette.
     * Mirrors frontend/src/shared/h3/badgeSymbols.ts.
     * @param mixed $family
     * @return mixed
     */
    function hw_progression_badge_meta($family) {
        $key = sanitize_key((string) $family);
        static $map = [
            'reader_chapters' => ['emblem' => 'open_tome', 'line' => 'hearthside', 'shape' => 'circle'],
            'reader_completions' => ['emblem' => 'clasp_volume', 'line' => 'hearthside', 'shape' => 'circle'],
            'reader_streak' => ['emblem' => 'hearth_arch', 'line' => 'hearthside', 'shape' => 'circle'],
            'reader_explorer' => ['emblem' => 'compass_rose', 'line' => 'hearthside', 'shape' => 'circle'],
            'reader_reviewer' => ['emblem' => 'wax_seal', 'line' => 'hearthside', 'shape' => 'circle'],
            'reader_community' => ['emblem' => 'hearth_lantern', 'line' => 'community', 'shape' => 'circle'],
            'reader_prompts' => ['emblem' => 'nib_inkwell', 'line' => 'community', 'shape' => 'circle'],
            'reader_prompt_votes' => ['emblem' => 'ballot_scales', 'line' => 'community', 'shape' => 'circle'],
            'reader_prompt_streak' => ['emblem' => 'hourglass', 'line' => 'community', 'shape' => 'circle'],
            'reader_prompt_place' => ['emblem' => 'nib_inkwell', 'line' => 'laurel', 'shape' => 'oct'],
            'author_chapters' => ['emblem' => 'manuscript_stack', 'line' => 'hearthwright', 'shape' => 'circle'],
            'author_readers' => ['emblem' => 'reading_lamp', 'line' => 'hearthwright', 'shape' => 'circle'],
            'author_followers' => ['emblem' => 'heraldic_pennant', 'line' => 'hearthwright', 'shape' => 'circle'],
            'author_writing_streak' => ['emblem' => 'hearth_arch', 'line' => 'hearthwright', 'shape' => 'circle'],
            'author_cadence' => ['emblem' => 'metronome', 'line' => 'hearthwright', 'shape' => 'circle'],
            'author_stories' => ['emblem' => 'open_tome', 'line' => 'hearthwright', 'shape' => 'circle'],
            'author_prompts' => ['emblem' => 'nib_inkwell', 'line' => 'community', 'shape' => 'circle'],
            'author_prompt_votes' => ['emblem' => 'ballot_scales', 'line' => 'community', 'shape' => 'circle'],
            'author_prompt_streak' => ['emblem' => 'hourglass', 'line' => 'community', 'shape' => 'circle'],
            'author_community' => ['emblem' => 'hearth_lantern', 'line' => 'community', 'shape' => 'circle'],
            'author_studio_play' => ['emblem' => 'wax_seal', 'line' => 'hearthwright', 'shape' => 'circle'],
            'lds_pov' => ['emblem' => 'optical_loupe', 'line' => 'lds', 'shape' => 'hex'],
            'lds_continuity' => ['emblem' => 'clockwork_gears', 'line' => 'lds', 'shape' => 'hex'],
            'lds_revision' => ['emblem' => 'drafting_dividers', 'line' => 'lds', 'shape' => 'hex'],
            'lds_dialogue' => ['emblem' => 'resonant_chimes', 'line' => 'lds', 'shape' => 'hex'],
            'lds_form' => ['emblem' => 'armillary_sphere', 'line' => 'lds', 'shape' => 'hex'],
            'lds_mechanics' => ['emblem' => 'drafting_dividers', 'line' => 'lds', 'shape' => 'hex'],
            'lds_structure' => ['emblem' => 'armillary_sphere', 'line' => 'lds', 'shape' => 'hex'],
            'lds_editorial' => ['emblem' => 'optical_loupe', 'line' => 'lds', 'shape' => 'hex'],
            'laurel_finished_work' => ['emblem' => 'open_tome', 'line' => 'laurel', 'shape' => 'oct'],
            'laurel_prompt' => ['emblem' => 'nib_inkwell', 'line' => 'laurel', 'shape' => 'oct'],
            'laurel_readers' => ['emblem' => 'reading_lamp', 'line' => 'laurel', 'shape' => 'oct'],
            'laurel_followers' => ['emblem' => 'heraldic_pennant', 'line' => 'laurel', 'shape' => 'oct'],
            'lock' => ['emblem' => 'padlock', 'line' => 'hearthside', 'shape' => 'circle'],
        ];
        return $map[$key] ?? $map['reader_chapters'];
    }
}

if (!function_exists('hw_progression_svg_polar')) {
    /**
     * @param mixed $cx
     * @param mixed $cy
     * @param mixed $deg
     * @param mixed $r
     * @return mixed
     */
    function hw_progression_svg_polar($cx, $cy, $r, $deg) {
        $rad = deg2rad($deg - 90);
        return [round($cx + $r * cos($rad), 2), round($cy + $r * sin($rad), 2)];
    }
}

if (!function_exists('hw_progression_svg_poly_arr')) {
    /**
     * @param mixed $cx
     * @param mixed $cy
     * @param mixed $offset_deg
     * @param mixed $r
     * @param mixed $sides
     * @return mixed
     */
    function hw_progression_svg_poly_arr($cx, $cy, $r, $sides, $offset_deg = 0.0) {
        $out = [];
        for ($i = 0; $i < $sides; $i++) {
            $out[] = hw_progression_svg_polar($cx, $cy, $r, $offset_deg + (360.0 / $sides) * $i);
        }
        return $out;
    }
}

if (!function_exists('hw_progression_svg_poly_points')) {
    /**
     * @param mixed $cx
     * @param mixed $cy
     * @param mixed $offset_deg
     * @param mixed $r
     * @param mixed $sides
     * @return mixed
     */
    function hw_progression_svg_poly_points($cx, $cy, $r, $sides, $offset_deg = 0.0) {
        $pts = [];
        foreach (hw_progression_svg_poly_arr($cx, $cy, $r, $sides, $offset_deg) as $p) {
            $pts[] = $p[0] . ',' . $p[1];
        }
        return implode(' ', $pts);
    }
}

if (!function_exists('hw_progression_svg_render_well_pattern')) {
    /**
     * @param mixed $line
     * @param mixed $locked
     * @param mixed $p
     * @param mixed $tier
     * @return mixed
     */
    function hw_progression_svg_render_well_pattern($line, $p, $tier, $locked) {
        $cx = 180;
        $cy = 180;
        if ($locked || $tier === 1) {
            return '<circle cx="180" cy="180" r="66" fill="none" stroke="' . $p['engrave'] . '" stroke-width="0.65" stroke-opacity="0.18"/>';
        }
        $op = $tier === 2 ? 0.2 : ($tier === 3 ? 0.28 : 0.34);
        if ($line === 'hearthside') {
            $d1 = '';
            for ($i = 0; $i <= 120; $i++) {
                $t = ($i / 120) * M_PI * 2;
                $r = 67 + 7 * sin(16 * $t);
                $d1 .= ($i === 0 ? 'M' : 'L') . round($cx + $r * cos($t), 2) . ',' . round($cy + $r * sin($t), 2);
            }
            $out = '<path d="' . $d1 . 'Z" fill="none" stroke="' . $p['engrave'] . '" stroke-width="0.85" stroke-opacity="' . $op . '"/>';
            if ($tier >= 3) {
                $d2 = '';
                for ($i = 0; $i <= 100; $i++) {
                    $t = ($i / 100) * M_PI * 2;
                    $r = 53 + 5.5 * sin(12 * $t + M_PI / 12);
                    $d2 .= ($i === 0 ? 'M' : 'L') . round($cx + $r * cos($t), 2) . ',' . round($cy + $r * sin($t), 2);
                }
                $out .= '<path d="' . $d2 . 'Z" fill="none" stroke="' . $p['engrave'] . '" stroke-width="0.7" stroke-opacity="' . round($op * 0.78, 2) . '"/>';
            }
            return $out;
        }
        if ($line === 'hearthwright') {
            $out = '';
            for ($k = -80; $k <= 80; $k += 18) {
                $out .= '<line x1="' . ($cx + $k - 84) . '" y1="' . ($cy - 84) . '" x2="' . ($cx + $k + 84) . '" y2="' . ($cy + 84) . '" stroke="' . $p['engrave'] . '" stroke-width="0.65" stroke-opacity="' . round($op * 0.78, 2) . '"/>';
                $out .= '<line x1="' . ($cx + $k + 84) . '" y1="' . ($cy - 84) . '" x2="' . ($cx + $k - 84) . '" y2="' . ($cy + 84) . '" stroke="' . $p['engrave'] . '" stroke-width="0.65" stroke-opacity="' . round($op * 0.72, 2) . '"/>';
            }
            return $out . '<circle cx="180" cy="180" r="72" fill="none" stroke="' . $p['engrave'] . '" stroke-width="0.85" stroke-opacity="' . $op . '"/>';
        }
        if ($line === 'lds') {
            $out = '';
            $r = 13.0;
            $dx = $r * 1.5;
            $dy = $r * sqrt(3);
            for ($col = -5; $col <= 5; $col++) {
                for ($row = -5; $row <= 5; $row++) {
                    $hx = $cx + $col * $dx;
                    $hy = $cy + $row * $dy + ((abs($col) % 2 === 1) ? $dy / 2 : 0);
                    if ((($hx - $cx) ** 2 + ($hy - $cy) ** 2) < 78 * 78) {
                        $out .= '<polygon points="' . hw_progression_svg_poly_points($hx, $hy, $r, 6, 30) . '" fill="none" stroke="' . $p['engrave'] . '" stroke-width="0.65" stroke-opacity="' . round($op * 0.82, 2) . '"/>';
                    }
                }
            }
            return $out;
        }
        if ($line === 'laurel') {
            $out = '';
            for ($i = 0; $i < 12; $i++) {
                $pt = hw_progression_svg_polar($cx, $cy, 42, $i * 30);
                $out .= '<circle cx="' . $pt[0] . '" cy="' . $pt[1] . '" r="30" fill="none" stroke="' . $p['engrave'] . '" stroke-width="0.68" stroke-opacity="' . round($op * 0.85, 2) . '"/>';
            }
            return $out . '<circle cx="180" cy="180" r="72" fill="none" stroke="' . $p['engrave'] . '" stroke-width="0.8" stroke-opacity="' . $op . '"/>';
        }
        $out = '';
        for ($i = 0; $i < 16; $i++) {
            $pt = hw_progression_svg_polar($cx, $cy, 62, $i * 22.5);
            $out .= '<circle cx="' . $pt[0] . '" cy="' . $pt[1] . '" r="10.5" fill="none" stroke="' . $p['engrave'] . '" stroke-width="0.72" stroke-opacity="' . round($op * 0.85, 2) . '"/>';
        }
        return $out . '<circle cx="180" cy="180" r="73" fill="none" stroke="' . $p['engrave'] . '" stroke-width="0.75" stroke-opacity="' . $op . '"/>';
    }
}

if (!function_exists('hw_progression_svg_render_outer_frame')) {
    /**
     * @param mixed $locked
     * @param mixed $p
     * @param mixed $shape
     * @param mixed $tier
     * @param mixed $uid
     * @return mixed
     */
    function hw_progression_svg_render_outer_frame($uid, $shape, $p, $tier, $locked) {
        $cx = 180;
        $cy = 180;
        $t = $locked ? 1 : $tier;
        $bezel = ($t === 4) ? "url(#{$uid}-accent)" : "url(#{$uid}-gold)";
        $accent = ($t === 4) ? "url(#{$uid}-gold)" : "url(#{$uid}-accent)";
        $st = $p['stroke'];

        if ($shape === 'circle') {
            if ($t === 1) {
                return '<circle cx="180" cy="180" r="94" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="1.1"/>'
                    . '<circle cx="180" cy="180" r="86" fill="url(#' . $uid . '-gold-inv)" stroke="' . $st . '" stroke-width="0.75"/>';
            }
            if ($t === 2) {
                return '<g filter="url(#' . $uid . '-soft-lift)"><polygon points="156,82 180,52 204,82" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="0.95"/><polygon points="156,278 204,278 180,308" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="0.95"/></g>'
                    . '<circle cx="180" cy="180" r="102" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="1.1"/>'
                    . '<circle cx="180" cy="180" r="93" fill="url(#' . $uid . '-gold-inv)" stroke="' . $st . '" stroke-width="0.8"/>';
            }
            $r_col = ($t === 4) ? 128 : 119;
            $details = '';
            for ($i = 0; $i < 8; $i++) {
                $d1 = -22.5 + $i * 45;
                $d2 = $d1 + 45;
                $mid = ($d1 + $d2) / 2;
                if ($i % 2 === 1) {
                    if ($t === 4) {
                        $p1 = hw_progression_svg_polar($cx, $cy, 121, $d1 + 10);
                        $p2 = hw_progression_svg_polar($cx, $cy, 121, $d2 - 10);
                        $p3 = hw_progression_svg_polar($cx, $cy, 110, $d2 - 10);
                        $p4 = hw_progression_svg_polar($cx, $cy, 110, $d1 + 10);
                        $details .= '<path d="M' . $p1[0] . ',' . $p1[1] . ' A121,121 0 0,1 ' . $p2[0] . ',' . $p2[1] . ' L' . $p3[0] . ',' . $p3[1] . ' A110,110 0 0,0 ' . $p4[0] . ',' . $p4[1] . ' Z" fill="#170602" stroke="' . $p['engrave'] . '" stroke-width="0.75" stroke-opacity="0.7"/>';
                    }
                } else {
                    $is_v = ($i === 0 || $i === 4);
                    $r_pk = ($t === 4) ? ($is_v ? 156 : 146) : ($is_v ? 140 : 132);
                    $span = $is_v ? 14 : 12;
                    $a1 = hw_progression_svg_polar($cx, $cy, $r_col - 1, $mid - $span);
                    $a2 = hw_progression_svg_polar($cx, $cy, $r_col - 1, $mid + $span);
                    $b1 = hw_progression_svg_polar($cx, $cy, 102, $mid - $span - 1.5);
                    $b2 = hw_progression_svg_polar($cx, $cy, 102, $mid + $span + 1.5);
                    $pk = hw_progression_svg_polar($cx, $cy, $r_pk, $mid);
                    $gA = hw_progression_svg_polar($cx, $cy, 113, $mid);
                    $gB = hw_progression_svg_polar($cx, $cy, $r_pk - 16, $mid);
                    $gL = hw_progression_svg_polar($cx, $cy, (113 + $r_pk - 16) / 2, $mid - 4);
                    $gR = hw_progression_svg_polar($cx, $cy, (113 + $r_pk - 16) / 2, $mid + 4);
                    $details .= '<path d="M' . $b1[0] . ',' . $b1[1] . ' L' . $a1[0] . ',' . $a1[1] . ' L' . $pk[0] . ',' . $pk[1] . ' L' . $a2[0] . ',' . $a2[1] . ' L' . $b2[0] . ',' . $b2[1] . ' A102,102 0 0,0 ' . $b1[0] . ',' . $b1[1] . ' Z" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.95"/>'
                        . '<polygon points="' . $gA[0] . ',' . $gA[1] . ' ' . $gL[0] . ',' . $gL[1] . ' ' . $gB[0] . ',' . $gB[1] . ' ' . $gR[0] . ',' . $gR[1] . '" fill="url(#' . $uid . '-core)" stroke="' . $st . '" stroke-width="0.7"/>';
                }
            }
            return (($t === 4) ? '<circle cx="180" cy="180" r="140" fill="none" stroke="' . $accent . '" stroke-width="1.4" stroke-opacity="0.55" stroke-dasharray="16 8 3 8"/>' : '')
                . '<circle cx="180" cy="180" r="' . $r_col . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="1.1"/>'
                . '<circle cx="180" cy="180" r="' . ($r_col - 4) . '" fill="url(#' . $uid . '-recess)" stroke="' . $p['engrave'] . '" stroke-width="0.65" stroke-opacity="0.5"/>'
                . '<g filter="url(#' . $uid . '-soft-lift)">' . $details . '</g>'
                . '<circle cx="180" cy="180" r="102" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="1.1"/>'
                . '<circle cx="180" cy="180" r="94" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.8"/>'
                . '<circle cx="180" cy="180" r="89" fill="url(#' . $uid . '-gold-inv)" stroke="' . $st . '" stroke-width="0.75"/>';
        }

        if ($shape === 'hex') {
            if ($t === 1) {
                return '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 96, 6, 0) . '" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="1.1"/>'
                    . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 88, 6, 0) . '" fill="url(#' . $uid . '-gold-inv)" stroke="' . $st . '" stroke-width="0.75"/>';
            }
            if ($t === 2) {
                return '<g filter="url(#' . $uid . '-soft-lift)"><polygon points="154,91 180,54 206,91" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="0.95"/><polygon points="154,269 206,269 180,306" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="0.95"/></g>'
                    . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 104, 6, 0) . '" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="1.1"/>'
                    . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 94, 6, 0) . '" fill="url(#' . $uid . '-gold-inv)" stroke="' . $st . '" stroke-width="0.8"/>';
            }
            $R = ($t === 4) ? 126 : 118;
            $xW = round($R * cos(M_PI / 6), 2);
            $yH = $R / 2;
            $dxF = ($t === 4) ? 26 : 18;
            $dyS = round($dxF * tan(M_PI / 6), 2);
            $guards = '';
            foreach ([-1, 1] as $dir) {
                $x0 = $cx + $dir * $xW;
                $x1 = $cx + $dir * ($xW + $dxF);
                $xIn = $cx + $dir * ($xW + $dxF - 8);
                $guards .= '<polygon points="' . $x0 . ',' . ($cy - $yH) . ' ' . $x1 . ',' . ($cy - $yH + $dyS) . ' ' . $x1 . ',' . ($cy + $yH - $dyS) . ' ' . $x0 . ',' . ($cy + $yH) . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.95"/>';
                if ($t === 4) {
                    $guards .= '<polygon points="' . $x0 . ',' . ($cy - $yH + 10) . ' ' . $xIn . ',' . ($cy - $yH + $dyS + 6) . ' ' . $xIn . ',' . ($cy + $yH - $dyS - 6) . ' ' . $x0 . ',' . ($cy + $yH - 10) . '" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="0.8"/>';
                }
                $guards .= '<polygon points="' . ($cx + $dir * ($xW + $dxF * 0.46)) . ',170 ' . ($cx + $dir * ($xW + $dxF * 0.72)) . ',180 ' . ($cx + $dir * ($xW + $dxF * 0.46)) . ',190 ' . ($cx + $dir * ($xW + $dxF * 0.2)) . ',180" fill="url(#' . $uid . '-core)" stroke="' . $st . '" stroke-width="0.7"/>';
            }
            $topY = $cy - $R;
            $botY = $cy + $R;
            $gD = round(34 * tan(M_PI / 6), 2);
            $pk = ($t === 4) ? 32 : 24;
            return '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, $R, 6, 0) . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="1.1"/>'
                . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, $R - 5, 6, 0) . '" fill="url(#' . $uid . '-recess)" stroke="' . $p['engrave'] . '" stroke-width="0.65" stroke-opacity="0.55"/>'
                . '<g filter="url(#' . $uid . '-soft-lift)">' . $guards
                . '<polygon points="' . ($cx - 34) . ',' . ($topY + $gD) . ' ' . $cx . ',' . ($topY - $pk) . ' ' . ($cx + 34) . ',' . ($topY + $gD) . ' ' . $cx . ',' . $topY . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.95"/>'
                . '<polygon points="' . ($cx - 34) . ',' . ($botY - $gD) . ' ' . $cx . ',' . $botY . ' ' . ($cx + 34) . ',' . ($botY - $gD) . ' ' . $cx . ',' . ($botY + $pk) . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.95"/>'
                . '</g>'
                . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 104, 6, 0) . '" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="1.1"/>'
                . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 96, 6, 0) . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.8"/>'
                . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 91, 6, 0) . '" fill="url(#' . $uid . '-gold-inv)" stroke="' . $st . '" stroke-width="0.75"/>';
        }

        // Octagon (Strict 45-degree Jeweler Setting)
        if ($t === 1) {
            return '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 96, 8, 22.5) . '" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="1.1"/>'
                . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 88, 8, 22.5) . '" fill="url(#' . $uid . '-gold-inv)" stroke="' . $st . '" stroke-width="0.75"/>';
        }
        $yF = round(104 * cos(M_PI / 8), 2);
        $xH = round(104 * sin(M_PI / 8), 2);
        $topY = round($cy - $yF, 2);
        $botY = round($cy + $yF, 2);
        if ($t === 2) {
            return '<g filter="url(#' . $uid . '-soft-lift)"><polygon points="' . ($cx - $xH + 4) . ',' . $topY . ' ' . $cx . ',' . ($topY - 26) . ' ' . ($cx + $xH - 4) . ',' . $topY . '" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="0.95"/><polygon points="' . ($cx - $xH + 4) . ',' . $botY . ' ' . ($cx + $xH - 4) . ',' . $botY . ' ' . $cx . ',' . ($botY + 26) . '" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="0.95"/></g>'
                . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 104, 8, 22.5) . '" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="1.1"/>'
                . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 94, 8, 22.5) . '" fill="url(#' . $uid . '-gold-inv)" stroke="' . $st . '" stroke-width="0.8"/>';
        }
        $rOut = ($t === 4) ? 130 : 122;
        $claws = '';
        if ($t === 4) {
            for ($i = 0; $i < 8; $i++) {
                $deg = 22.5 + $i * 45;
                $pA = hw_progression_svg_polar($cx, $cy, 102, $deg - 4.8);
                $pB = hw_progression_svg_polar($cx, $cy, 130, $deg - 2.8);
                $pC = hw_progression_svg_polar($cx, $cy, 139, $deg);
                $pD = hw_progression_svg_polar($cx, $cy, 130, $deg + 2.8);
                $pE = hw_progression_svg_polar($cx, $cy, 102, $deg + 4.8);
                $claws .= '<polygon points="' . $pA[0] . ',' . $pA[1] . ' ' . $pB[0] . ',' . $pB[1] . ' ' . $pC[0] . ',' . $pC[1] . ' ' . $pD[0] . ',' . $pD[1] . ' ' . $pE[0] . ',' . $pE[1] . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.85"/>';
            }
        }
        $vMid = hw_progression_svg_poly_arr($cx, $cy, ($t === 4) ? 116 : 112, 8, 22.5);
        $laurels = '';
        foreach ([0, 1, 2, 4, 5, 6] as $fi) {
            $a = $vMid[$fi];
            $b = $vMid[($fi + 1) % 8];
            $isR = ($fi <= 2);
            $s = $isR ? $b : $a;
            $e = $isR ? $a : $b;
            $ang = rad2deg(atan2($e[1] - $s[1], $e[0] - $s[0])) + 90;
            foreach ([0.22, 0.5, 0.78] as $frac) {
                $lx = round($s[0] + ($e[0] - $s[0]) * $frac, 2);
                $ly = round($s[1] + ($e[1] - $s[1]) * $frac, 2);
                foreach ([[18, ($t === 4) ? 20 : 17], [-18, ($t === 4) ? 17 : 14]] as $pair) {
                    $L = $pair[1];
                    $W = round($L * 0.27, 2);
                    $laurels .= '<g transform="translate(' . $lx . ',' . $ly . ') rotate(' . round($ang + $pair[0], 2) . ')"><polygon points="0,0 ' . (-$W) . ',' . round(-$L * 0.42, 2) . ' 0,' . (-$L) . ' ' . $W . ',' . round(-$L * 0.42, 2) . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.75"/></g>';
                }
            }
        }
        $tPk = ($t === 4) ? 50 : 34;
        $bPk = ($t === 4) ? 46 : 32;
        return '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, $rOut, 8, 22.5) . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="1.1"/>'
            . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, $rOut - 4, 8, 22.5) . '" fill="url(#' . $uid . '-recess)" stroke="' . $p['engrave'] . '" stroke-width="0.65" stroke-opacity="0.55"/>'
            . '<g filter="url(#' . $uid . '-soft-lift)">' . $laurels . $claws
            . '<polygon points="' . ($cx - $xH) . ',' . $topY . ' ' . ($cx - $xH + 11) . ',' . ($topY - $tPk * 0.6) . ' ' . $cx . ',' . ($topY - $tPk) . ' ' . ($cx + $xH - 11) . ',' . ($topY - $tPk * 0.6) . ' ' . ($cx + $xH) . ',' . $topY . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.95"/>'
            . '<polygon points="' . $cx . ',' . ($topY - $tPk * 0.64) . ' ' . ($cx + 7) . ',' . ($topY - $tPk * 0.34) . ' ' . $cx . ',' . ($topY - 5) . ' ' . ($cx - 7) . ',' . ($topY - $tPk * 0.34) . '" fill="url(#' . $uid . '-core)" stroke="' . $st . '" stroke-width="0.7"/>'
            . '<polygon points="' . ($cx - $xH) . ',' . $botY . ' ' . ($cx + $xH) . ',' . $botY . ' ' . ($cx + $xH - 8) . ',' . ($botY + $bPk * 0.52) . ' ' . $cx . ',' . ($botY + $bPk) . ' ' . ($cx - $xH + 8) . ',' . ($botY + $bPk * 0.52) . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.95"/>'
            . '<polygon points="' . $cx . ',' . ($botY + 6) . ' ' . ($cx + 7) . ',' . ($botY + $bPk * 0.4) . ' ' . $cx . ',' . ($botY + $bPk * 0.68) . ' ' . ($cx - 7) . ',' . ($botY + $bPk * 0.4) . '" fill="url(#' . $uid . '-core)" stroke="' . $st . '" stroke-width="0.7"/>'
            . '</g>'
            . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 104, 8, 22.5) . '" fill="' . $bezel . '" stroke="' . $st . '" stroke-width="1.1"/>'
            . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 96, 8, 22.5) . '" fill="' . $accent . '" stroke="' . $st . '" stroke-width="0.8"/>'
            . '<polygon points="' . hw_progression_svg_poly_points($cx, $cy, 91, 8, 22.5) . '" fill="url(#' . $uid . '-gold-inv)" stroke="' . $st . '" stroke-width="0.75"/>';
    }
}

if (!function_exists('hw_progression_svg_render_emblem')) {
    /**
     * @param mixed $emblem
     * @param mixed $p
     * @param mixed $tier
     * @param mixed $uid
     * @return mixed
     */
    function hw_progression_svg_render_emblem($uid, $emblem, $p, $tier) {
        $st = $p['stroke'];
        switch ($emblem) {
            case 'open_tome':
                $pen = ($tier >= 3)
                    ? '<path d="M174,193 L222,155 L226,160 L178,198 Z" fill="#1a0903" fill-opacity="0.32"/>'
                      . '<path d="M186,184 L226,144 L222,139 L181,179 Z" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.95"/>'
                      . '<path d="M170,192 L181,189 L186,184 L181,179 L176,183 Z" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.9"/>'
                    : '';
                return '<g filter="url(#' . $uid . '-shadow)">'
                    . '<path d="M122,216 L180,224 L238,216 L238,222 L180,230 L122,222 Z" fill="#291008" stroke="' . $st . '" stroke-width="0.85"/>'
                    . '<path d="M122,154 L180,162 L238,154 L238,216 L180,224 L122,216 Z" fill="url(#' . $uid . '-leather)" stroke="' . $st . '" stroke-width="1"/>'
                    . '<path d="M127,204 C146,198 164,200 180,211 C196,200 214,198 233,204 L233,217 C214,211 196,213 180,224 C164,213 146,211 127,217 Z" fill="url(#' . $uid . '-page-stack)" stroke="#3d2108" stroke-width="0.95"/>'
                    . '<path d="M127,209 C146,203 164,205 180,216 C196,205 214,203 233,209" fill="none" stroke="#42240a" stroke-width="0.7" stroke-opacity="0.75"/>'
                    . '<path d="M127,213 C146,207 164,209 180,220 C196,209 214,207 233,213" fill="none" stroke="#42240a" stroke-width="0.7" stroke-opacity="0.75"/>'
                    . '<path d="M180,158 C164,149 144,148 127,154 L127,204 C146,198 164,200 180,211 Z" fill="url(#' . $uid . '-page-L)" stroke="#4a2b10" stroke-width="0.95"/>'
                    . '<path d="M180,158 C196,149 216,148 233,154 L233,204 C214,198 196,200 180,211 Z" fill="url(#' . $uid . '-page-R)" stroke="#4a2b10" stroke-width="0.95"/>'
                    . '<rect x="135" y="160" width="12" height="12" fill="#a62b0a" stroke="' . $p['engrave'] . '" stroke-width="0.75"/>'
                    . '<path d="M152,163 Q164,162 174,166 M152,170 Q164,169 174,173 M135,179 Q155,176 174,182 M135,187 Q155,184 174,190" fill="none" stroke="#522c12" stroke-width="1" stroke-opacity="0.65"/>'
                    . '<path d="M186,166 Q204,161 224,164 M186,174 Q204,169 224,172 M186,182 Q204,177 224,180 M186,190 Q204,185 224,188" fill="none" stroke="#522c12" stroke-width="1" stroke-opacity="0.65"/>'
                    . '<polygon points="177,208 183,208 185,236 180,230 175,236" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.8"/>'
                    . $pen . '</g>';
            case 'hearth_arch':
                return '<g filter="url(#' . $uid . '-shadow)">'
                    . '<path d="M138,216 L138,174 A42,42 0 0,1 222,174 L222,216 Z" fill="#170703"/>'
                    . '<path d="M140,216 L140,174 A40,40 0 0,1 220,174 L220,216 L210,210 L210,176 A30,30 0 0,0 150,176 L150,210 Z" fill="url(#' . $uid . '-gold-dark)" stroke="' . $st . '" stroke-width="0.85"/>'
                    . '<circle cx="180" cy="194" r="46" fill="url(#' . $uid . '-fire-glow)"/>'
                    . '<path d="M124,218 L124,174 C124,141 149,118 180,118 C211,118 236,141 236,174 L236,218 L218,218 L218,175 C218,152 201,136 180,136 C159,136 142,152 142,175 L142,218 Z" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="1.05"/>'
                    . '<polygon points="168,111 192,111 187,139 173,139" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/>'
                    . '<polygon points="116,214 244,214 248,221 112,221" fill="' . $p['goldHi'] . '" stroke="' . $st . '" stroke-width="0.85"/>'
                    . '<polygon points="112,221 248,221 242,231 118,231" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.95"/>'
                    . '<path d="M148,204 Q180,212 212,204 L208,215 Q180,222 152,215 Z" fill="#2b1b15" stroke="#140501" stroke-width="0.85"/>'
                    . '<path d="M180,136 C192,154 205,166 205,187 C205,202 194,209 180,209 C166,209 155,202 155,187 C155,172 164,162 168,150 C170,159 173,161 174,158 C175,148 177,141 180,136 Z" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.95"/>'
                    . '<path d="M180,149 C189,163 197,173 197,189 C197,201 189,207 180,207 C171,207 163,201 163,189 C163,178 171,165 180,149 Z" fill="url(#' . $uid . '-core)"/>'
                    . '<path d="M180,170 C186,180 189,187 189,195 C189,203 185,206 180,206 C175,206 171,203 171,195 C171,187 174,180 180,170 Z" fill="#fffbe6"/></g>';
            case 'armillary_sphere':
                return '<g filter="url(#' . $uid . '-shadow)">'
                    . '<ellipse cx="180" cy="240" rx="28" ry="7.5" fill="url(#' . $uid . '-gold-dark)" stroke="' . $st . '" stroke-width="0.9"/>'
                    . '<ellipse cx="180" cy="237" rx="24" ry="6" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.75"/>'
                    . '<polygon points="175,222 185,222 189,237 171,237" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.85"/>'
                    . '<ellipse cx="180" cy="180" rx="46" ry="15" transform="rotate(18 180 180)" fill="none" stroke="' . $p['accentDeep'] . '" stroke-width="6"/>'
                    . '<ellipse cx="180" cy="180" rx="40" ry="14" transform="rotate(-18 180 180)" fill="none" stroke="url(#' . $uid . '-gold-dark)" stroke-width="5"/>'
                    . '<line x1="180" y1="118" x2="180" y2="240" stroke="url(#' . $uid . '-gold)" stroke-width="2.8" stroke-linecap="round"/>'
                    . '<circle cx="180" cy="180" r="14" fill="url(#' . $uid . '-core)" stroke="' . $st . '" stroke-width="0.95"/>'
                    . '<circle cx="176" cy="176" r="4.5" fill="#ffffff" fill-opacity="0.7"/>'
                    . '<circle cx="180" cy="180" r="52" fill="none" stroke="url(#' . $uid . '-gold)" stroke-width="6.5"/>'
                    . '<path d="M137,166 A46,15 18 0,0 223,194" fill="none" stroke="url(#' . $uid . '-accent)" stroke-width="6" stroke-linecap="round"/>'
                    . '<path d="M142,192 A40,14 -18 0,0 218,168" fill="none" stroke="url(#' . $uid . '-gold)" stroke-width="5" stroke-linecap="round"/>'
                    . '</g>';
            case 'clasp_volume':
                return '<g filter="url(#' . $uid . '-shadow)"><path d="M138,124 L222,124 L228,132 L228,236 L144,236 L138,228 Z" fill="url(#' . $uid . '-page-stack)" stroke="' . $st . '" stroke-width="1"/><rect x="134" y="122" width="84" height="108" rx="4" fill="url(#' . $uid . '-leather)" stroke="' . $st . '" stroke-width="1.1"/><rect x="134" y="122" width="16" height="108" rx="3" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.9"/><rect x="158" y="136" width="48" height="80" fill="none" stroke="url(#' . $uid . '-gold)" stroke-width="1.4"/><polygon points="182,154 196,176 182,198 168,176" fill="url(#' . $uid . '-core)" stroke="' . $st . '" stroke-width="0.9"/><rect x="208" y="166" width="22" height="20" rx="3" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/></g>';
            case 'compass_rose':
                $pts = '';
                for ($i = 0; $i < 8; $i++) {
                    $deg = $i * 45;
                    $len = ($i % 2 === 0) ? 54 : 36;
                    $t = hw_progression_svg_polar(180, 180, $len, $deg);
                    $l = hw_progression_svg_polar(180, 180, 13, $deg - 22.5);
                    $r = hw_progression_svg_polar(180, 180, 13, $deg + 22.5);
                    $pts .= '<polygon points="180,180 ' . $l[0] . ',' . $l[1] . ' ' . $t[0] . ',' . $t[1] . '" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.75"/><polygon points="180,180 ' . $t[0] . ',' . $t[1] . ' ' . $r[0] . ',' . $r[1] . '" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.75"/>';
                }
                return '<g filter="url(#' . $uid . '-shadow)"><circle cx="180" cy="180" r="56" fill="none" stroke="url(#' . $uid . '-gold)" stroke-width="3.5"/>' . $pts . '<circle cx="180" cy="180" r="10" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.9"/><circle cx="180" cy="180" r="5" fill="url(#' . $uid . '-core)"/></g>';
            case 'wax_seal':
                return '<g filter="url(#' . $uid . '-shadow)"><rect x="128" y="182" width="104" height="44" rx="4" fill="url(#' . $uid . '-page-L)" stroke="' . $st . '" stroke-width="1"/><ellipse cx="180" cy="186" rx="28" ry="12" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="1"/><path d="M168,180 C168,162 174,154 174,142 C168,136 168,122 180,120 C192,122 192,136 186,142 C186,154 192,162 192,180 Z" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="1"/><circle cx="180" cy="131" r="6" fill="url(#' . $uid . '-core)"/></g>';
            case 'hearth_lantern':
                return '<g filter="url(#' . $uid . '-shadow)"><circle cx="180" cy="182" r="44" fill="url(#' . $uid . '-fire-glow)" opacity="0.72"/><polygon points="146,146 214,146 204,218 156,218" fill="#1c0904" stroke="url(#' . $uid . '-gold)" stroke-width="2.5"/><polygon points="154,152 206,152 198,212 162,212" fill="url(#' . $uid . '-core)" fill-opacity="0.85"/><line x1="180" y1="146" x2="180" y2="218" stroke="url(#' . $uid . '-gold)" stroke-width="3"/><polygon points="138,146 222,146 196,126 164,126" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="1"/><polygon points="148,218 212,218 218,228 142,228" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="1"/></g>';
            case 'nib_inkwell':
                return '<g filter="url(#' . $uid . '-shadow)"><polygon points="142,196 218,196 226,226 134,226" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="1"/><polygon points="152,184 208,184 216,196 144,196" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/><path d="M180,112 L204,160 L194,186 L180,186 Z" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="1"/><path d="M180,112 L156,160 L166,186 L180,186 Z" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="1"/><line x1="180" y1="113" x2="180" y2="156" stroke="' . $st . '" stroke-width="2"/><circle cx="180" cy="158" r="5.5" fill="url(#' . $uid . '-core)" stroke="' . $st . '" stroke-width="0.9"/></g>';
            case 'ballot_scales':
                return '<g filter="url(#' . $uid . '-shadow)"><polygon points="152,228 208,228 200,218 160,218" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="1"/><rect x="176" y="132" width="8" height="86" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.9"/><rect x="132" y="142" width="96" height="6" rx="2" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.9"/><path d="M126,186 Q142,202 158,186 Z" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.95"/><path d="M202,186 Q218,202 234,186 Z" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.95"/><circle cx="180" cy="130" r="8" fill="url(#' . $uid . '-core)" stroke="' . $st . '" stroke-width="0.9"/></g>';
            case 'hourglass':
                return '<g filter="url(#' . $uid . '-shadow)"><rect x="142" y="122" width="76" height="10" rx="2" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/><rect x="142" y="228" width="76" height="10" rx="2" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/><path d="M156,132 L204,132 C204,162 186,174 186,180 C186,186 204,198 204,228 L156,228 C156,198 174,186 174,180 C174,174 156,162 156,132 Z" fill="#1c0904" stroke="' . $p['goldHi'] . '" stroke-width="1.4"/><polygon points="164,148 196,148 180,174" fill="url(#' . $uid . '-core)"/><polygon points="162,226 198,226 180,202" fill="url(#' . $uid . '-core)"/></g>';
            case 'manuscript_stack':
                return '<g filter="url(#' . $uid . '-shadow)"><polygon points="124,202 180,224 236,202 236,214 180,236 124,214" fill="url(#' . $uid . '-page-stack)" stroke="' . $st . '" stroke-width="0.9"/><polygon points="124,186 180,208 236,186 236,198 180,220 124,198" fill="url(#' . $uid . '-page-stack)" stroke="' . $st . '" stroke-width="0.9"/><polygon points="124,170 180,148 236,170 180,192" fill="url(#' . $uid . '-page-L)" stroke="' . $st . '" stroke-width="1"/><path d="M174,176 C182,148 198,128 224,114 C214,138 202,156 184,172 Z" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/></g>';
            case 'reading_lamp':
                return '<g filter="url(#' . $uid . '-shadow)"><polygon points="148,162 212,162 228,218 132,218" fill="url(#' . $uid . '-fire-glow)" opacity="0.62"/><path d="M144,162 C144,136 160,124 180,124 C200,124 216,136 216,162 Z" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="1.05"/><ellipse cx="180" cy="162" rx="36" ry="7" fill="url(#' . $uid . '-core)"/><rect x="175" y="169" width="10" height="46" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.9"/><ellipse cx="180" cy="220" rx="30" ry="8" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="1"/></g>';
            case 'heraldic_pennant':
                return '<g filter="url(#' . $uid . '-shadow)"><rect x="132" y="128" width="96" height="7" rx="3" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/><polygon points="144,135 216,135 216,226 180,204 144,226" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="1.05"/><polygon points="152,141 208,141 208,212 180,194 152,212" fill="none" stroke="url(#' . $uid . '-gold)" stroke-width="1.5"/><polygon points="180,152 192,172 180,192 168,172" fill="url(#' . $uid . '-core)" stroke="' . $st . '" stroke-width="0.85"/></g>';
            case 'metronome':
                return '<g filter="url(#' . $uid . '-shadow)"><polygon points="164,124 196,124 216,226 144,226" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="1.05"/><polygon points="169,134 191,134 202,216 158,216" fill="#1c0904" stroke="' . $p['goldHi'] . '" stroke-width="1"/><line x1="180" y1="212" x2="206" y2="136" stroke="url(#' . $uid . '-gold)" stroke-width="3.2" stroke-linecap="round"/><polygon points="196,154 208,158 202,170 190,166" fill="url(#' . $uid . '-core)" stroke="' . $st . '" stroke-width="0.85"/><rect x="138" y="220" width="84" height="10" rx="2" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/></g>';
            case 'optical_loupe':
                return '<g filter="url(#' . $uid . '-shadow)"><circle cx="174" cy="168" r="40" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="1.1"/><circle cx="174" cy="168" r="32" fill="#170703" stroke="' . $p['goldHi'] . '" stroke-width="1"/><circle cx="174" cy="168" r="28" fill="url(#' . $uid . '-fire-glow)" opacity="0.65"/><polygon points="200,192 208,184 234,218 224,228" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="1"/><circle cx="174" cy="168" r="7" fill="url(#' . $uid . '-core)"/></g>';
            case 'clockwork_gears':
                $gear = static function ($gx, $gy, $r, $teeth, $fill) use ($st, $p) {
                    $d = '';
                    for ($i = 0; $i < $teeth * 2; $i++) {
                        $rad = ($i % 2 === 0) ? $r + 6 : $r;
                        $pt = hw_progression_svg_polar($gx, $gy, $rad, (360 / ($teeth * 2)) * $i);
                        $d .= ($i === 0 ? 'M' : 'L') . $pt[0] . ',' . $pt[1];
                    }
                    return '<path d="' . $d . 'Z" fill="' . $fill . '" stroke="' . $st . '" stroke-width="0.9"/><circle cx="' . $gx . '" cy="' . $gy . '" r="' . round($r * 0.44, 1) . '" fill="#170703" stroke="' . $p['goldHi'] . '" stroke-width="1.1"/>';
                };
                return '<g filter="url(#' . $uid . '-shadow)">' . $gear(162, 166, 28, 10, "url(#{$uid}-gold)") . $gear(202, 198, 22, 8, "url(#{$uid}-accent)") . '<circle cx="162" cy="166" r="6" fill="url(#' . $uid . '-core)"/><circle cx="202" cy="198" r="5" fill="url(#' . $uid . '-core)"/></g>';
            case 'drafting_dividers':
                return '<g filter="url(#' . $uid . '-shadow)"><path d="M136,184 A46,46 0 0,0 224,184" fill="none" stroke="url(#' . $uid . '-gold)" stroke-width="4" stroke-linecap="round"/><polygon points="175,132 180,136 146,222 140,226 144,212" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/><polygon points="185,132 180,136 214,222 220,226 216,212" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.95"/><rect x="152" y="176" width="56" height="5.5" rx="2" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.85"/><circle cx="180" cy="178.7" r="6" fill="url(#' . $uid . '-core)"/><circle cx="180" cy="132" r="11" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="1"/><circle cx="180" cy="132" r="4.5" fill="url(#' . $uid . '-core)"/></g>';
            case 'resonant_chimes':
                return '<g filter="url(#' . $uid . '-shadow)"><circle cx="180" cy="180" r="44" fill="none" stroke="' . $p['goldHi'] . '" stroke-width="1.2" stroke-opacity="0.45" stroke-dasharray="8 6"/><rect x="148" y="142" width="12" height="76" rx="4" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/><rect x="174" y="128" width="12" height="104" rx="4" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="0.95"/><rect x="200" y="142" width="12" height="76" rx="4" fill="url(#' . $uid . '-gold)" stroke="' . $st . '" stroke-width="0.95"/><circle cx="180" cy="180" r="9" fill="url(#' . $uid . '-core)"/></g>';
            case 'padlock':
            default:
                return '<g filter="url(#' . $uid . '-shadow)"><path d="M158,172 L158,154 C158,138 202,138 202,154 L202,172" fill="none" stroke="url(#' . $uid . '-gold)" stroke-width="9" stroke-linecap="round"/><rect x="144" y="170" width="72" height="54" rx="8" fill="url(#' . $uid . '-accent)" stroke="' . $st . '" stroke-width="1.1"/><circle cx="180" cy="193" r="6.5" fill="#171210" stroke="' . $p['goldHi'] . '" stroke-width="0.9"/><polygon points="177,197 183,197 185,210 175,210" fill="#171210"/></g>';
        }
    }
}

if (!function_exists('hw_progression_render_faceted_seal')) {
    /**
     * Render a Gamification v5 Unified Satin-Heirloom 3D SVG badge seal.
     *
     * @param string $family Badge family key (falls back to reader_chapters).
     * @param 'circle'|'hex'|'oct' $shape Silhouette class (Milestone, Craft Proof, Laurel).
     * @param int $tier 0..4 (1=Bronze, 2=Silver, 3=Gold, 4=Ember)
     * @param bool $locked
     * @param int $size Pixel size.
     * @return mixed
     */
    function hw_progression_render_faceted_seal($family, $shape = 'circle', $tier = 1, $locked = false, $size = 78) {
        static $counter = 0;
        $counter++;
        $meta = hw_progression_badge_meta($family);
        $shape = in_array($shape, ['circle', 'hex', 'oct'], true) ? $shape : $meta['shape'];
        $tier = max(1, min(4, (int) ($tier > 0 ? $tier : 1)));
        $size = max(28, min(256, (int) $size));
        $uid = 'hws' . $counter;

        $palettes = [
            1 => ['goldHi' => '#deb68e', 'goldMid' => '#a67148', 'goldLo' => '#663e22', 'goldDeep' => '#361d0e', 'accentHi' => '#cca078', 'accentMid' => '#8f5a36', 'accentLo' => '#522e16', 'accentDeep' => '#291408', 'stroke' => '#2e160a', 'wellCenter' => '#26140d', 'wellEdge' => '#110804', 'coreHi' => '#f5d7b3', 'coreMid' => '#c77d48', 'coreLo' => '#753c18', 'rimGlow' => '#c77d48', 'engrave' => '#d4a67d'],
            2 => ['goldHi' => '#f5ede4', 'goldMid' => '#bfb0a2', 'goldLo' => '#75675c', 'goldDeep' => '#382f29', 'accentHi' => '#e6d8cc', 'accentMid' => '#9c8d80', 'accentLo' => '#5c5047', 'accentDeep' => '#2b241f', 'stroke' => '#2e251f', 'wellCenter' => '#261c18', 'wellEdge' => '#110c0a', 'coreHi' => '#fff7ed', 'coreMid' => '#d4a16a', 'coreLo' => '#82552b', 'rimGlow' => '#e0c4a4', 'engrave' => '#e0d2c3'],
            3 => ['goldHi' => '#f7e3b2', 'goldMid' => '#d4a65a', 'goldLo' => '#96682c', 'goldDeep' => '#4a2c0e', 'accentHi' => '#ebd08f', 'accentMid' => '#b88435', 'accentLo' => '#734a16', 'accentDeep' => '#382107', 'stroke' => '#331c08', 'wellCenter' => '#2e1b0f', 'wellEdge' => '#120904', 'coreHi' => '#fff7cc', 'coreMid' => '#eb9e42', 'coreLo' => '#9c4d14', 'rimGlow' => '#eab854', 'engrave' => '#ebd08f'],
            4 => ['goldHi' => '#f7e3b2', 'goldMid' => '#d4a65a', 'goldLo' => '#96682c', 'goldDeep' => '#4a2c0e', 'accentHi' => '#e8a77b', 'accentMid' => '#b85830', 'accentLo' => '#702b14', 'accentDeep' => '#331006', 'stroke' => '#331507', 'wellCenter' => '#3b170c', 'wellEdge' => '#0d0301', 'coreHi' => '#ffffff', 'coreMid' => '#f28330', 'coreLo' => '#b8340c', 'rimGlow' => '#ff9c47', 'engrave' => '#e3bc78'],
        ];
        $locked_pal = ['goldHi' => '#8c7c72', 'goldMid' => '#5e514a', 'goldLo' => '#3b322d', 'goldDeep' => '#1f1916', 'accentHi' => '#75675f', 'accentMid' => '#4d423c', 'accentLo' => '#2e2622', 'accentDeep' => '#171210', 'stroke' => '#1c1613', 'wellCenter' => '#1e1714', 'wellEdge' => '#0f0b09', 'coreHi' => '#9e8f85', 'coreMid' => '#695c54', 'coreLo' => '#3b322d', 'rimGlow' => '#695c54', 'engrave' => '#75675f'];
        $p = $locked ? $locked_pal : $palettes[$tier];
        $emblem = $locked ? 'padlock' : $meta['emblem'];

        if ($shape === 'circle') {
            $clip = '<circle cx="180" cy="180" r="82"/>';
            $well_el = '<circle cx="180" cy="180" r="82" fill="url(#' . $uid . '-well)" stroke="' . $p['engrave'] . '" stroke-width="1"/>';
            $rim = '<circle cx="180" cy="180" r="82" fill="none" stroke="' . $p['rimGlow'] . '" stroke-width="1.6" filter="url(#' . $uid . '-glow)" opacity="0.76"/>';
        } elseif ($shape === 'hex') {
            $pts = hw_progression_svg_poly_points(180, 180, 84, 6, 0);
            $clip = '<polygon points="' . $pts . '"/>';
            $well_el = '<polygon points="' . $pts . '" fill="url(#' . $uid . '-well)" stroke="' . $p['engrave'] . '" stroke-width="1"/>';
            $rim = '<polygon points="' . $pts . '" fill="none" stroke="' . $p['rimGlow'] . '" stroke-width="1.6" filter="url(#' . $uid . '-glow)" opacity="0.76"/>';
        } else {
            $pts = hw_progression_svg_poly_points(180, 180, 84, 8, 22.5);
            $clip = '<polygon points="' . $pts . '"/>';
            $well_el = '<polygon points="' . $pts . '" fill="url(#' . $uid . '-well)" stroke="' . $p['engrave'] . '" stroke-width="1"/>';
            $rim = '<polygon points="' . $pts . '" fill="none" stroke="' . $p['rimGlow'] . '" stroke-width="1.6" filter="url(#' . $uid . '-glow)" opacity="0.76"/>';
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 360 360" width="' . (int) $size . '" height="' . (int) $size . '" class="hw-satin-seal__svg">'
            . '<defs>'
            . '<linearGradient id="' . $uid . '-gold" x1="15%" y1="10%" x2="85%" y2="90%"><stop offset="0%" stop-color="' . $p['goldHi'] . '"/><stop offset="30%" stop-color="' . $p['goldMid'] . '"/><stop offset="68%" stop-color="' . $p['goldLo'] . '"/><stop offset="100%" stop-color="' . $p['goldDeep'] . '"/></linearGradient>'
            . '<linearGradient id="' . $uid . '-gold-inv" x1="85%" y1="90%" x2="15%" y2="10%"><stop offset="0%" stop-color="' . $p['goldHi'] . '"/><stop offset="48%" stop-color="' . $p['goldLo'] . '"/><stop offset="100%" stop-color="' . $p['goldDeep'] . '"/></linearGradient>'
            . '<linearGradient id="' . $uid . '-gold-dark" x1="10%" y1="8%" x2="90%" y2="92%"><stop offset="0%" stop-color="' . $p['goldLo'] . '"/><stop offset="100%" stop-color="' . $p['goldDeep'] . '"/></linearGradient>'
            . '<linearGradient id="' . $uid . '-accent" x1="15%" y1="10%" x2="85%" y2="90%"><stop offset="0%" stop-color="' . $p['accentHi'] . '"/><stop offset="32%" stop-color="' . $p['accentMid'] . '"/><stop offset="70%" stop-color="' . $p['accentLo'] . '"/><stop offset="100%" stop-color="' . $p['accentDeep'] . '"/></linearGradient>'
            . '<linearGradient id="' . $uid . '-recess" x1="85%" y1="90%" x2="15%" y2="10%"><stop offset="0%" stop-color="' . $p['accentMid'] . '"/><stop offset="50%" stop-color="' . $p['accentLo'] . '"/><stop offset="100%" stop-color="' . $p['accentDeep'] . '"/></linearGradient>'
            . '<linearGradient id="' . $uid . '-leather" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#783922"/><stop offset="55%" stop-color="#451c0e"/><stop offset="100%" stop-color="#1c0803"/></linearGradient>'
            . '<linearGradient id="' . $uid . '-page-L" x1="0%" y1="10%" x2="100%" y2="20%"><stop offset="0%" stop-color="#fff9ec"/><stop offset="52%" stop-color="#f2d6a8"/><stop offset="86%" stop-color="#ba8b54"/><stop offset="100%" stop-color="#5c3515"/></linearGradient>'
            . '<linearGradient id="' . $uid . '-page-R" x1="0%" y1="20%" x2="100%" y2="10%"><stop offset="0%" stop-color="#593214"/><stop offset="15%" stop-color="#c4955e"/><stop offset="55%" stop-color="#f7dfb8"/><stop offset="100%" stop-color="#d4a772"/></linearGradient>'
            . '<linearGradient id="' . $uid . '-page-stack" x1="0%" y1="0%" x2="0%" y2="100%"><stop offset="0%" stop-color="#deb070"/><stop offset="48%" stop-color="#966530"/><stop offset="100%" stop-color="#47280e"/></linearGradient>'
            . '<radialGradient id="' . $uid . '-well" cx="50%" cy="46%" r="58%"><stop offset="0%" stop-color="' . $p['wellCenter'] . '"/><stop offset="100%" stop-color="' . $p['wellEdge'] . '"/></radialGradient>'
            . '<linearGradient id="' . $uid . '-core" x1="50%" y1="0%" x2="50%" y2="100%"><stop offset="0%" stop-color="' . $p['coreHi'] . '"/><stop offset="55%" stop-color="' . $p['coreMid'] . '"/><stop offset="100%" stop-color="' . $p['coreLo'] . '"/></linearGradient>'
            . '<radialGradient id="' . $uid . '-fire-glow" cx="50%" cy="50%" r="50%"><stop offset="0%" stop-color="#ffe799" stop-opacity="0.8"/><stop offset="45%" stop-color="#ff7722" stop-opacity="0.32"/><stop offset="100%" stop-color="#801a00" stop-opacity="0"/></radialGradient>'
            . '<radialGradient id="' . $uid . '-bloom" cx="50%" cy="50%" r="50%"><stop offset="44%" stop-color="#e87d38" stop-opacity="0.22"/><stop offset="76%" stop-color="#cfa048" stop-opacity="0.08"/><stop offset="100%" stop-color="#ff6a1a" stop-opacity="0"/></radialGradient>'
            . '<filter id="' . $uid . '-shadow" x="-25%" y="-25%" width="150%" height="150%"><feDropShadow dx="0" dy="4" stdDeviation="3.5" flood-color="#080200" flood-opacity="0.82"/></filter>'
            . '<filter id="' . $uid . '-soft-lift" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="0" dy="2.5" stdDeviation="2.2" flood-color="#0a0301" flood-opacity="0.7"/></filter>'
            . '<filter id="' . $uid . '-glow" x="-35%" y="-35%" width="170%" height="170%"><feGaussianBlur stdDeviation="3" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>'
            . '<clipPath id="' . $uid . '-well-clip">' . $clip . '</clipPath>'
            . '</defs>'
            . ((!$locked && $tier === 4) ? '<circle cx="180" cy="180" r="168" fill="url(#' . $uid . '-bloom)"/>' : '')
            . hw_progression_svg_render_outer_frame($uid, $shape, $p, $tier, $locked)
            . $well_el
            . '<g clip-path="url(#' . $uid . '-well-clip)">'
            . hw_progression_svg_render_well_pattern($meta['line'], $p, $tier, $locked)
            . hw_progression_svg_render_emblem($uid, $emblem, $p, $tier)
            . '</g>'
            . ((!$locked && $tier === 4) ? $rim : '')
            . '</svg>';

        $cls = 'hw-satin-seal hw-satin-seal--' . esc_attr($shape) . ($locked ? ' is-locked' : ' is-t' . (int) $tier);
        $style = 'width:' . (int) $size . 'px;height:' . (int) $size . 'px;';
        return '<span class="' . $cls . '" style="' . esc_attr($style) . '" aria-hidden="true">' . $svg . '</span>';
    }
}
