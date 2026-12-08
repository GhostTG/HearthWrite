<?php
/**
 * Author Dashboard Overview — timeframe, momentum, fan score, activity, low-data mode.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_is_low_data_mode')) {
    function hw_ad_is_low_data_mode($author_id) {
        $author_id = absint($author_id);
        if (!defined('HW_AUTHOR_DASHBOARD_LOW_DATA_MODE') || !HW_AUTHOR_DASHBOARD_LOW_DATA_MODE) {
            return false;
        }
        return user_can($author_id, 'manage_options');
    }
}

if (!function_exists('hw_ad_seeded_float')) {
    function hw_ad_seeded_float($seed, $min, $max, $decimals = 0) {
        $hash = abs(crc32((string) $seed));
        $ratio = ($hash % 10000) / 10000;
        $val = $min + ($max - $min) * $ratio;
        return $decimals > 0 ? round($val, $decimals) : (int) round($val);
    }
}

if (!function_exists('hw_ad_studio_range_days')) {
    /**
     * Single studio window allowlist. Overview and Audience both use this.
     *
     * @return list<int>
     */
    function hw_ad_studio_range_days() {
        return [30, 60, 90];
    }
}

if (!function_exists('hw_ad_studio_range_day')) {
    /**
     * @param mixed $raw
     */
    function hw_ad_studio_range_day(mixed $raw): int {
        if (is_string($raw)) {
            $raw = strtolower(trim($raw));
            if ($raw === 'all' || $raw === '0') {
                return 30;
            }
        }
        $days = absint($raw);
        if (!in_array($days, hw_ad_studio_range_days(), true)) {
            return 30;
        }
        return $days;
    }
}

if (!function_exists('hw_ad_studio_range_raw_from_args')) {
    /**
     * @param array<string,mixed> $args
     * @return mixed
     */
    function hw_ad_studio_range_raw_from_args(array $args) {
        if (array_key_exists('range_days', $args) && $args['range_days'] !== '' && $args['range_days'] !== null) {
            return $args['range_days'];
        }
        if (isset($_GET['hw_range'])) {
            $raw = wp_unslash($_GET['hw_range']);
            return is_string($raw) ? sanitize_text_field($raw) : 30;
        }
        return 30;
    }
}

if (!function_exists('hw_ad_studio_range_payload')) {
    /**
     * @return array{days:int,start:int,end:int,custom:bool,label:string,query:array<string,string>,start_mysql:string,end_mysql:string,bucket:string}
     */
    function hw_ad_studio_range_payload(int $days, int $start_ts, int $end_ts, bool $custom): array {
        $days = (int) $days;
        $start_ts = (int) $start_ts;
        $end_ts = (int) $end_ts;
        $custom = (bool) $custom;
        $label = mysql2date('M j', gmdate('Y-m-d H:i:s', $start_ts))
            . ' – '
            . mysql2date('M j, Y', gmdate('Y-m-d H:i:s', $end_ts));
        $query = ['hw_range' => (string) $days];
        if ($custom) {
            $query['hw_start'] = gmdate('Y-m-d', $start_ts);
            $query['hw_end'] = gmdate('Y-m-d', $end_ts);
        }
        return [
            'days' => $days,
            'start' => $start_ts,
            'end' => $end_ts,
            'custom' => $custom,
            'label' => $label,
            'query' => $query,
            'start_mysql' => hw_ad_ts_to_mysql($start_ts),
            'end_mysql' => hw_ad_ts_to_mysql($end_ts),
            'bucket' => 'day',
        ];
    }
}

if (!function_exists('hw_ad_studio_fixed_range')) {
    /**
     * Rolling 30/60/90 window ending now. Ignores custom hw_start / hw_end.
     *
     * @param mixed $raw
     * @return array{days:int,start:int,end:int,custom:bool,label:string,query:array<string,string>,start_mysql:string,end_mysql:string,bucket:string}
     */
    function hw_ad_studio_fixed_range(mixed $raw = 30): array {
        $days = hw_ad_studio_range_day($raw);
        $end_ts = (int) current_time('timestamp');
        $start_ts = $end_ts - ($days * DAY_IN_SECONDS);
        return hw_ad_studio_range_payload($days, $start_ts, $end_ts, false);
    }
}

if (!function_exists('hw_ad_parse_timeframe')) {
    /**
     * @return array{days:int,start:int,end:int,custom:bool,label:string,query:array,start_mysql:string,end_mysql:string,bucket:string}
     */
    function hw_ad_parse_timeframe(array $args = []) {
        $end_ts = (int) current_time('timestamp');
        $custom = false;
        $days = hw_ad_studio_range_day(hw_ad_studio_range_raw_from_args($args));

        $start_raw = !empty($args['hw_start']) ? (string) $args['hw_start'] : (isset($_GET['hw_start']) ? sanitize_text_field(wp_unslash($_GET['hw_start'])) : '');
        $end_raw = !empty($args['hw_end']) ? (string) $args['hw_end'] : (isset($_GET['hw_end']) ? sanitize_text_field(wp_unslash($_GET['hw_end'])) : '');

        if ($start_raw !== '' && $end_raw !== '') {
            $start_ts = strtotime($start_raw . ' 00:00:00');
            $end_ts_custom = strtotime($end_raw . ' 23:59:59');
            if ($start_ts && $end_ts_custom && $end_ts_custom > $start_ts) {
                $span = (int) round(($end_ts_custom - $start_ts) / DAY_IN_SECONDS);
                if ($span >= 28 && $span <= 31) {
                    $custom = true;
                    $days = 30;
                    $end_ts = $end_ts_custom;
                    $start_ts_final = $start_ts;
                } else {
                    $start_ts_final = $end_ts - ($days * DAY_IN_SECONDS);
                }
            } else {
                $start_ts_final = $end_ts - ($days * DAY_IN_SECONDS);
            }
        } else {
            $start_ts_final = $end_ts - ($days * DAY_IN_SECONDS);
        }

        if (!isset($start_ts_final)) {
            $start_ts_final = $end_ts - ($days * DAY_IN_SECONDS);
        }

        return hw_ad_studio_range_payload($days, $start_ts_final, $end_ts, $custom);
    }
}

if (!function_exists('hw_ad_ts_to_mysql')) {
    function hw_ad_ts_to_mysql($ts) {
        return gmdate('Y-m-d H:i:s', (int) $ts + ((int) get_option('gmt_offset') * HOUR_IN_SECONDS));
    }
}

if (!function_exists('hw_ad_studio_url_with_range')) {
    function hw_ad_studio_url_with_range(array $query = []) {
        $base = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        if (empty($query)) {
            return $base;
        }
        return add_query_arg($query, $base);
    }
}

if (!function_exists('hw_ad_momentum_label_from_score')) {
    function hw_ad_momentum_label_from_score($score) {
        if ($score === null || $score === '') {
            return null;
        }
        $score = (float) $score;
        if ($score >= 85) {
            return __('Surging', 'default');
        }
        if ($score >= 70) {
            return __('Strong', 'default');
        }
        if ($score >= 50) {
            return __('Rising', 'default');
        }
        if ($score >= 25) {
            return __('Building', 'default');
        }
        if ($score > 0) {
            return __('Quiet', 'default');
        }
        return null;
    }
}

if (!function_exists('hw_ad_fan_score_label')) {
    function hw_ad_fan_score_label($score) {
        if ($score === null || $score === '') {
            return null;
        }
        $score = (float) $score;
        if ($score >= 85) {
            return __('Cult Following', 'default');
        }
        if ($score >= 65) {
            return __('Devoted', 'default');
        }
        if ($score >= 40) {
            return __('Loyal', 'default');
        }
        if ($score >= 15) {
            return __('Emerging', 'default');
        }
        return __('Emerging', 'default');
    }
}

