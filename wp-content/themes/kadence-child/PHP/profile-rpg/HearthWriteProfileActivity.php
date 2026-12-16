<?php
/**
 * HearthWrite Profile — RPG/community activity feed, XP/notification labels, filters, and renderers.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_activity_track_label')) {
    /**
     * @param mixed $track
     * @return mixed
     */
    function hw_profile_activity_track_label($track) {
        return sanitize_key((string) $track) === 'author'
            ? __('Emberwright', 'default')
            : __('Wanderer', 'default');
    }
}

if (!function_exists('hw_profile_activity_reason_label')) {
    /**
     * @param mixed $reason
     * @return mixed
     */
    function hw_profile_activity_reason_label($reason) {
        $reason = sanitize_key((string) $reason);
        if ($reason === '') {
            return __('Progression reward', 'default');
        }

        if (strpos($reason, 'quest_') === 0) {
            $quest_id = substr($reason, 6);
            $quest_labels = [
                'read_chapter' => __('Daily quest — Read a chapter', 'default'),
                'community_react' => __('Daily quest — React in community', 'default'),
                'chapter_comment' => __('Daily quest — Leave a chapter comment', 'default'),
                'community_post' => __('Daily quest — Post in community', 'default'),
                'finish_story' => __('Weekly quest — Finish a story', 'default'),
                'publish_chapter' => __('Weekly quest — Publish a chapter', 'default'),
                'leave_review' => __('Weekly quest — Leave a rating', 'default'),
                'arena_response' => __('Weekly quest — Submit a Weekly Prompt response', 'default'),
                'follow_story' => __('Weekly quest — Follow a story', 'default'),
            ];
            if (isset($quest_labels[$quest_id])) {
                return $quest_labels[$quest_id];
            }
        }

        if (strpos($reason, 'badge_') === 0) {
            $family = substr($reason, 6);
            if (function_exists('hw_progression_badge_catalog')) {
                $def = hw_progression_badge_catalog()[$family] ?? [];
                $badge_title = trim((string) ($def['title'] ?? ''));
                if ($badge_title !== '') {
                    return sprintf(
                        /* translators: %s: badge name */
                        __('Badge milestone — %s', 'default'),
                        $badge_title
                    );
                }
            }
        }

        $labels = [
            'chapter_complete' => __('Finished a chapter', 'default'),
            'streak_tick' => __('Reading streak', 'default'),
            'chapter_publish' => __('Published a chapter', 'default'),
            'author_publish' => __('Published a story', 'default'),
            'behavior_reconcile' => __('Progress synced', 'default'),
            'community_post' => __('Posted in community', 'default'),
            'community_react' => __('Reacted in community', 'default'),
            'review' => __('Left a rating', 'default'),
            'shelf_status' => __('Updated reading shelf', 'default'),
            'arena_submit' => __('Published a Weekly Prompt response', 'default'),
            'arena_vote_cast' => __('Voted in Weekly Prompts', 'default'),
            'arena_votes_received' => __('Weekly Prompt votes received', 'default'),
            'arena_streak' => __('Weekly Prompt streak milestone', 'default'),
            'arena_placement' => __('Weekly Prompt leaderboard placement', 'default'),
            'grant' => __('Progression reward', 'default'),
        ];

        if (isset($labels[$reason])) {
            return $labels[$reason];
        }

        return ucwords(str_replace('_', ' ', $reason));
    }
}

