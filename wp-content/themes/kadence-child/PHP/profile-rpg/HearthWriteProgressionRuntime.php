<?php
/**
 * Dual-Track RPG Progression — Runtime helpers, Quiet Mode / Leaderboard Opt-Out,
 * role-personalized rotating quests, weekly 100% Wisp Bonus Chest,
 * non-destructive pending unlock celebration poll/ack, and once-daily POST visit beacon.
 *
 * Required by HearthWriteProgression.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_PROGRESSION_WEEKLY_CHEST_WISPS')) {
    define('HW_PROGRESSION_WEEKLY_CHEST_WISPS', 75);
}

/* ============================================================
   OPT-OUT & QUIET MODE HELPERS
============================================================ */

if (!function_exists('hw_progression_is_quiet_mode')) {
    /**
     * Whether the user enabled Quiet Mode (hides XP, streaks, quests, and celebration toasts).
     *
     * @param int $user_id
     */
    function hw_progression_is_quiet_mode($user_id): bool {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('get_user_meta')) {
            return false;
        }
        return (string) get_user_meta($user_id, 'hw_rpg_quiet_mode', true) === '1';
    }
}

if (!function_exists('hw_progression_is_leaderboard_opted_out')) {
    /**
     * Whether the user opted out of public leaderboards (Craft Studies, Solo Studio, Weekly Prompts).
     *
     * @param int $user_id
     */
    function hw_progression_is_leaderboard_opted_out($user_id): bool {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('get_user_meta')) {
            return false;
        }
        return (string) get_user_meta($user_id, 'hw_leaderboard_opt_out', true) === '1';
    }
}

/* ============================================================
   NON-DESTRUCTIVE PENDING UNLOCKS & RANK-UP QUEUE
============================================================ */

if (!function_exists('hw_progression_unlock_item_key')) {
    /**
     * Stable acknowledgement key for a pending unlock entry.
     *
     * @param array<string,mixed> $item
     */
    function hw_progression_unlock_item_key(array $item): string {
        $type = sanitize_key((string) ($item['type'] ?? 'badge'));
        $family = sanitize_key((string) ($item['family'] ?? ''));
        $tier = (int) ($item['tier'] ?? 0);
        return $type . ':' . $family . ':' . $tier;
    }
}

if (!function_exists('hw_progression_peek_pending_unlocks')) {
    /**
     * Read-only peek at pending badge/rank-up celebrations (ZERO DB writes on GET).
     *
     * @param int $user_id
     * @return list<array<string,mixed>>
     */
    function hw_progression_peek_pending_unlocks($user_id): array {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !function_exists('get_user_meta')) {
            return [];
        }
        $raw = get_user_meta($user_id, 'hw_progression_pending_unlocks', true);
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $track = sanitize_key((string) ($item['track'] ?? 'reader')) === 'author' ? 'author' : 'reader';
            $entry = [
                'key' => hw_progression_unlock_item_key($item),
                'type' => sanitize_key((string) ($item['type'] ?? 'badge')) ?: 'badge',
                'family' => sanitize_key((string) ($item['family'] ?? '')),
                'tier' => (int) ($item['tier'] ?? 1),
                'title' => (string) ($item['title'] ?? ''),
                'metal' => (string) ($item['metal'] ?? ''),
                'track' => $track,
                'track_label' => $track === 'author' ? __('Emberwright', 'default') : __('Wanderer', 'default'),
                'at' => (int) ($item['at'] ?? 0),
            ];
            if ($entry['title'] !== '') {
                $out[] = $entry;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_progression_ack_pending_unlocks')) {
    /**
     * Acknowledge and remove displayed pending unlock celebrations (POST only).
     *
     * @param int          $user_id
     * @param list<string> $ack_keys Empty clears all pending items.
     * @return list<array<string,mixed>> Remaining unacknowledged unlocks.
     */
    function hw_progression_ack_pending_unlocks($user_id, array $ack_keys = []): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        $raw = get_user_meta($user_id, 'hw_progression_pending_unlocks', true);
        if (!is_array($raw) || empty($raw)) {
            return [];
        }
        $ack_keys = array_values(array_filter(array_map('strval', $ack_keys)));
        if (empty($ack_keys)) {
            delete_user_meta($user_id, 'hw_progression_pending_unlocks');
            return [];
        }
        $ack_map = array_fill_keys($ack_keys, true);
        $remaining = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $k = hw_progression_unlock_item_key($item);
            if (!isset($ack_map[$k])) {
                $remaining[] = $item;
            }
        }
        if (empty($remaining)) {
            delete_user_meta($user_id, 'hw_progression_pending_unlocks');
        } else {
            update_user_meta($user_id, 'hw_progression_pending_unlocks', array_slice($remaining, -12));
        }
        return hw_progression_peek_pending_unlocks($user_id);
    }
}

