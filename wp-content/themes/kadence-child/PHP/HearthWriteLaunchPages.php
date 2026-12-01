<?php
/**
 * Launch marketing / trust pages (auto-created WP pages) + retired-slug 301s.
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
        if (get_option('hw_launch_pages_v') === '1') {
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
        update_option('hw_launch_pages_v', '1');
    }
}
add_action('init', 'hw_launch_pages_ensure', 30);

if (!function_exists('hw_launch_retired_slug_redirect')) {
    /**
     * Permanently send retired launch slugs to Guidebook topics.
     * Runs early so the redirect wins over an existing published page.
     */
    function hw_launch_retired_slug_redirect() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return;
        }

        $map = hw_launch_retired_slug_redirects();
        if (!$map) {
            return;
        }

        $slug = '';
        if (is_singular('page')) {
            $post = get_queried_object();
            if ($post instanceof WP_Post) {
                $slug = sanitize_title((string) $post->post_name);
            }
        }
        if ($slug === '' || !isset($map[$slug])) {
            $path = isset($_SERVER['REQUEST_URI']) ? (string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI']), PHP_URL_PATH) : '';
            $path = trim($path, '/');
            if ($path === '') {
                return;
            }
            $parts = explode('/', $path);
            $slug = sanitize_title((string) end($parts));
        }
        if ($slug === '' || !isset($map[$slug])) {
            return;
        }

        $target = (string) $map[$slug];
        if ($target === '') {
            return;
        }
        wp_safe_redirect($target, 301);
        exit;
    }
}
add_action('template_redirect', 'hw_launch_retired_slug_redirect', 0);

if (!function_exists('hw_launch_pages_shortcode_originality')) {
    function hw_launch_pages_shortcode_originality() {
        ob_start(); ?>
        <section class="hw-launch-page hw-launch-page--originality">
            <h1><?php esc_html_e('Originality & Import', 'default'); ?></h1>
            <p><?php esc_html_e('Hearthwrite treats originality as infrastructure — not marketing copy. Imported works pass ownership checks; duplicate fingerprints can pause discovery until resolved.', 'default'); ?></p>
            <ul>
                <li><?php esc_html_e('Certified URL adapters for major serial platforms (Royal Road, Scribble Hub, AO3, Wattpad, and more).', 'default'); ?></li>
                <li><?php esc_html_e('Content fingerprints and stolen-work reports.', 'default'); ?></li>
                <li><?php esc_html_e('Young-account rate limits and publish gates.', 'default'); ?></li>
            </ul>
            <p><a href="<?php echo esc_url(function_exists('hw_guidebook_topic_url') ? hw_guidebook_topic_url('importing-a-story') : home_url('/guidebook/topic/importing-a-story/')); ?>"><?php esc_html_e('Read Importing a Story in the Guidebook', 'default'); ?></a></p>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_originality', 'hw_launch_pages_shortcode_originality');
