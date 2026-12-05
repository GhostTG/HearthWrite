<?php
/**
 * Cover palette v2 (Room P0-11).
 *
 * Pure OKLCH math: a 64px sample, seeded k-means, contrast guards.
 * P0-12 stores the result in story meta `hw_cover_palette` when the featured
 * image changes, and exposes a dry-run-by-default WP-CLI backfill.
 * Nothing here paints a page. The JS sampler still runs until a later slice
 * stamps `data-hw-palette="meta"` on the hero.
 *
 * D5 (Tre, 2026-10-12): hues 280–330° are chroma-capped (OKLCH C ≤ 0.04)
 * so they read as grey-mauve. The cap is filterable
 * (`hw_cover_palette_hue_policy`) and also replaces the night moon glow
 * `#cdb8ff` via hw_cp_moon_glow(). Scene files still carry the old literal
 * until P1A-14.
 *
 * Pack fallback colours come from STORY-PAGE-SPEC §4.4 and hw_tokens.py.
 * null in the result means "use that pack value".
 *
 * Follow-up (not this slice): read those pack colours from the token files
 * once P0-08 lands `--hw-pg-*`. They are not in CSS/HearthWriteThemePacks.css
 * or frontend/src/tokens yet, and the live `--hw-bg` values are different
 * colours. Swapping them would change the P0-11 guards. The literals below
 * stay until that token file exists.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @return list<string>
 */
function hw_cp_pack_keys(): array {
    return ['ember_dark', 'ember_light', 'cinder', 'midnight', 'parchment'];
}

/**
 * Room pack colours used when a guard fails or the cover has no chroma.
 *
 * Hex stays here until the page-palette token file exists. See the file docblock.
 *
 * @return array{bg:string,text:string,tint:string,accent:string,on_accent:string,light:bool}
 */
function hw_cp_pack_fallback(string $pack): array {
    $packs = [
        'ember_dark' => [
            'bg' => '#1f140f',
            'text' => '#fff4e8',
            'tint' => '#c9724f',
            'accent' => '#e7b08a',
            'on_accent' => '#1a0f08',
            'light' => false,
        ],
        'ember_light' => [
            'bg' => '#f6f0e2',
            'text' => '#1a2a2b',
            'tint' => '#ffcf7a',
            'accent' => '#8f4027',
            'on_accent' => '#fff6e8',
            'light' => true,
        ],
        'cinder' => [
            'bg' => '#17110e',
            'text' => '#f1e3d6',
            'tint' => '#e8895a',
            'accent' => '#ef9468',
            'on_accent' => '#1a120a',
            'light' => false,
        ],
        'midnight' => [
            'bg' => '#0c111f',
            'text' => '#e8eefb',
            'tint' => '#cfdcf5',
            'accent' => '#b9cff4',
            'on_accent' => '#0c111f',
            'light' => false,
        ],
        'parchment' => [
            'bg' => '#1c160d',
            'text' => '#f7eed8',
            'tint' => '#ecd59a',
            'accent' => '#ecd08a',
            'on_accent' => '#1a120a',
            'light' => false,
        ],
    ];
    return $packs[$pack] ?? $packs['ember_dark'];
}

/**
 * @return array{bands:list<array{min:float,max:float,max_chroma:float}>}
 */
function hw_cp_hue_policy(): array {
    $policy = [
        'bands' => [
            ['min' => 280.0, 'max' => 330.0, 'max_chroma' => 0.04],
        ],
    ];
    if (!function_exists('apply_filters')) {
        return $policy;
    }
    $filtered = apply_filters('hw_cover_palette_hue_policy', $policy);
    if (!is_array($filtered) || !isset($filtered['bands']) || !is_array($filtered['bands'])) {
        return $policy;
    }
    return $filtered;
}

function hw_cp_wrap_hue(float $h): float {
    $h = fmod($h, 360.0);
    return $h < 0.0 ? $h + 360.0 : $h;
}

function hw_cp_hue_delta(float $a, float $b): float {
    $d = fmod(abs($a - $b), 360.0);
    return min($d, 360.0 - $d);
}

function hw_cp_hue_in_band(float $h, float $min, float $max): bool {
    $h = hw_cp_wrap_hue($h);
    $min = hw_cp_wrap_hue($min);
    $max = hw_cp_wrap_hue($max);
    if ($min <= $max) {
        return $h >= $min && $h <= $max;
    }
    return $h >= $min || $h <= $max;
}

/**
 * @param array{bands?:mixed}|null $policy
 * @return array{0:float,1:float,2:float}
 */
function hw_cp_apply_hue_policy(float $l, float $c, float $h, ?array $policy = null): array {
    $h = hw_cp_wrap_hue($h);
    $policy = $policy ?? hw_cp_hue_policy();
    $bands = $policy['bands'] ?? [];
    if (!is_array($bands)) {
        return [$l, max(0.0, $c), $h];
    }
    foreach ($bands as $band) {
        if (!is_array($band)) {
            continue;
        }
        $min = (float) ($band['min'] ?? 0);
        $max = (float) ($band['max'] ?? 0);
        $cap = (float) ($band['max_chroma'] ?? $c);
        if (hw_cp_hue_in_band($h, $min, $max)) {
            $c = min($c, $cap);
        }
    }
    return [$l, max(0.0, $c), $h];
}

/**
 * D5 moon glow: `#cdb8ff` (h ≈ 298, C ≈ 0.10) capped to grey-mauve.
 */
function hw_cp_moon_glow(): string {
    return hw_cp_policy_color('#cdb8ff');
}

