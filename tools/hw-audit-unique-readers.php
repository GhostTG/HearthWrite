<?php
/**
 * Audit unique-reader meta vs tracking marks / events.
 * Usage: php tools/hw-audit-unique-readers.php
 */
require dirname(__DIR__) . '/wp-load.php';

global $wpdb;

$marks = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_marks') : '';
$events = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';

if ($marks === '') {
    fwrite(STDERR, "Tracking tables unavailable\n");
    exit(1);
}

echo "=== Marks by unique-related type ===\n";
$rows = $wpdb->get_results(
    "SELECT mark_type, COUNT(*) AS c, COUNT(DISTINCT reader_key) AS readers
     FROM {$marks}
     WHERE mark_type LIKE '%unique%'
     GROUP BY mark_type",
    ARRAY_A
);
print_r($rows);

echo "\n=== Per-story meta vs marks vs open events ===\n";
$stories = get_posts([
    'post_type' => 'story',
    'post_status' => ['publish', 'draft', 'private'],
    'numberposts' => 50,
    'fields' => 'ids',
]);

foreach ($stories as $sid) {
    $sid = (int) $sid;
    $meta = (int) get_post_meta($sid, 'hw_story_unique_reader_count', true);
    $from_marks = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT reader_key) FROM {$marks}
         WHERE story_id = %d AND mark_type = 'hw_story_unique_reader_keys'",
        $sid
    ));
    $from_events = $events
        ? (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT reader_key) FROM {$events}
             WHERE story_id = %d AND event_type = 'open'",
            $sid
        ))
        : 0;
    $chapter_marks_as_story0 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT reader_key) FROM {$marks}
         WHERE chapter_id IN (
           SELECT p.ID FROM {$wpdb->posts} p
           INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'story' AND pm.meta_value = %s
           WHERE p.post_type = 'chapter'
         ) AND mark_type = 'hw_chapter_unique_reader_keys'",
        (string) $sid
    ));

    if (!$meta && !$from_marks && !$from_events) {
        continue;
    }

    $keys = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT reader_key FROM {$marks}
         WHERE story_id = %d AND mark_type = 'hw_story_unique_reader_keys'
         ORDER BY reader_key ASC",
        $sid
    ));

    $title = get_the_title($sid);
    $author = (int) get_post_field('post_author', $sid);
    echo "story={$sid} author={$author} meta={$meta} marks={$from_marks} open_events={$from_events} chapter_uniques={$chapter_marks_as_story0} \"{$title}\"\n";
    echo '  keys: ' . implode(', ', $keys) . "\n";

    if ($meta !== $from_marks) {
        echo "  !! META DRIFT from marks table\n";
    }
}

echo "\n=== Author catalog sums (overlap risk) ===\n";
$authors = [];
foreach ($stories as $sid) {
    $a = (int) get_post_field('post_author', $sid);
    if ($a > 0) {
        $authors[$a] = true;
    }
}
foreach (array_keys($authors) as $author_id) {
    $ids = function_exists('hw_ad_get_author_story_ids')
        ? hw_ad_get_author_story_ids($author_id)
        : [];
    if (empty($ids) && function_exists('hw_author_dashboard_get_author_story_ids')) {
        $ids = hw_author_dashboard_get_author_story_ids($author_id);
    }
    if (empty($ids)) {
        continue;
    }
    $sum_meta = 0;
    foreach ($ids as $sid) {
        $sum_meta += max(0, (int) get_post_meta((int) $sid, 'hw_story_unique_reader_count', true));
    }
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    $sql = "SELECT COUNT(DISTINCT reader_key) FROM {$marks}
            WHERE mark_type = 'hw_story_unique_reader_keys' AND story_id IN ({$placeholders})";
    $true_unique = (int) $wpdb->get_var($wpdb->prepare($sql, $ids));
    if ($sum_meta > 0 || $true_unique > 0) {
        $user = get_userdata($author_id);
        $name = $user ? $user->user_login : (string) $author_id;
        echo "author={$author_id} ({$name}) stories=" . count($ids) . " summed_meta={$sum_meta} true_distinct={$true_unique}\n";
        if ($sum_meta !== $true_unique) {
            echo "  !! OVERVIEW SUM != DISTINCT READERS\n";
        }
    }
}

echo "\nDone.\n";
