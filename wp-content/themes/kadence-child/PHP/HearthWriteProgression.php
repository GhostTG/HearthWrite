<?php
/**
 * Dual-track RPG progression — shared XP grants, badge table, catalog.
 * Tracks: reader (Wanderer) | author (Emberwright). XP pools never mix.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_PROGRESSION_DB_VERSION')) {
    define('HW_PROGRESSION_DB_VERSION', 1);
}

if (!function_exists('hw_progression_tracks')) {
    /** @return list<string> */
    function hw_progression_tracks() {
        return ['reader', 'author'];
    }
}

if (!function_exists('hw_progression_tier_metal')) {
    /**
     * Display metal for badge tier 1..4.
     *
     * @return string
     */
    function hw_progression_tier_metal($tier) {
        $map = [
            1 => __('Bronze', 'default'),
            2 => __('Silver', 'default'),
            3 => __('Gold', 'default'),
            4 => __('Ember', 'default'),
        ];
        $tier = max(1, min(4, (int) $tier));
        return $map[$tier];
    }
}

if (!function_exists('hw_progression_daily_cap')) {
    function hw_progression_daily_cap($track) {
        $track = sanitize_key((string) $track);
        return $track === 'author' ? 400 : 250;
    }
}

if (!function_exists('hw_progression_install')) {
    function hw_progression_install() {
        $ver = (int) get_option('hw_progression_db_version', 0);
        if ($ver >= HW_PROGRESSION_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $badges = (function_exists('hw_table_name') ? hw_table_name('hw_user_badges') : $wpdb->prefix . 'hw_user_badges');
        $log = (function_exists('hw_table_name') ? hw_table_name('hw_progression_log') : $wpdb->prefix . 'hw_progression_log');

        dbDelta("CREATE TABLE {$badges} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            track VARCHAR(16) NOT NULL,
            family VARCHAR(64) NOT NULL,
            tier TINYINT UNSIGNED NOT NULL DEFAULT 1,
            unlocked_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY user_family_tier (user_id, family, tier),
            KEY user_track (user_id, track),
            KEY family_lookup (family, tier)
        ) {$charset};");

        dbDelta("CREATE TABLE {$log} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            track VARCHAR(16) NOT NULL,
            amount INT NOT NULL DEFAULT 0,
            reason VARCHAR(64) NOT NULL DEFAULT '',
            ref_key VARCHAR(128) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY user_created (user_id, created_at),
            KEY user_reason_ref (user_id, reason, ref_key)
        ) {$charset};");

        update_option('hw_progression_db_version', HW_PROGRESSION_DB_VERSION, false);
    }
}
add_action('init', 'hw_progression_install', 8);

if (!function_exists('hw_progression_badges_table')) {
    function hw_progression_badges_table() {
        global $wpdb;
        return function_exists('hw_table_name') ? hw_table_name('hw_user_badges') : $wpdb->prefix . 'hw_user_badges';
    }
}

if (!function_exists('hw_progression_log_table')) {
    function hw_progression_log_table() {
        global $wpdb;
        return function_exists('hw_table_name') ? hw_table_name('hw_progression_log') : $wpdb->prefix . 'hw_progression_log';
    }
}

if (!function_exists('hw_progression_badge_catalog')) {
    /**
     * Tiered badge families for both tracks.
     *
     * @return array<string, array{
     *   track:string,title:string,blurb:string,icon:string,
     *   tiers:list<array{tier:int,threshold:int,label:string,xp:int}>,
     *   signal:string
     * }>
     */
    function hw_progression_badge_catalog() {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [
            // —— Reader / Wanderer ——
            'reader_chapters' => [
                'track' => 'reader',
                'title' => __('Chapter Path', 'default'),
                'blurb' => __('Chapters you finished reading.', 'default'),
                'icon' => 'book',
                'signal' => 'chapters_completed',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 10, 'label' => __('10 chapters', 'default'), 'xp' => 40],
                    ['tier' => 2, 'threshold' => 50, 'label' => __('50 chapters', 'default'), 'xp' => 80],
                    ['tier' => 3, 'threshold' => 200, 'label' => __('200 chapters', 'default'), 'xp' => 160],
                    ['tier' => 4, 'threshold' => 1000, 'label' => __('1000 chapters', 'default'), 'xp' => 320],
                ],
            ],
            'reader_completions' => [
                'track' => 'reader',
                'title' => __('Story Closer', 'default'),
                'blurb' => __('Stories marked completed on your shelf.', 'default'),
                'icon' => 'bookmark',
                'signal' => 'stories_completed',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('First finish', 'default'), 'xp' => 50],
                    ['tier' => 2, 'threshold' => 5, 'label' => __('5 finishes', 'default'), 'xp' => 100],
                    ['tier' => 3, 'threshold' => 25, 'label' => __('25 finishes', 'default'), 'xp' => 200],
                    ['tier' => 4, 'threshold' => 100, 'label' => __('100 finishes', 'default'), 'xp' => 400],
                ],
            ],
            'reader_streak' => [
                'track' => 'reader',
                'title' => __('Ember Streak', 'default'),
                'blurb' => __('Consecutive days with real reading.', 'default'),
                'icon' => 'fire',
                'signal' => 'streak_days',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 3, 'label' => __('3-day streak', 'default'), 'xp' => 30],
                    ['tier' => 2, 'threshold' => 7, 'label' => __('7-day streak', 'default'), 'xp' => 70],
                    ['tier' => 3, 'threshold' => 30, 'label' => __('30-day streak', 'default'), 'xp' => 180],
                    ['tier' => 4, 'threshold' => 100, 'label' => __('100-day streak', 'default'), 'xp' => 400],
                ],
            ],
            'reader_explorer' => [
                'track' => 'reader',
                'title' => __('Genre Wanderer', 'default'),
                'blurb' => __('Distinct story authors you have opened.', 'default'),
                'icon' => 'compass',
                'signal' => 'authors_sampled',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 3, 'label' => __('3 authors', 'default'), 'xp' => 25],
                    ['tier' => 2, 'threshold' => 10, 'label' => __('10 authors', 'default'), 'xp' => 60],
                    ['tier' => 3, 'threshold' => 25, 'label' => __('25 authors', 'default'), 'xp' => 120],
                    ['tier' => 4, 'threshold' => 50, 'label' => __('50 authors', 'default'), 'xp' => 240],
                ],
            ],
            'reader_reviewer' => [
                'track' => 'reader',
                'title' => __('Thoughtful Critic', 'default'),
                'blurb' => __('Stories you have rated.', 'default'),
                'icon' => 'star',
                'signal' => 'ratings_given',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('First rating', 'default'), 'xp' => 40],
                    ['tier' => 2, 'threshold' => 5, 'label' => __('5 ratings', 'default'), 'xp' => 80],
                    ['tier' => 3, 'threshold' => 20, 'label' => __('20 ratings', 'default'), 'xp' => 160],
                    ['tier' => 4, 'threshold' => 50, 'label' => __('50 ratings', 'default'), 'xp' => 300],
                ],
            ],
            'reader_community' => [
                'track' => 'reader',
                'title' => __('Commons Voice', 'default'),
                'blurb' => __('Topics and replies you posted (rep-aware).', 'default'),
                'icon' => 'users',
                'signal' => 'community_posts',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 5, 'label' => __('5 posts', 'default'), 'xp' => 35],
                    ['tier' => 2, 'threshold' => 25, 'label' => __('25 posts', 'default'), 'xp' => 90],
                    ['tier' => 3, 'threshold' => 100, 'label' => __('100 posts', 'default'), 'xp' => 180],
                    ['tier' => 4, 'threshold' => 250, 'label' => __('250 posts', 'default'), 'xp' => 350],
                ],
            ],
            'reader_prompts' => [
                'track' => 'reader',
                'title' => __('Prompt Quill', 'default'),
                'blurb' => __('Published Weekly Prompt responses.', 'default'),
                'icon' => 'quill',
                'signal' => 'prompts_published',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('First response', 'default'), 'xp' => 40],
                    ['tier' => 2, 'threshold' => 5, 'label' => __('5 prompts', 'default'), 'xp' => 80],
                    ['tier' => 3, 'threshold' => 10, 'label' => __('10 prompts', 'default'), 'xp' => 160],
                    ['tier' => 4, 'threshold' => 25, 'label' => __('25 prompts', 'default'), 'xp' => 320],
                ],
            ],
            'reader_prompt_votes' => [
                'track' => 'reader',
                'title' => __('Prompt Applause', 'default'),
                'blurb' => __('Votes received on your Weekly Prompt entries.', 'default'),
                'icon' => 'heart',
                'signal' => 'prompt_votes_received',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 10, 'label' => __('10 votes', 'default'), 'xp' => 35],
                    ['tier' => 2, 'threshold' => 50, 'label' => __('50 votes', 'default'), 'xp' => 90],
                    ['tier' => 3, 'threshold' => 200, 'label' => __('200 votes', 'default'), 'xp' => 180],
                    ['tier' => 4, 'threshold' => 500, 'label' => __('500 votes', 'default'), 'xp' => 350],
                ],
            ],
            'reader_prompt_streak' => [
                'track' => 'reader',
                'title' => __('Prompt Ember', 'default'),
                'blurb' => __('Consecutive prompt weeks with a published response.', 'default'),
                'icon' => 'fire',
                'signal' => 'prompt_streak_weeks',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 3, 'label' => __('3-week streak', 'default'), 'xp' => 40],
                    ['tier' => 2, 'threshold' => 10, 'label' => __('10-week streak', 'default'), 'xp' => 100],
                    ['tier' => 3, 'threshold' => 25, 'label' => __('25-week streak', 'default'), 'xp' => 220],
                    ['tier' => 4, 'threshold' => 50, 'label' => __('50-week streak', 'default'), 'xp' => 400],
                ],
            ],
            'reader_prompt_place' => [
                'track' => 'reader',
                'title' => __('Prompt Laurels', 'default'),
                'blurb' => __('Leaderboard placements when a prompt closes.', 'default'),
                'icon' => 'trophy',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('Top 10', 'default'), 'xp' => 60],
                    ['tier' => 2, 'threshold' => 2, 'label' => __('Top 3', 'default'), 'xp' => 120],
                    ['tier' => 3, 'threshold' => 3, 'label' => __('Champion', 'default'), 'xp' => 200],
                    ['tier' => 4, 'threshold' => 9999, 'label' => __('Hall reserved', 'default'), 'xp' => 0],
                ],
            ],
            // —— Author / Emberwright ——
            'author_chapters' => [
                'track' => 'author',
                'title' => __('Serial Cadence', 'default'),
                'blurb' => __('Live chapters you have published.', 'default'),
                'icon' => 'quill',
                'signal' => 'chapters_live',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('First chapter', 'default'), 'xp' => 75],
                    ['tier' => 2, 'threshold' => 10, 'label' => __('10 chapters', 'default'), 'xp' => 150],
                    ['tier' => 3, 'threshold' => 25, 'label' => __('25 chapters', 'default'), 'xp' => 250],
                    ['tier' => 4, 'threshold' => 100, 'label' => __('100 chapters', 'default'), 'xp' => 500],
                ],
            ],
            'author_readers' => [
                'track' => 'author',
                'title' => __('Gathered Flames', 'default'),
                'blurb' => __('Unique readers across your stories.', 'default'),
                'icon' => 'users',
                'signal' => 'readers',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 100, 'label' => __('100 readers', 'default'), 'xp' => 120],
                    ['tier' => 2, 'threshold' => 1000, 'label' => __('1K readers', 'default'), 'xp' => 300],
                    ['tier' => 3, 'threshold' => 10000, 'label' => __('10K readers', 'default'), 'xp' => 600],
                    ['tier' => 4, 'threshold' => 50000, 'label' => __('50K readers', 'default'), 'xp' => 1200],
                ],
            ],
            'author_followers' => [
                'track' => 'author',
                'title' => __('Loyal Circle', 'default'),
                'blurb' => __('Followers across your catalog.', 'default'),
                'icon' => 'heart',
                'signal' => 'follows',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 50, 'label' => __('50 followers', 'default'), 'xp' => 140],
                    ['tier' => 2, 'threshold' => 250, 'label' => __('250 followers', 'default'), 'xp' => 280],
                    ['tier' => 3, 'threshold' => 1000, 'label' => __('1K followers', 'default'), 'xp' => 500],
                    ['tier' => 4, 'threshold' => 5000, 'label' => __('5K followers', 'default'), 'xp' => 900],
                ],
            ],
            'author_cadence' => [
                'track' => 'author',
                'title' => __('Publish Rhythm', 'default'),
                'blurb' => __('Distinct weeks with a published chapter.', 'default'),
                'icon' => 'calendar',
                'signal' => 'publish_weeks',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 4, 'label' => __('4 weeks', 'default'), 'xp' => 200],
                    ['tier' => 2, 'threshold' => 12, 'label' => __('12 weeks', 'default'), 'xp' => 350],
                    ['tier' => 3, 'threshold' => 26, 'label' => __('26 weeks', 'default'), 'xp' => 500],
                    ['tier' => 4, 'threshold' => 52, 'label' => __('52 weeks', 'default'), 'xp' => 800],
                ],
            ],
            'author_community' => [
                'track' => 'author',
                'title' => __('Hearth Keeper', 'default'),
                'blurb' => __('Topics and replies in story communities.', 'default'),
                'icon' => 'campfire',
                'signal' => 'community_posts',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 10, 'label' => __('10 posts', 'default'), 'xp' => 180],
                    ['tier' => 2, 'threshold' => 50, 'label' => __('50 posts', 'default'), 'xp' => 280],
                    ['tier' => 3, 'threshold' => 150, 'label' => __('150 posts', 'default'), 'xp' => 400],
                    ['tier' => 4, 'threshold' => 400, 'label' => __('400 posts', 'default'), 'xp' => 650],
                ],
            ],
            'author_stories' => [
                'track' => 'author',
                'title' => __('Worldsmith', 'default'),
                'blurb' => __('Story shells you have created.', 'default'),
                'icon' => 'book',
                'signal' => 'stories',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('First story', 'default'), 'xp' => 100],
                    ['tier' => 2, 'threshold' => 3, 'label' => __('3 stories', 'default'), 'xp' => 200],
                    ['tier' => 3, 'threshold' => 5, 'label' => __('5 stories', 'default'), 'xp' => 350],
                    ['tier' => 4, 'threshold' => 10, 'label' => __('10 stories', 'default'), 'xp' => 600],
                ],
            ],
        ];
        return $cache;
    }
}

