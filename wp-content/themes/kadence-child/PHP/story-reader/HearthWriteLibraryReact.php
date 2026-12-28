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

if (!function_exists('hw_library_table_exists')) {
    function hw_library_table_exists($table) {
        $table = (string) $table;
        if ($table === '') return false;
        if (function_exists('hw_table_exists')) return (bool) hw_table_exists($table);
        static $tables = [];
        if (isset($tables[$table])) return $tables[$table];
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        return $tables[$table] = (is_string($found) && $found === $table);
    }
}

if (!function_exists('hw_library_sum_chapter_word_counts')) {
    /**
     * Sum chapter word counts via SQL SUM over hw_chapter_word_count with safe fallback.
     *
     * @param list<int> $chapter_ids
     * @return int
     */
    function hw_library_sum_chapter_word_counts(array $chapter_ids) {
        global $wpdb;
        $ids = array_values(array_unique(array_filter(array_map('absint', $chapter_ids))));
        if ($ids === []) return 0;
        $total = 0;
        $missing = [];
        foreach (array_chunk($ids, 250) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '%d'));
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- IN placeholders bound via $chunk.
            $agg = $wpdb->get_row($wpdb->prepare("SELECT SUM(CAST(pm.meta_value AS UNSIGNED)) AS words, COUNT(DISTINCT pm.post_id) AS cnt FROM {$wpdb->postmeta} pm WHERE pm.meta_key = 'hw_chapter_word_count' AND pm.post_id IN ({$ph})", $chunk), ARRAY_A);
            $total += max(0, (int) ($agg['words'] ?? 0));
            if ((int) ($agg['cnt'] ?? 0) < count($chunk)) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $present = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'hw_chapter_word_count' AND post_id IN ({$ph})", $chunk)));
                $missing = array_merge($missing, array_diff($chunk, $present));
            }
        }
        if ($missing !== []) {
            $fallback_ids = array_slice(array_values(array_unique($missing)), 0, 20);
            if (function_exists('_prime_post_caches')) _prime_post_caches($fallback_ids, false, true);
            foreach ($fallback_ids as $cid) {
                $wc = str_word_count(wp_strip_all_tags((string) get_post_field('post_content', $cid)));
                $total += max(0, $wc);
            }
        }
        return $total;
    }
}

