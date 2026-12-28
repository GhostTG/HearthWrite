<?php
/**
 * HearthWrite Core Storage — scalable tables, identity keys, low-level DB helpers.
 * Loaded by HearthWriteCoreFoundation.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @param mixed $suffix
 * @return mixed
 */
function hw_table_name($suffix) {
    global $wpdb;
    return $wpdb->prefix . $suffix;
}

/**
 * @return mixed
 */
function hw_now_mysql() {
    return current_time('mysql');
}

/**
 * @return void
 */
function hw_install_scalable_tables() {
    global $wpdb;
    $installed = get_option('hw_scalable_storage_version');
    if ($installed === HW_SCALABLE_STORAGE_VERSION) return;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();

    $sql_interactions = "CREATE TABLE " . hw_table_name('hw_reader_interactions') . " (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        story_id BIGINT UNSIGNED NOT NULL,
        reader_key VARCHAR(191) NOT NULL,
        interaction_type VARCHAR(64) NOT NULL,
        interaction_value VARCHAR(64) DEFAULT NULL,
        interaction_post_id BIGINT UNSIGNED DEFAULT 0,
        user_id BIGINT UNSIGNED DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_story_reader_type (story_id, reader_key, interaction_type),
        KEY idx_reader_type_updated_story (reader_key, interaction_type, updated_at, story_id),
        KEY idx_reader_type_story (reader_key, interaction_type, story_id),
        KEY idx_story_type_value (story_id, interaction_type, interaction_value),
        KEY idx_created (created_at)
    ) $charset;";

    $sql_review_votes = "CREATE TABLE " . hw_table_name('hw_review_votes') . " (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        review_id BIGINT UNSIGNED NOT NULL,
        reader_key VARCHAR(191) NOT NULL,
        vote_value TINYINT NOT NULL DEFAULT 0,
        user_id BIGINT UNSIGNED DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_review_reader (review_id, reader_key),
        KEY idx_review_vote (review_id, vote_value),
        KEY idx_reader_key (reader_key),
        KEY idx_created (created_at)
    ) $charset;";

    $sql_chapter_likes = "CREATE TABLE " . hw_table_name('hw_chapter_likes') . " (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        chapter_id BIGINT UNSIGNED NOT NULL,
        reader_key VARCHAR(191) NOT NULL,
        user_id BIGINT UNSIGNED DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_chapter_reader (chapter_id, reader_key),
        KEY idx_reader_key (reader_key),
        KEY idx_created (created_at)
    ) $charset;";

    $sql_lists = "CREATE TABLE " . hw_table_name('hw_reader_lists') . " (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        reader_key VARCHAR(191) NOT NULL,
        label VARCHAR(191) NOT NULL,
        description VARCHAR(280) NOT NULL DEFAULT '',
        is_public TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_reader (reader_key),
        KEY idx_public (is_public, updated_at),
        KEY idx_created (created_at)
    ) $charset;";

    $sql_list_items = "CREATE TABLE " . hw_table_name('hw_reader_list_items') . " (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        list_id BIGINT UNSIGNED NOT NULL,
        story_id BIGINT UNSIGNED NOT NULL,
        note VARCHAR(280) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_list_story (list_id, story_id),
        KEY idx_story (story_id),
        KEY idx_created (created_at)
    ) $charset;";

    dbDelta($sql_interactions);
    dbDelta($sql_review_votes);
    dbDelta($sql_chapter_likes);
    dbDelta($sql_lists);
    dbDelta($sql_list_items);

    update_option('hw_scalable_storage_version', HW_SCALABLE_STORAGE_VERSION, false);
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

/**
 * @return void
 */
