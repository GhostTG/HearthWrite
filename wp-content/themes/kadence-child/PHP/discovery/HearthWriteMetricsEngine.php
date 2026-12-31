<?php
/**
 * Hearthwrite Metrics Engine
 * Calculates Fan Strength, Fan Loyalty, and Community Activity.
 * Hidden Gem is owned solely by hw_tracking_recalc_discovery() (see docs/stats-taxonomy.md).
 */

if (!defined('ABSPATH')) exit;

if (!defined('HW_METRICS_VERSION')) {
    define('HW_METRICS_VERSION', '1.0.0');
}
if (!defined('HW_METRICS_REALTIME_RECALC')) {
    define('HW_METRICS_REALTIME_RECALC', false);
}

/* ============================================================
   METRIC HELPERS
============================================================ */

function hw_metric_num($post_id, $key) {
    return (float) get_post_meta($post_id, $key, true);
}

function hw_metric_clamp($value, $min = 0, $max = 100) {
    return max($min, min($max, $value));
}

if (!function_exists('hw_score_to_stored')) {
    $hw_helpers_path = function_exists('kchw_hw_resolve_php_path')
        ? kchw_hw_resolve_php_path('HearthWriteHelpers.php')
        : dirname(__DIR__) . '/core/HearthWriteHelpers.php';
    if (is_readable($hw_helpers_path)) {
        require_once $hw_helpers_path;
    }
}

/**
 * Count a story's interactions from hw_reader_interactions.
 *
 * This counted story_interaction posts, which made it the one metric that would
 * silently trend to zero as types were retired from the CPT. The table has been
 * the source of truth for counts since it landed.
 *
 * @param int    $story_id
 * @param string $type '' for all types.
 * @return int
 */
function hw_metric_count_interactions($story_id, $type = '') {
    global $wpdb;

    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return 0;
    }

    $table = hw_table_name('hw_reader_interactions');
    $type = sanitize_text_field((string) $type);

    if ($type === '') {
        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM %i WHERE story_id = %d", $table, $story_id)
        );
    }

    return (int) hw_db_count_interactions($story_id, $type);
}

/**
 * Distinct readers with a fandom-signalling interaction on a story.
 *
 * @param int $story_id
 * @return int
 */
function hw_metric_count_distinct_fans($story_id) {
    global $wpdb;

    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return 0;
    }

    $table = hw_table_name('hw_reader_interactions');

    return (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(DISTINCT reader_key)
             FROM %i
             WHERE story_id = %d
               AND interaction_type IN ('follow', 'favorite', 'reader_status', 'review', 'chapter_progress')
               AND reader_key <> ''",
            $table,
            $story_id
        )
    );
}

function hw_metric_get_chapter_ids($story_id) {
    $query = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'orderby' => 'date',
        'order' => 'ASC',
        'meta_query' => [
            [
                'key' => 'story',
                'value' => $story_id,
                'compare' => '='
            ]
        ]
    ]);

    return $query->posts ?: [];
}

/* ============================================================
   STORY METRIC CALCULATION
============================================================ */

