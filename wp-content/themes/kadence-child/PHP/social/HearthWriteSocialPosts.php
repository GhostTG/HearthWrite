<?php
/**
 * Social posts, comments, appreciations, topic follows, feed composition.
 *
 * @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_social_post_types')) {
    function hw_social_post_types() {
        return ['writing_update', 'reading_update', 'discussion', 'poll', 'prompt_response', 'story_update', 'achievement'];
    }
}

if (!function_exists('hw_social_post_create')) {
    /**
     * @param array<string,mixed> $args
     * @return int|WP_Error
     */
    function hw_social_post_create($author_id, array $args) {
        global $wpdb;
        $author_id = absint($author_id);
        if ($author_id <= 0) {
            return new WP_Error('auth', 'Login required.');
        }
        $body = trim(wp_kses_post((string) ($args['body'] ?? '')));
        if ($body === '' || mb_strlen(wp_strip_all_tags($body)) < 2) {
            return new WP_Error('body', 'Write a little more.');
        }
        $post_type = sanitize_key((string) ($args['post_type'] ?? 'discussion'));
        if (!in_array($post_type, hw_social_post_types(), true)) {
            $post_type = 'discussion';
        }
        $audience = sanitize_key((string) ($args['audience'] ?? 'public'));
        if (!in_array($audience, ['public', 'followers', 'community'], true)) {
            $audience = 'public';
        }
        $community_id = absint($args['community_id'] ?? 0);
        $story_id = absint($args['story_id'] ?? 0);
        $topic_term_id = absint($args['topic_term_id'] ?? 0);
        $tags = [];
        if (!empty($args['tags']) && is_array($args['tags'])) {
            foreach ($args['tags'] as $tag) {
                $tag = sanitize_text_field((string) $tag);
                $tag = ltrim($tag, '#');
                if ($tag !== '') {
                    $tags[] = mb_substr($tag, 0, 32);
                }
                if (count($tags) >= 8) {
                    break;
                }
            }
        }
        $media = is_array($args['media'] ?? null) ? $args['media'] : [];
        if ($tags) {
            $media['tags'] = $tags;
        }
        if ($audience === 'community') {
            if ($community_id <= 0) {
                return new WP_Error('community', 'Choose a community.');
            }
            if (function_exists('hw_social_community_assert_can_speak')) {
                $can_speak = hw_social_community_assert_can_speak($community_id, $author_id);
                if (is_wp_error($can_speak)) {
                    return $can_speak;
                }
            } else {
                $m = hw_social_membership_get($community_id, $author_id);
                if (!$m || ($m['status'] ?? '') !== 'active') {
                    return new WP_Error('member', 'Join the community to post there.');
                }
            }
        }
        $now = current_time('mysql');
        $table = hw_social_v2_table('hw_social_posts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert(
            $table,
            [
                'author_id' => $author_id,
                'body' => $body,
                'post_type' => $post_type,
                'audience' => $audience,
                'community_id' => $community_id,
                'story_id' => $story_id,
                'topic_term_id' => $topic_term_id,
                'media_json' => wp_json_encode($media),
                'status' => 'visible',
                'comment_count' => 0,
                'appreciate_count' => 0,
                'up_count' => 0,
                'down_count' => 0,
                'score' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%d', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s']
        );
        if (!$ok) {
            return new WP_Error('db', 'Could not create post.');
        }
        $pid = (int) $wpdb->insert_id;
        hw_social_feed_event_record($author_id, 'post', 'post', $pid, $audience === 'community' ? 'community' : 'follow_user', $community_id);
        /**
         * After a social post is created (Quest Board / progression hooks).
         *
         * @param int $author_id
         * @param int $post_id
         * @param int $community_id
         */
        do_action('hw_social_after_post', $author_id, $pid, $community_id);
        return $pid;
    }
}

if (!function_exists('hw_social_feed_event_record')) {
    function hw_social_feed_event_record($actor_id, $verb, $object_type, $object_id, $reason_code = '', $community_id = 0) {
        global $wpdb;
        $table = hw_social_v2_table('hw_feed_events');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $table,
            [
                'actor_id' => absint($actor_id),
                'verb' => sanitize_key($verb),
                'object_type' => sanitize_key($object_type),
                'object_id' => absint($object_id),
                'reason_code' => sanitize_key($reason_code),
                'community_id' => absint($community_id),
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%s', '%s', '%d', '%s', '%d', '%s']
        );
    }
}

if (!function_exists('hw_social_prime_user_caches')) {
    /**
     * Bulk-prime user and usermeta object caches before DTO shaping loops.
     *
     * @param array<int,int|string> $user_ids
     * @return void
     */
    function hw_social_prime_user_caches(array $user_ids) {
        $ids = array_values(array_unique(array_filter(array_map('absint', $user_ids))));
        if ($ids === []) {
            return;
        }
        if (function_exists('cache_users')) {
            cache_users($ids);
        }
        if (function_exists('update_meta_cache')) {
            update_meta_cache('user', $ids);
        }
    }
}

if (!function_exists('hw_social_posts_prime_caches')) {
    /**
     * Bulk-prime referenced authors, linked stories, story terms/meta, and cover attachments.
     *
     * @param array<int,array<string,mixed>> $rows
     * @return void
     */
    function hw_social_posts_prime_caches(array $rows) {
        if ($rows === []) {
            return;
        }
        $author_ids = [];
        $story_ids = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $aid = absint($row['author_id'] ?? 0);
            if ($aid > 0) {
                $author_ids[$aid] = $aid;
            }
            $sid = absint($row['story_id'] ?? 0);
            if ($sid > 0) {
                $story_ids[$sid] = $sid;
            }
        }
        if ($author_ids !== []) {
            hw_social_prime_user_caches(array_values($author_ids));
        }
        if ($story_ids !== []) {
            $story_ids = array_values($story_ids);
            if (function_exists('_prime_post_caches')) {
                _prime_post_caches($story_ids, true, true);
            }
            if (function_exists('get_post_thumbnail_id')) {
                $thumb_ids = [];
                foreach ($story_ids as $sid) {
                    $tid = (int) get_post_thumbnail_id($sid);
                    if ($tid > 0) {
                        $thumb_ids[$tid] = $tid;
                    }
                }
                if ($thumb_ids !== [] && function_exists('_prime_post_caches')) {
                    _prime_post_caches(array_values($thumb_ids), false, true);
                }
            }
        }
    }
}

