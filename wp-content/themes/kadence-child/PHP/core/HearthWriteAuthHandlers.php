<?php
/**
 * Split module from HearthWriteAuth.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_auth_handle_login')) {
    function hw_auth_handle_login(): void {
        if (!isset($_POST['hw_login_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['hw_login_nonce'])), 'hw_login')) {
            hw_auth_redirect_to_login('failed', '');
        }

        $requested = isset($_POST['redirect_to']) ? esc_url_raw(wp_unslash((string) $_POST['redirect_to'])) : '';
        $back = wp_validate_redirect($requested, '');

        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            wp_safe_redirect(hw_auth_login_destination($user, $requested));
            exit;
        }
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('auth_login', 10, 900)) {
            hw_auth_redirect_to_login('limited', $back);
        }

        $login = isset($_POST['user_login']) ? sanitize_text_field(wp_unslash((string) $_POST['user_login'])) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must be passed through unchanged.
        $password = isset($_POST['user_pass']) ? (string) wp_unslash($_POST['user_pass']) : '';
        $remember = isset($_POST['rememberme']) && sanitize_text_field(wp_unslash((string) $_POST['rememberme'])) === 'forever';
        if (trim($login) === '' || $password === '') {
            hw_auth_redirect_to_login('failed', $back);
        }

        remove_action('wp_login_failed', 'hw_auth_login_failed_redirect', 10);
        $user = wp_signon(
            [
                'user_login'    => $login,
                'user_password' => $password,
                'remember'      => $remember,
            ],
            is_ssl()
        );
        add_action('wp_login_failed', 'hw_auth_login_failed_redirect', 10, 2);

        if (is_wp_error($user)) {
            hw_auth_redirect_to_login('failed', $back);
        }
        wp_safe_redirect(hw_auth_login_destination($user, $requested));
        exit;
    }
}
add_action('admin_post_nopriv_hw_login', 'hw_auth_handle_login');
add_action('admin_post_hw_login', 'hw_auth_handle_login');

if (!function_exists('hw_auth_handle_lostpassword')) {
    function hw_auth_handle_lostpassword(): void {
        $back = hw_auth_lostpassword_url();
        $fail = static function (string $code) use ($back) {
            wp_safe_redirect(add_query_arg('error', $code, $back));
            exit;
        };

        if (!isset($_POST['hw_lostpassword_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['hw_lostpassword_nonce'])), 'hw_lostpassword')) {
            $fail('failed');
        }
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('auth_lostpassword', 5, 900)) {
            $fail('limited');
        }
        $login = isset($_POST['user_login']) ? sanitize_text_field(wp_unslash((string) $_POST['user_login'])) : '';
        if ($login === '') {
            $fail('missing');
        }
        if (!function_exists('hw_account_outbound_mail_configured') || !hw_account_outbound_mail_configured()) {
            $fail('mail');
        }

        $result = retrieve_password($login);
        if (is_wp_error($result)) {
            $code = $result->get_error_code();
            if (in_array($code, ['invalidcombo', 'invalid_email', 'empty_username'], true)) {
                $fail('unknown');
            }
            $fail('failed');
        }
        wp_safe_redirect(add_query_arg('checkemail', 'confirm', hw_auth_login_url()));
        exit;
    }
}
add_action('admin_post_nopriv_hw_lostpassword', 'hw_auth_handle_lostpassword');
add_action('admin_post_hw_lostpassword', 'hw_auth_handle_lostpassword');

if (!function_exists('hw_auth_signup_bot_check')) {
    /**
     * Validate invisible signup honeypot and signed render timestamp (>= 1.2s, <= 2h).
     *
     * @param array<string,mixed> $post
     */
    function hw_auth_signup_bot_check(array $post, ?float $now = null): bool {
        $hp = isset($post['hw_website_hp']) ? trim((string) wp_unslash($post['hw_website_hp'])) : '';
        if ($hp !== '') {
            return false;
        }
        $ts_raw = isset($post['hw_form_ts']) ? trim((string) wp_unslash($post['hw_form_ts'])) : '';
        $sig = isset($post['hw_form_sig']) ? trim((string) wp_unslash($post['hw_form_sig'])) : '';
        if ($ts_raw === '' || !ctype_digit($ts_raw) || $sig === '') {
            return false;
        }
        $expected = hash_hmac('sha256', 'hw_reg|' . $ts_raw, defined('NONCE_SALT') ? NONCE_SALT : 'hw-reg');
        if (!hash_equals($expected, $sig)) {
            return false;
        }
        $now_f = $now !== null ? $now : microtime(true);
        $elapsed = $now_f - (float) ((int) $ts_raw);
        if ($elapsed < 1.2 || $elapsed > (2 * HOUR_IN_SECONDS)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('hw_auth_handle_register')) {
    function hw_auth_handle_register(): void {
        if (is_user_logged_in() || !get_option('users_can_register')) {
            wp_safe_redirect(home_url('/'));
            exit;
        }

        $fail = static function (string $code) {
            wp_safe_redirect(add_query_arg('error', $code, hw_auth_register_url()));
            exit;
        };

        if (!isset($_POST['hw_register_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['hw_register_nonce'])), 'hw_register')) {
            $fail('failed');
        }

        // Zero-CAPTCHA bot defense: invisible honeypot + minimum human fill time (1.2s).
        if (!hw_auth_signup_bot_check($_POST)) {
            $fail('failed');
        }

        // Shared burst rate limit (reuses Core guest/user key).
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('register', 5, 900)) {
            $fail('rate_limited');
        }

        $username = isset($_POST['user_login']) ? sanitize_user(wp_unslash((string) $_POST['user_login']), true) : '';
        $email    = isset($_POST['user_email']) ? sanitize_email(wp_unslash((string) $_POST['user_email'])) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must be passed through unchanged.
        $password = isset($_POST['user_pass']) ? (string) wp_unslash($_POST['user_pass']) : '';

        if ($username === '' || mb_strlen($username) > 60 || username_exists($username)) {
            $fail('username');
        }
        if (!is_email($email) || email_exists($email)) {
            $fail('email');
        }
        if (strlen($password) < 8) {
            $fail('password');
        }

        $user_id = wp_insert_user([
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => $password,
            'role'         => 'subscriber',
            'display_name' => $username,
            'nickname'     => $username,
        ]);

        if (is_wp_error($user_id) || !$user_id) {
            $fail('failed');
        }
        // Stored as the string WordPress reads. A boolean false is not in the
        // wp_insert_user shape, and the string "false" is non-empty so core would
        // turn the bar on.
        update_user_meta((int) $user_id, 'show_admin_bar_front', 'false');

        $delivery = (string) get_user_meta((int) $user_id, 'hw_email_verify_delivery', true);
        $posted_redirect = isset($_POST['redirect_to']) ? esc_url_raw(wp_unslash((string) $_POST['redirect_to'])) : '';
        $requested = hw_auth_requested_redirect('post', false, $posted_redirect);
        $dest = $requested !== '' ? $requested : home_url('/');

        remove_action('wp_login_failed', 'hw_auth_login_failed_redirect', 10);
        $signed = wp_signon(
            [
                'user_login'    => $username,
                'user_password' => $password,
                'remember'      => true,
            ],
            is_ssl()
        );
        add_action('wp_login_failed', 'hw_auth_login_failed_redirect', 10, 2);

        if (is_wp_error($signed)) {
            $args = ['registered' => '1'];
            if ($delivery === 'sent') {
                $args['verify'] = 'sent';
            }
            $url = add_query_arg($args, hw_auth_login_url());
            if ($requested !== '') {
                $url = add_query_arg('redirect_to', $requested, $url);
            }
            wp_safe_redirect($url);
            exit;
        }

        wp_safe_redirect(add_query_arg('hw_welcome', '1', $dest));
        exit;
    }
}
add_action('admin_post_nopriv_hw_register', 'hw_auth_handle_register');
add_action('admin_post_hw_register', 'hw_auth_handle_register');

if (!function_exists('hw_auth_render_welcome_banner')) {
    function hw_auth_render_welcome_banner(): void {
        static $done = false;
        if ($done || is_admin() || !is_user_logged_in()) {
            return;
        }
        if (hw_auth_public_query('hw_welcome') !== '1') {
            return;
        }
        $done = true;
        $delivery = (string) get_user_meta(get_current_user_id(), 'hw_email_verify_delivery', true);
        $dismiss = remove_query_arg('hw_welcome');
        ?>
        <div class="hw-auth-welcome" role="status">
            <p class="hw-auth-welcome__title"><?php esc_html_e('You’re in. Welcome to HearthWrite.', 'default'); ?></p>
            <?php if ($delivery === 'sent') : ?>
                <p class="hw-auth-welcome__note"><?php esc_html_e('We sent a verification link to your email. You’ll need it before importing stories or posting jobs — you can read and explore now.', 'default'); ?></p>
            <?php endif; ?>
            <p class="hw-auth-welcome__dismiss"><a href="<?php echo esc_url($dismiss); ?>"><?php esc_html_e('Continue', 'default'); ?></a></p>
        </div>
        <?php
    }
}
add_action('wp_body_open', 'hw_auth_render_welcome_banner', 6);
add_action('wp_footer', 'hw_auth_render_welcome_banner', 1);

