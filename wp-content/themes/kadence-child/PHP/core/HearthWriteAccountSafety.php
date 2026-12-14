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
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via stored cryptographic email token with hash_equals().
    $token = isset($_GET['hw_verify_email']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_verify_email'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via stored cryptographic email token with hash_equals().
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
        if (sanitize_key((string) get_user_meta($user_id, 'hw_author_kind', true)) === 'orphan') {
            return true;
        }
        return $user_id === (int) get_option('hw_orphan_author_id', 0);
    }
}

/* -------------------------------------------------------------------------
 * Imported / attribution-only authors
 *
 * Public-domain classics are credited to WP users created by
 * tools/hw-import-public-domain.php (`<slug>@publicdomain.local`). They keep
 * post_author, story bylines, display_name, and header author search, but
 * they are not members: hidden from the WP Users default view, social graph,
 * community member lists, and digests, and they can never sign in or reset a
 * password. The deleted-account "Former author" orphan is attribution-only too.
 *
 * Markers (any one is enough):
 *   - user meta hw_author_kind = imported (+ optional hw_imported_source)
 *   - role hw_imported_author (no capabilities)
 *   - email on the imported-author domain (pre-backfill fallback)
 * Backfill: tools/hw-backfill-imported-authors.php
 * ---------------------------------------------------------------------- */

if (!defined('HW_IMPORTED_AUTHOR_ROLE')) {
    define('HW_IMPORTED_AUTHOR_ROLE', 'hw_imported_author');
}

if (!function_exists('hw_account_imported_author_email_domain')) {
    /**
     * Email domain used for generated attribution accounts.
     */
    function hw_account_imported_author_email_domain(): string {
        $domain = (string) apply_filters('hw_account_imported_author_email_domain', 'publicdomain.local');
        return strtolower(ltrim(trim($domain), '@'));
    }
}

if (!function_exists('hw_account_email_is_imported_author_domain')) {
    /**
     * @param string $email
     */
    function hw_account_email_is_imported_author_domain(string $email): bool {
        $email = strtolower(trim(sanitize_email($email)));
        $domain = hw_account_imported_author_email_domain();
        if ($email === '' || $domain === '') {
            return false;
        }
        $suffix = '@' . $domain;
        return substr($email, -strlen($suffix)) === $suffix;
    }
}

if (!function_exists('hw_account_register_imported_author_role')) {
    /**
     * Register the capability-less attribution role (idempotent; roles persist
     * in the DB so this only writes once).
     *
     * @return void
     */
    function hw_account_register_imported_author_role(): void {
        if (!function_exists('get_role') || get_role(HW_IMPORTED_AUTHOR_ROLE)) {
            return;
        }
        add_role(
            HW_IMPORTED_AUTHOR_ROLE,
            __('Imported author (attribution only)', 'default'),
            []
        );
    }
}
add_action('init', 'hw_account_register_imported_author_role', 5);

if (!function_exists('hw_account_author_kind')) {
    /**
     * @param int $user_id
     * @return string imported|orphan|'' (member)
     */
    function hw_account_author_kind(int|string $user_id): string {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return '';
        }
        return sanitize_key((string) get_user_meta($user_id, 'hw_author_kind', true));
    }
}

if (!function_exists('hw_account_is_imported_author')) {
    /**
     * True for imported / classic attribution accounts (not real members).
     * Administrators are never treated as imported (lockout safety).
     *
     * @param int $user_id
     */
    function hw_account_is_imported_author(int|string $user_id): bool {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        $user = get_userdata($user_id);
        if (!$user) {
            return false;
        }
        if (user_can($user, 'manage_options')) {
            return false;
        }
        if (hw_account_author_kind($user_id) === 'imported') {
            return true;
        }
        if (in_array(HW_IMPORTED_AUTHOR_ROLE, (array) $user->roles, true)) {
            return true;
        }
        return hw_account_email_is_imported_author_domain($user->user_email);
    }
}

