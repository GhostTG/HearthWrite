<?php
/**
 * Explore REST (hw/v1), admin tools, enqueue, and React island shortcode.
 * Loaded by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteExploreQuery.php';
require_once __DIR__ . '/HearthWriteExploreSearch.php';
require_once __DIR__ . '/HearthWriteExploreRest.php';
require_once __DIR__ . '/HearthWriteExploreAdmin.php';

function hw_explore_sort_map() {
    // Public score family (Wave S / Wave 4) + catalog / utility sorts.
    // Direction pairs (title A–Z / Z–A, word count high/low) use one key + sort_dir.
    return [
        'momentum' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_momentum_score', 'order' => 'DESC'],
        'consistency' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_consistency_score', 'order' => 'DESC'],
        'popularity' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_popularity_score', 'order' => 'DESC'],
        'hidden_gem' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_hidden_gem_score', 'order' => 'DESC'],
        'bingeability' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_bingeability_score', 'order' => 'DESC'],
        'critical' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_critical_score', 'order' => 'DESC'],
        'acclaim' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_critical_score', 'order' => 'DESC'],
        'most_readers' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_story_unique_reader_count', 'order' => 'DESC'],
        'most_views' => ['orderby' => 'meta_value_num', 'meta_key' => 'total_views', 'order' => 'DESC'],
        'highest_rated' => ['orderby' => 'meta_value_num', 'meta_key' => 'rating_weighted', 'order' => 'DESC'],
        'most_followed' => ['orderby' => 'meta_value_num', 'meta_key' => 'follow_count', 'order' => 'DESC'],
        'recently_updated' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_last_updated_ts', 'order' => 'DESC'],
        'new' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_new_noteworthy_score', 'order' => 'DESC'],
        'fresh_ink' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_fresh_ink_score', 'order' => 'DESC'],
        'breakout' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_breakout_score', 'order' => 'DESC'],
        'most_shelved' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_reader_list_count', 'order' => 'DESC'],
        'completed' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_popularity_score', 'order' => 'DESC'],
        'weekend_reads' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_popularity_score', 'order' => 'DESC'],
        'published' => ['orderby' => 'date', 'order' => 'DESC'],
        'oldest' => ['orderby' => 'date', 'order' => 'ASC'],
        'title' => ['orderby' => 'title', 'order' => 'ASC'],
        'title_az' => ['orderby' => 'title', 'order' => 'ASC'],
        'title_za' => ['orderby' => 'title', 'order' => 'DESC'],
        'word_count' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_story_word_count_cached', 'order' => 'DESC'],
        'word_count_asc' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_story_word_count_cached', 'order' => 'ASC'],
        'chapters' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_story_published_chapter_count', 'order' => 'DESC'],
    ];
}

/**
 * Legacy direction-encoded keys → canonical sort + direction.
 *
 * @return array<string, array{0:string,1:string}>
 */
function hw_explore_sort_aliases() {
    return [
        'title_az' => ['title', 'ASC'],
        'title_za' => ['title', 'DESC'],
        'word_count_asc' => ['word_count', 'ASC'],
        'oldest' => ['published', 'ASC'],
    ];
}

/**
 * @param string $sort_by
 * @param string $sort_dir Optional ASC|DESC override.
 * @return array{0:string,1:string} Canonical sort key + ASC|DESC.
 */
function hw_explore_resolve_sort($sort_by, $sort_dir = '') {
    $sort_by = sanitize_key((string) $sort_by);
    $implied_dir = '';
    $aliases = hw_explore_sort_aliases();
    if (isset($aliases[$sort_by])) {
        $implied_dir = $aliases[$sort_by][1];
        $sort_by = $aliases[$sort_by][0];
    }
    $map = hw_explore_sort_map();
    if ($sort_by === '' || !isset($map[$sort_by])) {
        $sort_by = 'recently_updated';
    }
    $requested = strtoupper(sanitize_key((string) $sort_dir));
    if ($requested === 'ASC' || $requested === 'DESC') {
        return [$sort_by, $requested];
    }
    if ($implied_dir === 'ASC' || $implied_dir === 'DESC') {
        return [$sort_by, $implied_dir];
    }
    $fallback = strtoupper((string) ($map[$sort_by]['order'] ?? 'DESC'));
    return [$sort_by, ($fallback === 'ASC') ? 'ASC' : 'DESC'];
}

