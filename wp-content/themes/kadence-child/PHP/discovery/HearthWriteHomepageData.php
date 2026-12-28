<?php
/**
 * Homepage snapshot, discovery pools, affinity, and card data helpers.
 * Loaded by HearthWriteHomepage.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_discovery_prime_story_caches')) {
    /**
     * Bulk-prime post, postmeta, term, thumbnail attachment, and author caches
     * for a batch of story IDs to eliminate N+1 queries in card enrichment loops.
     *
     * @param array<int,int|string> $story_ids
     * @param string                $post_type
     * @return void
     */
    function hw_discovery_prime_story_caches(array $story_ids, $post_type = 'story') {
        $ids = array_values(array_unique(array_filter(array_map('absint', $story_ids))));
        if (empty($ids)) {
            return;
        }
        $post_type = sanitize_key((string) $post_type);
        if ($post_type === '') {
            $post_type = 'story';
        }
        foreach (array_chunk($ids, 200) as $chunk) {
            if (function_exists('_prime_post_caches')) {
                _prime_post_caches($chunk, true, true);
            }
            if (function_exists('update_meta_cache')) {
                update_meta_cache('post', $chunk);
            }
            if (function_exists('update_object_term_cache')) {
                update_object_term_cache($chunk, $post_type);
            }
            $thumb_ids = [];
            $author_ids = [];
            foreach ($chunk as $sid) {
                $tid = absint(get_post_meta($sid, '_thumbnail_id', true));
                if ($tid > 0) {
                    $thumb_ids[$tid] = $tid;
                }
                $aid = (int) get_post_field('post_author', $sid);
                if ($aid > 0) {
                    $author_ids[$aid] = $aid;
                }
            }
            if (!empty($thumb_ids)) {
                $thumb_list = array_values($thumb_ids);
                if (function_exists('_prime_post_caches')) {
                    _prime_post_caches($thumb_list, false, true);
                }
                if (function_exists('update_meta_cache')) {
                    update_meta_cache('post', $thumb_list);
                }
            }
            if (!empty($author_ids) && function_exists('cache_users')) {
                cache_users(array_values($author_ids));
            }
        }
    }
}

if (!function_exists('hw_discovery_guest_cache_version')) {
    /**
     * Version token for short-TTL unauthenticated guest discovery REST caches.
     *
     * @return int
     */
    function hw_discovery_guest_cache_version() {
        return max(1, (int) get_option('hw_discovery_guest_cache_ver', 1));
    }
}

if (!function_exists('hw_discovery_bump_guest_cache_version')) {
    /**
     * Bump the guest discovery cache version when a story or chapter is saved or deleted
     * so published changes appear immediately.
     *
     * @param int          $post_id
     * @param WP_Post|null $post
     * @return void
     */
    function hw_discovery_bump_guest_cache_version($post_id = 0, $post = null) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        $post_id = absint($post_id);
        if ($post_id > 0 && function_exists('wp_is_post_revision') && wp_is_post_revision($post_id)) {
            return;
        }
        if ($post instanceof WP_Post) {
            if (!in_array((string) $post->post_type, ['story', 'chapter'], true)) {
                return;
            }
        } elseif ($post_id > 0) {
            $pt = (string) get_post_type($post_id);
            if ($pt !== '' && !in_array($pt, ['story', 'chapter'], true)) {
                return;
            }
        }
        update_option('hw_discovery_guest_cache_ver', hw_discovery_guest_cache_version() + 1, false);
    }

    add_action('save_post_story', 'hw_discovery_bump_guest_cache_version', 20, 2);
    add_action('save_post_chapter', 'hw_discovery_bump_guest_cache_version', 20, 2);
    add_action('deleted_post', 'hw_discovery_bump_guest_cache_version', 20, 2);
}

if (!function_exists('hw_story_card_excerpt')) {
    /**
     * Hover-card blurb text: subtitle/hook first, then legacy post_excerpt.
     * Never falls back to full synopsis or post body.
     *
     * @param int $story_id
     * @param int $words Trim length; 0 keeps the full hook line.
     * @return string
     */
    function hw_story_card_excerpt($story_id, $words = 28) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $hook = trim((string) get_post_meta($story_id, 'hw_story_subtitle', true));
        if ($hook !== '') {
            $clean = wp_strip_all_tags($hook);
            return $words > 0 ? (string) wp_trim_words($clean, $words) : $clean;
        }
        if (has_excerpt($story_id)) {
            $ex = trim(wp_strip_all_tags((string) get_the_excerpt($story_id)));
            if ($ex !== '') {
                return $words > 0 ? (string) wp_trim_words($ex, $words) : $ex;
            }
        }
        return '';
    }
}

