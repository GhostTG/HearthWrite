<?php
/**
 * Author Dashboard â€” Analytics Overview data.
 *
 * METRIC AUDIT (Overview tab) â€” sources and fallbacks:
 *
 * KPIs:
 * - active_readers: post meta hw_recent_unique_reader_count_{N}d (period) or hw_story_unique_reader_count (all-time) | N/A
 * - total_views: post meta total_views via hw_author_dashboard_story_reads | N/A if missing/zero
 * - read_depth: distinct chapters per reader from hw_tracking_state (capped by chapter count) | N/A
 * - retention: hw_ad_calculate_story_reader_retention or hw_retention_chapter_* meta | N/A
 * - followers: follow_count meta; delta from hw_tracking_events follow in period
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
 * Demo: hw_author_dashboard_is_demo_mode() only â€” never hw_ad_is_low_data_mode() (that flag is for N/A banners, not fake stats).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_analytics_panel_url')) {
    function hw_ad_analytics_panel_url(array $query = []) {
        if (!array_key_exists('hw_demo', $query)
            && isset($_GET['hw_demo'])
            && (string) wp_unslash($_GET['hw_demo']) === '1'
        ) {
            $query['hw_demo'] = '1';
        }
        return hw_author_dashboard_panel_url('analytics', $query);
    }
}

if (!function_exists('hw_ad_analytics_selected_story_id')) {
    function hw_ad_analytics_selected_story_id($author_id, array $story_ids) {
        $author_id = absint($author_id);
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return 0;
        }
        if (isset($_GET['hw_story'])) {
            $requested = absint(wp_unslash($_GET['hw_story']));
            if (in_array($requested, $story_ids, true)) {
                return $requested;
            }
        }
        return (int) $story_ids[0];
    }
}

if (!function_exists('hw_ad_analytics_trend_delta')) {
    /**
     * @return array{value:?float,label:string,direction:string}
     */
    function hw_ad_analytics_trend_delta($current, $previous, $suffix = '%') {
        if ($current === null || $previous === null) {
            return ['value' => null, 'label' => '', 'direction' => 'flat'];
        }
        $cur = (float) $current;
        $prev = (float) $previous;
        if ($prev == 0.0) {
            if ($cur == 0.0) {
                return ['value' => 0.0, 'label' => '+0' . $suffix, 'direction' => 'flat'];
            }
            return ['value' => null, 'label' => '+100' . $suffix, 'direction' => 'up'];
        }
        $delta = ($cur - $prev) / abs($prev) * 100;
        $direction = $delta > 0.5 ? 'up' : ($delta < -0.5 ? 'down' : 'flat');
        $sign = $delta > 0 ? '+' : '';
        return [
            'value' => round($delta, 1),
            'label' => $sign . number_format_i18n($delta, 1) . $suffix,
            'direction' => $direction,
        ];
    }
}

if (!function_exists('hw_ad_analytics_active_readers_for_range')) {
    /**
     * Unique readers for the selected period when tracking meta exists.
     *
     * @param int   $story_id
     * @param array $range
     */
    function hw_ad_analytics_active_readers_for_range($story_id, array $range) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }

        $days = (int) ($range['days'] ?? 30);
        if ($days <= 7 && metadata_exists('post', $story_id, 'hw_recent_unique_reader_count_7d')) {
            return max(0, (int) get_post_meta($story_id, 'hw_recent_unique_reader_count_7d', true));
        }

        global $wpdb;
        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        if ($events_table) {
            $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
            $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);
            $count = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT reader_key) FROM {$events_table}
                WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                $story_id,
                $start,
                $end
            ));
            return $count;
        }

        if (metadata_exists('post', $story_id, 'hw_story_unique_reader_count')) {
            return max(0, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
        }

        return null;
    }
}

if (!function_exists('hw_ad_analytics_count_story_comments')) {
    function hw_ad_analytics_count_story_comments($story_id, array $range) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }

        $content_ids = function_exists('hw_author_dashboard_get_author_content_post_ids')
            ? hw_author_dashboard_get_author_content_post_ids([$story_id])
            : [$story_id];

        if (empty($content_ids)) {
            return null;
        }

        $count = (int) get_comments([
            'post__in' => $content_ids,
            'status' => 'approve',
            'count' => true,
            'date_query' => [
                [
                    'column' => 'comment_date_gmt',
                    'after' => gmdate('Y-m-d H:i:s', (int) $range['start']),
                    'before' => gmdate('Y-m-d H:i:s', (int) $range['end']),
                    'inclusive' => true,
                ],
            ],
        ]);

        return $count;
    }
}

if (!function_exists('hw_ad_analytics_count_chapter_likes')) {
    function hw_ad_analytics_count_chapter_likes($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_ad_get_story_chapter_ids_ordered')) {
            return null;
        }

        $chapter_ids = hw_ad_get_story_chapter_ids_ordered($story_id);
        if (empty($chapter_ids)) {
            return null;
        }

        $likes_table = function_exists('hw_table_name') ? hw_table_name('hw_chapter_likes') : '';
        if (!$likes_table) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
        $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
        $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);
        $sql = "SELECT COUNT(*) FROM {$likes_table}
            WHERE chapter_id IN ({$placeholders}) AND created_at BETWEEN %s AND %s";

        return (int) $wpdb->get_var($wpdb->prepare($sql, array_merge($chapter_ids, [$start, $end])));
    }
}

