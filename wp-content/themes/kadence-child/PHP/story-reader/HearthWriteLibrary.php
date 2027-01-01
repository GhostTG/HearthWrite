<?php
/**
 * Reader library data: continue, shelves, history, custom-list page. React island shortcode.
 * Shortcode: [hearthwrite_library]
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_library_continue_items')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_library_continue_items($reader_key, $limit = 12) {
        $limit = max(1, min(40, (int) $limit));
        $items = [];
        $seen = [];
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($reader_key === '') {
            return $items;
        }
        global $wpdb;

        // Prefer chapter_progress interactions (same signal as homepage continue card).
        if (function_exists('hw_table_name')) {
            $tbl = hw_table_name('hw_reader_interactions');
            if (function_exists('hw_table_exists') ? hw_table_exists($tbl) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl)) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT story_id, updated_at FROM %i
                     WHERE reader_key=%s AND interaction_type='chapter_progress' AND story_id>0
                     ORDER BY updated_at DESC LIMIT %d",
                    $tbl,
                    $reader_key,
                    $limit
                ), ARRAY_A);
                $row_sids = array_values(array_filter(array_map('absint', array_column($rows ?: [], 'story_id'))));
                if ($row_sids !== [] && function_exists('hw_discovery_prime_story_caches')) {
                    hw_discovery_prime_story_caches($row_sids, 'story');
                }
                foreach ($rows ?: [] as $row) {
                    $sid = (int) $row['story_id'];
                    if ($sid <= 0 || isset($seen[$sid]) || get_post_type($sid) !== 'story') {
                        continue;
                    }
                    $seen[$sid] = true;
                    $items[] = [
                        'story_id' => $sid,
                        'title' => get_the_title($sid),
                        'url' => function_exists('hw_get_continue_reading_url') ? hw_get_continue_reading_url($sid) : get_permalink($sid),
                        'permalink' => get_permalink($sid),
                        'last_at' => (string) ($row['updated_at'] ?? ''),
                    ];
                }
            }
        }

        if (count($items) >= $limit) {
            return array_slice($items, 0, $limit);
        }

        // Fallback: recent tracking state rows for this reader.
        if (!function_exists('hw_tracking_table') || !function_exists('hw_get_continue_reading_url')) {
            return $items;
        }
        $tbl = hw_tracking_table('hw_tracking_state');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($tbl) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl))) {
            return $items;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT story_id, MAX(last_opened_at) AS last_at FROM %i
             WHERE reader_key=%s AND story_id>0
             GROUP BY story_id ORDER BY last_at DESC LIMIT %d",
            $tbl,
            $reader_key,
            $limit
        ), ARRAY_A);
        foreach ($rows ?: [] as $row) {
            $sid = (int) $row['story_id'];
            if ($sid <= 0 || isset($seen[$sid]) || get_post_type($sid) !== 'story') {
                continue;
            }
            $seen[$sid] = true;
            $items[] = [
                'story_id' => $sid,
                'title' => get_the_title($sid),
                'url' => hw_get_continue_reading_url($sid),
                'permalink' => get_permalink($sid),
                'last_at' => (string) ($row['last_at'] ?? ''),
            ];
            if (count($items) >= $limit) {
                break;
            }
        }
        return $items;
    }
}

if (!function_exists('hw_library_history_items')) {
    function hw_library_history_items($reader_key, $limit = 20) {
        $limit = max(1, min(50, (int) $limit));
        if (!function_exists('hw_tracking_table')) {
            return [];
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_events');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($tbl) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl))) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT story_id, MAX(created_at) AS last_at FROM %i
             WHERE reader_key=%s AND event_type='open' AND story_id>0
             GROUP BY story_id ORDER BY last_at DESC LIMIT %d",
            $tbl,
            $reader_key,
            $limit
        ), ARRAY_A);
        $out = [];
        foreach ($rows ?: [] as $row) {
            $sid = (int) $row['story_id'];
            if ($sid <= 0 || get_post_type($sid) !== 'story') {
                continue;
            }
            $out[] = [
                'story_id' => $sid,
                'title' => get_the_title($sid),
                'permalink' => get_permalink($sid),
                'continue_url' => function_exists('hw_get_continue_reading_url') ? hw_get_continue_reading_url($sid) : get_permalink($sid),
                'last_at' => (string) ($row['last_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_library_shelf_groups')) {
    function hw_library_shelf_groups($reader_key) {
        $statuses = ['currently_reading', 'want_to_read', 'completed', 'on_hold', 'dropped'];
        $groups = [];
        foreach ($statuses as $st) {
            $groups[$st] = [];
        }
        if (!function_exists('hw_table_name')) {
            return $groups;
        }
        global $wpdb;
        $tbl = hw_table_name('hw_reader_interactions');
        if (!(function_exists('hw_table_exists') ? hw_table_exists($tbl) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl))) {
            return $groups;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT story_id, interaction_value FROM %i
             WHERE reader_key=%s AND interaction_type='reader_status'
             ORDER BY updated_at DESC
             LIMIT 500",
            $tbl,
            $reader_key
        ), ARRAY_A);
        $shelf_sids = array_values(array_filter(array_map('absint', array_column($rows ?: [], 'story_id'))));
        if ($shelf_sids !== [] && function_exists('hw_discovery_prime_story_caches')) {
            hw_discovery_prime_story_caches($shelf_sids, 'story');
        }
        foreach ($rows ?: [] as $row) {
            $st = sanitize_key((string) $row['interaction_value']);
            $sid = (int) $row['story_id'];
            if (!isset($groups[$st]) || $sid <= 0 || get_post_type($sid) !== 'story') {
                continue;
            }
            $groups[$st][] = hw_library_story_book($sid);
        }
        return $groups;
    }
}

if (!function_exists('hw_library_story_initials')) {
    function hw_library_story_initials($title) {
        $title = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $title)) ?? '');
        if ($title === '') {
            return 'HW';
        }
        $parts = preg_split('/\s+/', $title) ?: [];
        $letters = '';
        foreach ($parts as $part) {
            $ch = function_exists('mb_substr') ? mb_substr($part, 0, 1) : substr($part, 0, 1);
            $letters .= $ch;
            if (strlen($letters) >= 2) {
                break;
            }
        }
        return strtoupper($letters !== '' ? $letters : 'HW');
    }
}

if (!function_exists('hw_library_story_book')) {
    /**
     * @return array{story_id:int,title:string,permalink:string,url:string,cover:string,has_cover:bool,views_label:string,rating_label:string,readers_label:string,initials:string}
     */
    function hw_library_story_book($story_id, $url = '') {
        $story_id = (int) $story_id;
        $permalink = get_permalink($story_id) ?: '#';
        $continue = $url !== '' ? $url : (
            function_exists('hw_get_continue_reading_url') ? hw_get_continue_reading_url($story_id) : $permalink
        );
        $cover = '';
        if (function_exists('hw_ad_resolve_story_cover')) {
            $resolved = hw_ad_resolve_story_cover($story_id);
            $cover = (string) ($resolved['url'] ?? '');
        }
        if ($cover === '') {
            $cover = (string) (get_the_post_thumbnail_url($story_id, 'medium_large') ?: get_the_post_thumbnail_url($story_id, 'medium') ?: get_the_post_thumbnail_url($story_id, 'full') ?: '');
        }
        // Prefer the story's assigned cover (featured / resolved). Only treat empty / remote
        // placeholder hosts as missing — never invent a typographic face over author art.
        if ($cover !== '' && preg_match('#(via\\.placeholder\\.com|placehold\\.co|placekitten\\.com|picsum\\.photos)#i', $cover)) {
            $cover = '';
        }

        $views = (int) get_post_meta($story_id, 'total_views', true);
        if ($views <= 0) {
            $views = (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true);
        }
        $rating = (float) get_post_meta($story_id, 'rating_weighted', true);
        if ($rating <= 0) {
            $rating = (float) get_post_meta($story_id, 'hw_rating_avg', true);
        }
        $readers = (int) get_post_meta($story_id, 'follow_count', true);
        if ($readers <= 0) {
            $readers = (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true);
        }

        $fmt = static function ($n) {
            $n = (int) $n;
            if ($n <= 0) {
                return __('N/A', 'default');
            }
            if ($n >= 1000) {
                return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K';
            }
            return number_format_i18n($n);
        };

        $author_id = (int) get_post_field('post_author', $story_id);
        $author = $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : '';
        $title = get_the_title($story_id) ?: __('Story', 'default');

        return [
            'story_id' => $story_id,
            'title' => $title,
            'author' => $author,
            'permalink' => $permalink,
            'url' => $continue ?: $permalink,
            'cover' => $cover,
            'has_cover' => $cover !== '',
            'views_label' => $fmt($views),
            'rating_label' => $rating > 0 ? number_format_i18n($rating, 1) : __('N/A', 'default'),
            'readers_label' => $fmt($readers),
            'initials' => hw_library_story_initials($title),
        ];
    }
}

