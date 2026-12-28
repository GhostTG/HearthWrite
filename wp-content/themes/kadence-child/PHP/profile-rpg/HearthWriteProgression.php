<?php
/**
 * Dual-track RPG progression — shared XP grants, badge table, catalog.
 * Tracks: reader (Wanderer) | author (Emberwright). XP pools never mix.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_PROGRESSION_DB_VERSION')) {
    define('HW_PROGRESSION_DB_VERSION', 3);
}

/** Chapters completed before Paths unlock (unless opt-in / author). */
if (!defined('HW_PROGRESSION_PATHS_UNLOCK_CHAPTERS')) {
    define('HW_PROGRESSION_PATHS_UNLOCK_CHAPTERS', 3);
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
        return $track === 'author' ? 250 : 200;
    }
}

if (!function_exists('hw_progression_daily_remaining')) {
    /**
     * @return array{cap:int,earned:int,remaining:int}
     */
    function hw_progression_daily_remaining($user_id, $track) {
        $cap = hw_progression_daily_cap($track);
        $earned = function_exists('hw_progression_daily_earned')
            ? hw_progression_daily_earned($user_id, $track)
            : 0;
        return [
            'cap' => $cap,
            'earned' => $earned,
            'remaining' => max(0, $cap - $earned),
        ];
    }
}

if (!function_exists('hw_progression_paths_unlocked')) {
    /**
     * Progressive disclosure: Paths UI unlocks after N chapter completes, author activity, or opt-in.
     */
    function hw_progression_paths_unlocked($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        if ((string) get_user_meta($user_id, 'hw_rpg_opt_in', true) === '1') {
            return true;
        }
        $need = (int) apply_filters('hw_progression_paths_unlock_chapters', HW_PROGRESSION_PATHS_UNLOCK_CHAPTERS, $user_id);
        $chapters = 0;
        if (function_exists('hw_reader_milestones_gather_signals')) {
            $sig = hw_reader_milestones_gather_signals($user_id);
            $chapters = (int) ($sig['chapters_completed'] ?? 0);
        }
        if ($chapters >= max(1, $need)) {
            return true;
        }
        $stories = (int) count_user_posts($user_id, 'story', true);
        if ($stories > 0) {
            return true;
        }
        return (bool) apply_filters('hw_progression_paths_unlocked', false, $user_id);
    }
}

