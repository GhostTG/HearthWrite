<?php
/**
 * Communities browse payload — discovery hall counts and the REST list.
 *
 * The room (`?hw_space=`) does not use this file.
 *
 * @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_communities_browse_totals')) {
    /**
     * Site totals for the KPI tray. Cached for a minute; the directory list is not.
     *
     * @return array{communities:int,members:int,open_prompts:int}
     */
    function hw_communities_browse_totals(): array {
        $empty = [
            'communities' => 0,
            'members' => 0,
            'open_prompts' => 0,
        ];
        if (!function_exists('hw_social_v2_table')) {
            return $empty;
        }
        $cached = get_transient('hw_communities_browse_totals_v2');
        if (
            is_array($cached)
            && isset($cached['communities'], $cached['members'], $cached['open_prompts'])
            && is_numeric($cached['communities'])
            && is_numeric($cached['members'])
            && is_numeric($cached['open_prompts'])
        ) {
            return [
                'communities' => (int) $cached['communities'],
                'members' => (int) $cached['members'],
                'open_prompts' => (int) $cached['open_prompts'],
            ];
        }
        global $wpdb;
        $communities = hw_social_v2_table('hw_communities');
        $memberships = hw_social_v2_table('hw_community_memberships');
        $prompts = hw_social_v2_table('hw_community_prompts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $community_total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE status = 'active'",
            $communities
        ));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $member_total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT m.user_id) FROM %i m INNER JOIN %i c ON c.id = m.community_id WHERE m.status = 'active' AND c.status = 'active'",
            $memberships,
            $communities
        ));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $prompt_total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i p INNER JOIN %i c ON c.id = p.community_id WHERE p.status = 'open' AND c.status = 'active'",
            $prompts,
            $communities
        ));
        $totals = [
            'communities' => (int) $community_total,
            'members' => (int) $member_total,
            'open_prompts' => (int) $prompt_total,
        ];
        set_transient('hw_communities_browse_totals_v2', $totals, MINUTE_IN_SECONDS);
        return $totals;
    }
}

if (!function_exists('hw_communities_browse_count_map')) {
    /**
     * @param mixed $rows
     * @return array<int,int>
     */
    function hw_communities_browse_count_map($rows): array {
        $map = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['community_id'] ?? 0);
            if ($id > 0) {
                $map[$id] = (int) ($row['c'] ?? 0);
            }
        }
        return $map;
    }
}

if (!function_exists('hw_communities_browse_activity')) {
    /**
     * Posts/week and open prompts for the communities this payload actually returns.
     *
     * @param array<int,int> $community_ids
     * @return array{posts_week:array<int,int>,prompts_open:array<int,int>}
     */
    function hw_communities_browse_activity(array $community_ids): array {
        $empty = [
            'posts_week' => [],
            'prompts_open' => [],
        ];
        if (!function_exists('hw_social_v2_table')) {
            return $empty;
        }
        $ids = [];
        foreach ($community_ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        if ($ids === []) {
            return $empty;
        }
        global $wpdb;
        $communities = hw_social_v2_table('hw_communities');
        $prompts = hw_social_v2_table('hw_community_prompts');
        $posts = hw_social_v2_table('hw_social_posts');
        $since = wp_date('Y-m-d H:i:s', time() - (7 * DAY_IN_SECONDS));
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $week_rows = $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT p.community_id, COUNT(*) AS c FROM %i p INNER JOIN %i c ON c.id = p.community_id AND c.status = 'active' WHERE p.status = 'visible' AND p.audience = 'public' AND p.created_at >= %s AND p.community_id IN ({$placeholders}) GROUP BY p.community_id",
            array_merge([$posts, $communities, $since], $ids)
        ), ARRAY_A);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $prompt_rows = $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT p.community_id, COUNT(*) AS c FROM %i p INNER JOIN %i c ON c.id = p.community_id AND c.status = 'active' WHERE p.status = 'open' AND p.community_id IN ({$placeholders}) GROUP BY p.community_id",
            array_merge([$prompts, $communities], $ids)
        ), ARRAY_A);
        return [
            'posts_week' => hw_communities_browse_count_map($week_rows),
            'prompts_open' => hw_communities_browse_count_map($prompt_rows),
        ];
    }
}

