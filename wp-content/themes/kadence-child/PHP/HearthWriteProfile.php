<?php
/**
 * HearthWrite dual-track RPG profile — /profile/ · [hearthwrite_profile]
 * Sitewide URL/avatar/title helpers: HearthWriteProfileHelpers.php
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteProfileCommunity.php';
require_once __DIR__ . '/HearthWriteProfileProgression.php';
require_once __DIR__ . '/HearthWriteProfileActivity.php';

require_once __DIR__ . '/HearthWriteProfileAssets.php';

add_filter('body_class', static function ($classes) {
    if (hw_profile_is_page()) {
        $classes[] = 'hw-profile-page';
        $classes[] = 'hw-hide-entry-title';
        $uid = get_current_user_id();
        if ($uid <= 0 && isset($_GET['user'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $uid = absint(wp_unslash($_GET['user'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (function_exists('hw_progression_visual_v2_enabled') && hw_progression_visual_v2_enabled($uid)) {
            $classes[] = 'hw-progression-v2';
        }
    }
    return $classes;
});

// Register RPG profile shortcode (canonical; Community no longer registers hearthwrite_profile).
add_action('init', static function () {
    add_shortcode('hearthwrite_profile', 'hw_profile_rpg_shortcode');
}, 20);