/**
 * Default direction for a canonical sort key (used when picking a Sort by option).
 */
function hw_explore_default_sort_dir($sort_by) {
    [, $dir] = hw_explore_resolve_sort($sort_by, '');
    return $dir;
}

function hw_explore_apply_meta_sort(array &$args, $meta_key, $direction = 'DESC') {
    $meta_key = sanitize_key((string) $meta_key);
    $direction = strtoupper((string) $direction) === 'ASC' ? 'ASC' : 'DESC';
    if ($meta_key === '') {
        return;
    }
    $args['meta_query'] = [
        'relation' => 'OR',
        'explore_sort_metric' => [
            'key' => $meta_key,
            'compare' => 'EXISTS',
            'type' => 'NUMERIC',
        ],
        'explore_sort_metric_missing' => [
            'key' => $meta_key,
            'compare' => 'NOT EXISTS',
        ],
    ];
    $args['orderby'] = [
        'explore_sort_metric' => $direction,
        'date' => 'DESC',
    ];
}

/**
 * Apply primary catalog/ranking sort, optionally with a ranking-lane secondary.
 *
 * @param array  $args     WP_Query args (by ref).
 * @param string $sort_by  Canonical sort key.
 * @param string $sort_dir ASC|DESC.
 * @param string $lane     Optional ranking lane when combined with a catalog sort.
 */
function hw_explore_apply_sort_to_args(array &$args, $sort_by, $sort_dir, $lane = '') {
    $sort_map = hw_explore_sort_map();
    [$sort_by, $sort_dir] = hw_explore_resolve_sort($sort_by, $sort_dir);
    $lane = sanitize_key((string) $lane);
    if ($lane === 'acclaim') {
        $lane = 'critical';
    }
    $sort_config = (array) ($sort_map[$sort_by] ?? []);
    $lane_config = ($lane !== '' && $lane !== $sort_by && isset($sort_map[$lane]))
        ? (array) $sort_map[$lane]
        : [];
    $lane_meta = sanitize_key((string) ($lane_config['meta_key'] ?? ''));
    $use_lane_secondary = $lane_meta !== ''
        && !empty($lane_config['orderby'])
        && $lane_config['orderby'] === 'meta_value_num';

    $primary_is_meta = !empty($sort_config['meta_key'])
        && !empty($sort_config['orderby'])
        && $sort_config['orderby'] === 'meta_value_num';

    if (($sort_by === 'new' || $lane === 'new') && function_exists('hw_explore_apply_new_noteworthy_age_gate')) {
        hw_explore_apply_new_noteworthy_age_gate($args);
    }
    /* Score sorts must not drop unscored stories (meta EXISTS becomes INNER JOIN).
       hw_explore_meta_sort_clauses() ranks scored first, unscored last. */
    $order = [];
    if ($primary_is_meta) {
        $order[] = ['meta', sanitize_key((string) $sort_config['meta_key']), $sort_dir];
        if ($use_lane_secondary) {
            $order[] = ['meta', $lane_meta, 'DESC'];
        }
        $order[] = ['col', 'modified', 'DESC'];
    } elseif (!empty($sort_config['orderby'])) {
        $primary = (string) $sort_config['orderby'];
        if ($use_lane_secondary && hw_explore_sort_column($primary) !== '') {
            $order[] = ['col', $primary, $sort_dir];
            $order[] = ['meta', $lane_meta, 'DESC'];
        } else {
            $args['orderby'] = $primary;
            $args['order'] = $sort_dir;
            return;
        }
    }
    if (!empty($order)) {
        /* Plain fallback order if the clauses filter is not running for some reason. */
        $args['orderby'] = 'modified';
        $args['order'] = 'DESC';
        $args['hw_explore_order'] = $order;
    }
}