if (!function_exists('hw_progression_legacy_author_map')) {
    /**
     * Map old flat milestone keys → family + tier.
     *
     * @return array<string, array{family:string,tier:int}>
     */
    function hw_progression_legacy_author_map() {
        return [
            'first_story' => ['family' => 'author_stories', 'tier' => 1],
            'first_chapter' => ['family' => 'author_chapters', 'tier' => 1],
            'chapters_10' => ['family' => 'author_chapters', 'tier' => 2],
            'chapters_25' => ['family' => 'author_chapters', 'tier' => 3],
            'readers_100' => ['family' => 'author_readers', 'tier' => 1],
            'readers_1k' => ['family' => 'author_readers', 'tier' => 2],
            'followers_50' => ['family' => 'author_followers', 'tier' => 1],
            'followers_250' => ['family' => 'author_followers', 'tier' => 2],
            'community_active' => ['family' => 'author_community', 'tier' => 1],
            'streak_4' => ['family' => 'author_cadence', 'tier' => 1],
            'reviews_10' => ['family' => 'author_stories', 'tier' => 1], // soft map; ratings still feed XP
        ];
    }
}

if (!function_exists('hw_progression_xp_meta_key')) {
    function hw_progression_xp_meta_key($track) {
        return sanitize_key((string) $track) === 'author' ? 'hw_author_xp' : 'hw_reader_xp';
    }
}