require_once __DIR__ . '/HearthWriteSocialPostsBatch.php';

if (!function_exists('hw_social_post_dto')) {
    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $preload Optional batch-preloaded context from hw_social_posts_preload_context().
     * @return array<string,mixed>
     */
    function hw_social_post_dto(array $row, $viewer_id = 0, $reason = '', $reason_code = '', $include_comments = false, array $preload = []) {
        $id = (int) ($row['id'] ?? 0);
        $author_id = (int) ($row['author_id'] ?? 0);
        $viewer_id = absint($viewer_id);
        $has_preload = !empty($preload['preloaded']);
        $community = null;
        $cid = (int) ($row['community_id'] ?? 0);
        if ($cid > 0) {
            $c = $has_preload ? ($preload['communities'][$cid] ?? null) : hw_social_community_get($cid);
            if ($c) {
                $community = [
                    'id' => $cid, 'name' => (string) $c['name'], 'slug' => (string) $c['slug'],
                    'url' => home_url('/communities/?hw_community=' . rawurlencode((string) $c['slug'])),
                ];
            }
        }
        $story = null;
        $sid = (int) ($row['story_id'] ?? 0);
        if ($sid > 0) {
            $cover = get_the_post_thumbnail_url($sid, 'medium') ?: '';
            if ($cover && function_exists('hw_story_uploaded_cover_is_pg_auto') && hw_story_uploaded_cover_is_pg_auto($sid)) $cover = '';
            $terms = get_the_terms($sid, 'genre'); $genre = (!empty($terms) && !is_wp_error($terms) && !empty($terms[0]->name)) ? (string) $terms[0]->name : '';
            $story = ['id' => $sid, 'title' => get_the_title($sid) ?: '', 'url' => get_permalink($sid) ?: '', 'cover' => is_string($cover) ? $cover : '', 'genre' => $genre];
        }
        $appreciated = ($viewer_id > 0) ? ($has_preload ? !empty($preload['appreciations'][$id]) : hw_social_has_appreciation('post', $id, $viewer_id)) : false;
        $my_vote = ($viewer_id > 0) ? ($has_preload ? (int) ($preload['votes'][$id] ?? 0) : hw_social_vote_mine('post', $id, $viewer_id)) : 0;
        $media = json_decode((string) ($row['media_json'] ?? ''), true);
        if (!is_array($media)) $media = [];
        $tags = [];
        if (!empty($media['tags']) && is_array($media['tags'])) {
            foreach ($media['tags'] as $tag) {
                $tag = trim((string) $tag);
                if ($tag !== '') $tags[] = $tag;
            }
        }
        $can_moderate = false;
        $community_can_moderate = null;
        if ($viewer_id > 0) {
            $is_admin = $has_preload ? !empty($preload['is_admin']) : current_user_can('manage_options');
            $can_moderate = ((int) $author_id === (int) $viewer_id) || $is_admin;
            if ($cid > 0) {
                $community_can_moderate = $has_preload
                    ? hw_social_can_moderate_from_context($cid, $viewer_id, $preload)
                    : (function_exists('hw_social_community_user_can') && hw_social_community_user_can($cid, $viewer_id, 'moderate_posts'));
                if ($community_can_moderate) $can_moderate = true;
            }
        }
        $up = (int) ($row['up_count'] ?? 0);
        $down = (int) ($row['down_count'] ?? 0);
        $score = array_key_exists('score', $row) ? (int) $row['score'] : ($up - $down);
        return [
            'id' => $id, 'author' => hw_social_user_card($author_id), 'body' => (string) ($row['body'] ?? ''),
            'post_type' => (string) ($row['post_type'] ?? 'discussion'), 'audience' => (string) ($row['audience'] ?? 'public'),
            'community' => $community, 'story' => $story, 'tags' => $tags,
            'comment_count' => (int) ($row['comment_count'] ?? 0), 'appreciate_count' => (int) ($row['appreciate_count'] ?? 0),
            'appreciated' => $appreciated, 'up_count' => $up, 'down_count' => $down, 'score' => $score,
            'my_vote' => $my_vote, 'can_moderate' => $can_moderate,
            'comments' => ($include_comments && function_exists('hw_social_post_comments_list'))
                ? hw_social_post_comments_list($id, $viewer_id, $cid, $community_can_moderate)
                : [],
            'created_at' => (string) ($row['created_at'] ?? ''), 'reason' => $reason, 'reason_code' => $reason_code,
            'url' => hw_social_post_permalink($id, is_array($community) ? (string) ($community['slug'] ?? '') : ''),
        ];
    }
}

if (!function_exists('hw_social_post_permalink')) {
    /**
     * Canonical focus URL for a social post.
     */
    function hw_social_post_permalink($post_id, $community_slug = '') {
        $post_id = absint($post_id);
        if ($post_id <= 0) {
            return '';
        }
        $slug = sanitize_title((string) $community_slug);
        if ($slug !== '') {
            return home_url('/communities/?hw_community=' . rawurlencode($slug) . '&hw_post=' . $post_id);
        }
        $feed = function_exists('hw_feed_page_url') ? hw_feed_page_url() : home_url('/social/');
        return add_query_arg('hw_post', $post_id, $feed);
    }
}

