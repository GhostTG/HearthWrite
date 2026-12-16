<?php
/**
 * Hearthwrite Author Dashboard — action items, draft links, formatting, and overview glance helpers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_author_dashboard_get_action_items')) {
    /**
     * @return array<int, array<string, string>>
     * @param array<mixed> $story_rows
     * @param mixed $user_id
     */
    function hw_author_dashboard_get_action_items($user_id, array $story_rows) {
        $user_id = absint($user_id);
        $items = [];
        $studio_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        $new_story_url = function_exists('hw_author_dashboard_new_story_url')
            ? hw_author_dashboard_new_story_url($user_id)
            : hw_author_dashboard_panel_url('create-story');
        $new_chapter_url = apply_filters(
            'hw_author_dashboard_new_chapter_url',
            home_url('/studio/new-chapter/'),
            $user_id
        );

        if (empty($story_rows)) {
            $items[] = [
                'icon' => 'quill',
                'title' => __('Start your first story', 'default'),
                'text' => __('Your command center is ready â€” publish a story to unlock performance tracking.', 'default'),
                'url' => $new_story_url,
                'cta' => __('Start Your First Story', 'default'),
            ];
        } else {
            $now = current_time('timestamp');
            foreach ($story_rows as $row) {
                $sid = (int) ($row['id'] ?? 0);
                if ($sid <= 0) {
                    continue;
                }
                if (empty($row['thumb'])) {
                    $items[] = [
                        'icon' => 'book',
                        'title' => sprintf(
                            /* translators: %s: story title */
                            __('Add a cover to â€œ%sâ€', 'default'),
                            $row['title']
                        ),
                        'text' => __('Covers improve discovery and first impressions in Collections.', 'default'),
                        'url' => !empty($row['edit_url']) ? (string) $row['edit_url'] : (string) $row['url'],
                        'cta' => __('Add Cover', 'default'),
                    ];
                    break;
                }
            }

            foreach ($story_rows as $row) {
                $modified = (int) ($row['modified'] ?? 0);
                if ($modified > 0 && ($now - $modified) > 14 * DAY_IN_SECONDS) {
                    $items[] = [
                        'icon' => 'clock',
                        'title' => sprintf(
                            /* translators: %s: story title */
                            __('%s has not updated recently', 'default'),
                            $row['title']
                        ),
                        'text' => __('Readers return when chapters keep arriving â€” even a small update helps momentum.', 'default'),
                        'url' => (string) ($row['url'] ?? $studio_url),
                        'cta' => __('Update Story', 'default'),
                    ];
                    break;
                }
            }

            foreach ($story_rows as $row) {
                if (($row['status'] ?? '') === 'draft') {
                    $items[] = [
                        'icon' => 'document',
                        'title' => sprintf(
                            /* translators: %s: story title */
                            __('Continue editing â€œ%sâ€', 'default'),
                            $row['title']
                        ),
                        'text' => __('Your draft is waiting â€” pick up where you left off.', 'default'),
                        'url' => !empty($row['edit_url']) ? (string) $row['edit_url'] : $new_story_url,
                        'cta' => __('Continue Draft', 'default'),
                    ];
                    break;
                }
            }

            foreach ($story_rows as $row) {
                if ((int) ($row['chapters'] ?? 0) === 0) {
                    $items[] = [
                        'icon' => 'layers',
                        'title' => sprintf(
                            /* translators: %s: story title */
                            __('â€œ%sâ€ has no chapters yet', 'default'),
                            $row['title']
                        ),
                        'text' => __('Add your opening chapter so readers can begin the journey.', 'default'),
                        'url' => $new_chapter_url,
                        'cta' => __('New Chapter', 'default'),
                    ];
                    break;
                }
            }

            $comments_total = hw_author_dashboard_get_total_comments(
                hw_author_dashboard_get_author_story_ids($user_id)
            );
            if ($comments_total > 0) {
                $items[] = [
                    'icon' => 'comment',
                    'title' => __('Respond to recent comments', 'default'),
                    'text' => __('Engaging with readers builds loyalty and signals an active author.', 'default'),
                    'url' => $studio_url . '#comments',
                    'cta' => __('View Comments', 'default'),
                ];
            }

            foreach ($story_rows as $row) {
                $chapters = (int) ($row['chapters'] ?? 0);
                if ($chapters > 0 && $chapters < 5 && ($row['status'] ?? '') === 'publish') {
                    $items[] = [
                        'icon' => 'target',
                        'title' => sprintf(
                            /* translators: 1: story title, 2: chapter count */
                            __('â€œ%1$sâ€ is at %2$d chapters', 'default'),
                            $row['title'],
                            $chapters
                        ),
                        'text' => __('Stories often gain more visibility after reaching five published chapters.', 'default'),
                        'url' => $new_chapter_url,
                        'cta' => __('Add Chapter', 'default'),
                    ];
                    break;
                }
            }
        }

        $items = array_slice($items, 0, 5);
        return apply_filters('hw_author_dashboard_action_items', $items, $user_id, $story_rows);
    }
}

