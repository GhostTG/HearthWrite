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

if (function_exists('hw_story_hero_load_php_render')) {
    hw_story_hero_load_php_render();
}

$q = new WP_Query([
    'post_type' => 'chapter',
    'post_status' => 'publish',
    'posts_per_page' => 8,
    'orderby' => 'ID',
    'order' => 'DESC',
]);
foreach ($q->posts as $p) {
    $has = strpos((string) $p->post_content, 'data-hw-chapter-layout-v1') !== false;
    echo $p->ID . ' ' . $p->post_name . ' layout_in_raw_content=' . ($has ? 'yes' : 'no') . "\n";
}

$chapter_id = !empty($q->posts) ? (int) $q->posts[0]->ID : 0;
if ($chapter_id && function_exists('hw_chapter_layout_v1_render')) {
    $html = hw_chapter_layout_v1_render($chapter_id, '<p>probe body</p>');
    echo "\nDirect hw_chapter_layout_v1_render(#{$chapter_id}):\n";
    echo '  html_bytes=' . strlen($html) . "\n";
    echo '  progress_head=' . (strpos($html, 'hw-chapter-progress-chrome__head') !== false ? 'yes' : 'no') . "\n";
    echo '  READING PROGRESS=' . (strpos($html, 'READING PROGRESS') !== false ? 'yes' : 'no') . "\n";
    echo '  inline_polish_v2=' . (strpos($html, 'Reader polish v2') !== false ? 'yes' : 'no') . "\n";
}
