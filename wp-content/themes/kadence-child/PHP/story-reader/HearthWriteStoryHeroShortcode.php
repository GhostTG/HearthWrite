<?php
/**
 * Hearthwrite story helpers, chapter catalog, REST registration, and enqueue.
 * Story hero + chapter layout HTML lives in HearthWriteStoryHeroRender.php
 * (hw_story_hero_load_php_render on singular story/chapter).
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
    if (!function_exists('hw_reader_status_value')) return 'none';

    // The status lives in hw_reader_interactions.interaction_value; resolving a
    // CPT post to read it back off post meta was two queries for one string.
    $status = hw_reader_status_value($story_id, hw_hero_get_reader_key_safe());
    return $status !== '' ? $status : 'none';
}
}

if (!function_exists('hw_hero_status_label')) {
function hw_hero_status_label($status) {
    $labels = [
        'none' => '+ Want to Read',
        'want_to_read' => 'Want to Read',
        'currently_reading' => 'Currently Reading',
        'on_hold' => 'On Hold',
        'dropped' => 'Dropped',
        'completed' => 'Completed',
    ];

    return $labels[$status] ?? '+ Want to Read';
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

if (!function_exists('hw_story_get_chapter_meta_rows')) {
/**
 * Per-request static-cached lightweight chapter metadata rows (no post_content).
 *
 * @param int  $story_id
 * @param bool $refresh
 * @return list<array<string,mixed>>
 */
function hw_story_get_chapter_meta_rows(int $story_id, bool $refresh = false): array {
    static $cache = [];
    if ($story_id <= 0) return [];
    if (!$refresh && isset($cache[$story_id])) return $cache[$story_id];
    global $wpdb;
    $rows = [];
    $raw_ids = get_post_meta($story_id, 'hw_story_chapter_ids', true);
    if (is_string($raw_ids) && $raw_ids !== '') {
        $decoded = json_decode($raw_ids, true);
        if (is_array($decoded)) $raw_ids = $decoded;
    }
    $cached_ids = is_array($raw_ids) ? array_values(array_unique(array_filter(array_map('absint', $raw_ids)))) : [];
    if (!empty($cached_ids)) {
        $by_id = [];
        foreach (array_chunk($cached_ids, 250) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '%d'));
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN placeholders bound via $chunk.
            $fetched = $wpdb->get_results($wpdb->prepare("SELECT ID, post_title, post_name, post_date_gmt, post_date, post_modified_gmt, menu_order, post_parent FROM {$wpdb->posts} WHERE post_type = 'chapter' AND post_status = 'publish' AND ID IN ({$ph})", $chunk), ARRAY_A);
            foreach ($fetched ?: [] as $r) $by_id[(int) $r['ID']] = $r;
        }
        foreach ($cached_ids as $cid) {
            if (isset($by_id[$cid])) $rows[] = $by_id[$cid];
        }
    }
    if (empty($rows)) {
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT p.ID, p.post_title, p.post_name, p.post_date_gmt, p.post_date, p.post_modified_gmt, p.menu_order, p.post_parent
             FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'story'
             WHERE p.post_type = 'chapter' AND p.post_status = 'publish' AND (pm.meta_value = %s OR pm.meta_value LIKE %s)
             ORDER BY p.post_date ASC, p.ID ASC",
            (string) $story_id,
            '%"' . $wpdb->esc_like((string) $story_id) . '"%'
        ), ARRAY_A);
        if (empty($rows)) {
            $rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_title, post_name, post_date_gmt, post_date, post_modified_gmt, menu_order, post_parent FROM {$wpdb->posts} WHERE post_type = 'chapter' AND post_status = 'publish' AND post_parent = %d ORDER BY menu_order ASC, post_date ASC, ID ASC",
                $story_id
            ), ARRAY_A);
        }
    }
    $normalized = [];
    $chapter_ids = [];
    foreach ($rows as $r) {
        $cid = (int) ($r['ID'] ?? 0);
        if ($cid <= 0) continue;
        $chapter_ids[] = $cid;
        $r['ID'] = $cid;
        $r['menu_order'] = (int) ($r['menu_order'] ?? 0);
        $r['post_parent'] = (int) ($r['post_parent'] ?? 0);
        $r['post_obj'] = new WP_Post((object) [
            'ID' => $cid, 'post_title' => (string) ($r['post_title'] ?? ''), 'post_name' => (string) ($r['post_name'] ?? ''),
            'post_date_gmt' => (string) ($r['post_date_gmt'] ?? ''), 'post_date' => (string) ($r['post_date'] ?? ''),
            'post_modified_gmt' => (string) ($r['post_modified_gmt'] ?? ''), 'menu_order' => $r['menu_order'],
            'post_parent' => $r['post_parent'], 'post_type' => 'chapter', 'post_status' => 'publish', 'filter' => 'raw',
        ]);
        $normalized[] = $r;
    }
    if (!empty($chapter_ids) && function_exists('update_meta_cache')) {
        foreach (array_chunk($chapter_ids, 250) as $chunk) update_meta_cache('post', $chunk);
    }
    return $cache[$story_id] = $normalized;
}
}

