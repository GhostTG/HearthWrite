<?php
/**
 * React Library island — continue + status shelves + history + custom lists.
 *
 * On by default. Disable with define('HW_LIBRARY_REACT', false).
 * QA: ?hw_ui=php|react (manage_options, or any logged-in user when WP_DEBUG).
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteLibraryStats.php';
require_once __DIR__ . '/HearthWriteReaderBookmarks.php';

if (!function_exists('hw_library_react_enabled')) {
    function hw_library_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_LIBRARY_REACT', 'hw_library_react_enabled');
        }
        if (defined('HW_LIBRARY_REACT')) {
            return (bool) HW_LIBRARY_REACT;
        }
        return (bool) apply_filters('hw_library_react_enabled', true);
    }
}

if (!function_exists('hw_library_react_shell_active')) {
    function hw_library_react_shell_active() {
        if (!hw_library_react_enabled()) {
            return false;
        }
        if (function_exists('hw_library_is_page') && hw_library_is_page()) {
            return true;
        }
        return is_page('library');
    }
}

if (!function_exists('hw_library_react_card_dto')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_library_react_card_dto($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_home_get_story_card_data')) {
            return null;
        }
        $data = hw_home_get_story_card_data($story_id);
        if (function_exists('hw_explore_card_dto_from_data')) {
            return hw_explore_card_dto_from_data(is_array($data) ? $data : null, $story_id);
        }
        return is_array($data) ? $data : null;
    }
}

if (!function_exists('hw_library_react_cards_from_ids')) {
    /**
     * @param list<int> $ids
     * @return list<array<string,mixed>>
     */
    function hw_library_react_cards_from_ids(array $ids, $limit = 80) {
        static $primed = [];
        $limit = max(1, min(120, (int) $limit));
        $ids = array_slice(array_values(array_unique(array_filter(array_map('absint', $ids)))), 0, $limit);
        $to_prime = array_values(array_filter($ids, static function ($id) use ($primed) { return !isset($primed[$id]); }));
        if ($to_prime) {
            if (function_exists('hw_discovery_prime_story_caches')) hw_discovery_prime_story_caches($to_prime, 'story');
            else { if (function_exists('_prime_post_caches')) _prime_post_caches($to_prime, true, true); if (function_exists('update_postmeta_cache')) update_postmeta_cache($to_prime); if (function_exists('update_object_term_cache')) update_object_term_cache($to_prime, 'story'); }
            foreach ($to_prime as $pid) $primed[$pid] = true;
        }
        $out = [];
        foreach ($ids as $sid) {
            $dto = hw_library_react_card_dto($sid);
            if (is_array($dto) && !empty($dto['id'])) $out[] = $dto;
        }
        return $out;
    }
}

