<?php
/**
 * Hearthwrite trust-based rating system (V1).
 * Weighted public scores, reviewer profiles, Bayesian confidence, bounded modifiers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_RATINGS_STORAGE_VERSION')) {
    define('HW_RATINGS_STORAGE_VERSION', '1.0.0');
}
if (!defined('HW_RATINGS_BAYES_M')) {
    define('HW_RATINGS_BAYES_M', 20);
}
if (!defined('HW_RATINGS_SITEWIDE_FALLBACK')) {
    define('HW_RATINGS_SITEWIDE_FALLBACK', 4.0);
}
if (!defined('HW_RATINGS_CATEGORY_MIN_DISPLAY')) {
    define('HW_RATINGS_CATEGORY_MIN_DISPLAY', 5);
}
if (!defined('HW_RATINGS_WEIGHT_MIN')) {
    define('HW_RATINGS_WEIGHT_MIN', 0.25);
}
if (!defined('HW_RATINGS_WEIGHT_MAX')) {
    define('HW_RATINGS_WEIGHT_MAX', 2.0);
}

/**
 * @return array<string, string> slug => post meta key
 */
function hw_ratings_category_meta_map() {
    return [
        'overall' => 'interaction_rating_overall',
        'story' => 'interaction_rating_story',
        'characters' => 'interaction_rating_characters',
        'worldbuilding' => 'interaction_rating_worldbuilding',
        'writing' => 'interaction_rating_writing',
        'pacing' => 'interaction_rating_pacing',
    ];
}

function hw_ratings_install_tables() {
    global $wpdb;
    if (get_option('hw_ratings_storage_version') === HW_RATINGS_STORAGE_VERSION) {
        return;
    }
    if (!function_exists('hw_table_name')) {
        return;
    }

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $table = hw_table_name('hw_reviewer_profiles');

    $sql = "CREATE TABLE {$table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        rating_count INT UNSIGNED NOT NULL DEFAULT 0,
        written_review_count INT UNSIGNED NOT NULL DEFAULT 0,
        avg_rating_given DECIMAL(4,2) DEFAULT NULL,
        rating_variance DECIMAL(6,4) DEFAULT NULL,
        consensus_drift DECIMAL(6,4) DEFAULT NULL,
        predictive_accuracy DECIMAL(6,4) DEFAULT NULL,
        review_helpfulness DECIMAL(6,4) DEFAULT NULL,
        engagement_correlation DECIMAL(6,4) DEFAULT NULL,
        extremity_bias DECIMAL(6,4) DEFAULT NULL,
        genre_bias_json LONGTEXT NULL,
        reviewer_trust_score DECIMAL(6,4) NOT NULL DEFAULT 1.0000,
        last_recalculated DATETIME DEFAULT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_user (user_id),
        KEY idx_trust (reviewer_trust_score),
        KEY idx_updated (updated_at)
    ) {$charset};";

    dbDelta($sql);
    update_option('hw_ratings_storage_version', HW_RATINGS_STORAGE_VERSION, false);
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

function hw_ratings_clamp($value, $min, $max) {
    return max((float) $min, min((float) $max, (float) $value));
}

function hw_ratings_review_user_id($review_id) {
    $review_id = (int) $review_id;
    $uid = (int) hw_review_field($review_id, 'hw_user_id');
    if ($uid > 0) {
        return $uid;
    }
    $reader_key = sanitize_text_field((string) hw_review_field($review_id, 'hw_reader_key'));
    if (strpos($reader_key, 'user_') === 0) {
        return absint(substr($reader_key, 5));
    }
    return 0;
}
/** Sticky exclusion: quarantined claim reviews, or the story author's own review. */
function hw_ratings_review_is_quarantined($review_id, $story_id = 0) {
    $review_id = (int) $review_id;
    $story_id = absint($story_id);
    if ($review_id <= 0) {
        return false;
    }
    if (function_exists('hw_review_is_store_handle') && hw_review_is_store_handle($review_id)) {
        $flag = (string) hw_review_field($review_id, 'hw_calling_score_quarantined');
        if ($flag === '1' || $flag === 'true') {
            return true;
        }
    } else {
        $flag = get_post_meta($review_id, 'hw_calling_score_quarantined', true);
        if ($flag === '1' || $flag === 1 || $flag === true) {
            return true;
        }
    }
    if ($story_id <= 0) {
        return false;
    }
    $ids = get_post_meta($story_id, 'hw_rating_quarantined_review_ids', true);
    if (is_array($ids) && in_array($review_id, array_map('intval', $ids), true)) {
        return true;
    }
    $uid = hw_ratings_review_user_id($review_id);
    $author_id = (int) get_post_field('post_author', $story_id);
    return $author_id > 0 && $uid === $author_id;
}

function hw_ratings_mark_review_quarantined($story_id, $review_id) {
    $story_id = absint($story_id);
    $review_id = absint($review_id);
    if ($story_id <= 0 || $review_id <= 0) {
        return;
    }
    if (!(function_exists('hw_review_is_store_handle') && hw_review_is_store_handle($review_id))) {
        update_post_meta($review_id, 'hw_calling_score_quarantined', '1');
    }
    $ids = get_post_meta($story_id, 'hw_rating_quarantined_review_ids', true);
    if (!is_array($ids)) {
        $ids = [];
    }
    $ids[] = $review_id;
    $ids = array_values(array_unique(array_map('intval', $ids)));
    update_post_meta($story_id, 'hw_rating_quarantined_review_ids', $ids);
}

