<?php
/**
 * Author Dashboard — Audience tab data (real tracking only).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_audience_parse_range')) {
    /**
     * Audience date range: 7 / 30 / 90 / all-time.
     *
     * @return array<string,mixed>
     */
    function hw_audience_parse_range(array $args = []) {
        $end_ts = (int) current_time('timestamp');
        $days = 30;

        if (!empty($args['range_days'])) {
            $days = (int) $args['range_days'];
        } elseif (isset($_GET['hw_range'])) {
            $raw = wp_unslash($_GET['hw_range']);
            if ($raw === 'all' || $raw === '0') {
                $days = 0;
            } else {
                $days = absint($raw);
            }
        }

        if (!in_array($days, [0, 7, 30, 60, 90], true)) {
            $days = 30;
        }

        if ($days === 0) {
            $start_ts = 0;
            $label = __('All time', 'default');
        } else {
            $start_ts = $end_ts - ($days * DAY_IN_SECONDS);
            $label = mysql2date('M j', gmdate('Y-m-d H:i:s', $start_ts))
                . ' – '
                . mysql2date('M j, Y', gmdate('Y-m-d H:i:s', $end_ts));
        }

        return [
            'days' => $days,
            'start' => $start_ts,
            'end' => $end_ts,
            'label' => $label,
            'start_mysql' => $start_ts > 0 ? hw_ad_ts_to_mysql($start_ts) : '1970-01-01 00:00:00',
            'end_mysql' => hw_ad_ts_to_mysql($end_ts),
            'bucket' => ($days === 0 || $days > 90) ? 'week' : 'day',
        ];
    }
}

if (!function_exists('hw_audience_previous_range')) {
    function hw_audience_previous_range(array $range) {
        $days = (int) ($range['days'] ?? 30);
        if ($days <= 0) {
            $span = 30 * DAY_IN_SECONDS;
            $prev_end = max(0, (int) ($range['start'] ?? 0) - 1);
            if ($prev_end <= 0) {
                $prev_end = (int) current_time('timestamp') - $span;
            }
            $prev_start = $prev_end - $span;
        } else {
            $prev_end = max(0, (int) ($range['start'] ?? 0) - 1);
            $prev_start = $prev_end - ($days * DAY_IN_SECONDS);
        }

        return [
            'days' => $days > 0 ? $days : 30,
            'start' => $prev_start,
            'end' => $prev_end,
            'start_mysql' => hw_ad_ts_to_mysql($prev_start),
            'end_mysql' => hw_ad_ts_to_mysql($prev_end),
            'bucket' => $range['bucket'] ?? 'day',
        ];
    }
}

if (!function_exists('hw_audience_can_view_story')) {
    function hw_audience_can_view_story($author_id, $story_id) {
        $author_id = absint($author_id);
        $story_id = absint($story_id);
        if ($story_id <= 0 || $author_id <= 0) {
            return false;
        }
        $post = get_post($story_id);
        if (!$post || $post->post_type !== 'story') {
            return false;
        }
        if ((int) $post->post_author === $author_id) {
            return true;
        }
        return current_user_can('edit_others_posts');
    }
}

if (!function_exists('hw_audience_events_table')) {
    function hw_audience_events_table() {
        return function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
    }
}

if (!function_exists('hw_audience_interactions_table')) {
    function hw_audience_interactions_table() {
        return function_exists('hw_table_name') ? hw_table_name('hw_reader_interactions') : '';
    }
}

if (!function_exists('hw_audience_list_items_table')) {
    function hw_audience_list_items_table() {
        return function_exists('hw_table_name') ? hw_table_name('hw_reader_list_items') : '';
    }
}

if (!function_exists('hw_audience_likes_table')) {
    function hw_audience_likes_table() {
        return function_exists('hw_table_name') ? hw_table_name('hw_chapter_likes') : '';
    }
}

if (!function_exists('hw_audience_date_buckets')) {
    /**
     * @return array<int, array{start:string,end:string,label:string,date:string}>
     */
    function hw_audience_date_buckets(array $range) {
        global $wpdb;
        $bucket = ($range['bucket'] ?? 'day') === 'week' ? 'week' : 'day';
        $start = (int) ($range['start'] ?? 0);
        $end = (int) ($range['end'] ?? current_time('timestamp'));
        if ($start <= 0) {
            $events = hw_audience_events_table();
            $story_id = isset($range['story_id']) ? absint($range['story_id']) : 0;
            if ($events && $story_id > 0) {
                $first = $wpdb->get_var($wpdb->prepare(
                    "SELECT MIN(created_at) FROM {$events} WHERE story_id = %d AND event_type = 'open'",
                    $story_id
                ));
                if ($first) {
                    $start = strtotime((string) $first);
                }
            }
            if ($start <= 0) {
                $pub = $story_id > 0 ? (int) get_post_time('U', true, $story_id) : 0;
                $start = $pub > 0 ? $pub : ($end - (30 * DAY_IN_SECONDS));
            }
        }

        $buckets = [];
        $cursor = $start;
        while ($cursor <= $end) {
            if ($bucket === 'week') {
                $bucket_end = min($end, $cursor + (6 * DAY_IN_SECONDS));
            } else {
                $bucket_end = min($end, $cursor + DAY_IN_SECONDS - 1);
            }
            $buckets[] = [
                'start' => hw_ad_ts_to_mysql($cursor),
                'end' => hw_ad_ts_to_mysql($bucket_end),
                'label' => mysql2date('M j', gmdate('Y-m-d H:i:s', $cursor)),
                'date' => gmdate('Y-m-d', $cursor),
            ];
            $cursor = $bucket_end + 1;
            if (count($buckets) > 120) {
                break;
            }
        }
        return $buckets;
    }
}