function hw_cp_policy_color(string $hex): string {
    $ok = hw_cp_srgb_to_oklch($hex);
    if ($ok === null) {
        return $hex;
    }
    [$l, $c, $h] = hw_cp_apply_hue_policy($ok[0], $ok[1], $ok[2]);
    return hw_cp_oklch_to_srgb($l, $c, $h);
}

function hw_cp_cbrt(float $x): float {
    return $x < 0.0 ? -pow(-$x, 1.0 / 3.0) : pow($x, 1.0 / 3.0);
}

function hw_cp_lin(float $v): float {
    return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
}

function hw_cp_gam(float $v): float {
    $v = max(0.0, min(1.0, $v));
    return $v <= 0.0031308 ? 12.92 * $v : 1.055 * ($v ** (1.0 / 2.4)) - 0.055;
}

/**
 * Half-even round, matching Python `round` used by hw_tokens.py.
 */
function hw_cp_py_round(float $v): int {
    $floor = (int) floor($v);
    $frac = $v - $floor;
    if ($frac > 0.5) {
        return $floor + 1;
    }
    if ($frac < 0.5) {
        return $floor;
    }
    return ($floor % 2 === 0) ? $floor : $floor + 1;
}

/**
 * @return array{0:float,1:float,2:float}|null L, C, h
 */
function hw_cp_srgb_to_oklch(string $hex): ?array {
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
        return null;
    }
    $r = hw_cp_lin(hexdec(substr($hex, 0, 2)) / 255);
    $g = hw_cp_lin(hexdec(substr($hex, 2, 2)) / 255);
    $b = hw_cp_lin(hexdec(substr($hex, 4, 2)) / 255);
    $l = 0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b;
    $m = 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b;
    $s = 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b;
    $l = hw_cp_cbrt($l);
    $m = hw_cp_cbrt($m);
    $s = hw_cp_cbrt($s);
    $L = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
    $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
    $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;
    $c = hypot($a, $bb);
    $h = hw_cp_wrap_hue(rad2deg(atan2($bb, $a)));
    return [$L, $c, $h];
}

/**
 * @return array{0:float,1:float,2:float} linear RGB, unclipped
 */