function hw_calculate_story_metrics($story_id) {
    if (!$story_id || get_post_type($story_id) !== 'story') return false;

    $followers = hw_metric_num($story_id, 'follow_count');
    $favorites = hw_metric_num($story_id, 'favorite_count');
    $ratings = hw_metric_num($story_id, 'rating_count');
    $weighted_rating = hw_metric_num($story_id, 'rating_weighted');
    $recommend_percent = hw_metric_num($story_id, 'recommend_percent');
    $total_views = hw_metric_num($story_id, 'total_views');
    $unique_views = hw_metric_num($story_id, 'unique_views');
    $time_seconds = hw_metric_num($story_id, 'hw_total_time_spent_seconds');

    $reader_status_total =
        hw_metric_num($story_id, 'want_to_read_count') +
        hw_metric_num($story_id, 'currently_reading_count') +
        hw_metric_num($story_id, 'on_hold_count') +
        hw_metric_num($story_id, 'dropped_count') +
        hw_metric_num($story_id, 'completed_count');

    $completed_count = hw_metric_num($story_id, 'completed_count');

    $chapter_ids = hw_metric_get_chapter_ids($story_id);
    $chapter_count = count($chapter_ids);

    $chapter_opens = 0;
    $chapter_completions = 0;

    foreach ($chapter_ids as $chapter_id) {
        $chapter_opens += hw_metric_num($chapter_id, 'hw_chapter_open_count');
        $chapter_completions += hw_metric_num($chapter_id, 'hw_chapter_completion_count');
    }

    $all_interactions = hw_metric_count_interactions($story_id);
    $review_interactions = hw_metric_count_interactions($story_id, 'review');

    // Distinct readers who did something that counts as fandom. This walked
    // every story_interaction post and read hw_reader_key meta off each one, to
    // count DISTINCT reader_key — one row per post to answer a GROUP BY.
    $fan_counter = hw_metric_count_distinct_fans($story_id);

    $completion_rate = $chapter_opens > 0 ? ($chapter_completions / $chapter_opens) * 100 : 0;
    $favorite_rate = $unique_views > 0 ? ($favorites / $unique_views) * 100 : 0;
    $follow_rate = $unique_views > 0 ? ($followers / $unique_views) * 100 : 0;
    $review_rate = $unique_views > 0 ? ($ratings / $unique_views) * 100 : 0;
    $avg_time_minutes = $unique_views > 0 ? ($time_seconds / 60) / $unique_views : 0;

    /**
     * Fan Strength (0–100): weighted blend of normalized sub-scores (no raw weighted sums stored).
     */
    $r_comp = min(1.0, max(0.0, $weighted_rating / 5.0));
    $nf = min(1.0, max(0.0, $favorite_rate / 100.0));
    $nl_f = min(1.0, max(0.0, $follow_rate / 100.0));
    $nl_rev = min(1.0, max(0.0, $review_rate / 100.0));
    $nl_comp = min(1.0, max(0.0, $completion_rate / 100.0));
    $nl_time = min(1.0, max(0.0, $avg_time_minutes / 60.0));
    $fan_strength = hw_score_to_stored(100.0 * (
        0.24 * $nf +
        0.20 * $nl_f +
        0.20 * $nl_rev +
        0.15 * $nl_comp +
        0.13 * $r_comp +
        0.08 * $nl_time
    ));

    /**
     * Fan Loyalty (0–100): normalized engagement blend.
     */
    $completion_ratio = $reader_status_total > 0
        ? min(1.0, max(0.0, $completed_count / max(1.0, (float) $reader_status_total)))
        : 0.0;
    $completed_norm = min(1.0, max(0.0, $completed_count / 80.0));
    $time_norm = min(1.0, max(0.0, $avg_time_minutes / 90.0));
    $follow_norm = min(1.0, max(0.0, $follow_rate / 100.0));
    $comp_norm = min(1.0, max(0.0, $completion_rate / 100.0));
    $fan_loyalty = hw_score_to_stored(100.0 * (
        0.22 * $comp_norm +
        0.18 * $completed_norm +
        0.32 * $completion_ratio +
        0.16 * $time_norm +
        0.12 * $follow_norm
    ));

    /**
     * Average Fan Strength / Loyalty (0–100): softened by reader base size.
     */
    $avg_fan_strength = $reader_status_total > 0
        ? hw_score_to_stored(100.0 * ($fan_strength / 100.0) / max(1.0, log((float) $reader_status_total + 2.0, 2.0)))
        : 0.0;

    $avg_fan_loyalty = $reader_status_total > 0
        ? hw_score_to_stored(100.0 * ($fan_loyalty / 100.0) / max(1.0, log((float) $reader_status_total + 2.0, 2.0)))
        : 0.0;

    /**
     * Community Activity (0–100): volume signals capped and weighted on 0–1 axes.
     */
    $intr_n = min(1.0, $all_interactions / 400.0);
    $rev_n = min(1.0, $review_interactions / 60.0);
    $fol_n = min(1.0, $followers / 150.0);
    $fav_n = min(1.0, $favorites / 150.0);
    $rat_n = min(1.0, $ratings / 80.0);
    $opn_n = min(1.0, $chapter_opens / 1500.0);
    $community_activity = hw_score_to_stored(100.0 * (
        0.30 * $intr_n +
        0.22 * $rev_n +
        0.16 * $fol_n +
        0.14 * $fav_n +
        0.10 * $rat_n +
        0.08 * $opn_n
    ));

    /* hw_hidden_gem_score: single writer is hw_tracking_recalc_discovery() (HearthWriteTracking1). */

    update_post_meta($story_id, 'hw_fan_strength_score', $fan_strength);
    update_post_meta($story_id, 'hw_fan_loyalty_score', $fan_loyalty);
    update_post_meta($story_id, 'hw_avg_fan_strength', $avg_fan_strength);
    update_post_meta($story_id, 'hw_avg_fan_loyalty', $avg_fan_loyalty);
    update_post_meta($story_id, 'hw_community_activity_score', $community_activity);
    update_post_meta($story_id, 'hw_metrics_last_calculated', current_time('mysql'));
	update_post_meta($story_id, 'hw_fan_counter', $fan_counter);

    return [
        'fan_strength' => $fan_strength,
        'fan_loyalty' => $fan_loyalty,
        'avg_fan_strength' => $avg_fan_strength,
        'avg_fan_loyalty' => $avg_fan_loyalty,
        'community_activity' => $community_activity,
        'hidden_gem' => hw_metric_num($story_id, 'hw_hidden_gem_score'),
    ];
}

