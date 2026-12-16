<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * Draft WPCode #432 (367KB combined eval fails) and rely on child PHP/HearthWriteCoreSystems.php.
 * CLI: php hw-wpcode-disable-432-enable-child-core.php
 */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
require dirname(__DIR__, 4) . '/wp-load.php';

global $wpdb;
$wpdb->update($wpdb->posts, ['post_status' => 'draft'], ['ID' => 432], ['%s'], ['%d']);
delete_post_meta(432, '_wpcode_last_error');

if (function_exists('wpcode') && isset(wpcode()->cache) && is_object(wpcode()->cache)) {
    wpcode()->cache->delete_cache();
    if (method_exists(wpcode()->cache, 'cache_all_loaded_snippets')) {
        wpcode()->cache->cache_all_loaded_snippets();
    }
    echo "wpcode_snippets_cache=rebuilt\n";
}

$dir = trailingslashit(get_stylesheet_directory()) . 'PHP/';
require_once $dir . 'HearthWriteIconsPack.php';
require_once $dir . 'HearthWriteCoreSystems.php';

echo "snippet_432=draft\n";
echo "hw_table_name=" . (function_exists('hw_table_name') ? 'yes' : 'no') . "\n";
echo "hw_homepage_shortcode=" . (function_exists('hw_homepage_shortcode') ? 'yes' : 'no') . "\n";
if (function_exists('hw_homepage_shortcode')) {
    $ref = new ReflectionFunction('hw_homepage_shortcode');
    echo "shortcode_file=" . $ref->getFileName() . ':' . $ref->getStartLine() . "\n";
}
