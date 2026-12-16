<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 4) . '/wp-load.php';
$story_id = 170;
$used_attachment_ids = array_fill_keys([19], true);
$author_id = 1;
$story_ts = strtotime(get_post_field('post_modified', $story_id)) ?: time();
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
$best_id = 0;
$best_score = -1;
foreach ($attachments as $attachment_id) {
    $attachment_id = (int) $attachment_id;
    if ($attachment_id <= 0 || isset($used_attachment_ids[$attachment_id])) continue;
    if (hw_ad_attachment_is_explicit_placeholder($attachment_id)) continue;
    if (hw_ad_featured_image_is_shared_across_stories($attachment_id)) continue;
    $parent = (int) wp_get_post_parent_id($attachment_id);
    if ($parent > 0 && $parent !== $story_id) continue;
    $meta = wp_get_attachment_metadata($attachment_id);
    $width = max(0, (int) ($meta['width'] ?? 0));
    if ($width < 350) continue;
    $height = max(0, (int) ($meta['height'] ?? 0));
    $area = $width * $height;
    $att_ts = strtotime((string) get_post_field('post_date', $attachment_id)) ?: 0;
    $delta = abs($story_ts - $att_ts);
    $score = ($parent === $story_id ? 100_000_000 : 0) + $area - (int) min($delta, 2_000_000);
    if ($attachment_id === 117) {
        echo "117 score=$score delta=$delta area=$area\n";
    }
    if ($score > $best_score) {
        $best_score = $score;
        $best_id = $attachment_id;
    }
}
echo "best=$best_id score=$best_score fn=" . hw_ad_get_story_cover_from_author_media(170, [19]) . "\n";
