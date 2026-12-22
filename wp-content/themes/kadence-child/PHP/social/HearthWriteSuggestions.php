<?php
/**
 * Platform suggestions — feature feedback board (Royal Road–style).
 * Reuses hw_community_topics with scope_type=platform, scope_id=0.
 *
 * Shortcode: [hearthwrite_suggestions]
 * Route: /suggestions/
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_SUGGESTIONS_SCOPE_TYPE')) {
    define('HW_SUGGESTIONS_SCOPE_TYPE', 'platform');
}

if (!function_exists('hw_suggestions_roadmap_statuses')) {
    /**
     * Public roadmap tabs / badges. Empty storage means under review.
     *
     * @return array<string,string>
     */
    function hw_suggestions_roadmap_statuses() {
        return [
            'under_review' => __('Under review', 'default'),
            'planned' => __('Planned', 'default'),
            'in_progress' => __('In progress', 'default'),
            'shipped' => __('Shipped', 'default'),
        ];
    }
}

if (!function_exists('hw_suggestions_get_roadmap_status')) {
    function hw_suggestions_get_roadmap_status($topic_id) {
        $map = get_option('hw_suggestion_roadmap_status', []);
        if (!is_array($map)) {
            return 'under_review';
        }
        $raw = sanitize_key((string) ($map[(int) $topic_id] ?? ''));
        if ($raw === '' || $raw === 'open') {
            return 'under_review';
        }
        $statuses = hw_suggestions_roadmap_statuses();
        return isset($statuses[$raw]) ? $raw : 'under_review';
    }
}

if (!function_exists('hw_suggestions_set_roadmap_status')) {
    function hw_suggestions_set_roadmap_status($topic_id, $status) {
        if (!current_user_can('manage_options')) {
            return false;
        }
        $statuses = hw_suggestions_roadmap_statuses();
        $status = sanitize_key((string) $status);
        if ($status === '' || $status === 'open') {
            $status = 'under_review';
        }
        if (!isset($statuses[$status])) {
            return false;
        }
        $map = get_option('hw_suggestion_roadmap_status', []);
        if (!is_array($map)) {
            $map = [];
        }
        $topic_id = (int) $topic_id;
        if ($status === 'under_review') {
            unset($map[$topic_id]);
        } else {
            $map[$topic_id] = $status;
        }
        update_option('hw_suggestion_roadmap_status', $map, false);
        return true;
    }
}

if (!function_exists('hw_suggestions_category_catalog')) {
    /**
     * Primary composer / filter categories (mockup-aligned).
     *
     * @return array<string,string>
     */
    function hw_suggestions_category_catalog() {
        return [
            'bug' => __('Bug', 'default'),
            'feature' => __('Feature request', 'default'),
            'performance' => __('Site performance', 'default'),
            'moderation' => __('Moderation', 'default'),
        ];
    }
}

if (!function_exists('hw_suggestions_category_label')) {
    function hw_suggestions_category_label($slug) {
        $slug = sanitize_key((string) $slug);
        $catalog = hw_suggestions_category_catalog();
        if (isset($catalog[$slug])) {
            return $catalog[$slug];
        }
        $legacy = [
            'ui' => __('UI / UX', 'default'),
            'discovery' => __('Discovery', 'default'),
            'general' => __('General', 'default'),
        ];
        return $legacy[$slug] ?? ($slug !== '' ? $slug : __('General', 'default'));
    }
}

if (!function_exists('hw_suggestions_sanitize_category')) {
    function hw_suggestions_sanitize_category($raw) {
        $slug = sanitize_key((string) $raw);
        $catalog = hw_suggestions_category_catalog();
        if (isset($catalog[$slug])) {
            return $slug;
        }
        // Preserve legacy tags already stored on topics.
        $legacy = ['ui', 'discovery', 'general'];
        return in_array($slug, $legacy, true) ? $slug : '';
    }
}

if (!function_exists('hw_suggestions_relative_time')) {
    function hw_suggestions_relative_time($mysql_datetime) {
        $ts = strtotime((string) $mysql_datetime);
        if (!$ts) {
            return '';
        }
        return sprintf(
            /* translators: %s: relative time (e.g. "4 days") */
            __('%s ago', 'default'),
            human_time_diff($ts, current_time('timestamp'))
        );
    }
}

