<?php
/**
 * Book spines derived from a story's real cover (H3 homepage, approved 2026-11-18).
 *
 * Port of the mockup generator spinegen.py:
 *  1. crop a band off the cover's left edge (x = 0 .. b·W, default b = 0.20),
 *  2. resize it to 72×480 at contrast 0.92 -> spine.jpg, plus a 90° rotated
 *     spine-flat.jpg for stacks and flats,
 *  3. sample a 5-colour median cut of the whole cover (80×120) for dom/sec,
 *     the band's luminance spread ("busy") and the title colour (gilt/ink)
 *     plus the label panel colour, saved as post meta `hw_spine`.
 *
 * Generated when a story is saved or its cover changes, and by the backfill
 * (`wp hw spines backfill` or tools/hw-spines-backfill.php). Never per request.
 * Coverless stories get no spine meta; the front end draws a cloth spine from
 * a deterministic hash of the slug instead (no fake cover image).
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_SPINE_VERSION')) {
    define('HW_SPINE_VERSION', 1);
}

if (!function_exists('hw_spine_band_defaults')) {
    /**
     * Band widths the approved mockup used where the left strip of the cover
     * carries title lettering (slug => fraction of width). A per-story
     * `hw_spine_band` meta value always wins over this table.
     *
     * @return array<string,float>
     */
    function hw_spine_band_defaults() {
        return [
            'treasure-island' => 0.12,
            'the-great-gatsby' => 0.08,
            'jungle-book' => 0.22,
            'the-jungle-book' => 0.22,
            'dracula' => 0.04,
            'wuthering-heights' => 0.035,
            'the-moonstone' => 0.07,
            'the-count-of-monte-cristo' => 0.045,
            'the-picture-of-dorian-gray' => 0.22,
            'anna-karenina' => 0.22,
            'around-the-world-in-eighty-days' => 0.20,
            'alices-adventures-in-wonderland' => 0.08,
            'a-study-in-scarlet' => 0.08,
            'flatland' => 0.22,
            'the-sign-of-the-four' => 0.06,
            'the-strange-case-of-dr-jekyll-and-mr-hyde' => 0.08,
            'the-war-of-the-worlds' => 0.08,
            'the-thirty-nine-steps' => 0.07,
            'three-men-in-a-boat' => 0.22,
            'through-the-looking-glass' => 0.07,
            'the-adventures-of-tom-sawyer' => 0.22,
        ];
    }
}

if (!function_exists('hw_spine_style_defaults')) {
    /**
     * Manual title colour / panel overrides from the mockup (slug => [panel, tc]).
     * A per-story `hw_spine_style` meta ("#rrggbb ink|gilt") wins over this.
     *
     * @return array<string,array{0:string,1:string}>
     */
    function hw_spine_style_defaults() {
        return [
            'treasure-island' => ['#d6a843', 'ink'],
            'the-secret-garden' => ['#2c3a1d', 'gilt'],
            'secret-garden' => ['#2c3a1d', 'gilt'],
        ];
    }
}

if (!function_exists('hw_spine_upload_dir')) {
    /**
     * @return array{dir:string,url:string}
     */
    function hw_spine_upload_dir() {
        $up = wp_upload_dir(null, false);
        return [
            'dir' => trailingslashit((string) $up['basedir']) . 'hw-spines',
            'url' => trailingslashit((string) $up['baseurl']) . 'hw-spines',
        ];
    }
}

if (!function_exists('hw_spine_cover_attachment')) {
    /**
     * The story's real cover attachment, or 0 when it has none (no thumbnail,
     * a stock placeholder, or a Gutenberg auto-geometric cover).
     */
    function hw_spine_cover_attachment($story_id) {
        $story_id = absint($story_id);
        $att = (int) get_post_thumbnail_id($story_id);
        if ($att <= 0) {
            return 0;
        }
        $file = (string) get_attached_file($att);
        $base = strtolower(basename($file));
        if ($base === '' || strpos($base, 'generic-book') !== false || strpos($base, 'placeholder') !== false) {
            return 0;
        }
        if (function_exists('hw_story_uploaded_cover_is_pg_auto') && hw_story_uploaded_cover_is_pg_auto($story_id)) {
            return 0;
        }
        return $att;
    }
}

if (!function_exists('hw_spine_hex')) {
    function hw_spine_hex(array $rgb) {
        return sprintf('#%02x%02x%02x', max(0, min(255, (int) $rgb[0])), max(0, min(255, (int) $rgb[1])), max(0, min(255, (int) $rgb[2])));
    }
}

if (!function_exists('hw_spine_lum')) {
    /** Same luminance as the mockup (sRGB weights on 0..1, not linearised). */
    function hw_spine_lum(array $rgb) {
        return 0.2126 * $rgb[0] / 255 + 0.7152 * $rgb[1] / 255 + 0.0722 * $rgb[2] / 255;
    }
}

