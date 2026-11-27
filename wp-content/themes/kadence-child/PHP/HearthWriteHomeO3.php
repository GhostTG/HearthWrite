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

if (!defined('HW_HOME_O3_TRANSIENT')) {
    define('HW_HOME_O3_TRANSIENT', 'hw_home_o3_lists_v2');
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
        if ($title !== '' && preg_match('/\[LOCAL TEST\]|\bdelete me\b|\bProbe\b|Vivaria First Fiction!/i', $title)) {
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
            update_postmeta_cache($ids);
            update_object_term_cache($ids, 'story');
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
        if (!function_exists('hw_library_continue_items') || !function_exists('hw_current_user_or_guest_key')) {
            return false;
        }
        if (!is_user_logged_in() && empty($_COOKIE['hw_guest_key'])) {
            return false;
        }
        $key = sanitize_text_field((string) hw_current_user_or_guest_key());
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
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => $wanted * 2,
            'fields' => 'ids',
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
            'date_query' => [['after' => '7 days ago', 'inclusive' => true]],
        ]);
        $ids = array_map('absint', (array) $q->posts);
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

if (!function_exists('hw_home_o3_genre_stats')) {
    /**
     * Per genre term: stories, summed views, and the tags that most often
     * co-occur on its stories (story_tag taxonomy).
     *
     * @param list<string> $slugs genre term slugs (from the genre tiles)
     * @return array<string,array{stories:int,views:int,tags:list<string>}>
     */
    function hw_home_o3_genre_stats(array $slugs, $tags_per_genre = 6) {
        global $wpdb;
        $slugs = array_values(array_filter(array_map('sanitize_title', $slugs)));
        if (!$slugs || !taxonomy_exists('genre')) {
            return [];
        }
        $in = implode(',', array_fill(0, count($slugs), '%s'));
        $t = $wpdb->terms;
        $tt = $wpdb->term_taxonomy;
        $tr = $wpdb->term_relationships;
        $p = $wpdb->posts;
        $pm = $wpdb->postmeta;
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $counts = $wpdb->get_results($wpdb->prepare(
            "SELECT g.slug, COUNT(DISTINCT po.ID) AS stories, COALESCE(SUM(CAST(v.meta_value AS UNSIGNED)),0) AS views
             FROM {$t} g
             JOIN {$tt} gt ON gt.term_id=g.term_id AND gt.taxonomy='genre'
             JOIN {$tr} r ON r.term_taxonomy_id=gt.term_taxonomy_id
             JOIN {$p} po ON po.ID=r.object_id AND po.post_type='story' AND po.post_status='publish'
             LEFT JOIN {$pm} v ON v.post_id=po.ID AND v.meta_key='total_views'
             WHERE g.slug IN ({$in})
             GROUP BY g.slug",
            ...$slugs
        ), ARRAY_A);
        $pairs = taxonomy_exists('story_tag') ? $wpdb->get_results($wpdb->prepare(
            "SELECT g.slug AS genre, tg.name AS tag, COUNT(DISTINCT po.ID) AS n
             FROM {$t} g
             JOIN {$tt} gt ON gt.term_id=g.term_id AND gt.taxonomy='genre'
             JOIN {$tr} r1 ON r1.term_taxonomy_id=gt.term_taxonomy_id
             JOIN {$p} po ON po.ID=r1.object_id AND po.post_type='story' AND po.post_status='publish'
             JOIN {$tr} r2 ON r2.object_id=po.ID
             JOIN {$tt} tgt ON tgt.term_taxonomy_id=r2.term_taxonomy_id AND tgt.taxonomy='story_tag'
             JOIN {$t} tg ON tg.term_id=tgt.term_id
             WHERE g.slug IN ({$in})
             GROUP BY g.slug, tg.term_id
             ORDER BY n DESC, tg.name ASC",
            ...$slugs
        ), ARRAY_A) : [];
        // phpcs:enable
        $out = [];
        foreach ((array) $counts as $row) {
            $out[(string) $row['slug']] = ['stories' => (int) $row['stories'], 'views' => (int) $row['views'], 'tags' => []];
        }
        foreach ((array) $pairs as $row) {
            $slug = (string) $row['genre'];
            if (!isset($out[$slug])) {
                $out[$slug] = ['stories' => 0, 'views' => 0, 'tags' => []];
            }
            if (count($out[$slug]['tags']) < $tags_per_genre) {
                $out[$slug]['tags'][] = html_entity_decode((string) $row['tag'], ENT_QUOTES, 'UTF-8');
            }
        }
        return $out;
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

if (!function_exists('hw_home_o3_prompt_entries')) {
    /**
     * Published entries for the active Weekly Prompt (or the most recent prompt
     * that has entries), ranked by votes.
     *
     * @return array{prompt_id:int,prompt_title:string,items:list<array<string,mixed>>}
     */
    function hw_home_o3_prompt_entries($limit = 9) {
        global $wpdb;
        $empty = ['prompt_id' => 0, 'prompt_title' => '', 'items' => []];
        if (!function_exists('hw_table_name')) {
            return $empty;
        }
        $subs = hw_table_name('hw_prompt_submissions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $subs)) !== $subs) {
            return $empty;
        }
        $prompt_id = 0;
        $active = function_exists('hw_arena_get_active_prompt') ? hw_arena_get_active_prompt() : null;
        if ($active instanceof WP_Post) {
            $has = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$subs} WHERE prompt_id=%d AND status='published'",
                (int) $active->ID
            ));
            if ($has > 0) {
                $prompt_id = (int) $active->ID;
            }
        }
        if ($prompt_id <= 0) {
            $prompt_id = (int) $wpdb->get_var(
                "SELECT prompt_id FROM {$subs} WHERE status='published'
                 ORDER BY COALESCE(submitted_at, created_at) DESC LIMIT 1"
            );
        }
        if ($prompt_id <= 0) {
            return $empty;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, user_id, title, content, vote_count, word_count
             FROM {$subs} WHERE prompt_id=%d AND status='published'
             ORDER BY featured DESC, vote_count DESC, COALESCE(submitted_at, created_at) ASC
             LIMIT %d",
            $prompt_id,
            max(1, (int) $limit) * 2
        ), ARRAY_A);
        $items = [];
        foreach ((array) $rows as $row) {
            $uid = (int) $row['user_id'];
            $user = $uid > 0 ? get_user_by('id', $uid) : null;
            $name = $user ? (string) $user->display_name : __('Anonymous', 'default');
            if ($user && strtolower((string) $user->user_login) === 'admin') {
                continue;
            }
            $content = (string) $row['content'];
            $opening = function_exists('hw_arena_opening_line')
                ? (string) hw_arena_opening_line($content, 240)
                : (string) wp_trim_words(wp_strip_all_tags($content), 40, '…');
            $title = trim((string) $row['title']);
            $items[] = [
                'id' => (int) $row['id'],
                'title' => $title !== '' ? $title : __('Untitled entry', 'default'),
                'author' => $name,
                'initials' => hw_home_o3_initials($name),
                'opening' => html_entity_decode($opening, ENT_QUOTES, 'UTF-8'),
                'votes' => (int) $row['vote_count'],
                'words' => (int) $row['word_count'] > 0 ? (int) $row['word_count'] : (function_exists('hw_arena_word_count') ? hw_arena_word_count($content) : 0),
                'url' => function_exists('hw_arena_entry_url') ? (string) hw_arena_entry_url((int) $row['id']) : home_url('/'),
            ];
            if (count($items) >= $limit) {
                break;
            }
        }
        return [
            'prompt_id' => $prompt_id,
            'prompt_title' => html_entity_decode((string) get_the_title($prompt_id), ENT_QUOTES, 'UTF-8'),
            'items' => $items,
        ];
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
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ri)) === $ri) {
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
        $out = [];
        foreach ($list as $w) {
            $q = new WP_Query([
                'post_type' => 'story',
                'post_status' => 'publish',
                'author' => $w['uid'],
                'posts_per_page' => 3,
                'orderby' => 'date',
                'order' => 'DESC',
                'fields' => 'ids',
                'no_found_rows' => true,
            ]);
            $newest = hw_home_o3_cards_from_ids((array) $q->posts, 1);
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

if (!function_exists('hw_home_o3_opening_line')) {
    /** First sentence or two of a story's first published chapter. */
    function hw_home_o3_opening_line($story_id, $max_chars = 200) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_home_get_first_published_chapter_row')) {
            return '';
        }
        $row = hw_home_get_first_published_chapter_row($story_id);
        if (!$row || empty($row['id'])) {
            return '';
        }
        $raw = (string) get_post_field('post_content', (int) $row['id']);
        if (function_exists('hw_arena_opening_line')) {
            return html_entity_decode((string) hw_arena_opening_line($raw, $max_chars), ENT_QUOTES, 'UTF-8');
        }
        return html_entity_decode((string) wp_trim_words(wp_strip_all_tags($raw), 32, '…'), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('hw_home_o3_lists')) {
    /**
     * Cached global lists for the O3 home.
     *
     * @param list<array<string,mixed>> $genre_tiles
     * @return array<string,mixed>
     */
    function hw_home_o3_lists(array $genre_tiles = []) {
        $cached = get_transient(HW_HOME_O3_TRANSIENT);
        if (is_array($cached)) {
            return $cached;
        }
        $slugs = [];
        foreach ($genre_tiles as $tile) {
            if (is_array($tile) && !empty($tile['slug'])) {
                $slugs[] = (string) $tile['slug'];
            }
        }
        $lists = [
            'new_this_week' => hw_home_o3_new_this_week(24),
            'quick_reads' => hw_home_o3_quick_reads(24),
            'quick_read_max_words' => (int) HW_HOME_O3_QUICK_READ_MAX_WORDS,
            'prompt_entries' => hw_home_o3_prompt_entries(9),
            'rising_writers' => hw_home_o3_rising_writers(4),
            'genre_stats' => hw_home_o3_genre_stats($slugs),
        ];
        set_transient(HW_HOME_O3_TRANSIENT, $lists, 10 * MINUTE_IN_SECONDS);
        return $lists;
    }
}

if (!function_exists('hw_home_o3_clear_cache')) {
    function hw_home_o3_clear_cache() {
        delete_transient(HW_HOME_O3_TRANSIENT);
    }
}
add_action('hw_home_snapshot_built', 'hw_home_o3_clear_cache');
add_action('save_post_story', 'hw_home_o3_clear_cache');

if (!function_exists('hw_home_o3_extend_payload')) {
    /**
     * Adds the O3 keys to the public home payload.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function hw_home_o3_extend_payload(array $payload) {
        $tiles = is_array($payload['genres'] ?? null) ? $payload['genres'] : [];
        $lists = hw_home_o3_lists($tiles);
        $stats = is_array($lists['genre_stats'] ?? null) ? $lists['genre_stats'] : [];
        foreach ($tiles as &$tile) {
            if (!is_array($tile)) {
                continue;
            }
            $s = $stats[(string) ($tile['slug'] ?? '')] ?? null;
            if ($s) {
                $tile['count'] = (int) $s['stories'];
                $tile['views'] = (int) $s['views'];
                $tile['tags'] = array_values($s['tags']);
            } else {
                $tile['tags'] = [];
            }
        }
        unset($tile);
        $payload['genres'] = $tiles;
        $payload['has_current_book'] = hw_home_o3_has_current_book();
        $payload['new_this_week'] = $lists['new_this_week'] ?? [];
        $payload['quick_reads'] = $lists['quick_reads'] ?? [];
        $payload['prompt_entries'] = $lists['prompt_entries'] ?? ['items' => []];
        $payload['rising_writers'] = $lists['rising_writers'] ?? [];
        $lead = null;
        foreach ((array) ($payload['featured_stories'] ?? []) as $card) {
            if (is_array($card) && empty($card['is_dummy']) && !empty($card['id'])) {
                $lead = $card;
                break;
            }
        }
        $payload['featured_opening'] = $lead ? hw_home_o3_opening_line((int) $lead['id']) : '';
        return $payload;
    }
}
