<?php
/**
 * HearthWrite Guidebook — user-facing knowledge base (CPT + hub shortcode).
 * Scoped assets; no Help page — /help/ redirects here.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_GUIDE_CPT')) {
    define('HW_GUIDE_CPT', 'hw_guide');
}
if (!defined('HW_GUIDE_SECTION_TAX')) {
    define('HW_GUIDE_SECTION_TAX', 'hw_guide_section');
}
if (!defined('HW_GUIDE_TAG_TAX')) {
    define('HW_GUIDE_TAG_TAX', 'hw_guide_tag');
}

/* ============================================================
   SECTIONS
============================================================ */

if (!function_exists('hw_guidebook_section_defs')) {
    /**
     * @return array<string, array{title:string,blurb:string,icon:string}>
     */
    function hw_guidebook_section_defs() {
        return [
            'the-hearth' => [
                'title' => __('The Hearth', 'default'),
                'blurb' => __('Understanding HearthWrite', 'default'),
                'icon' => 'fire',
            ],
            'the-library' => [
                'title' => __('The Library', 'default'),
                'blurb' => __('Finding and reading stories', 'default'),
                'icon' => 'book',
            ],
            'the-workshop' => [
                'title' => __('The Workshop', 'default'),
                'blurb' => __('Writing and publishing', 'default'),
                'icon' => 'quill',
            ],
            'the-commons' => [
                'title' => __('The Commons', 'default'),
                'blurb' => __('Community and participation', 'default'),
                'icon' => 'users',
            ],
            'the-ledger' => [
                'title' => __('The Ledger', 'default'),
                'blurb' => __('Author studio and analytics', 'default'),
                'icon' => 'chart',
            ],
            'the-almanac' => [
                'title' => __('The Almanac', 'default'),
                'blurb' => __('Discovery shelves, list machinery — and the Author’s Almanac in Studio', 'default'),
                'icon' => 'compass',
            ],
            'the-lexicon' => [
                'title' => __('The Lexicon', 'default'),
                'blurb' => __('Dictionary of scores, fans, and platform terms', 'default'),
                'icon' => 'book',
            ],
        ];
    }
}

/* ============================================================
   REGISTER
============================================================ */

if (!function_exists('hw_guidebook_register')) {
    function hw_guidebook_register() {
        register_post_type(HW_GUIDE_CPT, [
            'labels' => [
                'name' => __('Guidebook', 'default'),
                'singular_name' => __('Guide', 'default'),
                'add_new_item' => __('Add Guide', 'default'),
                'edit_item' => __('Edit Guide', 'default'),
                'search_items' => __('Search Guides', 'default'),
            ],
            'public' => true,
            'show_ui' => true,
            'show_in_menu' => true,
            'menu_icon' => 'dashicons-book-alt',
            'menu_position' => 26,
            'has_archive' => false,
            'rewrite' => ['slug' => 'guidebook/topic', 'with_front' => false],
            'supports' => ['title', 'editor', 'excerpt', 'revisions', 'thumbnail', 'page-attributes'],
            'show_in_rest' => true,
            'exclude_from_search' => false,
            'publicly_queryable' => true,
            'capability_type' => 'post',
            'map_meta_cap' => true,
        ]);

        register_taxonomy(HW_GUIDE_SECTION_TAX, HW_GUIDE_CPT, [
            'labels' => [
                'name' => __('Guidebook Sections', 'default'),
                'singular_name' => __('Section', 'default'),
            ],
            'public' => true,
            'hierarchical' => true,
            'show_admin_column' => true,
            'show_in_rest' => true,
            'rewrite' => ['slug' => 'guidebook/section', 'with_front' => false],
        ]);

        register_taxonomy(HW_GUIDE_TAG_TAX, HW_GUIDE_CPT, [
            'labels' => [
                'name' => __('Guide Tags', 'default'),
                'singular_name' => __('Guide Tag', 'default'),
            ],
            'public' => true,
            'hierarchical' => false,
            'show_admin_column' => true,
            'show_in_rest' => true,
            'rewrite' => ['slug' => 'guidebook/tag', 'with_front' => false],
        ]);
    }
}
add_action('init', 'hw_guidebook_register', 8);

if (!function_exists('hw_guidebook_register_meta')) {
    function hw_guidebook_register_meta() {
        $keys = [
            'hw_guide_audience' => 'string',
            'hw_guide_subtitle' => 'string',
            'hw_guide_feature_url' => 'string',
            'hw_guide_feature_label' => 'string',
        ];
        foreach ($keys as $key => $type) {
            register_post_meta(HW_GUIDE_CPT, $key, [
                'type' => $type,
                'single' => true,
                'show_in_rest' => true,
                'auth_callback' => static function () {
                    return current_user_can('edit_posts');
                },
            ]);
        }
    }
}
add_action('init', 'hw_guidebook_register_meta', 9);

/* ============================================================
   HELPERS
============================================================ */

if (!function_exists('hw_guidebook_home_url')) {
    function hw_guidebook_home_url(array $query = []) {
        $base = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('guidebook', '/guidebook/')
            : home_url('/guidebook/');
        return empty($query) ? $base : add_query_arg($query, $base);
    }
}

if (!function_exists('hw_guidebook_ensure_page')) {
    function hw_guidebook_ensure_page() {
        $existing = get_page_by_path('guidebook');
        if ($existing instanceof WP_Post) {
            $content = (string) $existing->post_content;
            if (strpos($content, 'hearthwrite_guidebook') === false) {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_content' => '[hearthwrite_guidebook]',
                ]);
            }
            return (int) $existing->ID;
        }
        $id = wp_insert_post([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Guidebook',
            'post_name' => 'guidebook',
            'post_content' => '[hearthwrite_guidebook]',
        ], true);
        return is_wp_error($id) ? 0 : (int) $id;
    }
}

if (!function_exists('hw_guidebook_ensure_sections')) {
    function hw_guidebook_ensure_sections() {
        foreach (hw_guidebook_section_defs() as $slug => $def) {
            if (!term_exists($slug, HW_GUIDE_SECTION_TAX)) {
                wp_insert_term($def['title'], HW_GUIDE_SECTION_TAX, [
                    'slug' => $slug,
                    'description' => $def['blurb'],
                ]);
            }
        }
    }
}