if (!function_exists('hw_spine_median_cut')) {
    /**
     * Median-cut quantise to $n colours. Returns [[r,g,b,count], …] sorted by count desc.
     *
     * @param list<array{0:int,1:int,2:int}> $px
     * @return list<array{0:int,1:int,2:int,3:int}>
     */
    function hw_spine_median_cut(array $px, $n = 5) {
        $boxes = [$px];
        while (count($boxes) < $n) {
            $best = -1;
            $best_score = 0;
            $best_ch = 0;
            foreach ($boxes as $i => $box) {
                if (count($box) < 2) {
                    continue;
                }
                $min = [255, 255, 255];
                $max = [0, 0, 0];
                foreach ($box as $p) {
                    for ($c = 0; $c < 3; $c++) {
                        if ($p[$c] < $min[$c]) {
                            $min[$c] = $p[$c];
                        }
                        if ($p[$c] > $max[$c]) {
                            $max[$c] = $p[$c];
                        }
                    }
                }
                $ranges = [$max[0] - $min[0], $max[1] - $min[1], $max[2] - $min[2]];
                $ch = array_search(max($ranges), $ranges, true);
                $score = count($box) * max($ranges);
                if ($score > $best_score) {
                    $best_score = $score;
                    $best = $i;
                    $best_ch = (int) $ch;
                }
            }
            if ($best < 0) {
                break;
            }
            $box = $boxes[$best];
            usort($box, static function ($a, $b) use ($best_ch) {
                return $a[$best_ch] <=> $b[$best_ch];
            });
            $mid = intdiv(count($box), 2);
            array_splice($boxes, $best, 1, [array_slice($box, 0, $mid), array_slice($box, $mid)]);
        }
        $out = [];
        foreach ($boxes as $box) {
            $cnt = count($box);
            if ($cnt === 0) {
                continue;
            }
            $s = [0, 0, 0];
            foreach ($box as $p) {
                $s[0] += $p[0];
                $s[1] += $p[1];
                $s[2] += $p[2];
            }
            $out[] = [(int) round($s[0] / $cnt), (int) round($s[1] / $cnt), (int) round($s[2] / $cnt), $cnt];
        }
        usort($out, static function ($a, $b) {
            return $b[3] <=> $a[3];
        });
        return $out;
    }
}

if (!function_exists('hw_spine_band_for')) {
    function hw_spine_band_for($story_id) {
        $raw = get_post_meta($story_id, 'hw_spine_band', true);
        if ($raw !== '' && is_numeric($raw)) {
            return max(0.02, min(0.40, (float) $raw));
        }
        $slug = (string) get_post_field('post_name', $story_id);
        $defaults = hw_spine_band_defaults();
        return isset($defaults[$slug]) ? (float) $defaults[$slug] : 0.20;
    }
}