if (!function_exists('hw_progression_tier_meta_key')) {
    function hw_progression_tier_meta_key($track) {
        return sanitize_key((string) $track) === 'author' ? 'hw_author_tier_slug' : 'hw_reader_tier_slug';
    }
}

if (!function_exists('hw_progression_get_xp')) {
    function hw_progression_get_xp($user_id, $track) {
        return max(0, (int) get_user_meta((int) $user_id, hw_progression_xp_meta_key($track), true));
    }
}

if (!function_exists('hw_progression_set_xp')) {
    function hw_progression_set_xp($user_id, $track, $xp) {
        $xp = max(0, (int) $xp);
        update_user_meta((int) $user_id, hw_progression_xp_meta_key($track), $xp);
        $tier_fn = $track === 'author' ? 'hw_author_tier_from_xp' : 'hw_reader_tier_from_xp';
        if (function_exists($tier_fn)) {
            $tier = call_user_func($tier_fn, $xp);
            update_user_meta((int) $user_id, hw_progression_tier_meta_key($track), (string) ($tier['slug'] ?? ''));
        }
        return $xp;
    }
}

if (!function_exists('hw_progression_compute_reader_behavior_xp')) {
    /**
     * Estimate reader XP from behavior signals (repair baseline only — not applied on profile view).
     *
     * @param array<string, int> $signals
     */
    function hw_progression_compute_reader_behavior_xp($user_id, array $signals) {
        unset($user_id);
        $behavior = 0;
        $behavior += min(2000, (int) floor(((int) ($signals['chapters_completed'] ?? 0)) / 5) * 15);
        $behavior += min(800, ((int) ($signals['stories_completed'] ?? 0)) * 40);
        $behavior += min(400, ((int) ($signals['ratings_given'] ?? 0)) * 25);
        $behavior += min(300, (int) floor(((int) ($signals['community_posts'] ?? 0)) / 5) * 10);
        $behavior += min(200, ((int) ($signals['streak_longest'] ?? 0)) * 5);
        return max(0, (int) $behavior);
    }
}

