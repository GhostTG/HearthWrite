<?php
/**
 * React Collections hub island — flag, REST payload, shortcode mount.
 * Loaded after HearthWriteCollections.php by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * React collections island (on by default). Disable:
 *   define('HW_COLLECTIONS_REACT', false);
 * QA: ?hw_ui=php|react (manage_options, or any logged-in user when WP_DEBUG).
 */
if (!function_exists('hw_collections_react_enabled')) {
    function hw_collections_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_COLLECTIONS_REACT', 'hw_collections_react_enabled');
        }
        if (defined('HW_COLLECTIONS_REACT')) {
            return (bool) HW_COLLECTIONS_REACT;
        }
        return (bool) apply_filters('hw_collections_react_enabled', true);
    }
}

/**
 * Resolve popular story IDs for the hub (snapshot-first; rankings fill if short).
 *
 * @param string $period current|all_time|daily|weekly — daily uses momentum; weekly/current uses popular.
 * @return list<int>
 */
if (!function_exists('hw_collections_react_popular_ids')) {
    function hw_collections_react_popular_ids($limit = 16, $period = 'weekly') {
        $limit = max(1, min(40, (int) $limit));
        $period = sanitize_key((string) $period);
        if ($period === 'current') {
            $period = 'weekly';
        }

        $category = 'popular';
        $rank_period = 'current';
        if ($period === 'daily') {
            $category = 'momentum';
            $rank_period = 'current';
        } elseif ($period === 'all_time') {
            $category = 'popular';
            $rank_period = 'all_time';
        }

        $ids = [];
        if ($period === 'weekly') {
            $snapshot = function_exists('hw_collections_get_snapshot') ? hw_collections_get_snapshot() : [];
            if (is_array($snapshot) && !empty($snapshot['popular_ids']) && is_array($snapshot['popular_ids'])) {
                foreach ($snapshot['popular_ids'] as $sid) {
                    $sid = absint($sid);
                    if ($sid > 0) {
                        $ids[] = $sid;
                    }
                }
            }
            $ids = array_values(array_unique($ids));
            if (count($ids) >= $limit) {
                return array_slice($ids, 0, $limit);
            }
        }

        if (function_exists('hw_rankings_category_defs') && function_exists('hw_rankings_resolve_ids_for_category')) {
            $def = null;
            foreach (hw_rankings_category_defs() as $row) {
                if (($row['id'] ?? '') === $category) {
                    $def = $row;
                    break;
                }
            }
            if (is_array($def)) {
                $filled = hw_rankings_resolve_ids_for_category($def, $limit, $rank_period);
                foreach ($filled as $sid) {
                    $sid = absint($sid);
                    if ($sid > 0 && !in_array($sid, $ids, true)) {
                        $ids[] = $sid;
                    }
                    if (count($ids) >= $limit) {
                        break;
                    }
                }
            }
        }
        return array_slice(array_values(array_unique($ids)), 0, $limit);
    }
}

/**
 * Build Best Story (#1) + Popular ranks 2–16 from ordered IDs.
 *
 * @param list<int> $ids
 * @return array{best_story: ?array<string,mixed>, popular: list<array<string,mixed>>}
 */
if (!function_exists('hw_collections_react_board_from_ids')) {
    function hw_collections_react_board_from_ids(array $ids, $preview_fill = false) {
        $hub_popular = 20;
        $hydrate_n = $hub_popular + 1;
        $hydrated = function_exists('hw_home_hydrate_snapshot_ids')
            ? hw_home_hydrate_snapshot_ids($ids, $hydrate_n)
            : [];

        $best = !empty($hydrated[0]) ? $hydrated[0] : null;
        $popular = [];
        $rank = 2;
        for ($i = 1; $i < count($hydrated) && $rank <= ($hub_popular + 1); $i++, $rank++) {
            $card = $hydrated[$i];
            $card['rank'] = $rank;
            $popular[] = $card;
        }

        if ($preview_fill) {
            if (!$best && function_exists('hw_home_dummy_story_catalog') && function_exists('hw_home_dummy_as_card')) {
                $dummies = hw_home_dummy_story_catalog();
                $best = hw_home_dummy_as_card($dummies[0]);
                $best['id'] = -9001;
            }
            $need_popular = $hub_popular - count($popular);
            if ($need_popular > 0) {
                $pad = hw_collections_react_pad_cards([], $need_popular, 3);
                $next_rank = 2 + count($popular);
                foreach ($pad as $card) {
                    if ($next_rank > ($hub_popular + 1)) {
                        break;
                    }
                    $card['rank'] = $next_rank;
                    $popular[] = $card;
                    $next_rank++;
                }
            }
        }

        $ranked_out = [];
        $rank_n = 2;
        foreach ($popular as $card) {
            if ($rank_n > ($hub_popular + 1)) {
                break;
            }
            $card['rank'] = $rank_n;
            $ranked_out[] = $card;
            $rank_n++;
        }

        return [
            'best_story' => $best,
            'popular' => $ranked_out,
        ];
    }
}

