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
if (!function_exists('hw_story_hero_shortcode')) {
    echo "hw_story_hero_shortcode missing\n";
    exit(1);
}
$story_id = isset($argv[1]) ? (int) $argv[1] : 159;
global $post;
$post = get_post($story_id);
if (!$post) {
    echo "Story post $story_id not found\n";
    exit(1);
}
setup_postdata($post);
$html = hw_story_hero_shortcode(['story_id' => $story_id]);
wp_reset_postdata();
echo 'data-hw-story-root: ' . (strpos($html, 'data-hw-story-root') !== false ? 'yes' : 'no') . "\n";
echo 'data-tab count: ' . substr_count($html, 'data-tab') . "\n";
echo 'data-panel count: ' . substr_count($html, 'data-panel') . "\n";
if (preg_match_all('/data-tab="([^"]+)"/', $html, $m)) {
    echo 'tabs: ' . implode(', ', array_unique($m[1])) . "\n";
}
