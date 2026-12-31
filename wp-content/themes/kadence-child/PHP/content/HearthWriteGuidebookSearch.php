<?php
/**
 * Guidebook full-text REST search, async zero-hit miss logging, WP-Admin
 * "Top Unanswered Searches", helpfulness voting, and slide-over Help Drawer API.
 * Required from HearthWriteGuidebook.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_GUIDE_SEARCH_MISSES_DB_VERSION')) {
    define('HW_GUIDE_SEARCH_MISSES_DB_VERSION', '1.0.0');
}

/* ============================================================
   PURE HELPERS (terminology, audience filter, safe highlight)
============================================================ */

if (!function_exists('hw_guidebook_normalize_track_terminology')) {
    /**
     * Standardize legacy RPG track names (Hearthside/Hearthwright) to Wanderer/Emberwright.
     */
    function hw_guidebook_normalize_track_terminology($text) {
        $text = (string) $text;
        if ($text === '') {
            return '';
        }
        return str_replace(
            ['Hearthside', 'hearthside', 'Hearthwright', 'hearthwright'],
            ['Wanderer', 'wanderer', 'Emberwright', 'emberwright'],
            $text
        );
    }
}

add_filter('the_content', static function ($content) {
    if (!is_string($content) || !defined('HW_GUIDE_CPT') || !is_singular(HW_GUIDE_CPT)) {
        return $content;
    }
    return hw_guidebook_normalize_track_terminology($content);
}, 8);

add_filter('the_title', static function ($title, $post_id = 0) {
    if (!is_string($title) || is_admin() || !defined('HW_GUIDE_CPT')) {
        return $title;
    }
    $pid = absint($post_id);
    if ($pid > 0 && get_post_type($pid) === HW_GUIDE_CPT) {
        return hw_guidebook_normalize_track_terminology($title);
    }
    return $title;
}, 10, 2);

if (!function_exists('hw_guidebook_audience_matches')) {
    /**
     * Check whether a guide's audience matches the active Guidebook audience pill.
     */
    function hw_guidebook_audience_matches($item_audience, $filter_audience) {
        $filter = sanitize_key((string) $filter_audience);
        if ($filter === '' || $filter === 'everyone' || $filter === 'all') {
            return true;
        }
        $aud = sanitize_key((string) $item_audience);
        if ($aud === '') {
            $aud = 'everyone';
        }
        if ($filter === 'reader') {
            return in_array($aud, ['reader', 'everyone', 'community'], true);
        }
        if ($filter === 'author') {
            return $aud === 'author';
        }
        return $aud === $filter;
    }
}

