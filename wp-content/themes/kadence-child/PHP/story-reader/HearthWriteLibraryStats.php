<?php
/**
 * Library reading stats, activity history, and batched chapter-map helpers.
 * Loaded by HearthWriteLibraryReact.php.
 */
if (!defined('ABSPATH')) {
    exit;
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
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic IN() placeholder list built with array_fill('%d'); all values bound via prepare().
            $agg = $wpdb->get_row($wpdb->prepare("SELECT SUM(CAST(pm.meta_value AS UNSIGNED)) AS words, COUNT(DISTINCT pm.post_id) AS cnt FROM {$wpdb->postmeta} pm WHERE pm.meta_key = 'hw_chapter_word_count' AND pm.post_id IN ({$ph})", $chunk), ARRAY_A);
            $total += max(0, (int) ($agg['words'] ?? 0));
            if ((int) ($agg['cnt'] ?? 0) < count($chunk)) {
                $present = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'hw_chapter_word_count' AND post_id IN ({$ph})", $chunk)));
                $missing = array_merge($missing, array_diff($chunk, $present));
            }
            // phpcs:enable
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

if (!function_exists('hw_library_compute_minutes_delta_pct')) {
    /**
     * Percent change in weekly reading minutes vs prior week (null when no prior baseline and 0 this week).
     *
     * @param int $this_week_mins
     * @param int $prev_week_mins
     * @return int|null
     */
    function hw_library_compute_minutes_delta_pct($this_week_mins, $prev_week_mins) {
        $cur = max(0, (int) $this_week_mins);
        $prev = max(0, (int) $prev_week_mins);
        if ($prev > 0) {
            return (int) round((($cur - $prev) / $prev) * 100);
        }
        return $cur > 0 ? 100 : null;
    }
}

if (!function_exists('hw_library_route_needs_badges')) {
    /**
     * Ensure Satin-Heirloom 3D badge engine + CSS load on the Library route
     * so the Reader Path seal renders in LibraryWeeklyDash.
     *
     * @param bool $needs
     * @return bool
     */
    function hw_library_route_needs_badges($needs) {
        if ($needs) {
            return true;
        }
        if (function_exists('hw_library_react_shell_active') && hw_library_react_shell_active()) {
            return true;
        }
        if (function_exists('hw_library_is_page') && hw_library_is_page()) {
            return true;
        }
        if (function_exists('is_page') && is_page('library')) {
            return true;
        }
        if (function_exists('kchw_hw_queried_post_has_shortcode') && kchw_hw_queried_post_has_shortcode('hearthwrite_library')) {
            return true;
        }
        $uri = isset($_SERVER['REQUEST_URI']) ? strtolower(sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI']))) : '';
        return $uri !== '' && (bool) preg_match('#/library(/|$|\?)#', $uri);
    }
    add_filter('hw_route_needs_badges', 'hw_library_route_needs_badges');
}

if (!function_exists('hw_library_build_reader_path_from_xp')) {
    /**
     * Resolve Reader Path card from canonical hw_reader_tier_from_xp() when loaded.
     *
     * @param int $xp
     * @param int $chapters_week
     * @param int $stories_completed
     * @return array<string,mixed>
     */
    function hw_library_build_reader_path_from_xp($xp, $chapters_week = 0, $stories_completed = 0) {
        $xp = max(0, (int) $xp);
        $roman_by_slug = [
            'kindling' => 'Tier I',
            'pathfinder' => 'Tier II',
            'hearthguest' => 'Tier III',
            'lorebound' => 'Tier IV',
            'chronicle-keeper' => 'Tier V',
        ];
        $tier_num_by_slug = [
            'kindling' => 1,
            'pathfinder' => 2,
            'hearthguest' => 3,
            'lorebound' => 4,
            'chronicle-keeper' => 4,
        ];
        if (function_exists('hw_reader_tier_from_xp')) {
            $tier = hw_reader_tier_from_xp($xp);
            $slug = (string) ($tier['slug'] ?? 'kindling');
            $roman = $roman_by_slug[$slug] ?? 'Tier I';
            $tier_num = $tier_num_by_slug[$slug] ?? 1;
            $rank_name = (string) ($tier['name'] ?? __('First Light', 'default'));
            $next_name = (string) ($tier['next'] ?? '—');
            $xp_max = (int) ($tier['xp_max'] ?? 999);
            $xp_to_next = ($next_name === '—' || $next_name === '') ? 0 : max(0, ($xp_max + 1) - $xp);
        } else {
            $tiers = [
                ['slug' => 'kindling', 'tier' => 'Tier I', 'name' => 'First Light', 'min' => 0, 'cap' => 1000, 'next' => 'Page Turner'],
                ['slug' => 'pathfinder', 'tier' => 'Tier II', 'name' => 'Page Turner', 'min' => 1000, 'cap' => 3000, 'next' => 'Fireside Reader'],
                ['slug' => 'hearthguest', 'tier' => 'Tier III', 'name' => 'Fireside Reader', 'min' => 3000, 'cap' => 7000, 'next' => 'Archivist'],
                ['slug' => 'lorebound', 'tier' => 'Tier IV', 'name' => 'Archivist', 'min' => 7000, 'cap' => 15000, 'next' => 'Keeper of Volumes'],
                ['slug' => 'chronicle-keeper', 'tier' => 'Tier V', 'name' => 'Keeper of Volumes', 'min' => 15000, 'cap' => 15000, 'next' => '—'],
            ];
            $cur = $tiers[0];
            foreach ($tiers as $t) {
                if ($xp >= $t['min']) {
                    $cur = $t;
                }
            }
            $roman = $cur['tier'];
            $tier_num = $tier_num_by_slug[$cur['slug']] ?? 1;
            $rank_name = $cur['name'];
            $next_name = $cur['next'];
            $xp_to_next = ($next_name === '—') ? 0 : max(0, $cur['cap'] - $xp);
        }
        $seal_target = 25;
        $seal_current = min($seal_target, $chapters_week > 0 ? (int) $chapters_week : (int) $stories_completed);
        return [
            'tier_label' => 'Wanderer · ' . $roman,
            'tier' => $tier_num,
            'rank_name' => $rank_name,
            'xp' => $xp,
            'next_rank_name' => $next_name,
            'xp_to_next' => $xp_to_next,
            'seal_label' => ($next_name !== '' && $next_name !== '—') ? ('Next Seal: ' . $next_name) : __('Max Tier Reached', 'default'),
            'seal_current' => $seal_current,
            'seal_target' => $seal_target,
        ];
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
        $prev_week_minutes = 0;
        $week_start = gmdate('Y-m-d 00:00:00', strtotime('monday this week'));
        $prev_week_start = gmdate('Y-m-d 00:00:00', strtotime('monday last week'));

        global $wpdb;
        if ($reader !== '' && function_exists('hw_tracking_table')) {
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
                $prev_secs = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(seconds_spent), 0)
                     FROM %i
                     WHERE reader_key = %s AND last_activity_at >= %s AND last_activity_at < %s",
                    $sess_tbl,
                    $reader,
                    $prev_week_start,
                    $week_start
                ));
                if ($prev_secs > 0) {
                    $prev_week_minutes = max(1, (int) round($prev_secs / 60));
                }
            }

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
                if ($prev_week_minutes === 0) {
                    $prev_st_secs = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COALESCE(SUM(GREATEST(active_seconds, 60)), 0)
                         FROM %i
                         WHERE reader_key = %s AND updated_at >= %s AND updated_at < %s AND chapter_id > 0",
                        $state_tbl,
                        $reader,
                        $prev_week_start,
                        $week_start
                    ));
                    if ($prev_st_secs > 0) {
                        $prev_week_minutes = max(1, (int) round($prev_st_secs / 60));
                    }
                }
            }
        }

        $minutes_delta_pct = hw_library_compute_minutes_delta_pct($minutes_total, $prev_week_minutes);
        $xp = ($uid > 0 && function_exists('hw_progression_get_xp'))
            ? max(0, (int) hw_progression_get_xp($uid, 'reader'))
            : 0;
        $reader_path = hw_library_build_reader_path_from_xp($xp, $chapters_week, $stories_completed);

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
                $dto = function_exists('hw_library_react_card_dto') ? hw_library_react_card_dto($sid) : null;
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
                // Full all-time chapter + word totals with no 500-row cap.
                $all_agg = $wpdb->get_row($wpdb->prepare(
                    "SELECT COUNT(DISTINCT s.chapter_id) AS ch_cnt,
                            COALESCE(SUM(CAST(pm.meta_value AS UNSIGNED)), 0) AS words
                     FROM (
                         SELECT DISTINCT chapter_id
                         FROM %i
                         WHERE reader_key = %s AND chapter_id > 0
                     ) s
                     LEFT JOIN {$wpdb->postmeta} pm
                         ON pm.post_id = s.chapter_id AND pm.meta_key = 'hw_chapter_word_count'",
                    $state_tbl,
                    $reader
                ), ARRAY_A);
                if (is_array($all_agg)) {
                    $all_time_chapters = max($all_time_chapters, (int) ($all_agg['ch_cnt'] ?? 0));
                    $all_time_words = max($all_time_words, (int) ($all_agg['words'] ?? 0));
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

        $heatmap = [];
        for ($offset = 181; $offset >= 0; $offset--) {
            $d_str = gmdate('Y-m-d', strtotime("-{$offset} days"));
            $mins = (int) ($heatmap_map[$d_str] ?? 0);
            $level = 0;
            if ($mins >= 45) $level = 4;
            elseif ($mins >= 20) $level = 3;
            elseif ($mins >= 8) $level = 2;
            elseif ($mins > 0) $level = 1;
            $heatmap[] = ['date' => $d_str, 'minutes' => $mins, 'level' => $level];
        }

        $genre_tally = [];
        $tag_tally = [];
        $seen_story_ids = [];
        foreach ($shelves as $sh) {
            foreach ((is_array($sh['stories'] ?? null) ? $sh['stories'] : []) as $st) {
                $sid = (int) ($st['id'] ?? 0);
                if ($sid <= 0 || isset($seen_story_ids[$sid])) continue;
                $seen_story_ids[$sid] = true;
                $g = trim((string) ($st['genre'] ?? ''));
                if ($g !== '') $genre_tally[$g] = ($genre_tally[$g] ?? 0) + 1;
                if (taxonomy_exists('story_tag')) {
                    $terms = get_the_terms($sid, 'story_tag');
                    if (is_array($terms)) {
                        foreach ($terms as $t) {
                            $tn = trim((string) $t->name);
                            if ($tn !== '') $tag_tally[$tn] = ($tag_tally[$tn] ?? 0) + 1;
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
            'minutes_delta_pct' => $minutes_delta_pct,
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
            'reader_path' => $reader_path,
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
        if ($uid <= 0) return [];
        if (function_exists('cache_users')) cache_users([$uid]);
        global $wpdb;
        $items = [];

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
        $wp_comments = get_comments(['user_id' => $uid, 'status' => 'approve', 'number' => 30, 'orderby' => 'comment_date_gmt', 'order' => 'DESC']);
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
            $items[] = [
                'id' => 'rev:' . (int) ($r['review_id'] ?? 0),
                'kind' => 'review',
                'title' => $sid > 0 ? (string) get_the_title($sid) : __('Story review', 'default'),
                'context' => __('Story review', 'default'),
                'excerpt' => wp_trim_words(wp_strip_all_tags((string) ($r['review_html'] ?? '')), 30, '…'),
                'rating' => (float) ($r['rating_overall'] ?? 0),
                'url' => $sid > 0 ? (string) get_permalink($sid) : '',
                'created_at' => (string) ($r['created_at'] ?? ''),
            ];
        }

        $posts_tbl = $wpdb->prefix . 'hw_social_posts';
        $comm_tbl = $wpdb->prefix . 'hw_social_communities';
        if (hw_library_table_exists($posts_tbl)) {
            $has_comm = hw_library_table_exists($comm_tbl);
            $prows = $has_comm
                ? $wpdb->get_results($wpdb->prepare(
                    "SELECT p.id, p.body, p.community_id, p.created_at, c.name AS comm_name, c.slug AS comm_slug
                     FROM %i p LEFT JOIN %i c ON c.id = p.community_id
                     WHERE p.author_id = %d AND p.status = 'visible' ORDER BY p.created_at DESC LIMIT 30",
                    $posts_tbl, $comm_tbl, $uid
                ), ARRAY_A)
                : $wpdb->get_results($wpdb->prepare(
                    "SELECT id, body, community_id, created_at FROM %i
                     WHERE author_id = %d AND status = 'visible' ORDER BY created_at DESC LIMIT 30",
                    $posts_tbl, $uid
                ), ARRAY_A);
            foreach ($prows ?: [] as $p) {
                $cname = trim((string) ($p['comm_name'] ?? ''));
                $cslug = trim((string) ($p['comm_slug'] ?? ''));
                $items[] = [
                    'id' => 'post:' . (int) ($p['id'] ?? 0),
                    'kind' => 'post',
                    'title' => $cname !== '' ? $cname : __('Community post', 'default'),
                    'context' => $cname !== '' ? __('Community post', 'default') : __('Social feed', 'default'),
                    'excerpt' => wp_trim_words(wp_strip_all_tags((string) ($p['body'] ?? '')), 30, '…'),
                    'rating' => null,
                    'url' => $cslug !== '' ? add_query_arg('hw_community', $cslug, home_url('/communities/')) : home_url('/social/'),
                    'created_at' => (string) ($p['created_at'] ?? ''),
                ];
            }
        }

        $scomm_tbl = $wpdb->prefix . 'hw_social_comments';
        if (hw_library_table_exists($scomm_tbl)) {
            $scrows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, post_id, body, created_at FROM %i
                 WHERE author_id = %d AND status = 'visible' ORDER BY created_at DESC LIMIT 30",
                $scomm_tbl, $uid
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

if (!function_exists('hw_library_batch_story_chapters_map')) {
    /**
     * Batch-fetch ordered published chapter records for a set of stories (no 200-cap, single SQL per chunk).
     *
     * @param list<int> $story_ids
     * @return array<int, list<array{id:int,title:string,date_gmt:string}>>
     */
    function hw_library_batch_story_chapters_map(array $story_ids) {
        global $wpdb;
        $ids = array_values(array_unique(array_filter(array_map('absint', $story_ids))));
        if ($ids === [] || !isset($wpdb) || !is_object($wpdb)) {
            return [];
        }
        $map = [];
        foreach (array_chunk($ids, 100) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '%s'));
            $params = array_map('strval', $chunk);
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() placeholder list built with array_fill('%s'); all values bound via prepare().
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT p.ID, p.post_title, p.post_date_gmt, CAST(pm.meta_value AS UNSIGNED) AS story_id
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm
                     ON pm.post_id = p.ID AND pm.meta_key = 'story' AND pm.meta_value IN ({$ph})
                 WHERE p.post_type = 'chapter' AND p.post_status = 'publish'
                 ORDER BY p.menu_order ASC, p.post_date ASC, p.ID ASC",
                $params
            ), ARRAY_A);
            // phpcs:enable
            foreach ($rows ?: [] as $r) {
                $sid = absint($r['story_id'] ?? 0);
                $cid = absint($r['ID'] ?? 0);
                if ($sid <= 0 || $cid <= 0) continue;
                $map[$sid][] = [
                    'id' => $cid,
                    'title' => (string) ($r['post_title'] ?? ''),
                    'date_gmt' => (string) ($r['post_date_gmt'] ?? ''),
                ];
            }
        }
        return $map;
    }
}

if (!function_exists('hw_reader_personal_wpm_from_samples')) {
    /** @param list<array<string,mixed>> $samples @return array{wpm:int,sample_count:int,personalized:bool} */
    function hw_reader_personal_wpm_from_samples(array $samples): array {
        $wpms = [];
        foreach ($samples as $row) {
            $secs = (int) ($row['active_seconds'] ?? 0);
            $words = (int) ($row['word_count'] ?? ($row['words'] ?? 0));
            if ($secs >= 20 && $words > 0) $wpms[] = ($words / $secs) * 60.0;
        }
        $n = count($wpms);
        if ($n < 3) return ['wpm' => 225, 'sample_count' => $n, 'personalized' => false];
        sort($wpms, SORT_NUMERIC);
        $mid = intdiv($n, 2);
        $median = ($n % 2 === 1) ? $wpms[$mid] : (($wpms[$mid - 1] + $wpms[$mid]) / 2.0);
        return ['wpm' => max(120, min(450, (int) round($median))), 'sample_count' => $n, 'personalized' => true];
    }
}

if (!function_exists('hw_reader_personal_wpm_profile')) {
    /** @return array{wpm:int,sample_count:int,personalized:bool} */
    function hw_reader_personal_wpm_profile(string $reader_key): array {
        $rk = trim($reader_key);
        global $wpdb;
        if ($rk === '' || !isset($wpdb) || !is_object($wpdb)) {
            return ['wpm' => 225, 'sample_count' => 0, 'personalized' => false];
        }
        $state_tbl = function_exists('hw_tracking_table') ? (string) hw_tracking_table('hw_tracking_state') : ($wpdb->prefix . 'hw_tracking_state');
        if (!hw_library_table_exists($state_tbl)) {
            return ['wpm' => 225, 'sample_count' => 0, 'personalized' => false];
        }
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT ts.chapter_id, ts.active_seconds, CAST(pm.meta_value AS UNSIGNED) AS word_count
             FROM %i ts
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = ts.chapter_id AND pm.meta_key = 'hw_chapter_word_count'
             WHERE ts.reader_key = %s AND ts.completed = 1 AND ts.active_seconds >= 20
             ORDER BY COALESCE(ts.last_completed_at, ts.last_read_at, ts.opened_at) DESC, ts.id DESC
             LIMIT 20",
            $state_tbl,
            $rk
        ), ARRAY_A);
        return hw_reader_personal_wpm_from_samples($rows);
    }
}

