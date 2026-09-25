<?php
/**
 * Hearthwrite auth gate — branded /login/ + /register/ pages (P-AUTH).
 *
 * Replaces the bare WordPress wp-login.php surface for invite-path guests.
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
    function hw_auth_is_login_page() {
        return hw_auth_page_kind() === 'login';
    }
}

if (!function_exists('hw_auth_is_register_page')) {
    function hw_auth_is_register_page() {
        return hw_auth_page_kind() === 'register';
    }
}

if (!function_exists('hw_auth_is_page')) {
    function hw_auth_is_page() {
        return hw_auth_page_kind() !== '';
    }
}

/* -------------------------------------------------------------------------
   Page bootstrap
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_ensure_pages')) {
    function hw_auth_ensure_pages() {
        if (is_admin() && !wp_doing_ajax()) {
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
    function hw_auth_enqueue_assets() {
        if (is_admin() || !hw_auth_is_page()) {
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
    function hw_auth_redirect_logged_in() {
        if (!hw_auth_is_page() || !is_user_logged_in()) {
            return;
        }
        $target = home_url('/');
        $requested = isset($_GET['redirect_to']) ? wp_unslash((string) $_GET['redirect_to']) : '';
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
    function hw_auth_login_shortcode() {
        if (is_user_logged_in()) {
            return '';
        }
        $redirect = home_url('/');
        $requested = isset($_GET['redirect_to']) ? wp_unslash((string) $_GET['redirect_to']) : '';
        if ($requested !== '') {
            $valid = wp_validate_redirect($requested, home_url('/'));
            if ($valid) {
                $redirect = $valid;
            }
        }
        $register_url = function_exists('hw_global_nav_urls')
            ? (hw_global_nav_urls()['register'] ?? home_url('/register/'))
            : home_url('/register/');

        $form = wp_login_form([
            'echo'           => false,
            'redirect'       => $redirect,
            'form_id'        => 'hw-auth-login-form',
            'label_username' => __('Email or username', 'default'),
            'label_password' => __('Password', 'default'),
            'label_remember' => __('Remember me', 'default'),
            'label_log_in'   => __('Log in', 'default'),
            'id_username'    => 'hw-auth-user',
            'id_password'    => 'hw-auth-pass',
            'id_remember'    => 'hw-auth-remember',
            'id_submit'      => 'hw-auth-submit',
            'remember'       => true,
        ]);

        $registered = isset($_GET['registered']) && $_GET['registered'] === '1';

        ob_start();
        ?>
        <section class="hw-auth hw-auth--login" aria-label="<?php esc_attr_e('Log in', 'default'); ?>">
            <header class="hw-auth__head">
                <h1 class="hw-auth__title"><?php esc_html_e('Welcome back', 'default'); ?></h1>
                <p class="hw-auth__lead"><?php esc_html_e('Log in to pick up your stories, shelves, and communities.', 'default'); ?></p>
            </header>

            <?php if ($registered) : ?>
                <p class="hw-auth__notice hw-auth__notice--ok" role="status">
                    <?php esc_html_e('Account created. Check your email to verify, then log in below.', 'default'); ?>
                </p>
            <?php endif; ?>

            <?php if (isset($_GET['login']) && $_GET['login'] === 'failed') : ?>
                <p class="hw-auth__notice hw-auth__notice--err" role="alert">
                    <?php esc_html_e('That email or password didn’t match. Try again.', 'default'); ?>
                </p>
            <?php endif; ?>

            <div class="hw-auth__form">
                <?php echo $form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_login_form() output ?>
            </div>

            <footer class="hw-auth__foot">
                <a class="hw-auth__link" href="<?php echo esc_url(wp_lostpassword_url(home_url('/'))); ?>"><?php esc_html_e('Forgot password?', 'default'); ?></a>
                <p class="hw-auth__switch">
                    <?php esc_html_e('New to Hearthwrite?', 'default'); ?>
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
    function hw_auth_register_shortcode() {
        if (is_user_logged_in()) {
            return '';
        }
        if (!get_option('users_can_register')) {
            return '<section class="hw-auth hw-auth--register"><h1 class="hw-auth__title">' . esc_html__('Registration is closed', 'default') . '</h1><p class="hw-auth__lead">' . esc_html__('New accounts are invite-only right now.', 'default') . '</p></section>';
        }
        $login_url = function_exists('hw_global_nav_urls')
            ? (hw_global_nav_urls()['login'] ?? home_url('/login/'))
            : home_url('/login/');
        $error = isset($_GET['error']) ? sanitize_key(wp_unslash((string) $_GET['error'])) : '';

        $messages = [
            'email'        => __('That email doesn’t look right.', 'default'),
            'username'     => __('That username isn’t available.', 'default'),
            'password'     => __('Password must be at least 8 characters.', 'default'),
            'rate_limited' => __('Too many attempts. Please wait a moment and try again.', 'default'),
            'failed'       => __('We couldn’t create the account. Try again.', 'default'),
        ];
        $notice = isset($messages[$error]) ? $messages[$error] : '';

        ob_start();
        ?>
        <section class="hw-auth hw-auth--register" aria-label="<?php esc_attr_e('Create account', 'default'); ?>">
            <header class="hw-auth__head">
                <h1 class="hw-auth__title"><?php esc_html_e('Create your account', 'default'); ?></h1>
                <p class="hw-auth__lead"><?php esc_html_e('Start reading, building shelves, and joining communities.', 'default'); ?></p>
            </header>

            <?php if ($notice !== '') : ?>
                <p class="hw-auth__notice hw-auth__notice--err" role="alert"><?php echo esc_html($notice); ?></p>
            <?php endif; ?>

            <form class="hw-auth__form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="hw_register">
                <?php wp_nonce_field('hw_register', 'hw_register_nonce'); ?>

                <p class="hw-auth__field">
                    <label class="hw-auth__label" for="hw-register-user"><?php esc_html_e('Username', 'default'); ?></label>
                    <input class="hw-auth__input" type="text" name="user_login" id="hw-register-user" autocomplete="username" autocapitalize="none" spellcheck="false" required>
                </p>
                <p class="hw-auth__field">
                    <label class="hw-auth__label" for="hw-register-email"><?php esc_html_e('Email', 'default'); ?></label>
                    <input class="hw-auth__input" type="email" name="user_email" id="hw-register-email" autocomplete="email" inputmode="email" required>
                </p>
                <p class="hw-auth__field">
                    <label class="hw-auth__label" for="hw-register-pass"><?php esc_html_e('Password', 'default'); ?></label>
                    <input class="hw-auth__input" type="password" name="user_pass" id="hw-register-pass" autocomplete="new-password" minlength="8" required>
                </p>

                <button class="hw-auth__submit" type="submit"><?php esc_html_e('Create account', 'default'); ?></button>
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
   Failed-login redirect (keep the gate on-brand instead of wp-login.php)
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_login_url')) {
    function hw_auth_login_url() {
        if (function_exists('hw_global_nav_urls')) {
            $urls = hw_global_nav_urls();
            if (!empty($urls['login'])) {
                return (string) $urls['login'];
            }
        }
        return home_url('/login/');
    }
}

if (!function_exists('hw_auth_login_failed_redirect')) {
    function hw_auth_login_failed_redirect() {
        $referer = isset($_POST['redirect_to']) ? wp_unslash((string) $_POST['redirect_to']) : '';
        $url = hw_auth_login_url();
        if ($referer !== '') {
            $valid = wp_validate_redirect($referer, home_url('/'));
            $url = add_query_arg('redirect_to', rawurlencode($valid ?: home_url('/')), $url);
        }
        wp_safe_redirect(add_query_arg('login', 'failed', $url));
        exit;
    }
}
add_action('wp_login_failed', 'hw_auth_login_failed_redirect');

/* -------------------------------------------------------------------------
   Registration handler (admin-post.php)
------------------------------------------------------------------------- */

