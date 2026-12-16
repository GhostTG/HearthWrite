<?php
/**
 * Collections hub shortcode, archive routes, genre helpers, and React island.
 * Loaded by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   COLLECTIONS PAGE (SHORTCODE) — snapshot-driven UI
============================================================ */

function hw_collections_is_bleed_page() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        $cached = false;
        return $cached;
    }
    if (!is_singular()) {
        $cached = false;
        return $cached;
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post) {
        $cached = false;
        return $cached;
    }
    $cached = has_shortcode((string) $post->post_content, 'hearthwrite_collections');
    return $cached;
}

function hw_collections_body_class_bleed($classes) {
    if (hw_collections_is_bleed_page() || hw_collection_archive_is_request()) {
        /* Collections uses hw-collections-page + fixed global nav — not hw-homepage-bleed (avoids absolute header + dual body gradients). */
        $classes[] = 'hw-collections-page';
    }
    return $classes;
}
add_filter('body_class', 'hw_collections_body_class_bleed');
add_action('wp', static function () {
    hw_collections_is_bleed_page();
}, 0);

function hw_collection_archive_register_routes() {
    add_rewrite_rule('^collections/([^/]+)/page/([0-9]+)/?$', 'index.php?hw_collection_slug=$matches[1]&hwca_page=$matches[2]', 'top');
    add_rewrite_rule('^collections/([^/]+)/?$', 'index.php?hw_collection_slug=$matches[1]', 'top');
}
add_action('init', 'hw_collection_archive_register_routes', 9);

function hw_collection_archive_query_vars($vars) {
    $vars[] = 'hw_collection_slug';
    $vars[] = 'hwca_page';
    return $vars;
}
add_filter('query_vars', 'hw_collection_archive_query_vars');

function hw_collection_archive_slug_from_request_path() {
    $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '';
    if ($uri === '') {
        return '';
    }
    $path = (string) wp_parse_url($uri, PHP_URL_PATH);
    if ($path === '') {
        return '';
    }
    $home_path = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
    $home_path = trim($home_path, '/');
    if ($home_path !== '' && strpos(trim($path, '/'), $home_path . '/') === 0) {
        $path = substr(trim($path, '/'), strlen($home_path) + 1);
        $path = '/' . $path;
    }
    if (!preg_match('#^/collections/([^/]+)(?:/page/([0-9]+))?/?$#i', $path, $m)) {
        return '';
    }
    return sanitize_title((string) ($m[1] ?? ''));
}

function hw_collection_archive_parse_request($wp) {
    if (!($wp instanceof WP)) {
        return;
    }
    $slug = isset($wp->query_vars['hw_collection_slug']) ? sanitize_title((string) $wp->query_vars['hw_collection_slug']) : '';
    if ($slug === '') {
        $slug = hw_collection_archive_slug_from_request_path();
        if ($slug !== '') {
            $wp->query_vars['hw_collection_slug'] = $slug;
            $wp->query_vars['name'] = '';
            $wp->query_vars['pagename'] = '';
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination query parameter.
            if (isset($_GET['page']) && absint($_GET['page']) > 0) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination query parameter.
                $wp->query_vars['hwca_page'] = absint($_GET['page']);
            }
        }
    }
}
add_action('parse_request', 'hw_collection_archive_parse_request', 0);

function hw_collection_archive_disable_canonical($redirect_url, $requested_url) {
    if (get_query_var('hw_collection_slug') !== '' || hw_collection_archive_slug_from_request_path() !== '') {
        return false;
    }
    return $redirect_url;
}
add_filter('redirect_canonical', 'hw_collection_archive_disable_canonical', 10, 2);

function hw_collection_archive_maybe_flush_rewrite() {
    $ver = '3';
    $opt = 'hw_collection_archive_rewrite_version';
    if ((string) get_option($opt, '') === $ver) {
        return;
    }
    hw_collection_archive_register_routes();
    flush_rewrite_rules(false);
    update_option($opt, $ver, false);
}
add_action('init', 'hw_collection_archive_maybe_flush_rewrite', 99);

