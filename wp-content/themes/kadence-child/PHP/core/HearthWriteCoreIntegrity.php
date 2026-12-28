<?php
/**
 * HearthWrite Core Integrity — dedupe, recounting, guest-to-user merge, admin repair.
 * Loaded by HearthWriteCoreFoundation.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @param mixed $story_id
 * @return mixed
 */
function hw_dedupe_follow_interactions($story_id = 0) {
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    $story_id_int = (int) $story_id;

    if ($story_id_int > 0) {
        $before_rows = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT t.story_id, t.reader_key
                    FROM %i t
                    WHERE t.interaction_type = 'follow' AND t.story_id = %d
                    GROUP BY t.story_id, t.reader_key
                    HAVING COUNT(*) > 1
                ) d",
                $table,
                $story_id_int
            )
        );

        $deleted_rows = (int) $wpdb->query(
            $wpdb->prepare(
                "DELETE t1 FROM %i t1
                 INNER JOIN %i t2
                    ON t1.story_id = t2.story_id
                   AND t1.reader_key = t2.reader_key
                   AND t1.interaction_type = t2.interaction_type
                   AND t1.id > t2.id
                 WHERE t1.interaction_type = 'follow' AND t1.story_id = %d",
                $table,
                $table,
                $story_id_int
            )
        );

        $after_rows = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT t.story_id, t.reader_key
                    FROM %i t
                    WHERE t.interaction_type = 'follow' AND t.story_id = %d
                    GROUP BY t.story_id, t.reader_key
                    HAVING COUNT(*) > 1
                ) d",
                $table,
                $story_id_int
            )
        );
    } else {
        $before_rows = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT t.story_id, t.reader_key
                    FROM %i t
                    WHERE t.interaction_type = 'follow'
                    GROUP BY t.story_id, t.reader_key
                    HAVING COUNT(*) > 1
                ) d",
                $table
            )
        );

        $deleted_rows = (int) $wpdb->query(
            $wpdb->prepare(
                "DELETE t1 FROM %i t1
                 INNER JOIN %i t2
                    ON t1.story_id = t2.story_id
                   AND t1.reader_key = t2.reader_key
                   AND t1.interaction_type = t2.interaction_type
                   AND t1.id > t2.id
                 WHERE t1.interaction_type = 'follow'",
                $table,
                $table
            )
        );

        $after_rows = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT t.story_id, t.reader_key
                    FROM %i t
                    WHERE t.interaction_type = 'follow'
                    GROUP BY t.story_id, t.reader_key
                    HAVING COUNT(*) > 1
                ) d",
                $table
            )
        );
    }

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

/**
 * @return void
 */
function hw_run_follow_dedupe_once() {
    $done = function_exists('hw_boot_flag_get')
        ? hw_boot_flag_get('follow_dedupe_v1_done', 'hw_follow_dedupe_v1_done', '')
        : get_option('hw_follow_dedupe_v1_done');
    if ($done === '1') return;
    $result = hw_dedupe_follow_interactions(0);
    update_option('hw_follow_dedupe_v1_done', '1', true);
    if (function_exists('hw_boot_flag_set')) {
        hw_boot_flag_set('follow_dedupe_v1_done', '1');
    }
    if (defined('HW_TRACKING_DEBUG_REQUEST_LOGS') && constant('HW_TRACKING_DEBUG_REQUEST_LOGS')) {
        error_log('[HW follow dedupe] ' . wp_json_encode($result));
    }
}
add_action('init', 'hw_run_follow_dedupe_once', 30);

/**
 * @return mixed
 */
function hw_integrity_debug_enabled() {
    $flag = defined('HW_TRACKING_DEBUG_REQUEST_LOGS') && constant('HW_TRACKING_DEBUG_REQUEST_LOGS');
    return (bool) apply_filters('hw_integrity_debug_logs', $flag);
}

/**
 * @param string $message
 * @param array<string,mixed>|mixed $data
 * @return void
 */
function hw_integrity_log($message, $data = []) {
    if (!hw_integrity_debug_enabled()) return;
    hw_log('info', 'integrity', $message, is_array($data) ? $data : ['data' => $data]);
}

/**
 * @param mixed $story_id
 * @param mixed $type
 * @return mixed
 */