if (!function_exists('hw_suggestions_home_url')) {
    function hw_suggestions_home_url(array $query = []) {
        $base = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('suggestions', '/suggestions/')
            : home_url('/suggestions/');
        return empty($query) ? $base : add_query_arg($query, $base);
    }
}

if (!function_exists('hw_suggestions_topic_url')) {
    function hw_suggestions_topic_url($topic_id) {
        return add_query_arg('hw_topic', absint($topic_id), hw_suggestions_home_url());
    }
}

if (!function_exists('hw_suggestions_is_page')) {
    function hw_suggestions_is_page() {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        if (is_admin() || !is_singular('page')) {
            $cached = false;
            return $cached;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            $cached = false;
            return $cached;
        }
        $cached = ($post->post_name === 'suggestions')
            || has_shortcode((string) $post->post_content, 'hearthwrite_suggestions');
        return $cached;
    }
}

if (!function_exists('hw_suggestions_list_topics')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_suggestions_list_topics($sort = 'top', $category = '', $limit = 40) {
        global $wpdb;
        $sort = ($sort === 'new') ? 'new' : 'top';
        $category = hw_suggestions_sanitize_category($category);
        $limit = max(1, min(60, (int) $limit));
        $t = hw_community_table('hw_community_topics');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $viewer = get_current_user_id();
        $can_mod = current_user_can('manage_options');
        $order = ($sort === 'new')
            ? 'last_activity_at DESC, id DESC'
            : 'score DESC, last_activity_at DESC, id DESC';

        $where = "scope_type=%s AND scope_id=0";
        $params = [HW_SUGGESTIONS_SCOPE_TYPE];

        if ($category !== '') {
            $where .= ' AND tag=%s';
            $params[] = $category;
        }

        // Roadmap tabs filter client-side so switching does not reload the page.

        if (!$can_mod) {
            $where .= " AND (status='visible' OR status='' OR status IS NULL OR author_user_id=%d)";
            $params[] = $viewer;
        }

        $params = array_merge([$t], $params, [$limit]);
        $sql = "SELECT * FROM %i WHERE {$where} ORDER BY {$order} LIMIT %d";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- dynamic WHERE/ORDER built from static clauses; all values bound via $params.
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);

        $catalog = hw_suggestions_category_catalog();
        $out = [];
        foreach ($rows ?: [] as $row) {
            $uid = (int) ($row['author_user_id'] ?? 0);
            $row_tag = hw_suggestions_sanitize_category((string) ($row['tag'] ?? ''));
            if ($row_tag === '') {
                $row_tag = 'general';
            }
            $roadmap_status = hw_suggestions_get_roadmap_status((int) $row['id']);
            $out[] = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'body' => (string) $row['body'],
                'reply_count' => (int) $row['reply_count'],
                'up_count' => (int) ($row['up_count'] ?? 0),
                'down_count' => (int) ($row['down_count'] ?? 0),
                'score' => (int) ($row['score'] ?? 0),
                'status' => (string) ($row['status'] ?? 'visible'),
                'roadmap_status' => $roadmap_status,
                'roadmap_label' => (string) (hw_suggestions_roadmap_statuses()[$roadmap_status] ?? ''),
                'tag' => $row_tag,
                'tag_label' => function_exists('hw_suggestions_category_label')
                    ? hw_suggestions_category_label($row_tag)
                    : (string) ($catalog[$row_tag] ?? $row_tag),
                'author_user_id' => $uid,
                'author_rep' => 0,
                'dedication_label' => '',
                'dedication_tier' => '',
                'dedication_value' => null,
                'created_at' => (string) $row['created_at'],
                'last_activity_at' => (string) $row['last_activity_at'],
                'created_relative' => function_exists('hw_suggestions_relative_time')
                    ? hw_suggestions_relative_time((string) $row['created_at'])
                    : (string) $row['created_at'],
                'author_name' => $uid > 0 ? (string) get_the_author_meta('display_name', $uid) : __('Reader', 'default'),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_suggestions_count_topics')) {
    function hw_suggestions_count_topics($category = '') {
        global $wpdb;
        $t = hw_community_table('hw_community_topics');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return 0;
        }
        $category = hw_suggestions_sanitize_category($category);
        $viewer = get_current_user_id();
        $can_mod = current_user_can('manage_options');
        $where = "scope_type=%s AND scope_id=0";
        $params = [HW_SUGGESTIONS_SCOPE_TYPE];
        if ($category !== '') {
            $where .= ' AND tag=%s';
            $params[] = $category;
        }
        if (!$can_mod) {
            $where .= " AND (status='visible' OR status='' OR status IS NULL OR author_user_id=%d)";
            $params[] = $viewer;
        }
        $params = array_merge([$t], $params);
        $sql = "SELECT COUNT(*) FROM %i WHERE {$where}";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- dynamic WHERE built from static clauses; all values bound via $params.
        return (int) $wpdb->get_var($wpdb->prepare($sql, ...$params));
    }
}