if (!function_exists('hw_ad_normalize_log_score')) {
    function hw_ad_normalize_log_score($value, $cap, $max_points = 100) {
        $value = max(0, (float) $value);
        if ($value <= 0) {
            return 0.0;
        }
        $cap = max(1.0, (float) $cap);
        return min((float) $max_points, (log10($value + 1) / log10($cap + 1)) * $max_points);
    }
}

if (!function_exists('hw_ad_calculate_story_momentum_velocity')) {
    function hw_ad_calculate_story_momentum_velocity($story_id, array $range) {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }

        $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
        $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);
        $days = max(1, (int) ($range['days'] ?? 30));

        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        $interactions_table = function_exists('hw_table_name') ? hw_table_name('hw_reader_interactions') : '';

        $opens = 0;
        $unique_readers = 0;
        $completions = 0;

        if ($events_table) {
            $opens = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$events_table} WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                $story_id,
                $start,
                $end
            ));
            $unique_readers = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT reader_key) FROM {$events_table} WHERE story_id = %d AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                $story_id,
                $start,
                $end
            ));
            $completions = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$events_table} WHERE story_id = %d AND event_type = 'completion' AND created_at BETWEEN %s AND %s",
                $story_id,
                $start,
                $end
            ));
        }

        $follows = 0;
        if ($interactions_table) {
            $follows = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$interactions_table} WHERE story_id = %d AND interaction_type = 'follow' AND updated_at BETWEEN %s AND %s",
                $story_id,
                $start,
                $end
            ));
        }

        $recent_unique_meta = (int) get_post_meta($story_id, 'hw_recent_unique_reader_count_7d', true);
        if ($unique_readers <= 0 && $recent_unique_meta > 0) {
            $unique_readers = (int) round($recent_unique_meta * ($days / 7));
        }

        $retention = hw_ad_story_meta_float($story_id, 'hw_retention_chapter_3_rate');
        if ($retention === null) {
            $retention = hw_ad_story_meta_float($story_id, 'hw_retention_chapter_5_rate');
        }
        $retention = $retention !== null ? (float) $retention : 0.0;

        $post_ids = hw_author_dashboard_get_author_content_post_ids([$story_id]);
        $engagement = 0;
        if (!empty($post_ids)) {
            $engagement = (int) get_comments([
                'post__in' => $post_ids,
                'status' => 'approve',
                'count' => true,
                'date_query' => [['column' => 'comment_date_gmt', 'after' => gmdate('Y-m-d H:i:s', (int) $range['start']), 'before' => gmdate('Y-m-d H:i:s', (int) $range['end']), 'inclusive' => true]],
            ]);
        }

        $likes_table = function_exists('hw_table_name') ? hw_table_name('hw_chapter_likes') : '';
        if ($likes_table) {
            $chapter_ids = hw_author_dashboard_get_author_content_post_ids([$story_id]);
            $chapter_ids = array_values(array_filter($chapter_ids, static function ($id) {
                return get_post_type((int) $id) === 'chapter';
            }));
            if (!empty($chapter_ids)) {
                $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
                $sql = "SELECT COUNT(*) FROM {$likes_table} WHERE chapter_id IN ({$placeholders}) AND created_at BETWEEN %s AND %s";
                $params = array_merge($chapter_ids, [$start, $end]);
                $engagement += (int) $wpdb->get_var($wpdb->prepare($sql, $params));
            }
        }

        $modified = (int) get_post_modified_time('U', false, $story_id);
        $freshness = 0.0;
        if ($modified > 0) {
            $age_days = max(0, (current_time('timestamp') - $modified) / DAY_IN_SECONDS);
            $freshness = max(0.0, 100.0 - min(100.0, $age_days * (100.0 / max(14, $days))));
        }

        $scale = max(50, $days * 20);
        $reader_growth = hw_ad_normalize_log_score($unique_readers, $scale);
        $view_velocity = hw_ad_normalize_log_score($opens, $scale * 3);
        $follow_growth = hw_ad_normalize_log_score($follows, max(10, $days / 3));
        $retention_quality = min(100.0, max(0.0, $retention));
        $engagement_depth = hw_ad_normalize_log_score($engagement + $completions, max(20, $days));
        $publish_freshness = $freshness;

        $score = (
            0.30 * $reader_growth
            + 0.20 * $view_velocity
            + 0.15 * $follow_growth
            + 0.15 * $retention_quality
            + 0.10 * $engagement_depth
            + 0.10 * $publish_freshness
        );

        if ($opens <= 0 && $unique_readers <= 0 && $follows <= 0 && $engagement <= 0 && $recent_unique_meta <= 0) {
            return null;
        }

        return round(min(100.0, max(0.0, $score)), 1);
    }
}

if (!function_exists('hw_ad_calculate_author_momentum')) {
    function hw_ad_calculate_author_momentum(array $story_ids, array $range) {
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return null;
        }

        $weighted_sum = 0.0;
        $weight = 0.0;
        foreach ($story_ids as $story_id) {
            $score = hw_ad_calculate_story_momentum_velocity($story_id, $range);
            if ($score === null) {
                continue;
            }
            $w = max(1, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
            if ($w <= 1) {
                $w = max(1, hw_author_dashboard_story_reads($story_id));
            }
            $weighted_sum += $score * $w;
            $weight += $w;
        }

        if ($weight <= 0) {
            return null;
        }
        return round($weighted_sum / $weight, 1);
    }
}

if (!function_exists('hw_story_strong_fan_share')) {
    /**
     * Share of unique readers who count as "strong fans" (0–100).
     * Gate: fewer than 10 unique readers ⇒ null (avoid tiny-sample inflation).
     *
     * @return float|null
     */
    function hw_story_strong_fan_share($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return null;
        }
        $readers = (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true);
        if ($readers < 10) {
            if (metadata_exists('post', $story_id, 'unique_views')) {
                $readers = max($readers, (int) get_post_meta($story_id, 'unique_views', true));
            }
        }
        if ($readers < 10) {
            return null;
        }
        $strong = 0;
        if (metadata_exists('post', $story_id, 'hw_strong_fan_count')) {
            $strong = max(0, (int) get_post_meta($story_id, 'hw_strong_fan_count', true));
        } elseif (metadata_exists('post', $story_id, 'hw_fan_counter')) {
            $strong = max(0, (int) get_post_meta($story_id, 'hw_fan_counter', true));
        }
        if ($strong <= 0) {
            $follows = max(0, (int) get_post_meta($story_id, 'follow_count', true));
            $completed = max(0, (int) get_post_meta($story_id, 'hw_story_completed_reader_count', true));
            $strong = max($follows, (int) round(0.5 * $follows + 0.5 * $completed));
        }
        $share = min(100.0, max(0.0, 100.0 * ($strong / max(1, $readers))));
        update_post_meta($story_id, 'hw_strong_fan_share', round($share, 2));
        return round($share, 2);
    }
}