if (!function_exists('hw_guidebook_section_count')) {
    function hw_guidebook_section_count($term_id) {
        $term_id = absint($term_id);
        if ($term_id <= 0) {
            return 0;
        }
        $q = new WP_Query([
            'post_type' => HW_GUIDE_CPT,
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => false,
            'tax_query' => [[
                'taxonomy' => HW_GUIDE_SECTION_TAX,
                'field' => 'term_id',
                'terms' => [$term_id],
            ]],
        ]);
        return (int) $q->found_posts;
    }
}

if (!function_exists('hw_guidebook_audience_label')) {
    function hw_guidebook_audience_label($audience) {
        $map = [
            'everyone' => __('Everyone', 'default'),
            'reader' => __('Readers', 'default'),
            'author' => __('Authors', 'default'),
            'community' => __('Community', 'default'),
        ];
        $audience = sanitize_key((string) $audience);
        return $map[$audience] ?? $map['everyone'];
    }
}

if (!function_exists('hw_guidebook_is_context')) {
    function hw_guidebook_is_context() {
        if (is_singular(HW_GUIDE_CPT) || is_tax(HW_GUIDE_SECTION_TAX) || is_tax(HW_GUIDE_TAG_TAX)) {
            return true;
        }
        if (is_singular('page')) {
            $post = get_queried_object();
            if ($post instanceof WP_Post && ($post->post_name === 'guidebook' || has_shortcode((string) $post->post_content, 'hearthwrite_guidebook'))) {
                return true;
            }
        }
        return false;
    }
}

/* ============================================================
   ASSETS + UNBOX + HELP REDIRECT
============================================================ */

