<?php
/**
 * Weekly Prompt — AJAX handlers (nonce: hw_arena_nonce).
 */
if (!defined('ABSPATH')) {
    exit;
}

function hw_arena_ajax_boot() {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
}

function hw_arena_ajax_require_not_banned($user_id = 0) {
    $uid = $user_id > 0 ? (int) $user_id : get_current_user_id();
    if (function_exists('hw_arena_user_can_submit')) {
        $check = hw_arena_user_can_submit($uid);
        if (empty($check['ok'])) {
            wp_send_json_error(['message' => (string) ($check['message'] ?: __('Account restricted.', 'default'))], 403);
        }
    } elseif (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($uid)) {
        wp_send_json_error(['message' => __('Your account is currently restricted from submitting or editing Weekly Prompt entries.', 'default')], 403);
    }
}

/**
 * Fetch the author's published or draft stories for the linked_story_id selector.
 *
 * @return list<array{id:int,title:string,status:string}>
 */
function hw_arena_get_user_stories($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0 || !post_type_exists('story')) {
        return [];
    }
    $posts = get_posts([
        'post_type' => 'story',
        'post_status' => ['publish', 'draft'],
        'author' => $user_id,
        'posts_per_page' => 50,
        'orderby' => 'modified',
        'order' => 'DESC',
    ]);
    $out = [];
    foreach ((array) $posts as $p) {
        if (!$p || !isset($p->ID)) {
            continue;
        }
        $out[] = [
            'id' => (int) $p->ID,
            'title' => (string) get_the_title($p),
            'status' => (string) ($p->post_status ?? 'draft'),
        ];
    }
    return $out;
}

/**
 * Validate linked_story_id belongs to user_id and is a story post.
 */
function hw_arena_validate_linked_story_id($story_id, $user_id) {
    $story_id = (int) $story_id;
    $user_id = (int) $user_id;
    if ($story_id <= 0 || $user_id <= 0) {
        return 0;
    }
    if (get_post_type($story_id) !== 'story') {
        return 0;
    }
    if ((int) get_post_field('post_author', $story_id) !== $user_id) {
        return 0;
    }
    return $story_id;
}

/**
 * Studio Manage Story URL for a newly expanded serial.
 */
function hw_arena_studio_manage_story_url($story_id) {
    $story_id = (int) $story_id;
    if (function_exists('hw_author_dashboard_panel_url')) {
        return (string) hw_author_dashboard_panel_url('manage', ['story_id' => $story_id]);
    }
    return add_query_arg(['hw_dashboard' => 'manage', 'story_id' => $story_id], home_url('/studio/'));
}

/**
 * Expand a user's submitted Weekly Prompt entry into a draft Story + Chapter 1.
 * Idempotent: returns existing expanded draft if already created from this submission.
 *
 * @return array{story_id:int,chapter_id:int,redirect:string,existing:bool}|WP_Error
 */
