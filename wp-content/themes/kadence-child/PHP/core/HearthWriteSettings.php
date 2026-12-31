<?php
/**
 * Account Settings hub — Appearance, Account, Privacy, Data & safety.
 *
 * Delete policy: authors choose keep stories published (orphaned) or unpublish all.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteSettingsProgression.php';

/* -------------------------------------------------------------------------
 * Page bootstrap
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_settings_is_page')) {
    function hw_settings_is_page() {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        if ($post->post_name === 'settings') {
            return true;
        }
        return has_shortcode((string) $post->post_content, 'hearthwrite_settings');
    }
}

if (!function_exists('hw_settings_ensure_page')) {
    function hw_settings_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $stored_id = (int) get_option('hw_settings_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                return;
            }
        }
        $existing = get_page_by_path('settings', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_settings')) {
                wp_update_post(['ID' => $existing->ID, 'post_content' => '[hearthwrite_settings]']);
            }
            update_option('hw_settings_page_id', $existing->ID);
            return;
        }
        $page_id = wp_insert_post([
            'post_title' => 'Settings',
            'post_name' => 'settings',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_settings]',
        ], true);
        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_settings_page_id', (int) $page_id);
        }
    }
}
add_action('init', 'hw_settings_ensure_page', 13);

if (!function_exists('hw_settings_enqueue_assets')) {
    function hw_settings_enqueue_assets() {
        if (is_admin() || !hw_settings_is_page()) {
            return;
        }
        $dir = trailingslashit(get_stylesheet_directory());
        $uri = trailingslashit(get_stylesheet_directory_uri());
        $css = $dir . 'CSS/HearthWriteSettings.css';
        $js = $dir . 'JS/HearthWriteSettings.js';
        $deps = [];
        $fe = $dir . 'CSS/HearthWriteFrontendTokens.css';
        if (is_readable($fe)) {
            wp_enqueue_style(
                'kchw-hw-frontend-tokens',
                $uri . 'CSS/HearthWriteFrontendTokens.css',
                [],
                (string) filemtime($fe)
            );
            $deps[] = 'kchw-hw-frontend-tokens';
        }
        if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
            $deps[] = 'kchw-hw-design-tokens';
        }
        if (wp_style_is('kchw-hw-theme-packs', 'registered') || wp_style_is('kchw-hw-theme-packs', 'enqueued')) {
            $deps[] = 'kchw-hw-theme-packs';
        }
        if (is_readable($css)) {
            wp_enqueue_style('hw-settings', $uri . 'CSS/HearthWriteSettings.css', $deps, (string) filemtime($css));
        }
        $notif_css = $dir . 'CSS/HearthWriteNotifications.css';
        if (is_readable($notif_css)) {
            $notif_deps = wp_style_is('hw-settings', 'enqueued') ? ['hw-settings'] : $deps;
            wp_enqueue_style('hw-settings-notif', $uri . 'CSS/HearthWriteNotifications.css', $notif_deps, (string) filemtime($notif_css));
        }
        if (is_readable($js)) {
            wp_enqueue_script('hw-settings', $uri . 'JS/HearthWriteSettings.js', [], (string) filemtime($js), true);
            wp_localize_script('hw-settings', 'hwSettings', [
                'ajax' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_story_nonce'),
                'i18n' => [
                    'saved' => __('Saved.', 'default'),
                    'error' => __('Could not save.', 'default'),
                    'confirmDelete' => __('This schedules permanent account deletion. Continue?', 'default'),
                ],
            ]);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_settings_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (function_exists('hw_settings_is_page') && hw_settings_is_page()) {
        $classes[] = 'hw-settings-page';
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

/* -------------------------------------------------------------------------
 * Orphan-author holder + delete execution
 * (Status / privacy / orphan display live in HearthWriteAccountSafety.php)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_account_orphan_author_login')) {
    function hw_account_orphan_author_login() {
        return (string) apply_filters('hw_account_orphan_author_login', 'hw_orphaned_author');
    }
}

if (!function_exists('hw_account_orphan_author_id')) {
    /**
     * System user that holds stories kept after account deletion.
     */
    function hw_account_orphan_author_id() {
        $cached = (int) get_option('hw_orphan_author_id', 0);
        if ($cached > 0 && get_userdata($cached)) {
            return $cached;
        }
        $login = hw_account_orphan_author_login();
        $existing = get_user_by('login', $login);
        if ($existing instanceof WP_User) {
            update_option('hw_orphan_author_id', (int) $existing->ID, false);
            return (int) $existing->ID;
        }
        $pass = wp_generate_password(32, true, true);
        $uid = wp_insert_user([
            'user_login' => $login,
            'user_pass' => $pass,
            'user_email' => 'orphaned-authors+' . wp_generate_password(8, false) . '@hearthwrite.invalid',
            'display_name' => __('Former author', 'default'),
            'nickname' => __('Former author', 'default'),
            'role' => 'subscriber',
            'show_admin_bar_front' => false,
        ]);
        if (is_wp_error($uid) || !$uid) {
            return 0;
        }
        update_user_meta((int) $uid, 'hw_is_orphan_author', '1');
        update_user_meta((int) $uid, 'hw_author_kind', 'orphan');
        if (function_exists('hw_account_attribution_cache_flush')) {
            hw_account_attribution_cache_flush();
        }
        update_user_meta((int) $uid, 'hw_profile_bio', __('This account holds stories kept online after an author left Hearthwrite.', 'default'));
        update_option('hw_orphan_author_id', (int) $uid, false);
        return (int) $uid;
    }
}

if (!function_exists('hw_account_author_story_ids')) {
    /**
     * @return int[]
     */
    function hw_account_author_story_ids($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return [];
        }
        $ids = get_posts([
            'post_type' => 'story',
            'author' => $user_id,
            'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => 500,
            'fields' => 'ids',
            'no_found_rows' => true,
            'suppress_filters' => true,
        ]);
        return array_map('absint', (array) $ids);
    }
}

if (!function_exists('hw_account_unpublish_author_content')) {
    function hw_account_unpublish_author_content($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        $story_ids = hw_account_author_story_ids($user_id);
        foreach ($story_ids as $sid) {
            wp_update_post([
                'ID' => $sid,
                'post_status' => 'draft',
            ]);
            update_post_meta($sid, 'hw_unpublished_on_account_delete', current_time('mysql'));
        }
        $chapters = get_posts([
            'post_type' => 'chapter',
            'author' => $user_id,
            'post_status' => ['publish', 'pending', 'private', 'future'],
            'posts_per_page' => 2000,
            'fields' => 'ids',
            'no_found_rows' => true,
            'suppress_filters' => true,
        ]);
        foreach ((array) $chapters as $cid) {
            wp_update_post([
                'ID' => (int) $cid,
                'post_status' => 'draft',
            ]);
        }
    }
}

