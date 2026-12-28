<?php
/**
 * Social v2 batch preloading and lightweight feed-sidebar payload helpers.
 * Loaded by HearthWriteSocialPosts.php.
 *
 * @package Kadence_Child
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_social_posts_preload_context')) {
    /**
     * Batch-preload communities, viewer appreciations, viewer votes, viewer community memberships,
     * and viewer author follows for a list of social post rows in O(1) queries.
     *
     * @param array<int,array<string,mixed>> $rows
     * @param int $viewer_id
     * @return array<string,mixed>
     */
    function hw_social_posts_preload_context(array $rows, int $viewer_id = 0): array {
        global $wpdb;
        $viewer_id = absint($viewer_id);
        $context = [
            'preloaded' => true,
            'communities' => [],
            'appreciations' => [],
            'votes' => [],
            'memberships' => [],
            'following' => [],
            'is_admin' => ($viewer_id > 0 && current_user_can('manage_options')),
        ];
        if ($rows === []) {
            return $context;
        }

        hw_social_posts_prime_caches($rows);

        $post_ids = [];
        $community_ids = [];
        $author_ids = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $pid = absint($row['id'] ?? 0);
            if ($pid > 0) {
                $post_ids[$pid] = $pid;
            }
            $cid = absint($row['community_id'] ?? 0);
            if ($cid > 0) {
                $community_ids[$cid] = $cid;
            }
            $aid = absint($row['author_id'] ?? 0);
            if ($aid > 0) {
                $author_ids[$aid] = $aid;
            }
        }
        $post_ids = array_values($post_ids);
        $community_ids = array_values($community_ids);
        $author_ids = array_values($author_ids);

        if ($community_ids !== []) {
            $comm_table = hw_social_v2_table('hw_communities');
            $c_ph = implode(',', array_fill(0, count($community_ids), '%d'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $c_rows = $wpdb->get_results($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM %i WHERE id IN ({$c_ph})",
                array_merge([$comm_table], $community_ids)
            ), ARRAY_A);
            foreach ((array) $c_rows as $c_row) {
                if (is_array($c_row) && !empty($c_row['id'])) {
                    $context['communities'][(int) $c_row['id']] = $c_row;
                }
            }
        }

        if ($viewer_id > 0 && $post_ids !== []) {
            $p_ph = implode(',', array_fill(0, count($post_ids), '%d'));
            $app_table = hw_social_v2_table('hw_social_appreciations');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $app_ids = $wpdb->get_col($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT target_id FROM %i WHERE target_type = 'post' AND user_id = %d AND target_id IN ({$p_ph})",
                array_merge([$app_table, $viewer_id], $post_ids)
            ));
            foreach ((array) $app_ids as $tid) {
                $context['appreciations'][(int) $tid] = true;
            }

            $votes_table = hw_social_v2_table('hw_social_votes');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $vote_rows = $wpdb->get_results($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT target_id, vote FROM %i WHERE target_type = 'post' AND user_id = %d AND target_id IN ({$p_ph})",
                array_merge([$votes_table, $viewer_id], $post_ids)
            ), ARRAY_A);
            foreach ((array) $vote_rows as $v_row) {
                if (is_array($v_row) && isset($v_row['target_id'])) {
                    $context['votes'][(int) $v_row['target_id']] = (int) ($v_row['vote'] ?? 0);
                }
            }
        }

        if ($viewer_id > 0 && $community_ids !== []) {
            $mem_table = hw_social_v2_table('hw_community_memberships');
            $c_ph = implode(',', array_fill(0, count($community_ids), '%d'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $m_rows = $wpdb->get_results($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM %i WHERE user_id = %d AND community_id IN ({$c_ph})",
                array_merge([$mem_table, $viewer_id], $community_ids)
            ), ARRAY_A);
            foreach ((array) $m_rows as $m_row) {
                if (is_array($m_row) && !empty($m_row['community_id'])) {
                    $context['memberships'][(int) $m_row['community_id']] = $m_row;
                }
            }
        }

        if ($viewer_id > 0 && $author_ids !== []) {
            $follows_table = hw_social_v2_table('hw_user_follows');
            $a_ph = implode(',', array_fill(0, count($author_ids), '%d'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $f_ids = $wpdb->get_col($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT followee_id FROM %i WHERE follower_id = %d AND followee_id IN ({$a_ph})",
                array_merge([$follows_table, $viewer_id], $author_ids)
            ));
            foreach ((array) $f_ids as $fid) {
                $context['following'][(int) $fid] = true;
            }
        }

        return $context;
    }
}

