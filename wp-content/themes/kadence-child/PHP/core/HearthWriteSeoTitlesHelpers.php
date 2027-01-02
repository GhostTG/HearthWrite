<?php
/**
 * OG card image rendering, font discovery, disk caching, ETag/304 handling,
 * rate limiting, GD fallback, and profile privacy helpers split from HearthWriteSeoTitles.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteSeoOgCache.php';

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

if (!function_exists('hw_seo_og_fallback_image_url')) {
    /**
     * Resolve a safe fallback image URL when GD image rendering is unavailable.
     *
     * @param array<string,mixed> $card
     */
    function hw_seo_og_fallback_image_url(array $card): string {
        $cover_url = isset($card['cover_url']) ? trim((string) $card['cover_url']) : '';
        if ($cover_url !== '') {
            return $cover_url;
        }
        if (function_exists('get_option') && function_exists('wp_get_attachment_image_url')) {
            $icon = (int) get_option('site_icon');
            if ($icon > 0) {
                $src = wp_get_attachment_image_url($icon, 'full');
                if (is_string($src) && $src !== '') {
                    return $src;
                }
            }
        }
        if (function_exists('get_site_icon_url')) {
            $src = (string) get_site_icon_url(512);
            if ($src !== '') {
                return $src;
            }
        }
        if (function_exists('hw_public_branding_ember_icon_url')) {
            $ember = (string) hw_public_branding_ember_icon_url('hearthwrite-ember-512.png');
            if ($ember !== '') {
                return $ember;
            }
        }
        return '';
    }
}

