<?php
/**
 * Front-end branding: drop WordPress/Kadence watermarks from head and footer.
 *
 * Live footer (Kadence 1.5.2) is the theme default
 * `{copyright} {year} {site-title} {theme-credit}`. Kadence replaces
 * `{theme-credit}` with "- WordPress Theme by <a href="https://www.kadencewp.com/">Kadence WP</a>"
 * inside `Kadence\footer_html()` with no content filter. `option()` reads
 * `get_theme_mod('footer_html_content')` and, when that mod is missing or
 * empty, falls back to `kadence_theme_options_defaults`.
 *
 * The public footer is the clay `.foot.cfoot` strip printed by
 * `hw_legal_footer_html()` (W1c lock). This module still strips
 * Kadence/WordPress credits from the Kadence copyright row, which the
 * clay footer CSS hides so that row is not a second footer.
 *
 * This module:
 * - empties the generator tag (HTML head and feeds)
 * - removes oEmbed discovery links so link unfurls use Hearthwrite Open Graph
 * - turns oEmbed responses into type=link (no wp-embedded-content iframe)
 * - strips the Kadence credit from the footer theme mod, the theme default,
 *   and the rendered footer HTML
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_public_branding_strip_credit_text')) {
    /**
     * Remove Kadence/WordPress credit placeholders, links, and phrases.
     *
     * Safe for the footer HTML theme mod (placeholders) and for markup
     * already rendered by Kadence. Leaves a copyright line intact.
     *
     * @param mixed $value
     * @return mixed
     */
    function hw_public_branding_strip_credit_text($value) {
        if (!is_string($value) || $value === '') {
            return $value;
        }

        $value = str_replace('{theme-credit}', '', $value);

        $patterns = [
            // Kadence credit anchor (any quote style, optional www / trailing slash).
            '#<a\b[^>]*\bhref=(["\'])https?://(?:www\.)?kadencewp\.com/?[^"\']*\1[^>]*>.*?</a>#is',
            // Classic "Powered by WordPress" anchor, link text exactly WordPress.
            '#<a\b[^>]*\bhref=(["\'])https?://(?:www\.)?wordpress\.org/?[^"\']*\1[^>]*>\s*WordPress\s*</a>#is',
            '#\s*[-–—|]\s*WordPress Theme by\s*#i',
            '#\s*WordPress Theme by\s*#i',
            '#\s*(?:Made|Built|Powered)\s+(?:by|with)\s+(?:Kadence(?:\s*WP)?|WordPress)\s*#i',
            // "Powered by <a>WordPress</a>" leaves a dangling prefix once the anchor is gone.
            '#\s*(?:Made|Built|Powered)\s+(?:by|with)\s*(?=(?:<|$))#i',
            '#\s*\bKadence\s*WP\b\s*#i',
        ];
        foreach ($patterns as $pattern) {
            $next = preg_replace($pattern, '', $value);
            if (is_string($next)) {
                $value = $next;
            }
        }

        $collapsed = preg_replace('#\s{2,}#', ' ', $value);
        if (is_string($collapsed)) {
            $value = $collapsed;
        }
        $tight = preg_replace('#\s+(</p>)#i', '$1', $value);
        if (is_string($tight)) {
            $value = $tight;
        }

        return trim($value);
    }
}

if (!function_exists('hw_public_branding_footer_html_fallback')) {
    /**
     * Copyright line used when a footer value was only the theme credit.
     *
     * @return string
     */
    function hw_public_branding_footer_html_fallback() {
        return '{copyright} {year} {site-title}';
    }
}

if (!function_exists('hw_public_branding_filter_footer_html_mod')) {
    /**
     * @param mixed $value
     * @return mixed
     */
    function hw_public_branding_filter_footer_html_mod($value) {
        if (!is_string($value) || $value === '') {
            return $value;
        }
        $stripped = hw_public_branding_strip_credit_text($value);
        if (trim($stripped) === '') {
            return hw_public_branding_footer_html_fallback();
        }
        return $stripped;
    }
}

if (!function_exists('hw_public_branding_filter_kadence_defaults')) {
    /**
     * Stop Kadence from restoring {theme-credit} when the theme mod is unset.
     *
     * @param mixed $defaults
     * @return mixed
     */
    function hw_public_branding_filter_kadence_defaults($defaults) {
        if (!is_array($defaults) || !array_key_exists('footer_html_content', $defaults)) {
            return $defaults;
        }
        $current = $defaults['footer_html_content'];
        if (!is_string($current) || $current === '') {
            $defaults['footer_html_content'] = hw_public_branding_footer_html_fallback();
            return $defaults;
        }
        $stripped = hw_public_branding_strip_credit_text($current);
        $defaults['footer_html_content'] = trim($stripped) === ''
            ? hw_public_branding_footer_html_fallback()
            : $stripped;
        return $defaults;
    }
}