/* ============================================================
   RECALCULATE ON IMPORTANT ACTIONS
============================================================ */

function hw_metrics_after_interaction_change($story_id) {
    // Nothing was admitted to the counters this metrics pass would read, so
    // there is nothing to recompute or mark dirty.
    if (function_exists('hw_discovery_ingest_current_allowed')
        && !hw_discovery_ingest_current_allowed($story_id, 'metrics')) {
        return;
    }
    if ($story_id && get_post_type($story_id) === 'story') {
        $realtime = (defined('HW_METRICS_REALTIME_RECALC') && HW_METRICS_REALTIME_RECALC) ? true : false;
        $realtime = (bool) apply_filters('hw_metrics_realtime_recalc_enabled', $realtime, (int) $story_id);
        if ($realtime) {
            hw_calculate_story_metrics($story_id);
        } else {
            update_post_meta((int) $story_id, 'hw_metrics_dirty', 1);
            if (function_exists('hw_tracking_dirty_queue_enqueue')) {
                hw_tracking_dirty_queue_enqueue((int) $story_id, 'metrics');
            }
        }
    }
}

function hw_metrics_recalculate_on_story_save($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (get_post_type($post_id) !== 'story') return;

    hw_calculate_story_metrics($post_id);
}
add_action('save_post_story', 'hw_metrics_recalculate_on_story_save', 30);

/* ============================================================
   AJAX MANUAL RECALCULATION
============================================================ */

/**
 * Manual metrics recalculation for a single story.
 *
 * This used to be registered `wp_ajax_nopriv_` with nothing but a nonce, so any
 * visitor who could read a story page could force arbitrary metric recomputation
 * on any story. It is now author-only: logged in, and able to edit that
 * specific story. The registry adds the rate limit.
 *
 * A capability string in the registry cannot express "edit_post on the story in
 * this request", so the object-level check lives here.
 */
function hw_ajax_recalculate_story_metrics() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;

    if (!$story_id || get_post_type($story_id) !== 'story') {
        wp_send_json_error(['message' => 'Invalid story.']);
    }

    if (!current_user_can('edit_post', $story_id)) {
        wp_send_json_error([
            'code' => 'forbidden',
            'message' => __('You cannot recalculate metrics for this story.', 'default'),
        ], 403);
    }

    $metrics = hw_calculate_story_metrics($story_id);

    wp_send_json_success($metrics);
}
add_action('wp_ajax_hw_recalculate_story_metrics', 'hw_ajax_recalculate_story_metrics');

/* ============================================================
   DIRTY-BATCH & DAILY RECALCULATION EVENTS
============================================================ */

if (!function_exists('hw_metrics_add_cron_intervals')) {
    function hw_metrics_add_cron_intervals($schedules) {
        if (!isset($schedules['fifteen_minutes'])) {
            $schedules['fifteen_minutes'] = [
                'interval' => 15 * MINUTE_IN_SECONDS,
                'display' => 'Every 15 Minutes',
            ];
        }
        return $schedules;
    }
}
add_filter('cron_schedules', 'hw_metrics_add_cron_intervals', 1);