if (!function_exists('hw_communities_browse_decorate')) {
    /**
     * @param array<string,mixed> $row
     * @param array<int,string> $last_map
     * @param array{posts_week:array<int,int>,prompts_open:array<int,int>} $activity
     * @return array<string,mixed>
     */
    function hw_communities_browse_decorate(array $row, int $viewer_id, array $last_map, array $activity): array {
        $cid = (int) ($row['id'] ?? 0);
        if ($cid > 0 && isset($last_map[$cid])) {
            $row['last_active_at'] = $last_map[$cid];
        }
        $dto = hw_social_community_dto($row, $viewer_id);
        $dto['posts_week'] = (int) ($activity['posts_week'][$cid] ?? 0);
        $dto['open_prompts'] = (int) ($activity['prompts_open'][$cid] ?? 0);
        return $dto;
    }
}

if (!function_exists('hw_social_communities_discovery_payload')) {
    /**
     * Discovery hall for GET hw/v1/social/communities.
     *
     * @return array<string,mixed>
     */
    function hw_social_communities_discovery_payload(int $viewer_id = 0): array {
        global $wpdb;
        $table = hw_social_v2_table('hw_communities');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE status = 'active' ORDER BY member_count DESC, name ASC LIMIT 100",
            $table
        ), ARRAY_A);
        $rows = is_array($rows) ? $rows : [];
        $mine_rows = [];
        if ($viewer_id > 0) {
            $memberships = hw_social_v2_table('hw_community_memberships');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $found = $wpdb->get_results($wpdb->prepare(
                "SELECT c.* FROM %i c INNER JOIN %i m ON m.community_id = c.id WHERE m.user_id = %d AND m.status = 'active' AND c.status = 'active' ORDER BY c.member_count DESC, c.name ASC",
                $table,
                $memberships,
                $viewer_id
            ), ARRAY_A);
            $mine_rows = is_array($found) ? $found : [];
        }
        $id_list = [];
        $term_urls = [];
        $note_row = static function (array $row) use (&$id_list, &$term_urls): void {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $id_list[$id] = $id;
            }
            $settings = json_decode((string) ($row['settings'] ?? ''), true);
            $term_id = is_array($settings) ? absint($settings['genre_term_id'] ?? 0) : 0;
            $slug = (string) ($row['slug'] ?? '');
            if ($term_id > 0 && $slug !== '' && !isset($term_urls[$term_id])) {
                $term_urls[$term_id] = home_url('/communities/?hw_community=' . rawurlencode($slug));
            }
        };
        foreach ($rows as $row) {
            if (is_array($row)) {
                $note_row($row);
            }
        }
        foreach ($mine_rows as $row) {
            if (is_array($row)) {
                $note_row($row);
            }
        }
        $id_values = array_values($id_list);
        $totals = hw_communities_browse_totals();
        $activity = hw_communities_browse_activity($id_values);
        $last_map = function_exists('hw_social_communities_last_active_map')
            ? hw_social_communities_last_active_map($id_values)
            : [];
        if (!is_array($last_map)) {
            $last_map = [];
        }
        $all = [];
        $by_id = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $dto = hw_communities_browse_decorate($row, $viewer_id, $last_map, $activity);
            $cid = (int) ($dto['id'] ?? 0);
            $all[] = $dto;
            if ($cid > 0) {
                $by_id[$cid] = $dto;
            }
        }
        $my = [];
        foreach ($mine_rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $cid = (int) ($row['id'] ?? 0);
            if ($cid > 0 && isset($by_id[$cid])) {
                $my[] = $by_id[$cid];
                continue;
            }
            $dto = hw_communities_browse_decorate($row, $viewer_id, $last_map, $activity);
            $my[] = $dto;
            if ($cid > 0) {
                $by_id[$cid] = $dto;
            }
        }
        $featured = [];
        foreach (array_merge($all, $my) as $dto) {
            if (empty($dto['featured'])) {
                continue;
            }
            $fid = $dto['id'] ?? 0;
            $already = false;
            foreach ($featured as $picked) {
                if (($picked['id'] ?? 0) === $fid) {
                    $already = true;
                    break;
                }
            }
            if (!$already) {
                $featured[] = $dto;
            }
            if (count($featured) >= 3) {
                break;
            }
        }
        $categories = [
            ['key' => 'all', 'label' => 'All'],
            ['key' => 'writing', 'label' => 'Writing'],
            ['key' => 'genres', 'label' => 'Genres'],
            ['key' => 'reading', 'label' => 'Reading'],
            ['key' => 'critique', 'label' => 'Critique'],
            ['key' => 'prompts-challenges', 'label' => 'Prompts & Challenges'],
            ['key' => 'worldbuilding', 'label' => 'Worldbuilding'],
            ['key' => 'character-craft', 'label' => 'Character Craft'],
            ['key' => 'publishing', 'label' => 'Publishing'],
        ];
        $topics = [];
        if (taxonomy_exists('genre')) {
            $terms = get_terms([
                'taxonomy' => 'genre',
                'hide_empty' => false,
                'number' => 12,
                'orderby' => 'count',
                'order' => 'DESC',
            ]);
            if (is_array($terms)) {
                foreach ($terms as $term) {
                    if (!($term instanceof WP_Term)) {
                        continue;
                    }
                    $topic = [
                        'id' => (int) $term->term_id,
                        'name' => (string) $term->name,
                        'slug' => (string) $term->slug,
                        'count' => (int) $term->count,
                    ];
                    if (isset($term_urls[(int) $term->term_id])) {
                        $topic['url'] = $term_urls[(int) $term->term_id];
                    }
                    $topics[] = $topic;
                }
            }
        }
        $invites = [];
        if ($viewer_id > 0) {
            $inv_table = hw_social_v2_table('hw_community_invites');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $inv_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT i.*, c.name AS community_name, c.slug AS community_slug
                    FROM %i i
                    INNER JOIN %i c ON c.id = i.community_id
                    WHERE i.invitee_id = %d AND i.status = 'pending' AND c.status = 'active'
                    ORDER BY i.created_at DESC LIMIT 20",
                    $inv_table,
                    $table,
                    $viewer_id
                ),
                ARRAY_A
            );
            foreach (is_array($inv_rows) ? $inv_rows : [] as $inv) {
                if (!is_array($inv)) {
                    continue;
                }
                $invites[] = [
                    'id' => (int) $inv['id'],
                    'community' => [
                        'id' => (int) $inv['community_id'],
                        'name' => (string) $inv['community_name'],
                        'slug' => (string) $inv['community_slug'],
                    ],
                    'inviter' => hw_social_user_card((int) $inv['inviter_id']),
                    'created_at' => (string) $inv['created_at'],
                ];
            }
        }
        $recommended = array_slice(array_values(array_filter($all, static function ($d) {
            return empty($d['joined']);
        })), 0, 3);
        $unread = 0;
        if ($viewer_id > 0 && function_exists('hw_dm_unread_count_for_user')) {
            $unread = (int) hw_dm_unread_count_for_user($viewer_id);
        }

        return [
            'hero' => [
                'title' => 'Communities',
                'subtitle' => 'Find your people. Share ideas. Grow your writing.',
                'blurb' => 'Communities are where writers and readers gather to share, discuss, and create together.',
            ],
            'categories' => $categories,
            'featured' => $featured,
            'communities' => $all,
            'my_communities' => $my,
            'pending_invites' => $invites,
            'popular_topics' => $topics,
            'recommended' => $recommended,
            'stats' => [
                'communities' => $totals['communities'],
                'members' => $totals['members'],
                'open_prompts' => $totals['open_prompts'],
            ],
            'messages_unread' => $unread,
            'flags' => [
                'logged_in' => $viewer_id > 0,
                'can_create' => $viewer_id > 0,
            ],
        ];
    }
}
