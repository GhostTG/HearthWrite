<?php
/**
 * HearthWrite dual-track RPG profile — /profile/ · [hearthwrite_profile]
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_profile_home_url')) {
    function hw_profile_home_url($args = []) {
        $base = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('profile', '/profile/')
            : home_url('/profile/');
        $args = (array) $args;
        return $args ? add_query_arg($args, $base) : $base;
    }
}

if (!function_exists('hw_profile_url_for_user')) {
    function hw_profile_url_for_user($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return hw_profile_home_url();
        }
        $user = get_userdata($user_id);
        if ($user && $user->user_nicename !== '') {
            return hw_profile_home_url(['author' => $user->user_nicename]);
        }
        return hw_profile_home_url(['user' => $user_id]);
    }
}

if (!function_exists('hw_profile_is_page')) {
    function hw_profile_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        return $post->post_name === 'profile' || has_shortcode((string) $post->post_content, 'hearthwrite_profile');
    }
}

if (!function_exists('hw_profile_icon')) {
    function hw_profile_icon($name) {
        if (function_exists('hw_icon')) {
            return hw_icon($name, 'hw-profile__icon');
        }
        return '';
    }
}

if (!function_exists('hw_profile_library_snapshot')) {
    /** @return array{continue:int,shelves:array<string,int>,library_url:string} */
    function hw_profile_library_snapshot($user_id) {
        $rk = 'user_' . absint($user_id);
        $shelves = [
            'currently_reading' => 0,
            'want_to_read' => 0,
            'completed' => 0,
            'on_hold' => 0,
            'dropped' => 0,
        ];
        $continue = 0;
        if (function_exists('hw_library_shelf_groups')) {
            $groups = hw_library_shelf_groups($rk);
            foreach ($shelves as $k => $_) {
                if (!empty($groups[$k]) && is_array($groups[$k])) {
                    $shelves[$k] = count($groups[$k]);
                }
            }
        }
        if (function_exists('hw_library_continue_items')) {
            $continue = count(hw_library_continue_items($rk, 12));
        }
        $lib = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('library', '/library/')
            : home_url('/library/');
        return [
            'continue' => $continue,
            'shelves' => $shelves,
            'library_url' => $lib,
        ];
    }
}

if (!function_exists('hw_profile_author_stories')) {
    /**
     * @return list<array{id:int,title:string,url:string,thumb:string,chapters:int,status:string}>
     */
    function hw_profile_author_stories($user_id, $limit = 8) {
        $posts = get_posts([
            'post_type' => 'story',
            'author' => absint($user_id),
            'post_status' => ['publish', 'draft', 'private'],
            'posts_per_page' => max(1, min(24, (int) $limit)),
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);
        $out = [];
        foreach ($posts as $p) {
            $thumb = get_the_post_thumbnail_url($p->ID, 'medium');
            $chapters = 0;
            if (function_exists('hw_home_get_story_chapter_count')) {
                $chapters = (int) hw_home_get_story_chapter_count((int) $p->ID);
            } elseif (function_exists('hw_story_refresh_chapter_catalog')) {
                $catalog = hw_story_refresh_chapter_catalog((int) $p->ID);
                $chapters = max(0, (int) ($catalog['count'] ?? 0));
            } elseif (metadata_exists('post', $p->ID, 'hw_story_published_chapter_count')) {
                $chapters = max(0, (int) get_post_meta($p->ID, 'hw_story_published_chapter_count', true));
            }
            $out[] = [
                'id' => (int) $p->ID,
                'title' => get_the_title($p),
                'url' => get_permalink($p),
                'thumb' => $thumb ? (string) $thumb : '',
                'chapters' => $chapters,
                'status' => (string) $p->post_status,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_profile_public_stats')) {
    /**
     * @return array{stories:int,reads:int,followers:int,following:int,rating:float,rating_count:int}
     */
    function hw_profile_public_stats($user_id) {
        $user_id = absint($user_id);
        $stories = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $stories = array_map('intval', $stories ?: []);
        $reads = 0;
        $followers = 0;
        $rating_sum = 0.0;
        $rating_n = 0;
        foreach ($stories as $sid) {
            $reads += (int) get_post_meta($sid, 'hw_story_unique_reader_count', true);
            if ($reads <= 0) {
                $reads += (int) get_post_meta($sid, 'total_views', true);
            }
            $followers += (int) get_post_meta($sid, 'follow_count', true);
            $rc = (int) get_post_meta($sid, 'hw_rating_count', true);
            if ($rc <= 0) {
                $rc = (int) get_post_meta($sid, 'rating_count', true);
            }
            $rw = (float) get_post_meta($sid, 'rating_weighted', true);
            if ($rc > 0 && $rw > 0) {
                $rating_sum += $rw * $rc;
                $rating_n += $rc;
            }
        }
        $following = 0;
        if (function_exists('hw_table_name')) {
            global $wpdb;
            $tbl = hw_table_name('hw_reader_interactions');
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from helper
            $following = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tbl} WHERE reader_key=%s AND interaction_type=%s",
                'user_' . $user_id,
                'follow'
            ));
        }
        return [
            'stories' => count($stories),
            'reads' => max(0, $reads),
            'followers' => max(0, $followers),
            'following' => max(0, $following),
            'rating' => $rating_n > 0 ? round($rating_sum / $rating_n, 1) : 0.0,
            'rating_count' => $rating_n,
        ];
    }
}

if (!function_exists('hw_profile_author_genres')) {
    /** @return list<string> */
    function hw_profile_author_genres($user_id, $limit = 8) {
        $ids = get_posts([
            'post_type' => 'story',
            'author' => absint($user_id),
            'post_status' => 'publish',
            'posts_per_page' => 40,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $names = [];
        foreach ($ids ?: [] as $sid) {
            $terms = get_the_terms((int) $sid, 'genre');
            if (is_wp_error($terms) || !$terms) {
                $terms = get_the_terms((int) $sid, 'story_genre');
            }
            if (is_wp_error($terms) || !$terms) {
                continue;
            }
            foreach ($terms as $t) {
                $names[$t->name] = true;
            }
        }
        return array_slice(array_keys($names), 0, max(1, (int) $limit));
    }
}

if (!function_exists('hw_profile_can_author_display')) {
    /**
     * Whether this user has enough author signal to default to author mode.
     */
    function hw_profile_can_author_display($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        $published = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        if (!empty($published)) {
            return true;
        }
        $xp = (int) get_user_meta($user_id, 'hw_author_xp', true);
        return $xp > 0;
    }
}

if (!function_exists('hw_profile_display_mode_get')) {
    /**
     * Preferred public display: reader | author.
     * Users may switch freely; default follows author signal.
     */
    function hw_profile_display_mode_get($user_id) {
        $user_id = absint($user_id);
        $stored = sanitize_key((string) get_user_meta($user_id, 'hw_profile_display_mode', true));
        if ($stored === 'reader' || $stored === 'author') {
            return $stored;
        }
        return hw_profile_can_author_display($user_id) ? 'author' : 'reader';
    }
}

if (!function_exists('hw_profile_display_mode_set')) {
    function hw_profile_display_mode_set($user_id, $mode) {
        $user_id = absint($user_id);
        $mode = sanitize_key((string) $mode);
        if ($mode !== 'reader' && $mode !== 'author') {
            return false;
        }
        update_user_meta($user_id, 'hw_profile_display_mode', $mode);
        return true;
    }
}

if (!function_exists('hw_profile_default_banner_url')) {
    /**
     * Default profile cinema banner. Watercolor / abstract atmosphere plates
     * are retired — empty means canvas + veil only. Custom user banners still win.
     *
     * @param string $mode reader|author
     * @return string
     */
    function hw_profile_default_banner_url($mode = 'reader') {
        unset($mode);
        return '';
    }
}

if (!function_exists('hw_profile_reader_stats')) {
    /**
     * @return array{chapters:int,finished:int,streak:int,trust:int,following:int,ratings:int}
     */
    function hw_profile_reader_stats($user_id) {
        $user_id = absint($user_id);
        $signals = function_exists('hw_reader_milestones_gather_signals')
            ? hw_reader_milestones_gather_signals($user_id)
            : [];
        $following = 0;
        if (function_exists('hw_table_name')) {
            global $wpdb;
            $tbl = hw_table_name('hw_reader_interactions');
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $following = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tbl} WHERE reader_key=%s AND interaction_type=%s",
                'user_' . $user_id,
                'follow'
            ));
        }
        $trust = function_exists('hw_community_user_rep_total')
            ? (int) hw_community_user_rep_total($user_id)
            : max(0, (int) get_user_meta($user_id, 'hw_community_reputation', true));
        return [
            'chapters' => (int) ($signals['chapters_completed'] ?? 0),
            'finished' => (int) ($signals['stories_completed'] ?? 0),
            'streak' => (int) ($signals['streak_days'] ?? 0),
            'trust' => $trust,
            'following' => $following,
            'ratings' => (int) ($signals['ratings_given'] ?? 0),
        ];
    }
}