/**
 * Posts column for a simple WP orderby name, or '' when not supported here.
 */
function hw_explore_sort_column($orderby) {
    $map = ['date' => 'post_date', 'modified' => 'post_modified', 'title' => 'post_title', 'ID' => 'ID'];
    return $map[(string) $orderby] ?? '';
}

/**
 * Explore polish pass (wash, search, presets, empty art). Revert:
 *   define('HW_EXPLORE_POLISH', false);
 * or add_filter('hw_explore_polish_enabled', '__return_false');
 */
function hw_explore_polish_enabled() {
    if (defined('HW_EXPLORE_POLISH')) {
        return (bool) HW_EXPLORE_POLISH;
    }
    return (bool) apply_filters('hw_explore_polish_enabled', true);
}

function hw_explore_wash_urls() {
    $theme_uri = get_stylesheet_directory_uri();
    $candidates = [
        'assets/backgrounds/hw-hearth-atmosphere.webp',
        'assets/backgrounds/hw-hearth-quiet-atmosphere.webp',
    ];
    foreach ($candidates as $rel) {
        $path = get_stylesheet_directory() . '/' . ltrim($rel, '/');
        if (is_readable($path)) {
            return [
                'atmosphere' => trailingslashit($theme_uri) . ltrim($rel, '/'),
                'mtime' => (string) filemtime($path),
            ];
        }
    }
    return ['atmosphere' => '', 'mtime' => ''];
}

function hw_explore_sort_labels() {
    return [
        'momentum' => __('Trending', 'default'),
        'breakout' => __('Breakout', 'default'),
        'consistency' => __('Consistency', 'default'),
        'popularity' => __('Popular', 'default'),
        'hidden_gem' => __('Hidden Gems', 'default'),
        'bingeability' => __('Bingeable', 'default'),
        'critical' => __('Critically Acclaimed', 'default'),
        'acclaim' => __('Critically Acclaimed', 'default'),
        'highest_rated' => __('Highest Rated', 'default'),
        'new' => __('New & Noteworthy', 'default'),
        'fresh_ink' => __('Fresh Ink', 'default'),
        'most_shelved' => __('Most Shelved', 'default'),
        'completed' => __('Completed', 'default'),
        'weekend_reads' => __('Weekend Reads', 'default'),
        'title' => __('Title', 'default'),
        'title_az' => __('Title', 'default'),
        'title_za' => __('Title', 'default'),
        'word_count' => __('Word count', 'default'),
        'word_count_asc' => __('Word count', 'default'),
        'chapters' => __('Chapters', 'default'),
        'published' => __('Published date', 'default'),
        'oldest' => __('Published date', 'default'),
        'recently_updated' => __('Last updated', 'default'),
        'most_followed' => __('Follows', 'default'),
        'most_readers' => __('Readers', 'default'),
        'most_views' => __('Views', 'default'),
    ];
}

/**
 * Suggested ranking lanes under Explore search (`sort` must exist in hw_explore_sort_map()).
 *
 * @return list<array{sort:string,label:string}>
 */
function hw_explore_suggested_lanes(): array {
    return [
        ['sort' => 'momentum', 'label' => __('Trending', 'default')],
        ['sort' => 'breakout', 'label' => __('Breakout', 'default')],
        ['sort' => 'popularity', 'label' => __('Popular', 'default')],
        ['sort' => 'completed', 'label' => __('Completed', 'default')],
        ['sort' => 'bingeability', 'label' => __('Bingeable', 'default')],
        ['sort' => 'hidden_gem', 'label' => __('Hidden Gems', 'default')],
        ['sort' => 'new', 'label' => __('New & Noteworthy', 'default')],
        ['sort' => 'fresh_ink', 'label' => __('Fresh Ink', 'default')],
        ['sort' => 'critical', 'label' => __('Critically Acclaimed', 'default')],
        ['sort' => 'consistency', 'label' => __('Consistently Updated', 'default')],
        ['sort' => 'most_shelved', 'label' => __('Most Shelved', 'default')],
        ['sort' => 'weekend_reads', 'label' => __('Weekend Reads', 'default')],
    ];
}