if (!function_exists('hw_ad_calculate_fan_score_composite')) {
    /**
     * Story Fan Score (0–100): loyalty, strength, engagement, strong-fan share.
     * Strong-fan share rewards devotion density over raw traffic.
     */
    function hw_ad_calculate_fan_score_composite(array $story_ids) {
        $loyalty_sum = 0.0;
        $strength_sum = 0.0;
        $engagement_sum = 0.0;
        $share_sum = 0.0;
        $weight = 0.0;

        foreach ($story_ids as $story_id) {
            $story_id = absint($story_id);
            if ($story_id <= 0) {
                continue;
            }

            $loyalty = hw_ad_story_meta_float($story_id, 'hw_fan_loyalty_score');
            $strength = hw_ad_story_meta_float($story_id, 'hw_fan_strength_score');
            if ($loyalty === null && $strength === null) {
                continue;
            }

            $readers = max(1, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
            $followers = max(0, (int) get_post_meta($story_id, 'follow_count', true));
            $comments = max(0, (int) get_post_meta($story_id, 'hw_story_comment_count', true));
            if (!metadata_exists('post', $story_id, 'hw_story_comment_count')) {
                $post_ids = hw_author_dashboard_get_author_content_post_ids([$story_id]);
                if (!empty($post_ids)) {
                    $comments = (int) get_comments(['post__in' => $post_ids, 'status' => 'approve', 'count' => true]);
                }
            }

            $engagement = hw_ad_normalize_log_score($followers + $comments, 500);
            $share = hw_story_strong_fan_share($story_id);
            $share_val = $share !== null ? (float) $share : 0.0;

            $loyalty_sum += ($loyalty ?? 0) * $readers;
            $strength_sum += ($strength ?? 0) * $readers;
            $engagement_sum += $engagement * $readers;
            $share_sum += $share_val * $readers;
            $weight += $readers;
        }

        if ($weight <= 0) {
            return null;
        }

        $score = (
            0.35 * ($loyalty_sum / $weight)
            + 0.30 * ($strength_sum / $weight)
            + 0.20 * ($engagement_sum / $weight)
            + 0.15 * ($share_sum / $weight)
        );

        return round(min(100.0, max(0.0, $score)), 1);
    }
}

if (!function_exists('hw_ad_activity_actor_name')) {
    /** Person on an activity row: user id, else a user_N reader key, else $fallback. */
    function hw_ad_activity_actor_name(int $user_id = 0, string $reader_key = '', string $fallback = ''): string {
        $user_id = absint($user_id);
        if ($user_id <= 0 && preg_match('/^user_(\d+)$/', (string) $reader_key, $match)) {
            $user_id = (int) $match[1];
        }
        $user = $user_id > 0 ? get_userdata($user_id) : false;
        $name = $user instanceof WP_User ? trim((string) $user->display_name) : '';
        return $name !== '' ? $name : trim(wp_strip_all_tags((string) $fallback));
    }
}

if (!function_exists('hw_ad_get_recent_author_activity')) {
    /**
     * @return array<int, array{text:string,time:string,icon:string,url:string,actor:string,ts:int}>
     */
    function hw_ad_get_recent_author_activity($author_id, array $range, array $story_ids = []) {
        global $wpdb;
        $author_id = absint($author_id);
        $story_ids = !empty($story_ids) ? $story_ids : hw_ad_get_author_story_ids($author_id);
        $items = [];
        $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
        $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);

        $content_ids = hw_author_dashboard_get_author_content_post_ids($story_ids);
        if (!empty($content_ids)) {
            $comments = get_comments([
                'post__in' => $content_ids,
                'status' => 'approve',
                'number' => 12,
                'orderby' => 'comment_date_gmt',
                'order' => 'DESC',
                'date_query' => [['column' => 'comment_date_gmt', 'after' => gmdate('Y-m-d H:i:s', (int) $range['start']), 'before' => gmdate('Y-m-d H:i:s', (int) $range['end']), 'inclusive' => true]],
            ]);
            foreach ((array) $comments as $comment) {
                if (!$comment instanceof WP_Comment) {
                    continue;
                }
                $post = get_post((int) $comment->comment_post_ID);
                $post_title = $post ? get_the_title($post) : __('your content', 'default');
                $items[] = [
                    'text' => sprintf(__('New comment on %s', 'default'), $post_title),
                    'time' => human_time_diff(strtotime($comment->comment_date_gmt), current_time('timestamp', true)) . ' ' . __('ago', 'default'),
                    'icon' => 'comment',
                    'url' => get_comment_link($comment), 'actor' => hw_ad_activity_actor_name((int) $comment->user_id, '', (string) $comment->comment_author),
                    'ts' => strtotime($comment->comment_date_gmt),
                ];
            }
        }

        $interactions_table = function_exists('hw_table_name') ? hw_table_name('hw_reader_interactions') : '';
        if ($interactions_table && !empty($story_ids)) {
            $placeholders = implode(',', array_fill(0, count($story_ids), '%d'));
            $sql = "SELECT story_id, interaction_type, updated_at, user_id, reader_key FROM {$interactions_table}
                WHERE story_id IN ({$placeholders}) AND updated_at BETWEEN %s AND %s
                ORDER BY updated_at DESC LIMIT 12";
            $params = array_merge($story_ids, [$start, $end]);
            $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
            foreach ((array) $rows as $row) {
                $type = (string) ($row['interaction_type'] ?? '');
                $sid = (int) ($row['story_id'] ?? 0);
                $title = get_the_title($sid);
                $label = $type === 'follow'
                    ? sprintf(__('New follower on %s', 'default'), $title)
                    : sprintf(__('Reader activity on %s', 'default'), $title);
                $ts = strtotime((string) ($row['updated_at'] ?? ''));
                $items[] = [
                    'text' => $label,
                    'time' => $ts ? human_time_diff($ts, current_time('timestamp')) . ' ' . __('ago', 'default') : '',
                    'icon' => $type === 'follow' ? 'users' : 'heart',
                    'url' => get_permalink($sid), 'actor' => hw_ad_activity_actor_name((int) ($row['user_id'] ?? 0), (string) ($row['reader_key'] ?? '')),
                    'ts' => $ts ?: 0,
                ];
            }
        }

        $likes_table = function_exists('hw_table_name') ? hw_table_name('hw_chapter_likes') : '';
        if ($likes_table && !empty($content_ids)) {
            $chapter_ids = array_values(array_filter($content_ids, static function ($id) {
                return get_post_type((int) $id) === 'chapter';
            }));
            if (!empty($chapter_ids)) {
                $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
                $sql = "SELECT chapter_id, created_at, user_id, reader_key FROM {$likes_table}
                    WHERE chapter_id IN ({$placeholders}) AND created_at BETWEEN %s AND %s
                    ORDER BY created_at DESC LIMIT 8";
                $params = array_merge($chapter_ids, [$start, $end]);
                $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
                foreach ((array) $rows as $row) {
                    $cid = (int) ($row['chapter_id'] ?? 0);
                    $ts = strtotime((string) ($row['created_at'] ?? ''));
                    $items[] = [
                        'text' => sprintf(__('Chapter like on %s', 'default'), get_the_title($cid)),
                        'time' => $ts ? human_time_diff($ts, current_time('timestamp')) . ' ' . __('ago', 'default') : '',
                        'icon' => 'heart',
                        'url' => get_permalink($cid), 'actor' => hw_ad_activity_actor_name((int) ($row['user_id'] ?? 0), (string) ($row['reader_key'] ?? '')),
                        'ts' => $ts ?: 0,
                    ];
                }
            }
        }

        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        if ($events_table && !empty($story_ids)) {
            $placeholders = implode(',', array_fill(0, count($story_ids), '%d'));
            $sql = "SELECT story_id, event_type, created_at, reader_key FROM {$events_table}
                WHERE story_id IN ({$placeholders}) AND event_type IN ('follow','review','completion')
                AND created_at BETWEEN %s AND %s ORDER BY created_at DESC LIMIT 8";
            $params = array_merge($story_ids, [$start, $end]);
            $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
            foreach ((array) $rows as $row) {
                $type = (string) ($row['event_type'] ?? '');
                $sid = (int) ($row['story_id'] ?? 0);
                $ts = strtotime((string) ($row['created_at'] ?? ''));
                $text = $type === 'review'
                    ? sprintf(__('Review activity on %s', 'default'), get_the_title($sid))
                    : ($type === 'follow'
                        ? sprintf(__('Follow event on %s', 'default'), get_the_title($sid))
                        : sprintf(__('Chapter completion on %s', 'default'), get_the_title($sid)));
                $items[] = [
                    'text' => $text,
                    'time' => $ts ? human_time_diff($ts, current_time('timestamp')) . ' ' . __('ago', 'default') : '',
                    'icon' => $type === 'review' ? 'star' : ($type === 'follow' ? 'users' : 'chart'),
                    'url' => get_permalink($sid), 'actor' => hw_ad_activity_actor_name(0, (string) ($row['reader_key'] ?? '')),
                    'ts' => $ts ?: 0,
                ];
            }
        }

        foreach ($story_ids as $story_id) {
            $story_id = absint($story_id);
            $published = get_post_time('U', true, $story_id);
            if ($published >= (int) $range['start'] && $published <= (int) $range['end']) {
                $items[] = [
                    'text' => sprintf(__('Published story: %s', 'default'), get_the_title($story_id)),
                    'time' => human_time_diff($published, current_time('timestamp')) . ' ' . __('ago', 'default'),
                    'icon' => 'book',
                    'url' => get_permalink($story_id), 'actor' => hw_ad_activity_actor_name((int) get_post_field('post_author', $story_id)),
                    'ts' => $published,
                ];
            }
        }

        usort($items, static function ($a, $b) {
            return (int) ($b['ts'] ?? 0) <=> (int) ($a['ts'] ?? 0);
        });

        $items = array_slice($items, 0, 8);
        foreach ($items as &$item) {
            unset($item['ts']);
        }
        unset($item);

        return apply_filters('hw_ad_recent_author_activity', $items, $author_id, $range, $story_ids);
    }
}