/**
 * IDs ordered by a numeric meta key (e.g. recommend_percent).
 *
 * @return list<int>
 */
if (!function_exists('hw_collections_react_ids_by_meta')) {
    function hw_collections_react_ids_by_meta($meta_key, $limit = 12, $minimum = 0) {
        $meta_key = sanitize_key((string) $meta_key);
        $limit = max(1, min(24, (int) $limit));
        $minimum = (float) $minimum;
        if ($meta_key === '') {
            return [];
        }
        $cache_key = 'hw_collections_meta_' . $meta_key . '_v2_' . (string) $minimum;
        $cached = get_transient($cache_key);
        if (is_array($cached) && !empty($cached)) {
            return array_slice(array_values(array_filter(array_map('absint', $cached))), 0, $limit);
        }
        $query = [
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => $limit * 2,
            'orderby' => 'meta_value_num',
            'meta_key' => $meta_key,
            'order' => 'DESC',
            'fields' => 'ids',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ];
        if ($minimum > 0) {
            $query['meta_query'] = [
                [
                    'key' => $meta_key,
                    'value' => $minimum,
                    'compare' => '>',
                    'type' => 'DECIMAL',
                ],
            ];
        }
        $q = new WP_Query($query);
        $ids = array_values(array_filter(array_map('absint', $q->posts ?: [])));
        if (function_exists('hw_rankings_board_filter_ids')) {
            $ids = hw_rankings_board_filter_ids($ids);
        }
        set_transient($cache_key, $ids, 20 * MINUTE_IN_SECONDS);
        return array_slice($ids, 0, $limit);
    }
}

/**
 * Category shelf definitions for the Collections hub rails.
 *
 * @return list<array{id:string,title:string,kicker:string,snapshot_key?:string,meta?:string,archive:string}>
 */
if (!function_exists('hw_collections_react_shelf_defs')) {
    function hw_collections_react_shelf_defs() {
        return [
            [
                'id' => 'trending',
                'title' => __('Trending', 'default'),
                'kicker' => __('Heating up', 'default'),
                'snapshot_key' => 'trending_ids',
                'archive' => 'trending',
            ],
            [
                'id' => 'bingeable',
                'title' => __('Bingeable', 'default'),
                'kicker' => __('Deep sessions', 'default'),
                'snapshot_key' => 'bingeable_ids',
                'meta' => 'hw_bingeability_score',
                'archive' => 'bingeable',
            ],
            [
                'id' => 'most_recommended',
                'title' => __('Most Recommended', 'default'),
                'kicker' => __('Reader picks', 'default'),
                'meta' => 'recommend_percent',
                'archive' => '',
            ],
            [
                'id' => 'critically_acclaimed',
                'title' => __('Critically Acclaimed', 'default'),
                'kicker' => __('Ratings strength', 'default'),
                'snapshot_key' => 'critically_acclaimed_ids',
                'archive' => 'critically-acclaimed',
            ],
            [
                'id' => 'hidden_gems',
                'title' => __('Hidden Gems', 'default'),
                'kicker' => __('Quiet quality', 'default'),
                'snapshot_key' => 'hidden_gem_ids',
                'archive' => 'hidden-gems',
            ],
            [
                'id' => 'new_noteworthy',
                'title' => __('New & Noteworthy', 'default'),
                'kicker' => __('Fresh momentum', 'default'),
                'snapshot_key' => 'new_noteworthy_ids',
                'meta' => 'hw_new_noteworthy_score',
                'archive' => 'new-noteworthy',
            ],
            [
                'id' => 'consistency',
                'title' => __('Consistently Updated', 'default'),
                'kicker' => __('Steady cadence', 'default'),
                'snapshot_key' => 'consistently_updated_ids',
                'archive' => 'consistently-updated',
            ],
            [
                'id' => 'strongest_fans',
                'title' => __('Strongest Fans', 'default'),
                'kicker' => '',
                'snapshot_key' => 'strongest_fandom_ids',
                'archive' => 'strongest-fans',
            ],
        ];
    }
}

