<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 4) . '/wp-load.php';
$posts = get_posts([
    'post_type' => 'wpcode',
    'post_status' => 'publish',
    'posts_per_page' => 100,
    'orderby' => 'ID',
    'order' => 'ASC',
]);
foreach ($posts as $p) {
    $c = (string) $p->post_content;
    $start = substr(ltrim($c), 0, 60);
    $bad = (
        stripos($c, 'HearthWriteAuthorDashboard') !== false
        || stripos($c, 'hw_author_dashboard_render_stories') !== false
        || stripos($c, 'HearthWriteAuthorDashboardLibrary.css') !== false
        || stripos($c, 'function initStoriesPage') !== false
        || (strpos(ltrim($c), '<?php') !== 0 && preg_match('/^\s*\/\*\*/', $c))
    );
    if ($bad) {
        echo "BAD ID={$p->ID} {$p->post_title}\n";
        echo "start=" . json_encode($start) . "\n---\n";
    }
}
