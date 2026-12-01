<?php
/**
 * Homepage shortcode, bleed chrome, card DTOs, and React island payload.
 * Loaded by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   HOMEPAGE SHORTCODE (SNAPSHOT-DRIVEN)
============================================================ */

/**
 * True when the main singular template contains [hearthwrite_homepage] — used for full-bleed body styles only.
 */
function hw_homepage_is_bleed_page() {
    static $cached = null;
    if ($cached !== null) return $cached;
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        $cached = false;
        return $cached;
    }
    if ((bool) apply_filters('hw_homepage_force_bleed', false)) {
        $cached = true;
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
    $cached = has_shortcode((string) $post->post_content, 'hearthwrite_homepage');
    return $cached;
}

function hw_homepage_body_class_bleed($classes) {
    if (!hw_homepage_is_bleed_page()) {
        return $classes;
    }
    if (function_exists('hw_homepage_react_enabled') && hw_homepage_react_enabled()) {
        $classes[] = 'hw-homepage-react';
        return $classes;
    }
    $classes[] = 'hw-homepage-bleed';
    if (function_exists('hw_homepage_hearth_flanks_enabled') && hw_homepage_hearth_flanks_enabled()) {
        $classes[] = 'hw-hearth-flanks-home';
    }
    return $classes;
}
add_filter('body_class', 'hw_homepage_body_class_bleed');
add_action('wp', static function () {
    hw_homepage_is_bleed_page();
}, 0);

/**
 * Homepage D2 Quiet hearth flanks (shelves L / fireplace R) — on by default for bleed homepage.
 * Off: define HW_HOME_HEARTH_FLANKS as false, or:
 *   add_filter( 'hw_homepage_hearth_flanks_enabled', '__return_false' );
 */
function hw_homepage_hearth_flanks_enabled() {
    if (defined('HW_HOME_HEARTH_FLANKS')) {
        return (bool) HW_HOME_HEARTH_FLANKS;
    }
    return (bool) apply_filters('hw_homepage_hearth_flanks_enabled', true);
}

/**
 * Asset URLs for D2 Quiet full-bleed room atmosphere.
 *
 * @return array{atmosphere:string}
 */
function hw_homepage_hearth_flanks_urls() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $cached = ['atmosphere' => ''];
    if (!function_exists('get_stylesheet_directory') || !function_exists('get_stylesheet_directory_uri')) {
        return $cached;
    }
    $dir = trailingslashit(get_stylesheet_directory());
    $uri = trailingslashit(get_stylesheet_directory_uri());
    $candidates = [
        'assets/backgrounds/hw-hearth-quiet-atmosphere.png',
    ];
    foreach ($candidates as $rel) {
        if (!is_readable($dir . $rel)) {
            continue;
        }
        $ver = (string) filemtime($dir . $rel);
        $cached['atmosphere'] = $uri . $rel . '?v=' . rawurlencode($ver);
        break;
    }
    return $cached;
}

/**
 * React homepage island (on by default). Disable:
 *   define('HW_HOMEPAGE_REACT', false);
 * QA: ?hw_ui=php forces PHP fallback; ?hw_ui=react forces the island
 * (manage_options, or any logged-in user when WP_DEBUG).
 */
if (!function_exists('hw_homepage_react_enabled')) {
    function hw_homepage_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_HOMEPAGE_REACT', 'hw_homepage_react_enabled');
        }
        if (defined('HW_HOMEPAGE_REACT')) {
            return (bool) HW_HOMEPAGE_REACT;
        }
        return (bool) apply_filters('hw_homepage_react_enabled', true);
    }
}

/**
 * Theme ornament URL for homepage atmosphere (empty if missing).
 *
 * @param string $rel Path relative to the child theme root.
 */
function hw_homepage_ornament_url($rel) {
    $rel = ltrim((string) $rel, '/');
    if ($rel === '' || !function_exists('get_stylesheet_directory')) {
        return '';
    }
    $path = trailingslashit(get_stylesheet_directory()) . $rel;
    if (!is_readable($path)) {
        return '';
    }
    return trailingslashit(get_stylesheet_directory_uri()) . $rel . '?v=' . rawurlencode((string) filemtime($path));
}

function hw_homepage_enqueue_assets() {
    static $loaded = false;
    if ($loaded) return;
    if ((function_exists('hw_homepage_react_shell_active') && hw_homepage_react_shell_active()) || (function_exists('hw_homepage_react_enabled') && hw_homepage_react_enabled())) {
        return;
    }
    if (wp_style_is('kchw-hw-homepage', 'enqueued')) {
        $loaded = true;
        return;
    }
    $loaded = true;
    $css_file = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'CSS' . DIRECTORY_SEPARATOR . 'HearthWriteHomepage.css';
    $style_ver = file_exists($css_file) ? (string) filemtime($css_file) : HW_CORE_VERSION;
    wp_register_style('hw-homepage-style', false, [], $style_ver);
    wp_enqueue_style('hw-homepage-style');
    if (file_exists($css_file)) {
        $css = file_get_contents($css_file);
        if (is_string($css) && $css !== '') {
            wp_add_inline_style('hw-homepage-style', $css);
        }
    }
}

if (!function_exists('hw_story_card_excerpt')) {
    /**
     * Hover-card blurb text: subtitle/hook first, then legacy post_excerpt.
     * Never falls back to full synopsis or post body.
     *
     * @param int $story_id
     * @param int $words Trim length; 0 keeps the full hook line.
     * @return string
     */
    function hw_story_card_excerpt($story_id, $words = 28) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $hook = trim((string) get_post_meta($story_id, 'hw_story_subtitle', true));
        if ($hook !== '') {
            $clean = wp_strip_all_tags($hook);
            return $words > 0 ? (string) wp_trim_words($clean, $words) : $clean;
        }
        if (has_excerpt($story_id)) {
            $ex = trim(wp_strip_all_tags((string) get_the_excerpt($story_id)));
            if ($ex !== '') {
                return $words > 0 ? (string) wp_trim_words($ex, $words) : $ex;
            }
        }
        return '';
    }
}

function hw_home_get_story_card_data($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0 || get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') return null;
    $author_id = (int) get_post_field('post_author', $story_id);
    $terms = get_the_terms($story_id, 'genre');
    $genre = (!empty($terms) && !is_wp_error($terms) && !empty($terms[0]->name)) ? (string) $terms[0]->name : 'Fantasy';
    $cover = get_the_post_thumbnail_url($story_id, 'large');
    // Gutenberg auto geometric covers (white band + cyan/magenta triangles) look
    // like platform noise on Room shelves - omit and use the cloth fallback.
    if ($cover && function_exists('hw_story_uploaded_cover_is_pg_auto') && hw_story_uploaded_cover_is_pg_auto($story_id)) {
        $cover = false;
    }
    // Stock generic-book placeholder uploads are not real covers either.
    if ($cover && is_string($cover) && (
        stripos($cover, 'generic-book-placeholder') !== false
        || stripos($cover, 'generic-book') !== false
        || stripos($cover, 'via.placeholder.com') !== false
    )) {
        $cover = false;
    }
    if (!$cover) {
        $legacy = 'https://via.placeholder.com/480x720?text=Hearthwrite';
        $cover = function_exists('hw_room_nocover_url')
            ? hw_room_nocover_url($story_id, 'shelf', 'home', $legacy)
            : $legacy;
    }
    $row = [
        'id' => $story_id,
        'title' => (string) get_the_title($story_id),
        'url' => (string) get_permalink($story_id),
        'cover' => (string) $cover,
        'author' => $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : 'Hearthwrite Author',
        'author_id' => $author_id,
        'genre' => $genre,
        'rating' => (float) get_post_meta($story_id, 'rating_weighted', true),
        'readers' => (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true),
        'views' => function_exists('hw_get_int_meta') ? (int) hw_get_int_meta($story_id, 'total_views') : max(0, (int) get_post_meta($story_id, 'total_views', true)),
        'excerpt' => hw_story_card_excerpt($story_id, 28),
    ];
    return function_exists('hw_home_attach_pack_card_fields')
        ? hw_home_attach_pack_card_fields($row, $story_id)
        : $row;
}