/**
 * Hydrate category rails for the Collections hub.
 *
 * @return list<array<string,mixed>>
 */
if (!function_exists('hw_collections_react_build_shelves')) {
    function hw_collections_react_build_shelves(array $snapshot, $limit = 20, $preview_fill = false) {
        $limit = max(4, min(24, (int) $limit));
        $shelves = [];
        foreach (hw_collections_react_shelf_defs() as $def) {
            $ids = [];
            $snap_key = isset($def['snapshot_key']) ? (string) $def['snapshot_key'] : '';
            if ($snap_key !== '' && !empty($snapshot[$snap_key]) && is_array($snapshot[$snap_key])) {
                foreach ($snapshot[$snap_key] as $sid) {
                    $sid = absint($sid);
                    if ($sid > 0) {
                        $ids[] = $sid;
                    }
                }
            }
            if (!$ids && !empty($def['meta'])) {
                $minimum = (string) $def['meta'] === 'recommend_percent' ? 0.01 : 0;
                $ids = hw_collections_react_ids_by_meta((string) $def['meta'], $limit, $minimum);
            }
            if (!$ids && $snap_key !== '' && function_exists('hw_rankings_category_defs') && function_exists('hw_rankings_resolve_ids_for_category')) {
                $map = [
                    'critically_acclaimed_ids' => 'acclaim',
                    'hidden_gem_ids' => 'hidden_gem',
                    'bingeable_ids' => 'bingeable',
                    'trending_ids' => 'momentum',
                    'consistently_updated_ids' => 'consistency',
                    'strongest_fandom_ids' => 'fandom',
                ];
                $cat = $map[$snap_key] ?? '';
                if ($cat !== '') {
                    foreach (hw_rankings_category_defs() as $row) {
                        if (($row['id'] ?? '') === $cat) {
                            $ids = hw_rankings_resolve_ids_for_category($row, $limit, 'current');
                            break;
                        }
                    }
                }
            }

            $stories = function_exists('hw_home_hydrate_snapshot_ids')
                ? hw_home_hydrate_snapshot_ids($ids, $limit)
                : [];
            if ($preview_fill) {
                $stories = hw_collections_react_pad_cards($stories, $limit, abs(crc32((string) $def['id'])) % 7);
            }

            $archive = sanitize_title((string) ($def['archive'] ?? ''));
            $href = $archive !== '' ? home_url('/collections/' . $archive . '/') : '';

            $shelves[] = [
                'id' => (string) $def['id'],
                'title' => (string) $def['title'],
                'kicker' => (string) ($def['kicker'] ?? ''),
                'href' => $href,
                'stories' => array_values($stories),
            ];
        }
        return $shelves;
    }
}

/**
 * Genre Spotlight payload for the React Collections hub.
 *
 * @return array{active_genre:string,genres:list<array<string,mixed>>}
 */
