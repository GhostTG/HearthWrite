<?php
/**
 * Profile banner presets and existing custom upload contract.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_banner_asset_url')) {
    function hw_profile_banner_asset_url($relative_path) {
        $relative_path = ltrim(str_replace('\\', '/', (string) $relative_path), '/');
        $file = trailingslashit(get_stylesheet_directory()) . $relative_path;
        if (!is_readable($file)) {
            return '';
        }
        return esc_url_raw(trailingslashit(get_stylesheet_directory_uri()) . $relative_path);
    }
}

if (!function_exists('hw_profile_banner_presets')) {
    /**
     * Presets use the shared clay palette; none require a new color value.
     *
     * @return array<string,array{label:string,url:string}>
     */
    function hw_profile_banner_presets() {
        return [
            'walnut' => ['label' => __('Walnut', 'default'), 'url' => ''],
            'ember' => ['label' => __('Ember', 'default'), 'url' => ''],
            'moss' => ['label' => __('Moss', 'default'), 'url' => ''],
            'herringbone' => ['label' => __('Herringbone', 'default'), 'url' => ''],
        ];
    }
}

if (!function_exists('hw_profile_banner_veil_options')) {
    /** @return array<string,string> */
    function hw_profile_banner_veil_options() {
        return [
            'low' => __('Light', 'default'),
            'medium' => __('Balanced', 'default'),
            'high' => __('Heavy', 'default'),
        ];
    }
}

if (!function_exists('hw_profile_banner_sanitize_veil')) {
    function hw_profile_banner_sanitize_veil($veil) {
        $veil = sanitize_key((string) $veil);
        return array_key_exists($veil, hw_profile_banner_veil_options()) ? $veil : 'medium';
    }
}

if (!function_exists('hw_profile_banner_sanitize_focal_y')) {
    function hw_profile_banner_sanitize_focal_y($value) {
        $y = (int) $value;
        return max(0, min(100, $y));
    }
}

if (!function_exists('hw_profile_banner_attachment_id')) {
    function hw_profile_banner_attachment_id($user_id) {
        return max(0, (int) get_user_meta(absint($user_id), 'hw_profile_banner_attachment_id', true));
    }
}

if (!function_exists('hw_profile_banner_attachment_url')) {
    function hw_profile_banner_attachment_url($user_id) {
        $attachment_id = hw_profile_banner_attachment_id($user_id);
        if ($attachment_id <= 0) {
            return '';
        }
        $url = wp_get_attachment_image_url($attachment_id, 'large');
        if (!$url) {
            $url = wp_get_attachment_url($attachment_id);
        }
        return $url ? esc_url_raw((string) $url) : '';
    }
}

if (!function_exists('hw_profile_banner_config_get')) {
    /**
     * @return array{
     *   source:string,
     *   preset:string,
     *   attachment_id:int,
     *   focal_y:int,
     *   veil:string,
     *   legacy_url:string
     * }
     */
    function hw_profile_banner_config_get($user_id) {
        $user_id = absint($user_id);
        $defaults = [
            'source' => 'none',
            'preset' => '',
            'attachment_id' => 0,
            'focal_y' => 40,
            'veil' => 'medium',
            'legacy_url' => '',
        ];

        $raw = get_user_meta($user_id, 'hw_profile_banner_json', true);
        $config = $defaults;
        if (is_array($raw)) {
            $source = sanitize_key((string) ($raw['source'] ?? 'none'));
            if (in_array($source, ['none', 'preset', 'upload'], true)) {
                $config['source'] = $source;
            }
            $config['preset'] = sanitize_key((string) ($raw['preset'] ?? ''));
            $config['attachment_id'] = max(0, (int) ($raw['attachment_id'] ?? 0));
            $config['focal_y'] = hw_profile_banner_sanitize_focal_y($raw['focal_y'] ?? 40);
            $config['veil'] = hw_profile_banner_sanitize_veil($raw['veil'] ?? 'medium');
        }

        $legacy = esc_url_raw((string) get_user_meta($user_id, 'hw_profile_banner_url', true));
        $config['legacy_url'] = $legacy;

        if ($config['source'] === 'none' && $legacy !== '') {
            $config['source'] = 'legacy';
        }

        if ($config['source'] === 'upload' && $config['attachment_id'] <= 0) {
            $stored_id = hw_profile_banner_attachment_id($user_id);
            if ($stored_id > 0) {
                $config['attachment_id'] = $stored_id;
            } else {
                $config['source'] = $legacy !== '' ? 'legacy' : 'none';
            }
        }

        if ($config['source'] === 'preset' && $config['preset'] === '') {
            $config['source'] = 'none';
        }

        $presets = hw_profile_banner_presets();
        if ($config['source'] === 'preset' && !isset($presets[$config['preset']])) {
            $config['source'] = $legacy !== '' ? 'legacy' : 'none';
            $config['preset'] = '';
        }

        return $config;
    }
}

