<?php
/**
 * Profile cosmetics catalog, inventory, equip, and showcase.
 *
 * Pure flair: never gates reading, trust, XP, reviews, or discovery.
 * Currency: site_currency → Wisps; real_money → Embers.
 *
 * @package Kadence_Child
 * @see docs/monetization-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_COSMETICS_DB_VERSION')) {
    define('HW_COSMETICS_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_cosmetics_table')) {
    /**
     * @param string $suffix Table suffix (e.g. hw_cosmetic_items).
     */
    function hw_cosmetics_table($suffix) {
        return function_exists('hw_monetization_table')
            ? hw_monetization_table($suffix)
            : $GLOBALS['wpdb']->prefix . ltrim((string) $suffix, '_');
    }
}

if (!function_exists('hw_cosmetics_categories')) {
    /**
     * Shop filter categories (v2 full-spectrum modular customization).
     *
     * @return list<string>
     */
    function hw_cosmetics_categories() {
        return [
            'theme_pack',
            'avatar_frame',
            'nameplate_kit',
            'badge',
            'profile_backdrop',
            'container_style',
            'shelf_style',
            'sticker_pack',
            'spotlight_fx',
            'room_theme',
            'interaction_fx',
            'reader_kit',
        ];
    }
}

if (!function_exists('hw_cosmetics_slot_categories')) {
    /**
     * Equipped-table + pack slots (v3 packaged slots + legacy v2 keys for backwards compatibility).
     *
     * @return list<string>
     */
    function hw_cosmetics_slot_categories() {
        return array_values(array_unique(array_merge(
            hw_cosmetics_categories(),
            [
                'shelf_material', 'bg_texture', 'window_scene', 'ledge_prop',
                'reader_divider', 'reader_paper', 'typing_fx', 'action_fx',
                'profile_banner', 'username_fx', 'surface_finish', 'alcove_ambient',
                'reader_dropcap', 'reader_ribbon', 'sprint_finish_fx', 'desk_blotter',
                'profile_spines', 'flair_sigil', 'cover_glow', 'pack', 'banner',
                'username_effect', 'border', 'theme',
            ]
        )));
    }
}

if (!function_exists('hw_cosmetics_toggleable_parts')) {
    /**
     * Canonical sub-part toggles allowed per v3 packaged cosmetic category.
     *
     * @return array<string,list<string>>
     */
    function hw_cosmetics_toggleable_parts() {
        return [
            'avatar_frame' => ['frame', 'aura'],
            'nameplate_kit' => ['name_fx', 'title_pill', 'profile_font'],
            'profile_backdrop' => ['backdrop', 'hover_card', 'motion'],
            'container_style' => ['stage', 'corners', 'dividers'],
            'shelf_style' => ['plank', 'spines'],
            'spotlight_fx' => ['cover_glow', 'stat_bars'],
            'room_theme' => ['palette', 'wall', 'window', 'ledge_prop'],
            'interaction_fx' => ['cursor', 'trail', 'typing_fx', 'action_fx'],
            'reader_kit' => ['paper', 'divider', 'drop_cap', 'ribbon'],
        ];
    }
}

if (!function_exists('hw_cosmetics_allowed_tile_keys')) {
    /**
     * Whitelisted profile Bento tile keys that may receive per-tile container_style overrides.
     *
     * @return list<string>
     */
    function hw_cosmetics_allowed_tile_keys() {
        return [
            'featured', 'streak', 'genres', 'favorites', 'quote',
            'seals', 'reading', 'latest', 'published', 'note', 'prompts',
        ];
    }
}

if (!function_exists('hw_cosmetics_part_prefs_get')) {
    /**
     * Return sanitized per-part toggle map and per-tile container_style override map.
     *
     * @return array{parts:array<string,array<string,bool>>,tiles:array<string,int>}
     */
    /**
     * @param int $user_id
     * @return array<string, mixed>
     */
    function hw_cosmetics_part_prefs_get($user_id) {
        $user_id = absint($user_id);
        $out = ['parts' => [], 'tiles' => []];
        if ($user_id <= 0) {
            return $out;
        }
        $raw = get_user_meta($user_id, 'hw_cosmetics_part_prefs', true);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return $out;
        }
        $allowed_parts = hw_cosmetics_toggleable_parts();
        if (!empty($raw['parts']) && is_array($raw['parts'])) {
            foreach ($raw['parts'] as $cat => $pmap) {
                $cat = sanitize_key((string) $cat);
                if (!isset($allowed_parts[$cat]) || !is_array($pmap)) {
                    continue;
                }
                foreach ($pmap as $part => $val) {
                    $part = sanitize_key((string) $part);
                    if (in_array($part, $allowed_parts[$cat], true)) {
                        $out['parts'][$cat][$part] = (bool) $val;
                    }
                }
            }
        }
        $allowed_tiles = hw_cosmetics_allowed_tile_keys();
        if (!empty($raw['tiles']) && is_array($raw['tiles'])) {
            foreach ($raw['tiles'] as $box => $item_id) {
                $box = sanitize_key((string) $box);
                $iid = absint($item_id);
                if ($iid > 0 && in_array($box, $allowed_tiles, true)) {
                    $out['tiles'][$box] = $iid;
                }
            }
        }
        return $out;
    }
}

if (!function_exists('hw_cosmetics_toggle_part')) {
    /**
     * Toggle a single sub-part of a packaged cosmetic category on or off.
     *
     * @return array{ok:bool,message?:string,prefs?:array<string,mixed>}
     */
    /**
     * @param int    $user_id
     * @param string $category
     * @param string $part
     * @param bool   $enabled
     * @return array<string, mixed>
     */
    function hw_cosmetics_toggle_part($user_id, $category, $part, $enabled) {
        $user_id = absint($user_id);
        $category = sanitize_key((string) $category);
        $part = sanitize_key((string) $part);
        if ($user_id <= 0) {
            return ['ok' => false, 'message' => __('Sign in required.', 'default')];
        }
        $allowed = hw_cosmetics_toggleable_parts();
        if (!isset($allowed[$category]) || !in_array($part, $allowed[$category], true)) {
            return ['ok' => false, 'message' => __('Invalid cosmetic part.', 'default')];
        }
        $prefs = hw_cosmetics_part_prefs_get($user_id);
        $prefs['parts'][$category][$part] = (bool) $enabled;
        update_user_meta($user_id, 'hw_cosmetics_part_prefs', wp_json_encode($prefs));
        return ['ok' => true, 'prefs' => $prefs];
    }
}

if (!function_exists('hw_cosmetics_set_tile_style')) {
    /**
     * Assign (or clear, when $item_id === 0) an owned container_style cosmetic to a specific profile Bento tile.
     *
     * @return array{ok:bool,message?:string,prefs?:array<string,mixed>}
     */
    /**
     * @param int    $user_id
     * @param string $box_key
     * @param int    $item_id
     * @return array<string, mixed>
     */
    function hw_cosmetics_set_tile_style($user_id, $box_key, $item_id) {
        $user_id = absint($user_id);
        $box_key = sanitize_key((string) $box_key);
        $item_id = absint($item_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'message' => __('Sign in required.', 'default')];
        }
        if (!in_array($box_key, hw_cosmetics_allowed_tile_keys(), true)) {
            return ['ok' => false, 'message' => __('Invalid profile tile.', 'default')];
        }
        $prefs = hw_cosmetics_part_prefs_get($user_id);
        if ($item_id === 0) {
            unset($prefs['tiles'][$box_key]);
            update_user_meta($user_id, 'hw_cosmetics_part_prefs', wp_json_encode($prefs));
            return ['ok' => true, 'prefs' => $prefs];
        }
        $item = hw_cosmetics_get_item($item_id);
        if (!$item || ($item['category'] ?? '') !== 'container_style') {
            return ['ok' => false, 'message' => __('Item is not a container style.', 'default')];
        }
        $is_free = ($item['source_type'] ?? '') === 'free';
        if (!$is_free && !hw_cosmetics_user_owns($user_id, $item_id)) {
            return ['ok' => false, 'message' => __('You do not own this container style.', 'default')];
        }
        $prefs['tiles'][$box_key] = $item_id;
        update_user_meta($user_id, 'hw_cosmetics_part_prefs', wp_json_encode($prefs));
        return ['ok' => true, 'prefs' => $prefs];
    }
}

if (!function_exists('hw_cosmetics_rarities')) {
    /** @return list<string> */
    function hw_cosmetics_rarities() {
        return ['common', 'uncommon', 'rare', 'epic', 'legendary'];
    }
}

if (!function_exists('hw_cosmetics_acquisition_labels')) {
    /**
     * Flair-only labels — never "Verified" / quality signals.
     *
     * @return array<string,string>
     */
    function hw_cosmetics_acquisition_labels() {
        return [
            'purchased' => __('Shop', 'default'),
            'earned' => __('Earned', 'default'),
            'creator' => __('Creator flair', 'default'),
            'grant' => __('Grant', 'default'),
            'free' => __('Free', 'default'),
        ];
    }
}

if (!function_exists('hw_cosmetics_active_seasons')) {
    /** @return list<string> */
    function hw_cosmetics_active_seasons() {
        $raw = get_option('hw_cosmetic_active_seasons', ['hearth-launch']);
        if (!is_array($raw)) {
            $raw = [];
        }
        $out = [];
        foreach ($raw as $key) {
            $key = sanitize_key((string) $key);
            if ($key !== '') {
                $out[] = $key;
            }
        }
        return array_values(array_unique($out));
    }
}

if (!function_exists('hw_cosmetics_ensure_tables')) {
    /**
     * Create tables if schema version is current but this installer never ran.
     */
    function hw_cosmetics_ensure_tables() {
        global $wpdb;
        $tbl = hw_cosmetics_table('hw_cosmetic_items');
        $like = $wpdb->esc_like($tbl);
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like));
        if ($found === $tbl) {
            return true;
        }
        delete_option('hw_cosmetics_db_v');
        if (function_exists('hw_schema_run_installer_now')) {
            hw_schema_run_installer_now('hw_cosmetics_install');
        } elseif (function_exists('hw_cosmetics_install')) {
            hw_cosmetics_install();
        }
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like));
        return $found === $tbl;
    }
}

