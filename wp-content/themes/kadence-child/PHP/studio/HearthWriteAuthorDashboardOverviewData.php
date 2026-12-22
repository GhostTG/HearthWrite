<?php
/**
 * Author Dashboard Overview — real data assembly + display helpers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_get_author_story_ids')) {
    function hw_ad_get_author_story_ids($author_id) {
        return hw_author_dashboard_get_author_story_ids($author_id);
    }
}

if (!function_exists('hw_author_dashboard_is_demo_mode')) {
    function hw_author_dashboard_is_demo_mode($author_id, array $args = []) {
        if (!empty($args['demo_mode'])) {
            return true;
        }
        return (bool) apply_filters('hw_author_dashboard_demo_mode', false, $author_id, $args);
    }
}

if (!function_exists('hw_ad_format_number_or_na')) {
    function hw_ad_format_number_or_na($value, $zero_is_valid = true) {
        if ($value === null || $value === '') {
            return __('N/A', 'default');
        }
        $num = (float) $value;
        if (!$zero_is_valid && $num <= 0) {
            return __('N/A', 'default');
        }
        return hw_author_dashboard_format_number((int) round($num));
    }
}

if (!function_exists('hw_ad_format_percent_or_na')) {
    function hw_ad_format_percent_or_na($value, $decimals = 0) {
        if ($value === null || $value === '') {
            return __('N/A', 'default');
        }
        $num = (float) $value;
        if ($num < 0) {
            return __('N/A', 'default');
        }
        return number_format_i18n($num, $decimals) . '%';
    }
}

if (!function_exists('hw_ad_format_currency_or_na')) {
    function hw_ad_format_currency_or_na($value) {
        if ($value === null || $value === '') {
            return __('N/A', 'default');
        }
        $num = (float) $value;
        if ($num <= 0) {
            return __('N/A', 'default');
        }
        return '$' . number_format_i18n($num, 0);
    }
}

if (!function_exists('hw_ad_format_trend_or_na')) {
    function hw_ad_format_trend_or_na($value) {
        if ($value === null || $value === '') {
            return null;
        }
        return (string) $value;
    }
}

if (!function_exists('hw_ad_has_enough_series_data')) {
    function hw_ad_has_enough_series_data($series, $min_points = 3) {
        if (!is_array($series) || count($series) < $min_points) {
            return false;
        }
        $numeric = array_filter(array_map('floatval', $series), static function ($v) {
            return $v > 0;
        });
        return count($numeric) >= $min_points;
    }
}

if (!function_exists('hw_ad_story_meta_float')) {
    function hw_ad_story_meta_float($story_id, $key) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !metadata_exists('post', $story_id, $key)) {
            return null;
        }
        $val = get_post_meta($story_id, $key, true);
        if ($val === '' || $val === null || !is_numeric($val)) {
            return null;
        }
        return (float) $val;
    }
}

if (!function_exists('hw_ad_count_distinct_catalog_readers')) {
    /**
     * Distinct readers across an author's stories (not a sum of per-story uniques).
     *
     * @param list<int> $story_ids
     * @param int       $author_id Unused; kept for call-site compatibility.
     * @return int|null Null when tracking marks are unavailable.
     */
    function hw_ad_count_distinct_catalog_readers(array $story_ids, $author_id = 0) {
        global $wpdb;
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        unset($author_id);
        if (empty($story_ids) || !function_exists('hw_tracking_table')) {
            return null;
        }
        $marks = hw_tracking_table('hw_tracking_marks');
        if ($marks === '') {
            return null;
        }
        $placeholders = implode(',', array_fill(0, count($story_ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN placeholders bound via array_merge.
        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT reader_key) FROM %i
                WHERE mark_type = 'hw_story_unique_reader_keys'
                  AND story_id IN ({$placeholders})
                  AND reader_key <> ''",
                array_merge([$marks], $story_ids)
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        return max(0, $count);
    }
}

if (!function_exists('hw_ad_count_distinct_catalog_readers_recent')) {
    /**
     * Distinct open-event readers in the last N days across stories.
     *
     * @param list<int> $story_ids
     * @param int       $author_id Unused; kept for call-site compatibility.
     * @param int       $days
     * @return int|null
     */
    function hw_ad_count_distinct_catalog_readers_recent(array $story_ids, $author_id = 0, $days = 7) {
        global $wpdb;
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        $days = max(1, (int) $days);
        unset($author_id);
        if (empty($story_ids) || !function_exists('hw_tracking_table')) {
            return null;
        }
        $events = hw_tracking_table('hw_tracking_events');
        if ($events === '') {
            return null;
        }
        $placeholders = implode(',', array_fill(0, count($story_ids), '%d'));
        $now = function_exists('hw_tracking_t2m') && function_exists('hw_tracking_now')
            ? hw_tracking_t2m(hw_tracking_now())
            : current_time('mysql');
        $params = array_merge([$events], $story_ids, [$now, $days]);
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN placeholders bound via $params.
        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT reader_key) FROM %i
                WHERE event_type = 'open'
                  AND story_id IN ({$placeholders})
                  AND created_at >= DATE_SUB(%s, INTERVAL %d DAY)
                  AND reader_key <> ''",
                $params
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        return max(0, $count);
    }
}

