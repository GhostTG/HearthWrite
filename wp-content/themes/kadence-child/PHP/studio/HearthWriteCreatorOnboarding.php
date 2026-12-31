<?php
/**
 * Creator onboarding — /creator-onboarding/
 *
 * Ensures a published page exists (Studio-style seed) and renders a high-craft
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
    $uri = trailingslashit(get_stylesheet_directory_uri());
    $token_deps = wp_style_is('kchw-hw-frontend-tokens', 'registered') || wp_style_is('kchw-hw-frontend-tokens', 'enqueued')
        ? ['kchw-hw-frontend-tokens']
        : [];

    $arch_css = trailingslashit($dir) . 'assets/cosmetics/archetypes.css';
    if (is_readable($arch_css) && !wp_style_is('hw-cosmetics-archetypes', 'enqueued')) {
        wp_enqueue_style(
            'hw-cosmetics-archetypes',
            $uri . 'assets/cosmetics/archetypes.css',
            [],
            'v3-' . (string) filemtime($arch_css)
        );
    }

    $write_css = trailingslashit($dir) . 'CSS/HearthWriteAuthorDashboardCreateStory.css';
    if (is_readable($write_css)) {
        wp_enqueue_style(
            'kchw-hw-author-dashboard-create-story',
            $uri . 'CSS/HearthWriteAuthorDashboardCreateStory.css',
            $token_deps,
            (string) filemtime($write_css)
        );
    }

    $co_deps = $token_deps;
    if (wp_style_is('kchw-hw-author-dashboard-create-story', 'enqueued')) {
        $co_deps[] = 'kchw-hw-author-dashboard-create-story';
    }
    if (wp_style_is('hw-cosmetics-archetypes', 'enqueued') || wp_style_is('hw-cosmetics-archetypes', 'registered')) {
        $co_deps[] = 'hw-cosmetics-archetypes';
    }

    $file = trailingslashit($dir) . 'CSS/HearthWriteCreatorOnboarding.css';
    if (is_readable($file)) {
        wp_enqueue_style(
            'hw-creator-onboarding',
            $uri . 'CSS/HearthWriteCreatorOnboarding.css',
            $co_deps,
            (string) filemtime($file)
        );
    }
    $script = trailingslashit($dir) . 'JS/HearthWriteCreatorOnboarding.js';
    if (is_readable($script)) {
        wp_enqueue_script(
            'hw-creator-onboarding',
            $uri . 'JS/HearthWriteCreatorOnboarding.js',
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

if (!function_exists('hw_creator_onboarding_brand_mark')) {
    /**
     * Authentic HearthWrite flame brand mark matching GlobalNav (adaptive tokens only).
     */
    function hw_creator_onboarding_brand_mark(string $class = 'm2o-co-mark', string $id_suffix = 'hdr'): string {
        $grad_id = 'hw-co-mark-' . sanitize_key($id_suffix);
        return '<svg class="' . esc_attr($class) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
            . '<defs><linearGradient id="' . esc_attr($grad_id) . '" x1="0" y1="0" x2="0" y2="1">'
            . '<stop offset="0" stop-color="color-mix(in srgb, var(--cbtn) 82%, var(--text))"/>'
            . '<stop offset="1" stop-color="var(--cbtn)"/>'
            . '</linearGradient></defs>'
            . '<path fill="url(#' . esc_attr($grad_id) . ')" d="M12 2c.8 4 6 6.2 6 11.6A6 6 0 0 1 12 19.6a6 6 0 0 1-6-6c0-2.8 1.6-4.2 2.8-5.8.4 2 1.2 3 2.2 3.5C10.6 8 11 5 12 2z"/>'
            . '<path fill="none" stroke="url(#' . esc_attr($grad_id) . ')" stroke-width="1.6" stroke-linecap="round" d="M4 21.5h16"/>'
            . '</svg>';
    }
}

