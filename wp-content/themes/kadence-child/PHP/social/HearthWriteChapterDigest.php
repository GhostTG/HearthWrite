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

if (!defined('HW_AUTHOR_ANNOUNCEMENT_EMAIL_QUEUE_OPTION')) {
    define('HW_AUTHOR_ANNOUNCEMENT_EMAIL_QUEUE_OPTION', 'hw_author_announcement_email_queue_v1');
}

if (!function_exists('hw_digest_user_cadence')) {
    /**
     * Normalized reader chapter-digest cadence ('off' | 'daily' | 'weekly').
     */
    function hw_digest_user_cadence(int $user_id): string {
        if ($user_id <= 0) {
            return 'off';
        }
        $raw = sanitize_key((string) get_user_meta($user_id, 'hw_email_chapter_digest', true));
        return in_array($raw, ['off', 'daily', 'weekly'], true) ? $raw : 'off';
    }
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
    update_user_meta($uid, 'hw_email_new_chapter', '0');
    wp_die(
        esc_html__('You have been unsubscribed from HearthWrite chapter email notifications and digests. You can re-enable them anytime in Account Settings.', 'default'),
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
     * Unified batched chapter-drop digest dispatcher for 'daily' | 'weekly'.
     *
     * Respects per-story cadence (`mute` / `digest` / `instant`) from
     * `hw_notifications_resolve_story_delivery()`, drains per-story queued
     * weekly digest items into a single bundled in-app notification + email,
     * deduplicates against already-emailed chapters, and always appends an
     * HMAC-signed one-click unsubscribe link.
     *
     * @param string $cadence
     * @return int Emails dispatched.
     */
    function hw_chapter_digest_send_batch(string $cadence = 'weekly'): int {
        if (!in_array($cadence, ['daily', 'weekly'], true)) {
            return 0;
        }
        $lock_key = 'hw_chapter_digest_lock_' . $cadence;
        if (get_transient($lock_key)) {
            return 0;
        }
        set_transient($lock_key, 1, 5 * MINUTE_IN_SECONDS);

        $sent = 0;
        try {
            $window_secs = ($cadence === 'daily') ? DAY_IN_SECONDS : (7 * DAY_IN_SECONDS);
            $since = time() - $window_secs;
            $queue = get_option(HW_CHAPTER_DIGEST_QUEUE_OPTION, []);
            $recent_by_story = [];
            if (is_array($queue)) {
                foreach ($queue as $item) {
                    if (!is_array($item) || (int) ($item['ts'] ?? 0) < $since) {
                        continue;
                    }
                    $sid = absint($item['story_id'] ?? 0);
                    $cid = absint($item['chapter_id'] ?? 0);
                    if ($sid > 0 && $cid > 0 && get_post_status($cid) === 'publish') {
                        $recent_by_story[$sid][$cid] = [
                            'chapter_id' => $cid,
                            'story_id' => $sid,
                            'title' => (string) ($item['title'] ?? get_the_title($cid)),
                            'url' => (string) get_permalink($cid),
                        ];
                    }
                }
            }

            global $wpdb;
            $inter_table = function_exists('hw_table_name') ? hw_table_name('hw_reader_interactions') : ($wpdb->prefix . 'hw_reader_interactions');
            $has_inter = function_exists('hw_table_exists')
                ? hw_table_exists($inter_table)
                : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $inter_table)) === $inter_table);

            // Candidate users: global digest subscribers for this cadence, PLUS (for weekly) users with per-story digest queues.
            $user_map = [];
            $global_users = get_users([
                'meta_key' => 'hw_email_chapter_digest',
                'meta_value' => $cadence,
                'fields' => ['ID', 'user_email', 'display_name'],
                'number' => 500,
            ]);
            foreach ($global_users as $u) {
                $uid = absint($u->ID ?? 0);
                if ($uid > 0) {
                    $user_map[$uid] = $u;
                }
            }
            if ($cadence === 'weekly') {
                $per_story_users = get_users([
                    'meta_key' => 'hw_weekly_chapter_digest_queue',
                    'fields' => ['ID', 'user_email', 'display_name'],
                    'number' => 500,
                ]);
                foreach ($per_story_users as $u) {
                    $uid = absint($u->ID ?? 0);
                    if ($uid > 0 && !isset($user_map[$uid])) {
                        $user_map[$uid] = $u;
                    }
                }
            }
            if (empty($user_map)) {
                return 0;
            }

            $story_ids = array_keys($recent_by_story);
            $in = $story_ids !== [] ? implode(',', array_fill(0, count($story_ids), '%d')) : '';

            foreach ($user_map as $uid => $user) {
                $email = sanitize_email((string) ($user->user_email ?? ''));
                $reader_key = 'user_' . $uid;

                // Drain any per-story 'digest' queued chapters for weekly cadence.
                $per_story_queued = [];
                if ($cadence === 'weekly') {
                    $raw_q = get_user_meta($uid, 'hw_weekly_chapter_digest_queue', true);
                    if (is_array($raw_q) && $raw_q !== []) {
                        delete_user_meta($uid, 'hw_weekly_chapter_digest_queue');
                        $per_story_queued = $raw_q;
                    }
                }

                // Collect eligible chapters by story from both followed recent chapters and per-story digest queue.
                $chapters_for_email = []; // [story_id => [chapter_id => item]]
                $inapp_digest_items = [];

                foreach ($per_story_queued as $qitem) {
                    $qsid = absint($qitem['story_id'] ?? 0);
                    $qcid = absint($qitem['chapter_id'] ?? 0);
                    if ($qsid <= 0 || $qcid <= 0) {
                        continue;
                    }
                    $delivery = function_exists('hw_notifications_resolve_story_delivery')
                        ? hw_notifications_resolve_story_delivery($uid, $qsid)
                        : ['inapp' => false, 'email_mode' => 'weekly', 'story_cadence' => 'digest'];
                    if ($delivery['story_cadence'] === 'mute') {
                        continue;
                    }
                    $inapp_digest_items[$qcid] = [
                        'story_id' => $qsid,
                        'chapter_id' => $qcid,
                        'story_title' => (string) ($qitem['story_title'] ?? get_the_title($qsid)),
                        'title' => (string) ($qitem['chapter_title'] ?? get_the_title($qcid)),
                        'url' => (string) ($qitem['url'] ?? get_permalink($qcid)),
                    ];
                    if ($delivery['email_mode'] === $cadence) {
                        $chapters_for_email[$qsid][$qcid] = $inapp_digest_items[$qcid];
                    }
                }

                if ($has_inter && $story_ids !== []) {
                    $params = array_merge([$inter_table, $reader_key], $story_ids);
                    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                    $followed = $wpdb->get_col($wpdb->prepare(
                        "SELECT DISTINCT story_id FROM %i
                         WHERE reader_key = %s AND interaction_type = 'follow' AND story_id IN ({$in})",
                        $params
                    ));
                    // phpcs:enable
                    foreach ((array) $followed as $fsid) {
                        $fsid = absint($fsid);
                        if ($fsid <= 0 || empty($recent_by_story[$fsid])) {
                            continue;
                        }
                        $delivery = function_exists('hw_notifications_resolve_story_delivery')
                            ? hw_notifications_resolve_story_delivery($uid, $fsid)
                            : ['inapp' => true, 'email_mode' => $cadence, 'story_cadence' => 'instant'];
                        if ($delivery['story_cadence'] === 'mute' || $delivery['email_mode'] !== $cadence) {
                            continue;
                        }
                        foreach ($recent_by_story[$fsid] as $cid => $ch) {
                            $chapters_for_email[$fsid][$cid] = $ch;
                        }
                    }
                }

                // Emit one bundled in-app notification for per-story 'digest' stories (weekly).
                if ($inapp_digest_items !== [] && function_exists('hw_notifications_insert')) {
                    $first = reset($inapp_digest_items);
                    $story_names = [];
                    foreach ($inapp_digest_items as $di) {
                        $st = trim((string) ($di['story_title'] ?? ''));
                        if ($st !== '') {
                            $story_names[$st] = true;
                        }
                    }
                    $cnt = count($inapp_digest_items);
                    hw_notifications_insert(
                        $reader_key,
                        'chapter_publish',
                        (int) ($first['story_id'] ?? 0),
                        (int) ($first['chapter_id'] ?? 0),
                        [
                            'title' => sprintf(_n('%d new chapter in your weekly digest', '%d new chapters in your weekly digest', $cnt, 'default'), $cnt),
                            'story_title' => $story_names !== [] ? implode(', ', array_slice(array_keys($story_names), 0, 3)) : __('Followed stories', 'default'),
                            'url' => home_url('/library/'),
                        ]
                    );
                }

                if ($email === '' || $chapters_for_email === []) {
                    continue;
                }

                // Filter out any chapters already emailed to this user (prevents duplicate instant + digest emails).
                $emailed_cids = [];
                $lines = [];
                $lines[] = sprintf(__('Hi %s,', 'default'), (string) ($user->display_name ?: __('Reader', 'default')));
                $lines[] = '';
                $lines[] = __('New chapters dropped from stories you follow on HearthWrite:', 'default');
                $lines[] = '';
                $included_any = false;
                foreach ($chapters_for_email as $fsid => $chs) {
                    $fresh = [];
                    foreach ($chs as $cid => $ch) {
                        if (function_exists('hw_notifications_chapter_already_emailed') && hw_notifications_chapter_already_emailed($uid, (int) $cid)) {
                            continue;
                        }
                        $fresh[(int) $cid] = $ch;
                    }
                    if ($fresh === []) {
                        continue;
                    }
                    $included_any = true;
                    $lines[] = '• ' . get_the_title($fsid);
                    foreach (array_slice($fresh, 0, 5, true) as $cid => $ch) {
                        $lines[] = '  - ' . (string) ($ch['title'] ?? '') . ': ' . (string) ($ch['url'] ?? get_permalink($cid));
                        $emailed_cids[] = (int) $cid;
                    }
                }
                if (!$included_any) {
                    continue;
                }
                $unsub = hw_chapter_digest_unsub_url($uid);
                $lines[] = '';
                $lines[] = __('Open your Library:', 'default') . ' ' . home_url('/library/');
                $lines[] = __('Manage or unsubscribe in one click:', 'default') . ' ' . $unsub;

                $subject = ($cadence === 'daily')
                    ? __('Your daily HearthWrite chapter updates', 'default')
                    : __('Your weekly HearthWrite chapter digest', 'default');
                $headers = [
                    'List-Unsubscribe: <' . $unsub . '>',
                    'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
                ];

                if (wp_mail($email, $subject, implode("\n", $lines), $headers)) {
                    $sent++;
                    if (function_exists('hw_notifications_mark_chapter_emailed')) {
                        hw_notifications_mark_chapter_emailed($uid, $emailed_cids);
                    }
                }
            }
        } finally {
            delete_transient($lock_key);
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
   2. AUTHOR ANNOUNCEMENTS (REUSES hw_social_posts + hw_notifications
      + OPTIONAL GATED WP-CRON EMAIL FAN-OUT)
============================================================ */

if (!function_exists('hw_author_announcement_collect_followers')) {
    /**
     * Collect deduplicated WordPress user IDs following one story or all stories of an author.
     *
     * @param int   $author_id
     * @param int[] $story_ids
     * @return int[]
     */
    function hw_author_announcement_collect_followers(int $author_id, array $story_ids): array {
        $story_ids = array_values(array_unique(array_filter(array_map('absint', $story_ids))));
        if ($story_ids === []) {
            return [];
        }
        global $wpdb;
        $inter_table = function_exists('hw_table_name') ? hw_table_name('hw_reader_interactions') : ($wpdb->prefix . 'hw_reader_interactions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $inter_table)) !== $inter_table) {
            return [];
        }
        $in = implode(',', array_fill(0, count($story_ids), '%d'));
        $params = array_merge([$inter_table], $story_ids, [$wpdb->esc_like('user_') . '%']);
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $follower_keys = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT reader_key FROM %i
             WHERE story_id IN ({$in}) AND interaction_type = 'follow' AND reader_key LIKE %s
             LIMIT 1000",
            $params
        ));
        // phpcs:enable
        $uids = [];
        foreach ((array) $follower_keys as $rk) {
            $fid = absint(substr((string) $rk, 5));
            if ($fid > 0 && $fid !== $author_id) {
                $uids[$fid] = $fid;
            }
        }
        return array_values($uids);
    }
}

