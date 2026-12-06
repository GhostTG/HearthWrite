<?php
/**
 * Member social graph: follow, friends, block.
 *
 * @see docs/social-messaging-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_SOCIAL_GRAPH_DB_VERSION')) {
    define('HW_SOCIAL_GRAPH_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_social_messaging_enabled')) {
    function hw_social_messaging_enabled() {
        return (bool) apply_filters(
            'hw_social_messaging_enabled',
            get_option('hw_social_messaging_enabled', '1') === '1'
        );
    }
}

if (!function_exists('hw_social_table')) {
    function hw_social_table($suffix) {
        global $wpdb;
        if (function_exists('hw_table_name')) {
            return hw_table_name($suffix);
        }
        return $wpdb->prefix . $suffix;
    }
}

if (!function_exists('hw_social_graph_install')) {
    function hw_social_graph_install() {
        if (get_option('hw_social_graph_db_v') === HW_SOCIAL_GRAPH_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $follows = hw_social_table('hw_user_follows');
        dbDelta("CREATE TABLE {$follows} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            follower_id BIGINT UNSIGNED NOT NULL,
            followee_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_follow (follower_id, followee_id),
            KEY idx_followee_created (followee_id, created_at)
        ) {$charset};");

        $requests = hw_social_table('hw_user_friend_requests');
        dbDelta("CREATE TABLE {$requests} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            requester_id BIGINT UNSIGNED NOT NULL,
            recipient_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL,
            responded_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_pair (requester_id, recipient_id),
            KEY idx_recipient_status (recipient_id, status, created_at)
        ) {$charset};");

        $friendships = hw_social_table('hw_user_friendships');
        dbDelta("CREATE TABLE {$friendships} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            friend_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_friend (user_id, friend_id),
            KEY idx_user_created (user_id, created_at)
        ) {$charset};");

        $blocks = hw_social_table('hw_user_blocks');
        dbDelta("CREATE TABLE {$blocks} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            blocker_id BIGINT UNSIGNED NOT NULL,
            blocked_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_block (blocker_id, blocked_id),
            KEY idx_blocked (blocked_id)
        ) {$charset};");

        update_option('hw_social_graph_db_v', HW_SOCIAL_GRAPH_DB_VERSION, false);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_social_user_exists')) {
    function hw_social_user_exists($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        // Imported authors can be followed (hw_user_follow_toggle). They are
        // still not members for friends or DMs. Orphans are neither.
        if (function_exists('hw_account_is_attribution_only')) {
            if (hw_account_is_attribution_only($user_id)) {
                return false;
            }
        } elseif (function_exists('hw_account_is_orphan_author') && hw_account_is_orphan_author($user_id)) {
            return false;
        }
        return (bool) get_userdata($user_id);
    }
}

if (!function_exists('hw_social_can_initiate')) {
    function hw_social_can_initiate($user_id = 0) {
        $user_id = absint($user_id) ?: get_current_user_id();
        if ($user_id <= 0) {
            return false;
        }
        if (function_exists('hw_account_status')) {
            $status = hw_account_status($user_id);
            if (in_array($status, ['paused', 'pending_delete'], true)) {
                return false;
            }
        }
        if (function_exists('hw_account_email_is_verified') && !hw_account_email_is_verified($user_id)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('hw_social_adjust_count_meta')) {
    function hw_social_adjust_count_meta($user_id, $meta_key, $delta) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        $cur = max(0, (int) get_user_meta($user_id, $meta_key, true));
        update_user_meta($user_id, $meta_key, max(0, $cur + (int) $delta));
    }
}

if (!function_exists('hw_user_is_blocked')) {
    function hw_user_is_blocked($blocker_id, $blocked_id) {
        global $wpdb;
        $blocker_id = absint($blocker_id);
        $blocked_id = absint($blocked_id);
        if ($blocker_id <= 0 || $blocked_id <= 0) {
            return false;
        }
        $tbl = hw_social_table('hw_user_blocks');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE blocker_id=%d AND blocked_id=%d LIMIT 1",
            $tbl,
            $blocker_id,
            $blocked_id
        ));
        return (bool) $row;
    }
}

if (!function_exists('hw_user_block_either_way')) {
    function hw_user_block_either_way($user_a, $user_b) {
        return hw_user_is_blocked($user_a, $user_b) || hw_user_is_blocked($user_b, $user_a);
    }
}

if (!function_exists('hw_user_follow_toggle')) {
    /**
     * @return array{ok:bool,following:bool,error?:string}
     */
    function hw_user_follow_toggle($follower_id, $followee_id) {
        global $wpdb;
        $follower_id = absint($follower_id);
        $followee_id = absint($followee_id);
        if ($follower_id <= 0 || $followee_id <= 0 || $follower_id === $followee_id) {
            return ['ok' => false, 'following' => false, 'error' => __('Invalid member.', 'default')];
        }
        // Imported / classic authors are real user rows and can be followed.
        // Deleted-account orphans stay unfollowable, except to clear a stale row.
        $imported = function_exists('hw_account_is_imported_author') && hw_account_is_imported_author($followee_id);
        if (!$imported && function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only($followee_id)) {
            $old_tbl = hw_social_table('hw_user_follows');
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $old_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM %i WHERE follower_id=%d AND followee_id=%d",
                $old_tbl,
                $follower_id,
                $followee_id
            ));
            if ($old_id > 0) {
                $wpdb->delete($old_tbl, ['id' => $old_id], ['%d']);
                hw_social_adjust_count_meta($follower_id, 'hw_social_following_count', -1);
                hw_social_adjust_count_meta($followee_id, 'hw_social_follower_count', -1);
                return ['ok' => true, 'following' => false];
            }
            return ['ok' => false, 'following' => false, 'error' => __('Not allowed.', 'default')];
        }
        $target_ok = $imported ? (bool) get_userdata($followee_id) : hw_social_user_exists($followee_id);
        if (!$target_ok || !hw_social_can_initiate($follower_id)) {
            return ['ok' => false, 'following' => false, 'error' => __('Not allowed.', 'default')];
        }
        if (hw_user_block_either_way($follower_id, $followee_id)) {
            return ['ok' => false, 'following' => false, 'error' => __('Blocked.', 'default')];
        }
        if (
            function_exists('hw_account_profile_visible_to_viewer')
            && !hw_account_profile_visible_to_viewer($followee_id, $follower_id)
        ) {
            return ['ok' => false, 'following' => false, 'error' => __('Profile unavailable.', 'default')];
        }
        $tbl = hw_social_table('hw_user_follows');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE follower_id=%d AND followee_id=%d",
            $tbl,
            $follower_id,
            $followee_id
        ));
        if ($existing > 0) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->delete($tbl, ['id' => $existing], ['%d']);
            hw_social_adjust_count_meta($follower_id, 'hw_social_following_count', -1);
            hw_social_adjust_count_meta($followee_id, 'hw_social_follower_count', -1);
            return ['ok' => true, 'following' => false];
        }
        $ok = $wpdb->insert($tbl, [
            'follower_id' => $follower_id,
            'followee_id' => $followee_id,
            'created_at' => current_time('mysql'),
        ], ['%d', '%d', '%s']);
        if (!$ok) {
            return ['ok' => false, 'following' => false, 'error' => __('Could not follow.', 'default')];
        }
        hw_social_adjust_count_meta($follower_id, 'hw_social_following_count', 1);
        hw_social_adjust_count_meta($followee_id, 'hw_social_follower_count', 1);
        /**
         * Fires after a successful follow insert.
         *
         * @param int $follower_id
         * @param int $followee_id
         */
        do_action('hw_user_followed', $follower_id, $followee_id);
        return ['ok' => true, 'following' => true];
    }
}

