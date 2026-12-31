<?php
/**
 * Community AJAX write handlers: join, member listing, topics, replies, votes,
 * reactions, reports, author edit/delete, and moderation.
 *
 * Split out of HearthWriteCommunity.php. Every action here is described in
 * hw_ajax_action_registry(), which enforces auth and rate limits pre-dispatch.
 *
 * @see docs/module-split-plan-phase2.md
 * @see docs/social-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_community_author_edit_window_seconds')) {
    /**
     * Seconds after creation during which an author may always edit/delete their post or reply
     * even after replies arrive. Posts/replies with 0 replies may be edited/deleted anytime.
     *
     * @return int
     */
    function hw_community_author_edit_window_seconds() {
        $default = defined('MINUTE_IN_SECONDS') ? 30 * MINUTE_IN_SECONDS : 1800;
        return max(0, (int) apply_filters('hw_community_author_edit_window_seconds', $default));
    }
}

if (!function_exists('hw_community_can_author_modify_topic')) {
    /**
     * True when viewer is the topic author and either has 0 replies or is within the edit window.
     *
     * @param array<string,mixed> $topic
     * @param int                 $viewer_id
     * @param int|null            $now_ts Optional unix timestamp override for testing.
     * @return bool
     */
    function hw_community_can_author_modify_topic(array $topic, $viewer_id = 0, $now_ts = null) {
        $viewer_id = $viewer_id > 0 ? (int) $viewer_id : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        $author_id = (int) ($topic['author_user_id'] ?? 0);
        if ($viewer_id <= 0 || $author_id <= 0 || $author_id !== $viewer_id) {
            return false;
        }
        $reply_count = max(0, (int) ($topic['reply_count'] ?? 0));
        if ($reply_count === 0) {
            return true;
        }
        $created_ts = !empty($topic['created_at']) ? strtotime((string) $topic['created_at']) : false;
        if (!$created_ts) {
            return false;
        }
        $now = $now_ts !== null ? (int) $now_ts : (function_exists('current_time') ? (int) current_time('timestamp') : time());
        return ($now - $created_ts) <= hw_community_author_edit_window_seconds();
    }
}

if (!function_exists('hw_community_can_author_modify_reply')) {
    /**
     * True when viewer is the reply author and either has no child replies or is within the edit window.
     *
     * @param array<string,mixed> $reply
     * @param int                 $viewer_id
     * @param bool                $has_children
     * @param int|null            $now_ts Optional unix timestamp override for testing.
     * @return bool
     */
    function hw_community_can_author_modify_reply(array $reply, $viewer_id = 0, $has_children = false, $now_ts = null) {
        $viewer_id = $viewer_id > 0 ? (int) $viewer_id : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);
        $author_id = (int) ($reply['author_user_id'] ?? 0);
        if ($viewer_id <= 0 || $author_id <= 0 || $author_id !== $viewer_id) {
            return false;
        }
        if (!$has_children) {
            return true;
        }
        $created_ts = !empty($reply['created_at']) ? strtotime((string) $reply['created_at']) : false;
        if (!$created_ts) {
            return false;
        }
        $now = $now_ts !== null ? (int) $now_ts : (function_exists('current_time') ? (int) current_time('timestamp') : time());
        return ($now - $created_ts) <= hw_community_author_edit_window_seconds();
    }
}

add_filter('hw_ajax_action_registry', static function ($registry) {
    if (!is_array($registry)) {
        return $registry;
    }
    $additions = [
        'hw_community_edit_topic' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 60],
        'hw_community_delete_topic' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 60],
        'hw_community_edit_reply' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 20, 'window' => 60],
        'hw_community_delete_reply' => ['mutating' => true, 'auth' => 'login', 'nonce' => 'hw_story_nonce', 'limit' => 15, 'window' => 60],
    ];
    foreach ($additions as $action => $desc) {
        if (!isset($registry[$action])) {
            $registry[$action] = $desc;
        }
    }
    return $registry;
});

