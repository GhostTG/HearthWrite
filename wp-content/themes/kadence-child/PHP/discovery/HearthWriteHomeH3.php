<?php
/**
 * H3 homepage data (approved by Tre 2026-11-18; brief hw-home-r10/h3/final).
 *
 * Adds `payload.h3` to GET hw/v1/home:
 *  - stories: every published story the page can draw (card fields + spine face),
 *  - hero: last-read story in slot 0 (when opened), then featured picks across the site to 10,
 *  - continue_reading: per-reader in-progress list when the reader has read ≥2 stories,
 *  - genres: the genre stacks (views window, stories, ordered ids, top cover, flats),
 *  - authors: Author Collections (authors with ≥2 stories, by total reads),
 *  - follow: real member-follow state for Rising writers and Author Collections.
 *
 * Every number comes from stored data; nothing is padded or invented. The
 * global lists are cached for a few minutes; the hero, ribbons and follow
 * state are per reader.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_HOME_H3_TRANSIENT')) {
    define('HW_HOME_H3_TRANSIENT', 'hw_home_h3_lists_v3');
}
if (!defined('HW_HOME_H3_WPM')) {
    /** Reading pace for "N min left" (same 225 wpm as the story band). */
    define('HW_HOME_H3_WPM', 225);
}
if (!defined('HW_HOME_H3_GENRE_7D_MIN')) {
    /** Trailing-7-day genre views fall back to all-time below this site total. */
    define('HW_HOME_H3_GENRE_7D_MIN', 50);
}

if (!function_exists('hw_home_require_o3_module')) {
    /** Lazy-load O3 list helpers (probe skip, quick reads, etc.). */
    function hw_home_require_o3_module(): void {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $path = __DIR__ . '/HearthWriteHomeO3.php';
        if (is_readable($path)) {
            require_once $path;
        }
        $loaded = true;
    }
}

if (!function_exists('hw_home_h3_attach_legacy_list_keys')) {
    /**
     * H3 home still reads a few top-level list keys; skip full O3 payload (genre_stats, prompt, openings).
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function hw_home_h3_attach_legacy_list_keys(array $payload) {
        hw_home_require_o3_module();
        if (function_exists('hw_home_o3_new_this_week')) {
            $payload['new_this_week'] = hw_home_o3_new_this_week(12);
        }
        if (function_exists('hw_home_o3_quick_reads')) {
            $payload['quick_reads'] = hw_home_o3_quick_reads(9);
        }
        if (function_exists('hw_home_o3_rising_writers')) {
            $payload['rising_writers'] = hw_home_o3_rising_writers(4);
        }
        return $payload;
    }
}

if (!function_exists('hw_home_h3_clear_cache')) {
    function hw_home_h3_clear_cache() {
        delete_transient(HW_HOME_H3_TRANSIENT);
    }
}
add_action('hw_home_snapshot_built', 'hw_home_h3_clear_cache');
add_action('save_post_story', 'hw_home_h3_clear_cache');
add_action('hw_spine_generated', 'hw_home_h3_clear_cache');

if (!function_exists('hw_home_h3_story_words')) {
    function hw_home_h3_story_words(int $story_id): int {
        return max(0, (int) get_post_meta($story_id, 'hw_story_word_count_cached', true));
    }
}

if (!function_exists('hw_home_h3_cloth')) {
    /**
     * Coverless fallback colours: a deterministic hash of the slug into the cloth range.
     *
     * @return array{0:string,1:string} [bg, fg]
     */
    function hw_home_h3_cloth($slug) {
        $cloth = [
            ['#5a2e1c', '#f0d9b0'], ['#2f4038', '#e9d8a6'], ['#3b3a5e', '#e8d3b0'], ['#4a3428', '#f1d2a0'],
            ['#6e2a1f', '#f3d39a'], ['#5c4030', '#efe2bb'], ['#24384f', '#efd9a8'], ['#4b5843', '#efe4c4'],
            ['#7a3b1e', '#fbecc8'], ['#2a2f3c', '#e2c88f'], ['#6a4a24', '#f5ddb2'], ['#40302a', '#e6c98e'],
        ];
        $h = (int) sprintf('%u', crc32((string) $slug));
        return $cloth[$h % count($cloth)];
    }
}

