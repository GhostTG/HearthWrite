<?php
/**
 * Weekly Prompt — XP, badges, streaks, event log, notifications.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Idempotent Weekly Prompt event log. Returns true if this is the first time.
 */
function hw_arena_event_claim($user_id, $event_key, $ref_key, array $payload = []) {
    global $wpdb;
    $user_id = (int) $user_id;
    if ($user_id <= 0 || !function_exists('hw_table_name')) {
        return false;
    }
    $t = hw_table_name('hw_prompt_event_log');
    $ok = $wpdb->insert(
        $t,
        [
            'user_id' => $user_id,
            'event_key' => sanitize_key($event_key),
            'ref_key' => sanitize_text_field($ref_key),
            'payload' => $payload ? wp_json_encode($payload) : null,
            'created_at' => current_time('mysql'),
        ],
        ['%d', '%s', '%s', '%s', '%s']
    );
    return (bool) $ok;
}

function hw_arena_add_submission_points($submission_id, $amount) {
    global $wpdb;
    $amount = max(0, (int) $amount);
    if ($amount <= 0) {
        return;
    }
    $t = hw_table_name('hw_prompt_submissions');
    $wpdb->query($wpdb->prepare(
        'UPDATE %i SET points_earned = points_earned + %d WHERE id = %d',
        $t,
        $amount,
        (int) $submission_id
    ));
}

/**
 * Canonical XP award wrapper for Weekly Prompts.
 * Prefers hw_gam_award() so 'author' lifetime awards (placements, votes received,
 * streaks) bypass daily activity caps; falls back cleanly when progression is unloaded.
 *
 * @param int        $user_id
 * @param string     $track   'author'|'reader'
 * @param string     $reason  Catalog key (e.g. prompt_submit, prompt_placement, prompt_vote)
 * @param string     $ref
 * @param int|null   $amount  Optional explicit XP amount
 * @param string     $class   ''|'activity'|'lifetime'
 * @return array<string,mixed>
 */
function hw_arena_grant_xp($user_id, $track, $reason, $ref, $amount = null, $class = '') {
    $user_id = (int) $user_id;
    $track = sanitize_key((string) $track) ?: 'author';
    $reason = sanitize_key((string) $reason);
    $ref = (string) $ref;
    if ($user_id <= 0 || $ref === '') {
        return ['granted' => 0];
    }
    if (function_exists('hw_gam_award')) {
        $opts = [];
        if ($amount !== null) {
            $opts['amount'] = (int) $amount;
        }
        if ($class !== '') {
            $opts['class'] = sanitize_key((string) $class);
        }
        return (array) hw_gam_award($user_id, $track, $reason, $ref, $opts);
    }
    if (function_exists('hw_progression_grant_xp')) {
        return (array) hw_progression_grant_xp($user_id, $track, (int) ($amount ?? 0), $reason, $ref);
    }
    return ['granted' => 0];
}

function hw_arena_grant_reader_xp($user_id, $amount, $reason, $ref) {
    return hw_arena_grant_xp($user_id, 'reader', $reason, $ref, (int) $amount);
}

function hw_arena_notify($user_id, $type, array $payload = []) {
    if (!function_exists('hw_notifications_insert')) {
        return;
    }
    $rk = 'user_' . (int) $user_id;
    hw_notifications_insert($rk, sanitize_key($type), 0, 0, $payload);
}

/**
 * Collect all deduplicated user IDs subscribed to Weekly Prompt live alerts.
 * No hard 300-user cap; respects explicit hw_arena_prompt_alerts === '0' opt-out.
 *
 * @return list<int>
 */
