<?php
/**
 * HearthWrite Core Custom Lists — custom reader lists storage, AJAX, and shortcode.
 * Loaded by HearthWriteCoreFoundation.php. Custom lists only. No default lists.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CUSTOM_LISTS_VERSION')) {
    define('HW_CUSTOM_LISTS_VERSION', '1.3.0');
}

/** @return void */
function hw_custom_lists_ensure_rec_columns() {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    if (get_option('hw_custom_lists_schema_v', '') === HW_CUSTOM_LISTS_VERSION) {
        return;
    }
    global $wpdb;
    $lists_table = hw_table_name('hw_reader_lists');
    $items_table = hw_table_name('hw_reader_list_items');
    $lists_ok = function_exists('hw_table_exists')
        ? hw_table_exists($lists_table)
        : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lists_table)) === $lists_table);
    if (!$lists_ok) {
        return;
    }
    $cols = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $lists_table));
    if (is_array($cols)) {
        if (!in_array('description', $cols, true)) {
            $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD COLUMN description VARCHAR(280) NOT NULL DEFAULT '' AFTER label", $lists_table));
        }
        if (!in_array('is_public', $cols, true)) {
            $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 0 AFTER description", $lists_table));
            $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD KEY idx_public (is_public, updated_at)", $lists_table));
        }
    }
    $items_ok = function_exists('hw_table_exists')
        ? hw_table_exists($items_table)
        : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $items_table)) === $items_table);
    if ($items_ok) {
        $icols = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $items_table));
        if (is_array($icols)) {
            if (!in_array('note', $icols, true)) {
                $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD COLUMN note VARCHAR(280) NOT NULL DEFAULT '' AFTER story_id", $items_table));
            }
            if (!in_array('position', $icols, true)) {
                $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD COLUMN position INT NOT NULL DEFAULT 0 AFTER note", $items_table));
            }
        }
    }
    update_option('hw_custom_lists_schema_v', HW_CUSTOM_LISTS_VERSION, false);
}

/**
 * @param int|string $raw_id
 * @return string
 */
function hw_custom_list_share_url($raw_id) {
    $raw_id = absint($raw_id);
    if ($raw_id <= 0) {
        return home_url('/collections/');
    }
    $base = function_exists('hw_get_page_url_by_path')
        ? (string) hw_get_page_url_by_path('collections', '/collections/')
        : home_url('/collections/');
    return add_query_arg('rec_list', $raw_id, $base);
}

/* ============================================================
   USER KEY
============================================================ */

/** @return string */
function hw_lists_reader_key() {
    if (function_exists('hw_current_user_or_guest_key')) {
        return hw_current_user_or_guest_key();
    }

    if (is_user_logged_in()) {
        return 'user_' . get_current_user_id();
    }

    if (empty($_COOKIE['hw_guest_key'])) {
        $key = 'guest_' . wp_generate_uuid4();
        setcookie('hw_guest_key', $key, time() + YEAR_IN_SECONDS, defined('COOKIEPATH') ? COOKIEPATH : '/', defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '');
        $_COOKIE['hw_guest_key'] = $key;
    }

    return sanitize_text_field(wp_unslash((string) $_COOKIE['hw_guest_key']));
}

/* ============================================================
   STORAGE
============================================================ */

/** @return string */
function hw_custom_lists_option_key() {
    return 'hw_custom_reader_lists_' . md5(hw_lists_reader_key());
}

/**
 * @param int|string $list_id
 * @return int
 */
function hw_parse_custom_list_id($list_id) {
    $list_id = sanitize_text_field((string) $list_id);
    if (strpos($list_id, 'list_') === 0) {
        $list_id = substr($list_id, 5);
    }
    return absint($list_id);
}

