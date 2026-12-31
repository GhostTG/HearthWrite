<?php
/**
 * Author Dashboard — Analytics Overview SQL and database query helpers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_analytics_active_readers_for_range')) {
    /**
     * Unique readers for the selected period when tracking meta exists.
     *
     * @param int   $story_id
     * @param array<mixed> $range
     * @return mixed
     */
    function hw_ad_analytics_active_readers_for_range($story_id, array $range) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }

        $days = (int) ($range['days'] ?? 30);
        if ($days === 0 && metadata_exists('post', $story_id, 'hw_story_unique_reader_count')) {
            return max(0, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
        }
        if ($days > 0 && $days <= 7 && metadata_exists('post', $story_id, 'hw_recent_unique_reader_count_7d')) {
            return max(0, (int) get_post_meta($story_id, 'hw_recent_unique_reader_count_7d', true));
        }

        global $wpdb;
        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        if ($events_table) {
            $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
            $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);
            $count = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT reader_key) FROM %i
                WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                $events_table,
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
    /**
     * @param array<mixed> $range
     * @param mixed $story_id
     * @return mixed
     */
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
    /**
     * @param array<mixed> $range
     * @param mixed $story_id
     * @return mixed
     */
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
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN placeholders bound via array_merge.
        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i
                WHERE chapter_id IN ({$placeholders}) AND created_at BETWEEN %s AND %s",
                array_merge([$likes_table], $chapter_ids, [$start, $end])
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        return $count;
    }
}

if (!function_exists('hw_ad_analytics_chapter_interaction_rows')) {
    /**
     * Per-chapter likes + comments for community diagnostics.
     *
     * @return list<array{id:int,number:int,title:string,likes:int,comments:int,total:int}>
     * @param mixed $limit
     * @param mixed $story_id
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
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN placeholders bound via array_merge.
            $rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT chapter_id, COUNT(*) AS cnt
                 FROM %i
                 WHERE chapter_id IN ({$placeholders})
                 GROUP BY chapter_id",
                array_merge([$likes_table], $chapter_ids)
            ), ARRAY_A);
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            foreach ($rows as $row) {
                $likes_map[(int) ($row['chapter_id'] ?? 0)] = (int) ($row['cnt'] ?? 0);
            }
        }

        $comments_map = [];
        $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- dynamic IN placeholders bound via $chapter_ids.
        $c_rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT comment_post_ID AS chapter_id, COUNT(*) AS cnt
             FROM {$wpdb->comments}
             WHERE comment_approved = '1' AND comment_post_ID IN ({$placeholders})
             GROUP BY comment_post_ID",
            $chapter_ids
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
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
     * @param mixed $limit
     * @param mixed $story_id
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

if (!function_exists('hw_ad_analytics_read_depth_display')) {
    /**
     * Avg chapters reached per reader (from tracking), expressed clearly.
     *
     * @return array{value:string,period:string,help:string}
     * @param mixed $story_id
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
                'SELECT AVG(chapter_depth) FROM (
                    SELECT COUNT(DISTINCT chapter_id) AS chapter_depth
                    FROM %i
                    WHERE story_id = %d AND chapter_id > 0
                    GROUP BY reader_key
                ) reader_depths',
                $state_table,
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

if (!function_exists('hw_ad_analytics_published_chapter_numbers')) {
    /**
     * Published chapter numbers. Missing chapter_number falls back to 1-based order.
     *
     * @return array<int,true>
     */
    function hw_ad_analytics_published_chapter_numbers(int $story_id): array {
        $numbers = [];
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_ad_get_story_chapter_ids_ordered')) {
            return $numbers;
        }
        $index = 0;
        foreach (hw_ad_get_story_chapter_ids_ordered($story_id) as $chapter_id) {
            $index++;
            $num = (int) get_post_meta((int) $chapter_id, 'chapter_number', true);
            $numbers[$num > 0 ? $num : $index] = true;
        }
        return $numbers;
    }
}

if (!function_exists('hw_ad_analytics_retention_value')) {
    /**
     * Multi-chapter continuation; falls back to retention meta rates when state is empty.
     *
     * @return array{value:?float,label:?string}
     * @param mixed $story_id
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
    /**
     * @param array<mixed> $range
     * @param mixed $story_id
     * @return mixed
     */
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
                "SELECT COUNT(*) FROM %i
                WHERE story_id = %d AND event_type = 'follow' AND created_at BETWEEN %s AND %s",
                $events_table,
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
    /**
     * @param array<mixed> $range
     * @param mixed $story_id
     * @return mixed
     */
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
                "SELECT COUNT(*) FROM %i
                WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                $events_table,
                $story_id,
                $start,
                $end
            ));
        }

        return hw_author_dashboard_story_reads($story_id);
    }
}