/**
 * @param mixed $story_id
 * @param string $cover_size Preferred WordPress image size (defaults to medium_large to keep hero covers crisp without 1024px+ bloat).
 * @return mixed
 */
function hw_home_get_story_card_data($story_id, $cover_size = 'medium_large') {
    $story_id = absint($story_id);
    if ($story_id <= 0 || get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') return null;
    $author_id = (int) get_post_field('post_author', $story_id);
    $terms = get_the_terms($story_id, 'genre');
    $genre = (!empty($terms) && !is_wp_error($terms) && !empty($terms[0]->name)) ? (string) $terms[0]->name : 'Fantasy';
    $size = is_string($cover_size) && $cover_size !== '' ? $cover_size : 'medium_large';
    $cover = get_the_post_thumbnail_url($story_id, $size);
    if (!$cover && $size !== 'medium') {
        $cover = get_the_post_thumbnail_url($story_id, 'medium');
    }
    // Gutenberg auto geometric covers (white band + cyan/magenta triangles) look
    // like platform noise on Room shelves - omit and use the cloth fallback.
    if ($cover && function_exists('hw_story_uploaded_cover_is_pg_auto') && hw_story_uploaded_cover_is_pg_auto($story_id)) {
        $cover = false;
    }
    // Stock generic-book placeholder uploads are not real covers either.
    if ($cover && is_string($cover) && (
        stripos($cover, 'generic-book-placeholder') !== false
        || stripos($cover, 'generic-book') !== false
        || stripos($cover, 'via.placeholder.com') !== false
    )) {
        $cover = false;
    }
    if (!$cover) {
        $cover = '';
    }
    $row = [
        'id' => $story_id,
        'title' => (string) get_the_title($story_id),
        'url' => (string) get_permalink($story_id),
        'cover' => (string) $cover,
        'author' => $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : 'Hearthwrite Author',
        'author_id' => $author_id,
        'genre' => $genre,
        'rating' => (float) get_post_meta($story_id, 'rating_weighted', true),
        'readers' => (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true),
        'views' => function_exists('hw_get_int_meta') ? (int) hw_get_int_meta($story_id, 'total_views') : max(0, (int) get_post_meta($story_id, 'total_views', true)),
        'excerpt' => hw_story_card_excerpt($story_id, 90),
    ];
    return function_exists('hw_home_attach_pack_card_fields')
        ? hw_home_attach_pack_card_fields($row, $story_id)
        : $row;
}

/**
 * @param mixed $ids
 * @param mixed $limit
 * @param string $cover_size
 * @return mixed
 */
function hw_home_hydrate_snapshot_ids($ids, $limit = 6, $cover_size = 'medium') {
    $ids = array_values(array_filter(array_map('absint', (array) $ids)));
    if ($limit > 0) $ids = array_slice($ids, 0, $limit);
    if (!empty($ids)) {
        hw_discovery_prime_story_caches($ids, 'story');
    }
    $rows = [];
    foreach ($ids as $id) {
        $row = hw_home_get_story_card_data($id, $cover_size);
        if ($row) $rows[] = $row;
    }
    return $rows;
}

/**
 * @param mixed $genre
 * @param mixed $sort
 * @return mixed
 */
function hw_home_explore_url($sort = '', $genre = '') {
    $base = function_exists('hw_get_page_url_by_path')
        ? hw_get_page_url_by_path('explore', '/explore/')
        : home_url('/explore/');
    $args = [];
    $sort = sanitize_key((string) $sort);
    $genre = sanitize_title((string) $genre);
    if ($sort !== '') {
        $args['sort_by'] = $sort;
    }
    if ($genre !== '') {
        $args['genre'] = $genre;
    }
    return empty($args) ? $base : add_query_arg($args, $base);
}

/**
 * @param mixed $category
 * @return mixed
 */
function hw_home_rankings_url($category = '') {
    /* Rankings page retired — shelves live on Collections (and Explore lanes). */
    $base = function_exists('hw_get_page_url_by_path')
        ? hw_get_page_url_by_path('collections', '/collections/')
        : home_url('/collections/');
    $category = sanitize_key((string) $category);
    $shelf = [
        'momentum' => 'trending',
        'popular' => 'popular',
        'consistency' => 'consistent',
        'hidden_gem' => 'hidden-gems',
        'bingeable' => 'bingeable',
        'acclaim' => 'critically-acclaimed',
    ];
    if ($category !== '' && isset($shelf[$category])) {
        return $base . '#' . $shelf[$category];
    }
    return $base;
}

/**
 * Prefix IDs from collections snapshot, falling back to the homepage option.
 *
 * @param list<string> $keys
 * @return list<int>
 * @param mixed $per_key
 */
function hw_home_discovery_pool_ids(array $keys, $per_key = 8) {
    $per_key = max(1, min(16, (int) $per_key));
    $collections = function_exists('hw_collections_get_snapshot') ? hw_collections_get_snapshot() : [];
    $home = hw_home_get_snapshot();
    $out = [];
    $seen = [];
    foreach ($keys as $key) {
        $key = sanitize_key((string) $key);
        if ($key === '') {
            continue;
        }
        $ids = (array) ($collections[$key] ?? []);
        if (empty($ids)) {
            $ids = (array) ($home[$key] ?? []);
        }
        $taken = 0;
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $id;
            $taken++;
            if ($taken >= $per_key) {
                break;
            }
        }
    }
    return $out;
}

