<?php
/**
 * Force-refresh Guidebook seed articles (CLI).
 * Usage: php infra/bin/hw-guidebook-seed.php
 */
require dirname(__DIR__, 2) . '/wp-load.php';

if (!function_exists('hw_guidebook_load_seed')) {
    fwrite(STDERR, "Guidebook loader missing\n");
    exit(1);
}

hw_guidebook_ensure_sections();
hw_guidebook_ensure_page();
hw_guidebook_load_seed();

if (!function_exists('hw_guidebook_seed_core_articles')) {
    fwrite(STDERR, "Seed defs missing\n");
    exit(1);
}

$count = hw_guidebook_seed_core_articles(true);
update_option('hw_guidebook_seeded_v13', '1', false);
update_option('hw_guidebook_seeded_v12', '1', false);
update_option('hw_guidebook_seeded_v11', '1', false);
update_option('hw_guidebook_seeded_v10', '1', false);

$orig = get_page_by_path('originality', OBJECT, defined('HW_GUIDE_CPT') ? HW_GUIDE_CPT : 'hw_guide');
echo "seeded_count={$count}\n";
echo 'originality_id=' . ($orig instanceof WP_Post ? (int) $orig->ID : 0) . "\n";
echo 'originality_url=' . ($orig instanceof WP_Post ? get_permalink($orig) : '') . "\n";
