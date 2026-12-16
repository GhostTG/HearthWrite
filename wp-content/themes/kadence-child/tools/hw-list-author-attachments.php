<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
define('WP_USE_THEMES', false);
require dirname(__DIR__, 4) . '/wp-load.php';

$story_id = 159;
$author_id = (int) get_post_field('post_author', $story_id);
$story_ts = strtotime(get_post_field('post_modified', $story_id));
echo "story $story_id author $author_id modified " . get_post_field('post_modified', $story_id) . "\n\n";

$attachments = get_posts([
    'post_type' => 'attachment',
    'post_mime_type' => 'image',
    'post_status' => 'inherit',
    'author' => $author_id,
    'posts_per_page' => 20,
    'orderby' => 'date',
    'order' => 'DESC',
]);

foreach ($attachments as $att) {
    $id = (int) $att->ID;
    $shared = hw_ad_featured_image_is_shared_across_stories($id) ? 'SHARED' : '';
    $delta = abs($story_ts - strtotime($att->post_date));
    $meta = wp_get_attachment_metadata($id);
    $w = $meta['width'] ?? 0;
    echo "$id | " . basename(get_attached_file($id)) . " | w=$w | delta={$delta}s | parent=" . wp_get_post_parent_id($id) . " $shared\n";
}
