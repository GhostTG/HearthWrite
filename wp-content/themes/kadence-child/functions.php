<?php
if (!defined('ABSPATH')) exit;

/**
 * HearthWrite PHP: choose ONE loader (WPCode snippets OR child-theme PHP), never both for the same functions.
 *
 * Steady-state (recommended): define in wp-config.php:
 *   define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', true);
 * then deactivate WPCode snippets that paste duplicate HearthWrite PHP.
 *
 * Default `false` = allow WPCode to own overlapping symbols; fallbacks below still load
 * missing modules from kadence-child/PHP/ when WPCode is absent or eval failed.
 *
 * Canonical order when flag is true:
 *   Icons → Core → Ratings → Discussion → Story Hero → Tracking → Metrics
 * Always from child: Global Nav. Author Dashboard, Settings hub, RPG
 * profile, Arena/Job Board hub UI, progression medals, story/chapter HTML,
 * and first-class social v2 are lazy-loaded (see kchw_hw_load_* /
 * hw_*_load_render in this file).
 *
 * See docs/backend-platform.md
 */
if (!defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP')) {
    define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', false);
}

/**
 * Require a PHP module from kadence-child/PHP/ once.
 */
function kchw_hw_require_child_php(string $basename): bool {
    $basename = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $basename), DIRECTORY_SEPARATOR);
    $path = trailingslashit(get_stylesheet_directory()) . 'PHP' . DIRECTORY_SEPARATOR . $basename;
    if (!is_readable($path)) {
        return false;
    }
    require_once $path;
    return true;
}

/**
 * Canonical child-theme module list (order matters).
 *
 * @return list<array{file:string,guard:string}>
 */
function kchw_hw_canonical_php_modules(): array {
    return [
        // First, and outside the WPCode-guarded chain below: hw_log() is called
        // from CoreFoundation, Tracking1, and the monetization modules, each of
        // which has a load path that does not go through CoreSystems. A missing
        // logger must not be able to fatal a request.
        ['file' => 'HearthWriteObservability.php', 'guard' => 'hw_log'],
        ['file' => 'HearthWriteHelpers.php', 'guard' => 'hw_score_to_stored'],
        ['file' => 'HearthWriteIconsPack.php', 'guard' => 'hw_icon'],
        ['file' => 'HearthWriteCoreSystems.php', 'guard' => 'hw_table_name'],
        ['file' => 'HearthWriteRatings.php', 'guard' => 'hw_recalculate_story_ratings'],
        ['file' => 'HearthWriteChapterDiscussion.php', 'guard' => 'hw_ajax_get_chapter_comments'],
        ['file' => 'HearthWriteStoryStructure.php', 'guard' => 'hw_story_get_volumes'],
        ['file' => 'HearthWriteStoryHeroShortcode.php', 'guard' => 'hw_story_hero_shortcode'],
        ['file' => 'HearthWriteTracking1.php', 'guard' => 'hw_ajax_track_chapter_open'],
        ['file' => 'HearthWriteMetricsEngine.php', 'guard' => 'hw_calculate_story_metrics'],
        ['file' => 'HearthWriteStatsTaxonomy.php', 'guard' => 'hw_stats_public_summary'],
    ];
}

if (KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP && !defined('KCHW_HEARTHWRITE_PHP_BOOTSTRAPPED')) {
    define('KCHW_HEARTHWRITE_PHP_BOOTSTRAPPED', true);
    foreach (kchw_hw_canonical_php_modules() as $mod) {
        if (!function_exists($mod['guard'])) {
            kchw_hw_require_child_php($mod['file']);
        }
    }
}

// Chapter discussion tables + AJAX (comments, votes, emoji). No hero/icons — safe when WPCode owns Core.
if (!function_exists('hw_ajax_set_chapter_emoji_reaction')) {
    kchw_hw_require_child_php('HearthWriteChapterDiscussion.php');
}

/**
 * Chapter reader + story hero PHP from child theme when WPCode #433 is off or failed.
 * WPCode "everywhere" merges all PHP snippets into one eval(); the 148KB hero snippet often
 * fails silently — draft #433 and load here (tools/hw-wpcode-disable-433-enable-child.php).
 */
if (!function_exists('kchw_hw_bootstrap_hearthwrite_hero_php')) {
    function kchw_hw_bootstrap_hearthwrite_hero_php() {
        if (defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP) {
            return;
        }
        if (function_exists('hw_story_hero_shortcode') && function_exists('hw_chapter_word_count')) {
            return;
        }
        $hero_php = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteStoryHeroShortcode.php';
        $structure_php = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteStoryStructure.php';
        if (!function_exists('hw_story_get_volumes') && is_readable($structure_php)) {
            require_once $structure_php;
        }
        if (is_readable($hero_php)) {
            require_once $hero_php;
        }
    }
}
add_action('plugins_loaded', 'kchw_hw_bootstrap_hearthwrite_hero_php', 6);
add_action('after_setup_theme', 'kchw_hw_bootstrap_hearthwrite_hero_php', 1);

/**
 * Core Systems (homepage shortcode, tables, AJAX) from child when WPCode #432 is draft or eval fails.
 */
if (!function_exists('kchw_hw_bootstrap_hearthwrite_core_php')) {
    function kchw_hw_bootstrap_hearthwrite_core_php() {
        $dir = trailingslashit(get_stylesheet_directory()) . 'PHP' . DIRECTORY_SEPARATOR;

        // Ahead of both early returns. WPCode may define hw_table_name, which
        // skips CoreSystems entirely, but the child's Tracking1 and
        // monetization modules still load and still call hw_log().
        if (!function_exists('hw_log')) {
            $observability = $dir . 'HearthWriteObservability.php';
            if (is_readable($observability)) {
                require_once $observability;
            }
        }

        if (defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP) {
            return;
        }
        if (function_exists('hw_table_name')) {
            return;
        }
        $icons = $dir . 'HearthWriteIconsPack.php';
        $core = $dir . 'HearthWriteCoreSystems.php';
        if (!function_exists('hw_icon') && is_readable($icons)) {
            require_once $icons;
        }
        if (!function_exists('hw_table_name') && is_readable($core)) {
            require_once $core;
        }
        $ratings = $dir . 'HearthWriteRatings.php';
        if (!function_exists('hw_recalculate_story_ratings') && is_readable($ratings)) {
            require_once $ratings;
        }
    }
}
add_action('plugins_loaded', 'kchw_hw_bootstrap_hearthwrite_core_php', 5);
add_action('after_setup_theme', 'kchw_hw_bootstrap_hearthwrite_core_php', 0);

/**
 * Chapter tracking (opens, milestones, state) from child when WPCode tracking snippet is absent.
 */
if (!function_exists('kchw_hw_bootstrap_hearthwrite_tracking_php')) {
    function kchw_hw_bootstrap_hearthwrite_tracking_php() {
        if (function_exists('hw_ajax_track_chapter_open')) {
            return;
        }
        $tracking = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteTracking1.php';
        if (is_readable($tracking)) {
            require_once $tracking;
        }
    }
}
add_action('plugins_loaded', 'kchw_hw_bootstrap_hearthwrite_tracking_php', 7);
add_action('after_setup_theme', 'kchw_hw_bootstrap_hearthwrite_tracking_php', 2);

// Stats presentation helpers (safe always — read-only meta).
if (!function_exists('hw_stats_public_summary')) {
    kchw_hw_require_child_php('HearthWriteStatsTaxonomy.php');
}

// Reader library shortcode + continue REST.
if (!function_exists('hw_library_shortcode')) {
    kchw_hw_require_child_php('HearthWriteLibrary.php');
}
if (!function_exists('hw_library_react_enabled')) {
    kchw_hw_require_child_php('HearthWriteLibraryReact.php');
}

// In-app notifications (+ optional chapter email).
if (!function_exists('hw_notifications_install')) {
    kchw_hw_require_child_php('HearthWriteNotifications.php');
}

// Member social graph + direct messages.
if (!function_exists('hw_social_graph_install')) {
    kchw_hw_require_child_php('HearthWriteSocialGraph.php');
}
if (!function_exists('hw_messages_install')) {
    kchw_hw_require_child_php('HearthWriteMessages.php');
}

