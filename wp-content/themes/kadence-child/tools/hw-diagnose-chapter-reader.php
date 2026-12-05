<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * CLI: diagnose chapter reader render source, WPCode #433 vs child PHP, CSS/JS loading.
 * Run: c:\xampp\php\php.exe wp-content/themes/kadence-child/tools/hw-diagnose-chapter-reader.php [chapter_id]
 */
if (php_sapi_name() !== 'cli') {
    exit("CLI only\n");
}

$wp_load = dirname(__DIR__, 4) . '/wp-load.php';
if (!is_readable($wp_load)) {
    exit("wp-load.php not found\n");
}
require $wp_load;

if (function_exists('hw_story_hero_load_php_render')) {
    hw_story_hero_load_php_render();
}

$chapter_id = isset($argv[1]) ? (int) $argv[1] : 0;
if ($chapter_id <= 0) {
    $q = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'orderby' => 'date',
        'order' => 'DESC',
        'fields' => 'ids',
    ]);
    $chapter_id = !empty($q->posts) ? (int) $q->posts[0] : 0;
}

echo "=== HearthWrite Chapter Reader Diagnosis ===\n\n";
echo 'KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP: ' . (defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP ? 'true (child PHP)' : 'false (WPCode owns PHP)') . "\n";
echo 'hw_chapter_layout_v1_render exists: ' . (function_exists('hw_chapter_layout_v1_render') ? 'yes' : 'no') . "\n";
echo 'hw_chapter_layout_v1_filter_content exists: ' . (function_exists('hw_chapter_layout_v1_filter_content') ? 'yes' : 'no') . "\n\n";

$child_php = get_stylesheet_directory() . '/PHP/HearthWriteStoryHeroShortcode.php';
// Frozen pre-migration snapshot; see archive/wpcode-snapshots/README.md.
$wpcode_file = ABSPATH . 'archive/wpcode-snapshots/HearthWriteStoryHeroShortcode.wpcode-snippet.php';
$css_path_upper = get_stylesheet_directory() . '/CSS/HearthWriteChapterReader.css';
$css_path_lower = get_stylesheet_directory() . '/css/HearthWriteChapterReader.css';

echo "Child PHP readable: " . (is_readable($child_php) ? 'yes' : 'no') . "\n";
echo "WPCode export file readable: " . (is_readable($wpcode_file) ? 'yes' : 'no') . "\n";
echo "CSS path CSS/: " . (is_readable($css_path_upper) ? 'yes (' . filesize($css_path_upper) . ' bytes, mtime ' . date('c', filemtime($css_path_upper)) . ')' : 'no') . "\n";
echo "CSS path css/: " . (is_readable($css_path_lower) ? 'yes' : 'no') . "\n";

if (function_exists('hw_chapter_reader_resolve_theme_asset_path')) {
    $resolved = hw_chapter_reader_resolve_theme_asset_path('css/HearthWriteChapterReader.css');
    echo "hw_chapter_reader_resolve_theme_asset_path(css/...): " . ($resolved !== '' ? $resolved : '(empty — inline CSS block will be missing)') . "\n";
}

$snippet = get_post(433);
if ($snippet) {
    echo "\nWPCode snippet #433 post_status: {$snippet->post_status}\n";
    $err = get_post_meta(433, '_wpcode_last_error', true);
    echo 'WPCode #433 _wpcode_last_error: ' . (empty($err) ? 'none' : 'present (' . strlen((string) $err) . ' chars)') . "\n";
    $flags = [
        'READING PROGRESS label' => 'READING PROGRESS',
        'progress chrome head' => 'hw-chapter-progress-chrome__head',
        'distraction toggle' => 'data-hw-distraction-toggle',
        'focus chrome' => 'data-hw-focus-chrome',
        'ornament divider' => 'hw-chapter-main__ornament',
        'Typography tools label' => "esc_html__('Typography'",
        'Reader polish v2 CSS marker' => 'Reader polish v2',
    ];
    echo "Flags in WPCode #433 DB content:\n";
    foreach ($flags as $label => $needle) {
        echo '  - ' . $label . ': ' . (strpos($snippet->post_content, $needle) !== false ? 'YES' : 'NO') . "\n";
    }
    echo 'WPCode #433 MD5: ' . md5($snippet->post_content) . "\n";
} else {
    echo "\nWPCode snippet #433: post not found\n";
}