if (!function_exists('hw_progression_quest_xp_catalog')) {
    /**
     * Personal Progress quest rewards. Actions that already grant base XP get a small completion bonus only.
     *
     * @return array<string, array{track:string,xp:int,bonus:bool,label:string}>
     */
    function hw_progression_quest_xp_catalog() {
        return [
            'read_chapter' => [
                'track' => 'reader',
                'xp' => 5,
                'bonus' => true,
                'label' => __('Read a chapter', 'default'),
            ],
            'community_react' => [
                'track' => 'reader',
                'xp' => 5,
                'bonus' => true,
                'label' => __('React once in community', 'default'),
            ],
            'chapter_comment' => [
                'track' => 'reader',
                'xp' => 5,
                'bonus' => true,
                'label' => __('Leave a chapter comment', 'default'),
            ],
            'community_post' => [
                'track' => 'reader',
                'xp' => 5,
                'bonus' => true,
                'label' => __('Post in community', 'default'),
            ],
            'finish_story' => [
                'track' => 'reader',
                'xp' => 15,
                'bonus' => true,
                'label' => __('Finish a story (shelf)', 'default'),
            ],
            'leave_review' => [
                'track' => 'reader',
                'xp' => 10,
                'bonus' => true,
                'label' => __('Leave a review', 'default'),
            ],
            'publish_chapter' => [
                'track' => 'author',
                'xp' => 15,
                'bonus' => true,
                'label' => __('Publish a chapter', 'default'),
            ],
            'arena_response' => [
                'track' => 'reader',
                'xp' => 15,
                'bonus' => true,
                'label' => __('Submit a Weekly Prompt response', 'default'),
            ],
            'follow_story' => [
                'track' => 'reader',
                'xp' => 20,
                'bonus' => false,
                'label' => __('Follow a story', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_progression_quest_done_today_or_week')) {
    /**
     * Whether a personal Progress quest is already marked complete for its period.
     */
    function hw_progression_quest_done_today_or_week($user_id, $quest_id) {
        $user_id = absint($user_id);
        $quest_id = sanitize_key((string) $quest_id);
        if ($user_id <= 0 || $quest_id === '') {
            return false;
        }
        $catalog = hw_progression_quest_xp_catalog();
        $weekly = in_array($quest_id, ['finish_story', 'leave_review', 'publish_chapter', 'arena_response', 'follow_story'], true);
        $period = $weekly ? 'weekly' : 'daily';
        $key = $period === 'weekly' ? current_time('oW') : current_time('Y-m-d');
        $meta = get_user_meta($user_id, 'hw_progression_quests', true);
        if (!is_array($meta)) {
            return false;
        }
        return !empty($meta[$period][$key][$quest_id]);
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
        $totals = (function_exists('hw_table_name') ? hw_table_name('hw_progression_totals') : $wpdb->prefix . 'hw_progression_totals');
        $streaks = (function_exists('hw_table_name') ? hw_table_name('hw_streaks') : $wpdb->prefix . 'hw_streaks');
        $freezes = (function_exists('hw_table_name') ? hw_table_name('hw_streak_freeze_purchases') : $wpdb->prefix . 'hw_streak_freeze_purchases');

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
            award_class VARCHAR(16) NOT NULL DEFAULT 'activity',
            day_key CHAR(10) NOT NULL DEFAULT '',
            reason VARCHAR(64) NOT NULL DEFAULT '',
            ref_key VARCHAR(128) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_reason_ref (user_id, reason, ref_key),
            KEY user_created (user_id, created_at),
            KEY user_track_day_reason (user_id, track, day_key, reason)
        ) {$charset};");

        dbDelta("CREATE TABLE {$totals} (
            user_id BIGINT UNSIGNED NOT NULL,
            track VARCHAR(16) NOT NULL,
            total_xp BIGINT UNSIGNED NOT NULL DEFAULT 0,
            tier_slug VARCHAR(48) NOT NULL DEFAULT '',
            tier_shown_since DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (user_id, track),
            KEY track_tier (track, tier_slug)
        ) {$charset};");

        dbDelta("CREATE TABLE {$streaks} (
            user_id BIGINT UNSIGNED NOT NULL,
            kind VARCHAR(16) NOT NULL,
            current INT UNSIGNED NOT NULL DEFAULT 0,
            longest INT UNSIGNED NOT NULL DEFAULT 0,
            real_days_since_grace INT UNSIGNED NOT NULL DEFAULT 0,
            last_day CHAR(10) NOT NULL DEFAULT '',
            last_frozen_day CHAR(10) NOT NULL DEFAULT '',
            freezes TINYINT UNSIGNED NOT NULL DEFAULT 0,
            freezes_earned_total INT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (user_id, kind),
            KEY kind_last_day (kind, last_day)
        ) {$charset};");

        dbDelta("CREATE TABLE {$freezes} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            kind VARCHAR(16) NOT NULL,
            month_key CHAR(7) NOT NULL,
            currency VARCHAR(16) NOT NULL,
            amount INT UNSIGNED NOT NULL DEFAULT 0,
            ref_key VARCHAR(128) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_ref (ref_key),
            KEY user_month (user_id, month_key)
        ) {$charset};");

        // v2: enforce idempotency — normalize empty refs, drop duplicates, then UNIQUE.
        if ($ver < 2 && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $log)) === $log) {
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE %i SET ref_key = CONCAT('legacy_', id) WHERE ref_key = '' OR ref_key IS NULL",
                    $log
                )
            );
            $wpdb->query(
                $wpdb->prepare(
                    'DELETE t1 FROM %i t1
                     INNER JOIN %i t2
                     ON t1.user_id = t2.user_id
                     AND t1.reason = t2.reason
                     AND t1.ref_key = t2.ref_key
                     AND t1.id > t2.id',
                    $log,
                    $log
                )
            );
            $idx = $wpdb->get_results(
                $wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name = %s', $log, 'uniq_user_reason_ref'),
                ARRAY_A
            );
            if (empty($idx)) {
                $wpdb->query(
                    $wpdb->prepare(
                        'ALTER TABLE %i
                         ADD UNIQUE KEY uniq_user_reason_ref (user_id, reason, ref_key)',
                        $log
                    )
                );
            }
        }

        update_option('hw_progression_db_version', HW_PROGRESSION_DB_VERSION, false);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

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

if (!function_exists('hw_progression_totals_table')) {
    /**
     * @return mixed
     */
    function hw_progression_totals_table() {
        global $wpdb;
        return function_exists('hw_table_name') ? hw_table_name('hw_progression_totals') : $wpdb->prefix . 'hw_progression_totals';
    }
}

if (!function_exists('hw_streaks_table')) {
    /**
     * @return mixed
     */
    function hw_streaks_table() {
        global $wpdb;
        return function_exists('hw_table_name') ? hw_table_name('hw_streaks') : $wpdb->prefix . 'hw_streaks';
    }
}

if (!function_exists('hw_streak_freeze_purchases_table')) {
    /**
     * @return mixed
     */
    function hw_streak_freeze_purchases_table() {
        global $wpdb;
        return function_exists('hw_table_name') ? hw_table_name('hw_streak_freeze_purchases') : $wpdb->prefix . 'hw_streak_freeze_purchases';
    }
}

if (!function_exists('hw_progression_badge_catalog')) {
    /**
     * Tiered badge families for both tracks.
     *
     * Each family: track, shape, badge_class, title, blurb, icon, signal and
     * tiers (list of {tier, threshold, label, xp}).
     *
     * @return array<string, array<string, mixed>>
     */
    function hw_progression_badge_catalog() {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [
            // —— Reader / Hearthside ——
            'reader_chapters' => [
                'track' => 'reader',
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Chapter Path', 'default'),
                'blurb' => '',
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
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Volume Closed', 'default'),
                'blurb' => '',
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
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Fireside Habit', 'default'),
                'blurb' => '',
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
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Wide Shelf', 'default'),
                'blurb' => '',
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
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Marginalia', 'default'),
                'blurb' => '',
                'icon' => 'star',
                'signal' => 'ratings_given',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('First review', 'default'), 'xp' => 40],
                    ['tier' => 2, 'threshold' => 5, 'label' => __('5 reviews', 'default'), 'xp' => 80],
                    ['tier' => 3, 'threshold' => 20, 'label' => __('20 reviews', 'default'), 'xp' => 160],
                    ['tier' => 4, 'threshold' => 50, 'label' => __('50 reviews', 'default'), 'xp' => 300],
                ],
            ],
            'reader_community' => [
                'track' => 'reader',
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Table Voice', 'default'),
                'blurb' => '',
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
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Prompt Folio', 'default'),
                'blurb' => '',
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
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Warm Reception', 'default'),
                'blurb' => '',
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
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Weekly Flame', 'default'),
                'blurb' => '',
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
                'shape' => 'oct',
                'badge_class' => 'laurel',
                'title' => __('Prompt Laureate', 'default'),
                'blurb' => '',
                'icon' => 'trophy',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('Top 10', 'default'), 'xp' => 60],
                    ['tier' => 2, 'threshold' => 2, 'label' => __('Top 3', 'default'), 'xp' => 120],
                    ['tier' => 3, 'threshold' => 3, 'label' => __('Champion', 'default'), 'xp' => 200],
                    ['tier' => 4, 'threshold' => 9999, 'label' => __('3× Champion', 'default'), 'xp' => 350],
                ],
            ],
            // —— Author / Hearthwright ——
            'author_chapters' => [
                'track' => 'author',
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Serial Press', 'default'),
                'blurb' => '',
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
                'shape' => 'oct',
                'badge_class' => 'laurel',
                'title' => __('Gathered Hearth', 'default'),
                'blurb' => '',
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
                'shape' => 'oct',
                'badge_class' => 'laurel',
                'title' => __('Loyal Circle', 'default'),
                'blurb' => '',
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
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Steady Press', 'default'),
                'blurb' => '',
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
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Hearth Host', 'default'),
                'blurb' => '',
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
                'shape' => 'circle',
                'badge_class' => 'milestone',
                'title' => __('Bindery', 'default'),
                'blurb' => '',
                'icon' => 'book',
                'signal' => 'stories',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('First story', 'default'), 'xp' => 100],
                    ['tier' => 2, 'threshold' => 3, 'label' => __('3 stories', 'default'), 'xp' => 200],
                    ['tier' => 3, 'threshold' => 5, 'label' => __('5 stories', 'default'), 'xp' => 350],
                    ['tier' => 4, 'threshold' => 10, 'label' => __('10 stories', 'default'), 'xp' => 600],
                ],
            ],
            // —— LDS Craft Proofs — Hexagon Medallions ——
            'lds_pov' => [
                'track' => 'author',
                'shape' => 'hex',
                'badge_class' => 'proof',
                'title' => __('Steady Lens', 'default'),
                'blurb' => '',
                'icon' => 'eye',
                'signal' => 'lds_pov_proofs',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('1 POV proof', 'default'), 'xp' => 50],
                    ['tier' => 2, 'threshold' => 3, 'label' => __('3 POV proofs', 'default'), 'xp' => 100],
                    ['tier' => 3, 'threshold' => 6, 'label' => __('6 POV proofs', 'default'), 'xp' => 180],
                    ['tier' => 4, 'threshold' => 12, 'label' => __('12 POV proofs', 'default'), 'xp' => 300],
                ],
            ],
            'lds_continuity' => [
                'track' => 'author',
                'shape' => 'hex',
                'badge_class' => 'proof',
                'title' => __('Continuity Eye', 'default'),
                'blurb' => '',
                'icon' => 'compass',
                'signal' => 'lds_continuity_proofs',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('1 continuity proof', 'default'), 'xp' => 50],
                    ['tier' => 2, 'threshold' => 3, 'label' => __('3 continuity proofs', 'default'), 'xp' => 100],
                    ['tier' => 3, 'threshold' => 6, 'label' => __('6 continuity proofs', 'default'), 'xp' => 180],
                    ['tier' => 4, 'threshold' => 12, 'label' => __('12 continuity proofs', 'default'), 'xp' => 300],
                ],
            ],
            'lds_revision' => [
                'track' => 'author',
                'shape' => 'hex',
                'badge_class' => 'proof',
                'title' => __('Line-Edit Razor', 'default'),
                'blurb' => '',
                'icon' => 'quill',
                'signal' => 'lds_revision_proofs',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('1 revision proof', 'default'), 'xp' => 60],
                    ['tier' => 2, 'threshold' => 3, 'label' => __('3 revision proofs', 'default'), 'xp' => 120],
                    ['tier' => 3, 'threshold' => 6, 'label' => __('6 revision proofs', 'default'), 'xp' => 200],
                    ['tier' => 4, 'threshold' => 12, 'label' => __('12 revision proofs', 'default'), 'xp' => 340],
                ],
            ],
            'lds_dialogue' => [
                'track' => 'author',
                'shape' => 'hex',
                'badge_class' => 'proof',
                'title' => __('Dialogue Ear', 'default'),
                'blurb' => '',
                'icon' => 'chat',
                'signal' => 'lds_dialogue_proofs',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('1 dialogue proof', 'default'), 'xp' => 50],
                    ['tier' => 2, 'threshold' => 3, 'label' => __('3 dialogue proofs', 'default'), 'xp' => 100],
                    ['tier' => 3, 'threshold' => 6, 'label' => __('6 dialogue proofs', 'default'), 'xp' => 180],
                    ['tier' => 4, 'threshold' => 12, 'label' => __('12 dialogue proofs', 'default'), 'xp' => 300],
                ],
            ],
            'lds_form' => [
                'track' => 'author',
                'shape' => 'hex',
                'badge_class' => 'proof',
                'title' => __('Meter & Form', 'default'),
                'blurb' => '',
                'icon' => 'sparkles',
                'signal' => 'lds_form_proofs',
                'tiers' => [
                    ['tier' => 1, 'threshold' => 1, 'label' => __('1 form proof', 'default'), 'xp' => 50],
                    ['tier' => 2, 'threshold' => 3, 'label' => __('3 form proofs', 'default'), 'xp' => 100],
                    ['tier' => 3, 'threshold' => 6, 'label' => __('6 form proofs', 'default'), 'xp' => 180],
                    ['tier' => 4, 'threshold' => 12, 'label' => __('12 form proofs', 'default'), 'xp' => 300],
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

if (!function_exists('hw_gam_award_catalog')) {
    /**
     * Gamification v4 canonical award table (activity vs lifetime class + per-reason daily caps).
     *
     * @return array<string, array{track:string,class:'activity'|'lifetime',xp:int,daily_cap:int}>
     */
    function hw_gam_award_catalog() {
        static $catalog = null;
        if ($catalog !== null) {
            return $catalog;
        }
        $catalog = [
            // Hearthside (Reader) — Daily track cap: 200 XP
            'read_chapter' => ['track' => 'reader', 'class' => 'activity', 'xp' => 10, 'daily_cap' => 120],
            'read_day' => ['track' => 'reader', 'class' => 'activity', 'xp' => 10, 'daily_cap' => 10],
            'streak_tick' => ['track' => 'reader', 'class' => 'activity', 'xp' => 10, 'daily_cap' => 12],
            'finish_story' => ['track' => 'reader', 'class' => 'activity', 'xp' => 30, 'daily_cap' => 60],
            'review' => ['track' => 'reader', 'class' => 'activity', 'xp' => 25, 'daily_cap' => 50],
            'chapter_comment' => ['track' => 'reader', 'class' => 'activity', 'xp' => 4, 'daily_cap' => 12],
            'community_post' => ['track' => 'reader', 'class' => 'activity', 'xp' => 6, 'daily_cap' => 12],
            'prompt_vote' => ['track' => 'reader', 'class' => 'activity', 'xp' => 3, 'daily_cap' => 15],
            // Hearthwright (Author) — Daily track cap: 250 XP
            'chapter_publish' => ['track' => 'author', 'class' => 'activity', 'xp' => 30, 'daily_cap' => 90],
            'writing_goal' => ['track' => 'author', 'class' => 'activity', 'xp' => 15, 'daily_cap' => 15],
            'studio_activity_weekly' => ['track' => 'author', 'class' => 'activity', 'xp' => 8, 'daily_cap' => 8],
            'prompt_submit' => ['track' => 'author', 'class' => 'activity', 'xp' => 40, 'daily_cap' => 40],
            // Lifetime awards (ignore daily caps; bounded by deterministic ref_key & catalog)
            'craft_study_pass' => ['track' => 'author', 'class' => 'lifetime', 'xp' => 25, 'daily_cap' => 0],
            'studio_activity_first' => ['track' => 'author', 'class' => 'lifetime', 'xp' => 10, 'daily_cap' => 0],
            'prompt_votes_received' => ['track' => 'author', 'class' => 'lifetime', 'xp' => 10, 'daily_cap' => 0],
            'prompt_placement' => ['track' => 'author', 'class' => 'lifetime', 'xp' => 60, 'daily_cap' => 0],
            'prompt_streak' => ['track' => 'author', 'class' => 'lifetime', 'xp' => 25, 'daily_cap' => 0],
            'job_first_verified' => ['track' => 'author', 'class' => 'lifetime', 'xp' => 25, 'daily_cap' => 0],
            'behavior_reconcile' => ['track' => 'reader', 'class' => 'lifetime', 'xp' => 0, 'daily_cap' => 0],
        ];
        return $catalog;
    }
}

if (!function_exists('hw_gam_classify_award')) {
    /**
     * Resolve award class ('activity' | 'lifetime') and per-reason daily cap.
     *
     * @return array{class:'activity'|'lifetime',daily_cap:int}
     * @param mixed $explicit_class
     * @param mixed $reason
     */
    function hw_gam_classify_award($reason, $explicit_class = '') {
        $reason = sanitize_key((string) $reason);
        $explicit_class = sanitize_key((string) $explicit_class);
        $catalog = hw_gam_award_catalog();
        if (isset($catalog[$reason])) {
            return [
                'class' => $explicit_class === 'lifetime' ? 'lifetime' : $catalog[$reason]['class'],
                'daily_cap' => (int) $catalog[$reason]['daily_cap'],
            ];
        }
        if ($explicit_class === 'lifetime' || strpos($reason, 'badge_') === 0 || strpos($reason, 'laurel_') === 0) {
            return ['class' => 'lifetime', 'daily_cap' => 0];
        }
        return ['class' => 'activity', 'daily_cap' => 0];
    }
}

if (!function_exists('hw_gam_should_preserve_tier')) {
    /**
     * Anti-demotion rule: reversals lower XP but never demote a tier displayed > 7 days
     * (fraud resets pass $force_demote = true).
     * @param mixed $current_tier_rank
     * @param mixed $force_demote
     * @param mixed $new_tier_rank
     * @param mixed $now_ts
     * @param mixed $shown_since_ts
     * @return mixed
     */
    function hw_gam_should_preserve_tier($current_tier_rank, $new_tier_rank, $shown_since_ts, $now_ts, $force_demote = false) {
        if ($force_demote || $new_tier_rank >= $current_tier_rank) {
            return false;
        }
        if ($shown_since_ts <= 0) {
            return false;
        }
        return ($now_ts - $shown_since_ts) > (7 * 86400);
    }
}

if (!function_exists('hw_progression_daily_earned')) {
    /**
     * @param mixed $day_key
     */
    function hw_progression_daily_earned($user_id, $track, $day_key = '') {
        global $wpdb;
        $tbl = hw_progression_log_table();
        $day = $day_key !== '' ? $day_key : (function_exists('hw_gam_user_day_key') ? hw_gam_user_day_key($user_id) : current_time('Y-m-d'));
        $sum = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount),0) FROM %i
             WHERE user_id=%d AND track=%s
               AND (award_class = 'activity' OR award_class = '')
               AND ((day_key = %s) OR (day_key = '' AND created_at >= %s))
               AND amount > 0",
            $tbl,
            (int) $user_id,
            sanitize_key((string) $track),
            $day,
            $day . ' 00:00:00'
        ));
        return max(0, (int) $sum);
    }
}

