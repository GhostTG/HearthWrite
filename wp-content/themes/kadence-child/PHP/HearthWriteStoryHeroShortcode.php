<?php
/**
 * Hearthwrite Story Hero Shortcode
 * Full revised version: hero, ratings, reviews, stats, update frequency, chapters, tabs.
 */

if (!defined('ABSPATH')) exit;

if (!defined('HW_HERO_VERSION')) {
    define('HW_HERO_VERSION', '1.3.0');
}

if (!function_exists('hw_story_hero_safe_icon')) {
    /**
     * Renders an icon when WPCode Icons Pack loaded `hw_icon()`; otherwise logs once and returns empty markup (no fatal).
     */
    function hw_story_hero_safe_icon($name, $class = '') {
        if (function_exists('hw_icon')) {
            return hw_icon($name, $class);
        }
        static $hw_story_hero_icon_logged = false;
        if (!$hw_story_hero_icon_logged && function_exists('error_log')) {
            error_log('[HW Story Hero] hw_icon() missing before hero render — ensure WPCode Icons Pack runs before Story Hero.');
            $hw_story_hero_icon_logged = true;
        }
        return '';
    }
}

/* ============================================================
   CHAPTER READER ASSETS (no __FILE__ / __DIR__ — safe under WPCode eval)
============================================================ */

if (!function_exists('hw_chapter_reader_normalize_rel_path')) {
    /**
     * @param string $relative_file e.g. js/HearthWriteChapterReader.js
     */
    function hw_chapter_reader_normalize_rel_path($relative_file) {
        $relative_file = ltrim(str_replace('\\', '/', (string) $relative_file), '/');

        return $relative_file;
    }
}

if (!function_exists('hw_chapter_reader_resolve_theme_asset_path')) {
    /**
     * Filesystem path to a file under active theme (child first, then parent if different).
     *
     * @param string $relative_file e.g. css/HearthWriteChapterReader.css
     */
    function hw_chapter_reader_resolve_theme_asset_path($relative_file) {
        $relative_file = hw_chapter_reader_normalize_rel_path($relative_file);
        if ($relative_file === '') {
            return '';
        }
        $rel_fs = str_replace('/', DIRECTORY_SEPARATOR, $relative_file);

        $filtered = apply_filters('hw_chapter_reader_theme_asset_path', null, $relative_file);
        if (is_string($filtered) && $filtered !== '' && file_exists($filtered)) {
            return $filtered;
        }

        $candidates = [];
        $case_variants = [$rel_fs];
        // Prefer uppercase CSS/JS (on-disk dirs) when callers pass lowercase css/js.
        if (preg_match('#^(css|js)([/\\\\])#i', $relative_file, $m)) {
            $alt = (strtolower($m[1]) === 'css' ? 'CSS' : 'JS') . substr($relative_file, strlen($m[1]));
            $alt_fs = str_replace('/', DIRECTORY_SEPARATOR, $alt);
            if ($alt_fs !== $rel_fs) {
                array_unshift($case_variants, $alt_fs);
            }
        }
        if (function_exists('get_stylesheet_directory')) {
            foreach ($case_variants as $variant) {
                $candidates[] = trailingslashit(get_stylesheet_directory()) . $variant;
            }
        }
        if (function_exists('get_template_directory') && function_exists('get_stylesheet_directory')) {
            $child = wp_normalize_path((string) get_stylesheet_directory());
            $parent = wp_normalize_path((string) get_template_directory());
            if ($child !== $parent) {
                foreach ($case_variants as $variant) {
                    $candidates[] = trailingslashit(get_template_directory()) . $variant;
                }
            }
        }
        foreach ($candidates as $path) {
            if ($path !== '' && file_exists($path)) {
                return $path;
            }
        }

        return '';
    }
}

if (!function_exists('hw_chapter_reader_resolve_js_asset')) {
    /**
     * @return array{path:string,url:string}|null
     */
    function hw_chapter_reader_resolve_js_asset() {
        $relative_candidates = [
            'JS/HearthWriteChapterReader.js',
            'js/HearthWriteChapterReader.js',
        ];

        $filtered = apply_filters('hw_chapter_reader_js_asset', null);
        if (is_array($filtered) && !empty($filtered['path']) && !empty($filtered['url'])) {
            $p = (string) $filtered['path'];
            $u = (string) $filtered['url'];
            if ($p !== '' && $u !== '' && file_exists($p)) {
                return ['path' => $p, 'url' => $u];
            }
        }

        foreach ($relative_candidates as $relative_url) {
            $relative_file = hw_chapter_reader_normalize_rel_path($relative_url);
            if (function_exists('get_stylesheet_directory') && function_exists('get_stylesheet_directory_uri')) {
                $path = trailingslashit(get_stylesheet_directory()) . str_replace('/', DIRECTORY_SEPARATOR, $relative_file);
                if (file_exists($path)) {
                    return [
                        'path' => $path,
                        'url' => trailingslashit(get_stylesheet_directory_uri()) . $relative_url,
                    ];
                }
            }
            if (function_exists('get_template_directory') && function_exists('get_template_directory_uri') && function_exists('get_stylesheet_directory')) {
                $child = wp_normalize_path((string) get_stylesheet_directory());
                $parent = wp_normalize_path((string) get_template_directory());
                if ($child !== $parent) {
                    $path = trailingslashit(get_template_directory()) . str_replace('/', DIRECTORY_SEPARATOR, $relative_file);
                    if (file_exists($path)) {
                        return [
                            'path' => $path,
                            'url' => trailingslashit(get_template_directory_uri()) . $relative_url,
                        ];
                    }
                }
            }
        }

        return null;
    }
}

/* ============================================================
   HERO HELPERS
============================================================ */

if (!function_exists('hw_hero_get_story_id')) {
function hw_hero_get_story_id($atts = []) {
    $atts = shortcode_atts(['id' => 0], $atts);
    $story_id = absint($atts['id']);

    if (!$story_id) {
        $story_id = get_the_ID();
    }

    return ($story_id && get_post_type($story_id) === 'story') ? $story_id : 0;
}
}

if (!function_exists('hw_hero_meta')) {
function hw_hero_meta($story_id, $key, $default = '') {
    $value = get_post_meta($story_id, $key, true);
    return ($value !== '' && $value !== null) ? $value : $default;
}
}

if (!function_exists('hw_hero_number')) {
function hw_hero_number($story_id, $key) {
    return number_format_i18n((int) hw_hero_meta($story_id, $key, 0));
}
}

if (!function_exists('hw_hero_ratings_public')) {
function hw_hero_ratings_public($story_id) {
    if (function_exists('hw_ratings_public_display')) {
        return hw_ratings_public_display($story_id);
    }
    return [
        'score' => (float) hw_hero_meta($story_id, 'rating_weighted', 0),
        'count' => (int) hw_hero_meta($story_id, 'rating_count', 0),
        'confidence' => 0,
        'raw' => 0,
        'subtitle' => '',
        'breakdown' => [],
        'is_low_confidence' => false,
    ];
}
}

if (!function_exists('hw_hero_rating_category_score')) {
function hw_hero_rating_category_score($story_id, $slug, $breakdown) {
    $min = defined('HW_RATINGS_CATEGORY_MIN_DISPLAY') ? (int) HW_RATINGS_CATEGORY_MIN_DISPLAY : 5;
    if (!empty($breakdown[$slug]) && (int) ($breakdown[$slug]['count'] ?? 0) >= $min) {
        $w = (float) ($breakdown[$slug]['weighted'] ?? 0);
        if ($w > 0) {
            return $w;
        }
        return (float) ($breakdown[$slug]['raw'] ?? 0);
    }
    if ($slug === 'overall') {
        $pub = hw_hero_ratings_public($story_id);
        return (float) ($pub['score'] ?? 0);
    }
    $legacy_key = 'rating_' . $slug . '_average';
    $legacy = (float) hw_hero_meta($story_id, $legacy_key, 0);
    if ($legacy > 0) {
        return $legacy;
    }
    $meta_map = [
        'story' => 'interaction_rating_story',
        'characters' => 'interaction_rating_characters',
        'worldbuilding' => 'interaction_rating_worldbuilding',
        'writing' => 'interaction_rating_writing',
        'pacing' => 'interaction_rating_pacing',
    ];
    if (isset($meta_map[$slug])) {
        $live = (float) hw_hero_review_average($story_id, $meta_map[$slug]);
        if ($live > 0) {
            return $live;
        }
    }
    return -1;
}
}

if (!function_exists('hw_hero_float')) {
function hw_hero_float($story_id, $key, $decimals = 1) {
    return number_format_i18n((float) hw_hero_meta($story_id, $key, 0), $decimals);
}
}

if (!function_exists('hw_hero_clean_score')) {
function hw_hero_clean_score($value, $decimals = 2) {
    $value = (float) $value;

    if (floor($value) == $value) {
        return (string) intval($value);
    }

    return rtrim(rtrim(number_format_i18n($value, $decimals), '0'), '.');
}
}

if (!function_exists('hw_hero_star_text')) {
function hw_hero_star_text($score) {
    $score = (float) $score;
    $filled = (int) round($score);

    $html = '<span class="hw-star-text" aria-label="' . esc_attr(hw_hero_clean_score($score)) . ' out of 5">';

    for ($i = 1; $i <= 5; $i++) {
        $html .= $i <= $filled
            ? '<span class="filled">&#9733;</span>'
            : '<span class="empty">&#9733;</span>';
    }

    $html .= '</span>';

    return $html;
}
}

if (!function_exists('hw_format_minutes_label')) {
function hw_format_minutes_label($minutes) {
    $minutes = (int) $minutes;

    if ($minutes < 60) {
        return $minutes . ' min';
    }

    $hours = floor($minutes / 60);
    $mins = $minutes % 60;

    return $mins > 0 ? $hours . ' hr ' . $mins . ' min' : $hours . ' hr';
}
}

if (!function_exists('hw_hero_get_reader_key_safe')) {
function hw_hero_get_reader_key_safe() {
    return function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
}
}

if (!function_exists('hw_hero_find_interaction_safe')) {
function hw_hero_find_interaction_safe($story_id, $type) {
    if (!function_exists('hw_find_interaction')) return 0;
    return hw_find_interaction($story_id, $type, hw_hero_get_reader_key_safe());
}
}

if (!function_exists('hw_hero_reader_status')) {
function hw_hero_reader_status($story_id) {
    $interaction_id = hw_hero_find_interaction_safe($story_id, 'reader_status');
    if (!$interaction_id) return 'none';

    $status = get_post_meta($interaction_id, 'interaction_reader_status', true);
    return $status ?: 'none';
}
}

if (!function_exists('hw_hero_status_label')) {
function hw_hero_status_label($status) {
    $labels = [
        'none' => 'Set Reader Status',
        'want_to_read' => 'Want to Read',
        'currently_reading' => 'Currently Reading',
        'on_hold' => 'On Hold',
        'dropped' => 'Dropped',
        'completed' => 'Completed',
    ];

    return $labels[$status] ?? 'Set Reader Status';
}
}

if (!function_exists('hw_hero_get_terms_list')) {
function hw_hero_get_terms_list($story_id, $taxonomy) {
    $terms = get_the_terms($story_id, $taxonomy);
    if (empty($terms) || is_wp_error($terms)) return '';

    $output = '';

    foreach ($terms as $term) {
        $output .= '<a class="hw-pill hw-pill-' . esc_attr($taxonomy) . '" href="' . esc_url(get_term_link($term)) . '">' . esc_html($term->name) . '</a>';
    }

    return $output;
}
}

if (!function_exists('hw_hero_get_chapters')) {
function hw_hero_get_chapters($story_id) {
    return new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'orderby' => 'date',
        'order' => 'ASC',
        'meta_query' => [
            [
                'key' => 'story',
                'value' => $story_id,
                'compare' => '='
            ]
        ]
    ]);
}
}

if (!function_exists('hw_hero_get_latest_chapter')) {
function hw_hero_get_latest_chapter($story_id) {
    $query = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'orderby' => 'date',
        'order' => 'DESC',
        'meta_query' => [
            [
                'key' => 'story',
                'value' => $story_id,
                'compare' => '='
            ]
        ]
    ]);

    return !empty($query->posts) ? $query->posts[0] : null;
}
}
if (!function_exists('hw_hero_get_first_chapter')) {
function hw_hero_get_first_chapter($story_id) {
    $query = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'orderby' => 'date',
        'order' => 'ASC',
        'meta_query' => [
            [
                'key' => 'story',
                'value' => $story_id,
                'compare' => '='
            ]
        ]
    ]);

    return !empty($query->posts) ? $query->posts[0] : null;
}
}

if (!function_exists('hw_hero_get_reviews')) {
function hw_hero_get_reviews($story_id) {
    return new WP_Query([
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => 10,
        'orderby' => 'date',
        'order' => 'DESC',
        'meta_query' => [
            [
                'key' => 'interaction_story',
                'value' => $story_id,
                'compare' => '='
            ],
            [
                'key' => 'interaction_type',
                'value' => 'review',
                'compare' => '='
            ]
        ]
    ]);
}
}

if (!function_exists('hw_hero_review_average')) {
function hw_hero_review_average($story_id, $meta_key) {
    $map = [
        'interaction_rating_overall' => 'rating_weighted',
        'interaction_rating_story' => 'rating_story_average',
        'interaction_rating_characters' => 'rating_characters_average',
        'interaction_rating_worldbuilding' => 'rating_worldbuilding_average',
        'interaction_rating_writing' => 'rating_writing_average',
        'interaction_rating_pacing' => 'rating_pacing_average',
    ];
    $target = isset($map[$meta_key]) ? $map[$meta_key] : '';
    if ($target === '') return 0;
    return (float) get_post_meta((int) $story_id, $target, true);
}
}

if (!function_exists('hw_hero_user_review_stats')) {
function hw_hero_user_review_stats($user_id) {
    static $cache = [];

    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return ['count' => 0, 'helpful' => 0];
    }

    if (isset($cache[$user_id])) {
        return $cache[$user_id];
    }

    $query = new WP_Query([
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => 'hw_user_id',
                'value' => $user_id,
                'compare' => '='
            ],
            [
                'key' => 'interaction_type',
                'value' => 'review',
                'compare' => '='
            ]
        ]
    ]);

    $helpful_total = 0;
    foreach ($query->posts as $uid_review_id) {
        $helpful_total += (int) get_post_meta($uid_review_id, 'hw_review_net_score', true);
    }

    $cache[$user_id] = [
        'count' => (int) $query->post_count,
        'helpful' => $helpful_total,
    ];

    return $cache[$user_id];
}
}

if (!function_exists('hw_hero_user_chapters_read_for_story')) {
function hw_hero_user_chapters_read_for_story($story_id, $user_id) {
    static $cache = [];
    $story_id = (int) $story_id;
    $user_id = (int) $user_id;
    if ($story_id <= 0 || $user_id <= 0) return 0;

    $cache_key = $story_id . ':' . $user_id;
    if (isset($cache[$cache_key])) return $cache[$cache_key];

    $progress_query = new WP_Query([
        'post_type' => 'story_interaction',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => 'interaction_story',
                'value' => $story_id,
                'compare' => '='
            ],
            [
                'key' => 'interaction_type',
                'value' => 'chapter_progress',
                'compare' => '='
            ],
            [
                'key' => 'hw_user_id',
                'value' => $user_id,
                'compare' => '='
            ]
        ]
    ]);

    if (empty($progress_query->posts)) {
        $cache[$cache_key] = 0;
        return 0;
    }

    $progress_id = (int) $progress_query->posts[0];
    $last_chapter_id = (int) get_post_meta($progress_id, 'last_read_chapter_id', true);
    if ($last_chapter_id <= 0) {
        $cache[$cache_key] = 0;
        return 0;
    }

    static $story_chapter_order_cache = [];
    if (!isset($story_chapter_order_cache[$story_id])) {
        $ordered = hw_hero_get_chapters($story_id);
        $map = [];
        $idx = 0;
        while ($ordered->have_posts()) {
            $ordered->the_post();
            $idx++;
            $map[get_the_ID()] = $idx;
        }
        wp_reset_postdata();
        $story_chapter_order_cache[$story_id] = $map;
    }

    $chapter_count = (int) ($story_chapter_order_cache[$story_id][$last_chapter_id] ?? 0);
    $cache[$cache_key] = $chapter_count;
    return $chapter_count;
}
}