if (!function_exists('hw_library_build_public_payload')) {
    /**
     * Cookie-aware library payload. No card_html.
     *
     * @return array<string,mixed>
     */
    function hw_library_build_public_payload() {
        global $wpdb;
        $reader = function_exists('hw_current_user_or_guest_key') ? sanitize_text_field((string) hw_current_user_or_guest_key()) : '';
        $shelf_defs = [
            'currently_reading' => __('Reading', 'default'),
            'want_to_read' => __('Want to read', 'default'),
            'completed' => __('Finished', 'default'),
            'on_hold' => __('On hold', 'default'),
            'dropped' => __('Dropped', 'default'),
        ];
        $cont_raw = [];
        $cont_seen = [];
        $shelf_ids = [];
        $follow_rows = [];
        $history_ids = [];
        if ($reader !== '' && function_exists('hw_table_name')) {
            $itbl = hw_table_name('hw_reader_interactions');
            if (hw_library_table_exists($itbl)) {
                $crows = $wpdb->get_results($wpdb->prepare("SELECT story_id, updated_at FROM %i WHERE reader_key=%s AND interaction_type='chapter_progress' AND story_id>0 ORDER BY updated_at DESC LIMIT 20", $itbl, $reader), ARRAY_A);
                foreach ($crows ?: [] as $r) { $sid = absint($r['story_id'] ?? 0); if ($sid > 0 && !isset($cont_seen[$sid])) { $cont_seen[$sid] = true; $cont_raw[] = ['story_id' => $sid, 'last_at' => (string) ($r['updated_at'] ?? '')]; } }
                $srows = $wpdb->get_results($wpdb->prepare("SELECT story_id, interaction_value FROM %i WHERE reader_key=%s AND interaction_type='reader_status' AND story_id>0 ORDER BY updated_at DESC LIMIT 500", $itbl, $reader), ARRAY_A);
                foreach ($srows ?: [] as $r) { $k = sanitize_key((string) ($r['interaction_value'] ?? '')); $sid = absint($r['story_id'] ?? 0); if (isset($shelf_defs[$k]) && $sid > 0) $shelf_ids[$k][] = $sid; }
                $frows = $wpdb->get_results($wpdb->prepare("SELECT story_id, updated_at FROM %i WHERE reader_key=%s AND interaction_type='follow' AND story_id>0 ORDER BY updated_at DESC LIMIT 200", $itbl, $reader), ARRAY_A);
                foreach ($frows ?: [] as $r) { $sid = absint($r['story_id'] ?? 0); if ($sid > 0) $follow_rows[$sid] = (string) ($r['updated_at'] ?? ''); }
            }
            if (count($cont_raw) < 12 && function_exists('hw_tracking_table')) {
                $stbl = hw_tracking_table('hw_tracking_state');
                if (hw_library_table_exists($stbl)) {
                    $trows = $wpdb->get_results($wpdb->prepare("SELECT story_id, MAX(last_opened_at) AS last_at FROM %i WHERE reader_key=%s AND story_id>0 GROUP BY story_id ORDER BY last_at DESC LIMIT 12", $stbl, $reader), ARRAY_A);
                    foreach ($trows ?: [] as $r) { $sid = absint($r['story_id'] ?? 0); if ($sid > 0 && !isset($cont_seen[$sid]) && count($cont_raw) < 12) { $cont_seen[$sid] = true; $cont_raw[] = ['story_id' => $sid, 'last_at' => (string) ($r['last_at'] ?? '')]; } }
                }
            }
            if (function_exists('hw_tracking_table')) {
                $etbl = hw_tracking_table('hw_tracking_events');
                if (hw_library_table_exists($etbl)) {
                    $hrows = $wpdb->get_col($wpdb->prepare("SELECT story_id FROM %i WHERE reader_key=%s AND event_type='open' AND story_id>0 GROUP BY story_id ORDER BY MAX(created_at) DESC LIMIT 80", $etbl, $reader));
                    $history_ids = array_values(array_filter(array_map('absint', is_array($hrows) ? $hrows : [])));
                }
            }
        }
        $raw_lists = function_exists('hw_get_user_custom_lists') ? hw_get_user_custom_lists() : [];
        $all_sids = array_merge(array_column($cont_raw, 'story_id'), $history_ids, array_keys($follow_rows));
        foreach ($shelf_ids as $sids) $all_sids = array_merge($all_sids, $sids);
        foreach ($raw_lists as $list) if (is_array($list)) $all_sids = array_merge($all_sids, array_map('absint', (array) ($list['stories'] ?? [])));
        $all_sids = array_values(array_unique(array_filter(array_map('absint', $all_sids))));
        if ($all_sids !== [] && function_exists('hw_discovery_prime_story_caches')) hw_discovery_prime_story_caches($all_sids, 'story');

        // Batch-fetch bookmarks + chapter progress maps for active/followed/continue stories.
        $bookmarks_by_story = ($reader !== '' && function_exists('hw_reader_bookmark_get_all_for_reader'))
            ? hw_reader_bookmark_get_all_for_reader($reader)
            : [];
        $update_candidate_ids = array_values(array_unique(array_merge(
            array_column($cont_raw, 'story_id'),
            $shelf_ids['currently_reading'] ?? [],
            $shelf_ids['want_to_read'] ?? [],
            $shelf_ids['on_hold'] ?? [],
            array_keys($follow_rows)
        )));
        $chapters_map = hw_library_batch_story_chapters_map($update_candidate_ids);
        if ($update_candidate_ids !== [] && $reader !== '' && function_exists('hw_prime_continue_reading_cache')) {
            hw_prime_continue_reading_cache($update_candidate_ids, $reader);
        }

        // Batch-fetch reader completion/milestone fraction per (story_id, chapter_id) from hw_tracking_state.
        $state_frac_map = [];
        if ($reader !== '' && $update_candidate_ids !== [] && function_exists('hw_tracking_table')) {
            $stbl = hw_tracking_table('hw_tracking_state');
            if (hw_library_table_exists($stbl)) {
                $ph = implode(',', array_fill(0, count($update_candidate_ids), '%d'));
                $st_params = array_merge([$stbl, $reader], $update_candidate_ids);
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() placeholder list built with array_fill('%d'); all values bound via prepare().
                $st_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT story_id, chapter_id, completed, milestone_reached FROM %i WHERE reader_key = %s AND story_id IN ({$ph})",
                    $st_params
                ), ARRAY_A);
                // phpcs:enable
                foreach ($st_rows ?: [] as $sr) {
                    $key_sc = ((int) $sr['story_id']) . ':' . ((int) $sr['chapter_id']);
                    if (!empty($sr['completed'])) {
                        $state_frac_map[$key_sc] = 1.0;
                    } elseif (!empty($sr['milestone_reached'])) {
                        $state_frac_map[$key_sc] = min(0.95, max(0.0, ((int) $sr['milestone_reached']) / 100.0));
                    }
                }
            }
        }

        // Helper computing canonical floor progress + unread count for any candidate story.
        $progress_for = static function (int $sid) use ($chapters_map, $state_frac_map, $follow_rows): array {
            $ch_list = $chapters_map[$sid] ?? [];
            $ch_ids = array_column($ch_list, 'id');
            $last_ch = function_exists('hw_get_last_read_chapter_id') ? absint(hw_get_last_read_chapter_id($sid)) : 0;
            $frac = $last_ch > 0 ? (float) ($state_frac_map[$sid . ':' . $last_ch] ?? 0.0) : 0.0;
            $calc = function_exists('hw_library_compute_progress_from_ids')
                ? hw_library_compute_progress_from_ids($last_ch, $ch_ids, $frac)
                : ['progress_pct' => 0, 'chapters_read' => 0, 'total_chapters' => count($ch_ids), 'unread_chapters' => 0, 'next_unread_id' => 0, 'chapter_ord' => 0];
            $latest = $ch_list !== [] ? $ch_list[count($ch_list) - 1] : null;
            $unread = (int) $calc['unread_chapters'];
            $next_id = (int) $calc['next_unread_id'];
            // If reader followed the story but hasn't opened a chapter yet, only count chapters published since follow.
            if ($last_ch <= 0 && isset($follow_rows[$sid]) && $follow_rows[$sid] !== '') {
                $follow_ts = strtotime($follow_rows[$sid]);
                $new_since = 0;
                $first_new_id = 0;
                foreach ($ch_list as $ch) {
                    $cts = strtotime((string) ($ch['date_gmt'] ?? '') . ' UTC');
                    if ($follow_ts && $cts && $cts > $follow_ts) {
                        $new_since++;
                        if ($first_new_id === 0) {
                            $first_new_id = (int) $ch['id'];
                        }
                    }
                }
                $unread = $new_since;
                $next_id = $first_new_id;
            }
            return [
                'progress_pct' => (int) $calc['progress_pct'],
                'total_chapters' => (int) $calc['total_chapters'],
                'unread_chapters' => $unread,
                'next_unread_url' => $next_id > 0 ? (string) get_permalink($next_id) : '',
                'latest_chapter_id' => $latest ? (int) $latest['id'] : 0,
                'latest_chapter_title' => $latest ? (string) $latest['title'] : '',
                'latest_chapter_at' => $latest ? (string) $latest['date_gmt'] : '',
                'latest_chapter_url' => $latest ? (string) get_permalink((int) $latest['id']) : '',
            ];
        };

        $continue = [];
        foreach ($cont_raw as $raw) {
            $sid = (int) ($raw['story_id'] ?? 0);
            if ($sid <= 0 || get_post_type($sid) !== 'story') continue;
            $card = function_exists('hw_home_build_fast_continue_card')
                ? hw_home_build_fast_continue_card($sid, (string) ($raw['last_at'] ?? ''))
                : (function_exists('hw_home_build_continue_card') ? hw_home_build_continue_card($sid, (string) ($raw['last_at'] ?? '')) : null);
            if (is_array($card) && !empty($card['id'])) {
                $pinfo = $progress_for($sid);
                $card['progress'] = $pinfo['progress_pct'];
                $card['total_chapters'] = $pinfo['total_chapters'];
                $card['unread_chapters'] = $pinfo['unread_chapters'];
                $card['next_unread_url'] = $pinfo['next_unread_url'];
                $card['latest_chapter_title'] = $pinfo['latest_chapter_title'];
                $card['latest_chapter_at'] = $pinfo['latest_chapter_at'];
                if (isset($bookmarks_by_story[(string) $sid])) {
                    $card['bookmark'] = $bookmarks_by_story[(string) $sid];
                }
                $continue[] = $card;
            }
        }

        // Build Updates feed (followed + active reading stories sorted by latest chapter release).
        $updates = [];
        $update_pool_ids = array_values(array_unique(array_merge(
            array_keys($follow_rows),
            $shelf_ids['currently_reading'] ?? [],
            array_column($cont_raw, 'story_id')
        )));
        $dropped_set = array_fill_keys($shelf_ids['dropped'] ?? [], true);
        foreach ($update_pool_ids as $sid) {
            if ($sid <= 0 || isset($dropped_set[$sid]) || get_post_type($sid) !== 'story' || get_post_status($sid) !== 'publish') {
                continue;
            }
            $pinfo = $progress_for($sid);
            if ($pinfo['latest_chapter_id'] <= 0) {
                continue;
            }
            $dto = hw_library_react_card_dto($sid);
            if (!is_array($dto) || empty($dto['id'])) {
                continue;
            }
            $updates[] = [
                'story' => $dto,
                'unread_chapters' => $pinfo['unread_chapters'],
                'total_chapters' => $pinfo['total_chapters'],
                'progress' => $pinfo['progress_pct'],
                'latest_chapter_id' => $pinfo['latest_chapter_id'],
                'latest_chapter_title' => $pinfo['latest_chapter_title'],
                'latest_chapter_at' => $pinfo['latest_chapter_at'],
                'read_url' => $pinfo['next_unread_url'] !== '' ? $pinfo['next_unread_url'] : ($pinfo['latest_chapter_url'] ?: (string) ($dto['url'] ?? '')),
                'bookmark' => $bookmarks_by_story[(string) $sid] ?? null,
            ];
        }
        usort($updates, static function ($a, $b) {
            $ua = (int) ($a['unread_chapters'] ?? 0) > 0 ? 1 : 0;
            $ub = (int) ($b['unread_chapters'] ?? 0) > 0 ? 1 : 0;
            if ($ua !== $ub) {
                return $ub <=> $ua;
            }
            return strcmp((string) ($b['latest_chapter_at'] ?? ''), (string) ($a['latest_chapter_at'] ?? ''));
        });
        $updates = array_slice($updates, 0, 50);

        $shelves = [];
        foreach ($shelf_defs as $key => $title) {
            $shelves[] = ['id' => $key, 'title' => $title, 'stories' => hw_library_react_cards_from_ids($shelf_ids[$key] ?? [], 80)];
        }
        $lists = [];
        foreach ($raw_lists as $list) {
            if (!is_array($list)) continue;
            $story_ids = array_map('absint', (array) ($list['stories'] ?? []));
            $raw_id = (int) ($list['raw_id'] ?? (function_exists('hw_parse_custom_list_id') ? hw_parse_custom_list_id($list['id'] ?? '') : 0));
            $lists[] = [
                'id' => (string) ($list['id'] ?? ''),
                'raw_id' => $raw_id,
                'title' => (string) ($list['label'] ?? ''),
                'description' => (string) ($list['description'] ?? ''),
                'is_public' => !empty($list['is_public']),
                'share_url' => (string) ($list['share_url'] ?? (function_exists('hw_custom_list_share_url') ? hw_custom_list_share_url($raw_id) : '')),
                'notes' => (object) (is_array($list['notes'] ?? null) ? $list['notes'] : []),
                'stories' => hw_library_react_cards_from_ids($story_ids, 40),
            ];
        }
        $nav_urls = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];
        return [
            'continue_items' => $continue,
            'updates' => $updates,
            'bookmarks' => (object) $bookmarks_by_story,
            'shelves' => $shelves,
            'history' => hw_library_react_cards_from_ids($history_ids, 80),
            'lists' => $lists,
            'weekly_stats' => hw_library_build_weekly_stats($reader, $shelves),
            'activity_history' => hw_library_build_activity_history(),
            'explore_url' => !empty($nav_urls['explore']) ? (string) $nav_urls['explore'] : home_url('/explore/'),
            'flags' => ['react_enabled' => hw_library_react_enabled(), 'generated_at' => gmdate('c'), 'logged_in' => is_user_logged_in()],
        ];
    }
}

