<?php
/**
 * Community reputation engine (Commons Trust).
 *
 * Per-community score: topics, replies, **net** votes (ups − downs), reactions.
 * Profile total also folds in account age, Weekly Prompt participation, and
 * net votes on reviews / chapter comments (sitewide extras row).
 *
 * @see docs/social-system.md
 * @see docs/progression-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_community_rep_scope_types')) {
    /** @return list<string> */
    function hw_community_rep_scope_types() {
        return ['story', 'genre', 'platform', 'global'];
    }
}

if (!function_exists('hw_community_rep_scope_ok')) {
    function hw_community_rep_scope_ok($scope_type, $scope_id) {
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($scope_type === 'global') {
            return $scope_id === 0;
        }
        if ($scope_type === 'platform') {
            return $scope_id === 0;
        }
        return in_array($scope_type, ['story', 'genre'], true) && $scope_id > 0;
    }
}

if (!function_exists('hw_community_user_rep_total')) {
    /** Profile-level total reputation (all communities + sitewide extras). */
    function hw_community_user_rep_total($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return 0;
        }
        return max(0, (int) get_user_meta($user_id, 'hw_community_reputation', true));
    }
}

if (!function_exists('hw_community_user_rep')) {
    /**
     * @param string $scope_type Empty = total (profile). Pass story|genre|platform for local score.
     */
    function hw_community_user_rep($user_id, $scope_type = '', $scope_id = 0) {
        $user_id = (int) $user_id;
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($user_id <= 0) {
            return 0;
        }
        if ($scope_type === '' || !hw_community_rep_scope_ok($scope_type, $scope_id)) {
            if ($scope_type === '') {
                return hw_community_user_rep_total($user_id);
            }
            return 0;
        }
        global $wpdb;
        $t = hw_community_table('hw_community_reputation');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return 0;
        }
        return max(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT score FROM %i WHERE user_id=%d AND scope_type=%s AND scope_id=%d",
            $t,
            $user_id,
            $scope_type,
            $scope_id
        )));
    }
}

if (!function_exists('hw_community_user_rep_breakdown')) {
    /**
     * @return list<array{scope_type:string,scope_id:int,score:int,label:string,url:string}>
     */
    function hw_community_user_rep_breakdown($user_id, $limit = 12) {
        $user_id = (int) $user_id;
        $limit = max(1, min(40, (int) $limit));
        if ($user_id <= 0) {
            return [];
        }
        global $wpdb;
        $t = hw_community_table('hw_community_reputation');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT scope_type, scope_id, score FROM %i WHERE user_id=%d AND score>0 ORDER BY score DESC LIMIT %d",
            $t,
            $user_id,
            $limit
        ), ARRAY_A);
        $out = [];
        foreach ($rows ?: [] as $row) {
            $stype = sanitize_key((string) ($row['scope_type'] ?? ''));
            $sid = (int) ($row['scope_id'] ?? 0);
            $out[] = [
                'scope_type' => $stype,
                'scope_id' => $sid,
                'score' => (int) ($row['score'] ?? 0),
                'label' => function_exists('hw_community_scope_label') ? hw_community_scope_label($stype, $sid) : $stype,
                'url' => function_exists('hw_community_space_url') ? hw_community_space_url($stype, $sid) : '',
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_community_scope_for_target')) {
    /** @return array{scope_type:string,scope_id:int}|null */
    function hw_community_scope_for_target($target_type, $target_id) {
        global $wpdb;
        $target_type = sanitize_key((string) $target_type);
        $target_id = (int) $target_id;
        if ($target_id <= 0) {
            return null;
        }
        if ($target_type === 'topic') {
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT scope_type, scope_id FROM %i WHERE id=%d',
                hw_community_table('hw_community_topics'),
                $target_id
            ), ARRAY_A);
            if (!$row) {
                return null;
            }
            return [
                'scope_type' => sanitize_key((string) $row['scope_type']),
                'scope_id' => (int) $row['scope_id'],
            ];
        }
        if ($target_type === 'reply') {
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT t.scope_type, t.scope_id
                 FROM %i r
                 INNER JOIN %i t ON t.id = r.topic_id
                 WHERE r.id=%d',
                hw_community_table('hw_community_replies'),
                hw_community_table('hw_community_topics'),
                $target_id
            ), ARRAY_A);
            if (!$row) {
                return null;
            }
            return [
                'scope_type' => sanitize_key((string) $row['scope_type']),
                'scope_id' => (int) $row['scope_id'],
            ];
        }
        if ($target_type === 'story_art' && function_exists('hw_story_art_table')) {
            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT story_id FROM %i WHERE id=%d',
                hw_story_art_table('hw_story_art_tab'),
                $target_id
            ), ARRAY_A);
            if (!$row) {
                return null;
            }
            return [
                'scope_type' => 'story',
                'scope_id' => (int) $row['story_id'],
            ];
        }
        if ($target_type === 'art_sub' && function_exists('hw_story_art_get_submission')) {
            $row = hw_story_art_get_submission($target_id);
            if (!$row) {
                return null;
            }
            return [
                'scope_type' => 'story',
                'scope_id' => (int) $row['story_id'],
            ];
        }
        return null;
    }
}

