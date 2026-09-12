<?php
/**
 * Story + genre community topics (fan discussion).
 * Shortcodes: [hearthwrite_story_community], [hearthwrite_communities]
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_COMMUNITY_DB_VERSION')) {
    define('HW_COMMUNITY_DB_VERSION', '1.5.0');
}

if (!function_exists('hw_community_table')) {
    function hw_community_table($suffix) {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }
}

if (!function_exists('hw_community_asset_url')) {
    /**
     * Theme URI for a file under assets/communities/, if readable.
     *
     * @param string $file Basename (e.g. hw-communities-hub-atmosphere.webp).
     */
    function hw_community_asset_url($file) {
        $file = ltrim(str_replace(['..', '\\'], '', (string) $file), '/');
        if ($file === '' || !function_exists('get_stylesheet_directory')) {
            return '';
        }
        $path = trailingslashit(get_stylesheet_directory()) . 'assets/communities/' . $file;
        if (!is_readable($path)) {
            return '';
        }
        return trailingslashit(get_stylesheet_directory_uri()) . 'assets/communities/' . $file;
    }
}

if (!function_exists('hw_community_room_art_catalog')) {
    /**
     * Hearth Wash watercolor room banners for genre cards and story fallbacks.
     *
     * @return list<string>
     */
    function hw_community_room_art_catalog() {
        return [
            'hw-room-wash-hearth-study.webp',
            'hw-room-wash-rain-window.webp',
            'hw-room-wash-garden-dusk.webp',
            'hw-room-wash-night-desk.webp',
            'hw-room-wash-cafe-corner.webp',
            'hw-room-wash-shelf-glow.webp',
        ];
    }
}

if (!function_exists('hw_community_room_art_for_key')) {
    /**
     * Stable room art URL for a genre slug / story id key.
     */
    function hw_community_room_art_for_key($key) {
        $key = strtolower(trim((string) $key));
        $catalog = hw_community_room_art_catalog();
        if (!$catalog) {
            return '';
        }
        $pref = [
            'action' => 'hw-room-wash-garden-dusk.webp',
            'adventure' => 'hw-room-wash-garden-dusk.webp',
            'fantasy' => 'hw-room-wash-night-desk.webp',
            'romance' => 'hw-room-wash-hearth-study.webp',
            'mystery' => 'hw-room-wash-rain-window.webp',
            'horror' => 'hw-room-wash-rain-window.webp',
            'thriller' => 'hw-room-wash-rain-window.webp',
            'historical' => 'hw-room-wash-hearth-study.webp',
            'science-fiction' => 'hw-room-wash-night-desk.webp',
            'sci-fi' => 'hw-room-wash-night-desk.webp',
            'comedy' => 'hw-room-wash-cafe-corner.webp',
            'drama' => 'hw-room-wash-hearth-study.webp',
            'slice-of-life' => 'hw-room-wash-cafe-corner.webp',
        ];
        $file = $pref[$key] ?? '';
        if ($file === '') {
            $file = $catalog[abs(crc32($key !== '' ? $key : 'room')) % count($catalog)];
        }
        return hw_community_asset_url($file);
    }
}

if (!function_exists('hw_community_reaction_catalog')) {
    /** @return list<string> */
    function hw_community_reaction_catalog() {
        return ['🔥', '❤️', '😂', '😮', '💡', '👏'];
    }
}

if (!function_exists('hw_community_topic_tag_catalog')) {
    /**
     * Allowed topic tags (slug => label).
     *
     * @return array<string,string>
     */
    function hw_community_topic_tag_catalog() {
        return [
            'discussion' => __('General', 'default'),
            'theory' => __('Theory', 'default'),
            'feedback' => __('Feedback', 'default'),
            'favorite' => __('Favorites', 'default'),
            'spoiler' => __('Spoilers', 'default'),
            'help' => __('Help', 'default'),
        ];
    }
}

if (!function_exists('hw_community_sanitize_topic_tag')) {
    function hw_community_sanitize_topic_tag($tag) {
        $tag = sanitize_key((string) $tag);
        $catalog = hw_community_topic_tag_catalog();
        return isset($catalog[$tag]) ? $tag : '';
    }
}

if (!function_exists('hw_community_install')) {
    function hw_community_install() {
        if (get_option('hw_community_db_v') === HW_COMMUNITY_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $topics = hw_community_table('hw_community_topics');
        $replies = hw_community_table('hw_community_replies');
        $votes = hw_community_table('hw_community_votes');
        $reactions = hw_community_table('hw_community_reactions');
        $reputation = hw_community_table('hw_community_reputation');
        $reports = hw_community_table('hw_community_reports');
        $members = hw_community_table('hw_community_members');
        dbDelta("CREATE TABLE {$topics} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scope_type VARCHAR(32) NOT NULL,
            scope_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            title VARCHAR(191) NOT NULL,
            body LONGTEXT NOT NULL,
            author_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            reply_count INT UNSIGNED NOT NULL DEFAULT 0,
            up_count INT UNSIGNED NOT NULL DEFAULT 0,
            down_count INT UNSIGNED NOT NULL DEFAULT 0,
            score INT NOT NULL DEFAULT 0,
            status VARCHAR(16) NOT NULL DEFAULT 'visible',
            tag VARCHAR(32) NOT NULL DEFAULT '',
            last_activity_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_scope_activity (scope_type, scope_id, last_activity_at),
            KEY idx_scope_score (scope_type, scope_id, score),
            KEY idx_scope_status (scope_type, scope_id, status),
            KEY idx_scope_tag (scope_type, scope_id, tag),
            KEY idx_author (author_user_id)
        ) {$charset};");
        dbDelta("CREATE TABLE {$replies} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            topic_id BIGINT UNSIGNED NOT NULL,
            parent_reply_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            body LONGTEXT NOT NULL,
            author_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            up_count INT UNSIGNED NOT NULL DEFAULT 0,
            down_count INT UNSIGNED NOT NULL DEFAULT 0,
            score INT NOT NULL DEFAULT 0,
            status VARCHAR(16) NOT NULL DEFAULT 'visible',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_topic_created (topic_id, created_at),
            KEY idx_topic_parent (topic_id, parent_reply_id),
            KEY idx_topic_score (topic_id, score),
            KEY idx_topic_status (topic_id, status),
            KEY idx_author (author_user_id)
        ) {$charset};");
        dbDelta("CREATE TABLE {$votes} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            target_type VARCHAR(16) NOT NULL,
            target_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            vote TINYINT NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_vote (target_type, target_id, user_id),
            KEY idx_target (target_type, target_id),
            KEY idx_user (user_id)
        ) {$charset};");
        dbDelta("CREATE TABLE {$reactions} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            target_type VARCHAR(16) NOT NULL,
            target_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            emoji VARCHAR(16) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_reaction (target_type, target_id, user_id, emoji),
            KEY idx_target (target_type, target_id),
            KEY idx_user (user_id)
        ) {$charset};");
        dbDelta("CREATE TABLE {$reputation} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            scope_type VARCHAR(32) NOT NULL,
            scope_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            score INT UNSIGNED NOT NULL DEFAULT 0,
            topics_count INT UNSIGNED NOT NULL DEFAULT 0,
            replies_count INT UNSIGNED NOT NULL DEFAULT 0,
            upvotes_received INT UNSIGNED NOT NULL DEFAULT 0,
            reactions_received INT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_scope (user_id, scope_type, scope_id),
            KEY idx_scope_score (scope_type, scope_id, score),
            KEY idx_user_score (user_id, score)
        ) {$charset};");
        dbDelta("CREATE TABLE {$reports} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            target_type VARCHAR(16) NOT NULL,
            target_id BIGINT UNSIGNED NOT NULL,
            reporter_user_id BIGINT UNSIGNED NOT NULL,
            reason VARCHAR(191) NOT NULL DEFAULT '',
            status VARCHAR(16) NOT NULL DEFAULT 'open',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_target (target_type, target_id),
            KEY idx_status (status, created_at),
            KEY idx_reporter (reporter_user_id)
        ) {$charset};");
        dbDelta("CREATE TABLE {$members} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scope_type VARCHAR(32) NOT NULL,
            scope_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            user_id BIGINT UNSIGNED NOT NULL,
            joined_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_member (scope_type, scope_id, user_id),
            KEY idx_scope (scope_type, scope_id),
            KEY idx_user (user_id)
        ) {$charset};");
        update_option('hw_community_db_v', HW_COMMUNITY_DB_VERSION, false);
    }
}
add_action('init', 'hw_community_install', 15);

if (!function_exists('hw_community_members_backfill')) {
    /** Seed membership from prior posters once after members table lands. */
    function hw_community_members_backfill() {
        if (get_option('hw_community_members_backfill_1_5')) {
            return;
        }
        global $wpdb;
        $members = hw_community_table('hw_community_members');
        $topics = hw_community_table('hw_community_topics');
        $replies = hw_community_table('hw_community_replies');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $members)) !== $members) {
            return;
        }
        $now = current_time('mysql');
        // Topic authors.
        $topic_rows = $wpdb->get_results(
            "SELECT scope_type, scope_id, author_user_id AS user_id
             FROM {$topics}
             WHERE author_user_id > 0 AND scope_type IN ('story','genre')
             GROUP BY scope_type, scope_id, author_user_id",
            ARRAY_A
        ) ?: [];
        // Reply authors.
        $reply_rows = $wpdb->get_results(
            "SELECT t.scope_type, t.scope_id, r.author_user_id AS user_id
             FROM {$replies} r
             INNER JOIN {$topics} t ON t.id = r.topic_id
             WHERE r.author_user_id > 0 AND t.scope_type IN ('story','genre')
             GROUP BY t.scope_type, t.scope_id, r.author_user_id",
            ARRAY_A
        ) ?: [];
        foreach (array_merge($topic_rows, $reply_rows) as $row) {
            $stype = sanitize_key((string) ($row['scope_type'] ?? ''));
            $sid = (int) ($row['scope_id'] ?? 0);
            $uid = (int) ($row['user_id'] ?? 0);
            if ($sid <= 0 || $uid <= 0 || !in_array($stype, ['story', 'genre'], true)) {
                continue;
            }
            $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$members} (scope_type, scope_id, user_id, joined_at) VALUES (%s,%d,%d,%s)",
                $stype,
                $sid,
                $uid,
                $now
            ));
        }
        update_option('hw_community_members_backfill_1_5', 1, false);
    }
}
add_action('init', 'hw_community_members_backfill', 26);

if (!function_exists('hw_community_backfill_reputation_rows')) {
    function hw_community_backfill_reputation_rows() {
        if (get_option('hw_community_rep_backfill_1_3')) {
            return;
        }
        if (!function_exists('hw_community_recalc_user_reputation')) {
            return;
        }
        global $wpdb;
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) !== $topics_t) {
            return;
        }
        $uids = $wpdb->get_col(
            "SELECT DISTINCT uid FROM (
                SELECT author_user_id AS uid FROM {$topics_t} WHERE author_user_id > 0
                UNION
                SELECT author_user_id AS uid FROM {$replies_t} WHERE author_user_id > 0
            ) u"
        ) ?: [];
        foreach ($uids as $uid) {
            hw_community_recalc_user_reputation((int) $uid);
        }
        update_option('hw_community_rep_backfill_1_3', 1, false);
    }
}
add_action('init', 'hw_community_backfill_reputation_rows', 25);

