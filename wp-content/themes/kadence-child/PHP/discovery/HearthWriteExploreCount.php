<?php
/**
 * Cheap explore count_only + cover preview for the filter panel.
 * Do not reuse Room `preview` mode.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function hw_explore_rest_count_only_response(WP_REST_Request $request)
{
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