function hw_cp_oklch_linear(float $l, float $c, float $h): array {
    $a = $c * cos(deg2rad($h));
    $b = $c * sin(deg2rad($h));
    $ll = ($l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
    $m = ($l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
    $s = ($l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
    return [
        4.0767416621 * $ll - 3.3077115913 * $m + 0.2309699292 * $s,
        -1.2684380046 * $ll + 2.6097574011 * $m - 0.3413193965 * $s,
        -0.0041960863 * $ll - 0.7034186147 * $m + 1.7076147010 * $s,
    ];
}

function hw_cp_in_gamut(float $l, float $c, float $h): bool {
    foreach (hw_cp_oklch_linear($l, $c, $h) as $ch) {
        if ($ch < -0.0001 || $ch > 1.0001) {
            return false;
        }
    }
    return true;
}

function hw_cp_oklch_to_srgb(float $l, float $c, float $h): string {
    $hex = '#';
    foreach (hw_cp_oklch_linear($l, $c, $h) as $ch) {
        $hex .= sprintf('%02x', hw_cp_py_round(hw_cp_gam($ch) * 255.0));
    }
    return $hex;
}

function hw_cp_relative_luminance(string $hex): float {
    $ok = ltrim($hex, '#');
    if (strlen($ok) === 3) {
        $ok = $ok[0] . $ok[0] . $ok[1] . $ok[1] . $ok[2] . $ok[2];
    }
    $r = hw_cp_lin(hexdec(substr($ok, 0, 2)) / 255);
    $g = hw_cp_lin(hexdec(substr($ok, 2, 2)) / 255);
    $b = hw_cp_lin(hexdec(substr($ok, 4, 2)) / 255);
    return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
}

function hw_cp_contrast(string $a, string $b): float {
    $la = hw_cp_relative_luminance($a);
    $lb = hw_cp_relative_luminance($b);
    $hi = max($la, $lb);
    $lo = min($la, $lb);
    return ($hi + 0.05) / ($lo + 0.05);
}

function hw_cp_mix(string $a, string $b, float $t): string {
    $parse = static function (string $hex): array {
        $hex = ltrim($hex, '#');
        return [
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        ];
    };
    $av = $parse($a);
    $bv = $parse($b);
    $hex = '#';
    for ($i = 0; $i < 3; $i++) {
        $hex .= sprintf('%02x', hw_cp_py_round(($av[$i] + ($bv[$i] - $av[$i]) * $t) * 255.0));
    }
    return $hex;
}

function hw_cp_fit_chroma(float $l, float $c, float $h, float $floor): float {
    $guard = 0;
    while ($c >= $floor && !hw_cp_in_gamut($l, $c, $h) && $guard < 40) {
        $c = round($c - 0.01, 5);
        $guard++;
    }
    return max(0.0, $c);
}

/**
 * Clamp tint lightness into 38–55%. Does not raise chroma; callers
 * treat C < 0.06 (before the D5 cap) as greyscale.
 *
 * @return array{0:float,1:float,2:float}
 */
function hw_cp_clamp_tint(float $l, float $c, float $h): array {
    $l = min(0.55, max(0.38, $l));
    $c = hw_cp_fit_chroma($l, $c, $h, 0.0);
    return [$l, $c, hw_cp_wrap_hue($h)];
}

function hw_cp_guard_hue(float $h, float $c): float {
    if (hw_cp_hue_delta($h, 25.0) <= 12.0 && $c > 0.12) {
        return hw_cp_wrap_hue($h + 20.0);
    }
    return hw_cp_wrap_hue($h);
}

/**
 * Walk lightness until accent, glow-mixed background, and on-accent pass.
 * null means the pack accent.
 *
 * @return array{accent:string,on_accent:string,l:float,c:float,h:float}|null
 */
function hw_cp_accent_walk(float $h, float $c, string $background, string $tint, bool $light): ?array {
    $c = min(0.16, max(0.09, $c));
    $start = $light ? 0.45 : 0.78;
    $dir = $light ? -1.0 : 1.0;
    $near_black = hw_cp_oklch_to_srgb(0.16, 0.0, 0.0);
    $near_white = hw_cp_oklch_to_srgb(0.97, 0.0, 0.0);
    for ($step = 0; $step <= 20; $step++) {
        $l = $start + $dir * 0.01 * $step;
        $cc = hw_cp_fit_chroma($l, $c, $h, 0.06);
        $hh = hw_cp_guard_hue($h, $cc);
        if ($hh !== hw_cp_wrap_hue($h)) {
            $cc = hw_cp_fit_chroma($l, $cc, $hh, 0.06);
        }
        if ($cc < 0.06) {
            continue;
        }
        [$l, $cc, $hh] = hw_cp_apply_hue_policy($l, $cc, $hh);
        if ($cc < 0.06) {
            return null;
        }
        $accent = hw_cp_oklch_to_srgb($l, $cc, $hh);
        $on_black = hw_cp_contrast($near_black, $accent);
        $on_white = hw_cp_contrast($near_white, $accent);
        $on = null;
        if ($on_black >= 4.5 && $on_white >= 4.5) {
            $on = $on_black >= $on_white ? $near_black : $near_white;
        } elseif ($on_black >= 4.5) {
            $on = $near_black;
        } elseif ($on_white >= 4.5) {
            $on = $near_white;
        }
        if ($on === null) {
            continue;
        }
        $glow = hw_cp_mix($background, $tint, 0.14);
        if (hw_cp_contrast($accent, $background) >= 4.5 && hw_cp_contrast($accent, $glow) >= 4.5) {
            return [
                'accent' => $accent,
                'on_accent' => $on,
                'l' => $l,
                'c' => $cc,
                'h' => $hh,
            ];
        }
    }
    return null;
}

/**
 * Seeded k-means in OKLab. $px is a list of [L, a, b].
 * Clusters are sorted by population, then by centroid, so the result is stable.
 *
 * @param list<array{0:float,1:float,2:float}> $px
 * @return list<array{0:float,1:float,2:float,3:int}>
 */
function hw_cp_kmeans(array $px, int $k = 4): array {
    $n = count($px);
    if ($n === 0 || $k < 1) {
        return [];
    }
    if ($k > $n) {
        $k = $n;
    }
    $order = $px;
    usort($order, static function (array $a, array $b): int {
        foreach ([0, 1, 2] as $i) {
            if ($a[$i] < $b[$i]) {
                return -1;
            }
            if ($a[$i] > $b[$i]) {
                return 1;
            }
        }
        return 0;
    });
    $centroids = [];
    for ($i = 0; $i < $k; $i++) {
        $idx = min($n - 1, (int) floor(($i + 0.5) * $n / $k));
        $centroids[] = [$order[$idx][0], $order[$idx][1], $order[$idx][2]];
    }
    $assign = array_fill(0, $n, 0);
    for ($iter = 0; $iter < 16; $iter++) {
        $moved = false;
        for ($p = 0; $p < $n; $p++) {
            $best = 0;
            $best_d = INF;
            foreach ($centroids as $ci => $cen) {
                $d = ($px[$p][0] - $cen[0]) ** 2 + ($px[$p][1] - $cen[1]) ** 2 + ($px[$p][2] - $cen[2]) ** 2;
                if ($d < $best_d) {
                    $best_d = $d;
                    $best = $ci;
                }
            }
            if ($assign[$p] !== $best) {
                $assign[$p] = $best;
                $moved = true;
            }
        }
        $bucket = [];
        for ($p = 0; $p < $n; $p++) {
            $ci = $assign[$p];
            if (!isset($bucket[$ci])) {
                $bucket[$ci] = [0.0, 0.0, 0.0, 0];
            }
            $bucket[$ci][0] += $px[$p][0];
            $bucket[$ci][1] += $px[$p][1];
            $bucket[$ci][2] += $px[$p][2];
            $bucket[$ci][3]++;
        }
        foreach ($bucket as $ci => $row) {
            $centroids[$ci] = [$row[0] / $row[3], $row[1] / $row[3], $row[2] / $row[3]];
        }
        if (!$moved && $iter > 0) {
            break;
        }
    }
    $groups = [];
    foreach ($centroids as $ci => $cen) {
        $count = 0;
        foreach ($assign as $a) {
            if ($a === $ci) {
                $count++;
            }
        }
        if ($count === 0) {
            continue;
        }
        $c = hypot($cen[1], $cen[2]);
        $h = hw_cp_wrap_hue(rad2deg(atan2($cen[2], $cen[1])));
        $groups[] = [$cen[0], $c, $h, $count];
    }
    usort($groups, static function (array $a, array $b): int {
        if ($a[3] !== $b[3]) {
            return $b[3] <=> $a[3];
        }
        foreach ([0, 1, 2] as $i) {
            if ($a[$i] < $b[$i]) {
                return -1;
            }
            if ($a[$i] > $b[$i]) {
                return 1;
            }
        }
        return 0;
    });
    return $groups;
}

/**
 * @return array{0:int,1:int,2:list<array{0:int,1:int,2:int,3:int}>}|null
 */
function hw_cp_load_rgba(string $path): ?array {
    if (extension_loaded('imagick')) {
        $via = hw_cp_load_rgba_imagick($path);
        if ($via !== null) {
            return $via;
        }
    }
    return hw_cp_load_rgba_gd($path);
}

/**
 * @return array{0:int,1:int,2:list<array{0:int,1:int,2:int,3:int}>}|null
 */
function hw_cp_load_rgba_imagick(string $path): ?array {
    if (!class_exists('Imagick')) {
        return null;
    }
    try {
        $im = new Imagick($path);
        $w = $im->getImageWidth();
        $h = $im->getImageHeight();
        if ($w < 1 || $h < 1) {
            return null;
        }
        $px = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $color = $im->getImagePixelColor($x, $y)->getColor();
                $alpha = isset($color['a']) ? (int) round((float) $color['a'] * 255) : 255;
                $px[] = [(int) $color['r'], (int) $color['g'], (int) $color['b'], $alpha];
            }
        }
        $im->clear();
        return [$w, $h, $px];
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * @return array{0:int,1:int,2:list<array{0:int,1:int,2:int,3:int}>}|null
 */
function hw_cp_load_rgba_gd(string $path): ?array {
    if (!function_exists('imagecreatefrompng')) {
        return null;
    }
    $info = @getimagesize($path);
    if (!is_array($info)) {
        return null;
    }
    $type = (int) $info[2];
    $im = false;
    if ($type === IMAGETYPE_PNG) {
        $im = @imagecreatefrompng($path);
    } elseif ($type === IMAGETYPE_JPEG) {
        $im = @imagecreatefromjpeg($path);
    } elseif ($type === IMAGETYPE_GIF) {
        $im = @imagecreatefromgif($path);
    } elseif ($type === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
        $im = @imagecreatefromwebp($path);
    }
    if ($im === false) {
        return null;
    }
    if (!imageistruecolor($im)) {
        imagepalettetotruecolor($im);
    }
    $w = imagesx($im);
    $h = imagesy($im);
    $px = [];
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($im, $x, $y);
            $a = ($c >> 24) & 0x7F;
            $px[] = [
                ($c >> 16) & 0xFF,
                ($c >> 8) & 0xFF,
                $c & 0xFF,
                (int) round(255 * (1 - $a / 127)),
            ];
        }
    }
    imagedestroy($im);
    return [$w, $h, $px];
}

/**
 * Box-downscale to a 64px long side. Skips pixels with alpha < 128.
 *
 * @param list<array{0:int,1:int,2:int,3:int}> $src
 * @return list<array{0:float,1:float,2:float}>
 */
function hw_cp_sample_oklab(array $src, int $sw, int $sh): array {
    $long = max($sw, $sh, 1);
    $scale = min(1.0, 64.0 / $long);
    $tw = max(1, (int) round($sw * $scale));
    $th = max(1, (int) round($sh * $scale));
    $out = [];
    for ($y = 0; $y < $th; $y++) {
        $y0 = intdiv($y * $sh, $th);
        $y1 = max($y0 + 1, intdiv(($y + 1) * $sh, $th));
        for ($x = 0; $x < $tw; $x++) {
            $x0 = intdiv($x * $sw, $tw);
            $x1 = max($x0 + 1, intdiv(($x + 1) * $sw, $tw));
            $rs = 0;
            $gs = 0;
            $bs = 0;
            $n = 0;
            for ($yy = $y0; $yy < $y1; $yy++) {
                for ($xx = $x0; $xx < $x1; $xx++) {
                    $p = $src[$yy * $sw + $xx];
                    if ($p[3] < 128) {
                        continue;
                    }
                    $rs += $p[0];
                    $gs += $p[1];
                    $bs += $p[2];
                    $n++;
                }
            }
            if ($n === 0) {
                continue;
            }
            $ok = hw_cp_srgb_to_oklch(sprintf('#%02x%02x%02x', (int) round($rs / $n), (int) round($gs / $n), (int) round($bs / $n)));
            if ($ok === null || $ok[0] < 0.08 || $ok[0] > 0.95 || $ok[1] < 0.02) {
                continue;
            }
            $out[] = [$ok[0], $ok[1] * cos(deg2rad($ok[2])), $ok[1] * sin(deg2rad($ok[2]))];
        }
    }
    return $out;
}

/**
 * @return array{v:int,hue:?int,chroma:?float,tint:?string,bg_dark:?string,bg_light:?string,accent_hue:?int,accents:array<string,?string>,on_accents:array<string,?string>}
 */
function hw_cp_empty_palette(): array {
    $nulls = [];
    foreach (hw_cp_pack_keys() as $key) {
        $nulls[$key] = null;
    }
    return [
        'v' => 2,
        'hue' => null,
        'chroma' => null,
        'tint' => null,
        'bg_dark' => null,
        'bg_light' => null,
        'accent_hue' => null,
        'accents' => $nulls,
        'on_accents' => $nulls,
    ];
}

/**
 * Background lightness inside the spec band. null means the pack background.
 */
function hw_cp_fit_bg(float $l_min, float $l_max, bool $from_high, float $chroma, float $hue, string $text, string $tint): ?string {
    $steps = (int) round(($l_max - $l_min) / 0.005);
    for ($i = 0; $i <= $steps; $i++) {
        $l = $from_high ? $l_max - $i * 0.005 : $l_min + $i * 0.005;
        $c = hw_cp_fit_chroma($l, $chroma, $hue, 0.0);
        [$l, $c, $hue_out] = hw_cp_apply_hue_policy($l, $c, $hue);
        $bg = hw_cp_oklch_to_srgb($l, $c, $hue_out);
        if (hw_cp_contrast($text, $bg) < 7.0) {
            continue;
        }
        if (hw_cp_contrast($text, hw_cp_mix($bg, $tint, 0.14)) < 4.5) {
            continue;
        }
        return $bg;
    }
    return null;
}

/**
 * @param int|string $attachment_id_or_path Attachment id, or a readable image path.
 * @return array{v:int,hue:?int,chroma:?float,tint:?string,bg_dark:?string,bg_light:?string,accent_hue:?int,accents:array<string,?string>,on_accents:array<string,?string>}
 */
function hw_cover_palette_compute(int|string $attachment_id_or_path): array {
    $empty = hw_cp_empty_palette();
    $path = hw_cp_resolve_path($attachment_id_or_path);
    if ($path === null) {
        return $empty;
    }
    $loaded = hw_cp_load_rgba($path);
    if ($loaded === null) {
        return $empty;
    }
    [$sw, $sh, $rgba] = $loaded;
    $lab = hw_cp_sample_oklab($rgba, $sw, $sh);
    if ($lab === []) {
        return $empty;
    }
    $clusters = hw_cp_kmeans($lab, 4);
    if ($clusters === []) {
        return $empty;
    }
    $tint_i = 0;
    $tint_score = -1.0;
    foreach ($clusters as $i => $cluster) {
        $score = $cluster[1] * $cluster[3];
        if ($score > $tint_score) {
            $tint_score = $score;
            $tint_i = $i;
        }
    }
    $tint_cluster = $clusters[$tint_i];
    if ($tint_cluster[1] < 0.06) {
        return $empty;
    }
    [$tl, $tc, $th] = hw_cp_clamp_tint($tint_cluster[0], $tint_cluster[1], $tint_cluster[2]);
    if ($tc < 0.06) {
        return $empty;
    }
    [$tl, $tc, $th] = hw_cp_apply_hue_policy($tl, $tc, $th);
    $tint_hex = hw_cp_oklch_to_srgb($tl, $tc, $th);
    $dark_pack = hw_cp_pack_fallback('ember_dark');
    $light_pack = hw_cp_pack_fallback('ember_light');
    $bg_dark = hw_cp_fit_bg(0.10, 0.13, false, min($tc, 0.03), $th, $dark_pack['text'], $tint_hex);
    $bg_light = hw_cp_fit_bg(0.96, 0.97, true, min($tc, 0.015), $th, $light_pack['text'], $tint_hex);

    $accent_h = $th;
    $accent_c = $tc;
    $accent_score = -1.0;
    $found = false;
    foreach ($clusters as $i => $cluster) {
        if ($i === $tint_i || $cluster[1] < 0.02) {
            continue;
        }
        $hex = hw_cp_oklch_to_srgb($cluster[0], $cluster[1], $cluster[2]);
        $score = $cluster[1] * $cluster[3] * hw_cp_contrast($hex, $tint_hex);
        if ($score > $accent_score) {
            $accent_score = $score;
            $accent_h = $cluster[2];
            $accent_c = $cluster[1];
            $found = true;
        }
    }
    if (!$found) {
        $accent_h = $tint_cluster[2];
        $accent_c = $tint_cluster[1];
    }
    $nominal = hw_cp_guard_hue($accent_h, min(0.16, max(0.09, $accent_c)));
    $accents = [];
    $on_accents = [];
    foreach (hw_cp_pack_keys() as $key) {
        $pack = hw_cp_pack_fallback($key);
        if ($key === 'ember_dark') {
            $bg = $bg_dark ?? $pack['bg'];
        } elseif ($key === 'ember_light') {
            $bg = $bg_light ?? $pack['bg'];
        } else {
            $bg = $pack['bg'];
        }
        $walk = hw_cp_accent_walk($accent_h, $accent_c, $bg, $tint_hex, $pack['light']);
        $accents[$key] = $walk['accent'] ?? null;
        $on_accents[$key] = $walk['on_accent'] ?? null;
    }
    return [
        'v' => 2,
        'hue' => (int) round($th),
        'chroma' => round($tc, 4),
        'tint' => $tint_hex,
        'bg_dark' => $bg_dark,
        'bg_light' => $bg_light,
        'accent_hue' => (int) round($nominal),
        'accents' => $accents,
        'on_accents' => $on_accents,
    ];
}

/**
 * @param int|string $attachment_id_or_path
 */
function hw_cp_resolve_path(int|string $attachment_id_or_path): ?string {
    if (is_int($attachment_id_or_path)) {
        $id = $attachment_id_or_path;
    } elseif (ctype_digit($attachment_id_or_path)) {
        $id = (int) $attachment_id_or_path;
    } else {
        return is_file($attachment_id_or_path) ? $attachment_id_or_path : null;
    }
    if ($id <= 0 || !function_exists('get_attached_file')) {
        return null;
    }
    $file = get_attached_file($id);
    if ($file === false || $file === '' || !is_file($file)) {
        return null;
    }
    return $file;
}

/**
 * Approved story meta key. JSON string, schema version 2.
 */
function hw_cover_palette_meta_key(): string {
    return 'hw_cover_palette';
}

/**
 * @param array{v:int,hue:?int,chroma:?float,tint:?string,bg_dark:?string,bg_light:?string,accent_hue:?int,accents:array<string,?string>,on_accents:array<string,?string>} $palette
 */
function hw_cp_encode_palette(array $palette): string {
    if (function_exists('wp_json_encode')) {
        $json = wp_json_encode($palette);
    } else {
        $json = json_encode($palette);
    }
    return is_string($json) ? $json : '{}';
}

/**
 * Cover changes are the featured image (`_thumbnail_id` on post type `story`).
 * See HearthWriteHomepage.php hw_home_get_story_card_data(), which reads that
 * image with get_the_post_thumbnail_url().
 */
function hw_cp_cover_meta_targets_story(int $object_id, string $meta_key): bool {
    if ($meta_key !== '_thumbnail_id' || $object_id <= 0) {
        return false;
    }
    if (!function_exists('get_post_type')) {
        return false;
    }
    return get_post_type($object_id) === 'story';
}

/**
 * Schedule one compute five seconds out. A pending event for this story is left alone.
 *
 * Not gated on hw_room_ui_enabled(): cover edits happen in wp-admin, where that
 * helper is always false, and this write has no rendered output.
 */
function hw_cp_schedule_palette(int $story_id): bool {
    if ($story_id <= 0 || !function_exists('wp_schedule_single_event')) {
        return false;
    }
    $hook = 'hw_cover_palette_compute_event';
    $args = [$story_id];
    if (function_exists('wp_next_scheduled') && wp_next_scheduled($hook, $args)) {
        return false;
    }
    wp_schedule_single_event(time() + 5, $hook, $args);
    return true;
}

/**
 * added_post_meta, updated_post_meta, and deleted_post_meta.
 *
 * @param mixed $meta_id
 * @param mixed $object_id
 * @param mixed $meta_key
 * @param mixed $meta_value
 */
function hw_cp_on_cover_meta_changed($meta_id, $object_id, $meta_key, $meta_value = null): void {
    unset($meta_id, $meta_value);
    $object_id = (int) $object_id;
    $meta_key = is_string($meta_key) ? $meta_key : '';
    if (!hw_cp_cover_meta_targets_story($object_id, $meta_key)) {
        return;
    }
    hw_cp_schedule_palette($object_id);
}

/**
 * @param array{v:int,hue:?int,chroma:?float,tint:?string,bg_dark:?string,bg_light:?string,accent_hue:?int,accents:array<string,?string>,on_accents:array<string,?string>} $palette
 */
function hw_cover_palette_write(int $story_id, array $palette): bool {
    if ($story_id <= 0 || !function_exists('update_post_meta')) {
        return false;
    }
    $key = hw_cover_palette_meta_key();
    $json = hw_cp_encode_palette($palette);
    if (function_exists('get_post_meta')) {
        $current = get_post_meta($story_id, $key, true);
        if (is_string($current) && $current === $json) {
            return true;
        }
    }
    update_post_meta($story_id, $key, $json);
    return true;
}

/**
 * Cron handler for hw_cover_palette_compute_event.
 *
 * @param mixed $story_id
 */
function hw_cover_palette_run_scheduled($story_id): void {
    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return;
    }
    if (function_exists('get_post_type') && get_post_type($story_id) !== 'story') {
        return;
    }
    $thumb = 0;
    if (function_exists('get_post_thumbnail_id')) {
        $thumb = (int) get_post_thumbnail_id($story_id);
    }
    if ($thumb > 0) {
        $palette = hw_cover_palette_compute($thumb);
    } else {
        $palette = hw_cp_empty_palette();
    }
    hw_cover_palette_write($story_id, $palette);
}