if (!function_exists('hw_community_enqueue_assets')) {
    function hw_community_enqueue_assets() {
        $load = false;
        if (is_singular('story')) {
            $load = true;
        } elseif (is_singular('page')) {
            $post = get_queried_object();
            if ($post instanceof WP_Post && (
                in_array($post->post_name, ['communities', 'profile', 'suggestions'], true)
                || has_shortcode((string) $post->post_content, 'hearthwrite_communities')
                || has_shortcode((string) $post->post_content, 'hearthwrite_story_community')
                || has_shortcode((string) $post->post_content, 'hearthwrite_suggestions')
                || has_shortcode((string) $post->post_content, 'hearthwrite_profile')
            )) {
                $load = true;
            }
        }
        if (!$load) {
            return;
        }
        $css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteCommunity.css';
        if (!is_readable($css)) {
            return;
        }
        $deps = [];
        if (wp_style_is('kchw-hw-story-page', 'registered') || wp_style_is('kchw-hw-story-page', 'enqueued')) {
            $deps[] = 'kchw-hw-story-page';
        }
        wp_enqueue_style(
            'hw-community',
            trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteCommunity.css',
            $deps,
            (string) filemtime($css)
        );

        $is_hub = false;
        if (is_singular('page')) {
            $post = get_queried_object();
            if ($post instanceof WP_Post && (
                $post->post_name === 'communities'
                || has_shortcode((string) $post->post_content, 'hearthwrite_communities')
            )) {
                $space = isset($_GET['hw_space']) ? sanitize_key((string) $_GET['hw_space']) : '';
                $is_hub = ($space === '');
            }
        }
        if ($is_hub) {
            $js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteCommunitiesExplore.js';
            if (is_readable($js)) {
                wp_enqueue_script(
                    'hw-communities-explore',
                    trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteCommunitiesExplore.js',
                    [],
                    (string) filemtime($js),
                    true
                );
                wp_localize_script('hw-communities-explore', 'hwCommunitiesExplore', [
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('hw_story_nonce'),
                    'loginUrl' => wp_login_url(home_url('/communities/')),
                    'i18n' => [
                        'join' => __('Enter room', 'default'),
                        'joined' => __('Joined', 'default'),
                        'login' => __('Log in to join', 'default'),
                    ],
                    'seo' => function_exists('hw_seo_client_payload')
                        ? array_merge(hw_seo_client_payload([]), [
                            'hubTitle' => __('Communities', 'default'),
                            /* translators: %s: genre name */
                            'genreTitle' => __('%s Communities', 'default'),
                        ])
                        : [],
                ]);
            }
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_community_enqueue_assets', 40);

if (!function_exists('hw_community_user_rep_total')) {
    /** Profile-level total reputation (all communities). */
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
     * @param string $scope_type Empty = total (profile). Pass story|genre for community-local score.
     */
    function hw_community_user_rep($user_id, $scope_type = '', $scope_id = 0) {
        $user_id = (int) $user_id;
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($user_id <= 0) {
            return 0;
        }
        if ($scope_type === '' || $scope_id <= 0) {
            return hw_community_user_rep_total($user_id);
        }
        global $wpdb;
        $t = hw_community_table('hw_community_reputation');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return 0;
        }
        return max(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT score FROM {$t} WHERE user_id=%d AND scope_type=%s AND scope_id=%d",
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
            "SELECT scope_type, scope_id, score FROM {$t} WHERE user_id=%d AND score>0 ORDER BY score DESC LIMIT %d",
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
                'SELECT scope_type, scope_id FROM ' . hw_community_table('hw_community_topics') . ' WHERE id=%d',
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
                 FROM ' . hw_community_table('hw_community_replies') . ' r
                 INNER JOIN ' . hw_community_table('hw_community_topics') . ' t ON t.id = r.topic_id
                 WHERE r.id=%d',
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
        return null;
    }
}

if (!function_exists('hw_community_score_from_parts')) {
    function hw_community_score_from_parts($topics, $replies, $up_received, $react_received) {
        $rep = ((int) $topics * 8) + ((int) $replies * 3) + ((int) $up_received * 2) + (int) $react_received;
        return max(0, min(5000, $rep));
    }
}

if (!function_exists('hw_community_trust_policy_enabled')) {
    function hw_community_trust_policy_enabled() {
        return (bool) apply_filters('hw_community_trust_policy_enabled', true);
    }
}

if (!function_exists('hw_community_trust_eligible_upvotes_received')) {
    /**
     * Upvotes on a user's community content excluding self-votes (Commons Trust quality policy).
     */
    function hw_community_trust_eligible_upvotes_received($user_id, $scope_type, $scope_id) {
        $user_id = (int) $user_id;
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($user_id <= 0 || !in_array($scope_type, ['story', 'genre'], true) || $scope_id <= 0) {
            return 0;
        }
        global $wpdb;
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        $votes_t = hw_community_table('hw_community_votes');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $votes_t)) !== $votes_t) {
            return 0;
        }
        $exclude_self = hw_community_trust_policy_enabled() ? 'AND v.user_id <> %d' : '';
        $sql = "SELECT COUNT(*) FROM {$votes_t} v
            INNER JOIN (
                SELECT 'topic' AS target_type, id AS target_id, author_user_id
                  FROM {$topics_t}
                 WHERE scope_type = %s AND scope_id = %d AND status <> 'hidden'
                UNION ALL
                SELECT 'reply', r.id, r.author_user_id
                  FROM {$replies_t} r
                  INNER JOIN {$topics_t} t ON t.id = r.topic_id
                 WHERE t.scope_type = %s AND t.scope_id = %d
                   AND r.status <> 'hidden' AND t.status <> 'hidden'
            ) c ON c.target_type = v.target_type AND c.target_id = v.target_id
            WHERE c.author_user_id = %d AND v.vote = 1 {$exclude_self}";
        $args = [$scope_type, $scope_id, $scope_type, $scope_id, $user_id];
        if (hw_community_trust_policy_enabled()) {
            $args[] = $user_id;
        }
        return (int) $wpdb->get_var($wpdb->prepare($sql, ...$args));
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
        if (!in_array($scope_type, ['story', 'genre'], true) || $scope_id <= 0) {
            return 0;
        }
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $votes_t)) !== $votes_t) {
            return 0;
        }
        $content_sql = "
            SELECT 'topic' AS target_type, id AS target_id, author_user_id
              FROM {$topics_t}
             WHERE scope_type = %s AND scope_id = %d AND status <> 'hidden'
            UNION ALL
            SELECT 'reply', r.id, r.author_user_id
              FROM {$replies_t} r
              INNER JOIN {$topics_t} t ON t.id = r.topic_id
             WHERE t.scope_type = %s AND t.scope_id = %d
               AND r.status <> 'hidden' AND t.status <> 'hidden'
        ";
        $sql = "SELECT COUNT(DISTINCT v_in.user_id) FROM {$votes_t} v_in
            INNER JOIN ({$content_sql}) mine
              ON mine.target_type = v_in.target_type AND mine.target_id = v_in.target_id
            INNER JOIN ({$content_sql}) theirs
              ON theirs.author_user_id = v_in.user_id
            INNER JOIN {$votes_t} v_out
              ON v_out.target_type = theirs.target_type AND v_out.target_id = theirs.target_id
             AND v_out.user_id = %d AND v_out.vote = 1
            WHERE mine.author_user_id = %d AND v_in.vote = 1 AND v_in.user_id <> %d";
        return (int) $wpdb->get_var($wpdb->prepare(
            $sql,
            $scope_type,
            $scope_id,
            $scope_type,
            $scope_id,
            $scope_type,
            $scope_id,
            $scope_type,
            $scope_id,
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
        if ($user_id <= 0 || !in_array($scope_type, ['story', 'genre'], true) || $scope_id <= 0) {
            return 0;
        }
        global $wpdb;
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        $react_t = hw_community_table('hw_community_reactions');
        $rep_t = hw_community_table('hw_community_reputation');

        $topics = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$topics_t} WHERE author_user_id=%d AND scope_type=%s AND scope_id=%d AND status<>'hidden'",
            $user_id,
            $scope_type,
            $scope_id
        ));
        $replies = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$replies_t} r
             INNER JOIN {$topics_t} t ON t.id = r.topic_id
             WHERE r.author_user_id=%d AND t.scope_type=%s AND t.scope_id=%d
               AND r.status<>'hidden' AND t.status<>'hidden'",
            $user_id,
            $scope_type,
            $scope_id
        ));
        $up_received = hw_community_trust_policy_enabled()
            ? hw_community_trust_adjust_upvotes(
                $user_id,
                $scope_type,
                $scope_id,
                hw_community_trust_eligible_upvotes_received($user_id, $scope_type, $scope_id)
            )
            : (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(up_count),0) FROM (
                    SELECT up_count FROM {$topics_t}
                      WHERE author_user_id=%d AND scope_type=%s AND scope_id=%d AND status<>'hidden'
                    UNION ALL
                    SELECT r.up_count FROM {$replies_t} r
                      INNER JOIN {$topics_t} t ON t.id = r.topic_id
                      WHERE r.author_user_id=%d AND t.scope_type=%s AND t.scope_id=%d
                        AND r.status<>'hidden' AND t.status<>'hidden'
                ) x",
                $user_id,
                $scope_type,
                $scope_id,
                $user_id,
                $scope_type,
                $scope_id
            ));
        $react_received = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$react_t} rx
             LEFT JOIN {$topics_t} t ON rx.target_type='topic' AND rx.target_id=t.id
             LEFT JOIN {$replies_t} p ON rx.target_type='reply' AND rx.target_id=p.id
             LEFT JOIN {$topics_t} tp ON p.topic_id = tp.id
             WHERE rx.user_id<>%d
               AND (
                 (t.author_user_id=%d AND t.scope_type=%s AND t.scope_id=%d AND t.status<>'hidden')
                 OR (p.author_user_id=%d AND tp.scope_type=%s AND tp.scope_id=%d AND p.status<>'hidden' AND tp.status<>'hidden')
               )",
            $user_id,
            $user_id,
            $scope_type,
            $scope_id,
            $user_id,
            $scope_type,
            $scope_id
        ));

        $score = hw_community_score_from_parts($topics, $replies, $up_received, $react_received);
        $now = current_time('mysql');
        $existing = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$rep_t} WHERE user_id=%d AND scope_type=%s AND scope_id=%d",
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
            'upvotes_received' => $up_received,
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

if (!function_exists('hw_community_refresh_total_reputation')) {
    /** Sum per-community rows into profile total meta (feeds review trust). */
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
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT COALESCE(SUM(score),0) AS score,
                        COALESCE(SUM(topics_count),0) AS topics_count,
                        COALESCE(SUM(replies_count),0) AS replies_count,
                        COALESCE(SUM(upvotes_received),0) AS upvotes_received,
                        COALESCE(SUM(reactions_received),0) AS reactions_received
                 FROM {$rep_t} WHERE user_id=%d",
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
        if ($scope_type !== '' && $scope_id > 0) {
            return hw_community_recalc_scope_reputation($user_id, $scope_type, $scope_id);
        }
        global $wpdb;
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        $scopes = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT scope_type, scope_id FROM (
                SELECT scope_type, scope_id FROM {$topics_t} WHERE author_user_id=%d
                UNION
                SELECT t.scope_type, t.scope_id FROM {$replies_t} r
                  INNER JOIN {$topics_t} t ON t.id = r.topic_id
                  WHERE r.author_user_id=%d
            ) s",
            $user_id,
            $user_id
        ), ARRAY_A);
        foreach ($scopes ?: [] as $scope) {
            hw_community_recalc_scope_reputation($user_id, (string) $scope['scope_type'], (int) $scope['scope_id']);
        }
        return hw_community_refresh_total_reputation($user_id);
    }
}

if (!function_exists('hw_community_can_moderate')) {
    function hw_community_can_moderate($scope_type, $scope_id, $user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return false;
        }
        if (user_can($user_id, 'manage_options')) {
            return true;
        }
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($scope_type === 'story' && $scope_id > 0) {
            return (int) get_post_field('post_author', $scope_id) === $user_id;
        }
        return false;
    }
}

if (!function_exists('hw_community_target_table')) {
    function hw_community_target_table($target_type) {
        $target_type = sanitize_key((string) $target_type);
        if ($target_type === 'topic') {
            return hw_community_table('hw_community_topics');
        }
        if ($target_type === 'reply') {
            return hw_community_table('hw_community_replies');
        }
        return '';
    }
}

if (!function_exists('hw_community_recount_votes')) {
    function hw_community_recount_votes($target_type, $target_id) {
        global $wpdb;
        $target_type = sanitize_key((string) $target_type);
        $target_id = (int) $target_id;
        $table = hw_community_target_table($target_type);
        if ($table === '' || $target_id <= 0) {
            return;
        }
        $votes_t = hw_community_table('hw_community_votes');
        $up = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$votes_t} WHERE target_type=%s AND target_id=%d AND vote=1",
            $target_type,
            $target_id
        ));
        $down = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$votes_t} WHERE target_type=%s AND target_id=%d AND vote=-1",
            $target_type,
            $target_id
        ));
        $wpdb->update(
            $table,
            ['up_count' => $up, 'down_count' => $down, 'score' => $up - $down],
            ['id' => $target_id],
            ['%d', '%d', '%d'],
            ['%d']
        );
        $author = (int) $wpdb->get_var($wpdb->prepare("SELECT author_user_id FROM {$table} WHERE id=%d", $target_id));
        if ($author > 0) {
            $scope = hw_community_scope_for_target($target_type, $target_id);
            if ($scope) {
                hw_community_recalc_user_reputation($author, $scope['scope_type'], $scope['scope_id']);
            } else {
                hw_community_recalc_user_reputation($author);
            }
        }
    }
}