function hw_collections_route_slug_map() {
    return [
        'critically-acclaimed' => 'critically-acclaimed',
        'rising-stories' => 'consistently-updated',
        'consistency' => 'consistently-updated',
        'consistency-stories' => 'consistently-updated',
        'hidden-gems' => 'hidden-gems',
        'popular' => 'most-popular',
        'most-popular' => 'most-popular',
        'bingeable' => 'bingeable',
        'fandom' => 'strongest-fans',
        'strongest-fandoms' => 'strongest-fans',
        'strongest-fans' => 'strongest-fans',
        'consistent' => 'consistently-updated',
        'consistently-updated' => 'consistently-updated',
        'new' => 'new-noteworthy',
        'new-noteworthy' => 'new-noteworthy',
        'trending' => 'trending',
    ];
}

function hw_collections_full_archive_url($slug) {
    $slug = sanitize_title((string) $slug);
    $map = hw_collections_route_slug_map();
    $target = isset($map[$slug]) ? $map[$slug] : $slug;
    return home_url('/collections/' . rawurlencode($target) . '/');
}

function hw_explore_base_url() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $fallback = home_url('/explore/');
    $pages = get_posts([
        'post_type' => 'page',
        'post_status' => 'publish',
        'posts_per_page' => 120,
        'orderby' => 'menu_order title',
        'order' => 'ASC',
    ]);
    foreach ((array) $pages as $p) {
        if (!($p instanceof WP_Post)) {
            continue;
        }
        if (has_shortcode((string) $p->post_content, 'hearthwrite_explore')) {
            $url = get_permalink((int) $p->ID);
            if (is_string($url) && $url !== '') {
                $cached = $url;
                return $cached;
            }
        }
    }
    $cached = $fallback;
    return $cached;
}

function hw_collections_enqueue_assets() {
    if ((function_exists('hw_collections_react_shell_active') && hw_collections_react_shell_active()) || (function_exists('hw_collections_react_enabled') && hw_collections_react_enabled())) {
        return;
    }
    if (wp_style_is('kchw-hw-collections', 'enqueued') || wp_script_is('kchw-hw-collections', 'enqueued') || wp_style_is('kchw-hw-collections', 'registered') || wp_script_is('kchw-hw-collections', 'registered')) {
        return;
    }
    hw_homepage_enqueue_assets();
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;
    $base = dirname(__DIR__, 2);
    $css_path = $base . DIRECTORY_SEPARATOR . 'CSS' . DIRECTORY_SEPARATOR . 'HearthWriteCollections.css';
    if (file_exists($css_path) && is_readable($css_path)) {
        $css = file_get_contents($css_path);
        if (is_string($css) && $css !== '') {
            wp_add_inline_style('hw-homepage-style', $css);
        }
    }
    $js_path = $base . DIRECTORY_SEPARATOR . 'JS' . DIRECTORY_SEPARATOR . 'HearthWriteCollections.js';
    $js_ver = file_exists($js_path) ? (string) filemtime($js_path) : HW_CORE_VERSION;
    wp_register_script('hw-collections', '', [], $js_ver, true);
    wp_enqueue_script('hw-collections');
    if (file_exists($js_path) && is_readable($js_path)) {
        $js = file_get_contents($js_path);
        if (is_string($js) && $js !== '') {
            wp_add_inline_script('hw-collections', $js);
        }
    }
}

function hw_collections_genre_slugs_ordered() {
    return ['fantasy', 'sci_fi', 'romance', 'mystery', 'thriller', 'horror', 'adventure', 'action', 'drama', 'comedy'];
}

