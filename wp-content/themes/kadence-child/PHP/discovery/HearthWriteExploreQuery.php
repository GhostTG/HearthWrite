<?php
/**
 * Explore taxonomy, query builder, SQL clauses, and chapter count helpers.
 * Loaded by HearthWriteExplore.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @param mixed $v
 * @return mixed
 */
function hw_explore_parse_csv_or_array($v) {
    if (is_array($v)) {
        $raw = $v;
    } else {
        $raw = explode(',', (string) $v);
    }
    $out = [];
    foreach ((array) $raw as $part) {
        $slug = sanitize_title((string) $part);
        if ($slug !== '') {
            $out[$slug] = $slug;
        }
    }
    return array_values($out);
}

/**
 * @param mixed $category_slug
 * @param mixed $selected_slugs
 * @return mixed
 */
function hw_explore_resolve_tag_term_ids($category_slug, $selected_slugs) {
    $category_slug = sanitize_key((string) $category_slug);
    $selected_slugs = hw_explore_parse_csv_or_array($selected_slugs);
    if (!taxonomy_exists('story_tag') || empty($selected_slugs)) {
        return [];
    }
    $terms = get_terms([
        'taxonomy' => 'story_tag',
        'hide_empty' => false,
        'slug' => $selected_slugs,
    ]);
    if (is_wp_error($terms) || empty($terms)) {
        return [];
    }
    $ids = [];
    foreach ($terms as $term) {
        if (!$term instanceof WP_Term) continue;
        $cat = sanitize_key((string) get_term_meta((int) $term->term_id, 'hw_story_tag_category', true));
        if ($cat === $category_slug) {
            $ids[] = (int) $term->term_id;
        }
    }
    return array_values(array_unique(array_map('absint', $ids)));
}

/**
 * @return mixed
 */
function hw_explore_get_story_post_type() {
    static $resolved = null;
    if ($resolved !== null) return $resolved;
    if (post_type_exists('story')) {
        $resolved = 'story';
        return $resolved;
    }
    $cached = get_transient('hw_explore_story_post_type_v1');
    if (is_string($cached) && $cached !== '' && post_type_exists($cached)) {
        $resolved = $cached;
        return $resolved;
    }
    global $wpdb;
    $candidates = ['story', 'hw_story', 'hearthwrite_story', 'fiction', 'work'];
    foreach ($candidates as $pt) {
        if (!post_type_exists($pt)) continue;
        $published = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish'",
            $pt
        ));
        if ($published > 0) {
            $resolved = $pt;
            set_transient('hw_explore_story_post_type_v1', $resolved, DAY_IN_SECONDS);
            return $resolved;
        }
    }
    foreach (get_post_types(['public' => true], 'names') as $pt) {
        if (in_array($pt, ['post', 'page', 'attachment', 'chapter', 'story_interaction', 'reader_list'], true)) continue;
        $published = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish'",
            $pt
        ));
        if ($published > 0) {
            $resolved = $pt;
            set_transient('hw_explore_story_post_type_v1', $resolved, DAY_IN_SECONDS);
            return $resolved;
        }
    }
    $resolved = post_type_exists('story') ? 'story' : 'post';
    set_transient('hw_explore_story_post_type_v1', $resolved, DAY_IN_SECONDS);
    return $resolved;
}

/**
 * @param mixed $post_type
 * @param mixed $preferred
 * @return mixed
 */
function hw_explore_detect_taxonomy_for_post_type($preferred, $post_type) {
    $post_type = sanitize_key((string) $post_type);
    $fallback = '';
    foreach ((array) $preferred as $tax) {
        $tax = sanitize_key((string) $tax);
        if ($tax === '' || !taxonomy_exists($tax)) continue;
        $obj = get_taxonomy($tax);
        if (!$obj) continue;
        if (in_array($post_type, (array) $obj->object_type, true)) {
            return $tax;
        }
        // Prefer object_type match, but accept a registered preferred taxonomy when
        // association is incomplete (e.g. PHP register vs Pods CPT wiring).
        if ($fallback === '') {
            $fallback = $tax;
        }
    }
    return $fallback;
}

/**
 * @return mixed
 */
