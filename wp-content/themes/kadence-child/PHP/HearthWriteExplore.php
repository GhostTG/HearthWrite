<?php
/**
 * Explore REST (hw/v1), admin tools, enqueue, and React island shortcode.
 * Loaded by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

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

function hw_explore_sort_map() {
    // Public score family (Wave S / Wave 4) + catalog / utility sorts.
    // Direction pairs (title Aâ€“Z / Zâ€“A, word count high/low) use one key + sort_dir.
    return [
        'momentum' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_momentum_score', 'order' => 'DESC'],
        'consistency' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_consistency_score', 'order' => 'DESC'],
        'popularity' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_popularity_score', 'order' => 'DESC'],
        'hidden_gem' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_hidden_gem_score', 'order' => 'DESC'],
        'bingeability' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_bingeability_score', 'order' => 'DESC'],
        'critical' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_critical_score', 'order' => 'DESC'],
        'acclaim' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_critical_score', 'order' => 'DESC'],
        'most_readers' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_story_unique_reader_count', 'order' => 'DESC'],
        'most_views' => ['orderby' => 'meta_value_num', 'meta_key' => 'total_views', 'order' => 'DESC'],
        'highest_rated' => ['orderby' => 'meta_value_num', 'meta_key' => 'rating_weighted', 'order' => 'DESC'],
        'most_followed' => ['orderby' => 'meta_value_num', 'meta_key' => 'follow_count', 'order' => 'DESC'],
        'recently_updated' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_last_updated_ts', 'order' => 'DESC'],
        'new' => ['orderby' => 'date', 'order' => 'DESC'],
        'published' => ['orderby' => 'date', 'order' => 'DESC'],
        'oldest' => ['orderby' => 'date', 'order' => 'ASC'],
        'title' => ['orderby' => 'title', 'order' => 'ASC'],
        'title_az' => ['orderby' => 'title', 'order' => 'ASC'],
        'title_za' => ['orderby' => 'title', 'order' => 'DESC'],
        'word_count' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_story_word_count_cached', 'order' => 'DESC'],
        'word_count_asc' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_story_word_count_cached', 'order' => 'ASC'],
        'chapters' => ['orderby' => 'meta_value_num', 'meta_key' => 'hw_story_published_chapter_count', 'order' => 'DESC'],
    ];
}

/**
 * Legacy direction-encoded keys â†’ canonical sort + direction.
 *
 * @return array<string, array{0:string,1:string}>
 */
function hw_explore_sort_aliases() {
    return [
        'title_az' => ['title', 'ASC'],
        'title_za' => ['title', 'DESC'],
        'word_count_asc' => ['word_count', 'ASC'],
        'oldest' => ['published', 'ASC'],
    ];
}

/**
 * @param string $sort_by
 * @param string $sort_dir Optional ASC|DESC override.
 * @return array{0:string,1:string} Canonical sort key + ASC|DESC.
 */
function hw_explore_resolve_sort($sort_by, $sort_dir = '') {
    $sort_by = sanitize_key((string) $sort_by);
    $implied_dir = '';
    $aliases = hw_explore_sort_aliases();
    if (isset($aliases[$sort_by])) {
        $implied_dir = $aliases[$sort_by][1];
        $sort_by = $aliases[$sort_by][0];
    }
    $map = hw_explore_sort_map();
    if ($sort_by === '' || !isset($map[$sort_by])) {
        $sort_by = 'recently_updated';
    }
    $requested = strtoupper(sanitize_key((string) $sort_dir));
    if ($requested === 'ASC' || $requested === 'DESC') {
        return [$sort_by, $requested];
    }
    if ($implied_dir === 'ASC' || $implied_dir === 'DESC') {
        return [$sort_by, $implied_dir];
    }
    $fallback = strtoupper((string) ($map[$sort_by]['order'] ?? 'DESC'));
    return [$sort_by, ($fallback === 'ASC') ? 'ASC' : 'DESC'];
}

/**
 * Default direction for a canonical sort key (used when picking a Sort by option).
 */
function hw_explore_default_sort_dir($sort_by) {
    [, $dir] = hw_explore_resolve_sort($sort_by, '');
    return $dir;
}

function hw_explore_apply_meta_sort(array &$args, $meta_key, $direction = 'DESC') {
    $meta_key = sanitize_key((string) $meta_key);
    $direction = strtoupper((string) $direction) === 'ASC' ? 'ASC' : 'DESC';
    if ($meta_key === '') {
        return;
    }
    $args['meta_query'] = [
        'relation' => 'OR',
        'explore_sort_metric' => [
            'key' => $meta_key,
            'compare' => 'EXISTS',
            'type' => 'NUMERIC',
        ],
        'explore_sort_metric_missing' => [
            'key' => $meta_key,
            'compare' => 'NOT EXISTS',
        ],
    ];
    $args['orderby'] = [
        'explore_sort_metric' => $direction,
        'date' => 'DESC',
    ];
}

function hw_explore_get_story_post_type() {
    static $resolved = null;
    if ($resolved !== null) return $resolved;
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
            return $resolved;
        }
    }
    $resolved = post_type_exists('story') ? 'story' : 'post';
    return $resolved;
}

function hw_explore_detect_taxonomy_for_post_type($preferred, $post_type) {
    $post_type = sanitize_key((string) $post_type);
    $fallback = '';
    foreach ((array) $preferred as $tax) {
        $tax = sanitize_key((string) $tax);
        if ($tax === '' || !taxonomy_exists($tax)) continue;
        $obj = get_taxonomy($tax);
        if (!$obj) continue;
        if (in_array($post_type, (array) ($obj->object_type ?? []), true)) {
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

function hw_explore_get_genre_source() {
    $post_type = hw_explore_get_story_post_type();
    $tax = hw_explore_detect_taxonomy_for_post_type(['genre', 'story_genre'], $post_type);
    if ($tax !== '') {
        return ['type' => 'taxonomy', 'taxonomy' => $tax, 'source_name' => 'taxonomy:' . $tax];
    }
    return ['type' => 'none', 'source_name' => 'none'];
}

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
add_action('init', 'hw_explore_reclass_genre_terms_as_tags', 27);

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
        ];
    }
    foreach ($groups as $cat => $rows) {
        usort($rows, static function ($a, $b) {
            return strnatcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });
        $groups[$cat] = $rows;
    }
    return $groups;
}

/**
 * Apply primary catalog/ranking sort, optionally with a ranking-lane secondary.
 *
 * @param array  $args     WP_Query args (by ref).
 * @param string $sort_by  Canonical sort key.
 * @param string $sort_dir ASC|DESC.
 * @param string $lane     Optional ranking lane when combined with a catalog sort.
 */
function hw_explore_apply_sort_to_args(array &$args, $sort_by, $sort_dir, $lane = '') {
    $sort_map = hw_explore_sort_map();
    [$sort_by, $sort_dir] = hw_explore_resolve_sort($sort_by, $sort_dir);
    $lane = sanitize_key((string) $lane);
    if ($lane === 'acclaim') {
        $lane = 'critical';
    }
    $sort_config = (array) ($sort_map[$sort_by] ?? []);
    $lane_config = ($lane !== '' && $lane !== $sort_by && isset($sort_map[$lane]))
        ? (array) $sort_map[$lane]
        : [];
    $lane_meta = sanitize_key((string) ($lane_config['meta_key'] ?? ''));
    $use_lane_secondary = $lane_meta !== ''
        && !empty($lane_config['orderby'])
        && $lane_config['orderby'] === 'meta_value_num';

    $primary_is_meta = !empty($sort_config['meta_key'])
        && !empty($sort_config['orderby'])
        && $sort_config['orderby'] === 'meta_value_num';

    /* Score sorts (Trending, Readers, ...) must not drop stories that have no score yet.
       Ordering a WP_Query by meta_key / an EXISTS clause turns into an INNER JOIN and
       silently hides them, so these sorts go through hw_explore_meta_sort_clauses():
       one indexed lookup per story, scored stories first, unscored ones at the end. */
    $order = [];
    if ($primary_is_meta) {
        $order[] = ['meta', sanitize_key((string) $sort_config['meta_key']), $sort_dir];
        if ($use_lane_secondary) {
            $order[] = ['meta', $lane_meta, 'DESC'];
        }
        $order[] = ['col', 'modified', 'DESC'];
    } elseif (!empty($sort_config['orderby'])) {
        $primary = (string) $sort_config['orderby'];
        if ($use_lane_secondary && hw_explore_sort_column($primary) !== '') {
            $order[] = ['col', $primary, $sort_dir];
            $order[] = ['meta', $lane_meta, 'DESC'];
        } else {
            $args['orderby'] = $primary;
            $args['order'] = $sort_dir;
            return;
        }
    }
    if (!empty($order)) {
        /* Plain fallback order if the clauses filter is not running for some reason. */
        $args['orderby'] = 'modified';
        $args['order'] = 'DESC';
        $args['hw_explore_order'] = $order;
    }
}

