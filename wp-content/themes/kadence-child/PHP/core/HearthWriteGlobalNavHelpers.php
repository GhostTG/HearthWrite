<?php
/**
 * Split module from HearthWriteGlobalNav.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_GLOBAL_NAV_BUNDLE_TTL')) define('HW_GLOBAL_NAV_BUNDLE_TTL', 300);
if (!defined('HW_GLOBAL_NAV_RECENT_NOTIFS_TTL')) define('HW_GLOBAL_NAV_RECENT_NOTIFS_TTL', 300);
if (!defined('HW_GLOBAL_NAV_CREATOR_STORIES_TTL')) define('HW_GLOBAL_NAV_CREATOR_STORIES_TTL', 300);

if (!function_exists('hw_global_nav_invalidate_user_bundle')) {
    /** Clear the consolidated 5-min per-user GlobalNav transient bundle. */
    function hw_global_nav_invalidate_user_bundle(int $user_id): void {
        $user_id = absint($user_id);
        if ($user_id <= 0) return;
        $key = 'hw_nav_bundle_u_' . $user_id;
        wp_cache_delete($key, 'hw_global_nav');
        delete_transient($key);
    }
}
if (!function_exists('hw_global_nav_invalidate_recent_notifs_cache')) {
    function hw_global_nav_invalidate_recent_notifs_cache(int $user_id): void {
        hw_global_nav_invalidate_user_bundle($user_id);
    }
}
foreach (['wp_ajax_hw_notifications_mark_read', 'wp_ajax_hw_dm_mark_read', 'wp_ajax_hw_dm_messages'] as $hw_nav_ajax_hook) {
    add_action($hw_nav_ajax_hook, static function () {
        $uid = get_current_user_id();
        if ($uid > 0) hw_global_nav_invalidate_user_bundle($uid);
    }, 5);
}
add_filter('rest_post_dispatch', static function ($result, $server, $request) {
    unset($server);
    if ($request instanceof WP_REST_Request && $request->get_route() === '/hw-social/v1/messages') {
        $uid = get_current_user_id();
        if ($uid > 0) hw_global_nav_invalidate_user_bundle($uid);
    }
    return $result;
}, 10, 3);
add_action('init', static function () {
    $uid = get_current_user_id();
    if ($uid <= 0) return;
    $inv = static function () use ($uid) { hw_global_nav_invalidate_user_bundle($uid); };
    add_action('delete_transient_hw_nav_notifications_u_' . $uid, $inv);
    add_action('delete_transient_hw_nav_dm_u_' . $uid, $inv);
}, 20);
add_action('deleted_transient', static function ($transient) {
    if (!is_string($transient)) return;
    foreach (['hw_nav_notifications_u_', 'hw_nav_dm_u_'] as $prefix) {
        if (str_starts_with($transient, $prefix)) {
            $uid = absint(substr($transient, strlen($prefix)));
            if ($uid > 0) hw_global_nav_invalidate_user_bundle($uid);
            return;
        }
    }
});

if (!function_exists('hw_global_nav_build_recent_notifs')) {
    /** @return list<array{created_at:string,summary:array<string,mixed>}> */
    function hw_global_nav_build_recent_notifs(int $user_id, int $limit = 8): array {
        if ($user_id <= 0 || !function_exists('hw_notifications_list_recent') || !function_exists('hw_notifications_nav_item_summary')) return [];
        $rows = hw_notifications_list_recent($user_id, $limit);
        if (empty($rows)) return [];
        $post_ids = [];
        $story_ids = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $sid = absint($row['story_id'] ?? 0);
            $cid = absint($row['chapter_id'] ?? 0);
            if ($sid > 0) { $post_ids[$sid] = $sid; $story_ids[$sid] = $sid; }
            if ($cid > 0) { $post_ids[$cid] = $cid; }
        }
        if ($post_ids) {
            $plist = array_values($post_ids);
            if (function_exists('_prime_post_caches')) _prime_post_caches($plist, false, true);
            if (function_exists('update_meta_cache')) update_meta_cache('post', $plist);
        }
        if ($story_ids) {
            $thumb_ids = [];
            foreach ($story_ids as $sid) { $tid = absint(get_post_meta($sid, '_thumbnail_id', true)); if ($tid > 0) $thumb_ids[$tid] = $tid; }
            if ($thumb_ids) {
                $tlist = array_values($thumb_ids);
                if (function_exists('_prime_post_caches')) _prime_post_caches($tlist, false, true);
                if (function_exists('update_meta_cache')) update_meta_cache('post', $tlist);
            }
        }
        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $summary = hw_notifications_nav_item_summary($row);
            if (is_array($summary)) $items[] = ['created_at' => (string) ($row['created_at'] ?? ''), 'summary' => $summary];
        }
        return $items;
    }
}