if (!function_exists('hw_hero_get_latest_chapter')) {
function hw_hero_get_latest_chapter($story_id) {
    $rows = hw_story_get_chapter_meta_rows((int) $story_id);
    if (empty($rows)) return null;
    $best = end($rows);
    $best_ts = -1;
    foreach ($rows as $r) {
        $ts = !empty($r['post_date_gmt']) && $r['post_date_gmt'] !== '0000-00-00 00:00:00'
            ? (int) strtotime($r['post_date_gmt'] . ' UTC')
            : (int) strtotime((string) ($r['post_date'] ?? ''));
        if ($ts >= $best_ts) {
            $best_ts = $ts;
            $best = $r;
        }
    }
    return $best['post_obj'] ?? null;
}
}
if (!function_exists('hw_hero_get_first_chapter')) {
function hw_hero_get_first_chapter($story_id) {
    $rows = hw_story_get_chapter_meta_rows((int) $story_id);
    return !empty($rows) ? ($rows[0]['post_obj'] ?? null) : null;
}
}

if (!function_exists('hw_hero_top_fans')) {
/**
 * Top fans for a story, from hw_user_story_profiles.
 *
 * The old query ordered story_interaction posts by a `fan_strength_score` meta
 * key that has zero rows sitewide — nothing has ever written it — so the Top
 * Fans block silently rendered empty. Per-fan strength is a column in
 * hw_user_story_profiles, which is where the metrics engine keeps it.
 *
 * @param int $story_id
 * @param int $limit
 * @return array<int,array{user_id:int,score:float}>
 */
function hw_hero_top_fans($story_id, $limit = 3) {
    global $wpdb;

    $story_id = (int) $story_id;
    $limit = max(1, (int) $limit);
    if ($story_id <= 0) {
        return [];
    }

    $table = hw_table_name('hw_user_story_profiles');
    $rows = (array) $wpdb->get_results(
        $wpdb->prepare(
            "SELECT user_id, fan_strength_score
             FROM %i
             WHERE story_id = %d AND user_id > 0 AND fan_strength_score > 0
             ORDER BY fan_strength_score DESC
             LIMIT %d",
            $table,
            $story_id,
            $limit
        ),
        ARRAY_A
    );

    $fans = [];
    foreach ($rows as $row) {
        $fans[] = [
            'user_id' => (int) $row['user_id'],
            'score' => (float) $row['fan_strength_score'],
        ];
    }

    return $fans;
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

    $review_ids = function_exists('hw_review_handles_for_user')
        ? hw_review_handles_for_user($user_id)
        : [];

    $helpful_total = 0;
    foreach ($review_ids as $uid_review_id) {
        $helpful_total += (int) hw_review_field($uid_review_id, 'hw_review_net_score');
    }

    $cache[$user_id] = [
        'count' => count($review_ids),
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
    global $wpdb;
    $tbl = $wpdb->prefix . 'hw_tracking_state';
    $cnt = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT chapter_id) FROM %i WHERE story_id = %d AND reader_key = %s AND chapter_id > 0 AND (opened_at IS NOT NULL OR completed = 1)",
        $tbl,
        $story_id,
        'user_' . $user_id
    ));
    return $cache[$cache_key] = max(0, $cnt);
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
    $rows = hw_story_get_chapter_meta_rows((int) $story_id);
    if (count($rows) < 2) return 0;
    $timestamps = [];
    foreach ($rows as $r) {
        $ts = !empty($r['post_date_gmt']) && $r['post_date_gmt'] !== '0000-00-00 00:00:00'
            ? (int) strtotime($r['post_date_gmt'] . ' UTC')
            : (int) strtotime((string) ($r['post_date'] ?? ''));
        if ($ts > 0) $timestamps[] = $ts;
    }
    if (count($timestamps) < 2) return 0;
    sort($timestamps);
    $total_diff = 0;
    for ($i = 1; $i < count($timestamps); $i++) {
        $total_diff += ($timestamps[$i] - $timestamps[$i - 1]);
    }
    return round(($total_diff / (count($timestamps) - 1)) / 86400, 1);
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
                    return 'In stores';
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
    $value = hw_review_field((int) $review_id, $field);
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
    $chapter_ids = array_values(array_unique(array_filter(array_map('absint', array_column(hw_story_get_chapter_meta_rows($story_id), 'ID')))));
    if (empty($chapter_ids)) return 0;
    $marks_table = $wpdb->prefix . 'hw_tracking_marks';
    $type = 'hw_chapter_completed_reader_keys';
    $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
    $params = array_merge([$marks_table], $chapter_ids, [sanitize_text_field($reader_key), $type]);
    $sql = "SELECT COUNT(DISTINCT chapter_id) FROM %i WHERE chapter_id IN ({$placeholders}) AND reader_key = %s AND mark_type = %s";
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- dynamic IN (...) placeholders bound via $params.
    $count = $wpdb->get_var($wpdb->prepare($sql, $params));
    if ($count !== null) return (int) $count;
    $progress_id = hw_hero_find_interaction_safe($story_id, 'chapter_progress');
    if (!$progress_id) return 0;
    $completed = get_post_meta($progress_id, 'completed_chapters', true);
    return is_array($completed) ? count(array_filter(array_unique(array_map('absint', $completed)))) : 0;
}
}