if (!function_exists('hw_ad_build_momentum_chart_data')) {
    function hw_ad_build_momentum_chart_data(array $story_ids, array $range) {
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return ['series' => [], 'labels' => [], 'empty_message' => __('Not enough momentum data yet. Publish chapters and gather reader activity to unlock this chart.', 'default')];
        }

        global $wpdb;
        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        $days = max(7, min(90, (int) ($range['days'] ?? 30)));
        $series = [];
        $step = max(1, (int) floor($days / 12));

        for ($i = 0; $i < $days; $i += $step) {
            $day_start_ts = (int) $range['start'] + ($i * DAY_IN_SECONDS);
            $day_end_ts = min((int) $range['end'], $day_start_ts + ($step * DAY_IN_SECONDS));
            $day_range = [
                'start' => $day_start_ts,
                'end' => $day_end_ts,
                'days' => $step,
                'start_mysql' => hw_ad_ts_to_mysql($day_start_ts),
                'end_mysql' => hw_ad_ts_to_mysql($day_end_ts),
            ];

            $day_score = hw_ad_calculate_author_momentum($story_ids, $day_range);
            $readers = 0;
            $views = 0;
            $event = '';

            if ($events_table) {
                $placeholders = implode(',', array_fill(0, count($story_ids), '%d'));
                $start = $day_range['start_mysql'];
                $end = $day_range['end_mysql'];
                $views = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$events_table} WHERE story_id IN ({$placeholders}) AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                    array_merge($story_ids, [$start, $end])
                ));
                $readers = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT reader_key) FROM {$events_table} WHERE story_id IN ({$placeholders}) AND event_type = 'open' AND created_at BETWEEN %s AND %s",
                    array_merge($story_ids, [$start, $end])
                ));
                $reviews = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$events_table} WHERE story_id IN ({$placeholders}) AND event_type = 'review' AND created_at BETWEEN %s AND %s",
                    array_merge($story_ids, [$start, $end])
                ));
                if ($reviews >= 3) {
                    $event = __('Review Surge', 'default');
                } elseif ($readers >= 10) {
                    $event = __('Follower Surge', 'default');
                }
            }

            if ($day_score === null && $views <= 0) {
                continue;
            }

            $series[] = [
                'date' => mysql2date('M j', gmdate('Y-m-d H:i:s', $day_start_ts)),
                'score' => $day_score !== null ? (int) round($day_score) : 0,
                'readers' => $readers,
                'views' => $views,
                'event' => $event,
            ];
        }

        if (count($series) < 3) {
            return [
                'series' => [],
                'labels' => [],
                'empty_message' => __('Not enough momentum data yet. Publish chapters and gather reader activity to unlock this chart.', 'default'),
            ];
        }

        return [
            'series' => $series,
            'labels' => array_column($series, 'date'),
            'empty_message' => '',
        ];
    }
}

if (!function_exists('hw_ad_count_new_readers_in_range')) {
    function hw_ad_count_new_readers_in_range(array $story_ids, array $range) {
        global $wpdb;
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return null;
        }
        $events_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_events') : '';
        if (!$events_table) {
            return null;
        }
        $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
        $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);
        $placeholders = implode(',', array_fill(0, count($story_ids), '%d'));
        $sql = "SELECT COUNT(DISTINCT reader_key) FROM {$events_table}
            WHERE story_id IN ({$placeholders}) AND event_type = 'open' AND created_at BETWEEN %s AND %s";
        $count = (int) $wpdb->get_var($wpdb->prepare($sql, array_merge($story_ids, [$start, $end])));
        return $count;
    }
}

if (!function_exists('hw_ad_aggregate_follow_conversion')) {
    function hw_ad_aggregate_follow_conversion(array $story_ids) {
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return null;
        }
        $sum = 0.0;
        $weight = 0.0;
        $has_meta = false;
        foreach ($story_ids as $story_id) {
            if (!metadata_exists('post', $story_id, 'hw_follow_conversion_rate')) {
                continue;
            }
            $has_meta = true;
            $rate = (float) get_post_meta($story_id, 'hw_follow_conversion_rate', true);
            $w = max(1, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
            $sum += $rate * $w;
            $weight += $w;
        }
        if (!$has_meta || $weight <= 0) {
            return null;
        }
        return round($sum / $weight, 1);
    }
}

if (!function_exists('hw_ad_avg_chapters_per_reader')) {
    function hw_ad_avg_chapters_per_reader(array $story_ids) {
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return null;
        }
        $chapters_opened = 0;
        $readers = 0;
        $has_data = false;
        foreach ($story_ids as $story_id) {
            if (metadata_exists('post', $story_id, 'hw_total_session_chapters_opened')) {
                $has_data = true;
                $chapters_opened += max(0, (int) get_post_meta($story_id, 'hw_total_session_chapters_opened', true));
            }
            if (metadata_exists('post', $story_id, 'hw_story_unique_reader_count')) {
                $readers += max(0, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
            }
        }
        if (!$has_data || $readers <= 0) {
            return null;
        }
        return round($chapters_opened / $readers, 1);
    }
}

if (!function_exists('hw_ad_aggregate_follow_count')) {
    /**
     * @param list<int> $story_ids
     */
    function hw_ad_aggregate_follow_count(array $story_ids) {
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return null;
        }
        $total = 0;
        $has = false;
        foreach ($story_ids as $story_id) {
            if (metadata_exists('post', $story_id, 'follow_count')) {
                $has = true;
                $total += max(0, (int) get_post_meta($story_id, 'follow_count', true));
            }
        }
        return $has ? $total : null;
    }
}

