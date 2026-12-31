<?php
/**
 * Explore denormalized multi-field search index (`hw_story_search_index`),
 * instant autocomplete (`/explore/suggest`), hide-library filtering, and
 * Saved Filter Recipes (3 free / unlimited Premium).
 *
 * Loaded by HearthWriteExplore.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteExploreRecipes.php';

/* ============================================================
   1. DENORMALIZED SEARCH INDEX TABLE (`hw_story_search_index`)
============================================================ */

if (!function_exists('hw_explore_search_table')) {
    function hw_explore_search_table(): string {
        global $wpdb;
        if (function_exists('hw_table_name')) {
            return (string) hw_table_name('hw_story_search_index');
        }
        return $wpdb->prefix . 'hw_story_search_index';
    }
}

if (!function_exists('hw_explore_search_table_ready')) {
    function hw_explore_search_table_ready(bool $fresh = false): bool {
        static $ready = null;
        if (!$fresh && $ready !== null) {
            return $ready;
        }
        global $wpdb;
        $table = hw_explore_search_table();
        if (function_exists('hw_table_exists')) {
            $ready = hw_table_exists($table, $fresh);
        } else {
            $ready = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        }
        return $ready;
    }
}

if (!function_exists('hw_explore_search_ensure_table')) {
    /**
     * Idempotent lazy creation of `hw_story_search_index`.
     * Uses CREATE TABLE IF NOT EXISTS directly to keep runtime safe before schema bump.
     */
    function hw_explore_search_ensure_table(): bool {
        if (hw_explore_search_table_ready()) {
            return true;
        }
        global $wpdb;
        $table = hw_explore_search_table();
        $charset = method_exists($wpdb, 'get_charset_collate') ? $wpdb->get_charset_collate() : '';
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- DDL with validated wpdb prefix table name.
        $wpdb->query(
            "CREATE TABLE IF NOT EXISTS `{$table}` (
                story_id BIGINT UNSIGNED NOT NULL,
                title VARCHAR(255) NOT NULL DEFAULT '',
                author_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                author_display_name VARCHAR(191) NOT NULL DEFAULT '',
                author_login VARCHAR(100) NOT NULL DEFAULT '',
                synopsis TEXT NOT NULL,
                genres_text VARCHAR(512) NOT NULL DEFAULT '',
                tags_text TEXT NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (story_id),
                KEY idx_author_id (author_id),
                KEY idx_author_name (author_display_name(64)),
                KEY idx_author_login (author_login(64)),
                KEY idx_updated (updated_at),
                FULLTEXT KEY ft_story_search (title, author_display_name, author_login, synopsis, genres_text, tags_text)
            ) {$charset}"
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return hw_explore_search_table_ready(true);
    }
}

