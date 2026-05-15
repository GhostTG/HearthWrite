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
    if (!function_exists('hw_ajax_get_chapter_comments')) {
        $kchw_hw_require_child_php('HearthWriteChapterDiscussion.php');
    }
    if (!function_exists('hw_story_hero_shortcode')) {
        $kchw_hw_require_child_php('HearthWriteStoryHeroShortcode.php');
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
        $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
        $visual_dummy = (defined('WP_DEBUG') && WP_DEBUG)
            || (defined('HW_COLLECTIONS_LOW_DATA_MODE') && HW_COLLECTIONS_LOW_DATA_MODE)
            || (defined('HW_EXPLORE_VISUAL_DUMMY') && HW_EXPLORE_VISUAL_DUMMY)
            || in_array($env, ['local', 'development'], true);
        $pad_empty = $visual_dummy
            || (defined('WP_DEBUG') && WP_DEBUG)
            || (defined('HW_EXPLORE_PAD_EMPTY') && HW_EXPLORE_PAD_EMPTY);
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
                    'clock' => '◷',
                    'calendar' => '◉',
                    'heart' => '♡',
                    'comment' => '💬',
                    'bookmark' => '⟡',
                ],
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

/**
 * Temporary chapter-reader source probe (remove after confirming live render path).
 * Injects HTML comment + visible banner immediately inside .hw-chapter-reader root.
 */
add_filter('the_content', static function ($content) {
    if (!is_singular('chapter') || strpos((string) $content, 'data-hw-chapter-layout-v1') === false) {
        return $content;
    }

    $child_php_active = defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP;
    $snippet_433_live = get_post_status(433) === 'publish';
    if ($child_php_active) {
        $php_source = 'child-theme:PHP/HearthWriteStoryHeroShortcode.php (KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true)';
    } elseif ($snippet_433_live) {
        $php_source = 'wpcode:snippet-433 (published; verify wpcode_snippets cache matches post_content)';
    } else {
        $php_source = 'child-theme:PHP/HearthWriteStoryHeroShortcode.php (WPCode #433 draft — functions.php bootstrap)';
    }

    $html_only = (string) $content;
    if (preg_match('/<style id="hw-chapter-reader-css">[\s\S]*?<\/style>/', $html_only)) {
        $html_only = preg_replace('/<style id="hw-chapter-reader-css">[\s\S]*?<\/style>/', '', $html_only, 1);
    }
    $has_polish_css = (bool) preg_match('/<style id="hw-chapter-reader-css">[\s\S]*Reader polish v2/', (string) $content);
    $has_progress_head = strpos($html_only, 'hw-chapter-progress-chrome__head') !== false;
    $has_distraction = strpos($html_only, 'data-hw-distraction-toggle') !== false;
    $has_reading_progress_label = strpos($html_only, 'READING PROGRESS') !== false;
    $inline_css_len = 0;
    if (preg_match('/<style id="hw-chapter-reader-css">([\s\S]*?)<\/style>/', (string) $content, $m)) {
        $inline_css_len = strlen($m[1]);
    }

    $enqueued_css = wp_style_is('kchw-hw-chapter-reader', 'enqueued') || wp_style_is('kchw-hw-chapter-reader', 'done');
    $enqueued_js = wp_script_is('kchw-hw-chapter-reader', 'enqueued') || wp_script_is('kchw-hw-chapter-reader', 'done');
    $wpcode_js = wp_script_is('hw-chapter-reader', 'enqueued') || wp_script_is('hw-chapter-reader', 'done');

    $css_handle_ver = '';
    if (wp_style_is('kchw-hw-chapter-reader', 'registered') || wp_style_is('kchw-hw-chapter-reader', 'enqueued')) {
        global $wp_styles;
        if (isset($wp_styles->registered['kchw-hw-chapter-reader'])) {
            $css_handle_ver = (string) $wp_styles->registered['kchw-hw-chapter-reader']->ver;
        }
    }

    $comment = sprintf(
        '<!-- HW CHAPTER READER SOURCE: %s | markup_progress_head=%s | markup_reading_progress=%s | markup_distraction=%s | inline_polish_v2=%s | inline_css_bytes=%d | enqueue_kchw_css=%s ver=%s | enqueue_kchw_js=%s | enqueue_wpcode_hw-chapter-reader_js=%s -->',
        $php_source,
        $has_progress_head ? 'yes' : 'no',
        $has_reading_progress_label ? 'yes' : 'no',
        $has_distraction ? 'yes' : 'no',
        $has_polish_css ? 'yes' : 'no',
        $inline_css_len,
        $enqueued_css ? 'yes' : 'no',
        $css_handle_ver,
        $enqueued_js ? 'yes' : 'no',
        $wpcode_js ? 'yes' : 'no'
    );

    $banner = sprintf(
        '<p class="hw-reader-source-probe" data-hw-reader-source-probe style="margin:0 0 14px;padding:10px 14px;border:2px dashed #f59e0b;border-radius:8px;background:rgba(120,53,15,0.35);color:#fff7ed;font:600 11px/1.45 ui-monospace,Consolas,monospace;">%s<br>progress_head=%s | reading_progress=%s | distraction=%s | inline_polish_v2=%s | inline_css=%s bytes | kchw CSS ver=%s<br><small>View page source for &lt;!-- HW CHAPTER READER SOURCE --&gt; comment.</small></p>',
        esc_html($php_source),
        $has_progress_head ? 'yes' : 'no',
        $has_distraction ? 'yes' : 'no',
        $has_reading_progress_label ? 'yes' : 'no',
        $has_polish_css ? 'yes' : 'no',
        (string) $inline_css_len,
        esc_html($css_handle_ver !== '' ? $css_handle_ver : 'n/a')
    );

    $replaced = preg_replace(
        '/(<div class="hw-chapter-reader"[^>]*>)/',
        $comment . '$1' . $banner,
        (string) $content,
        1
    );

    return is_string($replaced) ? $replaced : $content;
}, 99);