if (!function_exists('hw_profile_continue_cards')) {
    /**
     * @return list<array{story_id:int,title:string,url:string,thumb:string,progress:int,author:string}>
     */
    function hw_profile_continue_cards($user_id, $limit = 4) {
        $user_id = absint($user_id);
        $limit = max(1, min(8, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_library_continue_items')) {
            return [];
        }
        $raw = hw_library_continue_items('user_' . $user_id, $limit);
        $out = [];
        foreach ($raw as $row) {
            $sid = (int) ($row['story_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            $progress = 0;
            if (function_exists('hw_tracking_table')) {
                global $wpdb;
                $tbl = hw_tracking_table('hw_tracking_state');
                $mil = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT MAX(milestone_reached) FROM {$tbl} WHERE reader_key=%s AND story_id=%d",
                    'user_' . $user_id,
                    $sid
                ));
                $done = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT MAX(completed) FROM {$tbl} WHERE reader_key=%s AND story_id=%d",
                    'user_' . $user_id,
                    $sid
                ));
                $progress = $done ? 100 : max(0, min(99, $mil));
            }
            $thumb = get_the_post_thumbnail_url($sid, 'medium');
            $author_name = '';
            $author_id = (int) get_post_field('post_author', $sid);
            if ($author_id > 0) {
                $author_name = (string) get_the_author_meta('display_name', $author_id);
            }
            $out[] = [
                'story_id' => $sid,
                'title' => (string) ($row['title'] ?? get_the_title($sid)),
                'url' => (string) ($row['url'] ?? get_permalink($sid)),
                'thumb' => $thumb ? (string) $thumb : '',
                'progress' => $progress,
                'author' => $author_name,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_profile_activity_track_label')) {
    function hw_profile_activity_track_label($track) {
        return sanitize_key((string) $track) === 'author'
            ? __('Emberwright', 'default')
            : __('Wanderer', 'default');
    }
}

if (!function_exists('hw_profile_activity_reason_label')) {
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
    /** @return array<string, string> */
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
     */
    function hw_profile_render_activity_items(array $items, array $args = []) {
        if (!$items) {
            return '';
        }
        $layout = (($args['layout'] ?? 'grid') === 'timeline') ? 'timeline' : 'grid';
        $linkable = !empty($args['linkable']);
        $show_time = !empty($args['show_time']);
        $show_kind = !empty($args['show_kind']);
        $max_items = isset($args['max_items']) ? max(1, (int) $args['max_items']) : 0;
        if ($max_items > 0) {
            $items = array_slice($items, 0, $max_items);
        }
        $groups = hw_profile_activity_filter_groups(true);

        ob_start();
        $feed_attrs = 'class="hw-profile__activity-feed hw-profile__activity-feed--' . esc_attr($layout) . '"';
        if ($layout === 'timeline') {
            $feed_attrs .= ' data-hw-activity-feed';
        }
        echo '<div ' . $feed_attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        foreach ($items as $row) {
            $icon = (string) ($row['icon'] ?? 'spark');
            $title = (string) ($row['title'] ?? '');
            $detail = (string) ($row['detail'] ?? '');
            $url = (string) ($row['url'] ?? '');
            $group = sanitize_key((string) ($row['filter_group'] ?? 'achievements'));
            $time_label = $show_time ? hw_profile_format_activity_time((int) ($row['at'] ?? 0)) : '';
            $tag = ($linkable && $url !== '') ? 'a' : 'article';
            $class = 'hw-profile__activity-item' . ($tag === 'a' ? ' hw-profile__activity-item--link' : '');
            $attrs = ' class="' . esc_attr($class) . '" data-activity-group="' . esc_attr($group) . '"';
            if ($tag === 'a') {
                $attrs .= ' href="' . esc_url($url) . '"';
            }
            echo '<' . $tag . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '<span class="hw-profile__activity-item-icon" aria-hidden="true">';
            echo hw_profile_icon($icon); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '</span>';
            echo '<div class="hw-profile__activity-item-copy">';
            echo '<strong>' . esc_html($title) . '</strong>';
            if ($detail !== '') {
                echo '<span>' . esc_html($detail) . '</span>';
            }
            if ($show_time || $show_kind) {
                echo '<span class="hw-profile__activity-item-meta">';
                if ($show_kind && isset($groups[$group])) {
                    echo '<em class="hw-profile__activity-item-kind">' . esc_html((string) $groups[$group]) . '</em>';
                }
                if ($show_time && $time_label !== '') {
                    echo '<time class="hw-profile__activity-item-time" datetime="' . esc_attr(gmdate('c', (int) ($row['at'] ?? 0))) . '">' . esc_html($time_label) . '</time>';
                }
                echo '</span>';
            }
            echo '</div>';
            echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        echo '</div>';
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_profile_activity_cache_bust')) {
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
                    "SELECT type, payload, created_at FROM {$nt} WHERE reader_key=%s ORDER BY created_at DESC LIMIT %d",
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
                    ];
                }
            }
        }

        if (function_exists('hw_community_table')) {
            $topics_t = hw_community_table('hw_community_topics');
            $replies_t = hw_community_table('hw_community_replies');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topics_t)) === $topics_t) {
                $topics = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, title, scope_type, scope_id, created_at FROM {$topics_t}
                     WHERE author_user_id=%d AND status<>'hidden' ORDER BY created_at DESC LIMIT %d",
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
                    "SELECT r.id, r.body, r.created_at FROM {$replies_t} r
                     WHERE r.author_user_id=%d AND r.status<>'hidden' ORDER BY r.created_at DESC LIMIT %d",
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
                    "SELECT prompt_id, created_at FROM {$subs_t} WHERE user_id=%d ORDER BY created_at DESC LIMIT %d",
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
                if (($row['kind'] ?? '') === 'notification') {
                    return false;
                }
                if (($row['kind'] ?? '') === 'xp' && sanitize_key((string) ($row['reason'] ?? '')) === 'behavior_reconcile') {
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

if (!function_exists('hw_profile_badge_blurb')) {
    function hw_profile_badge_blurb(array $def, $tier) {
        $title = (string) ($def['title'] ?? '');
        $track = (string) ($def['track'] ?? '');
        $map = [
            'Chapter Path' => __('Chapters finished reading', 'default'),
            'Story Closer' => __('Stories marked completed', 'default'),
            'Ember Streak' => __('Consecutive reading days', 'default'),
            'Thoughtful Critic' => __('Stories you have rated', 'default'),
            'Commons Voice' => __('Community posts and replies', 'default'),
            'Serial Cadence' => __('Chapters published', 'default'),
            'Worldsmith' => __('Stories created', 'default'),
            'Gathered Flames' => __('Unique readers reached', 'default'),
        ];
        if (isset($map[$title])) {
            return $map[$title];
        }
        return $track === 'author'
            ? __('Author milestone unlocked', 'default')
            : __('Reader milestone unlocked', 'default');
    }
}

if (!function_exists('hw_profile_favorite_genres')) {
    /** @return list<string> */
    function hw_profile_favorite_genres($user_id, $limit = 6) {
        $user_id = absint($user_id);
        $limit = max(1, min(12, (int) $limit));
        if ($user_id <= 0 || !function_exists('hw_tracking_table')) {
            return [];
        }
        global $wpdb;
        $tbl = hw_tracking_table('hw_tracking_state');
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT story_id FROM {$tbl}
             WHERE reader_key=%s AND story_id>0
             GROUP BY story_id
             ORDER BY MAX(COALESCE(last_opened_at, updated_at)) DESC
             LIMIT 40",
            'user_' . $user_id
        ));
        if (!$ids) {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT story_id FROM {$tbl} WHERE reader_key=%s AND story_id>0 LIMIT 40",
                'user_' . $user_id
            ));
        }
        $names = [];
        foreach (array_map('intval', $ids ?: []) as $sid) {
            $terms = get_the_terms($sid, 'genre');
            if (is_wp_error($terms) || !$terms) {
                $terms = get_the_terms($sid, 'story_genre');
            }
            if (is_wp_error($terms) || !$terms) {
                continue;
            }
            foreach ($terms as $t) {
                $names[$t->name] = true;
            }
        }
        return array_slice(array_keys($names), 0, $limit);
    }
}

if (!function_exists('hw_profile_customize_get')) {
    /** @return array<string,mixed> */
    function hw_profile_customize_get($user_id) {
        $user_id = absint($user_id);
        $social = get_user_meta($user_id, 'hw_profile_social_json', true);
        if (!is_array($social)) {
            $social = [];
        }
        return [
            'tagline' => (string) get_user_meta($user_id, 'hw_profile_tagline', true),
            'location' => (string) get_user_meta($user_id, 'hw_profile_location', true),
            'theme' => sanitize_key((string) get_user_meta($user_id, 'hw_profile_theme', true) ?: 'ember'),
            'accent' => sanitize_key((string) get_user_meta($user_id, 'hw_profile_accent', true) ?: 'flame'),
            'frame' => sanitize_key((string) get_user_meta($user_id, 'hw_profile_frame', true) ?: 'gold'),
            'banner' => esc_url_raw((string) get_user_meta($user_id, 'hw_profile_banner_url', true)),
            'show_writing' => ((string) get_user_meta($user_id, 'hw_profile_show_writing', true) !== '0'),
            'show_reading' => ((string) get_user_meta($user_id, 'hw_profile_show_reading', true) === '1'),
            'show_location' => ((string) get_user_meta($user_id, 'hw_profile_show_location', true) !== '0'),
            'show_social' => ((string) get_user_meta($user_id, 'hw_profile_show_social', true) !== '0'),
            'show_shelf' => ((string) get_user_meta($user_id, 'hw_profile_show_shelf', true) !== '0'),
            'currently_writing' => (string) get_user_meta($user_id, 'hw_profile_currently_writing', true),
            'social' => [
                'twitter' => sanitize_text_field((string) ($social['twitter'] ?? '')),
                'instagram' => sanitize_text_field((string) ($social['instagram'] ?? '')),
                'website' => esc_url_raw((string) ($social['website'] ?? '')),
            ],
        ];
    }
}

if (!function_exists('hw_profile_format_count')) {
    function hw_profile_format_count($n) {
        $n = (int) $n;
        if ($n >= 1000000) {
            return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M';
        }
        if ($n >= 1000) {
            return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K';
        }
        return number_format_i18n($n);
    }
}