if (!function_exists('hw_get_audience_metric_timeseries')) {
    /**
     * @return array<int, array{date:string,label:string,value:int}>
     */
    function hw_get_audience_metric_timeseries($story_id, $metric_key, $start_date, $end_date, $bucket = 'day') {
        $story_id = absint($story_id);
        $metric_key = sanitize_key((string) $metric_key);
        if ($story_id <= 0) {
            return [];
        }

        $range = [
            'start' => is_numeric($start_date) ? (int) $start_date : strtotime((string) $start_date),
            'end' => is_numeric($end_date) ? (int) $end_date : strtotime((string) $end_date),
            'bucket' => sanitize_key((string) $bucket),
            'story_id' => $story_id,
        ];
        if ($range['start'] <= 0 && !is_numeric($start_date)) {
            $range['start'] = strtotime((string) $start_date);
        }
        if ($range['end'] <= 0) {
            $range['end'] = (int) current_time('timestamp');
        }

        $cache_key = 'hw_audience_ts_' . $story_id . '_' . $metric_key . '_' . md5(wp_json_encode($range));
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $buckets = hw_audience_date_buckets($range);
        $series = [];
        foreach ($buckets as $b) {
            $sub = [
                'start' => strtotime($b['start']),
                'end' => strtotime($b['end']),
                'start_mysql' => $b['start'],
                'end_mysql' => $b['end'],
            ];
            $value = hw_audience_metric_value_for_range($story_id, $metric_key, $sub);
            $series[] = [
                'date' => (string) $b['date'],
                'label' => (string) $b['label'],
                'value' => $value !== null ? (int) $value : 0,
            ];
        }

        set_transient($cache_key, $series, 15 * MINUTE_IN_SECONDS);
        return $series;
    }
}

if (!function_exists('hw_audience_metric_value_for_range')) {
    function hw_audience_metric_value_for_range($story_id, $metric_key, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        $start = (string) ($range['start_mysql'] ?? hw_ad_ts_to_mysql((int) $range['start']));
        $end = (string) ($range['end_mysql'] ?? hw_ad_ts_to_mysql((int) $range['end']));
        $events = hw_audience_events_table();

        switch ($metric_key) {
            case 'total_readers':
                if (!$events) {
                    return null;
                }
                return (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT reader_key) FROM {$events}
                     WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                    $story_id,
                    $start,
                    $end
                ));
            case 'new_readers':
                if (!$events) {
                    return null;
                }
                return (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM (
                        SELECT cur.reader_key
                        FROM (
                            SELECT DISTINCT reader_key
                            FROM {$events}
                            WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s
                        ) cur
                        LEFT JOIN (
                            SELECT DISTINCT reader_key
                            FROM {$events}
                            WHERE story_id = %d AND event_type = 'open' AND created_at < %s
                        ) prev ON prev.reader_key = cur.reader_key
                        WHERE prev.reader_key IS NULL
                    ) t",
                    $story_id,
                    $start,
                    $end,
                    $story_id,
                    $start
                ));
            case 'returning_readers':
                $total = hw_audience_metric_value_for_range($story_id, 'total_readers', $range);
                $new = hw_audience_metric_value_for_range($story_id, 'new_readers', $range);
                if ($total === null || $new === null) {
                    return null;
                }
                return max(0, (int) $total - (int) $new);
            case 'followers':
                return hw_ad_analytics_followers_in_range($story_id, [
                    'start_mysql' => $start,
                    'end_mysql' => $end,
                ]);
            case 'fans':
                return hw_audience_count_fans_in_range($story_id, [
                    'start_mysql' => $start,
                    'end_mysql' => $end,
                ]);
            case 'favorites':
                $table = hw_audience_interactions_table();
                if (!$table) {
                    return null;
                }
                return (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table}
                     WHERE story_id = %d AND interaction_type = 'favorite' AND updated_at BETWEEN %s AND %s",
                    $story_id,
                    $start,
                    $end
                ));
            case 'lists':
                return hw_audience_count_lists_in_range($story_id, $start, $end);
            case 'views':
                return hw_ad_analytics_views_in_range($story_id, [
                    'start_mysql' => $start,
                    'end_mysql' => $end,
                ]);
            default:
                return null;
        }
    }
}

if (!function_exists('hw_audience_count_lists_in_range')) {
    function hw_audience_count_lists_in_range($story_id, $start, $end) {
        global $wpdb;
        $items = hw_audience_list_items_table();
        if (!$items) {
            return null;
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$items}
             WHERE story_id = %d AND created_at BETWEEN %s AND %s",
            absint($story_id),
            $start,
            $end
        ));
    }
}

if (!function_exists('hw_audience_count_fans_in_range')) {
    /**
     * Fans = unique readers with commitment signals in range.
     */
    function hw_audience_count_fans_in_range($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        $start = (string) ($range['start_mysql'] ?? '');
        $end = (string) ($range['end_mysql'] ?? '');
        $interactions = hw_audience_interactions_table();
        $events = hw_audience_events_table();
        if (!$interactions && !$events) {
            return null;
        }

        $keys = [];
        if ($interactions) {
            $rows = (array) $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT reader_key FROM {$interactions}
                 WHERE story_id = %d
                   AND interaction_type IN ('follow','favorite','list_add','custom_list_add')
                   AND updated_at BETWEEN %s AND %s",
                $story_id,
                $start,
                $end
            ));
            $keys = array_merge($keys, $rows);
        }
        if ($events) {
            $rows = (array) $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT reader_key FROM {$events}
                 WHERE story_id = %d AND event_type = 'follow' AND created_at BETWEEN %s AND %s",
                $story_id,
                $start,
                $end
            ));
            $keys = array_merge($keys, $rows);
        }

        $keys = array_values(array_unique(array_filter(array_map('strval', $keys))));
        return count($keys);
    }
}