if (!function_exists('hw_guidebook_build_highlight_snippet')) {
    /**
     * Extract a plain-text excerpt around the first matching query term and wrap matches in <mark>.
     * Every character outside <mark> is escaped via esc_html() to prevent XSS.
     */
    function hw_guidebook_build_highlight_snippet($raw_html_or_text, $query, $radius = 90) {
        $plain = trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $raw_html_or_text)));
        if ($plain === '') {
            return '';
        }
        $radius = max(30, min(240, (int) $radius));
        $query = trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $query)));
        if ($query === '') {
            $trimmed = function_exists('mb_substr') ? mb_substr($plain, 0, $radius * 2) : substr($plain, 0, $radius * 2);
            $has_more = (function_exists('mb_strlen') ? mb_strlen($plain) : strlen($plain)) > ($radius * 2);
            return esc_html($trimmed . ($has_more ? '…' : ''));
        }

        $tokens = preg_split('/\s+/u', $query) ?: [];
        $terms = [$query];
        foreach ($tokens as $tok) {
            $tok = trim($tok);
            $len = function_exists('mb_strlen') ? mb_strlen($tok) : strlen($tok);
            if ($len >= 2 && !in_array($tok, $terms, true)) {
                $terms[] = $tok;
            }
        }
        usort($terms, static function ($a, $b) {
            return strlen($b) <=> strlen($a);
        });

        $lower_plain = function_exists('mb_strtolower') ? mb_strtolower($plain) : strtolower($plain);
        $first_pos = false;
        foreach ($terms as $t) {
            $lt = function_exists('mb_strtolower') ? mb_strtolower($t) : strtolower($t);
            $pos = function_exists('mb_strpos') ? mb_strpos($lower_plain, $lt) : strpos($lower_plain, $lt);
            if ($pos !== false && ($first_pos === false || $pos < $first_pos)) {
                $first_pos = $pos;
            }
        }

        $total_len = function_exists('mb_strlen') ? mb_strlen($plain) : strlen($plain);
        if ($first_pos === false) {
            $start = 0;
            $slice_len = $radius * 2;
        } else {
            $start = max(0, (int) $first_pos - $radius);
            $slice_len = $radius * 2 + (function_exists('mb_strlen') ? mb_strlen($query) : strlen($query));
        }
        $slice = function_exists('mb_substr') ? mb_substr($plain, $start, $slice_len) : substr($plain, $start, $slice_len);
        $prefix = $start > 0 ? '…' : '';
        $suffix = ($start + $slice_len) < $total_len ? '…' : '';
        $window = $prefix . trim($slice) . $suffix;

        $escaped_terms = array_map(static function ($t) {
            return preg_quote($t, '/');
        }, $terms);
        $parts = preg_split('/(' . implode('|', $escaped_terms) . ')/iu', $window, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return esc_html($window);
        }
        $out = '';
        foreach ($parts as $idx => $part) {
            if ($part === '') {
                continue;
            }
            $out .= ($idx % 2 === 1) ? ('<mark>' . esc_html($part) . '</mark>') : esc_html($part);
        }
        return $out;
    }
}

/* ============================================================
   ASYNC ZERO-HIT SEARCH LOG TABLE + WP-ADMIN REPORT
============================================================ */

if (!function_exists('hw_guidebook_search_misses_table')) {
    function hw_guidebook_search_misses_table() {
        global $wpdb;
        return $wpdb->prefix . 'hw_guidebook_search_misses';
    }
}

if (!function_exists('hw_guidebook_ensure_search_misses_table')) {
    function hw_guidebook_ensure_search_misses_table() {
        static $ready = false;
        if ($ready && get_option('hw_guidebook_search_misses_db_v') === HW_GUIDE_SEARCH_MISSES_DB_VERSION) {
            return true;
        }
        global $wpdb;
        $t = hw_guidebook_search_misses_table();
        $exists = function_exists('hw_table_exists')
            ? (bool) hw_table_exists($t)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t);
        if (!$exists || get_option('hw_guidebook_search_misses_db_v') !== HW_GUIDE_SEARCH_MISSES_DB_VERSION) {
            $charset = $wpdb->get_charset_collate();
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query("CREATE TABLE IF NOT EXISTS `{$t}` (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                query_hash CHAR(64) NOT NULL,
                query_text VARCHAR(160) NOT NULL,
                audience VARCHAR(24) NOT NULL DEFAULT '',
                miss_count INT UNSIGNED NOT NULL DEFAULT 1,
                first_seen_at DATETIME NOT NULL,
                last_seen_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_query_hash (query_hash),
                KEY idx_miss_count (miss_count, last_seen_at)
            ) {$charset}");
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            update_option('hw_guidebook_search_misses_db_v', HW_GUIDE_SEARCH_MISSES_DB_VERSION, false);
        }
        $ready = true;
        return true;
    }
}

if (!function_exists('hw_guidebook_normalize_miss_query')) {
    function hw_guidebook_normalize_miss_query($query) {
        $clean = substr(trim((string) preg_replace('/\s+/u', ' ', sanitize_text_field((string) $query))), 0, 120);
        return function_exists('mb_strtolower') ? mb_strtolower($clean) : strtolower($clean);
    }
}

