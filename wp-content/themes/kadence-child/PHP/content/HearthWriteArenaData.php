<?php
/**
 * Weekly Prompt — queries, sanitize, votes, leaderboard.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @return array{status:string,starts_at:string,ends_at:string,theme:string,voting_enabled:int,leaderboard_enabled:int,points_enabled:int,submission_count:int,vote_total:int}
 */
function hw_arena_get_prompt_meta($prompt_id) {
    $prompt_id = (int) $prompt_id;
    return [
        'status' => (string) get_post_meta($prompt_id, 'hw_prompt_status', true) ?: 'draft',
        'starts_at' => (string) get_post_meta($prompt_id, 'hw_prompt_starts_at', true),
        'ends_at' => (string) get_post_meta($prompt_id, 'hw_prompt_ends_at', true),
        'theme' => (string) get_post_meta($prompt_id, 'hw_prompt_theme', true),
        'voting_enabled' => ((string) get_post_meta($prompt_id, 'hw_prompt_voting_enabled', true) === '0') ? 0 : 1,
        'leaderboard_enabled' => ((string) get_post_meta($prompt_id, 'hw_prompt_leaderboard_enabled', true) === '0') ? 0 : 1,
        'points_enabled' => ((string) get_post_meta($prompt_id, 'hw_prompt_points_enabled', true) === '0') ? 0 : 1,
        'submission_count' => (int) get_post_meta($prompt_id, 'hw_prompt_submission_count', true),
        'vote_total' => (int) get_post_meta($prompt_id, 'hw_prompt_vote_total', true),
    ];
}

function hw_arena_week_key_for_prompt($prompt_id) {
    $starts = (string) get_post_meta((int) $prompt_id, 'hw_prompt_starts_at', true);
    $ts = $starts !== '' ? strtotime($starts) : false;
    if (!$ts) {
        $ts = current_time('timestamp');
    }
    return gmdate('o-\WW', $ts);
}

/**
 * @return WP_Post|null
 */
function hw_arena_get_active_prompt() {
    $ids = get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'meta_key' => 'hw_prompt_status',
        'meta_value' => 'active',
        'orderby' => 'date',
        'order' => 'DESC',
    ]);
    return !empty($ids[0]) ? $ids[0] : null;
}

/**
 * True when user opted out of public leaderboards via hw_leaderboard_opt_out === '1'.
 */
function hw_arena_user_opted_out_of_leaderboard($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return false;
    }
    return (string) get_user_meta($user_id, 'hw_leaderboard_opt_out', true) === '1';
}

function hw_arena_word_count($text) {
    $raw = function_exists('hw_arena_strip_inline_markup') ? hw_arena_strip_inline_markup((string) $text) : (string) $text;
    $text = trim(wp_strip_all_tags($raw));
    if ($text === '') {
        return 0;
    }
    return str_word_count($text);
}

/**
 * First sentence (or short lead) for correspondence-style cards.
 */
function hw_arena_opening_line($content, $max_chars = 220) {
    $raw = function_exists('hw_arena_strip_inline_markup') ? hw_arena_strip_inline_markup((string) $content) : (string) $content;
    $plain = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($raw)));
    if ($plain === '') {
        return '';
    }
    $line = $plain;
    if (preg_match('/^(.{12,}?[.!?])(?:\s|$)/u', $plain, $m)) {
        $line = $m[1];
    } else {
        $line = wp_trim_words($plain, 32, '…');
    }
    $max_chars = max(40, (int) $max_chars);
    if (function_exists('mb_strlen') && mb_strlen($line) > $max_chars) {
        $cut = mb_substr($line, 0, $max_chars - 1);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > 40) {
            $cut = mb_substr($cut, 0, $space);
        }
        $line = rtrim($cut, " \t,;:") . '…';
    } elseif (strlen($line) > $max_chars) {
        $cut = substr($line, 0, $max_chars - 1);
        $space = strrpos($cut, ' ');
        if ($space !== false && $space > 40) {
            $cut = substr($cut, 0, $space);
        }
        $line = rtrim($cut, " \t,;:") . '…';
    }
    return $line;
}

function hw_arena_sanitize_title($title) {
    $cfg = hw_arena_config();
    $title = sanitize_text_field((string) $title);
    $max = max(20, (int) ($cfg['max_title'] ?? 120));
    if (function_exists('mb_substr')) {
        return mb_substr($title, 0, $max);
    }
    return substr($title, 0, $max);
}

