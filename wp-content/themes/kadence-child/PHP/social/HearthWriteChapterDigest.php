<?php
/**
 * Owned-Audience Delivery — Follower Chapter-Drop Email Digests & Author Announcements.
 *
 * 1. Chapter-Drop Digests:
 *    - User meta `hw_email_chapter_digest`: 'off' | 'daily' | 'weekly'
 *    - Signed HMAC one-click unsubscribe link (?hw_unsub_digest=1&uid=...&sig=...)
 *    - Batches newly published chapters from stories a reader follows (`hw_reader_interactions`)
 *
 * 2. Author Announcements:
 *    - Reuses `hw_social_posts` (post_type = 'author_announcement') + `hw_notifications`
 *    - Rate-limited to max 2 announcements per story per 7 days to prevent follower spam
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CHAPTER_DIGEST_QUEUE_OPTION')) {
    define('HW_CHAPTER_DIGEST_QUEUE_OPTION', 'hw_chapter_digest_recent_v1');
}

if (!defined('HW_AUTHOR_ANNOUNCEMENT_WEEKLY_CAP')) {
    define('HW_AUTHOR_ANNOUNCEMENT_WEEKLY_CAP', 2);
}

/* ============================================================
   1. CHAPTER-DROP QUEUE & UNSUBSCRIBE SIGNATURE
============================================================ */

if (!function_exists('hw_chapter_digest_unsub_sig')) {
    function hw_chapter_digest_unsub_sig(int $user_id): string {
        return hash_hmac('sha256', 'hw_chapter_digest_unsub:' . $user_id, wp_salt('auth'));
    }
}

if (!function_exists('hw_chapter_digest_unsub_url')) {
    function hw_chapter_digest_unsub_url(int $user_id): string {
        return add_query_arg([
            'hw_unsub_digest' => '1',
            'uid' => $user_id,
            'sig' => hw_chapter_digest_unsub_sig($user_id),
        ], home_url('/'));
    }
}

add_action('template_redirect', static function () {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- HMAC-signed unsubscribe link.
    if (empty($_GET['hw_unsub_digest'])) {
        return;
    }
    $uid = isset($_GET['uid']) ? absint($_GET['uid']) : 0;
    $sig = isset($_GET['sig']) ? sanitize_text_field(wp_unslash((string) $_GET['sig'])) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ($uid <= 0 || $sig === '' || !hash_equals(hw_chapter_digest_unsub_sig($uid), $sig)) {
        wp_die(esc_html__('Invalid or expired unsubscribe link.', 'default'), '', ['response' => 403]);
    }
    update_user_meta($uid, 'hw_email_chapter_digest', 'off');
    wp_die(
        esc_html__('You have been unsubscribed from HearthWrite chapter-drop email digests. You can re-enable them anytime in Account Settings.', 'default'),
        esc_html__('Unsubscribed', 'default'),
        ['response' => 200]
    );
}, 5);

add_action('transition_post_status', static function ($new_status, $old_status, $post) {
    if ($new_status !== 'publish' || $old_status === 'publish' || !$post instanceof WP_Post) {
        return;
    }
    if ($post->post_type !== 'chapter') {
        return;
    }
    $chapter_id = (int) $post->ID;
    $story_id = function_exists('hw_chapter_get_story_id')
        ? (int) hw_chapter_get_story_id($chapter_id)
        : (int) get_post_meta($chapter_id, 'story', true);
    if ($story_id <= 0) {
        return;
    }
    $queue = get_option(HW_CHAPTER_DIGEST_QUEUE_OPTION, []);
    if (!is_array($queue)) {
        $queue = [];
    }
    $cutoff = time() - (8 * DAY_IN_SECONDS);
    $queue = array_values(array_filter($queue, static function ($item) use ($cutoff, $chapter_id) {
        return is_array($item)
            && (int) ($item['ts'] ?? 0) >= $cutoff
            && (int) ($item['chapter_id'] ?? 0) !== $chapter_id;
    }));
    $queue[] = [
        'chapter_id' => $chapter_id,
        'story_id' => $story_id,
        'title' => (string) get_the_title($chapter_id),
        'ts' => time(),
    ];
    update_option(HW_CHAPTER_DIGEST_QUEUE_OPTION, array_slice($queue, -500), false);
}, 15, 3);

