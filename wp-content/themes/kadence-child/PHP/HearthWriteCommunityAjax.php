<?php
/**
 * Community AJAX write handlers: join, member listing, topics, replies, votes,
 * reactions, reports, and moderation.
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

add_action('wp_ajax_hw_community_join', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Log in to join a community.', 'default')], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_join', 40, 60);
    }
    $scope_type = isset($_POST['scope_type']) ? sanitize_key((string) $_POST['scope_type']) : '';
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
        $scope_type = isset($_POST['scope_type']) ? sanitize_key((string) $_POST['scope_type']) : '';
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
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_topic', 8, 300);
    }
    $scope_type = isset($_POST['scope_type']) ? sanitize_key((string) $_POST['scope_type']) : '';
    $scope_id = isset($_POST['scope_id']) ? absint($_POST['scope_id']) : 0;
    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
    $body = isset($_POST['body']) ? sanitize_textarea_field(wp_unslash((string) $_POST['body'])) : '';
    $tag_raw = isset($_POST['tag']) ? wp_unslash((string) $_POST['tag']) : '';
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
    $now = current_time('mysql');
    $wpdb->insert(
        hw_community_table('hw_community_topics'),
        [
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
        ],
        ['%s', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s']
    );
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

add_action('wp_ajax_hw_community_create_reply', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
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

add_action('wp_ajax_hw_community_vote', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('community_vote', 60, 60);
    }
    $target_type = isset($_POST['target_type']) ? sanitize_key((string) $_POST['target_type']) : '';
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
    $target_type = isset($_POST['target_type']) ? sanitize_key((string) $_POST['target_type']) : '';
    $target_id = isset($_POST['target_id']) ? absint($_POST['target_id']) : 0;
    $emoji = isset($_POST['emoji']) ? wp_unslash((string) $_POST['emoji']) : '';
    $emoji = sanitize_text_field($emoji);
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
    $target_type = isset($_POST["target_type"]) ? sanitize_key((string) $_POST["target_type"]) : "";
    $target_id = isset($_POST["target_id"]) ? absint($_POST["target_id"]) : 0;
    $reason = isset($_POST["reason"]) ? sanitize_text_field(wp_unslash((string) $_POST["reason"])) : "";
    if (!in_array($target_type, ["topic", "reply", "story_art"], true) || $target_id <= 0 || $reason === "") {
        wp_send_json_error(["message" => "Invalid report"], 400);
    }
    global $wpdb;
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
    } else {
        $table = hw_community_target_table($target_type);
        if (!(int) $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE id=%d", $table, $target_id))) {
            wp_send_json_error(["message" => "Missing target"], 404);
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
        $subject = 0;
        if ($target_type === 'story_art' && function_exists('hw_story_art_table')) {
            $subject = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT s.submitter_id FROM %i t
                 INNER JOIN %i s ON s.id = t.submission_id
                 WHERE t.id=%d",
                hw_story_art_table('hw_story_art_tab'),
                hw_story_art_table('hw_art_submissions'),
                $target_id
            ));
        }
        hw_moderation_report_create(
            get_current_user_id(),
            $target_type === 'story_art' ? 'story_art' : $target_type,
            $target_type . ':' . $target_id,
            $reason,
            ['title' => $target_type . ' #' . $target_id],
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
    $target_type = isset($_POST["target_type"]) ? sanitize_key((string) $_POST["target_type"]) : "";
    $target_id = isset($_POST["target_id"]) ? absint($_POST["target_id"]) : 0;
    $status = isset($_POST["status"]) ? sanitize_key((string) $_POST["status"]) : "";
    if (!in_array($target_type, ["topic", "reply"], true) || $target_id <= 0 || !in_array($status, ["visible", "hidden"], true)) {
        wp_send_json_error(["message" => "Invalid moderation"], 400);
    }
    $scope = hw_community_scope_for_target($target_type, $target_id);
    if (!$scope || !hw_community_can_moderate($scope["scope_type"], $scope["scope_id"])) {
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

if (!function_exists('hw_communities_user_joined_spaces')) {
    /**
     * Joined community spaces for the current user (recent activity first).
     *
     * @return list<array{scope_type:string,scope_id:int,label:string,url:string,joined_at:string,last_activity:string,cover:string}>
     */
    function hw_communities_user_joined_spaces($user_id = 0, $limit = 8) {
        global $wpdb;
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        $limit = max(1, min(24, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_community_table')) {
            return [];
        }
        $mem_t = hw_community_table('hw_community_members');
        $topics_t = hw_community_table('hw_community_topics');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $mem_t)) !== $mem_t) {
            return [];
        }
        $has_topics = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) === $topics_t;
        if ($has_topics) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT m.scope_type, m.scope_id, m.joined_at,
                        (SELECT MAX(t.last_activity_at) FROM {$topics_t} t
                         WHERE t.scope_type = m.scope_type AND t.scope_id = m.scope_id AND t.status='visible') AS last_activity
                 FROM {$mem_t} m
                 WHERE m.user_id = %d
                 ORDER BY COALESCE(
                   (SELECT MAX(t2.last_activity_at) FROM {$topics_t} t2
                    WHERE t2.scope_type = m.scope_type AND t2.scope_id = m.scope_id AND t2.status='visible'),
                   m.joined_at
                 ) DESC
                 LIMIT %d",
                $user_id,
                $limit
            ), ARRAY_A) ?: [];
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT scope_type, scope_id, joined_at, '' AS last_activity
                 FROM {$mem_t}
                 WHERE user_id = %d
                 ORDER BY joined_at DESC
                 LIMIT %d",
                $user_id,
                $limit
            ), ARRAY_A) ?: [];
        }

        $out = [];
        foreach ($rows as $row) {
            $type = sanitize_key((string) ($row['scope_type'] ?? ''));
            $id = (int) ($row['scope_id'] ?? 0);
            if ($id <= 0 || !in_array($type, ['story', 'genre'], true)) {
                continue;
            }
            $cover = '';
            $icon = '';
            $genre_slug = '';
            if ($type === 'story') {
                $cover = (string) (get_the_post_thumbnail_url($id, 'thumbnail') ?: '');
            } elseif ($type === 'genre') {
                $term = get_term($id);
                if ($term instanceof WP_Term && !is_wp_error($term)) {
                    $genre_slug = sanitize_title((string) $term->slug);
                    if ($genre_slug === 'science-fiction' || $genre_slug === 'sci-fi') {
                        $genre_slug = 'sci_fi';
                    }
                }
                $icon_key = $genre_slug !== '' ? $genre_slug : sanitize_title((string) (function_exists('hw_community_scope_label') ? hw_community_scope_label($type, $id) : ''));
                if ($icon_key === 'science-fiction' || $icon_key === 'sci-fi') {
                    $icon_key = 'sci_fi';
                }
                // After the normalize above, sci-fi aliases are already `sci_fi`.
                $pack_key = ($icon_key === 'sci_fi')
                    ? 'sci-fi'
                    : str_replace('_', '-', $icon_key);
                $icon_rel = 'assets/hw-icons/genre-' . $pack_key . '.svg';
                $icon_path = trailingslashit(get_stylesheet_directory()) . $icon_rel;
                if (is_readable($icon_path)) {
                    $icon = trailingslashit(get_stylesheet_directory_uri()) . $icon_rel;
                    $cover = $icon;
                }
            }
            $out[] = [
                'scope_type' => $type,
                'scope_id' => $id,
                'label' => function_exists('hw_community_scope_label')
                    ? hw_community_scope_label($type, $id)
                    : ($type === 'story' ? get_the_title($id) : (string) $id),
                'url' => function_exists('hw_community_space_url')
                    ? hw_community_space_url($type, $id)
                    : home_url('/communities/'),
                'joined_at' => (string) ($row['joined_at'] ?? ''),
                'last_activity' => (string) ($row['last_activity'] ?? ''),
                'cover' => $cover,
                'icon' => $icon,
                'genre_slug' => $genre_slug,
            ];
        }
        return $out;
    }
}
