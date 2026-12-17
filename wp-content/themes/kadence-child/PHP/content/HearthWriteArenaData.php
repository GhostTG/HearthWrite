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
 * @param bool $ensure When true and nothing is active, auto-start the next
 *                     rotation week if the schedule queue is empty.
 * @return WP_Post|null
 */
function hw_arena_get_active_prompt($ensure = true) {
    $ids = get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'meta_key' => 'hw_prompt_status',
        'meta_value' => 'active',
        'orderby' => 'date',
        'order' => 'DESC',
    ]);
    if (!empty($ids[0])) {
        return $ids[0];
    }
    if (!$ensure || !function_exists('hw_arena_ensure_active_prompt')) {
        return null;
    }
    // Heal empty hub/home without waiting for the hourly cron when the queue is empty.
    if (hw_arena_ensure_active_prompt() <= 0) {
        return null;
    }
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

function hw_arena_word_count($text) {
    $text = trim(wp_strip_all_tags((string) $text));
    if ($text === '') {
        return 0;
    }
    return str_word_count($text);
}

/**
 * First sentence (or short lead) for correspondence-style cards.
 */
function hw_arena_opening_line($content, $max_chars = 220) {
    $plain = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $content)));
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
 * @return int|false
 */
function hw_arena_save_submission($prompt_id, $user_id, $title, $content, $status = 'draft', $submission_id = 0) {
    global $wpdb;
    if (!function_exists('hw_table_name')) {
        return false;
    }
    $cfg = hw_arena_config();
    $prompt_id = (int) $prompt_id;
    $user_id = (int) $user_id;
    $title = hw_arena_sanitize_title($title);
    $content = hw_arena_sanitize_content($content);
    $words = hw_arena_word_count($content);
    $status = sanitize_key((string) $status);
    if (!in_array($status, ['draft', 'submitted', 'published', 'hidden'], true)) {
        $status = 'draft';
    }
    $now = current_time('mysql');
    $t = hw_table_name('hw_prompt_submissions');

    if ($submission_id > 0) {
        $existing = hw_arena_get_submission($submission_id);
        if (!$existing || (int) $existing['user_id'] !== $user_id || (int) $existing['prompt_id'] !== $prompt_id) {
            return false;
        }
        if (in_array((string) $existing['status'], ['hidden'], true)) {
            return false;
        }
        // Wave 1 integrity: published entries are frozen (no title/body edits).
        if ((string) $existing['status'] === 'published') {
            return false;
        }
        $data = [
            'title' => $title,
            'content' => $content,
            'word_count' => $words,
            'updated_at' => $now,
        ];
        $formats = ['%s', '%s', '%d', '%s'];
        if ($status === 'published' || $status === 'submitted') {
            $data['status'] = 'published';
            $formats[] = '%s';
            if (empty($existing['submitted_at'])) {
                $data['submitted_at'] = $now;
                $formats[] = '%s';
            }
        } elseif ($status === 'draft' && (string) $existing['status'] === 'draft') {
            $data['status'] = 'draft';
            $formats[] = '%s';
        }
        $ok = $wpdb->update($t, $data, ['id' => $submission_id], $formats, ['%d']);
        if ($ok === false) {
            return false;
        }
        if (($status === 'published' || $status === 'submitted') && (string) $existing['status'] !== 'published') {
            hw_arena_recount_prompt_submissions($prompt_id);
            if (function_exists('hw_arena_ensure_entry_discussion_topic')) {
                hw_arena_ensure_entry_discussion_topic($submission_id);
            }
        }
        return $submission_id;
    }

    // One row per user per prompt — update existing draft if present.
    $existing = hw_arena_get_user_submission($prompt_id, $user_id);
    if ($existing) {
        return hw_arena_save_submission($prompt_id, $user_id, $title, $content, $status, (int) $existing['id']);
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
        'created_at' => $now,
        'updated_at' => $now,
    ];
    $formats = ['%d', '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s'];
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
    delete_transient('hw_arena_home_card');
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
        delete_transient('hw_arena_home_card');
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
 * @return list<array<string,mixed>>
 */
function hw_arena_build_leaderboard($prompt_id, $limit = 25) {
    global $wpdb;
    $prompt_id = (int) $prompt_id;
    $limit = max(1, min(100, (int) $limit));
    $t = hw_table_name('hw_prompt_submissions');
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT id, user_id, title, vote_count, points_earned, featured, word_count, submitted_at
         FROM %i
         WHERE prompt_id = %d AND status = 'published'
         ORDER BY vote_count DESC, submitted_at ASC, id ASC
         LIMIT %d",
        $t,
        $prompt_id,
        $limit
    ), ARRAY_A);
    $out = [];
    $rank = 0;
    foreach ((array) $rows as $row) {
        $rank++;
        $uid = (int) $row['user_id'];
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
    }
    return $out;
}