function hw_collections_genre_label($slug) {
    $slug = sanitize_key((string) $slug);
    $map = [
        'fantasy' => __('Fantasy', 'default'),
        'sci_fi' => __('Science Fiction', 'default'),
        'romance' => __('Romance', 'default'),
        'mystery' => __('Mystery', 'default'),
        'thriller' => __('Thriller', 'default'),
        'horror' => __('Horror', 'default'),
        'adventure' => __('Adventure', 'default'),
        'action' => __('Action', 'default'),
        'drama' => __('Drama', 'default'),
        'comedy' => __('Comedy', 'default'),
    ];
    return isset($map[$slug]) ? $map[$slug] : ucwords(str_replace('_', ' ', $slug));
}

/**
 * Icon pack name for hw_icon() — matches HearthWriteIconsPack.php genre-* keys.
 */
function hw_collections_genre_icon_name($bucket_slug) {
    $bucket_slug = sanitize_key((string) $bucket_slug);
    $map = [
        'fantasy' => 'genre-fantasy',
        'sci_fi' => 'genre-sci-fi',
        'romance' => 'genre-romance',
        'mystery' => 'genre-mystery',
        'thriller' => 'genre-thriller',
        'horror' => 'genre-horror',
        'adventure' => 'genre-adventure',
        'action' => 'genre-action',
        'drama' => 'genre-drama',
        'comedy' => 'genre-comedy',
    ];
    return $map[$bucket_slug] ?? 'genre-fantasy';
}

function hw_collections_genre_spotlight_blurb($bucket_slug) {
    $bucket_slug = sanitize_key((string) $bucket_slug);
    $map = [
        'fantasy' => __('Arcane worlds, mythic stakes, and ember-bright quests.', 'default'),
        'sci_fi' => __('Future tech, strange skies, and stories that bend physics.', 'default'),
        'romance' => __('Heart-first journeys—tension, tenderness, and slow-burn heat.', 'default'),
        'mystery' => __('Clues in the margins, secrets in plain sight, twists you earn.', 'default'),
        'thriller' => __('Clock-ticking stakes, moral gray zones, and relentless momentum.', 'default'),
        'horror' => __('Dread, atmosphere, and the kind of quiet that screams.', 'default'),
        'adventure' => __('Wide maps, bold crews, and chapters that feel like expeditions.', 'default'),
        'action' => __('Impact, velocity, and set-pieces that hit like forge hammers.', 'default'),
        'drama' => __('Human stakes, messy choices, and emotional truth under pressure.', 'default'),
        'comedy' => __('Wit, warmth, and chaos—laugh lines sharpened like blades.', 'default'),
    ];
    return $map[$bucket_slug] ?? '';
}

/**
 * First matching genre archive link for a collections bucket key.
 */
function hw_collections_genre_archive_url($bucket_slug) {
    $bucket_slug = sanitize_key((string) $bucket_slug);
    $candidates = [
        'fantasy' => 'fantasy',
        'sci_fi' => 'science-fiction',
        'romance' => 'romance',
        'mystery' => 'mystery',
        'thriller' => 'thriller',
        'horror' => 'horror',
        'adventure' => 'adventure',
        'action' => 'action',
        'drama' => 'drama',
        'comedy' => 'comedy',
    ];
    $genre = $candidates[$bucket_slug] ?? $bucket_slug;
    if ($genre === '') {
        return '';
    }
    $base = hw_explore_base_url();
    return (string) add_query_arg(['genre' => $genre], $base);
}

/**
 * Aggregate shelf stats from story IDs already chosen by snapshot (no ranking recompute).
 *
 * @param int[] $story_ids
 * @return array{readers:int,growth_7d:int,avg_rating:float,chapters_7d:int}
 */