function hw_arena_collect_live_alert_recipient_ids() {
    $ids = [];
    global $wpdb;
    if (isset($wpdb) && is_object($wpdb) && function_exists('hw_table_name')) {
        $t = hw_table_name('hw_prompt_submissions');
        $prior = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT user_id FROM %i WHERE status = 'published' AND user_id > 0",
                $t
            )
        );
        if (is_array($prior)) {
            foreach ($prior as $uid) {
                $uid = (int) $uid;
                if ($uid > 0 && (string) get_user_meta($uid, 'hw_arena_prompt_alerts', true) !== '0') {
                    $ids[$uid] = true;
                }
            }
        }
    }
    foreach (['hw_arena_prompt_alerts', 'hw_email_community_digest'] as $meta_key) {
        $blast_args = [
            'fields' => 'ID',
            'meta_key' => $meta_key,
            'meta_value' => '1',
            'number' => -1,
        ];
        if (function_exists('hw_account_member_user_query_args')) {
            $blast_args = hw_account_member_user_query_args($blast_args);
        }
        $users = get_users($blast_args);
        foreach ((array) $users as $uid) {
            $uid = (int) $uid;
            if ($uid <= 0) {
                continue;
            }
            if ($meta_key === 'hw_email_community_digest'
                && (string) get_user_meta($uid, 'hw_arena_prompt_alerts', true) === '0') {
                continue;
            }
            $ids[$uid] = true;
        }
    }
    $out = [];
    foreach (array_keys($ids) as $uid) {
        if ($uid <= 0) {
            continue;
        }
        if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only($uid)) {
            continue;
        }
        $out[] = (int) $uid;
    }
    sort($out, SORT_NUMERIC);
    return $out;
}

/**
 * Dispatch one chunk of live-prompt notifications and schedule the next chunk via WP-Cron.
 *
 * @param int $prompt_id
 * @param int $offset
 * @param int $batch_size
 * @return int Notifications sent in this chunk.
 */
function hw_arena_dispatch_live_notify_batch($prompt_id, $offset = 0, $batch_size = 200) {
    $prompt_id = (int) $prompt_id;
    $offset = max(0, (int) $offset);
    $batch_size = max(1, min(500, (int) $batch_size));
    if ($prompt_id <= 0) {
        return 0;
    }
    $queue_key = 'hw_arena_live_queue_' . $prompt_id;
    $all_ids = get_transient($queue_key);
    if (!is_array($all_ids) || !$all_ids) {
        return 0;
    }

    $prompt = get_post($prompt_id);
    $title = ($prompt instanceof WP_Post) ? get_the_title($prompt) : __('This week’s prompt', 'default');
    $url = function_exists('hw_arena_url') ? hw_arena_url() : home_url('/writing-arena/');
    $payload = [
        'title' => sprintf(__('New Weekly Prompt: %s', 'default'), $title),
        'url' => $url,
        'prompt_id' => $prompt_id,
    ];

    $slice = array_slice($all_ids, $offset, $batch_size);
    $sent = 0;
    foreach ($slice as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0) {
            continue;
        }
        if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only($uid)) {
            continue;
        }
        hw_arena_notify($uid, 'arena_prompt_live', $payload);
        $sent++;
    }

    $next_offset = $offset + $batch_size;
    if ($next_offset < count($all_ids)) {
        wp_schedule_single_event(time() + 15, 'hw_arena_notify_live_batch', [$prompt_id, $next_offset, $batch_size]);
    } else {
        delete_transient($queue_key);
    }
    return $sent;
}
add_action('hw_arena_notify_live_batch', 'hw_arena_dispatch_live_notify_batch', 10, 3);

/**
 * In-app notify when a prompt goes live using chunked WP-Cron batches of 200.
 * Audience: prior Weekly Prompt publishers + community-digest opt-ins + hw_arena_prompt_alerts=1.
 */
function hw_arena_notify_prompt_live($prompt_id) {
    $prompt_id = (int) $prompt_id;
    if ($prompt_id <= 0) {
        return;
    }
    $lock = 'hw_arena_live_notified_' . $prompt_id;
    if (get_transient($lock)) {
        do_action('hw_arena_prompt_live_notify', $prompt_id);
        return;
    }
    set_transient($lock, 1, WEEK_IN_SECONDS);

    $ids = hw_arena_collect_live_alert_recipient_ids();
    if (!$ids) {
        do_action('hw_arena_prompt_live_notify', $prompt_id, 0);
        return;
    }
    $batch_size = 200;
    set_transient('hw_arena_live_queue_' . $prompt_id, $ids, DAY_IN_SECONDS);
    $first_batch_sent = hw_arena_dispatch_live_notify_batch($prompt_id, 0, $batch_size);

    do_action('hw_arena_prompt_live_notify', $prompt_id, $first_batch_sent, count($ids));
}

/**
 * Pure check: is a prompt closing within the given window (default 24h) and still open?
 *
 * @param string $ends_at
 * @param int    $now_ts
 * @param int    $window_seconds
 * @return bool
 */
