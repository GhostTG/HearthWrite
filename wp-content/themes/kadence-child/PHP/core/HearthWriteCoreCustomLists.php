<?php
/**
 * HearthWrite Core Custom Lists — custom reader lists storage, AJAX, and shortcode.
 * Loaded by HearthWriteCoreFoundation.php. Custom lists only. No default lists.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CUSTOM_LISTS_VERSION')) {
    define('HW_CUSTOM_LISTS_VERSION', '1.1.0');
}

/* ============================================================
   USER KEY
============================================================ */

function hw_lists_reader_key() {
    if (function_exists('hw_current_user_or_guest_key')) {
        return hw_current_user_or_guest_key();
    }

    if (is_user_logged_in()) {
        return 'user_' . get_current_user_id();
    }

    if (empty($_COOKIE['hw_guest_key'])) {
        $key = 'guest_' . wp_generate_uuid4();
        setcookie('hw_guest_key', $key, time() + YEAR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN);
        $_COOKIE['hw_guest_key'] = $key;
    }

    return sanitize_text_field(wp_unslash((string) $_COOKIE['hw_guest_key']));
}

/* ============================================================
   STORAGE
============================================================ */

function hw_custom_lists_option_key() {
    return 'hw_custom_reader_lists_' . md5(hw_lists_reader_key());
}

function hw_parse_custom_list_id($list_id) {
    $list_id = sanitize_text_field((string) $list_id);
    if (strpos($list_id, 'list_') === 0) {
        $list_id = substr($list_id, 5);
    }
    return absint($list_id);
}

function hw_get_user_custom_lists() {
    global $wpdb;
    $reader_key = hw_lists_reader_key();
    $lists_table = hw_table_name('hw_reader_lists');
    $items_table = hw_table_name('hw_reader_list_items');
    $rows = $wpdb->get_results(
        $wpdb->prepare("SELECT id, label, created_at FROM %i WHERE reader_key = %s ORDER BY created_at ASC", $lists_table, $reader_key),
        ARRAY_A
    );
    if (empty($rows)) return [];
    $ids = array_map(function($r){ return (int) $r['id']; }, $rows);
    $in = implode(',', array_fill(0, count($ids), '%d'));
    $item_params = array_merge([$items_table], $ids);
    $items = $wpdb->get_results(
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() placeholder list built with array_fill('%d'); all values bound via prepare().
        $wpdb->prepare("SELECT list_id, story_id FROM %i WHERE list_id IN ({$in})", $item_params),
        ARRAY_A
    );
    $stories_by_list = [];
    foreach (($items ?: []) as $item) {
        $lid = (int) $item['list_id'];
        if (!isset($stories_by_list[$lid])) $stories_by_list[$lid] = [];
        $stories_by_list[$lid][] = (int) $item['story_id'];
    }
    $lists = [];
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $lists['list_' . $id] = [
            'id' => 'list_' . $id,
            'label' => sanitize_text_field((string) $row['label']),
            'stories' => array_values(array_unique(array_map('absint', $stories_by_list[$id] ?? []))),
            'created_at' => sanitize_text_field((string) $row['created_at'])
        ];
    }
    return $lists;
}

function hw_save_user_custom_lists($lists) {
    return true;
}

/* ============================================================
   CREATE CUSTOM LIST
============================================================ */

function hw_create_custom_list($name) {
    global $wpdb;
    $name = sanitize_text_field($name);

    if ($name === '') {
        return false;
    }
    $reader_key = hw_lists_reader_key();
    $table = hw_table_name('hw_reader_lists');
    $now = current_time('mysql');
    $wpdb->insert($table, [
        'reader_key' => $reader_key,
        'label' => $name,
        'created_at' => $now,
        'updated_at' => $now,
    ], ['%s', '%s', '%s', '%s']);
    $id = (int) $wpdb->insert_id;
    if ($id <= 0) return false;
    return ['id' => 'list_' . $id, 'label' => $name, 'stories' => [], 'created_at' => $now];
}

/* ============================================================
   TOGGLE STORY IN CUSTOM LIST
============================================================ */

