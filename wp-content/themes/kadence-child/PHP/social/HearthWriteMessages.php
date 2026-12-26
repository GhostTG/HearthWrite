<?php
/**
 * Private 1:1 direct messages.
 *
 * @see docs/social-messaging-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_MESSAGES_DB_VERSION')) {
    define('HW_MESSAGES_DB_VERSION', '1.1.0');
}

if (!defined('HW_DM_BODY_MAX')) {
    define('HW_DM_BODY_MAX', 2000);
}

if (!function_exists('hw_messages_table')) {
    function hw_messages_table($suffix) {
        global $wpdb;
        if (function_exists('hw_table_name')) {
            return hw_table_name($suffix);
        }
        return $wpdb->prefix . $suffix;
    }
}

if (!function_exists('hw_messages_install')) {
    function hw_messages_install() {
        if (get_option('hw_messages_db_v') === HW_MESSAGES_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $conv = hw_messages_table('hw_dm_conversations');
        dbDelta("CREATE TABLE {$conv} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_a BIGINT UNSIGNED NOT NULL,
            user_b BIGINT UNSIGNED NOT NULL,
            last_message_at DATETIME NOT NULL,
            last_message_preview VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_pair (user_a, user_b),
            KEY idx_last (last_message_at)
        ) {$charset};");

        $msg = hw_messages_table('hw_dm_messages');
        dbDelta("CREATE TABLE {$msg} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            conversation_id BIGINT UNSIGNED NOT NULL,
            sender_id BIGINT UNSIGNED NOT NULL,
            body TEXT NOT NULL,
            deleted_by_sender TINYINT(1) NOT NULL DEFAULT 0,
            edited_at DATETIME NULL DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_conv_id (conversation_id, id)
        ) {$charset};");

        $read = hw_messages_table('hw_dm_read_state');
        dbDelta("CREATE TABLE {$read} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            conversation_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            last_read_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_conv_user (conversation_id, user_id)
        ) {$charset};");

        update_option('hw_messages_db_v', HW_MESSAGES_DB_VERSION, false);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_account_dm_policy_allowed')) {
    /** @return list<string> */
    function hw_account_dm_policy_allowed() {
        return ['everyone', 'followers', 'following', 'friends', 'nobody'];
    }
}

if (!function_exists('hw_account_dm_policy_get')) {
    /**
     * Recommended default: friends.
     *
     * @return string everyone|followers|following|friends|nobody
     */
    function hw_account_dm_policy_get($user_id = 0) {
        $user_id = absint($user_id) ?: get_current_user_id();
        $policy = sanitize_key((string) get_user_meta($user_id, 'hw_privacy_dm_policy', true));
        if (!in_array($policy, hw_account_dm_policy_allowed(), true)) {
            $policy = 'friends';
        }
        return $policy;
    }
}

if (!function_exists('hw_dm_can_message')) {
    function hw_dm_can_message($sender_id, $recipient_id, $existing_conversation = false) {
        $sender_id = absint($sender_id);
        $recipient_id = absint($recipient_id);
        if ($sender_id <= 0 || $recipient_id <= 0 || $sender_id === $recipient_id) {
            return false;
        }
        if (!function_exists('hw_social_messaging_enabled') || !hw_social_messaging_enabled()) {
            return false;
        }
        if (function_exists('hw_user_block_either_way') && hw_user_block_either_way($sender_id, $recipient_id)) {
            return false;
        }
        if (function_exists('hw_social_can_initiate') && !hw_social_can_initiate($sender_id)) {
            return false;
        }
        if (!function_exists('hw_social_user_exists') || !hw_social_user_exists($recipient_id)) {
            return false;
        }
        $policy = hw_account_dm_policy_get($recipient_id);
        if ($policy === 'nobody' && !$existing_conversation) {
            return false;
        }
        if ($existing_conversation) {
            return true;
        }
        if ($policy === 'everyone') {
            return true;
        }
        if ($policy === 'friends') {
            return function_exists('hw_user_are_friends') && hw_user_are_friends($sender_id, $recipient_id);
        }
        if ($policy === 'followers') {
            // Recipient allows people who follow them.
            return function_exists('hw_user_is_following') && hw_user_is_following($sender_id, $recipient_id);
        }
        if ($policy === 'following') {
            // Recipient allows people they follow.
            return function_exists('hw_user_is_following') && hw_user_is_following($recipient_id, $sender_id);
        }
        return false;
    }
}