if (!function_exists('hw_seo_resolve_og_card_data')) {
    /**
     * Resolve badge, title, byline, meta line, excerpt, cover file/url, and privacy flag for OG PNG card.
     *
     * @return array{badge:string,title:string,byline:string,meta:string,excerpt:string,cover_file:string,cover_url:string,is_private:bool}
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
            'title' => (function_exists('hw_seo_site_name') ? hw_seo_site_name() : '') ?: 'Hearthwrite',
            'byline' => __('Serialized fiction, living shelves & reader communities', 'default'),
            'meta' => __('Read & write serialized stories', 'default'),
            'excerpt' => __('Discover web serials, discuss paragraph-by-paragraph with fellow readers, and curate shareable reading shelves.', 'default'),
            'cover_file' => '',
            'cover_url' => '',
            'is_private' => false,
        ];

        $resolve_cover_file = static function ($story_id) {
            $thumb_id = (int) get_post_thumbnail_id((int) $story_id);
            if ($thumb_id <= 0) {
                return '';
            }
            $file = get_attached_file($thumb_id);
            return (is_string($file) && is_readable($file)) ? $file : '';
        };

        $resolve_cover_url = static function ($story_id) {
            if (!function_exists('get_the_post_thumbnail_url')) {
                return '';
            }
            $url = get_the_post_thumbnail_url((int) $story_id, 'large');
            return is_string($url) ? $url : '';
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
            $data['cover_url'] = $resolve_cover_url($id);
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
                $data['cover_url'] = $resolve_cover_url($story_id);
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
                    $data['cover_url'] = $resolve_cover_url($first_sid);
                }
            }
        } elseif ($kind === 'story_community' && $id > 0 && get_post_status($id) === 'publish') {
            $data['badge'] = 'STORY COMMUNITY';
            $data['title'] = html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8') . ' — Community';
            $data['byline'] = __('Reader theories, spoiler-safe chapter threads & discussions', 'default');
            $data['meta'] = hw_seo_story_meta_line($id);
            $data['excerpt'] = hw_seo_story_description($id, false);
            $data['cover_file'] = $resolve_cover_file($id);
            $data['cover_url'] = $resolve_cover_url($id);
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
            // Enforce profile privacy: never leak name, handle, or bio for private/registered profiles.
            $is_public = function_exists('hw_seo_profile_is_public')
                ? hw_seo_profile_is_public($id)
                : true;
            if (!$is_public) {
                $data['is_private'] = true;
                return $data;
            }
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

if (!function_exists('hw_seo_og_render_png_bytes')) {
    /**
     * Render 1200x630 Walnut Clay OG card PNG into a binary string.
     *
     * @param array{badge:string,title:string,byline:string,meta:string,excerpt:string,cover_file:string} $card
     */
    function hw_seo_og_render_png_bytes(array $card): string {
        if (!function_exists('imagecreatetruecolor')) {
            return '';
        }
        $w = 1200;
        $h = 630;
        $im = imagecreatetruecolor($w, $h);
        if (!$im) {
            return '';
        }
        imagealphablending($im, true);
        imagesavealpha($im, true);

        // Deep matte walnut bookcloth palette (matches HearthWrite v2 editorial OG system).
        $bg = imagecolorallocate($im, 20, 15, 11);                  // #140f0b matte walnut
        $rule_gold = imagecolorallocatealpha($im, 214, 186, 146, 92); // fine bookplate outer rule
        $rule_soft = imagecolorallocatealpha($im, 214, 186, 146, 108); // fine bookplate inner rule
        $rule_div = imagecolorallocatealpha($im, 241, 230, 216, 106);  // quiet footer hairline
        $accent_soft = imagecolorallocate($im, 205, 138, 110);      // #cd8a6e dark-mode link tone
        $ink = imagecolorallocate($im, 241, 230, 216);              // #f1e6d8 warm ivory ink
        $muted = imagecolorallocate($im, 181, 164, 148);            // #b5a494 muted prose ink
        $faint = imagecolorallocate($im, 132, 116, 103);            // #847467 quiet metadata ink
        $cover_rim = imagecolorallocatealpha($im, 241, 230, 216, 96);

        imagefilledrectangle($im, 0, 0, $w, $h, $bg);
        // Fine double-hairline hardcover bookplate frame (no slab box, no flat top stripe).
        imagerectangle($im, 28, 28, $w - 29, $h - 29, $rule_gold);
        imagerectangle($im, 35, 35, $w - 36, $h - 36, $rule_soft);

        $text_x = 88;
        $max_w = 1024;

        // Optional 2:3 book cover composite on the left with soft multi-step shadow.
        if (!empty($card['cover_file'])) {
            $raw_bytes = @file_get_contents((string) $card['cover_file']);
            $cov = $raw_bytes !== false ? @imagecreatefromstring($raw_bytes) : false;
            if ($cov !== false) {
                $cw = imagesx($cov);
                $ch = imagesy($cov);
                $dst_w = 282;
                $dst_h = 423;
                $dst_x = 82;
                $dst_y = 104;
                for ($step = 12; $step >= 1; $step--) {
                    $alpha = 112 + (int) round(($step / 12) * 14);
                    $sh = imagecolorallocatealpha($im, 0, 0, 0, min(126, $alpha));
                    imagefilledrectangle(
                        $im,
                        $dst_x - $step,
                        $dst_y - $step + 6,
                        $dst_x + $dst_w + $step,
                        $dst_y + $dst_h + $step + 10,
                        $sh
                    );
                }
                imagecopyresampled($im, $cov, $dst_x, $dst_y, 0, 0, $dst_w, $dst_h, $cw, $ch);
                imagerectangle($im, $dst_x, $dst_y, $dst_x + $dst_w, $dst_y + $dst_h, $cover_rim);
                imagedestroy($cov);
                $text_x = 416;
                $max_w = 696;
            }
        }

        $f_serif_b = hw_seo_find_ttf_font('serif_bold');
        $f_serif_i = hw_seo_find_ttf_font('serif_italic');
        $f_serif_r = hw_seo_find_ttf_font('serif_regular');
        $f_sans_b = hw_seo_find_ttf_font('sans_bold');

        // Quiet brand header (Cormorant Garamond, proper brand casing, zero pill chrome).
        hw_seo_og_draw_text($im, 20, $text_x, 118, $accent_soft, $f_serif_b, 'HearthWrite');

        // Title (up to 2 lines in Cormorant Garamond).
        $title_lines = hw_seo_og_wrap_lines((string) ($card['title'] ?? ''), $f_serif_b, 44, $max_w, 2);
        $y = 204;
        foreach ($title_lines as $tl) {
            hw_seo_og_draw_text($im, 44, $text_x, $y, $ink, $f_serif_b, $tl);
            $y += 58;
        }

        // Byline (Lora Italic).
        if (!empty($card['byline'])) {
            hw_seo_og_draw_text($im, 19, $text_x, $y + 4, $accent_soft, $f_serif_i ?: $f_serif_r, (string) $card['byline']);
            $y += 42;
        }

        // Meta stats line (DM Sans).
        if (!empty($card['meta'])) {
            hw_seo_og_draw_text($im, 13, $text_x, $y + 4, $faint, $f_sans_b, (string) $card['meta']);
            $y += 38;
        }

        // Excerpt (up to 3 lines in Lora Regular).
        if (!empty($card['excerpt'])) {
            $ex_lines = hw_seo_og_wrap_lines((string) $card['excerpt'], $f_serif_r, 16, $max_w, 3);
            $y += 8;
            foreach ($ex_lines as $el) {
                if ($y > 492) {
                    break;
                }
                hw_seo_og_draw_text($im, 16, $text_x, $y, $muted, $f_serif_r, $el);
                $y += 30;
            }
        }

        // Quiet editorial footer rule + domain signature.
        imageline($im, $text_x, 514, $w - 84, 514, $rule_div);
        hw_seo_og_draw_text($im, 13, $text_x, 550, $accent_soft, $f_sans_b, 'hearthwrite.com');

        ob_start();
        imagepng($im, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);
        return $bytes;
    }
}