function hw_home_hydrate_snapshot_ids($ids, $limit = 6) {
    $ids = array_values(array_filter(array_map('absint', (array) $ids)));
    if ($limit > 0) $ids = array_slice($ids, 0, $limit);
    if (!empty($ids)) {
        update_postmeta_cache($ids);
        update_object_term_cache($ids, 'story');
    }
    $rows = [];
    foreach ($ids as $id) {
        $row = hw_home_get_story_card_data($id);
        if ($row) $rows[] = $row;
    }
    return $rows;
}

function hw_home_explore_url($sort = '', $genre = '') {
    $base = function_exists('hw_get_page_url_by_path')
        ? hw_get_page_url_by_path('explore', '/explore/')
        : home_url('/explore/');
    $args = [];
    $sort = sanitize_key((string) $sort);
    $genre = sanitize_title((string) $genre);
    if ($sort !== '') {
        $args['sort_by'] = $sort;
    }
    if ($genre !== '') {
        $args['genre'] = $genre;
    }
    return empty($args) ? $base : add_query_arg($args, $base);
}

function hw_home_rankings_url($category = '') {
    /* Rankings page retired — shelves live on Collections (and Explore lanes). */
    $base = function_exists('hw_get_page_url_by_path')
        ? hw_get_page_url_by_path('collections', '/collections/')
        : home_url('/collections/');
    $category = sanitize_key((string) $category);
    $shelf = [
        'momentum' => 'trending',
        'popular' => 'popular',
        'consistency' => 'consistent',
        'hidden_gem' => 'hidden-gems',
        'bingeable' => 'bingeable',
        'acclaim' => 'critically-acclaimed',
    ];
    if ($category !== '' && isset($shelf[$category])) {
        return $base . '#' . $shelf[$category];
    }
    return $base;
}

/**
 * Prefix IDs from collections snapshot, falling back to the homepage option.
 *
 * @param list<string> $keys
 * @return list<int>
 */
function hw_home_discovery_pool_ids(array $keys, $per_key = 8) {
    $per_key = max(1, min(16, (int) $per_key));
    $collections = function_exists('hw_collections_get_snapshot') ? hw_collections_get_snapshot() : [];
    $home = hw_home_get_snapshot();
    $out = [];
    $seen = [];
    foreach ($keys as $key) {
        $key = sanitize_key((string) $key);
        if ($key === '') {
            continue;
        }
        $ids = (array) ($collections[$key] ?? []);
        if (empty($ids)) {
            $ids = (array) ($home[$key] ?? []);
        }
        $taken = 0;
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $id;
            $taken++;
            if ($taken >= $per_key) {
                break;
            }
        }
    }
    return $out;
}

/**
 * Stories this reader already follows, favorites, or has progress on.
 *
 * @return list<int>
 */
function hw_home_reader_affinity_story_ids($limit = 16) {
    $limit = max(1, min(40, (int) $limit));
    if (!function_exists('hw_current_user_or_guest_key')) {
        return [];
    }
    $reader_key = sanitize_text_field((string) hw_current_user_or_guest_key());
    if ($reader_key === '') {
        return [];
    }
    static $memo = [];
    if (!isset($memo[$reader_key])) {
        global $wpdb;
        $table = hw_table_name('hw_reader_interactions');
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT story_id FROM %i
             WHERE reader_key=%s AND interaction_type IN ('follow','chapter_progress','favorite')
             ORDER BY updated_at DESC LIMIT 40",
            $table,
            $reader_key
        ));
        $memo[$reader_key] = array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
    }
    return array_slice($memo[$reader_key], 0, $limit);
}

/**
 * Top genres from affinity stories. Empty when the reader has no genre signal.
 *
 * @return list<array{slug:string,name:string,count:int}>
 */
function hw_home_reader_affinity_genres($limit = 3) {
    $limit = max(1, min(6, (int) $limit));
    $ids = hw_home_reader_affinity_story_ids(16);
    if (empty($ids) || !taxonomy_exists('genre')) {
        return [];
    }
    $counts = [];
    foreach ($ids as $sid) {
        $terms = get_the_terms($sid, 'genre');
        if (empty($terms) || is_wp_error($terms)) {
            continue;
        }
        foreach ($terms as $term) {
            if (!$term instanceof WP_Term || $term->slug === '') {
                continue;
            }
            $slug = (string) $term->slug;
            if (!isset($counts[$slug])) {
                $counts[$slug] = [
                    'slug' => $slug,
                    'name' => (string) $term->name,
                    'count' => 0,
                ];
            }
            $counts[$slug]['count']++;
        }
    }
    if (empty($counts)) {
        return [];
    }
    usort($counts, static function ($a, $b) {
        return (int) $b['count'] <=> (int) $a['count'];
    });
    return array_slice(array_values($counts), 0, $limit);
}

/**
 * One returning-reader score rail: personalized reorder when genres exist,
 * otherwise Consistency (public replacement for Rising). IDs stay global.
 *
 * @param list<int> $exclude_ids
 * @return array{mode:string,genre:string,genre_slug:string,stories:list<array<string,mixed>>}
 */
function hw_home_pick_score_rail(array $exclude_ids, $limit = 6) {
    $limit = max(2, min(8, (int) $limit));
    $exclude = [];
    foreach ($exclude_ids as $id) {
        $id = absint($id);
        if ($id > 0) {
            $exclude[$id] = true;
        }
    }
    foreach (hw_home_reader_affinity_story_ids(20) as $id) {
        $exclude[$id] = true;
    }

    $empty = [
        'mode' => '',
        'genre' => '',
        'genre_slug' => '',
        'stories' => [],
    ];

    $filter_pool = static function (array $ids) use ($exclude) {
        $out = [];
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id > 0 && !isset($exclude[$id])) {
                $out[] = $id;
            }
        }
        return $out;
    };

    $genres = hw_home_reader_affinity_genres(3);
    $top = $genres[0] ?? null;
    if (is_array($top) && ($top['slug'] ?? '') !== '') {
        $slugs = [];
        foreach ($genres as $g) {
            if (!empty($g['slug'])) {
                $slugs[] = (string) $g['slug'];
            }
        }
        $candidates = $filter_pool(hw_home_discovery_pool_ids([
            'consistently_updated_ids',
            'bingeable_ids',
            'new_noteworthy_ids',
            'hidden_gem_ids',
        ], 8));
        $matched = [];
        $rest = [];
        foreach ($candidates as $id) {
            $terms = get_the_terms($id, 'genre');
            $story_slugs = [];
            if (!empty($terms) && !is_wp_error($terms)) {
                foreach ($terms as $term) {
                    if ($term instanceof WP_Term && $term->slug !== '') {
                        $story_slugs[] = (string) $term->slug;
                    }
                }
            }
            $hits = count(array_intersect($slugs, $story_slugs));
            if ($hits > 0) {
                $matched[] = ['id' => $id, 'hits' => $hits];
            } else {
                $rest[] = $id;
            }
        }
        usort($matched, static function ($a, $b) {
            return (int) $b['hits'] <=> (int) $a['hits'];
        });
        $ordered = array_merge(array_column($matched, 'id'), $rest);
        $stories = hw_home_hydrate_snapshot_ids($ordered, $limit);
        if (count($matched) >= 2 && count($stories) >= 2) {
            return [
                'mode' => 'for_you',
                'genre' => (string) $top['name'],
                'genre_slug' => (string) $top['slug'],
                'stories' => $stories,
            ];
        }
    }

    $cons = $filter_pool(hw_home_discovery_pool_ids([
        'consistently_updated_ids',
        'bingeable_ids',
        'new_noteworthy_ids',
    ], 8));
    if (count($cons) < 2) {
        $affinity_only = [];
        foreach (hw_home_reader_affinity_story_ids(20) as $id) {
            $affinity_only[$id] = true;
        }
        foreach (hw_home_discovery_pool_ids([
            'consistently_updated_ids',
            'bingeable_ids',
            'new_noteworthy_ids',
        ], 8) as $id) {
            $id = absint($id);
            if ($id > 0 && !isset($affinity_only[$id]) && !in_array($id, $cons, true)) {
                $cons[] = $id;
            }
        }
    }
    $stories = hw_home_hydrate_snapshot_ids($cons, $limit);
    if (empty($stories)) {
        return $empty;
    }
    return [
        'mode' => 'consistency',
        'genre' => '',
        'genre_slug' => '',
        'stories' => $stories,
    ];
}

