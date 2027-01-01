<?php
/**
 * Author Dashboard â€” Analytics Overview data.
 *
 * METRIC AUDIT (Overview tab) â€” sources and fallbacks:
 *
 * KPIs:
 * - active_readers: post meta hw_recent_unique_reader_count_{N}d (period) or hw_story_unique_reader_count (all-time) | N/A
 * - total_views: lifetime total via hw_author_dashboard_story_reads | N/A if missing/zero. No period delta.
 * - read_depth: distinct chapters per reader from hw_tracking_state (capped by chapter count) | N/A
 * - retention: hw_ad_calculate_story_reader_retention or hw_retention_chapter_* meta | N/A
 * - followers: lifetime follow_count when that meta exists (no period delta). Period follow events only when the total is absent.
 * - sixth KPI: hw_story_completion_rate OR period comments
 * - momentum: hero only â€” hw_ad_calculate_story_momentum_velocity (period) | N/A
 * - fan_score: Fan Intelligence panel only â€” hw_ad_resolve_fan_score
 *
 * Reader status: post meta *_count (Pods aggregates) | N/A per row if meta missing
 * Engagement: reviews (hw_reader_interactions), comments (WP comments), likes (hw_chapter_likes), follows/lists (post meta)
 * Fan Score: hw_fan_* / strong-fan share | N/A per field when missing
 * Rankings: public L2 meta + collections snapshot placements (no invented list ranks)
 * Growth chart: hw_tracking_events (open/follow by bucket) | low-data empty state if <2 buckets with signal
 * Recent activity: hw_ad_get_recent_author_activity | empty strip if none
 *
 * Empty states stay empty. Analytics does not invent series, deltas, or demo charts.
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteAuthorDashboardAnalyticsQueries.php';
require_once __DIR__ . '/HearthWriteAuthorDashboardAnalyticsSeries.php';
require_once __DIR__ . '/HearthWriteAuthorDashboardAnalyticsFormatters.php';

if (!function_exists('hw_ad_get_analytics_overview_data')) {
    function hw_ad_get_analytics_overview_data($author_id, array $args = []) {
        $author_id = absint($author_id);
        $timeframe = hw_ad_studio_fixed_range(hw_ad_studio_range_raw_from_args($args));
        $active_tab = hw_ad_analytics_active_tab_slug();
        $story_ids = hw_ad_get_author_story_ids($author_id);
        $selected_id = hw_ad_analytics_selected_story_id($author_id, $story_ids);
        $low_data_mode = hw_ad_is_low_data_mode($author_id);

        $stories = [];
        if (function_exists('hw_ad_get_author_stories_dashboard_data')) {
            $stories_data = hw_ad_get_author_stories_dashboard_data($author_id);
            $stories = (array) ($stories_data['stories'] ?? []);
        }

        $retention_res = ['value' => null, 'label' => null];
        $retention = null;
        $range = $timeframe;
        $prev_range = hw_ad_analytics_previous_period_range($range);
        $story_ids_sel = $selected_id > 0 ? [$selected_id] : [];
        $delta_period = sprintf(
            /* translators: %d: day count */
            __('vs prior %d days', 'default'),
            (int) ($range['days'] ?? 30)
        );

        $active_readers = $selected_id > 0 ? hw_ad_analytics_active_readers_for_range($selected_id, $range) : null;
        $prev_active_readers = $selected_id > 0 ? hw_ad_analytics_active_readers_for_range($selected_id, $prev_range) : null;
        $active_delta = hw_ad_analytics_kpi_delta($active_readers, $prev_active_readers);

        $views = $selected_id > 0 ? hw_author_dashboard_story_reads($selected_id) : null;
        if ($views !== null && $views <= 0) {
            $views = null;
        }

        $read_depth_row = hw_ad_analytics_read_depth_display($selected_id);

        $follow_total = null;
        if ($selected_id > 0 && metadata_exists('post', $selected_id, 'follow_count')) {
            $follow_total = max(0, (int) get_post_meta($selected_id, 'follow_count', true));
        }
        $followers_period = null;
        $followers_delta = ['delta' => '', 'direction' => 'flat'];
        if ($follow_total === null && $selected_id > 0) {
            $followers_period = hw_ad_analytics_followers_in_range($selected_id, $range);
            $followers_prev = hw_ad_analytics_followers_in_range($selected_id, $prev_range);
            $followers_delta = hw_ad_analytics_kpi_delta($followers_period, $followers_prev);
        }

        $completion_rate = null;
        if ($selected_id > 0 && metadata_exists('post', $selected_id, 'hw_story_completion_rate')) {
            $completion_rate = (float) get_post_meta($selected_id, 'hw_story_completion_rate', true);
            if ($completion_rate <= 0) {
                $completion_rate = null;
            }
        }
        $comments_period = $selected_id > 0 ? hw_ad_analytics_count_story_comments($selected_id, $range) : null;
        $comments_prev = $selected_id > 0 ? hw_ad_analytics_count_story_comments($selected_id, $prev_range) : null;
        $comments_delta = hw_ad_analytics_kpi_delta($comments_period, $comments_prev);

        $momentum = hw_ad_calculate_story_momentum_velocity($selected_id, $range);
        $fan_res = hw_ad_resolve_fan_score($story_ids_sel);
        $fan_score = $fan_res['value'] ?? null;

        $unique_chart = hw_ad_build_unique_readers_chart_data($selected_id, $range);
        $reader_status = hw_ad_analytics_reader_status_snapshot($selected_id);
        $engagement = hw_ad_analytics_engagement_snapshot($selected_id, $range);
        $fan = hw_ad_analytics_fan_snapshot($selected_id);
        $audience_range = $range;
        $audience_prev = function_exists('hw_audience_previous_range') ? hw_audience_previous_range($audience_range) : $prev_range;
        $audience = hw_ad_analytics_audience_data($selected_id, $audience_range, $audience_prev, $reader_status, $engagement, $fan);
        $rankings = hw_ad_analytics_rankings_snapshot($selected_id);

        // Read depth + retention (timeframe-aware).
        $depth_current = $selected_id > 0 ? hw_ad_analytics_avg_chapters_reached_in_range($selected_id, $range) : null;
        $depth_prev = $selected_id > 0 ? hw_ad_analytics_avg_chapters_reached_in_range($selected_id, $prev_range) : null;
        $depth_delta = hw_ad_analytics_kpi_delta($depth_current, $depth_prev);

        $ret_current = $selected_id > 0 ? hw_ad_analytics_retention_rate_in_range($selected_id, $range) : null;
        $ret_prev = $selected_id > 0 ? hw_ad_analytics_retention_rate_in_range($selected_id, $prev_range) : null;
        $ret_delta = hw_ad_analytics_kpi_delta($ret_current, $ret_prev);

        // If tracking doesn't exist yet, fall back to existing retention meta helpers.
        if ($ret_current === null && $selected_id > 0) {
            $retention_res = hw_ad_analytics_retention_value($selected_id);
            $retention = $retention_res['value'] ?? null;
        } else {
            $retention = $ret_current;
            $retention_res = ['value' => $retention, 'label' => __('multi-chapter continuation', 'default')];
        }

        $metrics_ctx = [
            'momentum_score' => $momentum,
            'retention' => $retention,
            'fan_score' => $fan_score,
            'list_adds' => null,
        ];
        foreach ($engagement as $row) {
            if (($row['key'] ?? '') === 'lists') {
                $metrics_ctx['list_adds'] = $row['count'];
            }
        }

        $health = hw_ad_analytics_story_health($selected_id, $metrics_ctx);
        $insights = hw_ad_analytics_build_insights($selected_id, $metrics_ctx);
        $recommendations = hw_ad_analytics_build_recommendations($selected_id, $metrics_ctx);

        $period_label = sprintf(
            /* translators: %d: day count */
            __('Last %d days', 'default'),
            (int) ($range['days'] ?? 30)
        );

        $chart_series = (array) ($unique_chart['series'] ?? []);
        $spark_readers = hw_ad_analytics_sparkline_from_series($chart_series, 'readers');
        $spark_views = hw_ad_analytics_sparkline_from_series($chart_series, 'views');

        $sixth_kpi = [
            'key' => 'comments',
            'label' => __('Comments', 'default'),
            'value' => hw_ad_format_number_or_na($comments_period),
            'delta' => (string) ($comments_delta['delta'] ?? ''),
            'direction' => (string) ($comments_delta['direction'] ?? 'flat'),
            'period' => $delta_period,
            'icon' => 'comment',
            'sparkline' => [],
        ];

        $kpis = [
            [
                'key' => 'active_readers',
                'label' => __('Active Readers', 'default'),
                'value' => hw_ad_format_number_or_na($active_readers),
                'delta' => (string) ($active_delta['delta'] ?? ''),
                'direction' => (string) ($active_delta['direction'] ?? 'flat'),
                'period' => $period_label,
                'icon' => 'users',
                'sparkline' => $spark_readers,
            ],
            [
                'key' => 'views',
                'label' => __('Total Views', 'default'),
                'value' => hw_ad_format_number_or_na($views),
                'delta' => '',
                'direction' => 'flat',
                'period' => '',
                'icon' => 'eye',
                'sparkline' => $spark_views,
            ],
            [
                'key' => 'read_depth',
                'label' => __('Avg Chapter Progress', 'default'),
                'value' => $depth_current !== null ? number_format_i18n($depth_current, 1) : (string) ($read_depth_row['value'] ?? __('N/A', 'default')),
                'delta' => (string) ($depth_delta['delta'] ?? ''),
                'direction' => (string) ($depth_delta['direction'] ?? 'flat'),
                'period' => $depth_current !== null ? $delta_period : (string) ($read_depth_row['period'] ?? ''),
                'help' => (string) ($read_depth_row['help'] ?? ''),
                'icon' => 'book',
                'sparkline' => [],
            ],
            [
                'key' => 'retention',
                'label' => __('Retention', 'default'),
                'value' => hw_ad_format_percent_or_na($retention, 0),
                'delta' => (string) ($ret_delta['delta'] ?? ''),
                'direction' => (string) ($ret_delta['direction'] ?? 'flat'),
                'period' => (string) ($retention_res['label'] ?? __('multi-chapter continuation', 'default')),
                'icon' => 'chart',
                'sparkline' => [],
            ],
            [
                'key' => 'followers',
                'label' => __('Followers', 'default'),
                'value' => hw_ad_format_number_or_na($follow_total !== null ? $follow_total : $followers_period),
                'delta' => $follow_total !== null ? '' : (string) ($followers_delta['delta'] ?? ''),
                'direction' => $follow_total !== null ? 'flat' : (string) ($followers_delta['direction'] ?? 'flat'),
                'period' => $follow_total !== null ? '' : $delta_period,
                'icon' => 'users',
                'sparkline' => [],
            ],
            $sixth_kpi,
        ];

        $total_unique = 0;
        foreach ($chart_series as $pt) {
            $total_unique += (int) ($pt['readers'] ?? 0);
        }

        $activity = [];
        if (function_exists('hw_ad_get_recent_author_activity')) {
            $raw = hw_ad_get_recent_author_activity($author_id, $range, $story_ids_sel);
            foreach (array_slice($raw, 0, 8) as $item) {
                $activity[] = [
                    'text' => (string) ($item['text'] ?? ''),
                    'icon' => (string) ($item['icon'] ?? 'fire'),
                ];
            }
        }

        $story_card = null;
        foreach ($stories as $s) {
            if ((int) ($s['id'] ?? 0) === $selected_id) {
                $story_card = $s;
                break;
            }
        }

        if (
            $selected_id > 0
            && function_exists('hw_ad_log_story_cover_debug')
            && current_user_can('manage_options')
        ) {
            hw_ad_log_story_cover_debug($selected_id, 'analytics_overview');
        }

        $has_any_metric = $active_readers !== null
            || $views !== null
            || $retention !== null
            || $momentum !== null
            || $fan_score !== null
            || !empty($chart_series);

        return [
            'demo' => false,
            'low_data_mode' => $low_data_mode,
            'author_id' => $author_id,
            'story_id' => $selected_id,
            'stories' => $stories,
            'story' => $story_card,
            'timeframe' => $timeframe,
            'active_tab' => $active_tab,
            'tabs' => hw_ad_analytics_tab_definitions($active_tab),
            'health' => $health,
            'stats_public' => function_exists('hw_stats_public_summary') ? hw_stats_public_summary($selected_id) : null,
            'stats_reflect' => function_exists('hw_stats_author_reflect') ? hw_stats_author_reflect($selected_id) : null,
            'hero_momentum' => [
                'value' => $momentum !== null ? number_format_i18n($momentum, 0) : __('N/A', 'default'),
                'period' => __('0&ndash;100 discovery velocity', 'default'),
                'delta' => '',
                'direction' => 'flat',
            ],
            'kpis' => $kpis,
            'unique_readers_chart' => array_merge($unique_chart, [
                'default_metric' => 'readers',
                'summary' => [
                    'value' => $total_unique > 0 ? hw_author_dashboard_format_number($total_unique) : __('N/A', 'default'),
                    'delta' => null,
                    'direction' => 'flat',
                    'explanation' => __('Unique readers who opened your story in the selected period.', 'default'),
                    'source' => $total_unique > 0 ? __('Based on tracked story opens', 'default') : __('Not enough data yet', 'default'),
                    'period_days' => (int) ($range['days'] ?? 30),
                ],
            ]),
            'reader_status' => $reader_status,
            'engagement' => $engagement,
            'fan' => $fan,
            'audience' => $audience,
            'rankings' => $rankings,
            'insights' => $insights,
            'recommendations' => $recommendations,
            'activity' => $activity,
            'chapter_scroll_funnels' => ($selected_id > 0 && function_exists('hw_ad_analytics_chapter_scroll_funnels'))
                ? hw_ad_analytics_chapter_scroll_funnels($selected_id, $range)
                : [],
            'low_data' => !$has_any_metric,
            'low_data_message' => __('Limited analytics data available. Metrics will populate as readers engage with your story.', 'default'),
        ];
    }
}
