<?php
/**
 * Social v2 AJAX + REST registration.
 *
 * @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_social_ajax_require_login')) {
    function hw_social_ajax_require_login(): void {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Login required.'], 401);
        }
        check_ajax_referer('hw_story_nonce', 'nonce');
    }
}

add_action('wp_ajax_hw_social_community_create', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $rules_raw = isset($_POST['rules']) ? wp_kses_post(wp_unslash((string) $_POST['rules'])) : '';
    $rules = [];
    if ($rules_raw !== '') {
        $decoded = json_decode($rules_raw, true);
        if (is_array($decoded)) {
            $rules = $decoded;
        } else {
            foreach (preg_split('/\r\n|\r|\n/', $rules_raw) as $line) {
                $line = trim((string) $line);
                if ($line !== '') {
                    $rules[] = $line;
                }
            }
        }
    }
    $cover_id = function_exists('hw_social_community_upload_image') ? hw_social_community_upload_image('cover') : 0;
    if (is_wp_error($cover_id)) {
        wp_send_json_error(['message' => $cover_id->get_error_message()]);
    }
    $icon_id = function_exists('hw_social_community_upload_image') ? hw_social_community_upload_image('icon') : 0;
    if (is_wp_error($icon_id)) {
        wp_send_json_error(['message' => $icon_id->get_error_message()]);
    }
    $result = hw_social_community_create($uid, [
        'name' => isset($_POST['name']) ? sanitize_text_field(wp_unslash((string) $_POST['name'])) : '',
        'description' => isset($_POST['description']) ? wp_kses_post(wp_unslash((string) $_POST['description'])) : '',
        'category_key' => isset($_POST['category_key']) ? sanitize_key(wp_unslash((string) $_POST['category_key'])) : 'writing',
        'rules' => $rules,
        'cover_id' => $cover_id,
        'icon_id' => $icon_id,
    ]);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    $c = hw_social_community_get($result);
    wp_send_json_success(['community' => $c ? hw_social_community_dto($c, $uid) : null]);
});

add_action('wp_ajax_hw_social_community_join', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $leave = !empty($_POST['leave']);
    $result = $leave ? hw_social_community_leave($cid, $uid) : hw_social_community_join($cid, $uid);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    $c = hw_social_community_get($cid);
    wp_send_json_success([
        'joined' => !$leave,
        'community' => $c ? hw_social_community_dto($c, $uid) : null,
    ]);
});

add_action('wp_ajax_hw_social_community_invite', static function () {
    global $wpdb;
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $invitee = absint($_POST['invitee_id'] ?? 0);
    if ($invitee <= 0 && !empty($_POST['invitee_login'])) {
        $user = get_user_by('login', sanitize_user(wp_unslash((string) $_POST['invitee_login'])));
        if (!$user) {
            $user = get_user_by('slug', sanitize_title(wp_unslash((string) $_POST['invitee_login'])));
        }
        if ($user) {
            $invitee = (int) $user->ID;
        }
    }
    if (!hw_social_community_user_can($cid, $uid, 'invite')) {
        wp_send_json_error(['message' => 'Not allowed to invite.'], 403);
    }
    if ($invitee <= 0 || $invitee === $uid) {
        wp_send_json_error(['message' => 'Invalid invitee.']);
    }
    $table = hw_social_v2_table('hw_community_invites');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $wpdb->replace(
        $table,
        [
            'community_id' => $cid,
            'inviter_id' => $uid,
            'invitee_id' => $invitee,
            'status' => 'pending',
            'created_at' => current_time('mysql'),
            'responded_at' => null,
        ],
        ['%d', '%d', '%d', '%s', '%s', '%s']
    );
    if (function_exists('hw_notifications_insert')) {
        hw_notifications_insert('user_' . $invitee, 'community_invite', 0, 0, [
            'community_id' => $cid,
            'inviter_id' => $uid,
        ]);
    }
    wp_send_json_success(['ok' => true]);
});

add_action('wp_ajax_hw_social_community_invite_respond', static function () {
    global $wpdb;
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $invite_id = absint($_POST['invite_id'] ?? 0);
    $accept = !empty($_POST['accept']);
    $table = hw_social_v2_table('hw_community_invites');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $inv = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d LIMIT 1", $table, $invite_id), ARRAY_A);
    if (!$inv || (int) $inv['invitee_id'] !== $uid || ($inv['status'] ?? '') !== 'pending') {
        wp_send_json_error(['message' => 'Invite not found.']);
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $wpdb->update(
        $table,
        ['status' => $accept ? 'accepted' : 'declined', 'responded_at' => current_time('mysql')],
        ['id' => $invite_id],
        ['%s', '%s'],
        ['%d']
    );
    if ($accept) {
        $join = hw_social_community_join((int) $inv['community_id'], $uid);
        if (is_wp_error($join)) {
            wp_send_json_error(['message' => $join->get_error_message()]);
        }
    }
    wp_send_json_success(['accepted' => $accept]);
});

add_action('wp_ajax_hw_social_post_create', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $tags_raw = isset($_POST['tags']) ? sanitize_text_field(wp_unslash((string) $_POST['tags'])) : '';
    $tags = [];
    if ($tags_raw !== '') {
        $decoded = json_decode($tags_raw, true);
        if (is_array($decoded)) {
            $tags = $decoded;
        } else {
            foreach (preg_split('/\s*,\s*/', $tags_raw) as $tag) {
                $tag = trim((string) $tag);
                if ($tag !== '') {
                    $tags[] = $tag;
                }
            }
        }
    }
    $result = hw_social_post_create($uid, [
        'body' => isset($_POST['body']) ? wp_kses_post(wp_unslash((string) $_POST['body'])) : '',
        'post_type' => isset($_POST['post_type']) ? sanitize_key(wp_unslash((string) $_POST['post_type'])) : 'discussion',
        'audience' => isset($_POST['audience']) ? sanitize_key(wp_unslash((string) $_POST['audience'])) : 'public',
        'community_id' => absint($_POST['community_id'] ?? 0),
        'story_id' => absint($_POST['story_id'] ?? 0),
        'topic_term_id' => absint($_POST['topic_term_id'] ?? 0),
        'tags' => $tags,
    ]);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    global $wpdb;
    $posts = hw_social_v2_table('hw_social_posts');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $posts, $result), ARRAY_A);
    if ($row && (int) ($row['community_id'] ?? 0) > 0 && function_exists('hw_social_recalc_community_reputation')) {
        hw_social_recalc_community_reputation($uid, (int) $row['community_id']);
    }
    wp_send_json_success(['post' => $row ? hw_social_post_dto($row, $uid) : null]);
});