if (!function_exists('hw_creator_onboarding_genre_icon_key')) {
    /**
     * Resolve a genre term or name to the real HearthWrite pack icon key.
     */
    function hw_creator_onboarding_genre_icon_key($genre): string {
        $slug = '';
        $name = '';
        if (is_object($genre)) {
            $slug = isset($genre->slug) ? (string) $genre->slug : '';
            $name = isset($genre->name) ? (string) $genre->name : '';
        } else {
            $name = (string) $genre;
            $slug = sanitize_title($name);
        }

        $candidates = array_filter([$slug, sanitize_title($name)]);
        foreach ($candidates as $candidate) {
            if (function_exists('hw_collections_genre_bucket_key') && function_exists('hw_collections_genre_icon_name')) {
                $bucket = (string) hw_collections_genre_bucket_key($candidate);
                if ($bucket !== '') {
                    $resolved = (string) hw_collections_genre_icon_name($bucket);
                    if ($resolved !== '') {
                        return $resolved;
                    }
                }
            }
            $s = str_replace('_', '-', sanitize_title($candidate));
            $map = [
                'fantasy' => 'genre-fantasy',
                'sci-fi' => 'genre-sci-fi',
                'scifi' => 'genre-sci-fi',
                'science-fiction' => 'genre-sci-fi',
                'romance' => 'genre-romance',
                'mystery' => 'genre-mystery',
                'detective' => 'genre-mystery',
                'thriller' => 'genre-thriller',
                'suspense' => 'genre-thriller',
                'crime' => 'genre-thriller',
                'horror' => 'genre-horror',
                'adventure' => 'genre-adventure',
                'action' => 'genre-action',
                'drama' => 'genre-drama',
                'literary' => 'genre-drama',
                'comedy' => 'genre-comedy',
                'humor' => 'genre-comedy',
                'slice-of-life' => 'genre-comedy',
            ];
            if (isset($map[$s])) {
                return $map[$s];
            }
            foreach ($map as $needle => $icon_key) {
                if (strpos($s, $needle) !== false) {
                    return $icon_key;
                }
            }
        }

        return 'genre-adventure';
    }
}