if (!function_exists('hw_community_score_from_parts')) {
    /**
     * @param int $net_votes Ups minus downs (after trust policy); may be negative.
     */
    function hw_community_score_from_parts($topics, $replies, $net_votes, $react_received) {
        $rep = ((int) $topics * 8) + ((int) $replies * 3) + ((int) $net_votes * 2) + (int) $react_received;
        return max(0, min(5000, $rep));
    }
}

if (!function_exists('hw_community_trust_policy_enabled')) {
    function hw_community_trust_policy_enabled() {
        return (bool) apply_filters('hw_community_trust_policy_enabled', true);
    }
}

if (!function_exists('hw_community_trust_vote_count_received')) {
    /**
     * Votes on a user's community content (topics/replies), excluding self-votes when policy is on.
     *
     * @param int $vote 1 upvote, -1 downvote
     */
    function hw_community_trust_vote_count_received($user_id, $scope_type, $scope_id, $vote) {
        $user_id = (int) $user_id;
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $vote = (int) $vote === -1 ? -1 : 1;
        if ($user_id <= 0 || !hw_community_rep_scope_ok($scope_type, $scope_id) || $scope_type === 'global') {
            return 0;
        }
        global $wpdb;
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        $votes_t = hw_community_table('hw_community_votes');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $votes_t)) !== $votes_t) {
            return 0;
        }
        if (hw_community_trust_policy_enabled()) {
            return (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM %i v
                INNER JOIN (
                    SELECT 'topic' AS target_type, id AS target_id, author_user_id
                      FROM %i
                     WHERE scope_type = %s AND scope_id = %d AND status <> 'hidden'
                    UNION ALL
                    SELECT 'reply', r.id, r.author_user_id
                      FROM %i r
                      INNER JOIN %i t ON t.id = r.topic_id
                     WHERE t.scope_type = %s AND t.scope_id = %d
                       AND r.status <> 'hidden' AND t.status <> 'hidden'
                ) c ON c.target_type = v.target_type AND c.target_id = v.target_id
                WHERE c.author_user_id = %d AND v.vote = %d AND v.user_id <> %d",
                $votes_t,
                $topics_t,
                $scope_type,
                $scope_id,
                $replies_t,
                $topics_t,
                $scope_type,
                $scope_id,
                $user_id,
                $vote,
                $user_id
            ));
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i v
            INNER JOIN (
                SELECT 'topic' AS target_type, id AS target_id, author_user_id
                  FROM %i
                 WHERE scope_type = %s AND scope_id = %d AND status <> 'hidden'
                UNION ALL
                SELECT 'reply', r.id, r.author_user_id
                  FROM %i r
                  INNER JOIN %i t ON t.id = r.topic_id
                 WHERE t.scope_type = %s AND t.scope_id = %d
                   AND r.status <> 'hidden' AND t.status <> 'hidden'
            ) c ON c.target_type = v.target_type AND c.target_id = v.target_id
            WHERE c.author_user_id = %d AND v.vote = %d",
            $votes_t,
            $topics_t,
            $scope_type,
            $scope_id,
            $replies_t,
            $topics_t,
            $scope_type,
            $scope_id,
            $user_id,
            $vote
        ));
    }
}