if (!function_exists('hw_progression_queue_rank_up')) {
    /**
     * Queue a rank-up celebration toast when a user advances to a higher Wanderer or Emberwright tier.
     *
     * @param int    $user_id
     * @param string $track     reader|author
     * @param string $tier_name Display name of the new rank
     * @param int    $new_rank  1..5 rank index
     */
    function hw_progression_queue_rank_up($user_id, $track, $tier_name, $new_rank): void {
        $user_id = absint($user_id);
        $track = sanitize_key((string) $track) === 'author' ? 'author' : 'reader';
        $tier_name = trim((string) $tier_name);
        $new_rank = max(1, (int) $new_rank);
        if ($user_id <= 0 || $tier_name === '' || !function_exists('get_user_meta')) {
            return;
        }
        $pending = get_user_meta($user_id, 'hw_progression_pending_unlocks', true);
        if (!is_array($pending)) {
            $pending = [];
        }
        $new_item = [
            'type' => 'rank_up',
            'family' => 'rank_' . $track,
            'tier' => $new_rank,
            'title' => $tier_name,
            'metal' => $track === 'author' ? __('Emberwright Rank', 'default') : __('Wanderer Rank', 'default'),
            'track' => $track,
            'at' => time(),
        ];
        $new_key = hw_progression_unlock_item_key($new_item);
        foreach ($pending as $existing) {
            if (is_array($existing) && hw_progression_unlock_item_key($existing) === $new_key) {
                return;
            }
        }
        $pending[] = $new_item;
        update_user_meta($user_id, 'hw_progression_pending_unlocks', array_slice($pending, -12));
    }
}

/* ============================================================
   ROLE-PERSONALIZED ROTATING QUESTS & WEEKLY WISP BONUS CHEST
============================================================ */

if (!function_exists('hw_progression_extended_quest_catalog')) {
    /**
     * Full catalog of personal daily/weekly quests (reader + author pools).
     *
     * @return array<string, array{track:string,period:'daily'|'weekly',xp:int,bonus:bool,label:string}>
     */
    function hw_progression_extended_quest_catalog(): array {
        return [
            'read_chapter'           => ['track' => 'reader', 'period' => 'daily',  'xp' => 5,  'wisps' => 5,  'bonus' => true,  'label' => __('Read a chapter', 'default')],
            'chapter_comment'        => ['track' => 'reader', 'period' => 'daily',  'xp' => 5,  'wisps' => 5,  'bonus' => true,  'label' => __('Leave a chapter comment', 'default')],
            'community_react'        => ['track' => 'reader', 'period' => 'daily',  'xp' => 5,  'wisps' => 5,  'bonus' => true,  'label' => __('React once in community', 'default')],
            'community_post'         => ['track' => 'reader', 'period' => 'daily',  'xp' => 5,  'wisps' => 5,  'bonus' => true,  'label' => __('Post or reply in community', 'default')],
            'arena_vote'             => ['track' => 'reader', 'period' => 'daily',  'xp' => 5,  'wisps' => 5,  'bonus' => true,  'label' => __('Vote on a Weekly Prompt entry', 'default')],
            'revise_chapter'         => ['track' => 'author', 'period' => 'daily',  'xp' => 10, 'wisps' => 10, 'bonus' => false, 'label' => __('Revise or polish a chapter', 'default')],
            'studio_activity'        => ['track' => 'author', 'period' => 'daily',  'xp' => 8,  'wisps' => 8,  'bonus' => true,  'label' => __('Run a Solo Studio exercise', 'default')],
            'finish_story'           => ['track' => 'reader', 'period' => 'weekly', 'xp' => 15, 'wisps' => 15, 'bonus' => true,  'label' => __('Finish a story on your shelf', 'default')],
            'leave_review'           => ['track' => 'reader', 'period' => 'weekly', 'xp' => 10, 'wisps' => 10, 'bonus' => true,  'label' => __('Write a story review', 'default')],
            'follow_story'           => ['track' => 'reader', 'period' => 'weekly', 'xp' => 20, 'wisps' => 20, 'bonus' => false, 'label' => __('Follow a new story', 'default')],
            'arena_response'         => ['track' => 'author', 'period' => 'weekly', 'xp' => 15, 'wisps' => 15, 'bonus' => true,  'label' => __('Submit a Weekly Prompt entry', 'default')],
            'read_streak_3'          => ['track' => 'reader', 'period' => 'weekly', 'xp' => 15, 'wisps' => 15, 'bonus' => false, 'label' => __('Keep a 3-day reading streak', 'default')],
            'publish_chapter'        => ['track' => 'author', 'period' => 'weekly', 'xp' => 15, 'wisps' => 15, 'bonus' => true,  'label' => __('Publish a chapter', 'default')],
            'craft_study'            => ['track' => 'author', 'period' => 'weekly', 'xp' => 15, 'wisps' => 15, 'bonus' => true,  'label' => __('Pass a Craft Study drill', 'default')],
            'studio_activity_weekly' => ['track' => 'author', 'period' => 'weekly', 'xp' => 12, 'wisps' => 12, 'bonus' => true,  'label' => __('Complete a Solo Studio session', 'default')],
        ];
    }
}