if (!function_exists('hw_get_new_vs_returning_timeseries')) {
    /**
     * @return array<int, array<string,mixed>>
     */
    function hw_get_new_vs_returning_timeseries($story_id, $start_date, $end_date, $bucket = 'day') {
        $story_id = absint($story_id);
        $range = [
            'start' => is_numeric($start_date) ? (int) $start_date : strtotime((string) $start_date),
            'end' => is_numeric($end_date) ? (int) $end_date : strtotime((string) $end_date),
            'bucket' => sanitize_key((string) $bucket),
            'story_id' => $story_id,
        ];

        $cache_key = 'hw_audience_nvr_' . $story_id . '_' . md5(wp_json_encode($range));
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $out = [];
        foreach (hw_audience_date_buckets($range) as $b) {
            $sub = [
                'start_mysql' => $b['start'],
                'end_mysql' => $b['end'],
            ];
            $new = (int) (hw_audience_metric_value_for_range($story_id, 'new_readers', $sub) ?? 0);
            $returning = (int) (hw_audience_metric_value_for_range($story_id, 'returning_readers', $sub) ?? 0);
            $total = $new + $returning;
            $out[] = [
                'date' => $b['date'],
                'label' => $b['label'],
                'new_readers' => $new,
                'returning_readers' => $returning,
                'new_share' => $total > 0 ? round(($new / $total) * 100, 1) : 0.0,
                'returning_share' => $total > 0 ? round(($returning / $total) * 100, 1) : 0.0,
            ];
        }

        set_transient($cache_key, $out, 15 * MINUTE_IN_SECONDS);
        return $out;
    }
}

if (!function_exists('hw_get_reader_composition')) {
    /**
     * Canonical reader composition (one segment per reader).
     *
     * @return array{total:int,segments:array<int,array<string,mixed>>,has_data:bool}
     */
    function hw_get_reader_composition($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        $cache_key = 'hw_audience_comp_' . $story_id . '_' . md5(wp_json_encode($range));
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $empty = [
            'total' => 0,
            'segments' => [],
            'has_data' => false,
        ];
        $events = hw_audience_events_table();
        if (!$events || $story_id <= 0) {
            return $empty;
        }

        $start = (string) ($range['start_mysql'] ?? '');
        $end = (string) ($range['end_mysql'] ?? '');
        $reader_rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT reader_key,
                    MIN(created_at) AS first_seen,
                    COUNT(DISTINCT DATE(created_at)) AS active_days,
                    COUNT(*) AS open_events
             FROM {$events}
             WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s
             GROUP BY reader_key",
            $story_id,
            $start,
            $end
        ), ARRAY_A);

        if (empty($reader_rows)) {
            set_transient($cache_key, $empty, 15 * MINUTE_IN_SECONDS);
            return $empty;
        }

        $interactions = hw_audience_interactions_table();
        $commitment = [];
        if ($interactions) {
            $int_rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT reader_key, GROUP_CONCAT(DISTINCT interaction_type) AS types
                 FROM {$interactions}
                 WHERE story_id = %d
                   AND interaction_type IN ('follow','favorite','list_add','custom_list_add','review')
                 GROUP BY reader_key",
                $story_id
            ), ARRAY_A);
            foreach ($int_rows as $row) {
                $commitment[(string) $row['reader_key']] = array_filter(array_map('trim', explode(',', (string) ($row['types'] ?? ''))));
            }
        }

        $sessions_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_sessions') : '';
        $session_counts = [];
        if ($sessions_table) {
            $sess_rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT reader_key, COUNT(*) AS sessions
                 FROM {$sessions_table}
                 WHERE story_id = %d AND last_activity_at BETWEEN %s AND %s
                 GROUP BY reader_key",
                $story_id,
                $start,
                $end
            ), ARRAY_A);
            foreach ($sess_rows as $row) {
                $session_counts[(string) $row['reader_key']] = (int) ($row['sessions'] ?? 0);
            }
        }

        $chapters = function_exists('hw_ad_get_story_chapter_ids_ordered') ? hw_ad_get_story_chapter_ids_ordered($story_id) : [];
        $latest_chapter_id = !empty($chapters) ? (int) end($chapters) : 0;
        $depth_by_reader = [];
        if ($latest_chapter_id > 0) {
            $depth_rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT reader_key, COUNT(DISTINCT chapter_id) AS chapters_opened,
                        MAX(CASE WHEN chapter_id = %d THEN 1 ELSE 0 END) AS reached_latest
                 FROM {$events}
                 WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s
                 GROUP BY reader_key",
                $latest_chapter_id,
                $story_id,
                $start,
                $end
            ), ARRAY_A);
            foreach ($depth_rows as $row) {
                $depth_by_reader[(string) $row['reader_key']] = [
                    'chapters' => (int) ($row['chapters_opened'] ?? 0),
                    'latest' => (int) ($row['reached_latest'] ?? 0) === 1,
                ];
            }
        }

        $counts = [
            'casual' => 0,
            'loyal' => 0,
            'core_fan' => 0,
            'super_fan' => 0,
        ];

        foreach ($reader_rows as $row) {
            $key = (string) ($row['reader_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $types = $commitment[$key] ?? [];
            $has_commit = !empty($types);
            $commit_count = count($types);
            $sessions = $session_counts[$key] ?? max(1, (int) ($row['open_events'] ?? 1));
            $active_days = (int) ($row['active_days'] ?? 1);
            $depth = $depth_by_reader[$key] ?? ['chapters' => 1, 'latest' => false];
            $chapters_opened = (int) $depth['chapters'];
            $reached_latest = !empty($depth['latest']);

            $is_super = ($has_commit && ($active_days >= 2 || $sessions >= 2 || $commit_count >= 2));
            $is_core = !$is_super && ($has_commit || $reached_latest || $chapters_opened >= 3);
            $is_loyal = !$is_super && !$is_core && ($sessions >= 2 || $chapters_opened >= 2 || $active_days >= 2);

            if ($is_super) {
                ++$counts['super_fan'];
            } elseif ($is_core) {
                ++$counts['core_fan'];
            } elseif ($is_loyal) {
                ++$counts['loyal'];
            } else {
                ++$counts['casual'];
            }
        }

        $total = array_sum($counts);
        $labels = [
            'casual' => __('Casual Readers', 'default'),
            'loyal' => __('Loyal Readers', 'default'),
            'core_fan' => __('Core Fans', 'default'),
            'super_fan' => __('Super Fans', 'default'),
        ];
        $segments = [];
        foreach ($labels as $slug => $label) {
            $count = (int) ($counts[$slug] ?? 0);
            $segments[] = [
                'key' => $slug,
                'label' => $label,
                'count' => $count,
                'percent' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ];
        }

        $result = [
            'total' => $total,
            'segments' => $segments,
            'has_data' => $total > 0,
        ];
        set_transient($cache_key, $result, 15 * MINUTE_IN_SECONDS);
        return $result;
    }
}

