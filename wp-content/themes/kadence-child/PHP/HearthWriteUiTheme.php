<?php
/**
 * Sitewide UI theme packs — curated token remaps on html[data-hw-theme].
 * Separate from profile cosmetic hw_profile_theme / accent / frame.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ui_theme_default')) {
    function hw_ui_theme_default() {
        return 'ember';
    }
}

if (!function_exists('hw_ui_theme_catalog')) {
    /**
     * Allowlisted packs. Swatches are for the picker UI only.
     *
     * @return array<string,array{label:string,blurb:string,swatch:array{bg:string,accent:string,text:string}}>
     */
    function hw_ui_theme_catalog() {
        return [
            'ember' => [
                'label' => __('Ember', 'default'),
                'blurb' => __('Molded walnut clay hubs (Cormorant / Lora / DM Sans) with ember accents. Dark and light are clay token sets; packs remap the same keys.', 'default'),
                'swatch' => [
                    'bg' => '#f7f3ed',
                    'accent' => '#b85c3a',
                    'text' => '#211b16',
                ],
            ],
            'midnight' => [
                'label' => __('Midnight', 'default'),
                'blurb' => __('Black ink voids with steel-blue accents — not a blue wash. Includes a light twin.', 'default'),
                'swatch' => [
                    'bg' => '#08090b',
                    'accent' => '#6b9fef',
                    'text' => '#eef0f3',
                ],
            ],
            'parchment' => [
                'label' => __('Parchment', 'default'),
                'blurb' => __('Warm charcoal with brass accents on cream text. Includes a light twin.', 'default'),
                'swatch' => [
                    'bg' => '#0f0d0b',
                    'accent' => '#c4a574',
                    'text' => '#f2ebe1',
                ],
            ],
        ];
    }
}

if (!function_exists('hw_ui_theme_sanitize')) {
    function hw_ui_theme_sanitize($key) {
        $key = sanitize_key((string) $key);
        if ($key === 'cinder') {
            $key = 'ember';
        }
        $catalog = hw_ui_theme_catalog();
        return isset($catalog[$key]) ? $key : hw_ui_theme_default();
    }
}

if (!function_exists('hw_ui_theme_get')) {
    /**
     * Resolved theme for a user. Guests always get the default.
     */
    function hw_ui_theme_get($user_id = 0) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return hw_ui_theme_default();
        }
        $stored = get_user_meta($user_id, 'hw_ui_theme', true);
        return hw_ui_theme_sanitize($stored);
    }
}

if (!function_exists('hw_ui_theme_set')) {
    function hw_ui_theme_set($user_id, $key) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        $key = hw_ui_theme_sanitize($key);
        update_user_meta($user_id, 'hw_ui_theme', $key);
        return $key;
    }
}


if (!function_exists('hw_ui_scheme_default')) {
    /**
     * Default light/dark for a pack when the user has no stored scheme.
     */
    function hw_ui_scheme_default($theme = 'ember') {
        $theme = hw_ui_theme_sanitize($theme);
        return $theme === 'ember' ? 'light' : 'dark';
    }
}

if (!function_exists('hw_ui_scheme_sanitize')) {
    function hw_ui_scheme_sanitize($scheme) {
        $scheme = sanitize_key((string) $scheme);
        return in_array($scheme, ['light', 'dark'], true) ? $scheme : 'light';
    }
}

if (!function_exists('hw_ui_scheme_get')) {
        /**
     * Sitewide chrome is dark|light only (nav wnav switch). Theme packs
     * midnight/cinder → dark; parchment/ember-light → light for scheme defaults.
     */
    function hw_ui_scheme_get($user_id = 0, $theme = '') {
        $user_id = absint($user_id);
        $theme = $theme !== '' ? hw_ui_theme_sanitize($theme) : hw_ui_theme_default();
        if ($user_id <= 0) {
            return hw_ui_scheme_default($theme);
        }
        // Legacy: cinder meant ember dark.
        $stored_theme = sanitize_key((string) get_user_meta($user_id, 'hw_ui_theme', true));
        $stored = sanitize_key((string) get_user_meta($user_id, 'hw_ui_scheme', true));
        if ($stored === '' && $stored_theme === 'midnight') {
            return 'dark';
        }
        if ($stored === '' && in_array($stored_theme, ['parchment', 'ember-light'], true)) {
            return 'light';
        }
        if ($stored === '' && $stored_theme === 'cinder') {
            return 'dark';
        }
        if ($stored === '') {
            return hw_ui_scheme_default($theme);
        }
        return hw_ui_scheme_sanitize($stored);
    }
}

