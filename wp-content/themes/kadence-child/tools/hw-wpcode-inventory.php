<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * Dump WPCode snippet inventory for ACTIVE_SNIPPETS.md (CLI).
 * Does NOT deactivate snippets — report only.
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
require dirname(__DIR__, 4) . '/wp-load.php';

$posts = get_posts([
    'post_type' => 'wpcode',
    'post_status' => ['publish', 'draft', 'private'],
    'posts_per_page' => 200,
    'orderby' => 'ID',
    'order' => 'ASC',
]);

$markers = [
    'hw_table_name' => 'HearthWriteCoreSystems.php',
    'hw_icon' => 'HearthWriteIconsPack.php',
    'hw_story_hero_shortcode' => 'HearthWriteStoryHeroShortcode.php',
    'hw_ajax_track_chapter_open' => 'HearthWriteTracking1.php',
    'hw_calculate_story_metrics' => 'HearthWriteMetricsEngine.php',
];

echo "| ID | Title | Status | Overlaps | Last verified |\n";
echo "|----|-------|--------|----------|---------------|\n";
$today = gmdate('Y-m-d');
foreach ($posts as $p) {
    $content = (string) $p->post_content;
    $hits = [];
    foreach ($markers as $sym => $file) {
        if (preg_match('/function\s+' . preg_quote($sym, '/') . '\s*\(/', $content)) {
            $hits[] = $sym . '→' . $file;
        }
    }
    $overlap = $hits ? implode('; ', $hits) : '—';
    $title = str_replace('|', '/', $p->post_title);
    echo "| {$p->ID} | {$title} | {$p->post_status} | {$overlap} | {$today} |\n";
}

$flag = defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP;
echo "\nKCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=" . ($flag ? 'true' : 'false') . "\n";
