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
if (!function_exists('hw_author_dashboard_render_stories')) {
    echo "MISSING hw_author_dashboard_render_stories\n";
    exit(1);
}
$html = hw_author_dashboard_render_stories(1);
if (strpos($html, '<?php') !== false || strpos($html, 'function hw_') !== false) {
    echo "RAW PHP LEAK IN OUTPUT\n";
    echo substr($html, 0, 500);
    exit(1);
}
if (strpos($html, '.hw-author-dashboard-stories') !== false) {
    echo "RAW CSS LEAK IN OUTPUT\n";
    exit(1);
}
if (strpos($html, 'function initStoriesPage') !== false) {
    echo "RAW JS LEAK IN OUTPUT\n";
    exit(1);
}
echo "OK len=" . strlen($html) . " has_library=" . (strpos($html, 'hw-stories-library') !== false ? 'yes' : 'no') . " has_book=" . (strpos($html, 'hw-story-book') !== false ? 'yes' : 'no') . "\n";
