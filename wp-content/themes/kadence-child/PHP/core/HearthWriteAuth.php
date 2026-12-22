<?php
/**
 * Hearthwrite auth gate — branded /login/ + /register/ pages (P-AUTH).
 *
 * Replaces the bare WordPress wp-login.php surface for invite-path guests.
 * Loaded on every request so login_url / register_url / lostpassword_url apply
 * outside /login/ and /register/. wp-admin reauth and interim login stay on core.
 * Mirrors the Settings page pattern (ensure page + shortcode + body_class +
 * scoped enqueue). Ivory editorial shell via --hw-fe-* tokens.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/* -------------------------------------------------------------------------
   Page detection
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_page_kind')) {
    /**
     * Return 'login' or 'register' when the current page is an auth page, '' otherwise.
     *
     * @return string
     */
    function hw_auth_page_kind() {
        if (is_admin() || !is_singular()) {
            return '';
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return '';
        }
        if ($post->post_name === 'login' || has_shortcode((string) $post->post_content, 'hearthwrite_login')) {
            return 'login';
        }
        if ($post->post_name === 'register' || has_shortcode((string) $post->post_content, 'hearthwrite_register')) {
            return 'register';
        }
        return '';
    }
}

if (!function_exists('hw_auth_is_login_page')) {
    function hw_auth_is_login_page(): bool {
        return hw_auth_page_kind() === 'login';
    }
}

if (!function_exists('hw_auth_is_register_page')) {
    function hw_auth_is_register_page(): bool {
        return hw_auth_page_kind() === 'register';
    }
}

if (!function_exists('hw_auth_is_page')) {
    function hw_auth_is_page(): bool {
        return hw_auth_page_kind() !== '';
    }
}

/* -------------------------------------------------------------------------
   Page bootstrap
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_public_query')) {
    /**
     * Public query argument on branded auth pages, the welcome flash, or wp-login.php.
     *
     * These are guest GETs. WordPress does not issue a nonce for them.
     *
     * @param string $key
     * @return string
     */
    function hw_auth_public_query(string $key): string {
        $key = (string) $key;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Guest GET navigation query; no nonce is issued.
        if ($key === '' || !isset($_GET[$key]) || is_array($_GET[$key])) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Guest GET navigation query; no nonce is issued.
        return sanitize_text_field(wp_unslash((string) $_GET[$key]));
    }
}

if (!function_exists('hw_auth_server_text')) {
    /**
     * Single-line server value used for method and path checks.
     *
     * @param string $key
     * @return string
     */
    function hw_auth_server_text(string $key): string {
        if (!isset($_SERVER[$key]) || is_array($_SERVER[$key])) {
            return '';
        }
        return sanitize_text_field(wp_unslash((string) $_SERVER[$key]));
    }
}

if (!function_exists('hw_auth_request_path_is_gate')) {
    /**
     * True when the request URI is /login/ or /register/ (pretty permalinks).
     */
    function hw_auth_request_path_is_gate(): bool {
        $uri = hw_auth_server_text('REQUEST_URI');
        $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
        $path = '/' . trim($path, '/') . '/';
        return (bool) preg_match('#/(login|register)/#i', $path);
    }
}

if (!function_exists('hw_auth_ensure_pages')) {
    function hw_auth_ensure_pages(): void {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        if (!hw_auth_request_path_is_gate()) {
            return;
        }
        $defs = [
            'login'    => ['title' => __('Log in', 'default'), 'shortcode' => '[hearthwrite_login]'],
            'register' => ['title' => __('Create account', 'default'), 'shortcode' => '[hearthwrite_register]'],
        ];
        foreach ($defs as $slug => $def) {
            $option = 'hw_auth_page_id_' . $slug;
            $stored_id = (int) get_option($option, 0);
            if ($stored_id > 0) {
                $stored = get_post($stored_id);
                if ($stored instanceof WP_Post && $stored->post_status === 'publish') {
                    continue;
                }
            }
            $existing = get_page_by_path($slug, OBJECT, 'page');
            if ($existing instanceof WP_Post) {
                if ($existing->post_status !== 'publish') {
                    wp_update_post(['ID' => $existing->ID, 'post_status' => 'publish']);
                }
                if (!has_shortcode((string) $existing->post_content, 'hearthwrite_' . $slug)) {
                    wp_update_post(['ID' => $existing->ID, 'post_content' => $def['shortcode']]);
                }
                update_option($option, (int) $existing->ID);
                continue;
            }
            $page_id = wp_insert_post([
                'post_title'   => $def['title'],
                'post_name'    => $slug,
                'post_status'  => 'publish',
                'post_type'    => 'page',
                'post_content' => $def['shortcode'],
            ], true);
            if (!is_wp_error($page_id) && $page_id) {
                update_option($option, (int) $page_id);
            }
        }
    }
}
add_action('init', 'hw_auth_ensure_pages', 14);