/**
 * Stories this reader already follows, favorites, or has progress on.
 *
 * @return list<int>
 * @param mixed $limit
 */
function hw_home_reader_affinity_story_ids($limit = 16) {
    $limit = max(1, min(40, (int) $limit));
    if (!is_user_logged_in() && empty($_COOKIE['hw_guest_key'])) {
        return [];
    }
    if (!function_exists('hw_current_user_or_guest_key')) {
        return [];
    }
    $reader_key = sanitize_text_field((string) hw_current_user_or_guest_key());
    if ($reader_key === '') {
        return [];
    }
    static $memo = [];
    if (!isset($memo[$reader_key])) {
        global $wpdb;
        $table = hw_table_name('hw_reader_interactions');
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT story_id FROM %i
             WHERE reader_key=%s AND interaction_type IN ('follow','chapter_progress','favorite')
             ORDER BY updated_at DESC LIMIT 40",
            $table,
            $reader_key
        ));
        $memo[$reader_key] = array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
    }
    return array_slice($memo[$reader_key], 0, $limit);
}

/**
 * Top genres from affinity stories. Empty when the reader has no genre signal.
 *
 * @return list<array{slug:string,name:string,count:int}>
 * @param mixed $limit
 */
function hw_home_reader_affinity_genres($limit = 3) {
    $limit = max(1, min(6, (int) $limit));
    $ids = hw_home_reader_affinity_story_ids(16);
    if (empty($ids) || !taxonomy_exists('genre')) {
        return [];
    }
    if (function_exists('update_object_term_cache')) {
        update_object_term_cache($ids, 'story');
    }
    $counts = [];
    foreach ($ids as $sid) {
        $terms = get_the_terms($sid, 'genre');
        if (empty($terms) || is_wp_error($terms)) {
            continue;
        }
        foreach ($terms as $term) {
            if (!$term instanceof WP_Term || $term->slug === '') {
                continue;
            }
            $slug = (string) $term->slug;
            if (!isset($counts[$slug])) {
                $counts[$slug] = [
                    'slug' => $slug,
                    'name' => (string) $term->name,
                    'count' => 0,
                ];
            }
            $counts[$slug]['count']++;
        }
    }
    if (empty($counts)) {
        return [];
    }
    usort($counts, static function ($a, $b) {
        return (int) $b['count'] <=> (int) $a['count'];
    });
    return array_slice($counts, 0, $limit);
}

/**
 * One returning-reader score rail: personalized reorder when genres exist,
 * otherwise Consistency (public replacement for Rising). IDs stay global.
 *
 * @param list<int> $exclude_ids
 * @return array{mode:string,genre:string,genre_slug:string,stories:list<array<string,mixed>>}
 * @param mixed $limit
 */