if (!function_exists('hw_profile_activity_notification_copy')) {
    /**
     * @param array<string,mixed> $payload
     * @return array{title:string,detail:string}
     * @param mixed $type
     */
    function hw_profile_activity_notification_copy($type, array $payload) {
        $type = sanitize_key((string) $type);
        $title = trim((string) ($payload['title'] ?? ''));
        $story_title = trim((string) ($payload['story_title'] ?? ''));

        if ($type === 'community_reply' || $type === 'community_report') {
            if ($title === '') {
                $title = $type === 'community_report'
                    ? __('Community report', 'default')
                    : __('Community reply', 'default');
            }
            $detail = ($story_title !== '' && stripos($title, $story_title) === false) ? $story_title : '';
            return ['title' => $title, 'detail' => $detail];
        }

        if ($title === '') {
            $fallbacks = [
                'arena_placement' => __('Weekly Prompt leaderboard update', 'default'),
                'arena_prompt_live' => __('New Weekly Prompt', 'default'),
                'arena_badge' => __('New Weekly Prompt badge', 'default'),
                'arena_streak' => __('Weekly Prompt streak milestone', 'default'),
                'arena_vote_received' => __('Weekly Prompt votes received', 'default'),
                'chapter_publish' => __('New chapter published', 'default'),
                'progression_badge' => __('Badge unlocked', 'default'),
                'calling_complete' => __('Job complete', 'default'),
                'calling_payout' => __('Job reward paid', 'default'),
                'dm_message' => __('New direct message', 'default'),
                'friend_request' => __('Friend request', 'default'),
                'friend_accepted' => __('Friend request accepted', 'default'),
                'story_art_pending' => __('New artwork to review', 'default'),
                'story_art_decision' => __('Artwork review update', 'default'),
            ];
            $title = $fallbacks[$type] ?? __('Notification', 'default');
        }

        $detail = '';
        if ($story_title !== '' && stripos($title, $story_title) === false) {
            $detail = $story_title;
        }

        return ['title' => $title, 'detail' => $detail];
    }
}

if (!function_exists('hw_profile_activity_xp_filter_group')) {
    /**
     * @param mixed $reason
     * @return mixed
     */
    function hw_profile_activity_xp_filter_group($reason) {
        $reason = sanitize_key((string) $reason);
        if ($reason === '') {
            return 'achievements';
        }
        if (strpos($reason, 'quest_') === 0) {
            return 'quests';
        }
        if (in_array($reason, ['chapter_complete', 'streak_tick'], true)) {
            return 'reading';
        }
        if (in_array($reason, ['community_post', 'community_react'], true)) {
            return 'community';
        }
        if (strpos($reason, 'prompt') !== false || strpos($reason, 'arena') !== false) {
            return 'arena';
        }
        if (in_array($reason, ['chapter_publish', 'author_publish', 'behavior_reconcile'], true)) {
            return 'writing';
        }
        return 'achievements';
    }
}

if (!function_exists('hw_profile_activity_filter_groups')) {
    /**
     * @return array<string, string>
     * @param mixed $include_notifications
     */
    function hw_profile_activity_filter_groups($include_notifications = false) {
        $groups = [
            'all' => __('All', 'default'),
            'reading' => __('Reading', 'default'),
            'writing' => __('Writing', 'default'),
            'community' => __('Community', 'default'),
            'arena' => __('Weekly Prompts', 'default'),
            'achievements' => __('Achievements', 'default'),
            'quests' => __('Quests', 'default'),
        ];
        if ($include_notifications) {
            $groups['notifications'] = __('Notifications', 'default');
        }
        return $groups;
    }
}

if (!function_exists('hw_profile_format_activity_time')) {
    /**
     * @param mixed $at
     * @return mixed
     */
    function hw_profile_format_activity_time($at) {
        $at = (int) $at;
        if ($at <= 0) {
            return '';
        }
        return human_time_diff($at, current_time('timestamp')) . ' ' . __('ago', 'default');
    }
}