/**
 * Sort keys shown in ranking lanes (quick search).
 *
 * @return list<string>
 */
function hw_explore_simple_sort_options() {
    $keys = [];
    foreach (hw_explore_suggested_lanes() as $lane) {
        $key = sanitize_key((string) ($lane['sort'] ?? ''));
        if ($key === '' || !isset(hw_explore_sort_map()[$key])) {
            continue;
        }
        $keys[] = $key;
    }
    return array_values(array_unique($keys));
}

/**
 * Catalog / utility sorts for the Explore “Sort by” select.
 * Kept distinct from discovery ranking lanes so the dropdown is not a duplicate.
 *
 * @return list<string>
 */
function hw_explore_catalog_sort_options() {
    $preferred = [
        'title',
        'word_count',
        'chapters',
        'published',
        'recently_updated',
        'most_followed',
        'most_readers',
        'most_views',
    ];
    $map = hw_explore_sort_map();
    $out = [];
    foreach ($preferred as $key) {
        if (isset($map[$key])) {
            $out[] = $key;
        }
    }
    return $out;
}

function hw_explore_is_page() {
    static $cached = null;
    if ($cached !== null) return $cached;
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING) || !is_singular()) {
        $cached = false;
        return $cached;
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post) {
        $cached = false;
        return $cached;
    }
    $cached = has_shortcode((string) $post->post_content, 'hearthwrite_explore');
    return $cached;
}

function hw_explore_body_class($classes) {
    if (hw_explore_is_page()) {
        $classes[] = 'hw-explore-page';
    }
    return $classes;
}
add_filter('body_class', 'hw_explore_body_class');
add_action('wp', static function () { hw_explore_is_page(); }, 0);