if (!function_exists('hw_collections_react_build_genre_spotlight')) {
    function hw_collections_react_build_genre_spotlight(array $snapshot, $limit = 20, $preview_fill = false) {
        $limit = max(4, min(24, (int) $limit));
        $slugs = function_exists('hw_collections_genre_slugs_ordered')
            ? hw_collections_genre_slugs_ordered()
            : ['fantasy', 'sci_fi', 'romance', 'mystery', 'thriller', 'horror', 'adventure', 'action', 'drama', 'comedy'];

        $genres_raw = isset($snapshot['genre_spotlight']['genres']) && is_array($snapshot['genre_spotlight']['genres'])
            ? $snapshot['genre_spotlight']['genres']
            : [];
        $active = sanitize_key((string) ($snapshot['genre_spotlight']['active_genre'] ?? ''));
        if (!in_array($active, $slugs, true)) {
            $active = $slugs[0] ?? 'fantasy';
        }

        $all_genre_ids = [];
        foreach ($slugs as $slug) {
            foreach (array_slice((array) ($genres_raw[$slug] ?? []), 0, $limit) as $gid) {
                $gid = absint($gid);
                if ($gid > 0) $all_genre_ids[$gid] = $gid;
            }
        }
        if ($all_genre_ids) {
            $prime_list = array_values($all_genre_ids);
            if (function_exists('hw_collections_h3_prime_stories')) hw_collections_h3_prime_stories($prime_list);
            elseif (function_exists('hw_discovery_prime_story_caches')) hw_discovery_prime_story_caches($prime_list, 'story');
            else { if (function_exists('_prime_post_caches')) _prime_post_caches($prime_list, true, true); update_postmeta_cache($prime_list); update_object_term_cache($prime_list, 'story'); }
        }

        $genres = [];
        foreach ($slugs as $slug) {
            $ids = isset($genres_raw[$slug]) && is_array($genres_raw[$slug])
                ? array_values(array_filter(array_map('absint', $genres_raw[$slug])))
                : [];
            $stories = [];
            if ($ids && function_exists('hw_home_get_story_card_data')) {
                foreach ($ids as $id) {
                    if (count($stories) >= $limit) {
                        break;
                    }
                    $id = absint($id);
                    if ($id <= 0) {
                        continue;
                    }
                    $card = hw_home_get_story_card_data($id);
                    if (!$card || (function_exists('hw_home_o3_skip_story') && hw_home_o3_skip_story($card))) {
                        continue;
                    }
                    $stories[] = $card;
                }
            }
            if ($preview_fill) {
                $stories = hw_collections_react_pad_cards($stories, $limit, abs(crc32((string) $slug)) % 9);
            }
            if (function_exists('hw_home_r14_filter_cards') && $stories) {
                $stories = hw_home_r14_filter_cards($stories);
            }

            $stats = function_exists('hw_collections_genre_shelf_stats')
                ? hw_collections_genre_shelf_stats($ids)
                : [
                    'readers' => 0,
                    'growth_7d' => 0,
                    'avg_rating' => 0.0,
                    'chapters_7d' => 0,
                ];
            if ($preview_fill && empty($ids)) {
                $stats = [
                    'readers' => 1200 + (abs(crc32($slug)) % 2200),
                    'growth_7d' => 40 + (abs(crc32($slug . 'g')) % 120),
                    'avg_rating' => 3.9 + ((abs(crc32($slug . 'r')) % 90) / 100),
                    'chapters_7d' => 12 + (abs(crc32($slug . 'c')) % 40),
                ];
            }

            $browse = function_exists('hw_collections_genre_archive_url')
                ? hw_collections_genre_archive_url($slug)
                : '';
            if ($browse === '') {
                $browse = home_url('/explore/');
            }

            $genres[] = [
                'slug' => (string) $slug,
                'bucket' => (string) $slug,
                'label' => function_exists('hw_collections_genre_label')
                    ? (string) hw_collections_genre_label($slug)
                    : ucwords(str_replace('_', ' ', $slug)),
                'blurb' => function_exists('hw_collections_genre_spotlight_blurb')
                    ? (string) hw_collections_genre_spotlight_blurb($slug)
                    : '',
                'browse_url' => $browse,
                'stories' => array_values($stories),
                'stats' => [
                    'readers' => (int) ($stats['readers'] ?? 0),
                    'growth_7d' => (int) ($stats['growth_7d'] ?? 0),
                    'avg_rating' => round((float) ($stats['avg_rating'] ?? 0), 2),
                    'chapters_7d' => (int) ($stats['chapters_7d'] ?? 0),
                ],
            ];
        }

        // Prefer an active genre with enough stories for a full desktop rail
        // (featured + ≥5 secondary). Snapshot active wins when it qualifies.
        $min_stories = 6;
        $active_count = 0;
        foreach ($genres as $g_row) {
            if ($g_row['slug'] === $active) {
                $active_count = count($g_row['stories']);
                break;
            }
        }
        if ($active_count < $min_stories) {
            $best_slug = $active;
            $best_count = $active_count;
            foreach ($genres as $g_row) {
                $n = count($g_row['stories']);
                if ($n > $best_count) {
                    $best_count = $n;
                    $best_slug = $g_row['slug'];
                }
            }
            if ($best_count >= $min_stories) {
                $active = sanitize_key($best_slug);
            }
        }

        return [
            'active_genre' => $active,
            'genres' => $genres,
        ];
    }
}

/**
 * Want-to-read shelf as CardDTO rows for the current reader/guest.
 *
 * @return list<array<string,mixed>>
 */