function hw_home_pick_score_rail(array $exclude_ids, $limit = 6) {
    $limit = max(2, min(8, (int) $limit));
    $exclude = [];
    foreach ($exclude_ids as $id) {
        $id = absint($id);
        if ($id > 0) {
            $exclude[$id] = true;
        }
    }
    foreach (hw_home_reader_affinity_story_ids(20) as $id) {
        $exclude[$id] = true;
    }

    $empty = [
        'mode' => '',
        'genre' => '',
        'genre_slug' => '',
        'stories' => [],
    ];

    $filter_pool = static function (array $ids) use ($exclude) {
        $out = [];
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id > 0 && !isset($exclude[$id])) {
                $out[] = $id;
            }
        }
        return $out;
    };

    $genres = hw_home_reader_affinity_genres(3);
    $top = $genres[0] ?? null;
    if (is_array($top) && ($top['slug'] ?? '') !== '') {
        $slugs = [];
        foreach ($genres as $g) {
            if (!empty($g['slug'])) {
                $slugs[] = (string) $g['slug'];
            }
        }
        $candidates = $filter_pool(hw_home_discovery_pool_ids([
            'consistently_updated_ids',
            'bingeable_ids',
            'new_noteworthy_ids',
            'hidden_gem_ids',
        ], 8));
        if (!empty($candidates) && function_exists('update_object_term_cache')) {
            update_object_term_cache($candidates, 'story');
        }
        $matched = [];
        $rest = [];
        foreach ($candidates as $id) {
            $terms = get_the_terms($id, 'genre');
            $story_slugs = [];
            if (!empty($terms) && !is_wp_error($terms)) {
                foreach ($terms as $term) {
                    if ($term instanceof WP_Term && $term->slug !== '') {
                        $story_slugs[] = (string) $term->slug;
                    }
                }
            }
            $hits = count(array_intersect($slugs, $story_slugs));
            if ($hits > 0) {
                $matched[] = ['id' => $id, 'hits' => $hits];
            } else {
                $rest[] = $id;
            }
        }
        usort($matched, static function ($a, $b) {
            return (int) $b['hits'] <=> (int) $a['hits'];
        });
        $ordered = array_merge(array_column($matched, 'id'), $rest);
        $stories = hw_home_hydrate_snapshot_ids($ordered, $limit);
        if (count($matched) >= 2 && count($stories) >= 2) {
            return [
                'mode' => 'for_you',
                'genre' => (string) $top['name'],
                'genre_slug' => (string) $top['slug'],
                'stories' => $stories,
            ];
        }
    }

    $cons = $filter_pool(hw_home_discovery_pool_ids([
        'consistently_updated_ids',
        'bingeable_ids',
        'new_noteworthy_ids',
    ], 8));
    if (count($cons) < 2) {
        $affinity_only = [];
        foreach (hw_home_reader_affinity_story_ids(20) as $id) {
            $affinity_only[$id] = true;
        }
        foreach (hw_home_discovery_pool_ids([
            'consistently_updated_ids',
            'bingeable_ids',
            'new_noteworthy_ids',
        ], 8) as $id) {
            $id = absint($id);
            if ($id > 0 && !isset($affinity_only[$id]) && !in_array($id, $cons, true)) {
                $cons[] = $id;
            }
        }
    }
    $stories = hw_home_hydrate_snapshot_ids($cons, $limit);
    if (empty($stories)) {
        return $empty;
    }
    return [
        'mode' => 'consistency',
        'genre' => '',
        'genre_slug' => '',
        'stories' => $stories,
    ];
}

/**
 * @return mixed
 */
function hw_home_register_url() {
    if (function_exists('hw_global_nav_urls')) {
        $urls = hw_global_nav_urls();
        if (!empty($urls['register'])) {
            return (string) $urls['register'];
        }
    }
    return function_exists('wp_registration_url') ? wp_registration_url() : wp_login_url();
}

/**
 * Pick up to $limit already-hydrated story cards for the guest Start here slot.
 *
 * @param array<int,array<int,array<string,mixed>>> $pools
 * @param array<string,mixed>|null                  $featured
 * @return array<int,array<string,mixed>>
 * @param mixed $limit
 */