if (!function_exists('hw_profile_banner_config_save')) {
    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    function hw_profile_banner_config_save($user_id, array $input) {
        $user_id = absint($user_id);
        $current = hw_profile_banner_config_get($user_id);
        $presets = hw_profile_banner_presets();

        $source = sanitize_key((string) ($input['source'] ?? $current['source']));
        if (!in_array($source, ['none', 'preset', 'upload'], true)) {
            $source = 'none';
        }

        $preset = sanitize_key((string) ($input['preset'] ?? ''));
        $focal_y = hw_profile_banner_sanitize_focal_y($input['focal_y'] ?? $current['focal_y']);
        $veil = hw_profile_banner_sanitize_veil($input['veil'] ?? $current['veil']);

        $attachment_id = hw_profile_banner_attachment_id($user_id);

        if ($source === 'none') {
            $preset = '';
            $attachment_id = 0;
            delete_user_meta($user_id, 'hw_profile_banner_url');
            if (hw_profile_banner_attachment_id($user_id) > 0) {
                $prev = hw_profile_banner_attachment_id($user_id);
                delete_user_meta($user_id, 'hw_profile_banner_attachment_id');
                if ($prev > 0) {
                    wp_delete_attachment($prev, true);
                }
            }
        } elseif ($source === 'preset') {
            if (!isset($presets[$preset])) {
                $preset = '';
                $source = 'none';
            } else {
                $prev = hw_profile_banner_attachment_id($user_id);
                if ($prev > 0) {
                    wp_delete_attachment($prev, true);
                }
                delete_user_meta($user_id, 'hw_profile_banner_attachment_id');
                $attachment_id = 0;
            }
            delete_user_meta($user_id, 'hw_profile_banner_url');
        } elseif ($source === 'upload') {
            $preset = '';
            if ($attachment_id <= 0) {
                $source = 'none';
            } else {
                delete_user_meta($user_id, 'hw_profile_banner_url');
            }
        }

        $payload = [
            'source' => $source,
            'preset' => $preset,
            'attachment_id' => $attachment_id,
            'focal_y' => $focal_y,
            'veil' => $veil,
        ];
        update_user_meta($user_id, 'hw_profile_banner_json', $payload);

        return hw_profile_banner_config_get($user_id);
    }
}

if (!function_exists('hw_profile_banner_resolve')) {
    /**
     * @return array{url:string,focal_y:int,veil:string,has_media:bool,source:string,preset:string}
     */
    function hw_profile_banner_resolve($user_id, $mode = 'reader') {
        unset($mode);
        $config = hw_profile_banner_config_get($user_id);
        $url = '';

        if ($config['source'] === 'preset') {
            $presets = hw_profile_banner_presets();
            $url = (string) ($presets[$config['preset']]['url'] ?? '');
        } elseif ($config['source'] === 'upload') {
            $url = hw_profile_banner_attachment_url($user_id);
            if ($url === '' && $config['attachment_id'] > 0) {
                $url = (string) wp_get_attachment_url($config['attachment_id']);
                $url = $url ? esc_url_raw($url) : '';
            }
        } elseif ($config['source'] === 'legacy') {
            $url = (string) $config['legacy_url'];
        }

        return [
            'url' => $url,
            'focal_y' => (int) $config['focal_y'],
            'veil' => (string) $config['veil'],
            'has_media' => $url !== '' && in_array($config['source'], ['upload', 'legacy'], true),
            'source' => (string) $config['source'],
            'preset' => $config['source'] === 'preset' ? (string) $config['preset'] : 'walnut',
        ];
    }
}

