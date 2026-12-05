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

add_action('wp_enqueue_scripts', static function () {
    if (!hw_creator_onboarding_is_page()) {
        return;
    }
    $dir = get_stylesheet_directory();
    $file = trailingslashit($dir) . 'CSS/HearthWriteCreatorOnboarding.css';
    if (is_readable($file)) {
        wp_enqueue_style(
            'hw-creator-onboarding',
            trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteCreatorOnboarding.css',
            wp_style_is('kchw-hw-frontend-tokens', 'registered') || wp_style_is('kchw-hw-frontend-tokens', 'enqueued')
                ? ['kchw-hw-frontend-tokens']
                : [],
            (string) filemtime($file)
        );
    }
    $script = trailingslashit($dir) . 'JS/HearthWriteCreatorOnboarding.js';
    if (is_readable($script)) {
        wp_enqueue_script(
            'hw-creator-onboarding',
            trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteCreatorOnboarding.js',
            [],
            (string) filemtime($script),
            true
        );
    }
}, 46);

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
    $onboarding = function_exists('hw_get_page_url_by_path')
        ? hw_get_page_url_by_path('creator-onboarding', '/creator-onboarding/')
        : home_url('/creator-onboarding/');
    wp_safe_redirect(add_query_arg('hw_onboard_step', '2', $onboarding));
    exit;
});