if (!function_exists('hw_progression_daily_reason_earned')) {
    /**
     * @param mixed $day_key
     * @param mixed $reason
     * @param mixed $track
     * @param mixed $user_id
     * @return mixed
     */
    function hw_progression_daily_reason_earned($user_id, $track, $reason, $day_key = '') {
        global $wpdb;
        $tbl = hw_progression_log_table();
        $day = $day_key !== '' ? $day_key : (function_exists('hw_gam_user_day_key') ? hw_gam_user_day_key($user_id) : current_time('Y-m-d'));
        $sum = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount),0) FROM %i
             WHERE user_id=%d AND track=%s AND reason=%s
               AND ((day_key = %s) OR (day_key = '' AND created_at >= %s))
               AND amount > 0",
            $tbl,
            (int) $user_id,
            sanitize_key((string) $track),
            sanitize_key((string) $reason),
            $day,
            $day . ' 00:00:00'
        ));
        return max(0, (int) $sum);
    }
}

if (!function_exists('hw_gam_sync_totals')) {
    /**
     * Persist per-track total XP & tier to hw_progression_totals + user meta,
     * honoring the 7-day anti-demotion grace window on reversals.
     * @param mixed $force_demote
     * @param mixed $new_xp
     * @param mixed $track
     * @param mixed $user_id
     * @return mixed
     */
    function hw_gam_sync_totals($user_id, $track, $new_xp, $force_demote = false) {
        $user_id = absint($user_id);
        $track = sanitize_key((string) $track);
        $new_xp = max(0, (int) $new_xp);
        $now_mysql = current_time('mysql');
        $now_ts = time();

        $tier_fn = $track === 'author' ? 'hw_author_tier_from_xp' : 'hw_reader_tier_from_xp';
        $new_tier = function_exists($tier_fn) ? call_user_func($tier_fn, $new_xp) : ['slug' => '', 'tier' => 1];
        $new_slug = (string) ($new_tier['slug'] ?? '');
        $new_rank = (int) ($new_tier['tier'] ?? 1);

        global $wpdb;
        $totals_tbl = hw_progression_totals_table();
        $existing = null;
        if (isset($wpdb) && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $totals_tbl)) === $totals_tbl) {
            $existing = $wpdb->get_row($wpdb->prepare(
                'SELECT total_xp, tier_slug, tier_shown_since FROM %i WHERE user_id=%d AND track=%s LIMIT 1',
                $totals_tbl,
                $user_id,
                $track
            ), ARRAY_A);
        }

        $final_slug = $new_slug;
        $shown_since = $now_mysql;
        if (is_array($existing) && !empty($existing['tier_slug'])) {
            $old_slug = (string) $existing['tier_slug'];
            $old_shown_ts = strtotime((string) ($existing['tier_shown_since'] ?? '')) ?: 0;
            $old_xp = (int) ($existing['total_xp'] ?? 0);
            $old_tier = function_exists($tier_fn) ? call_user_func($tier_fn, $old_xp) : ['tier' => 1];
            $old_rank = (int) ($old_tier['tier'] ?? 1);

            if ($old_slug === $new_slug) {
                $shown_since = (string) ($existing['tier_shown_since'] ?: $now_mysql);
            } elseif (hw_gam_should_preserve_tier($old_rank, $new_rank, $old_shown_ts, $now_ts, $force_demote)) {
                $final_slug = $old_slug;
                $shown_since = (string) ($existing['tier_shown_since'] ?: $now_mysql);
            }
        }

        update_user_meta($user_id, hw_progression_xp_meta_key($track), $new_xp);
        update_user_meta($user_id, hw_progression_tier_meta_key($track), $final_slug);

        if (isset($wpdb) && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $totals_tbl)) === $totals_tbl) {
            $wpdb->replace(
                $totals_tbl,
                [
                    'user_id' => $user_id,
                    'track' => $track,
                    'total_xp' => $new_xp,
                    'tier_slug' => $final_slug,
                    'tier_shown_since' => $shown_since,
                    'updated_at' => $now_mysql,
                ],
                ['%d', '%s', '%d', '%s', '%s', '%s']
            );
        }

        return ['total' => $new_xp, 'tier_slug' => $final_slug];
    }
}