if (!function_exists('hw_cosmetics_install')) {
    function hw_cosmetics_install() {
        if (get_option('hw_cosmetics_db_v') === HW_COSMETICS_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $items = hw_cosmetics_table('hw_cosmetic_items');
        dbDelta("CREATE TABLE {$items} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug VARCHAR(64) NOT NULL DEFAULT '',
            name VARCHAR(191) NOT NULL DEFAULT '',
            category VARCHAR(32) NOT NULL DEFAULT 'badge',
            rarity VARCHAR(24) NOT NULL DEFAULT 'common',
            source_type VARCHAR(24) NOT NULL DEFAULT 'purchase',
            currency_type VARCHAR(24) NOT NULL DEFAULT 'site_currency',
            price INT NOT NULL DEFAULT 0,
            tier VARCHAR(24) NOT NULL DEFAULT 'standard',
            acquisition_badge VARCHAR(24) NOT NULL DEFAULT 'purchased',
            is_seasonal TINYINT(1) NOT NULL DEFAULT 0,
            re_earnable TINYINT(1) NOT NULL DEFAULT 0,
            season_key VARCHAR(64) NOT NULL DEFAULT '',
            asset_key VARCHAR(64) NOT NULL DEFAULT '',
            meta_json LONGTEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_slug (slug),
            KEY idx_cat_active (category, is_active),
            KEY idx_rarity (rarity),
            KEY idx_source (source_type),
            KEY idx_season (season_key, is_seasonal)
        ) {$charset};");

        $inventory = hw_cosmetics_table('hw_cosmetic_inventory');
        dbDelta("CREATE TABLE {$inventory} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            acquired_via VARCHAR(24) NOT NULL DEFAULT 'purchase',
            acquired_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_item (user_id, item_id),
            KEY idx_user (user_id),
            KEY idx_item (item_id)
        ) {$charset};");

        $equipped = hw_cosmetics_table('hw_cosmetic_equipped');
        dbDelta("CREATE TABLE {$equipped} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            category VARCHAR(32) NOT NULL DEFAULT '',
            item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_cat (user_id, category),
            KEY idx_item (item_id)
        ) {$charset};");

        $showcase = hw_cosmetics_table('hw_cosmetic_showcase');
        dbDelta("CREATE TABLE {$showcase} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            slot TINYINT UNSIGNED NOT NULL DEFAULT 1,
            item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_slot (user_id, slot),
            KEY idx_user (user_id)
        ) {$charset};");

        $rules = hw_cosmetics_table('hw_cosmetic_earn_rules');
        dbDelta("CREATE TABLE {$rules} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            rule_key VARCHAR(64) NOT NULL DEFAULT '',
            milestone_type VARCHAR(64) NOT NULL DEFAULT '',
            threshold INT NOT NULL DEFAULT 1,
            item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            meta_json LONGTEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_rule_key (rule_key),
            KEY idx_milestone (milestone_type, is_active),
            KEY idx_item (item_id)
        ) {$charset};");

        update_option('hw_cosmetics_db_v', HW_COSMETICS_DB_VERSION, false);
        if (function_exists('hw_cosmetics_seed_catalog')) {
            hw_cosmetics_seed_catalog();
        }
    }
}

if (!function_exists('hw_cosmetics_seed_catalog')) {
    /**
     * Catalog seeder (v2). Legacy starter items were purged on 2026-12-15;
     * new modular v2 items are seeded idempotently as collections are approved.
     */
    /**
     * @param bool $force
     * @return void
     */
    function hw_cosmetics_seed_catalog($force = false) {
        if (!$force && (int) get_option('hw_cosmetics_seed_v', 0) >= 15) {
            return;
        }
        global $wpdb;
        hw_cosmetics_ensure_tables();
        $tbl = hw_cosmetics_table('hw_cosmetic_items');
        $now = current_time('mysql');

        // Common tier items are ALWAYS free (locked 2026-12-24).
        $free_item = static function (string $slug, string $name, string $category, string $asset_key, array $meta, int $sort): array {
            return [
                'slug' => $slug,
                'name' => $name,
                'category' => $category,
                'rarity' => 'common',
                'source_type' => 'free',
                'currency_type' => 'none',
                'price' => 0,
                'tier' => 'standard',
                'acquisition_badge' => 'free',
                'asset_key' => $asset_key,
                'meta_json' => wp_json_encode($meta),
                'sort_order' => $sort,
            ];
        };

        // Uncommon & Rare expansion items are earnable with Wisps (deliberate multi-week free grind).
        $wisp_item = static function (string $slug, string $name, string $category, string $rarity, int $price_wisps, string $asset_key, array $meta, int $sort): array {
            return [
                'slug' => $slug,
                'name' => $name,
                'category' => $category,
                'rarity' => $rarity,
                'source_type' => 'purchase',
                'currency_type' => 'site_currency',
                'price' => $price_wisps,
                'tier' => $rarity === 'rare' ? 'premium' : 'standard',
                'acquisition_badge' => 'purchased',
                'asset_key' => $asset_key,
                'meta_json' => wp_json_encode($meta),
                'sort_order' => $sort,
            ];
        };

        // Legendary flagship items are Embers-only (locked 2026-12-24).
        $ember_item = static function (string $slug, string $name, string $category, string $rarity, int $price_embers, string $asset_key, array $meta, int $sort): array {
            return [
                'slug' => $slug,
                'name' => $name,
                'category' => $category,
                'rarity' => $rarity,
                'source_type' => 'purchase',
                'currency_type' => 'real_money',
                'price' => $price_embers,
                'tier' => 'legendary',
                'acquisition_badge' => 'purchased',
                'asset_key' => $asset_key,
                'meta_json' => wp_json_encode($meta),
                'sort_order' => $sort,
            ];
        };

        // Founding Author exclusive flagship items (permanent grant, never sold).
        $founder_item = static function (string $slug, string $name, string $category, string $asset_key, array $meta, int $sort): array {
            return [
                'slug' => $slug,
                'name' => $name,
                'category' => $category,
                'rarity' => 'legendary',
                'source_type' => 'grant',
                'currency_type' => 'site_currency',
                'price' => 0,
                'tier' => 'legendary',
                'acquisition_badge' => 'Founding Author',
                'asset_key' => $asset_key,
                'meta_json' => wp_json_encode($meta),
                'sort_order' => $sort,
            ];
        };

        $items = [
            // Founding Author Exclusive Flagship Animated Avatar Frame
            $founder_item('first-hearth', __('First Hearth Phoenix Sovereign Ring', 'default'), 'avatar_frame', 'first-hearth', ['asset_path' => 'assets/cosmetics/frames/first-hearth.webp', 'style' => 'phoenix', 'frame_scale' => 1.92, 'animated' => true, 'grant' => 'early_supporter'], 1),
            // Flagship Legendary Animated Avatar Frames (Embers-only)
            $ember_item('moonlit-sakura-shrine', __('Moonlit Sakura Shrine Ring', 'default'), 'avatar_frame', 'legendary', 450, 'moonlit-sakura-shrine', ['asset_path' => 'assets/cosmetics/frames/moonlit-sakura-shrine.webp', 'style' => 'sakura', 'frame_scale' => 1.72, 'animated' => true, 'pixel_art' => true], 5),
            $ember_item('astral-orrery', __('Astral Orrery Brass Ring', 'default'), 'avatar_frame', 'legendary', 450, 'astral-orrery', ['asset_path' => 'assets/cosmetics/frames/astral-orrery.webp', 'style' => 'orrery', 'frame_scale' => 1.74, 'animated' => true], 6),
            $ember_item('neon-signal-1989', __('Neon Signal 1989 HUD Ring', 'default'), 'avatar_frame', 'legendary', 450, 'neon-signal-1989', ['asset_path' => 'assets/cosmetics/frames/neon-signal-1989.webp', 'style' => 'signal', 'frame_scale' => 1.76, 'animated' => true], 7),
            $ember_item('tiffany-conservatory', __('Tiffany Conservatory Stained-Glass Ring', 'default'), 'avatar_frame', 'legendary', 450, 'tiffany-conservatory', ['asset_path' => 'assets/cosmetics/frames/tiffany-conservatory.webp', 'style' => 'tiffany', 'frame_scale' => 1.76, 'animated' => true], 8),
            $ember_item('kintsugi-ink-ember', __('Kintsugi Ink & Ember Gold-Mended Ring', 'default'), 'avatar_frame', 'legendary', 450, 'kintsugi-ink-ember', ['asset_path' => 'assets/cosmetics/frames/kintsugi-ink-ember.webp', 'style' => 'kintsugi', 'frame_scale' => 1.76, 'animated' => true], 9),
            // 4 Free Starter Avatar Frames (Common = always free)
            $free_item('key-to-the-archive', __('Key to the Archive', 'default'), 'avatar_frame', 'key-to-the-archive', ['asset_path' => 'assets/cosmetics/frames/key-to-the-archive.webp', 'style' => 'archive', 'frame_scale' => 1.72], 10),
            $free_item('cathedral-rose-mosaic', __('Cathedral Rose Mosaic', 'default'), 'avatar_frame', 'cathedral-rose-mosaic', ['asset_path' => 'assets/cosmetics/frames/cathedral-rose-mosaic.webp', 'style' => 'cathedral', 'frame_scale' => 1.63], 20),
            $free_item('solstice-repousse', __('Solstice Repoussé', 'default'), 'avatar_frame', 'solstice-repousse', ['asset_path' => 'assets/cosmetics/frames/solstice-repousse.webp', 'style' => 'solstice', 'frame_scale' => 1.68], 30),
            $free_item('sovereign-imperial-laurel', __('Sovereign Imperial Laurel', 'default'), 'avatar_frame', 'sovereign-imperial-laurel', ['asset_path' => 'assets/cosmetics/frames/sovereign-imperial-laurel.webp', 'style' => 'laurel', 'frame_scale' => 1.82], 40),
            // 4 v3 Bespoke Circular SVG Avatar Frames (re-evaluated across Uncommon & Rare, priced in Wisps)
            $wisp_item('pastel-cloudberry', __('Cloudberry Blossom Halo', 'default'), 'avatar_frame', 'uncommon', 750, 'pastel-cloudberry', ['asset_path' => 'assets/cosmetics/frames/pastel-cloudberry.svg', 'style' => 'pastel', 'frame_scale' => 1.72], 50),
            $wisp_item('pixel-dusk-crown', __('Dusk Cartridge Pixel Ring', 'default'), 'avatar_frame', 'rare', 1350, 'pixel-dusk-crown', ['asset_path' => 'assets/cosmetics/frames/pixel-dusk-crown.svg', 'style' => 'pixel', 'frame_scale' => 1.72], 60),
            $wisp_item('celestial-astrolabe', __('Starlight Astrolabe Ring', 'default'), 'avatar_frame', 'rare', 1400, 'celestial-astrolabe', ['asset_path' => 'assets/cosmetics/frames/celestial-astrolabe.svg', 'style' => 'celestial', 'frame_scale' => 1.72], 70),
            $wisp_item('neon-outrun-ring', __('Warped Outrun Cyber Ring', 'default'), 'avatar_frame', 'rare', 1350, 'neon-outrun-ring', ['asset_path' => 'assets/cosmetics/frames/neon-outrun-ring.svg', 'style' => 'neon', 'frame_scale' => 1.74], 80),
        ];

        // 7 Approved v3 Archetype Modular Kits — distributed purposefully across Uncommon & Rare and priced in Wisps.
        // Uncommon archetypes: cozy-meadow, botanical-herbarium, pastel-cliffs (450-750 Wisps per piece)
        // Rare archetypes: pixel-dusk, neon-outrun, celestial-astrolabe, gothic-ash (900-1,400 Wisps per piece)
        $archetypes = [
            ['cozy-meadow', 'Hearthside Meadow', 'cozy', 'assets/cosmetics/backdrops/cozy-meadow.webp', 'assets/cosmetics/dividers/cozy-meadow-divider.svg', 'assets/cosmetics/cursors/cozy-quill.svg', 'Midnight Tea Club', 'uncommon'],
            ['botanical-herbarium', 'Sunlit Herbarium', 'botanical', 'assets/cosmetics/backdrops/botanical-forest.webp', 'assets/cosmetics/dividers/botanical-herbarium-divider.svg', 'assets/cosmetics/cursors/botanical-leaf.svg', 'Keeper of the Conservatory', 'uncommon'],
            ['pastel-cliffs', 'Cloudberry Cliffs', 'pastel', 'assets/cosmetics/backdrops/pastel-cliffs.webp', 'assets/cosmetics/dividers/pastel-cliffs-divider.svg', 'assets/cosmetics/cursors/pastel-wand.svg', 'Cloudberry Archivist', 'uncommon'],
            ['pixel-dusk', 'Dusk Cartridge 16-Bit', 'pixel', 'assets/cosmetics/backdrops/pixel-dusk.webp', 'assets/cosmetics/dividers/pixel-dusk-divider.svg', 'assets/cosmetics/cursors/pixel-gauntlet.svg', 'Level 99 Night Owl', 'rare'],
            ['neon-outrun', 'Warped Outrun 1989', 'neon', 'assets/cosmetics/backdrops/neon-warped-city.webp', 'assets/cosmetics/dividers/neon-outrun-divider.svg', 'assets/cosmetics/cursors/neon-laser.svg', 'Cyber Archive Runner', 'rare'],
            ['celestial-astrolabe', 'Starlight Astrolabe', 'celestial', 'assets/cosmetics/backdrops/celestial-nebula.webp', 'assets/cosmetics/dividers/celestial-astrolabe-divider.svg', 'assets/cosmetics/cursors/celestial-compass.svg', 'Archivist of the Long Night', 'rare'],
            ['gothic-ash', 'Cathedral of Ash', 'gothic', 'assets/cosmetics/backdrops/gothic-cathedral-town.webp', 'assets/cosmetics/dividers/gothic-ash-divider.svg', 'assets/cosmetics/cursors/gothic-dagger.svg', 'First Hearth Sovereign', 'rare'],
        ];

        $sort = 100;
        foreach ($archetypes as $a) {
            list($key, $label, $style, $bg_path, $div_path, $cur_path, $epithet, $base_rarity) = $a;
            $is_rare_set = ($base_rarity === 'rare');
            // Lighter single-surface accents stay Uncommon on Uncommon sets (450-600 WSP) and Rare on Rare sets (900-1100 WSP);
            // full-bleed backdrops, Cursor/FX kits, and Reader Editions scale to the top of their tier (750 WSP / 1400 WSP).
            $accent_rarity = $is_rare_set ? 'rare' : 'uncommon';
            $kit_rarity    = $is_rare_set ? 'rare' : 'uncommon';
            $p_accent      = $is_rare_set ? 900 : 450;
            $p_surface     = $is_rare_set ? 1100 : 600;
            $p_kit         = $is_rare_set ? 1400 : 750;

            $items[] = $wisp_item("backdrop-{$key}", sprintf(__('%s Backdrop', 'default'), $label), 'profile_backdrop', $kit_rarity, $p_kit, $key, ['asset_path' => $bg_path, 'style' => $style], $sort++);
            $items[] = $wisp_item("container-{$key}", sprintf(__('%s Container Style', 'default'), $label), 'container_style', $accent_rarity, $p_surface, $key, ['style' => $style], $sort++);
            $items[] = $wisp_item("nameplate-{$key}", sprintf(__('%s Nameplate Kit', 'default'), $label), 'nameplate_kit', $accent_rarity, $p_accent, $key, ['style' => $style, 'epithet' => $epithet], $sort++);
            $items[] = $wisp_item("shelf-{$key}", sprintf(__('%s Shelf & Spines', 'default'), $label), 'shelf_style', $accent_rarity, $p_surface, $key, ['style' => $style], $sort++);
            $items[] = $wisp_item("spotlight-{$key}", sprintf(__('%s Spotlight Halo', 'default'), $label), 'spotlight_fx', $accent_rarity, $p_accent, $key, ['style' => $style], $sort++);
            $items[] = $wisp_item("fx-{$key}", sprintf(__('%s Cursor & FX Kit', 'default'), $label), 'interaction_fx', $kit_rarity, $p_kit, $key, ['asset_path' => $cur_path, 'style' => $style], $sort++);
            $items[] = $wisp_item("reader-{$key}", sprintf(__('%s Reader Edition', 'default'), $label), 'reader_kit', $kit_rarity, $p_kit, $key, ['asset_path' => $div_path, 'style' => $style], $sort++);
        }

        // Flagship Legendary Embers-Only Collection: Moonlit Sakura Shrine (Animated 16-Bit Pixel Art)
        $items[] = $ember_item('backdrop-sakura-shrine', __('Moonlit Sakura Shrine Backdrop', 'default'), 'profile_backdrop', 'legendary', 450, 'sakura-shrine', ['asset_path' => 'assets/cosmetics/backdrops/moonlit-sakura-shrine.webp', 'style' => 'sakura', 'animated' => true, 'pixel_art' => true], $sort++);
        $items[] = $ember_item('container-sakura-shrine', __('Moonlit Sakura Shrine Container', 'default'), 'container_style', 'legendary', 250, 'sakura-shrine', ['style' => 'sakura'], $sort++);
        $items[] = $ember_item('nameplate-sakura-shrine', __('Moonlit Sakura Shrine Nameplate', 'default'), 'nameplate_kit', 'legendary', 250, 'sakura-shrine', ['style' => 'sakura', 'epithet' => 'Keeper of the Moonlit Shrine'], $sort++);
        $items[] = $ember_item('shelf-sakura-shrine', __('Moonlit Sakura Shrine Shelf & Spines', 'default'), 'shelf_style', 'legendary', 250, 'sakura-shrine', ['style' => 'sakura'], $sort++);
        $items[] = $ember_item('spotlight-sakura-shrine', __('Moonlit Sakura Shrine Spotlight', 'default'), 'spotlight_fx', 'legendary', 200, 'sakura-shrine', ['style' => 'sakura'], $sort++);
        $items[] = $ember_item('fx-sakura-shrine', __('Moonlit Sakura Shrine Cursor & FX', 'default'), 'interaction_fx', 'legendary', 300, 'sakura-shrine', ['asset_path' => 'assets/cosmetics/cursors/moonlit-sakura-shrine-cursor.svg', 'style' => 'sakura', 'pixel_art' => true], $sort++);
        $items[] = $ember_item('reader-sakura-shrine', __('Moonlit Sakura Shrine Reader Edition', 'default'), 'reader_kit', 'legendary', 300, 'sakura-shrine', ['asset_path' => 'assets/cosmetics/dividers/moonlit-sakura-shrine-divider.svg', 'style' => 'sakura', 'pixel_art' => true], $sort++);

        // Flagship Legendary Embers-Only Collection: Astral Orrery (3D PBR Brass & Sapphire Horology)
        $items[] = $ember_item('backdrop-astral-orrery', __('Astral Orrery Observatory Backdrop', 'default'), 'profile_backdrop', 'legendary', 450, 'astral-orrery', ['asset_path' => 'assets/cosmetics/backdrops/astral-orrery.webp', 'style' => 'orrery', 'animated' => true], $sort++);
        $items[] = $ember_item('container-astral-orrery', __('Astral Orrery Sapphire Container', 'default'), 'container_style', 'legendary', 250, 'astral-orrery', ['style' => 'orrery'], $sort++);
        $items[] = $ember_item('nameplate-astral-orrery', __('Astral Orrery Nameplate', 'default'), 'nameplate_kit', 'legendary', 250, 'astral-orrery', ['style' => 'orrery', 'epithet' => 'Master of the Orrery'], $sort++);
        $items[] = $ember_item('shelf-astral-orrery', __('Astral Orrery Brass & Sapphire Shelf', 'default'), 'shelf_style', 'legendary', 250, 'astral-orrery', ['style' => 'orrery'], $sort++);
        $items[] = $ember_item('spotlight-astral-orrery', __('Astral Orrery Starlight Spotlight', 'default'), 'spotlight_fx', 'legendary', 200, 'astral-orrery', ['style' => 'orrery'], $sort++);
        $items[] = $ember_item('fx-astral-orrery', __('Astral Orrery Brass Compass FX', 'default'), 'interaction_fx', 'legendary', 300, 'astral-orrery', ['asset_path' => 'assets/cosmetics/cursors/astral-orrery-cursor.svg', 'style' => 'orrery'], $sort++);
        $items[] = $ember_item('reader-astral-orrery', __('Astral Orrery Reader Edition', 'default'), 'reader_kit', 'legendary', 300, 'astral-orrery', ['asset_path' => 'assets/cosmetics/dividers/astral-orrery-divider.svg', 'style' => 'orrery'], $sort++);

        // Flagship Legendary Embers-Only Collection: Neon Signal 1989 (Cyber-HUD & 3D Synthwave Skyline)
        $items[] = $ember_item('backdrop-neon-signal-1989', __('Neon Signal 1989 Skyline Backdrop', 'default'), 'profile_backdrop', 'legendary', 450, 'neon-signal-1989', ['asset_path' => 'assets/cosmetics/backdrops/neon-signal-1989.webp', 'style' => 'signal', 'animated' => true], $sort++);
        $items[] = $ember_item('container-neon-signal-1989', __('Neon Signal 1989 Cyber Container', 'default'), 'container_style', 'legendary', 250, 'neon-signal-1989', ['style' => 'signal'], $sort++);
        $items[] = $ember_item('nameplate-neon-signal-1989', __('Neon Signal 1989 HUD Nameplate', 'default'), 'nameplate_kit', 'legendary', 250, 'neon-signal-1989', ['style' => 'signal', 'epithet' => 'Signal Architect'], $sort++);
        $items[] = $ember_item('shelf-neon-signal-1989', __('Neon Signal 1989 Laser Grid Shelf', 'default'), 'shelf_style', 'legendary', 250, 'neon-signal-1989', ['style' => 'signal'], $sort++);
        $items[] = $ember_item('spotlight-neon-signal-1989', __('Neon Signal 1989 Hologram Spotlight', 'default'), 'spotlight_fx', 'legendary', 200, 'neon-signal-1989', ['style' => 'signal'], $sort++);
        $items[] = $ember_item('fx-neon-signal-1989', __('Neon Signal 1989 Reticle Cursor FX', 'default'), 'interaction_fx', 'legendary', 300, 'neon-signal-1989', ['asset_path' => 'assets/cosmetics/cursors/neon-signal-1989-cursor.svg', 'style' => 'signal'], $sort++);
        $items[] = $ember_item('reader-neon-signal-1989', __('Neon Signal 1989 Reader Edition', 'default'), 'reader_kit', 'legendary', 300, 'neon-signal-1989', ['asset_path' => 'assets/cosmetics/dividers/neon-signal-1989-divider.svg', 'style' => 'signal'], $sort++);

        // Flagship Legendary Embers-Only Collection: Tiffany Conservatory (Art Nouveau Leaded Stained Glass)
        $items[] = $ember_item('backdrop-tiffany-conservatory', __('Tiffany Conservatory Glasshouse Backdrop', 'default'), 'profile_backdrop', 'legendary', 450, 'tiffany-conservatory', ['asset_path' => 'assets/cosmetics/backdrops/tiffany-conservatory.webp', 'style' => 'tiffany', 'animated' => true], $sort++);
        $items[] = $ember_item('container-tiffany-conservatory', __('Tiffany Conservatory Cathedral Container', 'default'), 'container_style', 'legendary', 250, 'tiffany-conservatory', ['style' => 'tiffany'], $sort++);
        $items[] = $ember_item('nameplate-tiffany-conservatory', __('Tiffany Conservatory Nameplate', 'default'), 'nameplate_kit', 'legendary', 250, 'tiffany-conservatory', ['style' => 'tiffany', 'epithet' => 'Keeper of the Glasshouse'], $sort++);
        $items[] = $ember_item('shelf-tiffany-conservatory', __('Tiffany Conservatory Bronze & Emerald Shelf', 'default'), 'shelf_style', 'legendary', 250, 'tiffany-conservatory', ['style' => 'tiffany'], $sort++);
        $items[] = $ember_item('spotlight-tiffany-conservatory', __('Tiffany Conservatory Sunbeam Spotlight', 'default'), 'spotlight_fx', 'legendary', 200, 'tiffany-conservatory', ['style' => 'tiffany'], $sort++);
        $items[] = $ember_item('fx-tiffany-conservatory', __('Tiffany Conservatory Stained-Glass Cursor FX', 'default'), 'interaction_fx', 'legendary', 300, 'tiffany-conservatory', ['asset_path' => 'assets/cosmetics/cursors/tiffany-conservatory-cursor.png', 'style' => 'tiffany'], $sort++);
        $items[] = $ember_item('reader-tiffany-conservatory', __('Tiffany Conservatory Reader Edition', 'default'), 'reader_kit', 'legendary', 300, 'tiffany-conservatory', ['asset_path' => 'assets/cosmetics/dividers/tiffany-conservatory-divider.png', 'style' => 'tiffany'], $sort++);

        // Flagship Legendary Embers-Only Collection: Kintsugi Ink & Ember (Fractured Obsidian & 24k Gold)
        $items[] = $ember_item('backdrop-kintsugi-ink-ember', __('Kintsugi Ink & Ember Lacquer Backdrop', 'default'), 'profile_backdrop', 'legendary', 450, 'kintsugi-ink-ember', ['asset_path' => 'assets/cosmetics/backdrops/kintsugi-ink-ember.webp', 'style' => 'kintsugi', 'animated' => true], $sort++);
        $items[] = $ember_item('container-kintsugi-ink-ember', __('Kintsugi Ink & Ember Stoneware Container', 'default'), 'container_style', 'legendary', 250, 'kintsugi-ink-ember', ['style' => 'kintsugi'], $sort++);
        $items[] = $ember_item('nameplate-kintsugi-ink-ember', __('Kintsugi Ink & Ember Gold-Leaf Nameplate', 'default'), 'nameplate_kit', 'legendary', 250, 'kintsugi-ink-ember', ['style' => 'kintsugi', 'epithet' => 'Mender of the Kiln'], $sort++);
        $items[] = $ember_item('shelf-kintsugi-ink-ember', __('Kintsugi Ink & Ember Lacquer Shelf', 'default'), 'shelf_style', 'legendary', 250, 'kintsugi-ink-ember', ['style' => 'kintsugi'], $sort++);
        $items[] = $ember_item('spotlight-kintsugi-ink-ember', __('Kintsugi Ink & Ember Hearth Spotlight', 'default'), 'spotlight_fx', 'legendary', 200, 'kintsugi-ink-ember', ['style' => 'kintsugi'], $sort++);
        $items[] = $ember_item('fx-kintsugi-ink-ember', __('Kintsugi Ink & Ember Stylus Cursor FX', 'default'), 'interaction_fx', 'legendary', 300, 'kintsugi-ink-ember', ['asset_path' => 'assets/cosmetics/cursors/kintsugi-ink-ember-cursor.png', 'style' => 'kintsugi'], $sort++);
        $items[] = $ember_item('reader-kintsugi-ink-ember', __('Kintsugi Ink & Ember Reader Edition', 'default'), 'reader_kit', 'legendary', 300, 'kintsugi-ink-ember', ['asset_path' => 'assets/cosmetics/dividers/kintsugi-ink-ember-divider.png', 'style' => 'kintsugi'], $sort++);

        // Founding Author Exclusive Flagship Collection: First Hearth (Phoenix Sovereign & Eternal Hearth)
        $items[] = $founder_item('backdrop-first-hearth', __('Hall of the First Hearth Sanctuary Backdrop', 'default'), 'profile_backdrop', 'first-hearth', ['asset_path' => 'assets/cosmetics/backdrops/first-hearth.webp', 'style' => 'phoenix', 'animated' => true, 'grant' => 'early_supporter'], $sort++);
        $items[] = $founder_item('container-first-hearth', __('First Hearth Sovereign Reliquary Container', 'default'), 'container_style', 'first-hearth', ['style' => 'phoenix', 'grant' => 'early_supporter'], $sort++);
        $items[] = $founder_item('nameplate-first-hearth', __('First Hearth Molten Sovereign Nameplate', 'default'), 'nameplate_kit', 'first-hearth', ['style' => 'phoenix', 'epithet' => 'Founder of the First Hearth', 'grant' => 'early_supporter'], $sort++);
        $items[] = $founder_item('shelf-first-hearth', __('First Hearth Phoenix-Gilt Shelf & Spines', 'default'), 'shelf_style', 'first-hearth', ['style' => 'phoenix', 'grant' => 'early_supporter'], $sort++);
        $items[] = $founder_item('spotlight-first-hearth', __('First Hearth Solar Phoenix Spotlight', 'default'), 'spotlight_fx', 'first-hearth', ['style' => 'phoenix', 'grant' => 'early_supporter'], $sort++);
        $items[] = $founder_item('fx-first-hearth', __('First Hearth Phoenix Quill Cursor FX', 'default'), 'interaction_fx', 'first-hearth', ['asset_path' => 'assets/cosmetics/cursors/first-hearth-cursor.png', 'style' => 'phoenix', 'grant' => 'early_supporter'], $sort++);
        $items[] = $founder_item('reader-first-hearth', __('First Hearth Phoenix Reader Edition', 'default'), 'reader_kit', 'first-hearth', ['asset_path' => 'assets/cosmetics/dividers/first-hearth-divider.png', 'style' => 'phoenix', 'grant' => 'early_supporter'], $sort++);

        foreach ($items as $it) {
            $existing = hw_cosmetics_get_item_by_slug($it['slug']);
            if ($existing) {
                $wpdb->update(
                    $tbl,
                    [
                        'name' => $it['name'],
                        'category' => $it['category'],
                        'rarity' => $it['rarity'],
                        'source_type' => $it['source_type'],
                        'currency_type' => $it['currency_type'],
                        'price' => $it['price'],
                        'acquisition_badge' => $it['acquisition_badge'],
                        'asset_key' => $it['asset_key'],
                        'meta_json' => $it['meta_json'],
                        'season_key' => '',
                        'is_active' => 1,
                        'sort_order' => $it['sort_order'],
                    ],
                    ['id' => (int) $existing['id']],
                    ['%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%d'],
                    ['%d']
                );
            } else {
                $wpdb->insert(
                    $tbl,
                    array_merge($it, [
                        'is_seasonal' => 0,
                        're_earnable' => 0,
                        'season_key' => '',
                        'is_active' => 1,
                        'created_at' => $now,
                    ]),
                    ['%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d', '%s']
                );
            }
        }

        update_option('hw_cosmetics_seed_v', 15, false);
    }
}
add_action('init', static function () {
    if ((int) get_option('hw_cosmetics_seed_v', 0) < 15 && function_exists('hw_cosmetics_seed_catalog')) {
        hw_cosmetics_seed_catalog();
    }
}, 20);

if (!function_exists('hw_cosmetics_normalize_item')) {
    /**
     * @param array<string,mixed>|object|null $row
     * @return array<string,mixed>|null
     */
    function hw_cosmetics_normalize_item($row) {
        if (!$row) {
            return null;
        }
        $row = (array) $row;
        $meta = [];
        if (!empty($row['meta_json'])) {
            $decoded = json_decode((string) $row['meta_json'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }
        $acq = sanitize_key((string) ($row['acquisition_badge'] ?? 'purchased'));
        $labels = hw_cosmetics_acquisition_labels();
        $category = (string) ($row['category'] ?? '');
        if (!empty($meta['asset_path']) && empty($meta['image_url'])) {
            $rel_asset = ltrim((string) $meta['asset_path'], '/');
            $abs_asset = trailingslashit(get_stylesheet_directory()) . $rel_asset;
            $ver_q = is_readable($abs_asset) ? ('?v=' . filemtime($abs_asset)) : '';
            $meta['image_url'] = trailingslashit(get_stylesheet_directory_uri()) . $rel_asset . $ver_q;
        }
        $frame_url = (in_array($category, ['avatar_frame', 'border'], true) && !empty($meta['image_url']))
            ? (string) $meta['image_url']
            : '';
        $image_url = !empty($meta['image_url']) ? (string) $meta['image_url'] : '';
        $badge_url = ($category === 'badge' && $image_url !== '') ? $image_url : '';
        return [
            'id' => (int) ($row['id'] ?? 0),
            'slug' => (string) ($row['slug'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'category' => $category,
            'rarity' => (string) ($row['rarity'] ?? 'common'),
            'source_type' => (string) ($row['source_type'] ?? 'purchase'),
            'currency_type' => (string) ($row['currency_type'] ?? 'none'),
            'price' => (int) ($row['price'] ?? 0),
            'tier' => (string) ($row['tier'] ?? ''),
            'acquisition_badge' => $acq,
            'acquisition_label' => $labels[$acq] ?? $labels['purchased'],
            'is_seasonal' => !empty($row['is_seasonal']),
            're_earnable' => !empty($row['re_earnable']),
            'season_key' => (string) ($row['season_key'] ?? ''),
            'asset_key' => (string) ($row['asset_key'] ?? ''),
            'frame_url' => $frame_url,
            'badge_url' => $badge_url,
            'image_url' => $image_url,
            'meta' => $meta,
            'is_active' => !empty($row['is_active']),
            'sort_order' => (int) ($row['sort_order'] ?? 0),
        ];
    }
}

if (!function_exists('hw_cosmetics_get_item')) {
    /**
     * @param int $item_id
     * @return array<string,mixed>|null
     */
    function hw_cosmetics_get_item($item_id) {
        global $wpdb;
        $item_id = absint($item_id);
        if ($item_id <= 0) {
            return null;
        }
        $tbl = hw_cosmetics_table('hw_cosmetic_items');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d LIMIT 1", $tbl, $item_id), ARRAY_A);
        return hw_cosmetics_normalize_item($row);
    }
}

if (!function_exists('hw_cosmetics_get_item_by_slug')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_cosmetics_get_item_by_slug($slug) {
        global $wpdb;
        $slug = sanitize_key((string) $slug);
        if ($slug === '') {
            return null;
        }
        $tbl = hw_cosmetics_table('hw_cosmetic_items');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE slug = %s LIMIT 1", $tbl, $slug), ARRAY_A);
        return hw_cosmetics_normalize_item($row);
    }
}

if (!function_exists('hw_cosmetics_item_in_season')) {
    /**
     * @param array<string,mixed> $item
     */
    function hw_cosmetics_item_in_season(array $item) {
        if (empty($item['is_seasonal'])) {
            return true;
        }
        $key = sanitize_key((string) ($item['season_key'] ?? ''));
        if ($key === '') {
            return false;
        }
        return in_array($key, hw_cosmetics_active_seasons(), true);
    }
}

if (!function_exists('hw_cosmetics_item_purchasable')) {
    /**
     * @param array<string,mixed> $item
     */
    function hw_cosmetics_item_purchasable(array $item) {
        if (empty($item['is_active'])) {
            return false;
        }
        $source = (string) ($item['source_type'] ?? '');
        if ($source === 'free') {
            return hw_cosmetics_item_in_season($item);
        }
        if ($source !== 'purchase') {
            return false;
        }
        if (!in_array(($item['currency_type'] ?? ''), ['site_currency', 'real_money'], true)) {
            return false;
        }
        if ((int) ($item['price'] ?? 0) <= 0) {
            return false;
        }
        return hw_cosmetics_item_in_season($item);
    }
}

if (!function_exists('hw_cosmetics_user_owns')) {
    function hw_cosmetics_user_owns($user_id, $item_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $item_id = absint($item_id);
        if ($user_id <= 0 || $item_id <= 0) {
            return false;
        }
        $tbl = hw_cosmetics_table('hw_cosmetic_inventory');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $owned = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE user_id = %d AND item_id = %d LIMIT 1",
            $tbl,
            $user_id,
            $item_id
        ));
        if ($owned) {
            return true;
        }
        // Founding Authors / early supporters automatically own all First Hearth modular pieces.
        if (function_exists('hw_cosmetic_pack_user_is_early_supporter') && hw_cosmetic_pack_user_is_early_supporter($user_id)) {
            $item = hw_cosmetics_get_item($item_id);
            if ($item && ($item['asset_key'] ?? '') === 'first-hearth' && ($item['source_type'] ?? '') === 'grant') {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_cosmetics_grant')) {
    /**
     * Grant inventory once (idempotent on unique user+item).
     *
     * @return array{ok:bool,owned?:bool,message?:string}
     */
    function hw_cosmetics_grant($user_id, $item_id, $acquired_via = 'grant') {
        global $wpdb;
        hw_cosmetics_ensure_tables();
        $user_id = absint($user_id);
        $item_id = absint($item_id);
        $acquired_via = sanitize_key((string) $acquired_via);
        if ($user_id <= 0 || $item_id <= 0) {
            return ['ok' => false, 'message' => __('Invalid grant.', 'default')];
        }
        if (hw_cosmetics_user_owns($user_id, $item_id)) {
            return ['ok' => true, 'owned' => true];
        }
        $tbl = hw_cosmetics_table('hw_cosmetic_inventory');
        $ok = $wpdb->insert(
            $tbl,
            [
                'user_id' => $user_id,
                'item_id' => $item_id,
                'acquired_via' => $acquired_via !== '' ? $acquired_via : 'grant',
                'acquired_at' => current_time('mysql'),
            ],
            ['%d', '%d', '%s', '%s']
        );
        if (!$ok) {
            if (hw_cosmetics_user_owns($user_id, $item_id)) {
                return ['ok' => true, 'owned' => true];
            }
            return ['ok' => false, 'message' => __('Could not grant cosmetic.', 'default')];
        }
        return ['ok' => true, 'owned' => false];
    }
}

if (!function_exists('hw_cosmetics_refund_spend')) {
    /**
     * Compensating credit after a successful spend whose inventory grant failed.
     *
     * @return array{ok:bool,balance?:int}
     */
    function hw_cosmetics_refund_spend($user_id, $currency, $amount, array $item, $spend_ref = '') {
        $user_id = absint($user_id);
        $amount = max(0, (int) $amount);
        $currency = sanitize_key((string) $currency);
        if ($user_id <= 0 || $amount <= 0) {
            return ['ok' => false];
        }
        $refund_ref = function_exists('hw_ledger_key')
            ? hw_ledger_key(['cosmetic', 'refund', $user_id, (int) ($item['id'] ?? 0), (string) ($item['slug'] ?? '')])
            : ((string) $spend_ref !== '' ? $spend_ref . '_refund' : 'cosmetic_refund_' . $user_id);
        $meta = [
            'sku' => (string) ($item['slug'] ?? ''),
            'item_id' => (int) ($item['id'] ?? 0),
            'reversal_of' => (string) $spend_ref,
        ];
        if ($currency === 'site_currency' && function_exists('hw_wisps_grant')) {
            $credit = hw_wisps_grant($user_id, $amount, 'cosmetic_refund', $refund_ref, $meta);
            return ['ok' => !empty($credit['ok']), 'balance' => isset($credit['balance']) ? (int) $credit['balance'] : null];
        }
        if ($currency === 'real_money' && function_exists('hw_embers_grant')) {
            $credit = hw_embers_grant($user_id, $amount, 'cosmetic_refund', $refund_ref);
            return ['ok' => !empty($credit['ok']), 'balance' => isset($credit['balance']) ? (int) $credit['balance'] : null];
        }
        return ['ok' => false];
    }
}

if (!function_exists('hw_cosmetics_purchase')) {
    /**
     * Spend Wisps or Embers at catalog price; grant inventory.
     *
     * @return array{ok:bool,message?:string,balance?:int,item?:array}
     */
    function hw_cosmetics_purchase($user_id, $item_id) {
        $user_id = absint($user_id);
        hw_cosmetics_ensure_tables();
        $item = hw_cosmetics_get_item($item_id);
        if (!$item) {
            return ['ok' => false, 'message' => __('Item not found.', 'default')];
        }
        if (!hw_cosmetics_item_purchasable($item)) {
            if (!empty($item['is_seasonal']) && !hw_cosmetics_item_in_season($item)) {
                return ['ok' => false, 'message' => __('Returns in future seasons.', 'default')];
            }
            return ['ok' => false, 'message' => __('Not available for purchase.', 'default')];
        }
        if (hw_cosmetics_user_owns($user_id, (int) $item['id'])) {
            return ['ok' => false, 'message' => __('Already owned.', 'default')];
        }

        $price = (int) $item['price'];
        $currency = (string) $item['currency_type'];
        if (($item['source_type'] ?? '') === 'free' && $price <= 0) {
            $grant = hw_cosmetics_grant($user_id, (int) $item['id'], 'free');
            if (empty($grant['ok'])) {
                return ['ok' => false, 'message' => (string) ($grant['message'] ?? __('Claim failed.', 'default'))];
            }
            return [
                'ok' => true,
                'item' => $item,
                'balance' => 0,
            ];
        }
        $ref = function_exists('hw_ledger_key')
            ? hw_ledger_key(['cosmetic', $user_id, (int) $item['id'], $item['slug']])
            : 'cosmetic_' . $user_id . '_' . (int) $item['id'];

        if ($currency === 'site_currency') {
            if (!function_exists('hw_wisps_spend')) {
                return ['ok' => false, 'message' => __('Wisps unavailable.', 'default')];
            }
            $debit = hw_wisps_spend($user_id, $price, 'cosmetic_purchase', $ref, [
                'sku' => $item['slug'],
                'item_id' => (int) $item['id'],
            ]);
        } else {
            if (!function_exists('hw_embers_spend')) {
                return ['ok' => false, 'message' => __('Embers unavailable.', 'default')];
            }
            $charge_price = $price;
            $premium_discount = false;
            if ($charge_price > 0 && function_exists('hw_user_has_premium') && hw_user_has_premium($user_id)) {
                $charge_price = max(1, (int) round($charge_price * 0.90));
                $premium_discount = true;
            }
            $debit = hw_embers_spend($user_id, $charge_price, 'cosmetic_purchase', $ref, [
                'sku' => $item['slug'],
                'item_id' => (int) $item['id'],
                'catalog_price' => $price,
                'premium_discount_10pct' => $premium_discount,
            ]);
        }

        if (empty($debit['ok'])) {
            return [
                'ok' => false,
                'message' => (string) ($debit['message'] ?? __('Insufficient balance.', 'default')),
                'balance' => isset($debit['balance']) ? (int) $debit['balance'] : null,
            ];
        }

        $grant = hw_cosmetics_grant($user_id, (int) $item['id'], 'purchase');
        if (empty($grant['ok'])) {
            $refund = hw_cosmetics_refund_spend($user_id, $currency, $price, $item, $ref);
            return [
                'ok' => false,
                'message' => (string) ($grant['message'] ?? __('Purchase failed.', 'default')),
                'balance' => isset($refund['balance']) ? (int) $refund['balance'] : (isset($debit['balance']) ? (int) $debit['balance'] : null),
            ];
        }

        return [
            'ok' => true,
            'item' => $item,
            'balance' => isset($debit['balance']) ? (int) $debit['balance'] : null,
        ];
    }
}

if (!function_exists('hw_cosmetics_equip')) {
    /**
     * @return array{ok:bool,message?:string,category?:string}
     */
    function hw_cosmetics_equip($user_id, $item_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $item = hw_cosmetics_get_item($item_id);
        if (!$item) {
            return ['ok' => false, 'message' => __('Item not found.', 'default')];
        }
        if (!hw_cosmetics_user_owns($user_id, (int) $item['id'])) {
            $is_free_item = (($item['source_type'] ?? '') === 'free' && (int) ($item['price'] ?? 0) === 0);
            if ($is_free_item && function_exists('hw_cosmetics_grant_item')) {
                hw_cosmetics_grant_item($user_id, (int) $item['id'], 'free_claim');
            }
        }
        if (!hw_cosmetics_user_owns($user_id, (int) $item['id'])) {
            return ['ok' => false, 'message' => __('You do not own this item.', 'default')];
        }
        $category = (string) $item['category'];
        $slots = function_exists('hw_cosmetics_slot_categories') ? hw_cosmetics_slot_categories() : hw_cosmetics_categories();
        if (!in_array($category, $slots, true) || $category === 'pack') {
            return ['ok' => false, 'message' => __('Invalid category.', 'default')];
        }
        $tbl = hw_cosmetics_table('hw_cosmetic_equipped');
        $now = current_time('mysql');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE user_id = %d AND category = %s LIMIT 1",
            $tbl,
            $user_id,
            $category
        ));
        if ($existing > 0) {
            $wpdb->update(
                $tbl,
                ['item_id' => (int) $item['id'], 'updated_at' => $now],
                ['id' => $existing],
                ['%d', '%s'],
                ['%d']
            );
        } else {
            $wpdb->insert(
                $tbl,
                [
                    'user_id' => $user_id,
                    'category' => $category,
                    'item_id' => (int) $item['id'],
                    'updated_at' => $now,
                ],
                ['%d', '%s', '%d', '%s']
            );
        }
        hw_cosmetics_equipped_map($user_id, true);
        return ['ok' => true, 'category' => $category];
    }
}

if (!function_exists('hw_cosmetics_unequip')) {
    /**
     * @return array{ok:bool,message?:string}
     */
    function hw_cosmetics_unequip($user_id, $category) {
        global $wpdb;
        $user_id = absint($user_id);
        $category = sanitize_key((string) $category);
        $slots = function_exists('hw_cosmetics_slot_categories') ? hw_cosmetics_slot_categories() : hw_cosmetics_categories();
        if ($user_id <= 0 || !in_array($category, $slots, true)) {
            return ['ok' => false, 'message' => __('Invalid request.', 'default')];
        }
        if ($category === 'pack' || $category === 'theme_pack') {
            if (function_exists('hw_cosmetic_pack_set')) {
                hw_cosmetic_pack_set($user_id, '');
            }
            hw_cosmetics_equipped_map($user_id, true);
            return ['ok' => true];
        }
        $tbl = hw_cosmetics_table('hw_cosmetic_equipped');
        $wpdb->delete($tbl, ['user_id' => $user_id, 'category' => $category], ['%d', '%s']);
        hw_cosmetics_equipped_map($user_id, true);
        return ['ok' => true];
    }
}

if (!function_exists('hw_cosmetics_equipped_map')) {
    /**
     * @return array<string,array<string,mixed>> category => item
     */
    function hw_cosmetics_equipped_map($user_id, $flush = false) {
        static $cache = [];
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        if ($flush) {
            unset($cache[$user_id]);
        }
        if (isset($cache[$user_id])) {
            return $cache[$user_id];
        }
        hw_cosmetics_ensure_tables();
        $eq = hw_cosmetics_table('hw_cosmetic_equipped');
        $items = hw_cosmetics_table('hw_cosmetic_items');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT e.category AS eq_category, i.*
             FROM %i e
             INNER JOIN %i i ON i.id = e.item_id
             WHERE e.user_id = %d AND e.item_id > 0",
            $eq,
            $items,
            $user_id
        ), ARRAY_A);
        $out = [];
        foreach ((array) $rows as $row) {
            $cat = sanitize_key((string) ($row['eq_category'] ?? ''));
            $item = hw_cosmetics_normalize_item($row);
            if ($cat !== '' && $item) {
                $out[$cat] = $item;
            }
        }
        $cache[$user_id] = $out;
        return $out;
    }
}

if (!function_exists('hw_cosmetics_equipped_item')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_cosmetics_equipped_item($user_id, $category) {
        $map = hw_cosmetics_equipped_map($user_id);
        $category = sanitize_key((string) $category);
        return $map[$category] ?? null;
    }
}

if (!function_exists('hw_cosmetics_showcase_get')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_showcase_get($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        $show = hw_cosmetics_table('hw_cosmetic_showcase');
        $items = hw_cosmetics_table('hw_cosmetic_items');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT s.slot, i.*
             FROM %i s
             INNER JOIN %i i ON i.id = s.item_id
             WHERE s.user_id = %d AND s.item_id > 0
             ORDER BY s.slot ASC
             LIMIT 3",
            $show,
            $items,
            $user_id
        ), ARRAY_A);
        $out = [];
        foreach ((array) $rows as $row) {
            $item = hw_cosmetics_normalize_item($row);
            if ($item) {
                $item['slot'] = (int) ($row['slot'] ?? 0);
                $out[] = $item;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_cosmetics_showcase_set')) {
    /**
     * @param list<int> $item_ids Up to 3 owned item ids (order = slots).
     * @return array{ok:bool,message?:string,showcase?:list}
     */
    function hw_cosmetics_showcase_set($user_id, array $item_ids) {
        global $wpdb;
        $user_id = absint($user_id);
        $clean = [];
        foreach ($item_ids as $id) {
            $id = absint($id);
            if ($id > 0 && !in_array($id, $clean, true)) {
                $clean[] = $id;
            }
            if (count($clean) >= 3) {
                break;
            }
        }
        foreach ($clean as $id) {
            if (!hw_cosmetics_user_owns($user_id, $id)) {
                return ['ok' => false, 'message' => __('Showcase items must be owned.', 'default')];
            }
        }
        $tbl = hw_cosmetics_table('hw_cosmetic_showcase');
        $wpdb->delete($tbl, ['user_id' => $user_id], ['%d']);
        $now = current_time('mysql');
        $slot = 1;
        foreach ($clean as $id) {
            $wpdb->insert(
                $tbl,
                [
                    'user_id' => $user_id,
                    'slot' => $slot,
                    'item_id' => $id,
                    'updated_at' => $now,
                ],
                ['%d', '%d', '%d', '%s']
            );
            $slot++;
        }
        return ['ok' => true, 'showcase' => hw_cosmetics_showcase_get($user_id)];
    }
}

if (!function_exists('hw_cosmetics_shop_list')) {
    /**
     * @param array<string,mixed> $args
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_shop_list(array $args = []) {
        global $wpdb;
        hw_cosmetics_ensure_tables();
        $tbl = hw_cosmetics_table('hw_cosmetic_items');
        $where = ['is_active = 1'];
        $params = [];

        $category = sanitize_key((string) ($args['category'] ?? ''));
        if ($category !== '' && in_array($category, hw_cosmetics_categories(), true)) {
            $where[] = 'category = %s';
            $params[] = $category;
        }
        $rarity = sanitize_key((string) ($args['rarity'] ?? ''));
        if ($rarity !== '' && in_array($rarity, hw_cosmetics_rarities(), true)) {
            $where[] = 'rarity = %s';
            $params[] = $rarity;
        }
        $currency = sanitize_key((string) ($args['currency'] ?? ''));
        if ($currency === 'wisps' || $currency === 'site_currency') {
            $where[] = "currency_type = 'site_currency'";
        } elseif ($currency === 'embers' || $currency === 'real_money') {
            $where[] = "currency_type = 'real_money'";
        }
        $min_price = isset($args['min_price']) ? (int) $args['min_price'] : null;
        $max_price = isset($args['max_price']) ? (int) $args['max_price'] : null;
        if ($min_price !== null) {
            $where[] = 'price >= %d';
            $params[] = $min_price;
        }
        if ($max_price !== null) {
            $where[] = 'price <= %d';
            $params[] = $max_price;
        }

        $sql = 'SELECT * FROM ' . $tbl . ' WHERE ' . implode(' AND ', $where);
        $sort = sanitize_key((string) ($args['sort'] ?? 'rarity'));
        $rarity_order = "FIELD(rarity,'common','uncommon','rare','epic','legendary')";
        if ($sort === 'price_asc') {
            $sql .= ' ORDER BY price ASC, sort_order ASC, id ASC';
        } elseif ($sort === 'price_desc') {
            $sql .= ' ORDER BY price DESC, sort_order ASC, id ASC';
        } elseif ($sort === 'name') {
            $sql .= ' ORDER BY name ASC, id ASC';
        } else {
            $sql .= ' ORDER BY ' . $rarity_order . ' DESC, sort_order ASC, id ASC';
        }

        if (!empty($params)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $sql = $wpdb->prepare($sql, $params);
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results($sql, ARRAY_A);
        $out = [];
        foreach ((array) $rows as $row) {
            $item = hw_cosmetics_normalize_item($row);
            if (!$item) {
                continue;
            }
            $item['purchasable'] = hw_cosmetics_item_purchasable($item);
            $item['in_season'] = hw_cosmetics_item_in_season($item);
            $out[] = $item;
        }
        return $out;
    }
}

if (!function_exists('hw_cosmetics_inventory_list')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_inventory_list($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        $inv = hw_cosmetics_table('hw_cosmetic_inventory');
        $items = hw_cosmetics_table('hw_cosmetic_items');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT i.*, inv.acquired_via, inv.acquired_at
             FROM %i inv
             INNER JOIN %i i ON i.id = inv.item_id
             WHERE inv.user_id = %d
             ORDER BY inv.acquired_at DESC, i.id DESC",
            $inv,
            $items,
            $user_id
        ), ARRAY_A);
        $equipped = hw_cosmetics_equipped_map($user_id);
        $equipped_ids = [];
        foreach ($equipped as $item) {
            $equipped_ids[(int) $item['id']] = true;
        }
        $out = [];
        foreach ((array) $rows as $row) {
            $item = hw_cosmetics_normalize_item($row);
            if (!$item) {
                continue;
            }
            $item['acquired_via'] = (string) ($row['acquired_via'] ?? '');
            $item['acquired_at'] = (string) ($row['acquired_at'] ?? '');
            $item['equipped'] = isset($equipped_ids[(int) $item['id']]);
            $out[] = $item;
        }
        return $out;
    }
}

if (!function_exists('hw_cosmetics_pack_item_payload')) {
    /**
     * Shop/inventory card for a profile cosmetic pack.
     *
     * @param array<string,mixed> $pack
     * @return array<string,mixed>
     */
    function hw_cosmetics_pack_item_payload($user_id, array $pack) {
        $user_id = absint($user_id);
        $pack_id = sanitize_key((string) ($pack['id'] ?? ''));
        $owned = $user_id > 0 && function_exists('hw_cosmetic_pack_user_owns')
            ? hw_cosmetic_pack_user_owns($user_id, $pack_id)
            : !empty($pack['owned_by_default']);
        $equipped = $user_id > 0 && function_exists('hw_cosmetic_pack_get')
            ? (hw_cosmetic_pack_get($user_id) === $pack_id)
            : false;
        $rarity = sanitize_key((string) ($pack['rarity'] ?? ''));
        if ($rarity === '') {
            $rarity = !empty($pack['grant']) ? 'legendary' : 'common';
        }
        $avatar = ($user_id > 0) ? (string) get_avatar_url($user_id, ['size' => 96]) : '';
        if ($avatar === '') {
            $avatar = (string) get_avatar_url(0, ['size' => 96, 'default' => 'mp']);
        }
        $acq = !empty($pack['exclusive_label'])
            ? (string) $pack['exclusive_label']
            : __('Starter pack', 'default');
        $pack_price = max(0, (int) ($pack['price'] ?? ($pack['price_embers'] ?? 0)));
        $is_purchasable = ($pack_price > 0 && !$owned && empty($pack['grant']));
        return [
            'id' => 0,
            'pack_id' => $pack_id,
            'kind' => 'pack',
            'slug' => 'pack-' . $pack_id,
            'name' => (string) ($pack['title'] ?? $pack_id),
            'category' => 'theme_pack',
            'rarity' => $rarity,
            'source_type' => !empty($pack['grant']) ? 'earned' : ($pack_price > 0 ? 'shop' : 'owned'),
            'currency_type' => $pack_price > 0 ? 'real_money' : 'none',
            'price' => $pack_price,
            'purchasable' => $is_purchasable,
            'owned' => $owned,
            'equipped' => $equipped,
            'acquisition_label' => $acq,
            'asset_key' => $pack_id,
            'blurb' => (string) ($pack['blurb'] ?? ''),
            'theme_url' => (string) ($pack['atmosphere']['url'] ?? ''),
            'frame_url' => (string) ($pack['frame']['url'] ?? ''),
            'badge_url' => (string) ($pack['badge']['url'] ?? ''),
            'avatar_url' => $avatar,
            'in_season' => true,
        ];
    }
}

if (!function_exists('hw_cosmetics_pack_shop_items')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_pack_shop_items($user_id, array $args = []) {
        if (!function_exists('hw_cosmetic_packs_catalog')) {
            return [];
        }
        $rarity = sanitize_key((string) ($args['rarity'] ?? ''));
        $currency = sanitize_key((string) ($args['currency'] ?? ''));
        if ($currency === 'wisps' || $currency === 'site_currency') {
            return [];
        }
        $out = [];
        foreach (hw_cosmetic_packs_catalog() as $pack) {
            $item = hw_cosmetics_pack_item_payload($user_id, $pack);
            if ($rarity !== '' && $item['rarity'] !== $rarity) {
                continue;
            }
            if (($currency === 'embers' || $currency === 'real_money') && ($item['currency_type'] ?? '') !== 'real_money') {
                continue;
            }
            $out[] = $item;
        }
        if ($currency === 'embers' || $currency === 'real_money') {
            return $out;
        }
        /* Include site-wide Theme Packs in the Shop alongside Settings → Appearance. */
        if (function_exists('hw_ui_theme_catalog') && empty($args['exclude_room_themes'])) {
            $active_room = function_exists('hw_ui_theme_get') ? hw_ui_theme_get($user_id) : 'ember';
            foreach (hw_ui_theme_catalog() as $tkey => $tinfo) {
                if ($tkey === 'ember') {
                    continue;
                }
                if ($rarity !== '' && $rarity !== 'common') {
                    continue;
                }
                $is_owned_theme = function_exists('hw_ui_theme_user_owns')
                    ? hw_ui_theme_user_owns($user_id, $tkey)
                    : !empty($tinfo['free']);
                $out[] = [
                    'id' => 0,
                    'pack_id' => sanitize_key((string) $tkey),
                    'kind' => 'room_theme',
                    'slug' => 'room-theme-' . sanitize_key((string) $tkey),
                    'name' => (string) ($tinfo['label'] ?? $tkey),
                    'category' => 'theme_pack',
                    'rarity' => 'common',
                    'source_type' => $is_owned_theme ? 'owned' : 'shop',
                    'currency_type' => $is_owned_theme ? 'none' : (string) ($tinfo['currency_type'] ?? 'site_currency'),
                    'price' => $is_owned_theme ? 0 : max(0, (int) ($tinfo['price'] ?? 0)),
                    'purchasable' => !$is_owned_theme && !empty($tinfo['price']),
                    'owned' => $is_owned_theme,
                    'equipped' => ($tkey === $active_room),
                    'acquisition_label' => $is_owned_theme
                        ? __('Free site-wide theme', 'default')
                        : (string) ($tinfo['acquisition_label'] ?? __('Site-wide theme', 'default')),
                    'asset_key' => sanitize_key((string) $tkey),
                    'blurb' => (string) ($tinfo['blurb'] ?? ''),
                    'theme_url' => (string) ($tinfo['window_url'] ?? ''),
                    'frame_url' => '',
                    'badge_url' => '',
                    'avatar_url' => '',
                    'in_season' => true,
                ];
            }
        }
        return $out;
    }
}

if (!function_exists('hw_cosmetics_filter_retired_look_items')) {
    /**
     * Hide CSS-stub theme/border SKUs — packs replaced them.
     *
     * @param list<array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_filter_retired_look_items(array $items) {
        $out = [];
        foreach ($items as $item) {
            $cat = (string) ($item['category'] ?? '');
            if ($cat === 'theme' || $cat === 'border') {
                continue;
            }
            $out[] = $item;
        }
        return $out;
    }
}

if (!function_exists('hw_cosmetics_shop_list_for_hub')) {
    /**
     * @param array<string,mixed> $args
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_shop_list_for_hub($user_id, array $args = []) {
        $user_id = absint($user_id);
        $category = sanitize_key((string) ($args['category'] ?? ''));
        $packs = hw_cosmetics_pack_shop_items($user_id, $args);
        if ($category === 'pack' || $category === 'theme_pack') {
            return $packs;
        }
        if ($category === 'theme' || $category === 'border') {
            return [];
        }
        $items = hw_cosmetics_filter_retired_look_items(hw_cosmetics_shop_list($args));
        if ($category === '') {
            return array_merge($packs, $items);
        }
        return $items;
    }
}

if (!function_exists('hw_cosmetics_inventory_list_for_hub')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_cosmetics_inventory_list_for_hub($user_id) {
        $user_id = absint($user_id);
        $packs = [];
        foreach (hw_cosmetics_pack_shop_items($user_id, ['exclude_room_themes' => true]) as $pack) {
            if (!empty($pack['owned'])) {
                $packs[] = $pack;
            }
        }
        $items = hw_cosmetics_filter_retired_look_items(hw_cosmetics_inventory_list($user_id));
        return array_merge($packs, $items);
    }
}

if (!function_exists('hw_cosmetics_purchase_pack')) {
    /**
     * Purchase a Grand Bundle pack with Embers (10% off for Premium), record ownership,
     * and grant all bundled modular items for that pack.
     *
     * @return array{ok:bool,message?:string,pack_id?:string,balance?:int}
     */
    /**
     * @param int    $user_id
     * @param string $pack_id
     * @return array<string, mixed>
     */
    function hw_cosmetics_purchase_pack($user_id, $pack_id) {
        $user_id = absint($user_id);
        $pack_id = function_exists('hw_cosmetic_pack_sanitize') ? hw_cosmetic_pack_sanitize($pack_id) : sanitize_key((string) $pack_id);
        if ($user_id <= 0 || $pack_id === '') {
            return ['ok' => false, 'message' => __('Invalid bundle.', 'default')];
        }
        $catalog = function_exists('hw_cosmetic_packs_catalog') ? hw_cosmetic_packs_catalog() : [];
        if (!isset($catalog[$pack_id]) || !is_array($catalog[$pack_id])) {
            return ['ok' => false, 'message' => __('Bundle not found.', 'default')];
        }
        if (function_exists('hw_cosmetic_pack_user_owns') && hw_cosmetic_pack_user_owns($user_id, $pack_id)) {
            return ['ok' => false, 'message' => __('Already owned.', 'default')];
        }
        $pack = $catalog[$pack_id];
        $price = max(0, (int) ($pack['price'] ?? ($pack['price_embers'] ?? 0)));
        if ($price <= 0 || !empty($pack['grant'])) {
            return ['ok' => false, 'message' => __('Not available for purchase.', 'default')];
        }
        if (!function_exists('hw_embers_spend')) {
            return ['ok' => false, 'message' => __('Embers unavailable.', 'default')];
        }
        $charge = $price;
        $premium_discount = false;
        if (function_exists('hw_user_has_premium') && hw_user_has_premium($user_id)) {
            $charge = max(1, (int) round($charge * 0.90));
            $premium_discount = true;
        }
        $ref = function_exists('hw_ledger_key')
            ? hw_ledger_key(['cosmetic_pack', $user_id, $pack_id])
            : 'cosmetic_pack_' . $user_id . '_' . $pack_id;
        $debit = hw_embers_spend($user_id, $charge, 'cosmetic_purchase', $ref, [
            'sku' => 'pack-' . $pack_id,
            'pack_id' => $pack_id,
            'catalog_price' => $price,
            'premium_discount_10pct' => $premium_discount,
        ]);
        if (empty($debit['ok'])) {
            return [
                'ok' => false,
                'message' => (string) ($debit['message'] ?? __('Insufficient Embers.', 'default')),
                'balance' => isset($debit['balance']) ? (int) $debit['balance'] : null,
            ];
        }
        $owned = get_user_meta($user_id, 'hw_cosmetic_packs_owned', true);
        if (!is_array($owned)) {
            $owned = [];
        }
        if (!in_array($pack_id, $owned, true)) {
            $owned[] = $pack_id;
            update_user_meta($user_id, 'hw_cosmetic_packs_owned', array_values(array_unique(array_map('sanitize_key', $owned))));
        }
        // Grant all individual modular items whose asset_key matches this bundle.
        hw_cosmetics_ensure_tables();
        foreach (hw_cosmetics_shop_list([]) as $it) {
            $ak = sanitize_key((string) ($it['asset_key'] ?? ''));
            if ($ak === $pack_id || ($pack_id === 'sakura-shrine' && $ak === 'moonlit-sakura-shrine')) {
                if (!hw_cosmetics_user_owns($user_id, (int) $it['id'])) {
                    hw_cosmetics_grant($user_id, (int) $it['id'], 'bundle');
                }
            }
        }
        return [
            'ok' => true,
            'pack_id' => $pack_id,
            'balance' => isset($debit['balance']) ? (int) $debit['balance'] : null,
        ];
    }
}

if (!function_exists('hw_cosmetics_equip_pack')) {
    /**
     * @return array{ok:bool,message?:string,pack_id?:string}
     */
    function hw_cosmetics_equip_pack($user_id, $pack_id) {
        $user_id = absint($user_id);
        $pack_id = function_exists('hw_cosmetic_pack_sanitize') ? hw_cosmetic_pack_sanitize($pack_id) : sanitize_key((string) $pack_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'message' => __('Sign in required.', 'default')];
        }
        if ($pack_id === '') {
            return ['ok' => false, 'message' => __('Unknown pack.', 'default')];
        }
        if (function_exists('hw_cosmetic_pack_user_owns') && !hw_cosmetic_pack_user_owns($user_id, $pack_id)) {
            return ['ok' => false, 'message' => __('You do not own this pack.', 'default')];
        }
        hw_cosmetic_pack_set($user_id, $pack_id);
        // Clear stale individual slot overrides so the newly equipped Grand Bundle
        // applies cleanly across every slot (including avatar_frame); users can still
        // mix-and-match individual overrides on top of the bundle afterwards.
        $bundle_slots = [
            'avatar_frame',
            'border',
            'profile_backdrop',
            'container_style',
            'nameplate_kit',
            'shelf_style',
            'spotlight_fx',
            'interaction_fx',
            'reader_kit',
        ];
        foreach ($bundle_slots as $slot_key) {
            hw_cosmetics_unequip($user_id, $slot_key);
        }
        return ['ok' => true, 'pack_id' => $pack_id];
    }
}

/* ---------- Display helpers (equipped pack is the look unit) ---------- */

if (!function_exists('hw_cosmetics_shell_class')) {
    function hw_cosmetics_shell_class($user_id) {
        $pack = function_exists('hw_cosmetic_pack_shell_class') ? trim(hw_cosmetic_pack_shell_class($user_id)) : '';
        if ($pack !== '') {
            return ' ' . $pack;
        }
        $theme = hw_cosmetics_equipped_item($user_id, 'theme');
        $parts = [];
        if ($theme && !empty($theme['asset_key'])) {
            $parts[] = 'hw-cosmetic-item';
            $parts[] = 'hw-cosmetic-theme--' . sanitize_html_class((string) $theme['asset_key']);
        }
        $border = hw_cosmetics_equipped_item($user_id, 'border');
        if ($border && !empty($border['asset_key'])) {
            $parts[] = 'hw-cosmetic-border--' . sanitize_html_class((string) $border['asset_key']);
        }
        return $parts ? ' ' . implode(' ', $parts) : '';
    }
}

if (!function_exists('hw_cosmetics_username_effect')) {
    function hw_cosmetics_username_effect($user_id) {
        $item = hw_cosmetics_equipped_item($user_id, 'username_fx');
        if (!$item) {
            $item = hw_cosmetics_equipped_item($user_id, 'username_effect');
        }
        if ($item && !empty($item['asset_key'])) {
            return sanitize_key((string) $item['asset_key']);
        }
        if (function_exists('hw_cosmetic_pack_get') && hw_cosmetic_pack_get($user_id) !== '') {
            return function_exists('hw_cosmetic_pack_username_effect')
                ? hw_cosmetic_pack_username_effect($user_id)
                : '';
        }
        return '';
    }
}

if (!function_exists('hw_cosmetics_badge_svg')) {
    /**
     * Editorial Clay SVG emblem for badges without a raster/external SVG file.
     * Uses currentColor and Clay CSS tokens so Dark & Light parity stay crisp.
     *
     * @param string $asset_key
     * @param int    $size
     * @return string
     */
    function hw_cosmetics_badge_svg($asset_key, $size = 20) {
        $key = sanitize_key((string) $asset_key);
        $size = max(14, min(64, (int) $size));
        if ($key === 'creator-hearth' || $key === 'creator_hearth') {
            return sprintf(
                '<svg class="hw-cosmetic-badge__svg hw-cosmetic-badge__svg--creator-hearth" width="%1$d" height="%1$d" viewBox="0 0 36 36" fill="none" aria-hidden="true">'
                . '<polygon points="18,2.5 31,9.8 31,26.2 18,33.5 5,26.2 5,9.8" fill="var(--well)" stroke="var(--clink)" stroke-width="2"/>'
                . '<polygon points="18,6.2 27.5,11.6 27.5,24.4 18,29.8 8.5,24.4 8.5,11.6" fill="none" stroke="var(--cline)" stroke-width="1"/>'
                . '<path d="M18 9.2C21.4 13.6 23 17 22 20.6C21.2 23.4 19.6 24.8 18 24.8C16.4 24.8 14.8 23.4 14 20.6C13 17 14.6 13.6 18 9.2Z" fill="var(--cbtn)"/>'
                . '<path d="M18 14.2L20.4 20.6L18 23.2L15.6 20.6L18 14.2Z" fill="var(--pri-ink)" opacity="0.9"/>'
                . '<circle cx="18" cy="19.6" r="1.15" fill="var(--cbtn)"/>'
                . '</svg>',
                $size
            );
        }
        if ($key === 'spark-reader' || $key === 'spark_reader') {
            return sprintf(
                '<svg class="hw-cosmetic-badge__svg hw-cosmetic-badge__svg--spark-reader" width="%1$d" height="%1$d" viewBox="0 0 36 36" fill="none" aria-hidden="true">'
                . '<circle cx="18" cy="18" r="15.5" fill="var(--well)" stroke="var(--clink)" stroke-width="2"/>'
                . '<path d="M9.5 23.2C12.2 21.8 15.2 21.8 18 23.5C20.8 21.8 23.8 21.8 26.5 23.2V14.8C23.8 13.5 20.8 13.7 18 15.6C15.2 13.7 12.2 13.5 9.5 14.8V23.2Z" fill="var(--surface)" stroke="var(--clink)" stroke-width="1.5" stroke-linejoin="round"/>'
                . '<path d="M18 15.6V23.5" stroke="var(--cline)" stroke-width="1.2"/>'
                . '<path d="M18 5.8L19.4 9.6L23.2 11L19.4 12.4L18 16.2L16.6 12.4L12.8 11L16.6 9.6L18 5.8Z" fill="var(--cbtn)"/>'
                . '</svg>',
                $size
            );
        }
        return sprintf(
            '<svg class="hw-cosmetic-badge__svg hw-cosmetic-badge__svg--seal" width="%1$d" height="%1$d" viewBox="0 0 36 36" fill="none" aria-hidden="true">'
            . '<polygon points="18,3 30.5,10.2 30.5,25.8 18,33 5.5,25.8 5.5,10.2" fill="var(--well)" stroke="var(--clink)" stroke-width="2"/>'
            . '<path d="M18 9L20.4 15.6L27 18L20.4 20.4L18 27L15.6 20.4L9 18L15.6 15.6L18 9Z" fill="var(--cbtn)"/>'
            . '</svg>',
            $size
        );
    }
}

if (!function_exists('hw_cosmetics_render_badge')) {
    function hw_cosmetics_render_badge($user_id) {
        $item = hw_cosmetics_equipped_item($user_id, 'badge');
        if (!$item) {
            if (function_exists('hw_cosmetic_pack_get') && hw_cosmetic_pack_get($user_id) !== ''
                && function_exists('hw_cosmetic_pack_render_badge')) {
                return hw_cosmetic_pack_render_badge($user_id);
            }
            return '';
        }
        $html = '';
        $label = (string) ($item['name'] ?? __('Cosmetic badge', 'default'));
        $key = sanitize_html_class((string) ($item['asset_key'] ?? 'badge'));
        $url = '';
        if (!empty($item['meta']['image_url'])) {
            $url = esc_url((string) $item['meta']['image_url']);
        }
        if ($url !== '') {
            $html .= sprintf(
                '<span class="hw-cosmetic-badge hw-cosmetic-badge--%1$s" title="%2$s"><img class="hw-cosmetic-badge__img" src="%3$s" alt="" width="22" height="22" loading="lazy" decoding="async" /><span class="screen-reader-text">%2$s</span></span>',
                $key,
                esc_attr($label),
                $url
            );
        } else {
            $svg = hw_cosmetics_badge_svg($key, 18);
            $html .= sprintf(
                '<span class="hw-cosmetic-badge hw-cosmetic-badge--%1$s hw-cosmetic-badge--svg" title="%2$s" aria-hidden="true">%3$s</span><span class="screen-reader-text">%2$s</span>',
                $key,
                esc_attr($label),
                $svg
            );
        }
        return $html;
    }
}

if (!function_exists('hw_cosmetics_render_frame')) {
    function hw_cosmetics_render_frame($user_id) {
        $item = hw_cosmetics_equipped_item($user_id, 'avatar_frame');
        if (!$item) {
            if (function_exists('hw_cosmetic_pack_get') && hw_cosmetic_pack_get($user_id) !== ''
                && function_exists('hw_cosmetic_pack_render_frame')) {
                return hw_cosmetic_pack_render_frame($user_id);
            }
            $item = hw_cosmetics_equipped_item($user_id, 'border');
        }
        if ($item) {
            $label = (string) ($item['name'] ?? __('Profile frame', 'default'));
            $key = sanitize_html_class((string) ($item['asset_key'] ?? 'border'));
            $url = !empty($item['meta']['image_url']) ? esc_url((string) $item['meta']['image_url']) : '';
            if ($url !== '') {
                $scale = !empty($item['meta']['frame_scale']) ? (float) $item['meta']['frame_scale'] : 1.72;
                $style = sprintf('--hw-frame-scale:%.2f;', max(1.0, min(2.4, $scale)));
                return sprintf(
                    '<span class="hw-cosmetic-frame hw-cosmetic-frame--%1$s" style="%4$s" aria-hidden="true"><img class="hw-cosmetic-frame__img" src="%2$s" alt="" width="160" height="160" loading="lazy" decoding="async" /></span><span class="screen-reader-text">%3$s</span>',
                    $key,
                    $url,
                    esc_html($label),
                    esc_attr($style)
                );
            }
            return sprintf(
                '<span class="hw-cosmetic-frame hw-cosmetic-frame--%1$s hw-cosmetic-frame--css" aria-hidden="true"></span><span class="screen-reader-text">%2$s</span>',
                $key,
                esc_html($label)
            );
        }
        return '';
    }
}

if (!function_exists('hw_cosmetics_flair_avatar_html')) {
    /**
     * Compact avatar + equipped pack frame for comments, reviews, social.
     *
     * @param array{class?:string,alt?:string,size?:int} $args
     */
    function hw_cosmetics_flair_avatar_html($user_id, $avatar_url = '', $args = []) {
        $user_id = absint($user_id);
        $class = trim((string) ($args['class'] ?? 'hw-flair-avatar'));
        if ($class === '') {
            $class = 'hw-flair-avatar';
        }
        $alt = (string) ($args['alt'] ?? '');
        $size = isset($args['size']) ? max(16, (int) $args['size']) : 40;
        if ($avatar_url === '' && $user_id > 0) {
            $avatar_url = (string) get_avatar_url($user_id, ['size' => max(48, $size * 2)]);
        }
        if ($avatar_url === '') {
            return '';
        }
        $pack_id = ($user_id > 0 && function_exists('hw_cosmetic_pack_get')) ? hw_cosmetic_pack_get($user_id) : '';
        if ($pack_id !== '') {
            $class .= ' hw-cosmetic-pack hw-cosmetic-pack--' . sanitize_html_class($pack_id);
        }
        $frame = ($user_id > 0 && function_exists('hw_cosmetics_render_frame'))
            ? hw_cosmetics_render_frame($user_id)
            : '';
        return sprintf(
            '<span class="%1$s"><img class="hw-profile__avatar" src="%2$s" alt="%3$s" width="%4$d" height="%4$d" loading="lazy" decoding="async" />%5$s</span>',
            esc_attr($class),
            esc_url($avatar_url),
            esc_attr($alt),
            $size,
            $frame
        );
    }
}

if (!function_exists('hw_cosmetics_author_flair')) {
    /**
     * Compact flair payload for comments / social / reviews.
     *
     * @return array{badge_html:string,username_effect:string,badge_key:string,badge_url:string,pack_id:string,frame_html:string,frame_url:string}
     */
    function hw_cosmetics_author_flair($user_id) {
        static $cache = [];
        $empty = [
            'badge_html' => '',
            'username_effect' => '',
            'badge_key' => '',
            'badge_url' => '',
            'pack_id' => '',
            'frame_html' => '',
            'frame_url' => '',
        ];
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return $empty;
        }
        if (isset($cache[$user_id])) {
            return $cache[$user_id];
        }
        $pack_id = function_exists('hw_cosmetic_pack_get') ? hw_cosmetic_pack_get($user_id) : '';
        $pack = ($pack_id !== '' && function_exists('hw_cosmetic_pack_resolve'))
            ? hw_cosmetic_pack_resolve($user_id)
            : null;
        $badge_item = hw_cosmetics_equipped_item($user_id, 'badge');
        $badge_url = '';
        if ($badge_item && !empty($badge_item['meta']['image_url'])) {
            $badge_url = (string) $badge_item['meta']['image_url'];
        } elseif (is_array($pack) && !empty($pack['badge']['url'])) {
            $badge_url = (string) $pack['badge']['url'];
        }
        $badge_key = $badge_item
            ? sanitize_key((string) ($badge_item['asset_key'] ?? ''))
            : $pack_id;
        $frame_item = hw_cosmetics_equipped_item($user_id, 'avatar_frame');
        $frame_url = '';
        if ($frame_item && !empty($frame_item['meta']['image_url'])) {
            $frame_url = (string) $frame_item['meta']['image_url'];
        } elseif (is_array($pack) && !empty($pack['frame']['url'])) {
            $frame_url = (string) $pack['frame']['url'];
        }
        $cache[$user_id] = [
            'badge_html' => hw_cosmetics_render_badge($user_id),
            'username_effect' => hw_cosmetics_username_effect($user_id),
            'badge_key' => $badge_key,
            'badge_url' => $badge_url,
            'pack_id' => $pack_id,
            'frame_html' => hw_cosmetics_render_frame($user_id),
            'frame_url' => $frame_url,
        ];
        return $cache[$user_id];
    }
}

if (!function_exists('hw_cosmetics_display_name_html')) {
    /**
     * Username + pack badge, optionally linked.
     */
    function hw_cosmetics_display_name_html($user_id, $name, $url = '') {
        $user_id = absint($user_id);
        $name = (string) $name;
        $effect = ($user_id > 0 && function_exists('hw_cosmetics_username_effect'))
            ? hw_cosmetics_username_effect($user_id)
            : '';
        $badge = ($user_id > 0 && function_exists('hw_cosmetics_render_badge'))
            ? hw_cosmetics_render_badge($user_id)
            : '';
        $name_html = esc_html($name);
        if ($effect !== '') {
            $name_html = '<span class="hw-uname--' . sanitize_html_class($effect) . '">' . $name_html . '</span>';
        }
        $inner = $name_html . $badge;
        if ($url !== '') {
            return '<a href="' . esc_url($url) . '">' . $inner . '</a>';
        }
        return '<strong>' . $inner . '</strong>';
    }
}

if (!function_exists('hw_cosmetics_flair_surface')) {
    /**
     * Surfaces that render username badges / frames.
     */
    function hw_cosmetics_flair_surface() {
        if (function_exists('hw_cosmetics_is_page') && hw_cosmetics_is_page()) {
            return true;
        }
        if (function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            return true;
        }
        if (is_singular(['story', 'chapter'])) {
            return true;
        }
        if (function_exists('hw_messages_is_page') && hw_messages_is_page()) {
            return true;
        }
        if (function_exists('hw_arena_is_page') && hw_arena_is_page()) {
            return true;
        }
        if (function_exists('hw_suggestions_is_page') && hw_suggestions_is_page()) {
            return true;
        }
        $post = is_singular('page') ? get_queried_object() : null;
        if ($post instanceof WP_Post) {
            $slug = (string) $post->post_name;
            if (in_array($slug, ['communities', 'social', 'feed'], true)) {
                return true;
            }
            $content = (string) $post->post_content;
            if (has_shortcode($content, 'hearthwrite_communities')
                || has_shortcode($content, 'hearthwrite_social')) {
                return true;
            }
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param for asset enqueue check.
        if (isset($_GET['hw_space']) && sanitize_key((string) wp_unslash($_GET['hw_space'])) !== '') {
            return true;
        }
        return false;
    }
}

if (!function_exists('hw_cosmetics_enqueue_flair_css')) {
    function hw_cosmetics_enqueue_flair_css() {
        if (is_admin() || !hw_cosmetics_flair_surface()) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteCosmeticsFlair.css';
        if (!is_readable($css)) {
            return;
        }
        wp_enqueue_style(
            'hw-cosmetics-flair',
            trailingslashit($uri) . 'CSS/HearthWriteCosmeticsFlair.css',
            (wp_style_is('hw-cosmetic-packs', 'registered') || wp_style_is('hw-cosmetic-packs', 'enqueued'))
                ? ['hw-cosmetic-packs']
                : [],
            (string) filemtime($css)
        );
    }
}
add_action('wp_enqueue_scripts', 'hw_cosmetics_enqueue_flair_css', 47);