if (!function_exists('hw_library_story_published_chapter_ids')) {
    /**
     * All published chapter IDs for a story in reading order, without a 200-chapter cap.
     *
     * @param int $story_id
     * @return list<int>
     */
    function hw_library_story_published_chapter_ids($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [];
        }
        $meta_ids = get_post_meta($story_id, 'hw_story_chapter_ids', true);
        if (is_string($meta_ids) && $meta_ids !== '') {
            $decoded = json_decode($meta_ids, true);
            if (is_array($decoded)) {
                $meta_ids = $decoded;
            }
        }
        if (is_array($meta_ids) && $meta_ids !== []) {
            $clean = array_values(array_unique(array_filter(array_map('absint', $meta_ids))));
            if ($clean !== []) {
                return $clean;
            }
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) {
            return [];
        }
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm
                 ON pm.post_id = p.ID AND pm.meta_key = 'story' AND pm.meta_value = %s
             WHERE p.post_type = 'chapter' AND p.post_status = 'publish'
             ORDER BY p.menu_order ASC, p.post_date ASC, p.ID ASC",
            (string) $story_id
        ));
        return array_values(array_unique(array_filter(array_map('absint', is_array($ids) ? $ids : []))));
    }
}

if (!function_exists('hw_library_compute_progress_from_ids')) {
    /**
     * Pure progress calculator supporting >200 chapters with canonical floor rounding.
     *
     * @param int       $chapter_id   Last-read chapter ID (0 if none).
     * @param list<int> $chapter_ids  Ordered published chapter IDs for the story.
     * @param float     $chapter_frac Intra-chapter completion fraction 0..1 (1.0 when completed).
     * @return array{progress_pct:int,chapters_read:int,total_chapters:int,unread_chapters:int,next_unread_id:int,chapter_ord:int}
     */
    function hw_library_compute_progress_from_ids($chapter_id, array $chapter_ids, $chapter_frac = 0.0) {
        $chapter_id = absint($chapter_id);
        $ids = array_values(array_filter(array_map('absint', $chapter_ids)));
        $total = count($ids);
        if ($total === 0) {
            return [
                'progress_pct' => 0,
                'chapters_read' => 0,
                'total_chapters' => 0,
                'unread_chapters' => 0,
                'next_unread_id' => 0,
                'chapter_ord' => 0,
            ];
        }
        if ($chapter_id <= 0) {
            return [
                'progress_pct' => 0,
                'chapters_read' => 0,
                'total_chapters' => $total,
                'unread_chapters' => $total,
                'next_unread_id' => (int) $ids[0],
                'chapter_ord' => 0,
            ];
        }
        $idx = array_search($chapter_id, $ids, true);
        if ($idx === false) {
            return [
                'progress_pct' => 0,
                'chapters_read' => 0,
                'total_chapters' => $total,
                'unread_chapters' => 0,
                'next_unread_id' => 0,
                'chapter_ord' => 0,
            ];
        }
        $ord = (int) $idx + 1;
        $frac = min(1.0, max(0.0, (float) $chapter_frac));
        if (function_exists('hw_progress_book_pct')) {
            $pct = hw_progress_book_pct($ord, $total, $frac);
        } else {
            $raw = ((($ord - 1) + $frac) / $total) * 100.0;
            $pct = ($raw >= 100.0) ? 100 : (int) min(100, max(0, floor($raw + 1e-6)));
        }
        $unread = max(0, $total - $ord);
        $next_unread_id = ($unread > 0 && isset($ids[$ord])) ? (int) $ids[$ord] : 0;
        return [
            'progress_pct' => $pct,
            'chapters_read' => $ord,
            'total_chapters' => $total,
            'unread_chapters' => $unread,
            'next_unread_id' => $next_unread_id,
            'chapter_ord' => $ord,
        ];
    }
}