function hw_arena_sanitize_content($content) {
    return wp_kses_post((string) $content);
}

/**
 * @return array<string,mixed>|null
 */
function hw_arena_get_submission($id) {
    global $wpdb;
    if (!function_exists('hw_table_name')) {
        return null;
    }
    $t = hw_table_name('hw_prompt_submissions');
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', $t, (int) $id), ARRAY_A);
    return is_array($row) ? $row : null;
}

/**
 * @return array<string,mixed>|null
 */
function hw_arena_get_user_submission($prompt_id, $user_id) {
    global $wpdb;
    if (!function_exists('hw_table_name')) {
        return null;
    }
    $t = hw_table_name('hw_prompt_submissions');
    $row = $wpdb->get_row($wpdb->prepare(
        'SELECT * FROM %i WHERE prompt_id = %d AND user_id = %d ORDER BY id DESC LIMIT 1',
        $t,
        (int) $prompt_id,
        (int) $user_id
    ), ARRAY_A);
    return is_array($row) ? $row : null;
}

/**
 * @param array<string,mixed> $extra Optional: linked_story_id, content_warnings
 * @return int|false
 */
function hw_arena_save_submission($prompt_id, $user_id, $title, $content, $status = 'draft', $submission_id = 0, array $extra = []) {
    global $wpdb;
    if (!function_exists('hw_table_name')) {
        return false;
    }
    if (function_exists('hw_arena_ensure_submission_columns')) {
        hw_arena_ensure_submission_columns();
    }
    $prompt_id = (int) $prompt_id;
    $user_id = (int) $user_id;
    $title = hw_arena_sanitize_title($title);
    $content = hw_arena_sanitize_content($content);
    $words = hw_arena_word_count($content);
    $status = sanitize_key((string) $status);
    if (!in_array($status, ['draft', 'submitted', 'published', 'hidden'], true)) {
        $status = 'draft';
    }
    $has_linked = array_key_exists('linked_story_id', $extra);
    $linked_story_id = $has_linked
        ? (function_exists('hw_arena_validate_linked_story_id') ? hw_arena_validate_linked_story_id((int) $extra['linked_story_id'], $user_id) : max(0, (int) $extra['linked_story_id']))
        : null;
    $has_warnings = array_key_exists('content_warnings', $extra);
    $warnings_csv = $has_warnings ? implode(',', hw_arena_sanitize_content_warnings($extra['content_warnings'])) : null;
    $now = current_time('mysql');
    $t = hw_table_name('hw_prompt_submissions');

    if ($submission_id > 0) {
        $existing = hw_arena_get_submission($submission_id);
        if (!$existing || (int) $existing['user_id'] !== $user_id || (int) $existing['prompt_id'] !== $prompt_id) {
            return false;
        }
        if (in_array((string) $existing['status'], ['hidden', 'published'], true)) {
            return false;
        }
        $data = [
            'title' => $title,
            'content' => $content,
            'word_count' => $words,
            'updated_at' => $now,
        ];
        $formats = ['%s', '%s', '%d', '%s'];
        if ($linked_story_id !== null) {
            $data['linked_story_id'] = $linked_story_id;
            $formats[] = '%d';
        }
        if ($warnings_csv !== null) {
            $data['content_warnings'] = $warnings_csv;
            $formats[] = '%s';
        }
        if ($status === 'published' || $status === 'submitted') {
            $data['status'] = 'published';
            $formats[] = '%s';
            $data['submitted_at'] = $now;
            $formats[] = '%s';
        } elseif ($status === 'draft' && in_array((string) $existing['status'], ['draft', 'withdrawn'], true)) {
            $data['status'] = 'draft';
            $formats[] = '%s';
        }
        $ok = $wpdb->update($t, $data, ['id' => $submission_id], $formats, ['%d']);
        if ($ok === false) {
            return false;
        }
        if (($status === 'published' || $status === 'submitted') && (string) $existing['status'] !== 'published') {
            hw_arena_recount_prompt_submissions($prompt_id);
            delete_transient('hw_arena_lb_' . $prompt_id);
            delete_transient('hw_arena_lb_alltime');
            if (function_exists('hw_arena_ensure_entry_discussion_topic')) {
                hw_arena_ensure_entry_discussion_topic($submission_id);
            }
        }
        return $submission_id;
    }

    // One row per user per prompt — update existing draft/withdrawn row if present.
    $existing = hw_arena_get_user_submission($prompt_id, $user_id);
    if ($existing) {
        return hw_arena_save_submission($prompt_id, $user_id, $title, $content, $status, (int) $existing['id'], $extra);
    }

    $insert = [
        'prompt_id' => $prompt_id,
        'user_id' => $user_id,
        'title' => $title,
        'content' => $content,
        'status' => ($status === 'submitted') ? 'published' : $status,
        'vote_count' => 0,
        'points_earned' => 0,
        'featured' => 0,
        'word_count' => $words,
        'linked_story_id' => (int) ($linked_story_id ?? 0),
        'content_warnings' => (string) ($warnings_csv ?? ''),
        'created_at' => $now,
        'updated_at' => $now,
    ];
    $formats = ['%d', '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s'];
    if ($insert['status'] === 'published') {
        $insert['submitted_at'] = $now;
        $formats[] = '%s';
    }
    $ok = $wpdb->insert($t, $insert, $formats);
    if (!$ok) {
        return false;
    }
    $id = (int) $wpdb->insert_id;
    if ($insert['status'] === 'published') {
        hw_arena_recount_prompt_submissions($prompt_id);
        delete_transient('hw_arena_lb_' . $prompt_id);
        delete_transient('hw_arena_lb_alltime');
        if (function_exists('hw_arena_ensure_entry_discussion_topic')) {
            hw_arena_ensure_entry_discussion_topic($id);
        }
    }
    return $id;
}