if (!function_exists('hw_library_prepare_react_island_assets')) {
    function hw_library_prepare_react_island_assets() {
        wp_dequeue_style('hw-library');
        wp_dequeue_script('hw-library');

        if (function_exists('hw_library_react_shell_active') && hw_library_react_shell_active()) {
            $shell_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteLibraryReactShell.css';
            if (is_readable($shell_css)) {
                wp_enqueue_style(
                    'kchw-hw-library-react-shell',
                    trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteLibraryReactShell.css',
                    [],
                    (string) filemtime($shell_css)
                );
            }
        }

        wp_register_script('hw-library-boot', false, [], null, true);
        wp_enqueue_script('hw-library-boot');

        $nav_urls = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];
        $boot = [
            'restLibrary' => rest_url('hw/v1/library'),
            'restUrl' => rest_url(),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'restNonce' => wp_create_nonce('wp_rest'),
            'assetBase' => function_exists('hw_frontend_app_uri') ? hw_frontend_app_uri() : '',
            'exploreUrl' => !empty($nav_urls['explore']) ? (string) $nav_urls['explore'] : home_url('/explore/'),
            'homeUrl' => home_url('/'),
        ];
        wp_add_inline_script('hw-library-boot', 'window.HearthwriteLibrary=' . wp_json_encode($boot) . ';', 'before');

        return function_exists('hw_frontend_enqueue_island') && hw_frontend_enqueue_island('library');
    }
}