if (!function_exists('hw_get_reader_activity_heatmap')) {
    function hw_get_reader_activity_heatmap($story_id, $start_date, $end_date) {
        global $wpdb;
        $story_id = absint($story_id);
        $events = hw_audience_events_table();
        if (!$events || $story_id <= 0) {
            return ['cells' => [], 'peak' => null, 'has_data' => false];
        }

        $start = is_numeric($start_date) ? hw_ad_ts_to_mysql((int) $start_date) : (string) $start_date;
        $end = is_numeric($end_date) ? hw_ad_ts_to_mysql((int) $end_date) : (string) $end_date;

        $cache_key = 'hw_audience_heat_' . $story_id . '_' . md5($start . $end);
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT DAYOFWEEK(created_at) AS dow, HOUR(created_at) AS hr, COUNT(*) AS cnt
             FROM {$events}
             WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s
             GROUP BY dow, hr",
            $story_id,
            $start,
            $end
        ), ARRAY_A);

        $cells = [];
        $max = 0;
        foreach ($rows as $row) {
            $dow = ((int) ($row['dow'] ?? 1)) - 1;
            $hr = (int) ($row['hr'] ?? 0);
            $cnt = (int) ($row['cnt'] ?? 0);
            $cells[] = ['day' => $dow, 'hour' => $hr, 'count' => $cnt];
            $max = max($max, $cnt);
        }

        $peak = null;
        if ($max > 0) {
            $top = $cells[0];
            foreach ($cells as $cell) {
                if ((int) ($cell['count'] ?? 0) > (int) ($top['count'] ?? 0)) {
                    $top = $cell;
                }
            }
            $days_monday = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
            $monday_index = (((int) ($top['day'] ?? 0)) + 6) % 7;
            $peak = [
                'label' => sprintf(
                    '%02d:00 – %02d:00',
                    (int) $top['hour'],
                    min(23, (int) $top['hour'] + 1)
                ),
                'day' => $days_monday[$monday_index] ?? '',
                'day_index' => $monday_index,
                'hour' => (int) $top['hour'],
            ];
        }

        $result = [
            'cells' => $rows ? $cells : [],
            'peak' => $peak,
            'has_data' => $max > 0,
            'max' => $max,
        ];
        set_transient($cache_key, $result, 15 * MINUTE_IN_SECONDS);
        return $result;
    }
}

if (!function_exists('hw_get_new_reader_sources')) {
    function hw_get_new_reader_sources($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        $table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_reader_source_signals') : '';
        if (!$table || $story_id <= 0 || (function_exists('hw_tracking_table_exists') && !hw_tracking_table_exists('hw_reader_source_signals'))) {
            return [
                'rows' => [],
                'has_data' => false,
                'tracking_enabled' => false,
            ];
        }

        $start = (string) ($range['start_mysql'] ?? '');
        $end = (string) ($range['end_mysql'] ?? '');
        $cache_key = 'hw_audience_src_' . $story_id . '_' . md5($start . $end);
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT source_category AS source, SUM(signal_count) AS cnt
             FROM {$table}
             WHERE story_id = %d AND first_seen_at BETWEEN %s AND %s
             GROUP BY source_category
             ORDER BY cnt DESC",
            $story_id,
            $start,
            $end
        ), ARRAY_A);

        $labels = [
            'direct' => __('Direct / Bookmark', 'default'),
            'search' => __('Search Engines', 'default'),
            'internal' => __('Internal Discovery', 'default'),
            'recommendations' => __('Recommendations', 'default'),
            'social' => __('Social Media', 'default'),
            'external' => __('External Links', 'default'),
            'unknown' => __('Unknown', 'default'),
        ];

        $total = 0;
        foreach ($rows as $row) {
            $total += (int) ($row['cnt'] ?? 0);
        }

        $out_rows = [];
        foreach ($rows as $row) {
            $key = sanitize_key((string) ($row['source'] ?? 'unknown'));
            $count = (int) ($row['cnt'] ?? 0);
            $out_rows[] = [
                'key' => $key,
                'label' => $labels[$key] ?? ucfirst($key),
                'count' => $count,
                'percent' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ];
        }

        $result = [
            'rows' => $out_rows,
            'has_data' => $total > 0,
            'tracking_enabled' => true,
        ];
        set_transient($cache_key, $result, 15 * MINUTE_IN_SECONDS);
        return $result;
    }
}

if (!function_exists('hw_audience_total_followers')) {
    function hw_audience_total_followers($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }
        if (metadata_exists('post', $story_id, 'follow_count')) {
            return max(0, (int) get_post_meta($story_id, 'follow_count', true));
        }
        global $wpdb;
        $table = hw_audience_interactions_table();
        if (!$table) {
            return null;
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT reader_key) FROM {$table}
             WHERE story_id = %d AND interaction_type = 'follow'",
            $story_id
        ));
    }
}