function hw_arena_expand_submission_to_serial($submission_id, $user_id) {
    $submission_id = (int) $submission_id;
    $user_id = (int) $user_id;
    if (function_exists('hw_arena_user_can_submit')) {
        $gate = hw_arena_user_can_submit($user_id);
        if (empty($gate['ok'])) {
            return new WP_Error('banned', (string) $gate['message']);
        }
    }
    $sub = hw_arena_get_submission($submission_id);
    if (!$sub || (int) ($sub['user_id'] ?? 0) !== $user_id || (string) ($sub['status'] ?? '') !== 'published') {
        return new WP_Error('forbidden', __('Only your own published Weekly Prompt entries can be expanded into a serial.', 'default'));
    }

    $existing_story_id = (int) ($sub['linked_story_id'] ?? 0);
    if ($existing_story_id > 0
        && get_post_type($existing_story_id) === 'story'
        && get_post_status($existing_story_id) !== 'trash'
        && (int) get_post_meta($existing_story_id, 'hw_born_from_submission_id', true) === $submission_id) {
        return [
            'story_id' => $existing_story_id,
            'chapter_id' => 0,
            'redirect' => hw_arena_studio_manage_story_url($existing_story_id),
            'existing' => true,
        ];
    }

    $prompt_id = (int) ($sub['prompt_id'] ?? 0);
    $prompt_num = function_exists('hw_arena_prompt_number') ? hw_arena_prompt_number($prompt_id) : $prompt_id;
    $title = trim((string) ($sub['title'] ?? '')) ?: __('Untitled Serial', 'default');
    $raw_body = (string) ($sub['content'] ?? '');
    $formatted = function_exists('hw_arena_format_entry_html') ? hw_arena_format_entry_html($raw_body) : wp_kses_post(wpautop($raw_body));
    $synopsis = function_exists('hw_arena_opening_line') ? hw_arena_opening_line($raw_body, 240) : '';
    $words = (int) ($sub['word_count'] ?? hw_arena_word_count($raw_body));

    $story_id = wp_insert_post([
        'post_type' => 'story',
        'post_status' => 'draft',
        'post_title' => $title,
        'post_content' => '',
        'post_excerpt' => $synopsis,
        'post_author' => $user_id,
    ], true);
    if (is_wp_error($story_id) || (int) $story_id <= 0) {
        return new WP_Error('story_failed', __('Could not create draft serial.', 'default'));
    }
    $story_id = (int) $story_id;

    update_post_meta($story_id, 'story_status', 'ongoing');
    update_post_meta($story_id, 'hw_story_synopsis', $synopsis);
    update_post_meta($story_id, 'hw_create_story_mode', 'fresh');
    update_post_meta($story_id, 'hw_create_story_step', 2);
    update_post_meta($story_id, 'hw_born_from_prompt_id', $prompt_id);
    update_post_meta($story_id, 'hw_born_from_prompt_number', $prompt_num);
    update_post_meta($story_id, 'hw_born_from_submission_id', $submission_id);

    $warnings = function_exists('hw_arena_sanitize_content_warnings')
        ? hw_arena_sanitize_content_warnings((string) ($sub['content_warnings'] ?? ''))
        : [];
    if ($warnings) {
        update_post_meta($story_id, 'hw_story_content_warnings', $warnings);
    }

    $chapter_id = wp_insert_post([
        'post_type' => 'chapter',
        'post_status' => 'draft',
        'post_title' => sprintf(__('Chapter 1: %s', 'default'), $title),
        'post_content' => $formatted,
        'post_author' => $user_id,
        'menu_order' => 1,
    ], true);
    if (is_wp_error($chapter_id) || (int) $chapter_id <= 0) {
        $chapter_id = 0;
    } else {
        $chapter_id = (int) $chapter_id;
        update_post_meta($chapter_id, 'story', $story_id);
        update_post_meta($chapter_id, 'chapter_number', 1);
        update_post_meta($chapter_id, 'hw_chapter_word_count', $words);
        update_post_meta($chapter_id, 'hw_born_from_prompt_id', $prompt_id);
        update_post_meta($chapter_id, 'hw_born_from_prompt_number', $prompt_num);
        update_post_meta($chapter_id, 'hw_born_from_submission_id', $submission_id);
    }

    global $wpdb;
    if (isset($wpdb) && is_object($wpdb) && function_exists('hw_table_name')) {
        if (function_exists('hw_arena_ensure_submission_columns')) {
            hw_arena_ensure_submission_columns();
        }
        $wpdb->update(
            hw_table_name('hw_prompt_submissions'),
            ['linked_story_id' => $story_id, 'updated_at' => current_time('mysql')],
            ['id' => $submission_id],
            ['%d', '%s'],
            ['%d']
        );
    }

    return [
        'story_id' => $story_id,
        'chapter_id' => $chapter_id,
        'redirect' => hw_arena_studio_manage_story_url($story_id),
        'existing' => false,
    ];
}