if (is_readable($child_php)) {
    $child_raw = file_get_contents($child_php);
    echo "\nChild HearthWriteStoryHeroShortcode.php MD5: " . md5($child_raw) . "\n";
    echo 'Child has progress chrome head: ' . (strpos($child_raw, 'hw-chapter-progress-chrome__head') !== false ? 'YES' : 'NO') . "\n";
}
if (is_readable($wpcode_file)) {
    echo 'WPCode export file MD5: ' . md5(file_get_contents($wpcode_file)) . "\n";
    if ($snippet) {
        echo 'DB matches export file: ' . (md5($snippet->post_content) === md5(file_get_contents($wpcode_file)) ? 'YES' : 'NO — run hw-sync-wpcode-cli.php') . "\n";
    }
}
if (is_readable($css_path_upper)) {
    $css_raw = file_get_contents($css_path_upper);
    echo "\nChild CSS/HearthWriteChapterReader.css MD5: " . md5($css_raw) . "\n";
    echo 'CSS contains "Reader polish v2": ' . (strpos($css_raw, 'Reader polish v2') !== false ? 'YES' : 'NO') . "\n";
}

if ($chapter_id <= 0) {
    echo "\nNo chapter found to render.\n";
    exit(0);
}

echo "\n--- Render chapter #{$chapter_id} through the_content ---\n";
global $post, $wp_query, $wp_the_query;
$post = get_post($chapter_id);
$wp_query = new WP_Query(['p' => $chapter_id, 'post_type' => 'chapter']);
$wp_the_query = $wp_query;
if (!$post) {
    echo "Chapter not found\n";
    exit(1);
}
echo "Chapter slug: {$post->post_name}\n";

$content = apply_filters('the_content', $post->post_content);
$checks = [
    'data-hw-chapter-layout-v1' => strpos($content, 'data-hw-chapter-layout-v1') !== false,
    'hw-chapter-progress-chrome__head' => strpos($content, 'hw-chapter-progress-chrome__head') !== false,
    'READING PROGRESS' => strpos($content, 'READING PROGRESS') !== false,
    'data-hw-distraction-toggle' => strpos($content, 'data-hw-distraction-toggle') !== false,
    'inline style hw-chapter-reader-css' => strpos($content, 'id="hw-chapter-reader-css"') !== false,
    'Reader polish v2 in inline CSS' => (bool) preg_match('/<style id="hw-chapter-reader-css">[\s\S]*Reader polish v2/', $content),
    'hw-chapter-main__ornament' => strpos($content, 'hw-chapter-main__ornament') !== false,
];
foreach ($checks as $label => $ok) {
    echo '  ' . $label . ': ' . ($ok ? 'YES' : 'NO') . "\n";
}
if (preg_match('/<style id="hw-chapter-reader-css">([\s\S]*?)<\/style>/', $content, $m)) {
    echo '  inline CSS length: ' . strlen($m[1]) . " bytes\n";
} else {
    echo "  inline CSS length: 0 (missing)\n";
}

// Simulate enqueue
do_action('wp_enqueue_scripts');
$styles = wp_styles();
$scripts = wp_scripts();
echo "\n--- Enqueued assets on simulated chapter singular ---\n";
// Re-run with is_singular hack
$GLOBALS['wp_query'] = $wp_query;
foreach (['kchw-hw-chapter-reader', 'hw-chapter-reader'] as $handle) {
    $enqueued = wp_style_is($handle, 'enqueued') || wp_script_is($handle, 'enqueued');
    echo "  {$handle}: " . ($enqueued ? 'enqueued' : 'not enqueued') . "\n";
    if (isset($styles->registered[$handle])) {
        echo "    style src: " . $styles->registered[$handle]->src . "\n";
        echo "    style ver: " . $styles->registered[$handle]->ver . "\n";
    }
    if (isset($scripts->registered[$handle])) {
        echo "    script src: " . $scripts->registered[$handle]->src . "\n";
        echo "    script ver: " . $scripts->registered[$handle]->ver . "\n";
    }
}

echo "\nDone.\n";
