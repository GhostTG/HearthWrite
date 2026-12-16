<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
require 'c:/xampp/htdocs/WordPressWebsite/wp-load.php';
if (function_exists('hw_guidebook_load_seed')) {
    hw_guidebook_load_seed();
}
hw_guidebook_ensure_sections();
echo 'seeded=' . hw_guidebook_seed_core_articles(true) . PHP_EOL;
update_option('hw_guidebook_seeded_v13', '1', false);
update_option('hw_guidebook_seeded_v12', '1', false);
update_option('hw_guidebook_seeded_v11', '1', false);
update_option('hw_guidebook_seeded_v10', '1', false);
update_option('hw_guidebook_seeded_v9', '1', false);
update_option('hw_guidebook_seeded_v8', '1', false);
update_option('hw_guidebook_seeded_v7', '1', false);
update_option('hw_guidebook_seeded_v6', '1', false);
update_option('hw_guidebook_seeded_v5', '1', false);
update_option('hw_guidebook_seeded_v4', '1', false);
update_option('hw_guidebook_seeded_v3', '1', false);
update_option('hw_guidebook_seeded_v2', '1', false);
$need = [
    'how-ratings-work', 'how-discovery-decides', 'social-activity',
    'daily-and-weekly-goals', 'reporting-content',
    'fan-score', 'momentum', 'retention', 'drop-off', 'story-health',
    'fan-loyalty', 'fan-strength', 'strong-fan-share', 'bingeable', 'dedication',
    'consistency', 'popular', 'hidden-gem', 'confidence', 'snapshots',
    'follow', 'favorite', 'job-board', 'using-explore', 'using-rankings',
    'critically-acclaimed', 'weekly-prompt', 'community-features',
    'ratings-and-reviews', 'wanderer-and-emberwright', 'commons-trust',
];
foreach ($need as $slug) {
    $p = get_page_by_path($slug, OBJECT, 'hw_guide');
    $aud = $p ? get_post_meta($p->ID, 'hw_guide_audience', true) : '-';
    echo $slug . '=' . ($p ? 'ok:' . $aud : 'MISSING') . PHP_EOL;
}
