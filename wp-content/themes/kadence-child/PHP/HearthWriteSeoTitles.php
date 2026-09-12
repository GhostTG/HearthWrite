<?php
/**
 * Discovery SEO — unique document titles (+ light meta descriptions) for facet pages.
 *
 * Surfaces: Rankings (?hw_rank=), Explore (?genre=&sort_by=&search=),
 * Communities (?hw_genre=), Collections hub + /collections/{slug}/ archives.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_seo_document_separator')) {
    function hw_seo_document_separator() {
        return (string) apply_filters('document_title_separator', '-');
    }
}

if (!function_exists('hw_seo_site_name')) {
    function hw_seo_site_name() {
        return (string) get_bloginfo('name', 'display');
    }
}

if (!function_exists('hw_seo_format_document_title')) {
    /**
     * Full browser title: "{part} {sep} {site}".
     */
    function hw_seo_format_document_title($title_part) {
        $title_part = trim((string) $title_part);
        $site = hw_seo_site_name();
        if ($title_part === '') {
            return $site;
        }
        if ($site === '') {
            return $title_part;
        }
        $sep = hw_seo_document_separator();
        return $title_part . ' ' . $sep . ' ' . $site;
    }
}

if (!function_exists('hw_seo_rankings_title_map')) {
    /**
     * @return array<string,string> hw_rank id => document title part
     */
    function hw_seo_rankings_title_map() {
        return [
            'momentum' => __('Momentum Rankings', 'default'),
            'popular' => __('Popular Web Serials', 'default'),
            'consistency' => __('Consistently Updated Serials', 'default'),
            'hidden_gem' => __('Hidden Gem Web Serials', 'default'),
            'bingeable' => __('Bingeable Web Serials', 'default'),
            'acclaim' => __('Critically Acclaimed Web Serials', 'default'),
        ];
    }
}

if (!function_exists('hw_seo_rankings_active_id')) {
    function hw_seo_rankings_active_id() {
        $active = isset($_GET['hw_rank']) ? sanitize_key((string) wp_unslash($_GET['hw_rank'])) : 'momentum';
        $map = hw_seo_rankings_title_map();
        if (!isset($map[$active])) {
            $active = 'momentum';
        }
        return $active;
    }
}

if (!function_exists('hw_seo_rankings_title')) {
    function hw_seo_rankings_title($rank_id = '') {
        $map = hw_seo_rankings_title_map();
        $id = $rank_id !== '' ? sanitize_key((string) $rank_id) : hw_seo_rankings_active_id();
        if (!isset($map[$id])) {
            $id = 'momentum';
        }
        return $map[$id];
    }
}

if (!function_exists('hw_seo_rankings_description')) {
    function hw_seo_rankings_description($rank_id = '') {
        $id = $rank_id !== '' ? sanitize_key((string) $rank_id) : hw_seo_rankings_active_id();
        if (function_exists('hw_rankings_category_defs')) {
            foreach (hw_rankings_category_defs() as $def) {
                if (($def['id'] ?? '') === $id && !empty($def['blurb'])) {
                    return (string) $def['blurb'];
                }
            }
        }
        return __('Browse ranked web serials on Hearthwrite.', 'default');
    }
}

if (!function_exists('hw_seo_explore_sort_title_labels')) {
    /**
     * Compact sort labels for title composition (not always identical to UI labels).
     *
     * @return array<string,string>
     */
    function hw_seo_explore_sort_title_labels() {
        return [
            'momentum' => __('Trending', 'default'),
            'consistency' => __('Consistency', 'default'),
            'popularity' => __('Popular', 'default'),
            'hidden_gem' => __('Hidden Gem', 'default'),
            'bingeability' => __('Bingeable', 'default'),
            'critical' => __('Critically Acclaimed', 'default'),
            'acclaim' => __('Critically Acclaimed', 'default'),
            'most_readers' => __('Most Readers', 'default'),
            'most_views' => __('Most Views', 'default'),
            'highest_rated' => __('Highest Rated', 'default'),
            'most_followed' => __('Most Followed', 'default'),
            'recently_updated' => __('Recently Updated', 'default'),
            'new' => __('New', 'default'),
        ];
    }
}