if (!function_exists('hw_arena_edit_published_submission')) {
    /**
     * Edit a published entry within the 15-minute post-submit typo grace window.
     *
     * @param array<string,mixed> $extra
     * @return array<string,mixed>|WP_Error
     */
    function hw_arena_edit_published_submission($submission_id, $user_id, $title, $content, array $extra = []) {
        global $wpdb;
        $submission_id = (int) $submission_id;
        $user_id = (int) $user_id;
        $sub = hw_arena_get_submission($submission_id);
        if (!$sub || (int) ($sub['user_id'] ?? 0) !== $user_id) {
            return new WP_Error('forbidden', __('Entry not found.', 'default'));
        }
        $prompt_id = (int) ($sub['prompt_id'] ?? 0);
        $meta = hw_arena_get_prompt_meta($prompt_id);
        $grace = hw_arena_can_edit_published($sub, (string) ($meta['status'] ?? ''));
        if (empty($grace['allowed'])) {
            return new WP_Error('frozen', __('The typo edit grace window has closed; your entry is now frozen.', 'default'));
        }
        if (function_exists('hw_arena_ensure_submission_columns')) {
            hw_arena_ensure_submission_columns();
        }
        $data = [
            'title' => hw_arena_sanitize_title($title),
            'content' => hw_arena_sanitize_content($content),
            'word_count' => hw_arena_word_count($content),
            'updated_at' => current_time('mysql'),
        ];
        $formats = ['%s', '%s', '%d', '%s'];
        if (array_key_exists('linked_story_id', $extra)) {
            $data['linked_story_id'] = hw_arena_validate_linked_story_id((int) $extra['linked_story_id'], $user_id);
            $formats[] = '%d';
        }
        if (array_key_exists('content_warnings', $extra)) {
            $data['content_warnings'] = implode(',', hw_arena_sanitize_content_warnings($extra['content_warnings']));
            $formats[] = '%s';
        }
        $t = hw_table_name('hw_prompt_submissions');
        $ok = $wpdb->update($t, $data, ['id' => $submission_id], $formats, ['%d']);
        if ($ok === false) {
            return new WP_Error('db', __('Could not save changes.', 'default'));
        }
        delete_transient('hw_arena_lb_' . $prompt_id);
        return hw_arena_get_submission($submission_id) ?: $sub;
    }
}

if (!function_exists('hw_arena_withdraw_submission')) {
    /**
     * Withdraw an author's own entry while the prompt is active.
     *
     * @return true|WP_Error
     */
    function hw_arena_withdraw_submission($submission_id, $user_id) {
        global $wpdb;
        $submission_id = (int) $submission_id;
        $user_id = (int) $user_id;
        $sub = hw_arena_get_submission($submission_id);
        if (!$sub || (int) ($sub['user_id'] ?? 0) !== $user_id) {
            return new WP_Error('forbidden', __('Entry not found.', 'default'));
        }
        if (!in_array((string) ($sub['status'] ?? ''), ['published', 'draft'], true)) {
            return new WP_Error('invalid', __('This entry cannot be withdrawn.', 'default'));
        }
        $prompt_id = (int) ($sub['prompt_id'] ?? 0);
        $meta = hw_arena_get_prompt_meta($prompt_id);
        if (($meta['status'] ?? '') !== 'active') {
            return new WP_Error('closed', __('Closed prompt entries cannot be withdrawn.', 'default'));
        }
        $subs = hw_table_name('hw_prompt_submissions');
        $votes = hw_table_name('hw_prompt_votes');
        $wpdb->delete($votes, ['submission_id' => $submission_id], ['%d']);
        $ok = $wpdb->update(
            $subs,
            ['status' => 'withdrawn', 'vote_count' => 0, 'featured' => 0, 'updated_at' => current_time('mysql')],
            ['id' => $submission_id],
            ['%s', '%d', '%d', '%s'],
            ['%d']
        );
        if ($ok === false) {
            return new WP_Error('db', __('Could not withdraw entry.', 'default'));
        }
        hw_arena_recount_prompt_submissions($prompt_id);
        hw_arena_recount_submission_votes($submission_id);
        return true;
    }
}