if (!function_exists('hw_ui_scheme_set')) {
    function hw_ui_scheme_set($user_id, $scheme) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        $scheme = hw_ui_scheme_sanitize($scheme);
        update_user_meta($user_id, 'hw_ui_scheme', $scheme);
        return $scheme;
    }
}

if (!function_exists('hw_ui_scheme_current')) {
    function hw_ui_scheme_current() {
        $theme = function_exists('hw_ui_theme_current') ? hw_ui_theme_current() : 'ember';
        if (is_user_logged_in()) {
            return hw_ui_scheme_get(get_current_user_id(), $theme);
        }
        $name = 'hw_ui_scheme_guest';
        if (isset($_COOKIE[$name])) {
            return hw_ui_scheme_sanitize((string) wp_unslash($_COOKIE[$name]));
        }
        // Legacy guest cookie: cinder meant dark ember.
        $guest_theme = function_exists('hw_ui_theme_guest_get') ? hw_ui_theme_guest_get() : '';
        if ($guest_theme === 'cinder') {
            return 'dark';
        }
        return hw_ui_scheme_default($theme);
    }
}

if (!function_exists('hw_ui_theme_guest_cookie')) {
    function hw_ui_theme_guest_cookie() {
        return 'hw_ui_theme_guest';
    }
}

if (!function_exists('hw_ui_theme_guest_get')) {
    /**
     * Homepage light/dark choice for guests. Ember or Cinder only.
     */
    function hw_ui_theme_guest_get() {
        $name = hw_ui_theme_guest_cookie();
        if (!isset($_COOKIE[$name])) {
            return '';
        }
        $key = sanitize_key((string) wp_unslash($_COOKIE[$name]));
        if ($key === 'cinder') {
            return 'ember';
        }
        return in_array($key, ['ember', 'midnight', 'parchment'], true) ? $key : '';
    }
}