if (!function_exists('hw_ad_analytics_chapter_interaction_rows')) {
    /**
     * Per-chapter likes + comments for community diagnostics.
     *
     * @return list<array{id:int,number:int,title:string,likes:int,comments:int,total:int}>
     */
    function hw_ad_analytics_chapter_interaction_rows($story_id, $limit = 10) {
        global $wpdb;
        $story_id = absint($story_id);
        $limit = max(1, min(40, (int) $limit));
        if ($story_id <= 0 || !function_exists('hw_ad_get_story_chapter_ids_ordered')) {
            return [];
        }

        $chapter_ids = hw_ad_get_story_chapter_ids_ordered($story_id);
        if (empty($chapter_ids)) {
            return [];
        }

        $likes_map = [];
        $likes_table = function_exists('hw_table_name') ? hw_table_name('hw_chapter_likes') : '';
        if ($likes_table) {
            $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
            $rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT chapter_id, COUNT(*) AS cnt
                 FROM {$likes_table}
                 WHERE chapter_id IN ({$placeholders})
                 GROUP BY chapter_id",
                $chapter_ids
            ), ARRAY_A);
            foreach ($rows as $row) {
                $likes_map[(int) ($row['chapter_id'] ?? 0)] = (int) ($row['cnt'] ?? 0);
            }
        }

        $comments_map = [];
        $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
        $c_rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT comment_post_ID AS chapter_id, COUNT(*) AS cnt
             FROM {$wpdb->comments}
             WHERE comment_approved = '1' AND comment_post_ID IN ({$placeholders})
             GROUP BY comment_post_ID",
            $chapter_ids
        ), ARRAY_A);
        foreach ($c_rows as $row) {
            $comments_map[(int) ($row['chapter_id'] ?? 0)] = (int) ($row['cnt'] ?? 0);
        }

        $out = [];
        $num = 0;
        foreach ($chapter_ids as $cid) {
            ++$num;
            $cid = (int) $cid;
            $likes = (int) ($likes_map[$cid] ?? 0);
            $comments = (int) ($comments_map[$cid] ?? 0);
            $total = $likes + $comments;
            if ($total <= 0) {
                continue;
            }
            $out[] = [
                'id' => $cid,
                'number' => $num,
                'title' => get_the_title($cid) ?: sprintf(__('Chapter %d', 'default'), $num),
                'likes' => $likes,
                'comments' => $comments,
                'total' => $total,
            ];
        }

        usort($out, static function ($a, $b) {
            return ((int) $b['total'] <=> (int) $a['total']);
        });

        return array_slice($out, 0, $limit);
    }
}

if (!function_exists('hw_ad_analytics_story_review_rows')) {
    /**
     * Recent/helpful reviews for Reception tab.
     *
     * @return list<array{id:int,author:string,rating:float,excerpt:string,date:string,net:int}>
     */
    function hw_ad_analytics_story_review_rows($story_id, $limit = 12) {
        $story_id = absint($story_id);
        $limit = max(1, min(40, (int) $limit));
        if ($story_id <= 0) {
            return [];
        }

        $rows = [];
        foreach (hw_review_cards($story_id, $limit) as $card) {
            $user_id = (int) $card['user_id'];
            $text = trim(wp_strip_all_tags((string) $card['text']));
            $rows[] = [
                'id' => (int) $card['review_id'],
                'author' => $user_id > 0
                    ? (string) get_the_author_meta('display_name', $user_id)
                    : __('Hearthwrite Reader', 'default'),
                'rating' => (float) $card['overall'],
                'excerpt' => $text !== '' ? wp_html_excerpt($text, 160, '…') : '',
                'date' => (string) $card['date_label'],
                'net' => (int) $card['net_score'],
            ];
        }
        return $rows;
    }
}

if (!function_exists('hw_ad_analytics_previous_period_range')) {
    /**
     * @param array $range Current timeframe from hw_ad_parse_timeframe()
     * @return array<string, mixed>
     */
    function hw_ad_analytics_previous_period_range(array $range) {
        $days = max(1, (int) ($range['days'] ?? 30));
        $prev_end = max(0, (int) ($range['start'] ?? 0) - 1);
        $prev_start = $prev_end - ($days * DAY_IN_SECONDS);

        return [
            'days' => $days,
            'start' => $prev_start,
            'end' => $prev_end,
            'start_mysql' => hw_ad_ts_to_mysql($prev_start),
            'end_mysql' => hw_ad_ts_to_mysql($prev_end),
        ];
    }
}

if (!function_exists('hw_ad_analytics_kpi_delta')) {
    /**
     * @param float|int|null $current
     * @param float|int|null $previous
     */
    function hw_ad_analytics_kpi_delta($current, $previous) {
        $trend = hw_ad_analytics_trend_delta($current, $previous, '%');
        $label = (string) ($trend['label'] ?? '');
        return [
            'delta' => $label !== '' ? $label : null,
            'direction' => $trend['direction'] ?? 'flat',
        ];
    }
}

if (!function_exists('hw_ad_analytics_read_depth_display')) {
    /**
     * Avg chapters reached per reader (from tracking), expressed clearly.
     *
     * @return array{value:string,period:string,help:string}
     */
    function hw_ad_analytics_read_depth_display($story_id) {
        global $wpdb;
        $story_id = absint($story_id);
        $help = __('How far readers typically progress through your story.', 'default');
        if ($story_id <= 0) {
            return ['value' => __('N/A', 'default'), 'period' => '', 'help' => $help];
        }

        $chapter_ids = function_exists('hw_ad_get_story_chapter_ids_ordered')
            ? hw_ad_get_story_chapter_ids_ordered($story_id)
            : [];
        $chapter_count = count($chapter_ids);
        if ($chapter_count <= 0) {
            return ['value' => __('N/A', 'default'), 'period' => __('publish chapters first', 'default'), 'help' => $help];
        }

        $avg_chapters = null;
        $state_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_state') : '';
        if ($state_table) {
            $avg_chapters = $wpdb->get_var($wpdb->prepare(
                "SELECT AVG(chapter_depth) FROM (
                    SELECT COUNT(DISTINCT chapter_id) AS chapter_depth
                    FROM {$state_table}
                    WHERE story_id = %d AND chapter_id > 0
                    GROUP BY reader_key
                ) reader_depths",
                $story_id
            ));
            $avg_chapters = $avg_chapters !== null ? (float) $avg_chapters : null;
        }

        if ($avg_chapters === null || $avg_chapters <= 0) {
            $fallback = hw_ad_avg_chapters_per_reader([$story_id]);
            if ($fallback !== null && $fallback > 0) {
                $avg_chapters = min((float) $fallback, (float) $chapter_count);
            }
        }

        if ($avg_chapters !== null && $avg_chapters > 0) {
            $avg_chapters = min($avg_chapters, (float) $chapter_count);
            $depth_pct = min(100, round(($avg_chapters / max(1, $chapter_count)) * 100, 0));
            return [
                'value' => number_format_i18n($avg_chapters, 1),
                'period' => sprintf(
                    /* translators: 1: chapter count, 2: depth percent */
                    __('of %1$d chapters &middot; %2$s%% story depth', 'default'),
                    $chapter_count,
                    number_format_i18n($depth_pct, 0)
                ),
                'help' => $help,
            ];
        }

        if (metadata_exists('post', $story_id, 'hw_story_completion_rate')) {
            $rate = (float) get_post_meta($story_id, 'hw_story_completion_rate', true);
            if ($rate > 0) {
                return [
                    'value' => hw_ad_format_percent_or_na($rate, 0),
                    'period' => __('avg completion depth', 'default'),
                    'help' => $help,
                ];
            }
        }

        return ['value' => __('N/A', 'default'), 'period' => __('needs more reader sessions', 'default'), 'help' => $help];
    }
}