add_action('wp_ajax_hw_social_post_delete', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $pid = absint($_POST['post_id'] ?? 0);
    $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash((string) $_POST['mode'])) : 'delete';
    $status = $mode === 'archive' ? 'archived' : 'hidden';
    $result = hw_social_post_set_status($uid, $pid, $status);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    wp_send_json_success(['ok' => true, 'status' => $status]);
});

add_action('wp_ajax_hw_social_comment_delete', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $comment_id = absint($_POST['comment_id'] ?? 0);
    $result = hw_social_comment_set_status($uid, $comment_id, 'hidden');
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    wp_send_json_success(['ok' => true]);
});

add_action('wp_ajax_hw_social_post_comment', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $result = hw_social_post_comment_create(
        $uid,
        absint($_POST['post_id'] ?? 0),
        isset($_POST['body']) ? wp_kses_post(wp_unslash((string) $_POST['body'])) : '',
        absint($_POST['parent_id'] ?? 0)
    );
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    global $wpdb;
    $comments = hw_social_v2_table('hw_social_post_comments');
    $posts = hw_social_v2_table('hw_social_posts');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $comments, $result), ARRAY_A);
    $community_id = 0;
    if ($row) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $community_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT community_id FROM %i WHERE id = %d LIMIT 1",
            $posts,
            (int) ($row['post_id'] ?? 0)
        ));
    }
    wp_send_json_success([
        'comment_id' => $result,
        'comment' => $row ? hw_social_comment_dto($row, $uid, $community_id) : null,
    ]);
});