add_action('wp_ajax_hw_community_join', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Log in to join a community.', 'default')], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_join', 40, 60);
    }
    $scope_type = isset($_POST['scope_type']) ? sanitize_key(wp_unslash((string) $_POST['scope_type'])) : '';
    $scope_id = isset($_POST['scope_id']) ? absint($_POST['scope_id']) : 0;
    $leave = !empty($_POST['leave']);
    $result = $leave
        ? hw_community_leave($scope_type, $scope_id)
        : hw_community_join($scope_type, $scope_id);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], 400);
    }
    wp_send_json_success($result);
});
add_action('wp_ajax_nopriv_hw_community_join', static function () {
    wp_send_json_error(['message' => __('Log in to join a community.', 'default'), 'login' => true], 401);
});

add_action('wp_ajax_hw_community_list_members', 'hw_community_ajax_list_members');
add_action('wp_ajax_nopriv_hw_community_list_members', 'hw_community_ajax_list_members');
if (!function_exists('hw_community_ajax_list_members')) {
    function hw_community_ajax_list_members() {
        check_ajax_referer('hw_story_nonce', 'nonce');
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('community_list_members', 60, 60);
        }
        $scope_type = isset($_POST['scope_type']) ? sanitize_key(wp_unslash((string) $_POST['scope_type'])) : '';
        $scope_id = isset($_POST['scope_id']) ? absint($_POST['scope_id']) : 0;
        $limit = isset($_POST['limit']) ? absint($_POST['limit']) : 40;
        $offset = isset($_POST['offset']) ? absint($_POST['offset']) : 0;
        $limit = max(1, min(50, $limit));
        $offset = max(0, min(500, $offset));
        if ($scope_id <= 0 || !in_array($scope_type, ['story', 'genre'], true)) {
            wp_send_json_error(['message' => __('Invalid community.', 'default')], 400);
        }
        $total = hw_community_member_count($scope_type, $scope_id);
        $members = hw_community_list_members($scope_type, $scope_id, $limit, $offset);
        wp_send_json_success([
            'members' => $members,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => ($offset + count($members)) < $total,
        ]);
    }
}