if (!function_exists('hw_community_trust_eligible_upvotes_received')) {
    /**
     * @deprecated Prefer hw_community_trust_eligible_net_votes_received().
     */
    function hw_community_trust_eligible_upvotes_received($user_id, $scope_type, $scope_id) {
        return hw_community_trust_vote_count_received($user_id, $scope_type, $scope_id, 1);
    }
}

if (!function_exists('hw_community_trust_eligible_net_votes_received')) {
    /**
     * Net votes (ups − downs) on the user's content in one scope, after trust policy.
     */
    function hw_community_trust_eligible_net_votes_received($user_id, $scope_type, $scope_id) {
        $ups = hw_community_trust_vote_count_received($user_id, $scope_type, $scope_id, 1);
        $downs = hw_community_trust_vote_count_received($user_id, $scope_type, $scope_id, -1);
        $ups = hw_community_trust_adjust_upvotes($user_id, $scope_type, $scope_id, $ups);
        return (int) $ups - (int) $downs;
    }
}

if (!function_exists('hw_community_trust_reciprocal_upvote_pairs')) {
    /**
     * Count distinct voters who upvoted this user's content and also received an upvote from this user (same scope).
     */
    function hw_community_trust_reciprocal_upvote_pairs($user_id, $scope_type, $scope_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !hw_community_trust_policy_enabled()) {
            return 0;
        }
        global $wpdb;
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        $votes_t = hw_community_table('hw_community_votes');
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if (!hw_community_rep_scope_ok($scope_type, $scope_id) || $scope_type === 'global') {
            return 0;
        }
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $votes_t)) !== $votes_t) {
            return 0;
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT v_in.user_id) FROM %i v_in
            INNER JOIN (
                SELECT 'topic' AS target_type, id AS target_id, author_user_id
                  FROM %i
                 WHERE scope_type = %s AND scope_id = %d AND status <> 'hidden'
                UNION ALL
                SELECT 'reply', r.id, r.author_user_id
                  FROM %i r
                  INNER JOIN %i t ON t.id = r.topic_id
                 WHERE t.scope_type = %s AND t.scope_id = %d
                   AND r.status <> 'hidden' AND t.status <> 'hidden'
            ) mine
              ON mine.target_type = v_in.target_type AND mine.target_id = v_in.target_id
            INNER JOIN (
                SELECT 'topic' AS target_type, id AS target_id, author_user_id
                  FROM %i
                 WHERE scope_type = %s AND scope_id = %d AND status <> 'hidden'
                UNION ALL
                SELECT 'reply', r.id, r.author_user_id
                  FROM %i r
                  INNER JOIN %i t ON t.id = r.topic_id
                 WHERE t.scope_type = %s AND t.scope_id = %d
                   AND r.status <> 'hidden' AND t.status <> 'hidden'
            ) theirs
              ON theirs.author_user_id = v_in.user_id
            INNER JOIN %i v_out
              ON v_out.target_type = theirs.target_type AND v_out.target_id = theirs.target_id
             AND v_out.user_id = %d AND v_out.vote = 1
            WHERE mine.author_user_id = %d AND v_in.vote = 1 AND v_in.user_id <> %d",
            $votes_t,
            $topics_t,
            $scope_type,
            $scope_id,
            $replies_t,
            $topics_t,
            $scope_type,
            $scope_id,
            $topics_t,
            $scope_type,
            $scope_id,
            $replies_t,
            $topics_t,
            $scope_type,
            $scope_id,
            $votes_t,
            $user_id,
            $user_id,
            $user_id
        ));
    }
}