/* -------------------------------------------------------------------------
   Assets
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_enqueue_assets')) {
    function hw_auth_enqueue_assets(): void {
        if (is_admin()) {
            return;
        }
        $welcome = hw_auth_public_query('hw_welcome') === '1';
        if (!hw_auth_is_page() && !$welcome) {
            return;
        }
        $dir  = trailingslashit(get_stylesheet_directory());
        $uri  = trailingslashit(get_stylesheet_directory_uri());
        $css  = $dir . 'CSS/HearthWriteAuth.css';
        $deps = [];
        if (wp_style_is('kchw-hw-frontend-tokens', 'registered') || wp_style_is('kchw-hw-frontend-tokens', 'enqueued')) {
            $deps[] = 'kchw-hw-frontend-tokens';
        }
        if (wp_style_is('kchw-hw-design-tokens', 'registered') || wp_style_is('kchw-hw-design-tokens', 'enqueued')) {
            $deps[] = 'kchw-hw-design-tokens';
        }
        if (wp_style_is('kchw-hw-theme-packs', 'registered') || wp_style_is('kchw-hw-theme-packs', 'enqueued')) {
            $deps[] = 'kchw-hw-theme-packs';
        }
        if (is_readable($css)) {
            wp_enqueue_style('hw-auth', $uri . 'CSS/HearthWriteAuth.css', $deps, (string) filemtime($css));
        }
        $js = $dir . 'JS/HearthWriteAuth.js';
        if (hw_auth_is_page() && is_readable($js)) {
            wp_enqueue_script('hw-auth', $uri . 'JS/HearthWriteAuth.js', [], (string) filemtime($js), true);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_auth_enqueue_assets', 45);

add_filter('body_class', static function ($classes) {
    if (!function_exists('hw_auth_page_kind')) {
        return $classes;
    }
    $kind = hw_auth_page_kind();
    if ($kind !== '') {
        $classes[] = 'hw-auth-page';
        $classes[] = 'hw-auth-' . $kind;
        $classes[] = 'hw-hide-entry-title';
    }
    return $classes;
});

/* -------------------------------------------------------------------------
   Auth-page redirect (logged-in users skip the gate)
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_redirect_logged_in')) {
    function hw_auth_redirect_logged_in(): void {
        if (!hw_auth_is_page() || !is_user_logged_in()) {
            return;
        }
        $target = home_url('/');
        $requested = hw_auth_public_query('redirect_to');
        if ($requested !== '') {
            $valid = wp_validate_redirect($requested, home_url('/'));
            if ($valid) {
                $target = $valid;
            }
        }
        wp_safe_redirect($target);
        exit;
    }
}
add_action('template_redirect', 'hw_auth_redirect_logged_in', 20);

/* -------------------------------------------------------------------------
   Shortcodes
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_login_shortcode')) {
    function hw_auth_login_shortcode(): string {
        if (is_user_logged_in()) {
            return '';
        }
        $action = sanitize_key(hw_auth_public_query('action'));
        if ($action === 'lostpassword') {
            return hw_auth_lostpassword_markup();
        }

        $redirect = hw_auth_requested_redirect('get', true);
        if ($redirect === '') {
            $redirect = home_url('/');
        }
        $register_url = hw_auth_with_redirect(hw_auth_register_url(), $redirect);
        $notice = hw_auth_login_notice();

        ob_start();
        ?>
        <section class="hw-auth hw-auth--login" aria-label="<?php esc_attr_e('Log in', 'default'); ?>">
            <header class="hw-auth__head">
                <h1 class="hw-auth__title"><?php esc_html_e('Log in', 'default'); ?></h1>
                <p class="hw-auth__lead"><?php esc_html_e('Welcome back. Your shelf and your streak are right where you left them.', 'default'); ?></p>
            </header>

            <?php if ($notice['text'] !== '') : ?>
                <p class="hw-auth__notice hw-auth__notice--<?php echo esc_attr($notice['tone']); ?>" role="<?php echo $notice['tone'] === 'err' ? 'alert' : 'status'; ?>">
                    <?php echo esc_html($notice['text']); ?>
                </p>
            <?php endif; ?>

            <?php
            if (function_exists('hw_auth_google_button_markup')) {
                echo hw_auth_google_button_markup('login', $redirect); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            ?>

            <form class="hw-auth__form" id="hw-auth-login-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="hw_login">
                <input type="hidden" name="redirect_to" value="<?php echo esc_url($redirect); ?>">
                <?php wp_nonce_field('hw_login', 'hw_login_nonce'); ?>

                <p class="hw-auth__field">
                    <label class="hw-auth__label" for="hw-auth-user"><?php esc_html_e('Email or username', 'default'); ?></label>
                    <input class="hw-auth__input" type="text" name="user_login" id="hw-auth-user" placeholder="you@example.com" autocomplete="username" autocapitalize="none" spellcheck="false" required>
                </p>
                <p class="hw-auth__field">
                    <label class="hw-auth__label" for="hw-auth-pass"><?php esc_html_e('Password', 'default'); ?></label>
                    <a class="hw-auth__link hw-auth__forgot" href="<?php echo esc_url(hw_auth_lostpassword_url()); ?>"><?php esc_html_e('Forgot password', 'default'); ?></a>
                    <span class="hw-auth__pass-wrap">
                        <input class="hw-auth__input hw-auth__input--pass" type="password" name="user_pass" id="hw-auth-pass" placeholder="<?php esc_attr_e('Your password', 'default'); ?>" autocomplete="current-password" required>
                        <button class="hw-auth__pass-toggle" type="button" data-hw-pass-toggle aria-label="<?php esc_attr_e('Show password', 'default'); ?>" aria-pressed="false">
                            <svg class="hw-auth__eye hw-auth__eye--show" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="hw-auth__eye hw-auth__eye--hide" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" y1="2" x2="22" y2="22"/></svg>
                        </button>
                    </span>
                </p>
                <p class="hw-auth__field hw-auth__remember">
                    <label class="hw-auth__check" for="hw-auth-remember">
                        <input type="checkbox" name="rememberme" id="hw-auth-remember" value="forever">
                        <?php esc_html_e('Remember me', 'default'); ?>
                    </label>
                </p>

                <button class="hw-auth__submit" id="hw-auth-submit" type="submit"><?php esc_html_e('Log in', 'default'); ?></button>
            </form>

            <footer class="hw-auth__foot">
                <p class="hw-auth__switch">
                    <?php esc_html_e('New to HearthWrite?', 'default'); ?>
                    <a class="hw-auth__link hw-auth__link--strong" href="<?php echo esc_url($register_url); ?>"><?php esc_html_e('Create account', 'default'); ?></a>
                </p>
            </footer>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_login', 'hw_auth_login_shortcode');

if (!function_exists('hw_auth_register_shortcode')) {
    function hw_auth_register_shortcode(): string {
        if (is_user_logged_in()) {
            return '';
        }
        if (!get_option('users_can_register')) {
            return '<section class="hw-auth hw-auth--register"><h1 class="hw-auth__title">' . esc_html__('Registration is closed', 'default') . '</h1><p class="hw-auth__lead">' . esc_html__('New accounts are invite-only right now.', 'default') . '</p></section>';
        }
        $login_url = hw_auth_login_url();
        $redirect = hw_auth_requested_redirect('get');
        $error = sanitize_key(hw_auth_public_query('error'));
        $step = sanitize_key(hw_auth_public_query('step'));

        $messages = [
            'email'              => __('That email doesn’t look right.', 'default'),
            'username'           => __('That username isn’t available (use 3–60 characters).', 'default'),
            'password'           => __('Password must be at least 8 characters.', 'default'),
            'rate_limited'       => __('Too many attempts. Please wait a moment and try again.', 'default'),
            'google_cancelled'   => __('Google sign-in was cancelled.', 'default'),
            'google_failed'      => __('We couldn’t sign you in with Google. Try again.', 'default'),
            'google_unverified'  => __('Your Google account email must be verified to continue.', 'default'),
            'google_expired'     => __('Your Google sign-up session expired. Please continue with Google again.', 'default'),
            'google_unavailable' => __('Google sign-in isn’t available right now.', 'default'),
            'failed'             => __('We couldn’t create the account. Try again.', 'default'),
        ];
        $notice = isset($messages[$error]) ? $messages[$error] : '';

        if ($step === 'choose_username' && function_exists('hw_auth_google_pending_get')) {
            $pending = hw_auth_google_pending_get();
            if ($pending) {
                $cancel_url = wp_nonce_url(
                    add_query_arg('action', 'hw_google_cancel', admin_url('admin-post.php')),
                    'hw_google_cancel',
                    'hw_google_cancel_nonce'
                );
                ob_start();
                ?>
                <section class="hw-auth hw-auth--register hw-auth--choose-username" aria-label="<?php esc_attr_e('Choose your username', 'default'); ?>">
                    <header class="hw-auth__head">
                        <h1 class="hw-auth__title"><?php esc_html_e('Choose your username', 'default'); ?></h1>
                    </header>

                    <div class="hw-auth__oauth-pill" aria-label="<?php esc_attr_e('Verified Google email', 'default'); ?>">
                        <span class="hw-auth__oauth-email"><?php echo esc_html($pending['email']); ?></span>
                        <a class="hw-auth__link" href="<?php echo esc_url($cancel_url); ?>"><?php esc_html_e('Switch', 'default'); ?></a>
                    </div>

                    <?php if ($notice !== '') : ?>
                        <p class="hw-auth__notice hw-auth__notice--err" role="alert"><?php echo esc_html($notice); ?></p>
                    <?php endif; ?>

                    <form class="hw-auth__form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="hw_google_complete">
                        <?php wp_nonce_field('hw_google_complete', 'hw_google_complete_nonce'); ?>

                        <p class="hw-auth__field">
                            <label class="hw-auth__label" for="hw-google-username"><?php esc_html_e('Username', 'default'); ?></label>
                            <input class="hw-auth__input" type="text" name="user_login" id="hw-google-username" value="<?php echo esc_attr($pending['suggested_username']); ?>" placeholder="mara-bell" autocomplete="username" autocapitalize="none" spellcheck="false" minlength="3" maxlength="60" required autofocus>
                        </p>

                        <button class="hw-auth__submit" type="submit"><?php esc_html_e('Create account', 'default'); ?></button>
                        <p class="hw-auth__terms"><?php esc_html_e('By creating an account you agree to the', 'default'); ?> <a class="hw-auth__link" href="<?php echo esc_url(home_url('/terms/')); ?>"><?php esc_html_e('Terms', 'default'); ?></a> <?php esc_html_e('and', 'default'); ?> <a class="hw-auth__link" href="<?php echo esc_url(home_url('/privacy/')); ?>"><?php esc_html_e('Privacy Policy', 'default'); ?></a>.</p>
                    </form>
                </section>
                <?php
                return (string) ob_get_clean();
            }
            if ($notice === '') {
                $notice = $messages['google_expired'];
            }
        }

        ob_start();
        ?>
        <section class="hw-auth hw-auth--register" aria-label="<?php esc_attr_e('Create account', 'default'); ?>">
            <header class="hw-auth__head">
                <h1 class="hw-auth__title"><?php esc_html_e('Create your account', 'default'); ?></h1>
            </header>

            <?php if ($notice !== '') : ?>
                <p class="hw-auth__notice hw-auth__notice--err" role="alert"><?php echo esc_html($notice); ?></p>
            <?php endif; ?>

            <?php
            if (function_exists('hw_auth_google_button_markup')) {
                echo hw_auth_google_button_markup('register', $redirect); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            ?>

            <form class="hw-auth__form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="hw_register">
                <?php if ($redirect !== '') : ?>
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url($redirect); ?>">
                <?php endif; ?>
                <?php wp_nonce_field('hw_register', 'hw_register_nonce'); ?>
                <?php
                $hw_reg_ts = (string) time();
                $hw_reg_sig = hash_hmac('sha256', 'hw_reg|' . $hw_reg_ts, defined('NONCE_SALT') ? NONCE_SALT : 'hw-reg');
                ?>
                <input type="hidden" name="hw_form_ts" value="<?php echo esc_attr($hw_reg_ts); ?>">
                <input type="hidden" name="hw_form_sig" value="<?php echo esc_attr($hw_reg_sig); ?>">
                <div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;opacity:0;pointer-events:none;">
                    <label for="hw-reg-website"><?php esc_html_e('Website', 'default'); ?></label>
                    <input type="text" name="hw_website_hp" id="hw-reg-website" value="" tabindex="-1" autocomplete="off">
                </div>

                <p class="hw-auth__field">
                    <label class="hw-auth__label" for="hw-register-email"><?php esc_html_e('Email', 'default'); ?></label>
                    <input class="hw-auth__input" type="email" name="user_email" id="hw-register-email" placeholder="you@example.com" autocomplete="email" inputmode="email" required>
                </p>
                <p class="hw-auth__field">
                    <label class="hw-auth__label" for="hw-register-user"><?php esc_html_e('Username', 'default'); ?></label>
                    <input class="hw-auth__input" type="text" name="user_login" id="hw-register-user" placeholder="mara-bell" autocomplete="username" autocapitalize="none" spellcheck="false" minlength="3" maxlength="60" required>
                </p>
                <p class="hw-auth__field">
                    <label class="hw-auth__label" for="hw-register-pass"><?php esc_html_e('Password', 'default'); ?></label>
                    <span class="hw-auth__pass-wrap">
                        <input class="hw-auth__input hw-auth__input--pass" type="password" name="user_pass" id="hw-register-pass" placeholder="<?php esc_attr_e('At least 8 characters', 'default'); ?>" autocomplete="new-password" minlength="8" required>
                        <button class="hw-auth__pass-toggle" type="button" data-hw-pass-toggle aria-label="<?php esc_attr_e('Show password', 'default'); ?>" aria-pressed="false">
                            <svg class="hw-auth__eye hw-auth__eye--show" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="hw-auth__eye hw-auth__eye--hide" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" y1="2" x2="22" y2="22"/></svg>
                        </button>
                    </span>
                </p>

                <button class="hw-auth__submit" type="submit"><?php esc_html_e('Create account', 'default'); ?></button>
                <p class="hw-auth__terms"><?php esc_html_e('By creating an account you agree to the', 'default'); ?> <a class="hw-auth__link" href="<?php echo esc_url(home_url('/terms/')); ?>"><?php esc_html_e('Terms', 'default'); ?></a> <?php esc_html_e('and', 'default'); ?> <a class="hw-auth__link" href="<?php echo esc_url(home_url('/privacy/')); ?>"><?php esc_html_e('Privacy Policy', 'default'); ?></a>.</p>
            </form>

            <footer class="hw-auth__foot">
                <p class="hw-auth__switch">
                    <?php esc_html_e('Already have an account?', 'default'); ?>
                    <a class="hw-auth__link hw-auth__link--strong" href="<?php echo esc_url($login_url); ?>"><?php esc_html_e('Log in', 'default'); ?></a>
                </p>
            </footer>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_register', 'hw_auth_register_shortcode');

/* -------------------------------------------------------------------------
   Branded URLs
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_login_url')) {
    function hw_auth_login_url(): string {
        if (function_exists('hw_global_nav_urls')) {
            $urls = hw_global_nav_urls();
            if (!empty($urls['login'])) {
                return (string) $urls['login'];
            }
        }
        return home_url('/login/');
    }
}

if (!function_exists('hw_auth_register_url')) {
    function hw_auth_register_url(): string {
        if (function_exists('hw_global_nav_urls')) {
            $urls = hw_global_nav_urls();
            if (!empty($urls['register'])) {
                return (string) $urls['register'];
            }
        }
        return home_url('/register/');
    }
}

if (!function_exists('hw_auth_lostpassword_url')) {
    function hw_auth_lostpassword_url(): string {
        return add_query_arg('action', 'lostpassword', hw_auth_login_url());
    }
}

if (!function_exists('hw_auth_with_redirect')) {
    /**
     * Append a same-site redirect_to when WordPress accepts it.
     *
     * @param string $url
     * @param string $redirect
     * @return string
     */
    function hw_auth_with_redirect(string $url, string $redirect): string {
        if ($redirect === '') {
            return $url;
        }
        $valid = wp_validate_redirect($redirect, '');
        if ($valid === '') {
            return $url;
        }
        return add_query_arg('redirect_to', $valid, $url);
    }
}