if (!function_exists('hw_profile_reason_label')) {
    function hw_profile_reason_label($reason) {
        $reason = sanitize_key((string) $reason);
        $map = [
            'chapter_complete' => __('Finished a chapter', 'default'),
            'chapter_publish' => __('Published a chapter', 'default'),
            'shelf_status' => __('Updated shelf', 'default'),
            'review' => __('Left a rating', 'default'),
            'streak_tick' => __('Reading streak', 'default'),
            'community_post' => __('Community post', 'default'),
            'community_react' => __('Community reaction', 'default'),
            'quest_read_chapter' => __('Daily quest: read', 'default'),
            'quest_community_react' => __('Daily quest: react', 'default'),
            'quest_chapter_comment' => __('Daily quest: comment', 'default'),
            'quest_community_post' => __('Daily quest: post', 'default'),
            'quest_finish_story' => __('Weekly quest: finish', 'default'),
            'quest_leave_review' => __('Weekly quest: rate', 'default'),
            'quest_publish_chapter' => __('Weekly quest: publish', 'default'),
            'quest_arena_response' => __('Weekly quest: Weekly Prompt', 'default'),
            'quest_follow_story' => __('Weekly quest: follow', 'default'),
        ];
        if (isset($map[$reason])) {
            return $map[$reason];
        }
        if (strpos($reason, 'badge_') === 0) {
            return __('Badge unlocked', 'default');
        }
        if (strpos($reason, 'quest_') === 0) {
            return __('Quest reward', 'default');
        }
        return $reason !== '' ? $reason : __('Progress', 'default');
    }
}

