<?php
/**
 * Creator onboarding — /creator-onboarding/
 *
 * Ensures a published page exists (Studio-style seed) and renders a minimal
 * become-a-creator flow for logged-in non-creators redirected from /studio/.
 *
 * Shortcode: [hearthwrite_creator_onboarding]
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_creator_onboarding_is_page')) {
    function hw_creator_onboarding_is_page() {
        if (is_admin() || !is_page()) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return false;
        }
        if (has_shortcode((string) $post->post_content, 'hearthwrite_creator_onboarding')) {
            return true;
        }
        return $post->post_name === 'creator-onboarding';
    }
}

if (!function_exists('hw_creator_onboarding_body_class')) {
    function hw_creator_onboarding_body_class($classes) {
        if (hw_creator_onboarding_is_page()) {
            $classes[] = 'hw-creator-onboarding-page';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_creator_onboarding_body_class');

/**
 * Ensure /creator-onboarding/ exists (published page with onboarding shortcode).
 * Runs on front-end init so live + local both seed after deploy.
 */
if (!function_exists('hw_creator_onboarding_ensure_page')) {
    function hw_creator_onboarding_ensure_page() {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }

        $stored_id = (int) get_option('hw_creator_onboarding_page_id', 0);
        if ($stored_id > 0) {
            $stored = get_post($stored_id);
            if ($stored instanceof WP_Post && $stored->post_type === 'page' && $stored->post_status === 'publish') {
                return;
            }
        }

        $existing = get_page_by_path('creator-onboarding', OBJECT, 'page');
        if ($existing instanceof WP_Post) {
            if ($existing->post_status !== 'publish') {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_status' => 'publish',
                ]);
            }
            if (!has_shortcode((string) $existing->post_content, 'hearthwrite_creator_onboarding')) {
                wp_update_post([
                    'ID' => $existing->ID,
                    'post_content' => '[hearthwrite_creator_onboarding]',
                ]);
            }
            update_option('hw_creator_onboarding_page_id', $existing->ID, false);
            return;
        }

        $page_id = wp_insert_post([
            'post_title' => __('Creator Onboarding', 'default'),
            'post_name' => 'creator-onboarding',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => '[hearthwrite_creator_onboarding]',
        ], true);

        if (!is_wp_error($page_id) && $page_id) {
            update_option('hw_creator_onboarding_page_id', (int) $page_id, false);
            flush_rewrite_rules(false);
        }
    }
}
add_action('init', 'hw_creator_onboarding_ensure_page', 13);

if (!function_exists('hw_creator_onboarding_studio_url')) {
    function hw_creator_onboarding_studio_url() {
        return function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('studio', '/studio/')
            : home_url('/studio/');
    }
}

if (!function_exists('hw_creator_onboarding_login_url')) {
    function hw_creator_onboarding_login_url() {
        $target = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('creator-onboarding', '/creator-onboarding/')
            : home_url('/creator-onboarding/');
        if (function_exists('hw_get_page_url_by_path')) {
            return hw_get_page_url_by_path('login', '/login/');
        }
        return wp_login_url($target);
    }
}

/**
 * Grant the author role so hw_user_is_creator() passes (edit_posts).
 *
 * @return true|WP_Error
 */
if (!function_exists('hw_creator_onboarding_become_creator')) {
    function hw_creator_onboarding_become_creator($user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return new WP_Error('hw_not_logged_in', __('Please log in to become a creator.', 'default'));
        }
        if (function_exists('hw_user_is_creator') && hw_user_is_creator($user_id)) {
            return true;
        }
        $user = get_userdata($user_id);
        if (!$user instanceof WP_User) {
            return new WP_Error('hw_invalid_user', __('Account not found.', 'default'));
        }
        $user->add_role('author');
        clean_user_cache($user_id);
        if (function_exists('hw_user_is_creator') && !hw_user_is_creator($user_id)) {
            return new WP_Error('hw_role_failed', __('Could not unlock creator access. Please contact support.', 'default'));
        }
        return true;
    }
}