if (!function_exists('hw_ad_analytics_retention_value')) {
    /**
     * Multi-chapter continuation; falls back to retention meta rates when state is empty.
     *
     * @return array{value:?float,label:?string}
     */
    function hw_ad_analytics_retention_value($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return ['value' => null, 'label' => null];
        }

        $res = hw_ad_calculate_story_reader_retention($story_id);
        if (($res['value'] ?? null) !== null) {
            return ['value' => (float) $res['value'], 'label' => $res['label'] ?? null];
        }

        foreach (['hw_retention_chapter_2_rate', 'hw_retention_chapter_3_rate', 'hw_retention_chapter_5_rate'] as $meta_key) {
            if (metadata_exists('post', $story_id, $meta_key)) {
                $rate = (float) get_post_meta($story_id, $meta_key, true);
                if ($rate > 0) {
                    return ['value' => $rate, 'label' => null];
                }
            }
        }

        return ['value' => null, 'label' => $res['label'] ?? null];
    }
}

if (!function_exists('hw_ad_analytics_followers_in_range')) {
    function hw_ad_analytics_followers_in_range($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }

        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        if ($events_table) {
            $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
            $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);
            return (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$events_table}
                WHERE story_id = %d AND event_type = 'follow' AND created_at BETWEEN %s AND %s",
                $story_id,
                $start,
                $end
            ));
        }

        if (metadata_exists('post', $story_id, 'follow_count')) {
            return max(0, (int) get_post_meta($story_id, 'follow_count', true));
        }

        return null;
    }
}

if (!function_exists('hw_ad_analytics_views_in_range')) {
    function hw_ad_analytics_views_in_range($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }

        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        if ($events_table) {
            $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
            $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);
            return (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$events_table}
                WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                $story_id,
                $start,
                $end
            ));
        }

        return hw_author_dashboard_story_reads($story_id);
    }
}

if (!function_exists('hw_ad_analytics_sparkline_from_series')) {
    /**
     * @param array<int, array<string, mixed>> $series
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
                    "SELECT period_start, meta_json FROM {$table} WHERE story_id = %d ORDER BY id DESC LIMIT 20",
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
        $days = max(7, min(90, (int) ($range['days'] ?? 30)));
        $series = [];
        $step = max(1, (int) floor($days / 14));
        $has_signal = false;
        $metrics_available = ['readers' => false, 'views' => false, 'followers' => false, 'fan_score' => false];
        $metrics_historical_unavailable = ['followers' => true, 'fan_score' => true];

        for ($i = 0; $i < $days; $i += $step) {
            $day_start_ts = (int) $range['start'] + ($i * DAY_IN_SECONDS);
            $day_end_ts = min((int) $range['end'], $day_start_ts + ($step * DAY_IN_SECONDS));
            $start = hw_ad_ts_to_mysql($day_start_ts);
            $end = hw_ad_ts_to_mysql($day_end_ts);

            $readers = 0;
            $views = 0;
            $followers = 0;

            if ($events_table) {
                $readers = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT reader_key) FROM {$events_table}
                    WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                    $story_id,
                    $start,
                    $end
                ));
                $views = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$events_table}
                    WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                    $story_id,
                    $start,
                    $end
                ));
                $followers = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$events_table}
                    WHERE story_id = %d AND event_type = 'follow' AND created_at BETWEEN %s AND %s",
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

if (!function_exists('hw_ad_analytics_reader_status_snapshot')) {
    function hw_ad_analytics_reader_status_snapshot($story_id) {
        $story_id = absint($story_id);
        $defs = [
            ['key' => 'currently_reading', 'label' => __('Currently Reading', 'default'), 'meta' => 'currently_reading_count'],
            ['key' => 'want_to_read', 'label' => __('Want to Read', 'default'), 'meta' => 'want_to_read_count'],
            ['key' => 'completed', 'label' => __('Completed', 'default'), 'meta' => 'completed_count'],
            ['key' => 'on_hold', 'label' => __('Paused / On Hold', 'default'), 'meta' => 'on_hold_count'],
            ['key' => 'dropped', 'label' => __('Dropped', 'default'), 'meta' => 'dropped_count'],
        ];
        $rows = [];
        $total = 0;
        foreach ($defs as $def) {
            $count = null;
            if ($story_id > 0 && metadata_exists('post', $story_id, $def['meta'])) {
                $count = max(0, (int) get_post_meta($story_id, $def['meta'], true));
            }
            if ($count !== null) {
                $total += $count;
            }
            $rows[] = [
                'key' => $def['key'],
                'label' => $def['label'],
                'count' => $count,
                'percent' => null,
            ];
        }

        foreach ($rows as &$row) {
            if ($row['count'] !== null && $total > 0) {
                $row['percent'] = round(((float) $row['count'] / $total) * 100, 1);
            }
        }
        unset($row);

        return ['rows' => $rows, 'total' => $total > 0 ? $total : null];
    }
}

if (!function_exists('hw_ad_analytics_avg_chapters_reached_in_range')) {
    /**
     * Avg distinct chapters opened per reader in the timeframe.
     *
     * NOTE: Uses tracking events because hw_tracking_state has no timeframe dimension.
     */
    function hw_ad_analytics_avg_chapters_reached_in_range($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }

        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        if (!$events_table) {
            return null;
        }

        $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
        $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);

        $avg = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(chapter_depth) FROM (
                SELECT COUNT(DISTINCT chapter_id) AS chapter_depth
                FROM {$events_table}
                WHERE story_id = %d
                  AND event_type = 'open'
                  AND chapter_id > 0
                  AND created_at BETWEEN %s AND %s
                GROUP BY reader_key
            ) depths",
            $story_id,
            $start,
            $end
        ));

        if ($avg === null) {
            return null;
        }
        $avg = (float) $avg;
        return $avg > 0 ? $avg : null;
    }
}