if (!function_exists('hw_user_is_following')) {
    function hw_user_is_following($follower_id, $followee_id) {
        global $wpdb;
        $tbl = hw_social_table('hw_user_follows');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE follower_id=%d AND followee_id=%d LIMIT 1",
            $tbl,
            absint($follower_id),
            absint($followee_id)
        ));
    }
}

if (!function_exists('hw_user_are_friends')) {
    function hw_user_are_friends($user_a, $user_b) {
        global $wpdb;
        $user_a = absint($user_a);
        $user_b = absint($user_b);
        if ($user_a <= 0 || $user_b <= 0) {
            return false;
        }
        $tbl = hw_social_table('hw_user_friendships');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE user_id=%d AND friend_id=%d LIMIT 1",
            $tbl,
            $user_a,
            $user_b
        ));
    }
}

if (!function_exists('hw_user_friend_request_status')) {
    /**
     * @return string none|pending_out|pending_in|friends|declined
     */
    function hw_user_friend_request_status($viewer_id, $target_id) {
        $viewer_id = absint($viewer_id);
        $target_id = absint($target_id);
        if ($viewer_id <= 0 || $target_id <= 0 || $viewer_id === $target_id) {
            return 'none';
        }
        if (hw_user_are_friends($viewer_id, $target_id)) {
            return 'friends';
        }
        global $wpdb;
        $tbl = hw_social_table('hw_user_friend_requests');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT requester_id, recipient_id, status FROM %i WHERE (requester_id=%d AND recipient_id=%d) OR (requester_id=%d AND recipient_id=%d) LIMIT 1",
            $tbl,
            $viewer_id,
            $target_id,
            $target_id,
            $viewer_id
        ), ARRAY_A);
        if (!$row) {
            return 'none';
        }
        $status = sanitize_key((string) ($row['status'] ?? ''));
        if ($status !== 'pending') {
            return $status === 'declined' ? 'declined' : 'none';
        }
        if ((int) ($row['requester_id'] ?? 0) === $viewer_id) {
            return 'pending_out';
        }
        return 'pending_in';
    }
}