if (!function_exists('hw_author_announcement_enqueue_email_batch')) {
    /**
     * Queue opted-in followers for batched WP-Cron email delivery when site email dispatch is enabled.
     *
     * @param int[]  $follower_ids
     * @return int Number of opted-in recipients queued.
     */
    function hw_author_announcement_enqueue_email_batch(
        int $author_id,
        int $story_id,
        string $subject,
        string $body,
        string $story_url,
        array $follower_ids
    ): int {
        if (!function_exists('hw_creator_email_dispatch_enabled') || !hw_creator_email_dispatch_enabled()) {
            return 0;
        }
        $opted_in = [];
        foreach ($follower_ids as $fid) {
            $fid = absint($fid);
            if ($fid <= 0 || $fid === $author_id) {
                continue;
            }
            if (hw_digest_user_cadence($fid) === 'off') {
                continue;
            }
            $opted_in[$fid] = $fid;
        }
        if ($opted_in === []) {
            return 0;
        }

        $queue = get_option(HW_AUTHOR_ANNOUNCEMENT_EMAIL_QUEUE_OPTION, []);
        if (!is_array($queue)) {
            $queue = [];
        }
        $queue[] = [
            'author_id' => $author_id,
            'story_id' => $story_id,
            'subject' => mb_substr(trim(wp_strip_all_tags($subject)), 0, 160),
            'body' => mb_substr(trim(wp_strip_all_tags($body)), 0, 2000),
            'story_url' => esc_url_raw($story_url),
            'recipient_ids' => array_values($opted_in),
            'created_at' => time(),
        ];
        update_option(HW_AUTHOR_ANNOUNCEMENT_EMAIL_QUEUE_OPTION, array_slice($queue, -50), false);

        if (!wp_next_scheduled('hw_author_announcement_email_batch_event')) {
            wp_schedule_single_event(time() + 10, 'hw_author_announcement_email_batch_event');
        }
        return count($opted_in);
    }
}

