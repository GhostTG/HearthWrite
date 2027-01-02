<?php
/**
 * Community reputation engine (Commons Trust — D11 quality-only).
 *
 * Per-community score: eligible-voter **net** votes (ups − downs, ×2) after
 * account-age (≥7d), verified-email, non-self, and reciprocity damping checks.
 * Raw volume weights (topics, replies, reactions) are 0 under D11.
 * Profile total also folds in account age (max 36) and eligible-voter net votes
 * on reviews (×2) and chapter comments (×2) via the sitewide `global` row.
 * Isolated from gamification progression (never reads XP, badges, or streaks).
 *
 * @see docs/social-system.md
 * @see docs/progression-system.md
 * @see docs/gamification.md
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
     * D11 quality-only scope score: raw volume weights (topics, replies, reactions)
     * are 0; only eligible-voter net votes (×2) contribute, clamped to 0..5000.
     *
     * @param int $topics         Raw topic count (weight 0 under D11; retained for signature compatibility).
     * @param int $replies        Raw reply count (weight 0 under D11; retained for signature compatibility).
     * @param int $net_votes      Eligible-voter ups minus downs (after trust policy); may be negative.
     * @param int $react_received Raw reaction count (weight 0 under D11; retained for signature compatibility).
     * @return int
     */
    function hw_community_score_from_parts($topics, $replies, $net_votes, $react_received) {
        unset($topics, $replies, $react_received);
        $rep = ((int) $net_votes * 2);
        return max(0, min(5000, $rep));
    }
}

if (!function_exists('hw_community_trust_policy_enabled')) {
    function hw_community_trust_policy_enabled() {
        return (bool) apply_filters('hw_community_trust_policy_enabled', true);
    }
}

if (!function_exists('hw_community_trust_voter_is_eligible')) {
    /**
     * D11 voter eligibility gate for Commons Trust:
     * - Registered user (not guest)
     * - Not voting on own content
     * - Account age ≥ 7 days (filterable via `hw_community_trust_voter_min_age_days`)
     * - Verified email (explicit `hw_email_verified === '0'` is rejected; admins exempt)
     *
     * @param int $voter_user_id
     * @param int $subject_user_id Optional content author user ID (excludes self-votes).
     * @return bool
     */
    function hw_community_trust_voter_is_eligible($voter_user_id, $subject_user_id = 0) {
        $voter_user_id = absint($voter_user_id);
        $subject_user_id = absint($subject_user_id);
        if ($voter_user_id <= 0) {
            return false;
        }
        if ($subject_user_id > 0 && $voter_user_id === $subject_user_id) {
            return false;
        }

        $min_days = max(0, (int) apply_filters('hw_community_trust_voter_min_age_days', 7, $voter_user_id));
        $user = function_exists('get_userdata') ? get_userdata($voter_user_id) : null;
        if (!$user || empty($user->user_registered)) {
            return false;
        }
        $registered_ts = strtotime((string) $user->user_registered);
        if (!$registered_ts) {
            return false;
        }
        $day_seconds = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
        if ($min_days > 0 && (time() - $registered_ts) < ($min_days * $day_seconds)) {
            return false;
        }

        $is_admin = function_exists('user_can') && user_can($voter_user_id, 'manage_options');
        if (!$is_admin) {
            $verified_meta = function_exists('get_user_meta')
                ? (string) get_user_meta($voter_user_id, 'hw_email_verified', true)
                : '';
            if ($verified_meta === '0') {
                return false;
            }
            if (
                $verified_meta !== '1'
                && function_exists('hw_account_email_is_verified')
                && !hw_account_email_is_verified($voter_user_id)
            ) {
                return false;
            }
        }

        return (bool) apply_filters('hw_community_trust_voter_is_eligible', true, $voter_user_id, $subject_user_id);
    }
}