function hw_home_pick_start_here_stories(array $pools, $featured = null, $limit = 3) {
    $limit = max(1, (int) $limit);
    $out = [];
    $seen = [];
    $push = static function ($story) use (&$out, &$seen, $limit) {
        if (count($out) >= $limit || !is_array($story)) {
            return;
        }
        if (!empty($story['_hw_placeholder']) || !empty($story['_hw_update_placeholder'])) {
            return;
        }
        $id = (int) ($story['id'] ?? 0);
        if ($id <= 0 || isset($seen[$id])) {
            return;
        }
        if ((string) ($story['cover'] ?? '') === '' || (string) ($story['url'] ?? '') === '') {
            return;
        }
        $seen[$id] = true;
        $out[] = $story;
    };
    if (is_array($featured)) {
        $push($featured);
    }
    foreach ($pools as $pool) {
        foreach ((array) $pool as $story) {
            $push($story);
            if (count($out) >= $limit) {
                return $out;
            }
        }
    }
    return $out;
}

/**
 * @param mixed $limit
 * @return mixed
 */
function hw_home_reader_followed_story_ids($limit = 20) {
    $limit = max(1, min(40, (int) $limit));
    if (!is_user_logged_in() && empty($_COOKIE['hw_guest_key'])) {
        return [];
    }
    if (!function_exists('hw_current_user_or_guest_key')) {
        return [];
    }
    $reader_key = sanitize_text_field((string) hw_current_user_or_guest_key());
    if ($reader_key === '') {
        return [];
    }
    global $wpdb;
    $table = hw_table_name('hw_reader_interactions');
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT story_id FROM %i WHERE reader_key=%s AND interaction_type='follow' ORDER BY updated_at DESC LIMIT %d",
        $table,
        $reader_key,
        $limit
    ));
    return array_values(array_filter(array_map('absint', (array) $ids)));
}

/**
 * @param mixed $story_id
 * @return mixed
 */
function hw_home_story_update_ts($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return 0;
    }
    $last_meta = (string) get_post_meta($story_id, 'last_updated', true);
    $last_ts = $last_meta !== '' ? (int) strtotime($last_meta) : 0;
    $mod_ts = (int) get_post_modified_time('U', true, $story_id);
    $chapter = hw_home_get_latest_published_chapter_row($story_id);
    $ch_ts = $chapter ? (int) ($chapter['ts'] ?? 0) : 0;
    return max($last_ts, $ch_ts, $mod_ts);
}

/**
 * Followed stories ordered by latest chapter / update. Empty when the reader follows nothing.
 *
 * @return array<int,array<string,mixed>>
 * @param mixed $limit
 */
function hw_home_get_followed_update_stories($limit = 5) {
    $limit = max(1, (int) $limit);
    $ids = hw_home_reader_followed_story_ids(20);
    if (empty($ids)) {
        return [];
    }
    $stories = hw_home_hydrate_snapshot_ids($ids, 20);
    $ts_map = [];
    foreach ($stories as $story) {
        $sid = (int) ($story['id'] ?? 0);
        if ($sid > 0 && !isset($ts_map[$sid])) {
            $ts_map[$sid] = hw_home_story_update_ts($sid);
        }
    }
    usort($stories, static function ($a, $b) use ($ts_map) {
        $tb = (int) ($ts_map[(int) ($b['id'] ?? 0)] ?? 0);
        $ta = (int) ($ts_map[(int) ($a['id'] ?? 0)] ?? 0);
        return $tb <=> $ta;
    });
    return array_slice($stories, 0, $limit);
}

/**
 * @param mixed $limit
 * @return mixed
 */
function hw_home_get_mood_genres($limit = 6) {
    $limit = max(1, min(8, (int) $limit));
    if (!taxonomy_exists('genre')) {
        return [];
    }
    $terms = get_terms([
        'taxonomy' => 'genre',
        'hide_empty' => true,
        'number' => $limit,
        'orderby' => 'count',
        'order' => 'DESC',
    ]);
    if (empty($terms) || is_wp_error($terms)) {
        return [];
    }
    $out = [];
    foreach ($terms as $term) {
        if (!$term instanceof WP_Term || $term->slug === '') {
            continue;
        }
        $out[] = [
            'name' => (string) $term->name,
            'slug' => (string) $term->slug,
            'url' => hw_home_explore_url('', (string) $term->slug),
        ];
    }
    return $out;
}