if (!function_exists('hw_profile_banner_hero_attrs')) {
    /**
     * @return array{class:string,style:string,data:array<string,string>}
     */
    function hw_profile_banner_hero_attrs($user_id, $mode = 'reader') {
        $banner = hw_profile_banner_resolve($user_id, $mode);
        $class = 'hw-profile__hero';
        if ($banner['has_media']) {
            $class .= ' has-media';
        }
        $class .= ' hw-profile__hero--preset-' . sanitize_html_class($banner['preset']);
        $class .= ' hw-profile__hero--veil-' . sanitize_html_class((string) $banner['veil']);

        $style_parts = [];
        if ($banner['url'] !== '') {
            /* Image lives on ::before (masked) — not on the hero itself, so the fade can dissolve. */
            $style_parts[] = '--hw-banner-image:url(' . esc_url($banner['url']) . ')';
        }

        return [
            'class' => $class,
            'style' => implode(';', $style_parts),
            'data' => [
                'hw-profile-hero' => '1',
                'banner-preset' => $banner['preset'],
                'banner-focal' => (string) (int) $banner['focal_y'],
                'banner-veil' => (string) $banner['veil'],
            ],
        ];
    }
}

if (!function_exists('hw_profile_banner_local_nsfw_check')) {
    /**
     * Lightweight local safety heuristic for profile banners when no external
     * moderation API is configured. Flags obvious NSFW filenames/metadata or
     * extreme close-up skin-tone dominance while auto-approving normal banners.
     *
     * @return array{flagged:bool,reason:string}
     */
    function hw_profile_banner_local_nsfw_check(string $file_path, string $original_name, string $mime): array {
        $block_pattern = '/\b(nsfw|porn|porno|xxx|hentai|nude|nudes|nudity|explicit|erotica|gore|r34|rule34|lewd|fetish|ecchi)\b/i';
        $normalized_name = str_replace(['_', '-', '.'], ' ', $original_name);
        if ($normalized_name !== '' && preg_match($block_pattern, $normalized_name)) {
            return ['flagged' => true, 'reason' => 'filename_policy'];
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($file_path, 'IFD0,COMMENT', true);
            if (is_array($exif)) {
                $flat = wp_json_encode($exif);
                if (is_string($flat) && preg_match($block_pattern, str_replace(['_', '-'], ' ', $flat))) {
                    return ['flagged' => true, 'reason' => 'metadata_policy'];
                }
            }
        }

        if (!function_exists('imagecreatetruecolor') || !function_exists('imagecopyresampled')) {
            return ['flagged' => false, 'reason' => ''];
        }

        $src = null;
        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $src = @imagecreatefromjpeg($file_path);
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $src = @imagecreatefrompng($file_path);
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $src = @imagecreatefromwebp($file_path);
        }
        if (!$src) {
            return ['flagged' => false, 'reason' => ''];
        }

        $src_w = imagesx($src);
        $src_h = imagesy($src);
        if ($src_w <= 0 || $src_h <= 0) {
            imagedestroy($src);
            return ['flagged' => false, 'reason' => ''];
        }

        $sample_w = 96;
        $sample_h = 48;
        $thumb = imagecreatetruecolor($sample_w, $sample_h);
        if (!$thumb) {
            imagedestroy($src);
            return ['flagged' => false, 'reason' => ''];
        }
        imagecopyresampled($thumb, $src, 0, 0, 0, 0, $sample_w, $sample_h, $src_w, $src_h);
        imagedestroy($src);

        $total_px = $sample_w * $sample_h;
        $skin_px = 0;
        $center_total = 0;
        $center_skin = 0;
        $y_sum = 0.0;
        $y_sq_sum = 0.0;

        $cx0 = (int) floor($sample_w * 0.2);
        $cx1 = (int) ceil($sample_w * 0.8);
        $cy0 = (int) floor($sample_h * 0.2);
        $cy1 = (int) ceil($sample_h * 0.8);

        for ($y = 0; $y < $sample_h; $y++) {
            for ($x = 0; $x < $sample_w; $x++) {
                $rgb = imagecolorat($thumb, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;

                $lum = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                $cb = 128.0 - 0.168736 * $r - 0.331264 * $g + 0.5 * $b;
                $cr = 128.0 + 0.5 * $r - 0.418688 * $g - 0.081312 * $b;

                $y_sum += $lum;
                $y_sq_sum += $lum * $lum;

                $is_skin = (
                    $lum > 45.0 && $lum < 235.0
                    && $cb >= 77.0 && $cb <= 127.0
                    && $cr >= 133.0 && $cr <= 173.0
                    && $r > 95 && $g > 40 && $b > 20
                    && $r > $g && $r > $b
                    && abs($r - $g) > 15
                );

                if ($is_skin) {
                    $skin_px++;
                }
                if ($x >= $cx0 && $x < $cx1 && $y >= $cy0 && $y < $cy1) {
                    $center_total++;
                    if ($is_skin) {
                        $center_skin++;
                    }
                }
            }
        }
        imagedestroy($thumb);

        $mean_y = $y_sum / max(1, $total_px);
        $variance_y = max(0.0, ($y_sq_sum / max(1, $total_px)) - ($mean_y * $mean_y));
        $std_y = sqrt($variance_y);

        $skin_ratio = $skin_px / max(1, $total_px);
        $center_ratio = $center_skin / max(1, $center_total);

        // Require meaningful tonal variance (avoids flagging flat terracotta/walnut gradients)
        // and high skin-tone dominance across both the full banner and central region.
        if ($std_y >= 12.0 && $skin_ratio >= 0.58 && $center_ratio >= 0.62) {
            return ['flagged' => true, 'reason' => 'explicit_content_heuristic'];
        }

        return ['flagged' => false, 'reason' => ''];
    }
}