if (!function_exists('hw_user_friend_request_send')) {
    function hw_user_friend_request_send($requester_id, $recipient_id) {
        global $wpdb;
        $requester_id = absint($requester_id);
        $recipient_id = absint($recipient_id);
        if ($requester_id <= 0 || $recipient_id <= 0 || $requester_id === $recipient_id) {
            return ['ok' => false, 'error' => __('Invalid member.', 'default')];
        }
        if (!hw_social_can_initiate($requester_id) || !hw_social_user_exists($recipient_id)) {
            return ['ok' => false, 'error' => __('Not allowed.', 'default')];
        }
        if (hw_user_block_either_way($requester_id, $recipient_id)) {
            return ['ok' => false, 'error' => __('Blocked.', 'default')];
        }
        if (hw_user_are_friends($requester_id, $recipient_id)) {
            return ['ok' => false, 'error' => __('Already friends.', 'default')];
        }
        $tbl = hw_social_table('hw_user_friend_requests');
        $now = current_time('mysql');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE requester_id=%d AND recipient_id=%d LIMIT 1",
            $tbl,
            $requester_id,
            $recipient_id
        ), ARRAY_A);
        if ($existing) {
            $st = sanitize_key((string) ($existing['status'] ?? ''));
            if ($st === 'pending') {
                return ['ok' => false, 'error' => __('Request already pending.', 'default')];
            }
            $wpdb->update(
                $tbl,
                ['status' => 'pending', 'created_at' => $now, 'responded_at' => null],
                ['id' => (int) $existing['id']],
                ['%s', '%s', '%s'],
                ['%d']
            );
        } else {
            $wpdb->insert($tbl, [
                'requester_id' => $requester_id,
                'recipient_id' => $recipient_id,
                'status' => 'pending',
                'created_at' => $now,
            ], ['%d', '%d', '%s', '%s']);
        }
        if (function_exists('hw_notifications_insert')) {
            $requester = get_userdata($requester_id);
            hw_notifications_insert('user_' . $recipient_id, 'friend_request', 0, 0, [
                'requester_id' => $requester_id,
                'requester_name' => $requester ? (string) $requester->display_name : '',
            ]);
        }
        return ['ok' => true, 'status' => 'pending_out'];
    }
}

if (!function_exists('hw_user_friendship_create')) {
    function hw_user_friendship_create($user_a, $user_b) {
        global $wpdb;
        $user_a = absint($user_a);
        $user_b = absint($user_b);
        if ($user_a <= 0 || $user_b <= 0 || $user_a === $user_b) {
            return false;
        }
        $tbl = hw_social_table('hw_user_friendships');
        $now = current_time('mysql');
        foreach ([[$user_a, $user_b], [$user_b, $user_a]] as $pair) {
            $wpdb->query($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "INSERT IGNORE INTO {$tbl} (user_id, friend_id, created_at) VALUES (%d, %d, %s)",
                $pair[0],
                $pair[1],
                $now
            ));
        }
        hw_social_adjust_count_meta($user_a, 'hw_social_friend_count', 1);
        hw_social_adjust_count_meta($user_b, 'hw_social_friend_count', 1);
        return true;
    }
}

