<?php
/**
 * Reader (Wanderer) milestones — XP tiers + signal gather/evaluate.
 * User meta: hw_reader_xp, hw_reader_tier_slug, hw_reader_streak_days, hw_reader_streak_longest, hw_reader_streak_last_day
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_reader_tier_definitions')) {
    /**
     * @return list<array{slug:string,name:string,xp_min:int,xp_max:int,next:string,blurb:string}>
     */
    function hw_reader_tier_definitions() {
        return [
            [
                'slug' => 'kindling',
                'name' => __('First Light', 'default'),
                'xp_min' => 0,
                'xp_max' => 999,
                'next' => __('Page Turner', 'default'),
                'blurb' => '',
            ],
            [
                'slug' => 'pathfinder',
                'name' => __('Page Turner', 'default'),
                'xp_min' => 1000,
                'xp_max' => 2999,
                'next' => __('Fireside Reader', 'default'),
                'blurb' => '',
            ],
            [
                'slug' => 'hearthguest',
                'name' => __('Fireside Reader', 'default'),
                'xp_min' => 3000,
                'xp_max' => 6999,
                'next' => __('Archivist', 'default'),
                'blurb' => '',
            ],
            [
                'slug' => 'lorebound',
                'name' => __('Archivist', 'default'),
                'xp_min' => 7000,
                'xp_max' => 14999,
                'next' => __('Keeper of Volumes', 'default'),
                'blurb' => '',
            ],
            [
                'slug' => 'chronicle-keeper',
                'name' => __('Keeper of Volumes', 'default'),
                'xp_min' => 15000,
                'xp_max' => 999999,
                'next' => __('—', 'default'),
                'blurb' => '',
            ],
        ];
    }
}

if (!function_exists('hw_reader_tier_from_xp')) {
    /**
     * @return array{slug:string,name:string,xp:int,xp_max:int,xp_min:int,next:string,blurb:string,progress_pct:float}
     */
    function hw_reader_tier_from_xp($xp) {
        $xp = max(0, (int) $xp);
        $tiers = hw_reader_tier_definitions();
        $current = $tiers[0];
        foreach ($tiers as $tier) {
            if ($xp >= (int) $tier['xp_min']) {
                $current = $tier;
            }
        }
        $span = max(1, (int) $current['xp_max'] - (int) $current['xp_min']);
        $into = max(0, $xp - (int) $current['xp_min']);
        $pct = min(100, round(100 * ($into / $span), 1));
        return [
            'slug' => (string) $current['slug'],
            'name' => (string) $current['name'],
            'xp' => $xp,
            'xp_min' => (int) $current['xp_min'],
            'xp_max' => (int) $current['xp_max'],
            'next' => (string) $current['next'],
            'blurb' => (string) $current['blurb'],
            'progress_pct' => $pct,
        ];
    }
}

if (!function_exists('hw_reader_reader_key')) {
    function hw_reader_reader_key($user_id) {
        $user_id = absint($user_id);
        return $user_id > 0 ? 'user_' . $user_id : '';
    }
}

if (!function_exists('hw_reader_milestones_gather_signals')) {
    /**
     * @return array<string, int>
     */
    function hw_reader_milestones_gather_signals($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $rk = hw_reader_reader_key($user_id);
        $out = [
            'chapters_completed' => 0,
            'stories_completed' => 0,
            'streak_days' => max(0, (int) get_user_meta($user_id, 'hw_reader_streak_days', true)),
            'streak_longest' => max(0, (int) get_user_meta($user_id, 'hw_reader_streak_longest', true)),
            'authors_sampled' => 0,
            'ratings_given' => 0,
            'community_posts' => (int) get_user_meta($user_id, 'hw_community_topics_count', true)
                + (int) get_user_meta($user_id, 'hw_community_replies_count', true),
            'prompts_published' => 0,
            'prompt_votes_received' => 0,
            'prompt_streak_weeks' => 0,
        ];
        if ($rk === '') {
            return $out;
        }

        if (function_exists('hw_tracking_table')) {
            $state = hw_tracking_table('hw_tracking_state');
            $out['chapters_completed'] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE reader_key=%s AND completed=1",
                $state,
                $rk
            ));
            $authors = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT p.post_author) FROM %i s
                 INNER JOIN {$wpdb->posts} p ON p.ID = s.story_id AND p.post_type = 'story'
                 WHERE s.reader_key=%s AND (s.completed=1 OR s.milestone_reached >= 25)",
                $state,
                $rk
            ));
            $out['authors_sampled'] = (int) $authors;
        }

        if (function_exists('hw_table_name')) {
            $ix = hw_table_name('hw_reader_interactions');
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ix));
            if ($exists === $ix) {
                $out['stories_completed'] = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM %i WHERE reader_key=%s AND interaction_type=%s AND interaction_value=%s",
                    $ix,
                    $rk,
                    'reader_status',
                    'completed'
                ));
                $out['ratings_given'] = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM %i WHERE reader_key=%s AND interaction_type=%s",
                    $ix,
                    $rk,
                    'review'
                ));
                if ($out['ratings_given'] <= 0) {
                    $out['ratings_given'] = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM %i WHERE reader_key=%s AND interaction_type=%s",
                        $ix,
                        $rk,
                        'rating'
                    ));
                }
            }
        }

        if (function_exists('hw_arena_user_progress_summary')) {
            $arena = hw_arena_user_progress_summary($user_id);
            $out['prompts_published'] = (int) ($arena['prompts_published'] ?? 0);
            $out['prompt_votes_received'] = (int) ($arena['votes_received'] ?? 0);
            $out['prompt_streak_weeks'] = (int) ($arena['streak_current'] ?? 0);
        }

        return $out;
    }
}

