<?php
/**
 * HearthWrite Core AJAX — interactions, views, reviews, votes, chapter likes, frontend data.
 * Loaded by HearthWriteCoreFoundation.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   FOLLOW / FAVORITE AJAX
============================================================ */

/**
 * @param mixed $reader_key
 * @param mixed $story_id
 * @return mixed
 */
function hw_reader_follows_story($story_id, $reader_key = '') {
    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return false;
    }
    if ($reader_key === '') {
        $reader_key = hw_current_user_or_guest_key();
    }
    if (function_exists('hw_db_get_interaction')) {
        if (!empty(hw_db_get_interaction($story_id, 'follow', $reader_key)) || !empty(hw_db_get_interaction($story_id, 'favorite', $reader_key))) {
            return true;
        }
    }
    if (hw_find_interaction($story_id, 'follow', $reader_key)) {
        return true;
    }
    return (bool) hw_find_interaction($story_id, 'favorite', $reader_key);
}

/**
 * @param mixed $story_id
 * @return mixed
 */
function hw_story_public_follow_count($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return 0;
    }
    $follow = hw_get_int_meta($story_id, 'follow_count');
    $legacy_favorite = hw_get_int_meta($story_id, 'favorite_count');
    return $follow + $legacy_favorite;
}

/**
 * @return void
 */
function hw_ajax_toggle_interaction() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('toggle_interaction', 40, 60);
    }

    $story_id = hw_get_story_id_from_request();
    $type = isset($_POST['type']) ? sanitize_text_field(wp_unslash((string) $_POST['type'])) : 'follow';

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

/* Reader-status AJAX lives in HearthWriteReaderStatusAjax.php (line-cap). */

/* ============================================================
   STORY VIEW TRACKING AJAX
============================================================ */

/**
 * @return void
 */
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
        setcookie($unique_key, '1', time() + MONTH_IN_SECONDS, defined('COOKIEPATH') ? COOKIEPATH : '/', COOKIE_DOMAIN);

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

/**
 * @param mixed $value
 * @return mixed
 */
function hw_clean_rating($value) {
    $value = (float) $value;
    if ($value < 0) $value = 0;
    if ($value > 5) $value = 5;
    return round($value, 2);
}

/**
 * @return void
 */
function hw_ajax_submit_review() {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('submit_review', 12, 300);
    }

    if (!is_user_logged_in()) {
        hw_json_fail(__('Please log in to leave a review.', 'default'));
    }

    $story_id = hw_get_story_id_from_request();
    if (!$story_id) hw_json_fail('Invalid story.');

    $uid = (int) get_current_user_id();
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($uid)) {
        hw_json_fail(__('Your account is restricted from posting reviews.', 'default'));
    }
    $author_id = (int) get_post_field('post_author', $story_id);
    $owner_keys = function_exists('hw_tracking_story_owner_reader_keys')
        ? hw_tracking_story_owner_reader_keys($story_id)
        : ($author_id > 0 ? ['user_' . $author_id] : []);
    if ($uid > 0 && (
        ($author_id > 0 && $uid === $author_id)
        || in_array('user_' . $uid, $owner_keys, true)
    )) {
        hw_json_fail(__("You can't review your own story.", 'default'));
    }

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
            $update[$field] = hw_clean_rating(sanitize_text_field(wp_unslash((string) $_POST[$field])));
        }
    }

    if (isset($_POST['interaction_recommend'])) {
        $recommend = sanitize_text_field(wp_unslash((string) $_POST['interaction_recommend']));
        $update['interaction_recommend'] = $recommend === '1' ? '1' : '0';
    }

    if (isset($_POST['interaction_review'])) {
        $update['interaction_review'] = wp_kses_post(wp_unslash((string) $_POST['interaction_review']));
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
// Guests cannot review (gamification §5.3). Login-only via Ajax registry too.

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
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only QA UI mode query parameter (capability-gated below).
        if (!isset($_GET['hw_ui'])) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only QA UI mode query parameter (capability-gated below).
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
     * @return mixed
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
     * @return mixed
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
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation query parameter.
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

/**
 * @return void
 */
function hw_enqueue_core_frontend_data() {
    if (!hw_core_frontend_data_needed()) {
        return;
    }

    wp_register_script('hw-core-data', false, [], HW_CORE_VERSION, true);
    wp_enqueue_script('hw-core-data');

    wp_localize_script('hw-core-data', 'HearthwriteCore', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('hw_story_nonce')
    ]);
}
add_action('wp_enqueue_scripts', 'hw_enqueue_core_frontend_data');

/* ============================================================
   CHAPTER LIKE SYSTEM
============================================================ */

/**
 * @param mixed $chapter_id
 * @return mixed
 */
function hw_find_chapter_like($chapter_id) {
    $reader_key = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
    $row = hw_db_get_chapter_like((int) $chapter_id, $reader_key);
    return !empty($row['id']) ? (int) $row['id'] : 0;
}

/**
 * @return void
 */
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

/**
 * @param mixed $review_id
 * @return mixed
 */
function hw_find_review_vote($review_id) {
    $reader_key = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
    $row = hw_db_get_review_vote((int) $review_id, $reader_key);
    return !empty($row) ? (int) $row['vote_value'] : 0;
}

/**
 * @param mixed $review_id
 * @return mixed
 */
function hw_recalculate_review_vote_score($review_id) {
    $up = (int) hw_review_field($review_id, 'hw_review_upvote_count');
    $down = (int) hw_review_field($review_id, 'hw_review_downvote_count');
    return ['up' => $up, 'down' => $down, 'net' => $up - $down];
}

/**
 * @return void
 */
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