if (!function_exists('hw_explore_search_build_row')) {
    /**
     * Build the denormalized search-index record for a story post.
     *
     * @param int $story_id
     * @return array<string,mixed>|null
     */
    function hw_explore_search_build_row(int $story_id): ?array {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }
        $post = get_post($story_id);
        if (!$post instanceof WP_Post || $post->post_type !== 'story' || $post->post_status !== 'publish') {
            return null;
        }
        $title = html_entity_decode(wp_strip_all_tags((string) $post->post_title), ENT_QUOTES, 'UTF-8');
        $author_id = (int) $post->post_author;
        $user = $author_id > 0 ? get_userdata($author_id) : null;
        $author_name = $user ? (string) $user->display_name : '';
        $author_login = $user ? (string) $user->user_login : '';

        $synopsis_parts = [];
        $subtitle = trim(wp_strip_all_tags((string) get_post_meta($story_id, 'hw_story_subtitle', true)));
        if ($subtitle !== '') {
            $synopsis_parts[] = $subtitle;
        }
        if (function_exists('hw_story_synopsis_text')) {
            $syn = trim((string) hw_story_synopsis_text($story_id));
            if ($syn !== '') {
                $synopsis_parts[] = $syn;
            }
        } else {
            $syn = trim(wp_strip_all_tags((string) get_post_meta($story_id, 'hw_story_synopsis', true)));
            if ($syn === '') {
                $syn = trim(wp_strip_all_tags((string) $post->post_excerpt));
            }
            if ($syn !== '') {
                $synopsis_parts[] = $syn;
            }
        }
        $synopsis = mb_substr(trim(implode(' ', array_unique($synopsis_parts))), 0, 4000);

        $genres_arr = [];
        $genre_terms = get_the_terms($story_id, 'genre');
        if (is_array($genre_terms) && !is_wp_error($genre_terms)) {
            foreach ($genre_terms as $term) {
                if ($term instanceof WP_Term) {
                    $genres_arr[] = (string) $term->name;
                    if ($term->slug !== '' && strcasecmp($term->slug, $term->name) !== 0) {
                        $genres_arr[] = (string) $term->slug;
                    }
                }
            }
        }
        $tags_arr = [];
        $tag_terms = get_the_terms($story_id, 'story_tag');
        if (is_array($tag_terms) && !is_wp_error($tag_terms)) {
            foreach ($tag_terms as $term) {
                if ($term instanceof WP_Term) {
                    $tags_arr[] = (string) $term->name;
                    if ($term->slug !== '' && strcasecmp($term->slug, $term->name) !== 0) {
                        $tags_arr[] = (string) $term->slug;
                    }
                }
            }
        }

        return [
            'story_id' => $story_id,
            'title' => mb_substr($title, 0, 255),
            'author_id' => max(0, $author_id),
            'author_display_name' => mb_substr($author_name, 0, 191),
            'author_login' => mb_substr($author_login, 0, 100),
            'synopsis' => $synopsis,
            'genres_text' => mb_substr(implode(', ', array_unique($genres_arr)), 0, 512),
            'tags_text' => mb_substr(implode(', ', array_unique($tags_arr)), 0, 4000),
            'updated_at' => current_time('mysql'),
        ];
    }
}

if (!function_exists('hw_explore_search_delete_story')) {
    function hw_explore_search_delete_story(int $story_id): void {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !hw_explore_search_table_ready()) {
            return;
        }
        global $wpdb;
        $wpdb->delete(hw_explore_search_table(), ['story_id' => $story_id], ['%d']);
    }
}

if (!function_exists('hw_explore_search_index_story')) {
    function hw_explore_search_index_story(int $story_id): bool {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return false;
        }
        if (!hw_explore_search_ensure_table()) {
            return false;
        }
        $row = hw_explore_search_build_row($story_id);
        if ($row === null) {
            hw_explore_search_delete_story($story_id);
            return false;
        }
        global $wpdb;
        $table = hw_explore_search_table();
        $res = $wpdb->replace(
            $table,
            $row,
            ['%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s']
        );
        return $res !== false;
    }
}

if (!function_exists('hw_explore_search_backfill_batch')) {
    /**
     * Chunked backfill of published stories into `hw_story_search_index`.
     *
     * @param int $limit
     * @return int Stories indexed in this batch.
     */
    function hw_explore_search_backfill_batch(int $limit = 150): int {
        if (!hw_explore_search_ensure_table()) {
            return 0;
        }
        $limit = max(1, min(500, $limit));
        $cursor = max(0, (int) get_option('hw_explore_search_backfill_cursor', 0));
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_type = 'story' AND post_status = 'publish' AND ID > %d
             ORDER BY ID ASC
             LIMIT %d",
            $cursor,
            $limit
        ));
        if (!is_array($ids) || empty($ids)) {
            if ($cursor > 0) {
                update_option('hw_explore_search_backfill_cursor', 0, false);
            }
            return 0;
        }
        $ids = array_values(array_filter(array_map('absint', $ids)));
        if (function_exists('hw_discovery_prime_story_caches')) {
            hw_discovery_prime_story_caches($ids, 'story');
        }
        $count = 0;
        $last_id = $cursor;
        foreach ($ids as $sid) {
            if (hw_explore_search_index_story($sid)) {
                $count++;
            }
            $last_id = max($last_id, $sid);
        }
        update_option('hw_explore_search_backfill_cursor', count($ids) < $limit ? 0 : $last_id, false);
        return $count;
    }
}