function hw_ratings_published_chapter_count($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return 0;
    }
    if (function_exists('hw_explore_count_published_chapters')) {
        return max(0, (int) hw_explore_count_published_chapters($story_id));
    }
    $q = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'meta_query' => [['key' => 'story', 'value' => $story_id, 'compare' => '=']],
        'no_found_rows' => false,
    ]);
    return (int) $q->found_posts;
}

/**
 * Progress ratio 0.0–1.0 for engagement modifier input.
 */
function hw_get_user_story_progress_ratio($user_id, $story_id, $reader_key = '') {
    $story_id = (int) $story_id;
    $user_id = (int) $user_id;
    $total = hw_ratings_published_chapter_count($story_id);
    if ($total <= 0) {
        return 0.0;
    }

    if ($reader_key === '' && $user_id > 0) {
        $reader_key = 'user_' . $user_id;
    }
    $reader_key = sanitize_text_field((string) $reader_key);

    if ($reader_key !== '' && function_exists('hw_tracking_table')) {
        global $wpdb;
        $marks = hw_tracking_table('hw_tracking_marks');
        $completed = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT chapter_id) FROM %i
             WHERE story_id = %d AND reader_key = %s AND mark_type = 'hw_chapter_completed_reader_keys' AND chapter_id > 0",
            $marks,
            $story_id,
            $reader_key
        ));
        if ($completed > 0) {
            return min(1.0, $completed / $total);
        }
    }

    if ($reader_key !== '' && function_exists('hw_find_interaction')) {
        $pid = (int) hw_find_interaction($story_id, 'chapter_progress', $reader_key);
        if ($pid > 0) {
            $last_id = (int) get_post_meta($pid, 'last_read_chapter_id', true);
            if ($last_id > 0 && function_exists('hw_tracking_chapter_order')) {
                $order = (int) hw_tracking_chapter_order($last_id, $story_id);
                if ($order > 0) {
                    return min(1.0, $order / $total);
                }
            }
            $completed_meta = get_post_meta($pid, 'completed_chapters', true);
            if (is_array($completed_meta) && !empty($completed_meta)) {
                return min(1.0, count(array_unique(array_map('absint', $completed_meta))) / $total);
            }
        }
    }

    return 0.0;
}

/**
 * Soft engagement curve — verified readers carry full weight; true 0-chapter
 * drive-by ratings are steeply dampened (0.30 floor; 0.40 with written review).
 * @param float $ratio
 * @param bool  $has_written
 * @return float
 */
function hw_ratings_engagement_modifier_from_ratio($ratio, $has_written = false) {
    $r = hw_ratings_clamp($ratio, 0.0, 1.0);
    if ($r <= 0.0) {
        return $has_written ? 0.40 : 0.30;
    }
    if ($r <= 0.05) {
        return 0.70;
    }
    if ($r <= 0.10) {
        return 0.85;
    }
    if ($r <= 0.25) {
        return 0.90;
    }
    if ($r <= 0.50) {
        return 1.00;
    }
    if ($r <= 0.75) {
        return 1.10;
    }
    return 1.20;
}

function hw_ratings_review_quality_modifier($review_id) {
    $review_id = (int) $review_id;
    $up = (int) hw_review_field($review_id, 'hw_review_upvote_count');
    $down = (int) hw_review_field($review_id, 'hw_review_downvote_count');
    $net = $up - $down;

    if ($net < 0) {
        return max(0.85, 1.0 + ($net * 0.02));
    }
    if ($net <= 0) {
        return 1.0;
    }
    return 1.0 + min(0.35, log(1.0 + $net) / 10.0);
}

function hw_ratings_get_reviewer_profile_row($user_id) {
    global $wpdb;
    $user_id = (int) $user_id;
    if ($user_id <= 0 || !function_exists('hw_table_name')) {
        return null;
    }
    $table = hw_table_name('hw_reviewer_profiles');
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE user_id = %d LIMIT 1", $table, $user_id), ARRAY_A);
}

function hw_ratings_ensure_reviewer_profile($user_id) {
    global $wpdb;
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return null;
    }
    $existing = hw_ratings_get_reviewer_profile_row($user_id);
    if (!empty($existing['id'])) {
        return $existing;
    }
    $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');
    $table = hw_table_name('hw_reviewer_profiles');
    $wpdb->insert(
        $table,
        [
            'user_id' => $user_id,
            'rating_count' => 0,
            'written_review_count' => 0,
            'reviewer_trust_score' => 1.0,
            'created_at' => $now,
            'updated_at' => $now,
        ],
        ['%d', '%d', '%d', '%f', '%s', '%s']
    );
    return hw_ratings_get_reviewer_profile_row($user_id);
}

