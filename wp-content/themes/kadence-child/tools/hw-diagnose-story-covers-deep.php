<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
define('WP_USE_THEMES', false);
require dirname(__DIR__, 4) . '/wp-load.php';

$stories = get_posts([
    'post_type' => 'story',
    'post_status' => ['publish', 'draft', 'pending', 'private'],
    'posts_per_page' => 20,
    'author' => 1,
]);

foreach ($stories as $post) {
    $id = (int) $post->ID;
    echo "=== {$id} | {$post->post_title} ===\n";
    echo "featured: " . get_post_thumbnail_id($id) . "\n";
    echo "cover_url: " . (function_exists('hw_ad_get_story_cover_url') ? hw_ad_get_story_cover_url($id) : 'n/a') . "\n";
    echo "has_cover: " . (function_exists('hw_ad_story_has_cover_art') && hw_ad_story_has_cover_art($id) ? 'yes' : 'no') . "\n";

  // All attachment refs in meta
    $meta = get_post_meta($id);
    foreach ($meta as $key => $vals) {
        foreach ((array) $vals as $val) {
            if (is_numeric($val) && (int) $val > 0 && get_post_type((int) $val) === 'attachment') {
                $aid = (int) $val;
                $file = basename((string) get_attached_file($aid));
                echo "  meta ref {$key} => att {$aid} ({$file})\n";
            }
        }
    }

    // Content images
    if (preg_match_all('/wp-image-(\d+)/', $post->post_content, $m)) {
        echo "  content attachment ids: " . implode(',', array_unique($m[1])) . "\n";
    }

    // Pods all fields with file/image type
    if (function_exists('pods')) {
        $pod = pods('story', $id);
        if ($pod && $pod->exists()) {
            foreach ($pod->fields() as $name => $def) {
                $type = is_array($def) ? ($def['type'] ?? '') : '';
                if (!in_array($type, ['file', 'avatar', 'pick'], true) && !preg_match('/cover|image|thumb|art|banner|poster/i', (string) $name)) {
                    continue;
                }
                $val = $pod->field($name);
                if ($val !== null && $val !== '' && $val !== []) {
                    echo "  pods {$name} ({$type}): " . wp_json_encode($val) . "\n";
                }
            }
        }
    }
    echo "\n";
}