if (!function_exists('hw_progression_reconcile_behavior_xp')) {
    /**
     * One-time grant-backfill when behavior baseline exceeds logged XP (CLI / repair tool).
     *
     * @return array{granted:int,total:int,reconciled:bool}
     */
    function hw_progression_reconcile_behavior_xp($user_id, $track, $behavior_xp) {
        $user_id = absint($user_id);
        $track = sanitize_key((string) $track);
        $behavior_xp = max(0, (int) $behavior_xp);
        $granted = hw_progression_get_xp($user_id, $track);
        if ($behavior_xp <= $granted) {
            return ['granted' => 0, 'total' => $granted, 'reconciled' => false];
        }
        $delta = $behavior_xp - $granted;
        $result = hw_progression_grant_xp(
            $user_id,
            $track,
            $delta,
            'behavior_reconcile',
            'reconcile:' . $track . ':' . $user_id
        );
        return [
            'granted' => (int) ($result['granted'] ?? 0),
            'total' => (int) ($result['total'] ?? $granted),
            'reconciled' => !empty($result['granted']),
        ];
    }
}

if (!function_exists('hw_progression_daily_earned')) {
    function hw_progression_daily_earned($user_id, $track) {
        global $wpdb;
        $tbl = hw_progression_log_table();
        $day = current_time('Y-m-d');
        $sum = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount),0) FROM {$tbl} WHERE user_id=%d AND track=%s AND created_at >= %s AND amount > 0",
            (int) $user_id,
            sanitize_key((string) $track),
            $day . ' 00:00:00'
        ));
        return max(0, (int) $sum);
    }
}

if (!function_exists('hw_progression_grant_xp')) {
    /**
     * Grant XP with daily caps. Idempotent when $ref is non-empty.
     *
     * @return array{granted:int,total:int,capped:bool,duplicate:bool}
     */
    function hw_progression_grant_xp($user_id, $track, $amount, $reason = '', $ref = '') {
        $user_id = absint($user_id);
        $track = sanitize_key((string) $track);
        $amount = (int) $amount;
        $reason = sanitize_key((string) $reason);
        $ref = sanitize_text_field((string) $ref);

        $empty = ['granted' => 0, 'total' => 0, 'capped' => false, 'duplicate' => false];
        if ($user_id <= 0 || !in_array($track, hw_progression_tracks(), true) || $amount === 0) {
            $empty['total'] = hw_progression_get_xp($user_id, $track);
            return $empty;
        }

        global $wpdb;
        $tbl = hw_progression_log_table();

        if ($ref !== '') {
            $exists = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$tbl} WHERE user_id=%d AND reason=%s AND ref_key=%s LIMIT 1",
                $user_id,
                $reason,
                $ref
            ));
            if ($exists > 0) {
                return [
                    'granted' => 0,
                    'total' => hw_progression_get_xp($user_id, $track),
                    'capped' => false,
                    'duplicate' => true,
                ];
            }
        }

        $capped = false;
        if ($amount > 0) {
            $earned = hw_progression_daily_earned($user_id, $track);
            $cap = hw_progression_daily_cap($track);
            $room = max(0, $cap - $earned);
            if ($room <= 0) {
                return [
                    'granted' => 0,
                    'total' => hw_progression_get_xp($user_id, $track),
                    'capped' => true,
                    'duplicate' => false,
                ];
            }
            if ($amount > $room) {
                $amount = $room;
                $capped = true;
            }
        }

        $wpdb->insert(
            $tbl,
            [
                'user_id' => $user_id,
                'track' => $track,
                'amount' => $amount,
                'reason' => $reason !== '' ? $reason : 'grant',
                'ref_key' => $ref,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%s', '%d', '%s', '%s', '%s']
        );

        $total = hw_progression_get_xp($user_id, $track) + $amount;
        hw_progression_set_xp($user_id, $track, $total);

        /**
         * @param int    $user_id
         * @param string $track
         * @param int    $amount
         * @param string $reason
         * @param int    $total
         */
        do_action('hw_progression_xp_granted', $user_id, $track, $amount, $reason, $total);

        return [
            'granted' => $amount,
            'total' => $total,
            'capped' => $capped,
            'duplicate' => false,
        ];
    }
}