if (!function_exists('hw_ad_analytics_retention_rate_in_range')) {
    /**
     * Multi-chapter continuation rate in timeframe:
     * readers who opened >=2 distinct chapters / readers who opened >=1.
     */
    function hw_ad_analytics_retention_rate_in_range($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }

        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        if (!$events_table) {
            return null;
        }

        $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
        $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);

        $totals = $wpdb->get_row($wpdb->prepare(
            "SELECT
                COUNT(*) AS readers_any,
                SUM(CASE WHEN chapter_depth >= 2 THEN 1 ELSE 0 END) AS readers_two_plus
            FROM (
                SELECT reader_key, COUNT(DISTINCT chapter_id) AS chapter_depth
                FROM {$events_table}
                WHERE story_id = %d
                  AND event_type = 'open'
                  AND chapter_id > 0
                  AND created_at BETWEEN %s AND %s
                GROUP BY reader_key
            ) depths",
            $story_id,
            $start,
            $end
        ), ARRAY_A);

        $any = isset($totals['readers_any']) ? (int) $totals['readers_any'] : 0;
        $two_plus = isset($totals['readers_two_plus']) ? (int) $totals['readers_two_plus'] : 0;
        if ($any <= 0) {
            return null;
        }

        return ($two_plus / $any) * 100;
    }
}

if (!function_exists('hw_ad_analytics_engagement_snapshot')) {
    function hw_ad_analytics_engagement_snapshot($story_id, array $range) {
        $story_id = absint($story_id);
        $story_ids = $story_id > 0 ? [$story_id] : [];

        $reviews = $story_id > 0 ? hw_ad_count_reviews_in_range($story_ids, $range) : null;
        if ($reviews === null && $story_id > 0 && metadata_exists('post', $story_id, 'review_count')) {
            $reviews = max(0, (int) get_post_meta($story_id, 'review_count', true));
        }

        $comments = $story_id > 0 ? hw_ad_analytics_count_story_comments($story_id, $range) : null;
        $likes = $story_id > 0 ? hw_ad_analytics_count_chapter_likes($story_id, $range) : null;

        $lists = null;
        if ($story_id > 0) {
            if (metadata_exists('post', $story_id, 'hw_custom_list_add_count')) {
                $lists = (int) get_post_meta($story_id, 'hw_custom_list_add_count', true);
            } elseif (metadata_exists('post', $story_id, 'list_add_count')) {
                $lists = (int) get_post_meta($story_id, 'list_add_count', true);
            }
        }

        $follows = $story_id > 0
            ? (function_exists('hw_story_public_follow_count') ? (int) hw_story_public_follow_count($story_id) : null)
            : null;
        if ($follows === null && $story_id > 0 && metadata_exists('post', $story_id, 'follow_count')) {
            $follows = (int) get_post_meta($story_id, 'follow_count', true);
        }

        $items = [
            ['key' => 'reviews', 'label' => __('Reviews', 'default'), 'count' => $reviews, 'delta' => null],
            ['key' => 'comments', 'label' => __('Comments', 'default'), 'count' => $comments, 'delta' => null],
            ['key' => 'likes', 'label' => __('Chapter Likes', 'default'), 'count' => $likes, 'delta' => null],
            ['key' => 'lists', 'label' => __('List Adds', 'default'), 'count' => $lists, 'delta' => null],
            ['key' => 'follows', 'label' => __('Follows', 'default'), 'count' => $follows, 'delta' => null],
        ];

        return $items;
    }
}


if (!function_exists('hw_ad_analytics_audience_history_provider')) {
    /**
     * Audience-history adapter for future fan/loyalty snapshots.
     *
     * TODO: wire this to a dedicated snapshot table once available.
     */
    function hw_ad_analytics_audience_history_provider($story_id, array $range) {
        $story_id = absint($story_id);
        $default = [
            'fan_health' => ['available' => false, 'series' => []],
            'loyalty_distribution' => ['available' => false, 'series' => []],
        ];
        if ($story_id <= 0) {
            return $default;
        }
        $resolved = apply_filters('hw_ad_analytics_audience_history', $default, $story_id, $range);
        if (!is_array($resolved)) {
            return $default;
        }
        return [
            'fan_health' => is_array($resolved['fan_health'] ?? null) ? $resolved['fan_health'] : $default['fan_health'],
            'loyalty_distribution' => is_array($resolved['loyalty_distribution'] ?? null) ? $resolved['loyalty_distribution'] : $default['loyalty_distribution'],
        ];
    }
}

if (!function_exists('hw_ad_analytics_fan_snapshot')) {
    function hw_ad_analytics_fan_snapshot($story_id) {
        $story_id = absint($story_id);
        $story_ids = $story_id > 0 ? [$story_id] : [];
        $fan = hw_ad_resolve_fan_score($story_ids);
        $loyalty = $story_id > 0 ? hw_ad_story_meta_float($story_id, 'hw_fan_loyalty_score') : null;
        $strength = $story_id > 0 ? hw_ad_story_meta_float($story_id, 'hw_fan_strength_score') : null;
        $community = null;
        if ($story_id > 0) {
            if (metadata_exists('post', $story_id, 'hw_community_engagement_score')) {
                $community = hw_ad_story_meta_float($story_id, 'hw_community_engagement_score');
            } elseif (metadata_exists('post', $story_id, 'hw_community_activity_score')) {
                $community = hw_ad_story_meta_float($story_id, 'hw_community_activity_score');
            }
        }
        $strong_fans = null;
        if ($story_id > 0) {
            if (metadata_exists('post', $story_id, 'hw_strong_fan_count')) {
                $strong_fans = (int) get_post_meta($story_id, 'hw_strong_fan_count', true);
            } elseif (metadata_exists('post', $story_id, 'hw_fan_counter')) {
                $strong_fans = (int) get_post_meta($story_id, 'hw_fan_counter', true);
            }
        }
        $returning = null;
        if ($story_id > 0) {
            if (metadata_exists('post', $story_id, 'hw_returning_reader_count')) {
                $returning = (int) get_post_meta($story_id, 'hw_returning_reader_count', true);
            } elseif (metadata_exists('post', $story_id, 'hw_return_7d_count')) {
                $returning = (int) get_post_meta($story_id, 'hw_return_7d_count', true);
            }
        }
        $active_after = $story_id > 0 && metadata_exists('post', $story_id, 'hw_active_after_update_count')
            ? (int) get_post_meta($story_id, 'hw_active_after_update_count', true) : null;

        return [
            'fan_score' => $fan['value'] ?? null,
            'fan_score_label' => $fan['label'] ?? hw_ad_fan_score_label($fan['value'] ?? null),
            'fan_loyalty' => $loyalty,
            'fan_strength' => $strength,
            'community_engagement' => $community,
            'strong_fans' => $strong_fans,
            'returning_readers' => $returning,
            'active_after_updates' => $active_after,
        ];
    }
}

