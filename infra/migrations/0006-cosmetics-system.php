<?php
/**
 * 0006 — Profile cosmetics system (catalog, inventory, equip, showcase, earn rules).
 *
 * Pure flair: Wisps/Embers purchases and config-driven earn grants.
 * Does not affect reading access, trust, XP, or discovery.
 */

return [
    'label' => 'Profile cosmetics inventory system',
    'up' => static function () {
        if (!function_exists('hw_cosmetics_install')) {
            $path = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/profile-rpg/HearthWriteCosmetics.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        if (!function_exists('hw_cosmetics_install')) {
            throw new RuntimeException('hw_cosmetics_install() is unavailable');
        }
        delete_option('hw_cosmetics_db_v');
        delete_option('hw_cosmetics_seed_v');
        hw_cosmetics_install();
        return [
            'tables' => [
                'hw_cosmetic_items',
                'hw_cosmetic_inventory',
                'hw_cosmetic_equipped',
                'hw_cosmetic_showcase',
                'hw_cosmetic_earn_rules',
            ],
        ];
    },
];
