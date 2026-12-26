<?php
/**
 * Split module from HearthWriteMessages.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_hw_dm_mark_read', static function () {
    $uid = hw_messages_ajax_require();
    $conv_id = isset($_POST['conversation_id']) ? absint($_POST['conversation_id']) : 0;
    $msg_id = isset($_POST['message_id']) ? absint($_POST['message_id']) : 0;
    hw_dm_mark_read($conv_id, $uid, $msg_id);
    wp_send_json_success([
        'unread_total' => hw_dm_unread_count_for_user($uid),
    ]);
});

add_action('wp_ajax_hw_dm_unread_count', static function () {
    $uid = hw_messages_ajax_require();
    wp_send_json_success(['count' => hw_dm_unread_count_for_user($uid)]);
});

add_action('wp_ajax_hw_dm_start', static function () {
    $uid = hw_messages_ajax_require();
    $target = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    if (!hw_dm_can_message($uid, $target, false)) {
        wp_send_json_error(['message' => __('Cannot message this member.', 'default')], 403);
    }
    $conv = hw_dm_conversation_find_or_create($uid, $target);
    if (!$conv) {
        wp_send_json_error(['message' => __('Could not start conversation.', 'default')], 500);
    }
    wp_send_json_success([
        'conversation_id' => (int) $conv['id'],
        'other' => function_exists('hw_social_user_card') ? hw_social_user_card($target) : ['id' => $target],
    ]);
});

add_action('wp_ajax_hw_dm_edit', static function () {
    $uid = hw_messages_ajax_require();
    $msg_id = isset($_POST['message_id']) ? absint($_POST['message_id']) : 0;
    $body = isset($_POST['body']) ? sanitize_textarea_field(wp_unslash((string) $_POST['body'])) : '';
    $res = hw_dm_edit_message($uid, $msg_id, $body);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['error'] ?? __('Could not edit.', 'default'))], 400);
    }
    $cid = (int) ($res['conversation_id'] ?? 0);
    wp_send_json_success([
        'ok' => true,
        'conversation_id' => $cid,
        'messages' => $cid > 0 ? hw_dm_messages_list($cid, $uid, 0, 50) : [],
        'threads' => hw_dm_threads_for_user($uid, 40),
    ]);
});

add_action('wp_ajax_hw_dm_delete', static function () {
    $uid = hw_messages_ajax_require();
    $msg_id = isset($_POST['message_id']) ? absint($_POST['message_id']) : 0;
    $res = hw_dm_delete_message($uid, $msg_id);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['error'] ?? __('Could not delete.', 'default'))], 400);
    }
    $cid = (int) ($res['conversation_id'] ?? 0);
    wp_send_json_success([
        'ok' => true,
        'conversation_id' => $cid,
        'messages' => $cid > 0 ? hw_dm_messages_list($cid, $uid, 0, 50) : [],
        'threads' => hw_dm_threads_for_user($uid, 40),
    ]);
});

add_filter('hw_global_nav_dm_unread_count', static function ($count, $user_id) {
    if (!function_exists('hw_social_messaging_enabled') || !hw_social_messaging_enabled()) {
        return 0;
    }
    return hw_dm_unread_count_for_user($user_id);
}, 10, 2);

if (!function_exists('hw_global_nav_dm_unread_count')) {
    /**
     * @return mixed
     * @param mixed $user_id
     */
    function hw_global_nav_dm_unread_count($user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return 0;
        }
        return max(0, (int) apply_filters('hw_global_nav_dm_unread_count', 0, $user_id));
    }
}

if (!function_exists('hw_messages_is_page')) {
    /**
     * @return mixed
     */
    function hw_messages_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        return $post->post_name === 'messages'
            || has_shortcode((string) $post->post_content, 'hearthwrite_messages');
    }
}

if (!function_exists('hw_messages_format_thread_time')) {
    /**
     * @return mixed
     * @param mixed $mysql_datetime
     */
    function hw_messages_format_thread_time($mysql_datetime) {
        if (function_exists('hw_notifications_relative_time')) {
            return hw_notifications_relative_time($mysql_datetime);
        }
        $ts = strtotime((string) $mysql_datetime);
        if (!$ts) {
            return '';
        }
        return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $ts);
    }
}


/**
 * @return mixed
 */