if (!function_exists('hw_author_announcement_process_email_batch')) {
    /**
     * Drain up to `$batch_size` queued author announcement emails with HMAC one-click unsubscribe.
     *
     * @return int Emails sent in this batch.
     */
    function hw_author_announcement_process_email_batch(int $batch_size = 50): int {
        if (!function_exists('hw_creator_email_dispatch_enabled') || !hw_creator_email_dispatch_enabled()) {
            return 0;
        }
        $lock_key = 'hw_author_announcement_email_lock';
        if (get_transient($lock_key)) {
            return 0;
        }
        set_transient($lock_key, 1, 5 * MINUTE_IN_SECONDS);

        $sent = 0;
        try {
            $queue = get_option(HW_AUTHOR_ANNOUNCEMENT_EMAIL_QUEUE_OPTION, []);
            if (!is_array($queue) || $queue === []) {
                return 0;
            }
            $batch_size = max(1, min(200, $batch_size));
            $remaining_jobs = [];
            $budget = $batch_size;

            foreach ($queue as $job) {
                if (!is_array($job) || empty($job['recipient_ids']) || !is_array($job['recipient_ids'])) {
                    continue;
                }
                if ($budget <= 0) {
                    $remaining_jobs[] = $job;
                    continue;
                }

                $recipients = array_values(array_filter(array_map('absint', $job['recipient_ids'])));
                $chunk = array_splice($recipients, 0, $budget);
                $budget -= count($chunk);

                $author_name = (string) get_the_author_meta('display_name', (int) ($job['author_id'] ?? 0));
                $subject = trim((string) ($job['subject'] ?? ''));
                if ($subject === '') {
                    $subject = sprintf(__('Announcement from %s', 'default'), $author_name !== '' ? $author_name : __('HearthWrite', 'default'));
                }
                $body_text = trim((string) ($job['body'] ?? ''));
                $story_url = (string) ($job['story_url'] ?? home_url('/library/'));

                foreach ($chunk as $fid) {
                    if (hw_digest_user_cadence($fid) === 'off') {
                        continue;
                    }
                    $user = get_userdata($fid);
                    if (!$user) {
                        continue;
                    }
                    $email = sanitize_email((string) $user->user_email);
                    if ($email === '') {
                        continue;
                    }
                    $unsub = hw_chapter_digest_unsub_url($fid);
                    $lines = [
                        sprintf(__('Hi %s,', 'default'), (string) ($user->display_name ?: __('Reader', 'default'))),
                        '',
                        $body_text,
                        '',
                        __('Read on HearthWrite:', 'default') . ' ' . ($story_url !== '' ? $story_url : home_url('/library/')),
                        __('Manage or unsubscribe in one click:', 'default') . ' ' . $unsub,
                    ];
                    $headers = [
                        'List-Unsubscribe: <' . $unsub . '>',
                        'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
                    ];
                    if (wp_mail($email, $subject, implode("\n", $lines), $headers)) {
                        $sent++;
                    }
                }

                if ($recipients !== []) {
                    $job['recipient_ids'] = $recipients;
                    $remaining_jobs[] = $job;
                }
            }

            update_option(HW_AUTHOR_ANNOUNCEMENT_EMAIL_QUEUE_OPTION, $remaining_jobs, false);
            if ($remaining_jobs !== [] && !wp_next_scheduled('hw_author_announcement_email_batch_event')) {
                wp_schedule_single_event(time() + 60, 'hw_author_announcement_email_batch_event');
            }
        } finally {
            delete_transient($lock_key);
        }

        return $sent;
    }
}

