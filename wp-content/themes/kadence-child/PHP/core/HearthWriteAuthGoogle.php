<?php
/**
 * Google / Gmail OAuth 2.0 sign-in & sign-up with post-OAuth username selection.
 *
 * Secrets live only in wp-config.php / env via hw_secret():
 *   HW_GOOGLE_CLIENT_ID
 *   HW_GOOGLE_CLIENT_SECRET
 *
 * Redirect URI to register in Google Cloud Console:
 *   {site_url}/wp-admin/admin-post.php?action=hw_google_callback
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_auth_google_client_id')) {
    function hw_auth_google_client_id(): string {
        if (function_exists('hw_secret')) {
            return trim((string) hw_secret('HW_GOOGLE_CLIENT_ID'));
        }
        return defined('HW_GOOGLE_CLIENT_ID') ? trim((string) HW_GOOGLE_CLIENT_ID) : '';
    }
}

if (!function_exists('hw_auth_google_client_secret')) {
    function hw_auth_google_client_secret(): string {
        if (function_exists('hw_secret')) {
            return trim((string) hw_secret('HW_GOOGLE_CLIENT_SECRET'));
        }
        return defined('HW_GOOGLE_CLIENT_SECRET') ? trim((string) HW_GOOGLE_CLIENT_SECRET) : '';
    }
}

if (!function_exists('hw_auth_google_configured')) {
    function hw_auth_google_configured(): bool {
        return hw_auth_google_client_id() !== '' && hw_auth_google_client_secret() !== '';
    }
}

if (!function_exists('hw_auth_google_redirect_uri')) {
    function hw_auth_google_redirect_uri(): string {
        return add_query_arg('action', 'hw_google_callback', admin_url('admin-post.php'));
    }
}

if (!function_exists('hw_auth_google_start_url')) {
    function hw_auth_google_start_url(string $intent = 'register', string $redirect_to = ''): string {
        $intent = ($intent === 'login') ? 'login' : 'register';
        $args = [
            'action' => 'hw_google_start',
            'intent' => $intent,
        ];
        if ($redirect_to !== '') {
            $valid = wp_validate_redirect($redirect_to, '');
            if ($valid !== '') {
                $args['redirect_to'] = $valid;
            }
        }
        return add_query_arg($args, admin_url('admin-post.php'));
    }
}

if (!function_exists('hw_auth_google_set_cookie')) {
    function hw_auth_google_set_cookie(string $name, string $value, int $ttl): void {
        if (headers_sent()) {
            return;
        }
        $expires = $ttl > 0 ? (time() + $ttl) : (time() - 3600);
        setcookie($name, $value, [
            'expires'  => $expires,
            'path'     => (defined('COOKIEPATH') && COOKIEPATH) ? COOKIEPATH : '/',
            'domain'   => defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

if (!function_exists('hw_auth_google_read_cookie')) {
    function hw_auth_google_read_cookie(string $name): string {
        if (!isset($_COOKIE[$name]) || is_array($_COOKIE[$name])) {
            return '';
        }
        return sanitize_text_field(wp_unslash((string) $_COOKIE[$name]));
    }
}

if (!function_exists('hw_auth_google_suggest_username')) {
    /**
     * Build a clean, available HearthWrite username suggestion from Google profile data.
     */
    function hw_auth_google_suggest_username(string $name, string $email): string {
        $base = trim($name);
        if ($base === '' && strpos($email, '@') !== false) {
            $base = substr($email, 0, (int) strpos($email, '@'));
        }
        $base = strtolower($base);
        $base = (string) preg_replace('/[^a-z0-9_-]+/', '-', $base);
        $base = trim($base, '-_');
        $base = sanitize_user($base, true);
        if (strlen($base) < 3) {
            $base = 'reader';
        }
        $base = substr($base, 0, 48);
        if (!username_exists($base)) {
            return $base;
        }
        for ($i = 2; $i <= 99; $i++) {
            $candidate = substr($base, 0, 44) . '-' . $i;
            if (!username_exists($candidate)) {
                return $candidate;
            }
        }
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = substr($base, 0, 40) . '-' . wp_rand(1000, 9999);
            if (!username_exists($candidate)) {
                return $candidate;
            }
        }
        return substr($base, 0, 36) . '-' . wp_rand(100000, 999999);
    }
}

