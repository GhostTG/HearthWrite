<?php
require dirname(__DIR__) . '/wp-load.php';

$story_ids = [597, 556, 170, 159];
foreach ($story_ids as $sid) {
    echo "=== story {$sid} " . get_the_title($sid) . " ===\n";
    $chapters = get_posts([
        'post_type' => 'chapter',
        'post_status' => 'any',
        'posts_per_page' => -1,
        'meta_query' => [['key' => 'story', 'value' => $sid, 'compare' => '=']],
    ]);
    foreach ($chapters as $ch) {
        $story_meta = get_post_meta($ch->ID, 'story', true);
        echo "  chapter={$ch->ID} status={$ch->post_status} story_meta={$story_meta}\n";
    }
    if (!$chapters) {
        $by_parent = get_posts(['post_type' => 'chapter', 'post_status' => 'any', 'post_parent' => $sid, 'posts_per_page' => -1]);
        foreach ($by_parent as $ch) {
            echo "  chapter={$ch->ID} status={$ch->post_status} (post_parent)\n";
        }
    }
}
