<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
define('WP_USE_THEMES', false);
require dirname(__DIR__, 4) . '/wp-load.php';

global $wpdb;

echo "Story 159 meta (cover-related):\n";
$rows = $wpdb->get_results($wpdb->prepare(
    "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND (meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key = %s)",
    159,
    '%cover%',
    '%thumb%',
    '%image%',
    '_thumbnail_id'
));
foreach ($rows as $r) {
    echo "  {$r->meta_key} => {$r->meta_value}\n";
}

echo "\nAuthor 1 recent image attachments:\n";
$atts = get_posts([
    'post_type' => 'attachment',
    'post_mime_type' => 'image',
    'author' => 1,
    'posts_per_page' => 20,
    'orderby' => 'date',
    'order' => 'DESC',
]);
foreach ($atts as $a) {
    $parent = (int) $a->post_parent;
    $file = basename((string) get_attached_file($a->ID));
    $platform = function_exists('hw_ad_attachment_is_known_platform_asset') && hw_ad_attachment_is_known_platform_asset($a->ID) ? 'PLATFORM' : 'ok';
    echo "  {$a->ID} parent={$parent} [{$platform}] {$file}\n";
}

echo "\nAttachments with post_parent=159:\n";
$child = get_posts(['post_type' => 'attachment', 'post_parent' => 159, 'posts_per_page' => 20]);
foreach ($child as $a) {
    echo "  {$a->ID} " . basename((string) get_attached_file($a->ID)) . "\n";
}
