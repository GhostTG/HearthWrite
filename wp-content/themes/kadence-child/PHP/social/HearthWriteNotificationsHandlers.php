<?php
/**
 * Split module from HearthWriteNotifications.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_hw_notifications_mark_read', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    global $wpdb;
    $t = hw_notifications_table();
    $key = 'user_' . get_current_user_id();
    $item_id = isset($_POST['id']) ? absint($_POST['id']) : (isset($_POST['notification_id']) ? absint($_POST['notification_id']) : 0);
    if ($item_id > 0) {
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET read_at = %s WHERE id = %d AND reader_key = %s AND read_at IS NULL",
            $t,
            current_time('mysql'),
            $item_id,
            $key
        ));
        hw_notifications_invalidate_unread_cache($key);
        $unread = function_exists('hw_notifications_unread_count') ? hw_notifications_unread_count($key) : 0;
        wp_send_json_success(['unread' => $unread, 'marked_id' => $item_id]);
    }
    $wpdb->query($wpdb->prepare(
        "UPDATE %i SET read_at=%s WHERE reader_key=%s AND read_at IS NULL",
        $t,
        current_time('mysql'),
        $key
    ));
    hw_notifications_invalidate_unread_cache($key);
    wp_send_json_success(['unread' => 0]);
});

add_action('wp_ajax_hw_notifications_save_prefs', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $raw = isset($_POST['prefs']) ? sanitize_text_field(wp_unslash((string) $_POST['prefs'])) : '';
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        $input = is_array($decoded) ? $decoded : [];
    } else {
        $input = [];
        foreach (hw_notifications_pref_catalog() as $key => $def) {
            $input[$key] = !empty($_POST[$key]);
        }
    }
    $prefs = hw_notifications_save_user_prefs(get_current_user_id(), $input);
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log(get_current_user_id(), 'notifications_prefs_save', []);
    }
    wp_send_json_success(['prefs' => $prefs]);
});

if (!function_exists('hw_notifications_followed_story_prefs')) {
    /**
     * Collect global Story Digest settings + per-story alert cadences for a logged-in reader.
     *
     * @return array{digest_cadence:string,allow_author_email_export:bool,stories:list<array<string,mixed>>}
     */
    function hw_notifications_followed_story_prefs(int $user_id): array {
        $digest = function_exists('hw_digest_user_cadence')
            ? hw_digest_user_cadence($user_id)
            : sanitize_key((string) get_user_meta($user_id, 'hw_email_chapter_digest', true));
        if (!in_array($digest, ['daily', 'weekly', 'off'], true)) {
            $digest = 'off';
        }
        $allow_export = (string) get_user_meta($user_id, 'hw_allow_author_email_export', true) === '1';

        $stories = [];
        global $wpdb;
        $table = function_exists('hw_table_name') ? hw_table_name('hw_reader_interactions') : ($wpdb->prefix . 'hw_reader_interactions');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if ($exists && $user_id > 0) {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT story_id FROM %i WHERE reader_key = %s AND interaction_type = 'follow' ORDER BY created_at DESC LIMIT 200",
                $table,
                'user_' . $user_id
            ));
            foreach ((array) $ids as $raw_id) {
                $sid = absint($raw_id);
                if ($sid <= 0) {
                    continue;
                }
                $post = get_post($sid);
                if (!$post instanceof WP_Post || $post->post_type !== 'story' || !in_array($post->post_status, ['publish', 'private'], true)) {
                    continue;
                }
                $cover = '';
                if (function_exists('hw_ad_resolve_story_cover')) {
                    $resolved = hw_ad_resolve_story_cover($sid);
                    if (is_array($resolved) && !empty($resolved['url'])) {
                        $cover = (string) $resolved['url'];
                    }
                }
                if ($cover === '' && has_post_thumbnail($sid)) {
                    $cover = (string) get_the_post_thumbnail_url($sid, 'medium');
                }
                $title = function_exists('hw_plain_display_text')
                    ? hw_plain_display_text(get_the_title($post))
                    : html_entity_decode(wp_strip_all_tags((string) $post->post_title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $stories[] = [
                    'id' => $sid,
                    'title' => $title,
                    'url' => (string) get_permalink($post),
                    'author' => (string) get_the_author_meta('display_name', (int) $post->post_author),
                    'cover_url' => $cover,
                    'mode' => function_exists('hw_story_notify_cadence_for_user')
                        ? hw_story_notify_cadence_for_user($user_id, $sid)
                        : 'instant',
                ];
            }
        }

        return [
            'digest_cadence' => $digest,
            'allow_author_email_export' => $allow_export,
            'stories' => $stories,
        ];
    }
}