if (!function_exists('hw_hero_update_frequency_days')) {
function hw_hero_update_frequency_days($story_id) {
    $status_terms = get_the_terms($story_id, 'story_status');

    if (!empty($status_terms) && !is_wp_error($status_terms)) {
        foreach ($status_terms as $term) {
            if (in_array($term->slug, ['completed', 'hiatus', 'stubbed', 'dropped'], true)) {
                return null;
            }
        }
    }

    $chapters = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'orderby' => 'date',
        'order' => 'ASC',
        'fields' => 'ids',
        'meta_query' => [
            [
                'key' => 'story',
                'value' => $story_id,
                'compare' => '='
            ]
        ]
    ]);

    if ($chapters->post_count < 2) return 0;

    $timestamps = [];

    foreach ($chapters->posts as $chapter_id) {
        $timestamps[] = get_post_time('U', true, $chapter_id);
    }

    sort($timestamps);

    $total_diff = 0;

    for ($i = 1; $i < count($timestamps); $i++) {
        $total_diff += ($timestamps[$i] - $timestamps[$i - 1]);
    }

    $avg_seconds = $total_diff / (count($timestamps) - 1);

    return round($avg_seconds / 86400, 1);
}
}

if (!function_exists('hw_hero_update_frequency_label')) {
function hw_hero_update_frequency_label($story_id, $days) {
    $status_terms = get_the_terms($story_id, 'story_status');

    if (!empty($status_terms) && !is_wp_error($status_terms)) {
        foreach ($status_terms as $term) {
            switch ($term->slug) {
                case 'completed':
                    return 'Completed';
                case 'hiatus':
                    return 'On Hiatus';
                case 'stubbed':
                    return 'Stubbed';
                case 'dropped':
                    return 'Dropped';
            }
        }
    }

    if ($days === null) return '&mdash;';
    if ($days <= 0) return 'N/A';

    if ($days < 1) return round($days * 24) . ' hrs / chapter';
    if ($days < 7) return $days . ' days / chapter';

    return round($days / 7, 1) . ' weeks / chapter';
}
}

if (!function_exists('hw_hero_review_subrating')) {
function hw_hero_review_subrating($review_id, $field, $overall = 0.0) {
    $value = get_post_meta((int) $review_id, $field, true);
    if ($value !== '' && $value !== null && is_numeric($value) && (float) $value > 0) {
        return (float) $value;
    }
    return (float) $overall;
}
}

if (!function_exists('hw_hero_reader_completed_chapters_for_story')) {
function hw_hero_reader_completed_chapters_for_story($story_id) {
    global $wpdb;
    $story_id = (int) $story_id;
    if ($story_id <= 0) return 0;
    $reader_key = function_exists('hw_tracking_reader_key')
        ? (string) hw_tracking_reader_key()
        : hw_hero_get_reader_key_safe();
    if ($reader_key === '') return 0;
    $marks_table = $wpdb->prefix . 'hw_tracking_marks';
    $type = 'hw_chapter_completed_reader_keys';
    $chapter_ids = get_posts([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'fields' => 'ids',
        'numberposts' => -1,
        'no_found_rows' => true,
        'meta_query' => [[
            'key' => 'story',
            'value' => $story_id,
            'compare' => '='
        ]]
    ]);
    if (empty($chapter_ids)) return 0;
    $chapter_ids = array_values(array_unique(array_map('absint', $chapter_ids)));
    $chapter_ids = array_filter($chapter_ids);
    if (empty($chapter_ids)) return 0;
    $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
    $params = array_merge(
        $chapter_ids,
        [sanitize_text_field($reader_key), $type]
    );
    $sql = "SELECT COUNT(DISTINCT chapter_id) FROM {$marks_table} WHERE chapter_id IN ({$placeholders}) AND reader_key = %s AND mark_type = %s";
    $count = $wpdb->get_var($wpdb->prepare($sql, $params));
    if ($count !== null) return (int) $count;

    $progress_id = hw_hero_find_interaction_safe($story_id, 'chapter_progress');
    if (!$progress_id) return 0;
    $completed = get_post_meta($progress_id, 'completed_chapters', true);
    if (!is_array($completed)) return 0;
    $completed = array_values(array_unique(array_map('absint', $completed)));
    return count(array_filter($completed));
}
}

if (!function_exists('hw_chapter_word_count')) {
function hw_chapter_word_count($chapter_id, $content = null) {
    $chapter_id = (int) $chapter_id;
    if ($chapter_id <= 0) {
        return 0;
    }
    $cached = get_post_meta($chapter_id, 'hw_chapter_word_count', true);
    if ($cached !== '' && $cached !== false && is_numeric($cached) && (int) $cached >= 0) {
        return (int) $cached;
    }
    if ($content === null) {
        $content = (string) get_post_field('post_content', $chapter_id);
    }
    $n = str_word_count(wp_strip_all_tags((string) $content));
    update_post_meta($chapter_id, 'hw_chapter_word_count', $n);
    return $n;
}
}

if (!function_exists('hw_story_query_published_chapter_ids')) {
function hw_story_query_published_chapter_ids($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return [];
    }
    $story_match = '"' . (string) $story_id . '"';
    // Do not set meta_key=chapter_number on the query — WP treats that as required
    // and excludes chapters that have story linked but no chapter_number yet.
    $q = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'orderby' => 'date',
        'order' => 'ASC',
        'meta_query' => [
            'relation' => 'OR',
            [
                'key' => 'story',
                'value' => $story_id,
                'compare' => '=',
            ],
            [
                'key' => 'story',
                'value' => (string) $story_id,
                'compare' => '=',
            ],
            [
                'key' => 'story',
                'value' => $story_match,
                'compare' => 'LIKE',
            ],
        ],
    ]);
    $ids = array_values(array_filter(array_map('absint', $q->posts ?: [])));
    if (empty($ids)) {
        $q2 = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'post_parent' => $story_id,
            'orderby' => 'menu_order date',
            'order' => 'ASC',
        ]);
        $ids = array_values(array_filter(array_map('absint', $q2->posts ?: [])));
    }
    if (count($ids) > 1) {
        usort($ids, static function ($a, $b) {
            $na = get_post_meta($a, 'chapter_number', true);
            $nb = get_post_meta($b, 'chapter_number', true);
            $ha = ($na !== '' && $na !== null && is_numeric($na));
            $hb = ($nb !== '' && $nb !== null && is_numeric($nb));
            if ($ha && $hb) {
                $cmp = (int) $na <=> (int) $nb;
                if ($cmp !== 0) {
                    return $cmp;
                }
            } elseif ($ha !== $hb) {
                return $ha ? -1 : 1;
            }
            $da = (int) get_post_time('U', true, $a);
            $db = (int) get_post_time('U', true, $b);
            if ($da !== $db) {
                return $da <=> $db;
            }
            return $a <=> $b;
        });
    }
    return $ids;
}
}

if (!function_exists('hw_story_refresh_chapter_catalog')) {
function hw_story_refresh_chapter_catalog($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
        return ['ids' => [], 'count' => 0, 'word_total' => 0, 'latest_id' => 0, 'first_id' => 0];
    }
    $ids = hw_story_query_published_chapter_ids($story_id);
    $total = 0;
    $latest_id = 0;
    $latest_ts = 0;
    foreach ($ids as $chapter_id) {
        $total += hw_chapter_word_count((int) $chapter_id);
        $ts = (int) get_post_time('U', true, $chapter_id);
        if ($ts >= $latest_ts) {
            $latest_ts = $ts;
            $latest_id = (int) $chapter_id;
        }
    }
    $first_id = !empty($ids) ? (int) $ids[0] : 0;
    update_post_meta($story_id, 'hw_story_chapter_ids', $ids);
    update_post_meta($story_id, 'hw_story_published_chapter_count', count($ids));
    update_post_meta($story_id, 'hw_story_word_count_cached', (int) $total);
    update_post_meta($story_id, 'hw_latest_chapter_id', (int) $latest_id);
    update_post_meta($story_id, 'hw_first_chapter_id', (int) $first_id);
    return [
        'ids' => $ids,
        'count' => count($ids),
        'word_total' => (int) $total,
        'latest_id' => (int) $latest_id,
        'first_id' => (int) $first_id,
    ];
}
}

if (!function_exists('hw_story_get_published_chapter_ids')) {
function hw_story_get_published_chapter_ids($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0) {
        return [];
    }
    $raw = get_post_meta($story_id, 'hw_story_chapter_ids', true);
    $ids = [];
    if (is_array($raw)) {
        $ids = array_values(array_filter(array_map('absint', $raw)));
    } elseif (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $ids = array_values(array_filter(array_map('absint', $decoded)));
        }
    }
    if (!empty($ids)) {
        return $ids;
    }
    $catalog = hw_story_refresh_chapter_catalog($story_id);
    return isset($catalog['ids']) && is_array($catalog['ids']) ? $catalog['ids'] : [];
}
}

if (!function_exists('hw_story_recalculate_cached_word_count')) {
function hw_story_recalculate_cached_word_count($story_id) {
    $catalog = hw_story_refresh_chapter_catalog($story_id);
    return (int) ($catalog['word_total'] ?? 0);
}
}

if (!function_exists('hw_story_update_cached_word_count_on_chapter_save')) {
function hw_story_update_cached_word_count_on_chapter_save($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (get_post_type($post_id) !== 'chapter') return;
    $content = (string) get_post_field('post_content', (int) $post_id);
    update_post_meta((int) $post_id, 'hw_chapter_word_count', str_word_count(wp_strip_all_tags($content)));
    $story_id = (int) get_post_meta((int) $post_id, 'story', true);
    if ($story_id > 0) hw_story_refresh_chapter_catalog($story_id);
}
add_action('save_post_chapter', 'hw_story_update_cached_word_count_on_chapter_save', 30);
}

if (!function_exists('hw_story_refresh_chapter_catalog_on_status')) {
function hw_story_refresh_chapter_catalog_on_status($new_status, $old_status, $post) {
    if (!$post instanceof WP_Post || $post->post_type !== 'chapter') {
        return;
    }
    if ($new_status === $old_status) {
        return;
    }
    $story_id = (int) get_post_meta((int) $post->ID, 'story', true);
    if ($story_id > 0 && function_exists('hw_story_refresh_chapter_catalog')) {
        hw_story_refresh_chapter_catalog($story_id);
    }
}
add_action('transition_post_status', 'hw_story_refresh_chapter_catalog_on_status', 30, 3);
}

if (!function_exists('hw_hero_build_achievements')) {
function hw_hero_build_achievements($story_id) {
    $bench = get_transient('hw_discovery_benchmarks');
    $bench = is_array($bench) ? $bench : [];
    $badges = [];
    $add = function($title, $subtitle) use (&$badges) { $badges[] = ['title' => $title, 'subtitle' => $subtitle]; };

    $hidden = (float) hw_hero_meta($story_id, 'hw_hidden_gem_score', 0);
    $momentum = (float) hw_hero_meta($story_id, 'hw_momentum_score', 0);
    $binge = (float) hw_hero_meta($story_id, 'hw_bingeability_score', 0);
    $unique = (int) hw_hero_meta($story_id, 'hw_story_unique_reader_count', 0);
    $follow_conv = (float) hw_hero_meta($story_id, 'hw_follow_conversion_rate', 0);
    $completion = (float) hw_hero_meta($story_id, 'hw_story_completion_rate', 0);
    $ret3 = (float) hw_hero_meta($story_id, 'hw_retention_chapter_3_rate', 0);
    $ret5 = (float) hw_hero_meta($story_id, 'hw_retention_chapter_5_rate', 0);
    $rating_pub = hw_hero_ratings_public($story_id);
    $rating = (float) ($rating_pub['score'] ?? hw_hero_meta($story_id, 'rating_weighted', 0));
    $rating_count = (int) ($rating_pub['count'] ?? hw_hero_meta($story_id, 'rating_count', 0));
    $rating_confidence = (float) ($rating_pub['confidence'] ?? 0);
    $recommend = (float) hw_hero_meta($story_id, 'recommend_percent', 0);
    $return7 = (float) hw_hero_meta($story_id, 'hw_return_7d_rate', 0);
    $bounce = (float) hw_hero_meta($story_id, 'hw_story_bounce_rate', 0);
    $recent_unique = (int) hw_hero_meta($story_id, 'hw_recent_unique_reader_count_7d', 0);

    if ($hidden > 0 && $hidden >= 70) $add('Hidden Gem', 'Top-tier hidden gem score');
    if ($momentum > 0 && $momentum >= 70) $add('Rising Flame', 'Strong momentum score');
    if ($binge > 0 && $binge >= 80) $add('Binge Worthy', 'Exceptional bingeability');

    if (!empty($bench['unique_readers_p50']) && $unique >= (float) $bench['unique_readers_p50']) {
        $add('Reader Magnet', 'Above-median unique readers');
    } elseif (!empty($bench['unique_readers_p75']) && $unique >= (float) $bench['unique_readers_p75']) {
        $add('Reader Magnet', 'High unique reader reach');
    }

    if (!empty($bench['follow_conversion_p75']) && $follow_conv >= (float) $bench['follow_conversion_p75']) {
        $add('Loyal Following', 'Strong follow conversion');
    }
    if ($completion >= 0.5) $add('Page Turner', 'High completion ratio');
    if (max($ret3, $ret5) >= 0.45) $add('Strong Retention', 'Readers keep returning across chapters');
    if ($rating_count >= 10 && $rating >= 4.2 && ($rating_confidence <= 0 || $rating_confidence >= 0.45)) {
        $add('Crowd Favorite', 'High rating with confidence');
    }

    if (!empty($bench['recommend_percent_p75']) && $recommend >= (float) $bench['recommend_percent_p75']) {
        $add('Highly Recommended', 'Readers strongly recommend this story');
    }
    if ($return7 >= 0.2) $add('Returning Readers', 'Healthy 7-day return rate');

    if (!empty($bench['bounce_rate_p50']) && $bounce > 0 && $bounce < (float) $bench['bounce_rate_p50']) {
        $add('Low Bounce', 'Below-median bounce rate');
    }

    if (!empty($bench['recent_readers_p75']) && $recent_unique >= (float) $bench['recent_readers_p75']) {
        $add('Fresh Momentum', 'Recent reader growth above 75th Percentile');
    }

    return $badges;
}
}

/* ============================================================
   SHORTCODE START
============================================================ */

