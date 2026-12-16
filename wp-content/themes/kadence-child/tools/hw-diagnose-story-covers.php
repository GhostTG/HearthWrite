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
    'posts_per_page' => 50,
    'orderby' => 'modified',
    'order' => 'DESC',
]);

echo "All stories (up to 50):\n\n";
foreach ($stories as $post) {
    $id = (int) $post->ID;
    $thumb_id = (int) get_post_thumbnail_id($id);
    $file = $thumb_id ? basename((string) get_attached_file($thumb_id)) : '(none)';
    $url = function_exists('hw_ad_get_story_cover_url') ? hw_ad_get_story_cover_url($id) : '';
    $known = function_exists('hw_ad_story_cover_is_known_platform_asset')
        ? hw_ad_story_cover_is_known_platform_asset($id)
        : null;
    $has = function_exists('hw_ad_story_has_cover_art') ? hw_ad_story_has_cover_art($id) : null;
    echo "{$id} | " . $post->post_title . "\n";
    echo "  thumb={$thumb_id} file={$file}\n";
    echo "  has_cover=" . ($has ? 'yes' : 'no') . " platform=" . ($known ? 'yes' : 'no') . "\n";
    $children = get_posts([
        'post_type' => 'attachment',
        'post_parent' => $id,
        'post_mime_type' => 'image',
        'posts_per_page' => 5,
        'fields' => 'ids',
    ]);
    if ($children) {
        echo "  child_attachments: " . implode(',', $children) . "\n";
    }

    $meta = get_post_meta($id);
    $image_meta_found = false;
    foreach ($meta as $key => $vals) {
        if (!preg_match('/cover|image|thumb|banner|poster|art/i', (string) $key)) {
            continue;
        }
        $image_meta_found = true;
        echo "  meta {$key}: " . wp_json_encode($vals) . "\n";
    }
    if (!$image_meta_found) {
        echo "  meta image-keys: (none)\n";
    }

    $attachment_refs = [];
    foreach ($meta as $key => $vals) {
        foreach ((array) $vals as $val) {
            $candidate = is_scalar($val) ? (int) $val : 0;
            if ($candidate > 0 && get_post_type($candidate) === 'attachment') {
                $attachment_refs[$key][] = $candidate;
            }
        }
    }
    if (!empty($attachment_refs)) {
        echo "  meta attachment refs:\n";
        foreach ($attachment_refs as $key => $refs) {
            $refs = array_values(array_unique(array_map('intval', (array) $refs)));
            if (empty($refs)) {
                continue;
            }
            echo "    {$key}: " . implode(',', $refs) . "\n";
        }
    }

    if (function_exists('pods')) {
        $pod = pods('story', $id);
        if ($pod && $pod->exists()) {
            $pod_fields = $pod->fields();
            $pod_cover_found = false;
            foreach ($pod_fields as $name => $def) {
                if (!preg_match('/cover|image|thumb|banner|poster|art/i', (string) $name)) {
                    continue;
                }
                $value = $pod->field((string) $name);
                if ($value !== null && $value !== '' && $value !== []) {
                    $pod_cover_found = true;
                    echo "  pods {$name}: " . wp_json_encode($value) . "\n";
                }
            }
            if (!$pod_cover_found) {
                echo "  pods image-fields: (none)\n";
            }
        }
    }
    echo "\n";
}

echo "--- Non-platform attachments in media (sample) ---\n";
$attachments = get_posts([
    'post_type' => 'attachment',
    'post_mime_type' => 'image',
    'posts_per_page' => 20,
    'orderby' => 'ID',
    'order' => 'DESC',
]);
foreach ($attachments as $att) {
    $base = basename((string) get_attached_file($att->ID));
    $platform = function_exists('hw_ad_story_cover_is_known_platform_asset')
        ? false
        : null;
    if (function_exists('hw_ad_story_cover_is_known_platform_asset')) {
        $tmp_story = 0;
        $known_patterns = ['generic-book-placeholder'];
        $is_platform = false;
        foreach ($known_patterns as $p) {
            if (stripos($base, $p) !== false) {
                $is_platform = true;
                break;
            }
        }
    } else {
        $is_platform = stripos($base, 'generic-book-placeholder') !== false;
    }
    if (!$is_platform) {
        echo "  att {$att->ID}: {$base}\n";
    }
}
