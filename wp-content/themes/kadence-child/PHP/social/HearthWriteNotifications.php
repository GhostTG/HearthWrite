<?php
/**
 * In-app notifications + optional new-chapter email.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_NOTIFICATIONS_DB_VERSION')) {
    define('HW_NOTIFICATIONS_DB_VERSION', '1.0.0');
}

if (!defined('HW_NOTIFICATIONS_UNREAD_CACHE_TTL')) {
    define('HW_NOTIFICATIONS_UNREAD_CACHE_TTL', 30);
}

if (!function_exists('hw_notifications_unread_cache_key')) {
    /**
     * Per-user/reader cache key for unread notification counts.
     *
     * @param string $reader_key
     * @return string
     */
    function hw_notifications_unread_cache_key($reader_key) {
        $reader_key = sanitize_text_field((string) $reader_key);
        if (strpos($reader_key, 'user_') === 0) {
            $uid = absint(substr($reader_key, 5));
            if ($uid > 0) {
                return 'hw_notif_unread_u_' . $uid;
            }
        }
        return 'hw_notif_unread_' . md5($reader_key);
    }
}

if (!function_exists('hw_notifications_invalidate_unread_cache')) {
    /**
     * Immediately clear cached unread notification count for a reader key or user ID.
     *
     * @param string|int $reader_key_or_user_id Reader key (e.g. 'user_42') or numeric user ID.
     */
    /**
     * @param int|string $reader_key_or_user_id
     * @return void
     */
    function hw_notifications_invalidate_unread_cache($reader_key_or_user_id) {
        if (is_int($reader_key_or_user_id) || ctype_digit((string) $reader_key_or_user_id)) {
            $uid = absint($reader_key_or_user_id);
            if ($uid <= 0) {
                return;
            }
            $reader_key = 'user_' . $uid;
        } else {
            $reader_key = sanitize_text_field((string) $reader_key_or_user_id);
            if ($reader_key === '') {
                return;
            }
        }
        $cache_key = hw_notifications_unread_cache_key($reader_key);
        wp_cache_delete($cache_key, 'hw_notifications');
        delete_transient($cache_key);
        if (strpos($reader_key, 'user_') === 0) {
            $uid = absint(substr($reader_key, 5));
            if ($uid > 0 && function_exists('hw_global_nav_invalidate_badge_cache')) {
                hw_global_nav_invalidate_badge_cache($uid, 'notifications');
            }
        }
    }
}

if (!function_exists('hw_notifications_table')) {
    function hw_notifications_table() {
        global $wpdb;
        return $wpdb->prefix . 'hw_notifications';
    }
}

