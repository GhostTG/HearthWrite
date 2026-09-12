<?php
/**
 * In-app notifications + optional new-chapter email.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_NOTIFICATIONS_DB_VERSION')) {
    define('HW_NOTIFICATIONS_DB_VERSION', '1.0.0');
}

if (!function_exists('hw_notifications_table')) {
    function hw_notifications_table() {
        global $wpdb;
        return $wpdb->prefix . 'hw_notifications';
    }
}

if (!function_exists('hw_notifications_install')) {
    function hw_notifications_install() {
        if (get_option('hw_notifications_db_v') === HW_NOTIFICATIONS_DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = hw_notifications_table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$t} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reader_key VARCHAR(191) NOT NULL,
            type VARCHAR(64) NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            chapter_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            payload LONGTEXT NULL,
            read_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_reader_created (reader_key(120), created_at),
            KEY idx_reader_unread (reader_key(120), read_at),
            KEY idx_story (story_id)
        ) {$charset};");
        update_option('hw_notifications_db_v', HW_NOTIFICATIONS_DB_VERSION, false);
    }
}
add_action('init', 'hw_notifications_install', 14);

if (!function_exists('hw_notifications_insert')) {
    function hw_notifications_insert($reader_key, $type, $story_id, $chapter_id = 0, array $payload = []) {
        global $wpdb;
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($reader_key === '') {
            return 0;
        }
        $type = sanitize_key((string) $type);
        if (!hw_notifications_should_deliver($reader_key, $type)) {
            return 0;
        }
        $wpdb->insert(
            hw_notifications_table(),
            [
                'reader_key' => $reader_key,
                'type' => $type,
                'story_id' => (int) $story_id,
                'chapter_id' => (int) $chapter_id,
                'payload' => wp_json_encode($payload),
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%d', '%d', '%s', '%s']
        );
        return (int) $wpdb->insert_id;
    }
}

if (!function_exists('hw_notifications_pref_catalog')) {
    /**
     * User-facing notification preference keys.
     *
     * @return array<string, array{label:string,desc:string,section:string,inapp:bool,types?:string[]}>
     */
    function hw_notifications_pref_catalog() {
        return [
            'chapters' => [
                'label' => __('New chapters', 'default'),
                'desc' => __('Stories you follow publish a new chapter.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['chapter_publish'],
            ],
            'community' => [
                'label' => __('Community replies', 'default'),
                'desc' => __('Someone replies to a topic you started.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['community_reply'],
            ],
            'reports' => [
                'label' => __('Community reports', 'default'),
                'desc' => __('A reader reports content in your story community.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['community_report'],
            ],
            'arena' => [
                'label' => __('Writing Arena', 'default'),
                'desc' => __('Weekly prompts, placements, and arena milestones.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['arena_prompt_live', 'arena_placement', 'arena_badge'],
            ],
            'badges' => [
                'label' => __('Badges & progression', 'default'),
                'desc' => __('Wanderer and Emberwright badge unlocks.', 'default'),
                'section' => 'inapp',
                'inapp' => true,
                'types' => ['progression_badge'],
            ],
            'email_chapters' => [
                'label' => __('Email new chapters', 'default'),
                'desc' => __('Occasional email when a followed story publishes (capped daily).', 'default'),
                'section' => 'email',
                'inapp' => false,
            ],
        ];
    }
}

if (!function_exists('hw_notifications_default_prefs')) {
    function hw_notifications_default_prefs() {
        $defaults = [];
        foreach (hw_notifications_pref_catalog() as $key => $def) {
            $defaults[$key] = true;
        }
        return $defaults;
    }
}

if (!function_exists('hw_notifications_pref_key_for_type')) {
    function hw_notifications_pref_key_for_type($type) {
        $type = sanitize_key((string) $type);
        foreach (hw_notifications_pref_catalog() as $key => $def) {
            $types = $def['types'] ?? [];
            if (in_array($type, $types, true)) {
                return $key;
            }
        }
        if (strpos($type, 'arena_') === 0) {
            return 'arena';
        }
        return '';
    }
}

if (!function_exists('hw_notifications_user_prefs')) {
    /**
     * @return array<string, bool>
     */
    function hw_notifications_user_prefs($user_id) {
        $user_id = (int) $user_id;
        $defaults = hw_notifications_default_prefs();
        if ($user_id <= 0) {
            return $defaults;
        }
        $stored = get_user_meta($user_id, 'hw_notification_prefs', true);
        if (!is_array($stored)) {
            $stored = [];
        }
        $prefs = $defaults;
        foreach ($defaults as $key => $enabled) {
            if ($key === 'email_chapters') {
                $email_opt = get_user_meta($user_id, 'hw_email_new_chapter', true);
                if ($email_opt === '0' || $email_opt === 0 || $email_opt === false) {
                    $prefs[$key] = false;
                } elseif ($email_opt === '1' || $email_opt === 1) {
                    $prefs[$key] = true;
                }
                continue;
            }
            if (array_key_exists($key, $stored)) {
                $prefs[$key] = !empty($stored[$key]);
            }
        }
        return $prefs;
    }
}

if (!function_exists('hw_notifications_save_user_prefs')) {
    /**
     * @param array<string, mixed> $input
     * @return array<string, bool>
     */
    function hw_notifications_save_user_prefs($user_id, array $input) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return hw_notifications_default_prefs();
        }
        $catalog = hw_notifications_pref_catalog();
        $stored = [];
        $resolved = hw_notifications_default_prefs();
        foreach ($catalog as $key => $def) {
            $enabled = !empty($input[$key]);
            $resolved[$key] = $enabled;
            if ($key === 'email_chapters') {
                update_user_meta($user_id, 'hw_email_new_chapter', $enabled ? '1' : '0');
                continue;
            }
            $stored[$key] = $enabled ? 1 : 0;
        }
        update_user_meta($user_id, 'hw_notification_prefs', $stored);
        return $resolved;
    }
}

if (!function_exists('hw_notifications_should_deliver')) {
    function hw_notifications_should_deliver($reader_key, $type) {
        if (strpos((string) $reader_key, 'user_') !== 0) {
            return true;
        }
        $user_id = (int) substr((string) $reader_key, 5);
        if ($user_id <= 0) {
            return true;
        }
        $pref_key = hw_notifications_pref_key_for_type($type);
        if ($pref_key === '') {
            return true;
        }
        $prefs = hw_notifications_user_prefs($user_id);
        return !empty($prefs[$pref_key]);
    }
}

if (!function_exists('hw_notifications_notify_community_reply')) {
    /**
     * Notify topic OP when someone replies in Community (skip self).
     */
    function hw_notifications_notify_community_reply($topic, $reply_author_id, $reply_id = 0) {
        if (!is_array($topic) || !function_exists('hw_notifications_insert')) {
            return;
        }
        $op_id = (int) ($topic['author_user_id'] ?? 0);
        $reply_author_id = (int) $reply_author_id;
        if ($op_id <= 0 || $reply_author_id <= 0 || $op_id === $reply_author_id) {
            return;
        }
        $scope_type = sanitize_key((string) ($topic['scope_type'] ?? ''));
        $scope_id = (int) ($topic['scope_id'] ?? 0);
        $topic_id = (int) ($topic['id'] ?? 0);
        $story_id = ($scope_type === 'story') ? $scope_id : 0;
        $space_label = function_exists('hw_community_scope_label')
            ? hw_community_scope_label($scope_type, $scope_id)
            : __('Community', 'default');
        $url = function_exists('hw_community_space_url')
            ? add_query_arg('hw_topic', $topic_id, hw_community_space_url($scope_type, $scope_id))
            : home_url('/communities/');
        $author_name = (string) get_the_author_meta('display_name', $reply_author_id);
        if ($author_name === '') {
            $author_name = __('A reader', 'default');
        }
        hw_notifications_insert(
            'user_' . $op_id,
            'community_reply',
            $story_id,
            0,
            [
                'url' => $url,
                'title' => sprintf(
                    /* translators: 1: replier name, 2: topic title */
                    __('Reply from %1$s on “%2$s”', 'default'),
                    $author_name,
                    (string) ($topic['title'] ?? __('your topic', 'default'))
                ),
                'story_title' => sprintf(
                    /* translators: %s: community space label */
                    __('Reply in %s community', 'default'),
                    $space_label
                ),
                'topic_id' => $topic_id,
                'reply_id' => (int) $reply_id,
            ]
        );
    }
}

if (!function_exists('hw_notifications_notify_community_report')) {
    /**
     * Notify story author(s) when a report opens on their story Community space.
     */
    function hw_notifications_notify_community_report($scope_type, $scope_id, $target_type, $target_id, $reporter_id = 0) {
        if (!function_exists('hw_notifications_insert')) {
            return;
        }
        $scope_type = sanitize_key((string) $scope_type);
        $scope_id = (int) $scope_id;
        $reporter_id = (int) $reporter_id;
        if ($scope_type !== 'story' || $scope_id <= 0) {
            return;
        }
        $author_id = (int) get_post_field('post_author', $scope_id);
        if ($author_id <= 0 || $author_id === $reporter_id) {
            return;
        }
        $space_label = function_exists('hw_community_scope_label')
            ? hw_community_scope_label('story', $scope_id)
            : get_the_title($scope_id);
        $url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('community', ['story_id' => $scope_id])
            : add_query_arg(['hw_dashboard' => 'community', 'story_id' => $scope_id], home_url('/studio/'));
        hw_notifications_insert(
            'user_' . $author_id,
            'community_report',
            $scope_id,
            0,
            [
                'url' => $url,
                'title' => sprintf(
                    /* translators: 1: target type, 2: story title */
                    __('New report on a %1$s in “%2$s”', 'default'),
                    $target_type === 'reply' ? __('reply', 'default') : __('topic', 'default'),
                    get_the_title($scope_id)
                ),
                'story_title' => sprintf(
                    /* translators: %s: community space label */
                    __('New report in %s community', 'default'),
                    $space_label
                ),
                'target_type' => sanitize_key((string) $target_type),
                'target_id' => (int) $target_id,
            ]
        );
    }
}

if (!function_exists('hw_notifications_fanout_chapter_publish')) {
    function hw_notifications_fanout_chapter_publish($chapter_id) {
        $chapter_id = (int) $chapter_id;
        if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter') {
            return;
        }
        $story_id = (int) get_post_meta($chapter_id, 'story', true);
        if ($story_id <= 0 || !function_exists('hw_table_name')) {
            return;
        }
        global $wpdb;
        $tbl = hw_table_name('hw_reader_interactions');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return;
        }
        $followers = $wpdb->get_col($wpdb->prepare(
            "SELECT reader_key FROM {$tbl} WHERE story_id=%d AND interaction_type='follow' LIMIT 2000",
            $story_id
        ));
        $title = get_the_title($chapter_id);
        $story_title = get_the_title($story_id);
        $url = get_permalink($chapter_id);
        $n = 0;
        foreach ($followers ?: [] as $rk) {
            if ($n >= 500) {
                break;
            }
            hw_notifications_insert($rk, 'chapter_publish', $story_id, $chapter_id, [
                'title' => $title,
                'story_title' => $story_title,
                'url' => $url,
            ]);
            $n++;
            // Email for user_* keys with opt-in (default on).
            if (strpos($rk, 'user_') === 0) {
                $uid = (int) substr($rk, 5);
                if ($uid > 0) {
                    hw_notifications_maybe_email_new_chapter($uid, $story_title, $title, $url);
                }
            }
        }
    }
}