function hw_collections_genre_shelf_stats(array $story_ids) {
    $story_ids = array_values(array_filter(array_map('absint', (array) $story_ids)));
    $readers = 0;
    $growth_7d = 0;
    $rating_num = 0.0;
    $rating_den = 0;
    foreach ($story_ids as $sid) {
        if ($sid <= 0) {
            continue;
        }
        $readers += (int) get_post_meta($sid, 'hw_story_unique_reader_count', true);
        $growth_7d += (int) get_post_meta($sid, 'hw_recent_unique_reader_count_7d', true);
        $rc = (int) get_post_meta($sid, 'rating_count', true);
        $rw = (float) get_post_meta($sid, 'rating_weighted', true);
        if ($rc > 0) {
            $rating_num += $rw * $rc;
            $rating_den += $rc;
        }
    }
    $avg_rating = $rating_den > 0 ? $rating_num / $rating_den : 0.0;
    $chapters_7d = hw_collections_chapters_published_7d_for_stories($story_ids);
    return [
        'readers' => $readers,
        'growth_7d' => $growth_7d,
        'avg_rating' => $avg_rating,
        'chapters_7d' => $chapters_7d,
    ];
}

function hw_collections_chapters_published_7d_for_stories(array $story_ids) {
    global $wpdb;
    $story_ids = array_values(array_filter(array_map('absint', (array) $story_ids)));
    if (empty($story_ids) || !isset($wpdb->posts)) {
        return 0;
    }
    $story_ids = array_slice($story_ids, 0, 100);
    $since_gmt = gmdate('Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS);
    $in = implode(',', array_fill(0, count($story_ids), '%d'));
    $args = array_merge([$wpdb->posts, $wpdb->postmeta, $since_gmt], $story_ids);
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() placeholder list built with array_fill('%d'); all values bound via prepare().
    $count = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(DISTINCT p.ID) FROM %i p
            INNER JOIN %i m ON p.ID = m.post_id
            WHERE p.post_type = 'chapter' AND p.post_status = 'publish'
            AND p.post_date_gmt >= %s
            AND m.meta_key = 'story' AND CAST(m.meta_value AS UNSIGNED) IN ({$in})",
            $args
        )
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
    return $count;
}

function hw_collections_load_php_render() {
    static $loaded = false;
    if ($loaded || function_exists('hw_collections_shortcode_php')) {
        $loaded = true;
        return;
    }
    $path = __DIR__ . '/HearthWriteCollectionsRender.php';
    if (is_readable($path)) {
        require_once $path;
    }
    $loaded = true;
}

function hw_collections_shortcode($atts = []) {
    if (function_exists('hw_collections_react_enabled') && hw_collections_react_enabled()
        && function_exists('hw_collections_render_react_island')) {
        return hw_collections_render_react_island();
    }
    hw_collections_load_php_render();
    if (function_exists('hw_collections_shortcode_php')) {
        return hw_collections_shortcode_php($atts);
    }
    return '';
}
add_shortcode('hearthwrite_collections', 'hw_collections_shortcode');

function hw_collection_archive_config_map() {
    return [
        'critically-acclaimed' => [
            'snapshot_key' => 'critically_acclaimed_ids',
            'title' => __('Critically Acclaimed', 'default'),
            'explanation' => __('Public score family: Critically Acclaimed (critical).', 'default'),
        ],
        'rising-stories' => [
            'snapshot_key' => 'consistently_updated_ids',
            'title' => __('Consistency', 'default'),
            'explanation' => __('Public score family: Consistency (hw_consistency_score) — last-update recency + recent opens/completions, not publish cadence.', 'default'),
        ],
        'hidden-gems' => [
            'snapshot_key' => 'hidden_gem_ids',
            'title' => __('Hidden Gems', 'default'),
            'explanation' => __('Public score family: Hidden Gem.', 'default'),
        ],
        'most-popular' => [
            'snapshot_key' => 'popular_ids',
            'title' => __('Popular', 'default'),
            'explanation' => __('Public score family: Popular.', 'default'),
        ],
        'bingeable' => [
            'snapshot_key' => 'bingeable_ids',
            'title' => __('Bingeable', 'default'),
            'explanation' => __('Public score family: Bingeable.', 'default'),
        ],
        'strongest-fans' => [
            'snapshot_key' => 'strongest_fandom_ids',
            'title' => __('Strongest Fans', 'default'),
            'explanation' => __('Public score family: Strongest Fans (hw_fandom_score).', 'default'),
        ],
        'strongest-fandoms' => [
            'snapshot_key' => 'strongest_fandom_ids',
            'title' => __('Strongest Fans', 'default'),
            'explanation' => __('Legacy slug alias for Strongest Fans (same snapshot_key).', 'default'),
        ],
        'consistently-updated' => [
            'snapshot_key' => 'consistently_updated_ids',
            'title' => __('Consistently Updated', 'default'),
            'explanation' => __('Ordered by hw_consistency_score (update recency half-life + recent activity / audience), not publish schedule.', 'default'),
        ],
        'new-noteworthy' => [
            'snapshot_key' => 'new_noteworthy_ids',
            'title' => __('New & Noteworthy', 'default'),
            'explanation' => __('Ordered by hw_new_noteworthy_score; Collections primary shelf skips titles older than the shared max-age gate.', 'default'),
        ],
        'trending' => [
            'snapshot_key' => 'trending_ids',
            'title' => __('Trending', 'default'),
            'explanation' => __('What readers are jumping into right now.', 'default'),
        ],
    ];
}