add_action('template_redirect', static function () {
    if (!hw_creator_onboarding_is_page()) {
        return;
    }
    $step = isset($_GET['hw_onboard_step']) ? absint($_GET['hw_onboard_step']) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (is_user_logged_in() && function_exists('hw_user_is_creator') && hw_user_is_creator() && $step !== 2) {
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
        $step = isset($_GET['hw_onboard_step']) ? absint($_GET['hw_onboard_step']) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $step = ($step === 2 && $is_creator) ? 2 : 1;
        $user_id = get_current_user_id();
        $user = $logged_in ? get_userdata($user_id) : null;
        $profile_bio = $logged_in && function_exists('hw_profile_get_bio')
            ? hw_profile_get_bio($user_id)
            : ($logged_in ? (string) get_user_meta($user_id, 'hw_profile_bio', true) : '');
        $author_genres = $logged_in && function_exists('hw_profile_author_genres')
            ? hw_profile_author_genres($user_id, 6)
            : [];
        $selected_author_genres = array_slice($author_genres, 0, 3);
        $genre_taxonomy = taxonomy_exists('genre')
            ? 'genre'
            : (taxonomy_exists('story_genre') ? 'story_genre' : '');
        $genre_options = $genre_taxonomy !== ''
            ? get_terms(['taxonomy' => $genre_taxonomy, 'hide_empty' => false])
            : [];
        if (is_wp_error($genre_options)) {
            $genre_options = [];
        }
        $profile_url = $logged_in && function_exists('hw_profile_url_for_user')
            ? hw_profile_url_for_user($user_id)
            : ($logged_in ? get_author_posts_url($user_id) : '');
        $onboarding_nonce = $is_creator ? wp_create_nonce('hw_cs_onboarding_draft') : '';
        $create_story_args = [
            'context' => 'onboarding',
            'onboarding_nonce' => $onboarding_nonce,
        ];
        $create_story_url = function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url($create_story_args)
            : add_query_arg(array_merge(['hw_dashboard' => 'create-story'], $create_story_args), $studio);
        $reader_stats = $logged_in && function_exists('hw_profile_reader_stats')
            ? hw_profile_reader_stats($user_id)
            : ['chapters' => 0, 'finished' => 0, 'streak' => 0];
        $follower_count = $logged_in ? max(0, (int) get_user_meta($user_id, 'hw_social_follower_count', true)) : 0;
        $error = isset($_GET['hw_onboard_error']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_onboard_error'])) : '';
        $become_url = wp_nonce_url(
            admin_url('admin-post.php?action=hw_creator_onboarding_become'),
            'hw_creator_onboarding_become'
        );

        ob_start();
        ?>
        <section class="hw-creator-onboarding" data-hw-creator-onboarding data-step="<?php echo esc_attr((string) $step); ?>">
            <header class="hw-creator-onboarding__hero">
                <h1 class="hw-creator-onboarding__title"><?php esc_html_e('Become a creator', 'default'); ?></h1>
            </header>

            <nav class="hw-creator-onboarding__steps" aria-label="<?php esc_attr_e('Creator onboarding progress', 'default'); ?>">
                <ol>
                    <?php foreach ([
                        __('Creator', 'default'),
                        __('Profile', 'default'),
                        __('Story draft', 'default'),
                        __('Draft ready', 'default'),
                    ] as $index => $label) : ?>
                        <li class="<?php echo $index + 1 === $step ? 'is-active' : ($index + 1 < $step ? 'is-complete' : ''); ?>"<?php echo $index + 1 === $step ? ' aria-current="step"' : ''; ?>>
                            <span><?php echo esc_html((string) ($index + 1)); ?></span><?php echo esc_html($label); ?>
                        </li>
                    <?php endforeach; ?>
                    <li class="hw-creator-onboarding__step-count"><?php echo esc_html(sprintf(__('Step %1$d of 4', 'default'), $step)); ?></li>
                </ol>
            </nav>

            <?php if ($error !== '') : ?>
                <p class="hw-creator-onboarding__error" role="alert"><?php echo esc_html($error); ?></p>
            <?php endif; ?>

            <?php if ($step === 1) : ?>
                <div class="hw-creator-onboarding__grid">
                    <div class="hw-creator-onboarding__card">
                        <h2><?php esc_html_e('Become a creator', 'default'); ?></h2>
                        <ul class="hw-creator-onboarding__perks">
                            <li><?php esc_html_e('Create and manage stories in Writing Studio', 'default'); ?></li>
                            <li><?php esc_html_e('Import from certified platforms when you are ready', 'default'); ?></li>
                            <li><?php esc_html_e('Track reads, comments, and momentum as you publish', 'default'); ?></li>
                        </ul>
                        <?php if (!$logged_in) : ?>
                            <a class="hw-creator-onboarding__btn hw-creator-onboarding__btn--primary" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Log in to continue', 'default'); ?></a>
                        <?php elseif ($is_creator) : ?>
                            <a class="hw-creator-onboarding__btn hw-creator-onboarding__btn--primary" href="<?php echo esc_url(add_query_arg('hw_onboard_step', '2', home_url('/creator-onboarding/'))); ?>"><?php esc_html_e('Continue', 'default'); ?></a>
                        <?php else : ?>
                            <a class="hw-creator-onboarding__btn hw-creator-onboarding__btn--primary" href="<?php echo esc_url($become_url); ?>"><?php esc_html_e('Start writing', 'default'); ?></a>
                        <?php endif; ?>
                    </div>
                    <aside class="hw-creator-onboarding__record">
                        <h2><?php esc_html_e('Your reader record', 'default'); ?></h2>
                        <dl>
                            <div><dt><?php esc_html_e('Chapters read', 'default'); ?></dt><dd><?php echo esc_html(number_format_i18n((int) ($reader_stats['chapters'] ?? 0))); ?></dd></div>
                            <div><dt><?php esc_html_e('Stories finished', 'default'); ?></dt><dd><?php echo esc_html(number_format_i18n((int) ($reader_stats['finished'] ?? 0))); ?></dd></div>
                            <div><dt><?php esc_html_e('Followers', 'default'); ?></dt><dd><?php echo esc_html(number_format_i18n($follower_count)); ?></dd></div>
                            <div><dt><?php esc_html_e('Reading streak', 'default'); ?></dt><dd><?php echo esc_html(number_format_i18n((int) ($reader_stats['streak'] ?? 0))); ?></dd></div>
                        </dl>
                    </aside>
                </div>
            <?php else : ?>
                <div class="hw-creator-onboarding__grid">
                    <div class="hw-creator-onboarding__card">
                        <h2><?php esc_html_e('Author profile', 'default'); ?></h2>
                        <?php if ($user) : ?>
                            <form class="hw-creator-onboarding__profile-form" data-hw-creator-profile-form data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>" data-digest="<?php echo esc_attr((string) get_user_meta($user_id, 'hw_email_community_digest', true)); ?>">
                                <label for="hw-creator-profile-name"><?php esc_html_e('Display name', 'default'); ?></label>
                                <input id="hw-creator-profile-name" name="display_name" type="text" maxlength="80" required value="<?php echo esc_attr((string) $user->display_name); ?>" data-hw-creator-profile-name />
                                <label for="hw-creator-profile-handle"><?php esc_html_e('Handle', 'default'); ?></label>
                                <input id="hw-creator-profile-handle" name="handle" type="text" maxlength="50" required value="<?php echo esc_attr((string) $user->user_nicename); ?>" data-hw-creator-profile-handle />
                                <label for="hw-creator-profile-bio"><?php esc_html_e('Short bio', 'default'); ?></label>
                                <textarea id="hw-creator-profile-bio" name="bio" maxlength="600" rows="4"><?php echo esc_textarea((string) $profile_bio); ?></textarea>
                                <?php if ($genre_options) : ?>
                                    <fieldset class="hw-creator-onboarding__genres-field">
                                        <legend><?php esc_html_e('Genres you write', 'default'); ?></legend>
                                        <?php foreach ($genre_options as $genre) : ?>
                                            <?php $genre_selected = in_array((string) $genre->name, $selected_author_genres, true); ?>
                                            <label>
                                                <input type="checkbox" name="author_genres[]" value="<?php echo esc_attr((string) (int) $genre->term_id); ?>" <?php checked($genre_selected); ?> />
                                                <span><?php echo esc_html((string) $genre->name); ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                        <small><?php esc_html_e('Choose up to three.', 'default'); ?></small>
                                    </fieldset>
                                <?php endif; ?>
                                <p class="hw-creator-onboarding__profile-status" data-hw-creator-profile-status aria-live="polite"></p>
                                <button type="submit" class="hw-creator-onboarding__btn hw-creator-onboarding__btn--ghost"><?php esc_html_e('Save profile', 'default'); ?></button>
                            </form>
                        <?php endif; ?>
                        <div class="hw-creator-onboarding__actions">
                            <a class="hw-creator-onboarding__btn hw-creator-onboarding__btn--ghost" href="<?php echo esc_url(add_query_arg('hw_onboard_step', '1', home_url('/creator-onboarding/'))); ?>"><?php esc_html_e('Back', 'default'); ?></a>
                            <a class="hw-creator-onboarding__btn hw-creator-onboarding__btn--primary" href="<?php echo esc_url($create_story_url); ?>"><?php esc_html_e('Continue to story draft', 'default'); ?></a>
                        </div>
                    </div>
                    <aside class="hw-creator-onboarding__record">
                        <h2><?php esc_html_e('Live preview', 'default'); ?></h2>
                        <?php if ($user) : ?>
                            <div class="hw-creator-onboarding__profile-preview">
                                <?php echo get_avatar($user_id, 48, '', $user->display_name); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <div>
                                    <strong data-hw-creator-profile-preview-name><?php echo esc_html($user->display_name); ?></strong>
                                    <span>@<span data-hw-creator-profile-preview-handle><?php echo esc_html($user->user_nicename); ?></span> · <?php echo esc_html(sprintf(__('Joined %s', 'default'), mysql2date('M Y', $user->user_registered))); ?></span>
                                    <p data-hw-creator-profile-preview-bio><?php echo esc_html((string) $profile_bio); ?></p>
                                    <ul class="hw-creator-onboarding__genres" aria-label="<?php esc_attr_e('Genres you write', 'default'); ?>" data-hw-creator-profile-preview-genres>
                                        <?php foreach ($selected_author_genres as $genre) : ?>
                                            <li><?php echo esc_html((string) $genre); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                            <a class="hw-creator-onboarding__btn hw-creator-onboarding__btn--ghost" href="<?php echo esc_url($profile_url); ?>"><?php esc_html_e('Preview profile', 'default'); ?></a>
                        <?php endif; ?>
                    </aside>
                </div>
            <?php endif; ?>
            <a class="hw-creator-onboarding__skip" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Skip for now', 'default'); ?></a>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_creator_onboarding', 'hw_creator_onboarding_shortcode');