<?php
/**
 * Restore story unique-reader marks for any reader who has open events but no mark.
 * Then recount meta from marks.
 */
require dirname(__DIR__) . '/wp-load.php';

global $wpdb;

$marks = hw_tracking_table('hw_tracking_marks');
$events = hw_tracking_table('hw_tracking_events');

$stories = get_posts([
    'post_type' => 'story',
    'post_status' => 'any',
    'numberposts' => -1,
    'fields' => 'ids',
]);

$restored = 0;
foreach ($stories as $sid) {
    $sid = (int) $sid;
    $missing = $wpdb->get_results($wpdb->prepare(
        "SELECT DISTINCT e.reader_key
         FROM {$events} e
         WHERE e.story_id = %d AND e.event_type = 'open' AND e.reader_key <> ''
           AND NOT EXISTS (
             SELECT 1 FROM {$marks} m
             WHERE m.story_id = e.story_id
               AND m.reader_key = e.reader_key
               AND m.mark_type = 'hw_story_unique_reader_keys'
           )",
        $sid
    ), ARRAY_A);

    foreach ((array) $missing as $row) {
        $key = sanitize_text_field((string) ($row['reader_key'] ?? ''));
        if ($key === '') {
            continue;
        }
        $first = $wpdb->get_var($wpdb->prepare(
            "SELECT MIN(created_at) FROM {$events}
             WHERE story_id = %d AND event_type = 'open' AND reader_key = %s",
            $sid,
            $key
        ));
        $when = $first ?: current_time('mysql');
        $ok = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$marks} (story_id, chapter_id, reader_key, mark_type, created_at)
             VALUES (%d, 0, %s, 'hw_story_unique_reader_keys', %s)",
            $sid,
            $key,
            $when
        ));
        if ($ok === 1) {
            $restored++;
        }
    }

    if (function_exists('hw_tracking_recount_story_unique_readers')) {
        hw_tracking_recount_story_unique_readers($sid, true);
    }
}

$author_id = 1;
$ids = hw_ad_get_author_story_ids($author_id);
$m = hw_ad_aggregate_author_metrics($ids, $author_id);
echo "restored_marks={$restored}\n";
echo 'total_readers=' . var_export($m['total_readers'], true) . "\n";
foreach ($ids as $sid) {
    echo "story={$sid} meta=" . (int) get_post_meta((int) $sid, 'hw_story_unique_reader_count', true) . "\n";
}
echo "Done.\n";
