<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
define('WP_USE_THEMES', false);
require dirname(__DIR__, 4) . '/wp-load.php';
wp_set_current_user(1);

$story_id = 556;
$old_thumb = (int) get_post_thumbnail_id($story_id);
set_post_thumbnail($story_id, 117);

$html = hw_author_dashboard_render_stories(1);
$has_img = strpos($html, 'hw-book-cover-image') !== false;
echo $has_img ? "PASS: cover image in HTML\n" : "FAIL: no cover image\n";

if ($old_thumb > 0) {
    set_post_thumbnail($story_id, $old_thumb);
} else {
    delete_post_thumbnail($story_id);
}