if (!function_exists('hw_community_reactions_for')) {
    function hw_community_reactions_for($target_type, $target_id, $viewer_id = 0) {
        global $wpdb;
        $target_type = sanitize_key((string) $target_type);
        $target_id = (int) $target_id;
        $viewer_id = (int) $viewer_id;
        $t = hw_community_table('hw_community_reactions');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT emoji, COUNT(*) AS c FROM {$t} WHERE target_type=%s AND target_id=%d GROUP BY emoji",
            $target_type,
            $target_id
        ), ARRAY_A) ?: [];
        $mine = [];
        if ($viewer_id > 0) {
            $mine = $wpdb->get_col($wpdb->prepare(
                "SELECT emoji FROM {$t} WHERE target_type=%s AND target_id=%d AND user_id=%d",
                $target_type,
                $target_id,
                $viewer_id
            )) ?: [];
        }
        $out = [];
        foreach ($rows as $row) {
            $emoji = (string) $row['emoji'];
            $out[] = [
                'emoji' => $emoji,
                'count' => (int) $row['c'],
                'mine' => in_array($emoji, $mine, true),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_community_viewer_vote')) {
    function hw_community_viewer_vote($target_type, $target_id, $user_id) {
        global $wpdb;
        if ((int) $user_id <= 0) {
            return 0;
        }
        $v = $wpdb->get_var($wpdb->prepare(
            'SELECT vote FROM ' . hw_community_table('hw_community_votes') . ' WHERE target_type=%s AND target_id=%d AND user_id=%d',
            sanitize_key((string) $target_type),
            (int) $target_id,
            (int) $user_id
        ));
        return (int) $v;
    }
}

if (!function_exists('hw_community_render_vote_rail')) {
    function hw_community_render_vote_rail($target_type, $target_id, array $row, $viewer_id) {
        $score = (int) ($row['score'] ?? ((int) ($row['up_count'] ?? 0) - (int) ($row['down_count'] ?? 0)));
        $mine = hw_community_viewer_vote($target_type, $target_id, $viewer_id);
        ob_start();
        ?>
        <div class="hw-community-votes" data-hw-community-votes data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>">
            <button type="button" class="hw-community-votes__btn<?php echo $mine === 1 ? ' is-active' : ''; ?>" data-vote="1" aria-label="<?php echo esc_attr__('Upvote', 'default'); ?>">▲</button>
            <span class="hw-community-votes__score" data-hw-community-score><?php echo esc_html((string) $score); ?></span>
            <button type="button" class="hw-community-votes__btn<?php echo $mine === -1 ? ' is-active' : ''; ?>" data-vote="-1" aria-label="<?php echo esc_attr__('Downvote', 'default'); ?>">▼</button>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_render_reactions')) {
    function hw_community_render_reactions($target_type, $target_id, $viewer_id) {
        $counts = hw_community_reactions_for($target_type, $target_id, $viewer_id);
        $by = [];
        foreach ($counts as $c) {
            $by[$c['emoji']] = $c;
        }
        ob_start();
        ?>
        <div class="hw-community-react" data-hw-community-react data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>">
            <?php foreach (hw_community_reaction_catalog() as $emoji) :
                $c = $by[$emoji] ?? ['count' => 0, 'mine' => false];
                ?>
                <button type="button" class="hw-community-react__btn<?php echo !empty($c['mine']) ? ' is-active' : ''; ?>" data-emoji="<?php echo esc_attr($emoji); ?>">
                    <span><?php echo esc_html($emoji); ?></span>
                    <?php if ((int) $c['count'] > 0) : ?><em><?php echo esc_html((string) (int) $c['count']); ?></em><?php endif; ?>
                </button>
            <?php endforeach; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_render_mod_actions')) {
    function hw_community_render_mod_actions($target_type, $target_id, $scope_type, $scope_id, $viewer_id, $author_id, $status = 'visible') {
        $target_type = sanitize_key((string) $target_type);
        $target_id = (int) $target_id;
        $viewer_id = (int) $viewer_id;
        $status = sanitize_key((string) $status) ?: 'visible';
        if ($viewer_id <= 0 || $target_id <= 0) {
            return '';
        }
        $can_mod = hw_community_can_moderate($scope_type, $scope_id, $viewer_id);
        ob_start();
        ?>
        <div class="hw-community__mod-row">
            <?php if ($author_id !== $viewer_id) : ?>
                <button type="button" class="hw-community__report" data-hw-community-report data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>">
                    <?php echo esc_html__('Report', 'default'); ?>
                </button>
            <?php endif; ?>
            <?php if ($can_mod) : ?>
                <button type="button" class="hw-community__mod" data-hw-community-mod data-target-type="<?php echo esc_attr($target_type); ?>" data-target-id="<?php echo esc_attr((string) $target_id); ?>" data-status="<?php echo esc_attr($status === 'hidden' ? 'visible' : 'hidden'); ?>">
                    <?php echo esc_html($status === 'hidden' ? __('Unhide', 'default') : __('Hide', 'default')); ?>
                </button>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_scope_label')) {
    function hw_community_scope_label($scope_type, $scope_id) {
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($scope_type === 'story' && $scope_id > 0) {
            $t = get_the_title($scope_id);
            return $t !== '' ? $t : __('Story community', 'default');
        }
        if ($scope_type === 'genre' && $scope_id > 0) {
            $term = get_term($scope_id);
            if ($term && !is_wp_error($term)) {
                return (string) $term->name;
            }
        }
        if ($scope_type === 'platform') {
            return __('Platform suggestions', 'default');
        }
        return __('Community', 'default');
    }
}

if (!function_exists('hw_community_space_url')) {
    function hw_community_space_url($scope_type, $scope_id) {
        $base = home_url('/communities/');
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($scope_type === 'story' && $scope_id > 0) {
            return add_query_arg(['hw_space' => 'story', 'hw_space_id' => $scope_id], $base);
        }
        if ($scope_type === 'genre' && $scope_id > 0) {
            return add_query_arg(['hw_space' => 'genre', 'hw_space_id' => $scope_id], $base);
        }
        if ($scope_type === 'platform' && function_exists('hw_suggestions_home_url')) {
            return hw_suggestions_home_url();
        }
        return $base;
    }
}

if (!function_exists('hw_community_is_member')) {
    function hw_community_is_member($scope_type, $scope_id, $user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($user_id <= 0 || $scope_id <= 0 || !in_array($scope_type, ['story', 'genre'], true)) {
            return false;
        }
        global $wpdb;
        $t = hw_community_table('hw_community_members');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return false;
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$t} WHERE scope_type=%s AND scope_id=%d AND user_id=%d LIMIT 1",
            $scope_type,
            $scope_id,
            $user_id
        )) > 0;
    }
}

if (!function_exists('hw_community_member_count')) {
    function hw_community_member_count($scope_type, $scope_id) {
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($scope_id <= 0 || !in_array($scope_type, ['story', 'genre'], true)) {
            return 0;
        }
        global $wpdb;
        $t = hw_community_table('hw_community_members');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return 0;
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$t} WHERE scope_type=%s AND scope_id=%d",
            $scope_type,
            $scope_id
        ));
    }
}

if (!function_exists('hw_community_join')) {
    /**
     * @return array{joined:bool,members:int}|WP_Error
     */
    function hw_community_join($scope_type, $scope_id, $user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($user_id <= 0) {
            return new WP_Error('login', __('Log in to join a community.', 'default'));
        }
        if ($scope_id <= 0 || !in_array($scope_type, ['story', 'genre'], true)) {
            return new WP_Error('invalid', __('Invalid community.', 'default'));
        }
        if ($scope_type === 'story') {
            $post = get_post($scope_id);
            if (!$post || $post->post_type !== 'story' || $post->post_status !== 'publish') {
                return new WP_Error('invalid', __('Story community not found.', 'default'));
            }
        } elseif ($scope_type === 'genre') {
            $term = get_term($scope_id);
            if (!$term || is_wp_error($term)) {
                return new WP_Error('invalid', __('Genre community not found.', 'default'));
            }
        }
        global $wpdb;
        $t = hw_community_table('hw_community_members');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return new WP_Error('db', __('Membership is unavailable.', 'default'));
        }
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$t} (scope_type, scope_id, user_id, joined_at) VALUES (%s,%d,%d,%s)",
            $scope_type,
            $scope_id,
            $user_id,
            current_time('mysql')
        ));
        return [
            'joined' => true,
            'members' => hw_community_member_count($scope_type, $scope_id),
        ];
    }
}

if (!function_exists('hw_community_leave')) {
    /**
     * @return array{joined:bool,members:int}|WP_Error
     */
    function hw_community_leave($scope_type, $scope_id, $user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($user_id <= 0) {
            return new WP_Error('login', __('Log in to leave a community.', 'default'));
        }
        if ($scope_id <= 0 || !in_array($scope_type, ['story', 'genre'], true)) {
            return new WP_Error('invalid', __('Invalid community.', 'default'));
        }
        global $wpdb;
        $t = hw_community_table('hw_community_members');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return new WP_Error('db', __('Membership is unavailable.', 'default'));
        }
        $wpdb->delete($t, [
            'scope_type' => $scope_type,
            'scope_id' => $scope_id,
            'user_id' => $user_id,
        ], ['%s', '%d', '%d']);
        return [
            'joined' => false,
            'members' => hw_community_member_count($scope_type, $scope_id),
        ];
    }
}

if (!function_exists('hw_community_list_members')) {
    /**
     * Members of a community scope (newest join first).
     *
     * @return list<array{user_id:int,display_name:string,avatar:string,profile_url:string,joined_at:string,rep:int}>
     */
    function hw_community_list_members($scope_type, $scope_id, $limit = 12, $offset = 0) {
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $limit = max(1, min(50, (int) $limit));
        $offset = max(0, (int) $offset);
        if ($scope_id <= 0 || !in_array($scope_type, ['story', 'genre'], true)) {
            return [];
        }
        global $wpdb;
        $t = hw_community_table('hw_community_members');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, joined_at
             FROM {$t}
             WHERE scope_type=%s AND scope_id=%d
             ORDER BY joined_at DESC, id DESC
             LIMIT %d OFFSET %d",
            $scope_type,
            $scope_id,
            $limit,
            $offset
        ), ARRAY_A);
        if (!$rows) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $user = get_userdata($uid);
            if (!$user) {
                continue;
            }
            $out[] = [
                'user_id' => $uid,
                'display_name' => (string) $user->display_name,
                'avatar' => (string) get_avatar_url($uid, ['size' => 64]),
                'profile_url' => function_exists('hw_profile_url_for_user')
                    ? hw_profile_url_for_user($uid)
                    : get_author_posts_url($uid),
                'joined_at' => (string) ($row['joined_at'] ?? ''),
                'rep' => function_exists('hw_community_user_rep')
                    ? (int) hw_community_user_rep($uid, $scope_type, $scope_id)
                    : 0,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_community_rules')) {
    /**
     * Commons guidelines for a room (filterable for custom rules later).
     *
     * @return list<string>
     */
    function hw_community_rules($scope_type = '', $scope_id = 0) {
        $rules = [
            __('Be kind — critique the work, not the person.', 'default'),
            __('Mark spoilers clearly in the title or first line.', 'default'),
            __('Stay on-topic for this room’s stories and craft.', 'default'),
            __('No harassment, hate speech, or illegal content.', 'default'),
            __('Report problems — don’t pile on.', 'default'),
        ];
        /**
         * Filter community room rules shown in the side rail.
         *
         * @param list<string> $rules
         * @param string       $scope_type story|genre
         * @param int          $scope_id
         */
        $filtered = apply_filters('hw_community_rules', $rules, sanitize_key((string) $scope_type), (int) $scope_id);
        if (!is_array($filtered)) {
            return $rules;
        }
        $out = [];
        foreach ($filtered as $rule) {
            $rule = trim(wp_strip_all_tags((string) $rule));
            if ($rule !== '') {
                $out[] = $rule;
            }
        }
        return $out ?: $rules;
    }
}

if (!function_exists('hw_community_render_member_li')) {
    /** @param array{user_id:int,display_name:string,avatar:string,profile_url:string,joined_at?:string,rep?:int} $member */
    function hw_community_render_member_li(array $member) {
        $name = (string) ($member['display_name'] ?? __('Reader', 'default'));
        $url = (string) ($member['profile_url'] ?? '');
        $avatar = (string) ($member['avatar'] ?? '');
        $rep = isset($member['rep']) ? (int) $member['rep'] : 0;
        ob_start();
        ?>
        <li class="hw-community__member">
            <?php if ($url !== '') : ?>
                <a class="hw-community__member-link" href="<?php echo esc_url($url); ?>">
            <?php else : ?>
                <span class="hw-community__member-link">
            <?php endif; ?>
                <?php if ($avatar !== '') : ?>
                    <img class="hw-community__member-avatar" src="<?php echo esc_url($avatar); ?>" alt="" width="32" height="32" loading="lazy" decoding="async" />
                <?php else : ?>
                    <span class="hw-community__member-avatar hw-community__member-avatar--fallback" aria-hidden="true"><?php echo esc_html(strtoupper(substr($name, 0, 1))); ?></span>
                <?php endif; ?>
                <span class="hw-community__member-meta">
                    <strong class="hw-community__member-name"><?php echo esc_html($name); ?></strong>
                    <?php if ($rep > 0) : ?>
                        <em class="hw-community__member-rep"><?php echo esc_html(sprintf(__('Rep %d', 'default'), $rep)); ?></em>
                    <?php endif; ?>
                </span>
            <?php echo $url !== '' ? '</a>' : '</span>'; ?>
        </li>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_render_side_rail')) {
    /**
     * Right rail: capped members + rules (full space pages only).
     *
     * @param array{preview_cap?:int} $opts
     */
    function hw_community_render_side_rail($scope_type, $scope_id, array $opts = []) {
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $preview_cap = isset($opts['preview_cap']) ? max(4, min(24, (int) $opts['preview_cap'])) : 12;
        $total = hw_community_member_count($scope_type, $scope_id);
        $members = hw_community_list_members($scope_type, $scope_id, $preview_cap, 0);
        $rules = hw_community_rules($scope_type, $scope_id);
        $show_all = $total > count($members);
        ob_start();
        ?>
        <aside class="hw-community__rail" aria-label="<?php echo esc_attr__('Community members and rules', 'default'); ?>">
            <section class="hw-community__rail-card hw-community__members" aria-labelledby="hw-community-members-title">
                <header class="hw-community__rail-head">
                    <h3 id="hw-community-members-title" class="hw-community__rail-title"><?php echo esc_html__('Members', 'default'); ?></h3>
                    <span class="hw-community__rail-count" data-hw-community-member-count><?php echo esc_html(number_format_i18n($total)); ?></span>
                </header>
                <?php if (!$members) : ?>
                    <p class="hw-community__rail-empty"><?php echo esc_html__('No members yet — join to light this hearth.', 'default'); ?></p>
                <?php else : ?>
                    <ul class="hw-community__member-list" data-hw-community-member-preview>
                        <?php foreach ($members as $member) {
                            echo hw_community_render_member_li($member); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        } ?>
                    </ul>
                <?php endif; ?>
                <?php if ($show_all) : ?>
                    <button
                        type="button"
                        class="hw-community__members-all"
                        data-hw-community-members-open
                        aria-haspopup="dialog"
                        aria-controls="hw-community-members-dialog"
                    >
                        <?php echo esc_html(sprintf(
                            /* translators: %s: total member count */
                            __('View all members (%s)', 'default'),
                            number_format_i18n($total)
                        )); ?>
                    </button>
                <?php endif; ?>
            </section>

            <section class="hw-community__rail-card hw-community__rules" aria-labelledby="hw-community-rules-title">
                <header class="hw-community__rail-head">
                    <h3 id="hw-community-rules-title" class="hw-community__rail-title"><?php echo esc_html__('Room rules', 'default'); ?></h3>
                </header>
                <ol class="hw-community__rules-list">
                    <?php foreach ($rules as $rule) : ?>
                        <li><?php echo esc_html($rule); ?></li>
                    <?php endforeach; ?>
                </ol>
            </section>
        </aside>

        <div
            class="hw-community__members-modal"
            id="hw-community-members-dialog"
            data-hw-community-members-modal
            hidden
            aria-hidden="true"
        >
            <div class="hw-community__members-modal__backdrop" data-hw-community-members-close tabindex="-1"></div>
            <div
                class="hw-community__members-modal__panel"
                role="dialog"
                aria-modal="true"
                aria-labelledby="hw-community-members-dialog-title"
            >
                <header class="hw-community__members-modal__head">
                    <h3 id="hw-community-members-dialog-title"><?php echo esc_html__('All members', 'default'); ?></h3>
                    <button type="button" class="hw-community__members-modal__close" data-hw-community-members-close aria-label="<?php echo esc_attr__('Close', 'default'); ?>">×</button>
                </header>
                <div class="hw-community__members-modal__body">
                    <ul class="hw-community__member-list hw-community__member-list--full" data-hw-community-members-full></ul>
                    <p class="hw-community__rail-empty" data-hw-community-members-empty hidden><?php echo esc_html__('No members to show.', 'default'); ?></p>
                    <button type="button" class="hw-community__members-more" data-hw-community-members-more hidden>
                        <?php echo esc_html__('Load more', 'default'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_scope_rep_total')) {
    /** Sum of per-user reputation within a community scope. */
    function hw_community_scope_rep_total($scope_type, $scope_id) {
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        if ($scope_id <= 0 || !in_array($scope_type, ['story', 'genre'], true)) {
            return 0;
        }
        global $wpdb;
        $t = hw_community_table('hw_community_reputation');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return 0;
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(score),0) FROM {$t} WHERE scope_type=%s AND scope_id=%d",
            $scope_type,
            $scope_id
        ));
    }
}