/**
 * Posts column for a simple WP orderby name, or '' when not supported here.
 */
function hw_explore_sort_column($orderby) {
    $map = ['date' => 'post_date', 'modified' => 'post_modified', 'title' => 'post_title', 'ID' => 'ID'];
    return $map[(string) $orderby] ?? '';
}

/**
 * ORDER BY for Explore's score sorts (query var `hw_explore_order`). Stories without
 * the score sort after every scored story instead of being dropped from results.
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
            $value = $wpdb->prepare(
                "(SELECT MAX(CAST(hw_pm.meta_value AS DECIMAL(30,10))) FROM {$wpdb->postmeta} hw_pm WHERE hw_pm.post_id = {$wpdb->posts}.ID AND hw_pm.meta_key = %s)",
                $key
            );
            $parts[] = "({$value} IS NULL) ASC";
            $parts[] = "{$value} {$dir}";
        } elseif ($item[0] === 'col') {
            $col = hw_explore_sort_column((string) $item[1]);
            if ($col !== '') {
                $parts[] = "{$wpdb->posts}.{$col} {$dir}";
            }
        }
    }
    if (!empty($parts)) {
        $parts[] = "{$wpdb->posts}.ID DESC";
        $clauses['orderby'] = implode(', ', $parts);
    }
    return $clauses;
}
add_filter('posts_clauses', 'hw_explore_meta_sort_clauses', 20, 2);

function hw_explore_probe_where(string $where, WP_Query $query): string {
    if (!(int) $query->get('hw_explore_exclude_probes')) return $where;
    global $wpdb;
    return $where . " AND {$wpdb->posts}.post_title NOT LIKE '%Probe%' AND {$wpdb->posts}.post_title NOT LIKE '%[LOCAL TEST]%' AND {$wpdb->posts}.post_title NOT LIKE '%delete me%' AND {$wpdb->posts}.post_title NOT LIKE '%Vivaria%'";
}
add_filter('posts_where', 'hw_explore_probe_where', 20, 2);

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
    hw_explore_apply_sort_to_args($args, $sort_by, $sort_dir, $lane);
    return $args;
}

function hw_explore_run_diagnostics($emit_logs = true) {
    global $wpdb;
    $report = [
        'story_post_type' => hw_explore_get_story_post_type(),
        'genre_source' => hw_explore_get_genre_source(),
        'tag_source' => hw_explore_get_tag_source(),
        'post_types' => [],
        'taxonomies' => [],
        'story_pod_fields' => [],
        'story_samples' => [],
        'candidate_sources' => [],
    ];
    foreach (get_post_types(['public' => true], 'objects') as $pt) {
        $pub = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='publish'", $pt->name));
        $draft = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type=%s AND post_status='draft'", $pt->name));
        $report['post_types'][] = [
            'slug' => (string) $pt->name,
            'label' => (string) ($pt->label ?? $pt->name),
            'publish' => $pub,
            'draft' => $draft,
        ];
    }
    foreach (get_taxonomies([], 'objects') as $tax) {
        $terms = get_terms(['taxonomy' => $tax->name, 'hide_empty' => false, 'number' => 20]);
        $samples = [];
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $t) {
                if ($t instanceof WP_Term) $samples[] = (string) $t->name;
            }
        }
        $report['taxonomies'][] = [
            'slug' => (string) $tax->name,
            'object_types' => array_values((array) ($tax->object_type ?? [])),
            'term_count' => (int) wp_count_terms(['taxonomy' => $tax->name, 'hide_empty' => false]),
            'public' => !empty($tax->public),
            'show_ui' => !empty($tax->show_ui),
            'show_in_rest' => !empty($tax->show_in_rest),
            'sample_terms' => $samples,
        ];
    }
    if (function_exists('pods')) {
        $story_pod = pods($report['story_post_type']);
        if ($story_pod && method_exists($story_pod, 'fields')) {
            foreach ((array) $story_pod->fields() as $name => $def) {
                $report['story_pod_fields'][] = [
                    'name' => (string) $name,
                    'type' => (string) ($def['type'] ?? ''),
                    'pick_object' => (string) ($def['pick_object'] ?? ''),
                    'pick_val' => (string) ($def['pick_val'] ?? ''),
                ];
            }
        }
    }
    $story_ids = get_posts([
        'post_type' => (string) $report['story_post_type'],
        'post_status' => ['publish', 'draft'],
        'numberposts' => 10,
        'orderby' => 'date',
        'order' => 'DESC',
        'fields' => 'ids',
    ]);
    $genre_tax = (string) (($report['genre_source']['taxonomy'] ?? ''));
    $tag_tax = (string) (($report['tag_source']['taxonomy'] ?? ''));
    foreach ((array) $story_ids as $sid_raw) {
        $sid = absint($sid_raw);
        $p = get_post($sid);
        if (!$p instanceof WP_Post) continue;
        $taxes = [];
        foreach (array_filter([$genre_tax, $tag_tax, 'story_status', 'story_category']) as $tax_slug) {
            $terms = wp_get_post_terms($sid, $tax_slug, ['fields' => 'names']);
            $taxes[$tax_slug] = is_wp_error($terms) ? [] : array_values((array) $terms);
        }
        $report['story_samples'][] = [
            'id' => $sid,
            'post_title' => (string) $p->post_title,
            'post_status' => (string) $p->post_status,
            'post_type' => (string) $p->post_type,
            'taxonomies' => $taxes,
        ];
    }
    $needles = ['Fantasy', 'Romance', 'Sci-Fi', 'Progression', 'LitRPG', 'Adventure', 'Mystery', 'Dark Fantasy'];
    foreach ($needles as $needle) {
        $like = '%' . $wpdb->esc_like($needle) . '%';
        $term_rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT t.name, t.slug, tt.taxonomy
             FROM {$wpdb->terms} t
             JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
             WHERE t.name LIKE %s
             ORDER BY tt.taxonomy, t.name
             LIMIT 20",
            $like
        ), ARRAY_A);
        $meta_rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT meta_key, COUNT(*) AS hits
             FROM {$wpdb->postmeta}
             WHERE meta_value LIKE %s
             GROUP BY meta_key
             ORDER BY hits DESC
             LIMIT 10",
            $like
        ), ARRAY_A);
        $report['candidate_sources'][] = [
            'needle' => $needle,
            'term_matches' => $term_rows,
            'postmeta_key_hits' => $meta_rows,
        ];
    }
    if ($emit_logs && defined('WP_DEBUG') && WP_DEBUG) {
        error_log('[HW Explore Diagnostic] post types: ' . wp_json_encode($report['post_types']));
        error_log('[HW Explore Diagnostic] taxonomies: ' . wp_json_encode($report['taxonomies']));
        error_log('[HW Explore Diagnostic] story pod fields: ' . wp_json_encode($report['story_pod_fields']));
        error_log('[HW Explore Diagnostic] story samples: ' . wp_json_encode($report['story_samples']));
        error_log('[HW Explore Diagnostic] genre/tag candidate sources: ' . wp_json_encode($report['candidate_sources']));
    }
    return $report;
}

function hw_explore_diag_enabled() {
    return current_user_can('manage_options')
        && defined('WP_DEBUG')
        && WP_DEBUG
        && !empty($_GET['hw_explore_diag']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        && (string) $_GET['hw_explore_diag'] === '1'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
}

add_action('admin_init', static function () {
    if (!is_admin() || !hw_explore_diag_enabled()) return;
    hw_explore_run_diagnostics(true);
});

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
        /* OR across selected types â€” a story has at most one primary type */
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
    /* Multi length presets: short|medium|long as CSV â†’ OR of word-count ranges */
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
    if ($search !== '') {
        $args['s'] = $search;
    }
    return $args;
}

/**
 * Published chapter count for Explore cards (uses found_posts, does not load all chapter rows).
 */
