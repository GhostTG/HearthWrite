<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
if (php_sapi_name() !== 'cli') exit('CLI only');
require dirname(__DIR__, 4) . '/wp-load.php';
$p = get_post(568);
if (!$p) {
    echo "no post 568\n";
    exit(1);
}
$c = (string) $p->post_content;
echo "len=" . strlen($c) . "\n";
echo "md5=" . md5($c) . "\n";
echo "has_hw_homepage_enqueue=" . (strpos($c, 'hw_homepage_enqueue_assets') !== false ? 'yes' : 'no') . "\n";
echo "has_hw_homepage_shortcode=" . (strpos($c, 'hw_homepage_shortcode') !== false ? 'yes' : 'no') . "\n";
echo "has_HearthWriteHomepage.css=" . (stripos($c, 'HearthWriteHomepage') !== false ? 'yes' : 'no') . "\n";
echo "has_hw-featured-final=" . (strpos($c, 'hw-featured-final') !== false ? 'yes' : 'no') . "\n";
echo "---first 500 chars---\n";
echo substr($c, 0, 500) . "\n";