if (!function_exists('hw_collections_want_to_read_story_ids')) {
    /**
     * Fetch want_to_read story IDs in 1 indexed SQL query (avoids hw_library_shelf_groups N+1).
     *
     * @return list<int>
     */
    function hw_collections_want_to_read_story_ids($reader_key, $limit = 500) {
        $reader_key = sanitize_text_field((string) $reader_key);
        $limit = max(1, min(500, (int) $limit));
        if ($reader_key === '' || !function_exists('hw_table_name')) return [];
        global $wpdb;
        $tbl = hw_table_name('hw_reader_interactions');
        $ok = function_exists('hw_table_exists') ? hw_table_exists($tbl) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$ok) return [];
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT story_id FROM %i WHERE reader_key=%s AND interaction_type='reader_status' AND interaction_value='want_to_read' AND story_id>0 ORDER BY updated_at DESC LIMIT %d",
            $tbl, $reader_key, $limit
        ));
        return array_values(array_unique(array_filter(array_map('absint', is_array($rows) ? $rows : []))));
    }
}

if (!function_exists('hw_collections_react_want_to_read_cards')) {
    /**
     * @param int            $limit
     * @param list<int>|null $prefetched_ids Optional pre-resolved story IDs to avoid a duplicate shelf query.
     * @return list<array<string,mixed>>
     */
    function hw_collections_react_want_to_read_cards($limit = 24, ?array $prefetched_ids = null) {
        $limit = max(0, min(48, (int) $limit));
        if ($limit <= 0 || !function_exists('hw_home_get_story_card_data')) return [];
        if ($prefetched_ids !== null) {
            $ids = array_slice(array_values(array_filter(array_map('absint', $prefetched_ids))), 0, $limit);
        } else {
            $reader_key = function_exists('hw_current_user_or_guest_key') ? sanitize_text_field((string) hw_current_user_or_guest_key()) : '';
            $ids = $reader_key !== '' ? hw_collections_want_to_read_story_ids($reader_key, $limit) : [];
        }
        if (!$ids) return [];
        if (function_exists('hw_collections_h3_prime_stories')) hw_collections_h3_prime_stories($ids);
        elseif (function_exists('hw_discovery_prime_story_caches')) hw_discovery_prime_story_caches($ids, 'story');
        else { update_postmeta_cache($ids); update_object_term_cache($ids, 'story'); }
        $rows = [];
        foreach ($ids as $sid) {
            $card = hw_home_get_story_card_data($sid);
            if ($card) $rows[] = $card;
        }
        return $rows;
    }
}

/**
 * Pad card lists with presentation-only dummy stories (local / preview only).
 *
 * @param list<array<string,mixed>> $rows
 * @return list<array<string,mixed>>
 */
if (!function_exists('hw_collections_react_pad_cards')) {
    function hw_collections_react_pad_cards(array $rows, $target, $offset = 0) {
        $target = max(0, (int) $target);
        if ($target <= 0 || count($rows) >= $target) {
            return array_values($rows);
        }
        if (!function_exists('hw_home_dummy_story_catalog') || !function_exists('hw_home_dummy_as_card')) {
            return array_values($rows);
        }
        $dummies = array_map('hw_home_dummy_as_card', hw_home_dummy_story_catalog());
        $out = array_values($rows);
        $i = max(0, (int) $offset);
        while (count($out) < $target && $dummies) {
            $row = $dummies[$i % count($dummies)];
            $row['id'] = -1 * (1000 + count($out) + $i);
            $out[] = $row;
            $i++;
        }
        return $out;
    }
}

/**
 * Public collections hub payload for GET hw/v1/collections.
 *
 * @param int       $rec_list_id Optional shared Rec List ID.
 * @param bool|null $cache_hit   Output flag indicating base catalog transient cache hit.
 * @return array<string,mixed>
 */