if (!function_exists('hw_account_orphan_author_content')) {
    function hw_account_orphan_author_content($user_id) {
        $user_id = absint($user_id);
        $orphan_id = hw_account_orphan_author_id();
        if ($user_id <= 0 || $orphan_id <= 0 || $user_id === $orphan_id) {
            return $orphan_id;
        }
        $user = get_userdata($user_id);
        $label = $user ? (string) $user->display_name : '';
        $story_ids = hw_account_author_story_ids($user_id);
        foreach ($story_ids as $sid) {
            wp_update_post([
                'ID' => $sid,
                'post_author' => $orphan_id,
            ]);
            update_post_meta($sid, 'hw_orphaned_from_user_id', $user_id);
            if ($label !== '') {
                update_post_meta($sid, 'hw_orphaned_from_display_name', $label);
            }
            update_post_meta($sid, 'hw_orphaned_at', current_time('mysql'));
        }
        $chapters = get_posts([
            'post_type' => 'chapter',
            'author' => $user_id,
            'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => 2000,
            'fields' => 'ids',
            'no_found_rows' => true,
            'suppress_filters' => true,
        ]);
        foreach ((array) $chapters as $cid) {
            wp_update_post([
                'ID' => (int) $cid,
                'post_author' => $orphan_id,
            ]);
        }
        return $orphan_id;
    }
}

if (!function_exists('hw_account_finalize_delete')) {
    /**
     * Apply story policy and remove the WordPress user.
     *
     * @param string $stories_mode keep|unpublish
     */
    function hw_account_finalize_delete($user_id, $stories_mode = 'keep') {
        $user_id = absint($user_id);
        if ($user_id <= 0 || user_can($user_id, 'manage_options')) {
            return new WP_Error('hw_account_protected', __('This account cannot be deleted automatically.', 'default'));
        }
        $stories_mode = ($stories_mode === 'unpublish') ? 'unpublish' : 'keep';
        $orphan_id = hw_account_orphan_author_id();

        if ($stories_mode === 'unpublish') {
            hw_account_unpublish_author_content($user_id);
        } else {
            hw_account_orphan_author_content($user_id);
        }

        if (function_exists('hw_account_audit_log')) {
            hw_account_audit_log($user_id, 'delete_finalize', ['stories' => $stories_mode]);
        }

        if (!function_exists('wp_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        $reassign = $orphan_id > 0 ? $orphan_id : null;
        $ok = wp_delete_user($user_id, $reassign);
        if (!$ok) {
            return new WP_Error('hw_account_delete_failed', __('Could not delete account.', 'default'));
        }
        return true;
    }
}

if (!function_exists('hw_account_process_pending_deletes')) {
    function hw_account_process_pending_deletes() {
        $q = new WP_User_Query([
            'number' => 40,
            'meta_query' => [
                'relation' => 'AND',
                [
                    'key' => 'hw_account_status',
                    'value' => 'pending_delete',
                ],
                [
                    'key' => 'hw_account_delete_at',
                    'value' => time(),
                    'compare' => '<=',
                    'type' => 'NUMERIC',
                ],
            ],
            'fields' => 'ID',
        ]);
        foreach ((array) $q->get_results() as $uid) {
            $uid = absint($uid);
            $mode = sanitize_key((string) get_user_meta($uid, 'hw_account_delete_stories', true));
            if ($mode !== 'unpublish') {
                $mode = 'keep';
            }
            hw_account_finalize_delete($uid, $mode);
        }
    }
}

/* -------------------------------------------------------------------------
 * AJAX helpers
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_settings_ajax_require_user')) {
    function hw_settings_ajax_require_user() {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Please sign in.', 'default')], 401);
        }
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash((string) $_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'hw_story_nonce')) {
            wp_send_json_error(['message' => __('Security check failed.', 'default')], 403);
        }
        return get_current_user_id();
    }
}

add_action('wp_ajax_hw_settings_change_password', static function () {
    $uid = hw_settings_ajax_require_user();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('settings_password', 5, HOUR_IN_SECONDS);
    }
    $user = get_userdata($uid);
    if (!$user) {
        wp_send_json_error(['message' => __('User not found.', 'default')], 404);
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords must not be altered
    $current = isset($_POST['current_password']) ? (string) wp_unslash($_POST['current_password']) : '';
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords must not be altered
    $new = isset($_POST['new_password']) ? (string) wp_unslash($_POST['new_password']) : '';
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords must not be altered
    $confirm = isset($_POST['confirm_password']) ? (string) wp_unslash($_POST['confirm_password']) : '';
    if ($current === '' || $new === '') {
        wp_send_json_error(['message' => __('Fill in all password fields.', 'default')], 400);
    }
    if (!wp_check_password($current, $user->user_pass, $uid)) {
        wp_send_json_error(['message' => __('Current password is incorrect.', 'default')], 400);
    }
    if (strlen($new) < 8) {
        wp_send_json_error(['message' => __('New password must be at least 8 characters.', 'default')], 400);
    }
    if ($new !== $confirm) {
        wp_send_json_error(['message' => __('New passwords do not match.', 'default')], 400);
    }
    wp_set_password($new, $uid);
    wp_set_auth_cookie($uid, true);
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'password_change', []);
    }
    wp_send_json_success(['message' => __('Password updated.', 'default')]);
});

add_action('wp_ajax_hw_settings_request_email_change', static function () {
    $uid = hw_settings_ajax_require_user();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('settings_email_change', 3, HOUR_IN_SECONDS);
    }
    $email = isset($_POST['email']) ? sanitize_email(wp_unslash((string) $_POST['email'])) : '';
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password must not be altered
    $password = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';
    $user = get_userdata($uid);
    if (!$user || $email === '' || !is_email($email)) {
        wp_send_json_error(['message' => __('Enter a valid email.', 'default')], 400);
    }
    if (strcasecmp($email, (string) $user->user_email) === 0) {
        wp_send_json_error(['message' => __('That is already your email.', 'default')], 400);
    }
    if (!wp_check_password($password, $user->user_pass, $uid)) {
        wp_send_json_error(['message' => __('Password is incorrect.', 'default')], 400);
    }
    if (email_exists($email)) {
        wp_send_json_error(['message' => __('That email is already in use.', 'default')], 400);
    }
    $token = wp_generate_password(32, false);
    update_user_meta($uid, 'hw_email_pending', $email);
    update_user_meta($uid, 'hw_email_pending_token', $token);
    update_user_meta($uid, 'hw_email_pending_at', time());
    $link = add_query_arg(
        [
            'hw_confirm_email' => $token,
            'uid' => $uid,
        ],
        home_url('/')
    );
    $subject = sprintf('[%s] Confirm your new email', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES));
    $body = "Confirm your new Hearthwrite email by visiting:\n\n{$link}\n\nThis link expires in 3 days.";
    $sent = wp_mail($email, $subject, $body);
    if (!$sent) {
        wp_send_json_error(['message' => __('Could not send confirmation email. Try again later.', 'default')], 500);
    }
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'email_change_request', ['email' => $email]);
    }
    wp_send_json_success(['message' => __('Check the new inbox for a confirmation link.', 'default')]);
});

add_action('wp_ajax_hw_settings_resend_email_verify', static function () {
    $uid = hw_settings_ajax_require_user();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('settings_email_verify', 3, HOUR_IN_SECONDS);
    }
    if (!function_exists('hw_account_email_send_verification')) {
        wp_send_json_error(['message' => __('Verification unavailable.', 'default')], 500);
    }
    $result = hw_account_email_send_verification($uid);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], 400);
    }
    wp_send_json_success(['message' => __('Verification email sent. Check your inbox.', 'default')]);
});

add_action('wp_ajax_hw_settings_save_privacy', static function () {
    $uid = hw_settings_ajax_require_user();
    $vis = isset($_POST['visibility']) ? sanitize_key(wp_unslash((string) $_POST['visibility'])) : 'public';
    if (!in_array($vis, ['public', 'registered', 'private'], true)) {
        $vis = 'public';
    }
    $hide = !empty($_POST['hide_reading']) ? '1' : '0';
    $dm = isset($_POST['dm_policy']) ? sanitize_key(wp_unslash((string) $_POST['dm_policy'])) : 'friends';
    $allowed_dm = function_exists('hw_account_dm_policy_allowed')
        ? hw_account_dm_policy_allowed()
        : ['everyone', 'followers', 'following', 'friends', 'nobody'];
    if (!in_array($dm, $allowed_dm, true)) {
        $dm = 'friends';
    }
    update_user_meta($uid, 'hw_privacy_profile_visibility', $vis);
    update_user_meta($uid, 'hw_privacy_hide_reading', $hide);
    update_user_meta($uid, 'hw_privacy_dm_policy', $dm);
    if (array_key_exists('allow_author_email_export', $_POST)) {
        $allow_export = !empty($_POST['allow_author_email_export']) && (string) $_POST['allow_author_email_export'] !== '0' ? '1' : '0';
        update_user_meta($uid, 'hw_allow_author_email_export', $allow_export);
    }
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'privacy_save', ['visibility' => $vis, 'hide_reading' => $hide, 'dm_policy' => $dm]);
    }
    wp_send_json_success([
        'message' => __('Privacy saved.', 'default'),
        'privacy' => hw_account_privacy_get($uid),
    ]);
});

add_action('wp_ajax_hw_settings_save_content_prefs', static function () {
    $uid = hw_settings_ajax_require_user();
    if (!function_exists('hw_account_content_prefs_save')) {
        wp_send_json_error(['message' => __('Unavailable.', 'default')], 500);
    }
    $prefs = hw_account_content_prefs_save($uid, [
        'show_mature' => !empty($_POST['show_mature']),
        'show_explicit' => !empty($_POST['show_explicit']),
        'blur_mature_covers' => !empty($_POST['blur_mature_covers']),
    ]);
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'content_prefs_save', $prefs);
    }
    wp_send_json_success([
        'message' => __('Reading content preferences saved.', 'default'),
        'prefs' => $prefs,
    ]);
});

add_action('wp_ajax_hw_settings_pause_account', static function () {
    $uid = hw_settings_ajax_require_user();
    if (hw_account_status($uid) === 'pending_delete') {
        wp_send_json_error(['message' => __('Cancel scheduled deletion before pausing.', 'default')], 400);
    }
    update_user_meta($uid, 'hw_account_status', 'paused');
    update_user_meta($uid, 'hw_account_paused_at', time());
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'account_pause', []);
    }
    wp_send_json_success(['message' => __('Account paused. Your stories stay up; discovery and digests are quieted.', 'default'), 'status' => 'paused']);
});

add_action('wp_ajax_hw_settings_unpause_account', static function () {
    $uid = hw_settings_ajax_require_user();
    if (hw_account_status($uid) !== 'paused') {
        wp_send_json_error(['message' => __('Account is not paused.', 'default')], 400);
    }
    update_user_meta($uid, 'hw_account_status', 'active');
    delete_user_meta($uid, 'hw_account_paused_at');
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'account_unpause', []);
    }
    wp_send_json_success(['message' => __('Welcome back — account is active again.', 'default'), 'status' => 'active']);
});

add_action('wp_ajax_hw_settings_request_delete', static function () {
    $uid = hw_settings_ajax_require_user();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('settings_delete_request', 3, DAY_IN_SECONDS);
    }
    if (user_can($uid, 'manage_options')) {
        wp_send_json_error(['message' => __('Admin accounts cannot use self-serve deletion.', 'default')], 403);
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password must not be altered
    $password = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';
    $user = get_userdata($uid);
    if (!$user || !wp_check_password($password, $user->user_pass, $uid)) {
        wp_send_json_error(['message' => __('Password is incorrect.', 'default')], 400);
    }
    $stories = isset($_POST['stories']) ? sanitize_key(wp_unslash((string) $_POST['stories'])) : 'keep';
    if ($stories !== 'unpublish') {
        $stories = 'keep';
    }
    $confirm = isset($_POST['confirm_phrase']) ? sanitize_text_field(wp_unslash((string) $_POST['confirm_phrase'])) : '';
    if (strcasecmp($confirm, 'DELETE') !== 0) {
        wp_send_json_error(['message' => __('Type DELETE to confirm.', 'default')], 400);
    }
    $days = hw_account_delete_cooloff_days();
    $at = time() + ($days * DAY_IN_SECONDS);
    update_user_meta($uid, 'hw_account_status', 'pending_delete');
    update_user_meta($uid, 'hw_account_delete_requested_at', time());
    update_user_meta($uid, 'hw_account_delete_at', $at);
    update_user_meta($uid, 'hw_account_delete_stories', $stories);
    delete_user_meta($uid, 'hw_account_paused_at');
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'delete_request', ['stories' => $stories, 'delete_at' => $at]);
    }
    wp_send_json_success([
        'message' => sprintf(
            /* translators: %d: cool-off days */
            __('Deletion scheduled in %d days. You can cancel anytime before then.', 'default'),
            $days
        ),
        'status' => 'pending_delete',
        'delete_at' => $at,
        'stories' => $stories,
        'cooloff_days' => $days,
    ]);
});