if (!function_exists('hw_dm_can_participate')) {
    function hw_dm_can_participate($user_id, $conversation_id) {
        $conv = hw_dm_conversation_get($conversation_id);
        if (!$conv) {
            return false;
        }
        $user_id = absint($user_id);
        return $user_id === (int) $conv['user_a'] || $user_id === (int) $conv['user_b'];
    }
}

if (!function_exists('hw_dm_canonical_pair')) {
    /** @return array{0:int,1:int} */
    function hw_dm_canonical_pair($user_a, $user_b) {
        $user_a = absint($user_a);
        $user_b = absint($user_b);
        return $user_a < $user_b ? [$user_a, $user_b] : [$user_b, $user_a];
    }
}

if (!function_exists('hw_dm_other_user')) {
    function hw_dm_other_user(array $conv, $viewer_id) {
        $viewer_id = absint($viewer_id);
        if ($viewer_id === (int) $conv['user_a']) {
            return (int) $conv['user_b'];
        }
        if ($viewer_id === (int) $conv['user_b']) {
            return (int) $conv['user_a'];
        }
        return 0;
    }
}

if (!function_exists('hw_dm_conversation_get')) {
    /** @return array<string,mixed>|null */
    function hw_dm_conversation_get($conversation_id) {
        global $wpdb;
        $conversation_id = absint($conversation_id);
        if ($conversation_id <= 0) {
            return null;
        }
        $tbl = hw_messages_table('hw_dm_conversations');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d", $tbl, $conversation_id), ARRAY_A);
        return $row ?: null;
    }
}

if (!function_exists('hw_dm_conversation_find_or_create')) {
    function hw_dm_conversation_find_or_create($user_a, $user_b) {
        global $wpdb;
        [$low, $high] = hw_dm_canonical_pair($user_a, $user_b);
        if ($low <= 0 || $high <= 0) {
            return null;
        }
        $tbl = hw_messages_table('hw_dm_conversations');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE user_a=%d AND user_b=%d LIMIT 1",
            $tbl,
            $low,
            $high
        ), ARRAY_A);
        if ($row) {
            return $row;
        }
        if (!hw_dm_can_message($user_a, $user_b, false)) {
            return null;
        }
        $now = current_time('mysql');
        $wpdb->insert($tbl, [
            'user_a' => $low,
            'user_b' => $high,
            'last_message_at' => $now,
            'last_message_preview' => '',
            'created_at' => $now,
        ], ['%d', '%d', '%s', '%s', '%s']);
        $id = (int) $wpdb->insert_id;
        return hw_dm_conversation_get($id);
    }
}

if (!function_exists('hw_dm_message_preview')) {
    function hw_dm_message_preview($body) {
        $body = trim(wp_strip_all_tags((string) $body));
        if (mb_strlen($body) > 120) {
            $body = mb_substr($body, 0, 117) . '…';
        }
        return $body;
    }
}