if (!function_exists('hw_seo_explore_request_genre_slug')) {
    /**
     * Primary genre slug from shareable Explore query params.
     */
    function hw_seo_explore_request_genre_slug() {
        $raw = '';
        if (isset($_GET['genre'])) {
            $raw = (string) wp_unslash($_GET['genre']);
        } elseif (isset($_GET['hw_genre'])) {
            $raw = (string) wp_unslash($_GET['hw_genre']);
        }
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $parts = preg_split('/\s*,\s*/', $raw) ?: [];
        $slug = sanitize_title((string) ($parts[0] ?? ''));
        return $slug;
    }
}

if (!function_exists('hw_seo_explore_request_sort')) {
    function hw_seo_explore_request_sort() {
        $sort = '';
        if (isset($_GET['sort_by'])) {
            $sort = sanitize_key((string) wp_unslash($_GET['sort_by']));
        } elseif (isset($_GET['sort'])) {
            $sort = sanitize_key((string) wp_unslash($_GET['sort']));
        }
        $labels = hw_seo_explore_sort_title_labels();
        if ($sort === '' || !isset($labels[$sort])) {
            return '';
        }
        return $sort;
    }
}

if (!function_exists('hw_seo_explore_request_search')) {
    function hw_seo_explore_request_search() {
        $q = '';
        if (isset($_GET['search'])) {
            $q = (string) wp_unslash($_GET['search']);
        } elseif (isset($_GET['q'])) {
            $q = (string) wp_unslash($_GET['q']);
        }
        return trim(wp_strip_all_tags($q));
    }
}

if (!function_exists('hw_seo_genre_term_name')) {
    function hw_seo_genre_term_name($slug) {
        $slug = sanitize_title((string) $slug);
        if ($slug === '' || !taxonomy_exists('genre')) {
            return '';
        }
        $term = get_term_by('slug', $slug, 'genre');
        if ($term && !is_wp_error($term)) {
            return (string) $term->name;
        }
        return ucwords(str_replace('-', ' ', $slug));
    }
}

if (!function_exists('hw_seo_explore_title')) {
    /**
     * Build Explore title part from optional genre / sort / search.
     *
     * @param array{genre?:string,sort?:string,search?:string} $ctx
     */
    function hw_seo_explore_title(array $ctx = []) {
        $genre_slug = isset($ctx['genre']) ? sanitize_title((string) $ctx['genre']) : hw_seo_explore_request_genre_slug();
        $sort = isset($ctx['sort']) ? sanitize_key((string) $ctx['sort']) : hw_seo_explore_request_sort();
        $search = array_key_exists('search', $ctx)
            ? trim(wp_strip_all_tags((string) $ctx['search']))
            : hw_seo_explore_request_search();

        if ($search !== '') {
            /* translators: %s: search query */
            return sprintf(__('Search: %s', 'default'), $search);
        }

        $genre_name = $genre_slug !== '' ? hw_seo_genre_term_name($genre_slug) : '';
        $sort_labels = hw_seo_explore_sort_title_labels();
        $sort_label = ($sort !== '' && isset($sort_labels[$sort])) ? $sort_labels[$sort] : '';

        // Default polish sort is momentum — omit from title when no genre (avoid every Explore load saying Trending).
        $default_sort = (function_exists('hw_explore_polish_enabled') && hw_explore_polish_enabled())
            ? 'momentum'
            : 'most_readers';
        if ($genre_name === '' && ($sort === '' || $sort === $default_sort)) {
            return __('Explore Web Serials', 'default');
        }

        if ($genre_name !== '' && $sort_label !== '' && $sort !== $default_sort) {
            /* translators: 1: genre name, 2: sort/lane label */
            return sprintf(__('%1$s %2$s Web Serials', 'default'), $genre_name, $sort_label);
        }
        if ($genre_name !== '' && $sort_label !== '' && $sort === $default_sort) {
            // Genre + default trending → still name the genre; mention Trending when momentum.
            if ($sort === 'momentum') {
                return sprintf(__('%s Trending Web Serials', 'default'), $genre_name);
            }
            return sprintf(__('%s Web Serials', 'default'), $genre_name);
        }
        if ($genre_name !== '') {
            return sprintf(__('%s Web Serials', 'default'), $genre_name);
        }
        if ($sort_label !== '') {
            return sprintf(__('%s Web Serials', 'default'), $sort_label);
        }
        return __('Explore Web Serials', 'default');
    }
}