add_action('wp_ajax_hw_community_create_topic', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
        wp_send_json_error(['message' => __('Your account is restricted from posting.', 'default')], 403);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_topic', 8, 300);
    }
    $scope_type = isset($_POST['scope_type']) ? sanitize_key(wp_unslash((string) $_POST['scope_type'])) : '';
    $scope_id = isset($_POST['scope_id']) ? absint($_POST['scope_id']) : 0;
    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
    $body = isset($_POST['body']) ? sanitize_textarea_field(wp_unslash((string) $_POST['body'])) : '';
    $tag_raw = isset($_POST['tag']) ? sanitize_text_field(wp_unslash((string) $_POST['tag'])) : '';
    $spoiler_chapter = isset($_POST['spoiler_chapter']) ? min(9999, absint($_POST['spoiler_chapter'])) : 0;
    if ($scope_type === 'platform') {
        $scope_id = 0;
        $tag = function_exists('hw_suggestions_sanitize_category')
            ? hw_suggestions_sanitize_category($tag_raw)
            : sanitize_key($tag_raw);
        if ($tag === '') {
            $tag = 'bug';
        }
        if ($title === '' || $body === '') {
            wp_send_json_error(['message' => 'Invalid suggestion'], 400);
        }
    } else {
        $tag = hw_community_sanitize_topic_tag($tag_raw);
        if ($tag === '') {
            $tag = 'discussion';
        }
        if (!in_array($scope_type, ['story', 'genre'], true) || $scope_id <= 0 || $title === '' || $body === '') {
            wp_send_json_error(['message' => 'Invalid topic'], 400);
        }
        if ($scope_type === 'story' && get_post_type($scope_id) !== 'story') {
            wp_send_json_error(['message' => 'Invalid story'], 400);
        }
        if ($scope_type === 'genre') {
            $term = get_term($scope_id);
            if (!$term || is_wp_error($term)) {
                wp_send_json_error(['message' => 'Invalid genre'], 400);
            }
        }
    }
    global $wpdb;
    $topics_table = hw_community_table('hw_community_topics');
    $has_spoiler_col = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $topics_table, 'spoiler_chapter'));
    if (!$has_spoiler_col) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
        $wpdb->query($wpdb->prepare(
            "ALTER TABLE %i ADD COLUMN spoiler_chapter INT UNSIGNED NOT NULL DEFAULT 0 AFTER topic_kind",
            $topics_table
        ));
        $has_spoiler_col = true;
    }
    $now = current_time('mysql');
    $insert_data = [
        'scope_type' => $scope_type,
        'scope_id' => $scope_id,
        'title' => $title,
        'body' => $body,
        'author_user_id' => get_current_user_id(),
        'reply_count' => 0,
        'up_count' => 0,
        'down_count' => 0,
        'score' => 0,
        'status' => 'visible',
        'tag' => $tag,
        'last_activity_at' => $now,
        'created_at' => $now,
    ];
    $insert_fmt = ['%s', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s'];
    $insert_data['spoiler_chapter'] = $scope_type === 'story' ? $spoiler_chapter : 0;
    $insert_fmt[] = '%d';
    $wpdb->insert($topics_table, $insert_data, $insert_fmt);
    $id = (int) $wpdb->insert_id;
    if ($scope_type !== 'platform') {
        hw_community_recalc_user_reputation(get_current_user_id(), $scope_type, $scope_id);
        hw_community_join($scope_type, $scope_id, get_current_user_id());
    }
    $topic_url = ($scope_type === 'platform' && function_exists('hw_suggestions_topic_url'))
        ? hw_suggestions_topic_url($id)
        : add_query_arg('hw_topic', $id, hw_community_space_url($scope_type, $scope_id));
    wp_send_json_success([
        'topic_id' => $id,
        'url' => $topic_url,
    ]);
});

add_action('wp_ajax_hw_community_edit_topic', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $uid = get_current_user_id();
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($uid)) {
        wp_send_json_error(['message' => __('Your account is restricted from posting.', 'default')], 403);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_edit_topic', 20, 60);
    }
    $topic_id = isset($_POST['topic_id']) ? absint($_POST['topic_id']) : 0;
    $title = isset($_POST['title']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['title']))) : '';
    $body = isset($_POST['body']) ? trim(sanitize_textarea_field(wp_unslash((string) $_POST['body']))) : '';
    if ($topic_id <= 0 || $title === '' || $body === '') {
        wp_send_json_error(['message' => __('Title and details are required.', 'default')], 400);
    }
    $topic = hw_community_get_topic($topic_id);
    if (!$topic) {
        wp_send_json_error(['message' => __('Topic not found.', 'default')], 404);
    }
    if (!hw_community_can_author_modify_topic($topic, $uid)) {
        wp_send_json_error(['message' => __('You can no longer edit this post.', 'default')], 403);
    }
    $title = substr($title, 0, 191);
    $body = substr($body, 0, 4000);
    $update = ['title' => $title, 'body' => $body];
    $fmt = ['%s', '%s'];
    if (isset($_POST['tag'])) {
        $tag_raw = sanitize_text_field(wp_unslash((string) $_POST['tag']));
        $scope_type = (string) ($topic['scope_type'] ?? '');
        $tag = ($scope_type === 'platform' && function_exists('hw_suggestions_sanitize_category'))
            ? hw_suggestions_sanitize_category($tag_raw)
            : hw_community_sanitize_topic_tag($tag_raw);
        if ($tag !== '') {
            $update['tag'] = $tag;
            $fmt[] = '%s';
        }
    }
    global $wpdb;
    $updated = $wpdb->update(
        hw_community_table('hw_community_topics'),
        $update,
        ['id' => $topic_id],
        $fmt,
        ['%d']
    );
    if ($updated === false) {
        wp_send_json_error(['message' => __('Could not save changes.', 'default')], 500);
    }
    $body_html = function_exists('hw_format_inline_spoilers_html')
        ? hw_format_inline_spoilers_html($body, false)
        : nl2br(esc_html($body));
    wp_send_json_success([
        'topic_id' => $topic_id,
        'title' => $title,
        'body' => $body,
        'body_html' => $body_html,
        'tag' => $update['tag'] ?? (string) ($topic['tag'] ?? ''),
    ]);
});

