<?php
/**
 * Author Dashboard — data reliability, retention, fan score, audit helpers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_confidence_label')) {
    function hw_ad_confidence_label($confidence) {
        $map = [
            'high' => __('Verified', 'default'),
            'medium' => __('Estimated', 'default'),
            'low' => __('Partial data', 'default'),
            'unavailable' => __('Not enough data', 'default'),
        ];
        return $map[$confidence] ?? '';
    }
}

if (!function_exists('hw_ad_get_story_chapter_ids_ordered')) {
    function hw_ad_get_story_chapter_ids_ordered($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [];
        }
        $query = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'orderby' => 'date',
            'order' => 'ASC',
            'no_found_rows' => true,
            'meta_query' => [
                [
                    'key' => 'story',
                    'value' => $story_id,
                    'compare' => '=',
                ],
            ],
        ]);
        return array_values(array_map('absint', (array) ($query->posts ?? [])));
    }
}

if (!function_exists('hw_ad_calculate_story_reader_retention')) {
    /**
     * Multi-chapter reader continuation from tracking tables.
     *
     * @return array{value:?float,label:?string,confidence:string,source:string,reason:string}
     */
    function hw_ad_calculate_story_reader_retention($story_id) {
        global $wpdb;
        $story_id = absint($story_id);
        $chapter_ids = hw_ad_get_story_chapter_ids_ordered($story_id);
        $chapter_count = count($chapter_ids);

        if ($chapter_count === 0) {
            return [
                'value' => null,
                'label' => null,
                'confidence' => 'unavailable',
                'source' => '',
                'reason' => __('No published chapters', 'default'),
            ];
        }

        if ($chapter_count === 1) {
            return [
                'value' => null,
                'label' => __('Needs 2+ chapters', 'default'),
                'confidence' => 'unavailable',
                'source' => 'chapter_count',
                'reason' => __('Single-chapter stories need another chapter for retention.', 'default'),
            ];
        }

        $state_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_state') : '';
        if ($state_table) {
            $total_started = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(DISTINCT reader_key) FROM %i
                WHERE story_id = %d AND chapter_id > 0 AND opened_at IS NOT NULL',
                $state_table,
                $story_id
            ));

            if ($total_started > 0) {
                $retained = (int) $wpdb->get_var($wpdb->prepare(
                    'SELECT COUNT(*) FROM (
                        SELECT reader_key FROM %i
                        WHERE story_id = %d AND chapter_id > 0 AND opened_at IS NOT NULL
                        GROUP BY reader_key
                        HAVING COUNT(DISTINCT chapter_id) >= 2
                           OR MAX(completed) >= 1
                    ) retained',
                    $state_table,
                    $story_id
                ));

                $rate = round(($retained / $total_started) * 100, 1);
                return [
                    'value' => $rate,
                    'label' => null,
                    'confidence' => 'high',
                    'source' => 'hw_tracking_state',
                    'reason' => '',
                ];
            }
        }

        $base = metadata_exists('post', $story_id, 'hw_retention_chapter_1_count')
            ? (int) get_post_meta($story_id, 'hw_retention_chapter_1_count', true)
            : 0;

        if ($base > 0) {
            $retained_count = (int) get_post_meta($story_id, 'hw_retention_chapter_2_count', true);
            if ($retained_count <= 0) {
                $retained_count = (int) get_post_meta($story_id, 'hw_retention_chapter_3_count', true);
            }
            if ($retained_count > 0) {
                $rate = round(($retained_count / $base) * 100, 1);
                return [
                    'value' => $rate,
                    'label' => null,
                    'confidence' => 'medium',
                    'source' => 'story_meta_retention_marks',
                    'reason' => '',
                ];
            }
        }

        return [
            'value' => null,
            'label' => null,
            'confidence' => 'unavailable',
            'source' => '',
            'reason' => __('Not enough reader retention data yet', 'default'),
        ];
    }
}