if (!function_exists('hw_seo_explore_description')) {
    function hw_seo_explore_description(array $ctx = []) {
        $title = hw_seo_explore_title($ctx);
        /* translators: %s: facet title */
        return sprintf(
            __('Discover %s on Hearthwrite — filter by genre, tags, and ranking lanes.', 'default'),
            $title
        );
    }
}

if (!function_exists('hw_seo_communities_is_hub')) {
    function hw_seo_communities_is_hub() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        if ($post->post_name !== 'communities'
            && !has_shortcode((string) $post->post_content, 'hearthwrite_communities')) {
            return false;
        }
        $space = isset($_GET['hw_space']) ? sanitize_key((string) wp_unslash($_GET['hw_space'])) : '';
        return $space === '';
    }
}

if (!function_exists('hw_seo_communities_title')) {
    function hw_seo_communities_title($genre_slug = null) {
        if ($genre_slug === null) {
            $genre_slug = isset($_GET['hw_genre'])
                ? sanitize_title((string) wp_unslash($_GET['hw_genre']))
                : '';
        } else {
            $genre_slug = sanitize_title((string) $genre_slug);
        }
        if ($genre_slug === '') {
            return __('Communities', 'default');
        }
        $name = hw_seo_genre_term_name($genre_slug);
        if ($name === '') {
            return __('Communities', 'default');
        }
        /* translators: %s: genre name */
        return sprintf(__('%s Communities', 'default'), $name);
    }
}

if (!function_exists('hw_seo_communities_description')) {
    function hw_seo_communities_description($genre_slug = null) {
        $title = hw_seo_communities_title($genre_slug);
        if ($title === __('Communities', 'default')) {
            return __('Join genre and story community rooms on Hearthwrite.', 'default');
        }
        /* translators: %s: communities facet title */
        return sprintf(__('Browse %s on Hearthwrite.', 'default'), $title);
    }
}

if (!function_exists('hw_seo_collections_shelf_title_map')) {
    /**
     * @return array<string,string> archive slug => title part
     */
    function hw_seo_collections_shelf_title_map() {
        return [
            'critically-acclaimed' => __('Critically Acclaimed Web Serials', 'default'),
            'rising-stories' => __('Consistently Updated Serials', 'default'),
            'hidden-gems' => __('Hidden Gem Web Serials', 'default'),
            'most-popular' => __('Popular Web Serials', 'default'),
            'bingeable' => __('Bingeable Web Serials', 'default'),
            'strongest-fandoms' => __('Trending Web Serials', 'default'),
            'consistently-updated' => __('Consistently Updated Serials', 'default'),
            'new-noteworthy' => __('New & Noteworthy Web Serials', 'default'),
            'trending' => __('Trending Web Serials', 'default'),
        ];
    }
}

if (!function_exists('hw_seo_collections_shelf_title')) {
    function hw_seo_collections_shelf_title($slug = '') {
        $slug = sanitize_title((string) $slug);
        if ($slug === '' && function_exists('hw_collection_archive_is_request') && hw_collection_archive_is_request()) {
            $slug = sanitize_title((string) get_query_var('hw_collection_slug'));
        }
        $map = hw_seo_collections_shelf_title_map();
        if ($slug !== '' && isset($map[$slug])) {
            return $map[$slug];
        }
        if ($slug !== '' && function_exists('hw_collection_archive_config_map')) {
            $cfg = hw_collection_archive_config_map();
            if (isset($cfg[$slug]['title'])) {
                return sprintf(__('%s Web Serials', 'default'), (string) $cfg[$slug]['title']);
            }
        }
        return __('Story Collections', 'default');
    }
}