function hw_arena_prompt_in_deadline_window($ends_at, $now_ts = 0, $window_seconds = 86400) {
    $ends_at = trim((string) $ends_at);
    if ($ends_at === '') {
        return false;
    }
    $ends_ts = strtotime($ends_at);
    if (!$ends_ts) {
        return false;
    }
    $now_ts = $now_ts > 0 ? (int) $now_ts : (int) current_time('timestamp');
    $remaining = $ends_ts - $now_ts;
    return $remaining > 0 && $remaining <= max(60, (int) $window_seconds);
}

/**
 * Notify users who have an unsubmitted draft on an active prompt closing within 24h.
 * Idempotent per user + prompt via hw_arena_event_claim('draft_deadline_24h', ...).
 *
 * @param int $now_ts
 * @return int Count of nudges sent.
 */
function hw_arena_send_draft_deadline_nudges($now_ts = 0) {
    if (!function_exists('hw_arena_get_active_prompt') || !function_exists('hw_arena_get_prompt_meta')) {
        return 0;
    }
    $prompt = hw_arena_get_active_prompt();
    if (!$prompt) {
        return 0;
    }
    $prompt_id = (int) $prompt->ID;
    $meta = hw_arena_get_prompt_meta($prompt_id);
    if (($meta['status'] ?? '') !== 'active') {
        return 0;
    }
    $now_ts = $now_ts > 0 ? (int) $now_ts : (int) current_time('timestamp');
    if (!hw_arena_prompt_in_deadline_window((string) ($meta['ends_at'] ?? ''), $now_ts, DAY_IN_SECONDS)) {
        return 0;
    }
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb) || !function_exists('hw_table_name')) {
        return 0;
    }
    $t = hw_table_name('hw_prompt_submissions');
    $drafts = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, user_id, title FROM %i WHERE prompt_id = %d AND status = 'draft' AND user_id > 0",
            $t,
            $prompt_id
        ),
        ARRAY_A
    );
    if (!is_array($drafts) || !$drafts) {
        return 0;
    }

    $ends_ts = (int) strtotime((string) ($meta['ends_at'] ?? ''));
    $hours_left = max(1, (int) ceil(max(1, $ends_ts - $now_ts) / HOUR_IN_SECONDS));
    $write_url = function_exists('hw_arena_url')
        ? add_query_arg('hw_arena_view', 'write', hw_arena_url())
        : home_url('/writing-arena/?hw_arena_view=write');
    $prompt_title = get_the_title($prompt);
    $sent = 0;

    foreach ($drafts as $row) {
        $uid = (int) ($row['user_id'] ?? 0);
        $sid = (int) ($row['id'] ?? 0);
        if ($uid <= 0) {
            continue;
        }
        if ((string) get_user_meta($uid, 'hw_arena_prompt_alerts', true) === '0') {
            continue;
        }
        if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only($uid)) {
            continue;
        }
        $ref = 'prompt_' . $prompt_id . '_draft_24h';
        if (!hw_arena_event_claim($uid, 'draft_deadline_24h', $ref, ['submission_id' => $sid])) {
            continue;
        }
        hw_arena_notify($uid, 'arena_draft_deadline', [
            'title' => sprintf(
                /* translators: 1: hours remaining, 2: prompt title */
                __('24h left (%1$dh) to submit your draft for "%2$s"', 'default'),
                $hours_left,
                $prompt_title
            ),
            'url' => $write_url,
            'prompt_id' => $prompt_id,
            'submission_id' => $sid,
            'hours_left' => $hours_left,
        ]);
        $sent++;
    }
    return $sent;
}
add_action('hw_arena_draft_deadline_nudge_tick', 'hw_arena_send_draft_deadline_nudges');

/**
 * After publish submit.
 */
function hw_arena_progress_on_submit($prompt_id, $submission_id, $user_id) {
    $meta = hw_arena_get_prompt_meta((int) $prompt_id);
    if (empty($meta['points_enabled'])) {
        hw_arena_update_streak_on_submit($user_id, $prompt_id);
        hw_arena_evaluate_prompt_badges($user_id);
        do_action('hw_arena_submission_published', $prompt_id, $submission_id, $user_id);
        return;
    }
    $cfg = hw_arena_config();
    $ref = 'prompt_' . (int) $prompt_id . '_submit';
    if (!hw_arena_event_claim($user_id, 'submit', $ref, ['submission_id' => (int) $submission_id])) {
        return;
    }
    $grant = hw_arena_grant_xp($user_id, 'author', 'prompt_submit', $ref, (int) $cfg['xp_submit'], 'activity');
    $granted = (int) ($grant['granted'] ?? 0);
    if ($granted > 0) {
        hw_arena_add_submission_points($submission_id, $granted);
    }
    hw_arena_update_streak_on_submit($user_id, $prompt_id);
    hw_arena_evaluate_prompt_badges($user_id);
    do_action('hw_arena_submission_published', $prompt_id, $submission_id, $user_id);
}