function hw_arena_recount_prompt_submissions($prompt_id) {
    global $wpdb;
    $prompt_id = (int) $prompt_id;
    $t = hw_table_name('hw_prompt_submissions');
    $count = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE prompt_id = %d AND status = 'published'",
        $t,
        $prompt_id
    ));
    update_post_meta($prompt_id, 'hw_prompt_submission_count', $count);
    if (function_exists('hw_arena_bust_home_card_cache')) {
        hw_arena_bust_home_card_cache();
    } else {
        delete_transient('hw_arena_home_card_v5');
        delete_transient('hw_arena_home_card');
    }
    return $count;
}

function hw_arena_recount_submission_votes($submission_id) {
    global $wpdb;
    $submission_id = (int) $submission_id;
    $votes = hw_table_name('hw_prompt_votes');
    $subs = hw_table_name('hw_prompt_submissions');
    $count = (int) $wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM %i WHERE submission_id = %d',
        $votes,
        $submission_id
    ));
    $wpdb->update($subs, ['vote_count' => $count], ['id' => $submission_id], ['%d'], ['%d']);
    $prompt_id = (int) $wpdb->get_var($wpdb->prepare('SELECT prompt_id FROM %i WHERE id = %d', $subs, $submission_id));
    if ($prompt_id > 0) {
        $total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(vote_count),0) FROM %i WHERE prompt_id = %d AND status = 'published'",
            $subs,
            $prompt_id
        ));
        update_post_meta($prompt_id, 'hw_prompt_vote_total', $total);
        delete_transient('hw_arena_lb_' . $prompt_id);
        delete_transient('hw_arena_lb_alltime');
        if (function_exists('hw_arena_bust_home_card_cache')) {
            hw_arena_bust_home_card_cache();
        } else {
            delete_transient('hw_arena_home_card_v5');
            delete_transient('hw_arena_home_card');
        }
    }
    return $count;
}

/**
 * Toggle vote (logged-in only). Returns ['active'=>bool,'vote_count'=>int]|WP_Error
 */
