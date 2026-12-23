<?php
/**
 * Phase E — Day-1 Typographic Clay Cover Builder.
 *
 * Generates a crisp 1000x1500 (2:3) editorial typographic cover PNG using
 * HearthWrite's curated Clay/Cloth palettes and TTF font resolver, uploads it
 * to the WordPress Media Library, and sets it as the story's featured image so
 * debut authors immediately satisfy `hw_story_has_cover()`.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cover_builder_palettes')) {
    /**
     * @return array<string,array{bg:int[],frame:int[],accent:int[],text:int[],muted:int[]}>
     */
    function hw_cover_builder_palettes(): array {
        return [
            'walnut' => ['bg' => [34, 28, 25], 'frame' => [72, 58, 50], 'accent' => [184, 92, 58], 'text' => [244, 236, 224], 'muted' => [190, 174, 158]],
            'ember' => ['bg' => [62, 31, 24], 'frame' => [124, 62, 42], 'accent' => [212, 126, 86], 'text' => [248, 240, 232], 'muted' => [216, 186, 168]],
            'moss' => ['bg' => [28, 42, 34], 'frame' => [66, 92, 74], 'accent' => [176, 152, 98], 'text' => [242, 238, 228], 'muted' => [180, 192, 178]],
            'indigo' => ['bg' => [25, 31, 48], 'frame' => [62, 74, 104], 'accent' => [196, 156, 96], 'text' => [240, 238, 232], 'muted' => [176, 182, 200]],
            'parchment' => ['bg' => [236, 226, 208], 'frame' => [180, 162, 138], 'accent' => [164, 72, 44], 'text' => [36, 28, 24], 'muted' => [102, 88, 76]],
            'slate' => ['bg' => [32, 36, 40], 'frame' => [74, 82, 90], 'accent' => [184, 92, 58], 'text' => [242, 240, 236], 'muted' => [176, 182, 188]],
        ];
    }
}