/** @return array<string, array<string, mixed>> */
function hw_get_user_custom_lists() {
    hw_custom_lists_ensure_rec_columns();
    global $wpdb;
    $reader_key = hw_lists_reader_key();
    $lists_table = hw_table_name('hw_reader_lists');
    $items_table = hw_table_name('hw_reader_list_items');
    $rows = $wpdb->get_results(
        $wpdb->prepare("SELECT id, label, description, is_public, created_at FROM %i WHERE reader_key = %s ORDER BY created_at ASC", $lists_table, $reader_key),
        ARRAY_A
    );
    if (empty($rows)) return [];
    $ids = array_map(function($r){ return (int) $r['id']; }, $rows);
    $in = implode(',', array_fill(0, count($ids), '%d'));
    $item_params = array_merge([$items_table], $ids);
    $items = $wpdb->get_results(
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() placeholder list built with array_fill('%d'); all values bound via prepare().
        $wpdb->prepare("SELECT list_id, story_id, note, position FROM %i WHERE list_id IN ({$in}) ORDER BY position ASC, created_at ASC, id ASC", $item_params),
        ARRAY_A
    );
    $stories_by_list = [];
    $notes_by_list = [];
    foreach (($items ?: []) as $item) {
        $lid = (int) $item['list_id'];
        $sid = (int) $item['story_id'];
        if (!isset($stories_by_list[$lid])) $stories_by_list[$lid] = [];
        $stories_by_list[$lid][] = $sid;
        $note_txt = trim(sanitize_text_field((string) ($item['note'] ?? '')));
        if ($note_txt !== '' && $sid > 0) {
            if (!isset($notes_by_list[$lid])) $notes_by_list[$lid] = [];
            $notes_by_list[$lid][(string) $sid] = $note_txt;
        }
    }
    $lists = [];
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $lists['list_' . $id] = [
            'id' => 'list_' . $id,
            'raw_id' => $id,
            'label' => sanitize_text_field((string) $row['label']),
            'description' => sanitize_text_field((string) ($row['description'] ?? '')),
            'is_public' => !empty($row['is_public']),
            'share_url' => hw_custom_list_share_url($id),
            'stories' => array_values(array_unique(array_map('absint', $stories_by_list[$id] ?? []))),
            'notes' => $notes_by_list[$id] ?? [],
            'created_at' => sanitize_text_field((string) $row['created_at'])
        ];
    }
    return $lists;
}

/**
 * @param array<string, array<string, mixed>> $lists
 * @return bool
 */
function hw_save_user_custom_lists($lists) {
    return true;
}

/* ============================================================
   CREATE CUSTOM LIST
============================================================ */

/**
 * @param string $name
 * @return array<string, mixed>|false
 */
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
    return [
        'id' => 'list_' . $id,
        'raw_id' => $id,
        'label' => $name,
        'description' => '',
        'is_public' => false,
        'share_url' => hw_custom_list_share_url($id),
        'stories' => [],
        'notes' => [],
        'created_at' => $now,
    ];
}

/* ============================================================
   TOGGLE STORY IN CUSTOM LIST
============================================================ */

/**
 * @param int        $story_id
 * @param int|string $list_id
 * @return array<string, mixed>|false
 */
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
        hw_custom_lists_ensure_rec_columns();
        $max_pos = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(position), 0) FROM %i WHERE list_id=%d", $items_table, $raw_list_id));
        $wpdb->insert(
            $items_table,
            ['list_id' => $raw_list_id, 'story_id' => $story_id, 'position' => $max_pos + 1, 'created_at' => current_time('mysql')],
            ['%d', '%d', '%d', '%s']
        );
        update_post_meta($story_id, 'hw_custom_list_add_count', (int) get_post_meta($story_id, 'hw_custom_list_add_count', true) + 1);
        $active = true;
    }
    $stories = $wpdb->get_col($wpdb->prepare("SELECT story_id FROM %i WHERE list_id=%d ORDER BY position ASC, created_at ASC, id ASC", $items_table, $raw_list_id));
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

/** @return void */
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