if (!function_exists('hw_ad_aggregate_author_metrics')) {
    /**
     * @param int[] $story_ids
     * @param int   $author_id Optional; used to exclude self-reads from unique counts.
     * @return array<string, mixed>
     */
    function hw_ad_aggregate_author_metrics(array $story_ids, $author_id = 0) {
        $total_views = 0;
        $total_seconds = 0;
        $has_time_meta = false;
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        $author_id = absint($author_id);

        if ($author_id <= 0 && !empty($story_ids)) {
            $author_id = (int) get_post_field('post_author', $story_ids[0]);
        }

        // Repair per-story unique meta when it disagrees with marks (source of truth).
        if (function_exists('hw_tracking_recount_story_unique_readers') && function_exists('hw_tracking_table') && !empty($story_ids)) {
            global $wpdb;
            $marks = hw_tracking_table('hw_tracking_marks');
            foreach ($story_ids as $story_id) {
                $story_meta = (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true);
                $story_marks = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT reader_key) FROM %i
                     WHERE story_id = %d AND mark_type = 'hw_story_unique_reader_keys'
                       AND reader_key <> ''",
                    $marks,
                    $story_id
                ));
                if ($story_meta !== $story_marks) {
                    hw_tracking_recount_story_unique_readers($story_id, false);
                }
            }
        }

        foreach ($story_ids as $story_id) {
            if ($story_id <= 0) {
                continue;
            }

            $total_views += hw_author_dashboard_story_reads($story_id);

            $seconds = hw_ad_story_meta_float($story_id, 'hw_total_time_spent_seconds');
            if ($seconds !== null) {
                $has_time_meta = true;
                $total_seconds += (int) round($seconds);
            }
        }

        $total_readers = hw_ad_count_distinct_catalog_readers($story_ids, $author_id);
        if ($total_readers === null) {
            // Fallback only when marks table is unavailable: sum story meta (may over-count overlap).
            $total_readers = 0;
            $has_reader_meta = false;
            foreach ($story_ids as $story_id) {
                if (metadata_exists('post', $story_id, 'hw_story_unique_reader_count')) {
                    $has_reader_meta = true;
                    $total_readers += max(0, (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true));
                }
            }
            if (!$has_reader_meta) {
                $total_readers = null;
            }
        }

        $recent_unique_7d = hw_ad_count_distinct_catalog_readers_recent($story_ids, $author_id, 7);
        if ($recent_unique_7d === null) {
            $recent_unique_7d = 0;
            $has_recent = false;
            foreach ($story_ids as $story_id) {
                if (metadata_exists('post', $story_id, 'hw_recent_unique_reader_count_7d')) {
                    $has_recent = true;
                    $recent_unique_7d += max(0, (int) get_post_meta($story_id, 'hw_recent_unique_reader_count_7d', true));
                }
            }
            if (!$has_recent) {
                $recent_unique_7d = null;
            }
        }

        $avg_retention = null;
        $reading_hours = $has_time_meta ? round($total_seconds / 3600, 1) : null;

        return [
            'total_views' => !empty($story_ids) ? $total_views : null,
            'total_readers' => !empty($story_ids) ? $total_readers : null,
            'readers_label_note' => __('Distinct readers across your catalog (same person counted once).', 'default'),
            'reading_hours' => $reading_hours,
            'avg_retention' => $avg_retention,
            'recent_unique_7d' => ($recent_unique_7d !== null && $recent_unique_7d > 0) ? $recent_unique_7d : null,
        ];
    }
}

