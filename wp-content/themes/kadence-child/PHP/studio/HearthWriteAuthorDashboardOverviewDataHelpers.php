<?php
/**
 * Split module from HearthWriteAuthorDashboardOverviewData.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_author_dashboard_get_overview_data')) {
    /**
     * Central overview data assembly.
     *
     * @return array<string, mixed>
     * @param array<mixed> $args
     * @param mixed $author_id
     */
    function hw_author_dashboard_get_overview_data($author_id, array $args = []) {
        $author_id = absint($author_id);
        if (hw_author_dashboard_is_demo_mode($author_id, $args)) {
            return hw_author_dashboard_get_overview_demo_data($author_id);
        }

        $timeframe = hw_ad_parse_timeframe($args);
        $user = get_userdata($author_id);
        $story_ids = hw_ad_get_author_story_ids($author_id);
        $story_rows = hw_author_dashboard_get_story_rows($author_id);
        $metrics = hw_ad_aggregate_author_metrics($story_ids, $author_id);
        $audit = hw_ad_validate_dashboard_data_sources($author_id, $args);
        $retention_agg = hw_ad_aggregate_author_retention($story_ids);
        $metrics['avg_retention'] = $retention_agg['value'] ?? null;
        $metrics['momentum_score'] = hw_ad_calculate_author_momentum($story_ids, $timeframe);
        $fan_resolved = hw_ad_resolve_fan_score($story_ids);
        $metrics['fan_score'] = $fan_resolved['value'] ?? null;
        $metrics['total_follows'] = hw_ad_aggregate_follow_count($story_ids);
        $metrics['avg_chapters_per_reader'] = hw_ad_avg_chapters_per_reader($story_ids);
        $metrics['earnings'] = (float) hw_author_dashboard_get_total_revenue($story_ids);
        $metrics['revenue_total'] = $metrics['earnings'];

        $published = 0;
        $chapters = 0;
        foreach ($story_rows as $row) {
            if (($row['status'] ?? '') === 'publish') {
                $published++;
            }
            $chapters += (int) ($row['chapters'] ?? 0);
        }

        $streak_raw = get_user_meta($author_id, 'hw_author_streak_days', true);
        $streak = ($streak_raw !== '' && is_numeric($streak_raw)) ? max(0, (int) $streak_raw) : null;

        $revenue_raw = hw_author_dashboard_get_total_revenue($story_ids);
        $activity = hw_ad_get_recent_author_activity($author_id, $timeframe, $story_ids);
        $momentum_chart = hw_ad_build_momentum_chart_data($story_ids, $timeframe);

        $insight = '';
        $insights = hw_ad_build_insights($metrics, $story_rows);
        if (!empty($insights)) {
            $insight = (string) $insights[0];
        } elseif (empty($story_rows)) {
            $insight = __('Create your first story to begin building your author pulse.', 'default');
        } else {
            $insight = __('Keep publishing — Hearthwrite will surface insights as reader activity grows.', 'default');
        }

        $data = [
            'is_demo_mode' => false,
            'is_low_data_mode' => false,
            'timeframe' => $timeframe,
            'date_range' => $timeframe['label'],
            'author' => [
                'name' => $user ? $user->display_name : __('Author', 'default'),
                'since' => $user ? mysql2date('M Y', $user->user_registered) : '',
                'stories' => $published,
                'chapters' => $chapters,
                'streak' => $streak,
            ],
            'stats' => [
                'total_views' => $metrics['total_views'],
                'total_readers' => $metrics['total_readers'],
                'reading_hours' => $metrics['reading_hours'],
                'avg_retention' => $metrics['avg_retention'],
                'momentum_score' => $metrics['momentum_score'],
                'fan_score' => $metrics['fan_score'],
                'total_follows' => $metrics['total_follows'] ?? null,
            ],
            'pulse_stats' => hw_ad_build_pulse_stats($metrics),
            'insight' => $insight,
            'insight_cards' => hw_ad_build_engagement_zone_cards($story_ids, $timeframe, $metrics),
            'kpis' => hw_ad_build_secondary_kpis($author_id, $story_ids, $timeframe, $audit),
            'data_audit' => $audit,
            'revenue' => [
                'total' => $revenue_raw > 0 ? $revenue_raw : null,
                'delta' => null,
                'breakdown' => [],
                'chart' => [],
                'empty_message' => __('No revenue data yet', 'default'),
            ],
            'momentum_chart' => [
                'series' => $momentum_chart['series'] ?? [],
                'points' => array_column($momentum_chart['series'] ?? [], 'score'),
                'labels' => $momentum_chart['labels'] ?? [],
                'events' => [],
                'empty_message' => (string) ($momentum_chart['empty_message'] ?? __('Not enough momentum data yet. Publish chapters and gather reader activity to unlock this chart.', 'default')),
            ],
            'top_stories' => hw_ad_build_top_stories_glance($author_id, $story_rows, $timeframe),
            'insights' => $insights,
            'recent_activity' => $activity,
            'achievements' => hw_ad_build_achievements_placeholder(),
            'milestones' => function_exists('hw_author_milestones_panel_rows')
                ? hw_author_milestones_panel_rows($author_id)
                : [],
            'tier' => function_exists('hw_author_milestones_tier_card')
                ? hw_author_milestones_tier_card($author_id)
                : [
                    'name' => __('Ember Spark', 'default'),
                    'xp' => max(0, (int) get_user_meta($author_id, 'hw_author_xp', true)),
                    'xp_max' => 1000,
                    'next' => __('Rising Flame', 'default'),
                ],
        ];

        $data = hw_ad_merge_low_data_gaps($data, $author_id, $story_ids, $timeframe);

        return apply_filters('hw_author_dashboard_overview_data', $data, $author_id, $args);
    }
}

