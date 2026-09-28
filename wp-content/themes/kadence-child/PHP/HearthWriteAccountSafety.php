<?php
/**
 * Account safety helpers — email verification, content prefs, audit log,
 * status/privacy/orphan display. Settings hub UI is lazy-loaded.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/* -------------------------------------------------------------------------
 * Content / mature-reading preferences
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_account_content_prefs_defaults')) {
    /**
     * @return array{show_mature:bool,show_explicit:bool,blur_mature_covers:bool}
     */
    function hw_account_content_prefs_defaults() {
        return [
            'show_mature' => true,
            'show_explicit' => false,
            'blur_mature_covers' => true,
        ];
    }
}

if (!function_exists('hw_account_content_prefs_get')) {
    /**
     * @return array{show_mature:bool,show_explicit:bool,blur_mature_covers:bool}
     */
    function hw_account_content_prefs_get($user_id = 0) {
        $user_id = absint($user_id) ?: get_current_user_id();
        $defaults = hw_account_content_prefs_defaults();
        if ($user_id <= 0) {
            return $defaults;
        }
        $raw = get_user_meta($user_id, 'hw_content_prefs', true);
        if (!is_array($raw)) {
            return $defaults;
        }
        return [
            'show_mature' => array_key_exists('show_mature', $raw) ? !empty($raw['show_mature']) : $defaults['show_mature'],
            'show_explicit' => array_key_exists('show_explicit', $raw) ? !empty($raw['show_explicit']) : $defaults['show_explicit'],
            'blur_mature_covers' => array_key_exists('blur_mature_covers', $raw) ? !empty($raw['blur_mature_covers']) : $defaults['blur_mature_covers'],
        ];
    }
}

if (!function_exists('hw_account_content_prefs_save')) {
    /**
     * @param array<string,mixed> $input
     * @return array{show_mature:bool,show_explicit:bool,blur_mature_covers:bool}
     */
    function hw_account_content_prefs_save($user_id, array $input) {
        $user_id = absint($user_id);
        $prefs = [
            'show_mature' => !empty($input['show_mature']),
            'show_explicit' => !empty($input['show_explicit']),
            'blur_mature_covers' => !empty($input['blur_mature_covers']),
        ];
        if ($user_id > 0) {
            update_user_meta($user_id, 'hw_content_prefs', $prefs);
        }
        return $prefs;
    }
}

if (!function_exists('hw_account_content_blocked_ratings')) {
    /**
     * Content ratings to exclude from discovery/Explore for this viewer.
     *
     * @return list<string>
     */
    function hw_account_content_blocked_ratings($user_id = 0) {
        $user_id = absint($user_id) ?: get_current_user_id();
        if ($user_id <= 0) {
            // Guests: hide explicit by default; mature stays visible.
            return ['explicit'];
        }
        $prefs = hw_account_content_prefs_get($user_id);
        $block = [];
        if (empty($prefs['show_mature'])) {
            $block[] = 'mature';
        }
        if (empty($prefs['show_explicit'])) {
            $block[] = 'explicit';
        }
        return $block;
    }
}

if (!function_exists('hw_account_content_meta_query_clauses')) {
    /**
     * Meta query clauses that exclude blocked ratings (AND with existing queries).
     *
     * @return list<array<string,mixed>>
     */
    function hw_account_content_meta_query_clauses($user_id = 0) {
        $blocked = hw_account_content_blocked_ratings($user_id);
        if (!$blocked) {
            return [];
        }
        $clauses = [];
        foreach ($blocked as $rating) {
            $clauses[] = [
                'relation' => 'OR',
                [
                    'key' => 'hw_story_content_rating',
                    'compare' => 'NOT EXISTS',
                ],
                [
                    'key' => 'hw_story_content_rating',
                    'value' => $rating,
                    'compare' => '!=',
                ],
            ];
        }
        return $clauses;
    }
}

/* -------------------------------------------------------------------------
 * Email verification
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_account_email_is_verified')) {
    /**
     * Whether the user may pass email-verification gates (import, create chapter,
     * peer callings, etc.).
     *
     * - Admins always pass.
     * - Meta `1` = verified.
     * - Empty meta = grandfathered (pre-gate accounts).
     * - Meta `0` = unverified: hard-block only when outbound mail is configured
     *   so a verify path exists. When mail is unconfigured (closed-beta / no
     *   SMTP), treat as unlocked so create/import match product copy that the
     *   user can keep using Hearthwrite. Enabling mail later re-hardens gates
     *   for still-unverified users without permanently setting verified=1.
     */
    function hw_account_email_is_verified($user_id = 0) {
        $user_id = absint($user_id) ?: get_current_user_id();
        if ($user_id <= 0) {
            return false;
        }
        if (user_can($user_id, 'manage_options')) {
            return true;
        }
        $flag = (string) get_user_meta($user_id, 'hw_email_verified', true);
        if ($flag === '1') {
            return true;
        }
        if ($flag === '0') {
            // Soft unlock while outbound mail cannot deliver a verify link.
            if (function_exists('hw_account_outbound_mail_configured')
                && !hw_account_outbound_mail_configured()
            ) {
                return true;
            }
            return false;
        }
        // Empty meta = grandfathered (accounts created before verification required).
        return true;
    }
}

