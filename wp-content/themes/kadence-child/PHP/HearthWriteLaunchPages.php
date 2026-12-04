<?php
/**
 * Launch marketing / trust pages (auto-created WP pages) + retired-slug 301s.
 * Clay paint: CSS/HearthWriteLaunchPages.css (About, Guidelines, Originality, 404).
 * About / Guidelines render via the_content while the page body is blank (slug about / guidelines).
 *
 * Retired public pages (redirect to Guidebook; pages are not deleted):
 * - /how-rankings-work/ → /guidebook/topic/how-discovery-decides/
 * - /migrate-from-royal-road/ → /guidebook/topic/importing-a-story/
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_launch_pages_catalog')) {
    /**
     * Auto-created launch pages. Rankings methodology + RR migrate slugs are retired
     * (Guidebook is the only educational center) — do not recreate them.
     *
     * @return array<string,array{title:string,content:string}>
     */
    function hw_launch_pages_catalog() {
        return [
            'about' => [
                'title' => __('About', 'default'),
                'content' => '',
            ],
            'guidelines' => [
                'title' => __('Guidelines', 'default'),
                'content' => '',
            ],
            'originality' => [
                'title' => __('Originality & Import', 'default'),
                'content' => '[hearthwrite_originality]',
            ],
        ];
    }
}

if (!function_exists('hw_launch_retired_slug_redirects')) {
    /**
     * Path → destination for retired launch marketing pages.
     *
     * @return array<string,string> slug => absolute URL
     */
    function hw_launch_retired_slug_redirects() {
        $discovery = function_exists('hw_guidebook_topic_url')
            ? hw_guidebook_topic_url('how-discovery-decides')
            : home_url('/guidebook/topic/how-discovery-decides/');
        $import = function_exists('hw_guidebook_topic_url')
            ? hw_guidebook_topic_url('importing-a-story')
            : home_url('/guidebook/topic/importing-a-story/');

        return [
            'how-rankings-work' => $discovery,
            'migrate-from-royal-road' => $import,
        ];
    }
}

if (!function_exists('hw_launch_pages_ensure')) {
    function hw_launch_pages_ensure() {
        if (get_option('hw_launch_pages_v') === '2') {
            return;
        }
        foreach (hw_launch_pages_catalog() as $slug => $def) {
            $existing = get_page_by_path($slug);
            if ($existing instanceof WP_Post) {
                continue;
            }
            wp_insert_post([
                'post_title' => (string) $def['title'],
                'post_name' => $slug,
                'post_content' => (string) $def['content'],
                'post_status' => 'publish',
                'post_type' => 'page',
            ]);
        }
        update_option('hw_launch_pages_v', '2');
    }
}
add_action('init', 'hw_launch_pages_ensure', 30);

if (!function_exists('hw_launch_retired_slug_redirect')) {
    /**
     * Permanently send retired launch slugs to Guidebook topics.
     * Uses is_page() so the redirect wins over an existing published page.
     */
    function hw_launch_retired_slug_redirect(): void {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return;
        }

        foreach (hw_launch_retired_slug_redirects() as $slug => $target) {
            $slug = sanitize_title((string) $slug);
            $target = esc_url_raw((string) $target);
            if ($slug === '' || $target === '' || !is_page($slug)) {
                continue;
            }
            wp_safe_redirect($target, 301);
            exit;
        }
    }
}
add_action('template_redirect', 'hw_launch_retired_slug_redirect', 0);

if (!function_exists('hw_launch_pages_is_page')) {
    /**
     * About / Guidelines / Originality (by slug or by shortcode).
     */
    function hw_launch_pages_is_page(): bool {
        if (!is_singular('page')) {
            return false;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return false;
        }
        if (in_array((string) $post->post_name, ['about', 'guidelines', 'originality'], true)) {
            return true;
        }
        return has_shortcode((string) $post->post_content, 'hearthwrite_originality');
    }
}

add_filter('body_class', static function ($classes) {
    if (hw_launch_pages_is_page()) {
        $classes[] = 'hw-launch-page';
        $classes[] = 'hw-hide-entry-title';
    } elseif (is_404()) {
        $classes[] = 'hw-notfound-page';
    }
    return $classes;
});