if (!function_exists('hw_author_dashboard_get_continue_draft_url')) {
    /**
     * @param array<mixed> $story_rows
     * @param mixed $user_id
     * @return mixed
     */
    function hw_author_dashboard_get_continue_draft_url($user_id, array $story_rows) {
        foreach ($story_rows as $row) {
            if (($row['status'] ?? '') === 'draft' && !empty($row['edit_url'])) {
                return (string) $row['edit_url'];
            }
        }
        $new_chapter_url = apply_filters(
            'hw_author_dashboard_new_chapter_url',
            home_url('/studio/new-chapter/'),
            $user_id
        );
        return $new_chapter_url;
    }
}

/** @deprecated Use hw_author_dashboard_get_kpis() */
if (!function_exists('hw_author_dashboard_metric_cards')) {
    /**
     * @param mixed $user_id
     * @return mixed
     */
    function hw_author_dashboard_metric_cards($user_id) {
        return hw_author_dashboard_get_kpis($user_id);
    }
}

if (!function_exists('hw_author_dashboard_format_compact')) {
    /**
     * @param mixed $value
     * @return mixed
     */
    function hw_author_dashboard_format_compact($value) {
        $value = max(0, (float) $value);
        if ($value >= 1000000) {
            return rtrim(rtrim(number_format_i18n($value / 1000000, 1), '0'), '.') . 'M';
        }
        if ($value >= 1000) {
            return rtrim(rtrim(number_format_i18n($value / 1000, 1), '0'), '.') . 'K';
        }
        return hw_author_dashboard_format_number((int) $value);
    }
}

if (!function_exists('hw_author_dashboard_story_momentum_score')) {
    /**
     * @param mixed $story_id
     * @return mixed
     */
    function hw_author_dashboard_story_momentum_score($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return ['label' => '—', 'score' => 0, 'tier' => 'low'];
        }
        $reads = hw_author_dashboard_story_reads($story_id);
        $modified = (int) get_post_modified_time('U', false, $story_id);
        $days = $modified > 0 ? (current_time('timestamp') - $modified) / DAY_IN_SECONDS : 99;
        $recency = max(0, min(40, 40 - ($days * 2)));
        $read_score = min(60, (int) round(log10(max(1, $reads) + 1) * 18));
        $score = min(100, max(0, $recency + $read_score));
        if ($score >= 75) {
            $label = __('High', 'default');
            $tier = 'high';
        } elseif ($score >= 55) {
            $label = __('Medium', 'default');
            $tier = 'medium';
        } elseif ($score >= 40) {
            $label = __('Rising', 'default');
            $tier = 'rising';
        } else {
            $label = __('Low', 'default');
            $tier = 'low';
        }
        return ['label' => $label, 'score' => $score, 'tier' => $tier];
    }
}