if (!function_exists('hw_story_hero_shortcode')) {
function hw_story_hero_shortcode($atts = []) {
    $story_id = hw_hero_get_story_id($atts);

    if (!$story_id) {
        return '<div class="hw-error">Hearthwrite story hero could not load. This shortcode must be used on a Story post.</div>';
    }

    $title = get_the_title($story_id);
    $published_year = get_the_date('Y', $story_id);

    $author_id = (int) get_post_field('post_author', $story_id);
    $author_name = get_the_author_meta('display_name', $author_id);
    $author_url = function_exists('hw_profile_url_for_user')
        ? hw_profile_url_for_user((int) $author_id)
        : get_author_posts_url($author_id);

    $excerpt = has_excerpt($story_id)
        ? get_the_excerpt($story_id)
        : wp_trim_words(wp_strip_all_tags(get_post_field('post_content', $story_id)), 55);
    $summary_full = trim(wp_strip_all_tags($excerpt));
    $summary_is_long = mb_strlen($summary_full) > 160;

    $cover_url = get_the_post_thumbnail_url($story_id, 'large');
    if (!$cover_url) {
        $cover_url = 'https://via.placeholder.com/520x780?text=Hearthwrite';
    }

    $latest_chapter = hw_hero_get_latest_chapter($story_id);
    $first_chapter = hw_hero_get_first_chapter($story_id);

    if (function_exists('hw_get_continue_reading_url')) {
        $read_url = hw_get_continue_reading_url($story_id);
    } else {
        $read_url = $latest_chapter ? get_permalink($latest_chapter) : ($first_chapter ? get_permalink($first_chapter) : '#');
    }
    $last_read_chapter_id = function_exists('hw_get_last_read_chapter_id')
        ? (int) hw_get_last_read_chapter_id($story_id)
        : 0;

    $chapters = hw_hero_get_chapters($story_id);
    $chapter_count = (int) $chapters->found_posts;

    $is_following = function_exists('hw_reader_follows_story')
        ? hw_reader_follows_story($story_id)
        : (hw_hero_find_interaction_safe($story_id, 'follow') || hw_hero_find_interaction_safe($story_id, 'favorite'));
    $reader_status = hw_hero_reader_status($story_id);

    $hw_rating_public = hw_hero_ratings_public($story_id);
    $rating_weighted = (float) ($hw_rating_public['score'] ?? hw_hero_meta($story_id, 'rating_weighted', 0));
    $rating_count = (int) ($hw_rating_public['count'] ?? hw_hero_meta($story_id, 'rating_count', 0));
    $rating_subtitle = (string) ($hw_rating_public['subtitle'] ?? '');
    $rating_breakdown = is_array($hw_rating_public['breakdown'] ?? null) ? $hw_rating_public['breakdown'] : [];
    $recommend_percent = (float) hw_hero_meta($story_id, 'recommend_percent', 0);

    $follow_count = function_exists('hw_story_public_follow_count')
        ? (int) hw_story_public_follow_count($story_id)
        : hw_hero_number($story_id, 'follow_count');
    $total_views = hw_hero_number($story_id, 'total_views');
    $unique_views = hw_hero_number($story_id, 'unique_views');

    $genre_terms = hw_hero_get_terms_list($story_id, 'genre');
    $tag_terms = hw_hero_get_terms_list($story_id, 'story_tag');

    $status_names = [];
    $status_objects = get_the_terms($story_id, 'story_status');

    if (!empty($status_objects) && !is_wp_error($status_objects)) {
        foreach ($status_objects as $status_object) {
            $status_names[] = $status_object->name;
        }
    }

    $story_status_label = !empty($status_names) ? implode(', ', $status_names) : '';

    $completed_for_progress = hw_hero_reader_completed_chapters_for_story($story_id);
    $progress_percent = $chapter_count > 0 ? (int) round(($completed_for_progress / $chapter_count) * 100) : 0;
    $progress_percent = max(0, min(100, $progress_percent));
    if (function_exists('hw_tracking_debug_log')) {
        hw_tracking_debug_log(sprintf(
            '[HW hero progress] story_id=%d reader_completed=%d total_chapters=%d progress_percent=%d',
            (int) $story_id,
            (int) $completed_for_progress,
            (int) $chapter_count,
            (int) $progress_percent
        ));
    }

    $story_words_for_time = (int) get_post_meta($story_id, 'hw_story_word_count_cached', true);
    if ($story_words_for_time <= 0) {
        $story_words_for_time = hw_story_recalculate_cached_word_count($story_id);
    }
    $estimated_minutes = max(1, ceil($story_words_for_time / 225));
    $minutes_left = max(0, ceil($estimated_minutes * (100 - $progress_percent) / 100));
    $achievement_badges = hw_hero_build_achievements($story_id);

    $update_frequency = hw_hero_update_frequency_days($story_id);
    $update_frequency_label = hw_hero_update_frequency_label($story_id, $update_frequency);

    ob_start();
?>
<section
    class="hw-story-page"
    data-story-id="<?php echo esc_attr($story_id); ?>"
    data-hw-story-root
>
    <div class="hw-hero" style="--hw-cover-image:url('<?php echo esc_url($cover_url); ?>');">
        <div class="hw-hero-bg"></div>
        <div class="hw-hero-overlay"></div>

        <div class="hw-hero-inner">

            <aside class="hw-cover-column">

                <button
                    type="button"
                    class="hw-cover-wrap hw-cover-zoom-trigger"
                    data-hw-action="open-cover-modal"
                >
                    <img
                        class="hw-cover"
                        src="<?php echo esc_url($cover_url); ?>"
                        alt="<?php echo esc_attr($title); ?> cover"
                    >
                </button>

                <div class="hw-cover-metrics">

                    <span title="Total Views">
                        <?php echo hw_story_hero_safe_icon('eye'); ?>
                        <?php echo esc_html($total_views); ?>
                    </span>

                    <span title="Followers">
                        <?php echo hw_story_hero_safe_icon('follow'); ?>
                        <?php echo esc_html($follow_count); ?>
                    </span>

                    <span title="Reviews">
                        <?php echo hw_story_hero_safe_icon('comment'); ?>
                        <?php echo esc_html($rating_count); ?>
                    </span>

                </div>

            </aside>

            <div class="hw-hero-content">

                <div class="hw-kicker">Hearthwrite Story</div>

                <div class="hw-title-row">
                    <h1 class="hw-story-title">
                        <?php echo esc_html($title); ?>
                    </h1>

                    <div class="hw-title-meta">
                        <span class="hw-story-year">
                            <?php echo esc_html($published_year); ?>
                        </span>

                        <?php if ($story_status_label): ?>
                            <span class="hw-story-status-pill">
                                <?php echo esc_html($story_status_label); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="hw-story-author">
                    by
                    <a href="<?php echo esc_url($author_url); ?>">
                        <?php echo esc_html($author_name); ?>
                    </a>
                </div>

                <div class="hw-tax-row">
                    <?php echo $genre_terms; ?>
                </div>

                <div class="hw-story-summary-wrap">
                    <?php if ($summary_full !== '') : ?>
                        <p class="hw-story-summary<?php echo $summary_is_long ? ' hw-story-summary--clamped' : ''; ?>">
                            <?php echo esc_html($summary_full); ?>
                        </p>

                        <?php if ($summary_is_long) : ?>
                            <button
                                type="button"
                                class="hw-story-summary-more"
                                data-hw-action="open-description-modal"
                            >
                                <?php esc_html_e('Read full description', 'default'); ?>
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="hw-action-row">

                    <a
                        class="hw-primary-btn"
                        href="<?php echo esc_url($read_url); ?>"
                    >
                        Continue Reading
                    </a>

                    <button
                        class="hw-action-btn <?php echo $is_following ? 'is-active' : ''; ?>"
                        type="button"
                        data-hw-action="toggle-interaction"
                        data-type="follow"
                    >
                        <span class="hw-action-icon">
                            <?php echo hw_story_hero_safe_icon('follow'); ?>
                        </span>

                        <span class="hw-action-label">
                            <?php echo $is_following ? 'Following' : 'Follow'; ?>
                        </span>
                    </button>

                    <?php
                    $hw_support_html = function_exists('hw_story_support_link_html')
                        ? hw_story_support_link_html((int) $story_id, 'hw-action-btn hw-support-link')
                        : '';
                    if ($hw_support_html !== '') {
                        echo $hw_support_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                    }
                    ?>

                    <details class="hw-trust-report hw-trust-report--action" data-hw-trust-report>
                        <summary class="hw-action-btn"><?php esc_html_e('Report', 'default'); ?></summary>
                        <form data-hw-trust-report-form data-story-id="<?php echo esc_attr((string) $story_id); ?>">
                            <label>
                                <span><?php esc_html_e('Evidence URL', 'default'); ?></span>
                                <input type="url" name="evidence_url" required placeholder="https://" />
                            </label>
                            <label>
                                <span><?php esc_html_e('Notes (optional)', 'default'); ?></span>
                                <textarea name="notes" rows="3" maxlength="2000"></textarea>
                            </label>
                            <button type="submit" class="hw-action-btn"><?php esc_html_e('Submit report', 'default'); ?></button>
                            <p data-hw-trust-report-msg hidden></p>
                        </form>
                    </details>

                    <div class="hw-list-dropdown" data-hw-custom-lists>

                        <button
                            class="hw-action-btn"
                            type="button"
                            data-hw-action="toggle-custom-list-menu"
                        >
                            <span class="hw-action-icon">
                                <?php echo hw_story_hero_safe_icon('add-to-list'); ?>
                            </span>

                            <span class="hw-action-label">
                                Add to List
                            </span>
                        </button>

                        <div class="hw-list-menu" data-hw-custom-list-menu>

                            <div
                                class="hw-list-menu-inner"
                                data-hw-custom-list-items
                            >
                                <p class="hw-list-empty">Loading lists...</p>
                            </div>

                            <div class="hw-create-list-row">

                                <input
                                    type="text"
                                    placeholder="New list name"
                                    data-hw-new-list-name
                                >

                                <button
                                    type="button"
                                    data-hw-action="create-custom-list"
                                >
                                    Create
                                </button>

                            </div>

                        </div>

                    </div>

                    <div class="hw-reader-status" data-hw-reader-status>

                        <button
                            class="hw-status-btn"
                            type="button"
                            data-hw-action="toggle-status-menu"
                        >
                            <span data-hw-status-label>
                                <?php echo esc_html(hw_hero_status_label($reader_status)); ?>
                            </span>

                            <span class="hw-status-arrow">&#x2304;</span>
                        </button>

                        <div class="hw-status-menu">

                            <button type="button" data-hw-action="set-reader-status" data-status="want_to_read">
                                Want to Read
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="currently_reading">
                                Currently Reading
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="on_hold">
                                On Hold
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="dropped">
                                Dropped
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="completed">
                                Completed
                            </button>

                            <button type="button" data-hw-action="set-reader-status" data-status="none">
                                Clear Status
                            </button>

                        </div>

                    </div>

                </div>

            </div>

            <aside class="hw-hero-side">

                <?php
                $bar_rows = [
                    'Overall' => hw_hero_rating_category_score($story_id, 'overall', $rating_breakdown),
                    'Story' => hw_hero_rating_category_score($story_id, 'story', $rating_breakdown),
                    'Characters' => hw_hero_rating_category_score($story_id, 'characters', $rating_breakdown),
                    'Worldbuilding' => hw_hero_rating_category_score($story_id, 'worldbuilding', $rating_breakdown),
                    'Writing' => hw_hero_rating_category_score($story_id, 'writing', $rating_breakdown),
                    'Pacing' => hw_hero_rating_category_score($story_id, 'pacing', $rating_breakdown),
                ];
                $any_bar_score = false;
                foreach ($bar_rows as $score_check) {
                    if ((float) $score_check > 0) {
                        $any_bar_score = true;
                        break;
                    }
                }
                ?>

                <div class="hw-side-card hw-side-card--hero-rating">

                    <div class="hw-side-rating-stack">
                        <strong class="hw-side-rating-score">
                            <?php echo esc_html(hw_hero_clean_score($rating_weighted)); ?>
                        </strong>

                        <div class="hw-side-rating-stars">
                            <?php echo hw_hero_star_text($rating_weighted); ?>
                        </div>

                        <span class="hw-rating-review-count<?php echo !empty($hw_rating_public['is_low_confidence']) ? ' is-low-confidence' : ''; ?>">
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %s: formatted rating count */
                                    _n('%s rating', '%s ratings', $rating_count, 'default'),
                                    number_format_i18n($rating_count)
                                )
                            );
                            ?>
                        </span>
                    </div>

                    <div class="hw-side-card-divider" aria-hidden="true"></div>

                    <div class="hw-side-recommend-stack">
                        <strong class="hw-side-recommend-pct">
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %s: recommend percentage */
                                    __('%s%% recommend', 'default'),
                                    hw_hero_clean_score($recommend_percent, 1)
                                )
                            );
                            ?>
                        </strong>

                        <p class="hw-side-recommend-copy">
                            <?php esc_html_e('Readers who finished would suggest it', 'default'); ?>
                        </p>
                    </div>

                    <button
                        type="button"
                        class="hw-side-card-footnote"
                        data-hw-action="open-rating-modal"
                    >
                        <?php esc_html_e('View full breakdown', 'default'); ?>
                    </button>

                </div>

            </aside>

        </div>
    </div>

    <div class="hw-hero-progress">
        <div class="hw-hero-progress-head">
            <span>Reader Completion</span>
            <strong><?php echo esc_html($progress_percent); ?>%</strong>
        </div>

        <div class="hw-hero-progress-track">
            <span class="hw-hero-progress-fill" style="width: <?php echo esc_attr($progress_percent); ?>%;"></span>
        </div>

        <div class="hw-hero-progress-meta">
            <span>
                <?php echo hw_story_hero_safe_icon('clock'); ?>
                Estimated total: <?php echo esc_html(hw_format_minutes_label($estimated_minutes)); ?>
            </span>

            <span>
                <?php echo hw_story_hero_safe_icon('history'); ?>
                Time left: <?php echo esc_html(hw_format_minutes_label($minutes_left)); ?>
            </span>
        </div>
    </div>

    <div class="hw-cover-modal" data-hw-cover-modal aria-hidden="true">
        <div class="hw-cover-modal-backdrop" data-hw-action="close-cover-modal"></div>

        <div class="hw-cover-modal-panel">
            <button type="button" class="hw-cover-modal-close" data-hw-action="close-cover-modal">
                <?php echo hw_story_hero_safe_icon('close'); ?>
            </button>

            <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($title); ?> cover enlarged">
        </div>
    </div>

    <?php if ($summary_is_long) : ?>
    <div class="hw-review-modal" data-hw-description-modal aria-hidden="true">
        <div class="hw-review-modal-backdrop" data-hw-action="close-description-modal"></div>

        <div class="hw-review-modal-panel hw-story-detail-modal-panel">
            <div class="hw-review-modal-head">
                <h2><?php esc_html_e('About this story', 'default'); ?></h2>

                <button type="button" data-hw-action="close-description-modal" aria-label="<?php esc_attr_e('Close', 'default'); ?>">
                    <?php echo hw_story_hero_safe_icon('close'); ?>
                </button>
            </div>

            <div class="hw-story-detail-modal-body">
                <p><?php echo esc_html($summary_full); ?></p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="hw-review-modal" data-hw-rating-modal aria-hidden="true">
        <div class="hw-review-modal-backdrop" data-hw-action="close-rating-modal"></div>

        <div class="hw-review-modal-panel hw-story-detail-modal-panel">
            <div class="hw-review-modal-head">
                <h2><?php esc_html_e('Rating breakdown', 'default'); ?></h2>

                <button type="button" data-hw-action="close-rating-modal" aria-label="<?php esc_attr_e('Close', 'default'); ?>">
                    <?php echo hw_story_hero_safe_icon('close'); ?>
                </button>
            </div>

            <div class="hw-story-detail-modal-body">
                <div class="hw-rating-modal-summary">
                    <strong><?php echo esc_html(hw_hero_clean_score($rating_weighted)); ?></strong>
                    <?php echo hw_hero_star_text($rating_weighted); ?>
                    <span class="hw-rating-review-count<?php echo !empty($hw_rating_public['is_low_confidence']) ? ' is-low-confidence' : ''; ?>">
                        <?php
                        if ($rating_subtitle !== '') {
                            echo esc_html($rating_subtitle);
                        } else {
                            echo esc_html(
                                sprintf(
                                    _n('Based on %d rating', 'Based on %d ratings', $rating_count, 'default'),
                                    $rating_count
                                )
                            );
                        }
                        ?>
                    </span>
                </div>

                <div class="hw-rating-bars">
                    <?php if (!$any_bar_score) : ?>
                        <p class="hw-rating-bars__empty"><?php esc_html_e('Not enough ratings yet', 'default'); ?></p>
                    <?php endif; ?>

                    <?php
                    foreach ($bar_rows as $label => $score) :
                        $score = (float) $score;
                        $has_score = $score > 0;
                        $display_score = $has_score ? $score : 0;
                        $percent = max(0, min(100, ($display_score / 5) * 100));
                        ?>

                        <div class="hw-rating-bar-row<?php echo $has_score ? '' : ' is-muted'; ?>">
                            <span><?php echo esc_html($label); ?></span>

                            <div class="hw-rating-bar">
                                <i style="width: <?php echo esc_attr($percent); ?>%;"></i>
                            </div>

                            <strong>
                                <?php
                                if ($has_score) {
                                    echo esc_html(hw_hero_clean_score($display_score));
                                } else {
                                    echo '—';
                                }
                                ?>
                            </strong>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="hw-recommend-meter">
                    <div class="hw-recommend-head">
                        <span>
                            <?php echo hw_story_hero_safe_icon('thumbs-up'); ?>
                            Recommended
                        </span>

                        <strong>
                            <?php echo esc_html(hw_hero_clean_score($recommend_percent, 1)); ?>%
                        </strong>
                    </div>

                    <div class="hw-recommend-bar">
                        <i style="width: <?php echo esc_attr($recommend_percent); ?>%;"></i>
                    </div>

                    <small>
                        <?php echo esc_html(hw_hero_number($story_id, 'recommend_count')); ?>
                        recommend /
                        <?php echo esc_html(hw_hero_number($story_id, 'not_recommend_count')); ?>
                        do not
                    </small>
                </div>
            </div>
        </div>
    </div>

    <!-- TABS -->
    <nav class="hw-tabs" data-hw-tabs>

        <button class="is-active" type="button" data-tab="overview">
            About
        </button>

        <button type="button" data-tab="stats">
            Stats
        </button>

        <button type="button" data-tab="chapters">
            Chapters
        </button>

        <button type="button" data-tab="reviews">
            Reviews
        </button>

        <button type="button" data-tab="art">
            Art
        </button>

        <button type="button" data-tab="community">
            Community
        </button>

    </nav>

    <div class="hw-tab-panels">

        <!-- ABOUT -->
        <section class="hw-tab-panel is-active" data-panel="overview">

            <div class="hw-overview-grid">

                <div class="hw-card hw-synopsis-card">

                    <h2>Author Notes</h2>

                    <div class="hw-content">
                        <?php
                        echo wpautop(
                            wp_kses_post(
                                get_post_field('post_content', $story_id)
                            )
                        );
                        ?>
                    </div>

                    <div class="hw-about-stats">

                        <div>
                            <?php echo hw_story_hero_safe_icon('book'); ?>
                            <strong><?php echo esc_html($chapter_count); ?></strong>
                            <span>Chapters</span>
                        </div>

                        <div>
                            <?php echo hw_story_hero_safe_icon('document'); ?>
                            <strong><?php echo esc_html(number_format_i18n($story_words_for_time)); ?></strong>
                            <span>Words</span>
                        </div>

                        <div>
                            <?php echo hw_story_hero_safe_icon('chart'); ?>
                            <strong>
                                <?php
                                echo esc_html(
                                    $chapter_count > 0
                                    ? number_format_i18n(round($story_words_for_time / $chapter_count))
                                    : 0
                                );
                                ?>
                            </strong>
                            <span>Avg. Words/Ch.</span>
                        </div>

                        <div>
                            <?php echo hw_story_hero_safe_icon('calendar'); ?>
                            <strong><?php echo esc_html(get_the_modified_date('M j', $story_id)); ?></strong>
                            <span>Updated</span>
                        </div>

                    </div>

                    <?php
                    $top_fans = new WP_Query([
                        'post_type' => 'story_interaction',
                        'post_status' => 'publish',
                        'posts_per_page' => 3,
                        'meta_key' => 'fan_strength_score',
                        'orderby' => 'meta_value_num',
                        'order' => 'DESC',
                        'meta_query' => [
                            [
                                'key' => 'interaction_story',
                                'value' => $story_id,
                                'compare' => '='
                            ]
                        ]
                    ]);
                    ?>

                    <?php if ($top_fans->have_posts()): ?>
                        <div class="hw-top-fans-row">
                            <h3>Top Fans</h3>

                            <div class="hw-top-fans-grid">
                                <?php while ($top_fans->have_posts()): $top_fans->the_post(); ?>
                                    <?php
                                    $fan_interaction_id = get_the_ID();
                                    $fan_user_id = (int) get_post_meta($fan_interaction_id, 'hw_user_id', true);
                                    $fan_score = get_post_meta($fan_interaction_id, 'fan_strength_score', true);

                                    $fan_name = $fan_user_id ? get_the_author_meta('display_name', $fan_user_id) : 'Hearthwrite Reader';
                                    $fan_avatar = $fan_user_id ? get_avatar_url($fan_user_id, ['size' => 80]) : '';
                                    ?>

                                    <div class="hw-top-fan-card">
                                        <?php if ($fan_avatar): ?>
                                            <img src="<?php echo esc_url($fan_avatar); ?>" alt="<?php echo esc_attr($fan_name); ?>">
                                        <?php else: ?>
                                            <span class="hw-top-fan-fallback"><?php echo hw_story_hero_safe_icon('top-fans'); ?></span>
                                        <?php endif; ?>

                                        <div>
                                            <strong><?php echo esc_html($fan_name); ?></strong>
                                            <small><?php echo esc_html(hw_hero_clean_score($fan_score, 1)); ?> fan strength</small>
                                        </div>
                                    </div>

                                <?php endwhile; wp_reset_postdata(); ?>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>

                <div class="hw-about-side-stack">

                    <div class="hw-card hw-about-achievements">
                        <h2>Achievements</h2>

                        <div class="hw-achievement-slim-list">
                            <?php if (!empty($achievement_badges)): ?>
                                <?php foreach ($achievement_badges as $badge): ?>
                                    <div class="hw-achievement-slim-row">
                                        <span><?php echo hw_story_hero_safe_icon('chart'); ?></span>
                                        <strong><?php echo esc_html($badge['title']); ?></strong>
                                        <em><?php echo esc_html($badge['subtitle']); ?></em>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="hw-empty">No benchmark-backed achievements yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="hw-card hw-tropes-card">

                        <h2>Tags</h2>

                        <?php if ($tag_terms): ?>
                            <div class="hw-tag-row">
                                <?php echo $tag_terms; ?>
                            </div>
                        <?php else: ?>
                            <p class="hw-empty">No tags yet.</p>
                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </section>
		
		        <!-- STATS -->
        <section class="hw-tab-panel" data-panel="stats">

            <div class="hw-stats-layout">

                <div class="hw-stats-main">

                    <div class="hw-stat-card">
                        <span class="hw-stat-icon">
                            <?php echo hw_story_hero_safe_icon('eye'); ?>
                        </span>
                        <span class="hw-stat-label">Views</span>
                        <strong><?php echo esc_html($total_views); ?></strong>
                        <small>Total Reads</small>
                    </div>

                    <div class="hw-stat-card">
                        <span class="hw-stat-icon">
                            <?php echo hw_story_hero_safe_icon('follow'); ?>
                        </span>
                        <span class="hw-stat-label">Followers</span>
                        <strong><?php echo esc_html($follow_count); ?></strong>
                        <small>Tracking Story</small>
                    </div>

                    <div class="hw-stat-card">
                        <span class="hw-stat-icon">
                            <?php echo hw_story_hero_safe_icon('clock'); ?>
                        </span>
                        <span class="hw-stat-label">Update Frequency</span>
                        <strong>
                            <?php echo $update_frequency !== null && $update_frequency > 0 ? esc_html($update_frequency) : '&mdash;'; ?>
                        </strong>
                        <small><?php echo esc_html($update_frequency_label); ?></small>
                    </div>

                    <div class="hw-fan-metrics">

                        <h3>Fan Metrics</h3>

                        <div class="hw-fan-grid">

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('fan-strength'); ?>
                                </span>
                                <strong>Fan Strength</strong>
                                <span><?php echo esc_html(hw_hero_float($story_id, 'hw_fan_strength_score', 1)); ?></span>
                                <small>Avg: <?php echo esc_html(hw_hero_float($story_id, 'hw_avg_fan_strength', 1)); ?></small>
                            </div>

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('heart'); ?>
                                </span>
                                <strong>Fan Loyalty</strong>
                                <span><?php echo esc_html(hw_hero_float($story_id, 'hw_fan_loyalty_score', 1)); ?></span>
                                <small>Avg: <?php echo esc_html(hw_hero_float($story_id, 'hw_avg_fan_loyalty', 1)); ?></small>
                            </div>

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('top-fans'); ?>
                                </span>
                                <strong>Fan Counter</strong>
                                <span><?php echo esc_html(hw_hero_number($story_id, 'hw_fan_counter')); ?></span>
                                <small>Total active fans</small>
                            </div>

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('comment'); ?>
                                </span>
                                <strong>Community Activity</strong>
                                <span><?php echo esc_html(hw_hero_float($story_id, 'hw_community_activity_score', 1)); ?></span>
                                <small>Comments, reviews, and engagement</small>
                            </div>

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('diamond'); ?>
                                </span>
                                <strong>Hidden Gem Score</strong>
                                <span><?php echo esc_html(hw_hero_float($story_id, 'hw_hidden_gem_score', 1)); ?></span>
                                <small>Quality vs visibility</small>
                            </div>

                            <div>
                                <span class="hw-stat-icon">
                                    <?php echo hw_story_hero_safe_icon('fire'); ?>
                                </span>
                                <strong>Bingeability</strong>
                                <span><?php echo esc_html(hw_hero_float($story_id, 'hw_bingeability_score', 1)); ?></span>
                                <small>How quickly readers consume chapters</small>
                            </div>

                        </div>

                    </div>

                </div><!-- .hw-stats-main -->

                <aside class="hw-stats-side">

                    <div class="hw-card hw-reader-breakdown">

                        <h3>Reader Status Breakdown</h3>

                        <?php
                        $status_rows = [
                            'want_to_read_count' => 'Want to Read',
                            'currently_reading_count' => 'Currently Reading',
                            'on_hold_count' => 'On Hold',
                            'dropped_count' => 'Dropped',
                            'completed_count' => 'Completed',
                        ];

                        $reader_total = 0;

                        foreach ($status_rows as $key => $label) {
                            $reader_total += (int) hw_hero_meta($story_id, $key, 0);
                        }

                        foreach ($status_rows as $key => $label):
                            $count = (int) hw_hero_meta($story_id, $key, 0);
                            $percent = $reader_total > 0 ? ($count / $reader_total) * 100 : 0;
                        ?>

                            <div class="hw-reader-row">

                                <div>
                                    <span><?php echo esc_html($label); ?></span>
                                    <strong data-hw-status-count="<?php echo esc_attr($key); ?>">
                                        <?php echo esc_html($count); ?>
                                    </strong>
                                </div>

                                <div class="hw-reader-bar">
                                    <span style="width: <?php echo esc_attr($percent); ?>%;"></span>
                                </div>

                            </div>

                        <?php endforeach; ?>

                        <div class="hw-reader-total">
                            <span>Total Readers Tracked</span>
                            <strong><?php echo esc_html($reader_total); ?></strong>
                        </div>

                    </div>

                </aside>

            </div><!-- .hw-stats-layout -->

        </section>

        <!-- CHAPTERS -->
        <section class="hw-tab-panel" data-panel="chapters">

            <div class="hw-card">

                <div class="hw-section-head">
                    <div>
                        <h2>Table of Contents</h2>
                        <p>Search, sort, and like chapters.</p>
                    </div>

                    <div class="hw-chapter-tools">
                        <input
                            type="search"
                            placeholder="Search chapters..."
                            data-hw-chapter-search
                        >

                        <div class="hw-sort-dropdown" data-hw-sort-dropdown>
                            <button type="button" class="hw-sort-button" data-hw-action="toggle-sort-menu">
                                <?php echo hw_story_hero_safe_icon('sort'); ?>
                            </button>

                            <div class="hw-sort-menu" data-hw-sort-menu>
                                <button type="button" class="is-active" data-hw-action="set-chapter-sort" data-sort="asc">Oldest First</button>
                                <button type="button" data-hw-action="set-chapter-sort" data-sort="desc">Newest First</button>
                                <button type="button" data-hw-action="set-chapter-sort" data-sort="chapter-asc">Chapter 1 &rarr; Last</button>
                                <button type="button" data-hw-action="set-chapter-sort" data-sort="chapter-desc">Chapter Last &rarr; 1</button>
                                <button type="button" data-hw-action="set-chapter-sort" data-sort="title">Title A&ndash;Z</button>
                                <button type="button" data-hw-action="set-chapter-sort" data-sort="likes">Most Liked</button>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($chapters->have_posts()): ?>

                    <?php
                    $chapter_rows = [];
                    $chapter_number = 1;
                    while ($chapters->have_posts()):
                        $chapters->the_post();

                        $chapter_id = get_the_ID();
                        $chapter_title = get_the_title();
                        $chapter_likes = (int) get_post_meta($chapter_id, 'hw_chapter_like_count', true);
                        $chapter_words = function_exists('hw_chapter_word_count')
                            ? hw_chapter_word_count($chapter_id)
                            : str_word_count(wp_strip_all_tags((string) get_post_field('post_content', $chapter_id)));
                        $chapter_minutes = max(1, (int) ceil($chapter_words / 225));
                        $chapter_rows[] = [
                            'id' => $chapter_id,
                            'number' => $chapter_number,
                            'title' => $chapter_title,
                            'title_search' => strtolower($chapter_title),
                            'date_u' => (int) get_the_date('U'),
                            'date_human' => get_the_date(),
                            'likes' => $chapter_likes,
                            'url' => get_permalink(),
                            'is_new' => (time() - (int) get_the_time('U', $chapter_id)) <= WEEK_IN_SECONDS,
                            'is_last_read' => $last_read_chapter_id > 0 && $last_read_chapter_id === $chapter_id,
                            'minutes' => $chapter_minutes,
                            'volume_id' => function_exists('hw_story_chapter_volume_id') ? hw_story_chapter_volume_id($chapter_id) : hw_hero_get_chapter_volume_id($chapter_id),
                            'arc_id' => function_exists('hw_story_chapter_arc_id') ? hw_story_chapter_arc_id($chapter_id) : 0,
                        ];
                        $chapter_number++;
                    endwhile;
                    wp_reset_postdata();

                    $structure = function_exists('hw_story_structure_for_story')
                        ? hw_story_structure_for_story($story_id, $chapter_rows, 'publish')
                        : ['volumes' => [], 'ungrouped' => $chapter_rows, 'has_volumes' => false, 'has_arcs' => false];
                    $volumes = $structure['volumes'];
                    $ungrouped = $structure['ungrouped'];
                    $hw_story_volume_chapter_count = static function ($volume) {
                        $count = count($volume['volume_only'] ?? []);
                        foreach ($volume['arcs'] ?? [] as $arc) {
                            $count += count($arc['chapters'] ?? []);
                        }
                        return $count;
                    };
                    $has_volume_groups = false;
                    foreach ($volumes as $volume) {
                        if ($hw_story_volume_chapter_count($volume) > 0) {
                            $has_volume_groups = true;
                            break;
                        }
                    }
                    $has_arc_groups = !empty($structure['has_arcs']);

                    $reader_key_for_progress = function_exists('hw_tracking_reader_key')
                        ? hw_tracking_reader_key()
                        : hw_hero_get_reader_key_safe();
                    $opened_chapter_ids = function_exists('hw_get_reader_opened_chapter_ids')
                        ? hw_get_reader_opened_chapter_ids($story_id, $reader_key_for_progress)
                        : [];
                    $completed_chapter_ids = function_exists('hw_get_reader_completed_chapter_ids')
                        ? hw_get_reader_completed_chapter_ids($story_id, $reader_key_for_progress)
                        : [];
                    $read_chapter_lookup = array_fill_keys(
                        array_map('absint', array_merge($opened_chapter_ids, $completed_chapter_ids)),
                        true
                    );
                    foreach ($chapter_rows as &$row) {
                        $chapter_id_for_state = (int) ($row['id'] ?? 0);
                        if (!empty($row['is_last_read'])) {
                            $row['read_state'] = 'last_read';
                        } elseif (!empty($read_chapter_lookup[$chapter_id_for_state])) {
                            $row['read_state'] = 'read';
                        } else {
                            $row['read_state'] = 'unread';
                        }
                    }
                    unset($row);

                    $toc_total_chapters = count($chapter_rows);
                    ?>
                    <p class="hw-toc-total-line"><strong data-hw-toc-chapter-total><?php echo esc_html(number_format_i18n($toc_total_chapters)); ?></strong> <?php echo esc_html(_n('chapter', 'chapters', $toc_total_chapters, 'default')); ?></p>
                    <?php

                    $render_chapter = function ($row) { ?>
                        <article
                            class="hw-chapter-item"
                            data-title="<?php echo esc_attr($row['title_search']); ?>"
                            data-date="<?php echo esc_attr($row['date_u']); ?>"
                            data-likes="<?php echo esc_attr($row['likes']); ?>"
                            data-number="<?php echo esc_attr($row['number']); ?>"
                            <?php echo $row['is_last_read'] ? 'data-last-read="1"' : ''; ?>
                        >
                            <a class="hw-chapter-main" href="<?php echo esc_url($row['url']); ?>">
                                <span class="hw-chapter-number"><?php echo esc_html($row['number']); ?></span>
                                <span class="hw-chapter-copy">
                                    <?php if ($row['is_new']): ?><span class="hw-chapter-badge hw-chapter-badge-new">New</span><?php endif; ?>
                                    <strong class="hw-chapter-title"><?php echo esc_html($row['title']); ?></strong>
                                    <span class="hw-chapter-meta">
                                        <span class="hw-chapter-meta__item"><?php echo hw_story_hero_safe_icon('calendar'); ?> <?php echo esc_html($row['date_human']); ?></span>
                                        <span class="hw-chapter-meta__item"><?php echo hw_story_hero_safe_icon('clock'); ?> <?php echo esc_html(hw_format_minutes_label($row['minutes'])); ?> read</span>
                                    </span>
                                </span>
                            </a>
                            <span class="hw-chapter-read-state hw-chapter-read-state-<?php echo esc_attr($row['read_state']); ?>">
                                <?php
                                echo $row['read_state'] === 'last_read'
                                    ? 'Last Read'
                                    : ($row['read_state'] === 'read' ? 'Read' : 'Unread');
                                ?>
                            </span>
                            <span
                                class="hw-chapter-heart-count"
                                title="<?php echo esc_attr__('Chapter likes', 'default'); ?>"
                                aria-label="<?php echo esc_attr(sprintf(__('%s chapter likes', 'default'), (string) $row['likes'])); ?>"
                            >
                                <?php echo hw_story_hero_safe_icon('heart'); ?>
                                <span data-hw-chapter-like-count="<?php echo esc_attr($row['id']); ?>"><?php echo esc_html($row['likes']); ?></span>
                            </span>
                            <span class="hw-chapter-go" aria-hidden="true">&rsaquo;</span>
                        </article>
                    <?php };
                    ?>

                    <?php if ($has_volume_groups): ?>
                        <div class="hw-toc-volumes" data-hw-toc-volumes>
                            <div class="hw-toc-volume-tabs" role="tablist" aria-label="<?php echo esc_attr__('Volumes', 'default'); ?>">
                                <button type="button" class="hw-toc-volume-tab is-active" role="tab" aria-selected="true" data-hw-toc-volume-tab="all">
                                    <?php echo esc_html__('All Chapters', 'default'); ?>
                                    <span class="hw-toc-tab-count">(<?php echo esc_html(number_format_i18n($toc_total_chapters)); ?>)</span>
                                </button>
                                <?php foreach ($volumes as $volume) :
                                    $volume_rows_count = $hw_story_volume_chapter_count($volume);
                                    if ($volume_rows_count <= 0) {
                                        continue;
                                    }
                                    $vn = (int) ($volume['number'] ?? 0);
                                    ?>
                                    <button type="button" class="hw-toc-volume-tab" role="tab" aria-selected="false" data-hw-toc-volume-tab="<?php echo esc_attr((string) (int) $volume['id']); ?>">
                                        <?php echo esc_html(sprintf(/* translators: %d: volume number */ __('Volume %d', 'default'), $vn > 0 ? $vn : 1)); ?>
                                        <span class="hw-toc-tab-count">(<?php echo esc_html(number_format_i18n($volume_rows_count)); ?>)</span>
                                    </button>
                                <?php endforeach; ?>
                                <?php if (!empty($ungrouped)) : ?>
                                    <button type="button" class="hw-toc-volume-tab" role="tab" aria-selected="false" data-hw-toc-volume-tab="ungrouped">
                                        <?php echo esc_html__('Uncollected', 'default'); ?>
                                        <span class="hw-toc-tab-count">(<?php echo esc_html(number_format_i18n(count($ungrouped))); ?>)</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                            <div class="hw-chapter-list hw-chapter-list-volumes" data-hw-chapter-list data-volume-grouped="1" data-arc-grouped="<?php echo $has_arc_groups ? '1' : '0'; ?>">
                                <?php foreach ($volumes as $volume) : ?>
                                    <?php
                                    $volume_rows_count = $hw_story_volume_chapter_count($volume);
                                    if ($volume_rows_count <= 0) {
                                        continue;
                                    }
                                    ?>
                                    <details class="hw-volume-group" data-hw-volume-group data-hw-toc-volume-slug="<?php echo esc_attr((string) (int) $volume['id']); ?>" open>
                                        <summary class="hw-volume-head">
                                            <span class="hw-volume-pill"><?php echo esc_html(sprintf(/* translators: %d: volume number */ __('Volume %d', 'default'), (int) ($volume['number'] ?: 0) ?: 1)); ?></span>
                                            <strong><?php echo esc_html($volume['title']); ?></strong>
                                            <em><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', $volume_rows_count, 'default'), $volume_rows_count)); ?></em>
                                        </summary>
                                        <?php if (!empty($volume['description'])): ?>
                                            <p class="hw-volume-description"><?php echo esc_html($volume['description']); ?></p>
                                        <?php endif; ?>
                                        <div class="hw-volume-chapter-list" data-hw-volume-chapter-list>
                                            <?php if ($has_arc_groups) : ?>
                                                <?php foreach ($volume['arcs'] ?? [] as $arc) :
                                                    $arc_rows = $arc['chapters'] ?? [];
                                                    if (empty($arc_rows)) {
                                                        continue;
                                                    }
                                                    $arc_count = count($arc_rows);
                                                    ?>
                                                    <details class="hw-arc-group" data-hw-arc-group data-hw-toc-arc-slug="<?php echo esc_attr((string) (int) $arc['id']); ?>" open>
                                                        <summary class="hw-arc-head">
                                                            <span class="hw-arc-pill"><?php echo esc_html((string) $arc['title']); ?></span>
                                                            <em><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', $arc_count, 'default'), $arc_count)); ?></em>
                                                        </summary>
                                                        <?php if (!empty($arc['description'])) : ?>
                                                            <p class="hw-arc-description"><?php echo esc_html($arc['description']); ?></p>
                                                        <?php endif; ?>
                                                        <div class="hw-arc-chapter-list" data-hw-arc-chapter-list>
                                                            <?php foreach ($arc_rows as $row) { $render_chapter($row); } ?>
                                                        </div>
                                                    </details>
                                                <?php endforeach; ?>
                                                <?php if (!empty($volume['volume_only'])) : ?>
                                                    <details class="hw-arc-group hw-arc-group--interlude" data-hw-arc-group data-hw-toc-arc-slug="interlude-<?php echo esc_attr((string) (int) $volume['id']); ?>" open>
                                                        <summary class="hw-arc-head">
                                                            <span class="hw-arc-pill"><?php echo esc_html__('Interludes', 'default'); ?></span>
                                                            <em><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', count($volume['volume_only']), 'default'), count($volume['volume_only']))); ?></em>
                                                        </summary>
                                                        <div class="hw-arc-chapter-list" data-hw-arc-chapter-list>
                                                            <?php foreach ($volume['volume_only'] as $row) { $render_chapter($row); } ?>
                                                        </div>
                                                    </details>
                                                <?php endif; ?>
                                            <?php else : ?>
                                                <?php foreach ($volume['volume_only'] as $row) { $render_chapter($row); } ?>
                                            <?php endif; ?>
                                        </div>
                                    </details>
                                <?php endforeach; ?>

                                <?php if (!empty($ungrouped)): ?>
                                    <details class="hw-volume-group hw-volume-group-ungrouped" data-hw-volume-group data-hw-toc-volume-slug="ungrouped" open>
                                        <summary class="hw-volume-head">
                                            <span class="hw-volume-pill"><?php echo esc_html__('Uncollected', 'default'); ?></span>
                                            <strong><?php echo esc_html__('Standalone chapters', 'default'); ?></strong>
                                            <em><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', count($ungrouped), 'default'), count($ungrouped))); ?></em>
                                        </summary>
                                        <div class="hw-volume-chapter-list" data-hw-volume-chapter-list>
                                            <?php foreach ($ungrouped as $row) { $render_chapter($row); } ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="hw-chapter-list" data-hw-chapter-list>
                            <?php foreach ($chapter_rows as $row) { $render_chapter($row); } ?>
                        </div>
                    <?php endif; ?>

                <?php else: ?>

                    <p class="hw-empty">No chapters have been published yet.</p>

                <?php endif; ?>

            </div>

        </section>

        <!-- REVIEWS -->
        <section class="hw-tab-panel" data-panel="reviews">

            <?php
            $top_reviews = new WP_Query([
                'post_type' => 'story_interaction',
                'post_status' => 'publish',
                'posts_per_page' => 5,
                'meta_key' => 'hw_review_net_score',
                'orderby' => 'meta_value_num',
                'order' => 'DESC',
                'meta_query' => [
                    [
                        'key' => 'interaction_story',
                        'value' => $story_id,
                        'compare' => '=',
                    ],
                    [
                        'key' => 'interaction_type',
                        'value' => 'review',
                        'compare' => '=',
                    ],
                ],
            ]);
            $featured_review_ids = $top_reviews->have_posts()
                ? wp_list_pluck($top_reviews->posts, 'ID')
                : [];
            ?>

            <?php if ($top_reviews->have_posts()) : ?>
                <section class="hw-featured-reviews hw-featured-reviews--in-tab" data-hw-featured-reviews>
                    <div class="hw-featured-reviews-inner">

                        <div class="hw-featured-head">
                            <span><?php echo hw_story_hero_safe_icon('comment'); ?></span>

                            <div>
                                <h2>Top Reader Reviews</h2>
                                <p>Reviews ranked by reader votes.</p>
                            </div>
                        </div>

                        <div class="hw-featured-review-track">

                            <?php
                            $review_index = 0;

                            while ($top_reviews->have_posts()) :
                                $top_reviews->the_post();

                                $review_id = get_the_ID();
                                $overall = (float) get_post_meta($review_id, 'interaction_rating_overall', true);
                                $rating_story = hw_hero_review_subrating($review_id, 'interaction_rating_story', $overall);
                                $rating_characters = hw_hero_review_subrating($review_id, 'interaction_rating_characters', $overall);
                                $rating_worldbuilding = hw_hero_review_subrating($review_id, 'interaction_rating_worldbuilding', $overall);
                                $rating_writing = hw_hero_review_subrating($review_id, 'interaction_rating_writing', $overall);
                                $rating_pacing = hw_hero_review_subrating($review_id, 'interaction_rating_pacing', $overall);
                                $review_text = get_post_meta($review_id, 'interaction_review', true);
                                $net_score = (int) get_post_meta($review_id, 'hw_review_net_score', true);
                                $reader_vote = function_exists('hw_find_review_vote') ? (int) hw_find_review_vote($review_id) : 0;
                                $user_id = (int) get_post_meta($review_id, 'hw_user_id', true);

                                $reviewer_name = $user_id ? get_the_author_meta('display_name', $user_id) : 'Hearthwrite Reader';
                                $avatar_url = $user_id ? get_avatar_url($user_id, ['size' => 96]) : '';
                                $reviewer_stats = hw_hero_user_review_stats($user_id);
                                ?>

                                <article class="hw-featured-review-card <?php echo $review_index === 0 ? 'is-active' : ''; ?>" data-featured-review-card>
                                    <div class="hw-featured-kicker">
                                        <?php echo hw_story_hero_safe_icon('star'); ?>
                                        <span>Featured Review</span>
                                    </div>

                                    <div class="hw-featured-layout">
                                        <aside class="hw-featured-profile">
                                            <?php if ($avatar_url) : ?>
                                                <img src="<?php echo esc_url($avatar_url); ?>" alt="<?php echo esc_attr($reviewer_name); ?>">
                                            <?php else : ?>
                                                <span class="hw-featured-profile-fallback"><?php echo hw_story_hero_safe_icon('top-fans'); ?></span>
                                            <?php endif; ?>

                                            <strong><?php echo esc_html($reviewer_name); ?></strong>
                                            <em>
                                                <?php echo esc_html(number_format_i18n($reviewer_stats['count'])); ?> reviews
                                                &middot;
                                                <?php echo esc_html(number_format_i18n($reviewer_stats['helpful'])); ?> helpful votes
                                            </em>
                                            <small>Reviewed <?php echo esc_html(get_the_date()); ?></small>
                                        </aside>

                                        <div class="hw-featured-main">
                                            <div class="hw-featured-stars"><?php echo hw_hero_star_text($overall); ?></div>
                                            <p class="hw-featured-quote">
                                                <?php
                                                echo $review_text
                                                    ? wp_kses_post(wp_trim_words($review_text, 44))
                                                    : 'This reader left a rating without a written review.';
                                                ?>
                                            </p>
                                            <p class="hw-featured-detail">
                                                <?php
                                                echo $review_text
                                                    ? wp_kses_post(wp_trim_words($review_text, 72))
                                                    : 'No additional written feedback was provided.';
                                                ?>
                                            </p>
                                        </div>

                                        <aside class="hw-featured-breakdown">
                                            <h4>Rating Breakdown</h4>
                                            <div><span>Story</span><?php echo hw_hero_star_text($rating_story); ?></div>
                                            <div><span>Characters</span><?php echo hw_hero_star_text($rating_characters); ?></div>
                                            <div><span>Worldbuilding</span><?php echo hw_hero_star_text($rating_worldbuilding); ?></div>
                                            <div><span>Writing</span><?php echo hw_hero_star_text($rating_writing); ?></div>
                                            <div><span>Pacing</span><?php echo hw_hero_star_text($rating_pacing); ?></div>
                                        </aside>
                                    </div>

                                    <footer class="hw-featured-review-footer">
                                        <div class="hw-featured-helpful">
                                            <span>Was this review helpful?</span>
                                            <div class="hw-review-votes">
                                                <button
                                                    type="button"
                                                    class="<?php echo $reader_vote === 1 ? 'is-active' : ''; ?>"
                                                    data-hw-action="vote-review"
                                                    data-review-id="<?php echo esc_attr($review_id); ?>"
                                                    data-vote-value="1"
                                                >
                                                    <?php echo hw_story_hero_safe_icon('arrow-up'); ?>
                                                </button>
                                                <strong data-hw-review-net-score="<?php echo esc_attr($review_id); ?>">
                                                    <?php echo esc_html($net_score); ?>
                                                </strong>
                                                <button
                                                    type="button"
                                                    class="<?php echo $reader_vote === -1 ? 'is-active' : ''; ?>"
                                                    data-hw-action="vote-review"
                                                    data-review-id="<?php echo esc_attr($review_id); ?>"
                                                    data-vote-value="-1"
                                                >
                                                    <?php echo hw_story_hero_safe_icon('arrow-down'); ?>
                                                </button>
                                            </div>
                                        </div>
                                    </footer>
                                </article>

                                <?php
                                $review_index++;
                            endwhile;

                            wp_reset_postdata();
                            ?>

                        </div>

                        <div class="hw-featured-dots" data-hw-featured-dots></div>

                    </div>
                </section>
            <?php endif; ?>

            <div class="hw-card">

                <div class="hw-section-head">
                    <div>
                        <h2>Ratings & Reviews</h2>
                        <p>Share your rating, recommendation, and review.</p>
                    </div>

                    <button
                        type="button"
                        class="hw-primary-btn"
                        data-hw-action="open-review-modal"
                    >
                        <?php echo hw_story_hero_safe_icon('quill'); ?>
                        Write a Review
                    </button>
                </div>

                <div class="hw-review-controls">
                    <div class="hw-review-dropdown" data-hw-review-filter-dropdown>
                        <button type="button" class="hw-review-dropdown-btn" data-hw-action="toggle-review-filter-menu">
                            Filter:
                            <span data-hw-review-filter-label>All Reviews</span>
                        </button>
                        <div class="hw-review-dropdown-menu" data-hw-review-filter-menu>
                            <button type="button" class="is-active" data-hw-action="set-review-filter" data-review-filter="all">All Reviews</button>
                            <button type="button" data-hw-action="set-review-filter" data-review-filter="written">Written Only</button>
                            <button type="button" data-hw-action="set-review-filter" data-review-filter="positive">Positive (4+)</button>
                        </div>
                    </div>
                    <div class="hw-review-dropdown" data-hw-review-sort-dropdown>
                        <button type="button" class="hw-review-dropdown-btn" data-hw-action="toggle-review-sort-menu">
                            Sort by:
                            <span data-hw-review-sort-label>Most Helpful</span>
                        </button>
                        <div class="hw-review-dropdown-menu" data-hw-review-sort-menu>
                            <button type="button" class="is-active" data-hw-action="set-review-sort" data-review-sort="helpful">Most Helpful</button>
                            <button type="button" data-hw-action="set-review-sort" data-review-sort="recent">Most Recent</button>
                            <button type="button" data-hw-action="set-review-sort" data-review-sort="rating">Highest Rating</button>
                        </div>
                    </div>
                </div>

                <div class="hw-review-list">

                    <?php
                    $reviews = hw_hero_get_reviews($story_id);
                    $has_list_reviews = false;

                    if ($reviews->have_posts()) :
                        while ($reviews->have_posts()) :
                            $reviews->the_post();

                            $review_id = get_the_ID();

                            if (in_array($review_id, $featured_review_ids, true)) {
                                continue;
                            }

                            $has_list_reviews = true;

                            $overall = (float) get_post_meta($review_id, 'interaction_rating_overall', true);
                            $review_text = get_post_meta($review_id, 'interaction_review', true);
                            $net_score = (int) get_post_meta($review_id, 'hw_review_net_score', true);
                            $reader_vote = function_exists('hw_find_review_vote') ? (int) hw_find_review_vote($review_id) : 0;
                            $user_id = (int) get_post_meta($review_id, 'hw_user_id', true);

                            $reviewer_name = $user_id ? get_the_author_meta('display_name', $user_id) : 'Hearthwrite Reader';
                            $avatar_url = $user_id ? get_avatar_url($user_id, ['size' => 80]) : '';
                            $reviewer_stats = hw_hero_user_review_stats($user_id);
                            $chapters_read_by_user = hw_hero_user_chapters_read_for_story($story_id, $user_id);
                    ?>

                            <article
                                class="hw-review-card"
                                data-review-score="<?php echo esc_attr($overall); ?>"
                                data-review-date="<?php echo esc_attr(get_the_date('U')); ?>"
                                data-review-helpful="<?php echo esc_attr($net_score); ?>"
                                data-review-written="<?php echo !empty($review_text) ? '1' : '0'; ?>"
                            >
                                <div class="hw-review-head">
                                    <div class="hw-reviewer-mini">
                                        <?php if ($avatar_url): ?>
                                            <img src="<?php echo esc_url($avatar_url); ?>" alt="<?php echo esc_attr($reviewer_name); ?>">
                                        <?php else: ?>
                                            <span><?php echo hw_story_hero_safe_icon('top-fans'); ?></span>
                                        <?php endif; ?>

                                        <div>
                                            <strong><?php echo esc_html($reviewer_name); ?></strong>
                                            <em>
                                                <?php echo esc_html(number_format_i18n($reviewer_stats['count'])); ?> reviews
                                                &middot;
                                                <?php echo esc_html(number_format_i18n($reviewer_stats['helpful'])); ?> helpful votes
                                            </em>
                                            <small><?php echo esc_html(get_the_date()); ?> &middot; <?php echo esc_html(number_format_i18n($chapters_read_by_user)); ?> chapters read</small>
                                        </div>
                                    </div>

                                    <div class="hw-review-score">
                                        <?php echo hw_hero_star_text($overall); ?>
                                        <strong><?php echo esc_html(hw_hero_clean_score($overall)); ?></strong>
                                    </div>
                                </div>

                                <?php if ($review_text): ?>
                                    <p><?php echo wp_kses_post($review_text); ?></p>
                                <?php else: ?>
                                    <p class="hw-empty">This reader left a rating without a written review.</p>
                                <?php endif; ?>

                                <div class="hw-review-footer">
                                    <span>Was this review helpful?</span>
                                    <div class="hw-review-votes">
                                        <button
                                            type="button"
                                            class="<?php echo $reader_vote === 1 ? 'is-active' : ''; ?>"
                                            data-hw-action="vote-review"
                                            data-review-id="<?php echo esc_attr($review_id); ?>"
                                            data-vote-value="1"
                                        >
                                            <?php echo hw_story_hero_safe_icon('arrow-up'); ?>
                                        </button>
                                        <strong data-hw-review-net-score="<?php echo esc_attr($review_id); ?>">
                                            <?php echo esc_html($net_score); ?>
                                        </strong>
                                        <button
                                            type="button"
                                            class="<?php echo $reader_vote === -1 ? 'is-active' : ''; ?>"
                                            data-hw-action="vote-review"
                                            data-review-id="<?php echo esc_attr($review_id); ?>"
                                            data-vote-value="-1"
                                        >
                                            <?php echo hw_story_hero_safe_icon('arrow-down'); ?>
                                        </button>
                                    </div>
                                </div>
                            </article>

                    <?php
                        endwhile;
                        wp_reset_postdata();
                    endif;

                    if (!$has_list_reviews) :
                        if (!empty($featured_review_ids)) :
                    ?>

                        <p class="hw-empty">No other reviews yet.</p>

                    <?php
                        else :
                    ?>

                        <p class="hw-empty">No reviews yet.</p>

                    <?php
                        endif;
                    endif;
                    ?>

                </div>

            </div>

            <div class="hw-review-modal" data-hw-review-modal aria-hidden="true">

                <div class="hw-review-modal-backdrop" data-hw-action="close-review-modal"></div>

                <div class="hw-review-modal-panel">

                    <div class="hw-review-modal-head">
                        <h2>Write a Review</h2>

                        <button type="button" data-hw-action="close-review-modal">
                            <?php echo hw_story_hero_safe_icon('close'); ?>
                        </button>
                    </div>

                    <form class="hw-review-form hw-review-form-modal" data-hw-review-form>

                        <input type="hidden" name="story_id" value="<?php echo esc_attr($story_id); ?>">

                        <div class="hw-star-slider-group">
                            <label>Overall Rating</label>

                            <input
                                type="hidden"
                                name="interaction_rating_overall"
                                value="5"
                                data-hw-star-input="overall"
                            >

                            <div class="hw-star-slider" data-hw-star-slider data-target="overall" data-value="5">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <button type="button" data-star="<?php echo esc_attr($i); ?>">
                                        &#9733;
                                    </button>
                                <?php endfor; ?>

                                <strong data-hw-star-value="overall">5</strong>
                            </div>
                        </div>

                        <div class="hw-recommend-choice">
                            <label>
                                <input type="radio" name="interaction_recommend" value="1">
                                <span class="hw-recommend-option">
                                    <?php echo hw_story_hero_safe_icon('thumbs-up'); ?>
                                    Recommend
                                </span>
                            </label>

                            <label>
                                <input type="radio" name="interaction_recommend" value="0">
                                <span class="hw-recommend-option">
                                    <?php echo hw_story_hero_safe_icon('thumbs-down'); ?>
                                    Do Not Recommend
                                </span>
                            </label>
                        </div>

                        <details class="hw-advanced-review">
                            <summary>Advanced Review</summary>

                            <div class="hw-advanced-star-grid">

                                <?php
                                $advanced_ratings = [
                                    'interaction_rating_story' => 'Story',
                                    'interaction_rating_characters' => 'Characters',
                                    'interaction_rating_worldbuilding' => 'Worldbuilding',
                                    'interaction_rating_writing' => 'Writing',
                                    'interaction_rating_pacing' => 'Pacing',
                                ];

                                foreach ($advanced_ratings as $field => $label):
                                    $target = str_replace('interaction_rating_', '', $field);
                                ?>

                                    <div class="hw-star-slider-group hw-star-slider-group-small">
                                        <label><?php echo esc_html($label); ?></label>

                                        <input
                                            type="hidden"
                                            name="<?php echo esc_attr($field); ?>"
                                            value="5"
                                            data-hw-star-input="<?php echo esc_attr($target); ?>"
                                        >

                                        <div
                                            class="hw-star-slider hw-star-slider-small"
                                            data-hw-star-slider
                                            data-target="<?php echo esc_attr($target); ?>"
                                            data-value="5"
                                        >
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <button type="button" data-star="<?php echo esc_attr($i); ?>">
                                                    &#9733;
                                                </button>
                                            <?php endfor; ?>

                                            <strong data-hw-star-value="<?php echo esc_attr($target); ?>">5</strong>
                                        </div>
                                    </div>

                                <?php endforeach; ?>

                            </div>
                        </details>

                        <textarea name="interaction_review" placeholder="Write your review..."></textarea>

                        <button class="hw-primary-btn" type="submit">
                            Submit Review
                        </button>

                        <p class="hw-form-message" data-hw-review-message></p>

                    </form>

                </div>

            </div>

        </section>

        <!-- ART -->
        <section class="hw-tab-panel" data-panel="art">

            <div class="hw-card">
                <h2>Art</h2>
                <p class="hw-empty">Story art and media can be added here later.</p>
            </div>

        </section>

        <!-- COMMUNITY -->
        <section class="hw-tab-panel" data-panel="community">

            <div class="hw-community-host">
                <?php
                if (function_exists('hw_community_render_topics_panel')) {
                    echo hw_community_render_topics_panel('story', (int) $story_id, ['compact' => true]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                } else {
                    echo '<h2>' . esc_html__('Community', 'default') . '</h2>';
                    echo '<p class="hw-empty">' . esc_html__('Community discussion will appear here.', 'default') . '</p>';
                }
                ?>
            </div>

        </section>

    </div><!-- .hw-tab-panels -->

</section>

<script id="hw-inline-polish-v2-script">
<?php echo <<<'HWINLINE_POLISH_SCRIPT'
document.addEventListener("DOMContentLoaded",function(){
  const root=document.querySelector("[data-hw-story-root]"); if(!root) return;
  function pulse(el,msg){ if(!el) return; el.classList.remove("hw-action-pulse-inline"); void el.offsetWidth; el.classList.add("hw-action-pulse-inline"); setTimeout(()=>el.classList.remove("hw-action-pulse-inline"),220); if(msg){ const old=el.parentElement&&el.parentElement.querySelector(".hw-inline-feedback"); if(old) old.remove(); const n=document.createElement("span"); n.className="hw-inline-feedback"; n.textContent=msg; el.insertAdjacentElement("afterend",n); setTimeout(()=>n.remove(),1200);} }
  root.addEventListener("click",function(e){
    const btn=e.target.closest("[data-hw-action]"); if(!btn) return;
    const a=btn.dataset.hwAction;
    if(["set-reader-status","toggle-interaction","toggle-chapter-like","vote-review","toggle-custom-list-story"].includes(a)){ setTimeout(()=>pulse(btn),60); }
  });
  const list=root.querySelector(".hw-tab-panel[data-panel='reviews'] .hw-review-list");
  const filter=root.querySelector("[data-hw-review-filter]");
  const sort=root.querySelector("[data-hw-review-sort]");
  function applyReviewControls(){
    if(!list) return;
    const cards=[...list.querySelectorAll(".hw-review-card")];
    const fv=filter?filter.value:"all"; const sv=sort?sort.value:"helpful";
    cards.forEach(c=>{const score=Number(c.dataset.reviewScore||0);const written=c.dataset.reviewWritten==="1"; let vis=true; if(fv==="written") vis=written; if(fv==="positive") vis=score>=4; c.hidden=!vis;});
    const visible=cards.filter(c=>!c.hidden);
    visible.sort((a,b)=>{if(sv==="recent") return Number(b.dataset.reviewDate||0)-Number(a.dataset.reviewDate||0); if(sv==="rating") return Number(b.dataset.reviewScore||0)-Number(a.dataset.reviewScore||0); return Number(b.dataset.reviewHelpful||0)-Number(a.dataset.reviewHelpful||0);});
    visible.forEach(c=>list.appendChild(c));
  }
  if(filter) filter.addEventListener("change",applyReviewControls);
  if(sort) sort.addEventListener("change",applyReviewControls);
  applyReviewControls();
});
HWINLINE_POLISH_SCRIPT;
?>
</script>

<?php
    return ob_get_clean();
}
}