function hw_arena_toggle_vote($submission_id, $user_id) {
    global $wpdb;
    $submission_id = (int) $submission_id;
    $user_id = (int) $user_id;
    $sub = hw_arena_get_submission($submission_id);
    if (!$sub || (string) $sub['status'] !== 'published') {
        return new WP_Error('invalid', 'Submission not found.');
    }
    if ((int) $sub['user_id'] === $user_id) {
        return new WP_Error('self', 'You cannot vote for your own entry.');
    }
    $prompt_id = (int) $sub['prompt_id'];
    $meta = hw_arena_get_prompt_meta($prompt_id);
    $cfg = hw_arena_config();
    if (empty($meta['voting_enabled'])) {
        return new WP_Error('closed', 'Voting is disabled for this prompt.');
    }
    if (!empty($cfg['vote_while_active_only']) && $meta['status'] !== 'active') {
        return new WP_Error('closed', 'Voting is only open while the prompt is active.');
    }
    if (!empty($cfg['require_published_to_vote'])) {
        $mine = hw_arena_get_user_submission($prompt_id, $user_id);
        if (!$mine || (string) ($mine['status'] ?? '') !== 'published') {
            return new WP_Error('need_submit', 'Publish your own response before voting.');
        }
    }

    $votes = hw_table_name('hw_prompt_votes');
    $existing = $wpdb->get_var($wpdb->prepare(
        'SELECT id FROM %i WHERE submission_id = %d AND user_id = %d LIMIT 1',
        $votes,
        $submission_id,
        $user_id
    ));
    $budget = max(0, (int) ($cfg['votes_per_user_per_prompt'] ?? 5));
    if ($existing) {
        $wpdb->delete($votes, ['id' => (int) $existing], ['%d']);
        $count = hw_arena_recount_submission_votes($submission_id);
        do_action('hw_arena_vote_toggled', $submission_id, $user_id, false);
        $used = hw_arena_user_vote_count_for_prompt($prompt_id, $user_id);
        return [
            'active' => false,
            'vote_count' => $count,
            'submission_id' => $submission_id,
            'votes_used' => $used,
            'votes_budget' => $budget,
        ];
    }
    if ($budget > 0) {
        $used = hw_arena_user_vote_count_for_prompt($prompt_id, $user_id);
        if ($used >= $budget) {
            return new WP_Error(
                'budget',
                sprintf('You can cast at most %d votes this week. Remove a vote to choose another entry.', $budget)
            );
        }
    }
    $wpdb->insert(
        $votes,
        [
            'submission_id' => $submission_id,
            'prompt_id' => $prompt_id,
            'user_id' => $user_id,
            'vote_value' => 1,
            'created_at' => current_time('mysql'),
        ],
        ['%d', '%d', '%d', '%d', '%s']
    );
    $count = hw_arena_recount_submission_votes($submission_id);
    if (function_exists('hw_arena_progress_on_vote')) {
        hw_arena_progress_on_vote($prompt_id, $submission_id, $user_id, (int) $sub['user_id']);
    }
    do_action('hw_arena_vote_toggled', $submission_id, $user_id, true);
    $used_after = hw_arena_user_vote_count_for_prompt($prompt_id, $user_id);
    return [
        'active' => true,
        'vote_count' => $count,
        'submission_id' => $submission_id,
        'votes_used' => $used_after,
        'votes_budget' => $budget,
    ];
}

/**
 * @param bool $include_opted_out Pass true only for internal non-public calculations.
 * @return list<array<string,mixed>>
 */
function hw_arena_build_leaderboard($prompt_id, $limit = 25, $include_opted_out = false) {
    global $wpdb;
    $prompt_id = (int) $prompt_id;
    $limit = max(1, min(100, (int) $limit));
    $fetch_limit = $include_opted_out ? $limit : min(250, $limit + 50);
    $t = hw_table_name('hw_prompt_submissions');
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT id, user_id, title, vote_count, points_earned, featured, word_count, submitted_at
         FROM %i
         WHERE prompt_id = %d AND status = 'published'
         ORDER BY vote_count DESC, submitted_at ASC, id ASC
         LIMIT %d",
        $t,
        $prompt_id,
        $fetch_limit
    ), ARRAY_A);
    $out = [];
    $rank = 0;
    foreach ((array) $rows as $row) {
        $uid = (int) $row['user_id'];
        if (!$include_opted_out && hw_arena_user_opted_out_of_leaderboard($uid)) {
            continue;
        }
        $rank++;
        $user = get_userdata($uid);
        $out[] = [
            'rank' => $rank,
            'submission_id' => (int) $row['id'],
            'user_id' => $uid,
            'display_name' => $user ? $user->display_name : __('Writer', 'default'),
            'title' => (string) $row['title'],
            'vote_count' => (int) $row['vote_count'],
            'points_earned' => (int) $row['points_earned'],
            'featured' => (int) $row['featured'],
            'word_count' => (int) $row['word_count'],
        ];
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}

/**
 * All-time writers by total votes received on published entries (honors hw_leaderboard_opt_out).
 *
 * @return list<array{rank:int,user_id:int,display_name:string,vote_count:int,responses:int,profile_url:string}>
 */