if (!function_exists('hw_library_invalidate_weekly_stats_cache')) {
    function hw_library_invalidate_weekly_stats_cache($story_id = 0, $chapter_id = 0, $reader_key = '') {
        $rk = is_string($reader_key) && $reader_key !== '' ? $reader_key : (function_exists('hw_current_user_or_guest_key') ? (string) hw_current_user_or_guest_key() : '');
        if ($rk !== '') delete_transient('hw_lib_weekly_' . md5($rk));
    }
    add_action('hw_tracking_chapter_completed', 'hw_library_invalidate_weekly_stats_cache', 10, 3);
    add_action('hw_tracking_chapter_opened', 'hw_library_invalidate_weekly_stats_cache', 10, 3);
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

if (!function_exists('hw_library_build_weekly_stats')) {
    /**
     * Weekly reading activity, streak, and Reader Path summary for the Library dashboard.
     *
     * @param string $reader
     * @param list<array<string,mixed>> $shelves
     * @return array<string,mixed>
     */
    function hw_library_build_weekly_stats($reader, array $shelves) {
        $uid = get_current_user_id();
        $stories_completed = 0;
        foreach ($shelves as $sh) {
            if (($sh['id'] ?? '') === 'completed' && is_array($sh['stories'] ?? null)) {
                $stories_completed = count($sh['stories']);
                break;
            }
        }
        $cache_key = $reader !== '' ? ('hw_lib_weekly_' . md5((string) $reader)) : '';
        if ($cache_key !== '') {
            $cached = get_transient($cache_key);
            if (is_array($cached)) {
                $cached['stories_completed'] = $stories_completed;
                return $cached;
            }
        }

        $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $minutes_by_day = [];
        foreach ($days as $d) {
            $minutes_by_day[] = ['label' => $d, 'minutes' => 0, 'active' => false];
        }

        $streak_current = 0;
        $streak_best = 0;
        $streak_freezes = 0;
        if ($uid > 0 && function_exists('hw_streak_get_status')) {
            $st = hw_streak_get_status($uid, 'read');
            if (is_array($st)) {
                $streak_current = max(0, (int) ($st['current'] ?? 0));
                $streak_best = max($streak_current, (int) ($st['longest'] ?? 0));
                $streak_freezes = max(0, (int) ($st['freezes'] ?? 0));
            }
        }

        $chapters_week = 0;
        $words_week = 0;
        $minutes_total = 0;
        $week_start = gmdate('Y-m-d 00:00:00', strtotime('monday this week'));

        global $wpdb;
        if ($reader !== '' && function_exists('hw_tracking_table')) {
            // 1. Real daily reading minutes from hw_tracking_sessions (Mon–Sun this week).
            $sess_tbl = hw_tracking_table('hw_tracking_sessions');
            if (hw_library_table_exists($sess_tbl)) {
                $sess_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT DATE(last_activity_at) AS d, SUM(seconds_spent) AS secs
                     FROM %i
                     WHERE reader_key = %s AND last_activity_at >= %s
                     GROUP BY DATE(last_activity_at)",
                    $sess_tbl,
                    $reader,
                    $week_start
                ), ARRAY_A);
                foreach ($sess_rows ?: [] as $sr) {
                    $ts = strtotime((string) ($sr['d'] ?? ''));
                    if ($ts === false) {
                        continue;
                    }
                    $dow = ((int) gmdate('N', $ts)) - 1;
                    if (isset($minutes_by_day[$dow])) {
                        $mins = max(1, (int) round(((int) ($sr['secs'] ?? 0)) / 60));
                        $minutes_by_day[$dow]['minutes'] += $mins;
                        $minutes_by_day[$dow]['active'] = true;
                        $minutes_total += $mins;
                    }
                }
            }

            // 2. Real chapters & words read this week from hw_tracking_state.
            $state_tbl = hw_tracking_table('hw_tracking_state');
            if (hw_library_table_exists($state_tbl)) {
                $ch_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT chapter_id, active_seconds, updated_at
                     FROM %i
                     WHERE reader_key = %s AND updated_at >= %s AND chapter_id > 0",
                    $state_tbl,
                    $reader,
                    $week_start
                ), ARRAY_A);
                $seen_ch = [];
                foreach ($ch_rows ?: [] as $cr) {
                    $cid = (int) ($cr['chapter_id'] ?? 0);
                    if ($cid <= 0 || isset($seen_ch[$cid])) {
                        continue;
                    }
                    $seen_ch[$cid] = true;
                    $chapters_week++;
                    if ($minutes_total === 0) {
                        $secs = max(60, (int) ($cr['active_seconds'] ?? 0));
                        $ts = strtotime((string) ($cr['updated_at'] ?? ''));
                        $dow = $ts !== false ? (((int) gmdate('N', $ts)) - 1) : (((int) gmdate('N')) - 1);
                        if (isset($minutes_by_day[$dow])) {
                            $mins = max(1, (int) round($secs / 60));
                            $minutes_by_day[$dow]['minutes'] += $mins;
                            $minutes_by_day[$dow]['active'] = true;
                            $minutes_total += $mins;
                        }
                    }
                }
                if ($seen_ch !== []) {
                    $words_week = hw_library_sum_chapter_word_counts(array_keys($seen_ch));
                }
            }
        }

        $xp = ($uid > 0 && function_exists('hw_progression_get_xp'))
            ? max(0, (int) hw_progression_get_xp($uid, 'reader'))
            : 0;
        $ranks = [
            ['min' => 0, 'tier' => 'Tier I', 'name' => 'Wayfarer', 'next' => 'Page Turner', 'cap' => 500],
            ['min' => 500, 'tier' => 'Tier II', 'name' => 'Page Turner', 'next' => 'Lantern Bearer', 'cap' => 1500],
            ['min' => 1500, 'tier' => 'Tier III', 'name' => 'Lantern Bearer', 'next' => 'Archivist', 'cap' => 3000],
            ['min' => 3000, 'tier' => 'Tier IV', 'name' => 'Archivist', 'next' => 'Chronicler', 'cap' => 6000],
            ['min' => 6000, 'tier' => 'Tier V', 'name' => 'Chronicler', 'next' => 'Hearthkeeper', 'cap' => 12000],
        ];
        $cur_rank = $ranks[0];
        foreach ($ranks as $r) {
            if ($xp >= $r['min']) {
                $cur_rank = $r;
            }
        }
        $xp_to_next = max(0, $cur_rank['cap'] - $xp);
        $seal_target = 25;
        $seal_current = min($seal_target, $chapters_week > 0 ? $chapters_week : $stories_completed);

        // All-time reading totals + 84-day reading heatmap + most read stories + top genres
        $all_time_minutes = $minutes_total;
        $all_time_chapters = $chapters_week;
        $all_time_words = $words_week;
        $heatmap_map = [];
        $most_read = [];
        $heat_start = gmdate('Y-m-d 00:00:00', strtotime('-181 days'));

        $build_most_read = static function (array $rows) {
            $ids = array_values(array_filter(array_map('absint', array_column($rows, 'story_id'))));
            if ($ids !== [] && function_exists('hw_discovery_prime_story_caches')) {
                hw_discovery_prime_story_caches($ids, 'story');
            }
            $out = [];
            foreach ($rows as $mr) {
                $sid = (int) ($mr['story_id'] ?? 0);
                if ($sid <= 0 || get_post_type($sid) !== 'story') continue;
                $dto = hw_library_react_card_dto($sid);
                $out[] = [
                    'id' => $sid, 'title' => (string) ($dto['title'] ?? get_the_title($sid)),
                    'author' => (string) ($dto['author'] ?? ''), 'cover' => (string) ($dto['cover'] ?? ''),
                    'url' => (string) ($dto['url'] ?? get_permalink($sid)),
                    'minutes' => max(1, (int) round(((int) ($mr['secs'] ?? 0)) / 60)),
                    'chapters' => max(1, (int) ($mr['chs'] ?? 0)),
                ];
            }
            return $out;
        };

        if ($reader !== '' && function_exists('hw_tracking_table')) {
            $sess_tbl = hw_tracking_table('hw_tracking_sessions');
            if (hw_library_table_exists($sess_tbl)) {
                $total_secs = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(seconds_spent), 0) FROM %i WHERE reader_key = %s", $sess_tbl, $reader));
                $all_time_minutes = max($all_time_minutes, (int) round($total_secs / 60));
                $hm_rows = $wpdb->get_results($wpdb->prepare("SELECT DATE(last_activity_at) AS d, SUM(seconds_spent) AS secs FROM %i WHERE reader_key = %s AND last_activity_at >= %s GROUP BY DATE(last_activity_at)", $sess_tbl, $reader, $heat_start), ARRAY_A);
                foreach ($hm_rows ?: [] as $hr) {
                    $dk = (string) ($hr['d'] ?? '');
                    if ($dk !== '') $heatmap_map[$dk] = ($heatmap_map[$dk] ?? 0) + max(1, (int) round(((int) ($hr['secs'] ?? 0)) / 60));
                }
                $mr_rows = $wpdb->get_results($wpdb->prepare("SELECT story_id, SUM(seconds_spent) AS secs, SUM(chapters_opened) AS chs FROM %i WHERE reader_key = %s AND story_id > 0 GROUP BY story_id ORDER BY secs DESC, chs DESC LIMIT 5", $sess_tbl, $reader), ARRAY_A);
                $most_read = $build_most_read($mr_rows ?: []);
            }
            $state_tbl = hw_tracking_table('hw_tracking_state');
            if (hw_library_table_exists($state_tbl)) {
                $all_cids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT chapter_id FROM %i WHERE reader_key = %s AND chapter_id > 0 LIMIT 500", $state_tbl, $reader));
                if (is_array($all_cids) && $all_cids !== []) {
                    $all_time_chapters = max($all_time_chapters, count($all_cids));
                    $all_time_words = max($all_time_words, hw_library_sum_chapter_word_counts($all_cids));
                }
                $st_days = $wpdb->get_results($wpdb->prepare("SELECT DATE(updated_at) AS d, COUNT(DISTINCT chapter_id) AS chs, SUM(active_seconds) AS secs FROM %i WHERE reader_key = %s AND updated_at >= %s GROUP BY DATE(updated_at)", $state_tbl, $reader, $heat_start), ARRAY_A);
                foreach ($st_days ?: [] as $sd) {
                    $dk = (string) ($sd['d'] ?? '');
                    if ($dk !== '' && empty($heatmap_map[$dk])) {
                        $heatmap_map[$dk] = max(1, max((int) round(((int) ($sd['secs'] ?? 0)) / 60), (int) ($sd['chs'] ?? 1) * 2));
                    }
                }
                if ($most_read === []) {
                    $mr_st = $wpdb->get_results($wpdb->prepare("SELECT story_id, COUNT(DISTINCT chapter_id) AS chs, SUM(active_seconds) AS secs FROM %i WHERE reader_key = %s AND story_id > 0 GROUP BY story_id ORDER BY chs DESC, secs DESC LIMIT 5", $state_tbl, $reader), ARRAY_A);
                    $most_read = $build_most_read($mr_st ?: []);
                }
            }
        }

        // Build contiguous 182-day (26-week) heatmap array oldest -> today
        $heatmap = [];
        for ($offset = 181; $offset >= 0; $offset--) {
            $d_str = gmdate('Y-m-d', strtotime("-{$offset} days"));
            $mins = (int) ($heatmap_map[$d_str] ?? 0);
            $level = 0;
            if ($mins >= 45) {
                $level = 4;
            } elseif ($mins >= 20) {
                $level = 3;
            } elseif ($mins >= 8) {
                $level = 2;
            } elseif ($mins > 0) {
                $level = 1;
            }
            $heatmap[] = [
                'date' => $d_str,
                'minutes' => $mins,
                'level' => $level,
            ];
        }

        $genre_tally = [];
        $tag_tally = [];
        $seen_story_ids = [];
        foreach ($shelves as $sh) {
            $sh_stories = is_array($sh['stories'] ?? null) ? $sh['stories'] : [];
            foreach ($sh_stories as $st) {
                $sid = (int) ($st['id'] ?? 0);
                if ($sid <= 0 || isset($seen_story_ids[$sid])) {
                    continue;
                }
                $seen_story_ids[$sid] = true;
                $g = trim((string) ($st['genre'] ?? ''));
                if ($g !== '') {
                    $genre_tally[$g] = ($genre_tally[$g] ?? 0) + 1;
                }
                if (taxonomy_exists('story_tag')) {
                    $terms = get_the_terms($sid, 'story_tag');
                    if (is_array($terms)) {
                        foreach ($terms as $t) {
                            $tn = trim((string) $t->name);
                            if ($tn !== '') {
                                $tag_tally[$tn] = ($tag_tally[$tn] ?? 0) + 1;
                            }
                        }
                    }
                }
            }
        }
        arsort($genre_tally);
        $top_genres = [];
        foreach (array_slice($genre_tally, 0, 5, true) as $g_name => $g_cnt) {
            $top_genres[] = ['name' => (string) $g_name, 'count' => (int) $g_cnt];
        }
        arsort($tag_tally);
        $top_tags = [];
        foreach (array_slice($tag_tally, 0, 6, true) as $t_name => $t_cnt) {
            $top_tags[] = ['name' => (string) $t_name, 'count' => (int) $t_cnt];
        }

        $result = [
            'minutes_total' => $minutes_total,
            'minutes_delta_pct' => null,
            'minutes_by_day' => $minutes_by_day,
            'streak_current' => $streak_current,
            'streak_best' => $streak_best,
            'streak_freezes' => $streak_freezes,
            'chapters_week' => $chapters_week,
            'words_week' => $words_week,
            'stories_completed' => $stories_completed,
            'all_time_minutes' => $all_time_minutes,
            'all_time_chapters' => $all_time_chapters,
            'all_time_words' => $all_time_words,
            'heatmap' => $heatmap,
            'most_read' => $most_read,
            'top_genres' => $top_genres,
            'top_tags' => $top_tags,
            'reader_path' => [
                'tier_label' => 'Hearthside · ' . $cur_rank['tier'],
                'rank_name' => $cur_rank['name'],
                'xp' => $xp,
                'next_rank_name' => $cur_rank['next'],
                'xp_to_next' => $xp_to_next,
                'seal_label' => 'Next Seal: ' . $cur_rank['next'],
                'seal_current' => $seal_current,
                'seal_target' => $seal_target,
            ],
        ];
        if ($cache_key !== '') {
            set_transient($cache_key, $result, 5 * MINUTE_IN_SECONDS);
        }
        return $result;
    }
}