add_action('hw_author_announcement_email_batch_event', static function () {
    hw_author_announcement_process_email_batch(50);
});

add_action('wp_ajax_hw_save_chapter_digest_pref', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    if ($uid <= 0) {
        wp_send_json_error(['message' => __('Please sign in.', 'default')], 401);
    }

    $has_cadence = array_key_exists('cadence', $_POST);
    $has_export = array_key_exists('allow_author_email_export', $_POST);
    if (!$has_cadence && !$has_export) {
        wp_send_json_error(['message' => __('No preference provided.', 'default')], 400);
    }

    if ($has_cadence) {
        $pref = sanitize_key((string) wp_unslash($_POST['cadence']));
        if (!in_array($pref, ['off', 'daily', 'weekly'], true)) {
            wp_send_json_error(['message' => __('Invalid cadence.', 'default')], 400);
        }
        update_user_meta($uid, 'hw_email_chapter_digest', $pref);
    }

    if ($has_export) {
        $allow = !empty($_POST['allow_author_email_export']) && (string) $_POST['allow_author_email_export'] !== '0' ? '1' : '0';
        update_user_meta($uid, 'hw_allow_author_email_export', $allow);
    }

    wp_send_json_success([
        'cadence' => hw_digest_user_cadence($uid),
        'allow_author_email_export' => (string) get_user_meta($uid, 'hw_allow_author_email_export', true) === '1',
    ]);
});

