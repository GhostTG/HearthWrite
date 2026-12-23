<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_enqueue_assets')) {
    function hw_profile_enqueue_assets(): void {
        if (is_admin() || !hw_profile_is_page()) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteProfile.css';
        $js = trailingslashit($dir) . 'JS/HearthWriteProfile.js';
        $deps = ['kchw-hw-frontend-tokens'];
        if (!wp_style_is('kchw-hw-frontend-tokens', 'registered') && !wp_style_is('kchw-hw-frontend-tokens', 'enqueued')) {
            $fe = trailingslashit($dir) . 'CSS/HearthWriteFrontendTokens.css';
            if (is_readable($fe)) {
                wp_enqueue_style(
                    'kchw-hw-frontend-tokens',
                    trailingslashit($uri) . 'CSS/HearthWriteFrontendTokens.css',
                    wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')
                        ? ['kchw-hw-design-tokens']
                        : [],
                    (string) filemtime($fe)
                );
            } else {
                $deps = wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')
                    ? ['kchw-hw-design-tokens']
                    : [];
            }
        }
        $uid = get_current_user_id();
        if ($uid <= 0 && isset($_GET['user'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $uid = absint(wp_unslash($_GET['user'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (function_exists('hw_progression_visual_v2_enabled') && hw_progression_visual_v2_enabled($uid)) {
            $prog_css = trailingslashit($dir) . 'CSS/HearthWriteProgression.css';
            if (is_readable($prog_css)) {
                wp_enqueue_style(
                    'hw-progression',
                    trailingslashit($uri) . 'CSS/HearthWriteProgression.css',
                    $deps,
                    (string) filemtime($prog_css)
                );
                $deps[] = 'hw-progression';
            }
        }
        if (function_exists('hw_embers_enabled') && hw_embers_enabled()) {
            $emb_css = trailingslashit($dir) . 'CSS/HearthWriteEmbers.css';
            if (is_readable($emb_css)) {
                wp_enqueue_style(
                    'hw-embers',
                    trailingslashit($uri) . 'CSS/HearthWriteEmbers.css',
                    $deps,
                    (string) filemtime($emb_css)
                );
                $deps[] = 'hw-embers';
            }
        }
        if (function_exists('hw_notifications_enqueue_card_styles')) {
            hw_notifications_enqueue_card_styles();
            $deps[] = 'hw-notifications';
        }
        $shell_css = trailingslashit($dir) . 'CSS/HearthWriteProfile-page-shell.css';
        if (is_readable($shell_css)) {
            wp_enqueue_style(
                'hw-profile-shell',
                trailingslashit($uri) . 'CSS/HearthWriteProfile-page-shell.css',
                $deps,
                (string) filemtime($shell_css)
            );
            $deps[] = 'hw-profile-shell';
        }
        if (is_readable($css)) {
            wp_enqueue_style(
                'hw-profile',
                trailingslashit($uri) . 'CSS/HearthWriteProfile.css',
                $deps,
                (string) filemtime($css)
            );
        }
        $clay_css = trailingslashit($dir) . 'CSS/HearthWriteProfileClay.css';
        if (is_readable($clay_css)) {
            wp_enqueue_style(
                'hw-profile-clay',
                trailingslashit($uri) . 'CSS/HearthWriteProfileClay.css',
                ['hw-profile'],
                (string) filemtime($clay_css)
            );
        }
        $arch_css = trailingslashit($dir) . 'assets/cosmetics/archetypes.css';
        if (is_readable($arch_css)) {
            wp_enqueue_style(
                'hw-profile-cosmetics-archetypes',
                trailingslashit($uri) . 'assets/cosmetics/archetypes.css',
                ['hw-profile-clay'],
                'v3-' . (string) filemtime($arch_css)
            );
        }
        $cos_prof_css = trailingslashit($dir) . 'CSS/HearthWriteCosmeticsProfile.css';
        if (is_readable($cos_prof_css)) {
            wp_enqueue_style(
                'hw-profile-cosmetics-v3',
                trailingslashit($uri) . 'CSS/HearthWriteCosmeticsProfile.css',
                ['hw-profile-clay', 'hw-profile-cosmetics-archetypes'],
                'v3-' . (string) filemtime($cos_prof_css)
            );
        }
        if (is_readable($js)) {
            wp_enqueue_script(
                'hw-profile',
                trailingslashit($uri) . 'JS/HearthWriteProfile.js',
                [],
                (string) filemtime($js),
                true
            );
        }
        $social_js = trailingslashit($dir) . 'JS/HearthWriteSocial.js';
        if (is_readable($social_js) && !wp_script_is('hearthwrite-social', 'enqueued')) {
            wp_enqueue_script(
                'hearthwrite-social',
                trailingslashit($uri) . 'JS/HearthWriteSocial.js',
                [],
                (string) filemtime($social_js),
                true
            );
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_profile_enqueue_assets', 45);