if (!function_exists('hw_ad_analytics_rankings_snapshot')) {
    /**
     * Real discovery placements from public L2 scores + collection snapshot membership.
     *
     * @return array{
     *   scores:list<array<string,mixed>>,
     *   placements:list<array{id:string,label:string,rank_cat:string,position:?int,of:?int}>,
     *   highlight_id:string,
     *   summary:string,
     *   rankings:list
     * }
     */
    function hw_ad_analytics_rankings_snapshot($story_id) {
        $story_id = (int) $story_id;
        $defs = function_exists('hw_stats_public_family_defs') ? hw_stats_public_family_defs() : [];
        $scores = [];
        foreach ($defs as $def) {
            $meta = (string) ($def['meta'] ?? '');
            $val = ($story_id > 0 && $meta !== '') ? (float) get_post_meta($story_id, $meta, true) : 0.0;
            $scores[] = [
                'id' => (string) ($def['id'] ?? ''),
                'name' => (string) ($def['label'] ?? ''),
                'value' => round($val, 1),
                'blurb' => (string) ($def['blurb'] ?? ''),
                'on_shelf' => false,
            ];
        }
        if ($story_id > 0) {
            $scores[] = [
                'id' => 'consistency',
                'name' => __('Consistency', 'default'),
                'value' => round((float) get_post_meta($story_id, 'hw_consistency_score', true), 1),
                'blurb' => __('Last-update recency plus recent opens/completions relative to audience size.', 'default'),
                'on_shelf' => false,
            ];
        }

        $placements = [];
        $map = [
            'trending_ids' => [
                'id' => 'momentum',
                'label' => __('Trending', 'default'),
                'rank_cat' => 'momentum',
            ],
            'popular_ids' => [
                'id' => 'popular',
                'label' => __('Popular', 'default'),
                'rank_cat' => 'popular',
            ],
            'hidden_gem_ids' => [
                'id' => 'hidden_gem',
                'label' => __('Hidden Gems', 'default'),
                'rank_cat' => 'hidden_gem',
            ],
            'bingeable_ids' => [
                'id' => 'bingeable',
                'label' => __('Bingeable', 'default'),
                'rank_cat' => 'bingeable',
            ],
            'critically_acclaimed_ids' => [
                'id' => 'acclaim',
                'label' => __('Critically Acclaimed', 'default'),
                'rank_cat' => 'acclaim',
            ],
            'consistently_updated_ids' => [
                'id' => 'consistency',
                'label' => __('Consistency', 'default'),
                'rank_cat' => 'consistency',
            ],
        ];

        if ($story_id > 0 && function_exists('hw_collections_get_snapshot')) {
            $snap = hw_collections_get_snapshot();
            if (is_array($snap)) {
                foreach ($map as $key => $meta_row) {
                    $ids = array_values(array_filter(array_map('absint', (array) ($snap[$key] ?? []))));
                    $pos = array_search($story_id, $ids, true);
                    if ($pos === false) {
                        continue;
                    }
                    $placements[] = [
                        'id' => (string) $meta_row['id'],
                        'label' => (string) $meta_row['label'],
                        'rank_cat' => (string) $meta_row['rank_cat'],
                        'position' => (int) $pos + 1,
                        'of' => count($ids),
                    ];
                }
            }
        }

        $placed_ids = [];
        foreach ($placements as $p) {
            $placed_ids[(string) ($p['id'] ?? '')] = true;
        }
        foreach ($scores as &$score_row) {
            $sid = (string) ($score_row['id'] ?? '');
            $score_row['on_shelf'] = !empty($placed_ids[$sid]);
        }
        unset($score_row);

        // Prefer a shelf the story is on; else strongest L2 score.
        $highlight_id = 'momentum';
        if (!empty($placements[0]['id'])) {
            $highlight_id = (string) $placements[0]['id'];
        } elseif (!empty($scores)) {
            $best_val = -1.0;
            foreach ($scores as $score_row) {
                $v = (float) ($score_row['value'] ?? 0);
                if ($v > $best_val) {
                    $best_val = $v;
                    $highlight_id = (string) ($score_row['id'] ?? 'momentum');
                }
            }
        }

        $summary = '';
        if (!empty($placements)) {
            $summary = implode(
                ' · ',
                array_map(static function ($p) {
                    return (string) ($p['label'] ?? '');
                }, $placements)
            );
        }

        return [
            'scores' => $scores,
            'placements' => $placements,
            'highlight_id' => $highlight_id,
            'summary' => $summary,
            'rankings' => [],
        ];
    }
}

