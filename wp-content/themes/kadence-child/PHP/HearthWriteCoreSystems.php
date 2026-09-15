<?php
/**
 * Hearthwrite Core Systems
 * Backend foundation for story interactions, reader status, views, ratings, reviews, and aggregates.
 */

if (!defined('ABSPATH')) exit;

if (!defined('HW_CORE_VERSION')) {
    define('HW_CORE_VERSION', '1.0.0');
}

if (!defined('HW_SCALABLE_STORAGE_VERSION')) {
    define('HW_SCALABLE_STORAGE_VERSION', '1.0.0');
}

if (!function_exists('hw_score_to_stored')) {
    /**
     * Clamp a ranking score to 0–100 (2 decimal places) for post meta storage.
     */
    function hw_score_to_stored($value) {
        $v = (float) $value;
        if (!is_finite($v)) {
            $v = 0.0;
        }
        return max(0.0, min(100.0, round($v, 2)));
    }
}

if (is_readable(__DIR__ . '/HearthWriteRankingBenchmarks.php')) {
    require_once __DIR__ . '/HearthWriteRankingBenchmarks.php';
}
if (is_readable(__DIR__ . '/HearthWriteRateLimit.php')) {
    require_once __DIR__ . '/HearthWriteRateLimit.php';
}
if (is_readable(__DIR__ . '/HearthWriteStoryTrust.php')) {
    require_once __DIR__ . '/HearthWriteStoryTrust.php';
}
if (is_readable(__DIR__ . '/HearthWriteRatings.php')) {
    require_once __DIR__ . '/HearthWriteRatings.php';
}

function hw_table_name($suffix) {
    global $wpdb;
    return $wpdb->prefix . $suffix;
}

function hw_now_mysql() {
    return current_time('mysql');
}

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
        KEY idx_story_type (story_id, interaction_type),
        KEY idx_story_reader (story_id, reader_key),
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
        KEY idx_chapter (chapter_id),
        KEY idx_created (created_at)
    ) $charset;";

    $sql_lists = "CREATE TABLE " . hw_table_name('hw_reader_lists') . " (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        reader_key VARCHAR(191) NOT NULL,
        label VARCHAR(191) NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_reader (reader_key),
        KEY idx_created (created_at)
    ) $charset;";

    $sql_list_items = "CREATE TABLE " . hw_table_name('hw_reader_list_items') . " (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        list_id BIGINT UNSIGNED NOT NULL,
        story_id BIGINT UNSIGNED NOT NULL,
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
add_action('init', 'hw_install_scalable_tables');

function hw_backfill_scalable_storage_once() {
    if (get_option('hw_scalable_storage_backfilled') === '1') return;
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

    update_option('hw_scalable_storage_backfilled', '1', false);
}
add_action('init', 'hw_backfill_scalable_storage_once', 20);

/* ============================================================
   BASIC HELPERS
============================================================ */

function hw_is_story($story_id) {
    return $story_id && get_post_type($story_id) === 'story';
}

function hw_get_story_id_from_request() {
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    return hw_is_story($story_id) ? $story_id : 0;
}

function hw_current_user_or_guest_key() {
    if (is_user_logged_in()) {
        return 'user_' . get_current_user_id();
    }

    if (empty($_COOKIE['hw_guest_key'])) {
        $key = 'guest_' . wp_generate_uuid4();
        setcookie('hw_guest_key', $key, time() + YEAR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN);
        $_COOKIE['hw_guest_key'] = $key;
    }

    return sanitize_text_field($_COOKIE['hw_guest_key']);
}

function hw_json_fail($message = 'Something went wrong.') {
    wp_send_json_error(['message' => $message]);
}

function hw_json_success($data = []) {
    wp_send_json_success($data);
}

function hw_get_int_meta($post_id, $key) {
    return (int) get_post_meta($post_id, $key, true);
}

function hw_set_int_meta($post_id, $key, $value) {
    update_post_meta($post_id, $key, max(0, (int) $value));
}

function hw_get_float_meta($post_id, $key) {
    return (float) get_post_meta($post_id, $key, true);
}

function hw_is_valid_rating_value($value) {
    return is_numeric($value) && (float) $value > 0;
}

function hw_db_get_interaction($story_id, $type, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    return $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$table} WHERE story_id = %d AND interaction_type = %s AND reader_key = %s LIMIT 1",
            (int) $story_id,
            sanitize_text_field($type),
            sanitize_text_field($reader_key)
        ),
        ARRAY_A
    );
}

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
    $params = array_merge([$reader_key, $type], $ids);
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT story_id, interaction_post_id, interaction_value FROM {$table} WHERE reader_key = %s AND interaction_type = %s AND story_id IN ({$placeholders})",
            $params
        ),
        ARRAY_A
    );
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
        if ($pid > 0) {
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

function hw_db_upsert_interaction($story_id, $type, $reader_key, $value = '', $post_id = 0) {
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    $now = hw_now_mysql();
    $user_id = is_user_logged_in() ? (int) get_current_user_id() : 0;
    $wpdb->query(
        $wpdb->prepare(
            "INSERT INTO {$table}
            (story_id, reader_key, interaction_type, interaction_value, interaction_post_id, user_id, created_at, updated_at)
            VALUES (%d, %s, %s, %s, %d, %d, %s, %s)
            ON DUPLICATE KEY UPDATE
            interaction_value = VALUES(interaction_value),
            interaction_post_id = IF(VALUES(interaction_post_id) > 0, VALUES(interaction_post_id), interaction_post_id),
            user_id = IF(VALUES(user_id) > 0, VALUES(user_id), user_id),
            updated_at = VALUES(updated_at)",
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
}

function hw_db_delete_interaction($story_id, $type, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    return (int) $wpdb->delete(
        $table,
        [
            'story_id' => (int) $story_id,
            'interaction_type' => sanitize_text_field($type),
            'reader_key' => sanitize_text_field($reader_key),
        ],
        ['%d', '%s', '%s']
    );
}

function hw_db_count_interactions($story_id, $type, $value = null) {
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    if ($value === null) {
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE story_id = %d AND interaction_type = %s",
                (int) $story_id,
                sanitize_text_field($type)
            )
        );
    }
    return (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE story_id = %d AND interaction_type = %s AND interaction_value = %s",
            (int) $story_id,
            sanitize_text_field($type),
            sanitize_text_field($value)
        )
    );
}

function hw_dedupe_follow_interactions($story_id = 0) {
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    $story_where = ((int) $story_id > 0) ? $wpdb->prepare(" AND t.story_id = %d", (int) $story_id) : '';

    $before_rows = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM (
            SELECT t.story_id, t.reader_key
            FROM {$table} t
            WHERE t.interaction_type = 'follow' {$story_where}
            GROUP BY t.story_id, t.reader_key
            HAVING COUNT(*) > 1
        ) d"
    );

    $deleted_rows = (int) $wpdb->query(
        "DELETE t1 FROM {$table} t1
         INNER JOIN {$table} t2
            ON t1.story_id = t2.story_id
           AND t1.reader_key = t2.reader_key
           AND t1.interaction_type = t2.interaction_type
           AND t1.id > t2.id
         WHERE t1.interaction_type = 'follow'{$story_where}"
    );

    $after_rows = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM (
            SELECT t.story_id, t.reader_key
            FROM {$table} t
            WHERE t.interaction_type = 'follow' {$story_where}
            GROUP BY t.story_id, t.reader_key
            HAVING COUNT(*) > 1
        ) d"
    );

    $query_args = [
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'meta_query' => [
            ['key' => 'interaction_type', 'value' => 'follow', 'compare' => '='],
        ],
    ];
    if ((int) $story_id > 0) {
        $query_args['meta_query'][] = ['key' => 'interaction_story', 'value' => (int) $story_id, 'compare' => '='];
    }
    $q = new WP_Query($query_args);
    $seen = [];
    $deleted_posts = 0;
    foreach (($q->posts ?: []) as $pid) {
        $sid = (int) get_post_meta($pid, 'interaction_story', true);
        $rk = sanitize_text_field((string) get_post_meta($pid, 'hw_reader_key', true));
        if ($sid <= 0 || $rk === '') continue;
        $k = $sid . '::' . $rk;
        if (isset($seen[$k])) {
            wp_delete_post((int) $pid, true);
            $deleted_posts++;
            continue;
        }
        $seen[$k] = (int) $pid;
    }

    $stories = ((int) $story_id > 0) ? [(int) $story_id] : array_keys(array_reduce(array_keys($seen), function($carry, $k) {
        $parts = explode('::', (string) $k, 2);
        if (!empty($parts[0])) $carry[(int) $parts[0]] = true;
        return $carry;
    }, []));
    foreach ($stories as $sid) {
        if ((int) $sid > 0) {
            hw_set_int_meta((int) $sid, 'follow_count', hw_db_count_interactions((int) $sid, 'follow'));
        }
    }

    return [
        'duplicate_groups_before' => $before_rows,
        'deleted_table_rows' => $deleted_rows,
        'duplicate_groups_after' => $after_rows,
        'deleted_legacy_posts' => $deleted_posts,
    ];
}

function hw_run_follow_dedupe_once() {
    if (get_option('hw_follow_dedupe_v1_done') === '1') return;
    $result = hw_dedupe_follow_interactions(0);
    update_option('hw_follow_dedupe_v1_done', '1', false);
    if (defined('HW_TRACKING_DEBUG_REQUEST_LOGS') && HW_TRACKING_DEBUG_REQUEST_LOGS) {
        error_log('[HW follow dedupe] ' . wp_json_encode($result));
    }
}
add_action('init', 'hw_run_follow_dedupe_once', 30);

function hw_integrity_debug_enabled() {
    $flag = defined('HW_TRACKING_DEBUG_REQUEST_LOGS') && HW_TRACKING_DEBUG_REQUEST_LOGS;
    return (bool) apply_filters('hw_integrity_debug_logs', $flag);
}

function hw_integrity_log($message, $data = []) {
    if (!hw_integrity_debug_enabled()) return;
    if (!empty($data)) {
        error_log('[HW integrity] ' . $message . ' ' . wp_json_encode($data));
        return;
    }
    error_log('[HW integrity] ' . $message);
}

function hw_dedupe_interaction_rows_by_type($type, $story_id = 0) {
    global $wpdb;
    $type = sanitize_text_field((string) $type);
    if ($type === '') return ['before' => 0, 'deleted' => 0, 'after' => 0];
    $table = hw_table_name('hw_reader_interactions');
    $where = '';
    if ((int) $story_id > 0) {
        $where = $wpdb->prepare(" AND t.story_id = %d", (int) $story_id);
    }
    $before = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM (
            SELECT t.story_id, t.reader_key
            FROM {$table} t
            WHERE t.interaction_type = '{$type}' {$where}
            GROUP BY t.story_id, t.reader_key
            HAVING COUNT(*) > 1
        ) d"
    );
    $deleted = (int) $wpdb->query(
        "DELETE t1 FROM {$table} t1
         INNER JOIN {$table} t2
            ON t1.story_id = t2.story_id
           AND t1.reader_key = t2.reader_key
           AND t1.interaction_type = t2.interaction_type
           AND t1.id > t2.id
         WHERE t1.interaction_type = '{$type}'{$where}"
    );
    $after = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM (
            SELECT t.story_id, t.reader_key
            FROM {$table} t
            WHERE t.interaction_type = '{$type}' {$where}
            GROUP BY t.story_id, t.reader_key
            HAVING COUNT(*) > 1
        ) d"
    );
    return ['before' => $before, 'deleted' => $deleted, 'after' => $after];
}

function hw_repair_follow_favorite_status_counts($story_id = 0) {
    $story_ids = [];
    if ((int) $story_id > 0) {
        $story_ids = [(int) $story_id];
    } else {
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $story_ids = array_map('absint', ($q->posts ?: []));
    }
    foreach ($story_ids as $sid) {
        hw_recalculate_basic_aggregates((int) $sid);
        hw_recalculate_reader_status_counts((int) $sid);
    }
    return ['stories' => count($story_ids)];
}

function hw_recount_review_votes_from_table($story_id = 0) {
    global $wpdb;
    $votes_table = hw_table_name('hw_review_votes');
    $query = [
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'meta_query' => [
            ['key' => 'interaction_type', 'value' => 'review', 'compare' => '='],
        ],
    ];
    if ((int) $story_id > 0) {
        $query['meta_query'][] = ['key' => 'interaction_story', 'value' => (int) $story_id, 'compare' => '='];
    }
    $q = new WP_Query($query);
    $updated = 0;
    foreach (($q->posts ?: []) as $review_id) {
        $review_id = (int) $review_id;
        $up = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$votes_table} WHERE review_id=%d AND vote_value=1", $review_id));
        $down = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$votes_table} WHERE review_id=%d AND vote_value=-1", $review_id));
        update_post_meta($review_id, 'hw_review_upvote_count', $up);
        update_post_meta($review_id, 'hw_review_downvote_count', $down);
        update_post_meta($review_id, 'hw_review_net_score', $up - $down);
        $updated++;
    }
    return ['reviews' => $updated];
}

function hw_recount_chapter_likes_from_table($story_id = 0) {
    global $wpdb;
    $likes_table = hw_table_name('hw_chapter_likes');
    $chapters = get_posts([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'numberposts' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'meta_query' => ((int) $story_id > 0) ? [[
            'key' => 'story',
            'value' => (int) $story_id,
            'compare' => '='
        ]] : [],
    ]);
    $updated = 0;
    foreach (($chapters ?: []) as $chapter_id) {
        $chapter_id = (int) $chapter_id;
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$likes_table} WHERE chapter_id=%d", $chapter_id));
        update_post_meta($chapter_id, 'hw_chapter_like_count', $count);
        $updated++;
    }
    return ['chapters' => $updated];
}

function hw_dedupe_legacy_interaction_posts($story_id = 0, $types = []) {
    $types = !empty($types) ? array_map('sanitize_text_field', (array) $types) : ['follow', 'favorite', 'reader_status', 'review'];
    $deleted = 0;
    foreach ($types as $type) {
        $query = [
            'post_type' => 'story_interaction',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_query' => [
                ['key' => 'interaction_type', 'value' => $type, 'compare' => '='],
            ],
        ];
        if ((int) $story_id > 0) {
            $query['meta_query'][] = ['key' => 'interaction_story', 'value' => (int) $story_id, 'compare' => '='];
        }
        $q = new WP_Query($query);
        $seen = [];
        foreach (($q->posts ?: []) as $pid) {
            $sid = (int) get_post_meta($pid, 'interaction_story', true);
            $rk = sanitize_text_field((string) get_post_meta($pid, 'hw_reader_key', true));
            if ($sid <= 0 || $rk === '') continue;
            $key = $sid . '::' . $rk . '::' . $type;
            if (!isset($seen[$key])) {
                $seen[$key] = (int) $pid;
                continue;
            }
            $keep = (int) $seen[$key];
            if ((int) get_post_time('U', true, $pid) > (int) get_post_time('U', true, $keep)) {
                wp_delete_post($keep, true);
                $seen[$key] = (int) $pid;
            } else {
                wp_delete_post((int) $pid, true);
            }
            $deleted++;
        }
    }
    return ['deleted_posts' => $deleted];
}

function hw_merge_reader_identity($guest_key, $user_key) {
    global $wpdb;
    $guest_key = sanitize_text_field((string) $guest_key);
    $user_key = sanitize_text_field((string) $user_key);
    if ($guest_key === '' || $user_key === '' || $guest_key === $user_key) return ['merged' => 0];

    $merged = ['merged' => 0];

    // MySQL: INSERT…SELECT from the same table needs a derived table or the SELECT can return 0 rows
    // and the subsequent DELETE permanently drops guest data.
    $interactions = hw_table_name('hw_reader_interactions');
    $wpdb->query($wpdb->prepare(
        "INSERT INTO {$interactions} (story_id,reader_key,interaction_type,interaction_value,interaction_post_id,user_id,created_at,updated_at)
         SELECT story_id,%s,interaction_type,interaction_value,interaction_post_id,user_id,created_at,updated_at
         FROM (
           SELECT story_id,interaction_type,interaction_value,interaction_post_id,user_id,created_at,updated_at
           FROM {$interactions} WHERE reader_key=%s
         ) AS _hw_merge_src
         ON DUPLICATE KEY UPDATE
           interaction_value = VALUES(interaction_value),
           interaction_post_id = IF(VALUES(interaction_post_id)>0, VALUES(interaction_post_id), {$interactions}.interaction_post_id),
           user_id = IF(VALUES(user_id)>0, VALUES(user_id), {$interactions}.user_id),
           updated_at = VALUES(updated_at)",
        $user_key,
        $guest_key
    ));
    $merged['merged'] += (int) $wpdb->delete($interactions, ['reader_key' => $guest_key], ['%s']);

    $votes = hw_table_name('hw_review_votes');
    $wpdb->query($wpdb->prepare(
        "INSERT INTO {$votes} (review_id,reader_key,vote_value,user_id,created_at,updated_at)
         SELECT review_id,%s,vote_value,user_id,created_at,updated_at
         FROM (
           SELECT review_id,vote_value,user_id,created_at,updated_at
           FROM {$votes} WHERE reader_key=%s
         ) AS _hw_merge_src
         ON DUPLICATE KEY UPDATE
           vote_value=VALUES(vote_value),
           user_id=IF(VALUES(user_id)>0,VALUES(user_id),{$votes}.user_id),
           updated_at=VALUES(updated_at)",
        $user_key,
        $guest_key
    ));
    $merged['merged'] += (int) $wpdb->delete($votes, ['reader_key' => $guest_key], ['%s']);

    $likes = hw_table_name('hw_chapter_likes');
    $wpdb->query($wpdb->prepare(
        "INSERT INTO {$likes} (chapter_id,reader_key,user_id,created_at,updated_at)
         SELECT chapter_id,%s,user_id,created_at,updated_at
         FROM (
           SELECT chapter_id,user_id,created_at,updated_at
           FROM {$likes} WHERE reader_key=%s
         ) AS _hw_merge_src
         ON DUPLICATE KEY UPDATE
           user_id=IF(VALUES(user_id)>0,VALUES(user_id),{$likes}.user_id),
           updated_at=VALUES(updated_at)",
        $user_key,
        $guest_key
    ));
    $merged['merged'] += (int) $wpdb->delete($likes, ['reader_key' => $guest_key], ['%s']);

    if (function_exists('hw_tracking_table')) {
        foreach (['hw_tracking_marks', 'hw_tracking_state', 'hw_tracking_sessions'] as $tbl_name) {
            $tbl = hw_tracking_table($tbl_name);
            if ($tbl_name === 'hw_tracking_marks') {
                $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$tbl} (story_id,chapter_id,reader_key,mark_type,created_at)
                     SELECT story_id,chapter_id,%s,mark_type,created_at FROM (
                       SELECT story_id,chapter_id,mark_type,created_at FROM {$tbl} WHERE reader_key=%s
                     ) AS _hw_merge_src",
                    $user_key,
                    $guest_key
                ));
            } elseif ($tbl_name === 'hw_tracking_state') {
                $wpdb->query($wpdb->prepare(
                    "INSERT INTO {$tbl} (story_id,chapter_id,reader_key,opened_at,last_opened_at,active_seconds,milestone_reached,completed,bounce_counted,last_read_at,last_completed_at,return_24h,return_3d,return_7d,updated_at)
                     SELECT story_id,chapter_id,%s,opened_at,last_opened_at,active_seconds,milestone_reached,completed,bounce_counted,last_read_at,last_completed_at,return_24h,return_3d,return_7d,updated_at FROM (
                       SELECT story_id,chapter_id,opened_at,last_opened_at,active_seconds,milestone_reached,completed,bounce_counted,last_read_at,last_completed_at,return_24h,return_3d,return_7d,updated_at
                       FROM {$tbl} WHERE reader_key=%s
                     ) AS _hw_merge_src
                     ON DUPLICATE KEY UPDATE
                       active_seconds=GREATEST({$tbl}.active_seconds,VALUES(active_seconds)),
                       milestone_reached=GREATEST({$tbl}.milestone_reached,VALUES(milestone_reached)),
                       completed=GREATEST({$tbl}.completed,VALUES(completed)),
                       bounce_counted=GREATEST({$tbl}.bounce_counted,VALUES(bounce_counted)),
                       last_read_at=GREATEST(COALESCE({$tbl}.last_read_at,'1970-01-01 00:00:00'),COALESCE(VALUES(last_read_at),'1970-01-01 00:00:00')),
                       last_completed_at=GREATEST(COALESCE({$tbl}.last_completed_at,'1970-01-01 00:00:00'),COALESCE(VALUES(last_completed_at),'1970-01-01 00:00:00')),
                       return_24h=GREATEST({$tbl}.return_24h,VALUES(return_24h)),
                       return_3d=GREATEST({$tbl}.return_3d,VALUES(return_3d)),
                       return_7d=GREATEST({$tbl}.return_7d,VALUES(return_7d)),
                       updated_at=VALUES(updated_at)",
                    $user_key,
                    $guest_key
                ));
            } else {
                $wpdb->query($wpdb->prepare(
                    "INSERT INTO {$tbl} (story_id,reader_key,session_id,started_at,last_activity_at,chapters_opened,seconds_spent)
                     SELECT story_id,%s,session_id,started_at,last_activity_at,chapters_opened,seconds_spent FROM (
                       SELECT story_id,session_id,started_at,last_activity_at,chapters_opened,seconds_spent
                       FROM {$tbl} WHERE reader_key=%s
                     ) AS _hw_merge_src
                     ON DUPLICATE KEY UPDATE
                       last_activity_at=GREATEST({$tbl}.last_activity_at,VALUES(last_activity_at)),
                       chapters_opened=GREATEST({$tbl}.chapters_opened,VALUES(chapters_opened)),
                       seconds_spent=GREATEST({$tbl}.seconds_spent,VALUES(seconds_spent))",
                    $user_key,
                    $guest_key
                ));
            }
            $merged['merged'] += (int) $wpdb->delete($tbl, ['reader_key' => $guest_key], ['%s']);
        }
        $events = hw_tracking_table('hw_tracking_events');
        $wpdb->query($wpdb->prepare("UPDATE {$events} SET reader_key=%s WHERE reader_key=%s", $user_key, $guest_key));

        // Guest→user merge can leave unique meta inflated; resync from marks.
        if (function_exists('hw_tracking_recount_story_unique_readers')) {
            $marks_tbl = hw_tracking_table('hw_tracking_marks');
            $affected = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT story_id FROM {$marks_tbl} WHERE reader_key = %s AND story_id > 0",
                $user_key
            ));
            foreach ((array) $affected as $sid) {
                hw_tracking_recount_story_unique_readers((int) $sid);
            }
        }
    }

    // Chapter discussion tables (logical FKs; votes/emoji have uniq on reader_key).
    if (function_exists('hw_table_name')) {
        $user_id = 0;
        if (preg_match('/^user_(\d+)$/', $user_key, $m)) {
            $user_id = (int) $m[1];
        }

        $comments = hw_table_name('hw_chapter_comments');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $comments)) === $comments) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$comments} SET reader_key=%s, user_id=IF(%d>0,%d,user_id) WHERE reader_key=%s",
                $user_key,
                $user_id,
                $user_id,
                $guest_key
            ));
            $merged['merged'] += (int) $wpdb->rows_affected;
        }

        $c_votes = hw_table_name('hw_chapter_comment_votes');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $c_votes)) === $c_votes) {
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$c_votes} (comment_id,chapter_id,user_id,reader_key,vote,created_at,updated_at)
                 SELECT comment_id,chapter_id,IF(%d>0,%d,user_id),%s,vote,created_at,updated_at
                 FROM (
                   SELECT comment_id,chapter_id,user_id,vote,created_at,updated_at
                   FROM {$c_votes} WHERE reader_key=%s
                 ) AS _hw_merge_src
                 ON DUPLICATE KEY UPDATE
                   vote=VALUES(vote),
                   user_id=IF(VALUES(user_id)>0,VALUES(user_id),{$c_votes}.user_id),
                   updated_at=VALUES(updated_at)",
                $user_id,
                $user_id,
                $user_key,
                $guest_key
            ));
            $merged['merged'] += (int) $wpdb->delete($c_votes, ['reader_key' => $guest_key], ['%s']);
        }

        $emoji = hw_table_name('hw_chapter_emoji_reactions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $emoji)) === $emoji) {
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$emoji} (chapter_id,story_id,user_id,reader_key,emoji,created_at,updated_at)
                 SELECT chapter_id,story_id,IF(%d>0,%d,user_id),%s,emoji,created_at,updated_at
                 FROM (
                   SELECT chapter_id,story_id,user_id,emoji,created_at,updated_at
                   FROM {$emoji} WHERE reader_key=%s
                 ) AS _hw_merge_src
                 ON DUPLICATE KEY UPDATE
                   emoji=VALUES(emoji),
                   user_id=IF(VALUES(user_id)>0,VALUES(user_id),{$emoji}.user_id),
                   updated_at=VALUES(updated_at)",
                $user_id,
                $user_id,
                $user_key,
                $guest_key
            ));
            $merged['merged'] += (int) $wpdb->delete($emoji, ['reader_key' => $guest_key], ['%s']);
        }
    }

    $legacy = new WP_Query([
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'meta_query' => [['key' => 'hw_reader_key', 'value' => $guest_key, 'compare' => '=']],
    ]);
    foreach (($legacy->posts ?: []) as $pid) {
        update_post_meta((int) $pid, 'hw_reader_key', $user_key);
    }
    return $merged;
}

function hw_merge_guest_identity_on_login($user_login, $user) {
    if (!($user instanceof WP_User)) return;
    $guest_key = !empty($_COOKIE['hw_guest_key']) ? sanitize_text_field((string) $_COOKIE['hw_guest_key']) : '';
    if ($guest_key === '' || strpos($guest_key, 'guest_') !== 0) return;
    $user_key = 'user_' . (int) $user->ID;
    $result = hw_merge_reader_identity($guest_key, $user_key);
    hw_integrity_log('identity-merge', ['guest' => $guest_key, 'user' => $user_key, 'result' => $result]);
}
add_action('wp_login', 'hw_merge_guest_identity_on_login', 20, 2);

function hw_db_get_chapter_like($chapter_id, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_chapter_likes');
    return $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id FROM {$table} WHERE chapter_id = %d AND reader_key = %s LIMIT 1",
            (int) $chapter_id,
            sanitize_text_field($reader_key)
        ),
        ARRAY_A
    );
}

function hw_db_insert_chapter_like($chapter_id, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_chapter_likes');
    $now = hw_now_mysql();
    $user_id = is_user_logged_in() ? (int) get_current_user_id() : 0;
    return (int) $wpdb->query(
        $wpdb->prepare(
            "INSERT IGNORE INTO {$table} (chapter_id, reader_key, user_id, created_at, updated_at) VALUES (%d, %s, %d, %s, %s)",
            (int) $chapter_id,
            sanitize_text_field($reader_key),
            $user_id,
            $now,
            $now
        )
    );
}

function hw_db_delete_chapter_like($chapter_id, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_chapter_likes');
    return (int) $wpdb->delete(
        $table,
        ['chapter_id' => (int) $chapter_id, 'reader_key' => sanitize_text_field($reader_key)],
        ['%d', '%s']
    );
}

function hw_db_get_review_vote($review_id, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_review_votes');
    return $wpdb->get_row(
        $wpdb->prepare(
            "SELECT id, vote_value FROM {$table} WHERE review_id = %d AND reader_key = %s LIMIT 1",
            (int) $review_id,
            sanitize_text_field($reader_key)
        ),
        ARRAY_A
    );
}

function hw_db_set_review_vote($review_id, $reader_key, $vote_value) {
    global $wpdb;
    $table = hw_table_name('hw_review_votes');
    $now = hw_now_mysql();
    $user_id = is_user_logged_in() ? (int) get_current_user_id() : 0;
    return (int) $wpdb->query(
        $wpdb->prepare(
            "INSERT INTO {$table} (review_id, reader_key, vote_value, user_id, created_at, updated_at)
             VALUES (%d, %s, %d, %d, %s, %s)
             ON DUPLICATE KEY UPDATE vote_value = VALUES(vote_value), user_id = IF(VALUES(user_id) > 0, VALUES(user_id), user_id), updated_at = VALUES(updated_at)",
            (int) $review_id,
            sanitize_text_field($reader_key),
            (int) $vote_value,
            $user_id,
            $now,
            $now
        )
    );
}

function hw_db_delete_review_vote($review_id, $reader_key) {
    global $wpdb;
    $table = hw_table_name('hw_review_votes');
    return (int) $wpdb->delete(
        $table,
        ['review_id' => (int) $review_id, 'reader_key' => sanitize_text_field($reader_key)],
        ['%d', '%s']
    );
}

/* ============================================================
   STORY INTERACTION RECORDS
============================================================ */

function hw_find_interaction($story_id, $type = '', $reader_key = '') {
    $story_id = (int) $story_id;
    $reader_key = $reader_key ?: hw_current_user_or_guest_key();
    $type = sanitize_text_field($type);
    $row = ($story_id > 0 && $type !== '' && $reader_key !== '')
        ? hw_db_get_interaction($story_id, $type, $reader_key)
        : null;
    if (!empty($row) && !empty($row['interaction_post_id'])) {
        return (int) $row['interaction_post_id'];
    }

    $meta_query = [
        [
            'key' => 'interaction_story',
            'value' => $story_id,
            'compare' => '='
        ],
        [
            'key' => 'hw_reader_key',
            'value' => $reader_key ?: hw_current_user_or_guest_key(),
            'compare' => '='
        ]
    ];

    if ($type !== '') {
        $meta_query[] = [
            'key' => 'interaction_type',
            'value' => $type,
            'compare' => '='
        ];
    }

    $query = new WP_Query([
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'meta_query' => $meta_query
    ]);
    $found = !empty($query->posts) ? (int) $query->posts[0] : 0;
    if ($found && $story_id > 0 && $type !== '' && $reader_key !== '') {
        hw_db_upsert_interaction($story_id, $type, $reader_key, '', $found);
    }
    return $found;
}

function hw_create_interaction($story_id, $type, $reader_key = '') {
    $reader_key = $reader_key ?: hw_current_user_or_guest_key();
    $existing_row = hw_db_get_interaction((int) $story_id, sanitize_text_field($type), sanitize_text_field($reader_key));
    if (!empty($existing_row) && !empty($existing_row['interaction_post_id'])) {
        return (int) $existing_row['interaction_post_id'];
    }

    $interaction_id = wp_insert_post([
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'post_title' => ucfirst($type) . ' - Story #' . $story_id,
        'post_content' => ''
    ]);

    if (is_wp_error($interaction_id) || !$interaction_id) {
        return 0;
    }

    update_post_meta($interaction_id, 'interaction_story', $story_id);
    update_post_meta($interaction_id, 'interaction_type', sanitize_text_field($type));
    update_post_meta($interaction_id, 'hw_reader_key', sanitize_text_field($reader_key));

    if (is_user_logged_in()) {
        update_post_meta($interaction_id, 'hw_user_id', get_current_user_id());
    }
    hw_db_upsert_interaction($story_id, $type, $reader_key, '', (int) $interaction_id);

    /**
     * Generic interaction lifecycle event (add).
     * Consumers can subscribe without coupling to specific AJAX handlers.
     */
    do_action('hw_interaction_event', (int) $story_id, sanitize_text_field($type), 'added', (int) $interaction_id);

    return (int) $interaction_id;
}

/**
 * Generic interaction lifecycle event (remove).
 */
function hw_emit_interaction_removed_event($post_id) {
    $post_id = absint($post_id);
    if (!$post_id || get_post_type($post_id) !== 'story_interaction') return;

    $story_id = (int) get_post_meta($post_id, 'interaction_story', true);
    $type = sanitize_text_field((string) get_post_meta($post_id, 'interaction_type', true));
    $reader_key = sanitize_text_field((string) get_post_meta($post_id, 'hw_reader_key', true));

    if ($story_id > 0 && $type !== '' && $reader_key !== '') {
        hw_db_delete_interaction($story_id, $type, $reader_key);
    }
    if ($story_id > 0) {
        if ($type === 'reader_status') {
            $status = sanitize_text_field((string) get_post_meta($post_id, 'interaction_reader_status', true));
            if ($status !== '') {
                hw_set_int_meta($story_id, $status . '_count', hw_get_int_meta($story_id, $status . '_count') - 1);
            }
        } elseif ($type === 'review') {
            if (function_exists('hw_ratings_after_review_changed')) {
                hw_ratings_after_review_changed($story_id, $post_id);
            }
        }
    }

    if ($story_id > 0 && $type !== '') {
        do_action('hw_interaction_event', $story_id, $type, 'removed', $post_id);
    }
}
add_action('before_delete_post', 'hw_emit_interaction_removed_event');

function hw_get_or_create_interaction($story_id, $type) {
    $reader_key = hw_current_user_or_guest_key();
    $existing = hw_find_interaction($story_id, $type, $reader_key);

    return $existing ?: hw_create_interaction($story_id, $type, $reader_key);
}

/* ============================================================
   AGGREGATE RECALCULATION
============================================================ */

function hw_count_story_interactions($story_id, $type) {
    return hw_db_count_interactions((int) $story_id, $type);
}

function hw_recalculate_basic_aggregates($story_id) {
    if (!hw_is_story($story_id)) return;

    hw_set_int_meta($story_id, 'follow_count', hw_count_story_interactions($story_id, 'follow'));
    hw_set_int_meta($story_id, 'favorite_count', hw_count_story_interactions($story_id, 'favorite'));
}

function hw_recalculate_reader_status_counts($story_id) {
    if (!hw_is_story($story_id)) return;

    $statuses = [
        'want_to_read' => 'want_to_read_count',
        'currently_reading' => 'currently_reading_count',
        'on_hold' => 'on_hold_count',
        'dropped' => 'dropped_count',
        'completed' => 'completed_count'
    ];

    foreach ($statuses as $status => $meta_key) {
        hw_set_int_meta($story_id, $meta_key, hw_db_count_interactions((int) $story_id, 'reader_status', $status));
    }
}

function hw_recalculate_rating_aggregates($story_id) {
    if (!hw_is_story($story_id)) {
        return;
    }
    if (function_exists('hw_recalculate_story_ratings')) {
        hw_recalculate_story_ratings($story_id);
        return;
    }

    $query = new WP_Query([
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => 'interaction_story',
                'value' => $story_id,
                'compare' => '='
            ],
            [
                'key' => 'interaction_type',
                'value' => 'review',
                'compare' => '='
            ]
        ]
    ]);

    $count = 0;
    $overall_sum = 0;
    $category_sum = ['story' => 0.0, 'characters' => 0.0, 'worldbuilding' => 0.0, 'writing' => 0.0, 'pacing' => 0.0];
    $category_count = ['story' => 0, 'characters' => 0, 'worldbuilding' => 0, 'writing' => 0, 'pacing' => 0];
    $subcategory_sum = 0;
    $subcategory_count = 0;
    $recommend_count = 0;
    $not_recommend_count = 0;

    foreach ($query->posts as $interaction_id) {
        $overall = (float) get_post_meta($interaction_id, 'interaction_rating_overall', true);

        if ($overall > 0) {
            $overall_sum += $overall;
            $count++;
        }

        $subs = [
            'story' => 'interaction_rating_story',
            'characters' => 'interaction_rating_characters',
            'worldbuilding' => 'interaction_rating_worldbuilding',
            'writing' => 'interaction_rating_writing',
            'pacing' => 'interaction_rating_pacing'
        ];

        foreach ($subs as $label => $field) {
            $value = (float) get_post_meta($interaction_id, $field, true);
            if ($value > 0) {
                $category_sum[$label] += $value;
                $category_count[$label]++;
                $subcategory_sum += $value;
                $subcategory_count++;
            }
        }

        $recommend = get_post_meta($interaction_id, 'interaction_recommend', true);

        if ($recommend === '1' || $recommend === 1 || $recommend === true || $recommend === 'yes') {
            $recommend_count++;
        } elseif ($recommend !== '') {
            $not_recommend_count++;
        }
    }

    $weighted = $count > 0 ? round($overall_sum / $count, 2) : 0;
    $subcategory_composite = $subcategory_count > 0 ? round($subcategory_sum / $subcategory_count, 2) : 0;
    $recommend_total = $recommend_count + $not_recommend_count;
    $recommend_percent = $recommend_total > 0 ? round(($recommend_count / $recommend_total) * 100, 1) : 0;

    hw_set_int_meta($story_id, 'rating_count', $count);
    update_post_meta($story_id, 'rating_weighted', $weighted);
    update_post_meta($story_id, 'hw_rating_overall_sum', round($overall_sum, 4));
    update_post_meta($story_id, 'rating_subcategory_composite', $subcategory_composite);
    hw_set_int_meta($story_id, 'recommend_count', $recommend_count);
    hw_set_int_meta($story_id, 'not_recommend_count', $not_recommend_count);
    update_post_meta($story_id, 'recommend_percent', $recommend_percent);
    foreach ($category_sum as $label => $sum) {
        $cnt = (int) $category_count[$label];
        update_post_meta($story_id, 'hw_rating_' . $label . '_sum', round((float) $sum, 4));
        hw_set_int_meta($story_id, 'hw_rating_' . $label . '_count', $cnt);
        update_post_meta($story_id, 'rating_' . $label . '_average', $cnt > 0 ? round(((float) $sum) / $cnt, 2) : 0);
    }
}

function hw_recalculate_all_story_aggregates($story_id) {
    hw_recalculate_basic_aggregates($story_id);
    hw_recalculate_reader_status_counts($story_id);
    hw_recalculate_rating_aggregates($story_id);
}

/* ============================================================
   FOLLOW / FAVORITE AJAX
============================================================ */

function hw_reader_follows_story($story_id, $reader_key = '') {
    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return false;
    }
    if ($reader_key === '') {
        $reader_key = hw_current_user_or_guest_key();
    }
    if (hw_find_interaction($story_id, 'follow', $reader_key)) {
        return true;
    }
    return (bool) hw_find_interaction($story_id, 'favorite', $reader_key);
}

function hw_story_public_follow_count($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return 0;
    }
    $follow = hw_get_int_meta($story_id, 'follow_count');
    $legacy_favorite = hw_get_int_meta($story_id, 'favorite_count');
    return $follow + $legacy_favorite;
}

function hw_ajax_toggle_interaction() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('toggle_interaction', 40, 60);
    }

    $story_id = hw_get_story_id_from_request();
    $type = isset($_POST['type']) ? sanitize_text_field($_POST['type']) : 'follow';

    if (!$story_id) hw_json_fail('Invalid story.');
    if ($type !== 'follow') {
        hw_json_fail('Invalid interaction.');
    }

    $reader_key = hw_current_user_or_guest_key();
    $existing_follow = hw_find_interaction($story_id, 'follow', $reader_key);
    $existing_favorite = hw_find_interaction($story_id, 'favorite', $reader_key);

    if ($existing_follow || $existing_favorite) {
        if ($existing_follow) {
            wp_delete_post($existing_follow, true);
        }
        if ($existing_favorite) {
            wp_delete_post($existing_favorite, true);
        }
        $active = false;
    } else {
        hw_create_interaction($story_id, 'follow', $reader_key);
        $active = true;
    }

    hw_set_int_meta($story_id, 'follow_count', hw_db_count_interactions($story_id, 'follow'));
    hw_set_int_meta($story_id, 'favorite_count', hw_db_count_interactions($story_id, 'favorite'));

    hw_json_success([
        'active' => $active,
        'type' => 'follow',
        'follow_count' => hw_story_public_follow_count($story_id),
    ]);
}
add_action('wp_ajax_hw_toggle_interaction', 'hw_ajax_toggle_interaction');
add_action('wp_ajax_nopriv_hw_toggle_interaction', 'hw_ajax_toggle_interaction');

/* ============================================================
   READER STATUS AJAX
============================================================ */

function hw_ajax_set_reader_status() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $story_id = hw_get_story_id_from_request();
    $status = isset($_POST['status']) ? sanitize_text_field($_POST['status']) : '';

    $allowed = ['want_to_read', 'currently_reading', 'on_hold', 'dropped', 'completed', 'none'];

    if (!$story_id) hw_json_fail('Invalid story.');
    if (!in_array($status, $allowed, true)) hw_json_fail('Invalid reader status.');

    $reader_key = hw_current_user_or_guest_key();
    $existing = hw_find_interaction($story_id, 'reader_status', $reader_key);
    $old_status = $existing ? sanitize_text_field((string) get_post_meta($existing, 'interaction_reader_status', true)) : '';

    if ($status === 'none') {
        if ($existing) {
            wp_delete_post($existing, true);
        }
    } else {
        $interaction_id = $existing ?: hw_create_interaction($story_id, 'reader_status', $reader_key);
        update_post_meta($interaction_id, 'interaction_reader_status', $status);
        hw_db_upsert_interaction($story_id, 'reader_status', $reader_key, $status, (int) $interaction_id);
        if ($old_status !== $status) {
            if ($old_status !== '') {
                $old_key = $old_status . '_count';
                hw_set_int_meta($story_id, $old_key, hw_get_int_meta($story_id, $old_key) - 1);
            }
            $new_key = $status . '_count';
            hw_set_int_meta($story_id, $new_key, hw_get_int_meta($story_id, $new_key) + 1);
        }
    }

    /**
     * @param int    $story_id
     * @param string $status
     * @param string $old_status
     * @param string $reader_key
     */
    do_action('hw_reader_status_changed', (int) $story_id, (string) $status, (string) $old_status, (string) $reader_key);

    hw_json_success([
        'status' => $status,
        'want_to_read_count' => hw_get_int_meta($story_id, 'want_to_read_count'),
        'currently_reading_count' => hw_get_int_meta($story_id, 'currently_reading_count'),
        'on_hold_count' => hw_get_int_meta($story_id, 'on_hold_count'),
        'dropped_count' => hw_get_int_meta($story_id, 'dropped_count'),
        'completed_count' => hw_get_int_meta($story_id, 'completed_count')
    ]);
}
add_action('wp_ajax_hw_set_reader_status', 'hw_ajax_set_reader_status');
add_action('wp_ajax_nopriv_hw_set_reader_status', 'hw_ajax_set_reader_status');

/* ============================================================
   STORY VIEW TRACKING AJAX
============================================================ */

function hw_ajax_track_story_view() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $story_id = hw_get_story_id_from_request();
    if (!$story_id) hw_json_fail('Invalid story.');

    $total_views = hw_get_int_meta($story_id, 'total_views') + 1;
    hw_set_int_meta($story_id, 'total_views', $total_views);

    $reader_key = hw_current_user_or_guest_key();
    $unique_key = 'hw_viewed_story_' . $story_id;

    $already_viewed = isset($_COOKIE[$unique_key]);

    if (!$already_viewed) {
        setcookie($unique_key, '1', time() + MONTH_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN);

        $unique_views = hw_get_int_meta($story_id, 'unique_views') + 1;
        hw_set_int_meta($story_id, 'unique_views', $unique_views);

        $existing = hw_find_interaction($story_id, 'view', $reader_key);
        if (!$existing) {
            hw_create_interaction($story_id, 'view', $reader_key);
        }
    }

    hw_json_success([
        'total_views' => hw_get_int_meta($story_id, 'total_views'),
        'unique_views' => hw_get_int_meta($story_id, 'unique_views')
    ]);
}
add_action('wp_ajax_hw_track_story_view', 'hw_ajax_track_story_view');
add_action('wp_ajax_nopriv_hw_track_story_view', 'hw_ajax_track_story_view');

/* ============================================================
   RATING / REVIEW AJAX
============================================================ */

function hw_clean_rating($value) {
    $value = (float) $value;
    if ($value < 0) $value = 0;
    if ($value > 5) $value = 5;
    return round($value, 2);
}

function hw_ajax_submit_review() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('submit_review', 12, 300);
    }

    $story_id = hw_get_story_id_from_request();
    if (!$story_id) hw_json_fail('Invalid story.');

    $reader_key = hw_current_user_or_guest_key();
    $existing = hw_find_interaction($story_id, 'review', $reader_key);
    $interaction_id = $existing ?: hw_create_interaction($story_id, 'review', $reader_key);
    $is_new_review = !$existing;
    $old_overall = (float) get_post_meta($interaction_id, 'interaction_rating_overall', true);
    $old_story = (float) get_post_meta($interaction_id, 'interaction_rating_story', true);
    $old_characters = (float) get_post_meta($interaction_id, 'interaction_rating_characters', true);
    $old_worldbuilding = (float) get_post_meta($interaction_id, 'interaction_rating_worldbuilding', true);
    $old_writing = (float) get_post_meta($interaction_id, 'interaction_rating_writing', true);
    $old_pacing = (float) get_post_meta($interaction_id, 'interaction_rating_pacing', true);
    $old_recommend = get_post_meta($interaction_id, 'interaction_recommend', true);

    $fields = [
        'interaction_rating_overall',
        'interaction_rating_story',
        'interaction_rating_characters',
        'interaction_rating_worldbuilding',
        'interaction_rating_writing',
        'interaction_rating_pacing'
    ];

    foreach ($fields as $field) {
        if (isset($_POST[$field])) {
            update_post_meta($interaction_id, $field, hw_clean_rating($_POST[$field]));
        }
    }

    if (isset($_POST['interaction_recommend'])) {
        $recommend = sanitize_text_field($_POST['interaction_recommend']);
        update_post_meta($interaction_id, 'interaction_recommend', $recommend === '1' ? '1' : '0');
    }

    if (isset($_POST['interaction_review'])) {
        update_post_meta($interaction_id, 'interaction_review', wp_kses_post($_POST['interaction_review']));
    }

    if (function_exists('hw_ratings_after_review_changed')) {
        hw_ratings_after_review_changed($story_id, $interaction_id);
    } else {
        hw_recalculate_rating_aggregates($story_id);
    }

    /**
     * @param int    $story_id
     * @param int    $interaction_id
     * @param string $reader_key
     * @param bool   $is_new_review
     */
    do_action('hw_review_submitted', (int) $story_id, (int) $interaction_id, (string) $reader_key, (bool) $is_new_review);

    $display = function_exists('hw_ratings_public_display')
        ? hw_ratings_public_display($story_id)
        : [
            'score' => hw_get_float_meta($story_id, 'rating_weighted'),
            'count' => hw_get_int_meta($story_id, 'rating_count'),
            'confidence' => 0,
            'subtitle' => '',
        ];

    hw_json_success([
        'rating_count' => (int) ($display['count'] ?? hw_get_int_meta($story_id, 'rating_count')),
        'rating_weighted' => (float) ($display['score'] ?? hw_get_float_meta($story_id, 'rating_weighted')),
        'rating_confidence' => (float) ($display['confidence'] ?? 0),
        'rating_subtitle' => (string) ($display['subtitle'] ?? ''),
        'rating_subcategory_composite' => hw_get_float_meta($story_id, 'rating_subcategory_composite'),
        'recommend_count' => hw_get_int_meta($story_id, 'recommend_count'),
        'not_recommend_count' => hw_get_int_meta($story_id, 'not_recommend_count'),
        'recommend_percent' => hw_get_float_meta($story_id, 'recommend_percent'),
    ]);
}
add_action('wp_ajax_hw_submit_review', 'hw_ajax_submit_review');
add_action('wp_ajax_nopriv_hw_submit_review', 'hw_ajax_submit_review');

/* ============================================================
   FRONTEND DATA EXPORT
============================================================ */

function hw_enqueue_core_frontend_data() {
    if (is_admin()) return;

    wp_register_script('hw-core-data', '', [], HW_CORE_VERSION, true);
    wp_enqueue_script('hw-core-data');

    wp_localize_script('hw-core-data', 'HearthwriteCore', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('hw_story_nonce')
    ]);
}
add_action('wp_enqueue_scripts', 'hw_enqueue_core_frontend_data');

/* ============================================================
   ADMIN MANUAL RECALCULATION
============================================================ */

function hw_admin_recalculate_story_on_save($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (get_post_type($post_id) !== 'story') return;

    hw_recalculate_all_story_aggregates($post_id);
}
add_action('save_post_story', 'hw_admin_recalculate_story_on_save');

function hw_run_integrity_repair($story_id = 0) {
    $story_id = (int) $story_id;
    $result = [
        'interaction_dedupe' => [
            'follow' => hw_dedupe_interaction_rows_by_type('follow', $story_id),
            'favorite' => hw_dedupe_interaction_rows_by_type('favorite', $story_id),
            'reader_status' => hw_dedupe_interaction_rows_by_type('reader_status', $story_id),
            'review' => hw_dedupe_interaction_rows_by_type('review', $story_id),
        ],
        'legacy_dedupe' => hw_dedupe_legacy_interaction_posts($story_id, ['follow', 'favorite', 'reader_status', 'review']),
        'aggregate_recount' => hw_repair_follow_favorite_status_counts($story_id),
        'rating_recount' => ['story' => (int) $story_id],
        'review_vote_recount' => hw_recount_review_votes_from_table($story_id),
        'chapter_like_recount' => hw_recount_chapter_likes_from_table($story_id),
        'tracking_repair' => function_exists('hw_tracking_repair_integrity') ? hw_tracking_repair_integrity($story_id) : ['skipped' => true],
    ];
    if ($story_id > 0) {
        hw_recalculate_rating_aggregates($story_id);
    } else {
        $stories = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        foreach (($stories->posts ?: []) as $sid) {
            hw_recalculate_rating_aggregates((int) $sid);
        }
        $result['rating_recount'] = ['stories' => (int) count($stories->posts ?: [])];
    }
    hw_integrity_log('repair-complete', $result);
    return $result;
}

function hw_admin_repair_integrity() {
    if (!current_user_can('manage_options')) wp_die('Forbidden');
    check_admin_referer('hw_repair_integrity');
    $story_id = isset($_GET['story_id']) ? absint($_GET['story_id']) : 0;
    $all = isset($_GET['all']) ? absint($_GET['all']) : 0;
    if ($all !== 1) {
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            wp_die('Invalid story_id. Pass ?story_id=123 or ?all=1');
        }
    } else {
        $story_id = 0;
    }
    $result = hw_run_integrity_repair($story_id);
    set_transient('hw_last_integrity_repair_result', $result, 10 * MINUTE_IN_SECONDS);
    $redirect = wp_get_referer();
    if (!$redirect) $redirect = admin_url();
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_hw_repair_integrity', 'hw_admin_repair_integrity');

/**
 * Hearthwrite Custom Reader Lists System
 * Custom lists only. No default lists.
 */

if (!defined('ABSPATH')) exit;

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

    return sanitize_text_field($_COOKIE['hw_guest_key']);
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
        $wpdb->prepare("SELECT id, label, created_at FROM {$lists_table} WHERE reader_key = %s ORDER BY created_at ASC", $reader_key),
        ARRAY_A
    );
    if (empty($rows)) return [];
    $ids = array_map(function($r){ return (int) $r['id']; }, $rows);
    $in = implode(',', array_fill(0, count($ids), '%d'));
    $items = $wpdb->get_results(
        $wpdb->prepare("SELECT list_id, story_id FROM {$items_table} WHERE list_id IN ({$in})", $ids),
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
    $exists_list = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$lists_table} WHERE id=%d AND reader_key=%s", $raw_list_id, $reader_key));
    if ($exists_list <= 0) return false;
    $existing = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$items_table} WHERE list_id=%d AND story_id=%d", $raw_list_id, $story_id));
    if ($existing > 0) {
        $wpdb->delete($items_table, ['list_id' => $raw_list_id, 'story_id' => $story_id], ['%d', '%d']);
        $active = false;
    } else {
        $wpdb->insert($items_table, ['list_id' => $raw_list_id, 'story_id' => $story_id, 'created_at' => current_time('mysql')], ['%d', '%d', '%s']);
        update_post_meta($story_id, 'hw_custom_list_add_count', (int) get_post_meta($story_id, 'hw_custom_list_add_count', true) + 1);
        $active = true;
    }
    $stories = $wpdb->get_col($wpdb->prepare("SELECT story_id FROM {$items_table} WHERE list_id=%d", $raw_list_id));
    $list_row = $wpdb->get_row($wpdb->prepare("SELECT label, created_at FROM {$lists_table} WHERE id=%d LIMIT 1", $raw_list_id), ARRAY_A);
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

    $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';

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

/* ============================================================
   CHAPTER LIKE SYSTEM
============================================================ */

function hw_find_chapter_like($chapter_id) {
    $reader_key = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
    $row = hw_db_get_chapter_like((int) $chapter_id, $reader_key);
    return !empty($row['id']) ? (int) $row['id'] : 0;
}

function hw_ajax_toggle_chapter_like() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('chapter_like', 40, 60);
    }

    $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;

    if (!$chapter_id || get_post_type($chapter_id) !== 'chapter') {
        wp_send_json_error(['message' => 'Invalid chapter.']);
    }

    $reader_key = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
    $old_exists = hw_find_chapter_like($chapter_id) ? true : false;

    if ($old_exists) {
        $deleted = hw_db_delete_chapter_like($chapter_id, $reader_key);
        $new_exists = hw_find_chapter_like($chapter_id) ? true : false;
        if ($deleted > 0 && !$new_exists) {
            hw_set_int_meta($chapter_id, 'hw_chapter_like_count', hw_get_int_meta($chapter_id, 'hw_chapter_like_count') - 1);
        }
        $active = $new_exists;
    } else {
        $inserted = hw_db_insert_chapter_like($chapter_id, $reader_key);
        $new_exists = hw_find_chapter_like($chapter_id) ? true : false;
        if ($inserted > 0 && $new_exists) {
            hw_set_int_meta($chapter_id, 'hw_chapter_like_count', hw_get_int_meta($chapter_id, 'hw_chapter_like_count') + 1);
            $story_id = (int) wp_get_post_parent_id($chapter_id);
            /**
             * Fires when a reader likes a chapter (not on unlike).
             *
             * @param int    $chapter_id
             * @param int    $story_id
             * @param string $reader_key
             * @param array  $context
             */
            do_action('hw_chapter_liked', $chapter_id, $story_id, $reader_key, ['active' => true]);
        }
        $active = $new_exists;
    }
    $like_count = hw_get_int_meta($chapter_id, 'hw_chapter_like_count');

    wp_send_json_success([
        'active' => $active,
        'chapter_id' => $chapter_id,
        'like_count' => $like_count
    ]);
}
add_action('wp_ajax_hw_toggle_chapter_like', 'hw_ajax_toggle_chapter_like');
add_action('wp_ajax_nopriv_hw_toggle_chapter_like', 'hw_ajax_toggle_chapter_like');


/* ============================================================
   REVIEW UPVOTE SYSTEM
============================================================ */

function hw_find_review_upvote($review_id) {
    $reader_key = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
    $row = hw_db_get_review_vote((int) $review_id, $reader_key);
    return (!empty($row) && (int) $row['vote_value'] === 1) ? 1 : 0;
}

function hw_ajax_toggle_review_upvote() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('review_upvote', 40, 60);
    }

    $review_id = isset($_POST['review_id']) ? absint($_POST['review_id']) : 0;

    if (!$review_id || get_post_type($review_id) !== 'story_interaction') {
        wp_send_json_error(['message' => 'Invalid review.']);
    }

    $reader_key = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
    $row = hw_db_get_review_vote($review_id, $reader_key);
    $old_vote = !empty($row) ? (int) $row['vote_value'] : 0;
    $up = hw_get_int_meta($review_id, 'hw_review_upvote_count');
    $down = hw_get_int_meta($review_id, 'hw_review_downvote_count');

    if ($old_vote === 1) {
        hw_db_delete_review_vote($review_id, $reader_key);
    } else {
        hw_db_set_review_vote($review_id, $reader_key, 1);
    }
    $new_row = hw_db_get_review_vote($review_id, $reader_key);
    $new_vote = !empty($new_row) ? (int) $new_row['vote_value'] : 0;
    if ($old_vote !== $new_vote) {
        if ($old_vote === 1) $up = max(0, $up - 1);
        if ($old_vote === -1) $down = max(0, $down - 1);
        if ($new_vote === 1) $up++;
        if ($new_vote === -1) $down++;
    }
    $active = ($new_vote === 1);
    update_post_meta($review_id, 'hw_review_upvote_count', $up);
    update_post_meta($review_id, 'hw_review_downvote_count', $down);
    update_post_meta($review_id, 'hw_review_net_score', $up - $down);

    $story_id = (int) get_post_meta($review_id, 'interaction_story', true);
    if ($story_id > 0 && function_exists('hw_schedule_story_rating_recalculation')) {
        hw_schedule_story_rating_recalculation($story_id);
        $uid = function_exists('hw_ratings_review_user_id') ? hw_ratings_review_user_id($review_id) : 0;
        if ($uid > 0 && function_exists('hw_recalculate_reviewer_profile')) {
            hw_recalculate_reviewer_profile($uid);
        }
    }

    wp_send_json_success([
        'active' => $active,
        'review_id' => $review_id,
        'upvote_count' => $up,
        'upvotes' => $up,
        'downvotes' => $down,
        'net_score' => ($up - $down),
    ]);
}
add_action('wp_ajax_hw_toggle_review_upvote', 'hw_ajax_toggle_review_upvote');
add_action('wp_ajax_nopriv_hw_toggle_review_upvote', 'hw_ajax_toggle_review_upvote');

/* ============================================================
   REVIEW VOTE SYSTEM: UPVOTE / DOWNVOTE / NET SCORE
============================================================ */

function hw_find_review_vote($review_id) {
    $reader_key = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
    $row = hw_db_get_review_vote((int) $review_id, $reader_key);
    return !empty($row) ? (int) $row['vote_value'] : 0;
}

function hw_recalculate_review_vote_score($review_id) {
    $up = hw_get_int_meta($review_id, 'hw_review_upvote_count');
    $down = hw_get_int_meta($review_id, 'hw_review_downvote_count');
    return ['up' => $up, 'down' => $down, 'net' => $up - $down];
}

function hw_ajax_vote_review() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('vote_review', 40, 60);
    }

    $review_id = isset($_POST['review_id']) ? absint($_POST['review_id']) : 0;
    $vote_value = isset($_POST['vote_value']) ? intval($_POST['vote_value']) : 0;

    if (!$review_id || get_post_type($review_id) !== 'story_interaction') {
        wp_send_json_error(['message' => 'Invalid review.']);
    }

    if (!in_array($vote_value, [1, -1], true)) {
        wp_send_json_error(['message' => 'Invalid vote.']);
    }

    $reader_key = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
    $row = hw_db_get_review_vote($review_id, $reader_key);
    $old_vote = !empty($row) ? (int) $row['vote_value'] : 0;
    $up = hw_get_int_meta($review_id, 'hw_review_upvote_count');
    $down = hw_get_int_meta($review_id, 'hw_review_downvote_count');

    if ($old_vote === $vote_value) {
        hw_db_delete_review_vote($review_id, $reader_key);
    } else {
        hw_db_set_review_vote($review_id, $reader_key, $vote_value);
    }
    $new_row = hw_db_get_review_vote($review_id, $reader_key);
    $new_vote = !empty($new_row) ? (int) $new_row['vote_value'] : 0;
    if ($old_vote !== $new_vote) {
        if ($old_vote === 1) $up = max(0, $up - 1);
        if ($old_vote === -1) $down = max(0, $down - 1);
        if ($new_vote === 1) $up++;
        if ($new_vote === -1) $down++;
    }
    $active = $new_vote;
    update_post_meta($review_id, 'hw_review_upvote_count', $up);
    update_post_meta($review_id, 'hw_review_downvote_count', $down);
    update_post_meta($review_id, 'hw_review_net_score', $up - $down);
    $score = ['up' => $up, 'down' => $down, 'net' => $up - $down];

    $story_id = (int) get_post_meta($review_id, 'interaction_story', true);
    if ($story_id > 0 && function_exists('hw_schedule_story_rating_recalculation')) {
        hw_schedule_story_rating_recalculation($story_id);
        $uid = function_exists('hw_ratings_review_user_id') ? hw_ratings_review_user_id($review_id) : 0;
        if ($uid > 0 && function_exists('hw_recalculate_reviewer_profile')) {
            hw_recalculate_reviewer_profile($uid);
        }
    }

    wp_send_json_success([
        'review_id' => $review_id,
        'active' => $active,
        'upvotes' => $score['up'],
        'downvotes' => $score['down'],
        'net_score' => $score['net'],
    ]);
}
add_action('wp_ajax_hw_vote_review', 'hw_ajax_vote_review');
add_action('wp_ajax_nopriv_hw_vote_review', 'hw_ajax_vote_review');

/* ============================================================
   HOMEPAGE DISCOVERY SNAPSHOT (V1)
============================================================ */

if (!defined('HW_HOME_SNAPSHOT_VERSION')) {
    define('HW_HOME_SNAPSHOT_VERSION', 1);
}
if (!defined('HW_HOME_SNAPSHOT_OPTION')) {
    define('HW_HOME_SNAPSHOT_OPTION', 'hw_home_snapshot_v1');
}
if (!defined('HW_HOME_FEATURED_CONFIG_OPTION')) {
    define('HW_HOME_FEATURED_CONFIG_OPTION', 'hw_featured_config');
}
if (!defined('HW_HOME_SNAPSHOT_LOCK_KEY')) {
    define('HW_HOME_SNAPSHOT_LOCK_KEY', 'hw_home_snapshot_build_lock');
}
if (!defined('HW_HOME_SNAPSHOT_CRON_HOOK')) {
    define('HW_HOME_SNAPSHOT_CRON_HOOK', 'hw_home_rebuild_snapshot_event');
}
if (!defined('HW_COLLECTIONS_SNAPSHOT_VERSION')) {
    define('HW_COLLECTIONS_SNAPSHOT_VERSION', 1);
}
if (!defined('HW_COLLECTIONS_SNAPSHOT_OPTION')) {
    define('HW_COLLECTIONS_SNAPSHOT_OPTION', 'hw_collections_snapshot_v1');
}
if (!defined('HW_COLLECTIONS_SNAPSHOT_LOCK_KEY')) {
    define('HW_COLLECTIONS_SNAPSHOT_LOCK_KEY', 'hw_collections_snapshot_build_lock');
}
if (!defined('HW_COLLECTIONS_SNAPSHOT_CRON_HOOK')) {
    define('HW_COLLECTIONS_SNAPSHOT_CRON_HOOK', 'hw_collections_rebuild_snapshot_event');
}
if (!defined('HW_COLLECTIONS_SNAPSHOT_DIAG_TRANSIENT')) {
    define('HW_COLLECTIONS_SNAPSHOT_DIAG_TRANSIENT', 'hw_collections_last_snapshot_diagnostics');
}

/**
 * Ensure core genre taxonomy terms exist (Pods `genre` taxonomy). Idempotent; records last run in options.
 *
 * @return array{added:string[],existed:string[],errors:string[]}
 */
function hw_genre_ensure_core_terms() {
    $out = ['added' => [], 'existed' => [], 'errors' => []];
    if (!taxonomy_exists('genre')) {
        $out['errors'][] = 'genre_taxonomy_missing';
        update_option('hw_genre_seed_report', array_merge($out, ['checked_at' => current_time('mysql')]), false);
        return $out;
    }
    $defs = [
        ['name' => 'Fantasy', 'slug' => 'fantasy'],
        ['name' => 'Science Fiction', 'slug' => 'science-fiction'],
        ['name' => 'Romance', 'slug' => 'romance'],
        ['name' => 'Mystery', 'slug' => 'mystery'],
        ['name' => 'Thriller', 'slug' => 'thriller'],
        ['name' => 'Horror', 'slug' => 'horror'],
        ['name' => 'Adventure', 'slug' => 'adventure'],
        ['name' => 'Action', 'slug' => 'action'],
        ['name' => 'Drama', 'slug' => 'drama'],
        ['name' => 'Comedy', 'slug' => 'comedy'],
    ];
    foreach ($defs as $d) {
        $slug = (string) ($d['slug'] ?? '');
        $name = (string) ($d['name'] ?? '');
        if ($slug === '' || $name === '') {
            continue;
        }
        if (term_exists($slug, 'genre')) {
            $out['existed'][] = $slug;
            continue;
        }
        if ($slug === 'science-fiction') {
            foreach (['sci-fi', 'scifi', 'science_fiction'] as $alt) {
                if (term_exists($alt, 'genre')) {
                    $out['existed'][] = $slug . '(as:' . $alt . ')';
                    continue 2;
                }
            }
        }
        $r = wp_insert_term($name, 'genre', ['slug' => $slug]);
        if (is_wp_error($r)) {
            $out['errors'][] = $slug . ':' . $r->get_error_code();
            continue;
        }
        $out['added'][] = $slug;
    }
    update_option('hw_genre_seed_report', array_merge($out, ['checked_at' => current_time('mysql')]), false);
    return $out;
}

add_action('init', static function () {
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        return;
    }
    $v = (int) get_option('hw_genre_core_seed_version', 0);
    if ($v >= 3) {
        return;
    }
    hw_genre_ensure_core_terms();
    update_option('hw_genre_core_seed_version', 3, false);
}, 25);

/**
 * Story classification (not genre):
 * - Primary taxonomy term: Original XOR Fanfiction
 * - Independent flag: Short Story (meta: hw_story_is_short_story)
 */
function hw_register_story_category_taxonomy() {
    if (taxonomy_exists('story_category')) {
        return;
    }
    register_taxonomy('story_category', ['story'], [
        'labels' => [
            'name' => _x('Story Categories', 'taxonomy general name', 'default'),
            'singular_name' => _x('Story Category', 'taxonomy singular name', 'default'),
            'search_items' => __('Search Story Categories', 'default'),
            'all_items' => __('All Story Categories', 'default'),
            'edit_item' => __('Edit Story Category', 'default'),
            'update_item' => __('Update Story Category', 'default'),
            'add_new_item' => __('Add New Story Category', 'default'),
            'new_item_name' => __('New Story Category Name', 'default'),
            'menu_name' => __('Story Categories', 'default'),
        ],
        'public' => true,
        'show_ui' => true,
        'show_in_menu' => true,
        'show_in_nav_menus' => false,
        'show_in_rest' => true,
        'show_admin_column' => true,
        'hierarchical' => false,
        'rewrite' => ['slug' => 'story-category', 'with_front' => false],
    ]);
}
add_action('init', 'hw_register_story_category_taxonomy', 5);

function hw_story_category_seed_default_terms() {
    if (!taxonomy_exists('story_category')) {
        return;
    }
    $defs = [
        'original' => __('Original', 'default'),
        'fanfiction' => __('Fanfiction', 'default'),
    ];
    foreach ($defs as $slug => $label) {
        if (term_exists($slug, 'story_category')) {
            continue;
        }
        wp_insert_term($label, 'story_category', ['slug' => $slug]);
    }
}
add_action('init', 'hw_story_category_seed_default_terms', 15);

function hw_story_category_enforce_story_type_logic($post_id, $post, $update) {
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    if (!$post instanceof WP_Post || $post->post_type !== 'story') {
        return;
    }
    $terms = wp_get_post_terms($post_id, 'story_category', ['orderby' => 'term_id']);
    if (is_wp_error($terms) || empty($terms)) {
        return;
    }
    $keep_primary = 0;
    $keep_ids = [];
    $is_short = 0;
    foreach ((array) $terms as $t) {
        if (!$t instanceof WP_Term) {
            continue;
        }
        $slug = (string) $t->slug;
        if ($slug === 'short-story') {
            $is_short = 1;
            continue;
        }
        if (!in_array($slug, ['original', 'fanfiction'], true)) {
            continue;
        }
        if ($keep_primary <= 0) {
            $keep_primary = (int) $t->term_id;
        }
    }
    if ($keep_primary > 0) {
        $keep_ids[] = $keep_primary;
    }
    wp_set_post_terms($post_id, $keep_ids, 'story_category', false);
    update_post_meta($post_id, 'hw_story_is_short_story', $is_short ? 1 : 0);
}
add_action('save_post_story', 'hw_story_category_enforce_story_type_logic', 30, 3);

function hw_story_tag_category_defs() {
    return [
        'trope' => __('Tropes', 'default'),
        'setting' => __('Setting', 'default'),
        'protagonist' => __('Protagonist', 'default'),
        'theme' => __('Themes', 'default'),
        'tone' => __('Tone / Mood', 'default'),
        'narrative_style' => __('Narrative Style', 'default'),
        'content_flag' => __('Content Flag', 'default'),
        'mechanic' => __('Story Systems', 'default'),
    ];
}

function hw_story_tag_starter_seed_map() {
    return [
        'trope' => [
            'Enemies to Lovers', 'Friends to Lovers', 'Rivals to Lovers', 'Slow Burn Romance', 'Love Triangle',
            'Fake Dating', 'Marriage of Convenience', 'Childhood Friends', 'Opposites Attract', 'Forbidden Love',
            'Unrequited Love', 'Second Chance Romance', 'Found Family', 'Betrayal', 'Fish Out of Water',
            'Misunderstandings', 'Murder Mystery', 'Conspiracy', 'Paranormal Investigation', 'Artifact Hunting',
            'Alien Invasion', 'Post-Apocalyptic', 'Survival Horror', 'Haunted House', 'Serial Killer',
            'Dragon Riders', 'Summoning', 'Dungeon Crawling', 'Kingdom Building', 'Sword and Sorcery',
            'Psychological Horror', 'Cosmic Horror', 'Body Horror', 'Time Travel', 'Space Opera', 'Cyberpunk',
            'Interstellar War', 'Cultivation Journey', 'Action Heavy', 'Slice of Life', 'Romance',
            'Fantasy', 'Sci-Fi', 'Mystery', 'Horror', 'Drama', 'Comedy', 'Workplace Comedy',
            'Everyday Life', 'School Romance', 'Cozy Mystery', 'Satirical Comedy', 'Polyamory',
            'Reverse Harem', 'Harem', 'LGBTQ+', 'Yuri', 'Yaoi', 'Tsundere', 'Yandere', 'Kuudere',
        ],
        'setting' => [
            'Medieval', 'Modern', 'Futuristic', 'Academy', 'Urban', 'School Life', 'Cafe Setting', 'Workplace',
            'Magic Academy', 'Interstellar', 'Space Station', 'Virtual Reality', 'Mythology Inspired',
            'High Fantasy', 'Low Fantasy', 'Dark Fantasy', 'Alternate World', 'Coastal', 'Small Town', 'Kingdom',
            'Space Colony', 'Ruined World', 'Dungeon World', 'Steampunk City',
        ],
        'protagonist' => [
            'Female Lead', 'Male Lead', 'Multiple Protagonists', 'Antihero', 'Villain Protagonist',
            'Morally Gray Protagonist', 'Overpowered Protagonist', 'Genius Protagonist', 'Weak to Strong',
            'Nonhuman Protagonist', 'Detective Lead', 'Dominant Female Lead', 'Dominant Male Lead',
            'Soft Male Lead', 'Strong Female Lead', 'Protective Love Interest', 'Female Protagonist',
            'Male Protagonist', 'Overpowered MC', 'Villain MC',
        ],
        'theme' => [
            'Revenge', 'Survival', 'Power', 'Corruption', 'Redemption', 'Identity', 'Justice', 'Loss', 'Hope',
            'Loyalty', 'Ambition', 'Freedom', 'Sacrifice', 'Belonging', 'Trust', 'Betrayal and Forgiveness',
            'Coming of Age', 'Healing from Trauma', 'Political Intrigue',
        ],
        'tone' => [
            'Dark', 'Gritty', 'Wholesome', 'Hopeful', 'Melancholic', 'Chaotic', 'Tense', 'Atmospheric',
            'Heartwarming', 'Comedy', 'Fluffy Romance', 'Angst', 'Wholesome Romance', 'Toxic Relationship',
            'Cozy', 'Healing', 'Satire', 'Lighthearted', 'Dramatic', 'Romantic Tension',
        ],
        'narrative_style' => [
            'First Person', 'Third Person', 'Multiple POV', 'Unreliable Narrator', 'Fast-Paced', 'Slow Burn',
            'Nonlinear Narrative', 'Episodic', 'Dual Timeline',
        ],
        'content_flag' => [
            'Gore', 'Graphic Violence', 'Sexual Content', 'Abuse', 'Suicide', 'Drug Use', 'Mature Themes',
            'Self-Harm', 'Body Horror',
        ],
        'mechanic' => [
            'Cultivation', 'Leveling System', 'LitRPG', 'Skill Trees', 'Deckbuilding', 'Monster Evolution',
            'Regression', 'Reincarnation', 'System Apocalypse', 'Time Loop', 'Survival System', 'Magic System',
            'AI Companion', 'Genetic Engineering', 'Mecha', 'Progression Fantasy', 'Class System',
        ],
    ];
}

function hw_story_tag_normalize_slug($value) {
    $v = strtolower(trim((string) $value));
    $v = str_replace('_', '-', $v);
    $v = preg_replace('/\s+/', '-', $v);
    $v = str_replace(['&', '+'], ['and', 'plus'], $v);
    $v = preg_replace('/-+/', '-', (string) $v);
    $v = trim((string) $v, '-');
    return sanitize_title($v);
}

function hw_story_tag_alias_map() {
    return [
        'sci-fi' => 'science-fiction',
        'scifi' => 'science-fiction',
        'science-fiction' => 'science-fiction',
        'female-mc' => 'female-lead',
        'male-mc' => 'male-lead',
        'op-mc' => 'overpowered-protagonist',
        'villain-mc' => 'villain-protagonist',
        'lit-rpg' => 'litrpg',
        'litrpg' => 'litrpg',
    ];
}

function hw_story_tag_explicit_override_map() {
    return [
        'anti-hero' => 'protagonist',
        'antihero' => 'protagonist',
        'female-lead' => 'protagonist',
        'male-lead' => 'protagonist',
        'female-protagonist' => 'protagonist',
        'male-protagonist' => 'protagonist',
        'villain-protagonist' => 'protagonist',
        'villain-mc' => 'protagonist',
        'overpowered-protagonist' => 'protagonist',
        'overpowered-mc' => 'protagonist',
        'morally-gray-protagonist' => 'protagonist',
        'genius-protagonist' => 'protagonist',
        'weak-to-strong' => 'protagonist',
        'multiple-protagonists' => 'protagonist',
        'nonhuman-protagonist' => 'protagonist',
        'lgbt' => 'trope',
        'lgbtq' => 'trope',
        'lgbtq+' => 'trope',
        'yaoi' => 'trope',
        'yuri' => 'trope',
        'reverse-harem' => 'trope',
        'harem' => 'trope',
        'polyamory' => 'trope',
        'high-fantasy' => 'setting',
        'low-fantasy' => 'setting',
        'world-type' => 'setting',
        'science-fiction' => 'trope',
    ];
}

/**
 * Canonical story_tag slug => category map for deterministic categorization.
 *
 * @return array<string,string>
 */
function hw_story_tag_canonical_slug_category_map() {
    static $map = null;
    if (is_array($map)) return $map;
    $map = [];
    foreach (hw_story_tag_starter_seed_map() as $cat_slug => $labels) {
        $cat_slug = sanitize_key((string) $cat_slug);
        foreach ((array) $labels as $label) {
            $slug = hw_story_tag_normalize_slug($label);
            if ($slug === '') continue;
            $map[$slug] = $cat_slug;
        }
    }
    $explicit = hw_story_tag_explicit_override_map();
    foreach ($explicit as $slug => $cat_slug) {
        $map[hw_story_tag_normalize_slug($slug)] = sanitize_key((string) $cat_slug);
    }
    return $map;
}

function hw_story_tag_fallback_keyword_category($slug_norm) {
    $keywords = [
        'protagonist' => ['protagonist', 'lead', 'mc', 'antihero', 'villain'],
        'mechanic' => ['system', 'litrpg', 'cultivation', 'class', 'skill', 'deck', 'regression', 'reincarnation'],
        'content_flag' => ['gore', 'abuse', 'suicide', 'drug', 'violence', 'mature'],
        'narrative_style' => ['pov', 'person', 'narrative', 'timeline', 'episodic'],
        'tone' => ['dark', 'gritty', 'wholesome', 'hopeful', 'melancholic', 'cozy', 'tense', 'heartwarming'],
        'setting' => ['academy', 'urban', 'kingdom', 'modern', 'futuristic', 'medieval', 'world'],
        'trope' => ['lovers', 'triangle', 'dating', 'harem', 'mystery', 'horror', 'fantasy', 'sci', 'romance'],
    ];
    foreach ($keywords as $cat => $parts) {
        foreach ($parts as $p) {
            if ($p !== '' && strpos($slug_norm, $p) !== false) {
                return (string) $cat;
            }
        }
    }
    return '';
}

/**
 * @return array{slug:string,canonical_slug:string,category:string,assignment_method:string,ambiguous:bool,candidate_categories:array<int,string>,alias_resolved:bool,needs_review:bool}
 */
function hw_story_tag_resolve_canonical_category($name, $slug = '') {
    $cats = hw_story_tag_category_defs();
    $canonical = hw_story_tag_canonical_slug_category_map();
    $aliases = hw_story_tag_alias_map();
    $slug_norm = hw_story_tag_normalize_slug($slug);
    $name_norm = hw_story_tag_normalize_slug($name);
    $raw = $slug_norm !== '' ? $slug_norm : $name_norm;
    $canonical_slug = $raw;
    $assignment_method = 'fallback_default';
    $alias_resolved = false;
    $explicit = [];
    foreach (hw_story_tag_explicit_override_map() as $xslug => $xcat) {
        $explicit[hw_story_tag_normalize_slug($xslug)] = sanitize_key((string) $xcat);
    }
    if ($canonical_slug !== '' && isset($aliases[$canonical_slug])) {
        $canonical_slug = hw_story_tag_normalize_slug($aliases[$canonical_slug]);
        $assignment_method = 'alias_match';
        $alias_resolved = true;
    }
    $candidate_categories = [];
    if ($slug_norm !== '' && isset($canonical[$slug_norm])) {
        $candidate_categories[] = (string) $canonical[$slug_norm];
        $assignment_method = 'exact_slug_match';
    }
    if ($name_norm !== '' && isset($canonical[$name_norm])) {
        $candidate_categories[] = (string) $canonical[$name_norm];
        if ($assignment_method === 'fallback_default') $assignment_method = 'exact_name_match';
    }
    if ($canonical_slug !== '' && isset($canonical[$canonical_slug])) {
        $candidate_categories[] = (string) $canonical[$canonical_slug];
        if (isset($explicit[$canonical_slug])) {
            $assignment_method = 'explicit_override';
        } elseif ($assignment_method === 'fallback_default' || $assignment_method === 'alias_match') {
            $assignment_method = $alias_resolved ? 'alias_match' : 'normalized_match';
        }
    }
    $candidate_categories = array_values(array_unique(array_filter($candidate_categories)));
    $ambiguous = count($candidate_categories) > 1;
    $category = count($candidate_categories) ? (string) $candidate_categories[0] : '';
    if ($category === '') {
        $kw = hw_story_tag_fallback_keyword_category($canonical_slug !== '' ? $canonical_slug : $raw);
        if ($kw !== '' && isset($cats[$kw])) {
            $category = $kw;
            $assignment_method = 'fallback_keyword';
        }
    }
    if ($category === '' || !isset($cats[$category])) {
        $category = 'theme';
        if ($assignment_method === 'fallback_default') $assignment_method = 'fallback_default';
    }
    return [
        'slug' => $raw,
        'canonical_slug' => $canonical_slug,
        'category' => $category,
        'assignment_method' => $assignment_method,
        'ambiguous' => $ambiguous,
        'candidate_categories' => $candidate_categories,
        'alias_resolved' => $alias_resolved,
        'needs_review' => empty($candidate_categories) && $assignment_method === 'fallback_default',
    ];
}

function hw_story_tag_audit_and_seed_categories() {
    $taxonomy_version = 3;
    $report = [
        'checked_at' => current_time('mysql'),
        'added_tags' => [],
        'existing_tags' => [],
        'mapped_existing_tags' => [],
        'moved_tags' => [],
        'uncategorized_tags' => [],
        'ambiguous_tags' => [],
        'skipped_duplicates' => [],
        'alias_resolved_tags' => [],
        'needs_review_tags' => [],
        'locked_tags_skipped' => [],
        'assignment_methods_summary' => [],
        'assignment_methods' => [],
        'taxonomy_version' => $taxonomy_version,
        'taxonomy_missing' => false,
    ];
    if (!taxonomy_exists('story_tag')) {
        $report['taxonomy_missing'] = true;
        update_option('hw_story_tag_category_report', $report, false);
        return $report;
    }
    $cats = hw_story_tag_category_defs();
    $seed = hw_story_tag_starter_seed_map();
    $terms = get_terms([
        'taxonomy' => 'story_tag',
        'hide_empty' => false,
    ]);
    $by_slug = [];
    $by_name = [];
    if (!is_wp_error($terms)) {
        foreach ($terms as $term) {
            if (!$term instanceof WP_Term) continue;
            $by_slug[hw_story_tag_normalize_slug((string) $term->slug)] = (int) $term->term_id;
            $by_name[hw_story_tag_normalize_slug((string) $term->name)] = (int) $term->term_id;
        }
    }
    foreach ($seed as $cat_slug => $labels) {
        if (!isset($cats[$cat_slug])) {
            continue;
        }
        foreach ((array) $labels as $label) {
            $label = trim((string) $label);
            if ($label === '') continue;
            $slug = hw_story_tag_normalize_slug($label);
            $term_id = 0;
            if (isset($by_slug[$slug])) {
                $term_id = (int) $by_slug[$slug];
            } elseif (isset($by_name[hw_story_tag_normalize_slug($label)])) {
                $term_id = (int) $by_name[hw_story_tag_normalize_slug($label)];
            }
            if ($term_id <= 0) {
                $ins = wp_insert_term($label, 'story_tag', ['slug' => $slug]);
                if (is_wp_error($ins)) {
                    continue;
                }
                $term_id = (int) ($ins['term_id'] ?? 0);
                if ($term_id <= 0) continue;
                $report['added_tags'][] = $slug;
                $by_slug[$slug] = $term_id;
                $by_name[hw_story_tag_normalize_slug($label)] = $term_id;
            } else {
                $report['existing_tags'][] = $slug;
                $report['skipped_duplicates'][] = $slug;
            }
            $locked = (int) get_term_meta($term_id, 'hw_story_tag_category_locked', true) === 1;
            if ($locked) {
                $report['locked_tags_skipped'][] = (string) $slug;
                update_term_meta($term_id, 'hw_story_tag_assignment_method', 'admin_locked');
            } else {
                update_term_meta($term_id, 'hw_story_tag_category', $cat_slug);
                update_term_meta($term_id, 'hw_story_tag_assignment_method', 'explicit_override');
            }
            update_term_meta($term_id, 'hw_story_tag_processed_version', $taxonomy_version);
        }
    }
    $all_terms = get_terms(['taxonomy' => 'story_tag', 'hide_empty' => false]);
    if (!is_wp_error($all_terms)) {
        foreach ($all_terms as $term) {
            if (!$term instanceof WP_Term) continue;
            $term_id = (int) $term->term_id;
            $old = sanitize_key((string) get_term_meta($term_id, 'hw_story_tag_category', true));
            $resolved = hw_story_tag_resolve_canonical_category((string) $term->name, (string) $term->slug);
            $target = (string) ($resolved['category'] ?? 'theme');
            if (!isset($cats[$target]) && isset($cats[$old])) $target = $old;
            if (!isset($cats[$target])) $target = 'theme';
            $locked = (int) get_term_meta($term_id, 'hw_story_tag_category_locked', true) === 1;
            $method = $locked ? 'admin_locked' : (string) ($resolved['assignment_method'] ?? 'fallback_default');
            if (!isset($cats[$old]) && $old !== '') $report['mapped_existing_tags'][] = (string) $term->slug;
            if ((string) ($resolved['slug'] ?? '') === '') $report['uncategorized_tags'][] = (string) $term->slug;
            if (!empty($resolved['ambiguous'])) $report['ambiguous_tags'][] = (string) $term->slug;
            if (!empty($resolved['alias_resolved'])) $report['alias_resolved_tags'][] = (string) $term->slug;
            if (!empty($resolved['needs_review'])) $report['needs_review_tags'][] = (string) $term->slug;
            if ($locked) {
                $report['locked_tags_skipped'][] = (string) $term->slug;
            } elseif ($old !== $target) {
                update_term_meta($term_id, 'hw_story_tag_category', $target);
                $report['moved_tags'][] = (string) $term->slug . ':' . $old . '->' . $target;
            }
            update_term_meta($term_id, 'hw_story_tag_assignment_method', $method);
            update_term_meta($term_id, 'hw_story_tag_ambiguous', !empty($resolved['ambiguous']) ? 1 : 0);
            update_term_meta($term_id, 'hw_story_tag_candidate_categories', wp_json_encode(array_values((array) ($resolved['candidate_categories'] ?? []))));
            update_term_meta($term_id, 'hw_story_tag_needs_review', !empty($resolved['needs_review']) ? 1 : 0);
            update_term_meta($term_id, 'hw_story_tag_processed_version', $taxonomy_version);
            $report['assignment_methods'][] = $method;
        }
    }
    $report['added_tags'] = array_values(array_unique(array_map('strval', $report['added_tags'])));
    $report['existing_tags'] = array_values(array_unique(array_map('strval', $report['existing_tags'])));
    $report['mapped_existing_tags'] = array_values(array_unique(array_map('strval', $report['mapped_existing_tags'])));
    $report['moved_tags'] = array_values(array_unique(array_map('strval', $report['moved_tags'])));
    $report['uncategorized_tags'] = array_values(array_unique(array_map('strval', $report['uncategorized_tags'])));
    $report['ambiguous_tags'] = array_values(array_unique(array_map('strval', $report['ambiguous_tags'])));
    $report['skipped_duplicates'] = array_values(array_unique(array_map('strval', $report['skipped_duplicates'])));
    $report['alias_resolved_tags'] = array_values(array_unique(array_map('strval', $report['alias_resolved_tags'])));
    $report['needs_review_tags'] = array_values(array_unique(array_map('strval', $report['needs_review_tags'])));
    $report['locked_tags_skipped'] = array_values(array_unique(array_map('strval', $report['locked_tags_skipped'])));
    $summary = [];
    foreach ((array) $report['assignment_methods'] as $m) {
        $k = sanitize_key((string) $m);
        if ($k === '') $k = 'fallback_default';
        $summary[$k] = isset($summary[$k]) ? ((int) $summary[$k] + 1) : 1;
    }
    $report['assignment_methods_summary'] = $summary;
    unset($report['assignment_methods']);
    update_option('hw_story_tag_taxonomy_version', $taxonomy_version, false);
    update_option('hw_story_tag_category_report', $report, false);
    return $report;
}

/**
 * Deterministic category assignment for future user-created/imported story tags.
 */
function hw_story_tag_assign_category_on_term_change($term_id, $tt_id = 0) {
    $term_id = absint($term_id);
    if ($term_id <= 0 || !taxonomy_exists('story_tag')) return;
    $term = get_term($term_id, 'story_tag');
    if (!$term instanceof WP_Term || is_wp_error($term)) return;
    $taxonomy_version = (int) get_option('hw_story_tag_taxonomy_version', 3);
    if ($taxonomy_version <= 0) $taxonomy_version = 3;
    $locked = (int) get_term_meta($term_id, 'hw_story_tag_category_locked', true) === 1;
    $cats = hw_story_tag_category_defs();
    $resolved = hw_story_tag_resolve_canonical_category((string) $term->name, (string) $term->slug);
    $target = (string) ($resolved['category'] ?? 'theme');
    if (!isset($cats[$target])) $target = 'theme';
    if (!$locked) {
        update_term_meta($term_id, 'hw_story_tag_category', $target);
    }
    update_term_meta($term_id, 'hw_story_tag_assignment_method', $locked ? 'admin_locked' : (string) ($resolved['assignment_method'] ?? 'fallback_default'));
    update_term_meta($term_id, 'hw_story_tag_ambiguous', !empty($resolved['ambiguous']) ? 1 : 0);
    update_term_meta($term_id, 'hw_story_tag_candidate_categories', wp_json_encode(array_values((array) ($resolved['candidate_categories'] ?? []))));
    update_term_meta($term_id, 'hw_story_tag_needs_review', !empty($resolved['needs_review']) ? 1 : 0);
    update_term_meta($term_id, 'hw_story_tag_processed_version', $taxonomy_version);
}
add_action('created_story_tag', 'hw_story_tag_assign_category_on_term_change', 20, 2);
add_action('edited_story_tag', 'hw_story_tag_assign_category_on_term_change', 20, 2);

add_action('init', static function () {
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        return;
    }
    $target_version = 3;
    $v = (int) get_option('hw_story_tag_taxonomy_version', 0);
    if ($v >= $target_version) {
        return;
    }
    hw_story_tag_audit_and_seed_categories();
    update_option('hw_story_tag_category_seed_version', 3, false);
}, 26);

function hw_story_compute_updates_per_week($story_id, $window_days = 60) {
    $story_id = absint($story_id);
    $window_days = max(30, (int) $window_days);
    if ($story_id <= 0) {
        return 0.0;
    }
    $after = gmdate('Y-m-d H:i:s', time() - ($window_days * DAY_IN_SECONDS));
    $chapter_ids = get_posts([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'fields' => 'ids',
        'posts_per_page' => 250,
        'orderby' => 'date',
        'order' => 'DESC',
        'date_query' => [[
            'column' => 'post_date_gmt',
            'after' => $after,
            'inclusive' => true,
        ]],
        'meta_query' => [[
            'key' => 'story',
            'value' => $story_id,
            'compare' => '=',
        ]],
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    $count = count(array_filter(array_map('absint', (array) $chapter_ids)));
    $per_week = $count > 0 ? ((float) $count / max(1.0, ((float) $window_days / 7.0))) : 0.0;
    return round($per_week, 2);
}

function hw_story_sync_update_frequency_meta($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return;
    }
    $updates_per_week = hw_story_compute_updates_per_week($story_id, 60);
    update_post_meta($story_id, 'hw_updates_per_week', $updates_per_week);
    $last = hw_home_get_latest_published_chapter_row($story_id);
    $last_ts = $last ? (int) ($last['ts'] ?? 0) : 0;
    update_post_meta($story_id, 'hw_last_updated_ts', $last_ts > 0 ? $last_ts : (int) get_post_modified_time('U', true, $story_id));
}

function hw_story_sync_update_frequency_on_chapter_save($post_id, $post, $update) {
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    if (!$post instanceof WP_Post || $post->post_type !== 'chapter') {
        return;
    }
    $story_id = (int) get_post_meta($post_id, 'story', true);
    if ($story_id <= 0 && $post->post_parent > 0 && get_post_type($post->post_parent) === 'story') {
        $story_id = (int) $post->post_parent;
    }
    if ($story_id > 0) {
        hw_story_sync_update_frequency_meta($story_id);
    }
}
add_action('save_post_chapter', 'hw_story_sync_update_frequency_on_chapter_save', 40, 3);

function hw_story_sync_update_frequency_on_story_save($post_id, $post, $update) {
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    if (!$post instanceof WP_Post || $post->post_type !== 'story') {
        return;
    }
    hw_story_sync_update_frequency_meta((int) $post_id);
}
add_action('save_post_story', 'hw_story_sync_update_frequency_on_story_save', 40, 3);

function hw_explore_parse_csv_or_array($v) {
    if (is_array($v)) {
        $raw = $v;
    } else {
        $raw = explode(',', (string) $v);
    }
    $out = [];
    foreach ((array) $raw as $part) {
        $slug = sanitize_title((string) $part);
        if ($slug !== '') {
            $out[$slug] = $slug;
        }
    }
    return array_values($out);
}

function hw_explore_resolve_tag_term_ids($category_slug, $selected_slugs) {
    $category_slug = sanitize_key((string) $category_slug);
    $selected_slugs = hw_explore_parse_csv_or_array($selected_slugs);
    if (!taxonomy_exists('story_tag') || empty($selected_slugs)) {
        return [];
    }
    $terms = get_terms([
        'taxonomy' => 'story_tag',
        'hide_empty' => false,
        'slug' => $selected_slugs,
    ]);
    if (is_wp_error($terms) || empty($terms)) {
        return [];
    }
    $ids = [];
    foreach ($terms as $term) {
        if (!$term instanceof WP_Term) continue;
        $cat = sanitize_key((string) get_term_meta((int) $term->term_id, 'hw_story_tag_category', true));
        if ($cat === $category_slug) {
            $ids[] = (int) $term->term_id;
        }
    }
    return array_values(array_unique(array_map('absint', $ids)));
}

function hw_explore_sort_map() {
    // Public score family (Wave S / Wave 4) + legacy catalog sorts.
    return [
        'momentum' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_momentum_score', 'order' => 'DESC'],
        'consistency' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_consistency_score', 'order' => 'DESC'],
        'popularity' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_popularity_score', 'order' => 'DESC'],
        'hidden_gem' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_hidden_gem_score', 'order' => 'DESC'],
        'bingeability' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_bingeability_score', 'order' => 'DESC'],
        'critical' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_critical_score', 'order' => 'DESC'],
        'acclaim' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_critical_score', 'order' => 'DESC'],
        'most_readers' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_story_unique_reader_count', 'order' => 'DESC'],
        'most_views' => ['orderby' => 'meta_value_num', 'meta_key' => 'total_views', 'order' => 'DESC'],
        'highest_rated' => ['orderby' => 'meta_value_num', 'meta_key' => 'rating_weighted', 'order' => 'DESC'],
        'most_followed' => ['orderby' => 'meta_value_num', 'meta_key' => 'follow_count', 'order' => 'DESC'],
        'recently_updated' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_last_updated_ts', 'order' => 'DESC'],
        'new' => ['orderby' => 'date', 'order' => 'DESC'],
    ];
}

function hw_explore_apply_meta_sort(array &$args, $meta_key, $direction = 'DESC') {
    $meta_key = sanitize_key((string) $meta_key);
    $direction = strtoupper((string) $direction) === 'ASC' ? 'ASC' : 'DESC';
    if ($meta_key === '') {
        return;
    }
    $args['meta_query'] = [
        'relation' => 'OR',
        'explore_sort_metric' => [
            'key' => $meta_key,
            'compare' => 'EXISTS',
            'type' => 'NUMERIC',
        ],
        'explore_sort_metric_missing' => [
            'key' => $meta_key,
            'compare' => 'NOT EXISTS',
        ],
    ];
    $args['orderby'] = [
        'explore_sort_metric' => $direction,
        'date' => 'DESC',
    ];
}

function hw_explore_get_story_post_type() {
    static $resolved = null;
    if ($resolved !== null) return $resolved;
    global $wpdb;
    $candidates = ['story', 'hw_story', 'hearthwrite_story', 'fiction', 'work'];
    foreach ($candidates as $pt) {
        if (!post_type_exists($pt)) continue;
        $published = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish'",
            $pt
        ));
        if ($published > 0) {
            $resolved = $pt;
            return $resolved;
        }
    }
    foreach (get_post_types(['public' => true], 'names') as $pt) {
        if (in_array($pt, ['post', 'page', 'attachment', 'chapter', 'story_interaction', 'reader_list'], true)) continue;
        $published = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish'",
            $pt
        ));
        if ($published > 0) {
            $resolved = $pt;
            return $resolved;
        }
    }
    $resolved = post_type_exists('story') ? 'story' : 'post';
    return $resolved;
}

function hw_explore_detect_taxonomy_for_post_type($preferred, $post_type) {
    $post_type = sanitize_key((string) $post_type);
    foreach ((array) $preferred as $tax) {
        $tax = sanitize_key((string) $tax);
        if ($tax === '' || !taxonomy_exists($tax)) continue;
        $obj = get_taxonomy($tax);
        if (!$obj) continue;
        if (in_array($post_type, (array) ($obj->object_type ?? []), true)) {
            return $tax;
        }
    }
    return '';
}

function hw_explore_get_genre_source() {
    $post_type = hw_explore_get_story_post_type();
    $tax = hw_explore_detect_taxonomy_for_post_type(['genre', 'story_genre'], $post_type);
    if ($tax !== '') {
        return ['type' => 'taxonomy', 'taxonomy' => $tax, 'source_name' => 'taxonomy:' . $tax];
    }
    return ['type' => 'none', 'source_name' => 'none'];
}

function hw_explore_get_tag_source() {
    $post_type = hw_explore_get_story_post_type();
    $tax = hw_explore_detect_taxonomy_for_post_type(['story_tag', 'tag', 'tags', 'post_tag'], $post_type);
    if ($tax !== '') {
        return ['type' => 'taxonomy', 'taxonomy' => $tax, 'source_name' => 'taxonomy:' . $tax];
    }
    return ['type' => 'none', 'source_name' => 'none'];
}

function hw_explore_get_genres() {
    $source = hw_explore_get_genre_source();
    if (($source['type'] ?? '') !== 'taxonomy') return [];
    $terms = get_terms([
        'taxonomy' => (string) $source['taxonomy'],
        'hide_empty' => false,
    ]);
    $rows = [];
    if (!is_wp_error($terms)) {
        foreach ((array) $terms as $term) {
            if (!$term instanceof WP_Term) continue;
            $rows[] = [
                'slug' => (string) $term->slug,
                'name' => (string) $term->name,
                'count' => (int) $term->count,
            ];
        }
    }
    return $rows;
}

function hw_explore_get_tags() {
    $source = hw_explore_get_tag_source();
    if (($source['type'] ?? '') !== 'taxonomy') return [];
    $terms = get_terms([
        'taxonomy' => (string) $source['taxonomy'],
        'hide_empty' => false,
    ]);
    if (is_wp_error($terms) || empty($terms)) return [];
    $groups = [];
    foreach (array_keys(hw_story_tag_category_defs()) as $cat_slug) {
        $groups[$cat_slug] = [];
    }
    foreach ((array) $terms as $term) {
        if (!$term instanceof WP_Term) continue;
        $cat = sanitize_key((string) get_term_meta((int) $term->term_id, 'hw_story_tag_category', true));
        if ($cat === '' || !isset($groups[$cat])) {
            $resolved = hw_story_tag_resolve_canonical_category((string) $term->name, (string) $term->slug);
            $cat = sanitize_key((string) ($resolved['category'] ?? ''));
        }
        if ($cat === '' || !isset($groups[$cat])) {
            $cat = 'theme';
        }
        $groups[$cat][] = [
            'id' => (int) $term->term_id,
            'slug' => (string) $term->slug,
            'name' => (string) $term->name,
        ];
    }
    foreach ($groups as $cat => $rows) {
        usort($rows, static function ($a, $b) {
            return strnatcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });
        $groups[$cat] = $rows;
    }
    return $groups;
}

function hw_explore_query_stories($filters = []) {
    $filters = is_array($filters) ? $filters : [];
    $post_type = hw_explore_get_story_post_type();
    $sort_by = sanitize_key((string) ($filters['sort_by'] ?? 'recently_updated'));
    $sort_map = hw_explore_sort_map();
    if (!isset($sort_map[$sort_by])) {
        $sort_by = 'recently_updated';
    }
    $page = max(1, (int) ($filters['page'] ?? 1));
    $per_page = max(1, min(60, (int) ($filters['per_page'] ?? 24)));
    $args = [
        'post_type' => $post_type,
        'post_status' => 'publish',
        'paged' => $page,
        'posts_per_page' => $per_page,
        'ignore_sticky_posts' => true,
        'no_found_rows' => false,
        'orderby' => 'modified',
        'order' => 'DESC',
    ];
    if (!empty($filters['tax_query']) && is_array($filters['tax_query'])) {
        $args['tax_query'] = $filters['tax_query'];
    }
    if (!empty($filters['meta_query']) && is_array($filters['meta_query'])) {
        $args['meta_query'] = $filters['meta_query'];
    }
    if ($sort_by !== 'recently_updated') {
        $sort_config = (array) $sort_map[$sort_by];
        if (!empty($sort_config['meta_key']) && !empty($sort_config['orderby']) && $sort_config['orderby'] === 'meta_value_num') {
            // Keep stories with missing metric meta by preserving baseline query.
            $args['meta_key'] = sanitize_key((string) $sort_config['meta_key']);
            $args['orderby'] = ['meta_value_num' => (string) ($sort_config['order'] ?? 'DESC'), 'modified' => 'DESC'];
        } else {
            $args['orderby'] = (string) ($sort_config['orderby'] ?? 'modified');
            $args['order'] = (string) ($sort_config['order'] ?? 'DESC');
        }
    }
    return $args;
}

function hw_explore_run_diagnostics($emit_logs = true) {
    global $wpdb;
    $report = [
        'story_post_type' => hw_explore_get_story_post_type(),
        'genre_source' => hw_explore_get_genre_source(),
        'tag_source' => hw_explore_get_tag_source(),
        'post_types' => [],
        'taxonomies' => [],
        'story_pod_fields' => [],
        'story_samples' => [],
        'candidate_sources' => [],
    ];
    foreach (get_post_types(['public' => true], 'objects') as $pt) {
        $pub = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish'", $pt->name));
        $draft = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='draft'", $pt->name));
        $report['post_types'][] = [
            'slug' => (string) $pt->name,
            'label' => (string) ($pt->label ?? $pt->name),
            'publish' => $pub,
            'draft' => $draft,
        ];
    }
    foreach (get_taxonomies([], 'objects') as $tax) {
        $terms = get_terms(['taxonomy' => $tax->name, 'hide_empty' => false, 'number' => 20]);
        $samples = [];
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $t) {
                if ($t instanceof WP_Term) $samples[] = (string) $t->name;
            }
        }
        $report['taxonomies'][] = [
            'slug' => (string) $tax->name,
            'object_types' => array_values((array) ($tax->object_type ?? [])),
            'term_count' => (int) wp_count_terms(['taxonomy' => $tax->name, 'hide_empty' => false]),
            'public' => !empty($tax->public),
            'show_ui' => !empty($tax->show_ui),
            'show_in_rest' => !empty($tax->show_in_rest),
            'sample_terms' => $samples,
        ];
    }
    if (function_exists('pods')) {
        $story_pod = pods($report['story_post_type']);
        if ($story_pod && method_exists($story_pod, 'fields')) {
            foreach ((array) $story_pod->fields() as $name => $def) {
                $report['story_pod_fields'][] = [
                    'name' => (string) $name,
                    'type' => (string) ($def['type'] ?? ''),
                    'pick_object' => (string) ($def['pick_object'] ?? ''),
                    'pick_val' => (string) ($def['pick_val'] ?? ''),
                ];
            }
        }
    }
    $story_ids = get_posts([
        'post_type' => (string) $report['story_post_type'],
        'post_status' => ['publish', 'draft'],
        'numberposts' => 10,
        'orderby' => 'date',
        'order' => 'DESC',
        'fields' => 'ids',
    ]);
    $genre_tax = (string) (($report['genre_source']['taxonomy'] ?? ''));
    $tag_tax = (string) (($report['tag_source']['taxonomy'] ?? ''));
    foreach ((array) $story_ids as $sid_raw) {
        $sid = absint($sid_raw);
        $p = get_post($sid);
        if (!$p instanceof WP_Post) continue;
        $taxes = [];
        foreach (array_filter([$genre_tax, $tag_tax, 'story_status', 'story_category']) as $tax_slug) {
            $terms = wp_get_post_terms($sid, $tax_slug, ['fields' => 'names']);
            $taxes[$tax_slug] = is_wp_error($terms) ? [] : array_values((array) $terms);
        }
        $report['story_samples'][] = [
            'id' => $sid,
            'post_title' => (string) $p->post_title,
            'post_status' => (string) $p->post_status,
            'post_type' => (string) $p->post_type,
            'taxonomies' => $taxes,
        ];
    }
    $needles = ['Fantasy', 'Romance', 'Sci-Fi', 'Progression', 'LitRPG', 'Adventure', 'Mystery', 'Dark Fantasy'];
    foreach ($needles as $needle) {
        $like = '%' . $wpdb->esc_like($needle) . '%';
        $term_rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT t.name, t.slug, tt.taxonomy
             FROM {$wpdb->terms} t
             JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
             WHERE t.name LIKE %s
             ORDER BY tt.taxonomy, t.name
             LIMIT 20",
            $like
        ), ARRAY_A);
        $meta_rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT meta_key, COUNT(*) AS hits
             FROM {$wpdb->postmeta}
             WHERE meta_value LIKE %s
             GROUP BY meta_key
             ORDER BY hits DESC
             LIMIT 10",
            $like
        ), ARRAY_A);
        $report['candidate_sources'][] = [
            'needle' => $needle,
            'term_matches' => $term_rows,
            'postmeta_key_hits' => $meta_rows,
        ];
    }
    if ($emit_logs && defined('WP_DEBUG') && WP_DEBUG) {
        error_log('[HW Explore Diagnostic] post types: ' . wp_json_encode($report['post_types']));
        error_log('[HW Explore Diagnostic] taxonomies: ' . wp_json_encode($report['taxonomies']));
        error_log('[HW Explore Diagnostic] story pod fields: ' . wp_json_encode($report['story_pod_fields']));
        error_log('[HW Explore Diagnostic] story samples: ' . wp_json_encode($report['story_samples']));
        error_log('[HW Explore Diagnostic] genre/tag candidate sources: ' . wp_json_encode($report['candidate_sources']));
    }
    return $report;
}

function hw_explore_diag_enabled() {
    return current_user_can('manage_options')
        && defined('WP_DEBUG')
        && WP_DEBUG
        && !empty($_GET['hw_explore_diag'])
        && (string) $_GET['hw_explore_diag'] === '1';
}

add_action('admin_init', static function () {
    if (!is_admin() || !hw_explore_diag_enabled()) return;
    hw_explore_run_diagnostics(true);
});

function hw_explore_build_story_query_args(WP_REST_Request $request) {
    $sort_by = sanitize_key((string) $request->get_param('sort_by'));
    $sort_map = hw_explore_sort_map();
    if (!isset($sort_map[$sort_by])) {
        $sort_by = 'recently_updated';
    }
    $page = max(1, (int) $request->get_param('page'));
    $per_page = (int) $request->get_param('per_page');
    if ($per_page <= 0) {
        $per_page = 24;
    }
    $per_page = min(60, $per_page);
    $tax_query = [];
    $meta_query = [];
    $genre_match_mode = sanitize_key((string) $request->get_param('genre_match_mode'));
    if (!in_array($genre_match_mode, ['any', 'all'], true)) {
        $genre_match_mode = 'any';
    }
    $genre_source = hw_explore_get_genre_source();
    $genre_taxonomy = (string) (($genre_source['taxonomy'] ?? ''));
    $genre = hw_explore_parse_csv_or_array($request->get_param('genre'));
    if (!empty($genre) && $genre_taxonomy !== '') {
        $tax_query[] = [
            'taxonomy' => $genre_taxonomy,
            'field' => 'slug',
            'terms' => $genre,
            'operator' => $genre_match_mode === 'all' ? 'AND' : 'IN',
        ];
    }
    $exclude_genre = hw_explore_parse_csv_or_array($request->get_param('exclude_genre'));
    if (!empty($exclude_genre) && $genre_taxonomy !== '') {
        $tax_query[] = ['taxonomy' => $genre_taxonomy, 'field' => 'slug', 'terms' => $exclude_genre, 'operator' => 'NOT IN'];
    }
    $status = hw_explore_parse_csv_or_array($request->get_param('status'));
    if (!empty($status) && taxonomy_exists('story_status')) {
        $tax_query[] = ['taxonomy' => 'story_status', 'field' => 'slug', 'terms' => $status, 'operator' => 'IN'];
    }
    $story_category = hw_explore_parse_csv_or_array($request->get_param('story_category'));
    $primary_story_category = array_values(array_intersect($story_category, ['original', 'fanfiction']));
    $has_original = in_array('original', $primary_story_category, true);
    $has_fanfiction = in_array('fanfiction', $primary_story_category, true);
    if ($has_original && $has_fanfiction) {
        return new WP_Error('invalid_story_category_filter', __('Original and Fanfiction cannot both be selected.', 'default'), ['status' => 400]);
    }
    if (($has_original || $has_fanfiction) && taxonomy_exists('story_category')) {
        $tax_query[] = ['taxonomy' => 'story_category', 'field' => 'slug', 'terms' => $primary_story_category, 'operator' => 'IN'];
    }
    $short_story = $request->get_param('short_story');
    if ($short_story !== null && $short_story !== '') {
        $flag = filter_var($short_story, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($flag !== null) {
            $meta_query[] = ['key' => 'hw_story_is_short_story', 'value' => $flag ? '1' : '0', 'compare' => '='];
        }
    }
    $rating_min = $request->get_param('rating_min');
    if ($rating_min !== null && $rating_min !== '') {
        $meta_query[] = ['key' => 'rating_weighted', 'value' => (float) $rating_min, 'compare' => '>=', 'type' => 'NUMERIC'];
    }
    $length_min = $request->get_param('length_words_min');
    $length_max = $request->get_param('length_words_max');
    if ($length_min !== null && $length_min !== '') {
        $meta_query[] = ['key' => 'hw_story_word_count_cached', 'value' => (int) $length_min, 'compare' => '>=', 'type' => 'NUMERIC'];
    }
    if ($length_max !== null && $length_max !== '') {
        $meta_query[] = ['key' => 'hw_story_word_count_cached', 'value' => (int) $length_max, 'compare' => '<=', 'type' => 'NUMERIC'];
    }
    $upd_min = $request->get_param('updates_per_week_min');
    $upd_max = $request->get_param('updates_per_week_max');
    if ($upd_min !== null && $upd_min !== '') {
        $meta_query[] = ['key' => 'hw_updates_per_week', 'value' => (float) $upd_min, 'compare' => '>=', 'type' => 'NUMERIC'];
    }
    if ($upd_max !== null && $upd_max !== '') {
        $meta_query[] = ['key' => 'hw_updates_per_week', 'value' => (float) $upd_max, 'compare' => '<=', 'type' => 'NUMERIC'];
    }
    $tag_match_mode = sanitize_key((string) $request->get_param('tag_match_mode'));
    if (!in_array($tag_match_mode, ['any', 'all'], true)) {
        $tag_match_mode = 'any';
    }
    $tag_include_ids = [];
    $tag_exclude_ids = [];
    foreach (array_keys(hw_story_tag_category_defs()) as $cat_slug) {
        $term_ids = hw_explore_resolve_tag_term_ids($cat_slug, $request->get_param($cat_slug));
        if (!empty($term_ids)) {
            $tag_include_ids = array_merge($tag_include_ids, $term_ids);
        }
        $exclude_term_ids = hw_explore_resolve_tag_term_ids($cat_slug, $request->get_param('exclude_' . $cat_slug));
        if (!empty($exclude_term_ids)) {
            $tag_exclude_ids = array_merge($tag_exclude_ids, $exclude_term_ids);
        }
    }
    $tag_include_ids = array_values(array_unique(array_map('intval', $tag_include_ids)));
    $tag_exclude_ids = array_values(array_unique(array_map('intval', $tag_exclude_ids)));
    if (!empty($tag_include_ids)) {
        $tag_source = hw_explore_get_tag_source();
        $tag_tax = (string) (($tag_source['taxonomy'] ?? 'story_tag'));
        $tax_query[] = [
            'taxonomy' => $tag_tax,
            'field' => 'term_id',
            'terms' => $tag_include_ids,
            'operator' => $tag_match_mode === 'all' ? 'AND' : 'IN',
        ];
    }
    if (!empty($tag_exclude_ids)) {
        $tag_source = hw_explore_get_tag_source();
        $tag_tax = (string) (($tag_source['taxonomy'] ?? 'story_tag'));
        $tax_query[] = [
            'taxonomy' => $tag_tax,
            'field' => 'term_id',
            'terms' => $tag_exclude_ids,
            'operator' => 'NOT IN',
        ];
    }
    if (!empty($tax_query)) {
        if (count($tax_query) > 1) {
            $tax_query = array_merge(['relation' => 'AND'], $tax_query);
        }
        $args['tax_query'] = $tax_query;
    }
    if (!empty($meta_query)) {
        if (count($meta_query) > 1) {
            $meta_query = array_merge(['relation' => 'AND'], $meta_query);
        }
    }
    $search = sanitize_text_field((string) $request->get_param('search'));
    $args = hw_explore_query_stories([
        'sort_by' => $sort_by,
        'page' => $page,
        'per_page' => $per_page,
        'tax_query' => $tax_query,
        'meta_query' => $meta_query,
    ]);
    if (!empty($tax_query)) {
        $args['tax_query'] = $tax_query;
    }
    if (!empty($meta_query)) {
        $args['meta_query'] = $meta_query;
    }
    if ($search !== '') {
        $args['s'] = $search;
    }
    return $args;
}

/**
 * Published chapter count for Explore cards (uses found_posts, does not load all chapter rows).
 */
function hw_explore_count_published_chapters($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return 0;
    }
    $cached = metadata_exists('post', $story_id, 'hw_story_published_chapter_count')
        ? max(0, (int) get_post_meta($story_id, 'hw_story_published_chapter_count', true))
        : null;
    if ($cached !== null && $cached > 0) {
        return $cached;
    }
    if (function_exists('hw_story_refresh_chapter_catalog')) {
        $catalog = hw_story_refresh_chapter_catalog($story_id);
        return max(0, (int) ($catalog['count'] ?? 0));
    }
    $base = [
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => false,
        'ignore_sticky_posts' => true,
        'update_post_meta_cache' => false,
        'update_term_meta_cache' => false,
    ];
    $q = new WP_Query(array_merge($base, [
        'meta_query' => [[
            'key' => 'story',
            'value' => $story_id,
            'compare' => '=',
        ]],
    ]));
    $n = (int) $q->found_posts;
    if ($n > 0) {
        return $n;
    }
    $q2 = new WP_Query(array_merge($base, [
        'post_parent' => $story_id,
        'meta_query' => [],
    ]));
    return (int) $q2->found_posts;
}

function hw_explore_rest_get_stories(WP_REST_Request $request) {
    $args = hw_explore_build_story_query_args($request);
    if (is_wp_error($args)) {
        return $args;
    }
    $q = new WP_Query($args);
    $items = [];
    $sort_by = sanitize_key((string) $request->get_param('sort_by'));
    if ($sort_by === '') {
        $sort_by = 'recently_updated';
    }
    $reader_key = function_exists('hw_current_user_or_guest_key') ? sanitize_text_field((string) hw_current_user_or_guest_key()) : '';
    $rank = max(0, ((max(1, (int) $request->get_param('page')) - 1) * max(1, (int) ($args['posts_per_page'] ?? 24))));
    $story_ids = [];
    foreach ((array) $q->posts as $post_obj) {
        if ($post_obj instanceof WP_Post) {
            $story_ids[] = (int) $post_obj->ID;
        }
    }
    if (!empty($story_ids)) {
        update_postmeta_cache($story_ids);
        update_object_term_cache($story_ids, 'story');
    }
    $status_map = [];
    if ($reader_key !== '' && function_exists('hw_db_get_reader_statuses_for_stories')) {
        $status_map = hw_db_get_reader_statuses_for_stories($story_ids, $reader_key, 'reader_status');
    }
    foreach ((array) $q->posts as $post_obj) {
        if (!$post_obj instanceof WP_Post) continue;
        $sid = (int) $post_obj->ID;
        $rank++;
        $reader_status = sanitize_key((string) ($status_map[$sid] ?? 'none'));
        if ($reader_status === '') {
            $reader_status = 'none';
        }
        $card_data = hw_home_get_story_card_data($sid);
        $card_html = '';
        $chapter_count = hw_explore_count_published_chapters($sid);
        if (is_array($card_data) && !empty($card_data['id'])) {
            $card_data['views'] = max(0, (int) get_post_meta($sid, 'total_views', true));
            $card_data['chapter_count'] = $chapter_count;
            ob_start();
            hw_home_render_card($card_data, true, 'explore');
            $card_html = (string) ob_get_clean();
        }
        if ($card_html === '') {
            $title = get_the_title($sid);
            $url = get_permalink($sid);
            $author = get_the_author_meta('display_name', (int) get_post_field('post_author', $sid));
            $excerpt = wp_trim_words(wp_strip_all_tags((string) get_the_excerpt($sid)), 26, '…');
            $card_html = '<article class="hw-home-card hw-home-card--rail">'
                . '<div class="hw-home-card-body">'
                . '<h3><a href="' . esc_url($url) . '">' . esc_html((string) $title) . '</a></h3>'
                . '<div class="hw-home-card-meta"><span class="hw-home-card-author">' . esc_html((string) $author) . '</span></div>'
                . '<p class="hw-home-card-blurb">' . esc_html((string) $excerpt) . '</p>'
                . '</div>'
                . '</article>';
        }
        $items[] = [
            'id' => $sid,
            'title' => (string) get_the_title($sid),
            'url' => (string) get_permalink($sid),
            'rating_weighted' => (float) get_post_meta($sid, 'rating_weighted', true),
            'readers' => (int) get_post_meta($sid, 'hw_story_unique_reader_count', true),
            'views' => (int) get_post_meta($sid, 'total_views', true),
            'chapter_count' => $chapter_count,
            'follow_count' => (int) get_post_meta($sid, 'follow_count', true),
            'fandom_score' => (float) get_post_meta($sid, 'hw_fandom_score', true),
            'updates_per_week' => (float) get_post_meta($sid, 'hw_updates_per_week', true),
            'is_short_story' => (int) get_post_meta($sid, 'hw_story_is_short_story', true) ? 1 : 0,
            'reader_status' => $reader_status,
            'is_want_to_read' => $reader_status === 'want_to_read' ? 1 : 0,
            'sort_context' => $sort_by,
            'rank' => $rank,
            'card_html' => $card_html,
        ];
    }
    $story_post_type = hw_explore_get_story_post_type();
    $response = [
        'items' => $items,
        'pagination' => [
            'page' => max(1, (int) $request->get_param('page')),
            'per_page' => max(1, (int) ($args['posts_per_page'] ?? 18)),
            'total' => (int) $q->found_posts,
            'total_pages' => (int) $q->max_num_pages,
        ],
        'sort_options' => array_keys(hw_explore_sort_map()),
        'tag_category_report' => get_option('hw_story_tag_category_report', []),
    ];
    if (hw_explore_diag_enabled()) {
        $response['diagnostics'] = [
            'story_post_type' => $story_post_type,
            'genre_source' => hw_explore_get_genre_source(),
            'tag_source' => hw_explore_get_tag_source(),
        ];
    }
    if ((int) $q->found_posts <= 0) {
        $search_q = sanitize_text_field((string) $request->get_param('search'));
        if ($search_q !== '') {
            $response['empty_message'] = sprintf(
                /* translators: %s: search query */
                __('No stories match “%s”. Try fewer filters or a shorter search.', 'default'),
                $search_q
            );
        } else {
            $response['empty_message'] = __('No stories match your filters. Try removing a tag or widening length.', 'default');
        }
        if (hw_explore_diag_enabled()) {
            $response['empty_message'] = sprintf(__('No published stories found for post type: %s', 'default'), $story_post_type);
        }
    }
    return rest_ensure_response($response);
}

function hw_explore_rest_get_filter_schema(WP_REST_Request $request) {
    $tags = hw_explore_get_tags();
    $genres = hw_explore_get_genres();
    $statuses = [];
    if (taxonomy_exists('story_status')) {
        $terms = get_terms(['taxonomy' => 'story_status', 'hide_empty' => false]);
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                if (!$term instanceof WP_Term) continue;
                $statuses[] = ['slug' => (string) $term->slug, 'name' => (string) $term->name];
            }
        }
    }
    $story_categories = [];
    if (taxonomy_exists('story_category')) {
        $terms = get_terms(['taxonomy' => 'story_category', 'hide_empty' => false]);
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                if (!$term instanceof WP_Term) continue;
                $story_categories[] = ['slug' => (string) $term->slug, 'name' => (string) $term->name];
            }
        }
    }
    return rest_ensure_response([
        'core_filters' => ['genre', 'story_category', 'short_story', 'status', 'length_words_min', 'length_words_max', 'rating_min', 'sort_by'],
        'discovery_filters' => ['tone', 'updates_per_week_min', 'updates_per_week_max'],
        'advanced_filters' => ['trope', 'setting', 'protagonist', 'theme', 'tone', 'narrative_style', 'content_flag', 'mechanic'],
        'excluded_filters' => [],
        'sort_options' => array_keys(hw_explore_sort_map()),
        'sort_labels' => hw_explore_sort_labels(),
        'genre_terms' => $genres,
        'status_terms' => $statuses,
        'story_category_terms' => $story_categories,
        'tag_categories' => $tags,
        'diagnostics' => hw_explore_diag_enabled() ? [
            'story_post_type' => hw_explore_get_story_post_type(),
            'genre_source' => hw_explore_get_genre_source(),
            'tag_source' => hw_explore_get_tag_source(),
        ] : null,
    ]);
}

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/explore/stories', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'hw_explore_rest_get_stories',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('hw/v1', '/explore/filters', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'hw_explore_rest_get_filter_schema',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('hw/v1', '/explore/diagnostic', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function () {
            if (!hw_explore_diag_enabled()) {
                return new WP_Error('forbidden', __('Forbidden', 'default'), ['status' => 403]);
            }
            return rest_ensure_response(hw_explore_run_diagnostics(true));
        },
        'permission_callback' => static function () {
            return is_user_logged_in();
        },
    ]);
});

function hw_explore_backfill_story_metrics_and_flags() {
    $ids = get_posts([
        'post_type' => 'story',
        'post_status' => 'publish',
        'fields' => 'ids',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    $report = [
        'processed' => 0,
        'updated' => 0,
        'missing_chapter_timestamps' => [],
        'no_primary_category' => [],
        'invalid_original_fanfiction_conflict' => [],
        'total_views_tracking_meta_detected' => false,
        'total_views_nonzero_stories' => 0,
        'tag_category_seed_report' => get_option('hw_story_tag_category_report', []),
        'checked_at' => current_time('mysql'),
    ];
    foreach ((array) $ids as $sid_raw) {
        $sid = absint($sid_raw);
        if ($sid <= 0) continue;
        $report['processed']++;
        $before_updates = (float) get_post_meta($sid, 'hw_updates_per_week', true);
        $before_last_ts = (int) get_post_meta($sid, 'hw_last_updated_ts', true);
        $before_short = (int) get_post_meta($sid, 'hw_story_is_short_story', true);
        $terms = wp_get_post_terms($sid, 'story_category');
        $keep_primary = 0;
        $is_short = 0;
        $primary_slugs = [];
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                if (!$term instanceof WP_Term) continue;
                $slug = (string) $term->slug;
                if ($slug === 'short-story') {
                    $is_short = 1;
                    continue;
                }
                if (in_array($slug, ['original', 'fanfiction'], true)) {
                    $primary_slugs[] = $slug;
                    if ($keep_primary <= 0) {
                        $keep_primary = (int) $term->term_id;
                    }
                }
            }
        }
        $primary_slugs = array_values(array_unique($primary_slugs));
        if (count($primary_slugs) > 1) {
            $report['invalid_original_fanfiction_conflict'][] = $sid;
        }
        if ($keep_primary <= 0) {
            $report['no_primary_category'][] = $sid;
        }
        wp_set_post_terms($sid, $keep_primary > 0 ? [$keep_primary] : [], 'story_category', false);
        update_post_meta($sid, 'hw_story_is_short_story', $is_short ? 1 : 0);
        hw_story_sync_update_frequency_meta($sid);
        $after_updates = (float) get_post_meta($sid, 'hw_updates_per_week', true);
        $after_last_ts = (int) get_post_meta($sid, 'hw_last_updated_ts', true);
        $after_short = (int) get_post_meta($sid, 'hw_story_is_short_story', true);
        if ($after_last_ts <= 0) {
            $report['missing_chapter_timestamps'][] = $sid;
        }
        if (metadata_exists('post', $sid, 'total_views')) {
            $report['total_views_tracking_meta_detected'] = true;
        }
        if ((int) get_post_meta($sid, 'total_views', true) > 0) {
            $report['total_views_nonzero_stories']++;
        }
        if ($before_updates !== $after_updates || $before_last_ts !== $after_last_ts || $before_short !== $after_short) {
            $report['updated']++;
        }
    }
    $report['missing_chapter_timestamps'] = array_values(array_unique(array_map('absint', $report['missing_chapter_timestamps'])));
    $report['no_primary_category'] = array_values(array_unique(array_map('absint', $report['no_primary_category'])));
    $report['invalid_original_fanfiction_conflict'] = array_values(array_unique(array_map('absint', $report['invalid_original_fanfiction_conflict'])));
    return $report;
}

function hw_explore_run_rest_verification_checks() {
    $checks = [
        'filters_grouped' => false,
        'stories_returns_results' => false,
        'original_fanfiction_conflict_400' => false,
        'short_story_plus_original' => false,
        'short_story_plus_fanfiction' => false,
        'updates_per_week_range_filter' => false,
        'sorts_supported' => [],
    ];
    $req_filters = new WP_REST_Request('GET', '/hw/v1/explore/filters');
    $res_filters = rest_do_request($req_filters);
    if ($res_filters instanceof WP_REST_Response && $res_filters->get_status() === 200) {
        $d = $res_filters->get_data();
        $checks['filters_grouped'] = is_array($d)
            && !empty($d['core_filters'])
            && !empty($d['discovery_filters'])
            && !empty($d['advanced_filters']);
    }
    $req_stories = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_stories->set_param('per_page', 5);
    $res_stories = rest_do_request($req_stories);
    if ($res_stories instanceof WP_REST_Response && $res_stories->get_status() === 200) {
        $d = $res_stories->get_data();
        $checks['stories_returns_results'] = is_array($d) && isset($d['items']) && is_array($d['items']);
    }
    $req_conflict = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_conflict->set_param('story_category', 'original,fanfiction');
    $res_conflict = rest_do_request($req_conflict);
    $checks['original_fanfiction_conflict_400'] = ($res_conflict instanceof WP_REST_Response && $res_conflict->get_status() === 400);
    $req_so = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_so->set_param('story_category', 'original');
    $req_so->set_param('short_story', '1');
    $res_so = rest_do_request($req_so);
    $checks['short_story_plus_original'] = ($res_so instanceof WP_REST_Response) && ($res_so->get_status() === 200);
    $req_sf = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_sf->set_param('story_category', 'fanfiction');
    $req_sf->set_param('short_story', '1');
    $res_sf = rest_do_request($req_sf);
    $checks['short_story_plus_fanfiction'] = ($res_sf instanceof WP_REST_Response) && ($res_sf->get_status() === 200);
    $req_upd = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_upd->set_param('updates_per_week_min', '0.5');
    $req_upd->set_param('updates_per_week_max', '8');
    $res_upd = rest_do_request($req_upd);
    $checks['updates_per_week_range_filter'] = ($res_upd instanceof WP_REST_Response) && ($res_upd->get_status() === 200);
    $sorts = ['most_readers','most_views','highest_rated','most_followed','recently_updated','new','strongest_fandom'];
    foreach ($sorts as $sort_slug) {
        $rq = new WP_REST_Request('GET', '/hw/v1/explore/stories');
        $rq->set_param('sort_by', $sort_slug);
        $rq->set_param('per_page', 3);
        $rs = rest_do_request($rq);
        $checks['sorts_supported'][$sort_slug] = ($rs instanceof WP_REST_Response && $rs->get_status() === 200);
    }
    return $checks;
}

function hw_explore_admin_backfill_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_explore_backfill');
    $report = hw_explore_backfill_story_metrics_and_flags();
    $report['rest_checks'] = hw_explore_run_rest_verification_checks();
    set_transient('hw_explore_last_backfill_report', $report, 20 * MINUTE_IN_SECONDS);
    $redirect = add_query_arg('hw_explore_backfill', '1', admin_url('tools.php?page=hw-explore-tools'));
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_hw_explore_backfill', 'hw_explore_admin_backfill_action');

function hw_explore_assign_default_primary_category_to_missing($default_primary_slug = 'original') {
    $default_primary_slug = sanitize_key((string) $default_primary_slug);
    if (!in_array($default_primary_slug, ['original', 'fanfiction'], true)) {
        $default_primary_slug = 'original';
    }
    if (!taxonomy_exists('story_category')) {
        return [
            'default_primary' => $default_primary_slug,
            'eligible_missing' => 0,
            'assigned' => 0,
            'taxonomy_missing' => true,
            'assigned_story_ids' => [],
        ];
    }
    $default_term = get_term_by('slug', $default_primary_slug, 'story_category');
    if (!$default_term instanceof WP_Term) {
        return [
            'default_primary' => $default_primary_slug,
            'eligible_missing' => 0,
            'assigned' => 0,
            'taxonomy_missing' => false,
            'default_term_missing' => true,
            'assigned_story_ids' => [],
        ];
    }
    $ids = get_posts([
        'post_type' => 'story',
        'post_status' => 'publish',
        'fields' => 'ids',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    $report = [
        'default_primary' => $default_primary_slug,
        'eligible_missing' => 0,
        'assigned' => 0,
        'taxonomy_missing' => false,
        'default_term_missing' => false,
        'assigned_story_ids' => [],
    ];
    foreach ((array) $ids as $sid_raw) {
        $sid = absint($sid_raw);
        if ($sid <= 0) {
            continue;
        }
        $terms = wp_get_post_terms($sid, 'story_category');
        if (is_wp_error($terms)) {
            continue;
        }
        $has_primary = false;
        foreach ((array) $terms as $term) {
            if (!$term instanceof WP_Term) {
                continue;
            }
            if (in_array((string) $term->slug, ['original', 'fanfiction'], true)) {
                $has_primary = true;
                break;
            }
        }
        if ($has_primary) {
            continue;
        }
        $report['eligible_missing']++;
        wp_set_post_terms($sid, [(int) $default_term->term_id], 'story_category', false);
        $report['assigned']++;
        $report['assigned_story_ids'][] = $sid;
    }
    return $report;
}

function hw_explore_admin_assign_missing_primary_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_explore_assign_missing_primary');
    $default_primary = isset($_POST['default_primary']) ? sanitize_key((string) wp_unslash($_POST['default_primary'])) : 'original';
    $assign_report = hw_explore_assign_default_primary_category_to_missing($default_primary);
    $report = hw_explore_backfill_story_metrics_and_flags();
    $report['assignment'] = $assign_report;
    $report['rest_checks'] = hw_explore_run_rest_verification_checks();
    set_transient('hw_explore_last_backfill_report', $report, 20 * MINUTE_IN_SECONDS);
    $redirect = add_query_arg(
        [
            'page' => 'hw-explore-tools',
            'hw_explore_assigned' => '1',
            'default_primary' => $assign_report['default_primary'] ?? 'original',
            'assigned' => (int) ($assign_report['assigned'] ?? 0),
        ],
        admin_url('tools.php')
    );
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_hw_explore_assign_missing_primary', 'hw_explore_admin_assign_missing_primary_action');

function hw_explore_admin_menu() {
    add_management_page(
        __('HearthWrite Explore tools', 'default'),
        __('HW Explore tools', 'default'),
        'manage_options',
        'hw-explore-tools',
        'hw_explore_admin_screen'
    );
}
add_action('admin_menu', 'hw_explore_admin_menu');

function hw_explore_admin_screen() {
    if (!current_user_can('manage_options')) {
        return;
    }
    if (isset($_GET['hw_explore_backfill'])) {
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Explore backfill completed.', 'default') . '</p></div>';
    }
    if (isset($_GET['hw_explore_assigned'])) {
        $assigned = isset($_GET['assigned']) ? max(0, (int) $_GET['assigned']) : 0;
        $default_primary = isset($_GET['default_primary']) ? sanitize_key((string) wp_unslash($_GET['default_primary'])) : 'original';
        $label = $default_primary === 'fanfiction' ? __('Fanfiction', 'default') : __('Original', 'default');
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(__('Assigned default %1$s to %2$d stories missing a primary category, then reran backfill.', 'default'), $label, $assigned)) . '</p></div>';
    }
    $run_url = wp_nonce_url(admin_url('admin-post.php?action=hw_explore_backfill'), 'hw_explore_backfill');
    $assign_url = admin_url('admin-post.php?action=hw_explore_assign_missing_primary');
    $report = get_transient('hw_explore_last_backfill_report');
    echo '<div class="wrap"><h1>' . esc_html__('HearthWrite Explore tools', 'default') . '</h1>';
    echo '<p>' . esc_html__('Backend-only maintenance for Explore metrics, story category consistency, and REST filter diagnostics. Ranking/snapshot systems are untouched.', 'default') . '</p>';
    echo '<p><a class="button button-primary" href="' . esc_url($run_url) . '">' . esc_html__('Run full backfill + REST checks', 'default') . '</a></p>';
    echo '<form method="post" action="' . esc_url($assign_url) . '" style="margin:14px 0 18px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">';
    wp_nonce_field('hw_explore_assign_missing_primary');
    echo '<label for="hw-default-primary"><strong>' . esc_html__('Assign missing primary category as:', 'default') . '</strong></label>';
    echo '<select id="hw-default-primary" name="default_primary">';
    echo '<option value="original">' . esc_html__('Original', 'default') . '</option>';
    echo '<option value="fanfiction">' . esc_html__('Fanfiction', 'default') . '</option>';
    echo '</select>';
    echo '<button type="submit" class="button">' . esc_html__('Assign to stories with no primary + rerun backfill', 'default') . '</button>';
    echo '</form>';
    if (!is_array($report) || empty($report)) {
        echo '<p>' . esc_html__('No report yet. Run the backfill action.', 'default') . '</p></div>';
        return;
    }
    echo '<h2>' . esc_html__('Backfill report', 'default') . '</h2>';
    echo '<table class="widefat striped"><tbody>';
    echo '<tr><th>' . esc_html__('checked_at', 'default') . '</th><td>' . esc_html((string) ($report['checked_at'] ?? '')) . '</td></tr>';
    echo '<tr><th>' . esc_html__('stories processed', 'default') . '</th><td>' . esc_html((string) ((int) ($report['processed'] ?? 0))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('stories updated', 'default') . '</th><td>' . esc_html((string) ((int) ($report['updated'] ?? 0))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('missing chapter timestamps', 'default') . '</th><td>' . esc_html((string) count((array) ($report['missing_chapter_timestamps'] ?? []))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('no primary category', 'default') . '</th><td>' . esc_html((string) count((array) ($report['no_primary_category'] ?? []))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('invalid Original/Fanfiction conflict', 'default') . '</th><td>' . esc_html((string) count((array) ($report['invalid_original_fanfiction_conflict'] ?? []))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('total_views meta detected', 'default') . '</th><td>' . esc_html(!empty($report['total_views_tracking_meta_detected']) ? 'yes' : 'no') . '</td></tr>';
    echo '<tr><th>' . esc_html__('stories with total_views > 0', 'default') . '</th><td>' . esc_html((string) ((int) ($report['total_views_nonzero_stories'] ?? 0))) . '</td></tr>';
    echo '</tbody></table>';
    echo '<h2>' . esc_html__('REST verification', 'default') . '</h2>';
    echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode((array) ($report['rest_checks'] ?? []), JSON_PRETTY_PRINT)) . '</pre>';
    if (!empty($report['assignment']) && is_array($report['assignment'])) {
        echo '<h2>' . esc_html__('Primary assignment run', 'default') . '</h2>';
        echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode((array) $report['assignment'], JSON_PRETTY_PRINT)) . '</pre>';
    }
    echo '<h2>' . esc_html__('Tag category seed report', 'default') . '</h2>';
    echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode((array) ($report['tag_category_seed_report'] ?? []), JSON_PRETTY_PRINT)) . '</pre>';
    echo '</div>';
}

/**
 * When true (e.g. via wp-config.php), collections snapshot uses relaxed list fallbacks if strict lists are empty.
 * Also active when environment is local/development and WP_DEBUG is on (see hw_collections_low_data_mode_active()).
 */
if (!defined('HW_COLLECTIONS_LOW_DATA_MODE')) {
    define('HW_COLLECTIONS_LOW_DATA_MODE', false);
}

function hw_home_debug_enabled() {
    $enabled = defined('HW_TRACKING_DEBUG_REQUEST_LOGS') && HW_TRACKING_DEBUG_REQUEST_LOGS;
    return (bool) apply_filters('hw_home_debug_logs', $enabled);
}

function hw_home_log($message, $data = []) {
    if (!hw_home_debug_enabled()) return;
    if (!empty($data)) {
        error_log('[HW home snapshot] ' . $message . ' ' . wp_json_encode($data));
        return;
    }
    error_log('[HW home snapshot] ' . $message);
}

function hw_home_get_snapshot() {
    $snapshot = get_option(HW_HOME_SNAPSHOT_OPTION, []);
    return is_array($snapshot) ? $snapshot : [];
}

function hw_home_get_snapshot_section_ids($section_key) {
    $snapshot = hw_home_get_snapshot();
    $ids = isset($snapshot[$section_key]) && is_array($snapshot[$section_key]) ? $snapshot[$section_key] : [];
    return array_values(array_filter(array_map('absint', $ids)));
}

function hw_home_get_featured_story_id() {
    $snapshot = hw_home_get_snapshot();
    return isset($snapshot['featured_id']) ? absint($snapshot['featured_id']) : 0;
}

function hw_home_get_featured_config() {
    $raw = get_option(HW_HOME_FEATURED_CONFIG_OPTION, []);
    $cfg = is_array($raw) ? $raw : [];
    $mode = sanitize_key((string) ($cfg['mode'] ?? 'manual_single'));
    if (!in_array($mode, ['manual_single', 'manual_rotation'], true)) $mode = 'manual_single';
    $story_ids = isset($cfg['story_ids']) && is_array($cfg['story_ids']) ? array_values(array_filter(array_map('absint', $cfg['story_ids']))) : [];
    $current_index = max(0, (int) ($cfg['current_index'] ?? 0));
    return [
        'mode' => $mode,
        'story_ids' => $story_ids,
        'current_index' => $current_index,
    ];
}

function hw_home_save_featured_config($config) {
    $cfg = [
        'mode' => sanitize_key((string) ($config['mode'] ?? 'manual_single')),
        'story_ids' => array_values(array_filter(array_map('absint', (array) ($config['story_ids'] ?? [])))),
        'current_index' => max(0, (int) ($config['current_index'] ?? 0)),
        'updated_at' => current_time('mysql'),
    ];
    update_option(HW_HOME_FEATURED_CONFIG_OPTION, $cfg, false);
}

function hw_home_compute_popularity_score($story_meta, $norm, $bench_pack = null) {
    if (function_exists('hw_ranking_popularity_from_benchmarks')
        && is_array($bench_pack)
        && !empty($bench_pack['sorted'])
        && !empty($bench_pack['profiles'])) {
        return hw_ranking_popularity_from_benchmarks($story_meta, $bench_pack);
    }
    if (function_exists('hw_ranking_popularity_fallback_norm')) {
        return hw_ranking_popularity_fallback_norm($story_meta, is_array($norm) ? $norm : []);
    }
    $u = max(0, (int) ($story_meta['hw_story_unique_reader_count'] ?? 0));
    $f = max(0, (int) ($story_meta['follow_count'] ?? 0));
    $rw = max(0, min(5, (float) ($story_meta['rating_weighted'] ?? 0)));
    $rc = max(0, (int) ($story_meta['rating_count'] ?? 0));
    $u_p90 = max(1.0, (float) ($norm['unique_p90'] ?? 1.0));
    $f_p90 = max(1.0, (float) ($norm['follow_p90'] ?? 1.0));
    $c_target = max(1.0, (float) ($norm['rating_conf_target'] ?? 20.0));
    $u_norm = min(1, log(1 + $u) / log(1 + $u_p90));
    $f_norm = min(1, log(1 + $f) / log(1 + $f_p90));
    $r_norm = $rw / 5.0;
    $c_conf = min(1, $rc / $c_target);
    $rating_component = $r_norm * $c_conf;
    return hw_score_to_stored(100 * ((0.45 * $u_norm) + (0.30 * $f_norm) + (0.25 * $rating_component)));
}

function hw_home_select_featured_id($eligible_story_ids) {
    $eligible = array_fill_keys(array_values(array_filter(array_map('absint', (array) $eligible_story_ids))), true);
    $cfg = hw_home_get_featured_config();
    $valid_ids = [];
    foreach ($cfg['story_ids'] as $sid) {
        if (!isset($eligible[$sid])) continue;
        if (get_post_status($sid) !== 'publish' || get_post_type($sid) !== 'story') continue;
        $valid_ids[] = (int) $sid;
    }
    if (empty($valid_ids)) return 0;

    if ($cfg['mode'] === 'manual_rotation') {
        $index = $cfg['current_index'] % count($valid_ids);
        $featured = (int) $valid_ids[$index];
        $cfg['current_index'] = ($index + 1) % count($valid_ids);
        $cfg['story_ids'] = $valid_ids;
        hw_home_save_featured_config($cfg);
        return $featured;
    }
    return (int) $valid_ids[0];
}

function hw_home_build_snapshot_v1($force = false) {
    $force = (bool) $force;
    if (!$force && get_transient(HW_HOME_SNAPSHOT_LOCK_KEY)) {
        hw_home_log('build skipped: lock exists');
        return ['status' => 'locked'];
    }
    set_transient(HW_HOME_SNAPSHOT_LOCK_KEY, 1, 5 * MINUTE_IN_SECONDS);

    try {
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);
        $story_ids = array_values(array_filter(array_map('absint', ($q->posts ?: []))));
        if (function_exists('hw_story_trust_filter_ids')) {
            $story_ids = hw_story_trust_filter_ids($story_ids);
        }
        $rows = [];
        $all_unique = [];
        $all_follow = [];
        foreach ($story_ids as $sid) {
            $unique = max(0, (int) get_post_meta($sid, 'hw_story_unique_reader_count', true));
            $follow = max(0, (int) get_post_meta($sid, 'follow_count', true));
            $rating_weighted = max(0, (float) get_post_meta($sid, 'rating_weighted', true));
            $rating_count = max(0, (int) get_post_meta($sid, 'rating_count', true));
            $momentum = max(0, (float) get_post_meta($sid, 'hw_momentum_score', true));
            $recent_unique = max(0, (int) get_post_meta($sid, 'hw_recent_unique_reader_count_7d', true));
            $recent_open = max(0, (int) get_post_meta($sid, 'hw_recent_open_count_7d', true));
            $last_updated = (string) get_post_meta($sid, 'last_updated', true);
            $last_updated_ts = $last_updated ? strtotime($last_updated) : 0;
            $modified_ts = (int) get_post_modified_time('U', true, $sid);
            $recent_ts = max($last_updated_ts ?: 0, $modified_ts);

            if ($unique > 0) $all_unique[] = $unique;
            if ($follow > 0) $all_follow[] = $follow;

            $rows[$sid] = [
                'story_id' => $sid,
                'hw_story_unique_reader_count' => $unique,
                'follow_count' => $follow,
                'rating_weighted' => $rating_weighted,
                'rating_count' => $rating_count,
                'hw_momentum_score' => $momentum,
                'hw_recent_unique_reader_count_7d' => $recent_unique,
                'hw_recent_open_count_7d' => $recent_open,
                'recent_ts' => $recent_ts,
            ];
        }

        $bench_pre = null;
        $bench_post = null;
        foreach ($story_ids as $sid) {
            if (!isset($rows[$sid])) {
                continue;
            }
            if (function_exists('hw_ranking_extend_story_row_benchmark_fields')) {
                $rows[$sid] = hw_ranking_extend_story_row_benchmark_fields($sid, $rows[$sid]);
            }
        }

        if (function_exists('hw_ranking_build_benchmark_pack')) {
            $bench_pre = hw_ranking_build_benchmark_pack($rows);
        }

        $unique_p90 = 1.0;
        $follow_p90 = 1.0;
        if (!empty($all_unique) && function_exists('hw_tracking_percentile')) {
            $unique_p90 = max(1.0, (float) hw_tracking_percentile($all_unique, 0.90));
        }
        if (!empty($all_follow) && function_exists('hw_tracking_percentile')) {
            $follow_p90 = max(1.0, (float) hw_tracking_percentile($all_follow, 0.90));
        }
        $norm = ['unique_p90' => $unique_p90, 'follow_p90' => $follow_p90, 'rating_conf_target' => 20.0];

        foreach ($rows as $sid => $meta) {
            $popularity = hw_home_compute_popularity_score($meta, $norm, $bench_pre);
            update_post_meta($sid, 'hw_popularity_score', hw_score_to_stored($popularity));
            $rows[$sid]['hw_popularity_score'] = $popularity;
        }

        $bench_post = function_exists('hw_ranking_build_benchmark_pack') ? hw_ranking_build_benchmark_pack($rows) : null;
        if (is_array($bench_post) && function_exists('hw_ranking_persist_site_benchmarks_option')) {
            hw_ranking_persist_site_benchmarks_option($bench_post['profiles'], 'home_snapshot');
        }
        if (is_array($bench_post) && function_exists('hw_ranking_sync_discovery_transient_from_profiles')) {
            hw_ranking_sync_discovery_transient_from_profiles($bench_post['profiles']);
        }
        if (is_array($bench_post) && function_exists('hw_ranking_persist_story_percentile_meta')) {
            hw_ranking_persist_story_percentile_meta($rows, $bench_post['sorted']);
        }

        $sorted_for_rank = (is_array($bench_post) && !empty($bench_post['sorted'])) ? $bench_post['sorted'] : [];

        $trending_candidates = [];
        $popular_candidates = [];
        $hidden_gem_candidates = [];
        $recent_candidates = [];
        $story_diagnostics = [];
        foreach ($rows as $sid => $meta) {
            $popularity = (float) ($rows[$sid]['hw_popularity_score'] ?? 0);
            $hidden_gem = max(0, (float) get_post_meta($sid, 'hw_hidden_gem_score', true));
            $rows[$sid]['hw_hidden_gem_score'] = $hidden_gem;

            $trending_ok = ((int) $meta['hw_recent_unique_reader_count_7d'] >= 5) || ((int) $meta['hw_recent_open_count_7d'] >= 10);
            $trending_reasons = [];
            if ((int) $meta['hw_recent_unique_reader_count_7d'] < 5 && (int) $meta['hw_recent_open_count_7d'] < 10) {
                $trending_reasons[] = 'recent activity gate not met (requires recent_unique>=5 or recent_open>=10)';
            }
            if ((float) $meta['hw_momentum_score'] <= 0) {
                $trending_reasons[] = 'momentum score <= 0';
            }
            if ($trending_ok && (float) $meta['hw_momentum_score'] > 0) {
                $trend_score = !empty($sorted_for_rank)
                    && function_exists('hw_ranking_composite_for_metric_slug')
                    ? hw_ranking_composite_for_metric_slug('momentum', $rows[$sid], $sorted_for_rank)
                    : (float) $meta['hw_momentum_score'];
                $trending_candidates[] = ['id' => $sid, 'score' => $trend_score];
            }

            $popular_ok = ((int) $meta['hw_story_unique_reader_count'] >= 25) && ((int) $meta['rating_count'] >= 5);
            $popular_reasons = [];
            if ((int) $meta['hw_story_unique_reader_count'] < 25) {
                $popular_reasons[] = 'unique readers gate not met (requires >=25)';
            }
            if ((int) $meta['rating_count'] < 5) {
                $popular_reasons[] = 'rating count gate not met (requires >=5)';
            }
            if ((float) $popularity <= 0) {
                $popular_reasons[] = 'popularity score <= 0';
            }
            if ($popular_ok && $popularity > 0) {
                $pop_sort = !empty($sorted_for_rank)
                    && function_exists('hw_ranking_composite_for_metric_slug')
                    ? hw_ranking_composite_for_metric_slug('popularity_stored', $rows[$sid], $sorted_for_rank)
                    : (float) $popularity;
                $popular_candidates[] = ['id' => $sid, 'score' => $pop_sort];
            }
            if ($hidden_gem > 0) {
                $hg_sort = !empty($sorted_for_rank)
                    && function_exists('hw_ranking_composite_for_metric_slug')
                    ? hw_ranking_composite_for_metric_slug('hidden_gem', $rows[$sid], $sorted_for_rank)
                    : $hidden_gem;
                $hidden_gem_candidates[] = ['id' => $sid, 'score' => $hg_sort];
            }

            $recent_candidates[] = ['id' => $sid, 'ts' => (int) $meta['recent_ts']];
            $pct_ranks = (!empty($sorted_for_rank) && function_exists('hw_ranking_row_percentile_ranks'))
                ? hw_ranking_row_percentile_ranks($rows[$sid], $sorted_for_rank)
                : [];
            $story_diagnostics[] = [
                'story_id' => (int) $sid,
                'title' => (string) get_the_title($sid),
                'hw_momentum_score' => (float) ($meta['hw_momentum_score'] ?? 0),
                'hw_popularity_score' => (float) $popularity,
                'hw_recent_unique_reader_count_7d' => (int) ($meta['hw_recent_unique_reader_count_7d'] ?? 0),
                'hw_recent_open_count_7d' => (int) ($meta['hw_recent_open_count_7d'] ?? 0),
                'hw_story_unique_reader_count' => (int) ($meta['hw_story_unique_reader_count'] ?? 0),
                'follow_count' => (int) ($meta['follow_count'] ?? 0),
                'rating_count' => (int) ($meta['rating_count'] ?? 0),
                'rating_weighted' => (float) ($meta['rating_weighted'] ?? 0),
                'trending_gate_pass' => (bool) ($trending_ok && (float) $meta['hw_momentum_score'] > 0),
                'popular_gate_pass' => (bool) ($popular_ok && (float) $popularity > 0),
                'trending_reject_reason' => $trending_reasons,
                'popular_reject_reason' => $popular_reasons,
                'recent_ts' => (int) ($meta['recent_ts'] ?? 0),
                'percentile_ranks' => $pct_ranks,
            ];
        }

        usort($trending_candidates, function($a, $b) { return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']); });
        usort($popular_candidates, function($a, $b) { return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']); });
        usort($hidden_gem_candidates, function($a, $b) { return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']); });
        usort($recent_candidates, function($a, $b) { return ($b['ts'] <=> $a['ts']) ?: ($b['id'] <=> $a['id']); });

        $trending_ids = array_values(array_map('absint', wp_list_pluck($trending_candidates, 'id')));
        $popular_ids = array_values(array_map('absint', wp_list_pluck($popular_candidates, 'id')));
        $hidden_gem_ids = array_values(array_map('absint', wp_list_pluck($hidden_gem_candidates, 'id')));
        $recent_ids = array_values(array_map('absint', wp_list_pluck($recent_candidates, 'id')));

        $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
        $sparse_catalog = hw_home_catalog_is_sparse(8);
        $low_data_mode = (defined('HW_HOME_LOW_DATA_MODE') && HW_HOME_LOW_DATA_MODE)
            || (defined('HW_HOME_SNAPSHOT_LOW_DATA_MODE') && HW_HOME_SNAPSHOT_LOW_DATA_MODE)
            || (defined('HW_HOME_POPULAR_LOW_DATA_MODE') && HW_HOME_POPULAR_LOW_DATA_MODE)
            || $sparse_catalog
            || (in_array($env, ['local', 'development'], true) && defined('WP_DEBUG') && WP_DEBUG);
        $trending_fallback_applied = false;
        $popular_fallback_applied = false;
        $trending_low_data = 0;
        if (empty($trending_ids) && $low_data_mode) {
            $tf = [];
            foreach ($rows as $sid => $meta) {
                $tf[] = [
                    'id' => (int) $sid,
                    'recent_unique' => (int) ($meta['hw_recent_unique_reader_count_7d'] ?? 0),
                    'recent_open' => (int) ($meta['hw_recent_open_count_7d'] ?? 0),
                    'momentum' => (float) ($meta['hw_momentum_score'] ?? 0),
                    'ts' => (int) ($meta['recent_ts'] ?? 0),
                ];
            }
            usort($tf, function ($a, $b) {
                return ($b['recent_unique'] <=> $a['recent_unique'])
                    ?: ($b['recent_open'] <=> $a['recent_open'])
                    ?: ($b['momentum'] <=> $a['momentum'])
                    ?: ($b['ts'] <=> $a['ts'])
                    ?: ($b['id'] <=> $a['id']);
            });
            $trending_ids = array_values(array_map('absint', wp_list_pluck(array_slice($tf, 0, 6), 'id')));
            if (!empty($trending_ids)) {
                $trending_low_data = 1;
                $trending_fallback_applied = true;
                hw_home_log('trending low-data fallback applied', ['count' => count($trending_ids)]);
            }
        }
        if (empty($trending_ids) && $low_data_mode && !empty($recent_ids)) {
            $trending_ids = array_values(array_slice(array_map('absint', $recent_ids), 0, 6));
            if (!empty($trending_ids)) {
                $trending_low_data = 1;
                hw_home_log('trending low-data recent_ts fallback applied', ['count' => count($trending_ids)]);
            }
        }
        if (empty($trending_ids) && $low_data_mode && !empty($story_ids)) {
            $trending_ids = array_values(array_slice(array_map('absint', $story_ids), 0, 6));
            if (!empty($trending_ids)) {
                $trending_low_data = 1;
                $trending_fallback_applied = true;
                hw_home_log('trending low-data final story fallback applied', ['count' => count($trending_ids)]);
            }
        }
        $popular_low_data = 0;
        if (empty($popular_ids) && $low_data_mode) {
            $fallback = [];
            foreach ($rows as $sid => $meta) {
                $fallback[] = [
                    'id' => (int) $sid,
                    'score' => (float) ($meta['hw_popularity_score'] ?? 0),
                    'u' => (int) ($meta['hw_story_unique_reader_count'] ?? 0),
                    'f' => (int) ($meta['follow_count'] ?? 0),
                    'rc' => (int) ($meta['rating_count'] ?? 0),
                ];
            }
            usort($fallback, function ($a, $b) {
                return ($b['score'] <=> $a['score'])
                    ?: ($b['u'] <=> $a['u'])
                    ?: ($b['f'] <=> $a['f'])
                    ?: ($b['rc'] <=> $a['rc'])
                    ?: ($b['id'] <=> $a['id']);
            });
            $popular_ids = array_values(array_map('absint', wp_list_pluck(array_slice($fallback, 0, 6), 'id')));
            if (!empty($popular_ids)) {
                $popular_low_data = 1;
                $popular_fallback_applied = true;
                hw_home_log('popular low-data fallback applied', ['count' => count($popular_ids)]);
            }
        }
        if (empty($popular_ids) && $low_data_mode) {
            $fallback2 = [];
            foreach ($rows as $sid => $meta) {
                $fallback2[] = [
                    'id' => (int) $sid,
                    'u' => (int) ($meta['hw_story_unique_reader_count'] ?? 0),
                    'f' => (int) ($meta['follow_count'] ?? 0),
                    'rc' => (int) ($meta['rating_count'] ?? 0),
                    'ts' => (int) ($meta['recent_ts'] ?? 0),
                ];
            }
            usort($fallback2, function ($a, $b) {
                return ($b['u'] <=> $a['u'])
                    ?: ($b['f'] <=> $a['f'])
                    ?: ($b['rc'] <=> $a['rc'])
                    ?: ($b['ts'] <=> $a['ts'])
                    ?: ($b['id'] <=> $a['id']);
            });
            $popular_ids = array_values(array_map('absint', wp_list_pluck(array_slice($fallback2, 0, 6), 'id')));
            if (!empty($popular_ids)) {
                $popular_low_data = 1;
                hw_home_log('popular low-data zero-score fallback applied', ['count' => count($popular_ids)]);
            }
        }
        if (empty($popular_ids) && $low_data_mode && !empty($story_ids)) {
            $popular_ids = array_values(array_slice(array_map('absint', $story_ids), 0, 6));
            if (!empty($popular_ids)) {
                $popular_low_data = 1;
                $popular_fallback_applied = true;
                hw_home_log('popular low-data final story fallback applied', ['count' => count($popular_ids)]);
            }
        }

        $hidden_gem_low_data = 0;
        if (empty($hidden_gem_ids) && $low_data_mode) {
            $hg = [];
            foreach ($rows as $sid => $meta) {
                $score = (float) ($meta['hw_hidden_gem_score'] ?? 0);
                if ($score <= 0) continue;
                $hg[] = ['id' => (int) $sid, 'score' => $score];
            }
            usort($hg, function ($a, $b) {
                return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']);
            });
            $hidden_gem_ids = array_values(array_map('absint', wp_list_pluck(array_slice($hg, 0, 8), 'id')));
            if (!empty($hidden_gem_ids)) $hidden_gem_low_data = 1;
        }
        if (empty($hidden_gem_ids) && $low_data_mode) {
            $hidden_gem_ids = array_values(array_slice(array_map('absint', $recent_ids), 0, 8));
            if (!empty($hidden_gem_ids)) $hidden_gem_low_data = 1;
        }

        $featured_id = hw_home_select_featured_id($story_ids);
        if ($featured_id <= 0 && !empty($trending_ids)) $featured_id = (int) $trending_ids[0];
        if ($featured_id <= 0 && !empty($popular_ids)) $featured_id = (int) $popular_ids[0];
        if ($featured_id <= 0 && !empty($recent_ids)) $featured_id = (int) $recent_ids[0];
        $random_pool = array_values(array_unique(array_filter(array_map('absint', array_merge(
            $hidden_gem_ids,
            $trending_ids,
            $popular_ids,
            $recent_ids,
            $story_ids
        )))));
        $random_story_id = !empty($random_pool) ? (int) $random_pool[wp_rand(0, count($random_pool) - 1)] : 0;

        $snapshot = [
            'version' => HW_HOME_SNAPSHOT_VERSION,
            'limits' => [
                'tier1' => 12,
                'tier2' => 6,
                'genre' => 10,
            ],
            'norms' => (is_array($bench_post) && !empty($bench_post['profiles'])) ? $bench_post['profiles'] : [],
            'featured_id' => (int) $featured_id,
            'random_story_id' => (int) $random_story_id,
            'trending_ids' => $trending_ids,
            'popular_ids' => $popular_ids,
            'hidden_gem_ids' => $hidden_gem_ids,
            'recent_ids' => $recent_ids,
            'trending_low_data' => (int) $trending_low_data,
            'popular_low_data' => (int) $popular_low_data,
            'hidden_gem_low_data' => (int) $hidden_gem_low_data,
            'generated_at' => current_time('mysql'),
        ];

        set_transient('hw_home_last_snapshot_diagnostics', [
            'generated_at' => current_time('mysql'),
            'environment' => $env,
            'wp_debug' => (defined('WP_DEBUG') && WP_DEBUG) ? 1 : 0,
            'low_data_mode' => $low_data_mode ? 1 : 0,
            'hw_home_low_data_mode' => (defined('HW_HOME_LOW_DATA_MODE') && HW_HOME_LOW_DATA_MODE) ? 1 : 0,
            'hw_home_snapshot_low_data_mode' => (defined('HW_HOME_SNAPSHOT_LOW_DATA_MODE') && HW_HOME_SNAPSHOT_LOW_DATA_MODE) ? 1 : 0,
            'hw_home_popular_low_data_mode' => (defined('HW_HOME_POPULAR_LOW_DATA_MODE') && HW_HOME_POPULAR_LOW_DATA_MODE) ? 1 : 0,
            'trending_fallback_applied' => $trending_fallback_applied ? 1 : 0,
            'popular_fallback_applied' => $popular_fallback_applied ? 1 : 0,
            'trending_ids' => $trending_ids,
            'popular_ids' => $popular_ids,
            'hidden_gem_ids' => $hidden_gem_ids,
            'recent_ids' => $recent_ids,
            'norms' => (is_array($bench_post) && !empty($bench_post['profiles'])) ? $bench_post['profiles'] : [],
            'benchmark_story_count' => (is_array($bench_post) && isset($bench_post['story_count'])) ? (int) $bench_post['story_count'] : 0,
            'stories' => $story_diagnostics,
        ], 10 * MINUTE_IN_SECONDS);

        update_option(HW_HOME_SNAPSHOT_OPTION, $snapshot, false);
        hw_home_log('build complete', [
            'stories' => count($story_ids),
            'featured_id' => (int) $featured_id,
            'random_story_id' => (int) $random_story_id,
            'trending' => count($trending_ids),
            'popular' => count($popular_ids),
            'hidden_gems' => count($hidden_gem_ids),
            'recent' => count($recent_ids),
        ]);
        return $snapshot;
    } finally {
        delete_transient(HW_HOME_SNAPSHOT_LOCK_KEY);
    }
}

/**
 * Collections discovery snapshot (option HW_COLLECTIONS_SNAPSHOT_OPTION).
 * Rebuilt via dedicated cron / admin action; not coupled to homepage snapshot.
 */
function hw_collections_get_snapshot() {
    $snapshot = get_option(HW_COLLECTIONS_SNAPSHOT_OPTION, []);
    return is_array($snapshot) ? $snapshot : [];
}

function hw_collections_default_limits() {
    return [
        'tier1' => 12,
        'tier2' => 6,
        'genre' => 10,
    ];
}

function hw_collections_log($message, $data = []) {
    if (!hw_home_debug_enabled()) {
        return;
    }
    error_log('[HW collections snapshot] ' . $message . (empty($data) ? '' : ' ' . wp_json_encode($data)));
}

/**
 * Map a `genre` taxonomy slug to a collections genre_spotlight bucket key.
 */
function hw_collections_low_data_mode_active($env = null) {
    if ($env === null) {
        $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
    }
    if (defined('HW_COLLECTIONS_LOW_DATA_MODE') && HW_COLLECTIONS_LOW_DATA_MODE) {
        return true;
    }
    return in_array($env, ['local', 'development'], true) && defined('WP_DEBUG') && WP_DEBUG;
}

/**
 * Collections-only: full preview dummy story cards (render layer). WP_DEBUG or HW_COLLECTIONS_LOW_DATA_MODE only.
 */
function hw_collections_visual_dummy_cards_allowed() {
    if (defined('HW_COLLECTIONS_LOW_DATA_MODE') && HW_COLLECTIONS_LOW_DATA_MODE) {
        return true;
    }
    return defined('WP_DEBUG') && WP_DEBUG;
}

/**
 * @return array<string,mixed>
 */
function hw_collections_build_dummy_story_row($slot) {
    $slot = max(1, (int) $slot);
    $slugs = hw_collections_genre_slugs_ordered();
    $g = $slugs[($slot - 1) % max(1, count($slugs))];
    $readers = 820 + (($slot * 173) % 9200);
    $rating = round(3.5 + (($slot * 17) % 45) / 100, 1);
    return [
        '_hw_collections_dummy' => true,
        '_hw_card_class' => 'hw-collections-card--dummy-preview',
        'id' => 0,
        'title' => sprintf(/* translators: %d: preview slot number */ __('Preview Story %d', 'default'), $slot),
        'url' => '#',
        'cover' => 'https://via.placeholder.com/480x720/2a1810/fbbf24?text=' . rawurlencode('Preview ' . $slot),
        'excerpt' => __('Visual layout preview — not a live listing.', 'default'),
        'author' => __('Preview Author', 'default'),
        'genre' => hw_collections_genre_label($g),
        'readers' => $readers,
        'rating' => $rating,
    ];
}

/**
 * Append up to 7 dummy preview cards so rails approach snapshot limit (never writes DB or snapshot).
 *
 * @param array<int,array<string,mixed>> $rows
 * @return array<int,array<string,mixed>>
 */
function hw_collections_pad_rail_dummy_preview_cards(array $rows, $limit) {
    $limit = max(1, (int) $limit);
    if (!hw_collections_visual_dummy_cards_allowed()) {
        return array_values($rows);
    }
    $out = [];
    foreach ($rows as $row) {
        if (!empty($row['_hw_placeholder'])) {
            continue;
        }
        $out[] = $row;
    }
    $n = count($out);
    $need = min(7, max(0, $limit - $n));
    $slot = $n;
    for ($i = 0; $i < $need; $i++) {
        $slot++;
        $out[] = hw_collections_build_dummy_story_row($slot);
    }
    return $out;
}

/**
 * Tier 2 discover mini-covers: pad to $max with sentinel 0 for gradient placeholders.
 *
 * @param int[] $ids
 * @return int[]
 */
function hw_collections_pad_discover_cover_ids(array $ids, $max = 3) {
    $max = max(0, (int) $max);
    if (!hw_collections_visual_dummy_cards_allowed()) {
        return array_slice(array_values(array_filter(array_map('absint', $ids))), 0, $max);
    }
    $out = array_values(array_filter(array_map('absint', $ids)));
    while (count($out) < $max) {
        $out[] = 0;
    }
    return array_slice($out, 0, $max);
}

/**
 * Relaxed list fill for dev/low-data only. Production: only runs when HW_COLLECTIONS_LOW_DATA_MODE or dev+debug.
 *
 * @param array<string,int[]> $lists
 * @param array<string,int> $fallback_applied 1 when fallback filled that list
 */
function hw_collections_apply_low_data_list_fallbacks(array &$lists, array $rows, $tier1, $tier2, array &$fallback_applied) {
    $tier1 = max(1, (int) $tier1);
    $tier2 = max(1, (int) $tier2);
    $pickn = static function (array $cands, $n) {
        usort($cands, static function ($a, $b) {
            return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']);
        });
        return array_values(array_map('absint', array_slice(array_column($cands, 'id'), 0, max(0, (int) $n))));
    };

    if (empty($lists['critically_acclaimed_ids'])) {
        $c = [];
        foreach ($rows as $sid => $m) {
            $rc = (int) ($m['rating_count'] ?? 0);
            $rw = (float) ($m['rating_weighted'] ?? 0);
            if ($rc < 1 || $rw <= 0) {
                continue;
            }
            $c[] = ['id' => (int) $sid, 'score' => $rw * log(2.0 + $rc)];
        }
        $lists['critically_acclaimed_ids'] = $pickn($c, $tier1);
        if (!empty($lists['critically_acclaimed_ids'])) {
            $fallback_applied['critically_acclaimed_ids'] = 1;
        }
    }

    if (empty($lists['rising_ids'])) {
        $r = [];
        foreach ($rows as $sid => $m) {
            $rs = (float) ($m['hw_rising_score'] ?? 0);
            $mom = (float) ($m['hw_momentum_score'] ?? 0);
            $sc = $rs > 0 ? $rs : (0.65 * $mom);
            if ($sc <= 0) {
                continue;
            }
            $r[] = ['id' => (int) $sid, 'score' => $sc];
        }
        $lists['rising_ids'] = $pickn($r, $tier1);
        if (!empty($lists['rising_ids'])) {
            $fallback_applied['rising_ids'] = 1;
        }
    }

    if (empty($lists['hidden_gem_ids'])) {
        $h = [];
        foreach ($rows as $sid => $m) {
            $hg = (float) ($m['hw_hidden_gem_score'] ?? 0);
            $pv = (float) ($m['hw_popularity_score'] ?? 0);
            $h[] = ['id' => (int) $sid, 'score' => $hg > 0 ? $hg : (0.5 * $pv)];
        }
        $lists['hidden_gem_ids'] = $pickn($h, $tier1);
        if (!empty($lists['hidden_gem_ids'])) {
            $fallback_applied['hidden_gem_ids'] = 1;
        }
    }

    if (empty($lists['popular_ids'])) {
        $p = [];
        foreach ($rows as $sid => $m) {
            $u = (int) ($m['hw_story_unique_reader_count'] ?? 0);
            $pv = (float) ($m['hw_popularity_score'] ?? 0);
            $p[] = ['id' => (int) $sid, 'score' => $pv + 0.001 * $u];
        }
        $lists['popular_ids'] = $pickn($p, $tier1);
        if (!empty($lists['popular_ids'])) {
            $fallback_applied['popular_ids'] = 1;
        }
    }

    if (empty($lists['bingeable_ids'])) {
        $b = [];
        foreach ($rows as $sid => $m) {
            $bv = (float) ($m['hw_bingeability_score'] ?? 0);
            $bb = (float) get_post_meta((int) $sid, 'hw_bingeability_base_score', true);
            $b[] = ['id' => (int) $sid, 'score' => max($bv, 0.5 * $bb)];
        }
        $lists['bingeable_ids'] = $pickn($b, $tier1);
        if (!empty($lists['bingeable_ids'])) {
            $fallback_applied['bingeable_ids'] = 1;
        }
    }

    if (empty($lists['strongest_fandom_ids'])) {
        $f = [];
        foreach ($rows as $sid => $m) {
            $fv = (float) ($m['hw_fandom_score'] ?? 0);
            $fs = (float) ($m['hw_fan_strength_score'] ?? 0);
            $f[] = ['id' => (int) $sid, 'score' => max($fv, 0.4 * $fs)];
        }
        $lists['strongest_fandom_ids'] = $pickn($f, $tier1);
        if (!empty($lists['strongest_fandom_ids'])) {
            $fallback_applied['strongest_fandom_ids'] = 1;
        }
    }

    if (empty($lists['consistently_updated_ids'])) {
        $c = [];
        foreach ($rows as $sid => $m) {
            $cv = (float) ($m['hw_consistency_score'] ?? 0);
            $mom = (float) ($m['hw_momentum_score'] ?? 0);
            $c[] = ['id' => (int) $sid, 'score' => max($cv, 0.45 * $mom)];
        }
        $lists['consistently_updated_ids'] = $pickn($c, $tier1);
        if (!empty($lists['consistently_updated_ids'])) {
            $fallback_applied['consistently_updated_ids'] = 1;
        }
    }

    if (empty($lists['new_noteworthy_ids'])) {
        $n = [];
        foreach ($rows as $sid => $m) {
            $age = (float) ($m['_age_days'] ?? 9999);
            if ($age > 365) {
                continue;
            }
            $nw = (float) ($m['hw_new_noteworthy_score'] ?? 0);
            $mom = (float) ($m['hw_momentum_score'] ?? 0);
            $n[] = ['id' => (int) $sid, 'score' => max($nw, 0.5 * $mom) + max(0, (365 - $age) / 365) * 0.01];
        }
        $lists['new_noteworthy_ids'] = $pickn($n, $tier1);
        if (!empty($lists['new_noteworthy_ids'])) {
            $fallback_applied['new_noteworthy_ids'] = 1;
        }
    }

    if (empty($lists['trending_ids'])) {
        $t = [];
        foreach ($rows as $sid => $m) {
            $ru = (int) ($m['hw_recent_unique_reader_count_7d'] ?? 0);
            $ro = (int) ($m['hw_recent_open_count_7d'] ?? 0);
            $mom = (float) ($m['hw_momentum_score'] ?? 0);
            $t[] = ['id' => (int) $sid, 'score' => 0.35 * $ru + 0.30 * $ro + 0.35 * $mom];
        }
        $lists['trending_ids'] = $pickn($t, $tier2);
        if (!empty($lists['trending_ids'])) {
            $fallback_applied['trending_ids'] = 1;
        }
    }
}

/**
 * Build admin/diagnostic payload: counts, ids, fallback flags, score rows for stories in each list.
 *
 * @param array<string,int[]> $lists
 * @param array<string,int> $fallback_applied
 * @param array<int,array<string,mixed>> $rows
 * @return array<string,array<string,mixed>>
 */
function hw_collections_build_list_diagnostics(array $lists, array $fallback_applied, array $rows) {
    $keys = [
        'critically_acclaimed_ids',
        'rising_ids',
        'hidden_gem_ids',
        'popular_ids',
        'bingeable_ids',
        'strongest_fandom_ids',
        'consistently_updated_ids',
        'new_noteworthy_ids',
        'trending_ids',
    ];
    $out = [];
    foreach ($keys as $key) {
        $ids = isset($lists[$key]) && is_array($lists[$key]) ? array_values(array_map('absint', $lists[$key])) : [];
        $items = [];
        foreach ($ids as $story_id) {
            if ($story_id <= 0 || !isset($rows[$story_id])) {
                continue;
            }
            $r = $rows[$story_id];
            $items[] = [
                'story_id' => $story_id,
                'title' => (string) get_the_title($story_id),
                'hw_critical_score' => (float) ($r['hw_critical_score'] ?? 0),
                'hw_rising_score' => (float) ($r['hw_rising_score'] ?? 0),
                'hw_fandom_score' => (float) ($r['hw_fandom_score'] ?? 0),
                'hw_consistency_score' => (float) ($r['hw_consistency_score'] ?? 0),
                'hw_new_noteworthy_score' => (float) ($r['hw_new_noteworthy_score'] ?? 0),
                'hw_momentum_score' => (float) ($r['hw_momentum_score'] ?? 0),
                'hw_popularity_score' => (float) ($r['hw_popularity_score'] ?? 0),
                'hw_hidden_gem_score' => (float) ($r['hw_hidden_gem_score'] ?? 0),
                'hw_bingeability_score' => (float) ($r['hw_bingeability_score'] ?? 0),
                'hw_story_unique_reader_count' => (int) ($r['hw_story_unique_reader_count'] ?? 0),
                'rating_count' => (int) ($r['rating_count'] ?? 0),
                'rating_weighted' => (float) ($r['rating_weighted'] ?? 0),
                'hw_recent_unique_reader_count_7d' => (int) ($r['hw_recent_unique_reader_count_7d'] ?? 0),
                'hw_recent_open_count_7d' => (int) ($r['hw_recent_open_count_7d'] ?? 0),
                '_age_days' => (float) ($r['_age_days'] ?? 0),
            ];
        }
        $out[$key] = [
            'count' => count($ids),
            'ids' => $ids,
            'fallback_applied' => !empty($fallback_applied[$key]) ? 1 : 0,
            'items' => $items,
        ];
    }
    return $out;
}

function hw_collections_genre_bucket_key($term_slug) {
    $s = sanitize_title((string) $term_slug);
    $aliases = [
        'sci-fi' => 'sci_fi',
        'science-fiction' => 'sci_fi',
        'science_fiction' => 'sci_fi',
        'scifi' => 'sci_fi',
        'sf' => 'sci_fi',
        'detective' => 'mystery',
        'crime-fiction' => 'thriller',
        'crime' => 'thriller',
    ];
    if (isset($aliases[$s])) {
        $s = $aliases[$s];
    }
    $allowed = ['fantasy', 'sci_fi', 'romance', 'mystery', 'thriller', 'horror', 'adventure', 'action', 'drama', 'comedy'];
    return in_array($s, $allowed, true) ? $s : '';
}

/**
 * @param bool $force Reserved (e.g. future heavier paths). Discovery recalc always runs for all stories when filter allows.
 * @return array|array{status:string}
 */
function hw_collections_build_snapshot_v1($force = false) {
    $force = (bool) $force;
    if (!$force && get_transient(HW_COLLECTIONS_SNAPSHOT_LOCK_KEY)) {
        hw_collections_log('build skipped: lock exists');
        return ['status' => 'locked'];
    }
    set_transient(HW_COLLECTIONS_SNAPSHOT_LOCK_KEY, 1, 5 * MINUTE_IN_SECONDS);
    $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
    $prev = hw_collections_get_snapshot();
    $limits = isset($prev['limits']) && is_array($prev['limits'])
        ? array_merge(hw_collections_default_limits(), array_intersect_key($prev['limits'], array_flip(['tier1', 'tier2', 'genre'])))
        : hw_collections_default_limits();
    $limits['tier1'] = max(1, (int) $limits['tier1']);
    $limits['tier2'] = max(1, (int) $limits['tier2']);
    $limits['genre'] = max(1, (int) $limits['genre']);

    try {
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);
        $story_ids = array_values(array_filter(array_map('absint', ($q->posts ?: []))));

        $recalc_ran = false;
        if (function_exists('hw_tracking_recalc_discovery') && apply_filters('hw_collections_recalc_discovery_on_build', false, $story_ids, $force)) {
            @set_time_limit((int) apply_filters('hw_collections_recalc_time_limit', 600));
            foreach ($story_ids as $sid) {
                hw_tracking_recalc_discovery((int) $sid);
            }
            $recalc_ran = true;
        }

        $all_unique = [];
        $all_follow = [];
        foreach ($story_ids as $sid) {
            $u = max(0, (int) get_post_meta($sid, 'hw_story_unique_reader_count', true));
            $f = max(0, (int) get_post_meta($sid, 'follow_count', true));
            if ($u > 0) {
                $all_unique[] = $u;
            }
            if ($f > 0) {
                $all_follow[] = $f;
            }
        }
        $unique_p90 = 1.0;
        $follow_p90 = 1.0;
        if (!empty($all_unique) && function_exists('hw_tracking_percentile')) {
            $unique_p90 = max(1.0, (float) hw_tracking_percentile($all_unique, 0.90));
        }
        if (!empty($all_follow) && function_exists('hw_tracking_percentile')) {
            $follow_p90 = max(1.0, (float) hw_tracking_percentile($all_follow, 0.90));
        }
        $norm = ['unique_p90' => $unique_p90, 'follow_p90' => $follow_p90, 'rating_conf_target' => 20.0];

        $rows = [];
        $now_ts = (int) current_time('timestamp');
        foreach ($story_ids as $sid) {
            $unique = max(0, (int) get_post_meta($sid, 'hw_story_unique_reader_count', true));
            $follow = max(0, (int) get_post_meta($sid, 'follow_count', true));
            $rating_weighted = max(0, (float) get_post_meta($sid, 'rating_weighted', true));
            $rating_count = max(0, (int) get_post_meta($sid, 'rating_count', true));
            $momentum = max(0, (float) get_post_meta($sid, 'hw_momentum_score', true));
            $recent_unique = max(0, (int) get_post_meta($sid, 'hw_recent_unique_reader_count_7d', true));
            $recent_open = max(0, (int) get_post_meta($sid, 'hw_recent_open_count_7d', true));
            $meta_row = [
                'story_id' => $sid,
                'hw_story_unique_reader_count' => $unique,
                'follow_count' => $follow,
                'rating_weighted' => $rating_weighted,
                'rating_count' => $rating_count,
                'hw_momentum_score' => $momentum,
                'hw_recent_unique_reader_count_7d' => $recent_unique,
                'hw_recent_open_count_7d' => $recent_open,
                'hw_hidden_gem_score' => (float) get_post_meta($sid, 'hw_hidden_gem_score', true),
                'hw_bingeability_score' => (float) get_post_meta($sid, 'hw_bingeability_score', true),
                'hw_popularity_score' => (float) get_post_meta($sid, 'hw_popularity_score', true),
                'hw_critical_score' => (float) get_post_meta($sid, 'hw_critical_score', true),
                'hw_rising_score' => (float) get_post_meta($sid, 'hw_rising_score', true),
                'hw_fandom_score' => (float) get_post_meta($sid, 'hw_fandom_score', true),
                'hw_consistency_score' => (float) get_post_meta($sid, 'hw_consistency_score', true),
                'hw_new_noteworthy_score' => (float) get_post_meta($sid, 'hw_new_noteworthy_score', true),
            ];
            if (function_exists('hw_ranking_extend_story_row_benchmark_fields')) {
                $meta_row = hw_ranking_extend_story_row_benchmark_fields($sid, $meta_row);
            }
            $pub = (int) get_post_time('U', true, $sid);
            $meta_row['_pub_ts'] = $pub;
            $meta_row['_age_days'] = $pub > 0 ? max(0, ($now_ts - $pub) / DAY_IN_SECONDS) : 9999;
            $rows[$sid] = $meta_row;
        }

        $bench_pre = function_exists('hw_ranking_build_benchmark_pack') ? hw_ranking_build_benchmark_pack($rows) : null;
        foreach ($rows as $sid => $mrow) {
            $pv = (float) hw_home_compute_popularity_score($mrow, $norm, $bench_pre);
            $rows[$sid]['hw_popularity_score'] = $pv;
            update_post_meta((int) $sid, 'hw_popularity_score', hw_score_to_stored($pv));
        }
        $bench_post = function_exists('hw_ranking_build_benchmark_pack') ? hw_ranking_build_benchmark_pack($rows) : null;
        if (is_array($bench_post) && function_exists('hw_ranking_persist_site_benchmarks_option')) {
            hw_ranking_persist_site_benchmarks_option($bench_post['profiles'], 'collections_snapshot');
        }
        if (is_array($bench_post) && function_exists('hw_ranking_sync_discovery_transient_from_profiles')) {
            hw_ranking_sync_discovery_transient_from_profiles($bench_post['profiles']);
        }
        if (is_array($bench_post) && function_exists('hw_ranking_persist_story_percentile_meta')) {
            hw_ranking_persist_story_percentile_meta($rows, $bench_post['sorted']);
        }
        $sorted_for_rank = (is_array($bench_post) && !empty($bench_post['sorted'])) ? $bench_post['sorted'] : [];

        $tier1 = (int) $limits['tier1'];
        $tier2 = (int) $limits['tier2'];
        $genre_lim = (int) $limits['genre'];

        $pick = static function (array $cands, $n) {
            usort($cands, static function ($a, $b) {
                return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']);
            });
            return array_values(array_map('absint', array_slice(array_column($cands, 'id'), 0, max(0, (int) $n))));
        };

        $sort_c = static function ($slug, array $m, array $sorted_for_rank) {
            $field_map = [
                'critical' => 'hw_critical_score',
                'rising' => 'hw_rising_score',
                'hidden_gem' => 'hw_hidden_gem_score',
                'popularity_stored' => 'hw_popularity_score',
                'bingeability' => 'hw_bingeability_score',
                'fandom' => 'hw_fandom_score',
                'consistency' => 'hw_consistency_score',
                'new_noteworthy' => 'hw_new_noteworthy_score',
                'momentum' => 'hw_momentum_score',
            ];
            $slug = sanitize_key((string) $slug);
            $field = isset($field_map[$slug]) ? $field_map[$slug] : 'hw_critical_score';
            if (empty($sorted_for_rank) || !function_exists('hw_ranking_composite_for_metric_slug')) {
                return (float) ($m[$field] ?? 0);
            }
            return hw_ranking_composite_for_metric_slug($slug, $m, $sorted_for_rank);
        };

        $crit = [];
        foreach ($rows as $sid => $m) {
            if ((int) $m['rating_count'] < 5 || (float) $m['rating_weighted'] < 3.2) {
                continue;
            }
            $sc = (float) ($m['hw_critical_score'] ?? 0);
            if ($sc <= 0) {
                continue;
            }
            $crit[] = ['id' => (int) $sid, 'score' => $sort_c('critical', $m, $sorted_for_rank)];
        }
        $critically_acclaimed_ids = $pick($crit, $tier1);

        $rising = [];
        foreach ($rows as $sid => $m) {
            if ((float) ($m['hw_rising_score'] ?? 0) <= 0 || (float) ($m['_age_days'] ?? 9999) > 730) {
                continue;
            }
            $rising[] = ['id' => (int) $sid, 'score' => $sort_c('rising', $m, $sorted_for_rank)];
        }
        $rising_ids = $pick($rising, $tier1);

        $gems = [];
        foreach ($rows as $sid => $m) {
            $hg = (float) ($m['hw_hidden_gem_score'] ?? 0);
            if ($hg <= 0) {
                continue;
            }
            $gems[] = ['id' => (int) $sid, 'score' => $sort_c('hidden_gem', $m, $sorted_for_rank)];
        }
        $hidden_gem_ids = $pick($gems, $tier1);

        $pop = [];
        foreach ($rows as $sid => $m) {
            $popular_ok = ((int) $m['hw_story_unique_reader_count'] >= 25) && ((int) $m['rating_count'] >= 5);
            $pv = (float) ($m['hw_popularity_score'] ?? 0);
            if (!$popular_ok || $pv <= 0) {
                continue;
            }
            $pop[] = ['id' => (int) $sid, 'score' => $sort_c('popularity_stored', $m, $sorted_for_rank)];
        }
        $popular_ids = $pick($pop, $tier1);

        $binge = [];
        foreach ($rows as $sid => $m) {
            $bv = (float) ($m['hw_bingeability_score'] ?? 0);
            if ($bv <= 0) {
                continue;
            }
            $binge[] = ['id' => (int) $sid, 'score' => $sort_c('bingeability', $m, $sorted_for_rank)];
        }
        $bingeable_ids = $pick($binge, $tier1);

        $fan = [];
        foreach ($rows as $sid => $m) {
            $fv = (float) ($m['hw_fandom_score'] ?? 0);
            if ($fv <= 0) {
                continue;
            }
            $fan[] = ['id' => (int) $sid, 'score' => $sort_c('fandom', $m, $sorted_for_rank)];
        }
        $strongest_fandom_ids = $pick($fan, $tier1);

        $cons = [];
        foreach ($rows as $sid => $m) {
            $cv = (float) ($m['hw_consistency_score'] ?? 0);
            if ($cv <= 0) {
                continue;
            }
            $cons[] = ['id' => (int) $sid, 'score' => $sort_c('consistency', $m, $sorted_for_rank)];
        }
        $consistently_updated_ids = $pick($cons, $tier1);

        $newnw = [];
        foreach ($rows as $sid => $m) {
            if ((float) ($m['_age_days'] ?? 9999) > 120 || (float) ($m['hw_new_noteworthy_score'] ?? 0) <= 0) {
                continue;
            }
            $newnw[] = ['id' => (int) $sid, 'score' => $sort_c('new_noteworthy', $m, $sorted_for_rank)];
        }
        $new_noteworthy_ids = $pick($newnw, $tier1);

        $trend = [];
        foreach ($rows as $sid => $m) {
            $trending_ok = ((int) $m['hw_recent_unique_reader_count_7d'] >= 5) || ((int) $m['hw_recent_open_count_7d'] >= 10);
            $mv = (float) ($m['hw_momentum_score'] ?? 0);
            if (!$trending_ok || $mv <= 0) {
                continue;
            }
            $trend[] = ['id' => (int) $sid, 'score' => $sort_c('momentum', $m, $sorted_for_rank)];
        }
        $trending_ids = $pick($trend, $tier2);

        $genre_slugs = ['fantasy', 'sci_fi', 'romance', 'mystery', 'thriller', 'horror', 'adventure', 'action', 'drama', 'comedy'];
        $genre_candidates = [];
        foreach ($genre_slugs as $g) {
            $genre_candidates[$g] = [];
        }
        foreach ($rows as $sid => $m) {
            $terms = get_the_terms($sid, 'genre');
            if (empty($terms) || is_wp_error($terms)) {
                continue;
            }
            $pv = (float) ($m['hw_popularity_score'] ?? 0);
            if ($pv <= 0) {
                continue;
            }
            $gscore = $sort_c('popularity_stored', $m, $sorted_for_rank);
            foreach ($terms as $term) {
                $key = hw_collections_genre_bucket_key($term->slug);
                if ($key === '') {
                    continue;
                }
                $genre_candidates[$key][] = ['id' => (int) $sid, 'score' => $gscore];
            }
        }
        $gp_prev = isset($prev['genre_spotlight']['active_genre']) ? sanitize_key((string) $prev['genre_spotlight']['active_genre']) : '';
        $active_genre = in_array($gp_prev, $genre_slugs, true) ? $gp_prev : $genre_slugs[(int) (gmdate('z') % count($genre_slugs))];
        $genres_out = [];
        foreach ($genre_slugs as $g) {
            $genres_out[$g] = $pick($genre_candidates[$g], $genre_lim);
        }

        $list_keys = [
            'critically_acclaimed_ids',
            'rising_ids',
            'hidden_gem_ids',
            'popular_ids',
            'bingeable_ids',
            'strongest_fandom_ids',
            'consistently_updated_ids',
            'new_noteworthy_ids',
            'trending_ids',
        ];
        $lists = [
            'critically_acclaimed_ids' => $critically_acclaimed_ids,
            'rising_ids' => $rising_ids,
            'hidden_gem_ids' => $hidden_gem_ids,
            'popular_ids' => $popular_ids,
            'bingeable_ids' => $bingeable_ids,
            'strongest_fandom_ids' => $strongest_fandom_ids,
            'consistently_updated_ids' => $consistently_updated_ids,
            'new_noteworthy_ids' => $new_noteworthy_ids,
            'trending_ids' => $trending_ids,
        ];
        $fallback_applied = array_fill_keys($list_keys, 0);
        $collections_low_data = hw_collections_low_data_mode_active($env);
        if ($collections_low_data) {
            hw_collections_apply_low_data_list_fallbacks($lists, $rows, $tier1, $tier2, $fallback_applied);
        }
        $critically_acclaimed_ids = $lists['critically_acclaimed_ids'];
        $rising_ids = $lists['rising_ids'];
        $hidden_gem_ids = $lists['hidden_gem_ids'];
        $popular_ids = $lists['popular_ids'];
        $bingeable_ids = $lists['bingeable_ids'];
        $strongest_fandom_ids = $lists['strongest_fandom_ids'];
        $consistently_updated_ids = $lists['consistently_updated_ids'];
        $new_noteworthy_ids = $lists['new_noteworthy_ids'];
        $trending_ids = $lists['trending_ids'];

        $list_diagnostics = hw_collections_build_list_diagnostics($lists, $fallback_applied, $rows);

        $snapshot = [
            'version' => HW_COLLECTIONS_SNAPSHOT_VERSION,
            'generated_at' => current_time('mysql'),
            'limits' => $limits,
            'norms' => (is_array($bench_post) && !empty($bench_post['profiles'])) ? $bench_post['profiles'] : [],
            'collections_low_data_mode' => $collections_low_data ? 1 : 0,
            'list_fallback_applied' => $fallback_applied,
            'critically_acclaimed_ids' => $critically_acclaimed_ids,
            'rising_ids' => $rising_ids,
            'hidden_gem_ids' => $hidden_gem_ids,
            'popular_ids' => $popular_ids,
            'bingeable_ids' => $bingeable_ids,
            'strongest_fandom_ids' => $strongest_fandom_ids,
            'consistently_updated_ids' => $consistently_updated_ids,
            'new_noteworthy_ids' => $new_noteworthy_ids,
            'trending_ids' => $trending_ids,
            'genre_spotlight' => [
                'active_genre' => $active_genre,
                'genres' => $genres_out,
            ],
        ];

        $diag_stories = [];
        $sorted_diag = (is_array($bench_post) && !empty($bench_post['sorted'])) ? $bench_post['sorted'] : [];
        foreach (array_slice($story_ids, 0, 80) as $sid) {
            if (!isset($rows[$sid])) {
                continue;
            }
            $r = $rows[$sid];
            $pct_ranks = (!empty($sorted_diag) && function_exists('hw_ranking_row_percentile_ranks'))
                ? hw_ranking_row_percentile_ranks($r, $sorted_diag)
                : [];
            $diag_stories[] = [
                'story_id' => (int) $sid,
                'title' => (string) get_the_title($sid),
                'hw_critical_score' => (float) ($r['hw_critical_score'] ?? 0),
                'hw_rising_score' => (float) ($r['hw_rising_score'] ?? 0),
                'hw_fandom_score' => (float) ($r['hw_fandom_score'] ?? 0),
                'hw_consistency_score' => (float) ($r['hw_consistency_score'] ?? 0),
                'hw_new_noteworthy_score' => (float) ($r['hw_new_noteworthy_score'] ?? 0),
                'hw_momentum_score' => (float) ($r['hw_momentum_score'] ?? 0),
                'hw_popularity_score' => (float) ($r['hw_popularity_score'] ?? 0),
                'hw_hidden_gem_score' => (float) ($r['hw_hidden_gem_score'] ?? 0),
                'hw_bingeability_score' => (float) ($r['hw_bingeability_score'] ?? 0),
                'percentile_ranks' => $pct_ranks,
            ];
        }

        set_transient(HW_COLLECTIONS_SNAPSHOT_DIAG_TRANSIENT, [
            'generated_at' => current_time('mysql'),
            'environment' => $env,
            'story_count' => count($story_ids),
            'recalc_ran' => $recalc_ran ? 1 : 0,
            'collections_low_data_mode' => $collections_low_data ? 1 : 0,
            'list_fallback_applied' => $fallback_applied,
            'list_diagnostics' => $list_diagnostics,
            'limits' => $limits,
            'norms' => (is_array($bench_post) && !empty($bench_post['profiles'])) ? $bench_post['profiles'] : [],
            'benchmark_story_count' => (is_array($bench_post) && isset($bench_post['story_count'])) ? (int) $bench_post['story_count'] : 0,
            'critically_acclaimed_ids' => $critically_acclaimed_ids,
            'rising_ids' => $rising_ids,
            'hidden_gem_ids' => $hidden_gem_ids,
            'popular_ids' => $popular_ids,
            'bingeable_ids' => $bingeable_ids,
            'strongest_fandom_ids' => $strongest_fandom_ids,
            'consistently_updated_ids' => $consistently_updated_ids,
            'new_noteworthy_ids' => $new_noteworthy_ids,
            'trending_ids' => $trending_ids,
            'genre_spotlight_active' => $active_genre,
            'stories' => $diag_stories,
        ], 10 * MINUTE_IN_SECONDS);

        update_option(HW_COLLECTIONS_SNAPSHOT_OPTION, $snapshot, false);
        hw_collections_log('build complete', [
            'stories' => count($story_ids),
            'recalc' => $recalc_ran ? 1 : 0,
        ]);
        return $snapshot;
    } finally {
        delete_transient(HW_COLLECTIONS_SNAPSHOT_LOCK_KEY);
    }
}

function hw_collections_cron_rebuild_snapshot() {
    hw_collections_build_snapshot_v1(false);
}
add_action(HW_COLLECTIONS_SNAPSHOT_CRON_HOOK, 'hw_collections_cron_rebuild_snapshot');

function hw_collections_admin_rebuild_snapshot() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_collections_rebuild_snapshot');
    $snapshot = hw_collections_build_snapshot_v1(true);
    set_transient('hw_collections_last_rebuild_result', $snapshot, 10 * MINUTE_IN_SECONDS);
    $redirect = add_query_arg(
        'hw_collections_rebuilt',
        isset($snapshot['status']) && $snapshot['status'] === 'locked' ? 'locked' : '1',
        admin_url('tools.php?page=hw-collections-snapshot')
    );
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_hw_collections_rebuild_snapshot', 'hw_collections_admin_rebuild_snapshot');

function hw_collections_admin_menu() {
    add_management_page(
        __('HearthWrite collections snapshot', 'default'),
        __('HW Collections snapshot', 'default'),
        'manage_options',
        'hw-collections-snapshot',
        'hw_collections_admin_screen'
    );
}
add_action('admin_menu', 'hw_collections_admin_menu');

function hw_collections_admin_screen() {
    if (!current_user_can('manage_options')) {
        return;
    }
    if (isset($_GET['hw_collections_rebuilt'])) {
        $st = sanitize_key((string) wp_unslash($_GET['hw_collections_rebuilt']));
        if ($st === '1') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Collections snapshot rebuilt.', 'default') . '</p></div>';
        } elseif ($st === 'locked') {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Rebuild skipped: another build was in progress (lock). Try again in a few minutes.', 'default') . '</p></div>';
        }
    }
    $rebuild_url = wp_nonce_url(admin_url('admin-post.php?action=hw_collections_rebuild_snapshot'), 'hw_collections_rebuild_snapshot');
    $diag = get_transient(HW_COLLECTIONS_SNAPSHOT_DIAG_TRANSIENT);
    $snap = hw_collections_get_snapshot();
    $next = wp_next_scheduled(HW_COLLECTIONS_SNAPSHOT_CRON_HOOK);
    echo '<div class="wrap"><h1>' . esc_html__('HearthWrite collections snapshot', 'default') . '</h1>';
    echo '<p>' . esc_html__('Rebuilds the hw_collections_snapshot_v1 option (separate from the homepage snapshot). Scheduled every fifteen minutes.', 'default') . '</p>';
    echo '<p><a class="button button-primary" href="' . esc_url($rebuild_url) . '">' . esc_html__('Rebuild now (all stories + discovery)', 'default') . '</a></p>';
    echo '<h2>' . esc_html__('Schedule', 'default') . '</h2>';
    echo '<p>' . ($next ? esc_html(sprintf(__('Next cron run: %s', 'default'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), $next))) : esc_html__('Cron event not scheduled yet.', 'default')) . '</p>';
    echo '<h2>' . esc_html__('Stored snapshot summary', 'default') . '</h2>';
    echo '<table class="widefat striped"><tbody>';
    echo '<tr><th>' . esc_html__('generated_at', 'default') . '</th><td>' . esc_html((string) ($snap['generated_at'] ?? '')) . '</td></tr>';
    echo '<tr><th>' . esc_html__('limits', 'default') . '</th><td><pre style="margin:0">' . esc_html(wp_json_encode($snap['limits'] ?? [], JSON_PRETTY_PRINT)) . '</pre></td></tr>';
    echo '<tr><th>' . esc_html__('critically_acclaimed_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['critically_acclaimed_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('rising_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['rising_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('hidden_gem_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['hidden_gem_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('popular_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['popular_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('bingeable_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['bingeable_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('strongest_fandom_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['strongest_fandom_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('consistently_updated_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['consistently_updated_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('new_noteworthy_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['new_noteworthy_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('trending_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['trending_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('genre_spotlight.active_genre', 'default') . '</th><td>' . esc_html((string) (($snap['genre_spotlight']['active_genre'] ?? ''))) . '</td></tr>';
    echo '</tbody></table>';
    echo '<h2>' . esc_html__('Last build diagnostics (transient)', 'default') . '</h2>';
    if (!is_array($diag) || empty($diag)) {
        echo '<p>' . esc_html__('No diagnostics yet. Run a rebuild or wait for cron.', 'default') . '</p>';
    } else {
        echo '<p><code>recalc_ran</code>: ' . esc_html((string) ($diag['recalc_ran'] ?? ''))
            . ' &mdash; <code>story_count</code>: ' . esc_html((string) ($diag['story_count'] ?? ''))
            . ' &mdash; <code>collections_low_data_mode</code>: ' . esc_html((string) ($diag['collections_low_data_mode'] ?? '0'))
            . '</p>';
        $ld = isset($diag['list_diagnostics']) && is_array($diag['list_diagnostics']) ? $diag['list_diagnostics'] : [];
        if (!empty($ld)) {
            echo '<h3>' . esc_html__('List diagnostics', 'default') . '</h3>';
            foreach ($ld as $list_key => $block) {
                if (!is_array($block)) {
                    continue;
                }
                $cnt = (int) ($block['count'] ?? 0);
                $fb = !empty($block['fallback_applied']) ? 'yes' : 'no';
                $ids = isset($block['ids']) && is_array($block['ids']) ? $block['ids'] : [];
                echo '<h4>' . esc_html($list_key) . '</h4>';
                echo '<p><strong>' . esc_html__('Count', 'default') . ':</strong> ' . esc_html((string) $cnt)
                    . ' &mdash; <strong>' . esc_html__('Fallback applied', 'default') . ':</strong> ' . esc_html($fb)
                    . ' &mdash; <strong>IDs:</strong> ' . esc_html(implode(', ', array_map('strval', $ids))) . '</p>';
                $items = isset($block['items']) && is_array($block['items']) ? $block['items'] : [];
                if (!empty($items)) {
                    echo '<table class="widefat striped" style="margin-bottom:24px"><thead><tr>';
                    echo '<th>' . esc_html__('ID', 'default') . '</th><th>' . esc_html__('Title', 'default') . '</th>';
                    echo '<th>critical</th><th>rising</th><th>fandom</th><th>consistency</th><th>new</th>';
                    echo '<th>momentum</th><th>popularity</th><th>hidden gem</th><th>binge</th><th>readers</th><th>ratings</th>';
                    echo '</tr></thead><tbody>';
                    foreach ($items as $it) {
                        if (!is_array($it)) {
                            continue;
                        }
                        echo '<tr>';
                        echo '<td>' . esc_html((string) ($it['story_id'] ?? '')) . '</td>';
                        echo '<td>' . esc_html(wp_trim_words((string) ($it['title'] ?? ''), 8, '…')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_critical_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_rising_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_fandom_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_consistency_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_new_noteworthy_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_momentum_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_popularity_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_hidden_gem_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_bingeability_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_story_unique_reader_count'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['rating_count'] ?? '')) . '</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table>';
                }
            }
        }
        echo '<h3>' . esc_html__('Raw diagnostic JSON', 'default') . '</h3>';
        echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode($diag, JSON_PRETTY_PRINT)) . '</pre>';
    }
    echo '</div>';
}

/* ============================================================
   COLLECTIONS PAGE (SHORTCODE) — snapshot-driven UI
============================================================ */

function hw_collections_is_bleed_page() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        $cached = false;
        return $cached;
    }
    if (!is_singular()) {
        $cached = false;
        return $cached;
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post) {
        $cached = false;
        return $cached;
    }
    $cached = has_shortcode((string) $post->post_content, 'hearthwrite_collections');
    return $cached;
}

function hw_collections_body_class_bleed($classes) {
    if (hw_collections_is_bleed_page() || hw_collection_archive_is_request()) {
        /* Collections uses hw-collections-page + fixed global nav — not hw-homepage-bleed (avoids absolute header + dual body gradients). */
        $classes[] = 'hw-collections-page';
    }
    return $classes;
}
add_filter('body_class', 'hw_collections_body_class_bleed');
add_action('wp', static function () {
    hw_collections_is_bleed_page();
}, 0);

function hw_collection_archive_register_routes() {
    add_rewrite_rule('^collections/([^/]+)/page/([0-9]+)/?$', 'index.php?hw_collection_slug=$matches[1]&hwca_page=$matches[2]', 'top');
    add_rewrite_rule('^collections/([^/]+)/?$', 'index.php?hw_collection_slug=$matches[1]', 'top');
}
add_action('init', 'hw_collection_archive_register_routes', 9);

function hw_collection_archive_query_vars($vars) {
    $vars[] = 'hw_collection_slug';
    $vars[] = 'hwca_page';
    return $vars;
}
add_filter('query_vars', 'hw_collection_archive_query_vars');

function hw_collection_archive_slug_from_request_path() {
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    if ($uri === '') {
        return '';
    }
    $path = (string) wp_parse_url($uri, PHP_URL_PATH);
    if ($path === '') {
        return '';
    }
    $home_path = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
    $home_path = trim($home_path, '/');
    if ($home_path !== '' && strpos(trim($path, '/'), $home_path . '/') === 0) {
        $path = substr(trim($path, '/'), strlen($home_path) + 1);
        $path = '/' . $path;
    }
    if (!preg_match('#^/collections/([^/]+)(?:/page/([0-9]+))?/?$#i', $path, $m)) {
        return '';
    }
    return sanitize_title((string) ($m[1] ?? ''));
}

function hw_collection_archive_parse_request($wp) {
    if (!($wp instanceof WP)) {
        return;
    }
    $slug = isset($wp->query_vars['hw_collection_slug']) ? sanitize_title((string) $wp->query_vars['hw_collection_slug']) : '';
    if ($slug === '') {
        $slug = hw_collection_archive_slug_from_request_path();
        if ($slug !== '') {
            $wp->query_vars['hw_collection_slug'] = $slug;
            $wp->query_vars['name'] = '';
            $wp->query_vars['pagename'] = '';
            if (isset($_GET['page']) && absint($_GET['page']) > 0) {
                $wp->query_vars['hwca_page'] = absint($_GET['page']);
            }
        }
    }
}
add_action('parse_request', 'hw_collection_archive_parse_request', 0);

function hw_collection_archive_disable_canonical($redirect_url, $requested_url) {
    if (get_query_var('hw_collection_slug') !== '' || hw_collection_archive_slug_from_request_path() !== '') {
        return false;
    }
    return $redirect_url;
}
add_filter('redirect_canonical', 'hw_collection_archive_disable_canonical', 10, 2);

function hw_collection_archive_maybe_flush_rewrite() {
    $ver = '2';
    $opt = 'hw_collection_archive_rewrite_version';
    if ((string) get_option($opt, '') === $ver) {
        return;
    }
    hw_collection_archive_register_routes();
    flush_rewrite_rules(false);
    update_option($opt, $ver, false);
}
add_action('init', 'hw_collection_archive_maybe_flush_rewrite', 99);

function hw_collections_route_slug_map() {
    return [
        'critically-acclaimed' => 'critically-acclaimed',
        'rising-stories' => 'consistently-updated',
        'consistency' => 'consistently-updated',
        'consistency-stories' => 'consistently-updated',
        'hidden-gems' => 'hidden-gems',
        'popular' => 'most-popular',
        'most-popular' => 'most-popular',
        'bingeable' => 'bingeable',
        'fandom' => 'trending',
        'strongest-fandoms' => 'trending',
        'consistent' => 'consistently-updated',
        'consistently-updated' => 'consistently-updated',
        'new' => 'new-noteworthy',
        'new-noteworthy' => 'new-noteworthy',
        'trending' => 'trending',
    ];
}

function hw_collections_full_archive_url($slug) {
    $slug = sanitize_title((string) $slug);
    $map = hw_collections_route_slug_map();
    $target = isset($map[$slug]) ? $map[$slug] : $slug;
    return home_url('/collections/' . rawurlencode($target) . '/');
}

function hw_explore_base_url() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $fallback = home_url('/explore/');
    $pages = get_posts([
        'post_type' => 'page',
        'post_status' => 'publish',
        'posts_per_page' => 120,
        'orderby' => 'menu_order title',
        'order' => 'ASC',
    ]);
    foreach ((array) $pages as $p) {
        if (!($p instanceof WP_Post)) {
            continue;
        }
        if (has_shortcode((string) $p->post_content, 'hearthwrite_explore')) {
            $url = get_permalink((int) $p->ID);
            if (is_string($url) && $url !== '') {
                $cached = $url;
                return $cached;
            }
        }
    }
    $cached = $fallback;
    return $cached;
}

function hw_collections_enqueue_assets() {
    hw_homepage_enqueue_assets();
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;
    $base = dirname(__DIR__);
    $css_path = $base . DIRECTORY_SEPARATOR . 'CSS' . DIRECTORY_SEPARATOR . 'HearthWriteCollections.css';
    if (file_exists($css_path) && is_readable($css_path)) {
        $css = file_get_contents($css_path);
        if (is_string($css) && $css !== '') {
            wp_add_inline_style('hw-homepage-style', $css);
        }
    }
    $js_path = $base . DIRECTORY_SEPARATOR . 'JS' . DIRECTORY_SEPARATOR . 'HearthWriteCollections.js';
    $js_ver = file_exists($js_path) ? (string) filemtime($js_path) : HW_CORE_VERSION;
    wp_register_script('hw-collections', '', [], $js_ver, true);
    wp_enqueue_script('hw-collections');
    if (file_exists($js_path) && is_readable($js_path)) {
        $js = file_get_contents($js_path);
        if (is_string($js) && $js !== '') {
            wp_add_inline_script('hw-collections', $js);
        }
    }
}

function hw_collections_genre_slugs_ordered() {
    return ['fantasy', 'sci_fi', 'romance', 'mystery', 'thriller', 'horror', 'adventure', 'action', 'drama', 'comedy'];
}

function hw_collections_genre_label($slug) {
    $slug = sanitize_key((string) $slug);
    $map = [
        'fantasy' => __('Fantasy', 'default'),
        'sci_fi' => __('Science Fiction', 'default'),
        'romance' => __('Romance', 'default'),
        'mystery' => __('Mystery', 'default'),
        'thriller' => __('Thriller', 'default'),
        'horror' => __('Horror', 'default'),
        'adventure' => __('Adventure', 'default'),
        'action' => __('Action', 'default'),
        'drama' => __('Drama', 'default'),
        'comedy' => __('Comedy', 'default'),
    ];
    return isset($map[$slug]) ? $map[$slug] : ucwords(str_replace('_', ' ', $slug));
}

/**
 * Icon pack name for hw_icon() — matches HearthWriteIconsPack.php genre-* keys.
 */
function hw_collections_genre_icon_name($bucket_slug) {
    $bucket_slug = sanitize_key((string) $bucket_slug);
    $map = [
        'fantasy' => 'genre-fantasy',
        'sci_fi' => 'genre-scifi',
        'romance' => 'genre-romance',
        'mystery' => 'genre-mystery',
        'thriller' => 'genre-thriller',
        'horror' => 'genre-horror',
        'adventure' => 'genre-adventure',
        'action' => 'genre-action',
        'drama' => 'genre-drama',
        'comedy' => 'genre-comedy',
    ];
    return $map[$bucket_slug] ?? 'genre-fantasy';
}

function hw_collections_genre_spotlight_blurb($bucket_slug) {
    $bucket_slug = sanitize_key((string) $bucket_slug);
    $map = [
        'fantasy' => __('Arcane worlds, mythic stakes, and ember-bright quests.', 'default'),
        'sci_fi' => __('Future tech, strange skies, and stories that bend physics.', 'default'),
        'romance' => __('Heart-first journeys—tension, tenderness, and slow-burn heat.', 'default'),
        'mystery' => __('Clues in the margins, secrets in plain sight, twists you earn.', 'default'),
        'thriller' => __('Clock-ticking stakes, moral gray zones, and relentless momentum.', 'default'),
        'horror' => __('Dread, atmosphere, and the kind of quiet that screams.', 'default'),
        'adventure' => __('Wide maps, bold crews, and chapters that feel like expeditions.', 'default'),
        'action' => __('Impact, velocity, and set-pieces that hit like forge hammers.', 'default'),
        'drama' => __('Human stakes, messy choices, and emotional truth under pressure.', 'default'),
        'comedy' => __('Wit, warmth, and chaos—laugh lines sharpened like blades.', 'default'),
    ];
    return $map[$bucket_slug] ?? '';
}

/**
 * First matching genre archive link for a collections bucket key.
 */
function hw_collections_genre_archive_url($bucket_slug) {
    $bucket_slug = sanitize_key((string) $bucket_slug);
    $candidates = [
        'fantasy' => 'fantasy',
        'sci_fi' => 'science-fiction',
        'romance' => 'romance',
        'mystery' => 'mystery',
        'thriller' => 'thriller',
        'horror' => 'horror',
        'adventure' => 'adventure',
        'action' => 'action',
        'drama' => 'drama',
        'comedy' => 'comedy',
    ];
    $genre = $candidates[$bucket_slug] ?? $bucket_slug;
    if ($genre === '') {
        return '';
    }
    $base = hw_explore_base_url();
    return (string) add_query_arg(['genre' => $genre], $base);
}

/**
 * Aggregate shelf stats from story IDs already chosen by snapshot (no ranking recompute).
 *
 * @param int[] $story_ids
 * @return array{readers:int,growth_7d:int,avg_rating:float,chapters_7d:int}
 */
function hw_collections_genre_shelf_stats(array $story_ids) {
    $story_ids = array_values(array_filter(array_map('absint', (array) $story_ids)));
    $readers = 0;
    $growth_7d = 0;
    $rating_num = 0.0;
    $rating_den = 0;
    foreach ($story_ids as $sid) {
        if ($sid <= 0) {
            continue;
        }
        $readers += (int) get_post_meta($sid, 'hw_story_unique_reader_count', true);
        $growth_7d += (int) get_post_meta($sid, 'hw_recent_unique_reader_count_7d', true);
        $rc = (int) get_post_meta($sid, 'rating_count', true);
        $rw = (float) get_post_meta($sid, 'rating_weighted', true);
        if ($rc > 0) {
            $rating_num += $rw * $rc;
            $rating_den += $rc;
        }
    }
    $avg_rating = $rating_den > 0 ? $rating_num / $rating_den : 0.0;
    $chapters_7d = hw_collections_chapters_published_7d_for_stories($story_ids);
    return [
        'readers' => $readers,
        'growth_7d' => $growth_7d,
        'avg_rating' => $avg_rating,
        'chapters_7d' => $chapters_7d,
    ];
}

function hw_collections_chapters_published_7d_for_stories(array $story_ids) {
    global $wpdb;
    $story_ids = array_values(array_filter(array_map('absint', (array) $story_ids)));
    if (empty($story_ids) || !isset($wpdb->posts)) {
        return 0;
    }
    $story_ids = array_slice($story_ids, 0, 100);
    $since_gmt = gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS);
    $in = implode(',', array_fill(0, count($story_ids), '%d'));
    $sql = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->postmeta} m ON p.ID = m.post_id
        WHERE p.post_type = 'chapter' AND p.post_status = 'publish'
        AND p.post_date_gmt >= %s
        AND m.meta_key = 'story' AND CAST(m.meta_value AS UNSIGNED) IN ($in)";
    $args = array_merge([$since_gmt], $story_ids);
    $prepared = $wpdb->prepare($sql, $args);
    if (!is_string($prepared) || $prepared === '') {
        return 0;
    }
    return (int) $wpdb->get_var($prepared);
}

/**
 * UI-only: pad gallery rows with homepage-style placeholder strip cards (does not touch snapshot).
 */
function hw_collections_pad_gallery_for_ui(array $rows, $target) {
    $target = max(0, (int) $target);
    if ($target <= 0 || !hw_collections_low_data_mode_active()) {
        return array_values($rows);
    }
    $out = array_values($rows);
    $slot = count($out);
    while (count($out) < $target) {
        $slot++;
        $out[] = ['_hw_placeholder' => true, '_slot' => $slot];
    }
    return $out;
}

function hw_collections_render_ranked_card($story, $display_rank, $for_rail = true) {
    $dummy = !empty($story['_hw_collections_dummy']);
    $rank = 0;
    if ($display_rank > 0 && empty($story['_hw_placeholder']) && !$dummy) {
        $rank = (int) $display_rank;
    }
    echo '<div class="hw-collections-ranked-card"' . ($dummy ? ' data-hw-collections-dummy-card="1"' : '') . '>';
    hw_home_render_card($story, $for_rail, '', $rank);
    echo '</div>';
}

function hw_collections_mini_covers_html(array $ids, $max = 3) {
    $max = max(0, (int) $max);
    $ids = array_slice(array_values($ids), 0, $max);
    if (empty($ids)) {
        return '';
    }
    ob_start();
    echo '<div class="hw-collections-discover-card__covers" aria-hidden="true">';
    foreach ($ids as $sid) {
        if ((int) $sid === 0 && hw_collections_visual_dummy_cards_allowed()) {
            echo '<span class="hw-collections-cover-dummy" role="presentation"></span>';
            continue;
        }
        $sid = absint($sid);
        if ($sid <= 0) {
            continue;
        }
        $row = hw_home_get_story_card_data($sid);
        if (!$row) {
            continue;
        }
        echo '<img src="' . esc_url($row['cover']) . '" alt="" loading="lazy" decoding="async">';
    }
    echo '</div>';
    return ob_get_clean();
}

function hw_collections_render_tier1_carousel($heading, $anchor_slug, array $stories, $tier1_target) {
    $tier1_target = max(1, (int) $tier1_target);
    $ui_low = hw_collections_low_data_mode_active();
    if (hw_collections_visual_dummy_cards_allowed()) {
        $display = hw_collections_pad_rail_dummy_preview_cards(array_values($stories), $tier1_target);
    } elseif ($ui_low) {
        $display = hw_collections_pad_gallery_for_ui($stories, $tier1_target);
    } else {
        $display = array_values($stories);
    }
    $has_cards = !empty($display);
    $anchor_slug = sanitize_key((string) $anchor_slug);
    $rank_map = [
        'critically-acclaimed' => 'acclaim',
        'consistent' => 'consistency',
        'hidden-gems' => 'hidden_gem',
    ];
    $rank_cat = $rank_map[$anchor_slug] ?? '';
    $head_href = ($rank_cat !== '' && function_exists('hw_home_rankings_url'))
        ? hw_home_rankings_url($rank_cat)
        : hw_collections_full_archive_url($anchor_slug);
    ob_start();
    ?>
    <section class="hw-home-section hw-collections-tier1 hw-collections-tier1--<?php echo esc_attr($anchor_slug); ?>">
        <div class="hw-home-section-head hw-collections-section-head">
            <h2><?php echo esc_html($heading); ?></h2>
            <a class="hw-collections-head-link" href="<?php echo esc_url($head_href); ?>" data-hw-collections-rankings="<?php echo esc_attr($anchor_slug); ?>"><?php echo esc_html__('Open rankings →', 'default'); ?></a>
        </div>
        <?php if ($has_cards) : ?>
            <div class="hw-home-card-strip" data-hw-card-strip>
                <button type="button" class="hw-home-strip-nav hw-home-strip-prev" data-hw-strip-prev aria-label="<?php echo esc_attr(sprintf(__('Scroll %s left', 'default'), $heading)); ?>">‹</button>
                <div class="hw-home-card-strip-viewport">
                    <div class="hw-home-card-grid hw-home-card-grid--scroll hw-home-card-grid--ranked"><?php
                    $rank = 0;
                    foreach ($display as $story) {
                        if (!empty($story['_hw_placeholder'])) {
                            hw_collections_render_ranked_card($story, 0, true);
                        } elseif (!empty($story['_hw_collections_dummy'])) {
                            hw_collections_render_ranked_card($story, 0, true);
                        } else {
                            $rank++;
                            hw_collections_render_ranked_card($story, $rank, true);
                        }
                    }
                    ?></div>
                </div>
                <button type="button" class="hw-home-strip-nav hw-home-strip-next" data-hw-strip-next aria-label="<?php echo esc_attr(sprintf(__('Scroll %s right', 'default'), $heading)); ?>">›</button>
            </div>
        <?php else : ?>
            <div class="hw-home-empty-cta">
                <p><?php echo esc_html__('Stories will appear here after the collections snapshot rebuilds.', 'default'); ?></p>
            </div>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
}

/**
 * Page hero for [hearthwrite_collections] only (visual shell; does not alter snapshot build).
 */
function hw_collections_render_page_hero(array $snapshot) {
    unset($snapshot); // Snapshot drives shelves below; hero is title/desc only.
    ob_start();
    ?>
    <header class="hw-collections-page-hero" aria-labelledby="hw-collections-page-hero-title">
        <div class="hw-collections-page-hero__glow" aria-hidden="true"></div>
        <div class="hw-collections-page-hero__inner">
            <div class="hw-collections-page-hero__text">
                <h1 id="hw-collections-page-hero-title" class="hw-collections-page-hero__title"><?php echo esc_html__('Collections', 'default'); ?></h1>
                <p class="hw-collections-page-hero__desc"><?php echo esc_html__('A few strong shelves — curated from the nightly snapshot. More ranking lanes live on Explore.', 'default'); ?></p>
            </div>
        </div>
    </header>
    <?php
    return ob_get_clean();
}

function hw_collections_shortcode($atts = []) {
    hw_collections_enqueue_assets();
    $snapshot = hw_collections_get_snapshot();
    $limits = isset($snapshot['limits']) && is_array($snapshot['limits']) ? $snapshot['limits'] : hw_collections_default_limits();
    $tier1 = max(1, (int) ($limits['tier1'] ?? 12));
    $genre_lim = max(1, (int) ($limits['genre'] ?? 10));

    $crit = hw_home_hydrate_snapshot_ids($snapshot['critically_acclaimed_ids'] ?? [], $tier1);
    $gems = hw_home_hydrate_snapshot_ids($snapshot['hidden_gem_ids'] ?? [], $tier1);

    $genres_raw = isset($snapshot['genre_spotlight']['genres']) && is_array($snapshot['genre_spotlight']['genres'])
        ? $snapshot['genre_spotlight']['genres']
        : [];
    $active_genre = sanitize_key((string) ($snapshot['genre_spotlight']['active_genre'] ?? ''));
    $genre_slugs = hw_collections_genre_slugs_ordered();
    if (!in_array($active_genre, $genre_slugs, true)) {
        $active_genre = $genre_slugs[0];
    }
    $genres_in = array_merge(array_fill_keys($genre_slugs, []), $genres_raw);
    $genre_ui_low = hw_collections_low_data_mode_active();

    ob_start(); ?>
    <div class="hw-homepage-outer hw-collections-outer" data-hw-collections-root>
        <?php echo hw_collections_render_page_hero($snapshot); ?>
        <div class="hw-homepage-shell hw-collections-shell" data-hw-collections-shell>
            <?php
            echo hw_collections_render_tier1_carousel(__('Critically Acclaimed', 'default'), 'critically-acclaimed', $crit, $tier1);
            echo hw_collections_render_tier1_carousel(__('Hidden Gems', 'default'), 'hidden-gems', $gems, $tier1);
            ?>

            <section class="hw-collections-genre" aria-labelledby="hw-collections-genre-heading">
                <div class="hw-collections-genre__head">
                    <h2 id="hw-collections-genre-heading"><?php echo esc_html__('Genre Spotlight', 'default'); ?></h2>
                    <p><?php echo esc_html__('One rich band per genre — same story cards as the homepage.', 'default'); ?></p>
                </div>
                <div class="hw-collections-genre__toolbar">
                    <div class="hw-collections-genre-tabs" role="tablist" aria-label="<?php echo esc_attr__('Genres', 'default'); ?>">
                        <?php foreach ($genre_slugs as $slug) :
                            $is_active = ($slug === $active_genre);
                            $ic = function_exists('hw_icon') ? hw_icon(hw_collections_genre_icon_name($slug), 'hw-collections-genre-tab__hw-icon') : '';
                            ?>
                            <button type="button"
                                class="hw-collections-genre-tab<?php echo $is_active ? ' is-active' : ''; ?>"
                                role="tab"
                                aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>"
                                data-hw-collections-genre-tab="<?php echo esc_attr($slug); ?>"
                                id="hw-collections-tab-<?php echo esc_attr($slug); ?>">
                                <span class="hw-collections-genre-tab__icon" aria-hidden="true"><?php echo $ic; ?></span>
                                <span class="hw-collections-genre-tab__label"><?php echo esc_html(hw_collections_genre_label($slug)); ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="hw-collections-genre-shuffle" data-hw-collections-genre-shuffle>
                        <span class="hw-collections-genre-shuffle__icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/></svg>
                        </span>
                        <span class="hw-collections-genre-shuffle__text"><?php echo esc_html__('Shuffle genre', 'default'); ?></span>
                    </button>
                </div>
                <div class="hw-collections-genre-panels">
                    <?php foreach ($genre_slugs as $slug) :
                        $ids = isset($genres_in[$slug]) && is_array($genres_in[$slug]) ? array_values(array_filter(array_map('absint', $genres_in[$slug]))) : [];
                        $stats = hw_collections_genre_shelf_stats($ids);
                        if ($genre_ui_low && empty($ids)) {
                            $stats = [
                                'readers' => 1840,
                                'growth_7d' => 96,
                                'avg_rating' => 4.42,
                                'chapters_7d' => 38,
                                '_placeholder' => true,
                            ];
                        }
                        $browse = hw_collections_genre_archive_url($slug);
                        if ($browse === '') {
                            $browse = '#';
                        }
                        $rows = hw_home_hydrate_snapshot_ids($ids, $genre_lim);
                        if (hw_collections_visual_dummy_cards_allowed()) {
                            $rows = hw_collections_pad_rail_dummy_preview_cards($rows, $genre_lim);
                        } elseif ($genre_ui_low) {
                            $rows = hw_collections_pad_gallery_for_ui($rows, $genre_lim);
                        }
                        $is_active = ($slug === $active_genre);
                        ?>
                        <div class="hw-collections-genre-panel<?php echo $is_active ? ' is-active' : ''; ?>"
                            data-hw-collections-genre-panel="<?php echo esc_attr($slug); ?>"
                            role="tabpanel"
                            aria-labelledby="hw-collections-tab-<?php echo esc_attr($slug); ?>">
                            <?php if (!$is_active) : ?><template data-hw-genre-lazy><?php endif; ?>
                            <?php if (!empty($rows)) : ?>
                                <div class="hw-collections-genre-stage">
                                    <aside class="hw-collections-genre-aside">
                                        <p class="hw-collections-genre-kicker"><?php echo esc_html__('Spotlight on', 'default'); ?></p>
                                        <h3 class="hw-collections-genre-active-name"><?php echo esc_html(hw_collections_genre_label($slug)); ?></h3>
                                        <p class="hw-collections-genre-desc"><?php echo esc_html(hw_collections_genre_spotlight_blurb($slug)); ?></p>
                                        <a class="hw-collections-genre-cta" href="<?php echo esc_url($browse); ?>"><?php echo esc_html(sprintf(/* translators: %s: genre name */ __('Browse %s', 'default'), hw_collections_genre_label($slug))); ?></a>
                                    </aside>
                                    <div class="hw-collections-genre-rail-wrap">
                                        <div class="hw-home-card-strip hw-collections-genre-strip" data-hw-card-strip>
                                            <button type="button" class="hw-home-strip-nav hw-home-strip-prev" data-hw-strip-prev aria-label="<?php echo esc_attr(sprintf(__('Scroll %s left', 'default'), hw_collections_genre_label($slug))); ?>">‹</button>
                                            <div class="hw-home-card-strip-viewport">
                                                <div class="hw-home-card-grid hw-home-card-grid--scroll hw-home-card-grid--ranked"><?php
                                                $gr = 0;
                                                foreach ($rows as $story) {
                                                    if (!empty($story['_hw_placeholder'])) {
                                                        hw_collections_render_ranked_card($story, 0, true);
                                                    } elseif (!empty($story['_hw_collections_dummy'])) {
                                                        hw_collections_render_ranked_card($story, 0, true);
                                                    } else {
                                                        $gr++;
                                                        hw_collections_render_ranked_card($story, $gr, true);
                                                    }
                                                }
                                                ?></div>
                                            </div>
                                            <button type="button" class="hw-home-strip-nav hw-home-strip-next" data-hw-strip-next aria-label="<?php echo esc_attr(sprintf(__('Scroll %s right', 'default'), hw_collections_genre_label($slug))); ?>">›</button>
                                        </div>
                                    </div>
                                </div>
                                <div class="hw-collections-genre-stats"<?php echo !empty($stats['_placeholder']) ? ' data-hw-genre-stats-placeholder="1"' : ''; ?>>
                                    <div class="hw-collections-genre-stat">
                                        <span class="hw-collections-genre-stat__label"><?php echo esc_html__('Total readers', 'default'); ?></span>
                                        <strong class="hw-collections-genre-stat__value"><?php echo esc_html(number_format_i18n(max(0, (int) ($stats['readers'] ?? 0)))); ?></strong>
                                    </div>
                                    <div class="hw-collections-genre-stat">
                                        <span class="hw-collections-genre-stat__label"><?php echo esc_html__('7d new readers', 'default'); ?></span>
                                        <strong class="hw-collections-genre-stat__value"><?php echo esc_html(number_format_i18n(max(0, (int) ($stats['growth_7d'] ?? 0)))); ?></strong>
                                    </div>
                                    <div class="hw-collections-genre-stat">
                                        <span class="hw-collections-genre-stat__label"><?php echo esc_html__('Avg. rating', 'default'); ?></span>
                                        <strong class="hw-collections-genre-stat__value"><?php echo esc_html(number_format_i18n((float) ($stats['avg_rating'] ?? 0), 2)); ?></strong>
                                    </div>
                                    <div class="hw-collections-genre-stat">
                                        <span class="hw-collections-genre-stat__label"><?php echo esc_html__('Chapters (7 days)', 'default'); ?></span>
                                        <strong class="hw-collections-genre-stat__value"><?php echo esc_html(number_format_i18n(max(0, (int) ($stats['chapters_7d'] ?? 0)))); ?></strong>
                                    </div>
                                </div>
                            <?php else : ?>
                                <p class="hw-home-empty"><?php echo esc_html__('No stories in this genre shelf yet.', 'default'); ?></p>
                            <?php endif; ?>
                            <?php if (!$is_active) : ?></template><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('hearthwrite_collections', 'hw_collections_shortcode');

function hw_collection_archive_config_map() {
    return [
        'critically-acclaimed' => [
            'snapshot_key' => 'critically_acclaimed_ids',
            'title' => __('Critically Acclaimed', 'default'),
            'description' => __('Stories with strong ratings and recommend rates (public Critically Acclaimed score).', 'default'),
            'explanation' => __('Public score family: Critically Acclaimed (critical).', 'default'),
        ],
        'rising-stories' => [
            'snapshot_key' => 'consistently_updated_ids',
            'title' => __('Consistency', 'default'),
            'description' => __('Stories with reliable update cadence and publishing rhythm.', 'default'),
            'explanation' => __('Public score family: Consistency (hw_consistency_score).', 'default'),
        ],
        'hidden-gems' => [
            'snapshot_key' => 'hidden_gem_ids',
            'title' => __('Hidden Gems', 'default'),
            'description' => __('High-quality stories with room to be discovered.', 'default'),
            'explanation' => __('Public score family: Hidden Gem.', 'default'),
        ],
        'most-popular' => [
            'snapshot_key' => 'popular_ids',
            'title' => __('Popular', 'default'),
            'description' => __('Crowd favorites with strong reach and engagement.', 'default'),
            'explanation' => __('Public score family: Popular.', 'default'),
        ],
        'bingeable' => [
            'snapshot_key' => 'bingeable_ids',
            'title' => __('Bingeable', 'default'),
            'description' => __('Stories readers consume in deep sessions.', 'default'),
            'explanation' => __('Public score family: Bingeable.', 'default'),
        ],
        'strongest-fandoms' => [
            'snapshot_key' => 'trending_ids',
            'title' => __('Trending', 'default'),
            'description' => __('Stories heating up right now.', 'default'),
            'explanation' => __('Legacy Strongest Fans URL — redirected to Trending. Fan devotion lives in Studio Fan Score and community dedication badges.', 'default'),
        ],
        'consistently-updated' => [
            'snapshot_key' => 'consistently_updated_ids',
            'title' => __('Consistently Updated', 'default'),
            'description' => __('Reliable cadence and fresh chapter updates.', 'default'),
            'explanation' => __('Great picks when you want stories that keep updating.', 'default'),
        ],
        'new-noteworthy' => [
            'snapshot_key' => 'new_noteworthy_ids',
            'title' => __('New & Noteworthy', 'default'),
            'description' => __('Fresh entries earning early momentum.', 'default'),
            'explanation' => __('New releases that are already catching reader attention.', 'default'),
        ],
        'trending' => [
            'snapshot_key' => 'trending_ids',
            'title' => __('Trending', 'default'),
            'description' => __('Stories heating up right now.', 'default'),
            'explanation' => __('What readers are jumping into right now.', 'default'),
        ],
    ];
}

function hw_collection_archive_is_request() {
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        return false;
    }
    return (string) get_query_var('hw_collection_slug') !== '';
}

function hw_collection_archive_sort_options() {
    return [
        'default' => __('Default Ranking', 'default'),
        'highest-rated' => __('Highest Rated', 'default'),
        'most-readers' => __('Most Readers', 'default'),
        'most-views' => __('Most Views', 'default'),
        'most-followed' => __('Most Followed', 'default'),
        'recently-updated' => __('Recently Updated', 'default'),
    ];
}

function hw_collection_archive_normalize_sort($raw) {
    $sort = sanitize_key(str_replace('_', '-', (string) $raw));
    $opts = hw_collection_archive_sort_options();
    return isset($opts[$sort]) ? $sort : 'default';
}

function hw_collection_archive_enqueue_assets() {
    hw_collections_enqueue_assets();
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;
    $base = dirname(__DIR__);
    $css_path = $base . DIRECTORY_SEPARATOR . 'CSS' . DIRECTORY_SEPARATOR . 'HearthWriteCollectionArchive.css';
    if (file_exists($css_path) && is_readable($css_path)) {
        $css = file_get_contents($css_path);
        if (is_string($css) && $css !== '') wp_add_inline_style('hw-homepage-style', $css);
    }
    $js_path = $base . DIRECTORY_SEPARATOR . 'JS' . DIRECTORY_SEPARATOR . 'HearthWriteCollectionArchive.js';
    $ver = file_exists($js_path) ? (string) filemtime($js_path) : HW_CORE_VERSION;
    wp_register_script('hw-collection-archive', '', [], $ver, true);
    wp_enqueue_script('hw-collection-archive');
    if (file_exists($js_path) && is_readable($js_path)) {
        $js = file_get_contents($js_path);
        if (is_string($js) && $js !== '') wp_add_inline_script('hw-collection-archive', $js);
    }
}

function hw_collection_archive_render($slug, array $args = []) {
    $cfg_map = hw_collection_archive_config_map();
    $slug = sanitize_title((string) $slug);
    if (!isset($cfg_map[$slug])) {
        return '<p class="hw-home-empty">' . esc_html__('Unknown collection slug.', 'default') . '</p>';
    }
    $cfg = $cfg_map[$slug];
    $snapshot = hw_collections_get_snapshot();
    $ids = isset($snapshot[$cfg['snapshot_key']]) && is_array($snapshot[$cfg['snapshot_key']]) ? array_values(array_filter(array_map('absint', $snapshot[$cfg['snapshot_key']]))) : [];

    $q = isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
    if ($q === '' && isset($_GET['hwca_q'])) {
        $q = sanitize_text_field(wp_unslash($_GET['hwca_q']));
    }
    $sort_raw = isset($_GET['sort']) ? wp_unslash($_GET['sort']) : '';
    if ($sort_raw === '' && isset($_GET['hwca_sort'])) {
        $sort_raw = wp_unslash($_GET['hwca_sort']);
    }
    $sort = hw_collection_archive_normalize_sort($sort_raw !== '' ? $sort_raw : 'default');

    $page = max(1, (int) ($args['page'] ?? 1));
    if (isset($_GET['page']) && absint($_GET['page']) > 0) {
        $page = absint($_GET['page']);
    }
    if (isset($_GET['hwca_page']) && absint($_GET['hwca_page']) > 0) {
        $page = absint($_GET['hwca_page']);
    }
    $per_page = 24;
    $sort_opts = hw_collection_archive_sort_options();

    $filtered_ids = $ids;
    if ($q !== '') {
        $needle = function_exists('mb_strtolower') ? mb_strtolower($q) : strtolower($q);
        $filtered_ids = array_values(array_filter($filtered_ids, static function ($sid) use ($needle) {
            $title = (string) get_the_title((int) $sid);
            $hay = function_exists('mb_strtolower') ? mb_strtolower($title) : strtolower($title);
            return $needle === '' || strpos($hay, $needle) !== false;
        }));
    }

    $total = count($filtered_ids);
    $total_pages = max(1, (int) ceil($total / $per_page));
    if ($page > $total_pages) $page = $total_pages;
    $stories = [];

    if (!empty($filtered_ids)) {
        if ($sort === 'default') {
            $slice = array_slice($filtered_ids, ($page - 1) * $per_page, $per_page);
            $stories = hw_home_hydrate_snapshot_ids($slice, $per_page);
        } else {
            $args = [
                'post_type' => 'story',
                'post_status' => 'publish',
                'post__in' => $filtered_ids,
                'posts_per_page' => $per_page,
                'paged' => $page,
                'ignore_sticky_posts' => true,
                'no_found_rows' => false,
            ];
            if ($sort === 'highest-rated') {
                $args['meta_key'] = 'rating_weighted';
                $args['orderby'] = 'meta_value_num';
                $args['order'] = 'DESC';
            } elseif ($sort === 'most-readers') {
                $args['meta_key'] = 'hw_story_unique_reader_count';
                $args['orderby'] = 'meta_value_num';
                $args['order'] = 'DESC';
            } elseif ($sort === 'most-views') {
                $args['meta_key'] = 'total_views';
                $args['orderby'] = 'meta_value_num';
                $args['order'] = 'DESC';
            } elseif ($sort === 'most-followed') {
                $args['meta_key'] = 'follow_count';
                $args['orderby'] = 'meta_value_num';
                $args['order'] = 'DESC';
            } elseif ($sort === 'recently-updated') {
                $args['orderby'] = 'modified';
                $args['order'] = 'DESC';
            }
            $query = new WP_Query($args);
            foreach ((array) $query->posts as $p) {
                if ($p instanceof WP_Post) {
                    $card = hw_home_get_story_card_data((int) $p->ID);
                    if (is_array($card) && !empty($card['id'])) $stories[] = $card;
                }
            }
            $total = (int) $query->found_posts;
            $total_pages = max(1, (int) $query->max_num_pages);
        }
    }

    $base_url = isset($args['base_url']) ? (string) $args['base_url'] : get_permalink(get_the_ID() ?: 0);
    if (!$base_url) $base_url = home_url('/collections/' . rawurlencode($slug) . '/');
    $base_args = [];
    if ($q !== '') $base_args['q'] = $q;
    if ($sort !== 'default') $base_args['sort'] = $sort;

    ob_start(); ?>
    <section class="hw-collection-archive" data-hw-collection-archive>
        <header class="hw-collection-archive__head">
            <h2><?php echo esc_html((string) $cfg['title']); ?></h2>
            <p><?php echo esc_html((string) $cfg['description']); ?></p>
        </header>

        <form class="hw-collection-archive__toolbar" method="get" action="<?php echo esc_url($base_url); ?>">
            <label class="hw-collection-archive__search">
                <span><?php echo esc_html__('Search this collection', 'default'); ?></span>
                <input type="search" name="q" value="<?php echo esc_attr($q); ?>" placeholder="<?php echo esc_attr__('Search titles…', 'default'); ?>">
            </label>
            <label class="hw-collection-archive__sort">
                <span><?php echo esc_html__('Sort', 'default'); ?></span>
                <select name="sort">
                    <?php foreach ($sort_opts as $k => $label) : ?>
                        <option value="<?php echo esc_attr($k); ?>"<?php selected($sort, $k); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>

        <?php if (empty($stories)) : ?>
            <p class="hw-home-empty"><?php echo esc_html__('No stories found in this collection.', 'default'); ?></p>
        <?php else : ?>
            <div class="hw-home-card-grid hw-home-card-grid--ranked hw-collection-archive__grid">
                <?php
                $rank_offset = ($sort === 'default') ? (($page - 1) * $per_page) : 0;
                foreach ($stories as $i => $story) {
                    $rank = ($sort === 'default') ? ($rank_offset + $i + 1) : 0;
                    hw_home_render_card($story, true, '', $rank);
                }
                ?>
            </div>
        <?php endif; ?>

        <?php if ($total_pages > 1) : ?>
            <nav class="hw-collection-archive__pagination" aria-label="<?php echo esc_attr__('Collection pages', 'default'); ?>">
                <?php
                $prev = max(1, $page - 1);
                $next = min($total_pages, $page + 1);
                $page_url = static function ($n) use ($base_url, $base_args) {
                    $n = max(1, (int) $n);
                    $path = trailingslashit($base_url);
                    if ($n > 1) {
                        $path .= 'page/' . $n . '/';
                    }
                    return add_query_arg($base_args, $path);
                };
                ?>
                <a class="hw-collection-archive__page-link<?php echo $page <= 1 ? ' is-disabled' : ''; ?>" href="<?php echo esc_url($page_url($prev)); ?>"><?php echo esc_html__('Prev', 'default'); ?></a>
                <?php for ($i = 1; $i <= $total_pages; $i++) : ?>
                    <a class="hw-collection-archive__page-link<?php echo $i === $page ? ' is-active' : ''; ?>" href="<?php echo esc_url($page_url($i)); ?>"><?php echo esc_html((string) $i); ?></a>
                <?php endfor; ?>
                <a class="hw-collection-archive__page-link<?php echo $page >= $total_pages ? ' is-disabled' : ''; ?>" href="<?php echo esc_url($page_url($next)); ?>"><?php echo esc_html__('Next', 'default'); ?></a>
            </nav>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
}

function hw_collection_archive_shortcode($atts = []) {
    hw_collection_archive_enqueue_assets();
    $atts = shortcode_atts(['collection' => 'critically-acclaimed'], $atts, 'hearthwrite_collection_archive');
    $slug = sanitize_title((string) ($atts['collection'] ?? 'critically-acclaimed'));
    $base_url = get_permalink(get_the_ID() ?: 0);
    if (!$base_url) $base_url = home_url('/collections/' . rawurlencode($slug) . '/');
    return hw_collection_archive_render($slug, [
        'base_url' => $base_url,
        'page' => max(1, (int) (isset($_GET['hwca_page']) ? wp_unslash($_GET['hwca_page']) : 1)),
    ]);
}
add_shortcode('hearthwrite_collection_archive', 'hw_collection_archive_shortcode');

function hw_collection_archive_route_base_url($slug) {
    return home_url('/collections/' . rawurlencode((string) $slug) . '/');
}

function hw_collection_archive_template_controller() {
    $slug = sanitize_title((string) get_query_var('hw_collection_slug'));
    if ($slug === '') {
        return;
    }

    $cfg_map = hw_collection_archive_config_map();
    if (!isset($cfg_map[$slug])) {
        global $wp_query;
        if ($wp_query instanceof WP_Query) {
            $wp_query->set_404();
        }
        status_header(404);
        nocache_headers();
        $tpl_404 = get_404_template();
        if ($tpl_404) {
            include $tpl_404;
        } else {
            wp_die(esc_html__('Not found.', 'default'), esc_html__('404', 'default'), ['response' => 404]);
        }
        exit;
    }

    hw_collection_archive_enqueue_assets();
    status_header(200);
    nocache_headers();
    get_header();
    echo '<main id="primary" class="site-main"><div class="hw-homepage-outer hw-collections-outer">';
    echo hw_collection_archive_render($slug, [
        'base_url' => hw_collection_archive_route_base_url($slug),
        'page' => max(1, (int) get_query_var('hwca_page')),
    ]);
    echo '</div></main>';
    get_footer();
    exit;
}
add_action('template_redirect', 'hw_collection_archive_template_controller', 1);

/**
 * Explore polish pass (wash, search, presets, empty art). Revert:
 *   define('HW_EXPLORE_POLISH', false);
 * or add_filter('hw_explore_polish_enabled', '__return_false');
 */
function hw_explore_polish_enabled() {
    if (defined('HW_EXPLORE_POLISH')) {
        return (bool) HW_EXPLORE_POLISH;
    }
    return (bool) apply_filters('hw_explore_polish_enabled', true);
}

function hw_explore_wash_urls() {
    /* Decorative AI atmosphere plates unwired — CSS canvas only. */
    if (function_exists('kchw_hw_decorative_ai_art_enabled') && !kchw_hw_decorative_ai_art_enabled()) {
        return ['atmosphere' => '', 'mtime' => ''];
    }
    $theme_uri = get_stylesheet_directory_uri();
    $candidates = [
        'assets/backgrounds/hw-hearth-atmosphere.webp',
        'assets/backgrounds/hw-hearth-quiet-atmosphere.png',
    ];
    foreach ($candidates as $rel) {
        $path = get_stylesheet_directory() . '/' . ltrim($rel, '/');
        if (is_readable($path)) {
            return [
                'atmosphere' => trailingslashit($theme_uri) . ltrim($rel, '/'),
                'mtime' => (string) filemtime($path),
            ];
        }
    }
    return ['atmosphere' => '', 'mtime' => ''];
}

function hw_explore_sort_labels() {
    return [
        'momentum' => __('Trending', 'default'),
        'consistency' => __('Steady updates', 'default'),
        'popularity' => __('Popular', 'default'),
        'hidden_gem' => __('Hidden gems', 'default'),
        'bingeability' => __('Bingeable', 'default'),
        'critical' => __('Critically acclaimed', 'default'),
        'acclaim' => __('Critically acclaimed', 'default'),
        'most_readers' => __('Most readers', 'default'),
        'most_views' => __('Most views', 'default'),
        'highest_rated' => __('Highest rated', 'default'),
        'most_followed' => __('Most followed', 'default'),
        'recently_updated' => __('Recently updated', 'default'),
        'new' => __('New stories', 'default'),
    ];
}

/**
 * Suggested ranking lanes under Explore search (absorb Collections “More Ways to Discover”).
 * Each `sort` key must exist in hw_explore_sort_map().
 *
 * @return list<array{sort:string,label:string}>
 */
function hw_explore_suggested_lanes() {
    return [
        ['sort' => 'momentum', 'label' => __('Trending', 'default')],
        ['sort' => 'popularity', 'label' => __('Popular', 'default')],
        ['sort' => 'bingeability', 'label' => __('Bingeable', 'default')],
        ['sort' => 'hidden_gem', 'label' => __('Hidden Gems', 'default')],
        ['sort' => 'new', 'label' => __('New & Noteworthy', 'default')],
        ['sort' => 'critical', 'label' => __('Critically Acclaimed', 'default')],
        ['sort' => 'consistency', 'label' => __('Consistency', 'default')],
    ];
}

function hw_explore_is_page() {
    static $cached = null;
    if ($cached !== null) return $cached;
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING) || !is_singular()) {
        $cached = false;
        return $cached;
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post) {
        $cached = false;
        return $cached;
    }
    $cached = has_shortcode((string) $post->post_content, 'hearthwrite_explore');
    return $cached;
}

function hw_explore_body_class($classes) {
    if (hw_explore_is_page()) {
        $classes[] = 'hw-explore-page';
    }
    return $classes;
}
add_filter('body_class', 'hw_explore_body_class');
add_action('wp', static function () { hw_explore_is_page(); }, 0);

function hw_explore_enqueue_assets() {
    hw_homepage_enqueue_assets();
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;
    $css_file = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'CSS' . DIRECTORY_SEPARATOR . 'HearthWriteExplore.css';
    $js_file = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'JS' . DIRECTORY_SEPARATOR . 'HearthWriteExplore.js';
    $style_ver = file_exists($css_file) ? (string) filemtime($css_file) : HW_CORE_VERSION;
    $script_ver = file_exists($js_file) ? (string) filemtime($js_file) : HW_CORE_VERSION;
    wp_register_style('hw-explore-style', false, ['hw-homepage-style'], $style_ver);
    wp_enqueue_style('hw-explore-style');
    if (file_exists($css_file)) {
        $css = file_get_contents($css_file);
        if (is_string($css) && $css !== '') wp_add_inline_style('hw-explore-style', $css);
    }
    wp_register_script('hw-explore', false, ['wp-api-request'], $script_ver, true);
    wp_enqueue_script('hw-explore');
    if (file_exists($js_file)) {
        $js = file_get_contents($js_file);
        if (is_string($js) && $js !== '') wp_add_inline_script('hw-explore', $js);
    }
    $visual_dummy = (defined('HW_EXPLORE_VISUAL_DUMMY') && HW_EXPLORE_VISUAL_DUMMY)
        || (isset($_GET['hw_explore_dummy']) && (string) $_GET['hw_explore_dummy'] === '1');
    $pad_empty_grid = $visual_dummy
        || (defined('HW_EXPLORE_PAD_EMPTY') && HW_EXPLORE_PAD_EMPTY)
        || (isset($_GET['hw_explore_pad']) && (string) $_GET['hw_explore_pad'] === '1');
    wp_localize_script('hw-explore', 'HearthwriteExplore', [
        'storiesEndpoint' => esc_url_raw(rest_url('hw/v1/explore/stories')),
        'filtersEndpoint' => esc_url_raw(rest_url('hw/v1/explore/filters')),
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('hw_story_nonce'),
        'restNonce' => wp_create_nonce('wp_rest'),
        'loggedIn' => is_user_logged_in() ? 1 : 0,
        'visualDummyMode' => $visual_dummy ? 1 : 0,
        'padEmptyGrid' => $pad_empty_grid ? 1 : 0,
        'polishEnabled' => hw_explore_polish_enabled() ? 1 : 0,
        'defaultSort' => hw_explore_polish_enabled() ? 'momentum' : 'most_readers',
        'debug' => (defined('WP_DEBUG') && WP_DEBUG) ? 1 : 0,
        'seo' => function_exists('hw_seo_client_payload')
            ? array_merge(hw_seo_client_payload(hw_seo_explore_sort_title_labels()), [
                'baseTitle' => __('Explore Web Serials', 'default'),
                'searchPrefix' => __('Search: %s', 'default'),
                'webSerials' => __('Web Serials', 'default'),
            ])
            : [],
    ]);
}

function hw_explore_shortcode($atts = []) {
    hw_explore_enqueue_assets();
    $polish = hw_explore_polish_enabled();
    $lanes = hw_explore_suggested_lanes();
    ob_start(); ?>
    <div class="hw-explore-page hw-explore-outer" data-hw-explore>
        <section class="hw-explore-shell">
            <header class="hw-explore-toolbar" aria-label="<?php echo esc_attr__('Search and discover', 'default'); ?>">
                <div class="hw-explore-toolbar__row">
                    <h1 class="hw-explore-title"><?php echo esc_html__('Explore', 'default'); ?></h1>
                    <div class="hw-explore-search-row">
                        <label class="hw-explore-keyword hw-explore-keyword--hero">
                            <span class="screen-reader-text"><?php echo esc_html__('Search stories', 'default'); ?></span>
                            <input type="search" class="hw-explore-keyword__input" data-hw-keyword placeholder="<?php echo esc_attr__('Search title, author, or trope…', 'default'); ?>" autocomplete="off" />
                        </label>
                        <button type="button" class="hw-explore-filters-btn" data-hw-open-filters aria-expanded="false" aria-controls="hw-explore-filters">
                            <?php echo esc_html__('Filters', 'default'); ?>
                            <span class="hw-explore-filters-btn__count" data-hw-filter-count hidden>0</span>
                        </button>
                        <button type="button" class="hw-explore-run-search" data-hw-run-search><?php echo esc_html__('Search', 'default'); ?></button>
                    </div>
                </div>
                <div class="hw-explore-suggest" data-hw-suggest-lanes>
                    <span class="screen-reader-text"><?php echo esc_html__('Suggested ranking lanes', 'default'); ?></span>
                    <div class="hw-explore-suggest__row" role="list">
                        <?php foreach ($lanes as $lane) :
                            $sort_key = sanitize_key((string) ($lane['sort'] ?? ''));
                            if ($sort_key === '') {
                                continue;
                            }
                            ?>
                            <button type="button" class="hw-explore-lane" role="listitem" data-hw-rank-lane="<?php echo esc_attr($sort_key); ?>">
                                <?php echo esc_html((string) ($lane['label'] ?? $sort_key)); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="hw-explore-suggest__meta">
                        <label class="hw-explore-top-sort">
                            <span class="hw-explore-top-sort__label"><?php echo esc_html__('Sort by', 'default'); ?></span>
                            <select class="hw-explore-select hw-explore-select--compact" data-hw-sort></select>
                        </label>
                        <label class="hw-explore-per-page">
                            <span class="hw-explore-per-page__label"><?php echo esc_html__('Per page', 'default'); ?></span>
                            <select class="hw-explore-select hw-explore-select--per-page" data-hw-per-page aria-label="<?php echo esc_attr__('Results per page', 'default'); ?>">
                                <option value="24" selected>24</option>
                                <option value="30">30</option>
                                <option value="36">36</option>
                                <option value="42">42</option>
                                <option value="48">48</option>
                            </select>
                        </label>
                    </div>
                </div>
            </header>
            <div class="hw-explore-layout">
                <main class="hw-explore-results-wrap">
                    <div class="hw-explore-chip-strip" aria-label="<?php echo esc_attr__('Active filters', 'default'); ?>">
                        <span class="hw-explore-chip-strip__lab"><?php echo esc_html__('Active', 'default'); ?></span>
                        <div class="hw-explore-active-chips" data-hw-active-chips></div>
                        <button type="button" class="hw-explore-edit-filters" data-hw-edit-filters hidden><?php echo esc_html__('Edit filters', 'default'); ?></button>
                        <button type="button" class="hw-explore-clear-all" data-hw-clear-all hidden><?php echo esc_html__('Clear all', 'default'); ?></button>
                    </div>
                    <div class="hw-explore-controls-bar">
                        <div class="hw-explore-count-line">
                            <strong data-hw-results-count>0</strong>
                            <span><?php echo esc_html__('results found', 'default'); ?></span>
                        </div>
                    </div>
                    <div class="hw-explore-loading" data-hw-loading hidden><?php echo esc_html__('Loading stories…', 'default'); ?></div>
                    <div class="hw-explore-results hw-home-card-grid" data-hw-results></div>
                    <div class="hw-explore-empty" data-hw-empty hidden>
                        <?php if ($polish) : ?>
                        <div class="hw-explore-empty__art" aria-hidden="true">
                            <svg viewBox="0 0 120 96" focusable="false" role="presentation">
                                <rect x="18" y="28" width="52" height="56" rx="4" fill="#8b1a1a" stroke="#d4a35a" stroke-width="1.2"/>
                                <rect x="22" y="32" width="44" height="6" rx="1" fill="#f6e3c9" opacity="0.85"/>
                                <rect x="50" y="36" width="38" height="48" rx="3" fill="#6b1414" stroke="#c4924a" stroke-width="1"/>
                                <path d="M8 84h104" stroke="#f97316" stroke-width="2" stroke-linecap="round" opacity="0.55"/>
                                <circle cx="96" cy="22" r="10" fill="#f97316" opacity="0.35"/>
                                <circle cx="96" cy="22" r="5" fill="#fde68a" opacity="0.7"/>
                            </svg>
                        </div>
                        <?php endif; ?>
                        <p><?php echo esc_html__('No stories match your filters', 'default'); ?></p>
                        <?php if ($polish) : ?>
                        <p class="hw-explore-empty__hint"><?php echo esc_html__('Try removing a tag or widening length.', 'default'); ?></p>
                        <?php endif; ?>
                        <button type="button" class="hw-home-btn hw-home-btn-small" data-hw-reset><?php echo esc_html__('Reset filters', 'default'); ?></button>
                    </div>
                    <nav class="hw-explore-pagination" data-hw-pagination aria-label="<?php echo esc_attr__('Results pages', 'default'); ?>" hidden></nav>
                </main>
            </div>
        </section>
        <div class="hw-explore-filters-modal" data-hw-filters-modal hidden>
            <div class="hw-explore-filters-modal__backdrop" data-hw-filters-backdrop></div>
            <div
                class="hw-explore-filters-modal__panel"
                id="hw-explore-filters"
                data-hw-filter-sidebar
                role="dialog"
                aria-modal="true"
                aria-labelledby="hw-explore-filters-title"
                aria-hidden="true"
            >
                <header class="hw-explore-filters-modal__head">
                    <div>
                        <h2 id="hw-explore-filters-title" class="hw-explore-filters-title"><?php echo esc_html__('Refine search', 'default'); ?></h2>
                        <p class="hw-explore-filters-subtitle"><?php echo esc_html__('Narrow by genre, tags, length, rating, and update pace.', 'default'); ?></p>
                    </div>
                    <div class="hw-explore-sidebar-head__actions">
                        <button type="button" class="hw-explore-reset-all" data-hw-reset><?php echo esc_html__('Reset all', 'default'); ?></button>
                        <button type="button" class="hw-explore-filters-close" data-hw-close-filters aria-label="<?php echo esc_attr__('Close filters', 'default'); ?>">×</button>
                    </div>
                </header>
                <div class="hw-explore-filters-modal__body hw-explore-sidebar-sections">
                    <div class="hw-explore-filter-block">
                        <h3><span class="hw-explore-section-title"><span class="hw-explore-section-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/><circle cx="9" cy="7" r="2.1" fill="currentColor"/><circle cx="15" cy="12" r="2.1" fill="currentColor"/><circle cx="11" cy="17" r="2.1" fill="currentColor"/></svg></span><?php echo esc_html__('Basics', 'default'); ?></span></h3>
                        <div class="hw-explore-filter-group">
                            <div class="hw-explore-filter-label"><?php echo esc_html__('Genre', 'default'); ?></div>
                            <button type="button" class="hw-explore-tags-open hw-explore-tags-open--genre" data-hw-open-genres><?php echo esc_html__('Select Genres', 'default'); ?></button>
                            <div class="hw-explore-tag-preview" data-hw-genre-preview></div>
                        </div>
                        <div class="hw-explore-story-category" data-hw-story-category></div>
                        <div data-hw-status-pills></div>
                        <div class="hw-explore-length">
                            <div class="hw-explore-filter-label"><?php echo esc_html__('Length', 'default'); ?></div>
                            <div class="hw-explore-length-btns" role="group" aria-label="<?php echo esc_attr__('Story length', 'default'); ?>">
                                <button type="button" class="hw-explore-pill hw-explore-pill--length" data-hw-length=""><?php echo esc_html__('Any', 'default'); ?></button>
                                <button type="button" class="hw-explore-pill hw-explore-pill--length" data-hw-length="short"><span class="hw-explore-len__t"><?php echo esc_html__('Short', 'default'); ?></span><span class="hw-explore-len__s">&lt;50k</span></button>
                                <button type="button" class="hw-explore-pill hw-explore-pill--length" data-hw-length="medium"><span class="hw-explore-len__t"><?php echo esc_html__('Medium', 'default'); ?></span><span class="hw-explore-len__s">50k–200k</span></button>
                                <button type="button" class="hw-explore-pill hw-explore-pill--length" data-hw-length="long"><span class="hw-explore-len__t"><?php echo esc_html__('Long', 'default'); ?></span><span class="hw-explore-len__s">200k+</span></button>
                            </div>
                        </div>
                    </div>
                    <div class="hw-explore-filter-block">
                        <h3><span class="hw-explore-section-title"><span class="hw-explore-section-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path fill="currentColor" d="M12 2.8l2.8 5.8 6.4.9-4.6 4.4 1.1 6.3L12 17.2 6.3 20.2l1.1-6.3L2.8 9.5l6.4-.9z"/></svg></span><?php echo esc_html__('Quality', 'default'); ?></span></h3>
                        <div class="hw-explore-filter-label hw-explore-filter-label--split">
                            <span><?php echo esc_html__('Minimum Rating', 'default'); ?></span>
                            <span class="hw-explore-inline-edit" data-hw-rating-edit contenteditable="true" spellcheck="false">Any</span>
                        </div>
                        <div class="hw-explore-rating-row">
                            <div class="hw-explore-stars" data-hw-stars-display aria-hidden="true">
                                <span class="hw-explore-stars__track">★★★★★</span>
                                <span class="hw-explore-stars__fill" data-hw-stars-fill>★★★★★</span>
                            </div>
                            <div class="hw-explore-slider">
                            <input type="range" class="hw-explore-range hw-explore-range--rating" min="0" max="5" step="0.1" value="0" data-hw-rating-slider>
                            </div>
                        </div>
                    </div>
                    <div class="hw-explore-filter-block">
                        <h3><span class="hw-explore-section-title"><span class="hw-explore-section-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><circle cx="12" cy="12" r="8.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M12 8v4l2.8 2.2"/><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M18.6 6.7l1.9-1.9"/></svg></span><?php echo esc_html__('Update Frequency', 'default'); ?></span></h3>
                        <div class="hw-explore-filter-label hw-explore-filter-label--split">
                            <span><?php echo esc_html__('Minimum Updates / Week', 'default'); ?></span>
                            <span class="hw-explore-inline-edit" data-hw-updates-edit contenteditable="true" spellcheck="false">Any</span>
                        </div>
                        <div class="hw-explore-upd-row">
                            <div class="hw-explore-slider hw-explore-slider--wide">
                            <input type="range" class="hw-explore-range hw-explore-range--updates" min="0" max="14" step="1" value="0" data-hw-updates-slider aria-valuemin="0" aria-valuemax="14">
                            </div>
                        </div>
                        <div data-hw-mechanic-wrap hidden></div>
                    </div>
                    <div class="hw-explore-filter-block">
                        <h3><span class="hw-explore-section-title"><span class="hw-explore-section-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" d="M3 12.8V5.8A2.8 2.8 0 0 1 5.8 3h7l8.2 8.2a2.4 2.4 0 0 1 0 3.4l-6.4 6.4a2.4 2.4 0 0 1-3.4 0z"/><circle cx="8.2" cy="8.2" r="1.3" fill="currentColor"/></svg></span><?php echo esc_html__('Tags', 'default'); ?></span></h3>
                        <button type="button" class="hw-explore-tags-open" data-hw-open-tags><?php echo esc_html__('Open Tag Filters', 'default'); ?></button>
                        <div class="hw-explore-tag-preview" data-hw-tag-preview></div>
                    </div>
                    </div>
                <footer class="hw-explore-filters-modal__foot hw-explore-sidebar-cta">
                    <button type="button" class="hw-home-btn hw-explore-search-btn" data-hw-search-stories><?php echo esc_html__('Apply filters', 'default'); ?></button>
                    <p class="hw-explore-sidebar-foot" aria-live="polite">
                        <strong data-hw-results-count-sidebar>0</strong>
                        <span><?php echo esc_html__('results match', 'default'); ?></span>
                    </p>
                </footer>
            </div>
        </div>
        <div class="hw-explore-tags-modal" data-hw-tags-modal hidden>
            <div class="hw-explore-tags-modal__backdrop" data-hw-close-tags></div>
            <div class="hw-explore-tags-modal__panel" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Tag Filters', 'default'); ?>">
                <header class="hw-explore-tags-modal__head">
                    <div>
                        <h3><?php echo esc_html__('Tag Filters', 'default'); ?></h3>
                        <p class="hw-explore-tags-subtitle"><?php echo esc_html__('Browse and select tags to find stories that match your taste.', 'default'); ?></p>
                    </div>
                    <div class="hw-explore-tags-modal__head-actions">
                        <div class="hw-explore-match-toggle" role="group" aria-label="<?php echo esc_attr__('Tag match mode', 'default'); ?>" title="<?php echo esc_attr__('OR = match at least one selected item. AND = match all selected items.', 'default'); ?>">
                            <button type="button" class="is-active" data-hw-tag-match="any"><?php echo esc_html__('OR', 'default'); ?></button>
                            <button type="button" data-hw-tag-match="all"><?php echo esc_html__('AND', 'default'); ?></button>
                        </div>
                        <input type="search" class="hw-explore-tags-search" data-hw-tags-search placeholder="<?php echo esc_attr__('Search tags…', 'default'); ?>">
                        <button type="button" class="hw-explore-tags-btn" data-hw-clear-tags><?php echo esc_html__('Clear all', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-modal__close" data-hw-close-tags aria-label="<?php echo esc_attr__('Close', 'default'); ?>">×</button>
                    </div>
                </header>
                <div class="hw-explore-tags-modal__body hw-explore-tags-modal__body--split">
                    <aside class="hw-explore-tags-nav">
                        <div class="hw-explore-tags-nav-head">
                            <strong data-hw-tags-count>0</strong>
                            <span><?php echo esc_html__('Tags Selected', 'default'); ?></span>
                        </div>
                        <p class="hw-explore-tags-nav-help"><?php echo esc_html__('Choose categories, then select tags on the right.', 'default'); ?></p>
                        <button type="button" class="hw-explore-tags-nav-item is-active" data-hw-tags-jump="all"><?php echo esc_html__('All Tags', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="trope"><?php echo esc_html__('Tropes', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="setting"><?php echo esc_html__('Setting', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="protagonist"><?php echo esc_html__('Protagonist', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="theme"><?php echo esc_html__('Themes', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="tone"><?php echo esc_html__('Tone / Mood', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="narrative_style"><?php echo esc_html__('Narrative Style', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="content_flag"><?php echo esc_html__('Content Flags', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-nav-item" data-hw-tags-jump="mechanic"><?php echo esc_html__('Story Systems', 'default'); ?></button>
                    </aside>
                    <div class="hw-explore-tags-main">
                        <section class="hw-explore-tags-section" data-hw-tags-section="trope"><h4><?php echo esc_html__('Tropes', 'default'); ?></h4><div data-hw-filter-group="trope"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="setting"><h4><?php echo esc_html__('Setting', 'default'); ?></h4><div data-hw-filter-group="setting"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="protagonist"><h4><?php echo esc_html__('Protagonist', 'default'); ?></h4><div data-hw-filter-group="protagonist"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="theme"><h4><?php echo esc_html__('Themes', 'default'); ?></h4><div data-hw-filter-group="theme"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="tone"><h4><?php echo esc_html__('Tone / Mood', 'default'); ?></h4><div data-hw-filter-group="tone"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="narrative_style"><h4><?php echo esc_html__('Narrative Style', 'default'); ?></h4><div data-hw-filter-group="narrative_style"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="content_flag"><h4><?php echo esc_html__('Content Flags', 'default'); ?></h4><div data-hw-filter-group="content_flag"></div></section>
                        <section class="hw-explore-tags-section" data-hw-tags-section="mechanic"><h4><?php echo esc_html__('Story Systems', 'default'); ?></h4><div data-hw-filter-group="mechanic"></div></section>
                    </div>
                </div>
                <footer class="hw-explore-tags-modal__foot">
                    <div class="hw-explore-tags-selected" data-hw-tags-selected></div>
                    <div class="hw-explore-tags-footer-actions">
                        <button type="button" class="hw-explore-tags-btn" data-hw-close-tags><?php echo esc_html__('Cancel', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-btn hw-explore-tags-btn--primary" data-hw-apply-tags><?php echo esc_html__('Apply Tags', 'default'); ?></button>
                    </div>
                </footer>
            </div>
        </div>
        <div class="hw-explore-tags-modal hw-explore-tags-modal--genre" data-hw-genres-modal hidden>
            <div class="hw-explore-tags-modal__backdrop" data-hw-close-genres></div>
            <div class="hw-explore-tags-modal__panel" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__('Select Genres', 'default'); ?>">
                <header class="hw-explore-tags-modal__head">
                    <div>
                        <h3><?php echo esc_html__('Select Genres', 'default'); ?></h3>
                        <p class="hw-explore-tags-subtitle"><?php echo esc_html__('Pick one or more genres to shape your explore feed.', 'default'); ?></p>
                    </div>
                    <div class="hw-explore-tags-modal__head-actions">
                        <div class="hw-explore-match-toggle" role="group" aria-label="<?php echo esc_attr__('Genre match mode', 'default'); ?>" title="<?php echo esc_attr__('OR = match at least one selected item. AND = match all selected items.', 'default'); ?>">
                            <button type="button" class="is-active" data-hw-genre-match="any"><?php echo esc_html__('OR', 'default'); ?></button>
                            <button type="button" data-hw-genre-match="all"><?php echo esc_html__('AND', 'default'); ?></button>
                        </div>
                        <input type="search" class="hw-explore-tags-search" data-hw-genres-search placeholder="<?php echo esc_attr__('Search genres…', 'default'); ?>">
                        <button type="button" class="hw-explore-tags-btn" data-hw-clear-genres><?php echo esc_html__('Clear all', 'default'); ?></button>
                        <button type="button" class="hw-explore-tags-modal__close" data-hw-close-genres aria-label="<?php echo esc_attr__('Close', 'default'); ?>">×</button>
                    </div>
                </header>
                <div class="hw-explore-tags-modal__body">
                    <details open><summary><?php echo esc_html__('Genres', 'default'); ?></summary><div data-hw-filter-group="genre"></div></details>
                </div>
                <footer class="hw-explore-tags-modal__foot">
                    <div class="hw-explore-tags-selected" data-hw-genres-selected></div>
                    <button type="button" class="hw-explore-tags-btn hw-explore-tags-btn--primary" data-hw-apply-genres><?php echo esc_html__('Apply Genres', 'default'); ?></button>
                </footer>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('hearthwrite_explore', 'hw_explore_shortcode');

function hw_home_add_cron_intervals($schedules) {
    if (!isset($schedules['fifteen_minutes'])) {
        $schedules['fifteen_minutes'] = [
            'interval' => 15 * MINUTE_IN_SECONDS,
            'display' => 'Every 15 Minutes',
        ];
    }
    return $schedules;
}
add_filter('cron_schedules', 'hw_home_add_cron_intervals', 1);

function hw_home_schedule_snapshot_rebuild() {
    if (!wp_next_scheduled(HW_HOME_SNAPSHOT_CRON_HOOK)) {
        wp_schedule_event(time() + 60, 'fifteen_minutes', HW_HOME_SNAPSHOT_CRON_HOOK);
    }
}
add_action('init', 'hw_home_schedule_snapshot_rebuild', 20);

function hw_collections_schedule_snapshot_rebuild() {
    if (!wp_next_scheduled(HW_COLLECTIONS_SNAPSHOT_CRON_HOOK)) {
        wp_schedule_event(time() + 120, 'fifteen_minutes', HW_COLLECTIONS_SNAPSHOT_CRON_HOOK);
    }
}
add_action('init', 'hw_collections_schedule_snapshot_rebuild', 20);

function hw_home_cron_rebuild_snapshot() {
    hw_home_build_snapshot_v1(false);
}
add_action(HW_HOME_SNAPSHOT_CRON_HOOK, 'hw_home_cron_rebuild_snapshot');

function hw_home_admin_rebuild_snapshot() {
    if (!current_user_can('manage_options')) wp_die('Forbidden');
    check_admin_referer('hw_home_rebuild_snapshot');
    $snapshot = hw_home_build_snapshot_v1(true);
    set_transient('hw_home_last_rebuild_result', $snapshot, 10 * MINUTE_IN_SECONDS);
    $redirect = wp_get_referer();
    if (!$redirect) $redirect = admin_url();
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_hw_home_rebuild_snapshot', 'hw_home_admin_rebuild_snapshot');

/* ============================================================
   HOMEPAGE SHORTCODE (SNAPSHOT-DRIVEN)
============================================================ */

/**
 * True when the main singular template contains [hearthwrite_homepage] — used for full-bleed body styles only.
 */
function hw_homepage_is_bleed_page() {
    static $cached = null;
    if ($cached !== null) return $cached;
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        $cached = false;
        return $cached;
    }
    if ((bool) apply_filters('hw_homepage_force_bleed', false)) {
        $cached = true;
        return $cached;
    }
    if (!is_singular()) {
        $cached = false;
        return $cached;
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post) {
        $cached = false;
        return $cached;
    }
    $cached = has_shortcode((string) $post->post_content, 'hearthwrite_homepage');
    return $cached;
}

function hw_homepage_body_class_bleed($classes) {
    if (hw_homepage_is_bleed_page()) {
        $classes[] = 'hw-homepage-bleed';
        if (function_exists('hw_homepage_parchment_light_enabled') && hw_homepage_parchment_light_enabled()) {
            $classes[] = 'hw-homepage-parchment-light';
        } elseif (hw_homepage_hearth_wash_enabled()) {
            $classes[] = 'hw-hearth-wash-home';
        } elseif (function_exists('hw_homepage_hearth_flanks_enabled') && hw_homepage_hearth_flanks_enabled()) {
            $classes[] = 'hw-hearth-flanks-home';
        }
    }
    return $classes;
}
add_filter('body_class', 'hw_homepage_body_class_bleed');
add_action('wp', static function () {
    hw_homepage_is_bleed_page();
}, 0);

/**
 * Homepage parchment-light (cream canvas + orange-brown accents) — on by default.
 * Locked visual direction: CSS + geometric chrome only (no Recraft / AI hero plates).
 * Off: define HW_HOME_PARCHMENT_LIGHT as false, or:
 *   add_filter( 'hw_homepage_parchment_light_enabled', '__return_false' );
 */
function hw_homepage_parchment_light_enabled() {
    if (defined('HW_HOME_PARCHMENT_LIGHT')) {
        return (bool) HW_HOME_PARCHMENT_LIGHT;
    }
    return (bool) apply_filters('hw_homepage_parchment_light_enabled', true);
}

/**
 * Homepage D2 Quiet hearth flanks (AI atmosphere plate) — OFF by default.
 * Hard rule: decorative AI art disabled; parchment-light uses CSS canvas only.
 * Legacy opt-in only when HW_DECORATIVE_AI_ART is true AND:
 *   define HW_HOME_HEARTH_FLANKS as true, or add_filter( 'hw_homepage_hearth_flanks_enabled', '__return_true' );
 */
function hw_homepage_hearth_flanks_enabled() {
    if (function_exists('kchw_hw_decorative_ai_art_enabled') && !kchw_hw_decorative_ai_art_enabled()) {
        return false;
    }
    if (function_exists('hw_homepage_parchment_light_enabled') && hw_homepage_parchment_light_enabled()) {
        return false;
    }
    if (defined('HW_HOME_HEARTH_FLANKS')) {
        return (bool) HW_HOME_HEARTH_FLANKS;
    }
    return (bool) apply_filters('hw_homepage_hearth_flanks_enabled', false);
}

/**
 * Asset URLs for D2 Quiet full-bleed room atmosphere.
 * Returns empty while decorative AI art is disabled.
 *
 * @return array{atmosphere:string}
 */
function hw_homepage_hearth_flanks_urls() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $cached = ['atmosphere' => ''];
    if (function_exists('kchw_hw_decorative_ai_art_enabled') && !kchw_hw_decorative_ai_art_enabled()) {
        return $cached;
    }
    if (!function_exists('get_stylesheet_directory') || !function_exists('get_stylesheet_directory_uri')) {
        return $cached;
    }
    $dir = trailingslashit(get_stylesheet_directory());
    $uri = trailingslashit(get_stylesheet_directory_uri());
    $candidates = [
        'assets/backgrounds/hw-hearth-quiet-atmosphere.png',
        'assets/backgrounds/hw-hearth-quiet-atmosphere-alt.png',
    ];
    foreach ($candidates as $rel) {
        if (!is_readable($dir . $rel)) {
            continue;
        }
        $ver = (string) filemtime($dir . $rel);
        $cached['atmosphere'] = $uri . $rel . '?v=' . rawurlencode($ver);
        break;
    }
    return $cached;
}

/**
 * Homepage Hearth Wash atmosphere experiment — OFF (decorative AI art).
 * Skipped when parchment-light is enabled or HW_DECORATIVE_AI_ART is false.
 * Legacy: define HW_HOME_HEARTH_WASH as true only with decorative AI opt-in.
 */
function hw_homepage_hearth_wash_enabled() {
    if (function_exists('kchw_hw_decorative_ai_art_enabled') && !kchw_hw_decorative_ai_art_enabled()) {
        return false;
    }
    if (function_exists('hw_homepage_parchment_light_enabled') && hw_homepage_parchment_light_enabled()) {
        return false;
    }
    if (defined('HW_HOME_HEARTH_WASH')) {
        return (bool) HW_HOME_HEARTH_WASH;
    }
    return (bool) apply_filters('hw_homepage_hearth_wash_enabled', false);
}

/**
 * Resolved atmosphere + grain URLs for homepage wash layers (empty if missing / AI off).
 *
 * @return array{atmosphere:string,grain:string}
 */
function hw_homepage_hearth_wash_urls() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    if (function_exists('kchw_hw_decorative_ai_art_enabled') && !kchw_hw_decorative_ai_art_enabled()) {
        $cached = ['atmosphere' => '', 'grain' => ''];
        return $cached;
    }
    $base = trailingslashit(get_stylesheet_directory());
    $uri_base = trailingslashit(get_stylesheet_directory_uri());
    $pick = static function (array $rels) use ($base, $uri_base) {
        foreach ($rels as $rel) {
            $rel = ltrim((string) $rel, '/');
            $path = $base . $rel;
            if (!is_readable($path)) {
                continue;
            }
            return $uri_base . $rel . '?v=' . rawurlencode((string) filemtime($path));
        }
        return '';
    };
    $cached = [
        'atmosphere' => $pick([
            'assets/backgrounds/hw-hearth-wash-hero-v15.png',
            'assets/backgrounds/hw-hearth-wash-hero-v14.png',
            'assets/backgrounds/hw-home-atmosphere-watercolor-v13b-ember-a.webp',
            'assets/backgrounds/hw-home-atmosphere-watercolor-v12-wide.png',
        ]),
        'grain' => $pick([
            'assets/backgrounds/hw-home-watercolor-grain-ember-v13c.webp',
        ]),
    ];
    return $cached;
}

function hw_homepage_enqueue_assets() {
    static $loaded = false;
    if ($loaded) return;
    if (wp_style_is('kchw-hw-homepage', 'enqueued')) {
        $loaded = true;
        return;
    }
    $loaded = true;
    $css_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'CSS' . DIRECTORY_SEPARATOR;
    $css_file = $css_dir . 'HearthWriteHomepage.css';
    $style_ver = file_exists($css_file) ? (string) filemtime($css_file) : HW_CORE_VERSION;
    wp_register_style('hw-homepage-style', false, [], $style_ver);
    wp_enqueue_style('hw-homepage-style');
    if (file_exists($css_file)) {
        $css = file_get_contents($css_file);
        if (is_string($css) && $css !== '') {
            wp_add_inline_style('hw-homepage-style', $css);
        }
    }
    if (function_exists('hw_homepage_parchment_light_enabled') && hw_homepage_parchment_light_enabled()) {
        $pl_file = $css_dir . 'HearthWriteHomepageParchmentLight.css';
        if (file_exists($pl_file)) {
            $pl_css = file_get_contents($pl_file);
            if (is_string($pl_css) && $pl_css !== '') {
                wp_add_inline_style('hw-homepage-style', $pl_css);
            }
        }
    }
}

function hw_home_get_story_card_data($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0 || get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') return null;
    $author_id = (int) get_post_field('post_author', $story_id);
    $terms = get_the_terms($story_id, 'genre');
    $genre = (!empty($terms) && !is_wp_error($terms) && !empty($terms[0]->name)) ? (string) $terms[0]->name : 'Fantasy';
    $cover = '';
    if (function_exists('hw_ad_resolve_story_cover')) {
        $resolved = hw_ad_resolve_story_cover($story_id);
        $cover = (string) ($resolved['url'] ?? '');
    }
    if ($cover === '') {
        $cover = (string) (get_the_post_thumbnail_url($story_id, 'large') ?: get_the_post_thumbnail_url($story_id, 'medium_large') ?: '');
    }
    // Remote placeholder hosts are not real covers — use geometric fallback in UI.
    if ($cover !== '' && preg_match('#(via\\.placeholder\\.com|placehold\\.co|placekitten\\.com|picsum\\.photos)#i', $cover)) {
        $cover = '';
    }
    $has_cover = $cover !== '';
    $title = (string) get_the_title($story_id);
    $initials = '';
    if (function_exists('hw_library_story_initials')) {
        $initials = (string) hw_library_story_initials($title);
    } else {
        $parts = preg_split('/\s+/', trim($title)) ?: [];
        $initials = strtoupper(substr((string) ($parts[0] ?? 'H'), 0, 1) . substr((string) ($parts[1] ?? 'W'), 0, 1));
    }
    return [
        'id' => $story_id,
        'title' => $title,
        'url' => (string) get_permalink($story_id),
        'cover' => $cover,
        'has_cover' => $has_cover,
        'initials' => $initials,
        'author' => $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : 'Hearthwrite Author',
        'genre' => $genre,
        'rating' => (float) get_post_meta($story_id, 'rating_weighted', true),
        'readers' => (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true),
        'views' => function_exists('hw_get_int_meta') ? (int) hw_get_int_meta($story_id, 'total_views') : max(0, (int) get_post_meta($story_id, 'total_views', true)),
        'excerpt' => has_excerpt($story_id)
            ? (string) get_the_excerpt($story_id)
            : (string) wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $story_id)), 24),
    ];
}

function hw_home_hydrate_snapshot_ids($ids, $limit = 6) {
    $ids = array_values(array_filter(array_map('absint', (array) $ids)));
    if ($limit > 0) $ids = array_slice($ids, 0, $limit);
    if (!empty($ids)) {
        update_postmeta_cache($ids);
        update_object_term_cache($ids, 'story');
    }
    $rows = [];
    foreach ($ids as $id) {
        $row = hw_home_get_story_card_data($id);
        if ($row) $rows[] = $row;
    }
    return $rows;
}

function hw_home_format_relative_ago($timestamp) {
    $ts = (int) $timestamp;
    if ($ts <= 0) {
        return '';
    }
    $now = (int) current_time('timestamp');
    if ($now < $ts) {
        $now = $ts;
    }
    $delta = $now - $ts;
    if ($delta < 60) {
        return __('just now', 'default');
    }
    return sprintf(
        /* translators: %s: human time difference, e.g. "3 hours" */
        __('%s ago', 'default'),
        human_time_diff($ts, $now)
    );
}

function hw_home_explore_url($sort = '', $genre = '') {
    $base = function_exists('hw_get_page_url_by_path')
        ? hw_get_page_url_by_path('explore', '/explore/')
        : home_url('/explore/');
    $args = [];
    $sort = sanitize_key((string) $sort);
    $genre = sanitize_title((string) $genre);
    if ($sort !== '') {
        $args['sort_by'] = $sort;
    }
    if ($genre !== '') {
        $args['genre'] = $genre;
    }
    return empty($args) ? $base : add_query_arg($args, $base);
}

function hw_home_rankings_url($category = '') {
    $base = function_exists('hw_get_page_url_by_path')
        ? hw_get_page_url_by_path('rankings', '/rankings/')
        : home_url('/rankings/');
    $category = sanitize_key((string) $category);
    $valid = ['momentum', 'popular', 'consistency', 'hidden_gem', 'bingeable', 'acclaim'];
    if ($category !== '' && in_array($category, $valid, true)) {
        return add_query_arg('hw_rank', $category, $base);
    }
    return $base;
}

/**
 * Prefix IDs from collections snapshot, falling back to the homepage option.
 *
 * @param list<string> $keys
 * @return list<int>
 */
function hw_home_discovery_pool_ids(array $keys, $per_key = 8) {
    $per_key = max(1, min(16, (int) $per_key));
    $collections = function_exists('hw_collections_get_snapshot') ? hw_collections_get_snapshot() : [];
    $home = hw_home_get_snapshot();
    $out = [];
    $seen = [];
    foreach ($keys as $key) {
        $key = sanitize_key((string) $key);
        if ($key === '') {
            continue;
        }
        $ids = (array) ($collections[$key] ?? []);
        if (empty($ids)) {
            $ids = (array) ($home[$key] ?? []);
        }
        $taken = 0;
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $id;
            $taken++;
            if ($taken >= $per_key) {
                break;
            }
        }
    }
    return $out;
}

/**
 * Stories this reader already follows, favorites, or has progress on.
 *
 * @return list<int>
 */
function hw_home_reader_affinity_story_ids($limit = 16) {
    $limit = max(1, min(40, (int) $limit));
    if (!function_exists('hw_current_user_or_guest_key')) {
        return [];
    }
    $reader_key = sanitize_text_field((string) hw_current_user_or_guest_key());
    if ($reader_key === '') {
        return [];
    }
    static $memo = [];
    if (!isset($memo[$reader_key])) {
        global $wpdb;
        $table = hw_table_name('hw_reader_interactions');
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT story_id FROM {$table}
             WHERE reader_key=%s AND interaction_type IN ('follow','chapter_progress','favorite')
             ORDER BY updated_at DESC LIMIT 40",
            $reader_key
        ));
        $memo[$reader_key] = array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
    }
    return array_slice($memo[$reader_key], 0, $limit);
}

/**
 * Top genres from affinity stories. Empty when the reader has no genre signal.
 *
 * @return list<array{slug:string,name:string,count:int}>
 */
function hw_home_reader_affinity_genres($limit = 3) {
    $limit = max(1, min(6, (int) $limit));
    $ids = hw_home_reader_affinity_story_ids(16);
    if (empty($ids) || !taxonomy_exists('genre')) {
        return [];
    }
    $counts = [];
    foreach ($ids as $sid) {
        $terms = get_the_terms($sid, 'genre');
        if (empty($terms) || is_wp_error($terms)) {
            continue;
        }
        foreach ($terms as $term) {
            if (!$term instanceof WP_Term || $term->slug === '') {
                continue;
            }
            $slug = (string) $term->slug;
            if (!isset($counts[$slug])) {
                $counts[$slug] = [
                    'slug' => $slug,
                    'name' => (string) $term->name,
                    'count' => 0,
                ];
            }
            $counts[$slug]['count']++;
        }
    }
    if (empty($counts)) {
        return [];
    }
    usort($counts, static function ($a, $b) {
        return (int) $b['count'] <=> (int) $a['count'];
    });
    return array_slice(array_values($counts), 0, $limit);
}

/**
 * One returning-reader score rail: personalized reorder when genres exist,
 * otherwise Consistency (public replacement for Rising). IDs stay global.
 *
 * @param list<int> $exclude_ids
 * @return array{mode:string,genre:string,genre_slug:string,stories:list<array<string,mixed>>}
 */
function hw_home_pick_score_rail(array $exclude_ids, $limit = 6) {
    $limit = max(2, min(8, (int) $limit));
    $exclude = [];
    foreach ($exclude_ids as $id) {
        $id = absint($id);
        if ($id > 0) {
            $exclude[$id] = true;
        }
    }
    foreach (hw_home_reader_affinity_story_ids(20) as $id) {
        $exclude[$id] = true;
    }

    $empty = [
        'mode' => '',
        'genre' => '',
        'genre_slug' => '',
        'stories' => [],
    ];

    $filter_pool = static function (array $ids) use ($exclude) {
        $out = [];
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id > 0 && !isset($exclude[$id])) {
                $out[] = $id;
            }
        }
        return $out;
    };

    $genres = hw_home_reader_affinity_genres(3);
    $top = $genres[0] ?? null;
    if (is_array($top) && ($top['slug'] ?? '') !== '') {
        $slugs = [];
        foreach ($genres as $g) {
            if (!empty($g['slug'])) {
                $slugs[] = (string) $g['slug'];
            }
        }
        $candidates = $filter_pool(hw_home_discovery_pool_ids([
            'consistently_updated_ids',
            'bingeable_ids',
            'new_noteworthy_ids',
            'hidden_gem_ids',
        ], 8));
        $matched = [];
        $rest = [];
        foreach ($candidates as $id) {
            $terms = get_the_terms($id, 'genre');
            $story_slugs = [];
            if (!empty($terms) && !is_wp_error($terms)) {
                foreach ($terms as $term) {
                    if ($term instanceof WP_Term && $term->slug !== '') {
                        $story_slugs[] = (string) $term->slug;
                    }
                }
            }
            $hits = count(array_intersect($slugs, $story_slugs));
            if ($hits > 0) {
                $matched[] = ['id' => $id, 'hits' => $hits];
            } else {
                $rest[] = $id;
            }
        }
        usort($matched, static function ($a, $b) {
            return (int) $b['hits'] <=> (int) $a['hits'];
        });
        $ordered = array_merge(array_column($matched, 'id'), $rest);
        $stories = hw_home_hydrate_snapshot_ids($ordered, $limit);
        if (count($matched) >= 2 && count($stories) >= 2) {
            return [
                'mode' => 'for_you',
                'genre' => (string) $top['name'],
                'genre_slug' => (string) $top['slug'],
                'stories' => $stories,
            ];
        }
    }

    $cons = $filter_pool(hw_home_discovery_pool_ids([
        'consistently_updated_ids',
        'bingeable_ids',
        'new_noteworthy_ids',
    ], 8));
    if (count($cons) < 2) {
        $affinity_only = [];
        foreach (hw_home_reader_affinity_story_ids(20) as $id) {
            $affinity_only[$id] = true;
        }
        foreach (hw_home_discovery_pool_ids([
            'consistently_updated_ids',
            'bingeable_ids',
            'new_noteworthy_ids',
        ], 8) as $id) {
            $id = absint($id);
            if ($id > 0 && !isset($affinity_only[$id]) && !in_array($id, $cons, true)) {
                $cons[] = $id;
            }
        }
    }
    $stories = hw_home_hydrate_snapshot_ids($cons, $limit);
    if (empty($stories)) {
        return $empty;
    }
    return [
        'mode' => 'consistency',
        'genre' => '',
        'genre_slug' => '',
        'stories' => $stories,
    ];
}

function hw_home_register_url() {
    if (function_exists('hw_global_nav_urls')) {
        $urls = hw_global_nav_urls();
        if (!empty($urls['register'])) {
            return (string) $urls['register'];
        }
    }
    return function_exists('wp_registration_url') ? wp_registration_url() : wp_login_url();
}

/**
 * Pick up to $limit already-hydrated story cards for the guest Start here slot.
 *
 * @param array<int,array<int,array<string,mixed>>> $pools
 * @param array<string,mixed>|null                  $featured
 * @return array<int,array<string,mixed>>
 */
function hw_home_pick_start_here_stories(array $pools, $featured = null, $limit = 3) {
    $limit = max(1, (int) $limit);
    $out = [];
    $seen = [];
    $push = static function ($story) use (&$out, &$seen, $limit) {
        if (count($out) >= $limit || !is_array($story)) {
            return;
        }
        if (!empty($story['_hw_placeholder']) || !empty($story['_hw_update_placeholder'])) {
            return;
        }
        $id = (int) ($story['id'] ?? 0);
        if ($id <= 0 || isset($seen[$id])) {
            return;
        }
        if ((string) ($story['cover'] ?? '') === '' || (string) ($story['url'] ?? '') === '') {
            return;
        }
        $seen[$id] = true;
        $out[] = $story;
    };
    if (is_array($featured)) {
        $push($featured);
    }
    foreach ($pools as $pool) {
        foreach ((array) $pool as $story) {
            $push($story);
            if (count($out) >= $limit) {
                return $out;
            }
        }
    }
    return $out;
}

function hw_home_reader_followed_story_ids($limit = 20) {
    $limit = max(1, min(40, (int) $limit));
    if (!function_exists('hw_current_user_or_guest_key')) {
        return [];
    }
    $reader_key = sanitize_text_field((string) hw_current_user_or_guest_key());
    if ($reader_key === '') {
        return [];
    }
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT story_id FROM {$table} WHERE reader_key=%s AND interaction_type='follow' ORDER BY updated_at DESC LIMIT %d",
        $reader_key,
        $limit
    ));
    return array_values(array_filter(array_map('absint', (array) $ids)));
}

function hw_home_story_update_ts($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return 0;
    }
    $last_meta = (string) get_post_meta($story_id, 'last_updated', true);
    $last_ts = $last_meta !== '' ? (int) strtotime($last_meta) : 0;
    $mod_ts = (int) get_post_modified_time('U', true, $story_id);
    $chapter = hw_home_get_latest_published_chapter_row($story_id);
    $ch_ts = $chapter ? (int) ($chapter['ts'] ?? 0) : 0;
    return max($last_ts, $ch_ts, $mod_ts);
}

/**
 * Followed stories ordered by latest chapter / update. Empty when the reader follows nothing.
 *
 * @return array<int,array<string,mixed>>
 */
function hw_home_get_followed_update_stories($limit = 5) {
    $limit = max(1, (int) $limit);
    $ids = hw_home_reader_followed_story_ids(20);
    if (empty($ids)) {
        return [];
    }
    $stories = hw_home_hydrate_snapshot_ids($ids, 20);
    usort($stories, static function ($a, $b) {
        $tb = hw_home_story_update_ts((int) ($b['id'] ?? 0));
        $ta = hw_home_story_update_ts((int) ($a['id'] ?? 0));
        return $tb <=> $ta;
    });
    return array_slice(array_values($stories), 0, $limit);
}

function hw_home_get_mood_genres($limit = 6) {
    $limit = max(1, min(8, (int) $limit));
    if (!taxonomy_exists('genre')) {
        return [];
    }
    $terms = get_terms([
        'taxonomy' => 'genre',
        'hide_empty' => true,
        'number' => $limit,
        'orderby' => 'count',
        'order' => 'DESC',
    ]);
    if (empty($terms) || is_wp_error($terms)) {
        return [];
    }
    $out = [];
    foreach ($terms as $term) {
        if (!$term instanceof WP_Term || $term->slug === '') {
            continue;
        }
        $out[] = [
            'name' => (string) $term->name,
            'slug' => (string) $term->slug,
            'url' => hw_home_explore_url('', (string) $term->slug),
        ];
    }
    return $out;
}

/**
 * Three first-session picks from existing snapshot families (no new ranking queries).
 *
 * @return array<int,array<string,mixed>>
 */
function hw_home_pick_start_tonight_stories(array $hidden_gems, $featured, array $trending, array $recent) {
    $collections = function_exists('hw_collections_get_snapshot') ? hw_collections_get_snapshot() : [];
    $consistency = hw_home_hydrate_snapshot_ids((array) ($collections['consistently_updated_ids'] ?? []), 4);
    $newnw = hw_home_hydrate_snapshot_ids((array) ($collections['new_noteworthy_ids'] ?? []), 4);
    $binge = hw_home_hydrate_snapshot_ids((array) ($collections['bingeable_ids'] ?? []), 4);
    $slots = [
        ['label' => __('Hidden Gem', 'default'), 'pool' => $hidden_gems],
        ['label' => __('Consistency', 'default'), 'pool' => $consistency],
        ['label' => __('Bingeable', 'default'), 'pool' => $binge],
    ];
    $seen = [];
    $out = [];
    $take = static function ($pool) use (&$seen) {
        foreach ((array) $pool as $story) {
            if (!is_array($story) || !empty($story['_hw_placeholder'])) {
                continue;
            }
            $id = (int) ($story['id'] ?? 0);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            if ((string) ($story['cover'] ?? '') === '' || (string) ($story['url'] ?? '') === '') {
                continue;
            }
            $seen[$id] = true;
            return $story;
        }
        return null;
    };
    foreach ($slots as $slot) {
        $story = $take($slot['pool']);
        $label = (string) $slot['label'];
        if (!$story && $slot['label'] === __('Consistency', 'default')) {
            $story = $take($newnw);
            $label = __('New & noteworthy', 'default');
        }
        if (!$story) {
            continue;
        }
        $story['_hw_tonight_label'] = $label;
        $out[] = $story;
    }
    foreach ([$featured, $trending, $recent] as $fallback_pool) {
        if (count($out) >= 3) {
            break;
        }
        $pool = is_array($fallback_pool) && isset($fallback_pool['id']) ? [$fallback_pool] : (array) $fallback_pool;
        $story = $take($pool);
        if ($story) {
            $story['_hw_tonight_label'] = __('Start tonight', 'default');
            $out[] = $story;
        }
    }
    return array_slice($out, 0, 3);
}

/**
 * Reader streak week row for homepage parchment-light streak bar.
 * Uses hw_reader_streak_days; fills Mon–Sun ending at today when streak > 0.
 *
 * @return array{days:int,week:array<int,array{label:string,filled:bool,is_today:bool}>,cta_url:string}
 */
function hw_home_get_streak_bar_data() {
    $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
    $streak = 0;
    if ($uid > 0) {
        $streak = max(0, (int) get_user_meta($uid, 'hw_reader_streak_days', true));
    }
    $labels = [
        1 => __('Mon', 'default'),
        2 => __('Tue', 'default'),
        3 => __('Wed', 'default'),
        4 => __('Thu', 'default'),
        5 => __('Fri', 'default'),
        6 => __('Sat', 'default'),
        7 => __('Sun', 'default'),
    ];
    $today_n = (int) current_time('N');
    if ($today_n < 1 || $today_n > 7) {
        $today_n = 1;
    }
    $week = [];
    for ($i = 1; $i <= 7; $i++) {
        $offset = $today_n - $i;
        $filled = $streak > 0 && $offset >= 0 && $offset < $streak;
        $week[] = [
            'label' => (string) ($labels[$i] ?? ''),
            'filled' => $filled,
            'is_today' => $i === $today_n,
        ];
    }
    $cta_url = home_url('/library/');
    if ($cta_url === '' || $cta_url === home_url('/')) {
        $cta_url = home_url('/');
    }
    return [
        'days' => $streak,
        'week' => $week,
        'cta_url' => $cta_url,
        'logged_in' => $uid > 0,
    ];
}

/**
 * Continue-reading face-out books for parchment-light mid-row (covers face the reader).
 * Not the bottom spine-out display.
 *
 * @return list<array<string,mixed>>
 */
function hw_home_get_continue_shelf_books($limit = 5) {
    $limit = max(1, min(8, (int) $limit));
    $out = [];
    $seen = [];
    $reader_key = function_exists('hw_current_user_or_guest_key')
        ? sanitize_text_field((string) hw_current_user_or_guest_key())
        : '';
    if ($reader_key !== '' && function_exists('hw_library_continue_items')) {
        foreach (hw_library_continue_items($reader_key, $limit) as $item) {
            $sid = (int) ($item['story_id'] ?? 0);
            if ($sid <= 0 || isset($seen[$sid])) {
                continue;
            }
            $card = hw_home_get_story_card_data($sid);
            if (!$card) {
                continue;
            }
            $seen[$sid] = true;
            $progress = 0;
            $chapter = '';
            if (function_exists('hw_library_progress_meta')) {
                $pm = hw_library_progress_meta($sid);
                $progress = max(0, min(100, (int) ($pm['progress_pct'] ?? 0)));
                $chapter = (string) ($pm['chapter_label'] ?? '');
            }
            if ($chapter === '') {
                if (function_exists('hw_get_last_read_chapter_id')) {
                    $cid = (int) hw_get_last_read_chapter_id($sid);
                    if ($cid > 0) {
                        $chapter = (string) get_the_title($cid);
                    }
                }
            }
            if ($chapter === '') {
                $latest = hw_home_get_latest_published_chapter_row($sid);
                $chapter = $latest ? (string) ($latest['display'] ?? $latest['title'] ?? '') : '';
            }
            $card['url'] = (string) ($item['url'] ?? $card['url']);
            $card['last_chapter'] = $chapter;
            $card['progress'] = $progress;
            $out[] = $card;
            if (count($out) >= $limit) {
                return $out;
            }
        }
    }
    $seed = hw_home_get_continue_reading_card();
    if (is_array($seed) && !empty($seed['id']) && !isset($seen[(int) $seed['id']])) {
        $seen[(int) $seed['id']] = true;
        $out[] = [
            'id' => (int) $seed['id'],
            'title' => (string) ($seed['title'] ?? ''),
            'url' => (string) ($seed['url'] ?? ''),
            'cover' => (string) ($seed['cover'] ?? ''),
            'has_cover' => !empty($seed['cover']) && !preg_match('#(via\\.placeholder\\.com|placehold\\.co)#i', (string) ($seed['cover'] ?? '')),
            'initials' => '',
            'author' => (string) ($seed['author'] ?? ''),
            'last_chapter' => (string) ($seed['last_chapter'] ?? ''),
            'progress' => max(0, min(100, (int) ($seed['progress'] ?? 0))),
        ];
    }
    foreach (array_merge(
        [(int) hw_home_get_featured_story_id()],
        array_map('absint', (array) hw_home_get_snapshot_section_ids('recent_ids')),
        array_map('absint', (array) hw_home_get_snapshot_section_ids('trending_ids'))
    ) as $sid) {
        if ($sid <= 0 || isset($seen[$sid]) || count($out) >= $limit) {
            continue;
        }
        $card = hw_home_get_story_card_data($sid);
        if (!$card) {
            continue;
        }
        $seen[$sid] = true;
        $card['last_chapter'] = '';
        $card['progress'] = 0;
        $latest = hw_home_get_latest_published_chapter_row($sid);
        if ($latest) {
            $card['last_chapter'] = (string) ($latest['display'] ?? $latest['title'] ?? '');
        }
        $out[] = $card;
    }
    return array_slice($out, 0, $limit);
}

/**
 * Bottom-of-homepage spine-out shelf: stories with spines facing the viewer.
 * Prefer popular → trending → recent from the snapshot (real catalog, no invented rows).
 *
 * @return list<array<string,mixed>>
 */
function hw_home_get_spine_display_books($limit = 14) {
    $limit = max(4, min(24, (int) $limit));
    $out = [];
    $seen = [];
    $pools = [
        array_map('absint', (array) hw_home_get_snapshot_section_ids('popular_ids')),
        array_map('absint', (array) hw_home_get_snapshot_section_ids('trending_ids')),
        array_map('absint', (array) hw_home_get_snapshot_section_ids('recent_ids')),
        array_map('absint', (array) hw_home_get_snapshot_section_ids('hidden_gem_ids')),
        [(int) hw_home_get_featured_story_id()],
    ];
    foreach ($pools as $pool) {
        foreach ($pool as $sid) {
            $sid = (int) $sid;
            if ($sid <= 0 || isset($seen[$sid])) {
                continue;
            }
            $card = hw_home_get_story_card_data($sid);
            if (!$card) {
                continue;
            }
            $seen[$sid] = true;
            $title = (string) ($card['title'] ?? '');
            $hash = abs(crc32(strtolower($title !== '' ? $title : ('story-' . $sid))));
            $card['spine_hue'] = $hash % 360;
            $card['spine_w'] = 28 + ($hash % 18);
            $card['spine_h'] = 148 + (($hash >> 3) % 44);
            $out[] = $card;
            if (count($out) >= $limit) {
                return $out;
            }
        }
    }
    return $out;
}

/**
 * Geometric cover face (spine stripe + initials) when a story has no upload.
 */
function hw_home_render_cover_media(array $story, $class = '') {
    $title = (string) ($story['title'] ?? '');
    $cover = (string) ($story['cover'] ?? '');
    $has_cover = !empty($story['has_cover']) && $cover !== '';
    if (!$has_cover && $cover !== '' && !preg_match('#(via\\.placeholder\\.com|placehold\\.co|placekitten\\.com|picsum\\.photos)#i', $cover)) {
        $has_cover = true;
    }
    $initials = (string) ($story['initials'] ?? '');
    if ($initials === '' && $title !== '') {
        $parts = preg_split('/\s+/', trim($title)) ?: [];
        $initials = strtoupper(substr((string) ($parts[0] ?? 'H'), 0, 1) . substr((string) ($parts[1] ?? 'W'), 0, 1));
    }
    $hue = abs(crc32(strtolower($title !== '' ? $title : 'hearth'))) % 360;
    if ($has_cover) {
        printf(
            '<img class="%1$s" src="%2$s" alt="%3$s" loading="lazy" decoding="async" width="480" height="720" />',
            esc_attr(trim('hw-home-cover-img ' . $class)),
            esc_url($cover),
            esc_attr($title)
        );
        return;
    }
    ?>
    <span class="hw-home-cover-face <?php echo esc_attr($class); ?>" style="--hw-home-face-hue:<?php echo esc_attr((string) $hue); ?>" aria-hidden="true">
        <span class="hw-home-cover-face__wash"></span>
        <span class="hw-home-cover-face__spine"></span>
        <span class="hw-home-cover-face__initials"><?php echo esc_html($initials !== '' ? $initials : 'HW'); ?></span>
    </span>
    <?php
}

/**
 * Mid-row continue book — face-out cover (north-star Continue Reading), not spine-out.
 *
 * @param array<string,mixed> $book
 */
function hw_home_render_continue_face_book(array $book) {
    $title = (string) ($book['title'] ?? __('Story', 'default'));
    $url = (string) ($book['url'] ?? '#');
    $chapter = (string) ($book['last_chapter'] ?? '');
    $progress = max(0, min(100, (int) ($book['progress'] ?? 0)));
    ?>
    <article class="hw-home-continue-face">
        <a class="hw-home-continue-face__link" href="<?php echo esc_url($url); ?>" title="<?php echo esc_attr($title); ?>">
            <span class="hw-home-continue-face__cover">
                <?php hw_home_render_cover_media($book); ?>
            </span>
            <span class="hw-home-continue-face__meta">
                <span class="hw-home-continue-face__title"><?php echo esc_html($title); ?></span>
                <?php if ($chapter !== '') : ?>
                    <span class="hw-home-continue-face__chapter"><?php echo esc_html($chapter); ?><?php echo $progress > 0 ? ' · ' . esc_html((string) $progress) . '%' : ''; ?></span>
                <?php elseif ($progress > 0) : ?>
                    <span class="hw-home-continue-face__chapter"><?php echo esc_html((string) $progress); ?>%</span>
                <?php endif; ?>
            </span>
        </a>
    </article>
    <?php
}

/**
 * Bottom spine-out book — narrow spine facing the viewer (vertical title).
 *
 * @param array<string,mixed> $book
 */
function hw_home_render_spine_out_book(array $book) {
    $title = (string) ($book['title'] ?? __('Story', 'default'));
    $url = (string) ($book['url'] ?? '#');
    $hue = isset($book['spine_hue']) ? (int) $book['spine_hue'] : (abs(crc32(strtolower($title))) % 360);
    $w = isset($book['spine_w']) ? max(24, min(48, (int) $book['spine_w'])) : 34;
    $h = isset($book['spine_h']) ? max(130, min(200, (int) $book['spine_h'])) : 168;
    $short = $title;
    if (function_exists('mb_strlen') && mb_strlen($short) > 28) {
        $short = mb_substr($short, 0, 27) . '…';
    } elseif (strlen($short) > 28) {
        $short = substr($short, 0, 27) . '…';
    }
    ?>
    <article class="hw-home-spine-out" style="--hw-spine-hue:<?php echo esc_attr((string) $hue); ?>;--hw-spine-w:<?php echo esc_attr((string) $w); ?>px;--hw-spine-h:<?php echo esc_attr((string) $h); ?>px;">
        <a class="hw-home-spine-out__link" href="<?php echo esc_url($url); ?>" title="<?php echo esc_attr($title); ?>">
            <span class="hw-home-spine-out__body" aria-hidden="true">
                <span class="hw-home-spine-out__edge hw-home-spine-out__edge--left"></span>
                <span class="hw-home-spine-out__face">
                    <span class="hw-home-spine-out__band"></span>
                    <span class="hw-home-spine-out__title"><?php echo esc_html($short); ?></span>
                    <span class="hw-home-spine-out__band hw-home-spine-out__band--lower"></span>
                </span>
                <span class="hw-home-spine-out__edge hw-home-spine-out__edge--right"></span>
            </span>
            <span class="screen-reader-text"><?php echo esc_html($title); ?></span>
        </a>
    </article>
    <?php
}

/** @deprecated Alias — face-out continue book. */
function hw_home_render_spine_shelf_book(array $book) {
    hw_home_render_continue_face_book($book);
}

function hw_home_get_continue_reading_card() {
    global $wpdb;
    $story_id = 0;
    $continue_url = '';
    if (function_exists('hw_current_user_or_guest_key')) {
        $reader_key = sanitize_text_field((string) hw_current_user_or_guest_key());
        if ($reader_key !== '') {
            $table = hw_table_name('hw_reader_interactions');
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT story_id FROM {$table} WHERE reader_key=%s AND interaction_type='chapter_progress' ORDER BY updated_at DESC LIMIT 1",
                $reader_key
            ), ARRAY_A);
            $story_id = !empty($row['story_id']) ? (int) $row['story_id'] : 0;
        }
    }
    if ($story_id <= 0) $story_id = (int) hw_home_get_featured_story_id();
    if ($story_id <= 0) {
        $recent = hw_home_get_snapshot_section_ids('recent_ids');
        if (!empty($recent[0])) $story_id = (int) $recent[0];
    }
    if ($story_id <= 0) {
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'ids',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);
        $story_id = !empty($q->posts[0]) ? (int) $q->posts[0] : 0;
    }
    if ($story_id <= 0) return null;
    $story = hw_home_get_story_card_data($story_id);
    if (!$story) return null;
    if (function_exists('hw_get_continue_reading_url')) {
        $continue_url = (string) hw_get_continue_reading_url((int) $story['id']);
    }
    if ($continue_url === '') {
        $first_chapter = hw_home_get_first_published_chapter_row((int) $story['id']);
        $continue_url = $first_chapter ? (string) $first_chapter['url'] : (string) $story['url'];
    }
    $last_read_chapter_id = function_exists('hw_get_last_read_chapter_id') ? (int) hw_get_last_read_chapter_id((int) $story['id']) : 0;
    $last_chapter_title = '';
    $chapter_preview = '';
    $preview_chapter_id = 0;
    if ($last_read_chapter_id > 0 && get_post_status($last_read_chapter_id) === 'publish') {
        $last_chapter_title = (string) get_the_title($last_read_chapter_id);
        $preview_chapter_id = $last_read_chapter_id;
    } else {
        $latest = hw_home_get_latest_published_chapter_row((int) $story['id']);
        if ($latest) {
            $last_chapter_title = (string) ($latest['display'] ?? $latest['title'] ?? '');
            $preview_chapter_id = !empty($latest['id']) ? (int) $latest['id'] : 0;
        }
    }
    if ($preview_chapter_id <= 0) {
        $first_chapter = hw_home_get_first_published_chapter_row((int) $story['id']);
        if ($first_chapter && !empty($first_chapter['id'])) {
            $preview_chapter_id = (int) $first_chapter['id'];
            if ($last_chapter_title === '') {
                $last_chapter_title = (string) ($first_chapter['display'] ?? $first_chapter['title'] ?? get_the_title($preview_chapter_id));
            }
        }
    }
    if ($preview_chapter_id > 0) {
        $raw = (string) get_post_field('post_content', $preview_chapter_id);
        $chapter_preview = (string) wp_trim_words(wp_strip_all_tags($raw), 14, '…');
    }
    $last_read_hours = 0;
    if (function_exists('hw_find_interaction') && function_exists('hw_current_user_or_guest_key')) {
        $rk = sanitize_text_field((string) hw_current_user_or_guest_key());
        if ($rk !== '') {
            $pid = (int) hw_find_interaction((int) $story['id'], 'chapter_progress', $rk);
            if ($pid > 0) {
                $touch = (string) get_post_meta($pid, 'hw_last_session_activity_at', true);
                if ($touch === '') $touch = (string) get_post_field('post_modified', $pid);
                $ts = $touch ? strtotime($touch) : 0;
                if ($ts) $last_read_hours = max(1, (int) floor((current_time('timestamp') - $ts) / HOUR_IN_SECONDS));
            }
        }
    }
    $progress_percent = 0;
    if (function_exists('hw_hero_reader_completed_chapters_for_story')) {
        $completed = max(0, (int) hw_hero_reader_completed_chapters_for_story((int) $story['id']));
        $total = hw_home_get_story_chapter_count((int) $story['id']);
        if ($total > 0) $progress_percent = max(0, min(100, (int) round(($completed / $total) * 100)));
    }
    return [
        'title' => $story['title'],
        'cover' => $story['cover'],
        'url' => $continue_url,
        'author' => (string) ($story['author'] ?? ''),
        'last_chapter' => $last_chapter_title,
        'chapter_preview' => $chapter_preview,
        'last_hours' => $last_read_hours,
        'progress' => $progress_percent,
    ];
}

/**
 * Compact “LAST READ … AGO” badge for homepage Continue Reading.
 * Hours → days (24h+) → weeks (7d+) → months (30d+) → years (365d+).
 *
 * @param int $hours Hours since last read (minimum 1).
 * @return string
 */
function hw_home_format_continue_last_read_label($hours) {
    $hours = max(1, (int) $hours);
    if ($hours < 24) {
        return sprintf(__('LAST READ %dH AGO', 'default'), $hours);
    }
    $days = max(1, (int) floor($hours / 24));
    if ($days < 7) {
        return sprintf(__('LAST READ %dD AGO', 'default'), $days);
    }
    if ($days < 30) {
        $weeks = max(1, (int) floor($days / 7));
        return sprintf(__('LAST READ %dW AGO', 'default'), $weeks);
    }
    if ($days < 365) {
        $months = max(1, (int) floor($days / 30));
        return sprintf(__('LAST READ %dMO AGO', 'default'), $months);
    }
    $years = max(1, (int) floor($days / 365));
    return sprintf(__('LAST READ %dY AGO', 'default'), $years);
}

/**
 * Latest published chapter for homepage “Latest Updates” row (cover uses story thumbnail, not this).
 */

function hw_home_get_latest_published_chapter_row($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) return null;
    $build = static function (WP_Post $ch) {
        $title = (string) get_the_title($ch);
        $menu_order = (int) $ch->menu_order;
        $display = $title;
        if ($menu_order > 0 && stripos($title, 'chapter') === false) {
            $display = sprintf(/* translators: 1: chapter number, 2: chapter title */ __('Chapter %1$d: %2$s', 'default'), $menu_order, $title);
        }
        return [
            'id' => (int) $ch->ID,
            'title' => $title,
            'display' => $display,
            'url' => (string) get_permalink($ch),
            'ts' => (int) get_post_time('U', true, $ch),
            'menu_order' => $menu_order,
        ];
    };
    $lid = (int) get_post_meta($story_id, 'hw_latest_chapter_id', true);
    if ($lid > 0) {
        $ch = get_post($lid);
        if ($ch instanceof WP_Post && $ch->post_type === 'chapter' && $ch->post_status === 'publish') {
            return $build($ch);
        }
    }
    $base = [
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'orderby' => 'date',
        'order' => 'DESC',
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ];
    $q = new WP_Query(array_merge($base, ['post_parent' => $story_id]));
    if (!empty($q->posts[0]) && ($q->posts[0] instanceof WP_Post)) {
        $row = $build($q->posts[0]);
        update_post_meta($story_id, 'hw_latest_chapter_id', (int) $row['id']);
        return $row;
    }
    $q2 = new WP_Query(array_merge($base, [
        'post_parent' => 0,
        'meta_query' => [
            'relation' => 'OR',
            ['key' => 'story', 'value' => $story_id, 'compare' => '='],
            ['key' => 'chapter_story', 'value' => $story_id, 'compare' => '='],
            ['key' => 'story_id', 'value' => $story_id, 'compare' => '='],
            ['key' => 'interaction_story', 'value' => $story_id, 'compare' => '='],
        ],
    ]));
    if (empty($q2->posts[0]) || !($q2->posts[0] instanceof WP_Post)) return null;
    $row = $build($q2->posts[0]);
    update_post_meta($story_id, 'hw_latest_chapter_id', (int) $row['id']);
    return $row;
}

function hw_home_get_first_published_chapter_row($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) return null;
    $from_post = static function (WP_Post $ch) {
        return [
            'id' => (int) $ch->ID,
            'title' => (string) get_the_title($ch),
            'url' => (string) get_permalink($ch),
            'ts' => (int) get_post_time('U', true, $ch),
        ];
    };
    $fid = (int) get_post_meta($story_id, 'hw_first_chapter_id', true);
    if ($fid > 0) {
        $ch = get_post($fid);
        if ($ch instanceof WP_Post && $ch->post_type === 'chapter' && $ch->post_status === 'publish') {
            return $from_post($ch);
        }
    }
    $base = [
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'orderby' => 'menu_order date',
        'order' => 'ASC',
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ];
    $q = new WP_Query(array_merge($base, ['post_parent' => $story_id]));
    if (!empty($q->posts[0]) && ($q->posts[0] instanceof WP_Post)) {
        $ch = $q->posts[0];
        $row = [
            'id' => (int) $ch->ID,
            'title' => (string) get_the_title($ch),
            'url' => (string) get_permalink($ch),
            'ts' => (int) get_post_time('U', true, $ch),
        ];
        update_post_meta($story_id, 'hw_first_chapter_id', (int) $row['id']);
        return $row;
    }
    $q2 = new WP_Query(array_merge($base, [
        'post_parent' => 0,
        'meta_query' => [
            'relation' => 'OR',
            ['key' => 'story', 'value' => $story_id, 'compare' => '='],
            ['key' => 'chapter_story', 'value' => $story_id, 'compare' => '='],
            ['key' => 'story_id', 'value' => $story_id, 'compare' => '='],
            ['key' => 'interaction_story', 'value' => $story_id, 'compare' => '='],
        ],
    ]));
    if (empty($q2->posts[0]) || !($q2->posts[0] instanceof WP_Post)) return null;
    $ch = $q2->posts[0];
    $row = [
        'id' => (int) $ch->ID,
        'title' => (string) get_the_title($ch),
        'url' => (string) get_permalink($ch),
        'ts' => (int) get_post_time('U', true, $ch),
    ];
    update_post_meta($story_id, 'hw_first_chapter_id', (int) $row['id']);
    return $row;
}

/** Inline SVG for Latest Updates metrics (stroke icons, currentColor). */
/**
 * True when the published catalog is too small for full ranking rails (dev / early launch).
 */
function hw_home_catalog_is_sparse($threshold = 8) {
    $threshold = max(1, (int) $threshold);
    $published = (int) (wp_count_posts('story')->publish ?? 0);
    return $published > 0 && $published < $threshold;
}

/**
 * Dummy / placeholder cards for density preview only.
 * Public production never pads rails or hero with fake stories — even on a small catalog.
 */
function hw_home_dev_placeholders_allowed() {
    if (defined('HW_HOME_LOW_DATA_MODE') && HW_HOME_LOW_DATA_MODE) {
        return true;
    }
    $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
    $is_dev = in_array($env, ['local', 'development'], true) && defined('WP_DEBUG') && WP_DEBUG;
    $default = $is_dev;
    return (bool) apply_filters('hw_home_enable_carousel_placeholders', $default);
}

/**
 * Visual-only carousel placeholders (Trending / Popular). Never affects snapshot IDs or scores.
 *
 * @param array<string,mixed> $snapshot Kept for callers; flags no longer enable public placeholders.
 */
function hw_home_strip_placeholders_allowed(array $snapshot) {
    $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
    if (in_array($env, ['local', 'development'], true)) {
        return true;
    }
    if (defined('HW_HOME_LOW_DATA_MODE') && HW_HOME_LOW_DATA_MODE) {
        return true;
    }
    if (!empty($snapshot['low_data_mode'])) {
        return true;
    }
    if (!empty($snapshot['trending_low_data']) || !empty($snapshot['popular_low_data'])) {
        return true;
    }
    return (bool) apply_filters('hw_home_enable_carousel_placeholders', false);
}

/**
 * Pad Latest Updates list for layout preview only (same gate as strip placeholders).
 *
 * @param array<int,array<string,mixed>> $rows
 * @return array<int,array<string,mixed>>
 */

function hw_home_pad_recent_rows(array $rows, array $snapshot, $target = 5) {
    $target = max(0, (int) $target);
    if (!hw_home_strip_placeholders_allowed($snapshot) || $target <= 0) {
        return $rows;
    }
    $out = array_values($rows);
    if (count($out) >= $target) {
        return $out;
    }
    $slot = count($out);
    while (count($out) < $target) {
        $slot++;
        $out[] = ['_hw_update_placeholder' => true, '_slot' => $slot];
    }
    return $out;
}

function hw_home_render_placeholder_update_row($slot) {
    ?>
    <article class="hw-home-update-row hw-home-update-row--placeholder" aria-hidden="true">
        <div class="hw-home-update-cover hw-home-update-cover--placeholder" role="presentation"></div>
        <div class="hw-home-update-main">
            <div class="hw-home-update-top">
                <span class="hw-home-update-badge">PREVIEW</span>
                <time class="hw-home-update-time">—</time>
            </div>
            <h3 class="hw-home-update-title"><span class="hw-home-update-dummy-title">Update slot <?php echo (int) $slot; ?></span></h3>
            <p class="hw-home-update-chapter"><span class="hw-home-update-dummy-chapter">Placeholder row for density tests</span></p>
            <div class="hw-home-update-divider" aria-hidden="true"></div>
            <div class="hw-home-update-metrics">
                <span class="hw-home-metric hw-home-metric--icon"><?php echo hw_home_metric_svg('eye'); ?><span class="hw-home-metric-value">—</span></span>
                <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                <span class="hw-home-metric hw-home-metric--icon"><?php echo hw_home_metric_svg('readers'); ?><span class="hw-home-metric-value">—</span></span>
                <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                <span class="hw-home-metric hw-home-metric--icon"><?php echo hw_home_metric_svg('star'); ?><span class="hw-home-metric-value">—</span></span>
            </div>
        </div>
    </article>
    <?php
}

function hw_home_pad_strip_rows(array $rows, array $snapshot, $target = 6) {
    $target = max(0, (int) $target);
    if (!hw_home_strip_placeholders_allowed($snapshot) || $target <= 0) {
        return $rows;
    }
    $out = array_values($rows);
    $slot = count($out);
    while (count($out) < $target) {
        $slot++;
        $out[] = ['_hw_placeholder' => true, '_slot' => $slot];
    }
    return $out;
}

function hw_home_render_placeholder_rising_card($slot) {
    ?>
    <article class="hw-home-card hw-home-card--rising hw-home-card--placeholder" aria-hidden="true">
        <div class="hw-home-card-cover hw-home-card-cover--placeholder" role="presentation"></div>
        <div class="hw-home-card-body">
            <span class="hw-home-chip"><?php esc_html_e('Rising', 'default'); ?></span>
            <h3><span class="hw-home-card-dummy-title"><?php echo esc_html(sprintf(__('Story slot %d', 'default'), (int) $slot)); ?></span></h3>
            <p class="hw-home-card-excerpt hw-home-card-excerpt--dummy"><?php esc_html_e('More stories will appear here as the catalog grows.', 'default'); ?></p>
            <div class="hw-home-card-meta">
                <span class="hw-home-card-author">—</span>
            </div>
        </div>
    </article>
    <?php
}

function hw_home_render_placeholder_strip_card($slot) {
    ?>
    <article class="hw-home-card hw-home-card--rail hw-home-card--placeholder" aria-hidden="true">
        <div class="hw-home-card-cover hw-home-card-cover--placeholder" role="presentation"></div>
        <div class="hw-home-card-body">
            <span class="hw-home-chip"><?php esc_html_e('Spotlight', 'default'); ?></span>
            <h3><span class="hw-home-card-dummy-title"><?php echo esc_html(sprintf(__('Story slot %d', 'default'), (int) $slot)); ?></span></h3>
            <div class="hw-home-card-meta hw-home-card-meta--icons">
                <span class="hw-home-card-author">—</span>
                <span class="hw-home-card-stat hw-home-card-stat--readers" aria-hidden="true">
                    <?php echo hw_home_metric_svg('readers'); ?>
                    <span class="hw-home-card-stat-value">—</span>
                </span>
                <span class="hw-home-card-stat hw-home-card-stat--rating" aria-hidden="true">
                    <?php echo hw_home_metric_svg('star'); ?>
                    <span class="hw-home-card-stat-value">—</span>
                </span>
            </div>
        </div>
        <div class="hw-home-card-blurb" aria-hidden="true">
            <p class="hw-home-card-excerpt hw-home-card-excerpt--dummy"><?php esc_html_e('More stories will appear here as the catalog grows.', 'default'); ?></p>
        </div>
    </article>
    <?php
}

function hw_home_metric_svg($which) {
    $which = sanitize_key($which);
    if ($which === 'eye') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M1 12s4.5-7 11-7 11 7 11 7-4.5 7-11 7S1 12 1 12z"/><circle fill="none" stroke="currentColor" stroke-width="1.85" cx="12" cy="12" r="3.25"/></svg>';
    }
    if ($which === 'readers') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle fill="none" stroke="currentColor" stroke-width="1.85" cx="9" cy="7" r="4"/><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
    }
    if ($which === 'star') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linejoin="round" d="M12 2.5l2.6 5.9 6.4.6-4.8 4.3 1.4 6.3L12 16.9 6.2 19.6l1.4-6.3L2.8 8.9l6.4-.6L12 2.5z"/></svg>';
    }
    if ($which === 'chapters') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M5 4.5h11a2 2 0 0 1 2 2v11.5H7a2 2 0 0 1-2-2V4.5z"/><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" d="M8 8.5h7M8 12h5"/></svg>';
    }
    return '';
}

function hw_home_card_rank_markup($rank) {
    $rank = max(0, (int) $rank);
    if ($rank <= 0) {
        return '';
    }
    if ($rank <= 3 && function_exists('hw_rank_icon_name') && function_exists('hw_icon')) {
        $icon_name = hw_rank_icon_name($rank);
        if ($icon_name !== '') {
            $medal = hw_icon($icon_name, 'hw-home-card-rank__medal');
            if (is_string($medal) && $medal !== '') {
                return '<span class="hw-home-card-rank hw-home-card-rank--medal" aria-hidden="true">' . $medal . '</span>';
            }
        }
    }
    return '<span class="hw-home-card-rank" aria-hidden="true">' . esc_html((string) $rank) . '</span>';
}

function hw_home_render_card($story, $for_rail = false, $variant = '', $rank = 0) {
    if (!empty($story['_hw_placeholder'])) {
        hw_home_render_placeholder_strip_card((int) ($story['_slot'] ?? 0));
        return;
    }
    $rail = $for_rail ? ' hw-home-card--rail' : '';
    $extra_class = !empty($story['_hw_card_class']) ? ' ' . sanitize_html_class((string) $story['_hw_card_class']) : '';
    $variant_key = sanitize_key((string) $variant);
    $explore_rail = $for_rail && $variant_key === 'explore';
    $rising_card = $variant_key === 'rising';
    $rank = max(0, (int) $rank);
    $genre_label = (string) ($story['genre'] ?? '');
    $genre_slug = sanitize_title($genre_label);
    ?>
    <article class="hw-home-card<?php echo $rail . ($rising_card ? ' hw-home-card--rising' : '') . ($extra_class !== '' ? esc_attr($extra_class) : ''); ?><?php echo $rank > 0 ? ' hw-home-card--ranked' : ''; ?>">
        <a class="hw-home-card-cover" href="<?php echo esc_url($story['url']); ?>">
            <?php if ($rank > 0): ?><?php echo hw_home_card_rank_markup($rank); ?><?php endif; ?>
            <?php hw_home_render_cover_media($story); ?>
        </a>
        <div class="hw-home-card-body">
            <?php if ($genre_label !== ''): ?>
            <small class="hw-home-chip hw-genre-chip" data-genre="<?php echo esc_attr($genre_slug); ?>"><?php echo esc_html($genre_label); ?></small>
            <?php endif; ?>
            <h3><a href="<?php echo esc_url($story['url']); ?>"><?php echo esc_html($story['title']); ?></a></h3>
            <?php if (!$for_rail): ?>
            <p class="hw-home-card-excerpt"><?php echo esc_html($story['excerpt']); ?></p>
            <?php endif; ?>
            <div class="hw-home-card-meta<?php
                echo $for_rail ? ' hw-home-card-meta--icons' : '';
                echo $explore_rail ? ' hw-home-card-meta--explore-stats' : '';
            ?>">
                <span class="hw-home-card-author"><?php echo esc_html($story['author']); ?></span>
                <?php if ($explore_rail): ?>
                    <div class="hw-explore-card-statline" role="group" aria-label="<?php echo esc_attr__('Story stats', 'default'); ?>">
                        <span class="hw-home-card-stat hw-home-card-stat--views" title="<?php echo esc_attr__('Story views', 'default'); ?>">
                            <?php echo hw_home_metric_svg('eye'); ?>
                            <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['views'] ?? 0)))); ?></span>
                        </span>
                        <span class="hw-home-card-stat hw-home-card-stat--readers" title="<?php echo esc_attr__('Readers', 'default'); ?>">
                            <?php echo hw_home_metric_svg('readers'); ?>
                            <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['readers'] ?? 0)))); ?></span>
                        </span>
                        <span class="hw-home-card-stat hw-home-card-stat--rating" title="<?php echo esc_attr__('Rating', 'default'); ?>">
                            <?php echo hw_home_metric_svg('star'); ?>
                            <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n((float) ($story['rating'] ?? 0), 1)); ?></span>
                        </span>
                    </div>
                <?php elseif ($for_rail): ?>
                    <span class="hw-home-card-stat hw-home-card-stat--readers" title="<?php echo esc_attr__('Readers', 'default'); ?>">
                        <?php echo hw_home_metric_svg('readers'); ?>
                        <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['readers'] ?? 0)))); ?></span>
                    </span>
                    <span class="hw-home-card-stat hw-home-card-stat--rating" title="<?php echo esc_attr__('Rating', 'default'); ?>">
                        <?php echo hw_home_metric_svg('star'); ?>
                        <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n((float) ($story['rating'] ?? 0), 1)); ?></span>
                    </span>
                <?php else: ?>
                    <span><?php echo esc_html(number_format_i18n($story['readers'])); ?> readers</span>
                    <span><?php echo esc_html(number_format_i18n($story['rating'], 1)); ?> rating</span>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($for_rail): ?>
        <div class="hw-home-card-blurb" aria-hidden="true">
            <p class="hw-home-card-excerpt"><?php echo esc_html($story['excerpt']); ?></p>
        </div>
        <?php endif; ?>
    </article>
    <?php
}

function hw_home_render_latest_update_row($story) {
    $story_id = (int) ($story['id'] ?? 0);
    $chapter = hw_home_get_latest_published_chapter_row($story_id);
    $last_meta = (string) get_post_meta($story_id, 'last_updated', true);
    $last_ts = $last_meta ? (int) strtotime($last_meta) : 0;
    $mod_ts = (int) get_post_modified_time('U', true, $story_id);
    $ch_ts = $chapter ? (int) $chapter['ts'] : 0;
    $event_ts = max($last_ts, $ch_ts, $mod_ts);
    $rel = $event_ts > 0 ? human_time_diff($event_ts, current_time('timestamp')) . ' ago' : '';
    $badge = ($ch_ts > 0 && (current_time('timestamp') - $ch_ts) < 3 * DAY_IN_SECONDS) ? 'NEW CHAPTER' : 'UPDATED';
    if ($chapter) {
        $subline = (string) ($chapter['display'] ?? $chapter['title'] ?? '');
        $link = $chapter['url'];
    } else {
        $fallback_ch = hw_home_get_first_published_chapter_row($story_id);
        if ($fallback_ch) {
            $subline = (string) ($fallback_ch['title'] ?? '');
            $link = (string) $fallback_ch['url'];
        } else {
            $subline = __('Chapter update unavailable', 'default');
            $link = $story['url'];
        }
    }
    $rating = isset($story['rating']) ? (float) $story['rating'] : 0.0;
    $views = max(0, (int) ($story['views'] ?? 0));
    $readers = max(0, (int) ($story['readers'] ?? 0));
    $has_cover = !empty($story['has_cover']) && !empty($story['cover']);
    ?>
    <article class="hw-home-update-row<?php echo $has_cover ? ' has-cover' : ' has-cover-fallback'; ?>">
        <a class="hw-home-update-cover" href="<?php echo esc_url($link); ?>">
            <?php hw_home_render_cover_media($story); ?>
        </a>
        <div class="hw-home-update-main">
            <div class="hw-home-update-top">
                <span class="hw-home-update-badge"><?php echo esc_html($badge); ?></span>
                <?php if ($rel !== ''): ?><time class="hw-home-update-time" datetime="<?php echo esc_attr(gmdate('c', $event_ts)); ?>"><?php echo esc_html($rel); ?></time><?php endif; ?>
            </div>
            <h3 class="hw-home-update-title"><a href="<?php echo esc_url($story['url']); ?>"><?php echo esc_html($story['title']); ?></a></h3>
            <p class="hw-home-update-chapter"><a href="<?php echo esc_url($link); ?>"><?php echo esc_html($subline); ?></a></p>
            <div class="hw-home-update-divider" aria-hidden="true"></div>
            <div class="hw-home-update-metrics">
                <span class="hw-home-metric hw-home-metric--icon" title="<?php echo esc_attr__('Story views', 'default'); ?>">
                    <?php echo hw_home_metric_svg('eye'); ?>
                    <span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n($views)); ?></span>
                </span>
                <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                <span class="hw-home-metric hw-home-metric--icon" title="<?php echo esc_attr__('Unique readers', 'default'); ?>">
                    <?php echo hw_home_metric_svg('readers'); ?>
                    <span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n($readers)); ?></span>
                </span>
                <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                <span class="hw-home-metric hw-home-metric--icon" title="<?php echo esc_attr__('Rating', 'default'); ?>">
                    <?php echo hw_home_metric_svg('star'); ?>
                    <span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n($rating, 1)); ?></span>
                </span>
            </div>
        </div>
    </article>
    <?php
}

function hw_home_get_weekly_prompt_url() {
    $url = (string) apply_filters('hw_home_weekly_prompt_url', '');
    if ($url !== '') return $url;
    $paths = ['writing-arena', 'weekly-prompt', 'writing-prompt', 'contests'];
    foreach ($paths as $slug) {
        $p = get_page_by_path($slug, OBJECT, 'page');
        if ($p instanceof WP_Post && $p->post_status === 'publish') {
            return (string) get_permalink($p);
        }
    }
    return '';
}

function hw_home_get_story_chapter_count($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return 0;
    }
    $cached = metadata_exists('post', $story_id, 'hw_story_published_chapter_count')
        ? max(0, (int) get_post_meta($story_id, 'hw_story_published_chapter_count', true))
        : null;
    // Positive cache is trusted; zero/missing may be stale after chapters were added.
    if ($cached !== null && $cached > 0) {
        return $cached;
    }
    if (function_exists('hw_story_refresh_chapter_catalog')) {
        $catalog = hw_story_refresh_chapter_catalog($story_id);
        return max(0, (int) ($catalog['count'] ?? 0));
    }
    $q = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'meta_query' => [[
            'key' => 'story',
            'value' => $story_id,
            'compare' => '=',
        ]],
    ]);
    $count = count($q->posts ?: []);
    if ($count > 0) return $count;
    $q2 = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'post_parent' => $story_id,
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    return count($q2->posts ?: []);
}

/**
 * Visual-only hero slides for local / dev / snapshot low-data preview (not ranked content).
 */
function hw_home_build_hero_dummy_slide($slot) {
    static $cover_uri;
    if ($cover_uri === null) {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="960" viewBox="0 0 640 960"><defs><linearGradient id="hwh" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#120b08"/><stop offset=".55" stop-color="#2a1810"/><stop offset="1" stop-color="#0d0806"/></linearGradient></defs><rect width="640" height="960" fill="url(#hwh)"/><rect x="48" y="380" width="544" height="200" rx="14" fill="none" stroke="#fdba74" stroke-width="2" opacity=".4"/><text x="320" y="485" fill="#ead6c2" font-size="26" text-anchor="middle" font-family="Georgia,serif">Hero preview</text></svg>';
        $cover_uri = 'data:image/svg+xml;charset=UTF-8,' . rawurlencode($svg);
    }
    $home = home_url('/');
    $n = (int) $slot;
    $story = [
        'id' => -(910 + $n),
        'title' => sprintf('Carousel preview %d', $n),
        'excerpt' => 'Layout-only card for dev / low-data homepage testing. Not ranked content.',
        'cover' => $cover_uri,
        'url' => $home,
        'readers' => 0,
        'rating' => 0.0,
        'genre' => 'Preview',
    ];
    return [
        'story' => $story,
        'label' => 'Preview',
        'status' => 'Preview',
        'chapter_count' => 0,
        'read_now_url' => $home,
        'updated_rel' => '',
    ];
}

function hw_home_build_hero_slides($snapshot, $featured_story, $trending, $popular, $hidden_gems = [], $recent = [], $random_story = null, $limit = 5) {
    $slides = [];
    $seen = [];
    $append = static function ($story, $label) use (&$slides, &$seen, $limit) {
        if (!$story || empty($story['id']) || count($slides) >= $limit) return;
        $sid = (int) $story['id'];
        if ($sid <= 0 || isset($seen[$sid])) return;
        $seen[$sid] = true;
        $status = (string) get_post_meta($sid, 'story_status', true);
        if ($status === '') $status = 'Published';
        $latest = hw_home_get_latest_published_chapter_row($sid);
        $read_now_url = $latest ? (string) ($latest['url'] ?? $story['url']) : (string) $story['url'];
        $slides[] = [
            'story' => $story,
            'label' => $label,
            'status' => $status,
            'chapter_count' => hw_home_get_story_chapter_count($sid),
            'read_now_url' => $read_now_url,
        ];
    };
    $append($featured_story, 'Featured Story');
    foreach ($trending as $story) $append($story, 'Trending');
    foreach ($popular as $story) $append($story, 'Popular');

    $env = function_exists('wp_get_environment_type') ? wp_get_environment_type() : '';
    $preview_fill = !empty($snapshot['trending_low_data'])
        || !empty($snapshot['popular_low_data'])
        || !empty($snapshot['hidden_gem_low_data'])
        || (in_array($env, ['local', 'development'], true) && defined('WP_DEBUG') && WP_DEBUG)
        || (defined('HW_HOME_SNAPSHOT_LOW_DATA_MODE') && HW_HOME_SNAPSHOT_LOW_DATA_MODE);

    if ($preview_fill && count($slides) < $limit) {
        foreach ($hidden_gems as $story) $append($story, 'Hidden Gem');
        foreach ($recent as $story) $append($story, 'Recent');
        $append($random_story, 'Random Story');
    }
    if (empty($slides) && $featured_story) $append($featured_story, 'Featured Story');
    if ($preview_fill) {
        $slides[] = hw_home_build_hero_dummy_slide(1);
        $slides[] = hw_home_build_hero_dummy_slide(2);
    }
    return $slides;
}

function hw_home_hidden_gem_detail($story) {
    $story_id = (int) ($story['id'] ?? 0);
    $chapter = hw_home_get_latest_published_chapter_row($story_id);
    return [
        'story' => $story,
        'read_now_url' => $chapter ? (string) ($chapter['url'] ?? $story['url']) : (string) $story['url'],
        'chapter_title' => $chapter ? (string) ($chapter['display'] ?? $chapter['title'] ?? '') : '',
    ];
}

/**
 * Build a deduped client-side pool for Random Story shuffle (snapshot-hydrated rows only; no new ranking queries).
 * Order: current random, hidden gems, then featured / trending / popular / recent until $max_entries.
 *
 * @param array|null $random_detail hw_home_hidden_gem_detail shape or null.
 * @param array      $hidden_gem_details list of detail arrays.
 * @param array|null $featured
 * @param array      $trending
 * @param array      $popular
 * @param array      $recent raw recent rows (not padded display rows).
 * @param int        $max_entries
 * @return array<int, array<string, mixed>>
 */
function hw_home_build_random_shuffle_pool($random_detail, array $hidden_gem_details, $featured, array $trending, array $popular, array $recent, $max_entries = 18) {
    $max_entries = max(1, (int) $max_entries);
    $by_id = [];
    $push_row = static function (array $detail) use (&$by_id, $max_entries) {
        if (count($by_id) >= $max_entries) {
            return;
        }
        $s = $detail['story'] ?? [];
        $id = (int) ($s['id'] ?? 0);
        if ($id <= 0 || isset($by_id[$id])) {
            return;
        }
        $read = (string) ($detail['read_now_url'] ?? $s['url'] ?? '');
        $by_id[$id] = [
            'id' => $id,
            'cover' => (string) ($s['cover'] ?? ''),
            'title' => (string) ($s['title'] ?? ''),
            'excerpt' => (string) ($s['excerpt'] ?? ''),
            'url' => (string) ($s['url'] ?? ''),
            'read_now_url' => $read,
            'views_fmt' => function_exists('number_format_i18n') ? number_format_i18n(max(0, (int) ($s['views'] ?? 0))) : (string) max(0, (int) ($s['views'] ?? 0)),
            'rating_fmt' => function_exists('number_format_i18n') ? number_format_i18n((float) ($s['rating'] ?? 0), 1) : (string) round((float) ($s['rating'] ?? 0), 1),
        ];
    };
    if (is_array($random_detail) && !empty($random_detail['story'])) {
        $push_row($random_detail);
    }
    foreach ($hidden_gem_details as $gd) {
        if (count($by_id) >= $max_entries) {
            break;
        }
        if (is_array($gd)) {
            $push_row($gd);
        }
    }
    $extra = [];
    if (is_array($featured) && !empty($featured['id'])) {
        $extra[] = $featured;
    }
    foreach ($trending as $row) {
        $extra[] = $row;
    }
    foreach ($popular as $row) {
        $extra[] = $row;
    }
    foreach ($recent as $row) {
        $extra[] = $row;
    }
    foreach ($extra as $story) {
        if (count($by_id) >= $max_entries) {
            break;
        }
        if (!is_array($story) || empty($story['id'])) {
            continue;
        }
        if (!empty($story['_hw_placeholder']) || !empty($story['_hw_update_placeholder'])) {
            continue;
        }
        $id = (int) $story['id'];
        if (isset($by_id[$id])) {
            continue;
        }
        $push_row(hw_home_hidden_gem_detail($story));
    }
    return array_values($by_id);
}

function hw_home_format_stat_number($n) {
    $n = (int) $n;
    if ($n >= 1000000) {
        return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M';
    }
    if ($n >= 10000) {
        return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k';
    }
    return (string) number_format_i18n($n);
}

function hw_home_get_story_genre_chips($story_id, $max = 4) {
    $story_id = absint($story_id);
    $max = max(1, (int) $max);
    $terms = get_the_terms($story_id, 'genre');
    if (empty($terms) || is_wp_error($terms)) {
        return ['Fantasy'];
    }
    $names = [];
    foreach ($terms as $term) {
        if (!empty($term->name)) {
            $names[] = (string) $term->name;
        }
    }
    if (empty($names)) {
        return ['Fantasy'];
    }
    return array_slice(array_values($names), 0, $max);
}

function hw_home_get_platform_stats_row() {
    $cache_key = 'hw_home_platform_stats_v3';
    $cached = get_transient($cache_key);
    if (is_array($cached) && !empty($cached)) {
        return $cached;
    }

    global $wpdb;
    $stories_published = (int) (wp_count_posts('story')->publish ?? 0);
    $chapters_published = (int) (wp_count_posts('chapter')->publish ?? 0);
    $week_ago = gmdate('Y-m-d H:i:s', strtotime('-7 days', current_time('timestamp')));
    $chapters_week = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'chapter' AND post_status = 'publish' AND post_date_gmt >= %s",
        $week_ago
    ));

    $active_readers = 0;
    $new_today = 0;
    $events_table = function_exists('hw_tracking_table')
        ? hw_tracking_table('hw_tracking_events')
        : hw_table_name('hw_tracking_events');
    $table_exists = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $events_table)) === $events_table);
    if ($table_exists) {
        $month_ago = gmdate('Y-m-d H:i:s', strtotime('-30 days', current_time('timestamp')));
        $today = gmdate('Y-m-d', current_time('timestamp'));
        $active_readers = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT reader_key) FROM {$events_table}
             WHERE reader_key != '' AND created_at >= %s",
            $month_ago
        ));
        $new_today = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT reader_key) FROM {$events_table}
             WHERE reader_key != '' AND DATE(created_at) = %s",
            $today
        ));
    }

    $row = [];
    if ($stories_published > 0) {
        $row[] = ['label' => __('Stories Published', 'default'), 'value' => hw_home_format_stat_number($stories_published)];
    }
    if ($chapters_published > 0) {
        $row[] = ['label' => __('Chapters Live', 'default'), 'value' => hw_home_format_stat_number($chapters_published)];
    }
    if ($chapters_week > 0) {
        $row[] = ['label' => __('Chapters This Week', 'default'), 'value' => hw_home_format_stat_number($chapters_week)];
    }
    if ($active_readers > 0) {
        $row[] = ['label' => __('Active Readers', 'default'), 'value' => hw_home_format_stat_number($active_readers)];
    }
    if ($new_today > 0) {
        $row[] = ['label' => __('New Readers Today', 'default'), 'value' => hw_home_format_stat_number($new_today)];
    }

    if (empty($row) && $stories_published > 0) {
        $row[] = ['label' => __('Stories Published', 'default'), 'value' => hw_home_format_stat_number($stories_published)];
    }

    set_transient($cache_key, $row, 15 * MINUTE_IN_SECONDS);
    return $row;
}

function hw_homepage_shortcode($atts = []) {
    hw_homepage_enqueue_assets();
    $snapshot = hw_home_get_snapshot();
    $featured = hw_home_get_story_card_data(hw_home_get_featured_story_id());
    $trending = hw_home_hydrate_snapshot_ids(hw_home_get_snapshot_section_ids('trending_ids'), 12);
    $popular = hw_home_hydrate_snapshot_ids(hw_home_get_snapshot_section_ids('popular_ids'), 12);
    $recent = hw_home_hydrate_snapshot_ids(hw_home_get_snapshot_section_ids('recent_ids'), 10);
    $recent_display = hw_home_pad_recent_rows($recent, $snapshot, 8);
    $hidden_gems = hw_home_hydrate_snapshot_ids(hw_home_get_snapshot_section_ids('hidden_gem_ids'), 8);
    $continue = hw_home_get_continue_reading_card();
    $continue_progress = $continue ? max(0, min(100, (int) ($continue['progress'] ?? 0))) : 0;
    $continue_last_hours = $continue ? max(1, (int) ($continue['last_hours'] ?? 2)) : 2;
    $continue_last_label = function_exists('hw_home_format_continue_last_read_label')
        ? hw_home_format_continue_last_read_label($continue_last_hours)
        : sprintf(__('LAST READ %dH AGO', 'default'), $continue_last_hours);
    $continue_shelf = function_exists('hw_home_get_continue_shelf_books')
        ? hw_home_get_continue_shelf_books(5)
        : [];
    $spine_display = function_exists('hw_home_get_spine_display_books')
        ? hw_home_get_spine_display_books(14)
        : [];
    $prompt_url = hw_home_get_weekly_prompt_url();
    $prompt_card = function_exists('hw_arena_get_homepage_card') ? hw_arena_get_homepage_card() : null;
    if (!is_array($prompt_card)) {
        $prompt_card = [
            'has_active' => false,
            'title' => __('This week’s invitation', 'default'),
            'excerpt' => __('A fresh spark each week—use it for a warm-up scene, a POV shift, or the hinge of your next chapter.', 'default'),
            'participants' => 0,
            'url' => $prompt_url,
            'time_remaining' => '',
        ];
    }
    if (!empty($prompt_card['url'])) {
        $prompt_url = (string) $prompt_card['url'];
    }
    $prompt_participants = max(0, (int) ($prompt_card['participants'] ?? 0));
    $prompt_has_active = !empty($prompt_card['has_active']);
    $prompt_title = trim((string) ($prompt_card['title'] ?? ''));
    $prompt_excerpt = trim((string) ($prompt_card['excerpt'] ?? ''));
    $prompt_remain = trim((string) ($prompt_card['time_remaining'] ?? ''));
    $prompt_quote = $prompt_has_active && $prompt_title !== ''
        ? '"' . $prompt_title . '"'
        : ($prompt_title !== '' ? $prompt_title : __('This week’s invitation', 'default'));
    $prompt_desc = $prompt_excerpt !== ''
        ? $prompt_excerpt
        : __('Visit Weekly Prompts for the next weekly invitation.', 'default');
    if ($prompt_remain !== '') {
        $prompt_desc .= ($prompt_desc !== '' ? ' · ' : '') . $prompt_remain;
    }
    $prompt_cta = $prompt_has_active
        ? __('Join the Prompt', 'default')
        : __('Visit Weekly Prompts', 'default');
    $popular_low_data = !empty($snapshot['popular_low_data']);
    $trending_low_data = !empty($snapshot['trending_low_data']);
    $hidden_gem_low_data = !empty($snapshot['hidden_gem_low_data']);
    $random_story = hw_home_get_story_card_data((int) ($snapshot['random_story_id'] ?? 0));
    $trending_display = hw_home_pad_strip_rows($trending, $snapshot, 10);
    $popular_display = hw_home_pad_strip_rows($popular, $snapshot, 10);
    $hero_slides = hw_home_build_hero_slides($snapshot, $featured, $trending, $popular, $hidden_gems, $recent, $random_story, 5);
    $continue_read_mins = $continue ? max(5, (int) round((100 - $continue_progress) / 8)) : 0;
    $hidden_gem_details = array_values(array_map('hw_home_hidden_gem_detail', $hidden_gems));
    if (!$random_story && !empty($hidden_gem_details[0]['story'])) $random_story = $hidden_gem_details[0]['story'];
    $random_story_detail = $random_story ? hw_home_hidden_gem_detail($random_story) : null;
    $random_shuffle_pool = [];
    $random_shuffle_pool_json = '[]';
    $random_shuffle_current = 0;
    if ($random_story_detail) {
        $random_shuffle_pool = hw_home_build_random_shuffle_pool(
            $random_story_detail,
            $hidden_gem_details,
            $featured,
            $trending,
            $popular,
            $recent,
            18
        );
        $rid = (int) ($random_story_detail['story']['id'] ?? 0);
        foreach ($random_shuffle_pool as $ix => $row) {
            if ((int) ($row['id'] ?? 0) === $rid) {
                $random_shuffle_current = $ix;
                break;
            }
        }
        $random_shuffle_pool_json = wp_json_encode($random_shuffle_pool, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }
    $can_rebuild = current_user_can('manage_options');
    $rebuild_url = $can_rebuild ? wp_nonce_url(admin_url('admin-post.php?action=hw_home_rebuild_snapshot'), 'hw_home_rebuild_snapshot') : '';
    $snapshot_diag = $can_rebuild ? get_transient('hw_home_last_snapshot_diagnostics') : null;
    $diag_rows = is_array($snapshot_diag) ? (array) ($snapshot_diag['stories'] ?? []) : [];
    $diag_yes_no = static function($v) { return !empty($v) ? 'yes' : 'no'; };
    $diag_ids = static function($arr) {
        $ids = array_values(array_filter(array_map('absint', (array) $arr)));
        return empty($ids) ? 'none' : implode(',', $ids);
    };

    $hw_home_hero_source = 'kadence-child/PHP/HearthWriteCoreSystems.php';
    if (function_exists('hw_homepage_shortcode')) {
        try {
            $hw_home_ref = new ReflectionFunction('hw_homepage_shortcode');
            $hw_home_ref_file = (string) $hw_home_ref->getFileName();
            if (strpos($hw_home_ref_file, 'eval()') !== false) {
                $hw_home_hero_source = 'WPCode snippet #432 — HearthWrite Core Systems (wpcode_snippets cache)';
            } elseif (strpos($hw_home_ref_file, 'HearthWriteCoreSystems.php') !== false) {
                $hw_home_hero_source = 'kadence-child/PHP/HearthWriteCoreSystems.php (direct load)';
            } else {
                $hw_home_hero_source = $hw_home_ref_file . ':' . $hw_home_ref->getStartLine();
            }
        } catch (Throwable $e) {
            $hw_home_hero_source = 'unknown (reflection failed)';
        }
    }

    $hearth_wash = hw_homepage_hearth_wash_enabled();
    $hearth_wash_urls = $hearth_wash ? hw_homepage_hearth_wash_urls() : ['atmosphere' => '', 'grain' => ''];
    $hearth_wash_active = $hearth_wash && $hearth_wash_urls['atmosphere'] !== '';
    $parchment_light = function_exists('hw_homepage_parchment_light_enabled') && hw_homepage_parchment_light_enabled();
    $streak_bar = $parchment_light ? hw_home_get_streak_bar_data() : null;
    if ($parchment_light && $prompt_has_active) {
        $prompt_cta = __('Submit your story', 'default');
    }

    $shell_classes = 'hw-homepage-shell hw-homepage-shell--v11';
    if ($parchment_light) {
        $shell_classes .= ' hw-homepage-shell--parchment-light';
    }

    ob_start(); ?>
    <div class="hw-homepage-outer<?php echo $hearth_wash_active ? ' hw-homepage-outer--hearth-wash' : ''; ?><?php echo $parchment_light ? ' hw-homepage-outer--parchment-light' : ''; ?>" data-hw-homepage-outer>
    <section class="<?php echo esc_attr($shell_classes); ?>" data-hw-homepage>
        <header class="hw-featured-final hw-featured-final--cinematic hw-featured-final--soft-stack<?php echo empty($hero_slides) ? ' hw-featured-final--empty' : ''; ?>" data-hw-featured-final-carousel="1">
            <div class="hw-featured-final-glow" aria-hidden="true"></div>
            <?php if (!empty($hero_slides)): ?>
                <div class="hw-featured-final-stage">
                    <?php if (count($hero_slides) > 1): ?>
                        <button type="button" class="hw-featured-final-prev hw-featured-final-arrow hw-featured-final-arrow--prev" data-hw-featured-prev aria-label="<?php echo esc_attr__('Previous slide', 'default'); ?>">‹</button>
                        <button type="button" class="hw-featured-final-next hw-featured-final-arrow hw-featured-final-arrow--next" data-hw-featured-next aria-label="<?php echo esc_attr__('Next slide', 'default'); ?>">›</button>
                    <?php endif; ?>
                    <?php foreach ($hero_slides as $index => $slide): ?>
                        <?php
                        $story = $slide['story'];
                        $genre_chips = hw_home_get_story_genre_chips((int) ($story['id'] ?? 0));
                        $chapter_count = (int) ($slide['chapter_count'] ?? 0);
                        $status_label = (string) ($slide['status'] ?? 'Published');
                        ?>
                        <article class="hw-featured-final-card<?php echo $index === 0 ? ' is-active' : ''; ?>" data-hw-featured-slide="<?php echo esc_attr($index); ?>">
                            <div class="hw-featured-final-card__inner">
                                <a class="hw-featured-final-cover" href="<?php echo esc_url($story['url']); ?>">
                                    <?php hw_home_render_cover_media($story); ?>
                                </a>
                                <div class="hw-featured-final-divider" aria-hidden="true">
                                    <span class="hw-featured-final-divider__line"></span>
                                    <span class="hw-featured-final-divider__gem">
                                        <svg viewBox="0 0 28 52" width="28" height="52" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
                                            <path d="M14 2v10M14 40v10" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" opacity=".55"/>
                                            <path d="M14 12.5c.55 3.1 2.2 5.2 4.9 7.1-2.7 1.1-4.35 3-4.9 6.6-.55-3.6-2.2-5.5-4.9-6.6 2.7-1.9 4.35-4 4.9-7.1Z" fill="#f97316"/>
                                            <path d="M14 18.2c.3 1.7 1.15 2.85 2.55 3.85-1.4.55-2.25 1.55-2.55 3.35-.3-1.8-1.15-2.8-2.55-3.35 1.4-1 2.25-2.15 2.55-3.85Z" fill="#fff4e8" opacity=".92"/>
                                            <circle cx="14" cy="33.5" r="1.35" fill="#fdba74"/>
                                            <path d="M10.2 26.2h7.6M11.4 28.8h5.2" stroke="#fdba74" stroke-width="1" stroke-linecap="round" opacity=".55"/>
                                        </svg>
                                    </span>
                                </div>
                                <div class="hw-featured-final-info">
                                    <span class="hw-home-kicker"><?php echo esc_html($slide['label']); ?></span>
                                    <h2><a href="<?php echo esc_url($story['url']); ?>"><?php echo esc_html($story['title']); ?></a></h2>
                                    <?php if (!empty($story['author'])): ?>
                                        <p class="hw-featured-final-author">
                                            <span class="hw-featured-final-author__by"><?php echo esc_html__('by', 'default'); ?></span>
                                            <?php echo esc_html((string) $story['author']); ?>
                                        </p>
                                    <?php endif; ?>
                                    <p class="hw-featured-final-hook"><?php echo esc_html(wp_trim_words((string) $story['excerpt'], 22, '…')); ?></p>
                                    <?php if (!empty($genre_chips)): ?>
                                        <div class="hw-featured-final-genres">
                                            <?php foreach ($genre_chips as $chip): ?>
                                                <span class="hw-featured-final-genre"><?php echo esc_html($chip); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="hw-home-update-metrics hw-featured-final-metrics">
                                        <span class="hw-home-metric hw-home-metric--icon"><?php echo hw_home_metric_svg('star'); ?><span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n((float) ($story['rating'] ?? 0), 1)); ?></span></span>
                                        <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                                        <span class="hw-home-metric hw-home-metric--icon"><?php echo hw_home_metric_svg('readers'); ?><span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['readers'] ?? 0)))); ?></span> <?php echo esc_html__('readers', 'default'); ?></span>
                                    </div>
                                    <p class="hw-featured-final-meta-line">
                                        <span><?php echo esc_html($status_label); ?></span>
                                        <?php if ($chapter_count > 0): ?>
                                            <span class="hw-featured-final-meta-dot" aria-hidden="true">·</span>
                                            <span><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', $chapter_count, 'default'), $chapter_count)); ?></span>
                                        <?php endif; ?>
                                        <span class="hw-featured-final-meta-dot" aria-hidden="true">·</span>
                                        <span><?php echo esc_html__('Updated recently', 'default'); ?></span>
                                    </p>
                                    <div class="hw-featured-final-rule" aria-hidden="true">
                                        <svg viewBox="0 0 16 16" width="14" height="14" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
                                            <path d="M8 2.5c.2 1.3.9 2.2 2 3-1.1.45-1.8 1.25-2 2.7-.2-1.45-.9-2.25-2-2.7 1.1-.8 1.8-1.7 2-3Z" fill="currentColor"/>
                                        </svg>
                                    </div>
                                    <div class="hw-featured-final-actions">
                                        <a class="hw-home-btn hw-featured-final-cta hw-featured-final-cta--primary" href="<?php echo esc_url($slide['read_now_url']); ?>">
                                            <?php if (function_exists('hw_icon')) { echo hw_icon('book', 'hw-featured-final-cta__icon'); } ?>
                                            <span><?php echo esc_html__('Read Now', 'default'); ?></span>
                                        </a>
                                        <a class="hw-home-btn hw-home-btn-ghost hw-featured-final-cta hw-featured-final-cta--ghost" href="<?php echo esc_url($story['url']); ?>">
                                            <span><?php echo esc_html__('View Story', 'default'); ?></span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    <?php if (count($hero_slides) > 1): ?>
                        <div class="hw-featured-final-dock" aria-label="<?php echo esc_attr__('Featured story slides', 'default'); ?>">
                            <div class="hw-featured-final-dots">
                                <?php foreach ($hero_slides as $index => $slide): ?>
                                    <button type="button" class="hw-featured-final-dot<?php echo $index === 0 ? ' is-active' : ''; ?>" data-hw-featured-dot="<?php echo esc_attr($index); ?>" aria-label="<?php echo esc_attr(sprintf(__('Go to slide %d', 'default'), $index + 1)); ?>"></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="hw-featured-final-stage">
                    <div class="hw-featured-final-empty">
                        <span class="hw-home-kicker">Featured Story</span>
                        <h2>Hearthwrite Discovery</h2>
                        <p>Your featured story will appear once snapshot data is available.</p>
                    </div>
                </div>
            <?php endif; ?>
        </header>

        <?php if ($parchment_light && is_array($streak_bar)): ?>
            <?php
            $streak_days = max(0, (int) ($streak_bar['days'] ?? 0));
            $streak_week = is_array($streak_bar['week'] ?? null) ? $streak_bar['week'] : [];
            $streak_cta = (string) ($streak_bar['cta_url'] ?? home_url('/'));
            $streak_label = $streak_days > 0
                ? sprintf(
                    /* translators: %d: streak days */
                    _n('%d-day streak', '%d-day streak', $streak_days, 'default'),
                    $streak_days
                )
                : __('Start a reading streak', 'default');
            ?>
            <section class="hw-home-streak-bar" aria-label="<?php echo esc_attr__('Reading streak', 'default'); ?>">
                <div class="hw-home-streak-bar__inner">
                    <div class="hw-home-streak-bar__lead">
                        <span class="hw-home-streak-bar__flame" aria-hidden="true">
                            <?php if (function_exists('hw_icon')) { echo hw_icon('fire', 'hw-home-streak-bar__flame-icon'); } else { ?>
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false"><path d="M12 3c2.2 3.1 1.4 5.2.4 6.6-.7 1-1 1.7-.8 2.7.3 1.3 1.5 2.2 2.9 2.2 2.4 0 4.5-2.2 4.5-5.2 0 5.4-3.3 9.7-8 9.7-4.2 0-7-3.1-7-7.1C3.9 7.8 7.4 4.6 12 3Z" fill="currentColor"/></svg>
                            <?php } ?>
                        </span>
                        <span class="hw-home-streak-bar__count"><?php echo esc_html($streak_label); ?></span>
                    </div>
                    <div class="hw-home-streak-bar__days" role="list">
                        <?php foreach ($streak_week as $day): ?>
                            <div class="hw-home-streak-day<?php echo !empty($day['filled']) ? ' is-lit' : ''; ?><?php echo !empty($day['is_today']) ? ' is-today' : ''; ?>" role="listitem">
                                <span class="hw-home-streak-day__label"><?php echo esc_html((string) ($day['label'] ?? '')); ?></span>
                                <span class="hw-home-streak-day__dot" aria-hidden="true"></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <a class="hw-home-btn hw-home-streak-bar__cta" href="<?php echo esc_url($streak_cta); ?>"><?php echo esc_html__('Keep it lit', 'default'); ?> →</a>
                </div>
            </section>
        <?php endif; ?>

        <section class="hw-home-prompt-band" aria-label="<?php echo esc_attr__('Weekly writing prompt', 'default'); ?>">
            <div class="hw-home-prompt-band__inner">
                <div class="hw-home-prompt-band__copy">
                    <span class="hw-home-prompt-band__kicker"><?php echo esc_html($parchment_light ? __('This week’s invitation', 'default') : __('Weekly Prompt', 'default')); ?></span>
                    <p class="hw-home-prompt-band__quote"><?php echo esc_html($prompt_quote); ?></p>
                    <p class="hw-home-prompt-band__desc"><?php echo esc_html($prompt_desc); ?></p>
                </div>
                <div class="hw-home-prompt-band__action">
                    <?php if ($prompt_participants > 0): ?>
                        <p class="hw-home-prompt-band__joined"><?php echo esc_html(sprintf(_n('%s writer joined', '%s writers joined', $prompt_participants, 'default'), number_format_i18n($prompt_participants))); ?></p>
                    <?php endif; ?>
                    <?php if ($prompt_url !== ''): ?>
                        <a class="hw-home-btn hw-home-prompt-band__cta" href="<?php echo esc_url($prompt_url); ?>"><?php echo esc_html($prompt_cta); ?> <?php echo $parchment_light ? '→' : ''; ?></a>
                    <?php else: ?>
                        <span class="hw-home-prompt-badge" role="status"><?php echo esc_html__('Prompt Coming Soon', 'default'); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($parchment_light): ?>
                    <span class="hw-home-prompt-band__deco" aria-hidden="true">
                        <svg viewBox="0 0 140 112" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
                            <defs>
                                <linearGradient id="hwHomePromptGlow" x1="92" y1="8" x2="132" y2="96" gradientUnits="userSpaceOnUse">
                                    <stop stop-color="#fff8f0" stop-opacity=".7"/>
                                    <stop offset=".55" stop-color="#ffe2c4" stop-opacity=".28"/>
                                    <stop offset="1" stop-color="#fff4e8" stop-opacity="0"/>
                                </linearGradient>
                                <radialGradient id="hwHomePromptOrb" cx="0" cy="0" r="1" gradientUnits="userSpaceOnUse" gradientTransform="translate(118 34) rotate(90) scale(18)">
                                    <stop stop-color="#fffaf4" stop-opacity=".95"/>
                                    <stop offset="1" stop-color="#fff4e8" stop-opacity="0"/>
                                </radialGradient>
                            </defs>
                            <!-- ground -->
                            <path d="M6 104h128" stroke="currentColor" stroke-opacity=".22" stroke-width="2.5" stroke-linecap="round"/>
                            <!-- ascending steps -->
                            <path d="M10 104V72h20v32H10Z" fill="currentColor" fill-opacity=".28"/>
                            <path d="M30 104V58h22v46H30Z" fill="currentColor" fill-opacity=".38"/>
                            <path d="M52 104V42h24v62H52Z" fill="currentColor" fill-opacity=".48"/>
                            <path d="M76 104V28h26v76H76Z" fill="currentColor" fill-opacity=".58"/>
                            <path d="M14 72h12M34 58h14M56 42h16M80 28h18" stroke="#fff4e8" stroke-opacity=".32" stroke-width="1.6" stroke-linecap="round"/>
                            <!-- portal arch -->
                            <path d="M98 28h36v54c0 2-1 4-3 4h-14c-2.5-14-10.5-26-19-30V28Z" fill="url(#hwHomePromptGlow)"/>
                            <path d="M98 28h36v54c0 2-1 4-3 4h-14c-2.5-14-10.5-26-19-30V28Z" stroke="currentColor" stroke-opacity=".85" stroke-width="2.6" stroke-linejoin="round"/>
                            <path d="M104 28c0-16 10-26 22-28" stroke="#fff8f0" stroke-opacity=".55" stroke-width="2" stroke-linecap="round"/>
                            <circle cx="118" cy="34" r="18" fill="url(#hwHomePromptOrb)"/>
                            <circle cx="118" cy="36" r="3.4" fill="#fffaf4" fill-opacity=".95"/>
                            <!-- soft geometric sparks -->
                            <circle cx="108" cy="18" r="1.4" fill="#fff8f0" fill-opacity=".7"/>
                            <circle cx="128" cy="22" r="1.1" fill="#fff8f0" fill-opacity=".55"/>
                            <circle cx="122" cy="12" r="0.9" fill="#fff8f0" fill-opacity=".45"/>
                            <path d="M112 70h14" stroke="#fff4e8" stroke-opacity=".35" stroke-width="1.6" stroke-linecap="round"/>
                        </svg>
                    </span>
                <?php endif; ?>
            </div>
        </section>

        <section class="hw-home-mid-row<?php echo $parchment_light ? ' hw-home-mid-row--continue-faces' : ''; ?>" aria-label="<?php echo esc_attr__('Continue reading and latest chapters', 'default'); ?>">
            <?php if ($parchment_light): ?>
                <section class="hw-home-continue-rail" aria-label="<?php echo esc_attr__('Continue reading', 'default'); ?>">
                    <div class="hw-home-continue-rail__head">
                        <h3><?php echo esc_html__('Continue Reading', 'default'); ?></h3>
                        <a class="hw-home-updates-all" href="<?php echo esc_url(home_url('/library/')); ?>"><?php echo esc_html__('View all', 'default'); ?> →</a>
                    </div>
                    <div class="hw-home-continue-rail__books">
                        <?php if (!empty($continue_shelf)): ?>
                            <?php foreach ($continue_shelf as $shelf_book) {
                                hw_home_render_continue_face_book($shelf_book);
                            } ?>
                        <?php elseif ($continue): ?>
                            <?php
                            hw_home_render_continue_face_book([
                                'title' => (string) ($continue['title'] ?? ''),
                                'url' => (string) ($continue['url'] ?? '#'),
                                'cover' => (string) ($continue['cover'] ?? ''),
                                'has_cover' => !empty($continue['cover']),
                                'last_chapter' => (string) ($continue['last_chapter'] ?? ''),
                                'progress' => $continue_progress,
                            ]);
                            ?>
                        <?php else: ?>
                            <p class="hw-home-empty"><?php echo esc_html__('Start reading a story and your progress will appear here.', 'default'); ?></p>
                        <?php endif; ?>
                    </div>
                </section>
            <?php else: ?>
            <article class="hw-home-feature-card hw-home-continue-card">
                <div class="hw-home-continue-head">
                    <h3><?php echo esc_html__('Continue Reading', 'default'); ?></h3>
                </div>
                <?php if ($continue): ?>
                    <div class="hw-home-continue-inner">
                        <a class="hw-home-continue-cover" href="<?php echo esc_url($continue['url']); ?>">
                            <?php hw_home_render_cover_media($continue); ?>
                        </a>
                        <div class="hw-home-continue-main">
                            <strong class="hw-home-continue-title"><a href="<?php echo esc_url($continue['url']); ?>"><?php echo esc_html($continue['title']); ?></a></strong>
                            <?php if (!empty($continue['author'])): ?>
                                <span class="hw-home-continue-author"><?php echo esc_html($continue['author']); ?></span>
                            <?php endif; ?>
                            <span class="hw-home-continue-badge"><?php echo esc_html($continue_last_label); ?></span>
                            <?php if (!empty($continue['last_chapter'])): ?><span class="hw-home-continue-chapter"><?php echo esc_html($continue['last_chapter']); ?></span><?php endif; ?>
                            <?php if (!empty($continue['chapter_preview'])): ?>
                                <p class="hw-home-continue-preview"><?php echo esc_html($continue['chapter_preview']); ?></p>
                            <?php endif; ?>
                            <div class="hw-home-continue-progress">
                                <div class="hw-home-continue-progress-row">
                                    <div class="hw-home-continue-progress-track"><span style="width:<?php echo esc_attr($continue_progress); ?>%;"></span></div>
                                    <span class="hw-home-continue-progress-pct"><?php echo esc_html($continue_progress); ?>%</span>
                                </div>
                            </div>
                            <?php if ($continue_read_mins > 0): ?>
                                <span class="hw-home-continue-readtime"><?php echo esc_html(sprintf(_n('~%d min left', '~%d mins left', $continue_read_mins, 'default'), $continue_read_mins)); ?></span>
                            <?php endif; ?>
                            <div class="hw-home-continue-action">
                                <a class="hw-home-btn hw-home-btn-continue" href="<?php echo esc_url($continue['url']); ?>"><?php echo esc_html__('Continue Reading', 'default'); ?></a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="hw-home-empty"><?php echo esc_html__('Start reading a story and your progress will appear here.', 'default'); ?></p>
                <?php endif; ?>
            </article>
            <?php endif; ?>

            <section class="hw-home-feature-card hw-home-latest-card">
                <div class="hw-home-updates-head-inner">
                    <h3><?php echo esc_html__('Latest Chapters', 'default'); ?></h3>
                    <a class="hw-home-updates-all" href="<?php echo esc_url(home_url('/explore/')); ?>"><?php echo esc_html__('View all →', 'default'); ?></a>
                </div>
                <?php if (!empty($recent_display)): ?>
                    <div class="hw-home-updates-list hw-home-updates-list--dense">
                        <?php
                        foreach ($recent_display as $story) {
                            if (!empty($story['_hw_update_placeholder'])) {
                                hw_home_render_placeholder_update_row((int) ($story['_slot'] ?? 0));
                            } else {
                                hw_home_render_latest_update_row($story);
                            }
                        }
                        ?>
                    </div>
                <?php else: ?>
                    <p class="hw-home-empty"><?php echo esc_html__('No recent updates yet.', 'default'); ?></p>
                <?php endif; ?>
            </section>
        </section>

        <section class="hw-home-section hw-home-section-trending">
            <div class="hw-home-section-head hw-home-section-head--split">
                <h2><?php echo esc_html__('Rising This Week', 'default'); ?></h2>
                <a class="hw-home-section-viewall" href="<?php echo esc_url(home_url('/explore/')); ?>"><?php echo esc_html__('View All', 'default'); ?> →</a>
                <?php if ($trending_low_data): ?><span class="hw-home-section-note">Dev preview: thresholds relaxed in snapshot only.</span><?php endif; ?>
            </div>
            <?php if (!empty($trending_display)): ?>
                <div class="hw-home-card-strip" data-hw-card-strip>
                    <button type="button" class="hw-home-strip-nav hw-home-strip-prev" data-hw-strip-prev aria-label="<?php echo esc_attr__('Scroll rising stories left', 'default'); ?>">‹</button>
                    <div class="hw-home-card-strip-viewport">
                        <div class="hw-home-card-grid hw-home-card-grid--scroll hw-home-card-grid--ranked"><?php
                        foreach ($trending_display as $ti => $story) {
                            hw_home_render_card($story, true, '', !empty($story['_hw_placeholder']) ? 0 : $ti + 1);
                        }
                        ?></div>
                    </div>
                    <button type="button" class="hw-home-strip-nav hw-home-strip-next" data-hw-strip-next aria-label="<?php echo esc_attr__('Scroll rising stories right', 'default'); ?>">›</button>
                </div>
            <?php else: ?>
                <div class="hw-home-empty-cta">
                    <p><?php echo esc_html__('Be the first to rise on Hearthwrite.', 'default'); ?></p>
                    <a class="hw-home-btn hw-home-btn-small" href="<?php echo esc_url(home_url('/')); ?>"><?php echo esc_html__('Start writing', 'default'); ?></a>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($parchment_light && !empty($spine_display)): ?>
        <section class="hw-home-spine-display" aria-label="<?php echo esc_attr__('Stories on the shelf', 'default'); ?>">
            <div class="hw-home-spine-display__head">
                <h2><?php echo esc_html__('On the Shelf', 'default'); ?></h2>
                <a class="hw-home-section-viewall" href="<?php echo esc_url(home_url('/explore/')); ?>"><?php echo esc_html__('Browse all', 'default'); ?> →</a>
            </div>
            <div class="hw-home-spine-display__stage">
                <div class="hw-home-spine-display__books">
                    <?php foreach ($spine_display as $spine_book) {
                        hw_home_render_spine_out_book($spine_book);
                    } ?>
                </div>
                <div class="hw-home-spine-display__contact" aria-hidden="true"></div>
                <div class="hw-home-spine-display__plank-top" aria-hidden="true"></div>
                <div class="hw-home-spine-display__plank-front" aria-hidden="true"></div>
                <div class="hw-home-spine-display__plank-shadow" aria-hidden="true"></div>
            </div>
        </section>
        <?php endif; ?>

        <section class="hw-home-community-cta">
            <div>
                <h2>A community that grows together.</h2>
                <p>Share your story, connect with readers, and build your audience on Hearthwrite.</p>
            </div>
            <a class="hw-home-btn" href="#">Join for Free</a>
        </section>

        <footer class="hw-home-footer">
            <div>Hearthwrite</div>
            <small>Where stories burn brighter.</small>
        </footer>
        <?php if ($can_rebuild): ?>
            <div class="hw-home-admin-footer-slot" aria-label="<?php echo esc_attr__('Homepage snapshot tools', 'default'); ?>">
                <div class="hw-home-admin-tools">
                    <a class="hw-home-btn hw-home-btn-small" href="<?php echo esc_url($rebuild_url); ?>">Rebuild Homepage Snapshot</a>
                    <span>featured: <?php echo esc_html((int) ($snapshot['featured_id'] ?? 0)); ?></span>
                    <span>trending: <?php echo esc_html(count((array) ($snapshot['trending_ids'] ?? []))); ?><?php if ($trending_low_data): ?>*<?php endif; ?></span>
                    <span>popular: <?php echo esc_html(count((array) ($snapshot['popular_ids'] ?? []))); ?><?php if ($popular_low_data): ?>*<?php endif; ?></span>
                    <span>gems: <?php echo esc_html(count((array) ($snapshot['hidden_gem_ids'] ?? []))); ?><?php if ($hidden_gem_low_data): ?>*<?php endif; ?></span>
                    <span>recent: <?php echo esc_html(count((array) ($snapshot['recent_ids'] ?? []))); ?></span>
                    <span>hero slides: <?php echo esc_html(count($hero_slides)); ?></span>
                    <span>hero ids: <?php echo esc_html(implode(',', array_map(static function($s){ return (int) ($s['story']['id'] ?? 0); }, $hero_slides))); ?></span>
                </div>
                <?php if (is_array($snapshot_diag)): ?>
                    <details class="hw-home-admin-diagnostics hw-home-admin-diagnostics--footer">
                        <summary>Snapshot diagnostics</summary>
                        <div class="hw-home-admin-diagnostics-grid">
                            <span>environment: <strong><?php echo esc_html((string) ($snapshot_diag['environment'] ?? 'unknown')); ?></strong></span>
                            <span>WP_DEBUG: <strong><?php echo esc_html($diag_yes_no($snapshot_diag['wp_debug'] ?? 0)); ?></strong></span>
                            <span>low-data mode: <strong><?php echo esc_html($diag_yes_no($snapshot_diag['low_data_mode'] ?? 0)); ?></strong></span>
                            <span>HW_HOME_LOW_DATA_MODE: <strong><?php echo esc_html($diag_yes_no($snapshot_diag['hw_home_low_data_mode'] ?? 0)); ?></strong></span>
                            <span>generated_at: <strong><?php echo esc_html((string) ($snapshot_diag['generated_at'] ?? '')); ?></strong></span>
                            <span>featured_id: <strong><?php echo esc_html((int) ($snapshot['featured_id'] ?? 0)); ?></strong></span>
                            <span>trending_ids (<?php echo esc_html(count((array) ($snapshot_diag['trending_ids'] ?? []))); ?>): <strong><?php echo esc_html($diag_ids($snapshot_diag['trending_ids'] ?? [])); ?></strong></span>
                            <span>popular_ids (<?php echo esc_html(count((array) ($snapshot_diag['popular_ids'] ?? []))); ?>): <strong><?php echo esc_html($diag_ids($snapshot_diag['popular_ids'] ?? [])); ?></strong></span>
                            <span>hidden_gem_ids (<?php echo esc_html(count((array) ($snapshot_diag['hidden_gem_ids'] ?? []))); ?>): <strong><?php echo esc_html($diag_ids($snapshot_diag['hidden_gem_ids'] ?? [])); ?></strong></span>
                            <span>recent_ids (<?php echo esc_html(count((array) ($snapshot_diag['recent_ids'] ?? []))); ?>): <strong><?php echo esc_html($diag_ids($snapshot_diag['recent_ids'] ?? [])); ?></strong></span>
                            <span>random_story_id: <strong><?php echo esc_html((int) ($snapshot['random_story_id'] ?? 0)); ?></strong></span>
                            <span>trending fallback: <strong><?php echo esc_html($diag_yes_no($snapshot_diag['trending_fallback_applied'] ?? 0)); ?></strong></span>
                            <span>popular fallback: <strong><?php echo esc_html($diag_yes_no($snapshot_diag['popular_fallback_applied'] ?? 0)); ?></strong></span>
                        </div>
                        <div class="hw-home-admin-table-wrap">
                            <table class="hw-home-admin-table">
                                <thead>
                                    <tr>
                                        <th>ID</th><th>Title</th><th>Momentum</th><th>Popularity</th><th>Recent Unique 7d</th><th>Recent Opens 7d</th>
                                        <th>Total Unique</th><th>Follows</th><th>Rating Count</th><th>Rating Weighted</th>
                                        <th>Trending</th><th>Popular</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($diag_rows as $row): ?>
                                    <tr>
                                        <td><?php echo esc_html((int) ($row['story_id'] ?? 0)); ?></td>
                                        <td><?php echo esc_html((string) ($row['title'] ?? '')); ?></td>
                                        <td><?php echo esc_html(number_format_i18n((float) ($row['hw_momentum_score'] ?? 0), 2)); ?></td>
                                        <td><?php echo esc_html(number_format_i18n((float) ($row['hw_popularity_score'] ?? 0), 2)); ?></td>
                                        <td><?php echo esc_html((int) ($row['hw_recent_unique_reader_count_7d'] ?? 0)); ?></td>
                                        <td><?php echo esc_html((int) ($row['hw_recent_open_count_7d'] ?? 0)); ?></td>
                                        <td><?php echo esc_html((int) ($row['hw_story_unique_reader_count'] ?? 0)); ?></td>
                                        <td><?php echo esc_html((int) ($row['follow_count'] ?? 0)); ?></td>
                                        <td><?php echo esc_html((int) ($row['rating_count'] ?? 0)); ?></td>
                                        <td><?php echo esc_html(number_format_i18n((float) ($row['rating_weighted'] ?? 0), 2)); ?></td>
                                        <td>
                                            <?php echo !empty($row['trending_gate_pass']) ? 'pass' : 'fail'; ?>
                                            <?php if (empty($row['trending_gate_pass']) && !empty($row['trending_reject_reason'])): ?>
                                                <br><small><?php echo esc_html(implode('; ', array_map('strval', (array) $row['trending_reject_reason']))); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo !empty($row['popular_gate_pass']) ? 'pass' : 'fail'; ?>
                                            <?php if (empty($row['popular_gate_pass']) && !empty($row['popular_reject_reason'])): ?>
                                                <br><small><?php echo esc_html(implode('; ', array_map('strval', (array) $row['popular_reject_reason']))); ?></small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
    </div>
    <script>
    (function () {
      var root = document.querySelector('[data-hw-featured-final-carousel]');
      if (!root) return;
      var slides = Array.prototype.slice.call(root.querySelectorAll('[data-hw-featured-slide]'));
      var dots = Array.prototype.slice.call(root.querySelectorAll('[data-hw-featured-dot]'));
      var idx = 0, t = null;
      function paint(next) {
        if (!slides.length) return;
        idx = (next + slides.length) % slides.length;
        var L = slides.length;
        slides.forEach(function (el, i) {
          el.classList.remove('is-active', 'is-prev', 'is-next', 'is-prev2', 'is-next2');
          if (L === 2) {
            if (i === idx) el.classList.add('is-active');
            else el.classList.add(i > idx ? 'is-next' : 'is-prev');
            return;
          }
          var diff = (i - idx + L) % L;
          if (diff === 0) el.classList.add('is-active');
          else if (diff === 1) el.classList.add('is-next');
          else if (diff === L - 1) el.classList.add('is-prev');
          else if (diff === 2) el.classList.add('is-next2');
          else if (diff === L - 2) el.classList.add('is-prev2');
        });
        dots.forEach(function (el, i) { el.classList.toggle('is-active', i === idx); });
      }
      function kick() {
        if (slides.length < 2) return;
        if (t) window.clearInterval(t);
        t = window.setInterval(function () { paint(idx + 1); }, 7000);
      }
      var prev = root.querySelector('[data-hw-featured-prev]');
      var next = root.querySelector('[data-hw-featured-next]');
      if (prev) prev.addEventListener('click', function () { paint(idx - 1); kick(); });
      if (next) next.addEventListener('click', function () { paint(idx + 1); kick(); });
      dots.forEach(function (el) {
        el.addEventListener('click', function () {
          var n = parseInt(el.getAttribute('data-hw-featured-dot') || '0', 10);
          paint(n); kick();
        });
      });
      paint(0);
      kick();
    })();

    (function () {
      var root = document.querySelector('[data-hw-gems]');
      if (!root) return;
      var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-hw-gem-tab]'));
      var panels = Array.prototype.slice.call(document.querySelectorAll('[data-hw-gem-panel]'));
      if (!tabs.length || !panels.length) return;
      function show(i) {
        tabs.forEach(function (el, idx) { el.classList.toggle('is-active', idx === i); });
        panels.forEach(function (el, idx) { el.classList.toggle('is-active', idx === i); });
      }
      tabs.forEach(function (el) {
        el.addEventListener('click', function () {
          var i = parseInt(el.getAttribute('data-hw-gem-tab') || '0', 10);
          show(i);
        });
      });
      show(0);
    })();

    (function () {
      function stepMove(strip, dir) {
        var viewport = strip.querySelector('.hw-home-card-strip-viewport');
        var track = strip.querySelector('.hw-home-card-grid--scroll');
        if (!viewport || !track) return;
        var gap = 14;
        var card = track.querySelector('.hw-home-card');
        var step = 184;
        if (card) {
          var r = card.getBoundingClientRect();
          step = r.width + gap;
        }
        var maxOff = Math.max(0, track.scrollWidth - viewport.clientWidth);
        var cur = parseFloat(track.getAttribute('data-hw-strip-offset') || '0') || 0;
        cur += dir * step;
        if (cur < 0) cur = 0;
        if (cur > maxOff) cur = maxOff;
        track.setAttribute('data-hw-strip-offset', String(cur));
        track.style.transform = 'translate3d(' + (-cur) + 'px,0,0)';
        var prev = strip.querySelector('[data-hw-strip-prev]');
        var next = strip.querySelector('[data-hw-strip-next]');
        if (prev) prev.disabled = cur <= 0;
        if (next) next.disabled = cur >= maxOff - 0.5;
      }
      function bindStrip(strip) {
        var track = strip.querySelector('.hw-home-card-grid--scroll');
        var prev = strip.querySelector('[data-hw-strip-prev]');
        var next = strip.querySelector('[data-hw-strip-next]');
        if (!track) return;
        track.setAttribute('data-hw-strip-offset', '0');
        track.style.transform = 'translate3d(0,0,0)';
        function clamp() {
          var viewport = strip.querySelector('.hw-home-card-strip-viewport');
          if (!viewport) return;
          var maxOff = Math.max(0, track.scrollWidth - viewport.clientWidth);
          var cur = parseFloat(track.getAttribute('data-hw-strip-offset') || '0') || 0;
          if (cur > maxOff) {
            cur = maxOff;
            track.setAttribute('data-hw-strip-offset', String(cur));
            track.style.transform = 'translate3d(' + (-cur) + 'px,0,0)';
          }
          if (prev) prev.disabled = cur <= 0;
          if (next) next.disabled = cur >= maxOff - 0.5;
        }
        if (prev) prev.addEventListener('click', function () { stepMove(strip, -1); });
        if (next) next.addEventListener('click', function () { stepMove(strip, 1); });
        window.addEventListener('resize', function () { clamp(); });
        clamp();
      }
      Array.prototype.forEach.call(document.querySelectorAll('[data-hw-card-strip]'), bindStrip);
    })();

    (function () {
      var section = document.querySelector('[data-hw-random-section]');
      if (!section) return;
      var poolEl = document.getElementById('hw-home-random-pool-json');
      var pool = [];
      try {
        pool = poolEl && poolEl.textContent ? JSON.parse(poolEl.textContent) : [];
      } catch (e) {
        pool = [];
      }
      if (!Array.isArray(pool)) pool = [];
      var card = section.matches('[data-hw-random-card]') ? section : section.querySelector('[data-hw-random-card]');
      var btn = section.querySelector('[data-hw-random-shuffle]');
      var note = section.querySelector('[data-hw-random-shuffle-note]');
      if (!card || !btn) return;
      function getCur() {
        var c = parseInt(section.getAttribute('data-hw-random-current') || '0', 10);
        if (isNaN(c) || c < 0) c = 0;
        if (c >= pool.length) c = 0;
        return c;
      }
      function setCur(i) {
        section.setAttribute('data-hw-random-current', String(i));
      }
      function apply(i) {
        var row = pool[i];
        if (!row) return;
        var cover = card.querySelector('[data-hw-random-cover]');
        var img = cover ? cover.querySelector('img') : null;
        var titleA = card.querySelector('[data-hw-random-title] a');
        var syn = card.querySelector('[data-hw-random-synopsis]');
        var metrics = card.querySelectorAll('[data-hw-random-metrics] .hw-home-metric-value');
        var cta = card.querySelector('[data-hw-random-cta]');
        var read = row.read_now_url || row.url || '#';
        var surl = row.url || '#';
        if (cover) cover.href = read;
        if (img) {
          img.src = row.cover || '';
          img.alt = row.title || '';
        }
        if (titleA) {
          titleA.href = surl;
          titleA.textContent = row.title || '';
        }
        if (syn) syn.textContent = row.excerpt || '';
        if (metrics.length > 1) {
          metrics[0].textContent = row.views_fmt != null ? String(row.views_fmt) : '';
          metrics[1].textContent = row.rating_fmt != null ? String(row.rating_fmt) : '';
        }
        if (cta) cta.href = read;
        setCur(i);
      }
      function pickNext(cur) {
        var L = pool.length;
        if (L < 2) return cur;
        var n = cur;
        var g = 0;
        while (n === cur && g++ < 40) {
          n = Math.floor(Math.random() * L);
        }
        return n;
      }
      if (pool.length < 2) {
        btn.disabled = true;
        btn.setAttribute('aria-disabled', 'true');
        if (note) note.removeAttribute('hidden');
      } else if (note) {
        note.setAttribute('hidden', 'hidden');
      }
      btn.addEventListener('click', function () {
        if (pool.length < 2 || btn.disabled) return;
        apply(pickNext(getCur()));
      });
    })();
    </script>
    <?php
    return ob_get_clean();
}

add_shortcode('hearthwrite_homepage', 'hw_homepage_shortcode');