/**
 * True for the live site. WP's default environment type is "production" even
 * on XAMPP, so the host is the check. Dry-run is still the default everywhere.
 */
function hw_cp_backfill_is_production(?string $home_url = null): bool {
    if ($home_url === null) {
        if (!function_exists('home_url')) {
            return false;
        }
        $home_url = (string) home_url('/');
    }
    $host = strtolower((string) parse_url($home_url, PHP_URL_HOST));
    if ($host === '') {
        return false;
    }
    return $host === 'hearthwrite.com' || str_ends_with($host, '.hearthwrite.com');
}

/**
 * Story ids only. Weekly Prompt and every other post type stay out of this query.
 *
 * @return list<int>
 */
function hw_cp_query_story_ids(int $batch, int $page): array {
    $batch = max(1, $batch);
    $page = max(1, $page);
    if (!class_exists('WP_Query')) {
        return [];
    }
    $query = new WP_Query([
        'post_type' => 'story',
        'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
        'posts_per_page' => $batch,
        'paged' => $page,
        'fields' => 'ids',
        'orderby' => 'ID',
        'order' => 'ASC',
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
    ]);
    $posts = $query->posts ?? [];
    if (!is_array($posts)) {
        return [];
    }
    $ids = [];
    foreach ($posts as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    return $ids;
}

/**
 * @param list<int|string> $story_ids
 * @return array{dry_run:bool,listed:list<int>,written:int}
 */
function hw_cover_palette_backfill_ids(array $story_ids, bool $execute): array {
    $listed = [];
    $written = 0;
    foreach ($story_ids as $story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            continue;
        }
        $listed[] = $story_id;
        if (!$execute) {
            continue;
        }
        hw_cover_palette_run_scheduled($story_id);
        $written++;
    }
    return [
        'dry_run' => !$execute,
        'listed' => $listed,
        'written' => $written,
    ];
}