if (!function_exists('hw_profile_render_seal')) {
    function hw_profile_render_seal($track, array $tier, $streak = 0) {
        $is_author = $track === 'author';
        $label = $is_author ? __('Emberwright', 'default') : __('Wanderer', 'default');
        $xp = (int) ($tier['xp'] ?? 0);
        $xp_min = (int) ($tier['xp_min'] ?? 0);
        $xp_max = (int) ($tier['xp_max'] ?? 1000);
        $pct = isset($tier['progress_pct'])
            ? (float) $tier['progress_pct']
            : (max(1, $xp_max - $xp_min) > 0 ? min(100, round(100 * max(0, $xp - $xp_min) / max(1, $xp_max - $xp_min), 1)) : 0);
        $name = (string) ($tier['name'] ?? '');
        ob_start();
        ?>
        <div class="hw-profile__seal hw-profile__seal--<?php echo esc_attr($track); ?>" data-track="<?php echo esc_attr($track); ?>">
            <p class="hw-profile__seal-kicker"><?php echo esc_html($label); ?></p>
            <p class="hw-profile__seal-name"><?php echo esc_html($name); ?></p>
            <div class="hw-profile__xp" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) (int) $pct); ?>">
                <span class="hw-profile__xp-fill" style="--hw-xp: <?php echo esc_attr((string) $pct); ?>%"></span>
            </div>
            <p class="hw-profile__seal-meta">
                <?php
                echo esc_html(sprintf(
                    /* translators: 1: xp, 2: next tier name */
                    __('%1$s XP · next %2$s', 'default'),
                    number_format_i18n($xp),
                    (string) ($tier['next'] ?? '—')
                ));
                ?>
            </p>
            <?php if ($streak > 0) : ?>
                <p class="hw-profile__streak">
                    <?php
                    echo esc_html($is_author
                        ? sprintf(
                            /* translators: %d: weeks */
                            _n('%d publish week', '%d publish weeks', $streak, 'default'),
                            $streak
                        )
                        : sprintf(
                            /* translators: %d: days */
                            _n('%d-day streak', '%d-day streak', $streak, 'default'),
                            $streak
                        ));
                    ?>
                </p>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_profile_render_badge_card')) {
    function hw_profile_render_badge_card(array $row, $selectable = false, $featured = false) {
        $tier = (int) ($row['tier'] ?? 0);
        $locked = !empty($row['locked']);
        $family = (string) ($row['family'] ?? '');
        $uid = get_current_user_id();
        $use_v2 = function_exists('hw_progression_visual_v2_enabled')
            && hw_progression_visual_v2_enabled($uid)
            && function_exists('hw_progression_render_badge_medal');

        if ($use_v2) {
            ob_start();
            ?>
            <div class="hw-prog-medal-pick<?php echo $featured ? ' is-featured' : ''; ?><?php echo $selectable ? ' is-selectable' : ''; ?>" data-family="<?php echo esc_attr($family); ?>">
                <?php if ($selectable && !$locked) : ?>
                    <label class="hw-prog-medal-pick__pin">
                        <input type="checkbox" name="featured[]" value="<?php echo esc_attr($family); ?>" <?php checked($featured); ?> />
                        <span class="screen-reader-text"><?php esc_html_e('Feature this badge', 'default'); ?></span>
                    </label>
                <?php endif; ?>
                <?php echo hw_progression_render_badge_medal($row, false); // phpcs:ignore ?>
            </div>
            <?php
            return ob_get_clean();
        }

        ob_start();
        ?>
        <article class="hw-profile__badge<?php echo $locked ? ' is-locked' : ' is-earned'; ?><?php echo $featured ? ' is-featured' : ''; ?>" data-family="<?php echo esc_attr($family); ?>">
            <?php if ($selectable && !$locked) : ?>
                <label class="hw-profile__badge-pin">
                    <input type="checkbox" name="featured[]" value="<?php echo esc_attr($family); ?>" <?php checked($featured); ?> />
                    <span class="screen-reader-text"><?php esc_html_e('Feature this badge', 'default'); ?></span>
                </label>
            <?php endif; ?>
            <div class="hw-profile__badge-icon" aria-hidden="true">
                <?php
                if (function_exists('hw_progression_render_icon')) {
                    echo hw_progression_render_icon((string) ($row['icon'] ?? 'star')); // phpcs:ignore
                } else {
                    echo hw_profile_icon((string) ($row['icon'] ?? 'star')); // phpcs:ignore
                }
                ?>
            </div>
            <h3 class="hw-profile__badge-title"><?php echo esc_html((string) $row['title']); ?></h3>
            <?php if ($tier > 0) : ?>
                <p class="hw-profile__badge-metal"><?php echo esc_html((string) $row['metal']); ?></p>
            <?php endif; ?>
            <p class="hw-profile__badge-blurb"><?php echo esc_html((string) $row['blurb']); ?></p>
            <?php if (!empty($row['next_label'])) : ?>
                <p class="hw-profile__badge-next">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: progress, 2: next label */
                        __('Progress %1$d · Next: %2$s', 'default'),
                        (int) ($row['progress'] ?? 0),
                        (string) $row['next_label']
                    ));
                    ?>
                </p>
            <?php elseif ($tier > 0) : ?>
                <p class="hw-profile__badge-next"><?php esc_html_e('Max tier reached', 'default'); ?></p>
            <?php endif; ?>
        </article>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_profile_rpg_shortcode')) {
    function hw_profile_rpg_shortcode($atts = []) {
        $atts = shortcode_atts(['user' => 0], (array) $atts, 'hearthwrite_profile');
        $uid = function_exists('hw_profile_resolve_user_id')
            ? hw_profile_resolve_user_id($atts)
            : absint($atts['user']);
        if ($uid <= 0 && is_user_logged_in()) {
            $uid = get_current_user_id();
        }
        if ($uid <= 0) {
            return '<p class="hw-profile__hint">' . esc_html__('Log in to view your profile, or pass ?user=ID.', 'default') . '</p>';
        }
        $user = get_userdata($uid);
        if (!$user) {
            return '<p class="hw-profile__hint">' . esc_html__('Profile not found.', 'default') . '</p>';
        }

        $is_self = get_current_user_id() === $uid;
        $bio = function_exists('hw_profile_get_bio') ? hw_profile_get_bio($uid) : (string) get_user_meta($uid, 'hw_profile_bio', true);
        $digest_on = $is_self && ((string) get_user_meta($uid, 'hw_email_community_digest', true) === '1');
        $commons_trust = function_exists('hw_community_user_rep_total')
            ? (int) hw_community_user_rep_total($uid)
            : max(0, (int) get_user_meta($uid, 'hw_community_reputation', true));
        $cx = hw_profile_customize_get($uid);
        $stats = hw_profile_public_stats($uid);
        $reader_stats = hw_profile_reader_stats($uid);
        $author_genres = hw_profile_author_genres($uid, 6);
        $reader_genres = hw_profile_favorite_genres($uid, 6);

        $reader_tier = function_exists('hw_reader_milestones_tier_card')
            ? hw_reader_milestones_tier_card($uid)
            : ['name' => __('Kindling', 'default'), 'xp' => 0, 'xp_max' => 1000, 'xp_min' => 0, 'next' => '', 'slug' => 'kindling', 'blurb' => '', 'progress_pct' => 0];
        $author_tier = function_exists('hw_author_milestones_tier_card')
            ? hw_author_milestones_tier_card($uid)
            : ['name' => __('Ember Spark', 'default'), 'xp' => 0, 'xp_max' => 1000, 'xp_min' => 0, 'next' => '', 'slug' => 'ember-spark', 'blurb' => '', 'progress_pct' => 0];

        $reader_signals = function_exists('hw_reader_milestones_gather_signals')
            ? hw_reader_milestones_gather_signals($uid)
            : [];
        $author_signals = function_exists('hw_author_milestones_gather_signals')
            ? hw_author_milestones_gather_signals($uid)
            : [];

        $reader_badges = function_exists('hw_progression_badge_wall_rows')
            ? hw_progression_badge_wall_rows($uid, 'reader', $reader_signals)
            : [];
        $author_badges = function_exists('hw_progression_badge_wall_rows')
            ? hw_progression_badge_wall_rows($uid, 'author', $author_signals)
            : [];

        $featured = function_exists('hw_progression_featured_get') ? hw_progression_featured_get($uid) : [];
        $catalog = function_exists('hw_progression_badge_catalog') ? hw_progression_badge_catalog() : [];
        $highest = function_exists('hw_progression_highest_tiers') ? hw_progression_highest_tiers($uid) : [];
        $prog_v2 = function_exists('hw_progression_visual_v2_enabled') && hw_progression_visual_v2_enabled($uid);

        $lib = $is_self ? hw_profile_library_snapshot($uid) : null;
        $continue_cards = hw_profile_continue_cards($uid, $is_self ? 4 : 1);
        $joined_spaces = [];
        if (!function_exists('hw_communities_user_joined_spaces')) {
            $explore = __DIR__ . '/HearthWriteCommunitiesExplore.php';
            if (is_readable($explore)) {
                require_once $explore;
            }
        }
        if (function_exists('hw_communities_user_joined_spaces')) {
            $joined_spaces = hw_communities_user_joined_spaces($uid, 6);
        }
        $stories = hw_profile_author_stories($uid, 12);
        $pub_stories = array_values(array_filter($stories, static function ($s) {
            return ($s['status'] ?? '') === 'publish';
        }));
        $has_stories = count($pub_stories) > 0 || ((int) ($author_signals['stories'] ?? 0)) > 0;
        $can_author = hw_profile_can_author_display($uid) || $has_stories;
        $display_mode = hw_profile_display_mode_get($uid);
        $is_author_view = ($display_mode === 'author');
        $is_reader_view = !$is_author_view;
        $is_hybrid = $can_author;

        $reader_streak = (int) ($reader_signals['streak_days'] ?? get_user_meta($uid, 'hw_reader_streak_days', true));
        $author_streak = (int) get_user_meta($uid, 'hw_author_streak_days', true);

        $quests = ($is_self && function_exists('hw_progression_quest_state')) ? hw_progression_quest_state($uid) : null;
        $pending = ($is_self && function_exists('hw_progression_consume_pending_unlocks'))
            ? hw_progression_consume_pending_unlocks($uid)
            : [];

        $nonce = wp_create_nonce('hw_story_nonce');
        $studio = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
        $joined = mysql2date('F Y', $user->user_registered);
        $tagline = $cx['tagline'] !== '' ? $cx['tagline'] : ($bio !== '' ? wp_trim_words($bio, 14, '…') : '');
        $banner_url = $cx['banner'] !== '' ? $cx['banner'] : hw_profile_default_banner_url($display_mode);
        $banner_style = $banner_url !== ''
            ? 'background-image:url(' . esc_url($banner_url) . ')'
            : '';

        $showcase_slots = $featured;
        if (!$showcase_slots) {
            arsort($highest);
            $showcase_slots = array_slice(array_keys($highest), 0, 6);
        }
        // Prefer track-matching badges for showcase.
        if ($is_reader_view && $catalog) {
            $reader_first = [];
            foreach ($showcase_slots as $fam) {
                if (!empty($catalog[$fam]['track']) && $catalog[$fam]['track'] === 'reader') {
                    $reader_first[] = $fam;
                }
            }
            if ($reader_first) {
                $showcase_slots = array_values(array_unique(array_merge($reader_first, $showcase_slots)));
            }
        }
        // Fill to 6 so the featured box can align with the overview stack height.
        $showcase_target = $is_reader_view ? 6 : 8;
        if (count($showcase_slots) < $showcase_target && $highest) {
            $ranked = $highest;
            arsort($ranked);
            foreach (array_keys($ranked) as $fam) {
                if (in_array($fam, $showcase_slots, true)) {
                    continue;
                }
                if ($is_reader_view && !empty($catalog[$fam]['track']) && $catalog[$fam]['track'] === 'author') {
                    continue;
                }
                $showcase_slots[] = $fam;
                if (count($showcase_slots) >= $showcase_target) {
                    break;
                }
            }
        }

        $currently = $cx['currently_writing'];
        if ($currently === '' && !empty($pub_stories[0])) {
            $currently = (string) $pub_stories[0]['title'];
        }
        $currently_reading = !empty($continue_cards[0]) ? $continue_cards[0] : null;
        $show_currently_reading = $currently_reading && ($is_self || !empty($cx['show_reading']));
        $genres = $is_author_view ? $author_genres : ($reader_genres ?: $author_genres);
        $viewer_for_activity = is_user_logged_in() ? get_current_user_id() : 0;
        $overview_activity_items = hw_profile_activity_feed($uid, [], 4, $viewer_for_activity);
        $activity_feed_full = hw_profile_activity_feed($uid, [], 30, $viewer_for_activity);
        $activity_filter_groups = hw_profile_activity_filter_groups($is_self);
        $arena_progress = function_exists('hw_arena_user_progress_summary')
            ? hw_arena_user_progress_summary($uid)
            : null;

        $daily_done = 0;
        $daily_total = 0;
        if ($is_self && is_array($quests) && !empty($quests['daily'])) {
            $daily_total = count($quests['daily']);
            foreach ($quests['daily'] as $q) {
                if (!empty($q['done'])) {
                    $daily_done++;
                }
            }
        }

        ob_start();
        ?>
        <div
            class="hw-profile-shell hw-profile-shell--v3 hw-profile--<?php echo esc_attr($is_author_view ? 'author' : 'reader'); ?><?php echo $is_hybrid ? ' hw-profile--hybrid' : ''; ?><?php echo $prog_v2 ? ' hw-progression-v2' : ''; ?> theme-<?php echo esc_attr($cx['theme']); ?> accent-<?php echo esc_attr($cx['accent']); ?> frame-<?php echo esc_attr($cx['frame']); ?>"
            data-hw-profile
            data-display-mode="<?php echo esc_attr($display_mode); ?>"
            data-nonce="<?php echo esc_attr($nonce); ?>"
            data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
            data-self="<?php echo $is_self ? '1' : '0'; ?>"
            data-pending="<?php echo esc_attr(wp_json_encode($pending)); ?>"
        >
            <div class="hw-profile__layout<?php echo $is_self ? ' hw-profile__layout--edit' : ''; ?>">
                <div class="hw-profile__main">
                    <header class="hw-profile__hero hw-profile__hero--cinema<?php echo $banner_url !== '' ? ' has-media' : ''; ?>" <?php echo $banner_style !== '' ? 'style="' . esc_attr($banner_style) . '"' : ''; ?>>
                        <div class="hw-profile__hero-veil" aria-hidden="true"></div>
                        <?php if ($is_self && $daily_total > 0) : ?>
                            <p class="hw-profile__quest-chip"><?php echo esc_html(sprintf(
                                /* translators: 1: done, 2: total */
                                __('Daily quests %1$d/%2$d', 'default'),
                                $daily_done,
                                $daily_total
                            )); ?><?php echo $daily_done >= $daily_total ? ' ✓' : ''; ?></p>
                        <?php endif; ?>
                        <div class="hw-profile__hero-top">
                            <div class="hw-profile__identity">
                                <div class="hw-profile__avatar-wrap hw-profile__avatar-wrap--<?php echo esc_attr($cx['frame']); ?>">
                                    <?php echo get_avatar($uid, 128, '', $user->display_name, ['class' => 'hw-profile__avatar']); // phpcs:ignore ?>
                                    <?php if ($is_self) : ?>
                                        <span class="hw-profile__avatar-edit" aria-hidden="true"><?php echo hw_profile_icon('edit'); // phpcs:ignore ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="hw-profile__id-copy">
                                    <h1 class="hw-profile__name">
                                        <?php echo esc_html($user->display_name); ?>
                                        <?php if ($is_author_view) : ?>
                                            <span class="hw-profile__crown" title="<?php esc_attr_e('Author', 'default'); ?>" aria-hidden="true"><?php echo hw_profile_icon('crown'); // phpcs:ignore ?></span>
                                        <?php endif; ?>
                                    </h1>
                                    <p class="hw-profile__handle-row">
                                        <span class="hw-profile__handle">@<?php echo esc_html($user->user_nicename); ?></span>
                                        <span class="hw-profile__role-pill hw-profile__role-pill--<?php echo esc_attr($is_author_view ? 'author' : 'reader'); ?>">
                                            <?php echo esc_html($is_author_view ? __('AUTHOR', 'default') : __('READER', 'default')); ?>
                                        </span>
                                    </p>
                                    <?php if ($tagline !== '') : ?>
                                        <p class="hw-profile__tagline"><?php echo esc_html($tagline); ?></p>
                                    <?php endif; ?>
                                    <p class="hw-profile__meta-row">
                                        <?php if (!empty($cx['show_location']) && $cx['location'] !== '') : ?>
                                            <span class="hw-profile__meta"><?php echo hw_profile_icon('pin'); // phpcs:ignore ?> <?php echo esc_html($cx['location']); ?></span>
                                        <?php endif; ?>
                                        <span class="hw-profile__meta"><?php echo hw_profile_icon('calendar'); // phpcs:ignore ?>
                                            <?php
                                            echo esc_html(sprintf(
                                                /* translators: %s: month year */
                                                __('Joined %s', 'default'),
                                                $joined
                                            ));
                                            ?>
                                        </span>
                                    </p>
                                </div>
                            </div>
                            <div class="hw-profile__hero-actions">
                                <?php if ($is_self && $can_author) : ?>
                                    <div class="hw-profile__mode-switch" role="group" aria-label="<?php esc_attr_e('Profile display', 'default'); ?>">
                                        <button type="button" class="hw-profile__mode-btn<?php echo $is_reader_view ? ' is-active' : ''; ?>" data-hw-profile-mode="reader"><?php esc_html_e('Reader', 'default'); ?></button>
                                        <button type="button" class="hw-profile__mode-btn<?php echo $is_author_view ? ' is-active' : ''; ?>" data-hw-profile-mode="author"><?php esc_html_e('Author', 'default'); ?></button>
                                    </div>
                                <?php endif; ?>
                                <?php if ($is_self) : ?>
                                    <button type="button" class="hw-profile__btn" data-hw-profile-toggle-customize><?php esc_html_e('Edit Profile', 'default'); ?></button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </header>

                    <div class="hw-profile__stage">
                        <?php if ($is_author_view) : ?>
                            <div class="hw-profile__stats hw-profile__stats--author" role="list">
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html(hw_profile_format_count($stats['stories'])); ?></strong>
                                    <span><?php esc_html_e('Stories', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html(hw_profile_format_count($stats['reads'])); ?></strong>
                                    <span><?php esc_html_e('Total reads', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html(hw_profile_format_count($stats['followers'])); ?></strong>
                                    <span><?php esc_html_e('Followers', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html($stats['rating'] > 0 ? number_format_i18n($stats['rating'], 1) . ' ★' : '—'); ?></strong>
                                    <span><?php esc_html_e('Avg rating', 'default'); ?></span>
                                </div>
                            </div>
                        <?php else : ?>
                            <div class="hw-profile__stats hw-profile__stats--reader" role="list">
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html(hw_profile_format_count($reader_stats['chapters'])); ?></strong>
                                    <span><?php esc_html_e('Chapters read', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat" role="listitem">
                                    <strong><?php echo esc_html(hw_profile_format_count($reader_stats['finished'])); ?></strong>
                                    <span><?php esc_html_e('Stories finished', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat hw-profile__stat--streak" role="listitem">
                                    <strong><?php
                                    if ($reader_stats['streak'] > 0) {
                                        echo '<span class="hw-profile__streak-flame" aria-hidden="true">🔥</span> ';
                                        echo esc_html(sprintf(
                                            /* translators: %d: days */
                                            _n('%d-day', '%d-day', $reader_stats['streak'], 'default'),
                                            $reader_stats['streak']
                                        ));
                                    } else {
                                        echo '—';
                                    }
                                    ?></strong>
                                    <span><?php esc_html_e('Streak', 'default'); ?></span>
                                </div>
                                <div class="hw-profile__stat hw-profile__stat--trust" role="listitem">
                                    <strong><?php echo esc_html(number_format_i18n($reader_stats['trust'])); ?></strong>
                                    <span><?php esc_html_e('Commons trust', 'default'); ?></span>
                                </div>
                            </div>
                        <?php endif; ?>

                    <div class="hw-profile__tabs" data-hw-profile-tabs>
                        <div class="hw-profile__tablist" role="tablist">
                            <button type="button" class="hw-profile__tab is-active" role="tab" aria-selected="true" data-tab="overview"><?php esc_html_e('Overview', 'default'); ?></button>
                            <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="progress"><?php esc_html_e('Progress', 'default'); ?></button>
                            <?php if ($is_author_view) : ?>
                                <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="stories"><?php esc_html_e('Stories', 'default'); ?></button>
                            <?php endif; ?>
                            <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="activity"><?php esc_html_e('Activity', 'default'); ?></button>
                            <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="communities"><?php esc_html_e('Communities', 'default'); ?></button>
                            <?php if ($is_self) : ?>
                                <button type="button" class="hw-profile__tab" role="tab" aria-selected="false" data-tab="library"><?php esc_html_e('Library', 'default'); ?></button>
                            <?php endif; ?>
                        </div>

                        <div class="hw-profile__panel is-active" role="tabpanel" data-panel="overview">
                            <div class="hw-profile__overview-grid<?php echo $is_reader_view ? ' hw-profile__overview-grid--reader' : ' hw-profile__overview-grid--author'; ?>">
                                <?php if ($is_reader_view) : ?>
                                    <div class="hw-profile__overview-stack">
                                <?php endif; ?>
                                <section class="hw-profile__card hw-profile__about-card">
                                    <div class="hw-profile__card-head">
                                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('user'); // phpcs:ignore ?></span><?php esc_html_e('About Me', 'default'); ?></h2>
                                        <?php if ($is_self) : ?>
                                            <button type="button" class="hw-profile__linkish" data-hw-profile-toggle-customize><?php esc_html_e('Edit', 'default'); ?></button>
                                        <?php endif; ?>
                                    </div>
                                    <div class="hw-profile__about-body" data-hw-profile-bio-text>
                                        <?php
                                        if ($bio !== '') {
                                            echo wp_kses_post(wpautop(esc_html($bio)));
                                        } else {
                                            echo '<p class="hw-profile__hint">' . esc_html__('No bio yet.', 'default') . '</p>';
                                        }
                                        ?>
                                    </div>
                                    <?php if ($genres) : ?>
                                        <div class="hw-profile__tags" aria-label="<?php echo esc_attr($is_reader_view ? __('Favorite genres', 'default') : __('Genres', 'default')); ?>">
                                            <?php if ($is_reader_view) : ?>
                                                <span class="hw-profile__tags-label"><?php esc_html_e('Favorite genres', 'default'); ?></span>
                                            <?php endif; ?>
                                            <?php foreach ($genres as $g) : ?>
                                                <span class="hw-profile__tag"><?php echo esc_html($g); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($is_author_view && !empty($cx['show_writing']) && $currently !== '') : ?>
                                        <p class="hw-profile__writing-now">
                                            <span><?php esc_html_e('Currently writing', 'default'); ?></span>
                                            <strong><?php echo esc_html($currently); ?></strong>
                                        </p>
                                    <?php endif; ?>
                                    <?php if (!empty($cx['show_social'])) : ?>
                                        <div class="hw-profile__social">
                                            <?php if ($cx['social']['twitter'] !== '') : ?>
                                                <a href="<?php echo esc_url('https://twitter.com/' . ltrim($cx['social']['twitter'], '@')); ?>" rel="noopener noreferrer" target="_blank"><?php esc_html_e('Twitter', 'default'); ?></a>
                                            <?php endif; ?>
                                            <?php if ($cx['social']['instagram'] !== '') : ?>
                                                <a href="<?php echo esc_url('https://instagram.com/' . ltrim($cx['social']['instagram'], '@')); ?>" rel="noopener noreferrer" target="_blank"><?php esc_html_e('Instagram', 'default'); ?></a>
                                            <?php endif; ?>
                                            <?php if ($cx['social']['website'] !== '') : ?>
                                                <a href="<?php echo esc_url($cx['social']['website']); ?>" rel="noopener noreferrer" target="_blank"><?php esc_html_e('Website', 'default'); ?></a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </section>

                                <?php if ($is_reader_view && $show_currently_reading && $currently_reading) : ?>
                                    <section class="hw-profile__card hw-profile__reading-card">
                                        <div class="hw-profile__card-head">
                                            <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('book'); // phpcs:ignore ?></span><?php esc_html_e('Currently reading', 'default'); ?></h2>
                                        </div>
                                        <a class="hw-profile__reading-now" href="<?php echo esc_url($currently_reading['url']); ?>">
                                            <?php if ($currently_reading['thumb'] !== '') : ?>
                                                <img src="<?php echo esc_url($currently_reading['thumb']); ?>" alt="" loading="lazy" />
                                            <?php else : ?>
                                                <span class="hw-profile__story-ph" aria-hidden="true"></span>
                                            <?php endif; ?>
                                            <span class="hw-profile__reading-copy">
                                                <strong><?php echo esc_html($currently_reading['title']); ?></strong>
                                                <?php if (!empty($currently_reading['author'])) : ?>
                                                    <span class="hw-profile__reading-author"><?php echo esc_html($currently_reading['author']); ?></span>
                                                <?php endif; ?>
                                                <span class="hw-profile__progress-track" aria-hidden="true"><span style="width:<?php echo esc_attr((string) (int) $currently_reading['progress']); ?>%"></span></span>
                                                <em><?php echo esc_html(sprintf(__('%d%%', 'default'), (int) $currently_reading['progress'])); ?></em>
                                                <span class="hw-profile__reading-cta"><?php esc_html_e('View story →', 'default'); ?></span>
                                            </span>
                                        </a>
                                    </section>
                                <?php endif; ?>

                                <?php if ($is_reader_view) : ?>
                                    </div><!-- .hw-profile__overview-stack -->
                                <?php endif; ?>

                                <section class="hw-profile__card hw-profile__badges-card">
                                    <div class="hw-profile__card-head">
                                        <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('trophy'); // phpcs:ignore ?></span><?php esc_html_e('Featured badges', 'default'); ?></h2>
                                        <button type="button" class="hw-profile__linkish" data-tab-jump="progress"><?php esc_html_e('View all', 'default'); ?></button>
                                    </div>
                                    <div class="hw-profile__badge-showcase<?php echo $prog_v2 ? ' hw-prog-showcase' : ''; ?>">
                                        <?php
                                        $shown = 0;
                                        foreach ($showcase_slots as $fam) {
                                            if (empty($catalog[$fam]) || empty($highest[$fam])) {
                                                continue;
                                            }
                                            $def = $catalog[$fam];
                                            if ($is_reader_view && ($def['track'] ?? '') === 'author') {
                                                continue;
                                            }
                                            $t = (int) $highest[$fam];
                                            if ($prog_v2 && function_exists('hw_progression_render_showcase_medal')) {
                                                echo hw_progression_render_showcase_medal([ // phpcs:ignore
                                                    'family' => $fam,
                                                    'title' => (string) $def['title'],
                                                    'blurb' => hw_profile_badge_blurb($def, $t),
                                                    'icon' => (string) ($def['icon'] ?? 'star'),
                                                    'tier' => $t,
                                                    'metal' => function_exists('hw_progression_tier_metal') ? hw_progression_tier_metal($t) : '',
                                                    'locked' => false,
                                                ]);
                                            } else {
                                                ?>
                                            <div class="hw-profile__badge-chip hw-profile__badge-chip--<?php echo esc_attr((string) $def['track']); ?>">
                                                <span class="hw-profile__badge-chip-icon" aria-hidden="true"><?php echo hw_profile_icon((string) ($def['icon'] ?? 'star')); // phpcs:ignore ?></span>
                                                <span class="hw-profile__badge-chip-title"><?php echo esc_html((string) $def['title']); ?></span>
                                                <span class="hw-profile__badge-chip-metal"><?php echo esc_html(function_exists('hw_progression_tier_metal') ? hw_progression_tier_metal($t) : ''); ?></span>
                                                <span class="hw-profile__badge-chip-desc"><?php echo esc_html(hw_profile_badge_blurb($def, $t)); ?></span>
                                            </div>
                                                <?php
                                            }
                                            $shown++;
                                            if ($shown >= ($is_reader_view ? 6 : 8)) {
                                                break;
                                            }
                                        }
                                        if ($shown === 0) {
                                            echo '<p class="hw-profile__hint">' . esc_html__('Earn badges to fill this showcase.', 'default') . '</p>';
                                        }
                                        ?>
                                    </div>
                                </section>

                                <?php if ($is_author_view && !empty($cx['show_shelf'])) : ?>
                                    <section class="hw-profile__card hw-profile__shelf-card">
                                        <div class="hw-profile__card-head">
                                            <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('book'); // phpcs:ignore ?></span><?php esc_html_e('Story shelf', 'default'); ?></h2>
                                            <?php if ($is_self) : ?>
                                                <a class="hw-profile__linkish" href="<?php echo esc_url($studio); ?>"><?php esc_html_e('Manage', 'default'); ?></a>
                                            <?php else : ?>
                                                <button type="button" class="hw-profile__linkish" data-tab-jump="stories"><?php esc_html_e('View all stories →', 'default'); ?></button>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($pub_stories) : ?>
                                            <div class="hw-profile__shelf">
                                                <?php foreach (array_slice($pub_stories, 0, 6) as $st) : ?>
                                                    <a class="hw-profile__shelf-item" href="<?php echo esc_url($st['url']); ?>">
                                                        <?php if ($st['thumb'] !== '') : ?>
                                                            <img src="<?php echo esc_url($st['thumb']); ?>" alt="" loading="lazy" />
                                                        <?php else : ?>
                                                            <span class="hw-profile__story-ph" aria-hidden="true"></span>
                                                        <?php endif; ?>
                                                        <span class="hw-profile__shelf-title"><?php echo esc_html($st['title']); ?></span>
                                                        <span class="hw-profile__shelf-meta">
                                                            <?php
                                                            echo esc_html(sprintf(
                                                                _n('%d chapter', '%d chapters', (int) $st['chapters'], 'default'),
                                                                (int) $st['chapters']
                                                            ));
                                                            ?>
                                                        </span>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if ($is_self) : ?>
                                                <button type="button" class="hw-profile__btn hw-profile__btn--wide" data-tab-jump="stories"><?php esc_html_e('View all stories', 'default'); ?></button>
                                            <?php endif; ?>
                                        <?php elseif ($is_self) : ?>
                                            <p class="hw-profile__invite">
                                                <?php esc_html_e('No published stories yet.', 'default'); ?>
                                                <a href="<?php echo esc_url($studio); ?>"><?php esc_html_e('Open Studio', 'default'); ?></a>
                                            </p>
                                        <?php endif; ?>
                                    </section>
                                <?php endif; ?>

                                <?php if ($is_reader_view && is_array($arena_progress) && (
                                    (int) ($arena_progress['prompts_published'] ?? 0) > 0
                                    || (int) ($arena_progress['streak_current'] ?? 0) > 0
                                    || (int) ($arena_progress['votes_received'] ?? 0) > 0
                                )) : ?>
                                    <section class="hw-profile__card hw-profile__arena-card" aria-label="<?php esc_attr_e('Weekly Prompts', 'default'); ?>">
                                        <div class="hw-profile__card-head">
                                            <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('quill'); // phpcs:ignore ?></span><?php esc_html_e('Weekly Prompts', 'default'); ?></h2>
                                            <?php if (function_exists('hw_arena_url')) : ?>
                                                <a class="hw-profile__linkish" href="<?php echo esc_url(hw_arena_url()); ?>"><?php esc_html_e('Open Weekly Prompts', 'default'); ?></a>
                                            <?php endif; ?>
                                        </div>
                                        <ul class="hw-profile__arena-stats">
                                            <li class="hw-profile__arena-stat hw-profile__arena-stat--streak">
                                                <strong><?php echo esc_html((string) (int) ($arena_progress['streak_current'] ?? 0)); ?></strong>
                                                <span><?php esc_html_e('Week streak', 'default'); ?></span>
                                            </li>
                                            <li class="hw-profile__arena-stat hw-profile__arena-stat--responses">
                                                <strong><?php echo esc_html((string) (int) ($arena_progress['prompts_published'] ?? 0)); ?></strong>
                                                <span><?php esc_html_e('Responses', 'default'); ?></span>
                                            </li>
                                            <li class="hw-profile__arena-stat hw-profile__arena-stat--votes">
                                                <strong><?php echo esc_html((string) (int) ($arena_progress['votes_received'] ?? 0)); ?></strong>
                                                <span><?php esc_html_e('Votes received', 'default'); ?></span>
                                            </li>
                                            <?php if ((int) ($arena_progress['streak_longest'] ?? 0) > 0) : ?>
                                                <li class="hw-profile__arena-stat hw-profile__arena-stat--best">
                                                    <strong><?php echo esc_html((string) (int) $arena_progress['streak_longest']); ?></strong>
                                                    <span><?php esc_html_e('Best streak', 'default'); ?></span>
                                                </li>
                                            <?php endif; ?>
                                        </ul>
                                    </section>
                                <?php endif; ?>

                                <?php if (!empty($overview_activity_items)) : ?>
                                    <section class="hw-profile__card hw-profile__activity-card">
                                        <div class="hw-profile__card-head">
                                            <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('chart'); // phpcs:ignore ?></span><?php esc_html_e('Recent activity', 'default'); ?></h2>
                                            <button type="button" class="hw-profile__linkish" data-tab-jump="activity"><?php esc_html_e('View all', 'default'); ?></button>
                                        </div>
                                        <?php
                                        echo hw_profile_render_activity_items($overview_activity_items, [ // phpcs:ignore
                                            'layout' => 'grid',
                                            'linkable' => true,
                                            'show_time' => false,
                                            'show_kind' => false,
                                            'max_items' => 4,
                                        ]);
                                        ?>
                                    </section>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="hw-profile__panel" role="tabpanel" data-panel="progress" hidden>
                            <?php if ($prog_v2 && function_exists('hw_progression_render_progress_panel')) : ?>
                                <?php
                                echo hw_progression_render_progress_panel([ // phpcs:ignore
                                    'is_author_view' => $is_author_view,
                                    'is_self' => $is_self,
                                    'reader_tier' => $reader_tier,
                                    'author_tier' => $author_tier,
                                    'reader_streak' => $reader_streak,
                                    'author_streak' => $author_streak,
                                    'reader_badges' => $reader_badges,
                                    'author_badges' => $author_badges,
                                    'commons_trust' => $commons_trust,
                                    'quests' => $quests,
                                ]);
                                ?>
                            <?php else : ?>
                            <div class="hw-profile__progress-layout">
                                <div class="hw-profile__progress-main">
                                    <?php if ($is_author_view) : ?>
                                        <div class="hw-profile__track-tabs" data-hw-profile-tracks>
                                            <button type="button" class="hw-profile__track-tab is-active" data-track-panel="wanderer"><?php esc_html_e('Wanderer', 'default'); ?></button>
                                            <button type="button" class="hw-profile__track-tab" data-track-panel="emberwright"><?php esc_html_e('Emberwright', 'default'); ?></button>
                                        </div>
                                        <div class="hw-profile__track-panel is-active" data-track="wanderer">
                                            <?php echo hw_profile_render_seal('reader', $reader_tier, $reader_streak); // phpcs:ignore ?>
                                            <div class="hw-profile__badge-wall">
                                                <?php foreach ($reader_badges as $row) {
                                                    echo hw_profile_render_badge_card($row, false, in_array((string) $row['family'], $featured, true)); // phpcs:ignore
                                                } ?>
                                            </div>
                                        </div>
                                        <div class="hw-profile__track-panel" data-track="emberwright" hidden>
                                            <?php echo hw_profile_render_seal('author', $author_tier, $author_streak); // phpcs:ignore ?>
                                            <div class="hw-profile__badge-wall">
                                                <?php foreach ($author_badges as $row) {
                                                    echo hw_profile_render_badge_card($row, false, in_array((string) $row['family'], $featured, true)); // phpcs:ignore
                                                } ?>
                                            </div>
                                        </div>
                                    <?php else : ?>
                                        <?php echo hw_profile_render_seal('reader', $reader_tier, $reader_streak); // phpcs:ignore ?>
                                        <h3 class="hw-profile__badge-caption"><?php esc_html_e('Reader badges', 'default'); ?></h3>
                                        <div class="hw-profile__badge-wall">
                                            <?php
                                            if (!$reader_badges) {
                                                echo '<p class="hw-profile__hint">' . esc_html__('Reader badges unlock as you read, finish, and engage.', 'default') . '</p>';
                                            }
                                            foreach ($reader_badges as $row) {
                                                echo hw_profile_render_badge_card($row, false, in_array((string) $row['family'], $featured, true)); // phpcs:ignore
                                            }
                                            ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <aside class="hw-profile__progress-aside">
                                    <section class="hw-profile__card hw-profile__trust-card">
                                        <h3><?php esc_html_e('Commons trust', 'default'); ?></h3>
                                        <p class="hw-profile__trust-score"><?php echo esc_html(number_format_i18n($commons_trust)); ?></p>
                                        <p class="hw-profile__hint"><?php esc_html_e('Review weighting signal — not XP or dedication.', 'default'); ?></p>
                                    </section>
                                    <?php if ($is_self && $quests) : ?>
                                        <section class="hw-profile__card hw-profile__quests-card">
                                            <div class="hw-profile__card-head"><h3><?php esc_html_e('Quests', 'default'); ?></h3></div>
                                            <div class="hw-profile__quest-grid">
                                                <div>
                                                    <h4><?php esc_html_e('Daily', 'default'); ?></h4>
                                                    <ul>
                                                        <?php foreach ($quests['daily'] as $q) : ?>
                                                            <li class="<?php echo !empty($q['done']) ? 'is-done' : ''; ?>">
                                                                <?php echo esc_html((string) $q['label']); ?>
                                                                <span>+<?php echo esc_html((string) (int) $q['xp']); ?></span>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                                <div>
                                                    <h4><?php esc_html_e('Weekly', 'default'); ?></h4>
                                                    <ul>
                                                        <?php foreach ($quests['weekly'] as $q) : ?>
                                                            <li class="<?php echo !empty($q['done']) ? 'is-done' : ''; ?>">
                                                                <?php echo esc_html((string) $q['label']); ?>
                                                                <span>+<?php echo esc_html((string) (int) $q['xp']); ?></span>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            </div>
                                        </section>
                                    <?php endif; ?>
                                </aside>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($is_author_view) : ?>
                        <div class="hw-profile__panel" role="tabpanel" data-panel="stories" hidden>
                            <?php if ($pub_stories) : ?>
                                <div class="hw-profile__shelf hw-profile__shelf--full">
                                    <?php foreach ($pub_stories as $st) : ?>
                                        <a class="hw-profile__shelf-item" href="<?php echo esc_url($st['url']); ?>">
                                            <?php if ($st['thumb'] !== '') : ?>
                                                <img src="<?php echo esc_url($st['thumb']); ?>" alt="" loading="lazy" />
                                            <?php else : ?>
                                                <span class="hw-profile__story-ph" aria-hidden="true"></span>
                                            <?php endif; ?>
                                            <span class="hw-profile__shelf-title"><?php echo esc_html($st['title']); ?></span>
                                            <span class="hw-profile__shelf-meta">
                                                <?php
                                                echo esc_html(sprintf(
                                                    _n('%d chapter', '%d chapters', (int) $st['chapters'], 'default'),
                                                    (int) $st['chapters']
                                                ));
                                                ?>
                                            </span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php else : ?>
                                <p class="hw-profile__hint"><?php esc_html_e('No published stories yet.', 'default'); ?></p>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <div class="hw-profile__panel" role="tabpanel" data-panel="activity" hidden>
                            <section class="hw-profile__card hw-profile__activity-panel">
                                <div class="hw-profile__card-head">
                                    <h2><span class="hw-profile__card-icon" aria-hidden="true"><?php echo hw_profile_icon('chart'); // phpcs:ignore ?></span><?php esc_html_e('Activity', 'default'); ?></h2>
                                </div>
                                <?php if ($activity_filter_groups) : ?>
                                    <div class="hw-profile__activity-filters" data-hw-activity-filters role="toolbar" aria-label="<?php esc_attr_e('Filter activity', 'default'); ?>">
                                        <?php foreach ($activity_filter_groups as $key => $label) : ?>
                                            <button
                                                type="button"
                                                class="hw-profile__activity-filter<?php echo $key === 'all' ? ' is-active' : ''; ?>"
                                                data-activity-filter="<?php echo esc_attr($key); ?>"
                                                aria-pressed="<?php echo $key === 'all' ? 'true' : 'false'; ?>"
                                            ><?php echo esc_html($label); ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($activity_feed_full) : ?>
                                    <?php
                                    echo hw_profile_render_activity_items($activity_feed_full, [ // phpcs:ignore
                                        'layout' => 'timeline',
                                        'linkable' => true,
                                        'show_time' => true,
                                        'show_kind' => true,
                                    ]);
                                    ?>
                                    <p class="hw-profile__hint hw-profile__activity-filter-empty" hidden><?php esc_html_e('No activity in this category yet.', 'default'); ?></p>
                                <?php else : ?>
                                    <p class="hw-profile__hint hw-profile__activity-empty"><?php esc_html_e('Activity will show up as you read, review, publish, and join conversations.', 'default'); ?></p>
                                <?php endif; ?>
                            </section>
                        </div>

                        <div class="hw-profile__panel" role="tabpanel" data-panel="communities" hidden>
                            <?php if ($joined_spaces) : ?>
                                <div class="hw-profile__hearths">
                                    <?php foreach ($joined_spaces as $space) : ?>
                                        <a class="hw-profile__hearth" href="<?php echo esc_url($space['url']); ?>">
                                            <?php if (!empty($space['cover'])) : ?>
                                                <img src="<?php echo esc_url($space['cover']); ?>" alt="" loading="lazy" />
                                            <?php else : ?>
                                                <span class="hw-profile__hearth-ph" aria-hidden="true"></span>
                                            <?php endif; ?>
                                            <strong><?php echo esc_html($space['label']); ?></strong>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php else : ?>
                                <p class="hw-profile__hint">
                                    <?php esc_html_e('No joined communities yet.', 'default'); ?>
                                    <a href="<?php echo esc_url(home_url('/communities/')); ?>"><?php esc_html_e('Browse rooms', 'default'); ?></a>
                                </p>
                            <?php endif; ?>
                        </div>

                        <?php if ($is_self) : ?>
                        <div class="hw-profile__panel" role="tabpanel" data-panel="library" hidden>
                            <?php if ($continue_cards) : ?>
                                <section class="hw-profile__card">
                                    <div class="hw-profile__card-head"><h2><?php esc_html_e('Continue reading', 'default'); ?></h2></div>
                                    <div class="hw-profile__continue-row">
                                        <?php foreach ($continue_cards as $card) : ?>
                                            <a class="hw-profile__continue-card" href="<?php echo esc_url($card['url']); ?>">
                                                <?php if ($card['thumb'] !== '') : ?>
                                                    <img src="<?php echo esc_url($card['thumb']); ?>" alt="" loading="lazy" />
                                                <?php else : ?>
                                                    <span class="hw-profile__story-ph" aria-hidden="true"></span>
                                                <?php endif; ?>
                                                <strong><?php echo esc_html($card['title']); ?></strong>
                                                <span class="hw-profile__progress-track"><span style="width:<?php echo esc_attr((string) (int) $card['progress']); ?>%"></span></span>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                </section>
                            <?php endif; ?>
                            <?php if ($lib) : ?>
                                <div class="hw-profile__library">
                                    <a class="hw-profile__lib-card" href="<?php echo esc_url($lib['library_url']); ?>">
                                        <strong><?php echo esc_html((string) (int) $lib['continue']); ?></strong>
                                        <span><?php esc_html_e('Continue', 'default'); ?></span>
                                    </a>
                                    <?php foreach (['currently_reading' => __('Currently reading', 'default'), 'completed' => __('Completed', 'default'), 'want_to_read' => __('Want to read', 'default'), 'on_hold' => __('On hold', 'default')] as $sk => $sl) : ?>
                                        <a class="hw-profile__lib-card" href="<?php echo esc_url($lib['library_url']); ?>">
                                            <strong><?php echo esc_html((string) (int) ($lib['shelves'][$sk] ?? 0)); ?></strong>
                                            <span><?php echo esc_html($sl); ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div><!-- .hw-profile__tabs -->
                    </div><!-- .hw-profile__stage -->
                </div>

                <?php if ($is_self) : ?>
                    <aside class="hw-profile__customize" data-hw-profile-customize hidden>
                        <h2 class="hw-profile__customize-title"><?php esc_html_e('Customize', 'default'); ?></h2>
                        <form class="hw-profile__customize-form" data-hw-profile-bio>
                            <label class="hw-profile__field"><?php esc_html_e('Tagline', 'default'); ?>
                                <input type="text" name="tagline" maxlength="120" value="<?php echo esc_attr($cx['tagline']); ?>" placeholder="<?php echo esc_attr__('A line that lingers…', 'default'); ?>" />
                            </label>
                            <label class="hw-profile__field"><?php esc_html_e('About Me', 'default'); ?>
                                <textarea name="bio" rows="4" maxlength="600" placeholder="<?php echo esc_attr__('Tell readers who you are…', 'default'); ?>"><?php echo esc_textarea($bio); ?></textarea>
                            </label>
                            <label class="hw-profile__field"><?php esc_html_e('Location', 'default'); ?>
                                <input type="text" name="location" maxlength="80" value="<?php echo esc_attr($cx['location']); ?>" />
                            </label>
                            <label class="hw-profile__field"><?php esc_html_e('Currently writing', 'default'); ?>
                                <input type="text" name="currently_writing" maxlength="120" value="<?php echo esc_attr($cx['currently_writing']); ?>" />
                            </label>

                            <fieldset class="hw-profile__swatches">
                                <legend><?php esc_html_e('Profile Theme', 'default'); ?></legend>
                                <?php foreach (['ember' => '#1c1410', 'ink' => '#0f1419', 'night' => '#12121a', 'hearth' => '#241810'] as $key => $hex) : ?>
                                    <label class="hw-profile__swatch" title="<?php echo esc_attr($key); ?>">
                                        <input type="radio" name="theme" value="<?php echo esc_attr($key); ?>" <?php checked($cx['theme'], $key); ?> />
                                        <span style="--sw: <?php echo esc_attr($hex); ?>"></span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>

                            <label class="hw-profile__field"><?php esc_html_e('Banner image URL', 'default'); ?>
                                <input type="url" name="banner" value="<?php echo esc_attr($cx['banner']); ?>" placeholder="https://" />
                            </label>

                            <fieldset class="hw-profile__swatches">
                                <legend><?php esc_html_e('Accent Color', 'default'); ?></legend>
                                <?php foreach (['flame' => '#f97316', 'gold' => '#d4a017', 'rose' => '#e11d48', 'jade' => '#10b981'] as $key => $hex) : ?>
                                    <label class="hw-profile__swatch" title="<?php echo esc_attr($key); ?>">
                                        <input type="radio" name="accent" value="<?php echo esc_attr($key); ?>" <?php checked($cx['accent'], $key); ?> />
                                        <span style="--sw: <?php echo esc_attr($hex); ?>"></span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>

                            <fieldset class="hw-profile__swatches">
                                <legend><?php esc_html_e('Profile Frame', 'default'); ?></legend>
                                <?php foreach (['gold', 'silver', 'ember', 'none'] as $key) : ?>
                                    <label class="hw-profile__frame-opt">
                                        <input type="radio" name="frame" value="<?php echo esc_attr($key); ?>" <?php checked($cx['frame'], $key); ?> />
                                        <span><?php echo esc_html(ucfirst($key)); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>

                            <fieldset class="hw-profile__toggles">
                                <legend><?php esc_html_e('About Me Showcase', 'default'); ?></legend>
                                <label><input type="checkbox" name="show_writing" value="1" <?php checked(!empty($cx['show_writing'])); ?> /> <?php esc_html_e('Writing status (author view)', 'default'); ?></label>
                                <label><input type="checkbox" name="show_reading" value="1" <?php checked(!empty($cx['show_reading'])); ?> /> <?php esc_html_e('Currently reading (public)', 'default'); ?></label>
                                <label><input type="checkbox" name="show_location" value="1" <?php checked(!empty($cx['show_location'])); ?> /> <?php esc_html_e('Location', 'default'); ?></label>
                                <label><input type="checkbox" name="show_social" value="1" <?php checked(!empty($cx['show_social'])); ?> /> <?php esc_html_e('Social links', 'default'); ?></label>
                                <label><input type="checkbox" name="show_shelf" value="1" <?php checked(!empty($cx['show_shelf'])); ?> /> <?php esc_html_e('Story shelf (author view)', 'default'); ?></label>
                            </fieldset>

                            <fieldset class="hw-profile__social-fields">
                                <legend><?php esc_html_e('Social Links', 'default'); ?></legend>
                                <label><?php esc_html_e('Twitter / X', 'default'); ?>
                                    <input type="text" name="social_twitter" value="<?php echo esc_attr($cx['social']['twitter']); ?>" placeholder="@handle" />
                                </label>
                                <label><?php esc_html_e('Instagram', 'default'); ?>
                                    <input type="text" name="social_instagram" value="<?php echo esc_attr($cx['social']['instagram']); ?>" placeholder="@handle" />
                                </label>
                                <label><?php esc_html_e('Website', 'default'); ?>
                                    <input type="url" name="social_website" value="<?php echo esc_attr($cx['social']['website']); ?>" placeholder="https://" />
                                </label>
                            </fieldset>

                            <label class="hw-profile__digest">
                                <input type="checkbox" name="digest" value="1" <?php checked($digest_on); ?> />
                                <?php esc_html_e('Email me a weekly community digest', 'default'); ?>
                            </label>

                            <fieldset class="hw-profile__feature-pick">
                                <legend><?php esc_html_e('Featured badges (up to 6)', 'default'); ?></legend>
                                <div class="hw-profile__feature-grid">
                                    <?php
                                    foreach (array_merge($reader_badges, $author_badges) as $row) {
                                        if (!empty($row['locked'])) {
                                            continue;
                                        }
                                        echo hw_profile_render_badge_card($row, true, in_array((string) $row['family'], $featured, true)); // phpcs:ignore
                                    }
                                    ?>
                                </div>
                            </fieldset>

                            <button type="submit" class="hw-profile__btn hw-profile__btn--wide"><?php esc_html_e('Save Changes', 'default'); ?></button>
                            <button type="button" class="hw-profile__btn hw-profile__btn--ghost hw-profile__btn--wide" data-hw-profile-customize-close><?php esc_html_e('Close', 'default'); ?></button>
                            <p class="hw-profile__hint" data-hw-profile-msg hidden></p>
                        </form>
                    </aside>
                <?php endif; ?>
            </div>

            <div class="hw-profile__toast" data-hw-profile-toast hidden role="status"></div>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('hw_profile_enqueue_assets')) {
    function hw_profile_enqueue_assets() {
        if (is_admin() || !hw_profile_is_page()) {
            return;
        }
        $css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteProfile.css';
        $js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteProfile.js';
        $deps = [];
        $uid = get_current_user_id();
        if ($uid <= 0 && isset($_GET['user'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $uid = absint(wp_unslash($_GET['user'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (function_exists('hw_progression_visual_v2_enabled') && hw_progression_visual_v2_enabled($uid)) {
            $prog_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteProgression.css';
            if (is_readable($prog_css)) {
                wp_enqueue_style(
                    'hw-progression',
                    trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteProgression.css',
                    [],
                    (string) filemtime($prog_css)
                );
                $deps[] = 'hw-progression';
            }
        }
        if (is_readable($css)) {
            wp_enqueue_style(
                'hw-profile',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteProfile.css',
                $deps,
                (string) filemtime($css)
            );
        }
        if (is_readable($js)) {
            wp_enqueue_script(
                'hw-profile',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteProfile.js',
                [],
                (string) filemtime($js),
                true
            );
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_profile_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (hw_profile_is_page()) {
        $classes[] = 'hw-profile-page';
        $classes[] = 'hw-hide-entry-title';
        $uid = get_current_user_id();
        if ($uid <= 0 && isset($_GET['user'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $uid = absint(wp_unslash($_GET['user'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (function_exists('hw_progression_visual_v2_enabled') && hw_progression_visual_v2_enabled($uid)) {
            $classes[] = 'hw-progression-v2';
        }
    }
    return $classes;
});

// Take over shortcode from Community when this module loads after it.
add_action('init', static function () {
    if (shortcode_exists('hearthwrite_profile')) {
        remove_shortcode('hearthwrite_profile');
    }
    add_shortcode('hearthwrite_profile', 'hw_profile_rpg_shortcode');
}, 20);

// Canonical profile save (bio + digest). Featured fields use hw_profile_save_featured.
add_action('wp_ajax_hw_profile_save', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('profile_save', 20, 300);
    }
    $uid = get_current_user_id();
    $bio = isset($_POST['bio']) ? sanitize_textarea_field(wp_unslash((string) $_POST['bio'])) : '';
    if (strlen($bio) > 600) {
        $bio = substr($bio, 0, 600);
    }
    update_user_meta($uid, 'hw_profile_bio', $bio);
    $digest = isset($_POST['digest']) && (string) $_POST['digest'] === '1' ? '1' : '0';
    update_user_meta($uid, 'hw_email_community_digest', $digest);
    wp_send_json_success(['ok' => true, 'bio' => $bio, 'digest' => $digest]);
});

add_action('wp_ajax_hw_profile_save_featured', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $uid = get_current_user_id();
    $bio = isset($_POST['bio']) ? sanitize_textarea_field(wp_unslash((string) $_POST['bio'])) : '';
    $bio = mb_substr($bio, 0, 600);
    update_user_meta($uid, 'hw_profile_bio', $bio);
    $digest = !empty($_POST['digest']) ? '1' : '0';
    update_user_meta($uid, 'hw_email_community_digest', $digest);

    $tagline = isset($_POST['tagline']) ? sanitize_text_field(wp_unslash((string) $_POST['tagline'])) : '';
    update_user_meta($uid, 'hw_profile_tagline', mb_substr($tagline, 0, 120));
    $location = isset($_POST['location']) ? sanitize_text_field(wp_unslash((string) $_POST['location'])) : '';
    update_user_meta($uid, 'hw_profile_location', mb_substr($location, 0, 80));
    $currently = isset($_POST['currently_writing']) ? sanitize_text_field(wp_unslash((string) $_POST['currently_writing'])) : '';
    update_user_meta($uid, 'hw_profile_currently_writing', mb_substr($currently, 0, 120));

    $theme = isset($_POST['theme']) ? sanitize_key((string) $_POST['theme']) : 'ember';
    if (!in_array($theme, ['ember', 'ink', 'night', 'hearth'], true)) {
        $theme = 'ember';
    }
    update_user_meta($uid, 'hw_profile_theme', $theme);

    $accent = isset($_POST['accent']) ? sanitize_key((string) $_POST['accent']) : 'flame';
    if (!in_array($accent, ['flame', 'gold', 'rose', 'jade'], true)) {
        $accent = 'flame';
    }
    update_user_meta($uid, 'hw_profile_accent', $accent);

    $frame = isset($_POST['frame']) ? sanitize_key((string) $_POST['frame']) : 'gold';
    if (!in_array($frame, ['gold', 'silver', 'ember', 'none'], true)) {
        $frame = 'gold';
    }
    update_user_meta($uid, 'hw_profile_frame', $frame);

    $banner = isset($_POST['banner']) ? esc_url_raw(wp_unslash((string) $_POST['banner'])) : '';
    update_user_meta($uid, 'hw_profile_banner_url', $banner);

    update_user_meta($uid, 'hw_profile_show_writing', !empty($_POST['show_writing']) ? '1' : '0');
    update_user_meta($uid, 'hw_profile_show_reading', !empty($_POST['show_reading']) ? '1' : '0');
    update_user_meta($uid, 'hw_profile_show_location', !empty($_POST['show_location']) ? '1' : '0');
    update_user_meta($uid, 'hw_profile_show_social', !empty($_POST['show_social']) ? '1' : '0');
    update_user_meta($uid, 'hw_profile_show_shelf', !empty($_POST['show_shelf']) ? '1' : '0');

    $social = [
        'twitter' => isset($_POST['social_twitter']) ? sanitize_text_field(wp_unslash((string) $_POST['social_twitter'])) : '',
        'instagram' => isset($_POST['social_instagram']) ? sanitize_text_field(wp_unslash((string) $_POST['social_instagram'])) : '',
        'website' => isset($_POST['social_website']) ? esc_url_raw(wp_unslash((string) $_POST['social_website'])) : '',
    ];
    update_user_meta($uid, 'hw_profile_social_json', $social);

    $featured = [];
    if (isset($_POST['featured']) && is_array($_POST['featured'])) {
        $featured = array_map('sanitize_key', wp_unslash($_POST['featured']));
    } elseif (isset($_POST['featured_csv'])) {
        $featured = array_filter(array_map('sanitize_key', explode(',', (string) wp_unslash($_POST['featured_csv']))));
    }
    if (function_exists('hw_progression_featured_set')) {
        $highest = function_exists('hw_progression_highest_tiers') ? hw_progression_highest_tiers($uid) : [];
        $featured = array_values(array_filter($featured, static function ($f) use ($highest) {
            return !empty($highest[$f]);
        }));
        hw_progression_featured_set($uid, $featured);
    }
    wp_send_json_success([
        'bio' => $bio,
        'tagline' => $tagline,
        'featured' => $featured,
        'reload' => true,
    ]);
});

add_action('wp_ajax_hw_profile_set_display_mode', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $mode = isset($_POST['mode']) ? sanitize_key((string) $_POST['mode']) : '';
    if (!hw_profile_display_mode_set(get_current_user_id(), $mode)) {
        wp_send_json_error(['message' => 'Invalid mode'], 400);
    }
    wp_send_json_success(['mode' => $mode, 'reload' => true]);
});
