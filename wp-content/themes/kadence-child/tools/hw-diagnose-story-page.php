<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/** CLI: diagnose story page enqueue + markup. php hw-diagnose-story-page.php */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
require dirname(__DIR__, 4) . '/wp-load.php';

$slug = $argv[1] ?? 'vivaria-first-fiction';
$post = get_page_by_path($slug, OBJECT, 'story');
if (!$post) {
    fwrite(STDERR, "Story not found: {$slug}\n");
    exit(1);
}

global $wp_query, $wp_the_query;
$wp_query = new WP_Query(['p' => $post->ID, 'post_type' => 'story']);
$wp_the_query = $wp_query;
$wp_query->is_singular = true;
$wp_query->is_single = true;
$wp_query->queried_object = $post;
$wp_query->queried_object_id = (int) $post->ID;

do_action('wp_enqueue_scripts');

$scripts = wp_scripts();
$story_related = [];
foreach ($scripts->queue as $handle) {
    $s = $scripts->registered[$handle] ?? null;
    if (!$s) {
        continue;
    }
    $src = (string) $s->src;
    if (
        stripos($handle, 'story') !== false
        || stripos($handle, 'hw') !== false
        || stripos($handle, 'hearth') !== false
        || stripos($src, 'StoryFrontend') !== false
        || stripos($src, 'hw-core') !== false
    ) {
        $story_related[] = $handle . ' => ' . $src;
    }
}

echo "Story ID: {$post->ID}\n";
echo "Hero shortcode in content: " . (has_shortcode($post->post_content, 'hearthwrite_story_hero') ? 'yes' : 'no') . "\n";
$html = apply_filters('the_content', $post->post_content);
echo 'data-hw-story-root in output: ' . (strpos($html, 'data-hw-story-root') !== false ? 'yes' : 'no') . "\n";
echo 'data-tab count: ' . substr_count($html, 'data-tab') . "\n";
echo 'data-panel count: ' . substr_count($html, 'data-panel') . "\n";

echo "\nEnqueued HW/story scripts:\n";
foreach ($story_related as $line) {
    echo "  {$line}\n";
}

$inline = $scripts->registered['kchw-hw-story-frontend']->extra['data'] ?? [];
if (!empty($inline)) {
    echo "\nkchw-hw-story-frontend inline data blocks: " . count($inline) . "\n";
}