if (!function_exists('hw_user_friend_request_respond')) {
    function hw_user_friend_request_respond($recipient_id, $requester_id, $accept) {
        global $wpdb;
        $recipient_id = absint($recipient_id);
        $requester_id = absint($requester_id);
        $tbl = hw_social_table('hw_user_friend_requests');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE requester_id=%d AND recipient_id=%d AND status='pending' LIMIT 1",
            $tbl,
            $requester_id,
            $recipient_id
        ), ARRAY_A);
        if (!$row) {
            return ['ok' => false, 'error' => __('No pending request.', 'default')];
        }
        $now = current_time('mysql');
        if ($accept) {
            hw_user_friendship_create($requester_id, $recipient_id);
            $wpdb->update(
                $tbl,
                ['status' => 'accepted', 'responded_at' => $now],
                ['id' => (int) $row['id']],
                ['%s', '%s'],
                ['%d']
            );
            if (function_exists('hw_notifications_insert')) {
                $recipient = get_userdata($recipient_id);
                hw_notifications_insert('user_' . $requester_id, 'friend_accepted', 0, 0, [
                    'friend_id' => $recipient_id,
                    'friend_name' => $recipient ? (string) $recipient->display_name : '',
                ]);
            }
            return ['ok' => true, 'status' => 'friends'];
        }
        $wpdb->update(
            $tbl,
            ['status' => 'declined', 'responded_at' => $now],
            ['id' => (int) $row['id']],
            ['%s', '%s'],
            ['%d']
        );
        return ['ok' => true, 'status' => 'declined'];
    }
}

if (!function_exists('hw_user_friend_request_cancel')) {
    function hw_user_friend_request_cancel($requester_id, $recipient_id) {
        global $wpdb;
        $tbl = hw_social_table('hw_user_friend_requests');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $updated = $wpdb->update(
            $tbl,
            ['status' => 'cancelled', 'responded_at' => current_time('mysql')],
            [
                'requester_id' => absint($requester_id),
                'recipient_id' => absint($recipient_id),
                'status' => 'pending',
            ],
            ['%s', '%s'],
            ['%d', '%d', '%s']
        );
        return ['ok' => $updated > 0];
    }
}

if (!function_exists('hw_user_friend_remove')) {
    function hw_user_friend_remove($user_id, $friend_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $friend_id = absint($friend_id);
        if ($user_id <= 0 || $friend_id <= 0) {
            return ['ok' => false];
        }
        $tbl = hw_social_table('hw_user_friendships');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->delete($tbl, ['user_id' => $user_id, 'friend_id' => $friend_id], ['%d', '%d']);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->delete($tbl, ['user_id' => $friend_id, 'friend_id' => $user_id], ['%d', '%d']);
        hw_social_adjust_count_meta($user_id, 'hw_social_friend_count', -1);
        hw_social_adjust_count_meta($friend_id, 'hw_social_friend_count', -1);
        return ['ok' => true];
    }
}

if (!function_exists('hw_user_block_toggle')) {
    function hw_user_block_toggle($blocker_id, $blocked_id) {
        global $wpdb;
        $blocker_id = absint($blocker_id);
        $blocked_id = absint($blocked_id);
        if ($blocker_id <= 0 || $blocked_id <= 0 || $blocker_id === $blocked_id) {
            return ['ok' => false, 'blocked' => false, 'error' => __('Invalid member.', 'default')];
        }
        $tbl = hw_social_table('hw_user_blocks');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE blocker_id=%d AND blocked_id=%d",
            $tbl,
            $blocker_id,
            $blocked_id
        ));
        if ($existing > 0) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->delete($tbl, ['id' => $existing], ['%d']);
            if (function_exists('hw_account_audit_log')) {
                hw_account_audit_log($blocker_id, 'user_unblock', ['blocked_id' => $blocked_id]);
            }
            return ['ok' => true, 'blocked' => false];
        }
        $wpdb->insert($tbl, [
            'blocker_id' => $blocker_id,
            'blocked_id' => $blocked_id,
            'created_at' => current_time('mysql'),
        ], ['%d', '%d', '%s']);
        if (function_exists('hw_account_audit_log')) {
            hw_account_audit_log($blocker_id, 'user_block', ['blocked_id' => $blocked_id]);
        }
        return ['ok' => true, 'blocked' => true];
    }
}