if (!function_exists('hw_creator_onboarding_genre_icon_html')) {
    /**
     * Render a real gradient-illustrated HearthWrite genre icon via hw_pack_icon_html().
     */
    function hw_creator_onboarding_genre_icon_html($genre, int $size = 16): string {
        $key = hw_creator_onboarding_genre_icon_key($genre);
        if (function_exists('hw_pack_icon_html')) {
            $html = hw_pack_icon_html($key, 'm2o-co-genre-ico', $size);
            if ($html !== '') {
                return $html;
            }
        }
        return function_exists('hw_icon') ? hw_icon($key, 'm2o-co-genre-ico') : '';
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
        if ($banner_preset === '' || !isset($banner_presets[$banner_preset])) {
            $banner_preset = isset($banner_presets['ember']) ? 'ember' : (string) array_key_first($banner_presets);
        }
        $active_preset_label = isset($banner_presets[$banner_preset]['label'])
            ? (string) $banner_presets[$banner_preset]['label']
            : ucfirst($banner_preset !== '' ? $banner_preset : 'Ember');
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
        $learn_more = static function (string $slug, string $label, string $extra_class = ''): string {
            if ($extra_class === '' && function_exists('hw_guidebook_learn_more_link')) {
                return hw_guidebook_learn_more_link($slug, $label);
            }
            $url = home_url('/guidebook/topic/' . sanitize_title($slug) . '/');
            $cls = trim('hw-gb-link ' . $extra_class);
            return '<a class="' . esc_attr($cls) . '" href="' . esc_url($url) . '" data-hw-help-drawer="1" data-hw-guide-slug="' . esc_attr(sanitize_title($slug)) . '">' . esc_html($label) . '</a>';
        };
        $bio_len = function_exists('mb_strlen') ? mb_strlen((string) $profile_bio) : strlen((string) $profile_bio);
        $selected_genre_count = count($selected_author_genres);

        ob_start();
        ?>
        <div class="hw-write hw-creator-onboarding" data-hw-creator-onboarding data-hw-creator-continue="<?php echo esc_url($create_story_url); ?>" data-step="<?php echo esc_attr((string) $step); ?>">
            <header class="lib-slab m2o-co-head">
                <div class="lib-top m2o-co-top">
                    <div class="m2o-co-title-wrap">
                        <?php echo hw_creator_onboarding_brand_mark('m2o-co-mark', 'top'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <div class="m2o-co-title-copy">
                            <h1 class="lib-h1">
                                <?php echo $step === 2 ? esc_html__('Author profile', 'default') : esc_html__('Become a creator', 'default'); ?>
                            </h1>
                            <p class="m2o-co-sub">
                                <?php
                                echo $step === 2
                                    ? esc_html__('Shape how readers meet you on your stories and public author page.', 'default')
                                    : esc_html__('Draft serial chapters in the Writing Studio, import existing manuscripts, and grow your readership.', 'default');
                                ?>
                            </p>
                        </div>
                    </div>
                    <div class="lib-top-r">
                        <?php echo $learn_more('authors-almanac', __("Author's Almanac", 'default'), 'cbtn'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <a class="cbtn" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Skip for now', 'default'); ?></a>
                    </div>
                </div>
                <?php echo function_exists('hw_cs_render_onboarding_stepper') ? hw_cs_render_onboarding_stepper($step === 2 ? 'profile' : 'creator') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </header>

            <?php if ($error !== '') : ?>
                <p class="hw-creator-onboarding__error" role="alert"><?php echo esc_html($error); ?></p>
            <?php endif; ?>

            <?php if ($step === 1) : ?>
                <div class="m2o-cols side m2o-co-grid">
                    <section class="lib-slab m2o-main m2o-co-studio">
                        <header class="csh m2o-co-csh">
                            <h2 class="cst"><?php esc_html_e('Inside the Writing Studio', 'default'); ?></h2>
                            <span class="clay-pill m2o-co-pill" data-hw-co-desk-badge><?php esc_html_e('Interactive preview', 'default'); ?></span>
                        </header>

                        <div class="md-well m2o-co-desk" data-hw-co-desk>
                            <div class="m2o-co-desk-bar">
                                <span class="m2o-co-desk-title">
                                    <?php echo hw_creator_onboarding_brand_mark('m2o-co-desk-flame', 'desk'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <span><?php esc_html_e('HearthWrite Studio', 'default'); ?></span>
                                </span>
                                <span class="m2o-co-desk-status" data-hw-co-desk-status><?php esc_html_e('Draft · Auto-saved', 'default'); ?></span>
                            </div>

                            <div class="m2o-co-pane" data-hw-co-pane="editor" data-status-label="<?php esc_attr_e('Draft · Auto-saved', 'default'); ?>">
                                <div class="m2o-co-editor-grid">
                                    <div class="m2o-co-outline" aria-hidden="true">
                                        <span class="m2o-co-outline-head"><?php esc_html_e('Chapters', 'default'); ?></span>
                                        <div class="m2o-co-chap is-current">
                                            <b><?php esc_html_e('1. The Ember Gate', 'default'); ?></b>
                                            <span><?php esc_html_e('Draft · 1,420w', 'default'); ?></span>
                                        </div>
                                        <div class="m2o-co-chap">
                                            <b><?php esc_html_e('2. Salt & Lanterns', 'default'); ?></b>
                                            <span><?php esc_html_e('Scheduled Fri', 'default'); ?></span>
                                        </div>
                                        <div class="m2o-co-chap">
                                            <b><?php esc_html_e('3. Ash Harbor', 'default'); ?></b>
                                            <span><?php esc_html_e('Outline', 'default'); ?></span>
                                        </div>
                                    </div>
                                    <div class="m2o-co-manuscript" aria-hidden="true">
                                        <div class="m2o-co-manuscript-meta">
                                            <span><?php esc_html_e('Chapter One', 'default'); ?></span>
                                            <span><?php esc_html_e('6 min read', 'default'); ?></span>
                                        </div>
                                        <h3><?php esc_html_e('The Ember Gate', 'default'); ?></h3>
                                        <p><?php esc_html_e('Rain clicked against the slate roof while Mara unrolled the harbour chart. Three lanterns still burned along the breakwater, steady against the tide.', 'default'); ?></p>
                                        <div class="m2o-co-manuscript-foot">
                                            <span class="m2o-co-meta-chip"><?php esc_html_e('1,420 words', 'default'); ?></span>
                                            <span class="m2o-co-meta-chip is-accent"><?php esc_html_e('Ready to schedule', 'default'); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="m2o-co-pane" data-hw-co-pane="import" data-status-label="<?php esc_attr_e('12 chapters parsed', 'default'); ?>" hidden>
                                <div class="m2o-co-import-grid" aria-hidden="true">
                                    <div class="m2o-co-import-drop">
                                        <span class="m2o-co-import-formats">
                                            <span class="m2o-co-meta-chip">DOCX</span>
                                            <span class="m2o-co-meta-chip">EPUB</span>
                                            <span class="m2o-co-meta-chip">Markdown</span>
                                        </span>
                                        <strong><?php esc_html_e('Bring your existing manuscript', 'default'); ?></strong>
                                        <p><?php esc_html_e('Chapters, formatting, and author notes split cleanly into editable drafts.', 'default'); ?></p>
                                    </div>
                                    <div class="m2o-co-import-queue">
                                        <div class="m2o-co-queue-row">
                                            <b><?php esc_html_e('The_Lantern_Keeper.docx', 'default'); ?></b>
                                            <span class="m2o-co-meta-chip is-accent"><?php esc_html_e('Verified', 'default'); ?></span>
                                        </div>
                                        <div class="m2o-co-progress"><span class="m2o-co-progress-fill"></span></div>
                                        <div class="m2o-co-queue-stats">
                                            <span><?php esc_html_e('12 chapters detected', 'default'); ?></span>
                                            <span><?php esc_html_e('38,400 words', 'default'); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="m2o-co-pane" data-hw-co-pane="momentum" data-status-label="<?php esc_attr_e('Last 7 days', 'default'); ?>" hidden>
                                <div class="m2o-co-momentum-grid" aria-hidden="true">
                                    <div class="m2o-co-kpis">
                                        <div class="m2o-co-kpi"><b>1,284</b><span><?php esc_html_e('Chapter reads', 'default'); ?></span></div>
                                        <div class="m2o-co-kpi"><b>94</b><span><?php esc_html_e('Library shelves', 'default'); ?></span></div>
                                        <div class="m2o-co-kpi"><b>42</b><span><?php esc_html_e('Reader notes', 'default'); ?></span></div>
                                    </div>
                                    <div class="m2o-co-bars">
                                        <div class="m2o-co-bar-row"><span><?php esc_html_e('Ch. 1', 'default'); ?></span><div class="m2o-co-track"><i class="m2o-co-fill m2o-co-fill--92"></i></div><b>92%</b></div>
                                        <div class="m2o-co-bar-row"><span><?php esc_html_e('Ch. 2', 'default'); ?></span><div class="m2o-co-track"><i class="m2o-co-fill m2o-co-fill--84"></i></div><b>84%</b></div>
                                        <div class="m2o-co-bar-row"><span><?php esc_html_e('Ch. 3', 'default'); ?></span><div class="m2o-co-track"><i class="m2o-co-fill m2o-co-fill--76"></i></div><b>76%</b></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="m2o-fts m2o-co-pillars" role="tablist" aria-label="<?php esc_attr_e('Writing Studio capabilities', 'default'); ?>">
                            <button type="button" class="md-well m2o-ft m2o-co-pillar is-active" role="tab" aria-selected="true" data-hw-co-tab="editor">
                                <span class="jc-si"><?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('quill') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <span class="m2o-co-pillar-copy">
                                    <b><?php esc_html_e('Writing Studio', 'default'); ?></b>
                                    <span><?php esc_html_e('Draft & schedule serial chapters', 'default'); ?></span>
                                </span>
                            </button>
                            <button type="button" class="md-well m2o-ft m2o-co-pillar" role="tab" aria-selected="false" data-hw-co-tab="import">
                                <span class="jc-si"><?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('upload') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <span class="m2o-co-pillar-copy">
                                    <b><?php esc_html_e('Seamless Import', 'default'); ?></b>
                                    <span><?php esc_html_e('DOCX, EPUB, or Markdown', 'default'); ?></span>
                                </span>
                            </button>
                            <button type="button" class="md-well m2o-ft m2o-co-pillar" role="tab" aria-selected="false" data-hw-co-tab="momentum">
                                <span class="jc-si"><?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('chart') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                                <span class="m2o-co-pillar-copy">
                                    <b><?php esc_html_e('Living Readership', 'default'); ?></b>
                                    <span><?php esc_html_e('Reads, shelves & comments', 'default'); ?></span>
                                </span>
                            </button>
                        </div>

                        <div class="m2o-bar m2o-co-bar">
                            <div class="m2o-co-guides" role="note" aria-label="<?php esc_attr_e('Creator guides', 'default'); ?>">
                                <span class="hw-gb-help-strip__label"><?php esc_html_e('Guides:', 'default'); ?></span>
                                <span class="hw-gb-help-strip__links">
                                    <?php echo $learn_more('importing-a-story', __('Import Guide', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                    <span aria-hidden="true">·</span>
                                    <?php echo $learn_more('creating-a-story', __('Creating a Story', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </span>
                            </div>
                            <?php if (!$logged_in) : ?>
                                <a class="cbtn pri" href="<?php echo esc_url($login); ?>"><?php esc_html_e('Log in to continue', 'default'); ?></a>
                            <?php elseif ($is_creator) : ?>
                                <a class="cbtn pri" href="<?php echo esc_url(add_query_arg('hw_onboard_step', '2', home_url('/creator-onboarding/'))); ?>"><?php esc_html_e('Continue', 'default'); ?></a>
                            <?php else : ?>
                                <a class="cbtn pri" href="<?php echo esc_url($become_url); ?>"><?php esc_html_e('Open Writing Studio', 'default'); ?></a>
                            <?php endif; ?>
                        </div>
                    </section>

                    <aside class="lib-slab m2o-chronicle m2o-co-aside">
                        <?php if ($logged_in) : ?>
                            <header class="csh m2o-co-csh">
                                <h2 class="cst"><?php esc_html_e('Your reader record', 'default'); ?></h2>
                            </header>
                            <div class="m2-sg2 m2o-co-stats">
                                <div class="md-well jc-stat"><b><?php echo esc_html(number_format_i18n((int) ($reader_stats['finished'] ?? 0))); ?></b><span><?php esc_html_e('Stories finished', 'default'); ?></span></div>
                                <div class="md-well jc-stat"><b><?php echo esc_html(number_format_i18n($follower_count)); ?></b><span><?php esc_html_e('Followers', 'default'); ?></span></div>
                                <div class="md-well jc-stat"><b><?php echo esc_html(number_format_i18n($prompt_streak)); ?></b><span><?php esc_html_e('Prompt streak', 'default'); ?></span></div>
                            </div>
                        <?php endif; ?>

                        <div class="m2o-co-roadmap">
                            <h3 class="m2o-co-roadmap-title"><?php esc_html_e('Your setup path', 'default'); ?></h3>
                            <ol class="md-well m2o-co-checklist">
                                <li class="is-current">
                                    <span class="m2o-co-step-dot">1</span>
                                    <div>
                                        <b><?php esc_html_e('Unlock creator access', 'default'); ?></b>
                                        <span><?php esc_html_e('Opens your Writing Studio desk immediately.', 'default'); ?></span>
                                    </div>
                                </li>
                                <li>
                                    <span class="m2o-co-step-dot">2</span>
                                    <div>
                                        <b><?php esc_html_e('Customize your author profile', 'default'); ?></b>
                                        <span><?php esc_html_e('Pen name, bio, genres, and profile banner.', 'default'); ?></span>
                                    </div>
                                </li>
                                <li>
                                    <span class="m2o-co-step-dot">3</span>
                                    <div>
                                        <b><?php esc_html_e('Start or import your first story', 'default'); ?></b>
                                        <span><?php esc_html_e('Save a private draft or bring an existing serial.', 'default'); ?></span>
                                    </div>
                                </li>
                            </ol>
                        </div>
                    </aside>
                </div>
            <?php else : ?>
                <div class="m2o-cols side m2o-co-grid m2o-co-grid--profile">
                    <section class="lib-slab m2o-main">
                        <header class="csh m2o-co-csh">
                            <h2 class="cst"><?php esc_html_e('Author details', 'default'); ?></h2>
                            <span class="clay-pill m2o-co-pill"><?php esc_html_e('Step 2 of 4', 'default'); ?></span>
                        </header>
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
                                        <div class="m2o-co-avr-actions">
                                            <label class="cbtn">
                                                <?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('camera') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                <span><?php esc_html_e('Upload portrait', 'default'); ?></span>
                                                <input type="file" accept="image/*" data-hw-creator-avatar-input hidden />
                                            </label>
                                            <span class="m2o-co-field-hint"><?php esc_html_e('JPG, PNG, or WebP · shown across your stories', 'default'); ?></span>
                                        </div>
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
                                        <span class="e-lbl">
                                            <span><?php esc_html_e('Short bio', 'default'); ?></span>
                                            <span class="m2o-cnt" data-hw-creator-bio-count><?php echo esc_html($bio_len . ' / 600'); ?></span>
                                        </span>
                                        <textarea class="e-in e-ta" id="hw-creator-profile-bio" name="bio" maxlength="600" rows="3" placeholder="<?php esc_attr_e('Tell readers about the worlds, themes, or serials you write.', 'default'); ?>"><?php echo esc_textarea((string) $profile_bio); ?></textarea>
                                    </label>

                                    <?php if ($genre_options) : ?>
                                        <fieldset class="hw-creator-onboarding__genres-field m2-field wide">
                                            <legend class="e-lbl">
                                                <span><?php esc_html_e('Genres you write', 'default'); ?></span>
                                                <span class="m2o-cnt" data-hw-creator-genre-count><?php echo esc_html(sprintf(__('%d of 3 selected', 'default'), $selected_genre_count)); ?></span>
                                            </legend>
                                            <div class="m2-chips m2o-co-genre-chips">
                                                <?php foreach ($genre_options as $genre) : ?>
                                                    <?php
                                                    $genre_selected = in_array((string) $genre->name, $selected_author_genres, true);
                                                    $genre_icon_html = hw_creator_onboarding_genre_icon_html($genre, 16);
                                                    ?>
                                                    <label class="md-chip m2o-co-genre-chip<?php echo $genre_selected ? ' ember is-selected' : ''; ?>">
                                                        <input type="checkbox" name="author_genres[]" value="<?php echo esc_attr((string) (int) $genre->term_id); ?>" <?php checked($genre_selected); ?> />
                                                        <?php echo $genre_icon_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                        <span data-hw-genre-label><?php echo esc_html((string) $genre->name); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </fieldset>
                                    <?php endif; ?>

                                    <?php if ($banner_presets) : ?>
                                        <div class="m2-field wide">
                                            <span class="e-lbl"><?php esc_html_e('Profile banner preset', 'default'); ?></span>
                                            <div class="m2o-ban m2o-co-ban" role="group" aria-label="<?php esc_attr_e('Profile banner presets', 'default'); ?>">
                                                <?php foreach ($banner_presets as $preset_id => $preset) :
                                                    $preset_key = sanitize_key((string) $preset_id);
                                                    $preset_label = is_array($preset) ? (string) ($preset['label'] ?? $preset_id) : (string) $preset_id;
                                                    $preset_on = $banner_preset === $preset_key;
                                                    ?>
                                                    <button type="button" class="m2o-bn m2o-co-bn<?php echo $preset_on ? ' on' : ''; ?>" data-hw-banner-preset="<?php echo esc_attr($preset_key); ?>" data-hw-banner-label="<?php echo esc_attr($preset_label); ?>" aria-pressed="<?php echo $preset_on ? 'true' : 'false'; ?>">
                                                        <span class="m2o-co-bn-swatch m2o-co-bn-swatch--<?php echo esc_attr($preset_key); ?>" aria-hidden="true">
                                                            <?php if ($preset_key === 'herringbone') : ?>
                                                                <svg class="m2o-co-herringbone" viewBox="0 0 96 48" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                                                                    <defs><pattern id="hw-co-swatch-hb" width="24" height="24" patternUnits="userSpaceOnUse"><path d="M0 12h12V0h12M12 24V12h12" fill="none" stroke="currentColor" stroke-width="1.5" /></pattern></defs>
                                                                    <rect width="100%" height="100%" fill="url(#hw-co-swatch-hb)" />
                                                                </svg>
                                                            <?php endif; ?>
                                                        </span>
                                                        <span class="m2o-co-bn-label"><?php echo esc_html($preset_label); ?></span>
                                                    </button>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <p class="hw-creator-onboarding__profile-status" data-hw-creator-profile-status aria-live="polite"></p>

                                    <div class="m2o-bar">
                                        <a class="cbtn" href="<?php echo esc_url(add_query_arg('hw_onboard_step', '1', home_url('/creator-onboarding/'))); ?>"><?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('arrow-left') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Back', 'default'); ?></a>
                                        <button type="submit" class="cbtn pri"><?php echo function_exists('hw_cs_clay_icon') ? hw_cs_clay_icon('arrow-right') : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Continue', 'default'); ?></button>
                                    </div>

                                    <div class="md-well hw-gb-help-strip m2-field wide" role="note" aria-label="<?php esc_attr_e('Creator guides', 'default'); ?>">
                                        <span class="hw-gb-help-strip__label"><?php esc_html_e('Helpful guides:', 'default'); ?></span>
                                        <span class="hw-gb-help-strip__links">
                                            <?php echo $learn_more('authors-almanac', __("Author's Almanac", 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            <span aria-hidden="true">·</span>
                                            <?php echo $learn_more('importing-a-story', __('Import Guide', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            <span aria-hidden="true">·</span>
                                            <?php echo $learn_more('your-profile', __('Author Profile Guide', 'default')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        </span>
                                    </div>
                                </div>
                            </form>
                        <?php endif; ?>
                    </section>

                    <?php if ($user) : ?>
                        <aside class="lib-slab m2o-pv-panel">
                            <header class="csh m2o-co-csh">
                                <h2 class="cst"><?php esc_html_e('Live preview', 'default'); ?></h2>
                                <span class="clay-pill m2o-co-pill"><?php esc_html_e('Public card', 'default'); ?></span>
                            </header>
                            <div class="md-well m2o-pv-card">
                                <div class="m2o-pv-banner" data-hw-creator-preview-banner data-preset="<?php echo esc_attr($banner_preset); ?>">
                                    <svg class="m2o-co-herringbone m2o-pv-banner-pattern" viewBox="0 0 192 96" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                                        <defs><pattern id="hw-co-pv-hb" width="32" height="32" patternUnits="userSpaceOnUse"><path d="M0 16h16V0h16M16 32V16h16" fill="none" stroke="currentColor" stroke-width="1.5" /></pattern></defs>
                                        <rect width="100%" height="100%" fill="url(#hw-co-pv-hb)" />
                                    </svg>
                                    <span class="m2o-pv-preset-badge" data-hw-creator-preview-preset-label><?php echo esc_html($active_preset_label); ?></span>
                                </div>
                                <div class="m2o-pv m2o-pv--stacked">
                                    <div class="m2o-pv-top-row">
                                        <span class="md-ini m2o-pv-avi" data-hw-creator-avatar>
                                            <?php if ($avatar_url !== '') : ?>
                                                <img src="<?php echo esc_url($avatar_url); ?>" alt="" />
                                            <?php else : ?>
                                                <?php echo esc_html($initials); ?>
                                            <?php endif; ?>
                                        </span>
                                        <span class="m2o-pv-role-pill">
                                            <?php echo hw_creator_onboarding_brand_mark('m2o-co-role-flame', 'role'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            <span><?php esc_html_e('Author', 'default'); ?></span>
                                        </span>
                                    </div>
                                    <div class="m2o-pv-meta">
                                        <strong data-hw-creator-profile-preview-name><?php echo esc_html($user->display_name); ?></strong>
                                        <span class="m2o-pv-handle">@<span data-hw-creator-profile-preview-handle><?php echo esc_html($user->user_nicename); ?></span><?php echo $joined !== '' ? ' · ' . esc_html(sprintf(__('Joined %s', 'default'), $joined)) : ''; ?></span>
                                        <p class="m2o-pv-bio<?php echo trim((string) $profile_bio) === '' ? ' is-placeholder' : ''; ?>" data-hw-creator-profile-preview-bio data-placeholder="<?php esc_attr_e('Your short author bio will appear here for readers.', 'default'); ?>"><?php echo trim((string) $profile_bio) !== '' ? esc_html((string) $profile_bio) : esc_html__('Your short author bio will appear here for readers.', 'default'); ?></p>
                                        <div class="m2o-tgc m2o-pv-genres" aria-label="<?php esc_attr_e('Genres you write', 'default'); ?>" data-hw-creator-profile-preview-genres data-empty-label="<?php esc_attr_e('Select up to 3 genres', 'default'); ?>">
                                            <?php if ($selected_author_genres) : ?>
                                                <?php foreach ($selected_author_genres as $genre_name) : ?>
                                                    <span class="md-chip m2o-co-pv-genre">
                                                        <?php echo hw_creator_onboarding_genre_icon_html($genre_name, 15); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                                        <span><?php echo esc_html((string) $genre_name); ?></span>
                                                    </span>
                                                <?php endforeach; ?>
                                            <?php else : ?>
                                                <span class="m2o-pv-genres-empty"><?php esc_html_e('Select up to 3 genres', 'default'); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="m2o-pv-foot">
                                        <div><b><?php echo esc_html(number_format_i18n($follower_count)); ?></b><span><?php esc_html_e('Followers', 'default'); ?></span></div>
                                        <div><b><?php echo esc_html(number_format_i18n((int) ($reader_stats['finished'] ?? 0))); ?></b><span><?php esc_html_e('Finished', 'default'); ?></span></div>
                                        <div><b><?php esc_html_e('Studio', 'default'); ?></b><span><?php esc_html_e('Next step', 'default'); ?></span></div>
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