if (!function_exists('hw_reader_streak_touch')) {
    /**
     * Record an active reader day for streak. Call only from real reading
     * (qualified chapter completion). Login and Home must not call this.
     */
    function hw_reader_streak_touch($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        if (function_exists('hw_streak_touch')) {
            $res = hw_streak_touch($user_id, 'read');
            $days = (int) ($res['current'] ?? 0);
            if (!empty($res['changed'])) {
                $today = function_exists('hw_gam_user_day_key') ? hw_gam_user_day_key($user_id) : current_time('Y-m-d');
                if (function_exists('hw_gam_award')) {
                    hw_gam_award($user_id, 'reader', 'read_day', 'readday_' . $today);
                } elseif (function_exists('hw_progression_grant_xp')) {
                    hw_progression_grant_xp($user_id, 'reader', 10, 'read_day', 'readday_' . $today);
                }
            }
            return $days;
        }
        return 0;
    }
}

if (!function_exists('hw_reader_milestones_recalc')) {
    /**
     * @return array{xp:int,tier:array,signals:array,newly:list}
     */
    function hw_reader_milestones_recalc($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [
                'xp' => 0,
                'tier' => hw_reader_tier_from_xp(0),
                'signals' => [],
                'newly' => [],
            ];
        }
        $signals = hw_reader_milestones_gather_signals($user_id);
        $newly = [];
        if (function_exists('hw_progression_evaluate_families')) {
            $newly = hw_progression_evaluate_families($user_id, 'reader', $signals);
        }
        $xp = function_exists('hw_progression_get_xp')
            ? hw_progression_get_xp($user_id, 'reader')
            : max(0, (int) get_user_meta($user_id, 'hw_reader_xp', true));
        if (function_exists('hw_progression_set_xp')) {
            hw_progression_set_xp($user_id, 'reader', $xp);
        }
        $tier = hw_reader_tier_from_xp($xp);
        return [
            'xp' => $xp,
            'tier' => $tier,
            'signals' => $signals,
            'newly' => $newly,
        ];
    }
}

if (!function_exists('hw_reader_milestones_tier_card')) {
    /**
     * Read-only tier card for profile / nav. Never evaluates badges or grants XP.
     *
     * @return array{name:string,xp:int,xp_max:int,xp_min:int,next:string,slug:string,blurb:string,progress_pct:float}
     */
    function hw_reader_milestones_tier_card($user_id) {
        $user_id = absint($user_id);
        $xp = function_exists('hw_progression_get_xp')
            ? hw_progression_get_xp($user_id, 'reader')
            : max(0, (int) get_user_meta($user_id, 'hw_reader_xp', true));
        $tier = hw_reader_tier_from_xp($xp);
        return [
            'name' => (string) ($tier['name'] ?? __('Kindling', 'default')),
            'xp' => (int) ($tier['xp'] ?? 0),
            'xp_max' => (int) ($tier['xp_max'] ?? 1000),
            'xp_min' => (int) ($tier['xp_min'] ?? 0),
            'next' => (string) ($tier['next'] ?? ''),
            'slug' => (string) ($tier['slug'] ?? 'kindling'),
            'blurb' => (string) ($tier['blurb'] ?? ''),
            'progress_pct' => (float) ($tier['progress_pct'] ?? 0),
        ];
    }
}