if (!function_exists('hw_notifications_install')) {
    function hw_notifications_install() {
        if (get_option('hw_notifications_db_v') === HW_NOTIFICATIONS_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = hw_notifications_table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$t} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reader_key VARCHAR(191) NOT NULL,
            type VARCHAR(64) NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            chapter_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            payload LONGTEXT NULL,
            read_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_reader_created (reader_key(120), created_at),
            KEY idx_reader_unread (reader_key(120), read_at),
            KEY idx_story (story_id)
        ) {$charset};");
        update_option('hw_notifications_db_v', HW_NOTIFICATIONS_DB_VERSION, false);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_notifications_insert')) {
    function hw_notifications_insert($reader_key, $type, $story_id, $chapter_id = 0, array $payload = []) {
        global $wpdb;
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($reader_key === '') {
            return 0;
        }
        $type = sanitize_key((string) $type);
        if ($type === 'dm_message' && strpos($reader_key, 'user_') === 0) {
            $dm_uid = absint(substr($reader_key, 5));
            if ($dm_uid > 0 && function_exists('hw_global_nav_invalidate_dm_cache')) {
                hw_global_nav_invalidate_dm_cache($dm_uid);
            }
        }
        if (!hw_notifications_should_deliver($reader_key, $type)) {
            return 0;
        }
        $wpdb->insert(
            hw_notifications_table(),
            [
                'reader_key' => $reader_key,
                'type' => $type,
                'story_id' => (int) $story_id,
                'chapter_id' => (int) $chapter_id,
                'payload' => wp_json_encode($payload),
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%d', '%d', '%s', '%s']
        );
        $insert_id = (int) $wpdb->insert_id;
        if ($insert_id > 0) {
            hw_notifications_invalidate_unread_cache($reader_key);
        }
        return $insert_id;
    }
}

if (!function_exists('hw_notifications_pref_catalog')) {
    /**
     * User-facing notification preference keys.
     *
     * @return array<string, array{label:string,desc:string,section:string,inapp:bool,types?:string[]}>
     */
    function hw_notifications_pref_catalog() {
        return [
            'chapters' => [
                'label' => __('New chapters', 'default'),
                'desc' => __('Stories you follow publish a new chapter.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['chapter_publish'],
            ],
            'community' => [
                'label' => __('Community replies', 'default'),
                'desc' => __('Someone replies to a topic you started.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['community_reply'],
            ],
            'reports' => [
                'label' => __('Community reports', 'default'),
                'desc' => __('A reader reports content in your story community.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['community_report'],
            ],
            'arena' => [
                'label' => __('Weekly Prompts', 'default'),
                'desc' => __('Weekly prompts, placements, and prompt milestones.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['arena_prompt_live', 'arena_placement', 'arena_badge'],
            ],
            'badges' => [
                'label' => __('Badges & progression', 'default'),
                'desc' => __('Wanderer and Emberwright badge unlocks.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['progression_badge'],
            ],
            'jobs' => [
                'label' => __('Job Board', 'default'),
                'desc' => __('Official and peer job completions, XP, and Ember payouts.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['calling_complete', 'calling_payout'],
            ],
            'art' => [
                'label' => __('Story art', 'default'),
                'desc' => __('Fan art waiting for review, and decisions on your submissions.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['story_art_pending', 'story_art_decision'],
            ],
            'messages' => [
                'label' => __('Direct messages', 'default'),
                'desc' => __('New private messages from other members.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['dm_message'],
            ],
            'social' => [
                'label' => __('Friend requests', 'default'),
                'desc' => __('Incoming requests and accept confirmations.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['friend_request', 'friend_accepted'],
            ],
            'email_chapters' => [
                'label' => __('Email new chapters', 'default'),
                'desc' => __('Occasional email when a followed story publishes (capped daily).', 'default'),
                'section' => 'email',
                'inapp' => false,
            ],
            'email_digest' => [
                'label' => __('Community digest', 'default'),
                'desc' => __('Weekly email about communities you participate in.', 'default'),
                'section' => 'email',
                'inapp' => false,
            ],
        ];
    }
}

if (!function_exists('hw_notifications_default_prefs')) {
    function hw_notifications_default_prefs() {
        $defaults = [];
        foreach (hw_notifications_pref_catalog() as $key => $def) {
            $defaults[$key] = true;
        }
        return $defaults;
    }
}

if (!function_exists('hw_notifications_pref_key_for_type')) {
    function hw_notifications_pref_key_for_type($type) {
        $type = sanitize_key((string) $type);
        foreach (hw_notifications_pref_catalog() as $key => $def) {
            $types = $def['types'] ?? [];
            if (in_array($type, $types, true)) {
                return $key;
            }
        }
        if (strpos($type, 'arena_') === 0) {
            return 'arena';
        }
        return '';
    }
}

if (!function_exists('hw_notifications_user_prefs')) {
    /**
     * @return array<string, bool>
     */
    function hw_notifications_user_prefs($user_id) {
        $user_id = (int) $user_id;
        $defaults = hw_notifications_default_prefs();
        if ($user_id <= 0) {
            return $defaults;
        }
        $stored = get_user_meta($user_id, 'hw_notification_prefs', true);
        if (!is_array($stored)) {
            $stored = [];
        }
        $prefs = $defaults;
        foreach ($defaults as $key => $enabled) {
            if ($key === 'email_chapters') {
                $email_opt = get_user_meta($user_id, 'hw_email_new_chapter', true);
                if ($email_opt === '0' || $email_opt === 0 || $email_opt === false) {
                    $prefs[$key] = false;
                } elseif ($email_opt === '1' || $email_opt === 1) {
                    $prefs[$key] = true;
                }
                continue;
            }
            if ($key === 'email_digest') {
                $digest_opt = get_user_meta($user_id, 'hw_email_community_digest', true);
                if ($digest_opt === '0' || $digest_opt === 0 || $digest_opt === false) {
                    $prefs[$key] = false;
                } elseif ($digest_opt === '1' || $digest_opt === 1) {
                    $prefs[$key] = true;
                }
                continue;
            }
            if (array_key_exists($key, $stored)) {
                $prefs[$key] = !empty($stored[$key]);
            }
        }
        return $prefs;
    }
}

if (!function_exists('hw_notifications_save_user_prefs')) {
    /**
     * @param array<string, mixed> $input
     * @return array<string, bool>
     */
    function hw_notifications_save_user_prefs($user_id, array $input) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return hw_notifications_default_prefs();
        }
        $catalog = hw_notifications_pref_catalog();
        $stored = [];
        $resolved = hw_notifications_default_prefs();
        foreach ($catalog as $key => $def) {
            $enabled = !empty($input[$key]);
            $resolved[$key] = $enabled;
            if ($key === 'email_chapters') {
                update_user_meta($user_id, 'hw_email_new_chapter', $enabled ? '1' : '0');
                continue;
            }
            if ($key === 'email_digest') {
                update_user_meta($user_id, 'hw_email_community_digest', $enabled ? '1' : '0');
                continue;
            }
            $stored[$key] = $enabled ? 1 : 0;
        }
        update_user_meta($user_id, 'hw_notification_prefs', $stored);
        return $resolved;
    }
}


if (!function_exists('hw_notifications_should_deliver')) {
    function hw_notifications_should_deliver($reader_key, $type) {
        if (strpos((string) $reader_key, 'user_') !== 0) {
            return true;
        }
        $user_id = (int) substr((string) $reader_key, 5);
        if ($user_id <= 0) {
            return true;
        }
        $pref_key = hw_notifications_pref_key_for_type($type);
        if ($pref_key === '') {
            return true;
        }
        $prefs = hw_notifications_user_prefs($user_id);
        return !empty($prefs[$pref_key]);
    }
}

if (!function_exists('hw_notifications_notify_community_reply')) {
    /**
     * Notify topic OP when someone replies in Community (skip self).
     */
    function hw_notifications_notify_community_reply($topic, $reply_author_id, $reply_id = 0) {
        if (!is_array($topic) || !function_exists('hw_notifications_insert')) {
            return;
        }
        $op_id = (int) ($topic['author_user_id'] ?? 0);
        $reply_author_id = (int) $reply_author_id;
        if ($op_id <= 0 || $reply_author_id <= 0 || $op_id === $reply_author_id) {
            return;
        }
        $scope_type = sanitize_key((string) ($topic['scope_type'] ?? ''));
        $scope_id = (int) ($topic['scope_id'] ?? 0);
        $topic_id = (int) ($topic['id'] ?? 0);
        $story_id = ($scope_type === 'story') ? $scope_id : 0;
        $space_label = function_exists('hw_community_scope_label')
            ? hw_community_scope_label($scope_type, $scope_id)
            : __('Community', 'default');
        $url = function_exists('hw_community_space_url')
            ? add_query_arg('hw_topic', $topic_id, hw_community_space_url($scope_type, $scope_id))
            : home_url('/communities/');
        $author_name = (string) get_the_author_meta('display_name', $reply_author_id);
        if ($author_name === '') {
            $author_name = __('A reader', 'default');
        }
        hw_notifications_insert(
            'user_' . $op_id,
            'community_reply',
            $story_id,
            0,
            [
                'url' => $url,
                'title' => sprintf(
                    /* translators: 1: replier name, 2: topic title */
                    __('Reply from %1$s on “%2$s”', 'default'),
                    $author_name,
                    (string) ($topic['title'] ?? __('your topic', 'default'))
                ),
                'story_title' => sprintf(
                    /* translators: %s: community space label */
                    __('Reply in %s community', 'default'),
                    $space_label
                ),
                'topic_id' => $topic_id,
                'reply_id' => (int) $reply_id,
            ]
        );
    }
}

if (!function_exists('hw_notifications_notify_community_report')) {
    /**
     * Notify story author(s) when a report opens on their story Community space.
     */
    function hw_notifications_notify_community_report($scope_type, $scope_id, $target_type, $target_id, $reporter_id = 0) {
        if (!function_exists('hw_notifications_insert')) {
            return;
        }
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $reporter_id = (int) $reporter_id;
        if ($scope_type !== 'story' || $scope_id <= 0) {
            return;
        }
        $author_id = (int) get_post_field('post_author', $scope_id);
        if ($author_id <= 0 || $author_id === $reporter_id) {
            return;
        }
        $space_label = function_exists('hw_community_scope_label')
            ? hw_community_scope_label('story', $scope_id)
            : get_the_title($scope_id);
        $url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('community', ['story_id' => $scope_id])
            : add_query_arg(['hw_dashboard' => 'community', 'story_id' => $scope_id], home_url('/studio/'));
        hw_notifications_insert(
            'user_' . $author_id,
            'community_report',
            $scope_id,
            0,
            [
                'url' => $url,
                'title' => sprintf(
                    /* translators: 1: target type, 2: story title */
                    __('New report on a %1$s in “%2$s”', 'default'),
                    $target_type === 'reply' ? __('reply', 'default') : __('topic', 'default'),
                    get_the_title($scope_id)
                ),
                'story_title' => sprintf(
                    /* translators: %s: community space label */
                    __('New report in %s community', 'default'),
                    $space_label
                ),
                'target_type' => sanitize_key((string) $target_type),
                'target_id' => (int) $target_id,
            ]
        );
    }
}

if (!function_exists('hw_story_notify_cadence_for_user')) {
    /**
     * Per-story chapter alert cadence for a logged-in follower:
     * - 'instant' (default): instant in-app alert + opted-in new-chapter email
     * - 'digest': roll into weekly chapter digest summary + email
     * - 'mute': Library shelf only (no notifications or email)
     *
     * @param int $user_id
     * @param int $story_id
     * @return string 'instant'|'digest'|'mute'
     */
    function hw_story_notify_cadence_for_user($user_id, $story_id) {
        $user_id = (int) $user_id;
        $story_id = (int) $story_id;
        if ($user_id <= 0 || $story_id <= 0) {
            return 'instant';
        }
        $map = get_user_meta($user_id, 'hw_story_notify_prefs', true);
        if (!is_array($map)) {
            return 'instant';
        }
        $val = isset($map[$story_id]) ? (string) $map[$story_id] : (isset($map[(string) $story_id]) ? (string) $map[(string) $story_id] : 'instant');
        return in_array($val, ['instant', 'digest', 'mute'], true) ? $val : 'instant';
    }
}

if (!function_exists('hw_story_notify_cadence_label')) {
    /**
     * @param string $mode
     * @return string
     */
    function hw_story_notify_cadence_label($mode) {
        if ($mode === 'digest') {
            return __('Alerts · Weekly', 'default');
        }
        if ($mode === 'mute') {
            return __('Alerts · Muted', 'default');
        }
        return __('Alerts · Instant', 'default');
    }
}

if (!function_exists('hw_story_save_notify_cadence_for_user')) {
    /**
     * @param int    $user_id
     * @param int    $story_id
     * @param string $mode
     * @return string
     */
    function hw_story_save_notify_cadence_for_user($user_id, $story_id, $mode) {
        $user_id = (int) $user_id;
        $story_id = (int) $story_id;
        $mode = sanitize_key((string) $mode);
        if (!in_array($mode, ['instant', 'digest', 'mute'], true)) {
            $mode = 'instant';
        }
        if ($user_id <= 0 || $story_id <= 0) {
            return 'instant';
        }
        $map = get_user_meta($user_id, 'hw_story_notify_prefs', true);
        if (!is_array($map)) {
            $map = [];
        }
        unset($map[(string) $story_id], $map[$story_id]);
        if ($mode !== 'instant') {
            $map[$story_id] = $mode;
        }
        if (empty($map)) {
            delete_user_meta($user_id, 'hw_story_notify_prefs');
        } else {
            update_user_meta($user_id, 'hw_story_notify_prefs', $map);
        }
        return $mode;
    }
}

if (!function_exists('hw_notifications_queue_weekly_chapter_digest')) {
    /**
     * @param int    $user_id
     * @param int    $story_id
     * @param int    $chapter_id
     * @param string $story_title
     * @param string $chapter_title
     * @param string $url
     * @return void
     */
    function hw_notifications_queue_weekly_chapter_digest($user_id, $story_id, $chapter_id, $story_title, $chapter_title, $url) {
        $user_id = (int) $user_id;
        $story_id = (int) $story_id;
        $chapter_id = (int) $chapter_id;
        if ($user_id <= 0 || $story_id <= 0 || $chapter_id <= 0) {
            return;
        }
        $queue = get_user_meta($user_id, 'hw_weekly_chapter_digest_queue', true);
        if (!is_array($queue)) {
            $queue = [];
        }
        foreach ($queue as $item) {
            if ((int) ($item['chapter_id'] ?? 0) === $chapter_id) {
                return;
            }
        }
        $queue[] = [
            'story_id' => $story_id,
            'story_title' => (string) $story_title,
            'chapter_id' => $chapter_id,
            'chapter_title' => (string) $chapter_title,
            'url' => (string) $url,
            'ts' => time(),
        ];
        if (count($queue) > 60) {
            $queue = array_slice($queue, -60);
        }
        update_user_meta($user_id, 'hw_weekly_chapter_digest_queue', $queue);
    }
}

if (!function_exists('hw_notifications_flush_weekly_chapter_digests')) {
    /** @return void */
    function hw_notifications_flush_weekly_chapter_digests() {
        $uids = get_users([
            'meta_key' => 'hw_weekly_chapter_digest_queue',
            'fields' => 'ID',
            'number' => 500,
        ]);
        if (empty($uids)) {
            return;
        }
        foreach ($uids as $uid_raw) {
            $uid = (int) $uid_raw;
            if ($uid <= 0) {
                continue;
            }
            $queue = get_user_meta($uid, 'hw_weekly_chapter_digest_queue', true);
            delete_user_meta($uid, 'hw_weekly_chapter_digest_queue');
            if (!is_array($queue) || empty($queue)) {
                continue;
            }
            $count = count($queue);
            $stories = [];
            $lines = [];
            foreach ($queue as $item) {
                $st = trim((string) ($item['story_title'] ?? ''));
                $ct = trim((string) ($item['chapter_title'] ?? ''));
                $u = trim((string) ($item['url'] ?? ''));
                if ($st !== '') {
                    $stories[$st] = true;
                }
                $lines[] = "• {$st} — {$ct}" . ($u !== '' ? "\n  {$u}" : '');
            }
            $story_names = implode(', ', array_slice(array_keys($stories), 0, 3));
            $first = $queue[0];
            hw_notifications_insert(
                'user_' . $uid,
                'chapter_publish',
                (int) ($first['story_id'] ?? 0),
                (int) ($first['chapter_id'] ?? 0),
                [
                    'title' => sprintf(_n('%d new chapter in your weekly digest', '%d new chapters in your weekly digest', $count, 'default'), $count),
                    'story_title' => $story_names !== '' ? $story_names : __('Followed stories', 'default'),
                    'url' => home_url('/library/'),
                ]
            );
            $user = get_user_by('id', $uid);
            $opt = get_user_meta($uid, 'hw_email_new_chapter', true);
            if ($user && $user->user_email && $opt !== '0' && $opt !== 0) {
                $subject = sprintf('[%s] Your weekly chapter digest (%d new)', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), $count);
                $body = "Here are the new chapters from stories on your weekly digest schedule:\n\n"
                    . implode("\n\n", $lines)
                    . "\n\nOpen your Library: " . home_url('/library/') . "\n";
                wp_mail($user->user_email, $subject, $body);
            }
        }
    }
}
add_action('hw_community_weekly_digest', 'hw_notifications_flush_weekly_chapter_digests', 20);

if (!function_exists('hw_notifications_fanout_chapter_publish')) {
    function hw_notifications_fanout_chapter_publish($chapter_id) {
        $chapter_id = (int) $chapter_id;
        if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter') {
            return;
        }
        $story_id = (int) get_post_meta($chapter_id, 'story', true);
        if ($story_id <= 0 || !function_exists('hw_table_name')) {
            return;
        }
        global $wpdb;
        $tbl = hw_table_name('hw_reader_interactions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return;
        }
        $followers = $wpdb->get_col($wpdb->prepare(
            "SELECT reader_key FROM %i WHERE story_id=%d AND interaction_type='follow' LIMIT 2000",
            $tbl,
            $story_id
        ));
        $title = get_the_title($chapter_id);
        $story_title = get_the_title($story_id);
        $url = get_permalink($chapter_id);
        $n = 0;
        foreach ($followers ?: [] as $rk) {
            if ($n >= 500) {
                break;
            }
            $uid = (strpos($rk, 'user_') === 0) ? (int) substr($rk, 5) : 0;
            if ($uid > 0) {
                $cadence = hw_story_notify_cadence_for_user($uid, $story_id);
                if ($cadence === 'mute') {
                    continue;
                }
                if ($cadence === 'digest') {
                    hw_notifications_queue_weekly_chapter_digest($uid, $story_id, $chapter_id, $story_title, $title, $url);
                    $n++;
                    continue;
                }
            }
            hw_notifications_insert($rk, 'chapter_publish', $story_id, $chapter_id, [
                'title' => $title,
                'story_title' => $story_title,
                'url' => $url,
            ]);
            $n++;
            if ($uid > 0) {
                hw_notifications_maybe_email_new_chapter($uid, $story_title, $title, $url);
            }
        }
    }
}

add_action('transition_post_status', static function ($new, $old, $post) {
    if (!$post instanceof WP_Post || $post->post_type !== 'chapter') {
        return;
    }
    if ($new === 'publish' && $old !== 'publish') {
        hw_notifications_fanout_chapter_publish((int) $post->ID);
    }
}, 20, 3);

if (!function_exists('hw_notifications_maybe_email_new_chapter')) {
    function hw_notifications_maybe_email_new_chapter($user_id, $story_title, $chapter_title, $url) {
        $user_id = (int) $user_id;
        $user = get_user_by('id', $user_id);
        if (!$user || !$user->user_email) {
            return;
        }
        $opt = get_user_meta($user_id, 'hw_email_new_chapter', true);
        if ($opt === '0' || $opt === 0) {
            return;
        }
        $day_key = 'hw_email_nc_' . $user_id . '_' . gmdate('Ymd');
        $sent = (int) get_transient($day_key);
        if ($sent >= 8) {
            return;
        }
        set_transient($day_key, $sent + 1, DAY_IN_SECONDS);
        $subject = sprintf('[%s] New chapter: %s', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), $chapter_title);
        $body = "A story you follow published a new chapter.\n\nStory: {$story_title}\nChapter: {$chapter_title}\n{$url}\n";
        wp_mail($user->user_email, $subject, $body);
    }
}

if (!function_exists('hw_notifications_unread_count')) {
    function hw_notifications_unread_count($reader_key) {
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($reader_key === '') {
            return 0;
        }
        $cache_key = hw_notifications_unread_cache_key($reader_key);
        $found = false;
        $cached = wp_cache_get($cache_key, 'hw_notifications', false, $found);
        if ($found) {
            return max(0, (int) $cached);
        }
        $transient = get_transient($cache_key);
        if ($transient !== false) {
            $count = max(0, (int) $transient);
            wp_cache_set($cache_key, $count, 'hw_notifications', HW_NOTIFICATIONS_UNREAD_CACHE_TTL);
            return $count;
        }
        global $wpdb;
        $t = hw_notifications_table();
        static $table_exists = [];
        if (!array_key_exists($t, $table_exists)) {
            $table_exists[$t] = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t);
        }
        if (!$table_exists[$t]) {
            return 0;
        }
        $count = max(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE reader_key=%s AND read_at IS NULL",
            $t,
            $reader_key
        )));
        set_transient($cache_key, $count, HW_NOTIFICATIONS_UNREAD_CACHE_TTL);
        wp_cache_set($cache_key, $count, 'hw_notifications', HW_NOTIFICATIONS_UNREAD_CACHE_TTL);
        return $count;
    }
}

if (!function_exists('hw_notifications_list_recent')) {
    /**
     * Recent notification rows for a user (newest first).
     *
     * @return list<array<string,mixed>>
     */
    function hw_notifications_list_recent($user_id, $limit = 8) {
        global $wpdb;
        $user_id = absint($user_id);
        $limit = max(1, min(20, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_notifications_table')) {
            return [];
        }
        $t = hw_notifications_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $key = 'user_' . $user_id;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE reader_key=%s ORDER BY created_at DESC LIMIT %d",
            $t,
            $key,
            $limit
        ), ARRAY_A);
        return is_array($rows) ? $rows : [];
    }
}

if (!function_exists('hw_notifications_nav_item_summary')) {
    /**
     * Compact copy + URL for global-nav dropdown rows.
     *
     * @param array<string,mixed> $row
     * @return array{title:string,detail:string,url:string,kind:string,icon:string,unread:bool,time_label:string}
     */
    function hw_notifications_nav_item_summary(array $row) {
        $type = sanitize_key((string) ($row['type'] ?? ''));
        $payload = json_decode((string) ($row['payload'] ?? ''), true);
        if (!is_array($payload)) {
            $payload = [];
        }
        $meta = function_exists('hw_notifications_type_meta')
            ? hw_notifications_type_meta($type)
            : ['kind' => __('Update', 'default'), 'icon' => 'bell'];
        $copy = function_exists('hw_profile_activity_notification_copy')
            ? hw_profile_activity_notification_copy($type, $payload)
            : [
                'title' => trim((string) ($payload['title'] ?? '')) ?: (string) ($meta['kind'] ?? __('Update', 'default')),
                'detail' => trim((string) ($payload['story_title'] ?? '')),
            ];
        $url = trim((string) ($payload['url'] ?? ''));
        if ($url === '' && $type === 'dm_message' && function_exists('hw_messages_url')) {
            $conv = (int) ($payload['conversation_id'] ?? 0);
            $url = $conv > 0 ? add_query_arg('c', $conv, hw_messages_url()) : hw_messages_url();
        }
        if ($url === '' && in_array($type, ['friend_request', 'friend_accepted'], true) && function_exists('hw_profile_url_for_user')) {
            $other = (int) ($payload['requester_id'] ?? $payload['friend_id'] ?? 0);
            if ($other > 0) {
                $url = hw_profile_url_for_user($other);
            }
        }
        if ($url === '' && !empty($row['chapter_id'])) {
            $permalink = get_permalink((int) $row['chapter_id']);
            $url = is_string($permalink) ? $permalink : '';
        }
        if ($url === '' && !empty($row['story_id'])) {
            $permalink = get_permalink((int) $row['story_id']);
            $url = is_string($permalink) ? $permalink : '';
        }
        $cover_url = '';
        if (!empty($row['story_id'])) {
            $thumbnail = get_the_post_thumbnail_url((int) $row['story_id'], 'medium');
            if ($thumbnail && stripos($thumbnail, 'Placeholder') === false) {
                $cover_url = $thumbnail;
            }
        }
        $created = (string) ($row['created_at'] ?? '');
        $icon = sanitize_key((string) ($meta['icon'] ?? 'bell'));
        $nav_icons = ['bell', 'book', 'chat', 'users', 'gift', 'trophy', 'star', 'fire', 'quill', 'gear'];
        if (!in_array($icon, $nav_icons, true)) {
            $icon = 'bell';
        }
        return [
            'title' => trim((string) ($copy['title'] ?? '')) ?: __('Update', 'default'),
            'detail' => trim((string) ($copy['detail'] ?? '')),
            'url' => $url,
            'cover_url' => $cover_url,
            'kind' => (string) ($meta['kind'] ?? __('Update', 'default')),
            'icon' => $icon,
            'unread' => empty($row['read_at']),
            'time_label' => function_exists('hw_notifications_relative_time')
                ? hw_notifications_relative_time($created)
                : '',
        ];
    }
}

add_filter('hw_global_nav_notification_count', static function ($count, $user_id) {
    if (!is_user_logged_in()) {
        return (int) $count;
    }
    $key = 'user_' . (int) $user_id;
    return hw_notifications_unread_count($key);
}, 10, 2);

if (!function_exists('hw_notifications_is_page')) {
    function hw_notifications_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        return $post->post_name === 'notifications'
            || has_shortcode((string) $post->post_content, 'hearthwrite_notifications');
    }
}

