<?php
/**
 * O3 homepage lists (round 18c mockup, approved t583u).
 *
 * Every list here is non-personalised so it can fill from day one:
 * New this week, Quick reads, Weekly Prompt entries, Rising writers,
 * genre -> tag co-occurrence for the Genres treemap, and the opening line
 * of the lead Featured story (used by the empty-state Continue card).
 *
 * The global lists are cached together for a few minutes; only
 * hw_home_o3_has_current_book() is per reader.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_HOME_O3_QUICK_READ_MAX_WORDS')) {
    /** "One sitting": about two hours at an average reading pace. */
    define('HW_HOME_O3_QUICK_READ_MAX_WORDS', 30000);
}

if (!function_exists('hw_home_o3_skip_story')) {
    function hw_home_o3_skip_story($card) {
        if (!is_array($card) || empty($card['id'])) {
            return true;
        }
        if (function_exists('hw_home_r14_is_probe_story') && hw_home_r14_is_probe_story($card)) {
            return true;
        }
        $title = (string) ($card['title'] ?? '');
        // Keep Probe / Vivaria fixtures out even when R14 helper is cold.
        if ($title !== '' && preg_match('/\[LOCAL TEST\]|\bdelete me\b|\bProbe\b|Vivaria/i', $title)) {
            return true;
        }
        return false;
    }
}

