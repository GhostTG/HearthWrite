<?php
/**
 * Story + genre community data, AJAX, and shortcodes. Board HTML is HearthWriteCommunityRender.php.
 * Shortcodes: [hearthwrite_story_community], [hearthwrite_communities]
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_COMMUNITY_DB_VERSION')) {
    define('HW_COMMUNITY_DB_VERSION', '1.7.0');
}

if (!function_exists('hw_format_inline_spoilers_html')) {
    /**
     * Format ||spoiler|| and >!spoiler!< markers into click-to-reveal inline spoiler pills.
     *
     * @param string $text            Raw text or pre-escaped HTML.
     * @param bool   $already_escaped True when $text has already been passed through wp_kses_post() / esc_html().
     * @return string Safe HTML with click-to-reveal spoiler buttons.
     */
    function hw_format_inline_spoilers_html($text, $already_escaped = false) {
        $html = $already_escaped ? (string) $text : nl2br(esc_html((string) $text));
        if ($html === '' || (strpos($html, '||') === false && strpos($html, '!&lt;') === false && strpos($html, '!<') === false)) {
            return $html;
        }
        $wrap = static function (array $m) {
            $inner = trim((string) ($m[1] ?? ''));
            if ($inner === '') {
                return $m[0];
            }
            return '<button type="button" class="hw-spoiler-inline" data-hw-spoiler aria-expanded="false" aria-label="' . esc_attr__('Reveal spoiler', 'default') . '">'
                . '<span class="hw-spoiler-inline__text">' . $inner . '</span>'
                . '</button>';
        };
        // Discord-style ||spoiler||
        $html = (string) preg_replace_callback('/\|\|([^\|\r\n]{1,600}?)\|\|/u', $wrap, $html);
        // Escaped Markdown >!spoiler!< (&gt;!...!&lt;) and raw >!spoiler!<
        $html = (string) preg_replace_callback('/&gt;!([^<\r\n]{1,600}?)!&lt;/u', $wrap, $html);
        $html = (string) preg_replace_callback('/>!([^<\r\n]{1,600}?)!</u', $wrap, $html);
        return $html;
    }
}

if (!function_exists('hw_strip_inline_spoilers_preview')) {
    /**
     * Redact inline spoiler spans in short thread previews so list cards never leak plot twists.
     *
     * @param string $raw
     * @return string
     */
    function hw_strip_inline_spoilers_preview($raw) {
        $clean = (string) $raw;
        $clean = (string) preg_replace('/\|\|([^\|\r\n]{1,600}?)\|\|/u', '[Spoiler]', $clean);
        $clean = (string) preg_replace('/>!([^\r\n]{1,600}?)!</u', '[Spoiler]', $clean);
        return $clean;
    }
}

if (!function_exists('hw_community_table')) {
    function hw_community_table($suffix) {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }
}

