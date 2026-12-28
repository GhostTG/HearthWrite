<?php
/**
 * Split module from HearthWriteRatings.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Public display payload for templates (reads meta only).
 * @return mixed
 * @param mixed $story_id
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
 * @return mixed
============================================================ */

/** @return void */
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

/**
 * @return mixed
 */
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

/**
 * @return void
 */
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

/**
 * @return void
 */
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

/**
 * @return void
 */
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

/**
 * @return void
 */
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