if (!function_exists('hw_global_nav_user_bundle_cached')) {
    /**
     * Single 5-min per-user transient bundle holding all logged-in GlobalNav state
     * (unread notifications, unread DMs, creator story counts, and recent 8 notifications).
     *
     * @return array{notif_count:int,dm_count:int,creator_stories:array{any:int,published:int},recent_notifs:list<array{created_at:string,summary:array<string,mixed>}>}
     */
    function hw_global_nav_user_bundle_cached(int $user_id): array {
        $user_id = absint($user_id);
        $empty = ['notif_count' => 0, 'dm_count' => 0, 'creator_stories' => ['any' => 0, 'published' => 0], 'recent_notifs' => []];
        if ($user_id <= 0) return $empty;
        $key = 'hw_nav_bundle_u_' . $user_id;
        $found = false;
        $cached = wp_cache_get($key, 'hw_global_nav', false, $found);
        if ($found && is_array($cached) && isset($cached['creator_stories'])) return $cached;
        $transient = get_transient($key);
        if (is_array($transient) && isset($transient['creator_stories'])) {
            wp_cache_set($key, $transient, 'hw_global_nav', HW_GLOBAL_NAV_BUNDLE_TTL);
            return $transient;
        }
        $notif_count = max(0, (int) apply_filters('hw_global_nav_notification_count', 0, $user_id));
        $dm_count = function_exists('hw_global_nav_dm_unread_count') ? max(0, (int) hw_global_nav_dm_unread_count($user_id)) : 0;
        $creator_stories = ['any' => 0, 'published' => 0];
        if (function_exists('hw_user_is_creator') && hw_user_is_creator($user_id)) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT COUNT(*) AS any_cnt, SUM(CASE WHEN post_status = 'publish' THEN 1 ELSE 0 END) AS pub_cnt FROM {$wpdb->posts} WHERE post_type = 'story' AND post_author = %d AND post_status IN ('publish', 'draft', 'pending', 'private', 'future')",
                $user_id
            ), ARRAY_A);
            $creator_stories = ['any' => max(0, (int) ($row['any_cnt'] ?? 0)), 'published' => max(0, (int) ($row['pub_cnt'] ?? 0))];
        }
        $bundle = [
            'notif_count' => $notif_count,
            'dm_count' => $dm_count,
            'creator_stories' => $creator_stories,
            'recent_notifs' => hw_global_nav_build_recent_notifs($user_id, 8),
        ];
        set_transient($key, $bundle, HW_GLOBAL_NAV_BUNDLE_TTL);
        wp_cache_set($key, $bundle, 'hw_global_nav', HW_GLOBAL_NAV_BUNDLE_TTL);
        return $bundle;
    }
}

if (!function_exists('hw_global_nav_recent_notifs_cached')) {
    /** @return list<array{created_at:string,summary:array<string,mixed>}> */
    function hw_global_nav_recent_notifs_cached(int $user_id, int $limit = 8): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) return [];
        $bundle = hw_global_nav_user_bundle_cached($user_id);
        return array_slice(is_array($bundle['recent_notifs'] ?? null) ? $bundle['recent_notifs'] : [], 0, max(1, min(20, $limit)));
    }
}
if (!function_exists('hw_global_nav_invalidate_creator_story_counts')) {
    function hw_global_nav_invalidate_creator_story_counts(int $user_id): void { hw_global_nav_invalidate_user_bundle($user_id); }
}
add_action('save_post_story', static function ($post_id, $post) {
    if ($post instanceof WP_Post && (int) $post->post_author > 0) hw_global_nav_invalidate_user_bundle((int) $post->post_author);
}, 20, 2);
add_action('transition_post_status', static function ($new_status, $old_status, $post) {
    if ($new_status !== $old_status && $post instanceof WP_Post && $post->post_type === 'story' && (int) $post->post_author > 0) hw_global_nav_invalidate_user_bundle((int) $post->post_author);
}, 20, 3);
if (!function_exists('hw_global_nav_creator_story_counts_cached')) {
    /** @return array{any:int,published:int} */
    function hw_global_nav_creator_story_counts_cached(int $user_id): array {
        $user_id = absint($user_id);
        if ($user_id <= 0) return ['any' => 0, 'published' => 0];
        $counts = hw_global_nav_user_bundle_cached($user_id)['creator_stories'] ?? [];
        return ['any' => max(0, (int) ($counts['any'] ?? 0)), 'published' => max(0, (int) ($counts['published'] ?? 0))];
    }
}

if (!function_exists('hw_global_nav_write_url_cached')) {
    /**
     * Cached equivalent of hw_global_nav_write_url() avoiding a per-page get_posts() query.
     *
     * @param array<string,string> $urls
     */
    function hw_global_nav_write_url_cached(array $urls, int $user_id): string {
        $create_story_url = function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url()
            : add_query_arg(['hw_dashboard' => 'create-story'], $urls['studio']);
        if ($user_id <= 0) {
            return (string) $urls['founding_authors'];
        }
        if (hw_user_is_creator($user_id)) {
            $counts = hw_global_nav_creator_story_counts_cached($user_id);
            return $counts['any'] > 0 ? (string) $urls['studio'] : (string) $create_story_url;
        }
        return (string) $urls['creator_onboarding'];
    }
}

if (!function_exists('hw_global_nav_user_role_label_cached')) {
    /**
     * Cached equivalent of hw_global_nav_user_role_label() avoiding a per-page count_user_posts() query.
     */
    function hw_global_nav_user_role_label_cached(int $user_id): string {
        if ($user_id <= 0) {
            return __('Guest', 'default');
        }
        if (!hw_user_is_creator($user_id)) {
            return __('Reader', 'default');
        }
        $counts = hw_global_nav_creator_story_counts_cached($user_id);
        if ($counts['published'] > 0 && $counts['published'] < 3) {
            return __('Rising Storyteller', 'default');
        }
        return __('Creator', 'default');
    }
}