if (!function_exists('hw_auth_url_targets_admin')) {
    /**
     * True when a redirect would land in wp-admin or on wp-login.php.
     *
     * @param string $url
     */
    function hw_auth_url_targets_admin(string $url): bool {
        $url = trim(rawurldecode($url));
        if ($url === '') {
            return false;
        }
        if ($url === 'wp-admin' || $url === 'wp-admin/' || strpos($url, 'wp-login.php') !== false) {
            return true;
        }
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        if ($path === '' && strpos($url, 'wp-admin') === 0) {
            $path = $url;
        }
        $path = '/' . ltrim($path, '/');
        if (substr($path, -10) === '/wp-admin/') {
            return true;
        }
        return strpos($path, '/wp-admin/') !== false
            || substr($path, -9) === '/wp-admin'
            || strpos($path, 'wp-login.php') !== false;
    }
}

if (!function_exists('hw_auth_requested_redirect')) {
    /**
     * Safe redirect from the auth form. Registration drops wp-admin targets so a
     * new reader is not sent into the dashboard. Login passes $allow_admin.
     *
     * @param string $source      get|post
     * @param bool   $allow_admin Keep wp-admin / wp-login.php targets.
     * @param string $posted      Already-sanitized POST redirect_to.
     * @return string
     */
    function hw_auth_requested_redirect(string $source, bool $allow_admin = false, string $posted = ''): string {
        $raw = '';
        if ($source === 'post') {
            $raw = $posted;
        } else {
            $raw = hw_auth_public_query('redirect_to');
        }
        if ($raw === '' || (!$allow_admin && hw_auth_url_targets_admin($raw))) {
            return '';
        }
        $valid = wp_validate_redirect($raw, '');
        if ($valid === '') {
            return '';
        }
        $path = (string) wp_parse_url($valid, PHP_URL_PATH);
        $path = '/' . trim($path, '/') . '/';
        if (preg_match('#/(login|register)/$#i', $path)) {
            return '';
        }
        return $valid;
    }
}