if (!function_exists('hw_home_o3_cards_from_ids')) {
    /**
     * @param array<int> $ids
     * @return list<array<string,mixed>>
     */
    function hw_home_o3_cards_from_ids(array $ids, $limit) {
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        if ($ids) {
            if (function_exists('hw_discovery_prime_story_caches')) {
                hw_discovery_prime_story_caches($ids, 'story');
            } else {
                if (function_exists('_prime_post_caches')) {
                    _prime_post_caches($ids, true, true);
                }
                update_postmeta_cache($ids);
                update_object_term_cache($ids, 'story');
                $thumb_ids = [];
                $author_ids = [];
                foreach ($ids as $sid) {
                    $tid = absint(get_post_meta($sid, '_thumbnail_id', true));
                    if ($tid > 0) {
                        $thumb_ids[$tid] = $tid;
                    }
                    $aid = (int) get_post_field('post_author', $sid);
                    if ($aid > 0) {
                        $author_ids[$aid] = $aid;
                    }
                }
                if ($thumb_ids) {
                    $thumb_list = array_values($thumb_ids);
                    if (function_exists('_prime_post_caches')) {
                        _prime_post_caches($thumb_list, false, true);
                    }
                    update_meta_cache('post', $thumb_list);
                }
                if ($author_ids && function_exists('cache_users')) {
                    cache_users(array_values($author_ids));
                }
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $card = function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($id) : null;
            if (hw_home_o3_skip_story($card)) {
                continue;
            }
            $out[] = $card;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_home_o3_has_current_book')) {
    /**
     * True only when this reader has real chapter progress (not the
     * featured/recent fallback cards hw_home_get_continue_reading_cards adds).
     */
    function hw_home_o3_has_current_book() {
        if (!function_exists('hw_library_continue_items')) {
            return false;
        }
        $key = function_exists('hw_peek_user_or_guest_key')
            ? sanitize_text_field((string) hw_peek_user_or_guest_key())
            : ((is_user_logged_in() || !empty($_COOKIE['hw_guest_key'])) && function_exists('hw_current_user_or_guest_key')
                ? sanitize_text_field((string) hw_current_user_or_guest_key())
                : '');
        if ($key === '') {
            return false;
        }
        $items = hw_library_continue_items($key, 8);
        if (!is_array($items) || !$items) {
            return false;
        }
        foreach ($items as $item) {
            $raw = is_array($item) ? ($item['progress'] ?? 0) : 0;
            $n = (float) $raw;
            $pct = $n > 1 ? $n : $n * 100;
            if ($pct < 99.5) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_home_o3_new_this_week')) {
    /**
     * Stories first published in the last 7 days, newest first.
     * If that window is short, top up from the newest published/updated
     * stories of any age so the shelf can always show a full row.
     */
    function hw_home_o3_new_this_week($limit = 12) {
        $wanted = max(6, (int) $limit);
        // Reinforce Homepage new-story discovery with up to 4 Fresh Ink debuts (impressions tracked on client viewport, not cron/server ticks).
        $fresh_ids = function_exists('hw_fresh_ink_story_ids')
            ? hw_fresh_ink_story_ids(4, false)
            : [];
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => $wanted * 2,
            'fields' => 'ids',
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
            'post__not_in' => $fresh_ids,
            'date_query' => [['after' => '7 days ago', 'inclusive' => true]],
        ]);
        $ids = array_values(array_unique(array_merge($fresh_ids, array_map('absint', (array) $q->posts))));
        if (count($ids) < $wanted) {
            $q2 = new WP_Query([
                'post_type' => 'story',
                'post_status' => 'publish',
                'posts_per_page' => $wanted * 3,
                'fields' => 'ids',
                'orderby' => ['modified' => 'DESC', 'date' => 'DESC'],
                'order' => 'DESC',
                'no_found_rows' => true,
                'post__not_in' => $ids,
            ]);
            $ids = array_merge($ids, array_map('absint', (array) $q2->posts));
        }
        return hw_home_o3_cards_from_ids($ids, $wanted);
    }
}

if (!function_exists('hw_home_o3_quick_reads')) {
    /** Shortest stories by cached word count, capped so they stay one-sitting reads. */
    function hw_home_o3_quick_reads($limit = 9) {
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => $limit * 2,
            'fields' => 'ids',
            'no_found_rows' => true,
            'meta_key' => 'hw_story_word_count_cached',
            'orderby' => 'meta_value_num',
            'order' => 'ASC',
            'meta_query' => [[
                'key' => 'hw_story_word_count_cached',
                'value' => [1, (int) HW_HOME_O3_QUICK_READ_MAX_WORDS],
                'type' => 'NUMERIC',
                'compare' => 'BETWEEN',
            ]],
        ]);
        $cards = hw_home_o3_cards_from_ids((array) $q->posts, $limit);
        foreach ($cards as &$card) {
            $card['words'] = (int) get_post_meta((int) $card['id'], 'hw_story_word_count_cached', true);
        }
        unset($card);
        return $cards;
    }
}

if (!function_exists('hw_home_o3_initials')) {
    function hw_home_o3_initials($name) {
        $parts = preg_split('/[\s\.\-]+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$parts) {
            return '?';
        }
        $first = mb_substr($parts[0], 0, 1);
        $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
        return mb_strtoupper($first . $last);
    }
}

if (!function_exists('hw_home_o3_rising_writers')) {
    /**
     * Writers ranked by new story follows in the last 7 days, then total
     * followers (sum of story follow_count, same as the profile), then readers.
     *
     * @return list<array<string,mixed>>
     */
    function hw_home_o3_rising_writers($limit = 4) {
        global $wpdb;
        $p = $wpdb->posts;
        $pm = $wpdb->postmeta;
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $authors = $wpdb->get_results(
            "SELECT po.post_author AS uid,
                    COUNT(*) AS stories,
                    COALESCE(SUM(CAST(f.meta_value AS UNSIGNED)),0) AS followers,
                    COALESCE(SUM(CAST(r.meta_value AS UNSIGNED)),0) AS readers,
                    MAX(po.post_date) AS newest
             FROM {$p} po
             LEFT JOIN {$pm} f ON f.post_id=po.ID AND f.meta_key='follow_count'
             LEFT JOIN {$pm} r ON r.post_id=po.ID AND r.meta_key='hw_story_unique_reader_count'
             WHERE po.post_type='story' AND po.post_status='publish' AND po.post_author>0
             GROUP BY po.post_author",
            ARRAY_A
        );
        $gain = [];
        if (function_exists('hw_table_name')) {
            $ri = hw_table_name('hw_reader_interactions');
            $ri_exists = function_exists('hw_table_exists')
                ? hw_table_exists($ri)
                : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ri)) === $ri);
            if ($ri_exists) {
                $rows = $wpdb->get_results(
                    "SELECT po.post_author AS uid, COUNT(*) AS n
                     FROM {$ri} i JOIN {$p} po ON po.ID=i.story_id
                     WHERE i.interaction_type='follow' AND i.updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                     GROUP BY po.post_author",
                    ARRAY_A
                );
                foreach ((array) $rows as $row) {
                    $gain[(int) $row['uid']] = (int) $row['n'];
                }
            }
        }
        // phpcs:enable
        $author_uids = array_values(array_unique(array_filter(array_map(static function ($row) {
            return (int) ($row['uid'] ?? 0);
        }, (array) $authors))));
        if ($author_uids && function_exists('cache_users')) {
            cache_users($author_uids);
        }
        $list = [];
        foreach ((array) $authors as $row) {
            $uid = (int) $row['uid'];
            $user = get_user_by('id', $uid);
            if (!$user || strtolower((string) $user->user_login) === 'admin' || strtolower((string) $user->display_name) === 'admin') {
                continue;
            }
            $list[] = [
                'uid' => $uid,
                'name' => (string) $user->display_name,
                'followers' => (int) $row['followers'],
                'readers' => (int) $row['readers'],
                'gain' => $gain[$uid] ?? 0,
                'newest' => (string) $row['newest'],
            ];
        }
        usort($list, static function ($a, $b) {
            return [$b['gain'], $b['followers'], $b['readers'], $b['newest']] <=> [$a['gain'], $a['followers'], $a['readers'], $a['newest']];
        });
        $candidates = array_slice($list, 0, max((int) $limit * 4, 16));
        $cand_uids = array_values(array_unique(array_filter(array_map(static function ($w) {
            return (int) ($w['uid'] ?? 0);
        }, $candidates))));
        $stories_by_author = [];
        $all_story_ids = [];
        if ($cand_uids) {
            $placeholders = implode(',', array_fill(0, count($cand_uids), '%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic IN() placeholder list built with array_fill('%d'); all values bound via prepare().
            $story_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT ID, post_author
                     FROM {$p}
                     WHERE post_type = 'story' AND post_status = 'publish' AND post_author IN ({$placeholders})
                     ORDER BY post_date DESC, ID DESC",
                    $cand_uids
                ),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            foreach ((array) $story_rows as $srow) {
                $aid = (int) ($srow['post_author'] ?? 0);
                $sid = (int) ($srow['ID'] ?? 0);
                if ($aid <= 0 || $sid <= 0) {
                    continue;
                }
                if (!isset($stories_by_author[$aid])) {
                    $stories_by_author[$aid] = [];
                }
                if (count($stories_by_author[$aid]) < 3) {
                    $stories_by_author[$aid][] = $sid;
                    $all_story_ids[] = $sid;
                }
            }
            if ($all_story_ids && function_exists('hw_discovery_prime_story_caches')) {
                hw_discovery_prime_story_caches($all_story_ids, 'story');
            }
        }
        $out = [];
        foreach ($candidates as $w) {
            $author_story_ids = $stories_by_author[$w['uid']] ?? [];
            $newest = $author_story_ids ? hw_home_o3_cards_from_ids($author_story_ids, 1) : [];
            if (!$newest) {
                continue;
            }
            $profile = function_exists('hw_profile_url_for_user') ? (string) hw_profile_url_for_user($w['uid']) : get_author_posts_url($w['uid']);
            $out[] = [
                'id' => $w['uid'],
                'name' => $w['name'],
                'initials' => hw_home_o3_initials($w['name']),
                'followers' => $w['followers'],
                'readers' => $w['readers'],
                'gain_7d' => $w['gain'],
                'url' => $profile,
                'story' => $newest[0],
            ];
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}