if (!function_exists('hw_account_is_attribution_only')) {
    /**
     * Imported author OR deleted-account orphan: a byline holder, not a member.
     *
     * @param int $user_id
     */
    function hw_account_is_attribution_only(int|string $user_id): bool {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return false;
        }
        if (hw_account_is_imported_author($user_id)) {
            return true;
        }
        return function_exists('hw_account_is_orphan_author') && hw_account_is_orphan_author($user_id);
    }
}

if (!function_exists('hw_account_attribution_cache_flush')) {
    /**
     * @return void
     */
    function hw_account_attribution_cache_flush(): void {
        wp_cache_delete('attribution_only_ids', 'hw_account');
    }
}

if (!function_exists('hw_account_mark_imported_author')) {
    /**
     * Mark a user as an imported attribution account (meta + capability-less
     * role). Never touches password, display name, email, or post_author.
     * Refuses privileged users.
     *
     * @return bool True when the user is (now) marked.
     */
    function hw_account_mark_imported_author(int|string $user_id, string $source = '',
        bool $set_role = true): bool {
        $user_id = absint($user_id);
        $user = $user_id > 0 ? get_userdata($user_id) : false;
        if (!$user) {
            return false;
        }
        if (user_can($user, 'manage_options') || user_can($user, 'edit_others_posts')) {
            return false;
        }
        update_user_meta($user_id, 'hw_author_kind', 'imported');
        $source = sanitize_text_field((string) $source);
        if ($source !== '') {
            update_user_meta($user_id, 'hw_imported_source', $source);
        }
        if ($set_role) {
            hw_account_register_imported_author_role();
            $roles = array_values((array) $user->roles);
            if ($roles !== [HW_IMPORTED_AUTHOR_ROLE]) {
                $user->set_role(HW_IMPORTED_AUTHOR_ROLE);
            }
        }
        update_user_meta($user_id, 'show_admin_bar_front', 'false');
        hw_account_attribution_cache_flush();
        return true;
    }
}

if (!function_exists('hw_account_attribution_only_user_ids')) {
    /**
     * IDs of every attribution-only account (imported + orphan). Small set;
     * cached for five minutes.
     *
     * @return int[]
     */
    function hw_account_attribution_only_user_ids(): array {
        $cached = wp_cache_get('attribution_only_ids', 'hw_account');
        if (is_array($cached)) {
            return $cached;
        }
        global $wpdb;
        $cap_key = $wpdb->get_blog_prefix() . 'capabilities';
        $domain = hw_account_imported_author_email_domain();
        $email_like = $domain !== '' ? '%@' . $wpdb->esc_like($domain) : '';
        $meta_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT user_id FROM {$wpdb->usermeta}
             WHERE (meta_key = 'hw_author_kind' AND meta_value IN ('imported', 'orphan'))
                OR (meta_key = 'hw_is_orphan_author' AND meta_value = '1')
                OR (meta_key = %s AND meta_value LIKE %s)",
            $cap_key,
            '%' . $wpdb->esc_like('"' . HW_IMPORTED_AUTHOR_ROLE . '"') . '%'
        ));
        $email_ids = $email_like !== ''
            ? $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->users} WHERE user_email LIKE %s", $email_like))
            : [];
        $ids = array_merge((array) $meta_ids, (array) $email_ids);
        $orphan = (int) get_option('hw_orphan_author_id', 0);
        if ($orphan > 0) {
            $ids[] = $orphan;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        // Lockout safety: never hide administrators.
        $ids = array_values(array_filter($ids, static function ($id) {
            return !user_can((int) $id, 'manage_options');
        }));
        $ids = array_values(array_map('intval', (array) apply_filters('hw_account_attribution_only_user_ids', $ids)));
        wp_cache_set('attribution_only_ids', $ids, 'hw_account', 5 * MINUTE_IN_SECONDS);
        return $ids;
    }
}