function hw_backfill_scalable_storage_once() {
    $done = function_exists('hw_boot_flag_get')
        ? hw_boot_flag_get('scalable_storage_backfilled', 'hw_scalable_storage_backfilled', '')
        : get_option('hw_scalable_storage_backfilled');
    if ($done === '1') return;
    $query = new WP_Query([
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
    ]);
    foreach (($query->posts ?: []) as $interaction_id) {
        $story_id = (int) get_post_meta($interaction_id, 'interaction_story', true);
        $type = sanitize_text_field((string) get_post_meta($interaction_id, 'interaction_type', true));
        $reader_key = sanitize_text_field((string) get_post_meta($interaction_id, 'hw_reader_key', true));
        if ($story_id <= 0 || $type === '' || $reader_key === '') continue;
        $value = '';
        if ($type === 'reader_status') {
            $value = sanitize_text_field((string) get_post_meta($interaction_id, 'interaction_reader_status', true));
        }
        hw_db_upsert_interaction($story_id, $type, $reader_key, $value, (int) $interaction_id);
    }

    $stories = new WP_Query([
        'post_type' => 'story',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
    ]);
    foreach (($stories->posts ?: []) as $story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0) continue;
        hw_recalculate_basic_aggregates($story_id);
        hw_recalculate_reader_status_counts($story_id);
        hw_recalculate_rating_aggregates($story_id);
    }

    update_option('hw_scalable_storage_backfilled', '1', true);
    if (function_exists('hw_boot_flag_set')) {
        hw_boot_flag_set('scalable_storage_backfilled', '1');
    }
}
add_action('init', 'hw_backfill_scalable_storage_once', 20);

/* ============================================================
   BASIC HELPERS
============================================================ */

/**
 * @param mixed $story_id
 * @return mixed
 */
function hw_is_story($story_id) {
    return $story_id && get_post_type($story_id) === 'story';
}

/**
 * @return mixed
 */
function hw_get_story_id_from_request() {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify check_ajax_referer('hw_story_nonce', 'nonce') before calling.
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    return hw_is_story($story_id) ? $story_id : 0;
}

if (!function_exists('hw_peek_user_or_guest_key')) {
    /**
     * Read-only identity key lookup: returns `user_{id}` if logged in, the
     * existing sanitized `hw_guest_key` cookie if present, or `''` without
     * calling setcookie() or mutating $_COOKIE.
     *
     * @return string
     */
    function hw_peek_user_or_guest_key() {
        if (is_user_logged_in()) {
            return 'user_' . (int) get_current_user_id();
        }
        if (empty($_COOKIE['hw_guest_key'])) {
            return '';
        }
        $key = sanitize_text_field(wp_unslash((string) $_COOKIE['hw_guest_key']));
        return $key !== '' ? $key : '';
    }
}

/**
 * @return mixed
 */
function hw_current_user_or_guest_key() {
    if (is_user_logged_in()) {
        return 'user_' . get_current_user_id();
    }

    if (empty($_COOKIE['hw_guest_key'])) {
        $key = 'guest_' . wp_generate_uuid4();
        setcookie('hw_guest_key', $key, time() + YEAR_IN_SECONDS, defined('COOKIEPATH') ? COOKIEPATH : '/', COOKIE_DOMAIN);
        $_COOKIE['hw_guest_key'] = $key;
    }

    return sanitize_text_field(wp_unslash((string) $_COOKIE['hw_guest_key']));
}

/**
 * @param mixed $message
 * @return void
 */
function hw_json_fail($message = 'Something went wrong.') {
    wp_send_json_error(['message' => $message]);
}

/**
 * @param mixed $data
 * @return void
 */
function hw_json_success($data = []) {
    wp_send_json_success($data);
}

/**
 * @param mixed $key
 * @param mixed $post_id
 * @return mixed
 */
function hw_get_int_meta($post_id, $key) {
    return (int) get_post_meta($post_id, $key, true);
}

/**
 * @param mixed $key
 * @param mixed $post_id
 * @param mixed $value
 * @return void
 */
function hw_set_int_meta($post_id, $key, $value) {
    update_post_meta($post_id, $key, max(0, (int) $value));
}

/**
 * @param mixed $key
 * @param mixed $post_id
 * @return mixed
 */
function hw_get_float_meta($post_id, $key) {
    return (float) get_post_meta($post_id, $key, true);
}

/**
 * @param mixed $value
 * @return mixed
 */
function hw_is_valid_rating_value($value) {
    return is_numeric($value) && (float) $value > 0;
}

