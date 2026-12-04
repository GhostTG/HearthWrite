<?php
/**
 * Procedural Room covers (P1A-12).
 *
 * Port of design/assets/pipeline/py/covers.py and hw_covers.py. The same story
 * id, tier, title, author, genre, pack and palette produce the same SVG as the
 * Python reference (tests/fixtures/room-covers). Colour is var(--cv-0..4) with
 * allow-listed fallbacks. Geometry is seeded xorshift32 from the story id.
 *
 * hw_room_cover_svg() returns an empty string when the Room flag function
 * exists and is off, so a caller cannot paint with the flag off.
 *
 * P1A-13 delivery: hw_room_cover_url() writes
 * uploads/hw-room-covers/<id>-<tier>-<pack>-<ver>.svg and returns that URL.
 * The version changes when the title, author, genre or palette changes, and
 * older versions for that id, tier and pack are deleted. If the uploads
 * directory cannot be written, the URL is a same-origin stream that sends
 * the SVG with image/svg+xml and a long cache lifetime. The flag-off
 * no-cover string stays on the legacy caller.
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
        // Slice 2b: every no-cover / PG-auto fallback is typographic cloth or board.
        unset($genre);
        return ['cloth', 'board'];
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
        $max = 16;
        $max_lines = 4;
        foreach ($words as $word) {
            $piece = hw_room_cover_clip($word, $max);
            if ($cur === '') {
                $cur = $piece;
                continue;
            }
            if (count($lines) >= ($max_lines - 1)) {
                if (hw_room_cover_len($cur) + 1 + hw_room_cover_len($piece) <= $max) {
                    $cur .= ' ' . $piece;
                    continue;
                }
                if (hw_room_cover_len($cur) + 2 <= $max) {
                    $cur = hw_room_cover_clip($cur . ' ' . $piece, $max - 1) . '…';
                } else {
                    $cur = hw_room_cover_clip($cur, $max - 1) . '…';
                }
                break;
            }
            if (hw_room_cover_len($cur) + 1 + hw_room_cover_len($piece) <= $max) {
                $cur .= ' ' . $piece;
            } else {
                $lines[] = $cur;
                $cur = $piece;
            }
        }
        if ($cur !== '' && count($lines) < $max_lines) {
            $lines[] = $cur;
        }
        return array_slice($lines, 0, $max_lines);
    }
}

if (!function_exists('hw_room_cover_lum')) {
    function hw_room_cover_lum(string $hex): float {
        if (preg_match('/var\(--cv-\d+,\s*(#[0-9a-fA-F]{3,8})\)/', $hex, $var) === 1) {
            $hex = $var[1];
        }
        $c = ltrim($hex, '#');
        if (strlen($c) === 3) {
            $c = $c[0] . $c[0] . $c[1] . $c[1] . $c[2] . $c[2];
        }
        if (strlen($c) !== 6 || !ctype_xdigit($c)) {
            return 0.0;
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


if (!function_exists('hw_room_cover_art_cloth')) {
    /**
     * Muted cloth dye: solid board, inset rule, title + author in cover serif.
     *
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_cloth(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($cid, $raw, $rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $c4 = hw_room_cover_cv($slots, 4);
        $dye = hw_room_cover_lum($c0) > 0.45 ? $c4 : $c0;
        $ink = hw_room_cover_lum($dye) > 0.45 ? $c4 : $c3;
        $rule = hw_room_cover_lum($dye) > 0.45 ? $c1 : $c2;
        if (hw_room_cover_lum($rule) < 0.2 && hw_room_cover_lum($dye) < 0.3) {
            $rule = $c3;
        }
        $art = '<rect width="200" height="300" fill="' . $dye . '"/>'
            . '<rect x="14" y="14" width="172" height="272" fill="none" stroke="' . $rule . '" stroke-width="1.2" opacity="0.55"/>'
            . '<rect x="18" y="18" width="164" height="264" fill="none" stroke="' . $rule . '" stroke-width="0.6" opacity="0.35"/>'
            . '<line x1="36" y1="118" x2="164" y2="118" stroke="' . $rule . '" stroke-width="1" opacity="0.70"/>'
            . '<line x1="52" y1="122" x2="148" y2="122" stroke="' . $rule . '" stroke-width="0.6" opacity="0.40"/>';
        $n = max(1, count($lines));
        $size = $n >= 4 ? 15.5 : ($n === 3 ? 17.5 : ($n === 2 ? 19.5 : 22.0));
        $fam = "font-family:Georgia,'Times New Roman',Times,serif";
        $txt = hw_room_cover_texts($lines, 148.0, $size, $ink, 600, 0.04, 1.18, 'normal', 'middle', 100, 100, $fam);
        $txt .= '<line x1="48" y1="236" x2="152" y2="236" stroke="' . $rule . '" stroke-width="0.9" opacity="0.65"/>';
        if (trim($author) !== '') {
            $txt .= hw_room_cover_texts([hw_room_cover_upper($author)], 258, 7.5, $ink, 600, 0.28, 1.0, 'normal', 'middle', 100, 78, $fam);
        }
        return ['', $art, $txt];
    }
}

if (!function_exists('hw_room_cover_art_board')) {
    /**
     * Board dye: panel field, corner ornaments, title block + author.
     *
     * @param array<int,string> $slots
     * @param array<int,string> $lines
     * @param array{x:int}      $rng
     * @return array{0:string,1:string,2:string}
     */
    function hw_room_cover_art_board(string $cid, array $slots, array $lines, string $author, string $raw, array &$rng): array {
        unset($cid, $raw, $rng);
        $c0 = hw_room_cover_cv($slots, 0);
        $c1 = hw_room_cover_cv($slots, 1);
        $c2 = hw_room_cover_cv($slots, 2);
        $c3 = hw_room_cover_cv($slots, 3);
        $c4 = hw_room_cover_cv($slots, 4);
        $dye = hw_room_cover_lum($c0) > 0.45 ? $c4 : $c0;
        $panel = hw_room_cover_lum($c1) > 0.55 ? $c4 : $c1;
        if (hw_room_cover_lum($panel) > 0.4) {
            $panel = $c4;
        }
        $ink = hw_room_cover_lum($panel) > 0.45 ? $c4 : $c3;
        $rule = $c2;
        if (hw_room_cover_lum($rule) < 0.18) {
            $rule = $c3;
        }
        $corner = static function (float $x, float $y, int $sx, int $sy) use ($rule): string {
            return '<path d="M' . $x . ' ' . ($y + 14 * $sy) . ' V' . $y . ' H' . ($x + 14 * $sx) . '" fill="none" stroke="' . $rule . '" stroke-width="1.1" opacity="0.70"/>'
                . '<path d="M' . $x . ' ' . ($y + 8 * $sy) . ' V' . $y . ' H' . ($x + 8 * $sx) . '" fill="none" stroke="' . $rule . '" stroke-width="0.55" opacity="0.40"/>';
        };
        $art = '<rect width="200" height="300" fill="' . $dye . '"/>'
            . '<rect x="22" y="36" width="156" height="228" fill="' . $panel . '" opacity="0.92"/>'
            . '<rect x="22" y="36" width="156" height="228" fill="none" stroke="' . $rule . '" stroke-width="1" opacity="0.50"/>'
            . $corner(28, 42, 1, 1) . $corner(172, 42, -1, 1)
            . $corner(28, 258, 1, -1) . $corner(172, 258, -1, -1)
            . '<line x1="44" y1="78" x2="156" y2="78" stroke="' . $rule . '" stroke-width="0.8" opacity="0.55"/>';
        $n = max(1, count($lines));
        $size = $n >= 4 ? 15.0 : ($n === 3 ? 16.5 : ($n === 2 ? 18.5 : 21.0));
        $fam = "font-family:Georgia,'Times New Roman',Times,serif";
        $txt = hw_room_cover_texts($lines, 128, $size, $ink, 600, 0.03, 1.16, 'normal', 'middle', 100, 100, $fam);
        $txt .= '<line x1="54" y1="220" x2="146" y2="220" stroke="' . $rule . '" stroke-width="0.8" opacity="0.60"/>';
        if (trim($author) !== '') {
            $txt .= hw_room_cover_texts([hw_room_cover_upper($author)], 246, 7.5, $ink, 600, 0.28, 1.0, 'normal', 'middle', 100, 78, $fam);
        }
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
            case 'board':
                return hw_room_cover_art_board($cid, $slots, $lines, $author, $raw, $rng);
            case 'cloth':
            default:
                return hw_room_cover_art_cloth($cid, $slots, $lines, $author, $raw, $rng);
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
        // Cloth/board are typographic — keep solid paper ink (no foil wash).
        $inner = hw_room_cover_inner($kind, $cid, $title, $author, $slots, $seed);
        $svg = in_array($kind, ['cloth', 'board'], true) ? $inner : hw_room_cover_foilify($inner);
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

if (!function_exists('hw_room_cover_response_headers')) {
    /**
     * Headers for a cached cover response. The file URL is immutable because
     * the version is in the name, so a long cache lifetime is safe.
     *
     * @return array<string,string>
     */
    function hw_room_cover_response_headers(): array {
        return [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}

if (!function_exists('hw_room_cover_cache_bind')) {
    /**
     * Point the cache at a directory for tests. Null, null restores uploads.
     */
    function hw_room_cover_cache_bind(?string $dir, ?string $baseurl): void {
        if ($dir === null && $baseurl === null) {
            unset($GLOBALS['hw_room_cover_cache_dir'], $GLOBALS['hw_room_cover_cache_baseurl']);
            return;
        }
        $GLOBALS['hw_room_cover_cache_dir'] = (string) $dir;
        $GLOBALS['hw_room_cover_cache_baseurl'] = (string) $baseurl;
    }
}

if (!function_exists('hw_room_cover_cache_dir')) {
    function hw_room_cover_cache_dir(): string {
        if (array_key_exists('hw_room_cover_cache_dir', $GLOBALS) && is_string($GLOBALS['hw_room_cover_cache_dir'])) {
            return rtrim(str_replace('\\', '/', $GLOBALS['hw_room_cover_cache_dir']), '/');
        }
        if (!function_exists('wp_upload_dir')) {
            return '';
        }
        $uploads = wp_upload_dir();
        if (!is_array($uploads) || !empty($uploads['error']) || empty($uploads['basedir'])) {
            return '';
        }
        return rtrim(str_replace('\\', '/', (string) $uploads['basedir']), '/') . '/hw-room-covers';
    }
}

if (!function_exists('hw_room_cover_cache_baseurl')) {
    function hw_room_cover_cache_baseurl(): string {
        if (array_key_exists('hw_room_cover_cache_baseurl', $GLOBALS) && is_string($GLOBALS['hw_room_cover_cache_baseurl'])) {
            return rtrim($GLOBALS['hw_room_cover_cache_baseurl'], '/');
        }
        if (!function_exists('wp_upload_dir')) {
            return '';
        }
        $uploads = wp_upload_dir();
        if (!is_array($uploads) || !empty($uploads['error']) || empty($uploads['baseurl'])) {
            return '';
        }
        return rtrim((string) $uploads['baseurl'], '/') . '/hw-room-covers';
    }
}

if (!function_exists('hw_room_cover_palette_stamp')) {
    /**
     * @param array<string,mixed>|null $palette
     */
    function hw_room_cover_palette_stamp(?array $palette): string {
        if (!is_array($palette) || $palette === []) {
            return '';
        }
        $sorted = hw_room_cover_ksort_deep($palette);
        $json = json_encode($sorted);
        return is_string($json) ? $json : '';
    }
}

if (!function_exists('hw_room_cover_ksort_deep')) {
    /**
     * @param array<mixed> $value
     * @return array<mixed>
     */
    function hw_room_cover_ksort_deep(array $value): array {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = hw_room_cover_ksort_deep($item);
            }
        }
        ksort($value);
        return $value;
    }
}

if (!function_exists('hw_room_cover_delivery_opts')) {
    /**
     * Title, author, genre and pack used both to draw and to name the cache file.
     *
     * @param array<string,mixed> $opts
     * @return array<string,mixed>
     */
    function hw_room_cover_delivery_opts(int $story_id, array $opts): array {
        if ((!isset($opts['title']) || (string) $opts['title'] === '') && $story_id > 0 && function_exists('get_the_title')) {
            $opts['title'] = (string) get_the_title($story_id);
        }
        if ((!isset($opts['author']) || (string) $opts['author'] === '') && $story_id > 0 && function_exists('get_post_field') && function_exists('get_the_author_meta')) {
            $author_id = (int) get_post_field('post_author', $story_id);
            if ($author_id > 0) {
                $opts['author'] = (string) get_the_author_meta('display_name', $author_id);
            }
        }
        if ((!isset($opts['genre']) || (string) $opts['genre'] === '') && $story_id > 0 && function_exists('get_the_terms')) {
            $terms = get_the_terms($story_id, 'genre');
            if (is_array($terms) && isset($terms[0]->name)) {
                $opts['genre'] = (string) $terms[0]->name;
            }
        }
        if (!isset($opts['pack']) || (string) $opts['pack'] === '') {
            $opts['pack'] = function_exists('hw_room_pack_current') ? (string) hw_room_pack_current() : 'ember';
        }
        $opts['pack'] = hw_room_cover_pack_key((string) $opts['pack']);
        return $opts;
    }
}

if (!function_exists('hw_room_cover_cache_ver')) {
    /**
     * Changes when the title, author, genre, pack or palette changes.
     *
     * @param array<string,mixed> $opts
     */
    function hw_room_cover_cache_ver(int $story_id, array $opts): string {
        $title = hw_room_cover_clip((string) ($opts['title'] ?? ''), 120);
        $author = hw_room_cover_clip((string) ($opts['author'] ?? ''), 80);
        $genre = (string) ($opts['genre'] ?? '');
        $pack = hw_room_cover_pack_key((string) ($opts['pack'] ?? 'ember'));
        $stamp = hw_room_cover_palette_stamp(hw_room_cover_palette_input($story_id, $opts));
        return substr(hash('sha256', $title . "\n" . $author . "\n" . $genre . "\n" . $pack . "\n" . $stamp . "\ncloth-v3"), 0, 12);
    }
}

if (!function_exists('hw_room_cover_cache_name')) {
    function hw_room_cover_cache_name(int $story_id, string $tier, string $pack, string $ver): string {
        if ($story_id <= 0 || !in_array($tier, ['shelf', 'hero', 'thumb'], true)) {
            return '';
        }
        $pack = hw_room_cover_pack_key($pack);
        if (preg_match('/^[a-f0-9]{12}$/', $ver) !== 1) {
            return '';
        }
        return $story_id . '-' . $tier . '-' . $pack . '-' . $ver . '.svg';
    }
}

if (!function_exists('hw_room_cover_svg_is_safe')) {
    function hw_room_cover_svg_is_safe(string $svg): bool {
        return strncmp($svg, '<svg', 4) === 0 && stripos($svg, '<script') === false;
    }
}

if (!function_exists('hw_room_cover_ensure_dir')) {
    function hw_room_cover_ensure_dir(string $dir): bool {
        if ($dir === '') {
            return false;
        }
        if (!is_dir($dir)) {
            $parent = dirname($dir);
            if ($parent !== '' && is_file($parent)) {
                return false;
            }
            if (function_exists('wp_mkdir_p')) {
                if (!wp_mkdir_p($dir)) {
                    return false;
                }
            } elseif (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                return false;
            }
        }
        if (!is_writable($dir)) {
            return false;
        }
        $htaccess = $dir . '/.htaccess';
        $rules = "<IfModule mod_mime.c>\nAddType image/svg+xml .svg\n</IfModule>\n"
            . "<IfModule mod_headers.c>\n<FilesMatch \"\\.svg$\">\n"
            . "Header set Content-Type \"image/svg+xml; charset=utf-8\"\n"
            . "Header set Cache-Control \"public, max-age=31536000, immutable\"\n"
            . "Header set X-Content-Type-Options \"nosniff\"\n"
            . "</FilesMatch>\n</IfModule>\n";
        if (!is_file($htaccess) || file_get_contents($htaccess) !== $rules) {
            file_put_contents($htaccess, $rules, LOCK_EX);
        }
        return true;
    }
}

if (!function_exists('hw_room_cover_prune')) {
    function hw_room_cover_prune(string $dir, int $story_id, string $tier, string $pack, string $keep): void {
        $prefix = $dir . '/' . $story_id . '-' . $tier . '-' . hw_room_cover_pack_key($pack) . '-';
        $found = glob($prefix . '*.svg');
        if (!is_array($found)) {
            return;
        }
        foreach ($found as $path) {
            if (basename((string) $path) !== $keep) {
                unlink((string) $path);
            }
        }
    }
}

if (!function_exists('hw_room_cover_cached_body')) {
    function hw_room_cover_cached_body(int $story_id, string $tier, string $pack, string $ver): string {
        $name = hw_room_cover_cache_name($story_id, $tier, $pack, $ver);
        $dir = hw_room_cover_cache_dir();
        if ($name === '' || $dir === '') {
            return '';
        }
        $path = $dir . '/' . $name;
        if (!is_file($path)) {
            return '';
        }
        $body = file_get_contents($path);
        return is_string($body) ? $body : '';
    }
}

if (!function_exists('hw_room_cover_write')) {
    function hw_room_cover_write(int $story_id, string $tier, string $pack, string $ver, string $svg): string {
        $name = hw_room_cover_cache_name($story_id, $tier, $pack, $ver);
        $dir = hw_room_cover_cache_dir();
        $base = hw_room_cover_cache_baseurl();
        if ($name === '' || $dir === '' || $base === '' || !hw_room_cover_svg_is_safe($svg)) {
            return '';
        }
        if (!hw_room_cover_ensure_dir($dir)) {
            return '';
        }
        $path = $dir . '/' . $name;
        if (!is_file($path) && file_put_contents($path, $svg, LOCK_EX) === false) {
            return '';
        }
        hw_room_cover_prune($dir, $story_id, $tier, $pack, $name);
        return $base . '/' . $name;
    }
}

if (!function_exists('hw_room_cover_stream_url')) {
    function hw_room_cover_stream_url(int $story_id, string $tier, string $pack, string $ver): string {
        if (!function_exists('add_query_arg') || !function_exists('home_url')) {
            return '';
        }
        return (string) add_query_arg(
            [
                'hw_room_cover' => (string) $story_id,
                'hw_room_cover_tier' => $tier,
                'hw_room_cover_pack' => $pack,
                'hw_room_cover_ver' => $ver,
            ],
            home_url('/')
        );
    }
}

if (!function_exists('hw_room_cover_inline_url')) {
    function hw_room_cover_inline_url(string $svg): string {
        return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
    }
}

if (!function_exists('hw_room_cover_url')) {
    /**
     * Public URL of the procedural cover for a story that has no image.
     *
     * Empty when the Room flag function exists and is off. The file name is
     * <id>-<tier>-<pack>-<ver>.svg under uploads/hw-room-covers/.
     *
     * @param array<string,mixed> $opts
     */
    function hw_room_cover_url(int $story_id, string $tier = 'shelf', array $opts = []): string {
        if (function_exists('hw_room_ui_enabled') && !hw_room_ui_enabled()) {
            return '';
        }
        $story_id = max(0, $story_id);
        if (!in_array($tier, ['shelf', 'hero', 'thumb'], true)) {
            $tier = 'shelf';
        }
        if ($story_id <= 0) {
            return '';
        }
        $opts = hw_room_cover_delivery_opts($story_id, $opts);
        $pack = (string) $opts['pack'];
        $ver = hw_room_cover_cache_ver($story_id, $opts);
        $cached = hw_room_cover_cached_body($story_id, $tier, $pack, $ver);
        if (hw_room_cover_svg_is_safe($cached)) {
            $name = hw_room_cover_cache_name($story_id, $tier, $pack, $ver);
            $base = hw_room_cover_cache_baseurl();
            if ($name !== '' && $base !== '') {
                return $base . '/' . $name;
            }
        }
        $svg = hw_room_cover_svg($story_id, $tier, $opts);
        if (!hw_room_cover_svg_is_safe($svg)) {
            return '';
        }
        $stored = hw_room_cover_write($story_id, $tier, $pack, $ver, $svg);
        if ($stored !== '') {
            return $stored;
        }
        $stream = hw_room_cover_stream_url($story_id, $tier, $pack, $ver);
        if ($stream !== '') {
            return $stream;
        }
        return hw_room_cover_inline_url($svg);
    }
}

if (!function_exists('hw_room_nocover_url')) {
    /**
     * Room surfaces use the procedural cover. Every other request keeps $legacy.
     */
    function hw_room_nocover_url(int $story_id, string $tier, string $surface, string $legacy): string {
        if ($story_id > 0 && function_exists('hw_room_surface_enabled') && hw_room_surface_enabled($surface)) {
            $url = hw_room_cover_url($story_id, $tier);
            if ($url !== '') {
                return $url;
            }
            return '';
        }
        return $legacy;
    }
}

if (!function_exists('hw_room_cover_request_text')) {
    /**
     * One token from the public cover query. Arrays are rejected.
     * The response is a public image, the same as a file in uploads, so there is no nonce.
     */
    // Public image GET. The value is unslashed, then reduced to a cache token.
    // phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
    function hw_room_cover_request_text(string $key): string {
        if (!isset($_GET[$key]) || is_array($_GET[$key]) || is_object($_GET[$key])) {
            return '';
        }
        $raw = $_GET[$key];
        if (function_exists('wp_unslash')) {
            $raw = wp_unslash($raw);
        }
        if (!is_string($raw)) {
            return '';
        }
        $clean = preg_replace('/[^A-Za-z0-9_\-]/', '', trim($raw));
        return is_string($clean) ? $clean : '';
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
}

if (!function_exists('hw_room_cover_request_result')) {
    /**
     * Body and headers for the stream fallback. A version that is not the
     * current cover, and is not already on disk, is a miss.
     *
     * @return array{status:int,headers:array<string,string>,body:string}
     */
    function hw_room_cover_request_result(): array {
        $miss = [
            'status' => 404,
            'headers' => [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Cache-Control' => 'no-store',
            ],
            'body' => '',
        ];
        $story_id = (int) hw_room_cover_request_text('hw_room_cover');
        $tier = hw_room_cover_request_text('hw_room_cover_tier');
        if (!in_array($tier, ['shelf', 'hero', 'thumb'], true)) {
            $tier = 'shelf';
        }
        $pack = hw_room_cover_pack_key(hw_room_cover_request_text('hw_room_cover_pack'));
        $ver = hw_room_cover_request_text('hw_room_cover_ver');
        if ($story_id <= 0 || preg_match('/^[a-f0-9]{12}$/', $ver) !== 1) {
            return $miss;
        }
        $body = hw_room_cover_cached_body($story_id, $tier, $pack, $ver);
        if (!hw_room_cover_svg_is_safe($body)) {
            $opts = hw_room_cover_delivery_opts($story_id, ['pack' => $pack]);
            if (!hash_equals(hw_room_cover_cache_ver($story_id, $opts), $ver)) {
                return $miss;
            }
            $body = hw_room_cover_svg($story_id, $tier, $opts);
            if (!hw_room_cover_svg_is_safe($body)) {
                return $miss;
            }
            hw_room_cover_write($story_id, $tier, $pack, $ver, $body);
        }
        return [
            'status' => 200,
            'headers' => hw_room_cover_response_headers(),
            'body' => $body,
        ];
    }
}

if (!function_exists('hw_room_cover_maybe_send')) {
    /**
     * Stream a cover when the file cache could not be written.
     * Flag off leaves the request on the normal template.
     */
    function hw_room_cover_maybe_send(): void {
        if (hw_room_cover_request_text('hw_room_cover') === '') {
            return;
        }
        if (function_exists('hw_room_ui_enabled') && !hw_room_ui_enabled()) {
            return;
        }
        $result = hw_room_cover_request_result();
        if (!headers_sent()) {
            http_response_code($result['status']);
            foreach ($result['headers'] as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        echo $result['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }
}

if (function_exists('add_action')) {
    add_action('template_redirect', 'hw_room_cover_maybe_send', 0);
}