if (!function_exists('hw_community_trust_adjust_upvotes')) {
    /** Apply reciprocity damping to eligible upvote count. */
    function hw_community_trust_adjust_upvotes($user_id, $scope_type, $scope_id, $eligible_upvotes) {
        $eligible_upvotes = max(0, (int) $eligible_upvotes);
        if (!hw_community_trust_policy_enabled()) {
            return $eligible_upvotes;
        }
        $pairs = hw_community_trust_reciprocal_upvote_pairs($user_id, $scope_type, $scope_id);
        $damp = (int) apply_filters('hw_community_trust_reciprocal_damp_per_pair', 1, $user_id, $scope_type, $scope_id);
        return max(0, $eligible_upvotes - ($pairs * max(0, $damp)));
    }
}

if (!function_exists('hw_community_recalc_scope_reputation')) {
    /**
     * Recalculate one community's reputation for a user; refresh profile total.
     */
    function hw_community_recalc_scope_reputation($user_id, $scope_type, $scope_id) {
        $user_id = (int) $user_id;
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($user_id <= 0 || !hw_community_rep_scope_ok($scope_type, $scope_id) || $scope_type === 'global') {
            return 0;
        }
        global $wpdb;
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        $react_t = hw_community_table('hw_community_reactions');
        $rep_t = hw_community_table('hw_community_reputation');

        $topics = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE author_user_id=%d AND scope_type=%s AND scope_id=%d AND status<>'hidden'",
            $topics_t,
            $user_id,
            $scope_type,
            $scope_id
        ));
        $replies = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i r
             INNER JOIN %i t ON t.id = r.topic_id
             WHERE r.author_user_id=%d AND t.scope_type=%s AND t.scope_id=%d
               AND r.status<>'hidden' AND t.status<>'hidden'",
            $replies_t,
            $topics_t,
            $user_id,
            $scope_type,
            $scope_id
        ));
        $net_votes = hw_community_trust_policy_enabled()
            ? hw_community_trust_eligible_net_votes_received($user_id, $scope_type, $scope_id)
            : ((int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(up_count),0) - COALESCE(SUM(down_count),0) FROM (
                    SELECT up_count, down_count FROM %i
                      WHERE author_user_id=%d AND scope_type=%s AND scope_id=%d AND status<>'hidden'
                    UNION ALL
                    SELECT r.up_count, r.down_count FROM %i r
                      INNER JOIN %i t ON t.id = r.topic_id
                      WHERE r.author_user_id=%d AND t.scope_type=%s AND t.scope_id=%d
                        AND r.status<>'hidden' AND t.status<>'hidden'
                ) x",
                $topics_t,
                $replies_t,
                $topics_t,
                $user_id,
                $scope_type,
                $scope_id,
                $user_id,
                $scope_type,
                $scope_id
            )));
        $react_received = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i rx
             LEFT JOIN %i t ON rx.target_type='topic' AND rx.target_id=t.id
             LEFT JOIN %i p ON rx.target_type='reply' AND rx.target_id=p.id
             LEFT JOIN %i tp ON p.topic_id = tp.id
             WHERE rx.user_id<>%d
               AND (
                 (t.author_user_id=%d AND t.scope_type=%s AND t.scope_id=%d AND t.status<>'hidden')
                 OR (p.author_user_id=%d AND tp.scope_type=%s AND tp.scope_id=%d AND p.status<>'hidden' AND tp.status<>'hidden')
               )",
            $react_t,
            $topics_t,
            $replies_t,
            $topics_t,
            $user_id,
            $user_id,
            $scope_type,
            $scope_id,
            $user_id,
            $scope_type,
            $scope_id
        ));

        $score = hw_community_score_from_parts($topics, $replies, $net_votes, $react_received);
        $now = current_time('mysql');
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE user_id=%d AND scope_type=%s AND scope_id=%d",
            $rep_t,
            $user_id,
            $scope_type,
            $scope_id
        ));
        $payload = [
            'user_id' => $user_id,
            'scope_type' => $scope_type,
            'scope_id' => $scope_id,
            'score' => $score,
            'topics_count' => $topics,
            'replies_count' => $replies,
            // Column name is historical; value is **net** votes (ups − downs).
            'upvotes_received' => $net_votes,
            'reactions_received' => $react_received,
            'updated_at' => $now,
        ];
        if ($existing > 0) {
            $wpdb->update($rep_t, $payload, ['id' => $existing], ['%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s'], ['%d']);
        } else {
            $wpdb->insert($rep_t, $payload, ['%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s']);
        }

        hw_community_refresh_total_reputation($user_id);
        return $score;
    }
}

