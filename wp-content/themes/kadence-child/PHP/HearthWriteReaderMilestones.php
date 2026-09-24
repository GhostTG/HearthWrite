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
                'name' => __('Kindling', 'default'),
                'xp_min' => 0,
                'xp_max' => 999,
                'next' => __('Pathfinder', 'default'),
                'blurb' => __('You found the hearth. Keep reading.', 'default'),
            ],
            [
                'slug' => 'pathfinder',
                'name' => __('Pathfinder', 'default'),
                'xp_min' => 1000,
                'xp_max' => 2999,
                'next' => __('Hearthguest', 'default'),
                'blurb' => __('Trails of stories mark your path.', 'default'),
            ],
            [
                'slug' => 'hearthguest',
                'name' => __('Hearthguest', 'default'),
                'xp_min' => 3000,
                'xp_max' => 6999,
                'next' => __('Lorebound', 'default'),
                'blurb' => __('Welcome at every table. Dive deeper.', 'default'),
            ],
            [
                'slug' => 'lorebound',
                'name' => __('Lorebound', 'default'),
                'xp_min' => 7000,
                'xp_max' => 14999,
                'next' => __('Chronicle Keeper', 'default'),
                'blurb' => __('Lore sticks to you. Share it wisely.', 'default'),
            ],
            [
                'slug' => 'chronicle-keeper',
                'name' => __('Chronicle Keeper', 'default'),
                'xp_min' => 15000,
                'xp_max' => 999999,
                'next' => __('—', 'default'),
                'blurb' => __('The library remembers your footsteps.', 'default'),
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
                "SELECT COUNT(*) FROM {$state} WHERE reader_key=%s AND completed=1",
                $rk
            ));
            $authors = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT p.post_author) FROM {$state} s
                 INNER JOIN {$wpdb->posts} p ON p.ID = s.story_id AND p.post_type = 'story'
                 WHERE s.reader_key=%s AND (s.completed=1 OR s.milestone_reached >= 25)",
                $rk
            ));
            $out['authors_sampled'] = (int) $authors;
        }

        if (function_exists('hw_table_name')) {
            $ix = hw_table_name('hw_reader_interactions');
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ix));
            if ($exists === $ix) {
                $out['stories_completed'] = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$ix} WHERE reader_key=%s AND interaction_type=%s AND interaction_value=%s",
                    $rk,
                    'reader_status',
                    'completed'
                ));
                $out['ratings_given'] = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$ix} WHERE reader_key=%s AND interaction_type=%s",
                    $rk,
                    'review'
                ));
                if ($out['ratings_given'] <= 0) {
                    $out['ratings_given'] = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$ix} WHERE reader_key=%s AND interaction_type=%s",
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
     * Record an active reader day for streak (login / visit / chapter). Returns current streak days.
     */
    function hw_reader_streak_touch($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        try {
            $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
            $now = new DateTimeImmutable('now', $tz);
        } catch (Exception $e) {
            $today = current_time('Y-m-d');
            $yesterday = gmdate('Y-m-d', strtotime($today . ' -1 day'));
            $now = null;
        }
        if ($now instanceof DateTimeImmutable) {
            $today = $now->format('Y-m-d');
            $yesterday = $now->modify('-1 day')->format('Y-m-d');
        }

        $last = (string) get_user_meta($user_id, 'hw_reader_streak_last_day', true);
        $days = max(0, (int) get_user_meta($user_id, 'hw_reader_streak_days', true));
        $longest = max(0, (int) get_user_meta($user_id, 'hw_reader_streak_longest', true));

        if ($last === $today) {
            return max(1, $days);
        }

        if ($last === $yesterday) {
            $days = max(1, $days) + 1;
        } else {
            $days = 1;
        }
        $longest = max($longest, $days);
        update_user_meta($user_id, 'hw_reader_streak_days', $days);
        update_user_meta($user_id, 'hw_reader_streak_longest', $longest);
        update_user_meta($user_id, 'hw_reader_streak_last_day', $today);

        // Keep a rolling window of active days for the homepage week strip.
        $log = get_user_meta($user_id, 'hw_reader_streak_day_log', true);
        $log = is_array($log) ? $log : [];
        $log[] = $today;
        $log = array_values(array_unique(array_filter(array_map('strval', $log))));
        rsort($log);
        $log = array_slice($log, 0, 60);
        update_user_meta($user_id, 'hw_reader_streak_day_log', $log);

        if ($days === 1 && function_exists('hw_progression_grant_xp')) {
            hw_progression_grant_xp($user_id, 'reader', 8, 'streak_tick', 'streak_' . $today);
        } elseif ($days > 1 && function_exists('hw_progression_grant_xp')) {
            hw_progression_grant_xp($user_id, 'reader', 12, 'streak_tick', 'streak_' . $today);
        }

        return $days;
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
    /** @return array{name:string,xp:int,xp_max:int,next:string,slug:string,blurb:string,progress_pct:float} */
    function hw_reader_milestones_tier_card($user_id) {
        $state = hw_reader_milestones_recalc($user_id);
        $tier = (array) ($state['tier'] ?? hw_reader_tier_from_xp(0));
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

add_action('wp_login', static function ($user_login, $user = null) {
    $uid = 0;
    if ($user instanceof WP_User) {
        $uid = (int) $user->ID;
    } elseif (is_numeric($user)) {
        $uid = (int) $user;
    } else {
        $u = get_user_by('login', (string) $user_login);
        $uid = $u ? (int) $u->ID : 0;
    }
    if ($uid > 0 && function_exists('hw_reader_streak_touch')) {
        hw_reader_streak_touch($uid);
    }
}, 20, 2);