add_action('wp_ajax_hw_settings_cancel_delete', static function () {
    $uid = hw_settings_ajax_require_user();
    if (hw_account_status($uid) !== 'pending_delete') {
        wp_send_json_error(['message' => __('No deletion is scheduled.', 'default')], 400);
    }
    update_user_meta($uid, 'hw_account_status', 'active');
    delete_user_meta($uid, 'hw_account_delete_requested_at');
    delete_user_meta($uid, 'hw_account_delete_at');
    delete_user_meta($uid, 'hw_account_delete_stories');
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'delete_cancel', []);
    }
    wp_send_json_success(['message' => __('Deletion cancelled. Your account stays active.', 'default'), 'status' => 'active']);
});

add_action('wp_ajax_hw_settings_export_data', static function () {
    $uid = hw_settings_ajax_require_user();
    if (function_exists('hw_rate_limit_fail_json')) {
        hw_rate_limit_fail_json('settings_export', 5, HOUR_IN_SECONDS);
    }
    $user = get_userdata($uid);
    if (!$user) {
        wp_send_json_error(['message' => __('User not found.', 'default')], 404);
    }
    $stories = [];
    foreach (hw_account_author_story_ids($uid) as $sid) {
        $p = get_post($sid);
        if (!$p) {
            continue;
        }
        $stories[] = [
            'id' => $sid,
            'title' => $p->post_title,
            'status' => $p->post_status,
            'url' => get_permalink($sid),
        ];
    }
    $payload = [
        'exported_at' => gmdate('c'),
        'user' => [
            'id' => $uid,
            'login' => $user->user_login,
            'email' => $user->user_email,
            'display_name' => $user->display_name,
            'registered' => $user->user_registered,
        ],
        'account_status' => hw_account_status($uid),
        'privacy' => hw_account_privacy_get($uid),
        'content_prefs' => function_exists('hw_account_content_prefs_get') ? hw_account_content_prefs_get($uid) : [],
        'stories' => $stories,
        'meta' => [
            'bio' => (string) get_user_meta($uid, 'hw_profile_bio', true),
            'ui_theme' => (string) get_user_meta($uid, 'hw_ui_theme', true),
            'timezone' => (string) get_user_meta($uid, 'hw_tz', true),
            'quiet_mode' => (string) get_user_meta($uid, 'hw_rpg_quiet_mode', true) === '1',
            'leaderboard_opt_out' => (string) get_user_meta($uid, 'hw_leaderboard_opt_out', true) === '1',
            'arena_prompt_alerts' => (string) get_user_meta($uid, 'hw_arena_prompt_alerts', true) === '1',
            'allow_author_email_export' => (string) get_user_meta($uid, 'hw_allow_author_email_export', true) === '1',
        ],
    ];
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'export_data', ['story_count' => count($stories)]);
    }
    wp_send_json_success([
        'filename' => 'hearthwrite-export-' . $uid . '-' . gmdate('Ymd') . '.json',
        'export' => $payload,
    ]);
});