add_action('transition_post_status', static function ($new, $old, $post) {
    if (!$post instanceof WP_Post || $post->post_type !== 'chapter') {
        return;
    }
    if ($new === 'publish' && $old !== 'publish') {
        hw_notifications_fanout_chapter_publish((int) $post->ID);
    }
}, 20, 3);

if (!function_exists('hw_notifications_maybe_email_new_chapter')) {
    function hw_notifications_maybe_email_new_chapter($user_id, $story_title, $chapter_title, $url) {
        $user_id = (int) $user_id;
        $user = get_user_by('id', $user_id);
        if (!$user || !$user->user_email) {
            return;
        }
        $opt = get_user_meta($user_id, 'hw_email_new_chapter', true);
        if ($opt === '0' || $opt === 0) {
            return;
        }
        $day_key = 'hw_email_nc_' . $user_id . '_' . gmdate('Ymd');
        $sent = (int) get_transient($day_key);
        if ($sent >= 8) {
            return;
        }
        set_transient($day_key, $sent + 1, DAY_IN_SECONDS);
        $subject = sprintf('[%s] New chapter: %s', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), $chapter_title);
        $body = "A story you follow published a new chapter.\n\nStory: {$story_title}\nChapter: {$chapter_title}\n{$url}\n";
        wp_mail($user->user_email, $subject, $body);
    }
}