if (!function_exists('hw_auto_render_story_hero')) {
function hw_auto_render_story_hero($content) {
    if (is_admin()) return $content;

    if (!is_singular('story') || !in_the_loop() || !is_main_query()) {
        return $content;
    }

    if (has_shortcode($content, 'hearthwrite_story_hero')) {
        return $content;
    }

    remove_filter('the_content', 'hw_auto_render_story_hero', 20);

    $hero = hw_story_hero_shortcode([
        'id' => get_the_ID()
    ]);

    add_filter('the_content', 'hw_auto_render_story_hero', 20);

    return $hero;
}
}

/* -------------------------------------------------------------------------
 * Chapter layout-only v1 (cinematic 3-column shell, no JS / no tools).
 * ------------------------------------------------------------------------- */

if (!function_exists('hw_chapter_layout_v1_get_story_id')) {
    /**
     * @param int $chapter_id
     */
    function hw_chapter_layout_v1_get_story_id($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0) {
            return 0;
        }
        $story = get_post_meta($chapter_id, 'story', true);
        if (is_array($story)) {
            $story = reset($story);
        } elseif (is_object($story) && isset($story->ID)) {
            $story = (int) $story->ID;
        }
        return absint($story);
    }
}

if (!function_exists('hw_chapter_layout_v1_get_toc_rows')) {
    /**
     * @param int $story_id
     * @param int $current_chapter_id
     * @return array<int, array{id:int, index:int, title:string, url:string, active:bool}>
     */
    function hw_chapter_layout_v1_get_toc_rows($story_id, $current_chapter_id) {
        $story_id = absint($story_id);
        $current_chapter_id = absint($current_chapter_id);
        if ($story_id <= 0) {
            return [];
        }
        $posts = [];
        $cached_ids = function_exists('hw_story_get_published_chapter_ids')
            ? hw_story_get_published_chapter_ids($story_id)
            : [];
        if (!empty($cached_ids)) {
            $posts = get_posts([
                'post_type' => 'chapter',
                'post_status' => 'publish',
                'post__in' => $cached_ids,
                'orderby' => 'post__in',
                'numberposts' => count($cached_ids),
                'suppress_filters' => false,
            ]);
        }
        if (empty($posts)) {
            $story_match = '"' . (string) $story_id . '"';
            $chapter_query = new WP_Query([
                'post_type' => 'chapter',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => [
                    'meta_value_num' => 'ASC',
                    'date' => 'ASC',
                    'ID' => 'ASC',
                ],
                'meta_key' => 'chapter_number',
                'meta_query' => [
                    'relation' => 'OR',
                    [
                        'key' => 'story',
                        'value' => $story_id,
                        'compare' => '=',
                    ],
                    [
                        'key' => 'story',
                        'value' => (string) $story_id,
                        'compare' => '=',
                    ],
                    [
                        'key' => 'story',
                        'value' => $story_match,
                        'compare' => 'LIKE',
                    ],
                ],
            ]);
            if ($chapter_query instanceof WP_Query && !empty($chapter_query->posts)) {
                $posts = (array) $chapter_query->posts;
            }
        }
        if (empty($posts) && function_exists('hw_hero_get_chapters')) {
            $fallback_query = hw_hero_get_chapters($story_id);
            if ($fallback_query instanceof WP_Query && !empty($fallback_query->posts)) {
                $posts = (array) $fallback_query->posts;
            }
        }
        $rows = [];
        $idx = 0;
        foreach ($posts as $chapter_post) {
            $cid = 0;
            if ($chapter_post instanceof WP_Post) {
                $cid = absint($chapter_post->ID);
            } elseif (is_object($chapter_post) && isset($chapter_post->ID)) {
                $cid = absint($chapter_post->ID);
            } else {
                $cid = absint($chapter_post);
            }
            if ($cid <= 0) {
                continue;
            }
            $idx++;
            $display_number = (string) get_post_meta($cid, 'chapter_number', true);
            if ($display_number === '') {
                $display_number = (string) $idx;
            }
            $structure_label = function_exists('hw_story_chapter_structure_label')
                ? hw_story_chapter_structure_label($cid, $display_number)
                : '';
            $rows[] = [
                'id' => $cid,
                'index' => $idx,
                'title' => get_the_title($cid),
                'url' => get_permalink($cid),
                'active' => $cid === $current_chapter_id,
                'structure_label' => $structure_label,
            ];
        }
        return $rows;
    }
}