if (!function_exists('hw_gam_award')) {
    /**
     * Gamification v4 single transactional write path.
     * Enforces deterministic ref_key, activity vs lifetime class separation,
     * per-reason & per-track daily caps, and 7-day anti-demotion protection.
     *
     * @param array{amount?:int,class?:string,day_key?:string,force_demote?:bool} $opts
     * @return array{ok:bool,granted:int,total:int,capped:bool,duplicate:bool,class:string,error:string}
     * @param mixed $reason
     * @param mixed $ref_key
     * @param mixed $track
     * @param mixed $user_id
     */
    function hw_gam_award($user_id, $track, $reason, $ref_key, array $opts = []) {
        $user_id = absint($user_id);
        $track = sanitize_key((string) $track);
        $reason = sanitize_key((string) $reason);
        $ref_key = sanitize_text_field((string) $ref_key);

        $catalog = hw_gam_award_catalog();
        $amount = array_key_exists('amount', $opts)
            ? (int) $opts['amount']
            : (int) ($catalog[$reason]['xp'] ?? 0);

        $meta_class = hw_gam_classify_award($reason, (string) ($opts['class'] ?? ''));
        $award_class = $meta_class['class'];
        $reason_cap = (int) $meta_class['daily_cap'];

        $cur_total = hw_progression_get_xp($user_id, $track);
        if ($ref_key === '') {
            return [
                'ok' => false,
                'granted' => 0,
                'total' => $cur_total,
                'capped' => false,
                'duplicate' => false,
                'class' => $award_class,
                'error' => 'missing_ref_key',
            ];
        }
        if ($user_id <= 0 || !in_array($track, hw_progression_tracks(), true) || $amount === 0) {
            return [
                'ok' => false,
                'granted' => 0,
                'total' => $cur_total,
                'capped' => false,
                'duplicate' => false,
                'class' => $award_class,
                'error' => 'invalid_args',
            ];
        }

        $day_key = !empty($opts['day_key'])
            ? sanitize_text_field((string) $opts['day_key'])
            : (function_exists('hw_gam_user_day_key') ? hw_gam_user_day_key($user_id) : current_time('Y-m-d'));

        global $wpdb;
        $tbl = hw_progression_log_table();
        $safe_reason = $reason !== '' ? $reason : 'grant';

        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE user_id=%d AND reason=%s AND ref_key=%s LIMIT 1",
            $tbl,
            $user_id,
            $safe_reason,
            $ref_key
        ));
        if ($exists > 0) {
            return [
                'ok' => true,
                'granted' => 0,
                'total' => $cur_total,
                'capped' => false,
                'duplicate' => true,
                'class' => $award_class,
                'error' => '',
            ];
        }

        $capped = false;
        if ($amount > 0 && $award_class === 'activity') {
            // 1) Per-reason daily cap
            if ($reason_cap > 0) {
                $reason_earned = hw_progression_daily_reason_earned($user_id, $track, $safe_reason, $day_key);
                $reason_room = max(0, $reason_cap - $reason_earned);
                if ($reason_room <= 0) {
                    return [
                        'ok' => true,
                        'granted' => 0,
                        'total' => $cur_total,
                        'capped' => true,
                        'duplicate' => false,
                        'class' => $award_class,
                        'error' => '',
                    ];
                }
                if ($amount > $reason_room) {
                    $amount = $reason_room;
                    $capped = true;
                }
            }
            // 2) Per-track daily cap (activity class only)
            $earned = hw_progression_daily_earned($user_id, $track, $day_key);
            $cap = hw_progression_daily_cap($track);
            $room = max(0, $cap - $earned);
            if ($room <= 0) {
                return [
                    'ok' => true,
                    'granted' => 0,
                    'total' => $cur_total,
                    'capped' => true,
                    'duplicate' => false,
                    'class' => $award_class,
                    'error' => '',
                ];
            }
            if ($amount > $room) {
                $amount = $room;
                $capped = true;
            }
        }

        $inserted = $wpdb->insert(
            $tbl,
            [
                'user_id' => $user_id,
                'track' => $track,
                'amount' => $amount,
                'award_class' => $award_class,
                'day_key' => $day_key,
                'reason' => $safe_reason,
                'ref_key' => $ref_key,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s']
        );

        if ($inserted === false) {
            return [
                'ok' => true,
                'granted' => 0,
                'total' => $cur_total,
                'capped' => false,
                'duplicate' => true,
                'class' => $award_class,
                'error' => '',
            ];
        }

        $next_total = max(0, $cur_total + $amount);
        hw_gam_sync_totals($user_id, $track, $next_total, !empty($opts['force_demote']));

        do_action('hw_progression_xp_granted', $user_id, $track, $amount, $safe_reason, $next_total);

        return [
            'ok' => true,
            'granted' => $amount,
            'total' => $next_total,
            'capped' => $capped,
            'duplicate' => false,
            'class' => $award_class,
            'error' => '',
        ];
    }
}