/**
 * Match Collections hub shelves: no real upload → empty cover + shared cloth colours
 * (never via.placeholder.com). ClothFace / H3_CLOTH_FALLBACK on the React hub.
 *
 * @param list<array<string,mixed>> $stories
 * @return list<array<string,mixed>>
 */
function hw_collection_archive_apply_kit_covers(array $stories) {
    $out = [];
    foreach ($stories as $story) {
        if (!is_array($story)) {
            continue;
        }
        $sid = absint($story['id'] ?? 0);
        $cover = (string) ($story['cover'] ?? '');
        $has_real = $sid > 0 && (
            function_exists('hw_spine_cover_attachment')
                ? hw_spine_cover_attachment($sid) > 0
                : has_post_thumbnail($sid)
        );
        if ($has_real && $cover !== '' && (
            stripos($cover, 'via.placeholder.com') !== false
            || stripos($cover, 'generic-book') !== false
        )) {
            $has_real = false;
        }
        if (!$has_real) {
            $story['cover'] = '';
            // Shared kit cloth palette (hw_home_h3_cloth) — no inline hex literals here.
            if (function_exists('hw_home_h3_cloth')) {
                $slug = $sid > 0 ? (string) get_post_field('post_name', $sid) : '';
                if ($slug === '') {
                    $slug = $sid > 0 ? ('story-' . $sid) : 'hearthwrite';
                }
                $story['cloth'] = hw_home_h3_cloth($slug);
            }
        }
        $out[] = $story;
    }
    return $out;
}

function hw_collection_archive_is_request() {
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        return false;
    }
    return (string) get_query_var('hw_collection_slug') !== '';
}

function hw_collection_archive_sort_options() {
    return [
        'default' => __('Default Ranking', 'default'),
        'highest-rated' => __('Highest Rated', 'default'),
        'most-readers' => __('Most Readers', 'default'),
        'most-views' => __('Most Views', 'default'),
        'most-followed' => __('Most Followed', 'default'),
        'recently-updated' => __('Recently Updated', 'default'),
    ];
}

function hw_collection_archive_normalize_sort($raw) {
    $sort = sanitize_key(str_replace('_', '-', (string) $raw));
    $opts = hw_collection_archive_sort_options();
    return isset($opts[$sort]) ? $sort : 'default';
}

function hw_collection_archive_enqueue_assets() {
    /* Homepage card CSS + archive sheet/JS come from functions.php on
     * collection routes / [hearthwrite_collection_archive]. Do not pull the
     * Collections hub sheet or genre-tab JS. Reader palette tokens are needed
     * so cloth imprint / --hw-rp-* resolve like hub shelves. The html class
     * and palette boot are hw_reader_palette_boot_front(). */
    if (function_exists('hw_enqueue_design_tokens')) {
        hw_enqueue_design_tokens();
    }
}