if (!function_exists('hw_public_branding_footer_ob_start')) {
    /**
     * Capture Kadence footer HTML. The parent echoes the credit with no filter.
     *
     * @return void
     */
    function hw_public_branding_footer_ob_start() {
        ob_start();
    }
}

if (!function_exists('hw_public_branding_footer_ob_end')) {
    /**
     * Echo footer HTML with the credit removed. Drop the block when nothing remains.
     *
     * @return void
     */
    function hw_public_branding_footer_ob_end() {
        $html = ob_get_clean();
        if (!is_string($html) || $html === '') {
            return;
        }
        $stripped = hw_public_branding_strip_credit_text($html);
        $visible = trim(html_entity_decode(wp_strip_all_tags($stripped), ENT_QUOTES, 'UTF-8'));
        $visible = trim($visible, " \t\n\r\0\x0B-|–—");
        if ($visible === '') {
            return;
        }
        echo $stripped; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Kadence already printed this HTML; we only strip credit phrases.
    }
}

if (!function_exists('hw_public_branding_oembed_response')) {
    /**
     * Prefer a plain link payload over the WordPress embed iframe.
     *
     * Open Graph from HearthWriteSeoTitles stays the preview source once
     * discovery links are removed. This keeps a direct /wp-json/oembed hit
     * from returning wp-embedded-content chrome.
     *
     * @param mixed $data
     * @param mixed $post
     * @param mixed $width
     * @param mixed $height
     * @return mixed
     */
    function hw_public_branding_oembed_response($data, $post, $width, $height) {
        unset($width, $height);
        if (!is_array($data)) {
            return $data;
        }
        $site = function_exists('get_bloginfo') ? (string) get_bloginfo('name', 'display') : '';
        if ($site !== '') {
            $data['provider_name'] = $site;
        }
        $front_id = function_exists('get_option') ? (int) get_option('page_on_front') : 0;
        $post_id = (is_object($post) && isset($post->ID)) ? (int) $post->ID : 0;
        if ($front_id > 0 && $post_id === $front_id && $site !== '') {
            $data['title'] = $site;
        }
        unset($data['html'], $data['width'], $data['height']);
        $data['type'] = 'link';
        return $data;
    }
}

if (!function_exists('hw_public_branding_register')) {
    /**
     * @return void
     */
    function hw_public_branding_register() {
        if (!function_exists('add_filter')) {
            return;
        }

        add_filter('the_generator', '__return_empty_string', 20);
        remove_action('wp_head', 'wp_generator');
        remove_action('wp_head', 'wp_oembed_add_discovery_links');
        remove_action('wp_head', 'wp_shortlink_wp_head');
        remove_action('wp_head', 'rsd_link');
        remove_action('wp_head', 'wlwmanifest_link');
        remove_action('template_redirect', 'wp_shortlink_header', 11);
        // After priority-0 callbacks that re-add these, and before the default priority-10 print.
        add_action('wp_head', static function () {
            remove_action('wp_head', 'wp_generator');
            remove_action('wp_head', 'wp_oembed_add_discovery_links');
            remove_action('wp_head', 'wp_shortlink_wp_head');
        }, 1);

        add_filter('oembed_response_data', 'hw_public_branding_oembed_response', 20, 4);

        add_filter('theme_mod_footer_html_content', 'hw_public_branding_filter_footer_html_mod', 20);
        add_filter('kadence_theme_options_defaults', 'hw_public_branding_filter_kadence_defaults', 20);

        add_action('kadence_footer_html', 'hw_public_branding_footer_ob_start', 0);
        add_action('kadence_footer_html', 'hw_public_branding_footer_ob_end', 20);

        add_action('wp', 'hw_public_branding_skip_kadence_header', 20);
        add_filter('kadence_css_files', 'hw_public_branding_trim_kadence_css_files');
        add_action('wp_enqueue_scripts', 'hw_public_branding_trim_kadence_styles', 100);

        add_filter('get_site_icon_url', 'hw_public_branding_filter_site_icon_url', 10, 2);
        add_action('wp_head', 'hw_public_branding_print_favicon_svg', 2);
        add_action('admin_head', 'hw_public_branding_print_favicon_svg', 2);
        add_action('login_head', 'hw_public_branding_print_favicon_svg', 2);
    }
}