function hw_explore_count_published_chapters($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return 0;
    }
    $cached = metadata_exists('post', $story_id, 'hw_story_published_chapter_count')
        ? max(0, (int) get_post_meta($story_id, 'hw_story_published_chapter_count', true))
        : null;
    if ($cached !== null && $cached > 0) {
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

/**
 * Controlled (non-random) promo insertion for discovery grids.
 * Mirrors frontend/src/lib/insertPromoSlots.ts.
 *
 * @param array<int,mixed> $organics
 * @param array<int,array<string,mixed>> $promos
 * @param array{every?:int,offset?:int,max?:int,section?:string} $rules
 * @return array<int,array{kind:string,item:mixed,slotIndex?:int}>
 */
function hw_explore_insert_promo_slots(array $organics, array $promos, array $rules = []) {
    $every = max(1, (int) ($rules['every'] ?? 6));
    $offset = max(0, (int) ($rules['offset'] ?? 2));
    $max = max(0, (int) ($rules['max'] ?? 3));

    if (empty($organics)) {
        return [];
    }
    if (empty($promos) || $max === 0) {
        $out = [];
        foreach ($organics as $item) {
            $out[] = ['kind' => 'organic', 'item' => $item];
        }
        return $out;
    }

    $out = [];
    $promo_cursor = 0;
    $since_last = 0;
    $organics_seen = 0;
    $promo_cap = min($max, count($promos));

    foreach ($organics as $organic) {
        $out[] = ['kind' => 'organic', 'item' => $organic];
        $organics_seen++;
        $since_last++;

        if ($promo_cursor < $promo_cap && $organics_seen >= $offset && $since_last >= $every) {
            $out[] = [
                'kind' => 'promo',
                'item' => $promos[$promo_cursor],
                'slotIndex' => $promo_cursor,
            ];
            $promo_cursor++;
            $since_last = 0;
        }
    }

    return $out;
}

/**
 * Internal promo cards eligible for Explore grid cells.
 *
 * @return array<int,array<string,mixed>>
 */
function hw_explore_get_grid_promos() {
    $urls = function_exists('hw_feature_promo_urls') ? hw_feature_promo_urls() : [
        'contests' => home_url('/writing-arena/'),
        'quest_board' => home_url('/job-board/'),
        'guidebook' => home_url('/guidebook/'),
    ];

    $promos = [
        [
            'id' => 'explore-arena',
            'title' => __('This weekâ€™s Weekly Prompt', 'default'),
            'url' => (string) ($urls['contests'] ?? home_url('/writing-arena/')),
            'excerpt' => __('A warm prompt, a shared hearth, and a chance to be discovered.', 'default'),
            'variant' => 'arena',
            'cta_label' => __('Open Weekly Prompts', 'default'),
            'sponsor_label' => __('Weekly Prompts', 'default'),
        ],
        [
            'id' => 'explore-quest',
            'title' => __('Quest Board is live', 'default'),
            'url' => (string) ($urls['quest_board'] ?? $urls['job_board'] ?? home_url('/job-board/')),
            'excerpt' => __('Answer callings, earn XP, and keep the ember burning.', 'default'),
            'variant' => 'feature',
            'cta_label' => __('Open board', 'default'),
            'sponsor_label' => __('Hearthwrite', 'default'),
        ],
    ];

    /**
     * Filter Explore in-grid promo cards (same cell footprint as story cards).
     *
     * @param array<int,array<string,mixed>> $promos
     */
    return apply_filters('hw_explore_grid_promos', $promos);
}

/**
 * @param array<string,mixed> $promo
 */
function hw_explore_render_promo_card_html(array $promo) {
    $variant = sanitize_key((string) ($promo['variant'] ?? 'internal'));
    if ($variant === '') {
        $variant = 'internal';
    }
    $label = (string) ($promo['sponsor_label'] ?? '');
    if ($label === '') {
        $labels = [
            'external' => __('Sponsored', 'default'),
            'internal' => __('Hearthwrite', 'default'),
            'story' => __('Promoted story', 'default'),
            'arena' => __('Weekly Prompts', 'default'),
            'competition' => __('Competition', 'default'),
            'feature' => __('Featured', 'default'),
        ];
        $label = $labels[$variant] ?? $labels['internal'];
    }
    $title = (string) ($promo['title'] ?? '');
    $url = (string) ($promo['url'] ?? '#');
    $excerpt = (string) ($promo['excerpt'] ?? '');
    $cta = (string) ($promo['cta_label'] ?? '');
    $cover = (string) ($promo['cover'] ?? '');
    $is_text = $cover === '';
    $cover_style = $cover !== '' ? ' style="background-image:url(' . esc_url($cover) . ')"' : '';
    $card_class = 'hw-promo-card hw-promo-card--' . $variant . ($is_text ? ' hw-promo-card--text' : '');

    ob_start();
    ?>
    <a
      class="<?php echo esc_attr($card_class); ?>"
      href="<?php echo esc_url($url); ?>"
      data-hw-promo-id="<?php echo esc_attr((string) ($promo['id'] ?? '')); ?>"
      data-hw-promo-variant="<?php echo esc_attr($variant); ?>"
    >
      <?php if (!$is_text) : ?>
        <span class="hw-promo-card__badge"><?php echo esc_html($label); ?></span>
      <?php endif; ?>
      <span class="hw-promo-card__cover<?php echo $is_text ? ' hw-promo-card__cover--text' : ''; ?>"<?php echo $is_text ? '' : ' aria-hidden="true"'; ?><?php echo $cover_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
        <?php if ($is_text) : ?>
          <span class="hw-promo-card__badge"><?php echo esc_html($label); ?></span>
          <span class="hw-promo-card__body hw-promo-card__body--stage">
            <span class="hw-promo-card__title"><?php echo esc_html($title); ?></span>
            <?php if ($excerpt !== '') : ?>
              <span class="hw-promo-card__excerpt"><?php echo esc_html($excerpt); ?></span>
            <?php endif; ?>
            <?php if ($cta !== '') : ?>
              <span class="hw-promo-card__cta"><?php echo esc_html($cta); ?></span>
            <?php endif; ?>
          </span>
        <?php endif; ?>
      </span>
      <?php if (!$is_text) : ?>
        <span class="hw-promo-card__body">
          <span class="hw-promo-card__title"><?php echo esc_html($title); ?></span>
          <?php if ($excerpt !== '') : ?>
            <span class="hw-promo-card__excerpt"><?php echo esc_html($excerpt); ?></span>
          <?php endif; ?>
          <?php if ($cta !== '') : ?>
            <span class="hw-promo-card__cta"><?php echo esc_html($cta); ?></span>
          <?php endif; ?>
        </span>
      <?php endif; ?>
    </a>
    <?php
    return (string) ob_get_clean();
}

/**
 * Plain text for the Room preview modal. $limit 0 keeps the whole string.
 */
function hw_explore_room_plain_text($raw, $limit = 0) {
    $text = wp_strip_all_tags(strip_shortcodes((string) $raw));
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text);
    $text = trim((string) $text);
    $limit = (int) $limit;
    if ($limit > 0 && function_exists('mb_strlen') && mb_strlen($text) > $limit) {
        $cut = mb_substr($text, 0, $limit);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > (int) ($limit * 0.75)) {
            $cut = mb_substr($cut, 0, $space);
        }
        $text = rtrim($cut, " \t.,;:…—-") . '…';
    }
    return $text;
}

/**
 * Published chapter 1 (lowest chapter_number), else the earliest chapter.
 *
 * @return WP_Post|null
 */
function hw_explore_room_first_chapter($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return null;
    }
    $numbered = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
        'meta_key' => 'chapter_number',
        'orderby' => 'meta_value_num',
        'order' => 'ASC',
        'meta_query' => [
            [
                'key' => 'story',
                'value' => (string) $story_id,
                'compare' => '=',
            ],
        ],
    ]);
    if (!empty($numbered->posts[0]) && $numbered->posts[0] instanceof WP_Post) {
        return $numbered->posts[0];
    }
    if (function_exists('hw_hero_get_first_chapter')) {
        $fallback = hw_hero_get_first_chapter($story_id);
        return $fallback instanceof WP_Post ? $fallback : null;
    }
    return null;
}

/**
 * One-story payload for the Room Explore preview modal.
 * Same route as the grid (`?preview=`), so no new REST registration.
 * Runs only when the Room flag is on. Does not touch the list query.
 *
 * @return array<string,mixed>|WP_Error
 */
