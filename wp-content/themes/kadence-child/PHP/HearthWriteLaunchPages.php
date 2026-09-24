<?php
/**
 * Launch marketing / trust pages (auto-created WP pages).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_launch_pages_catalog')) {
    function hw_launch_pages_catalog() {
        return [
            'migrate-from-royal-road' => [
                'title' => __('Migrate from Royal Road', 'default'),
                'content' => '[hearthwrite_migrate_rr]',
            ],
            'originality' => [
                'title' => __('Originality & Import', 'default'),
                'content' => '[hearthwrite_originality]',
            ],
            'how-rankings-work' => [
                'title' => __('How Rankings Work', 'default'),
                'content' => '[hearthwrite_rankings_methodology]',
            ],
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

if (!function_exists('hw_launch_pages_shortcode_migrate')) {
    function hw_launch_pages_shortcode_migrate() {
        $studio = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('studio', '/studio/') : home_url('/studio/');
        $create = add_query_arg(['hw_dashboard' => 'create-story'], $studio);
        $guide = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('guidebook', '/guidebook/') : home_url('/guidebook/');
        ob_start(); ?>
        <section class="hw-launch-page hw-launch-page--migrate">
            <h1><?php esc_html_e('Migrate from Royal Road', 'default'); ?></h1>
            <p><?php esc_html_e('Hearthwrite offers certified import with ownership verification — your readers get fair discovery without duplicate-content risk.', 'default'); ?></p>
            <ol>
                <li><?php esc_html_e('Open Studio → Create Story → Import from URL (Royal Road, Scribble Hub, AO3, Wattpad, and other certified adapters).', 'default'); ?></li>
                <li><?php esc_html_e('Verify ownership when prompted (this protects discovery for everyone).', 'default'); ?></li>
                <li><?php esc_html_e('Review chapters, add cover + synopsis, publish when the launch checklist is green.', 'default'); ?></li>
            </ol>
            <p><a class="hw-home-btn" href="<?php echo esc_url($create); ?>"><?php esc_html_e('Start certified import', 'default'); ?></a></p>
            <p><a href="<?php echo esc_url($guide); ?>"><?php esc_html_e('Read the Guidebook import article', 'default'); ?></a></p>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_migrate_rr', 'hw_launch_pages_shortcode_migrate');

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
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_originality', 'hw_launch_pages_shortcode_originality');

if (!function_exists('hw_launch_pages_shortcode_rankings')) {
    function hw_launch_pages_shortcode_rankings() {
        $rankings = function_exists('hw_get_page_url_by_path') ? hw_get_page_url_by_path('collections', '/collections/') : home_url('/collections/');
        ob_start(); ?>
        <section class="hw-launch-page hw-launch-page--methodology">
            <h1><?php esc_html_e('How Rankings Work', 'default'); ?></h1>
            <p><?php esc_html_e('Public boards use snapshot-backed scores rebuilt on a schedule — not live aggregate queries that favor the biggest catalog.', 'default'); ?></p>
            <p><?php esc_html_e('Reader-facing shelves stay simple: Trending, Hidden Gem, and Consistent. Authors see full analytics in Studio.', 'default'); ?></p>
            <p><a href="<?php echo esc_url($rankings); ?>"><?php esc_html_e('Browse collections', 'default'); ?></a></p>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}
add_shortcode('hearthwrite_rankings_methodology', 'hw_launch_pages_shortcode_rankings');