/**
 * @return void
 */
function hw_render_global_nav() {
    if (!hw_global_nav_should_render()) {
        return;
    }
    $urls = hw_global_nav_urls();
    $user_id = get_current_user_id();
    $logged_in = $user_id > 0;
    $nav_bundle = $logged_in ? hw_global_nav_user_bundle_cached($user_id) : null;
    $notif_count = $nav_bundle ? (int) ($nav_bundle['notif_count'] ?? 0) : 0;
    $dm_count = $nav_bundle ? (int) ($nav_bundle['dm_count'] ?? 0) : 0;
    $write_url = hw_global_nav_write_url_cached($urls, $user_id);
    $studio_nav_url = hw_global_nav_studio_url();
    $nav_display_mode = (function_exists('hw_profile_display_mode_get') && $user_id > 0)
        ? hw_profile_display_mode_get($user_id)
        : 'reader';

    $social_items = [];
    if (hw_communities_visible()) {
        $social_items[] = ['label' => __('Communities', 'default'), 'path' => '/communities/', 'slug' => 'communities', 'url' => $urls['communities']];
    }
    $social_items[] = ['label' => __('Jobs Board', 'default'), 'path' => '/job-board/', 'slug' => 'job-board', 'url' => $urls['job_board']];
    $social_active = hw_global_nav_any_active($social_items) || hw_global_nav_is_active('/social/', 'social');

    $more_items = [
        ['label' => __('Weekly Prompts', 'default'), 'path' => '/writing-arena/', 'slug' => 'contests', 'url' => $urls['contests']],
        ['label' => __('Guidebook', 'default'), 'path' => '/guidebook/', 'slug' => 'guidebook', 'url' => $urls['guidebook']],
        ['label' => __('Founding Authors', 'default'), 'path' => '/founding-authors/', 'slug' => 'founding-authors', 'url' => $urls['founding_authors']],
        ['label' => __('Affiliates', 'default'), 'path' => '/affiliates/', 'slug' => 'affiliates', 'url' => $urls['affiliates']],
        ['label' => __('Suggestions', 'default'), 'path' => '/suggestions/', 'slug' => 'suggestions', 'url' => $urls['suggestions']],
        ['label' => __('Support & Report', 'default'), 'path' => '/support/', 'slug' => 'support', 'url' => $urls['support']],
    ];
    $more_active = hw_global_nav_any_active($more_items) || hw_global_nav_is_active('/premium/', 'premium');

    $display_name = $logged_in ? wp_get_current_user()->display_name : __('Guest', 'default');
    $role_label = hw_global_nav_user_role_label_cached($user_id);
    $monogram = hw_global_nav_monogram($display_name);
    $profile_url = $logged_in ? $urls['profile'] : $urls['login'];

    $theme_scheme = function_exists('hw_ui_scheme_current') ? hw_ui_scheme_current() : 'dark';
    $theme_dark = $theme_scheme !== 'light';
    $theme_cookie_path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';

    $home_on = hw_global_nav_is_active('/', '');
    $explore_on = hw_global_nav_is_active('/explore/', 'explore');
    $collections_on = hw_global_nav_is_active('/collections/', 'collections');
    $library_on = hw_global_nav_is_active('/library/', 'library');
    $shop_on = hw_global_nav_is_active('/cosmetics/', 'cosmetics');

    $switch_class = $theme_dark ? 'wnav-switch is-night' : 'wnav-switch is-day';
    ?>
    <header class="wnav wnav--c hw-site-header" data-hw-global-nav role="banner">
        <div class="wnav-bar">
            <div class="wnav-top" aria-hidden="true"></div>
            <div class="wnav-face" aria-hidden="true"></div>
            <div class="wnav-inner">
                <button
                    type="button"
                    class="wnav-menu-btn"
                    data-hw-nav-menu-toggle
                    aria-expanded="false"
                    aria-label="<?php esc_attr_e('Open menu', 'default'); ?>"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 7h14M5 12h14M5 17h14"/></svg>
                </button>
                <a class="wnav-logo" href="<?php echo esc_url($urls['home']); ?>" aria-label="<?php esc_attr_e('HearthWrite home', 'default'); ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><defs><linearGradient id="hw-nav-lg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--hw-rp-b1)"/><stop offset="1" stop-color="var(--hw-rp-b2)"/></linearGradient></defs><path fill="url(#hw-nav-lg)" d="M12 2c.8 4 6 6.2 6 11.6A6 6 0 0 1 12 19.6a6 6 0 0 1-6-6c0-2.8 1.6-4.2 2.8-5.8.4 2 1.2 3 2.2 3.5C10.6 8 11 5 12 2z"/><path fill="none" stroke="url(#hw-nav-lg)" stroke-width="1.6" d="M4 21.5h16"/></svg>
                    HearthWrite
                </a>
                <nav class="wnav-nav" aria-label="<?php esc_attr_e('Primary', 'default'); ?>">
                    <a href="<?php echo esc_url($urls['explore']); ?>" class="<?php echo $explore_on ? 'on' : ''; ?>" <?php echo $explore_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Explore', 'default'); ?></a>
                    <a href="<?php echo esc_url($urls['collections']); ?>" class="<?php echo $collections_on ? 'on' : ''; ?>" <?php echo $collections_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Collections', 'default'); ?></a>
                    <a href="<?php echo esc_url($urls['library']); ?>" class="<?php echo $library_on ? 'on' : ''; ?>" <?php echo $library_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Library', 'default'); ?></a>
                    <a href="<?php echo esc_url($urls['cosmetics']); ?>" class="<?php echo $shop_on ? 'on' : ''; ?>" <?php echo $shop_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Shop', 'default'); ?></a>
                    <?php if (hw_communities_visible()) : ?>
                    <div class="wnav-item" data-hw-nav-menu data-hw-nav-menu-mode="toggle">
                        <a
                            href="#social"
                            class="has-menu<?php echo $social_active ? ' on' : ''; ?>"
                            data-hw-nav-menu-trigger
                            aria-expanded="false"
                            aria-haspopup="true"
                        ><?php esc_html_e('Social', 'default'); ?><svg class="caret" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="8" cy="8" r="6.6"/><path d="M5.6 7l2.4 2.4L10.4 7"/></svg></a>
                        <div class="wnav-flyout" data-hw-nav-menu-panel role="menu" aria-label="<?php esc_attr_e('Social', 'default'); ?>" hidden>
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <?php foreach ($social_items as $item) :
                                    $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                    $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                    ?>
                                    <a href="<?php echo esc_url($item_url); ?>" role="menuitem" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php else :
                        $job_board_on = hw_global_nav_is_active('/job-board/', 'job-board');
                        ?>
                        <a href="<?php echo esc_url($urls['job_board']); ?>" class="<?php echo $job_board_on ? 'on' : ''; ?>" <?php echo $job_board_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Jobs Board', 'default'); ?></a>
                    <?php endif; ?>
                    <div class="wnav-item" data-hw-nav-menu data-hw-nav-menu-mode="toggle">
                        <a
                            href="#more"
                            class="has-menu<?php echo $more_active ? ' on' : ''; ?>"
                            data-hw-nav-menu-trigger
                            aria-expanded="false"
                            aria-haspopup="true"
                        ><?php esc_html_e('More', 'default'); ?><svg class="caret" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="8" cy="8" r="6.6"/><path d="M5.6 7l2.4 2.4L10.4 7"/></svg></a>
                        <div class="wnav-flyout" data-hw-nav-menu-panel role="menu" aria-label="<?php esc_attr_e('More', 'default'); ?>" hidden>
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <?php foreach ($more_items as $item) :
                                    $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                    $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                    ?>
                                    <a href="<?php echo esc_url($item_url); ?>" role="menuitem" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                                <?php endforeach; ?>
                                <div class="wnav-flyout-rule" role="separator"></div>
                                <?php if (function_exists('hw_premium_nav_enabled') && hw_premium_nav_enabled()) : ?>
                                    <a href="<?php echo esc_url($urls['premium']); ?>" role="menuitem"><?php esc_html_e('Premium', 'default'); ?></a>
                                <?php else : ?>
                                    <a href="<?php echo esc_url($urls['premium']); ?>" role="menuitem" class="soon"><?php esc_html_e('Premium (Soon)', 'default'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </nav>
                <div class="wnav-tools">
                    <?php
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hw_global_nav_render_search_shell() escapes all dynamic values internally.
                    echo hw_global_nav_render_search_shell([
                        'search_url' => $urls['explore'],
                        'input_id'   => 'hw-global-nav-search-input',
                        'preview_id' => 'hw-global-nav-search-preview',
                    ]);
                    ?>
                    <a class="btn write" href="<?php echo esc_url($write_url); ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l1-4L16 5l3 3L8 19z"/><path d="M14 7l3 3"/></svg>
                        <?php esc_html_e('Write', 'default'); ?>
                    </a>
                    <button
                        type="button"
                        class="<?php echo esc_attr($switch_class); ?>"
                        data-hw-wnav-switch
                        role="switch"
                        aria-checked="<?php echo $theme_dark ? 'true' : 'false'; ?>"
                        aria-label="<?php echo esc_attr($theme_dark ? __('Dark mode', 'default') : __('Light mode', 'default')); ?>"
                        title="<?php echo esc_attr($theme_dark ? __('Dark mode', 'default') : __('Light mode', 'default')); ?>"
                        data-auth="<?php echo $logged_in ? 'user' : 'guest'; ?>"
                        data-cookie-path="<?php echo esc_attr($theme_cookie_path); ?>"
                    >
                        <span class="wnav-switch-ico sun" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3.25"/><path d="M12 3.2v1.8M12 19v1.8M3.2 12h1.8M19 12h1.8M5.6 5.6l1.3 1.3M17.1 17.1l1.3 1.3M5.6 18.4l1.3-1.3M17.1 6.9l1.3-1.3"/></svg></span>
                        <span class="wnav-switch-ico moon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15.3 4.4a7.7 7.7 0 1 0 4.3 10.7 6 6 0 0 1-4.3-10.7z"/></svg></span>
                        <i class="wnav-switch-knob" aria-hidden="true"></i>
                    </button>
                    <?php if ($logged_in) : ?>
                    <div class="wnav-notif">
                        <button
                            type="button"
                            class="wnav-ib bell<?php echo $notif_count > 0 ? ' has-unread' : ''; ?>"
                            data-hw-nav-notif-toggle
                            aria-expanded="false"
                            aria-controls="hw-global-nav-notif-menu"
                            aria-label="<?php esc_attr_e('Notifications', 'default'); ?>"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="M6 9.5a6 6 0 1 1 12 0c0 4 1.2 5.2 1.8 6H4.2C4.8 14.7 6 13.5 6 9.5Z"/><path d="M10 18.5a2 2 0 0 0 4 0"/></svg>
                            <i aria-hidden="true"></i>
                        </button>
                        <div
                            id="hw-global-nav-notif-menu"
                            class="wnav-flyout wnav-flyout--notif"
                            data-hw-nav-notif-menu
                            role="dialog"
                            aria-label="<?php esc_attr_e('Recent notifications', 'default'); ?>"
                            hidden
                        >
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <div class="hw-global-nav__notif-head">
                                    <div class="hw-global-nav__notif-heading">
                                        <span class="hw-global-nav__notif-title"><?php esc_html_e('Notifications', 'default'); ?></span>
                                        <?php if ($notif_count > 0) : ?>
                                            <span class="hw-global-nav__notif-unread" data-hw-nav-notif-unread>
                                                <span aria-hidden="true"><?php echo esc_html(number_format_i18n($notif_count)); ?></span>
                                                <span class="screen-reader-text"><?php echo esc_html(sprintf(_n('%d unread', '%d unread', $notif_count, 'default'), $notif_count)); ?></span>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <button type="button" class="hw-global-nav__notif-mark-all" data-hw-nav-notif-mark-all<?php echo $notif_count <= 0 ? ' hidden' : ''; ?>><?php esc_html_e('Mark all read', 'default'); ?></button>
                                </div>
                                <?php
                                $recent_notifs = hw_global_nav_recent_notifs_cached($user_id, 8);
                                ?>
                                <div class="hw-global-nav__notif-well">
                                    <?php if (!$recent_notifs) : ?>
                                        <div class="hw-global-nav__notif-empty">
                                            <span class="hw-global-nav__notif-empty-ico" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M6 9.5a6 6 0 1 1 12 0c0 4 1.2 5.2 1.8 6H4.2C4.8 14.7 6 13.5 6 9.5Z"/><path d="M10 18.5a2 2 0 0 0 4 0"/></svg>
                                            </span>
                                            <span class="hw-global-nav__notif-empty-title"><?php esc_html_e('No notifications yet', 'default'); ?></span>
                                        </div>
                                    <?php else : ?>
                                        <ul class="hw-global-nav__notif-list" role="list">
                                            <?php foreach ($recent_notifs as $notif_entry) :
                                                $summary = is_array($notif_entry['summary'] ?? null) ? $notif_entry['summary'] : null;
                                                if (!$summary) {
                                                    continue;
                                                }
                                                $created_at = (string) ($notif_entry['created_at'] ?? '');
                                                $time_label = ($created_at !== '' && function_exists('hw_notifications_relative_time'))
                                                    ? hw_notifications_relative_time($created_at)
                                                    : (string) ($summary['time_label'] ?? '');
                                                $item_url = esc_url($summary['url']);
                                                $cover_url = isset($summary['cover_url']) ? esc_url((string) $summary['cover_url']) : '';
                                                ?>
                                                <li class="hw-global-nav__notif-item<?php echo !empty($summary['unread']) ? ' is-unread' : ''; ?>">
                                                    <?php if ($item_url !== '') : ?>
                                                        <a class="hw-global-nav__notif-row" href="<?php echo $item_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>">
                                                    <?php else : ?>
                                                        <div class="hw-global-nav__notif-row">
                                                    <?php endif; ?>
                                                        <span class="hw-global-nav__notif-dot" aria-hidden="true"></span>
                                                        <span class="hw-global-nav__notif-media" aria-hidden="true">
                                                            <?php if ($cover_url !== '') : ?>
                                                                <span class="hw-global-nav__notif-cover"><img src="<?php echo $cover_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>" alt="" width="30" height="45" loading="lazy" decoding="async"></span>
                                                            <?php else : ?>
                                                                <span class="hw-global-nav__notif-ico"><?php echo function_exists('hw_icon') ? hw_icon($summary['icon']) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted icon renderer. ?></span>
                                                            <?php endif; ?>
                                                        </span>
                                                        <span class="hw-global-nav__notif-copy">
                                                            <span class="hw-global-nav__notif-meta">
                                                                <span class="hw-global-nav__notif-kind"><?php echo esc_html($summary['kind']); ?></span>
                                                                <?php if ($time_label !== '') : ?>
                                                                    <time class="hw-global-nav__notif-time" datetime="<?php echo esc_attr(mysql2date('c', $created_at, false)); ?>"><?php echo esc_html($time_label); ?></time>
                                                                <?php endif; ?>
                                                            </span>
                                                            <strong class="hw-global-nav__notif-item-title"><?php echo esc_html($summary['title']); ?></strong>
                                                            <?php if ($summary['detail'] !== '' && $summary['detail'] !== $summary['title']) : ?>
                                                                <span class="hw-global-nav__notif-detail"><?php echo esc_html($summary['detail']); ?></span>
                                                            <?php endif; ?>
                                                        </span>
                                                    <?php if ($item_url !== '') : ?>
                                                        </a>
                                                    <?php else : ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                                <div class="hw-global-nav__notif-foot">
                                    <a class="hw-global-nav__notif-view-all" href="<?php echo esc_url($urls['notifications']); ?>">
                                        <span><?php esc_html_e('View all notifications', 'default'); ?></span>
                                        <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 8h9M8.5 4l4 4-4 4"/></svg>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if (!$logged_in) : ?>
                    <div class="wnav-auth-guest">
                        <a class="wnav-auth-link" href="<?php echo esc_url($urls['login']); ?>"><?php esc_html_e('Log in', 'default'); ?></a>
                        <a class="wnav-auth-cta" href="<?php echo esc_url($urls['register']); ?>"><?php esc_html_e('Sign up', 'default'); ?></a>
                    </div>
                    <?php else : ?>
                    <?php
                    $nav_uid = get_current_user_id();
                    $nav_avatar_url = ($nav_uid > 0) ? (string) get_avatar_url($nav_uid, ['size' => 72]) : '';
                    $nav_frame_html = ($nav_uid > 0 && function_exists('hw_cosmetics_render_frame')) ? hw_cosmetics_render_frame($nav_uid) : '';
                    $nav_av_classes = 'wnav-av'
                        . ($nav_avatar_url !== '' ? ' has-avatar' : '')
                        . ($nav_frame_html !== '' ? ' has-cosmetic-frame' : '');
                    $nav_acc_ava_classes = 'wnav-acc-ava'
                        . ($nav_avatar_url !== '' ? ' has-avatar' : '')
                        . ($nav_frame_html !== '' ? ' has-cosmetic-frame' : '');
                    ?>
                    <div class="wnav-account">
                        <button
                            type="button"
                            class="<?php echo esc_attr($nav_av_classes); ?>"
                            data-hw-nav-account-toggle
                            data-hw-nav-account-menu="hw-global-nav-account-menu"
                            aria-expanded="false"
                            aria-controls="hw-global-nav-account-menu"
                            aria-label="<?php echo esc_attr(__('Open account menu', 'default')); ?>"
                        >
                            <?php if ($nav_avatar_url !== '') : ?>
                                <span class="wnav-av__in"><img src="<?php echo esc_url($nav_avatar_url); ?>" alt="" width="36" height="36" loading="eager" decoding="async" /></span>
                                <?php echo $nav_frame_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php else : ?>
                                <?php echo esc_html($monogram); ?>
                            <?php endif; ?>
                        </button>
                        <div id="hw-global-nav-account-menu" class="wnav-flyout" data-hw-nav-account-menu role="menu" aria-label="<?php esc_attr_e('Account', 'default'); ?>" hidden>
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <div class="wnav-acc-head">
                                    <span class="<?php echo esc_attr($nav_acc_ava_classes); ?>" aria-hidden="true">
                                        <?php if ($nav_avatar_url !== '') : ?>
                                            <span class="wnav-av__in"><img src="<?php echo esc_url($nav_avatar_url); ?>" alt="" width="44" height="44" loading="lazy" decoding="async" /></span>
                                            <?php echo $nav_frame_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <?php else : ?>
                                            <?php echo esc_html($monogram); ?>
                                        <?php endif; ?>
                                    </span>
                                    <div>
                                        <span class="wnav-acc-name"><?php echo esc_html($display_name); ?></span>
                                        <span class="wnav-acc-role"><?php echo esc_html($role_label); ?></span>
                                        <a class="wnav-acc-profile" href="<?php echo esc_url($profile_url); ?>"><?php esc_html_e('view full profile', 'default'); ?></a>
                                    </div>
                                </div>
                                <div class="wnav-mode" data-hw-nav-mode-switch data-mode="<?php echo esc_attr($nav_display_mode); ?>" role="group" aria-label="<?php esc_attr_e('Profile display', 'default'); ?>">
                                        <button type="button" class="<?php echo $nav_display_mode === 'reader' ? 'is-on' : ''; ?>" data-hw-nav-mode="reader" aria-pressed="<?php echo $nav_display_mode === 'reader' ? 'true' : 'false'; ?>"><?php esc_html_e('Reader', 'default'); ?></button>
                                        <button type="button" class="<?php echo $nav_display_mode === 'author' ? 'is-on' : ''; ?>" data-hw-nav-mode="author" aria-pressed="<?php echo $nav_display_mode === 'author' ? 'true' : 'false'; ?>"><?php esc_html_e('Author', 'default'); ?></button>
                                    </div>
                                <a class="wnav-acc-link" href="<?php echo esc_url(isset($urls['wallet']) ? $urls['wallet'] : home_url('/wallet/')); ?>" role="menuitem"><span><strong><?php esc_html_e('Wallet', 'default'); ?></strong><small><?php esc_html_e('Embers, Wisps & payouts', 'default'); ?></small></span></a>
                                <a class="wnav-acc-link" href="<?php echo esc_url($urls['settings']); ?>" role="menuitem"><span><strong><?php esc_html_e('Settings', 'default'); ?></strong><small><?php esc_html_e('Account, privacy & preferences', 'default'); ?></small></span></a>
                                <a class="wnav-acc-link" href="<?php echo esc_url($urls['library']); ?>" role="menuitem"><span><strong><?php esc_html_e('Library', 'default'); ?></strong><small><?php esc_html_e('Your stories, collections & history', 'default'); ?></small></span></a>
                                <div class="wnav-flyout-rule" role="separator"></div>
                                <a class="wnav-acc-link" href="<?php echo esc_url($urls['appearance']); ?>" role="menuitem"><span><strong><?php esc_html_e('Appearance', 'default'); ?></strong><small><?php esc_html_e('Theme while you are logged in', 'default'); ?></small></span></a>
                                <a class="wnav-acc-link" href="<?php echo esc_url($studio_nav_url); ?>" role="menuitem"><span><strong><?php esc_html_e('Writing Studio', 'default'); ?></strong><small><?php esc_html_e('Create, manage & grow your stories', 'default'); ?></small></span></a>
                                <div class="wnav-flyout-rule" role="separator"></div>
                                <a class="wnav-acc-foot" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" role="menuitem"><?php esc_html_e('Log out', 'default'); ?></a>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="wnav-sheet" data-hw-nav-mobile hidden>
                <div class="wnav-sheet-backdrop" data-hw-nav-mobile-close tabindex="-1" aria-hidden="true"></div>
                <div class="wnav-sheet-panel" role="dialog" aria-modal="true" tabindex="-1" aria-label="<?php esc_attr_e('Site menu', 'default'); ?>">
                    <div class="wnav-flyout-lip" aria-hidden="true"></div>
                    <div class="wnav-sheet-body">
                        <div class="wnav-sheet-head">
                            HearthWrite
                            <button type="button" class="wnav-sheet-close" data-hw-nav-mobile-close aria-label="<?php esc_attr_e('Close menu', 'default'); ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                        </div>
                        <nav class="wnav-sheet-nav" aria-label="<?php esc_attr_e('Site menu', 'default'); ?>">
                            <a href="<?php echo esc_url($urls['explore']); ?>" class="<?php echo $explore_on ? 'on' : ''; ?>"><?php esc_html_e('Explore', 'default'); ?></a>
                            <a href="<?php echo esc_url($urls['collections']); ?>" class="<?php echo $collections_on ? 'on' : ''; ?>"><?php esc_html_e('Collections', 'default'); ?></a>
                            <a href="<?php echo esc_url($urls['library']); ?>" class="<?php echo $library_on ? 'on' : ''; ?>"><?php esc_html_e('Library', 'default'); ?></a>
                            <a href="<?php echo esc_url($urls['cosmetics']); ?>" class="<?php echo $shop_on ? 'on' : ''; ?>"><?php esc_html_e('Shop', 'default'); ?></a>
                            <a href="<?php echo esc_url($write_url); ?>"><?php esc_html_e('Write', 'default'); ?></a>
                            <div class="wnav-flyout-rule"></div>
                            <?php foreach ($social_items as $item) :
                                $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                ?>
                                <a href="<?php echo esc_url($item_url); ?>" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                            <?php endforeach; ?>
                            <div class="wnav-flyout-rule"></div>
                            <?php foreach ($more_items as $item) :
                                $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                ?>
                                <a href="<?php echo esc_url($item_url); ?>" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                            <?php endforeach; ?>
                            <?php if (function_exists('hw_premium_nav_enabled') && hw_premium_nav_enabled()) : ?>
                                <a href="<?php echo esc_url($urls['premium']); ?>"><?php esc_html_e('Premium', 'default'); ?></a>
                            <?php else : ?>
                                <a href="<?php echo esc_url($urls['premium']); ?>" class="soon"><?php esc_html_e('Premium (Soon)', 'default'); ?></a>
                            <?php endif; ?>
                        </nav>
                        <?php if ($logged_in) : ?>
                            <a class="wnav-sheet-account" href="<?php echo esc_url($profile_url); ?>">
                                <span class="wnav-acc-ava" aria-hidden="true"><?php echo esc_html($monogram); ?></span>
                                <span><?php echo esc_html($display_name); ?><small><?php echo esc_html($role_label); ?></small></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        $phone_social_url = function_exists('hw_feed_page_url') ? hw_feed_page_url() : home_url('/social/');
        $phone_home_on = $home_on;
        $phone_explore_on = $explore_on;
        $phone_collections_on = $collections_on;
        $phone_library_on = $library_on;
        $phone_studio_url = $logged_in ? $studio_nav_url : $write_url;
        $phone_more_items = [
            ['label' => __('Author Studio', 'default'), 'url' => $phone_studio_url, 'path' => '/studio/', 'slug' => 'studio', 'icon' => 'quill', 'featured' => true],
            ['label' => __('Social & Feed', 'default'), 'url' => $phone_social_url, 'path' => '/social/', 'slug' => 'social', 'icon' => 'users', 'featured' => true, 'badge' => $dm_count],
            ['label' => __('Weekly Prompts', 'default'), 'url' => $urls['contests'], 'path' => '/writing-arena/', 'slug' => 'contests', 'icon' => 'sparkles'],
            ['label' => __('Cosmetics Shop', 'default'), 'url' => $urls['cosmetics'], 'path' => '/cosmetics/', 'slug' => 'cosmetics', 'icon' => 'sparkles'],
            ['label' => __('Guidebook', 'default'), 'url' => $urls['guidebook'], 'path' => '/guidebook/', 'slug' => 'guidebook', 'icon' => 'book'],
            ['label' => __('Jobs Board', 'default'), 'url' => $urls['job_board'], 'path' => '/job-board/', 'slug' => 'job-board', 'icon' => 'pin'],
            ['label' => __('Suggestions', 'default'), 'url' => $urls['suggestions'], 'path' => '/suggestions/', 'slug' => 'suggestions', 'icon' => 'comment'],
            ['label' => __('Support & Report', 'default'), 'url' => $urls['support'], 'path' => '/support/', 'slug' => 'support', 'icon' => 'shield'],
            ['label' => $logged_in ? __('Settings', 'default') : __('Sign in', 'default'), 'url' => $logged_in ? $urls['settings'] : $urls['login'], 'path' => $logged_in ? '/settings/' : '/login/', 'slug' => $logged_in ? 'settings' : 'login', 'icon' => 'settings'],
        ];
        $phone_more_on = hw_global_nav_any_active($phone_more_items)
            || hw_global_nav_is_active('/communities/', 'communities')
            || hw_global_nav_is_active('/messages/', 'messages')
            || hw_global_nav_is_active('/creator-onboarding/', 'creator-onboarding');
        ?>
    </header>
    <?php
        /*
         * Phone tabbar must sit outside `.wnav` so header transforms never trap
         * position:fixed descendants. Flush 5-tab bar: Home, Explore, Collections, Library, More.
         */
    ?>
    <nav class="hw-phone-tabbar" data-hw-phone-tabbar aria-label="<?php esc_attr_e('Primary', 'default'); ?>">
        <a class="hw-phone-tab<?php echo $phone_home_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['home']); ?>" <?php echo $phone_home_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('home', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Home', 'default'); ?></span>
        </a>
        <a class="hw-phone-tab<?php echo $phone_explore_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['explore']); ?>" <?php echo $phone_explore_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('compass', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Explore', 'default'); ?></span>
        </a>
        <a class="hw-phone-tab<?php echo $phone_collections_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['collections']); ?>" <?php echo $phone_collections_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('layers', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Collections', 'default'); ?></span>
        </a>
        <a class="hw-phone-tab<?php echo $phone_library_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['library']); ?>" <?php echo $phone_library_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('book', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Library', 'default'); ?></span>
        </a>
        <button type="button" class="hw-phone-tab<?php echo $phone_more_on ? ' is-active' : ''; ?>" data-hw-phone-more-toggle aria-expanded="false" aria-controls="hw-phone-more">
            <?php echo hw_global_nav_icon('more', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('More', 'default'); ?></span>
            <?php if ($dm_count > 0) : ?>
                <span class="hw-phone-tab__badge"><?php echo esc_html($dm_count > 9 ? '9+' : (string) $dm_count); ?></span>
            <?php endif; ?>
        </button>
    </nav>
    <div id="hw-phone-more" class="hw-phone-more" data-hw-phone-more hidden>
        <div class="hw-phone-more__backdrop" data-hw-phone-more-close tabindex="-1" aria-hidden="true"></div>
        <div class="hw-phone-more__sheet" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('More', 'default'); ?>">
            <div class="hw-phone-more__handle" aria-hidden="true"></div>
            <div class="hw-phone-more__head">
                <strong><?php esc_html_e('More', 'default'); ?></strong>
                <button type="button" class="hw-phone-more__close" data-hw-phone-more-close aria-label="<?php esc_attr_e('Close', 'default'); ?>"><?php echo hw_global_nav_icon('close', 'hw-global-nav__icon'); ?></button>
            </div>
            <div class="hw-phone-more__theme-bar">
                <button
                    type="button"
                    class="hw-phone-more__theme-btn"
                    data-hw-phone-theme-toggle
                    aria-pressed="<?php echo $theme_dark ? 'true' : 'false'; ?>"
                >
                    <span class="hw-phone-more__theme-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15.3 4.4a7.7 7.7 0 1 0 4.3 10.7 6 6 0 0 1-4.3-10.7z"/></svg>
                    </span>
                    <span data-hw-phone-theme-label><?php echo esc_html($theme_dark ? __('Switch to Light theme', 'default') : __('Switch to Dark theme', 'default')); ?></span>
                </button>
            </div>
            <ul class="hw-phone-more__list">
                <?php foreach ($phone_more_items as $phone_more_item) :
                    $phone_item_on = hw_global_nav_is_active($phone_more_item['path'], $phone_more_item['slug']);
                    $phone_item_featured = !empty($phone_more_item['featured']);
                    $phone_item_badge = !empty($phone_more_item['badge']) ? (int) $phone_more_item['badge'] : 0;
                    ?>
                    <li>
                        <a class="hw-phone-more__link<?php echo $phone_item_on ? ' is-active' : ''; ?><?php echo $phone_item_featured ? ' is-featured' : ''; ?>" href="<?php echo esc_url($phone_more_item['url']); ?>">
                            <?php echo hw_global_nav_icon($phone_more_item['icon'], 'hw-phone-more__icon'); ?>
                            <span><?php echo esc_html($phone_more_item['label']); ?></span>
                            <?php if ($phone_item_badge > 0) : ?>
                                <span class="hw-phone-more__badge"><?php echo esc_html($phone_item_badge > 9 ? '9+' : (string) $phone_item_badge); ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php
}
add_action('kadence_before_header', 'hw_render_global_nav', 5);