if (!function_exists('hw_explore_search_build_boolean_query')) {
    /**
     * Turn user input into a safe MySQL InnoDB FULLTEXT BOOLEAN MODE query.
     */
    function hw_explore_search_build_boolean_query(string $raw): string {
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', trim($raw));
        $tokens = preg_split('/\s+/u', trim((string) $clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $parts = [];
        foreach ($tokens as $tok) {
            $tok = trim((string) $tok);
            if (mb_strlen($tok) < 3) {
                continue;
            }
            $parts[] = '+' . $tok . '*';
            if (count($parts) >= 8) {
                break;
            }
        }
        return implode(' ', $parts);
    }
}

if (!function_exists('hw_explore_search_story_ids')) {
    /**
     * Multi-field search across title, author display name/login, genres, tags, and synopsis.
     *
     * @param string $search
     * @param int    $limit
     * @return list<int> Ordered by relevance (exact/prefix title > author > tag/genre > fulltext/synopsis).
     */
    function hw_explore_search_story_ids(string $search, int $limit = 500): array {
        $search = trim(sanitize_text_field($search));
        if ($search === '') {
            return [];
        }
        $limit = max(1, min(1000, $limit));
        global $wpdb;

        $use_index = hw_explore_search_table_ready();
        if ($use_index) {
            $table = hw_explore_search_table();
            $indexed_total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i", $table));
            if ($indexed_total === 0) {
                hw_explore_search_backfill_batch(250);
                $indexed_total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i", $table));
            }
            if ($indexed_total > 0) {
                $like_any = '%' . $wpdb->esc_like($search) . '%';
                $like_prefix = $wpdb->esc_like($search) . '%';
                $boolean = hw_explore_search_build_boolean_query($search);

                if ($boolean !== '') {
                    $rows = $wpdb->get_col($wpdb->prepare(
                        "SELECT story_id FROM %i
                         WHERE MATCH(title, author_display_name, author_login, synopsis, genres_text, tags_text) AGAINST (%s IN BOOLEAN MODE)
                            OR title LIKE %s
                            OR author_display_name LIKE %s
                            OR author_login LIKE %s
                            OR genres_text LIKE %s
                            OR tags_text LIKE %s
                            OR synopsis LIKE %s
                         ORDER BY
                            (CASE
                                WHEN title = %s THEN 100
                                WHEN title LIKE %s THEN 80
                                WHEN author_display_name LIKE %s OR author_login LIKE %s THEN 65
                                WHEN genres_text LIKE %s OR tags_text LIKE %s THEN 55
                                WHEN title LIKE %s THEN 45
                                ELSE 10
                            END) + MATCH(title, author_display_name, author_login, synopsis, genres_text, tags_text) AGAINST (%s IN BOOLEAN MODE) DESC,
                            story_id DESC
                         LIMIT %d",
                        $table,
                        $boolean,
                        $like_any,
                        $like_any,
                        $like_any,
                        $like_any,
                        $like_any,
                        $like_any,
                        $search,
                        $like_prefix,
                        $like_prefix,
                        $like_prefix,
                        $like_any,
                        $like_any,
                        $like_any,
                        $boolean,
                        $limit
                    ));
                } else {
                    $rows = $wpdb->get_col($wpdb->prepare(
                        "SELECT story_id FROM %i
                         WHERE title LIKE %s
                            OR author_display_name LIKE %s
                            OR author_login LIKE %s
                            OR genres_text LIKE %s
                            OR tags_text LIKE %s
                            OR synopsis LIKE %s
                         ORDER BY
                            (CASE
                                WHEN title = %s THEN 100
                                WHEN title LIKE %s THEN 80
                                WHEN author_display_name LIKE %s OR author_login LIKE %s THEN 65
                                WHEN genres_text LIKE %s OR tags_text LIKE %s THEN 55
                                WHEN title LIKE %s THEN 45
                                ELSE 10
                            END) DESC,
                            story_id DESC
                         LIMIT %d",
                        $table,
                        $like_any,
                        $like_any,
                        $like_any,
                        $like_any,
                        $like_any,
                        $like_any,
                        $search,
                        $like_prefix,
                        $like_prefix,
                        $like_prefix,
                        $like_any,
                        $like_any,
                        $like_any,
                        $limit
                    ));
                }
                return array_values(array_unique(array_filter(array_map('absint', is_array($rows) ? $rows : []))));
            }
        }

        // Fallback when index table is unavailable (e.g. brand-new DB before first write).
        $like = '%' . $wpdb->esc_like($search) . '%';
        $story_type = function_exists('hw_explore_get_story_post_type') ? hw_explore_get_story_post_type() : 'story';
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT p.ID
             FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->users} u ON u.ID = p.post_author
             LEFT JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
             LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy IN ('genre', 'story_tag')
             LEFT JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
             WHERE p.post_type = %s
               AND p.post_status = 'publish'
               AND (
                    p.post_title LIKE %s
                 OR p.post_excerpt LIKE %s
                 OR u.display_name LIKE %s
                 OR u.user_login LIKE %s
                 OR t.name LIKE %s
                 OR t.slug LIKE %s
               )
             ORDER BY p.post_modified DESC
             LIMIT %d",
            $story_type,
            $like,
            $like,
            $like,
            $like,
            $like,
            $like,
            $limit
        ));
        return array_values(array_unique(array_filter(array_map('absint', is_array($ids) ? $ids : []))));
    }
}

