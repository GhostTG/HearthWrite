<?php
/**
 * Author Dashboard — Analytics Overview chart event series and sparkline builders.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_analytics_sparkline_from_series')) {
    /**
     * @param array<int, array<string, mixed>> $series
     * @param mixed $metric_key
     * @return mixed
     */
    function hw_ad_analytics_sparkline_from_series(array $series, $metric_key) {
        if (count($series) < 2) {
            return [];
        }
        $points = [];
        foreach ($series as $row) {
            if (!array_key_exists($metric_key, $row) || $row[$metric_key] === null) {
                continue;
            }
            $points[] = max(0, (int) $row[$metric_key]);
        }
        return count($points) >= 2 ? $points : [];
    }
}

if (!function_exists('hw_ad_analytics_chart_events_for_range')) {
    /**
     * Chapter releases, ad flights, and current public rankings inside the chart window.
     *
     * Rankings come from the live collections snapshot, so a story that is on a shelf
     * gets one marker on the day that snapshot was built (or the latest day in range).
     *
     * @param array<string, mixed> $range
     * @return list<array{ts:int,type:string,label:string}>
     * @param mixed $story_id
     */
    function hw_ad_analytics_chart_events_for_range($story_id, array $range) {
        $story_id = absint($story_id);
        $start = (int) ($range['start'] ?? 0);
        $end = (int) ($range['end'] ?? 0);
        if ($story_id <= 0 || $end <= $start) {
            return [];
        }

        $events = [];
        $chapters = get_posts([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'posts_per_page' => 40,
            'orderby' => 'date',
            'order' => 'DESC',
            'meta_query' => [[
                'key' => 'story',
                'value' => $story_id,
                'compare' => '=',
                'type' => 'NUMERIC',
            ]],
            'no_found_rows' => true,
        ]);
        foreach ($chapters as $chapter) {
            $gmt = (string) get_post_field('post_date_gmt', $chapter);
            $ts = $gmt !== '' ? strtotime($gmt . ' UTC') : 0;
            if ($ts < $start || $ts > $end) {
                continue;
            }
            $title = get_the_title($chapter);
            $events[] = [
                'ts' => $ts,
                'type' => 'chapter',
                'label' => $title !== ''
                    ? sprintf(
                        /* translators: %s: chapter title */
                        __('Chapter released: %s', 'default'),
                        $title
                    )
                    : __('Chapter released', 'default'),
            ];
        }

        if (function_exists('hw_marketplace_table')) {
            global $wpdb;
            $table = hw_marketplace_table('hw_ad_bids');
            $found = $table !== '' ? $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) : '';
            if ($found === $table) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    'SELECT period_start, meta_json FROM %i WHERE story_id = %d ORDER BY id DESC LIMIT 20',
                    $table,
                    $story_id
                ), ARRAY_A);
                foreach ((array) $rows as $row) {
                    $ts = strtotime((string) ($row['period_start'] ?? ''));
                    if (!$ts || $ts < $start || $ts > $end) {
                        continue;
                    }
                    $meta = json_decode((string) ($row['meta_json'] ?? ''), true);
                    $placement = is_array($meta) ? sanitize_key((string) ($meta['placement'] ?? '')) : '';
                    $events[] = [
                        'ts' => $ts,
                        'type' => 'campaign',
                        'label' => $placement !== ''
                            ? sprintf(
                                /* translators: %s: ad placement key */
                                __('Ad campaign: %s', 'default'),
                                $placement
                            )
                            : __('Ad campaign started', 'default'),
                    ];
                }
            }
        }

        if (function_exists('hw_ad_analytics_rankings_snapshot')) {
            $rank = hw_ad_analytics_rankings_snapshot($story_id);
            $placements = (array) ($rank['placements'] ?? []);
            if ($placements) {
                $bits = [];
                foreach ($placements as $place) {
                    $bits[] = sprintf(
                        /* translators: 1: rank position, 2: shelf name */
                        __('#%1$d on %2$s', 'default'),
                        (int) ($place['position'] ?? 0),
                        (string) ($place['label'] ?? '')
                    );
                }
                $generated = 0;
                if (function_exists('hw_collections_get_snapshot')) {
                    $snap = hw_collections_get_snapshot();
                    if (is_array($snap) && !empty($snap['generated_at'])) {
                        $generated = (int) strtotime((string) $snap['generated_at']);
                    }
                }
                $ts = ($generated >= $start && $generated <= $end) ? $generated : $end;
                $events[] = [
                    'ts' => $ts,
                    'type' => 'rank',
                    'label' => sprintf(
                        /* translators: %s: comma-separated shelf ranks */
                        __('Ranking: %s', 'default'),
                        implode(', ', $bits)
                    ),
                ];
            }
        }

        return $events;
    }
}