if (!function_exists('hw_notifications_relative_time')) {
    function hw_notifications_relative_time($mysql_datetime) {
        $mysql_datetime = trim((string) $mysql_datetime);
        if ($mysql_datetime === '') {
            return '';
        }
        $ts = strtotime($mysql_datetime);
        if (!$ts) {
            return $mysql_datetime;
        }
        $diff = human_time_diff($ts, current_time('timestamp'));
        /* translators: %s: relative time (e.g. "2 hours") */
        return sprintf(__('%s ago', 'default'), $diff);
    }
}


function hw_notifications_load_php_render() {
    static $loaded = false;
    if ($loaded || function_exists('hw_notifications_shortcode_php')) {
        $loaded = true;
        return;
    }
    $path = __DIR__ . '/HearthWriteNotificationsRender.php';
    if (is_readable($path)) {
        require_once $path;
    }
    $loaded = true;
}


if (!function_exists('hw_notifications_type_meta')) {
    /**
     * @return array{group:string,kind:string,icon:string}
     */
    function hw_notifications_type_meta($type) {
        $type = sanitize_key((string) $type);
        if ($type === 'chapter_publish') {
            return [
                'group' => 'chapters',
                'kind' => __('Chapter', 'default'),
                'icon' => 'book',
            ];
        }
        if ($type === 'community_reply' || $type === 'community_report') {
            return [
                'group' => 'community',
                'kind' => $type === 'community_report' ? __('Report', 'default') : __('Community', 'default'),
                'icon' => 'chat',
            ];
        }
        if (strpos($type, 'arena_') === 0) {
            $kind = __('Arena', 'default');
            if ($type === 'arena_badge') {
                $kind = __('Badge', 'default');
            } elseif ($type === 'arena_placement') {
                $kind = __('Placement', 'default');
            } elseif ($type === 'arena_prompt_live') {
                $kind = __('Prompt', 'default');
            }
            return [
                'group' => strpos($type, 'badge') !== false ? 'badges' : 'arena',
                'kind' => $kind,
                'icon' => strpos($type, 'badge') !== false ? 'gift' : 'trophy',
            ];
        }
        if ($type === 'progression_badge') {
            return [
                'group' => 'badges',
                'kind' => __('Badge', 'default'),
                'icon' => 'gift',
            ];
        }
        if ($type === 'calling_complete' || $type === 'calling_payout') {
            return [
                'group' => 'jobs',
                'kind' => $type === 'calling_payout' ? __('Payout', 'default') : __('Job', 'default'),
                'icon' => 'star',
            ];
        }
        if ($type === 'dm_message') {
            return [
                'group' => 'messages',
                'kind' => __('Message', 'default'),
                'icon' => 'chat',
            ];
        }
        if ($type === 'story_art_pending' || $type === 'story_art_decision') {
            return [
                'group' => 'art',
                'kind' => __('Art', 'default'),
                'icon' => 'star',
            ];
        }
        if ($type === 'friend_request' || $type === 'friend_accepted') {
            return [
                'group' => 'social',
                'kind' => $type === 'friend_accepted' ? __('Friend', 'default') : __('Request', 'default'),
                'icon' => 'users',
            ];
        }
        return [
            'group' => 'other',
            'kind' => __('Update', 'default'),
            'icon' => 'bell',
        ];
    }
}