if (!function_exists('hw_social_user_card')) {
    /**
     * @return array{id:int,name:string,handle:string,url:string,avatar:string}
     */
    function hw_social_user_card($user_id) {
        $user_id = absint($user_id);
        $user = get_userdata($user_id);
        if (!$user) {
            return [
                'id' => 0,
                'name' => __('Former member', 'default'),
                'handle' => '',
                'url' => '',
                'avatar' => '',
            ];
        }
        $card = [
            'id' => $user_id,
            'name' => (string) $user->display_name,
            'handle' => (string) $user->user_nicename,
            'url' => function_exists('hw_profile_url_for_user')
                ? (string) hw_profile_url_for_user($user_id)
                : home_url('/profile/?user=' . $user_id),
            'avatar' => get_avatar_url($user_id, ['size' => 96]) ?: '',
            'username_effect' => '',
            'cosmetic_badge_key' => '',
            'cosmetic_badge_url' => '',
            'cosmetic_pack' => '',
            'frame_url' => '',
        ];
        if (function_exists('hw_cosmetics_author_flair')) {
            $flair = hw_cosmetics_author_flair($user_id);
            $card['username_effect'] = (string) ($flair['username_effect'] ?? '');
            $card['cosmetic_badge_key'] = (string) ($flair['badge_key'] ?? '');
            $card['cosmetic_badge_url'] = (string) ($flair['badge_url'] ?? '');
            $card['cosmetic_pack'] = (string) ($flair['pack_id'] ?? '');
            $card['frame_url'] = (string) ($flair['frame_url'] ?? '');
        }
        return $card;
    }
}

if (!function_exists('hw_social_follow_list')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_social_follow_list($user_id, $mode, $page = 1, $per_page = 20) {
        global $wpdb;
        $user_id = absint($user_id);
        $page = max(1, (int) $page);
        $per_page = max(1, min(50, (int) $per_page));
        $offset = ($page - 1) * $per_page;
        $tbl = hw_social_table('hw_user_follows');
        if ($mode === 'followers') {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT follower_id FROM %i WHERE followee_id=%d ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $tbl,
                $user_id,
                $per_page,
                $offset
            ));
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT followee_id FROM %i WHERE follower_id=%d ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $tbl,
                $user_id,
                $per_page,
                $offset
            ));
        }
        $out = [];
        foreach ($ids ?: [] as $id) {
            if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only((int) $id)) {
                continue;
            }
            $out[] = hw_social_user_card((int) $id);
        }
        return $out;
    }
}

if (!function_exists('hw_social_friend_list')) {
    /** @return list<array<string,mixed>> */
    function hw_social_friend_list($user_id, $page = 1, $per_page = 30) {
        global $wpdb;
        $user_id = absint($user_id);
        $page = max(1, (int) $page);
        $per_page = max(1, min(50, (int) $per_page));
        $offset = ($page - 1) * $per_page;
        $tbl = hw_social_table('hw_user_friendships');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT friend_id FROM %i WHERE user_id=%d ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $tbl,
            $user_id,
            $per_page,
            $offset
        ));
        $out = [];
        foreach ($ids ?: [] as $id) {
            if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only((int) $id)) {
                continue;
            }
            $out[] = hw_social_user_card((int) $id);
        }
        return $out;
    }
}

if (!function_exists('hw_social_friend_requests_list')) {
    /** @return array{incoming:list<array>,outgoing:list<array>} */
    function hw_social_friend_requests_list($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $tbl = hw_social_table('hw_user_friend_requests');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $incoming_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT requester_id, created_at FROM %i WHERE recipient_id=%d AND status='pending' ORDER BY created_at DESC LIMIT 50",
            $tbl,
            $user_id
        ), ARRAY_A);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $outgoing_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT recipient_id, created_at FROM %i WHERE requester_id=%d AND status='pending' ORDER BY created_at DESC LIMIT 50",
            $tbl,
            $user_id
        ), ARRAY_A);
        $incoming = [];
        foreach ($incoming_rows ?: [] as $row) {
            if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only((int) ($row['requester_id'] ?? 0))) {
                continue;
            }
            $card = hw_social_user_card((int) ($row['requester_id'] ?? 0));
            $card['created_at'] = (string) ($row['created_at'] ?? '');
            $incoming[] = $card;
        }
        $outgoing = [];
        foreach ($outgoing_rows ?: [] as $row) {
            if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only((int) ($row['recipient_id'] ?? 0))) {
                continue;
            }
            $card = hw_social_user_card((int) ($row['recipient_id'] ?? 0));
            $card['created_at'] = (string) ($row['created_at'] ?? '');
            $outgoing[] = $card;
        }
        return ['incoming' => $incoming, 'outgoing' => $outgoing];
    }
}