if (!function_exists('hw_arena_resolve_report')) {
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
            ['status' => $status, 'resolved_at' => current_time('mysql'), 'resolved_by' => $admin_id],
            ['id' => $report_id],
            ['%s', '%s', '%d'],
            ['%d']
        );
    }
}

add_action('wp_ajax_hw_arena_save_draft', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    hw_arena_ajax_boot();
    hw_arena_ajax_require_not_banned();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_save_draft', 40, 60);
    }
    $prompt_id = isset($_POST['prompt_id']) ? absint($_POST['prompt_id']) : 0;
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
    $content = isset($_POST['content']) ? wp_kses_post(wp_unslash((string) $_POST['content'])) : '';
    $linked_story_id = isset($_POST['linked_story_id']) ? absint($_POST['linked_story_id']) : 0;
    $warnings_raw = isset($_POST['content_warnings'])
        ? hw_arena_sanitize_content_warnings(
            is_array($_POST['content_warnings'])
                ? array_map('sanitize_key', wp_unslash($_POST['content_warnings']))
                : sanitize_text_field(wp_unslash((string) $_POST['content_warnings']))
        )
        : [];
    $meta = hw_arena_get_prompt_meta($prompt_id);
    if ($meta['status'] !== 'active') {
        wp_send_json_error(['message' => 'Prompt is not open for writing.'], 400);
    }
    $id = hw_arena_save_submission($prompt_id, get_current_user_id(), $title, $content, 'draft', $submission_id, [
        'linked_story_id' => $linked_story_id,
        'content_warnings' => $warnings_raw,
    ]);
    if (!$id) {
        $existing = $submission_id > 0 ? hw_arena_get_submission($submission_id) : hw_arena_get_user_submission($prompt_id, get_current_user_id());
        if ($existing && (string) ($existing['status'] ?? '') === 'published') {
            wp_send_json_error(['message' => 'Published entries cannot be saved as drafts.'], 400);
        }
        wp_send_json_error(['message' => 'Could not save draft.'], 500);
    }
    $row = hw_arena_get_submission($id);
    wp_send_json_success([
        'submission_id' => $id,
        'word_count' => (int) ($row['word_count'] ?? 0),
        'status' => (string) ($row['status'] ?? 'draft'),
        'updated_at' => (string) ($row['updated_at'] ?? ''),
    ]);
});

add_action('wp_ajax_hw_arena_submit', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    hw_arena_ajax_boot();
    hw_arena_ajax_require_not_banned();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_submit', 8, 300);
    }
    $prompt_id = isset($_POST['prompt_id']) ? absint($_POST['prompt_id']) : 0;
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
    $content = isset($_POST['content']) ? wp_kses_post(wp_unslash((string) $_POST['content'])) : '';
    $linked_story_id = isset($_POST['linked_story_id']) ? absint($_POST['linked_story_id']) : 0;
    $warnings_raw = isset($_POST['content_warnings'])
        ? hw_arena_sanitize_content_warnings(
            is_array($_POST['content_warnings'])
                ? array_map('sanitize_key', wp_unslash($_POST['content_warnings']))
                : sanitize_text_field(wp_unslash((string) $_POST['content_warnings']))
        )
        : [];
    $meta = hw_arena_get_prompt_meta($prompt_id);
    if ($meta['status'] !== 'active') {
        wp_send_json_error(['message' => 'Prompt is not open for submissions.'], 400);
    }
    $cfg = hw_arena_config();
    $words = hw_arena_word_count($content);
    $min = (int) ($cfg['min_words'] ?? 50);
    $max = (int) ($cfg['max_words'] ?? 2500);
    if ($words < $min) {
        wp_send_json_error(['message' => sprintf('Need at least %d words (you have %d).', $min, $words)], 400);
    }
    if ($words > $max) {
        wp_send_json_error(['message' => sprintf('Max %d words (you have %d).', $max, $words)], 400);
    }
    if (trim(hw_arena_sanitize_title($title)) === '') {
        wp_send_json_error(['message' => 'Title is required.'], 400);
    }
    $valid = hw_arena_validate_submission_content($title, $content, get_current_user_id());
    if (is_wp_error($valid)) {
        wp_send_json_error(['message' => $valid->get_error_message()], 400);
    }
    $uid = get_current_user_id();
    $id = hw_arena_save_submission($prompt_id, $uid, $title, $content, 'published', $submission_id, [
        'linked_story_id' => $linked_story_id,
        'content_warnings' => $warnings_raw,
    ]);
    if (!$id) {
        $existing = $submission_id > 0 ? hw_arena_get_submission($submission_id) : hw_arena_get_user_submission($prompt_id, $uid);
        if ($existing && (string) ($existing['status'] ?? '') === 'published') {
            wp_send_json_error([
                'message' => 'Your entry is already published.',
                'redirect' => hw_arena_entry_url((int) $existing['id']),
            ], 400);
        }
        wp_send_json_error(['message' => 'Could not submit.'], 500);
    }
    if (function_exists('hw_arena_progress_on_submit')) {
        hw_arena_progress_on_submit($prompt_id, $id, $uid);
    }
    $row = hw_arena_get_submission($id);
    wp_send_json_success([
        'submission_id' => $id,
        'status' => (string) ($row['status'] ?? 'published'),
        'word_count' => (int) ($row['word_count'] ?? 0),
        'redirect' => hw_arena_entry_url($id),
    ]);
});