if (!function_exists('hw_library_progress_meta')) {
    /**
     * Best-effort chapter label + progress for continue cards (no 200-chapter cap, floor rounding).
     *
     * @return array{chapter_id:int,chapter_label:string,progress_pct:int,chapters_read:int,total_chapters:int,unread_chapters:int,next_unread_id:int}
     */
    function hw_library_progress_meta($story_id) {
        $story_id = absint($story_id);
        $chapter_id = function_exists('hw_get_last_read_chapter_id') ? absint(hw_get_last_read_chapter_id($story_id)) : 0;
        $chapter_label = '';
        if ($chapter_id > 0 && get_post_status($chapter_id) === 'publish') {
            $chapter_label = (string) get_the_title($chapter_id);
        }
        $chapter_ids = hw_library_story_published_chapter_ids($story_id);
        $frac = 0.0;
        if ($chapter_id > 0 && function_exists('hw_tracking_state_row') && function_exists('hw_current_user_or_guest_key')) {
            $rk = (string) hw_current_user_or_guest_key();
            if ($rk !== '') {
                $row = hw_tracking_state_row($story_id, $chapter_id, $rk);
                if (is_array($row)) {
                    if (!empty($row['completed'])) {
                        $frac = 1.0;
                    } elseif (!empty($row['milestone_reached'])) {
                        $frac = min(0.95, max(0.0, ((int) $row['milestone_reached']) / 100.0));
                    }
                }
            }
        }
        $calc = hw_library_compute_progress_from_ids($chapter_id, $chapter_ids, $frac);
        $total = $calc['total_chapters'];
        if ($chapter_label === '' && $total > 0) {
            $chapter_label = sprintf(
                /* translators: %d: chapter count */
                _n('%d chapter', '%d chapters', $total, 'default'),
                $total
            );
        }
        return [
            'chapter_id' => $chapter_id,
            'chapter_label' => $chapter_label,
            'progress_pct' => $calc['progress_pct'],
            'chapters_read' => $calc['chapters_read'],
            'total_chapters' => $total,
            'unread_chapters' => $calc['unread_chapters'],
            'next_unread_id' => $calc['next_unread_id'],
        ];
    }
}