if (!function_exists('hw_notifications_unread_count')) {
    function hw_notifications_unread_count($reader_key) {
        global $wpdb;
        $t = hw_notifications_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return 0;
        }
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$t} WHERE reader_key=%s AND read_at IS NULL",
            $reader_key
        ));
    }
}

add_filter('hw_global_nav_notification_count', static function ($count, $user_id) {
    if (!is_user_logged_in()) {
        return (int) $count;
    }
    $key = 'user_' . (int) $user_id;
    return hw_notifications_unread_count($key);
}, 10, 2);

if (!function_exists('hw_notifications_is_page')) {
    function hw_notifications_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        return $post->post_name === 'notifications'
            || has_shortcode((string) $post->post_content, 'hearthwrite_notifications');
    }
}

if (!function_exists('hw_notifications_relative_time')) {
    function hw_notifications_relative_time($mysql_datetime) {
        $mysql_datetime = trim((string) $mysql_datetime);
        if ($mysql_datetime === '') {
            return '';
        }
        $ts = strtotime($mysql_datetime);
        if (!$ts) {
            return $mysql_datetime;
        }
        $diff = human_time_diff($ts, current_time('timestamp'));
        /* translators: %s: relative time (e.g. "2 hours") */
        return sprintf(__('%s ago', 'default'), $diff);
    }
}

if (!function_exists('hw_notifications_type_meta')) {
    /**
     * @return array{group:string,kind:string,icon:string}
     */
    function hw_notifications_type_meta($type) {
        $type = sanitize_key((string) $type);
        if ($type === 'chapter_publish') {
            return [
                'group' => 'chapters',
                'kind' => __('Chapter', 'default'),
                'icon' => 'book',
            ];
        }
        if ($type === 'community_reply' || $type === 'community_report') {
            return [
                'group' => 'community',
                'kind' => $type === 'community_report' ? __('Report', 'default') : __('Community', 'default'),
                'icon' => 'chat',
            ];
        }
        if (strpos($type, 'arena_') === 0) {
            $kind = __('Arena', 'default');
            if ($type === 'arena_badge') {
                $kind = __('Badge', 'default');
            } elseif ($type === 'arena_placement') {
                $kind = __('Placement', 'default');
            } elseif ($type === 'arena_prompt_live') {
                $kind = __('Prompt', 'default');
            }
            return [
                'group' => strpos($type, 'badge') !== false ? 'badges' : 'arena',
                'kind' => $kind,
                'icon' => strpos($type, 'badge') !== false ? 'gift' : 'trophy',
            ];
        }
        if ($type === 'progression_badge') {
            return [
                'group' => 'badges',
                'kind' => __('Badge', 'default'),
                'icon' => 'gift',
            ];
        }
        return [
            'group' => 'other',
            'kind' => __('Update', 'default'),
            'icon' => 'bell',
        ];
    }
}