function hw_explore_room_story_preview($story_id) {
    $story_id = absint($story_id);
    $type = function_exists('hw_explore_get_story_post_type') ? hw_explore_get_story_post_type() : 'story';
    $post = get_post($story_id);
    if (!$post instanceof WP_Post || $post->post_type !== $type || $post->post_status !== 'publish') {
        return new WP_Error('hw_explore_preview_unavailable', __('Story not found.', 'default'), ['status' => 404]);
    }
    $content_key = 'hw_story_content_rating';
    $rating = function_exists('hw_hero_meta')
        ? sanitize_key((string) hw_hero_meta($story_id, $content_key, ''))
        : '';
    $blocked = function_exists('hw_account_content_blocked_ratings')
        ? hw_account_content_blocked_ratings(get_current_user_id())
        : ['explicit'];
    if ($rating !== '' && in_array($rating, $blocked, true)) {
        return new WP_Error('hw_explore_preview_unavailable', __('Story not found.', 'default'), ['status' => 404]);
    }

    $synopsis = '';
    if (has_excerpt($story_id)) {
        $synopsis = hw_explore_room_plain_text(get_post_field('post_excerpt', $story_id), 1200);
    }
    $subtitle_key = 'hw_story_subtitle';
    if ($synopsis === '' && function_exists('hw_hero_meta')) {
        $synopsis = hw_explore_room_plain_text(hw_hero_meta($story_id, $subtitle_key, ''), 400);
    }
    if ($synopsis === '') {
        $synopsis = hw_explore_room_plain_text(wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $story_id)), 80, '…'), 0);
    }

    $author_id = (int) $post->post_author;
    $author_url = '';
    if ($author_id > 0) {
        $author_url = function_exists('hw_profile_url_for_user')
            ? (string) hw_profile_url_for_user($author_id)
            : (string) get_author_posts_url($author_id);
    }
    $continue = function_exists('hw_get_continue_reading_url')
        ? (string) hw_get_continue_reading_url($story_id)
        : (string) get_permalink($story_id);
    if ($continue === '') {
        $continue = (string) get_permalink($story_id);
    }
    $following = function_exists('hw_reader_follows_story') && hw_reader_follows_story($story_id);

    $chapter_payload = null;
    $chapter = hw_explore_room_first_chapter($story_id);
    if ($chapter instanceof WP_Post) {
        $text = hw_explore_room_plain_text($chapter->post_content, 600);
        if ($text !== '') {
            $number = trim((string) get_post_meta($chapter->ID, 'chapter_number', true));
            if ($number === '') {
                $number = '1';
            }
            $chapter_payload = [
                'label' => sprintf(
                    /* translators: %s: chapter number */
                    __('Chapter %s', 'default'),
                    $number
                ),
                'title' => hw_explore_room_plain_text(get_the_title($chapter), 0),
                'text' => $text,
            ];
        }
    }

    $status_label = '';
    $status_slug = '';
    if (taxonomy_exists('story_status')) {
        $status_terms = get_the_terms($story_id, 'story_status');
        if (is_array($status_terms)) {
            $names = [];
            foreach ($status_terms as $term) {
                if ($term instanceof WP_Term && $term->name !== '') {
                    $names[] = $term->name;
                    if ($status_slug === '' && !empty($term->slug)) {
                        $status_slug = sanitize_key((string) $term->slug);
                    }
                }
            }
            $status_label = implode(', ', $names);
        }
    }

    $card = function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($story_id) : null;
    $chapter_count = function_exists('hw_explore_count_published_chapters')
        ? max(0, (int) hw_explore_count_published_chapters($story_id))
        : 0;
    $word_key = 'hw_story_word_count_cached';
    $word_count = function_exists('hw_hero_meta')
        ? max(0, (int) hw_hero_meta($story_id, $word_key, 0))
        : 0;
    $readers = is_array($card) ? max(0, (int) ($card['readers'] ?? 0)) : 0;
    $follow_count = function_exists('hw_get_int_meta')
        ? max(0, (int) hw_get_int_meta($story_id, 'follow_count'))
        : 0;
    $rating_weighted = is_array($card) ? (float) ($card['rating'] ?? 0) : 0.0;
    $rating_count = function_exists('hw_get_int_meta')
        ? max(0, (int) hw_get_int_meta($story_id, 'rating_count'))
        : 0;

    return [
        'id' => $story_id,
        'synopsis' => $synopsis,
        'author_url' => $author_url,
        'continue_url' => $continue,
        'following' => $following ? 1 : 0,
        'chapter' => $chapter_payload,
        'status_label' => $status_label,
        'status_slug' => $status_slug,
        'chapter_count' => $chapter_count,
        'word_count' => $word_count,
        'readers' => $readers,
        'follow_count' => $follow_count,
        'rating_weighted' => $rating_weighted,
        'rating_count' => $rating_count,
    ];
}

if (!function_exists('hw_explore_skip_story')) {
    function hw_explore_skip_story(int $story_id): bool {
        $story_id = absint($story_id);
        if ($story_id <= 0) return true;
        if (!function_exists('hw_home_o3_skip_story') && function_exists('hw_home_require_o3_module')) hw_home_require_o3_module();
        if (!function_exists('hw_home_o3_skip_story')) {
            $t = (string) get_the_title($story_id);
            return $t !== '' && (bool) preg_match('/\[LOCAL TEST\]|\bdelete me\b|\bProbe\b|Vivaria/i', $t);
        }
        $card = function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($story_id) : null;
        return hw_home_o3_skip_story(is_array($card) ? $card : ['id' => $story_id, 'title' => (string) get_the_title($story_id)]);
    }
}

