<?php
/**
 * Room flag and first-paint boot.
 *
 * Flag off is a strict no-op. Nothing here prints, enqueues, or stamps
 * `<html>` / `<body>` unless hw_room_ui_enabled() is true for this request.
 *
 * With the Room on, the boot stamps scheme, pack and fx before paint.
 * Cinder stays its own pack only on that path (D1). Scene pages also get
 * data-hw-time. A head script corrects auto time from the browser clock.
 * The chapter reader's theme class and storage are not touched.
 *
 * The page palette helper returns a sanitized inline style of --hw-pg-* only.
 * Pack defaults stay in the token sheet. A null cover channel is omitted so
 * the token wins. Cover-compute pack literals stay in HearthWriteCoverPalette.php.
 *
 * Precedence when not in wp-admin (admin-ajax is allowed):
 *   1. ?hw_room=1|0, if QA is allowed
 *   2. HW_ROOM_UI constant, when defined
 *   3. current user's hw_room_beta meta, when set
 *   4. apply_filters('hw_room_ui_enabled', false)
 *
 * Shipped hubs: Collections H3 9c and Explore shelf stay canonical when the flag is on
 * only via hw_room_beta. Room paint on those surfaces requires ?hw_room=1 (QA) or HW_ROOM_UI.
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
        unset(
            $GLOBALS['hw_room_ui_enabled_cache'],
            $GLOBALS['hw_room_ui_enablement_source_cache'],
            $GLOBALS['hw_room_cormorant_600_latin_relative'],
            $GLOBALS['hw_room_defs_printed'],
            $GLOBALS['hw_room_dist_file_cache']
        );
    }
}

if (!function_exists('hw_room_ui_enablement_source')) {
    /**
     * Why the Room flag is on for this request (after hw_room_ui_enabled() runs).
     *
     * @return string query|constant|beta|filter|none
     */
    function hw_room_ui_enablement_source() {
        hw_room_ui_enabled();
        $src = $GLOBALS['hw_room_ui_enablement_source_cache'] ?? 'none';
        return is_string($src) ? $src : 'none';
    }
}

if (!function_exists('hw_room_shipped_hub_surfaces')) {
    /**
     * Hub surfaces that ship H3 9c / Explore shelf as canonical paint.
     *
     * @return string[]
     */
    function hw_room_shipped_hub_surfaces() {
        return ['collections', 'explore'];
    }
}

if (!function_exists('hw_room_shipped_hub_request_surface')) {
    /**
     * collections or explore when this request is a shipped React hub page.
     *
     * @return string
     */
    function hw_room_shipped_hub_request_surface() {
        if (function_exists('hw_collections_react_shell_active') && hw_collections_react_shell_active()) {
            return 'collections';
        }
        if (function_exists('hw_explore_react_shell_active') && hw_explore_react_shell_active()) {
            return 'explore';
        }
        return '';
    }
}

if (!function_exists('hw_room_hub_room_paint_allowed')) {
    /**
     * Whether the legacy Room hub may paint on a shipped surface for this enablement.
     *
     * User meta hw_room_beta still ramps other surfaces (home, library, …). Collections
     * H3 9c and Explore shelf stay default until Room is forced via QA query or HW_ROOM_UI.
     *
     * @param string $surface
     * @return bool
     */
    function hw_room_hub_room_paint_allowed($surface) {
        $key = hw_room_surface_key($surface);
        if ($key === '' || !in_array($key, hw_room_shipped_hub_surfaces(), true)) {
            return true;
        }
        $src = hw_room_ui_enablement_source();
        return in_array($src, ['query', 'constant'], true);
    }
}

if (!function_exists('hw_room_request_paint_enabled')) {
    /**
     * Room tokens, html stamp, and body class for this request.
     *
     * @return bool
     */
    function hw_room_request_paint_enabled() {
        if (!hw_room_ui_enabled()) {
            return false;
        }
        $hub = hw_room_shipped_hub_request_surface();
        if ($hub === '') {
            return true;
        }
        return hw_room_hub_room_paint_allowed($hub);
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
        $source = 'none';
        $in_admin = function_exists('is_admin') && is_admin();
        $doing_ajax = function_exists('wp_doing_ajax') && wp_doing_ajax();
        if ($in_admin && !$doing_ajax) {
            $enabled = false;
        } else {
            $query = hw_room_query_override();
            if ($query !== null) {
                $enabled = $query;
                $source = 'query';
            } else {
                $constant = hw_room_constant_flag('HW_ROOM_UI');
                if ($constant !== null) {
                    $enabled = $constant;
                    $source = 'constant';
                } else {
                    $meta = hw_room_beta_choice();
                    if ($meta !== null) {
                        $enabled = $meta;
                        $source = 'beta';
                    } else {
                        $enabled = (bool) apply_filters('hw_room_ui_enabled', false);
                        $source = $enabled ? 'filter' : 'none';
                    }
                }
            }
        }

        $GLOBALS['hw_room_ui_enabled_cache'] = $enabled;
        $GLOBALS['hw_room_ui_enablement_source_cache'] = $enabled ? $source : 'none';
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
        $key = hw_room_surface_key($surface);
        if ($key !== '' && in_array($key, hw_room_shipped_hub_surfaces(), true) && !hw_room_hub_room_paint_allowed($key)) {
            return false;
        }
        return (bool) apply_filters('hw_room_surface_enabled', hw_room_surface_default($surface), $surface);
    }
}

if (!function_exists('hw_room_token')) {
    /**
     * Lowercase key token. Digits, underscore and hyphen only.
     *
     * @param mixed $value
     * @return string
     */
    function hw_room_token($value) {
        if (is_array($value) || is_object($value)) {
            return '';
        }
        $token = strtolower(trim((string) $value));
        $token = preg_replace('/[^a-z0-9_\-]/', '', $token);
        return is_string($token) ? $token : '';
    }
}

if (!function_exists('hw_room_one_of')) {
    /**
     * @param mixed    $value
     * @param string[] $allowed
     * @return string
     */
    function hw_room_one_of($value, array $allowed) {
        $token = hw_room_token($value);
        return in_array($token, $allowed, true) ? $token : '';
    }
}

if (!function_exists('hw_room_request_text')) {
    /**
     * One sanitized string from a request bag. Arrays and objects are rejected.
     *
     * @param array<mixed> $bag
     * @param string       $key
     * @return string
     */
    function hw_room_request_text(array $bag, $key) {
        if (!isset($bag[$key]) || is_array($bag[$key]) || is_object($bag[$key])) {
            return '';
        }
        $raw = $bag[$key];
        if (function_exists('wp_unslash')) {
            $raw = wp_unslash($raw);
        }
        if (is_array($raw) || is_object($raw)) {
            return '';
        }
        $text = (string) $raw;
        if (function_exists('sanitize_text_field')) {
            $text = sanitize_text_field($text);
        }
        return trim($text);
    }
}

if (!function_exists('hw_room_time_token')) {
    /**
     * @param mixed $value
     * @return string Empty when the value is not auto|day|dusk|night.
     */
    function hw_room_time_token($value) {
        return hw_room_one_of($value, ['auto', 'day', 'dusk', 'night']);
    }
}

if (!function_exists('hw_room_fx_token')) {
    /**
     * @param mixed $value
     * @return string Empty when the value is not off|lite|full.
     */
    function hw_room_fx_token($value) {
        return hw_room_one_of($value, ['off', 'lite', 'full']);
    }
}

if (!function_exists('hw_room_qa_query_token')) {
    /**
     * QA query token, or empty when QA is not allowed or the value is not in the list.
     *
     * @param string   $key
     * @param string[] $allowed
     * @return string
     */
    function hw_room_qa_query_token($key, array $allowed) {
        if (!hw_room_ui_qa_allowed() || !isset($_GET[$key])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return '';
        }
        // QA paint override. There is no form and no nonce; capability is checked above.
        $text = hw_room_request_text($_GET, $key); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return hw_room_one_of($text, $allowed);
    }
}

