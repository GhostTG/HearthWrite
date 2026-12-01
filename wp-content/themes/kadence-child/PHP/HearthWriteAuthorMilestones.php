<?php
/**
 * Author milestones & tiers — XP from publishing/engagement behaviors.
 * User meta: hw_author_xp, hw_author_tier_slug, hw_author_milestones_json, hw_author_xp_log_json
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_author_tier_definitions')) {
    /**
     * @return list<array{slug:string,name:string,xp_min:int,xp_max:int,next:string,blurb:string}>
     */
    function hw_author_tier_definitions() {
        return [
            [
                'slug' => 'ember-spark',
                'name' => __('Ember Spark', 'default'),
                'xp_min' => 0,
                'xp_max' => 999,
                'next' => __('Rising Flame', 'default'),
                'blurb' => __('You lit the first flame. Keep writing.', 'default'),
            ],
            [
                'slug' => 'rising-flame',
                'name' => __('Rising Flame', 'default'),
                'xp_min' => 1000,
                'xp_max' => 2999,
                'next' => __('Established Hearth', 'default'),
                'blurb' => __('Readers are gathering. Consistency fuels growth.', 'default'),
            ],
            [
                'slug' => 'established-hearth',
                'name' => __('Established Hearth', 'default'),
                'xp_min' => 3000,
                'xp_max' => 6999,
                'next' => __('Hearthbound', 'default'),
                'blurb' => __('Your world has a loyal circle. Deepen the craft.', 'default'),
            ],
            [
                'slug' => 'hearthbound',
                'name' => __('Hearthbound', 'default'),
                'xp_min' => 7000,
                'xp_max' => 14999,
                'next' => __('Legend of the Ember', 'default'),
                'blurb' => __('A beacon on the platform. Mentorship and mastery.', 'default'),
            ],
            [
                'slug' => 'legend-ember',
                'name' => __('Legend of the Ember', 'default'),
                'xp_min' => 15000,
                'xp_max' => 999999,
                'next' => __('—', 'default'),
                'blurb' => __('The hearth that others navigate by.', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_author_milestone_definitions')) {
    /**
     * Behavior-backed badges. Keys are stable IDs.
     *
     * @return array<string, array<string, mixed>>
     */
    function hw_author_milestone_definitions() {
        return [
            'first_story' => [
                'title' => __('First Story', 'default'),
                'blurb' => __('Published your first story shell.', 'default'),
                'xp' => 100,
                'icon' => 'book',
            ],
            'first_chapter' => [
                'title' => __('First Chapter', 'default'),
                'blurb' => __('Ship chapter one — the hardest step.', 'default'),
                'xp' => 75,
                'icon' => 'quill',
            ],
            'chapters_10' => [
                'title' => __('10 Chapters Live', 'default'),
                'blurb' => __('A real serial rhythm is forming.', 'default'),
                'xp' => 150,
                'icon' => 'layers',
            ],
            'chapters_25' => [
                'title' => __('25 Chapters Live', 'default'),
                'blurb' => __('Sustained publishing momentum.', 'default'),
                'xp' => 250,
                'icon' => 'fire',
            ],
            'readers_100' => [
                'title' => __('100 Unique Readers', 'default'),
                'blurb' => __('A hundred souls found your work.', 'default'),
                'xp' => 120,
                'icon' => 'users',
            ],
            'readers_1k' => [
                'title' => __('1K Unique Readers', 'default'),
                'blurb' => __('Your story crossed a thousand readers.', 'default'),
                'xp' => 300,
                'icon' => 'users',
            ],
            'followers_50' => [
                'title' => __('50 Followers', 'default'),
                'blurb' => __('Fifty readers chose to stay.', 'default'),
                'xp' => 140,
                'icon' => 'heart',
            ],
            'followers_250' => [
                'title' => __('250 Followers', 'default'),
                'blurb' => __('A serious following.', 'default'),
                'xp' => 280,
                'icon' => 'heart',
            ],
            'reviews_10' => [
                'title' => __('10 Ratings', 'default'),
                'blurb' => __('Enough signal for a real quality read.', 'default'),
                'xp' => 160,
                'icon' => 'star',
            ],
            'community_active' => [
                'title' => __('Community Keeper', 'default'),
                'blurb' => __('Ten topics or replies in your story spaces.', 'default'),
                'xp' => 180,
                'icon' => 'users',
            ],
            'streak_4' => [
                'title' => __('Four-Week Cadence', 'default'),
                'blurb' => __('Published in four separate weeks recently.', 'default'),
                'xp' => 200,
                'icon' => 'calendar',
            ],
        ];
    }
}

if (!function_exists('hw_author_tier_from_xp')) {
    /**
     * @return array{slug:string,name:string,xp:int,xp_max:int,xp_min:int,next:string,blurb:string,progress_pct:float}
     */
    function hw_author_tier_from_xp($xp) {
        $xp = max(0, (int) $xp);
        $tiers = hw_author_tier_definitions();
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

if (!function_exists('hw_author_milestones_load')) {
    /** @return array<string, array{unlocked_at:string}> */
    function hw_author_milestones_load($user_id) {
        $raw = (string) get_user_meta((int) $user_id, 'hw_author_milestones_json', true);
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('hw_author_milestones_save')) {
    /** @param array<string, array{unlocked_at:string}> $map */
    function hw_author_milestones_save($user_id, array $map) {
        update_user_meta((int) $user_id, 'hw_author_milestones_json', wp_json_encode($map));
    }
}

if (!function_exists('hw_author_milestones_gather_signals')) {
    /**
     * @return array<string, int|float|bool>
     */
    function hw_author_milestones_gather_signals($user_id) {
        $user_id = absint($user_id);
        $story_ids = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => ['publish', 'draft', 'private', 'pending'],
            'posts_per_page' => 200,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $story_ids = array_map('intval', $story_ids ?: []);
        $published_stories = 0;
        $readers = 0;
        $follows = 0;
        $ratings = 0;
        foreach ($story_ids as $sid) {
            if (get_post_status($sid) === 'publish') {
                $published_stories++;
            }
            $readers += (int) get_post_meta($sid, 'hw_story_unique_reader_count', true);
            $follows += (int) get_post_meta($sid, 'follow_count', true);
            $ratings += (int) get_post_meta($sid, 'hw_rating_count', true);
            if ($ratings <= 0) {
                $ratings += (int) get_post_meta($sid, 'rating_count', true);
            }
        }

        $chapter_q = new WP_Query([
            'post_type' => 'chapter',
            'author' => $user_id,
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => false,
        ]);
        $chapters_live = (int) $chapter_q->found_posts;

        $weeks = [];
        $recent = get_posts([
            'post_type' => 'chapter',
            'author' => $user_id,
            'post_status' => 'publish',
            'posts_per_page' => 40,
            'orderby' => 'date',
            'order' => 'DESC',
            'fields' => 'ids',
            'date_query' => [['after' => '90 days ago']],
            'no_found_rows' => true,
        ]);
        foreach ($recent as $cid) {
            $weeks[get_the_date('oW', $cid)] = true;
        }

        $community_posts = (int) get_user_meta($user_id, 'hw_community_topics_count', true)
            + (int) get_user_meta($user_id, 'hw_community_replies_count', true);

        return [
            'stories' => count($story_ids),
            'published_stories' => $published_stories,
            'chapters_live' => $chapters_live,
            'readers' => $readers,
            'follows' => $follows,
            'ratings' => $ratings,
            'publish_weeks' => count($weeks),
            'community_posts' => $community_posts,
        ];
    }
}

if (!function_exists('hw_author_milestones_evaluate')) {
    /**
     * Unlock milestones from signals; returns newly unlocked keys.
     *
     * @param array<string, int|float|bool> $signals
     * @return list<string>
     */
    function hw_author_milestones_evaluate($user_id, array $signals) {
        $map = hw_author_milestones_load($user_id);
        $defs = hw_author_milestone_definitions();
        $legacy = function_exists('hw_progression_legacy_author_map') ? hw_progression_legacy_author_map() : [];
        $highest = function_exists('hw_progression_highest_tiers')
            ? hw_progression_highest_tiers($user_id, 'author')
            : [];
        $checks = [
            'first_story' => ((int) ($signals['stories'] ?? 0)) >= 1,
            'first_chapter' => ((int) ($signals['chapters_live'] ?? 0)) >= 1,
            'chapters_10' => ((int) ($signals['chapters_live'] ?? 0)) >= 10,
            'chapters_25' => ((int) ($signals['chapters_live'] ?? 0)) >= 25,
            'readers_100' => ((int) ($signals['readers'] ?? 0)) >= 100,
            'readers_1k' => ((int) ($signals['readers'] ?? 0)) >= 1000,
            'followers_50' => ((int) ($signals['follows'] ?? 0)) >= 50,
            'followers_250' => ((int) ($signals['follows'] ?? 0)) >= 250,
            'reviews_10' => ((int) ($signals['ratings'] ?? 0)) >= 10,
            'community_active' => ((int) ($signals['community_posts'] ?? 0)) >= 10,
            'streak_4' => ((int) ($signals['publish_weeks'] ?? 0)) >= 4,
        ];
        $newly = [];
        $now = current_time('mysql');
        foreach ($checks as $key => $pass) {
            if (!$pass || isset($map[$key]) || empty($defs[$key])) {
                continue;
            }
            if (!empty($legacy[$key])) {
                $fam = (string) $legacy[$key]['family'];
                $need = (int) $legacy[$key]['tier'];
                if ((int) ($highest[$fam] ?? 0) >= $need) {
                    continue;
                }
            }
            $map[$key] = ['unlocked_at' => $now];
            $newly[] = $key;
        }
        if ($newly) {
            foreach ($newly as $key) {
                if (empty($legacy[$key]) || !function_exists('hw_progression_award_badge')) {
                    continue;
                }
                hw_progression_award_badge($user_id, $legacy[$key]['family'], (int) $legacy[$key]['tier']);
            }
        }
        return $newly;
    }
}

if (!function_exists('hw_author_legacy_behavior_xp_estimate')) {
    /**
     * Legacy catalog-derived XP estimate for repair tooling only — not live SoT.
     * Live author XP is event-log based via hw_progression_grant_xp / hw_progression_get_xp.
     *
     * @deprecated Use hw_progression_get_xp( $user_id, 'author' ) for live totals.
     */
    function hw_author_legacy_behavior_xp_estimate($user_id, array $signals, array $unlocked) {
        unset($user_id);
        $xp = 0;
        $xp += min(800, (int) ($signals['published_stories'] ?? 0) * 100);
        $xp += min(2000, (int) ($signals['chapters_live'] ?? 0) * 50);
        $xp += min(1500, (int) floor(((int) ($signals['readers'] ?? 0)) / 100) * 20);
        $xp += min(800, (int) floor(((int) ($signals['follows'] ?? 0)) / 10) * 15);
        $xp += min(600, (int) ($signals['ratings'] ?? 0) * 12);
        $xp += min(400, (int) ($signals['community_posts'] ?? 0) * 10);
        $xp += min(300, (int) ($signals['publish_weeks'] ?? 0) * 40);

        $defs = hw_author_milestone_definitions();
        foreach ($unlocked as $key => $_row) {
            if (!empty($defs[$key]['xp'])) {
                $xp += (int) $defs[$key]['xp'];
            }
        }
        return max(0, (int) $xp);
    }
}

if (!function_exists('hw_author_milestones_compute_xp')) {
    /**
     * @deprecated Alias of hw_author_legacy_behavior_xp_estimate — repair tools only.
     */
    function hw_author_milestones_compute_xp($user_id, array $signals, array $unlocked) {
        return hw_author_legacy_behavior_xp_estimate($user_id, $signals, $unlocked);
    }
}

if (!function_exists('hw_author_milestones_recalc')) {
    /**
     * Recalculate XP, tier, and milestones for an author.
     *
     * @return array{xp:int,tier:array,milestones:array,newly:list<string>}
     */
    function hw_author_milestones_recalc($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return ['xp' => 0, 'tier' => hw_author_tier_from_xp(0), 'milestones' => [], 'newly' => []];
        }
        if (function_exists('hw_progression_migrate_author_json')) {
            hw_progression_migrate_author_json($user_id);
        }
        $signals = hw_author_milestones_gather_signals($user_id);
        $newly = hw_author_milestones_evaluate($user_id, $signals);
        // Publish cadence weeks (stored in hw_author_streak_days for legacy meta consumers).
        $weeks = (int) ($signals['publish_weeks'] ?? 0);
        update_user_meta($user_id, 'hw_author_streak_days', $weeks);

        $family_newly = [];
        if (function_exists('hw_progression_evaluate_families')) {
            $family_newly = hw_progression_evaluate_families($user_id, 'author', $signals);
        }

        $xp = function_exists('hw_progression_get_xp')
            ? hw_progression_get_xp($user_id, 'author')
            : 0;
        $tier = hw_author_tier_from_xp($xp);
        update_user_meta($user_id, 'hw_author_xp', $xp);
        update_user_meta($user_id, 'hw_author_tier_slug', $tier['slug']);
        return [
            'xp' => $xp,
            'tier' => $tier,
            'milestones' => hw_author_milestones_load($user_id),
            'newly' => $newly,
            'family_newly' => $family_newly,
            'signals' => $signals,
        ];
    }
}

if (!function_exists('hw_author_milestones_panel_rows')) {
    /**
     * Rows for overview / milestones UI (tiered families when progression is loaded).
     * Read-only: does not recalc or award badges.
     *
     * @return list<array{key:string,title:string,date:string,locked:bool,blurb:string,icon:string}>
     */
    function hw_author_milestones_panel_rows($user_id) {
        $user_id = absint($user_id);
        if (function_exists('hw_progression_badge_wall_rows')) {
            $signals = function_exists('hw_author_milestones_gather_signals')
                ? hw_author_milestones_gather_signals($user_id)
                : [];
            $wall = hw_progression_badge_wall_rows($user_id, 'author', $signals);
            $rows = [];
            foreach ($wall as $w) {
                $tier = (int) ($w['tier'] ?? 0);
                $rows[] = [
                    'key' => (string) ($w['family'] ?? ''),
                    'family' => (string) ($w['family'] ?? ''),
                    'title' => (string) ($w['title'] ?? ''),
                    'blurb' => (string) ($w['blurb'] ?? ''),
                    'icon' => (string) ($w['icon'] ?? 'star'),
                    'locked' => !empty($w['locked']),
                    'tier' => $tier,
                    'metal' => (string) ($w['metal'] ?? ''),
                    'progress' => (int) ($w['progress'] ?? 0),
                    'next_threshold' => $w['next_threshold'] ?? null,
                    'next_label' => (string) ($w['next_label'] ?? ''),
                    'date' => $tier > 0
                        ? sprintf(
                            /* translators: %s: metal tier */
                            __('Highest: %s', 'default'),
                            (string) ($w['metal'] ?? '')
                        )
                        : (
                            !empty($w['next_label'])
                                ? sprintf(
                                    /* translators: %s: next threshold label */
                                    __('Next: %s', 'default'),
                                    (string) $w['next_label']
                                )
                                : __('In progress', 'default')
                        ),
                ];
            }
            return $rows;
        }
        $unlocked = function_exists('hw_author_milestones_load') ? hw_author_milestones_load($user_id) : [];
        $defs = hw_author_milestone_definitions();
        $rows = [];
        foreach ($defs as $key => $def) {
            $is_unlocked = isset($unlocked[$key]);
            $rows[] = [
                'key' => $key,
                'title' => (string) $def['title'],
                'blurb' => (string) $def['blurb'],
                'icon' => (string) ($def['icon'] ?? 'star'),
                'locked' => !$is_unlocked,
                'date' => $is_unlocked
                    ? sprintf(
                        /* translators: %s: datetime */
                        __('Achieved %s', 'default'),
                        mysql2date(get_option('date_format'), (string) ($unlocked[$key]['unlocked_at'] ?? ''))
                    )
                    : __('In progress', 'default'),
            ];
        }
        return $rows;
    }
}

if (!function_exists('hw_author_milestones_tier_card')) {
    /**
     * Read-only tier card for Studio / profile / nav. Never evaluates badges or grants XP.
     *
     * @return array{name:string,xp:int,xp_max:int,xp_min:int,next:string,slug:string,blurb:string,progress_pct:float}
     */
    function hw_author_milestones_tier_card($user_id) {
        $user_id = absint($user_id);
        $xp = function_exists('hw_progression_get_xp')
            ? hw_progression_get_xp($user_id, 'author')
            : max(0, (int) get_user_meta($user_id, 'hw_author_xp', true));
        $tier = hw_author_tier_from_xp($xp);
        return [
            'name' => (string) ($tier['name'] ?? __('Ember Spark', 'default')),
            'xp' => (int) ($tier['xp'] ?? 0),
            'xp_max' => (int) ($tier['xp_max'] ?? 1000),
            'xp_min' => (int) ($tier['xp_min'] ?? 0),
            'next' => (string) ($tier['next'] ?? ''),
            'slug' => (string) ($tier['slug'] ?? 'ember-spark'),
            'blurb' => (string) ($tier['blurb'] ?? ''),
            'progress_pct' => (float) ($tier['progress_pct'] ?? 0),
        ];
    }
}

add_action('transition_post_status', static function ($new, $old, $post) {
    if (!$post instanceof WP_Post) {
        return;
    }
    if (!in_array($post->post_type, ['story', 'chapter'], true)) {
        return;
    }
    if ($new !== 'publish' && $old !== 'publish') {
        return;
    }
    $uid = (int) $post->post_author;
    if ($uid > 0) {
        if ($new === 'publish' && $old !== 'publish' && $post->post_type === 'chapter' && function_exists('hw_progression_grant_xp')) {
            hw_progression_grant_xp($uid, 'author', 35, 'chapter_publish', 'chapter_' . (int) $post->ID);
            if (function_exists('hw_progression_quest_complete')) {
                hw_progression_quest_complete($uid, 'publish_chapter', 'weekly');
            }
        }
        hw_author_milestones_recalc($uid);
    }
}, 20, 3);

add_action('hw_community_after_reply', static function ($reply_id, $topic_id, $user_id) {
    unset($reply_id, $topic_id);
    $user_id = absint($user_id);
    if ($user_id > 0) {
        hw_author_milestones_recalc($user_id);
    }
}, 10, 3);