if (!function_exists('hw_community_story_primary_genre_slug')) {
    /**
     * First genre term slug on a story (stable banner key).
     */
    function hw_community_story_primary_genre_slug($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !taxonomy_exists('genre')) {
            return '';
        }
        $terms = get_the_terms($story_id, 'genre');
        if (!$terms || is_wp_error($terms)) {
            return '';
        }
        $first = reset($terms);
        return $first && !empty($first->slug) ? sanitize_title((string) $first->slug) : '';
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
            topic_kind VARCHAR(32) NOT NULL DEFAULT 'discussion',
            spoiler_chapter INT UNSIGNED NOT NULL DEFAULT 0,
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
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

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
            $wpdb->prepare(
                "SELECT scope_type, scope_id, author_user_id AS user_id
                 FROM %i
                 WHERE author_user_id > 0 AND scope_type IN ('story','genre')
                 GROUP BY scope_type, scope_id, author_user_id",
                $topics
            ),
            ARRAY_A
        ) ?: [];
        // Reply authors.
        $reply_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT t.scope_type, t.scope_id, r.author_user_id AS user_id
                 FROM %i r
                 INNER JOIN %i t ON t.id = r.topic_id
                 WHERE r.author_user_id > 0 AND t.scope_type IN ('story','genre')
                 GROUP BY t.scope_type, t.scope_id, r.author_user_id",
                $replies,
                $topics
            ),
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
                "INSERT IGNORE INTO %i (scope_type, scope_id, user_id, joined_at) VALUES (%s,%d,%d,%s)",
                $members,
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
            $wpdb->prepare(
                "SELECT DISTINCT uid FROM (
                    SELECT author_user_id AS uid FROM %i WHERE author_user_id > 0
                    UNION
                    SELECT author_user_id AS uid FROM %i WHERE author_user_id > 0
                ) u",
                $topics_t,
                $replies_t
            )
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
        $space = isset($_GET['hw_space']) ? sanitize_key(wp_unslash((string) $_GET['hw_space'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        $is_communities_hub = false;
        // Story threads use HearthWriteStoryClayAbout.css (.hw-story-community).
        if (is_singular('page')) {
            $post = get_queried_object();
            if ($post instanceof WP_Post && (
                in_array($post->post_name, ['communities', 'profile', 'suggestions'], true)
                || has_shortcode((string) $post->post_content, 'hearthwrite_communities')
                || has_shortcode((string) $post->post_content, 'hearthwrite_story_community')
                || has_shortcode((string) $post->post_content, 'hearthwrite_suggestions')
                || has_shortcode((string) $post->post_content, 'hearthwrite_profile')
            )) {
                $load = true;
                $is_communities_hub = (
                    $post->post_name === 'communities'
                    || has_shortcode((string) $post->post_content, 'hearthwrite_communities')
                ) && $post->post_name !== 'profile'
                    && $post->post_name !== 'suggestions'
                    && !has_shortcode((string) $post->post_content, 'hearthwrite_profile')
                    && !has_shortcode((string) $post->post_content, 'hearthwrite_suggestions');
            }
        }
        if (!$load) {
            return;
        }
        if (
            (function_exists('hw_communities_react_shell_active') && hw_communities_react_shell_active())
            || (
                $is_communities_hub
                && $space === ''
                && function_exists('hw_communities_react_enabled')
                && hw_communities_react_enabled()
            )
        ) {
            return;
        }
        $css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteCommunity.css';
        if (!is_readable($css)) {
            return;
        }
        $deps = [];
        if (wp_style_is('kchw-hw-frontend-tokens', 'registered') || wp_style_is('kchw-hw-frontend-tokens', 'enqueued')) {
            $deps[] = 'kchw-hw-frontend-tokens';
        }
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
                $space = isset($_GET['hw_space']) ? sanitize_key(wp_unslash((string) $_GET['hw_space'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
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
        if ($scope_type === 'prompt_entry' && $scope_id > 0 && function_exists('hw_arena_get_submission')) {
            $sub = hw_arena_get_submission($scope_id);
            return $sub && (int) ($sub['user_id'] ?? 0) === $user_id;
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
            "SELECT COUNT(*) FROM %i WHERE target_type=%s AND target_id=%d AND vote=1",
            $votes_t,
            $target_type,
            $target_id
        ));
        $down = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE target_type=%s AND target_id=%d AND vote=-1",
            $votes_t,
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
        $author = (int) $wpdb->get_var($wpdb->prepare("SELECT author_user_id FROM %i WHERE id=%d", $table, $target_id));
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
            "SELECT emoji, COUNT(*) AS c FROM %i WHERE target_type=%s AND target_id=%d GROUP BY emoji",
            $t,
            $target_type,
            $target_id
        ), ARRAY_A) ?: [];
        $mine = [];
        if ($viewer_id > 0) {
            $mine = $wpdb->get_col($wpdb->prepare(
                "SELECT emoji FROM %i WHERE target_type=%s AND target_id=%d AND user_id=%d",
                $t,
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
            'SELECT vote FROM %i WHERE target_type=%s AND target_id=%d AND user_id=%d',
            hw_community_table('hw_community_votes'),
            sanitize_key((string) $target_type),
            (int) $target_id,
            (int) $user_id
        ));
        return (int) $v;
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
        if ($scope_type === 'global') {
            return __('Sitewide trust', 'default');
        }
        if ($scope_type === 'prompt_entry' && $scope_id > 0 && function_exists('hw_arena_get_submission')) {
            $sub = hw_arena_get_submission($scope_id);
            if ($sub) {
                $title = trim((string) ($sub['title'] ?? ''));
                return $title !== '' ? $title : __('Weekly Prompt response', 'default');
            }
            return __('Weekly Prompt response', 'default');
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
        if ($scope_type === 'prompt_entry' && $scope_id > 0 && function_exists('hw_arena_entry_url')) {
            return hw_arena_entry_url($scope_id);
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
            "SELECT id FROM %i WHERE scope_type=%s AND scope_id=%d AND user_id=%d LIMIT 1",
            $t,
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
            "SELECT COUNT(*) FROM %i WHERE scope_type=%s AND scope_id=%d",
            $t,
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
            "INSERT IGNORE INTO %i (scope_type, scope_id, user_id, joined_at) VALUES (%s,%d,%d,%s)",
            $t,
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
             FROM %i
             WHERE scope_type=%s AND scope_id=%d
             ORDER BY joined_at DESC, id DESC
             LIMIT %d OFFSET %d",
            $t,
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
            if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only($uid)) {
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
            "SELECT COALESCE(SUM(score),0) FROM %i WHERE scope_type=%s AND scope_id=%d",
            $t,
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
                "SELECT * FROM %i WHERE scope_type=%s AND scope_id=%d AND tag=%s ORDER BY last_activity_at DESC LIMIT %d",
                $t,
                $scope_type,
                $scope_id,
                $tag,
                $limit
            ), ARRAY_A);
        } elseif ($can_mod) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE scope_type=%s AND scope_id=%d ORDER BY (topic_kind='announcement') DESC, last_activity_at DESC LIMIT %d",
                $t,
                $scope_type,
                $scope_id,
                $limit
            ), ARRAY_A);
        } elseif ($tag !== '') {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i
                 WHERE scope_type=%s AND scope_id=%d AND tag=%s
                   AND (status='visible' OR status='' OR status IS NULL OR author_user_id=%d)
                 ORDER BY (topic_kind='announcement') DESC, last_activity_at DESC LIMIT %d",
                $t,
                $scope_type,
                $scope_id,
                $tag,
                $viewer,
                $limit
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i
                 WHERE scope_type=%s AND scope_id=%d
                   AND (status='visible' OR status='' OR status IS NULL OR author_user_id=%d)
                 ORDER BY (topic_kind='announcement') DESC, last_activity_at DESC LIMIT %d",
                $t,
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
            $spoiler_ch = isset($row['spoiler_chapter']) ? max(0, (int) $row['spoiler_chapter']) : 0;
            if ($spoiler_ch === 0 && preg_match('/\b(?:ch(?:apter)?\.?\s*)(\d{1,4})\b/i', (string) ($row['title'] ?? ''), $ch_m)) {
                if ($row_tag === 'spoiler' || stripos((string) ($row['title'] ?? ''), 'spoiler') !== false) {
                    $spoiler_ch = (int) $ch_m[1];
                }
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
                'topic_kind' => sanitize_key((string) ($row['topic_kind'] ?? 'discussion')),
                'tag' => $row_tag,
                'tag_label' => $row_tag !== '' ? (string) ($catalog[$row_tag] ?? $row_tag) : '',
                'spoiler_chapter' => $spoiler_ch,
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
                "SELECT * FROM %i WHERE topic_id=%d ORDER BY created_at ASC LIMIT %d",
                $t,
                $topic_id,
                $limit
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i
                 WHERE topic_id=%d
                   AND (status='visible' OR status='' OR status IS NULL OR author_user_id=%d)
                 ORDER BY created_at ASC LIMIT %d",
                $t,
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


if (!function_exists('hw_community_get_topic')) {
    function hw_community_get_topic($topic_id) {
        global $wpdb;
        $topic_id = (int) $topic_id;
        $t = hw_community_table('hw_community_topics');
        if ($topic_id <= 0) {
            return null;
        }
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d", $t, $topic_id), ARRAY_A);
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
            "SELECT COUNT(*) FROM %i
             WHERE scope_type=%s AND scope_id=%d AND status='visible' AND created_at >= %s",
            $topics_t,
            $scope_type,
            $scope_id,
            $since_local
        ));
        $replies_week = 0;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $replies_t)) === $replies_t) {
            $replies_week = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM %i r
                 INNER JOIN %i t ON t.id = r.topic_id
                 WHERE t.scope_type=%s AND t.scope_id=%d AND t.status='visible'
                   AND r.status='visible' AND r.created_at >= %s",
                $replies_t,
                $topics_t,
                $scope_type,
                $scope_id,
                $since_local
            ));
        }

        $hot_row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, title, reply_count, score, last_activity_at
             FROM %i
             WHERE scope_type=%s AND scope_id=%d AND status='visible'
               AND last_activity_at >= %s
             ORDER BY reply_count DESC, score DESC, last_activity_at DESC
             LIMIT 1",
            $topics_t,
            $scope_type,
            $scope_id,
            $since_local
        ), ARRAY_A);
        if (!$hot_row) {
            $hot_row = $wpdb->get_row($wpdb->prepare(
                "SELECT id, title, reply_count, score, last_activity_at
                 FROM %i
                 WHERE scope_type=%s AND scope_id=%d AND status='visible'
                 ORDER BY reply_count DESC, score DESC, last_activity_at DESC
                 LIMIT 1",
                $topics_t,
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


function hw_community_load_php_render() {
    static $loaded = false;
    if ($loaded || function_exists('hw_community_render_topics_panel')) {
        $loaded = true;
        return;
    }
    $path = __DIR__ . '/HearthWriteCommunityRender.php';
    if (is_readable($path)) {
        require_once $path;
    }
    $loaded = true;
}

function hw_community_request_needs_render() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param for lazy render loading.
    if (!empty($_GET['hw_space'])) {
        return true;
    }
    $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    if ($uri === '') {
        return false;
    }
    $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
    $path = '/' . trim($path, '/') . '/';
    return (bool) (preg_match('#/story/#i', $path) || preg_match('#/suggestions/#i', $path));
}

if (hw_community_request_needs_render()) {
    hw_community_load_php_render();
}

add_action('wp', static function () {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param for lazy render loading.
    if (!empty($_GET['hw_space']) || is_singular('story')) {
        hw_community_load_php_render();
        return;
    }
    if (!is_singular('page')) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    $name = (string) $post->post_name;
    $content = (string) $post->post_content;
    if ($name === 'suggestions' || has_shortcode($content, 'hearthwrite_suggestions')) {
        hw_community_load_php_render();
    }
}, 0);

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
        hw_community_load_php_render();
        if (!function_exists('hw_community_render_topics_panel')) {
            return '<p>' . esc_html__('Story community unavailable.', 'default') . '</p>';
        }
        return hw_community_render_topics_panel('story', $story_id, ['compact' => ((string) $atts['compact'] === '1')]);
    }
}
add_shortcode('hearthwrite_story_community', 'hw_story_community_shortcode');

