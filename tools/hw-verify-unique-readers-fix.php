<?php
/**
 * Verify unique-reader overview aggregation after fix.
 */
require dirname(__DIR__) . '/wp-load.php';

$author_id = 1;
$story_ids = function_exists('hw_ad_get_author_story_ids')
    ? hw_ad_get_author_story_ids($author_id)
    : [];

echo "story_ids=" . implode(',', $story_ids) . PHP_EOL;

if (function_exists('hw_ad_aggregate_author_metrics')) {
    $m = hw_ad_aggregate_author_metrics($story_ids, $author_id);
    echo 'total_readers=' . var_export($m['total_readers'], true) . PHP_EOL;
    echo 'recent_unique_7d=' . var_export($m['recent_unique_7d'], true) . PHP_EOL;
    echo 'note=' . ($m['readers_label_note'] ?? '') . PHP_EOL;
}

foreach ($story_ids as $sid) {
    $sid = (int) $sid;
    echo "story={$sid} meta_unique=" . (int) get_post_meta($sid, 'hw_story_unique_reader_count', true)
        . " recent7d=" . (int) get_post_meta($sid, 'hw_recent_unique_reader_count_7d', true) . PHP_EOL;
}

echo "Done.\n";
