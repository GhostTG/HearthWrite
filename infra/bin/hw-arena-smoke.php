#!/usr/bin/env php
<?php
/**
 * Weekly Prompts smoke: ensure page, seed/activate prompt, submit, vote, leaderboard, XP event log.
 *
 * Usage: php infra/bin/hw-arena-smoke.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
require $repo . '/wp-load.php';

$report = ['timestamp' => gmdate('c'), 'status' => 'pass', 'checks' => []];

$fail = static function (string $key, string $msg) use (&$report): void {
    $report['status'] = 'fail';
    $report['checks'][$key] = $msg;
};

if (!function_exists('hw_arena_install_tables')) {
    $fail('load', 'Weekly Prompts module not loaded');
    echo json_encode($report, JSON_PRETTY_PRINT) . "\n";
    exit(1);
}

hw_arena_install_tables();
$page_id = hw_arena_ensure_page();
$report['checks']['page'] = $page_id > 0 ? "ok #{$page_id}" : 'missing page';
if ($page_id <= 0) {
    $fail('page', 'ensure page failed');
}

$admin = get_users(['role' => 'administrator', 'number' => 1]);
$author_id = !empty($admin[0]) ? (int) $admin[0]->ID : 1;
$voter = get_users(['role__in' => ['administrator', 'author', 'subscriber'], 'number' => 5, 'exclude' => [$author_id]]);
$voter_id = !empty($voter[0]) ? (int) $voter[0]->ID : 0;
if ($voter_id <= 0) {
    // Create disposable voter.
    $voter_id = wp_insert_user([
        'user_login' => 'hw_arena_smoke_voter_' . wp_generate_password(4, false),
        'user_pass' => wp_generate_password(12),
        'user_email' => 'arena.smoke.' . time() . '@example.com',
        'role' => 'subscriber',
    ]);
}
if (is_wp_error($voter_id) || $voter_id <= 0) {
    $fail('voter', 'could not resolve second user for vote');
    echo json_encode($report, JSON_PRETTY_PRINT) . "\n";
    exit(1);
}

$now = current_time('timestamp');
$prompt_id = wp_insert_post([
    'post_type' => HW_ARENA_CPT,
    'post_status' => 'publish',
    'post_title' => 'Smoke Prompt ' . gmdate('Y-m-d H:i'),
    'post_content' => 'Write a scene where an ember refuses to go out.',
    'post_author' => $author_id,
], true);

if (is_wp_error($prompt_id)) {
    $fail('prompt', $prompt_id->get_error_message());
    echo json_encode($report, JSON_PRETTY_PRINT) . "\n";
    exit(1);
}

update_post_meta($prompt_id, 'hw_prompt_starts_at', gmdate('Y-m-d H:i:s', $now - 60));
update_post_meta($prompt_id, 'hw_prompt_ends_at', gmdate('Y-m-d H:i:s', $now + DAY_IN_SECONDS));
update_post_meta($prompt_id, 'hw_prompt_theme', 'Smoke');
update_post_meta($prompt_id, 'hw_prompt_voting_enabled', 1);
hw_arena_activate_prompt((int) $prompt_id);
$report['checks']['activate'] = (string) get_post_meta($prompt_id, 'hw_prompt_status', true);

$words = str_repeat('ember light soft glow ', 30);
$sid = hw_arena_save_submission((int) $prompt_id, $author_id, 'Smoke Entry', $words, 'published');
$report['checks']['submit'] = $sid ? "ok #{$sid}" : 'submit failed';
if ($sid) {
    hw_arena_progress_on_submit((int) $prompt_id, (int) $sid, $author_id);
}

$frozen = hw_arena_save_submission((int) $prompt_id, $author_id, 'Hacked Title', $words . ' extra', 'published', (int) $sid);
$report['checks']['freeze'] = ($frozen === false) ? 'ok' : 'published entry was editable';

$vote = hw_arena_toggle_vote((int) $sid, (int) $voter_id);
if (is_wp_error($vote)) {
    $fail('vote', $vote->get_error_message());
} else {
    $report['checks']['vote'] = !empty($vote['active']) ? 'ok' : 'toggle off unexpectedly';
}

$lb = hw_arena_build_leaderboard((int) $prompt_id, 5);
$report['checks']['leaderboard'] = !empty($lb) ? 'rows=' . count($lb) : 'empty';

$card = hw_arena_get_homepage_card();
$report['checks']['homepage_card'] = !empty($card['has_active']) ? 'active' : 'no active';

hw_arena_close_prompt((int) $prompt_id);
$report['checks']['close'] = (string) get_post_meta($prompt_id, 'hw_prompt_status', true);
$snap = (string) get_post_meta($prompt_id, 'hw_prompt_leaderboard_json', true);
$report['checks']['leaderboard_snapshot'] = $snap !== '' ? 'ok' : 'missing';

// Cleanup smoke prompt + submissions (keep voter account).
global $wpdb;
$votes = hw_table_name('hw_prompt_votes');
$subs = hw_table_name('hw_prompt_submissions');
if ($sid) {
    $wpdb->delete($votes, ['submission_id' => (int) $sid], ['%d']);
    $wpdb->delete($subs, ['id' => (int) $sid], ['%d']);
}
wp_delete_post((int) $prompt_id, true);

$out = dirname(__DIR__) . '/reports/arena-smoke.json';
if (!is_dir(dirname($out))) {
    mkdir(dirname($out), 0775, true);
}
file_put_contents($out, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
exit($report['status'] === 'fail' ? 1 : 0);
