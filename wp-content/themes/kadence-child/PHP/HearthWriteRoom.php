<?php
/**
 * Room flag: one server-side answer for whether the Room is on.
 *
 * Flag off is a strict no-op. Nothing here prints, enqueues, or stamps
 * `<html>` / `<body>` unless hw_room_ui_enabled() is true for this request.
 *
 * Precedence when not in wp-admin (admin-ajax is allowed):
 *   1. ?hw_room=1|0, if QA is allowed
 *   2. HW_ROOM_UI constant, when defined
 *   3. current user's hw_room_beta meta, when set
 *   4. apply_filters('hw_room_ui_enabled', false)
 *
 * @package Hearthwrite
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_room_reset_request_cache')) {
    /**
     * Drop the per-request flag cache.
     *
     * hw_room_ui_enabled() caches its answer for the rest of the request.
     *
     * @return void
     */
    function hw_room_reset_request_cache() {
        unset($GLOBALS['hw_room_ui_enabled_cache'], $GLOBALS['hw_room_cormorant_600_latin_relative']);
    }
}

if (!function_exists('hw_room_parse_flag')) {
    /**
     * Parse a flag token.
     *
     * Recognized on: 1, true, yes, on. Off: 0, false, no, off.
     * An empty string is unset when $empty_is_unset is true, and off otherwise.
     *
     * @param mixed $value
     * @param bool  $empty_is_unset
     * @return bool|null Null when the value is not a decisive flag.
     */
    function hw_room_parse_flag($value, $empty_is_unset) {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            if ($value === 1) {
                return true;
            }
            if ($value === 0) {
                return false;
            }
            return null;
        }
        if (!is_string($value)) {
            return null;
        }
        $normalized = strtolower(trim($value));
        if ($normalized === '') {
            return $empty_is_unset ? null : false;
        }
        if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }
        return null;
    }
}

if (!function_exists('hw_room_constant_flag')) {
    /**
     * A defined environment constant as a decisive flag.
     *
     * @param string $name
     * @return bool|null Null when the constant is not defined.
     */
    function hw_room_constant_flag($name) {
        if (!is_string($name) || $name === '' || !defined($name)) {
            return null;
        }
        $parsed = hw_room_parse_flag(constant($name), false);
        if ($parsed !== null) {
            return $parsed;
        }
        return (bool) constant($name);
    }
}

if (!function_exists('hw_room_ui_qa_allowed')) {
    /**
     * Who may use ?hw_room=1|0 on this request.
     *
     * manage_options, any logged-in user when WP_DEBUG, or any visitor when
     * the local-only HW_ROOM_QA_ANY_VISITOR constant is true.
     *
     * @return bool
     */
    function hw_room_ui_qa_allowed() {
        if (hw_room_constant_flag('HW_ROOM_QA_ANY_VISITOR') === true) {
            return true;
        }
        if (function_exists('is_user_logged_in') && is_user_logged_in() && defined('WP_DEBUG') && WP_DEBUG) {
            return true;
        }
        return function_exists('current_user_can') && current_user_can('manage_options');
    }
}