if (!function_exists('hw_auth_google_pkce_challenge')) {
    /**
     * Compute RFC 7636 S256 PKCE code_challenge from a code_verifier.
     */
    function hw_auth_google_pkce_challenge(string $verifier): string {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}

if (!function_exists('hw_auth_google_validate_profile')) {
    /**
     * Validate a decoded Google OIDC userinfo payload.
     * Enforces strict boolean email_verified === true.
     *
     * @param array<string,mixed> $profile
     * @return array{sub:string,email:string,name:string}|null
     */
    function hw_auth_google_validate_profile(array $profile): ?array {
        $sub = sanitize_text_field((string) ($profile['sub'] ?? ''));
        $email = sanitize_email((string) ($profile['email'] ?? ''));
        $email_verified = ($profile['email_verified'] ?? false) === true;
        $name = sanitize_text_field((string) ($profile['name'] ?? ''));

        if ($sub === '' || !is_email($email) || !$email_verified) {
            return null;
        }
        return [
            'sub'   => $sub,
            'email' => $email,
            'name'  => $name,
        ];
    }
}

if (!function_exists('hw_auth_google_validate_username')) {
    /**
     * Validate a user-chosen username for Google OAuth signup completion.
     * Rejects silent sanitization drift, invalid/reserved/illegal logins, and taken names.
     *
     * @return array{ok:bool,username:string,reason:string}
     */
    function hw_auth_google_validate_username(string $raw): array {
        $raw = trim($raw);
        $clean = sanitize_user($raw, true);
        if ($raw === '' || $clean !== $raw || !validate_username($clean)) {
            return ['ok' => false, 'username' => '', 'reason' => 'invalid'];
        }
        $len = function_exists('mb_strlen') ? mb_strlen($clean) : strlen($clean);
        if (strlen($clean) < 3 || $len > 60) {
            return ['ok' => false, 'username' => '', 'reason' => 'length'];
        }
        $reserved = ['admin', 'administrator', 'root', 'support', 'staff', 'hearthwrite', 'moderator', 'system', 'null', 'undefined'];
        $illegal = (array) apply_filters('illegal_user_logins', []);
        $blocked = array_map('strtolower', array_merge($reserved, array_map('strval', $illegal)));
        if (in_array(strtolower($clean), $blocked, true)) {
            return ['ok' => false, 'username' => '', 'reason' => 'reserved'];
        }
        if (username_exists($clean)) {
            return ['ok' => false, 'username' => '', 'reason' => 'taken'];
        }
        return ['ok' => true, 'username' => $clean, 'reason' => ''];
    }
}

if (!function_exists('hw_auth_google_can_autolink_user')) {
    /**
     * Decide whether an existing WordPress account matching a verified Google email
     * may be safely auto-linked to a Google sub.
     *
     * @return array{ok:bool,reason:string,rotate_password:bool}
     */
    function hw_auth_google_can_autolink_user(WP_User $user, string $sub): array {
        $uid = (int) $user->ID;
        if ($uid <= 0 || $sub === '') {
            return ['ok' => false, 'reason' => 'invalid', 'rotate_password' => false];
        }
        if (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only($uid)) {
            return ['ok' => false, 'reason' => 'attribution_only', 'rotate_password' => false];
        }
        if (user_can($user, 'manage_options')) {
            return ['ok' => false, 'reason' => 'privileged', 'rotate_password' => false];
        }
        $existing_sub = (string) get_user_meta($uid, 'hw_google_sub', true);
        if ($existing_sub !== '' && !hash_equals($existing_sub, $sub)) {
            return ['ok' => false, 'reason' => 'sub_mismatch', 'rotate_password' => false];
        }
        $local_verified = (string) get_user_meta($uid, 'hw_email_verified', true) === '1';
        return [
            'ok'              => true,
            'reason'          => '',
            'rotate_password' => !$local_verified,
        ];
    }
}

if (!function_exists('hw_auth_google_pending_get')) {
    /**
     * Read the active pending Google signup payload (before username is chosen).
     *
     * @return array{sub:string,email:string,name:string,suggested_username:string,redirect_to:string}|null
     */
    function hw_auth_google_pending_get(): ?array {
        $token = hw_auth_google_read_cookie('hw_gpending');
        if ($token === '' || !preg_match('/^[a-f0-9]{32,64}$/', $token)) {
            return null;
        }
        $data = get_transient('hw_gpending_' . hash('sha256', $token));
        if (!is_array($data) || empty($data['sub']) || empty($data['email'])) {
            return null;
        }
        return [
            'sub'                => (string) $data['sub'],
            'email'              => (string) $data['email'],
            'name'               => (string) ($data['name'] ?? ''),
            'suggested_username' => (string) ($data['suggested_username'] ?? ''),
            'redirect_to'        => (string) ($data['redirect_to'] ?? ''),
        ];
    }
}

if (!function_exists('hw_auth_google_pending_clear')) {
    function hw_auth_google_pending_clear(): void {
        $token = hw_auth_google_read_cookie('hw_gpending');
        if ($token !== '' && preg_match('/^[a-f0-9]{32,64}$/', $token)) {
            delete_transient('hw_gpending_' . hash('sha256', $token));
        }
        hw_auth_google_set_cookie('hw_gpending', '', 0);
    }
}

if (!function_exists('hw_auth_google_find_user_by_sub')) {
    function hw_auth_google_find_user_by_sub(string $sub): ?WP_User {
        if ($sub === '') {
            return null;
        }
        $users = get_users([
            'meta_key'   => 'hw_google_sub',
            'meta_value' => $sub,
            'number'     => 1,
        ]);
        if (!empty($users) && $users[0] instanceof WP_User) {
            return $users[0];
        }
        return null;
    }
}

if (!function_exists('hw_auth_google_sign_in_user')) {
    function hw_auth_google_sign_in_user(WP_User $user, string $redirect_to = '', bool $welcome = false, string $intent = 'login'): void {
        $uid = (int) $user->ID;
        if ($uid <= 0 || (function_exists('hw_account_is_attribution_only') && hw_account_is_attribution_only($uid))) {
            hw_auth_google_fail_redirect($intent, 'google_failed');
        }
        $auth_check = apply_filters('authenticate', $user, (string) $user->user_login, '');
        if (is_wp_error($auth_check)) {
            hw_auth_google_fail_redirect($intent, 'google_failed');
        }
        wp_set_current_user($uid);
        wp_set_auth_cookie($uid, true, is_ssl());
        do_action('wp_login', $user->user_login, $user);

        $dest = function_exists('hw_auth_login_destination')
            ? hw_auth_login_destination($user, $redirect_to)
            : home_url('/');
        if ($welcome) {
            $dest = add_query_arg('hw_welcome', '1', $dest);
        }
        wp_safe_redirect($dest);
        exit;
    }
}

if (!function_exists('hw_auth_google_fail_redirect')) {
    function hw_auth_google_fail_redirect(string $intent, string $code): void {
        $base = ($intent === 'login' && function_exists('hw_auth_login_url'))
            ? hw_auth_login_url()
            : (function_exists('hw_auth_register_url') ? hw_auth_register_url() : home_url('/register/'));
        $param = ($intent === 'login') ? 'login' : 'error';
        wp_safe_redirect(add_query_arg($param, sanitize_key($code), $base));
        exit;
    }
}

if (!function_exists('hw_auth_handle_google_start')) {
    function hw_auth_handle_google_start(): void {
        if (is_user_logged_in()) {
            wp_safe_redirect(home_url('/'));
            exit;
        }
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('auth_google_callback', 20, 900)) {
            hw_auth_google_fail_redirect('login', 'limited');
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth initiation GET.
        $intent = isset($_GET['intent']) ? sanitize_key(wp_unslash((string) $_GET['intent'])) : 'register';
        $intent = ($intent === 'login') ? 'login' : 'register';

        if (!hw_auth_google_configured()) {
            hw_auth_google_fail_redirect($intent, 'google_unavailable');
        }
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('auth_google', 15, 900)) {
            hw_auth_google_fail_redirect($intent, $intent === 'login' ? 'limited' : 'rate_limited');
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public redirect target validated below.
        $raw_redirect = isset($_GET['redirect_to']) ? esc_url_raw(wp_unslash((string) $_GET['redirect_to'])) : '';
        $redirect_to = function_exists('hw_auth_requested_redirect')
            ? hw_auth_requested_redirect('post', $intent === 'login', $raw_redirect)
            : '';

        try {
            $state = bin2hex(random_bytes(24));
            $code_verifier = bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            $state = hash('sha256', wp_generate_password(48, true, true) . microtime(true));
            $code_verifier = hash('sha256', wp_generate_password(64, true, true) . microtime(true));
        }

        set_transient('hw_gstate_' . hash('sha256', $state), [
            'intent'        => $intent,
            'redirect_to'   => $redirect_to,
            'code_verifier' => $code_verifier,
        ], 10 * MINUTE_IN_SECONDS);
        hw_auth_google_set_cookie('hw_gstate', $state, 10 * MINUTE_IN_SECONDS);

        $auth_url = add_query_arg([
            'client_id'             => hw_auth_google_client_id(),
            'redirect_uri'          => hw_auth_google_redirect_uri(),
            'response_type'         => 'code',
            'scope'                 => 'openid email profile',
            'state'                 => $state,
            'code_challenge'        => hw_auth_google_pkce_challenge($code_verifier),
            'code_challenge_method' => 'S256',
            'prompt'                => 'select_account',
        ], 'https://accounts.google.com/o/oauth2/v2/auth');

        // External OAuth provider redirect (cannot use wp_safe_redirect).
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
        wp_redirect($auth_url);
        exit;
    }
}
add_action('admin_post_nopriv_hw_google_start', 'hw_auth_handle_google_start');
add_action('admin_post_hw_google_start', 'hw_auth_handle_google_start');

if (!function_exists('hw_auth_handle_google_callback')) {
    function hw_auth_handle_google_callback(): void {
        if (is_user_logged_in()) {
            wp_safe_redirect(home_url('/'));
            exit;
        }
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('auth_google_callback', 20, 900)) {
            hw_auth_google_fail_redirect('login', 'limited');
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth callback verified via signed state + cookie.
        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash((string) $_GET['state'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth callback code.
        $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash((string) $_GET['code'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth provider error flag.
        $oauth_err = isset($_GET['error']) ? sanitize_key(wp_unslash((string) $_GET['error'])) : '';

        $cookie_state = hw_auth_google_read_cookie('hw_gstate');
        hw_auth_google_set_cookie('hw_gstate', '', 0);

        $state_key = $state !== '' ? ('hw_gstate_' . hash('sha256', $state)) : '';
        $state_data = $state_key !== '' ? get_transient($state_key) : false;
        if ($state_key !== '') {
            delete_transient($state_key);
        }

        $intent = (is_array($state_data) && ($state_data['intent'] ?? '') === 'login') ? 'login' : 'register';
        $redirect_to = is_array($state_data) ? (string) ($state_data['redirect_to'] ?? '') : '';

        if ($oauth_err !== '') {
            hw_auth_google_fail_redirect($intent, 'google_cancelled');
        }
        if (!hw_auth_google_configured() || $state === '' || $cookie_state === '' || !hash_equals($cookie_state, $state) || !is_array($state_data) || $code === '') {
            hw_auth_google_fail_redirect($intent, 'google_failed');
        }

        $code_verifier = is_array($state_data) ? (string) ($state_data['code_verifier'] ?? '') : '';
        $token_body_args = [
            'code'          => $code,
            'client_id'     => hw_auth_google_client_id(),
            'client_secret' => hw_auth_google_client_secret(),
            'redirect_uri'  => hw_auth_google_redirect_uri(),
            'grant_type'    => 'authorization_code',
        ];
        if ($code_verifier !== '') {
            $token_body_args['code_verifier'] = $code_verifier;
        }
        $token_res = wp_remote_post('https://oauth2.googleapis.com/token', [
            'timeout' => 15,
            'body'    => $token_body_args,
        ]);
        if (is_wp_error($token_res) || wp_remote_retrieve_response_code($token_res) !== 200) {
            hw_auth_google_fail_redirect($intent, 'google_failed');
        }
        $token_body = json_decode((string) wp_remote_retrieve_body($token_res), true);
        $access_token = is_array($token_body) ? (string) ($token_body['access_token'] ?? '') : '';
        if ($access_token === '') {
            hw_auth_google_fail_redirect($intent, 'google_failed');
        }

        $info_res = wp_remote_get('https://openidconnect.googleapis.com/v1/userinfo', [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
            ],
        ]);
        if (is_wp_error($info_res) || wp_remote_retrieve_response_code($info_res) !== 200) {
            hw_auth_google_fail_redirect($intent, 'google_failed');
        }
        $profile = json_decode((string) wp_remote_retrieve_body($info_res), true);
        if (!is_array($profile)) {
            hw_auth_google_fail_redirect($intent, 'google_failed');
        }

        $validated = hw_auth_google_validate_profile($profile);
        if (!$validated) {
            hw_auth_google_fail_redirect($intent, 'google_unverified');
        }
        $sub = $validated['sub'];
        $email = $validated['email'];
        $name = $validated['name'];

        // 1. Existing user already linked by Google sub.
        $existing = hw_auth_google_find_user_by_sub($sub);
        if ($existing instanceof WP_User) {
            hw_auth_google_sign_in_user($existing, $redirect_to, false, $intent);
        }

        // 2. Existing user with matching verified email — link Google sub only if safe.
        $by_email = get_user_by('email', $email);
        if ($by_email instanceof WP_User) {
            $link_check = hw_auth_google_can_autolink_user($by_email, $sub);
            if (empty($link_check['ok'])) {
                hw_auth_google_fail_redirect($intent, 'google_failed');
            }
            $by_uid = (int) $by_email->ID;
            if (!empty($link_check['rotate_password'])) {
                // Prevent pre-account takeover: invalidate any unverified attacker-set password & sessions.
                wp_set_password(wp_generate_password(32, true, true), $by_uid);
                if (class_exists('WP_Session_Tokens')) {
                    WP_Session_Tokens::get_instance($by_uid)->destroy_all();
                }
            }
            update_user_meta($by_uid, 'hw_google_sub', $sub);
            if (function_exists('hw_account_email_mark_verified')) {
                hw_account_email_mark_verified($by_uid);
            }
            hw_auth_google_sign_in_user($by_email, $redirect_to, false, $intent);
        }

        // 3. New account — require open registration, then send to Choose Username step.
        if (!get_option('users_can_register')) {
            hw_auth_google_fail_redirect($intent, 'failed');
        }

        try {
            $pending_token = bin2hex(random_bytes(24));
        } catch (Throwable $e) {
            $pending_token = hash('sha256', wp_generate_password(48, true, true) . microtime(true));
        }

        set_transient('hw_gpending_' . hash('sha256', $pending_token), [
            'sub'                => $sub,
            'email'              => $email,
            'name'               => $name,
            'suggested_username' => hw_auth_google_suggest_username($name, $email),
            'redirect_to'        => $redirect_to,
        ], 15 * MINUTE_IN_SECONDS);
        hw_auth_google_set_cookie('hw_gpending', $pending_token, 15 * MINUTE_IN_SECONDS);

        $register_url = function_exists('hw_auth_register_url') ? hw_auth_register_url() : home_url('/register/');
        wp_safe_redirect(add_query_arg('step', 'choose_username', $register_url));
        exit;
    }
}
add_action('admin_post_nopriv_hw_google_callback', 'hw_auth_handle_google_callback');
add_action('admin_post_hw_google_callback', 'hw_auth_handle_google_callback');

if (!function_exists('hw_auth_handle_google_cancel')) {
    function hw_auth_handle_google_cancel(): void {
        $register_url = function_exists('hw_auth_register_url') ? hw_auth_register_url() : home_url('/register/');
        $nonce = isset($_GET['hw_google_cancel_nonce'])
            ? sanitize_text_field(wp_unslash((string) $_GET['hw_google_cancel_nonce']))
            : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, 'hw_google_cancel')) {
            wp_safe_redirect($register_url);
            exit;
        }
        hw_auth_google_pending_clear();
        wp_safe_redirect($register_url);
        exit;
    }
}
add_action('admin_post_nopriv_hw_google_cancel', 'hw_auth_handle_google_cancel');
add_action('admin_post_hw_google_cancel', 'hw_auth_handle_google_cancel');

if (!function_exists('hw_auth_handle_google_complete')) {
    function hw_auth_handle_google_complete(): void {
        if (is_user_logged_in() || !get_option('users_can_register')) {
            wp_safe_redirect(home_url('/'));
            exit;
        }
        $register_url = function_exists('hw_auth_register_url') ? hw_auth_register_url() : home_url('/register/');
        $fail_step = static function (string $code) use ($register_url): void {
            wp_safe_redirect(add_query_arg(['step' => 'choose_username', 'error' => sanitize_key($code)], $register_url));
            exit;
        };

        if (!isset($_POST['hw_google_complete_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['hw_google_complete_nonce'])), 'hw_google_complete')) {
            $fail_step('failed');
        }
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('register', 5, 900)) {
            $fail_step('rate_limited');
        }

        $pending = hw_auth_google_pending_get();
        if (!$pending) {
            hw_auth_google_pending_clear();
            wp_safe_redirect(add_query_arg('error', 'google_expired', $register_url));
            exit;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strictly validated for zero-drift equality against sanitize_user(..., true) in hw_auth_google_validate_username().
        $raw_username = isset($_POST['user_login']) ? (string) wp_unslash($_POST['user_login']) : '';
        $uname_check = hw_auth_google_validate_username($raw_username);
        if (empty($uname_check['ok'])) {
            $fail_step('username');
        }
        $username = $uname_check['username'];

        // Atomic lock prevents concurrent POSTs with the same pending token from creating duplicate users.
        $pending_token = hw_auth_google_read_cookie('hw_gpending');
        $lock_key = 'hw_gpending_lock_' . substr(hash('sha256', $pending_token), 0, 24);
        if (!add_option($lock_key, time(), '', false)) {
            $fail_step('failed');
        }

        try {
            // Guard against race conditions if email/sub was registered while choosing username.
            if (email_exists($pending['email']) || hw_auth_google_find_user_by_sub($pending['sub']) instanceof WP_User) {
                hw_auth_google_pending_clear();
                $login_url = function_exists('hw_auth_login_url') ? hw_auth_login_url() : home_url('/login/');
                wp_safe_redirect(add_query_arg('login', 'failed', $login_url));
                exit;
            }

            $random_pass = wp_generate_password(32, true, true);
            $user_id = wp_insert_user([
                'user_login'   => $username,
                'user_email'   => $pending['email'],
                'user_pass'    => $random_pass,
                'role'         => 'subscriber',
                'display_name' => $username,
                'nickname'     => $username,
            ]);

            if (is_wp_error($user_id) || !$user_id) {
                $fail_step('failed');
            }

            $uid = (int) $user_id;
            update_user_meta($uid, 'show_admin_bar_front', 'false');
            update_user_meta($uid, 'hw_google_sub', $pending['sub']);
            update_user_meta($uid, 'hw_auth_provider', 'google');
            if (function_exists('hw_account_email_mark_verified')) {
                hw_account_email_mark_verified($uid);
            }
            delete_user_meta($uid, 'hw_email_verify_delivery');

            hw_auth_google_pending_clear();

            $user = get_userdata($uid);
            if ($user instanceof WP_User) {
                hw_auth_google_sign_in_user($user, $pending['redirect_to'], true, 'register');
            }

            wp_safe_redirect(home_url('/'));
            exit;
        } finally {
            delete_option($lock_key);
        }
    }
}
add_action('admin_post_nopriv_hw_google_complete', 'hw_auth_handle_google_complete');
add_action('admin_post_hw_google_complete', 'hw_auth_handle_google_complete');

if (!function_exists('hw_auth_google_button_markup')) {
    /**
     * Render the "Continue with Google" button + divider when Google OAuth is configured.
     */
    function hw_auth_google_button_markup(string $intent = 'register', string $redirect_to = ''): string {
        if (!hw_auth_google_configured()) {
            return '';
        }
        $url = hw_auth_google_start_url($intent, $redirect_to);
        $label = ($intent === 'login')
            ? __('Continue with Google', 'default')
            : __('Continue with Google', 'default');
        $divider = ($intent === 'login')
            ? __('or log in with email', 'default')
            : __('or sign up with email', 'default');

        ob_start();
        ?>
        <div class="hw-auth__oauth">
            <a class="hw-auth__google" href="<?php echo esc_url($url); ?>">
                <svg class="hw-auth__google-icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                    <path fill="currentColor" d="M21.805 10.023h-9.765v3.954h5.617c-.242 1.281-.969 2.367-2.062 3.094v2.566h3.336c1.953-1.797 3.078-4.445 3.078-7.59 0-.695-.063-1.367-.204-2.024z" opacity=".9"/>
                    <path fill="currentColor" d="M12.04 22c2.797 0 5.14-.926 6.855-2.512l-3.336-2.566c-.926.621-2.109.992-3.519.992-2.707 0-5-1.828-5.82-4.285H2.773v2.648C4.48 19.672 7.988 22 12.04 22z" opacity=".78"/>
                    <path fill="currentColor" d="M6.22 13.629A5.95 5.95 0 0 1 5.9 12c0-.566.109-1.117.32-1.629V7.723H2.773A9.963 9.963 0 0 0 2.04 12c0 1.609.387 3.129 1.07 4.477l3.11-2.848z" opacity=".64"/>
                    <path fill="currentColor" d="M12.04 6.086c1.523 0 2.891.523 3.969 1.551l2.977-2.977C17.176 2.977 14.832 2 12.04 2 7.988 2 4.48 4.328 2.773 7.723l3.447 2.648c.82-2.457 3.113-4.285 5.82-4.285z"/>
                </svg>
                <span><?php echo esc_html($label); ?></span>
            </a>
            <div class="hw-auth__divider" aria-hidden="true">
                <span><?php echo esc_html($divider); ?></span>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