function hw_explore_enqueue_assets() {
    if (
        (function_exists('hw_explore_react_shell_active') && hw_explore_react_shell_active())
        || (function_exists('hw_explore_react_enabled') && hw_explore_react_enabled())
    ) {
        return;
    }
    if (wp_style_is('kchw-hw-explore', 'enqueued') || wp_script_is('kchw-hw-explore', 'enqueued') || wp_style_is('kchw-hw-explore', 'registered') || wp_script_is('kchw-hw-explore', 'registered')) {
        return;
    }
    hw_homepage_enqueue_assets();
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;
    $css_file = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'CSS' . DIRECTORY_SEPARATOR . 'HearthWriteExplore.css';
    $js_file = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'JS' . DIRECTORY_SEPARATOR . 'HearthWriteExplore.js';
    $style_ver = file_exists($css_file) ? (string) filemtime($css_file) : HW_CORE_VERSION;
    $script_ver = file_exists($js_file) ? (string) filemtime($js_file) : HW_CORE_VERSION;
    wp_register_style('hw-explore-style', false, ['hw-homepage-style'], $style_ver);
    wp_enqueue_style('hw-explore-style');
    if (file_exists($css_file)) {
        $css = file_get_contents($css_file);
        if (is_string($css) && $css !== '') wp_add_inline_style('hw-explore-style', $css);
    }
    wp_register_script('hw-explore', false, ['wp-api-request'], $script_ver, true);
    wp_enqueue_script('hw-explore');
    if (file_exists($js_file)) {
        $js = file_get_contents($js_file);
        if (is_string($js) && $js !== '') wp_add_inline_script('hw-explore', $js);
    }
    $visual_dummy = (defined('HW_EXPLORE_VISUAL_DUMMY') && HW_EXPLORE_VISUAL_DUMMY)
        || (isset($_GET['hw_explore_dummy']) && (string) $_GET['hw_explore_dummy'] === '1'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
    $pad_empty_grid = $visual_dummy
        || (defined('HW_EXPLORE_PAD_EMPTY') && HW_EXPLORE_PAD_EMPTY)
        || (isset($_GET['hw_explore_pad']) && (string) $_GET['hw_explore_pad'] === '1'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
    wp_localize_script('hw-explore', 'HearthwriteExplore', [
        'storiesEndpoint' => esc_url_raw(rest_url('hw/v1/explore/stories')),
        'filtersEndpoint' => esc_url_raw(rest_url('hw/v1/explore/filters')),
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('hw_story_nonce'),
        'restNonce' => wp_create_nonce('wp_rest'),
        'loggedIn' => is_user_logged_in() ? 1 : 0,
        'visualDummyMode' => $visual_dummy ? 1 : 0,
        'padEmptyGrid' => $pad_empty_grid ? 1 : 0,
        'polishEnabled' => hw_explore_polish_enabled() ? 1 : 0,
        'defaultSort' => hw_explore_polish_enabled() ? 'momentum' : 'most_readers',
        'debug' => (defined('WP_DEBUG') && WP_DEBUG) ? 1 : 0,
        'seo' => function_exists('hw_seo_client_payload')
            ? array_merge(hw_seo_client_payload(hw_seo_explore_sort_title_labels()), [
                'baseTitle' => __('Explore Web Serials', 'default'),
                'searchPrefix' => __('Search: %s', 'default'),
                'webSerials' => __('Web Serials', 'default'),
            ])
            : [],
    ]);
}

function hw_explore_shortcode($atts = []) {
    if (function_exists('hw_explore_render_react_island')) {
        return hw_explore_render_react_island();
    }
    return '';
}
add_shortcode('hearthwrite_explore', 'hw_explore_shortcode');

add_action('init', 'hw_explore_reclass_genre_terms_as_tags', 27);

add_filter('posts_clauses', 'hw_explore_meta_sort_clauses', 20, 2);

add_filter('posts_where', 'hw_explore_probe_where', 20, 2);

add_action('admin_init', static function () {
    if (!is_admin() || !hw_explore_diag_enabled()) return;
    hw_explore_run_diagnostics(true);
});

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/explore/stories', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'hw_explore_rest_get_stories',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('hw/v1', '/explore/filters', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'hw_explore_rest_get_filter_schema',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('hw/v1', '/explore/suggest', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'hw_explore_rest_suggest',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('hw/v1', '/explore/recipes', [
        [
            'methods' => WP_REST_Server::READABLE,
            'callback' => 'hw_explore_rest_get_recipes',
            'permission_callback' => static function () {
                return is_user_logged_in();
            },
        ],
        [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => 'hw_explore_rest_create_recipe',
            'permission_callback' => static function () {
                return is_user_logged_in();
            },
        ],
    ]);
    register_rest_route('hw/v1', '/explore/recipes/(?P<id>[a-zA-Z0-9_-]+)', [
        'methods' => WP_REST_Server::DELETABLE,
        'callback' => 'hw_explore_rest_delete_recipe',
        'permission_callback' => static function () {
            return is_user_logged_in();
        },
    ]);
    register_rest_route('hw/v1', '/explore/diagnostic', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function () {
            if (!hw_explore_diag_enabled()) {
                return new WP_Error('forbidden', __('Forbidden', 'default'), ['status' => 403]);
            }
            return rest_ensure_response(hw_explore_run_diagnostics(true));
        },
        'permission_callback' => static function () {
            return current_user_can('manage_options');
        },
    ]);
});

/**
 * HTTP cache hints for Explore REST.
 *
 * Filters are shared and already transient-backed. Stories are personalized for
 * logged-in readers (Want-to-Read), so only guests get a short public cache.
 */
add_filter('rest_post_dispatch', static function ($response, $server, $request) {
    if (!($response instanceof WP_REST_Response) || !($request instanceof WP_REST_Request)) {
        return $response;
    }
    $route = (string) $request->get_route();
    if ($route === '/hw/v1/explore/filters') {
        $response->header('Cache-Control', 'public, max-age=300');
        return $response;
    }
    if ($route === '/hw/v1/explore/stories') {
        if (is_user_logged_in()) {
            $response->header('Cache-Control', 'private, no-store');
        } else {
            $response->header('Cache-Control', 'public, max-age=60');
        }
    }
    return $response;
}, 10, 3);