/**
 * All-time writers by total votes received on published entries.
 *
 * @return list<array{rank:int,user_id:int,display_name:string,vote_count:int,responses:int,profile_url:string}>
 */
function hw_arena_build_alltime_leaderboard($limit = 25) {
    global $wpdb;
    $limit = max(1, min(100, (int) $limit));
    if (!function_exists('hw_table_name')) {
        return [];
    }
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
        $limit
    ), ARRAY_A);
    $out = [];
    $rank = 0;
    foreach ((array) $rows as $row) {
        $rank++;
        $uid = (int) ($row['user_id'] ?? 0);
        if ($uid <= 0) {
            continue;
        }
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
    $is_recent = ($args['order'] ?? 'votes') === 'recent';
    $t = hw_table_name('hw_prompt_submissions');
    $rows = $is_recent
        ? $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE prompt_id = %d AND status = 'published' ORDER BY submitted_at DESC, id DESC LIMIT %d OFFSET %d",
                $t,
                $prompt_id,
                $per,
                $offset
            ),
            ARRAY_A
        )
        : $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE prompt_id = %d AND status = 'published' ORDER BY vote_count DESC, submitted_at ASC, id ASC LIMIT %d OFFSET %d",
                $t,
                $prompt_id,
                $per,
                $offset
            ),
            ARRAY_A
        );
    return is_array($rows) ? $rows : [];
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
 * @return list<WP_Post>
 */
function hw_arena_list_archive_prompts($limit = 12) {
    return get_posts([
        'post_type' => HW_ARENA_CPT,
        'post_status' => 'publish',
        'posts_per_page' => max(1, min(50, (int) $limit)),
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
    return $ok ? (int) $wpdb->insert_id : false;
}

/**
 * @return list<array<string,mixed>>
 */
function hw_arena_list_open_reports($limit = 50) {
    global $wpdb;
    if (!function_exists('hw_table_name')) {
        return [];
    }
    $t = hw_table_name('hw_prompt_reports');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
        return [];
    }
    $limit = max(1, min(100, (int) $limit));
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM %i WHERE status = 'open' ORDER BY created_at DESC LIMIT %d",
            $t,
            $limit
        ),
        ARRAY_A
    );
    return is_array($rows) ? $rows : [];
}

/**
 * @return list<array<string,mixed>>
 */
function hw_arena_admin_list_submissions($args = []) {
    global $wpdb;
    if (!function_exists('hw_table_name')) {
        return [];
    }
    $t = hw_table_name('hw_prompt_submissions');
    $status = sanitize_key((string) ($args['status'] ?? ''));
    $prompt_id = (int) ($args['prompt_id'] ?? 0);
    $limit = max(1, min(100, (int) ($args['limit'] ?? 40)));
    $where = ['1=1'];
    $params = [];
    if ($status !== '' && in_array($status, ['draft', 'published', 'hidden'], true)) {
        $where[] = 'status=%s';
        $params[] = $status;
    } else {
        $where[] = "status IN ('published','hidden')";
    }
    if ($prompt_id > 0) {
        $where[] = 'prompt_id=%d';
        $params[] = $prompt_id;
    }
    $sql = 'SELECT * FROM ' . $t . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY updated_at DESC, id DESC LIMIT %d';
    $params[] = $limit;
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    return is_array($rows) ? $rows : [];
}

function hw_arena_resolve_report($report_id, $admin_id, $status = 'resolved') {
    global $wpdb;
    $report_id = (int) $report_id;
    $admin_id = (int) $admin_id;
    $status = sanitize_key($status);
    if (!in_array($status, ['resolved', 'dismissed'], true)) {
        $status = 'resolved';
    }
    if (!function_exists('hw_table_name') || $report_id <= 0) {
        return false;
    }
    $t = hw_table_name('hw_prompt_reports');
    return false !== $wpdb->update(
        $t,
        [
            'status' => $status,
            'resolved_at' => current_time('mysql'),
            'resolved_by' => $admin_id,
        ],
        ['id' => $report_id],
        ['%s', '%s', '%d'],
        ['%d']
    );
}

/**
 * Convert metabox datetime-local / text into MySQL datetime (site-local).
 */
function hw_arena_normalize_datetime_input($raw) {
    $raw = trim(str_replace('T', ' ', (string) $raw));
    if ($raw === '') {
        return '';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw)) {
        $raw .= ':00';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $raw)) {
        return $raw;
    }
    $ts = strtotime($raw);
    return $ts ? wp_date('Y-m-d H:i:s', $ts) : '';
}

/**
 * Local datetime-local value for admin inputs.
 */
function hw_arena_datetime_local_value($mysql) {
    $mysql = trim((string) $mysql);
    if ($mysql === '') {
        return '';
    }
    $ts = strtotime($mysql);
    if (!$ts) {
        return '';
    }
    return date_i18n('Y-m-d\TH:i', $ts);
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
        // Retry without topic_kind if older schema lacks the column.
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