if (!function_exists('hw_chapter_digest_send_batch')) {
    /**
     * Send batched chapter-drop digest emails for a cadence ('daily' | 'weekly').
     *
     * @param string $cadence
     * @return int Emails dispatched.
     */
    function hw_chapter_digest_send_batch(string $cadence = 'weekly'): int {
        if (!in_array($cadence, ['daily', 'weekly'], true)) {
            return 0;
        }
        $window_secs = ($cadence === 'daily') ? DAY_IN_SECONDS : (7 * DAY_IN_SECONDS);
        $since = time() - $window_secs;
        $queue = get_option(HW_CHAPTER_DIGEST_QUEUE_OPTION, []);
        if (!is_array($queue) || empty($queue)) {
            return 0;
        }

        $recent_by_story = [];
        foreach ($queue as $item) {
            if (!is_array($item) || (int) ($item['ts'] ?? 0) < $since) {
                continue;
            }
            $sid = (int) ($item['story_id'] ?? 0);
            $cid = (int) ($item['chapter_id'] ?? 0);
            if ($sid > 0 && $cid > 0 && get_post_status($cid) === 'publish') {
                $recent_by_story[$sid][] = $item;
            }
        }
        if (empty($recent_by_story)) {
            return 0;
        }

        global $wpdb;
        $inter_table = function_exists('hw_table_name') ? hw_table_name('hw_reader_interactions') : ($wpdb->prefix . 'hw_reader_interactions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $inter_table)) !== $inter_table) {
            return 0;
        }

        $users = get_users([
            'meta_key' => 'hw_email_chapter_digest',
            'meta_value' => $cadence,
            'fields' => ['ID', 'user_email', 'display_name'],
            'number' => 250,
        ]);
        if (empty($users)) {
            return 0;
        }

        $story_ids = array_keys($recent_by_story);
        $in = implode(',', array_fill(0, count($story_ids), '%d'));
        $sent = 0;

        foreach ($users as $user) {
            $uid = (int) ($user->ID ?? 0);
            $email = sanitize_email((string) ($user->user_email ?? ''));
            if ($uid <= 0 || $email === '') {
                continue;
            }
            $reader_key = 'user_' . $uid;
            $params = array_merge([$inter_table, $reader_key], $story_ids);
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $followed = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT story_id FROM %i
                 WHERE reader_key = %s AND interaction_type = 'follow' AND story_id IN ({$in})",
                $params
            ));
            // phpcs:enable
            if (empty($followed)) {
                continue;
            }

            $lines = [];
            $lines[] = sprintf(__('Hi %s,', 'default'), (string) ($user->display_name ?: __('Reader', 'default')));
            $lines[] = '';
            $lines[] = __('New chapters dropped from stories you follow on HearthWrite:', 'default');
            $lines[] = '';
            foreach ($followed as $fsid) {
                $fsid = (int) $fsid;
                if (empty($recent_by_story[$fsid])) {
                    continue;
                }
                $lines[] = '• ' . get_the_title($fsid);
                foreach (array_slice($recent_by_story[$fsid], 0, 5) as $ch) {
                    $lines[] = '  - ' . (string) $ch['title'] . ': ' . get_permalink((int) $ch['chapter_id']);
                }
            }
            $lines[] = '';
            $lines[] = __('Manage or unsubscribe:', 'default') . ' ' . hw_chapter_digest_unsub_url($uid);

            $subject = ($cadence === 'daily')
                ? __('Your daily HearthWrite chapter updates', 'default')
                : __('Your weekly HearthWrite chapter digest', 'default');

            if (wp_mail($email, $subject, implode("\n", $lines))) {
                $sent++;
            }
        }
        return $sent;
    }
}

add_action('hw_chapter_digest_daily_event', static function () {
    hw_chapter_digest_send_batch('daily');
});
add_action('hw_chapter_digest_weekly_event', static function () {
    hw_chapter_digest_send_batch('weekly');
});
add_action('init', static function () {
    if (!wp_next_scheduled('hw_chapter_digest_daily_event')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'hw_chapter_digest_daily_event');
    }
    if (!wp_next_scheduled('hw_chapter_digest_weekly_event')) {
        wp_schedule_event(time() + (2 * HOUR_IN_SECONDS), 'weekly', 'hw_chapter_digest_weekly_event');
    }
}, 45);

