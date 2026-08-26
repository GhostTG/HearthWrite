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
        $wpdb->insert(
            hw_notifications_table(),
            [
                'reader_key' => $reader_key,
                'type' => sanitize_key((string) $type),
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

if (!function_exists('hw_notifications_enqueue_assets')) {
    function hw_notifications_enqueue_assets() {
        if (!hw_notifications_is_page()) {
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
                        $payload = json_decode((string) ($row['payload'] ?? ''), true);
                        if (!is_array($payload)) {
                            $payload = [];
                        }
                        $type = sanitize_key((string) ($row['type'] ?? ''));
                        $meta = hw_notifications_type_meta($type);
                        $copy = function_exists('hw_profile_activity_notification_copy')
                            ? hw_profile_activity_notification_copy($type, $payload)
                            : ['title' => (string) ($payload['title'] ?? __('Update', 'default')), 'detail' => (string) ($payload['story_title'] ?? '')];
                        $title = trim((string) ($copy['title'] ?? ''));
                        $detail = trim((string) ($copy['detail'] ?? ''));
                        if ($title === '') {
                            $title = __('Update', 'default');
                        }
                        $url = (string) ($payload['url'] ?? '');
                        if ($url === '' && !empty($row['chapter_id'])) {
                            $url = (string) get_permalink((int) $row['chapter_id']);
                        }
                        $unread = empty($row['read_at']);
                        $created = (string) ($row['created_at'] ?? '');
                        $time_label = hw_notifications_relative_time($created);
                        $icon_html = function_exists('hw_icon')
                            ? hw_icon($meta['icon'], 'hw-notifications__glyph')
                            : '';
                        $tag = $url !== '' ? 'a' : 'div';
                        $href_attr = $url !== '' ? ' href="' . esc_url($url) . '"' : '';
                        ?>
                        <li
                            class="hw-notifications__item<?php echo $unread ? ' is-unread' : ''; ?>"
                            data-hw-notif-item
                            data-group="<?php echo esc_attr($meta['group']); ?>"
                            data-type="<?php echo esc_attr($type); ?>"
                        >
                            <<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="hw-notifications__card"<?php echo $href_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                                <span class="hw-notifications__icon hw-notifications__icon--<?php echo esc_attr($meta['group']); ?>" aria-hidden="true">
                                    <?php echo $icon_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </span>
                                <div class="hw-notifications__body">
                                    <p class="hw-notifications__item-title"><?php echo esc_html($title); ?></p>
                                    <?php if ($detail !== '') : ?>
                                        <p class="hw-notifications__item-detail"><?php echo esc_html($detail); ?></p>
                                    <?php endif; ?>
                                    <div class="hw-notifications__meta">
                                        <span class="hw-notifications__kind"><?php echo esc_html($meta['kind']); ?></span>
                                        <?php if ($time_label !== '') : ?>
                                            <time class="hw-notifications__time" datetime="<?php echo esc_attr(gmdate('c', (int) strtotime($created))); ?>"><?php echo esc_html($time_label); ?></time>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($url !== '') : ?>
                                    <span class="hw-notifications__chevron" aria-hidden="true">›</span>
                                <?php endif; ?>
                            </<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="hw-notifications__empty" data-hw-notif-empty hidden>
                    <p class="hw-notifications__empty-kicker"><?php echo esc_html__('No matches', 'default'); ?></p>
                    <h2 class="hw-notifications__empty-title"><?php echo esc_html__('Nothing in this filter', 'default'); ?></h2>
                    <p class="hw-notifications__empty-copy"><?php echo esc_html__('Try another filter, or mark notifications as read to tidy the unread view.', 'default'); ?></p>
                </div>
            <?php endif; ?>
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