function hw_home_register_url() {
    if (function_exists('hw_global_nav_urls')) {
        $urls = hw_global_nav_urls();
        if (!empty($urls['register'])) {
            return (string) $urls['register'];
        }
    }
    return function_exists('wp_registration_url') ? wp_registration_url() : wp_login_url();
}

/**
 * Pick up to $limit already-hydrated story cards for the guest Start here slot.
 *
 * @param array<int,array<int,array<string,mixed>>> $pools
 * @param array<string,mixed>|null                  $featured
 * @return array<int,array<string,mixed>>
 */
function hw_home_pick_start_here_stories(array $pools, $featured = null, $limit = 3) {
    $limit = max(1, (int) $limit);
    $out = [];
    $seen = [];
    $push = static function ($story) use (&$out, &$seen, $limit) {
        if (count($out) >= $limit || !is_array($story)) {
            return;
        }
        if (!empty($story['_hw_placeholder']) || !empty($story['_hw_update_placeholder'])) {
            return;
        }
        $id = (int) ($story['id'] ?? 0);
        if ($id <= 0 || isset($seen[$id])) {
            return;
        }
        if ((string) ($story['cover'] ?? '') === '' || (string) ($story['url'] ?? '') === '') {
            return;
        }
        $seen[$id] = true;
        $out[] = $story;
    };
    if (is_array($featured)) {
        $push($featured);
    }
    foreach ($pools as $pool) {
        foreach ((array) $pool as $story) {
            $push($story);
            if (count($out) >= $limit) {
                return $out;
            }
        }
    }
    return $out;
}

function hw_home_reader_followed_story_ids($limit = 20) {
    $limit = max(1, min(40, (int) $limit));
    if (!function_exists('hw_current_user_or_guest_key')) {
        return [];
    }
    $reader_key = sanitize_text_field((string) hw_current_user_or_guest_key());
    if ($reader_key === '') {
        return [];
    }
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT story_id FROM %i WHERE reader_key=%s AND interaction_type='follow' ORDER BY updated_at DESC LIMIT %d",
        $table,
        $reader_key,
        $limit
    ));
    return array_values(array_filter(array_map('absint', (array) $ids)));
}

function hw_home_story_update_ts($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return 0;
    }
    $last_meta = (string) get_post_meta($story_id, 'last_updated', true);
    $last_ts = $last_meta !== '' ? (int) strtotime($last_meta) : 0;
    $mod_ts = (int) get_post_modified_time('U', true, $story_id);
    $chapter = hw_home_get_latest_published_chapter_row($story_id);
    $ch_ts = $chapter ? (int) ($chapter['ts'] ?? 0) : 0;
    return max($last_ts, $ch_ts, $mod_ts);
}

/**
 * Followed stories ordered by latest chapter / update. Empty when the reader follows nothing.
 *
 * @return array<int,array<string,mixed>>
 */
function hw_home_get_followed_update_stories($limit = 5) {
    $limit = max(1, (int) $limit);
    $ids = hw_home_reader_followed_story_ids(20);
    if (empty($ids)) {
        return [];
    }
    $stories = hw_home_hydrate_snapshot_ids($ids, 20);
    usort($stories, static function ($a, $b) {
        $tb = hw_home_story_update_ts((int) ($b['id'] ?? 0));
        $ta = hw_home_story_update_ts((int) ($a['id'] ?? 0));
        return $tb <=> $ta;
    });
    return array_slice(array_values($stories), 0, $limit);
}

function hw_home_get_mood_genres($limit = 6) {
    $limit = max(1, min(8, (int) $limit));
    if (!taxonomy_exists('genre')) {
        return [];
    }
    $terms = get_terms([
        'taxonomy' => 'genre',
        'hide_empty' => true,
        'number' => $limit,
        'orderby' => 'count',
        'order' => 'DESC',
    ]);
    if (empty($terms) || is_wp_error($terms)) {
        return [];
    }
    $out = [];
    foreach ($terms as $term) {
        if (!$term instanceof WP_Term || $term->slug === '') {
            continue;
        }
        $out[] = [
            'name' => (string) $term->name,
            'slug' => (string) $term->slug,
            'url' => hw_home_explore_url('', (string) $term->slug),
        ];
    }
    return $out;
}

/**
 * Most-used story_tag terms for the homepage popular-tags panel.
 *
 * @return array<int,array{name:string,slug:string,count:int,url:string}>
 */
function hw_home_get_popular_tags($limit = 24) {
    $limit = max(1, min(48, (int) $limit));
    if (!taxonomy_exists('story_tag')) {
        return [];
    }
    $terms = get_terms([
        'taxonomy' => 'story_tag',
        'hide_empty' => true,
        'number' => $limit,
        'orderby' => 'count',
        'order' => 'DESC',
    ]);
    if (empty($terms) || is_wp_error($terms)) {
        return [];
    }
    $explore = function_exists('hw_home_explore_url') ? hw_home_explore_url() : home_url('/explore/');
    $out = [];
    foreach ($terms as $term) {
        if (!$term instanceof WP_Term || $term->slug === '') {
            continue;
        }
        $slug = (string) $term->slug;
        $out[] = [
            'name' => (string) $term->name,
            'slug' => $slug,
            'count' => (int) $term->count,
            'url' => add_query_arg('tag', $slug, $explore),
        ];
    }
    return $out;
}

/**
 * Three first-session picks from existing snapshot families (no new ranking queries).
 *
 * @return array<int,array<string,mixed>>
 */
function hw_home_pick_start_tonight_stories(array $hidden_gems, $featured, array $trending, array $recent) {
    $collections = function_exists('hw_collections_get_snapshot') ? hw_collections_get_snapshot() : [];
    $consistency = hw_home_hydrate_snapshot_ids((array) ($collections['consistently_updated_ids'] ?? []), 4);
    $newnw = hw_home_hydrate_snapshot_ids((array) ($collections['new_noteworthy_ids'] ?? []), 4);
    $binge = hw_home_hydrate_snapshot_ids((array) ($collections['bingeable_ids'] ?? []), 4);
    $slots = [
        ['label' => __('Hidden Gem', 'default'), 'pool' => $hidden_gems],
        ['label' => __('Consistency', 'default'), 'pool' => $consistency],
        ['label' => __('Bingeable', 'default'), 'pool' => $binge],
    ];
    $seen = [];
    $out = [];
    $take = static function ($pool) use (&$seen) {
        foreach ((array) $pool as $story) {
            if (!is_array($story) || !empty($story['_hw_placeholder'])) {
                continue;
            }
            $id = (int) ($story['id'] ?? 0);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            if ((string) ($story['cover'] ?? '') === '' || (string) ($story['url'] ?? '') === '') {
                continue;
            }
            $seen[$id] = true;
            return $story;
        }
        return null;
    };
    foreach ($slots as $slot) {
        $story = $take($slot['pool']);
        $label = (string) $slot['label'];
        if (!$story && $slot['label'] === __('Consistency', 'default')) {
            $story = $take($newnw);
            $label = __('New & noteworthy', 'default');
        }
        if (!$story) {
            continue;
        }
        $story['_hw_tonight_label'] = $label;
        $out[] = $story;
    }
    foreach ([$featured, $trending, $recent] as $fallback_pool) {
        if (count($out) >= 3) {
            break;
        }
        $pool = is_array($fallback_pool) && isset($fallback_pool['id']) ? [$fallback_pool] : (array) $fallback_pool;
        $story = $take($pool);
        if ($story) {
            $story['_hw_tonight_label'] = __('Start tonight', 'default');
            $out[] = $story;
        }
    }
    return array_slice($out, 0, 3);
}

/**
 * @return array<string,mixed>|null
 */