if (!function_exists('hw_home_h3_story_rows')) {
    /**
     * All drawable published stories (probes and local test posts removed).
     *
     * @return array<int,array<string,mixed>>
     */
    function hw_home_h3_story_rows() {
        hw_home_require_o3_module();
        $ids = get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'numberposts' => 300,
            'fields' => 'ids',
            'orderby' => 'date',
            'order' => 'DESC',
            'suppress_filters' => false,
        ]);
        $ids = array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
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
        $rows = [];
        foreach ($ids as $id) {
            $card = function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($id) : null;
            if (!is_array($card) || (function_exists('hw_home_o3_skip_story') && hw_home_o3_skip_story($card))) {
                continue;
            }
            $author_id = (int) get_post_field('post_author', $id);
            $user = $author_id > 0 ? get_userdata($author_id) : null;
            if ($user && strtolower((string) $user->user_login) === 'admin') {
                // Same rule as Rising writers: the site admin's test stories are not catalogue.
                continue;
            }
            $genres = get_the_terms($id, 'genre');
            $genre_list = [];
            if (is_array($genres)) {
                foreach ($genres as $term) {
                    $genre_list[] = ['slug' => (string) $term->slug, 'name' => html_entity_decode((string) $term->name, ENT_QUOTES, 'UTF-8')];
                }
            }
            $slug = (string) get_post_field('post_name', $id);
            $has_cover = function_exists('hw_spine_cover_attachment') ? hw_spine_cover_attachment($id) > 0 : has_post_thumbnail($id);
            $cover = $has_cover ? (string) ($card['cover'] ?? '') : '';
            $rows[$id] = [
                'id' => $id,
                'title' => html_entity_decode((string) $card['title'], ENT_QUOTES, 'UTF-8'),
                'author' => html_entity_decode((string) ($card['author'] ?? ''), ENT_QUOTES, 'UTF-8'),
                'author_id' => $author_id,
                'url' => (string) $card['url'],
                'cover' => $cover,
                'genre' => (string) ($card['genre'] ?? ''),
                'genres' => $genre_list,
                'excerpt' => function_exists('hw_story_card_excerpt')
                    ? hw_story_card_excerpt($id, 90)
                    : (string) ($card['excerpt'] ?? ''),
                'readers' => max(0, (int) ($card['readers'] ?? 0)),
                'views' => max(0, (int) ($card['views'] ?? 0)),
                'views_7d' => max(0, (int) get_post_meta($id, 'hw_recent_open_count_7d', true)),
                'rating' => round(max(0.0, (float) ($card['rating'] ?? 0)), 2),
                'chapters' => max(0, (int) ($card['chapters'] ?? 0)),
                'words' => hw_home_h3_story_words($id),
                'published_ts' => (int) get_post_time('U', true, $id),
                'slug' => $slug,
                'spine' => function_exists('hw_spine_public') && $cover !== '' ? hw_spine_public($id) : null,
                'cloth' => hw_home_h3_cloth($slug),
            ];
        }
        return $rows;
    }
}

