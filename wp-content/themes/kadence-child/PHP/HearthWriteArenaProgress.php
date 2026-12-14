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

function hw_arena_grant_reader_xp($user_id, $amount, $reason, $ref) {
    if (!function_exists('hw_progression_grant_xp')) {
        return ['granted' => 0];
    }
    return hw_progression_grant_xp((int) $user_id, 'reader', (int) $amount, (string) $reason, (string) $ref);
}

function hw_arena_notify($user_id, $type, array $payload = []) {
    if (!function_exists('hw_notifications_insert')) {
        return;
    }
    $rk = 'user_' . (int) $user_id;
    hw_notifications_insert($rk, sanitize_key($type), 0, 0, $payload);
}

/**
 * In-app notify when a prompt goes live.
 * Audience: prior Weekly Prompt publishers + community-digest opt-ins + hw_arena_prompt_alerts=1.
 * Caps fanout; skips if already notified for this prompt_id.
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

    $prompt = get_post($prompt_id);
    $title = ($prompt instanceof WP_Post) ? get_the_title($prompt) : __('This week’s prompt', 'default');
    $url = function_exists('hw_arena_url') ? hw_arena_url() : home_url('/writing-arena/');
    $payload = [
        'title' => sprintf(__('New Weekly Prompt: %s', 'default'), $title),
        'url' => $url,
        'prompt_id' => $prompt_id,
    ];

    $ids = [];
    global $wpdb;
    if (function_exists('hw_table_name')) {
        $t = hw_table_name('hw_prompt_submissions');
        $prior = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT user_id FROM %i WHERE status = 'published' AND user_id > 0 LIMIT 400",
                $t
            )
        );
        if (is_array($prior)) {
            foreach ($prior as $uid) {
                $ids[(int) $uid] = true;
            }
        }
    }
    foreach (['hw_email_community_digest', 'hw_arena_prompt_alerts'] as $meta_key) {
        $blast_args = [
            'fields' => 'ID',
            'meta_key' => $meta_key,
            'meta_value' => '1',
            'number' => 200,
        ];
        if (function_exists('hw_account_member_user_query_args')) {
            $blast_args = hw_account_member_user_query_args($blast_args);
        }
        $users = get_users($blast_args);
        foreach ((array) $users as $uid) {
            $ids[(int) $uid] = true;
        }
    }

    $cap = 300;
    $n = 0;
    foreach (array_keys($ids) as $uid) {
        if ($uid <= 0) {
            continue;
        }
        if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only($uid)) {
            continue;
        }
        hw_arena_notify($uid, 'arena_prompt_live', $payload);
        $n++;
        if ($n >= $cap) {
            break;
        }
    }

    do_action('hw_arena_prompt_live_notify', $prompt_id, $n);
}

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
    $grant = hw_arena_grant_reader_xp($user_id, (int) $cfg['xp_submit'], 'arena_submit', $ref);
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
        hw_arena_grant_reader_xp($voter_id, (int) $cfg['xp_vote_cast'], 'arena_vote_cast', $vote_ref);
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
            $g = hw_arena_grant_reader_xp($author_id, (int) $cfg['xp_votes_received_batch'], 'arena_votes_received', $bref);
            $granted = (int) ($g['granted'] ?? 0);
            if ($granted > 0) {
                hw_arena_add_submission_points($submission_id, $granted);
            }
            hw_arena_notify($author_id, 'arena_vote_received', [
                'title' => __('Your Weekly Prompt entry received more votes', 'default'),
                'url' => hw_arena_url(),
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
                hw_arena_grant_reader_xp($user_id, (int) $cfg['xp_streak_bonus'], 'arena_streak', $ref);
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
            $g = hw_arena_grant_reader_xp($uid, $amount, 'arena_placement', $ref);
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
        hw_arena_notify($uid, 'arena_placement', [
            'title' => sprintf(__('Weekly Prompt placement: #%d', 'default'), $rank),
            'rank' => $rank,
            'label' => $label,
            'url' => hw_arena_url(),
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