if (!function_exists('hw_ad_get_audience_tab_data')) {
    function hw_ad_get_audience_tab_data($story_id, array $range, array $prev_range) {
        $story_id = absint($story_id);
        $range['story_id'] = $story_id;

        $cache_key = 'hw_audience_snapshot_' . $story_id . '_' . md5(wp_json_encode($range));
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $metric_keys = ['total_readers', 'new_readers', 'returning_readers', 'followers', 'fans', 'lists', 'views'];
        $series_by_metric = [];
        foreach ($metric_keys as $key) {
            $series_by_metric[$key] = hw_get_audience_metric_timeseries(
                $story_id,
                $key,
                (int) $range['start'],
                (int) $range['end'],
                (string) ($range['bucket'] ?? 'day')
            );
        }

        $kpi_defs = [
            'total_readers' => ['label' => __('Total Readers', 'default'), 'icon' => 'users'],
            'followers' => ['label' => __('Followers', 'default'), 'icon' => 'users'],
            'fans' => ['label' => __('Fans', 'default'), 'icon' => 'fire'],
            'lists' => ['label' => __('Added to Lists', 'default'), 'icon' => 'layers'],
        ];

        $kpis = [];
        foreach ($kpi_defs as $key => $def) {
            if ($key === 'followers') {
                $cur = hw_audience_total_followers($story_id);
                $prev = null;
            } else {
                $cur = hw_audience_metric_value_for_range($story_id, $key === 'total_readers' ? 'total_readers' : $key, $range);
                $prev = hw_audience_metric_value_for_range($story_id, $key === 'total_readers' ? 'total_readers' : $key, $prev_range);
            }
            if ($key === 'followers') {
                $prev_period_follows = hw_audience_metric_value_for_range($story_id, 'followers', $prev_range);
                $cur_period_follows = hw_audience_metric_value_for_range($story_id, 'followers', $range);
                $delta = hw_ad_analytics_trend_delta($cur_period_follows, $prev_period_follows, '%');
            } else {
                $delta = hw_ad_analytics_trend_delta($cur, $prev, '%');
            }
            $kpis[$key] = [
                'key' => $key,
                'label' => $def['label'],
                'icon' => $def['icon'],
                'value' => $cur,
                'delta' => $delta,
                'has_data' => $cur !== null && (int) $cur > 0,
            ];
        }

        $nvr = hw_get_new_vs_returning_timeseries($story_id, (int) $range['start'], (int) $range['end'], (string) ($range['bucket'] ?? 'day'));
        $avg_new = 0.0;
        $avg_ret = 0.0;
        $nvr_buckets = 0;
        foreach ($nvr as $row) {
            if (((int) ($row['new_readers'] ?? 0)) + ((int) ($row['returning_readers'] ?? 0)) <= 0) {
                continue;
            }
            $avg_new += (float) ($row['new_share'] ?? 0);
            $avg_ret += (float) ($row['returning_share'] ?? 0);
            ++$nvr_buckets;
        }
        if ($nvr_buckets > 0) {
            $avg_new = round($avg_new / $nvr_buckets, 1);
            $avg_ret = round($avg_ret / $nvr_buckets, 1);
        }

        $composition = hw_get_reader_composition($story_id, $range);
        $sources = hw_get_new_reader_sources($story_id, $range);
        $countries = hw_get_top_countries($story_id, $range);
        $device = hw_get_device_breakdown($story_id, $range);
        $heatmap = hw_get_reader_activity_heatmap($story_id, (int) $range['start'], (int) $range['end']);

        $comments = hw_ad_analytics_count_story_comments($story_id, $range);
        $comments_prev = hw_ad_analytics_count_story_comments($story_id, $prev_range);
        $likes = hw_ad_analytics_count_chapter_likes($story_id, $range);
        $likes_prev = hw_ad_analytics_count_chapter_likes($story_id, $prev_range);
        $lists_period = hw_audience_count_lists_in_range($story_id, (string) $range['start_mysql'], (string) $range['end_mysql']);
        $lists_prev = hw_audience_count_lists_in_range($story_id, (string) $prev_range['start_mysql'], (string) $prev_range['end_mysql']);

        $community = [
            [
                'key' => 'comments',
                'label' => __('Comments Made', 'default'),
                'count' => $comments,
                'delta' => hw_ad_analytics_trend_delta($comments, $comments_prev, '%'),
            ],
            [
                'key' => 'reactions',
                'label' => __('Chapter Likes', 'default'),
                'count' => $likes,
                'delta' => hw_ad_analytics_trend_delta($likes, $likes_prev, '%'),
            ],
            [
                'key' => 'lists',
                'label' => __('List Adds', 'default'),
                'count' => $lists_period,
                'delta' => hw_ad_analytics_trend_delta($lists_period, $lists_prev, '%'),
            ],
        ];

        $chapter_community = function_exists('hw_ad_analytics_chapter_interaction_rows')
            ? hw_ad_analytics_chapter_interaction_rows($story_id, 8)
            : [];

        $has_data = false;
        foreach ($kpis as $kpi) {
            if (!empty($kpi['has_data'])) {
                $has_data = true;
                break;
            }
        }

        $views_available = hw_audience_events_table() !== '';
        $growth_metrics = [
            ['key' => 'total_readers', 'label' => __('Total Readers', 'default')],
            ['key' => 'new_readers', 'label' => __('New Readers', 'default')],
            ['key' => 'returning_readers', 'label' => __('Returning Readers', 'default')],
            ['key' => 'followers', 'label' => __('Followers', 'default')],
            ['key' => 'fans', 'label' => __('Fans', 'default')],
            ['key' => 'lists', 'label' => __('List Adds', 'default')],
        ];
        if ($views_available) {
            $growth_metrics[] = ['key' => 'views', 'label' => __('Views', 'default')];
        }

        $payload = [
            'has_data' => $has_data,
            'range' => $range,
            'kpis' => $kpis,
            'growth' => [
                'default_metric' => 'total_readers',
                'metrics' => $growth_metrics,
                'series_by_metric' => $series_by_metric,
            ],
            'new_vs_returning' => [
                'series' => $nvr,
                'avg_new_share' => $avg_new,
                'avg_returning_share' => $avg_ret,
                'has_data' => count(array_filter($nvr, static function ($r) {
                    return ((int) ($r['new_readers'] ?? 0) + (int) ($r['returning_readers'] ?? 0)) > 0;
                })) >= 1,
            ],
            'composition' => $composition,
            'sources' => $sources,
            'countries' => $countries,
            'device' => $device,
            'heatmap' => $heatmap,
            'community' => $community,
            'chapter_community' => $chapter_community,
        ];

        set_transient($cache_key, $payload, 15 * MINUTE_IN_SECONDS);
        return $payload;
    }
}

