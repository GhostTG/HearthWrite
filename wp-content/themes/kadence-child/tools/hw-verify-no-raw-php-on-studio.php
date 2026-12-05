<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
define('WP_USE_THEMES', true);
$_SERVER['REQUEST_URI'] = '/WordPressWebsite/studio/?hw_dashboard=stories';
require dirname(__DIR__, 4) . '/wp-load.php';
wp_set_current_user(1);
ob_start();
$query = new WP_Query(['pagename' => 'studio', 'post_type' => 'page']);
if ($query->have_posts()) {
    while ($query->have_posts()) {
        $query->the_post();
        the_content();
    }
}
$html = ob_get_clean();
$needles = ['Hearthwrite Icon Pack v1', 'function hw_icon', '<?php', 'HearthWriteAuthorDashboardStoriesRender'];
foreach ($needles as $n) {
    echo $n . '=' . (stripos($html, $n) !== false ? 'FOUND' : 'ok') . "\n";
}