if (!function_exists('hw_ui_theme_current')) {
    /**
     * Theme for the current request (logged-in user, guest cookie, optional QA override).
     */
    function hw_ui_theme_current() {
        $theme = hw_ui_theme_default();

        if (is_user_logged_in()) {
            $theme = hw_ui_theme_get(get_current_user_id());
        } else {
            $guest = hw_ui_theme_guest_get();
            if ($guest !== '') {
                $theme = $guest;
            }
        }

        // QA override: admins only, or any logged-in user when WP_DEBUG.
        if (isset($_GET['hw_theme'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $override = sanitize_key((string) wp_unslash($_GET['hw_theme'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $can_override = current_user_can('manage_options')
                || (is_user_logged_in() && defined('WP_DEBUG') && WP_DEBUG);
            if ($can_override) {
                $theme = hw_ui_theme_sanitize($override);
            }
        }

        return $theme;
    }
}

/**
 * Stamp html[data-hw-theme] before paint.
 */
add_filter('language_attributes', static function ($output) {
    if (is_admin()) {
        return $output;
    }
    $theme = function_exists('hw_ui_theme_current') ? hw_ui_theme_current() : 'ember';
    $scheme = function_exists('hw_ui_scheme_current') ? hw_ui_scheme_current() : 'light';
    $attr_theme = 'data-hw-theme="' . esc_attr($theme) . '"';
    $attr_scheme = 'data-hw-scheme="' . esc_attr($scheme) . '"';
    if (stripos($output, 'data-hw-theme=') !== false) {
        $output = preg_replace('/\s*data-hw-theme=(["\'])[^"\']*\1/', ' ' . $attr_theme, $output);
    } else {
        $output = trim($output) . ' ' . $attr_theme;
    }
    if (stripos($output, 'data-hw-scheme=') !== false) {
        $output = preg_replace('/\s*data-hw-scheme=(["\'])[^"\']*\1/', ' ' . $attr_scheme, $output);
    } else {
        $output = trim($output) . ' ' . $attr_scheme;
    }
    return $output;
}, 20);

/**
 * Paint ivory on hub canvases before stylesheets arrive.
 * Ember only — cinder/midnight/parchment stay free to go dark via theme packs.
 * Library, messages, notifications, story, and chapter are not ivory hubs.
 */
add_action('wp_head', static function () {
    if (is_admin()) {
        return;
    }
    $theme = function_exists('hw_ui_theme_current') ? hw_ui_theme_current() : 'ember';
    $scheme = function_exists('hw_ui_scheme_current') ? hw_ui_scheme_current() : 'light';
    if ($theme !== 'ember' || $scheme !== 'light') {
        return;
    }

    $ivory = false;
    if (function_exists('hw_homepage_react_shell_active') && hw_homepage_react_shell_active()) {
        $ivory = true;
    } elseif (function_exists('hw_explore_react_shell_active') && hw_explore_react_shell_active()) {
        $ivory = true;
    } elseif (function_exists('hw_collections_react_shell_active') && hw_collections_react_shell_active()) {
        $ivory = true;
    } else {
        $which = isset($GLOBALS['hw_social_react_shell']) ? (string) $GLOBALS['hw_social_react_shell'] : '';
        if ($which === 'communities' || $which === 'feed') {
            $ivory = true;
        }
    }
    if (!$ivory) {
        return;
    }

    echo "<style id=\"hw-ivory-hub-canvas\">html,body{background-color:#f7f3ed}</style>\n";
}, 0);

if (!function_exists('hw_ui_theme_save_apply')) {
    /**
     * Persist one theme-save body. The AJAX callback has already checked the nonce and login.
     *
     * Room off matches the previous payload: cinder folds to ember + dark, and
     * room_time is neither stored nor returned.
     * Room on stores cinder as typed with scheme dark (D1). A posted room_time
     * of auto|day|dusk|night is stored in hw_room_time, and the response includes
     * that key (D2). Invalid room_time is ignored.
     *
     * @param int                  $user_id
     * @param bool                 $room_on Whether this request has the Room on.
     * @param array<string, mixed> $body    Sanitized theme, scheme, and room_time fields.
     * @return array{theme:string,scheme:string,room_time?:string}
     */
    function hw_ui_theme_save_apply($user_id, $room_on, array $body = []) {
        $user_id = absint($user_id);
        $room_on = (bool) $room_on;
        $raw = sanitize_key((string) ($body['theme'] ?? ''));

        if ($raw === 'cinder' && !$room_on) {
            return [
                'theme' => (string) hw_ui_theme_set($user_id, 'ember'),
                'scheme' => (string) hw_ui_scheme_set($user_id, 'dark'),
            ];
        }

        if ($raw === 'cinder') {
            update_user_meta($user_id, 'hw_ui_theme', 'cinder');
            $saved = 'cinder';
            $scheme = hw_ui_scheme_set($user_id, 'dark');
        } else {
            $saved = $raw !== '' ? hw_ui_theme_set($user_id, $raw) : hw_ui_theme_get($user_id);
            if (!empty($body['has_scheme'])) {
                $scheme = hw_ui_scheme_set($user_id, sanitize_key((string) ($body['scheme'] ?? '')));
            } else {
                $scheme = hw_ui_scheme_get($user_id, $saved);
            }
        }

        if ($room_on) {
            $stored_theme = sanitize_key((string) get_user_meta($user_id, 'hw_ui_theme', true));
            if (in_array($stored_theme, ['ember', 'cinder', 'midnight', 'parchment'], true)) {
                $saved = $stored_theme;
            }
        }

        $payload = [
            'theme' => (string) $saved,
            'scheme' => (string) $scheme,
        ];
        if (!$room_on) {
            return $payload;
        }

        $room_time = sanitize_key((string) get_user_meta($user_id, 'hw_room_time', true));
        if (!in_array($room_time, ['auto', 'day', 'dusk', 'night'], true)) {
            $room_time = 'auto';
        }
        if (!empty($body['has_room_time'])) {
            $posted = sanitize_key((string) ($body['room_time'] ?? ''));
            if (function_exists('hw_room_time_token')) {
                $posted = hw_room_time_token($posted);
            } elseif (!in_array($posted, ['auto', 'day', 'dusk', 'night'], true)) {
                $posted = '';
            }
            if ($posted !== '') {
                update_user_meta($user_id, 'hw_room_time', $posted);
                $room_time = $posted;
            }
        }
        $payload['room_time'] = $room_time;
        return $payload;
    }
}

add_action('wp_ajax_hw_ui_theme_save', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $room_on = function_exists('hw_room_ui_enabled') && hw_room_ui_enabled();
    $body = [
        'theme' => isset($_POST['theme']) ? sanitize_key((string) wp_unslash($_POST['theme'])) : '',
        'has_scheme' => isset($_POST['scheme']),
        'scheme' => isset($_POST['scheme']) ? sanitize_key((string) wp_unslash($_POST['scheme'])) : '',
        'has_room_time' => isset($_POST['room_time']),
        'room_time' => isset($_POST['room_time']) ? sanitize_key((string) wp_unslash($_POST['room_time'])) : '',
    ];
    wp_send_json_success(hw_ui_theme_save_apply(get_current_user_id(), $room_on, $body));
});