if (!function_exists('hw_notifications_card_view')) {
    /**
     * Presentation layer for inbox cards — separates headline, context, and accents.
     *
     * @param array<string,mixed> $payload
     * @param array{title:string,detail:string} $copy
     * @return array{
     *   headline:string,
     *   context:string,
     *   eyebrow:string,
     *   action:string,
     *   thumb_url:string,
     *   highlight:string
     * }
     */
    function hw_notifications_card_view($type, array $payload, array $meta, array $copy, $story_id = 0) {
        $type = sanitize_key((string) $type);
        $story_id = (int) $story_id;
        $headline = trim((string) ($copy['title'] ?? ''));
        $context = trim((string) ($copy['detail'] ?? ''));
        $story_title = trim((string) ($payload['story_title'] ?? ''));
        $thumb_url = '';
        $highlight = '';
        $eyebrow = (string) ($meta['kind'] ?? __('Update', 'default'));
        $action = __('Open', 'default');

        if ($type === 'chapter_publish') {
            $eyebrow = __('New chapter', 'default');
            $action = __('Read chapter', 'default');
            if ($story_title !== '' && $context === '') {
                $context = $story_title;
            }
            if ($story_id > 0) {
                $thumb_url = (string) get_the_post_thumbnail_url($story_id, 'thumbnail');
            }
        } elseif ($type === 'community_reply') {
            $eyebrow = __('Community reply', 'default');
            $action = __('View thread', 'default');
        } elseif ($type === 'community_report') {
            $eyebrow = __('Moderation', 'default');
            $action = __('Review report', 'default');
        } elseif ($type === 'arena_placement') {
            $eyebrow = __('Weekly Prompt', 'default');
            $action = __('See leaderboard', 'default');
            if (preg_match('/#\s*(\d+)/', $headline, $m)) {
                $highlight = '#' . $m[1];
                $headline = sprintf(
                    /* translators: %s: placement rank number */
                    __('You placed %s this week', 'default'),
                    '#' . $m[1]
                );
            } else {
                $headline = __('Leaderboard placement unlocked', 'default');
            }
            $context = '';
        } elseif ($type === 'arena_prompt_live') {
            $eyebrow = __('Prompt live', 'default');
            $action = __('Write now', 'default');
            $context = '';
        } elseif ($type === 'arena_badge') {
            $eyebrow = __('Arena badge', 'default');
            $action = __('View badge', 'default');
            $context = '';
        } elseif ($type === 'progression_badge') {
            $eyebrow = __('Badge unlocked', 'default');
            $action = __('View profile', 'default');
            $context = '';
        } elseif (($meta['group'] ?? '') === 'arena') {
            $action = __('Open Arena', 'default');
        } elseif (($meta['group'] ?? '') === 'badges') {
            $action = __('View badge', 'default');
        }

        if ($headline === '') {
            $headline = __('Notification', 'default');
        }

        return [
            'headline' => $headline,
            'context' => $context,
            'eyebrow' => $eyebrow,
            'action' => $action,
            'thumb_url' => $thumb_url,
            'highlight' => $highlight,
        ];
    }
}

if (!function_exists('hw_notifications_activity_card_group')) {
    function hw_notifications_activity_card_group($filter_group, $kind = '') {
        $filter_group = sanitize_key((string) $filter_group);
        $kind = sanitize_key((string) $kind);
        if ($kind === 'notification') {
            return '';
        }
        $map = [
            'community' => 'community',
            'arena' => 'arena',
            'achievements' => 'badges',
            'notifications' => 'other',
            'writing' => 'chapters',
            'reading' => 'chapters',
            'quests' => 'badges',
        ];
        return $map[$filter_group] ?? 'other';
    }
}

if (!function_exists('hw_notifications_activity_icon_name')) {
    function hw_notifications_activity_icon_name($icon) {
        $icon = sanitize_key((string) $icon);
        $map = [
            'spark' => 'sparkles',
            'medal' => 'gift',
        ];
        if (isset($map[$icon])) {
            return $map[$icon];
        }
        return $icon !== '' ? $icon : 'bell';
    }
}