function hw_home_build_continue_card($story_id, $last_at = '') {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return null;
    }
    $story = hw_home_get_story_card_data($story_id);
    if (!$story) {
        return null;
    }
    $continue_url = '';
    if (function_exists('hw_get_continue_reading_url')) {
        $continue_url = (string) hw_get_continue_reading_url($story_id);
    }
    if ($continue_url === '') {
        $first_chapter = hw_home_get_first_published_chapter_row($story_id);
        $continue_url = $first_chapter ? (string) $first_chapter['url'] : (string) $story['url'];
    }
    $last_read_chapter_id = function_exists('hw_get_last_read_chapter_id') ? (int) hw_get_last_read_chapter_id($story_id) : 0;
    $last_chapter_title = '';
    $chapter_preview = '';
    $preview_chapter_id = 0;
    if ($last_read_chapter_id > 0 && get_post_status($last_read_chapter_id) === 'publish') {
        $last_chapter_title = (string) get_the_title($last_read_chapter_id);
        $preview_chapter_id = $last_read_chapter_id;
    } else {
        $latest = hw_home_get_latest_published_chapter_row($story_id);
        if ($latest) {
            $last_chapter_title = (string) ($latest['display'] ?? $latest['title'] ?? '');
            $preview_chapter_id = !empty($latest['id']) ? (int) $latest['id'] : 0;
        }
    }
    if ($preview_chapter_id <= 0) {
        $first_chapter = hw_home_get_first_published_chapter_row($story_id);
        if ($first_chapter && !empty($first_chapter['id'])) {
            $preview_chapter_id = (int) $first_chapter['id'];
            if ($last_chapter_title === '') {
                $last_chapter_title = (string) ($first_chapter['display'] ?? $first_chapter['title'] ?? get_the_title($preview_chapter_id));
            }
        }
    }
    if ($preview_chapter_id > 0) {
        $raw = (string) get_post_field('post_content', $preview_chapter_id);
        $chapter_preview = (string) wp_trim_words(wp_strip_all_tags($raw), 14, '…');
    }
    $last_read_hours = 0;
    $last_at = sanitize_text_field((string) $last_at);
    if ($last_at !== '') {
        $ts = strtotime($last_at);
        if ($ts) {
            $last_read_hours = max(1, (int) floor((current_time('timestamp') - $ts) / HOUR_IN_SECONDS));
        }
    }
    if ($last_read_hours <= 0 && function_exists('hw_find_interaction') && function_exists('hw_current_user_or_guest_key')) {
        $rk = sanitize_text_field((string) hw_current_user_or_guest_key());
        if ($rk !== '') {
            $pid = (int) hw_find_interaction($story_id, 'chapter_progress', $rk);
            if ($pid > 0) {
                $touch = (string) get_post_meta($pid, 'hw_last_session_activity_at', true);
                if ($touch === '') {
                    $touch = (string) get_post_field('post_modified', $pid);
                }
                $ts = $touch ? strtotime($touch) : 0;
                if ($ts) {
                    $last_read_hours = max(1, (int) floor((current_time('timestamp') - $ts) / HOUR_IN_SECONDS));
                }
            }
        }
    }
    $progress_percent = 0;
    if (function_exists('hw_library_progress_meta')) {
        $meta = hw_library_progress_meta($story_id);
        $progress_percent = max(0, min(100, (int) ($meta['progress_pct'] ?? 0)));
        if ($last_chapter_title === '' && !empty($meta['chapter_label'])) {
            $last_chapter_title = (string) $meta['chapter_label'];
        }
    } elseif (function_exists('hw_hero_reader_completed_chapters_for_story')) {
        $completed = max(0, (int) hw_hero_reader_completed_chapters_for_story($story_id));
        $total = hw_home_get_story_chapter_count($story_id);
        if ($total > 0) {
            $progress_percent = max(0, min(100, (int) round(($completed / $total) * 100)));
        }
    }
    return [
        'id' => $story_id,
        'title' => $story['title'],
        'cover' => $story['cover'],
        'url' => $continue_url,
        'author' => (string) ($story['author'] ?? ''),
        'last_chapter' => $last_chapter_title,
        'chapter_preview' => $chapter_preview,
        'last_hours' => $last_read_hours,
        'progress' => $progress_percent,
    ];
}

function hw_home_get_continue_reading_card() {
    $cards = hw_home_get_continue_reading_cards(1);
    return !empty($cards[0]) ? $cards[0] : null;
}

/**
 * @return list<array<string,mixed>>
 */
function hw_home_get_continue_reading_cards($limit = 4) {
    $limit = max(1, min(8, (int) $limit));
    $cards = [];
    $seen = [];
    $reader_key = function_exists('hw_current_user_or_guest_key')
        ? sanitize_text_field((string) hw_current_user_or_guest_key())
        : '';
    if ($reader_key !== '' && function_exists('hw_library_continue_items')) {
        foreach (hw_library_continue_items($reader_key, $limit) as $raw) {
            $sid = (int) ($raw['story_id'] ?? 0);
            if ($sid <= 0 || isset($seen[$sid])) {
                continue;
            }
            $card = hw_home_build_continue_card($sid, (string) ($raw['last_at'] ?? ''));
            if (!$card) {
                continue;
            }
            $seen[$sid] = true;
            $cards[] = $card;
            if (count($cards) >= $limit) {
                return $cards;
            }
        }
    }
    $fallback_ids = [];
    $featured_id = (int) hw_home_get_featured_story_id();
    if ($featured_id > 0) {
        $fallback_ids[] = $featured_id;
    }
    foreach (hw_home_get_snapshot_section_ids('recent_ids') as $sid) {
        $fallback_ids[] = (int) $sid;
    }
    foreach (hw_home_get_snapshot_section_ids('trending_ids') as $sid) {
        $fallback_ids[] = (int) $sid;
    }
    foreach ($fallback_ids as $sid) {
        if ($sid <= 0 || isset($seen[$sid])) {
            continue;
        }
        $card = hw_home_build_continue_card($sid);
        if (!$card) {
            continue;
        }
        $seen[$sid] = true;
        $cards[] = $card;
        if (count($cards) >= $limit) {
            break;
        }
    }
    return $cards;
}

/**
 * @return array{streak_days:int,in_progress:int,library_url:string,continue_url:string,week_marks:list<int>}
 */
function hw_home_get_reading_ritual($continue_count = 0, $continue_url = '') {
    $uid = get_current_user_id();
    // Read-only: streak ticks only from real reading (chapter completion), not Home visits.
    $streak = $uid > 0 ? max(0, (int) get_user_meta($uid, 'hw_reader_streak_days', true)) : 0;
    $library = function_exists('hw_get_page_url_by_path')
        ? hw_get_page_url_by_path('library', '/library/')
        : home_url('/library/');
    $continue_url = is_string($continue_url) ? trim($continue_url) : '';
    if ($continue_url === '') {
        $continue_url = (string) $library;
    }

    $marks = array_fill(0, 7, 0);
    if ($uid > 0 && $streak > 0) {
        try {
            $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
            $now = new DateTimeImmutable('now', $tz);
            $n = max(1, min(7, (int) $now->format('N')));
            $monday = $now->modify('-' . ($n - 1) . ' days')->setTime(0, 0, 0);
            $active = [];
            $log = get_user_meta($uid, 'hw_reader_streak_day_log', true);
            if (is_array($log)) {
                foreach ($log as $day) {
                    $day = (string) $day;
                    if ($day !== '') {
                        $active[$day] = true;
                    }
                }
            }
            $last = (string) get_user_meta($uid, 'hw_reader_streak_last_day', true);
            if ($last === '') {
                $last = $now->format('Y-m-d');
            }
            // Ensure the consecutive streak window ending at last_day is present.
            $cursor = DateTimeImmutable::createFromFormat('Y-m-d', $last, $tz) ?: $now;
            for ($i = 0; $i < min(7, $streak); $i++) {
                $active[$cursor->modify('-' . $i . ' day')->format('Y-m-d')] = true;
            }
            for ($i = 0; $i < 7; $i++) {
                $day = $monday->modify('+' . $i . ' day')->format('Y-m-d');
                if (!empty($active[$day])) {
                    $marks[$i] = 1;
                }
            }
            // Streak window can sit entirely before this Mon–Sun (e.g. Fri–Sun when
            // viewing Monday before touch). Never return streak_days>0 with an empty row.
            if (array_sum($marks) === 0) {
                $today_idx = max(0, min(6, (int) $now->format('N') - 1));
                $filled = min(7, max(0, (int) $streak));
                for ($i = 0; $i < $filled; $i++) {
                    $marks[($today_idx - $i + 7) % 7] = 1;
                }
            }
        } catch (Exception $e) {
            $today = max(1, min(7, (int) current_time('N'))) - 1;
            $filled = min(7, max(0, $streak));
            for ($i = 0; $i < $filled; $i++) {
                $idx = ($today - $i + 7) % 7;
                $marks[$idx] = 1;
            }
        }
    }

    return [
        'streak_days' => max(0, (int) $streak),
        'in_progress' => max(0, (int) $continue_count),
        'library_url' => (string) $library,
        'continue_url' => $continue_url,
        'week_marks' => $marks,
    ];
}