add_action('wp_ajax_hw_community_delete_topic', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $uid = get_current_user_id();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_delete_topic', 15, 60);
    }
    $topic_id = isset($_POST['topic_id']) ? absint($_POST['topic_id']) : 0;
    if ($topic_id <= 0) {
        wp_send_json_error(['message' => __('Invalid topic.', 'default')], 400);
    }
    $topic = hw_community_get_topic($topic_id);
    if (!$topic) {
        wp_send_json_error(['message' => __('Topic not found.', 'default')], 404);
    }
    if (!hw_community_can_author_modify_topic($topic, $uid)) {
        wp_send_json_error(['message' => __('You can no longer delete this post.', 'default')], 403);
    }
    global $wpdb;
    $topics_t = hw_community_table('hw_community_topics');
    $replies_t = hw_community_table('hw_community_replies');
    $votes_t = hw_community_table('hw_community_votes');
    $react_t = hw_community_table('hw_community_reactions');
    $deleted = $wpdb->delete($topics_t, ['id' => $topic_id], ['%d']);
    if ($deleted === false) {
        wp_send_json_error(['message' => __('Could not delete post.', 'default')], 500);
    }
    $wpdb->delete($replies_t, ['topic_id' => $topic_id], ['%d']);
    $wpdb->delete($votes_t, ['target_type' => 'topic', 'target_id' => $topic_id], ['%s', '%d']);
    $wpdb->delete($react_t, ['target_type' => 'topic', 'target_id' => $topic_id], ['%s', '%d']);
    if (function_exists('hw_suggestions_meta_table') && function_exists('hw_suggestions_meta_table_exists') && hw_suggestions_meta_table_exists()) {
        $wpdb->delete(hw_suggestions_meta_table(), ['topic_id' => $topic_id], ['%d']);
    }
    $scope_type = (string) ($topic['scope_type'] ?? '');
    $scope_id = (int) ($topic['scope_id'] ?? 0);
    if ($scope_type !== 'platform' && function_exists('hw_community_recalc_user_reputation')) {
        hw_community_recalc_user_reputation($uid, $scope_type, $scope_id);
    }
    $redirect_url = ($scope_type === 'platform' && function_exists('hw_suggestions_home_url'))
        ? hw_suggestions_home_url()
        : hw_community_space_url($scope_type, $scope_id);
    wp_send_json_success([
        'ok' => true,
        'topic_id' => $topic_id,
        'redirect_url' => $redirect_url,
    ]);
});

