#!/usr/bin/env php
<?php
/**
 * Tre-lock Weekly Prompts (4 weeks) — local XAMPP + Droplet ops.
 *
 * Seeds / updates by title (idempotent):
 *   W1 The Last Message          → active
 *   W2 The Thing They Left Behind → scheduled
 *   W3 An Ordinary Day            → scheduled
 *   W4 The Wrong Door             → scheduled
 *
 * Prefer this over infra/bin/hw-arena-seed-prompt.php ("A letter that will not burn").
 *
 * Droplet (after deploy), from the WordPress root as deploy user:
 *   wp eval-file infra/bin/hw-arena-seed-tre-lock-4weeks.php
 *   # or:
 *   php infra/bin/hw-arena-seed-tre-lock-4weeks.php
 *   wp transient delete hw_arena_home_card
 *   wp cron event list | grep -i arena || true
 *
 * Accept: /writing-arena/ shows active W1 + hero hourglass (hw_arena_render_header_hourglass).
 */
require dirname(__DIR__, 2) . '/wp-load.php';

if (!defined('HW_ARENA_CPT') || !function_exists('hw_arena_activate_prompt')) {
    fwrite(STDERR, "Weekly Prompts not loaded\n");
    exit(1);
}

$now_ts = current_time('timestamp');
$w1_start = $now_ts;
$w1_end   = $now_ts + 7 * DAY_IN_SECONDS;
$w2_start = $w1_end;
$w2_end   = $w2_start + 7 * DAY_IN_SECONDS;
$w3_start = $w2_end;
$w3_end   = $w3_start + 7 * DAY_IN_SECONDS;
$w4_start = $w3_end;
$w4_end   = $w4_start + 7 * DAY_IN_SECONDS;

$fmt = static function ($ts) {
    return wp_date('Y-m-d H:i:s', $ts);
};

$weeks = [
    [
        'title'   => 'The Last Message',
        'content' => "You receive a message from someone you haven't heard from in years.\n\nThe message contains only three words:\n\n\"Don't come home.\"\n\nWrite what happens next.",
        'excerpt' => "You receive a message from someone you haven't heard from in years. The message contains only three words: \"Don't come home.\"",
        'theme'   => 'Mystery / suspense',
        'status'  => 'active',
        'starts'  => $fmt($w1_start),
        'ends'    => $fmt($w1_end),
        'activate'=> true,
    ],
    [
        'title'   => 'The Thing They Left Behind',
        'content' => "Someone you know has disappeared.\n\nThey left behind one object that makes no sense.\n\nWhy did they leave it, and what does it mean?",
        'excerpt' => 'Someone you know has disappeared. They left behind one object that makes no sense.',
        'theme'   => 'Mystery',
        'status'  => 'scheduled',
        'starts'  => $fmt($w2_start),
        'ends'    => $fmt($w2_end),
        'activate'=> false,
    ],
    [
        'title'   => 'An Ordinary Day',
        'content' => 'Write about an ordinary day in the life of someone whose life is anything but ordinary.',
        'excerpt' => 'Write about an ordinary day in the life of someone whose life is anything but ordinary.',
        'theme'   => 'Character study',
        'status'  => 'scheduled',
        'starts'  => $fmt($w3_start),
        'ends'    => $fmt($w3_end),
        'activate'=> false,
    ],
    [
        'title'   => 'The Wrong Door',
        'content' => "You've lived in the same place for years.\n\nToday, you discover a door you've never seen before.\n\nIt is unlocked.",
        'excerpt' => "You've lived in the same place for years. Today, you discover a door you've never seen before. It is unlocked.",
        'theme'   => 'Suspense',
        'status'  => 'scheduled',
        'starts'  => $fmt($w4_start),
        'ends'    => $fmt($w4_end),
        'activate'=> false,
    ],
];

$created = [];
$activate_id = 0;

foreach ($weeks as $w) {
    $existing = get_posts([
        'post_type'              => HW_ARENA_CPT,
        'post_status'            => 'any',
        'title'                  => $w['title'],
        'posts_per_page'         => 1,
        'fields'                 => 'ids',
        'suppress_filters'       => true,
    ]);
    // WP get_posts doesn't reliably filter by title; use name lookup.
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
}

echo "site=" . home_url('/') . "\n";
echo "arena=" . hw_arena_url() . "\n";
echo "tz=" . wp_timezone_string() . " now=" . current_time('mysql') . "\n";
foreach ($created as $row) {
    $st = get_post_meta($row['id'], 'hw_prompt_status', true);
    echo "prompt id={$row['id']} action={$row['action']} title=\"{$row['title']}\" status={$st} starts={$row['starts']} ends={$row['ends']} theme=\"{$row['theme']}\"\n";
}

$active = function_exists('hw_arena_get_active_prompt') ? hw_arena_get_active_prompt() : null;
echo "active_id=" . ($active ? (int) $active->ID : 0) . " active_title=" . ($active ? $active->post_title : '') . "\n";
$card = hw_arena_get_homepage_card();
echo "home_card has_active=" . (!empty($card['has_active']) ? '1' : '0') . " title=\"" . ($card['title'] ?? '') . "\" excerpt=\"" . substr((string) ($card['excerpt'] ?? ''), 0, 80) . "\"\n";