if (!function_exists('hw_auth_register_url')) {
    function hw_auth_register_url() {
        if (function_exists('hw_global_nav_urls')) {
            $urls = hw_global_nav_urls();
            if (!empty($urls['register'])) {
                return (string) $urls['register'];
            }
        }
        return home_url('/register/');
    }
}

if (!function_exists('hw_auth_handle_register')) {
    function hw_auth_handle_register() {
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

        // Shared burst rate limit (reuses Core guest/user key).
        if (function_exists('hw_rate_limit_allow') && !hw_rate_limit_allow('register', 5, 900)) {
            $fail('rate_limited');
        }

        $username = isset($_POST['user_login']) ? sanitize_user(wp_unslash((string) $_POST['user_login']), true) : '';
        $email    = isset($_POST['user_email']) ? sanitize_email(wp_unslash((string) $_POST['user_email'])) : '';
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
            'user_login'           => $username,
            'user_email'           => $email,
            'user_pass'            => $password,
            'role'                 => 'subscriber',
            'show_admin_bar_front' => false,
            'display_name'         => $username,
            'nickname'             => $username,
        ]);

        if (is_wp_error($user_id) || !$user_id) {
            $fail('failed');
        }

        // Email verification is wired by HearthWriteAccountSafety's user_register hook.
        wp_safe_redirect(add_query_arg('registered', '1', function_exists('hw_global_nav_urls') ? (hw_global_nav_urls()['login'] ?? wp_login_url()) : wp_login_url()));
        exit;
    }
}
add_action('admin_post_nopriv_hw_register', 'hw_auth_handle_register');
add_action('admin_post_hw_register', 'hw_auth_handle_register');
