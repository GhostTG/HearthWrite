<?php
/**
 * OG card image rendering and data helpers split from HearthWriteSeoTitles.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_seo_find_ttf_font')) {
    /**
     * @param mixed $family
     * @return mixed
     */
    function hw_seo_find_ttf_font($family = 'serif_bold') {
        $candidates = [
            'serif_bold' => [
                '/usr/share/fonts/liberation/LiberationSerif-Bold.ttf',
                '/usr/share/fonts/TTF/DejaVuSerif-Bold.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSerif-Bold.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSerif-Bold.ttf',
            ],
            'serif_italic' => [
                '/usr/share/fonts/liberation/LiberationSerif-Italic.ttf',
                '/usr/share/fonts/TTF/DejaVuSerif-Italic.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSerif-Italic.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSerif-Italic.ttf',
            ],
            'serif_regular' => [
                '/usr/share/fonts/liberation/LiberationSerif-Regular.ttf',
                '/usr/share/fonts/TTF/DejaVuSerif.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSerif-Regular.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSerif.ttf',
            ],
            'sans_bold' => [
                '/usr/share/fonts/liberation/LiberationSans-Bold.ttf',
                '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            ],
        ];
        foreach ($candidates[$family] ?? [] as $path) {
            if (is_readable($path)) {
                return $path;
            }
        }
        return '';
    }
}

if (!function_exists('hw_seo_og_wrap_lines')) {
    /**
     * Wrap UTF-8 text to fit pixel width with imagettfbbox (or char fallback).
     *
     * @return list<string>
     * @param mixed $font
     * @param mixed $max_lines
     * @param mixed $max_width
     * @param mixed $size
     * @param mixed $text
     */
    function hw_seo_og_wrap_lines($text, $font, $size, $max_width, $max_lines = 3) {
        $text = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $text)) ?: '');
        if ($text === '') {
            return [];
        }
        $words = explode(' ', $text);
        $lines = [];
        $current = '';
        foreach ($words as $w) {
            $try = $current === '' ? $w : ($current . ' ' . $w);
            $width = 0;
            if ($font !== '' && function_exists('imagettfbbox')) {
                $box = @imagettfbbox($size, 0, $font, $try);
                if (is_array($box)) {
                    $width = abs($box[2] - $box[0]);
                }
            } else {
                $width = mb_strlen($try) * ($size * 0.58);
            }
            if ($width <= $max_width || $current === '') {
                $current = $try;
            } else {
                $lines[] = $current;
                $current = $w;
                if (count($lines) >= $max_lines) {
                    break;
                }
            }
        }
        if (count($lines) < $max_lines && $current !== '') {
            $lines[] = $current;
        } elseif (count($lines) === $max_lines && $current !== '') {
            $lines[$max_lines - 1] = rtrim(mb_substr($lines[$max_lines - 1], 0, max(8, mb_strlen($lines[$max_lines - 1]) - 2))) . '…';
        }
        return array_slice($lines, 0, $max_lines);
    }
}

if (!function_exists('hw_seo_og_draw_text')) {
    /**
     * @param mixed $color
     * @param mixed $font
     * @param mixed $im
     * @param mixed $size
     * @param mixed $text
     * @param mixed $x
     * @param mixed $y
     * @return void
     */
    function hw_seo_og_draw_text($im, $size, $x, $y, $color, $font, $text) {
        if ($font !== '' && function_exists('imagettftext')) {
            @imagettftext($im, $size, 0, (int) $x, (int) $y, $color, $font, (string) $text);
        } else {
            imagestring($im, 5, (int) $x, max(0, (int) $y - 14), (string) $text, $color);
        }
    }
}