add_action('wp_ajax_hw_community_create_reply', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
        wp_send_json_error(['message' => __('Your account is restricted from posting.', 'default')], 403);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_reply', 20, 60);
    }
    $topic_id = isset($_POST['topic_id']) ? absint($_POST['topic_id']) : 0;
    $parent_reply_id = isset($_POST['parent_reply_id']) ? absint($_POST['parent_reply_id']) : 0;
    $body = isset($_POST['body']) ? sanitize_textarea_field(wp_unslash((string) $_POST['body'])) : '';
    $topic = hw_community_get_topic($topic_id);
    if (!$topic || $body === '') {
        wp_send_json_error(['message' => 'Invalid reply'], 400);
    }
    if ($parent_reply_id > 0) {
        global $wpdb;
        $parent = $wpdb->get_row($wpdb->prepare(
            'SELECT id, topic_id FROM %i WHERE id=%d',
            hw_community_table('hw_community_replies'),
            $parent_reply_id
        ), ARRAY_A);
        if (!$parent || (int) $parent['topic_id'] !== $topic_id) {
            wp_send_json_error(['message' => 'Invalid parent reply'], 400);
        }
    }
    global $wpdb;
    $now = current_time('mysql');
    $wpdb->insert(
        hw_community_table('hw_community_replies'),
        [
            'topic_id' => $topic_id,
            'parent_reply_id' => $parent_reply_id,
            'body' => $body,
            'author_user_id' => get_current_user_id(),
            'up_count' => 0,
            'down_count' => 0,
            'score' => 0,
            'status' => 'visible',
            'created_at' => $now,
        ],
        ['%d', '%d', '%s', '%d', '%d', '%d', '%d', '%s', '%s']
    );
    $wpdb->query($wpdb->prepare(
        'UPDATE %i SET reply_count = reply_count + 1, last_activity_at = %s WHERE id = %d',
        hw_community_table('hw_community_topics'),
        $now,
        $topic_id
    ));
    hw_community_recalc_user_reputation(
        get_current_user_id(),
        (string) $topic['scope_type'],
        (int) $topic['scope_id']
    );
    if ((string) $topic['scope_type'] !== 'platform' && (string) $topic['scope_type'] !== 'prompt_entry') {
        hw_community_join((string) $topic['scope_type'], (int) $topic['scope_id'], get_current_user_id());
    }
    $reply_id = (int) $wpdb->insert_id;
    $uid = get_current_user_id();
    $count = (int) get_user_meta($uid, 'hw_community_replies_count', true);
    update_user_meta($uid, 'hw_community_replies_count', $count + 1);
    do_action('hw_community_after_reply', $reply_id, $topic_id, $uid);
    if (function_exists('hw_notifications_notify_community_reply')) {
        hw_notifications_notify_community_reply($topic, $uid, $reply_id);
    }
    wp_send_json_success(['ok' => true]);
});

add_action('wp_ajax_hw_community_edit_reply', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $uid = get_current_user_id();
    if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned($uid)) {
        wp_send_json_error(['message' => __('Your account is restricted from posting.', 'default')], 403);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_edit_reply', 20, 60);
    }
    $reply_id = isset($_POST['reply_id']) ? absint($_POST['reply_id']) : 0;
    $body = isset($_POST['body']) ? trim(sanitize_textarea_field(wp_unslash((string) $_POST['body']))) : '';
    if ($reply_id <= 0 || $body === '') {
        wp_send_json_error(['message' => __('Reply text is required.', 'default')], 400);
    }
    global $wpdb;
    $replies_t = hw_community_table('hw_community_replies');
    $reply = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d', $replies_t, $reply_id), ARRAY_A);
    if (!$reply) {
        wp_send_json_error(['message' => __('Reply not found.', 'default')], 404);
    }
    $has_children = (int) $wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM %i WHERE parent_reply_id=%d',
        $replies_t,
        $reply_id
    )) > 0;
    if (!hw_community_can_author_modify_reply($reply, $uid, $has_children)) {
        wp_send_json_error(['message' => __('You can no longer edit this reply.', 'default')], 403);
    }
    $body = substr($body, 0, 4000);
    $updated = $wpdb->update($replies_t, ['body' => $body], ['id' => $reply_id], ['%s'], ['%d']);
    if ($updated === false) {
        wp_send_json_error(['message' => __('Could not save reply.', 'default')], 500);
    }
    $body_html = function_exists('hw_format_inline_spoilers_html')
        ? hw_format_inline_spoilers_html($body, false)
        : nl2br(esc_html($body));
    wp_send_json_success([
        'reply_id' => $reply_id,
        'body' => $body,
        'body_html' => $body_html,
    ]);
});

