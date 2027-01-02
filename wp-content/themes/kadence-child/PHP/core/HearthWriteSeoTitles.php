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

require_once __DIR__ . '/HearthWriteSeoCanonicalRss.php';

if (!function_exists('hw_seo_document_separator')) {
    function hw_seo_document_separator() {
        return (string) apply_filters('document_title_separator', '-');
    }
}

if (!function_exists('hw_seo_site_name')) {
    function hw_seo_site_name() {
        $name = (string) get_bloginfo('name', 'display');
        if (strcasecmp(trim($name), 'HearthWrite') === 0) {
            return 'HearthWrite';
        }
        return $name;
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
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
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
            'breakout' => __('Breakout', 'default'),
            'fresh_ink' => __('Fresh Ink', 'default'),
            'most_shelved' => __('Most Shelved', 'default'),
            'completed' => __('Completed', 'default'),
            'weekend_reads' => __('Weekend Reads', 'default'),
        ];
    }
}

if (!function_exists('hw_seo_explore_request_genre_slug')) {
    /**
     * Primary genre slug from shareable Explore query params.
     */
    function hw_seo_explore_request_genre_slug() {
        $raw = '';
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query param
        if (isset($_GET['genre'])) {
            $raw = sanitize_text_field(wp_unslash((string) $_GET['genre']));
        } elseif (isset($_GET['hw_genre'])) {
            $raw = sanitize_text_field(wp_unslash((string) $_GET['hw_genre']));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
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
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query param
        if (isset($_GET['sort_by'])) {
            $sort = sanitize_key((string) wp_unslash($_GET['sort_by']));
        } elseif (isset($_GET['sort'])) {
            $sort = sanitize_key((string) wp_unslash($_GET['sort']));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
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
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query param
        if (isset($_GET['search'])) {
            $q = sanitize_text_field(wp_unslash((string) $_GET['search']));
        } elseif (isset($_GET['q'])) {
            $q = sanitize_text_field(wp_unslash((string) $_GET['q']));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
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

if (!function_exists('hw_seo_communities_is_page')) {
    /**
     * True on the /communities/ page regardless of hw_space query param.
     */
    function hw_seo_communities_is_page(): bool {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        return $post->post_name === 'communities'
            || has_shortcode((string) $post->post_content, 'hearthwrite_communities');
    }
}

if (!function_exists('hw_seo_communities_story_space_id')) {
    /**
     * Story ID when viewing a story-specific community room (?hw_space=story&hw_space_id=N).
     */
    function hw_seo_communities_story_space_id(): int {
        if (!hw_seo_communities_is_page()) {
            return 0;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query params
        $space = isset($_GET['hw_space']) ? sanitize_key((string) wp_unslash($_GET['hw_space'])) : '';
        if ($space !== 'story') {
            return 0;
        }
        return isset($_GET['hw_space_id']) ? absint(wp_unslash($_GET['hw_space_id'])) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }
}

if (!function_exists('hw_seo_communities_is_hub')) {
    function hw_seo_communities_is_hub() {
        if (!hw_seo_communities_is_page()) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
        $space = isset($_GET['hw_space']) ? sanitize_key((string) wp_unslash($_GET['hw_space'])) : '';
        return $space === '';
    }
}

if (!function_exists('hw_seo_communities_title')) {
    function hw_seo_communities_title($genre_slug = null) {
        if ($genre_slug === null) {
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query param
            $genre_slug = isset($_GET['hw_genre'])
                ? sanitize_title((string) wp_unslash($_GET['hw_genre']))
                : '';
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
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
        $story_space_id = hw_seo_communities_story_space_id();
        if ($story_space_id > 0 && get_post_status($story_space_id) === 'publish') {
            return sprintf(
                /* translators: %s: story title */
                __('%s — Community', 'default'),
                (string) get_the_title($story_space_id)
            );
        }
        if (hw_seo_communities_is_hub()) {
            return hw_seo_communities_title();
        }
        if (function_exists('hw_collection_archive_is_request') && hw_collection_archive_is_request()) {
            return hw_seo_collections_shelf_title();
        }
        if (hw_seo_collections_hub_is_page()) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
            $rec_id = isset($_GET['rec_list']) ? absint($_GET['rec_list']) : 0;
            if ($rec_id > 0 && function_exists('hw_get_public_rec_list')) {
                $rec = hw_get_public_rec_list($rec_id, false);
                if (is_array($rec) && !empty($rec['title'])) {
                    return sprintf(
                        /* translators: 1: reading list title, 2: curator name */
                        __('%1$s — Curated by %2$s', 'default'),
                        (string) $rec['title'],
                        (string) ($rec['curator_name'] ?? __('Hearthwrite Reader', 'default'))
                    );
                }
            }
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
        $story_space_id = hw_seo_communities_story_space_id();
        if ($story_space_id > 0 && get_post_status($story_space_id) === 'publish') {
            $story_title = (string) get_the_title($story_space_id);
            $story_desc = hw_seo_story_description($story_space_id, false);
            if ($story_desc !== '') {
                return hw_seo_trim_plain($story_title . ' community — ' . $story_desc, 165);
            }
            return sprintf(
                /* translators: %s: story title */
                __('Reader theories, chapter threads, and discussions for %s on Hearthwrite.', 'default'),
                $story_title
            );
        }
        if (hw_seo_communities_is_hub()) {
            return hw_seo_communities_description();
        }
        if (function_exists('hw_collection_archive_is_request') && hw_collection_archive_is_request()) {
            $slug = sanitize_title((string) get_query_var('hw_collection_slug'));
            if (function_exists('hw_collection_archive_config_map')) {
                $cfg = hw_collection_archive_config_map();
                if (!empty($cfg[$slug]['title'])) {
                    return sprintf(
                        /* translators: %s: collection shelf title */
                        __('Browse %s web serials on Hearthwrite.', 'default'),
                        (string) $cfg[$slug]['title']
                    );
                }
            }
            return __('Curated web serial shelves on Hearthwrite.', 'default');
        }
        if (hw_seo_collections_hub_is_page()) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
            $rec_id = isset($_GET['rec_list']) ? absint($_GET['rec_list']) : 0;
            if ($rec_id > 0 && function_exists('hw_get_public_rec_list')) {
                $rec = hw_get_public_rec_list($rec_id, false);
                if (is_array($rec)) {
                    $count = (int) ($rec['story_count'] ?? count((array) ($rec['stories'] ?? [])));
                    $curator = (string) ($rec['curator_name'] ?? __('Hearthwrite Reader', 'default'));
                    $blurb = trim((string) ($rec['description'] ?? ''));
                    if ($blurb !== '') {
                        return hw_seo_trim_plain(sprintf('%s · %d stories curated by %s on Hearthwrite.', $blurb, $count, $curator), 165);
                    }
                    return sprintf(
                        /* translators: 1: story count, 2: curator name */
                        __('A curated reading list of %1$d stories by %2$s on Hearthwrite.', 'default'),
                        $count,
                        $curator
                    );
                }
            }
            return __('Browse curated web serial collections — critically acclaimed, hidden gems, trending, and more.', 'default');
        }
        if (function_exists('hw_suggestions_is_page') && hw_suggestions_is_page()) {
            return __('Post ideas, report bugs, and vote on what Hearthwrite should build next.', 'default');
        }
        if (is_singular('story')) {
            return hw_seo_story_description((int) get_the_ID());
        }
        if (is_singular('chapter')) {
            return hw_seo_chapter_description((int) get_the_ID());
        }
        if (function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            return hw_seo_profile_description();
        }
        return null;
    }
}

if (!function_exists('hw_seo_trim_plain')) {
    function hw_seo_trim_plain($text, $max = 160) {
        $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $text)));
        if ($text === '') {
            return '';
        }
        if (function_exists('mb_strlen') && mb_strlen($text) > $max) {
            return rtrim(mb_substr($text, 0, $max - 1)) . '…';
        }
        if (strlen($text) > $max) {
            return rtrim(substr($text, 0, $max - 1)) . '…';
        }
        return $text;
    }
}

if (!function_exists('hw_seo_chapter_story_id')) {
    /**
     * @param mixed $chapter_id
     * @return mixed
     */
    function hw_seo_chapter_story_id($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0) {
            return 0;
        }
        $raw = get_post_meta($chapter_id, 'story', true);
        if (is_array($raw)) {
            $sid = isset($raw['ID']) ? (int) $raw['ID'] : (isset($raw[0]) ? (int) $raw[0] : 0);
            if ($sid > 0) {
                return $sid;
            }
        } elseif (is_numeric($raw) && (int) $raw > 0) {
            return (int) $raw;
        }
        return (int) get_post_meta($chapter_id, 'story_id', true);
    }
}

if (!function_exists('hw_seo_story_meta_line')) {
    /**
     * @param mixed $story_id
     * @return mixed
     */
    function hw_seo_story_meta_line($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $bits = [];
        if (taxonomy_exists('genre')) {
            $terms = get_the_terms($story_id, 'genre');
            if (is_array($terms) && !empty($terms) && $terms[0] instanceof WP_Term) {
                $bits[] = (string) $terms[0]->name;
            }
        }
        $chapters = function_exists('hw_home_get_story_chapter_count')
            ? (int) hw_home_get_story_chapter_count($story_id)
            : (int) get_post_meta($story_id, 'hw_chapter_count', true);
        if ($chapters > 0) {
            $bits[] = sprintf(_n('%d chapter', '%d chapters', $chapters, 'default'), $chapters);
        }
        $rating = hw_seo_story_rating_value($story_id);
        if ($rating >= 0.5) {
            $bits[] = number_format_i18n($rating, 1) . ' ★';
        }
        return implode(' · ', $bits);
    }
}

if (!function_exists('hw_seo_story_description')) {
    /**
     * @param mixed $include_meta
     */
    function hw_seo_story_description($story_id, $include_meta = true) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $meta_line = $include_meta ? hw_seo_story_meta_line($story_id) : '';
        $excerpt = '';
        if (function_exists('hw_story_synopsis_text')) {
            $excerpt = trim(wp_strip_all_tags((string) hw_story_synopsis_text($story_id)));
        }
        if ($excerpt === '') {
            $excerpt = trim(wp_strip_all_tags((string) get_the_excerpt($story_id)));
        }
        if ($excerpt === '') {
            foreach (['hw_story_synopsis', 'synopsis', 'blurb', 'hw_blurb'] as $key) {
                $meta = trim(wp_strip_all_tags((string) get_post_meta($story_id, $key, true)));
                if ($meta !== '') {
                    $excerpt = $meta;
                    break;
                }
            }
        }
        if ($excerpt === '') {
            $excerpt = (string) get_post_field('post_content', $story_id);
        }
        $prefix = $meta_line !== '' ? ($meta_line . ' — ') : '';
        $trimmed = hw_seo_trim_plain($prefix . $excerpt, 165);
        if ($trimmed !== '' && $trimmed !== rtrim($prefix)) {
            return $trimmed;
        }
        return sprintf(
            /* translators: %s: story title */
            __('Read %s, a web serial on Hearthwrite.', 'default'),
            get_the_title($story_id)
        );
    }
}

if (!function_exists('hw_seo_chapter_description')) {
    function hw_seo_chapter_description($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0) {
            return '';
        }
        $story_id = hw_seo_chapter_story_id($chapter_id);
        $story = $story_id > 0 ? get_the_title($story_id) : '';
        if (function_exists('hw_chapter_is_gated') && hw_chapter_is_gated($chapter_id)) {
            if ($story !== '') {
                return sprintf(
                    /* translators: %s: story title */
                    __('An advance chapter of %s on Hearthwrite.', 'default'),
                    $story
                );
            }
            return __('An advance chapter on Hearthwrite.', 'default');
        }
        $excerpt = hw_seo_trim_plain((string) get_the_excerpt($chapter_id), 140);
        if ($excerpt === '') {
            $excerpt = hw_seo_trim_plain((string) get_post_field('post_content', $chapter_id), 140);
        }
        if ($story !== '' && $excerpt !== '') {
            return $story . ' — ' . $excerpt;
        }
        if ($excerpt !== '') {
            return $excerpt;
        }
        if ($story !== '') {
            return sprintf(
                /* translators: %s: story title */
                __('A chapter of %s on Hearthwrite.', 'default'),
                $story
            );
        }
        return __('Read this chapter on Hearthwrite.', 'default');
    }
}

