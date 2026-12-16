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
if (!function_exists('hw_author_dashboard_render_analytics')) {
    echo "MISSING render\n";
    exit(1);
}
$html = hw_author_dashboard_render_analytics(1);
if (strpos($html, '<?php') !== false || strpos($html, 'function hw_') !== false) {
    echo "RAW LEAK\n";
    exit(1);
}
echo "OK len=" . strlen($html) . " has_page=" . (strpos($html, 'hw-analytics-page') !== false ? 'yes' : 'no') . " has_chart=" . (strpos($html, 'Unique Readers Over Time') !== false ? 'yes' : 'no') . "\n";
