<?php
/**
 * Split module from HearthWriteAuthorDashboardAudienceData.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_build_audience_js_payload')) {
    /**
     * Front-end data contract for Audience charts (window.HWAudienceAnalytics).
     *
     * @param array<string,mixed> $audience
     * @return array<string,mixed>
     * @param mixed $story_id
     */
    function hw_ad_build_audience_js_payload(array $audience, $story_id) {
        $story_id = absint($story_id);
        $range = (array) ($audience['range'] ?? []);
        $kpis_raw = (array) ($audience['kpis'] ?? []);
        $kpi_map = [
            'total_readers' => 'total_readers',
            'followers' => 'followers',
            'fans' => 'fans',
            'lists' => 'list_adds',
        ];
        $kpis = [];
        foreach ($kpi_map as $src => $dest) {
            $row = (array) ($kpis_raw[$src] ?? []);
            $delta = (array) ($row['delta'] ?? []);
            $kpis[$dest] = [
                'value' => $row['value'] !== null ? (int) $row['value'] : 0,
                'change' => $delta['value'] !== null ? (float) $delta['value'] : null,
                'change_label' => (string) ($delta['label'] ?? ''),
                'direction' => (string) ($delta['direction'] ?? 'flat'),
            ];
        }

        $default_metric = (string) (($audience['growth']['default_metric'] ?? 'total_readers'));
        $series_by_metric = (array) (($audience['growth']['series_by_metric'] ?? []));

        $composition_out = [];
        foreach ((array) (($audience['composition']['segments'] ?? [])) as $seg) {
            $composition_out[] = [
                'label' => (string) ($seg['label'] ?? ''),
                'key' => (string) ($seg['key'] ?? ''),
                'count' => (int) ($seg['count'] ?? 0),
                'percentage' => (float) ($seg['percent'] ?? 0),
            ];
        }

        $sources_out = [];
        foreach ((array) (($audience['sources']['rows'] ?? [])) as $row) {
            $sources_out[] = [
                'label' => (string) ($row['label'] ?? ''),
                'key' => (string) ($row['key'] ?? ''),
                'count' => (int) ($row['count'] ?? 0),
                'percentage' => (float) ($row['percent'] ?? 0),
            ];
        }

        $community_out = [];
        foreach ((array) ($audience['community'] ?? []) as $row) {
            $delta = (array) ($row['delta'] ?? []);
            $community_out[] = [
                'key' => (string) ($row['key'] ?? ''),
                'label' => (string) ($row['label'] ?? ''),
                'count' => $row['count'] !== null ? (int) $row['count'] : null,
                'change' => $delta['value'] !== null ? (float) $delta['value'] : null,
                'change_label' => (string) ($delta['label'] ?? ''),
            ];
        }

        return [
            'storyId' => $story_id,
            'api' => [
                'restUrl' => esc_url_raw(rest_url('hearthwrite/v1/analytics/audience')),
                'restNonce' => wp_create_nonce('wp_rest'),
            ],
            'range' => [
                'days' => (int) ($range['days'] ?? 30),
                'label' => (string) ($range['label'] ?? ''),
            ],
            'kpis' => $kpis,
            'defaultGrowthMetric' => $default_metric,
            'growthSeriesByMetric' => $series_by_metric,
            'growthSeries' => (array) ($series_by_metric[$default_metric] ?? []),
            'growthMetrics' => (array) (($audience['growth']['metrics'] ?? [])),
            'newReturningSeries' => (array) (($audience['new_vs_returning']['series'] ?? [])),
            'avgNewShare' => (float) ($audience['new_vs_returning']['avg_new_share'] ?? 0),
            'avgReturningShare' => (float) ($audience['new_vs_returning']['avg_returning_share'] ?? 0),
            'readerComposition' => $composition_out,
            'compositionTotal' => (int) ($audience['composition']['total'] ?? 0),
            'readerSources' => $sources_out,
            'sourcesHasData' => !empty($audience['sources']['has_data']),
            'topCountries' => (array) ($audience['countries'] ?? []),
            'geography' => [
                'countries' => (array) (($audience['countries']['rows'] ?? [])),
                'available' => !empty($audience['countries']['available']),
                'message' => (string) (($audience['countries']['message'] ?? '')),
            ],
            'deviceBreakdown' => (array) (($audience['device'] ?? [])),
            'activityHeatmap' => (array) (($audience['heatmap']['cells'] ?? [])),
            'activityHeatmapMax' => (int) ($audience['heatmap']['max'] ?? 0),
            'activityHeatmapPeak' => $audience['heatmap']['peak'] ?? null,
            'communityInteraction' => $community_out,
            'chapterCommunity' => (array) ($audience['chapter_community'] ?? []),
            'flags' => [
                'has_data' => !empty($audience['has_data']),
                'nvr_has_data' => !empty($audience['new_vs_returning']['has_data']),
                'composition_has_data' => !empty($audience['composition']['has_data']),
                'heatmap_has_data' => !empty($audience['heatmap']['has_data']),
                'sources_tracking_enabled' => !empty($audience['sources']['tracking_enabled']),
                'demo' => !empty($audience['demo']),
            ],
            'peakDebug' => (
                current_user_can('manage_options')
                && defined('WP_DEBUG')
                && WP_DEBUG
            ) ? [
                'peak_day_index' => isset($audience['heatmap']['peak']['day_index']) ? (int) $audience['heatmap']['peak']['day_index'] : null,
                'peak_day_label' => isset($audience['heatmap']['peak']['day']) ? (string) $audience['heatmap']['peak']['day'] : '',
                'peak_hour' => isset($audience['heatmap']['peak']['hour']) ? (int) $audience['heatmap']['peak']['hour'] : null,
                'bucket_count' => is_array($audience['heatmap']['cells'] ?? null) ? count((array) $audience['heatmap']['cells']) : 0,
                'timezone' => wp_timezone_string() ?: 'UTC',
            ] : null,
            'emptyStates' => [
                'growth' => __('Not enough history yet to chart this metric.', 'default'),
                'nvr' => __('Reader mix trends will appear after more tracked reading sessions.', 'default'),
                'composition' => __('Composition segments appear once readers are classified from tracked activity.', 'default'),
                'sources' => !empty($audience['sources']['tracking_enabled'])
                    ? __('Source tracking will begin after the next new reader visit.', 'default')
                    : __('Source tracking is being enabled for new reader visits.', 'default'),
                'heatmap' => __('Not enough data yet to identify peak activity.', 'default'),
                'countries' => (string) (($audience['countries']['message'] ?? '')),
            ],
        ];
    }
}

