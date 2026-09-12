<?php
/**
 * Preview Commons Trust deltas under quality policy (self-vote exclusion + reciprocity damp).
 *
 * Usage:
 *   php tools/hw-audit-trust-scores.php
 *   php tools/hw-audit-trust-scores.php --user=1 --recalc
 */
require dirname(__DIR__) . '/wp-load.php';

$opts = getopt('', ['user::', 'recalc']);
$user_id = isset($opts['user']) ? absint($opts['user']) : 0;
$recalc = isset($opts['recalc']);

if (!function_exists('hw_community_trust_eligible_upvotes_received')) {
    fwrite(STDERR, "Community trust helpers unavailable\n");
    exit(1);
}

$users = $user_id > 0 ? [$user_id] : array_map('intval', get_users(['fields' => 'ID', 'number' => 50]));

echo "=== Commons Trust audit ===\n";
echo 'Policy enabled: ' . (hw_community_trust_policy_enabled() ? 'yes' : 'no') . "\n\n";

global $wpdb;
$rep_t = hw_community_table('hw_community_reputation');

foreach ($users as $uid) {
    if ($uid <= 0) {
        continue;
    }
    $before = (int) get_user_meta($uid, 'hw_community_reputation', true);
    echo "user={$uid} stored_total={$before}\n";

    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rep_t)) === $rep_t) {
        $scopes = $wpdb->get_results($wpdb->prepare(
            "SELECT scope_type, scope_id, score, upvotes_received FROM {$rep_t} WHERE user_id=%d ORDER BY score DESC LIMIT 10",
            $uid
        ), ARRAY_A) ?: [];
        foreach ($scopes as $scope) {
            $st = (string) ($scope['scope_type'] ?? '');
            $sid = (int) ($scope['scope_id'] ?? 0);
            $stored_scope = (int) ($scope['score'] ?? 0);
            $stored_ups = (int) ($scope['upvotes_received'] ?? 0);
            $eligible = hw_community_trust_eligible_upvotes_received($uid, $st, $sid);
            $adjusted = hw_community_trust_adjust_upvotes($uid, $st, $sid, $eligible);
            $pairs = hw_community_trust_reciprocal_upvote_pairs($uid, $st, $sid);
            $preview = function_exists('hw_community_recalc_scope_reputation')
                ? '(run --recalc to apply)'
                : '';
            echo "  scope={$st}:{$sid} score={$stored_scope} stored_ups={$stored_ups} eligible_ups={$eligible} adjusted_ups={$adjusted} reciprocal_pairs={$pairs} {$preview}\n";
            if ($recalc && function_exists('hw_community_recalc_scope_reputation')) {
                hw_community_recalc_scope_reputation($uid, $st, $sid);
            }
        }
    }

    if ($recalc) {
        $after = (int) get_user_meta($uid, 'hw_community_reputation', true);
        echo "  recalc_total={$after} delta=" . ($after - $before) . "\n";
    }
    echo "\n";
}

echo "Done.\n";