add_action('wp_enqueue_scripts', static function () {
    if (is_admin() || (!hw_launch_pages_is_page() && !is_404())) {
        return;
    }
    $rel = 'CSS/HearthWriteLaunchPages.css';
    $path = trailingslashit(get_stylesheet_directory()) . $rel;
    if (!is_readable($path)) {
        return;
    }
    $deps = wp_style_is('hw-legal', 'registered') || wp_style_is('hw-legal', 'enqueued') ? ['hw-legal'] : [];
    wp_enqueue_style('hw-launch-pages', trailingslashit(get_stylesheet_directory_uri()) . $rel, $deps, (string) filemtime($path));
}, 120);

/**
 * About and Guidelines render from the theme while the WP page body is blank, so editors can
 * still replace them with their own content (no extra shortcode contract).
 */
add_filter('the_content', static function ($content) {
    if (!is_singular('page') || !in_the_loop() || !is_main_query() || trim(wp_strip_all_tags((string) $content)) !== '') {
        return $content;
    }
    $slug = (string) get_post_field('post_name', get_queried_object_id());
    if ($slug === 'about') {
        return hw_launch_pages_render_about();
    }
    if ($slug === 'guidelines') {
        return hw_launch_pages_render_guidelines();
    }
    return $content;
}, 9);

if (!function_exists('hw_launch_pages_url')) {
    function hw_launch_pages_url(string $path): string {
        return function_exists('hw_get_page_url_by_path')
            ? (string) hw_get_page_url_by_path($path, '/' . $path . '/')
            : home_url('/' . $path . '/');
    }
}

