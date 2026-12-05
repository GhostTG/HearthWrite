<?php
/**
 * Author Dashboard — story cover resolution (single source of truth).
 *
 * Rejects covers when _hw_placeholder_cover is set, the attachment is a Project
 * Gutenberg auto geometric cover (hw_attachment_is_pg_auto_cover), or the URL is empty
 * / via.placeholder.com. Does not reject by generic-looking filenames alone.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_story_cover_is_explicit_placeholder')) {
    function hw_ad_story_cover_is_explicit_placeholder($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return false;
        }
        if (get_post_meta($story_id, '_hw_placeholder_cover', true)) {
            return true;
        }
        $thumb_id = (int) get_post_thumbnail_id($story_id);
        if ($thumb_id > 0 && get_post_meta($thumb_id, '_hw_placeholder_cover', true)) {
            return true;
        }
        if ($thumb_id > 0 && function_exists('hw_attachment_is_pg_auto_cover') && hw_attachment_is_pg_auto_cover($thumb_id)) {
            return true;
        }
        return (bool) apply_filters('hw_ad_story_cover_is_explicit_placeholder', false, $story_id);
    }
}

if (!function_exists('hw_ad_attachment_is_explicit_placeholder')) {
    function hw_ad_attachment_is_explicit_placeholder($attachment_id) {
        $attachment_id = absint($attachment_id);
        if ($attachment_id <= 0) {
            return false;
        }
        if (get_post_meta($attachment_id, '_hw_placeholder_cover', true)) {
            return true;
        }
        if (function_exists('hw_attachment_is_pg_auto_cover') && hw_attachment_is_pg_auto_cover($attachment_id)) {
            return true;
        }
        $url = strtolower((string) wp_get_attachment_url($attachment_id));
        return $url !== '' && strpos($url, 'via.placeholder.com') !== false;
    }
}

if (!function_exists('hw_ad_get_story_cover_from_content')) {
    function hw_ad_get_story_cover_from_content($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return 0;
        }

        $content = (string) get_post_field('post_content', $story_id);
        if ($content === '') {
            return 0;
        }

        if (preg_match('/wp-image-(\d+)/', $content, $matches)) {
            $attachment_id = (int) ($matches[1] ?? 0);
            if ($attachment_id > 0 && wp_attachment_is_image($attachment_id) && !hw_ad_attachment_is_explicit_placeholder($attachment_id)) {
                return $attachment_id;
            }
        }

        if (preg_match('/\[gallery[^\]]*ids="([^"]+)"/', $content, $matches)) {
            foreach (array_map('intval', explode(',', (string) ($matches[1] ?? ''))) as $attachment_id) {
                if ($attachment_id > 0 && wp_attachment_is_image($attachment_id) && !hw_ad_attachment_is_explicit_placeholder($attachment_id)) {
                    return $attachment_id;
                }
            }
        }

        return 0;
    }
}

if (!function_exists('hw_ad_get_story_cover_from_meta_refs')) {
    function hw_ad_get_story_cover_from_meta_refs($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return 0;
        }

        foreach (get_post_meta($story_id) as $key => $vals) {
            if (strpos((string) $key, '_thumbnail') === 0) {
                continue;
            }
            if (!preg_match('/(^|_)(cover|cover_image|cover_art|thumb|thumbnail|poster|banner|hero_image|book_cover)($|_)/i', (string) $key)) {
                continue;
            }
            foreach ((array) $vals as $val) {
                $attachment_id = 0;
                if (is_numeric($val)) {
                    $attachment_id = (int) $val;
                } elseif (is_string($val) && preg_match('~^https?://~i', $val)) {
                    $attachment_id = (int) attachment_url_to_postid($val);
                } elseif (is_array($val)) {
                    if (!empty($val['ID'])) {
                        $attachment_id = (int) $val['ID'];
                    } elseif (!empty($val['id'])) {
                        $attachment_id = (int) $val['id'];
                    } elseif (!empty($val['attachment_id'])) {
                        $attachment_id = (int) $val['attachment_id'];
                    } elseif (!empty($val['guid'])) {
                        $attachment_id = (int) attachment_url_to_postid((string) $val['guid']);
                    } elseif (!empty($val['url'])) {
                        $attachment_id = (int) attachment_url_to_postid((string) $val['url']);
                    }
                }
                if ($attachment_id > 0 && get_post_type($attachment_id) === 'attachment' && wp_attachment_is_image($attachment_id) && !hw_ad_attachment_is_explicit_placeholder($attachment_id)) {
                    return $attachment_id;
                }
            }
        }

        if (function_exists('pods')) {
            $pod = pods('story', $story_id);
            if ($pod && $pod->exists()) {
                foreach ($pod->fields() as $name => $def) {
                    if (
                        !preg_match('/(^|_)(cover|cover_image|cover_art|thumb|thumbnail|poster|banner|hero_image|book_cover)($|_)/i', (string) $name)
                        || (string) $name === '_thumbnail_id'
                    ) {
                        continue;
                    }
                    $value = $pod->field((string) $name);
                    if (is_array($value) && !empty($value['ID'])) {
                        $attachment_id = (int) $value['ID'];
                    } elseif (is_array($value) && !empty($value['id'])) {
                        $attachment_id = (int) $value['id'];
                    } elseif (is_array($value) && !empty($value['attachment_id'])) {
                        $attachment_id = (int) $value['attachment_id'];
                    } elseif (is_array($value) && !empty($value['guid'])) {
                        $attachment_id = (int) attachment_url_to_postid((string) $value['guid']);
                    } elseif (is_array($value) && !empty($value['url'])) {
                        $attachment_id = (int) attachment_url_to_postid((string) $value['url']);
                    } elseif (is_numeric($value)) {
                        $attachment_id = (int) $value;
                    } elseif (is_string($value) && preg_match('~^https?://~i', $value)) {
                        $attachment_id = (int) attachment_url_to_postid($value);
                    } else {
                        continue;
                    }
                    if ($attachment_id > 0 && wp_attachment_is_image($attachment_id) && !hw_ad_attachment_is_explicit_placeholder($attachment_id)) {
                        return $attachment_id;
                    }
                }
            }
        }

        return 0;
    }
}

if (!function_exists('hw_ad_resolve_story_cover')) {
    /**
     * @return array{attachment_id:int,url:string,source:string,rejection_reason:string}
     */
    function hw_ad_resolve_story_cover($story_id) {
        $story_id = absint($story_id);
        $empty = [
            'attachment_id' => 0,
            'url' => '',
            'source' => '',
            'rejection_reason' => 'invalid_story',
        ];
        if ($story_id <= 0) {
            return $empty;
        }

        if (hw_ad_story_cover_is_explicit_placeholder($story_id)) {
            $thumb_id = (int) get_post_thumbnail_id($story_id);
            if ($thumb_id > 0 && !hw_ad_attachment_is_explicit_placeholder($thumb_id)) {
                // Story flagged placeholder but featured is real — still use featured.
            } else {
                // Continue to fallbacks below.
            }
        }

        $thumb_id = (int) get_post_thumbnail_id($story_id);
        $candidates = [];

        foreach (
            [
                'hw_ad_get_story_cover_from_meta_refs' => 'story_cover_meta',
            ] as $fn => $source
        ) {
            if (!function_exists($fn)) {
                continue;
            }
            $attachment_id = (int) call_user_func($fn, $story_id);
            if ($attachment_id > 0) {
                $candidates[] = ['id' => $attachment_id, 'source' => $source];
            }
        }

        // Priority 2: featured image directly assigned to this story post.
        if ($thumb_id > 0 && !hw_ad_attachment_is_explicit_placeholder($thumb_id)) {
            $candidates[] = ['id' => $thumb_id, 'source' => 'featured_image'];
        }

        foreach ($candidates as $candidate) {
            $attachment_id = (int) ($candidate['id'] ?? 0);
            if ($attachment_id <= 0) {
                continue;
            }
            foreach (['large', 'medium_large', 'medium', 'full'] as $size) {
                $src = wp_get_attachment_image_src($attachment_id, $size);
                if (is_array($src) && !empty($src[0])) {
                    return [
                        'attachment_id' => $attachment_id,
                        'url' => (string) $src[0],
                        'source' => (string) ($candidate['source'] ?? ''),
                        'rejection_reason' => '',
                    ];
                }
            }
            $url = wp_get_attachment_url($attachment_id);
            if (is_string($url) && $url !== '') {
                return [
                    'attachment_id' => $attachment_id,
                    'url' => $url,
                    'source' => (string) ($candidate['source'] ?? ''),
                    'rejection_reason' => '',
                ];
            }
        }

        // Priority 3: existing story cover helper/fallback route.
        foreach (['large', 'medium_large', 'medium', 'full'] as $size) {
            $url = get_the_post_thumbnail_url($story_id, $size);
            if (is_string($url) && $url !== '' && !hw_ad_story_cover_is_explicit_placeholder($story_id)) {
                return [
                    'attachment_id' => $thumb_id,
                    'url' => $url,
                    'source' => 'existing_story_helper',
                    'rejection_reason' => '',
                ];
            }
        }

        return [
            'attachment_id' => 0,
            'url' => '',
            'source' => '',
            'rejection_reason' => 'no_cover_found',
        ];
    }
}