if (!function_exists('hw_room_time_pref')) {
    /**
     * Lamp preference: auto, day, dusk or night.
     *
     * Order: QA ?hw_room_time=, user meta hw_room_time, guest cookie hw_room_time, auto.
     * A signed-in user with no meta stays on auto. The guest cookie is not a fallback for them.
     *
     * @return string
     */
    function hw_room_time_pref() {
        $qa = hw_room_qa_query_token('hw_room_time', ['auto', 'day', 'dusk', 'night']);
        if ($qa !== '') {
            return $qa;
        }
        if (function_exists('is_user_logged_in') && is_user_logged_in()) {
            $user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
            if ($user_id > 0 && function_exists('get_user_meta')) {
                $meta = hw_room_time_token(get_user_meta($user_id, 'hw_room_time', true));
                if ($meta !== '') {
                    return $meta;
                }
            }
            return 'auto';
        }
        $cookie = hw_room_time_token(hw_room_request_text($_COOKIE, 'hw_room_time'));
        return $cookie !== '' ? $cookie : 'auto';
    }
}

if (!function_exists('hw_room_time_bounds')) {
    /**
     * Hour bounds for auto time. Invalid filter values fall back to the defaults.
     *
     * day is inclusive, dusk and night are the first hour of the next band.
     * The hour before day counts as dusk (dawn). Defaults: 6, 17, 21.
     *
     * @return array{day:int,dusk:int,night:int}
     */
    function hw_room_time_bounds() {
        $defaults = [
            'day' => 6,
            'dusk' => 17,
            'night' => 21,
        ];
        if (!function_exists('apply_filters')) {
            return $defaults;
        }
        $raw = apply_filters('hw_room_time_bounds', $defaults);
        if (!is_array($raw)) {
            return $defaults;
        }
        $bounds = $defaults;
        foreach (['day', 'dusk', 'night'] as $key) {
            if (isset($raw[$key]) && is_numeric($raw[$key])) {
                $bounds[$key] = (int) $raw[$key];
            }
        }
        if ($bounds['day'] < 0 || $bounds['day'] >= $bounds['dusk'] || $bounds['dusk'] >= $bounds['night'] || $bounds['night'] > 24) {
            return $defaults;
        }
        return $bounds;
    }
}

if (!function_exists('hw_room_resolve_time')) {
    /**
     * Pure time resolution. An explicit preference wins. Auto uses $hour.
     *
     * @param mixed $pref
     * @param int   $hour
     * @return string day|dusk|night
     */
    function hw_room_resolve_time($pref, int $hour) {
        $token = hw_room_time_token($pref);
        if ($token !== '' && $token !== 'auto') {
            return $token;
        }
        $hour = $hour % 24;
        if ($hour < 0) {
            $hour += 24;
        }
        $bounds = hw_room_time_bounds();
        if ($hour >= $bounds['day'] && $hour < $bounds['dusk']) {
            return 'day';
        }
        if ($hour >= $bounds['dusk'] && $hour < $bounds['night']) {
            return 'dusk';
        }
        if ($bounds['day'] > 0 && $hour === $bounds['day'] - 1) {
            return 'dusk';
        }
        return 'night';
    }
}

if (!function_exists('hw_room_tz_cookie')) {
    /**
     * IANA zone from the hw_tz cookie, or empty when it is missing or not in the identifier list.
     *
     * The cookie is client-written. It is never passed to a timezone constructor
     * unless timezone_identifiers_list() contains that exact string.
     *
     * @return string
     */
    function hw_room_tz_cookie() {
        $tz = hw_room_request_text($_COOKIE, 'hw_tz');
        if ($tz === '' || strlen($tz) > 64 || preg_match('/^[A-Za-z0-9_+\-\/]+$/', $tz) !== 1) {
            return '';
        }
        static $allowed = null;
        if ($allowed === null) {
            $list = timezone_identifiers_list();
            $allowed = [];
            foreach ($list as $name) {
                $allowed[$name] = true;
            }
        }
        return isset($allowed[$tz]) ? $tz : '';
    }
}

if (!function_exists('hw_room_clock_hour')) {
    /**
     * Current hour in the hw_tz zone, or null when the cookie cannot be used.
     *
     * A missing cookie is the first-visit boot. Callers treat null as dusk.
     *
     * @return int|null
     */
    function hw_room_clock_hour() {
        $tz = hw_room_tz_cookie();
        if ($tz === '') {
            return null;
        }
        try {
            $now = new DateTimeImmutable('now', new DateTimeZone($tz));
        } catch (Exception $e) {
            unset($e);
            return null;
        }
        return (int) $now->format('G');
    }
}

if (!function_exists('hw_room_time_resolved')) {
    /**
     * Resolved day|dusk|night for this request.
     *
     * Auto with no valid hw_tz cookie boots as dusk. The head script corrects it.
     *
     * @return string
     */
    function hw_room_time_resolved() {
        $pref = hw_room_time_pref();
        if ($pref !== 'auto') {
            return hw_room_resolve_time($pref, 0);
        }
        $hour = hw_room_clock_hour();
        if ($hour === null) {
            return 'dusk';
        }
        return hw_room_resolve_time('auto', $hour);
    }
}