/**
 * Attach one showcase story per genre tile from already-hydrated card pools (no ranking SQL).
 *
 * @param list<array<string,mixed>> $genres
 * @param list<array<string,mixed>> $pools
 * @return list<array<string,mixed>>
 */
function hw_home_attach_genre_showcase_stories($genres, $pools) {
    if (!is_array($genres) || !$genres) {
        return [];
    }
    $pools = is_array($pools) ? $pools : [];
    $out = [];
    foreach ($genres as $tile) {
        if (!is_array($tile)) {
            continue;
        }
        $bucket = strtolower((string) ($tile['bucket'] ?? ''));
        $slug = strtolower((string) ($tile['slug'] ?? ''));
        $name = strtolower((string) ($tile['name'] ?? ''));
        $needles = array_values(array_unique(array_filter([
            $bucket,
            str_replace('_', '-', $bucket),
            str_replace('-', '_', $bucket),
            $slug,
            str_replace('-', '_', $slug),
            $name,
        ])));
        if ($bucket === 'sci_fi' || $slug === 'science-fiction' || $slug === 'sci-fi') {
            $needles = array_merge($needles, ['sci-fi', 'sci_fi', 'scifi', 'science fiction', 'science-fiction']);
        }
        $story = null;
        foreach ($pools as $card) {
            if (!is_array($card) || (int) ($card['id'] ?? 0) === 0) {
                continue;
            }
            $labels = [];
            if (!empty($card['genre'])) {
                $labels[] = strtolower((string) $card['genre']);
            }
            foreach ((array) ($card['genres'] ?? []) as $label) {
                $labels[] = strtolower((string) $label);
            }
            foreach ($labels as $label) {
                $norm = str_replace([' ', '-'], '_', $label);
                foreach ($needles as $needle) {
                    $n = str_replace([' ', '-'], '_', $needle);
                    if ($label === $needle || $norm === $n || strpos($norm, $n) !== false || strpos($n, $norm) !== false) {
                        $story = $card;
                        break 3;
                    }
                }
            }
        }
        $tile['story'] = $story;
        $out[] = $tile;
    }
    return $out;
}

/**
 * @param list<array<string,mixed>> $stories
 * @return list<array<string,mixed>>
 */
function hw_home_enrich_update_cards($stories, $limit = 6) {
    $out = [];
    foreach ((array) $stories as $story) {
        if (!is_array($story) || (int) ($story['id'] ?? 0) <= 0) {
            continue;
        }
        $sid = (int) $story['id'];
        $chapter = hw_home_get_latest_published_chapter_row($sid);
        $story['last_chapter'] = $chapter ? (string) ($chapter['display'] ?? $chapter['title'] ?? '') : '';
        $story['chapter_url'] = $chapter ? (string) ($chapter['url'] ?? '') : '';
        // Relative time from the latest chapter's GMT post date only (never invent).
        // Pre-1970 classics have negative Unix timestamps — still valid.
        $ch_ts = $chapter ? (int) ($chapter['ts'] ?? 0) : 0;
        $story['updated_label'] = ($chapter && $ch_ts !== 0 && function_exists('hw_home_format_relative_ago'))
            ? hw_home_format_relative_ago($ch_ts, true)
            : '';
        $story = function_exists('hw_home_attach_pack_card_fields')
            ? hw_home_attach_pack_card_fields($story, $sid)
            : $story;
        $out[] = $story;
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}

/**
 * Compact “LAST READ … AGO” badge for homepage Continue Reading.
 * Hours → days (24h+) → weeks (7d+) → months (30d+) → years (365d+).
 *
 * @param int $hours Hours since last read (minimum 1).
 * @return string
 */
function hw_home_format_continue_last_read_label($hours) {
    $hours = max(1, (int) $hours);
    if ($hours < 24) {
        return sprintf(__('LAST READ %dH AGO', 'default'), $hours);
    }
    $days = max(1, (int) floor($hours / 24));
    if ($days < 7) {
        return sprintf(__('LAST READ %dD AGO', 'default'), $days);
    }
    if ($days < 30) {
        $weeks = max(1, (int) floor($days / 7));
        return sprintf(__('LAST READ %dW AGO', 'default'), $weeks);
    }
    if ($days < 365) {
        $months = max(1, (int) floor($days / 30));
        return sprintf(__('LAST READ %dMO AGO', 'default'), $months);
    }
    $years = max(1, (int) floor($days / 365));
    return sprintf(__('LAST READ %dY AGO', 'default'), $years);
}

/** Inline SVG for Latest Updates metrics (stroke icons, currentColor). */

function hw_home_metric_svg($which) {
    $which = sanitize_key($which);
    if ($which === 'eye') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M1 12s4.5-7 11-7 11 7 11 7-4.5 7-11 7S1 12 1 12z"/><circle fill="none" stroke="currentColor" stroke-width="1.85" cx="12" cy="12" r="3.25"/></svg>';
    }
    if ($which === 'readers') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle fill="none" stroke="currentColor" stroke-width="1.85" cx="9" cy="7" r="4"/><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
    }
    if ($which === 'star') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linejoin="round" d="M12 2.5l2.6 5.9 6.4.6-4.8 4.3 1.4 6.3L12 16.9 6.2 19.6l1.4-6.3L2.8 8.9l6.4-.6L12 2.5z"/></svg>';
    }
    if ($which === 'chapters') {
        return '<svg class="hw-home-metric-svg" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" d="M5 4.5h11a2 2 0 0 1 2 2v11.5H7a2 2 0 0 1-2-2V4.5z"/><path fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" d="M8 8.5h7M8 12h5"/></svg>';
    }
    return '';
}

function hw_home_card_rank_markup($rank) {
    $rank = max(0, (int) $rank);
    if ($rank <= 0) {
        return '';
    }
    // File medals when present; else shared numeric kit badge (H3 .rk).
    if ($rank <= 3 && function_exists('hw_rank_icon_name') && function_exists('hw_icon')) {
        $medal = (($n = hw_rank_icon_name($rank)) !== '') ? hw_icon($n, 'hw-home-card-rank__medal') : '';
        if (is_string($medal) && $medal !== '') {
            return '<span class="hw-home-card-rank hw-home-card-rank--medal" aria-hidden="true">' . $medal . '</span>';
        }
    }
    $top = $rank <= 3 ? ' hw-home-card-rank--top' : '';
    return '<span class="hw-home-card-rank' . $top . '" aria-hidden="true">' . esc_html((string) $rank) . '</span>';
}
/** @param array<string,mixed> $story Inline --hw-cloth-* from story cloth pair. */
function hw_home_card_cloth_style(array $story): string {
    $c = (isset($story['cloth']) && is_array($story['cloth'])) ? $story['cloth'] : null;
    return (is_array($c) && !empty($c[0]) && !empty($c[1]) && is_string($c[0]) && is_string($c[1]))
        ? ('--hw-cloth-bg:' . $c[0] . ';--hw-cloth-fg:' . $c[1] . ';') : '';
}

