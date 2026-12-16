<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
define('WP_USE_THEMES', false);
require dirname(__DIR__, 4) . '/wp-load.php';

$id = 159;
echo "All meta for story {$id}:\n";
$meta = get_post_meta($id);
foreach ($meta as $k => $vals) {
    echo "  {$k} => " . wp_json_encode($vals) . "\n";
}

if (function_exists('pods')) {
    $pod = pods('story', $id);
    if ($pod && $pod->exists()) {
        echo "\nAll Pods fields:\n";
        foreach ($pod->fields() as $name => $def) {
            $val = $pod->field($name);
            if ($val === null || $val === '' || $val === [] || $val === false) {
                continue;
            }
            if (is_array($val) && isset($val['ID'])) {
                echo "  {$name} => attachment/id " . ($val['ID'] ?? '?') . "\n";
            } elseif (is_scalar($val) && strlen((string) $val) < 120) {
                echo "  {$name} => {$val}\n";
            } else {
                echo "  {$name} => " . wp_json_encode($val) . "\n";
            }
        }
    }
}
