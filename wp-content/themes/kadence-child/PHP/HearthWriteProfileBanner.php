<?php
/**
 * Profile cinema banner — presets, upload, focal point, veil strength.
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
     * Curated Hearth Wash banner plates (theme assets).
     *
     * @return array<string,array{label:string,url:string}>
     */
    function hw_profile_banner_presets() {
        $candidates = [
            'rain-window' => [
                'label' => __('Rainy window', 'default'),
                'path' => 'assets/communities/hw-room-wash-rain-window.webp',
            ],
            'hearth-study' => [
                'label' => __('Lantern study', 'default'),
                'path' => 'assets/communities/hw-room-wash-hearth-study.webp',
            ],
            'cafe-corner' => [
                'label' => __('Café corner', 'default'),
                'path' => 'assets/communities/hw-room-wash-cafe-corner.webp',
            ],
            'garden-dusk' => [
                'label' => __('Garden dusk', 'default'),
                'path' => 'assets/communities/hw-room-wash-garden-dusk.webp',
            ],
            'night-desk' => [
                'label' => __('Night desk', 'default'),
                'path' => 'assets/communities/hw-room-wash-night-desk.webp',
            ],
            'shelf-glow' => [
                'label' => __('Shelf glow', 'default'),
                'path' => 'assets/communities/hw-room-wash-shelf-glow.webp',
            ],
            'hearth-hero' => [
                'label' => __('Hearth glow', 'default'),
                'path' => 'assets/backgrounds/hw-hearth-wash-hero-v15.png',
            ],
            'communities-hero' => [
                'label' => __('Commons wash', 'default'),
                'path' => 'assets/communities/hw-communities-hero-wash.webp',
            ],
        ];

        $out = [];
        foreach ($candidates as $key => $row) {
            $url = hw_profile_banner_asset_url($row['path']);
            if ($url === '') {
                continue;
            }
            $out[$key] = [
                'label' => (string) $row['label'],
                'url' => $url,
            ];
        }
        return $out;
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
     * @return array{url:string,focal_y:int,veil:string,has_media:bool,source:string}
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

        if ($url === '' && function_exists('hw_profile_default_banner_url')) {
            $url = (string) hw_profile_default_banner_url('reader');
        }

        return [
            'url' => $url,
            'focal_y' => (int) $config['focal_y'],
            'veil' => (string) $config['veil'],
            'has_media' => $url !== '',
            'source' => (string) $config['source'],
        ];
    }
}

if (!function_exists('hw_profile_banner_hero_attrs')) {
    /**
     * @return array{class:string,style:string,data:array<string,string>}
     */
    function hw_profile_banner_hero_attrs($user_id, $mode = 'reader') {
        $banner = hw_profile_banner_resolve($user_id, $mode);
        $class = 'hw-profile__hero hw-profile__hero--cinema';
        if ($banner['has_media']) {
            $class .= ' has-media';
        }
        $class .= ' hw-profile__hero--veil-' . sanitize_html_class($banner['veil']);

        $style_parts = [
            '--hw-banner-focal:' . (int) $banner['focal_y'] . '%',
        ];
        if ($banner['url'] !== '') {
            /* Image lives on ::before (masked) — not on the hero itself, so the fade can dissolve. */
            $style_parts[] = '--hw-banner-image:url(' . esc_url($banner['url']) . ')';
        }

        return [
            'class' => $class,
            'style' => implode(';', $style_parts),
            'data' => [
                'hw-profile-hero' => '1',
                'banner-veil' => $banner['veil'],
                'banner-focal' => (string) (int) $banner['focal_y'],
            ],
        ];
    }
}

