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

add_action('wp_ajax_hw_arena_save_draft', static function () {
    check_ajax_referer('hw_arena_nonce', 'nonce');
    hw_arena_ajax_boot();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_save_draft', 40, 60);
    }
    $prompt_id = isset($_POST['prompt_id']) ? absint($_POST['prompt_id']) : 0;
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
    $content = isset($_POST['content']) ? wp_kses_post(wp_unslash((string) $_POST['content'])) : '';
    $meta = hw_arena_get_prompt_meta($prompt_id);
    if ($meta['status'] !== 'active') {
        wp_send_json_error(['message' => 'Prompt is not open for writing.'], 400);
    }
    $id = hw_arena_save_submission($prompt_id, get_current_user_id(), $title, $content, 'draft', $submission_id);
    if (!$id) {
        $existing = $submission_id > 0 ? hw_arena_get_submission($submission_id) : hw_arena_get_user_submission($prompt_id, get_current_user_id());
        if ($existing && (string) ($existing['status'] ?? '') === 'published') {
            wp_send_json_error(['message' => 'Published entries are frozen. Open your entry to read it.'], 400);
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
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('arena_submit', 8, 300);
    }
    $prompt_id = isset($_POST['prompt_id']) ? absint($_POST['prompt_id']) : 0;
    $submission_id = isset($_POST['submission_id']) ? absint($_POST['submission_id']) : 0;
    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
    $content = isset($_POST['content']) ? wp_kses_post(wp_unslash((string) $_POST['content'])) : '';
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
    $id = hw_arena_save_submission($prompt_id, $uid, $title, $content, 'published', $submission_id);
    if (!$id) {
        $existing = $submission_id > 0 ? hw_arena_get_submission($submission_id) : hw_arena_get_user_submission($prompt_id, $uid);
        if ($existing && (string) ($existing['status'] ?? '') === 'published') {
            wp_send_json_error([
                'message' => 'Your entry is already published and frozen.',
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
        if ($sort === 'recent') {
            $url_args['hw_arena_sort'] = 'recent';
        } elseif ($sort === 'votes') {
            $url_args['hw_arena_sort'] = 'votes';
        }
        if ($page > 1) {
            $url_args['hw_arena_page'] = $page;
        }
    }
    if ($view === 'archive' && $prompt_id > 0) {
        $url_args['hw_arena_prompt'] = $prompt_id;
    }
    if ($view === 'entry' && $entry_id > 0) {
        $url_args['hw_arena_entry'] = $entry_id;
    }
    $url = $url_args ? add_query_arg($url_args, hw_arena_url()) : hw_arena_url();

    wp_send_json_success([
        'view' => $view,
        'html' => $html,
        'url' => $url,
        'sort' => $sort === 'recent' ? 'recent' : ($sort === 'votes' ? 'votes' : ''),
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
    if (!current_user_can('edit_posts')) {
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