if (!function_exists('hw_chapter_layout_v1_render')) {
    /**
     * @param int    $chapter_id
     * @param string $chapter_content
     */
    function hw_chapter_layout_v1_render($chapter_id, $chapter_content) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0) {
            return (string) $chapter_content;
        }

        $story_id = hw_chapter_layout_v1_get_story_id($chapter_id);
        $story_title = $story_id > 0 ? get_the_title($story_id) : '';
        $story_url = $story_id > 0 ? get_permalink($story_id) : '';
        $author_name = $story_id > 0 ? get_the_author_meta('display_name', (int) get_post_field('post_author', $story_id)) : '';
        $cover = $story_id > 0 ? (string) get_the_post_thumbnail_url($story_id, 'medium') : '';
        if ($cover === '') {
            $cover = 'https://placehold.co/480x720/1a120d/f5e6d4?text=Hearthwrite';
        }

        $rows = hw_chapter_layout_v1_get_toc_rows($story_id, $chapter_id);
        $total_chapters = count($rows);
        $prev_url = '';
        $next_url = '';
        $prev_id = 0;
        $next_id = 0;
        $chapter_ord = 1;
        foreach ($rows as $i => $r) {
            if (!empty($r['active'])) {
                $chapter_ord = (int) $r['index'];
                if ($chapter_ord < 1) {
                    $chapter_ord = 1;
                }
                if ($i > 0) {
                    $prev_url = (string) ($rows[$i - 1]['url'] ?? '');
                    $prev_id = (int) ($rows[$i - 1]['id'] ?? 0);
                }
                if ($i < ($total_chapters - 1)) {
                    $next_url = (string) ($rows[$i + 1]['url'] ?? '');
                    $next_id = (int) ($rows[$i + 1]['id'] ?? 0);
                }
                break;
            }
        }
        $chapter_number = (string) get_post_meta($chapter_id, 'chapter_number', true);
        if ($chapter_number === '') {
            foreach ($rows as $i => $r) {
                if (!empty($r['active'])) {
                    $chapter_number = (string) $r['index'];
                    break;
                }
            }
            if ($chapter_number === '') {
                $chapter_number = (string) $chapter_ord;
            }
        }
        $structure_label = function_exists('hw_story_chapter_structure_label')
            ? hw_story_chapter_structure_label($chapter_id, $chapter_number)
            : sprintf(/* translators: %s: chapter number */ __('Chapter %s', 'default'), $chapter_number);
        if ($structure_label === '') {
            $structure_label = sprintf(/* translators: %s: chapter number */ __('Chapter %s', 'default'), $chapter_number);
        }
        $book_progress = $total_chapters > 0 ? (int) round(($chapter_ord / $total_chapters) * 100) : 0;
        $book_progress = max(0, min(100, $book_progress));

        $story_chapter_count = $total_chapters;
        $story_total_read_min = 0;
        foreach ($rows as $toc_row) {
            $toc_cid = (int) ($toc_row['id'] ?? 0);
            if ($toc_cid <= 0) {
                continue;
            }
            $wc = function_exists('hw_chapter_word_count')
                ? hw_chapter_word_count($toc_cid)
                : str_word_count(wp_strip_all_tags((string) get_post_field('post_content', $toc_cid)));
            $story_total_read_min += max(1, (int) ceil($wc / 225));
        }

        $toc_slice = $rows;

        $word_count = function_exists('hw_chapter_word_count')
            ? hw_chapter_word_count($chapter_id, $chapter_content)
            : str_word_count(wp_strip_all_tags((string) $chapter_content));
        $read_min = max(1, (int) ceil($word_count / 225));
        $date = get_the_date(get_option('date_format'), $chapter_id);
        $comment_count = (int) get_comments_number($chapter_id);
        $chapter_likes = (int) get_post_meta($chapter_id, 'hw_chapter_like_count', true);
        $chapter_liked = function_exists('hw_find_chapter_like') ? (bool) hw_find_chapter_like($chapter_id) : false;

        $css_path = hw_chapter_reader_resolve_theme_asset_path('CSS/HearthWriteChapterReader.css');
        $child_css_enqueued = wp_style_is('kchw-hw-chapter-reader', 'enqueued') || wp_style_is('kchw-hw-chapter-reader', 'queue');
        $css = '';
        if (!$child_css_enqueued && $css_path !== '' && is_readable($css_path)) {
            $css = (string) file_get_contents($css_path);
        }

        $icon_clock = function_exists('hw_icon') ? hw_icon('clock', 'hw-chapter-main__meta-icon') : '◷';
        $icon_cal = function_exists('hw_icon') ? hw_icon('calendar', 'hw-chapter-main__meta-icon') : '◉';
        $icon_chat = function_exists('hw_icon') ? hw_icon('comment', 'hw-chapter-main__meta-icon') : '💬';
        $icon_heart = function_exists('hw_icon') ? hw_icon('heart', 'hw-chapter-main__meta-icon') : '♡';
        $icon_bookmark = function_exists('hw_icon') ? hw_icon('bookmark', 'hw-chapter-main__meta-icon') : '⟡';

        $svg_line_compact = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 7h16M4 11h16M4 15h16"/></svg>';
        $svg_line_comfort = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 5.5h16M4 10h16M4 14.5h16M4 19h16"/></svg>';
        $svg_line_spacious = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 4.5h16M4 9h16M4 13.5h16M4 18h16M4 21.5h16"/></svg>';
        $svg_col_narrow = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="10" y="4" width="4" height="16" rx="1.5"/><path d="M6.5 12h2.5M15 12h2.5"/><path d="M8 10.3 6.2 12 8 13.7M16 10.3 17.8 12 16 13.7"/></svg>';
        $svg_col_standard = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="7" y="4" width="10" height="16" rx="1.5"/><path d="M10 8h4M10 12h4M10 16h4"/></svg>';
        $svg_col_wide = '<svg class="hw-reader-tool-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="5" y="4" width="14" height="16" rx="1.5"/><path d="M3 12h2M19 12h2"/><path d="M3.6 10.3 2 12l1.6 1.7M20.4 10.3 22 12l-1.6 1.7"/></svg>';

        ob_start();
        ?>