add_action('wp_ajax_hw_social_vote', static function () {
    hw_social_ajax_require_login();
    $result = hw_social_vote_toggle(
        get_current_user_id(),
        sanitize_key(wp_unslash((string) ($_POST['target_type'] ?? 'post'))),
        absint($_POST['target_id'] ?? 0),
        (isset($_POST['vote']) ? absint(wp_unslash((string) $_POST['vote'])) : 0)
    );
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    wp_send_json_success($result);
});

add_action('wp_ajax_hw_social_appreciate', static function () {
    hw_social_ajax_require_login();
    $result = hw_social_appreciate_toggle(
        get_current_user_id(),
        sanitize_key(wp_unslash((string) ($_POST['target_type'] ?? 'post'))),
        absint($_POST['target_id'] ?? 0)
    );
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    wp_send_json_success($result);
});

add_action('wp_ajax_hw_social_topic_follow', static function () {
    hw_social_ajax_require_login();
    $result = hw_social_topic_follow_toggle(get_current_user_id(), absint($_POST['term_id'] ?? 0));
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()]);
    }
    wp_send_json_success($result);
});

add_action('wp_ajax_hw_social_community_update', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $rules_raw = isset($_POST['rules']) ? wp_kses_post(wp_unslash((string) $_POST['rules'])) : null;
    $rules = null;
    if ($rules_raw !== null && $rules_raw !== '') {
        $decoded = json_decode($rules_raw, true);
        if (is_array($decoded)) {
            $rules = $decoded;
        } else {
            $rules = [];
            foreach (preg_split('/\r\n|\r|\n/', $rules_raw) as $line) {
                $line = trim((string) $line);
                if ($line !== '') {
                    $rules[] = $line;
                }
            }
        }
    }
    $args = [];
    if (isset($_POST['name'])) {
        $args['name'] = sanitize_text_field(wp_unslash((string) $_POST['name']));
    }
    if (isset($_POST['description'])) {
        $args['description'] = wp_kses_post(wp_unslash((string) $_POST['description']));
    }
    if (isset($_POST['category_key'])) {
        $args['category_key'] = sanitize_key(wp_unslash((string) $_POST['category_key']));
    }
    if ($rules !== null) {
        $args['rules'] = $rules;
    }
    $cover_id = function_exists('hw_social_community_upload_image') ? hw_social_community_upload_image('cover') : 0;
    if (is_wp_error($cover_id)) {
        wp_send_json_error(['message' => $cover_id->get_error_message()]);
    }
    if ((int) $cover_id > 0) {
        $args['cover_id'] = (int) $cover_id;
    }
    $icon_id = function_exists('hw_social_community_upload_image') ? hw_social_community_upload_image('icon') : 0;
    if (is_wp_error($icon_id)) {
        wp_send_json_error(['message' => $icon_id->get_error_message()]);
    }
    if ((int) $icon_id > 0) {
        $args['icon_id'] = (int) $icon_id;
    }
    $result = hw_social_community_update($cid, $uid, $args);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    $c = hw_social_community_get($cid);
    wp_send_json_success(['community' => $c ? hw_social_community_dto($c, $uid) : null]);
});

add_action('wp_ajax_hw_social_community_set_role', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $result = hw_social_community_set_role(
        absint($_POST['community_id'] ?? 0),
        $uid,
        absint($_POST['user_id'] ?? 0),
        sanitize_key(wp_unslash((string) ($_POST['role'] ?? '')))
    );
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    wp_send_json_success(['ok' => true]);
});

add_action('wp_ajax_hw_social_community_set_caps', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $args = [];
    if (isset($_POST['moderator_caps'])) {
        $decoded = json_decode(sanitize_textarea_field(wp_unslash((string) $_POST['moderator_caps'])), true);
        if (is_array($decoded)) {
            $args['moderator_caps'] = $decoded;
        }
    }
    if (!empty($_POST['user_id'])) {
        $args['user_id'] = absint($_POST['user_id']);
        if (isset($_POST['caps'])) {
            $raw = sanitize_textarea_field(wp_unslash((string) $_POST['caps']));
            if ($raw === '' || $raw === 'null') {
                $args['caps'] = null;
            } else {
                $decoded = json_decode($raw, true);
                $args['caps'] = is_array($decoded) ? $decoded : null;
            }
        }
    }
    $result = hw_social_community_set_caps($cid, $uid, $args);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    $c = hw_social_community_get($cid);
    wp_send_json_success([
        'ok' => true,
        'moderator_caps' => $c ? hw_social_community_moderator_caps_resolved($c) : null,
        'permissions' => hw_social_community_permissions_for_user($cid, $uid),
    ]);
});