if (!function_exists('hw_seo_collections_hub_is_page')) {
    function hw_seo_collections_hub_is_page() {
        if (function_exists('hw_collections_is_bleed_page')) {
            return (bool) hw_collections_is_bleed_page();
        }
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        return ($post instanceof WP_Post) && has_shortcode((string) $post->post_content, 'hearthwrite_collections');
    }
}

if (!function_exists('hw_seo_resolve_title_part')) {
    /**
     * @return string|null Null if this request is not a discovery SEO surface.
     */
    function hw_seo_resolve_title_part() {
        if (is_admin()) {
            return null;
        }
        if (function_exists('hw_rankings_is_board_page') && hw_rankings_is_board_page()) {
            return hw_seo_rankings_title();
        }
        if (function_exists('hw_explore_is_page') && hw_explore_is_page()) {
            return hw_seo_explore_title();
        }
        if (hw_seo_communities_is_hub()) {
            return hw_seo_communities_title();
        }
        if (function_exists('hw_collection_archive_is_request') && hw_collection_archive_is_request()) {
            return hw_seo_collections_shelf_title();
        }
        if (hw_seo_collections_hub_is_page()) {
            return __('Story Collections', 'default');
        }
        if (function_exists('hw_suggestions_is_page') && hw_suggestions_is_page()) {
            return __('Platform Suggestions', 'default');
        }
        return null;
    }
}

if (!function_exists('hw_seo_resolve_description')) {
    /**
     * @return string|null
     */
    function hw_seo_resolve_description() {
        if (is_admin()) {
            return null;
        }
        if (function_exists('hw_rankings_is_board_page') && hw_rankings_is_board_page()) {
            return hw_seo_rankings_description();
        }
        if (function_exists('hw_explore_is_page') && hw_explore_is_page()) {
            return hw_seo_explore_description();
        }
        if (hw_seo_communities_is_hub()) {
            return hw_seo_communities_description();
        }
        if (function_exists('hw_collection_archive_is_request') && hw_collection_archive_is_request()) {
            $slug = sanitize_title((string) get_query_var('hw_collection_slug'));
            if (function_exists('hw_collection_archive_config_map')) {
                $cfg = hw_collection_archive_config_map();
                if (!empty($cfg[$slug]['description'])) {
                    return (string) $cfg[$slug]['description'];
                }
            }
            return __('Curated web serial shelves on Hearthwrite.', 'default');
        }
        if (hw_seo_collections_hub_is_page()) {
            return __('Browse curated web serial collections — critically acclaimed, hidden gems, trending, and more.', 'default');
        }
        if (function_exists('hw_suggestions_is_page') && hw_suggestions_is_page()) {
            return __('Post ideas, report bugs, and vote on what Hearthwrite should build next.', 'default');
        }
        return null;
    }
}

if (!function_exists('hw_seo_title_parts_filter')) {
    function hw_seo_title_parts_filter($parts) {
        if (!is_array($parts)) {
            return $parts;
        }
        $title = hw_seo_resolve_title_part();
        if ($title !== null && $title !== '') {
            $parts['title'] = $title;
        }
        return $parts;
    }
}
add_filter('document_title_parts', 'hw_seo_title_parts_filter', 20);

if (!function_exists('hw_seo_meta_description_output')) {
    function hw_seo_meta_description_output() {
        $desc = hw_seo_resolve_description();
        if ($desc === null || $desc === '') {
            return;
        }
        echo '<meta name="description" content="' . esc_attr($desc) . '" />' . "\n";
    }
}
add_action('wp_head', 'hw_seo_meta_description_output', 2);

if (!function_exists('hw_seo_client_payload')) {
    /**
     * Shared localize payload for live document.title updates.
     *
     * @return array{siteName:string,sep:string,titles:array<string,string>}
     */
    function hw_seo_client_payload(array $titles = []) {
        return [
            'siteName' => hw_seo_site_name(),
            'sep' => hw_seo_document_separator(),
            'titles' => $titles,
        ];
    }
}