function hw_arena_build_alltime_leaderboard($limit = 25) {
    global $wpdb;
    $limit = max(1, min(100, (int) $limit));
    if (!function_exists('hw_table_name')) {
        return [];
    }
    $fetch_limit = min(250, $limit + 50);
    $t = hw_table_name('hw_prompt_submissions');
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT user_id,
                SUM(vote_count) AS vote_total,
                COUNT(*) AS response_count
         FROM %i
         WHERE status = 'published' AND user_id > 0
         GROUP BY user_id
         ORDER BY vote_total DESC, response_count DESC, user_id ASC
         LIMIT %d",
        $t,
        $fetch_limit
    ), ARRAY_A);
    $out = [];
    $rank = 0;
    foreach ((array) $rows as $row) {
        $uid = (int) ($row['user_id'] ?? 0);
        if ($uid <= 0 || hw_arena_user_opted_out_of_leaderboard($uid)) {
            continue;
        }
        $rank++;
        $user = get_userdata($uid);
        $profile_url = function_exists('hw_profile_url_for_user')
            ? hw_profile_url_for_user($uid)
            : '';
        $out[] = [
            'rank' => $rank,
            'user_id' => $uid,
            'display_name' => $user ? $user->display_name : __('Writer', 'default'),
            'vote_count' => (int) ($row['vote_total'] ?? 0),
            'responses' => (int) ($row['response_count'] ?? 0),
            'profile_url' => (string) $profile_url,
        ];
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}

/**
 * @return list<array<string,mixed>>
 */
function hw_arena_list_submissions($prompt_id, $args = []) {
    global $wpdb;
    $prompt_id = (int) $prompt_id;
    $page = max(1, (int) ($args['page'] ?? 1));
    $per = max(1, min(40, (int) ($args['per_page'] ?? 12)));
    $offset = ($page - 1) * $per;
    $order = sanitize_key((string) ($args['order'] ?? 'votes'));
    $t = hw_table_name('hw_prompt_submissions');
    if ($order === 'recent') {
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE prompt_id = %d AND status = 'published' ORDER BY submitted_at DESC, id DESC LIMIT %d OFFSET %d",
                $t,
                $prompt_id,
                $per,
                $offset
            ),
            ARRAY_A
        );
    } elseif ($order === 'fair') {
        $seed = isset($args['fair_seed'])
            ? (int) $args['fair_seed']
            : hw_arena_fair_shuffle_seed($prompt_id, get_current_user_id());
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE prompt_id = %d AND status = 'published' ORDER BY vote_count ASC, CRC32(CONCAT(%d, ':', id)) ASC, id ASC LIMIT %d OFFSET %d",
                $t,
                $prompt_id,
                $seed,
                $per,
                $offset
            ),
            ARRAY_A
        );
    } else {
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE prompt_id = %d AND status = 'published' ORDER BY vote_count DESC, submitted_at ASC, id ASC LIMIT %d OFFSET %d",
                $t,
                $prompt_id,
                $per,
                $offset
            ),
            ARRAY_A
        );
    }
    return is_array($rows) ? $rows : [];
}

/**
 * List featured submissions for a prompt (for archive week highlights).
 *
 * @return list<array<string,mixed>>
 */
function hw_arena_list_featured_submissions($prompt_id, $limit = 12) {
    global $wpdb;
    $prompt_id = (int) $prompt_id;
    $limit = max(1, min(24, (int) $limit));
    if ($prompt_id <= 0 || !function_exists('hw_table_name')) {
        return [];
    }
    $t = hw_table_name('hw_prompt_submissions');
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM %i WHERE prompt_id = %d AND status = 'published' AND featured = 1 ORDER BY vote_count DESC, id ASC LIMIT %d",
            $t,
            $prompt_id,
            $limit
        ),
        ARRAY_A
    );
    return is_array($rows) ? $rows : [];
}

/**
 * Hydrate live comment_count on submission rows in 1 batched query (zero N+1).
 *
 * @param list<array<string,mixed>> $submissions
 * @return list<array<string,mixed>>
 */