function hw_explore_get_genre_source() {
    $post_type = hw_explore_get_story_post_type();
    $tax = hw_explore_detect_taxonomy_for_post_type(['genre', 'story_genre'], $post_type);
    if ($tax !== '') {
        return ['type' => 'taxonomy', 'taxonomy' => $tax, 'source_name' => 'taxonomy:' . $tax];
    }
    return ['type' => 'none', 'source_name' => 'none'];
}

/**
 * @return mixed
 */
function hw_explore_get_tag_source() {
    $post_type = hw_explore_get_story_post_type();
    $tax = hw_explore_detect_taxonomy_for_post_type(['story_tag', 'tag', 'tags', 'post_tag'], $post_type);
    if ($tax !== '') {
        return ['type' => 'taxonomy', 'taxonomy' => $tax, 'source_name' => 'taxonomy:' . $tax];
    }
    return ['type' => 'none', 'source_name' => 'none'];
}

/**
 * Explore genre chips are the catalog genres. Slice of Life and Historical
 * are story tags (trope and setting), not genres.
 *
 * @return array<int,string>
 */
function hw_explore_catalog_genre_slugs() {
    return [
        'action',
        'adventure',
        'comedy',
        'drama',
        'fantasy',
        'horror',
        'mystery',
        'romance',
        'thriller',
        'sci-fi',
        'scifi',
        'science-fiction',
    ];
}

/**
 * @return mixed
 */
function hw_explore_get_genres() {
    $source = hw_explore_get_genre_source();
    if (($source['type'] ?? '') !== 'taxonomy') return [];
    $allowed = array_fill_keys(hw_explore_catalog_genre_slugs(), true);
    $terms = get_terms([
        'taxonomy' => (string) $source['taxonomy'],
        'hide_empty' => false,
    ]);
    $rows = [];
    if (!is_wp_error($terms)) {
        foreach ((array) $terms as $term) {
            if (!$term instanceof WP_Term) continue;
            $slug = sanitize_title((string) $term->slug);
            if (!isset($allowed[$slug])) continue;
            $rows[] = [
                'slug' => (string) $term->slug,
                'name' => (string) $term->name,
                'count' => (int) $term->count,
            ];
        }
    }
    return $rows;
}

/**
 * Move Slice of Life and Historical off the genre taxonomy and onto story tags.
 * Slice of Life is a trope; Historical is a setting.
 * @return void
 */
function hw_explore_reclass_genre_terms_as_tags() {
    if ((int) get_option('hw_explore_genre_tag_reclass_v1', 0) === 1) {
        return;
    }
    if (!taxonomy_exists('genre') || !taxonomy_exists('story_tag')) {
        return;
    }
    $moves = [
        'slice-of-life' => ['name' => 'Slice of Life', 'category' => 'trope'],
        'historical' => ['name' => 'Historical', 'category' => 'setting'],
    ];
    foreach ($moves as $slug => $meta) {
        $tag = get_term_by('slug', $slug, 'story_tag');
        $tag_id = $tag instanceof WP_Term ? (int) $tag->term_id : 0;
        if ($tag_id <= 0) {
            $inserted = wp_insert_term((string) $meta['name'], 'story_tag', ['slug' => $slug]);
            if (!is_wp_error($inserted)) {
                $tag_id = (int) ($inserted['term_id'] ?? 0);
            }
        }
        if ($tag_id > 0) {
            update_term_meta($tag_id, 'hw_story_tag_category', (string) $meta['category']);
        }
        $genre = get_term_by('slug', $slug, 'genre');
        if (!$genre instanceof WP_Term || $tag_id <= 0) {
            continue;
        }
        $object_ids = get_objects_in_term((int) $genre->term_id, 'genre');
        if (!is_wp_error($object_ids)) {
            foreach ((array) $object_ids as $object_id) {
                $object_id = (int) $object_id;
                if ($object_id <= 0) continue;
                wp_set_object_terms($object_id, [$tag_id], 'story_tag', true);
            }
        }
        wp_delete_term((int) $genre->term_id, 'genre');
    }
    delete_transient('hw_explore_filter_schema_v1');
    delete_transient('hw_explore_filter_schema_v2');
    update_option('hw_explore_genre_tag_reclass_v1', 1, false);
}