if (!function_exists('hw_notifications_card_args_from_row')) {
    /**
     * @param array<string,mixed> $row DB notification row or profile activity item
     * @return array<string,mixed>
     */
    function hw_notifications_card_args_from_row(array $row, array $opts = []) {
        $show_time = !array_key_exists('show_time', $opts) || !empty($opts['show_time']);
        $is_activity = !empty($opts['activity']);
        $filter_group = sanitize_key((string) ($row['filter_group'] ?? ''));
        $kind = sanitize_key((string) ($row['kind'] ?? ''));

        if ($is_activity && $kind === 'notification' && !empty($row['notification_type'])) {
            $type = sanitize_key((string) $row['notification_type']);
            $payload = is_array($row['notification_payload'] ?? null) ? $row['notification_payload'] : [];
            $meta = hw_notifications_type_meta($type);
            $copy = hw_profile_activity_notification_copy($type, $payload);
            $story_id = (int) ($row['story_id'] ?? 0);
            $card_view = hw_notifications_card_view($type, $payload, $meta, $copy, $story_id);
            $at = (int) ($row['at'] ?? 0);
            return [
                'type' => $type,
                'group' => $meta['group'],
                'eyebrow' => $card_view['eyebrow'],
                'headline' => $card_view['headline'],
                'context' => $card_view['context'],
                'highlight' => $card_view['highlight'],
                'thumb_url' => $card_view['thumb_url'],
                'icon' => $meta['icon'],
                'url' => (string) ($row['url'] ?? ''),
                'time_label' => ($show_time && $at > 0 && function_exists('hw_profile_format_activity_time'))
                    ? hw_profile_format_activity_time($at)
                    : '',
                'time_datetime' => $at > 0 ? gmdate('c', $at) : '',
                'unread' => !empty($row['unread']),
                'filter_group' => $filter_group !== '' ? $filter_group : 'notifications',
            ];
        }

        if (!$is_activity && !empty($row['type'])) {
            $type = sanitize_key((string) $row['type']);
            $payload = json_decode((string) ($row['payload'] ?? ''), true);
            if (!is_array($payload)) {
                $payload = [];
            }
            $meta = hw_notifications_type_meta($type);
            $copy = function_exists('hw_profile_activity_notification_copy')
                ? hw_profile_activity_notification_copy($type, $payload)
                : ['title' => (string) ($payload['title'] ?? __('Update', 'default')), 'detail' => (string) ($payload['story_title'] ?? '')];
            $story_id = (int) ($row['story_id'] ?? 0);
            $card_view = hw_notifications_card_view($type, $payload, $meta, $copy, $story_id);
            $created = (string) ($row['created_at'] ?? '');
            $url = (string) ($payload['url'] ?? '');
            if ($url === '' && !empty($row['chapter_id'])) {
                $url = (string) get_permalink((int) $row['chapter_id']);
            }
            return [
                'type' => $type,
                'group' => $meta['group'],
                'eyebrow' => $card_view['eyebrow'],
                'headline' => $card_view['headline'],
                'context' => $card_view['context'],
                'highlight' => $card_view['highlight'],
                'thumb_url' => $card_view['thumb_url'],
                'icon' => $meta['icon'],
                'url' => $url,
                'time_label' => $show_time ? hw_notifications_relative_time($created) : '',
                'time_datetime' => $created !== '' ? gmdate('c', (int) strtotime($created)) : '',
                'unread' => empty($row['read_at']),
                'filter_group' => $meta['group'],
            ];
        }

        $groups = function_exists('hw_profile_activity_filter_groups')
            ? hw_profile_activity_filter_groups(true)
            : [];
        $group = hw_notifications_activity_card_group($filter_group, $kind);
        $eyebrow = isset($groups[$filter_group]) ? (string) $groups[$filter_group] : ucfirst($filter_group);
        $at = (int) ($row['at'] ?? 0);
        $detail = trim((string) ($row['detail'] ?? ''));

        return [
            'type' => $kind !== '' ? $kind : $filter_group,
            'group' => $group !== '' ? $group : 'other',
            'eyebrow' => $eyebrow,
            'headline' => trim((string) ($row['title'] ?? '')),
            'context' => $detail,
            'highlight' => '',
            'thumb_url' => '',
            'icon' => hw_notifications_activity_icon_name((string) ($row['icon'] ?? 'bell')),
            'url' => (string) ($row['url'] ?? ''),
            'time_label' => ($show_time && $at > 0 && function_exists('hw_profile_format_activity_time'))
                ? hw_profile_format_activity_time($at)
                : '',
            'time_datetime' => $at > 0 ? gmdate('c', $at) : '',
            'unread' => false,
            'filter_group' => $filter_group !== '' ? $filter_group : 'achievements',
        ];
    }
}

