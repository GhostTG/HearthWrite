<?php
require dirname(__DIR__, 4) . '/wp-load.php';
$story_id = 159;
$rk = function_exists('hw_tracking_reader_key') ? hw_tracking_reader_key() : '';
echo "reader_key: {$rk}\n";
echo "last_read: " . (function_exists('hw_get_last_read_chapter_id') ? hw_get_last_read_chapter_id($story_id) : 'n/a') . "\n";
echo "opened: " . json_encode(function_exists('hw_get_reader_opened_chapter_ids') ? hw_get_reader_opened_chapter_ids($story_id) : []) . "\n";
echo "completed_count: " . (function_exists('hw_hero_reader_completed_chapters_for_story') ? hw_hero_reader_completed_chapters_for_story($story_id) : 'n/a') . "\n";
global $wpdb;
$marks = $wpdb->prefix . 'hw_tracking_marks';
$rows = $wpdb->get_results($wpdb->prepare(
    "SELECT chapter_id, mark_type FROM {$marks} WHERE story_id = %d AND reader_key = %s",
    $story_id,
    $rk
), ARRAY_A);
echo "marks: " . json_encode($rows) . "\n";
$state = hw_tracking_table('hw_tracking_state');
$states = $wpdb->get_results($wpdb->prepare(
    "SELECT chapter_id, opened_at, completed FROM {$state} WHERE story_id = %d AND reader_key = %s",
    $story_id,
    $rk
), ARRAY_A);
echo "state: " . json_encode($states) . "\n";