/**
 * @return mixed
 */
function hw_explore_get_tags() {
    $source = hw_explore_get_tag_source();
    if (($source['type'] ?? '') !== 'taxonomy') return [];
    $terms = get_terms([
        'taxonomy' => (string) $source['taxonomy'],
        'hide_empty' => false,
    ]);
    if (is_wp_error($terms) || empty($terms)) return [];
    $groups = [];
    foreach (array_keys(hw_story_tag_category_defs()) as $cat_slug) {
        $groups[$cat_slug] = [];
    }
    foreach ((array) $terms as $term) {
        if (!$term instanceof WP_Term) continue;
        $cat = sanitize_key((string) get_term_meta((int) $term->term_id, 'hw_story_tag_category', true));
        if ($cat === '' || !isset($groups[$cat])) {
            $resolved = hw_story_tag_resolve_canonical_category((string) $term->name, (string) $term->slug);
            $cat = sanitize_key((string) ($resolved['category'] ?? ''));
        }
        if ($cat === '' || !isset($groups[$cat])) {
            $cat = 'theme';
        }
        $groups[$cat][] = [
            'id' => (int) $term->term_id,
            'slug' => (string) $term->slug,
            'name' => (string) $term->name,
            'count' => max(0, (int) $term->count),
        ];
    }
    foreach ($groups as $cat => $rows) {
        usort($rows, static function ($a, $b) {
            $cmp = ((int) ($b['count'] ?? 0)) <=> ((int) ($a['count'] ?? 0));
            if ($cmp !== 0) {
                return $cmp;
            }
            return strnatcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });
        $groups[$cat] = $rows;
    }
    return $groups;
}

if (!function_exists('hw_explore_eligible_story_ids')) {
    /**
     * Cached set of published story IDs passing the Story Trust discovery gate
     * (`hw_story_discovery_eligible_bool`), keyed by guest cache version.
     *
     * @return list<int>|null Null when Story Trust helper is unavailable.
     */
    function hw_explore_eligible_story_ids(): ?array {
        if (!function_exists('hw_story_discovery_eligible_bool') && !function_exists('hw_story_trust_filter_ids')) {
            return null;
        }
        $ver = function_exists('hw_discovery_guest_cache_version')
            ? hw_discovery_guest_cache_version()
            : max(1, (int) get_option('hw_discovery_guest_cache_ver', 1));
        $cache_key = 'hw_explore_eligible_ids_v' . $ver;
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return array_values(array_filter(array_map('absint', $cached)));
        }
        $q = new WP_Query([
            'post_type' => hw_explore_get_story_post_type(),
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'hw_explore_exclude_probes' => 1,
        ]);
        $all_ids = array_values(array_filter(array_map('absint', (array) ($q->posts ?: []))));
        if (!empty($all_ids) && function_exists('hw_discovery_prime_story_caches')) {
            hw_discovery_prime_story_caches($all_ids, hw_explore_get_story_post_type());
        }
        $eligible = function_exists('hw_story_trust_filter_ids')
            ? hw_story_trust_filter_ids($all_ids)
            : array_values(array_filter($all_ids, static function ($sid) {
                return hw_story_discovery_eligible_bool((int) $sid);
            }));
        $eligible = array_values(array_unique(array_filter(array_map('absint', (array) $eligible))));
        set_transient($cache_key, $eligible, 120);
        return $eligible;
    }
}

/**
 * ORDER BY for Explore's score sorts (query var `hw_explore_order`). Stories without
 * the score sort after every scored story instead of being dropped from results.
 * @param mixed $clauses
 * @param mixed $query
 * @return mixed
 */