if (!function_exists('hw_library_relative_time')) {
    function hw_library_relative_time($mysql_datetime) {
        $mysql_datetime = trim((string) $mysql_datetime);
        if ($mysql_datetime === '') {
            return '';
        }
        $ts = strtotime($mysql_datetime);
        if (!$ts) {
            return '';
        }
        return sprintf(
            /* translators: %s: human time diff */
            __('Last read %s ago', 'default'),
            human_time_diff($ts, current_time('timestamp'))
        );
    }
}

if (!function_exists('hw_library_is_page')) {
    function hw_library_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        if ($post->post_name === 'library') {
            return true;
        }
        return has_shortcode((string) $post->post_content, 'hearthwrite_library');
    }
}

if (!function_exists('hw_library_enqueue_assets')) {
    function hw_library_enqueue_assets() {
        if (is_admin()) {
            return;
        }
        if (!hw_library_is_page()) {
            return;
        }
        if (
            (function_exists('hw_library_react_shell_active') && hw_library_react_shell_active())
            || (function_exists('hw_library_react_enabled') && hw_library_react_enabled())
        ) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = $dir . '/CSS/HearthWriteLibrary.css';
        $js = $dir . '/JS/HearthWriteLibrary.js';
        if (is_readable($css)) {
            $deps = [];
            if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
                $deps[] = 'kchw-hw-design-tokens';
            }
            if (wp_style_is('kchw-hw-fonts', 'registered') || wp_style_is('kchw-hw-fonts', 'enqueued')) {
                $deps[] = 'kchw-hw-fonts';
            }
            wp_enqueue_style('hw-library', $uri . '/CSS/HearthWriteLibrary.css', $deps, (string) filemtime($css));
        }
        if (is_readable($js)) {
            wp_enqueue_script('hw-library', $uri . '/JS/HearthWriteLibrary.js', [], (string) filemtime($js), true);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_library_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (function_exists('hw_library_is_page') && hw_library_is_page()) {
        $classes[] = 'hw-library-page';
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

if (!function_exists('hw_library_cover_is_generic')) {
    /**
     * Treat empty URLs and platform stock book icons as missing covers.
     */
    function hw_library_cover_is_generic(mixed $url): bool {
        $url = strtolower((string) $url);
        if ($url === '') {
            return true;
        }
        $needles = [
            'generic-book-placeholder',
            'generic-book',
            'book-placeholder',
            'via.placeholder.com',
            'placehold.co',
            'placekitten.com',
            'picsum.photos',
        ];
        foreach ($needles as $needle) {
            if (strpos($url, $needle) !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_library_shortcode')) {
    function hw_library_shortcode() {
        if (function_exists('hw_library_render_react_island')) {
            return hw_library_render_react_island();
        }
        return '';
    }
}
add_shortcode('hearthwrite_library', 'hw_library_shortcode');

if (!function_exists('hw_library_ensure_page')) {
    function hw_library_ensure_page() {
        if (wp_doing_ajax()) {
            return;
        }
        $stored_id = function_exists('hw_boot_flag_get')
            ? (int) hw_boot_flag_get('library_page_id', 'hw_library_page_id', 0)
            : (int) get_option('hw_library_page_id', 0);
        if ($stored_id > 0 && !is_admin()) {
            return;
        }
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path('library', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_library')) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[hearthwrite_library]']);
            }
            update_option('hw_library_page_id', (int) $existing->ID, true);
            if (function_exists('hw_boot_flag_set')) {
                hw_boot_flag_set('library_page_id', (int) $existing->ID);
            }
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => 'Library',
            'post_name' => 'library',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_library]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_library_page_id', (int) $page_id, true);
            if (function_exists('hw_boot_flag_set')) {
                hw_boot_flag_set('library_page_id', (int) $page_id);
            }
        }
    }
}
add_action('init', 'hw_library_ensure_page', 13);

add_action('rest_api_init', static function () {
    register_rest_route('hearthwrite/v1', '/library/continue', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => static function () {
            $reader = function_exists('hw_current_user_or_guest_key') ? hw_current_user_or_guest_key() : '';
            return rest_ensure_response([
                'items' => hw_library_continue_items($reader, 20),
            ]);
        },
    ]);
});

// Guest→login merge smoke helper (CLI / debug only).
if (!function_exists('hw_library_merge_smoke_note')) {
    function hw_library_merge_smoke_note() {
        return 'Verify: browse as guest with hw_guest_key cookie, open chapters, log in; continue list + shelf should use user_* key via hw_merge_reader_identity.';
    }
}

if (!function_exists('hw_library_guest_merge_smoke')) {
    /**
     * Static readiness check (no DB mutation). Returns ok + checklist.
     *
     * @return array{ok:bool,checks:array<string,bool>,note:string}
     */
    function hw_library_guest_merge_smoke() {
        $checks = [
            'merge_fn' => function_exists('hw_merge_reader_identity'),
            'reader_key_fn' => function_exists('hw_current_user_or_guest_key'),
            'continue_fn' => function_exists('hw_get_continue_reading_url'),
            'library_shortcode' => shortcode_exists('hearthwrite_library'),
            'interactions_table_helper' => function_exists('hw_table_name'),
        ];
        $ok = !in_array(false, $checks, true);
        return [
            'ok' => $ok,
            'checks' => $checks,
            'note' => hw_library_merge_smoke_note(),
        ];
    }
}
