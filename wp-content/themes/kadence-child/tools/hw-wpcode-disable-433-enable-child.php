<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * One-time: draft WPCode #433 (broken combined eval) so child-theme PHP can load the hero file.
 * CLI: php hw-wpcode-disable-433-enable-child.php
 * Re-enable #433 in WPCode UI only after splitting chapter layout out of the snippet.
 */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
require dirname(__DIR__, 4) . '/wp-load.php';

global $wpdb;
$wpdb->update($wpdb->posts, ['post_status' => 'draft'], ['ID' => 433], ['%s'], ['%d']);
if (function_exists('wpcode') && isset(wpcode()->cache)) {
    wpcode()->cache->delete_cache();
    if (method_exists(wpcode()->cache, 'cache_all_loaded_snippets')) {
        wpcode()->cache->cache_all_loaded_snippets();
    }
}
echo "Snippet #433 set to draft; wpcode_snippets cache rebuilt.\n";
echo "Child theme loads PHP/HearthWriteStoryHeroShortcode.php via functions.php fallback.\n";
