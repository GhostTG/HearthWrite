<?php
/**
 * Chapter-reader ad placement mock (QA only).
 *
 * Activate: singular chapter + ?hw_reader_ads_mock=1
 * Allowed for administrators, or any logged-in user when WP_DEBUG.
 *
 * Explores immersion-preserving slots (transitions / post-chapter);
 * never injects mid-paragraph. Not production inventory.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_reader_ads_mock_allowed')) {
    /**
     * Whether the request may view the reader ads mock.
     *
     * @return bool
     */
    function hw_reader_ads_mock_allowed() {
        if (!isset($_GET['hw_reader_ads_mock'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return false;
        }
        $flag = sanitize_key((string) wp_unslash($_GET['hw_reader_ads_mock'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!in_array($flag, ['1', 'true', 'yes'], true)) {
            return false;
        }
        if (current_user_can('manage_options')) {
            return true;
        }
        return (defined('WP_DEBUG') && WP_DEBUG && is_user_logged_in());
    }
}

if (!function_exists('hw_reader_ads_mock_active')) {
    /**
     * @return bool
     */
    function hw_reader_ads_mock_active() {
        return is_singular('chapter') && hw_reader_ads_mock_allowed();
    }
}

if (!function_exists('hw_reader_ads_mock_body_class')) {
    /**
     * @param string[] $classes
     * @return string[]
     */
    function hw_reader_ads_mock_body_class($classes) {
        if (hw_reader_ads_mock_active()) {
            $classes[] = 'hw-reader-ads-mock';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_reader_ads_mock_body_class');

if (!function_exists('hw_reader_ads_mock_enqueue')) {
    /**
     * Enqueue reader ads mock assets on gated chapter pages.
     *
     * @return void
     */
    function hw_reader_ads_mock_enqueue() {
        if (!hw_reader_ads_mock_active()) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = $dir . '/CSS/HearthWriteReaderAdsMock.css';
        $js = $dir . '/JS/HearthWriteReaderAdsMock.js';
        $deps = [];
        if (wp_style_is('kchw-hw-chapter-reader', 'registered') || wp_style_is('kchw-hw-chapter-reader', 'enqueued')) {
            $deps[] = 'kchw-hw-chapter-reader';
        }
        if (is_readable($css)) {
            wp_enqueue_style(
                'hw-reader-ads-mock',
                $uri . '/CSS/HearthWriteReaderAdsMock.css',
                $deps,
                (string) filemtime($css)
            );
        }
        if (is_readable($js)) {
            $js_deps = [];
            if (wp_script_is('kchw-hw-chapter-reader', 'registered') || wp_script_is('kchw-hw-chapter-reader', 'enqueued')) {
                $js_deps[] = 'kchw-hw-chapter-reader';
            }
            wp_enqueue_script(
                'hw-reader-ads-mock',
                $uri . '/JS/HearthWriteReaderAdsMock.js',
                $js_deps,
                (string) filemtime($js),
                true
            );
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_reader_ads_mock_enqueue', 60);
