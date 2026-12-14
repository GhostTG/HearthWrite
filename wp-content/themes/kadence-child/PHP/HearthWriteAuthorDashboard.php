<?php
/**
 * Hearthwrite Author Dashboard â€” /studio/ shell (V1 layout).
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   ROUTE / PAGE DETECTION
============================================================ */

if (!function_exists('hw_author_dashboard_is_studio_page')) {
    function hw_author_dashboard_is_studio_page() {
        if (is_admin()) {
            return false;
        }
        if (function_exists('hw_collections_is_bleed_page')) {
            /* no-op â€” avoid coupling */
        }
        if (!is_page()) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        if (has_shortcode((string) $post->post_content, 'hearthwrite_author_dashboard')) {
            return true;
        }
        return $post->post_name === 'studio';
    }
}

if (!function_exists('hw_author_dashboard_body_class')) {
    function hw_author_dashboard_body_class($classes) {
        if (hw_author_dashboard_is_studio_page()) {
            $classes[] = 'hw-author-dashboard-page';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_author_dashboard_body_class');

/* ============================================================
   ACCESS CONTROL
============================================================ */

if (!function_exists('hw_author_dashboard_guard')) {
    /**
     * @return true|WP_Error True when access allowed; WP_Error when blocked (redirect handled).
     */
    function hw_author_dashboard_guard() {
        if (!is_user_logged_in()) {
            $login = function_exists('hw_get_page_url_by_path')
                ? hw_get_page_url_by_path('login', '/login/')
                : wp_login_url(hw_author_dashboard_current_url());
            wp_safe_redirect($login);
            exit;
        }
        if (!function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            $onboarding = function_exists('hw_get_page_url_by_path')
                ? hw_get_page_url_by_path('creator-onboarding', '/creator-onboarding/')
                : home_url('/creator-onboarding/');
            wp_safe_redirect($onboarding);
            exit;
        }
        return true;
    }
}

if (!function_exists('hw_author_dashboard_current_url')) {
    function hw_author_dashboard_current_url() {
        $request = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '/studio/';
        return home_url($request);
    }
}

add_action('template_redirect', static function () {
    if (!hw_author_dashboard_is_studio_page()) {
        return;
    }
    hw_author_dashboard_guard();
}, 5);


require_once __DIR__ . '/HearthWriteAuthorDashboardData.php';
require_once __DIR__ . '/HearthWriteAuthorDashboardActionData.php';

$hw_dash_overview_data = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardOverviewData.php';
if (is_readable($hw_dash_overview_data)) {
    require_once $hw_dash_overview_data;
}

$hw_dash_overview_extended = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardOverviewExtended.php';
if (is_readable($hw_dash_overview_extended)) {
    require_once $hw_dash_overview_extended;
}

$hw_dash_reliability = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardReliability.php';
if (is_readable($hw_dash_reliability)) {
    require_once $hw_dash_reliability;
}

$hw_dash_stories_cover = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardStoriesCover.php';
if (is_readable($hw_dash_stories_cover)) {
    require_once $hw_dash_stories_cover;
}

$hw_dash_stories_data = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardStoriesData.php';
if (is_readable($hw_dash_stories_data)) {
    require_once $hw_dash_stories_data;
}

$hw_dash_stories_render = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardStoriesRender.php';
if (is_readable($hw_dash_stories_render)) {
    require_once $hw_dash_stories_render;
}

$hw_dash_analytics_data = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardAnalyticsData.php';
if (is_readable($hw_dash_analytics_data)) {
    require_once $hw_dash_analytics_data;
}

$hw_dash_audience_data = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardAudienceData.php';
if (is_readable($hw_dash_audience_data)) {
    require_once $hw_dash_audience_data;
}

$hw_dash_analytics_render = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardAnalyticsRender.php';
if (is_readable($hw_dash_analytics_render)) {
    require_once $hw_dash_analytics_render;
}

$hw_studio_almanac = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteStudioAlmanac.php';
if (is_readable($hw_studio_almanac)) {
    require_once $hw_studio_almanac;
}

$hw_dash_audience_render = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardAudienceRender.php';
if (is_readable($hw_dash_audience_render)) {
    require_once $hw_dash_audience_render;
}

$hw_dash_create_story = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardCreateStory.php';
if (is_readable($hw_dash_create_story)) {
    require_once $hw_dash_create_story;
}

$hw_dash_chapters = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardChapters.php';
if (is_readable($hw_dash_chapters)) {
    require_once $hw_dash_chapters;
}

$hw_story_manager = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteStoryManager.php';
if (is_readable($hw_story_manager)) {
    require_once $hw_story_manager;
}

$hw_dash_manage = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardManage.php';
if (is_readable($hw_dash_manage)) {
    require_once $hw_dash_manage;
}

$hw_dash_demo = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardDemoSeed.php';
if (is_readable($hw_dash_demo)) {
    require_once $hw_dash_demo;
}

$hw_dash_milestones = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorMilestones.php';
if (is_readable($hw_dash_milestones)) {
    require_once $hw_dash_milestones;
}

$hw_dash_community = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardCommunity.php';
if (is_readable($hw_dash_community)) {
    require_once $hw_dash_community;
}

$hw_dash_art = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardArt.php';
if (is_readable($hw_dash_art)) {
    require_once $hw_dash_art;
}

$hw_dash_settings = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardSettings.php';
if (is_readable($hw_dash_settings)) {
    require_once $hw_dash_settings;
}

$hw_dash_mono = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardMonetization.php';
if (is_readable($hw_dash_mono)) {
    require_once $hw_dash_mono;
}


require_once __DIR__ . '/HearthWriteAuthorDashboardPanels.php';
require_once __DIR__ . '/HearthWriteAuthorDashboardAssets.php';
require_once __DIR__ . '/HearthWriteAuthorDashboardShellRender.php';

$hw_dash_overview_panels = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteStudioOverviewPanels.php';
if (is_readable($hw_dash_overview_panels)) {
    require_once $hw_dash_overview_panels;
}

$hw_dash_top_stories = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteStudioTopStories.php';
if (is_readable($hw_dash_top_stories)) {
    require_once $hw_dash_top_stories;
}

$hw_dash_overview_render = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardOverviewRender.php';
if (is_readable($hw_dash_overview_render)) {
    require_once $hw_dash_overview_render;
}

if (!function_exists('hw_author_dashboard_shortcode')) {
    function hw_author_dashboard_shortcode($atts = []) {
        $atts = shortcode_atts(['panel' => ''], (array) $atts, 'hearthwrite_author_dashboard');
        $was_rendering = !empty($GLOBALS['hw_author_dashboard_rendering']);
        $GLOBALS['hw_author_dashboard_rendering'] = true;
        try {
            return hw_author_dashboard_render($atts['panel'] !== '' ? $atts['panel'] : null);
        } finally {
            $GLOBALS['hw_author_dashboard_rendering'] = $was_rendering;
        }
    }
}

add_shortcode('hearthwrite_author_dashboard', 'hw_author_dashboard_shortcode');

if (!function_exists('hw_author_dashboard_stories_shortcode')) {
    function hw_author_dashboard_stories_shortcode() {
        $was_rendering = !empty($GLOBALS['hw_author_dashboard_rendering']);
        $GLOBALS['hw_author_dashboard_rendering'] = true;
        try {
            return hw_author_dashboard_render('stories');
        } finally {
            $GLOBALS['hw_author_dashboard_rendering'] = $was_rendering;
        }
    }
}

add_shortcode('hearthwrite_author_dashboard_stories', 'hw_author_dashboard_stories_shortcode');

/**
 * Ensure /studio/ exists (published page with dashboard shortcode).
 */
if (!function_exists('hw_author_dashboard_ensure_studio_page')) {
    function hw_author_dashboard_ensure_studio_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }

        $stored_id = (int) get_option('hw_studio_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_type === 'page' && $stored->post_status === 'publish') {
                return;
            }
        }

        $existing = get_page_by_path('studio', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_status' => 'publish',
                ]);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_author_dashboard')) {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_content' => '[hearthwrite_author_dashboard]',
                ]);
            }
            update_option('hw_studio_page_id', $existing->ID);
            return;
        }

        $page_id = wp_insert_post([
            'post_title' => 'Writing Studio',
            'post_name' => 'studio',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_author_dashboard]',
        ], true);

        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_studio_page_id', (int) $page_id);
            flush_rewrite_rules(false);
        }
    }
}
add_action('init', 'hw_author_dashboard_ensure_studio_page', 12);

add_filter('the_content', static function ($content) {
    // Nested the_content (e.g. Almanac embedding a guide) must not re-inject Studio.
    if (!empty($GLOBALS['hw_author_dashboard_rendering'])) {
        return $content;
    }
    if (!function_exists('hw_author_dashboard_is_studio_page') || !hw_author_dashboard_is_studio_page()) {
        return $content;
    }
    if (has_shortcode((string) $content, 'hearthwrite_author_dashboard')) {
        return $content;
    }
    return do_shortcode('[hearthwrite_author_dashboard]');
}, 8);
