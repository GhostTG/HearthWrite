<?php
/**
 * Ad marketplace schema. Artist storefront tables remain installed but are
 * archived (no Studio/public UX) until a later reconsideration.
 *
 * Billing is Embers (hard); fee bps live in HearthWriteMonetizationFees.php.
 *
 * @see docs/monetization-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_MARKETPLACE_DB_VERSION')) {
    define('HW_MARKETPLACE_DB_VERSION', '1.2.0');
}

if (!function_exists('hw_marketplace_table')) {
    function hw_marketplace_table($suffix) {
        return function_exists('hw_monetization_table')
            ? hw_monetization_table($suffix)
            : $GLOBALS['wpdb']->prefix . ltrim((string) $suffix, '_');
    }
}

if (!function_exists('hw_marketplace_install_tables')) {
    function hw_marketplace_install_tables() {
        if (get_option('hw_marketplace_db_v') === HW_MARKETPLACE_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $slots = hw_marketplace_table('hw_ad_slots');
        dbDelta("CREATE TABLE {$slots} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            slot_key VARCHAR(64) NOT NULL DEFAULT '',
            placement VARCHAR(64) NOT NULL DEFAULT '',
            tier VARCHAR(24) NOT NULL DEFAULT 'bronze',
            organic_reserve_bps INT NOT NULL DEFAULT 3000,
            status VARCHAR(24) NOT NULL DEFAULT 'active',
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_slot_key (slot_key),
            KEY idx_placement (placement),
            KEY idx_status (status)
        ) {$charset};");

        $bids = hw_marketplace_table('hw_ad_bids');
        dbDelta("CREATE TABLE {$bids} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            slot_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            bidder_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            amount_embers INT NOT NULL DEFAULT 0,
            remaining_micro_embers BIGINT UNSIGNED NOT NULL DEFAULT 0,
            impressions BIGINT UNSIGNED NOT NULL DEFAULT 0,
            clicks BIGINT UNSIGNED NOT NULL DEFAULT 0,
            attributed_follows INT UNSIGNED NOT NULL DEFAULT 0,
            attributed_reads INT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'open',
            period_start DATETIME NULL,
            period_end DATETIME NULL,
            idempotency_key VARCHAR(191) NOT NULL DEFAULT '',
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_bid_key (idempotency_key),
            KEY idx_slot_status (slot_id, status),
            KEY idx_status_period (status, period_start, period_end),
            KEY idx_bidder (bidder_id),
            KEY idx_story (story_id)
        ) {$charset};");

        $pools = hw_marketplace_table('hw_ad_sponsor_pools');
        dbDelta("CREATE TABLE {$pools} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            pool_key VARCHAR(64) NOT NULL DEFAULT '',
            owner_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            budget_embers INT NOT NULL DEFAULT 0,
            spent_embers INT NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'active',
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_pool_key (pool_key),
            KEY idx_owner (owner_id),
            KEY idx_story (story_id),
            KEY idx_status (status)
        ) {$charset};");

        $impressions = hw_marketplace_table('hw_ad_impressions');
        dbDelta("CREATE TABLE {$impressions} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bid_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            slot_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            viewer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            viewer_key VARCHAR(64) NOT NULL DEFAULT '',
            surface VARCHAR(32) NOT NULL DEFAULT '',
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            event_type VARCHAR(24) NOT NULL DEFAULT 'impression',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_bid (bid_id),
            KEY idx_bid_viewer_day (bid_id, viewer_key, event_type, created_at),
            KEY idx_story_event (story_id, event_type, created_at),
            KEY idx_slot_created (slot_id, created_at),
            KEY idx_viewer (viewer_id)
        ) {$charset};");

        $listings = hw_marketplace_table('hw_artist_listings');
        dbDelta("CREATE TABLE {$listings} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            seller_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            listing_type VARCHAR(24) NOT NULL DEFAULT 'unique',
            title VARCHAR(191) NOT NULL DEFAULT '',
            price_embers INT NOT NULL DEFAULT 0,
            inventory INT NOT NULL DEFAULT 1,
            status VARCHAR(24) NOT NULL DEFAULT 'draft',
            featured_until DATETIME NULL,
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_seller_status (seller_id, status),
            KEY idx_type (listing_type)
        ) {$charset};");

        $purchases = hw_marketplace_table('hw_artist_purchases');
        dbDelta("CREATE TABLE {$purchases} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            listing_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            seller_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            amount_embers INT NOT NULL DEFAULT 0,
            platform_fee_embers INT NOT NULL DEFAULT 0,
            seller_credit_embers INT NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'completed',
            idempotency_key VARCHAR(191) NOT NULL DEFAULT '',
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_purchase_key (idempotency_key),
            KEY idx_listing (listing_id),
            KEY idx_buyer (buyer_id),
            KEY idx_seller (seller_id)
        ) {$charset};");

        $cosmetics = hw_marketplace_table('hw_cosmetics_catalog');
        dbDelta("CREATE TABLE {$cosmetics} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            sku VARCHAR(64) NOT NULL DEFAULT '',
            title VARCHAR(191) NOT NULL DEFAULT '',
            currency VARCHAR(8) NOT NULL DEFAULT 'WSP',
            price INT NOT NULL DEFAULT 0,
            seller_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'active',
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_sku (sku),
            KEY idx_currency_status (currency, status)
        ) {$charset};");

        $fraud = hw_marketplace_table('hw_fraud_signals');
        dbDelta("CREATE TABLE {$fraud} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            signal_type VARCHAR(64) NOT NULL DEFAULT '',
            subject_type VARCHAR(32) NOT NULL DEFAULT '',
            subject_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            weight INT NOT NULL DEFAULT 1,
            meta_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_subject (subject_type, subject_id),
            KEY idx_type_created (signal_type, created_at),
            KEY idx_actor (actor_id)
        ) {$charset};");

        update_option('hw_marketplace_db_v', HW_MARKETPLACE_DB_VERSION);
    }
}
