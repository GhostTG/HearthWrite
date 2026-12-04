<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * Sync child HearthWriteCoreSystems.php → WPCode snippet #432 + rebuild cache.
 * CLI: php wp-content/themes/kadence-child/tools/hw-sync-wpcode-core-432.php
 */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
require dirname(__DIR__, 4) . '/wp-load.php';

$snippet_id = 432;
$source = get_stylesheet_directory() . '/PHP/HearthWriteCoreSystems.php';
$code = file_get_contents($source);
if ($code === false || $code === '') {
    fwrite(STDERR, "Cannot read {$source}\n");
    exit(1);
}

global $wpdb;
$updated = $wpdb->update(
    $wpdb->posts,
    ['post_content' => $code, 'post_status' => 'publish'],
    ['ID' => $snippet_id],
    ['%s', '%s'],
    ['%d']
);
if ($updated === false) {
    fwrite(STDERR, "DB update failed: " . $wpdb->last_error . "\n");
    exit(1);
}
delete_post_meta($snippet_id, '_wpcode_last_error');

if (function_exists('wpcode')) {
    if (isset(wpcode()->cache) && is_object(wpcode()->cache)) {
        wpcode()->cache->delete_cache();
        if (method_exists(wpcode()->cache, 'cache_all_loaded_snippets')) {
            wpcode()->cache->cache_all_loaded_snippets();
        }
        echo "wpcode_snippets_cache=rebuilt\n";
    } else {
        delete_option('wpcode_snippets');
        echo "wpcode_snippets_cache=cleared\n";
    }
}

// Snippet #568 = stale duplicate homepage CSS in header; child functions.php enqueues CSS file.
$wpdb->update(
    $wpdb->posts,
    ['post_status' => 'draft'],
    ['ID' => 568],
    ['%s'],
    ['%d']
);
if (function_exists('wpcode') && isset(wpcode()->cache) && is_object(wpcode()->cache)) {
    wpcode()->cache->delete_cache();
    if (method_exists(wpcode()->cache, 'cache_all_loaded_snippets')) {
        wpcode()->cache->cache_all_loaded_snippets();
    }
}

echo 'snippet_432_bytes=' . strlen($code) . "\n";
echo 'has_cinematic=' . (strpos($code, 'hw-featured-final--cinematic') !== false ? 'yes' : 'no') . "\n";
echo 'has_source_probe=' . (strpos($code, 'HW HOMEPAGE HERO SOURCE:') !== false ? 'yes' : 'no') . "\n";
echo 'md5=' . md5($code) . "\n";
echo "snippet_568=drafted (duplicate CSS; use kchw-hw-homepage from child theme)\n";