if (!function_exists('hw_profile_banner_strip_and_reencode')) {
    /**
     * Re-encode an uploaded banner to strip EXIF metadata and trailing payloads.
     */
    function hw_profile_banner_strip_and_reencode(string $file_path, string $mime): bool {
        if ($file_path === '' || !is_readable($file_path) || !is_writable($file_path)) {
            return false;
        }
        if (class_exists('Imagick')) {
            try {
                $im = new Imagick($file_path);
                $im->stripImage();
                if ($mime === 'image/jpeg') {
                    $im->setImageCompressionQuality(88);
                } elseif ($mime === 'image/webp') {
                    $im->setImageCompressionQuality(86);
                }
                $ok = $im->writeImage($file_path);
                $im->clear();
                $im->destroy();
                return (bool) $ok;
            } catch (Exception $e) {
                // Fall through to GD.
            }
        }

        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg') && function_exists('imagejpeg')) {
            $img = @imagecreatefromjpeg($file_path);
            if ($img) {
                $ok = @imagejpeg($img, $file_path, 88);
                imagedestroy($img);
                return (bool) $ok;
            }
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng') && function_exists('imagepng')) {
            $img = @imagecreatefrompng($file_path);
            if ($img) {
                imagealphablending($img, false);
                imagesavealpha($img, true);
                $ok = @imagepng($img, $file_path, 6);
                imagedestroy($img);
                return (bool) $ok;
            }
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp') && function_exists('imagewebp')) {
            $img = @imagecreatefromwebp($file_path);
            if ($img) {
                imagealphablending($img, false);
                imagesavealpha($img, true);
                $ok = @imagewebp($img, $file_path, 86);
                imagedestroy($img);
                return (bool) $ok;
            }
        }

        return false;
    }
}