if (!function_exists('hw_public_branding_ember_icon_url')) {
    /**
     * Resolve a bundled HearthWrite ember favicon/PWA asset URL.
     *
     * @param string $filename
     * @return string
     */
    function hw_public_branding_ember_icon_url($filename) {
        $rel = '/assets/hw-icons/' . ltrim((string) $filename, '/');
        $path = get_stylesheet_directory() . $rel;
        if (!is_readable($path)) {
            return '';
        }
        $ver = (string) @filemtime($path);
        $url = get_stylesheet_directory_uri() . $rel;
        return $ver !== '' ? add_query_arg('ver', $ver, $url) : $url;
    }
}

if (!function_exists('hw_public_branding_filter_site_icon_url')) {
    /**
     * Replace WordPress's default W favicon with the HearthWrite ember icon
     * whenever no custom Site Icon has been uploaded in Customizer.
     *
     * @param string $url
     * @param int    $size
     * @return string
     */
    function hw_public_branding_filter_site_icon_url($url, $size = 512) {
        if (is_string($url) && $url !== '') {
            return $url;
        }
        $size = (int) $size;
        if ($size <= 32) {
            $file = 'hearthwrite-ember-32.png';
        } elseif ($size <= 180) {
            $file = 'hearthwrite-ember-180.png';
        } elseif ($size <= 192) {
            $file = 'hearthwrite-ember-192.png';
        } else {
            $file = 'hearthwrite-ember-512.png';
        }
        return hw_public_branding_ember_icon_url($file);
    }
}

if (!function_exists('hw_public_branding_print_favicon_svg')) {
    /**
     * Emit crisp SVG favicon in head when using the default HearthWrite ember icon.
     *
     * @return void
     */
    function hw_public_branding_print_favicon_svg() {
        if ((int) get_option('site_icon') > 0) {
            return;
        }
        $svg = hw_public_branding_ember_icon_url('hearthwrite-ember.svg');
        if ($svg !== '') {
            echo '<link rel="icon" type="image/svg+xml" href="' . esc_url($svg) . '" />' . "\n";
        }
    }
}

if (!function_exists('hw_public_branding_skip_kadence_header')) {
    /**
     * HearthWrite paints the nav on kadence_before_header. Kadence #masthead
     * stays only where that nav is filtered off (story focus).
     *
     * @return void
     */
    function hw_public_branding_skip_kadence_header() {
        if (is_admin() || !function_exists('hw_global_nav_should_render') || !hw_global_nav_should_render()) {
            return;
        }
        remove_action('kadence_header', 'Kadence\header_markup');
    }
}

if (!function_exists('hw_public_branding_trim_kadence_css_files')) {
    /**
     * Drop Kadence stylesheets that the HearthWrite chrome does not use.
     * Footer CSS stays registered so the colophon template can call print_styles
     * without a doing-it-wrong notice; it is deregistered before it prints.
     *
     * @param mixed $files
     * @return mixed
     */
    function hw_public_branding_trim_kadence_css_files($files) {
        if (!is_array($files) || is_admin()) {
            return $files;
        }
        if (function_exists('hw_global_nav_should_render') && hw_global_nav_should_render()) {
            unset($files['kadence-header']);
        }
        // Related-post carousel is the only Splide markup, and only on posts.
        if (!is_singular('post')) {
            unset($files['kad-splide']);
        }
        return $files;
    }
}

if (!function_exists('hw_public_branding_trim_kadence_styles')) {
    /**
     * Rank Math compat CSS and Kadence footer.css never paint the clay footer.
     * Clay layout lives in HearthWriteLegal.css (#colophon stays in the markup).
     *
     * @return void
     */
    function hw_public_branding_trim_kadence_styles() {
        if (is_admin()) {
            return;
        }
        wp_dequeue_style('kadence-rankmath');
        wp_deregister_style('kadence-rankmath');
        wp_dequeue_style('kadence-footer');
        wp_deregister_style('kadence-footer');
        if (function_exists('hw_global_nav_should_render') && hw_global_nav_should_render()) {
            wp_dequeue_style('kadence-header');
            wp_deregister_style('kadence-header');
        }
        if (!is_singular('post')) {
            wp_dequeue_style('kad-splide');
            wp_deregister_style('kad-splide');
        }
    }
}

hw_public_branding_register();