/**
 * Request-scoped memo store for hw_db_get_interaction().
 *
 * @param string $op    'get'|'set'|'delete'|'flush'
 * @param string $key
 * @param mixed  $value
 * @return mixed
 */
function hw_db_interaction_memo($op, $key = '', $value = null) {
    static $memo = [];
    if ($op === 'flush') {
        $memo = [];
        return null;
    }
    if ($op === 'delete') {
        unset($memo[$key]);
        return null;
    }
    if ($op === 'set') {
        $memo[$key] = $value;
        return $value;
    }
    return array_key_exists($key, $memo) ? $memo[$key] : '__HW_MISS__';
}

/**
 * @param mixed $reader_key
 * @param mixed $story_id
 * @param mixed $type
 * @return mixed
 */
function hw_db_get_interaction($story_id, $type, $reader_key) {
    global $wpdb;
    $sid = (int) $story_id;
    $t = sanitize_text_field($type);
    $rk = sanitize_text_field($reader_key);
    $cache_key = $sid . '|' . $t . '|' . $rk;
    $cached = hw_db_interaction_memo('get', $cache_key);
    if ($cached !== '__HW_MISS__') {
        return $cached;
    }
    $table = hw_table_name('hw_reader_interactions');
    $row = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM %i WHERE story_id = %d AND interaction_type = %s AND reader_key = %s LIMIT 1",
            $table,
            $sid,
            $t,
            $rk
        ),
        ARRAY_A
    );
    return hw_db_interaction_memo('set', $cache_key, $row);
}

/**
 * @param mixed $reader_key
 * @param array<mixed> $story_ids
 * @param mixed $type
 * @return mixed
 */
function hw_db_get_reader_statuses_for_stories(array $story_ids, $reader_key, $type = 'reader_status') {
    global $wpdb;
    $ids = array_values(array_unique(array_filter(array_map('absint', $story_ids))));
    $reader_key = sanitize_text_field((string) $reader_key);
    $type = sanitize_text_field((string) $type);
    if (empty($ids) || $reader_key === '' || $type === '') {
        return [];
    }
    $table = hw_table_name('hw_reader_interactions');
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    $params = array_merge([$table, $reader_key, $type], $ids);
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() placeholder list built with array_fill('%d'); all values bound via prepare().
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT story_id, interaction_post_id, interaction_value FROM %i WHERE reader_key = %s AND interaction_type = %s AND story_id IN ({$placeholders})",
            $params
        ),
        ARRAY_A
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
    $map = [];
    $post_ids = [];
    foreach ((array) $rows as $row) {
        $sid = (int) ($row['story_id'] ?? 0);
        $pid = (int) ($row['interaction_post_id'] ?? 0);
        if ($sid <= 0) {
            continue;
        }
        $st = sanitize_key((string) ($row['interaction_value'] ?? ''));
        $map[$sid] = $st !== '' ? $st : 'none';
        // Only rows the table cannot answer need the post. This used to load
        // meta for every row and let the CPT override the table, which is one
        // meta cache fill per shelved story on every explore page.
        if ($pid > 0 && $st === '') {
            $post_ids[$sid] = $pid;
        }
    }
    if (!empty($post_ids)) {
        update_meta_cache('post', array_values($post_ids));
        foreach ($post_ids as $sid => $pid) {
            $st = sanitize_key((string) get_post_meta($pid, 'interaction_reader_status', true));
            if ($st !== '') {
                $map[$sid] = $st;
            }
        }
    }
    return $map;
}

/**
 * @param mixed $post_id
 * @param mixed $reader_key
 * @param mixed $story_id
 * @param mixed $type
 * @param mixed $value
 * @return void
 */