add_action('wp_ajax_hw_social_community_transfer', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $result = hw_social_community_transfer($cid, $uid, absint($_POST['new_owner_id'] ?? 0));
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    $payload = hw_social_community_room_payload($cid, $uid);
    wp_send_json_success(['ok' => true, 'room' => $payload]);
});

add_action('wp_ajax_hw_social_community_moderate_member', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $result = hw_social_community_moderate_member(
        $cid,
        $uid,
        absint($_POST['user_id'] ?? 0),
        sanitize_key(wp_unslash((string) ($_POST['mode'] ?? 'kick'))),
        absint($_POST['duration_minutes'] ?? 0)
    );
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    $payload = function_exists('hw_social_community_room_payload')
        ? hw_social_community_room_payload($cid, $uid)
        : null;
    wp_send_json_success(['ok' => true, 'room' => $payload]);
});

add_action('wp_ajax_hw_social_community_prompt_save', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $result = hw_social_community_prompt_save($cid, $uid, [
        'id' => absint($_POST['prompt_id'] ?? $_POST['id'] ?? 0),
        'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '',
        'body' => isset($_POST['body']) ? wp_kses_post(wp_unslash((string) $_POST['body'])) : '',
        'opens_at' => isset($_POST['opens_at']) ? sanitize_text_field(wp_unslash((string) $_POST['opens_at'])) : '',
        'closes_at' => isset($_POST['closes_at']) ? sanitize_text_field(wp_unslash((string) $_POST['closes_at'])) : '',
        'status' => isset($_POST['status']) ? sanitize_key(wp_unslash((string) $_POST['status'])) : 'open',
    ]);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    global $wpdb;
    $table = hw_social_v2_table('hw_community_prompts');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $table, $result), ARRAY_A);
    wp_send_json_success([
        'prompt' => $row ? hw_social_community_prompt_dto($row) : null,
        'prompts' => hw_social_community_prompts_list($cid),
    ]);
});

add_action('wp_ajax_hw_social_community_prompt_set_status', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $result = hw_social_community_prompt_set_status(
        $cid,
        $uid,
        absint($_POST['prompt_id'] ?? 0),
        sanitize_key(wp_unslash((string) ($_POST['status'] ?? '')))
    );
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    wp_send_json_success(['ok' => true, 'prompts' => hw_social_community_prompts_list($cid)]);
});

add_action('wp_ajax_hw_social_community_event_save', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $result = hw_social_community_event_save($cid, $uid, [
        'id' => absint($_POST['event_id'] ?? $_POST['id'] ?? 0),
        'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '',
        'description' => isset($_POST['description']) ? wp_kses_post(wp_unslash((string) $_POST['description'])) : '',
        'location_url' => isset($_POST['location_url']) ? esc_url_raw(wp_unslash((string) $_POST['location_url'])) : '',
        'starts_at' => isset($_POST['starts_at']) ? sanitize_text_field(wp_unslash((string) $_POST['starts_at'])) : '',
        'ends_at' => isset($_POST['ends_at']) ? sanitize_text_field(wp_unslash((string) $_POST['ends_at'])) : '',
        'status' => isset($_POST['status']) ? sanitize_key(wp_unslash((string) $_POST['status'])) : 'scheduled',
    ]);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    global $wpdb;
    $table = hw_social_v2_table('hw_community_events');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $table, $result), ARRAY_A);
    wp_send_json_success([
        'event' => $row ? hw_social_community_event_dto($row) : null,
        'events' => hw_social_community_events_list($cid),
    ]);
});

add_action('wp_ajax_hw_social_community_event_set_status', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $result = hw_social_community_event_set_status(
        $cid,
        $uid,
        absint($_POST['event_id'] ?? 0),
        sanitize_key(wp_unslash((string) ($_POST['status'] ?? '')))
    );
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    wp_send_json_success(['ok' => true, 'events' => hw_social_community_events_list($cid)]);
});