if (!function_exists('hw_guidebook_enqueue')) {
    function hw_guidebook_enqueue() {
        if (!hw_guidebook_is_context()) {
            return;
        }
        $css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteGuidebook.css';
        $js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteGuidebook.js';
        $deps = ['kchw-hw-design-tokens'];
        if (!wp_style_is('kchw-hw-design-tokens', 'registered') && !wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
            $deps = [];
        }
        if (is_readable($css)) {
            wp_enqueue_style(
                'kchw-hw-guidebook',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteGuidebook.css',
                $deps,
                (string) filemtime($css)
            );
        }
        if (is_readable($js)) {
            wp_enqueue_script(
                'kchw-hw-guidebook',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteGuidebook.js',
                [],
                (string) filemtime($js),
                true
            );
            wp_localize_script('kchw-hw-guidebook', 'hwGuidebook', [
                'homeUrl' => hw_guidebook_home_url(),
                'i18n' => [
                    'summaryOne' => __('1 guide for “%s”', 'default'),
                    'summaryMany' => __('%d guides for “%s”', 'default'),
                    'empty' => __('No guides match. Try a section name like “Ledger”, or terms like “momentum”, “fan score”, or “confidence”.', 'default'),
                ],
            ]);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_guidebook_enqueue', 40);

add_action('template_redirect', static function () {
    if (is_admin()) {
        return;
    }
    $req = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
    $path = (string) wp_parse_url($req, PHP_URL_PATH);
    if ($path === '' ) {
        return;
    }
    $normalized = untrailingslashit($path);
    if (preg_match('#/(?:index\.php/)?help$#', $normalized) || substr($normalized, -5) === '/help') {
        wp_safe_redirect(hw_guidebook_home_url(), 301);
        exit;
    }
}, 1);

add_action('admin_init', static function () {
    if (!current_user_can('manage_options')) {
        return;
    }
    hw_guidebook_ensure_sections();
    hw_guidebook_ensure_page();
    if (get_option('hw_guidebook_seeded_v7') !== '1' && function_exists('hw_guidebook_seed_core_articles')) {
        hw_guidebook_seed_core_articles(true);
        update_option('hw_guidebook_seeded_v7', '1', false);
        update_option('hw_guidebook_seeded_v6', '1', false);
        update_option('hw_guidebook_seeded_v5', '1', false);
        update_option('hw_guidebook_seeded_v4', '1', false);
        update_option('hw_guidebook_seeded_v3', '1', false);
        update_option('hw_guidebook_seeded_v2', '1', false);
        update_option('hw_guidebook_seeded_v1', '1', false);
    } elseif (get_option('hw_guidebook_seeded_v6') !== '1' && function_exists('hw_guidebook_seed_core_articles')) {
        hw_guidebook_seed_core_articles(true);
        update_option('hw_guidebook_seeded_v5', '1', false);
        update_option('hw_guidebook_seeded_v4', '1', false);
        update_option('hw_guidebook_seeded_v3', '1', false);
        update_option('hw_guidebook_seeded_v2', '1', false);
        update_option('hw_guidebook_seeded_v1', '1', false);
    } elseif (get_option('hw_guidebook_seeded_v4') !== '1' && function_exists('hw_guidebook_seed_core_articles')) {
        hw_guidebook_seed_core_articles(true);
        update_option('hw_guidebook_seeded_v4', '1', false);
        update_option('hw_guidebook_seeded_v3', '1', false);
        update_option('hw_guidebook_seeded_v2', '1', false);
        update_option('hw_guidebook_seeded_v1', '1', false);
    } elseif (get_option('hw_guidebook_seeded_v3') !== '1' && function_exists('hw_guidebook_seed_core_articles')) {
        hw_guidebook_seed_core_articles(true);
        update_option('hw_guidebook_seeded_v3', '1', false);
        update_option('hw_guidebook_seeded_v2', '1', false);
        update_option('hw_guidebook_seeded_v1', '1', false);
    } elseif (get_option('hw_guidebook_seeded_v2') !== '1' && function_exists('hw_guidebook_seed_core_articles')) {
        hw_guidebook_seed_core_articles(true);
        update_option('hw_guidebook_seeded_v2', '1', false);
        update_option('hw_guidebook_seeded_v1', '1', false);
    } elseif (get_option('hw_guidebook_seeded_v1') !== '1' && function_exists('hw_guidebook_seed_core_articles')) {
        hw_guidebook_seed_core_articles(false);
        update_option('hw_guidebook_seeded_v1', '1', false);
    }
    update_option('hw_guidebook_bootstrapped', '1', false);
    if (!get_option('hw_guidebook_rewrites_flushed')) {
        flush_rewrite_rules(false);
        update_option('hw_guidebook_rewrites_flushed', '1', false);
    }
}, 30);

/* ============================================================
   META BOX (audience + feature link)
============================================================ */

add_action('add_meta_boxes', static function () {
    add_meta_box(
        'hw_guide_details',
        __('Guidebook details', 'default'),
        static function ($post) {
            $audience = (string) get_post_meta($post->ID, 'hw_guide_audience', true);
            if ($audience === '') {
                $audience = 'everyone';
            }
            $subtitle = (string) get_post_meta($post->ID, 'hw_guide_subtitle', true);
            $feature_url = (string) get_post_meta($post->ID, 'hw_guide_feature_url', true);
            $feature_label = (string) get_post_meta($post->ID, 'hw_guide_feature_label', true);
            wp_nonce_field('hw_guide_details', 'hw_guide_details_nonce');
            echo '<p><label><strong>' . esc_html__('Subtitle', 'default') . '</strong><br />';
            echo '<input type="text" class="widefat" name="hw_guide_subtitle" value="' . esc_attr($subtitle) . '" /></label></p>';
            echo '<p><label><strong>' . esc_html__('Audience', 'default') . '</strong><br />';
            echo '<select name="hw_guide_audience">';
            foreach (['everyone', 'reader', 'author', 'community'] as $opt) {
                echo '<option value="' . esc_attr($opt) . '" ' . selected($audience, $opt, false) . '>' . esc_html(hw_guidebook_audience_label($opt)) . '</option>';
            }
            echo '</select></label></p>';
            echo '<p><label><strong>' . esc_html__('Feature CTA label', 'default') . '</strong><br />';
            echo '<input type="text" class="widefat" name="hw_guide_feature_label" value="' . esc_attr($feature_label) . '" /></label></p>';
            echo '<p><label><strong>' . esc_html__('Feature CTA URL', 'default') . '</strong><br />';
            echo '<input type="url" class="widefat" name="hw_guide_feature_url" value="' . esc_attr($feature_url) . '" placeholder="https://" /></label></p>';
        },
        HW_GUIDE_CPT,
        'side'
    );
});

add_action('save_post_' . HW_GUIDE_CPT, static function ($post_id) {
    if (!isset($_POST['hw_guide_details_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hw_guide_details_nonce'])), 'hw_guide_details')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    $audience = isset($_POST['hw_guide_audience']) ? sanitize_key(wp_unslash($_POST['hw_guide_audience'])) : 'everyone';
    if (!in_array($audience, ['everyone', 'reader', 'author', 'community'], true)) {
        $audience = 'everyone';
    }
    update_post_meta($post_id, 'hw_guide_audience', $audience);
    update_post_meta($post_id, 'hw_guide_subtitle', isset($_POST['hw_guide_subtitle']) ? sanitize_text_field(wp_unslash($_POST['hw_guide_subtitle'])) : '');
    update_post_meta($post_id, 'hw_guide_feature_label', isset($_POST['hw_guide_feature_label']) ? sanitize_text_field(wp_unslash($_POST['hw_guide_feature_label'])) : '');
    $url = isset($_POST['hw_guide_feature_url']) ? esc_url_raw(wp_unslash($_POST['hw_guide_feature_url'])) : '';
    update_post_meta($post_id, 'hw_guide_feature_url', $url);
});

/* ============================================================
   QUERIES
============================================================ */

if (!function_exists('hw_guidebook_query_articles')) {
    /**
     * @param array<string,mixed> $args
     * @return WP_Post[]
     */
    function hw_guidebook_query_articles(array $args = []) {
        $defaults = [
            'post_type' => HW_GUIDE_CPT,
            'post_status' => 'publish',
            'posts_per_page' => 50,
            'orderby' => ['menu_order' => 'ASC', 'title' => 'ASC'],
            'no_found_rows' => true,
        ];
        $q = new WP_Query(array_merge($defaults, $args));
        return $q->posts ?: [];
    }
}

if (!function_exists('hw_guidebook_match_sections')) {
    /**
     * Match Guidebook section defs/terms by title, slug, or blurb (partial, case-insensitive).
     *
     * @return list<array{slug:string,title:string,blurb:string,icon:string,term_id:int}>
     */
    function hw_guidebook_match_sections($query) {
        $query = trim(wp_strip_all_tags((string) $query));
        if ($query === '') {
            return [];
        }
        $needle = function_exists('mb_strtolower') ? mb_strtolower($query) : strtolower($query);
        $needle = preg_replace('/\s+/u', ' ', $needle);
        $out = [];
        foreach (hw_guidebook_section_defs() as $slug => $def) {
            $title = (string) ($def['title'] ?? '');
            $blurb = (string) ($def['blurb'] ?? '');
            $hay = function_exists('mb_strtolower')
                ? mb_strtolower($title . ' ' . $slug . ' ' . str_replace('-', ' ', $slug) . ' ' . $blurb)
                : strtolower($title . ' ' . $slug . ' ' . str_replace('-', ' ', $slug) . ' ' . $blurb);
            $hay = preg_replace('/\s+/u', ' ', $hay);
            // Prefer substring match so "Ledger" hits "The Ledger".
            if ($hay === '' || (function_exists('mb_strpos') ? mb_strpos($hay, $needle) : strpos($hay, $needle)) === false) {
                continue;
            }
            $term = get_term_by('slug', $slug, HW_GUIDE_SECTION_TAX);
            $term_id = ($term && !is_wp_error($term)) ? (int) $term->term_id : 0;
            $out[] = [
                'slug' => $slug,
                'title' => $title,
                'blurb' => $blurb,
                'icon' => (string) ($def['icon'] ?? 'book'),
                'term_id' => $term_id,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_guidebook_section_articles')) {
    /**
     * @return list<WP_Post>
     */
    function hw_guidebook_section_articles($slug_or_term_id, $limit = 48) {
        $limit = max(1, min(80, (int) $limit));
        $tax_query = [];
        if (is_numeric($slug_or_term_id)) {
            $tid = absint($slug_or_term_id);
            if ($tid <= 0) {
                return [];
            }
            $tax_query[] = [
                'taxonomy' => HW_GUIDE_SECTION_TAX,
                'field' => 'term_id',
                'terms' => [$tid],
            ];
        } else {
            $slug = sanitize_title((string) $slug_or_term_id);
            if ($slug === '') {
                return [];
            }
            $tax_query[] = [
                'taxonomy' => HW_GUIDE_SECTION_TAX,
                'field' => 'slug',
                'terms' => [$slug],
            ];
        }
        return hw_guidebook_query_articles([
            'posts_per_page' => $limit,
            'tax_query' => $tax_query,
        ]);
    }
}

if (!function_exists('hw_guidebook_search')) {
    /**
     * Search guides by WP relevance, plus expand matching section catalogs.
     *
     * @return list<WP_Post>
     */
    function hw_guidebook_search($query, $limit = 20) {
        $query = trim((string) $query);
        if ($query === '') {
            return [];
        }
        // Log failed/successful search volume lightly (admin analytics later).
        $log = get_option('hw_guidebook_search_log', []);
        if (!is_array($log)) {
            $log = [];
        }
        $key = strtolower(wp_strip_all_tags($query));
        $log[$key] = [
            'q' => $query,
            'n' => (int) (($log[$key]['n'] ?? 0)) + 1,
            'at' => time(),
        ];
        if (count($log) > 200) {
            uasort($log, static function ($a, $b) {
                return ((int) ($b['at'] ?? 0)) <=> ((int) ($a['at'] ?? 0));
            });
            $log = array_slice($log, 0, 200, true);
        }
        update_option('hw_guidebook_search_log', $log, false);

        $limit = max(1, min(80, (int) $limit));
        $by_id = [];

        // 1) Section-name hits → include the entire section.
        foreach (hw_guidebook_match_sections($query) as $sec) {
            $articles = hw_guidebook_section_articles(
                $sec['term_id'] > 0 ? $sec['term_id'] : $sec['slug'],
                $limit
            );
            foreach ($articles as $post) {
                if ($post instanceof WP_Post) {
                    $by_id[(int) $post->ID] = $post;
                }
            }
        }

        // 2) Classic title/content search.
        $hits = hw_guidebook_query_articles([
            's' => $query,
            'posts_per_page' => $limit,
            'orderby' => 'relevance',
        ]);
        foreach ($hits as $post) {
            if ($post instanceof WP_Post) {
                $by_id[(int) $post->ID] = $post;
            }
        }

        // 3) Soft match: article titles containing the query when WP search is sparse.
        if (count($by_id) < 3) {
            $needle = function_exists('mb_strtolower') ? mb_strtolower($query) : strtolower($query);
            foreach (hw_guidebook_query_articles(['posts_per_page' => 80]) as $post) {
                if (!$post instanceof WP_Post) {
                    continue;
                }
                $title = function_exists('mb_strtolower')
                    ? mb_strtolower(get_the_title($post))
                    : strtolower(get_the_title($post));
                if ((function_exists('mb_strpos') ? mb_strpos($title, $needle) : strpos($title, $needle)) !== false) {
                    $by_id[(int) $post->ID] = $post;
                }
            }
        }

        return array_values($by_id);
    }
}

if (!function_exists('hw_guidebook_search_grouped')) {
    /**
     * Search results grouped for UI: matched sections (full catalogs) + leftover articles.
     *
     * @return array{sections:list<array{slug:string,title:string,blurb:string,icon:string,url:string,articles:list<WP_Post>}>,loose:list<WP_Post>}
     */
    function hw_guidebook_search_grouped($query, $limit = 48) {
        $query = trim((string) $query);
        $sections_out = [];
        $section_post_ids = [];
        foreach (hw_guidebook_match_sections($query) as $sec) {
            $articles = hw_guidebook_section_articles(
                $sec['term_id'] > 0 ? $sec['term_id'] : $sec['slug'],
                $limit
            );
            if (!$articles) {
                continue;
            }
            foreach ($articles as $p) {
                if ($p instanceof WP_Post) {
                    $section_post_ids[(int) $p->ID] = true;
                }
            }
            $url = hw_guidebook_home_url(['hw_gb_section' => $sec['slug']]);
            if ($sec['term_id'] > 0) {
                $term = get_term($sec['term_id'], HW_GUIDE_SECTION_TAX);
                if ($term && !is_wp_error($term)) {
                    $link = get_term_link($term);
                    if (!is_wp_error($link)) {
                        $url = $link;
                    }
                }
            }
            $sections_out[] = [
                'slug' => $sec['slug'],
                'title' => $sec['title'],
                'blurb' => $sec['blurb'],
                'icon' => $sec['icon'],
                'url' => $url,
                'articles' => $articles,
            ];
        }

        $all = hw_guidebook_search($query, $limit);
        $loose = [];
        foreach ($all as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }
            if (isset($section_post_ids[(int) $post->ID])) {
                continue;
            }
            $loose[] = $post;
        }

        return [
            'sections' => $sections_out,
            'loose' => $loose,
        ];
    }
}

if (!function_exists('hw_guidebook_related')) {
    /**
     * @return WP_Post[]
     */
    function hw_guidebook_related($post_id, $limit = 4) {
        $post_id = absint($post_id);
        $terms = wp_get_post_terms($post_id, HW_GUIDE_SECTION_TAX, ['fields' => 'ids']);
        if (empty($terms) || is_wp_error($terms)) {
            return [];
        }
        return hw_guidebook_query_articles([
            'posts_per_page' => $limit,
            'post__not_in' => [$post_id],
            'tax_query' => [[
                'taxonomy' => HW_GUIDE_SECTION_TAX,
                'field' => 'term_id',
                'terms' => $terms,
            ]],
        ]);
    }
}

if (!function_exists('hw_guidebook_siblings')) {
    /**
     * @return array{prev:?WP_Post,next:?WP_Post}
     */
    function hw_guidebook_siblings($post_id) {
        $post_id = absint($post_id);
        $terms = wp_get_post_terms($post_id, HW_GUIDE_SECTION_TAX, ['fields' => 'ids']);
        $list = [];
        if (!empty($terms) && !is_wp_error($terms)) {
            $list = hw_guidebook_query_articles([
                'posts_per_page' => 100,
                'tax_query' => [[
                    'taxonomy' => HW_GUIDE_SECTION_TAX,
                    'field' => 'term_id',
                    'terms' => $terms,
                ]],
            ]);
        }
        $prev = null;
        $next = null;
        foreach ($list as $i => $p) {
            if ((int) $p->ID === $post_id) {
                $prev = $i > 0 ? $list[$i - 1] : null;
                $next = isset($list[$i + 1]) ? $list[$i + 1] : null;
                break;
            }
        }
        return ['prev' => $prev, 'next' => $next];
    }
}

/* ============================================================
   RENDER partials
============================================================ */

if (!function_exists('hw_guidebook_icon')) {
    function hw_guidebook_icon($name) {
        if (function_exists('hw_icon')) {
            return hw_icon($name, 'hw-gb__icon');
        }
        return '';
    }
}

if (!function_exists('hw_guidebook_search_haystack')) {
    /**
     * Lowercased searchable string for client/server matching.
     *
     * @param string|list<string> $parts
     */
    function hw_guidebook_search_haystack($parts) {
        if (!is_array($parts)) {
            $parts = [(string) $parts];
        }
        $raw = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(implode(' ', $parts))));
        if ($raw === '') {
            return '';
        }
        return function_exists('mb_strtolower') ? mb_strtolower($raw) : strtolower($raw);
    }
}

if (!function_exists('hw_guidebook_render_catalog_folios')) {
    /**
     * Full Guidebook section catalogs (for hub + live client filter).
     */
    function hw_guidebook_render_catalog_folios() {
        ob_start();
        foreach (hw_guidebook_section_defs() as $slug => $def) :
            $term = get_term_by('slug', $slug, HW_GUIDE_SECTION_TAX);
            $count = ($term && !is_wp_error($term)) ? hw_guidebook_section_count((int) $term->term_id) : 0;
            if ($count <= 0) {
                continue;
            }
            $url = ($term && !is_wp_error($term)) ? get_term_link($term) : hw_guidebook_home_url(['hw_gb_section' => $slug]);
            if (is_wp_error($url)) {
                $url = hw_guidebook_home_url(['hw_gb_section' => $slug]);
            }
            $articles = hw_guidebook_query_articles([
                'posts_per_page' => 48,
                'tax_query' => [[
                    'taxonomy' => HW_GUIDE_SECTION_TAX,
                    'field' => 'slug',
                    'terms' => [$slug],
                ]],
            ]);
            $sec_hay = hw_guidebook_search_haystack([
                (string) ($def['title'] ?? ''),
                $slug,
                str_replace('-', ' ', $slug),
                (string) ($def['blurb'] ?? ''),
            ]);
            ?>
            <section
                class="hw-gb-folio"
                data-section="<?php echo esc_attr($slug); ?>"
                data-search="<?php echo esc_attr($sec_hay); ?>"
                data-count="<?php echo esc_attr((string) $count); ?>"
            >
                <header class="hw-gb-folio__head">
                    <span class="hw-gb-folio__icon" aria-hidden="true"><?php echo hw_guidebook_icon($def['icon']); // phpcs:ignore ?></span>
                    <div class="hw-gb-folio__titles">
                        <h2>
                            <?php echo esc_html($def['title']); ?>
                            <em class="hw-gb-count"><?php echo esc_html((string) $count); ?></em>
                        </h2>
                        <p><?php echo esc_html($def['blurb']); ?></p>
                    </div>
                    <a class="hw-gb-folio__all" href="<?php echo esc_url($url); ?>">
                        <?php esc_html_e('View all', 'default'); ?>
                    </a>
                </header>
                <ul class="hw-gb-dir">
                    <?php foreach ($articles as $post) {
                        echo hw_guidebook_render_article_card($post, 'dir'); // phpcs:ignore
                    } ?>
                </ul>
            </section>
            <?php
        endforeach;
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_search_form')) {
    function hw_guidebook_render_search_form($value = '', $variant = 'hero') {
        $value = (string) $value;
        ob_start();
        ?>
        <form class="hw-gb-search hw-gb-search--<?php echo esc_attr($variant); ?>" method="get" action="<?php echo esc_url(hw_guidebook_home_url()); ?>" role="search" data-hw-gb-search>
            <label class="screen-reader-text" for="hw-gb-q"><?php esc_html_e('Search the Guidebook', 'default'); ?></label>
            <input
                id="hw-gb-q"
                type="search"
                name="hw_gb_q"
                value="<?php echo esc_attr($value); ?>"
                placeholder="<?php echo esc_attr__('Search guides or sections — e.g. Ledger, Fan Score, collections…', 'default'); ?>"
                autocomplete="off"
                spellcheck="false"
                enterkeyhint="search"
                data-hw-gb-q
            />
            <button type="submit"><?php esc_html_e('Search', 'default'); ?></button>
        </form>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_article_card')) {
    /**
     * @param string $variant card|dir  dir = Almanac-like compact catalog cell
     */
    function hw_guidebook_render_article_card(WP_Post $post, $variant = 'card') {
        $subtitle = (string) get_post_meta($post->ID, 'hw_guide_subtitle', true);
        if ($subtitle === '') {
            $subtitle = get_the_excerpt($post);
        }
        $subtitle = wp_strip_all_tags($subtitle);
        $audience = (string) get_post_meta($post->ID, 'hw_guide_audience', true);
        $sections = get_the_terms($post->ID, HW_GUIDE_SECTION_TAX);
        $section_name = (!empty($sections) && !is_wp_error($sections)) ? $sections[0]->name : '';
        $variant = $variant === 'dir' ? 'dir' : 'card';
        $item_hay = hw_guidebook_search_haystack([
            get_the_title($post),
            $subtitle,
            $section_name,
            (string) $post->post_name,
        ]);
        ob_start();
        if ($variant === 'dir') {
            ?>
            <li data-hw-gb-item data-search="<?php echo esc_attr($item_hay); ?>">
                <a
                    class="hw-gb-dir-item"
                    href="<?php echo esc_url(get_permalink($post)); ?>"
                    title="<?php echo esc_attr($subtitle !== '' ? $subtitle : get_the_title($post)); ?>"
                >
                    <strong><?php echo esc_html(get_the_title($post)); ?></strong>
                </a>
            </li>
            <?php
            return (string) ob_get_clean();
        }
        ?>
        <article class="hw-gb-card">
            <a class="hw-gb-card__link" href="<?php echo esc_url(get_permalink($post)); ?>">
                <?php if ($section_name !== '') : ?>
                    <span class="hw-gb-card__section"><?php echo esc_html($section_name); ?></span>
                <?php endif; ?>
                <h3 class="hw-gb-card__title"><?php echo esc_html(get_the_title($post)); ?></h3>
                <?php if ($subtitle !== '') : ?>
                    <p class="hw-gb-card__excerpt"><?php echo esc_html(wp_trim_words($subtitle, 16)); ?></p>
                <?php endif; ?>
                <span class="hw-gb-card__meta">
                    <span class="hw-gb-pill"><?php echo esc_html(hw_guidebook_audience_label($audience)); ?></span>
                    <time datetime="<?php echo esc_attr(get_the_modified_date('c', $post)); ?>">
                        <?php echo esc_html(sprintf(__('Updated %s', 'default'), get_the_modified_date('', $post))); ?>
                    </time>
                </span>
            </a>
        </article>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_landing')) {
    function hw_guidebook_render_landing($search_q = '') {
        $search_q = trim((string) $search_q);
        $lexicon = get_term_by('slug', 'the-lexicon', HW_GUIDE_SECTION_TAX);
        $lexicon_url = ($lexicon && !is_wp_error($lexicon)) ? get_term_link($lexicon) : hw_guidebook_home_url(['hw_gb_section' => 'the-lexicon']);
        if (is_wp_error($lexicon_url)) {
            $lexicon_url = hw_guidebook_home_url();
        }
        $studio_almanac = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('almanac')
            : home_url('/studio/?hw_dashboard=almanac');
        $hero_bg = '';
        if (function_exists('get_stylesheet_directory')) {
            $atm = trailingslashit(get_stylesheet_directory()) . 'assets/almanac/hw-almanac-hero-atmosphere.webp';
            if (is_readable($atm)) {
                $hero_bg = trailingslashit(get_stylesheet_directory_uri()) . 'assets/almanac/hw-almanac-hero-atmosphere.webp';
            }
        }
        ob_start();
        ?>
        <div
            class="hw-gb hw-gb--catalog"
            data-hw-guidebook
            data-hw-gb-home="<?php echo esc_url(hw_guidebook_home_url()); ?>"
        >
            <header class="hw-gb-hero hw-gb-hero--catalog"<?php echo $hero_bg !== '' ? ' style="--hw-gb-hero:url(' . esc_url($hero_bg) . ')"' : ''; ?>>
                <div class="hw-gb-hero__top">
                    <div class="hw-gb-hero__copy">
                        <p class="hw-gb-hero__kicker"><?php esc_html_e('HearthWrite', 'default'); ?></p>
                        <h1 class="hw-gb-hero__title"><?php esc_html_e('Guidebook', 'default'); ?></h1>
                        <p class="hw-gb-hero__lede"><?php esc_html_e('Scores, shelves, and studio language — the systems behind Explore, Collections, and Analytics.', 'default'); ?></p>
                    </div>
                    <div class="hw-gb-hero__actions">
                        <a class="hw-gb-btn" href="<?php echo esc_url($lexicon_url); ?>"><?php esc_html_e('Lexicon', 'default'); ?></a>
                        <a class="hw-gb-text-link" href="<?php echo esc_url($studio_almanac); ?>"><?php esc_html_e('Studio Almanac', 'default'); ?></a>
                    </div>
                </div>
                <?php echo hw_guidebook_render_search_form($search_q, 'hero'); // phpcs:ignore ?>
            </header>

            <p class="hw-gb-results__summary" data-hw-gb-summary hidden></p>
            <p class="hw-gb-empty" data-hw-gb-empty hidden>
                <?php esc_html_e('No guides match. Try a section name like “Ledger”, or terms like “momentum”, “fan score”, or “confidence”.', 'default'); ?>
            </p>

            <?php if ($search_q !== '') :
                $grouped = hw_guidebook_search_grouped($search_q, 48);
                $hit_count = 0;
                foreach ($grouped['sections'] as $sec_block) {
                    $hit_count += count($sec_block['articles']);
                }
                $hit_count += count($grouped['loose']);
                ?>
                <div class="hw-gb-results hw-gb-folios" data-hw-gb-ssr aria-live="polite">
                    <p class="hw-gb-results__summary">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: search query, 2: result count */
                            _n('%2$d guide for “%1$s”', '%2$d guides for “%1$s”', $hit_count, 'default'),
                            $search_q,
                            $hit_count
                        ));
                        ?>
                    </p>
                    <?php if ($hit_count <= 0) : ?>
                        <p class="hw-gb-empty">
                            <?php
                            echo esc_html(sprintf(
                                __('No guides found for “%s”. Try a section name like “Ledger”, or terms like “momentum”, “fan score”, or “confidence”.', 'default'),
                                $search_q
                            ));
                            ?>
                        </p>
                    <?php else : ?>
                        <?php foreach ($grouped['sections'] as $sec_block) :
                            $count = count($sec_block['articles']);
                            ?>
                            <section class="hw-gb-folio" data-section="<?php echo esc_attr($sec_block['slug']); ?>">
                                <header class="hw-gb-folio__head">
                                    <span class="hw-gb-folio__icon" aria-hidden="true"><?php echo hw_guidebook_icon($sec_block['icon']); // phpcs:ignore ?></span>
                                    <div class="hw-gb-folio__titles">
                                        <h2>
                                            <?php echo esc_html($sec_block['title']); ?>
                                            <em class="hw-gb-count"><?php echo esc_html((string) $count); ?></em>
                                        </h2>
                                        <?php if ($sec_block['blurb'] !== '') : ?>
                                            <p><?php echo esc_html($sec_block['blurb']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <a class="hw-gb-folio__all" href="<?php echo esc_url($sec_block['url']); ?>">
                                        <?php esc_html_e('View all', 'default'); ?>
                                    </a>
                                </header>
                                <ul class="hw-gb-dir">
                                    <?php foreach ($sec_block['articles'] as $post) {
                                        echo hw_guidebook_render_article_card($post, 'dir'); // phpcs:ignore
                                    } ?>
                                </ul>
                            </section>
                        <?php endforeach; ?>
                        <?php if (!empty($grouped['loose'])) : ?>
                            <section class="hw-gb-folio hw-gb-folio--loose">
                                <header class="hw-gb-folio__head">
                                    <div class="hw-gb-folio__titles">
                                        <h2>
                                            <?php
                                            echo esc_html(
                                                !empty($grouped['sections'])
                                                    ? __('More matches', 'default')
                                                    : sprintf(__('Results for “%s”', 'default'), $search_q)
                                            );
                                            ?>
                                            <em class="hw-gb-count"><?php echo esc_html((string) count($grouped['loose'])); ?></em>
                                        </h2>
                                    </div>
                                </header>
                                <ul class="hw-gb-dir">
                                    <?php foreach ($grouped['loose'] as $post) {
                                        echo hw_guidebook_render_article_card($post, 'dir'); // phpcs:ignore
                                    } ?>
                                </ul>
                            </section>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div
                class="hw-gb-folios"
                data-hw-gb-catalog
                aria-label="<?php esc_attr_e('Guidebook sections', 'default'); ?>"
                <?php echo $search_q !== '' ? 'hidden' : ''; ?>
            >
                <?php echo hw_guidebook_render_catalog_folios(); // phpcs:ignore ?>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_sidebar')) {
    function hw_guidebook_render_sidebar($current_section_slug = '', $current_post_id = 0) {
        $defs = hw_guidebook_section_defs();
        ob_start();
        ?>
        <nav class="hw-gb-sidebar" aria-label="<?php esc_attr_e('Guidebook sections', 'default'); ?>" data-hw-gb-sidebar>
            <a class="hw-gb-sidebar__home" href="<?php echo esc_url(hw_guidebook_home_url()); ?>"><?php esc_html_e('Guidebook home', 'default'); ?></a>
            <?php foreach ($defs as $slug => $def) :
                $term = get_term_by('slug', $slug, HW_GUIDE_SECTION_TAX);
                if (!$term || is_wp_error($term) || hw_guidebook_section_count((int) $term->term_id) <= 0) {
                    continue;
                }
                $open = ($current_section_slug === $slug);
                $term_url = get_term_link($term);
                if (is_wp_error($term_url)) {
                    $term_url = hw_guidebook_home_url();
                }
                $articles = hw_guidebook_query_articles([
                    'posts_per_page' => 30,
                    'tax_query' => [[
                        'taxonomy' => HW_GUIDE_SECTION_TAX,
                        'field' => 'slug',
                        'terms' => [$slug],
                    ]],
                ]);
                ?>
                <details class="hw-gb-sidebar__section" <?php echo $open ? 'open' : ''; ?>>
                    <summary>
                        <span aria-hidden="true"><?php echo hw_guidebook_icon($def['icon']); // phpcs:ignore ?></span>
                        <?php echo esc_html($def['title']); ?>
                    </summary>
                    <ul>
                        <li><a href="<?php echo esc_url($term_url); ?>"><?php esc_html_e('Section overview', 'default'); ?></a></li>
                        <?php foreach ($articles as $p) : ?>
                            <li>
                                <a
                                    class="<?php echo ((int) $p->ID === (int) $current_post_id) ? 'is-active' : ''; ?>"
                                    href="<?php echo esc_url(get_permalink($p)); ?>"
                                    <?php echo ((int) $p->ID === (int) $current_post_id) ? 'aria-current="page"' : ''; ?>
                                ><?php echo esc_html(get_the_title($p)); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endforeach; ?>
        </nav>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_render_section_archive')) {
    function hw_guidebook_render_section_archive(WP_Term $term) {
        $slug = $term->slug;
        $defs = hw_guidebook_section_defs();
        $def = $defs[$slug] ?? ['title' => $term->name, 'blurb' => $term->description, 'icon' => 'book'];
        $articles = hw_guidebook_query_articles([
            'tax_query' => [[
                'taxonomy' => HW_GUIDE_SECTION_TAX,
                'field' => 'term_id',
                'terms' => [(int) $term->term_id],
            ]],
        ]);
        ob_start();
        ?>
        <div class="hw-gb hw-gb--section" data-hw-guidebook>
            <div class="hw-gb-layout">
                <?php echo hw_guidebook_render_sidebar($slug, 0); // phpcs:ignore ?>
                <div class="hw-gb-main">
                    <nav class="hw-gb-crumbs" aria-label="<?php esc_attr_e('Breadcrumb', 'default'); ?>">
                        <a href="<?php echo esc_url(hw_guidebook_home_url()); ?>"><?php esc_html_e('Guidebook', 'default'); ?></a>
                        <span aria-hidden="true">/</span>
                        <span><?php echo esc_html($def['title']); ?></span>
                    </nav>
                    <header class="hw-gb-section-head">
                        <h1><?php echo esc_html($def['title']); ?></h1>
                        <p><?php echo esc_html($def['blurb']); ?></p>
                        <?php echo hw_guidebook_render_search_form('', 'inline'); // phpcs:ignore ?>
                    </header>
                    <div class="hw-gb-card-grid">
                        <?php foreach ($articles as $post) {
                            echo hw_guidebook_render_article_card($post); // phpcs:ignore
                        } ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_guidebook_format_body_html')) {
    /**
     * Format guide HTML for display without running `the_content`.
     * Avoids Studio's the_content injector (and other page-context filters)
     * re-entering when Almanac embeds a guide inside /studio/.
     *
     * @param string $html Raw post_content (usually trusted seed HTML).
     * @return string Safe HTML.
     */
    function hw_guidebook_format_body_html($html) {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }
        // Seed bodies are already block HTML; keep tags, allow shortcodes if any.
        $html = do_shortcode($html);
        return wp_kses_post($html);
    }
}

if (!function_exists('hw_guidebook_render_single')) {
    function hw_guidebook_render_single(WP_Post $post) {
        $sections = get_the_terms($post->ID, HW_GUIDE_SECTION_TAX);
        $section = (!empty($sections) && !is_wp_error($sections)) ? $sections[0] : null;
        $section_slug = $section ? $section->slug : '';
        $subtitle = (string) get_post_meta($post->ID, 'hw_guide_subtitle', true);
        $audience = (string) get_post_meta($post->ID, 'hw_guide_audience', true);
        $feature_url = (string) get_post_meta($post->ID, 'hw_guide_feature_url', true);
        $feature_label = (string) get_post_meta($post->ID, 'hw_guide_feature_label', true);
        if ($feature_label === '' && $feature_url !== '') {
            $feature_label = __('Open this feature', 'default');
        }
        $siblings = hw_guidebook_siblings($post->ID);
        $related = hw_guidebook_related($post->ID, 4);
        $content = apply_filters('the_content', $post->post_content);

        ob_start();
        ?>
        <div class="hw-gb hw-gb--article" data-hw-guidebook>
            <div class="hw-gb-layout">
                <?php echo hw_guidebook_render_sidebar($section_slug, (int) $post->ID); // phpcs:ignore ?>
                <article class="hw-gb-main hw-gb-article">
                    <nav class="hw-gb-crumbs" aria-label="<?php esc_attr_e('Breadcrumb', 'default'); ?>">
                        <a href="<?php echo esc_url(hw_guidebook_home_url()); ?>"><?php esc_html_e('Guidebook', 'default'); ?></a>
                        <?php if ($section) : ?>
                            <span aria-hidden="true">/</span>
                            <a href="<?php echo esc_url(get_term_link($section)); ?>"><?php echo esc_html($section->name); ?></a>
                        <?php endif; ?>
                        <span aria-hidden="true">/</span>
                        <span><?php echo esc_html(get_the_title($post)); ?></span>
                    </nav>

                    <header class="hw-gb-article__head">
                        <p class="hw-gb-article__audience">
                            <span class="hw-gb-pill"><?php echo esc_html(hw_guidebook_audience_label($audience)); ?></span>
                            <time datetime="<?php echo esc_attr(get_the_modified_date('c', $post)); ?>">
                                <?php echo esc_html(sprintf(__('Updated %s', 'default'), get_the_modified_date('', $post))); ?>
                            </time>
                        </p>
                        <h1><?php echo esc_html(get_the_title($post)); ?></h1>
                        <?php if ($subtitle !== '') : ?>
                            <p class="hw-gb-article__subtitle"><?php echo esc_html($subtitle); ?></p>
                        <?php endif; ?>
                        <?php if ($feature_url !== '') : ?>
                            <p class="hw-gb-article__cta">
                                <a class="hw-gb-btn" href="<?php echo esc_url($feature_url); ?>"><?php echo esc_html($feature_label); ?></a>
                            </p>
                        <?php endif; ?>
                    </header>

                    <div class="hw-gb-article__body prose">
                        <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>

                    <nav class="hw-gb-pager" aria-label="<?php esc_attr_e('Adjacent guides', 'default'); ?>">
                        <?php if ($siblings['prev']) : ?>
                            <a class="hw-gb-pager__prev" href="<?php echo esc_url(get_permalink($siblings['prev'])); ?>">
                                <span><?php esc_html_e('Previous', 'default'); ?></span>
                                <strong><?php echo esc_html(get_the_title($siblings['prev'])); ?></strong>
                            </a>
                        <?php else : ?>
                            <span></span>
                        <?php endif; ?>
                        <?php if ($siblings['next']) : ?>
                            <a class="hw-gb-pager__next" href="<?php echo esc_url(get_permalink($siblings['next'])); ?>">
                                <span><?php esc_html_e('Next', 'default'); ?></span>
                                <strong><?php echo esc_html(get_the_title($siblings['next'])); ?></strong>
                            </a>
                        <?php endif; ?>
                    </nav>

                    <?php if ($related) : ?>
                        <section class="hw-gb-related">
                            <h2><?php esc_html_e('Related guides', 'default'); ?></h2>
                            <div class="hw-gb-card-grid">
                                <?php foreach ($related as $r) {
                                    echo hw_guidebook_render_article_card($r); // phpcs:ignore
                                } ?>
                            </div>
                        </section>
                    <?php endif; ?>

                    <footer class="hw-gb-help-foot">
                        <h2><?php esc_html_e('Still need help?', 'default'); ?></h2>
                        <p><?php esc_html_e('Browse another section of the Guidebook, or return to reading and writing on HearthWrite.', 'default'); ?></p>
                        <p>
                            <a class="hw-gb-btn hw-gb-btn--ghost" href="<?php echo esc_url(hw_guidebook_home_url()); ?>"><?php esc_html_e('Guidebook home', 'default'); ?></a>
                            <?php if ($section) : ?>
                                <a class="hw-gb-btn hw-gb-btn--ghost" href="<?php echo esc_url(get_term_link($section)); ?>"><?php echo esc_html(sprintf(__('More in %s', 'default'), $section->name)); ?></a>
                            <?php endif; ?>
                        </p>
                    </footer>
                </article>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

/* ============================================================
   SHORTCODE + TEMPLATES
============================================================ */

if (!function_exists('hw_guidebook_shortcode')) {
    function hw_guidebook_shortcode($atts = []) {
        unset($atts);
        $q = isset($_GET['hw_gb_q']) ? sanitize_text_field(wp_unslash($_GET['hw_gb_q'])) : '';
        $section = isset($_GET['hw_gb_section']) ? sanitize_title(wp_unslash($_GET['hw_gb_section'])) : '';
        if ($section !== '') {
            $term = get_term_by('slug', $section, HW_GUIDE_SECTION_TAX);
            if ($term && !is_wp_error($term)) {
                return hw_guidebook_render_section_archive($term);
            }
        }
        return hw_guidebook_render_landing($q);
    }
}
add_shortcode('hearthwrite_guidebook', 'hw_guidebook_shortcode');

add_filter('template_include', static function ($template) {
    if (is_singular(HW_GUIDE_CPT) || is_tax(HW_GUIDE_SECTION_TAX)) {
        $custom = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/guidebook-shell.php';
        if (is_readable($custom)) {
            return $custom;
        }
    }
    return $template;
}, 40);

add_filter('document_title_parts', static function ($parts) {
    if (is_singular(HW_GUIDE_CPT)) {
        $parts['title'] = get_the_title() . ' — ' . __('Guidebook', 'default');
    } elseif (is_tax(HW_GUIDE_SECTION_TAX)) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            $parts['title'] = $term->name . ' — ' . __('Guidebook', 'default');
        }
    }
    return $parts;
});

if (!function_exists('hw_guidebook_topic_url')) {
    /**
     * Permalink for a published guide by slug, or Guidebook home.
     */
    function hw_guidebook_topic_url($slug) {
        $slug = sanitize_title((string) $slug);
        if ($slug === '') {
            return hw_guidebook_home_url();
        }
        $posts = get_posts([
            'name' => $slug,
            'post_type' => HW_GUIDE_CPT,
            'post_status' => 'publish',
            'numberposts' => 1,
            'fields' => 'ids',
        ]);
        if (!empty($posts)) {
            $url = get_permalink((int) $posts[0]);
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }
        return hw_guidebook_home_url();
    }
}

if (!function_exists('hw_guidebook_learn_more_link')) {
    /**
     * Compact contextual “Learn more” link for studio/feature UI.
     */
    function hw_guidebook_learn_more_link($slug, $label = '') {
        $url = hw_guidebook_topic_url($slug);
        if ($label === '') {
            $label = __('Guidebook', 'default');
        }
        return '<a class="hw-gb-link" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
    }
}

// Load seed helpers after core guidebook functions exist.
$hw_gb_seed = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteGuidebookSeed.php';
if (is_readable($hw_gb_seed)) {
    require_once $hw_gb_seed;
}
