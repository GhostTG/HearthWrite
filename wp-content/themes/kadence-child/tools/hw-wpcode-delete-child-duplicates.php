<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * Permanently delete WPCode snippets that duplicate child-theme PHP (draft or publish).
 * CLI: php wp-content/themes/kadence-child/tools/hw-wpcode-delete-child-duplicates.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require dirname(__DIR__, 4) . '/wp-load.php';

$ids = [432, 433, 441, 443, 444];
$symbols = [
    432 => 'hw_table_name',
    433 => 'hw_story_hero_shortcode',
    441 => 'hw_ajax_track_chapter_open',
    443 => 'hw_calculate_story_metrics',
    444 => 'hw_icon',
];

foreach ($ids as $id) {
    $post = get_post($id);
    if (!$post || $post->post_type !== 'wpcode') {
        echo "skip #{$id}: not found or not wpcode\n";
        continue;
    }
    $sym = $symbols[$id] ?? '';
    $has_sym = $sym !== '' && preg_match('/function\s+' . preg_quote($sym, '/') . '\s*\(/', (string) $post->post_content);
    if (!$has_sym && $sym !== '') {
        echo "skip #{$id}: content does not define {$sym} (manual review)\n";
        continue;
    }
    $title = $post->post_title;
    $status = $post->post_status;
    $deleted = wp_delete_post($id, true);
    if (!$deleted) {
        fwrite(STDERR, "fail #{$id}: wp_delete_post returned false\n");
        continue;
    }
    echo "deleted #{$id} ({$title}, was {$status})\n";
}

if (function_exists('wpcode') && isset(wpcode()->cache) && is_object(wpcode()->cache)) {
    wpcode()->cache->delete_cache();
    if (method_exists(wpcode()->cache, 'cache_all_loaded_snippets')) {
        wpcode()->cache->cache_all_loaded_snippets();
    }
    echo "wpcode_snippets_cache=rebuilt\n";
}

$flag = defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP;
echo 'KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=' . ($flag ? 'true' : 'false') . "\n";
foreach ($symbols as $id => $sym) {
    echo $sym . '=' . (function_exists($sym) ? 'yes' : 'no') . "\n";
}