if (!function_exists('hw_room_query_override')) {
    /**
     * QA query override, or null when it does not apply.
     *
     * Only the exact values 1 and 0 are decisive. Other values fall through.
     * Guests are ignored unless QA is allowed for them.
     *
     * @return bool|null
     */
    function hw_room_query_override() {
        if (!hw_room_ui_qa_allowed() || !isset($_GET['hw_room'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return null;
        }
        // QA paint override. There is no form and no nonce; capability is checked above.
        $raw_query = wp_unslash($_GET['hw_room']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if (is_array($raw_query) || is_object($raw_query)) {
            return null;
        }
        $raw = sanitize_text_field((string) $raw_query);
        if ($raw === '1') {
            return true;
        }
        if ($raw === '0') {
            return false;
        }
        return null;
    }
}

if (!function_exists('hw_room_beta_choice')) {
    /**
     * Current user's hw_room_beta meta, or null when it is unset.
     *
     * An explicit off (0 / false) is decisive and beats the default filter.
     * A missing value falls through so a later ramp filter can apply.
     *
     * @return bool|null
     */
    function hw_room_beta_choice() {
        if (!function_exists('is_user_logged_in') || !is_user_logged_in()) {
            return null;
        }
        $user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($user_id <= 0 || !function_exists('get_user_meta')) {
            return null;
        }
        $meta = get_user_meta($user_id, 'hw_room_beta', true);
        if ($meta === '' || $meta === null) {
            return null;
        }
        return hw_room_parse_flag($meta, true);
    }
}

if (!function_exists('hw_room_ui_enabled')) {
    /**
     * Whether the Room is on for this request. Cached until the request ends.
     *
     * False in wp-admin unless this is an admin-ajax request.
     *
     * @return bool
     */
    function hw_room_ui_enabled() {
        if (array_key_exists('hw_room_ui_enabled_cache', $GLOBALS)) {
            return (bool) $GLOBALS['hw_room_ui_enabled_cache'];
        }

        $enabled = false;
        $in_admin = function_exists('is_admin') && is_admin();
        $doing_ajax = function_exists('wp_doing_ajax') && wp_doing_ajax();
        if ($in_admin && !$doing_ajax) {
            $enabled = false;
        } else {
            $query = hw_room_query_override();
            if ($query !== null) {
                $enabled = $query;
            } else {
                $constant = hw_room_constant_flag('HW_ROOM_UI');
                if ($constant !== null) {
                    $enabled = $constant;
                } else {
                    $meta = hw_room_beta_choice();
                    if ($meta !== null) {
                        $enabled = $meta;
                    } else {
                        $enabled = (bool) apply_filters('hw_room_ui_enabled', false);
                    }
                }
            }
        }

        $GLOBALS['hw_room_ui_enabled_cache'] = $enabled;
        return $enabled;
    }
}

if (!function_exists('hw_room_surface_key')) {
    /**
     * Surface id used for the HW_ROOM_SURFACES allow-list.
     *
     * @param string $surface
     * @return string
     */
    function hw_room_surface_key($surface) {
        $key = strtolower(trim((string) $surface));
        $key = preg_replace('/[^a-z0-9_\-]/', '', $key);
        return is_string($key) ? $key : '';
    }
}

if (!function_exists('hw_room_surface_default')) {
    /**
     * Whether $surface is on before the surface filter.
     *
     * Every surface is on unless HW_ROOM_SURFACES is defined, in which case
     * only the comma-separated ids are on.
     *
     * @param string $surface
     * @return bool
     */
    function hw_room_surface_default($surface) {
        if (!defined('HW_ROOM_SURFACES')) {
            return true;
        }
        $raw = constant('HW_ROOM_SURFACES');
        if (!is_string($raw)) {
            $raw = is_scalar($raw) ? (string) $raw : '';
        }
        $key = hw_room_surface_key($surface);
        if ($key === '') {
            return false;
        }
        $allowed = [];
        foreach (explode(',', $raw) as $part) {
            $part_key = hw_room_surface_key($part);
            if ($part_key !== '') {
                $allowed[$part_key] = true;
            }
        }
        return isset($allowed[$key]);
    }
}

if (!function_exists('hw_room_surface_enabled')) {
    /**
     * Room on for this request and this surface.
     *
     * @param string $surface
     * @return bool
     */
    function hw_room_surface_enabled($surface) {
        if (!hw_room_ui_enabled()) {
            return false;
        }
        $surface = (string) $surface;
        return (bool) apply_filters('hw_room_surface_enabled', hw_room_surface_default($surface), $surface);
    }
}

if (!function_exists('hw_room_language_attributes')) {
    /**
     * Append data-hw-room="1" after UiTheme (priority 20). Append only.
     *
     * @param mixed $output
     * @return mixed
     */
    function hw_room_language_attributes($output) {
        if (!hw_room_ui_enabled()) {
            return $output;
        }
        if (!is_string($output)) {
            $output = '';
        }
        if (stripos($output, 'data-hw-room=') !== false) {
            return $output;
        }
        $trimmed = trim($output);
        $attr = 'data-hw-room="1"';
        if ($trimmed === '') {
            return $attr;
        }
        return $trimmed . ' ' . $attr;
    }
}

if (!function_exists('hw_room_body_class')) {
    /**
     * Add the hw-room body class only when the Room is on.
     *
     * @param mixed $classes
     * @return mixed
     */
    function hw_room_body_class($classes) {
        if (!is_array($classes)) {
            return $classes;
        }
        if (!hw_room_ui_enabled() || in_array('hw-room', $classes, true)) {
            return $classes;
        }
        $classes[] = 'hw-room';
        return $classes;
    }
}

if (!function_exists('hw_room_enqueue_tokens')) {
    /**
     * Enqueue the Room token sheet after the controls kit. No-op when off.
     *
     * @return void
     */
    function hw_room_enqueue_tokens() {
        if (!hw_room_ui_enabled()) {
            return;
        }
        if (!function_exists('wp_enqueue_style') || !function_exists('kchw_hw_child_asset_uri') || !function_exists('kchw_hw_child_asset_ver')) {
            return;
        }
        $relative = 'CSS/HearthWriteRoomTokens.css';
        wp_enqueue_style(
            'kchw-hw-room-tokens',
            kchw_hw_child_asset_uri($relative),
            ['kchw-hw-controls'],
            kchw_hw_child_asset_ver($relative)
        );
    }
}

if (!function_exists('hw_room_font_css_url_to_relative')) {
    /**
     * Theme-relative path for a url() inside CSS/HearthWriteFonts.css.
     *
     * @param string $url
     * @return string Empty when the url is not a local theme file.
     */
    function hw_room_font_css_url_to_relative($url) {
        $url = trim((string) $url);
        if ($url === '' || preg_match('#^(?:[a-z]+:)?//#i', $url) === 1 || strncmp($url, 'data:', 5) === 0) {
            return '';
        }
        $path = $url;
        $query = strpos($path, '?');
        if ($query !== false) {
            $path = substr($path, 0, $query);
        }
        if (strncmp($path, '../', 3) === 0) {
            $path = substr($path, 3);
        } elseif (strncmp($path, './', 2) === 0) {
            $path = 'CSS/' . substr($path, 2);
        } elseif ($path !== '' && $path[0] !== '/') {
            $path = 'CSS/' . $path;
        } else {
            return '';
        }
        $path = str_replace('\\', '/', $path);
        if ($path === '' || strpos($path, '..') !== false) {
            return '';
        }
        return ltrim($path, '/');
    }
}

if (!function_exists('hw_room_cormorant_600_latin_relative_from_css')) {
    /**
     * Relative path of the Cormorant 600 Latin face declared in a font stylesheet.
     *
     * Latin-Ext (a unicode-range that includes U+0100) is not preloaded.
     *
     * @param mixed $css
     * @return string
     */
    function hw_room_cormorant_600_latin_relative_from_css($css) {
        if (!is_string($css) || $css === '') {
            return '';
        }
        if (!preg_match_all('/@font-face\s*\{([^}]*)\}/i', $css, $matches)) {
            return '';
        }
        foreach ($matches[1] as $block) {
            if (!preg_match('/font-family\s*:\s*[\'"]?Cormorant(?:\s+Garamond)?[\'"]?/i', $block)) {
                continue;
            }
            if (!preg_match('/font-weight\s*:\s*600\s*;/i', $block)) {
                continue;
            }
            if (preg_match('/font-style\s*:\s*italic/i', $block)) {
                continue;
            }
            if (!preg_match('/U\+0000-00FF/i', $block) || preg_match('/U\+0100/i', $block)) {
                continue;
            }
            if (!preg_match('/url\(\s*[\'"]?([^\'")\s]+\.woff2)/i', $block, $url_match)) {
                continue;
            }
            return hw_room_font_css_url_to_relative($url_match[1]);
        }
        return '';
    }
}

if (!function_exists('hw_room_theme_path')) {
    /**
     * Readable file under the child theme, or an empty string.
     *
     * @param string $relative
     * @return string
     */
    function hw_room_theme_path($relative) {
        $relative = ltrim(str_replace('\\', '/', (string) $relative), '/');
        if ($relative === '' || strpos($relative, '..') !== false || !function_exists('get_stylesheet_directory')) {
            return '';
        }
        $path = rtrim((string) get_stylesheet_directory(), '/\\') . '/' . $relative;
        return is_readable($path) ? $path : '';
    }
}

if (!function_exists('hw_room_cormorant_600_latin_relative')) {
    /**
     * Theme-relative Cormorant 600 Latin file, when P0-04 has shipped it and it is readable.
     *
     * @return string
     */
    function hw_room_cormorant_600_latin_relative() {
        if (isset($GLOBALS['hw_room_cormorant_600_latin_relative'])) {
            return (string) $GLOBALS['hw_room_cormorant_600_latin_relative'];
        }
        $relative = '';
        $css_path = hw_room_theme_path('CSS/HearthWriteFonts.css');
        if ($css_path !== '') {
            $css = file_get_contents($css_path);
            if (is_string($css)) {
                $relative = hw_room_cormorant_600_latin_relative_from_css($css);
            }
        }
        if ($relative !== '' && hw_room_theme_path($relative) === '') {
            $relative = '';
        }
        $GLOBALS['hw_room_cormorant_600_latin_relative'] = $relative;
        return $relative;
    }
}

if (!function_exists('hw_room_preload_cormorant')) {
    /**
     * Preload Cormorant 600 Latin. No-op when the Room is off or the file is missing.
     *
     * @return void
     */
    function hw_room_preload_cormorant() {
        if (!hw_room_ui_enabled()) {
            return;
        }
        $relative = hw_room_cormorant_600_latin_relative();
        if ($relative === '' || !function_exists('get_stylesheet_directory_uri') || !function_exists('esc_url')) {
            return;
        }
        $base = rtrim((string) get_stylesheet_directory_uri(), '/');
        if ($base === '') {
            return;
        }
        echo '<link rel="preload" href="' . esc_url($base . '/' . $relative) . '" as="font" type="font/woff2" crossorigin="anonymous">' . "\n";
    }
}

if (!function_exists('hw_room_register_hooks')) {
    /**
     * Register Room stamps. Callbacks no-op while the flag is off.
     *
     * language_attributes runs at 21, after UiTheme's priority 20, and only appends.
     *
     * @return void
     */
    function hw_room_register_hooks() {
        if (!function_exists('add_filter') || !function_exists('add_action')) {
            return;
        }
        add_filter('language_attributes', 'hw_room_language_attributes', 21);
        add_filter('body_class', 'hw_room_body_class');
        add_action('wp_enqueue_scripts', 'hw_room_enqueue_tokens', 11);
        add_action('wp_head', 'hw_room_preload_cormorant', 1);
    }
}

hw_room_register_hooks();