if (!function_exists('hw_social_block_list')) {
    /** @return list<array<string,mixed>> */
    function hw_social_block_list($blocker_id) {
        global $wpdb;
        $blocker_id = absint($blocker_id);
        $tbl = hw_social_table('hw_user_blocks');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT blocked_id FROM %i WHERE blocker_id=%d ORDER BY created_at DESC LIMIT 100",
            $tbl,
            $blocker_id
        ));
        $out = [];
        foreach ($ids ?: [] as $id) {
            $out[] = hw_social_user_card((int) $id);
        }
        return $out;
    }
}

if (!function_exists('hw_social_profile_state')) {
    /**
     * @return array<string,mixed>
     */
    function hw_social_profile_state($profile_id, $viewer_id) {
        $profile_id = absint($profile_id);
        $viewer_id = absint($viewer_id);
        if ($viewer_id <= 0 || $profile_id <= 0 || $viewer_id === $profile_id) {
            return ['visible' => false];
        }
        return [
            'visible' => true,
            'following' => hw_user_is_following($viewer_id, $profile_id),
            'friend_status' => hw_user_friend_request_status($viewer_id, $profile_id),
            'blocked_by_viewer' => hw_user_is_blocked($viewer_id, $profile_id),
            'blocked_by_profile' => hw_user_is_blocked($profile_id, $viewer_id),
            'can_message' => function_exists('hw_dm_can_message') ? hw_dm_can_message($viewer_id, $profile_id) : false,
            'counts' => [
                'followers' => max(0, (int) get_user_meta($profile_id, 'hw_social_follower_count', true)),
                'following' => max(0, (int) get_user_meta($profile_id, 'hw_social_following_count', true)),
                'friends' => max(0, (int) get_user_meta($profile_id, 'hw_social_friend_count', true)),
            ],
        ];
    }
}

if (!function_exists('hw_social_render_profile_actions')) {
    function hw_social_render_profile_actions($profile_id, $viewer_id) {
        if (!hw_social_messaging_enabled()) {
            return;
        }
        $state = hw_social_profile_state($profile_id, $viewer_id);
        if (empty($state['visible'])) {
            return;
        }
        if (!empty($state['blocked_by_profile'])) {
            echo '<p class="hw-social-actions__muted">' . esc_html__('This member has restricted contact.', 'default') . '</p>';
            return;
        }
        $messages_url = function_exists('hw_messages_url') ? hw_messages_url() : home_url('/messages/');
        ?>
        <div class="hw-social-actions" data-hw-social-actions data-profile-user="<?php echo esc_attr((string) $profile_id); ?>">
            <?php if (empty($state['blocked_by_viewer'])) : ?>
                <button type="button" class="hw-profile__btn hw-profile__btn--ghost hw-social-actions__follow<?php echo !empty($state['following']) ? ' is-active' : ''; ?>" data-hw-social-follow>
                    <?php echo !empty($state['following']) ? esc_html__('Following member', 'default') : esc_html__('Follow member', 'default'); ?>
                </button>
                <?php
                $fs = (string) ($state['friend_status'] ?? 'none');
                if ($fs === 'friends') :
                    ?>
                    <button type="button" class="hw-profile__btn hw-profile__btn--ghost is-active" data-hw-social-unfriend><?php esc_html_e('Friends', 'default'); ?></button>
                <?php elseif ($fs === 'pending_out') : ?>
                    <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-social-cancel-request><?php esc_html_e('Request sent', 'default'); ?></button>
                <?php elseif ($fs === 'pending_in') : ?>
                    <button type="button" class="hw-profile__btn hw-profile__btn--primary" data-hw-social-accept><?php esc_html_e('Accept friend', 'default'); ?></button>
                    <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-social-decline><?php esc_html_e('Decline', 'default'); ?></button>
                <?php else : ?>
                    <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-social-friend-request><?php esc_html_e('Add friend', 'default'); ?></button>
                <?php endif; ?>
                <?php if (!empty($state['can_message'])) : ?>
                    <a class="hw-profile__btn hw-profile__btn--primary" href="<?php echo esc_url(add_query_arg('u', $profile_id, $messages_url)); ?>" data-hw-social-message><?php esc_html_e('Message', 'default'); ?></a>
                <?php endif; ?>
                <button type="button" class="hw-profile__btn hw-profile__btn--ghost hw-social-actions__block" data-hw-social-block><?php esc_html_e('Block', 'default'); ?></button>
            <?php else : ?>
                <button type="button" class="hw-profile__btn hw-profile__btn--ghost" data-hw-social-unblock><?php esc_html_e('Unblock', 'default'); ?></button>
            <?php endif; ?>
        </div>
        <?php
    }
}