if (!function_exists('hw_social_post_row')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_social_post_row($post_id) {
        global $wpdb;
        $post_id = absint($post_id);
        if ($post_id <= 0) {
            return null;
        }
        $table = hw_social_v2_table('hw_social_posts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d LIMIT 1", $table, $post_id), ARRAY_A);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_social_post_viewer_can_see')) {
    /**
     * @param array<string,mixed> $row
     */
    function hw_social_post_viewer_can_see(array $row, $viewer_id = 0) {
        if (($row['status'] ?? '') !== 'visible') {
            return false;
        }
        $viewer_id = absint($viewer_id);
        $author_id = absint($row['author_id'] ?? 0);
        if ($viewer_id > 0 && $viewer_id === $author_id) {
            return true;
        }
        $cid = absint($row['community_id'] ?? 0);
        if ($cid > 0 && $viewer_id > 0 && function_exists('hw_social_membership_get')) {
            $m = hw_social_membership_get($cid, $viewer_id);
            if ($m && ($m['status'] ?? '') === 'banned') {
                return false;
            }
        }
        $audience = sanitize_key((string) ($row['audience'] ?? 'public'));
        if ($audience === 'followers') {
            if ($viewer_id <= 0) {
                return false;
            }
            return function_exists('hw_user_is_following') && hw_user_is_following($viewer_id, $author_id);
        }
        if ($cid > 0) {
            if (!function_exists('hw_social_community_get')) {
                return false;
            }
            $c = hw_social_community_get($cid);
            return is_array($c) && ($c['status'] ?? '') === 'active';
        }
        return $audience === 'public';
    }
}

if (!function_exists('hw_social_post_focus_payload')) {
    /**
     * @return array{post:array<string,mixed>}|null
     */
    function hw_social_post_focus_payload($post_id, $viewer_id = 0) {
        $row = function_exists('hw_social_post_row') ? hw_social_post_row($post_id) : null;
        if (!$row || !hw_social_post_viewer_can_see($row, $viewer_id)) {
            return null;
        }
        return [
            'post' => hw_social_post_dto($row, absint($viewer_id), '', '', true),
        ];
    }
}

if (!function_exists('hw_social_has_appreciation')) {
    function hw_social_has_appreciation($target_type, $target_id, $user_id) {
        global $wpdb;
        $table = hw_social_v2_table('hw_social_appreciations');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE target_type = %s AND target_id = %d AND user_id = %d LIMIT 1",
            $table,
            sanitize_key($target_type),
            absint($target_id),
            absint($user_id)
        ));
        return $id > 0;
    }
}

if (!function_exists('hw_social_appreciate_toggle')) {
    /** @return array{appreciated:bool,count:int}|WP_Error */
    function hw_social_appreciate_toggle($user_id, $target_type, $target_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $target_id = absint($target_id);
        $target_type = sanitize_key($target_type);
        if ($user_id <= 0 || $target_id <= 0 || !in_array($target_type, ['post', 'comment'], true)) {
            return new WP_Error('invalid', 'Invalid appreciation target.');
        }
        $table = hw_social_v2_table('hw_social_appreciations');
        $has = hw_social_has_appreciation($target_type, $target_id, $user_id);
        if ($has) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->delete($table, ['target_type' => $target_type, 'target_id' => $target_id, 'user_id' => $user_id], ['%s', '%d', '%d']);
            $appreciated = false;
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert(
                $table,
                [
                    'target_type' => $target_type,
                    'target_id' => $target_id,
                    'user_id' => $user_id,
                    'created_at' => current_time('mysql'),
                ],
                ['%s', '%d', '%d', '%s']
            );
            $appreciated = true;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE target_type = %s AND target_id = %d",
            $table,
            $target_type,
            $target_id
        ));
        if ($target_type === 'post') {
            $posts = hw_social_v2_table('hw_social_posts');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update($posts, ['appreciate_count' => $count], ['id' => $target_id], ['%d'], ['%d']);
        } else {
            $comments = hw_social_v2_table('hw_social_post_comments');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update($comments, ['appreciate_count' => $count], ['id' => $target_id], ['%d'], ['%d']);
        }
        if ($appreciated) {
            do_action('hw_social_after_appreciate', $user_id, $target_type, $target_id);
        }
        return ['appreciated' => $appreciated, 'count' => $count];
    }
}