if (!function_exists('hw_auth_filter_login_url')) {
    /**
     * Point guest front-end wp_login_url() calls at /login/.
     *
     * wp-admin auth_redirect() passes $force_reauth, and the session-expired
     * iframe is built while the user is still logged in. Both stay on
     * wp-login.php so core interim/reauth login keeps working.
     *
     * @param string $login_url
     * @param string $redirect
     * @param bool   $force_reauth
     * @return string
     */
    function hw_auth_filter_login_url(string $login_url, string $redirect = '', bool $force_reauth = false): string {
        static $inside = false;
        if ($inside || $force_reauth || is_admin()) {
            return $login_url;
        }
        $inside = true;
        $logged_in = is_user_logged_in();
        if ($logged_in) {
            $inside = false;
            return $login_url;
        }
        $url = hw_auth_with_redirect(hw_auth_login_url(), $redirect);
        $inside = false;
        return $url;
    }
}
add_filter('login_url', 'hw_auth_filter_login_url', 10, 3);

if (!function_exists('hw_auth_filter_register_url')) {
    function hw_auth_filter_register_url(string $url): string {
        if (is_admin()) {
            return $url;
        }
        return hw_auth_register_url();
    }
}
add_filter('register_url', 'hw_auth_filter_register_url');

if (!function_exists('hw_auth_filter_lostpassword_url')) {
    /**
     * @param string $url
     * @param string $redirect
     * @return string
     */
    function hw_auth_filter_lostpassword_url(string $url, string $redirect = ''): string {
        if (is_admin()) {
            return $url;
        }
        return hw_auth_with_redirect(hw_auth_lostpassword_url(), $redirect);
    }
}
add_filter('lostpassword_url', 'hw_auth_filter_lostpassword_url', 10, 2);