if (!function_exists('hw_progression_award_badge')) {
    /**
     * Award a badge tier (idempotent). Returns true if newly awarded.
     */
    function hw_progression_award_badge($user_id, $family, $tier) {
        $user_id = absint($user_id);
        $family = sanitize_key((string) $family);
        $tier = max(1, min(4, (int) $tier));
        $catalog = hw_progression_badge_catalog();
        if ($user_id <= 0 || empty($catalog[$family])) {
            return false;
        }
        $def = $catalog[$family];
        $track = (string) $def['track'];
        $tier_def = null;
        foreach ($def['tiers'] as $t) {
            if ((int) $t['tier'] === $tier) {
                $tier_def = $t;
                break;
            }
        }
        if (!$tier_def) {
            return false;
        }

        global $wpdb;
        $tbl = hw_progression_badges_table();
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$tbl} WHERE user_id=%d AND family=%s AND tier=%d LIMIT 1",
            $user_id,
            $family,
            $tier
        ));
        if ($exists > 0) {
            return false;
        }

        // Ensure lower tiers exist.
        for ($i = 1; $i < $tier; $i++) {
            hw_progression_award_badge($user_id, $family, $i);
        }

        $inserted = $wpdb->insert(
            $tbl,
            [
                'user_id' => $user_id,
                'track' => $track,
                'family' => $family,
                'tier' => $tier,
                'unlocked_at' => current_time('mysql'),
            ],
            ['%d', '%s', '%s', '%d', '%s']
        );
        if (!$inserted) {
            return false;
        }

        $xp = (int) ($tier_def['xp'] ?? 0);
        if ($xp > 0) {
            hw_progression_grant_xp($user_id, $track, $xp, 'badge_' . $family, $family . '_t' . $tier);
        }

        $pending = get_user_meta($user_id, 'hw_progression_pending_unlocks', true);
        if (!is_array($pending)) {
            $pending = [];
        }
        $pending[] = [
            'family' => $family,
            'tier' => $tier,
            'title' => (string) $def['title'],
            'metal' => hw_progression_tier_metal($tier),
            'track' => $track,
            'at' => time(),
        ];
        update_user_meta($user_id, 'hw_progression_pending_unlocks', array_slice($pending, -12));

        do_action('hw_progression_badge_awarded', $user_id, $family, $tier, $track);
        return true;
    }
}