function hw_db_upsert_interaction($story_id, $type, $reader_key, $value = '', $post_id = 0) {
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    $now = hw_now_mysql();
    $user_id = is_user_logged_in() ? (int) get_current_user_id() : 0;
    $wpdb->query(
        $wpdb->prepare(
            "INSERT INTO %i
            (story_id, reader_key, interaction_type, interaction_value, interaction_post_id, user_id, created_at, updated_at)
            VALUES (%d, %s, %s, %s, %d, %d, %s, %s)
            ON DUPLICATE KEY UPDATE
            interaction_value = VALUES(interaction_value),
            interaction_post_id = IF(VALUES(interaction_post_id) > 0, VALUES(interaction_post_id), interaction_post_id),
            user_id = IF(VALUES(user_id) > 0, VALUES(user_id), user_id),
            updated_at = VALUES(updated_at)",
            $table,
            (int) $story_id,
            sanitize_text_field($reader_key),
            sanitize_text_field($type),
            sanitize_text_field($value),
            (int) $post_id,
            $user_id,
            $now,
            $now
        )
    );
    hw_db_interaction_memo('delete', (int) $story_id . '|' . sanitize_text_field($type) . '|' . sanitize_text_field($reader_key));
}

/**
 * @param mixed $reader_key
 * @param mixed $story_id
 * @param mixed $type
 * @return mixed
 */
function hw_db_delete_interaction($story_id, $type, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    $sid = (int) $story_id;
    $t = sanitize_text_field($type);
    $rk = sanitize_text_field($reader_key);
    $deleted = (int) $wpdb->delete(
        $table,
        [
            'story_id' => $sid,
            'interaction_type' => $t,
            'reader_key' => $rk,
        ],
        ['%d', '%s', '%s']
    );
    hw_db_interaction_memo('delete', $sid . '|' . $t . '|' . $rk);
    return $deleted;
}

/**
 * Prevent orphan hw_reader_interactions rows when a story post is permanently deleted.
 *
 * @param int $post_id
 * @return void
 */
function hw_db_cleanup_story_interactions_on_delete($post_id) {
    $post_id = absint($post_id);
    if ($post_id <= 0 || get_post_type($post_id) !== 'story') {
        return;
    }
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    $exists = function_exists('hw_table_exists')
        ? hw_table_exists($table)
        : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
    if (!$exists) {
        return;
    }
    $wpdb->delete($table, ['story_id' => $post_id], ['%d']);
    hw_db_interaction_memo('flush');
}
add_action('before_delete_post', 'hw_db_cleanup_story_interactions_on_delete');

/**
 * @param mixed $story_id
 * @param mixed $type
 * @param mixed $value
 * @return mixed
 */
function hw_db_count_interactions($story_id, $type, $value = null) {
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    if ($value === null) {
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE story_id = %d AND interaction_type = %s",
                $table,
                (int) $story_id,
                sanitize_text_field($type)
            )
        );
    }
    return (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE story_id = %d AND interaction_type = %s AND interaction_value = %s",
            $table,
            (int) $story_id,
            sanitize_text_field($type),
            sanitize_text_field($value)
        )
    );
}

/**
 * @param mixed $chapter_id
 * @param mixed $reader_key
 * @return mixed
 */
function hw_db_get_chapter_like($chapter_id, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_chapter_likes');
    return $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id FROM %i WHERE chapter_id = %d AND reader_key = %s LIMIT 1",
            $table,
            (int) $chapter_id,
            sanitize_text_field($reader_key)
        ),
        ARRAY_A
    );
}

/**
 * @param mixed $chapter_id
 * @param mixed $reader_key
 * @return mixed
 */
function hw_db_insert_chapter_like($chapter_id, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_chapter_likes');
    $now = hw_now_mysql();
    $user_id = is_user_logged_in() ? (int) get_current_user_id() : 0;
    return (int) $wpdb->query(
        $wpdb->prepare(
            "INSERT IGNORE INTO %i (chapter_id, reader_key, user_id, created_at, updated_at) VALUES (%d, %s, %d, %s, %s)",
            $table,
            (int) $chapter_id,
            sanitize_text_field($reader_key),
            $user_id,
            $now,
            $now
        )
    );
}

/**
 * @param mixed $chapter_id
 * @param mixed $reader_key
 * @return mixed
 */