if (!function_exists('hw_account_email_mark_verified')) {
    function hw_account_email_mark_verified($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        update_user_meta($user_id, 'hw_email_verified', '1');
        delete_user_meta($user_id, 'hw_email_verify_token');
        delete_user_meta($user_id, 'hw_email_verify_sent_at');
    }
}

if (!function_exists('hw_account_email_verification_required_message')) {
    function hw_account_email_verification_required_message() {
        return __('Confirm your email in Settings before importing stories or posting peer Job Board callings.', 'default');
    }
}

if (!function_exists('hw_account_outbound_mail_configured')) {
    /**
     * Whether this host is expected to deliver mail.
     *
     * Closed-beta droplets often have no MTA. PHP mail() returning true is not
     * treated as proof. Set HW_OUTBOUND_MAIL, the hw_account_outbound_mail_configured
     * filter, HW_SMTP_HOST / SMTP_HOST, option hw_outbound_mail=1, or an SMTP plugin.
     *
     * @return bool
     */
    function hw_account_outbound_mail_configured(): bool {
        if (defined('HW_OUTBOUND_MAIL')) {
            return (bool) HW_OUTBOUND_MAIL;
        }
        $filtered = apply_filters('hw_account_outbound_mail_configured', null);
        if ($filtered !== null) {
            return (bool) $filtered;
        }
        if ((defined('HW_SMTP_HOST') && HW_SMTP_HOST) || (defined('SMTP_HOST') && SMTP_HOST)) {
            return true;
        }
        $flag = get_option('hw_outbound_mail', '');
        if ($flag === '1' || $flag === 1 || $flag === true) {
            return true;
        }
        $wpms = get_option('wp_mail_smtp');
        if (is_array($wpms)) {
            $mailer = '';
            if (isset($wpms['mail']['mailer']) && is_string($wpms['mail']['mailer'])) {
                $mailer = $wpms['mail']['mailer'];
            } elseif (isset($wpms['mailer']) && is_string($wpms['mailer'])) {
                $mailer = $wpms['mailer'];
            }
            if ($mailer !== '' && $mailer !== 'mail') {
                return true;
            }
        }
        foreach (['fluentmail-settings', 'postman_options', 'swpsmtp_options'] as $option_name) {
            if (!empty(get_option($option_name))) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_account_email_send_verification')) {
    /**
     * @return true|WP_Error
     */
    function hw_account_email_send_verification($user_id) {
        $user_id = absint($user_id);
        if (!hw_account_outbound_mail_configured()) {
            return new WP_Error(
                'hw_email_unconfigured',
                __('Verification email isn’t available on this site right now. You can keep using Hearthwrite.', 'default')
            );
        }
        $user = get_userdata($user_id);
        if (!$user || empty($user->user_email)) {
            return new WP_Error('hw_email_missing', __('No email on this account.', 'default'));
        }
        if (hw_account_email_is_verified($user_id) && (string) get_user_meta($user_id, 'hw_email_verified', true) === '1') {
            return new WP_Error('hw_email_already', __('Email is already verified.', 'default'));
        }
        $token = wp_generate_password(32, false);
        update_user_meta($user_id, 'hw_email_verified', '0');
        update_user_meta($user_id, 'hw_email_verify_token', $token);
        update_user_meta($user_id, 'hw_email_verify_sent_at', time());
        $link = add_query_arg(
            [
                'hw_verify_email' => $token,
                'uid' => $user_id,
            ],
            home_url('/')
        );
        $subject = sprintf('[%s] Verify your email', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES));
        $body = "Verify your Hearthwrite email by visiting:\n\n{$link}\n\nThis link expires in 3 days.";
        $sent = wp_mail($user->user_email, $subject, $body);
        if (!$sent) {
            return new WP_Error('hw_email_send_failed', __('Could not send verification email.', 'default'));
        }
        if (function_exists('hw_account_audit_log')) {
            hw_account_audit_log($user_id, 'email_verify_sent', ['email' => $user->user_email]);
        }
        return true;
    }
}

add_action('user_register', static function ($user_id) {
    $user_id = absint($user_id);
    if ($user_id <= 0) {
        return;
    }
    update_user_meta($user_id, 'hw_email_verified', '0');
    if (!hw_account_outbound_mail_configured()) {
        update_user_meta($user_id, 'hw_email_verify_delivery', 'unconfigured');
        return;
    }
    $result = hw_account_email_send_verification($user_id);
    update_user_meta(
        $user_id,
        'hw_email_verify_delivery',
        is_wp_error($result) ? 'failed' : 'sent'
    );
}, 20);

add_action('template_redirect', static function () {
    $token = isset($_GET['hw_verify_email']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_verify_email'])) : '';
    $uid = isset($_GET['uid']) ? absint($_GET['uid']) : 0;
    if ($token === '' || $uid <= 0) {
        return;
    }
    $stored = (string) get_user_meta($uid, 'hw_email_verify_token', true);
    $sent_at = (int) get_user_meta($uid, 'hw_email_verify_sent_at', true);
    if ($stored === '' || !hash_equals($stored, $token)) {
        wp_die(esc_html__('This email verification link is invalid.', 'default'), 400);
    }
    if ($sent_at > 0 && (time() - $sent_at) > (3 * DAY_IN_SECONDS)) {
        wp_die(esc_html__('This verification link has expired. Request a new one from Settings.', 'default'), 400);
    }
    hw_account_email_mark_verified($uid);
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'email_verified', []);
    }
    wp_safe_redirect(add_query_arg('hw_email_verified', '1', home_url('/settings/#account')));
    exit;
}, 4);