if (!function_exists('hw_dm_send_message')) {
    /**
     * @return array{ok:bool,error?:string,message?:array<string,mixed>,conversation?:array<string,mixed>}
     */
    function hw_dm_send_message($sender_id, $recipient_id, $body, $conversation_id = 0) {
        global $wpdb;
        $sender_id = absint($sender_id);
        $recipient_id = absint($recipient_id);
        $body = trim(wp_strip_all_tags((string) $body));
        if ($body === '') {
            return ['ok' => false, 'error' => __('Message required.', 'default')];
        }
        if (mb_strlen($body) > HW_DM_BODY_MAX) {
            $body = mb_substr($body, 0, HW_DM_BODY_MAX);
        }
        $conv = null;
        if ($conversation_id > 0) {
            $conv = hw_dm_conversation_get($conversation_id);
            if (!$conv || !hw_dm_can_participate($sender_id, $conversation_id)) {
                return ['ok' => false, 'error' => __('Conversation not found.', 'default')];
            }
            $recipient_id = hw_dm_other_user($conv, $sender_id);
        }
        $existing = $conv !== null;
        if (!hw_dm_can_message($sender_id, $recipient_id, $existing)) {
            return ['ok' => false, 'error' => __('Cannot message this member.', 'default')];
        }
        if (!$conv) {
            $conv = hw_dm_conversation_find_or_create($sender_id, $recipient_id);
        }
        if (!$conv) {
            return ['ok' => false, 'error' => __('Could not start conversation.', 'default')];
        }
        $conv_id = (int) $conv['id'];
        $msg_tbl = hw_messages_table('hw_dm_messages');
        $now = current_time('mysql');
        $wpdb->insert($msg_tbl, [
            'conversation_id' => $conv_id,
            'sender_id' => $sender_id,
            'body' => $body,
            'deleted_by_sender' => 0,
            'created_at' => $now,
        ], ['%d', '%d', '%s', '%d', '%s']);
        $message_id = (int) $wpdb->insert_id;
        $preview = hw_dm_message_preview($body);
        $conv_tbl = hw_messages_table('hw_dm_conversations');
        $wpdb->update(
            $conv_tbl,
            ['last_message_at' => $now, 'last_message_preview' => $preview],
            ['id' => $conv_id],
            ['%s', '%s'],
            ['%d']
        );
        if (function_exists('hw_notifications_insert')) {
            $sender = get_userdata($sender_id);
            hw_notifications_insert('user_' . $recipient_id, 'dm_message', 0, 0, [
                'conversation_id' => $conv_id,
                'sender_id' => $sender_id,
                'sender_name' => $sender ? (string) $sender->display_name : '',
                'preview' => $preview,
            ]);
        }
        return [
            'ok' => true,
            'message' => [
                'id' => $message_id,
                'conversation_id' => $conv_id,
                'sender_id' => $sender_id,
                'body' => $body,
                'created_at' => $now,
            ],
            'conversation' => hw_dm_conversation_get($conv_id),
        ];
    }
}

if (!function_exists('hw_dm_ensure_edited_column')) {
    /** @return void */
    function hw_dm_ensure_edited_column() {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        global $wpdb;
        $tbl = hw_messages_table('hw_dm_messages');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $col = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $tbl, 'edited_at'));
        if (!$col) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query("ALTER TABLE {$tbl} ADD COLUMN edited_at DATETIME NULL DEFAULT NULL AFTER deleted_by_sender");
        }
    }
}

if (!function_exists('hw_dm_edit_message')) {
    /**
     * @param int    $user_id
     * @param int    $message_id
     * @param string $body
     * @return array{ok:bool,error?:string,conversation_id?:int,message_id?:int}
     */
    function hw_dm_edit_message($user_id, $message_id, $body) {
        global $wpdb;
        hw_dm_ensure_edited_column();
        $user_id = absint($user_id);
        $message_id = absint($message_id);
        $body = trim(sanitize_textarea_field((string) $body));
        if ($user_id <= 0 || $message_id <= 0) {
            return ['ok' => false, 'error' => __('Invalid message.', 'default')];
        }
        if ($body === '') {
            return ['ok' => false, 'error' => __('Message cannot be empty.', 'default')];
        }
        if (mb_strlen($body) > HW_DM_BODY_MAX) {
            return ['ok' => false, 'error' => __('Message is too long.', 'default')];
        }
        $tbl = hw_messages_table('hw_dm_messages');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $tbl, $message_id), ARRAY_A);
        if (!$row || (int) ($row['sender_id'] ?? 0) !== $user_id) {
            return ['ok' => false, 'error' => __('Not allowed.', 'default')];
        }
        if (!empty($row['deleted_by_sender'])) {
            return ['ok' => false, 'error' => __('Cannot edit a deleted message.', 'default')];
        }
        $now = current_time('mysql');
        $wpdb->update(
            $tbl,
            ['body' => $body, 'edited_at' => $now],
            ['id' => $message_id],
            ['%s', '%s'],
            ['%d']
        );
        $conv_id = (int) ($row['conversation_id'] ?? 0);
        if ($conv_id > 0) {
            $latest_id = (int) $wpdb->get_var($wpdb->prepare("SELECT MAX(id) FROM %i WHERE conversation_id=%d", $tbl, $conv_id));
            if ($latest_id === $message_id) {
                $conv_tbl = hw_messages_table('hw_dm_conversations');
                $wpdb->update(
                    $conv_tbl,
                    ['last_message_preview' => hw_dm_message_preview($body)],
                    ['id' => $conv_id],
                    ['%s'],
                    ['%d']
                );
            }
        }
        return ['ok' => true, 'conversation_id' => $conv_id, 'message_id' => $message_id];
    }
}