if (!function_exists('hw_profile_handle_banner_upload')) {
    /**
     * @return array{ok:bool,approved?:bool,held?:bool,attachment_id?:int,url?:string,message?:string,error?:string}
     */
    function hw_profile_handle_banner_upload() {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $tmp = isset($_FILES['banner']['tmp_name']) ? sanitize_text_field((string) $_FILES['banner']['tmp_name']) : '';
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => __('No banner image received.', 'default')];
        }

        $file = [
            'tmp_name' => $tmp,
            'size' => isset($_FILES['banner']['size']) ? absint($_FILES['banner']['size']) : 0,
            'name' => isset($_FILES['banner']['name']) ? sanitize_file_name(wp_unslash((string) $_FILES['banner']['name'])) : '',
        ];
        $max_bytes = 3 * 1024 * 1024;
        if ((int) ($file['size'] ?? 0) <= 0 || (int) ($file['size'] ?? 0) > $max_bytes) {
            return ['ok' => false, 'error' => __('Banner must be 3MB or smaller.', 'default')];
        }

        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
        $mime = $finfo ? (string) finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $checked_type = wp_check_filetype_and_ext($file['tmp_name'], $file['name'], [
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ]);
        $ext_mime = is_array($checked_type) ? (string) ($checked_type['type'] ?? '') : '';
        if ($mime === '' && $ext_mime !== '') {
            $mime = $ext_mime;
        }
        if (!in_array($mime, $allowed, true) || ($ext_mime !== '' && $ext_mime !== $mime)) {
            return ['ok' => false, 'error' => __('Banner must be JPG, PNG, or WebP.', 'default')];
        }

        $size = @getimagesize($file['tmp_name']);
        if (!is_array($size) || empty($size[0]) || empty($size[1])) {
            return ['ok' => false, 'error' => __('Banner image could not be verified.', 'default')];
        }
        $width = (int) $size[0];
        $height = (int) $size[1];
        if ($width < 900 || $height < 280) {
            return ['ok' => false, 'error' => __('Banner should be at least 900×280 pixels.', 'default')];
        }
        if ($width > 8000 || $height > 8000) {
            return ['ok' => false, 'error' => __('Banner dimensions are too large.', 'default')];
        }

        $screen = function_exists('hw_media_screen_file')
            ? hw_media_screen_file((string) $file['tmp_name'], 'banner')
            : ['pass' => true, 'flagged' => false, 'held' => false, 'reason' => '', 'provider' => 'none'];

        $provider = (string) ($screen['provider'] ?? 'none');
        $reason = (string) ($screen['reason'] ?? '');

        // Respect an active remote moderation API verdict. When unconfigured/local,
        // run our lightweight local NSFW safety filter so clean banners auto-approve
        // immediately instead of always being held in unscreened_hold.
        if ($provider === 'remote') {
            $held = function_exists('hw_media_screen_failed') && hw_media_screen_failed($screen);
        } elseif ($reason === 'invalid_image' || $reason === 'too_small') {
            return ['ok' => false, 'error' => __('Banner image failed validation.', 'default')];
        } else {
            $local_check = hw_profile_banner_local_nsfw_check((string) $file['tmp_name'], (string) $file['name'], $mime);
            if (!empty($local_check['flagged'])) {
                $screen = [
                    'pass' => false,
                    'flagged' => true,
                    'held' => true,
                    'reason' => (string) ($local_check['reason'] ?? 'local_safety'),
                    'provider' => 'local_banner_safety',
                    'context' => 'banner',
                ];
                $held = true;
            } else {
                $screen = [
                    'pass' => true,
                    'flagged' => false,
                    'held' => false,
                    'reason' => '',
                    'provider' => 'local_banner_safety',
                    'context' => 'banner',
                ];
                $held = false;
            }
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment_id = media_handle_upload('banner', 0);
        if (is_wp_error($attachment_id)) {
            return ['ok' => false, 'error' => $attachment_id->get_error_message()];
        }

        if ($held) {
            $uid = get_current_user_id();
            if (function_exists('hw_moderation_hold_attachment')) {
                hw_moderation_hold_attachment((int) $attachment_id, (string) ($screen['reason'] ?? ''));
            }
            if (function_exists('hw_moderation_enqueue_screening')) {
                $thumb = wp_get_attachment_image_url((int) $attachment_id, 'medium');
                hw_moderation_enqueue_screening('banner', 'attachment:' . (int) $attachment_id, $uid, $screen, [
                    'title' => __('Profile banner', 'default'),
                    'thumb' => $thumb ? (string) $thumb : '',
                ], ['attachment_id' => (int) $attachment_id]);
            }
            return [
                'ok' => false,
                'approved' => false,
                'held' => true,
                'attachment_id' => (int) $attachment_id,
                'error' => __('Banner was flagged by our safety filter and held for moderator review.', 'default'),
            ];
        }

        // Re-encode approved banner to strip EXIF and embedded payloads.
        $attached_path = get_attached_file((int) $attachment_id);
        if (is_string($attached_path) && $attached_path !== '') {
            hw_profile_banner_strip_and_reencode($attached_path, $mime);
        }

        $url = wp_get_attachment_image_url((int) $attachment_id, 'large');
        if (!$url) {
            $url = wp_get_attachment_url((int) $attachment_id);
        }

        return [
            'ok' => true,
            'approved' => true,
            'held' => false,
            'attachment_id' => (int) $attachment_id,
            'url' => $url ? (string) $url : '',
            'message' => __('Banner approved and applied.', 'default'),
        ];
    }
}