add_action('admin_post_hw_creator_onboarding_become', static function () {
    if (!is_user_logged_in()) {
        wp_safe_redirect(hw_creator_onboarding_login_url());
        exit;
    }
    check_admin_referer('hw_creator_onboarding_become');
    $result = hw_creator_onboarding_become_creator();
    $studio = hw_creator_onboarding_studio_url();
    if (is_wp_error($result)) {
        $onboarding = function_exists('hw_get_page_url_by_path')
            ? hw_get_page_url_by_path('creator-onboarding', '/creator-onboarding/')
            : home_url('/creator-onboarding/');
        wp_safe_redirect(add_query_arg('hw_onboard_error', rawurlencode($result->get_error_message()), $onboarding));
        exit;
    }
    wp_safe_redirect(add_query_arg('hw_dashboard', 'create-story', $studio));
    exit;
});

add_action('template_redirect', static function () {
    if (!hw_creator_onboarding_is_page()) {
        return;
    }
    if (is_user_logged_in() && function_exists('hw_user_is_creator') && hw_user_is_creator()) {
        wp_safe_redirect(hw_creator_onboarding_studio_url());
        exit;
    }
}, 6);

if (!function_exists('hw_creator_onboarding_shortcode')) {
    function hw_creator_onboarding_shortcode() {
        $studio = hw_creator_onboarding_studio_url();
        $login = hw_creator_onboarding_login_url();
        $logged_in = is_user_logged_in();
        $is_creator = $logged_in && function_exists('hw_user_is_creator') && hw_user_is_creator();
        $error = isset($_GET['hw_onboard_error']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_onboard_error'])) : '';
        $become_url = wp_nonce_url(
            admin_url('admin-post.php?action=hw_creator_onboarding_become'),
            'hw_creator_onboarding_become'
        );

        ob_start();
        ?>
        <section class="hw-creator-onboarding" data-hw-creator-onboarding>
            <header class="hw-creator-onboarding__hero">
                <p class="hw-creator-onboarding__eyebrow"><?php esc_html_e('Writing Studio', 'default'); ?></p>
                <h1 class="hw-creator-onboarding__title"><?php esc_html_e('Become a creator', 'default'); ?></h1>
                <p class="hw-creator-onboarding__lede">
                    <?php esc_html_e('Unlock Writing Studio to draft chapters, publish stories, and grow with your readers on Hearthwrite.', 'default'); ?>
                </p>
            </header>

            <?php if ($error !== '') : ?>
                <p class="hw-creator-onboarding__error" role="alert"><?php echo esc_html($error); ?></p>
            <?php endif; ?>

            <ul class="hw-creator-onboarding__perks">
                <li><?php esc_html_e('Create and manage stories in Writing Studio', 'default'); ?></li>
                <li><?php esc_html_e('Import from certified platforms when you are ready', 'default'); ?></li>
                <li><?php esc_html_e('Track reads, comments, and momentum as you publish', 'default'); ?></li>
            </ul>

            <div class="hw-creator-onboarding__actions">
                <?php if (!$logged_in) : ?>
                    <a class="hw-creator-onboarding__btn hw-creator-onboarding__btn--primary" href="<?php echo esc_url($login); ?>">
                        <?php esc_html_e('Log in to continue', 'default'); ?>
                    </a>
                <?php elseif ($is_creator) : ?>
                    <a class="hw-creator-onboarding__btn hw-creator-onboarding__btn--primary" href="<?php echo esc_url($studio); ?>">
                        <?php esc_html_e('Open Writing Studio', 'default'); ?>
                    </a>
                <?php else : ?>
                    <a class="hw-creator-onboarding__btn hw-creator-onboarding__btn--primary" href="<?php echo esc_url($become_url); ?>">
                        <?php esc_html_e('Start writing', 'default'); ?>
                    </a>
                    <a class="hw-creator-onboarding__btn hw-creator-onboarding__btn--ghost" href="<?php echo esc_url(home_url('/')); ?>">
                        <?php esc_html_e('Keep reading for now', 'default'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_creator_onboarding', 'hw_creator_onboarding_shortcode');