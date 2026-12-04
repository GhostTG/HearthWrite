<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * Disable WPCode snippet #444 (HearthWrite Icons Pack) — child theme loads the real PHP file.
 * Run: php wp-content/themes/kadence-child/tools/hw-wpcode-disable-icons-pack-444.php
 */
require dirname(__DIR__, 4) . '/wp-load.php';

$id = 444;
$post = get_post($id);
if (!$post || $post->post_type !== 'wpcode') {
    fwrite(STDERR, "Snippet #{$id} not found.\n");
    exit(1);
}

$content = (string) $post->post_content;
$starts_ok = strpos(ltrim($content), '<?php') === 0;

if ($post->post_status === 'publish') {
    $r = wp_update_post([
        'ID' => $id,
        'post_status' => 'draft',
    ], true);
    if (is_wp_error($r)) {
        fwrite(STDERR, $r->get_error_message() . "\n");
        exit(1);
    }
    echo "Drafted WPCode snippet #{$id} ({$post->post_title}).\n";
} else {
    echo "Snippet #{$id} already status={$post->post_status}.\n";
}

echo 'Child theme hw_icon=' . (function_exists('hw_icon') ? 'yes' : 'no') . "\n";
echo 'Snippet had <?php opener=' . ($starts_ok ? 'yes' : 'no') . "\n";