function hw_explore_rest_get_stories(WP_REST_Request $request) {
    $preview_id = absint($request->get_param('preview'));
    if ($preview_id > 0 && function_exists('hw_room_surface_enabled') && hw_room_surface_enabled('explore')) {
        $preview = hw_explore_room_story_preview($preview_id);
        if (is_wp_error($preview)) {
            return $preview;
        }
        return rest_ensure_response($preview);
    }

    /* Cheap live count + cover preview for the filter panel. Do not reuse `preview` (Room). */
    if ((int) $request->get_param('count_only') === 1) {
        $preview_n = absint($request->get_param('preview_n'));
        if ($preview_n <= 0) {
            $preview_n = 12;
        }
        $preview_n = min(12, $preview_n);

        $count_params = $request->get_params();
        if (!is_array($count_params)) {
            $count_params = [];
        }
        unset($count_params['count_only'], $count_params['preview_n'], $count_params['preview'], $count_params['page'], $count_params['per_page']);
        ksort($count_params);
        $user_key = is_user_logged_in() ? ('u' . (int) get_current_user_id()) : 'g';
        $cache_key = 'count:' . md5(wp_json_encode($count_params) . '|' . $user_key);
        $cached = get_transient($cache_key);
        if (is_array($cached) && isset($cached['total'], $cached['preview'])) {
            $response = rest_ensure_response($cached);
            $response->header('X-HW-Cache', 'HIT');
            return $response;
        }

        $args = hw_explore_build_story_query_args($request);
        if (is_wp_error($args)) {
            return $args;
        }
        $args['posts_per_page'] = $preview_n;
        $args['fields'] = 'ids';
        $args['no_found_rows'] = false;

        $q = new WP_Query($args);
        $preview = [];
        foreach ((array) $q->posts as $sid_raw) {
            $sid = absint($sid_raw);
            if ($sid <= 0) {
                continue;
            }
            if (function_exists('hw_explore_skip_story') && hw_explore_skip_story($sid)) {
                continue;
            }
            $cover = '';
            $has_cover = function_exists('hw_spine_cover_attachment')
                ? hw_spine_cover_attachment($sid) > 0
                : has_post_thumbnail($sid);
            if ($has_cover) {
                if (function_exists('hw_spine_cover_attachment')) {
                    $att = (int) hw_spine_cover_attachment($sid);
                    if ($att > 0) {
                        $cover = (string) wp_get_attachment_image_url($att, 'medium');
                    }
                }
                if ($cover === '') {
                    $cover = (string) get_the_post_thumbnail_url($sid, 'medium');
                }
            }
            $row = [
                'id' => $sid,
                'title' => (string) get_the_title($sid),
                'cover' => $cover,
            ];
            if ($cover === '' && function_exists('hw_home_h3_cloth')) {
                $slug = (string) get_post_field('post_name', $sid);
                if ($slug !== '') {
                    $pair = hw_home_h3_cloth($slug);
                    if (is_array($pair) && count($pair) >= 2) {
                        $row['cloth'] = [(string) $pair[0], (string) $pair[1]];
                    }
                }
            }
            $preview[] = $row;
            if (count($preview) >= $preview_n) {
                break;
            }
        }

        $payload = [
            'total' => (int) $q->found_posts,
            'preview' => $preview,
        ];
        set_transient($cache_key, $payload, 5 * MINUTE_IN_SECONDS);
        $response = rest_ensure_response($payload);
        $response->header('X-HW-Cache', 'MISS');
        return $response;
    }

    $args = hw_explore_build_story_query_args($request);
    if (is_wp_error($args)) {
        return $args;
    }
    $q = new WP_Query($args);
    $items = [];
    $sort_by = sanitize_key((string) $request->get_param('sort_by'));
    if ($sort_by === '') {
        $sort_by = 'recently_updated';
    }
    $reader_key = function_exists('hw_current_user_or_guest_key') ? sanitize_text_field((string) hw_current_user_or_guest_key()) : '';
    $rank = max(0, ((max(1, (int) $request->get_param('page')) - 1) * max(1, (int) ($args['posts_per_page'] ?? 24))));
    $story_ids = [];
    foreach ((array) $q->posts as $post_obj) {
        if ($post_obj instanceof WP_Post) {
            $story_ids[] = (int) $post_obj->ID;
        }
    }
    if (!empty($story_ids)) {
        update_postmeta_cache($story_ids);
        update_object_term_cache($story_ids, 'story');
    }
    $status_map = [];
    if ($reader_key !== '' && function_exists('hw_db_get_reader_statuses_for_stories')) {
        $status_map = hw_db_get_reader_statuses_for_stories($story_ids, $reader_key, 'reader_status');
    }
    foreach ((array) $q->posts as $post_obj) {
        if (!$post_obj instanceof WP_Post) continue;
        $sid = (int) $post_obj->ID;
        if (function_exists('hw_explore_skip_story') && hw_explore_skip_story($sid)) {
            continue;
        }
        $rank++;
        $reader_status = sanitize_key((string) ($status_map[$sid] ?? 'none'));
        if ($reader_status === '') {
            $reader_status = 'none';
        }
        $card_data = function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($sid) : null;
        $card_html = '';
        $chapter_count = hw_explore_count_published_chapters($sid);
        $react = function_exists('hw_explore_react_enabled') && hw_explore_react_enabled();
        if (is_array($card_data) && !empty($card_data['id'])) {
            $card_data['views'] = max(0, (int) get_post_meta($sid, 'total_views', true));
            $card_data['chapter_count'] = $chapter_count;
            if (!$react && function_exists('hw_home_render_card')) {
                ob_start();
                hw_home_render_card($card_data, true, 'explore');
                $card_html = (string) ob_get_clean();
            }
        }
        if (!$react && $card_html === '') {
            $title = get_the_title($sid);
            $url = get_permalink($sid);
            $author = get_the_author_meta('display_name', (int) get_post_field('post_author', $sid));
            $excerpt = function_exists('hw_story_card_excerpt')
                ? hw_story_card_excerpt($sid, 26)
                : wp_trim_words(wp_strip_all_tags((string) get_the_excerpt($sid)), 26, '…');
            $card_html = '<article class="hw-home-card hw-home-card--rail">'
                . '<div class="hw-home-card-body">'
                . '<h3><a href="' . esc_url($url) . '">' . esc_html((string) $title) . '</a></h3>'
                . '<div class="hw-home-card-meta"><span class="hw-home-card-author">' . esc_html((string) $author) . '</span></div>'
                . '<p class="hw-home-card-blurb">' . esc_html((string) $excerpt) . '</p>'
                . '</div>'
                . '</article>';
        }
        $card_dto = function_exists('hw_explore_card_dto_from_data')
            ? hw_explore_card_dto_from_data(is_array($card_data) ? $card_data : null, $sid)
            : null;
        if ($card_dto === null) {
            $card_dto = [
                'id' => $sid,
                'title' => (string) get_the_title($sid),
                'url' => (string) get_permalink($sid),
                'cover' => '',
                'author' => (string) get_the_author_meta('display_name', (int) get_post_field('post_author', $sid)),
                'genre' => '',
                'rating' => (float) get_post_meta($sid, 'rating_weighted', true),
                'readers' => (int) get_post_meta($sid, 'hw_story_unique_reader_count', true),
                'views' => (int) get_post_meta($sid, 'total_views', true),
                'excerpt' => function_exists('hw_story_card_excerpt')
                    ? hw_story_card_excerpt($sid, 24)
                    : wp_trim_words(wp_strip_all_tags((string) get_the_excerpt($sid)), 24),
                'tags' => [],
            ];
        }
        $item = [
            'id' => $sid,
            'title' => (string) get_the_title($sid),
            'url' => (string) get_permalink($sid),
            'rating_weighted' => (float) get_post_meta($sid, 'rating_weighted', true),
            'readers' => (int) get_post_meta($sid, 'hw_story_unique_reader_count', true),
            'views' => (int) get_post_meta($sid, 'total_views', true),
            'chapter_count' => $chapter_count,
            'follow_count' => (int) get_post_meta($sid, 'follow_count', true),
            'fandom_score' => (float) get_post_meta($sid, 'hw_fandom_score', true),
            'updates_per_week' => (float) get_post_meta($sid, 'hw_updates_per_week', true),
            'is_short_story' => (int) get_post_meta($sid, 'hw_story_is_short_story', true) ? 1 : 0,
            'reader_status' => $reader_status,
            'is_want_to_read' => $reader_status === 'want_to_read' ? 1 : 0,
            'sort_context' => $sort_by,
            'rank' => $rank,
            'card' => $card_dto,
        ];
        /* Cached meta already primed above. Room overlay/modal only; flag-off JSON stays the same. */
        if (function_exists('hw_room_ui_enabled') && hw_room_ui_enabled() && function_exists('hw_hero_meta')) {
            $word_key = 'hw_story_word_count_cached';
            $item['word_count'] = max(0, (int) hw_hero_meta($sid, $word_key, 0));
            $item['rating_count'] = max(0, (int) hw_hero_meta($sid, 'rating_count', 0));
            $status_label = '';
            $status_slug = '';
            if (taxonomy_exists('story_status')) {
                $status_terms = get_the_terms($sid, 'story_status');
                if (is_array($status_terms)) {
                    $names = [];
                    foreach ($status_terms as $term) {
                        if ($term instanceof WP_Term && $term->name !== '') {
                            $names[] = $term->name;
                            if ($status_slug === '' && !empty($term->slug)) {
                                $status_slug = sanitize_key((string) $term->slug);
                            }
                        }
                    }
                    $status_label = implode(', ', $names);
                }
            }
            $item['status_label'] = $status_label;
            $item['status_slug'] = $status_slug;
        }
        if (!$react) {
            $item['card_html'] = $card_html;
        }
        $items[] = $item;
    }
    $story_post_type = hw_explore_get_story_post_type();
    $react = function_exists('hw_explore_react_enabled') && hw_explore_react_enabled();
    $promos = array_map(static function ($promo) use ($react) {
        if (!is_array($promo)) {
            return $promo;
        }
        if (!$react) {
            $promo['card_html'] = hw_explore_render_promo_card_html($promo);
        }
        return $promo;
    }, hw_explore_get_grid_promos());
    $response = [
        'items' => $items,
        'promos' => $promos,
        'promo_rules' => [
            'every' => 6,
            'offset' => 2,
            'max' => 2,
            'section' => 'explore',
        ],
        'pagination' => [
            'page' => max(1, (int) $request->get_param('page')),
            'per_page' => max(1, (int) ($args['posts_per_page'] ?? 18)),
            'total' => (int) $q->found_posts,
            'total_pages' => (int) $q->max_num_pages,
        ],
        'sort_options' => array_keys(hw_explore_sort_map()),
        'simple_sort_options' => hw_explore_simple_sort_options(),
        'catalog_sort_options' => hw_explore_catalog_sort_options(),
        'sort_labels' => hw_explore_sort_labels(),
        'suggested_lanes' => hw_explore_suggested_lanes(),
        'tag_category_report' => get_option('hw_story_tag_category_report', []),
        'flags' => [
            'react_enabled' => $react,
        ],
    ];
    if (hw_explore_diag_enabled()) {
        $response['diagnostics'] = [
            'story_post_type' => $story_post_type,
            'genre_source' => hw_explore_get_genre_source(),
            'tag_source' => hw_explore_get_tag_source(),
        ];
    }
    if ((int) $q->found_posts <= 0) {
        $search_q = sanitize_text_field((string) $request->get_param('search'));
        if ($search_q !== '') {
            $response['empty_message'] = sprintf(
                /* translators: %s: search query */
                __('No stories match â€œ%sâ€. Try fewer filters or a shorter search.', 'default'),
                $search_q
            );
        } else {
            $response['empty_message'] = __('No stories match your filters. Try removing a tag or widening length.', 'default');
        }
        if (hw_explore_diag_enabled()) {
            $response['empty_message'] = sprintf(__('No published stories found for post type: %s', 'default'), $story_post_type);
        }
    }
    return rest_ensure_response($response);
}

