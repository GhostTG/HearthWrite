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
        $win = trailingslashit(get_stylesheet_directory_uri()) . 'assets/cosmetics/windows/';
        return [
            'ember' => [
                'label' => __('Walnut Hearth', 'default'),
                'blurb' => __('Warm walnut clay with ember accents, rainy-night window, and stoneware incense.', 'default'),
                'swatch' => [
                    'bg' => '#140d0a',
                    'accent' => '#b85c3a',
                    'text' => '#f5e9dc',
                ],
                'window_url' => '',
                'free' => true,
                'attributes' => ['Walnut palette', 'Walnut shelves', 'Rainy night window', 'Stoneware incense'],
            ],
            'obsidian' => [
                'label' => __('Obsidian (True Dark)', 'default'),
                'blurb' => __('Pitch-black backdrop, diamond-lattice wall, honed basalt shelves, painted Eclipse Valley window, and fluted pillar candle.', 'default'),
                'swatch' => [
                    'bg' => '#060608',
                    'accent' => '#b85c3a',
                    'text' => '#f3eee8',
                ],
                'window_url' => $win . 'obsidian-eclipse.svg',
                'free' => true,
                'attributes' => ['True-black palette', 'Diamond lattice wall', 'Volcanic basalt shelves', 'Eclipse Valley window', 'Basalt pillar candle'],
            ],
            'alabaster' => [
                'label' => __('Alabaster (True White)', 'default'),
                'blurb' => __('Pure white gallery backdrop, woven plaster-linen wall, honed Carrara marble shelves, sunlit alpine window, and porcelain tea vessel.', 'default'),
                'swatch' => [
                    'bg' => '#ffffff',
                    'accent' => '#b85c3a',
                    'text' => '#161412',
                ],
                'window_url' => $win . 'alabaster-gallery.svg',
                'free' => true,
                'attributes' => ['True-white palette', 'Gallery linen wall', 'Carrara marble shelves', 'Sunlit alpine window', 'Porcelain tea vessel'],
            ],
            'midnight' => [
                'label' => __('Midnight Slate', 'default'),
                'blurb' => __('Blue-charcoal backdrop, editorial blueprint grid, brushed gunmetal shelves, rainy harbor skyline window, and desk hourglass.', 'default'),
                'swatch' => [
                    'bg' => '#0e131b',
                    'accent' => '#4d78b8',
                    'text' => '#eef2f8',
                ],
                'window_url' => $win . 'midnight-skyline.svg',
                'free' => true,
                'attributes' => ['Midnight slate palette', 'Blueprint grid wall', 'Brushed steel shelves', 'Rainy harbor window', 'Brass desk hourglass'],
            ],
            'botanical' => [
                'label' => __('Botanical Study', 'default'),
                'blurb' => __('Deep pine-moss study, bookbinder trellis wall, oiled cedar & brass shelves, moonlit conservatory window, and potted fern.', 'default'),
                'swatch' => [
                    'bg' => '#0e1713',
                    'accent' => '#cfa666',
                    'text' => '#f0ece2',
                ],
                'window_url' => $win . 'botanical-conservatory.svg',
                'free' => true,
                'attributes' => ['Pine-moss palette', 'Botanical trellis wall', 'Cedar & brass shelves', 'Conservatory window', 'Terracotta fern'],
            ],
        ];
    }
}

if (!function_exists('hw_ui_theme_user_owns')) {
    /**
     * Whether a user owns a site-wide UI theme from hw_ui_theme_catalog().
     * @param mixed $key
     * @param mixed $user_id
     * @return mixed
     */
    function hw_ui_theme_user_owns($user_id, $key) {
        $key = sanitize_key((string) $key);
        $catalog = hw_ui_theme_catalog();
        if (!isset($catalog[$key])) {
            return false;
        }
        if (!empty($catalog[$key]['free'])) {
            return true;
        }
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        $owned = get_user_meta($user_id, 'hw_owned_ui_themes', true);
        return is_array($owned) && in_array($key, $owned, true);
    }
}