if (!function_exists('hw_author_dashboard_get_overview_bundle')) {
    /**
     * @deprecated Use hw_author_dashboard_get_overview_data()
     * @param mixed $user_id
     * @return mixed
     */
    function hw_author_dashboard_get_overview_bundle($user_id) {
        return hw_author_dashboard_get_overview_data($user_id);
    }
}

if (!function_exists('hw_ad_studio_range_days')) {
    /**
     * Allowed Studio timeframe windows. `0` represents All time.
     *
     * @return list<int>
     */
    function hw_ad_studio_range_days(): array {
        return [30, 60, 90, 0];
    }
}

if (!function_exists('hw_ad_studio_range_day')) {
    function hw_ad_studio_range_day(mixed $raw): int {
        if (is_string($raw)) {
            $norm = strtolower(trim($raw));
            if ($norm === 'all' || $norm === 'all_time' || $norm === '0') {
                return 0;
            }
        } elseif ($raw === 0) {
            return 0;
        }
        $days = is_scalar($raw) ? absint($raw) : 0;
        return in_array($days, hw_ad_studio_range_days(), true) ? $days : 30;
    }
}

if (!function_exists('hw_ad_studio_range_label')) {
    function hw_ad_studio_range_label(int $days): string {
        $days = hw_ad_studio_range_day($days);
        if ($days === 0) {
            return __('All time', 'default');
        }
        return sprintf(
            /* translators: %d: day count */
            __('%d days', 'default'),
            $days
        );
    }
}

if (!function_exists('hw_ad_studio_range_param')) {
    function hw_ad_studio_range_param(int $days): string {
        $days = hw_ad_studio_range_day($days);
        return $days === 0 ? 'all' : (string) $days;
    }
}

if (!function_exists('hw_ad_studio_range_raw_from_args')) {
    /** @param array<string,mixed> $args */
    function hw_ad_studio_range_raw_from_args(array $args): mixed {
        if (array_key_exists('range_days', $args) && $args['range_days'] !== null && $args['range_days'] !== '') {
            return $args['range_days'];
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only timeframe filter query param.
        return isset($_GET['hw_range']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_range'])) : 30;
    }
}

if (!function_exists('hw_ad_studio_range_payload')) {
    /** @return array{days:int,start:int,end:int,custom:bool,all_time:bool,label:string,query:array<string,string>,start_mysql:string,end_mysql:string,bucket:string} */
    function hw_ad_studio_range_payload(int $days, int $start_ts, int $end_ts, bool $custom): array {
        $all_time = ($days === 0 && !$custom);
        $label = $all_time
            ? __('All time', 'default')
            : (mysql2date('M j', gmdate('Y-m-d H:i:s', $start_ts)) . ' – ' . mysql2date('M j, Y', gmdate('Y-m-d H:i:s', $end_ts)));
        $query = ['hw_range' => $all_time ? 'all' : (string) $days];
        if ($custom) {
            $query['hw_start'] = gmdate('Y-m-d', $start_ts);
            $query['hw_end'] = gmdate('Y-m-d', $end_ts);
        }
        return [
            'days' => $days,
            'start' => $start_ts,
            'end' => $end_ts,
            'custom' => $custom,
            'all_time' => $all_time,
            'label' => $label,
            'query' => $query,
            'start_mysql' => hw_ad_ts_to_mysql($start_ts),
            'end_mysql' => hw_ad_ts_to_mysql($end_ts),
            'bucket' => $all_time ? 'month' : 'day',
        ];
    }
}

if (!function_exists('hw_ad_studio_fixed_range')) {
    /**
     * @return array<string,mixed>
     */
    function hw_ad_studio_fixed_range(mixed $raw = 30): array {
        $days = hw_ad_studio_range_day($raw);
        $end_ts = (int) current_time('timestamp');
        $span_days = $days === 0 ? 3650 : $days;
        return hw_ad_studio_range_payload($days, max(0, $end_ts - ($span_days * DAY_IN_SECONDS)), $end_ts, false);
    }
}