function hw_explore_meta_sort_clauses($clauses, $query) {
    if (!($query instanceof WP_Query)) {
        return $clauses;
    }
    $order = $query->get('hw_explore_order');
    if (empty($order) || !is_array($order)) {
        return $clauses;
    }
    global $wpdb;
    $parts = [];
    $joined_aliases = [];
    $join_idx = 0;
    $added_meta_join = false;
    foreach ($order as $item) {
        if (!is_array($item) || count($item) < 3) {
            continue;
        }
        $dir = strtoupper((string) $item[2]) === 'ASC' ? 'ASC' : 'DESC';
        if ($item[0] === 'meta') {
            $key = sanitize_key((string) $item[1]);
            if ($key === '') {
                continue;
            }
            if (!isset($joined_aliases[$key])) {
                $alias = 'hw_sort_pm_' . $join_idx;
                $join_idx++;
                $joined_aliases[$key] = $alias;
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal monotonic alias hw_sort_pm_N
                $clauses['join'] = (isset($clauses['join']) ? (string) $clauses['join'] : '') . $wpdb->prepare(
                    " LEFT JOIN {$wpdb->postmeta} {$alias} ON ({$alias}.post_id = {$wpdb->posts}.ID AND {$alias}.meta_key = %s)",
                    $key
                );
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $added_meta_join = true;
            }
            $alias = $joined_aliases[$key];
            $expr = "MAX(CAST({$alias}.meta_value AS DECIMAL(30,10)))";
            $parts[] = "({$expr} IS NULL) ASC";
            $parts[] = "{$expr} {$dir}";
        } elseif ($item[0] === 'col') {
            $col = hw_explore_sort_column((string) $item[1]);
            if ($col !== '') {
                $parts[] = "{$wpdb->posts}.{$col} {$dir}";
            }
        }
    }
    if ($added_meta_join && empty($clauses['groupby'])) {
        $clauses['groupby'] = "{$wpdb->posts}.ID";
    }
    if (!empty($parts)) {
        $parts[] = "{$wpdb->posts}.ID DESC";
        $clauses['orderby'] = implode(', ', $parts);
    }
    return $clauses;
}

function hw_explore_probe_where(string $where, WP_Query $query): string {
    if (!(int) $query->get('hw_explore_exclude_probes')) return $where;
    global $wpdb;
    return $where . " AND {$wpdb->posts}.post_title NOT LIKE '%Probe%' AND {$wpdb->posts}.post_title NOT LIKE '%[LOCAL TEST]%' AND {$wpdb->posts}.post_title NOT LIKE '%delete me%' AND {$wpdb->posts}.post_title NOT LIKE '%Vivaria%'";
}

/**
 * @param mixed $filters
 * @return mixed
 */
function hw_explore_query_stories($filters = []) {
    $filters = is_array($filters) ? $filters : [];
    $post_type = hw_explore_get_story_post_type();
    [$sort_by, $sort_dir] = hw_explore_resolve_sort(
        (string) ($filters['sort_by'] ?? 'recently_updated'),
        (string) ($filters['sort_dir'] ?? '')
    );
    $lane = sanitize_key((string) ($filters['lane'] ?? ''));
    $page = max(1, (int) ($filters['page'] ?? 1));
    $per_page = max(1, min(96, (int) ($filters['per_page'] ?? 24)));
    $args = [
        'post_type' => $post_type,
        'post_status' => 'publish',
        'paged' => $page,
        'posts_per_page' => $per_page,
        'ignore_sticky_posts' => true,
        'no_found_rows' => false,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => true,
        'orderby' => 'modified',
        'order' => 'DESC',
        'hw_explore_exclude_probes' => 1,
    ];
    if (!empty($filters['tax_query']) && is_array($filters['tax_query'])) {
        $args['tax_query'] = $filters['tax_query'];
    }
    if (!empty($filters['meta_query']) && is_array($filters['meta_query'])) {
        $args['meta_query'] = $filters['meta_query'];
    }
    $active_lane = sanitize_key((string) ($lane !== '' ? $lane : $sort_by));
    if ($active_lane === 'completed' && taxonomy_exists('story_status')) {
        $tq = isset($args['tax_query']) && is_array($args['tax_query']) ? $args['tax_query'] : [];
        $tq[] = ['taxonomy' => 'story_status', 'field' => 'slug', 'terms' => ['completed'], 'operator' => 'IN'];
        if (count($tq) > 1 && !isset($tq['relation'])) {
            $tq = array_merge(['relation' => 'AND'], $tq);
        }
        $args['tax_query'] = $tq;
    } elseif ($active_lane === 'weekend_reads') {
        if (taxonomy_exists('story_status')) {
            $tq = isset($args['tax_query']) && is_array($args['tax_query']) ? $args['tax_query'] : [];
            $tq[] = ['taxonomy' => 'story_status', 'field' => 'slug', 'terms' => ['completed'], 'operator' => 'IN'];
            if (count($tq) > 1 && !isset($tq['relation'])) {
                $tq = array_merge(['relation' => 'AND'], $tq);
            }
            $args['tax_query'] = $tq;
        }
        $mq = isset($args['meta_query']) && is_array($args['meta_query']) ? $args['meta_query'] : [];
        $mq[] = [
            'key' => 'hw_story_word_count_cached',
            'value' => [10000, 60000],
            'type' => 'NUMERIC',
            'compare' => 'BETWEEN',
        ];
        if (count($mq) > 1 && !isset($mq['relation'])) {
            $mq = array_merge(['relation' => 'AND'], $mq);
        }
        $args['meta_query'] = $mq;
    }
    hw_explore_apply_sort_to_args($args, $sort_by, $sort_dir, $lane);
    return $args;
}