if (!function_exists('hw_account_member_user_query_args')) {
    /**
     * Add attribution-only exclusions to get_users() / WP_User_Query args so
     * member lists, digests, and blasts only reach real members.
     *
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    function hw_account_member_user_query_args(array $args = []): array {
        $hide = hw_account_attribution_only_user_ids();
        if (!$hide) {
            return $args;
        }
        if (!empty($args['include'])) {
            $include = array_values(array_diff(array_map('intval', (array) $args['include']), $hide));
            // Empty include = "no restriction" in WP_User_Query; force no match.
            $args['include'] = $include ?: [0];
            return $args;
        }
        $exclude = isset($args['exclude']) ? array_map('intval', (array) $args['exclude']) : [];
        $args['exclude'] = array_values(array_unique(array_merge($exclude, $hide)));
        return $args;
    }
}

/* --- WP Admin Users list: hide attribution-only by default ------------- */

if (!function_exists('hw_account_users_list_mode')) {
    /**
     * @return string ''|all|only
     */
    function hw_account_users_list_mode(): string {
        if (!isset($_GET['hw_show_imported'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return '';
        }
        $raw = sanitize_key(wp_unslash((string) $_GET['hw_show_imported'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ($raw === 'only') {
            return 'only';
        }
        return $raw === '' || $raw === '0' ? '' : 'all';
    }
}

add_filter('users_list_table_query_args', static function ($args) {
    if (!is_array($args)) {
        return $args;
    }
    $mode = hw_account_users_list_mode();
    if ($mode === 'all') {
        return $args;
    }
    if ($mode === 'only') {
        $ids = hw_account_attribution_only_user_ids();
        $args['include'] = $ids ?: [0];
        return $args;
    }
    if (!empty($args['role']) && $args['role'] === HW_IMPORTED_AUTHOR_ROLE) {
        return $args;
    }
    return hw_account_member_user_query_args($args);
});

add_filter('views_users', static function ($views) {
    if (!is_array($views)) {
        return $views;
    }
    $count = count(hw_account_attribution_only_user_ids());
    $mode = hw_account_users_list_mode();
    $current = $mode === 'only' ? ' class="current" aria-current="page"' : '';
    $views['hw_attribution_only'] = sprintf(
        '<a href="%s"%s>%s <span class="count">(%d)</span></a>',
        esc_url(add_query_arg('hw_show_imported', 'only', admin_url('users.php'))),
        $current,
        esc_html__('Imported authors', 'default'),
        $count
    );
    if ($mode === 'only' && isset($views['all'])) {
        $views['all'] = str_replace([' class="current"', ' aria-current="page"'], '', (string) $views['all']);
    }
    return $views;
});

/* --- Sign-in / password reset: attribution accounts never authenticate - */

add_filter('authenticate', static function ($user) {
    if ($user instanceof WP_User && hw_account_is_attribution_only((int) $user->ID)) {
        return new WP_Error(
            'hw_attribution_only',
            __('<strong>Error:</strong> This account cannot sign in.', 'default')
        );
    }
    return $user;
}, 99);

add_filter('allow_password_reset', static function ($allow, $user_id) {
    if (hw_account_is_attribution_only((int) $user_id)) {
        return false;
    }
    return $allow;
}, 10, 2);

add_filter('wp_is_application_passwords_available_for_user', static function ($available, $user) {
    if ($user instanceof WP_User && hw_account_is_attribution_only((int) $user->ID)) {
        return false;
    }
    return $available;
}, 10, 2);

// Drop any lingering session (e.g. cookie minted before marking).
add_action('init', static function () {
    $uid = get_current_user_id();
    if ($uid <= 0 || !hw_account_is_attribution_only($uid)) {
        return;
    }
    if (class_exists('WP_Session_Tokens')) {
        WP_Session_Tokens::get_instance($uid)->destroy_all();
    }
    wp_clear_auth_cookie();
    wp_set_current_user(0);
}, 1);

// Never try to email generated attribution addresses.
add_filter('pre_wp_mail', static function ($short, $atts) {
    if ($short !== null || !is_array($atts)) {
        return $short;
    }
    $to = $atts['to'] ?? [];
    if (is_string($to)) {
        $to = explode(',', $to);
    }
    $to = array_filter(array_map('trim', (array) $to));
    if (!$to) {
        return $short;
    }
    foreach ($to as $addr) {
        if (preg_match('/<([^>]+)>/', (string) $addr, $m)) {
            $addr = $m[1];
        }
        $addr = strtolower(trim((string) $addr));
        $is_attr = hw_account_email_is_imported_author_domain($addr)
            || substr($addr, -strlen('@hearthwrite.invalid')) === '@hearthwrite.invalid';
        if (!$is_attr) {
            return $short;
        }
    }
    return false;
}, 10, 2);

add_filter('the_author', static function ($name) {
    $uid = (int) get_the_author_meta('ID');
    if ($uid > 0 && function_exists('hw_account_is_orphan_author') && hw_account_is_orphan_author($uid)) {
        return __('Former author', 'default');
    }
    return $name;
});

/* --- Author URLs: HearthWrite profile, not the WP author archive -------- */

if (!function_exists('hw_account_author_front_url')) {
    /**
     * Public URL for a user. Real members use the HearthWrite profile
     * (`/profile/?user=ID` via hw_profile_url_for_user). Attribution-only
     * accounts — imported classics (`hw_author_kind=imported`) and the
     * deleted-account orphan ("Former author") — stay on the home URL.
     *
     * @param int    $author_id
     * @param string $fallback  Used only when the profile helper is unavailable.
     * @return string
     */
    function hw_account_author_front_url($author_id, $fallback = ''): string {
        $author_id = absint($author_id);
        if ($author_id <= 0 || hw_account_is_attribution_only($author_id)) {
            return home_url('/');
        }
        if (function_exists('hw_profile_url_for_user')) {
            return (string) hw_profile_url_for_user($author_id);
        }
        return $fallback !== '' ? (string) $fallback : home_url('/');
    }
}

add_filter('author_link', static function ($link, $author_id) {
    return hw_account_author_front_url((int) $author_id, (string) $link);
}, 10, 2);

add_filter('user_row_actions', static function ($actions, $user_object) {
    if (!is_array($actions) || !($user_object instanceof WP_User)) {
        return $actions;
    }
    $url = hw_account_author_front_url((int) $user_object->ID);
    $actions['view'] = sprintf(
        '<a href="%s" aria-label="%s">%s</a>',
        esc_url($url),
        esc_attr(sprintf(
            /* translators: %s: User display name. */
            __('View profile: %s', 'default'),
            $user_object->display_name
        )),
        esc_html__('View', 'default')
    );
    return $actions;
}, 10, 2);

if (!function_exists('hw_account_redirect_author_archive')) {
    /**
     * Pretty author archives (`/author/<slug>/`) are unused. 301 them to the
     * HearthWrite profile, or home when the user is missing or attribution-only.
     *
     * `?author=N` probes are already 301'd home by hw_security_block_author_enum()
     * on template_redirect priority 0, before this runs.
     *
     * @return void
     */
    function hw_account_redirect_author_archive(): void {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return;
        }
        if (!is_author()) {
            return;
        }
        $author_id = (int) get_queried_object_id();
        if ($author_id <= 0) {
            $author_id = absint(get_query_var('author'));
        }
        if ($author_id <= 0) {
            $slug = sanitize_title((string) get_query_var('author_name'));
            if ($slug !== '') {
                $user = get_user_by('slug', $slug);
                if ($user instanceof WP_User) {
                    $author_id = (int) $user->ID;
                }
            }
        }
        $target = $author_id > 0
            ? hw_account_author_front_url($author_id)
            : home_url('/');
        wp_safe_redirect($target, 301);
        exit;
    }
}
add_action('template_redirect', 'hw_account_redirect_author_archive', 1);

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
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via stored cryptographic email token with hash_equals().
    $token = isset($_GET['hw_confirm_email']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_confirm_email'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified via stored cryptographic email token with hash_equals().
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