/**
 * WP-CLI: `wp hearthwrite room palette-backfill [--batch=50] [--dry-run] [--execute]`.
 *
 * Dry-run is the default. `--execute` writes. Both flags together stay a dry run.
 * `--execute` on hearthwrite.com is refused. This process must not be aimed at production.
 *
 * @param array<string,mixed> $assoc
 */
function hw_cp_cli_palette_backfill(array $assoc): void {
    if (!class_exists('WP_CLI')) {
        return;
    }
    $batch = isset($assoc['batch']) ? (int) $assoc['batch'] : 50;
    if ($batch < 1) {
        $batch = 50;
    }
    if ($batch > 200) {
        $batch = 200;
    }
    $execute = !empty($assoc['execute']) && empty($assoc['dry-run']);
    if ($execute && hw_cp_backfill_is_production()) {
        WP_CLI::error('Refusing to write hw_cover_palette on production (hearthwrite.com). Run without --execute.');
    }

    $page = 1;
    $listed = [];
    do {
        $chunk = hw_cp_query_story_ids($batch, $page);
        if ($chunk === []) {
            break;
        }
        foreach ($chunk as $story_id) {
            $listed[] = $story_id;
            $cover = 0;
            if (function_exists('get_post_thumbnail_id')) {
                $cover = (int) get_post_thumbnail_id($story_id);
            }
            WP_CLI::log('story ' . $story_id . ' cover ' . ($cover > 0 ? (string) $cover : 'none'));
        }
        if ($execute) {
            hw_cover_palette_backfill_ids($chunk, true);
        }
        $page++;
    } while (count($chunk) === $batch);

    $count = count($listed);
    if ($execute) {
        WP_CLI::success('Wrote hw_cover_palette for ' . $count . ' stories.');
        return;
    }
    WP_CLI::success('Dry run: ' . $count . ' stories. No meta written. Pass --execute to write. Refused on hearthwrite.com.');
}

