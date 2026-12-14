<?php
/**
 * Immersive third-party ad units for discovery PromoCards (Explore + Collections).
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_external_ads_suppressed_for_user')) {
    function hw_external_ads_suppressed_for_user($user_id = 0) {
        $user_id = $user_id > 0 ? absint($user_id) : get_current_user_id();
        if ($user_id <= 0) {
            return false;
        }
        if (function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($user_id)) {
            return true;
        }
        return (bool) apply_filters('hw_external_ads_suppressed', false, $user_id);
    }
}

if (!function_exists('hw_external_ad_units')) {
    /**
     * Configurable external ad creatives / network unit IDs.
     *
     * @return array<int,array<string,mixed>>
     */
    function hw_external_ad_units($surface = 'explore') {
        $surface = sanitize_key((string) $surface);
        $defaults = [
            [
                'id' => 'ext-discovery-1',
                'surfaces' => ['explore', 'collections', 'home'],
                'title' => __('A story waiting by the hearth', 'default'),
                'url' => home_url('/explore/'),
                'excerpt' => __('Sponsored placement — styled like a shelf card so the room stays warm.', 'default'),
                'variant' => 'external',
                'cta_label' => __('Learn more', 'default'),
                'sponsor_label' => __('Sponsored', 'default'),
                'ad_slot' => '',
                'ad_html' => '',
                'network_unit' => '',
            ],
        ];
        $stored = get_option('hw_external_ad_units', []);
        if (is_array($stored) && $stored !== []) {
            $defaults = $stored;
        }
        $units = (array) apply_filters('hw_external_ad_units', $defaults, $surface);
        $out = [];
        foreach ($units as $unit) {
            if (!is_array($unit)) {
                continue;
            }
            $surfaces = isset($unit['surfaces']) && is_array($unit['surfaces'])
                ? array_map('sanitize_key', $unit['surfaces'])
                : ['explore', 'collections', 'home'];
            if ($surface !== '' && !in_array($surface, $surfaces, true)) {
                continue;
            }
            $id = sanitize_key((string) ($unit['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'title' => (string) ($unit['title'] ?? __('Sponsored', 'default')),
                'url' => esc_url_raw((string) ($unit['url'] ?? home_url('/'))),
                'excerpt' => (string) ($unit['excerpt'] ?? ''),
                'variant' => 'external',
                'cta_label' => (string) ($unit['cta_label'] ?? __('Learn more', 'default')),
                'sponsor_label' => (string) ($unit['sponsor_label'] ?? __('Sponsored', 'default')),
                'cover' => isset($unit['cover']) ? (string) $unit['cover'] : '',
                'ad_slot' => sanitize_key((string) ($unit['ad_slot'] ?? '')),
                'ad_html' => (string) ($unit['ad_html'] ?? ''),
                'network_unit' => sanitize_text_field((string) ($unit['network_unit'] ?? '')),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_discovery_grid_promos')) {
    /**
     * Internal + external promos for a discovery surface.
     *
     * @return array<int,array<string,mixed>>
     */
    function hw_discovery_grid_promos($surface = 'explore') {
        $surface = sanitize_key((string) $surface);
        $promos = [];
        if ($surface === 'explore' && function_exists('hw_explore_get_grid_promos')) {
            // Avoid recursion: temporarily call the unfiltered internals via a dedicated builder.
            $promos = hw_explore_get_internal_grid_promos();
        } elseif ($surface === 'collections') {
            $promos = hw_collections_get_internal_grid_promos();
        } elseif ($surface === 'home') {
            // Home New this week uses external PromoCards only (no internal house promos).
            $promos = [];
        }
        if (!hw_external_ads_suppressed_for_user()) {
            foreach (hw_external_ad_units($surface) as $ext) {
                $promos[] = $ext;
            }
        }
        return (array) apply_filters('hw_discovery_grid_promos', $promos, $surface);
    }
}

if (!function_exists('hw_explore_get_internal_grid_promos')) {
    /**
     * @return array<int,array<string,mixed>>
     */
    function hw_explore_get_internal_grid_promos() {
        $urls = function_exists('hw_feature_promo_urls') ? hw_feature_promo_urls() : [
            'contests' => home_url('/writing-arena/'),
            'quest_board' => home_url('/job-board/'),
        ];
        return [
            [
                'id' => 'explore-arena',
                'title' => __('This week’s Weekly Prompt', 'default'),
                'url' => (string) ($urls['contests'] ?? home_url('/writing-arena/')),
                'excerpt' => __('A warm prompt, a shared hearth, and a chance to be discovered.', 'default'),
                'variant' => 'arena',
                'cta_label' => __('Open Weekly Prompts', 'default'),
                'sponsor_label' => __('Weekly Prompts', 'default'),
            ],
            [
                'id' => 'explore-quest',
                'title' => __('Quest Board is live', 'default'),
                'url' => (string) ($urls['quest_board'] ?? $urls['job_board'] ?? home_url('/job-board/')),
                'excerpt' => __('Answer callings, earn XP, and keep the ember burning.', 'default'),
                'variant' => 'feature',
                'cta_label' => __('Open board', 'default'),
                'sponsor_label' => __('Hearthwrite', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_collections_get_internal_grid_promos')) {
    /**
     * @return array<int,array<string,mixed>>
     */
    function hw_collections_get_internal_grid_promos() {
        $urls = function_exists('hw_feature_promo_urls') ? hw_feature_promo_urls() : [];
        return [
            [
                'id' => 'collections-arena',
                'title' => __('Write with the Weekly Prompt', 'default'),
                'url' => (string) ($urls['contests'] ?? home_url('/writing-arena/')),
                'excerpt' => __('A cozy prompt night — your story belongs on the shelf.', 'default'),
                'variant' => 'arena',
                'cta_label' => __('Open Weekly Prompts', 'default'),
                'sponsor_label' => __('Weekly Prompts', 'default'),
            ],
        ];
    }
}

/**
 * Prefer discovery helper when Explore asks for grid promos.
 */
add_filter('hw_explore_grid_promos', static function ($promos) {
    if (function_exists('hw_discovery_grid_promos')) {
        return hw_discovery_grid_promos('explore');
    }
    return $promos;
}, 20);