if (!function_exists('hw_progression_user_quest_role')) {
    /**
     * Determine whether quests should personalize for an active author or a pure reader.
     *
     * @param int $user_id
     * @return 'author'|'reader'
     */
    function hw_progression_user_quest_role($user_id): string {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 'reader';
        }
        if (function_exists('hw_profile_can_author_display') && hw_profile_can_author_display($user_id)) {
            return 'author';
        }
        if (function_exists('hw_user_is_creator') && hw_user_is_creator($user_id)) {
            return 'author';
        }
        if (function_exists('count_user_posts') && (int) count_user_posts($user_id, 'story', true) > 0) {
            return 'author';
        }
        if (function_exists('get_user_meta') && (int) get_user_meta($user_id, 'hw_author_xp', true) > 0) {
            return 'author';
        }
        return 'reader';
    }
}

if (!function_exists('hw_progression_select_rotating_quests')) {
    /**
     * Pure deterministic rotating quest selector by role + local day/week key.
     * Pure readers never receive author-only quests like publish_chapter.
     *
     * @param 'reader'|'author' $role
     * @param string            $day_key  YYYY-MM-DD
     * @param string            $week_key oW (ISO year+week)
     * @return array{daily:list<string>,weekly:list<string>}
     */
    function hw_progression_select_rotating_quests(string $role, string $day_key, string $week_key): array {
        $is_author = ($role === 'author');
        $pick = static function (array $pool, int $count, string $seed): array {
            $n = count($pool);
            if ($n <= $count) {
                return array_values($pool);
            }
            $start = abs(crc32($seed)) % $n;
            $out = [];
            for ($i = 0; $i < $count; $i++) {
                $out[] = $pool[($start + $i) % $n];
            }
            return $out;
        };

        if ($is_author) {
            $daily = array_merge(
                ['read_chapter'],
                $pick(['revise_chapter', 'studio_activity', 'community_post', 'chapter_comment'], 2, 'd:author:' . $day_key)
            );
            $weekly = array_merge(
                ['publish_chapter'],
                $pick(['craft_study', 'studio_activity_weekly', 'arena_response', 'leave_review', 'follow_story'], 3, 'w:author:' . $week_key)
            );
        } else {
            $daily = array_merge(
                ['read_chapter'],
                $pick(['chapter_comment', 'community_react', 'community_post', 'arena_vote'], 2, 'd:reader:' . $day_key)
            );
            $weekly = $pick(['finish_story', 'leave_review', 'follow_story', 'arena_response', 'read_streak_3'], 4, 'w:reader:' . $week_key);
        }

        return [
            'daily' => array_values(array_unique($daily)),
            'weekly' => array_values(array_unique($weekly)),
        ];
    }
}