/**
 * Register cover hooks. No-op when WordPress hooks are absent (unit tests).
 */
/**
 * Project Gutenberg auto-generated geometric covers.
 *
 * Gutenberg ships many books with an illustrated cover named pg{N}-cover.jpg
 * and a smaller set with an auto-generated white title band over a cyan /
 * magenta / blue / green triangle field plus a "Project Gutenberg" label.
 * Filename alone is too broad; we gate on the name, then confirm the colour
 * signature. The boolean is cached on the attachment as `_hw_pg_auto_cover`
 * (`1` / `0`) so Room card builders never re-sample on every request.
 *
 * Room surfaces (Explore, Collections, Home, Rankings, ...) omit these uploads
 * and fall through to the muted typographic cloth cover. Deleting the meta
 * re-enables the uploaded image. No thumbnail is cleared.
 *
 * @param string $basename Attachment file basename.
 */
function hw_attachment_pg_auto_cover_filename_gate(string $basename): bool {
    return (bool) preg_match('/^pg\d+-cover\.(jpe?g|png|webp)$/i', $basename);
}

/**
 * Colour-classify a local image file as a Gutenberg auto geometric cover.
 *
 * @return bool|null True / false when classifiable; null when the file cannot be read.
 */
function hw_attachment_classify_pg_auto_cover_file(string $file): ?bool {
    if ($file === '' || !is_file($file) || !is_readable($file)) {
        return null;
    }
    if (!function_exists('imagecreatefromstring')) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return null;
    }
    $img = @imagecreatefromstring($raw);
    if (!$img) {
        return null;
    }
    $w = imagesx($img);
    $h = imagesy($img);
    if ($w < 8 || $h < 8) {
        imagedestroy($img);
        return false;
    }
    $n = 0;
    $geom = 0;
    $top_n = 0;
    $top_white = 0;
    $bottom_n = 0;
    $bottom_geom = 0;
    $step_x = max(1, (int) ($w / 40));
    $step_y = max(1, (int) ($h / 60));
    for ($y = 0; $y < $h; $y += $step_y) {
        for ($x = 0; $x < $w; $x += $step_x) {
            $rgb = imagecolorat($img, $x, $y);
            $r = ($rgb >> 16) & 255;
            $g = ($rgb >> 8) & 255;
            $b = $rgb & 255;
            $n++;
            $mx = max($r, $g, $b);
            $mn = min($r, $g, $b);
            $sat = $mx > 0 ? ($mx - $mn) / $mx : 0.0;
            $is_white = ($r > 220 && $g > 220 && $b > 220);
            // Gutenberg auto palette: cyan, vivid blue, magenta, or saturated green field.
            $is_cyan = ($b > 140 && $g > 90 && $r < 130 && ($b + $g) > 2.0 * $r && $sat > 0.30);
            $is_blue = ($b > 150 && $b > $r + 40 && $b > $g + 30 && $sat > 0.35 && $r < 120);
            $is_magenta = ($r > 140 && $b > 90 && $g < 130 && ($r + $b) > 2.0 * $g && $sat > 0.30);
            $is_green = ($g > 140 && $g > $r + 30 && $g > $b + 20 && $sat > 0.35 && $r < 140);
            $is_geom = ($is_cyan || $is_blue || $is_magenta || $is_green);
            if ($is_geom) {
                $geom++;
            }
            if ($y < $h * 0.30) {
                $top_n++;
                if ($is_white) {
                    $top_white++;
                }
            } else {
                $bottom_n++;
                if ($is_geom) {
                    $bottom_geom++;
                }
            }
        }
    }
    imagedestroy($img);
    $top_white_r = $top_white / max(1, $top_n);
    $bottom_geom_r = $bottom_geom / max(1, $bottom_n);
    $geom_r = $geom / max(1, $n);
    return ($top_white_r >= 0.40 && $bottom_geom_r >= 0.10 && $geom_r >= 0.08);
}

