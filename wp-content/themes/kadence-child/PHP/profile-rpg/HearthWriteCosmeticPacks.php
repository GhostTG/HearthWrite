<?php
/**
 * Profile cosmetic packs — frame, badge, username effect, shell theme.
 * Desk / editorial product chrome (not watercolor wash).
 * Assets: assets/profile/cosmetics/{pack-id}/{frame,badge,username,theme}.webp
 * theme.webp is the Look-picker preview only — live atmosphere is CSS.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cosmetic_packs_catalog')) {
    /**
     * Platform Room Collections & Theme Packs catalog (v2).
     * Legacy starter packs were purged on 2026-12-15 to make way for the
     * revised modular cosmetics catalog.
     *
     * @return array<string,array<string,mixed>>
     */
    function hw_cosmetic_packs_catalog() {
        $base = trailingslashit(get_stylesheet_directory_uri()) . 'assets/cosmetics/';
        return [
            'first-hearth' => [
                'id' => 'first-hearth',
                'title' => __('First Hearth', 'default'),
                'rarity' => 'legendary',
                'grant' => 'early_supporter',
                'exclusive_label' => __('Founding Author · Exclusive', 'default'),
                'blurb' => __('Animated gilded Phoenix Sovereign avatar frame with rising embers, living Hall of the First Hearth sanctuary backdrop, Phoenix Founder Seal badge, molten-gold shimmering nameplate, obsidian-and-gold reliquary containers, phoenix-wing scene divider, and ember quill cursor.', 'default'),
                'swatch' => ['#0c0504', '#f8ce68', '#f25c24'],
                'frame' => [
                    'url' => $base . 'frames/first-hearth.webp',
                    'label' => __('First Hearth Phoenix Sovereign Animated Frame', 'default'),
                ],
                'badge' => [
                    'url' => $base . 'badges/first-hearth-seal.svg',
                    'label' => __('First Hearth Phoenix Founder Seal', 'default'),
                ],
                'username' => [
                    'effect' => 'first-hearth',
                    'label' => __('Molten Sovereign Gold Nameplate', 'default'),
                ],
                'atmosphere' => [
                    'url' => $base . 'backdrops/first-hearth.webp',
                    'tone' => 'dark',
                    'label' => __('Hall of the First Hearth Animated Sanctuary Backdrop', 'default'),
                ],
                'divider' => [
                    'url' => $base . 'dividers/first-hearth-divider.png',
                    'label' => __('Gilded Phoenix Wings Scene Divider', 'default'),
                ],
                'cursor' => [
                    'url' => $base . 'cursors/first-hearth-cursor.png?v=28',
                    'label' => __('Phoenix Ember Quill Pointer Cursor', 'default'),
                ],
                'spines' => [
                    'style' => 'phoenix-gilt',
                    'label' => __('Charred Ebony & 24k Phoenix-Gilt Shelf', 'default'),
                ],
            ],
            'sakura-shrine' => [
                'id' => 'sakura-shrine',
                'title' => __('Moonlit Sakura Shrine', 'default'),
                'rarity' => 'legendary',
                'currency_type' => 'real_money',
                'price' => 1500,
                'price_embers' => 1500,
                'owned_by_default' => false,
                'exclusive_label' => __('Legendary Animated Bundle', 'default'),
                'blurb' => __('Animated 16-bit pixel-art moonlit shrine backdrop, swaying paper-lantern & sakura avatar border, vermilion lacquer shelf, pixel torii divider, and sakura charm cursor.', 'default'),
                'swatch' => ['#0b0a1a', '#ff9ec2', '#fa9e38'],
                'frame' => ['url' => $base . 'frames/moonlit-sakura-shrine.webp', 'label' => __('Moonlit Sakura Shrine Animated Ring', 'default')],
                'username' => ['effect' => 'sakura-shrine', 'label' => __('Moonlit Blossom Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/moonlit-sakura-shrine.webp', 'tone' => 'dark', 'label' => __('Moonlit Sakura Shrine Animated Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/moonlit-sakura-shrine-divider.svg', 'label' => __('Pixel Torii & Lantern Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/moonlit-sakura-shrine-cursor.svg', 'label' => __('Sakura Shrine Charm Cursor', 'default')],
                'spines' => ['style' => 'sakura-lacquer', 'label' => __('Vermilion Lacquer Shelf', 'default')],
            ],
            'astral-orrery' => [
                'id' => 'astral-orrery',
                'title' => __('Astral Orrery', 'default'),
                'rarity' => 'legendary',
                'currency_type' => 'real_money',
                'price' => 1500,
                'price_embers' => 1500,
                'owned_by_default' => false,
                'exclusive_label' => __('Legendary 3D Animated Bundle', 'default'),
                'blurb' => __('Animated 3D brushed-gold armillary border with orbiting starlight comet, rotating celestial observatory backdrop, royal sapphire container, wide astrolabe divider, and brass compass cursor.', 'default'),
                'swatch' => ['#050918', '#f5c852', '#4aa8ff'],
                'frame' => ['url' => $base . 'frames/astral-orrery.webp', 'label' => __('Astral Orrery Animated Brass Ring', 'default')],
                'username' => ['effect' => 'astral-orrery', 'label' => __('Celestial Gold-Sapphire Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/astral-orrery.webp', 'tone' => 'dark', 'label' => __('Astral Orrery Animated Observatory Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/astral-orrery-divider.svg', 'label' => __('Ornate Brass Astrolabe Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/astral-orrery-cursor.svg', 'label' => __('Brass Compass Pointer Cursor', 'default')],
                'spines' => ['style' => 'orrery-brass', 'label' => __('Sapphire & Brushed Brass Shelf', 'default')],
            ],
            'neon-signal-1989' => [
                'id' => 'neon-signal-1989',
                'title' => __('Neon Signal 1989', 'default'),
                'rarity' => 'legendary',
                'currency_type' => 'real_money',
                'price' => 1500,
                'owned_by_default' => false,
                'exclusive_label' => __('Legendary Cyber-HUD Animated Bundle', 'default'),
                'blurb' => __('Animated cybernetic HUD reticle border with floating targeting brackets and RGB glitch beat, 3D synthwave rain-slicked skyline backdrop, chamfered scanline container, holographic divider, and reticle cursor.', 'default'),
                'swatch' => ['#070814', '#2bf0ff', '#ff2e97'],
                'frame' => ['url' => $base . 'frames/neon-signal-1989.webp', 'label' => __('Neon Signal 1989 Animated HUD Ring', 'default')],
                'username' => ['effect' => 'neon-signal-1989', 'label' => __('Chromatic RGB-Split HUD Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/neon-signal-1989.webp', 'tone' => 'dark', 'label' => __('Neon Signal 1989 Animated 3D Skyline Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/neon-signal-1989-divider.svg', 'label' => __('Holographic Telemetry Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/neon-signal-1989-cursor.svg', 'label' => __('Cyber Reticle Pointer Cursor', 'default')],
                'spines' => ['style' => 'signal-laser', 'label' => __('Cyan & Magenta Laser Shelf', 'default')],
            ],
            'tiffany-conservatory' => [
                'id' => 'tiffany-conservatory',
                'title' => __('Tiffany Conservatory', 'default'),
                'rarity' => 'legendary',
                'currency_type' => 'real_money',
                'price' => 1500,
                'owned_by_default' => false,
                'exclusive_label' => __('Legendary Stained-Glass Animated Bundle', 'default'),
                'blurb' => __('Animated 3D backlit Favrile stained-glass starburst border with cabochon jewels, sunlit Art Nouveau glasshouse conservatory backdrop, arched cathedral badge sockets, leaded rosette divider, and stained-glass pointer cursor.', 'default'),
                'swatch' => ['#07120e', '#f0be58', '#3ed69c'],
                'frame' => ['url' => $base . 'frames/tiffany-conservatory.webp', 'label' => __('Tiffany Conservatory Animated Stained-Glass Ring', 'default')],
                'username' => ['effect' => 'tiffany-conservatory', 'label' => __('Backlit Emerald-Gold Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/tiffany-conservatory.webp', 'tone' => 'dark', 'label' => __('Tiffany Conservatory Animated Glasshouse Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/tiffany-conservatory-divider.png', 'label' => __('Art Nouveau 3D Stained-Glass Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/tiffany-conservatory-cursor.png', 'label' => __('3D Stained-Glass Stylus Pointer Cursor', 'default')],
                'spines' => ['style' => 'tiffany-bronze', 'label' => __('Emerald & Patinated Bronze Shelf', 'default')],
            ],
            'kintsugi-ink-ember' => [
                'id' => 'kintsugi-ink-ember',
                'title' => __('Kintsugi Ink & Ember', 'default'),
                'rarity' => 'legendary',
                'currency_type' => 'real_money',
                'price' => 1500,
                'owned_by_default' => false,
                'exclusive_label' => __('Legendary 24k Gold Kintsugi Animated Bundle', 'default'),
                'blurb' => __('Animated 3D fractured obsidian-ceramic border with radial molten gold surge & rising kiln embers, gold-mended stoneware backdrop, chiseled stoneware badge tablets, fractured lacquer divider, and obsidian stylus cursor.', 'default'),
                'swatch' => ['#0e0b0a', '#f2c256', '#e86b2a'],
                'frame' => ['url' => $base . 'frames/kintsugi-ink-ember.webp', 'label' => __('Kintsugi Ink & Ember Animated Gold-Mended Ring', 'default')],
                'username' => ['effect' => 'kintsugi-ink-ember', 'label' => __('Burnished 24k Gold-Leaf Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/kintsugi-ink-ember.webp', 'tone' => 'dark', 'label' => __('Kintsugi Ink & Ember Animated Lacquer Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/kintsugi-ink-ember-divider.png', 'label' => __('Fractured Obsidian & 24k Gold Seal Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/kintsugi-ink-ember-cursor.png', 'label' => __('Kintsugi Obsidian Stylus Pointer Cursor', 'default')],
                'spines' => ['style' => 'kintsugi-lacquer', 'label' => __('Urushi Lacquer & Gold-Leaf Shelf', 'default')],
            ],
            'cozy-meadow' => [
                'id' => 'cozy-meadow',
                'title' => __('Hearthside Meadow', 'default'),
                'rarity' => 'uncommon',
                'currency_type' => 'site_currency',
                'price' => 3200,
                'owned_by_default' => false,
                'exclusive_label' => __('Cozy Grand Bundle', 'default'),
                'blurb' => __('Countryside meadow backdrop, Solstice Repoussé circular frame, honey-oak shelf, stitched brass divider, and golden quill cursor.', 'default'),
                'swatch' => ['#221812', '#f0c27b', '#d9824c'],
                'frame' => ['url' => $base . 'frames/solstice-repousse.webp', 'label' => __('Solstice Repoussé Frame', 'default')],
                'username' => ['effect' => 'cozy-meadow', 'label' => __('Honey Ember Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/cozy-meadow.webp', 'tone' => 'dark', 'label' => __('Hearthside Meadow Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/cozy-meadow-divider.svg', 'label' => __('Stitched Brass Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/cozy-quill.svg', 'label' => __('Golden Quill Cursor', 'default')],
                'spines' => ['style' => 'cozy-oak', 'label' => __('Honey Oak Shelf', 'default')],
            ],
            'pastel-cliffs' => [
                'id' => 'pastel-cliffs',
                'title' => __('Cloudberry Cliffs', 'default'),
                'rarity' => 'uncommon',
                'currency_type' => 'site_currency',
                'price' => 3200,
                'owned_by_default' => false,
                'exclusive_label' => __('Pastel Grand Bundle', 'default'),
                'blurb' => __('Airy Magic Cliffs sky backdrop, frosted milk-glass stage, Cloudberry Blossom frame, macaron pastel spines, and star wand cursor.', 'default'),
                'swatch' => ['#f6eeff', '#ff8fab', '#7bf1a8'],
                'frame' => ['url' => $base . 'frames/pastel-cloudberry.svg', 'label' => __('Cloudberry Blossom Frame', 'default')],
                'username' => ['effect' => 'pastel-cliffs', 'label' => __('Cloudberry Gradient Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/pastel-cliffs.webp', 'tone' => 'light', 'label' => __('Cloudberry Cliffs Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/pastel-cliffs-divider.svg', 'label' => __('Pastel Ribbon Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/pastel-wand.svg', 'label' => __('Star Wand Cursor', 'default')],
                'spines' => ['style' => 'pastel-macaron', 'label' => __('Macaron Pastel Spines', 'default')],
            ],
            'pixel-dusk' => [
                'id' => 'pixel-dusk',
                'title' => __('Dusk Cartridge 16-Bit', 'default'),
                'rarity' => 'rare',
                'currency_type' => 'site_currency',
                'price' => 6000,
                'owned_by_default' => false,
                'exclusive_label' => __('16-Bit Grand Bundle', 'default'),
                'blurb' => __('Mountain at Dusk pixel backdrop, 16-bit RPG double-bevel stage, circular pixel crown frame, arcade divider, and 8-bit gauntlet cursor.', 'default'),
                'swatch' => ['#18102e', '#5be7ff', '#ffd166'],
                'frame' => ['url' => $base . 'frames/pixel-dusk-crown.svg', 'label' => __('Dusk Cartridge Pixel Frame', 'default')],
                'username' => ['effect' => 'pixel-dusk', 'label' => __('Arcade Rainbow Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/pixel-dusk.webp', 'tone' => 'dark', 'label' => __('Mountain at Dusk Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/pixel-dusk-divider.svg', 'label' => __('16-Bit Gem Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/pixel-gauntlet.svg', 'label' => __('8-Bit Gauntlet Cursor', 'default')],
                'spines' => ['style' => 'pixel-cartridge', 'label' => __('Dusk Cartridge Shelf', 'default')],
            ],
            'celestial-astrolabe' => [
                'id' => 'celestial-astrolabe',
                'title' => __('Starlight Astrolabe', 'default'),
                'rarity' => 'rare',
                'currency_type' => 'site_currency',
                'price' => 6000,
                'owned_by_default' => false,
                'exclusive_label' => __('Celestial Grand Bundle', 'default'),
                'blurb' => __('Seamless nebula night sky backdrop, circular Starlight Astrolabe frame, midnight-gold spines, orbital divider, and brass compass cursor.', 'default'),
                'swatch' => ['#0d1222', '#9bc0f5', '#ebd089'],
                'frame' => ['url' => $base . 'frames/celestial-astrolabe.svg', 'label' => __('Starlight Astrolabe Frame', 'default')],
                'username' => ['effect' => 'celestial-astrolabe', 'label' => __('Starlight Silver-Gold Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/celestial-nebula.webp', 'tone' => 'dark', 'label' => __('Seamless Nebula Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/celestial-astrolabe-divider.svg', 'label' => __('Orbital Astrolabe Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/celestial-compass.svg', 'label' => __('Brass Compass Cursor', 'default')],
                'spines' => ['style' => 'celestial-foil', 'label' => __('Obsidian & Gold-Foil Spines', 'default')],
            ],
            'botanical-herbarium' => [
                'id' => 'botanical-herbarium',
                'title' => __('Sunlit Herbarium', 'default'),
                'rarity' => 'uncommon',
                'currency_type' => 'site_currency',
                'price' => 3200,
                'owned_by_default' => false,
                'exclusive_label' => __('Botanical Grand Bundle', 'default'),
                'blurb' => __('Sun-dappled forest backdrop, emerald conservatory stage, Key to the Archive frame, ivy-brass divider, and gilded fern cursor.', 'default'),
                'swatch' => ['#0e1b14', '#cfa666', '#7ed195'],
                'frame' => ['url' => $base . 'frames/key-to-the-archive.webp', 'label' => __('Key to the Archive Frame', 'default')],
                'username' => ['effect' => 'botanical-herbarium', 'label' => __('Sage & Gold Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/botanical-forest.webp', 'tone' => 'dark', 'label' => __('Sunlit Forest Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/botanical-herbarium-divider.svg', 'label' => __('Herbarium Vine Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/botanical-leaf.svg', 'label' => __('Gilded Fern Cursor', 'default')],
                'spines' => ['style' => 'botanical-marble', 'label' => __('Veridian Marble Shelf', 'default')],
            ],
            'neon-outrun' => [
                'id' => 'neon-outrun',
                'title' => __('Warped Outrun 1989', 'default'),
                'rarity' => 'rare',
                'currency_type' => 'site_currency',
                'price' => 6000,
                'owned_by_default' => false,
                'exclusive_label' => __('Neon Grand Bundle', 'default'),
                'blurb' => __('Warped City skyline backdrop, CRT scanline neon stage, armored cyber-ring frame, circuit-trace divider, and laser pointer cursor.', 'default'),
                'swatch' => ['#100722', '#00f0ff', '#ff4ecd'],
                'frame' => ['url' => $base . 'frames/neon-outrun-ring.svg', 'label' => __('Warped Outrun Cyber Ring', 'default')],
                'username' => ['effect' => 'neon-outrun', 'label' => __('Chromatic Neon Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/neon-warped-city.webp', 'tone' => 'dark', 'label' => __('Warped City Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/neon-outrun-divider.svg', 'label' => __('Neon Circuit Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/neon-laser.svg', 'label' => __('Cyber Laser Cursor', 'default')],
                'spines' => ['style' => 'neon-acrylic', 'label' => __('Cyber Acrylic Spines', 'default')],
            ],
            'gothic-ash' => [
                'id' => 'gothic-ash',
                'title' => __('Cathedral of Ash', 'default'),
                'rarity' => 'rare',
                'currency_type' => 'site_currency',
                'price' => 6000,
                'owned_by_default' => false,
                'exclusive_label' => __('Gothic Grand Bundle', 'default'),
                'blurb' => __('Gothicvania moonlit town backdrop, obsidian & antique gold stage, Cathedral Rose frame, gothic diamond divider, and silver dagger cursor.', 'default'),
                'swatch' => ['#0d0a10', '#e8bc72', '#8c2d3b'],
                'frame' => ['url' => $base . 'frames/cathedral-rose-mosaic.webp', 'label' => __('Cathedral Rose Mosaic Frame', 'default')],
                'username' => ['effect' => 'gothic-ash', 'label' => __('Alabaster & Ash Nameplate', 'default')],
                'atmosphere' => ['url' => $base . 'backdrops/gothic-cathedral-town.webp', 'tone' => 'dark', 'label' => __('Gothicvania Town Backdrop', 'default')],
                'divider' => ['url' => $base . 'dividers/gothic-ash-divider.svg', 'label' => __('Cathedral Diamond Divider', 'default')],
                'cursor' => ['url' => $base . 'cursors/gothic-dagger.svg', 'label' => __('Gothic Dagger Cursor', 'default')],
                'spines' => ['style' => 'gothic-velvet', 'label' => __('Obsidian & Gold Shelf', 'default')],
            ],
        ];
    }
}

if (!function_exists('hw_cosmetic_pack_sanitize')) {
    function hw_cosmetic_pack_sanitize($pack_id) {
        $pack_id = sanitize_key((string) $pack_id);
        if ($pack_id === '' || $pack_id === 'none') {
            return '';
        }
        $catalog = hw_cosmetic_packs_catalog();
        return isset($catalog[$pack_id]) ? $pack_id : '';
    }
}

if (!function_exists('hw_cosmetic_pack_get')) {
    function hw_cosmetic_pack_get($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return '';
        }
        return hw_cosmetic_pack_sanitize((string) get_user_meta($user_id, 'hw_cosmetic_pack', true));
    }
}

if (!function_exists('hw_cosmetic_pack_preview_get')) {
    /**
     * Read-only query-string pack preview (?hw_preview_pack=<pack-id>).
     * Works for both logged-out and logged-in visitors with zero DB writes.
     */
    function hw_cosmetic_pack_preview_get(): string {
        if (is_admin()) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only visual preview query param.
        if (!isset($_GET['hw_preview_pack'])) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $raw = sanitize_key((string) wp_unslash($_GET['hw_preview_pack']));
        return $raw !== '' ? hw_cosmetic_pack_sanitize($raw) : '';
    }
}

if (!function_exists('hw_cosmetic_pack_set')) {
    /**
     * @return string Sanitized pack id (possibly empty).
     */
    function hw_cosmetic_pack_set($user_id, $pack_id) {
        $user_id = absint($user_id);
        $pack_id = hw_cosmetic_pack_sanitize($pack_id);
        if ($user_id <= 0) {
            return '';
        }
        if ($pack_id === '') {
            delete_user_meta($user_id, 'hw_cosmetic_pack');
            return '';
        }
        update_user_meta($user_id, 'hw_cosmetic_pack', $pack_id);
        /* Packs are the look unit — drop leftover shop theme/border so they cannot stack. */
        if (function_exists('hw_cosmetics_unequip')) {
            hw_cosmetics_unequip($user_id, 'theme');
            hw_cosmetics_unequip($user_id, 'border');
        }
        return $pack_id;
    }
}

if (!function_exists('hw_cosmetic_pack_resolve')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_cosmetic_pack_resolve($user_id) {
        $id = hw_cosmetic_pack_get($user_id);
        if ($id === '') {
            return null;
        }
        $catalog = hw_cosmetic_packs_catalog();
        return $catalog[$id] ?? null;
    }
}

if (!function_exists('hw_cosmetic_pack_user_is_early_supporter')) {
    /**
     * Early supporter flag — grant First Flame and future founder flair.
     */
    function hw_cosmetic_pack_user_is_early_supporter($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        if ((string) get_user_meta($user_id, 'hw_early_supporter', true) === '1') {
            return true;
        }
        /* Admins can preview exclusive packs while designing. */
        return user_can($user_id, 'manage_options');
    }
}

if (!function_exists('hw_cosmetic_pack_grant_early_supporter')) {
    /**
     * Mark a user as early supporter and unlock First Flame in owned packs.
     *
     * @return bool
     */
    function hw_cosmetic_pack_grant_early_supporter($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        update_user_meta($user_id, 'hw_early_supporter', '1');
        $owned = get_user_meta($user_id, 'hw_cosmetic_packs_owned', true);
        if (!is_array($owned)) {
            $owned = [];
        }
        $owned[] = 'first-hearth';
        $owned = array_values(array_unique(array_map('sanitize_key', $owned)));
        update_user_meta($user_id, 'hw_cosmetic_packs_owned', $owned);
        return true;
    }
}

if (!function_exists('hw_cosmetic_pack_user_owns')) {
    function hw_cosmetic_pack_user_owns($user_id, $pack_id) {
        $pack_id = hw_cosmetic_pack_sanitize($pack_id);
        if ($pack_id === '') {
            return true;
        }
        $catalog = hw_cosmetic_packs_catalog();
        if (!isset($catalog[$pack_id])) {
            return false;
        }
        if (!empty($catalog[$pack_id]['owned_by_default'])) {
            return true;
        }
        $grant = sanitize_key((string) ($catalog[$pack_id]['grant'] ?? ''));
        if ($grant === 'early_supporter' && function_exists('hw_cosmetic_pack_user_is_early_supporter')
            && hw_cosmetic_pack_user_is_early_supporter($user_id)) {
            return true;
        }
        $owned = get_user_meta(absint($user_id), 'hw_cosmetic_packs_owned', true);
        if (!is_array($owned)) {
            $owned = [];
        }
        return in_array($pack_id, array_map('sanitize_key', $owned), true);
    }
}

if (!function_exists('hw_cosmetic_pack_shell_class')) {
    function hw_cosmetic_pack_shell_class($user_id) {
        $id = hw_cosmetic_pack_get($user_id);
        return $id !== '' ? ' hw-cosmetic-pack hw-cosmetic-pack--' . sanitize_html_class($id) : '';
    }
}

if (!function_exists('hw_cosmetic_pack_render_frame_for_pack')) {
    /**
     * Render avatar frame wrapper for a resolved cosmetic pack array.
     *
     * @param array<string,mixed> $pack
     * @param bool                $compact When true (inline comments/feeds), emit lightweight <img>.
     */
    function hw_cosmetic_pack_render_frame_for_pack(array $pack, bool $compact = false): string {
        if (empty($pack['frame']['url'])) {
            return '';
        }
        $pack_id = sanitize_html_class((string) ($pack['id'] ?? ''));
        $label = (string) ($pack['frame']['label'] ?? __('Profile frame', 'default'));
        $scale = $pack_id === 'first-hearth' ? 1.92 : 1.76;
        $frame_url = (string) $pack['frame']['url'];
        $extra_attrs = '';
        $media_html = (!$compact && function_exists('hw_cosmetics_render_media_tag'))
            ? hw_cosmetics_render_media_tag($frame_url, [
                'alpha' => true,
                'class' => 'hw-cosmetic-frame__img',
                'video_class' => 'hw-cosmetic-frame__video',
                'width' => 160,
                'height' => 160,
                'preload' => 'auto',
            ])
            : sprintf(
                '<img class="hw-cosmetic-frame__img" src="%s" alt="" width="160" height="160" loading="lazy" decoding="async" />',
                esc_url($frame_url)
            );
        return sprintf(
            '<span class="hw-cosmetic-frame%1$s" style="--hw-frame-scale:%4$.2f;"%5$s aria-hidden="true">%2$s<span class="screen-reader-text">%3$s</span></span>',
            $pack_id !== '' ? ' hw-cosmetic-frame--' . $pack_id : '',
            $media_html,
            esc_html($label),
            $scale,
            $extra_attrs
        );
    }
}

if (!function_exists('hw_cosmetic_pack_render_frame')) {
    function hw_cosmetic_pack_render_frame($user_id, bool $compact = false) {
        $pack = hw_cosmetic_pack_resolve($user_id);
        if (!$pack || empty($pack['frame']['url'])) {
            return '';
        }
        return hw_cosmetic_pack_render_frame_for_pack($pack, $compact);
    }
}

if (!function_exists('hw_cosmetic_pack_avatar_wrap_style')) {
    function hw_cosmetic_pack_avatar_wrap_style($user_id) {
        return '';
    }
}

if (!function_exists('hw_cosmetic_pack_render_badge')) {
    function hw_cosmetic_pack_render_badge($user_id) {
        $pack = hw_cosmetic_pack_resolve($user_id);
        if (!$pack || empty($pack['badge']['url'])) {
            return '';
        }
        $label = (string) ($pack['badge']['label'] ?? __('Cosmetic badge', 'default'));
        return sprintf(
            '<span class="hw-cosmetic-badge" title="%1$s"><img class="hw-cosmetic-badge__img" src="%2$s" alt="" width="22" height="22" loading="lazy" decoding="async" /><span class="screen-reader-text">%1$s</span></span>',
            esc_attr($label),
            esc_url((string) $pack['badge']['url'])
        );
    }
}

if (!function_exists('hw_cosmetic_pack_username_effect')) {
    function hw_cosmetic_pack_username_effect($user_id) {
        $pack = hw_cosmetic_pack_resolve($user_id);
        if (!$pack) {
            return '';
        }
        return sanitize_key((string) ($pack['username']['effect'] ?? ''));
    }
}

if (!function_exists('hw_cosmetic_packs_user_paints')) {
    /**
     * True when this user has an equipped pack or a shop flair item.
     * Reads user meta and the equipped table. Does not write.
     */
    function hw_cosmetic_packs_user_paints(int $user_id): bool {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        if (function_exists('hw_cosmetic_pack_get') && hw_cosmetic_pack_get($user_id) !== '') {
            return true;
        }
        if (!function_exists('hw_cosmetics_equipped_map')) {
            return false;
        }
        $map = hw_cosmetics_equipped_map($user_id);
        return is_array($map) && $map !== [];
    }
}

if (!function_exists('hw_cosmetic_packs_any_paint')) {
    /**
     * Whether any account has a pack equipped. One row, no user list.
     */
    function hw_cosmetic_packs_any_paint(): bool {
        static $any = null;
        if ($any !== null) {
            return $any;
        }
        $found = get_users([
            'meta_key' => 'hw_cosmetic_pack',
            'meta_compare' => '!=',
            'meta_value' => '',
            'number' => 1,
            'fields' => 'ID',
            'count_total' => false,
        ]);
        $any = is_array($found) && $found !== [];
        return $any;
    }
}

if (!function_exists('hw_cosmetic_packs_should_enqueue')) {
    /**
     * Shop previews always need the sheet. Elsewhere it loads only when a
     * pack can paint: the viewer, the profile subject, the singular author,
     * or, on any flair surface (feeds, profiles, stories, threads), any equipped pack.
     */
    function hw_cosmetic_packs_should_enqueue(): bool {
        if (is_admin()) {
            return false;
        }
        if (function_exists('hw_cosmetic_pack_preview_get') && hw_cosmetic_pack_preview_get() !== '') {
            return true;
        }
        if (function_exists('hw_cosmetics_is_page') && hw_cosmetics_is_page()) {
            return true;
        }
        $ids = [];
        $viewer = get_current_user_id();
        if ($viewer > 0) {
            $ids[] = $viewer;
        }
        if (function_exists('hw_profile_is_page') && hw_profile_is_page() && function_exists('hw_profile_resolve_user_id')) {
            $ids[] = (int) hw_profile_resolve_user_id([]);
        }
        if (is_singular()) {
            $post_id = (int) get_queried_object_id();
            $author = (int) get_post_field('post_author', $post_id);
            if ($author > 0) {
                $ids[] = $author;
            }
            if (get_post_type($post_id) === 'chapter' && function_exists('hw_chapter_layout_v1_get_story_id')) {
                $story_id = (int) hw_chapter_layout_v1_get_story_id($post_id);
                $story_author = $story_id > 0 ? (int) get_post_field('post_author', $story_id) : 0;
                if ($story_author > 0) {
                    $ids[] = $story_author;
                }
            }
        }
        foreach (array_unique(array_map('absint', $ids)) as $id) {
            if (hw_cosmetic_packs_user_paints($id)) {
                return true;
            }
        }
        // Feeds, profiles (guestbook), story reviews, messages, arena and chapter
        // comments show other people's flair. Skip the file only when nobody has a pack.
        $aggregate = function_exists('hw_cosmetics_flair_surface') && hw_cosmetics_flair_surface();
        if ($aggregate && hw_cosmetic_packs_any_paint()) {
            return true;
        }
        return false;
    }
}

if (!function_exists('hw_cosmetic_packs_enqueue_assets')) {
    function hw_cosmetic_packs_enqueue_assets() {
        if (!hw_cosmetic_packs_should_enqueue()) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteCosmeticPacks.css';
        if (!is_readable($css)) {
            return;
        }
        $deps = [];
        $arch = trailingslashit($dir) . 'assets/cosmetics/archetypes.css';
        if (is_readable($arch)) {
            wp_enqueue_style(
                'hw-cosmetics-archetypes',
                trailingslashit($uri) . 'assets/cosmetics/archetypes.css',
                [],
                'v3-' . (string) filemtime($arch)
            );
            $deps[] = 'hw-cosmetics-archetypes';
        }
        if (wp_style_is('hw-profile', 'enqueued') || wp_style_is('hw-profile', 'registered')) {
            $deps[] = 'hw-profile';
        }
        wp_enqueue_style(
            'hw-cosmetic-packs',
            trailingslashit($uri) . 'CSS/HearthWriteCosmeticPacks.css',
            $deps,
            (string) filemtime($css)
        );

        $uid = 0;
        if (function_exists('hw_profile_resolve_user_id')) {
            $uid = (int) hw_profile_resolve_user_id([]);
        }
        if ($uid <= 0) {
            $uid = get_current_user_id();
            if ($uid <= 0 && isset($_GET['user'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $uid = absint(wp_unslash($_GET['user'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            }
        }
        /* Atmosphere is CSS-only — never paint theme.webp (full profile mockups) onto the page. */
    }
}
add_action('wp_enqueue_scripts', 'hw_cosmetic_packs_enqueue_assets', 46);

add_filter('body_class', static function ($classes) {
    if (!function_exists('hw_profile_is_page') || !hw_profile_is_page()) {
        return $classes;
    }
    $uid = 0;
    if (function_exists('hw_profile_resolve_user_id')) {
        $uid = (int) hw_profile_resolve_user_id([]);
    }
    if ($uid <= 0) {
        $uid = get_current_user_id();
        if ($uid <= 0 && isset($_GET['user'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $uid = absint(wp_unslash($_GET['user'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
    }
    if ($uid > 0 && function_exists('hw_profile_genre_onboarding_should_show') && hw_profile_genre_onboarding_should_show($uid)) {
        return $classes;
    }
    $preview_pack_id = function_exists('hw_cosmetic_pack_preview_get') ? hw_cosmetic_pack_preview_get() : '';
    $pack_id = $preview_pack_id !== ''
        ? $preview_pack_id
        : (function_exists('hw_cosmetic_pack_get') ? hw_cosmetic_pack_get($uid) : '');
    if ($pack_id !== '') {
        $classes[] = 'hw-has-cosmetic-theme';
        $classes[] = 'hw-cosmetic-pack--' . sanitize_html_class($pack_id);
        $catalog = function_exists('hw_cosmetic_packs_catalog') ? hw_cosmetic_packs_catalog() : [];
        $pack = $preview_pack_id !== ''
            ? ($catalog[$preview_pack_id] ?? null)
            : (function_exists('hw_cosmetic_pack_resolve') ? hw_cosmetic_pack_resolve($uid) : null);
        $tone = is_array($pack) ? sanitize_key((string) ($pack['atmosphere']['tone'] ?? 'light')) : 'light';
        $classes[] = $tone === 'dark' ? 'hw-cosmetic-theme--dark' : 'hw-cosmetic-theme--light';
    }
    return $classes;
}, 50);

if (!function_exists('hw_cosmetic_packs_render_picker')) {
    function hw_cosmetic_packs_render_picker($user_id, $equipped = '') {
        $user_id = absint($user_id);
        $equipped = hw_cosmetic_pack_sanitize($equipped !== '' ? $equipped : hw_cosmetic_pack_get($user_id));
        $catalog = hw_cosmetic_packs_catalog();
        ob_start();
        ?>
        <fieldset class="hw-cosmetic-packs">
            <legend><?php esc_html_e('Cosmetic packs', 'default'); ?></legend>
            <p class="hw-profile__hint"><?php esc_html_e('Each pack includes a frame, username badge, name style, and profile atmosphere.', 'default'); ?></p>
            <div class="hw-cosmetic-packs__grid">
                <label class="hw-cosmetic-pack-opt">
                    <input type="radio" name="cosmetic_pack" value="" <?php checked($equipped, ''); ?> />
                    <span class="hw-cosmetic-pack-opt__card hw-cosmetic-pack-opt__card--none">
                        <span class="hw-cosmetic-pack-opt__swatch" aria-hidden="true"></span>
                        <span class="hw-cosmetic-pack-opt__meta">
                            <strong><?php esc_html_e('Classic', 'default'); ?></strong>
                            <small><?php esc_html_e('No pack — default shell chrome', 'default'); ?></small>
                        </span>
                    </span>
                </label>
                <?php foreach ($catalog as $pack) :
                    $pid = (string) $pack['id'];
                    $owns = hw_cosmetic_pack_user_owns($user_id, $pid);
                    $sw = is_array($pack['swatch'] ?? null) ? $pack['swatch'] : ['#F7F3ED', '#B85C3A', '#211B16'];
                    $badge = (string) ($pack['badge']['url'] ?? '');
                    $frame = (string) ($pack['frame']['url'] ?? '');
                    $theme_preview = (string) ($pack['atmosphere']['url'] ?? '');
                    $exclusive = (string) ($pack['exclusive_label'] ?? '');
                    $rarity = sanitize_key((string) ($pack['rarity'] ?? ''));
                    ?>
                    <label class="hw-cosmetic-pack-opt<?php echo $owns ? '' : ' is-locked'; ?><?php echo $rarity === 'legendary' ? ' hw-cosmetic-pack-opt--legendary' : ''; ?>">
                        <input type="radio" name="cosmetic_pack" value="<?php echo esc_attr($pid); ?>" <?php checked($equipped, $pid); ?> <?php disabled(!$owns); ?> />
                        <span class="hw-cosmetic-pack-opt__card">
                            <?php if ($theme_preview !== '') : ?>
                                <span class="hw-cosmetic-pack-opt__scene" aria-hidden="true">
                                    <img src="<?php echo esc_url($theme_preview); ?>" alt="" loading="lazy" decoding="async" />
                                </span>
                            <?php endif; ?>
                            <span class="hw-cosmetic-pack-opt__row">
                                <span class="hw-cosmetic-pack-opt__preview" aria-hidden="true"
                                    style="--hw-cp-a:<?php echo esc_attr((string) $sw[0]); ?>;--hw-cp-b:<?php echo esc_attr((string) $sw[1]); ?>;--hw-cp-c:<?php echo esc_attr((string) $sw[2]); ?>">
                                    <?php if ($frame !== '') : ?>
                                        <img src="<?php echo esc_url($frame); ?>" alt="" width="40" height="40" loading="lazy" decoding="async" />
                                    <?php elseif ($badge !== '') : ?>
                                        <img src="<?php echo esc_url($badge); ?>" alt="" width="36" height="36" loading="lazy" decoding="async" />
                                    <?php endif; ?>
                                </span>
                                <span class="hw-cosmetic-pack-opt__meta">
                                    <strong><?php echo esc_html((string) $pack['title']); ?></strong>
                                    <?php if ($exclusive !== '') : ?>
                                        <span class="hw-cosmetic-pack-opt__exclusive"><?php echo esc_html($exclusive); ?><?php echo $owns ? '' : ' · ' . esc_html__('Locked', 'default'); ?></span>
                                    <?php endif; ?>
                                    <small><?php echo esc_html((string) $pack['blurb']); ?></small>
                                </span>
                            </span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php
        return (string) ob_get_clean();
    }
}