if (!function_exists('hw_library_build_activity_history')) {
    /**
     * Chronological history of the logged-in user's posts, comments, and reviews.
     *
     * @return list<array<string,mixed>>
     */
    function hw_library_build_activity_history() {
        $uid = get_current_user_id();
        if ($uid <= 0) {
            return [];
        }
        if (function_exists('cache_users')) {
            cache_users([$uid]);
        }
        global $wpdb;
        $items = [];

        // 1. Story Reviews (hw_story_reviews)
        $revs = [];
        if (function_exists('hw_review_store_table')) {
            $rev_tbl = hw_review_store_table();
            if (hw_library_table_exists($rev_tbl)) {
                $revs = (array) $wpdb->get_results($wpdb->prepare(
                    "SELECT review_id, story_id, rating_overall, review_html, created_at
                     FROM %i WHERE user_id = %d ORDER BY created_at DESC LIMIT 30",
                    $rev_tbl,
                    $uid
                ), ARRAY_A);
            }
        }
        // 4. WordPress Chapter / Story Comments (fetched before priming posts so titles/permalinks batch)
        $wp_comments = get_comments([
            'user_id' => $uid,
            'status' => 'approve',
            'number' => 30,
            'orderby' => 'comment_date_gmt',
            'order' => 'DESC',
        ]);
        $prime_post_ids = [];
        foreach ($revs as $r) {
            $sid = absint($r['story_id'] ?? 0);
            if ($sid > 0) $prime_post_ids[] = $sid;
        }
        if (is_array($wp_comments)) {
            foreach ($wp_comments as $wc) {
                $pid = absint($wc->comment_post_ID);
                if ($pid > 0) $prime_post_ids[] = $pid;
            }
        }
        $prime_post_ids = array_values(array_unique($prime_post_ids));
        if ($prime_post_ids !== [] && function_exists('_prime_post_caches')) {
            _prime_post_caches($prime_post_ids, false, true);
        }
        foreach ($revs as $r) {
            $sid = (int) ($r['story_id'] ?? 0);
            $stitle = $sid > 0 ? (string) get_the_title($sid) : __('Story review', 'default');
            $excerpt = wp_trim_words(wp_strip_all_tags((string) ($r['review_html'] ?? '')), 30, '…');
            $items[] = [
                'id' => 'rev:' . (int) ($r['review_id'] ?? 0),
                'kind' => 'review',
                'title' => $stitle,
                'context' => __('Story review', 'default'),
                'excerpt' => $excerpt,
                'rating' => (float) ($r['rating_overall'] ?? 0),
                'url' => $sid > 0 ? (string) get_permalink($sid) : '',
                'created_at' => (string) ($r['created_at'] ?? ''),
            ];
        }

        // 2. Social / Community Posts (hw_social_posts)
        $posts_tbl = $wpdb->prefix . 'hw_social_posts';
        $comm_tbl = $wpdb->prefix . 'hw_social_communities';
        if (hw_library_table_exists($posts_tbl)) {
            $has_comm = hw_library_table_exists($comm_tbl);
            $prows = $has_comm
                ? $wpdb->get_results($wpdb->prepare(
                    "SELECT p.id, p.body, p.community_id, p.created_at, c.name AS comm_name, c.slug AS comm_slug
                     FROM %i p LEFT JOIN %i c ON c.id = p.community_id
                     WHERE p.author_id = %d AND p.status = 'visible' ORDER BY p.created_at DESC LIMIT 30",
                    $posts_tbl,
                    $comm_tbl,
                    $uid
                ), ARRAY_A)
                : $wpdb->get_results($wpdb->prepare(
                    "SELECT id, body, community_id, created_at FROM %i
                     WHERE author_id = %d AND status = 'visible' ORDER BY created_at DESC LIMIT 30",
                    $posts_tbl,
                    $uid
                ), ARRAY_A);
            foreach ($prows ?: [] as $p) {
                $pid = (int) ($p['id'] ?? 0);
                $cname = trim((string) ($p['comm_name'] ?? ''));
                $cslug = trim((string) ($p['comm_slug'] ?? ''));
                $url = $cslug !== '' ? add_query_arg('hw_community', $cslug, home_url('/communities/')) : home_url('/social/');
                $excerpt = wp_trim_words(wp_strip_all_tags((string) ($p['body'] ?? '')), 30, '…');
                $items[] = [
                    'id' => 'post:' . $pid,
                    'kind' => 'post',
                    'title' => $cname !== '' ? $cname : __('Community post', 'default'),
                    'context' => $cname !== '' ? __('Community post', 'default') : __('Social feed', 'default'),
                    'excerpt' => $excerpt,
                    'rating' => null,
                    'url' => $url,
                    'created_at' => (string) ($p['created_at'] ?? ''),
                ];
            }
        }

        // 3. Social Comments (hw_social_comments)
        $scomm_tbl = $wpdb->prefix . 'hw_social_comments';
        if (hw_library_table_exists($scomm_tbl)) {
            $scrows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, post_id, body, created_at FROM %i
                 WHERE author_id = %d AND status = 'visible' ORDER BY created_at DESC LIMIT 30",
                $scomm_tbl,
                $uid
            ), ARRAY_A);
            foreach ($scrows ?: [] as $sc) {
                $items[] = [
                    'id' => 'scomm:' . (int) ($sc['id'] ?? 0),
                    'kind' => 'comment',
                    'title' => __('Discussion reply', 'default'),
                    'context' => __('Community comment', 'default'),
                    'excerpt' => wp_trim_words(wp_strip_all_tags((string) ($sc['body'] ?? '')), 30, '…'),
                    'rating' => null,
                    'url' => home_url('/social/'),
                    'created_at' => (string) ($sc['created_at'] ?? ''),
                ];
            }
        }

        if (is_array($wp_comments)) {
            foreach ($wp_comments as $wc) {
                $pid = (int) $wc->comment_post_ID;
                $items[] = [
                    'id' => 'wpcomm:' . (int) $wc->comment_ID,
                    'kind' => 'comment',
                    'title' => $pid > 0 ? (string) get_the_title($pid) : __('Comment', 'default'),
                    'context' => __('Chapter / Story comment', 'default'),
                    'excerpt' => wp_trim_words(wp_strip_all_tags((string) $wc->comment_content), 30, '…'),
                    'rating' => null,
                    'url' => (string) get_comment_link($wc),
                    'created_at' => (string) $wc->comment_date_gmt,
                ];
            }
        }

        usort($items, static function ($a, $b) {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
        return array_slice($items, 0, 80);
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
        $history_ids = [];
        if ($reader !== '' && function_exists('hw_table_name')) {
            $itbl = hw_table_name('hw_reader_interactions');
            if (hw_library_table_exists($itbl)) {
                $crows = $wpdb->get_results($wpdb->prepare("SELECT story_id, updated_at FROM %i WHERE reader_key=%s AND interaction_type='chapter_progress' AND story_id>0 ORDER BY updated_at DESC LIMIT 12", $itbl, $reader), ARRAY_A);
                foreach ($crows ?: [] as $r) { $sid = absint($r['story_id'] ?? 0); if ($sid > 0 && !isset($cont_seen[$sid])) { $cont_seen[$sid] = true; $cont_raw[] = ['story_id' => $sid, 'last_at' => (string) ($r['updated_at'] ?? '')]; } }
                $srows = $wpdb->get_results($wpdb->prepare("SELECT story_id, interaction_value FROM %i WHERE reader_key=%s AND interaction_type='reader_status' AND story_id>0 ORDER BY updated_at DESC LIMIT 500", $itbl, $reader), ARRAY_A);
                foreach ($srows ?: [] as $r) { $k = sanitize_key((string) ($r['interaction_value'] ?? '')); $sid = absint($r['story_id'] ?? 0); if (isset($shelf_defs[$k]) && $sid > 0) $shelf_ids[$k][] = $sid; }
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
        $all_sids = array_merge(array_column($cont_raw, 'story_id'), $history_ids);
        foreach ($shelf_ids as $sids) $all_sids = array_merge($all_sids, $sids);
        foreach ($raw_lists as $list) if (is_array($list)) $all_sids = array_merge($all_sids, array_map('absint', (array) ($list['stories'] ?? [])));
        $all_sids = array_values(array_unique(array_filter(array_map('absint', $all_sids))));
        if ($all_sids !== [] && function_exists('hw_discovery_prime_story_caches')) hw_discovery_prime_story_caches($all_sids, 'story');

        $continue = [];
        $cont_ids = array_values(array_filter(array_map('absint', array_column($cont_raw, 'story_id'))));
        if ($cont_ids !== [] && $reader !== '' && function_exists('hw_prime_continue_reading_cache')) hw_prime_continue_reading_cache($cont_ids, $reader);
        foreach ($cont_raw as $raw) {
            $sid = (int) ($raw['story_id'] ?? 0);
            if ($sid <= 0 || get_post_type($sid) !== 'story') continue;
            $card = function_exists('hw_home_build_fast_continue_card')
                ? hw_home_build_fast_continue_card($sid, (string) ($raw['last_at'] ?? ''))
                : (function_exists('hw_home_build_continue_card') ? hw_home_build_continue_card($sid, (string) ($raw['last_at'] ?? '')) : null);
            if (is_array($card) && !empty($card['id'])) $continue[] = $card;
        }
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

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/library', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function () {
            if (!function_exists('hw_library_build_public_payload')) {
                return new WP_Error('hw_library_missing', __('Library payload unavailable', 'default'), ['status' => 500]);
            }
            return rest_ensure_response(hw_library_build_public_payload());
        },
        'permission_callback' => '__return_true',
    ]);
});
