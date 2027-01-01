<?php
/**
 * HearthWrite Guidebook — CPT, URLs, /help/ redirect, admin seed.
 * Hub HTML/search/enqueue: HearthWriteGuidebookRender.php (lazy on /guidebook/).
 * REST search, zero-hit logging & Help Drawer: HearthWriteGuidebookSearch.php.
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
                'blurb' => __('What HearthWrite is, and how to settle in', 'default'),
                'icon' => 'fire',
            ],
            'the-library' => [
                'title' => __('The Library', 'default'),
                'blurb' => __('Find stories, read, rate, and keep a shelf', 'default'),
                'icon' => 'book',
            ],
            'the-workshop' => [
                'title' => __('The Workshop', 'default'),
                'blurb' => __('Create, import, and publish chapters', 'default'),
                'icon' => 'quill',
            ],
            'the-commons' => [
                'title' => __('The Commons', 'default'),
                'blurb' => __('Communities, Weekly Prompts, and the Job Board', 'default'),
                'icon' => 'users',
            ],
            'the-ledger' => [
                'title' => __('The Ledger', 'default'),
                'blurb' => __('Writing Studio, analytics, and Embers', 'default'),
                'icon' => 'chart',
            ],
            'the-almanac' => [
                'title' => __('The Almanac', 'default'),
                'blurb' => __('Scores and shelves, plus Studio definitions for authors', 'default'),
                'icon' => 'compass',
            ],
            'the-lexicon' => [
                'title' => __('The Lexicon', 'default'),
                'blurb' => __('What Momentum, Follow, Dedication, and the rest actually mean', 'default'),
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
            'hw_guide_helpful_yes' => 'integer',
            'hw_guide_helpful_no' => 'integer',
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
            $existing = term_exists($slug, HW_GUIDE_SECTION_TAX);
            if (!$existing) {
                wp_insert_term($def['title'], HW_GUIDE_SECTION_TAX, [
                    'slug' => $slug,
                    'description' => $def['blurb'],
                ]);
                continue;
            }
            $term_id = is_array($existing) ? (int) ($existing['term_id'] ?? 0) : (int) $existing;
            if ($term_id > 0) {
                wp_update_term($term_id, HW_GUIDE_SECTION_TAX, [
                    'name' => $def['title'],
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

add_action('template_redirect', static function () {
    if (is_admin()) {
        return;
    }
    $req = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    $path = (string) wp_parse_url($req, PHP_URL_PATH);
    if ($path === '') {
        return;
    }
    $normalized = untrailingslashit($path);
    if (preg_match('#/(?:index\.php/)?help$#', $normalized) || substr($normalized, -5) === '/help') {
        wp_safe_redirect(hw_guidebook_home_url(), 301);
        exit;
    }
}, 1);

if (!function_exists('hw_guidebook_load_seed')) {
    function hw_guidebook_load_seed() {
        static $loaded = false;
        if ($loaded || function_exists('hw_guidebook_seed_core_articles')) {
            $loaded = true;
            return;
        }
        $path = __DIR__ . '/HearthWriteGuidebookSeed.php';
        if (is_readable($path)) {
            require_once $path;
        }
        $loaded = true;
    }
}

add_action('admin_init', static function () {
    if (!current_user_can('manage_options')) {
        return;
    }
    hw_guidebook_ensure_sections();
    hw_guidebook_ensure_page();
    $need_seed = get_option('hw_guidebook_seeded_v16') !== '1'
        || get_option('hw_guidebook_seeded_v15') !== '1'
        || get_option('hw_guidebook_v13_copy_migrated') !== '1'
        || get_option('hw_guidebook_tags_backfilled_v1') !== '1';
    if ($need_seed) {
        hw_guidebook_load_seed();
    }
    if (get_option('hw_guidebook_seeded_v16') !== '1' && function_exists('hw_guidebook_seed_core_articles')) {
        hw_guidebook_seed_core_articles(false);
        for ($v = 16; $v >= 1; $v--) {
            update_option('hw_guidebook_seeded_v' . $v, '1', false);
        }
        update_option('hw_guidebook_seeded_v15', '1', false);
    }
    if (get_option('hw_guidebook_v13_copy_migrated') !== '1'
        && function_exists('hw_guidebook_migrate_v14')
        && hw_guidebook_migrate_v14()) {
        update_option('hw_guidebook_v13_copy_migrated', '1', false);
    }
    if (get_option('hw_guidebook_tags_backfilled_v1') !== '1'
        && function_exists('hw_guidebook_backfill_missing_tags')) {
        hw_guidebook_backfill_missing_tags();
        update_option('hw_guidebook_tags_backfilled_v1', '1', false);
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
            $audience = (string) get_post_meta($post->ID, 'hw_guide_audience', true) ?: 'everyone';
            $subtitle = (string) get_post_meta($post->ID, 'hw_guide_subtitle', true);
            $feature_url = (string) get_post_meta($post->ID, 'hw_guide_feature_url', true);
            $feature_label = (string) get_post_meta($post->ID, 'hw_guide_feature_label', true);
            $yes = max(0, (int) get_post_meta($post->ID, 'hw_guide_helpful_yes', true));
            $no = max(0, (int) get_post_meta($post->ID, 'hw_guide_helpful_no', true));
            wp_nonce_field('hw_guide_details', 'hw_guide_details_nonce');
            echo '<p><label><strong>' . esc_html__('Subtitle', 'default') . '</strong><br /><input type="text" class="widefat" name="hw_guide_subtitle" value="' . esc_attr($subtitle) . '" /></label></p>';
            echo '<p><label><strong>' . esc_html__('Audience', 'default') . '</strong><br /><select name="hw_guide_audience">';
            foreach (['everyone', 'reader', 'author', 'community'] as $opt) {
                echo '<option value="' . esc_attr($opt) . '" ' . selected($audience, $opt, false) . '>' . esc_html(hw_guidebook_audience_label($opt)) . '</option>';
            }
            echo '</select></label></p>';
            echo '<p><label><strong>' . esc_html__('Feature CTA label', 'default') . '</strong><br /><input type="text" class="widefat" name="hw_guide_feature_label" value="' . esc_attr($feature_label) . '" /></label></p>';
            echo '<p><label><strong>' . esc_html__('Feature CTA URL', 'default') . '</strong><br /><input type="url" class="widefat" name="hw_guide_feature_url" value="' . esc_attr($feature_url) . '" placeholder="https://" /></label></p>';
            echo '<p><strong>' . esc_html__('Helpfulness votes:', 'default') . '</strong> ' . esc_html(sprintf(__('Yes: %1$d · No: %2$d', 'default'), $yes, $no)) . '</p>';
        },
        HW_GUIDE_CPT,
        'side'
    );
});

add_action('save_post_' . HW_GUIDE_CPT, static function ($post_id) {
    if (!isset($_POST['hw_guide_details_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hw_guide_details_nonce'])), 'hw_guide_details')) {
        return;
    }
    if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
        return;
    }
    $audience = isset($_POST['hw_guide_audience']) ? sanitize_key(wp_unslash($_POST['hw_guide_audience'])) : 'everyone';
    if (!in_array($audience, ['everyone', 'reader', 'author', 'community'], true)) {
        $audience = 'everyone';
    }
    update_post_meta($post_id, 'hw_guide_audience', $audience);
    update_post_meta($post_id, 'hw_guide_subtitle', isset($_POST['hw_guide_subtitle']) ? sanitize_text_field(wp_unslash($_POST['hw_guide_subtitle'])) : '');
    update_post_meta($post_id, 'hw_guide_feature_label', isset($_POST['hw_guide_feature_label']) ? sanitize_text_field(wp_unslash($_POST['hw_guide_feature_label'])) : '');
    update_post_meta($post_id, 'hw_guide_feature_url', isset($_POST['hw_guide_feature_url']) ? esc_url_raw(wp_unslash($_POST['hw_guide_feature_url'])) : '');
});

if (!function_exists('hw_guidebook_render_crumbs')) {
    /** @param array<int,array{0:string,1:string}> $trail */
    function hw_guidebook_render_crumbs(array $trail): string {
        $html = '<nav class="hw-gb-crumbs" aria-label="' . esc_attr__('Breadcrumb', 'default') . '"><a href="' . esc_url(hw_guidebook_home_url()) . '">' . esc_html__('Guidebook', 'default') . '</a>';
        foreach ($trail as $crumb) {
            $html .= '<span aria-hidden="true">›</span>';
            $html .= $crumb[1] !== ''
                ? '<a href="' . esc_url($crumb[1]) . '">' . esc_html($crumb[0]) . '</a>'
                : '<span>' . esc_html($crumb[0]) . '</span>';
        }
        return $html . '</nav>';
    }
}

