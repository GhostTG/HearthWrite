<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * One-shot OPcache reset for local dev. Visit once then delete this file.
 */
header('Content-Type: text/plain; charset=utf-8');
if (function_exists('opcache_reset')) {
    $ok = opcache_reset();
    echo 'opcache_reset: ' . ($ok ? 'ok' : 'failed') . "\n";
} else {
    echo "opcache_reset not available\n";
}
if (function_exists('wp_cache_flush')) {
    require dirname(__DIR__, 4) . '/wp-load.php';
    wp_cache_flush();
    echo "wp_cache_flush: ok\n";
}
echo "Done. Reload chapter page.\n";
