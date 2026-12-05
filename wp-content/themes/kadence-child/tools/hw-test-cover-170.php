<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 4) . '/wp-load.php';
echo 'author=' . get_post_field('post_author', 170) . "\n";
$r = hw_ad_resolve_story_cover(170);
echo wp_json_encode($r, JSON_PRETTY_PRINT) . "\n";
echo 'author_media=' . hw_ad_get_story_cover_from_author_media(170, [19]) . "\n";
$atts = get_posts(['post_type'=>'attachment','post_mime_type'=>'image','author'=>1,'posts_per_page'=>60,'fields'=>'ids']);
foreach ($atts as $aid) {
    if ($aid==19||$aid==117) {
        $m=wp_get_attachment_metadata($aid);
        echo "check $aid w=".($m['width']??0)." shared=". (hw_ad_featured_image_is_shared_across_stories($aid)?'y':'n')."\n";
    }
}