if (!function_exists('hw_ad_analytics_audience_data')) {
    /**
     * Back-compat wrapper used by overview data loader.
     */
    function hw_ad_analytics_audience_data($story_id, array $range, array $prev_range, array $reader_status = [], array $engagement = [], array $fan = []) {
        unset($reader_status, $engagement, $fan);
        if (!function_exists('hw_ad_get_audience_tab_data')) {
            return ['has_data' => false];
        }
        $range['story_id'] = absint($story_id);
        return hw_ad_get_audience_tab_data($story_id, $range, $prev_range);
    }
}

if (!function_exists('hw_ad_analytics_demo_audience_data')) {
    /**
     * Visual-only Readers tab payload for admin demo mode — never persisted.
     *
     * @param array<string,mixed> $range
     * @return array<string,mixed>
     */
    function hw_ad_analytics_demo_audience_data($story_id, array $range = []) {
        $story_id = absint($story_id);
        $days = (int) ($range['days'] ?? 30);
        if ($days <= 0) {
            $days = 30;
        }
        $seed = 'hw_audience_demo_' . $story_id . '_' . $days;
        $points = min(14, max(7, $days === 7 ? 7 : 14));

        $mk_delta = static function ($label, $direction = 'up', $value = 8.0) {
            return [
                'value' => (float) $value,
                'label' => (string) $label,
                'direction' => (string) $direction,
            ];
        };

        $series_by_metric = [];
        $metric_keys = ['total_readers', 'new_readers', 'returning_readers', 'followers', 'fans', 'lists', 'views'];
        foreach ($metric_keys as $metric) {
            $series = [];
            for ($i = 0; $i < $points; $i++) {
                $ts = time() - (($points - 1 - $i) * DAY_IN_SECONDS);
                $base = [
                    'total_readers' => [120, 420],
                    'new_readers' => [18, 95],
                    'returning_readers' => [40, 210],
                    'followers' => [1, 12],
                    'fans' => [4, 28],
                    'lists' => [2, 16],
                    'views' => [180, 780],
                ];
                $span = $base[$metric] ?? [10, 100];
                $val = function_exists('hw_ad_seeded_float')
                    ? (int) hw_ad_seeded_float($seed . '_' . $metric . '_' . $i, $span[0], $span[1])
                    : (int) ($span[0] + (($span[1] - $span[0]) * ($i / max(1, $points - 1))));
                $series[] = [
                    'date' => gmdate('Y-m-d', $ts),
                    'label' => mysql2date('M j', gmdate('Y-m-d H:i:s', $ts)),
                    'value' => $val,
                ];
            }
            $series_by_metric[$metric] = $series;
        }

        $nvr = [];
        for ($i = 0; $i < $points; $i++) {
            $ts = time() - (($points - 1 - $i) * DAY_IN_SECONDS);
            $new = function_exists('hw_ad_seeded_float')
                ? (int) hw_ad_seeded_float($seed . '_nvr_n' . $i, 20, 90)
                : 40 + $i;
            $ret = function_exists('hw_ad_seeded_float')
                ? (int) hw_ad_seeded_float($seed . '_nvr_r' . $i, 50, 180)
                : 80 + $i;
            $total = max(1, $new + $ret);
            $nvr[] = [
                'date' => gmdate('Y-m-d', $ts),
                'label' => mysql2date('M j', gmdate('Y-m-d H:i:s', $ts)),
                'new_readers' => $new,
                'returning_readers' => $ret,
                'new_share' => round(($new / $total) * 100, 1),
                'returning_share' => round(($ret / $total) * 100, 1),
            ];
        }

        $heatmap_cells = [];
        $heatmap_max = 0;
        for ($dow = 0; $dow < 7; $dow++) {
            for ($hr = 0; $hr < 24; $hr++) {
                $boost = ($dow >= 5 ? 1.35 : 1.0) * (($hr >= 18 && $hr <= 22) ? 1.8 : (($hr >= 12 && $hr <= 14) ? 1.25 : 0.55));
                $cnt = function_exists('hw_ad_seeded_float')
                    ? (int) round(hw_ad_seeded_float($seed . '_hm_' . $dow . '_' . $hr, 2, 40) * $boost / 1.4)
                    : (int) round(8 * $boost);
                $heatmap_cells[] = ['day' => $dow, 'hour' => $hr, 'count' => $cnt];
                if ($cnt > $heatmap_max) {
                    $heatmap_max = $cnt;
                }
            }
        }
        $peak = [
            'label' => '20:00 – 21:00',
            'day' => 'Sat',
            'day_index' => 5,
            'hour' => 20,
        ];

        $range_out = array_merge($range, [
            'days' => $days,
            'label' => (string) ($range['label'] ?? sprintf(
                /* translators: %d: day count */
                __('Last %d days', 'default'),
                $days
            )),
            'story_id' => $story_id,
        ]);

        return [
            'has_data' => true,
            'demo' => true,
            'range' => $range_out,
            'kpis' => [
                'total_readers' => [
                    'key' => 'total_readers',
                    'label' => __('Total Readers', 'default'),
                    'icon' => 'users',
                    'value' => 1842,
                    'delta' => $mk_delta('+12.4%', 'up', 12.4),
                    'has_data' => true,
                ],
                'followers' => [
                    'key' => 'followers',
                    'label' => __('Followers', 'default'),
                    'icon' => 'users',
                    'value' => 86,
                    'delta' => $mk_delta('+6.2%', 'up', 6.2),
                    'has_data' => true,
                ],
                'fans' => [
                    'key' => 'fans',
                    'label' => __('Fans', 'default'),
                    'icon' => 'fire',
                    'value' => 214,
                    'delta' => $mk_delta('+9.1%', 'up', 9.1),
                    'has_data' => true,
                ],
                'lists' => [
                    'key' => 'lists',
                    'label' => __('Added to Lists', 'default'),
                    'icon' => 'layers',
                    'value' => 48,
                    'delta' => $mk_delta('+5.0%', 'up', 5.0),
                    'has_data' => true,
                ],
            ],
            'growth' => [
                'default_metric' => 'total_readers',
                'metrics' => [
                    ['key' => 'total_readers', 'label' => __('Total Readers', 'default')],
                    ['key' => 'new_readers', 'label' => __('New Readers', 'default')],
                    ['key' => 'returning_readers', 'label' => __('Returning Readers', 'default')],
                    ['key' => 'followers', 'label' => __('Followers', 'default')],
                    ['key' => 'fans', 'label' => __('Fans', 'default')],
                    ['key' => 'lists', 'label' => __('List Adds', 'default')],
                    ['key' => 'views', 'label' => __('Views', 'default')],
                ],
                'series_by_metric' => $series_by_metric,
            ],
            'new_vs_returning' => [
                'series' => $nvr,
                'avg_new_share' => 34.2,
                'avg_returning_share' => 65.8,
                'has_data' => true,
            ],
            'composition' => [
                'total' => 1206,
                'has_data' => true,
                'segments' => [
                    ['key' => 'casual', 'label' => __('Casual Readers', 'default'), 'count' => 482, 'percent' => 40.0],
                    ['key' => 'loyal', 'label' => __('Loyal Readers', 'default'), 'count' => 362, 'percent' => 30.0],
                    ['key' => 'core_fan', 'label' => __('Core Fans', 'default'), 'count' => 241, 'percent' => 20.0],
                    ['key' => 'super_fan', 'label' => __('Super Fans', 'default'), 'count' => 121, 'percent' => 10.0],
                ],
            ],
            'sources' => [
                'has_data' => true,
                'tracking_enabled' => true,
                'rows' => [
                    ['key' => 'internal', 'label' => __('Internal Discovery', 'default'), 'count' => 312, 'percent' => 34.0],
                    ['key' => 'direct', 'label' => __('Direct / Bookmark', 'default'), 'count' => 220, 'percent' => 24.0],
                    ['key' => 'search', 'label' => __('Search Engines', 'default'), 'count' => 147, 'percent' => 16.0],
                    ['key' => 'recommendations', 'label' => __('Recommendations', 'default'), 'count' => 110, 'percent' => 12.0],
                    ['key' => 'social', 'label' => __('Social Media', 'default'), 'count' => 73, 'percent' => 8.0],
                    ['key' => 'external', 'label' => __('External Links', 'default'), 'count' => 37, 'percent' => 4.0],
                    ['key' => 'unknown', 'label' => __('Unknown', 'default'), 'count' => 18, 'percent' => 2.0],
                ],
            ],
            'countries' => [
                'available' => true,
                'message' => '',
                'rows' => [
                    ['country_code' => 'US', 'country_name' => __('United States', 'default'), 'readers' => 642, 'share' => 38.2, 'rank' => 1],
                    ['country_code' => 'GB', 'country_name' => __('United Kingdom', 'default'), 'readers' => 286, 'share' => 17.0, 'rank' => 2],
                    ['country_code' => 'CA', 'country_name' => __('Canada', 'default'), 'readers' => 198, 'share' => 11.8, 'rank' => 3],
                    ['country_code' => 'AU', 'country_name' => __('Australia', 'default'), 'readers' => 154, 'share' => 9.2, 'rank' => 4],
                    ['country_code' => 'DE', 'country_name' => __('Germany', 'default'), 'readers' => 121, 'share' => 7.2, 'rank' => 5],
                ],
            ],
            'device' => [
                'available' => true,
                'message' => '',
                'rows' => [
                    ['key' => 'mobile', 'label' => __('Mobile', 'default'), 'count' => 1084, 'percent' => 58.0],
                    ['key' => 'desktop', 'label' => __('Desktop', 'default'), 'count' => 598, 'percent' => 32.0],
                    ['key' => 'tablet', 'label' => __('Tablet', 'default'), 'count' => 131, 'percent' => 7.0],
                    ['key' => 'unknown', 'label' => __('Unknown', 'default'), 'count' => 56, 'percent' => 3.0],
                ],
            ],
            'heatmap' => [
                'cells' => $heatmap_cells,
                'peak' => $peak,
                'has_data' => true,
                'max' => $heatmap_max,
            ],
            'community' => [
                [
                    'key' => 'comments',
                    'label' => __('Comments Made', 'default'),
                    'count' => 64,
                    'delta' => $mk_delta('+12.0%', 'up', 12.0),
                ],
                [
                    'key' => 'reactions',
                    'label' => __('Chapter Likes', 'default'),
                    'count' => 312,
                    'delta' => $mk_delta('+8.4%', 'up', 8.4),
                ],
                [
                    'key' => 'lists',
                    'label' => __('List Adds', 'default'),
                    'count' => 48,
                    'delta' => $mk_delta('+5.0%', 'up', 5.0),
                ],
            ],
            'chapter_community' => [
                ['id' => 0, 'number' => 1, 'title' => __('Chapter 1', 'default'), 'likes' => 86, 'comments' => 22, 'total' => 108],
                ['id' => 0, 'number' => 3, 'title' => __('Chapter 3', 'default'), 'likes' => 64, 'comments' => 18, 'total' => 82],
                ['id' => 0, 'number' => 7, 'title' => __('Chapter 7', 'default'), 'likes' => 51, 'comments' => 11, 'total' => 62],
                ['id' => 0, 'number' => 11, 'title' => __('Chapter 11', 'default'), 'likes' => 38, 'comments' => 9, 'total' => 47],
                ['id' => 0, 'number' => 5, 'title' => __('Chapter 5', 'default'), 'likes' => 29, 'comments' => 7, 'total' => 36],
            ],
        ];
    }
}