function hw_get_reviewer_trust_score($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return 0.85;
    }

    hw_ratings_ensure_reviewer_profile($user_id);
    $row = hw_ratings_get_reviewer_profile_row($user_id);
    // Only trust the cached column after hw_recalculate_reviewer_profile() has populated it.
    if (!empty($row['last_recalculated']) && !empty($row['reviewer_trust_score'])) {
        return hw_ratings_clamp((float) $row['reviewer_trust_score'], 0.50, 1.50);
    }

    $trust = 1.0;
    $user = get_userdata($user_id);
    if ($user && !empty($user->user_registered)) {
        $age_days = max(0, (time() - strtotime($user->user_registered)) / DAY_IN_SECONDS);
        if ($age_days > 30) {
            $trust += 0.05;
        }
        if ($age_days > 180) {
            $trust += 0.05;
        }
    }

    $written = (int) ($row['written_review_count'] ?? 0);
    if ($written >= 5) {
        $trust += 0.05;
    }
    if ($written >= 25) {
        $trust += 0.05;
    }

    $help = isset($row['review_helpfulness']) ? (float) $row['review_helpfulness'] : 0.0;
    if ($help > 0.55) {
        $trust += min(0.15, ($help - 0.5) * 0.3);
    }

    $community_rep = (int) get_user_meta($user_id, 'hw_community_reputation', true);
    if ($community_rep >= 10) {
        $trust += min(0.20, log10(max(10, $community_rep)) * 0.06);
    }

    $variance = isset($row['rating_variance']) ? (float) $row['rating_variance'] : null;
    $rating_count = (int) ($row['rating_count'] ?? 0);
    if ($rating_count >= 10 && $variance !== null && $variance < 0.05) {
        $trust -= 0.10;
    }

    $extremity = isset($row['extremity_bias']) ? (float) $row['extremity_bias'] : 0.0;
    if ($extremity > 0.65) {
        $trust -= min(0.25, ($extremity - 0.65) * 0.5);
    }

    return hw_ratings_clamp($trust, 0.50, 1.50);
}

function hw_calculate_consistency_modifier($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return 1.0;
    }

    $row = hw_ratings_get_reviewer_profile_row($user_id);
    $count = (int) ($row['rating_count'] ?? 0);
    if ($count < 10) {
        return 1.0;
    }

    $avg = isset($row['avg_rating_given']) ? (float) $row['avg_rating_given'] : 0.0;
    $variance = isset($row['rating_variance']) ? (float) $row['rating_variance'] : null;

    if ($variance !== null && $variance < 0.04) {
        if ($avg >= 4.8 || $avg <= 1.2) {
            return 0.90;
        }
        return 0.95;
    }

    $help = isset($row['review_helpfulness']) ? (float) $row['review_helpfulness'] : 0.0;
    if ($help > 0.6 && $count >= 15) {
        return 1.05;
    }

    return 1.0;
}

function hw_calculate_anti_spam_modifier($review_id, $story_id, $user_id) {
    $modifier = 1.0;
    $user_id = (int) $user_id;
    $story_id = (int) $story_id;
    $review_id = (int) $review_id;

    if ($user_id > 0) {
        $user = get_userdata($user_id);
        if ($user && !empty($user->user_registered)) {
            $age_hours = max(0, (time() - strtotime($user->user_registered)) / HOUR_IN_SECONDS);
            if ($age_hours < 24) {
                $modifier *= 0.85;
            } elseif ($age_hours < 72) {
                $modifier *= 0.92;
            }
        }
    } else {
        $modifier *= 0.90;
    }

    $reader_key = sanitize_text_field((string) hw_review_field($review_id, 'hw_reader_key'));
    $has_written = trim((string) hw_review_field($review_id, 'interaction_review')) !== '';
    $progress = hw_get_user_story_progress_ratio($user_id, $story_id, $reader_key);

    if (!$has_written && $progress < 0.05) {
        $modifier *= 0.88;
    }

    if ($user_id > 0) {
        global $wpdb;
        $recent = 0;
        if (function_exists('hw_review_store_table')) {
            $rev_table = hw_review_store_table();
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rev_table)) === $rev_table) {
                $recent = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM %i
                     WHERE user_id = %d AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)",
                    $rev_table,
                    $user_id
                ));
            }
        }
        if ($recent === 0 && function_exists('hw_table_name')) {
            $table = hw_table_name('hw_reader_interactions');
            $recent = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM %i
                 WHERE reader_key = %s AND interaction_type = 'review' AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)",
                $table,
                'user_' . $user_id
            ));
        }
        if ($recent >= 8) {
            $modifier *= 0.60;
        } elseif ($recent >= 5) {
            $modifier *= 0.80;
        }
    }

    return hw_ratings_clamp($modifier, 0.35, 1.00);
}

/**
 * Central review weight (V1).
 *
 * @return array{final_weight:float,trust_score:float,engagement_modifier:float,review_quality_modifier:float,consistency_modifier:float,anti_spam_modifier:float,debug:array}
 */