if (!function_exists('hw_progression_grant_xp')) {
    /**
     * Backward-compatible wrapper around hw_gam_award().
     *
     * @return array{granted:int,total:int,capped:bool,duplicate:bool}
     */
    function hw_progression_grant_xp($user_id, $track, $amount, $reason = '', $ref = '') {
        $ref = sanitize_text_field((string) $ref);
        if ($ref === '') {
            $ref = 'legacy_' . str_replace('.', '', uniqid('', true));
        }
        $res = hw_gam_award($user_id, $track, $reason !== '' ? $reason : 'grant', $ref, [
            'amount' => (int) $amount,
        ]);
        return [
            'granted' => (int) ($res['granted'] ?? 0),
            'total' => (int) ($res['total'] ?? 0),
            'capped' => !empty($res['capped']),
            'duplicate' => !empty($res['duplicate']),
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
            "SELECT id FROM %i WHERE user_id=%d AND family=%s AND tier=%d LIMIT 1",
            $tbl,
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
                "SELECT family, tier, track, unlocked_at FROM %i WHERE user_id=%d AND track=%s ORDER BY family ASC, tier ASC",
                $tbl,
                $user_id,
                sanitize_key($track)
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT family, tier, track, unlocked_at FROM %i WHERE user_id=%d ORDER BY track ASC, family ASC, tier ASC",
                $tbl,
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
                "SELECT amount, reason, ref_key, created_at, track FROM %i WHERE user_id=%d AND track=%s ORDER BY id DESC LIMIT %d",
                $tbl,
                $user_id,
                sanitize_key($track),
                $limit
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT amount, reason, ref_key, created_at, track FROM %i WHERE user_id=%d ORDER BY id DESC LIMIT %d",
                $tbl,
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
        $families = array_slice(array_values(array_unique(array_map('sanitize_key', $families))), 0, 4);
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

        $catalog = hw_progression_quest_xp_catalog();
        $daily = [];
        $weekly = [];
        foreach (['read_chapter', 'community_react', 'chapter_comment', 'community_post'] as $qid) {
            $def = $catalog[$qid] ?? null;
            if (!$def) {
                continue;
            }
            $daily[] = [
                'id' => $qid,
                'label' => (string) $def['label'],
                'done' => !empty($daily_done[$qid]),
                'xp' => (int) $def['xp'],
                'bonus' => !empty($def['bonus']),
            ];
        }
        foreach (['finish_story', 'publish_chapter', 'leave_review', 'arena_response', 'follow_story'] as $qid) {
            $def = $catalog[$qid] ?? null;
            if (!$def) {
                continue;
            }
            $weekly[] = [
                'id' => $qid,
                'label' => (string) $def['label'],
                'done' => !empty($weekly_done[$qid]),
                'xp' => (int) $def['xp'],
                'bonus' => !empty($def['bonus']),
            ];
        }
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

        $catalog = hw_progression_quest_xp_catalog();
        if (!empty($catalog[$quest_id])) {
            $def = $catalog[$quest_id];
            $xp = (int) $def['xp'];
            // Weekly Prompt: if Arena points XP already landed, keep small bonus; else pay fuller goal XP.
            if ($quest_id === 'arena_response') {
                global $wpdb;
                $tbl = hw_progression_log_table();
                $day_start = current_time('Y-m-d') . ' 00:00:00';
                $has_arena = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM %i WHERE user_id=%d AND reason=%s AND created_at >= %s LIMIT 1",
                    $tbl,
                    $user_id,
                    'arena_submit',
                    $day_start
                ));
                if ($has_arena <= 0) {
                    $xp = (int) apply_filters('hw_progression_arena_quest_standalone_xp', 40, $user_id);
                }
            }
            if ($xp > 0) {
                hw_progression_grant_xp(
                    $user_id,
                    (string) $def['track'],
                    $xp,
                    'quest_' . $quest_id,
                    $period . '_' . $key . '_' . $quest_id
                );
            }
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

add_action('wp_ajax_hw_progression_opt_in', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $uid = get_current_user_id();
    update_user_meta($uid, 'hw_rpg_opt_in', '1');
    wp_send_json_success(['unlocked' => true]);
});

add_action('hw_tracking_chapter_completed', static function ($story_id, $chapter_id, $reader_key, $is_new) {
    if (!is_string($reader_key) || strpos($reader_key, 'user_') !== 0) {
        return;
    }
    $uid = absint(substr($reader_key, 5));
    if ($uid <= 0) {
        return;
    }
    // Personal Progress "Read a chapter" — any completion signal counts for the daily checklist.
    if (function_exists('hw_progression_quest_complete')) {
        hw_progression_quest_complete($uid, 'read_chapter', 'daily');
    }
    if (!$is_new) {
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
    if ($user_id <= 0) {
        return;
    }
    // Base XP once per day (Progress goal adds a small bonus separately).
    hw_progression_grant_xp(
        $user_id,
        'reader',
        8,
        'chapter_comment',
        'chapter_comment_' . current_time('Ymd') . '_' . $user_id
    );
    if (function_exists('hw_progression_quest_complete')) {
        hw_progression_quest_complete($user_id, 'chapter_comment', 'daily');
    }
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

/**
 * Seals / medals / path panels. Icons stay in HearthWriteProgressionIcons.php.
 */
if (!function_exists('hw_progression_load_render')) {
    function hw_progression_load_render() {
        static $loaded = false;
        if ($loaded || function_exists('hw_progression_render_progress_panel')) {
            $loaded = true;
            return;
        }
        $path = __DIR__ . '/HearthWriteProgressionRender.php';
        if (is_readable($path)) {
            require_once $path;
        }
        $loaded = true;
    }
}

if (!function_exists('hw_progression_request_needs_render')) {
    function hw_progression_request_needs_render() {
        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        if ($uri === '') {
            return false;
        }
        $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
        $path = '/' . trim($path, '/') . '/';
        return (bool) preg_match('#/(profile|studio)/#i', $path);
    }
}

if (hw_progression_request_needs_render()) {
    hw_progression_load_render();
}

// Phase 5: One-time verified Jobs Board milestone (max once per role; never grants LDS Craft Proofs).
add_action('hw_calling_peer_claim_settled', static function ($poster_id, $claimer_id, $calling_id, $claim_id) {
    unset($calling_id, $claim_id);
    if (!function_exists('hw_gam_award')) {
        return;
    }
    $poster_id = absint($poster_id);
    $claimer_id = absint($claimer_id);
    if ($poster_id > 0 && $poster_id !== $claimer_id) {
        hw_gam_award($poster_id, 'author', 'job_first_verified', 'job_first_client');
    }
    if ($claimer_id > 0) {
        hw_gam_award($claimer_id, 'author', 'job_first_verified', 'job_first_provider');
    }
}, 20, 4);