if (!function_exists('hw_profile_render_activity_items')) {
    /**
     * @param list<array<string,mixed>> $items
     * @param array{layout?:string,linkable?:bool,show_time?:bool,show_kind?:bool} $args
     * @return mixed
     */
    function hw_profile_render_activity_items(array $items, array $args = []) {
        if (!$items) {
            return '';
        }
        if (function_exists('hw_notifications_load_php_render')) {
            hw_notifications_load_php_render();
        }
        if (function_exists('hw_notifications_enqueue_card_styles')) {
            hw_notifications_enqueue_card_styles();
        }
        $layout_raw = (string) ($args['layout'] ?? 'grid');
        $layout = in_array($layout_raw, ['timeline', 'compact'], true) ? $layout_raw : 'grid';
        $linkable = !array_key_exists('linkable', $args) || !empty($args['linkable']);
        $show_time = !array_key_exists('show_time', $args) || !empty($args['show_time']);
        $max_items = isset($args['max_items']) ? max(1, (int) $args['max_items']) : 0;
        if ($max_items > 0) {
            $items = array_slice($items, 0, $max_items);
        }

        ob_start();
        $feed_classes = [
            'hw-notifications__feed',
            'hw-notifications__feed--activity',
            'hw-profile__activity-feed',
            'hw-profile__activity-feed--' . $layout,
        ];
        $feed_attrs = 'class="' . esc_attr(implode(' ', $feed_classes)) . '"';
        if ($layout === 'timeline') {
            $feed_attrs .= ' data-hw-activity-feed';
        }
        echo '<ul ' . $feed_attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        foreach ($items as $row) {
            if (!$linkable) {
                $row['url'] = '';
            }
            if (function_exists('hw_notifications_card_args_from_row') && function_exists('hw_notifications_render_feed_item')) {
                $card_args = hw_notifications_card_args_from_row($row, [
                    'show_time' => $show_time,
                    'activity' => true,
                ]);
                echo hw_notifications_render_feed_item($card_args); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
        }
        echo '</ul>';
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_profile_activity_cache_bust')) {
    /**
     * @param mixed $user_id
     * @return void
     */
    function hw_profile_activity_cache_bust($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        global $wpdb;
        $like = '_transient_hw_prof_act_' . $user_id . '_%';
        $like_to = '_transient_timeout_hw_prof_act_' . $user_id . '_%';
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $like,
            $like_to
        ));
    }
}