function hw_calculate_review_weight($review_id, $story_id, $user_id) {
    $review_id = (int) $review_id;
    $story_id = (int) $story_id;
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        $user_id = hw_ratings_review_user_id($review_id);
    }

    $reader_key = sanitize_text_field((string) hw_review_field($review_id, 'hw_reader_key'));
    $written_text = trim(wp_strip_all_tags((string) hw_review_field($review_id, 'interaction_review')));
    $has_written = strlen($written_text) >= 40;

    $progress = hw_get_user_story_progress_ratio($user_id, $story_id, $reader_key);

    $engagement_modifier = hw_ratings_engagement_modifier_from_ratio($progress, $has_written);
    $trust_score = hw_get_reviewer_trust_score($user_id);
    $review_quality_modifier = hw_ratings_review_quality_modifier($review_id);
    $consistency_modifier = hw_calculate_consistency_modifier($user_id);
    $anti_spam_modifier = hw_calculate_anti_spam_modifier($review_id, $story_id, $user_id);

    // Mild recency modifier (1.00 within 180d, tapering gently to 0.85 past 365d).
    $recency_modifier = 1.0;
    $created_raw = (string) hw_review_field($review_id, 'created_at');
    $created_ts = $created_raw !== '' ? strtotime($created_raw) : 0;
    if ($created_ts > 0) {
        $age_days = max(0.0, (time() - $created_ts) / DAY_IN_SECONDS);
        if ($age_days > 180.0) {
            $recency_modifier = max(0.85, 1.0 - (($age_days - 180.0) / 185.0) * 0.15);
        }
    }

    $final = $trust_score * $engagement_modifier * $review_quality_modifier * $consistency_modifier * $anti_spam_modifier * $recency_modifier;
    $final = hw_ratings_clamp($final, HW_RATINGS_WEIGHT_MIN, HW_RATINGS_WEIGHT_MAX);

    return [
        'final_weight' => round($final, 4),
        'trust_score' => round($trust_score, 4),
        'engagement_modifier' => round($engagement_modifier, 4),
        'review_quality_modifier' => round($review_quality_modifier, 4),
        'consistency_modifier' => round($consistency_modifier, 4),
        'anti_spam_modifier' => round($anti_spam_modifier, 4),
        'recency_modifier' => round($recency_modifier, 4),
        'debug' => [
            'progress_ratio' => round($progress, 4),
            'user_id' => $user_id,
            'reader_key' => $reader_key,
            'has_written_review' => $has_written,
        ],
    ];
}

function hw_get_sitewide_rating_average() {
    $cached = get_option('hw_ratings_sitewide_average_v1', null);
    if (is_array($cached) && isset($cached['value'], $cached['expires']) && (int) $cached['expires'] > time()) {
        return (float) $cached['value'];
    }

    global $wpdb;
    $avg = $wpdb->get_var(
        "SELECT AVG(CAST(pm.meta_value AS DECIMAL(6,3)))
         FROM {$wpdb->postmeta} pm
         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE p.post_type = 'story' AND p.post_status = 'publish'
           AND pm.meta_key = 'hw_raw_rating_overall'
           AND CAST(pm.meta_value AS DECIMAL(6,3)) > 0"
    );
    $value = ($avg !== null && (float) $avg > 0) ? (float) $avg : (float) HW_RATINGS_SITEWIDE_FALLBACK;

    update_option('hw_ratings_sitewide_average_v1', [
        'value' => round($value, 3),
        'expires' => time() + 6 * HOUR_IN_SECONDS,
    ], false);

    return $value;
}

function hw_ratings_clear_sitewide_average_cache() {
    delete_option('hw_ratings_sitewide_average_v1');
}

/**
 * @return int[] review handles
 */
function hw_ratings_story_review_ids($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return [];
    }
    return hw_review_all_handles($story_id);
}

function hw_ratings_sync_legacy_story_meta($story_id, $breakdown, $rating_count, $recommend_count, $not_recommend_count) {
    $story_id = (int) $story_id;
    $overall = $breakdown['overall'] ?? ['raw' => 0, 'weighted' => 0, 'count' => 0];

    $public = (float) get_post_meta($story_id, 'hw_weighted_rating_overall', true);
    $raw = (float) ($overall['raw'] ?? 0);

    update_post_meta($story_id, 'rating_weighted', round($public, 2));
    if (function_exists('hw_set_int_meta')) {
        hw_set_int_meta($story_id, 'rating_count', (int) $rating_count);
    } else {
        update_post_meta($story_id, 'rating_count', (int) $rating_count);
    }

    $legacy_sum = 0.0;
    foreach (hw_ratings_story_review_ids($story_id) as $rid) {
        $v = (float) hw_review_field($rid, 'interaction_rating_overall');
        if (function_exists('hw_is_valid_rating_value') ? hw_is_valid_rating_value($v) : $v > 0) {
            $legacy_sum += $v;
        }
    }
    update_post_meta($story_id, 'hw_rating_overall_sum', round($legacy_sum, 4));

    foreach (['story', 'characters', 'worldbuilding', 'writing', 'pacing'] as $label) {
        $cat = $breakdown[$label] ?? ['raw' => 0, 'count' => 0];
        $cnt = (int) ($cat['count'] ?? 0);
        $raw_cat = (float) ($cat['raw'] ?? 0);
        update_post_meta($story_id, 'hw_rating_' . $label . '_count', $cnt);
        update_post_meta($story_id, 'hw_rating_' . $label . '_sum', round($raw_cat * max(1, $cnt), 4));
        update_post_meta($story_id, 'rating_' . $label . '_average', $cnt > 0 ? round($raw_cat, 2) : 0);
    }

    $sub_sum = 0.0;
    $sub_count = 0;
    foreach (['story', 'characters', 'worldbuilding', 'writing', 'pacing'] as $label) {
        $cnt = (int) get_post_meta($story_id, 'hw_rating_' . $label . '_count', true);
        if ($cnt > 0) {
            $sub_sum += (float) get_post_meta($story_id, 'hw_rating_' . $label . '_sum', true);
            $sub_count += $cnt;
        }
    }
    update_post_meta($story_id, 'rating_subcategory_composite', $sub_count > 0 ? round($sub_sum / $sub_count, 2) : 0);

    if (function_exists('hw_set_int_meta')) {
        hw_set_int_meta($story_id, 'recommend_count', (int) $recommend_count);
        hw_set_int_meta($story_id, 'not_recommend_count', (int) $not_recommend_count);
    }
    $rec_total = (int) $recommend_count + (int) $not_recommend_count;
    update_post_meta($story_id, 'recommend_percent', $rec_total > 0 ? round(($recommend_count / $rec_total) * 100, 1) : 0);
}