if (!function_exists('hw_launch_pages_render_about')) {
    function hw_launch_pages_render_about(): string {
        $email = function_exists('hw_legal_contact_email') ? hw_legal_contact_email() : 'support@hearthwrite.com';
        ob_start(); ?>
        <section class="hw-launch hw-launch--about">
            <h1 class="hw-launch__title"><?php esc_html_e('About', 'default'); ?></h1>
            <div class="hw-launch__split">
                <div class="hw-launch__slab">
                    <h2><?php esc_html_e('A home for long stories', 'default'); ?></h2>
                    <p><?php esc_html_e('HearthWrite is a place to read and write serial fiction. Readers keep a Library, follow authors as they go, and pick up a chapter where they left it. Writers publish on their own schedule, import work they already own, and see how stories actually find people.', 'default'); ?></p>
                    <p><?php esc_html_e('The site is built as a room, not a feed that throws everything at you. Explore is for finding a specific story. Collections are the public shelves. The Guidebook is how the house explains itself.', 'default'); ?></p>
                    <h2><?php esc_html_e('What you can do here', 'default'); ?></h2>
                    <p><?php esc_html_e('Read in a calm, centered reader. Save stories to Want to Read, then Follow once you’ve started. Answer the Weekly Prompt. Suggest what we should build next. If you write, Studio and the Jobs Board are waiting when you’re ready — they are bigger tools, and we treat that way.', 'default'); ?></p>
                </div>
                <aside class="hw-launch__rail">
                    <div class="hw-launch__well">
                        <h3><?php esc_html_e('For readers', 'default'); ?></h3>
                        <p><?php esc_html_e('A Library, a quiet reader, and shelves that mean what they say.', 'default'); ?></p>
                    </div>
                    <div class="hw-launch__well">
                        <h3><?php esc_html_e('For writers', 'default'); ?></h3>
                        <p><?php esc_html_e('Import what you own, publish chapter by chapter, and keep the rights to your work.', 'default'); ?></p>
                    </div>
                    <div class="hw-launch__well">
                        <h3><?php esc_html_e('For the room', 'default'); ?></h3>
                        <p>
                            <?php esc_html_e('Questions:', 'default'); ?>
                            <a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a>.
                            <?php esc_html_e('The rules live on', 'default'); ?>
                            <a href="<?php echo esc_url(hw_launch_pages_url('guidelines')); ?>"><?php esc_html_e('Guidelines', 'default'); ?></a>,
                            <a href="<?php echo esc_url(hw_launch_pages_url('terms')); ?>"><?php esc_html_e('Terms', 'default'); ?></a>,
                            <?php esc_html_e('and', 'default'); ?>
                            <a href="<?php echo esc_url(hw_launch_pages_url('privacy')); ?>"><?php esc_html_e('Privacy', 'default'); ?></a>.
                        </p>
                    </div>
                </aside>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_launch_pages_render_guidelines')) {
    function hw_launch_pages_render_guidelines(): string {
        $email = function_exists('hw_legal_contact_email') ? hw_legal_contact_email() : 'support@hearthwrite.com';
        $items = [
            [__('Tell the truth about the work', 'default'), __('Tag mature, erotic, or graphic stories clearly. Don’t impersonate another author, and don’t present someone else’s writing as your own.', 'default')],
            [__('Write freely; aim harm at the page, not at people', 'default'), __('Dark, strange, and unpopular fiction is welcome. Harassment, threats, or sexual content involving minors is not. If a story is about difficult things, keep the target on the page.', 'default')],
            [__('Vote honestly', 'default'), __('Weekly Prompt entries, suggestions, reviews, and other posts use upvote and downvote with a net score. Don’t use bots, alt accounts, or brigades to push a number around.', 'default')],
            [__('Leave the room usable', 'default'), __('Don’t scrape in a way that harms the service, probe the systems, or spam communities and messages. Report something that feels wrong; we’ll look.', 'default')],
        ];
        ob_start(); ?>
        <section class="hw-launch hw-launch--guidelines">
            <h1 class="hw-launch__title"><?php esc_html_e('Guidelines', 'default'); ?></h1>
            <?php foreach ($items as $item) : ?>
                <div class="hw-launch__slab hw-launch__slab--row">
                    <h2><?php echo esc_html($item[0]); ?></h2>
                    <p><?php echo esc_html($item[1]); ?></p>
                </div>
            <?php endforeach; ?>
            <div class="hw-launch__slab hw-launch__slab--row">
                <h2><?php esc_html_e('When in doubt', 'default'); ?></h2>
                <p>
                    <?php esc_html_e('The', 'default'); ?>
                    <a href="<?php echo esc_url(hw_launch_pages_url('terms')); ?>"><?php esc_html_e('Terms of Service', 'default'); ?></a>
                    <?php esc_html_e('are the full agreement. The Guidebook article on reporting is the practical walkthrough. Questions go to', 'default'); ?>
                    <a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a>.
                </p>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_launch_pages_shortcode_originality')) {
    function hw_launch_pages_shortcode_originality() {
        $import_url = add_query_arg(['hw_dashboard' => 'create-story', 'hw_cs_flow' => 'import', 'hw_cs_step' => 'setup'], home_url('/studio/'));
        $howto_url = function_exists('hw_guidebook_topic_url') ? hw_guidebook_topic_url('importing-a-story') : home_url('/guidebook/topic/importing-a-story/');
        ob_start(); ?>
        <section class="hw-launch hw-launch--originality">
            <h1 class="hw-launch__title"><?php esc_html_e('Originality & Import', 'default'); ?></h1>
            <div class="hw-launch__trio">
                <div class="hw-launch__slab">
                    <h2><?php esc_html_e('Certified adapters', 'default'); ?></h2>
                    <p><?php esc_html_e('URL import from major serial platforms — Royal Road, Scribble Hub, AO3, Wattpad, and more — so a story arrives as chapters you already wrote, not a paste-up.', 'default'); ?></p>
                </div>
                <div class="hw-launch__slab">
                    <h2><?php esc_html_e('Fingerprints and reports', 'default'); ?></h2>
                    <p><?php esc_html_e('Imported work is checked for ownership. Duplicate fingerprints and stolen-work reports can pause discovery until the claim is cleared.', 'default'); ?></p>
                </div>
                <div class="hw-launch__slab">
                    <h2><?php esc_html_e('Young-account gates', 'default'); ?></h2>
                    <p><?php esc_html_e('New accounts meet rate limits and publish gates so a fresh profile can’t flood the shelves overnight.', 'default'); ?></p>
                </div>
            </div>
            <div class="hw-launch__actions">
                <a class="cbtn pri" href="<?php echo esc_url($import_url); ?>"><?php esc_html_e('Start certified import', 'default'); ?></a>
                <a class="cbtn" href="<?php echo esc_url($howto_url); ?>"><?php esc_html_e('Importing a Story', 'default'); ?></a>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_originality', 'hw_launch_pages_shortcode_originality');
