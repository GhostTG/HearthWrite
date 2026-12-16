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

$story_id = isset($argv[1]) ? (int) $argv[1] : 159;
global $post, $wp_query, $wp_the_query;
$post = get_post($story_id);
$wp_query = new WP_Query(['p' => $story_id, 'post_type' => 'story']);
$wp_the_query = $wp_query;

if (!$post) {
    echo "Story not found\n";
    exit(1);
}

ob_start();
wp_head();
$head = ob_get_clean();

ob_start();
wp_footer();
$footer = ob_get_clean();

$child_js = get_stylesheet_directory_uri() . '/JS/HearthWriteStoryFrontendJS.js';
$has_child = stripos($head . $footer, 'HearthWriteStoryFrontendJS') !== false;
$has_kchw = stripos($head . $footer, 'kchw-hw-story-frontend') !== false;
$has_global_click = false;

$snippet = get_post(434);
$snippet_has_old_exit = $snippet && strpos($snippet->post_content, 'typeof HearthwriteCore === "undefined") return') !== false;
$snippet_has_global = $snippet && strpos($snippet->post_content, '[HW GLOBAL CLICK]') !== false;

$child_path = get_stylesheet_directory() . '/JS/HearthWriteStoryFrontendJS.js';
$child_has_global = is_readable($child_path) && strpos(file_get_contents($child_path), '[HW GLOBAL CLICK]') !== false;

echo "Story: {$post->post_name} (#$story_id)\n";
echo "Child HearthWriteStoryFrontendJS in output: " . ($has_child ? 'yes' : 'no') . "\n";
echo "Handle kchw-hw-story-frontend in output: " . ($has_kchw ? 'yes' : 'no') . "\n";
echo "Child file has [HW GLOBAL CLICK]: " . ($child_has_global ? 'yes' : 'no') . "\n";
echo "WPCode #434 active: " . ($snippet && $snippet->post_status === 'publish' ? 'yes' : 'no') . "\n";
echo "WPCode #434 has old HearthwriteCore early-exit: " . ($snippet_has_old_exit ? 'yes' : 'no') . "\n";
echo "WPCode #434 has [HW GLOBAL CLICK]: " . ($snippet_has_global ? 'yes' : 'no') . "\n";

if (preg_match_all('/<script[^>]+src=["\']([^"\']*HearthWriteStoryFrontend[^"\']*)["\']/', $head . $footer, $m)) {
    echo "Script URLs:\n";
    foreach (array_unique($m[1]) as $url) {
        echo "  - $url\n";
    }
} else {
    echo "No HearthWriteStoryFrontend script src in head/footer\n";
}