add_action('wp_ajax_hw_author_announcement_publish', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    $uid = get_current_user_id();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    $subject = isset($_POST['subject']) ? sanitize_text_field(wp_unslash((string) $_POST['subject'])) : '';
    $body = isset($_POST['body']) ? trim(wp_kses_post(wp_unslash((string) $_POST['body']))) : '';

    if ($uid <= 0 || $body === '') {
        wp_send_json_error(['message' => __('Announcement text is required.', 'default')], 400);
    }

    $target_story_ids = [];
    $story_title = '';
    $story_url = home_url('/library/');

    if ($story_id > 0) {
        $story = get_post($story_id);
        if (!$story instanceof WP_Post || $story->post_type !== 'story' || ((int) $story->post_author !== $uid && !user_can($uid, 'edit_others_posts'))) {
            wp_send_json_error(['message' => __('You do not own this story.', 'default')], 403);
        }
        $target_story_ids = [$story_id];
        $story_title = (string) get_the_title($story_id);
        $story_url = (string) get_permalink($story_id);

        // Enforce max 2 announcements per story per 7 days.
        $recent_ts = get_post_meta($story_id, 'hw_announcement_recent_ts', true);
        $recent_ts = is_array($recent_ts) ? array_values(array_filter(array_map('intval', $recent_ts), static function ($t) {
            return $t >= (time() - (7 * DAY_IN_SECONDS));
        })) : [];
        if (count($recent_ts) >= HW_AUTHOR_ANNOUNCEMENT_WEEKLY_CAP) {
            wp_send_json_error(['message' => sprintf(__('You can send at most %d announcements per story every 7 days.', 'default'), HW_AUTHOR_ANNOUNCEMENT_WEEKLY_CAP)], 429);
        }
    } else {
        $owned = get_posts([
            'post_type' => 'story',
            'author' => $uid,
            'post_status' => ['publish'],
            'posts_per_page' => 100,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $target_story_ids = array_values(array_filter(array_map('absint', (array) $owned)));
        if ($target_story_ids === []) {
            wp_send_json_error(['message' => __('Publish a story before sending an announcement.', 'default')], 400);
        }
        $story_title = (string) get_the_author_meta('display_name', $uid);
        $recent_ts = get_user_meta($uid, 'hw_announcement_all_recent_ts', true);
        $recent_ts = is_array($recent_ts) ? array_values(array_filter(array_map('intval', $recent_ts), static function ($t) {
            return $t >= (time() - (7 * DAY_IN_SECONDS));
        })) : [];
        if (count($recent_ts) >= HW_AUTHOR_ANNOUNCEMENT_WEEKLY_CAP) {
            wp_send_json_error(['message' => sprintf(__('You can send at most %d author-wide announcements every 7 days.', 'default'), HW_AUTHOR_ANNOUNCEMENT_WEEKLY_CAP)], 429);
        }
    }

    $post_body = $subject !== '' ? ($subject . "\n\n" . $body) : $body;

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
            'body' => mb_substr($post_body, 0, 2000),
            'status' => 'published',
            'created_at' => $now,
            'updated_at' => $now,
        ], ['%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s']);
        $post_id = (int) $wpdb->insert_id;
    }

    // Fan out in-app notification to deduplicated active followers.
    $follower_ids = hw_author_announcement_collect_followers($uid, $target_story_ids);
    $notified = 0;
    if (function_exists('hw_notifications_insert')) {
        $excerpt = $subject !== '' ? $subject : wp_trim_words(wp_strip_all_tags($body), 16, '…');
        foreach ($follower_ids as $fid) {
            hw_notifications_insert(
                'user_' . (int) $fid,
                'author_announcement',
                (int) $story_id,
                0,
                [
                    'title' => sprintf(
                        /* translators: 1: story or author title, 2: short announcement excerpt */
                        __('Announcement from %1$s: %2$s', 'default'),
                        $story_title !== '' ? $story_title : __('Author', 'default'),
                        $excerpt
                    ),
                    'url' => $story_url,
                    'post_id' => (int) $post_id,
                ]
            );
            $notified++;
        }
    }

    $email_subject = $subject !== ''
        ? $subject
        : sprintf(__('Announcement from %s', 'default'), $story_title !== '' ? $story_title : __('HearthWrite', 'default'));
    $dispatch_on = function_exists('hw_creator_email_dispatch_enabled') && hw_creator_email_dispatch_enabled();
    $email_queued = $dispatch_on
        ? hw_author_announcement_enqueue_email_batch($uid, $story_id, $email_subject, $body, $story_url, $follower_ids)
        : 0;

    $recent_ts[] = time();
    if ($story_id > 0) {
        update_post_meta($story_id, 'hw_announcement_recent_ts', $recent_ts);
    } else {
        update_user_meta($uid, 'hw_announcement_all_recent_ts', $recent_ts);
    }

    wp_send_json_success([
        'post_id' => $post_id,
        'notified' => $notified,
        'email_queued' => $email_queued,
        'dispatched' => $dispatch_on,
        'message' => $dispatch_on && $email_queued > 0
            ? sprintf(__('Announcement published (%1$d notified, %2$d queued for email).', 'default'), $notified, $email_queued)
            : sprintf(__('Announcement published (%d followers notified).', 'default'), $notified),
    ]);
});
