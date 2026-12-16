<?php
/**
 * HearthWrite Core Aggregates — story interaction records and aggregate recalculation.
 * Loaded by HearthWriteCoreFoundation.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   STORY INTERACTION RECORDS
============================================================ */

/**
 * @param mixed $reader_key
 * @param mixed $story_id
 * @param mixed $type
 * @return mixed
 */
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

/**
 * @param mixed $reader_key
 * @param mixed $story_id
 * @param mixed $type
 * @return mixed
 */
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
 * @param mixed $post_id
 * @return void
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

/**
 * @param mixed $story_id
 * @param mixed $type
 * @return mixed
 */
function hw_get_or_create_interaction($story_id, $type) {
    $reader_key = hw_current_user_or_guest_key();
    $existing = hw_find_interaction($story_id, $type, $reader_key);

    return $existing ?: hw_create_interaction($story_id, $type, $reader_key);
}

/* ============================================================
   AGGREGATE RECALCULATION
============================================================ */

/**
 * @param mixed $story_id
 * @param mixed $type
 * @return mixed
 */
function hw_count_story_interactions($story_id, $type) {
    return hw_db_count_interactions((int) $story_id, $type);
}

/**
 * @param mixed $story_id
 * @return void
 */
function hw_recalculate_basic_aggregates($story_id) {
    if (!hw_is_story($story_id)) return;

    hw_set_int_meta($story_id, 'follow_count', hw_count_story_interactions($story_id, 'follow'));
    hw_set_int_meta($story_id, 'favorite_count', hw_count_story_interactions($story_id, 'favorite'));
}

/**
 * @param mixed $story_id
 * @return void
 */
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

/**
 * @param mixed $story_id
 * @return void
 */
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

/**
 * @param mixed $story_id
 * @return void
 */
function hw_recalculate_all_story_aggregates($story_id) {
    hw_recalculate_basic_aggregates($story_id);
    hw_recalculate_reader_status_counts($story_id);
    hw_recalculate_rating_aggregates($story_id);
}