if (!function_exists('hw_seo_profile_user_id')) {
    function hw_seo_profile_user_id() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query param
        if (isset($_GET['user'])) {
            return absint(wp_unslash($_GET['user']));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        return is_user_logged_in() ? get_current_user_id() : 0;
    }
}

if (!function_exists('hw_seo_profile_description')) {
    function hw_seo_profile_description() {
        $uid = hw_seo_profile_user_id();
        if ($uid <= 0 || !hw_seo_profile_is_public($uid)) {
            return __('Member profiles on Hearthwrite.', 'default');
        }
        $bio = '';
        if (function_exists('hw_profile_get_bio')) {
            $bio = (string) hw_profile_get_bio($uid);
        }
        if ($bio === '') {
            $bio = (string) get_user_meta($uid, 'hw_profile_bio', true);
        }
        $trimmed = hw_seo_trim_plain($bio);
        if ($trimmed !== '') {
            return $trimmed;
        }
        $name = (string) get_the_author_meta('display_name', $uid);
        if ($name === '') {
            return __('A Hearthwrite member profile.', 'default');
        }
        return sprintf(
            /* translators: %s: display name */
            __('%s on Hearthwrite — stories, shelves, and reading life.', 'default'),
            $name
        );
    }
}

if (!function_exists('hw_seo_is_private_surface')) {
    /**
     * Account / money / inbox / search / private-profile surfaces should not be indexed.
     */
    function hw_seo_is_private_surface() {
        if (function_exists('hw_author_dashboard_is_studio_page') && hw_author_dashboard_is_studio_page()) {
            return true;
        }
        if (function_exists('hw_settings_is_page') && hw_settings_is_page()) {
            return true;
        }
        if (function_exists('hw_wallet_is_page') && hw_wallet_is_page()) {
            return true;
        }
        if (function_exists('hw_messages_is_page') && hw_messages_is_page()) {
            return true;
        }
        if (function_exists('hw_notifications_is_page') && hw_notifications_is_page()) {
            return true;
        }
        if (function_exists('hw_cosmetics_is_page') && hw_cosmetics_is_page()) {
            return true;
        }
        if (function_exists('hw_library_is_page') && hw_library_is_page()) {
            return true;
        }
        if (function_exists('hw_auth_is_login_page') && hw_auth_is_login_page()) {
            return true;
        }
        if (function_exists('hw_explore_is_page') && hw_explore_is_page() && hw_seo_explore_request_search() !== '') {
            return true;
        }
        if (function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            $uid = hw_seo_profile_user_id();
            if ($uid > 0 && !hw_seo_profile_is_public($uid)) {
                return true;
            }
        }
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        return in_array(
            (string) $post->post_name,
            [
                'wallet',
                'settings',
                'studio',
                'messages',
                'notifications',
                'cosmetics',
                'library',
                'login',
                'register',
                'creator-onboarding',
                'contests', 'for-authors',
            ],
            true
        );
    }
}