if (!function_exists('hw_ad_format_hour_window')) {
    /**
     * @return string e.g. "7 PM – 9 PM"
     */
    function hw_ad_format_hour_window($hour) {
        $hour = max(0, min(23, (int) $hour));
        $end = ($hour + 2) % 24;
        $fmt = static function ($h) {
            $ampm = $h >= 12 ? 'PM' : 'AM';
            $h12 = $h % 12;
            if ($h12 === 0) {
                $h12 = 12;
            }
            return $h12 . ' ' . $ampm;
        };
        return $fmt($hour) . ' – ' . $fmt($end);
    }
}

if (!function_exists('hw_ad_insight_analytics_url')) {
    /**
     * Deep-link into Analytics for a story + workspace tab.
     *
     * @param int    $story_id
     * @param string $tab overview|audience|retention|engagement|discovery|ratings-reviews|content-performance
     * @return string
     */
    function hw_ad_insight_analytics_url($story_id, $tab = 'overview') {
        $story_id = absint($story_id);
        $tab = sanitize_key((string) $tab);
        $valid = ['overview', 'audience', 'retention', 'engagement', 'discovery', 'ratings-reviews', 'content-performance'];
        if (!in_array($tab, $valid, true)) {
            $tab = 'overview';
        }
        $query = ['hw_analytics_tab' => $tab];
        if ($story_id > 0) {
            $query['hw_story'] = $story_id;
        }
        if (function_exists('hw_ad_analytics_panel_url')) {
            return hw_ad_analytics_panel_url($query);
        }
        if (function_exists('hw_author_dashboard_panel_url')) {
            return hw_author_dashboard_panel_url('analytics', $query);
        }
        return home_url('/studio/');
    }
}

if (!function_exists('hw_ad_insight_fallback_story_id')) {
    /**
     * Prefer the author's strongest catalog story when an insight lacks a sharper target.
     *
     * @param list<int> $story_ids
     * @return int
     */
    function hw_ad_insight_fallback_story_id(array $story_ids) {
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return 0;
        }
        $best_id = (int) $story_ids[0];
        $best_readers = -1;
        foreach ($story_ids as $sid) {
            $readers = metadata_exists('post', $sid, 'hw_story_unique_reader_count')
                ? (int) get_post_meta($sid, 'hw_story_unique_reader_count', true)
                : 0;
            if ($readers > $best_readers) {
                $best_readers = $readers;
                $best_id = (int) $sid;
            }
        }
        return $best_id;
    }
}