if (!function_exists('hw_community_trust_vote_count_received')) {
    /**
     * Votes on a user's community content (topics/replies), counting only eligible
     * voters (account ≥ 7 days, verified email, non-self) when trust policy is on.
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
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT v.user_id, COUNT(*) AS vote_cnt FROM %i v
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
                WHERE c.author_user_id = %d AND v.vote = %d AND v.user_id <> %d
                GROUP BY v.user_id",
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
            ), ARRAY_A);
            $total = 0;
            foreach ($rows ?: [] as $row) {
                $voter_id = (int) ($row['user_id'] ?? 0);
                if (!hw_community_trust_voter_is_eligible($voter_id, $user_id)) {
                    continue;
                }
                $total += (int) ($row['vote_cnt'] ?? 0);
            }
            return $total;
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
        $voter_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT v_in.user_id FROM %i v_in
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
        $pairs = 0;
        foreach ((array) $voter_ids as $voter_id) {
            if (hw_community_trust_voter_is_eligible((int) $voter_id, $user_id)) {
                $pairs++;
            }
        }
        return $pairs;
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
                $user_id,
                $scope_type,
                $scope_id,
                $replies_t,
                $topics_t,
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
     * Deprecated: Weekly Prompt popularity is isolated from review Trust weighting.
     */
    function hw_community_trust_arena_participation_bonus($user_id) {
        unset($user_id);
        return 0;
    }
}

if (!function_exists('hw_community_trust_review_net_votes')) {
    /** Net helpful votes on the user's published reviews from D11-eligible voters. */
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
        $votes = hw_table_name('hw_review_votes');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $votes)) !== $votes) {
            return 0;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT v.user_id, COALESCE(SUM(v.vote_value), 0) AS net_vote
             FROM %i v
             INNER JOIN %i r ON (r.review_id = v.review_id OR (r.review_id = 0 AND r.id = v.review_id))
             WHERE r.user_id = %d
               AND v.user_id > 0
               AND v.user_id <> %d
             GROUP BY v.user_id",
            $votes,
            $reviews,
            $user_id,
            $user_id
        ), ARRAY_A);
        $net = 0;
        $enforce = hw_community_trust_policy_enabled();
        foreach ($rows ?: [] as $row) {
            $voter_id = (int) ($row['user_id'] ?? 0);
            if ($enforce && !hw_community_trust_voter_is_eligible($voter_id, $user_id)) {
                continue;
            }
            $net += (int) ($row['net_vote'] ?? 0);
        }
        return $net;
    }
}

if (!function_exists('hw_community_trust_chapter_comment_net_votes')) {
    /** Net votes on the user's chapter discussion comments from D11-eligible voters. */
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
        $votes = hw_table_name('hw_chapter_comment_votes');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $votes)) !== $votes) {
            return 0;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT v.user_id, COALESCE(SUM(v.vote), 0) AS net_vote
             FROM %i v
             INNER JOIN %i c ON c.id = v.comment_id
             WHERE c.user_id = %d
               AND c.status IN ('visible', 'approved')
               AND v.user_id > 0
               AND v.user_id <> %d
             GROUP BY v.user_id",
            $votes,
            $comments,
            $user_id,
            $user_id
        ), ARRAY_A);
        $net = 0;
        $enforce = hw_community_trust_policy_enabled();
        foreach ($rows ?: [] as $row) {
            $voter_id = (int) ($row['user_id'] ?? 0);
            if ($enforce && !hw_community_trust_voter_is_eligible($voter_id, $user_id)) {
                continue;
            }
            $net += (int) ($row['net_vote'] ?? 0);
        }
        return $net;
    }
}

if (!function_exists('hw_community_sync_global_reputation_row')) {
    /**
     * Sitewide extras: account age and review/chapter net votes.
     */
    function hw_community_sync_global_reputation_row($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return 0;
        }
        global $wpdb;
        $rep_t = hw_community_table('hw_community_reputation');
        $age = hw_community_trust_account_age_bonus($user_id);
        $review_net = hw_community_trust_review_net_votes($user_id);
        $comment_net = hw_community_trust_chapter_comment_net_votes($user_id);
        $score = $age + ((int) $review_net * 2) + ((int) $comment_net * 2);
        $score = max(0, min(5000, (int) apply_filters(
            'hw_community_trust_global_score',
            $score,
            $user_id,
            compact('age', 'review_net', 'comment_net')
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
            $user_id,
            $replies_t,
            $topics_t,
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

if (function_exists('add_action')) {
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
}