if (!function_exists('hw_library_render_react_island_markup')) {
    function hw_library_render_react_island_markup() {
        $enqueued = wp_script_is('hw-island-library', 'enqueued');
        $html = '<div id="hw-library-root" class="hw-library-react-root" data-hw-library="react"></div>';
        if (!$enqueued && current_user_can('manage_options')) {
            $html .= '<p class="hw-library-app__status">Hearthwrite Library React island assets missing. Run <code>npm run build</code> in <code>frontend/</code>.</p>';
        }
        return $html;
    }
}

if (!function_exists('hw_library_render_react_island')) {
    function hw_library_render_react_island() {
        hw_library_prepare_react_island_assets();
        return hw_library_render_react_island_markup();
    }
}

add_filter('body_class', static function ($classes) {
    if (!function_exists('hw_library_react_shell_active') || !hw_library_react_shell_active()) {
        return $classes;
    }
    $classes[] = 'hw-library-react';
    $classes[] = 'hw-library-react-shell';
    $classes[] = 'hw-hide-entry-title';
    $classes[] = 'content-style-unboxed';
    $classes = array_values(array_diff($classes, ['content-style-boxed']));
    return $classes;
}, 100);

add_filter('template_include', static function ($template) {
    if (!function_exists('hw_library_react_shell_active') || !hw_library_react_shell_active()) {
        return $template;
    }
    $custom = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/library-react-shell.php';
    return is_readable($custom) ? $custom : $template;
}, 99);

