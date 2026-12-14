<?php
/**
 * Hearthwrite Author Dashboard — studio CSS/JS asset enqueues.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   ASSETS
============================================================ */

function hw_author_dashboard_enqueue_assets() {
    if (!hw_author_dashboard_is_studio_page()) {
        return;
    }
    $dash_deps = [];
    $panel = function_exists('hw_author_dashboard_get_active_panel')
        ? hw_author_dashboard_get_active_panel()
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only panel routing query param.
        : (isset($_GET['hw_dashboard']) ? sanitize_key((string) wp_unslash($_GET['hw_dashboard'])) : 'overview');
    $fe = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteFrontendTokens.css';
    if (is_readable($fe)) {
        wp_enqueue_style(
            'kchw-hw-frontend-tokens',
            trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteFrontendTokens.css',
            [],
            (string) filemtime($fe)
        );
        $dash_deps[] = 'kchw-hw-frontend-tokens';
    }
    $css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboard.css';
    $js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteAuthorDashboard.js';
    if (is_readable($css)) {
        wp_enqueue_style(
            'kchw-hw-author-dashboard',
            trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboard.css',
            $dash_deps,
            (string) filemtime($css)
        );
    }
    if (is_readable($js)) {
        wp_enqueue_script(
            'kchw-hw-author-dashboard',
            trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteAuthorDashboard.js',
            [],
            (string) filemtime($js),
            true
        );
    }

    /* Panel-scoped CSS/JS — avoid shipping every studio sheet on every route.
     * Overview and Stories both mount the studio-shelf island. */
    if ($panel === 'overview' && function_exists('hw_frontend_enqueue_island')) {
        hw_frontend_enqueue_island('studio-shelf');
    }
    if ($panel === 'stories') {
        if (function_exists('hw_frontend_enqueue_island')) {
            hw_frontend_enqueue_island('studio-shelf');
        }
        $stories_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardLibrary.css';
        if (is_readable($stories_css)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-stories',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardLibrary.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($stories_css)
            );
        }
    }
    if ($panel === 'community') {
        $path = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardCommunity.css';
        if (is_readable($path)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-community',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardCommunity.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($path)
            );
        }
    }
    if ($panel === 'art') {
        $path = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardArt.css';
        if (is_readable($path)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-art',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardArt.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($path)
            );
        }
    }
    if ($panel === 'settings') {
        $path = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardSettings.css';
        if (is_readable($path)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-settings',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardSettings.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($path)
            );
        }
    }
    if ($panel === 'craft-studies') {
        $prog_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteProgression.css';
        if (is_readable($prog_css)) {
            wp_enqueue_style(
                'kchw-hw-progression',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteProgression.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($prog_css)
            );
        }
        $lds_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteLdsStudies.css';
        if (is_readable($lds_css)) {
            wp_enqueue_style(
                'kchw-hw-lds-studies',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteLdsStudies.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($lds_css)
            );
        }
    }
    if ($panel === 'writing-studio') {
        $studio_act_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteStudioActivities.css';
        if (is_readable($studio_act_css)) {
            wp_enqueue_style(
                'kchw-hw-studio-activities',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteStudioActivities.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($studio_act_css)
            );
        }
    }
    if ($panel === 'monetization') {
        $mono_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardMonetization.css';
        if (is_readable($mono_css)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-mono',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardMonetization.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($mono_css)
            );
        }
        $mono_js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteAuthorDashboardMonetization.js';
        if (is_readable($mono_js)) {
            wp_enqueue_script(
                'kchw-hw-author-dashboard-mono',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteAuthorDashboardMonetization.js',
                [],
                (string) filemtime($mono_js),
                true
            );
        }
    }
    if ($panel === 'chapters') {
        $path = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardChapters.css';
        if (is_readable($path)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-chapters',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardChapters.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($path)
            );
        }
    }
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query param for asset enqueue check.
    $story_manager_react = $panel === 'manage'
        && function_exists('hw_story_manager_react_enabled')
        && hw_story_manager_react_enabled()
        && isset($_GET['story_id'])
        && absint($_GET['story_id']) > 0;
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ($panel === 'manage' && !$story_manager_react) {
        $path = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardManage.css';
        if (is_readable($path)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-manage',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardManage.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($path)
            );
        }
    }
    if (in_array($panel, ['manage', 'chapters'], true)) {
        $trust_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteStoryTrust.css';
        $trust_js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteStoryTrust.js';
        if (is_readable($trust_css)) {
            wp_enqueue_style(
                'hw-story-trust',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteStoryTrust.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($trust_css)
            );
        }
        if (is_readable($trust_js) && !wp_script_is('hw-story-trust', 'enqueued')) {
            wp_enqueue_script(
                'hw-story-trust',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteStoryTrust.js',
                [],
                (string) filemtime($trust_js),
                true
            );
            wp_localize_script('hw-story-trust', 'hwStoryTrust', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce($panel === 'chapters' ? 'hw_ad_chapters' : 'hw_story_nonce'),
            ]);
        }
    }
    if ($panel === 'almanac' || $panel === 'analytics') {
        $almanac_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteStudioAlmanac.css';
        if (is_readable($almanac_css)) {
            wp_enqueue_style(
                'kchw-hw-studio-almanac',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteStudioAlmanac.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($almanac_css)
            );
        }
    }
    if ($panel === 'analytics') {
        $analytics_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardAnalytics.css';
        if (is_readable($analytics_css)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-analytics',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardAnalytics.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($analytics_css)
            );
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_author_dashboard_enqueue_assets', 25);