add_action('rest_api_init', static function () {
    $auth_check = static function (WP_REST_Request $req) {
        if (!is_user_logged_in()) {
            return false;
        }
        $wp_nonce = (string) $req->get_header('X-WP-Nonce');
        if ($wp_nonce !== '' && wp_verify_nonce($wp_nonce, 'wp_rest')) {
            return true;
        }
        $nonce = (string) ($req->get_header('X-HW-Nonce') ?: $req->get_param('nonce'));
        return $nonce !== '' && (bool) wp_verify_nonce($nonce, 'hw_story_nonce');
    };

    register_rest_route('hearthwrite/v1', '/story-notify-prefs', [
        'methods' => 'GET',
        'permission_callback' => $auth_check,
        'callback' => static function () {
            return rest_ensure_response(hw_notifications_followed_story_prefs(get_current_user_id()));
        },
    ]);

    register_rest_route('hearthwrite/v1', '/story-notify-pref', [
        'methods' => 'POST',
        'permission_callback' => $auth_check,
        'callback' => static function (WP_REST_Request $req) {
            $story_id = absint($req->get_param('story_id'));
            if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
                return new WP_Error('invalid_story', __('Invalid story.', 'default'), ['status' => 400]);
            }
            if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('story_notify_pref', 30, 60)) {
                return new WP_Error('rate_limited', __('Too many requests; try again shortly.', 'default'), ['status' => 429]);
            }
            $mode = sanitize_key((string) $req->get_param('mode'));
            $saved = hw_story_save_notify_cadence_for_user(get_current_user_id(), $story_id, $mode);
            return rest_ensure_response([
                'story_id' => $story_id,
                'mode' => $saved,
                'label' => hw_story_notify_cadence_label($saved),
            ]);
        },
    ]);
});

if (!function_exists('hw_notifications_resolve_story_delivery')) {
    /**
     * Single source of truth for per-story chapter notification + email delivery.
     *
     * @param int        $user_id
     * @param int        $story_id
     * @param array|null $overrides Optional overrides for unit tests: ['story_cadence', 'email_enabled', 'digest_cadence']
     * @return array{inapp:bool,email_mode:string,story_cadence:string}
     */
    function hw_notifications_resolve_story_delivery($user_id, $story_id, ?array $overrides = null) {
        $user_id = absint($user_id);
        $story_id = absint($story_id);
        $story_cadence = (is_array($overrides) && array_key_exists('story_cadence', $overrides))
            ? sanitize_key((string) $overrides['story_cadence'])
            : (function_exists('hw_story_notify_cadence_for_user') ? hw_story_notify_cadence_for_user($user_id, $story_id) : 'instant');
        if (!in_array($story_cadence, ['instant', 'digest', 'mute'], true)) {
            $story_cadence = 'instant';
        }
        if ($story_cadence === 'mute') {
            return ['inapp' => false, 'email_mode' => 'none', 'story_cadence' => 'mute'];
        }
        if (is_array($overrides) && array_key_exists('email_enabled', $overrides)) {
            $email_enabled = !empty($overrides['email_enabled']);
        } else {
            $opt = $user_id > 0 ? get_user_meta($user_id, 'hw_email_new_chapter', true) : '0';
            $email_enabled = ($opt !== '0' && $opt !== 0 && $opt !== false);
        }
        $digest_cadence = (is_array($overrides) && array_key_exists('digest_cadence', $overrides))
            ? sanitize_key((string) $overrides['digest_cadence'])
            : ($user_id > 0 ? sanitize_key((string) get_user_meta($user_id, 'hw_email_chapter_digest', true)) : 'off');
        if (!in_array($digest_cadence, ['off', 'daily', 'weekly'], true)) {
            $digest_cadence = 'off';
        }
        if ($story_cadence === 'digest') {
            $mode = $email_enabled ? ($digest_cadence === 'daily' ? 'daily' : 'weekly') : 'none';
            return ['inapp' => false, 'email_mode' => $mode, 'story_cadence' => 'digest'];
        }
        if (!$email_enabled) {
            return ['inapp' => true, 'email_mode' => 'none', 'story_cadence' => 'instant'];
        }
        if ($digest_cadence === 'daily' || $digest_cadence === 'weekly') {
            return ['inapp' => true, 'email_mode' => $digest_cadence, 'story_cadence' => 'instant'];
        }
        return ['inapp' => true, 'email_mode' => 'instant', 'story_cadence' => 'instant'];
    }
}