// Support-link scaffold (no payment processor).
if (!function_exists('hw_story_support_url')) {
    kchw_hw_require_child_php('HearthWriteMonetizationScaffold.php');
}
if (!function_exists('hw_monetization_install_tables')) {
    kchw_hw_require_child_php('HearthWriteMonetizationLedger.php');
}
if (!function_exists('hw_monetization_fee_bps_ads')) {
    kchw_hw_require_child_php('HearthWriteMonetizationFees.php');
}
// After the ledger: the receiver uses hw_monetization_table().
if (!function_exists('hw_payment_webhook_verify')) {
    kchw_hw_require_child_php('HearthWritePaymentWebhooks.php');
}
// Stripe Checkout / Connect / webhook fulfillment (always loaded with monetization).
if (!function_exists('hw_stripe_api_request')) {
    kchw_hw_require_child_php('HearthWriteStripeCheckout.php');
}
if (!function_exists('hw_external_ad_units')) {
    kchw_hw_require_child_php('HearthWriteExternalAds.php');
}
if (!function_exists('hw_story_ads_mock_allowed')) {
    kchw_hw_require_child_php('HearthWriteStoryAdsMock.php');
}
if (!function_exists('hw_reader_ads_mock_allowed')) {
    kchw_hw_require_child_php('HearthWriteReaderAdsMock.php');
}
if (!function_exists('hw_reader_prefs_get')) {
    kchw_hw_require_child_php('HearthWriteReaderPrefs.php');
}
if (!function_exists('hw_structured_data_print')) {
    kchw_hw_require_child_php('HearthWriteStructuredData.php');
}
if (!function_exists('hw_launch_pages_ensure')) {
    kchw_hw_require_child_php('HearthWriteLaunchPages.php');
}

// Story + genre communities (legacy boards). First-class social v2 is lazy below.
if (!function_exists('hw_community_install')) {
    kchw_hw_require_child_php('HearthWriteCommunity.php');
    kchw_hw_require_child_php('HearthWriteCommunityReputation.php');
    kchw_hw_require_child_php('HearthWriteCommunityAjax.php');
}

if (!function_exists('hw_story_art_install')) {
    kchw_hw_require_child_php('HearthWriteStoryArt.php');
}

if (!function_exists('hw_moderation_install')) {
    kchw_hw_require_child_php('HearthWriteModeration.php');
}

// React island flags + shells — needed to skip PHP CSS on social hubs.
if (!function_exists('hw_communities_react_enabled')) {
    kchw_hw_require_child_php('HearthWriteSocialReact.php');
}

// Platform suggestions board (/suggestions/).
if (!function_exists('hw_suggestions_shortcode')) {
    kchw_hw_require_child_php('HearthWriteSuggestions.php');
}

// Dual-track RPG progression + profile (after Community so shortcode can take over).
if (!function_exists('hw_progression_install')) {
    kchw_hw_require_child_php('HearthWriteProgression.php');
}
if (!function_exists('hw_reader_tier_from_xp')) {
    kchw_hw_require_child_php('HearthWriteReaderMilestones.php');
}
if (!function_exists('hw_author_tier_from_xp')) {
    kchw_hw_require_child_php('HearthWriteAuthorMilestones.php');
}
if (!function_exists('hw_progression_render_icon')) {
    kchw_hw_require_child_php('HearthWriteProgressionIcons.php');
}
if (!function_exists('hw_ui_theme_catalog')) {
    kchw_hw_require_child_php('HearthWriteUiTheme.php');
}
if (!function_exists('hw_cosmetic_packs_catalog')) {
    kchw_hw_require_child_php('HearthWriteCosmeticPacks.php');
}
if (!function_exists('hw_account_email_is_verified')) {
    kchw_hw_require_child_php('HearthWriteAccountSafety.php');
}
if (!function_exists('hw_profile_url_for_user')) {
    kchw_hw_require_child_php('HearthWriteProfileHelpers.php');
}
// Settings hub + RPG profile page modules: lazy-loaded below (studio pattern).

// Dual wallet: Wisps (soft) then Embers (hard) + Jobs escrow aliases.
if (!function_exists('hw_wisps_balance')) {
    kchw_hw_require_child_php('HearthWriteWisps.php');
}
if (!function_exists('hw_hearthcoin_balance')) {
    kchw_hw_require_child_php('HearthWriteHearthCoin.php');
}
if (!function_exists('hw_embers_balance')) {
    kchw_hw_require_child_php('HearthWriteEmbers.php');
}
if (!function_exists('hw_marketplace_install_tables')) {
    kchw_hw_require_child_php('HearthWriteMarketplace.php');
}
if (!function_exists('hw_cosmetics_install')) {
    kchw_hw_require_child_php('HearthWriteCosmetics.php');
}
if (!function_exists('hw_cosmetics_earn_evaluate')) {
    kchw_hw_require_child_php('HearthWriteCosmeticsEarn.php');
}
if (!function_exists('hw_cosmetics_shortcode')) {
    kchw_hw_require_child_php('HearthWriteCosmeticsRender.php');
}
if (!function_exists('hw_cosmetics_ajax_require')) {
    kchw_hw_require_child_php('HearthWriteCosmeticsAjax.php');
}
if (!function_exists('hw_ad_campaign_placements')) {
    kchw_hw_require_child_php('HearthWriteAdCampaigns.php');
}
if (!function_exists('hw_calling_standing_get')) {
    kchw_hw_require_child_php('HearthWriteCallingStanding.php');
}
if (!function_exists('hw_calling_store_install_tables')) {
    kchw_hw_require_child_php('HearthWriteCallingStore.php');
}

// Quest Board / Callings (Phase 1 platform callings — after Progression for XP).
// Hub UI is lazy inside HearthWriteQuestBoard.php; quarantine + settle hooks stay always-loaded.
if (!function_exists('hw_quest_board_url')) {
    kchw_hw_require_child_php('HearthWriteQuestBoard.php');
}

// Weekly Prompts (after Progression for XP/badge grants).
// Hub UI / AJAX / admin are lazy inside HearthWriteArena.php; Data + Progress stay always-loaded.
if (!function_exists('hw_arena_install_tables')) {
    kchw_hw_require_child_php('HearthWriteArena.php');
}

// Rankings helpers + /rankings/ → Collections redirect (board HTML not auto-loaded).
if (!function_exists('hw_rankings_shortcode')) {
    kchw_hw_require_child_php('HearthWriteRankings.php');
}

// Discovery SEO document titles (Rankings / Explore / Communities / Collections).
if (!function_exists('hw_seo_title_parts_filter')) {
    kchw_hw_require_child_php('HearthWriteSeoTitles.php');
}

// Sitewide feature discovery strip + contextual empty-state promos.
if (!function_exists('hw_feature_promo_render_strip')) {
    kchw_hw_require_child_php('HearthWriteFeaturePromo.php');
}

/**
 * Sitewide global navigation (always from child theme — independent of WPCode Core toggle).
 */
if (!function_exists('hw_render_global_nav')) {
    $kchw_global_nav = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteGlobalNav.php';
    if (is_readable($kchw_global_nav)) {
        require_once $kchw_global_nav;
    }
}

if (!function_exists('hw_frontend_enqueue_island')) {
    kchw_hw_require_child_php('HearthWriteFrontendAssets.php');
}

if (!function_exists('hw_story_get_volumes')) {
    kchw_hw_require_child_php('HearthWriteStoryStructure.php');
}

/**
 * Author Dashboard shell (/studio/) — lazy-loaded (not parsed on every front request).
 *
 * Low-data visual mode: seeded dummy metrics for admin authors only (never written to DB).
 * Override in wp-config.php: define('HW_AUTHOR_DASHBOARD_LOW_DATA_MODE', true|false);
 */
if (!defined('HW_AUTHOR_DASHBOARD_LOW_DATA_MODE')) {
    define('HW_AUTHOR_DASHBOARD_LOW_DATA_MODE', defined('WP_DEBUG') && WP_DEBUG);
}