if (!function_exists('hw_dm_delete_message')) {
    /**
     * @param int $user_id
     * @param int $message_id
     * @return array{ok:bool,error?:string,conversation_id?:int,message_id?:int}
     */
    function hw_dm_delete_message($user_id, $message_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $message_id = absint($message_id);
        if ($user_id <= 0 || $message_id <= 0) {
            return ['ok' => false, 'error' => __('Invalid message.', 'default')];
        }
        $tbl = hw_messages_table('hw_dm_messages');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d LIMIT 1", $tbl, $message_id), ARRAY_A);
        if (!$row || (int) ($row['sender_id'] ?? 0) !== $user_id) {
            return ['ok' => false, 'error' => __('Not allowed.', 'default')];
        }
        $wpdb->update(
            $tbl,
            ['deleted_by_sender' => 1],
            ['id' => $message_id],
            ['%d'],
            ['%d']
        );
        $conv_id = (int) ($row['conversation_id'] ?? 0);
        if ($conv_id > 0) {
            $latest_id = (int) $wpdb->get_var($wpdb->prepare("SELECT MAX(id) FROM %i WHERE conversation_id=%d", $tbl, $conv_id));
            if ($latest_id === $message_id) {
                $conv_tbl = hw_messages_table('hw_dm_conversations');
                $wpdb->update(
                    $conv_tbl,
                    ['last_message_preview' => __('Message deleted', 'default')],
                    ['id' => $conv_id],
                    ['%s'],
                    ['%d']
                );
            }
        }
        return ['ok' => true, 'conversation_id' => $conv_id, 'message_id' => $message_id];
    }
}