if (!function_exists('hw_social_render_people_panel')) {
    function hw_social_render_people_panel($profile_id, $viewer_id, $is_self) {
        if (!hw_social_messaging_enabled()) {
            echo '<p class="hw-profile__hint">' . esc_html__('Member connections are not available.', 'default') . '</p>';
            return;
        }
        $profile_id = absint($profile_id);
        $friends = hw_social_friend_list($profile_id, 1, 24);
        $followers = hw_social_follow_list($profile_id, 'followers', 1, 24);
        $following = hw_social_follow_list($profile_id, 'following', 1, 24);
        $state = hw_social_profile_state($profile_id, $viewer_id);
        $counts = is_array($state['counts'] ?? null) ? $state['counts'] : [];
        ?>
        <section class="hw-profile__card hw-profile__people-panel">
            <div class="hw-profile__card-head">
                <h2><?php esc_html_e('People', 'default'); ?></h2>
                <p class="hw-profile__hint">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: friends 2: followers 3: following members */
                        __('%1$d friends · %2$d followers · %3$d following', 'default'),
                        (int) ($counts['friends'] ?? count($friends)),
                        (int) ($counts['followers'] ?? count($followers)),
                        (int) ($counts['following'] ?? count($following))
                    ));
                    ?>
                </p>
            </div>
            <?php if ($is_self && function_exists('hw_social_friend_requests_list')) :
                $reqs = hw_social_friend_requests_list($profile_id);
                $incoming = $reqs['incoming'] ?? [];
                if ($incoming) : ?>
                    <div class="hw-profile__people-section">
                        <h3><?php esc_html_e('Friend requests', 'default'); ?></h3>
                        <ul class="hw-profile__people-list">
                            <?php foreach ($incoming as $u) : ?>
                                <li>
                                    <a href="<?php echo esc_url((string) ($u['url'] ?? '#')); ?>"><?php echo esc_html((string) ($u['name'] ?? '')); ?></a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif;
            endif; ?>
            <?php
            $sections = [
                'friends' => [__('Friends', 'default'), $friends],
                'followers' => [__('Member followers', 'default'), $followers],
                'following' => [__('Members following', 'default'), $following],
            ];
            foreach ($sections as $key => $pair) :
                [$label, $users] = $pair;
                if (!$users) {
                    continue;
                }
                ?>
                <div class="hw-profile__people-section">
                    <h3><?php echo esc_html($label); ?></h3>
                    <ul class="hw-profile__people-list">
                        <?php foreach ($users as $u) : ?>
                            <li>
                                <?php if (!empty($u['avatar'])) : ?>
                                    <img src="<?php echo esc_url((string) $u['avatar']); ?>" alt="" width="32" height="32" loading="lazy" />
                                <?php endif; ?>
                                <a href="<?php echo esc_url((string) ($u['url'] ?? '#')); ?>"><?php echo esc_html((string) ($u['name'] ?? '')); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
            <?php if (!$friends && !$followers && !$following) : ?>
                <p class="hw-profile__hint"><?php esc_html_e('No member connections yet.', 'default'); ?></p>
            <?php endif; ?>
        </section>
        <?php
    }
}

if (!function_exists('hw_social_ajax_require')) {
    function hw_social_ajax_require() {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Login required', 'default')], 401);
        }
        if (!hw_social_messaging_enabled()) {
            wp_send_json_error(['message' => __('Unavailable.', 'default')], 503);
        }
        return get_current_user_id();
    }
}

