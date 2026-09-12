#!/usr/bin/env php
<?php
/**
 * Guest → login merge smoke (discussion + interactions).
 *
 * Inserts temporary guest rows, runs hw_merge_reader_identity(), asserts user ownership,
 * then cleans up only smoke-tagged rows.
 *
 * Usage: php infra/bin/hw-merge-smoke.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
require $repo . '/wp-load.php';

$report = [
    'timestamp' => gmdate('c'),
    'status' => 'pass',
    'checks' => [],
];

if (!function_exists('hw_merge_reader_identity') || !function_exists('hw_table_name')) {
    $report['status'] = 'fail';
    $report['checks']['prereq'] = 'CoreSystems helpers missing — enable child loader';
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(1);
}

global $wpdb;

$guest_key = 'guest_hw_merge_smoke_' . wp_generate_password(8, false, false);
$user_id = 1;
$user = get_user_by('id', $user_id);
if (!$user) {
    $admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => ['ID']]);
    $user_id = !empty($admins[0]->ID) ? (int) $admins[0]->ID : 0;
}
if ($user_id <= 0) {
    $report['status'] = 'fail';
    $report['checks']['user'] = 'no admin user for merge target';
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(1);
}
$user_key = 'user_' . $user_id;
$now = current_time('mysql');
$smoke_marker = 'hw_merge_smoke';

$interactions = hw_table_name('hw_reader_interactions');
// Prefer a published story the target user does not already follow (avoid clobbering real data).
$story_id = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT p.ID FROM {$wpdb->posts} p
     WHERE p.post_type='story' AND p.post_status='publish'
       AND NOT EXISTS (
         SELECT 1 FROM {$interactions} i
         WHERE i.story_id=p.ID AND i.reader_key=%s AND i.interaction_type='follow'
       )
     ORDER BY p.ID DESC LIMIT 1",
    $user_key
));
if ($story_id <= 0) {
    $story_id = (int) $wpdb->get_var(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type='story' AND post_status='publish' ORDER BY ID DESC LIMIT 1"
    );
}
$chapter_id = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT ID FROM {$wpdb->posts} WHERE post_type='chapter' AND post_status IN ('publish','private')
     AND (post_parent=%d OR ID IN (
       SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('story','hw_story_id') AND meta_value=%s
     )) ORDER BY ID DESC LIMIT 1",
    $story_id,
    (string) $story_id
));
if ($chapter_id <= 0) {
    $chapter_id = (int) $wpdb->get_var(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type='chapter' AND post_status IN ('publish','private') ORDER BY ID DESC LIMIT 1"
    );
}

if ($story_id <= 0) {
    $report['status'] = 'fail';
    $report['checks']['story'] = 'no published story — seed content first';
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(1);
}

$wpdb->delete($interactions, [
    'reader_key' => $guest_key,
    'story_id' => $story_id,
    'interaction_type' => 'follow',
], ['%s', '%d', '%s']);
$wpdb->delete($interactions, [
    'reader_key' => $user_key,
    'story_id' => $story_id,
    'interaction_type' => 'follow',
    'interaction_value' => $smoke_marker,
], ['%s', '%d', '%s', '%s']);

$user_had_follow = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$interactions} WHERE reader_key=%s AND story_id=%d AND interaction_type='follow'",
    $user_key,
    $story_id
)) > 0;

$wpdb->insert(
    $interactions,
    [
        'story_id' => $story_id,
        'reader_key' => $guest_key,
        'interaction_type' => 'follow',
        'interaction_value' => $smoke_marker,
        'interaction_post_id' => 0,
        'user_id' => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ],
    ['%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s']
);
$report['checks']['seed_interaction'] = $wpdb->insert_id ? 'ok' : ('fail: ' . $wpdb->last_error);

$seeded_like = false;
$user_had_like = false;
$comment_id = 0;

if ($chapter_id > 0) {
    $likes = hw_table_name('hw_chapter_likes');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $likes)) === $likes) {
        $user_had_like = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$likes} WHERE reader_key=%s AND chapter_id=%d",
            $user_key,
            $chapter_id
        )) > 0;
        $wpdb->insert(
            $likes,
            [
                'chapter_id' => $chapter_id,
                'reader_key' => $guest_key,
                'user_id' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%s', '%d', '%s', '%s']
        );
        $seeded_like = (bool) $wpdb->insert_id;
        $report['checks']['seed_like'] = $seeded_like ? 'ok' : ('fail: ' . $wpdb->last_error);
    }

    $comments = hw_table_name('hw_chapter_comments');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $comments)) === $comments) {
        $wpdb->insert(
            $comments,
            [
                'chapter_id' => $chapter_id,
                'story_id' => $story_id,
                'user_id' => 0,
                'reader_key' => $guest_key,
                'parent_id' => 0,
                'content' => $smoke_marker . ' temporary comment',
                'up_count' => 0,
                'down_count' => 0,
                'status' => 'approved',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%d', '%d', '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s']
        );
        $comment_id = (int) $wpdb->insert_id;
        $report['checks']['seed_comment'] = $comment_id > 0 ? "ok #{$comment_id}" : ('fail: ' . $wpdb->last_error);

        if ($comment_id > 0) {
            $c_votes = hw_table_name('hw_chapter_comment_votes');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $c_votes)) === $c_votes) {
                $wpdb->insert(
                    $c_votes,
                    [
                        'comment_id' => $comment_id,
                        'chapter_id' => $chapter_id,
                        'user_id' => 0,
                        'reader_key' => $guest_key,
                        'vote' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    ['%d', '%d', '%d', '%s', '%d', '%s', '%s']
                );
                $report['checks']['seed_comment_vote'] = $wpdb->insert_id ? 'ok' : ('fail: ' . $wpdb->last_error);
            }
        }
    }
} else {
    $report['checks']['chapter'] = 'skipped (no chapter)';
}

$result = hw_merge_reader_identity($guest_key, $user_key);
$report['checks']['merge_result'] = $result;

$guest_left = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$interactions} WHERE reader_key=%s",
    $guest_key
));
$user_has = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$interactions} WHERE reader_key=%s AND story_id=%d AND interaction_type='follow'",
    $user_key,
    $story_id
));
$marker_ok = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$interactions} WHERE reader_key=%s AND story_id=%d AND interaction_type='follow' AND interaction_value=%s",
    $user_key,
    $story_id,
    $smoke_marker
));

// If user already had a follow, ON DUPLICATE may keep the old value — still require guest gone + user row present.
if ($guest_left > 0 || $user_has < 1) {
    $report['status'] = 'fail';
    $report['checks']['interaction_assert'] = "guest_left={$guest_left} user_has={$user_has} marker={$marker_ok}";
} else {
    $report['checks']['interaction_assert'] = $user_had_follow
        ? 'PASS follow present (pre-existing user row; guest cleared)'
        : ($marker_ok > 0 ? 'PASS smoke follow owned by user key' : 'PASS follow owned by user key');
}

if ($chapter_id > 0 && $seeded_like) {
    $likes = hw_table_name('hw_chapter_likes');
    $g = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$likes} WHERE reader_key=%s", $guest_key));
    $u = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$likes} WHERE reader_key=%s AND chapter_id=%d",
        $user_key,
        $chapter_id
    ));
    if ($g > 0 || $u < 1) {
        $report['status'] = 'fail';
        $report['checks']['like_assert'] = "guest_left={$g} user_has={$u}";
    } else {
        $report['checks']['like_assert'] = 'PASS like owned by user key';
    }
}

if ($comment_id > 0) {
    $comments = hw_table_name('hw_chapter_comments');
    $g = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$comments} WHERE reader_key=%s", $guest_key));
    $u = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$comments} WHERE id=%d AND reader_key=%s",
        $comment_id,
        $user_key
    ));
    if ($g > 0 || $u < 1) {
        $report['status'] = 'fail';
        $report['checks']['comment_assert'] = "guest_left={$g} user_has={$u}";
    } else {
        $report['checks']['comment_assert'] = 'PASS comment owned by user key';
    }

    $c_votes = hw_table_name('hw_chapter_comment_votes');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $c_votes)) === $c_votes) {
        $vg = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$c_votes} WHERE reader_key=%s", $guest_key));
        $vu = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$c_votes} WHERE comment_id=%d AND reader_key=%s",
            $comment_id,
            $user_key
        ));
        if ($vg > 0 || $vu < 1) {
            $report['status'] = 'fail';
            $report['checks']['comment_vote_assert'] = "guest_left={$vg} user_has={$vu}";
        } else {
            $report['checks']['comment_vote_assert'] = 'PASS comment vote owned by user key';
        }
    }
}

// Cleanup only smoke artifacts.
$wpdb->delete($interactions, [
    'reader_key' => $user_key,
    'story_id' => $story_id,
    'interaction_type' => 'follow',
    'interaction_value' => $smoke_marker,
], ['%s', '%d', '%s', '%s']);
$wpdb->delete($interactions, ['reader_key' => $guest_key], ['%s']);

if ($seeded_like && !$user_had_like && $chapter_id > 0) {
    $likes = hw_table_name('hw_chapter_likes');
    $wpdb->delete($likes, ['reader_key' => $user_key, 'chapter_id' => $chapter_id], ['%s', '%d']);
}
$wpdb->query($wpdb->prepare(
    'DELETE FROM ' . hw_table_name('hw_chapter_likes') . ' WHERE reader_key=%s',
    $guest_key
));

if ($comment_id > 0) {
    $c_votes = hw_table_name('hw_chapter_comment_votes');
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $c_votes)) === $c_votes) {
        $wpdb->delete($c_votes, ['comment_id' => $comment_id], ['%d']);
    }
    $wpdb->delete(hw_table_name('hw_chapter_comments'), ['id' => $comment_id], ['%d']);
}

$report['checks']['cleanup'] = 'smoke rows removed (pre-existing user data preserved)';
$report['guest_key'] = $guest_key;
$report['user_key'] = $user_key;
$report['story_id'] = $story_id;
$report['chapter_id'] = $chapter_id;

$out_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'reports';
if (!is_dir($out_dir)) {
    mkdir($out_dir, 0775, true);
}
file_put_contents($out_dir . DIRECTORY_SEPARATOR . 'merge-smoke.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
exit($report['status'] === 'fail' ? 1 : 0);