/**
 * Most-used story_tag terms for the homepage popular-tags panel.
 *
 * @return array<int,array{name:string,slug:string,count:int,url:string}>
 * @param mixed $limit
 */
function hw_home_get_popular_tags($limit = 24) {
    $limit = max(1, min(48, (int) $limit));
    if (!taxonomy_exists('story_tag')) {
        return [];
    }
    $terms = get_terms([
        'taxonomy' => 'story_tag',
        'hide_empty' => true,
        'number' => $limit,
        'orderby' => 'count',
        'order' => 'DESC',
    ]);
    if (empty($terms) || is_wp_error($terms)) {
        return [];
    }
    $explore = function_exists('hw_home_explore_url') ? hw_home_explore_url() : home_url('/explore/');
    $out = [];
    foreach ($terms as $term) {
        if (!$term instanceof WP_Term || $term->slug === '') {
            continue;
        }
        $slug = (string) $term->slug;
        $out[] = [
            'name' => (string) $term->name,
            'slug' => $slug,
            'count' => (int) $term->count,
            'url' => add_query_arg('tag', $slug, $explore),
        ];
    }
    return $out;
}

/**
 * Three first-session picks from existing snapshot families (no new ranking queries).
 *
 * @return array<int,array<string,mixed>>
 * @param mixed $featured
 * @param array<mixed> $hidden_gems
 * @param array<mixed> $recent
 * @param array<mixed> $trending
 */
function hw_home_pick_start_tonight_stories(array $hidden_gems, $featured, array $trending, array $recent) {
    $collections = function_exists('hw_collections_get_snapshot') ? hw_collections_get_snapshot() : [];
    $cons_ids = array_slice(array_values(array_filter(array_map('absint', (array) ($collections['consistently_updated_ids'] ?? [])))), 0, 4);
    $newnw_ids = array_slice(array_values(array_filter(array_map('absint', (array) ($collections['new_noteworthy_ids'] ?? [])))), 0, 4);
    $binge_ids = array_slice(array_values(array_filter(array_map('absint', (array) ($collections['bingeable_ids'] ?? [])))), 0, 4);
    $prime_ids = array_values(array_unique(array_merge($cons_ids, $newnw_ids, $binge_ids)));
    if (!empty($prime_ids)) {
        hw_discovery_prime_story_caches($prime_ids, 'story');
    }
    $consistency = hw_home_hydrate_snapshot_ids($cons_ids, 4);
    $newnw = hw_home_hydrate_snapshot_ids($newnw_ids, 4);
    $binge = hw_home_hydrate_snapshot_ids($binge_ids, 4);
    $slots = [
        ['label' => __('Hidden Gem', 'default'), 'pool' => $hidden_gems],
        ['label' => __('Consistency', 'default'), 'pool' => $consistency],
        ['label' => __('Bingeable', 'default'), 'pool' => $binge],
    ];
    $seen = [];
    $out = [];
    $take = static function ($pool) use (&$seen) {
        foreach ((array) $pool as $story) {
            if (!is_array($story) || !empty($story['_hw_placeholder'])) {
                continue;
            }
            $id = (int) ($story['id'] ?? 0);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            if ((string) ($story['cover'] ?? '') === '' || (string) ($story['url'] ?? '') === '') {
                continue;
            }
            $seen[$id] = true;
            return $story;
        }
        return null;
    };
    foreach ($slots as $slot) {
        $story = $take($slot['pool']);
        $label = (string) $slot['label'];
        if (!$story && $slot['label'] === __('Consistency', 'default')) {
            $story = $take($newnw);
            $label = __('New & noteworthy', 'default');
        }
        if (!$story) {
            continue;
        }
        $story['_hw_tonight_label'] = $label;
        $out[] = $story;
    }
    foreach ([$featured, $trending, $recent] as $fallback_pool) {
        if (count($out) >= 3) {
            break;
        }
        $pool = is_array($fallback_pool) && isset($fallback_pool['id']) ? [$fallback_pool] : (array) $fallback_pool;
        $story = $take($pool);
        if ($story) {
            $story['_hw_tonight_label'] = __('Start tonight', 'default');
            $out[] = $story;
        }
    }
    return array_slice($out, 0, 3);
}