if (!function_exists('hw_social_post_comment_create')) {
    /** @return int|WP_Error */
    function hw_social_post_comment_create($user_id, $post_id, $body, $parent_id = 0) {
        global $wpdb;
        $user_id = absint($user_id);
        $post_id = absint($post_id);
        $parent_id = absint($parent_id);
        $body = trim(wp_kses_post((string) $body));
        if ($user_id <= 0 || $post_id <= 0 || $body === '') {
            return new WP_Error('invalid', 'Invalid comment.');
        }
        $posts = hw_social_v2_table('hw_social_posts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $post = $wpdb->get_row($wpdb->prepare("SELECT id, status, community_id FROM %i WHERE id = %d LIMIT 1", $posts, $post_id), ARRAY_A);
        if (!$post || ($post['status'] ?? '') !== 'visible') {
            return new WP_Error('missing', 'Post not found.');
        }
        $community_id = (int) ($post['community_id'] ?? 0);
        if ($community_id > 0 && function_exists('hw_social_community_assert_can_speak')) {
            $can_speak = hw_social_community_assert_can_speak($community_id, $user_id);
            if (is_wp_error($can_speak)) {
                return $can_speak;
            }
        }
        $comments = hw_social_v2_table('hw_social_post_comments');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert(
            $comments,
            [
                'post_id' => $post_id,
                'author_id' => $user_id,
                'parent_id' => $parent_id,
                'body' => $body,
                'status' => 'visible',
                'appreciate_count' => 0,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%d', '%d', '%s', '%s', '%d', '%s']
        );
        if (!$ok) {
            return new WP_Error('db', 'Could not save comment.');
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->query($wpdb->prepare("UPDATE %i SET comment_count = comment_count + 1 WHERE id = %d", $posts, $post_id));
        $cid = (int) $wpdb->insert_id;
        if (function_exists('hw_social_recalc_community_reputation')) {
            $community_id = (int) $wpdb->get_var($wpdb->prepare("SELECT community_id FROM %i WHERE id = %d", $posts, $post_id));
            if ($community_id > 0) {
                hw_social_recalc_community_reputation($user_id, $community_id);
            }
        }
        return $cid;
    }
}

if (!function_exists('hw_social_vote_mine')) {
    function hw_social_vote_mine($target_type, $target_id, $user_id) {
        global $wpdb;
        $table = hw_social_v2_table('hw_social_votes');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $vote = $wpdb->get_var($wpdb->prepare(
            "SELECT vote FROM %i WHERE target_type = %s AND target_id = %d AND user_id = %d LIMIT 1",
            $table,
            sanitize_key($target_type),
            absint($target_id),
            absint($user_id)
        ));
        return (int) $vote;
    }
}

if (!function_exists('hw_social_recount_votes')) {
    function hw_social_recount_votes($target_type, $target_id) {
        global $wpdb;
        $target_type = sanitize_key($target_type);
        $target_id = absint($target_id);
        $votes = hw_social_v2_table('hw_social_votes');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $up = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE target_type = %s AND target_id = %d AND vote = 1",
            $votes,
            $target_type,
            $target_id
        ));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $down = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE target_type = %s AND target_id = %d AND vote = -1",
            $votes,
            $target_type,
            $target_id
        ));
        $score = $up - $down;
        $table = $target_type === 'comment'
            ? hw_social_v2_table('hw_social_post_comments')
            : hw_social_v2_table('hw_social_posts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $table,
            ['up_count' => $up, 'down_count' => $down, 'score' => $score],
            ['id' => $target_id],
            ['%d', '%d', '%d'],
            ['%d']
        );
        return ['up_count' => $up, 'down_count' => $down, 'score' => $score];
    }
}

if (!function_exists('hw_social_vote_toggle')) {
    /**
     * @return array{mine:int,score:int,up_count:int,down_count:int}|WP_Error
     */
    function hw_social_vote_toggle($user_id, $target_type, $target_id, $vote) {
        global $wpdb;
        $user_id = absint($user_id);
        $target_id = absint($target_id);
        $target_type = sanitize_key($target_type);
        $vote = (int) $vote;
        if ($user_id <= 0 || $target_id <= 0 || !in_array($target_type, ['post', 'comment'], true) || !in_array($vote, [-1, 1], true)) {
            return new WP_Error('invalid', 'Invalid vote.');
        }
        $table = $target_type === 'comment'
            ? hw_social_v2_table('hw_social_post_comments')
            : hw_social_v2_table('hw_social_posts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d LIMIT 1", $table, $target_id), ARRAY_A);
        if (!$row || ($row['status'] ?? '') !== 'visible') {
            return new WP_Error('missing', 'Content not found.');
        }
        $author_id = (int) ($row['author_id'] ?? 0);
        if ($author_id === $user_id) {
            return new WP_Error('self', 'You cannot vote on your own post.');
        }
        $votes = hw_social_v2_table('hw_social_votes');
        $now = current_time('mysql');
        $existing = hw_social_vote_mine($target_type, $target_id, $user_id);
        if ($existing === $vote) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->delete($votes, ['target_type' => $target_type, 'target_id' => $target_id, 'user_id' => $user_id], ['%s', '%d', '%d']);
            $mine = 0;
        } elseif ($existing !== 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update(
                $votes,
                ['vote' => $vote, 'updated_at' => $now],
                ['target_type' => $target_type, 'target_id' => $target_id, 'user_id' => $user_id],
                ['%d', '%s'],
                ['%s', '%d', '%d']
            );
            $mine = $vote;
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert(
                $votes,
                [
                    'target_type' => $target_type,
                    'target_id' => $target_id,
                    'user_id' => $user_id,
                    'vote' => $vote,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['%s', '%d', '%d', '%d', '%s', '%s']
            );
            $mine = $vote;
        }
        $counts = hw_social_recount_votes($target_type, $target_id);
        $community_id = 0;
        if ($target_type === 'post') {
            $community_id = (int) ($row['community_id'] ?? 0);
        } else {
            $posts = hw_social_v2_table('hw_social_posts');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $community_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT community_id FROM %i WHERE id = %d",
                $posts,
                (int) ($row['post_id'] ?? 0)
            ));
        }
        if ($author_id > 0 && $community_id > 0 && function_exists('hw_social_recalc_community_reputation')) {
            hw_social_recalc_community_reputation($author_id, $community_id);
        }
        return array_merge(['mine' => $mine], $counts);
    }
}

