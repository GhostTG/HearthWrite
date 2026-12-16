<?php
/**
 * Author Dashboard — Analytics Overview DTO snapshots, health/insights formatters, and tab helpers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_analytics_panel_url')) {
    /**
     * @param array<mixed> $query
     * @return mixed
     */
    function hw_ad_analytics_panel_url(array $query = []) {
        unset($query['hw_demo']);
        return hw_author_dashboard_panel_url('analytics', $query);
    }
}

if (!function_exists('hw_ad_analytics_selected_story_id')) {
    /**
     * @param mixed $author_id
     * @param array<mixed> $story_ids
     * @return mixed
     */
    function hw_ad_analytics_selected_story_id($author_id, array $story_ids) {
        $author_id = absint($author_id);
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if (empty($story_ids)) {
            return 0;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only story selection query param.
        if (isset($_GET['hw_story'])) {
            $requested = absint(wp_unslash($_GET['hw_story']));
            if (in_array($requested, $story_ids, true)) {
                return $requested;
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        return (int) $story_ids[0];
    }
}

if (!function_exists('hw_ad_analytics_trend_delta')) {
    /**
     * @return array{value:?float,label:string,direction:string}
     * @param mixed $current
     * @param mixed $previous
     * @param mixed $suffix
     */
    function hw_ad_analytics_trend_delta($current, $previous, $suffix = '%') {
        if ($current === null || $previous === null) {
            return ['value' => null, 'label' => '', 'direction' => 'flat'];
        }
        $cur = (float) $current;
        $prev = (float) $previous;
        if ($prev == 0.0) {
            return ['value' => null, 'label' => '', 'direction' => 'flat'];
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

if (!function_exists('hw_ad_analytics_previous_period_range')) {
    /**
     * @param array<mixed> $range Current timeframe from hw_ad_parse_timeframe()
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
     * @return mixed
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

if (!function_exists('hw_ad_analytics_reader_status_snapshot')) {
    /**
     * @param mixed $story_id
     * @return mixed
     */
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

if (!function_exists('hw_ad_analytics_engagement_snapshot')) {
    /**
     * @param array<mixed> $range
     * @param mixed $story_id
     * @return mixed
     */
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
     * @param array<mixed> $range
     * @param mixed $story_id
     * @return mixed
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
    /**
     * @param mixed $story_id
     * @return mixed
     */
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
     *   rankings:list<mixed>
     * }
     * @param mixed $story_id
     */
    function hw_ad_analytics_rankings_snapshot($story_id) {
        $story_id = (int) $story_id;
        $defs = function_exists('hw_stats_public_family_defs') ? hw_stats_public_family_defs() : [];
        $scores = [];
        foreach ($defs as $def) {
            $meta = (string) ($def['meta'] ?? '');
            if ($story_id <= 0 || $meta === '' || !metadata_exists('post', $story_id, $meta)) {
                continue;
            }
            $val = (float) get_post_meta($story_id, $meta, true);
            $scores[] = [
                'id' => (string) ($def['id'] ?? ''),
                'name' => (string) ($def['label'] ?? ''),
                'value' => round($val, 1),
                'blurb' => (string) ($def['blurb'] ?? ''),
                'on_shelf' => false,
            ];
        }
        if ($story_id > 0 && metadata_exists('post', $story_id, 'hw_consistency_score')) {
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
            $placed_ids[(string) $p['id']] = true;
        }
        foreach ($scores as &$score_row) {
            $sid = (string) $score_row['id'];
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
                $v = (float) $score_row['value'];
                if ($v > $best_val) {
                    $best_val = $v;
                    $highlight_id = (string) $score_row['id'];
                }
            }
        }

        $summary = '';
        if (!empty($placements)) {
            $summary = implode(
                ' · ',
                array_map(static function ($p) {
                    return (string) $p['label'];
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
    /**
     * @param array<mixed> $metrics
     * @param mixed $story_id
     * @return mixed
     */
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
                'score' => null,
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
            'score' => (int) round((float) $avg),
            'summary' => $summary,
            'signals' => array_slice($top_signals, 0, 3),
            'publishing_checklist' => $checklist,
        ];
    }
}

if (!function_exists('hw_ad_analytics_build_insights')) {
    /**
     * @param array<mixed> $ctx
     * @param mixed $story_id
     * @return mixed
     */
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
    /**
     * @param array<mixed> $ctx
     * @param mixed $story_id
     * @return mixed
     */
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

if (!function_exists('hw_ad_analytics_normalize_tab_slug')) {
    /**
     * Map legacy Analytics tab slugs onto the 4-tab IA.
     * @param mixed $tab
     * @return mixed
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
    /**
     * @return mixed
     */
    function hw_ad_analytics_active_tab_slug() {
        $raw = null;
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only tab navigation query param.
        if (isset($_GET['hw_analytics_tab'])) {
            $raw = sanitize_key(wp_unslash($_GET['hw_analytics_tab']));
        } elseif (isset($_GET['hw_tab'])) {
            $raw = sanitize_key(wp_unslash($_GET['hw_tab']));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $tab = $raw !== null && $raw !== '' ? $raw : 'overview';
        return hw_ad_analytics_normalize_tab_slug($tab);
    }
}

if (!function_exists('hw_ad_analytics_tab_definitions')) {
    /**
     * @param mixed $active
     * @return mixed
     */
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
            $tab['active'] = ($tab['slug'] === $active);
        }
        unset($tab);
        return $tabs;
    }
}
