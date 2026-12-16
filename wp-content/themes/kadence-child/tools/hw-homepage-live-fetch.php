<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
if (php_sapi_name() !== 'cli') exit('CLI only');
require dirname(__DIR__, 4) . '/wp-load.php';

$url = home_url('/');
echo "fetch_url={$url}\n";

if (function_exists('hw_homepage_enqueue_assets')) {
    $ref = new ReflectionFunction('hw_homepage_enqueue_assets');
    echo "enqueue_defined_in=" . $ref->getFileName() . ':' . $ref->getStartLine() . "\n";
}
// Simulate path logic from live function.
$plugin_inc = dirname(__DIR__, 3) . '/plugins/insert-headers-and-footers/includes';
$wrong_css = $plugin_inc . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'HearthWriteHomepage.css';
$child_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteHomepage.css';
echo "wrong_path_from_plugin_parent_css=" . realpath(dirname($wrong_css)) . '/' . basename($wrong_css) . " exists=" . (is_readable($wrong_css) ? 'yes' : 'no') . "\n";
echo "child_css=" . $child_css . " exists=" . (is_readable($child_css) ? 'yes mtime=' . filemtime($child_css) : 'no') . "\n";

$resp = wp_remote_get($url, ['timeout' => 20, 'sslverify' => false]);
if (is_wp_error($resp)) {
    echo "fetch_error=" . $resp->get_error_message() . "\n";
    exit(1);
}
$body = (string) wp_remote_retrieve_body($resp);
$code = (int) wp_remote_retrieve_response_code($resp);
echo "http_code={$code} body_len=" . strlen($body) . "\n";

$checks = [
    'hw-featured-final--cinematic',
    'hw-featured-final-glow',
    'hw-home-platform-stats',
    'Trending This Week',
    'Trending Now',
    'hw-featured-final-media',
    'HW HOMEPAGE HERO SOURCE:',
    'hw-homepage-style',
    'hw-homepage-outer',
    'data-hw-featured-final-carousel',
];
foreach ($checks as $needle) {
    echo "html_has[" . $needle . "]=" . (stripos($body, $needle) !== false ? 'yes' : 'no') . "\n";
}

if (preg_match('/HW HOMEPAGE HERO SOURCE:\s*([^<]+)/', $body, $m)) {
    echo 'source_marker_text=' . trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) . "\n";
}
echo 'css_green_probe_in_css_file=' . (strpos(@file_get_contents($child_css) ?: '', '39ff14') !== false ? 'yes' : 'no') . "\n";

if (preg_match('/<link[^>]+hw-homepage[^>]*>/i', $body, $m)) {
    echo "link_tag=" . $m[0] . "\n";
}
if (preg_match('/id=[\'"]hw-homepage-style-css[\'"]/', $body)) {
    echo "inline_style_handle_present=yes\n";
}