/**
 * Whether an attachment is a Gutenberg auto-generated geometric cover.
 */
function hw_attachment_is_pg_auto_cover(int $attachment_id): bool {
    $attachment_id = absint($attachment_id);
    if ($attachment_id <= 0) {
        return false;
    }
    if (function_exists('get_post_type') && get_post_type($attachment_id) !== 'attachment') {
        return false;
    }
    $cached = function_exists('get_post_meta') ? get_post_meta($attachment_id, '_hw_pg_auto_cover', true) : '';
    if ($cached === '1' || $cached === 1 || $cached === true) {
        return true;
    }
    if ($cached === '0' || $cached === 0) {
        return false;
    }
    $file = function_exists('get_attached_file') ? (string) get_attached_file($attachment_id) : '';
    $url = function_exists('wp_get_attachment_url') ? (string) wp_get_attachment_url($attachment_id) : '';
    $base = basename($file !== '' ? $file : $url);
    if ($base === '' || !hw_attachment_pg_auto_cover_filename_gate($base)) {
        if (function_exists('update_post_meta')) {
            update_post_meta($attachment_id, '_hw_pg_auto_cover', '0');
        }
        return false;
    }
    $verdict = hw_attachment_classify_pg_auto_cover_file($file);
    if ($verdict === null) {
        // Undecidable (missing GD / unreadable): do not cache; treat as not-auto.
        return false;
    }
    if (function_exists('update_post_meta')) {
        update_post_meta($attachment_id, '_hw_pg_auto_cover', $verdict ? '1' : '0');
    }
    return $verdict;
}