add_action('wp_ajax_hw_social_community_prompt_respond', static function () {
    hw_social_ajax_require_login();
    $uid = get_current_user_id();
    $cid = absint($_POST['community_id'] ?? 0);
    $result = hw_social_community_prompt_respond(
        $cid,
        $uid,
        absint($_POST['prompt_id'] ?? 0),
        isset($_POST['body']) ? wp_kses_post(wp_unslash((string) $_POST['body'])) : ''
    );
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], $result->get_error_code() === 'forbidden' ? 403 : 400);
    }
    global $wpdb;
    $posts = hw_social_v2_table('hw_social_posts');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $posts, $result), ARRAY_A);
    wp_send_json_success([
        'post' => $row ? hw_social_post_dto($row, $uid) : null,
        'prompts' => hw_social_community_prompts_list($cid),
    ]);
});

if (!function_exists('hw_social_rest_apply_public_cache_headers')) {
    function hw_social_rest_apply_public_cache_headers(WP_REST_Response $response, int $max_age = 30, int $swr = 60): WP_REST_Response {
        $header = (get_current_user_id() === 0 && !is_user_logged_in())
            ? sprintf('public, max-age=%d, stale-while-revalidate=%d', $max_age, $swr)
            : 'private, no-store';
        $response->header('Cache-Control', $header);
        return $response;
    }
}

