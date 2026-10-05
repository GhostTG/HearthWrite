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

// SF classics were imported with the label "Science-Fiction", which never
// matched the seeded "Science Fiction" genre term (slug `science-fiction`),
// leaving them with no genre. Re-attach the canonical genre for these Gutenberg
// IDs (Frankenstein, The Time Machine, War of the Worlds, The Invisible Man,
// The Island of Doctor Moreau, 20k Leagues, Flatland, The Lost World).
$hw_pd_sf_gutenberg_ids = [84, 35, 36, 5230, 159, 164, 97, 139];
$hw_pd_classic_baseline = defined('HW_CLASSIC_BASELINE_SCORE') ? (float) HW_CLASSIC_BASELINE_SCORE : 2.0;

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

    // Backdate the attribution account so the young-account discovery delay
    // (HW_STORY_TRUST_NEW_ACCOUNT_HOURS) does not suppress these historical
    // public-domain authors. The books are not detected as imports
    // (hw_create_story_mode is "fresh"), so a brand-new account would otherwise
    // fail hw_story_discovery_eligible() and vanish from the homepage snapshot.
    $author_id = (int) get_post_field('post_author', $sid);
    if ($author_id > 0) {
        global $wpdb;
        $wpdb->update(
            $wpdb->users,
            ['user_registered' => '2024-01-01 00:00:00'],
            ['ID' => $author_id]
        );
    }

    // Genre fix for the SF classics (see $hw_pd_sf_gutenberg_ids above).
    $gid = (string) get_post_meta($sid, 'hw_pd_gutenberg_id', true);
    if ($gid !== '' && in_array((int) $gid, $hw_pd_sf_gutenberg_ids, true) && taxonomy_exists('genre')) {
        $sf_term = term_exists('science-fiction', 'genre');
        if ($sf_term) {
            $sf_id = (int) (is_array($sf_term) ? $sf_term['term_id'] : $sf_term);
            wp_set_object_terms($sid, [$sf_id], 'genre', true);
        }
    }

    // Provenance tag: "Classics".
    if (taxonomy_exists('story_tag')) {
        $c_term = term_exists('classics', 'story_tag');
        if (!$c_term) {
            $c_term = wp_insert_term('Classics', 'story_tag', ['slug' => 'classics']);
        }
        if (!is_wp_error($c_term)) {
            $c_id = (int) (is_array($c_term) ? $c_term['term_id'] : $c_term);
            wp_set_object_terms($sid, [$c_id], 'story_tag', true);
        }
    }

    // Small, honest baseline so the books clear "score > 0" gates and interleave
    // at the bottom of discovery lists. Real reader activity outranks these.
    foreach ([
        'hw_momentum_score',
        'hw_hidden_gem_score',
        'hw_bingeability_score',
        'hw_fandom_score',
        'hw_consistency_score',
        'hw_critical_score',
        'hw_popularity_score',
    ] as $score_key) {
        $cur = (float) get_post_meta($sid, $score_key, true);
        if ($cur <= 0) {
            update_post_meta($sid, $score_key, $hw_pd_classic_baseline);
        }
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
