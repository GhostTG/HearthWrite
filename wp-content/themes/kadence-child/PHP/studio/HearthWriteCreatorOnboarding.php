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

$hw_cs_stepper = function_exists('kchw_hw_resolve_php_path')
    ? kchw_hw_resolve_php_path('HearthWriteAuthorDashboardCreateStoryStepper.php')
    : __DIR__ . '/HearthWriteAuthorDashboardCreateStoryStepper.php';
if (is_readable($hw_cs_stepper)) {
    require_once $hw_cs_stepper;
}
if (!function_exists('hw_profile_banner_presets')) {
    $hw_banner_file = function_exists('kchw_hw_resolve_php_path')
        ? kchw_hw_resolve_php_path('HearthWriteProfileBanner.php')
        : dirname(__DIR__) . '/profile-rpg/HearthWriteProfileBanner.php';
    if (is_readable($hw_banner_file)) {
        require_once $hw_banner_file;
    }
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
    $write_css = trailingslashit($dir) . 'CSS/HearthWriteAuthorDashboardCreateStory.css';
    if (is_readable($write_css)) {
        wp_enqueue_style(
            'kchw-hw-author-dashboard-create-story',
            trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardCreateStory.css',
            wp_style_is('kchw-hw-frontend-tokens', 'registered') || wp_style_is('kchw-hw-frontend-tokens', 'enqueued')
                ? ['kchw-hw-frontend-tokens']
                : [],
            (string) filemtime($write_css)
        );
    }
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
    function hw_creator_onboarding_shortcode(): string {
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
        $prompt_streak = 0;
        if ($logged_in && function_exists('hw_reader_milestones_gather_signals')) {
            $reader_signals = hw_reader_milestones_gather_signals($user_id);
            $prompt_streak = is_array($reader_signals) ? (int) ($reader_signals['prompt_streak_weeks'] ?? 0) : 0;
        }
        $banner_preset = '';
        $banner_raw = function_exists('hw_profile_banner_presets') ? hw_profile_banner_presets() : [];
        $banner_presets = is_array($banner_raw) ? $banner_raw : [];
        if ($logged_in && function_exists('hw_profile_banner_config_get')) {
            $banner_config = hw_profile_banner_config_get($user_id);
            $banner_preset = is_array($banner_config) ? sanitize_key((string) ($banner_config['preset'] ?? '')) : '';
        }
        $initials = 'HW';
        if ($user) {
            $parts = preg_split('/\s+/', trim((string) $user->display_name)) ?: [];
            $letters = '';
            foreach (array_slice($parts, 0, 2) as $part) {
                $letters .= function_exists('mb_substr') ? mb_substr($part, 0, 1) : substr($part, 0, 1);
            }
            $initials = $letters !== '' ? strtoupper($letters) : $initials;
        }
        $avatar_url = $logged_in && function_exists('hw_profile_avatar_url') ? hw_profile_avatar_url($user_id, 128) : '';
        $joined = $user ? mysql2date('M Y', $user->user_registered) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status query param.
        $error = isset($_GET['hw_onboard_error']) ? sanitize_text_field(wp_unslash((string) $_GET['hw_onboard_error'])) : '';
        $become_url = wp_nonce_url(
            admin_url('admin-post.php?action=hw_creator_onboarding_become'),
            'hw_creator_onboarding_become'
        );

        ob_start();
        ?>
        <div class="hw-write hw-creator-onboarding" data-hw-creator-onboarding data-hw-creator-continue="<?php echo esc_url($create_story_url); ?>" data-step="<?php echo esc_attr((string) $step); ?>">
            <?php echo function_exists('hw_cs_clay_top') ? hw_cs_clay_top(home_url('/')) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php echo function_exists('hw_cs_render_onboarding_stepper') ? hw_cs_render_onboarding_stepper($step === 2 ? 'profile' : 'creator') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php if ($error !== '') : ?>
                <p class="hw-creator-onboarding__error" role="alert"><?php echo esc_html($error); ?></p>
            <?php endif; ?>

            <?php if ($step === 1) : ?>
                <div class="m2o-cols side">
                    <section class="lib-slab m2o-main">
                        <header class="csh"><h2 class="cst"><?php esc_html_e('Become a creator', 'default'); ?></h2></header>
                        <div class="m2o-fts">
                            <div class="md-well m2o-ft"><span class="jc-si"><?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('quill') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><b><?php esc_html_e('Create and manage stories in Writing Studio', 'default'); ?></b></div>
                            <div class="md-well m2o-ft"><span class="jc-si"><?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('plus') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><b><?php esc_html_e('Import from certified platforms when you are ready', 'default'); ?></b></div>
                            <div class="md-well m2o-ft"><span class="jc-si"><?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('chart') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><b><?php esc_html_e('Track reads, comments, and momentum as you publish', 'default'); ?></b></div>
                        </div>
                        <div class="m2o-bar">
                            <?php if (!$logged_in) : ?>
                                <a class="cbtn pri" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Log in to continue', 'default'); ?></a>
                            <?php elseif ($is_creator) : ?>
                                <a class="cbtn pri" href="<?php echo esc_url(add_query_arg('hw_onboard_step', '2', home_url('/creator-onboarding/'))); ?>"><?php esc_html_e('Continue', 'default'); ?></a>
                            <?php else : ?>
                                <a class="cbtn pri" href="<?php echo esc_url($become_url); ?>"><?php esc_html_e('Start writing', 'default'); ?></a>
                            <?php endif; ?>
                        </div>
                    </section>
                    <?php if ($logged_in) : ?>
                    <aside class="lib-slab">
                        <header class="csh"><h2 class="cst"><?php esc_html_e('Your reader record', 'default'); ?></h2></header>
                        <div class="m2-sg2">
                            <div class="md-well jc-stat"><b><?php echo esc_html(number_format_i18n((int) ($reader_stats['finished'] ?? 0))); ?></b><span><?php esc_html_e('Stories finished', 'default'); ?></span></div>
                            <div class="md-well jc-stat"><b><?php echo esc_html(number_format_i18n($follower_count)); ?></b><span><?php esc_html_e('Followers', 'default'); ?></span></div>
                            <div class="md-well jc-stat"><b><?php echo esc_html(number_format_i18n($prompt_streak)); ?></b><span><?php esc_html_e('Prompt streak', 'default'); ?></span></div>
                        </div>
                    </aside>
                    <?php endif; ?>
                </div>
            <?php else : ?>
                <div class="m2o-cols side">
                    <section class="lib-slab m2o-main">
                        <header class="csh"><h2 class="cst"><?php esc_html_e('Author profile', 'default'); ?></h2></header>
                        <?php if ($user) : ?>
                            <form class="hw-creator-onboarding__profile-form" data-hw-creator-profile-form data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>" data-digest="<?php echo esc_attr((string) get_user_meta($user_id, 'hw_email_community_digest', true)); ?>">
                                <div class="m2o-form">
                                <div class="m2o-avr">
                                    <span class="md-ini" data-hw-creator-avatar>
                                        <?php if ($avatar_url !== '') : ?>
                                            <img src="<?php echo esc_url($avatar_url); ?>" alt="" />
                                        <?php else : ?>
                                            <?php echo esc_html($initials); ?>
                                        <?php endif; ?>
                                    </span>
                                    <label class="cbtn">
                                        <?php esc_html_e('Upload', 'default'); ?>
                                        <input type="file" accept="image/*" data-hw-creator-avatar-input hidden />
                                    </label>
                                </div>
                                <label class="m2-field" for="hw-creator-profile-name">
                                    <span class="e-lbl"><?php esc_html_e('Pen name', 'default'); ?></span>
                                    <input class="e-in" id="hw-creator-profile-name" name="display_name" type="text" maxlength="80" required value="<?php echo esc_attr((string) $user->display_name); ?>" data-hw-creator-profile-name />
                                </label>
                                <label class="m2-field" for="hw-creator-profile-handle">
                                    <span class="e-lbl"><?php esc_html_e('Handle', 'default'); ?></span>
                                    <input class="e-in" id="hw-creator-profile-handle" name="handle" type="text" maxlength="50" required value="<?php echo esc_attr((string) $user->user_nicename); ?>" data-hw-creator-profile-handle />
                                </label>
                                <label class="m2-field wide" for="hw-creator-profile-bio">
                                    <span class="e-lbl"><?php esc_html_e('Short bio', 'default'); ?></span>
                                    <textarea class="e-in e-ta" id="hw-creator-profile-bio" name="bio" maxlength="600" rows="4"><?php echo esc_textarea((string) $profile_bio); ?></textarea>
                                </label>
                                <?php if ($genre_options) : ?>
                                    <fieldset class="hw-creator-onboarding__genres-field m2-field wide">
                                        <legend class="e-lbl"><?php esc_html_e('Genres you write', 'default'); ?></legend>
                                        <div class="m2-chips">
                                        <?php foreach ($genre_options as $genre) : ?>
                                            <?php $genre_selected = in_array((string) $genre->name, $selected_author_genres, true); ?>
                                            <label class="md-chip<?php echo $genre_selected ? ' ember' : ''; ?>">
                                                <input type="checkbox" name="author_genres[]" value="<?php echo esc_attr((string) (int) $genre->term_id); ?>" <?php checked($genre_selected); ?> />
                                                <span><?php echo esc_html((string) $genre->name); ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                        </div>
                                    </fieldset>
                                <?php endif; ?>
                                <?php if ($banner_presets) : ?>
                                    <div class="m2-field wide">
                                        <span class="e-lbl"><?php esc_html_e('Banner', 'default'); ?></span>
                                        <div class="m2o-ban">
                                            <?php foreach ($banner_presets as $preset_id => $preset) :
                                                $preset_label = is_array($preset) ? (string) ($preset['label'] ?? $preset_id) : (string) $preset_id;
                                                $preset_on = $banner_preset === (string) $preset_id;
                                                ?>
                                                <button type="button" class="m2o-bn<?php echo $preset_on ? ' on' : ''; ?>" data-hw-banner-preset="<?php echo esc_attr((string) $preset_id); ?>" aria-pressed="<?php echo $preset_on ? 'true' : 'false'; ?>"><?php echo esc_html($preset_label); ?></button>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <p class="hw-creator-onboarding__profile-status" data-hw-creator-profile-status aria-live="polite"></p>
                                <div class="m2o-bar">
                                    <a class="cbtn" href="<?php echo esc_url(add_query_arg('hw_onboard_step', '1', home_url('/creator-onboarding/'))); ?>"><?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('arrow-left') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Back', 'default'); ?></a>
                                    <button type="submit" class="cbtn pri"><?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('arrow-right') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Continue', 'default'); ?></button>
                                </div>
                                </div>
                            </form>
                        <?php endif; ?>
                    </section>
                    <?php if ($user) : ?>
                    <aside class="lib-slab">
                        <header class="csh"><h2 class="cst"><?php esc_html_e('Live preview', 'default'); ?></h2></header>
                        <div class="md-well m2o-pv">
                            <span class="md-ini" data-hw-creator-avatar>
                                <?php if ($avatar_url !== '') : ?>
                                    <img src="<?php echo esc_url($avatar_url); ?>" alt="" />
                                <?php else : ?>
                                    <?php echo esc_html($initials); ?>
                                <?php endif; ?>
                            </span>
                            <div>
                                <strong data-hw-creator-profile-preview-name><?php echo esc_html($user->display_name); ?></strong>
                                <span>@<span data-hw-creator-profile-preview-handle><?php echo esc_html($user->user_nicename); ?></span><?php echo $joined !== '' ? ' · ' . esc_html(sprintf(__('Joined %s', 'default'), $joined)) : ''; ?></span>
                                <p data-hw-creator-profile-preview-bio><?php echo esc_html((string) $profile_bio); ?></p>
                                <div class="m2o-tgc" aria-label="<?php esc_attr_e('Genres you write', 'default'); ?>" data-hw-creator-profile-preview-genres>
                                    <?php foreach ($selected_author_genres as $genre) : ?>
                                        <span class="md-chip"><?php echo esc_html((string) $genre); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </aside>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_creator_onboarding', 'hw_creator_onboarding_shortcode');