add_action('wp_ajax_hw_community_delete_reply', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required', 'default')], 401);
    }
    $uid = get_current_user_id();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_delete_reply', 15, 60);
    }
    $reply_id = isset($_POST['reply_id']) ? absint($_POST['reply_id']) : 0;
    if ($reply_id <= 0) {
        wp_send_json_error(['message' => __('Invalid reply.', 'default')], 400);
    }
    global $wpdb;
    $replies_t = hw_community_table('hw_community_replies');
    $reply = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d', $replies_t, $reply_id), ARRAY_A);
    if (!$reply) {
        wp_send_json_error(['message' => __('Reply not found.', 'default')], 404);
    }
    $has_children = (int) $wpdb->get_var($wpdb->prepare(
        'SELECT COUNT(*) FROM %i WHERE parent_reply_id=%d',
        $replies_t,
        $reply_id
    )) > 0;
    if (!hw_community_can_author_modify_reply($reply, $uid, $has_children)) {
        wp_send_json_error(['message' => __('You can no longer delete this reply.', 'default')], 403);
    }
    $topic_id = (int) ($reply['topic_id'] ?? 0);
    if ($has_children) {
        $wpdb->update(
            $replies_t,
            ['body' => __('[Deleted by author]', 'default'), 'status' => 'deleted'],
            ['id' => $reply_id],
            ['%s', '%s'],
            ['%d']
        );
        wp_send_json_success(['ok' => true, 'reply_id' => $reply_id, 'soft_deleted' => true]);
    }
    $deleted = $wpdb->delete($replies_t, ['id' => $reply_id], ['%d']);
    if ($deleted === false) {
        wp_send_json_error(['message' => __('Could not delete reply.', 'default')], 500);
    }
    $wpdb->delete(hw_community_table('hw_community_votes'), ['target_type' => 'reply', 'target_id' => $reply_id], ['%s', '%d']);
    $wpdb->delete(hw_community_table('hw_community_reactions'), ['target_type' => 'reply', 'target_id' => $reply_id], ['%s', '%d']);
    if ($topic_id > 0) {
        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET reply_count = GREATEST(0, reply_count - 1) WHERE id = %d',
            hw_community_table('hw_community_topics'),
            $topic_id
        ));
    }
    wp_send_json_success(['ok' => true, 'reply_id' => $reply_id, 'soft_deleted' => false]);
});

add_action('wp_ajax_hw_community_vote', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_vote', 60, 60);
    }
    $target_type = isset($_POST['target_type']) ? sanitize_key(wp_unslash((string) $_POST['target_type'])) : '';
    $target_id = isset($_POST['target_id']) ? absint($_POST['target_id']) : 0;
    $vote = isset($_POST['vote']) ? (int) $_POST['vote'] : 0;
    if (!in_array($target_type, ['topic', 'reply'], true) || $target_id <= 0 || !in_array($vote, [-1, 1], true)) {
        wp_send_json_error(['message' => 'Invalid vote'], 400);
    }
    $table = hw_community_target_table($target_type);
    global $wpdb;
    $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE id=%d", $table, $target_id));
    if ($exists <= 0) {
        wp_send_json_error(['message' => 'Missing target'], 404);
    }
    $uid = get_current_user_id();
    $votes_t = hw_community_table('hw_community_votes');
    $now = current_time('mysql');
    $existing = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT vote FROM %i WHERE target_type=%s AND target_id=%d AND user_id=%d",
        $votes_t,
        $target_type,
        $target_id,
        $uid
    ));
    if ($existing === $vote) {
        $wpdb->delete($votes_t, ['target_type' => $target_type, 'target_id' => $target_id, 'user_id' => $uid], ['%s', '%d', '%d']);
        $mine = 0;
    } elseif ($existing !== 0) {
        $wpdb->update(
            $votes_t,
            ['vote' => $vote, 'updated_at' => $now],
            ['target_type' => $target_type, 'target_id' => $target_id, 'user_id' => $uid],
            ['%d', '%s'],
            ['%s', '%d', '%d']
        );
        $mine = $vote;
    } else {
        $wpdb->insert(
            $votes_t,
            [
                'target_type' => $target_type,
                'target_id' => $target_id,
                'user_id' => $uid,
                'vote' => $vote,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%d', '%d', '%d', '%s', '%s']
        );
        $mine = $vote;
    }
    hw_community_recount_votes($target_type, $target_id);
    $row = $wpdb->get_row($wpdb->prepare("SELECT up_count, down_count, score FROM %i WHERE id=%d", $table, $target_id), ARRAY_A);
    wp_send_json_success([
        'mine' => $mine,
        'score' => (int) ($row['score'] ?? 0),
        'up_count' => (int) ($row['up_count'] ?? 0),
        'down_count' => (int) ($row['down_count'] ?? 0),
    ]);
});