function hw_toggle_story_in_custom_list($story_id, $list_id) {
    global $wpdb;
    $story_id = absint($story_id);
    $raw_list_id = hw_parse_custom_list_id($list_id);
    if ($raw_list_id <= 0) {
        return false;
    }
    $lists_table = hw_table_name('hw_reader_lists');
    $items_table = hw_table_name('hw_reader_list_items');
    $reader_key = hw_lists_reader_key();
    $exists_list = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE id=%d AND reader_key=%s", $lists_table, $raw_list_id, $reader_key));
    if ($exists_list <= 0) return false;
    $existing = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE list_id=%d AND story_id=%d", $items_table, $raw_list_id, $story_id));
    if ($existing > 0) {
        $wpdb->delete($items_table, ['list_id' => $raw_list_id, 'story_id' => $story_id], ['%d', '%d']);
        $active = false;
    } else {
        $wpdb->insert($items_table, ['list_id' => $raw_list_id, 'story_id' => $story_id, 'created_at' => current_time('mysql')], ['%d', '%d', '%s']);
        update_post_meta($story_id, 'hw_custom_list_add_count', (int) get_post_meta($story_id, 'hw_custom_list_add_count', true) + 1);
        $active = true;
    }
    $stories = $wpdb->get_col($wpdb->prepare("SELECT story_id FROM %i WHERE list_id=%d", $items_table, $raw_list_id));
    $list_row = $wpdb->get_row($wpdb->prepare("SELECT label, created_at FROM %i WHERE id=%d LIMIT 1", $lists_table, $raw_list_id), ARRAY_A);
    $list = [
        'id' => 'list_' . $raw_list_id,
        'label' => sanitize_text_field((string) ($list_row['label'] ?? 'List')),
        'stories' => array_values(array_map('absint', $stories ?: [])),
        'created_at' => sanitize_text_field((string) ($list_row['created_at'] ?? current_time('mysql'))),
    ];
    return [
        'active' => $active,
        'list' => $list,
        'count' => count($list['stories'])
    ];
}

/* ============================================================
   AJAX: GET CUSTOM LISTS
============================================================ */

function hw_ajax_get_custom_lists() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $lists = hw_get_user_custom_lists();

    foreach ($lists as $id => $list) {
        $stories = isset($list['stories']) && is_array($list['stories'])
            ? array_map('absint', $list['stories'])
            : [];

        $lists[$id]['active'] = $story_id ? in_array($story_id, $stories, true) : false;
        $lists[$id]['count'] = count($stories);
    }

    wp_send_json_success([
        'lists' => array_values($lists)
    ]);
}
add_action('wp_ajax_hw_get_custom_lists', 'hw_ajax_get_custom_lists');
add_action('wp_ajax_nopriv_hw_get_custom_lists', 'hw_ajax_get_custom_lists');

/* ============================================================
   AJAX: CREATE CUSTOM LIST
============================================================ */

function hw_ajax_create_custom_list() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('create_list', 15, 300);
    }

    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash((string) $_POST['name'])) : '';

    if ($name === '') {
        wp_send_json_error(['message' => 'Please enter a list name.']);
    }

    $list = hw_create_custom_list($name);

    if (!$list) {
        wp_send_json_error(['message' => 'Could not create list.']);
    }

    wp_send_json_success([
        'list' => $list
    ]);
}
add_action('wp_ajax_hw_create_custom_list', 'hw_ajax_create_custom_list');
add_action('wp_ajax_nopriv_hw_create_custom_list', 'hw_ajax_create_custom_list');

/* ============================================================
   AJAX: TOGGLE STORY IN CUSTOM LIST
============================================================ */

function hw_ajax_toggle_custom_list_story() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $list_id = isset($_POST['list_id']) ? sanitize_key($_POST['list_id']) : '';

    if (!$story_id || get_post_type($story_id) !== 'story') {
        wp_send_json_error(['message' => 'Invalid story.']);
    }

    if ($list_id === '') {
        wp_send_json_error(['message' => 'Invalid list.']);
    }

    $result = hw_toggle_story_in_custom_list($story_id, $list_id);

    if (!$result) {
        wp_send_json_error(['message' => 'List not found.']);
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_hw_toggle_custom_list_story', 'hw_ajax_toggle_custom_list_story');
add_action('wp_ajax_nopriv_hw_toggle_custom_list_story', 'hw_ajax_toggle_custom_list_story');

/* ============================================================
   SHORTCODE: USER CUSTOM LIBRARY
============================================================ */

function hw_custom_library_shortcode() {
    $lists = hw_get_user_custom_lists();

    ob_start();
    echo '<div class="hw-user-library hw-custom-library">';
    if (!empty($lists)) {
        foreach ($lists as $list) {
            echo '<div class="hw-library-group"><h3>', esc_html($list['label']), '</h3>';
            if (!empty($list['stories'])) {
                echo '<ul>';
                foreach ($list['stories'] as $story_id) {
                    if (get_post_status($story_id) === 'publish') {
                        echo '<li><a href="', esc_url(get_permalink($story_id)), '">', esc_html(get_the_title($story_id)), '</a></li>';
                    }
                }
                echo '</ul>';
            } else {
                echo '<p>No stories in this list yet.</p>';
            }
            echo '</div>';
        }
    } else {
        echo '<p>No custom lists yet.</p>';
    }
    echo '</div>';

    return ob_get_clean();
}
add_shortcode('hw_custom_library', 'hw_custom_library_shortcode');