if (!function_exists('hw_ad_build_engagement_zone_cards')) {
    /**
     * Unique Insights panel items (replaces A1 Next Actions slot).
     * One container, 3–4 rows — peak window, opportunity, plus catalog signals.
     * Each row deep-links to Analytics for the story that best explains the signal.
     *
     * @param list<int> $story_ids
     * @param array<string,mixed> $range
     * @param array<string,mixed> $metrics
     * @return list<array<string,mixed>>
     */
    function hw_ad_build_engagement_zone_cards(array $story_ids, array $range, array $metrics = []) {
        global $wpdb;
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        $fallback_story = hw_ad_insight_fallback_story_id($story_ids);

        $items = [];

        $peak_item = [
            'key' => 'peak_engagement',
            'icon' => 'clock',
            'title' => __('Peak Engagement', 'default'),
            'value' => __('Building…', 'default'),
            'note' => __('Not enough reading sessions yet to spot a peak window.', 'default'),
            'available' => false,
            'story_id' => $fallback_story,
            'analytics_tab' => 'engagement',
            'href' => hw_ad_insight_analytics_url($fallback_story, 'engagement'),
        ];
        $opp_item = [
            'key' => 'opportunity_zone',
            'icon' => 'chart',
            'title' => __('Opportunity Zone', 'default'),
            'value' => __('Building…', 'default'),
            'note' => __('Weekend vs weekday patterns unlock as more readers visit.', 'default'),
            'available' => false,
            'story_id' => $fallback_story,
            'analytics_tab' => 'content-performance',
            'href' => hw_ad_insight_analytics_url($fallback_story, 'content-performance'),
        ];

        if (!empty($story_ids) && function_exists('hw_tracking_table')) {
            $table = hw_tracking_table('hw_tracking_sessions');
            $start = (string) ($range['start_mysql'] ?? '');
            $end = (string) ($range['end_mysql'] ?? '');
            $table_ok = $table !== '' && (!function_exists('hw_tracking_table_exists') || hw_tracking_table_exists('hw_tracking_sessions'));

            if ($table_ok && $start !== '' && $end !== '') {
                $cache_key = 'hw_ad_engage_zones_v4_' . md5(implode(',', $story_ids) . '|' . $start . '|' . $end);
                $cached = get_transient($cache_key);
                if (is_array($cached) && count($cached) >= 2) {
                    $peak_item = $cached[0];
                    $opp_item = $cached[1];
                    $peak_sid = absint($peak_item['story_id'] ?? $fallback_story);
                    $opp_sid = absint($opp_item['story_id'] ?? $fallback_story);
                    $peak_item['story_id'] = $peak_sid;
                    $opp_item['story_id'] = $opp_sid;
                    $peak_item['analytics_tab'] = 'engagement';
                    $opp_item['analytics_tab'] = 'content-performance';
                    $peak_item['href'] = hw_ad_insight_analytics_url($peak_sid, 'engagement');
                    $opp_item['href'] = hw_ad_insight_analytics_url($opp_sid, 'content-performance');
                } else {
                    $placeholders = implode(',', array_fill(0, count($story_ids), '%d'));
                    $sql = "SELECT story_id,
                                   HOUR(last_activity_at) AS hr,
                                   CASE WHEN DAYOFWEEK(last_activity_at) IN (1,7) THEN 'weekend' ELSE 'weekday' END AS bucket,
                                   SUM(GREATEST(0, seconds_spent)) AS secs,
                                   COUNT(*) AS sessions
                            FROM {$table}
                            WHERE story_id IN ({$placeholders})
                              AND last_activity_at BETWEEN %s AND %s
                            GROUP BY story_id, hr, bucket";
                    $params = array_merge($story_ids, [$start, $end]);
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                    $rows = (array) $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);

                    $hour_secs = [];
                    $hour_story_secs = [];
                    $bucket_secs = ['weekday' => 0.0, 'weekend' => 0.0];
                    $story_bucket_secs = [];
                    $story_sessions = [];
                    $total_sessions = 0;
                    foreach ($rows as $row) {
                        $sid = absint($row['story_id'] ?? 0);
                        $hr = (int) ($row['hr'] ?? 0);
                        $bucket = ((string) ($row['bucket'] ?? 'weekday') === 'weekend') ? 'weekend' : 'weekday';
                        $secs = (float) ($row['secs'] ?? 0);
                        $sessions = (int) ($row['sessions'] ?? 0);
                        $hour_secs[$hr] = ($hour_secs[$hr] ?? 0) + $secs;
                        if ($sid > 0) {
                            if (!isset($hour_story_secs[$hr])) {
                                $hour_story_secs[$hr] = [];
                            }
                            $hour_story_secs[$hr][$sid] = ($hour_story_secs[$hr][$sid] ?? 0) + $secs;
                            if (!isset($story_bucket_secs[$sid])) {
                                $story_bucket_secs[$sid] = ['weekday' => 0.0, 'weekend' => 0.0];
                            }
                            $story_bucket_secs[$sid][$bucket] += $secs;
                            $story_sessions[$sid] = ($story_sessions[$sid] ?? 0) + $sessions;
                        }
                        $bucket_secs[$bucket] += $secs;
                        $total_sessions += $sessions;
                    }

                    if ($total_sessions >= 8 && !empty($hour_secs)) {
                        arsort($hour_secs);
                        reset($hour_secs);
                        $peak_hr = (int) key($hour_secs);
                        $peak_secs = (float) $hour_secs[$peak_hr];
                        $avg_secs = array_sum($hour_secs) / max(1, count($hour_secs));
                        $ratio = $avg_secs > 0 ? ($peak_secs / $avg_secs) : 1;
                        $peak_story = $fallback_story;
                        if (!empty($hour_story_secs[$peak_hr])) {
                            arsort($hour_story_secs[$peak_hr]);
                            reset($hour_story_secs[$peak_hr]);
                            $peak_story = absint(key($hour_story_secs[$peak_hr])) ?: $fallback_story;
                        }
                        $peak_item = [
                            'key' => 'peak_engagement',
                            'icon' => 'clock',
                            'title' => __('Peak Engagement', 'default'),
                            'value' => hw_ad_format_hour_window($peak_hr),
                            'note' => $ratio >= 1.4
                                ? sprintf(
                                    /* translators: %s: multiplier like 1.8x */
                                    __('Readers spend about %s longer in this window.', 'default'),
                                    number_format_i18n($ratio, 1) . '×'
                                )
                                : __('Your busiest reading window in the selected range.', 'default'),
                            'available' => true,
                            'story_id' => $peak_story,
                            'analytics_tab' => 'engagement',
                            'href' => hw_ad_insight_analytics_url($peak_story, 'engagement'),
                        ];
                    }

                    if ($total_sessions >= 8) {
                        $wd_avg = ((float) $bucket_secs['weekday']) / 5;
                        $we_avg = ((float) $bucket_secs['weekend']) / 2;
                        $opp_story = $fallback_story;
                        $best_gap = -1.0;
                        foreach ($story_bucket_secs as $sid => $buckets) {
                            $sid = absint($sid);
                            if ($sid <= 0 || ($story_sessions[$sid] ?? 0) < 4) {
                                continue;
                            }
                            $s_wd = ((float) ($buckets['weekday'] ?? 0)) / 5;
                            $s_we = ((float) ($buckets['weekend'] ?? 0)) / 2;
                            $gap = abs($s_wd - $s_we);
                            if ($gap > $best_gap) {
                                $best_gap = $gap;
                                $opp_story = $sid;
                            }
                        }

                        if ($we_avg < $wd_avg * 0.85 && $wd_avg > 0) {
                            $drop = (int) round((1 - ($we_avg / $wd_avg)) * 100);
                            $opp_item = [
                                'key' => 'opportunity_zone',
                                'icon' => 'chart',
                                'title' => __('Opportunity Zone', 'default'),
                                'value' => __('Weekends', 'default'),
                                'note' => sprintf(
                                    /* translators: %d: percent lower */
                                    __('About %d%% quieter — a strong publish window.', 'default'),
                                    max(1, $drop)
                                ),
                                'available' => true,
                                'story_id' => $opp_story,
                                'analytics_tab' => 'content-performance',
                                'href' => hw_ad_insight_analytics_url($opp_story, 'content-performance'),
                            ];
                        } elseif ($we_avg > $wd_avg * 1.15 && $we_avg > 0) {
                            $lift = (int) round((($we_avg / max(0.01, $wd_avg)) - 1) * 100);
                            $opp_item = [
                                'key' => 'opportunity_zone',
                                'icon' => 'chart',
                                'title' => __('Opportunity Zone', 'default'),
                                'value' => __('Weekends', 'default'),
                                'note' => sprintf(
                                    /* translators: %d: percent higher */
                                    __('Already ~%d%% stronger than weekdays.', 'default'),
                                    max(1, $lift)
                                ),
                                'available' => true,
                                'story_id' => $opp_story,
                                'analytics_tab' => 'content-performance',
                                'href' => hw_ad_insight_analytics_url($opp_story, 'content-performance'),
                            ];
                        } else {
                            $opp_item = [
                                'key' => 'opportunity_zone',
                                'icon' => 'chart',
                                'title' => __('Opportunity Zone', 'default'),
                                'value' => __('Midweek', 'default'),
                                'note' => __('Weekday and weekend traffic are close — consistency wins.', 'default'),
                                'available' => true,
                                'story_id' => $opp_story,
                                'analytics_tab' => 'content-performance',
                                'href' => hw_ad_insight_analytics_url($opp_story, 'content-performance'),
                            ];
                        }
                    }

                    set_transient($cache_key, [$peak_item, $opp_item], 20 * MINUTE_IN_SECONDS);
                }
            }
        }

        $items[] = $peak_item;
        $items[] = $opp_item;

        $retention = $metrics['avg_retention'] ?? null;
        $retention_story = $fallback_story;
        $retention_pick = null;
        foreach ($story_ids as $sid) {
            if (!metadata_exists('post', $sid, 'hw_story_completion_rate') && !metadata_exists('post', $sid, 'hw_retention_chapter_2_rate')) {
                continue;
            }
            $rate = metadata_exists('post', $sid, 'hw_retention_chapter_2_rate')
                ? (float) get_post_meta($sid, 'hw_retention_chapter_2_rate', true)
                : (float) get_post_meta($sid, 'hw_story_completion_rate', true);
            if ($retention_pick === null) {
                $retention_pick = $rate;
                $retention_story = (int) $sid;
                continue;
            }
            // Prefer the story that most needs (or most exemplifies) the hold signal.
            if ($retention !== null && (float) $retention < 60) {
                if ($rate < $retention_pick) {
                    $retention_pick = $rate;
                    $retention_story = (int) $sid;
                }
            } elseif ($rate > $retention_pick) {
                $retention_pick = $rate;
                $retention_story = (int) $sid;
            }
        }

        if ($retention !== null) {
            $items[] = [
                'key' => 'retention_signal',
                'icon' => 'refresh',
                'title' => __('Reader Hold', 'default'),
                'value' => hw_ad_format_percent_or_na($retention, 0),
                'note' => (float) $retention >= 60
                    ? __('Retention is holding strong across your catalog.', 'default')
                    : __('Room to improve multi-chapter hold.', 'default'),
                'available' => true,
                'story_id' => $retention_story,
                'analytics_tab' => 'retention',
                'href' => hw_ad_insight_analytics_url($retention_story, 'retention'),
            ];
        } else {
            $items[] = [
                'key' => 'retention_signal',
                'icon' => 'refresh',
                'title' => __('Reader Hold', 'default'),
                'value' => __('Building…', 'default'),
                'note' => __('Retention unlocks once readers progress through chapters.', 'default'),
                'available' => false,
                'story_id' => $retention_story,
                'analytics_tab' => 'retention',
                'href' => hw_ad_insight_analytics_url($retention_story, 'retention'),
            ];
        }

        $growth = $metrics['recent_unique_7d'] ?? null;
        if ($growth !== null && (int) $growth > 0) {
            $growth_story = $fallback_story;
            $best_growth = -1;
            foreach ($story_ids as $sid) {
                $g = metadata_exists('post', $sid, 'hw_recent_unique_reader_count_7d')
                    ? (int) get_post_meta($sid, 'hw_recent_unique_reader_count_7d', true)
                    : 0;
                if ($g > $best_growth) {
                    $best_growth = $g;
                    $growth_story = (int) $sid;
                }
            }
            $items[] = [
                'key' => 'weekly_growth',
                'icon' => 'users',
                'title' => __('This Week', 'default'),
                'value' => '+' . hw_ad_format_number_or_na($growth, true),
                'note' => __('New unique readers in the last 7 days.', 'default'),
                'available' => true,
                'story_id' => $growth_story,
                'analytics_tab' => 'audience',
                'href' => hw_ad_insight_analytics_url($growth_story, 'audience'),
            ];
        } else {
            $fan = $metrics['fan_score'] ?? null;
            $items[] = [
                'key' => 'fan_pulse',
                'icon' => 'fire',
                'title' => __('Fan Pulse', 'default'),
                'value' => $fan !== null ? (string) (int) round((float) $fan) . ' / 100' : __('Building…', 'default'),
                'note' => $fan !== null
                    ? (string) (hw_ad_fan_score_label($fan) ?: __('Devotion composite across your catalog.', 'default'))
                    : __('Fan score calibrates as loyalty signals accumulate.', 'default'),
                'available' => $fan !== null,
                'story_id' => $fallback_story,
                'analytics_tab' => 'engagement',
                'href' => hw_ad_insight_analytics_url($fallback_story, 'engagement'),
            ];
        }

        return array_slice($items, 0, 4);
    }
}

