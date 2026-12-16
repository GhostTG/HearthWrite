<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
require dirname(__DIR__, 4) . '/wp-load.php';

global $wpdb;
$rows = $wpdb->get_results(
    "SELECT ID, post_title, post_status FROM {$wpdb->posts}
     WHERE post_type = 'wpcode' AND post_status = 'publish'
     ORDER BY ID ASC"
);
echo "Published WPCode snippets:\n";
foreach ($rows as $row) {
    $content = (string) get_post_field('post_content', (int) $row->ID);
    $has_render = strpos($content, 'hw_chapter_layout_v1_render') !== false;
    $has_filter = strpos($content, 'hw_chapter_layout_v1_filter_content') !== false;
    $has_progress_head = strpos($content, 'hw-chapter-progress-chrome__head') !== false;
    if ($has_render || $has_filter || $has_progress_head) {
        echo "  #{$row->ID} {$row->post_title} render={$has_render} filter={$has_filter} progress_head={$has_progress_head}\n";
    }
}

if (function_exists('hw_chapter_layout_v1_render')) {
    $ref = new ReflectionFunction('hw_chapter_layout_v1_render');
    echo "\nhw_chapter_layout_v1_render defined in: " . $ref->getFileName() . ':' . $ref->getStartLine() . "\n";
}

// Clear WPCode caches if present
foreach (['wpcode_snippets', 'wpcode_snippets_errors', 'wpcode_snippets_code'] as $key) {
    if (get_transient($key) !== false) {
        delete_transient($key);
        echo "Deleted transient: {$key}\n";
    }
}
if (function_exists('wp_cache_flush')) {
    wp_cache_flush();
    echo "wp_cache_flush() called\n";
}