if (!function_exists('hw_author_dashboard_get_overview_mock')) {
    /**
     * @return mixed
     */
    function hw_author_dashboard_get_overview_mock() {
        return [
            'date_range' => 'May 20 – Jun 20, 2026',
            'profile' => [
                'name' => 'Elarion Moonshade',
                'since' => 'Feb 2026',
                'stories' => 12,
                'chapters' => 87,
                'streak' => 14,
            ],
            'hero_stats' => [
                ['key' => 'readers', 'icon' => 'users', 'label' => 'Readers', 'value' => '48,240', 'sub' => 'Unique readers', 'delta' => '+12%', 'sparkline' => [8, 10, 9, 12, 14, 13, 16, 18, 17, 19, 21, 22]],
                ['key' => 'follows', 'icon' => 'heart', 'label' => 'Follows', 'value' => '6,412', 'sub' => 'Across your catalog', 'delta' => null, 'sparkline' => [6, 7, 8, 8, 9, 10, 11, 12, 12, 13, 14, 15]],
                ['key' => 'fan_score', 'icon' => 'fire', 'label' => 'Fan Score', 'value' => '72', 'sub' => 'Devoted', 'delta' => 'Loyal core', 'sparkline' => [40, 42, 45, 48, 50, 55, 58, 60, 63, 66, 70, 72]],
                ['key' => 'earnings', 'icon' => 'wallet', 'label' => 'Earnings', 'value' => '$1,482', 'sub' => 'Lifetime across stories', 'delta' => 'From monetization', 'sparkline' => [40, 48, 52, 58, 62, 70, 78, 88, 95, 110, 125, 140]],
            ],
            'insight' => 'Your stories are connecting deeply. Keep building the world only you can create.',
            'insight_cards' => [
                [
                    'key' => 'peak_engagement',
                    'icon' => 'clock',
                    'title' => 'Peak Engagement',
                    'value' => '7 PM – 9 PM',
                    'note' => 'Readers spend about 1.8× longer in this window.',
                    'available' => true,
                    'story_id' => 0,
                    'analytics_tab' => 'engagement',
                    'href' => function_exists('hw_ad_insight_analytics_url')
                        ? hw_ad_insight_analytics_url(0, 'engagement')
                        : hw_author_dashboard_panel_url('analytics', ['hw_analytics_tab' => 'engagement']),
                ],
                [
                    'key' => 'opportunity_zone',
                    'icon' => 'chart',
                    'title' => 'Opportunity Zone',
                    'value' => 'Weekends',
                    'note' => 'About 30% quieter — a strong publish window.',
                    'available' => true,
                    'story_id' => 0,
                    'analytics_tab' => 'content-performance',
                    'href' => function_exists('hw_ad_insight_analytics_url')
                        ? hw_ad_insight_analytics_url(0, 'content-performance')
                        : hw_author_dashboard_panel_url('analytics', ['hw_analytics_tab' => 'content-performance']),
                ],
                [
                    'key' => 'retention_signal',
                    'icon' => 'refresh',
                    'title' => 'Reader Hold',
                    'value' => '71%',
                    'note' => 'Retention is holding strong across your catalog.',
                    'available' => true,
                    'story_id' => 0,
                    'analytics_tab' => 'retention',
                    'href' => function_exists('hw_ad_insight_analytics_url')
                        ? hw_ad_insight_analytics_url(0, 'retention')
                        : hw_author_dashboard_panel_url('analytics', ['hw_analytics_tab' => 'retention']),
                ],
                [
                    'key' => 'weekly_growth',
                    'icon' => 'users',
                    'title' => 'This Week',
                    'value' => '+1,240',
                    'note' => 'New unique readers in the last 7 days.',
                    'available' => true,
                    'story_id' => 0,
                    'analytics_tab' => 'audience',
                    'href' => function_exists('hw_ad_insight_analytics_url')
                        ? hw_ad_insight_analytics_url(0, 'audience')
                        : hw_author_dashboard_panel_url('analytics', ['hw_analytics_tab' => 'audience']),
                ],
            ],
            'secondary_kpis' => [
                ['key' => 'new_readers', 'label' => 'New Readers', 'value' => '3,241', 'sub' => 'In selected timeframe', 'delta' => 'Audience growing', 'accent' => 'ember', 'icon' => 'users'],
                ['key' => 'follow_conversion', 'label' => 'Follower Conversion', 'value' => '12.4%', 'sub' => 'Follows per reader reach', 'delta' => 'Strong commitment', 'accent' => 'gold', 'icon' => 'heart'],
                ['key' => 'avg_chapters', 'label' => 'Avg. Chapters per Reader', 'value' => '3.2', 'sub' => 'Continuation depth', 'delta' => 'Readers continuing', 'accent' => 'teal', 'icon' => 'layers'],
                ['key' => 'reviews', 'label' => 'Review Activity', 'value' => '18', 'sub' => 'Last 30 days', 'delta' => 'Public response', 'accent' => 'purple', 'icon' => 'star'],
                ['key' => 'fan_score', 'label' => 'Fan Score', 'value' => '72 / 100', 'sub' => 'Devoted', 'delta' => '0–100 devotion composite', 'accent' => 'gold', 'icon' => 'fire'],
            ],
            'momentum_chart' => [
                'points' => [42, 48, 52, 55, 58, 62, 65, 68, 72, 75, 78, 82, 85, 88, 86, 88, 90, 89, 88, 87, 88, 89, 90, 88, 87, 88, 89, 90, 88, 88],
                'labels' => ['May 20', 'May 24', 'May 28', 'Jun 1', 'Jun 4', 'Jun 8', 'Jun 12', 'Jun 16', 'Jun 20'],
                'events' => [
                    ['index' => 6, 'type' => 'chapter'],
                    ['index' => 14, 'type' => 'review'],
                    ['index' => 22, 'type' => 'follower'],
                ],
            ],
            'top_stories' => [
                ['id' => 0, 'title' => 'Shadows of Aethel', 'genre' => 'Fantasy', 'momentum' => 'High', 'score' => 87, 'retention' => '73%', 'readers' => '4,812', 'views' => '32.4K', 'thumb' => '', 'url' => '#'],
                ['id' => 0, 'title' => 'Ashborne Heir', 'genre' => 'Fantasy', 'momentum' => 'Medium', 'score' => 62, 'retention' => '68%', 'readers' => '2,341', 'views' => '18.7K', 'thumb' => '', 'url' => '#'],
                ['id' => 0, 'title' => 'The Last Lumen', 'genre' => 'Fantasy', 'momentum' => 'High', 'score' => 81, 'retention' => '76%', 'readers' => '1,932', 'views' => '15.2K', 'thumb' => '', 'url' => '#'],
                ['id' => 0, 'title' => 'Whispers in Winterford', 'genre' => 'Fantasy', 'momentum' => 'Rising', 'score' => 49, 'retention' => '61%', 'readers' => '756', 'views' => '6.8K', 'thumb' => '', 'url' => '#'],
            ],
            'revenue' => [
                'total' => '$1,482',
                'delta' => '+16% vs prev 30d',
                'breakdown' => [
                    ['label' => 'Unlock Revenue', 'value' => '$642', 'delta' => '+18%'],
                    ['label' => 'Tip Revenue', 'value' => '$386', 'delta' => '+12%'],
                    ['label' => 'Ad Revenue', 'value' => '$264', 'delta' => '+22%'],
                    ['label' => 'Memberships', 'value' => '$190', 'delta' => '+15%'],
                ],
                'chart' => [120, 135, 128, 142, 155, 148, 162, 175, 168, 182, 195, 188, 210, 225, 218, 240, 255, 248, 265, 280, 272, 290, 305, 298, 315, 330, 322, 340, 355, 348],
            ],
            'insights' => [
                'Readers who finish Chapter 3 are 72% more likely to follow.',
                'Your retention increased 18% after shorter chapter lengths.',
                'Tuesday uploads perform 18% better for your audience.',
            ],
            'activity' => [
                ['text' => 'New review on Shadows of Aethel', 'time' => '2 min ago', 'icon' => 'star'],
                ['text' => 'You hit 50,000 total reading hours!', 'time' => '32 min ago', 'icon' => 'fire'],
                ['text' => '+120 new followers', 'time' => '1 hr ago', 'icon' => 'users'],
                ['text' => 'Chapter 24 of Ashborne Heir is trending', 'time' => '3 hrs ago', 'icon' => 'chart'],
                ['text' => 'New comment on The Last Lumen', 'time' => '5 hrs ago', 'icon' => 'comment'],
            ],
            'milestones' => [
                ['title' => '10K Readers', 'date' => 'Achieved May 5, 2026', 'locked' => false],
                ['title' => '25K Readers', 'date' => 'Achieved May 18, 2026', 'locked' => false],
                ['title' => '50K Reading Hours', 'date' => 'Achieved Jun 12, 2026', 'locked' => false],
                ['title' => '100 Followers', 'date' => 'Achieved Apr 28, 2026', 'locked' => false],
                ['title' => 'First $100 Earned', 'date' => 'Keep going!', 'locked' => true],
            ],
            'tier' => [
                'name' => 'Rising',
                'xp' => 620,
                'xp_max' => 1000,
                'next' => 'Established',
            ],
        ];
    }
}

if (!function_exists('hw_author_dashboard_get_top_stories_glance')) {
    /**
     * @deprecated Use hw_ad_build_top_stories_glance()
     * @param array<mixed> $story_rows
     * @param mixed $user_id
     * @return mixed
     */
    function hw_author_dashboard_get_top_stories_glance($user_id, array $story_rows) {
        return hw_ad_build_top_stories_glance($user_id, $story_rows);
    }
}