if (!function_exists('hw_profile_handle_banner_upload')) {
    /**
     * @return array{ok:bool,attachment_id?:int,url?:string,error?:string}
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
        if ((int) ($file['size'] ?? 0) > $max_bytes) {
            return ['ok' => false, 'error' => __('Banner must be 3MB or smaller.', 'default')];
        }

        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if (!in_array($mime, $allowed, true)) {
            return ['ok' => false, 'error' => __('Banner must be JPG, PNG, or WebP.', 'default')];
        }

        $size = @getimagesize($file['tmp_name']);
        if (is_array($size)) {
            $width = (int) ($size[0] ?? 0);
            $height = (int) ($size[1] ?? 0);
            if ($width < 900 || $height < 280) {
                return ['ok' => false, 'error' => __('Banner should be at least 900×280 pixels.', 'default')];
            }
        }

        $screen = function_exists('hw_media_screen_file')
            ? hw_media_screen_file((string) $file['tmp_name'], 'banner')
            : ['pass' => true, 'flagged' => false, 'held' => false, 'reason' => '', 'provider' => 'none'];
        $held = function_exists('hw_media_screen_failed') && hw_media_screen_failed($screen);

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
                'held' => true,
                'attachment_id' => (int) $attachment_id,
                'error' => __('Banner held for platform review and was not applied.', 'default'),
            ];
        }

        $url = wp_get_attachment_image_url((int) $attachment_id, 'large');
        if (!$url) {
            $url = wp_get_attachment_url((int) $attachment_id);
        }

        return [
            'ok' => true,
            'attachment_id' => (int) $attachment_id,
            'url' => $url ? (string) $url : '',
        ];
    }
}

if (!function_exists('hw_profile_render_banner_customize_fieldset')) {
    /**
     * @param array<string,mixed> $config From hw_profile_banner_config_get()
     */
    function hw_profile_render_banner_customize_fieldset(array $config) {
        $presets = hw_profile_banner_presets();
        $veils = hw_profile_banner_veil_options();
        $source = (string) ($config['source'] ?? 'none');
        if ($source === 'legacy') {
            $source = 'upload';
        }
        $active_preset = (string) ($config['preset'] ?? '');
        $focal_y = (int) ($config['focal_y'] ?? 40);
        $veil = (string) ($config['veil'] ?? 'medium');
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
            <p class="hw-profile__hint"><?php esc_html_e('Atmosphere behind your hero. Presets use Hearth Wash art from the theme.', 'default'); ?></p>

            <input type="hidden" name="banner_source" value="<?php echo esc_attr($source === 'legacy' ? 'upload' : $source); ?>" data-hw-banner-source />
            <input type="hidden" name="banner_preset" value="<?php echo esc_attr($active_preset); ?>" data-hw-banner-preset />
            <input type="hidden" name="banner_attachment_id" value="<?php echo esc_attr((string) (int) ($config['attachment_id'] ?? 0)); ?>" data-hw-banner-attachment-id />

            <div class="hw-profile__banner-preview" data-hw-banner-preview<?php echo $preview_url === '' ? ' hidden' : ''; ?>>
                <div class="hw-profile__banner-preview-frame">
                    <img src="<?php echo $preview_url !== '' ? esc_url($preview_url) : ''; ?>" alt="" data-hw-banner-preview-img />
                    <span class="hw-profile__banner-preview-veil" data-hw-banner-preview-veil aria-hidden="true"></span>
                </div>
            </div>

            <div class="hw-profile__banner-presets" role="listbox" aria-label="<?php esc_attr_e('Banner presets', 'default'); ?>">
                <button type="button" class="hw-profile__banner-preset<?php echo $source === 'none' ? ' is-active' : ''; ?>" data-hw-banner-pick="none" aria-pressed="<?php echo $source === 'none' ? 'true' : 'false'; ?>">
                    <span class="hw-profile__banner-preset-swatch hw-profile__banner-preset-swatch--none"><?php esc_html_e('None', 'default'); ?></span>
                    <span class="hw-profile__banner-preset-label"><?php esc_html_e('Canvas only', 'default'); ?></span>
                </button>
                <?php foreach ($presets as $key => $preset) : ?>
                    <button type="button" class="hw-profile__banner-preset<?php echo ($source === 'preset' && $active_preset === $key) ? ' is-active' : ''; ?>" data-hw-banner-pick="preset" data-hw-banner-preset-key="<?php echo esc_attr($key); ?>" data-hw-banner-preset-url="<?php echo esc_url($preset['url']); ?>" aria-pressed="<?php echo ($source === 'preset' && $active_preset === $key) ? 'true' : 'false'; ?>">
                        <span class="hw-profile__banner-preset-swatch" style="background-image:url(<?php echo esc_url($preset['url']); ?>)"></span>
                        <span class="hw-profile__banner-preset-label"><?php echo esc_html($preset['label']); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="hw-profile__banner-upload" data-hw-profile-banner-upload>
                <input type="file" class="hw-profile__banner-file" data-hw-banner-file accept="image/jpeg,image/png,image/webp" hidden />
                <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-banner-upload-pick><?php esc_html_e('Upload custom banner', 'default'); ?></button>
                <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-banner-upload-remove<?php echo ($source === 'upload' && $upload_url !== '') ? '' : ' hidden'; ?>><?php esc_html_e('Remove upload', 'default'); ?></button>
                <p class="hw-profile__hint"><?php esc_html_e('JPG, PNG, or WebP · 3MB max · at least 900×280px', 'default'); ?></p>
                <p class="hw-profile__hint hw-profile__banner-msg" data-hw-banner-msg hidden></p>
            </div>

            <label class="hw-profile__field hw-profile__field--range">
                <?php esc_html_e('Focal point (vertical)', 'default'); ?>
                <input type="range" name="banner_focal_y" min="0" max="100" step="1" value="<?php echo esc_attr((string) $focal_y); ?>" data-hw-banner-focal />
                <span class="hw-profile__hint" data-hw-banner-focal-label><?php echo esc_html(sprintf(/* translators: %d: vertical percent */ __('%d%% from top', 'default'), $focal_y)); ?></span>
            </label>

            <fieldset class="hw-profile__banner-veil">
                <legend><?php esc_html_e('Readability veil', 'default'); ?></legend>
                <?php foreach ($veils as $key => $label) : ?>
                    <label class="hw-profile__banner-veil-opt">
                        <input type="radio" name="banner_veil" value="<?php echo esc_attr($key); ?>" <?php checked($veil, $key); ?> data-hw-banner-veil />
                        <?php echo esc_html($label); ?>
                    </label>
                <?php endforeach; ?>
            </fieldset>
        </fieldset>
        <?php
    }
}