if (!function_exists('hw_cover_builder_render_png')) {
    /**
     * Render a 1000x1500 typographic cover PNG binary string.
     *
     * @return string|WP_Error
     */
    function hw_cover_builder_render_png(string $title, string $author, string $genre = '', string $palette_key = 'walnut') {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) {
            return new WP_Error('no_gd', __('GD with FreeType is required to generate covers.', 'default'));
        }
        $palettes = hw_cover_builder_palettes();
        $pal = $palettes[$palette_key] ?? $palettes['walnut'];

        $w = 1000;
        $h = 1500;
        $im = imagecreatetruecolor($w, $h);
        if (!$im) {
            return new WP_Error('gd_fail', __('Could not initialize cover canvas.', 'default'));
        }

        $col_bg = imagecolorallocate($im, $pal['bg'][0], $pal['bg'][1], $pal['bg'][2]);
        $col_frame = imagecolorallocate($im, $pal['frame'][0], $pal['frame'][1], $pal['frame'][2]);
        $col_accent = imagecolorallocate($im, $pal['accent'][0], $pal['accent'][1], $pal['accent'][2]);
        $col_text = imagecolorallocate($im, $pal['text'][0], $pal['text'][1], $pal['text'][2]);
        $col_muted = imagecolorallocate($im, $pal['muted'][0], $pal['muted'][1], $pal['muted'][2]);

        imagefilledrectangle($im, 0, 0, $w, $h, $col_bg);

        // Editorial double-rule geometric frame (no AI art, pure geometric cloth binding).
        imagesetthickness($im, 3);
        imagerectangle($im, 56, 56, $w - 56, $h - 56, $col_frame);
        imagesetthickness($im, 1);
        imagerectangle($im, 72, 72, $w - 72, $h - 72, $col_frame);

        // Accent spine rule & center diamond ornament.
        imagefilledrectangle($im, 420, 220, 580, 224, $col_accent);
        imagefilledpolygon($im, [500, 1080, 514, 1094, 500, 1108, 486, 1094], 4, $col_accent);

        $f_bold = function_exists('hw_seo_find_ttf_font') ? hw_seo_find_ttf_font('serif_bold') : '';
        $f_italic = function_exists('hw_seo_find_ttf_font') ? hw_seo_find_ttf_font('serif_italic') : $f_bold;
        $f_sans = function_exists('hw_seo_find_ttf_font') ? hw_seo_find_ttf_font('sans_bold') : $f_bold;

        if ($f_bold === '' || !is_readable($f_bold)) {
            if (PHP_VERSION_ID < 80000) {
                imagedestroy($im);
            }
            return new WP_Error('no_font', __('No readable serif font found on server.', 'default'));
        }

        $measure_width = static function (float $size, string $font, string $text): int {
            $box = imagettfbbox($size, 0, $font, $text);
            return is_array($box) ? (int) abs($box[4] - $box[0]) : 0;
        };

        $draw_centered = static function ($im, float $size, int $y, int $color, string $font, string $text) use ($w, $measure_width) {
            $tw = $measure_width($size, $font, $text);
            $x = max(88, (int) round(($w - $tw) / 2));
            imagettftext($im, $size, 0, $x, $y, $color, $font, $text);
        };

        if ($genre !== '') {
            $draw_centered($im, 20, 175, $col_muted, $f_sans ?: $f_bold, strtoupper($genre));
        }

        // Measure-based wrap + auto-fit font size so long imported titles never clip horizontally or vertically.
        $max_w = $w - 208; // stays comfortably inside the inner double-rule frame (72..928)
        $max_h = 680;      // safe vertical band between top rule (224) and bottom diamond (1080)
        $words = preg_split('/\s+/', trim($title)) ?: [];

        $wrap_at_size = static function (array $words, float $size) use ($f_bold, $max_w, $measure_width): array {
            $lines = [];
            $cur = '';
            foreach ($words as $wd) {
                $try = $cur === '' ? $wd : ($cur . ' ' . $wd);
                if ($cur !== '' && $measure_width($size, $f_bold, $try) > $max_w) {
                    $lines[] = $cur;
                    $cur = $wd;
                } else {
                    $cur = $try;
                }
            }
            if ($cur !== '') {
                $lines[] = $cur;
            }
            return $lines;
        };

        $title_size = 68.0;
        $lines = $wrap_at_size($words, $title_size);
        while ($title_size > 28.0) {
            $widest = 0;
            foreach ($lines as $ln) {
                $lw = $measure_width($title_size, $f_bold, $ln);
                if ($lw > $widest) {
                    $widest = $lw;
                }
            }
            $total_h = count($lines) * (int) round($title_size * 1.32);
            if ($widest <= $max_w && $total_h <= $max_h && count($lines) <= 6) {
                break;
            }
            $title_size -= 4.0;
            $lines = $wrap_at_size($words, $title_size);
        }

        $line_h = (int) round($title_size * 1.32);
        $start_y = 560 - (int) round(((count($lines) - 1) * $line_h) / 2);

        foreach ($lines as $i => $ln) {
            $draw_centered($im, $title_size, $start_y + ($i * $line_h), $col_text, $f_bold, $ln);
        }

        if ($author !== '') {
            $author_font = $f_italic ?: $f_bold;
            $author_size = 32.0;
            while ($author_size > 18.0 && $measure_width($author_size, $author_font, $author) > $max_w) {
                $author_size -= 2.0;
            }
            $draw_centered($im, $author_size, 1210, $col_muted, $author_font, $author);
        }

        ob_start();
        imagepng($im, null, 6);
        $png = (string) ob_get_clean();
        if (PHP_VERSION_ID < 80000) {
            imagedestroy($im);
        }
        return $png;
    }
}