if (!function_exists('hw_notifications_chapter_already_emailed')) {
    function hw_notifications_chapter_already_emailed($user_id, $chapter_id): bool {
        $user_id = absint($user_id);
        $chapter_id = absint($chapter_id);
        if ($user_id <= 0 || $chapter_id <= 0) {
            return false;
        }
        $sent = get_user_meta($user_id, 'hw_emailed_chapter_ids', true);
        return is_array($sent) && isset($sent[(string) $chapter_id]);
    }
}

if (!function_exists('hw_notifications_mark_chapter_emailed')) {
    /**
     * @param int       $user_id
     * @param list<int> $chapter_ids
     * @return void
     */
    function hw_notifications_mark_chapter_emailed($user_id, array $chapter_ids) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || $chapter_ids === []) {
            return;
        }
        $sent = get_user_meta($user_id, 'hw_emailed_chapter_ids', true);
        if (!is_array($sent)) {
            $sent = [];
        }
        $now = time();
        $cutoff = $now - (21 * DAY_IN_SECONDS);
        foreach ($sent as $cid => $ts) {
            if ((int) $ts < $cutoff) {
                unset($sent[$cid]);
            }
        }
        foreach ($chapter_ids as $cid) {
            $cid = absint($cid);
            if ($cid > 0) {
                $sent[(string) $cid] = $now;
            }
        }
        if (count($sent) > 200) {
            asort($sent);
            $sent = array_slice($sent, -200, null, true);
        }
        update_user_meta($user_id, 'hw_emailed_chapter_ids', $sent);
    }
}

if (!function_exists('hw_notifications_flush_weekly_chapter_digests')) {
    /** Delegates to the single unified chapter digest pipeline (deduplicated + HMAC unsubscribe). */
    function hw_notifications_flush_weekly_chapter_digests() {
        if (function_exists('hw_chapter_digest_send_batch')) {
            hw_chapter_digest_send_batch('weekly');
        }
    }
}
add_action('hw_community_weekly_digest', 'hw_notifications_flush_weekly_chapter_digests', 20);

if (!function_exists('hw_notifications_maybe_email_new_chapter')) {
    function hw_notifications_maybe_email_new_chapter($user_id, $story_title, $chapter_title, $url, $chapter_id = 0) {
        $user_id = absint($user_id);
        $chapter_id = absint($chapter_id);
        $user = get_user_by('id', $user_id);
        if (!$user || !$user->user_email) {
            return false;
        }
        $opt = get_user_meta($user_id, 'hw_email_new_chapter', true);
        if ($opt === '0' || $opt === 0) {
            return false;
        }
        if ($chapter_id > 0 && hw_notifications_chapter_already_emailed($user_id, $chapter_id)) {
            return false;
        }
        $day_key = 'hw_email_nc_' . $user_id . '_' . gmdate('Ymd');
        $sent = (int) get_transient($day_key);
        if ($sent >= 8) {
            return false;
        }
        set_transient($day_key, $sent + 1, DAY_IN_SECONDS);
        $unsub = function_exists('hw_chapter_digest_unsub_url')
            ? hw_chapter_digest_unsub_url($user_id)
            : home_url('/settings/#notifications');
        $subject = sprintf('[%s] New chapter: %s', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), $chapter_title);
        $body = "A story you follow published a new chapter.\n\n"
            . "Story: {$story_title}\n"
            . "Chapter: {$chapter_title}\n"
            . "{$url}\n\n"
            . "Manage alerts or unsubscribe in one click: {$unsub}\n";
        $headers = [
            'List-Unsubscribe: <' . $unsub . '>',
            'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
        ];
        $ok = (bool) wp_mail($user->user_email, $subject, $body, $headers);
        if ($ok && $chapter_id > 0) {
            hw_notifications_mark_chapter_emailed($user_id, [$chapter_id]);
        }
        return $ok;
    }
}