/**
 * Vote cast + votes received batches.
 */
function hw_arena_progress_on_vote($prompt_id, $submission_id, $voter_id, $author_id) {
    $meta = hw_arena_get_prompt_meta((int) $prompt_id);
    if (empty($meta['points_enabled'])) {
        hw_arena_evaluate_prompt_badges($author_id);
        return;
    }
    $cfg = hw_arena_config();
    $vote_ref = 'prompt_' . (int) $prompt_id . '_vote_' . (int) $submission_id;
    if (hw_arena_event_claim($voter_id, 'vote_cast', $vote_ref)) {
        hw_arena_grant_xp($voter_id, 'reader', 'prompt_vote', $vote_ref, (int) $cfg['xp_vote_cast'], 'activity');
    }

    // Batch XP for author every N votes received on this submission.
    global $wpdb;
    $votes = hw_table_name('hw_prompt_votes');
    $count = (int) $wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM %i WHERE submission_id = %d',
        $votes,
        (int) $submission_id
    ));
    $batch = max(1, (int) ($cfg['votes_received_batch_size'] ?? 5));
    if ($count > 0 && $count % $batch === 0) {
        $bref = 'prompt_' . (int) $prompt_id . '_recv_' . (int) $submission_id . '_b' . (int) floor($count / $batch);
        if (hw_arena_event_claim($author_id, 'votes_received', $bref, ['count' => $count])) {
            $g = hw_arena_grant_xp($author_id, 'author', 'prompt_votes_received', $bref, (int) $cfg['xp_votes_received_batch'], 'lifetime');
            $granted = (int) ($g['granted'] ?? 0);
            if ($granted > 0) {
                hw_arena_add_submission_points($submission_id, $granted);
            }
            $entry_url = function_exists('hw_arena_entry_url') ? hw_arena_entry_url((int) $submission_id) : hw_arena_url();
            hw_arena_notify($author_id, 'arena_vote_received', [
                'title' => sprintf(
                    /* translators: %d: total votes received */
                    __('Your Weekly Prompt entry reached %d votes', 'default'),
                    $count
                ),
                'url' => $entry_url,
                'submission_id' => (int) $submission_id,
                'prompt_id' => (int) $prompt_id,
                'count' => $count,
            ]);
        }
    }
    hw_arena_evaluate_prompt_badges($author_id);
}

function hw_arena_update_streak_on_submit($user_id, $prompt_id) {
    $user_id = (int) $user_id;
    $week = hw_arena_week_key_for_prompt($prompt_id);
    $last = (string) get_user_meta($user_id, 'hw_prompt_streak_last_week_key', true);
    $current = (int) get_user_meta($user_id, 'hw_prompt_streak_current', true);
    $longest = (int) get_user_meta($user_id, 'hw_prompt_streak_longest', true);

    if ($last === $week) {
        // Already counted this prompt week.
        return $current;
    }

    $next = 1;
    if ($last !== '') {
        // Contiguous ISO weeks: if last is previous ISO week, continue.
        $last_ts = strtotime($last . '-1'); // approximate
        $this_ts = strtotime($week . '-1');
        if ($last_ts && $this_ts) {
            $diff_weeks = (int) round(($this_ts - $last_ts) / WEEK_IN_SECONDS);
            if ($diff_weeks === 1) {
                $next = $current + 1;
            } elseif ($diff_weeks <= 0) {
                $next = max(1, $current);
            }
        }
    }

    update_user_meta($user_id, 'hw_prompt_streak_current', $next);
    update_user_meta($user_id, 'hw_prompt_streak_longest', max($longest, $next));
    update_user_meta($user_id, 'hw_prompt_streak_last_week_key', $week);

    if (in_array($next, [3, 10, 25], true)) {
        $ref = 'streak_' . $next;
        if (hw_arena_event_claim($user_id, 'streak_milestone', $ref)) {
            $meta = hw_arena_get_prompt_meta((int) $prompt_id);
            if (!empty($meta['points_enabled'])) {
                $cfg = hw_arena_config();
                hw_arena_grant_xp($user_id, 'author', 'prompt_streak', $ref, (int) $cfg['xp_streak_bonus'], 'lifetime');
            }
            hw_arena_notify($user_id, 'arena_streak', [
                'title' => sprintf(__('Weekly Prompt streak: %d weeks', 'default'), $next),
                'url' => hw_arena_url(),
                'streak' => $next,
            ]);
        }
    }
    hw_arena_evaluate_prompt_badges($user_id);
    return $next;
}