add_action('wp_ajax_hw_arena_edit_submission', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    hw_arena_ajax_boot();
    hw_arena_ajax_require_not_banned();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_edit_submission', 20, 300);
    }
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
    $content = isset($_POST['content']) ? wp_kses_post(wp_unslash((string) $_POST['content'])) : '';
    $linked_story_id = isset($_POST['linked_story_id']) ? absint($_POST['linked_story_id']) : 0;
    $warnings_raw = isset($_POST['content_warnings'])
        ? hw_arena_sanitize_content_warnings(
            is_array($_POST['content_warnings'])
                ? array_map('sanitize_key', wp_unslash($_POST['content_warnings']))
                : sanitize_text_field(wp_unslash((string) $_POST['content_warnings']))
        )
        : [];

    $cfg = hw_arena_config();
    $words = hw_arena_word_count($content);
    $min = (int) ($cfg['min_words'] ?? 50);
    $max = (int) ($cfg['max_words'] ?? 2500);
    if ($words < $min) {
        wp_send_json_error(['message' => sprintf('Need at least %d words (you have %d).', $min, $words)], 400);
    }
    if ($words > $max) {
        wp_send_json_error(['message' => sprintf('Max %d words (you have %d).', $max, $words)], 400);
    }
    if (trim(hw_arena_sanitize_title($title)) === '') {
        wp_send_json_error(['message' => 'Title is required.'], 400);
    }
    $uid = get_current_user_id();
    $valid = hw_arena_validate_submission_content($title, $content, $uid);
    if (is_wp_error($valid)) {
        wp_send_json_error(['message' => $valid->get_error_message()], 400);
    }
    $res = hw_arena_edit_published_submission($submission_id, $uid, $title, $content, [
        'linked_story_id' => $linked_story_id,
        'content_warnings' => $warnings_raw,
    ]);
    if (is_wp_error($res)) {
        wp_send_json_error(['message' => $res->get_error_message()], 400);
    }
    wp_send_json_success([
        'submission_id' => $submission_id,
        'word_count' => (int) ($res['word_count'] ?? $words),
        'redirect' => hw_arena_entry_url($submission_id),
    ]);
});

add_action('wp_ajax_hw_arena_withdraw_submission', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    hw_arena_ajax_boot();
    hw_arena_ajax_require_not_banned();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_withdraw', 10, 300);
    }
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $res = hw_arena_withdraw_submission($submission_id, get_current_user_id());
    if (is_wp_error($res)) {
        wp_send_json_error(['message' => $res->get_error_message()], 400);
    }
    wp_send_json_success([
        'withdrawn' => true,
        'redirect' => hw_arena_url(),
    ]);
});