if (!function_exists('hw_get_audience_kpis')) {
    function hw_get_audience_kpis($story_id, array $range) {
        $prev = hw_audience_previous_range($range);
        $data = hw_ad_get_audience_tab_data($story_id, $range, $prev);
        return (array) ($data['kpis'] ?? []);
    }
}

if (!function_exists('hw_get_top_countries')) {
    function hw_get_top_countries($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        $table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_reader_geo_signals') : '';
        if (!$table || $story_id <= 0 || (function_exists('hw_tracking_table_exists') && !hw_tracking_table_exists('hw_reader_geo_signals'))) {
            return [
                'available' => false,
                'rows' => [],
                'message' => __('Geography insights will appear once privacy-safe location signals are available.', 'default'),
            ];
        }
        $start = (string) ($range['start_mysql'] ?? '');
        $end = (string) ($range['end_mysql'] ?? '');
        $min_threshold = max(1, (int) apply_filters('hw_audience_country_privacy_threshold', 3));
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT country_code, country_name, SUM(signal_count) AS readers
             FROM {$table}
             WHERE story_id = %d AND last_seen_at BETWEEN %s AND %s
             GROUP BY country_code, country_name
             HAVING SUM(signal_count) >= %d
             ORDER BY readers DESC
             LIMIT 12",
            $story_id,
            $start,
            $end,
            $min_threshold
        ), ARRAY_A);
        $total = 0;
        foreach ($rows as $row) {
            $total += (int) ($row['readers'] ?? 0);
        }
        $out = [];
        foreach ($rows as $idx => $row) {
            $readers = (int) ($row['readers'] ?? 0);
            $share = $total > 0 ? round(($readers / $total) * 100, 1) : 0.0;
            $out[] = [
                'country_code' => strtoupper((string) ($row['country_code'] ?? '')),
                'country_name' => (string) ($row['country_name'] ?? ''),
                'readers' => $readers,
                'share' => $share,
                'rank' => $idx + 1,
            ];
        }
        return [
            'available' => !empty($out),
            'rows' => $out,
            'message' => !empty($out)
                ? ''
                : __('No country data yet. Geography insights will appear after privacy-safe country signals are collected.', 'default'),
        ];
    }
}