if (!function_exists('hw_progression_user_badges')) {
    /**
     * @return list<array{family:string,tier:int,track:string,unlocked_at:string}>
     */
    function hw_progression_user_badges($user_id, $track = '') {
        global $wpdb;
        $tbl = hw_progression_badges_table();
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        if ($track !== '') {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT family, tier, track, unlocked_at FROM {$tbl} WHERE user_id=%d AND track=%s ORDER BY family ASC, tier ASC",
                $user_id,
                sanitize_key($track)
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT family, tier, track, unlocked_at FROM {$tbl} WHERE user_id=%d ORDER BY track ASC, family ASC, tier ASC",
                $user_id
            ), ARRAY_A);
        }
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_progression_highest_tiers')) {
    /**
     * @return array<string, int> family => highest tier
     */
    function hw_progression_highest_tiers($user_id, $track = '') {
        $out = [];
        foreach (hw_progression_user_badges($user_id, $track) as $row) {
            $f = (string) $row['family'];
            $t = (int) $row['tier'];
            if (!isset($out[$f]) || $t > $out[$f]) {
                $out[$f] = $t;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_progression_evaluate_families')) {
    /**
     * Award badge tiers from signal map for one track.
     *
     * @param array<string, int|float> $signals
     * @return list<array{family:string,tier:int}>
     */
    function hw_progression_evaluate_families($user_id, $track, array $signals) {
        $user_id = absint($user_id);
        $track = sanitize_key((string) $track);
        $newly = [];
        $highest = hw_progression_highest_tiers($user_id, $track);
        foreach (hw_progression_badge_catalog() as $family => $def) {
            if ((string) $def['track'] !== $track) {
                continue;
            }
            $signal_key = (string) ($def['signal'] ?? '');
            $value = (int) ($signals[$signal_key] ?? 0);
            foreach ($def['tiers'] as $t) {
                $tier = (int) $t['tier'];
                $need = (int) $t['threshold'];
                if ($value < $need) {
                    break;
                }
                $cur = (int) ($highest[$family] ?? 0);
                if ($tier <= $cur) {
                    continue;
                }
                if (hw_progression_award_badge($user_id, $family, $tier)) {
                    $newly[] = ['family' => $family, 'tier' => $tier];
                    $highest[$family] = $tier;
                }
            }
        }
        return $newly;
    }
}

if (!function_exists('hw_progression_migrate_author_json')) {
    /** One-time migrate hw_author_milestones_json → badge table. */
    function hw_progression_migrate_author_json($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        if (get_user_meta($user_id, 'hw_progression_author_migrated', true) === '1') {
            return;
        }
        $map = function_exists('hw_author_milestones_load') ? hw_author_milestones_load($user_id) : [];
        $legacy = hw_progression_legacy_author_map();
        foreach ($map as $key => $_row) {
            if (empty($legacy[$key])) {
                continue;
            }
            hw_progression_award_badge($user_id, $legacy[$key]['family'], (int) $legacy[$key]['tier']);
        }
        update_user_meta($user_id, 'hw_progression_author_migrated', '1');
    }
}

if (!function_exists('hw_progression_recent_log')) {
    /**
     * @return list<array{amount:int,reason:string,ref_key:string,created_at:string,track:string}>
     */
    function hw_progression_recent_log($user_id, $limit = 12, $track = '') {
        global $wpdb;
        $tbl = hw_progression_log_table();
        $user_id = absint($user_id);
        $limit = max(1, min(40, (int) $limit));
        if ($track !== '') {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT amount, reason, ref_key, created_at, track FROM {$tbl} WHERE user_id=%d AND track=%s ORDER BY id DESC LIMIT %d",
                $user_id,
                sanitize_key($track),
                $limit
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT amount, reason, ref_key, created_at, track FROM {$tbl} WHERE user_id=%d ORDER BY id DESC LIMIT %d",
                $user_id,
                $limit
            ), ARRAY_A);
        }
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_progression_featured_get')) {
    /** @return list<string> family keys */
    function hw_progression_featured_get($user_id) {
        $raw = get_user_meta((int) $user_id, 'hw_profile_featured_badges', true);
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_filter(array_map('sanitize_key', $raw)));
    }
}

if (!function_exists('hw_progression_featured_set')) {
    /** @param list<string> $families */
    function hw_progression_featured_set($user_id, array $families) {
        $families = array_slice(array_values(array_unique(array_map('sanitize_key', $families))), 0, 6);
        update_user_meta((int) $user_id, 'hw_profile_featured_badges', $families);
        return $families;
    }
}

if (!function_exists('hw_progression_consume_pending_unlocks')) {
    /** @return list<array> */
    function hw_progression_consume_pending_unlocks($user_id) {
        $user_id = absint($user_id);
        $pending = get_user_meta($user_id, 'hw_progression_pending_unlocks', true);
        delete_user_meta($user_id, 'hw_progression_pending_unlocks');
        return is_array($pending) ? $pending : [];
    }
}

if (!function_exists('hw_progression_badge_wall_rows')) {
    /**
     * UI rows for a track's badge wall.
     *
     * @return list<array<string,mixed>>
     */
    function hw_progression_badge_wall_rows($user_id, $track, array $signals = []) {
        $highest = hw_progression_highest_tiers($user_id, $track);
        $rows = [];
        foreach (hw_progression_badge_catalog() as $family => $def) {
            if ((string) $def['track'] !== $track) {
                continue;
            }
            $cur = (int) ($highest[$family] ?? 0);
            $signal_key = (string) ($def['signal'] ?? '');
            $value = (int) ($signals[$signal_key] ?? 0);
            $next = null;
            foreach ($def['tiers'] as $t) {
                if ((int) $t['tier'] === $cur + 1) {
                    $next = $t;
                    break;
                }
            }
            $rows[] = [
                'family' => $family,
                'title' => (string) $def['title'],
                'blurb' => (string) $def['blurb'],
                'icon' => (string) ($def['icon'] ?? 'star'),
                'tier' => $cur,
                'metal' => $cur > 0 ? hw_progression_tier_metal($cur) : '',
                'locked' => $cur <= 0,
                'progress' => $value,
                'next_threshold' => $next ? (int) $next['threshold'] : null,
                'next_label' => $next ? (string) $next['label'] : '',
                'tiers' => $def['tiers'],
            ];
        }
        return $rows;
    }
}