if (!function_exists('hw_spine_generate')) {
    /**
     * Build (or rebuild) the spine images + `hw_spine` meta for one story.
     *
     * @return string generated|skipped|nocover|error
     */
    function hw_spine_generate($story_id, $force = false) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return 'error';
        }
        if (!function_exists('imagecreatefromstring')) {
            return 'error';
        }
        $att = hw_spine_cover_attachment($story_id);
        if ($att <= 0) {
            delete_post_meta($story_id, 'hw_spine');
            return 'nocover';
        }
        $src = function_exists('wp_get_original_image_path') ? (string) wp_get_original_image_path($att) : '';
        if ($src === '' || !is_readable($src)) {
            $src = (string) get_attached_file($att);
        }
        if ($src === '' || !is_readable($src)) {
            return 'error';
        }
        $band_frac = hw_spine_band_for($story_id);
        $style = (string) get_post_meta($story_id, 'hw_spine_style', true);
        $sig = md5(implode('|', [HW_SPINE_VERSION, $att, (string) @filemtime($src), $band_frac, $style]));
        $dirs = hw_spine_upload_dir();
        $file = $dirs['dir'] . '/' . $story_id . '.jpg';
        $flat = $dirs['dir'] . '/' . $story_id . '-flat.jpg';
        $prev = get_post_meta($story_id, 'hw_spine', true);
        if (!$force && is_array($prev) && ($prev['sig'] ?? '') === $sig && is_readable($file) && is_readable($flat)) {
            return 'skipped';
        }
        $bytes = @file_get_contents($src);
        $im = $bytes !== false ? @imagecreatefromstring($bytes) : false;
        if (!$im) {
            return 'error';
        }
        if (!imageistruecolor($im)) {
            imagepalettetotruecolor($im);
        }
        $W = imagesx($im);
        $H = imagesy($im);
        $bw = max(1, (int) ($W * $band_frac));

        // Band stats: luminance spread ("busy") and mean colour, sampled.
        $step = max(1, (int) floor(sqrt(($bw * $H) / 40000)));
        $n = 0;
        $sum = [0, 0, 0];
        $ls = 0.0;
        $ls2 = 0.0;
        for ($y = 0; $y < $H; $y += $step) {
            for ($x = 0; $x < $bw; $x += $step) {
                $c = imagecolorat($im, $x, $y);
                $r = ($c >> 16) & 0xff;
                $g = ($c >> 8) & 0xff;
                $b = $c & 0xff;
                $sum[0] += $r;
                $sum[1] += $g;
                $sum[2] += $b;
                $l = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                $ls += $l;
                $ls2 += $l * $l;
                $n++;
            }
        }
        $n = max(1, $n);
        $bmean = [$sum[0] / $n, $sum[1] / $n, $sum[2] / $n];
        $lmean = $ls / $n;
        $busy = sqrt(max(0.0, $ls2 / $n - $lmean * $lmean));

        // Spine face: band -> 72×480, contrast 0.92 around its mean grey.
        $sp = imagecreatetruecolor(72, 480);
        imagecopyresampled($sp, $im, 0, 0, 0, 0, 72, 480, $bw, $H);
        $gsum = 0.0;
        for ($y = 0; $y < 480; $y++) {
            for ($x = 0; $x < 72; $x++) {
                $c = imagecolorat($sp, $x, $y);
                $gsum += 0.299 * (($c >> 16) & 0xff) + 0.587 * (($c >> 8) & 0xff) + 0.114 * ($c & 0xff);
            }
        }
        $mg = (int) floor($gsum / (72 * 480) + 0.5);
        for ($y = 0; $y < 480; $y++) {
            for ($x = 0; $x < 72; $x++) {
                $c = imagecolorat($sp, $x, $y);
                $r = (int) round($mg + 0.92 * ((($c >> 16) & 0xff) - $mg));
                $g = (int) round($mg + 0.92 * ((($c >> 8) & 0xff) - $mg));
                $b = (int) round($mg + 0.92 * (($c & 0xff) - $mg));
                imagesetpixel($sp, $x, $y, (max(0, min(255, $r)) << 16) | (max(0, min(255, $g)) << 8) | max(0, min(255, $b)));
            }
        }

        // Palette: 5-colour median cut of the whole cover at 80×120.
        $sm = imagecreatetruecolor(80, 120);
        imagecopyresampled($sm, $im, 0, 0, 0, 0, 80, 120, $W, $H);
        $px = [];
        for ($y = 0; $y < 120; $y++) {
            for ($x = 0; $x < 80; $x++) {
                $c = imagecolorat($sm, $x, $y);
                $px[] = [($c >> 16) & 0xff, ($c >> 8) & 0xff, $c & 0xff];
            }
        }
        imagedestroy($sm);
        $cols = hw_spine_median_cut($px, 5);
        $dom = $cols[0] ?? [60, 40, 30, 1];
        $sec = null;
        foreach (array_slice($cols, 1) as $col) {
            if (abs($col[0] - $dom[0]) + abs($col[1] - $dom[1]) + abs($col[2] - $dom[2]) > 90) {
                $sec = $col;
                break;
            }
        }
        if (!$sec) {
            $sec = $cols[1] ?? $dom;
        }
        $L = hw_spine_lum($bmean);
        if ($L < 0.45) {
            $tc = 'gilt';
            $panel = hw_spine_lum($dom) < 0.5
                ? hw_spine_hex([$dom[0] * 0.55, $dom[1] * 0.55, $dom[2] * 0.55])
                : hw_spine_hex([$sec[0] * 0.35, $sec[1] * 0.35, $sec[2] * 0.35]);
        } else {
            $tc = 'ink';
            $base = hw_spine_lum($dom) > 0.5 ? $dom : $bmean;
            $panel = hw_spine_hex([min(255, $base[0] * 1.04 + 6), min(255, $base[1] * 1.04 + 6), min(255, $base[2] * 1.04 + 6)]);
        }
        $slug = (string) get_post_field('post_name', $story_id);
        $ovr = hw_spine_style_defaults();
        if (preg_match('/^(#[0-9a-f]{6})\s+(ink|gilt)$/i', trim($style), $m)) {
            $panel = strtolower($m[1]);
            $tc = strtolower($m[2]);
        } elseif (isset($ovr[$slug])) {
            [$panel, $tc] = $ovr[$slug];
        }

        wp_mkdir_p($dirs['dir']);
        $ok = imagejpeg($sp, $file, 88);
        $fl = imagerotate($sp, 90, 0);
        $ok = $ok && $fl && imagejpeg($fl, $flat, 88);
        imagedestroy($sp);
        if ($fl) {
            imagedestroy($fl);
        }
        imagedestroy($im);
        if (!$ok) {
            return 'error';
        }
        update_post_meta($story_id, 'hw_spine', [
            'v' => HW_SPINE_VERSION,
            'sig' => $sig,
            'att' => $att,
            'band' => round($band_frac, 3),
            'busy' => round($busy, 1),
            'L' => round($L, 3),
            'dom' => hw_spine_hex($dom),
            'sec' => hw_spine_hex($sec),
            'mean' => hw_spine_hex($bmean),
            'tc' => $tc,
            'panel' => $panel,
            'ts' => time(),
        ]);
        do_action('hw_spine_generated', $story_id);
        return 'generated';
    }
}