if (!function_exists('hw_social_can_moderate_from_context')) {
    /**
     * Resolve `moderate_posts` capability for a community from preloaded rows without extra DB queries.
     *
     * @param int                 $community_id
     * @param int                 $viewer_id
     * @param array<string,mixed> $preload
     * @return bool
     */
    function hw_social_can_moderate_from_context(int $community_id, int $viewer_id, array $preload): bool {
        if ($community_id <= 0 || $viewer_id <= 0) {
            return false;
        }
        if (!empty($preload['is_admin'])) {
            return true;
        }
        $community = $preload['communities'][$community_id] ?? null;
        if (!is_array($community)) {
            return false;
        }
        $membership = $preload['memberships'][$community_id] ?? null;
        if (!is_array($membership) || ($membership['status'] ?? '') !== 'active') {
            return false;
        }
        $role = (string) ($membership['role'] ?? 'member');
        if ($role === 'owner' || (int) ($community['owner_id'] ?? 0) === $viewer_id) {
            return true;
        }
        if ($role !== 'moderator') {
            return false;
        }
        $caps = function_exists('hw_social_community_moderator_caps_resolved')
            ? hw_social_community_moderator_caps_resolved($community)
            : ['moderate_posts' => true];
        $override = function_exists('hw_social_membership_caps_decoded')
            ? hw_social_membership_caps_decoded($membership)
            : null;
        if (is_array($override) && array_key_exists('moderate_posts', $override)) {
            return !empty($override['moderate_posts']);
        }
        return !empty($caps['moderate_posts']);
    }
}

if (!function_exists('hw_social_comment_votes_batch')) {
    /**
     * Batch-fetch viewer votes for a list of comment IDs in one query.
     *
     * @param list<int> $comment_ids
     * @return array<int,int>
     */
    function hw_social_comment_votes_batch(array $comment_ids, int $viewer_id): array {
        global $wpdb;
        $viewer_id = absint($viewer_id);
        $ids = array_values(array_unique(array_filter(array_map('absint', $comment_ids))));
        if ($viewer_id <= 0 || $ids === []) {
            return [];
        }
        $votes_table = hw_social_v2_table('hw_social_votes');
        $ph = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $rows = $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT target_id, vote FROM %i WHERE target_type = 'comment' AND user_id = %d AND target_id IN ({$ph})",
            array_merge([$votes_table, $viewer_id], $ids)
        ), ARRAY_A);
        $map = [];
        foreach ((array) $rows as $row) {
            if (is_array($row) && isset($row['target_id'])) {
                $map[(int) $row['target_id']] = (int) ($row['vote'] ?? 0);
            }
        }
        return $map;
    }
}