if (!function_exists('hw_community_list_topics')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_community_list_topics($scope_type, $scope_id, $limit = 20, $tag = '') {
        global $wpdb;
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $limit = max(1, min(50, (int) $limit));
        $tag = hw_community_sanitize_topic_tag($tag);
        $t = hw_community_table('hw_community_topics');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $viewer = get_current_user_id();
        $can_mod = hw_community_can_moderate($scope_type, $scope_id, $viewer);
        if ($can_mod && $tag !== '') {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$t} WHERE scope_type=%s AND scope_id=%d AND tag=%s ORDER BY last_activity_at DESC LIMIT %d",
                $scope_type,
                $scope_id,
                $tag,
                $limit
            ), ARRAY_A);
        } elseif ($can_mod) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$t} WHERE scope_type=%s AND scope_id=%d ORDER BY last_activity_at DESC LIMIT %d",
                $scope_type,
                $scope_id,
                $limit
            ), ARRAY_A);
        } elseif ($tag !== '') {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$t}
                 WHERE scope_type=%s AND scope_id=%d AND tag=%s
                   AND (status='visible' OR status='' OR status IS NULL OR author_user_id=%d)
                 ORDER BY last_activity_at DESC LIMIT %d",
                $scope_type,
                $scope_id,
                $tag,
                $viewer,
                $limit
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$t}
                 WHERE scope_type=%s AND scope_id=%d
                   AND (status='visible' OR status='' OR status IS NULL OR author_user_id=%d)
                 ORDER BY last_activity_at DESC LIMIT %d",
                $scope_type,
                $scope_id,
                $viewer,
                $limit
            ), ARRAY_A);
        }
        $catalog = hw_community_topic_tag_catalog();
        $out = [];
        foreach ($rows ?: [] as $row) {
            $uid = (int) ($row['author_user_id'] ?? 0);
            $row_tag = hw_community_sanitize_topic_tag((string) ($row['tag'] ?? ''));
            $dedication = ['label' => '', 'tier' => '', 'value' => null];
            if ($scope_type === 'story' && $scope_id > 0 && $uid > 0 && function_exists('hw_chapter_discussion_reader_fan_profile')) {
                $rk = 'user_' . $uid;
                $dedication = hw_chapter_discussion_reader_fan_profile($scope_id, $uid, $rk);
            }
            $out[] = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'body' => (string) $row['body'],
                'reply_count' => (int) $row['reply_count'],
                'up_count' => (int) ($row['up_count'] ?? 0),
                'down_count' => (int) ($row['down_count'] ?? 0),
                'score' => (int) ($row['score'] ?? 0),
                'status' => (string) ($row['status'] ?? 'visible'),
                'tag' => $row_tag,
                'tag_label' => $row_tag !== '' ? (string) ($catalog[$row_tag] ?? $row_tag) : '',
                'author_user_id' => $uid,
                'author_rep' => hw_community_user_rep($uid, $scope_type, $scope_id),
                'dedication_label' => (string) ($dedication['label'] ?? ''),
                'dedication_tier' => (string) ($dedication['tier'] ?? ''),
                'dedication_value' => $dedication['value'] ?? null,
                'created_at' => (string) $row['created_at'],
                'last_activity_at' => (string) $row['last_activity_at'],
                'author_name' => $uid > 0 ? (string) get_the_author_meta('display_name', $uid) : __('Reader', 'default'),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_community_list_replies')) {
    function hw_community_list_replies($topic_id, $limit = 80) {
        global $wpdb;
        $topic_id = (int) $topic_id;
        $limit = max(1, min(200, (int) $limit));
        $t = hw_community_table('hw_community_replies');
        if ($topic_id <= 0 || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $topic = hw_community_get_topic($topic_id);
        $scope_type = $topic ? sanitize_key((string) $topic['scope_type']) : '';
        $scope_id = $topic ? (int) $topic['scope_id'] : 0;
        $viewer = get_current_user_id();
        $can_mod = $scope_type !== '' ? hw_community_can_moderate($scope_type, $scope_id, $viewer) : false;
        if ($can_mod) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$t} WHERE topic_id=%d ORDER BY created_at ASC LIMIT %d",
                $topic_id,
                $limit
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$t}
                 WHERE topic_id=%d
                   AND (status='visible' OR status='' OR status IS NULL OR author_user_id=%d)
                 ORDER BY created_at ASC LIMIT %d",
                $topic_id,
                $viewer,
                $limit
            ), ARRAY_A);
        }
        $flat = [];
        foreach ($rows ?: [] as $row) {
            $uid = (int) ($row['author_user_id'] ?? 0);
            $dedication = ['label' => '', 'tier' => '', 'value' => null];
            if ($scope_type === 'story' && $scope_id > 0 && $uid > 0 && function_exists('hw_chapter_discussion_reader_fan_profile')) {
                $rk = 'user_' . $uid;
                $dedication = hw_chapter_discussion_reader_fan_profile($scope_id, $uid, $rk);
            }
            $flat[] = [
                'id' => (int) $row['id'],
                'topic_id' => $topic_id,
                'parent_reply_id' => (int) ($row['parent_reply_id'] ?? 0),
                'body' => (string) $row['body'],
                'up_count' => (int) ($row['up_count'] ?? 0),
                'down_count' => (int) ($row['down_count'] ?? 0),
                'score' => (int) ($row['score'] ?? 0),
                'status' => (string) ($row['status'] ?? 'visible'),
                'author_user_id' => $uid,
                'author_rep' => hw_community_user_rep($uid, $scope_type, $scope_id),
                'dedication_label' => (string) ($dedication['label'] ?? ''),
                'dedication_tier' => (string) ($dedication['tier'] ?? ''),
                'dedication_value' => $dedication['value'] ?? null,
                'created_at' => (string) $row['created_at'],
                'author_name' => $uid > 0 ? (string) get_the_author_meta('display_name', $uid) : __('Reader', 'default'),
                'can_moderate' => $can_mod,
                'scope_type' => $scope_type,
                'scope_id' => $scope_id,
            ];
        }
        return $flat;
    }
}

if (!function_exists('hw_community_build_reply_tree')) {
    /**
     * @param list<array<string,mixed>> $flat
     * @return list<array<string,mixed>>
     */
    function hw_community_build_reply_tree(array $flat) {
        $by_parent = [];
        foreach ($flat as $row) {
            $pid = (int) ($row['parent_reply_id'] ?? 0);
            if (!isset($by_parent[$pid])) {
                $by_parent[$pid] = [];
            }
            $by_parent[$pid][] = $row;
        }
        $walk = static function ($parent_id, $depth) use (&$walk, $by_parent) {
            $out = [];
            foreach ($by_parent[$parent_id] ?? [] as $row) {
                $row['depth'] = $depth;
                $row['children'] = $walk((int) $row['id'], min(6, $depth + 1));
                $out[] = $row;
            }
            return $out;
        };
        return $walk(0, 0);
    }
}

if (!function_exists('hw_community_author_anchor')) {
    /**
     * Linked display name → profile (plain text when user id missing).
     *
     * @param int    $user_id
     * @param string $display_name Optional; resolved from user when empty.
     * @param string $class        Anchor class.
     */
    function hw_community_author_anchor($user_id, $display_name = '', $class = 'hw-community__author-link') {
        $user_id = (int) $user_id;
        $name = trim((string) $display_name);
        if ($name === '' && $user_id > 0) {
            $name = (string) get_the_author_meta('display_name', $user_id);
        }
        if ($name === '') {
            $name = __('Reader', 'default');
        }
        if ($user_id <= 0) {
            return '<span class="' . esc_attr($class) . '">' . esc_html($name) . '</span>';
        }
        $url = function_exists('hw_profile_url_for_user')
            ? hw_profile_url_for_user($user_id)
            : get_author_posts_url($user_id);
        return '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '">' . esc_html($name) . '</a>';
    }
}

if (!function_exists('hw_community_render_reply_node')) {
    function hw_community_render_reply_node(array $reply, $viewer_id, $logged_in) {
        $depth = (int) ($reply['depth'] ?? 0);
        $id = (int) $reply['id'];
        ob_start();
        ?>
        <li class="hw-community__post hw-community__reply" data-reply-id="<?php echo esc_attr((string) $id); ?>" data-depth="<?php echo esc_attr((string) $depth); ?>" style="--hw-reply-depth: <?php echo esc_attr((string) $depth); ?>">
            <?php echo hw_community_render_vote_rail('reply', $id, $reply, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <div class="hw-community__post-body">
                <?php if ($depth > 0) : ?>
                    <p class="hw-community__thread-label"><?php echo esc_html__('Replying to a comment', 'default'); ?></p>
                <?php endif; ?>
                <p class="hw-community__author">
                    <strong><?php echo hw_community_author_anchor((int) ($reply['author_user_id'] ?? 0), (string) ($reply['author_name'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></strong>
                    <?php if (!empty($reply['dedication_label'])) : ?>
                        <span class="hw-community__dedication hw-community__dedication--<?php echo esc_attr(sanitize_html_class((string) ($reply['dedication_tier'] ?? 'new-reader'))); ?>"
                              title="<?php echo esc_attr($reply['dedication_value'] !== null ? sprintf(__('Dedication %d/100', 'default'), (int) $reply['dedication_value']) : (string) $reply['dedication_label']); ?>">
                            <?php echo esc_html((string) $reply['dedication_label']); ?>
                        </span>
                    <?php endif; ?>
                    · <?php echo esc_html(sprintf(__('Rep %d', 'default'), (int) $reply['author_rep'])); ?>
                    · <time><?php echo esc_html($reply['created_at']); ?></time>
                </p>
                <p class="hw-community__copy"><?php echo esc_html($reply['body']); ?></p>
                <?php echo hw_community_render_reactions('reply', $id, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php echo hw_community_render_mod_actions(
                    'reply',
                    $id,
                    (string) ($reply['scope_type'] ?? ''),
                    (int) ($reply['scope_id'] ?? 0),
                    $viewer_id,
                    (int) ($reply['author_user_id'] ?? 0),
                    (string) ($reply['status'] ?? 'visible')
                ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php if ($logged_in) : ?>
                    <button type="button" class="hw-community__reply-to" data-hw-community-reply-to="<?php echo esc_attr((string) $id); ?>" data-author="<?php echo esc_attr($reply['author_name']); ?>">
                        <?php echo esc_html__('Reply', 'default'); ?>
                    </button>
                <?php endif; ?>
                <?php if (!empty($reply['status']) && $reply['status'] === 'hidden') : ?>
                    <p class="hw-community__hint"><?php echo esc_html__('Hidden by moderators', 'default'); ?></p>
                <?php endif; ?>
                <?php if (!empty($reply['children'])) : ?>
                    <ul class="hw-community__replies hw-community__replies--nested">
                        <?php foreach ($reply['children'] as $child) {
                            echo hw_community_render_reply_node($child, $viewer_id, $logged_in); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        } ?>
                    </ul>
                <?php endif; ?>
            </div>
        </li>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_community_get_topic')) {
    function hw_community_get_topic($topic_id) {
        global $wpdb;
        $topic_id = (int) $topic_id;
        $t = hw_community_table('hw_community_topics');
        if ($topic_id <= 0) {
            return null;
        }
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id=%d", $topic_id), ARRAY_A);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('hw_community_space_pulse')) {
    /**
     * Lightweight weekly activity + hot topic for compact story Community tab.
     *
     * @return array{topics_week:int,replies_week:int,hot:?array<string,mixed>}
     */
    function hw_community_space_pulse($scope_type, $scope_id) {
        global $wpdb;
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $empty = ['topics_week' => 0, 'replies_week' => 0, 'hot' => null];
        if ($scope_id <= 0 || !function_exists('hw_community_table')) {
            return $empty;
        }
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) !== $topics_t) {
            return $empty;
        }
        $since_local = date('Y-m-d H:i:s', current_time('timestamp') - (7 * DAY_IN_SECONDS));

        $topics_week = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$topics_t}
             WHERE scope_type=%s AND scope_id=%d AND status='visible' AND created_at >= %s",
            $scope_type,
            $scope_id,
            $since_local
        ));
        $replies_week = 0;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $replies_t)) === $replies_t) {
            $replies_week = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$replies_t} r
                 INNER JOIN {$topics_t} t ON t.id = r.topic_id
                 WHERE t.scope_type=%s AND t.scope_id=%d AND t.status='visible'
                   AND r.status='visible' AND r.created_at >= %s",
                $scope_type,
                $scope_id,
                $since_local
            ));
        }

        $hot_row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, title, reply_count, score, last_activity_at
             FROM {$topics_t}
             WHERE scope_type=%s AND scope_id=%d AND status='visible'
               AND last_activity_at >= %s
             ORDER BY reply_count DESC, score DESC, last_activity_at DESC
             LIMIT 1",
            $scope_type,
            $scope_id,
            $since_local
        ), ARRAY_A);
        if (!$hot_row) {
            $hot_row = $wpdb->get_row($wpdb->prepare(
                "SELECT id, title, reply_count, score, last_activity_at
                 FROM {$topics_t}
                 WHERE scope_type=%s AND scope_id=%d AND status='visible'
                 ORDER BY reply_count DESC, score DESC, last_activity_at DESC
                 LIMIT 1",
                $scope_type,
                $scope_id
            ), ARRAY_A);
        }

        $hot = null;
        if ($hot_row) {
            $hot = [
                'id' => (int) $hot_row['id'],
                'title' => (string) $hot_row['title'],
                'reply_count' => (int) $hot_row['reply_count'],
                'score' => (int) $hot_row['score'],
                'last_activity_at' => (string) $hot_row['last_activity_at'],
                'url' => add_query_arg('hw_topic', (int) $hot_row['id'], hw_community_space_url($scope_type, $scope_id)),
            ];
        }

        return [
            'topics_week' => $topics_week,
            'replies_week' => $replies_week,
            'hot' => $hot,
        ];
    }
}

