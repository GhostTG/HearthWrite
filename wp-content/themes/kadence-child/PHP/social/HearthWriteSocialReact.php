<?php
/**
 * React social islands — communities, feed, messages, notifications.
 *
 * @see docs/social-system.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_social_react_qa_bypass')) {
    function hw_social_react_qa_bypass() {
        return function_exists('hw_react_ui_qa_mode') && hw_react_ui_qa_mode() === 'react';
    }
}

if (!function_exists('hw_communities_react_enabled')) {
    function hw_communities_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_COMMUNITIES_REACT', 'hw_communities_react_enabled');
        }
        if (defined('HW_COMMUNITIES_REACT')) {
            return (bool) HW_COMMUNITIES_REACT;
        }
        return (bool) apply_filters('hw_communities_react_enabled', true);
    }
}

if (!function_exists('hw_feed_react_enabled')) {
    function hw_feed_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_FEED_REACT', 'hw_feed_react_enabled');
        }
        if (defined('HW_FEED_REACT')) {
            return (bool) HW_FEED_REACT;
        }
        return (bool) apply_filters('hw_feed_react_enabled', true);
    }
}

if (!function_exists('hw_messages_react_enabled')) {
    function hw_messages_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_MESSAGES_REACT', 'hw_messages_react_enabled');
        }
        if (defined('HW_MESSAGES_REACT')) {
            return (bool) HW_MESSAGES_REACT;
        }
        return (bool) apply_filters('hw_messages_react_enabled', true);
    }
}

if (!function_exists('hw_notifications_react_enabled')) {
    function hw_notifications_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_NOTIFICATIONS_REACT', 'hw_notifications_react_enabled');
        }
        if (defined('HW_NOTIFICATIONS_REACT')) {
            return (bool) HW_NOTIFICATIONS_REACT;
        }
        return (bool) apply_filters('hw_notifications_react_enabled', true);
    }
}

if (!function_exists('hw_communities_v2_expansion_enabled')) {
    /**
     * Master dark-launch rollout gate for Communities v2 expansion
     * (Reading Clubs, Hearth Sprints, Onboarding Community Matchmaker).
     * Defaults OFF (`false`); admins can QA-preview with `?hw_comm_v2=1`.
     */
    function hw_communities_v2_expansion_enabled(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin-only QA preview query flag.
        if (function_exists('current_user_can') && current_user_can('manage_options') && isset($_GET['hw_comm_v2'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin-only QA preview query flag.
            return sanitize_text_field(wp_unslash((string) $_GET['hw_comm_v2'])) === '1';
        }
        if (defined('HW_COMMUNITIES_V2_EXPANSION')) {
            return (bool) HW_COMMUNITIES_V2_EXPANSION;
        }
        return (bool) apply_filters('hw_communities_v2_expansion_enabled', false);
    }
}

if (!function_exists('hw_social_boot_common')) {
    /** @return array<string,mixed> */
    function hw_social_boot_common() {
        return [
            'restUrl' => rest_url(),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'restNonce' => wp_create_nonce('wp_rest'),
            'assetBase' => function_exists('hw_frontend_app_uri') ? hw_frontend_app_uri() : '',
            'loggedIn' => is_user_logged_in() ? 1 : 0,
            'userId' => (int) get_current_user_id(),
            'loginUrl' => wp_login_url(),
            // Site discovery homepage (never the social feed).
            'homeUrl' => home_url('/'),
            'profileUrl' => home_url('/profile/'),
            'communitiesUrl' => home_url('/communities/'),
            // Social activity feed — dedicated page; never / or /feed/ (WP RSS).
            'feedUrl' => function_exists('hw_feed_page_url') ? hw_feed_page_url() : home_url('/social/'),
            'messagesUrl' => home_url('/messages/'),
            'notificationsUrl' => home_url('/notifications/'),
            'features' => [
                'communitiesV2' => hw_communities_v2_expansion_enabled(),
            ],
        ];
    }
}

if (!function_exists('hw_communities_react_shell_active')) {
    function hw_communities_react_shell_active() {
        if (!hw_communities_react_enabled()) {
            return false;
        }
        $space = isset($_GET['hw_space']) ? sanitize_key((string) wp_unslash($_GET['hw_space'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        $space_id = isset($_GET['hw_space_id']) ? absint($_GET['hw_space_id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        if (in_array($space, ['story', 'genre'], true) && $space_id > 0) {
            return false;
        }
        if (function_exists('hw_communities_is_page') && hw_communities_is_page()) {
            return true;
        }
        return is_page('communities');
    }
}

if (!function_exists('hw_communities_prepare_react_island_assets')) {
    function hw_communities_prepare_react_island_assets() {
        wp_register_script('hw-communities-boot', false, [], null, true);
        wp_enqueue_script('hw-communities-boot');
        $boot = array_merge(hw_social_boot_common(), [
            'restCommunities' => rest_url('hw/v1/social/communities'),
            'restPosts' => rest_url('hw/v1/social/posts'),
            'communitySlug' => isset($_GET['hw_community']) ? sanitize_title(wp_unslash((string) $_GET['hw_community'])) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
            'postId' => isset($_GET['hw_post']) ? absint(wp_unslash((string) $_GET['hw_post'])) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        ]);
        wp_add_inline_script('hw-communities-boot', 'window.HearthwriteCommunities=' . wp_json_encode($boot) . ';', 'before');
        if (function_exists('hw_frontend_enqueue_island')) {
            hw_frontend_enqueue_island('communities');
        }
    }
}

if (!function_exists('hw_communities_render_react_island_markup')) {
    function hw_communities_render_react_island_markup() {
        return '<div id="hw-communities-root" class="hw-communities-shell" data-hw-communities="react"></div>';
    }
}

if (!function_exists('hw_feed_react_shell_active')) {
    function hw_feed_react_shell_active() {
        if (!hw_feed_react_enabled()) {
            return false;
        }
        if (function_exists('hw_feed_is_page') && hw_feed_is_page()) {
            return true;
        }
        return is_page('social');
    }
}

if (!function_exists('hw_feed_page_url')) {
    function hw_feed_page_url() {
        $id = (int) get_option('hw_social_home_page_id', 0);
        $front_id = (int) get_option('page_on_front');
        // Never treat the site front page as the social feed URL.
        if ($id > 0 && $id !== $front_id) {
            $url = get_permalink($id);
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }
        return home_url('/social/');
    }
}

if (!function_exists('hw_feed_is_page')) {
    function hw_feed_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        $front_id = (int) get_option('page_on_front');
        if ($front_id > 0 && (int) $post->ID === $front_id) {
            return false;
        }
        if (has_shortcode((string) $post->post_content, 'hearthwrite_homepage')) {
            return false;
        }
        $id = (int) get_option('hw_social_home_page_id', 0);
        if ($id > 0 && (int) $post->ID === $id) {
            return true;
        }
        return has_shortcode((string) $post->post_content, 'hearthwrite_feed');
    }
}

if (!function_exists('hw_feed_prepare_react_island_assets')) {
    function hw_feed_prepare_react_island_assets() {
        wp_register_script('hw-feed-boot', false, [], null, true);
        wp_enqueue_script('hw-feed-boot');
        $boot = array_merge(hw_social_boot_common(), [
            'restFeed' => rest_url('hw/v1/social/feed'),
            'restCommunities' => rest_url('hw/v1/social/communities'),
            'restPosts' => rest_url('hw/v1/social/posts'),
            'postId' => isset($_GET['hw_post']) ? absint(wp_unslash((string) $_GET['hw_post'])) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
            'displayName' => is_user_logged_in() ? (string) wp_get_current_user()->display_name : '',
        ]);
        wp_add_inline_script('hw-feed-boot', 'window.HearthwriteFeed=' . wp_json_encode($boot) . ';', 'before');
        if (function_exists('hw_frontend_enqueue_island')) {
            hw_frontend_enqueue_island('feed');
        }
    }
}

if (!function_exists('hw_feed_render_react_island_markup')) {
    function hw_feed_render_react_island_markup() {
        return '<div id="hw-feed-root" class="hw-feed-shell" data-hw-feed="react"></div>';
    }
}

if (!function_exists('hw_feed_shortcode')) {
    function hw_feed_shortcode() {
        if (hw_feed_react_enabled()) {
            hw_feed_prepare_react_island_assets();
            return hw_feed_render_react_island_markup();
        }
        return '<p class="hw-feed-fallback">' . esc_html__('Enable the social feed island to view For You, Following, and Communities.', 'default') . '</p>';
    }
}
add_shortcode('hearthwrite_feed', 'hw_feed_shortcode');

if (!function_exists('hw_feed_page_is_safe_target')) {
    /**
     * True when a page may host the social feed (never the site front / discovery homepage).
     */
    function hw_feed_page_is_safe_target($post) {
        if (!($post instanceof WP_Post) || $post->post_type !== 'page') {
            return false;
        }
        $front_id = (int) get_option('page_on_front');
        if ($front_id > 0 && (int) $post->ID === $front_id) {
            return false;
        }
        if (has_shortcode((string) $post->post_content, 'hearthwrite_homepage')) {
            return false;
        }
        // Never claim the WordPress "home" slug used as the static front page path.
        if ($post->post_name === 'home') {
            return false;
        }
        return true;
    }
}

if (!function_exists('hw_feed_ensure_page')) {
    /**
     * Dedicated Social activity-feed page at /social/.
     * Never uses slug `feed` (WP RSS) or `home` (site discovery homepage).
     */
    function hw_feed_ensure_page() {
        $front_id = (int) get_option('page_on_front');
        $stored_id = (int) get_option('hw_social_home_page_id', 0);

        // Steady state on front-end/REST/AJAX: avoid get_page_by_path() and get_post()
        // queries on every init when the page option is already configured safely.
        if (!is_admin() && $stored_id > 0 && ($front_id <= 0 || $stored_id !== $front_id)) {
            return $stored_id;
        }

        // Retire any mistaken Page that fought the RSS endpoint.
        $bad = get_page_by_path('feed');
        if ($bad instanceof WP_Post && has_shortcode((string) $bad->post_content, 'hearthwrite_feed')) {
            wp_trash_post((int) $bad->ID);
        }

        // If a previous bug pointed social at the front page, clear it and restore homepage shortcode.
        if ($stored_id > 0 && $front_id > 0 && $stored_id === $front_id) {
            $front = get_post($front_id);
            if ($front instanceof WP_Post && has_shortcode((string) $front->post_content, 'hearthwrite_feed')) {
                wp_update_post([
                    'ID' => $front_id,
                    'post_content' => '[hearthwrite_homepage]',
                    'post_title' => 'Home',
                ]);
            }
            delete_option('hw_social_home_page_id');
            $stored_id = 0;
        }

        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish' && hw_feed_page_is_safe_target($stored)) {
                if ($stored->post_name !== 'social') {
                    wp_update_post(['ID' => $stored->ID, 'post_name' => 'social', 'post_title' => 'Social']);
                }
                if (!has_shortcode((string) $stored->post_content, 'hearthwrite_feed')) {
                    wp_update_post(['ID' => $stored->ID, 'post_content' => '[hearthwrite_feed]', 'post_title' => 'Social']);
                }
                return (int) $stored->ID;
            }
            delete_option('hw_social_home_page_id');
        }

        // Prefer /social/; also adopt a leftover hearth-home feed page if present.
        foreach (['social', 'hearth-home'] as $slug) {
            $existing = get_page_by_path($slug);
            if (!($existing instanceof WP_Post) || !hw_feed_page_is_safe_target($existing)) {
                continue;
            }
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            wp_update_post([
                'ID' => $existing->ID,
                'post_title' => 'Social',
                'post_name' => 'social',
                'post_content' => '[hearthwrite_feed]',
            ]);
            update_option('hw_social_home_page_id', (int) $existing->ID, true);
            return (int) $existing->ID;
        }

        $id = wp_insert_post([
            'post_title' => 'Social',
            'post_name' => 'social',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_feed]',
        ]);
        if (!is_wp_error($id) && $id) {
            update_option('hw_social_home_page_id', (int) $id, true);
            return (int) $id;
        }
        return 0;
    }
}
add_action('init', 'hw_feed_ensure_page', 30);

if (!function_exists('hw_messages_prepare_react_island_assets')) {
    function hw_messages_prepare_react_island_assets() {
        wp_register_script('hw-messages-boot', false, [], null, true);
        wp_enqueue_script('hw-messages-boot');
        $conversation_id = isset($_GET['c']) ? absint($_GET['c']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable navigation query argument.
        $start_user = isset($_GET['u']) ? absint($_GET['u']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Profile Message deep-link.
        if ($conversation_id <= 0 && $start_user > 0 && is_user_logged_in()
            && function_exists('hw_dm_can_message') && function_exists('hw_dm_conversation_find_or_create')
            && hw_dm_can_message(get_current_user_id(), $start_user, false)) {
            $conv = hw_dm_conversation_find_or_create(get_current_user_id(), $start_user);
            if ($conv) {
                $conversation_id = (int) $conv['id'];
            }
        }
        $boot = array_merge(hw_social_boot_common(), [
            'restMessages' => rest_url('hw/v1/social/messages'),
            'conversationId' => $conversation_id,
            'withUserId' => $start_user,
        ]);
        wp_add_inline_script('hw-messages-boot', 'window.HearthwriteMessages=' . wp_json_encode($boot) . ';', 'before');
        if (function_exists('hw_frontend_enqueue_island')) {
            hw_frontend_enqueue_island('messages');
        }
    }
}

if (!function_exists('hw_messages_render_react_island_markup')) {
    function hw_messages_render_react_island_markup() {
        return '<div id="hw-messages-root" class="hw-messages-shell" data-hw-messages="react"></div>';
    }
}

if (!function_exists('hw_notifications_prepare_react_island_assets')) {
    function hw_notifications_prepare_react_island_assets() {
        wp_register_script('hw-notifications-boot', false, [], null, true);
        wp_enqueue_script('hw-notifications-boot');
        $boot = array_merge(hw_social_boot_common(), [
            'restNotifications' => rest_url('hw/v1/social/notifications'),
            'unreadCount' => (is_user_logged_in() && function_exists('hw_notifications_unread_count'))
                ? (int) hw_notifications_unread_count('user_' . get_current_user_id())
                : 0,
            'prefs' => (is_user_logged_in() && function_exists('hw_notifications_user_prefs'))
                ? hw_notifications_user_prefs(get_current_user_id())
                : [],
        ]);
        wp_add_inline_script('hw-notifications-boot', 'window.HearthwriteNotifications=' . wp_json_encode($boot) . ';', 'before');
        if (function_exists('hw_frontend_enqueue_island')) {
            hw_frontend_enqueue_island('notifications');
        }
    }
}

if (!function_exists('hw_notifications_render_react_island_markup')) {
    function hw_notifications_render_react_island_markup() {
        return '<div id="hw-notifications-root" class="hw-notifications-shell" data-hw-notifications="react"></div>';
    }
}

add_filter('template_include', static function ($template) {
    if (function_exists('hw_communities_react_shell_active') && hw_communities_react_shell_active()) {
        $shell = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/social-react-shell.php';
        if (is_readable($shell)) {
            $GLOBALS['hw_social_react_shell'] = 'communities';
            return $shell;
        }
    }
    if (function_exists('hw_feed_react_shell_active') && hw_feed_react_shell_active()) {
        $shell = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/social-react-shell.php';
        if (is_readable($shell)) {
            $GLOBALS['hw_social_react_shell'] = 'feed';
            return $shell;
        }
    }
    if (function_exists('hw_messages_react_enabled') && hw_messages_react_enabled() && function_exists('hw_messages_is_page') && hw_messages_is_page()) {
        $shell = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/social-react-shell.php';
        if (is_readable($shell)) {
            $GLOBALS['hw_social_react_shell'] = 'messages';
            return $shell;
        }
    }
    if (function_exists('hw_notifications_react_enabled') && hw_notifications_react_enabled() && function_exists('hw_notifications_is_page') && hw_notifications_is_page()) {
        $shell = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/social-react-shell.php';
        if (is_readable($shell)) {
            $GLOBALS['hw_social_react_shell'] = 'notifications';
            return $shell;
        }
    }
    return $template;
}, 48);

add_filter('body_class', static function ($classes) {
    $which = $GLOBALS['hw_social_react_shell'] ?? '';
    if ($which) {
        $classes[] = 'hw-social-react';
        $classes[] = 'hw-social-react-' . sanitize_html_class($which);
        $classes[] = 'hw-hide-entry-title';
        $classes[] = 'content-style-unboxed';
    }
    return $classes;
});

add_action('wp_enqueue_scripts', static function () {
    $which = $GLOBALS['hw_social_react_shell'] ?? '';
    if ($which === '') {
        return;
    }

    $shell_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteSocialReactShell.css';
    if (is_readable($shell_css)) {
        wp_enqueue_style(
            'kchw-hw-social-react-shell',
            trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteSocialReactShell.css',
            ['kchw-hw-global-nav'],
            (string) filemtime($shell_css)
        );
    }

    if ($which === 'communities') {
        hw_communities_prepare_react_island_assets();
    } elseif ($which === 'feed') {
        hw_feed_prepare_react_island_assets();
    } elseif ($which === 'messages') {
        hw_messages_prepare_react_island_assets();
    } elseif ($which === 'notifications') {
        hw_notifications_prepare_react_island_assets();
    }
}, 30);