/* -------------------------------------------------------------------------
 * Shortcode UI
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_settings_render_field_msg')) {
    function hw_settings_render_field_msg($attr) {
        printf('<p class="hw-settings__msg" data-hw-settings-msg="%s" hidden></p>', esc_attr($attr));
    }
}

if (!function_exists('hw_settings_shortcode')) {
    function hw_settings_shortcode() {
        $profile_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('profile', '/profile/')
            : home_url('/profile/');
        $notif_url = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('notifications', '/notifications/')
            : home_url('/notifications/');
        $login_url = wp_login_url(home_url('/settings/#appearance'));

        if (!is_user_logged_in()) {
            ob_start();
            ?>
            <div class="hw-settings hw-settings--guest">
                <div class="hw-settings__guest-card">
                    <h1 class="hw-settings__title"><?php esc_html_e('Settings', 'default'); ?></h1>
                    <p class="hw-settings__lead"><?php esc_html_e('Sign in to manage appearance, account security, privacy, and data.', 'default'); ?></p>
                    <a class="hw-settings__cta" href="<?php echo esc_url($login_url); ?>"><?php esc_html_e('Sign in', 'default'); ?></a>
                </div>
            </div>
            <?php
            return (string) ob_get_clean();
        }

        if (function_exists('hw_notifications_load_php_render')) {
            hw_notifications_load_php_render();
        }

        $uid = get_current_user_id();
        $user = get_userdata($uid);
        $current = function_exists('hw_ui_theme_get') ? hw_ui_theme_get($uid) : 'ember';
        $motion_now = function_exists('hw_ui_motion_get') ? hw_ui_motion_get($uid) : 'on';
        $cursor_fx_now = function_exists('hw_cursor_fx_scope_get') ? hw_cursor_fx_scope_get($uid) : 'activities';
        if ($current === 'cinder') { $current = 'ember'; }
        $catalog = function_exists('hw_ui_theme_catalog') ? hw_ui_theme_catalog() : [];
        $tile_now = $current;
        /* Settings tiles map 1:1 onto the 6 site-wide room themes. Light/dark flips via the header toggle (Obsidian & Alabaster lock dark/light). */
        $theme_tiles = [
            'ember' => ['label' => __('Walnut Hearth', 'default'), 'pack' => 'ember', 'scheme' => ''],
            'obsidian' => ['label' => __('Obsidian (True Dark)', 'default'), 'pack' => 'obsidian', 'scheme' => 'dark'],
            'alabaster' => ['label' => __('Alabaster (True White)', 'default'), 'pack' => 'alabaster', 'scheme' => 'light'],
            'midnight' => ['label' => __('Midnight Slate', 'default'), 'pack' => 'midnight', 'scheme' => ''],
            'botanical' => ['label' => __('Botanical Study', 'default'), 'pack' => 'botanical', 'scheme' => ''],
            'crimson' => ['label' => __('Crimson Archive', 'default'), 'pack' => 'crimson', 'scheme' => ''],
        ];
        foreach ($theme_tiles as $tile_id => $tile) {
            if ($catalog && !isset($catalog[$tile['pack']])) {
                unset($theme_tiles[$tile_id]);
            }
        }
        if (!isset($theme_tiles[$tile_now])) {
            $tile_now = 'ember';
        }
        $privacy = hw_account_privacy_get($uid);
        $status = hw_account_status($uid);
        $delete_at = (int) get_user_meta($uid, 'hw_account_delete_at', true);
        $delete_stories = sanitize_key((string) get_user_meta($uid, 'hw_account_delete_stories', true));
        if ($delete_stories !== 'unpublish') {
            $delete_stories = 'keep';
        }
        $cooloff = hw_account_delete_cooloff_days();
        $story_count = count(hw_account_author_story_ids($uid));
        $pending_email = sanitize_email((string) get_user_meta($uid, 'hw_email_pending', true));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
        $email_flash = isset($_GET['hw_email_confirmed']) ? true : false;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
        $email_verified_flash = isset($_GET['hw_email_verified']) ? true : false;
        $email_verified_flag = (string) get_user_meta($uid, 'hw_email_verified', true);
        $needs_email_verify = ($email_verified_flag === '0');
        $email_verify_mail_ready = function_exists('hw_account_outbound_mail_configured')
            ? hw_account_outbound_mail_configured()
            : true;
        $content_prefs = function_exists('hw_account_content_prefs_get')
            ? hw_account_content_prefs_get($uid)
            : ['show_mature' => true, 'show_explicit' => false, 'blur_mature_covers' => true];
        $gb_account = function_exists('hw_guidebook_topic_url')
            ? hw_guidebook_topic_url('account-settings')
            : home_url('/guidebook/topic/account-settings/');

        ob_start();
        ?>
        <div
            class="hw-settings"
            data-hw-settings
            data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>"
            data-status="<?php echo esc_attr($status); ?>"
        >
            <header class="hw-settings__header">
                <h1 class="hw-settings__title"><?php esc_html_e('Settings', 'default'); ?></h1>
                <p class="hw-settings__lead"><?php esc_html_e('Appearance, account security, privacy, notifications, and how your stories are handled if you leave.', 'default'); ?></p>
                <?php if ($needs_email_verify) : ?>
                    <p class="hw-settings__banner hw-settings__banner--pause">
                        <?php if ($email_verify_mail_ready) : ?>
                            <?php esc_html_e('Confirm your email to unlock story import and peer Job Board posting.', 'default'); ?>
                            <button type="button" class="hw-settings__banner-btn" data-hw-settings-resend-verify><?php esc_html_e('Resend verification', 'default'); ?></button>
                        <?php else : ?>
                            <?php esc_html_e('Email verification isn’t available on this site yet. You can read and explore. Import and peer Job Board posting stay locked until mail is turned on and your email is confirmed.', 'default'); ?>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
                <?php if ($status === 'paused') : ?>
                    <p class="hw-settings__banner hw-settings__banner--pause"><?php esc_html_e('Your account is paused. Stories stay online; discovery and digests are quieted.', 'default'); ?></p>
                <?php elseif ($status === 'pending_delete') : ?>
                    <p class="hw-settings__banner hw-settings__banner--danger">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: date, 2: keep|unpublish label */
                            __('Account deletion scheduled for %1$s. Stories: %2$s.', 'default'),
                            $delete_at > 0 ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $delete_at) : __('soon', 'default'),
                            $delete_stories === 'unpublish'
                                ? __('will be unpublished', 'default')
                                : __('will stay up under Former author', 'default')
                        ));
                        ?>
                    </p>
                <?php endif; ?>
                <?php if ($email_flash) : ?>
                    <p class="hw-settings__banner hw-settings__banner--ok"><?php esc_html_e('Email address confirmed and updated.', 'default'); ?></p>
                <?php endif; ?>
                <?php if ($email_verified_flash) : ?>
                    <p class="hw-settings__banner hw-settings__banner--ok"><?php esc_html_e('Email verified. Import and peer Job Board posting are unlocked.', 'default'); ?></p>
                <?php endif; ?>
            </header>

            <div class="hw-settings__layout">
                <nav class="hw-settings__rail" aria-label="<?php esc_attr_e('Settings sections', 'default'); ?>">
                    <?php if ($user) :
                        $who = trim((string) $user->display_name) !== '' ? (string) $user->display_name : (string) $user->user_login;
                        $initials = '';
                        foreach (array_slice(preg_split('/\s+/', trim($who)) ?: [], 0, 2) as $word) {
                            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
                        }
                        ?>
                        <div class="hw-settings__who">
                            <span class="hw-settings__avatar" aria-hidden="true"><?php echo esc_html($initials); ?></span>
                            <span class="hw-settings__who-text">
                                <strong><?php echo esc_html($who); ?></strong>
                                <small><?php echo esc_html((string) $user->user_email); ?></small>
                            </span>
                        </div>
                    <?php endif; ?>
                    <a class="hw-settings__rail-link is-active" href="#appearance" data-hw-settings-nav="appearance">
                        <strong><?php esc_html_e('Appearance', 'default'); ?></strong>
                        <small><?php esc_html_e('Site color theme', 'default'); ?></small>
                    </a>
                    <a class="hw-settings__rail-link" href="#account" data-hw-settings-nav="account">
                        <strong><?php esc_html_e('Account', 'default'); ?></strong>
                        <small><?php esc_html_e('Password & email', 'default'); ?></small>
                    </a>
                    <a class="hw-settings__rail-link" href="#privacy" data-hw-settings-nav="privacy">
                        <strong><?php esc_html_e('Privacy', 'default'); ?></strong>
                        <small><?php esc_html_e('Profile & reading content', 'default'); ?></small>
                    </a>
                    <a class="hw-settings__rail-link" href="#genres" data-hw-settings-nav="genres">
                        <strong><?php esc_html_e('Genre preferences', 'default'); ?></strong>
                        <small><?php esc_html_e('Shelves that shape discovery', 'default'); ?></small>
                    </a>
                    <a class="hw-settings__rail-link" href="#progression" data-hw-settings-nav="progression">
                        <strong><?php esc_html_e('Progress & streaks', 'default'); ?></strong>
                        <small><?php esc_html_e('Timezone, Quiet Mode & leaderboards', 'default'); ?></small>
                    </a>
                    <a class="hw-settings__rail-link" href="#notifications" data-hw-settings-nav="notifications">
                        <strong><?php esc_html_e('Notifications', 'default'); ?></strong>
                        <small><?php esc_html_e('Inbox & email toggles', 'default'); ?></small>
                    </a>
                    <a class="hw-settings__rail-link" href="#safety" data-hw-settings-nav="safety">
                        <strong><?php esc_html_e('Data & safety', 'default'); ?></strong>
                        <small><?php esc_html_e('Pause, export, delete', 'default'); ?></small>
                    </a>
                    <a class="hw-settings__rail-link" href="<?php echo esc_url($profile_url); ?>">
                        <strong><?php esc_html_e('Public profile', 'default'); ?></strong>
                        <small><?php esc_html_e('Open your Hearth', 'default'); ?></small>
                    </a>
                    <a class="hw-settings__rail-link" href="<?php echo esc_url($notif_url); ?>">
                        <strong><?php esc_html_e('Inbox', 'default'); ?></strong>
                        <small><?php esc_html_e('Notification feed', 'default'); ?></small>
                    </a>
                </nav>

                <div class="hw-settings__main">
                    <section class="hw-settings__panel" id="appearance" data-hw-settings-panel="appearance">
                        <div class="hw-settings__panel-head">
                            <h2><?php esc_html_e('Site appearance', 'default'); ?></h2>
                        </div>

                        <form class="hw-settings__appearance-form" data-hw-settings-appearance>
                            <div class="hw-settings__theme-grid" role="radiogroup" aria-label="<?php esc_attr_e('Site theme', 'default'); ?>">
                                <?php foreach ($theme_tiles as $tile_id => $tile) :
                                    $tile_sw = '';
                                    if ($tile_id !== 'ember' && !empty($catalog[$tile['pack']]['swatch'])) {
                                        $sw = $catalog[$tile['pack']]['swatch'];
                                        $sw_bg = sanitize_hex_color((string) ($sw['bg'] ?? ''));
                                        $sw_a  = sanitize_hex_color((string) ($sw['accent'] ?? ''));
                                        $sw_tx = sanitize_hex_color((string) ($sw['text'] ?? ''));
                                        if ($sw_bg && $sw_a && $sw_tx) {
                                            $tile_sw = sprintf(
                                                '--sw-bg:%s;--sw-a:%s;--sw-b:color-mix(in srgb,%s 36%%,%s);--sw-c:color-mix(in srgb,%s 20%%,%s);',
                                                $sw_bg,
                                                $sw_a,
                                                $sw_tx,
                                                $sw_bg,
                                                $sw_tx,
                                                $sw_bg
                                            );
                                        }
                                    }
                                ?>
                                    <label class="hw-settings__theme">
                                        <input
                                            type="radio"
                                            name="theme"
                                            value="<?php echo esc_attr($tile_id); ?>"
                                            data-pack="<?php echo esc_attr($tile['pack']); ?>"
                                            data-scheme="<?php echo esc_attr($tile['scheme']); ?>"
                                            <?php checked($tile_now, $tile_id); ?>
                                            data-hw-settings-theme
                                        />
                                        <span class="hw-settings__theme-card">
                                            <span class="hw-settings__theme-preview" data-tile="<?php echo esc_attr($tile_id); ?>"<?php echo $tile_sw !== '' ? ' style="' . esc_attr($tile_sw) . '"' : ''; ?> aria-hidden="true">
                                                <i></i><i></i><i></i><i></i>
                                            </span>
                                            <span class="hw-settings__theme-meta">
                                                <strong><?php echo esc_html($tile['label']); ?></strong>
                                                <svg class="hw-settings__theme-check" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="M3 8.5l3.2 3L13 4.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            </span>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="hw-settings__motion-row">
                                <span class="hw-settings__motion-label"><?php esc_html_e('Scene animations', 'default'); ?></span>
                                <div class="hw-settings__motion-seg" role="radiogroup" aria-label="<?php esc_attr_e('Scene animations', 'default'); ?>">
                                    <label class="hw-settings__motion-opt">
                                        <input type="radio" name="motion" value="on" <?php checked($motion_now, 'on'); ?> />
                                        <span><?php esc_html_e('On', 'default'); ?></span>
                                    </label>
                                    <label class="hw-settings__motion-opt">
                                        <input type="radio" name="motion" value="reduced" <?php checked($motion_now, 'reduced'); ?> />
                                        <span><?php esc_html_e('Reduced', 'default'); ?></span>
                                    </label>
                                </div>
                            </div>
                            <div class="hw-settings__motion-row">
                                <span class="hw-settings__motion-label"><?php esc_html_e('Interactive cursor', 'default'); ?></span>
                                <div class="hw-settings__motion-seg" role="radiogroup" aria-label="<?php esc_attr_e('Interactive cursor', 'default'); ?>">
                                    <label class="hw-settings__motion-opt">
                                        <input type="radio" name="cursor_fx" value="off" <?php checked($cursor_fx_now, 'off'); ?> />
                                        <span><?php esc_html_e('Off', 'default'); ?></span>
                                    </label>
                                    <label class="hw-settings__motion-opt">
                                        <input type="radio" name="cursor_fx" value="activities" <?php checked($cursor_fx_now, 'activities'); ?> />
                                        <span><?php esc_html_e('Activities', 'default'); ?></span>
                                    </label>
                                    <label class="hw-settings__motion-opt">
                                        <input type="radio" name="cursor_fx" value="studio" <?php checked($cursor_fx_now, 'studio'); ?> />
                                        <span><?php esc_html_e('Studio', 'default'); ?></span>
                                    </label>
                                    <label class="hw-settings__motion-opt">
                                        <input type="radio" name="cursor_fx" value="everywhere" <?php checked($cursor_fx_now, 'everywhere'); ?> />
                                        <span><?php esc_html_e('Everywhere', 'default'); ?></span>
                                    </label>
                                </div>
                            </div>
                            <p class="hw-settings__note"><?php esc_html_e('The header toggle flips between light and dark within your current theme. Changes apply immediately and follow you across devices.', 'default'); ?></p>
                            <div class="hw-settings__actions">
                                <button type="submit" class="hw-settings__btn hw-settings__btn--primary hw-settings__sr"><?php esc_html_e('Save appearance', 'default'); ?></button>
                                <?php hw_settings_render_field_msg('appearance'); ?>
                            </div>
                        </form>
                    </section>

                    <section class="hw-settings__panel" id="account" data-hw-settings-panel="account" hidden>
                        <div class="hw-settings__panel-head">
                            <h2><?php esc_html_e('Account', 'default'); ?></h2>
                            <p><?php esc_html_e('Sign-in email and password for this hearth.', 'default'); ?></p>
                        </div>

                        <div class="hw-settings__stack">
                            <div class="hw-settings__card">
                                <h3><?php esc_html_e('Email', 'default'); ?></h3>
                                <p class="hw-settings__hint">
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: %s: current email */
                                        __('Current: %s', 'default'),
                                        $user ? (string) $user->user_email : ''
                                    ));
                                    ?>
                                    <?php if ($needs_email_verify) : ?>
                                        · <strong><?php esc_html_e('Unverified', 'default'); ?></strong>
                                    <?php elseif ($email_verified_flag === '1') : ?>
                                        · <?php esc_html_e('Verified', 'default'); ?>
                                    <?php endif; ?>
                                </p>
                                <?php if ($needs_email_verify && $email_verify_mail_ready) : ?>
                                    <div class="hw-settings__actions">
                                        <button type="button" class="hw-settings__btn hw-settings__btn--ghost" data-hw-settings-resend-verify><?php esc_html_e('Resend verification email', 'default'); ?></button>
                                        <?php hw_settings_render_field_msg('verify'); ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($pending_email !== '') : ?>
                                    <p class="hw-settings__hint"><?php echo esc_html(sprintf(__('Pending confirmation: %s', 'default'), $pending_email)); ?></p>
                                <?php endif; ?>
                                <form data-hw-settings-email class="hw-settings__form">
                                    <label class="hw-settings__label">
                                        <span><?php esc_html_e('New email', 'default'); ?></span>
                                        <input type="email" name="email" required autocomplete="email" />
                                    </label>
                                    <label class="hw-settings__label">
                                        <span><?php esc_html_e('Current password', 'default'); ?></span>
                                        <input type="password" name="password" required autocomplete="current-password" />
                                    </label>
                                    <div class="hw-settings__actions">
                                        <button type="submit" class="hw-settings__btn hw-settings__btn--primary"><?php esc_html_e('Send confirmation', 'default'); ?></button>
                                        <?php hw_settings_render_field_msg('email'); ?>
                                    </div>
                                </form>
                            </div>

                            <div class="hw-settings__card">
                                <h3><?php esc_html_e('Password', 'default'); ?></h3>
                                <form data-hw-settings-password class="hw-settings__form">
                                    <label class="hw-settings__label">
                                        <span><?php esc_html_e('Current password', 'default'); ?></span>
                                        <input type="password" name="current_password" required autocomplete="current-password" />
                                    </label>
                                    <label class="hw-settings__label">
                                        <span><?php esc_html_e('New password', 'default'); ?></span>
                                        <input type="password" name="new_password" required minlength="8" autocomplete="new-password" />
                                    </label>
                                    <label class="hw-settings__label">
                                        <span><?php esc_html_e('Confirm new password', 'default'); ?></span>
                                        <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password" />
                                    </label>
                                    <div class="hw-settings__actions">
                                        <button type="submit" class="hw-settings__btn hw-settings__btn--primary"><?php esc_html_e('Update password', 'default'); ?></button>
                                        <?php hw_settings_render_field_msg('password'); ?>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </section>

                    <section class="hw-settings__panel" id="privacy" data-hw-settings-panel="privacy" hidden>
                        <div class="hw-settings__panel-head">
                            <h2><?php esc_html_e('Privacy', 'default'); ?></h2>
                            <p><?php esc_html_e('Control who can open your public profile shell. Stories you publish stay reachable by their own URLs.', 'default'); ?></p>
                        </div>
                        <form data-hw-settings-privacy class="hw-settings__form">
                            <fieldset class="hw-settings__fieldset">
                                <legend><?php esc_html_e('Profile visibility', 'default'); ?></legend>
                                <label class="hw-settings__choice">
                                    <input type="radio" name="visibility" value="public" <?php checked($privacy['visibility'], 'public'); ?> />
                                    <span>
                                        <strong><?php esc_html_e('Public', 'default'); ?></strong>
                                        <small><?php esc_html_e('Anyone can view your profile.', 'default'); ?></small>
                                    </span>
                                </label>
                                <label class="hw-settings__choice">
                                    <input type="radio" name="visibility" value="registered" <?php checked($privacy['visibility'], 'registered'); ?> />
                                    <span>
                                        <strong><?php esc_html_e('Members only', 'default'); ?></strong>
                                        <small><?php esc_html_e('Only signed-in readers.', 'default'); ?></small>
                                    </span>
                                </label>
                                <label class="hw-settings__choice">
                                    <input type="radio" name="visibility" value="private" <?php checked($privacy['visibility'], 'private'); ?> />
                                    <span>
                                        <strong><?php esc_html_e('Only me', 'default'); ?></strong>
                                        <small><?php esc_html_e('Hide the profile shell from everyone else.', 'default'); ?></small>
                                    </span>
                                </label>
                            </fieldset>
                            <label class="hw-settings__check">
                                <input type="checkbox" name="hide_reading" value="1" <?php checked(!empty($privacy['hide_reading'])); ?> />
                                <span><?php esc_html_e('Hide reading activity (continue-reading / library cues) from others on my profile', 'default'); ?></span>
                            </label>
                            <?php $allow_author_email_export = (string) get_user_meta($uid, 'hw_allow_author_email_export', true) === '1'; ?>
                            <label class="hw-settings__check">
                                <input type="checkbox" name="allow_author_email_export" value="1" <?php checked($allow_author_email_export); ?> data-hw-clm-email-export-toggle />
                                <span><?php esc_html_e('Share my email in subscriber exports for authors I follow', 'default'); ?></span>
                            </label>
                            <?php if (function_exists('hw_social_messaging_enabled') && hw_social_messaging_enabled()) : ?>
                            <fieldset class="hw-settings__fieldset">
                                <legend><?php esc_html_e('Direct messages', 'default'); ?></legend>
                                <p class="hw-settings__hint"><?php esc_html_e('Who can start a private conversation with you.', 'default'); ?></p>
                                <?php
                                $dm_policy = (string) ($privacy['dm_policy'] ?? 'friends');
                                foreach ([
                                    'everyone' => [__('Everyone signed in', 'default'), __('Any member can message you unless blocked.', 'default')],
                                    'followers' => [__('Followers', 'default'), __('People who follow you can start new threads.', 'default')],
                                    'following' => [__('People I follow', 'default'), __('Only members you follow can start new threads.', 'default')],
                                    'friends' => [__('Friends only (recommended)', 'default'), __('Only mutual friends can start new threads.', 'default')],
                                    'nobody' => [__('Nobody', 'default'), __('No new conversations; existing threads stay readable.', 'default')],
                                ] as $val => $copy) :
                                    ?>
                                    <label class="hw-settings__choice">
                                        <input type="radio" name="dm_policy" value="<?php echo esc_attr($val); ?>" <?php checked($dm_policy, $val); ?> />
                                        <span>
                                            <strong><?php echo esc_html($copy[0]); ?></strong>
                                            <small><?php echo esc_html($copy[1]); ?></small>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>
                            <?php
                            $blocked = function_exists('hw_social_block_list') ? hw_social_block_list($uid) : [];
                            if ($blocked) :
                                ?>
                                <div class="hw-settings__card">
                                    <h3><?php esc_html_e('Blocked members', 'default'); ?></h3>
                                    <ul class="hw-settings__blocked-list" data-hw-settings-blocked-list>
                                        <?php foreach ($blocked as $u) : ?>
                                            <li>
                                                <span><?php echo esc_html((string) ($u['name'] ?? '')); ?></span>
                                                <button type="button" class="hw-settings__btn hw-settings__btn--ghost" data-hw-unblock-user="<?php echo esc_attr((string) (int) ($u['id'] ?? 0)); ?>"><?php esc_html_e('Unblock', 'default'); ?></button>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                            <?php endif; ?>
                            <div class="hw-settings__actions">
                                <button type="submit" class="hw-settings__btn hw-settings__btn--primary"><?php esc_html_e('Save privacy', 'default'); ?></button>
                                <?php hw_settings_render_field_msg('privacy'); ?>
                            </div>
                        </form>

                        <div class="hw-settings__card" style="margin-top:1rem">
                            <h3><?php esc_html_e('Mature & adult content', 'default'); ?></h3>
                            <p class="hw-settings__hint"><?php esc_html_e('Controls what Explore surfaces for you. Story pages you open directly are unchanged.', 'default'); ?></p>
                            <form data-hw-settings-content class="hw-settings__form">
                                <label class="hw-settings__check">
                                    <input type="checkbox" name="show_mature" value="1" <?php checked(!empty($content_prefs['show_mature'])); ?> />
                                    <span><?php esc_html_e('Show Mature (17+) stories in Explore', 'default'); ?></span>
                                </label>
                                <label class="hw-settings__check">
                                    <input type="checkbox" name="show_explicit" value="1" <?php checked(!empty($content_prefs['show_explicit'])); ?> />
                                    <span><?php esc_html_e('Show Explicit / Adult stories in Explore', 'default'); ?></span>
                                </label>
                                <label class="hw-settings__check">
                                    <input type="checkbox" name="blur_mature_covers" value="1" <?php checked(!empty($content_prefs['blur_mature_covers'])); ?> />
                                    <span><?php esc_html_e('Blur mature/explicit covers in shelves when shown', 'default'); ?></span>
                                </label>
                                <div class="hw-settings__actions">
                                    <button type="submit" class="hw-settings__btn hw-settings__btn--primary"><?php esc_html_e('Save content prefs', 'default'); ?></button>
                                    <?php hw_settings_render_field_msg('content'); ?>
                                </div>
                            </form>
                        </div>
                    </section>

                    
                    <section class="hw-settings__panel" id="genres" data-hw-settings-panel="genres" hidden>
                        <div class="hw-settings__panel-head">
                            <h2><?php esc_html_e('Genre preferences', 'default'); ?></h2>
                            <p><?php esc_html_e('Pick up to three shelves. Reset clears them so discovery starts fresh.', 'default'); ?></p>
                        </div>
                        <div class="hw-settings__card" data-hw-settings-genres data-hw-genre-max="3">
                            <?php
                            $genre_saved = function_exists('hw_profile_reader_genre_prefs')
                                ? hw_profile_reader_genre_prefs($uid)
                                : [];
                            $genre_terms = function_exists('hw_homepage_genre_entry_tiles') ? hw_homepage_genre_entry_tiles(12) : [];
                            if (!$genre_terms && function_exists('hw_collections_genre_slugs_ordered')) {
                                foreach (hw_collections_genre_slugs_ordered() as $bucket) {
                                    $genre_terms[] = [
                                        'slug' => sanitize_key((string) $bucket),
                                        'name' => function_exists('hw_collections_genre_label')
                                            ? hw_collections_genre_label($bucket)
                                            : ucwords(str_replace('_', ' ', (string) $bucket)),
                                    ];
                                }
                            }
                            ?>
                            <?php if ($genre_terms) : ?>
                                <div class="hw-settings__genre-grid" role="group" aria-label="<?php esc_attr_e('Genre preferences', 'default'); ?>">
                                    <?php foreach ($genre_terms as $term) :
                                        $slug = sanitize_key((string) ($term['slug'] ?? ''));
                                        if ($slug === '') {
                                            continue;
                                        }
                                        $on = in_array($slug, $genre_saved, true);
                                        ?>
                                        <button
                                            type="button"
                                            class="hw-settings__genre<?php echo $on ? ' is-selected' : ''; ?>"
                                            data-hw-settings-genre="<?php echo esc_attr($slug); ?>"
                                            aria-pressed="<?php echo $on ? 'true' : 'false'; ?>"
                                        ><?php echo esc_html((string) ($term['name'] ?? $slug)); ?></button>
                                    <?php endforeach; ?>
                                </div>
                                <p class="hw-settings__hint" data-hw-settings-genre-count>
                                    <?php echo esc_html(sprintf(
                                        /* translators: 1: selected count, 2: max */
                                        __('%1$d of %2$d selected', 'default'),
                                        count($genre_saved),
                                        3
                                    )); ?>
                                </p>
                                <div class="hw-settings__actions">
                                    <button type="button" class="hw-settings__btn hw-settings__btn--primary" data-hw-settings-genre-save><?php esc_html_e('Save genre preferences', 'default'); ?></button>
                                    <button type="button" class="hw-settings__btn hw-settings__btn--ghost" data-hw-settings-genre-reset><?php esc_html_e('Reset', 'default'); ?></button>
                                    <?php hw_settings_render_field_msg('genres'); ?>
                                </div>
                            <?php else : ?>
                                <p class="hw-settings__hint"><?php esc_html_e('Genre shelves are not available yet.', 'default'); ?></p>
                            <?php endif; ?>
                        </div>
                    </section>

                    <?php if (function_exists('hw_settings_render_progression_panel')) { hw_settings_render_progression_panel($uid); } ?>

                    <section class="hw-settings__panel" id="notifications" data-hw-settings-panel="notifications" hidden>
                        <div class="hw-settings__panel-head">
                            <h2><?php esc_html_e('Notifications', 'default'); ?></h2>
                            <p>
                                <a href="<?php echo esc_url($notif_url); ?>"><?php esc_html_e('Open inbox', 'default'); ?></a>
                            </p>
                        </div>
                        <?php if (function_exists('hw_settings_render_arena_alerts_card')) { hw_settings_render_arena_alerts_card($uid); } ?>
                        <?php if (function_exists('hw_creator_ui_reader_digest_card')) { echo hw_creator_ui_reader_digest_card(); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ } ?>
                        <div class="hw-settings__card hw-settings__card--notif">
                            <?php
                            // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- hw_notifications_render_prefs_form() escapes all dynamic values internally.
                            echo function_exists('hw_notifications_render_prefs_form')
                                ? hw_notifications_render_prefs_form([
                                    'id' => 'hw-settings-notif-prefs',
                                    'id_prefix' => 'hw-settings-notif',
                                    'show_heading' => false,
                                    'class' => 'hw-settings__notif-form',
                                ])
                                : '';
                            // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
                            ?>
                        </div>
                    </section>

                    <section class="hw-settings__panel" id="safety" data-hw-settings-panel="safety" hidden>
                        <div class="hw-settings__panel-head">
                            <h2><?php esc_html_e('Data & safety', 'default'); ?></h2>
                            <p><?php esc_html_e('Pause quietly, export a copy of your data, or leave Hearthwrite on your terms.', 'default'); ?></p>
                        </div>

                        <div class="hw-settings__stack">
                            <div class="hw-settings__card">
                                <h3><?php esc_html_e('Export', 'default'); ?></h3>
                                <p class="hw-settings__hint"><?php esc_html_e('Download a JSON snapshot of your account basics and story list.', 'default'); ?></p>
                                <div class="hw-settings__actions">
                                    <button type="button" class="hw-settings__btn hw-settings__btn--ghost" data-hw-settings-export><?php esc_html_e('Download my data', 'default'); ?></button>
                                    <?php hw_settings_render_field_msg('export'); ?>
                                </div>
                            </div>

                            <div class="hw-settings__card">
                                <h3><?php esc_html_e('Pause account', 'default'); ?></h3>
                                <p class="hw-settings__hint"><?php esc_html_e('Stories stay up. You are removed from discovery promotion and quieted for digests until you resume.', 'default'); ?></p>
                                <div class="hw-settings__actions">
                                    <?php if ($status === 'paused') : ?>
                                        <button type="button" class="hw-settings__btn hw-settings__btn--primary" data-hw-settings-unpause><?php esc_html_e('Resume account', 'default'); ?></button>
                                    <?php else : ?>
                                        <button type="button" class="hw-settings__btn hw-settings__btn--ghost" data-hw-settings-pause <?php disabled($status === 'pending_delete'); ?>><?php esc_html_e('Pause account', 'default'); ?></button>
                                    <?php endif; ?>
                                    <?php hw_settings_render_field_msg('pause'); ?>
                                </div>
                            </div>

                            <div class="hw-settings__card hw-settings__card--danger">
                                <h3><?php esc_html_e('Delete account', 'default'); ?></h3>
                                <p class="hw-settings__hint">
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: 1: cool-off days, 2: story count */
                                        __('Schedules permanent deletion after a %1$d-day cool-off. You currently have %2$d story post(s).', 'default'),
                                        $cooloff,
                                        $story_count
                                    ));
                                    ?>
                                    <?php if (!empty($gb_account)) : ?>
                                        <a href="<?php echo esc_url($gb_account); ?>"><?php esc_html_e('Learn more in the Guidebook', 'default'); ?></a>
                                    <?php endif; ?>
                                </p>

                                <?php if ($status === 'pending_delete') : ?>
                                    <div class="hw-settings__actions">
                                        <button type="button" class="hw-settings__btn hw-settings__btn--primary" data-hw-settings-cancel-delete><?php esc_html_e('Cancel deletion', 'default'); ?></button>
                                        <?php hw_settings_render_field_msg('delete'); ?>
                                    </div>
                                <?php else : ?>
                                    <form data-hw-settings-delete class="hw-settings__form">
                                        <fieldset class="hw-settings__fieldset">
                                            <legend><?php esc_html_e('What happens to your stories?', 'default'); ?></legend>
                                            <label class="hw-settings__choice">
                                                <input type="radio" name="stories" value="keep" checked />
                                                <span>
                                                    <strong><?php esc_html_e('Keep stories up (recommended)', 'default'); ?></strong>
                                                    <small><?php esc_html_e('Published work stays online credited to “Former author.” Readers keep their bookmarks and chapters.', 'default'); ?></small>
                                                </span>
                                            </label>
                                            <label class="hw-settings__choice">
                                                <input type="radio" name="stories" value="unpublish" />
                                                <span>
                                                    <strong><?php esc_html_e('Unpublish all stories', 'default'); ?></strong>
                                                    <small><?php esc_html_e('Your stories and chapters move to draft and leave public view before the account is removed.', 'default'); ?></small>
                                                </span>
                                            </label>
                                        </fieldset>
                                        <label class="hw-settings__label">
                                            <span><?php esc_html_e('Password', 'default'); ?></span>
                                            <input type="password" name="password" required autocomplete="current-password" />
                                        </label>
                                        <label class="hw-settings__label">
                                            <span><?php esc_html_e('Type DELETE to confirm', 'default'); ?></span>
                                            <input type="text" name="confirm_phrase" required autocomplete="off" />
                                        </label>
                                        <div class="hw-settings__actions">
                                            <button type="submit" class="hw-settings__btn hw-settings__btn--danger"><?php esc_html_e('Schedule deletion', 'default'); ?></button>
                                            <?php hw_settings_render_field_msg('delete'); ?>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_settings', 'hw_settings_shortcode');