if (!function_exists('kchw_hw_load_author_dashboard')) {
    function kchw_hw_load_author_dashboard() {
        static $loaded = false;
        if ($loaded || function_exists('hw_author_dashboard_shortcode')) {
            $loaded = true;
            return;
        }
        $path = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboard.php';
        if (is_readable($path)) {
            require_once $path;
        }
        if (function_exists('hw_progression_load_render')) {
            hw_progression_load_render();
        }
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_author_dashboard_ajax_should_load')) {
    function kchw_hw_author_dashboard_ajax_should_load($action) {
        $action = (string) $action;
        if ($action === '') {
            return false;
        }
        foreach (['hw_ad_', 'hw_cs_', 'hw_import_', 'hw_story_manager_'] as $prefix) {
            if (str_starts_with($action, $prefix)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('kchw_hw_author_dashboard_request_is_studio')) {
    function kchw_hw_author_dashboard_request_is_studio() {
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
        if ($path === '') {
            return false;
        }
        $path = '/' . trim($path, '/') . '/';
        return (bool) preg_match('#/studio/#i', $path);
    }
}

$kchw_ad_action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
if ($kchw_ad_action === '') {
    $kchw_ad_action = isset($_POST['action']) ? (string) $_POST['action'] : (isset($_GET['action']) ? (string) $_GET['action'] : '');
}
$kchw_ad_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
    || (defined('DOING_AJAX') && DOING_AJAX)
    || (isset($_SERVER['REQUEST_URI']) && str_contains((string) $_SERVER['REQUEST_URI'], 'admin-ajax.php'));
if (
    ($kchw_ad_ajax && kchw_hw_author_dashboard_ajax_should_load($kchw_ad_action))
    || kchw_hw_author_dashboard_request_is_studio()
) {
    kchw_hw_load_author_dashboard();
}

add_action('init', static function () {
    if (function_exists('hw_author_dashboard_shortcode')) {
        return;
    }
    $action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
    $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (defined('DOING_AJAX') && DOING_AJAX)
        || (isset($_SERVER['REQUEST_URI']) && str_contains((string) $_SERVER['REQUEST_URI'], 'admin-ajax.php'));
    if ($is_ajax && kchw_hw_author_dashboard_ajax_should_load($action)) {
        kchw_hw_load_author_dashboard();
    }
}, 0);

add_action('rest_api_init', static function () {
    $route = '';
    if (isset($GLOBALS['wp']) && is_object($GLOBALS['wp']) && isset($GLOBALS['wp']->query_vars['rest_route'])) {
        $route = (string) $GLOBALS['wp']->query_vars['rest_route'];
    }
    if ($route === '' && isset($_SERVER['REQUEST_URI'])) {
        $route = (string) wp_unslash($_SERVER['REQUEST_URI']);
    }
    if ($route !== '' && str_contains($route, '/hearthwrite/v1/analytics')) {
        kchw_hw_load_author_dashboard();
    }
}, 1);

add_action('wp', static function () {
    if (function_exists('hw_author_dashboard_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    $content = (string) $post->post_content;
    if (
        $post->post_name === 'studio'
        || has_shortcode($content, 'hearthwrite_author_dashboard')
        || has_shortcode($content, 'hearthwrite_author_dashboard_stories')
    ) {
        kchw_hw_load_author_dashboard();
    }
}, 1);

if (!function_exists('kchw_hw_request_path_has_segment')) {
    function kchw_hw_request_path_has_segment($segment) {
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
        if ($path === '') {
            return false;
        }
        $path = '/' . trim($path, '/') . '/';
        $segment = trim((string) $segment, '/');
        if ($segment === '') {
            return false;
        }
        return (bool) preg_match('#/' . preg_quote($segment, '#') . '/#i', $path);
    }
}

/**
 * First-class social v2 (communities/posts/feed REST + write AJAX).
 * Not parsed on Home / Explore / story boards. Flags stay in SocialReact.
 */
if (!function_exists('kchw_hw_load_social_v2')) {
    function kchw_hw_load_social_v2() {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        if (!function_exists('hw_social_v2_install')) {
            kchw_hw_require_child_php('HearthWriteSocialCore.php');
        }
        if (!function_exists('hw_social_post_create')) {
            kchw_hw_require_child_php('HearthWriteSocialPosts.php');
        }
        if (!function_exists('hw_social_ajax_require_login')) {
            kchw_hw_require_child_php('HearthWriteSocialApi.php');
        }
        // SocialCore installs itself on require; this is the fallback when the
        // module was already loaded before Schema existed on this request.
        if (did_action('init') && function_exists('hw_schema_run_installer_now')) {
            hw_schema_run_installer_now('hw_social_v2_install');
        }
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_social_v2_ajax_should_load')) {
    function kchw_hw_social_v2_ajax_should_load($action) {
        $action = (string) $action;
        if ($action === '' || str_starts_with($action, 'hw_social_follow')) {
            return false;
        }
        return str_starts_with($action, 'hw_social_');
    }
}

if (!function_exists('kchw_hw_social_v2_request_needs_load')) {
    function kchw_hw_social_v2_request_needs_load() {
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        if ($uri !== '' && str_contains($uri, '/hw/v1/social')) {
            return true;
        }
        $space = isset($_GET['hw_space']) ? sanitize_key((string) wp_unslash($_GET['hw_space'])) : '';
        $space_id = isset($_GET['hw_space_id']) ? absint($_GET['hw_space_id']) : 0;
        if (in_array($space, ['story', 'genre'], true) && $space_id > 0) {
            return false;
        }
        return kchw_hw_request_path_has_segment('communities')
            || kchw_hw_request_path_has_segment('social');
    }
}

if (
    ($kchw_ad_ajax && kchw_hw_social_v2_ajax_should_load($kchw_ad_action))
    || kchw_hw_social_v2_request_needs_load()
) {
    kchw_hw_load_social_v2();
}

add_action('init', static function () {
    if (function_exists('hw_social_ajax_require_login')) {
        return;
    }
    $action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
    $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (defined('DOING_AJAX') && DOING_AJAX)
        || (isset($_SERVER['REQUEST_URI']) && str_contains((string) $_SERVER['REQUEST_URI'], 'admin-ajax.php'));
    if ($is_ajax && kchw_hw_social_v2_ajax_should_load($action)) {
        kchw_hw_load_social_v2();
    }
}, 0);

add_action('rest_api_init', static function () {
    if (function_exists('hw_social_ajax_require_login')) {
        return;
    }
    $route = '';
    if (isset($GLOBALS['wp']) && is_object($GLOBALS['wp']) && isset($GLOBALS['wp']->query_vars['rest_route'])) {
        $route = (string) $GLOBALS['wp']->query_vars['rest_route'];
    }
    if ($route === '' && isset($_SERVER['REQUEST_URI'])) {
        $route = (string) wp_unslash($_SERVER['REQUEST_URI']);
    }
    if ($route !== '' && str_contains($route, '/hw/v1/social')) {
        kchw_hw_load_social_v2();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_social_ajax_require_login')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    $space = isset($_GET['hw_space']) ? sanitize_key((string) wp_unslash($_GET['hw_space'])) : '';
    $space_id = isset($_GET['hw_space_id']) ? absint($_GET['hw_space_id']) : 0;
    if (in_array($space, ['story', 'genre'], true) && $space_id > 0) {
        return;
    }
    $content = (string) $post->post_content;
    if (
        $post->post_name === 'communities'
        || $post->post_name === 'social'
        || has_shortcode($content, 'hearthwrite_communities')
        || has_shortcode($content, 'hearthwrite_feed')
    ) {
        kchw_hw_load_social_v2();
    }
}, 1);

/**
 * Settings hub (/settings/) — lazy-loaded. Sitewide status/privacy/orphan
 * helpers stay in HearthWriteAccountSafety.php.
 */
if (!function_exists('kchw_hw_load_settings')) {
    function kchw_hw_load_settings() {
        static $loaded = false;
        if ($loaded || function_exists('hw_settings_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWriteSettings.php');
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_settings_ajax_should_load')) {
    function kchw_hw_settings_ajax_should_load($action) {
        $action = (string) $action;
        return $action !== '' && str_starts_with($action, 'hw_settings_');
    }
}

if (
    ($kchw_ad_ajax && kchw_hw_settings_ajax_should_load($kchw_ad_action))
    || kchw_hw_request_path_has_segment('settings')
) {
    kchw_hw_load_settings();
}

add_action('init', static function () {
    if (function_exists('hw_settings_shortcode')) {
        return;
    }
    $action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
    $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (defined('DOING_AJAX') && DOING_AJAX)
        || (isset($_SERVER['REQUEST_URI']) && str_contains((string) $_SERVER['REQUEST_URI'], 'admin-ajax.php'));
    if ($is_ajax && kchw_hw_settings_ajax_should_load($action)) {
        kchw_hw_load_settings();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_settings_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    if ($post->post_name === 'settings' || has_shortcode((string) $post->post_content, 'hearthwrite_settings')) {
        kchw_hw_load_settings();
    }
}, 1);

/**
 * Auth gate (/login/ + /register/) — lazy-loaded. P-AUTH.
 */
if (!function_exists('kchw_hw_load_auth')) {
    function kchw_hw_load_auth() {
        static $loaded = false;
        if ($loaded || function_exists('hw_auth_login_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWriteAuth.php');
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_auth_request_needs_load')) {
    function kchw_hw_auth_request_needs_load() {
        return kchw_hw_request_path_has_segment('login')
            || kchw_hw_request_path_has_segment('register');
    }
}

if (kchw_hw_auth_request_needs_load()) {
    kchw_hw_load_auth();
}

add_action('init', static function () {
    if (function_exists('hw_auth_login_shortcode')) {
        return;
    }
    $action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
    if ($action === 'hw_register') {
        kchw_hw_load_auth();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_auth_login_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    if (
        $post->post_name === 'login'
        || $post->post_name === 'register'
        || has_shortcode((string) $post->post_content, 'hearthwrite_login')
        || has_shortcode((string) $post->post_content, 'hearthwrite_register')
    ) {
        kchw_hw_load_auth();
    }
}, 1);

/**
 * Wallet hub (/wallet/) — lazy-loaded.
 */
if (!function_exists('kchw_hw_load_wallet')) {
    function kchw_hw_load_wallet() {
        static $loaded = false;
        if ($loaded || function_exists('hw_wallet_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWriteWallet.php');
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_wallet_ajax_should_load')) {
    function kchw_hw_wallet_ajax_should_load($action) {
        $action = (string) $action;
        if ($action === '') {
            return false;
        }
        $wallet_actions = [
            'hw_create_embers_checkout',
            'hw_create_billing_portal',
            'hw_connect_onboard',
            'hw_connect_status',
            'hw_request_payout',
            'hw_wallet_ledger',
        ];
        return in_array($action, $wallet_actions, true) || str_starts_with($action, 'hw_wallet_');
    }
}

if (
    ($kchw_ad_ajax && kchw_hw_wallet_ajax_should_load($kchw_ad_action))
    || kchw_hw_request_path_has_segment('wallet')
) {
    kchw_hw_load_wallet();
}

add_action('init', static function () {
    if (function_exists('hw_wallet_shortcode')) {
        return;
    }
    $action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
    $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (defined('DOING_AJAX') && DOING_AJAX)
        || (isset($_SERVER['REQUEST_URI']) && str_contains((string) $_SERVER['REQUEST_URI'], 'admin-ajax.php'));
    if ($is_ajax && kchw_hw_wallet_ajax_should_load($action)) {
        kchw_hw_load_wallet();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_wallet_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    if ($post->post_name === 'wallet' || has_shortcode((string) $post->post_content, 'hearthwrite_wallet')) {
        kchw_hw_load_wallet();
    }
}, 1);

/**
 * Premium marketing page (/premium/) — lazy-loaded.
 */
if (!function_exists('kchw_hw_load_premium')) {
    function kchw_hw_load_premium() {
        static $loaded = false;
        if ($loaded || function_exists('hw_premium_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWritePremium.php');
        $loaded = true;
    }
}

if (
    kchw_hw_request_path_has_segment('premium')
) {
    kchw_hw_load_premium();
}

add_action('wp', static function () {
    if (function_exists('hw_premium_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    if ($post->post_name === 'premium' || has_shortcode((string) $post->post_content, 'hearthwrite_premium')) {
        kchw_hw_load_premium();
    }
}, 1);

/**
 * RPG profile page — lazy-loaded. URLs/avatars/nav titles stay in
 * HearthWriteProfileHelpers.php.
 */
if (!function_exists('kchw_hw_load_profile')) {
    function kchw_hw_load_profile() {
        static $loaded = false;
        if ($loaded || function_exists('hw_profile_rpg_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWriteProfile.php');
        kchw_hw_require_child_php('HearthWriteProfileRender.php');
        kchw_hw_require_child_php('HearthWriteProfileGenreOnboarding.php');
        kchw_hw_require_child_php('HearthWriteProfileAjax.php');
        kchw_hw_require_child_php('HearthWriteProfileBanner.php');
        kchw_hw_require_child_php('HearthWriteProfileHearth.php');
        if (function_exists('hw_progression_load_render')) {
            hw_progression_load_render();
        }
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_profile_ajax_should_load')) {
    function kchw_hw_profile_ajax_should_load($action) {
        $action = (string) $action;
        if ($action === '') {
            return false;
        }
        if ($action === 'hw_save_reader_genres') {
            return true;
        }
        return str_starts_with($action, 'hw_profile_');
    }
}

if (
    ($kchw_ad_ajax && kchw_hw_profile_ajax_should_load($kchw_ad_action))
    || kchw_hw_request_path_has_segment('profile')
) {
    kchw_hw_load_profile();
}

add_action('init', static function () {
    if (function_exists('hw_profile_rpg_shortcode')) {
        return;
    }
    $action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
    $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (defined('DOING_AJAX') && DOING_AJAX)
        || (isset($_SERVER['REQUEST_URI']) && str_contains((string) $_SERVER['REQUEST_URI'], 'admin-ajax.php'));
    if ($is_ajax && kchw_hw_profile_ajax_should_load($action)) {
        kchw_hw_load_profile();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_profile_rpg_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    if ($post->post_name === 'profile' || has_shortcode((string) $post->post_content, 'hearthwrite_profile')) {
        kchw_hw_load_profile();
    }
}, 1);

/**
 * Guidebook — CPT + URLs always; hub UI lazy via hw_guidebook_load_render().
 */
if (!function_exists('hw_guidebook_home_url')) {
    $kchw_guidebook = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteGuidebook.php';
    if (is_readable($kchw_guidebook)) {
        require_once $kchw_guidebook;
    }
}

// WP-CLI platform commands (no-op when WP_CLI is absent).
if (defined('WP_CLI') && WP_CLI) {
    $kchw_infra_wpcli = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteInfraWpCli.php';
    if (is_readable($kchw_infra_wpcli)) {
        require_once $kchw_infra_wpcli;
    }
}

/**
 * Kadence boxed layout forces white .content-bg — unbox Hearthwrite shell pages.
 * Also stamps hw-hide-entry-title so the white page-title banner is suppressed.
 */
add_filter('body_class', static function ($classes) {
    if (is_admin()) {
        return $classes;
    }

    $unbox = false;
    $hide_title = false;

    if (is_404()) {
        $unbox = true;
        $classes[] = 'hw-error-page';
    }

    $hw_page_slugs = [
        'studio', 'explore', 'collections', 'library', 'notifications',
        'communities', 'profile', 'guidebook', 'rankings', 'contests', 'writing-arena', 'quest-board', 'job-board',
        'creators', 'premium', 'wallet', 'creator-onboarding', 'settings', 'suggestions',
        'migrate-from-royal-road', 'originality', 'how-rankings-work',
    ];

    if (is_singular('page')) {
        $post = get_queried_object();
        if ($post instanceof WP_Post) {
            $content = (string) $post->post_content;
            $is_hw_shell = in_array($post->post_name, $hw_page_slugs, true)
                || has_shortcode($content, 'hearthwrite_author_dashboard')
                || has_shortcode($content, 'hearthwrite_collections')
                || has_shortcode($content, 'hearthwrite_homepage')
                || has_shortcode($content, 'hearthwrite_explore')
                || has_shortcode($content, 'hearthwrite_library')
                || has_shortcode($content, 'hearthwrite_notifications')
                || has_shortcode($content, 'hearthwrite_settings')
                || has_shortcode($content, 'hearthwrite_wallet')
                || has_shortcode($content, 'hearthwrite_premium')
                || has_shortcode($content, 'hearthwrite_communities')
                || has_shortcode($content, 'hearthwrite_suggestions')
                || has_shortcode($content, 'hearthwrite_rankings')
                || has_shortcode($content, 'hearthwrite_profile')
                || has_shortcode($content, 'hearthwrite_guidebook')
                || has_shortcode($content, 'hearthwrite_writing_arena')
                || has_shortcode($content, 'hearthwrite_weekly_prompt')
                || has_shortcode($content, 'hearthwrite_quest_board')
                || has_shortcode($content, 'hearthwrite_job_board')
                || has_shortcode($content, 'hearthwrite_callings');

            if ($is_hw_shell) {
                $unbox = true;
                $hide_title = true;
                if ($post->post_name === 'guidebook' || has_shortcode($content, 'hearthwrite_guidebook')) {
                    $classes[] = 'hw-guidebook-page';
                    $classes[] = 'page-guidebook';
                }
                if ($post->post_name === 'writing-arena' || has_shortcode($content, 'hearthwrite_writing_arena') || has_shortcode($content, 'hearthwrite_weekly_prompt')) {
                    $classes[] = 'hw-arena-page';
                }
                if ($post->post_name === 'quest-board' || $post->post_name === 'job-board' || has_shortcode($content, 'hearthwrite_quest_board') || has_shortcode($content, 'hearthwrite_job_board') || has_shortcode($content, 'hearthwrite_callings')) {
                    $classes[] = 'hw-quest-board-page';
                    $classes[] = 'hw-job-board-page';
                }
                if ($post->post_name === 'premium') {
                    $classes[] = 'hw-premium-page';
                }
                if ($post->post_name === 'creators') {
                    $classes[] = 'hw-creators-page';
                }
            }
        }
    }

    if (function_exists('hw_guidebook_is_context') && hw_guidebook_is_context()) {
        $unbox = true;
        $hide_title = true;
        if (!in_array('hw-guidebook-page', $classes, true)) {
            $classes[] = 'hw-guidebook-page';
        }
    }

    if (function_exists('kchw_hw_is_hearthwrite_collection_archive_route') && kchw_hw_is_hearthwrite_collection_archive_route()) {
        $unbox = true;
        $hide_title = true;
        if (!in_array('hw-collections-page', $classes, true)) {
            $classes[] = 'hw-collections-page';
        }
    }

    if (function_exists('hw_homepage_is_bleed_page') && hw_homepage_is_bleed_page()) {
        $unbox = true;
        $hide_title = true;
    }

    // Feature body classes already used by Explore / Studio / Collections.
    foreach (['hw-explore-page', 'hw-explore-react', 'hw-explore-react-shell', 'hw-author-dashboard-page', 'hw-collections-page', 'hw-collections-react', 'hw-collections-react-shell', 'hw-homepage-bleed', 'hw-homepage-react', 'hw-homepage-react-shell', 'hw-guidebook-page'] as $marker) {
        if (in_array($marker, $classes, true)) {
            $hide_title = true;
            break;
        }
    }

    if ($hide_title && !in_array('hw-hide-entry-title', $classes, true)) {
        $classes[] = 'hw-hide-entry-title';
    }

    if ($unbox) {
        $classes = array_values(array_diff($classes, ['content-style-boxed']));
        if (!in_array('content-style-unboxed', $classes, true)) {
            $classes[] = 'content-style-unboxed';
        }
    }

    return $classes;
}, 99);

add_action('wp_loaded', static function () {
    if (!function_exists('hw_story_hero_shortcode')) {
        return;
    }
    remove_shortcode('hearthwrite_story_hero');
    add_shortcode('hearthwrite_story_hero', 'hw_story_hero_shortcode');

    if (!function_exists('hw_auto_render_story_hero')) {
        return;
    }
    remove_filter('the_content', 'hw_auto_render_story_hero', 20);
    add_filter('the_content', 'hw_auto_render_story_hero', 20);
}, 1);

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'kadence-parent-style',
        get_template_directory_uri() . '/style.css',
        [],
        wp_get_theme('kadence')->get('Version')
    );
}, 5);

/**
 * Child-theme filesystem path for a file under kadence-child (JS/, CSS/).
 */
function kchw_hw_child_asset_path($relative_with_forward_slashes) {
    $rel = ltrim(str_replace('\\', '/', (string) $relative_with_forward_slashes), '/');
    return trailingslashit(get_stylesheet_directory()) . str_replace('/', DIRECTORY_SEPARATOR, $rel);
}

/**
 * Cache-busting version from filemtime (no __FILE__-based URLs).
 */
function kchw_hw_child_asset_ver($relative_with_forward_slashes) {
    $path = kchw_hw_child_asset_path($relative_with_forward_slashes);
    if (is_readable($path)) {
        return (string) filemtime($path);
    }
    $theme = wp_get_theme();
    return (string) ($theme->get('Version') ?: '1.0.0');
}

/**
 * Public URI under the active child stylesheet directory.
 */
function kchw_hw_child_asset_uri($relative_with_forward_slashes) {
    $rel = ltrim(str_replace('\\', '/', (string) $relative_with_forward_slashes), '/');
    return trailingslashit(get_stylesheet_directory_uri()) . $rel;
}

/**
 * True when the main queried singular post content contains a shortcode.
 */
function kchw_hw_queried_post_has_shortcode($shortcode_tag) {
    if (!is_singular()) {
        return false;
    }
    $obj = get_queried_object();
    if (!($obj instanceof WP_Post)) {
        return false;
    }
    return has_shortcode((string) $obj->post_content, $shortcode_tag);
}

/**
 * Collection archive pretty URLs (query var registered by Hearthwrite PHP elsewhere).
 */
function kchw_hw_is_hearthwrite_collection_archive_route() {
    $slug = get_query_var('hw_collection_slug');
    return is_string($slug) && $slug !== '';
}

/**
 * Homepage / Explore / Collections surfaces that use bleed chrome + homepage CSS.
 * (Name is historical — no longer tied to PNG side pillars.)
 */
function kchw_hw_side_panels_active() {
    if (is_admin()) {
        return false;
    }
    if (kchw_hw_is_hearthwrite_collection_archive_route()) {
        return true;
    }
    if (function_exists('hw_homepage_is_bleed_page') && hw_homepage_is_bleed_page()) {
        if (function_exists('hw_homepage_react_enabled') && hw_homepage_react_enabled()) {
            return false;
        }
        return true;
    }

    $explore = kchw_hw_queried_post_has_shortcode('hearthwrite_explore');
    $collections = kchw_hw_queried_post_has_shortcode('hearthwrite_collections');
    $archive = kchw_hw_queried_post_has_shortcode('hearthwrite_collection_archive');
    $home = kchw_hw_queried_post_has_shortcode('hearthwrite_homepage');

    if ($explore && function_exists('hw_explore_react_enabled') && hw_explore_react_enabled()) {
        $explore = false;
    }
    if ($collections && function_exists('hw_collections_react_enabled') && hw_collections_react_enabled()) {
        $collections = false;
    }
    if ($home && function_exists('hw_homepage_react_enabled') && hw_homepage_react_enabled()) {
        $home = false;
    }

    return $explore || $collections || $archive || $home;
}

/**
 * Ember PNG side pillars — off by default (legacy fantasy columns).
 * Enable: define HW_SIDE_PILLARS as true in wp-config.php, or:
 *   add_filter( 'hw_side_pillars_enabled', '__return_true' );
 */
function kchw_hw_side_pillars_enabled() {
    if (defined('HW_SIDE_PILLARS')) {
        return (bool) HW_SIDE_PILLARS;
    }
    return (bool) apply_filters('hw_side_pillars_enabled', false);
}

function kchw_hw_render_side_pillars_markup() {
    static $rendered = false;
    if ($rendered || !kchw_hw_side_pillars_enabled() || !kchw_hw_side_panels_active()) {
        return;
    }
    // Hearth Wash or D2 Quiet flanks replace legacy pillars.
    if (
        function_exists('hw_homepage_is_bleed_page')
        && hw_homepage_is_bleed_page()
        && (
            (function_exists('hw_homepage_hearth_wash_enabled') && hw_homepage_hearth_wash_enabled())
            || (function_exists('hw_homepage_hearth_flanks_enabled') && hw_homepage_hearth_flanks_enabled())
        )
    ) {
        return;
    }
    $rendered = true;

    $left_rel = 'assets/backgrounds/hw-side-pillar-left.png';
    $right_rel = 'assets/backgrounds/hw-side-pillar-right.png';
    $left_src = esc_url(kchw_hw_child_asset_uri($left_rel) . '?v=' . rawurlencode(kchw_hw_child_asset_ver($left_rel)));
    $right_src = esc_url(kchw_hw_child_asset_uri($right_rel) . '?v=' . rawurlencode(kchw_hw_child_asset_ver($right_rel)));

    echo '<div class="hw-side-pillars" aria-hidden="true">';
    echo '<img class="hw-side-pillar hw-side-pillar--left" src="' . $left_src . '" alt="" decoding="async" loading="eager" />';
    echo '<img class="hw-side-pillar hw-side-pillar--right" src="' . $right_src . '" alt="" decoding="async" loading="eager" />';
    echo '</div>';
}

/**
 * Homepage D2 Quiet atmosphere — single full-bleed plate from chosen mockup.
 * Body-level fixed; must not live inside .hw-homepage-outer.
 */
function kchw_hw_render_hearth_flanks_markup() {
    static $rendered = false;
    if ($rendered || is_admin()) {
        return;
    }
    if (
        function_exists('hw_homepage_react_enabled')
        && hw_homepage_react_enabled()
        && function_exists('hw_homepage_is_bleed_page')
        && hw_homepage_is_bleed_page()
    ) {
        return;
    }
    if (
        !function_exists('hw_homepage_hearth_flanks_enabled')
        || !hw_homepage_hearth_flanks_enabled()
        || !function_exists('hw_homepage_is_bleed_page')
        || !hw_homepage_is_bleed_page()
        || !function_exists('hw_homepage_hearth_flanks_urls')
    ) {
        return;
    }
    if (function_exists('hw_homepage_hearth_wash_enabled') && hw_homepage_hearth_wash_enabled()) {
        return;
    }
    $urls = hw_homepage_hearth_flanks_urls();
    if (empty($urls['atmosphere'])) {
        return;
    }
    $rendered = true;
    $atm = esc_url($urls['atmosphere']);
    $grain = '';
    if (function_exists('hw_homepage_hearth_wash_urls')) {
        $wash = hw_homepage_hearth_wash_urls();
        $grain = (string) ($wash['grain'] ?? '');
    }
    $grain_style = $grain !== ''
        ? ' style="--hw-wash-grain:url(\'' . esc_url($grain) . '\')"'
        : '';

    echo '<div class="hw-hearth-flanks" aria-hidden="true"' . $grain_style . '>';
    echo '<img class="hw-hearth-flanks__plate" src="' . $atm . '" alt="" decoding="async" loading="eager" />';
    echo '<div class="hw-hearth-flanks__veil"></div>';
    if ($grain !== '') {
        echo '<div class="hw-hearth-flanks__grain"></div>';
    }
    echo '<div class="hw-hearth-flanks__ember"></div>';
    echo '</div>';
}

/**
 * Homepage Hearth Wash side flanks — body-level fixed (same layer model as pillars).
 * Must not live inside .hw-homepage-outer or overflow/stacking clips them.
 */
function kchw_hw_render_hearth_wash_flanks_markup() {
    static $rendered = false;
    if ($rendered || is_admin()) {
        return;
    }
    if (
        function_exists('hw_homepage_react_enabled')
        && hw_homepage_react_enabled()
        && function_exists('hw_homepage_is_bleed_page')
        && hw_homepage_is_bleed_page()
    ) {
        return;
    }
    if (
        !function_exists('hw_homepage_hearth_wash_enabled')
        || !hw_homepage_hearth_wash_enabled()
        || !function_exists('hw_homepage_is_bleed_page')
        || !hw_homepage_is_bleed_page()
        || !function_exists('hw_homepage_hearth_wash_urls')
    ) {
        return;
    }
    $urls = hw_homepage_hearth_wash_urls();
    if (empty($urls['atmosphere'])) {
        return;
    }
    $rendered = true;
    $atm = esc_url($urls['atmosphere']);
    $grain_style = '';
    if (!empty($urls['grain'])) {
        $grain_style = ' style="--hw-wash-grain:url(\'' . esc_url($urls['grain']) . '\')"';
    }

    /* Full-bleed plate + soft side boosts (one continuous room, not three columns). */
    echo '<div class="hw-hearth-wash" aria-hidden="true"' . $grain_style . '>';
    echo '<img class="hw-hearth-wash__plate" src="' . $atm . '" alt="" decoding="async" loading="eager" />';
    echo '<div class="hw-hearth-wash__veil"></div>';
    echo '<img class="hw-hearth-wash__flank hw-hearth-wash__flank--left" src="' . $atm . '" alt="" decoding="async" loading="eager" />';
    echo '<img class="hw-hearth-wash__flank hw-hearth-wash__flank--right" src="' . $atm . '" alt="" decoding="async" loading="eager" />';
    if (!empty($urls['grain'])) {
        echo '<div class="hw-hearth-wash__grain"></div>';
    }
    echo '</div>';
}

add_action('wp_body_open', 'kchw_hw_render_side_pillars_markup', 1);
add_action('wp_footer', 'kchw_hw_render_side_pillars_markup', 9999);
add_action('wp_body_open', 'kchw_hw_render_hearth_flanks_markup', 2);
add_action('wp_footer', 'kchw_hw_render_hearth_flanks_markup', 9998);
add_action('wp_body_open', 'kchw_hw_render_hearth_wash_flanks_markup', 3);
add_action('wp_footer', 'kchw_hw_render_hearth_wash_flanks_markup', 9997);

add_action('template_redirect', static function () {
    if (!kchw_hw_side_panels_active() || headers_sent()) {
        return;
    }
    nocache_headers();
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
}, 1);

/**
 * Kadence Customizer ships a blue accent (#2B6CB0). Remap highlight / button
 * palette vars to Hearthwrite flame AFTER kadence-global inline CSS prints.
 */
add_action('wp_enqueue_scripts', static function () {
    if (is_admin()) {
        return;
    }

    $ember_palette = <<<'CSS'
:root{
  --global-palette1:var(--hw-flame,#f97316);
  --global-palette2:color-mix(in srgb,var(--hw-flame,#f97316) 72%,#000);
  --global-palette12:color-mix(in srgb,var(--hw-flame,#f97316) 82%,#000);
  --global-palette-highlight:var(--hw-gold,#fdba74);
  --global-palette-highlight-alt:var(--hw-text-soft,#ead6c2);
  --global-palette-btn-bg:var(--global-palette1);
  --global-palette-btn-bg-hover:var(--global-palette2);
  --global-palette-btn:var(--hw-text,#fff4e8);
  --global-palette-btn-hover:var(--hw-text-strong,#fff8ef);
  accent-color:var(--hw-gold,#fdba74);
}
CSS;

    foreach (['kadence-global', 'kadence-global-css', 'kchw-hw-design-tokens'] as $handle) {
        if (wp_style_is($handle, 'enqueued') || wp_style_is($handle, 'registered')) {
            wp_add_inline_style($handle, $ember_palette);
        }
    }
}, 100);

add_action('wp_enqueue_scripts', static function () {
    if (is_admin()) {
        return;
    }

    // Shared design tokens alias classic ember/parchment (surface sheets own most paint).
    wp_enqueue_style(
        'kchw-hw-design-tokens',
        kchw_hw_child_asset_uri('CSS/HearthWriteDesignTokens.css'),
        [],
        kchw_hw_child_asset_ver('CSS/HearthWriteDesignTokens.css')
    );
    wp_enqueue_style(
        'kchw-hw-frontend-tokens',
        kchw_hw_child_asset_uri('CSS/HearthWriteFrontendTokens.css'),
        ['kchw-hw-design-tokens'],
        kchw_hw_child_asset_ver('CSS/HearthWriteFrontendTokens.css')
    );
    wp_enqueue_style(
        'kchw-hw-theme-packs',
        kchw_hw_child_asset_uri('CSS/HearthWriteThemePacks.css'),
        ['kchw-hw-design-tokens', 'kchw-hw-frontend-tokens'],
        kchw_hw_child_asset_ver('CSS/HearthWriteThemePacks.css')
    );

    $need_homepage_css = kchw_hw_side_panels_active();
    $explore = kchw_hw_queried_post_has_shortcode('hearthwrite_explore');
    $collections_hub = kchw_hw_queried_post_has_shortcode('hearthwrite_collections');
    $collection_archive_shortcode = kchw_hw_queried_post_has_shortcode('hearthwrite_collection_archive');
    $collection_route = kchw_hw_is_hearthwrite_collection_archive_route();
    $react_home = function_exists('hw_homepage_react_enabled')
        && hw_homepage_react_enabled()
        && kchw_hw_queried_post_has_shortcode('hearthwrite_homepage');
    $react_explore = function_exists('hw_explore_react_enabled') && hw_explore_react_enabled();
    $react_collections = function_exists('hw_collections_react_enabled') && hw_collections_react_enabled();

    if (
        $need_homepage_css
        && !$react_home
        && !($explore && $react_explore)
        && !($collections_hub && $react_collections)
    ) {
        wp_enqueue_style(
            'kchw-hw-homepage',
            kchw_hw_child_asset_uri('CSS/HearthWriteHomepage.css'),
            ['kchw-hw-design-tokens'],
            kchw_hw_child_asset_ver('CSS/HearthWriteHomepage.css')
        );
        $need_side_panels_css = kchw_hw_side_pillars_enabled()
            || (
                function_exists('hw_homepage_hearth_wash_enabled')
                && hw_homepage_hearth_wash_enabled()
                && function_exists('hw_homepage_is_bleed_page')
                && hw_homepage_is_bleed_page()
            )
            || (
                function_exists('hw_homepage_hearth_flanks_enabled')
                && hw_homepage_hearth_flanks_enabled()
                && function_exists('hw_homepage_is_bleed_page')
                && hw_homepage_is_bleed_page()
            );
        if ($need_side_panels_css) {
            wp_enqueue_style(
                'kchw-hw-side-panels',
                kchw_hw_child_asset_uri('CSS/HearthWriteSidePanels.css'),
                ['kchw-hw-homepage'],
                kchw_hw_child_asset_ver('CSS/HearthWriteSidePanels.css')
            );
        }
    }

    if ($explore) {
        if (!$react_explore) {
        if (!wp_style_is('kchw-hw-homepage', 'enqueued')) {
            wp_enqueue_style(
                'kchw-hw-homepage',
                kchw_hw_child_asset_uri('CSS/HearthWriteHomepage.css'),
                ['kchw-hw-design-tokens'],
                kchw_hw_child_asset_ver('CSS/HearthWriteHomepage.css')
            );
        }
        wp_enqueue_style(
            'kchw-hw-explore',
            kchw_hw_child_asset_uri('CSS/HearthWriteExplore.css'),
            ['kchw-hw-homepage'],
            kchw_hw_child_asset_ver('CSS/HearthWriteExplore.css')
        );
        wp_enqueue_script(
            'kchw-hw-explore',
            kchw_hw_child_asset_uri('JS/HearthWriteExplore.js'),
            ['wp-api-request'],
            kchw_hw_child_asset_ver('JS/HearthWriteExplore.js'),
            true
        );
        $visual_dummy = (defined('HW_EXPLORE_VISUAL_DUMMY') && HW_EXPLORE_VISUAL_DUMMY)
            || (isset($_GET['hw_explore_dummy']) && (string) $_GET['hw_explore_dummy'] === '1');
        $pad_empty = $visual_dummy
            || (defined('HW_EXPLORE_PAD_EMPTY') && HW_EXPLORE_PAD_EMPTY)
            || (isset($_GET['hw_explore_pad']) && (string) $_GET['hw_explore_pad'] === '1');
        $polish = function_exists('hw_explore_polish_enabled') ? hw_explore_polish_enabled() : true;
        wp_localize_script('kchw-hw-explore', 'HearthwriteExplore', [
            'storiesEndpoint' => esc_url_raw(rest_url('hw/v1/explore/stories')),
            'filtersEndpoint' => esc_url_raw(rest_url('hw/v1/explore/filters')),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'restNonce' => wp_create_nonce('wp_rest'),
            'loggedIn' => is_user_logged_in() ? 1 : 0,
            'visualDummyMode' => $visual_dummy ? 1 : 0,
            'padEmptyGrid' => $pad_empty ? 1 : 0,
            'polishEnabled' => $polish ? 1 : 0,
            'defaultSort' => $polish ? 'momentum' : 'most_readers',
            'debug' => (defined('WP_DEBUG') && WP_DEBUG) ? 1 : 0,
        ]);
        }
    }

    if ($collections_hub && !$react_collections) {
        wp_enqueue_style(
            'kchw-hw-collections',
            kchw_hw_child_asset_uri('CSS/HearthWriteCollections.css'),
            ['kchw-hw-homepage'],
            kchw_hw_child_asset_ver('CSS/HearthWriteCollections.css')
        );
        wp_enqueue_script(
            'kchw-hw-collections',
            kchw_hw_child_asset_uri('JS/HearthWriteCollections.js'),
            [],
            kchw_hw_child_asset_ver('JS/HearthWriteCollections.js'),
            true
        );
    }

    if ($collection_route || $collection_archive_shortcode) {
        if (!wp_style_is('kchw-hw-homepage', 'enqueued')) {
            wp_enqueue_style(
                'kchw-hw-homepage',
                kchw_hw_child_asset_uri('CSS/HearthWriteHomepage.css'),
                ['kchw-hw-design-tokens'],
                kchw_hw_child_asset_ver('CSS/HearthWriteHomepage.css')
            );
        }
        wp_enqueue_style(
            'kchw-hw-collection-archive',
            kchw_hw_child_asset_uri('CSS/HearthWriteCollectionArchive.css'),
            ['kchw-hw-homepage'],
            kchw_hw_child_asset_ver('CSS/HearthWriteCollectionArchive.css')
        );
        wp_enqueue_script(
            'kchw-hw-collection-archive',
            kchw_hw_child_asset_uri('JS/HearthWriteCollectionArchive.js'),
            [],
            kchw_hw_child_asset_ver('JS/HearthWriteCollectionArchive.js'),
            true
        );
    }

    if (is_singular('story')) {
        wp_enqueue_style(
            'kchw-hw-story-page',
            kchw_hw_child_asset_uri('CSS/HearthWriteStoryPageCSS.css'),
            ['kchw-hw-design-tokens', 'kchw-hw-fonts'],
            kchw_hw_child_asset_ver('CSS/HearthWriteStoryPageCSS.css')
        );
        wp_enqueue_script(
            'kchw-hw-story-frontend',
            kchw_hw_child_asset_uri('JS/HearthWriteStoryFrontendJS.js'),
            [],
            kchw_hw_child_asset_ver('JS/HearthWriteStoryFrontendJS.js'),
            true
        );
        // Story tabs/JS expect HearthwriteCore; CoreSystems.php may not load when WPCode owns Core — merge here.
        $hw_story_core_json = wp_json_encode([
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
        ]);
        wp_add_inline_script(
            'kchw-hw-story-frontend',
            'window.HearthwriteCore = Object.assign(window.HearthwriteCore || {}, ' . $hw_story_core_json . ');',
            'before'
        );
    }

    if (is_singular('chapter')) {
        wp_enqueue_style(
            'kchw-hw-chapter-reader',
            kchw_hw_child_asset_uri('CSS/HearthWriteChapterReader.css'),
            ['kchw-hw-design-tokens', 'kchw-hw-fonts'],
            kchw_hw_child_asset_ver('CSS/HearthWriteChapterReader.css')
        );
        // WPCode #433 may enqueue hw-chapter-reader first; child theme always owns reader JS.
        wp_dequeue_script('hw-chapter-reader');
        wp_deregister_script('hw-chapter-reader');
        wp_enqueue_script(
            'kchw-hw-chapter-reader',
            kchw_hw_child_asset_uri('JS/HearthWriteChapterReader.js'),
            [],
            kchw_hw_child_asset_ver('JS/HearthWriteChapterReader.js'),
            true
        );
        wp_enqueue_script(
            'kchw-hw-chapter-discussion',
            kchw_hw_child_asset_uri('JS/HearthWriteChapterDiscussionReader.js'),
            ['kchw-hw-chapter-reader'],
            kchw_hw_child_asset_ver('JS/HearthWriteChapterDiscussionReader.js'),
            true
        );
        wp_localize_script('kchw-hw-chapter-reader', 'HearthWriteChapterReader', [
                'assetVersion' => kchw_hw_child_asset_ver('JS/HearthWriteChapterReader.js'),
                'scriptHandle' => 'kchw-hw-chapter-reader',
                'scriptSrc' => kchw_hw_child_asset_uri('JS/HearthWriteChapterReader.js'),
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'likeNonce' => wp_create_nonce('hw_story_nonce'),
                'discussionNonce' => wp_create_nonce('hw_story_nonce'),
                'afterNumber' => __('through chapter', 'default'),
                'restBase' => esc_url_raw(rest_url('hearthwrite/v1/chapter-reader/')),
                'nextLabel' => __('Continue to Next Chapter', 'default'),
                'discussionLabel' => __('Discussion', 'default'),
                'discussionCta' => __('Join the conversation', 'default'),
                'discussionActions' => [
                    'getComments' => 'hw_get_chapter_comments',
                    'submitComment' => 'hw_submit_chapter_comment',
                    'voteComment' => 'hw_vote_chapter_comment',
                    'getEmoji' => 'hw_get_chapter_emoji_reactions',
                    'setEmoji' => 'hw_set_chapter_emoji_reaction',
                ],
                'icons' => [
                    'clock' => function_exists('hw_icon') ? hw_icon('clock', 'hw-chapter-main__meta-icon') : '◷',
                    'calendar' => function_exists('hw_icon') ? hw_icon('calendar', 'hw-chapter-main__meta-icon') : '◉',
                    'heart' => function_exists('hw_icon') ? hw_icon('heart', 'hw-chapter-main__meta-icon') : '♡',
                    'comment' => function_exists('hw_icon') ? hw_icon('comment', 'hw-chapter-main__meta-icon') : '💬',
                    'bookmark' => function_exists('hw_icon') ? hw_icon('bookmark', 'hw-chapter-main__meta-icon') : '⟡',
                ],
                'bookmarkSavedLabel' => __('Bookmark saved', 'default'),
                'bookmarkPlaceLabel' => __('Place bookmark here', 'default'),
                'bookmarkResumePrompt' => __('Resume from bookmarked location?', 'default'),
                'bookmarkResumeYes' => __('Resume', 'default'),
                'bookmarkResumeDismiss' => __('Dismiss', 'default'),
                'libraryInLabel' => __('In Library', 'default'),
                'libraryAddLabel' => __('Add to Library', 'default'),
            ]);
    }
}, 100);

/**
 * After shortcodes enqueue inline HW assets, drop Core handles when this theme
 * serves the same behavior via external child-theme files (avoids double JS/CSS).
 */
add_action('wp_print_styles', static function () {
    if (is_admin()) {
        return;
    }
    if (!class_exists('WooCommerce')) {
        wp_dequeue_style('kadence-woocommerce');
        wp_deregister_style('kadence-woocommerce');
    }
    if (wp_style_is('kchw-hw-homepage', 'enqueued')) {
        wp_dequeue_style('hw-homepage-style');
        wp_deregister_style('hw-homepage-style');
    }
    if (wp_style_is('kchw-hw-explore', 'enqueued')) {
        wp_dequeue_style('hw-explore-style');
        wp_deregister_style('hw-explore-style');
    }

    $react_explore = function_exists('hw_explore_react_enabled')
        && hw_explore_react_enabled()
        && kchw_hw_queried_post_has_shortcode('hearthwrite_explore');
    $react_collections = function_exists('hw_collections_react_enabled')
        && hw_collections_react_enabled()
        && kchw_hw_queried_post_has_shortcode('hearthwrite_collections')
        && !kchw_hw_is_hearthwrite_collection_archive_route();
    if ($react_explore || $react_collections) {
        wp_dequeue_style('kchw-hw-homepage');
        wp_dequeue_style('hw-homepage-style');
        wp_dequeue_style('kchw-hw-side-panels');
    }

    $space = isset($_GET['hw_space']) ? sanitize_key((string) $_GET['hw_space']) : '';
    if (
        $space === ''
        && function_exists('hw_communities_react_enabled')
        && hw_communities_react_enabled()
        && (
            is_page('communities')
            || kchw_hw_queried_post_has_shortcode('hearthwrite_communities')
        )
    ) {
        wp_dequeue_style('hw-community');
    }
    if (function_exists('hw_messages_react_enabled') && hw_messages_react_enabled()
        && function_exists('hw_messages_is_page') && hw_messages_is_page()
    ) {
        wp_dequeue_style('hearthwrite-messages');
    }
    if (function_exists('hw_notifications_react_enabled') && hw_notifications_react_enabled()
        && function_exists('hw_notifications_is_page') && hw_notifications_is_page()
    ) {
        wp_dequeue_style('hw-notifications');
    }
    if (function_exists('hw_library_react_enabled') && hw_library_react_enabled()
        && function_exists('hw_library_is_page') && hw_library_is_page()
    ) {
        wp_dequeue_style('hw-library');
    }
}, 0);

add_action('wp_print_scripts', static function () {
    if (is_admin()) {
        return;
    }
    if (wp_script_is('kchw-hw-explore', 'enqueued')) {
        wp_dequeue_script('hw-explore');
        wp_deregister_script('hw-explore');
    }
    if (wp_script_is('kchw-hw-collections', 'enqueued')) {
        wp_dequeue_script('hw-collections');
        wp_deregister_script('hw-collections');
    }
    if (wp_script_is('kchw-hw-collection-archive', 'enqueued')) {
        wp_dequeue_script('hw-collection-archive');
        wp_deregister_script('hw-collection-archive');
    }
    if (
        function_exists('hw_communities_react_enabled')
        && hw_communities_react_enabled()
        && (isset($_GET['hw_space']) ? sanitize_key((string) $_GET['hw_space']) : '') === ''
        && (
            is_page('communities')
            || kchw_hw_queried_post_has_shortcode('hearthwrite_communities')
        )
    ) {
        wp_dequeue_script('hw-communities-explore');
        wp_deregister_script('hw-communities-explore');
    }
    if (function_exists('hw_messages_react_enabled') && hw_messages_react_enabled()
        && function_exists('hw_messages_is_page') && hw_messages_is_page()
    ) {
        wp_dequeue_script('hearthwrite-messages');
        wp_deregister_script('hearthwrite-messages');
    }
    if (function_exists('hw_notifications_react_enabled') && hw_notifications_react_enabled()
        && function_exists('hw_notifications_is_page') && hw_notifications_is_page()
    ) {
        wp_dequeue_script('hw-notifications');
        wp_deregister_script('hw-notifications');
    }
    if (function_exists('hw_library_react_enabled') && hw_library_react_enabled()
        && function_exists('hw_library_is_page') && hw_library_is_page()
    ) {
        wp_dequeue_script('hw-library');
        wp_deregister_script('hw-library');
    }
    if (is_singular('chapter')) {
        wp_dequeue_script('hw-chapter-reader');
        wp_deregister_script('hw-chapter-reader');
    } elseif (wp_script_is('hw-chapter-reader', 'enqueued') && wp_script_is('kchw-hw-chapter-reader', 'enqueued')) {
        wp_dequeue_script('hw-chapter-reader');
        wp_deregister_script('hw-chapter-reader');
    }
}, 0);

/**
 * Child theme owns story frontend JS on singular story; skip WPCode #434 duplicate (site_wide_header).
 */
add_filter('hw_chapter_reader_theme_asset_path', static function ($path, $relative_file) {
    $rel = strtolower(str_replace('\\', '/', (string) $relative_file));
    if ($rel === 'css/hearthwritechapterreader.css') {
        $upper = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteChapterReader.css';
        if (is_readable($upper)) {
            return $upper;
        }
    }
    return $path;
}, 10, 2);

add_filter('wpcode_snippet_output', static function ($output, $snippet) {
    if (!is_singular('story') || !is_object($snippet) || !method_exists($snippet, 'get_id')) {
        return $output;
    }
    if ((int) $snippet->get_id() === 434) {
        return '';
    }
    return $output;
}, 10, 2);