add_action('wp_ajax_hw_arena_expand_to_serial', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    hw_arena_ajax_boot();
    hw_arena_ajax_require_not_banned();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_expand_serial', 5, 300);
    }
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $res = hw_arena_expand_submission_to_serial($submission_id, get_current_user_id());
    if (is_wp_error($res)) {
        wp_send_json_error(['message' => $res->get_error_message()], 400);
    }
    wp_send_json_success($res);
});

add_action('wp_ajax_hw_arena_toggle_prompt_alerts', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    hw_arena_ajax_boot();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_toggle_alerts', 30, 60);
    }
    $uid = get_current_user_id();
    if (isset($_POST['enabled'])) {
        $raw = sanitize_text_field(wp_unslash((string) $_POST['enabled']));
        $next = in_array($raw, ['1', 'true', 'on'], true);
    } else {
        $next = (string) get_user_meta($uid, 'hw_arena_prompt_alerts', true) !== '1';
    }
    update_user_meta($uid, 'hw_arena_prompt_alerts', $next ? '1' : '0');
    wp_send_json_success([
        'enabled' => $next,
        'message' => $next
            ? __('Weekly Prompt alerts turned on. We will notify you each week.', 'default')
            : __('Weekly Prompt alerts turned off.', 'default'),
    ]);
});

add_action('wp_ajax_hw_arena_vote', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    hw_arena_ajax_boot();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_vote', 40, 60);
    }
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $result = hw_arena_toggle_vote($submission_id, get_current_user_id());
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], 400);
    }
    wp_send_json_success($result);
});

add_action('wp_ajax_hw_arena_fragment', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_fragment', 90, 60);
    }
    if (function_exists('hw_arena_load_render')) {
        hw_arena_load_render();
    }
    if (!function_exists('hw_arena_render_view_body')) {
        wp_send_json_error(['message' => 'Renderer unavailable.'], 500);
    }

    $view = isset($_REQUEST['view']) ? sanitize_key(wp_unslash((string) $_REQUEST['view'])) : 'hub';
    if (!in_array($view, ['hub', 'write', 'archive', 'entry', 'leaderboard'], true)) {
        $view = 'hub';
    }

    $sort = isset($_REQUEST['sort']) ? sanitize_key(wp_unslash((string) $_REQUEST['sort'])) : '';
    $page = isset($_REQUEST['page']) ? absint($_REQUEST['page']) : 0;
    $prompt_id = isset($_REQUEST['prompt_id']) ? absint($_REQUEST['prompt_id']) : 0;
    $entry_id = isset($_REQUEST['entry_id']) ? absint($_REQUEST['entry_id']) : 0;

    $html = hw_arena_render_view_body($view, [
        'sort' => $sort,
        'page' => $page,
        'prompt_id' => $prompt_id,
        'entry_id' => $entry_id,
    ]);

    $url_args = [];
    if ($view !== 'hub') {
        $url_args['hw_arena_view'] = $view;
    }
    if ($view === 'hub') {
        if (in_array($sort, ['fair', 'votes', 'recent'], true)) {
            $url_args['hw_arena_sort'] = $sort;
        }
        if ($page > 1) {
            $url_args['hw_arena_page'] = $page;
        }
    }
    if ($view === 'archive') {
        if ($prompt_id > 0) {
            $url_args['hw_arena_prompt'] = $prompt_id;
        }
        if ($page > 1) {
            $url_args['hw_arena_page'] = $page;
        }
    }
    if ($view === 'entry' && $entry_id > 0) {
        $url_args['hw_arena_entry'] = $entry_id;
    }
    $url = $url_args ? add_query_arg($url_args, hw_arena_url()) : hw_arena_url();

    wp_send_json_success([
        'view' => $view,
        'html' => $html,
        'url' => $url,
        'sort' => in_array($sort, ['fair', 'votes', 'recent'], true) ? $sort : '',
        'page' => $page,
        'prompt_id' => $prompt_id,
        'entry_id' => $entry_id,
    ]);
});