/* Search index sync hooks */
add_action('save_post_story', static function ($post_id, $post) {
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    if ($post instanceof WP_Post && $post->post_type === 'story') {
        hw_explore_search_index_story((int) $post_id);
    }
}, 45, 2);

add_action('save_post_chapter', static function ($post_id, $post) {
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    if (!$post instanceof WP_Post || $post->post_type !== 'chapter') {
        return;
    }
    $sid = absint(get_post_meta($post_id, 'story', true));
    if ($sid <= 0 && $post->post_parent > 0) {
        $sid = (int) $post->post_parent;
    }
    if ($sid > 0 && get_post_type($sid) === 'story') {
        hw_explore_search_index_story($sid);
    }
}, 45, 2);

add_action('set_object_terms', static function ($object_id, $terms, $tt_ids, $taxonomy) {
    if (!in_array((string) $taxonomy, ['genre', 'story_tag'], true)) {
        return;
    }
    $sid = absint($object_id);
    if ($sid > 0 && get_post_type($sid) === 'story') {
        hw_explore_search_index_story($sid);
    }
}, 20, 4);

add_action('profile_update', static function ($user_id) {
    $uid = absint($user_id);
    if ($uid <= 0 || !hw_explore_search_table_ready()) {
        return;
    }
    $user = get_userdata($uid);
    if (!$user) {
        return;
    }
    global $wpdb;
    $wpdb->update(
        hw_explore_search_table(),
        [
            'author_display_name' => mb_substr((string) $user->display_name, 0, 191),
            'author_login' => mb_substr((string) $user->user_login, 0, 100),
            'updated_at' => current_time('mysql'),
        ],
        ['author_id' => $uid],
        ['%s', '%s', '%s'],
        ['%d']
    );
}, 20, 1);

add_action('trashed_post', static function ($post_id) {
    if (get_post_type($post_id) === 'story') {
        hw_explore_search_delete_story((int) $post_id);
    }
});

add_action('deleted_post', static function ($post_id) {
    hw_explore_search_delete_story((int) $post_id);
});

add_action('hw_explore_search_backfill_event', static function () {
    hw_explore_search_backfill_batch(200);
});

add_action('init', static function () {
    if (!wp_next_scheduled('hw_explore_search_backfill_event')) {
        wp_schedule_event(time() + 180, 'daily', 'hw_explore_search_backfill_event');
    }
}, 45);

/* ============================================================
   2. INSTANT AUTOCOMPLETE (`GET /hw/v1/explore/suggest`)
============================================================ */