function hw_arena_hydrate_comment_counts(array $submissions) {
    if (!$submissions) {
        return [];
    }
    $ids = [];
    foreach ($submissions as $row) {
        $sid = (int) ($row['id'] ?? 0);
        if ($sid > 0) {
            $ids[$sid] = $sid;
        }
    }
    $counts = [];
    global $wpdb;
    if ($ids && isset($wpdb) && is_object($wpdb) && function_exists('hw_community_table')) {
        $topics_t = hw_community_table('hw_community_topics');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) === $topics_t) {
            $id_list = array_values($ids);
            $placeholders = implode(',', array_fill(0, count($id_list), '%d'));
            $params = array_merge([$topics_t], $id_list);
            $sql = "SELECT scope_id, COALESCE(SUM(reply_count), 0) AS c FROM %i WHERE scope_type = 'prompt_entry' AND status <> 'hidden' AND scope_id IN ({$placeholders}) GROUP BY scope_id";
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
            foreach ((array) $rows as $r) {
                $counts[(int) ($r['scope_id'] ?? 0)] = max(0, (int) ($r['c'] ?? 0));
            }
        }
    }
    foreach ($submissions as $idx => $row) {
        $sid = (int) ($row['id'] ?? 0);
        $submissions[$idx]['comment_count'] = (int) ($counts[$sid] ?? ($row['comment_count'] ?? 0));
    }
    return $submissions;
}

/**
 * Count published submissions for a prompt (pagination).
 */
function hw_arena_count_submissions($prompt_id) {
    global $wpdb;
    $prompt_id = (int) $prompt_id;
    if ($prompt_id <= 0 || !function_exists('hw_table_name')) {
        return 0;
    }
    $t = hw_table_name('hw_prompt_submissions');
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM %i WHERE prompt_id = %d AND status = 'published'",
        $t,
        $prompt_id
    ));
}

function hw_arena_user_voted($submission_id, $user_id) {
    global $wpdb;
    if ($user_id <= 0) {
        return false;
    }
    $votes = hw_table_name('hw_prompt_votes');
    return (int) $wpdb->get_var($wpdb->prepare(
        'SELECT id FROM %i WHERE submission_id = %d AND user_id = %d LIMIT 1',
        $votes,
        (int) $submission_id,
        (int) $user_id
    )) > 0;
}

/**
 * How many applause votes this user has cast on a prompt.
 */
function hw_arena_user_vote_count_for_prompt($prompt_id, $user_id) {
    global $wpdb;
    $prompt_id = (int) $prompt_id;
    $user_id = (int) $user_id;
    if ($prompt_id <= 0 || $user_id <= 0 || !function_exists('hw_table_name')) {
        return 0;
    }
    $votes = hw_table_name('hw_prompt_votes');
    return (int) $wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM %i WHERE prompt_id = %d AND user_id = %d',
        $votes,
        $prompt_id,
        $user_id
    ));
}

/**
 * Homepage card payload (transient-cached).
 *
 * @return array<string,mixed>
 */
/**
 * Plain-text body for the Home prompt card: the prompt post's excerpt, else its content.
 * Tags and shortcodes stripped, whitespace collapsed; the card clamps it to 4 lines.
 */
function hw_arena_card_body($post) {
    if (!$post instanceof WP_Post) {
        return '';
    }
    $raw = trim((string) $post->post_excerpt) !== '' ? (string) $post->post_excerpt : (string) $post->post_content;
    $text = wp_strip_all_tags(strip_shortcodes($raw), true);
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    return $text !== '' ? wp_trim_words($text, 60, '…') : '';
}