if (!function_exists('hw_dm_messages_list')) {
    /** @return list<array<string,mixed>> */
    function hw_dm_messages_list($conversation_id, $user_id, $before_id = 0, $limit = 40) {
        global $wpdb;
        hw_dm_ensure_edited_column();
        $conversation_id = absint($conversation_id);
        $user_id = absint($user_id);
        $before_id = absint($before_id);
        $limit = max(1, min(80, (int) $limit));
        if (!hw_dm_can_participate($user_id, $conversation_id)) {
            return [];
        }
        $conv = hw_dm_conversation_get($conversation_id);
        $other_id = $conv ? hw_dm_other_user($conv, $user_id) : 0;
        $other_last_read = 0;
        if ($other_id > 0) {
            $read_tbl = hw_messages_table('hw_dm_read_state');
            $other_last_read = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT last_read_message_id FROM %i WHERE conversation_id=%d AND user_id=%d LIMIT 1",
                $read_tbl,
                $conversation_id,
                $other_id
            ));
        }
        $tbl = hw_messages_table('hw_dm_messages');
        if ($before_id > 0) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE conversation_id=%d AND id < %d ORDER BY id DESC LIMIT %d",
                $tbl,
                $conversation_id,
                $before_id,
                $limit
            ), ARRAY_A);
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE conversation_id=%d ORDER BY id DESC LIMIT %d",
                $tbl,
                $conversation_id,
                $limit
            ), ARRAY_A);
        }
        $out = [];
        foreach (array_reverse($rows ?: []) as $row) {
            $msg_id = (int) ($row['id'] ?? 0);
            $sender_id = (int) ($row['sender_id'] ?? 0);
            $mine = ($sender_id === $user_id);
            $deleted = !empty($row['deleted_by_sender']);
            $created = (string) ($row['created_at'] ?? '');
            $edited_at = (string) ($row['edited_at'] ?? '');
            $ts = $created !== '' ? strtotime($created) : false;
            $out[] = [
                'id' => $msg_id,
                'sender_id' => $sender_id,
                'body' => $deleted ? '' : (string) ($row['body'] ?? ''),
                'deleted' => $deleted,
                'edited' => !$deleted && $edited_at !== '',
                'edited_at' => $edited_at,
                'mine' => $mine,
                'status' => ($mine && !$deleted) ? ($msg_id <= $other_last_read ? 'read' : 'delivered') : '',
                'created_at' => $created,
                'created_at_relative' => $created !== '' && function_exists('hw_messages_format_thread_time')
                    ? hw_messages_format_thread_time($created)
                    : '',
                'created_at_iso' => $ts ? gmdate('c', $ts) : '',
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_dm_mark_read')) {
    function hw_dm_mark_read($conversation_id, $user_id, $message_id = 0) {
        global $wpdb;
        $conversation_id = absint($conversation_id);
        $user_id = absint($user_id);
        if (!hw_dm_can_participate($user_id, $conversation_id)) {
            return false;
        }
        if ($message_id <= 0) {
            $msg_tbl = hw_messages_table('hw_dm_messages');
            $message_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT MAX(id) FROM %i WHERE conversation_id=%d",
                $msg_tbl,
                $conversation_id
            ));
        }
        $read_tbl = hw_messages_table('hw_dm_read_state');
        $now = current_time('mysql');
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE conversation_id=%d AND user_id=%d",
            $read_tbl,
            $conversation_id,
            $user_id
        ));
        if ($existing) {
            $wpdb->update(
                $read_tbl,
                ['last_read_message_id' => $message_id, 'updated_at' => $now],
                ['id' => (int) $existing],
                ['%d', '%s'],
                ['%d']
            );
        } else {
            $wpdb->insert($read_tbl, [
                'conversation_id' => $conversation_id,
                'user_id' => $user_id,
                'last_read_message_id' => $message_id,
                'updated_at' => $now,
            ], ['%d', '%d', '%d', '%s']);
        }
        return true;
    }
}

if (!function_exists('hw_dm_unread_count_for_user')) {
    function hw_dm_unread_count_for_user($user_id) {
        global $wpdb;
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return 0;
        }
        $conv_tbl = hw_messages_table('hw_dm_conversations');
        $msg_tbl = hw_messages_table('hw_dm_messages');
        $read_tbl = hw_messages_table('hw_dm_read_state');
        return max(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i m
            INNER JOIN %i c ON c.id = m.conversation_id
            LEFT JOIN %i r ON r.conversation_id = c.id AND r.user_id = %d
            WHERE (c.user_a = %d OR c.user_b = %d)
              AND m.sender_id <> %d
              AND m.id > IFNULL(r.last_read_message_id, 0)",
            $msg_tbl,
            $conv_tbl,
            $read_tbl,
            $user_id,
            $user_id,
            $user_id,
            $user_id
        )));
    }
}

if (!function_exists('hw_dm_thread_unread_count')) {
    function hw_dm_thread_unread_count($conversation_id, $user_id) {
        global $wpdb;
        $conversation_id = absint($conversation_id);
        $user_id = absint($user_id);
        $msg_tbl = hw_messages_table('hw_dm_messages');
        $read_tbl = hw_messages_table('hw_dm_read_state');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $last_read = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT last_read_message_id FROM %i WHERE conversation_id=%d AND user_id=%d",
            $read_tbl,
            $conversation_id,
            $user_id
        ));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return max(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE conversation_id=%d AND sender_id <> %d AND id > %d",
            $msg_tbl,
            $conversation_id,
            $user_id,
            $last_read
        )));
    }
}