function hw_collection_archive_render($slug, array $args = []) {
    $cfg_map = hw_collection_archive_config_map();
    $slug = sanitize_title((string) $slug);
    if (!isset($cfg_map[$slug])) {
        return '<p class="hw-ca__empty">' . esc_html__('Unknown collection slug.', 'default') . '</p>';
    }
    $cfg = $cfg_map[$slug];
    $snapshot = hw_collections_get_snapshot();
    $snap_key = isset($cfg['snapshot_key']) ? (string) $cfg['snapshot_key'] : '';
    $ids = ($snap_key !== '' && isset($snapshot[$snap_key]) && is_array($snapshot[$snap_key]))
        ? array_values(array_filter(array_map('absint', $snapshot[$snap_key])))
        : [];

    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only archive filter/sort/pagination query parameters.
    $q = isset($_GET['q']) ? sanitize_text_field(wp_unslash((string) $_GET['q'])) : '';
    if ($q === '' && isset($_GET['hwca_q'])) {
        $q = sanitize_text_field(wp_unslash((string) $_GET['hwca_q']));
    }
    $sort_raw = isset($_GET['sort']) ? sanitize_key(wp_unslash((string) $_GET['sort'])) : '';
    if ($sort_raw === '' && isset($_GET['hwca_sort'])) {
        $sort_raw = sanitize_key(wp_unslash((string) $_GET['hwca_sort']));
    }
    $sort = hw_collection_archive_normalize_sort($sort_raw !== '' ? $sort_raw : 'default');

    $page = max(1, (int) ($args['page'] ?? 1));
    if (isset($_GET['page']) && absint($_GET['page']) > 0) {
        $page = absint($_GET['page']);
    }
    if (isset($_GET['hwca_page']) && absint($_GET['hwca_page']) > 0) {
        $page = absint($_GET['hwca_page']);
    }
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    $per_page = 24;
    $sort_opts = hw_collection_archive_sort_options();

    $filtered_ids = $ids;
    if ($q !== '') {
        $needle = function_exists('mb_strtolower') ? mb_strtolower($q) : strtolower($q);
        $filtered_ids = array_values(array_filter($filtered_ids, static function ($sid) use ($needle) {
            $title = (string) get_the_title((int) $sid);
            $hay = function_exists('mb_strtolower') ? mb_strtolower($title) : strtolower($title);
            return $needle === '' || strpos($hay, $needle) !== false;
        }));
    }

    $total = count($filtered_ids);
    $total_pages = max(1, (int) ceil($total / $per_page));
    if ($page > $total_pages) $page = $total_pages;
    $stories = [];

    if (!empty($filtered_ids)) {
        if ($sort === 'default') {
            $slice = array_slice($filtered_ids, ($page - 1) * $per_page, $per_page);
            $stories = hw_home_hydrate_snapshot_ids($slice, $per_page);
        } else {
            $query_args = [
                'post_type' => 'story',
                'post_status' => 'publish',
                'post__in' => $filtered_ids,
                'posts_per_page' => $per_page,
                'paged' => $page,
                'ignore_sticky_posts' => true,
                'no_found_rows' => false,
            ];
            if ($sort === 'highest-rated') {
                $query_args['meta_key'] = 'rating_weighted';
                $query_args['orderby'] = 'meta_value_num';
                $query_args['order'] = 'DESC';
            } elseif ($sort === 'most-readers') {
                $query_args['meta_key'] = 'hw_story_unique_reader_count';
                $query_args['orderby'] = 'meta_value_num';
                $query_args['order'] = 'DESC';
            } elseif ($sort === 'most-views') {
                $query_args['meta_key'] = 'total_views';
                $query_args['orderby'] = 'meta_value_num';
                $query_args['order'] = 'DESC';
            } elseif ($sort === 'most-followed') {
                $query_args['meta_key'] = 'follow_count';
                $query_args['orderby'] = 'meta_value_num';
                $query_args['order'] = 'DESC';
            } elseif ($sort === 'recently-updated') {
                $query_args['orderby'] = 'modified';
                $query_args['order'] = 'DESC';
            }
            $query = new WP_Query($query_args);
            foreach ((array) $query->posts as $p) {
                if ($p instanceof WP_Post) {
                    $card = hw_home_get_story_card_data((int) $p->ID);
                    if (is_array($card) && !empty($card['id'])) $stories[] = $card;
                }
            }
            $total = (int) $query->found_posts;
            $total_pages = max(1, (int) $query->max_num_pages);
        }
        $stories = hw_collection_archive_apply_kit_covers($stories);
    }

    $base_url = isset($args['base_url']) ? (string) $args['base_url'] : get_permalink(get_the_ID() ?: 0);
    if (!$base_url) $base_url = home_url('/collections/' . rawurlencode($slug) . '/');
    $base_args = [];
    if ($q !== '') $base_args['q'] = $q;
    if ($sort !== 'default') $base_args['sort'] = $sort;

    $rank_offset = ($sort === 'default') ? (($page - 1) * $per_page) : 0;
    ob_start(); ?>
    <section class="hw-collection-archive hw-ca lib" data-hw-collection-archive>
        <div class="lib-top hw-collection-archive__head">
            <h1 class="lib-h1"><?php echo esc_html((string) $cfg['title']); ?></h1>
        </div>

        <form class="lib-slab hw-collection-archive__toolbar hw-ca__tray" method="get" action="<?php echo esc_url($base_url); ?>">
            <label class="hw-ca__search">
                <span class="screen-reader-text"><?php echo esc_html__('Search this collection', 'default'); ?></span>
                <input type="search" name="q" value="<?php echo esc_attr($q); ?>" placeholder="<?php echo esc_attr__('Search titles', 'default'); ?>">
            </label>
            <label class="hw-ca__sort">
                <span class="screen-reader-text"><?php echo esc_html__('Sort', 'default'); ?></span>
                <select name="sort">
                    <?php foreach ($sort_opts as $k => $label) : ?>
                        <option value="<?php echo esc_attr($k); ?>"<?php selected($sort, $k); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>

        <?php if (empty($stories)) : ?>
            <p class="hw-ca__empty"><?php echo esc_html__('No stories found in this collection.', 'default'); ?></p>
        <?php else : ?>
            <div class="hw-ca__shelf">
                <?php foreach ($stories as $i => $story) :
                    if (!is_array($story)) {
                        continue;
                    }
                    $rank = ($sort === 'default') ? ($rank_offset + $i + 1) : 0;
                    $cover = (string) ($story['cover'] ?? '');
                    $cloth = function_exists('hw_home_card_cloth_style') ? hw_home_card_cloth_style($story) : '';
                    $title = (string) ($story['title'] ?? '');
                    $url = (string) ($story['url'] ?? '');
                    $author = (string) ($story['author'] ?? '');
                    $book_name = $title !== '' ? $title : __('Story', 'default');
                    if ($rank > 0) {
                        $book_name = sprintf(
                            /* translators: 1: story title, 2: snapshot rank */
                            __('%1$s, rank %2$d', 'default'),
                            $book_name,
                            $rank
                        );
                    }
                    ?>
                    <article class="hw-ca__card">
                        <a class="hw-ca__book" href="<?php echo esc_url($url); ?>" aria-label="<?php echo esc_attr($book_name); ?>">
                            <span class="hw-ca__cover md-well<?php echo $cover === '' ? ' is-cloth' : ''; ?>"<?php echo $cloth !== '' && $cover === '' ? ' style="' . esc_attr($cloth) . '"' : ''; ?>>
                                <?php if ($cover !== '') : ?>
                                    <img src="<?php echo esc_url($cover); ?>" alt="" width="160" height="240" loading="lazy" decoding="async" />
                                <?php else : ?>
                                    <span class="hw-ca__vessel" aria-hidden="true"></span>
                                <?php endif; ?>
                                <?php if ($rank > 0) : ?><span class="hw-ca__rank"><?php echo esc_html((string) $rank); ?></span><?php endif; ?>
                            </span>
                            <span class="hw-ca__plank" aria-hidden="true"></span>
                        </a>
                        <h2 class="hw-ca__title"><a href="<?php echo esc_url($url); ?>"><?php echo esc_html($title); ?></a></h2>
                        <?php if ($author !== '') : ?><p class="hw-ca__by"><?php echo esc_html($author); ?></p><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($total_pages > 1) : ?>
            <nav class="hw-collection-archive__pagination" aria-label="<?php echo esc_attr__('Collection pages', 'default'); ?>">
                <?php
                $prev = max(1, $page - 1);
                $next = min($total_pages, $page + 1);
                $page_url = static function ($n) use ($base_url, $base_args) {
                    $n = max(1, (int) $n);
                    $path = trailingslashit($base_url);
                    if ($n > 1) {
                        $path .= 'page/' . $n . '/';
                    }
                    return add_query_arg($base_args, $path);
                };
                ?>
                <a class="hw-collection-archive__page-link<?php echo $page <= 1 ? ' is-disabled' : ''; ?>" href="<?php echo esc_url($page_url($prev)); ?>"><?php echo esc_html__('Prev', 'default'); ?></a>
                <?php for ($i = 1; $i <= $total_pages; $i++) : ?>
                    <a class="hw-collection-archive__page-link<?php echo $i === $page ? ' is-active' : ''; ?>" href="<?php echo esc_url($page_url($i)); ?>"><?php echo esc_html((string) $i); ?></a>
                <?php endfor; ?>
                <a class="hw-collection-archive__page-link<?php echo $page >= $total_pages ? ' is-disabled' : ''; ?>" href="<?php echo esc_url($page_url($next)); ?>"><?php echo esc_html__('Next', 'default'); ?></a>
            </nav>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
}

