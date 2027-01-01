<?php
/**
 * HearthWrite stats taxonomy — presentation helpers for L0/L1/L2.
 * Does not invent new score formulas; reads materialized meta.
 *
 * @see docs/stats-taxonomy.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_stats_public_family_defs')) {
    /**
     * Locked L2 public score family (meta keys + copy).
     *
     * @return list<array{id:string,label:string,meta:string,blurb:string}>
     */
    function hw_stats_public_family_defs() {
        return [
            [
                'id' => 'momentum',
                'label' => 'Momentum',
                'meta' => 'hw_momentum_score',
                'blurb' => 'Recent reading heat over the last 7 days.',
            ],
            [
                'id' => 'popular',
                'label' => 'Popular',
                'meta' => 'hw_popularity_score',
                'blurb' => 'Reach blended with rating quality across the catalog.',
            ],
            [
                'id' => 'hidden_gem',
                'label' => 'Hidden Gem',
                'meta' => 'hw_hidden_gem_score',
                'blurb' => 'Strong quality and retention with relatively lower reach.',
            ],
            [
                'id' => 'bingeable',
                'label' => 'Bingeable',
                'meta' => 'hw_bingeability_score',
                'blurb' => 'Readers keep going — session depth and completion.',
            ],
            [
                'id' => 'acclaim',
                'label' => 'Critically Acclaimed',
                'meta' => 'hw_critical_score',
                'blurb' => 'Ratings strength plus how often readers recommend.',
            ],
        ];
    }
}

if (!function_exists('hw_stats_public_summary')) {
    /**
     * @return array{story_id:int,scores:list<array<string,mixed>>,rising_alias:array<string,mixed>}
     */
    function hw_stats_public_summary($story_id) {
        $story_id = (int) $story_id;
        $scores = [];
        foreach (hw_stats_public_family_defs() as $def) {
            $value = $story_id > 0 ? (float) get_post_meta($story_id, $def['meta'], true) : 0.0;
            $scores[] = [
                'id' => $def['id'],
                'label' => $def['label'],
                'meta' => $def['meta'],
                'value' => round($value, 2),
                'blurb' => $def['blurb'],
            ];
        }
        $momentum = $story_id > 0 ? (float) get_post_meta($story_id, 'hw_momentum_score', true) : 0.0;
        return [
            'story_id' => $story_id,
            'scores' => $scores,
            'rising_alias' => [
                'id' => 'consistency',
                'label' => 'Consistency',
                'meta' => 'hw_consistency_score',
                'value' => round($story_id > 0 ? (float) get_post_meta($story_id, 'hw_consistency_score', true) : 0.0, 2),
                'blurb' => '60-day published chapter cadence: last chapter recency, 60-day chapter output, and inter-chapter schedule regularity.',
                'related_momentum' => round($momentum, 2),
            ],
        ];
    }
}

if (!function_exists('hw_stats_author_reflect')) {
    /**
     * Grouped L0/L1 facts for author Reflect tab.
     *
     * @return array<string,array<string,float|int|string>>
     */
    function hw_stats_author_reflect($story_id) {
        $story_id = (int) $story_id;
        $n = static function ($key) use ($story_id) {
            return (float) get_post_meta($story_id, $key, true);
        };
        return [
            'reach' => [
                'unique_readers' => (int) $n('hw_story_unique_reader_count'),
                'total_views' => (int) $n('total_views'),
                'unique_views' => (int) $n('unique_views'),
                'follows' => function_exists('hw_story_public_follow_count')
                    ? (int) hw_story_public_follow_count($story_id)
                    : (int) $n('follow_count'),
            ],
            'reading' => [
                'opens_7d' => (int) $n('hw_recent_open_count_7d'),
                'uniques_7d' => (int) $n('hw_recent_unique_reader_count_7d'),
                'completions' => (int) $n('hw_story_completed_reader_count'),
                'completion_rate' => round($n('hw_story_completion_rate'), 4),
                'avg_chapters_per_session' => round($n('hw_avg_chapters_per_session'), 2),
                'retention_ch3' => round($n('hw_retention_chapter_3_rate'), 4),
                'bounce_rate' => round($n('hw_story_bounce_rate'), 4),
            ],
            'community' => [
                'rating_count' => (int) $n('rating_count'),
                'rating_weighted' => round($n('rating_weighted'), 2),
                'recommend_percent' => round($n('recommend_percent'), 2),
                'follow_conversion' => round($n('hw_follow_conversion_rate'), 4),
                'review_conversion' => round($n('hw_review_conversion_rate'), 4),
            ],
            'loyalty' => [
                'return_7d_rate' => round($n('hw_return_7d_rate'), 4),
                'fan_strength' => round($n('hw_fan_strength_score'), 2),
                'fan_loyalty' => round($n('hw_fan_loyalty_score'), 2),
                'community_activity' => round($n('hw_community_activity_score'), 2),
                'fandom' => round($n('hw_fandom_score'), 2),
            ],
            'demoted_internal' => [
                'consistency' => round($n('hw_consistency_score'), 2),
                'new_noteworthy' => round($n('hw_new_noteworthy_score'), 2),
                'rising_alias' => round($n('hw_rising_score'), 2),
            ],
        ];
    }
}

if (!function_exists('hw_stats_render_at_a_glance_html')) {
    /**
     * Minimal markup for studio (no redesign).
     */
    function hw_stats_render_at_a_glance_html($story_id) {
        $summary = hw_stats_public_summary($story_id);
        ob_start();
        echo '<div class="hw-stats-glance" data-hw-stats-glance>';
        echo '<h3 class="hw-stats-glance__title">' . esc_html__('At a glance', 'default') . '</h3>';
        echo '<ul class="hw-stats-glance__list">';
        foreach ($summary['scores'] as $row) {
            printf(
                '<li class="hw-stats-glance__item"><strong>%s</strong> <span class="hw-stats-glance__value">%s</span><span class="hw-stats-glance__blurb">%s</span></li>',
                esc_html((string) $row['label']),
                esc_html(number_format_i18n((float) $row['value'], 0)),
                esc_html((string) $row['blurb'])
            );
        }
        echo '</ul></div>';
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_stats_render_reflect_html')) {
    function hw_stats_render_reflect_html($story_id) {
        $groups = hw_stats_author_reflect($story_id);
        $labels = [
            'reach' => __('Reach', 'default'),
            'reading' => __('Reading', 'default'),
            'community' => __('Community', 'default'),
            'loyalty' => __('Loyalty', 'default'),
        ];
        ob_start();
        echo '<div class="hw-stats-reflect" data-hw-stats-reflect>';
        echo '<h3 class="hw-stats-reflect__title">' . esc_html__('Reflect', 'default') . '</h3>';
        foreach ($labels as $key => $title) {
            if (empty($groups[$key]) || !is_array($groups[$key])) {
                continue;
            }
            echo '<section class="hw-stats-reflect__group"><h4>' . esc_html($title) . '</h4><ul>';
            foreach ($groups[$key] as $metric => $val) {
                printf(
                    '<li><span>%s</span><strong>%s</strong></li>',
                    esc_html(str_replace('_', ' ', (string) $metric)),
                    esc_html(is_float($val) ? (string) $val : (string) $val)
                );
            }
            echo '</ul></section>';
        }
        echo '</div>';
        return (string) ob_get_clean();
    }
}
