<?php
require dirname(__DIR__) . '/wp-load.php';

$author_id = 1;
$stories = get_posts([
    'post_type' => 'story',
    'author' => $author_id,
    'post_status' => ['publish', 'draft', 'private'],
    'numberposts' => 30,
]);

echo "Profile chapter count audit (author={$author_id})\n\n";
foreach ($stories as $p) {
    $sid = (int) $p->ID;
    $meta = metadata_exists('post', $sid, 'hw_story_published_chapter_count')
        ? (int) get_post_meta($sid, 'hw_story_published_chapter_count', true)
        : 'missing';
    $home = function_exists('hw_home_get_story_chapter_count')
        ? (int) hw_home_get_story_chapter_count($sid)
        : -1;
    $dash = function_exists('hw_author_dashboard_story_chapter_count')
        ? (int) hw_author_dashboard_story_chapter_count($sid)
        : -1;
    $refresh = function_exists('hw_story_refresh_chapter_catalog')
        ? (int) (hw_story_refresh_chapter_catalog($sid)['count'] ?? 0)
        : -1;
    $profile = function_exists('hw_profile_author_stories')
        ? null
        : null;

    $flag = ($home === 0 && $dash > 0) ? ' !! DRIFT' : '';
    echo "story={$sid} status={$p->post_status} meta={$meta} home={$home} dash={$dash} refresh={$refresh}{$flag}\n";
    echo '  title: ' . get_the_title($sid) . "\n";
}

echo "\nDone.\n";