if (!function_exists('hw_author_dashboard_get_overview_demo_data')) {
    function hw_author_dashboard_get_overview_demo_data($author_id) {
        $user = get_userdata($author_id);
        $mock = hw_author_dashboard_get_overview_mock();
        return [
            'is_demo_mode' => true,
            'date_range' => $mock['date_range'],
            'author' => array_merge($mock['profile'], [
                'name' => $user ? $user->display_name : $mock['profile']['name'],
            ]),
            'stats' => [
                'total_views' => 312540,
                'total_readers' => 48240,
                'reading_hours' => 82114,
                'avg_retention' => 71,
                'momentum_score' => 88,
                'fan_score' => 72,
                'total_follows' => 6412,
                'avg_chapters_per_reader' => 3.2,
            ],
            'pulse_stats' => $mock['hero_stats'],
            'insight' => $mock['insight'],
            'insight_cards' => $mock['insight_cards'] ?? [],
            'kpis' => $mock['secondary_kpis'],
            'revenue' => [
                'total' => 1482,
                'delta' => '+16% vs prev 30d',
                'breakdown' => $mock['revenue']['breakdown'],
                'chart' => $mock['revenue']['chart'],
                'empty_message' => '',
            ],
            'momentum_chart' => array_merge($mock['momentum_chart'], [
                'series' => array_map(static function ($score, $idx) use ($mock) {
                    return [
                        'date' => (string) ($mock['momentum_chart']['labels'][$idx] ?? ('Day ' . ($idx + 1))),
                        'score' => (int) $score,
                        'readers' => 120 + ($idx * 18),
                        'views' => 800 + ($idx * 95),
                        'event' => '',
                    ];
                }, (array) ($mock['momentum_chart']['points'] ?? []), array_keys((array) ($mock['momentum_chart']['points'] ?? []))),
            ]),
            'top_stories' => $mock['top_stories'],
            'insights' => $mock['insights'],
            'recent_activity' => $mock['activity'],
            'achievements' => hw_ad_build_achievements_placeholder(),
            'milestones' => [],
            'tier' => $mock['tier'],
        ];
    }
}

if (!function_exists('hw_ad_build_top_stories_glance')) {
    function hw_ad_build_top_stories_glance($author_id, array $story_rows, array $range = []) {
        if (empty($story_rows)) {
            return [];
        }
        if (empty($range)) {
            $range = hw_ad_parse_timeframe();
        }
        usort($story_rows, static function ($a, $b) {
            return (int) ($b['reads'] ?? 0) <=> (int) ($a['reads'] ?? 0);
        });
        $out = [];
        foreach (array_slice($story_rows, 0, 4) as $row) {
            $sid = (int) ($row['id'] ?? 0);
            $reads = (int) ($row['reads'] ?? 0);
            $readers = (int) get_post_meta($sid, 'hw_story_unique_reader_count', true);
            if (!metadata_exists('post', $sid, 'hw_story_unique_reader_count')) {
                $readers = (int) ($row['followers'] ?? 0);
            }

            $momentum_score = hw_ad_calculate_story_momentum_velocity($sid, $range);
            $momentum_label = hw_ad_momentum_label_from_score($momentum_score);

            $retention = hw_ad_calculate_story_reader_retention($sid);

            $genres = get_the_terms($sid, 'genre');
            $genre = ($genres && !is_wp_error($genres) && !empty($genres[0]->name))
                ? $genres[0]->name
                : '';

            $out[] = [
                'id' => $sid,
                'title' => (string) ($row['title'] ?? ''),
                'genre' => $genre !== '' ? $genre : __('—', 'default'),
                'momentum' => $momentum_label ?? __('N/A', 'default'),
                'score' => $momentum_score !== null ? (int) round($momentum_score) : null,
                'retention' => hw_ad_format_retention_display($retention),
                'retention_confidence' => (string) ($retention['confidence'] ?? 'unavailable'),
                'readers' => hw_ad_format_number_or_na($readers, true),
                'views' => $reads > 0 ? hw_author_dashboard_format_compact($reads) : __('N/A', 'default'),
                'thumb' => (string) ($row['thumb'] ?? ''),
                'url' => (string) ($row['url'] ?? '#'),
                'sparkline' => [],
            ];
        }
        return apply_filters('hw_author_dashboard_top_stories_glance', $out, $author_id, $story_rows);
    }
}

