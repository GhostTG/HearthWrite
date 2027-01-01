<?php
/**
 * 0021 — Cosmetics v3 author-item columns + Studio Ads viewability/attribution columns.
 *
 * Updates:
 * - hw_cosmetic_items: adds description, asset_url, updated_at
 * - hw_ad_bids: adds remaining_micro_embers, impressions, clicks, attributed_follows, attributed_reads
 * - hw_ad_impressions: adds viewer_key, surface, story_id, idx_bid_viewer_day
 */

return [
    'label' => 'Cosmetics author columns & Studio Ads viewability/attribution columns',
    'up' => static function () {
        $theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
        if (!function_exists('hw_cosmetics_install') && is_readable($theme . '/profile-rpg/HearthWriteCosmetics.php')) {
            require_once $theme . '/profile-rpg/HearthWriteCosmetics.php';
        }
        if (!function_exists('hw_marketplace_install_tables') && is_readable($theme . '/monetization/HearthWriteMarketplace.php')) {
            require_once $theme . '/monetization/HearthWriteMarketplace.php';
        }
        $ran = [];
        if (function_exists('hw_cosmetics_install')) {
            delete_option('hw_cosmetics_db_v');
            hw_cosmetics_install();
            $ran[] = 'hw_cosmetics_install';
        }
        if (function_exists('hw_marketplace_install_tables')) {
            delete_option('hw_marketplace_db_v');
            hw_marketplace_install_tables();
            $ran[] = 'hw_marketplace_install_tables';
        }

        // Backfill remaining_micro_embers on any pre-1.2.0 open/paused bids.
        global $wpdb;
        if (is_object($wpdb) && function_exists('hw_marketplace_table')) {
            $bids = hw_marketplace_table('hw_ad_bids');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $bids)) === $bids) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, amount_embers, meta_json FROM %i WHERE remaining_micro_embers = 0 AND status IN ('open','paused')",
                    $bids
                ), ARRAY_A);
                foreach ((array) $rows as $row) {
                    $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
                    $rem = is_array($meta) && isset($meta['remaining_embers'])
                        ? max(0, (int) $meta['remaining_embers'])
                        : max(0, (int) ($row['amount_embers'] ?? 0));
                    $impr = is_array($meta) ? max(0, (int) ($meta['impressions'] ?? 0)) : 0;
                    $clks = is_array($meta) ? max(0, (int) ($meta['clicks'] ?? 0)) : 0;
                    $wpdb->update(
                        $bids,
                        [
                            'remaining_micro_embers' => $rem * 1000,
                            'impressions' => $impr,
                            'clicks' => $clks,
                        ],
                        ['id' => (int) ($row['id'] ?? 0)],
                        ['%d', '%d', '%d'],
                        ['%d']
                    );
                }
            }
        }

        return [
            'installers' => $ran,
            'tables' => ['hw_cosmetic_items', 'hw_ad_bids', 'hw_ad_impressions'],
        ];
    },
];