if (!function_exists('hw_collections_build_public_payload')) {
    function hw_collections_build_public_payload($rec_list_id = 0, &$cache_hit = null) {
        if (function_exists('hw_collections_get_public_catalog_cached')) {
            $base = hw_collections_get_public_catalog_cached($cache_hit);
        } else {
            $cache_hit = false;
            $base = [
                'h3' => ['layout' => '9c', 'trending' => [], 'sections' => [], 'genre_spotlight' => null],
                'public_rec_lists' => function_exists('hw_list_public_rec_lists') ? hw_list_public_rec_lists(8) : [],
                'genre_spotlight' => null,
                'flags' => ['react_enabled' => hw_collections_react_enabled(), 'generated_at' => '', 'preview_fill' => false, 'layout' => 'h3_9c'],
            ];
        }

        // Per-reader Want to Read — never cached in the shared collections catalog.
        $want_to_read = null;
        if (is_user_logged_in() && function_exists('hw_collections_react_want_to_read_cards')) {
            $reader_key = function_exists('hw_current_user_or_guest_key')
                ? sanitize_text_field((string) hw_current_user_or_guest_key())
                : '';
            $ids_all = $reader_key !== '' ? hw_collections_want_to_read_story_ids($reader_key, 500) : [];
            $count = count($ids_all);
            $library_url = function_exists('hw_global_nav_urls')
                ? (string) ((hw_global_nav_urls()['library'] ?? '') ?: '')
                : '';
            if ($library_url === '') {
                $library_url = function_exists('hw_get_page_url_by_path')
                    ? (string) hw_get_page_url_by_path('library', '/library/')
                    : home_url('/library/');
            }
            $view_all = add_query_arg('shelf', 'want_to_read', $library_url);
            $want_to_read = [
                'count' => $count,
                'items' => hw_collections_react_want_to_read_cards(24, $ids_all),
                'ids' => $ids_all,
                'view_all_url' => $view_all,
            ];
        }

        // Optional shared Rec List (?rec_list=<id>).
        $active_rec_list = null;
        $rec_list_id = absint($rec_list_id);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public read-only query param for shared Rec List spotlight.
        if ($rec_list_id <= 0 && isset($_GET['rec_list'])) {
            $rec_list_id = absint($_GET['rec_list']);
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ($rec_list_id > 0 && function_exists('hw_get_public_rec_list')) {
            $active_rec_list = hw_get_public_rec_list($rec_list_id, true);
        }

        $maturity_bucket = function_exists('hw_explore_viewer_maturity_bucket')
            ? hw_explore_viewer_maturity_bucket(get_current_user_id())
            : 'blk_explicit';
        $promos = function_exists('hw_discovery_grid_promos')
            ? (array) hw_discovery_grid_promos('collections', ['maturity_bucket' => $maturity_bucket])
            : [];
        $because_you_read = null;
        if (function_exists('hw_home_build_because_you_read_rail') && (is_user_logged_in() || !empty($_COOKIE['hw_guest_key']))) {
            $rk = function_exists('hw_peek_user_or_guest_key') ? (string) hw_peek_user_or_guest_key() : '';
            $because_you_read = hw_home_build_because_you_read_rail($rk, get_current_user_id(), [], 8);
        }

        return [
            'h3' => $base['h3'],
            'want_to_read' => $want_to_read,
            'active_rec_list' => $active_rec_list,
            'public_rec_lists' => $base['public_rec_lists'],
            'genre_spotlight' => $base['genre_spotlight'],
            'promos' => $promos,
            'promo_rules' => [
                'every' => 6,
                'offset' => 2,
                'max' => 2,
                'section' => 'collections',
            ],
            'because_you_read' => $because_you_read,
            'flags' => $base['flags'],
        ];
    }
}

if (!function_exists('hw_collections_react_shell_active')) {
    /**
     * True when React Collections should own the page canvas (not mount inside Kadence content).
     */
    function hw_collections_react_shell_active() {
        if (!function_exists('hw_collections_react_enabled') || !hw_collections_react_enabled()) {
            return false;
        }
        if (!function_exists('hw_collections_is_bleed_page') || !hw_collections_is_bleed_page()) {
            return false;
        }
        return true;
    }
}

if (!function_exists('hw_collections_prepare_react_island_assets')) {
    function hw_collections_prepare_react_island_assets() {
        wp_dequeue_style('kchw-hw-homepage');
        wp_dequeue_style('hw-homepage-style');
        wp_dequeue_style('kchw-hw-side-panels');
        wp_dequeue_style('kchw-hw-collections');
        wp_dequeue_script('kchw-hw-collections');
        wp_dequeue_script('hw-collections');

        if (function_exists('hw_collections_react_shell_active') && hw_collections_react_shell_active()) {
            $shell_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteHomepageReactShell.css';
            if (is_readable($shell_css)) {
                wp_enqueue_style(
                    'hw-homepage-react-shell',
                    trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteHomepageReactShell.css',
                    ['kchw-hw-global-nav'],
                    (string) filemtime($shell_css)
                );
            }
        }

        wp_register_script('hw-collections-boot', false, [], null, true);
        wp_enqueue_script('hw-collections-boot');

        $nav_urls = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];
        $collections_url = function_exists('hw_get_page_url_by_path')
            ? (string) hw_get_page_url_by_path('collections', '/collections/')
            : home_url('/collections/');
        $boot = [
            'restCollections' => rest_url('hw/v1/collections'),
            'restUrl' => rest_url(),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'restNonce' => wp_create_nonce('wp_rest'),
            'assetBase' => function_exists('hw_frontend_app_uri') ? hw_frontend_app_uri() : '',
            'exploreUrl' => !empty($nav_urls['explore']) ? (string) $nav_urls['explore'] : home_url('/explore/'),
            'libraryUrl' => !empty($nav_urls['library']) ? (string) $nav_urls['library'] : (
                function_exists('hw_get_page_url_by_path')
                    ? hw_get_page_url_by_path('library', '/library/')
                    : home_url('/library/')
            ),
            'popularUrl' => home_url('/collections/most-popular/'),
            'homeUrl' => home_url('/'),
            'loginUrl' => wp_login_url($collections_url),
            'registerUrl' => wp_registration_url(),
            'loggedIn' => is_user_logged_in() ? 1 : 0,
        ];
        wp_add_inline_script('hw-collections-boot', 'window.HearthwriteCollections=' . wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');

        return function_exists('hw_frontend_enqueue_island') && hw_frontend_enqueue_island('collections');
    }
}

if (!function_exists('hw_collections_render_react_island_markup')) {
    function hw_collections_render_react_island_markup() {
        $enqueued = wp_script_is('hw-island-collections', 'enqueued');
        $html = '<div id="hw-collections-root" class="hw-collections-react-root" data-hw-collections="react"></div>';
        if (!$enqueued && current_user_can('manage_options')) {
            $html .= '<p class="hw-collections-app__status">Hearthwrite Collections React island assets missing. Run <code>npm run build</code> in <code>frontend/</code>.</p>';
        }
        return $html;
    }
}

if (!function_exists('hw_collections_render_react_island')) {
    function hw_collections_render_react_island() {
        hw_collections_prepare_react_island_assets();
        return hw_collections_render_react_island_markup();
    }
}

add_filter('body_class', static function ($classes) {
    if (!function_exists('hw_collections_react_shell_active') || !hw_collections_react_shell_active()) {
        return $classes;
    }
    $classes[] = 'hw-collections-react';
    $classes[] = 'hw-collections-react-shell';
    $classes[] = 'hw-homepage-react-shell';
    $classes[] = 'hw-hide-entry-title';
    $classes[] = 'content-style-unboxed';
    $classes = array_values(array_diff($classes, ['content-style-boxed']));
    return $classes;
}, 100);

add_filter('template_include', static function ($template) {
    if (!function_exists('hw_collections_react_shell_active') || !hw_collections_react_shell_active()) {
        return $template;
    }
    $custom = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/collections-react-shell.php';
    return is_readable($custom) ? $custom : $template;
}, 99);

add_action('wp_enqueue_scripts', static function () {
    if (!function_exists('hw_collections_react_shell_active') || !hw_collections_react_shell_active()) {
        return;
    }
    hw_collections_prepare_react_island_assets();
}, 40);

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/collections', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function (WP_REST_Request $request) {
            if (!function_exists('hw_collections_build_public_payload')) {
                return new WP_Error('hw_collections_missing', __('Collections payload unavailable', 'default'), ['status' => 500]);
            }
            $rec_list_id = absint($request->get_param('rec_list'));
            $cache_hit = false;
            $payload = hw_collections_build_public_payload($rec_list_id, $cache_hit);
            $response = rest_ensure_response($payload);
            $response->header('X-HW-Cache', $cache_hit ? 'HIT' : 'MISS');
            $is_anonymous = (get_current_user_id() === 0 && !is_user_logged_in() && empty($_COOKIE['hw_guest_key']));
            $pub_ok = ($is_anonymous && $rec_list_id <= 0 && is_array($payload));
            $cc = (is_array($payload) && function_exists('hw_discovery_rest_cache_control'))
                ? hw_discovery_rest_cache_control($pub_ok, $payload)
                : (($pub_ok && empty($payload['promos'])) ? 'public, max-age=60, stale-while-revalidate=300' : 'private, no-store');
            $response->header('Cache-Control', $cc);
            return $response;
        },
        'permission_callback' => '__return_true',
    ]);
});