if (!function_exists('hw_guidebook_log_search_miss')) {
    function hw_guidebook_log_search_miss($query, $audience = '') {
        $display = substr(trim((string) preg_replace('/\s+/u', ' ', sanitize_text_field((string) $query))), 0, 160);
        $norm = hw_guidebook_normalize_miss_query($display);
        $len = function_exists('mb_strlen') ? mb_strlen($norm) : strlen($norm);
        if ($len < 2) {
            return false;
        }
        $aud = sanitize_key((string) $audience);
        if (!in_array($aud, ['', 'everyone', 'reader', 'author'], true)) {
            $aud = '';
        }
        if (!hw_guidebook_ensure_search_misses_table()) {
            return false;
        }
        global $wpdb;
        $t = hw_guidebook_search_misses_table();
        $hash = hash('sha256', $norm);
        $now = current_time('mysql');
        $res = $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (query_hash, query_text, audience, miss_count, first_seen_at, last_seen_at)
             VALUES (%s, %s, %s, 1, %s, %s)
             ON DUPLICATE KEY UPDATE
                miss_count = miss_count + 1,
                audience = IF(VALUES(audience) <> '', VALUES(audience), audience),
                last_seen_at = VALUES(last_seen_at)",
            $t,
            $hash,
            $display,
            $aud,
            $now,
            $now
        ));
        return $res !== false;
    }
}

if (!function_exists('hw_guidebook_top_search_misses')) {
    /** @return list<array<string,mixed>> */
    function hw_guidebook_top_search_misses($limit = 50) {
        if (!hw_guidebook_ensure_search_misses_table()) {
            return [];
        }
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, query_text, audience, miss_count, first_seen_at, last_seen_at
             FROM %i ORDER BY miss_count DESC, last_seen_at DESC LIMIT %d",
            hw_guidebook_search_misses_table(),
            max(1, min(200, (int) $limit))
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

add_action('admin_menu', static function () {
    add_submenu_page(
        'edit.php?post_type=' . HW_GUIDE_CPT,
        __('Top Unanswered Searches', 'default'),
        __('Unanswered Searches', 'default'),
        'edit_others_posts',
        'hw-guidebook-unanswered',
        'hw_guidebook_render_unanswered_admin_page'
    );
});

if (!function_exists('hw_guidebook_render_unanswered_admin_page')) {
    function hw_guidebook_render_unanswered_admin_page() {
        if (!current_user_can('edit_others_posts')) {
            wp_die(esc_html__('You do not have permission to view this page.', 'default'));
        }
        hw_guidebook_ensure_search_misses_table();
        global $wpdb;
        $t = hw_guidebook_search_misses_table();

        if (isset($_POST['hw_gb_miss_action'], $_POST['_wpnonce'])
            && wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['_wpnonce'])), 'hw_gb_miss_admin')) {
            $act = sanitize_key(wp_unslash((string) $_POST['hw_gb_miss_action']));
            if ($act === 'delete' && isset($_POST['miss_id'])) {
                $wpdb->delete($t, ['id' => absint($_POST['miss_id'])], ['%d']);
            } elseif ($act === 'clear_all') {
                $wpdb->query($wpdb->prepare('TRUNCATE TABLE %i', $t));
            }
        }

        $rows = hw_guidebook_top_search_misses(100);
        echo '<div class="wrap"><h1>' . esc_html__('Top Unanswered Searches', 'default') . '</h1>';
        echo '<p>' . esc_html__('Zero-result Guidebook queries logged asynchronously — use this list to see what guides readers and authors need next.', 'default') . '</p>';
        if (empty($rows)) {
            echo '<p><em>' . esc_html__('No unanswered Guidebook searches logged yet.', 'default') . '</em></p></div>';
            return;
        }
        echo '<form method="post" style="margin-bottom:12px;">';
        wp_nonce_field('hw_gb_miss_admin');
        echo '<input type="hidden" name="hw_gb_miss_action" value="clear_all" />';
        echo '<button type="submit" class="button" onclick="return confirm(\'Clear all logged unanswered searches?\');">' . esc_html__('Clear all', 'default') . '</button></form>';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Query', 'default') . '</th><th>' . esc_html__('Misses', 'default') . '</th><th>' . esc_html__('Audience filter', 'default') . '</th><th>' . esc_html__('Last searched', 'default') . '</th><th>' . esc_html__('Actions', 'default') . '</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $draft_url = add_query_arg(['post_type' => HW_GUIDE_CPT, 'post_title' => (string) $r['query_text']], admin_url('post-new.php'));
            echo '<tr><td><strong>' . esc_html((string) $r['query_text']) . '</strong></td><td>' . esc_html(number_format_i18n((int) $r['miss_count'])) . '</td><td>' . esc_html((string) ($r['audience'] ?: __('Everyone', 'default'))) . '</td><td>' . esc_html((string) $r['last_seen_at']) . '</td><td>';
            echo '<a class="button button-small button-primary" href="' . esc_url($draft_url) . '">' . esc_html__('Create guide', 'default') . '</a> ';
            echo '<form method="post" style="display:inline;">';
            wp_nonce_field('hw_gb_miss_admin');
            echo '<input type="hidden" name="hw_gb_miss_action" value="delete" /><input type="hidden" name="miss_id" value="' . esc_attr((string) (int) $r['id']) . '" />';
            echo '<button type="submit" class="button button-small">' . esc_html__('Dismiss', 'default') . '</button></form></td></tr>';
        }
        echo '</tbody></table></div>';
    }
}