if (!function_exists('hw_ad_analytics_avg_chapters_reached_in_range')) {
    /**
     * Avg distinct chapters opened per reader in the timeframe.
     *
     * NOTE: Uses tracking events because hw_tracking_state has no timeframe dimension.
     * @param array<mixed> $range
     * @param mixed $story_id
     * @return mixed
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
                FROM %i
                WHERE story_id = %d
                  AND event_type = 'open'
                  AND chapter_id > 0
                  AND created_at BETWEEN %s AND %s
                GROUP BY reader_key
            ) depths",
            $events_table,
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
     * @param array<mixed> $range
     * @param mixed $story_id
     * @return mixed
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
                FROM %i
                WHERE story_id = %d
                  AND event_type = 'open'
                  AND chapter_id > 0
                  AND created_at BETWEEN %s AND %s
                GROUP BY reader_key
            ) depths",
            $events_table,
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

if (!function_exists('hw_ad_analytics_rating_history')) {
    /**
     * Chronological cumulative average rating + review volume across the selected Studio range.
     * Derived from hw_story_reviews (rating_overall > 0, ordered by created_at ASC).
     *
     * @param int                 $story_id
     * @param array<string,mixed> $range
     * @return array<string,mixed>
     */
    function hw_ad_analytics_rating_history(int $story_id, array $range): array {
        $empty = [
            'points' => [],
            'current_avg' => null,
            'period_delta' => null,
            'new_in_window' => 0,
            'total_ratings' => 0,
            'all_time' => !empty($range['all_time']) || (int) ($range['days'] ?? 30) === 0,
        ];
        if ($story_id <= 0 || !function_exists('hw_review_store_table')) {
            return $empty;
        }
        global $wpdb;
        $table = hw_review_store_table();
        if (!$table || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return $empty;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT rating_overall, created_at FROM %i
             WHERE story_id = %d AND rating_overall > 0 AND created_at IS NOT NULL
             ORDER BY created_at ASC",
            $table,
            $story_id
        ), ARRAY_A);
        if (!is_array($rows) || empty($rows)) {
            return $empty;
        }

        $all_time = !empty($range['all_time']) || (int) ($range['days'] ?? 30) === 0;
        $start_ts = $all_time ? 0 : (int) ($range['start'] ?? 0);
        $end_ts = (int) ($range['end'] ?? current_time('timestamp'));

        $cum_sum = 0.0;
        $cum_cnt = 0;
        $baseline_avg = null;
        $in_window = [];

        foreach ($rows as $row) {
            $val = (float) ($row['rating_overall'] ?? 0);
            $ts = strtotime((string) ($row['created_at'] ?? ''));
            if ($val <= 0 || !$ts) {
                continue;
            }
            if ($ts > $end_ts) {
                continue;
            }
            $cum_sum += $val;
            $cum_cnt++;
            $avg = $cum_sum / $cum_cnt;

            if (!$all_time && $ts < $start_ts) {
                $baseline_avg = $avg;
                continue;
            }
            $in_window[] = [
                'ts' => $ts,
                'val' => $val,
                'avg' => $avg,
                'cum_cnt' => $cum_cnt,
            ];
        }

        if ($cum_cnt <= 0 || empty($in_window)) {
            return [
                'points' => [],
                'current_avg' => $cum_cnt > 0 ? round($cum_sum / $cum_cnt, 2) : null,
                'period_delta' => null,
                'new_in_window' => 0,
                'total_ratings' => $cum_cnt,
                'all_time' => $all_time,
            ];
        }

        $first_ts = (int) $in_window[0]['ts'];
        $span_days = max(1, (int) ceil(($end_ts - $first_ts) / DAY_IN_SECONDS));
        $bucket_fmt = ($all_time && $span_days > 180) ? 'Y-m' : (($span_days > 75) ? 'o-\WW' : 'Y-m-d');
        $label_fmt = ($bucket_fmt === 'Y-m') ? 'M Y' : 'M j';

        $buckets = [];
        foreach ($in_window as $item) {
            $key = gmdate($bucket_fmt, (int) $item['ts']);
            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    'key' => $key,
                    'label' => mysql2date($label_fmt, gmdate('Y-m-d H:i:s', (int) $item['ts'])),
                    'avg' => (float) $item['avg'],
                    'new_count' => 0,
                    'cum_count' => (int) $item['cum_cnt'],
                ];
            }
            $buckets[$key]['avg'] = round((float) $item['avg'], 2);
            $buckets[$key]['new_count']++;
            $buckets[$key]['cum_count'] = (int) $item['cum_cnt'];
        }

        $points = array_values($buckets);
        if (count($points) > 48) {
            $step = (int) ceil(count($points) / 48);
            $sampled = [];
            foreach ($points as $idx => $pt) {
                if ($idx === 0 || $idx === count($points) - 1 || ($idx % $step) === 0) {
                    $sampled[] = $pt;
                }
            }
            $points = $sampled;
        }

        $current_avg = round($cum_sum / $cum_cnt, 2);
        $delta = null;
        if (!$all_time && $baseline_avg !== null) {
            $delta = round($current_avg - $baseline_avg, 2);
        } elseif (!$all_time && count($points) >= 2) {
            $delta = round($current_avg - (float) $points[0]['avg'], 2);
        }

        return [
            'points' => $points,
            'current_avg' => $current_avg,
            'period_delta' => $delta,
            'new_in_window' => count($in_window),
            'total_ratings' => $cum_cnt,
            'all_time' => $all_time,
        ];
    }
}