if (!function_exists('hw_ui_theme_owned_catalog')) {
    /**
     * Subset of hw_ui_theme_catalog() owned by $user_id.
     *
     * @return array<string,array<string,mixed>>
     * @param mixed $user_id
     */
    function hw_ui_theme_owned_catalog($user_id = 0) {
        $out = [];
        foreach (hw_ui_theme_catalog() as $key => $info) {
            if (hw_ui_theme_user_owns($user_id, $key)) {
                $out[$key] = $info;
            }
        }
        return $out;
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
        return in_array($theme, ['ember', 'alabaster'], true) ? 'light' : 'dark';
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

if (!function_exists('hw_ui_theme_color_hex')) {
    /**
     * Resolve initial <meta name="theme-color"> hex for the current visitor's theme/scheme.
     */
    function hw_ui_theme_color_hex(): string {
        $theme = 'ember';
        $scheme = 'dark';
        if (is_user_logged_in()) {
            $uid = get_current_user_id();
            $theme = hw_ui_theme_get($uid);
            $scheme = hw_ui_scheme_get($uid, $theme);
        } elseif (!empty($_COOKIE['hw_ui_scheme_guest']) && in_array($_COOKIE['hw_ui_scheme_guest'], ['light', 'dark'], true)) {
            $scheme = sanitize_key((string) $_COOKIE['hw_ui_scheme_guest']);
        }
        $map = [
            'botanical' => ['dark' => '#0e1713', 'light' => '#e7ede5'],
            'obsidian'  => ['dark' => '#060608', 'light' => '#060608'],
            'alabaster' => ['dark' => '#ffffff', 'light' => '#ffffff'],
            'midnight'  => ['dark' => '#0e131b', 'light' => '#e4eaf2'],
        ];
        if (isset($map[$theme][$scheme])) {
            return $map[$theme][$scheme];
        }
        return $scheme === 'light' ? '#efdbc5' : '#2b1a14';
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
            return hw_ui_scheme_sanitize(sanitize_key(wp_unslash((string) $_COOKIE[$name])));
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
        return in_array($key, ['ember', 'obsidian', 'alabaster', 'midnight', 'botanical'], true) ? $key : '';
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

if (!function_exists('hw_ui_theme_part_keys')) {
    /**
     * Toggleable attributes of a site-wide Room Theme Pack.
     *
     * @return array<string,string>
     */
    function hw_ui_theme_part_keys() {
        return [
            'palette' => __('Color palette', 'default'),
            'pattern' => __('Wall pattern', 'default'),
            'shelf' => __('Shelf material', 'default'),
            'window' => __('Window scene', 'default'),
            'prop' => __('Ledge prop', 'default'),
        ];
    }
}

if (!function_exists('hw_ui_theme_part_items')) {
    /**
     * Named breakdown of each Site-wide Theme's 5 mix-and-match components.
     *
     * @return array<string,array<string,string>>
     */
    function hw_ui_theme_part_items() {
        return [
            'ember' => [
                'palette' => __('Walnut Hearth Palette', 'default'),
                'pattern' => __('Walnut Clay Wall', 'default'),
                'shelf' => __('Walnut Shelves', 'default'),
                'window' => __('Rainy Night Window', 'default'),
                'prop' => __('Stoneware Incense', 'default'),
            ],
            'obsidian' => [
                'palette' => __('True-Black Palette', 'default'),
                'pattern' => __('Diamond Lattice Wall', 'default'),
                'shelf' => __('Volcanic Basalt Shelves', 'default'),
                'window' => __('Eclipse Valley Window', 'default'),
                'prop' => __('Basalt Pillar Candle', 'default'),
            ],
            'alabaster' => [
                'palette' => __('True-White Palette', 'default'),
                'pattern' => __('Gallery Linen Wall', 'default'),
                'shelf' => __('Carrara Marble Shelves', 'default'),
                'window' => __('Sunlit Alpine Window', 'default'),
                'prop' => __('Porcelain Tea Vessel', 'default'),
            ],
            'midnight' => [
                'palette' => __('Midnight Slate Palette', 'default'),
                'pattern' => __('Blueprint Grid Wall', 'default'),
                'shelf' => __('Brushed Steel Shelves', 'default'),
                'window' => __('Rainy Harbor Window', 'default'),
                'prop' => __('Brass Desk Hourglass', 'default'),
            ],
            'botanical' => [
                'palette' => __('Pine-Moss Palette', 'default'),
                'pattern' => __('Botanical Trellis Wall', 'default'),
                'shelf' => __('Cedar & Brass Shelves', 'default'),
                'window' => __('Moonlit Conservatory Window', 'default'),
                'prop' => __('Terracotta Fern', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_ui_theme_parts_get')) {
    /**
     * Per-part state: true/'1' (follow site theme), false/'0' (default ember),
     * or an explicit theme key ('ember'|'obsidian'|'midnight'|'botanical').
     *
     * @param mixed $user_id
     * @return array<string,mixed>
     */
    function hw_ui_theme_parts_get($user_id = 0) {
        $defaults = [];
        foreach (array_keys(hw_ui_theme_part_keys()) as $k) {
            $defaults[$k] = true;
        }
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return $defaults;
        }
        $raw = get_user_meta($user_id, 'hw_ui_theme_parts', true);
        if (!is_array($raw)) {
            return $defaults;
        }
        $catalog = hw_ui_theme_catalog();
        foreach ($defaults as $k => $v) {
            if (!array_key_exists($k, $raw)) {
                continue;
            }
            $val = $raw[$k];
            if (is_string($val) && isset($catalog[$val])) {
                $defaults[$k] = $val;
            } else {
                $defaults[$k] = (bool) $val;
            }
        }
        return $defaults;
    }
}

if (!function_exists('hw_ui_theme_parts_resolved')) {
    /**
     * Resolve each of the 5 parts to its effective theme key.
     *
     * @return array<string,string>
     */
    function hw_ui_theme_parts_resolved($user_id = 0, $theme = '') {
        $theme = $theme !== '' ? hw_ui_theme_sanitize($theme) : ($user_id > 0 ? hw_ui_theme_get($user_id) : hw_ui_theme_default());
        $parts = hw_ui_theme_parts_get($user_id);
        $catalog = hw_ui_theme_catalog();
        $out = [];
        foreach (array_keys(hw_ui_theme_part_keys()) as $k) {
            $val = $parts[$k] ?? true;
            if (is_string($val) && isset($catalog[$val])) {
                $out[$k] = $val;
            } elseif ($val === false || $val === '0' || $val === 0) {
                $out[$k] = 'ember';
            } else {
                $out[$k] = $theme;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_ui_theme_parts_set')) {
    /**
     * @param array<string,mixed> $parts
     * @param mixed $user_id
     * @return array<string,mixed>
     */
    function hw_ui_theme_parts_set($user_id, array $parts) {
        $user_id = absint($user_id);
        $current = hw_ui_theme_parts_get($user_id);
        if ($user_id <= 0) {
            return $current;
        }
        $catalog = hw_ui_theme_catalog();
        foreach (array_keys(hw_ui_theme_part_keys()) as $k) {
            if (!array_key_exists($k, $parts)) {
                continue;
            }
            $val = $parts[$k];
            if (is_string($val)) {
                $skey = sanitize_key($val);
                if (isset($catalog[$skey])) {
                    $current[$k] = $skey;
                    continue;
                }
                if ($skey === 'inherit' || $skey === 'default') {
                    $current[$k] = true;
                    continue;
                }
            }
            $current[$k] = ($val === true || $val === 1 || $val === '1' || $val === 'true');
        }
        update_user_meta($user_id, 'hw_ui_theme_parts', $current);
        return $current;
    }
}

if (!function_exists('hw_ui_motion_sanitize')) {
    function hw_ui_motion_sanitize($val) {
        $val = sanitize_key((string) $val);
        return $val === 'reduced' ? 'reduced' : 'on';
    }
}

if (!function_exists('hw_ui_motion_get')) {
    function hw_ui_motion_get($user_id = 0) {
        $user_id = absint($user_id);
        if (!$user_id) {
            return 'on';
        }
        $stored = get_user_meta($user_id, 'hw_ui_motion', true);
        return hw_ui_motion_sanitize($stored);
    }
}

if (!function_exists('hw_ui_motion_set')) {
    function hw_ui_motion_set($user_id, $val) {
        $user_id = absint($user_id);
        $val = hw_ui_motion_sanitize($val);
        if ($user_id) {
            update_user_meta($user_id, 'hw_ui_motion', $val);
        }
        return $val;
    }
}

if (!function_exists('hw_ui_motion_current')) {
    function hw_ui_motion_current() {
        return is_user_logged_in() ? hw_ui_motion_get(get_current_user_id()) : 'on';
    }
}

if (!function_exists('hw_cursor_fx_scope_sanitize')) {
    function hw_cursor_fx_scope_sanitize($val) {
        $val = sanitize_key((string) $val);
        return in_array($val, ['off', 'activities', 'studio', 'everywhere'], true) ? $val : 'activities';
    }
}

if (!function_exists('hw_cursor_fx_scope_get')) {
    function hw_cursor_fx_scope_get($user_id = 0) {
        $user_id = absint($user_id);
        if (!$user_id) {
            return 'activities';
        }
        $stored = get_user_meta($user_id, 'hw_cursor_fx_scope', true);
        if ($stored === '' || $stored === false) {
            return 'activities';
        }
        return hw_cursor_fx_scope_sanitize($stored);
    }
}

if (!function_exists('hw_cursor_fx_scope_set')) {
    function hw_cursor_fx_scope_set($user_id, $val) {
        $user_id = absint($user_id);
        $val = hw_cursor_fx_scope_sanitize($val);
        if ($user_id) {
            update_user_meta($user_id, 'hw_cursor_fx_scope', $val);
        }
        return $val;
    }
}

if (!function_exists('hw_cursor_fx_scope_current')) {
    function hw_cursor_fx_scope_current() {
        return is_user_logged_in() ? hw_cursor_fx_scope_get(get_current_user_id()) : 'activities';
    }
}

/**
 * @return mixed
 */
function hw_cursor_fx_scopes() {
    return [
        'off' => __('Off', 'default'),
        'activities' => __('Activities only', 'default'),
        'studio' => __('While in the Studio', 'default'),
        'everywhere' => __('Everywhere', 'default'),
    ];
}

/**
 * @param mixed $fallback
 * @param mixed $raw
 * @return mixed
 */
function hw_cursor_fx_sanitize($raw, $fallback = 'activities') {
    return is_string($raw) && isset(hw_cursor_fx_scopes()[$raw]) ? $raw : $fallback;
}

/**
 * @param mixed $fallback
 * @param mixed $user_id
 * @return mixed
 */
function hw_cursor_fx_get($user_id = 0, $fallback = 'activities') {
    $user_id = absint($user_id) ?: get_current_user_id();
    return hw_cursor_fx_sanitize($user_id ? get_user_meta($user_id, 'hw_cursor_fx_scope', true) : '', $fallback);
}

/**
 * Stamp theme, cursor scope, and per-part toggle attributes before paint.
 */
add_filter('language_attributes', static function ($output) {
    if (is_admin()) {
        return $output;
    }
    $theme = function_exists('hw_ui_theme_current') ? hw_ui_theme_current() : 'ember';
    $scheme = function_exists('hw_ui_scheme_current') ? hw_ui_scheme_current() : 'light';
    $motion = function_exists('hw_ui_motion_current') ? hw_ui_motion_current() : 'on';
    $cursor_fx = function_exists('hw_cursor_fx_scope_current') ? hw_cursor_fx_scope_current() : 'activities';
    $uid = is_user_logged_in() ? get_current_user_id() : 0;
    $resolved_parts = hw_ui_theme_parts_resolved($uid, $theme);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only live cosmetic preview query param for logged-in users.
    if ($uid > 0 && !empty($_GET['hw_cosmetic_preview'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $pv_theme = isset($_GET['hw_pv_theme']) ? sanitize_key((string) wp_unslash($_GET['hw_pv_theme'])) : '';
        if ($pv_theme !== '' && function_exists('hw_ui_theme_sanitize')) {
            $theme = hw_ui_theme_sanitize($pv_theme);
            foreach (array_keys($resolved_parts) as $pk) {
                $resolved_parts[$pk] = $theme;
            }
            if ($theme === 'obsidian') {
                $scheme = 'dark';
            } elseif ($theme === 'alabaster') {
                $scheme = 'light';
            }
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $pv_cursor = isset($_GET['hw_pv_cursor']) ? sanitize_key((string) wp_unslash($_GET['hw_pv_cursor'])) : '';
        if ($pv_cursor !== '' && function_exists('hw_cursor_fx_scope_sanitize')) {
            $cursor_fx = hw_cursor_fx_scope_sanitize($pv_cursor);
        }
    }
    $theme_uri = trailingslashit(get_stylesheet_directory_uri());
    $attrs = [
        'data-hw-theme' => $theme,
        'data-hw-scheme' => $scheme,
        'data-hw-motion' => $motion,
        'data-hw-theme-uri' => rtrim($theme_uri, '/'),
        'data-hw-cursor-fx' => $cursor_fx,
    ];
    foreach ($resolved_parts as $pk => $rtheme) {
        $attrs['data-hw-theme-' . $pk] = $rtheme;
    }
    foreach ($attrs as $name => $val) {
        $pair = $name . '="' . esc_attr((string) $val) . '"';
        if (stripos($output, $name . '=') !== false) {
            $output = preg_replace('/\s*' . preg_quote($name, '/') . '=(["\'])[^"\']*\1/', ' ' . $pair, $output);
        } else {
            $output = trim($output) . ' ' . $pair;
        }
    }
    return $output;
}, 20);

add_action('wp_head', static function () {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only live cosmetic preview mode.
    if (is_admin() || !is_user_logged_in() || empty($_GET['hw_cosmetic_preview'])) {
        return;
    }
    echo '<style id="hw-cosmetic-preview-boot">#wpadminbar{display:none!important}html{margin-top:0!important}</style>';
}, 1);

add_action('wp_head', static function () {
    if (is_admin() || is_user_logged_in()) {
        return;
    }
    // Saved guest preference cookie always wins over OS prefers-color-scheme.
    if (isset($_COOKIE['hw_ui_scheme_guest']) || isset($_COOKIE['hw_ui_theme_guest'])) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only QA override check.
    if (isset($_GET['hw_theme'])) {
        return;
    }
    ?>
    <script>
    (function(){
      try {
        var c = document.cookie || "";
        if (/(?:^|;\s*)(?:hw_ui_scheme_guest|hw_ui_theme_guest)=/.test(c)) return;
        var isLight = !!(window.matchMedia && window.matchMedia("(prefers-color-scheme: light)").matches);
        var scheme = isLight ? "light" : "dark";
        document.documentElement.setAttribute("data-hw-scheme", scheme);
        document.addEventListener("DOMContentLoaded", function () {
          var sw = document.querySelector("[data-hw-wnav-switch]");
          if (!sw) return;
          var isDark = scheme !== "light";
          sw.classList.toggle("is-night", isDark);
          sw.classList.toggle("is-day", !isDark);
          sw.setAttribute("aria-checked", isDark ? "true" : "false");
        });
      } catch (e) {}
    })();
    </script>
    <?php
}, 0);

add_action('wp_head', static function () {
    if (is_admin() || hw_cursor_fx_get(0, null) !== null) {
        return;
    }
    ?>
    <script>
    try {
        var hwCursorScope = localStorage.getItem("hw:cursorFx");
        if (["off", "activities", "studio", "everywhere"].includes(hwCursorScope)) {
            document.documentElement.setAttribute("data-hw-cursor-fx", hwCursorScope);
        }
    } catch (error) {
        // The server-stamped default remains when storage is unavailable.
    }
    </script>
    <?php
}, 0);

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
     * Cinder folds to ember + dark.
     *
     * @param int                  $user_id
     * @param array<string, mixed> $body    Sanitized theme and scheme fields.
     * @return array{theme:string,scheme:string}
     */
    function hw_ui_theme_save_apply($user_id, array $body = []) {
        $user_id = absint($user_id);
        $raw = sanitize_key((string) ($body['theme'] ?? ''));

        if (!empty($body['has_motion'])) {
            $motion = hw_ui_motion_set($user_id, sanitize_key((string) ($body['motion'] ?? '')));
        } else {
            $motion = hw_ui_motion_get($user_id);
        }

        if ($raw === 'cinder') {
            return [
                'theme' => (string) hw_ui_theme_set($user_id, 'ember'),
                'scheme' => (string) hw_ui_scheme_set($user_id, 'dark'),
                'motion' => (string) $motion,
            ];
        }

        $saved = $raw !== '' ? hw_ui_theme_set($user_id, $raw) : hw_ui_theme_get($user_id);
        if ($raw !== '' && empty($body['keep_parts'])) {
            $reset = [];
            foreach (array_keys(hw_ui_theme_part_keys()) as $pk) {
                $reset[$pk] = true;
            }
            hw_ui_theme_parts_set($user_id, $reset);
        }
        if (!empty($body['has_scheme'])) {
            $scheme = hw_ui_scheme_set($user_id, sanitize_key((string) ($body['scheme'] ?? '')));
        } else {
            $scheme = hw_ui_scheme_get($user_id, $saved);
        }

        return [
            'theme' => (string) $saved,
            'scheme' => (string) $scheme,
            'motion' => (string) $motion,
        ];
    }
}

add_action('wp_ajax_hw_ui_theme_save', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $body = [
        'theme' => isset($_POST['theme']) ? sanitize_key((string) wp_unslash($_POST['theme'])) : '',
        'has_scheme' => isset($_POST['scheme']),
        'scheme' => isset($_POST['scheme']) ? sanitize_key((string) wp_unslash($_POST['scheme'])) : '',
        'has_motion' => isset($_POST['motion']),
        'motion' => isset($_POST['motion']) ? sanitize_key((string) wp_unslash($_POST['motion'])) : '',
    ];
    wp_send_json_success(hw_ui_theme_save_apply(get_current_user_id(), $body));
});

add_action('wp_ajax_hw_ui_theme_parts_save', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $parts = [];
    foreach (array_keys(hw_ui_theme_part_keys()) as $k) {
        if (isset($_POST[$k])) {
            $parts[$k] = sanitize_text_field((string) wp_unslash($_POST[$k]));
        }
    }
    $uid = get_current_user_id();
    $saved = hw_ui_theme_parts_set($uid, $parts);
    wp_send_json_success([
        'parts' => $saved,
        'resolved' => hw_ui_theme_parts_resolved($uid),
    ]);
});

add_action('wp_ajax_hw_cursor_fx_save', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $scope = hw_cursor_fx_sanitize(isset($_POST['scope']) ? sanitize_key(wp_unslash((string) $_POST['scope'])) : '', null);
    if ($scope === null) {
        wp_send_json_error(['message' => __('Invalid cursor effect scope.', 'default')], 400);
    }
    $user_id = get_current_user_id();
    if (hw_cursor_fx_get($user_id, null) !== $scope && !update_user_meta($user_id, 'hw_cursor_fx_scope', $scope)) {
        wp_send_json_error(['message' => __('Could not save.', 'default')], 500);
    }
    wp_send_json_success(['scope' => $scope]);
});