/**
 * Recalculate trust-weighted story ratings and persist meta.
 */
function hw_recalculate_story_ratings($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0 || !function_exists('hw_is_story') || !hw_is_story($story_id)) {
        return ['ok' => false];
    }

    $categories = array_keys(hw_ratings_category_meta_map());
    $raw_sums = array_fill_keys($categories, 0.0);
    $raw_counts = array_fill_keys($categories, 0);
    $weighted_sums = array_fill_keys($categories, 0.0);
    $weighted_weight_totals = array_fill_keys($categories, 0.0);

    $recommend_count = 0;
    $not_recommend_count = 0;
    $written_review_count = 0;
    $rating_count = 0;

    $review_ids = hw_ratings_story_review_ids($story_id);

    // Burst / brigading anomaly detection: >= 5 suspicious ratings (young account < 7d or 0 chapters read) in 2h.
    $burst_cutoff = time() - (2 * HOUR_IN_SECONDS);
    $burst_suspect_ids = [];
    foreach ($review_ids as $cand_rid) {
        if (hw_ratings_review_is_quarantined($cand_rid, $story_id)) {
            continue;
        }
        $c_at = (string) hw_review_field($cand_rid, 'created_at');
        $c_ts = $c_at !== '' ? strtotime($c_at) : 0;
        if ($c_ts < $burst_cutoff) {
            continue;
        }
        $c_uid = hw_ratings_review_user_id($cand_rid);
        $c_rk = sanitize_text_field((string) hw_review_field($cand_rid, 'hw_reader_key'));
        $young = false;
        if ($c_uid > 0) {
            $u_obj = get_userdata($c_uid);
            if ($u_obj && !empty($u_obj->user_registered)) {
                $young = ((time() - strtotime($u_obj->user_registered)) < (7 * DAY_IN_SECONDS));
            }
        } else {
            $young = true;
        }
        $zero_read = (hw_get_user_story_progress_ratio($c_uid, $story_id, $c_rk) <= 0.0);
        if ($young || $zero_read) {
            $burst_suspect_ids[$cand_rid] = true;
        }
    }
    $burst_active = (count($burst_suspect_ids) >= 5);
    if ($burst_active) {
        update_post_meta($story_id, 'hw_rating_burst_flagged_at', current_time('mysql'));
    }

    foreach ($review_ids as $review_id) {
        if (hw_ratings_review_is_quarantined($review_id, $story_id)) {
            continue;
        }
        $map = hw_ratings_category_meta_map();
        // Use hw_review_field() so table-backed hw_story_reviews rows are always read accurately.
        $overall_val = (float) hw_review_field($review_id, $map['overall']);
        $has_overall = function_exists('hw_is_valid_rating_value')
            ? hw_is_valid_rating_value($overall_val)
            : ($overall_val > 0);

        $recommend = hw_review_field($review_id, 'interaction_recommend');
        if ($recommend === '1' || $recommend === 1 || $recommend === true || $recommend === 'yes') {
            $recommend_count++;
        } elseif ($recommend !== '' && $recommend !== -1 && $recommend !== '-1') {
            $not_recommend_count++;
        }

        if (trim((string) hw_review_field($review_id, 'interaction_review')) !== '') {
            $written_review_count++;
        }

        if (!$has_overall) {
            continue;
        }

        $rating_count++;
        $user_id = hw_ratings_review_user_id($review_id);
        $weight_data = hw_calculate_review_weight($review_id, $story_id, $user_id);
        $w = (float) $weight_data['final_weight'];
        if ($burst_active && isset($burst_suspect_ids[$review_id])) {
            $w = max(0.10, $w * 0.25);
        }

        foreach ($categories as $slug) {
            $val = (float) hw_review_field($review_id, $map[$slug]);
            if ($slug !== 'overall' && !function_exists('hw_is_valid_rating_value')) {
                if ($val <= 0) {
                    continue;
                }
            } elseif ($slug !== 'overall' && !hw_is_valid_rating_value($val)) {
                continue;
            }
            if ($slug === 'overall' && !$has_overall) {
                continue;
            }

            $raw_sums[$slug] += $val;
            $raw_counts[$slug]++;
            $weighted_sums[$slug] += $val * $w;
            $weighted_weight_totals[$slug] += $w;
        }
    }

    $breakdown = [];
    foreach ($categories as $slug) {
        $rc = (int) $raw_counts[$slug];
        $raw_avg = $rc > 0 ? $raw_sums[$slug] / $rc : 0.0;
        $ww = (float) $weighted_weight_totals[$slug];
        $weighted_avg = $ww > 0 ? $weighted_sums[$slug] / $ww : 0.0;
        $breakdown[$slug] = [
            'raw' => round($raw_avg, 2),
            'weighted' => round($weighted_avg, 2),
            'count' => $rc,
        ];
    }

    $overall_weighted_avg = (float) ($breakdown['overall']['weighted'] ?? 0);
    $weighted_count = (float) $weighted_weight_totals['overall'];
    // Dynamic Bayesian M: scales from 8 in early catalog up to HW_RATINGS_BAYES_M (20) at maturity.
    $site_rc_p50 = function_exists('hw_ranking_site_metric_percentile_value')
        ? (float) hw_ranking_site_metric_percentile_value('rating_count', 'p50')
        : 0.0;
    $m = $site_rc_p50 > 0
        ? min((float) HW_RATINGS_BAYES_M, max(8.0, round($site_rc_p50 * 1.5, 1)))
        : 8.0;
    $prior = hw_get_sitewide_rating_average();

    if ($weighted_count > 0) {
        $public_score = ($weighted_count / ($weighted_count + $m)) * $overall_weighted_avg
            + ($m / ($weighted_count + $m)) * $prior;
    } else {
        $public_score = 0.0;
    }

    $confidence = $m > 0 ? min(1.0, $weighted_count / $m) : 0.0;

    update_post_meta($story_id, 'hw_raw_rating_overall', round((float) ($breakdown['overall']['raw'] ?? 0), 2));
    update_post_meta($story_id, 'hw_weighted_rating_overall', round($public_score, 2));
    update_post_meta($story_id, 'hw_rating_confidence', round($confidence, 4));
    update_post_meta($story_id, 'hw_rating_count', (int) $rating_count);
    update_post_meta($story_id, 'hw_weighted_rating_count', round($weighted_count, 2));
    update_post_meta($story_id, 'hw_review_count', (int) $written_review_count);
    update_post_meta($story_id, 'hw_rating_breakdown_json', wp_json_encode($breakdown));
    update_post_meta($story_id, 'hw_rating_last_recalculated', function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql'));

    hw_ratings_sync_legacy_story_meta($story_id, $breakdown, $rating_count, $recommend_count, $not_recommend_count);

    if (defined('WP_DEBUG') && WP_DEBUG && $rating_count > 0) {
        error_log(sprintf('[HW ratings] story_id=%d public=%.2f raw=%.2f confidence=%.2f count=%d', $story_id, $public_score, (float) ($breakdown['overall']['raw'] ?? 0), $confidence, $rating_count));
    }

    return [
        'ok' => true,
        'story_id' => $story_id,
        'public_score' => round($public_score, 2),
        'confidence' => round($confidence, 4),
        'rating_count' => $rating_count,
        'breakdown' => $breakdown,
    ];
}