/**
 * @return mixed
 */
function hw_explore_build_story_query_args(WP_REST_Request $request) {
    $sort_by = sanitize_key((string) $request->get_param('sort_by'));
    $sort_dir = sanitize_key((string) $request->get_param('sort_dir'));
    $lane = sanitize_key((string) $request->get_param('lane'));
    $page = max(1, (int) $request->get_param('page'));
    $per_page = (int) $request->get_param('per_page');
    if ($per_page <= 0) {
        $per_page = 24;
    }
    $per_page = min(96, $per_page);
    $tax_query = [];
    $meta_query = [];
    $genre_match_mode = sanitize_key((string) $request->get_param('genre_match_mode'));
    if (!in_array($genre_match_mode, ['any', 'all'], true)) {
        $genre_match_mode = 'any';
    }
    $genre_source = hw_explore_get_genre_source();
    $genre_taxonomy = (string) (($genre_source['taxonomy'] ?? ''));
    $genre = hw_explore_parse_csv_or_array($request->get_param('genre'));
    if (!empty($genre) && $genre_taxonomy !== '') {
        $tax_query[] = [
            'taxonomy' => $genre_taxonomy,
            'field' => 'slug',
            'terms' => $genre,
            'operator' => $genre_match_mode === 'all' ? 'AND' : 'IN',
        ];
    }
    $exclude_genre = hw_explore_parse_csv_or_array($request->get_param('exclude_genre'));
    if (!empty($exclude_genre) && $genre_taxonomy !== '') {
        $tax_query[] = ['taxonomy' => $genre_taxonomy, 'field' => 'slug', 'terms' => $exclude_genre, 'operator' => 'NOT IN'];
    }
    $status = hw_explore_parse_csv_or_array($request->get_param('status'));
    if (!empty($status) && taxonomy_exists('story_status')) {
        $tax_query[] = ['taxonomy' => 'story_status', 'field' => 'slug', 'terms' => $status, 'operator' => 'IN'];
    }
    $story_category = hw_explore_parse_csv_or_array($request->get_param('story_category'));
    $primary_story_category = array_values(array_intersect($story_category, ['original', 'fanfiction']));
    if (!empty($primary_story_category) && taxonomy_exists('story_category')) {
        /* OR across selected types — a story has at most one primary type */
        $tax_query[] = ['taxonomy' => 'story_category', 'field' => 'slug', 'terms' => $primary_story_category, 'operator' => 'IN'];
    }
    $short_story = $request->get_param('short_story');
    if ($short_story !== null && $short_story !== '') {
        $flag = filter_var($short_story, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($flag !== null) {
            $meta_query[] = ['key' => 'hw_story_is_short_story', 'value' => $flag ? '1' : '0', 'compare' => '='];
        }
    }
    $rating_min = $request->get_param('rating_min');
    if ($rating_min !== null && $rating_min !== '') {
        $meta_query[] = ['key' => 'rating_weighted', 'value' => (float) $rating_min, 'compare' => '>=', 'type' => 'NUMERIC'];
    }
    /* Multi length presets: short|medium|long as CSV → OR of word-count ranges */
    $length_presets = hw_explore_parse_csv_or_array($request->get_param('length'));
    $length_presets = array_values(array_intersect($length_presets, ['short', 'medium', 'long']));
    if (!empty($length_presets)) {
        $length_or = ['relation' => 'OR'];
        foreach ($length_presets as $preset) {
            if ($preset === 'short') {
                $length_or[] = ['key' => 'hw_story_word_count_cached', 'value' => 50000, 'compare' => '<', 'type' => 'NUMERIC'];
            } elseif ($preset === 'medium') {
                $length_or[] = [
                    'relation' => 'AND',
                    ['key' => 'hw_story_word_count_cached', 'value' => 50000, 'compare' => '>=', 'type' => 'NUMERIC'],
                    ['key' => 'hw_story_word_count_cached', 'value' => 200000, 'compare' => '<=', 'type' => 'NUMERIC'],
                ];
            } elseif ($preset === 'long') {
                $length_or[] = ['key' => 'hw_story_word_count_cached', 'value' => 200000, 'compare' => '>', 'type' => 'NUMERIC'];
            }
        }
        if (count($length_or) > 1) {
            $meta_query[] = $length_or;
        }
    } else {
        $length_min = $request->get_param('length_words_min');
        $length_max = $request->get_param('length_words_max');
        if ($length_min !== null && $length_min !== '') {
            $meta_query[] = ['key' => 'hw_story_word_count_cached', 'value' => (int) $length_min, 'compare' => '>=', 'type' => 'NUMERIC'];
        }
        if ($length_max !== null && $length_max !== '') {
            $meta_query[] = ['key' => 'hw_story_word_count_cached', 'value' => (int) $length_max, 'compare' => '<=', 'type' => 'NUMERIC'];
        }
    }
    $upd_min = $request->get_param('updates_per_week_min');
    $upd_max = $request->get_param('updates_per_week_max');
    if ($upd_min !== null && $upd_min !== '') {
        $meta_query[] = ['key' => 'hw_updates_per_week', 'value' => (float) $upd_min, 'compare' => '>=', 'type' => 'NUMERIC'];
    }
    if ($upd_max !== null && $upd_max !== '') {
        $meta_query[] = ['key' => 'hw_updates_per_week', 'value' => (float) $upd_max, 'compare' => '<=', 'type' => 'NUMERIC'];
    }
    /* Maturity: everyone|teen|mature|explicit. Unrated stories count as Everyone.
       The reader's content settings are ANDed in below, so a rating they hide never shows. */
    $content_ratings = array_values(array_intersect(
        hw_explore_parse_csv_or_array($request->get_param('content_rating')),
        ['everyone', 'teen', 'mature', 'explicit']
    ));
    if (!empty($content_ratings)) {
        $rating_or = [
            'relation' => 'OR',
            ['key' => 'hw_story_content_rating', 'value' => $content_ratings, 'compare' => 'IN'],
        ];
        if (in_array('everyone', $content_ratings, true)) {
            $rating_or[] = ['key' => 'hw_story_content_rating', 'compare' => 'NOT EXISTS'];
            $rating_or[] = ['key' => 'hw_story_content_rating', 'value' => '', 'compare' => '='];
        }
        $meta_query[] = $rating_or;
    }
    /* Language: english|spanish|french|german. Stories saved before the field default to English. */
    $languages = array_values(array_intersect(
        hw_explore_parse_csv_or_array($request->get_param('language')),
        ['english', 'spanish', 'french', 'german']
    ));
    if (!empty($languages)) {
        $language_or = [
            'relation' => 'OR',
            ['key' => 'hw_story_language', 'value' => $languages, 'compare' => 'IN'],
        ];
        if (in_array('english', $languages, true)) {
            $language_or[] = ['key' => 'hw_story_language', 'compare' => 'NOT EXISTS'];
            $language_or[] = ['key' => 'hw_story_language', 'value' => '', 'compare' => '='];
        }
        $meta_query[] = $language_or;
    }
    /* Updated within: week|month|3months|year, from the last published chapter time. */
    $updated_within = sanitize_key((string) $request->get_param('updated_within'));
    $updated_spans = [
        'week' => 7 * DAY_IN_SECONDS,
        'month' => 30 * DAY_IN_SECONDS,
        '3months' => 90 * DAY_IN_SECONDS,
        'year' => 365 * DAY_IN_SECONDS,
    ];
    if (isset($updated_spans[$updated_within])) {
        $meta_query[] = [
            'key' => 'hw_last_updated_ts',
            'value' => time() - $updated_spans[$updated_within],
            'compare' => '>=',
            'type' => 'NUMERIC',
        ];
    }
    /* AI disclosure filter: all | human_only | human_verified. */
    $ai_disclosure = sanitize_key((string) $request->get_param('ai_disclosure'));
    if ($ai_disclosure === 'human_only') {
        $meta_query[] = [
            'relation' => 'OR',
            ['key' => 'hw_story_ai_disclosure', 'value' => 'human_written', 'compare' => '='],
            ['key' => 'hw_story_ai_disclosure', 'compare' => 'NOT EXISTS'],
            ['key' => 'hw_story_ai_disclosure', 'value' => '', 'compare' => '='],
        ];
    } elseif ($ai_disclosure === 'human_verified') {
        $meta_query[] = [
            'relation' => 'AND',
            [
                'relation' => 'OR',
                ['key' => 'hw_story_ai_disclosure', 'value' => 'human_written', 'compare' => '='],
                ['key' => 'hw_story_ai_disclosure', 'compare' => 'NOT EXISTS'],
                ['key' => 'hw_story_ai_disclosure', 'value' => '', 'compare' => '='],
            ],
            [
                'key' => 'hw_story_human_verified',
                'value' => '1',
                'compare' => '=',
            ],
        ];
    }
    if (function_exists('hw_account_content_meta_query_clauses')) {
        foreach (hw_account_content_meta_query_clauses(get_current_user_id()) as $clause) {
            $meta_query[] = $clause;
        }
    }
    $tag_match_mode = sanitize_key((string) $request->get_param('tag_match_mode'));
    if (!in_array($tag_match_mode, ['any', 'all'], true)) {
        $tag_match_mode = 'any';
    }
    $tag_include_ids = [];
    $tag_exclude_ids = [];
    foreach (array_keys(hw_story_tag_category_defs()) as $cat_slug) {
        $term_ids = hw_explore_resolve_tag_term_ids($cat_slug, $request->get_param($cat_slug));
        if (!empty($term_ids)) {
            $tag_include_ids = array_merge($tag_include_ids, $term_ids);
        }
        $exclude_term_ids = hw_explore_resolve_tag_term_ids($cat_slug, $request->get_param('exclude_' . $cat_slug));
        if (!empty($exclude_term_ids)) {
            $tag_exclude_ids = array_merge($tag_exclude_ids, $exclude_term_ids);
        }
    }
    $flat_tags = array_values(array_unique(array_merge(
        hw_explore_parse_csv_or_array($request->get_param('tags')),
        hw_explore_parse_csv_or_array($request->get_param('tag'))
    )));
    if (!empty($flat_tags) && taxonomy_exists('story_tag')) {
        $flat_terms = get_terms([
            'taxonomy' => 'story_tag',
            'hide_empty' => false,
            'slug' => $flat_tags,
        ]);
        if (!is_wp_error($flat_terms)) {
            foreach ((array) $flat_terms as $ft) {
                if ($ft instanceof WP_Term) {
                    $tag_include_ids[] = (int) $ft->term_id;
                }
            }
        }
    }
    $tag_include_ids = array_values(array_unique(array_map('intval', $tag_include_ids)));
    $tag_exclude_ids = array_values(array_unique(array_map('intval', $tag_exclude_ids)));
    if (!empty($tag_include_ids)) {
        $tag_source = hw_explore_get_tag_source();
        $tag_tax = (string) (($tag_source['taxonomy'] ?? 'story_tag'));
        $tax_query[] = [
            'taxonomy' => $tag_tax,
            'field' => 'term_id',
            'terms' => $tag_include_ids,
            'operator' => $tag_match_mode === 'all' ? 'AND' : 'IN',
        ];
    }
    if (!empty($tag_exclude_ids)) {
        $tag_source = hw_explore_get_tag_source();
        $tag_tax = (string) (($tag_source['taxonomy'] ?? 'story_tag'));
        $tax_query[] = [
            'taxonomy' => $tag_tax,
            'field' => 'term_id',
            'terms' => $tag_exclude_ids,
            'operator' => 'NOT IN',
        ];
    }
    if (!empty($tax_query)) {
        if (count($tax_query) > 1) {
            $tax_query = array_merge(['relation' => 'AND'], $tax_query);
        }
        $args['tax_query'] = $tax_query;
    }
    if (!empty($meta_query)) {
        if (count($meta_query) > 1) {
            $meta_query = array_merge(['relation' => 'AND'], $meta_query);
        }
    }
    $search = sanitize_text_field((string) $request->get_param('search'));
    /* Pass filters into query_stories so dual catalog+lane sort can merge meta_query. */
    $args = hw_explore_query_stories([
        'sort_by' => $sort_by,
        'sort_dir' => $sort_dir,
        'lane' => $lane,
        'page' => $page,
        'per_page' => $per_page,
        'tax_query' => $tax_query,
        'meta_query' => $meta_query,
    ]);

    // Enforce Story Trust eligibility gate + multi-field search index + hide_library exclusion.
    $post_in = null;
    if (apply_filters('hw_explore_enforce_story_trust', true, $request)) {
        $eligible_ids = hw_explore_eligible_story_ids();
        if (is_array($eligible_ids)) {
            $post_in = $eligible_ids;
        }
    }
    if ($search !== '') {
        if (function_exists('hw_explore_search_story_ids')) {
            $search_ids = hw_explore_search_story_ids($search, 500);
            $post_in = ($post_in === null) ? $search_ids : array_values(array_intersect($search_ids, $post_in));
        } else {
            $args['s'] = $search;
        }
    }
    $hide_modes = function_exists('hw_explore_parse_hide_library_modes')
        ? hw_explore_parse_hide_library_modes($request->get_param('hide_library'))
        : [];
    $hidden_ids = (!empty($hide_modes) && function_exists('hw_explore_hidden_story_ids_for_viewer'))
        ? hw_explore_hidden_story_ids_for_viewer($hide_modes)
        : [];
    if (!empty($hidden_ids)) {
        if ($post_in !== null) {
            $post_in = array_values(array_diff($post_in, $hidden_ids));
        } else {
            $existing_not = isset($args['post__not_in']) && is_array($args['post__not_in']) ? $args['post__not_in'] : [];
            $args['post__not_in'] = array_values(array_unique(array_merge($existing_not, $hidden_ids)));
        }
    }
    if ($post_in !== null) {
        $args['post__in'] = !empty($post_in) ? $post_in : [0];
    }
    return $args;
}

/**
 * Published chapter count for Explore cards (uses found_posts, does not load all chapter rows).
 * @param mixed $story_id
 * @return mixed
 */
function hw_explore_count_published_chapters($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return 0;
    }
    $cached = metadata_exists('post', $story_id, 'hw_story_published_chapter_count')
        ? max(0, (int) get_post_meta($story_id, 'hw_story_published_chapter_count', true))
        : null;
    if ($cached !== null && $cached >= 0) {
        return $cached;
    }
    if (function_exists('hw_story_refresh_chapter_catalog')) {
        $catalog = hw_story_refresh_chapter_catalog($story_id);
        return max(0, (int) ($catalog['count'] ?? 0));
    }
    $base = [
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => false,
        'ignore_sticky_posts' => true,
        'update_post_meta_cache' => false,
        'update_term_meta_cache' => false,
    ];
    $q = new WP_Query(array_merge($base, [
        'meta_query' => [[
            'key' => 'story',
            'value' => $story_id,
            'compare' => '=',
        ]],
    ]));
    $n = (int) $q->found_posts;
    if ($n > 0) {
        return $n;
    }
    $q2 = new WP_Query(array_merge($base, [
        'post_parent' => $story_id,
        'meta_query' => [],
    ]));
    return (int) $q2->found_posts;
}
