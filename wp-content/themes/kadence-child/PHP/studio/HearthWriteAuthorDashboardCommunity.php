<?php
/**
 * Author studio Community panel — per-story hubs, stats, report queue.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_community_author_story_ids')) {
    /** @return list<int> */
    function hw_ad_community_author_story_ids($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return [];
        }
        $q = new WP_Query([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => 100,
            'fields' => 'ids',
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        return array_map('intval', $q->posts ?: []);
    }
}

if (!function_exists('hw_ad_community_story_stats')) {
    /**
     * Lightweight per-story community stats (table counts only).
     * open_reports stays 0; the panel total is hw_ad_community_count_open_reports().
     *
     * @return array{topics:int,replies:int,open_reports:int,unanswered:int,last_activity:string,url:string}
     */
    function hw_ad_community_story_stats($story_id) {
        global $wpdb;
        $story_id = absint($story_id);
        $empty = [
            'topics' => 0,
            'replies' => 0,
            'open_reports' => 0,
            'unanswered' => 0,
            'last_activity' => '',
            'url' => function_exists('hw_community_space_url') ? hw_community_space_url('story', $story_id) : '',
        ];
        if ($story_id <= 0 || !function_exists('hw_community_table')) {
            return $empty;
        }
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) !== $topics_t) {
            return $empty;
        }

        $topics = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE scope_type = 'story' AND scope_id = %d AND status = 'visible'",
            $topics_t,
            $story_id
        ));
        $replies = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i r
             INNER JOIN %i t ON t.id = r.topic_id
             WHERE t.scope_type = 'story' AND t.scope_id = %d AND r.status = 'visible'",
            $replies_t,
            $topics_t,
            $story_id
        ));
        $last = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(last_activity_at) FROM %i WHERE scope_type = 'story' AND scope_id = %d",
            $topics_t,
            $story_id
        ));
        $unanswered = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE scope_type=%s AND scope_id=%d AND status=%s AND reply_count=0',
            $topics_t,
            'story',
            $story_id,
            'visible'
        ));

        return [
            'topics' => $topics,
            'replies' => $replies,
            'open_reports' => 0,
            'unanswered' => $unanswered,
            'last_activity' => $last,
            'url' => $empty['url'],
        ];
    }
}

if (!function_exists('hw_ad_community_count_open_reports')) {
    /**
     * Open reports on these stories. Same targets as hw_ad_community_list_open_reports():
     * topic, reply, story art, and art submissions.
     *
     * @param list<int> $story_ids
     */
    function hw_ad_community_count_open_reports(array $story_ids): int {
        global $wpdb;
        $story_ids = array_values(array_unique(array_filter(array_map('absint', $story_ids))));
        if (!$story_ids || !function_exists('hw_community_table')) {
            return 0;
        }
        $reports_t = hw_community_table('hw_community_reports');
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        $ready = static function (string $table) use ($wpdb): bool {
            return $table !== ''
                && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
        };
        if (!$ready($reports_t) || !$ready($topics_t) || !$ready($replies_t)) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($story_ids), '%d'));
        $join = '';
        $extra = '';
        $args = [$reports_t, $topics_t, 'topic', $replies_t, 'reply', $topics_t];
        $art_ok = false;
        $sub_ok = false;
        if (function_exists('hw_story_art_table')) {
            $art_t = hw_story_art_table('hw_story_art_tab');
            $sub_t = hw_story_art_table('hw_art_submissions');
            $art_ok = $ready($art_t);
            $sub_ok = $ready($sub_t);
            if ($art_ok) {
                $join .= ' LEFT JOIN %i a ON r.target_type = %s AND r.target_id = a.id';
                $extra .= " OR a.story_id IN ({$in})";
                $args[] = $art_t;
                $args[] = 'story_art';
            }
            if ($sub_ok) {
                $join .= ' LEFT JOIN %i asub ON r.target_type = %s AND r.target_id = asub.id';
                $extra .= " OR asub.story_id IN ({$in})";
                $args[] = $sub_t;
                $args[] = 'art_sub';
            }
        }
        $args[] = 'open';
        $args[] = 'story';
        foreach ($story_ids as $id) {
            $args[] = $id;
        }
        $args[] = 'story';
        foreach ($story_ids as $id) {
            $args[] = $id;
        }
        if ($art_ok) {
            foreach ($story_ids as $id) {
                $args[] = $id;
            }
        }
        if ($sub_ok) {
            foreach ($story_ids as $id) {
                $args[] = $id;
            }
        }
        $sql = "SELECT COUNT(DISTINCT r.id) FROM %i r
            LEFT JOIN %i t ON r.target_type = %s AND r.target_id = t.id
            LEFT JOIN %i p ON r.target_type = %s AND r.target_id = p.id
            LEFT JOIN %i tp ON p.topic_id = tp.id
            {$join}
            WHERE r.status = %s
              AND (
                (t.scope_type = %s AND t.scope_id IN ({$in}))
                OR (tp.scope_type = %s AND tp.scope_id IN ({$in}))
                {$extra}
              )";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders only; ids are absint.
        return (int) $wpdb->get_var($wpdb->prepare($sql, ...$args));
    }
}