function hw_recalculate_reviewer_profile($user_id) {
    global $wpdb;
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return false;
    }

    hw_ratings_ensure_reviewer_profile($user_id);
    $table = hw_table_name('hw_reviewer_profiles');

    $reviews = hw_review_handles_for_user($user_id);

    $ratings = [];
    $written = 0;
    $net_helpful = 0;
    $help_samples = 0;

    foreach ($reviews as $rid) {
        $overall = (float) hw_review_field($rid, 'interaction_rating_overall');
        if (function_exists('hw_is_valid_rating_value') ? hw_is_valid_rating_value($overall) : $overall > 0) {
            $ratings[] = $overall;
        }
        if (trim((string) hw_review_field($rid, 'interaction_review')) !== '') {
            $written++;
        }
        $up = (int) hw_review_field($rid, 'hw_review_upvote_count');
        $down = (int) hw_review_field($rid, 'hw_review_downvote_count');
        $net_helpful += max(0, $up - $down);
        $help_samples++;
    }

    $count = count($ratings);
    $avg = $count > 0 ? array_sum($ratings) / $count : null;
    $variance = null;
    if ($count >= 2) {
        $mean = $avg;
        $sq = 0.0;
        foreach ($ratings as $r) {
            $sq += ($r - $mean) ** 2;
        }
        $variance = $sq / $count;
    }

    $extremity = 0.0;
    if ($count >= 5 && $avg !== null) {
        $extremity = min(1.0, abs($avg - 3.0) / 2.0);
    }

    $helpfulness = $help_samples > 0 ? min(1.0, max(0.0, 0.5 + ($net_helpful / max(1, $help_samples * 5)))) : 0.5;

    $trust = 1.0;
    $user = get_userdata($user_id);
    if ($user && !empty($user->user_registered)) {
        $age_days = max(0, (time() - strtotime($user->user_registered)) / DAY_IN_SECONDS);
        if ($age_days > 30) {
            $trust += 0.05;
        }
        if ($age_days > 180) {
            $trust += 0.05;
        }
    }
    if ($written >= 5) {
        $trust += 0.05;
    }
    if ($written >= 25) {
        $trust += 0.05;
    }
    if ($helpfulness > 0.55) {
        $trust += min(0.15, ($helpfulness - 0.5) * 0.3);
    }
    // Community reputation (topics/replies + received upvotes/reactions) boosts review weight.
    $community_rep = (int) get_user_meta($user_id, 'hw_community_reputation', true);
    if ($community_rep >= 10) {
        $trust += min(0.20, log10(max(10, $community_rep)) * 0.06);
    }
    if ($count >= 10 && $variance !== null && $variance < 0.05) {
        $trust -= 0.10;
    }
    if ($extremity > 0.65) {
        $trust -= min(0.25, ($extremity - 0.65) * 0.5);
    }
    $trust = hw_ratings_clamp($trust, 0.50, 1.50);

    $now = function_exists('hw_now_mysql') ? hw_now_mysql() : current_time('mysql');
    $wpdb->update(
        $table,
        [
            'rating_count' => $count,
            'written_review_count' => $written,
            'avg_rating_given' => $avg !== null ? round($avg, 2) : null,
            'rating_variance' => $variance !== null ? round($variance, 4) : null,
            'consensus_drift' => 0.0,
            'predictive_accuracy' => 0.0,
            'review_helpfulness' => round($helpfulness, 4),
            'engagement_correlation' => 0.0,
            'extremity_bias' => round($extremity, 4),
            'genre_bias_json' => wp_json_encode(new stdClass()),
            'reviewer_trust_score' => round($trust, 4),
            'last_recalculated' => $now,
            'updated_at' => $now,
        ],
        ['user_id' => $user_id],
        ['%d', '%d', '%f', '%f', '%f', '%f', '%f', '%f', '%f', '%s', '%f', '%s', '%s'],
        ['%d']
    );

    return true;
}