function hw_home_render_card($story, $for_rail = false, $variant = '', $rank = 0) {
    if (!empty($story['_hw_placeholder'])) {
        hw_home_render_placeholder_strip_card((int) ($story['_slot'] ?? 0));
        return;
    }
    $rail = $for_rail ? ' hw-home-card--rail' : '';
    $extra_class = !empty($story['_hw_card_class']) ? ' ' . sanitize_html_class((string) $story['_hw_card_class']) : '';
    $variant_key = sanitize_key((string) $variant);
    $explore_rail = $for_rail && $variant_key === 'explore';
    $rising_card = $variant_key === 'rising';
    $rank = max(0, (int) $rank);
    $genre_label = (string) ($story['genre'] ?? '');
    $genre_slug = sanitize_title($genre_label);
    $room_on = function_exists('hw_room_ui_enabled') && hw_room_ui_enabled();
    $cover_url = (string) ($story['cover'] ?? '');
    $cover_alt = ($room_on && function_exists('hw_room_cover_alt'))
        ? hw_room_cover_alt((string) ($story['title'] ?? ''))
        : (string) ($story['title'] ?? '');
    $cover_tint = ($room_on && function_exists('hw_room_card_tint_value'))
        ? hw_room_card_tint_value((int) ($story['id'] ?? 0))
        : '';
    ?>
    <article class="hw-home-card<?php echo $rail . ($rising_card ? ' hw-home-card--rising' : '') . ($extra_class !== '' ? esc_attr($extra_class) : ''); ?><?php echo $rank > 0 ? ' hw-home-card--ranked' : ''; ?>">
        <a class="hw-home-card-cover" href="<?php echo esc_url($story['url']); ?>"<?php echo $cover_tint !== '' ? ' style="' . esc_attr('--hw-card-tint:' . $cover_tint) . '"' : ''; ?>>
            <?php if ($rank > 0): ?><?php echo hw_home_card_rank_markup($rank); ?><?php endif; ?>
            <?php if ($cover_url === ''): $cloth_style = hw_home_card_cloth_style($story); ?>
                <span class="hw-home-card-imprint"<?php echo $cloth_style !== '' ? ' style="' . esc_attr($cloth_style) . '"' : ''; ?>><b><?php echo esc_html((string) ($story['title'] ?? '')); ?></b><?php if (!empty($story['author'])): ?><em><?php echo esc_html((string) $story['author']); ?></em><?php endif; ?></span>
            <?php else: ?>
                <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($cover_alt); ?>" loading="<?php echo $rank === 1 ? 'eager' : 'lazy'; ?>" decoding="async">
            <?php endif; ?>
        </a>
        <div class="hw-home-card-body">
            <?php if ($genre_label !== ''): ?>
            <small class="hw-home-chip hw-genre-chip" data-genre="<?php echo esc_attr($genre_slug); ?>"><?php echo esc_html($genre_label); ?></small>
            <?php endif; ?>
            <?php
            $story_id_for_badges = (int) ($story['id'] ?? 0);
            if ($story_id_for_badges > 0 && function_exists('hw_public_story_badge_html')) {
                $badge_html = hw_public_story_badge_html($story_id_for_badges, 'hw-home-public-badge');
                if ($badge_html !== '') {
                    echo '<div class="hw-home-card-badges">' . $badge_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }
            }
            ?>
            <h3><a href="<?php echo esc_url($story['url']); ?>"><?php echo esc_html($story['title']); ?></a></h3>
            <?php if (!$for_rail): ?>
            <p class="hw-home-card-excerpt"><?php echo esc_html($story['excerpt']); ?></p>
            <?php endif; ?>
            <div class="hw-home-card-meta<?php
                echo $for_rail ? ' hw-home-card-meta--icons' : '';
                echo $explore_rail ? ' hw-home-card-meta--explore-stats' : '';
            ?>">
                <span class="hw-home-card-author"><?php echo esc_html($story['author']); ?></span>
                <?php if ($explore_rail): ?>
                    <div class="hw-explore-card-statline" role="group" aria-label="<?php echo esc_attr__('Story stats', 'default'); ?>">
                        <span class="hw-home-card-stat hw-home-card-stat--views" title="<?php echo esc_attr__('Story views', 'default'); ?>">
                            <?php echo hw_home_metric_svg('eye'); ?>
                            <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['views'] ?? 0)))); ?></span>
                        </span>
                        <span class="hw-home-card-stat hw-home-card-stat--readers" title="<?php echo esc_attr__('Readers', 'default'); ?>">
                            <?php echo hw_home_metric_svg('readers'); ?>
                            <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['readers'] ?? 0)))); ?></span>
                        </span>
                        <span class="hw-home-card-stat hw-home-card-stat--rating" title="<?php echo esc_attr__('Rating', 'default'); ?>">
                            <?php echo hw_home_metric_svg('star'); ?>
                            <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n((float) ($story['rating'] ?? 0), 1)); ?></span>
                        </span>
                    </div>
                <?php elseif ($for_rail): ?>
                    <span class="hw-home-card-stat hw-home-card-stat--readers" title="<?php echo esc_attr__('Readers', 'default'); ?>">
                        <?php echo hw_home_metric_svg('readers'); ?>
                        <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n(max(0, (int) ($story['readers'] ?? 0)))); ?></span>
                    </span>
                    <span class="hw-home-card-stat hw-home-card-stat--rating" title="<?php echo esc_attr__('Rating', 'default'); ?>">
                        <?php echo hw_home_metric_svg('star'); ?>
                        <span class="hw-home-card-stat-value"><?php echo esc_html(number_format_i18n((float) ($story['rating'] ?? 0), 1)); ?></span>
                    </span>
                <?php else: ?>
                    <span><?php echo esc_html(number_format_i18n($story['readers'])); ?> readers</span>
                    <span><?php echo esc_html(number_format_i18n($story['rating'], 1)); ?> rating</span>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($for_rail): ?>
        <div class="hw-home-card-blurb" aria-hidden="true">
            <p class="hw-home-card-excerpt"><?php echo esc_html($story['excerpt']); ?></p>
        </div>
        <?php endif; ?>
    </article>
    <?php
}

function hw_home_render_latest_update_row($story) {
    $story_id = (int) ($story['id'] ?? 0);
    $chapter = hw_home_get_latest_published_chapter_row($story_id);
    $last_meta = (string) get_post_meta($story_id, 'last_updated', true);
    $last_ts = $last_meta ? (int) strtotime($last_meta) : 0;
    $mod_ts = (int) get_post_modified_time('U', true, $story_id);
    $ch_ts = $chapter ? (int) $chapter['ts'] : 0;
    $event_ts = max($last_ts, $ch_ts, $mod_ts);
    $rel = $event_ts > 0 ? human_time_diff($event_ts, current_time('timestamp')) . ' ago' : '';
    $badge = ($ch_ts > 0 && (current_time('timestamp') - $ch_ts) < 3 * DAY_IN_SECONDS) ? 'NEW CHAPTER' : 'UPDATED';
    if ($chapter) {
        $subline = (string) ($chapter['display'] ?? $chapter['title'] ?? '');
        $link = $chapter['url'];
    } else {
        $fallback_ch = hw_home_get_first_published_chapter_row($story_id);
        if ($fallback_ch) {
            $subline = (string) ($fallback_ch['title'] ?? '');
            $link = (string) $fallback_ch['url'];
        } else {
            $subline = __('Chapter update unavailable', 'default');
            $link = $story['url'];
        }
    }
    $rating = isset($story['rating']) ? (float) $story['rating'] : 0.0;
    $views = max(0, (int) ($story['views'] ?? 0));
    $readers = max(0, (int) ($story['readers'] ?? 0));
    ?>
    <article class="hw-home-update-row">
        <?php
        $update_room = function_exists('hw_room_ui_enabled') && hw_room_ui_enabled();
        $update_cover = (string) ($story['cover'] ?? '');
        $update_alt = ($update_room && function_exists('hw_room_cover_alt'))
            ? hw_room_cover_alt((string) ($story['title'] ?? ''))
            : (string) ($story['title'] ?? '');
        $update_tint = ($update_room && function_exists('hw_room_card_tint_value'))
            ? hw_room_card_tint_value($story_id)
            : '';
        ?>
        <a class="hw-home-update-cover" href="<?php echo esc_url($link); ?>"<?php echo $update_tint !== '' ? ' style="' . esc_attr('--hw-card-tint:' . $update_tint) . '"' : ''; ?>>
            <?php if ($update_room && $update_cover === ''): ?>
                <span class="hw-home-card-imprint"><?php echo esc_html((string) ($story['title'] ?? '')); ?></span>
            <?php else: ?>
                <img src="<?php echo esc_url($update_cover); ?>" alt="<?php echo esc_attr($update_alt); ?>" loading="lazy" decoding="async">
            <?php endif; ?>
        </a>
        <div class="hw-home-update-main">
            <div class="hw-home-update-top">
                <span class="hw-home-update-badge"><?php echo esc_html($badge); ?></span>
                <?php if ($rel !== ''): ?><time class="hw-home-update-time" datetime="<?php echo esc_attr(gmdate('c', $event_ts)); ?>"><?php echo esc_html($rel); ?></time><?php endif; ?>
            </div>
            <h3 class="hw-home-update-title"><a href="<?php echo esc_url($story['url']); ?>"><?php echo esc_html($story['title']); ?></a></h3>
            <p class="hw-home-update-chapter"><a href="<?php echo esc_url($link); ?>"><?php echo esc_html($subline); ?></a></p>
            <div class="hw-home-update-divider" aria-hidden="true"></div>
            <div class="hw-home-update-metrics">
                <span class="hw-home-metric hw-home-metric--icon" title="<?php echo esc_attr__('Story views', 'default'); ?>">
                    <?php echo hw_home_metric_svg('eye'); ?>
                    <span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n($views)); ?></span>
                </span>
                <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                <span class="hw-home-metric hw-home-metric--icon" title="<?php echo esc_attr__('Unique readers', 'default'); ?>">
                    <?php echo hw_home_metric_svg('readers'); ?>
                    <span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n($readers)); ?></span>
                </span>
                <span class="hw-home-metric-sep" aria-hidden="true">|</span>
                <span class="hw-home-metric hw-home-metric--icon" title="<?php echo esc_attr__('Rating', 'default'); ?>">
                    <?php echo hw_home_metric_svg('star'); ?>
                    <span class="hw-home-metric-value"><?php echo esc_html(number_format_i18n($rating, 1)); ?></span>
                </span>
            </div>
        </div>
    </article>
    <?php
}