function hw_arena_count_published_for_user($user_id) {
    global $wpdb;
    $t = hw_table_name('hw_prompt_submissions');
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE user_id = %d AND status = 'published'",
        $t,
        (int) $user_id
    ));
}

function hw_arena_count_votes_received($user_id) {
    global $wpdb;
    $subs = hw_table_name('hw_prompt_submissions');
    $votes = hw_table_name('hw_prompt_votes');
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i v
         INNER JOIN %i s ON s.id = v.submission_id
         WHERE s.user_id = %d AND s.status = 'published'",
        $votes,
        $subs,
        (int) $user_id
    ));
}

function hw_arena_evaluate_prompt_badges($user_id) {
    if (!function_exists('hw_progression_evaluate_families')) {
        return;
    }
    $signals = [
        'prompts_published' => hw_arena_count_published_for_user($user_id),
        'prompt_votes_received' => hw_arena_count_votes_received($user_id),
        'prompt_streak_weeks' => (int) get_user_meta($user_id, 'hw_prompt_streak_current', true),
    ];
    $awarded = hw_progression_evaluate_families($user_id, 'reader', $signals);
    foreach ((array) $awarded as $row) {
        if (($row['family'] ?? '') === 'reader_prompts' || str_starts_with((string) ($row['family'] ?? ''), 'reader_prompt')) {
            hw_arena_notify($user_id, 'arena_badge', [
                'title' => __('New Weekly Prompt badge', 'default'),
                'family' => $row['family'],
                'tier' => $row['tier'] ?? 0,
                'url' => hw_arena_url(),
            ]);
        }
    }
}

/**
 * Placement awards on prompt close.
 *
 * @param list<array<string,mixed>> $leaderboard
 */
function hw_arena_progress_on_prompt_close($prompt_id, array $leaderboard) {
    $meta = hw_arena_get_prompt_meta((int) $prompt_id);
    $points_on = !empty($meta['points_enabled']);
    $cfg = hw_arena_config();
    $prompt_id = (int) $prompt_id;
    foreach ($leaderboard as $row) {
        $rank = (int) ($row['rank'] ?? 0);
        $uid = (int) ($row['user_id'] ?? 0);
        $sid = (int) ($row['submission_id'] ?? 0);
        if ($uid <= 0 || $rank <= 0) {
            continue;
        }
        $amount = 0;
        $place_tier = 0;
        $label = '';
        if ($rank === 1) {
            $amount = (int) $cfg['xp_first'];
            $place_tier = 3;
            $label = 'champion';
        } elseif ($rank <= 3) {
            $amount = (int) $cfg['xp_top3'];
            $place_tier = 2;
            $label = 'top3';
        } elseif ($rank <= 10) {
            $amount = (int) $cfg['xp_top10'];
            $place_tier = 1;
            $label = 'top10';
        }
        if ($amount <= 0 && $place_tier <= 0) {
            continue;
        }
        $ref = 'prompt_' . $prompt_id . '_place_' . $rank;
        if (!hw_arena_event_claim($uid, 'placement', $ref, ['rank' => $rank])) {
            continue;
        }
        if ($points_on && $amount > 0) {
            $g = hw_arena_grant_xp($uid, 'author', 'prompt_placement', $ref, $amount, 'lifetime');
            $granted = (int) ($g['granted'] ?? 0);
            if ($granted > 0 && $sid > 0) {
                hw_arena_add_submission_points($sid, $granted);
            }
        }
        if ($place_tier > 0 && function_exists('hw_progression_award_badge')) {
            hw_progression_award_badge($uid, 'reader_prompt_place', $place_tier);
        }
        if ($rank <= 3) {
            hw_arena_set_featured($sid, true);
        }
        $placement_url = ($sid > 0 && function_exists('hw_arena_entry_url'))
            ? hw_arena_entry_url($sid)
            : hw_arena_url();
        hw_arena_notify($uid, 'arena_placement', [
            'title' => sprintf(__('Weekly Prompt placement: #%d', 'default'), $rank),
            'rank' => $rank,
            'label' => $label,
            'submission_id' => $sid,
            'prompt_id' => $prompt_id,
            'url' => $placement_url,
        ]);
        hw_arena_evaluate_prompt_badges($uid);
    }
}