/* ============================================================
   FULL-TEXT SEARCH & REST ENDPOINTS
============================================================ */

if (!function_exists('hw_guidebook_fulltext_search')) {
    /** @return list<array<string,mixed>> */
    function hw_guidebook_fulltext_search($query, $audience = '', $limit = 30) {
        $query = trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $query)));
        $audience = sanitize_key((string) $audience);
        $limit = max(1, min(60, (int) $limit));
        if ($query === '') {
            return [];
        }
        $posts = get_posts([
            'post_type' => HW_GUIDE_CPT,
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'orderby' => ['menu_order' => 'ASC', 'title' => 'ASC'],
            'no_found_rows' => true,
        ]);
        if (empty($posts)) {
            return [];
        }
        $section_defs = hw_guidebook_section_defs();
        $needle = function_exists('mb_strtolower') ? mb_strtolower($query) : strtolower($query);
        $tokens = array_values(array_filter(preg_split('/\s+/u', $needle) ?: [], static function ($t) {
            return (function_exists('mb_strlen') ? mb_strlen($t) : strlen($t)) >= 2;
        }));
        if (empty($tokens)) {
            $tokens = [$needle];
        }
        $contains = static function ($hay, $sub) {
            return (function_exists('mb_strpos') ? mb_strpos($hay, $sub) : strpos($hay, $sub)) !== false;
        };
        $lower = static function ($str) {
            return function_exists('mb_strtolower') ? mb_strtolower($str) : strtolower($str);
        };

        $scored = [];
        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }
            $aud = sanitize_key((string) get_post_meta($post->ID, 'hw_guide_audience', true)) ?: 'everyone';
            if (!hw_guidebook_audience_matches($aud, $audience)) {
                continue;
            }
            $title = hw_guidebook_normalize_track_terminology((string) $post->post_title);
            $subtitle = hw_guidebook_normalize_track_terminology((string) get_post_meta($post->ID, 'hw_guide_subtitle', true));
            if ($subtitle === '') {
                $subtitle = hw_guidebook_normalize_track_terminology((string) $post->post_excerpt);
            }
            $body_plain = hw_guidebook_normalize_track_terminology(wp_strip_all_tags((string) $post->post_content));
            $sec_terms = wp_get_post_terms($post->ID, HW_GUIDE_SECTION_TAX);
            $sec_slug = (!empty($sec_terms) && !is_wp_error($sec_terms)) ? (string) $sec_terms[0]->slug : '';
            $sec_name = (!empty($sec_terms) && !is_wp_error($sec_terms)) ? (string) $sec_terms[0]->name : '';
            $sec_blurb = $sec_slug !== '' && isset($section_defs[$sec_slug]['blurb']) ? (string) $section_defs[$sec_slug]['blurb'] : '';
            $tag_terms = wp_get_post_terms($post->ID, HW_GUIDE_TAG_TAX);
            $tag_names = [];
            if (!empty($tag_terms) && !is_wp_error($tag_terms)) {
                foreach ($tag_terms as $tt) {
                    $tag_names[] = (string) $tt->name;
                }
            }

            $l_title = $lower($title);
            $l_sub = $lower($subtitle);
            $l_tags = $lower(implode(' ', $tag_names));
            $l_sec = $lower($sec_name . ' ' . $sec_slug . ' ' . $sec_blurb);
            $l_body = $lower($body_plain);
            $combined = $l_title . ' ' . $l_sub . ' ' . $l_tags . ' ' . $l_sec . ' ' . $l_body;

            $score = 0;
            $matched_in = '';
            if ($contains($l_title, $needle)) {
                $score += ($l_title === $needle) ? 160 : 100;
                $matched_in = 'title';
            }
            if ($contains($l_tags, $needle)) {
                $score += 65;
                $matched_in = $matched_in ?: 'tag';
            }
            if ($contains($l_sub, $needle)) {
                $score += 50;
                $matched_in = $matched_in ?: 'subtitle';
            }
            if ($contains($l_sec, $needle)) {
                $score += 35;
                $matched_in = $matched_in ?: 'section';
            }
            if ($contains($l_body, $needle)) {
                $score += 25;
                $matched_in = $matched_in ?: 'body';
            }
            if ($score === 0 && count($tokens) > 1) {
                $all_found = true;
                foreach ($tokens as $tok) {
                    if (!$contains($combined, $tok)) {
                        $all_found = false;
                        break;
                    }
                }
                if ($all_found) {
                    $score = 20;
                    foreach ($tokens as $tok) {
                        if ($contains($l_title, $tok)) {
                            $score += 18;
                        }
                        if ($contains($l_tags, $tok)) {
                            $score += 12;
                        }
                    }
                    $matched_in = 'body';
                }
            }
            if ($score <= 0) {
                continue;
            }
            $snippet_source = $matched_in === 'body' ? $body_plain : ($subtitle !== '' ? $subtitle . ' ' . $body_plain : $body_plain);
            $scored[] = [
                'score' => $score,
                'id' => (int) $post->ID,
                'slug' => (string) $post->post_name,
                'title' => $title,
                'title_html' => hw_guidebook_build_highlight_snippet($title, $query, 120),
                'subtitle' => $subtitle,
                'snippet_html' => hw_guidebook_build_highlight_snippet($snippet_source, $query, 85),
                'url' => (string) get_permalink($post),
                'section_slug' => $sec_slug,
                'section_title' => $sec_name,
                'audience' => $aud,
                'audience_label' => hw_guidebook_audience_label($aud),
                'tags' => array_slice($tag_names, 0, 5),
                'matched_in' => $matched_in ?: 'body',
            ];
        }
        usort($scored, static function ($a, $b) {
            return (((int) $b['score']) <=> ((int) $a['score'])) ?: strcasecmp((string) $a['title'], (string) $b['title']);
        });
        return array_slice($scored, 0, $limit);
    }
}