function hw_dedupe_interaction_rows_by_type($type, $story_id = 0) {
    global $wpdb;
    $type = sanitize_text_field((string) $type);
    if ($type === '') return ['before' => 0, 'deleted' => 0, 'after' => 0];
    $table = hw_table_name('hw_reader_interactions');
    $story_id_int = (int) $story_id;

    if ($story_id_int > 0) {
        $before = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT t.story_id, t.reader_key
                    FROM %i t
                    WHERE t.interaction_type = %s AND t.story_id = %d
                    GROUP BY t.story_id, t.reader_key
                    HAVING COUNT(*) > 1
                ) d",
                $table,
                $type,
                $story_id_int
            )
        );
        $deleted = (int) $wpdb->query(
            $wpdb->prepare(
                "DELETE t1 FROM %i t1
                 INNER JOIN %i t2
                    ON t1.story_id = t2.story_id
                   AND t1.reader_key = t2.reader_key
                   AND t1.interaction_type = t2.interaction_type
                   AND t1.id > t2.id
                 WHERE t1.interaction_type = %s AND t1.story_id = %d",
                $table,
                $table,
                $type,
                $story_id_int
            )
        );
        $after = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT t.story_id, t.reader_key
                    FROM %i t
                    WHERE t.interaction_type = %s AND t.story_id = %d
                    GROUP BY t.story_id, t.reader_key
                    HAVING COUNT(*) > 1
                ) d",
                $table,
                $type,
                $story_id_int
            )
        );
    } else {
        $before = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT t.story_id, t.reader_key
                    FROM %i t
                    WHERE t.interaction_type = %s
                    GROUP BY t.story_id, t.reader_key
                    HAVING COUNT(*) > 1
                ) d",
                $table,
                $type
            )
        );
        $deleted = (int) $wpdb->query(
            $wpdb->prepare(
                "DELETE t1 FROM %i t1
                 INNER JOIN %i t2
                    ON t1.story_id = t2.story_id
                   AND t1.reader_key = t2.reader_key
                   AND t1.interaction_type = t2.interaction_type
                   AND t1.id > t2.id
                 WHERE t1.interaction_type = %s",
                $table,
                $table,
                $type
            )
        );
        $after = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM (
                    SELECT t.story_id, t.reader_key
                    FROM %i t
                    WHERE t.interaction_type = %s
                    GROUP BY t.story_id, t.reader_key
                    HAVING COUNT(*) > 1
                ) d",
                $table,
                $type
            )
        );
    }
    return ['before' => $before, 'deleted' => $deleted, 'after' => $after];
}

/**
 * @param mixed $story_id
 * @return mixed
 */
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

/**
 * @param mixed $story_id
 * @return mixed
 */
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

/**
 * @param mixed $story_id
 * @return mixed
 */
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

/**
 * @param mixed $story_id
 * @param mixed $types
 * @return mixed
 */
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
 * @param mixed $guest_key
 * @param mixed $user_key
 * @return mixed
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


/**
 * @param mixed $user
 * @param mixed $user_login
 * @return void
 */
function hw_merge_guest_identity_on_login($user_login, $user) {
    if (!($user instanceof WP_User)) return;
    $guest_key = !empty($_COOKIE['hw_guest_key']) ? sanitize_text_field(wp_unslash((string) $_COOKIE['hw_guest_key'])) : '';
    if ($guest_key === '' || strpos($guest_key, 'guest_') !== 0) return;
    $user_key = 'user_' . (int) $user->ID;
    $result = hw_merge_reader_identity($guest_key, $user_key);
    hw_integrity_log('identity-merge', ['guest' => $guest_key, 'user' => $user_key, 'result' => $result]);
}
add_action('wp_login', 'hw_merge_guest_identity_on_login', 20, 2);

/* ============================================================
   ADMIN MANUAL RECALCULATION
============================================================ */

/**
 * @param mixed $post_id
 * @return void
 */
function hw_admin_recalculate_story_on_save($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (get_post_type($post_id) !== 'story') return;

    hw_recalculate_all_story_aggregates($post_id);
}
add_action('save_post_story', 'hw_admin_recalculate_story_on_save');

/**
 * @param mixed $story_id
 * @return mixed
 */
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

/**
 * @return void
 */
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