if (!function_exists('hw_ad_format_retention_display')) {
    function hw_ad_format_retention_display(array $retention) {
        if (!empty($retention['label'])) {
            return (string) $retention['label'];
        }
        if (($retention['value'] ?? null) === null) {
            return __('N/A', 'default');
        }
        return hw_ad_format_percent_or_na($retention['value'], 0);
    }
}

if (!function_exists('hw_ad_aggregate_author_retention')) {
    function hw_ad_aggregate_author_retention(array $story_ids) {
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return [
                'value' => null,
                'label' => null,
                'confidence' => 'unavailable',
                'source' => '',
                'reason' => __('No stories', 'default'),
            ];
        }

        $weighted_sum = 0.0;
        $weight = 0.0;
        $best_confidence = 'unavailable';

        foreach ($story_ids as $story_id) {
            $ret = hw_ad_calculate_story_reader_retention($story_id);
            if (($ret['value'] ?? null) === null) {
                continue;
            }
            $w = max(1, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
            $weighted_sum += (float) $ret['value'] * $w;
            $weight += $w;
            if ($ret['confidence'] === 'high') {
                $best_confidence = 'high';
            } elseif ($ret['confidence'] === 'medium' && $best_confidence !== 'high') {
                $best_confidence = 'medium';
            } elseif ($ret['confidence'] === 'low' && $best_confidence === 'unavailable') {
                $best_confidence = 'low';
            }
        }

        if ($weight <= 0) {
            return [
                'value' => null,
                'label' => null,
                'confidence' => 'unavailable',
                'source' => '',
                'reason' => __('Not enough reader retention data yet', 'default'),
            ];
        }

        return [
            'value' => round($weighted_sum / $weight, 1),
            'label' => null,
            'confidence' => $best_confidence,
            'source' => 'aggregated_story_retention',
            'reason' => '',
        ];
    }
}