<div class="hw-chapter-reader" id="hw-chapter-layout-top" data-hw-chapter-layout-v1 data-hw-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" data-hw-story-id="<?php echo esc_attr((string) $story_id); ?>" data-hw-total-chapters="<?php echo esc_attr((string) max(1, $total_chapters)); ?>" data-hw-next-chapter-id="<?php echo esc_attr((string) $next_id); ?>" data-hw-next-chapter-url="<?php echo esc_url($next_url); ?>">
        <?php if ($css !== ''): ?>
<style id="hw-chapter-reader-css"><?php echo $css; ?></style>
        <?php endif; ?>
        <div class="hw-chapter-progress-chrome hw-reader-top-progress" data-reader-top-progress role="region" aria-label="<?php echo esc_attr__('Chapter reading progress', 'default'); ?>">
            <div class="hw-chapter-progress-chrome__inner">
                <div class="hw-chapter-progress-chrome__head">
                    <span class="hw-chapter-progress-chrome__label"><?php echo esc_html__('READING PROGRESS', 'default'); ?></span>
                    <span class="hw-chapter-progress-chrome__pct-wrap">
                        <span class="hw-chapter-progress-chrome__pct" data-hw-chapter-progress-percent data-reader-chapter-progress-percent aria-live="polite">0%</span>
                        <span class="hw-chapter-progress-chrome__check" data-hw-chapter-progress-check hidden aria-hidden="true">✓</span>
                    </span>
                </div>
                <span class="hw-chapter-progress-chrome__label hw-sr-compat" data-hw-chapter-progress-label aria-live="polite" hidden><?php echo esc_html__('0% through chapter', 'default'); ?></span>
                <div class="hw-chapter-progress-chrome__track" aria-hidden="true">
                    <span class="hw-chapter-progress-chrome__fill" data-hw-chapter-progress-fill data-reader-chapter-progress-fill style="width:0%;"></span>
                </div>
                <span class="hw-chapter-progress-chrome__note" data-hw-chapter-progress-note hidden></span>
            </div>
        </div>
        <div class="hw-reader-focus-chrome" data-hw-focus-chrome data-hw-focus-toolbar hidden>
            <button type="button" class="hw-reader-focus-exit" data-hw-distraction-toggle data-hw-distraction-exit><?php echo esc_html__('Exit Distraction-free Mode', 'default'); ?></button>
            <div class="hw-reader-focus-toolbar" role="toolbar" aria-label="<?php echo esc_attr__('Quick reading controls', 'default'); ?>">
                <div class="hw-reader-focus-group" role="group" aria-label="<?php echo esc_attr__('Font size', 'default'); ?>">
                    <button type="button" class="hw-reader-focus-quick-btn" data-hw-focus-font-down title="<?php echo esc_attr__('Smaller text', 'default'); ?>">A-</button>
                    <button type="button" class="hw-reader-focus-quick-btn" data-hw-focus-font-reset title="<?php echo esc_attr__('Default text size', 'default'); ?>">A</button>
                    <button type="button" class="hw-reader-focus-quick-btn" data-hw-focus-font-up title="<?php echo esc_attr__('Larger text', 'default'); ?>">A+</button>
                </div>
                <div class="hw-reader-focus-group" role="group" aria-label="<?php echo esc_attr__('Reading width', 'default'); ?>">
                    <button type="button" class="hw-reader-focus-quick-btn" data-hw-focus-width="narrow" title="<?php echo esc_attr__('Narrow', 'default'); ?>">‖</button>
                    <button type="button" class="hw-reader-focus-quick-btn is-active" data-hw-focus-width="comfortable" title="<?php echo esc_attr__('Comfortable', 'default'); ?>">≡</button>
                    <button type="button" class="hw-reader-focus-quick-btn" data-hw-focus-width="wide" title="<?php echo esc_attr__('Wide', 'default'); ?>">☰</button>
                </div>
                <button type="button" class="hw-reader-focus-quick-btn hw-reader-focus-quick-btn--theme" data-hw-focus-theme title="<?php echo esc_attr__('Theme', 'default'); ?>">☽</button>
            </div>
        </div>
        <div class="hw-chapter-bookmark-resume" data-hw-bookmark-resume hidden role="status">
            <p data-hw-bookmark-resume-text><?php echo esc_html__('Resume from bookmarked location?', 'default'); ?></p>
            <div class="hw-chapter-bookmark-resume__actions">
                <button type="button" class="hw-chapter-bookmark-resume__btn" data-hw-bookmark-resume-go><?php echo esc_html__('Resume', 'default'); ?></button>
                <button type="button" class="hw-chapter-bookmark-resume__btn hw-chapter-bookmark-resume__btn--ghost" data-hw-bookmark-resume-dismiss><?php echo esc_html__('Dismiss', 'default'); ?></button>
            </div>
        </div>
        <div class="hw-reader-focus-foot" data-hw-focus-foot hidden>
            <span data-hw-focus-progress-status><?php echo esc_html__('0% through chapter', 'default'); ?></span>
        </div>
        <div class="hw-chapter-layout">
            <aside class="hw-chapter-sidebar hw-chapter-sidebar--left" aria-label="<?php echo esc_attr__('Story and chapters', 'default'); ?>">
                <div class="hw-reader-panel">
                    <img class="hw-chapter-sidebar__cover" src="<?php echo esc_url($cover); ?>" alt="">
                    <p class="hw-chapter-sidebar__vol"><?php echo esc_html($structure_label); ?></p>
                    <h2 class="hw-chapter-sidebar__story-title"><?php echo esc_html($story_title !== '' ? $story_title : __('Untitled story', 'default')); ?></h2>
                    <p class="hw-chapter-sidebar__author"><?php echo esc_html($author_name !== '' ? $author_name : __('Unknown author', 'default')); ?></p>
                    <p class="hw-chapter-sidebar__stats">
                        <span><?php echo esc_html(sprintf(_n('%d chapter', '%d chapters', $story_chapter_count, 'default'), $story_chapter_count)); ?></span>
                        <span class="hw-chapter-sidebar__stats-dot" aria-hidden="true">·</span>
                        <span><?php echo esc_html(sprintf(__('%d min total', 'default'), max(1, $story_total_read_min))); ?></span>
                    </p>
                    <?php if ($story_url !== ''): ?>
                        <a class="hw-chapter-sidebar__story-link" href="<?php echo esc_url($story_url); ?>"><?php echo esc_html__('View Story Page', 'default'); ?></a>
                    <?php endif; ?>
                    <h3 class="hw-chapter-sidebar__toc-head"><?php echo esc_html__('Table of Contents', 'default'); ?></h3>
                    <ul class="hw-chapter-sidebar__toc-list">
                        <?php if (!empty($toc_slice)) : ?>
                            <?php foreach ($toc_slice as $r) : ?>
                                <?php
                                $toc_index = (int) ($r['index'] ?? 0);
                                $toc_classes = 'hw-chapter-sidebar__toc-item';
                                if (!empty($r['active'])) {
                                    $toc_classes .= ' is-active is-current';
                                } elseif ($toc_index > 0 && $toc_index < $chapter_ord) {
                                    $toc_classes .= ' is-completed';
                                }
                                ?>
                                <li class="<?php echo esc_attr($toc_classes); ?>" data-chapter-index="<?php echo esc_attr((string) $toc_index); ?>">
                                    <a data-hw-toc-link data-chapter-id="<?php echo esc_attr((string) ($r['id'] ?? 0)); ?>" href="<?php echo esc_url((string) $r['url']); ?>">
                                        <span class="hw-toc-item__label"><?php echo esc_html((string) $r['index'] . '. ' . $r['title']); ?></span>
                                        <?php if (!empty($r['structure_label'])) : ?>
                                            <span class="hw-toc-item__structure"><?php echo esc_html((string) $r['structure_label']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($r['active'])) : ?>
                                            <span class="hw-toc-item__status"><?php echo esc_html__('Current', 'default'); ?></span>
                                        <?php elseif ($toc_index > 0 && $toc_index < $chapter_ord) : ?>
                                            <span class="hw-toc-item__status"><?php echo esc_html__('Completed', 'default'); ?></span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <li class="hw-chapter-sidebar__toc-item"><span><?php echo esc_html__('No published chapters yet.', 'default'); ?></span></li>
                        <?php endif; ?>
                    </ul>
                    <button type="button" class="hw-chapter-sidebar__bookmark" data-chapter-scroll-bookmark data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" aria-pressed="false">
                        <?php echo esc_html__('Place bookmark here', 'default'); ?>
                    </button>
                    <p class="hw-chapter-sidebar__bookmark-hint"><?php echo esc_html__('Saves your scroll position in this chapter on this device.', 'default'); ?></p>
                </div>
            </aside>

            <main class="hw-chapter-main">
                <div class="hw-reader-stream" data-hw-reader-stream>
                <section class="hw-reader-chapter" data-hw-stream-chapter data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" data-chapter-index="<?php echo esc_attr((string) max(1, $chapter_ord)); ?>" data-prev-chapter-id="<?php echo esc_attr((string) $prev_id); ?>" data-next-chapter-id="<?php echo esc_attr((string) $next_id); ?>" data-prev-permalink="<?php echo esc_url($prev_url); ?>" data-next-permalink="<?php echo esc_url($next_url); ?>" data-permalink="<?php echo esc_url(get_permalink($chapter_id)); ?>" data-chapter-url="<?php echo esc_url(get_permalink($chapter_id)); ?>" data-chapter-title="<?php echo esc_attr((string) get_the_title($chapter_id)); ?>" data-comment-count="<?php echo esc_attr((string) $comment_count); ?>" data-like-count="<?php echo esc_attr((string) $chapter_likes); ?>" data-liked="<?php echo $chapter_liked ? '1' : '0'; ?>" data-read-time="<?php echo esc_attr((string) $read_min); ?>" data-publish-date="<?php echo esc_attr((string) $date); ?>" data-story-id="<?php echo esc_attr((string) $story_id); ?>" data-total-chapters="<?php echo esc_attr((string) max(1, $total_chapters)); ?>" data-progress-percent="0" data-bookmark-state="0">
                <p class="hw-chapter-main__kicker"><?php echo esc_html(sprintf(/* translators: %d: chapter ordinal */ __('CHAPTER %d', 'default'), $chapter_ord)); ?></p>
                <h1 class="hw-chapter-main__title"><?php echo esc_html(get_the_title($chapter_id)); ?></h1>
                <div class="hw-chapter-main__meta">
                    <span><?php echo $icon_clock; ?><?php echo esc_html(sprintf(__('%d min read', 'default'), $read_min)); ?></span>
                    <span><?php echo $icon_cal; ?><?php echo esc_html($date); ?></span>
                    <span class="hw-chapter-main__meta-like-wrap">
                        <button type="button" class="hw-chapter-main__meta-like hw-chapter-like-button" data-chapter-like-button data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" aria-pressed="<?php echo $chapter_liked ? 'true' : 'false'; ?>" title="<?php echo esc_attr__('Like chapter', 'default'); ?>">
                            <?php echo $icon_heart; ?>
                        </button>
                        <span data-chapter-like-count><?php echo esc_html(number_format_i18n($chapter_likes)); ?></span>
                    </span>
                    <span><?php echo $icon_chat; ?><?php echo esc_html(number_format_i18n($comment_count)); ?></span>
                    <button type="button" class="hw-chapter-main__meta-bookmark hw-reader-bookmark" data-chapter-scroll-bookmark data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>" aria-pressed="false" title="<?php echo esc_attr__('Place bookmark here', 'default'); ?>"><?php echo $icon_bookmark; ?></button>
                </div>
                <div class="hw-chapter-main__ornament" aria-hidden="true"><span></span><span class="hw-chapter-main__ornament-icon">✦</span><span></span></div>
                <div class="hw-chapter-body hw-reader-content" data-hw-reader-article>
                    <?php echo $chapter_content; ?>
                </div>
                <section class="hw-chapter-discussion-tab" data-hw-discussion-tab hidden>
                    <button type="button" class="hw-chapter-discussion-tab__toggle" data-hw-discussion-toggle aria-expanded="false">
                        <span class="hw-chapter-discussion-tab__meta">
                            <span class="hw-chapter-discussion-tab__icon" aria-hidden="true"><?php echo $icon_chat; ?></span>
                            <span class="hw-chapter-discussion-tab__label"><?php echo esc_html__('Discussion', 'default'); ?></span>
                            <span class="hw-chapter-discussion-tab__count"><?php echo esc_html(number_format_i18n($comment_count)); ?></span>
                        </span>
                        <span class="hw-chapter-discussion-tab__hint"><?php echo esc_html__('Talk about this chapter', 'default'); ?></span>
                        <span class="hw-chapter-discussion-tab__chevron" aria-hidden="true">▾</span>
                    </button>
                    <div class="hw-chapter-discussion-tab__drawer" data-hw-discussion-drawer>
                        <p><?php echo esc_html__('Discussion unlocks after chapter completion. Full comments integration arrives in a future pass.', 'default'); ?></p>
                    </div>
                </section>
                <span class="hw-reader-chapter-sentinel" data-hw-chapter-sentinel aria-hidden="true"></span>
                </section>
                </div>
            </main>

            <aside class="hw-chapter-sidebar hw-chapter-sidebar--right" aria-label="<?php echo esc_attr__('Reading tools (coming soon)', 'default'); ?>">
                <div class="hw-reader-panel hw-reader-panel--tools">
                    <div class="hw-reader-tools">
                        <h3><?php echo esc_html__('READING TOOLS', 'default'); ?></h3>
                        <div class="hw-reader-tools__block">
                            <div class="hw-reader-tools__legend"><?php echo esc_html__('Typography', 'default'); ?></div>
                            <div class="hw-reader-tools__group" role="group" aria-label="<?php echo esc_attr__('Font size', 'default'); ?>">
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--text" data-reader-font="decrease" aria-pressed="false"><span class="hw-reader-tool-btn__text">A-</span></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--text is-selected" data-reader-font="default" aria-pressed="true"><span class="hw-reader-tool-btn__text">A</span></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--text" data-reader-font="increase" aria-pressed="false"><span class="hw-reader-tool-btn__text">A+</span></button>
                            </div>
                        </div>
                        <div class="hw-reader-tools__block">
                            <div class="hw-reader-tools__legend"><?php echo esc_html__('Theme', 'default'); ?></div>
                            <div class="hw-reader-tools__group" role="group" aria-label="<?php echo esc_attr__('Theme', 'default'); ?>">
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon is-selected" data-hw-reader-theme="" aria-pressed="true" title="<?php echo esc_attr__('Default', 'default'); ?>"><span class="hw-reader-tool-btn__glyph" aria-hidden="true">☀</span></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-hw-reader-theme="hw-reader-theme-ember" aria-pressed="false" title="<?php echo esc_attr__('Ember', 'default'); ?>"><span class="hw-reader-tool-btn__glyph" aria-hidden="true">✦</span></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-hw-reader-theme="hw-reader-theme-light" aria-pressed="false" title="<?php echo esc_attr__('Light', 'default'); ?>"><span class="hw-reader-tool-btn__glyph" aria-hidden="true">☽</span></button>
                            </div>
                        </div>
                        <div class="hw-reader-tools__block">
                            <div class="hw-reader-tools__legend"><?php echo esc_html__('Line spacing', 'default'); ?></div>
                            <div class="hw-reader-tools__group" role="group" aria-label="<?php echo esc_attr__('Line spacing', 'default'); ?>">
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-reader-line-height="decrease" aria-pressed="false" title="<?php echo esc_attr__('Compact', 'default'); ?>"><?php echo $svg_line_compact; ?></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon is-selected" data-reader-line-height="default" aria-pressed="true" title="<?php echo esc_attr__('Comfortable', 'default'); ?>"><?php echo $svg_line_comfort; ?></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-reader-line-height="increase" aria-pressed="false" title="<?php echo esc_attr__('Spacious', 'default'); ?>"><?php echo $svg_line_spacious; ?></button>
                            </div>
                        </div>
                        <div class="hw-reader-tools__block">
                            <div class="hw-reader-tools__legend"><?php echo esc_html__('Reading width', 'default'); ?></div>
                            <div class="hw-reader-tools__group" role="group" aria-label="<?php echo esc_attr__('Reading width', 'default'); ?>">
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-hw-reader-width-preset="narrow" aria-pressed="false" title="<?php echo esc_attr__('Narrow', 'default'); ?>"><?php echo $svg_col_narrow; ?></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon is-selected" data-hw-reader-width-preset="comfortable" aria-pressed="true" title="<?php echo esc_attr__('Standard', 'default'); ?>"><?php echo $svg_col_standard; ?></button>
                                <button type="button" class="hw-reader-tool-btn hw-reader-tool-btn--icon" data-hw-reader-width-preset="wide" aria-pressed="false" title="<?php echo esc_attr__('Wide', 'default'); ?>"><?php echo $svg_col_wide; ?></button>
                            </div>
                        </div>
                        <div class="hw-reader-tools__block hw-reader-tools__block--switch">
                            <div class="hw-reader-tools__legend"><?php echo esc_html__('Reading Behavior', 'default'); ?></div>
                            <p class="hw-reader-tools__hint"><?php echo esc_html__('Auto-advance', 'default'); ?></p>
                            <button type="button" class="hw-reader-switch hw-reader-switch--off" data-hw-auto-advance-toggle aria-pressed="false">
                                <span class="hw-reader-switch__label hw-reader-switch__label--active"><?php echo esc_html__('OFF', 'default'); ?></span>
                                <span class="hw-reader-switch__rail" role="presentation"><span class="hw-reader-switch__thumb"></span></span>
                                <span class="hw-reader-switch__label"><?php echo esc_html__('ON', 'default'); ?></span>
                            </button>
                        </div>
                        <div class="hw-reader-tools__block hw-reader-tools__block--distraction">
                            <button type="button" class="hw-reader-distraction-btn" data-hw-distraction-toggle aria-pressed="false">
                                <?php echo esc_html__('Distraction-free reading', 'default'); ?>
                            </button>
                        </div>
                    </div>
                    <div class="hw-reader-book-progress" data-hw-book-progress data-hw-total-chapters="<?php echo esc_attr((string) max(1, $total_chapters)); ?>" data-hw-current-chapter-index="<?php echo esc_attr((string) max(1, $chapter_ord)); ?>">
                        <h3 class="hw-reader-panel__sub"><?php echo esc_html__('YOUR PROGRESS', 'default'); ?></h3>
                        <div class="hw-reader-book-progress__head">
                            <span class="hw-reader-book-progress__title"><?php echo esc_html__('Book progress', 'default'); ?></span>
                            <span class="hw-reader-book-progress__pct" data-hw-book-progress-pct><?php echo esc_html((string) $book_progress); ?>%</span>
                        </div>
                        <div class="hw-reader-book-progress__track" role="presentation"><span class="hw-reader-book-progress__fill" data-hw-book-progress-fill style="width:<?php echo esc_attr((string) $book_progress); ?>%;"></span></div>
                        <p class="hw-reader-book-progress__session" data-hw-time-spent aria-live="polite"><?php echo esc_html__('Session time tracking…', 'default'); ?></p>
                    </div>
                </div>
            </aside>
        </div>

        <div class="hw-reader-bottom-nav">
        <nav class="hw-chapter-bottom" aria-label="<?php echo esc_attr__('Chapter navigation', 'default'); ?>">
            <a data-hw-footer-prev href="<?php echo esc_url($prev_url !== '' ? $prev_url : '#'); ?>"<?php echo $prev_url === '' ? ' aria-disabled="true"' : ''; ?>><?php echo esc_html__('Previous Chapter', 'default'); ?></a>
            <a href="#hw-chapter-layout-top"><?php echo esc_html__('Back to top', 'default'); ?></a>
            <span class="hw-chapter-bottom__static"><?php echo esc_html__('Add to Library', 'default'); ?></span>
            <span class="hw-chapter-bottom__likes">
                <button type="button" class="hw-reader-bottom-action hw-reader-bottom-like-action" data-reader-bottom-like aria-pressed="<?php echo $chapter_liked ? 'true' : 'false'; ?>" title="<?php echo esc_attr__('Like chapter', 'default'); ?>">
                    <?php echo $icon_heart; ?>
                    <span class="hw-reader-bottom-heart-count" data-reader-bottom-like-count><?php echo esc_html(number_format_i18n($chapter_likes)); ?></span>
                </button>
            </span>
            <a data-hw-footer-next class="hw-chapter-bottom__primary" href="<?php echo esc_url($next_url !== '' ? $next_url : '#'); ?>"<?php echo $next_url === '' ? ' aria-disabled="true"' : ''; ?>><?php echo esc_html__('Continue to Next Chapter', 'default'); ?></a>
        </nav>
        </div>