if (!function_exists('hw_community_trust_account_age_bonus')) {
    /** Slight Commons Trust bonus for account age (max 36). */
    function hw_community_trust_account_age_bonus($user_id) {
        $user_id = (int) $user_id;
        $user = get_userdata($user_id);
        if (!$user) {
            return 0;
        }
        $registered = strtotime((string) $user->user_registered);
        if (!$registered) {
            return 0;
        }
        $days = max(0, (int) floor((time() - $registered) / DAY_IN_SECONDS));
        $bonus = (int) floor($days / 45) * 3;
        $bonus = max(0, min(36, $bonus));
        return (int) apply_filters('hw_community_trust_account_age_bonus', $bonus, $user_id, $days);
    }
}

if (!function_exists('hw_community_trust_arena_participation_bonus')) {
    /**
     * Consistent Weekly Prompt participation (distinct recent prompts + votes received).
     */
    function hw_community_trust_arena_participation_bonus($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !function_exists('hw_table_name')) {
            return 0;
        }
        global $wpdb;
        $subs = hw_table_name('hw_prompt_submissions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $subs)) !== $subs) {
            return 0;
        }
        $window_days = max(30, (int) apply_filters('hw_community_trust_arena_window_days', 90, $user_id));
        $distinct = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT prompt_id) FROM %i
             WHERE user_id=%d AND status='published'
               AND submitted_at >= (NOW() - INTERVAL %d DAY)",
            $subs,
            $user_id,
            $window_days
        ));
        $votes_received = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(vote_count),0) FROM %i
             WHERE user_id=%d AND status='published'",
            $subs,
            $user_id
        ));
        $part = min(48, $distinct * 8);
        $votes = min(40, $votes_received);
        $bonus = $part + $votes;
        return (int) apply_filters('hw_community_trust_arena_participation_bonus', $bonus, $user_id, $distinct, $votes_received);
    }
}

if (!function_exists('hw_community_trust_review_net_votes')) {
    /** Net helpful votes on the user's published reviews. */
    function hw_community_trust_review_net_votes($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !function_exists('hw_table_name')) {
            return 0;
        }
        global $wpdb;
        $reviews = hw_table_name('hw_story_reviews');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $reviews)) !== $reviews) {
            return 0;
        }
        // Prefer denormalized counts on review rows when present.
        $cols = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $reviews), 0);
        $cols = is_array($cols) ? $cols : [];
        if (in_array('upvote_count', $cols, true) && in_array('downvote_count', $cols, true)) {
            return (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(upvote_count),0) - COALESCE(SUM(downvote_count),0)
                 FROM %i WHERE user_id=%d",
                $reviews,
                $user_id
            ));
        }
        $votes = hw_table_name('hw_review_votes');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $votes)) !== $votes) {
            return 0;
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(v.vote_value),0)
             FROM %i v
             INNER JOIN %i r ON r.id = v.review_id OR r.review_id = v.review_id
             WHERE r.user_id=%d
               AND (v.user_id IS NULL OR v.user_id=0 OR v.user_id<>%d)",
            $votes,
            $reviews,
            $user_id,
            $user_id
        ));
    }
}