function hw_db_delete_chapter_like($chapter_id, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_chapter_likes');
    return (int) $wpdb->delete(
        $table,
        ['chapter_id' => (int) $chapter_id, 'reader_key' => sanitize_text_field($reader_key)],
        ['%d', '%s']
    );
}

/**
 * @param mixed $reader_key
 * @param mixed $review_id
 * @return mixed
 */
function hw_db_get_review_vote($review_id, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_review_votes');
    return $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id, vote_value FROM %i WHERE review_id = %d AND reader_key = %s LIMIT 1",
            $table,
            (int) $review_id,
            sanitize_text_field($reader_key)
        ),
        ARRAY_A
    );
}

/**
 * @param mixed $reader_key
 * @param mixed $review_id
 * @param mixed $vote_value
 * @return mixed
 */
function hw_db_set_review_vote($review_id, $reader_key, $vote_value) {
    global $wpdb;
    $table = hw_table_name('hw_review_votes');
    $now = hw_now_mysql();
    $user_id = is_user_logged_in() ? (int) get_current_user_id() : 0;
    return (int) $wpdb->query(
        $wpdb->prepare(
            "INSERT INTO %i (review_id, reader_key, vote_value, user_id, created_at, updated_at)
             VALUES (%d, %s, %d, %d, %s, %s)
             ON DUPLICATE KEY UPDATE vote_value = VALUES(vote_value), user_id = IF(VALUES(user_id) > 0, VALUES(user_id), user_id), updated_at = VALUES(updated_at)",
            $table,
            (int) $review_id,
            sanitize_text_field($reader_key),
            (int) $vote_value,
            $user_id,
            $now,
            $now
        )
    );
}

/**
 * @param mixed $reader_key
 * @param mixed $review_id
 * @return mixed
 */
function hw_db_delete_review_vote($review_id, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_review_votes');
    return (int) $wpdb->delete(
        $table,
        ['review_id' => (int) $review_id, 'reader_key' => sanitize_text_field($reader_key)],
        ['%d', '%s']
    );
}

if (!function_exists('hw_story_next_scheduled_chapter_info')) {
    /**
     * Find the next scheduled ('future') chapter for a story, if any.
     *
     * @param int $story_id
     * @return array{chapter_id:int,timestamp_gmt:int,date_label:string,countdown_label:string}|null
     */
    function hw_story_next_scheduled_chapter_info($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }
        $story_match = '"' . (string) $story_id . '"';
        $q = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => 'future',
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'orderby' => 'date',
            'order' => 'ASC',
            'meta_query' => [
                'relation' => 'OR',
                ['key' => 'story', 'value' => $story_id, 'compare' => '='],
                ['key' => 'story', 'value' => (string) $story_id, 'compare' => '='],
                ['key' => 'story', 'value' => $story_match, 'compare' => 'LIKE'],
            ],
        ]);
        if (empty($q->posts)) {
            return null;
        }
        $p = $q->posts[0];
        if (!($p instanceof WP_Post)) {
            return null;
        }
        $ts_gmt = strtotime((string) $p->post_date_gmt . ' UTC');
        $now_gmt = time();
        if (!$ts_gmt || $ts_gmt <= $now_gmt) {
            return null;
        }
        $diff = max(60, $ts_gmt - $now_gmt);
        $days = (int) floor($diff / DAY_IN_SECONDS);
        $hours = (int) floor(($diff % DAY_IN_SECONDS) / HOUR_IN_SECONDS);
        $mins = max(1, (int) floor(($diff % HOUR_IN_SECONDS) / MINUTE_IN_SECONDS));
        if ($days > 0) {
            $countdown = $hours > 0 ? sprintf('%dd %dh', $days, $hours) : sprintf('%dd', $days);
        } elseif ($hours > 0) {
            $countdown = sprintf('%dh %dm', $hours, $mins);
        } else {
            $countdown = sprintf('%dm', $mins);
        }
        return [
            'chapter_id' => (int) $p->ID,
            'timestamp_gmt' => (int) $ts_gmt,
            'date_label' => get_date_from_gmt((string) $p->post_date_gmt, 'D, M j'),
            'countdown_label' => $countdown,
        ];
    }
}
