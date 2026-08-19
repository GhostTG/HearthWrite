<?php
if (!defined('ABSPATH')) exit;

/**
 * HearthWrite PHP: choose ONE loader (WPCode snippets OR child-theme PHP), never both for the same functions.
 *
 * Default `false` = WPCode owns live PHP (snippet 433 etc.). Child `PHP/*.php` is not loaded — avoids duplicate
 * `hw_table_name()`, `hw_icon()`, hero shortcode fatals when WPCode also defines them.
 *
 * Set in wp-config.php: `define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', true);` to load from kadence-child/PHP/ instead.
 *
 * WPCode hygiene (manual in WPCode UI):
 * - Core Systems (priority ~1): `hw_table_name`, AJAX, guest key, interactions — NOT in Icons Pack.
 * - Icons Pack (~2): `hw_icon()` (+ optional CSS helper) only — no `hw_table_name`.
 * - Story Hero shortcode (~20): after Core + Icons so `hw_icon()` exists.
 */
if (!defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP')) {
    define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', false);
}

if (KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP && !defined('KCHW_HEARTHWRITE_PHP_BOOTSTRAPPED')) {
    define('KCHW_HEARTHWRITE_PHP_BOOTSTRAPPED', true);

    $kchw_hw_child_php_dir = trailingslashit(get_stylesheet_directory()) . 'PHP' . DIRECTORY_SEPARATOR;

    $kchw_hw_require_child_php = static function (string $basename) use ($kchw_hw_child_php_dir): bool {
        $basename = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $basename), DIRECTORY_SEPARATOR);
        $path = $kchw_hw_child_php_dir . $basename;
        if (!is_readable($path)) {
            return false;
        }
        require_once $path;
        return true;
    };

    if (!function_exists('hw_icon')) {
        $kchw_hw_require_child_php('HearthWriteIconsPack.php');
    }
    if (!function_exists('hw_table_name')) {
        $kchw_hw_require_child_php('HearthWriteCoreSystems.php');
    }
    if (!function_exists('hw_recalculate_story_ratings')) {
        $kchw_hw_require_child_php('HearthWriteRatings.php');
    }
    if (!function_exists('hw_ajax_get_chapter_comments')) {
        $kchw_hw_require_child_php('HearthWriteChapterDiscussion.php');
    }
    if (!function_exists('hw_story_hero_shortcode')) {
        $kchw_hw_require_child_php('HearthWriteStoryHeroShortcode.php');
    }
    if (!function_exists('hw_ajax_track_chapter_open')) {
        $kchw_hw_require_child_php('HearthWriteTracking1.php');
    }
    if (!function_exists('hw_calculate_story_metrics')) {
        $kchw_hw_require_child_php('HearthWriteMetricsEngine.php');
    }
}

// Chapter discussion tables + AJAX (comments, votes, emoji). No hero/icons — safe when WPCode owns Core.
if (!function_exists('hw_ajax_set_chapter_emoji_reaction')) {
    $kchw_hw_discussion_php = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteChapterDiscussion.php';
    if (is_readable($kchw_hw_discussion_php)) {
        require_once $kchw_hw_discussion_php;
    }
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

/**
 * Sitewide global navigation (always from child theme — independent of WPCode Core toggle).
 */
if (!function_exists('hw_render_global_nav')) {
    $kchw_global_nav = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteGlobalNav.php';
    if (is_readable($kchw_global_nav)) {
        require_once $kchw_global_nav;
    }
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
 * Kadence boxed layout forces white .content-bg — unbox Hearthwrite shell pages.
 */
add_filter('body_class', static function ($classes) {
    if (is_admin()) {
        return $classes;
    }

    $unbox = false;

    if (is_404()) {
        $unbox = true;
        $classes[] = 'hw-error-page';
    }

    if (is_singular('page')) {
        $post = get_queried_object();
        if ($post instanceof WP_Post) {
            $content = (string) $post->post_content;
            if (
                $post->post_name === 'studio'
                || has_shortcode($content, 'hearthwrite_author_dashboard')
                || has_shortcode($content, 'hearthwrite_collections')
                || $post->post_name === 'collections'
            ) {
                $unbox = true;
            }
        }
    }

    if (function_exists('kchw_hw_is_hearthwrite_collection_archive_route') && kchw_hw_is_hearthwrite_collection_archive_route()) {
        $unbox = true;
        if (!in_array('hw-collections-page', $classes, true)) {
            $classes[] = 'hw-collections-page';
        }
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

add_action('wp_enqueue_scripts', static function () {
    if (is_admin()) {
        return;
    }

    $explore = kchw_hw_queried_post_has_shortcode('hearthwrite_explore');
    $collections_hub = kchw_hw_queried_post_has_shortcode('hearthwrite_collections');
    $collection_archive_shortcode = kchw_hw_queried_post_has_shortcode('hearthwrite_collection_archive');
    $homepage = kchw_hw_queried_post_has_shortcode('hearthwrite_homepage');
    $collection_route = kchw_hw_is_hearthwrite_collection_archive_route();

    $need_homepage_css = $explore || $collections_hub || $collection_archive_shortcode || $collection_route || $homepage;

    if ($need_homepage_css) {
        wp_enqueue_style(
            'kchw-hw-homepage',
            kchw_hw_child_asset_uri('CSS/HearthWriteHomepage.css'),
            [],
            kchw_hw_child_asset_ver('CSS/HearthWriteHomepage.css')
        );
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
        wp_localize_script('kchw-hw-explore', 'HearthwriteExplore', [
            'storiesEndpoint' => esc_url_raw(rest_url('hw/v1/explore/stories')),
            'filtersEndpoint' => esc_url_raw(rest_url('hw/v1/explore/filters')),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'loggedIn' => is_user_logged_in() ? 1 : 0,
            'visualDummyMode' => $visual_dummy ? 1 : 0,
            'padEmptyGrid' => $pad_empty ? 1 : 0,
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
            [],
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
            [],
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