if (!function_exists('hw_notifications_render_feed_item')) {
    /**
     * @param array<string,mixed> $args
     */
    function hw_notifications_render_feed_item(array $args) {
        $type = sanitize_key((string) ($args['type'] ?? ''));
        $group = sanitize_key((string) ($args['group'] ?? 'other'));
        $eyebrow = trim((string) ($args['eyebrow'] ?? ''));
        $headline = trim((string) ($args['headline'] ?? ''));
        $context = trim((string) ($args['context'] ?? ''));
        $highlight = trim((string) ($args['highlight'] ?? ''));
        $thumb_url = trim((string) ($args['thumb_url'] ?? ''));
        $icon = sanitize_key((string) ($args['icon'] ?? 'bell'));
        $url = trim((string) ($args['url'] ?? ''));
        $time_label = trim((string) ($args['time_label'] ?? ''));
        $time_datetime = trim((string) ($args['time_datetime'] ?? ''));
        $unread = !empty($args['unread']);
        $filter_group = sanitize_key((string) ($args['filter_group'] ?? $group));

        if ($headline === '') {
            $headline = __('Update', 'default');
        }
        if ($eyebrow === '') {
            $eyebrow = __('Update', 'default');
        }

        $item_classes = [
            'hw-notifications__item',
            'hw-notifications__item--' . sanitize_html_class($group),
        ];
        if ($type !== '') {
            $item_classes[] = 'hw-notifications__item--' . sanitize_html_class($type);
        }
        if ($unread) {
            $item_classes[] = 'is-unread';
        }

        $tag = $url !== '' ? 'a' : 'div';
        $href_attr = $url !== '' ? ' href="' . esc_url($url) . '"' : '';
        $icon_html = function_exists('hw_icon') ? hw_icon($icon, 'hw-notifications__glyph') : '';

        ob_start();
        ?>
        <li
            class="<?php echo esc_attr(implode(' ', $item_classes)); ?>"
            data-hw-notif-item
            data-group="<?php echo esc_attr($group); ?>"
            data-type="<?php echo esc_attr($type); ?>"
            data-activity-group="<?php echo esc_attr($filter_group); ?>"
        >
            <<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                class="hw-notifications__card hw-notifications__card--<?php echo esc_attr($group); ?>"
                <?php echo $href_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            >
                <span class="hw-notifications__card-accent" aria-hidden="true"></span>

                <?php if ($thumb_url !== '') : ?>
                    <span class="hw-notifications__thumb">
                        <img src="<?php echo esc_url($thumb_url); ?>" alt="" loading="lazy" decoding="async">
                    </span>
                <?php else : ?>
                    <span class="hw-notifications__icon hw-notifications__icon--<?php echo esc_attr($group); ?>" aria-hidden="true">
                        <?php if ($highlight !== '') : ?>
                            <span class="hw-notifications__icon-highlight"><?php echo esc_html($highlight); ?></span>
                        <?php else : ?>
                            <?php echo $icon_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>

                <div class="hw-notifications__body">
                    <div class="hw-notifications__card-top">
                        <span class="hw-notifications__eyebrow"><?php echo esc_html($eyebrow); ?></span>
                        <?php if ($time_label !== '') : ?>
                            <time class="hw-notifications__time"<?php echo $time_datetime !== '' ? ' datetime="' . esc_attr($time_datetime) . '"' : ''; ?>><?php echo esc_html($time_label); ?></time>
                        <?php endif; ?>
                    </div>
                    <p class="hw-notifications__item-title"><?php echo esc_html($headline); ?></p>
                    <?php if ($context !== '') : ?>
                        <p class="hw-notifications__item-detail"><?php echo esc_html($context); ?></p>
                    <?php endif; ?>
                </div>

                <?php if ($url !== '') : ?>
                    <span class="hw-notifications__chevron" aria-hidden="true">›</span>
                <?php endif; ?>
            </<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
        </li>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_notifications_enqueue_card_styles')) {
    function hw_notifications_enqueue_card_styles() {
        static $done = false;
        if ($done) {
            return;
        }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $css = $dir . 'CSS/HearthWriteNotifications.css';
        if (!is_readable($css)) {
            return;
        }
        $deps = [];
        if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
            $deps[] = 'kchw-hw-design-tokens';
        }
        if (wp_style_is('kchw-hw-fonts', 'registered') || wp_style_is('kchw-hw-fonts', 'enqueued')) {
            $deps[] = 'kchw-hw-fonts';
        }
        wp_enqueue_style('hw-notifications', $uri . 'CSS/HearthWriteNotifications.css', $deps, (string) filemtime($css));
        $done = true;
    }
}