</div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_chapter_layout_v1_filter_content')) {
    /**
     * @param string $content
     * @return string
     */
    function hw_chapter_layout_v1_filter_content($content) {
        if (is_admin()) {
            return $content;
        }
        if (!is_singular('chapter') || !in_the_loop() || !is_main_query()) {
            return $content;
        }
        if (strpos((string) $content, 'data-hw-chapter-layout-v1') !== false) {
            return $content;
        }
        remove_filter('the_content', 'hw_chapter_layout_v1_filter_content', 21);
        $html = hw_chapter_layout_v1_render(get_the_ID(), $content);
        add_filter('the_content', 'hw_chapter_layout_v1_filter_content', 21);
        return $html;
    }
}

add_filter('the_content', 'hw_chapter_layout_v1_filter_content', 21);

if (!function_exists('hw_chapter_reader_payload_for_id')) {
    /**
     * Build sanitized chapter payload for stream loading.
     *
     * @param int $chapter_id
     * @return array<string,mixed>|WP_Error
     */
    function hw_chapter_reader_payload_for_id($chapter_id) {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter' || get_post_status($chapter_id) !== 'publish') {
            return new WP_Error('invalid_chapter', __('Chapter not found.', 'default'), ['status' => 404]);
        }
        $story_id = hw_chapter_layout_v1_get_story_id($chapter_id);
        if ($story_id <= 0) {
            return new WP_Error('missing_story', __('Chapter is missing story relation.', 'default'), ['status' => 400]);
        }
        $rows = hw_chapter_layout_v1_get_toc_rows($story_id, $chapter_id);
        if (empty($rows)) {
            return new WP_Error('empty_story_chapters', __('No published chapters available for this story.', 'default'), ['status' => 404]);
        }

        $chapter_index = 1;
        $total_chapters = count($rows);
        $prev_id = 0;
        $next_id = 0;
        $prev_permalink = '';
        $next_permalink = '';
        foreach ($rows as $i => $row) {
            if ((int) ($row['id'] ?? 0) !== $chapter_id) {
                continue;
            }
            $chapter_index = (int) ($row['index'] ?? ($i + 1));
            if ($i > 0) {
                $prev_id = (int) ($rows[$i - 1]['id'] ?? 0);
                $prev_permalink = (string) ($rows[$i - 1]['url'] ?? '');
            }
            if ($i < ($total_chapters - 1)) {
                $next_id = (int) ($rows[$i + 1]['id'] ?? 0);
                $next_permalink = (string) ($rows[$i + 1]['url'] ?? '');
            }
            break;
        }

        $chapter_number = (string) get_post_meta($chapter_id, 'chapter_number', true);
        if ($chapter_number === '') {
            $chapter_number = (string) $chapter_index;
        }
        $raw_content = (string) get_post_field('post_content', $chapter_id);
        $chapter_html = wp_kses_post((string) apply_filters('the_content', $raw_content));
        $word_count = function_exists('hw_chapter_word_count')
            ? hw_chapter_word_count($chapter_id, $raw_content)
            : str_word_count(wp_strip_all_tags($raw_content));
        $read_min = max(1, (int) ceil($word_count / 225));
        $comment_count = (int) get_comments_number($chapter_id);
        $like_count = (int) get_post_meta($chapter_id, 'hw_chapter_like_count', true);
        $liked = function_exists('hw_find_chapter_like') ? (bool) hw_find_chapter_like($chapter_id) : false;

        return [
            'chapter_id' => $chapter_id,
            'story_id' => $story_id,
            'title' => (string) get_the_title($chapter_id),
            'chapter_number' => $chapter_number,
            'permalink' => (string) get_permalink($chapter_id),
            'prev_chapter_id' => $prev_id,
            'next_chapter_id' => $next_id,
            'prev_permalink' => $prev_permalink,
            'next_permalink' => $next_permalink,
            'read_time' => $read_min,
            'publish_date' => (string) get_the_date(get_option('date_format'), $chapter_id),
            'like_count' => $like_count,
            'liked' => $liked,
            'comment_count' => $comment_count,
            'bookmark_state' => false,
            'chapter_html' => $chapter_html,
            'toc_items' => array_map(static function ($r) use ($chapter_id) {
                $id = (int) ($r['id'] ?? 0);
                return [
                    'chapter_id' => $id,
                    'index' => (int) ($r['index'] ?? 0),
                    'title' => (string) ($r['title'] ?? ''),
                    'permalink' => (string) ($r['url'] ?? ''),
                    'active' => $id === $chapter_id,
                ];
            }, $rows),
            'total_chapters' => $total_chapters,
            'current_chapter_index' => max(1, $chapter_index),
        ];
    }
}

