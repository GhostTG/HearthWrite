<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
$html = file_get_contents('http://localhost/WordPressWebsite/story/vivaria-first-fiction/');
if (preg_match('/class="hw-cover"[^>]+src="([^"]+)"/', $html, $m)) {
    echo $m[1] . "\n";
} else {
    echo "not found\n";
}
