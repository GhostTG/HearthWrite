#!/usr/bin/env php
<?php
/**
 * Tre-lock Weekly Prompts (4 weeks) — local XAMPP + Droplet ops.
 *
 * Seeds / updates by title (idempotent) from hw_arena_rotation_catalog():
 *   W1 → active
 *   W2–W4 → scheduled (back-to-back 7-day windows)
 *
 * Prefer this over infra/bin/hw-arena-seed-prompt.php ("A letter that will not burn").
 *
 * Droplet (after deploy), from the WordPress root as deploy user:
 *   wp eval-file infra/bin/hw-arena-seed-tre-lock-4weeks.php
 *   # or:
 *   php infra/bin/hw-arena-seed-tre-lock-4weeks.php
 *   wp transient delete hw_arena_home_card_v5
 *   wp cron event list | grep -i arena || true
 *
 * Accept: /writing-arena/ shows active W1.
 *
 * Note: After the seeded queue is exhausted, hw_arena_cron_tick /
 * hw_arena_ensure_active_prompt() auto-starts the next catalog week.
 * Do not re-run this seed against a shared live DB just to fill a gap.
 */
require dirname(__DIR__, 2) . '/wp-load.php';

if (!defined('HW_ARENA_CPT') || !function_exists('hw_arena_activate_prompt') || !function_exists('hw_arena_rotation_catalog')) {
    fwrite(STDERR, "Weekly Prompts not loaded\n");
    exit(1);
}

$catalog = hw_arena_rotation_catalog();
if (count($catalog) < 1) {
    fwrite(STDERR, "rotation catalog empty\n");
    exit(1);
}

$now_ts = current_time('timestamp');
$fmt = static function ($ts) {
    return wp_date('Y-m-d H:i:s', $ts);
};

$weeks = [];
$cursor = $now_ts;
foreach ($catalog as $i => $row) {
    $start = $cursor;
    $end = $start + 7 * DAY_IN_SECONDS;
    $weeks[] = [
        'title'    => $row['title'],
        'content'  => $row['content'],
        'excerpt'  => $row['excerpt'],
        'theme'    => $row['theme'],
        'status'   => $i === 0 ? 'active' : 'scheduled',
        'starts'   => $fmt($start),
        'ends'     => $fmt($end),
        'activate' => $i === 0,
    ];
    $cursor = $end;
}

$created = [];
$activate_id = 0;

foreach ($weeks as $w) {
    $found_id = 0;
    $all = get_posts([
        'post_type'      => HW_ARENA_CPT,
        'post_status'    => 'any',
        'posts_per_page' => 100,
        'fields'         => 'ids',
    ]);
    foreach ($all as $pid) {
        if (get_the_title($pid) === $w['title']) {
            $found_id = (int) $pid;
            break;
        }
    }

    if ($found_id > 0) {
        $id = $found_id;
        wp_update_post([
            'ID'           => $id,
            'post_status'  => 'publish',
            'post_content' => $w['content'],
            'post_excerpt' => $w['excerpt'],
            'post_title'   => $w['title'],
        ]);
        $action = 'updated';
    } else {
        $id = wp_insert_post([
            'post_type'    => HW_ARENA_CPT,
            'post_status'  => 'publish',
            'post_title'   => $w['title'],
            'post_content' => $w['content'],
            'post_excerpt' => $w['excerpt'],
            'post_author'  => 1,
        ], true);
        if (is_wp_error($id)) {
            fwrite(STDERR, $id->get_error_message() . "\n");
            exit(1);
        }
        $id = (int) $id;
        $action = 'created';
    }

    update_post_meta($id, 'hw_prompt_starts_at', $w['starts']);
    update_post_meta($id, 'hw_prompt_ends_at', $w['ends']);
    update_post_meta($id, 'hw_prompt_theme', $w['theme']);
    update_post_meta($id, 'hw_prompt_voting_enabled', 1);
    update_post_meta($id, 'hw_prompt_leaderboard_enabled', 1);
    update_post_meta($id, 'hw_prompt_points_enabled', 1);

    if (!$w['activate']) {
        update_post_meta($id, 'hw_prompt_status', $w['status']);
    } else {
        // Set scheduled/draft first; activate call sets active + clears transient.
        update_post_meta($id, 'hw_prompt_status', 'scheduled');
        $activate_id = $id;
    }

    $created[] = [
        'id'      => $id,
        'action'  => $action,
        'title'   => $w['title'],
        'status'  => get_post_meta($id, 'hw_prompt_status', true),
        'starts'  => $w['starts'],
        'ends'    => $w['ends'],
        'theme'   => $w['theme'],
    ];
}

if ($activate_id > 0) {
    $ok = hw_arena_activate_prompt($activate_id);
    if (!$ok) {
        fwrite(STDERR, "activate_failed id={$activate_id}\n");
        exit(1);
    }
    delete_transient('hw_arena_home_card');
    delete_transient('hw_arena_home_card_v5');
}

echo "site=" . home_url('/') . "\n";
echo "arena=" . hw_arena_url() . "\n";
echo "tz=" . wp_timezone_string() . " now=" . current_time('mysql') . "\n";
foreach ($created as $row) {
    $st = get_post_meta($row['id'], 'hw_prompt_status', true);
    echo "prompt id={$row['id']} action={$row['action']} title=\"{$row['title']}\" status={$st} starts={$row['starts']} ends={$row['ends']} theme=\"{$row['theme']}\"\n";
}

$active = function_exists('hw_arena_get_active_prompt') ? hw_arena_get_active_prompt(false) : null;
echo "active_id=" . ($active ? (int) $active->ID : 0) . " active_title=" . ($active ? $active->post_title : '') . "\n";
$card = hw_arena_get_homepage_card();
echo "home_card has_active=" . (!empty($card['has_active']) ? '1' : '0') . " title=\"" . ($card['title'] ?? '') . "\" excerpt=\"" . substr((string) ($card['excerpt'] ?? ''), 0, 80) . "\"\n";
