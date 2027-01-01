<?php
/**
 * JSON-LD structured data for Home (WebSite + Organization), Stories (Book),
 * Chapters (["Article", "Chapter"] with paywall hasPart), Collections/Rec Lists (ItemList),
 * Public Profiles (ProfilePage + Person), Explore, and Guidebook (BreadcrumbList).
 *
 * @package Kadence_Child
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteStructuredDataBuilders.php';

if (!function_exists('hw_structured_data_print')) {
    /**
     * @param list<array<string,mixed>> $graph
     */
    function hw_structured_data_print(array $graph) {
        if (!$graph) {
            return;
        }
        $payload = ['@context' => 'https://schema.org', '@graph' => $graph];
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;
        $json = function_exists('wp_json_encode')
            ? wp_json_encode($payload, $flags)
            : json_encode($payload, $flags);
        if (!is_string($json) || $json === '') {
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD payload encoded with wp_json_encode().
        echo '<script type="application/ld+json">' . $json . '</script>' . "\n";
    }
}

if (!function_exists('hw_sd_language_code')) {
    function hw_sd_language_code(): string {
        $lang = function_exists('get_bloginfo') ? (string) get_bloginfo('language') : '';
        if ($lang === '' && function_exists('get_locale')) {
            $lang = str_replace('_', '-', (string) get_locale());
        }
        return $lang !== '' ? $lang : 'en-US';
    }
}

if (!function_exists('hw_sd_logo_url')) {
    function hw_sd_logo_url(): string {
        if (function_exists('get_theme_mod') && function_exists('wp_get_attachment_image_url')) {
            $custom_logo = (int) get_theme_mod('custom_logo');
            if ($custom_logo > 0) {
                $src = wp_get_attachment_image_url($custom_logo, 'full');
                if (is_string($src) && $src !== '') {
                    return $src;
                }
            }
        }
        if (function_exists('get_site_icon_url')) {
            $src = (string) get_site_icon_url(512);
            if ($src !== '') {
                return $src;
            }
        }
        if (function_exists('hw_public_branding_ember_icon_url')) {
            $ember = (string) hw_public_branding_ember_icon_url('hearthwrite-ember-512.png');
            if ($ember !== '') {
                return $ember;
            }
        }
        return '';
    }
}

if (!function_exists('hw_sd_organization_schema')) {
    /**
     * @return array<string,mixed>
     */
    function hw_sd_organization_schema(): array {
        $name = function_exists('hw_seo_site_name') ? hw_seo_site_name() : (function_exists('get_bloginfo') ? (string) get_bloginfo('name', 'display') : 'HearthWrite');
        $home = function_exists('home_url') ? (string) home_url('/') : '/';
        $same_as = function_exists('apply_filters')
            ? (array) apply_filters('hw_seo_organization_same_as', [])
            : [];
        return hw_sd_build_organization_schema([
            'name' => $name !== '' ? $name : 'HearthWrite',
            'url' => $home,
            'logo' => hw_sd_logo_url(),
            'same_as' => $same_as,
        ]);
    }
}

if (!function_exists('hw_sd_story_status_label')) {
    function hw_sd_story_status_label(int $story_id): string {
        if (function_exists('wp_get_object_terms') && function_exists('taxonomy_exists') && taxonomy_exists('story_status')) {
            $terms = wp_get_object_terms($story_id, 'story_status', ['fields' => 'names']);
            if (is_array($terms) && !empty($terms)) {
                return trim((string) $terms[0]);
            }
        }
        foreach (['hw_story_status', 'story_status'] as $meta_key) {
            $val = trim((string) get_post_meta($story_id, $meta_key, true));
            if ($val !== '') {
                return ucfirst($val);
            }
        }
        return '';
    }
}

if (!function_exists('hw_sd_chapter_word_count')) {
    function hw_sd_chapter_word_count(int $chapter_id): int {
        foreach (['hw_word_count', 'word_count', 'hw_chapter_word_count'] as $meta_key) {
            $wc = (int) get_post_meta($chapter_id, $meta_key, true);
            if ($wc > 0) {
                return $wc;
            }
        }
        $body = trim(wp_strip_all_tags((string) get_post_field('post_content', $chapter_id)));
        if ($body === '') {
            return 0;
        }
        $words = preg_split('/\s+/u', $body, -1, PREG_SPLIT_NO_EMPTY);
        return is_array($words) ? count($words) : 0;
    }
}

