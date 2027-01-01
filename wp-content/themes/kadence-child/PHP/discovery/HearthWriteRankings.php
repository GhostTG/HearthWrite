<?php
/**
 * Rankings scoring helpers (Collections React + snapshots) and `/rankings/` 301.
 *
 * Shortcode: [hearthwrite_rankings]
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_rankings_category_defs')) {
    /**
     * Switcher categories — genres/labels from public stats family + Consistency.
     *
     * @return list<array{id:string,label:string,meta:string,meta_all_time:string,snapshot_keys:list<string>,blurb:string}>
     */
    function hw_rankings_category_defs() {
        return [
            [
                'id' => 'momentum',
                'label' => __('Momentum', 'default'),
                'meta' => 'hw_momentum_score',
                'meta_all_time' => 'hw_popularity_score',
                'snapshot_keys' => ['trending_ids'],
                'blurb' => __('Who is catching fire right now.', 'default'),
            ],
            [
                'id' => 'popular',
                'label' => __('Popular', 'default'),
                'meta' => 'hw_popularity_score',
                'meta_all_time' => 'hw_popularity_score',
                'snapshot_keys' => ['popular_ids'],
                'blurb' => __('Reach and rating quality across the catalog.', 'default'),
            ],
            [
                'id' => 'consistency',
                'label' => __('Consistency', 'default'),
                'meta' => 'hw_consistency_score',
                'meta_all_time' => 'hw_consistency_score',
                'snapshot_keys' => ['consistently_updated_ids'],
                'blurb' => __('60-day published chapter cadence: last chapter recency, 60-day chapter output, and inter-chapter schedule regularity.', 'default'),
            ],
            [
                'id' => 'hidden_gem',
                'label' => __('Hidden Gem', 'default'),
                'meta' => 'hw_hidden_gem_score',
                'meta_all_time' => 'hw_hidden_gem_score',
                'snapshot_keys' => ['hidden_gem_ids'],
                'blurb' => __('Strong quality with quieter reach.', 'default'),
            ],
            [
                'id' => 'bingeable',
                'label' => __('Bingeable', 'default'),
                'meta' => 'hw_bingeability_score',
                'meta_all_time' => 'hw_bingeability_score',
                'snapshot_keys' => ['bingeable_ids'],
                'blurb' => __('Readers keep going chapter after chapter.', 'default'),
            ],
            [
                'id' => 'acclaim',
                'label' => __('Critically Acclaimed', 'default'),
                'meta' => 'hw_critical_score',
                'meta_all_time' => 'hw_critical_score',
                'snapshot_keys' => ['critically_acclaimed_ids'],
                'blurb' => __('Ratings strength and recommendations.', 'default'),
            ],
            [
                'id' => 'fandom',
                'label' => __('Strongest Fans', 'default'),
                'meta' => 'hw_fandom_score',
                'meta_all_time' => 'hw_fandom_score',
                'snapshot_keys' => ['strongest_fandom_ids'],
                'blurb' => __('Devoted-readership strength, not raw traffic.', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_rankings_period_defs')) {
    /**
     * Current (rolling / snapshot-led) vs All Time (lifetime meta order).
     *
     * @return list<array{id:string,label:string,blurb:string}>
     */
    function hw_rankings_period_defs() {
        return [
            [
                'id' => 'current',
                'label' => __('Current', 'default'),
                'blurb' => __('Live board from recent reading and discovery signals.', 'default'),
            ],
            [
                'id' => 'all_time',
                'label' => __('All Time', 'default'),
                'blurb' => __('Lifetime-long standings from stored catalog scores.', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_rankings_normalize_period')) {
    /**
     * @param string $period
     * @return string current|all_time
     */
    function hw_rankings_normalize_period($period) {
        $period = sanitize_key((string) $period);
        return $period === 'all_time' ? 'all_time' : 'current';
    }
}

if (!function_exists('hw_rankings_meta_for_period')) {
    /**
     * @param array<string,mixed> $def
     * @param string $period current|all_time
     */
    function hw_rankings_meta_for_period(array $def, $period = 'current') {
        $period = hw_rankings_normalize_period($period);
        if ($period === 'all_time') {
            $meta = sanitize_key((string) ($def['meta_all_time'] ?? $def['meta'] ?? ''));
            return $meta !== '' ? $meta : sanitize_key((string) ($def['meta'] ?? ''));
        }
        return sanitize_key((string) ($def['meta'] ?? ''));
    }
}

if (!function_exists('hw_rankings_board_filter_ids')) {
    /**
     * Rankings board uses a softer bar than homepage/explore discovery shelves:
     * published stories with a title, while still blocking import/originality gates.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    function hw_rankings_board_filter_ids(array $ids) {
        $out = [];
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id <= 0 || get_post_type($id) !== 'story' || get_post_status($id) !== 'publish') {
                continue;
            }
            $title = get_the_title($id);
            if ($title === '' || $title === __('(no title)')) {
                continue;
            }
            if (function_exists('hw_story_is_import') && hw_story_is_import($id)) {
                $own = function_exists('hw_publish_gate_import_ownership')
                    ? hw_publish_gate_import_ownership($id)
                    : ['ok' => true];
                if (empty($own['ok'])) {
                    continue;
                }
            }
            $orig = sanitize_key((string) get_post_meta($id, 'hw_originality_status', true));
            if ($orig === 'blocked') {
                continue;
            }
            $out[] = $id;
        }
        return apply_filters('hw_rankings_board_filter_ids', $out, $ids);
    }
}

if (!function_exists('hw_rankings_resolve_ids_for_category')) {
    /**
     * Snapshot-first ID list (Current); All Time skips snapshots and orders by lifetime meta.
     * Always fill up to $limit via meta (so ranks 4+ exist).
     *
     * @param string $period current|all_time
     * @return list<int>
     */
    function hw_rankings_resolve_ids_for_category(array $def, $limit = 20, $period = 'current') {
        $limit = max(8, min(40, (int) $limit));
        $period = hw_rankings_normalize_period($period);
        $ids = [];

        // Current board prefers discovery snapshots; All Time is pure meta order.
        if ($period === 'current') {
            $try_keys = (array) ($def['snapshot_keys'] ?? []);
            $snaps = [];
            if (function_exists('hw_collections_get_snapshot')) {
                $snaps[] = hw_collections_get_snapshot();
            }
            if (function_exists('hw_home_get_snapshot')) {
                $snaps[] = hw_home_get_snapshot();
            }
            foreach ($snaps as $snap) {
                if (!is_array($snap)) {
                    continue;
                }
                foreach ($try_keys as $key) {
                    $chunk = isset($snap[$key]) ? (array) $snap[$key] : [];
                    foreach ($chunk as $sid) {
                        $sid = absint($sid);
                        if ($sid > 0) {
                            $ids[] = $sid;
                        }
                    }
                    if ($ids) {
                        break 2;
                    }
                }
            }

            $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
            if (function_exists('hw_rankings_board_filter_ids')) {
                $ids = hw_rankings_board_filter_ids($ids);
            }
            if (count($ids) >= $limit) {
                return array_slice($ids, 0, $limit);
            }
        }

        $meta = hw_rankings_meta_for_period($def, $period);
        $cat = sanitize_key((string) ($def['id'] ?? 'momentum'));
        $need = $limit - count($ids);
        if ($meta === '' || $need <= 0) {
            return array_slice($ids, 0, $limit);
        }

        $cache_key = 'hw_rankings_meta_fill_' . $cat . '_' . $period . '_v4';
        $cached = get_transient($cache_key);
        $fill = [];
        if (is_array($cached) && !empty($cached)) {
            $fill = array_values(array_filter(array_map('absint', $cached)));
        } else {
            $q = new WP_Query([
                'post_type' => 'story',
                'post_status' => 'publish',
                'posts_per_page' => $limit * 2,
                'orderby' => 'meta_value_num',
                'meta_key' => $meta,
                'order' => 'DESC',
                'fields' => 'ids',
                'no_found_rows' => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);
            $fill = array_values(array_filter(array_map('absint', $q->posts ?: [])));
            if (function_exists('hw_rankings_board_filter_ids')) {
                $fill = hw_rankings_board_filter_ids($fill);
            }
            // Secondary fill: any published stories if meta shelf is thin.
            if (count($fill) < $limit) {
                $q2 = new WP_Query([
                    'post_type' => 'story',
                    'post_status' => 'publish',
                    'posts_per_page' => $limit * 2,
                    'orderby' => 'date',
                    'order' => 'DESC',
                    'fields' => 'ids',
                    'no_found_rows' => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                    'post__not_in' => $fill,
                ]);
                $extra = array_values(array_filter(array_map('absint', $q2->posts ?: [])));
                if (function_exists('hw_rankings_board_filter_ids')) {
                    $extra = hw_rankings_board_filter_ids($extra);
                }
                $fill = array_values(array_unique(array_merge($fill, $extra)));
            }
            set_transient($cache_key, $fill, 20 * MINUTE_IN_SECONDS);
        }

        foreach ($fill as $sid) {
            if (in_array($sid, $ids, true)) {
                continue;
            }
            $ids[] = $sid;
            if (count($ids) >= $limit) {
                break;
            }
        }

        return array_slice($ids, 0, $limit);
    }
}

if (!function_exists('hw_rankings_story_genres')) {
    /**
     * @return list<string>
     */
    function hw_rankings_story_genres($story_id, $limit = 3) {
        $story_id = absint($story_id);
        $limit = max(1, min(5, (int) $limit));
        $terms = get_the_terms($story_id, 'genre');
        if (empty($terms) || is_wp_error($terms)) {
            return [];
        }
        $names = [];
        foreach ($terms as $term) {
            $name = trim((string) ($term->name ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
            if (count($names) >= $limit) {
                break;
            }
        }
        return $names;
    }
}

if (!function_exists('hw_rankings_build_rows')) {
    /**
     * @param list<int> $ids
     * @return list<array<string,mixed>>
     */
    function hw_rankings_build_rows(array $ids, $meta_key) {
        $meta_key = sanitize_key((string) $meta_key);
        $ids = array_values(array_filter(array_map('absint', $ids)));
        if (!$ids) {
            return [];
        }
        if (function_exists('update_postmeta_cache')) {
            update_postmeta_cache($ids);
        }
        if (function_exists('update_object_term_cache')) {
            update_object_term_cache($ids, 'story');
        }
        $rows = [];
        $max_score = 0.0;
        foreach ($ids as $sid) {
            $card = function_exists('hw_home_get_story_card_data')
                ? hw_home_get_story_card_data($sid)
                : null;
            if (!$card) {
                continue;
            }
            $score = (float) get_post_meta($sid, $meta_key, true);
            if ($score > $max_score) {
                $max_score = $score;
            }
            $genres = hw_rankings_story_genres($sid, 3);
            if (!$genres && !empty($card['genre'])) {
                $genres = [(string) $card['genre']];
            }
            $cover = function_exists('hw_ad_get_story_cover_url')
                ? trim((string) hw_ad_get_story_cover_url($sid))
                : trim((string) ($card['cover'] ?? ''));
            if ($cover === '') {
                $thumb = get_the_post_thumbnail_url($sid, 'large');
                $cover = is_string($thumb) ? trim($thumb) : '';
                if ($cover !== '' && function_exists('hw_story_uploaded_cover_is_pg_auto') && hw_story_uploaded_cover_is_pg_auto($sid)) {
                    $cover = '';
                }
            }
            $card['cover'] = $cover;
            $card['has_cover'] = ($cover !== '');
            $card['score'] = round($score, 1);
            $card['genres'] = $genres;
            $card['rating'] = isset($card['rating']) ? (float) $card['rating'] : (float) get_post_meta($sid, 'rating_weighted', true);
            $card['views'] = isset($card['views'])
                ? (int) $card['views']
                : (function_exists('hw_get_int_meta')
                    ? (int) hw_get_int_meta($sid, 'total_views')
                    : max(0, (int) get_post_meta($sid, 'total_views', true)));
            if (!isset($card['excerpt']) || trim((string) $card['excerpt']) === '') {
                $card['excerpt'] = function_exists('hw_story_card_excerpt')
                    ? hw_story_card_excerpt($sid, 28)
                    : (has_excerpt($sid)
                        ? (string) get_the_excerpt($sid)
                        : '');
            }
            $page_count = function_exists('hw_home_get_story_chapter_count')
                ? (int) hw_home_get_story_chapter_count($sid)
                : max(0, (int) get_post_meta($sid, 'hw_story_published_chapter_count', true));
            $card['page_count'] = max(0, $page_count);
            $rows[] = $card;
        }
        if ($max_score <= 0) {
            $max_score = 100.0;
        }
        foreach ($rows as $i => $row) {
            $rows[$i]['rank'] = $i + 1;
            $rows[$i]['bar'] = min(100, max(6, round(((float) $row['score'] / $max_score) * 100)));
            if (!isset($rows[$i]['rating'])) {
                $rows[$i]['rating'] = 0.0;
            }
            if (!isset($rows[$i]['views'])) {
                $rows[$i]['views'] = 0;
            }
        }
        return $rows;
    }
}

if (!function_exists('hw_rankings_format_count')) {
    /**
     * Compact count for standings (e.g. 2.4K).
     */
    function hw_rankings_format_count($n) {
        $n = max(0, (int) $n);
        if ($n >= 1000000) {
            return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M';
        }
        if ($n >= 1000) {
            return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K';
        }
        return (string) $n;
    }
}

if (!function_exists('hw_rankings_format_likes')) {
    /** @deprecated Use hw_rankings_format_count */
    function hw_rankings_format_likes($n) {
        return hw_rankings_format_count($n);
    }
}


/* Scoring helpers above stay always-loaded (Collections React + snapshots). */
if (!function_exists('hw_rankings_is_board_page')) {
    /**
     * True on the Rankings page (slug or shortcode).
     */
    function hw_rankings_is_board_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        return ($post->post_name === 'rankings')
            || has_shortcode((string) $post->post_content, 'hearthwrite_rankings');
    }
}


add_filter('body_class', static function ($classes) {
    if (hw_rankings_is_board_page()) {
        $classes[] = 'hw-rk-page';
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

if (!function_exists('hw_rankings_shortcode')) {
    function hw_rankings_shortcode() {
        /* Board retired — redirect handles the page; shortcode is a no-op fallback. */
        $url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('collections', '/collections/')
            : home_url('/collections/');
        return '<p class="hw-rk-retired">'
            . esc_html__('Rankings now live on Collections.', 'default')
            . ' <a href="' . esc_url($url) . '">' . esc_html__('Open Collections', 'default') . '</a></p>';
    }
}
add_shortcode('hearthwrite_rankings', 'hw_rankings_shortcode');

if (!function_exists('hw_rankings_redirect_to_collections')) {
    /**
     * Public /rankings/ page is retired — permanently send traffic to Collections.
     */
    function hw_rankings_redirect_to_collections() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return;
        }
        if (!function_exists('hw_rankings_is_board_page') || !hw_rankings_is_board_page()) {
            return;
        }
        $target = function_exists('hw_home_rankings_url')
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
            ? hw_home_rankings_url(isset($_GET['hw_rank']) ? sanitize_key(wp_unslash((string) $_GET['hw_rank'])) : '')
            : (function_exists('hw_get_page_url_by_path')
                ? hw_get_page_url_by_path('collections', '/collections/')
                : home_url('/collections/'));
        wp_safe_redirect($target, 301);
        exit;
    }
}
add_action('template_redirect', 'hw_rankings_redirect_to_collections', 5);

if (!function_exists('hw_rankings_ensure_page')) {
    /**
     * Retired — do not create or republish a standalone Rankings page.
     * Existing /rankings/ pages redirect via hw_rankings_redirect_to_collections().
     */
    function hw_rankings_ensure_page() {
        // no-op
    }
}