if (!function_exists('hw_story_is_passive_get_request')) {
function hw_story_is_passive_get_request() {
    return isset($_SERVER['REQUEST_METHOD'])
        && strtoupper(sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_METHOD']))) === 'GET'
        && (!defined('WP_CLI') || !WP_CLI)
        && (!function_exists('wp_doing_cron') || !wp_doing_cron());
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
    if (!hw_story_is_passive_get_request()) {
        update_post_meta($chapter_id, 'hw_chapter_word_count', $n);
    }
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
        if (function_exists('_prime_post_caches')) _prime_post_caches($ids, false, true);
        if (function_exists('update_meta_cache')) update_meta_cache('post', $ids);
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
    static $refreshed = [];
    $story_id = (int) $story_id;
    if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
        return ['ids' => [], 'count' => 0, 'word_total' => 0, 'latest_id' => 0, 'first_id' => 0];
    }
    if (isset($refreshed[$story_id])) {
        return $refreshed[$story_id];
    }
    $ids = hw_story_query_published_chapter_ids($story_id);
    if (!empty($ids) && function_exists('update_meta_cache')) {
        update_meta_cache('post', $ids);
    }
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
    if (!hw_story_is_passive_get_request()) {
        update_post_meta($story_id, 'hw_story_chapter_ids', $ids);
        update_post_meta($story_id, 'hw_story_published_chapter_count', count($ids));
        update_post_meta($story_id, 'hw_story_word_count_cached', (int) $total);
        update_post_meta($story_id, 'hw_latest_chapter_id', (int) $latest_id);
        update_post_meta($story_id, 'hw_first_chapter_id', (int) $first_id);
    }
    return $refreshed[$story_id] = [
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
    if (!empty($GLOBALS['hw_sm_skip_catalog'])) {
        return;
    }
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

function hw_story_hero_load_php_render() {
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $modules = [
        'hw_story_hero_shortcode_html' => 'HearthWriteStoryHeroRender.php',
        'hw_chapter_layout_v1_render'  => 'HearthWriteChapterReaderRender.php',
    ];
    foreach ($modules as $sentinel => $file) {
        if (function_exists($sentinel)) {
            continue;
        }
        $path = __DIR__ . '/' . $file;
        if (is_readable($path)) {
            require_once $path;
        }
    }
    $loaded = true;
}

function hw_story_hero_request_needs_render() {
    $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    if ($uri === '') {
        return false;
    }
    $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
    $path = '/' . trim($path, '/') . '/';
    if (preg_match('#/wp-json/#i', $path)) {
        return false;
    }
    return (bool) (preg_match('#/story/#i', $path) || preg_match('#/chapter/#i', $path));
}

if (hw_story_hero_request_needs_render()) {
    hw_story_hero_load_php_render();
}

add_action('wp', static function () {
    if (is_singular('story') || is_singular('chapter')) {
        hw_story_hero_load_php_render();
    }
}, 0);

if (!function_exists('hw_story_hero_shortcode')) {
function hw_story_hero_shortcode($atts = []) {
    hw_story_hero_load_php_render();
    if (function_exists('hw_story_hero_shortcode_html')) {
        return hw_story_hero_shortcode_html($atts);
    }
    return '<div class="hw-error">Hearthwrite story hero could not load. This shortcode must be used on a Story post.</div>';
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
        hw_story_hero_load_php_render();
        if (!function_exists('hw_chapter_layout_v1_render')) {
            return $content;
        }
        remove_filter('the_content', 'hw_chapter_layout_v1_filter_content', 21);
        $html = hw_chapter_layout_v1_render(get_the_ID(), $content);
        add_filter('the_content', 'hw_chapter_layout_v1_filter_content', 21);
        return $html;
    }
}

add_filter('the_content', 'hw_chapter_layout_v1_filter_content', 21);
require_once function_exists('kchw_hw_resolve_php_path')
    ? kchw_hw_resolve_php_path('HearthWriteStoryManagerMentions.php')
    : dirname(__DIR__) . '/studio/HearthWriteStoryManagerMentions.php';
if (!function_exists('hw_chapter_reader_register_rest_routes')) {
    function hw_chapter_reader_register_rest_routes() {
        $id_arg = ['chapter_id' => ['required' => true, 'validate_callback' => static fn($p) => absint($p) > 0]];
        register_rest_route('hearthwrite/v1', '/chapter-reader/(?P<chapter_id>\d+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => static function (WP_REST_Request $request) {
                hw_story_hero_load_php_render();
                if (function_exists('hw_chapter_reader_rest_response')) {
                    return hw_chapter_reader_rest_response($request);
                }
                return new WP_Error('missing_chapter_reader', __('Chapter reader unavailable.', 'default'), ['status' => 500]);
            },
            'permission_callback' => '__return_true',
            'args' => $id_arg + ['static' => ['required' => false]],
        ]);
        register_rest_route('hearthwrite/v1', '/chapter-reader/(?P<chapter_id>\d+)/state', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => static function (WP_REST_Request $request) {
                hw_story_hero_load_php_render();
                if (function_exists('hw_chapter_reader_state_rest_response')) {
                    return hw_chapter_reader_state_rest_response($request);
                }
                return new WP_Error('missing_chapter_reader_state', __('Chapter reader state unavailable.', 'default'), ['status' => 500]);
            },
            'permission_callback' => '__return_true',
            'args' => $id_arg,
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
        wp_register_script('hw-chapter-reader', esc_url_raw($js_url), function_exists('hw_progress_register_script') ? [hw_progress_register_script()] : [], $js_ver, true);
        wp_enqueue_script('hw-chapter-reader');
        wp_localize_script('hw-chapter-reader', 'HearthWriteChapterReader', [
            'assetVersion' => $js_ver,
            'scriptHandle' => 'hw-chapter-reader',
            'scriptSrc' => esc_url_raw($js_url),
            'afterNumber' => __('through chapter', 'default'),
            'restBase' => esc_url_raw(rest_url('hearthwrite/v1/chapter-reader/')),
            'nextLabel' => __('Continue to Next Chapter', 'default'),
            'discussionLabel' => __('Discussion', 'default'),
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