if (!function_exists('hw_metrics_process_dirty_batch')) {
    /**
     * Drain queued `metrics` rows from `hw_dirty_queue` (plus any legacy
     * `hw_metrics_dirty` post meta) in bounded chunks under a build lock.
     *
     * @param int $limit
     * @return int Number of stories recalculated.
     */
    function hw_metrics_process_dirty_batch(int $limit = 75): int {
        $limit = max(1, min(300, $limit));
        $lock = '';
        if (function_exists('hw_build_lock_acquire')) {
            $ttl = defined('MINUTE_IN_SECONDS') ? (3 * MINUTE_IN_SECONDS) : 180;
            $lock = (string) hw_build_lock_acquire('metrics_dirty', $ttl);
            if ($lock === '') {
                return 0;
            }
        }

        try {
            $batch = [];
            if (function_exists('hw_tracking_dirty_queue_claim')) {
                $batch = hw_tracking_dirty_queue_claim('metrics', $limit);
            }
            $remaining = $limit - count($batch);
            if ($remaining > 0) {
                $legacy = get_posts([
                    'post_type' => 'story',
                    'post_status' => 'publish',
                    'posts_per_page' => $remaining,
                    'fields' => 'ids',
                    'no_found_rows' => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                    'meta_key' => 'hw_metrics_dirty',
                    'meta_value' => '1',
                ]);
                foreach ((array) $legacy as $lsid) {
                    $lsid = absint($lsid);
                    if ($lsid > 0 && !in_array($lsid, $batch, true)) {
                        $batch[] = $lsid;
                    }
                }
            }
            if (empty($batch)) {
                return 0;
            }
            if (function_exists('update_meta_cache')) {
                update_meta_cache('post', $batch);
            }
            $processed = 0;
            foreach ($batch as $story_id) {
                hw_calculate_story_metrics((int) $story_id);
                delete_post_meta((int) $story_id, 'hw_metrics_dirty');
                $processed++;
            }
            return $processed;
        } finally {
            if ($lock !== '' && function_exists('hw_build_lock_release')) {
                hw_build_lock_release('metrics_dirty', $lock);
            }
        }
    }
}

function hw_schedule_metrics_dirty_cron() {
    if (!wp_next_scheduled('hw_metrics_process_dirty_cron')) {
        wp_schedule_event(time() + 120, 'fifteen_minutes', 'hw_metrics_process_dirty_cron');
    }
}
add_action('init', 'hw_schedule_metrics_dirty_cron', 25);
add_action('hw_metrics_process_dirty_cron', static function (): void {
    hw_metrics_process_dirty_batch(75);
});

function hw_schedule_daily_metrics_recalc() {
    if (!wp_next_scheduled('hw_daily_metrics_recalc')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'hw_daily_metrics_recalc');
    }
}
add_action('wp', 'hw_schedule_daily_metrics_recalc');

function hw_run_daily_metrics_recalc() {
    $lock = '';
    if (function_exists('hw_build_lock_acquire')) {
        $ttl = defined('MINUTE_IN_SECONDS') ? (10 * MINUTE_IN_SECONDS) : 600;
        $lock = (string) hw_build_lock_acquire('metrics_daily', $ttl);
        if ($lock === '') {
            return 0;
        }
    }

    try {
        $page_size = 100;
        $max_pages = 500;
        $processed = 0;
        for ($paged = 1; $paged <= $max_pages; $paged++) {
            $ids = get_posts([
                'post_type' => 'story',
                'post_status' => 'publish',
                'posts_per_page' => $page_size,
                'paged' => $paged,
                'orderby' => 'ID',
                'order' => 'ASC',
                'fields' => 'ids',
                'no_found_rows' => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);
            $ids = array_values(array_filter(array_map('absint', (array) $ids)));
            if (empty($ids)) {
                break;
            }
            if (function_exists('update_meta_cache')) {
                update_meta_cache('post', $ids);
            }
            foreach ($ids as $story_id) {
                hw_calculate_story_metrics($story_id);
                delete_post_meta($story_id, 'hw_metrics_dirty');
                $processed++;
            }
            if (count($ids) < $page_size) {
                break;
            }
        }
        return $processed;
    } finally {
        if ($lock !== '' && function_exists('hw_build_lock_release')) {
            hw_build_lock_release('metrics_daily', $lock);
        }
    }
}
add_action('hw_daily_metrics_recalc', 'hw_run_daily_metrics_recalc');

/* ============================================================
   SHORTCODE FOR DEBUGGING OPTIONAL
============================================================ */

function hw_metrics_debug_shortcode($atts = []) {
    $atts = shortcode_atts([
        'id' => get_the_ID(),
    ], $atts);

    $story_id = absint($atts['id']);

    if (!$story_id || get_post_type($story_id) !== 'story') {
        return '';
    }

    $metrics = [
        'fan_strength' => hw_metric_num($story_id, 'hw_fan_strength_score'),
        'fan_loyalty' => hw_metric_num($story_id, 'hw_fan_loyalty_score'),
        'avg_fan_strength' => hw_metric_num($story_id, 'hw_avg_fan_strength'),
        'avg_fan_loyalty' => hw_metric_num($story_id, 'hw_avg_fan_loyalty'),
        'community_activity' => hw_metric_num($story_id, 'hw_community_activity_score'),
        'hidden_gem' => hw_metric_num($story_id, 'hw_hidden_gem_score'),
    ];

    return '<pre class="hw-metrics-debug">' . esc_html(print_r($metrics, true)) . '</pre>';
}
add_shortcode('hw_metrics_debug', 'hw_metrics_debug_shortcode');