/** @return void */
function hw_ajax_create_custom_list() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('create_list', 15, 300);
    }

    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash((string) $_POST['name'])) : '';

    if ($name === '') {
        wp_send_json_error(['message' => 'Please enter a list name.']);
    }

    $uid = get_current_user_id();
    $cap = function_exists('hw_premium_custom_shelf_cap') ? hw_premium_custom_shelf_cap($uid) : 5;
    if ($cap > 0) {
        $existing_lists = hw_get_user_custom_lists();
        if (is_array($existing_lists) && count($existing_lists) >= $cap) {
            wp_send_json_error([
                'code' => 'shelf_cap_reached',
                'cap' => $cap,
                'message' => sprintf(__('Free accounts can create up to %d custom shelves. Upgrade to Reader Premium for unlimited shelves.', 'default'), $cap),
            ], 403);
        }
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
   DELETE & REORDER CUSTOM LISTS
============================================================ */

/**
 * Permanently delete a custom list and its items for the current reader.
 *
 * @param int|string $list_id
 * @return bool
 */
function hw_delete_custom_list($list_id) {
    global $wpdb;
    $raw_list_id = hw_parse_custom_list_id($list_id);
    if ($raw_list_id <= 0) {
        return false;
    }
    $lists_table = hw_table_name('hw_reader_lists');
    $items_table = hw_table_name('hw_reader_list_items');
    $reader_key = hw_lists_reader_key();
    $owner = (int) $wpdb->get_var(
        $wpdb->prepare("SELECT COUNT(*) FROM %i WHERE id = %d AND reader_key = %s", $lists_table, $raw_list_id, $reader_key)
    );
    if ($owner <= 0) {
        return false;
    }
    $wpdb->delete($items_table, ['list_id' => $raw_list_id], ['%d']);
    $deleted = $wpdb->delete($lists_table, ['id' => $raw_list_id, 'reader_key' => $reader_key], ['%d', '%s']);
    return (bool) $deleted;
}

/**
 * Persist explicit story order (`position` 1..N) for a reader-owned custom list.
 *
 * @param int|string        $list_id
 * @param array<int, mixed> $ordered_story_ids
 * @return bool
 */
function hw_reorder_custom_list_items($list_id, array $ordered_story_ids) {
    hw_custom_lists_ensure_rec_columns();
    global $wpdb;
    $raw_list_id = hw_parse_custom_list_id($list_id);
    if ($raw_list_id <= 0) {
        return false;
    }
    $lists_table = hw_table_name('hw_reader_lists');
    $items_table = hw_table_name('hw_reader_list_items');
    $reader_key = hw_lists_reader_key();
    $owner = (int) $wpdb->get_var(
        $wpdb->prepare("SELECT COUNT(*) FROM %i WHERE id = %d AND reader_key = %s", $lists_table, $raw_list_id, $reader_key)
    );
    if ($owner <= 0) {
        return false;
    }
    $clean_ids = array_values(array_unique(array_filter(array_map('absint', $ordered_story_ids))));
    $pos = 1;
    foreach ($clean_ids as $sid) {
        $wpdb->update(
            $items_table,
            ['position' => $pos],
            ['list_id' => $raw_list_id, 'story_id' => $sid],
            ['%d'],
            ['%d', '%d']
        );
        $pos++;
    }
    $wpdb->update($lists_table, ['updated_at' => current_time('mysql')], ['id' => $raw_list_id, 'reader_key' => $reader_key], ['%s'], ['%d', '%s']);
    return true;
}

/** @return void */
function hw_ajax_delete_custom_list() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('delete_list', 20, 300);
    }
    $list_id = isset($_POST['list_id']) ? sanitize_text_field(wp_unslash((string) $_POST['list_id'])) : '';
    $raw_id = hw_parse_custom_list_id($list_id);
    if ($raw_id <= 0) {
        wp_send_json_error(['message' => __('Invalid list.', 'default')], 400);
    }
    if (!hw_delete_custom_list($raw_id)) {
        wp_send_json_error(['message' => __('List not found or you do not own it.', 'default')], 403);
    }
    wp_send_json_success([
        'deleted' => true,
        'list_id' => 'list_' . $raw_id,
        'raw_id' => $raw_id,
    ]);
}
add_action('wp_ajax_hw_delete_custom_list', 'hw_ajax_delete_custom_list');
add_action('wp_ajax_nopriv_hw_delete_custom_list', 'hw_ajax_delete_custom_list');

/* ============================================================
   AJAX: TOGGLE STORY IN CUSTOM LIST
============================================================ */

/** @return void */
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

/** @return string */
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

/* ============================================================
   PUBLIC CURATED REC LISTS + REST ROUTES
============================================================ */

