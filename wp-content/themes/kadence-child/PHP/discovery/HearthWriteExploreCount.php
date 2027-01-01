<?php
/**
 * Cheap Explore count_only endpoint for the filter panel.
 * Bounded, versioned, maturity-bucketed transient cache; skips unused cover hydration.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_explore_count_cache_key')) {
    /**
     * Build a bounded, maturity-bucketed, versioned transient key for Explore `count_only`.
     * Returns '' when the query has free-text search, user-specific hide_library,
     * unknown params, or >6 active filters (guarding wp_options cardinality).
     *
     * @param WP_REST_Request $request
     * @return string
     */
    function hw_explore_count_cache_key(WP_REST_Request $request): string {
        $params = $request->get_query_params();
        if (!is_array($params)) {
            $params = [];
        }
        unset(
            $params['_wpnonce'],
            $params['rest_route'],
            $params['count_only'],
            $params['preview_n'],
            $params['preview'],
            $params['page'],
            $params['per_page'],
            $params['sort_by'],
            $params['sort_dir']
        );
        if (!empty($params['nocache'])) {
            return '';
        }
        if (isset($params['search']) && trim((string) $params['search']) !== '') {
            return '';
        }
        if (isset($params['hide_library']) && trim((string) $params['hide_library']) !== '' && (string) $params['hide_library'] !== '0') {
            return '';
        }

        $allowed_scalar = [
            'lane' => true,
            'genre_match_mode' => true,
            'tag_match_mode' => true,
            'short_story' => true,
            'rating_min' => true,
            'length_words_min' => true,
            'length_words_max' => true,
            'updates_per_week_min' => true,
            'updates_per_week_max' => true,
            'updated_within' => true,
        ];
        $allowed_csv = [
            'genre' => true,
            'exclude_genre' => true,
            'status' => true,
            'story_category' => true,
            'length' => true,
            'content_rating' => true,
            'language' => true,
            'tag' => true,
            'tags' => true,
        ];
        $tag_cats = function_exists('hw_story_tag_category_defs')
            ? array_keys(hw_story_tag_category_defs())
            : ['trope', 'setting', 'protagonist', 'theme', 'tone', 'narrative_style', 'content_flag', 'mechanic'];
        foreach ($tag_cats as $cat) {
            $allowed_csv[$cat] = true;
            $allowed_csv['exclude_' . $cat] = true;
        }

        $normalized = [];
        $active_filters = 0;
        foreach ($params as $key => $val) {
            if ($val === '' || $val === null) {
                continue;
            }
            if (isset($allowed_csv[$key])) {
                $tokens = function_exists('hw_explore_parse_csv_or_array')
                    ? hw_explore_parse_csv_or_array($val)
                    : array_values(array_filter(array_map('sanitize_title', explode(',', (string) $val))));
                if (!empty($tokens)) {
                    sort($tokens);
                    $normalized[$key] = implode(',', $tokens);
                    $active_filters++;
                }
                continue;
            }
            if (isset($allowed_scalar[$key])) {
                $normalized[$key] = sanitize_text_field((string) $val);
                if (!in_array($key, ['genre_match_mode', 'tag_match_mode'], true)) {
                    $active_filters++;
                }
                continue;
            }
            return '';
        }

        // Enforce 6-filter cardinality guard to prevent wp_options transient bloat.
        if ($active_filters > 6) {
            return '';
        }

        $maturity_bucket = function_exists('hw_explore_viewer_maturity_bucket')
            ? hw_explore_viewer_maturity_bucket(get_current_user_id())
            : 'blk_explicit';
        $normalized['maturity_bucket'] = $maturity_bucket;
        ksort($normalized);

        $ver = function_exists('hw_discovery_guest_cache_version')
            ? hw_discovery_guest_cache_version()
            : max(1, (int) get_option('hw_discovery_guest_cache_ver', 1));
        $hash = substr(md5((string) wp_json_encode($normalized)), 0, 16);
        return 'hw_exp_cnt_v' . $ver . '_m' . $maturity_bucket . '_' . $hash;
    }
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function hw_explore_rest_count_only_response(WP_REST_Request $request)
{
    $cache_key = hw_explore_count_cache_key($request);
    if ($cache_key !== '') {
        $cached = get_transient($cache_key);
        if (is_array($cached) && isset($cached['total'])) {
            $response = rest_ensure_response([
                'total' => max(0, (int) $cached['total']),
                'preview' => [],
            ]);
            $response->header('X-HW-Cache', 'HIT');
            return $response;
        }
    }

    $args = hw_explore_build_story_query_args($request);
    if (is_wp_error($args)) {
        return $args;
    }
    $args['posts_per_page'] = 1;
    $args['paged'] = 1;
    $args['fields'] = 'ids';
    $args['no_found_rows'] = false;
    $args['update_post_meta_cache'] = false;
    $args['update_post_term_cache'] = false;

    $q = new WP_Query($args);
    $payload = [
        'total' => max(0, (int) $q->found_posts),
        'preview' => [],
    ];
    if ($cache_key !== '') {
        set_transient($cache_key, $payload, 3 * MINUTE_IN_SECONDS);
    }
    $response = rest_ensure_response($payload);
    $response->header('X-HW-Cache', $cache_key !== '' ? 'MISS' : 'BYPASS');
    return $response;
}
