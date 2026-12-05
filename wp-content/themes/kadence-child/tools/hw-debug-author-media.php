<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 4) . '/wp-load.php';
$story_id = 170;
$used = [19 => true];
$author_id = 1;
$attachments = get_posts([
    'post_type' => 'attachment',
    'post_mime_type' => 'image',
    'post_status' => 'inherit',
    'author' => $author_id,
    'posts_per_page' => 60,
    'orderby' => 'date',
    'order' => 'DESC',
    'fields' => 'ids',
]);
echo 'count=' . count($attachments) . ' has117=' . (in_array(117, $attachments, true) ? 'y' : 'n') . "\n";
$aid = 117;
echo 'used=' . (isset($used[$aid]) ? 'y' : 'n') . "\n";
echo 'explicit=' . (hw_ad_attachment_is_explicit_placeholder($aid) ? 'y' : 'n') . "\n";
echo 'shared=' . (hw_ad_featured_image_is_shared_across_stories($aid) ? 'y' : 'n') . "\n";
echo 'parent=' . wp_get_post_parent_id($aid) . "\n";
$m = wp_get_attachment_metadata($aid);
echo 'w=' . ($m['width'] ?? 0) . "\n";