if (!function_exists('hw_dm_threads_for_user')) {
    /** @return list<array<string,mixed>> */
    function hw_dm_threads_for_user($user_id, $limit = 40) {
        global $wpdb;
        $user_id = absint($user_id);
        $limit = max(1, min(60, (int) $limit));
        $tbl = hw_messages_table('hw_dm_conversations');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE user_a=%d OR user_b=%d ORDER BY last_message_at DESC LIMIT %d",
            $tbl,
            $user_id,
            $user_id,
            $limit
        ), ARRAY_A);
        $out = [];
        foreach ($rows ?: [] as $row) {
            $other_id = hw_dm_other_user($row, $user_id);
            $card = function_exists('hw_social_user_card') ? hw_social_user_card($other_id) : ['id' => $other_id];
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'other' => $card,
                'preview' => (string) ($row['last_message_preview'] ?? ''),
                'last_message_at' => (string) ($row['last_message_at'] ?? ''),
                'unread' => hw_dm_thread_unread_count((int) $row['id'], $user_id),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_messages_url')) {
    function hw_messages_url() {
        return function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('messages', '/messages/')
            : home_url('/messages/');
    }
}

if (!function_exists('hw_messages_ensure_page')) {
    function hw_messages_ensure_page() {
        if (get_option('hw_messages_page_v') === '1') {
            return;
        }
        $existing = get_page_by_path('messages');
        if (!$existing instanceof WP_Post) {
            wp_insert_post([
                'post_title' => __('Messages', 'default'),
                'post_name' => 'messages',
                'post_content' => '[hearthwrite_messages]',
                'post_status' => 'publish',
                'post_type' => 'page',
            ]);
        }
        update_option('hw_messages_page_v', '1', false);
    }
}
add_action('init', 'hw_messages_ensure_page', 32);

if (!function_exists('hw_messages_ajax_require')) {
    function hw_messages_ajax_require() {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Login required', 'default')], 401);
        }
        if (!function_exists('hw_social_messaging_enabled') || !hw_social_messaging_enabled()) {
            wp_send_json_error(['message' => __('Unavailable.', 'default')], 503);
        }
        return get_current_user_id();
    }
}

add_action('wp_ajax_hw_dm_send', static function () {
    $uid = hw_messages_ajax_require();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('dm_send', 30, 60);
    }
    $recipient = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    $conv_id = isset($_POST['conversation_id']) ? absint($_POST['conversation_id']) : 0;
    $body = isset($_POST['body']) ? sanitize_textarea_field(wp_unslash((string) $_POST['body'])) : '';
    $result = hw_dm_send_message($uid, $recipient, $body, $conv_id);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => (string) ($result['error'] ?? __('Failed', 'default'))]);
    }
    wp_send_json_success([
        'message' => $result['message'],
        'conversation_id' => (int) ($result['message']['conversation_id'] ?? 0),
    ]);
});

add_action('wp_ajax_hw_dm_threads', static function () {
    $uid = hw_messages_ajax_require();
    wp_send_json_success(['threads' => hw_dm_threads_for_user($uid)]);
});

add_action('wp_ajax_hw_dm_messages', static function () {
    $uid = hw_messages_ajax_require();
    $conv_id = isset($_POST['conversation_id']) ? absint($_POST['conversation_id']) : 0;
    $before = isset($_POST['before_id']) ? absint($_POST['before_id']) : 0;
    if (!hw_dm_can_participate($uid, $conv_id)) {
        wp_send_json_error(['message' => __('Not allowed.', 'default')], 403);
    }
    wp_send_json_success([
        'messages' => hw_dm_messages_list($conv_id, $uid, $before),
    ]);
});

add_action('wp_ajax_hw_dm_mark_read', static function () {
    $uid = hw_messages_ajax_require();
    $conv_id = isset($_POST['conversation_id']) ? absint($_POST['conversation_id']) : 0;
    $msg_id = isset($_POST['message_id']) ? absint($_POST['message_id']) : 0;
    hw_dm_mark_read($conv_id, $uid, $msg_id);
    wp_send_json_success([
        'unread_total' => hw_dm_unread_count_for_user($uid),
    ]);
});

