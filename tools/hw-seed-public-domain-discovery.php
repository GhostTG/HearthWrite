<?php
/**
 * HearthWrite — seed discovery scores for imported public-domain books.
 *
 * The imported classics have no reader activity, so they never ran the
 * discovery recalc that writes hw_momentum_score / hw_story_unique_reader_count
 * / etc. Explore's default sort is "momentum" (meta_value_num), which excludes
 * posts lacking that meta — so the books were invisible on Explore/Homepage.
 *
 * This backfills zero-valued counters, runs hw_tracking_recalc_discovery()
 * per story, then rebuilds the home + collections snapshots.
 *
 * Usage: php tools/hw-seed-public-domain-discovery.php
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);

if (empty($_SERVER['HTTP_HOST'])) { $_SERVER['HTTP_HOST'] = 'localhost'; }
if (empty($_SERVER['SERVER_NAME'])) { $_SERVER['SERVER_NAME'] = 'localhost'; }
if (empty($_SERVER['REQUEST_URI'])) { $_SERVER['REQUEST_URI'] = '/'; }
if (!defined('DISABLE_WP_CRON')) { define('DISABLE_WP_CRON', true); }

@ini_set('max_execution_time', '0');
@ini_set('memory_limit', '768M');
set_time_limit(0);

require dirname(__DIR__) . '/wp-load.php';

if (!function_exists('wp_insert_post')) {
    fwrite(STDERR, "WordPress did not load.\n");
    exit(1);
}

function hw_pd_seed_log($msg) {
    fwrite(STDERR, $msg . "\n");
}

$story_ids = get_posts([
    'post_type'   => 'story',
    'post_status' => 'publish',
    'meta_key'    => 'hw_pd_gutenberg_id',
    'meta_value'  => '',
    'meta_compare'=> 'EXISTS',
    'posts_per_page' => -1,
    'fields'      => 'ids',
    'no_found_rows' => true,
]);

if (empty($story_ids)) {
    hw_pd_seed_log('No public-domain stories found.');
    exit(0);
}

hw_pd_seed_log('Found ' . count($story_ids) . ' public-domain stories.');

$zero_counters = [
    'follow_count',
    'favorite_count',
    'rating_count',
    'recommend_count',
    'not_recommend_count',
    'want_to_read_count',
    'currently_reading_count',
    'on_hold_count',
    'dropped_count',
    'completed_count',
    'total_views',
    'unique_views',
    'hw_story_unique_reader_count',
    'hw_story_completed_reader_count',
    'hw_recent_open_count_7d',
    'hw_recent_unique_reader_count_7d',
    'hw_recent_completion_count_7d',
    'hw_recent_follow_count_7d',
    'hw_recent_review_count_7d',
    'hw_avg_chapters_per_session',
    'hw_avg_session_seconds',
    'hw_total_sessions',
    'hw_total_session_chapters_opened',
    'hw_total_time_spent_seconds',
    'hw_retention_chapter_1_count',
    'hw_retention_chapter_2_count',
    'hw_retention_chapter_3_count',
    'hw_retention_chapter_5_count',
    'hw_retention_chapter_10_count',
];

$zero_floats = [
    'rating_weighted',
    'recommend_percent',
    'hw_retention_chapter_1_rate',
    'hw_retention_chapter_2_rate',
    'hw_retention_chapter_3_rate',
    'hw_retention_chapter_5_rate',
    'hw_retention_chapter_10_rate',
    'hw_return_24h_rate',
    'hw_return_3d_rate',
    'hw_return_7d_rate',
    'hw_story_bounce_rate',
    'hw_story_completion_rate',
    'hw_follow_conversion_rate',
    'hw_review_conversion_rate',
];

$seeded = 0;
foreach ($story_ids as $sid) {
    $sid = (int) $sid;
    foreach ($zero_counters as $key) {
        update_post_meta($sid, $key, 0);
    }
    foreach ($zero_floats as $key) {
        update_post_meta($sid, $key, 0);
    }
    // Rating breakdown JSON expected by some render paths.
    update_post_meta($sid, 'hw_rating_breakdown_json', wp_json_encode([
        'overall' => ['raw' => 0, 'weighted' => 0, 'count' => 0],
        'story' => ['raw' => 0, 'weighted' => 0, 'count' => 0],
        'characters' => ['raw' => 0, 'weighted' => 0, 'count' => 0],
        'worldbuilding' => ['raw' => 0, 'weighted' => 0, 'count' => 0],
        'writing' => ['raw' => 0, 'weighted' => 0, 'count' => 0],
        'pacing' => ['raw' => 0, 'weighted' => 0, 'count' => 0],
    ]));

    if (function_exists('hw_tracking_recalc_discovery')) {
        hw_tracking_recalc_discovery($sid);
    }
    if (function_exists('hw_recalculate_all_story_aggregates')) {
        hw_recalculate_all_story_aggregates($sid);
    }
    $seeded++;
}

hw_pd_seed_log("Seeded discovery meta for {$seeded} stories.");

// Rebuild snapshots so popularity scores + curated lanes are refreshed.
if (function_exists('hw_home_build_snapshot_v1')) {
    hw_pd_seed_log('Rebuilding home snapshot...');
    $home = hw_home_build_snapshot_v1(true);
    hw_pd_seed_log('Home snapshot: ' . (is_array($home) ? (string) ($home['status'] ?? 'done') : 'done'));
}
if (function_exists('hw_collections_build_snapshot_v1')) {
    hw_pd_seed_log('Rebuilding collections snapshot...');
    $coll = hw_collections_build_snapshot_v1(true);
    hw_pd_seed_log('Collections snapshot: ' . (is_array($coll) ? (string) ($coll['status'] ?? 'done') : 'done'));
}

hw_pd_seed_log('Done.');