function hw_arena_get_homepage_card() {
    $cfg = hw_arena_config();
    $ttl = max(60, (int) ($cfg['homepage_card_ttl'] ?? 180));
    $cached = get_transient('hw_arena_home_card_v5');
    if (is_array($cached)) {
        return $cached;
    }
    $past_url = add_query_arg(['hw_arena_view' => 'leaderboard', 'hw_arena_lb' => 'alltime'], hw_arena_url());
    $prompt = hw_arena_get_active_prompt();
    if (!$prompt) {
        $past = function_exists('hw_arena_list_archive_prompts') ? hw_arena_list_archive_prompts(1) : [];
        $recent = (!empty($past) && isset($past[0]) && $past[0] instanceof WP_Post) ? $past[0] : null;
        $meta = $recent ? hw_arena_get_prompt_meta((int) $recent->ID) : [];
        $card = [
            'has_active' => false,
            'title' => $recent ? get_the_title($recent) : __('Weekly Prompt', 'default'),
            'excerpt' => $recent ? hw_arena_card_body($recent) : '',
            'theme' => (string) ($meta['theme'] ?? ''),
            'participants' => (int) ($meta['submission_count'] ?? 0),
            'url' => hw_arena_url(),
            'past_url' => $past_url,
            'ends_at' => (string) ($meta['ends_at'] ?? ''),
            'time_remaining' => $recent ? __('Past prompt', 'default') : '',
            'prompt_id' => $recent ? (int) $recent->ID : 0,
            'prompt_url' => $recent ? hw_arena_prompt_archive_url((int) $recent->ID) : '',
        ];
        set_transient('hw_arena_home_card_v5', $card, $ttl);
        return $card;
    }
    $meta = hw_arena_get_prompt_meta((int) $prompt->ID);
    $ends_ts = $meta['ends_at'] !== '' ? strtotime($meta['ends_at']) : false;
    $remain = '';
    if ($ends_ts) {
        $diff = $ends_ts - current_time('timestamp');
        if ($diff > DAY_IN_SECONDS) {
            $remain = sprintf(_n('%d day left', '%d days left', (int) floor($diff / DAY_IN_SECONDS), 'default'), (int) floor($diff / DAY_IN_SECONDS));
        } elseif ($diff > HOUR_IN_SECONDS) {
            $remain = sprintf(_n('%d hour left', '%d hours left', (int) floor($diff / HOUR_IN_SECONDS), 'default'), (int) floor($diff / HOUR_IN_SECONDS));
        } elseif ($diff > 0) {
            $remain = __('Closing soon', 'default');
        } else {
            $remain = __('Closing…', 'default');
        }
    }
    $card = [
        'has_active' => true,
        'prompt_id' => (int) $prompt->ID,
        'title' => get_the_title($prompt),
        'excerpt' => hw_arena_card_body($prompt),
        'theme' => $meta['theme'],
        'participants' => (int) $meta['submission_count'],
        'url' => hw_arena_url(),
        'past_url' => $past_url,
        'ends_at' => $meta['ends_at'],
        'time_remaining' => $remain,
    ];
    set_transient('hw_arena_home_card_v5', $card, $ttl);
    return $card;
}

/**
 * @param int $limit
 * @param int $page  1-indexed archive page.
 * @return list<WP_Post>
 */
function hw_arena_list_archive_prompts($limit = 12, $page = 1) {
    return get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => max(1, min(50, (int) $limit)),
        'paged' => max(1, (int) $page),
        'meta_query' => [
            [
                'key' => 'hw_prompt_status',
                'value' => ['closed', 'archived'],
                'compare' => 'IN',
            ],
        ],
        'orderby' => 'meta_value',
        'meta_key' => 'hw_prompt_ends_at',
        'order' => 'DESC',
    ]);
}

/**
 * Total closed/archived prompt weeks for Archive pagination.
 */
function hw_arena_count_archive_prompts() {
    $q = new WP_Query([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => false,
        'meta_query' => [
            [
                'key' => 'hw_prompt_status',
                'value' => ['closed', 'archived'],
                'compare' => 'IN',
            ],
        ],
    ]);
    return max(0, (int) $q->found_posts);
}

function hw_arena_set_featured($submission_id, $featured = true) {
    global $wpdb;
    $t = hw_table_name('hw_prompt_submissions');
    return false !== $wpdb->update(
        $t,
        ['featured' => $featured ? 1 : 0],
        ['id' => (int) $submission_id],
        ['%d'],
        ['%d']
    );
}

function hw_arena_hide_submission($submission_id) {
    global $wpdb;
    $sub = hw_arena_get_submission($submission_id);
    if (!$sub) {
        return false;
    }
    $t = hw_table_name('hw_prompt_submissions');
    $wpdb->update($t, ['status' => 'hidden', 'updated_at' => current_time('mysql')], ['id' => (int) $submission_id], ['%s', '%s'], ['%d']);
    hw_arena_recount_prompt_submissions((int) $sub['prompt_id']);
    delete_transient('hw_arena_lb_' . (int) $sub['prompt_id']);
    delete_transient('hw_arena_lb_alltime');
    return true;
}

/**
 * Restore a hidden submission to published (admin).
 */
function hw_arena_unhide_submission($submission_id) {
    global $wpdb;
    $sub = hw_arena_get_submission($submission_id);
    if (!$sub || (string) ($sub['status'] ?? '') !== 'hidden') {
        return false;
    }
    $t = hw_table_name('hw_prompt_submissions');
    $wpdb->update(
        $t,
        ['status' => 'published', 'updated_at' => current_time('mysql')],
        ['id' => (int) $submission_id],
        ['%s', '%s'],
        ['%d']
    );
    hw_arena_recount_prompt_submissions((int) $sub['prompt_id']);
    delete_transient('hw_arena_lb_' . (int) $sub['prompt_id']);
    delete_transient('hw_arena_lb_alltime');
    return true;
}