add_action('wp_ajax_hw_dm_unread_count', static function () {
    $uid = hw_messages_ajax_require();
    wp_send_json_success(['count' => hw_dm_unread_count_for_user($uid)]);
});

add_action('wp_ajax_hw_dm_start', static function () {
    $uid = hw_messages_ajax_require();
    $target = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    if (!hw_dm_can_message($uid, $target, false)) {
        wp_send_json_error(['message' => __('Cannot message this member.', 'default')], 403);
    }
    $conv = hw_dm_conversation_find_or_create($uid, $target);
    if (!$conv) {
        wp_send_json_error(['message' => __('Could not start conversation.', 'default')], 500);
    }
    wp_send_json_success([
        'conversation_id' => (int) $conv['id'],
        'other' => function_exists('hw_social_user_card') ? hw_social_user_card($target) : ['id' => $target],
    ]);
});

add_action('wp_ajax_hw_dm_edit', static function () {
    $uid = hw_messages_ajax_require();
    $msg_id = isset($_POST['message_id']) ? absint($_POST['message_id']) : 0;
    $body = isset($_POST['body']) ? sanitize_textarea_field(wp_unslash((string) $_POST['body'])) : '';
    $res = hw_dm_edit_message($uid, $msg_id, $body);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['error'] ?? __('Could not edit.', 'default'))], 400);
    }
    $cid = (int) ($res['conversation_id'] ?? 0);
    wp_send_json_success([
        'ok' => true,
        'conversation_id' => $cid,
        'messages' => $cid > 0 ? hw_dm_messages_list($cid, $uid, 0, 50) : [],
        'threads' => hw_dm_threads_for_user($uid, 40),
    ]);
});

add_action('wp_ajax_hw_dm_delete', static function () {
    $uid = hw_messages_ajax_require();
    $msg_id = isset($_POST['message_id']) ? absint($_POST['message_id']) : 0;
    $res = hw_dm_delete_message($uid, $msg_id);
    if (empty($res['ok'])) {
        wp_send_json_error(['message' => (string) ($res['error'] ?? __('Could not delete.', 'default'))], 400);
    }
    $cid = (int) ($res['conversation_id'] ?? 0);
    wp_send_json_success([
        'ok' => true,
        'conversation_id' => $cid,
        'messages' => $cid > 0 ? hw_dm_messages_list($cid, $uid, 0, 50) : [],
        'threads' => hw_dm_threads_for_user($uid, 40),
    ]);
});

add_filter('hw_global_nav_dm_unread_count', static function ($count, $user_id) {
    if (!function_exists('hw_social_messaging_enabled') || !hw_social_messaging_enabled()) {
        return 0;
    }
    return hw_dm_unread_count_for_user($user_id);
}, 10, 2);

if (!function_exists('hw_global_nav_dm_unread_count')) {
    function hw_global_nav_dm_unread_count($user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return 0;
        }
        return max(0, (int) apply_filters('hw_global_nav_dm_unread_count', 0, $user_id));
    }
}

if (!function_exists('hw_messages_is_page')) {
    function hw_messages_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        return $post->post_name === 'messages'
            || has_shortcode((string) $post->post_content, 'hearthwrite_messages');
    }
}

if (!function_exists('hw_messages_format_thread_time')) {
    function hw_messages_format_thread_time($mysql_datetime) {
        if (function_exists('hw_notifications_relative_time')) {
            return hw_notifications_relative_time($mysql_datetime);
        }
        $ts = strtotime((string) $mysql_datetime);
        if (!$ts) {
            return '';
        }
        return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $ts);
    }
}


function hw_messages_load_php_render() {
    static $loaded = false;
    if ($loaded || function_exists('hw_messages_shortcode_php')) {
        $loaded = true;
        return;
    }
    $path = __DIR__ . '/HearthWriteMessagesRender.php';
    if (is_readable($path)) {
        require_once $path;
    }
    $loaded = true;
}