if (!function_exists('hw_social_feed_sidebar_payload')) {
    /**
     * Lightweight sidebar payload for GET /hw/v1/social/feed-sidebar.
     * Replaces the 6-request waterfall (communities + 3 full room payloads + full hw/v1/home).
     *
     * @param int $viewer_id
     * @return array<string,mixed>
     */
    function hw_social_feed_sidebar_payload(int $viewer_id = 0): array {
        global $wpdb;
        $viewer_id = absint($viewer_id);

        $pub_key = 'hw_social_feed_sidebar_pub_v1';
        $pub = get_transient($pub_key);
        if (!is_array($pub) || !array_key_exists('weekly_prompt', $pub) || !array_key_exists('rising_writers', $pub)) {
            $weekly_prompt = function_exists('hw_arena_get_homepage_card') ? hw_arena_get_homepage_card() : null;
            if (!function_exists('hw_home_o3_rising_writers') && function_exists('hw_home_require_o3_module')) {
                hw_home_require_o3_module();
            }
            $rising_raw = function_exists('hw_home_o3_rising_writers') ? hw_home_o3_rising_writers(4) : [];
            $rising_writers = [];
            foreach ((array) $rising_raw as $w) {
                if (is_array($w) && (int) ($w['id'] ?? 0) > 0 && trim((string) ($w['name'] ?? '')) !== '') {
                    $rising_writers[] = $w;
                }
            }
            $pub = [
                'weekly_prompt' => is_array($weekly_prompt) ? $weekly_prompt : null,
                'rising_writers' => $rising_writers,
            ];
            set_transient($pub_key, $pub, 2 * MINUTE_IN_SECONDS);
        }

        $my_communities = [];
        $community_prompts = [];
        if ($viewer_id > 0 && function_exists('hw_social_v2_table')) {
            $comm_table = hw_social_v2_table('hw_communities');
            $mem_table = hw_social_v2_table('hw_community_memberships');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $comm_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT c.*, m.role AS member_role, m.muted_until AS member_muted_until
                 FROM %i c
                 INNER JOIN %i m ON m.community_id = c.id
                 WHERE m.user_id = %d AND m.status = 'active' AND c.status = 'active'
                 ORDER BY c.member_count DESC, c.name ASC
                 LIMIT 24",
                $comm_table,
                $mem_table,
                $viewer_id
            ), ARRAY_A);
            $comm_rows = is_array($comm_rows) ? $comm_rows : [];

            $media_ids = [];
            foreach ($comm_rows as $cr) {
                $cover_id = absint($cr['cover_id'] ?? 0);
                $icon_id = absint($cr['icon_id'] ?? 0);
                if ($cover_id > 0) {
                    $media_ids[$cover_id] = $cover_id;
                }
                if ($icon_id > 0) {
                    $media_ids[$icon_id] = $icon_id;
                }
            }
            if ($media_ids !== [] && function_exists('_prime_post_caches')) {
                _prime_post_caches(array_values($media_ids), false, true);
            }

            $comm_by_id = [];
            foreach ($comm_rows as $cr) {
                $cid = (int) ($cr['id'] ?? 0);
                if ($cid <= 0) {
                    continue;
                }
                $settings = json_decode((string) ($cr['settings'] ?? ''), true);
                if (!is_array($settings)) {
                    $settings = [];
                }
                $cover_id = absint($cr['cover_id'] ?? 0);
                $icon_id = absint($cr['icon_id'] ?? 0);
                $cover = $cover_id > 0 ? (string) wp_get_attachment_image_url($cover_id, 'large') : '';
                $icon = '';
                if ($icon_id > 0) {
                    $icon = (string) wp_get_attachment_image_url($icon_id, 'thumbnail');
                } elseif ($cover_id > 0) {
                    $icon = (string) (wp_get_attachment_image_url($cover_id, 'thumbnail') ?: wp_get_attachment_image_url($cover_id, 'medium'));
                }
                if ($icon === '' && $cover !== '') {
                    $icon = $cover;
                }
                $muted_until = function_exists('hw_social_community_membership_muted_until')
                    ? hw_social_community_membership_muted_until(['muted_until' => $cr['member_muted_until'] ?? null])
                    : null;
                $dto = [
                    'id' => $cid,
                    'slug' => (string) ($cr['slug'] ?? ''),
                    'name' => (string) ($cr['name'] ?? ''),
                    'description' => (string) ($cr['description'] ?? ''),
                    'category_key' => (string) ($cr['category_key'] ?? ''),
                    'cover' => $cover,
                    'icon' => $icon,
                    'member_count' => (int) ($cr['member_count'] ?? 0),
                    'featured' => !empty($settings['featured']),
                    'joined' => true,
                    'role' => (string) ($cr['member_role'] ?? 'member'),
                    'muted_until' => $muted_until,
                    'url' => home_url('/communities/?hw_community=' . rawurlencode((string) ($cr['slug'] ?? ''))),
                    'last_active_at' => (string) ($cr['updated_at'] ?? ''),
                ];
                $my_communities[] = $dto;
                $comm_by_id[$cid] = $dto;
            }

            $top_ids = array_slice(array_keys($comm_by_id), 0, 3);
            if ($top_ids !== []) {
                $prompts_table = hw_social_v2_table('hw_community_prompts');
                $ph = implode(',', array_fill(0, count($top_ids), '%d'));
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                $prompt_rows = $wpdb->get_results($wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT * FROM %i WHERE community_id IN ({$ph}) AND status = 'open' ORDER BY created_at DESC LIMIT 3",
                    array_merge([$prompts_table], $top_ids)
                ), ARRAY_A);
                $prompt_authors = [];
                foreach ((array) $prompt_rows as $pr) {
                    if (is_array($pr) && !empty($pr['author_id'])) {
                        $prompt_authors[] = (int) $pr['author_id'];
                    }
                }
                hw_social_prime_user_caches($prompt_authors);
                foreach ((array) $prompt_rows as $pr) {
                    if (!is_array($pr)) {
                        continue;
                    }
                    $pcid = (int) ($pr['community_id'] ?? 0);
                    if (!isset($comm_by_id[$pcid])) {
                        continue;
                    }
                    $prompt_dto = function_exists('hw_social_community_prompt_dto')
                        ? hw_social_community_prompt_dto($pr)
                        : [
                            'id' => (int) ($pr['id'] ?? 0),
                            'community_id' => $pcid,
                            'author_id' => (int) ($pr['author_id'] ?? 0),
                            'title' => (string) ($pr['title'] ?? ''),
                            'body' => (string) ($pr['body'] ?? ''),
                            'status' => (string) ($pr['status'] ?? 'open'),
                            'opens_at' => $pr['opens_at'] ?? null,
                            'closes_at' => $pr['closes_at'] ?? null,
                            'response_count' => (int) ($pr['response_count'] ?? 0),
                            'created_at' => (string) ($pr['created_at'] ?? ''),
                            'updated_at' => (string) ($pr['updated_at'] ?? ''),
                        ];
                    $community_prompts[] = [
                        'prompt' => $prompt_dto,
                        'community' => $comm_by_id[$pcid],
                    ];
                }
            }
        }

        return [
            'my_communities' => $my_communities,
            'community_prompts' => $community_prompts,
            'weekly_prompt' => $pub['weekly_prompt'],
            'rising_writers' => $pub['rising_writers'],
        ];
    }
}