if (!function_exists('hw_ad_count_reviews_in_range')) {
    function hw_ad_count_reviews_in_range(array $story_ids, array $range) {
        global $wpdb;
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return null;
        }
        $interactions_table = function_exists('hw_table_name') ? hw_table_name('hw_reader_interactions') : '';
        if (!$interactions_table) {
            return null;
        }
        $start = $range['start_mysql'] ?? hw_ad_ts_to_mysql($range['start']);
        $end = $range['end_mysql'] ?? hw_ad_ts_to_mysql($range['end']);
        $placeholders = implode(',', array_fill(0, count($story_ids), '%d'));
        $sql = "SELECT COUNT(*) FROM {$interactions_table}
            WHERE story_id IN ({$placeholders}) AND interaction_type = 'review' AND updated_at BETWEEN %s AND %s";
        return (int) $wpdb->get_var($wpdb->prepare($sql, array_merge($story_ids, [$start, $end])));
    }
}

if (!function_exists('hw_ad_revenue_chart_values')) {
    /**
     * @param array<string, mixed> $revenue
     * @return float[]
     */
    function hw_ad_revenue_chart_values(array $revenue) {
        $chart = (array) ($revenue['chart'] ?? []);
        if (hw_ad_has_enough_series_data($chart)) {
            return array_map('floatval', $chart);
        }
        $series = (array) ($revenue['series'] ?? []);
        if (count($series) >= 3) {
            return array_map(static function ($row) {
                return (float) (is_array($row) ? ($row['value'] ?? 0) : $row);
            }, $series);
        }
        return [];
    }
}

if (!function_exists('hw_ad_generate_dummy_revenue')) {
    /**
     * Seeded revenue snapshot for admin low-data visual mode only.
     *
     * @return array<string, mixed>
     */
    function hw_ad_generate_dummy_revenue($author_id, array $range, $seed_base = '') {
        $author_id = absint($author_id);
        $range_start = (int) ($range['start'] ?? (current_time('timestamp') - (30 * DAY_IN_SECONDS)));
        $range_end = (int) ($range['end'] ?? current_time('timestamp'));
        $seed_base = $seed_base !== ''
            ? (string) $seed_base
            : ('hw_ad_rev_' . $author_id . '_' . ($range['days'] ?? 30) . '_' . gmdate('Ymd', $range_start) . '_' . gmdate('Ymd', $range_end));

        $unlock = hw_ad_seeded_float($seed_base . '_rev_unlock', 420, 920, 2);
        $tips = hw_ad_seeded_float($seed_base . '_rev_tips', 180, 520, 2);
        $ads = hw_ad_seeded_float($seed_base . '_rev_ads', 120, 380, 2);
        $members = hw_ad_seeded_float($seed_base . '_rev_members', 90, 320, 2);
        $total = round($unlock + $tips + $ads + $members, 2);
        $trend = hw_ad_seeded_float($seed_base . '_rev_trend', 8, 24, 1);

        $points = min(max(12, (int) ($range['days'] ?? 30)), 30);
        $span = max(1, $range_end - $range_start);
        $step = (int) floor($span / max(1, $points - 1));
        $series = [];
        $chart = [];
        $prev = hw_ad_seeded_float($seed_base . '_rev_chart0', 18, 42, 2);
        for ($i = 0; $i < $points; $i++) {
            $delta = hw_ad_seeded_float($seed_base . '_rev_chart' . $i, -4, 9, 2);
            $prev = max(8.0, round($prev + $delta, 2));
            $day_ts = $range_start + ($i * max(1, $step));
            $series[] = [
                'date' => gmdate('Y-m-d', $day_ts),
                'value' => $prev,
            ];
            $chart[] = (int) round($prev);
        }

        return [
            'available' => true,
            'is_dummy' => true,
            'total' => $total,
            'delta' => sprintf(
                /* translators: %s: percent */
                __('+%s%% vs previous period', 'default'),
                number_format_i18n($trend, 1)
            ),
            'trend_percent' => $trend,
            'breakdown' => [
                [
                    'label' => __('Unlock Revenue', 'default'),
                    'value' => '$' . number_format_i18n($unlock, 2),
                    'delta' => '+' . number_format_i18n(hw_ad_seeded_float($seed_base . '_rev_unlock_d', 8, 22), 0) . '%',
                ],
                [
                    'label' => __('Tip Revenue', 'default'),
                    'value' => '$' . number_format_i18n($tips, 2),
                    'delta' => '+' . number_format_i18n(hw_ad_seeded_float($seed_base . '_rev_tips_d', 6, 18), 0) . '%',
                ],
                [
                    'label' => __('Ad Revenue', 'default'),
                    'value' => '$' . number_format_i18n($ads, 2),
                    'delta' => '+' . number_format_i18n(hw_ad_seeded_float($seed_base . '_rev_ads_d', 10, 28), 0) . '%',
                ],
                [
                    'label' => __('Memberships', 'default'),
                    'value' => '$' . number_format_i18n($members, 2),
                    'delta' => '+' . number_format_i18n(hw_ad_seeded_float($seed_base . '_rev_members_d', 5, 16), 0) . '%',
                ],
            ],
            'series' => $series,
            'chart' => $chart,
            'empty_message' => '',
        ];
    }
}

if (!function_exists('hw_ad_generate_low_data_revenue')) {
    /** @deprecated Use hw_ad_generate_dummy_revenue() */
    function hw_ad_generate_low_data_revenue($author_id, array $range, $seed_base = '') {
        return hw_ad_generate_dummy_revenue($author_id, $range, $seed_base);
    }
}