if (!function_exists('hw_room_pack_candidate')) {
    /**
     * Stored, guest or QA pack before the legacy cinder fold.
     *
     * QA ?hw_theme= wins, using the Room QA gate. Empty when nothing is set.
     *
     * @return string
     */
    function hw_room_pack_candidate() {
        $pack = '';
        if (function_exists('is_user_logged_in') && is_user_logged_in()) {
            $user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
            if ($user_id > 0 && function_exists('get_user_meta')) {
                $pack = hw_room_token(get_user_meta($user_id, 'hw_ui_theme', true));
            }
        } else {
            $name = function_exists('hw_ui_theme_guest_cookie') ? (string) hw_ui_theme_guest_cookie() : 'hw_ui_theme_guest';
            $pack = hw_room_token(hw_room_request_text($_COOKIE, $name));
        }
        if (hw_room_ui_qa_allowed() && isset($_GET['hw_theme'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $override = hw_room_token(hw_room_request_text($_GET, 'hw_theme')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ($override !== '') {
                $pack = $override;
            }
        }
        return $pack;
    }
}

if (!function_exists('hw_room_pack_current')) {
    /**
     * Pack for this request.
     *
     * Flag off returns hw_ui_theme_current(), which still folds cinder into ember.
     * Flag on returns cinder when the stored, guest or QA value is cinder (D1).
     * UiTheme is not edited: the fold lives in its return value, so this reads the raw value beside it.
     *
     * @return string
     */
    function hw_room_pack_current() {
        $legacy = function_exists('hw_ui_theme_current') ? (string) hw_ui_theme_current() : 'ember';
        if (!hw_room_ui_enabled()) {
            return $legacy;
        }
        $raw = hw_room_pack_candidate();
        if (in_array($raw, ['ember', 'cinder', 'midnight', 'parchment'], true)) {
            return $raw;
        }
        if (in_array($legacy, ['ember', 'midnight', 'parchment'], true)) {
            return $legacy;
        }
        return 'ember';
    }
}

if (!function_exists('hw_room_scheme_for')) {
    /**
     * Scheme for a pack and a resolved time.
     *
     * Ember is light by day and dark at dusk and night.
     * Cinder, midnight and parchment are always dark (D1).
     *
     * @param mixed $pack
     * @param mixed $time
     * @return string light|dark
     */
    function hw_room_scheme_for($pack, $time) {
        $pack_token = hw_room_token($pack);
        $time_token = hw_room_time_token($time);
        if ($pack_token === 'ember' && $time_token === 'day') {
            return 'light';
        }
        return 'dark';
    }
}

if (!function_exists('hw_room_fx_current')) {
    /**
     * Server fx tier. QA ?hw_fx=off|lite|full wins. Otherwise full.
     *
     * The head script may still lower an unlocked value to lite before paint.
     *
     * @return string
     */
    function hw_room_fx_current() {
        $qa = hw_room_qa_query_token('hw_fx', ['off', 'lite', 'full']);
        return $qa !== '' ? $qa : 'full';
    }
}

if (!function_exists('hw_room_scene_surfaces')) {
    /**
     * Atmosphere `scene` surfaces. The boot stamps data-hw-time only on these.
     *
     * @return string[]
     */
    function hw_room_scene_surfaces() {
        return ['home', 'auth', 'library', 'weekly-prompt', 'explore', 'collections'];
    }
}

if (!function_exists('hw_room_request_scene_surface')) {
    /**
     * Scene surface for this request, or an empty string.
     *
     * Same detectors as the time stamp, in the same order.
     *
     * @return string
     */
    function hw_room_request_scene_surface() {
        if (function_exists('hw_homepage_is_bleed_page') && hw_homepage_is_bleed_page()) {
            return 'home';
        }
        if (function_exists('is_front_page') && is_front_page()) {
            return 'home';
        }
        if (function_exists('hw_auth_is_page') && hw_auth_is_page()) {
            return 'auth';
        }
        if (function_exists('hw_library_is_page') && hw_library_is_page()) {
            return 'library';
        }
        if (function_exists('is_page') && is_page('library')) {
            return 'library';
        }
        if (function_exists('hw_arena_request_is_hub') && hw_arena_request_is_hub()) {
            return 'weekly-prompt';
        }
        if (function_exists('hw_explore_is_page') && function_exists('did_action') && did_action('wp') && hw_explore_is_page()) {
            return 'explore';
        }
        if (function_exists('hw_collections_react_shell_active') && function_exists('did_action') && did_action('wp') && hw_collections_react_shell_active()) {
            return 'collections';
        }
        return '';
    }
}

if (!function_exists('hw_room_is_scene_request')) {
    /**
     * Scene pages carry data-hw-time. Home, auth, library, the weekly prompt, Explore and Collections.
     *
     * Other pages, including story and the chapter reader, do not.
     *
     * @return bool
     */
    function hw_room_is_scene_request() {
        $surface = hw_room_request_scene_surface();
        return $surface !== '' && in_array($surface, hw_room_scene_surfaces(), true);
    }
}

if (!function_exists('hw_room_set_html_attr')) {
    /**
     * Replace or append one double-quoted html attribute.
     *
     * Values passed here are allowlisted tokens.
     *
     * @param string $output
     * @param string $name
     * @param string $value
     * @return string
     */
    function hw_room_set_html_attr($output, $name, $value) {
        if (!preg_match('/^data-hw-[a-z0-9\-]+$/', $name)) {
            return $output;
        }
        if (function_exists('esc_attr')) {
            $value = esc_attr($value);
        }
        $attr = $name . '="' . $value . '"';
        $pattern = '/\s*' . preg_quote($name, '/') . '=(?:"[^"]*"|\'[^\']*\')/';
        if (preg_match($pattern, $output) === 1) {
            $replaced = preg_replace($pattern, ' ' . $attr, $output, 1);
            return is_string($replaced) ? $replaced : $output;
        }
        $trimmed = trim($output);
        if ($trimmed === '') {
            return $attr;
        }
        return $trimmed . ' ' . $attr;
    }
}

if (!function_exists('hw_room_remove_html_attr')) {
    /**
     * @param string $output
     * @param string $name
     * @return string
     */
    function hw_room_remove_html_attr($output, $name) {
        if (!preg_match('/^data-hw-[a-z0-9\-]+$/', $name)) {
            return $output;
        }
        $pattern = '/\s*' . preg_quote($name, '/') . '=(?:"[^"]*"|\'[^\']*\')/';
        $replaced = preg_replace($pattern, '', $output, 1);
        return is_string($replaced) ? $replaced : $output;
    }
}

if (!function_exists('hw_room_language_attributes')) {
    /**
     * Stamp Room attributes after UiTheme (priority 20).
     *
     * Flag off returns the string unchanged. Flag on replaces data-hw-scheme,
     * re-stamps data-hw-theme="cinder" when that pack applies, adds data-hw-time
     * on scene pages only, adds data-hw-fx, and appends data-hw-room="1" once.
     *
     * @param mixed $output
     * @return mixed
     */
    function hw_room_language_attributes($output) {
        if (!hw_room_request_paint_enabled()) {
            return $output;
        }
        if (!is_string($output)) {
            $output = '';
        }
        $pack = hw_room_pack_current();
        $time = hw_room_time_resolved();
        $scheme = hw_room_scheme_for($pack, $time);
        if ($pack === 'cinder') {
            $output = hw_room_set_html_attr($output, 'data-hw-theme', 'cinder');
        }
        $output = hw_room_set_html_attr($output, 'data-hw-scheme', $scheme);
        if (hw_room_is_scene_request()) {
            $output = hw_room_set_html_attr($output, 'data-hw-time', $time);
        } else {
            $output = hw_room_remove_html_attr($output, 'data-hw-time');
        }
        $output = hw_room_set_html_attr($output, 'data-hw-fx', hw_room_fx_current());
        if (stripos($output, 'data-hw-room=') === false) {
            $output = hw_room_set_html_attr($output, 'data-hw-room', '1');
        }
        return $output;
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
        if (!hw_room_request_paint_enabled() || in_array('hw-room', $classes, true)) {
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
        if (!hw_room_request_paint_enabled()) {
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

if (!function_exists('hw_room_enqueue_kit')) {
    /**
     * Enqueue the shared Room kit after page tokens. No-op when the flag is off.
     *
     * Handle kchw-hw-room is the sheet P1A-02 also extends. Controls live in it now.
     *
     * @return void
     */
    function hw_room_enqueue_kit() {
        if (!hw_room_request_paint_enabled()) {
            return;
        }
        if (!function_exists('wp_enqueue_style') || !function_exists('kchw_hw_child_asset_uri') || !function_exists('kchw_hw_child_asset_ver')) {
            return;
        }
        $relative = 'CSS/HearthWriteRoom.css';
        wp_enqueue_style(
            'kchw-hw-room',
            kchw_hw_child_asset_uri($relative),
            ['kchw-hw-room-tokens'],
            kchw_hw_child_asset_ver($relative)
        );
    }
}

if (!function_exists('hw_room_scene_tokens_version')) {
    /**
     * manifest.json version for the generated scene sheet, or empty.
     *
     * @return string
     */
    function hw_room_scene_tokens_version() {
        $path = hw_room_theme_path('assets/room/dist/manifest.json');
        if ($path === '') {
            return '';
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return '';
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['version']) || is_array($data['version']) || is_object($data['version'])) {
            return '';
        }
        $version = strtolower(trim((string) $data['version']));
        if (preg_match('/^[a-f0-9]{10}$/', $version) !== 1) {
            return '';
        }
        return $version;
    }
}

if (!function_exists('hw_room_enqueue_scene_tokens')) {
    /**
     * Enqueue generated scene tokens on an enabled scene surface.
     *
     * The sheet's selectors are :root[data-hw-room="1"][data-hw-theme][data-hw-time].
     * Those attributes are on <html>. body.hw-room is the class and is not the selector.
     * Flag-off and non-scene requests do not enqueue the file.
     *
     * @return void
     */
    function hw_room_enqueue_scene_tokens() {
        $surface = hw_room_request_scene_surface();
        if ($surface === '' || !in_array($surface, hw_room_scene_surfaces(), true)) {
            return;
        }
        if (!hw_room_surface_enabled($surface)) {
            return;
        }
        if (!function_exists('wp_enqueue_style') || !function_exists('kchw_hw_child_asset_uri')) {
            return;
        }
        $relative = 'assets/room/dist/room-tokens.css';
        if (hw_room_theme_path($relative) === '') {
            return;
        }
        $version = hw_room_scene_tokens_version();
        if ($version === '') {
            return;
        }
        wp_enqueue_style(
            'kchw-hw-room-scene-tokens',
            kchw_hw_child_asset_uri($relative),
            [],
            $version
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

if (!function_exists('hw_room_json')) {
    /**
     * JSON for the boot script. Structural quotes stay so the object literal parses.
     *
     * @param mixed $data
     * @return string
     */
    function hw_room_json($data) {
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        if (function_exists('wp_json_encode')) {
            $json = wp_json_encode($data, $flags);
            if (is_string($json) && $json !== '') {
                return $json;
            }
        }
        $json = json_encode($data, $flags);
        return is_string($json) ? $json : '{}';
    }
}

if (!function_exists('hw_room_boot_payload')) {
    /**
     * Values the head script needs. Pack and preference are allowlisted.
     *
     * @return array{pref:string,day:int,dusk:int,night:int,pack:string,scene:bool,fxLock:bool}
     */
    function hw_room_boot_payload() {
        $bounds = hw_room_time_bounds();
        $pack = hw_room_pack_current();
        if (!in_array($pack, ['ember', 'cinder', 'midnight', 'parchment'], true)) {
            $pack = 'ember';
        }
        return [
            'pref' => hw_room_time_pref(),
            'day' => (int) $bounds['day'],
            'dusk' => (int) $bounds['dusk'],
            'night' => (int) $bounds['night'],
            'pack' => $pack,
            'scene' => hw_room_is_scene_request(),
            'fxLock' => hw_room_qa_query_token('hw_fx', ['off', 'lite', 'full']) !== '',
        ];
    }
}

if (!function_exists('hw_room_boot_script')) {
    /**
     * Synchronous head script. Empty when the Room is off.
     *
     * It re-resolves auto from the local hour, writes hw_tz, lowers fx to lite
     * when a heuristic matches, and removes the ivory hub style when the scheme
     * is dark. It does not call the reader or write reader storage.
     *
     * @return string
     */
    function hw_room_boot_script() {
        if (!hw_room_request_paint_enabled()) {
            return '';
        }
        $json = hw_room_json(hw_room_boot_payload());
        $js = <<<'JS'
(function (c) {
  function run() {
    var hr = (new Date()).getHours();
    var pref = c.pref;
    var time = pref === "day" || pref === "dusk" || pref === "night" ? pref : (hr >= c.day && hr < c.dusk ? "day" : ((hr >= c.dusk && hr < c.night) || (c.day > 0 && hr === c.day - 1) ? "dusk" : "night"));
    var scheme = c.pack === "ember" && time === "day" ? "light" : "dark";
    var el = document.documentElement;
    el.setAttribute("data-hw-scheme", scheme);
    if (c.scene) { el.setAttribute("data-hw-time", time); } else { el.removeAttribute("data-hw-time"); }
    if (scheme === "dark") {
      var ivory = document.getElementById("hw-ivory-hub-canvas");
      if (ivory && ivory.parentNode) { ivory.parentNode.removeChild(ivory); }
    }
    if (!c.fxLock) {
      var lite = false;
      try {
        var m = window.matchMedia;
        if (m && (m("(prefers-reduced-motion: reduce)").matches || m("(prefers-reduced-transparency: reduce)").matches || m("(prefers-contrast: more)").matches)) { lite = true; }
        var n = navigator;
        if ((n.connection && n.connection.saveData) || (typeof n.deviceMemory === "number" && n.deviceMemory <= 2) || (typeof n.hardwareConcurrency === "number" && n.hardwareConcurrency <= 2)) { lite = true; }
      } catch (err) {}
      if (lite) { el.setAttribute("data-hw-fx", "lite"); }
    }
    try {
      var tz = (Intl.DateTimeFormat().resolvedOptions().timeZone) || "";
      if (/^[A-Za-z0-9_+\-\/]{1,64}$/.test(tz)) {
        document.cookie = "hw_tz=" + encodeURIComponent(tz) + ";Path=/;Max-Age=31536000;SameSite=Lax" + (location.protocol === "https:" ? ";Secure" : "");
      }
    } catch (err2) {}
  }
  run();
  window.addEventListener("pageshow", function (ev) { if (ev.persisted) { run(); } });
})(__HW_ROOM_BOOT__);
JS;
        $js = str_replace('__HW_ROOM_BOOT__', $json, $js);
        return "<script id=\"hw-room-boot\">\n" . $js . "</script>\n";
    }
}

if (!function_exists('hw_room_print_boot_script')) {
    /**
     * Print the boot script at wp_head priority 0, after UiTheme's ivory style.
     *
     * @return void
     */
    function hw_room_print_boot_script() {
        $script = hw_room_boot_script();
        if ($script === '') {
            return;
        }
        echo $script; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Payload is JSON_HEX_* encoded. The script body is static.
    }
}

if (!function_exists('hw_room_partial_name')) {
    /**
     * Safe partial slug. Empty when the name could leave dist/partials/.
     *
     * @param mixed $name
     * @return string
     */
    function hw_room_partial_name($name) {
        $name = strtolower(trim((string) $name));
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) !== 1) {
            return '';
        }
        return $name;
    }
}

if (!function_exists('hw_room_svg_is_safe')) {
    /**
     * Built SVG is decorative markup. Reject script and embedded HTML.
     *
     * @param string $svg
     * @return bool
     */
    function hw_room_svg_is_safe($svg) {
        if ($svg === '' || stripos($svg, '<svg') === false) {
            return false;
        }
        if (stripos($svg, '<script') !== false || stripos($svg, 'javascript:') !== false) {
            return false;
        }
        if (preg_match('/\son[a-z]+\s*=/i', $svg) === 1 || stripos($svg, '<foreignObject') !== false) {
            return false;
        }
        return true;
    }
}

if (!function_exists('hw_room_dist_svg')) {
    /**
     * SVG under assets/room/dist, cached with wp_cache by the manifest version.
     *
     * @param string $relative Path relative to dist/, with no directory escape.
     * @return string
     */
    function hw_room_dist_svg($relative) {
        $relative = ltrim(str_replace('\\', '/', (string) $relative), '/');
        if ($relative === '' || strpos($relative, '..') !== false) {
            return '';
        }
        if (preg_match('#^[a-z0-9][a-z0-9./-]*\.svg$#', $relative) !== 1) {
            return '';
        }
        $version = hw_room_scene_tokens_version();
        if ($version === '') {
            $version = '0';
        }
        $cache_key = $version . '|' . $relative;
        if (!isset($GLOBALS['hw_room_dist_file_cache']) || !is_array($GLOBALS['hw_room_dist_file_cache'])) {
            $GLOBALS['hw_room_dist_file_cache'] = [];
        }
        if (isset($GLOBALS['hw_room_dist_file_cache'][$cache_key]) && is_string($GLOBALS['hw_room_dist_file_cache'][$cache_key])) {
            return $GLOBALS['hw_room_dist_file_cache'][$cache_key];
        }
        $group = 'hw_room';
        $wp_key = 'svg_' . md5($cache_key);
        if (function_exists('wp_cache_get')) {
            $cached = wp_cache_get($wp_key, $group);
            if (is_string($cached) && $cached !== '') {
                $GLOBALS['hw_room_dist_file_cache'][$cache_key] = $cached;
                return $cached;
            }
        }
        $path = hw_room_theme_path('assets/room/dist/' . $relative);
        if ($path === '') {
            return '';
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || !hw_room_svg_is_safe($raw)) {
            return '';
        }
        $GLOBALS['hw_room_dist_file_cache'][$cache_key] = $raw;
        if (function_exists('wp_cache_set')) {
            wp_cache_set($wp_key, $raw, $group);
        }
        return $raw;
    }
}

if (!function_exists('hw_room_svg_ensure_aria')) {
    /**
     * Decorative partials are hidden from the accessibility tree.
     *
     * @param string $svg
     * @return string
     */
    function hw_room_svg_ensure_aria($svg) {
        if (stripos($svg, 'aria-hidden=') !== false) {
            return $svg;
        }
        $with = preg_replace('/<svg\b/i', '<svg aria-hidden="true"', $svg, 1);
        return is_string($with) ? $with : $svg;
    }
}

if (!function_exists('hw_room_partial_opt_class')) {
    /**
     * Optional class list from hw_room_partial() opts. Empty when it is not a class token list.
     *
     * @param array<string,mixed> $opts
     * @return string
     */
    function hw_room_partial_opt_class(array $opts) {
        if (!isset($opts['class']) || is_array($opts['class']) || is_object($opts['class'])) {
            return '';
        }
        $class = trim((string) $opts['class']);
        if ($class === '' || preg_match('/^[A-Za-z0-9_-]+(?: [A-Za-z0-9_-]+)*$/', $class) !== 1) {
            return '';
        }
        return $class;
    }
}

if (!function_exists('hw_room_svg_add_class')) {
    /**
     * Append a sanitized class to the root svg.
     *
     * @param string $svg
     * @param string $class
     * @return string
     */
    function hw_room_svg_add_class($svg, $class) {
        if ($class === '') {
            return $svg;
        }
        if (preg_match('/<svg\b[^>]*\bclass="/i', $svg) === 1) {
            $with = preg_replace('/(<svg\b[^>]*\bclass=")([^"]*)(")/i', '$1$2 ' . $class . '$3', $svg, 1);
            return is_string($with) ? $with : $svg;
        }
        $with = preg_replace('/<svg\b/i', '<svg class="' . $class . '"', $svg, 1);
        return is_string($with) ? $with : $svg;
    }
}

if (!function_exists('hw_room_defs_once')) {
    /**
     * Print hw-defs.svg once per request, and only while the Room is on.
     *
     * @return void
     */
    function hw_room_defs_once() {
        if (!hw_room_ui_enabled() || !empty($GLOBALS['hw_room_defs_printed'])) {
            return;
        }
        $svg = hw_room_dist_svg('hw-defs.svg');
        if ($svg === '') {
            return;
        }
        $GLOBALS['hw_room_defs_printed'] = true;
        echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built dist SVG, screened by hw_room_svg_is_safe().
    }
}

if (!function_exists('hw_room_partial')) {
    /**
     * Echo one built partial from dist/partials/<name>.svg.
     *
     * No output when the Room is off, the name is unsafe, or the file is missing.
     * Scene files (scene-*) are not partials; hw_room_scene() renders those.
     * The shared defs sprite is printed once ahead of the first partial.
     * Text is live HTML beside the shape, never an option baked into the SVG.
     *
     * @param string              $name Partial slug, such as paper-note.
     * @param array<string,mixed> $opts Optional `class` (token list only).
     * @return void
     */
    function hw_room_partial($name, array $opts = []) {
        if (!hw_room_ui_enabled()) {
            return;
        }
        $slug = hw_room_partial_name($name);
        if ($slug === '' || strncmp($slug, 'scene-', 6) === 0) {
            return;
        }
        $svg = hw_room_dist_svg('partials/' . $slug . '.svg');
        if ($svg === '') {
            return;
        }
        hw_room_defs_once();
        $svg = hw_room_svg_ensure_aria($svg);
        $svg = hw_room_svg_add_class($svg, hw_room_partial_opt_class($opts));
        echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built dist SVG, screened by hw_room_svg_is_safe().
    }
}

if (!function_exists('hw_room_scene_id')) {
    /**
     * Scene slug. home and home-phone are the built kit. Empty when it is not.
     *
     * @param mixed $scene
     * @return string
     */
    function hw_room_scene_id($scene) {
        $scene = hw_room_partial_name($scene);
        if ($scene === 'home' || $scene === 'home-phone') {
            return $scene;
        }
        return '';
    }
}

if (!function_exists('hw_room_scene_layers')) {
    /**
     * Allow-list of layer names, or null when every layer stays.
     *
     * @param array<string,mixed> $opts
     * @return array<string,bool>|null
     */
    function hw_room_scene_layers(array $opts) {
        if (!array_key_exists('layers', $opts) || !is_array($opts['layers'])) {
            return null;
        }
        $allow = [];
        foreach ($opts['layers'] as $name) {
            $name = strtolower(trim((string) $name));
            if (preg_match('/^[a-z0-9-]+$/', $name) === 1) {
                $allow[$name] = true;
            }
        }
        return $allow;
    }
}

if (!function_exists('hw_room_scene_element_end')) {
    /**
     * Index just after the group that opens at $open.
     *
     * @param string $svg
     * @param int    $open
     * @return int
     */
    function hw_room_scene_element_end($svg, $open) {
        $tag_end = strpos($svg, '>', $open);
        $len = strlen($svg);
        if ($tag_end === false) {
            return $len;
        }
        if ($tag_end > $open && $svg[$tag_end - 1] === '/') {
            return $tag_end + 1;
        }
        $depth = 1;
        $i = $tag_end + 1;
        while ($i < $len && $depth > 0) {
            $next_open = strpos($svg, '<g', $i);
            $next_close = strpos($svg, '</g>', $i);
            if ($next_close === false) {
                return $len;
            }
            $is_group = false;
            if ($next_open !== false && $next_open < $next_close) {
                $ch = ($next_open + 2 < $len) ? $svg[$next_open + 2] : '';
                $is_group = ($ch === ' ' || $ch === '>' || $ch === '/' || $ch === "\n" || $ch === "\r" || $ch === "\t");
            }
            if ($is_group) {
                $depth++;
                $i = $next_open + 2;
                continue;
            }
            $depth--;
            $i = $next_close + 4;
        }
        return $i;
    }
}

if (!function_exists('hw_room_scene_keep_layers')) {
    /**
     * Drop data-hw-layer groups whose name is not in the allow-list.
     *
     * @param string              $svg
     * @param array<string,bool>  $allow
     * @return string
     */
    function hw_room_scene_keep_layers($svg, array $allow) {
        $out = '';
        $cursor = 0;
        $needle = 'data-hw-layer="';
        $needle_len = strlen($needle);
        while (($attr = strpos($svg, $needle, $cursor)) !== false) {
            $start = strrpos(substr($svg, 0, $attr), '<g');
            if ($start === false || $start < $cursor) {
                break;
            }
            if (strpos(substr($svg, $start, $attr - $start), '>') !== false) {
                $cursor = $attr + $needle_len;
                continue;
            }
            $quote = strpos($svg, '"', $attr + $needle_len);
            if ($quote === false) {
                break;
            }
            $name = substr($svg, $attr + $needle_len, $quote - ($attr + $needle_len));
            $end = hw_room_scene_element_end($svg, $start);
            $out .= substr($svg, $cursor, $start - $cursor);
            if (isset($allow[$name])) {
                $out .= substr($svg, $start, $end - $start);
            }
            $cursor = $end;
        }
        return $out . substr($svg, $cursor);
    }
}

if (!function_exists('hw_room_scene_mark_flame')) {
    /**
     * Mark the fireplace flame group. The blur underlay and the motes stay still.
     *
     * @param string $svg
     * @return string
     */
    function hw_room_scene_mark_flame($svg) {
        $from = '<g filter="url(#hw-f-blur1)"><path';
        $to = '<g class="hw-room-flame" filter="url(#hw-f-blur1)"><path';
        return str_replace($from, $to, $svg);
    }
}

if (!function_exists('hw_room_scene_viewbox')) {
    /**
     * viewBox width and height, or null.
     *
     * @param string $svg
     * @return array{w:int,h:int}|null
     */
    function hw_room_scene_viewbox($svg) {
        if (preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $match) !== 1) {
            return null;
        }
        return ['w' => (int) $match[1], 'h' => (int) $match[2]];
    }
}

if (!function_exists('hw_room_scene_pct')) {
    /**
     * Percent of the viewBox, trimmed so the style attribute stays short.
     *
     * @param float $part
     * @param int   $whole
     * @return string
     */
    function hw_room_scene_pct($part, $whole) {
        if ($whole <= 0) {
            return '0';
        }
        $text = number_format(((float) $part / $whole) * 100, 4, '.', '');
        $text = rtrim(rtrim($text, '0'), '.');
        return $text === '' ? '0' : $text;
    }
}

if (!function_exists('hw_room_scene_rect')) {
    /**
     * One reserved rect, or null when the row is not four safe numbers and an id.
     *
     * @param mixed $row
     * @return array{id:string,x:int,y:int,w:int,h:int}|null
     */
    function hw_room_scene_rect($row) {
        if (!is_array($row)) {
            return null;
        }
        $id = isset($row['id']) ? strtolower(trim((string) $row['id'])) : '';
        if (preg_match('/^[a-z0-9-]+$/', $id) !== 1) {
            return null;
        }
        $rect = ['id' => $id];
        foreach (['x', 'y', 'w', 'h'] as $key) {
            if (!isset($row[$key]) || is_array($row[$key]) || is_object($row[$key]) || !is_numeric($row[$key])) {
                return null;
            }
            $n = (int) $row[$key];
            if ((float) $row[$key] !== (float) $n || $n < 0 || $n > 10000) {
                return null;
            }
            $rect[$key] = $n;
        }
        if ($rect['w'] < 1 || $rect['h'] < 1) {
            return null;
        }
        return $rect;
    }
}

if (!function_exists('hw_room_scene_reserved')) {
    /**
     * Reserved text boxes for a scene. Opts override the manifest.
     *
     * @param string              $scene
     * @param array<string,mixed> $opts
     * @return array<int,array{id:string,x:int,y:int,w:int,h:int}>
     */
    function hw_room_scene_reserved($scene, array $opts) {
        $rows = null;
        if (array_key_exists('reserved', $opts)) {
            $rows = is_array($opts['reserved']) ? $opts['reserved'] : [];
        } else {
            $path = hw_room_theme_path('assets/room/dist/manifest.json');
            if ($path === '') {
                return [];
            }
            $raw = file_get_contents($path);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            $key = 'scene-' . $scene;
            $rows = (is_array($data) && isset($data['reserved'][$key]) && is_array($data['reserved'][$key]))
                ? $data['reserved'][$key]
                : [];
        }
        $out = [];
        foreach ($rows as $row) {
            $rect = hw_room_scene_rect($row);
            if ($rect !== null) {
                $out[] = $rect;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_room_save_data_on')) {
    /**
     * True when the request asks for Save-Data.
     *
     * @return bool
     */
    function hw_room_save_data_on() {
        if (!isset($_SERVER['HTTP_SAVE_DATA'])) {
            return false;
        }
        return strtolower(trim((string) $_SERVER['HTTP_SAVE_DATA'])) === 'on';
    }
}

if (!function_exists('hw_room_bookstack_box')) {
    /**
     * Scene-pixel box, or null when a side is missing or out of range.
     *
     * @param mixed $row
     * @return array{x:int,y:int,w:int,h:int}|null
     */
    function hw_room_bookstack_box($row) {
        if (!is_array($row)) {
            return null;
        }
        $box = [];
        foreach (['x', 'y', 'w', 'h'] as $key) {
            if (!isset($row[$key]) || is_array($row[$key]) || is_object($row[$key]) || !is_numeric($row[$key])) {
                return null;
            }
            $n = (int) $row[$key];
            if ((float) $row[$key] !== (float) $n || $n < 0 || $n > 10000) {
                return null;
            }
            $box[$key] = $n;
        }
        if ($box['w'] < 1 || $box['h'] < 1) {
            return null;
        }
        return $box;
    }
}

if (!function_exists('hw_room_bookstack_record')) {
    /**
     * Home book-stack placement from the manifest, or null.
     *
     * @return array<string,mixed>|null
     */
    function hw_room_bookstack_record() {
        $path = hw_room_theme_path('assets/room/dist/manifest.json');
        if ($path === '') {
            return null;
        }
        $raw = file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || !isset($data['props']['bookstack']) || !is_array($data['props']['bookstack'])) {
            return null;
        }
        $prop = $data['props']['bookstack'];
        if (($prop['scene'] ?? '') !== 'home' || ($prop['layer'] ?? '') !== 'desk') {
            return null;
        }
        if (hw_room_bookstack_box($prop['svg'] ?? null) === null) {
            return null;
        }
        $fallback = isset($prop['fallback']) ? (string) $prop['fallback'] : '';
        if ($fallback !== 'partials/prop-bookstack.svg') {
            return null;
        }
        return $prop;
    }
}

if (!function_exists('hw_room_bookstack_attr_url')) {
    /**
     * Absolute or root-relative URL safe to put in src or srcset.
     *
     * @param string $url
     * @return string
     */
    function hw_room_bookstack_attr_url($url) {
        $url = trim((string) $url);
        $absolute = preg_match('#\Ahttps?://[^\s"\'<>]+$#', $url) === 1;
        $rooted = preg_match('#\A/[^\s"\'<>]+$#', $url) === 1;
        if (!$absolute && !$rooted) {
            return '';
        }
        if (function_exists('esc_url')) {
            return (string) esc_url($url);
        }
        return $url;
    }
}

if (!function_exists('hw_room_dist_url')) {
    /**
     * Public URL for a webp or avif under assets/room/dist, or empty.
     *
     * @param string $relative
     * @return string
     */
    function hw_room_dist_url($relative) {
        $relative = ltrim(str_replace('\\', '/', (string) $relative), '/');
        if ($relative === '' || strpos($relative, '..') !== false) {
            return '';
        }
        if (preg_match('#\A[a-z0-9][a-z0-9./-]*\.(?:webp|avif)\z#', $relative) !== 1) {
            return '';
        }
        if (hw_room_theme_path('assets/room/dist/' . $relative) === '') {
            return '';
        }
        if (!function_exists('get_stylesheet_directory_uri')) {
            return '';
        }
        $base = rtrim((string) get_stylesheet_directory_uri(), '/');
        if ($base === '') {
            return '';
        }
        return hw_room_bookstack_attr_url($base . '/assets/room/dist/' . $relative);
    }
}

if (!function_exists('hw_room_bookstack_raster_urls')) {
    /**
     * webp and avif URLs when the manifest raster is present and inside the byte budget.
     *
     * @param mixed $raster
     * @return array{webp:string,avif:string,width:int,height:int,box:array{x:int,y:int,w:int,h:int}}|null
     */
    function hw_room_bookstack_raster_urls($raster) {
        if (!is_array($raster) || hw_room_bookstack_box($raster) === null) {
            return null;
        }
        $width = isset($raster['width']) ? (int) $raster['width'] : 0;
        $height = isset($raster['height']) ? (int) $raster['height'] : 0;
        if ($width < 1 || $height < 1 || $width > 640 || $height > 640) {
            return null;
        }
        $webp_rel = isset($raster['webp']) ? (string) $raster['webp'] : '';
        $webp_path = hw_room_theme_path('assets/room/dist/' . ltrim($webp_rel, '/'));
        if ($webp_path === '') {
            return null;
        }
        $webp_size = filesize($webp_path);
        if ($webp_size === false || $webp_size > 40 * 1024) {
            return null;
        }
        $avif_rel = isset($raster['avif']) ? (string) $raster['avif'] : '';
        $avif_url = '';
        if ($avif_rel !== '') {
            $avif_path = hw_room_theme_path('assets/room/dist/' . ltrim($avif_rel, '/'));
            if ($avif_path === '') {
                return null;
            }
            $avif_size = filesize($avif_path);
            if ($avif_size === false || $avif_size > 25 * 1024) {
                return null;
            }
            $avif_url = hw_room_dist_url($avif_rel);
            if ($avif_url === '') {
                return null;
            }
        }
        $webp_url = hw_room_dist_url($webp_rel);
        if ($webp_url === '') {
            return null;
        }
        $box = hw_room_bookstack_box($raster);
        return [
            'webp' => $webp_url,
            'avif' => $avif_url,
            'width' => $width,
            'height' => $height,
            'box' => $box,
        ];
    }
}

if (!function_exists('hw_room_bookstack_style')) {
    /**
     * Inline placement so the prop sits on the scene without the React stylesheet.
     *
     * @param array{x:int,y:int,w:int,h:int} $box
     * @param int $scene_w
     * @param int $scene_h
     * @return string
     */
    function hw_room_bookstack_style(array $box, $scene_w, $scene_h) {
        return 'position:absolute;left:' . hw_room_scene_pct($box['x'], $scene_w)
            . '%;top:' . hw_room_scene_pct($box['y'], $scene_h)
            . '%;width:' . hw_room_scene_pct($box['w'], $scene_w)
            . '%;height:' . hw_room_scene_pct($box['h'], $scene_h)
            . '%;pointer-events:none';
    }
}

if (!function_exists('hw_room_bookstack_html')) {
    /**
     * One book stack: a picture when a raster URL is passed, otherwise the SVG fallback.
     *
     * The SVG is the path for fx off, fx lite, and Save-Data. Width and height stay
     * on the image or the SVG so the box does not shift.
     *
     * @param array{x:int,y:int,w:int,h:int} $svg_box
     * @param string                         $svg
     * @param int                            $scene_w
     * @param int                            $scene_h
     * @param array{webp:string,avif:string,width:int,height:int,box:array{x:int,y:int,w:int,h:int}}|null $raster
     * @return string
     */
    function hw_room_bookstack_html(array $svg_box, $svg, $scene_w, $scene_h, $raster) {
        if ($svg === '' || !hw_room_svg_is_safe($svg)) {
            return '';
        }
        if (is_array($raster)) {
            $webp = hw_room_bookstack_attr_url($raster['webp']);
            if ($webp === '') {
                $raster = null;
            }
        }
        if (is_array($raster)) {
            $avif = $raster['avif'] === '' ? '' : hw_room_bookstack_attr_url($raster['avif']);
            $style = hw_room_bookstack_style($raster['box'], $scene_w, $scene_h);
            $html = '<div class="hw-room-scene__prop" data-hw-prop="bookstack" aria-hidden="true">';
            $html .= '<picture class="hw-room-scene__prop-raster" style="' . $style . '">';
            if ($avif !== '') {
                $html .= '<source type="image/avif" srcset="' . $avif . '">';
            }
            $html .= '<img src="' . $webp . '" width="' . (int) $raster['width'] . '" height="' . (int) $raster['height'] . '" alt="" decoding="async" style="display:block;width:100%;height:100%;filter:var(--hw-prop-filter)">';
            $html .= '</picture>';
            $html .= '<div class="hw-room-scene__prop-fallback" style="' . hw_room_bookstack_style($svg_box, $scene_w, $scene_h) . '">' . $svg . '</div>';
            $html .= '</div>';
            return $html;
        }
        $style = hw_room_bookstack_style($svg_box, $scene_w, $scene_h);
        return '<div class="hw-room-scene__prop hw-room-scene__prop-fallback" data-hw-prop="bookstack" data-hw-prop-kind="svg" aria-hidden="true" style="' . $style . '">' . $svg . '</div>';
    }
}

if (!function_exists('hw_room_bookstack_markup')) {
    /**
     * Book stack for the home scene, or empty when the desk layer is omitted.
     *
     * @param string              $scene
     * @param array<string,bool>|null $layers
     * @param int                 $scene_w
     * @param int                 $scene_h
     * @return string
     */
    function hw_room_bookstack_markup($scene, $layers, $scene_w, $scene_h) {
        if ($scene !== 'home') {
            return '';
        }
        if (is_array($layers) && !isset($layers['desk'])) {
            return '';
        }
        $prop = hw_room_bookstack_record();
        if ($prop === null) {
            return '';
        }
        $svg_box = hw_room_bookstack_box($prop['svg']);
        if ($svg_box === null) {
            return '';
        }
        $svg = hw_room_dist_svg('partials/prop-bookstack.svg');
        $raster = null;
        if (hw_room_fx_current() === 'full' && !hw_room_save_data_on()) {
            $raster = hw_room_bookstack_raster_urls($prop['raster'] ?? null);
        }
        return hw_room_bookstack_html($svg_box, $svg, $scene_w, $scene_h, $raster);
    }
}

if (!function_exists('hw_room_scene')) {
    /**
     * Echo one built scene inside a fixed aspect box.
     *
     * No output when the Room is off, the scene is unknown, or the file is missing.
     * Text stays in HTML over the reserved slots. The SVG is decorative.
     * Intensities (--hw-lamp, --hw-fire, --hw-shaft) come from the scene token sheet.
     *
     * @param string              $scene home or home-phone.
     * @param array<string,mixed> $opts  Optional layers, reserved, and class.
     * @return void
     */
    function hw_room_scene($scene, array $opts = []) {
        if (!hw_room_ui_enabled()) {
            return;
        }
        $slug = hw_room_scene_id($scene);
        if ($slug === '') {
            return;
        }
        $svg = hw_room_dist_svg('partials/scene-' . $slug . '.svg');
        if ($svg === '' || !hw_room_svg_is_safe($svg)) {
            return;
        }
        $layers = hw_room_scene_layers($opts);
        if ($layers !== null) {
            $svg = hw_room_scene_keep_layers($svg, $layers);
        }
        $svg = hw_room_scene_mark_flame($svg);
        $svg = hw_room_svg_ensure_aria($svg);
        $box = hw_room_scene_viewbox($svg);
        if ($box === null) {
            return;
        }
        hw_room_defs_once();
        $class = 'hw-room-scene';
        $extra = hw_room_partial_opt_class($opts);
        if ($extra !== '') {
            $class .= ' ' . $extra;
        }
        echo '<div class="' . $class . '" data-hw-scene="' . $slug . '" style="aspect-ratio:' . $box['w'] . ' / ' . $box['h'] . '">';
        echo '<div class="hw-room-scene__art" aria-hidden="true">';
        echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built dist SVG, screened by hw_room_svg_is_safe().
        echo '</div>';
        $books = hw_room_bookstack_markup($slug, $layers, $box['w'], $box['h']);
        if ($books !== '') {
            echo $books; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Dist SVG or an allowlisted prop URL.
        }
        $reserved = hw_room_scene_reserved($slug, $opts);
        if ($reserved !== []) {
            echo '<div class="hw-room-scene__slots" aria-hidden="true">';
            foreach ($reserved as $rect) {
                echo '<div class="hw-room-scene__slot" data-hw-reserved="' . $rect['id'] . '" data-hw-box="'
                    . $rect['x'] . ',' . $rect['y'] . ',' . $rect['w'] . ',' . $rect['h']
                    . '" style="left:' . hw_room_scene_pct($rect['x'], $box['w'])
                    . '%;top:' . hw_room_scene_pct($rect['y'], $box['h'])
                    . '%;width:' . hw_room_scene_pct($rect['w'], $box['w'])
                    . '%;height:' . hw_room_scene_pct($rect['h'], $box['h']) . '%"></div>';
            }
            echo '</div>';
        }
        echo '</div>';
    }
}

if (!function_exists('hw_room_pg_color')) {
    /**
     * Six-digit hex, or empty when the value is not a plain colour.
     *
     * @param mixed $value
     * @return string
     */
    function hw_room_pg_color($value) {
        if (!is_string($value)) {
            return '';
        }
        $value = strtolower(trim($value));
        if (preg_match('/^#([0-9a-f]{6})$/', $value, $match) !== 1) {
            return '';
        }
        return '#' . $match[1];
    }
}

if (!function_exists('hw_room_pg_rgb')) {
    /**
     * Comma-separated channels for a colour hw_room_pg_color() accepted.
     *
     * @param string $hex
     * @return string
     */
    function hw_room_pg_rgb($hex) {
        $hex = ltrim($hex, '#');
        return hexdec(substr($hex, 0, 2)) . ', ' . hexdec(substr($hex, 2, 2)) . ', ' . hexdec(substr($hex, 4, 2));
    }
}

if (!function_exists('hw_room_pg_pack_key')) {
    /**
     * Cover-palette key for a pack.
     *
     * ember follows the request scheme. ember_light and ember_dark are explicit.
     * Cinder, midnight and parchment stay dark (D1).
     *
     * @param string $pack
     * @return string
     */
    function hw_room_pg_pack_key($pack) {
        $token = hw_room_token($pack);
        if (in_array($token, ['ember_light', 'ember_dark', 'cinder', 'midnight', 'parchment'], true)) {
            return $token;
        }
        if ($token !== 'ember') {
            return '';
        }
        $scheme = hw_room_scheme_for('ember', hw_room_time_resolved());
        return $scheme === 'light' ? 'ember_light' : 'ember_dark';
    }
}

if (!function_exists('hw_room_pg_colors_for')) {
    /**
     * Channels a page root may override.
     *
     * Ember may take the cover background. Other packs keep the pack background
     * and only take tint and accent. Text stays the pack token.
     * A null or rejected value is an empty string so the token is left alone.
     *
     * @param array<mixed> $palette
     * @param string       $key
     * @return array{bg:string,tint:string,accent:string,on_accent:string}
     */
    function hw_room_pg_colors_for(array $palette, $key) {
        $ember = $key === 'ember_light' || $key === 'ember_dark';
        $colors = [
            'bg' => '',
            'tint' => '',
            'accent' => '',
            'on_accent' => '',
        ];
        if ($ember) {
            $field = $key === 'ember_light' ? 'bg_light' : 'bg_dark';
            $colors['bg'] = hw_room_pg_color($palette[$field] ?? null);
        }
        $colors['tint'] = hw_room_pg_color($palette['tint'] ?? null);
        $accents = isset($palette['accents']) && is_array($palette['accents']) ? $palette['accents'] : [];
        $on_accents = isset($palette['on_accents']) && is_array($palette['on_accents']) ? $palette['on_accents'] : [];
        $colors['accent'] = hw_room_pg_color($accents[$key] ?? null);
        $colors['on_accent'] = hw_room_pg_color($on_accents[$key] ?? null);
        foreach (['bg', 'tint', 'accent'] as $flat) {
            if (!$ember && $flat === 'bg') {
                continue;
            }
            if (isset($palette[$flat]) && is_string($palette[$flat])) {
                $color = hw_room_pg_color($palette[$flat]);
                if ($color !== '') {
                    $colors[$flat] = $color;
                }
            }
        }
        if (isset($palette['on_accent']) && is_string($palette['on_accent'])) {
            $color = hw_room_pg_color($palette['on_accent']);
            if ($color !== '') {
                $colors['on_accent'] = $color;
            }
        }
        return $colors;
    }
}

if (!function_exists('hw_room_pg_style_attr')) {
    /**
     * Sanitized inline style for a page root, or empty when the Room is off.
     *
     * Only --hw-pg-* custom properties are emitted. Anything that is not a
     * six-digit hex is dropped. Callers print the return value as a style
     * attribute on the page root.
     *
     * @param array<mixed> $palette Cover meta or a flat override.
     * @param string       $pack    ember|cinder|midnight|parchment, or an explicit ember_light|ember_dark key.
     * @return string
     */
    function hw_room_pg_style_attr(array $palette, string $pack): string {
        if (!hw_room_ui_enabled()) {
            return '';
        }
        $key = hw_room_pg_pack_key($pack);
        if ($key === '') {
            return '';
        }
        $names = [
            'bg' => 'bg',
            'tint' => 'tint',
            'accent' => 'accent',
            'on_accent' => 'on-accent',
        ];
        $parts = [];
        foreach (hw_room_pg_colors_for($palette, $key) as $channel => $hex) {
            if ($hex === '' || !isset($names[$channel])) {
                continue;
            }
            $parts[] = '--hw-pg-' . $names[$channel] . ':' . $hex;
            $parts[] = '--hw-pg-' . $names[$channel] . '-rgb:' . hw_room_pg_rgb($hex);
        }
        if ($parts === []) {
            return '';
        }
        $style = implode(';', $parts);
        $piece = '--hw-pg-[a-z0-9-]+:(?:#[0-9a-f]{6}|[0-9]{1,3}, [0-9]{1,3}, [0-9]{1,3})';
        if (preg_match('/^' . $piece . '(?:;' . $piece . ')*$/', $style) !== 1) {
            return '';
        }
        return $style;
    }
}

if (!function_exists('hw_room_register_hooks')) {
    /**
     * Register Room stamps. Callbacks no-op while the flag is off.
     *
     * language_attributes runs at 21, after UiTheme's priority 20.
     * The boot script is wp_head priority 0, registered after UiTheme's ivory
     * style, so it can remove that style before paint when the scheme is dark.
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
        add_action('wp_enqueue_scripts', 'hw_room_enqueue_kit', 12);
        add_action('wp_enqueue_scripts', 'hw_room_enqueue_scene_tokens', 11);
        add_action('wp_head', 'hw_room_print_boot_script', 0);
        add_action('wp_head', 'hw_room_preload_cormorant', 1);
    }
}

hw_room_register_hooks();

if (!function_exists('hw_room_card_tint_from_palette')) {
    /**
     * Tint hex from a hw_cover_palette value, or '' when it is missing or unsafe.
     *
     * Accepts the stored JSON string or an already-decoded array. The only
     * accepted tint is a #RGB / #RRGGBB / #RRGGBBAA token so it can be printed
     * as a custom property.
     *
     * @param mixed $raw
     * @return string
     */
    function hw_room_card_tint_from_palette($raw) {
        if (is_string($raw)) {
            $raw = trim($raw);
            if ($raw === '') {
                return '';
            }
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (!is_array($raw)) {
            return '';
        }
        $tint = isset($raw['tint']) ? trim((string) $raw['tint']) : '';
        if (preg_match('/^#(?:[0-9A-Fa-f]{3}|[0-9A-Fa-f]{6}|[0-9A-Fa-f]{8})$/', $tint) !== 1) {
            return '';
        }
        return strtolower($tint);
    }
}

if (!function_exists('hw_room_card_tint_value')) {
    /**
     * Cover tint for a story card, or '' when the Room is off or no palette exists.
     *
     * Reads the existing hw_cover_palette meta. It does not write meta and it
     * does not add the value to any React DTO.
     *
     * @param int $story_id
     * @return string
     */
    function hw_room_card_tint_value($story_id) {
        if (!hw_room_ui_enabled()) {
            return '';
        }
        $story_id = (int) $story_id;
        if ($story_id <= 0 || !function_exists('get_post_meta')) {
            return '';
        }
        $raw = get_post_meta($story_id, 'hw_cover_palette', true);
        return hw_room_card_tint_from_palette($raw);
    }
}

if (!function_exists('hw_room_cover_alt')) {
    /**
     * Accessible cover name. Room on: "Cover of {title}". Flag off: the title.
     *
     * @param string $title
     * @return string
     */
    function hw_room_cover_alt($title) {
        $title = (string) $title;
        if (!hw_room_ui_enabled()) {
            return $title;
        }
        return 'Cover of ' . $title;
    }
}

if (!function_exists('hw_room_render_card_vessel')) {
    /**
     * Geometric empty card slot. Returns false and prints nothing when the Room is off.
     *
     * @return bool True when the vessel was printed.
     */
    function hw_room_render_card_vessel() {
        if (!hw_room_ui_enabled()) {
            return false;
        }
        // Static vessel markup. No user data, no catalog title.
        echo '<article class="hw-home-card hw-home-card--rail hw-card-vessel-slot" aria-hidden="true">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<div class="hw-card-vessel">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<svg class="hw-card-vessel__mark" viewBox="0 0 80 80" aria-hidden="true" focusable="false">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<path d="M40 10 L66 40 L40 70 L14 40 Z" fill="none" stroke="currentColor" stroke-width="1.3"></path>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '<path d="M40 24 L54 40 L40 56 L26 40 Z" fill="currentColor" opacity="0.22"></path>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '</svg></div></article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        return true;
    }
}
