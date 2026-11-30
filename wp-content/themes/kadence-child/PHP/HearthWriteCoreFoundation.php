<?php
/**
 * HearthWrite Core Foundation â€” interactions, reader identity, AJAX, custom lists.
 * Loaded by HearthWriteCoreSystems.php (do not require directly unless bootstrapping).
 */
if (!defined('ABSPATH')) {
    exit;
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
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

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
            "SELECT * FROM %i WHERE story_id = %d AND interaction_type = %s AND reader_key = %s LIMIT 1",
            $table,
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

/**
 * @param string $message
 * @param array<string,mixed>|mixed $data
 */
function hw_integrity_log($message, $data = []) {
    if (!hw_integrity_debug_enabled()) return;
    hw_log('info', 'integrity', $message, is_array($data) ? $data : ['data' => $data]);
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
    $updated = 0;

    foreach (hw_review_all_handles((int) $story_id) as $review_id) {
        $review_id = (int) $review_id;
        $up = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE review_id=%d AND vote_value=1", $votes_table, $review_id));
        $down = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE review_id=%d AND vote_value=-1", $votes_table, $review_id));
        hw_review_set_vote_counts($review_id, $up, $down);
        $updated++;
    }

    return ['reviews' => $updated];
}

/**
 * Every review handle, from the store and from any legacy CPT post.
 *
 * Reviews live in hw_story_reviews now, but the CPT is held read-only for one
 * release, so anything that iterates "all reviews" has to see both. Once the
 * CPT is archived this collapses to hw_review_store_story_ids().
 *
 * @param int $story_id 0 for sitewide.
 * @return int[]
 */
function hw_review_all_handles($story_id = 0) {
    $story_id = (int) $story_id;

    $handles = $story_id > 0
        ? hw_review_store_story_ids($story_id)
        : hw_review_store_all_ids();

    $query = [
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'meta_query' => [
            ['key' => 'interaction_type', 'value' => 'review', 'compare' => '='],
        ],
    ];
    if ($story_id > 0) {
        $query['meta_query'][] = ['key' => 'interaction_story', 'value' => $story_id, 'compare' => '='];
    }
    $legacy = new WP_Query($query);

    // A backfilled review keeps its post ID as its handle, so the union
    // deduplicates rather than double-counting.
    return array_values(array_unique(array_map('intval', array_merge(
        $handles,
        (array) ($legacy->posts ?: [])
    ))));
}

/**
 * Every review handle authored by a user, across both backends.
 *
 * @param int $user_id
 * @return int[]
 */
function hw_review_handles_for_user($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return [];
    }

    $handles = [];
    foreach (hw_review_store_rows_for_user($user_id) as $row) {
        $handles[] = (int) $row['review_id'];
    }

    $legacy = get_posts([
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'meta_query' => [
            ['key' => 'interaction_type', 'value' => 'review', 'compare' => '='],
            ['key' => 'hw_user_id', 'value' => $user_id, 'compare' => '='],
        ],
    ]);

    return array_values(array_unique(array_map('intval', array_merge($handles, (array) $legacy))));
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
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE chapter_id=%d", $likes_table, $chapter_id));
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

/**
 * Move every trace of a guest reader onto their account.
 *
 * The per-table SQL lives in hw_reader_keyed_stores(); this walks it. Before
 * the registry this was eleven hand-written blocks covering ten of seventeen
 * reader-keyed tables, and the seven it missed were simply lost on login.
 *
 * @see wp-content/themes/kadence-child/PHP/HearthWriteReaderStores.php
 */
function hw_merge_reader_identity($guest_key, $user_key) {
    global $wpdb;
    $guest_key = sanitize_text_field((string) $guest_key);
    $user_key = sanitize_text_field((string) $user_key);
    if ($guest_key === '' || $user_key === '' || $guest_key === $user_key) return ['merged' => 0];

    $merged = ['merged' => 0, 'stores' => []];

    if (function_exists('hw_reader_keyed_stores')) {
        foreach (hw_reader_keyed_stores() as $name => $store) {
            $moved = (int) hw_reader_store_merge($store, $guest_key, $user_key);
            if ($moved > 0) {
                $merged['stores'][$name] = $moved;
                $merged['merged'] += $moved;
            }
        }
    }

    if (function_exists('hw_tracking_table') && function_exists('hw_tracking_recount_story_unique_readers')) {
        // The merge can leave unique-reader meta counting the same person twice;
        // resync from the marks that now carry the user key.
        $marks_tbl = hw_tracking_table('hw_tracking_marks');
        $affected = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT story_id FROM %i WHERE reader_key = %s AND story_id > 0",
            $marks_tbl,
            $user_key
        ));
        foreach ((array) $affected as $sid) {
            hw_tracking_recount_story_unique_readers((int) $sid);
        }
    }

    // Legacy dual-model tail: the story_interaction CPT is still written
    // alongside hw_reader_interactions and is retired in Phase 2.2.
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
            "SELECT id FROM %i WHERE chapter_id = %d AND reader_key = %s LIMIT 1",
            $table,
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
            "SELECT id, vote_value FROM %i WHERE review_id = %d AND reader_key = %s LIMIT 1",
            $table,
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

    // Types retired from the CPT get a table row and no post. The event still
    // fires so recent-event, discovery recalc and progression see the same
    // signal they always did; the handle is simply 0.
    if (!hw_interactions_cpt_writes_enabled($type)) {
        hw_db_upsert_interaction($story_id, $type, $reader_key, '', 0);
        do_action('hw_interaction_event', (int) $story_id, sanitize_text_field($type), 'added', 0);
        return 0;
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
        if ($type === 'review' && function_exists('hw_review_find')) {
            $stored = hw_review_find($story_id, $reader_key);
            if (!empty($stored)) {
                hw_review_delete((int) $stored['review_id']);
            }
        }
    }

    if ($story_id > 0 && $type !== '') {
        $status = $type === 'reader_status'
            ? sanitize_text_field((string) get_post_meta($post_id, 'interaction_reader_status', true))
            : '';
        hw_interaction_apply_removal_effects($story_id, $type, $post_id, $status);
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

    $review_ids = hw_review_all_handles((int) $story_id);

    $count = 0;
    $overall_sum = 0;
    $category_sum = ['story' => 0.0, 'characters' => 0.0, 'worldbuilding' => 0.0, 'writing' => 0.0, 'pacing' => 0.0];
    $category_count = ['story' => 0, 'characters' => 0, 'worldbuilding' => 0, 'writing' => 0, 'pacing' => 0];
    $subcategory_sum = 0;
    $subcategory_count = 0;
    $recommend_count = 0;
    $not_recommend_count = 0;

    foreach ($review_ids as $interaction_id) {
        $overall = (float) hw_review_field($interaction_id, 'interaction_rating_overall');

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
            $value = (float) hw_review_field($interaction_id, $field);
            if ($value > 0) {
                $category_sum[$label] += $value;
                $category_count[$label]++;
                $subcategory_sum += $value;
                $subcategory_count++;
            }
        }

        $recommend = hw_review_field($interaction_id, 'interaction_recommend');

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
    // Presence is a table question, not a post question: a follow written after
    // the CPT retirement has no post ID for hw_find_interaction() to return.
    $has_follow = !empty(hw_db_get_interaction($story_id, 'follow', $reader_key));
    $has_favorite = !empty(hw_db_get_interaction($story_id, 'favorite', $reader_key));

    if ($has_follow || $has_favorite) {
        if ($has_follow) {
            hw_remove_interaction($story_id, 'follow', $reader_key);
        }
        if ($has_favorite) {
            hw_remove_interaction($story_id, 'favorite', $reader_key);
        }
        $active = false;
    } else {
        hw_create_interaction($story_id, 'follow', $reader_key);
        $active = true;
    }

    // The follow itself always persists. Only its contribution to public counts
    // is gated, and the gate also stops the hw_interaction_event fan-out that
    // used to slip past this handler into recent-event and discovery recalc.
    $scored = !function_exists('hw_discovery_ingest_current_allowed')
        || hw_discovery_ingest_current_allowed($story_id, 'follow_toggle');

    if ($scored) {
        hw_set_int_meta($story_id, 'follow_count', hw_db_count_interactions($story_id, 'follow'));
        hw_set_int_meta($story_id, 'favorite_count', hw_db_count_interactions($story_id, 'favorite'));
    }

    $payload = [
        'active' => $active,
        'type' => 'follow',
        'follow_count' => hw_story_public_follow_count($story_id),
    ];
    if (!$scored) {
        $payload['calling_quarantine'] = 1;
    }

    hw_json_success($payload);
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
    $old_status = hw_reader_status_value($story_id, $reader_key);

    // Shelf status is the reader's own; the per-status public tallies are gated.
    $scored = !function_exists('hw_discovery_ingest_current_allowed')
        || hw_discovery_ingest_current_allowed($story_id, 'reader_status');

    if ($status === 'none') {
        // hw_remove_interaction normally decrements via apply_removal_effects.
        // Legacy CPT rows can omit interaction_reader_status meta, so the count
        // never moves — patch that miss when $old_status was known and scored.
        $old_key = ($old_status !== '' && $scored) ? ($old_status . '_count') : '';
        $count_before = $old_key !== '' ? hw_get_int_meta($story_id, $old_key) : null;
        hw_remove_interaction($story_id, 'reader_status', $reader_key);
        if ($old_key !== '' && $count_before !== null && hw_get_int_meta($story_id, $old_key) === $count_before) {
            hw_set_int_meta($story_id, $old_key, $count_before - 1);
        }
    } else {
        $existing_row = hw_db_get_interaction($story_id, 'reader_status', $reader_key);
        $interaction_id = (int) ($existing_row['interaction_post_id'] ?? 0);
        if (empty($existing_row)) {
            $interaction_id = hw_create_interaction($story_id, 'reader_status', $reader_key);
        }
        if ($interaction_id > 0) {
            update_post_meta($interaction_id, 'interaction_reader_status', $status);
        }
        hw_db_upsert_interaction($story_id, 'reader_status', $reader_key, $status, (int) $interaction_id);
        if ($old_status !== $status && $scored) {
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

    // View counts are ranking inputs, so a quarantined reader's visit is
    // recorded as an interaction row but withheld from the public totals.
    $scored = !function_exists('hw_discovery_ingest_current_allowed')
        || hw_discovery_ingest_current_allowed($story_id, 'story_view');

    if ($scored) {
        hw_set_int_meta($story_id, 'total_views', hw_get_int_meta($story_id, 'total_views') + 1);
    }

    $reader_key = hw_current_user_or_guest_key();
    $unique_key = 'hw_viewed_story_' . $story_id;

    $already_viewed = isset($_COOKIE[$unique_key]);

    if (!$already_viewed) {
        setcookie($unique_key, '1', time() + MONTH_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN);

        if ($scored) {
            hw_set_int_meta($story_id, 'unique_views', hw_get_int_meta($story_id, 'unique_views') + 1);
        }

        if (empty(hw_db_get_interaction($story_id, 'view', $reader_key))) {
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

    // Reviews are table-backed. The legacy post, when one exists, keeps its meta
    // in step so a rollback to the previous release still reads a correct review.
    $legacy_post_id = hw_find_interaction($story_id, 'review', $reader_key);
    $is_new_review = empty(hw_review_find($story_id, $reader_key)) && !$legacy_post_id;

    $fields = [
        'interaction_rating_overall',
        'interaction_rating_story',
        'interaction_rating_characters',
        'interaction_rating_worldbuilding',
        'interaction_rating_writing',
        'interaction_rating_pacing'
    ];

    $update = [];
    foreach ($fields as $field) {
        if (isset($_POST[$field])) {
            $update[$field] = hw_clean_rating($_POST[$field]);
        }
    }

    if (isset($_POST['interaction_recommend'])) {
        $recommend = sanitize_text_field($_POST['interaction_recommend']);
        $update['interaction_recommend'] = $recommend === '1' ? '1' : '0';
    }

    if (isset($_POST['interaction_review'])) {
        $update['interaction_review'] = wp_kses_post($_POST['interaction_review']);
    }

    $interaction_id = hw_review_upsert($story_id, $reader_key, $update, (int) $legacy_post_id);
    if ($interaction_id <= 0) {
        hw_json_fail('Could not save review.');
    }

    // Keep the interactions table row in step so counts and the identity merge
    // see the review, then mirror to the legacy post while it still exists.
    hw_db_upsert_interaction($story_id, 'review', $reader_key, '', (int) $legacy_post_id);
    if ($legacy_post_id > 0) {
        foreach ($update as $meta_key => $value) {
            update_post_meta((int) $legacy_post_id, $meta_key, $value);
        }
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

if (!function_exists('hw_react_ui_qa_mode')) {
    /**
     * QA query: ?hw_ui=react|php for manage_options, or logged-in users when WP_DEBUG.
     *
     * @return string ''|'react'|'php'
     */
    function hw_react_ui_qa_mode() {
        if (!isset($_GET['hw_ui'])) {
            return '';
        }
        $mode = sanitize_key((string) wp_unslash($_GET['hw_ui']));
        if ($mode !== 'react' && $mode !== 'php') {
            return '';
        }
        $allowed = current_user_can('manage_options');
        if (!$allowed && defined('WP_DEBUG') && WP_DEBUG && is_user_logged_in()) {
            $allowed = true;
        }
        return $allowed ? $mode : '';
    }
}

if (!function_exists('hw_react_flag_enabled')) {
    /**
     * Shared React island flag: QA query, then HW_* constant, then filter (default on).
     *
     * @param string $constant_name e.g. HW_HOMEPAGE_REACT
     * @param string $filter_name   e.g. hw_homepage_react_enabled
     */
    function hw_react_flag_enabled($constant_name, $filter_name) {
        $qa = hw_react_ui_qa_mode();
        if ($qa === 'php') {
            return false;
        }
        if ($qa === 'react') {
            return true;
        }
        if (is_string($constant_name) && $constant_name !== '' && defined($constant_name)) {
            return (bool) constant($constant_name);
        }
        return (bool) apply_filters($filter_name, true);
    }
}

if (!function_exists('hw_core_frontend_data_needed')) {
    /**
     * HearthwriteCore is for PHP story/chapter/library/profile/social rooms.
     * React hubs localize their own nonce â€” skip the extra script there.
     */
    function hw_core_frontend_data_needed() {
        if (is_admin()) {
            return false;
        }
        if (is_singular(['story', 'chapter'])) {
            return true;
        }
        if (function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            return true;
        }
        if (function_exists('hw_homepage_react_shell_active') && hw_homepage_react_shell_active()) {
            return false;
        }
        if (function_exists('hw_explore_react_shell_active') && hw_explore_react_shell_active()) {
            return false;
        }
        if (function_exists('hw_collections_react_shell_active') && hw_collections_react_shell_active()) {
            return false;
        }
        $space = isset($_GET['hw_space']) ? sanitize_key((string) wp_unslash($_GET['hw_space'])) : '';
        if ($space === '' && function_exists('hw_communities_react_shell_active') && hw_communities_react_shell_active()) {
            return false;
        }
        if (function_exists('hw_feed_react_shell_active') && hw_feed_react_shell_active()) {
            return false;
        }
        if (function_exists('hw_messages_react_enabled') && hw_messages_react_enabled()
            && function_exists('hw_messages_is_page') && hw_messages_is_page()) {
            return false;
        }
        if (function_exists('hw_notifications_react_enabled') && hw_notifications_react_enabled()
            && function_exists('hw_notifications_is_page') && hw_notifications_is_page()) {
            return false;
        }
        if (function_exists('hw_library_react_shell_active') && hw_library_react_shell_active()) {
            return false;
        }
        return true;
    }
}

function hw_enqueue_core_frontend_data() {
    if (!hw_core_frontend_data_needed()) {
        return;
    }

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
        $wpdb->prepare("SELECT id, label, created_at FROM %i WHERE reader_key = %s ORDER BY created_at ASC", $lists_table, $reader_key),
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
   REVIEW VOTE SYSTEM: UPVOTE / DOWNVOTE / NET SCORE
============================================================ */

function hw_find_review_vote($review_id) {
    $reader_key = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
    $row = hw_db_get_review_vote((int) $review_id, $reader_key);
    return !empty($row) ? (int) $row['vote_value'] : 0;
}

function hw_recalculate_review_vote_score($review_id) {
    $up = (int) hw_review_field($review_id, 'hw_review_upvote_count');
    $down = (int) hw_review_field($review_id, 'hw_review_downvote_count');
    return ['up' => $up, 'down' => $down, 'net' => $up - $down];
}

function hw_ajax_vote_review() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('vote_review', 40, 60);
    }

    $review_id = isset($_POST['review_id']) ? absint($_POST['review_id']) : 0;
    $vote_value = isset($_POST['vote_value']) ? intval($_POST['vote_value']) : 0;

    // A review handle now resolves against hw_story_reviews or, for one release,
    // a legacy CPT post. hw_review_get() answers for both.
    $review = $review_id > 0 ? hw_review_get($review_id) : null;
    if (empty($review)) {
        wp_send_json_error(['message' => 'Invalid review.']);
    }

    if (!in_array($vote_value, [1, -1], true)) {
        wp_send_json_error(['message' => 'Invalid vote.']);
    }

    $reader_key = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
    $row = hw_db_get_review_vote($review_id, $reader_key);
    $old_vote = !empty($row) ? (int) $row['vote_value'] : 0;
    $up = (int) ($review['upvote_count'] ?? 0);
    $down = (int) ($review['downvote_count'] ?? 0);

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
    hw_review_set_vote_counts($review_id, $up, $down);
    $score = ['up' => $up, 'down' => $down, 'net' => $up - $down];

    $story_id = (int) ($review['story_id'] ?? 0);
    $uid = function_exists('hw_ratings_review_user_id') ? hw_ratings_review_user_id($review_id) : 0;
    if ($story_id > 0 && function_exists('hw_schedule_story_rating_recalculation')) {
        hw_schedule_story_rating_recalculation($story_id);
        if ($uid > 0 && function_exists('hw_recalculate_reviewer_profile')) {
            hw_recalculate_reviewer_profile($uid);
        }
    }
    do_action('hw_review_voted', $review_id, $uid, $active, $score);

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
