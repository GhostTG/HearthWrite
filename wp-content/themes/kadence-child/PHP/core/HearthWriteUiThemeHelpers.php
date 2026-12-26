<?php
/**
 * Split module from HearthWriteUiTheme.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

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

