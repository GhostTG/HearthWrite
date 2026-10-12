<?php
/**
 * Procedural Room covers (P1A-12).
 *
 * Port of design/assets/pipeline/py/covers.py and hw_covers.py. The same story
 * id, tier, title, author, genre, pack and palette produce the same SVG as the
 * Python reference (tests/fixtures/room-covers). Colour is var(--cv-0..4) with
 * allow-listed fallbacks. Geometry is seeded xorshift32 from the story id.
 *
 * This file registers no hooks and prints nothing. hw_room_cover_svg() returns
 * an empty string when the Room flag function exists and is off, so a later
 * caller cannot paint with the flag off. Delivery (cache, homepage fallback)
 * is P1A-13 and is not wired here.
 *
 * @package Hearthwrite
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_room_cover_svg')) {
    /**
     * Procedural cover SVG for one story.
     *
     * Tier is shelf or hero. Opts: title, author, genre, pack, palette.
     * Palette is an hw_cover_palette array (or its JSON). When omitted, the
     * story meta is read if get_post_meta() exists. Otherwise the genre palette
     * is used. Pack is ember, cinder, midnight or parchment.
     *
     * @param int                  $story_id
     * @param string               $tier
     * @param array<string,mixed>  $opts
     * @return string
     */
    function hw_room_cover_svg(int $story_id, string $tier = 'shelf', array $opts = []): string {
        if (function_exists('hw_room_ui_enabled') && !hw_room_ui_enabled()) {
            return '';
        }
        return hw_room_cover_render($story_id, $tier, $opts);
    }
}

if (!function_exists('hw_room_cover_render')) {
    /**
     * Build the cover without consulting the Room flag.
     *
     * Golden tests call this so a suite that has already loaded the flag
     * helper still compares strings. Callers that paint a page use
     * hw_room_cover_svg().
     *
     * @param int                 $story_id
     * @param string              $tier
     * @param array<string,mixed> $opts
     * @return string
     */
    function hw_room_cover_render(int $story_id, string $tier = 'shelf', array $opts = []): string {
        $story_id = max(0, $story_id);
        if (!in_array($tier, ['shelf', 'hero', 'thumb'], true)) {
            $tier = 'shelf';
        }
        $title = hw_room_cover_clip((string) ($opts['title'] ?? ''), 120);
        $author = hw_room_cover_clip((string) ($opts['author'] ?? ''), 80);
        $genre = (string) ($opts['genre'] ?? '');
        $pack = (string) ($opts['pack'] ?? 'ember');
        $palette = hw_room_cover_palette_input($story_id, $opts);
        $kind = hw_room_cover_kind($story_id, $genre);
        $slots = hw_room_cover_slots($genre, $pack, $palette);
        $cid = 'q' . $story_id;
        $seed = ($story_id * 0x9E3779B1) & 0xFFFFFFFF;
        $titled = implode('|', hw_room_cover_wrap($title));
        return hw_room_cover_enhanced($kind, $cid, $titled, $author, $slots, $tier, $seed);
    }
}

if (!function_exists('hw_room_cover_palette_input')) {
    /**
     * @param int                 $story_id
     * @param array<string,mixed> $opts
     * @return array<string,mixed>|null
     */
    function hw_room_cover_palette_input(int $story_id, array $opts): ?array {
        if (array_key_exists('palette', $opts)) {
            $palette = $opts['palette'];
        } elseif ($story_id > 0 && function_exists('get_post_meta')) {
            $palette = get_post_meta($story_id, 'hw_cover_palette', true);
        } else {
            return null;
        }
        if (is_string($palette)) {
            if ($palette === '') {
                return null;
            }
            $decoded = json_decode($palette, true);
            return is_array($decoded) ? $decoded : null;
        }
        return is_array($palette) ? $palette : null;
    }
}

if (!function_exists('hw_room_cover_fmt_t')) {
    /**
     * One decimal place, half away from zero.
     */
    function hw_room_cover_fmt_t(float $n): string {
        $sign = $n < 0 ? -1 : 1;
        $v = (int) floor(abs($n) * 10 + 0.5);
        if ($v === 0) {
            $sign = 1;
        }
        $whole = intdiv($v, 10);
        $frac = $v % 10;
        return ($sign < 0 ? '-' : '') . $whole . '.' . $frac;
    }
}