if (!function_exists('hw_guidebook_register_rest_routes')) {
    function hw_guidebook_register_rest_routes() {
        register_rest_route('hw/v1', '/guidebook/search', [
            'methods' => 'GET',
            'permission_callback' => '__return_true',
            'args' => [
                'q' => ['type' => 'string', 'default' => ''],
                'audience' => ['type' => 'string', 'default' => ''],
                'limit' => ['type' => 'integer', 'default' => 30],
            ],
            'callback' => static function (WP_REST_Request $req) {
                if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('gb_search', 120, 60)) {
                    return new WP_Error('rate_limited', __('Too many requests; try again shortly.', 'default'), ['status' => 429]);
                }
                $q = sanitize_text_field((string) $req->get_param('q'));
                $audience = sanitize_key((string) $req->get_param('audience'));
                $limit = max(1, min(60, absint($req->get_param('limit')) ?: 30));
                $items = hw_guidebook_fulltext_search($q, $audience, $limit);
                return rest_ensure_response(['query' => $q, 'audience' => $audience, 'total' => count($items), 'items' => $items]);
            },
        ]);

        register_rest_route('hw/v1', '/guidebook/search-log', [
            'methods' => 'POST',
            'permission_callback' => '__return_true',
            'args' => [
                'query' => ['type' => 'string', 'required' => true],
                'result_count' => ['type' => 'integer', 'default' => 0],
                'audience' => ['type' => 'string', 'default' => ''],
            ],
            'callback' => static function (WP_REST_Request $req) {
                if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('gb_search_log', 30, 60)) {
                    return new WP_Error('rate_limited', __('Too many requests.', 'default'), ['status' => 429]);
                }
                if (absint($req->get_param('result_count')) > 0) {
                    return rest_ensure_response(['logged' => false]);
                }
                $ok = hw_guidebook_log_search_miss(
                    sanitize_text_field((string) $req->get_param('query')),
                    sanitize_key((string) $req->get_param('audience'))
                );
                return rest_ensure_response(['logged' => (bool) $ok]);
            },
        ]);

        register_rest_route('hw/v1', '/guidebook/article/(?P<slug>[a-z0-9-]+)', [
            'methods' => 'GET',
            'permission_callback' => '__return_true',
            'callback' => static function (WP_REST_Request $req) {
                if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('gb_article', 120, 60)) {
                    return new WP_Error('rate_limited', __('Too many requests.', 'default'), ['status' => 429]);
                }
                $slug = sanitize_title((string) $req->get_param('slug'));
                $posts = $slug !== '' ? get_posts(['name' => $slug, 'post_type' => HW_GUIDE_CPT, 'post_status' => 'publish', 'numberposts' => 1]) : [];
                if (empty($posts[0]) || !$posts[0] instanceof WP_Post) {
                    return new WP_Error('not_found', __('Guide not found.', 'default'), ['status' => 404]);
                }
                $post = $posts[0];
                $aud = sanitize_key((string) get_post_meta($post->ID, 'hw_guide_audience', true)) ?: 'everyone';
                $subtitle = hw_guidebook_normalize_track_terminology((string) get_post_meta($post->ID, 'hw_guide_subtitle', true) ?: (string) $post->post_excerpt);
                $sections = wp_get_post_terms($post->ID, HW_GUIDE_SECTION_TAX);
                $sec_title = (!empty($sections) && !is_wp_error($sections)) ? (string) $sections[0]->name : '';
                $body = hw_guidebook_promote_bold_titles(hw_guidebook_format_body_html((string) $post->post_content));
                return rest_ensure_response([
                    'id' => (int) $post->ID,
                    'slug' => (string) $post->post_name,
                    'title' => hw_guidebook_normalize_track_terminology((string) $post->post_title),
                    'subtitle' => $subtitle,
                    'section' => $sec_title,
                    'audience' => $aud,
                    'audience_label' => hw_guidebook_audience_label($aud),
                    'url' => (string) get_permalink($post),
                    'feature_url' => (string) get_post_meta($post->ID, 'hw_guide_feature_url', true),
                    'feature_label' => (string) get_post_meta($post->ID, 'hw_guide_feature_label', true),
                    'body_html' => $body,
                    'helpful_yes' => max(0, (int) get_post_meta($post->ID, 'hw_guide_helpful_yes', true)),
                    'helpful_no' => max(0, (int) get_post_meta($post->ID, 'hw_guide_helpful_no', true)),
                ]);
            },
        ]);

        register_rest_route('hw/v1', '/guidebook/helpful', [
            'methods' => 'POST',
            'permission_callback' => '__return_true',
            'args' => [
                'post_id' => ['type' => 'integer', 'required' => true],
                'helpful' => ['type' => 'string', 'required' => true],
            ],
            'callback' => static function (WP_REST_Request $req) {
                if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('gb_helpful', 30, 60)) {
                    return new WP_Error('rate_limited', __('Too many requests.', 'default'), ['status' => 429]);
                }
                $post_id = absint($req->get_param('post_id'));
                $vote = sanitize_key((string) $req->get_param('helpful'));
                if ($post_id <= 0 || get_post_type($post_id) !== HW_GUIDE_CPT || get_post_status($post_id) !== 'publish') {
                    return new WP_Error('invalid_guide', __('Guide not found.', 'default'), ['status' => 404]);
                }
                if (!in_array($vote, ['yes', 'no'], true)) {
                    return new WP_Error('invalid_vote', __('Vote must be yes or no.', 'default'), ['status' => 400]);
                }
                $uid = get_current_user_id();
                $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : '';
                $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])) : '';
                $viewer_hash = $uid > 0
                    ? 'u_' . $uid
                    : 'g_' . substr(hash('sha256', $remote_addr . '|' . $user_agent), 0, 16);
                $dedup_key = 'hw_gb_hv_' . $post_id . '_' . $viewer_hash;
                $yes = max(0, (int) get_post_meta($post_id, 'hw_guide_helpful_yes', true));
                $no = max(0, (int) get_post_meta($post_id, 'hw_guide_helpful_no', true));
                $already = get_transient($dedup_key);
                if ($already !== $vote) {
                    if ($already === 'yes' && $yes > 0) {
                        $yes--;
                    } elseif ($already === 'no' && $no > 0) {
                        $no--;
                    }
                    if ($vote === 'yes') {
                        $yes++;
                    } else {
                        $no++;
                    }
                    update_post_meta($post_id, 'hw_guide_helpful_yes', $yes);
                    update_post_meta($post_id, 'hw_guide_helpful_no', $no);
                    set_transient($dedup_key, $vote, DAY_IN_SECONDS);
                }
                return rest_ensure_response(['ok' => true, 'post_id' => $post_id, 'vote' => $vote, 'helpful_yes' => $yes, 'helpful_no' => $no]);
            },
        ]);
    }
}
add_action('rest_api_init', 'hw_guidebook_register_rest_routes');