if (!function_exists('hw_seo_og_card_rest_callback')) {
    /**
     * REST handler for GET /wp-json/hearthwrite/v1/og-card
     *
     * @param WP_REST_Request $req
     * @return WP_Error|void
     */
    function hw_seo_og_card_rest_callback(WP_REST_Request $req) {
        $kind = sanitize_key((string) $req->get_param('kind'));
        if ($kind === '') {
            $kind = 'site';
        }
        $id = absint($req->get_param('id'));
        $slug = sanitize_title((string) $req->get_param('slug'));
        $is_download = !empty($req->get_param('download'));

        // Enforce profile privacy before cache lookup/write so private user data is never leaked or cached.
        $is_private_profile = ($kind === 'profile' && $id > 0 && function_exists('hw_seo_profile_is_public') && !hw_seo_profile_is_public($id));

        // Always derive cache version server-side (ignore client-supplied `?v=`) so arbitrary query strings cannot bypass disk cache or fill uploads/hw-og-cache/.
        $ver = function_exists('hw_seo_og_card_version')
            ? (string) hw_seo_og_card_version($kind, $id, $slug)
            : '1';

        $cache_dir = hw_seo_og_cache_dir();
        $cache_key = $is_private_profile
            ? hw_seo_og_cache_key('site', 0, '', '1')
            : hw_seo_og_cache_key($kind, $id, $slug, $ver);
        $cache_path = hw_seo_og_cache_path($cache_key, $cache_dir);
        $etag = hw_seo_og_etag_from_key($cache_key);

        $if_none_match = (string) $req->get_header('if_none_match');
        if ($if_none_match === '' && isset($_SERVER['HTTP_IF_NONE_MATCH'])) {
            $if_none_match = sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_IF_NONE_MATCH']));
        }

        $send_download_header = static function () use ($is_download, $kind, $id) {
            if ($is_download) {
                $fname = 'hearthwrite-' . sanitize_file_name($kind . ($id > 0 ? '-' . $id : '')) . '-promo.png';
                header('Content-Disposition: attachment; filename="' . $fname . '"');
            }
        };

        // Honor If-None-Match with 304 Not Modified on public cached variants.
        if (!$is_private_profile && !$is_download && $if_none_match !== '' && hw_seo_og_if_none_match_matches($if_none_match, $etag) && is_readable($cache_path)) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            status_header(304);
            header('ETag: ' . $etag);
            header('Cache-Control: public, max-age=86400');
            exit;
        }

        // Fast path: serve cached PNG directly from disk without touching GD.
        if (!$is_private_profile && is_readable($cache_path)) {
            $cached_bytes = @file_get_contents($cache_path);
            if (is_string($cached_bytes) && $cached_bytes !== '') {
                while (ob_get_level() > 0) {
                    ob_end_clean();
                }
                status_header(200);
                header('Content-Type: image/png');
                header('ETag: ' . $etag);
                header('Cache-Control: public, max-age=86400');
                $send_download_header();
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PNG image bytes.
                echo $cached_bytes;
                exit;
            }
        }

        $card = hw_seo_resolve_og_card_data($kind, $id, $slug);
        if (!empty($card['is_private'])) {
            $is_private_profile = true;
        }

        // Graceful 302 fallback to cover image or site icon when GD is unavailable.
        if (!function_exists('imagecreatetruecolor')) {
            $fallback_url = hw_seo_og_fallback_image_url($card);
            if ($fallback_url !== '' && function_exists('wp_redirect')) {
                wp_redirect($fallback_url, 302);
                exit;
            }
            return new WP_Error('gd_unavailable', 'Image renderer unavailable.', ['status' => 501]);
        }

        // Rate-limit uncached GD renders so bots cannot CPU-exhaust image generation.
        if (!hw_seo_og_rate_limit_allow(30, 60)) {
            header('Retry-After: 60');
            return new WP_Error('rate_limited', 'Too many OG card render requests.', ['status' => 429]);
        }

        $png_bytes = hw_seo_og_render_png_bytes($card);
        if ($png_bytes === '') {
            $fallback_url = hw_seo_og_fallback_image_url($card);
            if ($fallback_url !== '' && function_exists('wp_redirect')) {
                wp_redirect($fallback_url, 302);
                exit;
            }
            return new WP_Error('og_render_failed', 'Failed to render OG card.', ['status' => 500]);
        }

        // Cache only public variants; never persist private profile cards to shared cache.
        if (!$is_private_profile) {
            hw_seo_og_cache_write_atomic($cache_path, $png_bytes);
            if (function_exists('get_transient') && function_exists('set_transient') && !get_transient('hw_og_cache_prune_lock')) {
                set_transient('hw_og_cache_prune_lock', 1, 6 * 3600);
                hw_seo_og_cache_maybe_prune($cache_dir, 500, 7 * 86400);
            }
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        status_header(200);
        header('Content-Type: image/png');
        if ($is_private_profile) {
            header('Cache-Control: private, no-store');
        } else {
            header('ETag: ' . $etag);
            header('Cache-Control: public, max-age=86400');
        }
        $send_download_header();
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PNG image bytes.
        echo $png_bytes;
        exit;
    }
}

if (function_exists('add_action')) {
    add_action('rest_api_init', static function () {
        register_rest_route('hearthwrite/v1', '/og-card', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback' => 'hw_seo_og_card_rest_callback',
        ]);
    });
}