if (!function_exists('hw_chapter_reader_register_rest_routes')) {
    function hw_chapter_reader_register_rest_routes() {
        register_rest_route('hearthwrite/v1', '/chapter-reader/(?P<chapter_id>\d+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => static function (WP_REST_Request $request) {
                $payload = hw_chapter_reader_payload_for_id((int) $request['chapter_id']);
                if (is_wp_error($payload)) {
                    return $payload;
                }
                return rest_ensure_response($payload);
            },
            'permission_callback' => '__return_true',
            'args' => [
                'chapter_id' => [
                    'required' => true,
                    'validate_callback' => static function ($param) {
                        return absint($param) > 0;
                    },
                ],
            ],
        ]);
    }
}
add_action('rest_api_init', 'hw_chapter_reader_register_rest_routes');

if (!function_exists('hw_chapter_reader_enqueue_frontend_script')) {
    /**
     * Chapter reader UI: scroll-based progress + short-chapter dwell completion.
     */
    function hw_chapter_reader_enqueue_frontend_script() {
        if (is_admin()) {
            return;
        }
        if (!is_singular('chapter')) {
            return;
        }
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        $js_ver = '2026_05_08_reader_phase1_clean_3';
        $resolved = hw_chapter_reader_resolve_js_asset();
        if (!$resolved || empty($resolved['path']) || empty($resolved['url']) || !file_exists($resolved['path'])) {
            return;
        }
        $js_url = $resolved['url'];
        wp_register_script('hw-chapter-reader', esc_url_raw($js_url), [], $js_ver, true);
        wp_enqueue_script('hw-chapter-reader');
        wp_localize_script('hw-chapter-reader', 'HearthWriteChapterReader', [
            'assetVersion' => $js_ver,
            'scriptHandle' => 'hw-chapter-reader',
            'scriptSrc' => esc_url_raw($js_url),
            'afterNumber' => __('through chapter', 'default'),
            'restBase' => esc_url_raw(rest_url('hearthwrite/v1/chapter-reader/')),
            'nextLabel' => __('Continue to Next Chapter', 'default'),
            'discussionLabel' => __('Discussion', 'default'),
            'discussionCta' => __('Talk about this chapter', 'default'),
            'icons' => [
                'clock' => function_exists('hw_icon') ? hw_icon('clock', 'hw-chapter-main__meta-icon') : '◷',
                'calendar' => function_exists('hw_icon') ? hw_icon('calendar', 'hw-chapter-main__meta-icon') : '◉',
                'heart' => function_exists('hw_icon') ? hw_icon('heart', 'hw-chapter-main__meta-icon') : '♡',
                'comment' => function_exists('hw_icon') ? hw_icon('comment', 'hw-chapter-main__meta-icon') : '💬',
                'bookmark' => function_exists('hw_icon') ? hw_icon('bookmark', 'hw-chapter-main__meta-icon') : '⟡',
            ],
            'bookmarkSavedLabel' => __('Bookmark saved', 'default'),
            'bookmarkPlaceLabel' => __('Place bookmark here', 'default'),
            'bookmarkResumePrompt' => __('Resume from bookmarked location?', 'default'),
            'bookmarkResumeYes' => __('Resume', 'default'),
            'bookmarkResumeDismiss' => __('Dismiss', 'default'),
        ]);
    }
}
add_action('wp_enqueue_scripts', 'hw_chapter_reader_enqueue_frontend_script', 19);