if (!function_exists('hw_progression_quest_state')) {
    /**
     * Daily / weekly quest strip (self view).
     *
     * @return array{daily:list<array>,weekly:list<array>}
     */
    function hw_progression_quest_state($user_id) {
        $user_id = absint($user_id);
        $day = current_time('Y-m-d');
        $week = current_time('oW');
        $meta = get_user_meta($user_id, 'hw_progression_quests', true);
        if (!is_array($meta)) {
            $meta = [];
        }
        $daily_done = (array) ($meta['daily'][$day] ?? []);
        $weekly_done = (array) ($meta['weekly'][$week] ?? []);

        $daily = [
            [
                'id' => 'read_chapter',
                'label' => __('Read a chapter', 'default'),
                'done' => !empty($daily_done['read_chapter']),
                'xp' => 15,
            ],
            [
                'id' => 'community_react',
                'label' => __('React once in community', 'default'),
                'done' => !empty($daily_done['community_react']),
                'xp' => 10,
            ],
            [
                'id' => 'chapter_comment',
                'label' => __('Leave a chapter comment', 'default'),
                'done' => !empty($daily_done['chapter_comment']),
                'xp' => 12,
            ],
            [
                'id' => 'community_post',
                'label' => __('Post in community', 'default'),
                'done' => !empty($daily_done['community_post']),
                'xp' => 12,
            ],
        ];
        $weekly = [
            [
                'id' => 'finish_story',
                'label' => __('Finish a story (shelf)', 'default'),
                'done' => !empty($weekly_done['finish_story']),
                'xp' => 60,
            ],
            [
                'id' => 'publish_chapter',
                'label' => __('Publish a chapter', 'default'),
                'done' => !empty($weekly_done['publish_chapter']),
                'xp' => 80,
            ],
            [
                'id' => 'leave_review',
                'label' => __('Leave a rating', 'default'),
                'done' => !empty($weekly_done['leave_review']),
                'xp' => 40,
            ],
            [
                'id' => 'arena_response',
                'label' => __('Submit a Weekly Prompt response', 'default'),
                'done' => !empty($weekly_done['arena_response']),
                'xp' => 50,
            ],
            [
                'id' => 'follow_story',
                'label' => __('Follow a story', 'default'),
                'done' => !empty($weekly_done['follow_story']),
                'xp' => 20,
            ],
        ];
        return ['daily' => $daily, 'weekly' => $weekly];
    }
}

if (!function_exists('hw_progression_quest_complete')) {
    function hw_progression_quest_complete($user_id, $quest_id, $period = 'daily') {
        $user_id = absint($user_id);
        $quest_id = sanitize_key((string) $quest_id);
        $period = $period === 'weekly' ? 'weekly' : 'daily';
        if ($user_id <= 0 || $quest_id === '') {
            return false;
        }
        $key = $period === 'weekly' ? current_time('oW') : current_time('Y-m-d');
        $meta = get_user_meta($user_id, 'hw_progression_quests', true);
        if (!is_array($meta)) {
            $meta = [];
        }
        if (!isset($meta[$period]) || !is_array($meta[$period])) {
            $meta[$period] = [];
        }
        if (!isset($meta[$period][$key]) || !is_array($meta[$period][$key])) {
            $meta[$period][$key] = [];
        }
        if (!empty($meta[$period][$key][$quest_id])) {
            return false;
        }
        $meta[$period][$key][$quest_id] = 1;
        // Prune old keys.
        if (count($meta[$period]) > 14) {
            $meta[$period] = array_slice($meta[$period], -10, null, true);
        }
        update_user_meta($user_id, 'hw_progression_quests', $meta);

        $xp_map = [
            'read_chapter' => ['track' => 'reader', 'xp' => 15],
            'community_react' => ['track' => 'reader', 'xp' => 10],
            'chapter_comment' => ['track' => 'reader', 'xp' => 12],
            'community_post' => ['track' => 'reader', 'xp' => 12],
            'finish_story' => ['track' => 'reader', 'xp' => 60],
            'leave_review' => ['track' => 'reader', 'xp' => 40],
            'publish_chapter' => ['track' => 'author', 'xp' => 80],
            'arena_response' => ['track' => 'reader', 'xp' => 50],
            'follow_story' => ['track' => 'reader', 'xp' => 20],
        ];
        if (!empty($xp_map[$quest_id])) {
            hw_progression_grant_xp(
                $user_id,
                $xp_map[$quest_id]['track'],
                (int) $xp_map[$quest_id]['xp'],
                'quest_' . $quest_id,
                $period . '_' . $key . '_' . $quest_id
            );
        }
        return true;
    }
}

if (!function_exists('hw_progression_user_created_quests_enabled')) {
    /**
     * Trust-gated user-created quests (Phase 5 scaffold — off by default).
     */
    function hw_progression_user_created_quests_enabled($user_id = 0) {
        return (bool) apply_filters('hw_progression_user_created_quests_enabled', false, absint($user_id));
    }
}

/* ============================================================
   EARN HOOKS (write-path evaluation)
============================================================ */

add_action('hw_tracking_chapter_completed', static function ($story_id, $chapter_id, $reader_key, $is_new) {
    if (!$is_new || !is_string($reader_key) || strpos($reader_key, 'user_') !== 0) {
        return;
    }
    $uid = absint(substr($reader_key, 5));
    if ($uid <= 0) {
        return;
    }
    if (function_exists('hw_reader_streak_touch')) {
        hw_reader_streak_touch($uid);
    }
    hw_progression_grant_xp($uid, 'reader', 20, 'chapter_complete', 'chapter_' . absint($chapter_id));
    if (function_exists('hw_reader_milestones_recalc')) {
        hw_reader_milestones_recalc($uid);
    }
}, 10, 4);

add_action('hw_reader_status_changed', static function ($story_id, $status, $old_status, $reader_key) {
    if (!is_string($reader_key) || strpos($reader_key, 'user_') !== 0) {
        return;
    }
    $uid = absint(substr($reader_key, 5));
    if ($uid <= 0 || $status === $old_status || $status === 'none') {
        return;
    }
    hw_progression_grant_xp($uid, 'reader', 8, 'shelf_status', 'shelf_' . sanitize_key($status) . '_' . absint($story_id));
    if ($status === 'completed' && function_exists('hw_progression_quest_complete')) {
        hw_progression_quest_complete($uid, 'finish_story', 'weekly');
    }
    if (function_exists('hw_reader_milestones_recalc')) {
        hw_reader_milestones_recalc($uid);
    }
}, 10, 4);

