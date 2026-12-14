<?php
/**
 * Sitewide profile helpers — URLs, avatars, nav progression titles.
 * The RPG profile page (shortcode, enqueue, AJAX) lives in HearthWriteProfile.php
 * and is lazy-loaded from functions.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_home_url')) {
    function hw_profile_home_url($args = []) {
        $base = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('profile', '/profile/')
            : home_url('/profile/');
        $args = (array) $args;
        return $args ? add_query_arg($args, $base) : $base;
    }
}

if (!function_exists('hw_profile_url_for_user')) {
    function hw_profile_url_for_user($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return hw_profile_home_url();
        }
        // Never use the `author` query arg: WP treats it as an author-archive
        // var, and hw_security_block_author_enum() 301s those requests home.
        return hw_profile_home_url(['user' => $user_id]);
    }
}

if (!function_exists('hw_profile_resolve_user_id')) {
    /**
     * Resolve a target user ID from shortcode/query args, defaulting to the
     * current user. Prefers `?user=`, then `?author=` (by slug), then self.
     *
     * @param array<string, mixed> $atts
     * @return int
     */
    function hw_profile_resolve_user_id($atts = []) {
        $atts = (array) $atts;
        $uid = isset($atts['user']) ? absint($atts['user']) : 0;
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query param
        if ($uid <= 0 && isset($_GET['user'])) {
            $uid = absint($_GET['user']);
        }
        if ($uid <= 0 && isset($_GET['author'])) {
            $by = get_user_by('slug', sanitize_title(wp_unslash((string) $_GET['author'])));
            if ($by) {
                $uid = (int) $by->ID;
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ($uid <= 0) {
            $uid = get_current_user_id();
        }
        return $uid;
    }
}

if (!function_exists('hw_profile_get_bio')) {
    /**
     * @param int $user_id
     * @return string
     */
    function hw_profile_get_bio($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return '';
        }
        return trim((string) get_user_meta($user_id, 'hw_profile_bio', true));
    }
}

if (!function_exists('hw_profile_is_page')) {
    function hw_profile_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        return $post->post_name === 'profile' || has_shortcode((string) $post->post_content, 'hearthwrite_profile');
    }
}

if (!function_exists('hw_profile_icon')) {
    function hw_profile_icon($name) {
        if (function_exists('hw_icon')) {
            return hw_icon($name, 'hw-profile__icon');
        }
        return '';
    }
}

if (!function_exists('hw_profile_can_author_display')) {
    /**
     * Whether this user has enough author signal to default to author mode.
     */
    function hw_profile_can_author_display($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        $published = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        if (!empty($published)) {
            return true;
        }
        $xp = (int) get_user_meta($user_id, 'hw_author_xp', true);
        return $xp > 0;
    }
}

if (!function_exists('hw_profile_display_mode_get')) {
    /**
     * Preferred public display: reader | author.
     * Users may switch freely; default follows author signal.
     */
    function hw_profile_display_mode_get($user_id) {
        $user_id = absint($user_id);
        $stored = sanitize_key((string) get_user_meta($user_id, 'hw_profile_display_mode', true));
        if ($stored === 'reader' || $stored === 'author') {
            return $stored;
        }
        return hw_profile_can_author_display($user_id) ? 'author' : 'reader';
    }
}

if (!function_exists('hw_profile_avatar_attachment_id')) {
    function hw_profile_avatar_attachment_id($user_id) {
        return max(0, (int) get_user_meta(absint($user_id), 'hw_profile_avatar_attachment_id', true));
    }
}

if (!function_exists('hw_profile_avatar_url')) {
    function hw_profile_avatar_url($user_id, $size = 96) {
        $attachment_id = hw_profile_avatar_attachment_id($user_id);
        if ($attachment_id <= 0) {
            return '';
        }
        $size = max(32, (int) $size);
        $url = wp_get_attachment_image_url($attachment_id, $size >= 256 ? 'medium' : 'thumbnail');
        if (!$url) {
            $url = wp_get_attachment_url($attachment_id);
        }
        return $url ? esc_url_raw((string) $url) : '';
    }
}

if (!function_exists('hw_profile_progression_title_track')) {
    function hw_profile_progression_title_track($user_id) {
        $user_id = absint($user_id);
        $source = sanitize_key((string) get_user_meta($user_id, 'hw_profile_progression_title_source', true));
        if ($source === 'reader' || $source === 'author') {
            return $source;
        }
        return hw_profile_display_mode_get($user_id) === 'author' ? 'author' : 'reader';
    }
}

if (!function_exists('hw_profile_progression_title_data')) {
    /**
     * @return array{name:string,slug:string,track:string}|null
     */
    function hw_profile_progression_title_data($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return null;
        }
        $show = (string) get_user_meta($user_id, 'hw_profile_show_progression_title', true);
        if ($show === '0') {
            return null;
        }

        $track = hw_profile_progression_title_track($user_id);
        if ($track === 'author' && function_exists('hw_author_milestones_tier_card')) {
            $tier = hw_author_milestones_tier_card($user_id);
        } elseif (function_exists('hw_reader_milestones_tier_card')) {
            $tier = hw_reader_milestones_tier_card($user_id);
            $track = 'reader';
        } else {
            return null;
        }

        $name = trim((string) ($tier['name'] ?? ''));
        $slug = sanitize_key((string) ($tier['slug'] ?? ''));
        if ($name === '' || $slug === '') {
            return null;
        }

        return [
            'name' => $name,
            'slug' => $slug,
            'track' => $track,
        ];
    }
}

if (!function_exists('hw_profile_render_progression_title')) {
    function hw_profile_render_progression_title($user_id, array $args = []) {
        $data = hw_profile_progression_title_data($user_id);
        if (!$data) {
            return '';
        }
        $class = 'hw-prog-title hw-prog-title--' . $data['slug'] . ' hw-prog-title--' . $data['track'];
        if (!empty($args['class'])) {
            $class .= ' ' . sanitize_html_class((string) $args['class']);
        }
        return sprintf(
            '<span class="%s" title="%s">%s</span>',
            esc_attr($class),
            esc_attr($data['name']),
            esc_html($data['name'])
        );
    }
}

if (!function_exists('hw_profile_filter_avatar_data')) {
    function hw_profile_filter_avatar_data($args, $id_or_email) {
        $user = null;
        if ($id_or_email instanceof WP_User) {
            $user = $id_or_email;
        } elseif (is_numeric($id_or_email)) {
            $user = get_user_by('id', (int) $id_or_email);
        } elseif (is_string($id_or_email) && is_email($id_or_email)) {
            $user = get_user_by('email', $id_or_email);
        }
        if (!$user instanceof WP_User) {
            return $args;
        }
        $url = hw_profile_avatar_url((int) $user->ID, (int) ($args['size'] ?? 96));
        if ($url === '') {
            return $args;
        }
        $args['url'] = $url;
        $args['found_avatar'] = true;
        return $args;
    }
}
add_filter('pre_get_avatar_data', 'hw_profile_filter_avatar_data', 10, 2);
