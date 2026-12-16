<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * Web diagnostic: chapter reader source + WPCode cache state.
 * Visit once, then delete this file.
 */
require dirname(__DIR__, 4) . '/wp-load.php';

header('Content-Type: application/json; charset=utf-8');

$chapter_id = isset($_GET['chapter_id']) ? (int) $_GET['chapter_id'] : 0;
if ($chapter_id <= 0) {
    $chapter_id = (int) get_posts([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'numberposts' => 1,
        'orderby' => 'ID',
        'order' => 'DESC',
        'fields' => 'ids',
    ])[0] ?? 0;
}

$cached_code = '';
$cached = get_option('wpcode_snippets', []);
foreach ($cached as $snippets) {
    if (!is_array($snippets)) {
        continue;
    }
    foreach ($snippets as $snippet) {
        if ((int) ($snippet['id'] ?? 0) === 433) {
            $cached_code = (string) ($snippet['code'] ?? '');
            break 2;
        }
    }
}

$post_code = (string) get_post_field('post_content', 433);

$report = [
    'KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP' => defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP,
    'hw_chapter_layout_v1_render_exists' => function_exists('hw_chapter_layout_v1_render'),
    'wpcode_433_post_bytes' => strlen($post_code),
    'wpcode_433_cache_bytes' => strlen($cached_code),
    'cache_matches_post' => md5($cached_code) === md5($post_code),
    'cache_has_RENDER_BUILD' => strpos($cached_code, 'RENDER-BUILD') !== false,
    'post_has_RENDER_BUILD' => strpos($post_code, 'RENDER-BUILD') !== false,
    'chapter_id' => $chapter_id,
];

if (function_exists('hw_chapter_layout_v1_render') && $chapter_id > 0) {
    $html = hw_chapter_layout_v1_render($chapter_id, '<p>probe</p>');
    $report['render_bytes'] = strlen($html);
    $report['render_has_RENDER_BUILD'] = strpos($html, 'RENDER-BUILD') !== false;
    $report['render_has_progress_head'] = strpos($html, 'hw-chapter-progress-chrome__head') !== false;
    $report['render_has_distraction'] = strpos($html, 'data-hw-distraction-toggle') !== false;
}

do_action('wp_enqueue_scripts');
global $wp_styles, $wp_scripts;
$report['enqueued_kchw_css'] = wp_style_is('kchw-hw-chapter-reader', 'enqueued') || wp_style_is('kchw-hw-chapter-reader', 'done');
$report['enqueued_kchw_js'] = wp_script_is('kchw-hw-chapter-reader', 'enqueued') || wp_script_is('kchw-hw-chapter-reader', 'done');
$report['enqueued_wpcode_js'] = wp_script_is('hw-chapter-reader', 'enqueued') || wp_script_is('hw-chapter-reader', 'done');
if (isset($wp_styles->registered['kchw-hw-chapter-reader'])) {
    $report['kchw_css_ver'] = (string) $wp_styles->registered['kchw-hw-chapter-reader']->ver;
}
if (isset($wp_scripts->registered['kchw-hw-chapter-reader'])) {
    $report['kchw_js_ver'] = (string) $wp_scripts->registered['kchw-hw-chapter-reader']->ver;
}
if (isset($wp_scripts->registered['hw-chapter-reader'])) {
    $report['wpcode_js_ver'] = (string) $wp_scripts->registered['hw-chapter-reader']->ver;
}

echo wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
