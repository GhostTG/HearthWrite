<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 4) . '/wp-load.php';
$p = get_page_by_path('studio');
if (!$p) {
    echo "no studio page\n";
    exit(1);
}
echo 'ID=' . $p->ID . "\n";
echo 'content_length=' . strlen($p->post_content) . "\n";
echo "---\n";
echo $p->post_content;