if (!function_exists('hw_ad_community_list_open_reports')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_ad_community_list_open_reports($user_id, $limit = 40, $filter_story_id = 0) {
        global $wpdb;
        $user_id = (int) $user_id;
        $limit = max(1, min(100, (int) $limit));
        $filter_story_id = absint($filter_story_id);
        $story_ids = hw_ad_community_author_story_ids($user_id);
        $is_admin = user_can($user_id, 'manage_options');
        if (!$story_ids && !$is_admin) {
            return [];
        }
        if ($filter_story_id > 0) {
            if (!$is_admin && !in_array($filter_story_id, $story_ids, true)) {
                return [];
            }
            $story_ids = [$filter_story_id];
        }

        $reports_t = hw_community_table('hw_community_reports');
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $reports_t)) !== $reports_t) {
            return [];
        }

        if ($is_admin && $filter_story_id <= 0) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT r.* FROM %i r WHERE r.status = %s ORDER BY r.created_at DESC LIMIT %d",
                $reports_t,
                'open',
                $limit
            ), ARRAY_A);
        } else {
            $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
            if (!$story_ids) {
                return [];
            }
            $in = implode(',', array_fill(0, count($story_ids), '%d'));
            $art_join = '';
            $art_where = '';
            $args = [$reports_t, $topics_t, 'topic', $replies_t, 'reply', $topics_t];
            $has_art = false;
            if (function_exists('hw_story_art_table')) {
                $art_t = hw_story_art_table('hw_story_art_tab');
                $art_sub_t = hw_story_art_table('hw_art_submissions');
                $art_join = 'LEFT JOIN %i a ON r.target_type = %s AND r.target_id = a.id
                 LEFT JOIN %i asub ON r.target_type = %s AND r.target_id = asub.id';
                $art_where = " OR (a.story_id IN ({$in})) OR (asub.story_id IN ({$in}))";
                $args[] = $art_t;
                $args[] = 'story_art';
                $args[] = $art_sub_t;
                $args[] = 'art_sub';
                $has_art = true;
            }
            $args[] = 'open';
            $args[] = 'story';
            foreach ($story_ids as $sid) {
                $args[] = $sid;
            }
            $args[] = 'story';
            foreach ($story_ids as $sid) {
                $args[] = $sid;
            }
            if ($has_art) {
                foreach ($story_ids as $sid) {
                    $args[] = $sid;
                }
                foreach ($story_ids as $sid) {
                    $args[] = $sid;
                }
            }
            $args[] = $limit;
            $sql = "SELECT r.* FROM %i r
                 LEFT JOIN %i t ON r.target_type = %s AND r.target_id = t.id
                 LEFT JOIN %i p ON r.target_type = %s AND r.target_id = p.id
                 LEFT JOIN %i tp ON p.topic_id = tp.id
                 {$art_join}
                 WHERE r.status = %s
                   AND (
                     (t.scope_type = %s AND t.scope_id IN ({$in}))
                     OR (tp.scope_type = %s AND tp.scope_id IN ({$in}))
                     {$art_where}
                   )
                 ORDER BY r.created_at DESC
                 LIMIT %d";
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders only; identifiers and ids are parameterized.
            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$args), ARRAY_A);
        }

        $out = [];
        foreach ($rows ?: [] as $row) {
            $target_type = sanitize_key((string) ($row['target_type'] ?? ''));
            $target_id = (int) ($row['target_id'] ?? 0);
            $scope = function_exists('hw_community_scope_for_target')
                ? hw_community_scope_for_target($target_type, $target_id)
                : null;
            $excerpt = '';
            $title = '';
            $topic_id_for_url = 0;
            if ($target_type === 'topic') {
                $topic = hw_community_get_topic($target_id);
                if ($topic) {
                    $title = (string) $topic['title'];
                    $excerpt = wp_trim_words((string) $topic['body'], 24);
                    $topic_id_for_url = $target_id;
                }
            } elseif ($target_type === 'reply') {
                $reply = $wpdb->get_row($wpdb->prepare(
                    'SELECT body, topic_id FROM %i WHERE id = %d',
                    $replies_t,
                    $target_id
                ), ARRAY_A);
                if ($reply) {
                    $excerpt = wp_trim_words((string) $reply['body'], 24);
                    $topic_id_for_url = (int) $reply['topic_id'];
                    $topic = hw_community_get_topic($topic_id_for_url);
                    $title = $topic ? (string) $topic['title'] : __('Reply', 'default');
                }
            } elseif ($target_type === 'story_art') {
                $title = __('Story art', 'default');
                $excerpt = __('Reported artwork on the Art tab.', 'default');
            } elseif ($target_type === 'art_sub') {
                $title = __('Art submitter', 'default');
                $excerpt = __('Author reported a fan-art submitter (spam / inappropriate).', 'default');
            }
            $url = '';
            if ($target_type === 'story_art' && $scope && (int) ($scope['scope_id'] ?? 0) > 0) {
                $url = (string) get_permalink((int) $scope['scope_id']);
            } elseif ($target_type === 'art_sub' && $scope && (int) ($scope['scope_id'] ?? 0) > 0) {
                $url = (string) get_permalink((int) $scope['scope_id']) . '#art';
            } elseif ($scope && $topic_id_for_url > 0) {
                $url = add_query_arg(
                    'hw_topic',
                    $topic_id_for_url,
                    hw_community_space_url($scope['scope_type'], $scope['scope_id'])
                );
            }
            $out[] = [
                'id' => (int) $row['id'],
                'target_type' => $target_type,
                'target_id' => $target_id,
                'reason' => (string) ($row['reason'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'reporter_id' => (int) ($row['reporter_user_id'] ?? 0),
                'reporter_name' => (string) get_the_author_meta('display_name', (int) ($row['reporter_user_id'] ?? 0)),
                'scope_label' => $scope ? hw_community_scope_label($scope['scope_type'], $scope['scope_id']) : '',
                'title' => $title,
                'excerpt' => $excerpt,
                'url' => $url,
                'scope_type' => $scope['scope_type'] ?? '',
                'scope_id' => (int) ($scope['scope_id'] ?? 0),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_ad_community_hot_topics')) {
    /**
     * Hottest story topics for an author's spaces (recent activity + replies).
     *
     * @param list<int> $story_ids
     * @return list<array<string,mixed>>
     */
    function hw_ad_community_hot_topics(array $story_ids, $limit = 5) {
        global $wpdb;
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        $limit = max(1, min(20, (int) $limit));
        if (!$story_ids || !function_exists('hw_community_table')) {
            return [];
        }
        $topics_t = hw_community_table('hw_community_topics');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) !== $topics_t) {
            return [];
        }
        $in = implode(',', array_fill(0, count($story_ids), '%d'));
        $since = date('Y-m-d H:i:s', current_time('timestamp') - (14 * DAY_IN_SECONDS));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN placeholders bound via array_merge.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, scope_id, author_user_id, title, reply_count, score, last_activity_at
                 FROM %i
                 WHERE scope_type = %s AND scope_id IN ({$in}) AND status = %s
                   AND last_activity_at >= %s
                 ORDER BY reply_count DESC, score DESC, last_activity_at DESC
                 LIMIT %d",
                array_merge([$topics_t, 'story'], $story_ids, ['visible', $since, $limit])
            ),
            ARRAY_A
        );
        if (!$rows) {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, scope_id, author_user_id, title, reply_count, score, last_activity_at
                     FROM %i
                     WHERE scope_type = %s AND scope_id IN ({$in}) AND status = %s
                     ORDER BY reply_count DESC, score DESC, last_activity_at DESC
                     LIMIT %d",
                    array_merge([$topics_t, 'story'], $story_ids, ['visible', $limit])
                ),
                ARRAY_A
            );
        }
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $out = [];
        foreach ($rows ?: [] as $row) {
            $sid = (int) ($row['scope_id'] ?? 0);
            $tid = (int) ($row['id'] ?? 0);
            $author_id = (int) ($row['author_user_id'] ?? 0);
            $out[] = [
                'id' => $tid,
                'story_id' => $sid,
                'story_title' => get_the_title($sid),
                'author_id' => $author_id,
                'author_name' => $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : '',
                'title' => (string) ($row['title'] ?? ''),
                'reply_count' => (int) ($row['reply_count'] ?? 0),
                'score' => (int) ($row['score'] ?? 0),
                'last_activity_at' => (string) ($row['last_activity_at'] ?? ''),
                'url' => function_exists('hw_community_space_url')
                    ? add_query_arg('hw_topic', $tid, hw_community_space_url('story', $sid))
                    : '',
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_ad_community_unanswered_topics')) {
    /**
     * Visible topics with zero replies (needs author/community attention).
     *
     * @param list<int> $story_ids
     * @return list<array<string,mixed>>
     */
    function hw_ad_community_unanswered_topics(array $story_ids, $limit = 5) {
        global $wpdb;
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        $limit = max(1, min(20, (int) $limit));
        if (!$story_ids || !function_exists('hw_community_table')) {
            return [];
        }
        $topics_t = hw_community_table('hw_community_topics');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) !== $topics_t) {
            return [];
        }
        $in = implode(',', array_fill(0, count($story_ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN placeholders bound via array_merge.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, scope_id, author_user_id, title, reply_count, score, last_activity_at
                 FROM %i
                 WHERE scope_type = %s AND scope_id IN ({$in}) AND status = %s
                   AND reply_count = 0
                 ORDER BY last_activity_at DESC
                 LIMIT %d",
                array_merge([$topics_t, 'story'], $story_ids, ['visible', $limit])
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $out = [];
        foreach ($rows ?: [] as $row) {
            $sid = (int) ($row['scope_id'] ?? 0);
            $tid = (int) ($row['id'] ?? 0);
            $author_id = (int) ($row['author_user_id'] ?? 0);
            $out[] = [
                'id' => $tid,
                'story_id' => $sid,
                'story_title' => get_the_title($sid),
                'author_id' => $author_id,
                'author_name' => $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : '',
                'title' => (string) ($row['title'] ?? ''),
                'reply_count' => 0,
                'score' => (int) ($row['score'] ?? 0),
                'last_activity_at' => (string) ($row['last_activity_at'] ?? ''),
                'url' => function_exists('hw_community_space_url')
                    ? add_query_arg('hw_topic', $tid, hw_community_space_url('story', $sid))
                    : '',
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_ad_community_list_owned_social')) {
    /**
     * First-class Communities the author owns (React /communities/ rooms).
     *
     * @return list<array{id:int,slug:string,name:string,member_count:int,url:string}>
     */
    function hw_ad_community_list_owned_social($user_id, $limit = 12) {
        $user_id = absint($user_id);
        $limit = max(1, min(40, (int) $limit));
        if ($user_id <= 0) {
            return [];
        }
        if (function_exists('kchw_hw_load_social_v2')) {
            kchw_hw_load_social_v2();
        }
        if (!function_exists('hw_social_v2_table')) {
            return [];
        }
        global $wpdb;
        $table = hw_social_v2_table('hw_communities');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [];
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, slug, name, member_count FROM %i
                 WHERE owner_id = %d AND status = 'active'
                 ORDER BY updated_at DESC, id DESC
                 LIMIT %d",
                $table,
                $user_id,
                $limit
            ),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $slug = (string) ($row['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'slug' => $slug,
                'name' => (string) ($row['name'] ?? $slug),
                'member_count' => (int) ($row['member_count'] ?? 0),
                'url' => home_url('/communities/?hw_community=' . rawurlencode($slug)),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_ad_community_recent_chapter_comments')) {
    /**
     * Newest chapter comments across an author's stories for the Studio Community inbox.
     *
     * @param list<int> $story_ids
     * @param int       $limit
     * @return list<array<string,mixed>>
     */
    function hw_ad_community_recent_chapter_comments(array $story_ids, int $limit = 30): array {
        global $wpdb;
        $story_ids = array_values(array_unique(array_filter(array_map('absint', $story_ids))));
        $limit = max(1, min(100, (int) $limit));
        if (!$story_ids || !function_exists('hw_table_name')) {
            return [];
        }
        $table = hw_table_name('hw_chapter_comments');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return [];
        }
        $in = implode(',', array_fill(0, count($story_ids), '%d'));
        $args = array_merge([$table], $story_ids, [$limit]);
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN placeholders bound via $args.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, chapter_id, story_id, user_id, content, status, is_pinned, created_at
                 FROM %i
                 WHERE story_id IN ({$in}) AND status IN ('approved', 'author_hidden')
                 ORDER BY created_at DESC, id DESC
                 LIMIT %d",
                ...$args
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $out = [];
        foreach ((array) $rows as $row) {
            $cid = (int) ($row['id'] ?? 0);
            $chid = (int) ($row['chapter_id'] ?? 0);
            $sid = (int) ($row['story_id'] ?? 0);
            $uid = (int) ($row['user_id'] ?? 0);
            $content = (string) ($row['content'] ?? '');
            $out[] = [
                'id' => $cid,
                'chapter_id' => $chid,
                'chapter_title' => $chid > 0 ? (string) get_the_title($chid) : '',
                'chapter_url' => $chid > 0 ? (string) get_permalink($chid) : '',
                'story_id' => $sid,
                'story_title' => $sid > 0 ? (string) get_the_title($sid) : '',
                'user_id' => $uid,
                'author_name' => $uid > 0 ? (string) get_the_author_meta('display_name', $uid) : __('Reader', 'default'),
                'content' => $content,
                'excerpt' => wp_html_excerpt(wp_strip_all_tags($content), 180, '…'),
                'status' => (string) ($row['status'] ?? 'approved'),
                'is_pinned' => !empty($row['is_pinned']),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_ad_community_muted_commenters')) {
    /**
     * Users muted from commenting on an author's stories.
     *
     * @param list<int> $story_ids
     * @param int       $limit
     * @return list<array<string,mixed>>
     */
    function hw_ad_community_muted_commenters(array $story_ids, int $limit = 50): array {
        global $wpdb;
        $story_ids = array_values(array_unique(array_filter(array_map('absint', $story_ids))));
        $limit = max(1, min(100, (int) $limit));
        if (!$story_ids || !function_exists('hw_table_name')) {
            return [];
        }
        $table = hw_table_name('hw_story_comment_mutes');
        $exists = function_exists('hw_table_exists')
            ? hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        if (!$exists) {
            return [];
        }
        $in = implode(',', array_fill(0, count($story_ids), '%d'));
        $args = array_merge([$table], $story_ids, [$limit]);
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic IN placeholders bound via $args.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, story_id, muted_user_id, muted_by, reason, created_at
                 FROM %i
                 WHERE story_id IN ({$in})
                 ORDER BY created_at DESC, id DESC
                 LIMIT %d",
                ...$args
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $out = [];
        foreach ((array) $rows as $row) {
            $sid = (int) ($row['story_id'] ?? 0);
            $muid = (int) ($row['muted_user_id'] ?? 0);
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'story_id' => $sid,
                'story_title' => $sid > 0 ? (string) get_the_title($sid) : '',
                'muted_user_id' => $muid,
                'user_name' => $muid > 0 ? (string) get_the_author_meta('display_name', $muid) : __('Reader', 'default'),
                'reason' => (string) ($row['reason'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        return $out;
    }
}

require_once __DIR__ . '/HearthWriteAuthorDashboardCommunityRender.php';


add_action('wp_ajax_hw_ad_community_open_story_room', static function () {
    check_ajax_referer('hw_ad_community', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('ad_community_open_room', 20, 60);
    }
    $uid = get_current_user_id();
    $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
    if (!function_exists('hw_social_ensure_story_community')) {
        if (function_exists('kchw_hw_load_social_v2')) {
            kchw_hw_load_social_v2();
        }
    }
    if (!function_exists('hw_social_ensure_story_community')) {
        wp_send_json_error(['message' => __('Communities are unavailable.', 'default')]);
    }
    $result = hw_social_ensure_story_community($story_id, $uid);
    if (empty($result['ok'])) {
        wp_send_json_error(['message' => $result['message'] ?? __('Could not open room.', 'default')]);
    }
    wp_send_json_success([
        'url' => (string) ($result['url'] ?? ''),
        'community_id' => (int) ($result['community_id'] ?? 0),
        'slug' => (string) ($result['slug'] ?? ''),
    ]);
});

add_action('wp_ajax_hw_ad_community_report_resolve', static function () {
    check_ajax_referer('hw_ad_community', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('ad_community_report', 30, 60);
    }
    $report_id = isset($_POST['report_id']) ? absint($_POST['report_id']) : 0;
    $hide = isset($_POST['hide']) && sanitize_text_field((string) wp_unslash($_POST['hide'])) === '1';
    if ($report_id <= 0) {
        wp_send_json_error(['message' => 'Invalid report'], 400);
    }
    global $wpdb;
    $reports_t = hw_community_table('hw_community_reports');
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d', $reports_t, $report_id), ARRAY_A);
    if (!$row) {
        wp_send_json_error(['message' => 'Missing report'], 404);
    }
    $target_type = sanitize_key((string) ($row['target_type'] ?? ''));
    $target_id = absint($row['target_id'] ?? 0);
    $scope = hw_community_scope_for_target($target_type, $target_id);
    $uid = get_current_user_id();
    if (!$scope || !hw_community_can_moderate($scope['scope_type'], $scope['scope_id'], $uid)) {
        wp_send_json_error(['message' => 'Forbidden'], 403);
    }
    $wpdb->update($reports_t, ['status' => 'resolved'], ['id' => $report_id], ['%s'], ['%d']);
    if ($hide) {
        if ($target_type === 'story_art' && function_exists('hw_story_art_unpublish_tab')) {
            hw_story_art_unpublish_tab($target_id, $uid);
        } else {
            $table = hw_community_target_table($target_type);
            if ($table !== '') {
                $wpdb->update($table, ['status' => 'hidden'], ['id' => $target_id], ['%s'], ['%d']);
                $author = (int) $wpdb->get_var($wpdb->prepare('SELECT author_user_id FROM %i WHERE id=%d', $table, $target_id));
                if ($author > 0) {
                    hw_community_recalc_user_reputation($author, $scope['scope_type'], $scope['scope_id']);
                }
            }
        }
    }
    wp_send_json_success(['ok' => true]);
});