function hw_explore_rest_get_filter_schema(WP_REST_Request $request) {
    $cache_key = 'hw_explore_filter_schema_v2';
    $cached = get_transient($cache_key);
    if (is_array($cached) && empty($cached['diagnostics'])) {
        $response = rest_ensure_response($cached);
        $response->header('X-HW-Cache', 'HIT');
        return $response;
    }

    $tags = hw_explore_get_tags();
    $genres = hw_explore_get_genres();
    $statuses = [];
    if (taxonomy_exists('story_status')) {
        $terms = get_terms(['taxonomy' => 'story_status', 'hide_empty' => false]);
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                if (!$term instanceof WP_Term) continue;
                $statuses[] = ['slug' => (string) $term->slug, 'name' => (string) $term->name];
            }
        }
    }
    $story_categories = [];
    if (taxonomy_exists('story_category')) {
        $terms = get_terms(['taxonomy' => 'story_category', 'hide_empty' => false]);
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                if (!$term instanceof WP_Term) continue;
                $story_categories[] = ['slug' => (string) $term->slug, 'name' => (string) $term->name];
            }
        }
    }
    $payload = [
        'core_filters' => ['genre', 'story_category', 'short_story', 'status', 'length_words_min', 'length_words_max', 'rating_min', 'sort_by'],
        'discovery_filters' => ['tone', 'updates_per_week_min', 'updates_per_week_max'],
        'advanced_filters' => ['trope', 'setting', 'protagonist', 'theme', 'tone', 'narrative_style', 'content_flag', 'mechanic'],
        'excluded_filters' => [],
        'sort_options' => array_keys(hw_explore_sort_map()),
        'simple_sort_options' => hw_explore_simple_sort_options(),
        'catalog_sort_options' => hw_explore_catalog_sort_options(),
        'sort_labels' => hw_explore_sort_labels(),
        'suggested_lanes' => hw_explore_suggested_lanes(),
        'genre_terms' => $genres,
        'status_terms' => $statuses,
        'story_category_terms' => $story_categories,
        'tag_categories' => $tags,
        'tag_category_labels' => function_exists('hw_story_tag_category_defs') ? hw_story_tag_category_defs() : [],
        'diagnostics' => hw_explore_diag_enabled() ? [
            'story_post_type' => hw_explore_get_story_post_type(),
            'genre_source' => hw_explore_get_genre_source(),
            'tag_source' => hw_explore_get_tag_source(),
        ] : null,
    ];

    // Guest-shared schema; 5 minutes is enough to absorb island remounts without
    // serving stale taxonomies for long after an editor changes terms.
    if (empty($payload['diagnostics'])) {
        set_transient($cache_key, $payload, 5 * MINUTE_IN_SECONDS);
    }

    $response = rest_ensure_response($payload);
    $response->header('X-HW-Cache', 'MISS');
    return $response;
}

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/explore/stories', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'hw_explore_rest_get_stories',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('hw/v1', '/explore/filters', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'hw_explore_rest_get_filter_schema',
        'permission_callback' => '__return_true',
    ]);
    register_rest_route('hw/v1', '/explore/diagnostic', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function () {
            if (!hw_explore_diag_enabled()) {
                return new WP_Error('forbidden', __('Forbidden', 'default'), ['status' => 403]);
            }
            return rest_ensure_response(hw_explore_run_diagnostics(true));
        },
        'permission_callback' => static function () {
            return current_user_can('manage_options');
        },
    ]);
});

/**
 * HTTP cache hints for Explore REST.
 *
 * Filters are shared and already transient-backed. Stories are personalized for
 * logged-in readers (Want-to-Read), so only guests get a short public cache.
 */
add_filter('rest_post_dispatch', static function ($response, $server, $request) {
    if (!($response instanceof WP_REST_Response) || !($request instanceof WP_REST_Request)) {
        return $response;
    }
    $route = (string) $request->get_route();
    if ($route === '/hw/v1/explore/filters') {
        $response->header('Cache-Control', 'public, max-age=300');
        return $response;
    }
    if ($route === '/hw/v1/explore/stories') {
        if (is_user_logged_in()) {
            $response->header('Cache-Control', 'private, no-store');
        } else {
            $response->header('Cache-Control', 'public, max-age=60');
        }
    }
    return $response;
}, 10, 3);

function hw_explore_backfill_story_metrics_and_flags() {
    $ids = get_posts([
        'post_type' => 'story',
        'post_status' => 'publish',
        'fields' => 'ids',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    $report = [
        'processed' => 0,
        'updated' => 0,
        'missing_chapter_timestamps' => [],
        'no_primary_category' => [],
        'invalid_original_fanfiction_conflict' => [],
        'total_views_tracking_meta_detected' => false,
        'total_views_nonzero_stories' => 0,
        'tag_category_seed_report' => get_option('hw_story_tag_category_report', []),
        'checked_at' => current_time('mysql'),
    ];
    foreach ((array) $ids as $sid_raw) {
        $sid = absint($sid_raw);
        if ($sid <= 0) continue;
        $report['processed']++;
        $before_updates = (float) get_post_meta($sid, 'hw_updates_per_week', true);
        $before_last_ts = (int) get_post_meta($sid, 'hw_last_updated_ts', true);
        $before_short = (int) get_post_meta($sid, 'hw_story_is_short_story', true);
        $terms = wp_get_post_terms($sid, 'story_category');
        $keep_primary = 0;
        $is_short = 0;
        $primary_slugs = [];
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                if (!$term instanceof WP_Term) continue;
                $slug = (string) $term->slug;
                if ($slug === 'short-story') {
                    $is_short = 1;
                    continue;
                }
                if (in_array($slug, ['original', 'fanfiction'], true)) {
                    $primary_slugs[] = $slug;
                    if ($keep_primary <= 0) {
                        $keep_primary = (int) $term->term_id;
                    }
                }
            }
        }
        $primary_slugs = array_values(array_unique($primary_slugs));
        if (count($primary_slugs) > 1) {
            $report['invalid_original_fanfiction_conflict'][] = $sid;
        }
        if ($keep_primary <= 0) {
            $report['no_primary_category'][] = $sid;
        }
        wp_set_post_terms($sid, $keep_primary > 0 ? [$keep_primary] : [], 'story_category', false);
        update_post_meta($sid, 'hw_story_is_short_story', $is_short ? 1 : 0);
        hw_story_sync_update_frequency_meta($sid);
        $after_updates = (float) get_post_meta($sid, 'hw_updates_per_week', true);
        $after_last_ts = (int) get_post_meta($sid, 'hw_last_updated_ts', true);
        $after_short = (int) get_post_meta($sid, 'hw_story_is_short_story', true);
        if ($after_last_ts <= 0) {
            $report['missing_chapter_timestamps'][] = $sid;
        }
        if (metadata_exists('post', $sid, 'total_views')) {
            $report['total_views_tracking_meta_detected'] = true;
        }
        if ((int) get_post_meta($sid, 'total_views', true) > 0) {
            $report['total_views_nonzero_stories']++;
        }
        if ($before_updates !== $after_updates || $before_last_ts !== $after_last_ts || $before_short !== $after_short) {
            $report['updated']++;
        }
    }
    $report['missing_chapter_timestamps'] = array_values(array_unique(array_map('absint', $report['missing_chapter_timestamps'])));
    $report['no_primary_category'] = array_values(array_unique(array_map('absint', $report['no_primary_category'])));
    $report['invalid_original_fanfiction_conflict'] = array_values(array_unique(array_map('absint', $report['invalid_original_fanfiction_conflict'])));
    return $report;
}

function hw_explore_run_rest_verification_checks() {
    $checks = [
        'filters_grouped' => false,
        'stories_returns_results' => false,
        'original_fanfiction_conflict_400' => false,
        'short_story_plus_original' => false,
        'short_story_plus_fanfiction' => false,
        'updates_per_week_range_filter' => false,
        'sorts_supported' => [],
    ];
    $req_filters = new WP_REST_Request('GET', '/hw/v1/explore/filters');
    $res_filters = rest_do_request($req_filters);
    if ($res_filters instanceof WP_REST_Response && $res_filters->get_status() === 200) {
        $d = $res_filters->get_data();
        $checks['filters_grouped'] = is_array($d)
            && !empty($d['core_filters'])
            && !empty($d['discovery_filters'])
            && !empty($d['advanced_filters']);
    }
    $req_stories = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_stories->set_param('per_page', 5);
    $res_stories = rest_do_request($req_stories);
    if ($res_stories instanceof WP_REST_Response && $res_stories->get_status() === 200) {
        $d = $res_stories->get_data();
        $checks['stories_returns_results'] = is_array($d) && isset($d['items']) && is_array($d['items']);
    }
    $req_conflict = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_conflict->set_param('story_category', 'original,fanfiction');
    $res_conflict = rest_do_request($req_conflict);
    $checks['original_fanfiction_conflict_400'] = ($res_conflict instanceof WP_REST_Response && $res_conflict->get_status() === 400);
    $req_so = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_so->set_param('story_category', 'original');
    $req_so->set_param('short_story', '1');
    $res_so = rest_do_request($req_so);
    $checks['short_story_plus_original'] = ($res_so instanceof WP_REST_Response) && ($res_so->get_status() === 200);
    $req_sf = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_sf->set_param('story_category', 'fanfiction');
    $req_sf->set_param('short_story', '1');
    $res_sf = rest_do_request($req_sf);
    $checks['short_story_plus_fanfiction'] = ($res_sf instanceof WP_REST_Response) && ($res_sf->get_status() === 200);
    $req_upd = new WP_REST_Request('GET', '/hw/v1/explore/stories');
    $req_upd->set_param('updates_per_week_min', '0.5');
    $req_upd->set_param('updates_per_week_max', '8');
    $res_upd = rest_do_request($req_upd);
    $checks['updates_per_week_range_filter'] = ($res_upd instanceof WP_REST_Response) && ($res_upd->get_status() === 200);
    $sorts = ['most_readers','most_views','highest_rated','most_followed','recently_updated','new','strongest_fandom'];
    foreach ($sorts as $sort_slug) {
        $rq = new WP_REST_Request('GET', '/hw/v1/explore/stories');
        $rq->set_param('sort_by', $sort_slug);
        $rq->set_param('per_page', 3);
        $rs = rest_do_request($rq);
        $checks['sorts_supported'][$sort_slug] = ($rs instanceof WP_REST_Response && $rs->get_status() === 200);
    }
    return $checks;
}