if (!function_exists('hw_get_device_breakdown')) {
    function hw_get_device_breakdown($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        $table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_reader_device_signals') : '';
        if (!$table || $story_id <= 0 || (function_exists('hw_tracking_table_exists') && !hw_tracking_table_exists('hw_reader_device_signals'))) {
            return [
                'available' => false,
                'rows' => [],
                'message' => __('Device insights will appear once reader device signals are available.', 'default'),
            ];
        }
        $start = (string) ($range['start_mysql'] ?? '');
        $end = (string) ($range['end_mysql'] ?? '');
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT device_type, SUM(signal_count) AS cnt
             FROM {$table}
             WHERE story_id = %d AND last_seen_at BETWEEN %s AND %s
             GROUP BY device_type",
            $story_id,
            $start,
            $end
        ), ARRAY_A);
        $map = ['mobile' => 0, 'desktop' => 0, 'tablet' => 0, 'unknown' => 0];
        foreach ($rows as $row) {
            $type = sanitize_key((string) ($row['device_type'] ?? 'unknown'));
            if (!isset($map[$type])) $type = 'unknown';
            $map[$type] += (int) ($row['cnt'] ?? 0);
        }
        $total = array_sum($map);
        $labels = [
            'mobile' => __('Mobile', 'default'),
            'desktop' => __('Desktop', 'default'),
            'tablet' => __('Tablet', 'default'),
            'unknown' => __('Unknown', 'default'),
        ];
        $out = [];
        foreach ($labels as $key => $label) {
            $count = (int) ($map[$key] ?? 0);
            $out[] = [
                'key' => $key,
                'label' => $label,
                'count' => $count,
                'percent' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ];
        }
        return [
            'available' => $total > 0,
            'rows' => $out,
            'message' => $total > 0
                ? ''
                : __('Device insights will appear once reader device signals are available.', 'default'),
        ];
    }
}

if (!function_exists('hw_get_community_interaction_summary')) {
    function hw_get_community_interaction_summary($story_id, array $range) {
        $prev = hw_audience_previous_range($range);
        $data = hw_ad_get_audience_tab_data($story_id, $range, $prev);
        return (array) ($data['community'] ?? []);
    }
}

if (!function_exists('hw_ad_build_audience_js_payload')) {
    /**
     * Front-end data contract for Audience charts (window.HWAudienceAnalytics).
     *
     * @param array<string,mixed> $audience
     * @return array<string,mixed>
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
    function hw_ad_ajax_audience_data() {
        check_ajax_referer('hw_ad_analytics', 'nonce');
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        $author_id = get_current_user_id();
        if (!hw_audience_can_view_story($author_id, $story_id)) {
            wp_send_json_error(['message' => __('Permission denied.', 'default')], 403);
        }

        $days = isset($_POST['range_days']) ? absint($_POST['range_days']) : 30;
        if (isset($_POST['range']) && $_POST['range'] === 'all') {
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
