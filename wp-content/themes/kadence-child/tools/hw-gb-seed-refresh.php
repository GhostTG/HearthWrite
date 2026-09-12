<?php
require 'c:/xampp/htdocs/WordPressWebsite/wp-load.php';
hw_guidebook_ensure_sections();
echo 'seeded=' . hw_guidebook_seed_core_articles(true) . PHP_EOL;
update_option('hw_guidebook_seeded_v6', '1', false);
update_option('hw_guidebook_seeded_v5', '1', false);
update_option('hw_guidebook_seeded_v4', '1', false);
update_option('hw_guidebook_seeded_v3', '1', false);
update_option('hw_guidebook_seeded_v2', '1', false);
$need = ['fan-score','momentum','retention','drop-off','story-health','fan-loyalty','fan-strength','strong-fan-share','bingeable','dedication','consistency','popular','hidden-gem','confidence','snapshots'];
foreach ($need as $slug) {
    $p = get_page_by_path($slug, OBJECT, 'hw_guide');
    $aud = $p ? get_post_meta($p->ID, 'hw_guide_audience', true) : '-';
    echo $slug . '=' . ($p ? 'ok:' . $aud : 'MISSING') . PHP_EOL;
}