/* -------------------------------------------------------------------------
   wp-login.php → branded pages (guests). Core admin/reset flows stay.
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_is_background_request')) {
    function hw_auth_is_background_request(): bool {
        if ((defined('REST_REQUEST') && REST_REQUEST) || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) || wp_doing_cron() || wp_doing_ajax()) {
            return true;
        }
        return false;
    }
}

if (!function_exists('hw_auth_login_screen_action')) {
    function hw_auth_login_screen_action(): string {
        if (hw_auth_public_query('checkemail') !== '') {
            return 'checkemail';
        }
        $action = sanitize_key(hw_auth_public_query('action'));
        return $action !== '' ? $action : 'login';
    }
}

if (!function_exists('hw_auth_login_request_should_passthrough')) {
    /**
     * Leave wp-login.php alone for POST, logged-in users, and WP core flows
     * Tre still needs: reauth into wp-admin, interim session check, logout,
     * password reset links, and confirm-admin-email.
     */
    function hw_auth_login_request_should_passthrough(): bool {
        $method = strtoupper(hw_auth_server_text('REQUEST_METHOD'));
        if ($method !== 'GET' && $method !== 'HEAD') {
            return true;
        }
        if (is_user_logged_in()) {
            return true;
        }
        if (hw_auth_public_query('interim-login') !== '' || hw_auth_public_query('reauth') !== '' || hw_auth_public_query('customize-login') !== '' || hw_auth_public_query('key') !== '') {
            return true;
        }
        $action = hw_auth_login_screen_action();
        $core = [
            'logout',
            'rp',
            'resetpass',
            'postpass',
            'confirmaction',
            'confirm_admin_email',
            'enter_recovery_mode',
        ];
        if (in_array($action, $core, true)) {
            return true;
        }
        if ($action === 'login') {
            $redirect = hw_auth_public_query('redirect_to');
            if (hw_auth_url_targets_admin($redirect)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_auth_redirect_core_login_screen')) {
    function hw_auth_redirect_core_login_screen(): void {
        if (hw_auth_is_background_request() || hw_auth_login_request_should_passthrough()) {
            return;
        }
        $action = hw_auth_login_screen_action();
        $redirect = hw_auth_public_query('redirect_to');

        if ($action === 'register') {
            $url = hw_auth_register_url();
            if ($redirect !== '' && !hw_auth_url_targets_admin($redirect)) {
                $url = hw_auth_with_redirect($url, $redirect);
            }
            wp_safe_redirect($url);
            exit;
        }

        if ($action === 'lostpassword' || $action === 'retrievepassword') {
            $url = hw_auth_lostpassword_url();
            $error = sanitize_key(hw_auth_public_query('error'));
            if ($error !== '') {
                $url = add_query_arg('error', $error, $url);
            }
            wp_safe_redirect($url);
            exit;
        }

        $args = [];
        if ($redirect !== '' && !hw_auth_url_targets_admin($redirect)) {
            $valid = wp_validate_redirect($redirect, '');
            if ($valid !== '') {
                $args['redirect_to'] = $valid;
            }
        }
        $checkemail = sanitize_key(hw_auth_public_query('checkemail'));
        if ($checkemail !== '') {
            $args['checkemail'] = $checkemail;
        }
        if (hw_auth_public_query('loggedout') !== '') {
            $args['loggedout'] = '1';
        }
        if (hw_auth_public_query('registered') === '1') {
            $args['registered'] = '1';
        }
        $url = hw_auth_login_url();
        if ($args) {
            $url = add_query_arg($args, $url);
        }
        wp_safe_redirect($url);
        exit;
    }
}
add_action('login_init', 'hw_auth_redirect_core_login_screen', 1);

if (!function_exists('hw_auth_redirect_to_login')) {
    /**
     * @param string $code     login query flag: failed|limited
     * @param string $redirect
     */
    function hw_auth_redirect_to_login(string $code, string $redirect = ''): void {
        $url = hw_auth_login_url();
        if ($redirect !== '') {
            $valid = wp_validate_redirect($redirect, '');
            if ($valid !== '') {
                $url = add_query_arg('redirect_to', $valid, $url);
            }
        }
        wp_safe_redirect(add_query_arg('login', sanitize_key($code), $url));
        exit;
    }
}

if (!function_exists('hw_auth_login_failed_redirect')) {
    /**
     * Failed POSTs that still hit wp-login.php (core admin form) return to /login/.
     * Interim and reauth stay on the core screen so the wp-admin modal can finish.
     *
     * @param string        $username
     * @param WP_Error|null $error
     */
    function hw_auth_login_failed_redirect(string $username = '', ?WP_Error $error = null): void {
        unset($username, $error);
        if (hw_auth_is_background_request()) {
            return;
        }
        // Core wp-login.php does not send a nonce. Interim/reauth must stay on that screen.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Core login POST; no nonce field exists.
        $interim = isset($_POST['interim-login']) ? sanitize_text_field(wp_unslash((string) $_POST['interim-login'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core login POST; no nonce field exists.
        $reauth_post = isset($_POST['reauth']) ? sanitize_text_field(wp_unslash((string) $_POST['reauth'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core login POST; no nonce field exists.
        $customize = isset($_POST['customize-login']) ? sanitize_text_field(wp_unslash((string) $_POST['customize-login'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core login POST; no nonce field exists.
        $redirect = isset($_POST['redirect_to']) ? esc_url_raw(wp_unslash((string) $_POST['redirect_to'])) : '';
        if ($interim !== '' || $reauth_post !== '' || hw_auth_public_query('reauth') !== '' || $customize !== '') {
            return;
        }
        hw_auth_redirect_to_login('failed', $redirect);
    }
}
add_action('wp_login_failed', 'hw_auth_login_failed_redirect', 10, 2);

/* -------------------------------------------------------------------------
   Notices, lost password, login + register handlers
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_login_notice')) {
    /**
     * @return array{text:string,tone:string}
     */
    function hw_auth_login_notice() {
        $verify_sent = hw_auth_public_query('verify') === 'sent';
        if (hw_auth_public_query('registered') === '1') {
            $text = $verify_sent
                ? __('You’re signed up — log in now. We also sent a verification link; you’ll need it before importing stories or posting jobs.', 'default')
                : __('You’re signed up — log in now.', 'default');
            return ['text' => $text, 'tone' => 'ok'];
        }
        if (sanitize_key(hw_auth_public_query('checkemail')) === 'confirm') {
            return [
                'text' => __('Reset link sent. Check your inbox.', 'default'),
                'tone' => 'ok',
            ];
        }
        if (hw_auth_public_query('loggedout') !== '') {
            return ['text' => __('You’re logged out.', 'default'), 'tone' => 'ok'];
        }
        $login = sanitize_key(hw_auth_public_query('login'));
        if ($login === 'limited') {
            return ['text' => __('Too many attempts. Please wait a moment and try again.', 'default'), 'tone' => 'err'];
        }
        if ($login === 'failed') {
            return ['text' => __('That email or password didn’t match. Try again.', 'default'), 'tone' => 'err'];
        }
        if ($login === 'google_cancelled') {
            return ['text' => __('Google sign-in was cancelled.', 'default'), 'tone' => 'err'];
        }
        if ($login === 'google_failed') {
            return ['text' => __('We couldn’t sign you in with Google. Try again.', 'default'), 'tone' => 'err'];
        }
        if ($login === 'google_unverified') {
            return ['text' => __('Your Google account email must be verified to continue.', 'default'), 'tone' => 'err'];
        }
        if ($login === 'google_unavailable') {
            return ['text' => __('Google sign-in isn’t available right now.', 'default'), 'tone' => 'err'];
        }
        return ['text' => '', 'tone' => 'ok'];
    }
}

if (!function_exists('hw_auth_lostpassword_markup')) {
    function hw_auth_lostpassword_markup(): string {
        $error = sanitize_key(hw_auth_public_query('error'));
        $mail_ready = function_exists('hw_account_outbound_mail_configured') && hw_account_outbound_mail_configured();
        $messages = [
            'mail'       => __('Password reset by email isn’t available on this site right now.', 'default'),
            'invalidkey' => __('That reset link is invalid or expired. Request a new one.', 'default'),
            'expiredkey' => __('That reset link is invalid or expired. Request a new one.', 'default'),
            'missing'    => __('Enter the email or username on your account.', 'default'),
            'unknown'    => __('We couldn’t find an account with that email or username.', 'default'),
            'failed'     => __('We couldn’t send a reset email. Try again later.', 'default'),
            'limited'    => __('Too many attempts. Please wait a moment and try again.', 'default'),
        ];
        $notice = isset($messages[$error]) ? $messages[$error] : '';
        $login_url = hw_auth_login_url();

        ob_start();
        ?>
        <section class="hw-auth hw-auth--login" aria-label="<?php esc_attr_e('Reset password', 'default'); ?>">
            <header class="hw-auth__head">
                <h1 class="hw-auth__title"><?php esc_html_e('Reset your password', 'default'); ?></h1>
                <p class="hw-auth__lead">
                    <?php
                    echo esc_html($mail_ready
                        ? __('Enter the email or username on your account.', 'default')
                        : __('Password reset by email isn’t available on this site right now.', 'default'));
                    ?>
                </p>
            </header>

            <?php if ($notice !== '' && $error !== '') : ?>
                <p class="hw-auth__notice hw-auth__notice--err" role="alert"><?php echo esc_html($notice); ?></p>
            <?php endif; ?>

            <?php if ($mail_ready) : ?>
            <form class="hw-auth__form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="hw_lostpassword">
                <?php wp_nonce_field('hw_lostpassword', 'hw_lostpassword_nonce'); ?>
                <p class="hw-auth__field">
                    <label class="hw-auth__label" for="hw-auth-lost-user"><?php esc_html_e('Email or username', 'default'); ?></label>
                    <input class="hw-auth__input" type="text" name="user_login" id="hw-auth-lost-user" autocomplete="username" autocapitalize="none" spellcheck="false" required>
                </p>
                <button class="hw-auth__submit" type="submit"><?php esc_html_e('Send reset link', 'default'); ?></button>
            </form>
            <?php endif; ?>

            <footer class="hw-auth__foot">
                <a class="hw-auth__link" href="<?php echo esc_url($login_url); ?>"><?php esc_html_e('Back to log in', 'default'); ?></a>
            </footer>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_auth_safe_reader_redirect')) {
    /**
     * Same-site front URL that is not wp-admin, wp-login.php, /login/, or /register/.
     *
     * @param string $url
     * @return string
     */
    function hw_auth_safe_reader_redirect(string $url): string {
        if ($url === '' || hw_auth_url_targets_admin($url)) {
            return '';
        }
        $valid = wp_validate_redirect($url, '');
        if ($valid === '') {
            return '';
        }
        $path = (string) wp_parse_url($valid, PHP_URL_PATH);
        $path = '/' . trim($path, '/') . '/';
        if (preg_match('#/(login|register)/$#i', $path)) {
            return '';
        }
        return $valid;
    }
}

if (!function_exists('hw_auth_filter_login_redirect')) {
    /**
     * Stock wp-login.php POSTs are not redirected (Apache 302s are GET-only).
     * Readers without edit_posts must not land in /wp-admin/. Capable users
     * (edit_posts or manage_options) keep the core destination.
     *
     * Same rule as hw_auth_login_destination(): safe front-end redirect_to, else home.
     *
     * @param string                    $redirect_to
     * @param string                    $requested_redirect_to
     * @param WP_User|WP_Error|null     $user
     * @return string
     */
    function hw_auth_filter_login_redirect(string $redirect_to, string $requested_redirect_to = '', WP_User|WP_Error|null $user = null): string {
        if (!($user instanceof WP_User)) {
            return $redirect_to;
        }
        if ($user->has_cap('edit_posts') || $user->has_cap('manage_options')) {
            return $redirect_to;
        }
        $front = hw_auth_safe_reader_redirect($requested_redirect_to);
        if ($front === '') {
            $front = hw_auth_safe_reader_redirect($redirect_to);
        }
        return $front !== '' ? $front : home_url('/');
    }
}
add_filter('login_redirect', 'hw_auth_filter_login_redirect', 99, 3);

if (!function_exists('hw_auth_login_destination')) {
    /**
     * Where a successful branded login should land.
     * Readers without edit_posts who asked for wp-admin go home, not profile.php.
     * Site owners who still owe the core admin-email check are sent to that
     * wp-login.php screen.
     *
     * @param WP_User $user
     * @param string  $requested
     * @return string
     */
    function hw_auth_login_destination(WP_User $user, string $requested): string {
        $fallback = home_url('/');
        $redirect = $fallback;
        if ($requested !== '') {
            $valid = wp_validate_redirect($requested, '');
            if ($valid !== '') {
                $redirect = $valid;
            }
        }
        if (hw_auth_url_targets_admin($redirect)
            && !$user->has_cap('edit_posts')
            && !$user->has_cap('manage_options')
        ) {
            $redirect = $fallback;
        }
        $filtered = apply_filters('login_redirect', $redirect, $requested, $user);
        if (!is_string($filtered) || $filtered === '') {
            $filtered = $redirect;
        }
        if ($user->has_cap('manage_options')) {
            $lifespan = (int) get_option('admin_email_lifespan');
            $interval = (int) apply_filters('admin_email_check_interval', 6 * MONTH_IN_SECONDS);
            if ($interval > 0 && time() > $lifespan) {
                $filtered = add_query_arg(
                    [
                        'action'      => 'confirm_admin_email',
                        'wp_lang'     => get_user_locale($user),
                        'redirect_to' => $redirect,
                    ],
                    site_url('wp-login.php', 'login')
                );
            }
        }
        $safe = wp_validate_redirect($filtered, $fallback);
        return $safe !== '' ? $safe : $fallback;
    }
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
            <p class="hw-auth-welcome__title"><?php esc_html_e('You’re in. Welcome to Hearthwrite.', 'default'); ?></p>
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