add_action('wp_ajax_hw_social_follow_toggle', static function () {
    $uid = hw_social_ajax_require();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('social_follow', 60, 60);
    }
    $target = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    $result = hw_user_follow_toggle($uid, $target);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['error'] ?? __('Failed', 'default'))]);
    }
    wp_send_json_success([
        'following' => !empty($result['following']),
        'state' => hw_social_profile_state($target, $uid),
    ]);
});

add_action('wp_ajax_hw_social_follow_list', static function () {
    $uid = hw_social_ajax_require();
    $profile = isset($_POST['user_id']) ? absint($_POST['user_id']) : $uid;
    $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash((string) $_POST['mode'])) : 'followers';
    if (!in_array($mode, ['followers', 'following'], true)) {
        $mode = 'followers';
    }
    $viewer = get_current_user_id();
    if (
        $profile !== $viewer
        && function_exists('hw_account_profile_visible_to_viewer')
        && !hw_account_profile_visible_to_viewer($profile, $viewer)
    ) {
        wp_send_json_error(['message' => __('Not available.', 'default')], 403);
    }
    $page = isset($_POST['page']) ? max(1, absint($_POST['page'])) : 1;
    wp_send_json_success([
        'users' => hw_social_follow_list($profile, $mode, $page),
        'mode' => $mode,
    ]);
});

add_action('wp_ajax_hw_friend_request_send', static function () {
    $uid = hw_social_ajax_require();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('friend_request', 20, 3600);
    }
    $target = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    $result = hw_user_friend_request_send($uid, $target);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['error'] ?? __('Failed', 'default'))]);
    }
    wp_send_json_success(['state' => hw_social_profile_state($target, $uid)]);
});

add_action('wp_ajax_hw_friend_request_respond', static function () {
    $uid = hw_social_ajax_require();
    $requester = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    $accept = !empty($_POST['accept']);
    $result = hw_user_friend_request_respond($uid, $requester, $accept);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['error'] ?? __('Failed', 'default'))]);
    }
    wp_send_json_success(['state' => hw_social_profile_state($requester, $uid)]);
});

add_action('wp_ajax_hw_friend_request_cancel', static function () {
    $uid = hw_social_ajax_require();
    $target = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    hw_user_friend_request_cancel($uid, $target);
    wp_send_json_success(['state' => hw_social_profile_state($target, $uid)]);
});

add_action('wp_ajax_hw_friend_remove', static function () {
    $uid = hw_social_ajax_require();
    $target = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    hw_user_friend_remove($uid, $target);
    wp_send_json_success(['state' => hw_social_profile_state($target, $uid)]);
});

add_action('wp_ajax_hw_friend_list', static function () {
    $uid = hw_social_ajax_require();
    $profile = isset($_POST['user_id']) ? absint($_POST['user_id']) : $uid;
    $viewer = get_current_user_id();
    if (
        $profile !== $viewer
        && function_exists('hw_account_profile_visible_to_viewer')
        && !hw_account_profile_visible_to_viewer($profile, $viewer)
    ) {
        wp_send_json_error(['message' => __('Not available.', 'default')], 403);
    }
    $page = isset($_POST['page']) ? max(1, absint($_POST['page'])) : 1;
    wp_send_json_success(['users' => hw_social_friend_list($profile, $page)]);
});

add_action('wp_ajax_hw_friend_requests_list', static function () {
    $uid = hw_social_ajax_require();
    wp_send_json_success(hw_social_friend_requests_list($uid));
});

add_action('wp_ajax_hw_user_block_toggle', static function () {
    $uid = hw_social_ajax_require();
    $target = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    $result = hw_user_block_toggle($uid, $target);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['error'] ?? __('Failed', 'default'))]);
    }
    wp_send_json_success([
        'blocked' => !empty($result['blocked']),
        'state' => hw_social_profile_state($target, $uid),
    ]);
});

add_action('wp_ajax_hw_user_block_list', static function () {
    $uid = hw_social_ajax_require();
    wp_send_json_success(['users' => hw_social_block_list($uid)]);
});

// Guestbook block check is applied in HearthWriteProfileHearth.php via hw_user_block_either_way().