function hw_explore_admin_backfill_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_explore_backfill');
    $report = hw_explore_backfill_story_metrics_and_flags();
    $report['rest_checks'] = hw_explore_run_rest_verification_checks();
    set_transient('hw_explore_last_backfill_report', $report, 20 * MINUTE_IN_SECONDS);
    $redirect = add_query_arg('hw_explore_backfill', '1', admin_url('tools.php?page=hw-explore-tools'));
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_hw_explore_backfill', 'hw_explore_admin_backfill_action');

function hw_explore_assign_default_primary_category_to_missing($default_primary_slug = 'original') {
    $default_primary_slug = sanitize_key((string) $default_primary_slug);
    if (!in_array($default_primary_slug, ['original', 'fanfiction'], true)) {
        $default_primary_slug = 'original';
    }
    if (!taxonomy_exists('story_category')) {
        return [
            'default_primary' => $default_primary_slug,
            'eligible_missing' => 0,
            'assigned' => 0,
            'taxonomy_missing' => true,
            'assigned_story_ids' => [],
        ];
    }
    $default_term = get_term_by('slug', $default_primary_slug, 'story_category');
    if (!$default_term instanceof WP_Term) {
        return [
            'default_primary' => $default_primary_slug,
            'eligible_missing' => 0,
            'assigned' => 0,
            'taxonomy_missing' => false,
            'default_term_missing' => true,
            'assigned_story_ids' => [],
        ];
    }
    $ids = get_posts([
        'post_type' => 'story',
        'post_status' => 'publish',
        'fields' => 'ids',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    $report = [
        'default_primary' => $default_primary_slug,
        'eligible_missing' => 0,
        'assigned' => 0,
        'taxonomy_missing' => false,
        'default_term_missing' => false,
        'assigned_story_ids' => [],
    ];
    foreach ((array) $ids as $sid_raw) {
        $sid = absint($sid_raw);
        if ($sid <= 0) {
            continue;
        }
        $terms = wp_get_post_terms($sid, 'story_category');
        if (is_wp_error($terms)) {
            continue;
        }
        $has_primary = false;
        foreach ((array) $terms as $term) {
            if (!$term instanceof WP_Term) {
                continue;
            }
            if (in_array((string) $term->slug, ['original', 'fanfiction'], true)) {
                $has_primary = true;
                break;
            }
        }
        if ($has_primary) {
            continue;
        }
        $report['eligible_missing']++;
        wp_set_post_terms($sid, [(int) $default_term->term_id], 'story_category', false);
        $report['assigned']++;
        $report['assigned_story_ids'][] = $sid;
    }
    return $report;
}

function hw_explore_admin_assign_missing_primary_action() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_explore_assign_missing_primary');
    $default_primary = isset($_POST['default_primary']) ? sanitize_key((string) wp_unslash($_POST['default_primary'])) : 'original';
    $assign_report = hw_explore_assign_default_primary_category_to_missing($default_primary);
    $report = hw_explore_backfill_story_metrics_and_flags();
    $report['assignment'] = $assign_report;
    $report['rest_checks'] = hw_explore_run_rest_verification_checks();
    set_transient('hw_explore_last_backfill_report', $report, 20 * MINUTE_IN_SECONDS);
    $redirect = add_query_arg(
        [
            'page' => 'hw-explore-tools',
            'hw_explore_assigned' => '1',
            'default_primary' => $assign_report['default_primary'] ?? 'original',
            'assigned' => (int) ($assign_report['assigned'] ?? 0),
        ],
        admin_url('tools.php')
    );
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_hw_explore_assign_missing_primary', 'hw_explore_admin_assign_missing_primary_action');

function hw_explore_admin_menu() {
    add_management_page(
        __('HearthWrite Explore tools', 'default'),
        __('HW Explore tools', 'default'),
        'manage_options',
        'hw-explore-tools',
        'hw_explore_admin_screen'
    );
}
add_action('admin_menu', 'hw_explore_admin_menu');

function hw_explore_admin_screen() {
    if (!current_user_can('manage_options')) {
        return;
    }
    if (isset($_GET['hw_explore_backfill'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Explore backfill completed.', 'default') . '</p></div>';
    }
    if (isset($_GET['hw_explore_assigned'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        $assigned = isset($_GET['assigned']) ? max(0, (int) $_GET['assigned']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        $default_primary = isset($_GET['default_primary']) ? sanitize_key((string) wp_unslash($_GET['default_primary'])) : 'original'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        $label = $default_primary === 'fanfiction' ? __('Fanfiction', 'default') : __('Original', 'default');
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(__('Assigned default %1$s to %2$d stories missing a primary category, then reran backfill.', 'default'), $label, $assigned)) . '</p></div>';
    }
    $run_url = wp_nonce_url(admin_url('admin-post.php?action=hw_explore_backfill'), 'hw_explore_backfill');
    $assign_url = admin_url('admin-post.php?action=hw_explore_assign_missing_primary');
    $report = get_transient('hw_explore_last_backfill_report');
    echo '<div class="wrap"><h1>' . esc_html__('HearthWrite Explore tools', 'default') . '</h1>';
    echo '<p>' . esc_html__('Backend-only maintenance for Explore metrics, story category consistency, and REST filter diagnostics. Ranking/snapshot systems are untouched.', 'default') . '</p>';
    echo '<p><a class="button button-primary" href="' . esc_url($run_url) . '">' . esc_html__('Run full backfill + REST checks', 'default') . '</a></p>';
    echo '<form method="post" action="' . esc_url($assign_url) . '" style="margin:14px 0 18px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">';
    wp_nonce_field('hw_explore_assign_missing_primary');
    echo '<label for="hw-default-primary"><strong>' . esc_html__('Assign missing primary category as:', 'default') . '</strong></label>';
    echo '<select id="hw-default-primary" name="default_primary">';
    echo '<option value="original">' . esc_html__('Original', 'default') . '</option>';
    echo '<option value="fanfiction">' . esc_html__('Fanfiction', 'default') . '</option>';
    echo '</select>';
    echo '<button type="submit" class="button">' . esc_html__('Assign to stories with no primary + rerun backfill', 'default') . '</button>';
    echo '</form>';
    if (!is_array($report) || empty($report)) {
        echo '<p>' . esc_html__('No report yet. Run the backfill action.', 'default') . '</p></div>';
        return;
    }
    echo '<h2>' . esc_html__('Backfill report', 'default') . '</h2>';
    echo '<table class="widefat striped"><tbody>';
    echo '<tr><th>' . esc_html__('checked_at', 'default') . '</th><td>' . esc_html((string) ($report['checked_at'] ?? '')) . '</td></tr>';
    echo '<tr><th>' . esc_html__('stories processed', 'default') . '</th><td>' . esc_html((string) ((int) ($report['processed'] ?? 0))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('stories updated', 'default') . '</th><td>' . esc_html((string) ((int) ($report['updated'] ?? 0))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('missing chapter timestamps', 'default') . '</th><td>' . esc_html((string) count((array) ($report['missing_chapter_timestamps'] ?? []))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('no primary category', 'default') . '</th><td>' . esc_html((string) count((array) ($report['no_primary_category'] ?? []))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('invalid Original/Fanfiction conflict', 'default') . '</th><td>' . esc_html((string) count((array) ($report['invalid_original_fanfiction_conflict'] ?? []))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('total_views meta detected', 'default') . '</th><td>' . esc_html(!empty($report['total_views_tracking_meta_detected']) ? 'yes' : 'no') . '</td></tr>';
    echo '<tr><th>' . esc_html__('stories with total_views > 0', 'default') . '</th><td>' . esc_html((string) ((int) ($report['total_views_nonzero_stories'] ?? 0))) . '</td></tr>';
    echo '</tbody></table>';
    echo '<h2>' . esc_html__('REST verification', 'default') . '</h2>';
    echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode((array) ($report['rest_checks'] ?? []), JSON_PRETTY_PRINT)) . '</pre>';
    if (!empty($report['assignment']) && is_array($report['assignment'])) {
        echo '<h2>' . esc_html__('Primary assignment run', 'default') . '</h2>';
        echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode((array) $report['assignment'], JSON_PRETTY_PRINT)) . '</pre>';
    }
    echo '<h2>' . esc_html__('Tag category seed report', 'default') . '</h2>';
    echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode((array) ($report['tag_category_seed_report'] ?? []), JSON_PRETTY_PRINT)) . '</pre>';
    echo '</div>';
}
/**
 * Explore polish pass (wash, search, presets, empty art). Revert:
 *   define('HW_EXPLORE_POLISH', false);
 * or add_filter('hw_explore_polish_enabled', '__return_false');
 */
function hw_explore_polish_enabled() {
    if (defined('HW_EXPLORE_POLISH')) {
        return (bool) HW_EXPLORE_POLISH;
    }
    return (bool) apply_filters('hw_explore_polish_enabled', true);
}

function hw_explore_wash_urls() {
    $theme_uri = get_stylesheet_directory_uri();
    $candidates = [
        'assets/backgrounds/hw-hearth-atmosphere.webp',
        'assets/backgrounds/hw-hearth-quiet-atmosphere.png',
    ];
    foreach ($candidates as $rel) {
        $path = get_stylesheet_directory() . '/' . ltrim($rel, '/');
        if (is_readable($path)) {
            return [
                'atmosphere' => trailingslashit($theme_uri) . ltrim($rel, '/'),
                'mtime' => (string) filemtime($path),
            ];
        }
    }
    return ['atmosphere' => '', 'mtime' => ''];
}

function hw_explore_sort_labels() {
    return [
        'momentum' => __('Trending', 'default'),
        'consistency' => __('Consistency', 'default'),
        'popularity' => __('Popular', 'default'),
        'hidden_gem' => __('Hidden Gems', 'default'),
        'bingeability' => __('Bingeable', 'default'),
        'critical' => __('Critically Acclaimed', 'default'),
        'acclaim' => __('Critically Acclaimed', 'default'),
        'highest_rated' => __('Highest Rated', 'default'),
        'new' => __('New & Noteworthy', 'default'),
        'title' => __('Title', 'default'),
        'title_az' => __('Title', 'default'),
        'title_za' => __('Title', 'default'),
        'word_count' => __('Word count', 'default'),
        'word_count_asc' => __('Word count', 'default'),
        'chapters' => __('Chapters', 'default'),
        'published' => __('Published date', 'default'),
        'oldest' => __('Published date', 'default'),
        'recently_updated' => __('Last updated', 'default'),
        'most_followed' => __('Follows', 'default'),
        'most_readers' => __('Readers', 'default'),
        'most_views' => __('Views', 'default'),
    ];
}

/**
 * Suggested ranking lanes under Explore search (absorb Collections â€œMore Ways to Discoverâ€).
 * Each `sort` key must exist in hw_explore_sort_map().
 *
 * @return list<array{sort:string,label:string}>
 */
function hw_explore_suggested_lanes() {
    return [
        ['sort' => 'momentum', 'label' => __('Trending', 'default')],
        ['sort' => 'popularity', 'label' => __('Popular', 'default')],
        ['sort' => 'bingeability', 'label' => __('Bingeable', 'default')],
        ['sort' => 'hidden_gem', 'label' => __('Hidden Gems', 'default')],
        ['sort' => 'new', 'label' => __('New & Noteworthy', 'default')],
        ['sort' => 'critical', 'label' => __('Critically Acclaimed', 'default')],
        ['sort' => 'consistency', 'label' => __('Consistency', 'default')],
        ['sort' => 'recently_updated', 'label' => __('Recently Updated', 'default')],
        ['sort' => 'highest_rated', 'label' => __('Highest Rated', 'default')],
    ];
}

/**
 * Sort keys shown in ranking lanes (quick search).
 *
 * @return list<string>
 */
function hw_explore_simple_sort_options() {
    $keys = [];
    foreach (hw_explore_suggested_lanes() as $lane) {
        $key = sanitize_key((string) ($lane['sort'] ?? ''));
        if ($key === '' || !isset(hw_explore_sort_map()[$key])) {
            continue;
        }
        $keys[] = $key;
    }
    return array_values(array_unique($keys));
}

/**
 * Catalog / utility sorts for the Explore â€œSort byâ€ select.
 * Kept distinct from discovery ranking lanes so the dropdown is not a duplicate.
 *
 * @return list<string>
 */
function hw_explore_catalog_sort_options() {
    $preferred = [
        'title',
        'word_count',
        'chapters',
        'published',
        'recently_updated',
        'most_followed',
        'most_readers',
        'most_views',
    ];
    $map = hw_explore_sort_map();
    $out = [];
    foreach ($preferred as $key) {
        if (isset($map[$key])) {
            $out[] = $key;
        }
    }
    return $out;
}

function hw_explore_is_page() {
    static $cached = null;
    if ($cached !== null) return $cached;
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING) || !is_singular()) {
        $cached = false;
        return $cached;
    }
    $post = get_queried_object();
    if (!$post instanceof WP_Post) {
        $cached = false;
        return $cached;
    }
    $cached = has_shortcode((string) $post->post_content, 'hearthwrite_explore');
    return $cached;
}

function hw_explore_body_class($classes) {
    if (hw_explore_is_page()) {
        $classes[] = 'hw-explore-page';
    }
    return $classes;
}
add_filter('body_class', 'hw_explore_body_class');
add_action('wp', static function () { hw_explore_is_page(); }, 0);

function hw_explore_enqueue_assets() {
    if (function_exists('hw_explore_react_shell_active') && hw_explore_react_shell_active()) {
        return;
    }
    if (wp_style_is('kchw-hw-explore', 'enqueued') || wp_script_is('kchw-hw-explore', 'enqueued') || wp_style_is('kchw-hw-explore', 'registered') || wp_script_is('kchw-hw-explore', 'registered')) {
        return;
    }
    hw_homepage_enqueue_assets();
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;
    $css_file = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'CSS' . DIRECTORY_SEPARATOR . 'HearthWriteExplore.css';
    $js_file = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'JS' . DIRECTORY_SEPARATOR . 'HearthWriteExplore.js';
    $style_ver = file_exists($css_file) ? (string) filemtime($css_file) : HW_CORE_VERSION;
    $script_ver = file_exists($js_file) ? (string) filemtime($js_file) : HW_CORE_VERSION;
    wp_register_style('hw-explore-style', false, ['hw-homepage-style'], $style_ver);
    wp_enqueue_style('hw-explore-style');
    if (file_exists($css_file)) {
        $css = file_get_contents($css_file);
        if (is_string($css) && $css !== '') wp_add_inline_style('hw-explore-style', $css);
    }
    wp_register_script('hw-explore', false, ['wp-api-request'], $script_ver, true);
    wp_enqueue_script('hw-explore');
    if (file_exists($js_file)) {
        $js = file_get_contents($js_file);
        if (is_string($js) && $js !== '') wp_add_inline_script('hw-explore', $js);
    }
    $visual_dummy = (defined('HW_EXPLORE_VISUAL_DUMMY') && HW_EXPLORE_VISUAL_DUMMY)
        || (isset($_GET['hw_explore_dummy']) && (string) $_GET['hw_explore_dummy'] === '1'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
    $pad_empty_grid = $visual_dummy
        || (defined('HW_EXPLORE_PAD_EMPTY') && HW_EXPLORE_PAD_EMPTY)
        || (isset($_GET['hw_explore_pad']) && (string) $_GET['hw_explore_pad'] === '1'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
    wp_localize_script('hw-explore', 'HearthwriteExplore', [
        'storiesEndpoint' => esc_url_raw(rest_url('hw/v1/explore/stories')),
        'filtersEndpoint' => esc_url_raw(rest_url('hw/v1/explore/filters')),
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('hw_story_nonce'),
        'restNonce' => wp_create_nonce('wp_rest'),
        'loggedIn' => is_user_logged_in() ? 1 : 0,
        'visualDummyMode' => $visual_dummy ? 1 : 0,
        'padEmptyGrid' => $pad_empty_grid ? 1 : 0,
        'polishEnabled' => hw_explore_polish_enabled() ? 1 : 0,
        'defaultSort' => hw_explore_polish_enabled() ? 'momentum' : 'most_readers',
        'debug' => (defined('WP_DEBUG') && WP_DEBUG) ? 1 : 0,
        'seo' => function_exists('hw_seo_client_payload')
            ? array_merge(hw_seo_client_payload(hw_seo_explore_sort_title_labels()), [
                'baseTitle' => __('Explore Web Serials', 'default'),
                'searchPrefix' => __('Search: %s', 'default'),
                'webSerials' => __('Web Serials', 'default'),
            ])
            : [],
    ]);
}

function hw_explore_load_php_render() {
    static $loaded = false;
    if ($loaded || function_exists('hw_explore_shortcode_php')) {
        $loaded = true;
        return;
    }
    $path = __DIR__ . '/HearthWriteExploreRender.php';
    if (is_readable($path)) {
        require_once $path;
    }
    $loaded = true;
}

function hw_explore_shortcode($atts = []) {
    if (function_exists('hw_explore_react_enabled') && hw_explore_react_enabled()
        && function_exists('hw_explore_render_react_island')) {
        return hw_explore_render_react_island();
    }
    hw_explore_load_php_render();
    if (function_exists('hw_explore_shortcode_php')) {
        return hw_explore_shortcode_php($atts);
    }
    return '';
}
add_shortcode('hearthwrite_explore', 'hw_explore_shortcode');