if (!function_exists('hw_notifications_fanout_chapter_publish')) {
    /**
     * Process one keyset-paginated chunk of followers for a published chapter (no 500-follower cap).
     *
     * @param int $chapter_id
     * @param int $chunk_size
     * @param int $after_id
     * @return array{processed:int,last_id:int,has_more:bool}
     */
    function hw_notifications_fanout_chapter_publish($chapter_id, $chunk_size = 250, $after_id = 0) {
        $chapter_id = absint($chapter_id);
        $chunk_size = max(1, min(500, (int) $chunk_size));
        $after_id = max(0, (int) $after_id);
        if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter' || get_post_status($chapter_id) !== 'publish') {
            return ['processed' => 0, 'last_id' => $after_id, 'has_more' => false];
        }
        $story_id = function_exists('hw_chapter_get_story_id')
            ? absint(hw_chapter_get_story_id($chapter_id))
            : absint(get_post_meta($chapter_id, 'story', true));
        if ($story_id <= 0 || !function_exists('hw_table_name')) {
            return ['processed' => 0, 'last_id' => $after_id, 'has_more' => false];
        }
        global $wpdb;
        $tbl = hw_table_name('hw_reader_interactions');
        $tbl_ok = function_exists('hw_table_exists')
            ? hw_table_exists($tbl)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$tbl_ok) {
            return ['processed' => 0, 'last_id' => $after_id, 'has_more' => false];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, reader_key FROM %i
             WHERE story_id = %d AND interaction_type = 'follow' AND id > %d
             ORDER BY id ASC
             LIMIT %d",
            $tbl,
            $story_id,
            $after_id,
            $chunk_size
        ), ARRAY_A);
        if (empty($rows)) {
            return ['processed' => 0, 'last_id' => $after_id, 'has_more' => false];
        }
        $title = (string) get_the_title($chapter_id);
        $story_title = (string) get_the_title($story_id);
        $url = (string) get_permalink($chapter_id);
        $author_id = (int) get_post_field('post_author', $story_id);
        $processed = 0;
        $last_id = $after_id;

        foreach ($rows as $row) {
            $last_id = max($last_id, (int) ($row['id'] ?? 0));
            $rk = (string) ($row['reader_key'] ?? '');
            if ($rk === '') {
                continue;
            }
            $uid = (strpos($rk, 'user_') === 0) ? absint(substr($rk, 5)) : 0;
            if ($uid > 0 && $uid === $author_id) {
                continue;
            }
            if ($uid > 0) {
                $delivery = hw_notifications_resolve_story_delivery($uid, $story_id);
                if ($delivery['story_cadence'] === 'mute') {
                    continue;
                }
                if ($delivery['story_cadence'] === 'digest') {
                    if (function_exists('hw_notifications_queue_weekly_chapter_digest')) {
                        hw_notifications_queue_weekly_chapter_digest($uid, $story_id, $chapter_id, $story_title, $title, $url);
                    }
                    $processed++;
                    continue;
                }
                if ($delivery['inapp']) {
                    hw_notifications_insert($rk, 'chapter_publish', $story_id, $chapter_id, [
                        'title' => $title,
                        'story_title' => $story_title,
                        'url' => $url,
                    ]);
                }
                if ($delivery['email_mode'] === 'instant') {
                    hw_notifications_maybe_email_new_chapter($uid, $story_title, $title, $url, $chapter_id);
                }
                $processed++;
            } else {
                hw_notifications_insert($rk, 'chapter_publish', $story_id, $chapter_id, [
                    'title' => $title,
                    'story_title' => $story_title,
                    'url' => $url,
                ]);
                $processed++;
            }
        }
        return [
            'processed' => $processed,
            'last_id' => $last_id,
            'has_more' => count($rows) >= $chunk_size,
        ];
    }
}