if (!function_exists('hw_ad_analytics_story_health')) {
    function hw_ad_analytics_story_health($story_id, array $metrics) {
        $story_id = (int) $story_id;
        $publish = function_exists('hw_publish_gate_story') ? hw_publish_gate_story($story_id) : null;
        $checklist = [];
        if (is_array($publish)) {
            foreach (($publish['blockers'] ?? []) as $b) {
                $checklist[] = ['level' => 'blocker', 'text' => $b];
            }
            foreach (($publish['warnings'] ?? []) as $w) {
                $checklist[] = ['level' => 'warning', 'text' => $w];
            }
            if (empty($checklist)) {
                $checklist[] = ['level' => 'ok', 'text' => __('Publishing checklist clear.', 'default')];
            }
        }

        $momentum = $metrics['momentum_score'] ?? null;
        $retention = $metrics['retention'] ?? null;
        $fan = $metrics['fan_score'] ?? null;

        $score = 0;
        $signals = 0;
        if ($momentum !== null) {
            $score += min(100, (float) $momentum);
            ++$signals;
        }
        if ($retention !== null) {
            $score += min(100, (float) $retention);
            ++$signals;
        }
        if ($fan !== null) {
            $score += min(100, (float) $fan);
            ++$signals;
        }

        $avg = $signals > 0 ? $score / $signals : null;
        if ($avg === null) {
            return [
                'status' => __('BUILDING', 'default'),
                'status_key' => 'building',
                'summary' => __('Reader data is still accumulating. Keep publishing to unlock a fuller health picture.', 'default'),
                'signals' => [__('Publish chapters to gather reader signals', 'default')],
                'publishing_checklist' => $checklist,
            ];
        }

        if ($avg >= 70) {
            $status = __('STRONG', 'default');
            $key = 'strong';
            $summary = __('Your story is performing well across momentum, retention, and audience health.', 'default');
        } elseif ($avg >= 45) {
            $status = __('STABLE', 'default');
            $key = 'stable';
            $summary = __('Performance is steady. Small updates and engagement can push growth higher.', 'default');
        } else {
            $status = __('AT RISK', 'default');
            $key = 'at_risk';
            $summary = __('Signals suggest readers need stronger hooks or more consistent updates.', 'default');
        }

        $top_signals = [];
        if ($retention !== null && $retention >= 55) {
            $top_signals[] = __('Retention is above average', 'default');
        }
        if ($fan !== null && $fan >= 50) {
            $top_signals[] = __('Fan loyalty is improving', 'default');
        }
        if ($momentum !== null && $momentum >= 55) {
            $top_signals[] = __('Momentum is positive this period', 'default');
        }
        if (empty($top_signals)) {
            $top_signals[] = __('Keep publishing to strengthen reader signals', 'default');
        }

        return [
            'status' => $status,
            'status_key' => $key,
            'summary' => $summary,
            'signals' => array_slice($top_signals, 0, 3),
            'publishing_checklist' => $checklist,
        ];
    }
}

if (!function_exists('hw_ad_analytics_build_insights')) {
    function hw_ad_analytics_build_insights($story_id, array $ctx) {
        $insights = [];
        $retention = $ctx['retention'] ?? null;
        $momentum = $ctx['momentum_score'] ?? null;
        $fan = $ctx['fan_score'] ?? null;

        if ($retention !== null && $retention >= 60) {
            $insights[] = __('Reader retention is holding above your recent baseline.', 'default');
        }
        if ($momentum !== null && $momentum >= 65) {
            $insights[] = __('Momentum improved during this period.', 'default');
        }
        if ($fan !== null && $fan >= 55) {
            $insights[] = __('Fan Score shows a healthy devoted core.', 'default');
        }

        if (empty($insights)) {
            $insights[] = __('Not enough activity yet for detailed signals. Keep publishing to unlock more.', 'default');
        }

        return array_slice($insights, 0, 3);
    }
}

if (!function_exists('hw_ad_analytics_build_recommendations')) {
    function hw_ad_analytics_build_recommendations($story_id, array $ctx) {
        $recs = [];
        $retention = $ctx['retention'] ?? null;
        $momentum = $ctx['momentum_score'] ?? null;
        $story_id = (int) $story_id;

        if ($retention !== null && $retention < 50) {
            $drop_chapter = null;
            if ($story_id > 0 && function_exists('hw_ad_analytics_chapter_dropoff_rows')) {
                $rows = hw_ad_analytics_chapter_dropoff_rows($story_id, 8);
                if (!empty($rows[0]['number'])) {
                    $drop_chapter = (int) $rows[0]['number'];
                }
            }
            if ($drop_chapter) {
                $recs[] = sprintf(
                    /* translators: %d: chapter number */
                    __('Review pacing around Chapter %d — that is where continuation weakens most.', 'default'),
                    $drop_chapter
                );
            } else {
                $recs[] = __('Review chapter pacing where readers drop off.', 'default');
            }
        }
        if ($momentum !== null && $momentum < 60) {
            $recs[] = __('Publish another chapter within 7 days to protect Momentum.', 'default');
        }

        return array_slice(array_values(array_unique($recs)), 0, 1);
    }
}

