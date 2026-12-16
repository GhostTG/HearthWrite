<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
$f = dirname(__DIR__) . '/PHP/HearthWriteAuthorDashboardStoriesData.php';
$c = file_get_contents($f);
$start = strpos($c, '/* Cover resolution:');
$end = strpos($c, "if (!function_exists('hw_ad_get_story_display_status_label'))");
if ($start === false || $end === false) {
    fwrite(STDERR, "markers not found\n");
    exit(1);
}
$c = substr($c, 0, $start) . "/* Cover resolution: HearthWriteAuthorDashboardStoriesCover.php */\n\n" . substr($c, $end);
file_put_contents($f, $c);
echo "OK\n";