/* ============================================================
   2. AUTHOR ANNOUNCEMENTS (REUSES hw_social_posts + hw_notifications)
============================================================ */

add_action('wp_ajax_hw_save_chapter_digest_pref', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Please sign in.', 'default')], 401);
    }
    $pref = isset($_POST['cadence']) ? sanitize_key((string) wp_unslash($_POST['cadence'])) : 'off';
    if (!in_array($pref, ['off', 'daily', 'weekly'], true)) {
        wp_send_json_error(['message' => __('Invalid cadence.', 'default')], 400);
    }
    update_user_meta($uid, 'hw_email_chapter_digest', $pref);
    wp_send_json_success(['cadence' => $pref]);
});

add_action('wp_ajax_hw_author_announcement_publish', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $body = isset($_POST['body']) ? trim(wp_kses_post(wp_unslash((string) $_POST['body']))) : '';

    if ($uid <= 0 || $story_id <= 0 || $body === '') {
        wp_send_json_error(['message' => __('Story and announcement text are required.', 'default')], 400);
    }
    $story = get_post($story_id);
    if (!$story instanceof WP_Post || $story->post_type !== 'story' || ((int) $story->post_author !== $uid && !user_can($uid, 'edit_others_posts'))) {
        wp_send_json_error(['message' => __('You do not own this story.', 'default')], 403);
    }

    // Enforce max 2 announcements per story per 7 days.
    $recent_ts = get_post_meta($story_id, 'hw_announcement_recent_ts', true);
    $recent_ts = is_array($recent_ts) ? array_values(array_filter(array_map('intval', $recent_ts), static function ($t) {
        return $t >= (time() - (7 * DAY_IN_SECONDS));
    })) : [];
    if (count($recent_ts) >= HW_AUTHOR_ANNOUNCEMENT_WEEKLY_CAP) {
        wp_send_json_error(['message' => sprintf(__('You can send at most %d announcements per story every 7 days.', 'default'), HW_AUTHOR_ANNOUNCEMENT_WEEKLY_CAP)], 429);
    }

    global $wpdb;
    $posts_table = function_exists('hw_table_name') ? hw_table_name('hw_social_posts') : ($wpdb->prefix . 'hw_social_posts');
    $post_id = 0;
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $posts_table)) === $posts_table) {
        $now = current_time('mysql');
        $wpdb->insert($posts_table, [
            'author_id' => $uid,
            'community_id' => 0,
            'story_id' => $story_id,
            'post_type' => 'author_announcement',
            'audience' => 'followers',
            'body' => mb_substr($body, 0, 2000),
            'status' => 'published',
            'created_at' => $now,
            'updated_at' => $now,
        ], ['%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s']);
        $post_id = (int) $wpdb->insert_id;
    }

    // Fan out in-app notification to active story followers (bounded batch).
    $notified = 0;
    $inter_table = function_exists('hw_table_name') ? hw_table_name('hw_reader_interactions') : ($wpdb->prefix . 'hw_reader_interactions');
    if (function_exists('hw_notifications_insert') && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $inter_table)) === $inter_table) {
        $follower_keys = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT reader_key FROM %i
             WHERE story_id = %d AND interaction_type = 'follow' AND reader_key LIKE %s
             LIMIT 1000",
            $inter_table,
            $story_id,
            $wpdb->esc_like('user_') . '%'
        ));
        $story_title = (string) get_the_title($story_id);
        $story_url = (string) get_permalink($story_id);
        foreach ((array) $follower_keys as $rk) {
            $fid = absint(substr((string) $rk, 5));
            if ($fid <= 0 || $fid === $uid) {
                continue;
            }
            hw_notifications_insert(
                (string) $rk,
                'author_announcement',
                (int) $story_id,
                0,
                [
                    'title' => sprintf(
                        /* translators: 1: story title, 2: short announcement excerpt */
                        __('Announcement from %1$s: %2$s', 'default'),
                        $story_title,
                        wp_trim_words(wp_strip_all_tags($body), 16, '…')
                    ),
                    'url' => $story_url,
                    'post_id' => (int) $post_id,
                ]
            );
            $notified++;
        }
    }

    $recent_ts[] = time();
    update_post_meta($story_id, 'hw_announcement_recent_ts', $recent_ts);

    wp_send_json_success([
        'post_id' => $post_id,
        'notified' => $notified,
    ]);
});