if (!function_exists('hw_ad_build_insights')) {
    function hw_ad_build_insights(array $metrics, array $story_rows) {
        $insights = [];
        if (empty($story_rows)) {
            return $insights;
        }

        $published = array_filter($story_rows, static function ($row) {
            return ($row['status'] ?? '') === 'publish';
        });

        if (empty($published)) {
            $insights[] = __('Publish a story to start unlocking performance insights.', 'default');
        } elseif (($metrics['total_readers'] ?? null) === 0 || ($metrics['total_readers'] ?? null) === null) {
            $insights[] = __('Reader activity is still building. New chapters and consistent updates help insights appear faster.', 'default');
        }

        if (($metrics['avg_retention'] ?? null) !== null && (float) $metrics['avg_retention'] >= 60) {
            $insights[] = sprintf(
                /* translators: %s: retention percent */
                __('Average reader retention is holding at %s across your catalog.', 'default'),
                hw_ad_format_percent_or_na($metrics['avg_retention'], 0)
            );
        }

        if (($metrics['recent_unique_7d'] ?? null) !== null && (int) $metrics['recent_unique_7d'] > 0) {
            $insights[] = sprintf(
                /* translators: %s: reader count */
                __('%s new unique readers reached your stories in the last 7 days.', 'default'),
                hw_ad_format_number_or_na($metrics['recent_unique_7d'], true)
            );
        }

        return array_slice(array_values(array_unique($insights)), 0, 3);
    }
}

if (!function_exists('hw_ad_build_milestones')) {
    function hw_ad_build_milestones(array $metrics) {
        $readers = (int) ($metrics['total_readers'] ?? 0);
        $hours = (float) ($metrics['reading_hours'] ?? 0);
        $views = (int) ($metrics['total_views'] ?? 0);

        $defs = [
            ['title' => __('10K Readers', 'default'), 'threshold' => 10000, 'current' => $readers, 'type' => 'readers'],
            ['title' => __('25K Readers', 'default'), 'threshold' => 25000, 'current' => $readers, 'type' => 'readers'],
            ['title' => __('50K Reading Hours', 'default'), 'threshold' => 50000, 'current' => $hours, 'type' => 'hours'],
            ['title' => __('100K Views', 'default'), 'threshold' => 100000, 'current' => $views, 'type' => 'views'],
            ['title' => __('First $100 Earned', 'default'), 'threshold' => 100, 'current' => 0, 'type' => 'revenue', 'always_locked' => true],
        ];

        $out = [];
        foreach ($defs as $def) {
            $locked = !empty($def['always_locked']);
            $achieved = !$locked && (float) $def['current'] >= (float) $def['threshold'];
            if ($locked) {
                $out[] = [
                    'title' => $def['title'],
                    'date' => __('Keep going!', 'default'),
                    'locked' => true,
                ];
            } elseif ($achieved) {
                $out[] = [
                    'title' => $def['title'],
                    'date' => __('Achieved', 'default'),
                    'locked' => false,
                ];
            } else {
                $out[] = [
                    'title' => $def['title'],
                    'date' => __('In progress', 'default'),
                    'locked' => true,
                ];
            }
        }
        return $out;
    }
}

