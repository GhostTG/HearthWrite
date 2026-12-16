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

if (!function_exists('hw_chapter_discussion_allowed_emojis')) {
    echo "hw_chapter_discussion_allowed_emojis: NOT LOADED (enable KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP or WPCode discussion PHP)\n";
    exit(1);
}

$allowed = hw_chapter_discussion_allowed_emojis();
echo 'allowed count: ' . count($allowed) . "\n";
echo 'has fire: ' . (in_array('🔥', $allowed, true) ? 'yes' : 'no') . "\n";
echo 'has brain: ' . (in_array('🧠', $allowed, true) ? 'yes' : 'no') . "\n";
echo 'has yellow heart: ' . (in_array('💛', $allowed, true) ? 'yes' : 'no') . "\n";

$chapter_id = isset($argv[1]) ? (int) $argv[1] : 0;
if ($chapter_id <= 0) {
    global $wpdb;
    $chapter_id = (int) $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_type='chapter' AND post_status='publish' LIMIT 1");
}
if ($chapter_id <= 0) {
    echo "No chapter found\n";
    exit(1);
}

$_POST['chapter_id'] = (string) $chapter_id;
$_POST['story_id'] = (string) (function_exists('hw_chapter_discussion_story_id_for_chapter')
    ? hw_chapter_discussion_story_id_for_chapter($chapter_id)
    : 0);
$_POST['emoji'] = '🔥';
$_POST['nonce'] = wp_create_nonce('hw_story_nonce');

ob_start();
try {
    hw_ajax_set_chapter_emoji_reaction();
} catch (Throwable $e) {
    ob_end_clean();
    echo 'exception: ' . $e->getMessage() . "\n";
    exit(1);
}
$out = ob_get_clean();
echo "chapter_id=$chapter_id\n";
echo "response: $out\n";