if (!function_exists('hw_seo_rank_math_description_guard')) {
    /**
     * Suppress Rank Math's meta description whenever HearthWrite outputs one.
     *
     * @param mixed $description
     * @return mixed
     */
    function hw_seo_rank_math_description_guard($description) {
        if (is_admin()) {
            return $description;
        }
        $desc = hw_seo_resolve_description();
        if (is_string($desc) && $desc !== '') {
            return '';
        }
        return $description;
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

if (!function_exists('hw_seo_meta_description_output')) {
    function hw_seo_meta_description_output() {
        if (is_admin() || hw_seo_is_private_surface()) {
            return;
        }
        $desc = hw_seo_resolve_description();
        if ($desc === null || $desc === '') {
            return;
        }
        echo '<meta name="description" content="' . esc_attr($desc) . '" />' . "\n";
    }
}

if (!function_exists('hw_seo_og_card_version')) {
    /**
     * Compute a lightweight cache-busting version token for dynamic OG cards.
     *
     * @param string     $kind
     * @param int|string $id
     * @param string     $slug
     */
    function hw_seo_og_card_version($kind, $id = 0, $slug = ''): string {
        $kind = sanitize_key((string) $kind);
        $id = absint($id);
        $slug = sanitize_title((string) $slug);

        if (($kind === 'story' || $kind === 'story_community') && $id > 0) {
            $mod = (int) get_post_modified_time('U', true, $id);
            $thumb = (int) get_post_thumbnail_id($id);
            return ($mod > 0 ? (string) $mod : '1') . ($thumb > 0 ? '-' . $thumb : '');
        }
        if ($kind === 'chapter' && $id > 0) {
            $mod = (int) get_post_modified_time('U', true, $id);
            $sid = hw_seo_chapter_story_id($id);
            $thumb = $sid > 0 ? (int) get_post_thumbnail_id($sid) : 0;
            return ($mod > 0 ? (string) $mod : '1') . ($thumb > 0 ? '-' . $thumb : '');
        }
        if ($kind === 'rec_list' && $id > 0 && function_exists('hw_get_public_rec_list')) {
            $rec = hw_get_public_rec_list($id, false);
            if (is_array($rec) && !empty($rec['updated_at'])) {
                $ts = strtotime((string) $rec['updated_at']);
                if ($ts) {
                    return (string) $ts;
                }
            }
            return '1';
        }
        if ($kind === 'profile' && $id > 0) {
            if (!hw_seo_profile_is_public($id)) {
                return 'private';
            }
            $name = (string) get_the_author_meta('display_name', $id);
            $bio = (string) get_user_meta($id, 'hw_profile_bio', true);
            return substr(md5($name . '|' . $bio), 0, 10);
        }
        return '1';
    }
}

if (!function_exists('hw_seo_og_card_url')) {
    /**
     * @param array<mixed> $args
     * @return mixed
     */
    function hw_seo_og_card_url(array $args) {
        if (!isset($args['v']) || (string) $args['v'] === '') {
            $ver = hw_seo_og_card_version(
                (string) ($args['kind'] ?? 'site'),
                isset($args['id']) ? (int) $args['id'] : 0,
                (string) ($args['slug'] ?? '')
            );
            if ($ver !== '' && $ver !== 'private') {
                $args['v'] = $ver;
            }
        }
        return add_query_arg($args, rest_url('hearthwrite/v1/og-card'));
    }
}

if (!function_exists('hw_seo_static_og_image_url')) {
    /**
     * Resolve pre-rendered 1200x630 static OG image URL for key landing routes.
     *
     * @param string $route_key 'home' | 'authors' | 'founding'
     * @return string
     */
    function hw_seo_static_og_image_url(string $route_key = 'home'): string {
        $map = [
            'home' => 'og-home.jpg',
            'authors' => 'og-authors.jpg',
            'founding' => 'og-founding.jpg',
        ];
        $file = $map[$route_key] ?? $map['home'];
        if (!function_exists('get_stylesheet_directory') || !function_exists('get_stylesheet_directory_uri')) {
            return '';
        }
        $theme_dir = rtrim((string) get_stylesheet_directory(), "/\\");
        $abs_path = $theme_dir . '/assets/og/' . $file;
        if (!is_readable($abs_path)) {
            return '';
        }
        $ver = (int) @filemtime($abs_path);
        $base_uri = rtrim((string) get_stylesheet_directory_uri(), '/') . '/assets/og/' . $file;
        return $ver > 0 ? add_query_arg('v', (string) $ver, $base_uri) : $base_uri;
    }
}

if (!function_exists('hw_seo_open_graph_context')) {
    /**
     * Resolve Open Graph & Twitter card fields for the active request.
     * Separated from printing so surface routing (such as hw_space=story) is unit-testable.
     *
     * @return array<string,mixed>
     */
    function hw_seo_open_graph_context(): array {
        $title = wp_get_document_title();
        $desc = hw_seo_resolve_description();
        $url = hw_seo_canonical_url();
        $image = '';
        $image_type = 'image/png';
        $is_og_card = false;
        $type = 'website';
        $extra = [];

        $story_space_id = hw_seo_communities_story_space_id();
        $page_slug = '';
        if (function_exists('is_singular') && is_singular('page') && function_exists('get_queried_object')) {
            $qobj = get_queried_object();
            if ($qobj instanceof WP_Post && isset($qobj->post_name)) {
                $page_slug = sanitize_title((string) $qobj->post_name);
            }
        }

        if (is_singular('story')) {
            $id = (int) get_the_ID();
            $url = hw_seo_build_canonical_url((string) get_permalink($id));
            $type = 'book';
            $image = (string) hw_seo_og_card_url(['kind' => 'story', 'id' => $id]);
            $is_og_card = true;
            if ($desc === null || $desc === '') {
                $desc = hw_seo_story_description($id);
            }
            $author_id = (int) get_post_field('post_author', $id);
            if ($author_id > 0) {
                $author_val = (hw_seo_profile_is_public($author_id) && function_exists('hw_profile_url_for_user'))
                    ? (string) hw_profile_url_for_user($author_id)
                    : (string) get_the_author_meta('display_name', $author_id);
                if ($author_val !== '') {
                    $extra['book:author'] = $author_val;
                }
            }
            $release_date = (string) get_the_date('c', $id);
            if ($release_date !== '') {
                $extra['book:release_date'] = $release_date;
            }
        } elseif (is_singular('chapter')) {
            $id = (int) get_the_ID();
            $url = hw_seo_build_canonical_url((string) get_permalink($id));
            $type = 'article';
            $image = (string) hw_seo_og_card_url(['kind' => 'chapter', 'id' => $id]);
            $is_og_card = true;
            if ($desc === null || $desc === '') {
                $desc = hw_seo_chapter_description($id);
            }
            $pub = (string) get_the_date('c', $id);
            $mod = (string) get_the_modified_date('c', $id);
            if ($pub !== '') {
                $extra['article:published_time'] = $pub;
            }
            if ($mod !== '') {
                $extra['article:modified_time'] = $mod;
            }
        } elseif (function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            $uid = hw_seo_profile_user_id();
            $is_public = $uid > 0 && hw_seo_profile_is_public($uid);
            $url = hw_seo_canonical_url();
            $type = $is_public ? 'profile' : 'website';
            if ($is_public) {
                $image = (string) hw_seo_og_card_url(['kind' => 'profile', 'id' => $uid]);
                $is_og_card = true;
            } else {
                $static_home = hw_seo_static_og_image_url('home');
                if ($static_home !== '') {
                    $image = $static_home;
                    $image_type = 'image/jpeg';
                } else {
                    $image = (string) hw_seo_og_card_url(['kind' => 'site']);
                }
                $is_og_card = true;
            }
        } elseif (hw_seo_collections_hub_is_page()) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
            $rec_id = isset($_GET['rec_list']) ? absint(wp_unslash($_GET['rec_list'])) : 0;
            $url = hw_seo_canonical_url();
            if ($rec_id > 0) {
                $image = (string) hw_seo_og_card_url(['kind' => 'rec_list', 'id' => $rec_id]);
                $is_og_card = true;
            } else {
                $image = (string) hw_seo_og_card_url(['kind' => 'site', 'slug' => 'collections']);
                $is_og_card = true;
            }
        } elseif ($story_space_id > 0) {
            // Checked BEFORE hw_seo_communities_is_hub() because hw_space=story disables hub check.
            $url = hw_seo_canonical_url();
            $image = (string) hw_seo_og_card_url(['kind' => 'story_community', 'id' => $story_space_id]);
            $is_og_card = true;
        } elseif (hw_seo_communities_is_hub()) {
            $url = hw_seo_canonical_url();
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
            $comm_slug = isset($_GET['hw_community']) ? sanitize_title((string) wp_unslash($_GET['hw_community'])) : '';
            $image = (string) hw_seo_og_card_url(['kind' => 'community', 'slug' => $comm_slug !== '' ? $comm_slug : 'hub']);
            $is_og_card = true;
        } else {
            $url = hw_seo_canonical_url();
            $route_key = 'home';
            if ($page_slug === 'founding-authors') {
                $route_key = 'founding';
            } elseif ($page_slug === 'for-authors' || $page_slug === 'migrate-from-royal-road') {
                $route_key = 'authors';
            }
            $static_img = hw_seo_static_og_image_url($route_key);
            if ($static_img !== '') {
                $image = $static_img;
                $image_type = 'image/jpeg';
            } else {
                $image = (string) hw_seo_og_card_url(['kind' => 'site']);
            }
            $is_og_card = true;
            if ($desc === null || $desc === '') {
                if ($route_key === 'founding') {
                    $desc = __('Open to the first 100 serial authors on HearthWrite. Non-exclusive rights, 70–90% revenue splits, and the permanent First Hearth collection.', 'default');
                } elseif ($route_key === 'authors') {
                    $desc = __('Story Manager, lore index, story timelines, and procedural 2D maps in one free studio for serialized fiction.', 'default');
                } else {
                    $desc = __('Read and write serialized fiction. Free to read, and built as an independent studio for serial authors and their worlds.', 'default');
                }
            }
        }

        if ($image === '') {
            $icon = (int) get_option('site_icon');
            if ($icon > 0) {
                $src = wp_get_attachment_image_url($icon, 'full');
                $image = is_string($src) ? $src : '';
            } elseif (function_exists('get_site_icon_url')) {
                $src = (string) get_site_icon_url(512);
                $image = $src;
            }
        }

        $site = hw_seo_site_name();
        $locale = function_exists('get_locale') ? (string) get_locale() : 'en_US';
        if ($locale === '') {
            $locale = 'en_US';
        }
        $twitter_site = (string) apply_filters('hw_seo_twitter_site', '@hearthwrite');
        $image_alt = $title !== ''
            ? ($site !== '' && stripos($title, $site) === false ? ($title . ' — ' . $site) : $title)
            : $site;

        return [
            'site' => $site,
            'locale' => $locale,
            'type' => $type,
            'title' => (string) $title,
            'description' => is_string($desc) ? $desc : '',
            'url' => (string) $url,
            'image' => (string) $image,
            'image_type' => (string) $image_type,
            'image_alt' => (string) $image_alt,
            'is_og_card' => $is_og_card,
            'twitter_site' => trim($twitter_site),
            'extra' => $extra,
        ];
    }
}

if (!function_exists('hw_seo_open_graph_output')) {
    function hw_seo_open_graph_output() {
        if (is_admin() || hw_seo_is_private_surface()) {
            return;
        }
        $ctx = hw_seo_open_graph_context();
        $site = (string) $ctx['site'];
        $locale = (string) $ctx['locale'];
        $type = (string) $ctx['type'];
        $title = (string) $ctx['title'];
        $desc = (string) $ctx['description'];
        $url = (string) $ctx['url'];
        $image = (string) $ctx['image'];
        $image_type = !empty($ctx['image_type']) ? (string) $ctx['image_type'] : 'image/png';
        $image_alt = (string) $ctx['image_alt'];
        $is_og_card = !empty($ctx['is_og_card']);
        $twitter_site = (string) $ctx['twitter_site'];
        $extra = is_array($ctx['extra']) ? $ctx['extra'] : [];

        echo '<meta name="theme-color" id="hw-theme-color" content="' . esc_attr(function_exists('hw_ui_theme_color_hex') ? hw_ui_theme_color_hex() : '#2b1a14') . '" />' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr($site) . '" />' . "\n";
        echo '<meta property="og:locale" content="' . esc_attr($locale) . '" />' . "\n";
        echo '<meta property="og:type" content="' . esc_attr($type) . '" />' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . "\n";
        if ($url !== '') {
            echo '<meta property="og:url" content="' . esc_url($url) . '" />' . "\n";
        }
        if ($desc !== '') {
            echo '<meta property="og:description" content="' . esc_attr($desc) . '" />' . "\n";
            echo '<meta name="twitter:description" content="' . esc_attr($desc) . '" />' . "\n";
        }
        if ($image !== '') {
            echo '<meta property="og:image" content="' . esc_url($image) . '" />' . "\n";
            if ($image_alt !== '') {
                echo '<meta property="og:image:alt" content="' . esc_attr($image_alt) . '" />' . "\n";
            }
            if ($is_og_card) {
                echo '<meta property="og:image:width" content="1200" />' . "\n";
                echo '<meta property="og:image:height" content="630" />' . "\n";
                echo '<meta property="og:image:type" content="' . esc_attr($image_type) . '" />' . "\n";
            }
            echo '<meta name="twitter:image" content="' . esc_url($image) . '" />' . "\n";
        }
        foreach ($extra as $prop => $val) {
            if (!is_string($val) || $val === '') {
                continue;
            }
            echo '<meta property="' . esc_attr((string) $prop) . '" content="' . esc_attr($val) . '" />' . "\n";
        }
        echo '<meta name="twitter:card" content="' . esc_attr($image !== '' ? 'summary_large_image' : 'summary') . '" />' . "\n";
        if ($twitter_site !== '') {
            echo '<meta name="twitter:site" content="' . esc_attr($twitter_site) . '" />' . "\n";
        }
        echo '<meta name="twitter:title" content="' . esc_attr($title) . '" />' . "\n";
    }
}

require_once __DIR__ . '/HearthWriteSeoTitlesHelpers.php';

if (!function_exists('hw_seo_robots_filter')) {
    /**
     * @param array<string,mixed> $robots
     * @return array<string,mixed>
     */
    function hw_seo_robots_filter($robots) {
        if (!is_array($robots)) {
            $robots = [];
        }
        if (hw_seo_is_private_surface()) {
            $robots['noindex'] = true;
            $robots['nofollow'] = true;
        }
        return $robots;
    }
}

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

if (!function_exists('hw_seo_register_hooks')) {
    function hw_seo_register_hooks(): void {
        if (!function_exists('add_filter') || !function_exists('add_action')) {
            return;
        }

        add_filter('document_title_parts', 'hw_seo_title_parts_filter', 20);
        add_filter('get_canonical_url', 'hw_seo_filter_canonical_url', 20, 2);
        add_filter('wp_robots', 'hw_seo_robots_filter', 20);

        // Deduplicate WP core rel_canonical so exactly one canonical tag prints.
        if (function_exists('remove_action')) {
            remove_action('wp_head', 'rel_canonical');
        }
        add_action('wp_head', static function () {
            if (function_exists('remove_action')) {
                remove_action('wp_head', 'rel_canonical');
            }
            // Prevent Rank Math Open Graph actions from emitting duplicate OG/Twitter tags.
            if (function_exists('remove_all_actions')) {
                remove_all_actions('rank_math/opengraph/facebook');
                remove_all_actions('rank_math/opengraph/twitter');
            }
        }, 0);

        add_action('wp_head', 'hw_seo_canonical_output', 2);
        add_action('wp_head', 'hw_seo_meta_description_output', 2);
        add_action('wp_head', 'hw_seo_open_graph_output', 3);
        add_action('wp_head', 'hw_seo_story_feed_link_output', 4);

        // Rank Math deduplication guards so activating Rank Math never emits duplicate tags.
        add_filter('rank_math/opengraph/facebook', '__return_false', 99);
        add_filter('rank_math/opengraph/twitter', '__return_false', 99);
        add_filter('rank_math/json_ld', '__return_empty_array', 99);
        add_filter('rank_math/frontend/description', 'hw_seo_rank_math_description_guard', 99);
        add_filter('rank_math/frontend/canonical', '__return_false', 99);

        // Per-story chapter RSS feed routing.
        add_action('init', 'hw_seo_story_feed_register_routes', 9);
        add_filter('query_vars', 'hw_seo_story_feed_query_vars');
        add_action('parse_request', 'hw_seo_story_feed_parse_request', 1);
        add_action('template_redirect', 'hw_seo_render_story_feed', 1);
    }
}
hw_seo_register_hooks();

require_once function_exists('kchw_hw_resolve_php_path')
    ? kchw_hw_resolve_php_path('HearthWriteHoldingPages.php')
    : dirname(__DIR__) . '/content/HearthWriteHoldingPages.php';