if (!function_exists('hw_social_recalc_community_reputation')) {
    /**
     * Fold first-class community activity into Commons Trust (`hw_community_reputation`).
     */
    function hw_social_recalc_community_reputation($user_id, $community_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $community_id = absint($community_id);
        if ($user_id <= 0 || $community_id <= 0 || !function_exists('hw_community_table')) {
            return 0;
        }
        $posts = hw_social_v2_table('hw_social_posts');
        $comments = hw_social_v2_table('hw_social_post_comments');
        $votes = hw_social_v2_table('hw_social_votes');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $topics = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE author_id = %d AND community_id = %d AND status = 'visible'",
            $posts,
            $user_id,
            $community_id
        ));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $replies = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i c
             INNER JOIN %i p ON p.id = c.post_id
             WHERE c.author_id = %d AND p.community_id = %d AND c.status = 'visible' AND p.status = 'visible'",
            $comments,
            $posts,
            $user_id,
            $community_id
        ));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $up_received = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i v
             LEFT JOIN %i p ON v.target_type = 'post' AND v.target_id = p.id
             LEFT JOIN %i c ON v.target_type = 'comment' AND v.target_id = c.id
             LEFT JOIN %i pc ON c.post_id = pc.id
             WHERE v.vote = 1 AND v.user_id <> %d
               AND (
                 (p.author_id = %d AND p.community_id = %d AND p.status = 'visible')
                 OR (c.author_id = %d AND pc.community_id = %d AND c.status = 'visible' AND pc.status = 'visible')
               )",
            $votes,
            $posts,
            $comments,
            $posts,
            $user_id,
            $user_id,
            $community_id,
            $user_id,
            $community_id
        ));
        $score = function_exists('hw_community_score_from_parts')
            ? hw_community_score_from_parts($topics, $replies, $up_received, 0)
            : max(0, ($topics * 8) + ($replies * 3) + ($up_received * 2));
        $rep_t = hw_community_table('hw_community_reputation');
        $now = current_time('mysql');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE user_id = %d AND scope_type = %s AND scope_id = %d",
            $rep_t,
            $user_id,
            'community',
            $community_id
        ));
        $payload = [
            'user_id' => $user_id,
            'scope_type' => 'community',
            'scope_id' => $community_id,
            'score' => $score,
            'topics_count' => $topics,
            'replies_count' => $replies,
            'upvotes_received' => $up_received,
            'reactions_received' => 0,
            'updated_at' => $now,
        ];
        if ($existing > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->update($rep_t, $payload, ['id' => $existing], ['%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s'], ['%d']);
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert($rep_t, $payload, ['%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s']);
        }
        if (function_exists('hw_community_refresh_total_reputation')) {
            hw_community_refresh_total_reputation($user_id);
        }
        return $score;
    }
}