if (!function_exists('hw_ad_generate_low_data_metrics')) {
    function hw_ad_generate_low_data_metrics($author_id, array $story_ids, array $range) {
        $author_id = absint($author_id);
        $seed_base = 'hw_ad_' . $author_id . '_' . implode('_', $story_ids) . '_' . ($range['days'] ?? 30);

        $total_views = hw_ad_seeded_float($seed_base . '_views', 12000, 420000);
        $total_readers = hw_ad_seeded_float($seed_base . '_readers', 800, 52000);
        $reading_hours = hw_ad_seeded_float($seed_base . '_hours', 120, 8200, 1);
        $avg_retention = hw_ad_seeded_float($seed_base . '_retention', 52, 78, 1);
        $momentum_score = hw_ad_seeded_float($seed_base . '_momentum', 48, 88, 1);
        $fan_score = hw_ad_seeded_float($seed_base . '_fan', 38, 82, 1);
        $recent_unique = hw_ad_seeded_float($seed_base . '_growth', 40, 3200);
        $revenue_total = hw_ad_seeded_float($seed_base . '_rev', 820, 2480, 2);

        $chart_series = [];
        $points_count = min(30, max(12, (int) ($range['days'] ?? 30)));
        $prev = hw_ad_seeded_float($seed_base . '_chart0', 40, 55);
        for ($i = 0; $i < $points_count; $i++) {
            $delta = hw_ad_seeded_float($seed_base . '_chart' . $i, -3, 6);
            $prev = max(20, min(95, $prev + $delta));
            $day_ts = (int) $range['start'] + ($i * DAY_IN_SECONDS);
            $event = '';
            if ($i === (int) floor($points_count * 0.35)) {
                $event = __('Chapter Release', 'default');
            } elseif ($i === (int) floor($points_count * 0.62)) {
                $event = __('Review Surge', 'default');
            } elseif ($i === (int) floor($points_count * 0.82)) {
                $event = __('Follower Surge', 'default');
            }
            $chart_series[] = [
                'date' => mysql2date('M j', gmdate('Y-m-d H:i:s', $day_ts)),
                'score' => (int) $prev,
                'readers' => hw_ad_seeded_float($seed_base . '_cr' . $i, 20, 900),
                'views' => hw_ad_seeded_float($seed_base . '_cv' . $i, 100, 4200),
                'event' => $event,
            ];
        }

        $pulse_sparklines = [];
        foreach (['readers', 'follows', 'fan_score', 'earnings'] as $pulse_key) {
            $points = [];
            $prev = hw_ad_seeded_float($seed_base . '_ps_' . $pulse_key . '_0', 8, 18);
            for ($i = 0; $i < 12; $i++) {
                $prev = max(4, min(28, $prev + hw_ad_seeded_float($seed_base . '_ps_' . $pulse_key . '_' . $i, -2, 4)));
                $points[] = (int) $prev;
            }
            $pulse_sparklines[$pulse_key] = $points;
        }

        $top_stories = [];
        foreach (array_slice($story_ids, 0, 4) as $idx => $sid) {
            $sid = absint($sid);
            $sseed = $seed_base . '_story_' . $sid;
            $top_stories[] = [
                'id' => $sid,
                'title' => get_the_title($sid) ?: sprintf(__('Story %d', 'default'), $idx + 1),
                'genre' => __('Fantasy', 'default'),
                'momentum' => hw_ad_momentum_label_from_score(hw_ad_seeded_float($sseed . '_mom', 35, 92)),
                'score' => hw_ad_seeded_float($sseed . '_mom', 35, 92),
                'retention' => hw_ad_seeded_float($sseed . '_ret', 55, 82) . '%',
                'readers' => hw_author_dashboard_format_number(hw_ad_seeded_float($sseed . '_readers', 200, 9000)),
                'views' => hw_author_dashboard_format_compact(hw_ad_seeded_float($sseed . '_views', 2000, 120000)),
                'thumb' => get_the_post_thumbnail_url($sid, 'thumbnail') ?: '',
                'url' => get_permalink($sid),
                'sparkline' => [],
            ];
        }

        $kpi_sparklines = [];
        foreach (['new_readers', 'follow_conversion', 'avg_chapters', 'reviews', 'fan_score'] as $kpi_key) {
            $points = [];
            $prev_sp = hw_ad_seeded_float($seed_base . '_ks_' . $kpi_key . '_0', 8, 18);
            for ($i = 0; $i < 12; $i++) {
                $prev_sp = max(4, min(28, $prev_sp + hw_ad_seeded_float($seed_base . '_ks_' . $kpi_key . '_' . $i, -2, 4)));
                $points[] = (int) $prev_sp;
            }
            $kpi_sparklines[$kpi_key] = $points;
        }

        return [
            'total_views' => $total_views,
            'total_readers' => $total_readers,
            'reading_hours' => $reading_hours,
            'avg_retention' => $avg_retention,
            'momentum_score' => $momentum_score,
            'fan_score' => $fan_score,
            'total_follows' => hw_ad_seeded_float($seed_base . '_follows', 200, 8000),
            'avg_chapters_per_reader' => hw_ad_seeded_float($seed_base . '_cpr', 1.4, 4.2, 1),
            'recent_unique_7d' => $recent_unique,
            'revenue_total' => $revenue_total,
            'revenue' => hw_ad_generate_dummy_revenue($author_id, $range, $seed_base),
            'pulse_sparklines' => $pulse_sparklines,
            'kpi_metrics' => [
                'new_readers' => hw_ad_seeded_float($seed_base . '_kpi_new', 120, 4200),
                'follow_conversion' => hw_ad_seeded_float($seed_base . '_kpi_follow', 4, 18, 1),
                'avg_chapters' => hw_ad_seeded_float($seed_base . '_kpi_chapters', 1.2, 4.8, 1),
                'review_count' => hw_ad_seeded_float($seed_base . '_kpi_reviews', 2, 28),
                'fan_score' => $fan_score,
            ],
            'kpi_sparklines' => $kpi_sparklines,
            'momentum_chart' => ['series' => $chart_series, 'labels' => array_column($chart_series, 'date'), 'empty_message' => ''],
            'top_stories' => $top_stories,
            'insights' => [
                __('Readers who finish Chapter 3 are more likely to follow in low-data preview mode.', 'default'),
                __('Shorter chapter lengths correlate with stronger retention in this preview.', 'default'),
                __('Consistent publishing cadence lifts momentum across your catalog.', 'default'),
            ],
            'recent_activity' => [
                [
                    'text' => sprintf(__('New review on %s', 'default'), get_the_title($story_ids[0] ?? 0) ?: __('your story', 'default')),
                    'time' => __('2 min ago', 'default'),
                    'icon' => 'star',
                    'url' => '#',
                ],
                ['text' => __('+120 new followers', 'default'), 'time' => __('1 hr ago', 'default'), 'icon' => 'users', 'url' => '#'],
                ['text' => __('Chapter like received', 'default'), 'time' => __('3 hrs ago', 'default'), 'icon' => 'heart', 'url' => '#'],
            ],
        ];
    }
}

if (!function_exists('hw_ad_build_achievements_placeholder')) {
    function hw_ad_build_achievements_placeholder() {
        return [
            'title' => __('Achievements', 'default'),
            'subtitle' => __('Milestones will unlock as your stories grow.', 'default'),
            'slots' => [
                ['label' => __('First Story', 'default'), 'next' => true],
                ['label' => __('First 100 Readers', 'default'), 'next' => false],
                ['label' => __('First Review', 'default'), 'next' => false],
                ['label' => __('Loyal Reader Base', 'default'), 'next' => false],
                ['label' => __('First Revenue Milestone', 'default'), 'next' => false],
            ],
        ];
    }
}

if (!function_exists('hw_ad_merge_low_data_gaps')) {
    /**
     * Flag low-data mode for UI banners only.
     * Never invent metrics — missing values stay null / N/A (demo toggle owns fake data).
     */
    function hw_ad_merge_low_data_gaps(array $data, $author_id, array $story_ids, array $range) {
        if (!hw_ad_is_low_data_mode($author_id)) {
            return $data;
        }
        $data['is_low_data_mode'] = true;
        return $data;
    }
}