function hw_collection_archive_shortcode($atts = []) {
    hw_collection_archive_enqueue_assets();
    $atts = shortcode_atts(['collection' => 'critically-acclaimed'], $atts, 'hearthwrite_collection_archive');
    $slug = sanitize_title((string) ($atts['collection'] ?? 'critically-acclaimed'));
    $base_url = get_permalink(get_the_ID() ?: 0);
    if (!$base_url) $base_url = home_url('/collections/' . rawurlencode($slug) . '/');
    return hw_collection_archive_render($slug, [
        'base_url' => $base_url,
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only archive pagination query parameter.
        'page' => max(1, isset($_GET['hwca_page']) ? absint(wp_unslash($_GET['hwca_page'])) : 1),
    ]);
}
add_shortcode('hearthwrite_collection_archive', 'hw_collection_archive_shortcode');

function hw_collection_archive_route_base_url($slug) {
    return home_url('/collections/' . rawurlencode((string) $slug) . '/');
}

function hw_collection_archive_template_controller() {
    $slug = sanitize_title((string) get_query_var('hw_collection_slug'));
    if ($slug === '') {
        return;
    }

    $cfg_map = hw_collection_archive_config_map();
    if (!isset($cfg_map[$slug])) {
        global $wp_query;
        if ($wp_query instanceof WP_Query) {
            $wp_query->set_404();
        }
        status_header(404);
        nocache_headers();
        $tpl_404 = get_404_template();
        if ($tpl_404) {
            include $tpl_404;
        } else {
            wp_die(esc_html__('Not found.', 'default'), esc_html__('404', 'default'), ['response' => 404]);
        }
        exit;
    }

    hw_collection_archive_enqueue_assets();
    status_header(200);
    nocache_headers();
    get_header();
    echo '<main id="primary" class="site-main"><div class="hw-homepage-outer hw-collections-outer">';
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output escaped inside hw_collection_archive_render().
    echo hw_collection_archive_render($slug, [
        'base_url' => hw_collection_archive_route_base_url($slug),
        'page' => max(1, (int) get_query_var('hwca_page')),
    ]);
    echo '</div></main>';
    get_footer();
    exit;
}
add_action('template_redirect', 'hw_collection_archive_template_controller', 1);