if (!function_exists('hw_progression_user_period_keys')) {
    /**
     * Local day (YYYY-MM-DD), ISO week (oW), and reset countdown seconds in user's timezone.
     *
     * @param int $user_id
     * @return array{day:string,week:string,daily_reset_secs:int,weekly_reset_secs:int}
     */
    function hw_progression_user_period_keys($user_id): array {
        $tz = function_exists('hw_gam_user_timezone')
            ? hw_gam_user_timezone($user_id)
            : (function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC'));
        $now = new DateTimeImmutable('now', $tz);
        $next_day = $now->modify('tomorrow')->setTime(0, 0, 0);
        $next_week = $now->modify('monday next week')->setTime(0, 0, 0);
        return [
            'day' => $now->format('Y-m-d'),
            'week' => $now->format('oW'),
            'daily_reset_secs' => max(0, $next_day->getTimestamp() - $now->getTimestamp()),
            'weekly_reset_secs' => max(0, $next_week->getTimestamp() - $now->getTimestamp()),
        ];
    }
}

if (!function_exists('hw_progression_quest_state_v2')) {
    /**
     * Role-personalized rotating daily/weekly quests + weekly 100% Wisp Bonus Chest state.
     * Read-only (zero DB writes).
     *
     * @param int $user_id
     * @return array<string,mixed>
     */
    function hw_progression_quest_state_v2($user_id): array {
        $user_id = absint($user_id);
        $periods = hw_progression_user_period_keys($user_id);
        $day = $periods['day'];
        $week = $periods['week'];
        $role = hw_progression_user_quest_role($user_id);

        $meta = get_user_meta($user_id, 'hw_progression_quests', true);
        if (!is_array($meta)) {
            $meta = [];
        }
        $daily_done_map = (array) ($meta['daily'][$day] ?? []);
        $weekly_done_map = (array) ($meta['weekly'][$week] ?? []);

        $catalog = hw_progression_extended_quest_catalog();
        $selected = hw_progression_select_rotating_quests($role, $day, $week);
        $wisp_plural = function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default');
        $wisp_singular = function_exists('hw_wisps_label') ? hw_wisps_label(false) : __('Wisp', 'default');

        $daily = [];
        $daily_done = 0;
        foreach ($selected['daily'] as $qid) {
            if (empty($catalog[$qid])) {
                continue;
            }
            $def = $catalog[$qid];
            $done = !empty($daily_done_map[$qid]);
            if ($done) {
                $daily_done++;
            }
            $amt = (int) ($def['wisps'] ?? $def['xp'] ?? 0);
            $daily[] = [
                'id' => $qid,
                'label' => (string) $def['label'],
                'done' => $done,
                'xp' => (int) $def['xp'],
                'wisps' => $amt,
                'reward_unit' => 'wisps',
                'reward_label' => sprintf(__('+%1$d %2$s', 'default'), $amt, $amt === 1 ? $wisp_singular : $wisp_plural),
                'bonus' => !empty($def['bonus']),
                'track' => (string) $def['track'],
            ];
        }

        $weekly = [];
        $weekly_done = 0;
        foreach ($selected['weekly'] as $qid) {
            if (empty($catalog[$qid])) {
                continue;
            }
            $def = $catalog[$qid];
            $done = !empty($weekly_done_map[$qid]);
            if ($done) {
                $weekly_done++;
            }
            $amt = (int) ($def['wisps'] ?? $def['xp'] ?? 0);
            $weekly[] = [
                'id' => $qid,
                'label' => (string) $def['label'],
                'done' => $done,
                'xp' => (int) $def['xp'],
                'wisps' => $amt,
                'reward_unit' => 'wisps',
                'reward_label' => sprintf(__('+%1$d %2$s', 'default'), $amt, $amt === 1 ? $wisp_singular : $wisp_plural),
                'bonus' => !empty($def['bonus']),
                'track' => (string) $def['track'],
            ];
        }

        $claimed_map = get_user_meta($user_id, 'hw_progression_weekly_chest_claimed', true);
        $claimed = is_array($claimed_map) && !empty($claimed_map[$week]);
        $weekly_total = count($weekly);
        $eligible = ($weekly_total > 0 && $weekly_done >= $weekly_total && !$claimed);

        return [
            'role' => $role,
            'day' => $day,
            'week' => $week,
            'daily' => $daily,
            'weekly' => $weekly,
            'daily_done' => $daily_done,
            'daily_total' => count($daily),
            'weekly_done' => $weekly_done,
            'weekly_total' => $weekly_total,
            'daily_reset_secs' => $periods['daily_reset_secs'],
            'weekly_reset_secs' => $periods['weekly_reset_secs'],
            'weekly_chest' => [
                'week' => $week,
                'reward_wisps' => HW_PROGRESSION_WEEKLY_CHEST_WISPS,
                'eligible' => $eligible,
                'claimed' => $claimed,
            ],
        ];
    }
}

if (!function_exists('hw_progression_claim_weekly_chest')) {
    /**
     * Claim the weekly 100% completion Wisp bonus chest (idempotent).
     *
     * @param int $user_id
     * @return array{ok:bool,wisps:int,claimed:bool,message:string}
     */
    function hw_progression_claim_weekly_chest($user_id): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return ['ok' => false, 'wisps' => 0, 'claimed' => false, 'message' => __('Sign in required.', 'default')];
        }
        $state = hw_progression_quest_state_v2($user_id);
        $chest = (array) ($state['weekly_chest'] ?? []);
        $week = (string) ($chest['week'] ?? current_time('oW'));
        if (!empty($chest['claimed'])) {
            return ['ok' => true, 'wisps' => 0, 'claimed' => true, 'message' => __('Weekly Wisp chest already claimed.', 'default')];
        }
        if (empty($chest['eligible'])) {
            return ['ok' => false, 'wisps' => 0, 'claimed' => false, 'message' => __('Finish all weekly goals to unlock the Wisp chest.', 'default')];
        }
        $reward = HW_PROGRESSION_WEEKLY_CHEST_WISPS;
        $ref = 'quest_weekly_chest_' . $week . '_' . $user_id;
        if (function_exists('hw_wisps_grant')) {
            hw_wisps_grant($user_id, $reward, 'weekly_quest_chest', $ref, ['week' => $week]);
        }
        $claimed_map = get_user_meta($user_id, 'hw_progression_weekly_chest_claimed', true);
        if (!is_array($claimed_map)) {
            $claimed_map = [];
        }
        $claimed_map[$week] = time();
        if (count($claimed_map) > 12) {
            $claimed_map = array_slice($claimed_map, -8, null, true);
        }
        update_user_meta($user_id, 'hw_progression_weekly_chest_claimed', $claimed_map);

        return [
            'ok' => true,
            'wisps' => $reward,
            'claimed' => true,
            'message' => sprintf(__('Claimed +%d Wisps from your Weekly Chest!', 'default'), $reward),
        ];
    }
}

