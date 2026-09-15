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
 * Always from child: Global Nav, Author Dashboard.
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
        if (function_exists('hw_chapter_layout_v1_render')) {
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
        if (defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP) {
            return;
        }
        if (function_exists('hw_table_name')) {
            return;
        }
        $dir = trailingslashit(get_stylesheet_directory()) . 'PHP' . DIRECTORY_SEPARATOR;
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

// In-app notifications (+ optional chapter email).
if (!function_exists('hw_notifications_install')) {
    kchw_hw_require_child_php('HearthWriteNotifications.php');
}

// Support-link scaffold (no payment processor).
if (!function_exists('hw_story_support_url')) {
    kchw_hw_require_child_php('HearthWriteMonetizationScaffold.php');
}

// Story + genre communities.
if (!function_exists('hw_community_install')) {
    kchw_hw_require_child_php('HearthWriteCommunity.php');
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
if (!function_exists('hw_progression_render_progress_panel')) {
    kchw_hw_require_child_php('HearthWriteProgressionRender.php');
}
if (!function_exists('hw_profile_rpg_shortcode')) {
    kchw_hw_require_child_php('HearthWriteProfile.php');
}

// Weekly Prompts (after Progression for XP/badge grants).
if (!function_exists('hw_arena_install_tables')) {
    kchw_hw_require_child_php('HearthWriteArena.php');
}

// Public rankings board (/rankings/).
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

if (!function_exists('hw_story_get_volumes')) {
    kchw_hw_require_child_php('HearthWriteStoryStructure.php');
}

/**
 * Author Dashboard shell (/studio/) — always from child theme.
 *
 * Low-data visual mode: seeded dummy metrics for admin authors only (never written to DB).
 * Override in wp-config.php: define('HW_AUTHOR_DASHBOARD_LOW_DATA_MODE', true|false);
 */
if (!defined('HW_AUTHOR_DASHBOARD_LOW_DATA_MODE')) {
    define('HW_AUTHOR_DASHBOARD_LOW_DATA_MODE', defined('WP_DEBUG') && WP_DEBUG);
}
if (!function_exists('hw_author_dashboard_shortcode')) {
    $kchw_author_dashboard = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboard.php';
    if (is_readable($kchw_author_dashboard)) {
        require_once $kchw_author_dashboard;
    }
}

/**
 * Guidebook — user-facing knowledge base (/guidebook/).
 */
if (!function_exists('hw_guidebook_shortcode')) {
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
        'communities', 'profile', 'guidebook', 'rankings', 'contests', 'writing-arena',
        'creators', 'premium', 'creator-onboarding', 'settings', 'suggestions',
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
                || has_shortcode($content, 'hearthwrite_communities')
                || has_shortcode($content, 'hearthwrite_suggestions')
                || has_shortcode($content, 'hearthwrite_rankings')
                || has_shortcode($content, 'hearthwrite_profile')
                || has_shortcode($content, 'hearthwrite_guidebook')
                || has_shortcode($content, 'hearthwrite_writing_arena')
                || has_shortcode($content, 'hearthwrite_weekly_prompt');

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
    foreach (['hw-explore-page', 'hw-author-dashboard-page', 'hw-collections-page', 'hw-homepage-bleed', 'hw-guidebook-page'] as $marker) {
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
        return true;
    }
    return kchw_hw_queried_post_has_shortcode('hearthwrite_explore')
        || kchw_hw_queried_post_has_shortcode('hearthwrite_collections')
        || kchw_hw_queried_post_has_shortcode('hearthwrite_collection_archive')
        || kchw_hw_queried_post_has_shortcode('hearthwrite_homepage');
}

/**
 * Decorative AI illustration (Recraft plates, autotrace ornaments, AI atmosphere).
 * HARD OFF by default — site visuals are CSS + geometric/stroke art only.
 * Story/user-uploaded book covers remain allowed.
 * Opt in (legacy experiments only): define HW_DECORATIVE_AI_ART as true, or
 *   add_filter( 'hw_decorative_ai_art_enabled', '__return_true' );
 */
function kchw_hw_decorative_ai_art_enabled() {
    if (defined('HW_DECORATIVE_AI_ART')) {
        return (bool) HW_DECORATIVE_AI_ART;
    }
    return (bool) apply_filters('hw_decorative_ai_art_enabled', false);
}

/**
 * Ember PNG side pillars — off by default (legacy fantasy columns / AI plates).
 * Also blocked while decorative AI art is disabled (sitewide hard rule).
 * Enable: define HW_SIDE_PILLARS as true in wp-config.php, or:
 *   add_filter( 'hw_side_pillars_enabled', '__return_true' );
 */
function kchw_hw_side_pillars_enabled() {
    if (function_exists('kchw_hw_decorative_ai_art_enabled') && !kchw_hw_decorative_ai_art_enabled()) {
        return false;
    }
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
    // Parchment-light, Hearth Wash, or D2 Quiet flanks replace legacy pillars.
    if (
        function_exists('hw_homepage_is_bleed_page')
        && hw_homepage_is_bleed_page()
        && (
            (function_exists('hw_homepage_parchment_light_enabled') && hw_homepage_parchment_light_enabled())
            || (function_exists('hw_homepage_hearth_wash_enabled') && hw_homepage_hearth_wash_enabled())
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

    echo '<div class="hw-hearth-flanks" aria-hidden="true">';
    echo '<img class="hw-hearth-flanks__plate" src="' . $atm . '" alt="" decoding="async" loading="eager" />';
    echo '<div class="hw-hearth-flanks__veil"></div>';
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

    $need_homepage_css = kchw_hw_side_panels_active();
    $explore = kchw_hw_queried_post_has_shortcode('hearthwrite_explore');
    $collections_hub = kchw_hw_queried_post_has_shortcode('hearthwrite_collections');
    $collection_archive_shortcode = kchw_hw_queried_post_has_shortcode('hearthwrite_collection_archive');
    $collection_route = kchw_hw_is_hearthwrite_collection_archive_route();

    if ($need_homepage_css) {
        wp_enqueue_style(
            'kchw-hw-homepage',
            kchw_hw_child_asset_uri('CSS/HearthWriteHomepage.css'),
            ['kchw-hw-design-tokens'],
            kchw_hw_child_asset_ver('CSS/HearthWriteHomepage.css')
        );
        $parchment_light = function_exists('hw_homepage_parchment_light_enabled') && hw_homepage_parchment_light_enabled();
        if ($parchment_light && function_exists('hw_homepage_is_bleed_page') && hw_homepage_is_bleed_page()) {
            wp_enqueue_style(
                'kchw-hw-homepage-parchment-light',
                kchw_hw_child_asset_uri('CSS/HearthWriteHomepageParchmentLight.css'),
                ['kchw-hw-homepage'],
                kchw_hw_child_asset_ver('CSS/HearthWriteHomepageParchmentLight.css')
            );
        }
        $need_side_panels_css = !$parchment_light && (
            kchw_hw_side_pillars_enabled()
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
            )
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

    if ($collections_hub) {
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
        wp_enqueue_style(
            'kchw-hw-collections',
            kchw_hw_child_asset_uri('CSS/HearthWriteCollections.css'),
            ['kchw-hw-homepage'],
            kchw_hw_child_asset_ver('CSS/HearthWriteCollections.css')
        );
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