if (!function_exists('hw_home_h3_genre_stacks')) {
    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array{window:string,items:list<array<string,mixed>>}
     */
    function hw_home_h3_genre_stacks(array $rows) {
        $g = [];
        $site_7d = 0;
        foreach ($rows as $row) {
            $site_7d += (int) $row['views_7d'];
        }
        $window = $site_7d >= HW_HOME_H3_GENRE_7D_MIN ? '7d' : 'all';
        foreach ($rows as $row) {
            foreach ((array) $row['genres'] as $term) {
                $slug = (string) $term['slug'];
                if (!isset($g[$slug])) {
                    $g[$slug] = ['slug' => $slug, 'name' => (string) $term['name'], 'views' => 0, 'stories' => 0, 'ids' => []];
                }
                $g[$slug]['views'] += $window === '7d' ? (int) $row['views_7d'] : (int) $row['views'];
                $g[$slug]['stories']++;
                $g[$slug]['ids'][] = (int) $row['id'];
            }
        }
        $items = array_values(array_filter($g, static function ($x) {
            return $x['stories'] > 0;
        }));
        usort($items, static function ($a, $b) {
            return [$b['views'], $b['stories'], $a['name']] <=> [$a['views'], $a['stories'], $b['name']];
        });
        $out = [];
        foreach ($items as $item) {
            $ordered = $item['ids'];
            usort($ordered, static function ($a, $b) use ($rows) {
                return [$rows[$b]['readers'], $rows[$b]['views'], $rows[$b]['published_ts'], $rows[$a]['title']]
                    <=> [$rows[$a]['readers'], $rows[$a]['views'], $rows[$a]['published_ts'], $rows[$b]['title']];
            });
            $read = array_values(array_filter($ordered, static function ($id) use ($rows) {
                return (int) $rows[$id]['readers'] > 0;
            }));
            $url = function_exists('hw_explore_genre_url')
                ? hw_explore_genre_url($item['slug'])
                : get_term_link($item['slug'], 'genre');
            $out[] = [
                'slug' => $item['slug'],
                'name' => $item['name'],
                'views' => (int) $item['views'],
                'stories' => (int) $item['stories'],
                'url' => is_wp_error($url) ? '' : (string) $url,
                'ids' => array_slice(array_map('intval', $ordered), 0, 8),
                // Top cover + flats: only stories with at least one read.
                'top' => $read ? (int) $read[0] : 0,
                'flats' => array_slice(array_slice($read, 1), 0, 6),
            ];
        }
        return ['window' => $window, 'items' => $out];
    }
}

if (!function_exists('hw_home_h3_author_sets')) {
    /**
     * Authors with ≥2 published stories, by total reads then story count.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    function hw_home_h3_author_sets(array $rows, $limit = 16) {
        $by = [];
        foreach ($rows as $row) {
            $aid = (int) $row['author_id'];
            if ($aid <= 0) {
                continue;
            }
            $by[$aid][] = (int) $row['id'];
        }
        $sets = [];
        foreach ($by as $aid => $ids) {
            if (count($ids) < 2) {
                continue;
            }
            usort($ids, static function ($a, $b) use ($rows) {
                $ca = $rows[$a]['cover'] !== '' ? 1 : 0;
                $cb = $rows[$b]['cover'] !== '' ? 1 : 0;
                return [$rows[$b]['readers'], $cb, $rows[$b]['views'], $rows[$a]['title']] <=> [$rows[$a]['readers'], $ca, $rows[$a]['views'], $rows[$b]['title']];
            });
            $reads = 0;
            foreach ($ids as $id) {
                $reads += (int) $rows[$id]['readers'];
            }
            $profile = function_exists('hw_profile_url_for_user') ? (string) hw_profile_url_for_user($aid) : get_author_posts_url($aid);
            $sets[] = [
                'author_id' => $aid,
                'name' => (string) $rows[$ids[0]]['author'],
                'url' => $profile,
                'stories' => count($ids),
                'reads' => $reads,
                'ids' => $ids,
            ];
        }
        usort($sets, static function ($a, $b) {
            return [$b['reads'], $b['stories'], $a['name']] <=> [$a['reads'], $a['stories'], $b['name']];
        });
        return array_slice($sets, 0, $limit);
    }
}

if (!function_exists('hw_home_h3_lists')) {
    /**
     * @return array<string,mixed>
     */
    function hw_home_h3_lists() {
        $cached = get_transient(HW_HOME_H3_TRANSIENT);
        if (is_array($cached)) {
            return $cached;
        }
        $rows = hw_home_h3_story_rows();
        $lists = [
            'rows' => $rows,
            'genres' => hw_home_h3_genre_stacks($rows),
            'authors' => hw_home_h3_author_sets($rows),
        ];
        set_transient(HW_HOME_H3_TRANSIENT, $lists, 10 * MINUTE_IN_SECONDS);
        return $lists;
    }
}

if (!function_exists('hw_home_h3_minutes_left')) {
    function hw_home_h3_minutes_left($words, $pct) {
        $words = max(0, (int) $words);
        if ($words <= 0) {
            return '';
        }
        $left = (int) ceil($words * (1 - max(0, min(100, (int) $pct)) / 100) / HW_HOME_H3_WPM);
        if ($left <= 0) {
            return '';
        }
        if ($left < 60) {
            /* translators: %d: minutes */
            return sprintf(__('%d min left', 'default'), $left);
        }
        $h = intdiv($left, 60);
        $m = $left % 60;
        return $m > 0
            ? sprintf(/* translators: 1: hours, 2: minutes */ __('%1$d h %2$d min left', 'default'), $h, $m)
            : sprintf(/* translators: %d: hours */ __('%d h left', 'default'), $h);
    }
}