if (!function_exists('hw_explore_rest_suggest')) {
    /**
     * Suggest matching Stories, Authors, and Tags/Genres for Explore search bar.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    function hw_explore_rest_suggest(WP_REST_Request $request) {
        $q = trim(sanitize_text_field((string) $request->get_param('q')));
        if (mb_strlen($q) < 2) {
            return rest_ensure_response(['stories' => [], 'authors' => [], 'tags' => []]);
        }
        $q = mb_substr($q, 0, 80);

        // 1. Stories (Story Trust + viewer maturity filtered)
        $matched_ids = hw_explore_search_story_ids($q, 40);
        $eligible = function_exists('hw_explore_eligible_story_ids') ? hw_explore_eligible_story_ids() : null;
        if (is_array($eligible)) {
            $elig_map = array_fill_keys($eligible, true);
            $matched_ids = array_values(array_filter($matched_ids, static function ($id) use ($elig_map) {
                return isset($elig_map[$id]);
            }));
        }
        $blocked_ratings = function_exists('hw_account_content_blocked_ratings')
            ? hw_account_content_blocked_ratings(get_current_user_id())
            : ['explicit'];
        $blocked_set = array_fill_keys($blocked_ratings, true);

        $candidate_ids = array_slice($matched_ids, 0, 20);
        if (!empty($candidate_ids) && function_exists('hw_discovery_prime_story_caches')) {
            hw_discovery_prime_story_caches($candidate_ids, 'story');
        }
        $stories = [];
        foreach ($candidate_ids as $sid) {
            if (get_post_type($sid) !== 'story' || get_post_status($sid) !== 'publish') {
                continue;
            }
            if (function_exists('hw_explore_skip_story') && hw_explore_skip_story($sid)) {
                continue;
            }
            $rating_slug = sanitize_key((string) get_post_meta($sid, 'hw_story_content_rating', true));
            if ($rating_slug !== '' && isset($blocked_set[$rating_slug])) {
                continue;
            }
            $card = function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($sid, 'thumbnail') : null;
            $stories[] = [
                'id' => $sid,
                'title' => html_entity_decode((string) ($card['title'] ?? get_the_title($sid)), ENT_QUOTES, 'UTF-8'),
                'author' => html_entity_decode((string) ($card['author'] ?? get_the_author_meta('display_name', (int) get_post_field('post_author', $sid))), ENT_QUOTES, 'UTF-8'),
                'url' => (string) ($card['url'] ?? get_permalink($sid)),
                'cover' => (string) ($card['cover'] ?? ''),
                'genre' => (string) ($card['genre'] ?? ''),
            ];
            if (count($stories) >= 5) {
                break;
            }
        }

        // 2. Authors with published stories (exclude orphan authors; hide private profile links)
        global $wpdb;
        $like = '%' . $wpdb->esc_like($q) . '%';
        $authors = [];
        $viewer_uid = get_current_user_id();
        $push_author = static function (array $ar) use (&$authors, $viewer_uid): void {
            if (count($authors) >= 4) {
                return;
            }
            $aid = absint($ar['author_id'] ?? 0);
            $aname = (string) ($ar['author_display_name'] ?? '');
            if ($aid <= 0 || $aname === '') {
                return;
            }
            if (function_exists('hw_account_is_orphan_author') && hw_account_is_orphan_author($aid)) {
                return;
            }
            $url = function_exists('hw_profile_url_for_user') ? (string) hw_profile_url_for_user($aid) : '';
            if (
                (function_exists('hw_seo_profile_is_public') && !hw_seo_profile_is_public($aid))
                || (function_exists('hw_account_profile_visible_to_viewer') && !hw_account_profile_visible_to_viewer($aid, $viewer_uid))
            ) {
                $url = '';
            }
            $authors[] = [
                'id' => $aid,
                'name' => $aname,
                'story_count' => max(1, (int) ($ar['story_count'] ?? 1)),
                'url' => $url,
            ];
        };
        if (hw_explore_search_table_ready()) {
            $table = hw_explore_search_table();
            $author_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT author_id, author_display_name, author_login, COUNT(*) AS story_count
                 FROM %i
                 WHERE author_id > 0
                   AND (author_display_name LIKE %s OR author_login LIKE %s)
                 GROUP BY author_id, author_display_name, author_login
                 ORDER BY story_count DESC, author_display_name ASC
                 LIMIT 8",
                $table,
                $like,
                $like
            ), ARRAY_A);
            foreach ((array) $author_rows as $ar) {
                $push_author((array) $ar);
            }
        }
        if (empty($authors)) {
            $author_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID AS author_id, u.display_name AS author_display_name, u.user_login AS author_login, COUNT(p.ID) AS story_count
                 FROM {$wpdb->users} u
                 INNER JOIN {$wpdb->posts} p ON p.post_author = u.ID AND p.post_type = 'story' AND p.post_status = 'publish'
                 WHERE u.display_name LIKE %s OR u.user_login LIKE %s
                 GROUP BY u.ID, u.display_name, u.user_login
                 ORDER BY story_count DESC, u.display_name ASC
                 LIMIT 8",
                $like,
                $like
            ), ARRAY_A);
            foreach ((array) $author_rows as $ar) {
                $push_author((array) $ar);
            }
        }

        // 3. Genres & Tags
        $tags = [];
        $q_lower = mb_strtolower($q);
        if (function_exists('hw_explore_get_genres')) {
            foreach ((array) hw_explore_get_genres() as $g) {
                $gname = (string) ($g['name'] ?? '');
                $gslug = (string) ($g['slug'] ?? '');
                if ($gname === '' || $gslug === '') {
                    continue;
                }
                if (mb_stripos($gname, $q_lower) !== false || mb_stripos($gslug, $q_lower) !== false) {
                    $tags[] = [
                        'kind' => 'genre',
                        'slug' => $gslug,
                        'name' => $gname,
                        'category' => 'genre',
                        'category_label' => __('Genre', 'default'),
                        'count' => max(0, (int) ($g['count'] ?? 0)),
                    ];
                }
            }
        }
        $cat_labels = function_exists('hw_story_tag_category_defs') ? hw_story_tag_category_defs() : [];
        if (function_exists('hw_explore_get_tags')) {
            foreach ((array) hw_explore_get_tags() as $cat_slug => $terms) {
                if ($cat_slug === 'content_flag') {
                    continue;
                }
                foreach ((array) $terms as $term) {
                    $tname = (string) ($term['name'] ?? '');
                    $tslug = (string) ($term['slug'] ?? '');
                    if ($tname === '' || $tslug === '') {
                        continue;
                    }
                    if (mb_stripos($tname, $q_lower) !== false || mb_stripos($tslug, $q_lower) !== false) {
                        $tags[] = [
                            'kind' => 'tag',
                            'slug' => $tslug,
                            'name' => $tname,
                            'category' => (string) $cat_slug,
                            'category_label' => (string) ($cat_labels[$cat_slug] ?? ucwords(str_replace('_', ' ', (string) $cat_slug))),
                            'count' => max(0, (int) ($term['count'] ?? 0)),
                        ];
                    }
                }
            }
        }
        usort($tags, static function ($a, $b) use ($q_lower) {
            $a_exact = (mb_strtolower($a['name']) === $q_lower) ? 1 : 0;
            $b_exact = (mb_strtolower($b['name']) === $q_lower) ? 1 : 0;
            if ($a_exact !== $b_exact) {
                return $b_exact <=> $a_exact;
            }
            $a_pref = (mb_stripos($a['name'], $q_lower) === 0) ? 1 : 0;
            $b_pref = (mb_stripos($b['name'], $q_lower) === 0) ? 1 : 0;
            if ($a_pref !== $b_pref) {
                return $b_pref <=> $a_pref;
            }
            return ((int) $b['count'] <=> (int) $a['count']) ?: strnatcasecmp($a['name'], $b['name']);
        });
        $tags = array_slice($tags, 0, 6);

        $response = rest_ensure_response([
            'stories' => $stories,
            'authors' => $authors,
            'tags' => $tags,
        ]);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }
}