if (!function_exists('hw_ad_build_unique_readers_chart_data')) {
    /**
     * @param array<mixed> $range
     * @param mixed $story_id
     * @return mixed
     */
    function hw_ad_build_unique_readers_chart_data($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [
                'series' => [],
                'labels' => [],
                'empty_message' => __('Not enough reader data yet.', 'default'),
                'metrics_available' => ['readers' => false, 'views' => false, 'followers' => false, 'fan_score' => false],
            'metrics_historical_unavailable' => ['followers' => true, 'fan_score' => true],
            ];
        }

        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        $raw_days = (int) ($range['days'] ?? 30);
        $is_all_time = ($raw_days === 0 || !empty($range['all_time']));
        $series_start_ts = (int) ($range['start'] ?? 0);
        $series_end_ts = (int) ($range['end'] ?? current_time('timestamp'));
        if ($is_all_time) {
            $pub_ts = (int) get_post_time('U', false, $story_id);
            if ($pub_ts > 0 && $pub_ts < $series_end_ts) {
                $series_start_ts = $pub_ts;
            } else {
                $series_start_ts = max(0, $series_end_ts - (90 * DAY_IN_SECONDS));
            }
            $days = max(7, (int) ceil(($series_end_ts - $series_start_ts) / DAY_IN_SECONDS));
        } else {
            $days = max(7, min(90, $raw_days));
        }
        $series = [];
        $step = max(1, (int) ceil($days / 14));
        $has_signal = false;
        $metrics_available = ['readers' => false, 'views' => false, 'followers' => false, 'fan_score' => false];
        $metrics_historical_unavailable = ['followers' => true, 'fan_score' => true];

        for ($i = 0; $i < $days; $i += $step) {
            $day_start_ts = $series_start_ts + ($i * DAY_IN_SECONDS);
            $day_end_ts = min($series_end_ts, $day_start_ts + ($step * DAY_IN_SECONDS));
            $start = hw_ad_ts_to_mysql($day_start_ts);
            $end = hw_ad_ts_to_mysql($day_end_ts);

            $readers = 0;
            $views = 0;
            $followers = 0;

            if ($events_table) {
                $readers = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT reader_key) FROM %i
                    WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                    $events_table,
                    $story_id,
                    $start,
                    $end
                ));
                $views = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM %i
                    WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                    $events_table,
                    $story_id,
                    $start,
                    $end
                ));
                $followers = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM %i
                    WHERE story_id = %d AND event_type = 'follow' AND created_at BETWEEN %s AND %s",
                    $events_table,
                    $story_id,
                    $start,
                    $end
                ));
            }

            if ($readers > 0) {
                $has_signal = true;
                $metrics_available['readers'] = true;
            }
            if ($views > 0) {
                $has_signal = true;
                $metrics_available['views'] = true;
            }
            if ($followers > 0) {
                $has_signal = true;
                $metrics_available['followers'] = true;
                $metrics_historical_unavailable['followers'] = false;
            }

            $series[] = [
                'date' => mysql2date('M j', gmdate('Y-m-d H:i:s', $day_start_ts)),
                'ts' => $day_start_ts,
                'readers' => $readers,
                'views' => $views,
                'followers' => $followers,
                'fan_score' => null,
                'event' => '',
                'event_type' => '',
                'event_types' => [],
            ];
        }

        /** @var list<array<string, mixed>> $series Events below mutate rows in place. */
        if (count($series) >= 2) {
            foreach (hw_ad_analytics_chart_events_for_range($story_id, $range) as $event) {
                $idx = 0;
                foreach ($series as $i => $row) {
                    if ((int) $row['ts'] <= (int) $event['ts']) {
                        $idx = $i;
                    }
                }
                $types = (array) $series[$idx]['event_types'];
                $type = (string) $event['type'];
                if (!in_array($type, $types, true)) {
                    $types[] = $type;
                }
                $series[$idx]['event_types'] = $types;
                $series[$idx]['event_type'] = (string) $types[0];
                $label = (string) $event['label'];
                $series[$idx]['event'] = $series[$idx]['event'] !== ''
                    ? $series[$idx]['event'] . ' · ' . $label
                    : $label;
            }
        }

        if (!$has_signal || count($series) < 2) {
            return [
                'series' => [],
                'labels' => [],
                'empty_message' => __('Not enough reader data yet. Publish chapters and gather activity to unlock this chart.', 'default'),
                'metrics_available' => $metrics_available,
                'metrics_historical_unavailable' => $metrics_historical_unavailable,
            ];
        }

        return [
            'series' => $series,
            'labels' => array_column($series, 'date'),
            'empty_message' => '',
            'metrics_available' => $metrics_available,
            'metrics_historical_unavailable' => $metrics_historical_unavailable,
        ];
    }
}