add_action('wp_ajax_hw_community_react', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_react', 40, 60);
    }
    $target_type = isset($_POST['target_type']) ? sanitize_key(wp_unslash((string) $_POST['target_type'])) : '';
    $target_id = isset($_POST['target_id']) ? absint($_POST['target_id']) : 0;
    $emoji = isset($_POST['emoji']) ? sanitize_text_field(wp_unslash((string) $_POST['emoji'])) : '';
    if (!in_array($target_type, ['topic', 'reply'], true) || $target_id <= 0 || !in_array($emoji, hw_community_reaction_catalog(), true)) {
        wp_send_json_error(['message' => 'Invalid reaction'], 400);
    }
    $table = hw_community_target_table($target_type);
    global $wpdb;
    $author = (int) $wpdb->get_var($wpdb->prepare("SELECT author_user_id FROM %i WHERE id=%d", $table, $target_id));
    if ($author <= 0 && !(int) $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE id=%d", $table, $target_id))) {
        wp_send_json_error(['message' => 'Missing target'], 404);
    }
    $uid = get_current_user_id();
    $react_t = hw_community_table('hw_community_reactions');
    $exists = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM %i WHERE target_type=%s AND target_id=%d AND user_id=%d AND emoji=%s",
        $react_t,
        $target_type,
        $target_id,
        $uid,
        $emoji
    ));
    if ($exists > 0) {
        $wpdb->delete($react_t, ['id' => $exists], ['%d']);
    } else {
        $wpdb->insert(
            $react_t,
            [
                'target_type' => $target_type,
                'target_id' => $target_id,
                'user_id' => $uid,
                'emoji' => $emoji,
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%d', '%d', '%s', '%s']
        );
    }
    if ($author > 0) {
        $scope = hw_community_scope_for_target($target_type, $target_id);
        if ($scope) {
            hw_community_recalc_user_reputation($author, $scope['scope_type'], $scope['scope_id']);
        } else {
            hw_community_recalc_user_reputation($author);
        }
    }
    do_action('hw_community_after_react', $uid, $target_type, $target_id, $emoji, $exists <= 0);
    wp_send_json_success(['ok' => true, 'reactions' => hw_community_reactions_for($target_type, $target_id, $uid)]);
});