if (!function_exists('hw_profile_activity_feed')) {
    /**
     * Composed activity timeline from existing stores (no activity table).
     *
     * @param array<string,mixed> $filters track, type keys (optional)
     * @return list<array{icon:string,title:string,detail:string,url:string,at:int,kind:string}>
     * @param mixed $limit
     * @param mixed $user_id
     * @param mixed $viewer_id
     */
    function hw_profile_activity_feed($user_id, array $filters = [], $limit = 20, $viewer_id = 0) {
        $user_id = absint($user_id);
        $limit = max(1, min(40, (int) $limit));
        $viewer_id = absint($viewer_id);
        $is_owner = $viewer_id > 0 && $viewer_id === $user_id;

        $cache_key = 'hw_prof_act_v3_' . $user_id . '_' . md5(wp_json_encode($filters)) . '_' . $limit . '_' . ($is_owner ? 'self' : 'public');
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $items = [];
        global $wpdb;

        if (function_exists('hw_progression_recent_log')) {
            foreach (hw_progression_recent_log($user_id, min(12, $limit), (string) ($filters['track'] ?? '')) as $row) {
                $amount = (int) ($row['amount'] ?? 0);
                if ($amount === 0) {
                    continue;
                }
                $track = (string) ($row['track'] ?? 'reader');
                $reason = sanitize_key((string) ($row['reason'] ?? ''));
                $items[] = [
                    'icon' => $track === 'author' ? 'quill' : 'spark',
                    'title' => hw_profile_activity_reason_label($reason),
                    'detail' => sprintf(
                        /* translators: 1: XP amount 2: track label */
                        __('+%1$d %2$s XP', 'default'),
                        $amount,
                        hw_profile_activity_track_label($track)
                    ),
                    'url' => home_url('/profile/'),
                    'at' => strtotime((string) ($row['created_at'] ?? '')) ?: 0,
                    'kind' => 'xp',
                    'filter_group' => hw_profile_activity_xp_filter_group($reason),
                    'reason' => $reason,
                ];
            }
        }

        if (function_exists('hw_progression_user_badges')) {
            foreach (hw_progression_user_badges($user_id, (string) ($filters['track'] ?? '')) as $badge) {
                $family = (string) ($badge['family'] ?? '');
                $catalog = function_exists('hw_progression_badge_catalog') ? hw_progression_badge_catalog() : [];
                $def = $catalog[$family] ?? [];
                $items[] = [
                    'icon' => (string) ($def['icon'] ?? 'medal'),
                    'title' => sprintf(
                        __('Badge unlocked — %s', 'default'),
                        (string) ($def['title'] ?? $family)
                    ),
                    'detail' => sprintf(__('Tier %d', 'default'), (int) ($badge['tier'] ?? 0)),
                    'url' => home_url('/profile/'),
                    'at' => strtotime((string) ($badge['unlocked_at'] ?? '')) ?: 0,
                    'kind' => 'badge',
                    'filter_group' => 'achievements',
                ];
            }
        }

        if ($is_owner && function_exists('hw_notifications_table')) {
            $nt = hw_notifications_table();
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $nt)) === $nt) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT type, story_id, payload, read_at, created_at FROM %i WHERE reader_key=%s ORDER BY created_at DESC LIMIT %d",
                    $nt,
                    'user_' . $user_id,
                    min(10, $limit)
                ), ARRAY_A) ?: [];
                foreach ($rows as $row) {
                    $payload = json_decode((string) ($row['payload'] ?? ''), true);
                    if (!is_array($payload)) {
                        $payload = [];
                    }
                    $type = sanitize_key((string) ($row['type'] ?? ''));
                    $copy = hw_profile_activity_notification_copy($type, $payload);
                    $items[] = [
                        'icon' => 'bell',
                        'title' => (string) ($copy['title'] ?? __('Notification', 'default')),
                        'detail' => (string) ($copy['detail'] ?? ''),
                        'url' => (string) ($payload['url'] ?? home_url('/notifications/')),
                        'at' => strtotime((string) ($row['created_at'] ?? '')) ?: 0,
                        'kind' => 'notification',
                        'filter_group' => 'notifications',
                        'notification_type' => $type,
                        'notification_payload' => $payload,
                        'story_id' => (int) ($row['story_id'] ?? 0),
                        'unread' => empty($row['read_at']),
                    ];
                }
            }
        }

        if (function_exists('hw_community_table')) {
            $topics_t = hw_community_table('hw_community_topics');
            $replies_t = hw_community_table('hw_community_replies');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) === $topics_t) {
                $topics = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, title, scope_type, scope_id, created_at FROM %i
                     WHERE author_user_id=%d AND status<>'hidden' ORDER BY created_at DESC LIMIT %d",
                    $topics_t,
                    $user_id,
                    min(8, $limit)
                ), ARRAY_A) ?: [];
                foreach ($topics as $topic) {
                    $items[] = [
                        'icon' => 'chat',
                        'title' => __('Community topic', 'default'),
                        'detail' => (string) ($topic['title'] ?? ''),
                        'url' => home_url('/communities/'),
                        'at' => strtotime((string) ($topic['created_at'] ?? '')) ?: 0,
                        'kind' => 'community',
                        'filter_group' => 'community',
                    ];
                }
            }
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $replies_t)) === $replies_t) {
                $replies = $wpdb->get_results($wpdb->prepare(
                    "SELECT r.id, r.body, r.created_at FROM %i r
                     WHERE r.author_user_id=%d AND r.status<>'hidden' ORDER BY r.created_at DESC LIMIT %d",
                    $replies_t,
                    $user_id,
                    min(8, $limit)
                ), ARRAY_A) ?: [];
                foreach ($replies as $reply) {
                    $body = wp_trim_words(wp_strip_all_tags((string) ($reply['body'] ?? '')), 12, '…');
                    $items[] = [
                        'icon' => 'chat',
                        'title' => __('Community reply', 'default'),
                        'detail' => $body,
                        'url' => home_url('/communities/'),
                        'at' => strtotime((string) ($reply['created_at'] ?? '')) ?: 0,
                        'kind' => 'community',
                        'filter_group' => 'community',
                    ];
                }
            }
        }

        $chapters = get_posts([
            'post_type' => 'chapter',
            'author' => $user_id,
            'post_status' => $is_owner ? ['publish', 'draft', 'pending', 'private'] : 'publish',
            'posts_per_page' => min(6, $limit),
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        foreach ($chapters as $chapter) {
            if (!$is_owner && get_post_status($chapter) !== 'publish') {
                continue;
            }
            $items[] = [
                'icon' => 'quill',
                'title' => __('Chapter published', 'default'),
                'detail' => get_the_title($chapter),
                'url' => (string) get_permalink($chapter),
                'at' => strtotime((string) $chapter->post_date_gmt) ?: 0,
                'kind' => 'writing',
                'filter_group' => 'writing',
            ];
        }

        if (function_exists('hw_table_name')) {
            $subs_t = hw_table_name('hw_prompt_submissions');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $subs_t)) === $subs_t) {
                $subs = $wpdb->get_results($wpdb->prepare(
                    "SELECT prompt_id, created_at FROM %i WHERE user_id=%d ORDER BY created_at DESC LIMIT %d",
                    $subs_t,
                    $user_id,
                    min(6, $limit)
                ), ARRAY_A) ?: [];
                foreach ($subs as $sub) {
                    $pid = (int) ($sub['prompt_id'] ?? 0);
                    $items[] = [
                        'icon' => 'trophy',
                        'title' => __('Weekly Prompt response', 'default'),
                        'detail' => $pid > 0 ? get_the_title($pid) : __('Weekly Prompt', 'default'),
                        'url' => home_url('/writing-arena/'),
                        'at' => strtotime((string) ($sub['created_at'] ?? '')) ?: 0,
                        'kind' => 'arena',
                        'filter_group' => 'arena',
                    ];
                }
            }
        }

        usort($items, static function ($a, $b) {
            return ((int) ($b['at'] ?? 0)) <=> ((int) ($a['at'] ?? 0));
        });

        if (!$is_owner) {
            $items = array_values(array_filter($items, static function ($row) {
                if ($row['kind'] === 'notification') {
                    return false;
                }
                if ($row['kind'] === 'xp' && sanitize_key((string) ($row['reason'] ?? '')) === 'behavior_reconcile') {
                    return false;
                }
                return true;
            }));
        }

        if (!empty($filters['filter_group']) && (string) $filters['filter_group'] !== 'all') {
            $want = sanitize_key((string) $filters['filter_group']);
            $items = array_values(array_filter($items, static function ($row) use ($want) {
                return ($row['filter_group'] ?? '') === $want;
            }));
        } elseif (!empty($filters['kind'])) {
            $want = sanitize_key((string) $filters['kind']);
            $items = array_values(array_filter($items, static function ($row) use ($want) {
                return ($row['kind'] ?? '') === $want;
            }));
        }

        $items = array_slice($items, 0, $limit);
        set_transient($cache_key, $items, 60);
        return $items;
    }
}

if (!function_exists('hw_profile_overview_activity')) {
    /**
     * Compact activity snippets for the Overview tab.
     *
     * @return list<array{icon:string,title:string,detail:string}>
     * @param array<mixed> $author_stats
     * @param mixed $is_author_view
     * @param array<mixed> $reader_signals
     * @param array<mixed> $reader_stats
     * @param mixed $user_id
     */
    function hw_profile_overview_activity($user_id, $is_author_view, array $reader_stats, array $reader_signals, array $author_stats) {
        unset($is_author_view, $reader_stats, $reader_signals, $author_stats);
        if (!function_exists('hw_profile_activity_feed')) {
            return [];
        }
        $viewer_id = is_user_logged_in() ? get_current_user_id() : 0;
        $feed = hw_profile_activity_feed((int) $user_id, [], 4, $viewer_id);
        if (!$feed) {
            return [];
        }
        $out = [];
        foreach ($feed as $row) {
            $out[] = [
                'icon' => (string) ($row['icon'] ?? 'spark'),
                'title' => (string) ($row['title'] ?? ''),
                'detail' => (string) ($row['detail'] ?? ''),
            ];
        }
        return $out;
    }
}