if (!function_exists('hw_community_trust_chapter_comment_net_votes')) {
    /** Net votes on the user's chapter discussion comments. */
    function hw_community_trust_chapter_comment_net_votes($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !function_exists('hw_table_name')) {
            return 0;
        }
        global $wpdb;
        $comments = hw_table_name('hw_chapter_comments');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $comments)) !== $comments) {
            return 0;
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(up_count),0) - COALESCE(SUM(down_count),0)
             FROM %i
             WHERE user_id=%d AND status IN ('visible','approved')",
            $comments,
            $user_id
        ));
    }
}

if (!function_exists('hw_community_sync_global_reputation_row')) {
    /**
     * Sitewide extras: account age, arena participation, review/chapter net votes.
     */
    function hw_community_sync_global_reputation_row($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return 0;
        }
        global $wpdb;
        $rep_t = hw_community_table('hw_community_reputation');
        $age = hw_community_trust_account_age_bonus($user_id);
        $arena = hw_community_trust_arena_participation_bonus($user_id);
        $review_net = hw_community_trust_review_net_votes($user_id);
        $comment_net = hw_community_trust_chapter_comment_net_votes($user_id);
        $score = $age + $arena + ((int) $review_net * 2) + ((int) $comment_net * 2);
        $score = max(0, min(5000, (int) apply_filters(
            'hw_community_trust_global_score',
            $score,
            $user_id,
            compact('age', 'arena', 'review_net', 'comment_net')
        )));
        $now = current_time('mysql');
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE user_id=%d AND scope_type='global' AND scope_id=0",
            $rep_t,
            $user_id
        ));
        $payload = [
            'user_id' => $user_id,
            'scope_type' => 'global',
            'scope_id' => 0,
            'score' => $score,
            'topics_count' => 0,
            'replies_count' => 0,
            'upvotes_received' => (int) $review_net + (int) $comment_net,
            'reactions_received' => 0,
            'updated_at' => $now,
        ];
        if ($existing > 0) {
            $wpdb->update($rep_t, $payload, ['id' => $existing], ['%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s'], ['%d']);
        } else {
            $wpdb->insert($rep_t, $payload, ['%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s']);
        }
        return $score;
    }
}

if (!function_exists('hw_community_refresh_total_reputation')) {
    /** Sum per-community + global rows into profile total meta (feeds review trust). */
    function hw_community_refresh_total_reputation($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return 0;
        }
        global $wpdb;
        $rep_t = hw_community_table('hw_community_reputation');
        $total = 0;
        $topics = 0;
        $replies = 0;
        $ups = 0;
        $reacts = 0;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rep_t)) === $rep_t) {
            hw_community_sync_global_reputation_row($user_id);
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT COALESCE(SUM(score),0) AS score,
                        COALESCE(SUM(topics_count),0) AS topics_count,
                        COALESCE(SUM(replies_count),0) AS replies_count,
                        COALESCE(SUM(upvotes_received),0) AS upvotes_received,
                        COALESCE(SUM(reactions_received),0) AS reactions_received
                 FROM %i WHERE user_id=%d",
                $rep_t,
                $user_id
            ), ARRAY_A);
            $total = max(0, min(5000, (int) ($row['score'] ?? 0)));
            $topics = (int) ($row['topics_count'] ?? 0);
            $replies = (int) ($row['replies_count'] ?? 0);
            $ups = (int) ($row['upvotes_received'] ?? 0);
            $reacts = (int) ($row['reactions_received'] ?? 0);
        }
        update_user_meta($user_id, 'hw_community_reputation', $total);
        update_user_meta($user_id, 'hw_community_topics_count', $topics);
        update_user_meta($user_id, 'hw_community_replies_count', $replies);
        update_user_meta($user_id, 'hw_community_upvotes_received', $ups);
        update_user_meta($user_id, 'hw_community_reactions_received', $reacts);
        if (function_exists('hw_recalculate_reviewer_profile')) {
            hw_recalculate_reviewer_profile($user_id);
        }
        return $total;
    }
}