if (!function_exists('hw_reader_personal_wpm')) {
    function hw_reader_personal_wpm(string $reader_key): int {
        return (int) hw_reader_personal_wpm_profile($reader_key)['wpm'];
    }
}

if (!function_exists('hw_reader_personalized_catchup_minutes')) {
    /** @return array{wpm:int,minutes:int,personalized:bool,label:string} */
    function hw_reader_personalized_catchup_minutes(int $story_id, string $reader_key, int $remaining_words): array {
        $remaining_words = max(0, $remaining_words);
        $profile = hw_reader_personal_wpm_profile($reader_key);
        $wpm = max(120, min(450, (int) $profile['wpm']));
        $minutes = $remaining_words > 0 ? max(1, (int) ceil($remaining_words / $wpm)) : 0;
        if ($minutes <= 0) {
            $label = '';
        } elseif (function_exists('hw_format_minutes_label')) {
            $label = (string) hw_format_minutes_label($minutes);
        } elseif ($minutes < 60) {
            $label = $minutes . ' min';
        } else {
            $hrs = intdiv($minutes, 60);
            $rem = $minutes % 60;
            $label = $rem > 0 ? ($hrs . ' hr ' . $rem . ' min') : ($hrs . ' hr');
        }
        return ['wpm' => $wpm, 'minutes' => $minutes, 'personalized' => !empty($profile['personalized']), 'label' => $label];
    }
}