/**
 * @param array<int, int|string> $story_ids
 * @param int                    $limit
 * @return array<int, array<string, mixed>>
 */
function hw_rec_list_hydrate_cards(array $story_ids, $limit = 40) {
    $clean = [];
    foreach ($story_ids as $sid) {
        $sid = absint($sid);
        if ($sid > 0 && get_post_status($sid) === 'publish' && get_post_type($sid) === 'story') {
            $clean[] = $sid;
        }
    }
    $clean = array_slice(array_values(array_unique($clean)), 0, max(1, (int) $limit));
    if (empty($clean)) {
        return [];
    }
    if (function_exists('hw_home_hydrate_snapshot_ids')) {
        return hw_home_hydrate_snapshot_ids($clean, count($clean));
    }
    if (function_exists('hw_library_react_cards_from_ids')) {
        return hw_library_react_cards_from_ids($clean, count($clean));
    }
    $cards = [];
    foreach ($clean as $sid) {
        $author_id = (int) get_post_field('post_author', $sid);
        $cards[] = [
            'id' => $sid,
            'title' => (string) get_the_title($sid),
            'url' => (string) get_permalink($sid),
            'cover' => (string) (get_the_post_thumbnail_url($sid, 'medium_large') ?: ''),
            'author' => (string) get_the_author_meta('display_name', $author_id),
        ];
    }
    return $cards;
}

/**
 * @param string $reader_key
 * @return array<string, mixed>
 */
function hw_rec_list_curator_info($reader_key) {
    $reader_key = (string) $reader_key;
    if (strpos($reader_key, 'user_') === 0) {
        $uid = (int) substr($reader_key, 5);
        if ($uid > 0) {
            $u = get_user_by('id', $uid);
            if ($u) {
                return [
                    'name' => (string) ($u->display_name ?: $u->user_login),
                    'url' => function_exists('hw_profile_url_for_user') ? (string) hw_profile_url_for_user($uid) : '',
                ];
            }
        }
    }
    return [
        'name' => __('Hearthwrite Reader', 'default'),
        'url' => '',
    ];
}

/**
 * @param int|string $raw_id
 * @param bool       $allow_owner_preview
 * @return array<string, mixed>|null
 */
function hw_get_public_rec_list($raw_id, $allow_owner_preview = true) {
    hw_custom_lists_ensure_rec_columns();
    $raw_id = hw_parse_custom_list_id($raw_id);
    if ($raw_id <= 0) {
        return null;
    }
    global $wpdb;
    $lists_table = hw_table_name('hw_reader_lists');
    $items_table = hw_table_name('hw_reader_list_items');
    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT id, reader_key, label, description, is_public, created_at, updated_at FROM %i WHERE id = %d LIMIT 1", $lists_table, $raw_id),
        ARRAY_A
    );
    if (!$row) {
        return null;
    }
    $is_public = !empty($row['is_public']);
    $is_owner = $allow_owner_preview && ((string) $row['reader_key'] === hw_lists_reader_key());
    if (!$is_public && !$is_owner) {
        return null;
    }
    $items = $wpdb->get_results(
        $wpdb->prepare("SELECT story_id, note, position FROM %i WHERE list_id = %d ORDER BY position ASC, created_at ASC, id ASC LIMIT 60", $items_table, $raw_id),
        ARRAY_A
    );
    $story_ids = [];
    $notes = [];
    foreach (($items ?: []) as $it) {
        $sid = (int) ($it['story_id'] ?? 0);
        if ($sid <= 0) {
            continue;
        }
        $story_ids[] = $sid;
        $n = trim(sanitize_text_field((string) ($it['note'] ?? '')));
        if ($n !== '') {
            $notes[(string) $sid] = $n;
        }
    }
    $cards = hw_rec_list_hydrate_cards($story_ids, 40);
    $curator = hw_rec_list_curator_info((string) ($row['reader_key'] ?? ''));
    return [
        'id' => $raw_id,
        'list_key' => 'list_' . $raw_id,
        'title' => sanitize_text_field((string) ($row['label'] ?? 'Reading List')),
        'description' => sanitize_text_field((string) ($row['description'] ?? '')),
        'is_public' => $is_public,
        'curator_name' => $curator['name'],
        'curator_url' => $curator['url'],
        'share_url' => hw_custom_list_share_url($raw_id),
        'story_count' => count($cards),
        'stories' => $cards,
        'notes' => (object) $notes,
        'updated_at' => (string) ($row['updated_at'] ?? $row['created_at'] ?? ''),
    ];
}