if (!function_exists('hw_seo_resolve_og_card_data')) {
    /**
     * Resolve badge, title, byline, meta line, excerpt, and optional cover file for OG PNG card.
     *
     * @return array{badge:string,title:string,byline:string,meta:string,excerpt:string,cover_file:string}
     * @param mixed $id
     * @param mixed $kind
     * @param mixed $slug
     */
    function hw_seo_resolve_og_card_data($kind, $id, $slug = '') {
        $kind = sanitize_key((string) $kind);
        $id = absint($id);
        $slug = sanitize_title((string) $slug);
        $data = [
            'badge' => 'HEARTHWRITE',
            'title' => hw_seo_site_name() ?: 'Hearthwrite',
            'byline' => __('Serialized fiction, living shelves & reader communities', 'default'),
            'meta' => __('Read & write serialized stories', 'default'),
            'excerpt' => __('Discover web serials, discuss paragraph-by-paragraph with fellow readers, and curate shareable reading shelves.', 'default'),
            'cover_file' => '',
        ];

        $resolve_cover_file = static function ($story_id) {
            $thumb_id = (int) get_post_thumbnail_id((int) $story_id);
            if ($thumb_id <= 0) {
                return '';
            }
            $file = get_attached_file($thumb_id);
            return (is_string($file) && is_readable($file)) ? $file : '';
        };

        if ($kind === 'story' && $id > 0 && get_post_status($id) === 'publish') {
            $author_id = (int) get_post_field('post_author', $id);
            $author = (string) get_the_author_meta('display_name', $author_id);
            $data['badge'] = 'WEB SERIAL';
            $data['title'] = html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8');
            $data['byline'] = $author !== '' ? sprintf(__('by %s', 'default'), $author) : '';
            $data['meta'] = hw_seo_story_meta_line($id);
            $data['excerpt'] = hw_seo_story_description($id, false);
            $data['cover_file'] = $resolve_cover_file($id);
        } elseif ($kind === 'chapter' && $id > 0 && get_post_status($id) === 'publish') {
            $story_id = hw_seo_chapter_story_id($id);
            $story_title = $story_id > 0 ? html_entity_decode(get_the_title($story_id), ENT_QUOTES, 'UTF-8') : '';
            $author_id = (int) get_post_field('post_author', $story_id > 0 ? $story_id : $id);
            $author = (string) get_the_author_meta('display_name', $author_id);
            $data['badge'] = 'CHAPTER RELEASE';
            $data['title'] = html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8');
            $data['byline'] = $story_title !== ''
                ? ($author !== '' ? ($story_title . ' · by ' . $author) : $story_title)
                : ($author !== '' ? ('by ' . $author) : '');
            $data['meta'] = $story_id > 0 ? hw_seo_story_meta_line($story_id) : '';
            $data['excerpt'] = hw_seo_chapter_description($id);
            if ($story_id > 0) {
                $data['cover_file'] = $resolve_cover_file($story_id);
            }
        } elseif ($kind === 'rec_list' && $id > 0 && function_exists('hw_get_public_rec_list')) {
            $rec = hw_get_public_rec_list($id, false);
            if (is_array($rec)) {
                $count = (int) ($rec['story_count'] ?? 0);
                $data['badge'] = 'CURATED REC LIST';
                $data['title'] = html_entity_decode((string) ($rec['title'] ?? 'Reading List'), ENT_QUOTES, 'UTF-8');
                $data['byline'] = sprintf(__('Curated by %s', 'default'), (string) ($rec['curator_name'] ?? 'Hearthwrite Reader'));
                $data['meta'] = sprintf(_n('%d recommended story', '%d recommended stories', $count, 'default'), $count);
                $data['excerpt'] = trim((string) ($rec['description'] ?? '')) ?: __('Explore this reader-curated shelf on Hearthwrite Collections.', 'default');
                $first_sid = (int) ($rec['stories'][0]['id'] ?? 0);
                if ($first_sid > 0) {
                    $data['cover_file'] = $resolve_cover_file($first_sid);
                }
            }
        } elseif ($kind === 'story_community' && $id > 0 && get_post_status($id) === 'publish') {
            $data['badge'] = 'STORY COMMUNITY';
            $data['title'] = html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8') . ' — Community';
            $data['byline'] = __('Reader theories, spoiler-safe chapter threads & discussions', 'default');
            $data['meta'] = hw_seo_story_meta_line($id);
            $data['excerpt'] = hw_seo_story_description($id, false);
            $data['cover_file'] = $resolve_cover_file($id);
        } elseif ($kind === 'community') {
            $data['badge'] = 'COMMUNITY ROOM';
            if ($slug !== '' && $slug !== 'hub') {
                $label = ucwords(str_replace('-', ' ', $slug));
                $data['title'] = $label . ' Community';
                $data['byline'] = __('Hearthwrite Communities', 'default');
                $data['excerpt'] = sprintf(__('Join readers and authors in the %s community on Hearthwrite.', 'default'), $label);
            } else {
                $data['title'] = __('Hearthwrite Communities', 'default');
                $data['byline'] = __('Genre halls, craft circles & story fandoms', 'default');
            }
        } elseif ($kind === 'profile' && $id > 0) {
            $u = get_user_by('id', $id);
            if ($u) {
                $data['badge'] = 'MEMBER PROFILE';
                $data['title'] = (string) ($u->display_name ?: $u->user_login);
                $data['byline'] = '@' . (string) $u->user_nicename;
                $bio = trim((string) get_user_meta($id, 'hw_profile_bio', true));
                $data['excerpt'] = $bio !== '' ? $bio : sprintf(__('Explore %s’s stories, reading shelves, and badges on Hearthwrite.', 'default'), $data['title']);
            }
        } elseif ($kind === 'site' && $slug === 'collections') {
            $data['badge'] = 'COLLECTIONS';
            $data['title'] = __('Hearthwrite Story Collections', 'default');
            $data['byline'] = __('Trending · Genre Spotlight · Hidden Gems · Community Rec Lists', 'default');
        }
        return $data;
    }
}

