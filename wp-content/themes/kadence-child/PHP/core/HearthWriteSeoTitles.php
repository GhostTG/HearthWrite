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
        $rating = (float) get_post_meta($story_id, 'average_rating', true);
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
        $excerpt = (string) get_the_excerpt($story_id);
        if ($excerpt === '') {
            foreach (['blurb', 'hw_blurb', 'synopsis'] as $key) {
                $meta = (string) get_post_meta($story_id, $key, true);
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
        if ($uid <= 0) {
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
     * Account / money / inbox surfaces should not be indexed.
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
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        return in_array((string) $post->post_name, ['wallet', 'settings', 'studio', 'messages', 'notifications', 'cosmetics', 'contests', 'for-authors'], true);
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

if (!function_exists('hw_seo_og_card_url')) {
    /**
     * @param array<mixed> $args
     * @return mixed
     */
    function hw_seo_og_card_url(array $args) {
        return add_query_arg($args, rest_url('hearthwrite/v1/og-card'));
    }
}

if (!function_exists('hw_seo_open_graph_output')) {
    function hw_seo_open_graph_output() {
        if (is_admin() || hw_seo_is_private_surface()) {
            return;
        }
        $title = wp_get_document_title();
        $desc = hw_seo_resolve_description();
        $url = '';
        $image = '';
        $is_og_card = false;
        $type = 'website';

        if (is_singular('story')) {
            $id = (int) get_the_ID();
            $url = (string) get_permalink($id);
            $type = 'book';
            $image = hw_seo_og_card_url(['kind' => 'story', 'id' => $id]);
            $is_og_card = true;
            if ($desc === null || $desc === '') {
                $desc = hw_seo_story_description($id);
            }
        } elseif (is_singular('chapter')) {
            $id = (int) get_the_ID();
            $url = (string) get_permalink($id);
            $type = 'article';
            $image = hw_seo_og_card_url(['kind' => 'chapter', 'id' => $id]);
            $is_og_card = true;
            if ($desc === null || $desc === '') {
                $desc = hw_seo_chapter_description($id);
            }
        } elseif (function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            $uid = hw_seo_profile_user_id();
            $url = function_exists('hw_profile_url_for_user') && $uid > 0
                ? (string) hw_profile_url_for_user($uid)
                : home_url('/profile/');
            $type = 'profile';
            if ($uid > 0) {
                $image = hw_seo_og_card_url(['kind' => 'profile', 'id' => $uid]);
                $is_og_card = true;
            }
        } elseif (hw_seo_collections_hub_is_page()) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
            $rec_id = isset($_GET['rec_list']) ? absint($_GET['rec_list']) : 0;
            if ($rec_id > 0) {
                $url = function_exists('hw_custom_list_share_url')
                    ? hw_custom_list_share_url($rec_id)
                    : add_query_arg('rec_list', $rec_id, home_url('/collections/'));
                $image = hw_seo_og_card_url(['kind' => 'rec_list', 'id' => $rec_id]);
                $is_og_card = true;
            } else {
                $url = home_url('/collections/');
                $image = hw_seo_og_card_url(['kind' => 'site', 'slug' => 'collections']);
                $is_og_card = true;
            }
        } elseif (hw_seo_communities_is_hub()) {
            $url = home_url(add_query_arg([]));
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query params
            $comm_slug = isset($_GET['hw_community']) ? sanitize_title((string) wp_unslash($_GET['hw_community'])) : '';
            $space_id = (isset($_GET['hw_space']) && $_GET['hw_space'] === 'story' && isset($_GET['hw_space_id']))
                ? absint($_GET['hw_space_id'])
                : 0;
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            if ($space_id > 0) {
                $image = hw_seo_og_card_url(['kind' => 'story_community', 'id' => $space_id]);
            } else {
                $image = hw_seo_og_card_url(['kind' => 'community', 'slug' => $comm_slug !== '' ? $comm_slug : 'hub']);
            }
            $is_og_card = true;
        } else {
            $url = home_url(add_query_arg([]));
            $image = hw_seo_og_card_url(['kind' => 'site']);
            $is_og_card = true;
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
        echo '<meta name="theme-color" id="hw-theme-color" content="' . esc_attr(function_exists('hw_ui_theme_color_hex') ? hw_ui_theme_color_hex() : '#2b1a14') . '" />' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr($site) . '" />' . "\n";
        echo '<meta property="og:type" content="' . esc_attr($type) . '" />' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . "\n";
        if ($url !== '') {
            echo '<meta property="og:url" content="' . esc_url($url) . '" />' . "\n";
        }
        if (is_string($desc) && $desc !== '') {
            echo '<meta property="og:description" content="' . esc_attr($desc) . '" />' . "\n";
            echo '<meta name="twitter:description" content="' . esc_attr($desc) . '" />' . "\n";
        }
        if ($image !== '') {
            echo '<meta property="og:image" content="' . esc_url($image) . '" />' . "\n";
            if ($is_og_card) {
                echo '<meta property="og:image:width" content="1200" />' . "\n";
                echo '<meta property="og:image:height" content="630" />' . "\n";
                echo '<meta property="og:image:type" content="image/png" />' . "\n";
            }
            echo '<meta name="twitter:image" content="' . esc_url($image) . '" />' . "\n";
        }
        echo '<meta name="twitter:card" content="' . esc_attr($image !== '' ? 'summary_large_image' : 'summary') . '" />' . "\n";
        echo '<meta name="twitter:title" content="' . esc_attr($title) . '" />' . "\n";
    }
}
add_action('wp_head', 'hw_seo_open_graph_output', 3);

if (!function_exists('hw_seo_find_ttf_font')) {
    /**
     * @param mixed $family
     * @return mixed
     */
    function hw_seo_find_ttf_font($family = 'serif_bold') {
        $candidates = [
            'serif_bold' => [
                '/usr/share/fonts/liberation/LiberationSerif-Bold.ttf',
                '/usr/share/fonts/TTF/DejaVuSerif-Bold.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSerif-Bold.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSerif-Bold.ttf',
            ],
            'serif_italic' => [
                '/usr/share/fonts/liberation/LiberationSerif-Italic.ttf',
                '/usr/share/fonts/TTF/DejaVuSerif-Italic.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSerif-Italic.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSerif-Italic.ttf',
            ],
            'serif_regular' => [
                '/usr/share/fonts/liberation/LiberationSerif-Regular.ttf',
                '/usr/share/fonts/TTF/DejaVuSerif.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSerif-Regular.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSerif.ttf',
            ],
            'sans_bold' => [
                '/usr/share/fonts/liberation/LiberationSans-Bold.ttf',
                '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            ],
        ];
        foreach ($candidates[$family] ?? [] as $path) {
            if (is_readable($path)) {
                return $path;
            }
        }
        return '';
    }
}

if (!function_exists('hw_seo_og_wrap_lines')) {
    /**
     * Wrap UTF-8 text to fit pixel width with imagettfbbox (or char fallback).
     *
     * @return list<string>
     * @param mixed $font
     * @param mixed $max_lines
     * @param mixed $max_width
     * @param mixed $size
     * @param mixed $text
     */
    function hw_seo_og_wrap_lines($text, $font, $size, $max_width, $max_lines = 3) {
        $text = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $text)) ?: '');
        if ($text === '') {
            return [];
        }
        $words = explode(' ', $text);
        $lines = [];
        $current = '';
        foreach ($words as $w) {
            $try = $current === '' ? $w : ($current . ' ' . $w);
            $width = 0;
            if ($font !== '' && function_exists('imagettfbbox')) {
                $box = @imagettfbbox($size, 0, $font, $try);
                if (is_array($box)) {
                    $width = abs($box[2] - $box[0]);
                }
            } else {
                $width = mb_strlen($try) * ($size * 0.58);
            }
            if ($width <= $max_width || $current === '') {
                $current = $try;
            } else {
                $lines[] = $current;
                $current = $w;
                if (count($lines) >= $max_lines) {
                    break;
                }
            }
        }
        if (count($lines) < $max_lines && $current !== '') {
            $lines[] = $current;
        } elseif (count($lines) === $max_lines && $current !== '') {
            $lines[$max_lines - 1] = rtrim(mb_substr($lines[$max_lines - 1], 0, max(8, mb_strlen($lines[$max_lines - 1]) - 2))) . '…';
        }
        return array_slice($lines, 0, $max_lines);
    }
}

if (!function_exists('hw_seo_og_draw_text')) {
    /**
     * @param mixed $color
     * @param mixed $font
     * @param mixed $im
     * @param mixed $size
     * @param mixed $text
     * @param mixed $x
     * @param mixed $y
     * @return void
     */
    function hw_seo_og_draw_text($im, $size, $x, $y, $color, $font, $text) {
        if ($font !== '' && function_exists('imagettftext')) {
            @imagettftext($im, $size, 0, (int) $x, (int) $y, $color, $font, (string) $text);
        } else {
            imagestring($im, 5, (int) $x, max(0, (int) $y - 14), (string) $text, $color);
        }
    }
}

if (!function_exists('hw_seo_resolve_og_card_data')) {
    /**
     * Resolve badge, title, byline, meta line, excerpt, and optional cover file for OG PNG card.
     *
     * @return array{badge:string,title:string,byline:string,meta:string,excerpt:string,cover_file:string}
     * @param mixed $id
     * @param mixed $kind
     * @param mixed $slug
     */
    function hw_seo_resolve_og_card_data($kind, $id, $slug = '') {
        $kind = sanitize_key((string) $kind);
        $id = absint($id);
        $slug = sanitize_title((string) $slug);
        $data = [
            'badge' => 'HEARTHWRITE',
            'title' => hw_seo_site_name() ?: 'Hearthwrite',
            'byline' => __('Serialized fiction, living shelves & reader communities', 'default'),
            'meta' => __('Read & write serialized stories', 'default'),
            'excerpt' => __('Discover web serials, discuss paragraph-by-paragraph with fellow readers, and curate shareable reading shelves.', 'default'),
            'cover_file' => '',
        ];

        $resolve_cover_file = static function ($story_id) {
            $thumb_id = (int) get_post_thumbnail_id((int) $story_id);
            if ($thumb_id <= 0) {
                return '';
            }
            $file = get_attached_file($thumb_id);
            return (is_string($file) && is_readable($file)) ? $file : '';
        };

        if ($kind === 'story' && $id > 0 && get_post_status($id) === 'publish') {
            $author_id = (int) get_post_field('post_author', $id);
            $author = (string) get_the_author_meta('display_name', $author_id);
            $data['badge'] = 'WEB SERIAL';
            $data['title'] = html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8');
            $data['byline'] = $author !== '' ? sprintf(__('by %s', 'default'), $author) : '';
            $data['meta'] = hw_seo_story_meta_line($id);
            $data['excerpt'] = hw_seo_story_description($id, false);
            $data['cover_file'] = $resolve_cover_file($id);
        } elseif ($kind === 'chapter' && $id > 0 && get_post_status($id) === 'publish') {
            $story_id = hw_seo_chapter_story_id($id);
            $story_title = $story_id > 0 ? html_entity_decode(get_the_title($story_id), ENT_QUOTES, 'UTF-8') : '';
            $author_id = (int) get_post_field('post_author', $story_id > 0 ? $story_id : $id);
            $author = (string) get_the_author_meta('display_name', $author_id);
            $data['badge'] = 'CHAPTER RELEASE';
            $data['title'] = html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8');
            $data['byline'] = $story_title !== ''
                ? ($author !== '' ? ($story_title . ' · by ' . $author) : $story_title)
                : ($author !== '' ? ('by ' . $author) : '');
            $data['meta'] = $story_id > 0 ? hw_seo_story_meta_line($story_id) : '';
            $data['excerpt'] = hw_seo_chapter_description($id);
            if ($story_id > 0) {
                $data['cover_file'] = $resolve_cover_file($story_id);
            }
        } elseif ($kind === 'rec_list' && $id > 0 && function_exists('hw_get_public_rec_list')) {
            $rec = hw_get_public_rec_list($id, false);
            if (is_array($rec)) {
                $count = (int) ($rec['story_count'] ?? 0);
                $data['badge'] = 'CURATED REC LIST';
                $data['title'] = html_entity_decode((string) ($rec['title'] ?? 'Reading List'), ENT_QUOTES, 'UTF-8');
                $data['byline'] = sprintf(__('Curated by %s', 'default'), (string) ($rec['curator_name'] ?? 'Hearthwrite Reader'));
                $data['meta'] = sprintf(_n('%d recommended story', '%d recommended stories', $count, 'default'), $count);
                $data['excerpt'] = trim((string) ($rec['description'] ?? '')) ?: __('Explore this reader-curated shelf on Hearthwrite Collections.', 'default');
                $first_sid = (int) ($rec['stories'][0]['id'] ?? 0);
                if ($first_sid > 0) {
                    $data['cover_file'] = $resolve_cover_file($first_sid);
                }
            }
        } elseif ($kind === 'story_community' && $id > 0 && get_post_status($id) === 'publish') {
            $data['badge'] = 'STORY COMMUNITY';
            $data['title'] = html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8') . ' — Community';
            $data['byline'] = __('Reader theories, spoiler-safe chapter threads & discussions', 'default');
            $data['meta'] = hw_seo_story_meta_line($id);
            $data['excerpt'] = hw_seo_story_description($id, false);
            $data['cover_file'] = $resolve_cover_file($id);
        } elseif ($kind === 'community') {
            $data['badge'] = 'COMMUNITY ROOM';
            if ($slug !== '' && $slug !== 'hub') {
                $label = ucwords(str_replace('-', ' ', $slug));
                $data['title'] = $label . ' Community';
                $data['byline'] = __('Hearthwrite Communities', 'default');
                $data['excerpt'] = sprintf(__('Join readers and authors in the %s community on Hearthwrite.', 'default'), $label);
            } else {
                $data['title'] = __('Hearthwrite Communities', 'default');
                $data['byline'] = __('Genre halls, craft circles & story fandoms', 'default');
            }
        } elseif ($kind === 'profile' && $id > 0) {
            $u = get_user_by('id', $id);
            if ($u) {
                $data['badge'] = 'MEMBER PROFILE';
                $data['title'] = (string) ($u->display_name ?: $u->user_login);
                $data['byline'] = '@' . (string) $u->user_nicename;
                $bio = trim((string) get_user_meta($id, 'hw_profile_bio', true));
                $data['excerpt'] = $bio !== '' ? $bio : sprintf(__('Explore %s’s stories, reading shelves, and badges on Hearthwrite.', 'default'), $data['title']);
            }
        } elseif ($kind === 'site' && $slug === 'collections') {
            $data['badge'] = 'COLLECTIONS';
            $data['title'] = __('Hearthwrite Story Collections', 'default');
            $data['byline'] = __('Trending · Genre Spotlight · Hidden Gems · Community Rec Lists', 'default');
        }
        return $data;
    }
}

add_action('rest_api_init', static function () {
    register_rest_route('hearthwrite/v1', '/og-card', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $req) {
            if (!function_exists('imagecreatetruecolor')) {
                return new WP_Error('gd_unavailable', 'Image renderer unavailable.', ['status' => 501]);
            }
            $kind = sanitize_key((string) $req->get_param('kind'));
            $id = absint($req->get_param('id'));
            $slug = sanitize_title((string) $req->get_param('slug'));
            $card = hw_seo_resolve_og_card_data($kind, $id, $slug);

            $w = 1200;
            $h = 630;
            $im = imagecreatetruecolor($w, $h);
            imagealphablending($im, true);
            imagesavealpha($im, true);

            // Walnut Clay palette colors (server-side GD bitmap).
            $bg = imagecolorallocate($im, 35, 26, 21);          // #231a15 walnut ground
            $slab = imagecolorallocate($im, 47, 35, 29);        // #2f231d raised clay slab
            $slab_border = imagecolorallocate($im, 72, 54, 44); // subtle warm rim
            $accent = imagecolorallocate($im, 184, 92, 58);     // #b85c3a locked ember accent
            $accent_soft = imagecolorallocate($im, 205, 138, 110); // #cd8a6e dark-mode link tone
            $ink = imagecolorallocate($im, 244, 236, 228);      // warm ivory ink
            $muted = imagecolorallocate($im, 188, 171, 158);    // muted prose ink
            $pill_bg = imagecolorallocate($im, 60, 44, 36);

            imagefilledrectangle($im, 0, 0, $w, $h, $bg);
            // Outer slab + top ember bar.
            imagefilledrectangle($im, 36, 36, $w - 36, $h - 36, $slab);
            imagerectangle($im, 36, 36, $w - 36, $h - 36, $slab_border);
            imagefilledrectangle($im, 36, 36, $w - 36, 46, $accent);

            $text_x = 84;
            $max_w = 1030;

            // Optional 2:3 book cover composite on the left.
            if ($card['cover_file'] !== '') {
                $raw_bytes = @file_get_contents($card['cover_file']);
                $cov = $raw_bytes !== false ? @imagecreatefromstring($raw_bytes) : false;
                if ($cov !== false) {
                    $cw = imagesx($cov);
                    $ch = imagesy($cov);
                    $dst_w = 276;
                    $dst_h = 414;
                    $dst_x = 78;
                    $dst_y = 112;
                    imagefilledrectangle($im, $dst_x - 4, $dst_y - 4, $dst_x + $dst_w + 4, $dst_y + $dst_h + 4, $slab_border);
                    imagecopyresampled($im, $cov, $dst_x, $dst_y, 0, 0, $dst_w, $dst_h, $cw, $ch);
                    imagedestroy($cov);
                    $text_x = 396;
                    $max_w = 720;
                }
            }

            $f_serif_b = hw_seo_find_ttf_font('serif_bold');
            $f_serif_i = hw_seo_find_ttf_font('serif_italic');
            $f_serif_r = hw_seo_find_ttf_font('serif_regular');
            $f_sans_b = hw_seo_find_ttf_font('sans_bold');

            // Badge pill
            $badge_w = max(140, (int) (strlen($card['badge']) * 11 + 32));
            imagefilledrectangle($im, $text_x, 96, $text_x + $badge_w, 130, $pill_bg);
            imagefilledrectangle($im, $text_x, 96, $text_x + 5, 130, $accent);
            hw_seo_og_draw_text($im, 12, $text_x + 16, 118, $accent_soft, $f_sans_b, $card['badge']);

            // Title (up to 2 lines)
            $title_lines = hw_seo_og_wrap_lines($card['title'], $f_serif_b, 38, $max_w, 2);
            $y = 192;
            foreach ($title_lines as $tl) {
                hw_seo_og_draw_text($im, 38, $text_x, $y, $ink, $f_serif_b, $tl);
                $y += 52;
            }

            // Byline
            if ($card['byline'] !== '') {
                hw_seo_og_draw_text($im, 19, $text_x, $y + 4, $accent_soft, $f_serif_i ?: $f_serif_r, $card['byline']);
                $y += 40;
            }

            // Meta stats line
            if ($card['meta'] !== '') {
                hw_seo_og_draw_text($im, 14, $text_x, $y + 4, $muted, $f_sans_b, $card['meta']);
                $y += 36;
            }

            // Excerpt (up to 3 lines)
            if ($card['excerpt'] !== '') {
                $ex_lines = hw_seo_og_wrap_lines($card['excerpt'], $f_serif_r, 16, $max_w, 3);
                $y += 8;
                foreach ($ex_lines as $el) {
                    if ($y > 505) {
                        break;
                    }
                    hw_seo_og_draw_text($im, 16, $text_x, $y, $muted, $f_serif_r, $el);
                    $y += 28;
                }
            }

            // Footer brand signature
            hw_seo_og_draw_text($im, 14, $text_x, 554, $accent_soft, $f_sans_b, 'Hearthwrite');

            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            status_header(200);
            header('Content-Type: image/png');
            header('Cache-Control: public, max-age=3600');
            if (!empty($request->get_param('download'))) {
                $fname = 'hearthwrite-' . sanitize_file_name($kind . ($id > 0 ? '-' . $id : '')) . '-promo.png';
                header('Content-Disposition: attachment; filename="' . $fname . '"');
            }
            imagepng($im);
            imagedestroy($im);
            exit;
        },
    ]);
});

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
add_filter('wp_robots', 'hw_seo_robots_filter', 20);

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

require_once function_exists('kchw_hw_resolve_php_path')
    ? kchw_hw_resolve_php_path('HearthWriteHoldingPages.php')
    : dirname(__DIR__) . '/content/HearthWriteHoldingPages.php';