if (!function_exists('hw_ad_get_story_cover_attachment_id')) {
    function hw_ad_get_story_cover_attachment_id($story_id) {
        $resolved = hw_ad_resolve_story_cover($story_id);
        return (int) ($resolved['attachment_id'] ?? 0);
    }
}

if (!function_exists('hw_ad_get_story_cover_url')) {
    function hw_ad_get_story_cover_url($story_id) {
        $resolved = hw_ad_resolve_story_cover($story_id);
        $url = (string) ($resolved['url'] ?? '');
        if ($url !== '') {
            return $url;
        }
        return (string) apply_filters('hw_ad_get_story_cover_url', '', $story_id);
    }
}

if (!function_exists('hw_ad_story_has_cover_art')) {
    function hw_ad_story_has_cover_art($story_id, $cover_url = null) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return false;
        }
        if ($cover_url === null) {
            $cover_url = hw_ad_get_story_cover_url($story_id);
        }
        return trim((string) $cover_url) !== '';
    }
}

if (!function_exists('hw_ad_story_cover_is_known_platform_asset')) {
    /** @deprecated Use hw_ad_story_cover_is_explicit_placeholder(). */
    function hw_ad_story_cover_is_known_platform_asset($story_id) {
        return hw_ad_story_cover_is_explicit_placeholder($story_id);
    }
}