/**
 * @param int $limit
 * @return array<int, array<string, mixed>>
 */
function hw_list_public_rec_lists($limit = 8) {
    hw_custom_lists_ensure_rec_columns();
    $limit = max(1, min(24, (int) $limit));
    global $wpdb;
    $lists_table = hw_table_name('hw_reader_lists');
    $items_table = hw_table_name('hw_reader_list_items');
    $lists_exists = function_exists('hw_table_exists')
        ? hw_table_exists($lists_table)
        : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lists_table)) === $lists_table);
    if (!$lists_exists) {
        return [];
    }
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT l.id
             FROM %i l
             INNER JOIN %i li ON li.list_id = l.id
             INNER JOIN {$wpdb->posts} p ON p.ID = li.story_id AND p.post_type = 'story' AND p.post_status = 'publish'
             WHERE l.is_public = 1
             GROUP BY l.id
             HAVING COUNT(DISTINCT p.ID) >= 1
             ORDER BY l.updated_at DESC, l.id DESC
             LIMIT %d",
            $lists_table,
            $items_table,
            $limit
        ),
        ARRAY_A
    );
    $out = [];
    foreach (($rows ?: []) as $r) {
        $dto = hw_get_public_rec_list((int) ($r['id'] ?? 0), false);
        if ($dto && !empty($dto['stories'])) {
            $out[] = $dto;
        }
    }
    return $out;
}

/**
 * Shared REST permission check for custom list mutations (WP REST nonce or hw_story_nonce).
 *
 * @param WP_REST_Request $req
 * @return bool
 */
function hw_custom_lists_rest_nonce_ok(WP_REST_Request $req) {
    $wp_nonce = (string) $req->get_header('X-WP-Nonce');
    if ($wp_nonce !== '' && wp_verify_nonce($wp_nonce, 'wp_rest')) {
        return true;
    }
    $nonce = (string) ($req->get_header('X-HW-Nonce') ?: $req->get_param('nonce'));
    return $nonce !== '' && (bool) wp_verify_nonce($nonce, 'hw_story_nonce');
}