function hw_home_get_weekly_prompt_url() {
    $url = (string) apply_filters('hw_home_weekly_prompt_url', '');
    if ($url !== '') return $url;
    $paths = ['writing-arena', 'weekly-prompt', 'writing-prompt', 'contests'];
    foreach ($paths as $slug) {
        $p = get_page_by_path($slug, OBJECT, 'page');
        if ($p instanceof WP_Post && $p->post_status === 'publish') {
            return (string) get_permalink($p);
        }
    }
    return '';
}

function hw_home_get_story_chapter_count($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return 0;
    }
    $cached = metadata_exists('post', $story_id, 'hw_story_published_chapter_count')
        ? max(0, (int) get_post_meta($story_id, 'hw_story_published_chapter_count', true))
        : null;
    // Positive cache is trusted; zero/missing may be stale after chapters were added.
    if ($cached !== null && $cached > 0) {
        return $cached;
    }
    if (function_exists('hw_story_refresh_chapter_catalog')) {
        $catalog = hw_story_refresh_chapter_catalog($story_id);
        return max(0, (int) ($catalog['count'] ?? 0));
    }
    $q = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'meta_query' => [[
            'key' => 'story',
            'value' => $story_id,
            'compare' => '=',
        ]],
    ]);
    $count = count($q->posts ?: []);
    if ($count > 0) return $count;
    $q2 = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'post_parent' => $story_id,
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    return count($q2->posts ?: []);
}

function hw_home_build_hero_slides($snapshot, $featured_story, $trending, $popular, $hidden_gems = [], $recent = [], $random_story = null, $limit = 5) {
    $slides = [];
    $seen = [];
    $append = static function ($story, $label) use (&$slides, &$seen, $limit) {
        if (!$story || empty($story['id']) || count($slides) >= $limit) return;
        $sid = (int) $story['id'];
        if ($sid <= 0 || isset($seen[$sid])) return;
        $seen[$sid] = true;
        $status = (string) get_post_meta($sid, 'story_status', true);
        if ($status === '') $status = 'Published';
        $latest = hw_home_get_latest_published_chapter_row($sid);
        $read_now_url = $latest ? (string) ($latest['url'] ?? $story['url']) : (string) $story['url'];
        $slides[] = [
            'story' => $story,
            'label' => $label,
            'status' => $status,
            'chapter_count' => hw_home_get_story_chapter_count($sid),
            'read_now_url' => $read_now_url,
        ];
    };
    $append($featured_story, 'Featured Story');
    foreach ($trending as $story) $append($story, 'Trending');
    foreach ($popular as $story) $append($story, 'Popular');

    $env = function_exists('wp_get_environment_type') ? wp_get_environment_type() : '';
    $preview_fill = !empty($snapshot['trending_low_data'])
        || !empty($snapshot['popular_low_data'])
        || !empty($snapshot['hidden_gem_low_data'])
        || (in_array($env, ['local', 'development'], true) && defined('WP_DEBUG') && WP_DEBUG)
        || (defined('HW_HOME_SNAPSHOT_LOW_DATA_MODE') && HW_HOME_SNAPSHOT_LOW_DATA_MODE);

    if ($preview_fill && count($slides) < $limit) {
        foreach ($hidden_gems as $story) $append($story, 'Hidden Gem');
        foreach ($recent as $story) $append($story, 'Recent');
        $append($random_story, 'Random Story');
    }
    if (empty($slides) && $featured_story) $append($featured_story, 'Featured Story');
    if ($preview_fill) {
        $slides[] = hw_home_build_hero_dummy_slide(1);
        $slides[] = hw_home_build_hero_dummy_slide(2);
    }
    // Always finish at 5 slides so the coverflow orbit stays balanced.
    $slot = 1;
    $seen_ids = [];
    foreach ($slides as $slide) {
        $sid = (int) ($slide['story']['id'] ?? 0);
        if ($sid !== 0) {
            $seen_ids[$sid] = true;
        }
    }
    while (count($slides) < $limit && function_exists('hw_home_build_hero_dummy_slide')) {
        $candidate = hw_home_build_hero_dummy_slide($slot);
        $cid = (int) ($candidate['story']['id'] ?? 0);
        $slot++;
        if ($cid !== 0 && isset($seen_ids[$cid])) {
            continue;
        }
        if ($cid !== 0) {
            $seen_ids[$cid] = true;
        }
        $slides[] = $candidate;
    }
    return array_slice($slides, 0, $limit);
}

function hw_home_hidden_gem_detail($story) {
    $story_id = (int) ($story['id'] ?? 0);
    $chapter = hw_home_get_latest_published_chapter_row($story_id);
    return [
        'story' => $story,
        'read_now_url' => $chapter ? (string) ($chapter['url'] ?? $story['url']) : (string) $story['url'],
        'chapter_title' => $chapter ? (string) ($chapter['display'] ?? $chapter['title'] ?? '') : '',
    ];
}

/**
 * Build a deduped client-side pool for Random Story shuffle (snapshot-hydrated rows only; no new ranking queries).
 * Order: current random, hidden gems, then featured / trending / popular / recent until $max_entries.
 *
 * @param array|null $random_detail hw_home_hidden_gem_detail shape or null.
 * @param array      $hidden_gem_details list of detail arrays.
 * @param array|null $featured
 * @param array      $trending
 * @param array      $popular
 * @param array      $recent raw recent rows (not padded display rows).
 * @param int        $max_entries
 * @return array<int, array<string, mixed>>
 */