if (!function_exists('hw_ad_analytics_funnel_diagnostics')) {
    /**
     * Plain-English, factual funnel diagnostics derived strictly from stored story meta.
     * Never invents metrics or triggers below minimum sample floors.
     *
     * @param int                 $story_id
     * @param array<string,mixed> $ctx
     * @return list<array{tone:string,title:string,detail:string,cta_label:string,cta_url:string}>
     */
    function hw_ad_analytics_funnel_diagnostics(int $story_id, array $ctx = []): array {
        if ($story_id <= 0) {
            return [];
        }
        $out = [];
        $manage_url = function_exists('hw_author_dashboard_tab_url')
            ? hw_author_dashboard_tab_url('manage', ['story_id' => $story_id])
            : '';
        $promo_url = function_exists('hw_author_dashboard_tab_url')
            ? hw_author_dashboard_tab_url('monetization', ['hw_mono_tab' => 'promotions'])
            : '';
        $arena_url = function_exists('hw_arena_url') ? (string) hw_arena_url() : home_url('/writing-arena/');

        $has_cover = function_exists('hw_story_has_cover') ? (bool) hw_story_has_cover($story_id) : has_post_thumbnail($story_id);
        $live_chapters = function_exists('hw_story_live_chapter_count')
            ? (int) hw_story_live_chapter_count($story_id)
            : (int) get_post_meta($story_id, 'hw_story_published_chapter_count', true);
        if (!$has_cover || $live_chapters <= 0) {
            $missing = [];
            if (!$has_cover) {
                $missing[] = __('cover art', 'default');
            }
            if ($live_chapters <= 0) {
                $missing[] = __('a published chapter', 'default');
            }
            $out[] = [
                'tone' => 'warn',
                'title' => __('Discovery gate incomplete', 'default'),
                'detail' => sprintf(
                    /* translators: %s: comma-separated missing items */
                    __('Add %s so this story qualifies for Explore and Collections shelves.', 'default'),
                    implode(__(' and ', 'default'), $missing)
                ),
                'cta_label' => __('Open Story Manager', 'default'),
                'cta_url' => $manage_url,
            ];
        }

        $views = max(0, (int) get_post_meta($story_id, 'total_views', true));
        $uniques = max(0, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
        $ret3 = (float) get_post_meta($story_id, 'hw_retention_chapter_3_rate', true);
        $follow_conv = (float) get_post_meta($story_id, 'hw_follow_conversion_rate', true);
        $recent_7d = max(0, (int) get_post_meta($story_id, 'hw_recent_unique_reader_count_7d', true));

        if ($views >= 30 && $uniques >= 0) {
            $open_rate = $views > 0 ? ($uniques / $views) : 0.0;
            if ($open_rate < 0.18) {
                $out[] = [
                    'tone' => 'info',
                    'title' => __('Low story-page to Chapter 1 conversion', 'default'),
                    'detail' => sprintf(
                        /* translators: 1: unique readers, 2: views */
                        __('%1$s readers started Chapter 1 from %2$s story views. Tightening your hook, synopsis, or cover usually lifts opens.', 'default'),
                        number_format_i18n($uniques),
                        number_format_i18n($views)
                    ),
                    'cta_label' => __('Edit story details', 'default'),
                    'cta_url' => $manage_url,
                ];
            }
        }

        if ($uniques >= 10 && $ret3 >= 0.45 && $recent_7d < 15) {
            $out[] = [
                'tone' => 'good',
                'title' => __('Strong retention, low reach', 'default'),
                'detail' => sprintf(
                    /* translators: %s: retention percentage */
                    __('%s%% of readers reach Chapter 3, but recent 7-day traffic is quiet. Share your promo card, join a Weekly Prompt, or run a genre boost.', 'default'),
                    number_format_i18n($ret3 * 100.0, 0)
                ),
                'cta_label' => $promo_url !== '' ? __('Start a promotion', 'default') : __('Join Weekly Prompt', 'default'),
                'cta_url' => $promo_url !== '' ? $promo_url : $arena_url,
            ];
        } elseif ($uniques >= 15 && $follow_conv > 0 && $follow_conv < 0.08) {
            $out[] = [
                'tone' => 'info',
                'title' => __('Readers are sampling without following', 'default'),
                'detail' => sprintf(
                    /* translators: %s: follow conversion percentage */
                    __('Follow conversion is %s%%. Consistent chapter updates and a brief author note at the end of your latest chapter help turn samplers into followers.', 'default'),
                    number_format_i18n($follow_conv * 100.0, 1)
                ),
                'cta_label' => __('Open Story Manager', 'default'),
                'cta_url' => $manage_url,
            ];
        }

        return array_slice($out, 0, 3);
    }
}

if (!function_exists('hw_ad_analytics_build_scroll_funnel')) {
    /**
     * Pure intra-chapter scroll-depth funnel builder.
     * Enforces an honest low-sample gate: returns null when opens < $min_opens (default 10).
     *
     * @return array{opens:int,p25:int,p50:int,p75:int,complete:int}|null
     */
    function hw_ad_analytics_build_scroll_funnel(
        int $opens,
        int $m25,
        int $m50,
        int $m75,
        int $complete,
        int $min_opens = 10
    ): ?array {
        $min_opens = max(1, $min_opens);
        if ($opens < $min_opens) {
            return null;
        }
        $p25 = max(0, min(100, (int) round(($m25 / $opens) * 100)));
        $p50 = max(0, min($p25, (int) round(($m50 / $opens) * 100)));
        $p75 = max(0, min($p50, (int) round(($m75 / $opens) * 100)));
        $comp = max(0, min($p75, (int) round(($complete / $opens) * 100)));

        return [
            'opens' => $opens,
            'p25' => $p25,
            'p50' => $p50,
            'p75' => $p75,
            'complete' => $comp,
        ];
    }
}

if (!function_exists('hw_ad_analytics_chapter_scroll_funnels')) {
    /**
     * Intra-chapter scroll-depth milestones (25% -> 50% -> 75% -> Complete) per published chapter.
     * Queries hw_tracking_events within $range and falls back to hw_tracking_state when milestone
     * events are absent. Chapters with < 10 opens map to null (honest low-sample gate).
     *
     * @param int                 $story_id
     * @param array<string,mixed> $range
     * @return array<int,array{id:int,number:int,title:string,opens:int,funnel:?array{opens:int,p25:int,p50:int,p75:int,complete:int}}>
     */
    function hw_ad_analytics_chapter_scroll_funnels(int $story_id, array $range = []): array {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_ad_get_story_chapter_ids_ordered')) {
            return [];
        }
        $chapter_ids = array_values(array_filter(array_map('absint', (array) hw_ad_get_story_chapter_ids_ordered($story_id))));
        if ($chapter_ids === []) {
            return [];
        }

        global $wpdb;
        $by_chapter = [];
        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        $state_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_state') : '';

        if (is_object($wpdb) && $events_table !== '') {
            $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
            $has_range = !empty($range['start']) && !empty($range['end']);
            $start = $has_range ? (string) ($range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start'])) : '';
            $end = $has_range ? (string) ($range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end'])) : '';
            $where_time = $has_range ? ' AND created_at BETWEEN %s AND %s' : '';
            $params = array_merge([$events_table, $story_id], $chapter_ids);
            if ($has_range) {
                $params[] = $start;
                $params[] = $end;
            }
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic %d IN-list built from absint($chapter_ids)
            $sql = $wpdb->prepare(
                "SELECT
                    chapter_id,
                    COUNT(DISTINCT CASE WHEN event_type = 'open' THEN reader_key ELSE NULL END) AS opens,
                    COUNT(DISTINCT CASE WHEN (event_type = 'milestone' AND event_value >= 25) OR event_type IN ('scroll_25','scroll_50','scroll_75','scroll_90','completion') THEN reader_key ELSE NULL END) AS m25,
                    COUNT(DISTINCT CASE WHEN (event_type = 'milestone' AND event_value >= 50) OR event_type IN ('scroll_50','scroll_75','scroll_90','completion') THEN reader_key ELSE NULL END) AS m50,
                    COUNT(DISTINCT CASE WHEN (event_type = 'milestone' AND event_value >= 75) OR event_type IN ('scroll_75','scroll_90','completion') THEN reader_key ELSE NULL END) AS m75,
                    COUNT(DISTINCT CASE WHEN (event_type = 'milestone' AND event_value >= 90) OR event_type IN ('scroll_90','completion') THEN reader_key ELSE NULL END) AS comp
                 FROM %i
                 WHERE story_id = %d AND chapter_id IN ({$placeholders}){$where_time}
                 GROUP BY chapter_id",
                $params
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above
            foreach ((array) $wpdb->get_results($sql, ARRAY_A) as $r) {
                $cid = absint($r['chapter_id'] ?? 0);
                if ($cid <= 0) {
                    continue;
                }
                $by_chapter[$cid] = [
                    'opens' => (int) ($r['opens'] ?? 0),
                    'm25' => (int) ($r['m25'] ?? 0),
                    'm50' => (int) ($r['m50'] ?? 0),
                    'm75' => (int) ($r['m75'] ?? 0),
                    'comp' => (int) ($r['comp'] ?? 0),
                ];
            }
        }

        // Supplement from hw_tracking_state for chapters without milestone event rows.
        if (is_object($wpdb) && $state_table !== '') {
            $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic %d IN-list built from absint($chapter_ids)
            $sql = $wpdb->prepare(
                "SELECT
                    chapter_id,
                    COUNT(DISTINCT reader_key) AS opens,
                    SUM(CASE WHEN milestone_reached >= 25 OR completed = 1 THEN 1 ELSE 0 END) AS m25,
                    SUM(CASE WHEN milestone_reached >= 50 OR completed = 1 THEN 1 ELSE 0 END) AS m50,
                    SUM(CASE WHEN milestone_reached >= 75 OR completed = 1 THEN 1 ELSE 0 END) AS m75,
                    SUM(CASE WHEN milestone_reached >= 90 OR completed = 1 THEN 1 ELSE 0 END) AS comp
                 FROM %i
                 WHERE story_id = %d AND chapter_id IN ({$placeholders})
                 GROUP BY chapter_id",
                array_merge([$state_table, $story_id], $chapter_ids)
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above
            foreach ((array) $wpdb->get_results($sql, ARRAY_A) as $r) {
                $cid = absint($r['chapter_id'] ?? 0);
                if ($cid <= 0) {
                    continue;
                }
                if (!isset($by_chapter[$cid]) || ($by_chapter[$cid]['m25'] === 0 && (int) ($r['m25'] ?? 0) > 0)) {
                    $by_chapter[$cid] = [
                        'opens' => max((int) ($by_chapter[$cid]['opens'] ?? 0), (int) ($r['opens'] ?? 0)),
                        'm25' => (int) ($r['m25'] ?? 0),
                        'm50' => (int) ($r['m50'] ?? 0),
                        'm75' => (int) ($r['m75'] ?? 0),
                        'comp' => (int) ($r['comp'] ?? 0),
                    ];
                }
            }
        }

        $out = [];
        $num = 0;
        foreach ($chapter_ids as $cid) {
            ++$num;
            $raw = $by_chapter[$cid] ?? ['opens' => 0, 'm25' => 0, 'm50' => 0, 'm75' => 0, 'comp' => 0];
            $out[$cid] = [
                'id' => $cid,
                'number' => $num,
                'title' => (string) (get_the_title($cid) ?: sprintf(__('Chapter %d', 'default'), $num)),
                'opens' => (int) $raw['opens'],
                'funnel' => hw_ad_analytics_build_scroll_funnel(
                    (int) $raw['opens'],
                    (int) $raw['m25'],
                    (int) $raw['m50'],
                    (int) $raw['m75'],
                    (int) $raw['comp'],
                    10
                ),
            ];
        }
        return $out;
    }
}