add_action('rest_api_init', static function () {
    register_rest_route('hearthwrite/v1', '/lists/update', [
        'methods' => 'POST',
        'permission_callback' => 'hw_custom_lists_rest_nonce_ok',
        'callback' => static function (WP_REST_Request $req) {
            hw_custom_lists_ensure_rec_columns();
            if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('custom_list_update', 40, 60)) {
                return new WP_Error('rate_limited', __('Too many updates; try again shortly.', 'default'), ['status' => 429]);
            }
            $raw_id = hw_parse_custom_list_id($req->get_param('list_id'));
            if ($raw_id <= 0) {
                return new WP_Error('invalid_list', __('Invalid list.', 'default'), ['status' => 400]);
            }
            global $wpdb;
            $lists_table = hw_table_name('hw_reader_lists');
            $items_table = hw_table_name('hw_reader_list_items');
            $reader_key = hw_lists_reader_key();
            $owner = (int) $wpdb->get_var(
                $wpdb->prepare("SELECT COUNT(*) FROM %i WHERE id = %d AND reader_key = %s", $lists_table, $raw_id, $reader_key)
            );
            if ($owner <= 0) {
                return new WP_Error('forbidden', __('You do not own this list.', 'default'), ['status' => 403]);
            }
            $updates = ['updated_at' => current_time('mysql')];
            $formats = ['%s'];
            if ($req->has_param('is_public')) {
                $updates['is_public'] = !empty($req->get_param('is_public')) ? 1 : 0;
                $formats[] = '%d';
            }
            if ($req->has_param('description')) {
                $updates['description'] = mb_substr(sanitize_text_field((string) $req->get_param('description')), 0, 280);
                $formats[] = '%s';
            }
            if ($req->has_param('title')) {
                $new_title = mb_substr(trim(sanitize_text_field((string) $req->get_param('title'))), 0, 80);
                if ($new_title !== '') {
                    $updates['label'] = $new_title;
                    $formats[] = '%s';
                }
            }
            $wpdb->update($lists_table, $updates, ['id' => $raw_id, 'reader_key' => $reader_key], $formats, ['%d', '%s']);
            if ($req->has_param('story_id') && $req->has_param('note')) {
                $sid = absint($req->get_param('story_id'));
                $note = mb_substr(sanitize_text_field((string) $req->get_param('note')), 0, 280);
                if ($sid > 0) {
                    $wpdb->update($items_table, ['note' => $note], ['list_id' => $raw_id, 'story_id' => $sid], ['%s'], ['%d', '%d']);
                }
            }
            if ($req->has_param('remove_story_id')) {
                $rem_sid = absint($req->get_param('remove_story_id'));
                if ($rem_sid > 0) {
                    $wpdb->delete($items_table, ['list_id' => $raw_id, 'story_id' => $rem_sid], ['%d', '%d']);
                }
            }
            if ($req->has_param('order') && is_array($req->get_param('order'))) {
                hw_reorder_custom_list_items($raw_id, (array) $req->get_param('order'));
            }
            $all = hw_get_user_custom_lists();
            return rest_ensure_response(['ok' => true, 'list' => $all['list_' . $raw_id] ?? null]);
        },
    ]);

    register_rest_route('hearthwrite/v1', '/lists/delete', [
        'methods' => 'POST',
        'permission_callback' => 'hw_custom_lists_rest_nonce_ok',
        'callback' => static function (WP_REST_Request $req) {
            if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('custom_list_delete', 20, 300)) {
                return new WP_Error('rate_limited', __('Too many requests; try again shortly.', 'default'), ['status' => 429]);
            }
            $raw_id = hw_parse_custom_list_id($req->get_param('list_id'));
            if ($raw_id <= 0) {
                return new WP_Error('invalid_list', __('Invalid list.', 'default'), ['status' => 400]);
            }
            if (!hw_delete_custom_list($raw_id)) {
                return new WP_Error('forbidden', __('List not found or you do not own this list.', 'default'), ['status' => 403]);
            }
            return rest_ensure_response(['ok' => true, 'deleted' => true, 'list_id' => 'list_' . $raw_id, 'raw_id' => $raw_id]);
        },
    ]);

    register_rest_route('hearthwrite/v1', '/lists/reorder', [
        'methods' => 'POST',
        'permission_callback' => 'hw_custom_lists_rest_nonce_ok',
        'callback' => static function (WP_REST_Request $req) {
            if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('custom_list_reorder', 40, 60)) {
                return new WP_Error('rate_limited', __('Too many updates; try again shortly.', 'default'), ['status' => 429]);
            }
            $raw_id = hw_parse_custom_list_id($req->get_param('list_id'));
            $order = $req->get_param('order');
            if ($raw_id <= 0 || !is_array($order)) {
                return new WP_Error('invalid_params', __('Invalid list or story order.', 'default'), ['status' => 400]);
            }
            if (!hw_reorder_custom_list_items($raw_id, $order)) {
                return new WP_Error('forbidden', __('You do not own this list.', 'default'), ['status' => 403]);
            }
            $all = hw_get_user_custom_lists();
            return rest_ensure_response(['ok' => true, 'list' => $all['list_' . $raw_id] ?? null]);
        },
    ]);

    register_rest_route('hearthwrite/v1', '/lists/public', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $req) {
            $id = hw_parse_custom_list_id($req->get_param('id'));
            if ($id > 0) {
                $list = hw_get_public_rec_list($id, true);
                if (!$list) {
                    return new WP_Error('not_found', __('Reading list not found or private.', 'default'), ['status' => 404]);
                }
                return rest_ensure_response(['list' => $list]);
            }
            $limit = absint($req->get_param('limit')) ?: 8;
            return rest_ensure_response(['lists' => hw_list_public_rec_lists($limit)]);
        },
    ]);
});