/**
 * @return array{streak_current:int,streak_longest:int,prompts_published:int,votes_received:int,points_hint:int}
 */
function hw_arena_user_progress_summary($user_id) {
    $user_id = (int) $user_id;
    global $wpdb;
    $points = 0;
    if (function_exists('hw_table_name') && $user_id > 0) {
        $t = hw_table_name('hw_prompt_submissions');
        $points = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COALESCE(SUM(points_earned),0) FROM %i WHERE user_id = %d',
            $t,
            $user_id
        ));
    }
    return [
        'streak_current' => (int) get_user_meta($user_id, 'hw_prompt_streak_current', true),
        'streak_longest' => (int) get_user_meta($user_id, 'hw_prompt_streak_longest', true),
        'prompts_published' => hw_arena_count_published_for_user($user_id),
        'votes_received' => hw_arena_count_votes_received($user_id),
        'points_hint' => $points,
    ];
}

/**
 * Ensure a canonical community discussion topic for a published Weekly Prompt entry.
 * Scope: prompt_entry / submission id — reuses community replies/votes/reactions.
 *
 * @return int Topic ID, or 0 on failure.
 */
function hw_arena_ensure_entry_discussion_topic($submission_id) {
    global $wpdb;
    $submission_id = (int) $submission_id;
    if ($submission_id <= 0 || !function_exists('hw_community_table')) {
        return 0;
    }
    $sub = hw_arena_get_submission($submission_id);
    if (!$sub || (string) ($sub['status'] ?? '') !== 'published') {
        return 0;
    }
    $topics_t = hw_community_table('hw_community_topics');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) !== $topics_t) {
        return 0;
    }
    $existing_id = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM %i
         WHERE scope_type = 'prompt_entry' AND scope_id = %d AND status <> 'hidden'
         ORDER BY id ASC LIMIT 1",
        $topics_t,
        $submission_id
    ));
    if ($existing_id > 0) {
        return $existing_id;
    }
    $title = trim((string) ($sub['title'] ?? ''));
    if ($title === '') {
        $title = __('Weekly Prompt response', 'default');
    }
    $title = mb_substr($title, 0, 120);
    $author_id = (int) ($sub['user_id'] ?? 0);
    $now = current_time('mysql');
    $ok = $wpdb->insert(
        $topics_t,
        [
            'scope_type' => 'prompt_entry',
            'scope_id' => $submission_id,
            'title' => $title,
            'body' => __('Discussion for this Weekly Prompt response.', 'default'),
            'author_user_id' => $author_id > 0 ? $author_id : get_current_user_id(),
            'reply_count' => 0,
            'up_count' => 0,
            'down_count' => 0,
            'score' => 0,
            'status' => 'visible',
            'tag' => 'discussion',
            'topic_kind' => 'entry',
            'last_activity_at' => $now,
            'created_at' => $now,
        ],
        ['%s', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s']
    );
    if (!$ok) {
        $ok = $wpdb->insert(
            $topics_t,
            [
                'scope_type' => 'prompt_entry',
                'scope_id' => $submission_id,
                'title' => $title,
                'body' => __('Discussion for this Weekly Prompt response.', 'default'),
                'author_user_id' => $author_id > 0 ? $author_id : get_current_user_id(),
                'reply_count' => 0,
                'up_count' => 0,
                'down_count' => 0,
                'score' => 0,
                'status' => 'visible',
                'tag' => 'discussion',
                'last_activity_at' => $now,
                'created_at' => $now,
            ],
            ['%s', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s']
        );
    }
    return $ok ? (int) $wpdb->insert_id : 0;
}

add_action('hw_arena_submission_published', static function ($prompt_id, $submission_id, $user_id) {
    unset($prompt_id, $user_id);
    if (function_exists('hw_arena_ensure_entry_discussion_topic')) {
        hw_arena_ensure_entry_discussion_topic((int) $submission_id);
    }
}, 20, 3);