add_action('wp_enqueue_scripts', static function () {
    if (!function_exists('hw_library_react_shell_active') || !hw_library_react_shell_active()) {
        return;
    }
    hw_library_prepare_react_island_assets();
}, 40);

/**
 * Kick the Library REST payload fetch during <head> so it overlaps CSS/JS
 * instead of waiting for the React island bundle to boot.
 */
add_action('wp_head', static function () {
    if (!function_exists('hw_library_react_shell_active') || !hw_library_react_shell_active()) {
        return;
    }
    $nonce = wp_create_nonce('wp_rest');
    $base = rest_url('hw/v1/library');
    $authed = add_query_arg('_wpnonce', $nonce, $base);
    echo '<link rel="preload" href="' . esc_url($authed) . '" as="fetch" crossorigin="use-credentials">' . "\n";
    $js = '(function(){var h={Accept:"application/json","X-WP-Nonce":' . wp_json_encode($nonce) . '};'
        . 'var p=fetch(' . wp_json_encode($authed) . ',{credentials:"include",headers:h})'
        . '.then(function(r){if(!r.ok)throw new Error("library "+r.status);return r.json();})'
        . '.then(function(d){return{ok:true,data:d};},function(e){return{ok:false,err:e};});'
        . 'window.__hwLibraryPrefetch={url:' . wp_json_encode($base) . ',promise:p};})();';
    echo '<script id="hw-library-payload-prefetch">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}, 2);

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/library', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function () {
            if (!function_exists('hw_library_build_public_payload')) {
                return new WP_Error('hw_library_missing', __('Library payload unavailable', 'default'), ['status' => 500]);
            }
            $response = new WP_REST_Response(hw_library_build_public_payload(), 200);
            $response->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
            $response->header('Pragma', 'no-cache');
            $response->header('Vary', 'Cookie');
            return $response;
        },
        'permission_callback' => '__return_true',
    ]);
});
