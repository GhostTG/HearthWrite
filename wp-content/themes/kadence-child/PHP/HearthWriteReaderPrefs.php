<?php
/**
 * Reader preferences — sync typography/theme for logged-in users.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_reader_prefs_meta_key')) {
    function hw_reader_prefs_meta_key() {
        return 'hw_reader_prefs_v1';
    }
}

if (!function_exists('hw_reader_prefs_get')) {
    function hw_reader_prefs_get($user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return [];
        }
        $raw = get_user_meta($user_id, hw_reader_prefs_meta_key(), true);
        return is_array($raw) ? $raw : [];
    }
}

if (!function_exists('hw_reader_prefs_save')) {
    function hw_reader_prefs_save($user_id, array $prefs) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return false;
        }
        $allowed = [];
        if (isset($prefs['fontScale'])) {
            $allowed['fontScale'] = max(0.75, min(1.5, (float) $prefs['fontScale']));
        }
        if (isset($prefs['lineHeight'])) {
            $allowed['lineHeight'] = max(1.2, min(2.2, (float) $prefs['lineHeight']));
        }
        if (isset($prefs['widthPreset'])) {
            $allowed['widthPreset'] = sanitize_key((string) $prefs['widthPreset']);
        }
        if (isset($prefs['theme'])) {
            $allowed['theme'] = sanitize_key((string) $prefs['theme']);
        }
        if (isset($prefs['distractionFree'])) {
            $allowed['distractionFree'] = !empty($prefs['distractionFree']);
        }
        /* Room reader custom readers: a capped, sanitised list in this same meta. */
        if (isset($prefs['presets']) && function_exists('hw_room_reader_sanitize_presets')) {
            $allowed['presets'] = hw_room_reader_sanitize_presets($prefs['presets']);
        }
        if (isset($prefs['activePreset'])) {
            $allowed['activePreset'] = substr(sanitize_key((string) $prefs['activePreset']), 0, 24);
        }
        $existing = hw_reader_prefs_get($user_id);
        update_user_meta($user_id, hw_reader_prefs_meta_key(), array_merge($existing, $allowed));
        return true;
    }
}

add_action('wp_ajax_hw_save_reader_prefs', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('save_reader_prefs', 30, 60);
    }
    $prefs = isset($_POST['prefs']) ? json_decode(wp_unslash((string) $_POST['prefs']), true) : [];
    if (!is_array($prefs)) {
        wp_send_json_error(['message' => 'Invalid prefs'], 400);
    }
    hw_reader_prefs_save(get_current_user_id(), $prefs);
    wp_send_json_success(['prefs' => hw_reader_prefs_get(get_current_user_id())]);
});

add_action('wp_ajax_hw_get_reader_prefs', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    wp_send_json_success(['prefs' => hw_reader_prefs_get(get_current_user_id())]);
});

add_action('wp_enqueue_scripts', static function () {
    if (!is_user_logged_in() || !is_singular('chapter')) {
        return;
    }
    $prefs = hw_reader_prefs_get();
    if (!$prefs) {
        return;
    }
    wp_add_inline_script(
        'hw-chapter-reader',
        'window.HWReaderPrefsServer=' . wp_json_encode($prefs) . ';',
        'before'
    );
}, 25);