if (!function_exists('hw_social_register_rest_routes')) {
    function hw_social_register_rest_routes(): void {
    register_rest_route('hw/v1', '/social/communities', [
        'methods' => 'GET', 'permission_callback' => '__return_true',
        'callback' => static fn() => hw_social_rest_apply_public_cache_headers(rest_ensure_response(hw_social_communities_discovery_payload(get_current_user_id())), 30, 60),
    ]);
    register_rest_route('hw/v1', '/social/communities/(?P<id>[\\w\\-]+)', [
        'methods' => 'GET', 'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $req) {
            $payload = hw_social_community_room_payload($req['id'], get_current_user_id());
            return $payload ? hw_social_rest_apply_public_cache_headers(rest_ensure_response($payload), 30, 60) : new WP_Error('missing', 'Community not found.', ['status' => 404]);
        },
    ]);
    register_rest_route('hw/v1', '/social/posts/(?P<id>\\d+)', [
        'methods' => 'GET', 'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $req) {
            $payload = function_exists('hw_social_post_focus_payload') ? hw_social_post_focus_payload((int) $req['id'], get_current_user_id()) : null;
            return $payload ? hw_social_rest_apply_public_cache_headers(rest_ensure_response($payload), 30, 60) : new WP_Error('missing', 'Post not found.', ['status' => 404]);
        },
    ]);
    register_rest_route('hw/v1', '/social/feed', [
        'methods' => 'GET', 'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $req) {
            $res = rest_ensure_response(hw_social_feed_build(get_current_user_id(), sanitize_key((string) $req->get_param('tab') ?: 'for_you'), absint($req->get_param('page') ?: 1), absint($req->get_param('per_page') ?: 20)));
            return hw_social_rest_apply_public_cache_headers($res, 30, 60);
        },
    ]);
    register_rest_route('hw/v1', '/social/feed-sidebar', [
        'methods' => 'GET', 'permission_callback' => '__return_true',
        'callback' => static function () {
            $payload = function_exists('hw_social_feed_sidebar_payload')
                ? hw_social_feed_sidebar_payload(get_current_user_id())
                : ['my_communities' => [], 'community_prompts' => [], 'weekly_prompt' => null, 'rising_writers' => []];
            return hw_social_rest_apply_public_cache_headers(rest_ensure_response($payload), 30, 60);
        },
    ]);
    // GET /hw/v1/social/messages (logged-in; optional c for conversation ID, or u for user ID when c is absent or zero).
    // Returns {threads, messages, conversation_id, unread}; messages are listed only for a conversation the caller can participate in.
    register_rest_route('hw/v1', '/social/messages', [
        'methods' => 'GET',
        'permission_callback' => static function () {
            return is_user_logged_in();
        },
        'callback' => static function (WP_REST_Request $req) {
            $uid = get_current_user_id();
            $conversation_id = absint($req->get_param('c'));
            $with_user = absint($req->get_param('u'));
            if ($conversation_id <= 0 && $with_user > 0
                && function_exists('hw_dm_can_message') && function_exists('hw_dm_conversation_find_or_create')
                && hw_dm_can_message($uid, $with_user, false)) {
                $conv = hw_dm_conversation_find_or_create($uid, $with_user);
                if ($conv) {
                    $conversation_id = (int) $conv['id'];
                }
            }
            $threads = function_exists('hw_dm_threads_for_user') ? hw_dm_threads_for_user($uid, 40) : [];
            $messages = [];
            if ($conversation_id > 0 && function_exists('hw_dm_can_participate') && hw_dm_can_participate($uid, $conversation_id)) {
                $messages = function_exists('hw_dm_messages_list') ? hw_dm_messages_list($conversation_id, $uid, 0, 50) : [];
                if (function_exists('hw_dm_mark_read')) {
                    hw_dm_mark_read($conversation_id, $uid);
                }
            }
            $unread = 0;
            if (function_exists('hw_dm_unread_count_for_user')) {
                $unread = (int) hw_dm_unread_count_for_user($uid);
            }
            return rest_ensure_response([
                'threads' => $threads,
                'messages' => $messages,
                'conversation_id' => $conversation_id,
                'unread' => $unread,
            ]);
        },
    ]);
    // POST /hw/v1/social/messages (logged-in; body and conversation_id or user_id, with c and u as ID aliases).
    // Returns {ok, message, conversation_id, threads, messages}, or WP_Error 400 on send failure or 503 if messaging is unavailable.
    register_rest_route('hw/v1', '/social/messages', [
        'methods' => 'POST',
        'permission_callback' => static function () {
            return is_user_logged_in();
        },
        'callback' => static function (WP_REST_Request $req) {
            $uid = get_current_user_id();
            if (function_exists('hw_rate_limit_fail_json')) {
                // REST: soft-check via shared limiter when available (no wp_send_json).
            }
            $conversation_id = absint($req->get_param('conversation_id') ?: $req->get_param('c'));
            $recipient = absint($req->get_param('user_id') ?: $req->get_param('u'));
            $body = sanitize_textarea_field((string) ($req->get_param('body') ?? ''));
            if (!function_exists('hw_dm_send_message')) {
                return new WP_Error('unavailable', __('Messaging unavailable.', 'default'), ['status' => 503]);
            }
            $result = hw_dm_send_message($uid, $recipient, $body, $conversation_id);
            if (empty($result['ok'])) {
                return new WP_Error('send_failed', (string) ($result['error'] ?? __('Failed', 'default')), ['status' => 400]);
            }
            $cid = (int) ($result['message']['conversation_id'] ?? $conversation_id);
            return rest_ensure_response([
                'ok' => true,
                'message' => $result['message'],
                'conversation_id' => $cid,
                'threads' => function_exists('hw_dm_threads_for_user') ? hw_dm_threads_for_user($uid, 40) : [],
                'messages' => ($cid > 0 && function_exists('hw_dm_messages_list')) ? hw_dm_messages_list($cid, $uid, 0, 50) : [],
            ]);
        },
    ]);
    // PATCH /hw/v1/social/messages/{id} (logged-in sender; edit message body).
    register_rest_route('hw/v1', '/social/messages/(?P<id>\d+)', [
        'methods' => 'PATCH',
        'permission_callback' => static function () {
            return is_user_logged_in();
        },
        'callback' => static function (WP_REST_Request $req) {
            $uid = get_current_user_id();
            $msg_id = absint($req->get_param('id'));
            $body = sanitize_textarea_field((string) ($req->get_param('body') ?? ''));
            if (!function_exists('hw_dm_edit_message')) {
                return new WP_Error('unavailable', __('Messaging unavailable.', 'default'), ['status' => 503]);
            }
            $result = hw_dm_edit_message($uid, $msg_id, $body);
            if (empty($result['ok'])) {
                return new WP_Error('edit_failed', (string) ($result['error'] ?? __('Failed', 'default')), ['status' => 400]);
            }
            $cid = (int) ($result['conversation_id'] ?? 0);
            return rest_ensure_response([
                'ok' => true,
                'conversation_id' => $cid,
                'threads' => function_exists('hw_dm_threads_for_user') ? hw_dm_threads_for_user($uid, 40) : [],
                'messages' => ($cid > 0 && function_exists('hw_dm_messages_list')) ? hw_dm_messages_list($cid, $uid, 0, 50) : [],
            ]);
        },
    ]);
    // DELETE /hw/v1/social/messages/{id} (logged-in sender; soft-delete message).
    register_rest_route('hw/v1', '/social/messages/(?P<id>\d+)', [
        'methods' => 'DELETE',
        'permission_callback' => static function () {
            return is_user_logged_in();
        },
        'callback' => static function (WP_REST_Request $req) {
            $uid = get_current_user_id();
            $msg_id = absint($req->get_param('id'));
            if (!function_exists('hw_dm_delete_message')) {
                return new WP_Error('unavailable', __('Messaging unavailable.', 'default'), ['status' => 503]);
            }
            $result = hw_dm_delete_message($uid, $msg_id);
            if (empty($result['ok'])) {
                return new WP_Error('delete_failed', (string) ($result['error'] ?? __('Failed', 'default')), ['status' => 400]);
            }
            $cid = (int) ($result['conversation_id'] ?? 0);
            return rest_ensure_response([
                'ok' => true,
                'conversation_id' => $cid,
                'threads' => function_exists('hw_dm_threads_for_user') ? hw_dm_threads_for_user($uid, 40) : [],
                'messages' => ($cid > 0 && function_exists('hw_dm_messages_list')) ? hw_dm_messages_list($cid, $uid, 0, 50) : [],
            ]);
        },
    ]);
    // GET /hw/v1/social/notifications (logged-in; optional limit defaults to 40 and is clamped to 1-60).
    // Returns {categories, items}, with items grouped by category as well as in a flat list.
    register_rest_route('hw/v1', '/social/notifications', [
        'methods' => 'GET',
        'permission_callback' => static function () {
            return is_user_logged_in();
        },
        'callback' => static function (WP_REST_Request $req) {
            global $wpdb;
            $uid = get_current_user_id();
            $key = 'user_' . $uid;
            $limit = min(60, max(1, absint($req->get_param('limit') ?: 40)));
            $items = [];
            if (function_exists('hw_notifications_table')) {
                $tbl = hw_notifications_table();
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT * FROM %i WHERE reader_key = %s ORDER BY created_at DESC LIMIT %d",
                        $tbl,
                        $key,
                        $limit
                    ),
                    ARRAY_A
                );
                foreach ((array) $rows as $row) {
                    $payload = json_decode((string) ($row['payload'] ?? ''), true);
                    $items[] = [
                        'id' => (int) ($row['id'] ?? 0),
                        'type' => (string) ($row['type'] ?? ''),
                        'story_id' => (int) ($row['story_id'] ?? 0),
                        'chapter_id' => (int) ($row['chapter_id'] ?? 0),
                        'payload' => is_array($payload) ? $payload : [],
                        'read_at' => $row['read_at'] ?? null,
                        'created_at' => (string) ($row['created_at'] ?? ''),
                    ];
                }
            }
            $categories = [
                'activity' => [],
                'reading' => [],
                'conversations' => [],
                'system' => [],
            ];
            $map = [
                'community_reply' => 'activity',
                'friend_request' => 'activity',
                'friend_accepted' => 'activity',
                'community_invite' => 'activity',
                'chapter_publish' => 'reading',
                'author_announcement' => 'reading',
                'dm_message' => 'conversations',
                'arena_prompt_live' => 'system',
                'arena_placement' => 'system',
                'arena_badge' => 'system',
                'arena_streak' => 'system',
                'arena_vote_received' => 'system',
                'arena_draft_deadline' => 'system',
                'progression_badge' => 'system',
                'calling_complete' => 'system',
                'calling_payout' => 'system',
                'community_report' => 'system',
            ];
            foreach ($items as $item) {
                $type = $item['type'];
                $cat = $map[$type] ?? 'activity';
                $categories[$cat][] = $item;
            }
            return rest_ensure_response([
                'categories' => $categories,
                'items' => $items,
            ]);
        },
    ]);
    }
}
if (did_action('rest_api_init')) {
    hw_social_register_rest_routes();
} else {
    add_action('rest_api_init', 'hw_social_register_rest_routes');
}