if (!function_exists('hw_communities_hub_shortcode')) {
    function hw_communities_hub_shortcode() {
        $space = isset($_GET['hw_space']) ? sanitize_key(wp_unslash((string) $_GET['hw_space'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        $space_id = isset($_GET['hw_space_id']) ? absint(wp_unslash((string) $_GET['hw_space_id'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.

        if (($space === 'story' || $space === 'genre') && $space_id > 0) {
            hw_community_load_php_render();
            if (function_exists('hw_community_render_topics_panel')) {
                return hw_community_render_topics_panel($space, $space_id, ['compact' => false]);
            }
            return '<p>' . esc_html__('Community room unavailable.', 'default') . '</p>';
        }

        if (function_exists('hw_communities_react_enabled') && hw_communities_react_enabled()) {
            if (function_exists('hw_communities_prepare_react_island_assets')) {
                hw_communities_prepare_react_island_assets();
            }
            if (function_exists('hw_communities_render_react_island_markup')) {
                return hw_communities_render_react_island_markup();
            }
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
    $space = isset($_GET['hw_space']) ? sanitize_key(wp_unslash((string) $_GET['hw_space'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
    $space_id = isset($_GET['hw_space_id']) ? absint(wp_unslash((string) $_GET['hw_space_id'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
    if (($space === 'story' || $space === 'genre') && $space_id > 0) {
        $classes[] = 'hw-space-board';
        $classes[] = 'hw-hide-entry-title';
        if ($space === 'story') {
            $classes[] = 'hw-community-story-space';
        }
        return $classes;
    }
    $classes[] = 'hw-communities-page';
    $classes[] = 'hw-communities-commons';
    $classes[] = 'hw-hide-entry-title';
    return $classes;
});

if (!function_exists('hw_communities_is_page')) {
    function hw_communities_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        if ($post->post_name === 'communities') {
            return true;
        }
        return has_shortcode((string) $post->post_content, 'hearthwrite_communities');
    }
}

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


// hearthwrite_profile shortcode: HearthWriteProfile.php (RPG profile) — do not register here.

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
        $digest_args = [
            'meta_key' => 'hw_email_community_digest',
            'meta_value' => '1',
            'fields' => ['ID', 'user_email', 'display_name'],
            'number' => 200,
        ];
        if (function_exists('hw_account_member_user_query_args')) {
            $digest_args = hw_account_member_user_query_args($digest_args);
        }
        $users = get_users($digest_args);
        foreach ($users as $user) {
            $uid = (int) $user->ID;
            if (empty($user->user_email)) {
                continue;
            }
            if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only($uid)) {
                continue;
            }
            if (function_exists('hw_account_is_paused') && hw_account_is_paused($uid)) {
                continue;
            }
            if (function_exists('hw_account_status') && hw_account_status($uid) === 'pending_delete') {
                continue;
            }
            $day_key = 'hw_email_cd_' . $uid . '_' . gmdate('oW');
            if (get_transient($day_key)) {
                continue;
            }
            $scopes = $wpdb->get_results($wpdb->prepare(
                "SELECT DISTINCT scope_type, scope_id FROM (
                    SELECT scope_type, scope_id FROM %i WHERE author_user_id=%d
                    UNION
                    SELECT t.scope_type, t.scope_id FROM %i r
                      INNER JOIN %i t ON t.id=r.topic_id
                      WHERE r.author_user_id=%d
                ) s LIMIT 12",
                $topics_t,
                $uid,
                $replies_t,
                $topics_t,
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
                    "SELECT COUNT(*) FROM %i
                     WHERE scope_type=%s AND scope_id=%d AND last_activity_at >= %s AND status<>'hidden'",
                    $topics_t,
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