if (!function_exists('hw_community_recalc_user_reputation')) {
    /**
     * @param string $scope_type Optional community scope; empty recalculates every community the user touched.
     */
    function hw_community_recalc_user_reputation($user_id, $scope_type = '', $scope_id = 0) {
        $user_id = (int) $user_id;
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($user_id <= 0) {
            return 0;
        }
        if ($scope_type !== '' && hw_community_rep_scope_ok($scope_type, $scope_id) && $scope_type !== 'global') {
            return hw_community_recalc_scope_reputation($user_id, $scope_type, $scope_id);
        }
        global $wpdb;
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        $scopes = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT scope_type, scope_id FROM (
                SELECT scope_type, scope_id FROM %i WHERE author_user_id=%d
                UNION
                SELECT t.scope_type, t.scope_id FROM %i r
                  INNER JOIN %i t ON t.id = r.topic_id
                  WHERE r.author_user_id=%d
            ) s",
            $topics_t,
            $replies_t,
            $topics_t,
            $user_id,
            $user_id
        ), ARRAY_A);
        foreach ($scopes ?: [] as $scope) {
            $stype = sanitize_key((string) ($scope['scope_type'] ?? ''));
            $sid = (int) ($scope['scope_id'] ?? 0);
            if (!hw_community_rep_scope_ok($stype, $sid) || $stype === 'global') {
                continue;
            }
            // Avoid nested refresh_total on every scope — batch at end.
            $prev = hw_community_recalc_scope_reputation($user_id, $stype, $sid);
            unset($prev);
        }
        return hw_community_refresh_total_reputation($user_id);
    }
}

/**
 * Avoid recursive refresh storms — reserved; scope recalc still refreshes totals.
 */

add_action('hw_chapter_comment_voted', static function ($comment_id) {
    global $wpdb;
    $comment_id = (int) $comment_id;
    if ($comment_id <= 0 || !function_exists('hw_table_name')) {
        return;
    }
    $author = (int) $wpdb->get_var($wpdb->prepare(
        'SELECT user_id FROM %i WHERE id=%d',
        hw_table_name('hw_chapter_comments'),
        $comment_id
    ));
    if ($author > 0) {
        hw_community_refresh_total_reputation($author);
    }
}, 20, 1);

add_action('hw_review_voted', static function ($review_id, $author_id = 0) {
    $author_id = (int) $author_id;
    if ($author_id <= 0 && $review_id > 0 && function_exists('hw_ratings_review_user_id')) {
        $author_id = (int) hw_ratings_review_user_id((int) $review_id);
    }
    if ($author_id > 0) {
        hw_community_refresh_total_reputation($author_id);
    }
}, 20, 2);

add_action('hw_arena_submission_published', static function ($prompt_id, $submission_id = 0, $user_id = 0) {
    $user_id = (int) $user_id;
    if ($user_id <= 0 && (int) $submission_id > 0 && function_exists('hw_arena_get_submission')) {
        $sub = hw_arena_get_submission((int) $submission_id);
        $user_id = (int) ($sub['user_id'] ?? 0);
    }
    if ($user_id > 0) {
        hw_community_refresh_total_reputation($user_id);
    }
}, 20, 3);

add_action('hw_arena_vote_toggled', static function ($submission_id) {
    if ($submission_id <= 0 || !function_exists('hw_arena_get_submission')) {
        return;
    }
    $sub = hw_arena_get_submission((int) $submission_id);
    $author = (int) ($sub['user_id'] ?? 0);
    if ($author > 0) {
        hw_community_refresh_total_reputation($author);
    }
}, 20, 1);