add_action('hw_review_submitted', static function ($story_id, $interaction_id, $reader_key, $is_new_review) {
    unset($interaction_id);
    if (!$is_new_review || !is_string($reader_key) || strpos($reader_key, 'user_') !== 0) {
        return;
    }
    $uid = absint(substr($reader_key, 5));
    if ($uid <= 0) {
        return;
    }
    hw_progression_grant_xp($uid, 'reader', 35, 'review', 'review_story_' . absint($story_id));
    if (function_exists('hw_progression_quest_complete')) {
        hw_progression_quest_complete($uid, 'leave_review', 'weekly');
    }
    if (function_exists('hw_reader_milestones_recalc')) {
        hw_reader_milestones_recalc($uid);
    }
}, 10, 4);

add_action('hw_community_after_reply', static function ($reply_id, $topic_id, $user_id) {
    unset($reply_id, $topic_id);
    $user_id = absint($user_id);
    if ($user_id <= 0) {
        return;
    }
    hw_progression_grant_xp($user_id, 'reader', 12, 'community_post', 'reply_' . current_time('Ymd') . '_' . $user_id);
    if (function_exists('hw_progression_quest_complete')) {
        hw_progression_quest_complete($user_id, 'community_post', 'daily');
    }
    if (function_exists('hw_reader_milestones_recalc')) {
        hw_reader_milestones_recalc($user_id);
    }
    if (function_exists('hw_author_milestones_recalc')) {
        hw_author_milestones_recalc($user_id);
    }
}, 20, 3);

add_action('hw_community_after_react', static function ($user_id, $target_type, $target_id, $emoji, $added) {
    unset($target_type, $target_id, $emoji);
    $user_id = absint($user_id);
    if ($user_id <= 0 || !$added) {
        return;
    }
    hw_progression_grant_xp($user_id, 'reader', 5, 'community_react', 'react_' . current_time('Ymd') . '_' . $user_id);
    if (function_exists('hw_progression_quest_complete')) {
        hw_progression_quest_complete($user_id, 'community_react', 'daily');
    }
}, 10, 5);

add_action('hw_chapter_comment_created', static function ($comment_id, $chapter_id, $story_id, $user_id, $reader_key, $context) {
    unset($comment_id, $chapter_id, $story_id, $reader_key, $context);
    $user_id = absint($user_id);
    if ($user_id <= 0 || !function_exists('hw_progression_quest_complete')) {
        return;
    }
    hw_progression_quest_complete($user_id, 'chapter_comment', 'daily');
}, 10, 6);

add_action('hw_arena_submission_published', static function ($prompt_id, $submission_id, $user_id) {
    unset($prompt_id, $submission_id);
    $user_id = absint($user_id);
    if ($user_id <= 0 || !function_exists('hw_progression_quest_complete')) {
        return;
    }
    hw_progression_quest_complete($user_id, 'arena_response', 'weekly');
}, 10, 3);

add_action('hw_interaction_event', static function ($story_id, $type, $action, $interaction_id) {
    unset($story_id);
    if ($action !== 'added' || sanitize_key((string) $type) !== 'follow') {
        return;
    }
    $uid = absint(get_post_meta((int) $interaction_id, 'hw_user_id', true));
    if ($uid <= 0) {
        $reader_key = (string) get_post_meta((int) $interaction_id, 'hw_reader_key', true);
        if (strpos($reader_key, 'user_') === 0) {
            $uid = absint(substr($reader_key, 5));
        }
    }
    if ($uid <= 0 || !function_exists('hw_progression_quest_complete')) {
        return;
    }
    hw_progression_quest_complete($uid, 'follow_story', 'weekly');
}, 10, 4);

add_action('hw_progression_xp_granted', static function ($user_id) {
    if (function_exists('hw_profile_activity_cache_bust')) {
        hw_profile_activity_cache_bust((int) $user_id);
    }
}, 10, 1);

add_action('hw_progression_badge_awarded', static function ($user_id, $family, $tier, $track) {
    if (function_exists('hw_profile_activity_cache_bust')) {
        hw_profile_activity_cache_bust((int) $user_id);
    }
    $family = sanitize_key((string) $family);
    if (
        $family === '' ||
        strpos($family, 'reader_prompt') === 0 ||
        !function_exists('hw_notifications_insert') ||
        !function_exists('hw_progression_badge_catalog')
    ) {
        return;
    }
    $def = hw_progression_badge_catalog()[$family] ?? [];
    $title = trim((string) ($def['title'] ?? ''));
    if ($title === '') {
        return;
    }
    hw_notifications_insert(
        'user_' . absint($user_id),
        'progression_badge',
        0,
        0,
        [
            'title' => sprintf(
                /* translators: %s: badge name */
                __('Badge unlocked — %s', 'default'),
                $title
            ),
            'url' => home_url('/profile/'),
            'family' => $family,
            'tier' => (int) $tier,
            'track' => sanitize_key((string) $track),
        ]
    );
}, 10, 4);