if (!function_exists('hw_spine_public')) {
    /**
     * Front-end shape of a story's spine, or null (coverless / not generated yet).
     *
     * @return array<string,mixed>|null
     */
    function hw_spine_public($story_id) {
        $story_id = absint($story_id);
        $meta = get_post_meta($story_id, 'hw_spine', true);
        if (!is_array($meta) || empty($meta['dom'])) {
            return null;
        }
        $dirs = hw_spine_upload_dir();
        $ver = substr((string) ($meta['sig'] ?? ''), 0, 8);
        return [
            'img' => $dirs['url'] . '/' . $story_id . '.jpg?v=' . $ver,
            'flat' => $dirs['url'] . '/' . $story_id . '-flat.jpg?v=' . $ver,
            'dom' => (string) $meta['dom'],
            'panel' => (string) ($meta['panel'] ?? $meta['dom']),
            'tc' => ($meta['tc'] ?? '') === 'ink' ? 'ink' : 'gilt',
            'busy' => (float) ($meta['busy'] ?? 0),
        ];
    }
}

if (!function_exists('hw_spine_backfill')) {
    /**
     * @return array<string,int> counts per result
     */
    function hw_spine_backfill($force = false, $log = null) {
        $ids = get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'numberposts' => -1,
            'fields' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
        ]);
        $counts = ['generated' => 0, 'skipped' => 0, 'nocover' => 0, 'error' => 0];
        foreach ((array) $ids as $id) {
            $r = hw_spine_generate((int) $id, $force);
            $counts[$r] = ($counts[$r] ?? 0) + 1;
            if (is_callable($log)) {
                call_user_func($log, (int) $id, $r);
            }
        }
        if (function_exists('hw_home_h3_clear_cache')) {
            hw_home_h3_clear_cache();
        }
        return $counts;
    }
}

/* Regenerate on save and on cover change (admin requests, never the page view). */
add_action('save_post_story', static function ($post_id, $post) {
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || !$post || $post->post_status !== 'publish') {
        return;
    }
    hw_spine_generate((int) $post_id);
}, 30, 2);

$hw_spine_thumb_changed = static function ($meta_id, $object_id, $meta_key) {
    if ($meta_key !== '_thumbnail_id' || get_post_type($object_id) !== 'story') {
        return;
    }
    if (get_post_status($object_id) === 'publish') {
        hw_spine_generate((int) $object_id, true);
    }
};
add_action('added_post_meta', $hw_spine_thumb_changed, 10, 3);
add_action('updated_post_meta', $hw_spine_thumb_changed, 10, 3);
add_action('deleted_post_meta', static function ($meta_ids, $object_id, $meta_key) {
    if ($meta_key === '_thumbnail_id' && get_post_type($object_id) === 'story') {
        delete_post_meta((int) $object_id, 'hw_spine');
    }
}, 10, 3);

/* Per-story overrides (admin), shown in the story editor's custom fields panel. */
add_action('init', static function () {
    register_post_meta('story', 'hw_spine_band', [
        'type' => 'number',
        'single' => true,
        'show_in_rest' => true,
        'description' => 'Spine band width as a fraction of the cover width (0.02–0.40). Narrow it when the left edge carries title lettering.',
        'auth_callback' => static function () {
            return current_user_can('edit_posts');
        },
    ]);
    register_post_meta('story', 'hw_spine_style', [
        'type' => 'string',
        'single' => true,
        'show_in_rest' => true,
        'description' => 'Optional spine label override: "#rrggbb ink" or "#rrggbb gilt".',
        'auth_callback' => static function () {
            return current_user_can('edit_posts');
        },
    ]);
});

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    /**
     * `wp hw spines backfill [--force]`: build spine faces for every published story.
     */
    WP_CLI::add_command('hw spines backfill', static function ($args, $assoc) {
        $force = !empty($assoc['force']);
        $counts = hw_spine_backfill($force, static function ($id, $r) {
            WP_CLI::log(sprintf('%d %s', $id, $r));
        });
        WP_CLI::success(wp_json_encode($counts));
    });
}