if (!function_exists('hw_social_comment_dto')) {
    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $preload Optional preloaded vote & moderation flags.
     * @return array<string,mixed>
     */
    function hw_social_comment_dto(array $row, $viewer_id = 0, $community_id = 0, array $preload = []) {
        $id = (int) ($row['id'] ?? 0);
        $author_id = (int) ($row['author_id'] ?? 0);
        $up = (int) ($row['up_count'] ?? 0);
        $down = (int) ($row['down_count'] ?? 0);
        $viewer_id = absint($viewer_id);
        $community_id = absint($community_id);
        $has_preload = !empty($preload['preloaded']);
        $can_moderate = false;
        if ($viewer_id > 0) {
            $is_admin = $has_preload ? !empty($preload['is_admin']) : current_user_can('manage_options');
            $can_moderate = ($author_id === $viewer_id) || $is_admin;
            if (!$can_moderate && $community_id > 0) {
                $can_moderate = ($has_preload && array_key_exists('community_can_moderate', $preload))
                    ? !empty($preload['community_can_moderate'])
                    : (function_exists('hw_social_community_user_can') && hw_social_community_user_can($community_id, $viewer_id, 'moderate_posts'));
            }
        }
        $my_vote = $viewer_id > 0 ? ($has_preload ? (int) ($preload['votes'][$id] ?? 0) : hw_social_vote_mine('comment', $id, $viewer_id)) : 0;
        return [
            'id' => $id, 'post_id' => (int) ($row['post_id'] ?? 0), 'parent_id' => (int) ($row['parent_id'] ?? 0),
            'author' => hw_social_user_card($author_id), 'body' => (string) ($row['body'] ?? ''),
            'up_count' => $up, 'down_count' => $down,
            'score' => array_key_exists('score', $row) ? (int) $row['score'] : ($up - $down),
            'my_vote' => $my_vote, 'can_moderate' => $can_moderate, 'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }
}

if (!function_exists('hw_social_post_comments_list')) {
    /** @return array<int,array<string,mixed>> */
    function hw_social_post_comments_list($post_id, $viewer_id = 0, ?int $community_id = null, ?bool $viewer_can_moderate = null) {
        global $wpdb;
        $post_id = absint($post_id);
        $viewer_id = absint($viewer_id);
        if ($post_id <= 0) return [];
        if ($community_id === null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $community_id = (int) $wpdb->get_var($wpdb->prepare("SELECT community_id FROM %i WHERE id = %d LIMIT 1", hw_social_v2_table('hw_social_posts'), $post_id));
        } else {
            $community_id = absint($community_id);
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE post_id = %d AND status = 'visible' ORDER BY created_at ASC LIMIT 80", hw_social_v2_table('hw_social_post_comments'), $post_id), ARRAY_A);
        if (empty($rows)) return [];
        $comment_author_ids = [];
        $comment_ids = [];
        foreach ((array) $rows as $row) {
            if (is_array($row) && !empty($row['author_id'])) $comment_author_ids[] = (int) $row['author_id'];
            if (is_array($row) && !empty($row['id'])) $comment_ids[] = (int) $row['id'];
        }
        hw_social_prime_user_caches($comment_author_ids);
        if ($viewer_can_moderate === null) {
            $viewer_can_moderate = ($viewer_id > 0 && $community_id > 0 && function_exists('hw_social_community_user_can'))
                ? (bool) hw_social_community_user_can($community_id, $viewer_id, 'moderate_posts')
                : false;
        }
        $comment_preload = [
            'preloaded' => true,
            'votes' => hw_social_comment_votes_batch($comment_ids, $viewer_id),
            'is_admin' => ($viewer_id > 0 && current_user_can('manage_options')),
            'community_can_moderate' => $viewer_can_moderate,
        ];
        $out = [];
        foreach ((array) $rows as $row) $out[] = hw_social_comment_dto($row, $viewer_id, $community_id, $comment_preload);
        return $out;
    }
}

if (!function_exists('hw_social_comment_set_status')) {
    /** @return true|WP_Error */
    function hw_social_comment_set_status($user_id, $comment_id, $status = 'hidden') {
        global $wpdb;
        $user_id = absint($user_id);
        $comment_id = absint($comment_id);
        $status = sanitize_key($status);
        if (!in_array($status, ['hidden', 'archived'], true)) {
            return new WP_Error('invalid', 'Invalid status.');
        }
        $comments = hw_social_v2_table('hw_social_post_comments');
        $posts = hw_social_v2_table('hw_social_posts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d LIMIT 1", $comments, $comment_id), ARRAY_A);
        if (!$row) {
            return new WP_Error('missing', 'Comment not found.');
        }
        $post_id = (int) ($row['post_id'] ?? 0);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $post = $post_id > 0
            ? $wpdb->get_row($wpdb->prepare("SELECT id, community_id, status FROM %i WHERE id = %d LIMIT 1", $posts, $post_id), ARRAY_A)
            : null;
        $community_id = (int) ($post['community_id'] ?? 0);
        $can = ((int) ($row['author_id'] ?? 0) === $user_id) || current_user_can('manage_options');
        if (!$can && $community_id > 0 && function_exists('hw_social_community_user_can')) {
            $can = hw_social_community_user_can($community_id, $user_id, 'moderate_posts');
        }
        if (!$can) {
            return new WP_Error('forbidden', 'Not allowed.');
        }
        $was_visible = ($row['status'] ?? '') === 'visible';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update($comments, ['status' => $status], ['id' => $comment_id], ['%s'], ['%d']);
        if ($was_visible && $status !== 'visible' && $post_id > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET comment_count = GREATEST(0, comment_count - 1) WHERE id = %d",
                $posts,
                $post_id
            ));
        }
        return true;
    }
}

if (!function_exists('hw_social_post_set_status')) {
    /** @return true|WP_Error */
    function hw_social_post_set_status($user_id, $post_id, $status) {
        global $wpdb;
        $user_id = absint($user_id);
        $post_id = absint($post_id);
        $status = sanitize_key($status);
        if (!in_array($status, ['hidden', 'archived'], true)) {
            return new WP_Error('invalid', 'Invalid status.');
        }
        $posts = hw_social_v2_table('hw_social_posts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $posts, $post_id), ARRAY_A);
        if (!$row) {
            return new WP_Error('missing', 'Post not found.');
        }
        $can = ((int) $row['author_id'] === $user_id) || current_user_can('manage_options');
        if (!$can && (int) ($row['community_id'] ?? 0) > 0 && function_exists('hw_social_community_user_can')) {
            $can = hw_social_community_user_can((int) $row['community_id'], $user_id, 'moderate_posts');
        }
        if (!$can) {
            return new WP_Error('forbidden', 'Not allowed.');
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update($posts, ['status' => $status, 'updated_at' => current_time('mysql')], ['id' => $post_id], ['%s', '%s'], ['%d']);
        return true;
    }
}

if (!function_exists('hw_social_topic_follow_toggle')) {
    /** @return array{following:bool}|WP_Error */
    function hw_social_topic_follow_toggle($user_id, $term_id) {
        global $wpdb;
        $user_id = absint($user_id);
        $term_id = absint($term_id);
        if ($user_id <= 0 || $term_id <= 0) {
            return new WP_Error('invalid', 'Invalid topic.');
        }
        $table = hw_social_v2_table('hw_topic_follows');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE user_id = %d AND term_id = %d LIMIT 1",
            $table,
            $user_id,
            $term_id
        ));
        if ($existing > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->delete($table, ['id' => $existing], ['%d']);
            return ['following' => false];
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $table,
            ['user_id' => $user_id, 'term_id' => $term_id, 'created_at' => current_time('mysql')],
            ['%d', '%d', '%s']
        );
        return ['following' => true];
    }
}

if (!function_exists('hw_social_feed_build')) {
    /**
     * @return array{items:array<int,array>,tab:string}
     */
    function hw_social_feed_build($viewer_id, $tab = 'for_you', $page = 1, $per_page = 20) {
        global $wpdb;
        $viewer_id = absint($viewer_id);
        $tab = sanitize_key($tab);
        if (!in_array($tab, ['for_you', 'following', 'communities'], true)) {
            $tab = 'for_you';
        }
        $page = max(1, absint($page));
        $per_page = min(40, max(5, absint($per_page)));
        $offset = ($page - 1) * $per_page;
        $posts = hw_social_v2_table('hw_social_posts');
        $items = [];

        if ($tab === 'following' && $viewer_id > 0) {
            $follows = hw_social_v2_table('hw_user_follows');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT p.* FROM %i p
                    INNER JOIN %i f ON f.followee_id = p.author_id AND f.follower_id = %d
                    WHERE p.status = 'visible' AND (p.audience IN ('public','followers') OR p.audience = 'followers')
                    ORDER BY p.created_at DESC LIMIT %d OFFSET %d",
                    $posts,
                    $follows,
                    $viewer_id,
                    $per_page,
                    $offset
                ),
                ARRAY_A
            );
            $preload = hw_social_posts_preload_context((array) $rows, $viewer_id);
            foreach ((array) $rows as $row) {
                $author = hw_social_user_card((int) $row['author_id']);
                $items[] = hw_social_post_dto($row, $viewer_id, sprintf('Because you follow %s', $author['name']), 'follow_user', false, $preload);
            }
        } elseif ($tab === 'communities' && $viewer_id > 0) {
            $memberships = hw_social_v2_table('hw_community_memberships');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT p.* FROM %i p
                    INNER JOIN %i m ON m.community_id = p.community_id AND m.user_id = %d AND m.status = 'active'
                    WHERE p.status = 'visible' AND p.community_id > 0
                    ORDER BY p.created_at DESC LIMIT %d OFFSET %d",
                    $posts,
                    $memberships,
                    $viewer_id,
                    $per_page,
                    $offset
                ),
                ARRAY_A
            );
            $preload = hw_social_posts_preload_context((array) $rows, $viewer_id);
            foreach ((array) $rows as $row) {
                $dto = hw_social_post_dto($row, $viewer_id, '', 'community', false, $preload);
                $cname = $dto['community']['name'] ?? 'a community';
                $dto['reason'] = sprintf('From %s', $cname);
                $items[] = $dto;
            }
        } else {
            // For You: public posts + followed authors + joined communities (union, simple).
            if ($viewer_id > 0) {
                $follows = hw_social_v2_table('hw_user_follows');
                $memberships = hw_social_v2_table('hw_community_memberships');
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT p.* FROM %i p WHERE p.status = 'visible' AND (
                            p.audience = 'public'
                            OR (p.audience = 'followers' AND EXISTS (SELECT 1 FROM %i f WHERE f.follower_id = %d AND f.followee_id = p.author_id))
                            OR (p.community_id > 0 AND EXISTS (SELECT 1 FROM %i m WHERE m.community_id = p.community_id AND m.user_id = %d AND m.status = 'active'))
                        ) ORDER BY p.created_at DESC LIMIT %d OFFSET %d",
                        $posts,
                        $follows,
                        $viewer_id,
                        $memberships,
                        $viewer_id,
                        $per_page,
                        $offset
                    ),
                    ARRAY_A
                );
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT p.* FROM %i p WHERE p.status = 'visible' AND p.audience = 'public' ORDER BY p.created_at DESC LIMIT %d OFFSET %d",
                        $posts,
                        $per_page,
                        $offset
                    ),
                    ARRAY_A
                );
            }
            $preload = hw_social_posts_preload_context((array) $rows, $viewer_id);
            foreach ((array) $rows as $row) {
                $reason = 'Recommended for you';
                $code = 'recommend';
                $aid = (int) ($row['author_id'] ?? 0);
                $cid = (int) ($row['community_id'] ?? 0);
                if ($viewer_id > 0 && !empty($preload['following'][$aid])) {
                    $author = hw_social_user_card($aid);
                    $reason = sprintf('Because you follow %s', $author['name']);
                    $code = 'follow_user';
                } elseif ($cid > 0) {
                    $c = $preload['communities'][$cid] ?? null;
                    if (is_array($c)) {
                        $reason = sprintf('From %s', $c['name']);
                        $code = 'community';
                    }
                }
                $items[] = hw_social_post_dto($row, $viewer_id, $reason, $code, false, $preload);
            }
        }

        return ['items' => $items, 'tab' => $tab, 'page' => $page];
    }
}