add_action('rest_api_init', static function () {
    register_rest_route('hearthwrite/v1', '/og-card', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $req) {
            if (!function_exists('imagecreatetruecolor')) {
                return new WP_Error('gd_unavailable', 'Image renderer unavailable.', ['status' => 501]);
            }
            $kind = sanitize_key((string) $req->get_param('kind'));
            $id = absint($req->get_param('id'));
            $slug = sanitize_title((string) $req->get_param('slug'));
            $card = hw_seo_resolve_og_card_data($kind, $id, $slug);

            $w = 1200;
            $h = 630;
            $im = imagecreatetruecolor($w, $h);
            imagealphablending($im, true);
            imagesavealpha($im, true);

            // Walnut Clay palette colors (server-side GD bitmap).
            $bg = imagecolorallocate($im, 35, 26, 21);          // #231a15 walnut ground
            $slab = imagecolorallocate($im, 47, 35, 29);        // #2f231d raised clay slab
            $slab_border = imagecolorallocate($im, 72, 54, 44); // subtle warm rim
            $accent = imagecolorallocate($im, 184, 92, 58);     // #b85c3a locked ember accent
            $accent_soft = imagecolorallocate($im, 205, 138, 110); // #cd8a6e dark-mode link tone
            $ink = imagecolorallocate($im, 244, 236, 228);      // warm ivory ink
            $muted = imagecolorallocate($im, 188, 171, 158);    // muted prose ink
            $pill_bg = imagecolorallocate($im, 60, 44, 36);

            imagefilledrectangle($im, 0, 0, $w, $h, $bg);
            // Outer slab + top ember bar.
            imagefilledrectangle($im, 36, 36, $w - 36, $h - 36, $slab);
            imagerectangle($im, 36, 36, $w - 36, $h - 36, $slab_border);
            imagefilledrectangle($im, 36, 36, $w - 36, 46, $accent);

            $text_x = 84;
            $max_w = 1030;

            // Optional 2:3 book cover composite on the left.
            if ($card['cover_file'] !== '') {
                $raw_bytes = @file_get_contents($card['cover_file']);
                $cov = $raw_bytes !== false ? @imagecreatefromstring($raw_bytes) : false;
                if ($cov !== false) {
                    $cw = imagesx($cov);
                    $ch = imagesy($cov);
                    $dst_w = 276;
                    $dst_h = 414;
                    $dst_x = 78;
                    $dst_y = 112;
                    imagefilledrectangle($im, $dst_x - 4, $dst_y - 4, $dst_x + $dst_w + 4, $dst_y + $dst_h + 4, $slab_border);
                    imagecopyresampled($im, $cov, $dst_x, $dst_y, 0, 0, $dst_w, $dst_h, $cw, $ch);
                    imagedestroy($cov);
                    $text_x = 396;
                    $max_w = 720;
                }
            }

            $f_serif_b = hw_seo_find_ttf_font('serif_bold');
            $f_serif_i = hw_seo_find_ttf_font('serif_italic');
            $f_serif_r = hw_seo_find_ttf_font('serif_regular');
            $f_sans_b = hw_seo_find_ttf_font('sans_bold');

            // Badge pill
            $badge_w = max(140, (int) (strlen($card['badge']) * 11 + 32));
            imagefilledrectangle($im, $text_x, 96, $text_x + $badge_w, 130, $pill_bg);
            imagefilledrectangle($im, $text_x, 96, $text_x + 5, 130, $accent);
            hw_seo_og_draw_text($im, 12, $text_x + 16, 118, $accent_soft, $f_sans_b, $card['badge']);

            // Title (up to 2 lines)
            $title_lines = hw_seo_og_wrap_lines($card['title'], $f_serif_b, 38, $max_w, 2);
            $y = 192;
            foreach ($title_lines as $tl) {
                hw_seo_og_draw_text($im, 38, $text_x, $y, $ink, $f_serif_b, $tl);
                $y += 52;
            }

            // Byline
            if ($card['byline'] !== '') {
                hw_seo_og_draw_text($im, 19, $text_x, $y + 4, $accent_soft, $f_serif_i ?: $f_serif_r, $card['byline']);
                $y += 40;
            }

            // Meta stats line
            if ($card['meta'] !== '') {
                hw_seo_og_draw_text($im, 14, $text_x, $y + 4, $muted, $f_sans_b, $card['meta']);
                $y += 36;
            }

            // Excerpt (up to 3 lines)
            if ($card['excerpt'] !== '') {
                $ex_lines = hw_seo_og_wrap_lines($card['excerpt'], $f_serif_r, 16, $max_w, 3);
                $y += 8;
                foreach ($ex_lines as $el) {
                    if ($y > 505) {
                        break;
                    }
                    hw_seo_og_draw_text($im, 16, $text_x, $y, $muted, $f_serif_r, $el);
                    $y += 28;
                }
            }

            // Footer brand signature
            hw_seo_og_draw_text($im, 14, $text_x, 554, $accent_soft, $f_sans_b, 'Hearthwrite');

            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            status_header(200);
            header('Content-Type: image/png');
            header('Cache-Control: public, max-age=3600');
            if (!empty($req->get_param('download'))) {
                $fname = 'hearthwrite-' . sanitize_file_name($kind . ($id > 0 ? '-' . $id : '')) . '-promo.png';
                header('Content-Disposition: attachment; filename="' . $fname . '"');
            }
            imagepng($im);
            imagedestroy($im);
            exit;
        },
    ]);
});

