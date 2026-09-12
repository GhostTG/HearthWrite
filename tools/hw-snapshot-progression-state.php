<?php
/**
 * Snapshot or reconcile dual-track progression state for dev/test users.
 *
 * Usage:
 *   php tools/hw-snapshot-progression-state.php
 *   php tools/hw-snapshot-progression-state.php --user=1
 *   php tools/hw-snapshot-progression-state.php --user=1 --reconcile
 */
require dirname(__DIR__) . '/wp-load.php';

$opts = getopt('', ['user::', 'reconcile']);
$user_id = isset($opts['user']) ? absint($opts['user']) : 0;
$reconcile = isset($opts['reconcile']);

$users = [];
if ($user_id > 0) {
    $users = [$user_id];
} else {
    $users = get_users(['fields' => 'ID', 'number' => 50]);
    $users = array_map('intval', $users);
}

echo "=== Hearthwrite progression snapshot ===\n";
echo 'Users: ' . count($users) . ($reconcile ? ' (reconcile ON)' : '') . "\n\n";

foreach ($users as $uid) {
    if ($uid <= 0) {
        continue;
    }
    $reader_xp = function_exists('hw_progression_get_xp') ? hw_progression_get_xp($uid, 'reader') : (int) get_user_meta($uid, 'hw_reader_xp', true);
    $author_xp = function_exists('hw_progression_get_xp') ? hw_progression_get_xp($uid, 'author') : (int) get_user_meta($uid, 'hw_author_xp', true);
    $reader_tier = (string) get_user_meta($uid, 'hw_reader_tier_slug', true);
    $author_tier = (string) get_user_meta($uid, 'hw_author_tier_slug', true);
    $migrated = (string) get_user_meta($uid, 'hw_progression_author_migrated', true);
    $legacy_json = (string) get_user_meta($uid, 'hw_author_milestones_json', true);

    echo "user={$uid} reader_xp={$reader_xp} tier={$reader_tier} author_xp={$author_xp} tier={$author_tier}\n";
    echo "  author_migrated={$migrated} legacy_json_bytes=" . strlen($legacy_json) . "\n";

    if (function_exists('hw_progression_highest_tiers')) {
        $rb = hw_progression_highest_tiers($uid, 'reader');
        $ab = hw_progression_highest_tiers($uid, 'author');
        echo '  reader_badges=' . wp_json_encode($rb) . "\n";
        echo '  author_badges=' . wp_json_encode($ab) . "\n";
    }

    if ($reconcile && function_exists('hw_reader_milestones_gather_signals') && function_exists('hw_progression_compute_reader_behavior_xp')) {
        $rsignals = hw_reader_milestones_gather_signals($uid);
        $rbehavior = hw_progression_compute_reader_behavior_xp($uid, $rsignals);
        $rrec = hw_progression_reconcile_behavior_xp($uid, 'reader', $rbehavior);
        echo '  reader_behavior=' . $rbehavior . ' reconcile_granted=' . (int) ($rrec['granted'] ?? 0) . "\n";
    }

    if ($reconcile && function_exists('hw_author_milestones_gather_signals') && function_exists('hw_author_milestones_compute_xp')) {
        $asignals = hw_author_milestones_gather_signals($uid);
        $unlocked = function_exists('hw_author_milestones_load') ? hw_author_milestones_load($uid) : [];
        $abehavior = hw_author_milestones_compute_xp($uid, $asignals, $unlocked);
        $arec = hw_progression_reconcile_behavior_xp($uid, 'author', $abehavior);
        echo '  author_behavior=' . $abehavior . ' reconcile_granted=' . (int) ($arec['granted'] ?? 0) . "\n";
    }

    echo "\n";
}

echo "Done.\n";