function hw_messages_load_php_render() {
    static $loaded = false;
    if ($loaded || function_exists('hw_messages_shortcode_php')) {
        $loaded = true;
        return;
    }
    $path = __DIR__ . '/HearthWriteMessagesRender.php';
    if (is_readable($path)) {
        require_once $path;
    }
    $loaded = true;
}

if (!function_exists('hw_messages_shortcode')) {
    /**
     * @return mixed
     */
    function hw_messages_shortcode() {
        if (function_exists('hw_messages_react_enabled') && hw_messages_react_enabled()) {
            if (function_exists('hw_messages_prepare_react_island_assets')) {
                hw_messages_prepare_react_island_assets();
            }
            if (function_exists('hw_messages_render_react_island_markup')) {
                return hw_messages_render_react_island_markup();
            }
        }
        hw_messages_load_php_render();
        if (function_exists('hw_messages_shortcode_php')) {
            return hw_messages_shortcode_php();
        }
        return '';
    }
}
add_shortcode('hearthwrite_messages', 'hw_messages_shortcode');



if (!function_exists('hw_messages_enqueue_styles')) {
    /**
     * @return mixed
     */
    function hw_messages_enqueue_styles() {
        static $done = false;
        if ($done) {
            return;
        }
        if (
            function_exists('hw_messages_react_enabled') && hw_messages_react_enabled()
            && function_exists('hw_messages_is_page') && hw_messages_is_page()
        ) {
            return;
        }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $css = $dir . 'CSS/HearthWriteMessages.css';
        if (!is_readable($css)) {
            return;
        }
        $deps = [];
        if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
            $deps[] = 'kchw-hw-design-tokens';
        }
        if (wp_style_is('kchw-hw-controls', 'registered') || wp_style_is('kchw-hw-controls', 'enqueued')) {
            $deps[] = 'kchw-hw-controls';
        }
        wp_enqueue_style('hearthwrite-messages', $uri . 'CSS/HearthWriteMessages.css', $deps, (string) filemtime($css));
        $done = true;
    }
}

if (!function_exists('hw_messages_enqueue_assets')) {
    /**
     * @return void
     */
    function hw_messages_enqueue_assets() {
        if (!hw_social_messaging_enabled()) {
            return;
        }
        $on_page = function_exists('hw_messages_is_page') && hw_messages_is_page();
        if ($on_page) {
            if (function_exists('hw_messages_react_enabled') && hw_messages_react_enabled()) {
                return;
            }
            hw_messages_enqueue_styles();
            $dir = trailingslashit(get_stylesheet_directory());
            $uri = trailingslashit(get_stylesheet_directory_uri());
            $js = $dir . 'JS/HearthWriteMessages.js';
            if (is_readable($js) && is_user_logged_in()) {
                $deps = [];
                if (wp_script_is('kchw-hw-toast', 'registered') || wp_script_is('kchw-hw-toast', 'enqueued')) {
                    $deps[] = 'kchw-hw-toast';
                }
                wp_enqueue_script('hearthwrite-messages', $uri . 'JS/HearthWriteMessages.js', $deps, (string) filemtime($js), true);
                wp_localize_script('hearthwrite-messages', 'hwMessages', [
                    'ajax' => admin_url('admin-ajax.php'),
                    'i18n' => [
                        'sendFailed' => __('Could not send message.', 'default'),
                        'loadFailed' => __('Could not load messages.', 'default'),
                        'emptyThread' => __('Say hello — your first message starts the conversation.', 'default'),
                        'deleted' => __('(message removed)', 'default'),
                        'today' => __('Today', 'default'),
                        'yesterday' => __('Yesterday', 'default'),
                    ],
                ]);
            }
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_messages_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (function_exists('hw_messages_is_page') && hw_messages_is_page()) {
        $classes[] = 'hw-messages-page';
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

if (!function_exists('hw_social_enqueue_profile_assets')) {
    /**
     * @return void
     */
    function hw_social_enqueue_profile_assets() {
        if (!hw_social_messaging_enabled() || !is_user_logged_in()) {
            return;
        }
        if (!function_exists('hw_profile_is_page') || !hw_profile_is_page()) {
            return;
        }
        if (function_exists('hw_messages_enqueue_styles')) {
            hw_messages_enqueue_styles();
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $js = $dir . '/JS/HearthWriteSocial.js';
        if (is_readable($js)) {
            wp_enqueue_script('hearthwrite-social', $uri . '/JS/HearthWriteSocial.js', [], (string) filemtime($js), true);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_social_enqueue_profile_assets', 100);