add_action("wp_ajax_hw_community_report", static function () {
    check_ajax_referer("hw_story_nonce", "nonce");
    if (!is_user_logged_in()) {
        wp_send_json_error(["message" => "Login required"], 401);
    }
    if (function_exists("hw_rate_limit_fail_json")) {
        hw_rate_limit_fail_json("community_report", 10, 300);
    }
    $target_type = isset($_POST["target_type"]) ? sanitize_key(wp_unslash((string) $_POST["target_type"])) : "";
    $target_id = isset($_POST["target_id"]) ? absint($_POST["target_id"]) : 0;
    $reason = isset($_POST["reason"]) ? substr(trim(sanitize_text_field(wp_unslash((string) $_POST["reason"]))), 0, 191) : "";
    if (!in_array($target_type, ["topic", "reply", "story_art"], true) || $target_id <= 0 || $reason === "") {
        wp_send_json_error(["message" => "Invalid report"], 400);
    }
    global $wpdb;
    $subject = 0;
    $preview_title = $target_type . ' #' . $target_id;
    if ($target_type === "story_art") {
        if (!function_exists('hw_story_art_table')) {
            wp_send_json_error(["message" => "Missing target"], 404);
        }
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE id=%d",
            hw_story_art_table('hw_story_art_tab'),
            $target_id
        ));
        if ($exists <= 0) {
            wp_send_json_error(["message" => "Missing target"], 404);
        }
        $subject = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT s.submitter_id FROM %i t
             INNER JOIN %i s ON s.id = t.submission_id
             WHERE t.id=%d",
            hw_story_art_table('hw_story_art_tab'),
            hw_story_art_table('hw_art_submissions'),
            $target_id
        ));
    } else {
        $table = hw_community_target_table($target_type);
        $target_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d", $table, $target_id), ARRAY_A);
        if (!$target_row) {
            wp_send_json_error(["message" => "Missing target"], 404);
        }
        $subject = (int) ($target_row['author_user_id'] ?? 0);
        if (!empty($target_row['title'])) {
            $preview_title = (string) $target_row['title'];
        }
    }
    $wpdb->insert(
        hw_community_table("hw_community_reports"),
        [
            "target_type" => $target_type,
            "target_id" => $target_id,
            "reporter_user_id" => get_current_user_id(),
            "reason" => $reason,
            "status" => "open",
            "created_at" => current_time("mysql"),
        ],
        ["%s", "%d", "%d", "%s", "%s", "%s"]
    );
    if (function_exists('hw_moderation_report_create')) {
        hw_moderation_report_create(
            get_current_user_id(),
            $target_type === 'story_art' ? 'story_art' : $target_type,
            $target_type . ':' . $target_id,
            $reason,
            ['title' => $preview_title],
            ['subject_user_id' => $subject, 'legacy_target_id' => $target_id]
        );
    }
    $scope = function_exists('hw_community_scope_for_target')
        ? hw_community_scope_for_target($target_type, $target_id)
        : null;
    if ($scope && function_exists('hw_notifications_notify_community_report')) {
        hw_notifications_notify_community_report(
            (string) ($scope['scope_type'] ?? ''),
            (int) ($scope['scope_id'] ?? 0),
            $target_type,
            $target_id,
            get_current_user_id()
        );
    }
    wp_send_json_success(["ok" => true]);
});

add_action("wp_ajax_hw_community_moderate", static function () {
    check_ajax_referer("hw_story_nonce", "nonce");
    if (!is_user_logged_in()) {
        wp_send_json_error(["message" => "Login required"], 401);
    }
    $target_type = isset($_POST["target_type"]) ? sanitize_key(wp_unslash((string) $_POST["target_type"])) : "";
    $target_id = isset($_POST["target_id"]) ? absint($_POST["target_id"]) : 0;
    $status = isset($_POST["status"]) ? sanitize_key(wp_unslash((string) $_POST["status"])) : "";
    if (!in_array($target_type, ["topic", "reply"], true) || $target_id <= 0 || !in_array($status, ["visible", "hidden"], true)) {
        wp_send_json_error(["message" => "Invalid moderation"], 400);
    }
    $scope = hw_community_scope_for_target($target_type, $target_id);
    $can_mod = $scope && hw_community_can_moderate($scope["scope_type"], $scope["scope_id"]);
    if (!$can_mod && $scope && ($scope["scope_type"] ?? '') === 'platform' && function_exists('hw_suggestions_can_manage')) {
        $can_mod = hw_suggestions_can_manage();
    }
    if (!$can_mod) {
        wp_send_json_error(["message" => "Forbidden"], 403);
    }
    $table = hw_community_target_table($target_type);
    global $wpdb;
    $author = (int) $wpdb->get_var($wpdb->prepare("SELECT author_user_id FROM %i WHERE id=%d", $table, $target_id));
    $updated = $wpdb->update($table, ["status" => $status], ["id" => $target_id], ["%s"], ["%d"]);
    if ($updated === false) {
        wp_send_json_error(["message" => "Update failed"], 500);
    }
    if ($author > 0) {
        hw_community_recalc_user_reputation($author, $scope["scope_type"], $scope["scope_id"]);
    }
    wp_send_json_success(["ok" => true, "status" => $status]);
});