if (!function_exists('hw_ad_build_secondary_kpis')) {
    /**
     * Secondary overview KPIs — distinct from the hero pulse row.
     *
     * @param array<string, mixed> $opts
     * @return array<int, array<string, mixed>>
     */
    function hw_ad_build_secondary_kpis($author_id, array $story_ids, array $range, array $audit = [], array $opts = []) {
        $author_id = absint($author_id);
        $fan_meta = (array) ($audit['fan_score'] ?? hw_ad_resolve_fan_score($story_ids));

        $new_readers = hw_ad_count_new_readers_in_range($story_ids, $range);
        $follow_conv = hw_ad_aggregate_follow_conversion($story_ids);
        $avg_chapters = hw_ad_avg_chapters_per_reader($story_ids);
        $review_count = hw_ad_count_reviews_in_range($story_ids, $range);
        $fan = $fan_meta['value'] ?? null;

        // Intentionally ignore $opts['is_low_data'] / dummy_kpis — low-data means N/A, not seeded fills.
        unset($opts);

        $range_label = sprintf(
            /* translators: %d days */
            __('Last %d days', 'default'),
            (int) ($range['days'] ?? 30)
        );

        $defs = [
            [
                'key' => 'new_readers',
                'icon' => 'users',
                'label' => __('New Readers', 'default'),
                'raw' => $new_readers,
                'value' => $new_readers !== null ? hw_ad_format_number_or_na($new_readers, true) : __('N/A', 'default'),
                'sub' => __('In selected timeframe', 'default'),
                'delta' => $new_readers !== null && $new_readers > 0 ? __('Audience growing', 'default') : null,
                'confidence' => $new_readers !== null ? 'medium' : 'unavailable',
                'accent' => 'ember',
                'sparkline' => [],
            ],
            [
                'key' => 'follow_conversion',
                'icon' => 'heart',
                'label' => __('Follower Conversion', 'default'),
                'raw' => $follow_conv,
                'value' => $follow_conv !== null ? number_format_i18n($follow_conv, 1) . '%' : __('N/A', 'default'),
                'sub' => __('Follows per reader reach', 'default'),
                'delta' => $follow_conv !== null && $follow_conv >= 8 ? __('Strong commitment', 'default') : null,
                'confidence' => $follow_conv !== null ? 'medium' : 'unavailable',
                'accent' => 'gold',
                'sparkline' => [],
            ],
            [
                'key' => 'avg_chapters',
                'icon' => 'layers',
                'label' => __('Avg. Chapters per Reader', 'default'),
                'raw' => $avg_chapters,
                'value' => $avg_chapters !== null ? number_format_i18n($avg_chapters, 1) : __('N/A', 'default'),
                'sub' => __('Continuation depth', 'default'),
                'delta' => $avg_chapters !== null && $avg_chapters >= 2 ? __('Readers continuing', 'default') : null,
                'confidence' => $avg_chapters !== null ? 'medium' : 'unavailable',
                'accent' => 'teal',
                'sparkline' => [],
            ],
            [
                'key' => 'reviews',
                'icon' => 'star',
                'label' => __('Review Activity', 'default'),
                'raw' => $review_count,
                'value' => $review_count !== null ? hw_ad_format_number_or_na($review_count, true) : __('N/A', 'default'),
                'sub' => $range_label,
                'delta' => $review_count !== null && $review_count > 0 ? __('Public response', 'default') : null,
                'confidence' => $review_count !== null ? 'medium' : 'unavailable',
                'accent' => 'purple',
                'sparkline' => [],
            ],
            [
                'key' => 'fan_score',
                'icon' => 'fire',
                'label' => __('Fan Score', 'default'),
                'raw' => $fan,
                'value' => $fan !== null
                    ? (int) round($fan) . ' / 100'
                    : __('Not calibrated', 'default'),
                'sub' => $fan !== null
                    ? (string) ($fan_meta['label'] ?? __('Devotion composite', 'default'))
                    : __('Fan score unlocks once enough loyalty and engagement data exists.', 'default'),
                'delta' => $fan !== null ? __('0–100 devotion composite', 'default') : null,
                'confidence' => (string) ($fan_meta['confidence'] ?? ($fan !== null ? 'medium' : 'unavailable')),
                'accent' => 'gold',
                'sparkline' => [],
            ],
        ];

        $out = [];
        foreach ($defs as $def) {
            $def['unavailable'] = ($def['raw'] ?? null) === null && ($def['value'] ?? '') === __('N/A', 'default');
            $out[] = $def;
        }
        return $out;
    }
}