if (!function_exists('hw_profile_render_banner_customize_fieldset')) {
    /**
     * @param array<string,mixed> $config From hw_profile_banner_config_get()
     */
    function hw_profile_render_banner_customize_fieldset(array $config) {
        $presets = hw_profile_banner_presets();
        $source = (string) ($config['source'] ?? 'none');
        if ($source === 'legacy') {
            $source = 'upload';
        }
        $active_preset = (string) ($config['preset'] ?? '');
        $preview_preset = $source === 'preset' ? $active_preset : 'walnut';
        $upload_url = '';
        if ($source === 'upload') {
            $upload_url = hw_profile_banner_attachment_url(get_current_user_id());
            if ($upload_url === '' && !empty($config['legacy_url'])) {
                $upload_url = (string) $config['legacy_url'];
            }
        }
        $preview_url = '';
        if ($source === 'preset' && isset($presets[$active_preset])) {
            $preview_url = (string) $presets[$active_preset]['url'];
        } elseif ($source === 'upload' && $upload_url !== '') {
            $preview_url = $upload_url;
        }
        ?>
        <fieldset class="hw-profile__banner-fieldset" data-hw-profile-banner-customize>
            <legend><?php esc_html_e('Profile banner', 'default'); ?></legend>
            <p class="hw-profile__hint"><?php esc_html_e('Atmosphere behind your hero. Choose a preset or upload your own banner.', 'default'); ?></p>

            <input type="hidden" name="banner_source" value="<?php echo esc_attr($source === 'legacy' ? 'upload' : $source); ?>" data-hw-banner-source />
            <input type="hidden" name="banner_preset" value="<?php echo esc_attr($active_preset); ?>" data-hw-banner-preset />
            <input type="hidden" name="banner_attachment_id" value="<?php echo esc_attr((string) (int) ($config['attachment_id'] ?? 0)); ?>" data-hw-banner-attachment-id />

            <div class="hw-profile__banner-preview" data-hw-banner-preview data-banner-preset="<?php echo esc_attr($preview_preset); ?>"<?php echo $preview_url === '' ? ' hidden' : ''; ?>>
                <div class="hw-profile__banner-preview-frame">
                    <img src="<?php echo $preview_url !== '' ? esc_url($preview_url) : ''; ?>" alt="" data-hw-banner-preview-img />
                    <svg class="hw-profile__banner-herringbone" viewBox="0 0 96 48" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                        <defs><pattern id="hw-profile-banner-preview-pattern" width="48" height="48" patternUnits="userSpaceOnUse"><path d="M0 24h24V0h24M24 48V24h24" fill="none" stroke="currentColor" stroke-width="2" /></pattern></defs>
                        <rect width="100%" height="100%" fill="url(#hw-profile-banner-preview-pattern)" />
                    </svg>
                </div>
            </div>

            <div class="hw-profile__banner-presets" role="group" aria-label="<?php esc_attr_e('Banner options', 'default'); ?>">
                <button type="button" class="hw-profile__banner-preset<?php echo $source === 'none' ? ' is-active' : ''; ?>" data-hw-banner-pick="none" aria-pressed="<?php echo $source === 'none' ? 'true' : 'false'; ?>">
                    <span class="hw-profile__banner-preset-swatch hw-profile__banner-preset-swatch--none"></span>
                    <span class="hw-profile__banner-preset-label"><?php esc_html_e('Canvas only', 'default'); ?></span>
                </button>
                <?php foreach ($presets as $key => $preset) : ?>
                    <?php $preset_active = $source === 'preset' && $active_preset === $key; ?>
                    <button type="button" class="hw-profile__banner-preset<?php echo $preset_active ? ' is-active' : ''; ?>" data-hw-banner-pick="preset" data-hw-banner-preset-key="<?php echo esc_attr($key); ?>" data-hw-banner-preset-url="<?php echo esc_url($preset['url']); ?>" aria-pressed="<?php echo $preset_active ? 'true' : 'false'; ?>">
                        <span class="hw-profile__banner-preset-swatch hw-profile__banner-preset-swatch--<?php echo esc_attr($key); ?>">
                            <?php if ($key === 'herringbone') : ?>
                                <svg class="hw-profile__banner-herringbone" viewBox="0 0 96 48" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                                    <defs><pattern id="hw-profile-banner-swatch-pattern" width="48" height="48" patternUnits="userSpaceOnUse"><path d="M0 24h24V0h24M24 48V24h24" fill="none" stroke="currentColor" stroke-width="2" /></pattern></defs>
                                    <rect width="100%" height="100%" fill="url(#hw-profile-banner-swatch-pattern)" />
                                </svg>
                            <?php endif; ?>
                        </span>
                        <span class="hw-profile__banner-preset-label"><?php echo esc_html($preset['label']); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <label class="hw-profile__banner-focal">
                <span><?php esc_html_e('Image focal point', 'default'); ?></span>
                <input type="range" name="banner_focal_y" min="0" max="100" step="1" value="<?php echo esc_attr((string) (int) ($config['focal_y'] ?? 40)); ?>" data-hw-banner-focal />
                <span data-hw-banner-focal-label><?php echo esc_html(sprintf(__('%d%% from top', 'default'), (int) ($config['focal_y'] ?? 40))); ?></span>
            </label>

            <fieldset class="hw-profile__banner-veil">
                <legend><?php esc_html_e('Readability veil', 'default'); ?></legend>
                <?php foreach (hw_profile_banner_veil_options() as $veil_key => $veil_label) : ?>
                    <label class="hw-profile__banner-veil-opt">
                        <input type="radio" name="banner_veil" value="<?php echo esc_attr($veil_key); ?>" data-hw-banner-veil <?php checked((string) ($config['veil'] ?? 'medium'), $veil_key); ?> />
                        <span><?php echo esc_html($veil_label); ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>

            <div class="hw-profile__banner-upload" data-hw-profile-banner-upload>
                <input type="file" class="hw-profile__banner-file" data-hw-banner-file accept="image/jpeg,image/png,image/webp" hidden />
                <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-banner-upload-pick><?php esc_html_e('Upload custom banner', 'default'); ?></button>
                <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-banner-upload-remove<?php echo ($source === 'upload' && $upload_url !== '') ? '' : ' hidden'; ?>><?php esc_html_e('Remove upload', 'default'); ?></button>
                <p class="hw-profile__hint"><?php esc_html_e('JPG, PNG, or WebP · 3MB max · at least 900×280px', 'default'); ?></p>
                <p class="hw-profile__hint hw-profile__banner-msg" data-hw-banner-msg hidden></p>
            </div>

        </fieldset>
        <?php
    }
}
