<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/** CLI-only one-time WPCode sync. Run: php hw-sync-wpcode-cli.php */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
require dirname(__DIR__, 4) . '/wp-load.php';

$snippet_id = 433;
$source = get_stylesheet_directory() . '/PHP/HearthWriteStoryHeroShortcode.php';
$code = file_get_contents($source);
if ($code === false || $code === '') {
    fwrite(STDERR, "Cannot read source\n");
    exit(1);
}

global $wpdb;
$wpdb->update(
    $wpdb->posts,
    ['post_content' => $code, 'post_status' => 'publish'],
    ['ID' => $snippet_id],
    ['%s', '%s'],
    ['%d']
);
delete_post_meta($snippet_id, '_wpcode_last_error');
update_post_meta(432, '_wpcode_priority', 1);
update_post_meta(444, '_wpcode_priority', 2);
update_post_meta($snippet_id, '_wpcode_priority', 20);

// WPCode runs from wpcode_snippets option cache — not post_content alone.
if (function_exists('wpcode')) {
    if (isset(wpcode()->cache) && is_object(wpcode()->cache)) {
        wpcode()->cache->delete_cache();
        if (method_exists(wpcode()->cache, 'cache_all_loaded_snippets')) {
            wpcode()->cache->cache_all_loaded_snippets();
        }
        echo 'wpcode_snippets_cache=rebuilt' . PHP_EOL;
    } else {
        update_option('wpcode_snippets', []);
        echo 'wpcode_snippets_cache=cleared' . PHP_EOL;
    }
}

$row = $wpdb->get_row(
    $wpdb->prepare(
        "SELECT ID,
            (post_content LIKE %s) AS has_escaped_gt,
            (post_content LIKE %s) AS has_safe_icon
         FROM {$wpdb->posts} WHERE ID = %d",
        '%=&gt;%',
        '%hw_story_hero_safe_icon%',
        $snippet_id
    )
);

echo 'bytes=' . strlen($code) . PHP_EOL;
echo 'has_escaped_gt=' . ($row->has_escaped_gt ?? '?') . PHP_EOL;
echo 'has_safe_icon=' . ($row->has_safe_icon ?? '?') . PHP_EOL;
echo "priorities: 432=1, 444=2, 433=20\n";