if (!function_exists('hw_ad_ajax_audience_data')) {
    /**
     * @return void
     */
    function hw_ad_ajax_audience_data() {
        check_ajax_referer('hw_ad_analytics', 'nonce');
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        $author_id = get_current_user_id();
        if (!hw_audience_can_view_story($author_id, $story_id)) {
            wp_send_json_error(['message' => __('Permission denied.', 'default')], 403);
        }

        $days = isset($_POST['range_days']) ? absint($_POST['range_days']) : 30;
        if (isset($_POST['range']) && sanitize_key((string) wp_unslash($_POST['range'])) === 'all') {
            $days = 0;
        }
        $range = hw_audience_parse_range(['range_days' => $days]);
        $prev = hw_audience_previous_range($range);
        $metric = isset($_POST['metric']) ? sanitize_key(wp_unslash($_POST['metric'])) : '';

        if ($metric !== '') {
            $series = hw_get_audience_metric_timeseries(
                $story_id,
                $metric,
                (int) $range['start'],
                (int) $range['end'],
                (string) ($range['bucket'] ?? 'day')
            );
            wp_send_json_success(['series' => $series, 'metric' => $metric]);
        }

        wp_send_json_success(hw_ad_get_audience_tab_data($story_id, $range, $prev));
    }
}
add_action('wp_ajax_hw_ad_audience_data', 'hw_ad_ajax_audience_data');

if (!function_exists('hw_ad_rest_audience_data')) {
    /**
     * @return mixed
     */
    function hw_ad_rest_audience_data(WP_REST_Request $request) {
        $nonce = (string) ($request->get_header('X-WP-Nonce') ?: '');
        if (!wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error('forbidden', __('Invalid REST nonce.', 'default'), ['status' => 403]);
        }

        $story_id = absint((int) $request->get_param('story_id'));
        $author_id = get_current_user_id();
        if (!hw_audience_can_view_story($author_id, $story_id)) {
            return new WP_Error('forbidden', __('Permission denied.', 'default'), ['status' => 403]);
        }

        $range_raw = (string) $request->get_param('range');
        $days = 30;
        if ($range_raw === 'all' || $range_raw === '0') {
            $days = 0;
        } elseif ($range_raw !== '') {
            $days = absint($range_raw);
        } else {
            $days = absint((int) $request->get_param('range_days'));
            if ($days <= 0) {
                $days = 30;
            }
        }

        $range = hw_audience_parse_range(['range_days' => $days]);
        $prev = hw_audience_previous_range($range);
        $payload = hw_ad_get_audience_tab_data($story_id, $range, $prev);
        return rest_ensure_response([
            'success' => true,
            'data' => hw_ad_build_audience_js_payload($payload, $story_id),
        ]);
    }
}

add_action('rest_api_init', static function () {
    register_rest_route('hearthwrite/v1', '/analytics/audience', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'hw_ad_rest_audience_data',
        'permission_callback' => static function () {
            return is_user_logged_in();
        },
    ]);
});