if (!function_exists('hw_home_h3_follow_state')) {
    /**
     * Member-follow state for a set of user ids (Rising writers + update rows).
     * Imported authors are followable. Deleted-account orphans are not.
     *
     * @param list<int> $uids
     * @return array<int,array{followable:bool,following:bool}>
     */
    function hw_home_h3_follow_state(array $uids) {
        $clean_uids = array_values(array_unique(array_filter(array_map('absint', $uids))));
        if (empty($clean_uids)) {
            return [];
        }
        if (function_exists('cache_users')) {
            cache_users($clean_uids);
        }
        $me = get_current_user_id();
        $followed_map = [];
        $used_batch = false;
        if ($me > 0 && function_exists('hw_social_table')) {
            global $wpdb;
            $tbl = hw_social_table('hw_user_follows');
            $table_ok = function_exists('hw_table_exists')
                ? hw_table_exists($tbl)
                : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
            if ($table_ok) {
                $placeholders = implode(',', array_fill(0, count($clean_uids), '%d'));
                $params = array_merge([$tbl, $me], $clean_uids);
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() placeholder list built with array_fill('%d'); all values bound via prepare().
                $followed_ids = $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT followee_id FROM %i WHERE follower_id = %d AND followee_id IN ({$placeholders})",
                        $params
                    )
                );
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                foreach ((array) $followed_ids as $fid) {
                    $followed_map[(int) $fid] = true;
                }
                $used_batch = true;
            }
        }
        $out = [];
        foreach ($clean_uids as $uid) {
            $orphan = function_exists('hw_account_is_orphan_author') && hw_account_is_orphan_author($uid);
            $followable = !$orphan && $uid !== $me;
            $following = false;
            if ($followable && $me > 0) {
                $following = $used_batch
                    ? !empty($followed_map[$uid])
                    : (function_exists('hw_user_is_following') && hw_user_is_following($me, $uid));
            }
            $out[$uid] = ['followable' => $followable, 'following' => (bool) $following];
        }
        return $out;
    }
}

if (!function_exists('hw_home_h3_footer_links')) {
    /**
     * @return list<array{label:string,url:string}>
     */
    function hw_home_h3_footer_links() {
        if (function_exists('hw_clay_footer_links')) {
            return hw_clay_footer_links();
        }
        return [];
    }
}