/* ============================================================
   HELP DRAWER CONFIG, ASSETS & HELPFULNESS SECTION PARTIAL
============================================================ */

if (!function_exists('hw_guidebook_script_config')) {
    /** @return array<string,mixed> */
    function hw_guidebook_script_config() {
        $support_url = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('support', '/support/') : home_url('/support/');
        $suggestions_url = function_exists('hw_suggestions_home_url')
            ? hw_suggestions_home_url(['hw_cat' => 'feature'])
            : home_url('/suggestions/?hw_cat=feature');
        return [
            'homeUrl' => hw_guidebook_home_url(),
            'restBase' => esc_url_raw(rest_url('hw/v1/guidebook')),
            'restNonce' => wp_create_nonce('wp_rest'),
            'supportUrl' => esc_url_raw($support_url),
            'suggestionsUrl' => esc_url_raw($suggestions_url),
            'i18n' => [
                'summaryOne' => __('1 guide for “%s”', 'default'),
                'summaryMany' => __('%d guides for “%s”', 'default'),
                'searching' => __('Searching the Guidebook…', 'default'),
                'empty' => __('No guides match. Try a section name like “Ledger”, or terms like “momentum”, “fan score”, or “confidence”.', 'default'),
                'drawerTitle' => __('Guidebook help', 'default'),
                'drawerLoading' => __('Loading guide…', 'default'),
                'drawerError' => __('Could not load this guide right now.', 'default'),
                'drawerOpenFull' => __('Open full guide', 'default'),
                'drawerClose' => __('Close help drawer', 'default'),
                'helpfulThanks' => __('Thanks for the feedback!', 'default'),
                'helpfulError' => __('Could not save your vote. Please try again.', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_guidebook_enqueue_drawer_assets')) {
    function hw_guidebook_enqueue_drawer_assets() {
        static $localized = false;
        if (is_admin()) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = trailingslashit($dir) . 'CSS/HearthWriteGuidebook.css';
        $js = trailingslashit($dir) . 'JS/HearthWriteGuidebook.js';
        if (is_readable($css) && !wp_style_is('kchw-hw-guidebook', 'enqueued')) {
            $deps = wp_style_is('kchw-hw-frontend-tokens', 'registered') || wp_style_is('kchw-hw-frontend-tokens', 'enqueued')
                ? ['kchw-hw-frontend-tokens']
                : [];
            wp_enqueue_style('kchw-hw-guidebook', trailingslashit($uri) . 'CSS/HearthWriteGuidebook.css', $deps, (string) filemtime($css));
        }
        if (is_readable($js) && !wp_script_is('kchw-hw-guidebook', 'enqueued')) {
            wp_enqueue_script('kchw-hw-guidebook', trailingslashit($uri) . 'JS/HearthWriteGuidebook.js', [], (string) filemtime($js), true);
        }
        if (!$localized && wp_script_is('kchw-hw-guidebook', 'enqueued')) {
            wp_localize_script('kchw-hw-guidebook', 'hwGuidebook', hw_guidebook_script_config());
            $localized = true;
        }
    }
}

if (!function_exists('hw_guidebook_render_helpful_section')) {
    /**
     * 1-click "Was this helpful? Yes / No" footer block with Support & Suggest an edit CTA on No.
     */
    function hw_guidebook_render_helpful_section(WP_Post $post): string {
        $yes = max(0, (int) get_post_meta($post->ID, 'hw_guide_helpful_yes', true));
        $no = max(0, (int) get_post_meta($post->ID, 'hw_guide_helpful_no', true));
        $support_url = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('support', '/support/') : home_url('/support/');
        $suggest_edit_url = function_exists('hw_suggestions_home_url')
            ? hw_suggestions_home_url(['hw_cat' => 'feature'])
            : home_url('/suggestions/?hw_cat=feature');
        ob_start();
        ?>
        <section class="hw-gb-helpful md-slab" data-hw-gb-helpful data-post-id="<?php echo esc_attr((string) (int) $post->ID); ?>" aria-label="<?php esc_attr_e('Guide helpfulness', 'default'); ?>">
            <div class="hw-gb-helpful__row">
                <h2 class="hw-gb-helpful__title"><?php esc_html_e('Was this helpful?', 'default'); ?></h2>
                <div class="hw-gb-helpful__btns">
                    <button type="button" class="cbtn hw-gb-helpful__btn" data-hw-gb-helpful-vote="yes" aria-pressed="false"><span><?php esc_html_e('Yes', 'default'); ?></span><em data-hw-gb-helpful-count="yes"><?php echo esc_html((string) $yes); ?></em></button>
                    <button type="button" class="cbtn hw-gb-helpful__btn" data-hw-gb-helpful-vote="no" aria-pressed="false"><span><?php esc_html_e('No', 'default'); ?></span><em data-hw-gb-helpful-count="no"><?php echo esc_html((string) $no); ?></em></button>
                </div>
            </div>
            <p class="hw-gb-helpful__status" data-hw-gb-helpful-status aria-live="polite" hidden></p>
            <div class="hw-gb-helpful__followup" data-hw-gb-helpful-followup hidden>
                <p><?php esc_html_e('Sorry this guide missed what you needed. Tell us how we can make it clearer:', 'default'); ?></p>
                <div class="hw-gb-helpful__followup-actions">
                    <a class="cbtn pri" href="<?php echo esc_url($support_url); ?>"><?php esc_html_e('Open Support', 'default'); ?></a>
                    <a class="cbtn" href="<?php echo esc_url($suggest_edit_url); ?>"><?php esc_html_e('Suggest an edit', 'default'); ?></a>
                </div>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