/* -------------------------------------------------------------------------
 * Audit log
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_account_audit_table')) {
    function hw_account_audit_table() {
        global $wpdb;
        return $wpdb->prefix . 'hw_account_audit';
    }
}

if (!function_exists('hw_account_audit_install')) {
    function hw_account_audit_install() {
        if (get_option('hw_account_audit_db_v') === '1') {
            return;
        }
        global $wpdb;
        $t = hw_account_audit_table();
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$t} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            action_key varchar(64) NOT NULL DEFAULT '',
            meta_json longtext NULL,
            ip varchar(64) NOT NULL DEFAULT '',
            user_agent varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY action_key (action_key),
            KEY created_at (created_at)
        ) {$charset};");
        update_option('hw_account_audit_db_v', '1', false);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_account_audit_log')) {
    /**
     * @param array<string,mixed> $meta
     */
    function hw_account_audit_log($user_id, $action, array $meta = []) {
        global $wpdb;
        $user_id = absint($user_id);
        $action = sanitize_key((string) $action);
        if ($user_id <= 0 || $action === '') {
            return;
        }
        hw_account_audit_install();
        $ip = '';
        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR']));
        }
        $ua = '';
        if (!empty($_SERVER['HTTP_USER_AGENT'])) {
            $ua = substr(sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT'])), 0, 255);
        }
        $wpdb->insert(
            hw_account_audit_table(),
            [
                'user_id' => $user_id,
                'action_key' => $action,
                'meta_json' => wp_json_encode($meta),
                'ip' => $ip,
                'user_agent' => $ua,
                'created_at' => current_time('mysql'),
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s']
        );
    }
}

/* -------------------------------------------------------------------------
 * Sitewide account status / privacy / orphan display
 * (Settings hub UI + delete execution stay in HearthWriteSettings.php)
 * ---------------------------------------------------------------------- */

if (!function_exists('hw_account_status')) {
    /**
     * @return string active|paused|pending_delete
     */
    function hw_account_status($user_id = 0) {
        $user_id = absint($user_id) ?: get_current_user_id();
        if ($user_id <= 0) {
            return 'active';
        }
        $status = sanitize_key((string) get_user_meta($user_id, 'hw_account_status', true));
        if (!in_array($status, ['active', 'paused', 'pending_delete'], true)) {
            return 'active';
        }
        return $status;
    }
}

if (!function_exists('hw_account_is_paused')) {
    function hw_account_is_paused($user_id = 0) {
        return hw_account_status($user_id) === 'paused';
    }
}

if (!function_exists('hw_account_delete_cooloff_days')) {
    function hw_account_delete_cooloff_days() {
        return max(1, (int) apply_filters('hw_account_delete_cooloff_days', 14));
    }
}

