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

if (!function_exists('hw_home_get_snapshot')) {
    fwrite(STDERR, "Homepage functions not loaded.\n");
    exit(1);
}

$snap = hw_home_get_snapshot();
$env = wp_get_environment_type();
$trend = hw_home_hydrate_snapshot_ids(hw_home_get_snapshot_section_ids('trending_ids'), 6);
$pop = hw_home_hydrate_snapshot_ids(hw_home_get_snapshot_section_ids('popular_ids'), 6);
$allow = hw_home_strip_placeholders_allowed($snap);
$trend_disp = hw_home_pad_strip_rows($trend, $snap, 6);
$feat = hw_home_get_story_card_data(hw_home_get_featured_story_id());
$hero = hw_home_build_hero_slides($snap, $feat, $trend, $pop, [], [], null, 5);
$stats = hw_home_get_platform_stats_row();

echo wp_json_encode([
    'env' => $env,
    'published_stories' => (int) (wp_count_posts('story')->publish ?? 0),
    'sparse' => hw_home_catalog_is_sparse(8),
    'placeholders_allowed' => $allow,
    'trending_display' => count($trend_disp),
    'popular_display' => count(hw_home_pad_strip_rows($pop, $snap, 6)),
    'hero_slides' => count($hero),
    'stats' => $stats,
], JSON_PRETTY_PRINT) . "\n";