/**
 * Whether a story's featured image is a Gutenberg auto geometric cover.
 */
function hw_story_uploaded_cover_is_pg_auto(int $story_id): bool {
    $story_id = absint($story_id);
    if ($story_id <= 0 || !function_exists('get_post_thumbnail_id')) {
        return false;
    }
    $thumb = (int) get_post_thumbnail_id($story_id);
    return $thumb > 0 && hw_attachment_is_pg_auto_cover($thumb);
}

/**
 * Stamp `_hw_pg_auto_cover` on every published story's featured image that
 * matches the pg*-cover filename gate. Local/dev backfill; reversible by
 * deleting the meta.
 *
 * @return array{scanned:int,auto:int,kept:int,ids:list<int>,titles:list<string>}
 */
function hw_pg_auto_cover_backfill(bool $execute = true): array {
    $out = ['scanned' => 0, 'auto' => 0, 'kept' => 0, 'ids' => [], 'titles' => []];
    if (!function_exists('get_posts')) {
        return $out;
    }
    $stories = get_posts([
        'post_type' => 'story',
        'post_status' => 'publish',
        'numberposts' => -1,
        'orderby' => 'title',
        'order' => 'ASC',
        'fields' => 'ids',
    ]);
    foreach ($stories as $story_id) {
        $story_id = (int) $story_id;
        $thumb = (int) get_post_thumbnail_id($story_id);
        if ($thumb <= 0) {
            continue;
        }
        $file = (string) get_attached_file($thumb);
        $url = (string) wp_get_attachment_url($thumb);
        $base = basename($file !== '' ? $file : $url);
        if (!hw_attachment_pg_auto_cover_filename_gate($base)) {
            continue;
        }
        $out['scanned']++;
        // Drop stale cache so classification re-runs.
        if ($execute) {
            delete_post_meta($thumb, '_hw_pg_auto_cover');
        }
        $is_auto = hw_attachment_is_pg_auto_cover($thumb);
        if ($is_auto) {
            $out['auto']++;
            $out['ids'][] = $story_id;
            $out['titles'][] = html_entity_decode(get_the_title($story_id), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } else {
            $out['kept']++;
        }
    }
    return $out;
}



/**
 * Site-wide: never hand a Gutenberg auto-cover URL to any img/srcset/REST consumer.
 *
 * @param array|false  $image
 * @param int          $attachment_id
 * @param string|int[] $size
 * @param bool         $icon
 * @return array|false
 */
function hw_pg_auto_suppress_image_src($image, $attachment_id, $size = 'thumbnail', $icon = false) {
    unset($size);
    if ($icon || !$image || !is_array($image)) {
        return $image;
    }
    $attachment_id = (int) $attachment_id;
    if ($attachment_id <= 0 || !function_exists('hw_attachment_is_pg_auto_cover')) {
        return $image;
    }
    if (hw_attachment_is_pg_auto_cover($attachment_id)) {
        return false;
    }
    return $image;
}

/**
 * @param array|false $sources
 * @param array       $size_array
 * @param string      $image_src
 * @param array       $image_meta
 * @param int         $attachment_id
 * @return array|false
 */
function hw_pg_auto_suppress_srcset($sources, $size_array, $image_src, $image_meta, $attachment_id) {
    unset($size_array, $image_src, $image_meta);
    if (!$sources) {
        return $sources;
    }
    $attachment_id = (int) $attachment_id;
    if ($attachment_id > 0 && function_exists('hw_attachment_is_pg_auto_cover') && hw_attachment_is_pg_auto_cover($attachment_id)) {
        return false;
    }
    return $sources;
}

function hw_cover_palette_register_hooks(): void {
    if (function_exists('add_filter')) {
        add_filter('wp_get_attachment_image_src', 'hw_pg_auto_suppress_image_src', 10, 4);
        add_filter('wp_calculate_image_srcset', 'hw_pg_auto_suppress_srcset', 10, 5);
    }
    if (function_exists('add_action')) {
        add_action('added_post_meta', 'hw_cp_on_cover_meta_changed', 10, 4);
        add_action('updated_post_meta', 'hw_cp_on_cover_meta_changed', 10, 4);
        add_action('deleted_post_meta', 'hw_cp_on_cover_meta_changed', 10, 4);
        add_action('hw_cover_palette_compute_event', 'hw_cover_palette_run_scheduled', 10, 1);
    }
    if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
        WP_CLI::add_command(
            'hearthwrite room palette-backfill',
            static function ($args, $assoc_args): void {
                unset($args);
                hw_cp_cli_palette_backfill(is_array($assoc_args) ? $assoc_args : []);
            }
        );
    }
}

hw_cover_palette_register_hooks();
