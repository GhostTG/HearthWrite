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
foreach ([433, 444] as $id) {
    $err = get_post_meta($id, '_wpcode_last_error', true);
    echo "Snippet #$id _wpcode_last_error: " . (empty($err) ? 'none' : 'present') . "\n";
    if (is_array($err)) {
        foreach (['time', 'error_time', 'timestamp', 'message'] as $k) {
            if (isset($err[$k])) {
                $v = $err[$k];
                if ($k !== 'message' && is_numeric($v)) {
                    $v .= ' (' . date('Y-m-d H:i:s', (int) $v) . ')';
                }
                echo "  $k: $v\n";
            }
        }
    }
}