if (!function_exists('hw_account_privacy_get')) {
    /**
     * @return array{visibility:string,hide_reading:bool,dm_policy:string}
     */
    function hw_account_privacy_get($user_id = 0) {
        $user_id = absint($user_id) ?: get_current_user_id();
        $vis = sanitize_key((string) get_user_meta($user_id, 'hw_privacy_profile_visibility', true));
        if (!in_array($vis, ['public', 'registered', 'private'], true)) {
            $vis = 'public';
        }
        $dm = function_exists('hw_account_dm_policy_get')
            ? hw_account_dm_policy_get($user_id)
            : 'friends';
        return [
            'visibility' => $vis,
            'hide_reading' => ((string) get_user_meta($user_id, 'hw_privacy_hide_reading', true) === '1'),
            'dm_policy' => $dm,
        ];
    }
}

if (!function_exists('hw_account_profile_visible_to_viewer')) {
    /**
     * Whether $viewer_id may view $profile_user_id's public profile shell.
     */
    function hw_account_profile_visible_to_viewer($profile_user_id, $viewer_id = 0) {
        $profile_user_id = absint($profile_user_id);
        $viewer_id = absint($viewer_id);
        if ($profile_user_id <= 0) {
            return false;
        }
        if ($viewer_id === $profile_user_id) {
            return true;
        }
        if (user_can($viewer_id, 'manage_options')) {
            return true;
        }
        $priv = hw_account_privacy_get($profile_user_id);
        if ($priv['visibility'] === 'private') {
            return false;
        }
        if ($priv['visibility'] === 'registered') {
            return $viewer_id > 0;
        }
        return true;
    }
}

if (!function_exists('hw_account_is_orphan_author')) {
    function hw_account_is_orphan_author($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        if ((string) get_user_meta($user_id, 'hw_is_orphan_author', true) === '1') {
            return true;
        }
        return $user_id === (int) get_option('hw_orphan_author_id', 0);
    }
}

add_filter('the_author', static function ($name) {
    $uid = (int) get_the_author_meta('ID');
    if ($uid > 0 && function_exists('hw_account_is_orphan_author') && hw_account_is_orphan_author($uid)) {
        return __('Former author', 'default');
    }
    return $name;
});

add_filter('author_link', static function ($link, $author_id) {
    if (function_exists('hw_account_is_orphan_author') && hw_account_is_orphan_author((int) $author_id)) {
        return home_url('/');
    }
    return $link;
}, 10, 2);

if (!function_exists('hw_account_schedule_cron')) {
    function hw_account_schedule_cron() {
        if (!wp_next_scheduled('hw_account_process_pending_deletes')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'hw_account_process_pending_deletes');
        }
    }
}
add_action('init', 'hw_account_schedule_cron', 20);

add_action('hw_account_process_pending_deletes', static function () {
    if (function_exists('kchw_hw_load_settings')) {
        kchw_hw_load_settings();
    }
    if (function_exists('hw_account_process_pending_deletes')) {
        hw_account_process_pending_deletes();
    }
});

/* Email change confirmation (?hw_confirm_email=) */
add_action('template_redirect', static function () {
    $token = isset($_GET['hw_confirm_email']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_confirm_email'])) : '';
    $uid = isset($_GET['uid']) ? absint($_GET['uid']) : 0;
    if ($token === '' || $uid <= 0) {
        return;
    }
    $stored = (string) get_user_meta($uid, 'hw_email_pending_token', true);
    $pending = sanitize_email((string) get_user_meta($uid, 'hw_email_pending', true));
    $at = (int) get_user_meta($uid, 'hw_email_pending_at', true);
    if ($stored === '' || !hash_equals($stored, $token) || $pending === '' || !is_email($pending)) {
        wp_die(esc_html__('This email confirmation link is invalid.', 'default'), 400);
    }
    if ($at > 0 && (time() - $at) > (3 * DAY_IN_SECONDS)) {
        wp_die(esc_html__('This email confirmation link has expired. Request a new one from Settings.', 'default'), 400);
    }
    if (email_exists($pending) && (int) email_exists($pending) !== $uid) {
        wp_die(esc_html__('That email is already in use.', 'default'), 400);
    }
    $result = wp_update_user([
        'ID' => $uid,
        'user_email' => $pending,
    ]);
    delete_user_meta($uid, 'hw_email_pending');
    delete_user_meta($uid, 'hw_email_pending_token');
    delete_user_meta($uid, 'hw_email_pending_at');
    if (is_wp_error($result)) {
        wp_die(esc_html($result->get_error_message()), 400);
    }
    if (function_exists('hw_account_email_mark_verified')) {
        hw_account_email_mark_verified($uid);
    }
    if (function_exists('hw_account_audit_log')) {
        hw_account_audit_log($uid, 'email_changed', ['email' => $pending]);
    }
    wp_safe_redirect(add_query_arg('hw_email_confirmed', '1', home_url('/settings/#account')));
    exit;
}, 5);