if (!function_exists('hw_ad_analytics_demo_overview_data')) {
    /**
     * Visual-only dummy data for admin demo mode â€” never persisted.
     */
    function hw_ad_analytics_demo_overview_data($story_id) {
        $story_id = absint($story_id);
        $title = $story_id > 0 ? get_the_title($story_id) : __('Demo Story', 'default');
        $seed = 'hw_analytics_demo_' . $story_id;

        $series = [];
        for ($i = 0; $i < 14; $i++) {
            $series[] = [
                'date' => mysql2date('M j', gmdate('Y-m-d H:i:s', time() - ((13 - $i) * DAY_IN_SECONDS))),
                'readers' => hw_ad_seeded_float($seed . '_r' . $i, 80, 420),
                'views' => hw_ad_seeded_float($seed . '_v' . $i, 120, 680),
                'followers' => hw_ad_seeded_float($seed . '_f' . $i, 2, 18),
                // Fan score has no historical series yet in real mode; demo keeps it only for toggle preview.
                'fan_score' => hw_ad_seeded_float($seed . '_fs' . $i, 58, 78),
                'event' => $i === 10 ? __('New chapter released', 'default') : ($i === 6 ? __('Hidden Gems placement', 'default') : ''),
                'event_type' => $i === 10 ? 'chapter' : ($i === 6 ? 'placement' : ''),
            ];
        }

        return [
            'demo' => true,
            'health' => [
                'status' => __('STRONG', 'default'),
                'status_key' => 'strong',
                'summary' => __('Demo preview &mdash; your story shows healthy momentum and reader return.', 'default'),
                'signals' => [
                    __('Retention is above average', 'default'),
                    __('Fan loyalty is improving', 'default'),
                    __('Ranking movement is positive', 'default'),
                ],
            ],
            'kpis' => [
                ['key' => 'active_readers', 'label' => __('Active Readers', 'default'), 'value' => '1,842', 'delta' => '+12.4%', 'direction' => 'up', 'period' => __('Last 30 days', 'default'), 'icon' => 'users', 'sparkline' => [12, 14, 13, 16, 18, 17, 20, 22, 21, 24, 26, 25]],
                ['key' => 'views', 'label' => __('Total Views', 'default'), 'value' => '24.6K', 'delta' => '+8.1%', 'direction' => 'up', 'period' => __('vs prior 30 days', 'default'), 'icon' => 'eye', 'sparkline' => [10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21]],
                ['key' => 'read_depth', 'label' => __('Avg Chapter Progress', 'default'), 'value' => '4.2', 'delta' => '+3.4%', 'direction' => 'up', 'period' => __('vs prior 30 days', 'default'), 'help' => __('How far readers typically progress through your story.', 'default'), 'icon' => 'book', 'sparkline' => [3, 3, 3, 4, 4, 4, 4, 5, 4, 4, 5, 5]],
                ['key' => 'retention', 'label' => __('Retention', 'default'), 'value' => '68%', 'delta' => '+3.2%', 'direction' => 'up', 'period' => __('multi-chapter continuation', 'default'), 'icon' => 'chart', 'sparkline' => [60, 61, 62, 63, 64, 65, 66, 67, 68, 68, 69, 68]],
                ['key' => 'followers', 'label' => __('Followers', 'default'), 'value' => '86', 'delta' => '+6.2%', 'direction' => 'up', 'period' => __('total followers', 'default'), 'icon' => 'users', 'sparkline' => [4, 5, 5, 6, 6, 7, 7, 8, 8, 8, 9, 9]],
                ['key' => 'comments', 'label' => __('Comments', 'default'), 'value' => '64', 'delta' => '+12.0%', 'direction' => 'up', 'period' => __('vs prior 30 days', 'default'), 'icon' => 'comment', 'sparkline' => [3, 4, 4, 5, 5, 6, 6, 7, 7, 8, 8, 9]],
            ],
            'hero_momentum' => [
                'value' => '74',
                'period' => __('0&ndash;100 discovery velocity', 'default'),
                'delta' => '+6.0%',
                'direction' => 'up',
            ],
            'unique_readers_chart' => [
                'series' => $series,
                'labels' => array_column($series, 'date'),
                'empty_message' => '',
                'default_metric' => 'readers',
                'metrics_available' => [
                    'readers' => true,
                    'views' => true,
                    'followers' => true,
                    'fan_score' => true,
                ],
                'metrics_historical_unavailable' => [
                    'followers' => false,
                    'fan_score' => false,
                ],
                'summary' => [
                    'value' => '3,241',
                    'delta' => '+14.8%',
                    'direction' => 'up',
                    'explanation' => __('Unique readers who opened your story in the last 30 days.', 'default'),
                    'source' => __('Strongest growth from discovery placements', 'default'),
                ],
            ],
            'reader_status' => [
                'rows' => [
                    ['key' => 'currently_reading', 'label' => __('Currently Reading', 'default'), 'count' => 412, 'percent' => 34.2],
                    ['key' => 'want_to_read', 'label' => __('Want to Read', 'default'), 'count' => 286, 'percent' => 23.7],
                    ['key' => 'completed', 'label' => __('Completed', 'default'), 'count' => 198, 'percent' => 16.4],
                    ['key' => 'on_hold', 'label' => __('Paused / On Hold', 'default'), 'count' => 96, 'percent' => 8.0],
                    ['key' => 'dropped', 'label' => __('Dropped', 'default'), 'count' => 64, 'percent' => 5.3],
                ],
                'total' => 1206,
            ],
            'engagement' => [
                ['key' => 'reviews', 'label' => __('Reviews', 'default'), 'count' => 18, 'delta' => '+3'],
                ['key' => 'comments', 'label' => __('Comments', 'default'), 'count' => 64, 'delta' => '+12'],
                ['key' => 'likes', 'label' => __('Chapter Likes', 'default'), 'count' => 312, 'delta' => '+28'],
                ['key' => 'lists', 'label' => __('List Adds', 'default'), 'count' => 48, 'delta' => '+5'],
                ['key' => 'follows', 'label' => __('Follows', 'default'), 'count' => 86, 'delta' => '+6'],
            ],
            'fan' => [
                'fan_score' => 72,
                'fan_score_label' => __('Devoted', 'default'),
                'fan_loyalty' => 68,
                'fan_strength' => 71,
                'community_engagement' => 59,
                'strong_fans' => 42,
                'returning_readers' => 318,
                'active_after_updates' => 96,
            ],
            'rankings' => [
                'scores' => [
                    ['id' => 'momentum', 'name' => __('Momentum', 'default'), 'value' => 74, 'on_shelf' => false],
                    ['id' => 'popular', 'name' => __('Popular', 'default'), 'value' => 61, 'on_shelf' => false],
                    ['id' => 'hidden_gem', 'name' => __('Hidden Gem', 'default'), 'value' => 82, 'on_shelf' => true],
                    ['id' => 'bingeable', 'name' => __('Bingeable', 'default'), 'value' => 69, 'on_shelf' => false],
                    ['id' => 'acclaim', 'name' => __('Critically Acclaimed', 'default'), 'value' => 71, 'on_shelf' => false],
                    ['id' => 'consistency', 'name' => __('Consistency', 'default'), 'value' => 66, 'on_shelf' => true],
                ],
                'placements' => [
                    [
                        'id' => 'hidden_gem',
                        'label' => __('Hidden Gems', 'default'),
                        'rank_cat' => 'hidden_gem',
                        'position' => 3,
                        'of' => 12,
                    ],
                    [
                        'id' => 'consistency',
                        'label' => __('Consistency', 'default'),
                        'rank_cat' => 'consistency',
                        'position' => 8,
                        'of' => 18,
                    ],
                ],
                'highlight_id' => 'hidden_gem',
                'summary' => __('Hidden Gems · Consistency', 'default'),
                'rankings' => [],
            ],
            'insights' => [
                __('Chapter 11 has the highest drop-off rate.', 'default'),
                __('Fan Score shows a healthy devoted core.', 'default'),
                __('Momentum improved during this period.', 'default'),
            ],
            'recommendations' => [
                __('Review pacing around Chapter 11 — that is where continuation weakens most.', 'default'),
            ],
            'activity' => [
                ['text' => __('+312 Readers from Hidden Gems placement', 'default'), 'icon' => 'chart'],
                ['text' => __('New Review', 'default'), 'icon' => 'star'],
                ['text' => __('Ranking Up', 'default'), 'icon' => 'target'],
                ['text' => __('New Comment', 'default'), 'icon' => 'comment'],
                ['text' => __('Chapter Milestone', 'default'), 'icon' => 'book'],
                ['text' => __('New Follower Peak', 'default'), 'icon' => 'users'],
            ],
            'story_title' => $title,
        ];
    }
}