if (!function_exists('hw_social_user_posts_list')) {
    /**
     * Public posts by author for profile Posts tab.
     *
     * @return list<array<string,mixed>>
     */
    function hw_social_user_posts_list($author_id, $viewer_id = 0, $limit = 20) {
        global $wpdb;
        $author_id = absint($author_id);
        $limit = max(1, min(40, (int) $limit));
        if ($author_id <= 0) {
            return [];
        }
        $posts = hw_social_v2_table('hw_social_posts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i
                 WHERE author_id = %d AND status = 'visible' AND audience IN ('public','followers','community')
                 ORDER BY created_at DESC LIMIT %d",
                $posts,
                $author_id,
                $limit
            ),
            ARRAY_A
        );
        $viewer_id = absint($viewer_id);
        $preload = hw_social_posts_preload_context((array) $rows, $viewer_id);
        $out = [];
        foreach ((array) $rows as $row) {
            $audience = (string) ($row['audience'] ?? 'public');
            if ($audience === 'followers' && $viewer_id !== $author_id && empty($preload['following'][$author_id])) {
                continue;
            }
            $out[] = hw_social_post_dto($row, $viewer_id, '', '', false, $preload);
        }
        return $out;
    }
}

if (!function_exists('hw_social_user_first_class_communities')) {
    /**
     * @return list<array{label:string,url:string,cover:string,member_count:int}>
     */
    function hw_social_user_first_class_communities($user_id, $limit = 8) {
        global $wpdb;
        $user_id = absint($user_id);
        $limit = max(1, min(24, (int) $limit));
        if ($user_id <= 0) {
            return [];
        }
        $memberships = hw_social_v2_table('hw_community_memberships');
        $communities = hw_social_v2_table('hw_communities');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.* FROM %i m
                 INNER JOIN %i c ON c.id = m.community_id
                 WHERE m.user_id = %d AND m.status = 'active' AND c.status = 'active'
                 ORDER BY m.joined_at DESC LIMIT %d",
                $memberships,
                $communities,
                $user_id,
                $limit
            ),
            ARRAY_A
        );
        $out = [];
        foreach ((array) $rows as $row) {
            $dto = hw_social_community_dto($row, $user_id);
            $out[] = [
                'label' => $dto['name'],
                'url' => $dto['url'],
                'cover' => $dto['cover'] !== '' ? $dto['cover'] : (string) ($dto['icon'] ?? ''),
                'icon' => (string) ($dto['icon'] ?? ''),
                'member_count' => $dto['member_count'],
            ];
        }
        return $out;
    }
}