function hw_schedule_story_rating_recalculation($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return;
    }
    if (!wp_next_scheduled('hw_ratings_recalc_story_event', [$story_id])) {
        wp_schedule_single_event(time() + 120, 'hw_ratings_recalc_story_event', [$story_id]);
    }
}

add_action('hw_ratings_recalc_story_event', static function ($story_id) {
    hw_recalculate_story_ratings((int) $story_id);
}, 10, 1);

/**
 * After review submit/edit/delete — recalc story + reviewer profile.
 */
function hw_ratings_after_review_changed($story_id, $review_id = 0) {
    $story_id = (int) $story_id;
    $review_id = (int) $review_id;
    if ($story_id <= 0) {
        return;
    }

    if ($review_id > 0) {
        $uid = hw_ratings_review_user_id($review_id);
        $quarantined = false;
        if ($uid > 0 && function_exists('hw_discovery_ingest_evaluate')) {
            $quarantined = !hw_discovery_ingest_evaluate($uid, $story_id);
        } elseif ($uid > 0 && function_exists('hw_calling_score_quarantine')) {
            $quarantined = (bool) hw_calling_score_quarantine($uid, $story_id);
        }
        if ($quarantined) {
            hw_ratings_mark_review_quarantined($story_id, $review_id);
        }
    }

    hw_recalculate_story_ratings($story_id);

    $uid = $review_id > 0 ? hw_ratings_review_user_id($review_id) : 0;
    if ($uid > 0) {
        hw_recalculate_reviewer_profile($uid);
    }
}

/**
 * Public display payload for templates (reads meta only).
 */
function hw_ratings_public_display($story_id) {
    $story_id = (int) $story_id;
    $score = (float) get_post_meta($story_id, 'hw_weighted_rating_overall', true);
    if ($score <= 0) {
        $score = (float) get_post_meta($story_id, 'rating_weighted', true);
    }
    $count = (int) get_post_meta($story_id, 'hw_rating_count', true);
    if ($count <= 0) {
        $count = (int) get_post_meta($story_id, 'rating_count', true);
    }
    $confidence = (float) get_post_meta($story_id, 'hw_rating_confidence', true);
    $raw = (float) get_post_meta($story_id, 'hw_raw_rating_overall', true);

    $subtitle = sprintf(
        /* translators: %d: number of ratings */
        __('Based on %d ratings · confidence-adjusted', 'default'),
        $count
    );
    if ($confidence > 0 && $confidence < 0.45) {
        $subtitle = __('Early rating — still stabilizing', 'default');
    }

    $breakdown = [];
    $json = (string) get_post_meta($story_id, 'hw_rating_breakdown_json', true);
    if ($json !== '') {
        $decoded = json_decode($json, true);
        if (is_array($decoded)) {
            $breakdown = $decoded;
        }
    }

    return [
        'score' => $score,
        'count' => $count,
        'confidence' => $confidence,
        'raw' => $raw,
        'subtitle' => $subtitle,
        'breakdown' => $breakdown,
        'is_low_confidence' => ($confidence > 0 && $confidence < 0.45),
    ];
}

/* ============================================================
   ADMIN / BATCH TOOLS
============================================================ */