if (!function_exists('hw_notifications_enqueue_card_styles')) {
    function hw_notifications_enqueue_card_styles() {
        static $done = false;
        if ($done) {
            return;
        }
        if (
            function_exists('hw_notifications_react_enabled') && hw_notifications_react_enabled()
            && function_exists('hw_notifications_is_page') && hw_notifications_is_page()
        ) {
            return;
        }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $css = $dir . 'CSS/HearthWriteNotifications.css';
        if (!is_readable($css)) {
            return;
        }
        $deps = [];
        if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
            $deps[] = 'kchw-hw-design-tokens';
        }
        if (wp_style_is('kchw-hw-fonts', 'registered') || wp_style_is('kchw-hw-fonts', 'enqueued')) {
            $deps[] = 'kchw-hw-fonts';
        }
        wp_enqueue_style('hw-notifications', $uri . 'CSS/HearthWriteNotifications.css', $deps, (string) filemtime($css));
        $done = true;
    }
}

if (!function_exists('hw_notifications_enqueue_assets')) {
    function hw_notifications_enqueue_assets() {
        if (!hw_notifications_is_page()) {
            return;
        }
        if (function_exists('hw_notifications_react_enabled') && hw_notifications_react_enabled()) {
            return;
        }
        hw_notifications_enqueue_card_styles();
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $js = $dir . 'JS/HearthWriteNotifications.js';
        if (is_readable($js) && is_user_logged_in()) {
            wp_enqueue_script('hw-notifications', $uri . 'JS/HearthWriteNotifications.js', [], (string) filemtime($js), true);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_notifications_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (function_exists('hw_notifications_is_page') && hw_notifications_is_page()) {
        $classes[] = 'hw-notifications-page';
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

if (!function_exists('hw_notifications_shortcode')) {
    function hw_notifications_shortcode() {
        if (function_exists('hw_notifications_react_enabled') && hw_notifications_react_enabled()) {
            if (function_exists('hw_notifications_prepare_react_island_assets')) {
                hw_notifications_prepare_react_island_assets();
            }
            if (function_exists('hw_notifications_render_react_island_markup')) {
                return hw_notifications_render_react_island_markup();
            }
        }
        hw_notifications_load_php_render();
        if (function_exists('hw_notifications_shortcode_php')) {
            return hw_notifications_shortcode_php();
        }
        return '';
    }
}
add_shortcode('hearthwrite_notifications', 'hw_notifications_shortcode');



if (!function_exists('hw_notifications_ensure_page')) {
    function hw_notifications_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_notifications_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path('notifications', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_notifications')) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[hearthwrite_notifications]']);
            }
            update_option('hw_notifications_page_id', $existing->ID);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => 'Notifications',
            'post_name' => 'notifications',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_notifications]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_notifications_page_id', (int) $page_id);
        }
    }
}
add_action('init', 'hw_notifications_ensure_page', 13);

add_action('wp_ajax_hw_notifications_mark_read', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    global $wpdb;
    $t = hw_notifications_table();
    $key = 'user_' . get_current_user_id();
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

add_action('rest_api_init', static function () {
    register_rest_route('hearthwrite/v1', '/story-notify-pref', [
        'methods' => 'POST',
        'permission_callback' => static function (WP_REST_Request $req) {
            if (!is_user_logged_in()) {
                return false;
            }
            $wp_nonce = (string) $req->get_header('X-WP-Nonce');
            if ($wp_nonce !== '' && wp_verify_nonce($wp_nonce, 'wp_rest')) {
                return true;
            }
            $nonce = (string) ($req->get_header('X-HW-Nonce') ?: $req->get_param('nonce'));
            return $nonce !== '' && (bool) wp_verify_nonce($nonce, 'hw_story_nonce');
        },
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