if (!function_exists('hw_community_render_topics_panel')) {
    function hw_community_render_topics_panel($scope_type, $scope_id, array $opts = []) {
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $compact = !empty($opts['compact']);
        $variant = isset($opts['variant']) ? sanitize_key((string) $opts['variant']) : '';
        $is_platform = ($variant === 'platform') || ($scope_type === 'platform' && $scope_id === 0);
        $sort = 'top';
        if ($is_platform) {
            $scope_type = 'platform';
            $scope_id = 0;
            $sort = isset($_GET['hw_sort']) ? sanitize_key(wp_unslash((string) $_GET['hw_sort'])) : 'top';
            if (!in_array($sort, ['top', 'new'], true)) {
                $sort = 'top';
            }
            $filter_tag = '';
            if (isset($_GET['hw_cat'])) {
                $filter_tag = function_exists('hw_suggestions_sanitize_category')
                    ? hw_suggestions_sanitize_category(wp_unslash((string) $_GET['hw_cat']))
                    : '';
            } elseif (isset($_GET['hw_tag'])) {
                $filter_tag = function_exists('hw_suggestions_sanitize_category')
                    ? hw_suggestions_sanitize_category(wp_unslash((string) $_GET['hw_tag']))
                    : '';
            }
            if (!empty($opts['tag']) && function_exists('hw_suggestions_sanitize_category')) {
                $filter_tag = hw_suggestions_sanitize_category((string) $opts['tag']);
            }
            $topics = function_exists('hw_suggestions_list_topics')
                ? hw_suggestions_list_topics($sort, $filter_tag, 40)
                : [];
            $tag_catalog = function_exists('hw_suggestions_category_catalog')
                ? hw_suggestions_category_catalog()
                : [];
            $space_url = function_exists('hw_suggestions_home_url')
                ? hw_suggestions_home_url()
                : home_url('/suggestions/');
            $label = __('Platform suggestions', 'default');
        } else {
            $filter_tag = isset($_GET['hw_tag']) ? hw_community_sanitize_topic_tag(wp_unslash((string) $_GET['hw_tag'])) : '';
            if (!empty($opts['tag'])) {
                $filter_tag = hw_community_sanitize_topic_tag((string) $opts['tag']);
            }
            $topics = hw_community_list_topics($scope_type, $scope_id, $compact ? 8 : 30, $filter_tag);
            $tag_catalog = hw_community_topic_tag_catalog();
            $space_url = hw_community_space_url($scope_type, $scope_id);
            $label = hw_community_scope_label($scope_type, $scope_id);
        }
        $nonce = wp_create_nonce('hw_story_nonce');
        $logged_in = is_user_logged_in();
        $viewer_id = get_current_user_id();
        $topic_id = isset($_GET['hw_topic']) ? absint($_GET['hw_topic']) : 0;
        $pulse = ($compact && $scope_type === 'story')
            ? hw_community_space_pulse($scope_type, $scope_id)
            : null;
        $active = $topic_id > 0 ? hw_community_get_topic($topic_id) : null;
        if ($active && ((string) $active['scope_type'] !== $scope_type || (int) $active['scope_id'] !== $scope_id)) {
            $active = null;
            $topic_id = 0;
        }
        if ($active) {
            $status = (string) ($active['status'] ?? 'visible');
            $is_author = (int) ($active['author_user_id'] ?? 0) === $viewer_id;
            if ($status === 'hidden' && !$is_author && !hw_community_can_moderate($scope_type, $scope_id, $viewer_id)) {
                $active = null;
                $topic_id = 0;
            }
        }

        $banner_url = '';
        $genre_slug = '';
        if ($scope_type === 'genre') {
            $term = get_term($scope_id);
            if ($term && !is_wp_error($term)) {
                $genre_slug = (string) $term->slug;
            }
        }
        if (function_exists('hw_community_asset_url') && !$is_platform) {
            if ($compact) {
                $banner_url = hw_community_asset_url('hw-communities-hero-wash.webp')
                    ?: hw_community_asset_url('hw-communities-hearth-banner.webp');
            } elseif ($genre_slug !== '' && function_exists('hw_community_room_art_for_key')) {
                $banner_url = hw_community_room_art_for_key($genre_slug);
            } elseif ($scope_type === 'story' && function_exists('hw_community_room_art_for_key')) {
                $banner_url = hw_community_asset_url('hw-communities-hero-wash.webp')
                    ?: hw_community_room_art_for_key('story-' . $scope_id);
            } else {
                $banner_url = hw_community_asset_url('hw-communities-hero-wash.webp')
                    ?: hw_community_asset_url('hw-communities-hub-atmosphere.webp');
            }
        }
        $suggestion_total = ($is_platform && function_exists('hw_suggestions_count_topics'))
            ? hw_suggestions_count_topics($filter_tag)
            : 0;
        $guidebook_url = function_exists('hw_guidebook_home_url')
            ? hw_guidebook_home_url()
            : home_url('/guidebook/');
        $root_classes = 'hw-community hw-community--polished';
        if ($is_platform) {
            $root_classes .= ' hw-suggestions hw-suggestions--page';
        }
        if ($compact) {
            $root_classes .= ' hw-community--compact';
        } elseif (!$is_platform) {
            $root_classes .= ' hw-community--space';
        }
        if ($active) {
            $root_classes .= ' hw-community--thread';
        }
        $hub_url = home_url('/communities/');
        $active_tag = $active ? hw_community_sanitize_topic_tag((string) ($active['tag'] ?? '')) : '';
        if ($is_platform && $active) {
            $active_tag = function_exists('hw_suggestions_sanitize_category')
                ? hw_suggestions_sanitize_category((string) ($active['tag'] ?? ''))
                : $active_tag;
            if ($active_tag === '') {
                $active_tag = 'general';
            }
        }
        $active_tag_label = ($active_tag !== '' && isset($tag_catalog[$active_tag]))
            ? $tag_catalog[$active_tag]
            : $active_tag;

        ob_start();
        ?>
        <div class="<?php echo esc_attr($root_classes); ?>" data-hw-community<?php echo $is_platform ? ' data-hw-suggestions' : ''; ?> data-scope-type="<?php echo esc_attr($scope_type); ?>" data-scope-id="<?php echo esc_attr((string) $scope_id); ?>" data-nonce="<?php echo esc_attr($nonce); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-logged-in="<?php echo $logged_in ? '1' : '0'; ?>">
            <?php
            $hero_class = 'hw-community__hero';
            if ($is_platform) {
                $hero_class .= ' hw-community__hero--mast';
            } elseif (!$compact) {
                $hero_class .= ' hw-community__hero--cinema';
            }
            if ($banner_url !== '') {
                $hero_class .= ' has-media';
            }
            ?>
            <header class="<?php echo esc_attr($hero_class); ?>">
                <?php if ($banner_url !== '') : ?>
                    <img class="hw-community__hero-media" src="<?php echo esc_url($banner_url); ?>" alt="" decoding="async" fetchpriority="<?php echo $compact ? 'low' : 'high'; ?>" />
                <?php endif; ?>
                <div class="hw-community__hero-veil" aria-hidden="true"></div>
                <div class="hw-community__hero-copy">
                    <?php if ($active) : ?>
                        <nav class="hw-community__crumb" aria-label="<?php echo esc_attr__('Breadcrumb', 'default'); ?>">
                            <?php if ($is_platform) : ?>
                                <a href="<?php echo esc_url(home_url('/')); ?>"><?php echo esc_html__('Home', 'default'); ?></a>
                                <span aria-hidden="true">/</span>
                                <a href="<?php echo esc_url($space_url); ?>"><?php echo esc_html__('Suggestions', 'default'); ?></a>
                            <?php else : ?>
                                <a href="<?php echo esc_url($hub_url); ?>"><?php echo esc_html__('Communities', 'default'); ?></a>
                                <span aria-hidden="true">/</span>
                                <a href="<?php echo esc_url($space_url); ?>"><?php echo esc_html($label); ?></a>
                            <?php endif; ?>
                            <span aria-hidden="true">/</span>
                            <span><?php echo esc_html((string) $active['title']); ?></span>
                        </nav>
                        <h2 class="hw-community__title"><?php echo esc_html((string) $active['title']); ?></h2>
                        <p class="hw-community__lede hw-community__lede--meta">
                            <?php
                            $op_uid_hero = (int) ($active['author_user_id'] ?? 0);
                            $op_name_hero = $op_uid_hero > 0
                                ? (string) get_the_author_meta('display_name', $op_uid_hero)
                                : __('Reader', 'default');
                            printf(
                                /* translators: 1: author name link HTML, 2: reply count label */
                                __('Started by %1$s · %2$s', 'default'),
                                hw_community_author_anchor($op_uid_hero, $op_name_hero), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                esc_html(sprintf(_n('%d reply', '%d replies', (int) ($active['reply_count'] ?? 0), 'default'), (int) ($active['reply_count'] ?? 0)))
                            );
                            if ($active_tag_label !== '') {
                                echo ' · ';
                                echo '<span class="hw-community__tag">' . esc_html($active_tag_label) . '</span>';
                            }
                            ?>
                        </p>
                    <?php else : ?>
                        <p class="hw-community__kicker"><?php
                        if ($is_platform) {
                            echo esc_html__('Help shape Hearthwrite', 'default');
                        } else {
                            echo $compact ? esc_html__('Story community', 'default') : esc_html__('Community room', 'default');
                        }
                        ?></p>
                        <h2 class="hw-community__title"><?php echo esc_html($label); ?></h2>
                        <p class="hw-community__lede"><?php
                        if ($is_platform) {
                            echo esc_html__('Share ideas, report bugs, and vote on what we should build next. One suggestion per post keeps voting fair.', 'default');
                        } elseif ($compact) {
                            echo esc_html__('Theories, favorites, and long-form fan talk. Chapter chat stays in Discussion on each chapter.', 'default');
                        } else {
                            echo esc_html__('Share theories, favorites, and long-form talk with this room’s readers.', 'default');
                        }
                        ?></p>
                        <?php if ($is_platform && !$active) : ?>
                            <ul class="hw-suggestions__pulse" aria-label="<?php esc_attr_e('Suggestions at a glance', 'default'); ?>">
                                <li class="hw-suggestions__pulse-chip">
                                    <strong><?php echo esc_html(number_format_i18n($suggestion_total)); ?></strong>
                                    <span><?php echo esc_html($filter_tag !== '' ? __('In this category', 'default') : __('Ideas shared', 'default')); ?></span>
                                </li>
                                <li class="hw-suggestions__pulse-chip">
                                    <strong><?php echo esc_html($sort === 'new' ? __('New', 'default') : __('Top', 'default')); ?></strong>
                                    <span><?php esc_html_e('Current sort', 'default'); ?></span>
                                </li>
                                <li class="hw-suggestions__pulse-chip">
                                    <strong><?php echo esc_html(count($tag_catalog)); ?></strong>
                                    <span><?php esc_html_e('Categories', 'default'); ?></span>
                                </li>
                            </ul>
                        <?php endif; ?>
                        <?php if ($compact) : ?>
                            <p class="hw-community__links">
                                <a class="hw-community__cta-primary" href="<?php echo esc_url($space_url); ?>"><?php echo esc_html__('Open full story community', 'default'); ?></a>
                                <a class="hw-community__cta-ghost" href="<?php echo esc_url($hub_url); ?>"><?php echo esc_html__('All communities', 'default'); ?></a>
                            </p>
                        <?php else : ?>
                            <?php if (!$is_platform) : ?>
                            <p class="hw-community__links">
                                <a class="hw-community__cta-ghost" href="<?php echo esc_url($hub_url); ?>"><?php echo esc_html__('← All communities', 'default'); ?></a>
                            </p>
                            <?php else : ?>
                            <p class="hw-community__links">
                                <a class="hw-community__cta-ghost" href="<?php echo esc_url($guidebook_url); ?>"><?php echo esc_html__('How feedback works', 'default'); ?></a>
                            </p>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </header>

            <?php if (!$compact) : ?>
            <div class="hw-community__body">
            <?php endif; ?>

            <div class="hw-community__stage">
            <?php if ($compact && is_array($pulse)) :
                $hot = is_array($pulse['hot'] ?? null) ? $pulse['hot'] : null;
                ?>
                <ul class="hw-community__pulse" aria-label="<?php echo esc_attr__('Community pulse', 'default'); ?>">
                    <li class="hw-community__pulse-chip">
                        <strong><?php echo esc_html(number_format_i18n((int) ($pulse['topics_week'] ?? 0))); ?></strong>
                        <span><?php echo esc_html__('Topics this week', 'default'); ?></span>
                    </li>
                    <li class="hw-community__pulse-chip">
                        <strong><?php echo esc_html(number_format_i18n((int) ($pulse['replies_week'] ?? 0))); ?></strong>
                        <span><?php echo esc_html__('Replies this week', 'default'); ?></span>
                    </li>
                    <?php if ($hot) : ?>
                        <li class="hw-community__pulse-chip hw-community__pulse-hot">
                            <strong><?php echo esc_html__('Hot topic', 'default'); ?></strong>
                            <a href="<?php echo esc_url((string) $hot['url']); ?>"><?php echo esc_html((string) $hot['title']); ?></a>
                            <span><?php echo esc_html(sprintf(_n('%d reply', '%d replies', (int) $hot['reply_count'], 'default'), (int) $hot['reply_count'])); ?></span>
                        </li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>

            <?php if ($logged_in && !$active && !$is_platform) : ?>
                <div class="hw-community__trustbar">
                    <p class="hw-community__rep"><?php echo esc_html(sprintf(
                        /* translators: 1: reputation in this community, 2: profile total */
                        __('Reputation here: %1$d · Profile total: %2$d', 'default'),
                        hw_community_user_rep($viewer_id, $scope_type, $scope_id),
                        hw_community_user_rep_total($viewer_id)
                    )); ?></p>
                    <a class="hw-community__trust-link" href="<?php echo esc_url(home_url('/profile/')); ?>"><?php echo esc_html__('Commons trust', 'default'); ?></a>
                </div>
            <?php endif; ?>

            <?php if ($active) :
                $author_id = (int) ($active['author_user_id'] ?? 0);
                $reply_tree = hw_community_build_reply_tree(hw_community_list_replies($topic_id));
                ?>
                <article class="hw-community__topic-view">
                    <div class="hw-community__post hw-community__post--op">
                        <?php echo hw_community_render_vote_rail('topic', $topic_id, $active, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <div class="hw-community__post-body">
                            <p class="hw-community__thread-label"><?php echo esc_html__('Original post', 'default'); ?></p>
                            <?php if ($active_tag_label !== '') : ?>
                                <p class="hw-community__tag"><?php echo esc_html($active_tag_label); ?></p>
                            <?php endif; ?>
                            <p class="hw-community__author">
                                <?php
                                $op_name = $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : __('Reader', 'default');
                                echo '<strong>' . hw_community_author_anchor($author_id, $op_name) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                if ($scope_type === 'story' && $scope_id > 0 && $author_id > 0 && function_exists('hw_chapter_discussion_reader_fan_profile')) {
                                    $op_ded = hw_chapter_discussion_reader_fan_profile($scope_id, $author_id, 'user_' . $author_id);
                                    if (!empty($op_ded['label'])) {
                                        printf(
                                            ' <span class="hw-community__dedication hw-community__dedication--%1$s" title="%2$s">%3$s</span>',
                                            esc_attr(sanitize_html_class((string) ($op_ded['tier'] ?? 'new-reader'))),
                                            esc_attr($op_ded['value'] !== null ? sprintf(__('Dedication %d/100', 'default'), (int) $op_ded['value']) : (string) $op_ded['label']),
                                            esc_html((string) $op_ded['label'])
                                        );
                                    }
                                }
                                ?>
                                · <?php echo esc_html(sprintf(__('Rep %d', 'default'), hw_community_user_rep($author_id, $scope_type, $scope_id))); ?>
                                · <time><?php echo esc_html((string) $active['created_at']); ?></time>
                            </p>
                            <?php if (!empty($active['status']) && $active['status'] === 'hidden') : ?>
                                <p class="hw-community__hint"><?php echo esc_html__('Hidden by moderators', 'default'); ?></p>
                            <?php endif; ?>
                            <p class="hw-community__copy"><?php echo esc_html((string) $active['body']); ?></p>
                            <?php echo hw_community_render_reactions('topic', $topic_id, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php echo hw_community_render_mod_actions('topic', $topic_id, $scope_type, $scope_id, $viewer_id, (int) ($active['author_user_id'] ?? 0), (string) ($active['status'] ?? 'visible')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </div>
                    </div>
                    <div class="hw-community__replies-block">
                        <h3 class="hw-community__section-title"><?php echo esc_html__('Replies', 'default'); ?></h3>
                        <ul class="hw-community__replies">
                            <?php
                            if (!$reply_tree) {
                                echo '<li class="hw-community__replies-empty"><p class="hw-community__hint">' . esc_html__('No replies yet — start the conversation.', 'default') . '</p></li>';
                            }
                            foreach ($reply_tree as $node) {
                                echo hw_community_render_reply_node($node, $viewer_id, $logged_in); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            }
                            ?>
                        </ul>
                    </div>
                    <?php if ($logged_in) : ?>
                        <form class="hw-community__reply-form hw-community__composer hw-community__composer--reply" data-hw-community-reply>
                            <p class="hw-community__reply-target" data-hw-community-reply-target hidden></p>
                            <label class="hw-community__composer-label"><?php echo esc_html__('Write a reply', 'default'); ?>
                                <textarea name="body" rows="3" required maxlength="4000" placeholder="<?php echo esc_attr__('Share your thoughts…', 'default'); ?>"></textarea>
                            </label>
                            <input type="hidden" name="topic_id" value="<?php echo esc_attr((string) $topic_id); ?>" />
                            <input type="hidden" name="parent_reply_id" value="0" data-hw-community-parent-reply />
                            <div class="hw-community__reply-actions">
                                <button type="submit"><?php echo esc_html__('Post reply', 'default'); ?></button>
                                <button type="button" class="hw-community__reply-cancel" data-hw-community-reply-cancel hidden><?php echo esc_html__('Cancel', 'default'); ?></button>
                            </div>
                        </form>
                    <?php else : ?>
                        <p class="hw-community__hint"><?php echo esc_html__('Log in to reply, upvote, or react.', 'default'); ?></p>
                    <?php endif; ?>
                    <p class="hw-community__links"><a class="hw-community__back" href="<?php echo esc_url(remove_query_arg('hw_topic')); ?>"><?php echo $is_platform ? esc_html__('← All suggestions', 'default') : esc_html__('← Back to topics', 'default'); ?></a></p>
                </article>
            <?php else : ?>
                <div class="hw-community__list-wrap">
                    <div class="hw-community__list-toolbar">
                        <h3 class="hw-community__section-title"><?php echo $is_platform ? esc_html__('Suggestions', 'default') : esc_html__('Topics', 'default'); ?></h3>
                        <?php if ($is_platform) :
                            $sort_base = remove_query_arg(['hw_topic', 'hw_cat', 'hw_tag'], $space_url);
                            ?>
                            <nav class="hw-community__sort-filters" aria-label="<?php echo esc_attr__('Sort suggestions', 'default'); ?>">
                                <a class="hw-community__sort-chip<?php echo $sort === 'top' ? ' is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('hw_sort', 'top', $sort_base)); ?>"><?php echo esc_html__('Top', 'default'); ?></a>
                                <a class="hw-community__sort-chip<?php echo $sort === 'new' ? ' is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('hw_sort', 'new', $sort_base)); ?>"><?php echo esc_html__('New', 'default'); ?></a>
                            </nav>
                        <?php endif; ?>
                        <nav class="hw-community__tag-filters" aria-label="<?php echo esc_attr($is_platform ? __('Categories', 'default') : __('Topic tags', 'default')); ?>">
                            <?php
                            $all_url = $is_platform
                                ? add_query_arg('hw_sort', $sort, remove_query_arg(['hw_topic', 'hw_cat', 'hw_tag'], $space_url))
                                : remove_query_arg('hw_tag', $space_url);
                            ?>
                            <a class="hw-community__tag-chip<?php echo $filter_tag === '' ? ' is-active' : ''; ?>" href="<?php echo esc_url($all_url); ?>"><?php echo esc_html__('All', 'default'); ?></a>
                            <?php foreach ($tag_catalog as $tag_slug => $tag_label) :
                                $chip_url = $is_platform
                                    ? add_query_arg(['hw_sort' => $sort, 'hw_cat' => $tag_slug], remove_query_arg(['hw_topic', 'hw_cat', 'hw_tag'], $space_url))
                                    : add_query_arg('hw_tag', $tag_slug, $space_url);
                                ?>
                                <a class="hw-community__tag-chip<?php echo $filter_tag === $tag_slug ? ' is-active' : ''; ?>" href="<?php echo esc_url($chip_url); ?>"><?php echo esc_html($tag_label); ?></a>
                            <?php endforeach; ?>
                        </nav>
                    </div>
                    <?php if (!$topics) : ?>
                        <div class="hw-community__empty-state">
                            <p class="hw-community__empty-kicker"><?php echo esc_html__('This hearth is quiet', 'default'); ?></p>
                            <p class="hw-community__empty"><?php echo esc_html($filter_tag !== ''
                                ? ($is_platform
                                    ? __('No suggestions in this category yet.', 'default')
                                    : __('No topics with this tag yet.', 'default'))
                                : ($is_platform
                                    ? __('No suggestions yet — be the first to share feedback for the platform.', 'default')
                                    : ($compact
                                        ? __('Be the first to start a Community topic — theories, favorites, and long-form talk belong here.', 'default')
                                        : __('No topics yet — start the first Community topic for this hearth.', 'default')))); ?></p>
                            <?php if ($is_platform && $logged_in) : ?>
                                <button type="button" class="hw-suggestions__empty-cta" data-hw-suggestions-focus-composer><?php esc_html_e('Write the first suggestion', 'default'); ?></button>
                            <?php endif; ?>
                        </div>
                    <?php else : ?>
                        <ul class="hw-community__topics">
                            <?php foreach ($topics as $topic_index => $topic) :
                                $url = add_query_arg('hw_topic', $topic['id'], $space_url);
                                $preview = wp_html_excerpt(wp_strip_all_tags((string) ($topic['body'] ?? '')), 140, '…');
                                $is_hot = $compact && is_array($pulse) && !empty($pulse['hot']['id']) && (int) $pulse['hot']['id'] === (int) $topic['id'];
                                $topic_score = (int) ($topic['score'] ?? 0);
                                $topic_tag = (string) ($topic['tag'] ?? '');
                                ?>
                                <li
                                    class="hw-community__topic-row<?php echo $is_hot ? ' is-hot' : ''; ?><?php echo ($is_platform && $topic_score >= 5) ? ' is-rising' : ''; ?>"
                                    style="--hw-sug-i:<?php echo esc_attr((string) (int) $topic_index); ?>"
                                    <?php echo $is_platform && $topic_tag !== '' ? ' data-sug-cat="' . esc_attr($topic_tag) . '"' : ''; ?>
                                >
                                    <?php echo hw_community_render_vote_rail('topic', (int) $topic['id'], $topic, $viewer_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <div class="hw-community__topic-main">
                                        <a class="hw-community__topic-title" href="<?php echo esc_url($url); ?>"><strong><?php echo esc_html($topic['title']); ?></strong></a>
                                        <?php if ($preview !== '') : ?>
                                            <p class="hw-community__topic-preview"><?php echo esc_html($preview); ?></p>
                                        <?php endif; ?>
                                        <span class="hw-community__topic-meta">
                                            <?php if (!empty($topic['tag_label'])) : ?>
                                                <span class="hw-community__tag"><?php echo esc_html($topic['tag_label']); ?></span>
                                            <?php endif; ?>
                                            <span><?php echo esc_html(sprintf(_n('%d reply', '%d replies', $topic['reply_count'], 'default'), $topic['reply_count'])); ?></span>
                                            <span><?php echo hw_community_author_anchor((int) ($topic['author_user_id'] ?? 0), (string) ($topic['author_name'] ?? '')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                            <?php if (!$is_platform && !empty($topic['dedication_label'])) : ?>
                                                <span class="hw-community__dedication hw-community__dedication--<?php echo esc_attr(sanitize_html_class((string) ($topic['dedication_tier'] ?? 'new-reader'))); ?>"
                                                      title="<?php echo esc_attr($topic['dedication_value'] !== null ? sprintf(__('Dedication %d/100', 'default'), (int) $topic['dedication_value']) : (string) $topic['dedication_label']); ?>">
                                                    <?php echo esc_html((string) $topic['dedication_label']); ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if (!$is_platform) : ?>
                                                <span><?php echo esc_html(sprintf(__('Rep %d', 'default'), (int) $topic['author_rep'])); ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <?php if ($logged_in) : ?>
                    <form class="hw-community__new-topic hw-community__composer hw-community__composer--new" data-hw-community-topic>
                        <h3 class="hw-community__form-title"><?php echo $is_platform ? esc_html__('Post a suggestion', 'default') : esc_html__('Start a topic', 'default'); ?></h3>
                        <label><?php echo esc_html__('Title', 'default'); ?>
                            <input type="text" name="title" required maxlength="120" placeholder="<?php echo $is_platform ? esc_attr__('Short summary of your idea', 'default') : ''; ?>" />
                        </label>
                        <label><?php echo $is_platform ? esc_html__('Category', 'default') : esc_html__('Tag', 'default'); ?>
                            <select name="tag">
                                <?php foreach ($tag_catalog as $tag_slug => $tag_label) : ?>
                                    <option value="<?php echo esc_attr($tag_slug); ?>"<?php selected($filter_tag !== '' ? $filter_tag : ($is_platform ? 'general' : 'discussion'), $tag_slug); ?>><?php echo esc_html($tag_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label><?php echo $is_platform ? esc_html__('Details', 'default') : esc_html__('Opening post', 'default'); ?>
                            <textarea name="body" rows="4" required maxlength="4000" placeholder="<?php echo $is_platform ? esc_attr__('Explain the problem or idea — what you tried, what you expected, and why it matters.', 'default') : ''; ?>"></textarea>
                        </label>
                        <button type="submit"><?php echo $is_platform ? esc_html__('Submit suggestion', 'default') : esc_html__('Create topic', 'default'); ?></button>
                    </form>
                <?php else : ?>
                    <p class="hw-community__hint"><?php echo $is_platform ? esc_html__('Log in to post a suggestion or vote.', 'default') : esc_html__('Log in to start a topic.', 'default'); ?></p>
                <?php endif; ?>
            <?php endif; ?>
            </div><!-- .hw-community__stage -->
            <?php if (!$compact && !$is_platform) : ?>
                <?php echo hw_community_render_side_rail($scope_type, $scope_id, ['preview_cap' => 12]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div><!-- .hw-community__body -->
            <?php elseif (!$compact && $is_platform) : ?>
            </div><!-- .hw-community__body -->
            <?php endif; ?>
        </div>
        <script>
        (function () {
          var root = document.querySelector('[data-hw-community][data-scope-type="<?php echo esc_js($scope_type); ?>"][data-scope-id="<?php echo esc_js((string) $scope_id); ?>"]');
          if (!root || root.getAttribute('data-bound') === '1') return;
          root.setAttribute('data-bound', '1');
          var ajax = root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php';
          var nonce = root.getAttribute('data-nonce') || '';
          var loggedIn = root.getAttribute('data-logged-in') === '1';
          var membersModal = root.querySelector('[data-hw-community-members-modal]');
          var membersFull = root.querySelector('[data-hw-community-members-full]');
          var membersMore = root.querySelector('[data-hw-community-members-more]');
          var membersEmpty = root.querySelector('[data-hw-community-members-empty]');
          var membersOffset = 0;
          var membersPageSize = 40;
          var membersLoading = false;
          function post(action, fields) {
            var fd = new FormData();
            fd.append('action', action);
            fd.append('nonce', nonce);
            fd.append('scope_type', root.getAttribute('data-scope-type') || '');
            fd.append('scope_id', root.getAttribute('data-scope-id') || '0');
            Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
            return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
          }
          function memberLi(m) {
            var name = (m && m.display_name) ? String(m.display_name) : 'Reader';
            var url = (m && m.profile_url) ? String(m.profile_url) : '';
            var avatar = (m && m.avatar) ? String(m.avatar) : '';
            var rep = m && parseInt(m.rep, 10) > 0 ? parseInt(m.rep, 10) : 0;
            var open = url
              ? '<a class="hw-community__member-link" href="' + url.replace(/"/g, '&quot;') + '">'
              : '<span class="hw-community__member-link">';
            var close = url ? '</a>' : '</span>';
            var av = avatar
              ? '<img class="hw-community__member-avatar" src="' + avatar.replace(/"/g, '&quot;') + '" alt="" width="32" height="32" loading="lazy" decoding="async" />'
              : '<span class="hw-community__member-avatar hw-community__member-avatar--fallback" aria-hidden="true">' + name.charAt(0).toUpperCase() + '</span>';
            var meta = '<span class="hw-community__member-meta"><strong class="hw-community__member-name"></strong>'
              + (rep > 0 ? '<em class="hw-community__member-rep">Rep ' + rep + '</em>' : '')
              + '</span>';
            var li = document.createElement('li');
            li.className = 'hw-community__member';
            li.innerHTML = open + av + meta + close;
            var strong = li.querySelector('.hw-community__member-name');
            if (strong) strong.textContent = name;
            return li;
          }
          function openMembersModal() {
            if (!membersModal || !membersFull) return;
            membersModal.hidden = false;
            membersModal.setAttribute('aria-hidden', 'false');
            document.documentElement.classList.add('hw-community-members-open');
            membersOffset = 0;
            membersFull.innerHTML = '';
            if (membersEmpty) membersEmpty.hidden = true;
            if (membersMore) membersMore.hidden = true;
            loadMembersPage(true);
          }
          function closeMembersModal() {
            if (!membersModal) return;
            membersModal.hidden = true;
            membersModal.setAttribute('aria-hidden', 'true');
            document.documentElement.classList.remove('hw-community-members-open');
          }
          function loadMembersPage(reset) {
            if (!membersFull || membersLoading) return;
            membersLoading = true;
            if (membersMore) membersMore.disabled = true;
            post('hw_community_list_members', {
              limit: String(membersPageSize),
              offset: String(reset ? 0 : membersOffset)
            }).then(function (res) {
              membersLoading = false;
              if (membersMore) membersMore.disabled = false;
              if (!res || !res.success || !res.data) return;
              var list = Array.isArray(res.data.members) ? res.data.members : [];
              if (reset) membersFull.innerHTML = '';
              list.forEach(function (m) { membersFull.appendChild(memberLi(m)); });
              membersOffset = (reset ? 0 : membersOffset) + list.length;
              var total = parseInt(res.data.total, 10) || 0;
              var hasMore = !!res.data.has_more;
              if (membersEmpty) membersEmpty.hidden = membersFull.children.length > 0;
              if (membersMore) membersMore.hidden = !hasMore;
              var countEl = root.querySelector('[data-hw-community-member-count]');
              if (countEl && total >= 0) countEl.textContent = String(total);
            }).catch(function () {
              membersLoading = false;
              if (membersMore) membersMore.disabled = false;
            });
          }
          function needLogin() {
            if (loggedIn) return false;
            alert('Log in to vote or react.');
            return true;
          }
          function paintReactions(box, reactions) {
            if (!box || !Array.isArray(reactions)) return;
            var map = {};
            reactions.forEach(function (r) { map[r.emoji] = r; });
            box.querySelectorAll('[data-emoji]').forEach(function (btn) {
              var emoji = btn.getAttribute('data-emoji') || '';
              var data = map[emoji] || { count: 0, mine: false };
              btn.classList.toggle('is-active', !!data.mine);
              var em = btn.querySelector('em');
              var count = parseInt(data.count, 10) || 0;
              if (count > 0) {
                if (!em) {
                  em = document.createElement('em');
                  btn.appendChild(em);
                }
                em.textContent = String(count);
              } else if (em) {
                em.remove();
              }
            });
          }
          var replyForm = root.querySelector('[data-hw-community-reply]');
          var parentInput = root.querySelector('[data-hw-community-parent-reply]');
          var replyTarget = root.querySelector('[data-hw-community-reply-target]');
          var replyCancel = root.querySelector('[data-hw-community-reply-cancel]');
          function clearReplyTarget() {
            if (parentInput) parentInput.value = '0';
            if (replyTarget) {
              replyTarget.hidden = true;
              replyTarget.textContent = '';
            }
            if (replyCancel) replyCancel.hidden = true;
          }
          root.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && membersModal && !membersModal.hidden) {
              closeMembersModal();
            }
          });
          root.addEventListener('click', function (e) {
            if (e.target.closest('[data-hw-community-members-open]')) {
              e.preventDefault();
              openMembersModal();
              return;
            }
            if (e.target.closest('[data-hw-community-members-close]')) {
              e.preventDefault();
              closeMembersModal();
              return;
            }
            if (e.target.closest('[data-hw-community-members-more]')) {
              e.preventDefault();
              loadMembersPage(false);
              return;
            }
            var replyTo = e.target.closest('[data-hw-community-reply-to]');
            if (replyTo) {
              e.preventDefault();
              if (!replyForm || !parentInput) return;
              parentInput.value = replyTo.getAttribute('data-hw-community-reply-to') || '0';
              if (replyTarget) {
                replyTarget.hidden = false;
                replyTarget.textContent = 'Replying to ' + (replyTo.getAttribute('data-author') || 'comment');
              }
              if (replyCancel) replyCancel.hidden = false;
              replyForm.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
              var ta = replyForm.querySelector('textarea');
              if (ta) ta.focus();
              return;
            }
            if (e.target.closest('[data-hw-community-reply-cancel]')) {
              e.preventDefault();
              clearReplyTarget();
              return;
            }
            var voteBtn = e.target.closest('[data-hw-community-votes] [data-vote]');
            if (voteBtn) {
              e.preventDefault();
              if (needLogin()) return;
              var rail = voteBtn.closest('[data-hw-community-votes]');
              post('hw_community_vote', {
                target_type: rail.getAttribute('data-target-type') || '',
                target_id: rail.getAttribute('data-target-id') || '0',
                vote: voteBtn.getAttribute('data-vote') || '0'
              }).then(function (json) {
                if (!(json && json.success && json.data)) {
                  alert((json && json.data && json.data.message) || 'Vote failed');
                  return;
                }
                var scoreEl = rail.querySelector('[data-hw-community-score]');
                if (scoreEl) scoreEl.textContent = String(json.data.score);
                rail.querySelectorAll('[data-vote]').forEach(function (b) {
                  b.classList.toggle('is-active', String(b.getAttribute('data-vote')) === String(json.data.mine));
                });
              });
              return;
            }
            var reactBtn = e.target.closest('[data-hw-community-react] [data-emoji]');
            if (reactBtn) {
              e.preventDefault();
              if (needLogin()) return;
              var box = reactBtn.closest('[data-hw-community-react]');
              post('hw_community_react', {
                target_type: box.getAttribute('data-target-type') || '',
                target_id: box.getAttribute('data-target-id') || '0',
                emoji: reactBtn.getAttribute('data-emoji') || ''
              }).then(function (json) {
                if (json && json.success && json.data) {
                  paintReactions(box, json.data.reactions || []);
                } else {
                  alert((json && json.data && json.data.message) || 'Reaction failed');
                }
              });
              return;
            }
            var reportBtn = e.target.closest('[data-hw-community-report]');
            if (reportBtn) {
              e.preventDefault();
              if (needLogin()) return;
              var reason = window.prompt('Why are you reporting this?', 'spam or abuse') || '';
              if (!reason.trim()) return;
              post('hw_community_report', {
                target_type: reportBtn.getAttribute('data-target-type') || '',
                target_id: reportBtn.getAttribute('data-target-id') || '0',
                reason: reason.trim()
              }).then(function (json) {
                if (json && json.success) alert('Report submitted. Moderators will review it.');
                else alert((json && json.data && json.data.message) || 'Report failed');
              });
              return;
            }
            var modBtn = e.target.closest('[data-hw-community-mod]');
            if (modBtn) {
              e.preventDefault();
              if (needLogin()) return;
              post('hw_community_moderate', {
                target_type: modBtn.getAttribute('data-target-type') || '',
                target_id: modBtn.getAttribute('data-target-id') || '0',
                status: modBtn.getAttribute('data-status') || 'hidden'
              }).then(function (json) {
                if (json && json.success) location.reload();
                else alert((json && json.data && json.data.message) || 'Moderation failed');
              });
            }
          });
          var topicForm = root.querySelector('[data-hw-community-topic]');
          if (topicForm) {
            topicForm.addEventListener('submit', function (e) {
              e.preventDefault();
              var title = (topicForm.querySelector('[name=title]') || {}).value || '';
              var body = (topicForm.querySelector('[name=body]') || {}).value || '';
              var tag = (topicForm.querySelector('[name=tag]') || {}).value || '';
              post('hw_community_create_topic', { title: title, body: body, tag: tag }).then(function (json) {
                if (json && json.success && json.data && json.data.url) location.href = json.data.url;
                else alert((json && json.data && json.data.message) || 'Could not create topic');
              });
            });
          }
          if (replyForm) {
            replyForm.addEventListener('submit', function (e) {
              e.preventDefault();
              var body = (replyForm.querySelector('[name=body]') || {}).value || '';
              var topicId = (replyForm.querySelector('[name=topic_id]') || {}).value || '0';
              var parentId = parentInput ? parentInput.value : '0';
              post('hw_community_create_reply', { body: body, topic_id: topicId, parent_reply_id: parentId }).then(function (json) {
                if (json && json.success) location.reload();
                else alert((json && json.data && json.data.message) || 'Could not post reply');
              });
            });
          }
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_story_community_shortcode')) {
    function hw_story_community_shortcode($atts = []) {
        $atts = shortcode_atts(['id' => 0, 'compact' => '0'], (array) $atts, 'hearthwrite_story_community');
        $story_id = absint($atts['id']);
        if ($story_id <= 0 && is_singular('story')) {
            $story_id = (int) get_the_ID();
        }
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return '<p>' . esc_html__('Story community unavailable.', 'default') . '</p>';
        }
        return hw_community_render_topics_panel('story', $story_id, ['compact' => ((string) $atts['compact'] === '1')]);
    }
}
add_shortcode('hearthwrite_story_community', 'hw_story_community_shortcode');

if (!function_exists('hw_communities_hub_shortcode')) {
    function hw_communities_hub_shortcode() {
        $space = isset($_GET['hw_space']) ? sanitize_key((string) $_GET['hw_space']) : '';
        $space_id = isset($_GET['hw_space_id']) ? absint($_GET['hw_space_id']) : 0;

        if (($space === 'story' || $space === 'genre') && $space_id > 0) {
            return hw_community_render_topics_panel($space, $space_id, ['compact' => false]);
        }

        if (!function_exists('hw_communities_render_explore_hub')) {
            $explore = __DIR__ . '/HearthWriteCommunitiesExplore.php';
            if (is_readable($explore)) {
                require_once $explore;
            }
        }
        if (function_exists('hw_communities_render_explore_hub')) {
            return hw_communities_render_explore_hub();
        }

        return '<p>' . esc_html__('Communities explore is unavailable.', 'default') . '</p>';
    }
}
add_shortcode('hearthwrite_communities', 'hw_communities_hub_shortcode');

add_filter('body_class', static function ($classes) {
    if (!is_singular('page')) {
        return $classes;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return $classes;
    }
    $is_hub = $post->post_name === 'communities'
        || has_shortcode((string) $post->post_content, 'hearthwrite_communities');
    if (!$is_hub) {
        return $classes;
    }
    /* Space deep-links stay in narrow community chrome — hub only gets cinematic bleed */
    $space = isset($_GET['hw_space']) ? sanitize_key((string) $_GET['hw_space']) : '';
    $space_id = isset($_GET['hw_space_id']) ? absint($_GET['hw_space_id']) : 0;
    if (($space === 'story' || $space === 'genre') && $space_id > 0) {
        return $classes;
    }
    $classes[] = 'hw-communities-page';
    $classes[] = 'hw-communities-commons';
    $classes[] = 'hw-hide-entry-title';
    return $classes;
});

if (!function_exists('hw_communities_ensure_page')) {
    function hw_communities_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_communities_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path('communities', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_communities')) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[hearthwrite_communities]']);
            }
            update_option('hw_communities_page_id', $existing->ID);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => 'Communities',
            'post_name' => 'communities',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_communities]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_communities_page_id', (int) $page_id);
        }
    }
}
add_action('init', 'hw_communities_ensure_page', 13);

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
            $tag = 'general';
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
            'SELECT id, topic_id FROM ' . hw_community_table('hw_community_replies') . ' WHERE id=%d',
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
        'UPDATE ' . hw_community_table('hw_community_topics') . ' SET reply_count = reply_count + 1, last_activity_at = %s WHERE id = %d',
        $now,
        $topic_id
    ));
    hw_community_recalc_user_reputation(
        get_current_user_id(),
        (string) $topic['scope_type'],
        (int) $topic['scope_id']
    );
    if ((string) $topic['scope_type'] !== 'platform') {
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
    $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id=%d", $target_id));
    if ($exists <= 0) {
        wp_send_json_error(['message' => 'Missing target'], 404);
    }
    $uid = get_current_user_id();
    $votes_t = hw_community_table('hw_community_votes');
    $now = current_time('mysql');
    $existing = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT vote FROM {$votes_t} WHERE target_type=%s AND target_id=%d AND user_id=%d",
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
    $row = $wpdb->get_row($wpdb->prepare("SELECT up_count, down_count, score FROM {$table} WHERE id=%d", $target_id), ARRAY_A);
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
    $author = (int) $wpdb->get_var($wpdb->prepare("SELECT author_user_id FROM {$table} WHERE id=%d", $target_id));
    if ($author <= 0 && !(int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id=%d", $target_id))) {
        wp_send_json_error(['message' => 'Missing target'], 404);
    }
    $uid = get_current_user_id();
    $react_t = hw_community_table('hw_community_reactions');
    $exists = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$react_t} WHERE target_type=%s AND target_id=%d AND user_id=%d AND emoji=%s",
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
    if (!in_array($target_type, ["topic", "reply"], true) || $target_id <= 0 || $reason === "") {
        wp_send_json_error(["message" => "Invalid report"], 400);
    }
    $table = hw_community_target_table($target_type);
    global $wpdb;
    if (!(int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id=%d", $target_id))) {
        wp_send_json_error(["message" => "Missing target"], 404);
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
    $author = (int) $wpdb->get_var($wpdb->prepare("SELECT author_user_id FROM {$table} WHERE id=%d", $target_id));
    $updated = $wpdb->update($table, ["status" => $status], ["id" => $target_id], ["%s"], ["%d"]);
    if ($updated === false) {
        wp_send_json_error(["message" => "Update failed"], 500);
    }
    if ($author > 0) {
        hw_community_recalc_user_reputation($author, $scope["scope_type"], $scope["scope_id"]);
    }
    wp_send_json_success(["ok" => true, "status" => $status]);
});

if (!function_exists("hw_profile_resolve_user_id")) {
    function hw_profile_resolve_user_id($atts = []) {
        $atts = (array) $atts;
        $uid = isset($atts["user"]) ? absint($atts["user"]) : 0;
        if ($uid <= 0 && isset($_GET["user"])) {
            $uid = absint($_GET["user"]);
        }
        if ($uid <= 0 && isset($_GET["author"])) {
            $by = get_user_by("slug", sanitize_title(wp_unslash((string) $_GET["author"])));
            if ($by) {
                $uid = (int) $by->ID;
            }
        }
        if ($uid <= 0) {
            $uid = get_current_user_id();
        }
        return $uid;
    }
}

if (!function_exists('hw_profile_get_bio')) {
    function hw_profile_get_bio($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return '';
        }
        return trim((string) get_user_meta($user_id, 'hw_profile_bio', true));
    }
}

if (!function_exists('hw_profile_shortcode')) {
    function hw_profile_shortcode($atts = []) {
        $atts = shortcode_atts(['user' => 0], (array) $atts, 'hearthwrite_profile');
        $uid = hw_profile_resolve_user_id($atts);
        if ($uid <= 0) {
            return '<p class="hw-community__hint">' . esc_html__('Log in to view your profile, or pass ?user=ID.', 'default') . '</p>';
        }
        $user = get_userdata($uid);
        if (!$user) {
            return '<p class="hw-community__hint">' . esc_html__('Profile not found.', 'default') . '</p>';
        }
        $total = hw_community_user_rep_total($uid);
        $breakdown = hw_community_user_rep_breakdown($uid, 20);
        $bio = hw_profile_get_bio($uid);
        $is_self = get_current_user_id() === $uid;
        $digest_on = $is_self && ((string) get_user_meta($uid, 'hw_email_community_digest', true) === '1');
        $nonce = wp_create_nonce('hw_story_nonce');
        ob_start();
        ?>
        <div class="hw-communities-hub hw-profile" data-hw-profile data-nonce="<?php echo esc_attr($nonce); ?>" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-self="<?php echo $is_self ? '1' : '0'; ?>">
            <div class="hw-profile__head">
                <?php echo get_avatar($uid, 96, '', $user->display_name, ['class' => 'hw-profile__avatar']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <div>
                    <h1 class="hw-profile__name"><?php echo esc_html($user->display_name); ?></h1>
                    <p class="hw-profile__total"><?php echo esc_html(sprintf(
                        /* translators: %d: Commons trust score */
                        __('Commons trust: %d', 'default'),
                        $total
                    )); ?></p>
                    <?php if ($bio !== '') : ?>
                        <p class="hw-profile__bio"><?php echo esc_html($bio); ?></p>
                    <?php elseif (!$is_self) : ?>
                        <p class="hw-community__hint"><?php echo esc_html__('No bio yet.', 'default'); ?></p>
                    <?php endif; ?>
                    <?php if ($is_self) : ?>
                        <p class="hw-community__hint"><?php echo esc_html__('Commons trust is how useful you are across Communities (review weight). It is not Dedication and not Fan Score.', 'default'); ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($is_self) : ?>
                <section class="hw-profile__edit">
                    <h2><?php echo esc_html__('About you', 'default'); ?></h2>
                    <form class="hw-profile__bio-form" data-hw-profile-bio>
                        <label><?php echo esc_html__('Bio', 'default'); ?>
                            <textarea name="bio" rows="4" maxlength="600" placeholder="<?php echo esc_attr__('A short note about what you read or write…', 'default'); ?>"><?php echo esc_textarea($bio); ?></textarea>
                        </label>
                        <label class="hw-profile__digest">
                            <input type="checkbox" name="digest" value="1" <?php checked($digest_on); ?> />
                            <?php echo esc_html__('Email me a weekly community digest', 'default'); ?>
                        </label>
                        <button type="submit"><?php echo esc_html__('Save profile', 'default'); ?></button>
                        <p class="hw-community__hint" data-hw-profile-msg hidden></p>
                    </form>
                </section>
            <?php endif; ?>

            <section class="hw-profile__communities">
                <h2><?php echo esc_html__('Commons trust by community', 'default'); ?></h2>
                <?php if (!$breakdown) : ?>
                    <p class="hw-community__empty"><?php echo esc_html__('No Commons trust yet — start a Community topic to build it.', 'default'); ?></p>
                <?php else : ?>
                    <ul class="hw-profile__rep-list">
                        <?php foreach ($breakdown as $row) : ?>
                            <li>
                                <a href="<?php echo esc_url($row['url']); ?>"><?php echo esc_html($row['label']); ?></a>
                                <strong><?php echo esc_html((string) (int) $row['score']); ?></strong>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>
        <?php if ($is_self) : ?>
        <script>
        (function () {
          var root = document.querySelector('[data-hw-profile][data-self="1"]');
          if (!root || root.getAttribute('data-bound') === '1') return;
          root.setAttribute('data-bound', '1');
          var form = root.querySelector('[data-hw-profile-bio]');
          if (!form) return;
          form.addEventListener('submit', function (e) {
            e.preventDefault();
            var fd = new FormData();
            fd.append('action', 'hw_profile_save');
            fd.append('nonce', root.getAttribute('data-nonce') || '');
            fd.append('bio', (form.querySelector('[name=bio]') || {}).value || '');
            fd.append('digest', form.querySelector('[name=digest]') && form.querySelector('[name=digest]').checked ? '1' : '0');
            fetch(root.getAttribute('data-ajax') || '/wp-admin/admin-ajax.php', {
              method: 'POST', credentials: 'same-origin', body: fd
            }).then(function (r) { return r.json(); }).then(function (json) {
              var msg = form.querySelector('[data-hw-profile-msg]');
              if (msg) {
                msg.hidden = false;
                msg.textContent = (json && json.success) ? 'Saved.' : ((json && json.data && json.data.message) || 'Save failed');
              }
              if (json && json.success) {
                var bioEl = root.querySelector('.hw-profile__bio');
                var bio = (form.querySelector('[name=bio]') || {}).value || '';
                if (bioEl) bioEl.textContent = bio;
                else if (bio) {
                  var total = root.querySelector('.hw-profile__total');
                  if (total) {
                    var p = document.createElement('p');
                    p.className = 'hw-profile__bio';
                    p.textContent = bio;
                    total.insertAdjacentElement('afterend', p);
                  }
                }
              }
            });
          });
        })();
        </script>
        <?php endif; ?>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_profile', 'hw_profile_shortcode');

if (!defined('HW_COMMUNITY_DIGEST_CRON')) {
    define('HW_COMMUNITY_DIGEST_CRON', 'hw_community_weekly_digest');
}

if (!function_exists('hw_community_schedule_digest_cron')) {
    function hw_community_schedule_digest_cron() {
        if (!wp_next_scheduled(HW_COMMUNITY_DIGEST_CRON)) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'hw_weekly', HW_COMMUNITY_DIGEST_CRON);
        }
    }
}
add_action('init', 'hw_community_schedule_digest_cron', 30);

add_filter('cron_schedules', static function ($schedules) {
    if (!isset($schedules['hw_weekly'])) {
        $schedules['hw_weekly'] = [
            'interval' => WEEK_IN_SECONDS,
            'display' => __('Once Weekly (Hearthwrite)', 'default'),
        ];
    }
    return $schedules;
});

if (!function_exists('hw_community_run_weekly_digest')) {
    /**
     * Opt-in weekly email: recent activity in communities the user participated in.
     */
    function hw_community_run_weekly_digest() {
        global $wpdb;
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) !== $topics_t) {
            return;
        }
        $since = gmdate('Y-m-d H:i:s', time() - WEEK_IN_SECONDS);
        $users = get_users([
            'meta_key' => 'hw_email_community_digest',
            'meta_value' => '1',
            'fields' => ['ID', 'user_email', 'display_name'],
            'number' => 200,
        ]);
        foreach ($users as $user) {
            $uid = (int) $user->ID;
            if (empty($user->user_email)) {
                continue;
            }
            $day_key = 'hw_email_cd_' . $uid . '_' . gmdate('oW');
            if (get_transient($day_key)) {
                continue;
            }
            $scopes = $wpdb->get_results($wpdb->prepare(
                "SELECT DISTINCT scope_type, scope_id FROM (
                    SELECT scope_type, scope_id FROM {$topics_t} WHERE author_user_id=%d
                    UNION
                    SELECT t.scope_type, t.scope_id FROM {$replies_t} r
                      INNER JOIN {$topics_t} t ON t.id=r.topic_id
                      WHERE r.author_user_id=%d
                ) s LIMIT 12",
                $uid,
                $uid
            ), ARRAY_A);
            if (!$scopes) {
                continue;
            }
            $lines = [];
            foreach ($scopes as $scope) {
                $stype = sanitize_key((string) $scope['scope_type']);
                $sid = (int) $scope['scope_id'];
                $count = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$topics_t}
                     WHERE scope_type=%s AND scope_id=%d AND last_activity_at >= %s AND status<>'hidden'",
                    $stype,
                    $sid,
                    $since
                ));
                if ($count <= 0) {
                    continue;
                }
                $label = hw_community_scope_label($stype, $sid);
                $url = hw_community_space_url($stype, $sid);
                $lines[] = sprintf('- %s: %d active topic(s) this week — %s', $label, $count, $url);
            }
            if (!$lines) {
                continue;
            }
            $subject = sprintf('[%s] Weekly community digest', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES));
            $body = "Hi {$user->display_name},\n\nHere's activity in communities you've joined:\n\n"
                . implode("\n", $lines)
                . "\n\nManage this email from your profile: " . home_url('/profile/') . "\n";
            wp_mail($user->user_email, $subject, $body);
            set_transient($day_key, 1, WEEK_IN_SECONDS);
        }
    }
}
add_action(HW_COMMUNITY_DIGEST_CRON, 'hw_community_run_weekly_digest');

if (!function_exists('hw_profile_ensure_page')) {
    function hw_profile_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option("hw_profile_page_id", 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === "publish") {
                return;
            }
        }
        $existing = get_page_by_path("profile", OBJECT, "page");
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== "publish") {
                wp_update_post(["ID" => $existing->ID, "post_status" => "publish"]);
            }
            if (!has_shortcode((string) $existing->post_content, "hearthwrite_profile")) {
                wp_update_post(["ID" => $existing->ID, "post_content" => "[hearthwrite_profile]"]);
            }
            update_option("hw_profile_page_id", $existing->ID);
            return;
        }
        $page_id = wp_insert_post([
            "post_title" => "Profile",
            "post_name" => "profile",
            "post_status" => "publish",
            "post_type" => "page",
            "post_content" => "[hearthwrite_profile]",
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option("hw_profile_page_id", (int) $page_id);
        }
    }
}
add_action("init", "hw_profile_ensure_page", 13);