if (!function_exists('hw_ad_resolve_fan_score')) {
    /**
     * Fan metrics are stored 0–100 per HearthWriteMetricsEngine (hw_score_to_stored).
     *
     * @return array{value:?float,label:?string,confidence:string,source:string,scale:string,reason:string}
     */
    function hw_ad_resolve_fan_score(array $story_ids) {
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return [
                'value' => null,
                'label' => __('Not calibrated', 'default'),
                'confidence' => 'unavailable',
                'source' => '',
                'scale' => '0-100',
                'reason' => __('No stories', 'default'),
            ];
        }

        $loyalty_sum = 0.0;
        $strength_sum = 0.0;
        $activity_sum = 0.0;
        $weight = 0.0;
        $has_any = false;

        foreach ($story_ids as $story_id) {
            $loyalty = hw_ad_story_meta_float($story_id, 'hw_fan_loyalty_score');
            $strength = hw_ad_story_meta_float($story_id, 'hw_fan_strength_score');
            $activity = hw_ad_story_meta_float($story_id, 'hw_community_activity_score');

            if ($loyalty === null && $strength === null && $activity === null) {
                continue;
            }

            $has_any = true;
            $w = max(1, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
            $composite = (
                0.40 * ($loyalty ?? 0)
                + 0.35 * ($strength ?? 0)
                + 0.25 * ($activity ?? 0)
            );
            $loyalty_sum += ($loyalty ?? 0) * $w;
            $strength_sum += ($strength ?? 0) * $w;
            $activity_sum += ($activity ?? 0) * $w;
            $weight += $w;
        }

        if (!$has_any || $weight <= 0) {
            return [
                'value' => null,
                'label' => __('Not calibrated', 'default'),
                'confidence' => 'unavailable',
                'source' => '',
                'scale' => '0-100',
                'reason' => __('Fan metrics have not been calculated for your catalog yet.', 'default'),
            ];
        }

        $score = round(
            0.40 * ($loyalty_sum / $weight)
            + 0.35 * ($strength_sum / $weight)
            + 0.25 * ($activity_sum / $weight),
            1
        );

        $readers_total = 0;
        foreach ($story_ids as $story_id) {
            $readers_total += max(0, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
        }

        $confidence = $readers_total >= 25 ? 'high' : ($readers_total >= 5 ? 'medium' : 'low');

        return [
            'value' => min(100.0, max(0.0, $score)),
            'label' => hw_ad_fan_score_label($score),
            'confidence' => $confidence,
            'source' => 'hw_fan_loyalty_score,hw_fan_strength_score,hw_community_activity_score',
            'scale' => '0-100',
            'reason' => '',
        ];
    }
}

if (!function_exists('hw_ad_validate_dashboard_data_sources')) {
    /**
     * @return array<string, array<string, mixed>>
     */
    function hw_ad_validate_dashboard_data_sources($author_id, array $args = []) {
        $author_id = absint($author_id);
        $timeframe = hw_ad_parse_timeframe($args);
        $story_ids = hw_ad_get_author_story_ids($author_id);
        $metrics = hw_ad_aggregate_author_metrics($story_ids, $author_id);
        $retention = hw_ad_aggregate_author_retention($story_ids);
        $momentum = hw_ad_calculate_author_momentum($story_ids, $timeframe);
        $fan = hw_ad_resolve_fan_score($story_ids);
        $revenue = hw_author_dashboard_get_total_revenue($story_ids);

        $views_conf = ($metrics['total_views'] ?? null) !== null && (int) $metrics['total_views'] > 0 ? 'high' : 'unavailable';
        $readers_conf = ($metrics['total_readers'] ?? null) !== null && (int) $metrics['total_readers'] > 0 ? 'high' : 'unavailable';
        $hours_conf = ($metrics['reading_hours'] ?? null) !== null ? 'high' : 'unavailable';

        return [
            'total_views' => [
                'value' => $metrics['total_views'],
                'source' => 'post_meta:total_views',
                'confidence' => $views_conf,
                'reason' => $views_conf === 'unavailable' ? __('No view counts recorded yet', 'default') : '',
            ],
            'total_readers' => [
                'value' => $metrics['total_readers'],
                'source' => 'hw_tracking_marks:COUNT(DISTINCT reader_key)',
                'confidence' => $readers_conf,
                'reason' => $readers_conf === 'unavailable' ? __('No unique reader counts yet', 'default') : '',
            ],
            'reading_hours' => [
                'value' => $metrics['reading_hours'],
                'source' => 'post_meta:hw_total_time_spent_seconds',
                'confidence' => $hours_conf,
                'reason' => $hours_conf === 'unavailable' ? __('No reading time tracked yet', 'default') : '',
            ],
            'reader_retention' => array_merge($retention, [
                'source' => $retention['source'] ?: 'hw_tracking_state',
            ]),
            'momentum_score' => [
                'value' => $momentum,
                'source' => 'hw_tracking_events + engagement (recent window)',
                'confidence' => $momentum !== null ? 'medium' : 'unavailable',
                'reason' => $momentum === null ? __('Not enough recent activity for momentum', 'default') : '',
            ],
            'fan_score' => $fan,
            'revenue' => [
                'value' => $revenue > 0 ? $revenue : null,
                'source' => 'hw_author_dashboard_get_total_revenue',
                'confidence' => $revenue > 0 ? 'medium' : 'unavailable',
                'reason' => $revenue <= 0 ? __('No revenue data yet', 'default') : '',
            ],
            'recent_activity' => [
                'value' => null,
                'source' => 'hw_ad_get_recent_author_activity',
                'confidence' => function_exists('hw_tracking_table') ? 'medium' : 'low',
                'reason' => '',
            ],
            'top_stories' => [
                'value' => null,
                'source' => 'story meta + hw_ad_calculate_story_reader_retention',
                'confidence' => !empty($story_ids) ? 'medium' : 'unavailable',
                'reason' => empty($story_ids) ? __('No stories', 'default') : '',
            ],
        ];
    }
}