require_once __DIR__ . '/HearthWriteCommunitiesBrowseData.php';


if (!function_exists('hw_social_community_room_payload')) {
    /** @return array<string,mixed>|null */
    function hw_social_community_room_payload($id_or_slug, $viewer_id = 0) {
        global $wpdb;
        $c = hw_social_community_get($id_or_slug);
        if (!$c) {
            return null;
        }
        $dto = hw_social_community_dto($c, $viewer_id);
        $posts = hw_social_v2_table('hw_social_posts');
        if (function_exists('hw_social_communities_last_active_map')) {
            $active_map = hw_social_communities_last_active_map([(int) $c['id']]);
            if (!empty($active_map[(int) $c['id']])) {
                $dto['last_active_at'] = $active_map[(int) $c['id']];
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE community_id = %d AND status = 'visible' ORDER BY created_at DESC LIMIT 30",
                $posts,
                (int) $c['id']
            ),
            ARRAY_A
        );
        $preload = hw_social_posts_preload_context((array) $rows, absint($viewer_id));
        if (!isset($preload['communities'][(int) $c['id']])) {
            $preload['communities'][(int) $c['id']] = $c;
        }
        $discussion = [];
        foreach ((array) $rows as $row) {
            $discussion[] = hw_social_post_dto($row, $viewer_id, sprintf('From %s', $dto['name']), 'community', true, $preload);
        }
        $memberships = hw_social_v2_table('hw_community_memberships');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $member_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT user_id, role, caps, muted_until FROM %i WHERE community_id = %d AND status = 'active' ORDER BY FIELD(role,'owner','moderator','member'), joined_at ASC LIMIT 80",
                $memberships,
                (int) $c['id']
            ),
            ARRAY_A
        );
        $member_user_ids = [];
        foreach ((array) $member_rows as $m) {
            if (is_array($m) && !empty($m['user_id'])) {
                $member_user_ids[] = (int) $m['user_id'];
            }
        }
        hw_social_prime_user_caches($member_user_ids);
        $members = [];
        foreach ((array) $member_rows as $m) {
            $card = hw_social_user_card((int) $m['user_id']);
            $card['role'] = (string) $m['role'];
            $override = function_exists('hw_social_membership_caps_decoded')
                ? hw_social_membership_caps_decoded($m)
                : null;
            $card['caps'] = is_array($override) ? $override : null;
            $card['muted_until'] = function_exists('hw_social_community_membership_muted_until')
                ? hw_social_community_membership_muted_until($m)
                : null;
            $members[] = $card;
        }
        $viewer_id = absint($viewer_id);
        $permissions = function_exists('hw_social_community_permissions_for_user')
            ? hw_social_community_permissions_for_user((int) $c['id'], $viewer_id)
            : [];
        $moderator_caps = function_exists('hw_social_community_moderator_caps_resolved')
            ? hw_social_community_moderator_caps_resolved($c)
            : [];
        $prompts = function_exists('hw_social_community_prompts_list')
            ? hw_social_community_prompts_list((int) $c['id'])
            : [];
        $events = function_exists('hw_social_community_events_list')
            ? hw_social_community_events_list((int) $c['id'])
            : [];
        $cid = (int) $c['id'];
        if (function_exists('hw_communities_browse_activity')) {
            $activity = hw_communities_browse_activity([$cid]);
            $dto['posts_week'] = (int) ($activity['posts_week'][$cid] ?? 0);
            $dto['open_prompts'] = (int) ($activity['prompts_open'][$cid] ?? 0);
        }
        if ($viewer_id > 0 && function_exists('hw_social_table') && $members !== []) {
            $member_ids = [];
            foreach ($members as $card) {
                $mid = (int) ($card['id'] ?? 0);
                if ($mid > 0 && $mid !== $viewer_id) {
                    $member_ids[$mid] = $mid;
                }
            }
            $member_ids = array_values($member_ids);
            $followed = [];
            if ($member_ids !== []) {
                $follows = hw_social_table('hw_user_follows');
                $placeholders = implode(',', array_fill(0, count($member_ids), '%d'));
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                $followed = $wpdb->get_col($wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT followee_id FROM %i WHERE follower_id = %d AND followee_id IN ({$placeholders})",
                    array_merge([$follows, $viewer_id], $member_ids)
                ));
            }
            $follow_ids = [];
            foreach ((array) $followed as $fid) {
                $follow_ids[(int) $fid] = true;
            }
            foreach ($members as $i => $card) {
                $members[$i]['following'] = !empty($follow_ids[(int) ($card['id'] ?? 0)]);
            }
        }
        $posts_table = hw_social_v2_table('hw_social_posts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $discussion_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE community_id = %d AND status = 'visible'",
            $posts_table,
            $cid
        ));
        $events_table = hw_social_v2_table('hw_community_events');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $scheduled_events = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE community_id = %d AND status = 'scheduled'",
            $events_table,
            $cid
        ));
        return [
            'community' => $dto,
            'tabs' => ['discussion', 'prompts', 'events'],
            'discussion' => $discussion,
            'members' => $members,
            'rules' => is_array($dto['rules'] ?? null) ? $dto['rules'] : [],
            'about' => [
                'description' => $dto['description'],
                'created_at' => (string) ($c['created_at'] ?? ''),
                'member_count' => $dto['member_count'],
                'rules' => is_array($dto['rules'] ?? null) ? $dto['rules'] : [],
            ],
            'permissions' => $permissions,
            'moderator_caps' => $moderator_caps,
            'prompts' => $prompts,
            'events' => $events,
            'counts' => [
                'discussion' => $discussion_count,
                'events_scheduled' => $scheduled_events,
            ],
        ];
    }
}