function hw_ratings_admin_menu() {
    add_management_page(
        __('Hearthwrite Ratings', 'default'),
        __('HW Ratings', 'default'),
        'manage_options',
        'hw-ratings-tools',
        'hw_ratings_admin_screen'
    );
}
add_action('admin_menu', 'hw_ratings_admin_menu');

function hw_ratings_admin_screen() {
    if (!current_user_can('manage_options')) {
        return;
    }
    echo '<div class="wrap"><h1>Hearthwrite Ratings</h1>';
    echo '<p>' . esc_html__('Batch recalculation tools. Avoid running on production during peak traffic.', 'default') . '</p>';
    echo '<ul>';
    echo '<li><a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=hw_ratings_recalc_sitewide'), 'hw_ratings_admin')) . '">Refresh sitewide average cache</a></li>';
    echo '<li><a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=hw_ratings_recalc_all_stories'), 'hw_ratings_admin')) . '">Recalculate all story ratings (batched)</a></li>';
    echo '<li><a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=hw_ratings_recalc_all_reviewers'), 'hw_ratings_admin')) . '">Recalculate all reviewer profiles (batched)</a></li>';
    echo '</ul>';
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('hw_ratings_recalc_story');
    echo '<input type="hidden" name="action" value="hw_ratings_recalc_story" />';
    echo '<p><label>Story ID <input type="number" name="story_id" min="1" required /></label> ';
    submit_button(__('Recalculate story', 'default'), 'secondary', 'submit', false);
    echo '</p></form></div>';
}

function hw_ratings_admin_recalc_story_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_ratings_recalc_story');
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if ($story_id > 0) {
        hw_recalculate_story_ratings($story_id);
    }
    wp_safe_redirect(add_query_arg('hw_ratings_done', '1', admin_url('tools.php?page=hw-ratings-tools')));
    exit;
}
add_action('admin_post_hw_ratings_recalc_story', 'hw_ratings_admin_recalc_story_action');

function hw_ratings_admin_recalc_sitewide_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_ratings_admin');
    hw_ratings_clear_sitewide_average_cache();
    hw_get_sitewide_rating_average();
    wp_safe_redirect(admin_url('tools.php?page=hw-ratings-tools&hw_ratings_sitewide=1'));
    exit;
}
add_action('admin_post_hw_ratings_recalc_sitewide', 'hw_ratings_admin_recalc_sitewide_action');

function hw_ratings_admin_recalc_all_stories_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_ratings_admin');
    $offset = isset($_GET['offset']) ? absint($_GET['offset']) : 0;
    $batch = 25;
    $q = new WP_Query([
        'post_type' => 'story',
        'post_status' => 'publish',
        'posts_per_page' => $batch,
        'offset' => $offset,
        'fields' => 'ids',
        'orderby' => 'ID',
        'order' => 'ASC',
        'no_found_rows' => false,
    ]);
    foreach (($q->posts ?: []) as $sid) {
        hw_recalculate_story_ratings((int) $sid);
    }
    $done = $offset + count($q->posts ?: []) >= (int) $q->found_posts;
    if (!$done && !empty($q->posts)) {
        wp_safe_redirect(add_query_arg([
            'offset' => $offset + $batch,
        ], wp_nonce_url(admin_url('admin-post.php?action=hw_ratings_recalc_all_stories'), 'hw_ratings_admin')));
        exit;
    }
    hw_ratings_clear_sitewide_average_cache();
    hw_get_sitewide_rating_average();
    wp_safe_redirect(admin_url('tools.php?page=hw-ratings-tools&hw_ratings_all_stories=1'));
    exit;
}
add_action('admin_post_hw_ratings_recalc_all_stories', 'hw_ratings_admin_recalc_all_stories_action');

function hw_ratings_admin_recalc_all_reviewers_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_ratings_admin');
    $users = get_users(['fields' => 'ID', 'number' => 50]);
    foreach ($users as $uid) {
        hw_recalculate_reviewer_profile((int) $uid);
    }
    wp_safe_redirect(admin_url('tools.php?page=hw-ratings-tools&hw_ratings_reviewers=1'));
    exit;
}
add_action('admin_post_hw_ratings_recalc_all_reviewers', 'hw_ratings_admin_recalc_all_reviewers_action');

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('hearthwrite ratings recalc-story', static function ($args) {
        $story_id = isset($args[0]) ? absint($args[0]) : 0;
        if ($story_id <= 0) {
            WP_CLI::error('Usage: wp hearthwrite ratings recalc-story <story_id>');
        }
        $r = hw_recalculate_story_ratings($story_id);
        WP_CLI::success(wp_json_encode($r));
    });
    WP_CLI::add_command('hearthwrite ratings recalc-all', static function () {
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
        ]);
        $n = 0;
        foreach (($q->posts ?: []) as $sid) {
            hw_recalculate_story_ratings((int) $sid);
            $n++;
        }
        hw_ratings_clear_sitewide_average_cache();
        hw_get_sitewide_rating_average();
        WP_CLI::success("Recalculated {$n} stories.");
    });
    WP_CLI::add_command('hearthwrite reviewers recalc-all', static function () {
        $users = get_users(['fields' => 'ID']);
        foreach ($users as $uid) {
            hw_recalculate_reviewer_profile((int) $uid);
        }
        WP_CLI::success('Reviewer profiles recalculated.');
    });
}
