<?php
/**
 * Split module from HearthWriteNotifications.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_hw_notifications_mark_read', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    global $wpdb;
    $t = hw_notifications_table();
    $key = 'user_' . get_current_user_id();
    $wpdb->query($wpdb->prepare(
        "UPDATE %i SET read_at=%s WHERE reader_key=%s AND read_at IS NULL",
        $t,
        current_time('mysql'),
        $key
    ));
    hw_notifications_invalidate_unread_cache($key);
    wp_send_json_success(['unread' => 0]);
});

add_action('wp_ajax_hw_notifications_save_prefs', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $raw = isset($_POST['prefs']) ? sanitize_text_field(wp_unslash((string) $_POST['prefs'])) : '';
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        $input = is_array($decoded) ? $decoded : [];
    } else {
        $input = [];
        foreach (hw_notifications_pref_catalog() as $key => $def) {
            $input[$key] = !empty($_POST[$key]);
        }
    }
    $prefs = hw_notifications_save_user_prefs(get_current_user_id(), $input);
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log(get_current_user_id(), 'notifications_prefs_save', []);
    }
    wp_send_json_success(['prefs' => $prefs]);
});

add_action('rest_api_init', static function () {
    register_rest_route('hearthwrite/v1', '/story-notify-pref', [
        'methods' => 'POST',
        'permission_callback' => static function (WP_REST_Request $req) {
            if (!is_user_logged_in()) {
                return false;
            }
            $wp_nonce = (string) $req->get_header('X-WP-Nonce');
            if ($wp_nonce !== '' && wp_verify_nonce($wp_nonce, 'wp_rest')) {
                return true;
            }
            $nonce = (string) ($req->get_header('X-HW-Nonce') ?: $req->get_param('nonce'));
            return $nonce !== '' && (bool) wp_verify_nonce($nonce, 'hw_story_nonce');
        },
        'callback' => static function (WP_REST_Request $req) {
            $story_id = absint($req->get_param('story_id'));
            if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
                return new WP_Error('invalid_story', __('Invalid story.', 'default'), ['status' => 400]);
            }
            if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('story_notify_pref', 30, 60)) {
                return new WP_Error('rate_limited', __('Too many requests; try again shortly.', 'default'), ['status' => 429]);
            }
            $mode = sanitize_key((string) $req->get_param('mode'));
            $saved = hw_story_save_notify_cadence_for_user(get_current_user_id(), $story_id, $mode);
            return rest_ensure_response([
                'story_id' => $story_id,
                'mode' => $saved,
                'label' => hw_story_notify_cadence_label($saved),
            ]);
        },
    ]);
});