if (!function_exists('hw_notifications_enqueue_chapter_fanout')) {
    /** Enqueue published chapter for async chunked follower fanout (keeps publish HTTP <50ms). */
    function hw_notifications_enqueue_chapter_fanout($chapter_id): bool {
        $chapter_id = absint($chapter_id);
        if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter') {
            return false;
        }
        $story_id = function_exists('hw_chapter_get_story_id')
            ? absint(hw_chapter_get_story_id($chapter_id))
            : absint(get_post_meta($chapter_id, 'story', true));
        if ($story_id <= 0) {
            return false;
        }
        $queue = get_option('hw_chapter_fanout_queue_v1', []);
        if (!is_array($queue)) {
            $queue = [];
        }
        foreach ($queue as $job) {
            if (is_array($job) && (int) ($job['chapter_id'] ?? 0) === $chapter_id) {
                return true;
            }
        }
        $queue[] = [
            'chapter_id' => $chapter_id,
            'story_id' => $story_id,
            'after_id' => 0,
            'enqueued_at' => time(),
        ];
        if (count($queue) > 200) {
            $queue = array_slice($queue, -200);
        }
        update_option('hw_chapter_fanout_queue_v1', $queue, false);
        if (!wp_next_scheduled('hw_notifications_process_fanout_queue')) {
            wp_schedule_single_event(time(), 'hw_notifications_process_fanout_queue');
        }
        return true;
    }
}

if (!function_exists('hw_notifications_process_fanout_queue')) {
    /** Background WP-Cron worker draining chapter publish fanout in chunks of 250 followers. */
    function hw_notifications_process_fanout_queue(): int {
        if (get_transient('hw_chapter_fanout_lock')) {
            return 0;
        }
        set_transient('hw_chapter_fanout_lock', 1, 55);
        $total_processed = 0;
        try {
            $queue = get_option('hw_chapter_fanout_queue_v1', []);
            if (!is_array($queue) || $queue === []) {
                return 0;
            }
            $job = array_shift($queue);
            if (!is_array($job)) {
                update_option('hw_chapter_fanout_queue_v1', array_values($queue), false);
                return 0;
            }
            $cid = absint($job['chapter_id'] ?? 0);
            $after_id = max(0, (int) ($job['after_id'] ?? 0));
            $res = hw_notifications_fanout_chapter_publish($cid, 250, $after_id);
            $total_processed = (int) ($res['processed'] ?? 0);
            if (!empty($res['has_more'])) {
                $job['after_id'] = (int) ($res['last_id'] ?? $after_id);
                array_unshift($queue, $job);
            }
            update_option('hw_chapter_fanout_queue_v1', array_values($queue), false);
            if ($queue !== [] && !wp_next_scheduled('hw_notifications_process_fanout_queue')) {
                wp_schedule_single_event(time() + 2, 'hw_notifications_process_fanout_queue');
            }
        } finally {
            delete_transient('hw_chapter_fanout_lock');
        }
        return $total_processed;
    }
}
add_action('hw_notifications_process_fanout_queue', 'hw_notifications_process_fanout_queue');

add_action('transition_post_status', static function ($new, $old, $post) {
    if (!$post instanceof WP_Post || $post->post_type !== 'chapter') {
        return;
    }
    if ($new === 'publish' && $old !== 'publish') {
        hw_notifications_enqueue_chapter_fanout((int) $post->ID);
    }
}, 20, 3);