if (!function_exists('hw_ad_get_analytics_overview_data')) {
    function hw_ad_get_analytics_overview_data($author_id, array $args = []) {
        $author_id = absint($author_id);
        $timeframe = hw_ad_parse_timeframe($args);
        $active_tab = hw_ad_analytics_active_tab_slug();
        $story_ids = hw_ad_get_author_story_ids($author_id);
        $selected_id = hw_ad_analytics_selected_story_id($author_id, $story_ids);
        $demo = hw_author_dashboard_is_demo_mode($author_id, array_merge($args, ['story_id' => $selected_id]));
        $low_data_mode = hw_ad_is_low_data_mode($author_id);

        $stories = [];
        if (function_exists('hw_ad_get_author_stories_dashboard_data')) {
            $stories_data = hw_ad_get_author_stories_dashboard_data($author_id);
            $stories = (array) ($stories_data['stories'] ?? []);
        }

        if ($demo && $selected_id > 0) {
            $demo_data = hw_ad_analytics_demo_overview_data($selected_id);
            $audience_demo = function_exists('hw_ad_analytics_demo_audience_data')
                ? hw_ad_analytics_demo_audience_data($selected_id, $timeframe)
                : ['has_data' => false];
            return array_merge($demo_data, [
                'author_id' => $author_id,
                'story_id' => $selected_id,
                'stories' => $stories,
                'timeframe' => $timeframe,
                'active_tab' => $active_tab,
                'tabs' => hw_ad_analytics_tab_definitions($active_tab),
                'audience' => $audience_demo,
            ]);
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
        $views_period = $selected_id > 0 ? hw_ad_analytics_views_in_range($selected_id, $range) : null;
        $views_prev = $selected_id > 0 ? hw_ad_analytics_views_in_range($selected_id, $prev_range) : null;
        $views_delta = hw_ad_analytics_kpi_delta($views_period, $views_prev);

        $read_depth_row = hw_ad_analytics_read_depth_display($selected_id);

        $follow_total = null;
        if ($selected_id > 0 && metadata_exists('post', $selected_id, 'follow_count')) {
            $follow_total = max(0, (int) get_post_meta($selected_id, 'follow_count', true));
        }
        $followers_period = $selected_id > 0 ? hw_ad_analytics_followers_in_range($selected_id, $range) : null;
        $followers_prev = $selected_id > 0 ? hw_ad_analytics_followers_in_range($selected_id, $prev_range) : null;
        $followers_delta = hw_ad_analytics_kpi_delta($followers_period, $followers_prev);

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
        $audience_range = function_exists('hw_audience_parse_range') ? hw_audience_parse_range($args) : $range;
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
                'delta' => (string) ($views_delta['delta'] ?? ''),
                'direction' => (string) ($views_delta['direction'] ?? 'flat'),
                'period' => $delta_period,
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
                'delta' => (string) ($followers_delta['delta'] ?? ''),
                'direction' => (string) ($followers_delta['direction'] ?? 'flat'),
                'period' => $follow_total !== null ? __('total followers', 'default') : $delta_period,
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
            'low_data' => !$has_any_metric,
            'low_data_message' => __('Limited analytics data available. Metrics will populate as readers engage with your story.', 'default'),
        ];
    }
}

if (!function_exists('hw_ad_analytics_normalize_tab_slug')) {
    /**
     * Map legacy Analytics tab slugs onto the five-tab IA.
     */
    function hw_ad_analytics_normalize_tab_slug($tab) {
        $tab = sanitize_key((string) $tab);
        $map = [
            'audience' => 'readers',
            'reading' => 'retention',
            'engagement' => 'retention',
            'content-performance' => 'chapters',
            'discovery' => 'overview',
            'ratings-reviews' => 'reception',
        ];
        if (isset($map[$tab])) {
            return $map[$tab];
        }
        $valid = ['overview', 'readers', 'retention', 'chapters', 'reception'];
        return in_array($tab, $valid, true) ? $tab : 'overview';
    }
}

if (!function_exists('hw_ad_analytics_active_tab_slug')) {
    function hw_ad_analytics_active_tab_slug() {
        $raw = null;
        if (isset($_GET['hw_analytics_tab'])) {
            $raw = sanitize_key(wp_unslash($_GET['hw_analytics_tab']));
        } elseif (isset($_GET['hw_tab'])) {
            $raw = sanitize_key(wp_unslash($_GET['hw_tab']));
        }
        $tab = $raw !== null && $raw !== '' ? $raw : 'overview';
        return hw_ad_analytics_normalize_tab_slug($tab);
    }
}

if (!function_exists('hw_ad_analytics_tab_definitions')) {
    function hw_ad_analytics_tab_definitions($active = 'overview') {
        $active = hw_ad_analytics_normalize_tab_slug($active);
        $tabs = [
            ['slug' => 'overview', 'label' => __('Overview', 'default')],
            ['slug' => 'readers', 'label' => __('Audience', 'default')],
            ['slug' => 'retention', 'label' => __('Retention', 'default')],
            ['slug' => 'chapters', 'label' => __('Chapters', 'default')],
            ['slug' => 'reception', 'label' => __('Reception', 'default')],
        ];

        foreach ($tabs as &$tab) {
            $tab['active'] = (($tab['slug'] ?? '') === $active);
        }
        unset($tab);
        return $tabs;
    }
}