if (!function_exists('hw_room_cover_fmt_h')) {
    /**
     * Hundredths, two decimal places.
     */
    function hw_room_cover_fmt_h(int $h): string {
        $neg = $h < 0;
        $h = abs($h);
        return ($neg ? '-' : '') . intdiv($h, 100) . '.' . str_pad((string) ($h % 100), 2, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('hw_room_cover_size')) {
    function hw_room_cover_size(float $size): string {
        if (abs($size - round($size)) < 1e-9) {
            return (string) (int) round($size);
        }
        return hw_room_cover_fmt_t($size);
    }
}

if (!function_exists('hw_room_cover_rng')) {
    /**
     * @return array{x:int}
     */
    function hw_room_cover_rng(int $seed): array {
        $x = $seed & 0xFFFFFFFF;
        if ($x === 0) {
            $x = 0x6D2B79F5;
        }
        return ['x' => $x];
    }
}

if (!function_exists('hw_room_cover_u32')) {
    /**
     * @param array{x:int} $rng
     */
    function hw_room_cover_u32(array &$rng): int {
        $x = $rng['x'] & 0xFFFFFFFF;
        $x = ($x ^ (($x << 13) & 0xFFFFFFFF)) & 0xFFFFFFFF;
        $x = ($x ^ (($x >> 17) & 0xFFFFFFFF)) & 0xFFFFFFFF;
        $x = ($x ^ (($x << 5) & 0xFFFFFFFF)) & 0xFFFFFFFF;
        $rng['x'] = $x;
        return $x;
    }
}

if (!function_exists('hw_room_cover_randint')) {
    /**
     * @param array{x:int} $rng
     */
    function hw_room_cover_randint(array &$rng, int $lo, int $hi): int {
        return $lo + (hw_room_cover_u32($rng) % ($hi - $lo + 1));
    }
}

if (!function_exists('hw_room_cover_pick')) {
    /**
     * @param array{x:int}    $rng
     * @param array<int,mixed> $seq
     * @return mixed
     */
    function hw_room_cover_pick(array &$rng, array $seq) {
        $index = hw_room_cover_u32($rng) % count($seq);
        return $seq[$index];
    }
}

if (!function_exists('hw_room_cover_esc')) {
    function hw_room_cover_esc(string $s): string {
        return str_replace(['&', '<', '>', '"'], ['&amp;', '&lt;', '&gt;', '&quot;'], $s);
    }
}

if (!function_exists('hw_room_cover_upper')) {
    function hw_room_cover_upper(string $s): string {
        return strtr($s, 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');
    }
}

if (!function_exists('hw_room_cover_clip')) {
    function hw_room_cover_clip(string $s, int $n): string {
        if (function_exists('mb_substr')) {
            return (string) mb_substr($s, 0, $n, 'UTF-8');
        }
        return substr($s, 0, $n);
    }
}

if (!function_exists('hw_room_cover_len')) {
    function hw_room_cover_len(string $s): int {
        if (function_exists('mb_strlen')) {
            return (int) mb_strlen($s, 'UTF-8');
        }
        return strlen($s);
    }
}

if (!function_exists('hw_room_cover_cv')) {
    /**
     * @param array<int,string> $slots
     */
    function hw_room_cover_cv(array $slots, int $i): string {
        return 'var(--cv-' . $i . ', ' . $slots[$i] . ')';
    }
}

if (!function_exists('hw_room_cover_texts')) {
    /**
     * @param array<int,string> $lines
     */
    function hw_room_cover_texts(array $lines, float $y, float $size, string $fill, int $weight = 700, float $ls = 0.0, float $lh = 1.12, string $style = 'normal', string $anchor = 'middle', int $x = 100, int $op_h = 100, ?string $fam = null): string {
        $fam = $fam ?? "font-family:'HW Display',serif";
        $out = '';
        $ls_h = (int) round($ls * 100);
        foreach ($lines as $i => $line) {
            $yy = hw_room_cover_fmt_t($y + $i * $size * $lh);
            $out .= '<text x="' . $x . '" y="' . $yy . '" text-anchor="' . $anchor . '" '
                . 'style="' . $fam . ';font-weight:' . $weight . ';font-size:' . hw_room_cover_size($size) . 'px;'
                . 'letter-spacing:' . hw_room_cover_fmt_h($ls_h) . 'em;font-style:' . $style . '" '
                . 'fill="' . $fill . '" opacity="' . hw_room_cover_fmt_h($op_h) . '">' . hw_room_cover_esc($line) . '</text>';
        }
        return $out;
    }
}

if (!function_exists('hw_room_cover_author')) {
    function hw_room_cover_author(string $name, float $y, string $fill, int $op_h = 80): string {
        return hw_room_cover_texts([hw_room_cover_upper($name)], $y, 7.5, $fill, 600, 0.32, 1.0, 'normal', 'middle', 100, $op_h, "font-family:'HW UI',sans-serif");
    }
}

if (!function_exists('hw_room_cover_pair')) {
    /**
     * @param array<int,string> $lines
     */
    function hw_room_cover_pair(array $lines, string $author, float $y, float $size, string $fill, float $ay, string $afill, int $weight = 700, float $ls = 0.0, float $lh = 1.12, string $style = 'normal', int $aop = 80): string {
        return hw_room_cover_texts($lines, $y, $size, $fill, $weight, $ls, $lh, $style) . hw_room_cover_author($author, $ay, $afill, $aop);
    }
}

if (!function_exists('hw_room_cover_mono')) {
    function hw_room_cover_mono(string $title): string {
        if (preg_match('/[A-Za-z]/', str_replace('|', ' ', $title), $match) === 1) {
            return hw_room_cover_upper($match[0]);
        }
        return 'A';
    }
}

if (!function_exists('hw_room_cover_genre_key')) {
    function hw_room_cover_genre_key(string $genre): string {
        $g = strtolower($genre);
        $g = preg_replace('/[^a-z0-9 _-]+/', '', $g);
        if (!is_string($g)) {
            $g = '';
        }
        $g = str_replace(['_', ' '], '-', $g);
        $g = preg_replace('/-+/', '-', $g);
        if (!is_string($g)) {
            $g = '';
        }
        $g = trim($g, '-');
        if (in_array($g, ['sci-fi', 'scifi', 'sciencefiction'], true)) {
            return 'science-fiction';
        }
        return $g;
    }
}

if (!function_exists('hw_room_cover_genre_palettes')) {
    /**
     * Five slots: bg, mid, accent, paper, deep. Every literal is in budgets.json.
     *
     * @return array<string,array<int,string>>
     */
    function hw_room_cover_genre_palettes(): array {
        return [
            'fantasy' => ['#1a0b06', '#7a2e18', '#ffd27a', '#fff4dc', '#120a07'],
            'science-fiction' => ['#0a1030', '#1c0e08', '#b9a278', '#fff4cf', '#050302'],
            'romance' => ['#7a2e18', '#ff9a6a', '#ffe8cf', '#fff2d0', '#1a0b06'],
            'mystery' => ['#120a07', '#1c0e08', '#e0c070', '#f3e6c6', '#050302'],
            'thriller' => ['#050302', '#1a0b06', '#ff9a6a', '#fff0b0', '#120a07'],
            'horror' => ['#050302', '#7a2e18', '#ff9a6a', '#ffe9bd', '#1a0b06'],
            'historical' => ['#1c0e08', '#8a6a2a', '#e0c070', '#f6e8c0', '#120a07'],
            'comedy' => ['#7a2e18', '#ffd27a', '#fff2c0', '#fffbe6', '#1a0b06'],
            'adventure' => ['#1a0b06', '#8a6a2a', '#ffd27a', '#fff3e0', '#120a07'],
            'action' => ['#120a07', '#7a2e18', '#ff9a6a', '#fff0b0', '#050302'],
            'drama' => ['#1c0e08', '#8a6a2a', '#b8a07a', '#f0e2c2', '#1a0b06'],
            'contemporary' => ['#1a0b06', '#b9a278', '#f3e6c6', '#fff4dc', '#120a07'],
            'literary' => ['#120a07', '#8a6a2a', '#f6e8c0', '#fff4cf', '#050302'],
        ];
    }
}

if (!function_exists('hw_room_cover_kind_pool')) {
    /**
     * @return array<int,string>
     */
    function hw_room_cover_kind_pool(string $genre): array {
        $pools = [
            'fantasy' => ['sunburst', 'arch', 'lantern', 'moonwave'],
            'science-fiction' => ['constellation', 'skyline', 'bauhaus'],
            'romance' => ['leaf', 'monogram', 'split'],
            'mystery' => ['deco', 'skyline', 'tri'],
            'thriller' => ['deco', 'skyline', 'tri'],
            'horror' => ['tri', 'moonwave', 'deco'],
            'contemporary' => ['split', 'bauhaus', 'monogram'],
            'literary' => ['split', 'bauhaus', 'monogram'],
            'historical' => ['deco', 'monogram', 'lantern'],
            'comedy' => ['bauhaus', 'sunburst', 'tri'],
            'adventure' => ['bauhaus', 'sunburst', 'tri'],
            'action' => ['bauhaus', 'sunburst', 'tri'],
            'drama' => ['split', 'monogram', 'deco'],
        ];
        $key = hw_room_cover_genre_key($genre);
        if (isset($pools[$key])) {
            return $pools[$key];
        }
        return ['lantern', 'sunburst', 'deco', 'monogram', 'constellation', 'split', 'bauhaus', 'moonwave', 'skyline', 'leaf', 'arch', 'tri'];
    }
}

if (!function_exists('hw_room_cover_pack_key')) {
    function hw_room_cover_pack_key(string $pack): string {
        $pack = strtolower(trim($pack));
        $known = ['ember', 'ember_dark', 'ember_light', 'cinder', 'midnight', 'parchment'];
        if (in_array($pack, $known, true)) {
            return $pack;
        }
        return 'ember';
    }
}

if (!function_exists('hw_room_cover_hex6')) {
    function hw_room_cover_hex6(mixed $value): ?string {
        if (!is_string($value) || preg_match('/^#[0-9a-fA-F]{6}$/', $value) !== 1) {
            return null;
        }
        return strtolower($value);
    }
}

if (!function_exists('hw_room_cover_slots')) {
    /**
     * @param array<string,mixed>|null $palette
     * @return array<int,string>
     */
    function hw_room_cover_slots(string $genre, string $pack, ?array $palette): array {
        $pack = hw_room_cover_pack_key($pack);
        $palettes = hw_room_cover_genre_palettes();
        $key = hw_room_cover_genre_key($genre);
        $base = $palettes[$key] ?? $palettes['fantasy'];
        $perms = [
            'ember' => [0, 1, 2, 3, 4],
            'ember_dark' => [0, 1, 2, 3, 4],
            'ember_light' => [3, 2, 1, 0, 4],
            'cinder' => [4, 0, 2, 3, 1],
            'midnight' => [0, 4, 1, 3, 2],
            'parchment' => [3, 2, 1, 0, 4],
        ];
        $perm = $perms[$pack];
        $slots = [];
        foreach ($perm as $index) {
            $slots[] = $base[$index];
        }
        if (!is_array($palette)) {
            return $slots;
        }
        $light = $pack === 'parchment' || $pack === 'ember_light';
        $accents = (isset($palette['accents']) && is_array($palette['accents'])) ? $palette['accents'] : [];
        $accent_key = [
            'ember' => 'ember_dark',
            'ember_dark' => 'ember_dark',
            'ember_light' => 'ember_light',
            'cinder' => 'cinder',
            'midnight' => 'midnight',
            'parchment' => 'parchment',
        ][$pack];
        $bg = hw_room_cover_hex6($light ? ($palette['bg_light'] ?? null) : ($palette['bg_dark'] ?? null));
        if ($bg === null) {
            $bg = hw_room_cover_hex6($light ? ($palette['bg_dark'] ?? null) : ($palette['bg_light'] ?? null));
        }
        $tint = hw_room_cover_hex6($palette['tint'] ?? null);
        $accent = hw_room_cover_hex6($accents[$accent_key] ?? null);
        if ($accent === null) {
            $accent = $tint;
        }
        $paper = hw_room_cover_hex6($palette['bg_light'] ?? null);
        $deep = hw_room_cover_hex6($palette['bg_dark'] ?? null);
        if ($bg !== null) {
            $slots[0] = $bg;
        }
        if ($accent !== null) {
            $slots[1] = $accent;
        }
        if ($tint !== null) {
            $slots[2] = $tint;
        }
        $slots[3] = $paper ?? $slots[3];
        $slots[4] = $deep ?? $slots[4];
        return $slots;
    }
}

if (!function_exists('hw_room_cover_kind')) {
    function hw_room_cover_kind(int $story_id, string $genre): string {
        $pool = hw_room_cover_kind_pool($genre);
        $rng = hw_room_cover_rng($story_id & 0xFFFFFFFF);
        $index = hw_room_cover_u32($rng) % count($pool);
        return $pool[$index];
    }
}

if (!function_exists('hw_room_cover_wrap')) {
    /**
     * @return array<int,string>
     */
    function hw_room_cover_wrap(string $title): array {
        $text = preg_replace('/\s+/', ' ', trim($title));
        if (!is_string($text) || $text === '') {
            $text = 'Untitled';
        }
        $words = explode(' ', $text);
        $lines = [];
        $cur = '';
        foreach ($words as $word) {
            $piece = hw_room_cover_clip($word, 14);
            if ($cur === '') {
                $cur = $piece;
                continue;
            }
            if (count($lines) >= 2) {
                if (hw_room_cover_len($cur) + 1 + hw_room_cover_len($piece) <= 14) {
                    $cur .= ' ' . $piece;
                    continue;
                }
                break;
            }
            if (hw_room_cover_len($cur) + 1 + hw_room_cover_len($piece) <= 14) {
                $cur .= ' ' . $piece;
            } else {
                $lines[] = $cur;
                $cur = $piece;
            }
        }
        if ($cur !== '' && count($lines) < 3) {
            $lines[] = $cur;
        }
        return array_slice($lines, 0, 3);
    }
}

if (!function_exists('hw_room_cover_lum')) {
    function hw_room_cover_lum(string $hex): float {
        $c = ltrim($hex, '#');
        if (strlen($c) === 3) {
            $c = $c[0] . $c[0] . $c[1] . $c[1] . $c[2] . $c[2];
        }
        $channels = [
            hexdec(substr($c, 0, 2)) / 255,
            hexdec(substr($c, 2, 2)) / 255,
            hexdec(substr($c, 4, 2)) / 255,
        ];
        $lin = static function (float $v): float {
            if ($v <= 0.04045) {
                return $v / 12.92;
            }
            return (($v + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $lin($channels[0]) + 0.7152 * $lin($channels[1]) + 0.0722 * $lin($channels[2]);
    }
}

if (!function_exists('hw_room_cover_foil_tag')) {
    /**
     * @param array<int,string> $match
     */
    function hw_room_cover_foil_tag(array $match): string {
        $tag = $match[0];
        $foil = str_contains($tag, 'HW UI') ? 'url(#hw-g-foil2)' : 'url(#hw-g-foil)';
        if (preg_match('/fill="var\(--cv-(\d), (#[0-9a-fA-F]{6})\)"/', $tag, $var) === 1) {
            if (hw_room_cover_lum($var[2]) < 0.18) {
                return $tag;
            }
            $replaced = preg_replace('/fill="var\(--cv-\d, #[0-9a-fA-F]{6}\)"/', 'fill="' . $foil . '"', $tag, 1);
            return is_string($replaced) ? $replaced : $tag;
        }
        if (preg_match('/fill="(#[0-9a-fA-F]{3,6})"/', $tag, $hex) !== 1 || hw_room_cover_lum($hex[1]) < 0.18) {
            return $tag;
        }
        $replaced = preg_replace('/fill="#[0-9a-fA-F]{3,6}"/', 'fill="' . $foil . '"', $tag, 1);
        return is_string($replaced) ? $replaced : $tag;
    }
}

if (!function_exists('hw_room_cover_foilify')) {
    function hw_room_cover_foilify(string $svg): string {
        $svg = preg_replace_callback('/<text [^>]*>/', 'hw_room_cover_foil_tag', $svg);
        if (!is_string($svg)) {
            return '';
        }
        $found = [];
        $count = preg_match_all('/<text .*?<\/text>/s', $svg, $found);
        if ($count === false || $count === 0 || empty($found[0])) {
            return $svg;
        }
        foreach ($found[0] as $text) {
            $pos = strpos($svg, $text);
            if ($pos === false) {
                continue;
            }
            $svg = substr($svg, 0, $pos) . substr($svg, $pos + strlen($text));
        }
        $end = strpos($svg, '</svg>');
        if ($end === false) {
            return $svg;
        }
        return substr($svg, 0, $end) . '<g filter="url(#hw-f-foil)">' . implode('', $found[0]) . '</g></svg>';
    }
}

if (!function_exists('hw_room_cover_art_lantern')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_lantern(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($raw, $rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $c4 = hw_room_cover_cv($slots, 4);
        $defs = '<linearGradient id="' . $cid . 'a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c4 . '"/>'
            . '<stop offset="0.55" stop-color="' . $c1 . '"/><stop offset="1" stop-color="' . $c2 . '"/></linearGradient>'
            . '<linearGradient id="' . $cid . 'm1" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c1 . '"/>'
            . '<stop offset="1" stop-color="' . $c0 . '"/></linearGradient>'
            . '<linearGradient id="' . $cid . 'm2" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c0 . '"/>'
            . '<stop offset="1" stop-color="' . $c4 . '"/></linearGradient>'
            . '<linearGradient id="' . $cid . 'm3" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c4 . '"/>'
            . '<stop offset="1" stop-color="' . $c0 . '"/></linearGradient>'
            . '<radialGradient id="' . $cid . 'g"><stop offset="0" stop-color="' . $c3 . '" stop-opacity="0.95"/>'
            . '<stop offset="0.35" stop-color="' . $c2 . '" stop-opacity="0.45"/><stop offset="1" stop-color="' . $c2 . '" stop-opacity="0"/></radialGradient>'
            . '<filter id="' . $cid . 'b"><feGaussianBlur stdDeviation="1.4"/></filter>';
        $art = '<rect width="200" height="300" fill="url(#' . $cid . 'a)"/>'
            . '<circle cx="150" cy="104" r="15" fill="' . $c3 . '" opacity="0.90"/>'
            . '<path d="M0 190 L34 140 L58 168 L92 118 L128 172 L158 144 L200 188 V300 H0Z" fill="url(#' . $cid . 'm1)"/>'
            . '<path d="M0 218 L40 168 L72 204 L112 150 L150 206 L178 180 L200 204 V300 H0Z" fill="url(#' . $cid . 'm2)"/>'
            . '<path d="M0 252 L46 206 L86 240 L126 196 L168 240 L200 222 V300 H0Z" fill="url(#' . $cid . 'm3)"/>'
            . '<path d="M86 300 L114 300 L103 214 L97 214Z" fill="' . $c2 . '" opacity="0.42"/>'
            . '<circle cx="100" cy="176" r="62" fill="url(#' . $cid . 'g)"/>'
            . '<g transform="translate(100 168)"><path d="M-5 -24 a5 5 0 0 1 10 0" fill="none" stroke="' . $c4 . '" stroke-width="2.4"/>'
            . '<rect x="-9" y="-19" width="18" height="4" rx="1" fill="' . $c4 . '"/>'
            . '<path d="M-9 -15 H9 L11 12 H-11Z" fill="' . $c3 . '"/>'
            . '<path d="M-9 -15 H9 L11 12 H-11Z" fill="' . $c2 . '" opacity="0.60"/>'
            . '<path d="M0 -8 C4 -2 5 2 0 7 C-5 2 -4 -2 0 -8Z" fill="' . $c1 . '"/>'
            . '<path d="M-9 -15 V12 M0 -15 V12 M9 -15 V12" stroke="' . $c4 . '" stroke-width="1.5"/>'
            . '<rect x="-12" y="12" width="24" height="4" rx="1" fill="' . $c4 . '"/></g>'
            . '<g fill="' . $c3 . '"><circle cx="30" cy="40" r="0.9"/><circle cx="62" cy="58" r="0.7"/>'
            . '<circle cx="118" cy="30" r="1"/><circle cx="46" cy="90" r="0.7"/><circle cx="176" cy="60" r="0.8"/></g>';
        $txt = hw_room_cover_pair($lines, $author, 56, 29, $c3, 282, $c3, 700, 0, 1.1, 'normal', 85);
        return [$defs, $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_sunburst')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_sunburst(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($raw, $rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $c4 = hw_room_cover_cv($slots, 4);
        $rays = '';
        for ($i = 0; $i < 18; $i++) {
            $a0 = M_PI + $i * M_PI / 18;
            $a1 = $a0 + M_PI / 36;
            $rays .= '<path d="M100 220 L' . hw_room_cover_fmt_t(100 + 300 * cos($a0)) . ' ' . hw_room_cover_fmt_t(220 + 300 * sin($a0))
                . ' L' . hw_room_cover_fmt_t(100 + 300 * cos($a1)) . ' ' . hw_room_cover_fmt_t(220 + 300 * sin($a1))
                . 'Z" fill="' . $c2 . '" opacity="0.55"/>';
        }
        $defs = '<linearGradient id="' . $cid . 'a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c1 . '"/><stop offset="1" stop-color="' . $c0 . '"/></linearGradient>';
        $arches = '';
        foreach ([[78, $c3], [62, $c2], [46, $c1], [30, $c3], [14, $c3]] as $arch) {
            $r = $arch[0];
            $col = $arch[1];
            $arches .= '<path d="M' . (100 - $r) . ' 220 A' . $r . ' ' . $r . ' 0 0 1 ' . (100 + $r) . ' 220Z" fill="' . $col . '"/>';
        }
        $art = '<rect width="200" height="300" fill="url(#' . $cid . 'a)"/>' . $rays . $arches
            . '<rect y="220" width="200" height="80" fill="' . $c4 . '"/><path d="M0 220H200" stroke="' . $c3 . '" stroke-width="1"/>';
        $txt = hw_room_cover_pair($lines, $author, 244, 19, $c3, 288, $c2, 700, 0.04, 1.12, 'normal', 80);
        return [$defs, $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_deco')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_deco(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($raw, $rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $arcs = '';
        $i = 0;
        for ($r = 150; $r > 20; $r -= 16) {
            $sw = ($i % 2) ? '1.2' : '2.2';
            $arcs .= '<path d="M' . (100 - $r) . ' 300 A' . $r . ' ' . $r . ' 0 0 1 ' . (100 + $r) . ' 300" fill="none" stroke="' . $c2 . '" stroke-width="' . $sw . '" opacity="' . hw_room_cover_fmt_h(95 - $i * 7) . '"/>';
            $i++;
        }
        $ribs = '';
        for ($n = 1; $n < 12; $n++) {
            $x = hw_room_cover_fmt_t(100 + 170 * cos(M_PI * ($n / 12)));
            $y = hw_room_cover_fmt_t(300 - 170 * sin(M_PI * ($n / 12)));
            $ribs .= '<path d="M100 300 L' . $x . ' ' . $y . '" stroke="' . $c2 . '" stroke-width="0.7" opacity="0.55"/>';
        }
        $defs = '<radialGradient id="' . $cid . 'a" cx="0.5" cy="1" r="1"><stop offset="0" stop-color="' . $c1 . '"/><stop offset="1" stop-color="' . $c0 . '"/></radialGradient>';
        $art = '<rect width="200" height="300" fill="url(#' . $cid . 'a)"/>' . $ribs . $arcs
            . '<rect x="8" y="8" width="184" height="284" fill="none" stroke="' . $c2 . '" stroke-width="1"/>'
            . '<rect x="12" y="12" width="176" height="276" fill="none" stroke="' . $c2 . '" stroke-width="0.4" opacity="0.70"/>'
            . '<path d="M100 22 l6 8 -6 8 -6 -8z" fill="' . $c2 . '"/>';
        $txt = hw_room_cover_pair($lines, $author, 66, 21, $c2, 276, $c2, 600, 0.12, 1.2, 'normal', 90);
        return [$defs, $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_monogram')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_monogram(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $defs = '<filter id="' . $cid . 'cl" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency="0.9 0.6" numOctaves="2" seed="3"/><feColorMatrix values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 0.5 0"/></filter>';
        $art = '<rect width="200" height="300" fill="' . $c0 . '"/>'
            . '<rect width="200" height="300" filter="url(#' . $cid . 'cl)" opacity="0.55"/>'
            . '<rect x="14" y="14" width="172" height="272" fill="none" stroke="' . $c2 . '" stroke-width="1.6"/>'
            . '<rect x="19" y="19" width="162" height="262" fill="none" stroke="' . $c2 . '" stroke-width="0.6"/>'
            . '<circle cx="100" cy="126" r="48" fill="none" stroke="' . $c2 . '" stroke-width="1.4"/>'
            . '<circle cx="100" cy="126" r="42" fill="none" stroke="' . $c2 . '" stroke-width="0.5"/>';
        $txt = hw_room_cover_texts([hw_room_cover_mono($raw)], 152, 70, $c2, 700, 0, 1, 'italic')
            . hw_room_cover_texts($lines, 214, 15, $c3, 600, 0.1, 1.3)
            . hw_room_cover_author($author, 262, $c2);
        return [$defs, $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_constellation')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_constellation(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($raw);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c3 = hw_room_cover_cv($slots, 3);
        $c4 = hw_room_cover_cv($slots, 4);
        $pts = [[34, 70], [70, 50], [104, 84], [142, 60], [168, 104], [130, 134], [84, 126], [52, 162]];
        $lines_svg = '';
        $count = count($pts);
        for ($i = 0; $i < $count - 1; $i++) {
            $lines_svg .= '<line x1="' . $pts[$i][0] . '" y1="' . $pts[$i][1] . '" x2="' . $pts[$i + 1][0] . '" y2="' . $pts[$i + 1][1] . '" stroke="' . $c1 . '" stroke-width="0.6" opacity="0.60"/>';
        }
        $dots = '';
        foreach ($pts as $i => $pt) {
            $r = $i === 2 ? '2.2' : '1.5';
            $dots .= '<circle cx="' . $pt[0] . '" cy="' . $pt[1] . '" r="' . $r . '" fill="' . $c3 . '"/>';
        }
        $small = '';
        for ($n = 0; $n < 46; $n++) {
            $cx = hw_room_cover_randint($rng, 8, 192);
            $cy = hw_room_cover_randint($rng, 8, 200);
            $rr = hw_room_cover_pick($rng, [0.5, 0.7, 0.9]);
            $op = hw_room_cover_pick($rng, [40, 70]);
            $small .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . hw_room_cover_fmt_t((float) $rr) . '" fill="' . $c1 . '" opacity="' . hw_room_cover_fmt_h((int) $op) . '"/>';
        }
        $defs = '<linearGradient id="' . $cid . 'a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c0 . '"/><stop offset="1" stop-color="' . $c4 . '"/></linearGradient>'
            . '<radialGradient id="' . $cid . 'g"><stop offset="0" stop-color="' . $c3 . '" stop-opacity="0.90"/><stop offset="1" stop-color="' . $c1 . '" stop-opacity="0"/></radialGradient>';
        $art = '<rect width="200" height="300" fill="url(#' . $cid . 'a)"/>' . $small . $lines_svg
            . '<circle cx="104" cy="84" r="16" fill="url(#' . $cid . 'g)"/>' . $dots
            . '<path d="M0 300 V262 Q50 244 100 262 T200 256 V300Z" fill="' . $c4 . '"/>';
        $txt = hw_room_cover_pair($lines, $author, 236, 20, $c3, 286, $c1, 500, 0.02, 1.15, 'italic', 70);
        return [$defs, $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_split')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_split(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($cid, $raw, $rng);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $c4 = hw_room_cover_cv($slots, 4);
        $art = '<rect width="200" height="300" fill="' . $c4 . '"/>'
            . '<path d="M0 0 H200 V150 L0 230Z" fill="' . $c3 . '"/>'
            . '<circle cx="100" cy="190" r="26" fill="' . $c2 . '"/>'
            . '<path d="M0 230 L200 150" stroke="' . $c2 . '" stroke-width="2"/>';
        $txt = hw_room_cover_pair($lines, $author, 62, 30, $c4, 278, $c3, 800, -0.01, 1.05, 'normal', 85);
        return ['', $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_bauhaus')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_bauhaus(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($cid, $raw, $rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $art = '<rect width="200" height="300" fill="' . $c0 . '"/>'
            . '<path d="M20 20 H100 V100 A80 80 0 0 1 20 20Z" fill="' . $c1 . '"/>'
            . '<circle cx="140" cy="60" r="40" fill="' . $c2 . '"/>'
            . '<path d="M20 180 H100 A80 80 0 0 0 20 100Z" fill="' . $c3 . '"/>'
            . '<path d="M100 100 H180 V180 Z" fill="' . $c2 . '"/>'
            . '<circle cx="60" cy="140" r="10" fill="' . $c0 . '"/>'
            . '<rect x="100" y="100" width="80" height="4" fill="' . $c0 . '" opacity="0.50"/>';
        $txt = hw_room_cover_pair($lines, $author, 236, 22, $c3, 284, $c2, 700, 0, 1.12, 'normal', 80);
        return ['', $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_moonwave')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_moonwave(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($raw, $rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $c4 = hw_room_cover_cv($slots, 4);
        $waves = '';
        for ($i = 0; $i < 6; $i++) {
            $y0 = 170 + $i * 16;
            $y1 = 160 + $i * 16;
            $waves .= '<path d="M0 ' . $y0 . ' Q25 ' . $y1 . ' 50 ' . $y0 . ' T100 ' . $y0 . ' T150 ' . $y0 . ' T200 ' . $y0 . ' V300 H0Z" fill="' . $c1 . '" opacity="' . hw_room_cover_fmt_h(20 + $i * 10) . '"/>';
        }
        $defs = '<linearGradient id="' . $cid . 'a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c0 . '"/><stop offset="1" stop-color="' . $c4 . '"/></linearGradient>'
            . '<radialGradient id="' . $cid . 'g"><stop offset="0" stop-color="' . $c2 . '" stop-opacity="0.50"/><stop offset="1" stop-color="' . $c2 . '" stop-opacity="0"/></radialGradient>';
        $art = '<rect width="200" height="300" fill="url(#' . $cid . 'a)"/>'
            . '<circle cx="100" cy="120" r="78" fill="url(#' . $cid . 'g)"/>'
            . '<circle cx="100" cy="120" r="44" fill="' . $c3 . '"/>' . $waves;
        $txt = hw_room_cover_pair($lines, $author, 252, 19, $c3, 286, $c2, 600, 0.02, 1.15, 'normal', 80);
        return [$defs, $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_skyline')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_skyline(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($raw);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $c4 = hw_room_cover_cv($slots, 4);
        $b = '';
        $x = 0;
        while ($x < 200) {
            $w = hw_room_cover_randint($rng, 14, 30);
            $h = hw_room_cover_randint($rng, 50, 150);
            $b .= '<rect x="' . $x . '" y="' . (250 - $h) . '" width="' . $w . '" height="' . ($h + 50) . '" fill="' . $c4 . '"/>';
            $yy = 250 - $h + 8;
            while ($yy < 248) {
                $xx = $x + 4;
                $limit = $x + $w - 4;
                while ($xx < $limit) {
                    if (hw_room_cover_u32($rng) <= 1374389534) {
                        $b .= '<rect x="' . $xx . '" y="' . $yy . '" width="3" height="4" fill="' . $c2 . '" opacity="0.90"/>';
                    }
                    $xx += 8;
                }
                $yy += 12;
            }
            $x += $w + hw_room_cover_randint($rng, 0, 3);
        }
        $defs = '<linearGradient id="' . $cid . 'a" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c0 . '"/><stop offset="0.70" stop-color="' . $c1 . '"/><stop offset="1" stop-color="' . $c2 . '"/></linearGradient>';
        $art = '<rect width="200" height="300" fill="url(#' . $cid . 'a)"/><circle cx="148" cy="92" r="20" fill="' . $c3 . '" opacity="0.90"/>' . $b;
        $txt = hw_room_cover_pair($lines, $author, 54, 21, $c3, 284, $c3, 700, 0.04, 1.15, 'normal', 70);
        return [$defs, $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_leaf')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_leaf(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($cid, $raw, $rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $c4 = hw_room_cover_cv($slots, 4);
        $leaves = '';
        $i = 0;
        foreach ([-70, -45, -20, 20, 45, 70] as $angle) {
            $col = ($i % 2) ? $c2 : $c1;
            $leaves .= '<g transform="translate(100 230) rotate(' . $angle . ')"><path d="M0 0 C-22 -40 -20 -90 0 -128 C20 -90 22 -40 0 0Z" fill="' . $col . '" opacity="0.92"/><path d="M0 0 V-120" stroke="' . $c0 . '" stroke-width="1.2"/></g>';
            $i++;
        }
        $art = '<rect width="200" height="300" fill="' . $c0 . '"/>'
            . '<circle cx="100" cy="150" r="96" fill="' . $c4 . '"/>' . $leaves
            . '<rect x="94" y="226" width="12" height="30" fill="' . $c2 . '"/>';
        $txt = hw_room_cover_pair($lines, $author, 40, 20, $c2, 284, $c2, 600, 0, 1.15, 'italic', 80);
        return ['', $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_arch')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_arch(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($cid, $raw, $rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $c4 = hw_room_cover_cv($slots, 4);
        $arches = '';
        foreach ([[70, $c1], [54, $c2], [38, $c3], [22, $c3]] as $arch) {
            $w = $arch[0];
            $col = $arch[1];
            $arches .= '<path d="M' . (100 - $w) . ' 250 V150 A' . $w . ' ' . $w . ' 0 0 1 ' . (100 + $w) . ' 150 V250Z" fill="' . $col . '"/>';
        }
        $art = '<rect width="200" height="300" fill="' . $c0 . '"/>'
            . '<rect y="250" width="200" height="50" fill="' . $c4 . '"/>' . $arches
            . '<path d="M0 250H200" stroke="' . $c2 . '" stroke-width="0.8"/>';
        $txt = hw_room_cover_pair($lines, $author, 40, 19, $c2, 284, $c2, 600, 0.1, 1.2, 'normal', 80);
        return ['', $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_tri')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_tri(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($cid, $raw, $rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $c4 = hw_room_cover_cv($slots, 4);
        $band = [$c0, $c1, $c2];
        $tri = '';
        for ($r = 0; $r < 6; $r++) {
            for ($k = 0; $k < 5; $k++) {
                $x = $k * 40 + ($r % 2 ? 20 : 0);
                $y = $r * 34;
                $op = 55 + (($r * $k) % 3) * 20;
                $tri .= '<path d="M' . $x . ' ' . ($y + 34) . ' L' . ($x + 20) . ' ' . $y . ' L' . ($x + 40) . ' ' . ($y + 34) . 'Z" fill="' . $band[($r + $k) % 3] . '" opacity="' . hw_room_cover_fmt_h($op) . '"/>';
            }
        }
        $art = '<rect width="200" height="300" fill="' . $c4 . '"/>' . $tri . '<rect y="196" width="200" height="104" fill="' . $c4 . '"/>';
        $txt = hw_room_cover_pair($lines, $author, 236, 21, $c3, 284, $c2, 700, 0.04, 1.12, 'normal', 80);
        return ['', $art, $txt];
    }
}

if (!function_exists('hw_room_cover_dispatch')) {
    /**
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_dispatch(string $kind, string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        switch ($kind) {
            case 'lantern':
                return hw_room_cover_art_lantern($cid, $slots, $lines, $author, $raw, $rng);
            case 'sunburst':
                return hw_room_cover_art_sunburst($cid, $slots, $lines, $author, $raw, $rng);
            case 'deco':
                return hw_room_cover_art_deco($cid, $slots, $lines, $author, $raw, $rng);
            case 'monogram':
                return hw_room_cover_art_monogram($cid, $slots, $lines, $author, $raw, $rng);
            case 'constellation':
                return hw_room_cover_art_constellation($cid, $slots, $lines, $author, $raw, $rng);
            case 'split':
                return hw_room_cover_art_split($cid, $slots, $lines, $author, $raw, $rng);
            case 'bauhaus':
                return hw_room_cover_art_bauhaus($cid, $slots, $lines, $author, $raw, $rng);
            case 'moonwave':
                return hw_room_cover_art_moonwave($cid, $slots, $lines, $author, $raw, $rng);
            case 'skyline':
                return hw_room_cover_art_skyline($cid, $slots, $lines, $author, $raw, $rng);
            case 'leaf':
                return hw_room_cover_art_leaf($cid, $slots, $lines, $author, $raw, $rng);
            case 'arch':
                return hw_room_cover_art_arch($cid, $slots, $lines, $author, $raw, $rng);
            default:
                return hw_room_cover_art_tri($cid, $slots, $lines, $author, $raw, $rng);
        }
    }
}

if (!function_exists('hw_room_cover_inner')) {
    /**
     * @param array<int,string> $slots
     */
    function hw_room_cover_inner(string $kind, string $cid, string $title, string $author, array $slots, int $seed): string {
        $raw = $title;
        $lines = array_values(array_filter(explode('|', $raw), static function ($line) {
            return $line !== '';
        }));
        if ($lines === []) {
            $lines = ['Untitled'];
        }
        $rng = hw_room_cover_rng($seed);
        [$defs, $art, $txt] = hw_room_cover_dispatch($kind, $cid, $slots, $lines, $author, $raw, $rng);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 300" preserveAspectRatio="xMidYMid slice" width="100%" height="100%"><defs>'
            . $defs . '</defs>' . $art . $txt . '</svg>';
    }
}

if (!function_exists('hw_room_cover_enhanced')) {
    /**
     * @param array<int,string> $slots
     */
    function hw_room_cover_enhanced(string $kind, string $cid, string $title, string $author, array $slots, string $tier, int $seed): string {
        $svg = hw_room_cover_foilify(hw_room_cover_inner($kind, $cid, $title, $author, $slots, $seed));
        if (!preg_match('/<svg[^>]*>/', $svg, $open, PREG_OFFSET_CAPTURE)) {
            return $svg;
        }
        $start = $open[0][1] + strlen($open[0][0]);
        $end = strrpos($svg, '</svg>');
        $inner = $end === false ? substr($svg, $start) : substr($svg, $start, $end - $start);
        $parts = '<g clip-path="url(#hw-c-board)" style="isolation:isolate"><g>' . $inner . '</g>';
        $parts .= '<rect width="200" height="300" filter="url(#hw-f-linen)" style="mix-blend-mode:soft-light" opacity="0.70"/>';
        if ($tier === 'hero') {
            $parts .= '<rect width="200" height="300" filter="url(#hw-f-tooth)" style="mix-blend-mode:overlay" opacity="0.28"/>';
            $parts .= '<rect width="200" height="300" filter="url(#hw-f-linen-spec)" style="mix-blend-mode:screen" opacity="0.30"/>';
        }
        if ($tier !== 'thumb') {
            $parts .= '<rect width="200" height="300" fill="url(#hw-g-key)" style="mix-blend-mode:soft-light"/>';
        }
        if ($tier === 'hero') {
            $parts .= '<rect width="200" height="300" fill="url(#hw-g-sweep)" style="mix-blend-mode:screen"/>';
        }
        $parts .= '<rect width="200" height="300" fill="url(#hw-g-vig)" style="mix-blend-mode:multiply"/>';
        $parts .= '<rect x="0" y="0" width="10" height="300" fill="url(#hw-g-spine)"/>'
            . '<rect x="10.2" y="0" width="1.5" height="300" fill="var(--cv-4, #000000)" opacity="0.50"/>'
            . '<rect x="11.7" y="0" width="0.9" height="300" fill="var(--cv-3, #ffffff)" opacity="0.20"/>'
            . '<rect x="12.6" y="0" width="5" height="300" fill="var(--cv-4, #000000)" opacity="0.10"/>';
        if ($tier !== 'thumb') {
            $rim = $tier === 'hero' ? 'rim' : 'rim-fine';
            $ro = $tier === 'hero' ? '0.50' : '0.40';
            $parts .= '<use href="#hw-p-board" fill="var(--cv-4, #000000)" filter="url(#hw-f-' . $rim . ')" style="mix-blend-mode:screen" opacity="' . $ro . '"/>';
        }
        $parts .= '</g>';
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 300" preserveAspectRatio="xMidYMid slice" width="100%" height="100%" style="display:block" aria-hidden="true">' . $parts . '</svg>';
    }
}