add_action('wp_ajax_hw_story_generate_typographic_cover', static function () {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['nonce'])) : '';
    if ($nonce === '' || (!wp_verify_nonce($nonce, 'hw_story_manager') && !wp_verify_nonce($nonce, 'hw_story_nonce'))) {
        wp_send_json_error(['message' => __('Session expired. Refresh and try again.', 'default')], 403);
    }
    $uid = get_current_user_id();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $palette = isset($_POST['palette']) ? sanitize_key((string) wp_unslash($_POST['palette'])) : 'walnut';
    $post = get_post($story_id);
    if ($uid <= 0 || !$post instanceof WP_Post || $post->post_type !== 'story' || ((int) $post->post_author !== $uid && !user_can($uid, 'edit_others_posts'))) {
        wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
    }

    $title = (string) $post->post_title;
    $author = (string) get_the_author_meta('display_name', (int) $post->post_author);
    $genres = wp_get_object_terms($story_id, 'genre', ['fields' => 'names']);
    $genre = (is_array($genres) && !empty($genres)) ? (string) $genres[0] : '';

    $png = hw_cover_builder_render_png($title, $author, $genre, $palette);
    if (is_wp_error($png)) {
        wp_send_json_error(['message' => $png->get_error_message()], 500);
    }

    $filename = 'hw-cover-' . $story_id . '-' . $palette . '-' . time() . '.png';
    $upload = wp_upload_bits($filename, null, $png);
    if (!empty($upload['error']) || empty($upload['file'])) {
        wp_send_json_error(['message' => (string) ($upload['error'] ?? __('Upload failed.', 'default'))], 500);
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    $attach_id = wp_insert_attachment([
        'post_mime_type' => 'image/png',
        'post_title' => $title . ' Cover',
        'post_content' => '',
        'post_status' => 'inherit',
        'post_author' => $uid,
    ], $upload['file'], $story_id);

    if (is_wp_error($attach_id) || !$attach_id) {
        wp_send_json_error(['message' => __('Could not attach cover image.', 'default')], 500);
    }

    $meta = wp_generate_attachment_metadata($attach_id, $upload['file']);
    wp_update_attachment_metadata($attach_id, $meta);
    set_post_thumbnail($story_id, $attach_id);

    wp_send_json_success([
        'attachment_id' => (int) $attach_id,
        'url' => (string) wp_get_attachment_image_url($attach_id, 'large'),
    ]);
});

/* ============================================================
   CHAPTER INLINE IMAGE UPLOAD (Story Manager Write Tab)
============================================================ */

add_action('wp_ajax_hw_story_manager_upload_image', static function () {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['nonce'])) : '';
    if ($nonce === '' || (!wp_verify_nonce($nonce, 'hw_story_manager') && !wp_verify_nonce($nonce, 'hw_story_nonce'))) {
        wp_send_json_error(['message' => __('Session expired. Refresh and try again.', 'default')], 403);
    }
    $uid = get_current_user_id();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $post = get_post($story_id);
    if ($uid <= 0 || !$post instanceof WP_Post || $post->post_type !== 'story' || ((int) $post->post_author !== $uid && !user_can($uid, 'edit_others_posts'))) {
        wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
    }
    if (empty($_FILES['image']) || !is_array($_FILES['image'])) {
        wp_send_json_error(['message' => __('No image file received.', 'default')], 400);
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated via is_uploaded_file() and wp_handle_upload().
    $file = $_FILES['image'];
    if (!empty($file['error']) || empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
        wp_send_json_error(['message' => __('Image upload failed.', 'default')], 400);
    }
    $size = isset($file['size']) ? (int) $file['size'] : 0;
    if ($size <= 0 || $size > 5 * MB_IN_BYTES) {
        wp_send_json_error(['message' => __('Image must be 5 MB or smaller.', 'default')], 400);
    }
    $allowed = ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $uploaded = wp_handle_upload($file, ['test_form' => false, 'mimes' => $allowed]);
    if (!is_array($uploaded) || !empty($uploaded['error']) || empty($uploaded['file']) || empty($uploaded['url'])) {
        wp_send_json_error(['message' => (string) ($uploaded['error'] ?? __('Invalid image file.', 'default'))], 400);
    }
    $attach_id = wp_insert_attachment([
        'post_mime_type' => (string) ($uploaded['type'] ?? 'image/png'),
        'post_title' => sanitize_file_name(pathinfo((string) $uploaded['file'], PATHINFO_FILENAME)),
        'post_content' => '',
        'post_status' => 'inherit',
        'post_author' => $uid,
    ], (string) $uploaded['file'], $story_id);
    if (!is_wp_error($attach_id) && $attach_id > 0) {
        wp_update_attachment_metadata($attach_id, wp_generate_attachment_metadata($attach_id, (string) $uploaded['file']));
    }
    wp_send_json_success([
        'url' => (string) $uploaded['url'],
        'attachment_id' => is_wp_error($attach_id) ? 0 : (int) $attach_id,
    ]);
});