if (!function_exists('hw_guidebook_article_stats_html')) {
    function hw_guidebook_article_stats_html(WP_Post $post): string {
        if ($post->post_name !== 'weekly-prompt' || !function_exists('hw_arena_config')) {
            return '';
        }
        $cfg = hw_arena_config();
        $votes = (int) ($cfg['votes_per_user_per_prompt'] ?? 0);
        $max_words = (int) ($cfg['max_words'] ?? 0);
        $first = (int) ($cfg['xp_first'] ?? 0);
        $tiles = [['value' => $votes > 0 ? number_format_i18n($votes) : __('Unlimited', 'default'), 'label' => __('Votes per user', 'default')]];
        if ($max_words > 0) {
            $tiles[] = ['value' => number_format_i18n($max_words), 'label' => __('Max words', 'default')];
        }
        if ($first > 0) {
            $tiles[] = ['value' => number_format_i18n($first), 'label' => __('1st place XP', 'default')];
        }
        $html = '<div class="hw-gb-stats">';
        foreach ($tiles as $tile) {
            $html .= '<div class="md-well hw-gb-stat"><b>' . esc_html($tile['value']) . '</b><span>' . esc_html($tile['label']) . '</span></div>';
        }
        return $html . '</div>';
    }
}

if (!function_exists('hw_guidebook_bold_title_blocked')) {
    function hw_guidebook_bold_title_blocked(string $html, int $offset, string $text): bool {
        $length = function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
        if ($length > 80 || preg_match('/[.?!]/', $text) === 1) {
            return true;
        }
        $before = substr($html, 0, $offset);
        foreach (['li', 'td', 'th', 'blockquote'] as $tag) {
            $open = preg_match_all('/<' . $tag . '\b/i', $before);
            $close = preg_match_all('/<\/' . $tag . '\s*>/i', $before);
            if (is_int($open) && is_int($close) && $open > $close) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_guidebook_promote_bold_titles')) {
    function hw_guidebook_promote_bold_titles(string $html): string {
        $found = [];
        $matched = preg_match_all('/<p>\s*<(strong|b)>([^<]+)<\/\1>\s*<\/p>/i', $html, $found, PREG_OFFSET_CAPTURE);
        if (!is_int($matched) || $matched < 1) {
            return $html;
        }
        for ($i = $matched - 1; $i >= 0; $i--) {
            $full = $found[0][$i][0];
            $offset = $found[0][$i][1];
            $text = trim($found[2][$i][0]);
            if ($text === '' || hw_guidebook_bold_title_blocked($html, $offset, $text)) {
                continue;
            }
            $html = substr($html, 0, $offset) . '<h2>' . $text . '</h2>' . substr($html, $offset + strlen($full));
        }
        return $html;
    }
}

if (!function_exists('hw_guidebook_toc_from_html')) {
    /** @return array{0:string,1:array<int,array{0:string,1:string}>} */
    function hw_guidebook_toc_from_html(string $html): array {
        $html = hw_guidebook_promote_bold_titles($html);
        $items = [];
        $used = [];
        $html = (string) preg_replace_callback('/<h([23])([^>]*)>(.*?)<\/h\1>/is', static function (array $m) use (&$items, &$used): string {
            $level = (string) $m[1];
            $label = trim(wp_strip_all_tags((string) $m[3]));
            if ($label === '') {
                return (string) $m[0];
            }
            $attrs = (string) $m[2];
            $idm = [];
            $existing = preg_match('/\sid=(["\'])([^"\']*)\1/i', $attrs, $idm) === 1 ? $idm[2] : '';
            if ($existing !== '') {
                $id = $existing;
                for ($n = 2; isset($used[$id]); $n++) {
                    $id = $existing . '-' . $n;
                }
                if ($id !== $existing) {
                    $attrs = (string) preg_replace('/\sid=(["\'])[^"\']*\1/i', ' id="' . esc_attr($id) . '"', $attrs, 1);
                }
            } else {
                $attrs = (string) preg_replace('/\sid=(["\'])\s*\1/i', '', $attrs, 1);
                $base = sanitize_title($label) ?: 'section';
                $id = $base;
                for ($n = 2; isset($used[$id]); $n++) {
                    $id = $base . '-' . $n;
                }
                $attrs .= ' id="' . esc_attr($id) . '"';
            }
            $used[$id] = true;
            $items[] = [$id, $label];
            return '<h' . $level . $attrs . '>' . (string) $m[3] . '</h' . $level . '>';
        }, $html);
        return [$html, $items];
    }
}

if (!function_exists('hw_guidebook_format_body_html')) {
    function hw_guidebook_format_body_html($html) {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }
        $html = wp_kses_post(do_shortcode($html));
        if (function_exists('hw_guidebook_normalize_track_terminology')) {
            $html = hw_guidebook_normalize_track_terminology($html);
        }
        if (function_exists('hw_guidebook_with_fanfic_note') && str_contains($html, 'Ways to support writers on HearthWrite')) {
            $html = hw_guidebook_with_fanfic_note($html);
        }
        return $html;
    }
}

if (!function_exists('hw_guidebook_topic_url')) {
    function hw_guidebook_topic_url($slug) {
        $slug = sanitize_title((string) $slug);
        if ($slug === '') {
            return hw_guidebook_home_url();
        }
        $posts = get_posts(['name' => $slug, 'post_type' => HW_GUIDE_CPT, 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids']);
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
     * Compact contextual “Learn more” link opening the slide-over Help Drawer (with full URL fallback).
     */
    function hw_guidebook_learn_more_link($slug, $label = '', array $opts = []) {
        $slug = sanitize_title((string) $slug);
        $url = hw_guidebook_topic_url($slug);
        if ($label === '') {
            $label = __('Guidebook', 'default');
        }
        $use_drawer = !array_key_exists('drawer', $opts) || !empty($opts['drawer']);
        $class = trim('hw-gb-link ' . (isset($opts['class']) ? trim((string) $opts['class']) : ''));
        if ($use_drawer && $slug !== '') {
            if (function_exists('hw_guidebook_enqueue_drawer_assets')) {
                hw_guidebook_enqueue_drawer_assets();
            }
            return '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '" data-hw-help-drawer="1" data-hw-guide-slug="' . esc_attr($slug) . '">' . esc_html($label) . '</a>';
        }
        return '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
    }
}

if (!function_exists('hw_guidebook_load_render')) {
    function hw_guidebook_load_render() {
        static $loaded = false;
        if ($loaded || function_exists('hw_guidebook_shortcode')) {
            $loaded = true;
            return;
        }
        $path = __DIR__ . '/HearthWriteGuidebookRender.php';
        if (is_readable($path)) {
            require_once $path;
        }
        $loaded = true;
    }
}

if (!function_exists('hw_guidebook_request_is_hub')) {
    function hw_guidebook_request_is_hub() {
        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        if ($uri === '') {
            return false;
        }
        $path = '/' . trim((string) (wp_parse_url($uri, PHP_URL_PATH) ?: ''), '/') . '/';
        return (bool) preg_match('#/guidebook/#i', $path);
    }
}

if (hw_guidebook_request_is_hub()) {
    hw_guidebook_load_render();
}

add_action('wp', static function () {
    if (function_exists('hw_guidebook_shortcode') || (is_admin() && !wp_doing_ajax())) {
        return;
    }
    if (function_exists('hw_guidebook_is_context') && hw_guidebook_is_context()) {
        hw_guidebook_load_render();
    }
}, 1);

if (!function_exists('hw_guidebook_query_articles')) {
    /**
     * @param array<string,mixed> $args
     * @return WP_Post[]
     */
    function hw_guidebook_query_articles(array $args = []) {
        $q = new WP_Query(array_merge([
            'post_type' => HW_GUIDE_CPT,
            'post_status' => 'publish',
            'posts_per_page' => 50,
            'orderby' => ['menu_order' => 'ASC', 'title' => 'ASC'],
            'no_found_rows' => true,
        ], $args));
        return $q->posts ?: [];
    }
}

if (!function_exists('hw_guidebook_match_sections')) {
    /** @return list<array{slug:string,title:string,blurb:string,icon:string,term_id:int}> */
    function hw_guidebook_match_sections($query) {
        $query = trim(wp_strip_all_tags((string) $query));
        if ($query === '') {
            return [];
        }
        $needle = preg_replace('/\s+/u', ' ', function_exists('mb_strtolower') ? mb_strtolower($query) : strtolower($query));
        $out = [];
        foreach (hw_guidebook_section_defs() as $slug => $def) {
            $title = (string) ($def['title'] ?? '');
            $blurb = (string) ($def['blurb'] ?? '');
            $raw = $title . ' ' . $slug . ' ' . str_replace('-', ' ', $slug) . ' ' . $blurb;
            $hay = preg_replace('/\s+/u', ' ', function_exists('mb_strtolower') ? mb_strtolower($raw) : strtolower($raw));
            if ($hay === '' || (function_exists('mb_strpos') ? mb_strpos($hay, $needle) : strpos($hay, $needle)) === false) {
                continue;
            }
            $term = get_term_by('slug', $slug, HW_GUIDE_SECTION_TAX);
            $out[] = [
                'slug' => $slug,
                'title' => $title,
                'blurb' => $blurb,
                'icon' => (string) ($def['icon'] ?? 'book'),
                'term_id' => ($term && !is_wp_error($term)) ? (int) $term->term_id : 0,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_guidebook_section_articles')) {
    /** @return list<WP_Post> */
    function hw_guidebook_section_articles($slug_or_term_id, $limit = 48) {
        $limit = max(1, min(80, (int) $limit));
        if (is_numeric($slug_or_term_id)) {
            $tid = absint($slug_or_term_id);
            if ($tid <= 0) {
                return [];
            }
            $tax_query = [['taxonomy' => HW_GUIDE_SECTION_TAX, 'field' => 'term_id', 'terms' => [$tid]]];
        } else {
            $slug = sanitize_title((string) $slug_or_term_id);
            if ($slug === '') {
                return [];
            }
            $tax_query = [['taxonomy' => HW_GUIDE_SECTION_TAX, 'field' => 'slug', 'terms' => [$slug]]];
        }
        return hw_guidebook_query_articles(['posts_per_page' => $limit, 'tax_query' => $tax_query]);
    }
}

if (!function_exists('hw_guidebook_search')) {
    /**
     * Read-only search across sections, titles, subtitles, hw_guide_tag, and body text.
     * Never writes to wp_options on GET (zero-hit misses log asynchronously via REST POST).
     *
     * @return list<WP_Post>
     */
    function hw_guidebook_search($query, $limit = 20, $audience = '') {
        $query = trim((string) $query);
        if ($query === '') {
            return [];
        }
        $limit = max(1, min(80, (int) $limit));
        if (function_exists('hw_guidebook_fulltext_search')) {
            $posts = [];
            foreach (hw_guidebook_fulltext_search($query, $audience, $limit) as $hit) {
                $p = get_post((int) ($hit['id'] ?? 0));
                if ($p instanceof WP_Post) {
                    $posts[] = $p;
                }
            }
            return $posts;
        }
        $by_id = [];
        foreach (hw_guidebook_match_sections($query) as $sec) {
            foreach (hw_guidebook_section_articles($sec['term_id'] > 0 ? $sec['term_id'] : $sec['slug'], $limit) as $post) {
                if ($post instanceof WP_Post) {
                    $by_id[(int) $post->ID] = $post;
                }
            }
        }
        foreach (hw_guidebook_query_articles(['s' => $query, 'posts_per_page' => $limit, 'orderby' => 'relevance']) as $post) {
            if ($post instanceof WP_Post) {
                $by_id[(int) $post->ID] = $post;
            }
        }
        return array_values($by_id);
    }
}

if (!function_exists('hw_guidebook_search_grouped')) {
    /** @return array{sections:list<array<string,mixed>>,loose:list<WP_Post>} */
    function hw_guidebook_search_grouped($query, $limit = 48, $audience = '') {
        $query = trim((string) $query);
        $sections_out = [];
        $section_post_ids = [];
        foreach (hw_guidebook_match_sections($query) as $sec) {
            $articles = hw_guidebook_section_articles($sec['term_id'] > 0 ? $sec['term_id'] : $sec['slug'], $limit);
            if ($audience !== '' && function_exists('hw_guidebook_audience_matches')) {
                $articles = array_values(array_filter($articles, static function ($p) use ($audience) {
                    return $p instanceof WP_Post && hw_guidebook_audience_matches((string) get_post_meta($p->ID, 'hw_guide_audience', true), $audience);
                }));
            }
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
        $loose = [];
        foreach (hw_guidebook_search($query, $limit, $audience) as $post) {
            if ($post instanceof WP_Post && !isset($section_post_ids[(int) $post->ID])) {
                $loose[] = $post;
            }
        }
        return ['sections' => $sections_out, 'loose' => $loose];
    }
}

require_once __DIR__ . '/HearthWriteGuidebookSearch.php';
require_once __DIR__ . '/HearthWriteGuidebookFounderCopy.php';
require_once __DIR__ . '/HearthWriteGuidebookFanficNote.php';
require_once __DIR__ . '/HearthWriteChangelog.php';
