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
        if ($days <= 7 && metadata_exists('post', $story_id, 'hw_recent_unique_reader_count_7d')) {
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