if (!function_exists('hw_ad_attachment_is_known_platform_asset')) {
    /** @deprecated Use hw_ad_attachment_is_explicit_placeholder(). */
    function hw_ad_attachment_is_known_platform_asset($attachment_id) {
        return hw_ad_attachment_is_explicit_placeholder($attachment_id);
    }
}

if (!function_exists('hw_ad_log_story_cover_debug')) {
    function hw_ad_log_story_cover_debug($story_id, $context = 'dashboard') {
        if (!defined('HW_COVER_DEBUG') || !HW_COVER_DEBUG) {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }
        $story_id = absint($story_id);
        $thumb_id = (int) get_post_thumbnail_id($story_id);
        $featured_url = $thumb_id > 0 ? (string) wp_get_attachment_url($thumb_id) : '';
        $meta_cover_keys = [];
        foreach ((array) get_post_meta($story_id) as $key => $vals) {
            if (!preg_match('/cover|image|thumb|banner|poster|art/i', (string) $key)) {
                continue;
            }
            $meta_cover_keys[] = (string) $key . '=' . wp_json_encode(array_values((array) $vals));
        }
        $meta_cover_text = !empty($meta_cover_keys) ? implode('; ', $meta_cover_keys) : '(none)';

        $pods_cover = '';
        if (function_exists('pods')) {
            $pod = pods('story', $story_id);
            if ($pod && $pod->exists()) {
                $pods_thumb = $pod->field('_thumbnail_id');
                if (is_array($pods_thumb) && !empty($pods_thumb['guid'])) {
                    $pods_cover = (string) $pods_thumb['guid'];
                } elseif (is_numeric($pods_thumb)) {
                    $pods_cover = (string) wp_get_attachment_url((int) $pods_thumb);
                }
                foreach ($pod->fields() as $name => $def) {
                    if (!preg_match('/(^|_)(cover|cover_image|cover_art|thumb|thumbnail|poster|banner|hero_image|book_cover)($|_)/i', (string) $name)) {
                        continue;
                    }
                    $value = $pod->field((string) $name);
                    if ($value !== null && $value !== '' && $value !== []) {
                        $pods_cover .= ' | ' . $name . '=' . wp_json_encode($value);
                    }
                }
            }
        }
        $resolved = hw_ad_resolve_story_cover($story_id);
        error_log(sprintf(
            '[HW Story Cover] context=%s story_id=%d title=%s cover_meta_keys=%s pods_cover=%s featured_id=%d featured_url=%s final_cover_id=%d final_source=%s final_url=%s fallback_reason=%s',
            sanitize_key($context),
            $story_id,
            get_the_title($story_id),
            $meta_cover_text,
            $pods_cover !== '' ? $pods_cover : '(empty)',
            $thumb_id,
            $featured_url !== '' ? $featured_url : '(empty)',
            (int) ($resolved['attachment_id'] ?? 0),
            (string) ($resolved['source'] ?? ''),
            ($resolved['url'] ?? '') !== '' ? $resolved['url'] : '(empty)',
            (string) ($resolved['rejection_reason'] ?? 'ok')
        ));
    }
}