if (!function_exists('hw_messages_shortcode')) {
    function hw_messages_shortcode() {
        if (function_exists('hw_messages_react_enabled') && hw_messages_react_enabled()) {
            if (function_exists('hw_messages_prepare_react_island_assets')) {
                hw_messages_prepare_react_island_assets();
            }
            if (function_exists('hw_messages_render_react_island_markup')) {
                return hw_messages_render_react_island_markup();
            }
        }
        hw_messages_load_php_render();
        if (function_exists('hw_messages_shortcode_php')) {
            return hw_messages_shortcode_php();
        }
        return '';
    }
}
add_shortcode('hearthwrite_messages', 'hw_messages_shortcode');



if (!function_exists('hw_messages_enqueue_styles')) {
    function hw_messages_enqueue_styles() {
        static $done = false;
        if ($done) {
            return;
        }
        if (
            function_exists('hw_messages_react_enabled') && hw_messages_react_enabled()
            && function_exists('hw_messages_is_page') && hw_messages_is_page()
        ) {
            return;
        }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $css = $dir . 'CSS/HearthWriteMessages.css';
        if (!is_readable($css)) {
            return;
        }
        $deps = [];
        if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
            $deps[] = 'kchw-hw-design-tokens';
        }
        if (wp_style_is('kchw-hw-controls', 'registered') || wp_style_is('kchw-hw-controls', 'enqueued')) {
            $deps[] = 'kchw-hw-controls';
        }
        wp_enqueue_style('hearthwrite-messages', $uri . 'CSS/HearthWriteMessages.css', $deps, (string) filemtime($css));
        $done = true;
    }
}

if (!function_exists('hw_messages_enqueue_assets')) {
    function hw_messages_enqueue_assets() {
        if (!hw_social_messaging_enabled()) {
            return;
        }
        $on_page = function_exists('hw_messages_is_page') && hw_messages_is_page();
        if ($on_page) {
            if (function_exists('hw_messages_react_enabled') && hw_messages_react_enabled()) {
                return;
            }
            hw_messages_enqueue_styles();
            $dir = trailingslashit(get_stylesheet_directory());
            $uri = trailingslashit(get_stylesheet_directory_uri());
            $js = $dir . 'JS/HearthWriteMessages.js';
            if (is_readable($js) && is_user_logged_in()) {
                $deps = [];
                if (wp_script_is('kchw-hw-toast', 'registered') || wp_script_is('kchw-hw-toast', 'enqueued')) {
                    $deps[] = 'kchw-hw-toast';
                }
                wp_enqueue_script('hearthwrite-messages', $uri . 'JS/HearthWriteMessages.js', $deps, (string) filemtime($js), true);
                wp_localize_script('hearthwrite-messages', 'hwMessages', [
                    'ajax' => admin_url('admin-ajax.php'),
                    'i18n' => [
                        'sendFailed' => __('Could not send message.', 'default'),
                        'loadFailed' => __('Could not load messages.', 'default'),
                        'emptyThread' => __('Say hello — your first message starts the conversation.', 'default'),
                        'deleted' => __('(message removed)', 'default'),
                        'today' => __('Today', 'default'),
                        'yesterday' => __('Yesterday', 'default'),
                    ],
                ]);
            }
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_messages_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (function_exists('hw_messages_is_page') && hw_messages_is_page()) {
        $classes[] = 'hw-messages-page';
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

if (!function_exists('hw_social_enqueue_profile_assets')) {
    function hw_social_enqueue_profile_assets() {
        if (!hw_social_messaging_enabled() || !is_user_logged_in()) {
            return;
        }
        if (!function_exists('hw_profile_is_page') || !hw_profile_is_page()) {
            return;
        }
        if (function_exists('hw_messages_enqueue_styles')) {
            hw_messages_enqueue_styles();
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $js = $dir . '/JS/HearthWriteSocial.js';
        if (is_readable($js)) {
            wp_enqueue_script('hearthwrite-social', $uri . '/JS/HearthWriteSocial.js', [], (string) filemtime($js), true);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_social_enqueue_profile_assets', 100);