if (!function_exists('hw_home_h3_extend_payload')) {
    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function hw_home_h3_extend_payload(array $payload) {
        $lists = hw_home_h3_lists();
        $rows = is_array($lists['rows'] ?? null) ? $lists['rows'] : [];

        // ---- Hero set: last-read story in slot 0 (when opened), then featured stories sitewide to 10. ----
        $reader_key = function_exists('hw_peek_user_or_guest_key')
            ? sanitize_text_field((string) hw_peek_user_or_guest_key())
            : (function_exists('hw_current_user_or_guest_key') && (is_user_logged_in() || !empty($_COOKIE['hw_guest_key']))
                ? sanitize_text_field((string) hw_current_user_or_guest_key())
                : '');
        $opened = [];
        if ($reader_key !== '' && function_exists('hw_library_continue_items')) {
            foreach ((array) hw_library_continue_items($reader_key, 40) as $item) {
                $sid = (int) ($item['story_id'] ?? 0);
                if ($sid > 0 && isset($rows[$sid]) && !in_array($sid, $opened, true)) {
                    $opened[] = $sid;
                }
            }
        }
        $hero = !empty($opened) ? [(int) $opened[0]] : [];
        $pool = [];
        foreach (['featured_stories', 'popular', 'trending'] as $key) {
            foreach ((array) ($payload[$key] ?? []) as $card) {
                if (is_array($card) && empty($card['is_dummy']) && !empty($card['id'])) {
                    $pool[] = (int) $card['id'];
                }
            }
        }
        $by_reads = array_keys($rows);
        usort($by_reads, static function ($a, $b) use ($rows) {
            return [$rows[$b]['readers'], $rows[$b]['views']] <=> [$rows[$a]['readers'], $rows[$a]['views']];
        });
        foreach (array_merge($pool, $by_reads) as $sid) {
            if (count($hero) >= 10) {
                break;
            }
            if (isset($rows[$sid]) && !in_array($sid, $hero, true)) {
                $hero[] = $sid;
            }
        }
        $status_ids = $hero;
        foreach (['latest', 'followed_updates'] as $list_key) {
            foreach ((array) ($payload[$list_key] ?? []) as $card) {
                if (!is_array($card) || !empty($card['is_dummy'])) {
                    continue;
                }
                $card_id = (int) ($card['id'] ?? 0);
                if ($card_id > 0) {
                    $status_ids[] = $card_id;
                }
            }
        }
        $status_ids = array_values(array_unique(array_map('intval', $status_ids)));
        $hero_meta = [];
        $status_map = [];
        if ($reader_key !== '' && $status_ids && function_exists('hw_db_get_reader_statuses_for_stories')) {
            $status_map = hw_db_get_reader_statuses_for_stories($status_ids, $reader_key, 'reader_status');
        }
        $continue_cards_cache = [];
        foreach ($hero as $sid) {
            $is_open = in_array($sid, $opened, true);
            $chapter_count = function_exists('hw_home_get_story_chapter_count')
                ? max(0, (int) hw_home_get_story_chapter_count($sid))
                : 0;
            $status = isset($status_map[$sid]) ? (string) $status_map[$sid] : 'none';
            if ($status === '' && function_exists('hw_reader_status_value') && $reader_key !== '') {
                $status = (string) hw_reader_status_value($sid, $reader_key);
            }
            if ($status === '') {
                $status = 'none';
            }
            $meta = [
                'opened' => $is_open,
                'chapter' => '',
                'pct' => 0,
                'left' => '',
                'read_url' => '',
                'chapter_count' => $chapter_count,
                'status' => $status,
            ];
            if ($is_open && function_exists('hw_home_build_continue_card')) {
                $c = hw_home_build_continue_card($sid);
                if (is_array($c)) {
                    $continue_cards_cache[$sid] = $c;
                    $pct = function_exists('hw_progress_pct') ? hw_progress_pct($c['progress'] ?? 0) : (int) floor((float) ($c['progress'] ?? 0));
                    $meta['chapter'] = html_entity_decode((string) ($c['last_chapter'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $meta['pct'] = $pct;
                    $meta['left'] = hw_home_h3_minutes_left((int) $rows[$sid]['words'], $pct);
                    $meta['read_url'] = (string) ($c['url'] ?? '');
                }
            } elseif (function_exists('hw_home_get_first_published_chapter_row')) {
                $first = hw_home_get_first_published_chapter_row($sid);
                $meta['read_url'] = $first && !empty($first['url']) ? (string) $first['url'] : '';
            }
            if ($meta['read_url'] === '') {
                $meta['read_url'] = (string) $rows[$sid]['url'];
            }
            $hero_meta[$sid] = $meta;
        }

        // ---- Continue reading shelf: only for readers with ≥2 opened stories. ----
        $continue_reading = [];
        if (count($opened) >= 2 && function_exists('hw_home_build_continue_card')) {
            foreach (array_slice($opened, 0, 12) as $sid) {
                if (!isset($rows[$sid])) {
                    continue;
                }
                $c = $continue_cards_cache[$sid] ?? hw_home_build_continue_card($sid);
                if (!is_array($c)) {
                    continue;
                }
                $pct = function_exists('hw_progress_pct')
                    ? hw_progress_pct($c['progress'] ?? 0)
                    : max(0, min(100, (int) floor((float) ($c['progress'] ?? 0))));
                $has_new = false;
                if ($pct < 100 && function_exists('hw_get_last_read_chapter_id') && function_exists('hw_home_get_latest_published_chapter_row')) {
                    $last_ch = (int) hw_get_last_read_chapter_id($sid);
                    $latest_row = hw_home_get_latest_published_chapter_row($sid);
                    $latest_ch = is_array($latest_row) ? (int) ($latest_row['id'] ?? 0) : 0;
                    if ($last_ch > 0 && $latest_ch > 0 && $latest_ch !== $last_ch) {
                        $last_ts = (int) get_post_time('U', true, $last_ch);
                        $latest_ts = (int) get_post_time('U', true, $latest_ch);
                        if ($latest_ts > $last_ts) {
                            $has_new = true;
                        }
                    }
                }
                $read_url = (string) ($c['url'] ?? '');
                if ($read_url === '') {
                    $read_url = (string) $rows[$sid]['url'];
                }
                $continue_reading[] = [
                    'id' => $sid,
                    'title' => (string) $rows[$sid]['title'],
                    'author' => (string) $rows[$sid]['author'],
                    'cover' => (string) $rows[$sid]['cover'],
                    'cloth' => $rows[$sid]['cloth'],
                    'url' => (string) $rows[$sid]['url'],
                    'read_url' => $read_url,
                    'chapter' => html_entity_decode((string) ($c['last_chapter'] ?? ''), ENT_QUOTES, 'UTF-8'),
                    'pct' => $pct,
                    'left' => hw_home_h3_minutes_left((int) $rows[$sid]['words'], $pct),
                    'has_new' => $has_new,
                ];
            }
        }
        $saved_ids = [];
        foreach ($status_map as $sid => $st) {
            if ((string) $st === 'want_to_read') {
                $saved_ids[] = (int) $sid;
            }
        }

        // ---- Follow state (real member follows only). ----
        $uids = [];
        foreach ((array) ($payload['rising_writers'] ?? []) as $w) {
            $uids[] = (int) ($w['id'] ?? 0);
        }
        foreach ((array) ($lists['authors'] ?? []) as $set) {
            $uids[] = (int) $set['author_id'];
        }
        foreach (['latest', 'followed_updates', 'new_this_week', 'trending', 'popular'] as $list_key) {
            foreach ((array) ($payload[$list_key] ?? []) as $card) {
                if (!is_array($card)) {
                    continue;
                }
                $aid = (int) ($card['author_id'] ?? 0);
                if ($aid <= 0 && !empty($card['id'])) {
                    $cid = (int) $card['id'];
                    $aid = isset($rows[$cid]['author_id'])
                        ? (int) $rows[$cid]['author_id']
                        : (int) get_post_field('post_author', $cid);
                }
                if ($aid > 0) {
                    $uids[] = $aid;
                }
            }
        }

        // Spine faces for stories that come from the other payload lists.
        $story_ids = array_keys($rows);
        $nav = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];

        $payload['h3'] = [
            'stories' => (object) $rows,
            'order' => $story_ids,
            'hero' => $hero,
            'hero_meta' => (object) $hero_meta,
            'opened' => $opened,
            'continue_reading' => $continue_reading,
            'library_url' => !empty($nav['library']) ? (string) $nav['library'] : home_url('/library/'),
            'genres' => $lists['genres'] ?? ['window' => 'all', 'items' => []],
            'authors' => $lists['authors'] ?? [],
            'follow' => (object) hw_home_h3_follow_state($uids),
            'saved_ids' => $saved_ids,
            'logged_in' => is_user_logged_in(),
            'login_url' => wp_login_url(home_url('/')),
            'genres_url' => !empty($nav['explore']) ? (string) $nav['explore'] : home_url('/explore/'),
            'footer' => hw_home_h3_footer_links(),
            'boost_help_url' => function_exists('hw_get_page_url_by_path') ? (string) hw_get_page_url_by_path('guidebook', '/guidebook/') : home_url('/guidebook/'),
        ];
        return $payload;
    }
}

/* Palette tokens on the H3 shell. The boot itself is hw_reader_palette_boot_front(). */

add_action('wp_enqueue_scripts', static function () {
    $h3_shell = (function_exists('hw_homepage_react_shell_active') && hw_homepage_react_shell_active())
        || (function_exists('hw_collections_react_shell_active') && hw_collections_react_shell_active());
    if (!$h3_shell || !function_exists('hw_enqueue_design_tokens')) {
        return;
    }
    hw_enqueue_design_tokens();
}, 60);