add_action('admin_post_hw_explore_backfill', 'hw_explore_admin_backfill_action');

add_action('admin_post_hw_explore_assign_missing_primary', 'hw_explore_admin_assign_missing_primary_action');

add_action('admin_menu', 'hw_explore_admin_menu');

if (!function_exists('hw_explore_genre_url')) {
    /**
     * Build the Explore URL pre-filtered to a genre slug.
     *
     * @param string $slug
     * @return string
     */
    function hw_explore_genre_url($slug) {
        $base = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('explore', '/explore/')
            : home_url('/explore/');
        $slug = sanitize_title((string) $slug);
        if ($slug === '') {
            return (string) $base;
        }
        return (string) add_query_arg(['genre' => $slug], $base);
    }
}

if (!function_exists('hw_explore_filter_genre_term_link')) {
    /**
     * Route all frontend genre taxonomy links directly to Explore with ?genre=<slug>.
     *
     * @param string|WP_Error $termlink
     * @param WP_Term         $term
     * @param string          $taxonomy
     * @return string|WP_Error
     */
    function hw_explore_filter_genre_term_link($termlink, $term, $taxonomy) {
        if (is_admin() || !($term instanceof WP_Term)) {
            return $termlink;
        }
        if (!in_array((string) $taxonomy, ['genre', 'story_genre'], true)) {
            return $termlink;
        }
        return hw_explore_genre_url($term->slug);
    }
}
add_filter('term_link', 'hw_explore_filter_genre_term_link', 10, 3);

if (!function_exists('hw_explore_redirect_genre_archive')) {
    /**
     * Redirect direct /genre/<slug>/ archive visits to Explore with ?genre=<slug>.
     * @return void
     */
    function hw_explore_redirect_genre_archive() {
        if (is_admin() || !is_tax(['genre', 'story_genre'])) {
            return;
        }
        $term = get_queried_object();
        $slug = ($term instanceof WP_Term) ? (string) $term->slug : '';
        wp_safe_redirect(hw_explore_genre_url($slug), 301);
        exit;
    }
}
add_action('template_redirect', 'hw_explore_redirect_genre_archive', 5);

if (!function_exists('hw_explore_tag_url')) {
    /**
     * Build the Explore URL pre-filtered to a story_tag slug.
     *
     * @param string $slug
     * @return string
     */
    function hw_explore_tag_url($slug) {
        $base = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('explore', '/explore/')
            : home_url('/explore/');
        $slug = sanitize_title((string) $slug);
        if ($slug === '') {
            return (string) $base;
        }
        return (string) add_query_arg(['tags' => $slug], $base);
    }
}

if (!function_exists('hw_explore_filter_tag_term_link')) {
    /**
     * Route frontend story_tag taxonomy links directly to Explore with ?tags=<slug>.
     *
     * @param string|WP_Error $termlink
     * @param WP_Term         $term
     * @param string          $taxonomy
     * @return string|WP_Error
     */
    function hw_explore_filter_tag_term_link($termlink, $term, $taxonomy) {
        if (is_admin() || !($term instanceof WP_Term)) {
            return $termlink;
        }
        if ((string) $taxonomy !== 'story_tag') {
            return $termlink;
        }
        return hw_explore_tag_url($term->slug);
    }
}
add_filter('term_link', 'hw_explore_filter_tag_term_link', 10, 3);

if (!function_exists('hw_explore_redirect_tag_archive')) {
    /**
     * Redirect direct /story-tag/<slug>/ archive visits to Explore with ?tags=<slug>.
     * @return void
     */
    function hw_explore_redirect_tag_archive() {
        if (is_admin() || !is_tax('story_tag')) {
            return;
        }
        $term = get_queried_object();
        $slug = ($term instanceof WP_Term) ? (string) $term->slug : '';
        wp_safe_redirect(hw_explore_tag_url($slug), 301);
        exit;
    }
}
add_action('template_redirect', 'hw_explore_redirect_tag_archive', 5);