/**
 * Light spam / abuse gates before publish. Returns WP_Error or true.
 */
function hw_arena_validate_submission_content($title, $content, $user_id = 0) {
    $title = trim((string) $title);
    $plain = trim(wp_strip_all_tags((string) $content));
    if ($title === '' || $plain === '') {
        return new WP_Error('empty', 'Title and response are required.');
    }
    $urls = preg_match_all('#https?://#i', $plain . ' ' . $title);
    if ($urls > 3) {
        return new WP_Error('links', 'Too many links for a Weekly Prompt response.');
    }
    // Near-duplicate of another published entry this week (same user already blocked by UNIQUE).
    global $wpdb;
    if (function_exists('hw_table_name') && function_exists('hw_arena_get_active_prompt')) {
        $prompt = hw_arena_get_active_prompt();
        if ($prompt) {
            $t = hw_table_name('hw_prompt_submissions');
            $hash = md5(strtolower(preg_replace('/\s+/', ' ', $plain)));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, user_id, content FROM %i
                 WHERE prompt_id = %d AND status = 'published' AND user_id <> %d
                 ORDER BY id DESC LIMIT 40",
                $t,
                (int) $prompt->ID,
                (int) $user_id
            ), ARRAY_A);
            foreach ((array) $rows as $row) {
                $other = md5(strtolower(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) ($row['content'] ?? '')))));
                if ($other === $hash) {
                    return new WP_Error('duplicate', 'This response looks identical to another published entry.');
                }
            }
        }
    }
    return true;
}

/**
 * @return int|false report id
 */
function hw_arena_report_submission($submission_id, $reporter_id, $reason = '') {
    global $wpdb;
    $submission_id = (int) $submission_id;
    $reporter_id = (int) $reporter_id;
    $sub = hw_arena_get_submission($submission_id);
    if (!$sub || (string) ($sub['status'] ?? '') !== 'published' || $reporter_id <= 0) {
        return false;
    }
    if ((int) ($sub['user_id'] ?? 0) === $reporter_id) {
        return false;
    }
    if (!function_exists('hw_table_name')) {
        return false;
    }
    $t = hw_table_name('hw_prompt_reports');
    $existing = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM %i
         WHERE submission_id = %d AND reporter_user_id = %d AND status = 'open' LIMIT 1",
        $t,
        $submission_id,
        $reporter_id
    ));
    if ($existing > 0) {
        return $existing;
    }
    $reason = sanitize_text_field((string) $reason);
    if (strlen($reason) > 255) {
        $reason = substr($reason, 0, 255);
    }
    if ($reason === '') {
        $reason = 'unspecified';
    }
    $ok = $wpdb->insert(
        $t,
        [
            'submission_id' => $submission_id,
            'prompt_id' => (int) $sub['prompt_id'],
            'reporter_user_id' => $reporter_id,
            'reason' => $reason,
            'status' => 'open',
            'created_at' => current_time('mysql'),
        ],
        ['%d', '%d', '%d', '%s', '%s', '%s']
    );
    $report_id = $ok ? (int) $wpdb->insert_id : 0;
    if ($report_id > 0 && function_exists('hw_moderation_report_create')) {
        $prompt_post = function_exists('get_post') ? get_post((int) $sub['prompt_id']) : null;
        hw_moderation_report_create(
            $reporter_id,
            'prompt_submission',
            'prompt_submission:' . $submission_id,
            $reason,
            [
                'title' => (string) ($sub['title'] ?? ''),
                'excerpt' => hw_arena_opening_line((string) ($sub['content'] ?? ''), 200),
                'url' => function_exists('hw_arena_entry_url') ? hw_arena_entry_url($submission_id) : '',
                'prompt_title' => ($prompt_post && isset($prompt_post->ID)) ? (string) get_the_title($prompt_post) : '',
            ],
            [
                'subject_user_id' => (int) ($sub['user_id'] ?? 0),
                'submission_id' => $submission_id,
                'prompt_id' => (int) ($sub['prompt_id'] ?? 0),
                'arena_report_id' => $report_id,
            ]
        );
    }
    return $report_id > 0 ? $report_id : false;
}