add_action('wp_ajax_nopriv_hw_arena_fragment', static function () {
    do_action('wp_ajax_hw_arena_fragment');
});

add_action('wp_ajax_hw_arena_leaderboard', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    $scope = isset($_REQUEST['scope']) ? sanitize_key((string) wp_unslash($_REQUEST['scope'])) : 'week';
    $cfg = hw_arena_config();

    if ($scope === 'alltime') {
        $ttl = max(120, (int) ($cfg['leaderboard_alltime_ttl'] ?? 300));
        $key = 'hw_arena_lb_alltime';
        $rows = get_transient($key);
        if (!is_array($rows)) {
            $rows = hw_arena_build_alltime_leaderboard(25);
            set_transient($key, $rows, $ttl);
        }
        wp_send_json_success(['scope' => 'alltime', 'rows' => $rows]);
    }

    $prompt_id = isset($_REQUEST['prompt_id']) ? absint($_REQUEST['prompt_id']) : 0;
    if ($prompt_id <= 0) {
        $active = hw_arena_get_active_prompt();
        $prompt_id = $active ? (int) $active->ID : 0;
    }
    if ($prompt_id <= 0) {
        wp_send_json_error(['message' => 'No prompt.'], 404);
    }
    $ttl = max(30, (int) ($cfg['leaderboard_active_ttl'] ?? 60));
    $key = 'hw_arena_lb_' . $prompt_id;
    $rows = get_transient($key);
    if (!is_array($rows)) {
        $rows = hw_arena_build_leaderboard($prompt_id, 25);
        set_transient($key, $rows, $ttl);
    }
    wp_send_json_success(['scope' => 'week', 'prompt_id' => $prompt_id, 'rows' => $rows]);
});

add_action('wp_ajax_nopriv_hw_arena_leaderboard', static function () {
    // Same as logged-in read path.
    do_action('wp_ajax_hw_arena_leaderboard');
});

add_action('wp_ajax_hw_arena_report', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    hw_arena_ajax_boot();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_report', 8, 300);
    }
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $reason = isset($_POST['reason']) ? sanitize_text_field(wp_unslash((string) $_POST['reason'])) : '';
    $id = hw_arena_report_submission($submission_id, get_current_user_id(), $reason);
    if (!$id) {
        wp_send_json_error(['message' => 'Could not file report.'], 400);
    }
    wp_send_json_success(['report_id' => $id]);
});

add_action('wp_ajax_hw_arena_admin_mod', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    if (!current_user_can('edit_others_posts')) {
        wp_send_json_error(['message' => 'Forbidden'], 403);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_admin_mod', 40, 60);
    }
    $op = isset($_POST['op']) ? sanitize_key(wp_unslash((string) $_POST['op'])) : '';
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $report_id = isset($_POST['report_id']) ? absint($_POST['report_id']) : 0;
    $ok = false;
    if ($op === 'hide' && $submission_id) {
        $ok = hw_arena_hide_submission($submission_id);
        if ($ok && $report_id) {
            hw_arena_resolve_report($report_id, get_current_user_id(), 'resolved');
        }
    } elseif ($op === 'unhide' && $submission_id) {
        $ok = hw_arena_unhide_submission($submission_id);
    } elseif ($op === 'feature' && $submission_id) {
        $ok = (bool) hw_arena_set_featured($submission_id, true);
    } elseif ($op === 'unfeature' && $submission_id) {
        $ok = (bool) hw_arena_set_featured($submission_id, false);
    } elseif ($op === 'dismiss_report' && $report_id) {
        $ok = hw_arena_resolve_report($report_id, get_current_user_id(), 'dismissed');
    } elseif ($op === 'resolve_report' && $report_id) {
        $ok = hw_arena_resolve_report($report_id, get_current_user_id(), 'resolved');
    }
    if (!$ok) {
        wp_send_json_error(['message' => 'Action failed.'], 400);
    }
    wp_send_json_success(['op' => $op]);
});
