<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * Build book-spine faces (72×480 spine + rotated flat) and `hw_spine` meta for every
 * published story from its real cover (H3 homepage). Same as `wp hw spines backfill`.
 *
 *   php wp-content/themes/kadence-child/tools/hw-spines-backfill.php [--force]
 *
 * Safe to re-run: unchanged covers are skipped unless --force.
 */
if (!defined('ABSPATH')) {
    require dirname(__DIR__, 4) . '/wp-load.php';
}
if (!function_exists('hw_spine_backfill')) {
    fwrite(STDERR, "hw_spine_backfill() missing: is PHP/HearthWriteSpines.php loaded?\n");
    exit(1);
}
$force = in_array('--force', (array) ($argv ?? []), true);
$counts = hw_spine_backfill($force, static function ($id, $result) {
    echo $id . ' ' . get_the_title($id) . ' => ' . $result . "\n";
});
echo wp_json_encode($counts) . "\n";
exit(!empty($counts['error']) ? 2 : 0);