if (!function_exists('hw_suggestions_enqueue_assets')) {
    function hw_suggestions_enqueue_assets() {
        if (function_exists('hw_community_enqueue_assets')) {
            hw_community_enqueue_assets();
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteSuggestions.css';
        if (is_readable($css)) {
            $deps = ['hw-community', 'kchw-hw-frontend-tokens'];
            if (!wp_style_is('kchw-hw-frontend-tokens', 'registered') && !wp_style_is('kchw-hw-frontend-tokens', 'enqueued')) {
                $fe = trailingslashit($dir) . 'CSS/HearthWriteFrontendTokens.css';
                if (is_readable($fe)) {
                    wp_enqueue_style(
                        'kchw-hw-frontend-tokens',
                        trailingslashit($uri) . 'CSS/HearthWriteFrontendTokens.css',
                        [],
                        (string) filemtime($fe)
                    );
                } else {
                    $deps = ['hw-community'];
                }
            }
            wp_enqueue_style(
                'hw-suggestions',
                trailingslashit($uri) . 'CSS/HearthWriteSuggestions.css',
                $deps,
                (string) filemtime($css)
            );
        }
        $js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteSuggestions.js';
        if (is_readable($js)) {
            wp_enqueue_script(
                'hw-suggestions',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteSuggestions.js',
                [],
                (string) filemtime($js),
                true
            );
            wp_localize_script('hw-suggestions', 'HWSuggestionsLabels', [
                'filters' => __('Filters', 'default'),
                'done' => __('Done', 'default'),
            ]);
        }
    }
}
add_action('wp_enqueue_scripts', static function () {
    if (hw_suggestions_is_page()) {
        hw_suggestions_enqueue_assets();
    }
}, 41);

if (!function_exists('hw_suggestions_body_class')) {
    function hw_suggestions_body_class($classes) {
        if (hw_suggestions_is_page()) {
            $classes[] = 'hw-suggestions-page';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_suggestions_body_class');

if (!function_exists('hw_suggestions_ensure_page')) {
    function hw_suggestions_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_suggestions_page_id', 0);
        if ($stored_id > 0 && get_post_status($stored_id)) {
            return;
        }
        $existing = get_page_by_path('suggestions', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_suggestions')) {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_content' => '[hearthwrite_suggestions]',
                ]);
            }
            update_option('hw_suggestions_page_id', $existing->ID, false);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => __('Suggestions', 'default'),
            'post_name' => 'suggestions',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_suggestions]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_suggestions_page_id', (int) $page_id, false);
        }
    }
}
add_action('init', 'hw_suggestions_ensure_page', 14);

if (!function_exists('hw_suggestions_shortcode')) {
    function hw_suggestions_shortcode() {
        hw_suggestions_enqueue_assets();
        if (function_exists('hw_community_load_php_render')) {
            hw_community_load_php_render();
        }
        if (!function_exists('hw_community_render_topics_panel')) {
            return '';
        }
        return hw_community_render_topics_panel(HW_SUGGESTIONS_SCOPE_TYPE, 0, [
            'variant' => 'platform',
        ]);
    }
}
add_shortcode('hearthwrite_suggestions', 'hw_suggestions_shortcode');

add_action('wp_ajax_hw_suggestions_set_roadmap_status', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Forbidden'], 403);
    }
    $topic_id = isset($_POST['topic_id']) ? absint($_POST['topic_id']) : 0;
    $status = isset($_POST['roadmap_status']) ? sanitize_key((string) wp_unslash($_POST['roadmap_status'])) : '';
    if ($topic_id <= 0 || !hw_suggestions_set_roadmap_status($topic_id, $status)) {
        wp_send_json_error(['message' => 'Invalid request'], 400);
    }
    wp_send_json_success(['roadmap_status' => hw_suggestions_get_roadmap_status($topic_id)]);
});