if (!function_exists('hw_notifications_enqueue_assets')) {
    function hw_notifications_enqueue_assets() {
        if (!hw_notifications_is_page()) {
            return;
        }
        hw_notifications_enqueue_card_styles();
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $js = $dir . 'JS/HearthWriteNotifications.js';
        if (is_readable($js) && is_user_logged_in()) {
            wp_enqueue_script('hw-notifications', $uri . 'JS/HearthWriteNotifications.js', [], (string) filemtime($js), true);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_notifications_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (function_exists('hw_notifications_is_page') && hw_notifications_is_page()) {
        $classes[] = 'hw-notifications-page';
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

if (!function_exists('hw_notifications_shortcode')) {
    function hw_notifications_shortcode() {
        $login_url = wp_login_url(home_url('/notifications/'));
        if (!is_user_logged_in()) {
            ob_start();
            ?>
            <div class="hw-notifications hw-notifications--gate" data-hw-notifications>
                <div class="hw-notifications__bloom" aria-hidden="true"></div>
                <header class="hw-notifications__mast">
                    <div class="hw-notifications__mast-copy">
                        <p class="hw-notifications__kicker"><?php echo esc_html__('Inbox', 'default'); ?></p>
                        <h1 class="hw-notifications__title"><?php echo esc_html__('Notifications', 'default'); ?></h1>
                        <p class="hw-notifications__lede"><?php echo esc_html__('Chapters, community replies, and hearth milestones — gathered in one place.', 'default'); ?></p>
                    </div>
                </header>
                <div class="hw-notifications__gate">
                    <p class="hw-notifications__gate-kicker"><?php echo esc_html__('Sign in', 'default'); ?></p>
                    <h2 class="hw-notifications__gate-title"><?php echo esc_html__('Your hearth is waiting', 'default'); ?></h2>
                    <p class="hw-notifications__gate-copy"><?php echo esc_html__('Log in to see new chapters from stories you follow, community replies, and badge unlocks.', 'default'); ?></p>
                    <a class="hw-notifications__gate-cta" href="<?php echo esc_url($login_url); ?>"><?php echo esc_html__('Log in', 'default'); ?></a>
                </div>
            </div>
            <?php
            return (string) ob_get_clean();
        }

        $key = 'user_' . get_current_user_id();
        global $wpdb;
        $t = hw_notifications_table();
        $rows = [];
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$t} WHERE reader_key=%s ORDER BY created_at DESC LIMIT 50",
                $key
            ), ARRAY_A) ?: [];
        }
        $unread_total = function_exists('hw_notifications_unread_count')
            ? hw_notifications_unread_count($key)
            : 0;
        $user_id = get_current_user_id();
        $prefs = hw_notifications_user_prefs($user_id);
        $pref_catalog = hw_notifications_pref_catalog();
        $nonce = wp_create_nonce('hw_story_nonce');
        $ajax = admin_url('admin-ajax.php');
        $filters = [
            'all' => __('All', 'default'),
            'unread' => __('Unread', 'default'),
            'chapters' => __('Chapters', 'default'),
            'community' => __('Community', 'default'),
            'arena' => __('Arena', 'default'),
            'badges' => __('Badges', 'default'),
        ];

        ob_start();
        ?>
        <div
            class="hw-notifications"
            data-hw-notifications
            data-ajax="<?php echo esc_url($ajax); ?>"
            data-nonce="<?php echo esc_attr($nonce); ?>"
        >
            <div class="hw-notifications__bloom" aria-hidden="true"></div>
            <header class="hw-notifications__mast">
                <div class="hw-notifications__mast-copy">
                    <p class="hw-notifications__kicker"><?php echo esc_html__('Inbox', 'default'); ?></p>
                    <h1 class="hw-notifications__title"><?php echo esc_html__('Notifications', 'default'); ?></h1>
                    <p class="hw-notifications__lede"><?php echo esc_html__('Chapters, community replies, and hearth milestones — gathered in one place.', 'default'); ?></p>
                </div>
                <div class="hw-notifications__mast-actions">
                    <span class="hw-notifications__unread-pill" data-hw-notif-unread-pill<?php echo $unread_total > 0 ? '' : ' hidden'; ?>>
                        <span data-hw-notif-unread-count><?php echo esc_html((string) $unread_total); ?></span>
                        <?php echo esc_html__('unread', 'default'); ?>
                    </span>
                    <button type="button" class="hw-notifications__mark-all" data-hw-notif-mark-all<?php echo $unread_total > 0 ? '' : ' disabled'; ?>>
                        <?php echo esc_html__('Mark all read', 'default'); ?>
                    </button>
                </div>
            </header>

            <div class="hw-notifications__layout">
                <div class="hw-notifications__main">
                    <div class="hw-notifications__filters" role="toolbar" aria-label="<?php echo esc_attr__('Filter notifications', 'default'); ?>">
                        <?php foreach ($filters as $fkey => $flabel) : ?>
                            <button
                                type="button"
                                class="hw-notifications__filter<?php echo $fkey === 'all' ? ' is-active' : ''; ?>"
                                data-hw-notif-filter="<?php echo esc_attr($fkey); ?>"
                            ><?php echo esc_html($flabel); ?></button>
                        <?php endforeach; ?>
                    </div>

                    <?php if (!$rows) : ?>
                        <div class="hw-notifications__empty" data-hw-notif-empty>
                            <p class="hw-notifications__empty-kicker"><?php echo esc_html__('Quiet hearth', 'default'); ?></p>
                            <h2 class="hw-notifications__empty-title"><?php echo esc_html__('No notifications yet', 'default'); ?></h2>
                            <p class="hw-notifications__empty-copy"><?php echo esc_html__('Follow stories and join communities — new chapters and replies will land here.', 'default'); ?></p>
                        </div>
                    <?php else : ?>
                        <ul class="hw-notifications__feed" data-hw-notif-feed>
                            <?php foreach ($rows as $row) :
                                $card_args = hw_notifications_card_args_from_row($row, ['show_time' => true]);
                                echo hw_notifications_render_feed_item($card_args); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            endforeach; ?>
                        </ul>
                        <div class="hw-notifications__empty" data-hw-notif-empty hidden>
                            <p class="hw-notifications__empty-kicker"><?php echo esc_html__('No matches', 'default'); ?></p>
                            <h2 class="hw-notifications__empty-title"><?php echo esc_html__('Nothing in this filter', 'default'); ?></h2>
                            <p class="hw-notifications__empty-copy"><?php echo esc_html__('Try another filter, or mark notifications as read to tidy the unread view.', 'default'); ?></p>
                        </div>
                    <?php endif; ?>
                </div>

                <aside class="hw-notifications__settings" aria-labelledby="hw-notif-settings-title">
                    <div class="hw-notifications__settings-panel">
                        <header class="hw-notifications__settings-head">
                            <p class="hw-notifications__settings-kicker"><?php echo esc_html__('Preferences', 'default'); ?></p>
                            <h2 class="hw-notifications__settings-title" id="hw-notif-settings-title"><?php echo esc_html__('Notification settings', 'default'); ?></h2>
                            <p class="hw-notifications__settings-lede"><?php echo esc_html__('Choose what reaches your inbox and email.', 'default'); ?></p>
                        </header>

                        <form class="hw-notifications__settings-form" data-hw-notif-settings-form novalidate>
                            <fieldset class="hw-notifications__settings-group">
                                <legend><?php echo esc_html__('In-app', 'default'); ?></legend>
                                <?php foreach ($pref_catalog as $pref_key => $pref_def) :
                                    if (($pref_def['section'] ?? '') !== 'inapp') {
                                        continue;
                                    }
                                    $checked = !empty($prefs[$pref_key]);
                                    $input_id = 'hw-notif-pref-' . sanitize_html_class($pref_key);
                                    ?>
                                    <label class="hw-notifications__toggle" for="<?php echo esc_attr($input_id); ?>">
                                        <span class="hw-notifications__toggle-copy">
                                            <span class="hw-notifications__toggle-label"><?php echo esc_html($pref_def['label']); ?></span>
                                            <span class="hw-notifications__toggle-desc"><?php echo esc_html($pref_def['desc']); ?></span>
                                        </span>
                                        <input
                                            type="checkbox"
                                            class="hw-notifications__toggle-input"
                                            id="<?php echo esc_attr($input_id); ?>"
                                            name="<?php echo esc_attr($pref_key); ?>"
                                            value="1"
                                            data-hw-notif-pref="<?php echo esc_attr($pref_key); ?>"
                                            <?php checked($checked); ?>
                                        >
                                        <span class="hw-notifications__toggle-track" aria-hidden="true">
                                            <span class="hw-notifications__toggle-thumb"></span>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>

                            <fieldset class="hw-notifications__settings-group">
                                <legend><?php echo esc_html__('Email', 'default'); ?></legend>
                                <?php foreach ($pref_catalog as $pref_key => $pref_def) :
                                    if (($pref_def['section'] ?? '') !== 'email') {
                                        continue;
                                    }
                                    $checked = !empty($prefs[$pref_key]);
                                    $input_id = 'hw-notif-pref-' . sanitize_html_class($pref_key);
                                    ?>
                                    <label class="hw-notifications__toggle" for="<?php echo esc_attr($input_id); ?>">
                                        <span class="hw-notifications__toggle-copy">
                                            <span class="hw-notifications__toggle-label"><?php echo esc_html($pref_def['label']); ?></span>
                                            <span class="hw-notifications__toggle-desc"><?php echo esc_html($pref_def['desc']); ?></span>
                                        </span>
                                        <input
                                            type="checkbox"
                                            class="hw-notifications__toggle-input"
                                            id="<?php echo esc_attr($input_id); ?>"
                                            name="<?php echo esc_attr($pref_key); ?>"
                                            value="1"
                                            data-hw-notif-pref="<?php echo esc_attr($pref_key); ?>"
                                            <?php checked($checked); ?>
                                        >
                                        <span class="hw-notifications__toggle-track" aria-hidden="true">
                                            <span class="hw-notifications__toggle-thumb"></span>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>

                            <p class="hw-notifications__settings-status" data-hw-notif-settings-status role="status" aria-live="polite"></p>
                        </form>
                    </div>
                </aside>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_notifications', 'hw_notifications_shortcode');

if (!function_exists('hw_notifications_ensure_page')) {
    function hw_notifications_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_notifications_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path('notifications', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_notifications')) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[hearthwrite_notifications]']);
            }
            update_option('hw_notifications_page_id', $existing->ID);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => 'Notifications',
            'post_name' => 'notifications',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_notifications]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_notifications_page_id', (int) $page_id);
        }
    }
}
add_action('init', 'hw_notifications_ensure_page', 13);

add_action('wp_ajax_hw_notifications_mark_read', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    global $wpdb;
    $t = hw_notifications_table();
    $key = 'user_' . get_current_user_id();
    $wpdb->query($wpdb->prepare(
        "UPDATE {$t} SET read_at=%s WHERE reader_key=%s AND read_at IS NULL",
        current_time('mysql'),
        $key
    ));
    wp_send_json_success(['unread' => 0]);
});

add_action('wp_ajax_hw_notifications_save_prefs', static function () {
    check_ajax_referer('hw_story_nonce', 'nonce');
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }
    $raw = isset($_POST['prefs']) ? wp_unslash($_POST['prefs']) : '';
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        $input = is_array($decoded) ? $decoded : [];
    } else {
        $input = [];
        foreach (hw_notifications_pref_catalog() as $key => $def) {
            $input[$key] = !empty($_POST[$key]);
        }
    }
    $prefs = hw_notifications_save_user_prefs(get_current_user_id(), $input);
    wp_send_json_success(['prefs' => $prefs]);
});
