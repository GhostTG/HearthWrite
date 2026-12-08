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
     *
     * @return array{topics:int,replies:int,open_reports:int,last_activity:string,url:string}
     */
    function hw_ad_community_story_stats($story_id) {
        global $wpdb;
        $story_id = absint($story_id);
        $empty = [
            'topics' => 0,
            'replies' => 0,
            'open_reports' => 0,
            'last_activity' => '',
            'url' => function_exists('hw_community_space_url') ? hw_community_space_url('story', $story_id) : '',
        ];
        if ($story_id <= 0 || !function_exists('hw_community_table')) {
            return $empty;
        }
        $topics_t = hw_community_table('hw_community_topics');
        $replies_t = hw_community_table('hw_community_replies');
        $reports_t = hw_community_table('hw_community_reports');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) !== $topics_t) {
            return $empty;
        }

        $topics = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$topics_t} WHERE scope_type='story' AND scope_id=%d AND status='visible'",
            $story_id
        ));
        $replies = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$replies_t} r
             INNER JOIN {$topics_t} t ON t.id = r.topic_id
             WHERE t.scope_type='story' AND t.scope_id=%d AND r.status='visible'",
            $story_id
        ));
        $last = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(last_activity_at) FROM {$topics_t} WHERE scope_type='story' AND scope_id=%d",
            $story_id
        ));
        $open_reports = 0;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $reports_t)) === $reports_t) {
            $open_reports = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$reports_t} r
                 LEFT JOIN {$topics_t} t ON r.target_type='topic' AND r.target_id=t.id
                 LEFT JOIN {$replies_t} p ON r.target_type='reply' AND r.target_id=p.id
                 LEFT JOIN {$topics_t} tp ON p.topic_id=tp.id
                 WHERE r.status='open'
                   AND (
                     (t.scope_type='story' AND t.scope_id=%d)
                     OR (tp.scope_type='story' AND tp.scope_id=%d)
                   )",
                $story_id,
                $story_id
            ));
        }

        return [
            'topics' => $topics,
            'replies' => $replies,
            'open_reports' => $open_reports,
            'last_activity' => $last,
            'url' => $empty['url'],
        ];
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
                "SELECT r.* FROM {$reports_t} r WHERE r.status='open' ORDER BY r.created_at DESC LIMIT %d",
                $limit
            ), ARRAY_A);
        } else {
            $in = implode(',', array_map('intval', $story_ids));
            $art_join = '';
            $art_where = '';
            if (function_exists('hw_story_art_table')) {
                $art_t = hw_story_art_table('hw_story_art_tab');
                $art_sub_t = hw_story_art_table('hw_art_submissions');
                $art_join = "LEFT JOIN {$art_t} a ON r.target_type='story_art' AND r.target_id=a.id
                 LEFT JOIN {$art_sub_t} asub ON r.target_type='art_sub' AND r.target_id=asub.id";
                $art_where = " OR (a.story_id IN ({$in})) OR (asub.story_id IN ({$in}))";
            }
            $rows = $wpdb->get_results(
                "SELECT r.* FROM {$reports_t} r
                 LEFT JOIN {$topics_t} t ON r.target_type='topic' AND r.target_id=t.id
                 LEFT JOIN {$replies_t} p ON r.target_type='reply' AND r.target_id=p.id
                 LEFT JOIN {$topics_t} tp ON p.topic_id=tp.id
                 {$art_join}
                 WHERE r.status='open'
                   AND (
                     (t.scope_type='story' AND t.scope_id IN ({$in}))
                     OR (tp.scope_type='story' AND tp.scope_id IN ({$in}))
                     {$art_where}
                   )
                 ORDER BY r.created_at DESC
                 LIMIT {$limit}",
                ARRAY_A
            );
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
                    "SELECT body, topic_id FROM {$replies_t} WHERE id=%d",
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
        $in = implode(',', $story_ids);
        $since = date('Y-m-d H:i:s', current_time('timestamp') - (14 * DAY_IN_SECONDS));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs sanitized via absint.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, scope_id, title, reply_count, score, last_activity_at
                 FROM {$topics_t}
                 WHERE scope_type='story' AND scope_id IN ({$in}) AND status='visible'
                   AND last_activity_at >= %s
                 ORDER BY reply_count DESC, score DESC, last_activity_at DESC
                 LIMIT %d",
                $since,
                $limit
            ),
            ARRAY_A
        );
        if (!$rows) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results(
                "SELECT id, scope_id, title, reply_count, score, last_activity_at
                 FROM {$topics_t}
                 WHERE scope_type='story' AND scope_id IN ({$in}) AND status='visible'
                 ORDER BY reply_count DESC, score DESC, last_activity_at DESC
                 LIMIT {$limit}",
                ARRAY_A
            );
        }
        $out = [];
        foreach ($rows ?: [] as $row) {
            $sid = (int) ($row['scope_id'] ?? 0);
            $tid = (int) ($row['id'] ?? 0);
            $out[] = [
                'id' => $tid,
                'story_id' => $sid,
                'story_title' => get_the_title($sid),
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
        $in = implode(',', $story_ids);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            "SELECT id, scope_id, title, reply_count, last_activity_at
             FROM {$topics_t}
             WHERE scope_type='story' AND scope_id IN ({$in}) AND status='visible'
               AND reply_count = 0
             ORDER BY last_activity_at DESC
             LIMIT {$limit}",
            ARRAY_A
        );
        $out = [];
        foreach ($rows ?: [] as $row) {
            $sid = (int) ($row['scope_id'] ?? 0);
            $tid = (int) ($row['id'] ?? 0);
            $out[] = [
                'id' => $tid,
                'story_id' => $sid,
                'story_title' => get_the_title($sid),
                'title' => (string) ($row['title'] ?? ''),
                'reply_count' => 0,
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
                "SELECT id, slug, name, member_count FROM {$table}
                 WHERE owner_id = %d AND status = 'active'
                 ORDER BY updated_at DESC, id DESC
                 LIMIT %d",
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

if (!function_exists('hw_author_dashboard_render_community')) {
    function hw_author_dashboard_render_community($user_id) {
        $user_id = (int) $user_id;
        $focus_story = isset($_GET['story_id']) ? absint($_GET['story_id']) : 0;
        $story_ids = hw_ad_community_author_story_ids($user_id);
        if ($focus_story > 0 && !in_array($focus_story, $story_ids, true) && !current_user_can('edit_post', $focus_story)) {
            $focus_story = 0;
        }
        $reports = hw_ad_community_list_open_reports($user_id, 40, $focus_story);
        $pulse_story_ids = $focus_story > 0 ? [$focus_story] : $story_ids;
        $hot_topics = hw_ad_community_hot_topics($pulse_story_ids, 5);
        $unanswered_topics = hw_ad_community_unanswered_topics($pulse_story_ids, 5);
        $nonce = wp_create_nonce('hw_ad_community');
        $ajax = admin_url('admin-ajax.php');
        $all_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('community')
            : home_url('/studio/?hw_dashboard=community');
        $communities_hub = home_url('/communities/');
        $communities_mine = add_query_arg('tab', 'mine', $communities_hub);
        $owned_communities = hw_ad_community_list_owned_social($user_id, 12);
        $react_communities = !function_exists('hw_communities_react_enabled') || hw_communities_react_enabled();

        $total_topics = 0;
        $total_replies = 0;
        $total_open = 0;
        $cards = [];
        foreach ($story_ids as $sid) {
            $stats = hw_ad_community_story_stats($sid);
            $total_topics += (int) $stats['topics'];
            $total_replies += (int) $stats['replies'];
            $total_open += (int) $stats['open_reports'];
            $cover = function_exists('hw_ad_resolve_story_cover') ? hw_ad_resolve_story_cover($sid) : [];
            $room_url = '';
            if ($react_communities && function_exists('kchw_hw_load_social_v2')) {
                kchw_hw_load_social_v2();
            }
            if ($react_communities && function_exists('hw_social_story_community_id') && function_exists('hw_social_community_get')) {
                $linked = hw_social_story_community_id($sid);
                if ($linked > 0) {
                    $row = hw_social_community_get($linked);
                    if ($row) {
                        $dto = hw_social_community_dto($row, $user_id);
                        $room_url = (string) ($dto['url'] ?? '');
                    }
                }
            }
            $cards[] = [
                'id' => $sid,
                'title' => get_the_title($sid),
                'cover' => (string) ($cover['url'] ?? ''),
                'stats' => $stats,
                'focus_url' => add_query_arg('story_id', $sid, $all_url),
                'manage_url' => function_exists('hw_author_dashboard_panel_url')
                    ? hw_author_dashboard_panel_url('manage', ['story_id' => $sid])
                    : add_query_arg(['hw_dashboard' => 'manage', 'story_id' => $sid], home_url('/studio/')),
                'room_url' => $room_url,
            ];
        }

        ob_start();
        ?>
        <section class="hw-ad-community" data-hw-ad-community data-nonce="<?php echo esc_attr($nonce); ?>" data-social-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>" data-ajax="<?php echo esc_url($ajax); ?>">
            <header class="hw-ad-community__head">
                <div>
                    <h1><?php echo esc_html__('Community Studio', 'default'); ?></h1>
                    <p>
                        <?php echo esc_html__('Tend your Communities rooms (posts & members) and each story’s discussion board (topics & reports).', 'default'); ?>
                        <?php if (function_exists('hw_guidebook_learn_more_link')) : ?>
                            <?php echo hw_guidebook_learn_more_link('community-features', __('Guidebook', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="hw-ad-community__head-actions" data-hw-studio-actions>
                    <a class="hw-ad-community-btn hw-ad-community-btn--primary" href="<?php echo esc_url($communities_hub); ?>">
                        <?php echo esc_html__('Open Communities', 'default'); ?>
                    </a>
                    <?php if ($react_communities) : ?>
                        <a class="hw-ad-community-btn" href="<?php echo esc_url($communities_mine); ?>">
                            <?php echo esc_html__('My Communities', 'default'); ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($focus_story > 0) : ?>
                        <a class="hw-ad-community__all-link" href="<?php echo esc_url($all_url); ?>"><?php echo esc_html__('All stories', 'default'); ?></a>
                    <?php endif; ?>
                </div>
            </header>

            <section class="hw-ad-community__social" aria-labelledby="hw-ad-community-social-title" data-hw-ad-community-social>
                <div class="hw-ad-community__social-head">
                    <div>
                        <h2 id="hw-ad-community-social-title"><?php echo esc_html__('Communities', 'default'); ?></h2>
                        <p><?php echo esc_html__('Create and open shared rooms on /communities/ — posts, members, and invites live there.', 'default'); ?></p>
                    </div>
                    <a class="hw-ad-community-btn" href="<?php echo esc_url($communities_hub); ?>">
                        <?php echo esc_html__('Browse hub', 'default'); ?>
                    </a>
                </div>

                <form class="hw-ad-community__create" data-hw-ad-community-create>
                    <h3><?php echo esc_html__('Create a community', 'default'); ?></h3>
                    <label class="hw-ad-community__create-field">
                        <span><?php echo esc_html__('Name', 'default'); ?></span>
                        <input type="text" name="name" maxlength="80" required placeholder="<?php echo esc_attr__('e.g. Emberwright critique circle', 'default'); ?>" />
                    </label>
                    <label class="hw-ad-community__create-field">
                        <span><?php echo esc_html__('Description', 'default'); ?></span>
                        <textarea name="description" rows="2" maxlength="400" placeholder="<?php echo esc_attr__('What is this room for?', 'default'); ?>"></textarea>
                    </label>
                    <div class="hw-ad-community__create-actions">
                        <button type="submit" class="hw-ad-community-btn hw-ad-community-btn--primary"><?php echo esc_html__('Create & open', 'default'); ?></button>
                        <p class="hw-ad-community__create-status is-hidden" data-hw-ad-community-create-status role="status"></p>
                    </div>
                </form>

                <?php if (!$owned_communities) : ?>
                    <p class="hw-ad-community__empty">
                        <?php echo esc_html__('No owned Community rooms yet — create one above, or open a story room below.', 'default'); ?>
                    </p>
                <?php else : ?>
                    <ul class="hw-ad-community__social-list">
                        <?php foreach ($owned_communities as $community) : ?>
                            <li>
                                <a href="<?php echo esc_url((string) $community['url']); ?>">
                                    <strong><?php echo esc_html((string) $community['name']); ?></strong>
                                    <span><?php echo esc_html(sprintf(
                                        /* translators: %s: member count */
                                        _n('%s member', '%s members', (int) $community['member_count'], 'default'),
                                        number_format_i18n((int) $community['member_count'])
                                    )); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <div class="hw-ad-community__summary" role="list">
                <article class="hw-ad-community__stat" role="listitem">
                    <span class="hw-ad-community__stat-label"><?php echo esc_html__('Story boards', 'default'); ?></span>
                    <strong class="hw-ad-community__stat-value"><?php echo esc_html(number_format_i18n(count($story_ids))); ?></strong>
                    <span class="hw-ad-community__stat-bar" aria-hidden="true"><i style="--hw-stat: 100%"></i></span>
                </article>
                <article class="hw-ad-community__stat" role="listitem">
                    <span class="hw-ad-community__stat-label"><?php echo esc_html__('Topics', 'default'); ?></span>
                    <strong class="hw-ad-community__stat-value"><?php echo esc_html(number_format_i18n($total_topics)); ?></strong>
                    <span class="hw-ad-community__stat-bar" aria-hidden="true"><i style="--hw-stat: <?php echo esc_attr((string) min(100, max(8, $total_topics > 0 ? 40 + min(60, $total_topics * 4) : 8))); ?>%"></i></span>
                </article>
                <article class="hw-ad-community__stat" role="listitem">
                    <span class="hw-ad-community__stat-label"><?php echo esc_html__('Replies', 'default'); ?></span>
                    <strong class="hw-ad-community__stat-value"><?php echo esc_html(number_format_i18n($total_replies)); ?></strong>
                    <span class="hw-ad-community__stat-bar" aria-hidden="true"><i style="--hw-stat: <?php echo esc_attr((string) min(100, max(8, $total_replies > 0 ? 40 + min(60, $total_replies * 2) : 8))); ?>%"></i></span>
                </article>
                <article class="hw-ad-community__stat<?php echo $total_open > 0 ? ' is-alert' : ''; ?>" role="listitem">
                    <span class="hw-ad-community__stat-label"><?php echo esc_html__('Open reports', 'default'); ?></span>
                    <strong class="hw-ad-community__stat-value"><?php echo esc_html(number_format_i18n($total_open)); ?></strong>
                    <span class="hw-ad-community__stat-bar" aria-hidden="true"><i style="--hw-stat: <?php echo esc_attr((string) min(100, max(8, $total_open > 0 ? 35 + min(65, $total_open * 15) : 8))); ?>%"></i></span>
                </article>
            </div>

            <div class="hw-ad-community__boards-head">
                <h2><?php echo esc_html__('Story discussion boards', 'default'); ?></h2>
                <p><?php echo esc_html__('Per-story topic forums (General, Feedback, Spoilers…). Separate from Communities rooms.', 'default'); ?></p>
            </div>

            <div class="hw-ad-community__grid">
                <?php if (!$cards) : ?>
                    <p class="hw-ad-community__empty"><?php echo esc_html__('Publish a story to unlock its discussion board.', 'default'); ?></p>
                <?php else : ?>
                    <?php foreach ($cards as $card) :
                        $is_focus = $focus_story > 0 && (int) $card['id'] === $focus_story;
                        if ($focus_story > 0 && !$is_focus) {
                            continue;
                        }
                        $st = $card['stats'];
                        if ($st['last_activity'] !== '') {
                            $ts = strtotime($st['last_activity']);
                            $last = $ts
                                ? sprintf(
                                    /* translators: %s: relative time */
                                    __('Active %s ago', 'default'),
                                    human_time_diff($ts, current_time('timestamp'))
                                )
                                : __('No activity yet', 'default');
                        } else {
                            $last = __('No activity yet', 'default');
                        }
                        ?>
                        <article class="hw-ad-community-card<?php echo $is_focus ? ' is-focus' : ''; ?>">
                            <div class="hw-ad-community-card__media">
                                <?php if ($card['cover'] !== '') : ?>
                                    <img src="<?php echo esc_url($card['cover']); ?>" alt="" loading="lazy" width="160" height="220" />
                                <?php else : ?>
                                    <span class="hw-ad-community-card__ph" aria-hidden="true">
                                        <?php echo function_exists('hw_author_dashboard_icon') ? hw_author_dashboard_icon('book') : ''; // phpcs:ignore ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="hw-ad-community-card__body">
                                <h2 class="hw-ad-community-card__title"><?php echo esc_html($card['title']); ?></h2>
                                <p class="hw-ad-community-card__last">
                                    <span class="hw-ad-community-card__last-label"><?php esc_html_e('Last activity', 'default'); ?></span>
                                    <span class="hw-ad-community-card__last-value"><?php echo esc_html($last); ?></span>
                                </p>
                                <ul class="hw-ad-community-card__stats" aria-label="<?php esc_attr_e('Discussion board stats', 'default'); ?>">
                                    <li>
                                        <strong><?php echo esc_html(number_format_i18n((int) $st['topics'])); ?></strong>
                                        <span><?php echo esc_html__('Topics', 'default'); ?></span>
                                    </li>
                                    <li>
                                        <strong><?php echo esc_html(number_format_i18n((int) $st['replies'])); ?></strong>
                                        <span><?php echo esc_html__('Replies', 'default'); ?></span>
                                    </li>
                                    <li class="<?php echo ((int) $st['open_reports'] > 0) ? 'is-alert' : ''; ?>">
                                        <strong><?php echo esc_html(number_format_i18n((int) $st['open_reports'])); ?></strong>
                                        <span><?php echo esc_html__('Reports', 'default'); ?></span>
                                    </li>
                                </ul>
                                <div class="hw-ad-community-card__actions">
                                    <?php if ($react_communities) : ?>
                                        <?php if ($card['room_url'] !== '') : ?>
                                            <a class="hw-ad-community-btn hw-ad-community-btn--primary" href="<?php echo esc_url($card['room_url']); ?>"><?php echo esc_html__('Open Communities room', 'default'); ?></a>
                                        <?php else : ?>
                                            <button type="button" class="hw-ad-community-btn hw-ad-community-btn--primary" data-hw-ad-open-story-room="<?php echo esc_attr((string) (int) $card['id']); ?>">
                                                <?php echo esc_html__('Open Communities room', 'default'); ?>
                                            </button>
                                        <?php endif; ?>
                                        <a class="hw-ad-community-btn" href="<?php echo esc_url($st['url']); ?>"><?php echo esc_html__('Topic board', 'default'); ?></a>
                                    <?php else : ?>
                                        <a class="hw-ad-community-btn hw-ad-community-btn--primary" href="<?php echo esc_url($st['url']); ?>"><?php echo esc_html__('Open discussion board', 'default'); ?></a>
                                    <?php endif; ?>
                                    <a class="hw-ad-community-btn" href="<?php echo esc_url($card['manage_url']); ?>"><?php echo esc_html__('Manage story', 'default'); ?></a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="hw-ad-community__pulse-panel">
                <div class="hw-ad-community__pulse-head">
                    <h2><?php echo esc_html__('Story board pulse', 'default'); ?></h2>
                    <p><?php echo esc_html__('Heat on per-story discussion topics — hottest threads and topics still waiting on a reply.', 'default'); ?></p>
                </div>
                <div class="hw-ad-community__pulse-grid">
                    <section class="hw-ad-community__pulse-col" aria-labelledby="hw-ad-community-hot-title">
                        <h3 id="hw-ad-community-hot-title"><?php echo esc_html__('Hottest topics', 'default'); ?></h3>
                        <?php if (!$hot_topics) : ?>
                            <p class="hw-ad-community__empty"><?php echo esc_html__('No recent topic heat yet.', 'default'); ?></p>
                        <?php else : ?>
                            <ul class="hw-ad-community__pulse-list">
                                <?php foreach ($hot_topics as $topic) : ?>
                                    <li>
                                        <a href="<?php echo esc_url((string) $topic['url']); ?>"><?php echo esc_html((string) $topic['title']); ?></a>
                                        <span>
                                            <?php echo esc_html((string) $topic['story_title']); ?>
                                            · <?php echo esc_html(sprintf(_n('%d reply', '%d replies', (int) $topic['reply_count'], 'default'), (int) $topic['reply_count'])); ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                    <section class="hw-ad-community__pulse-col" aria-labelledby="hw-ad-community-unanswered-title">
                        <h3 id="hw-ad-community-unanswered-title"><?php echo esc_html__('Unanswered topics', 'default'); ?></h3>
                        <?php if (!$unanswered_topics) : ?>
                            <p class="hw-ad-community__empty"><?php echo esc_html__('Every open topic has at least one reply.', 'default'); ?></p>
                        <?php else : ?>
                            <ul class="hw-ad-community__pulse-list">
                                <?php foreach ($unanswered_topics as $topic) : ?>
                                    <li>
                                        <a href="<?php echo esc_url((string) $topic['url']); ?>"><?php echo esc_html((string) $topic['title']); ?></a>
                                        <span><?php echo esc_html((string) $topic['story_title']); ?> · <?php echo esc_html__('0 replies', 'default'); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                </div>
            </div>

            <div class="hw-ad-community__reports-panel">
                <h2><?php echo esc_html($focus_story > 0 ? __('Reports for this story', 'default') : __('Open reports', 'default')); ?></h2>
                <p class="hw-ad-community__reports-lede"><?php echo esc_html__('Risk queue — hide & resolve or dismiss after you review the thread.', 'default'); ?></p>
                <?php if (!$reports) : ?>
                    <p class="hw-ad-community__empty"><?php echo esc_html__('No open reports for your communities.', 'default'); ?></p>
                <?php else : ?>
                    <ul class="hw-ad-community__reports">
                        <?php foreach ($reports as $report) : ?>
                            <li class="hw-ad-community__report" data-report-id="<?php echo esc_attr((string) $report['id']); ?>">
                                <div>
                                    <strong><?php echo esc_html($report['scope_label'] !== '' ? $report['scope_label'] : __('Community', 'default')); ?></strong>
                                    · <?php echo esc_html(ucfirst($report['target_type'])); ?>
                                    <?php if ($report['title'] !== '') : ?>
                                        · <?php echo esc_html($report['title']); ?>
                                    <?php endif; ?>
                                    <p><?php echo esc_html($report['excerpt']); ?></p>
                                    <p class="hw-ad-community__muted">
                                        <?php echo esc_html(sprintf(__('Reason: %s', 'default'), $report['reason'])); ?>
                                        · <?php echo esc_html($report['reporter_name']); ?>
                                        · <?php echo esc_html($report['created_at']); ?>
                                    </p>
                                </div>
                                <div class="hw-ad-community__report-actions">
                                    <?php if ($report['url'] !== '') : ?>
                                        <a class="hw-ad-community-btn" href="<?php echo esc_url($report['url']); ?>"><?php echo esc_html__('Open', 'default'); ?></a>
                                    <?php endif; ?>
                                    <button type="button" class="hw-ad-community-btn hw-ad-community-btn--primary" data-hw-ad-report-resolve data-report-id="<?php echo esc_attr((string) $report['id']); ?>" data-target-type="<?php echo esc_attr($report['target_type']); ?>" data-target-id="<?php echo esc_attr((string) $report['target_id']); ?>">
                                        <?php echo esc_html__('Hide & resolve', 'default'); ?>
                                    </button>
                                    <button type="button" class="hw-ad-community-btn" data-hw-ad-report-dismiss data-report-id="<?php echo esc_attr((string) $report['id']); ?>">
                                        <?php echo esc_html__('Dismiss', 'default'); ?>
                                    </button>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
        <script>
        (function () {
          var root = document.querySelector('[data-hw-ad-community]');
          if (!root || root.getAttribute('data-bound') === '1') return;
          root.setAttribute('data-bound', '1');
          var ajax = root.getAttribute('data-ajax') || '';
          var nonce = root.getAttribute('data-nonce') || '';
          var socialNonce = root.getAttribute('data-social-nonce') || '';
          function post(action, fields, useSocialNonce) {
            var fd = new FormData();
            fd.append('action', action);
            fd.append('nonce', useSocialNonce ? socialNonce : nonce);
            Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
            return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
          }
          var createForm = root.querySelector('[data-hw-ad-community-create]');
          if (createForm) {
            createForm.addEventListener('submit', function (e) {
              e.preventDefault();
              var status = createForm.querySelector('[data-hw-ad-community-create-status]');
              var btn = createForm.querySelector('[type="submit"]');
              var nameEl = createForm.querySelector('[name="name"]');
              var descEl = createForm.querySelector('[name="description"]');
              var name = nameEl ? (nameEl.value || '').trim() : '';
              if (name.length < 3) {
                if (status) {
                  status.textContent = 'Name must be at least 3 characters.';
                  status.classList.remove('is-hidden');
                }
                return;
              }
              if (btn) btn.disabled = true;
              if (status) {
                status.textContent = 'Creating…';
                status.classList.remove('is-hidden');
              }
              post('hw_social_community_create', {
                name: name,
                description: descEl ? (descEl.value || '') : '',
                category_key: 'writing'
              }, true).then(function (json) {
                if (!json || !json.success) {
                  if (btn) btn.disabled = false;
                  if (status) status.textContent = (json && json.data && json.data.message) || 'Could not create community.';
                  return;
                }
                var url = json.data && json.data.community && json.data.community.url;
                if (url) {
                  window.location.href = url;
                  return;
                }
                window.location.href = '<?php echo esc_js($communities_hub); ?>';
              }).catch(function () {
                if (btn) btn.disabled = false;
                if (status) status.textContent = 'Network error.';
              });
            });
          }
          root.addEventListener('click', function (e) {
            var openRoom = e.target.closest('[data-hw-ad-open-story-room]');
            if (openRoom && root.contains(openRoom)) {
              e.preventDefault();
              openRoom.disabled = true;
              post('hw_ad_community_open_story_room', {
                story_id: openRoom.getAttribute('data-hw-ad-open-story-room') || '0'
              }).then(function (json) {
                if (json && json.success && json.data && json.data.url) {
                  window.location.href = json.data.url;
                  return;
                }
                openRoom.disabled = false;
                alert((json && json.data && json.data.message) || 'Could not open Communities room');
              }).catch(function () {
                openRoom.disabled = false;
                alert('Network error');
              });
              return;
            }
            var resolveBtn = e.target.closest('[data-hw-ad-report-resolve]');
            if (resolveBtn) {
              e.preventDefault();
              post('hw_ad_community_report_resolve', {
                report_id: resolveBtn.getAttribute('data-report-id') || '0',
                target_type: resolveBtn.getAttribute('data-target-type') || '',
                target_id: resolveBtn.getAttribute('data-target-id') || '0',
                hide: '1'
              }).then(function (json) {
                if (json && json.success) {
                  var li = resolveBtn.closest('[data-report-id]');
                  if (li) li.remove();
                } else {
                  alert((json && json.data && json.data.message) || 'Could not resolve report');
                }
              });
              return;
            }
            var dismissBtn = e.target.closest('[data-hw-ad-report-dismiss]');
            if (dismissBtn) {
              e.preventDefault();
              post('hw_ad_community_report_resolve', {
                report_id: dismissBtn.getAttribute('data-report-id') || '0',
                hide: '0'
              }).then(function (json) {
                if (json && json.success) {
                  var li = dismissBtn.closest('[data-report-id]');
                  if (li) li.remove();
                } else {
                  alert((json && json.data && json.data.message) || 'Could not dismiss report');
                }
              });
            }
          });
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }
}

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
    $hide = !empty($_POST['hide']) && (string) $_POST['hide'] === '1';
    $target_type = isset($_POST['target_type']) ? sanitize_key((string) $_POST['target_type']) : '';
    $target_id = isset($_POST['target_id']) ? absint($_POST['target_id']) : 0;
    if ($report_id <= 0) {
        wp_send_json_error(['message' => 'Invalid report'], 400);
    }
    global $wpdb;
    $reports_t = hw_community_table('hw_community_reports');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$reports_t} WHERE id=%d", $report_id), ARRAY_A);
    if (!$row) {
        wp_send_json_error(['message' => 'Missing report'], 404);
    }
    if ($target_type === '' || $target_id <= 0) {
        $target_type = sanitize_key((string) ($row['target_type'] ?? ''));
        $target_id = (int) ($row['target_id'] ?? 0);
    }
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
                $author = (int) $wpdb->get_var($wpdb->prepare("SELECT author_user_id FROM {$table} WHERE id=%d", $target_id));
                if ($author > 0) {
                    hw_community_recalc_user_reputation($author, $scope['scope_type'], $scope['scope_id']);
                }
            }
        }
    }
    wp_send_json_success(['ok' => true]);
});