/* ============================================================
   ADDITIONAL QUEST COMPLETION HOOKS
============================================================ */

if (function_exists('add_action')) {
    add_action('hw_arena_vote_toggled', static function ($submission_id, $user_id = 0) {
        unset($submission_id);
        $uid = absint($user_id ?: get_current_user_id());
        if ($uid > 0 && function_exists('hw_progression_quest_complete')) {
            hw_progression_quest_complete($uid, 'arena_vote', 'daily');
        }
    }, 15, 2);

    add_action('hw_streak_touched', static function ($user_id, $kind, $next) {
        $uid = absint($user_id);
        if ($uid > 0 && $kind === 'read' && (int) ($next['current'] ?? 0) >= 3 && function_exists('hw_progression_quest_complete')) {
            hw_progression_quest_complete($uid, 'read_streak_3', 'weekly');
        }
    }, 15, 3);

    add_action('hw_progression_xp_granted', static function ($user_id, $track, $amount, $reason) {
        unset($track, $amount);
        $uid = absint($user_id);
        $reason = sanitize_key((string) $reason);
        if ($uid <= 0 || !function_exists('hw_progression_quest_complete')) {
            return;
        }
        if ($reason === 'craft_study_pass') {
            hw_progression_quest_complete($uid, 'craft_study', 'weekly');
        } elseif ($reason === 'studio_activity_weekly' || $reason === 'studio_activity_first') {
            hw_progression_quest_complete($uid, 'studio_activity', 'daily');
            hw_progression_quest_complete($uid, 'studio_activity_weekly', 'weekly');
        }
    }, 15, 4);

    add_action('post_updated', static function ($post_id, $post_after, $post_before) {
        if (!$post_after instanceof WP_Post || !$post_before instanceof WP_Post) {
            return;
        }
        if ($post_after->post_type !== 'chapter' || $post_after->post_status !== 'publish' || $post_before->post_status !== 'publish') {
            return;
        }
        if ((string) $post_after->post_content === (string) $post_before->post_content) {
            return;
        }
        $uid = absint($post_after->post_author);
        if ($uid > 0 && function_exists('hw_progression_quest_complete')) {
            hw_progression_quest_complete($uid, 'revise_chapter', 'daily');
        }
    }, 20, 3);

    /* ============================================================
       AJAX & REST ENDPOINTS (CELEBRATIONS, DAILY VISIT, QUESTS)
    ============================================================ */

    add_action('wp_ajax_hw_progression_ack_unlocks', static function () {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        if (isset($_POST['keys']) && is_array($_POST['keys'])) {
            $keys = array_map('sanitize_text_field', wp_unslash($_POST['keys']));
        } elseif (isset($_POST['keys'])) {
            $raw = sanitize_text_field(wp_unslash((string) $_POST['keys']));
            $decoded = json_decode($raw, true);
            $keys = is_array($decoded) ? array_map('sanitize_text_field', $decoded) : array_filter(explode(',', $raw));
        } else {
            $keys = [];
        }
        $remaining = hw_progression_ack_pending_unlocks(get_current_user_id(), $keys);
        wp_send_json_success(['remaining' => $remaining]);
    });

    add_action('wp_ajax_hw_progression_daily_visit', static function () {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        $uid = get_current_user_id();
        if (!function_exists('hw_embers_enabled') || !hw_embers_enabled() || !function_exists('hw_embers_try_daily_visit_grant')) {
            wp_send_json_success(['ok' => true, 'granted' => 0, 'duplicate' => true]);
        }
        $res = hw_embers_try_daily_visit_grant($uid);
        wp_send_json_success($res);
    });

    add_action('wp_ajax_hw_progression_claim_weekly_chest', static function () {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        $res = hw_progression_claim_weekly_chest(get_current_user_id());
        if (empty($res['ok'])) {
            wp_send_json_error($res, 400);
        }
        wp_send_json_success($res);
    });

    add_action('rest_api_init', static function () {
        $auth_cb = static function () {
            return is_user_logged_in();
        };
        register_rest_route('hw/v1', '/progression/pending', [
            'methods' => 'GET',
            'permission_callback' => $auth_cb,
            'callback' => static function () {
                $uid = get_current_user_id();
                $quiet = hw_progression_is_quiet_mode($uid);
                $resp = new WP_REST_Response([
                    'quiet_mode' => $quiet,
                    'pending' => $quiet ? [] : hw_progression_peek_pending_unlocks($uid),
                ], 200);
                $resp->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
                return $resp;
            },
        ]);
        register_rest_route('hw/v1', '/progression/ack-unlocks', [
            'methods' => 'POST',
            'permission_callback' => $auth_cb,
            'callback' => static function (WP_REST_Request $req) {
                $keys = $req->get_param('keys');
                $keys = is_array($keys) ? array_map('sanitize_text_field', $keys) : [];
                $remaining = hw_progression_ack_pending_unlocks(get_current_user_id(), $keys);
                return new WP_REST_Response(['ok' => true, 'remaining' => $remaining], 200);
            },
        ]);
        register_rest_route('hw/v1', '/progression/daily-visit', [
            'methods' => 'POST',
            'permission_callback' => $auth_cb,
            'callback' => static function () {
                $uid = get_current_user_id();
                if (!function_exists('hw_embers_enabled') || !hw_embers_enabled() || !function_exists('hw_embers_try_daily_visit_grant')) {
                    return new WP_REST_Response(['ok' => true, 'granted' => 0, 'duplicate' => true], 200);
                }
                return new WP_REST_Response(hw_embers_try_daily_visit_grant($uid), 200);
            },
        ]);
        register_rest_route('hw/v1', '/progression/quests', [
            'methods' => 'GET',
            'permission_callback' => $auth_cb,
            'callback' => static function () {
                $uid = get_current_user_id();
                $resp = new WP_REST_Response([
                    'quiet_mode' => hw_progression_is_quiet_mode($uid),
                    'quests' => hw_progression_quest_state_v2($uid),
                ], 200);
                $resp->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
                return $resp;
            },
        ]);
        register_rest_route('hw/v1', '/progression/claim-weekly-chest', [
            'methods' => 'POST',
            'permission_callback' => $auth_cb,
            'callback' => static function () {
                $res = hw_progression_claim_weekly_chest(get_current_user_id());
                return new WP_REST_Response($res, !empty($res['ok']) ? 200 : 400);
            },
        ]);
    });

    /* ============================================================
       GLOBAL CELEBRATION RUNTIME, QUIET MODE & QUESTS DRAWER
    ============================================================ */

    add_filter('body_class', static function ($classes) {
        if (is_user_logged_in() && hw_progression_is_quiet_mode(get_current_user_id())) {
            $classes[] = 'hw-quiet-mode';
        }
        return $classes;
    });

    add_action('wp_enqueue_scripts', static function () {
        if (is_admin() || !is_user_logged_in()) {
            return;
        }
        $uid = get_current_user_id();
        $quiet = hw_progression_is_quiet_mode($uid);
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());

        $toast_css = $dir . 'CSS/HearthWriteProgressionToast.css';
        if (is_readable($toast_css)) {
            wp_enqueue_style(
                'hw-progression-toast',
                $uri . 'CSS/HearthWriteProgressionToast.css',
                [],
                (string) filemtime($toast_css)
            );
        }

        $js_file = $dir . 'JS/HearthWriteProgressionCelebration.js';
        if (!is_readable($js_file)) {
            return;
        }
        wp_enqueue_script(
            'hw-progression-celebration',
            $uri . 'JS/HearthWriteProgressionCelebration.js',
            [],
            (string) filemtime($js_file),
            true
        );

        $uri_path = isset($_SERVER['REQUEST_URI']) ? (string) wp_parse_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH) : '';
        $surface = 'other';
        if (is_singular(['chapter', 'story'])) {
            $surface = 'reader';
        } elseif (preg_match('#/library(/|$)#i', $uri_path)) {
            $surface = 'library';
        } elseif (preg_match('#/(studio|author-dashboard)(/|$)#i', $uri_path)) {
            $surface = 'studio';
        } elseif (preg_match('#/profile(/|$)#i', $uri_path)) {
            $surface = 'profile';
        }

        $day_key = function_exists('hw_gam_user_day_key') ? hw_gam_user_day_key($uid) : current_time('Y-m-d');
        wp_localize_script('hw-progression-celebration', 'hwProgressionRuntime', [
            'uid' => $uid,
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'restBase' => rest_url('hw/v1/progression'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'restNonce' => wp_create_nonce('wp_rest'),
            'quietMode' => $quiet,
            'surface' => $surface,
            'profileUrl' => function_exists('hw_profile_home_url') ? hw_profile_home_url() : home_url('/profile/'),
            'pending' => $quiet ? [] : hw_progression_peek_pending_unlocks($uid),
            'dailyVisitDay' => $day_key,
            'dailyVisitEnabled' => function_exists('hw_embers_enabled') && hw_embers_enabled(),
        ]);
    }, 55);

    add_action('wp_footer', static function () {
        if (is_admin() || !is_user_logged_in()) {
            return;
        }
        $uid = get_current_user_id();
        if (hw_progression_is_quiet_mode($uid)) {
            return;
        }
        $uri_path = isset($_SERVER['REQUEST_URI']) ? (string) wp_parse_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH) : '';
        $is_library = (bool) preg_match('#/library(/|$)#i', $uri_path);
        $is_studio = (bool) preg_match('#/(studio|author-dashboard)(/|$)#i', $uri_path);
        if (!$is_library && !$is_studio) {
            return;
        }
        if (function_exists('hw_progression_load_render')) {
            hw_progression_load_render();
        }
        if (!function_exists('hw_progression_render_quest_panel')) {
            return;
        }
        $quests = hw_progression_quest_state_v2($uid);
        $done = (int) ($quests['daily_done'] ?? 0) + (int) ($quests['weekly_done'] ?? 0);
        $total = (int) ($quests['daily_total'] ?? 0) + (int) ($quests['weekly_total'] ?? 0);
        $chest_ready = !empty($quests['weekly_chest']['eligible']);
        $profile_url = function_exists('hw_profile_home_url') ? hw_profile_home_url() : home_url('/profile/');
        ?>
        <div class="hw-prog-quest-shell" data-hw-quest-shell>
            <div class="hw-prog-quest-fab-wrap<?php echo $chest_ready ? ' has-chest' : ''; ?>" data-hw-quest-fab-wrap>
                <button
                    type="button"
                    class="hw-prog-quest-fab<?php echo $chest_ready ? ' has-chest' : ''; ?>"
                    data-hw-quest-drawer-open
                    aria-haspopup="dialog"
                    aria-controls="hw-prog-quest-drawer"
                    aria-expanded="false"
                >
                    <span class="hw-prog-quest-fab__label"><?php esc_html_e("Today's Jobs", 'default'); ?></span>
                    <span class="hw-prog-quest-fab__count"><?php echo esc_html($done . '/' . $total); ?></span>
                </button>
                <button
                    type="button"
                    class="hw-prog-quest-fab__dismiss"
                    data-hw-quest-fab-dismiss
                    aria-label="<?php esc_attr_e("Hide Today's Jobs for today", 'default'); ?>"
                    title="<?php esc_attr_e('Hide for today', 'default'); ?>"
                >
                    <svg viewBox="0 0 12 12" width="11" height="11" aria-hidden="true" focusable="false"><path d="M2 2l8 8M10 2L2 10" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="hw-prog-quest-backdrop" data-hw-quest-drawer-close hidden></div>
            <aside
                id="hw-prog-quest-drawer"
                class="hw-prog-quest-drawer"
                role="dialog"
                aria-modal="true"
                aria-labelledby="hw-prog-quest-drawer-title"
                data-hw-quest-drawer
                hidden
            >
                <header class="hw-prog-quest-drawer__head">
                    <div class="hw-prog-quest-drawer__head-copy">
                        <h2 id="hw-prog-quest-drawer-title" class="hw-prog-quest-drawer__title"><?php esc_html_e("Today's Jobs", 'default'); ?></h2>
                        <p class="hw-prog-quest-drawer__meta<?php echo ($total > 0 && $done >= $total) ? ' is-complete' : ''; ?>">
                            <?php echo esc_html(sprintf(__('%1$d of %2$d completed', 'default'), $done, $total)); ?>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="hw-prog-quest-drawer__close"
                        data-hw-quest-drawer-close
                        aria-label="<?php esc_attr_e("Close Today's Jobs", 'default'); ?>"
                    >
                        <svg viewBox="0 0 14 14" width="14" height="14" aria-hidden="true" focusable="false"><path d="M2.5 2.5l9 9M11.5 2.5l-9 9" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </button>
                </header>
                <div class="hw-prog-quest-drawer__body">
                    <?php
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped internally
                    echo hw_progression_render_quest_panel($quests, ['context' => 'drawer']);
                    if ($is_studio && function_exists('hw_progression_render_streak_freezes_card')) {
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped internally
                        echo hw_progression_render_streak_freezes_card($uid, 'write');
                    }
                    ?>
                </div>
                <footer class="hw-prog-quest-drawer__foot">
                    <a class="hw-prog-quest-drawer__link" href="<?php echo esc_url($profile_url); ?>">
                        <span><?php esc_html_e('View full Hearth Paths', 'default'); ?></span>
                        <svg viewBox="0 0 14 14" width="13" height="13" aria-hidden="true" focusable="false"><path d="M3 7h8M8 3.5L11.5 7 8 10.5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </a>
                    <button type="button" class="hw-prog-quest-drawer__done-btn" data-hw-quest-drawer-close>
                        <?php esc_html_e('Close', 'default'); ?>
                    </button>
                </footer>
            </aside>
        </div>
        <?php
    }, 10);
}