if (!function_exists('hw_ad_build_pulse_stats')) {
    /**
     * Desk KPI row: Readers · Follows · Fan Score · Earnings.
     *
     * @param array<string,mixed> $metrics
     * @param array<string,mixed> $sparklines
     * @return list<array<string,mixed>>
     */
    function hw_ad_build_pulse_stats(array $metrics, array $sparklines = []) {
        $fan_score = $metrics['fan_score'] ?? null;
        $fan_label = function_exists('hw_ad_fan_score_label')
            ? hw_ad_fan_score_label($fan_score)
            : null;
        $follows = $metrics['total_follows'] ?? null;
        $earnings = array_key_exists('earnings', $metrics)
            ? $metrics['earnings']
            : ($metrics['revenue_total'] ?? null);
        if ($earnings !== null) {
            $earnings = (float) $earnings;
        }

        $defs = [
            [
                'key' => 'readers',
                'icon' => 'users',
                'label' => __('Readers', 'default'),
                'raw' => $metrics['total_readers'] ?? null,
                'value' => hw_ad_format_number_or_na($metrics['total_readers'] ?? null, true),
                'sub' => __('Unique readers', 'default'),
                'delta' => !empty($metrics['recent_unique_7d'])
                    ? sprintf(/* translators: %s count */ __('+%s this week', 'default'), hw_ad_format_number_or_na($metrics['recent_unique_7d'], true))
                    : null,
                'note' => $metrics['readers_label_note'] ?? null,
            ],
            [
                'key' => 'follows',
                'icon' => 'heart',
                'label' => __('Follows', 'default'),
                'raw' => $follows,
                'value' => hw_ad_format_number_or_na($follows, true),
                'sub' => __('Across your catalog', 'default'),
                'delta' => null,
            ],
            [
                'key' => 'fan_score',
                'icon' => 'fire',
                'label' => __('Fan Score', 'default'),
                'raw' => $fan_score,
                'value' => $fan_score !== null ? (string) (int) round((float) $fan_score) : __('N/A', 'default'),
                'sub' => $fan_label ?: __('Devotion composite / 100', 'default'),
                'delta' => $fan_score !== null && (float) $fan_score >= 60 ? __('Loyal core', 'default') : null,
            ],
            [
                'key' => 'earnings',
                'icon' => 'wallet',
                'label' => __('Earnings', 'default'),
                'raw' => $earnings,
                'value' => $earnings !== null
                    ? '$' . number_format_i18n($earnings, $earnings >= 100 ? 0 : 2)
                    : __('N/A', 'default'),
                'sub' => __('Lifetime across stories', 'default'),
                'delta' => $earnings !== null && $earnings > 0 ? __('From monetization', 'default') : null,
            ],
        ];

        $out = [];
        foreach ($defs as $def) {
            $key = (string) ($def['key'] ?? '');
            $def['sparkline'] = (array) ($sparklines[$key] ?? []);
            $def['unavailable'] = ($def['raw'] ?? null) === null && ($def['value'] ?? '') === __('N/A', 'default');
            $out[] = $def;
        }
        return $out;
    }
}

if (!function_exists('hw_author_dashboard_get_overview_data')) {
    /**
     * Central overview data assembly.
     *
     * @return array<string, mixed>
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
    /** @deprecated Use hw_author_dashboard_get_overview_data() */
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
