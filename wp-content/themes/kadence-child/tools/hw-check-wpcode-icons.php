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
    'post_status' => 'any',
    'posts_per_page' => 50,
    's' => 'Icons Pack',
]);
foreach ($posts as $p) {
    echo "ID={$p->ID} title={$p->post_title} status={$p->post_status}\n";
    $c = $p->post_content;
    echo 'starts_with=' . json_encode(substr($c, 0, 40)) . "\n";
    echo 'has_open_tag=' . (strpos(ltrim($c), '<?php') === 0 ? 'yes' : 'no') . "\n";
    echo 'len=' . strlen($c) . "\n---\n";
}