if (!function_exists('hw_sd_render_head_graph')) {
    function hw_sd_render_head_graph(): void {
        if (is_admin()) {
            return;
        }
        if (function_exists('hw_seo_is_private_surface') && hw_seo_is_private_surface()) {
            return;
        }

        $graph = [];
        $home_url = (string) home_url('/');
        $site_name = function_exists('hw_seo_site_name') ? hw_seo_site_name() : (string) get_bloginfo('name', 'display');
        if ($site_name === '') {
            $site_name = 'HearthWrite';
        }
        $language = hw_sd_language_code();
        $org = hw_sd_organization_schema();
        $canonical_url = function_exists('hw_seo_canonical_url') ? hw_seo_canonical_url() : $home_url;

        // 1. Front page / Home: Organization + WebSite (with SearchAction).
        if (is_front_page() || is_home()) {
            $graph[] = $org;
            $graph[] = hw_sd_build_website_schema([
                'name' => $site_name,
                'url' => $home_url,
                'search_target' => home_url('/explore/?search={search_term_string}'),
                'language' => $language,
            ]);
        }

        // 2. Story: Enriched Book + BreadcrumbList.
        if (is_singular('story')) {
            $id = (int) get_the_ID();
            $story_url = (string) get_permalink($id);
            $author_id = (int) get_post_field('post_author', $id);
            $author_public = $author_id > 0 && (function_exists('hw_seo_profile_is_public') ? hw_seo_profile_is_public($author_id) : true);
            $author_url = ($author_public && function_exists('hw_profile_url_for_user'))
                ? (string) hw_profile_url_for_user($author_id)
                : '';

            $desc = function_exists('hw_story_synopsis_text')
                ? trim(wp_strip_all_tags((string) hw_story_synopsis_text($id)))
                : trim(wp_strip_all_tags((string) get_the_excerpt($id)));
            $cover_url = (string) (get_the_post_thumbnail_url($id, 'large') ?: '');
            if ($cover_url === '' && function_exists('hw_seo_og_card_url')) {
                $cover_url = (string) hw_seo_og_card_url(['kind' => 'story', 'id' => $id]);
            }

            $genre_terms = taxonomy_exists('genre') ? wp_get_object_terms($id, 'genre') : [];
            $genre_names = [];
            $primary_genre = null;
            if (is_array($genre_terms) && !empty($genre_terms)) {
                foreach ($genre_terms as $term) {
                    if ($term instanceof WP_Term) {
                        $genre_names[] = (string) $term->name;
                        if ($primary_genre === null) {
                            $primary_genre = $term;
                        }
                    }
                }
            }

            $tag_names = [];
            if (taxonomy_exists('story_tag')) {
                $raw_tags = wp_get_object_terms($id, 'story_tag', ['fields' => 'names']);
                if (is_array($raw_tags)) {
                    $tag_names = array_values(array_filter(array_map('strval', $raw_tags)));
                }
            }

            $rating_val = function_exists('hw_seo_story_rating_value')
                ? hw_seo_story_rating_value($id)
                : (float) get_post_meta($id, 'rating_weighted', true);
            $rating_cnt = max(0, (int) get_post_meta($id, 'rating_count', true));
            $is_free = (bool) apply_filters('hw_sd_story_is_accessible_for_free', true, $id);

            $graph[] = hw_sd_build_book_schema([
                'name' => (string) get_the_title($id),
                'url' => $story_url,
                'date_published' => (string) get_the_date('c', $id),
                'date_modified' => (string) get_the_modified_date('c', $id),
                'author_name' => (string) get_the_author_meta('display_name', $author_id),
                'author_url' => $author_url,
                'description' => $desc,
                'image' => $cover_url,
                'genres' => $genre_names,
                'keywords' => $tag_names,
                'language' => $language,
                'publisher' => $org,
                'creative_work_status' => hw_sd_story_status_label($id),
                'content_rating' => (string) get_post_meta($id, 'hw_story_content_rating', true),
                'is_accessible_for_free' => $is_free,
                'rating_value' => $rating_val,
                'rating_count' => $rating_cnt,
            ]);

            $crumbs = [
                ['name' => __('Home', 'default'), 'url' => $home_url],
                ['name' => __('Explore', 'default'), 'url' => (string) home_url('/explore/')],
            ];
            if ($primary_genre instanceof WP_Term) {
                $crumbs[] = [
                    'name' => (string) $primary_genre->name,
                    'url' => add_query_arg('genre', (string) $primary_genre->slug, home_url('/explore/')),
                ];
            }
            $crumbs[] = ['name' => (string) get_the_title($id), 'url' => $story_url];
            $bc = hw_sd_build_breadcrumb_schema($crumbs);
            if ($bc !== null) {
                $graph[] = $bc;
            }
        }

        // 3. Chapter: Upgraded ["Article", "Chapter"] + BreadcrumbList.
        if (is_singular('chapter')) {
            $id = (int) get_the_ID();
            $chapter_url = (string) get_permalink($id);
            $story_id = function_exists('hw_chapter_get_story_id')
                ? (int) hw_chapter_get_story_id($id)
                : (int) get_post_meta($id, 'story', true);
            if ($story_id <= 0) {
                $story_id = (int) get_post_meta($id, 'story_id', true);
            }
            $position = (int) get_post_meta($id, 'chapter_number', true);
            if ($position <= 0) {
                $position = (int) get_post_meta($id, 'hw_chapter_number', true);
            }

            $author_id = (int) get_post_field('post_author', $story_id > 0 ? $story_id : $id);
            $author_public = $author_id > 0 && (function_exists('hw_seo_profile_is_public') ? hw_seo_profile_is_public($author_id) : true);
            $author_url = ($author_public && function_exists('hw_profile_url_for_user'))
                ? (string) hw_profile_url_for_user($author_id)
                : '';

            $image = $story_id > 0 ? (string) (get_the_post_thumbnail_url($story_id, 'large') ?: '') : '';
            if ($image === '' && function_exists('hw_seo_og_card_url')) {
                $image = (string) hw_seo_og_card_url(['kind' => 'chapter', 'id' => $id]);
            }

            $is_gated = function_exists('hw_chapter_is_gated') && hw_chapter_is_gated($id);
            $story_name = $story_id > 0 ? (string) get_the_title($story_id) : '';
            $story_url = $story_id > 0 ? (string) get_permalink($story_id) : '';

            $graph[] = hw_sd_build_chapter_schema([
                'name' => (string) get_the_title($id),
                'url' => $chapter_url,
                'date_published' => (string) get_the_date('c', $id),
                'date_modified' => (string) get_the_modified_date('c', $id),
                'author_name' => (string) get_the_author_meta('display_name', $author_id),
                'author_url' => $author_url,
                'word_count' => hw_sd_chapter_word_count($id),
                'image' => $image,
                'publisher' => $org,
                'language' => $language,
                'story_name' => $story_name,
                'story_url' => $story_url,
                'position' => $position,
                'is_gated' => $is_gated,
            ]);

            $crumbs = [['name' => __('Home', 'default'), 'url' => $home_url]];
            if ($story_id > 0 && $story_url !== '') {
                $crumbs[] = ['name' => $story_name, 'url' => $story_url];
            }
            $crumbs[] = ['name' => (string) get_the_title($id), 'url' => $chapter_url];
            $bc = hw_sd_build_breadcrumb_schema($crumbs);
            if ($bc !== null) {
                $graph[] = $bc;
            }
        }

        // 4. Collection Archive (/collections/{slug}/): ItemList + BreadcrumbList.
        if (function_exists('hw_collection_archive_is_request') && hw_collection_archive_is_request()) {
            $slug = sanitize_title((string) get_query_var('hw_collection_slug'));
            $cfg_map = function_exists('hw_collection_archive_config_map') ? hw_collection_archive_config_map() : [];
            if ($slug !== '' && isset($cfg_map[$slug])) {
                $cfg = $cfg_map[$slug];
                $col_title = (string) ($cfg['title'] ?? ucwords(str_replace('-', ' ', $slug)));
                $col_url = function_exists('hw_collection_archive_route_base_url')
                    ? (string) hw_collection_archive_route_base_url($slug)
                    : $canonical_url;

                $entries = [];
                if (function_exists('hw_collections_get_snapshot')) {
                    $snapshot = hw_collections_get_snapshot();
                    $snap_key = (string) ($cfg['snapshot_key'] ?? '');
                    $ids = ($snap_key !== '' && isset($snapshot[$snap_key]) && is_array($snapshot[$snap_key]))
                        ? array_slice(array_values(array_filter(array_map('absint', $snapshot[$snap_key]))), 0, 30)
                        : [];
                    foreach ($ids as $sid) {
                        if (get_post_status($sid) === 'publish') {
                            $entries[] = [
                                'name' => (string) get_the_title($sid),
                                'url' => (string) get_permalink($sid),
                            ];
                        }
                    }
                }
                $list_schema = hw_sd_build_item_list_schema($col_title, $col_url, $entries);
                if ($list_schema !== null) {
                    $graph[] = $list_schema;
                }

                $bc = hw_sd_build_breadcrumb_schema([
                    ['name' => __('Home', 'default'), 'url' => $home_url],
                    ['name' => __('Collections', 'default'), 'url' => (string) home_url('/collections/')],
                    ['name' => $col_title, 'url' => $col_url],
                ]);
                if ($bc !== null) {
                    $graph[] = $bc;
                }
            }
        } elseif (function_exists('hw_seo_collections_hub_is_page') && hw_seo_collections_hub_is_page()) {
            // 5. Collections hub & Public Rec List (/collections/?rec_list=N).
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
            $rec_id = isset($_GET['rec_list']) ? absint(wp_unslash($_GET['rec_list'])) : 0;
            if ($rec_id > 0 && function_exists('hw_get_public_rec_list')) {
                $rec = hw_get_public_rec_list($rec_id, false);
                if (is_array($rec) && !empty($rec['is_public'])) {
                    $entries = [];
                    foreach ((array) ($rec['stories'] ?? []) as $story_card) {
                        if (!is_array($story_card)) {
                            continue;
                        }
                        $entries[] = [
                            'name' => (string) ($story_card['title'] ?? ''),
                            'url' => (string) ($story_card['url'] ?? ''),
                        ];
                    }
                    $rec_url = (string) ($rec['share_url'] ?? $canonical_url);
                    $rec_title = trim(wp_strip_all_tags((string) ($rec['title'] ?? __('Reading List', 'default'))));
                    $rec_desc = trim(wp_strip_all_tags((string) ($rec['description'] ?? '')));
                    $list_schema = hw_sd_build_item_list_schema(
                        $rec_title,
                        $rec_url,
                        $entries,
                        $rec_desc
                    );
                    if ($list_schema !== null) {
                        $graph[] = $list_schema;
                    }
                    $bc = hw_sd_build_breadcrumb_schema([
                        ['name' => __('Home', 'default'), 'url' => $home_url],
                        ['name' => __('Collections', 'default'), 'url' => (string) home_url('/collections/')],
                        ['name' => $rec_title, 'url' => $rec_url],
                    ]);
                    if ($bc !== null) {
                        $graph[] = $bc;
                    }
                }
            } else {
                $graph[] = [
                    '@type' => 'CollectionPage',
                    'name' => wp_get_document_title(),
                    'url' => $canonical_url,
                ];
                if (function_exists('hw_collection_archive_config_map')) {
                    $entries = [];
                    foreach (hw_collection_archive_config_map() as $c_slug => $c_cfg) {
                        $entries[] = [
                            'name' => (string) ($c_cfg['title'] ?? ucwords(str_replace('-', ' ', (string) $c_slug))),
                            'url' => function_exists('hw_collection_archive_route_base_url')
                                ? (string) hw_collection_archive_route_base_url((string) $c_slug)
                                : (string) home_url('/collections/' . rawurlencode((string) $c_slug) . '/'),
                        ];
                    }
                    $list_schema = hw_sd_build_item_list_schema(__('Story Collections', 'default'), $canonical_url, $entries);
                    if ($list_schema !== null) {
                        $graph[] = $list_schema;
                    }
                }
            }
        }

        // 6. Explore: CollectionPage (with clean canonical URL) + BreadcrumbList.
        if (function_exists('hw_explore_is_page') && hw_explore_is_page()) {
            $graph[] = [
                '@type' => 'CollectionPage',
                'name' => wp_get_document_title(),
                'url' => $canonical_url,
            ];
            $crumbs = [
                ['name' => __('Home', 'default'), 'url' => $home_url],
                ['name' => __('Explore', 'default'), 'url' => (string) home_url('/explore/')],
            ];
            $genre_slug = function_exists('hw_seo_explore_request_genre_slug') ? hw_seo_explore_request_genre_slug() : '';
            if ($genre_slug !== '') {
                $genre_name = function_exists('hw_seo_genre_term_name')
                    ? hw_seo_genre_term_name($genre_slug)
                    : ucwords(str_replace('-', ' ', $genre_slug));
                if ($genre_name !== '') {
                    $crumbs[] = [
                        'name' => $genre_name,
                        'url' => add_query_arg('genre', $genre_slug, home_url('/explore/')),
                    ];
                }
            }
            $bc = hw_sd_build_breadcrumb_schema($crumbs);
            if ($bc !== null) {
                $graph[] = $bc;
            }
        }

        // 7. Guidebook: BreadcrumbList across hub, sections, and guides.
        if (function_exists('hw_guidebook_is_context') && hw_guidebook_is_context()) {
            $guide_home = function_exists('hw_guidebook_home_url')
                ? (string) hw_guidebook_home_url()
                : (string) home_url('/guidebook/');
            $crumbs = [
                ['name' => __('Home', 'default'), 'url' => $home_url],
                ['name' => __('Guidebook', 'default'), 'url' => $guide_home],
            ];
            $guide_cpt = defined('HW_GUIDE_CPT') ? HW_GUIDE_CPT : 'hw_guide';
            $guide_sec = defined('HW_GUIDE_SECTION_TAX') ? HW_GUIDE_SECTION_TAX : 'hw_guide_section';
            if (is_singular($guide_cpt)) {
                $gid = (int) get_the_ID();
                if (taxonomy_exists($guide_sec)) {
                    $secs = wp_get_object_terms($gid, $guide_sec);
                    if (is_array($secs) && !empty($secs) && $secs[0] instanceof WP_Term) {
                        $sec_link = get_term_link($secs[0]);
                        if (is_string($sec_link) && $sec_link !== '') {
                            $crumbs[] = ['name' => (string) $secs[0]->name, 'url' => $sec_link];
                        }
                    }
                }
                $crumbs[] = ['name' => (string) get_the_title($gid), 'url' => (string) get_permalink($gid)];
            } elseif (is_tax($guide_sec)) {
                $term = get_queried_object();
                if ($term instanceof WP_Term) {
                    $tlink = get_term_link($term);
                    if (is_string($tlink) && $tlink !== '') {
                        $crumbs[] = ['name' => (string) $term->name, 'url' => $tlink];
                    }
                }
            }
            $bc = hw_sd_build_breadcrumb_schema($crumbs);
            if ($bc !== null) {
                $graph[] = $bc;
            }
        }

        // 8. Public Profile (/profile/?user=N): ProfilePage + mainEntity Person (public profiles ONLY).
        if (function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            $uid = function_exists('hw_seo_profile_user_id') ? hw_seo_profile_user_id() : 0;
            $is_public = $uid > 0 && (function_exists('hw_seo_profile_is_public') ? hw_seo_profile_is_public($uid) : false);
            if ($is_public) {
                $user = get_user_by('id', $uid);
                if ($user) {
                    $bio_raw = function_exists('hw_profile_get_bio')
                        ? (string) hw_profile_get_bio($uid)
                        : trim((string) get_user_meta($uid, 'hw_profile_bio', true));
                    $bio = trim(wp_strip_all_tags($bio_raw));
                    $avatar = function_exists('get_avatar_url') ? (string) get_avatar_url($uid, ['size' => 256]) : '';
                    $profile_url = function_exists('hw_profile_url_for_user')
                        ? (string) hw_profile_url_for_user($uid)
                        : $canonical_url;
                    $profile_schema = hw_sd_build_profile_schema([
                        'url' => $profile_url,
                        'name' => trim(wp_strip_all_tags((string) ($user->display_name ?: $user->user_login))),
                        'alternate_name' => $user->user_nicename ? ('@' . (string) $user->user_nicename) : '',
                        'description' => $bio,
                        'image' => $avatar,
                        'is_public' => true,
                    ]);
                    if ($profile_schema !== null) {
                        $graph[] = $profile_schema;
                    }
                }
            }
        }

        hw_structured_data_print($graph);
    }
}

if (function_exists('add_action')) {
    add_action('wp_head', 'hw_sd_render_head_graph', 20);
}