function hw_home_build_random_shuffle_pool($random_detail, array $hidden_gem_details, $featured, array $trending, array $popular, array $recent, $max_entries = 18) {
    $max_entries = max(1, (int) $max_entries);
    $by_id = [];
    $push_row = static function (array $detail) use (&$by_id, $max_entries) {
        if (count($by_id) >= $max_entries) {
            return;
        }
        $s = $detail['story'] ?? [];
        $id = (int) ($s['id'] ?? 0);
        if ($id <= 0 || isset($by_id[$id])) {
            return;
        }
        $read = (string) ($detail['read_now_url'] ?? $s['url'] ?? '');
        $by_id[$id] = [
            'id' => $id,
            'cover' => (string) ($s['cover'] ?? ''),
            'title' => (string) ($s['title'] ?? ''),
            'excerpt' => (string) ($s['excerpt'] ?? ''),
            'url' => (string) ($s['url'] ?? ''),
            'read_now_url' => $read,
            'views_fmt' => function_exists('number_format_i18n') ? number_format_i18n(max(0, (int) ($s['views'] ?? 0))) : (string) max(0, (int) ($s['views'] ?? 0)),
            'rating_fmt' => function_exists('number_format_i18n') ? number_format_i18n((float) ($s['rating'] ?? 0), 1) : (string) round((float) ($s['rating'] ?? 0), 1),
        ];
    };
    if (is_array($random_detail) && !empty($random_detail['story'])) {
        $push_row($random_detail);
    }
    foreach ($hidden_gem_details as $gd) {
        if (count($by_id) >= $max_entries) {
            break;
        }
        if (is_array($gd)) {
            $push_row($gd);
        }
    }
    $extra = [];
    if (is_array($featured) && !empty($featured['id'])) {
        $extra[] = $featured;
    }
    foreach ($trending as $row) {
        $extra[] = $row;
    }
    foreach ($popular as $row) {
        $extra[] = $row;
    }
    foreach ($recent as $row) {
        $extra[] = $row;
    }
    foreach ($extra as $story) {
        if (count($by_id) >= $max_entries) {
            break;
        }
        if (!is_array($story) || empty($story['id'])) {
            continue;
        }
        if (!empty($story['_hw_placeholder']) || !empty($story['_hw_update_placeholder'])) {
            continue;
        }
        $id = (int) $story['id'];
        if (isset($by_id[$id])) {
            continue;
        }
        $push_row(hw_home_hidden_gem_detail($story));
    }
    return array_values($by_id);
}

function hw_home_format_stat_number($n) {
    $n = (int) $n;
    if ($n >= 1000000) {
        return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M';
    }
    if ($n >= 10000) {
        return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k';
    }
    return (string) number_format_i18n($n);
}

function hw_home_get_story_genre_chips($story_id, $max = 4) {
    $story_id = absint($story_id);
    $max = max(1, (int) $max);
    $terms = get_the_terms($story_id, 'genre');
    if (empty($terms) || is_wp_error($terms)) {
        return ['Fantasy'];
    }
    $names = [];
    foreach ($terms as $term) {
        if (!empty($term->name)) {
            $names[] = (string) $term->name;
        }
    }
    if (empty($names)) {
        return ['Fantasy'];
    }
    return array_slice(array_values($names), 0, $max);
}

/**
 * Story card row enriched for the React featured-stories stack.
 *
 * @return array<string,mixed>|null
 */
function hw_home_enrich_story_card_for_featured($story_id) {
    $row = hw_home_get_story_card_data($story_id);
    if (!$row) {
        return null;
    }
    $row['genres'] = hw_home_get_story_genre_chips($story_id, 6);
    $tag_names = [];
    if (taxonomy_exists('story_tag')) {
        $tag_terms = get_the_terms($story_id, 'story_tag');
        if (!empty($tag_terms) && !is_wp_error($tag_terms)) {
            foreach ($tag_terms as $term) {
                if (!empty($term->name)) {
                    $tag_names[] = (string) $term->name;
                }
            }
        }
    }
    $row['tags'] = array_slice(array_values($tag_names), 0, 3);
    $row['recommend_percent'] = max(0, min(100, (float) get_post_meta($story_id, 'recommend_percent', true)));
    return $row;
}

/**
 * Curated featured-story cards for the React homepage stack.
 *
 * @return array<int,array<string,mixed>>
 */
function hw_home_collect_featured_story_ids($limit = 5) {
    $limit = max(1, min(8, (int) $limit));
    $ids = [];
    $seen = [];
    $add_ids = static function (array $pool) use (&$ids, &$seen, $limit) {
        foreach ($pool as $id) {
            if (count($ids) >= $limit) {
                return;
            }
            $id = absint($id);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            if (get_post_type($id) !== 'story' || get_post_status($id) !== 'publish') {
                continue;
            }
            $seen[$id] = true;
            $ids[] = $id;
        }
    };

    $featured_id = absint(hw_home_get_featured_story_id());
    if ($featured_id > 0) {
        $add_ids([$featured_id]);
    }
    $add_ids(hw_home_get_snapshot_section_ids('trending_ids'));
    $add_ids(hw_home_get_snapshot_section_ids('popular_ids'));
    $add_ids(hw_home_get_snapshot_section_ids('hidden_gem_ids'));
    $add_ids(hw_home_get_snapshot_section_ids('recent_ids'));

    if (count($ids) < $limit) {
        $fallback = get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => max($limit - count($ids), 1) + 8,
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'ids',
            'no_found_rows' => true,
            'post__not_in' => $ids,
            'ignore_sticky_posts' => true,
        ]);
        $add_ids(is_array($fallback) ? $fallback : []);
    }

    return array_slice($ids, 0, $limit);
}

/**
 * Curated featured-story cards for the React homepage stack.
 *
 * @return array<int,array<string,mixed>>
 */
function hw_home_build_featured_stories_cards($limit = 5) {
    $out = [];
    foreach (hw_home_collect_featured_story_ids($limit) as $id) {
        $enriched = hw_home_enrich_story_card_for_featured($id);
        if ($enriched) {
            $out[] = $enriched;
        }
    }
    return $out;
}

function hw_home_get_platform_stats_row() {
    $cache_key = 'hw_home_platform_stats_v3';
    $cached = get_transient($cache_key);
    if (is_array($cached) && !empty($cached)) {
        return $cached;
    }

    global $wpdb;
    $stories_published = (int) (wp_count_posts('story')->publish ?? 0);
    $chapters_published = (int) (wp_count_posts('chapter')->publish ?? 0);
    $week_ago = gmdate('Y-m-d H:i:s', strtotime('-7 days', current_time('timestamp')));
    $chapters_week = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'chapter' AND post_status = 'publish' AND post_date_gmt >= %s",
        $week_ago
    ));

    $active_readers = 0;
    $new_today = 0;
    $events_table = function_exists('hw_tracking_table')
        ? hw_tracking_table('hw_tracking_events')
        : hw_table_name('hw_tracking_events');
    $table_exists = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $events_table)) === $events_table);
    if ($table_exists) {
        $month_ago = gmdate('Y-m-d H:i:s', strtotime('-30 days', current_time('timestamp')));
        $today = gmdate('Y-m-d', current_time('timestamp'));
        $active_readers = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT reader_key) FROM %i
             WHERE reader_key != '' AND created_at >= %s",
            $events_table,
            $month_ago
        ));
        $new_today = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT reader_key) FROM %i
             WHERE reader_key != '' AND DATE(created_at) = %s",
            $events_table,
            $today
        ));
    }

    $row = [];
    if ($stories_published > 0) {
        $row[] = ['label' => __('Stories Published', 'default'), 'value' => hw_home_format_stat_number($stories_published)];
    }
    if ($chapters_published > 0) {
        $row[] = ['label' => __('Chapters Live', 'default'), 'value' => hw_home_format_stat_number($chapters_published)];
    }
    if ($chapters_week > 0) {
        $row[] = ['label' => __('Chapters This Week', 'default'), 'value' => hw_home_format_stat_number($chapters_week)];
    }
    if ($active_readers > 0) {
        $row[] = ['label' => __('Active Readers', 'default'), 'value' => hw_home_format_stat_number($active_readers)];
    }
    if ($new_today > 0) {
        $row[] = ['label' => __('New Readers Today', 'default'), 'value' => hw_home_format_stat_number($new_today)];
    }

    if (empty($row) && $stories_published > 0) {
        $row[] = ['label' => __('Stories Published', 'default'), 'value' => hw_home_format_stat_number($stories_published)];
    }

    set_transient($cache_key, $row, 15 * MINUTE_IN_SECONDS);
    return $row;
}

function hw_homepage_load_php_render() {
    static $loaded = false;
    if ($loaded || function_exists('hw_homepage_shortcode_php')) {
        $loaded = true;
        return;
    }
    $path = __DIR__ . '/HearthWriteHomepageRender.php';
    if (is_readable($path)) {
        require_once $path;
    }
    $loaded = true;
}

function hw_homepage_shortcode($atts = []) {
    if (function_exists('hw_homepage_react_enabled') && hw_homepage_react_enabled() && function_exists('hw_homepage_render_react_island')) {
        return hw_homepage_render_react_island();
    }
    hw_homepage_load_php_render();
    if (function_exists('hw_homepage_shortcode_php')) {
        return hw_homepage_shortcode_php($atts);
    }
    return '';
}

add_shortcode('hearthwrite_homepage', 'hw_homepage_shortcode');
