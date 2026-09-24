<?php
/**
 * Story-page ad placement mock (QA only).
 *
 * Activate: singular story + ?hw_story_ads_mock=1
 * Allowed for administrators, or any logged-in user when WP_DEBUG.
 *
 * Explores immersion-preserving slots; not production inventory.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_ads_mock_allowed')) {
    function hw_story_ads_mock_allowed() {
        if (!isset($_GET['hw_story_ads_mock'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return false;
        }
        $flag = sanitize_key((string) wp_unslash($_GET['hw_story_ads_mock'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!in_array($flag, ['1', 'true', 'yes'], true)) {
            return false;
        }
        if (current_user_can('manage_options')) {
            return true;
        }
        return (defined('WP_DEBUG') && WP_DEBUG && is_user_logged_in());
    }
}

if (!function_exists('hw_story_ads_mock_active')) {
    function hw_story_ads_mock_active() {
        return is_singular('story') && hw_story_ads_mock_allowed();
    }
}

if (!function_exists('hw_story_ads_mock_body_class')) {
    function hw_story_ads_mock_body_class($classes) {
        if (hw_story_ads_mock_active()) {
            $classes[] = 'hw-story-ads-mock';
        }
        return $classes;
    }
}
add_filter('body_class', 'hw_story_ads_mock_body_class');

if (!function_exists('hw_story_ads_mock_enqueue')) {
    function hw_story_ads_mock_enqueue() {
        if (!hw_story_ads_mock_active()) {
            return;
        }
        $dir = get_stylesheet_directory();
        $uri = get_stylesheet_directory_uri();
        $css = $dir . '/CSS/HearthWriteStoryAdsMock.css';
        $js = $dir . '/JS/HearthWriteStoryAdsMock.js';
        if (is_readable($css)) {
            wp_enqueue_style(
                'hw-story-ads-mock',
                $uri . '/CSS/HearthWriteStoryAdsMock.css',
                ['kchw-hw-story-page'],
                (string) filemtime($css)
            );
        }
        if (is_readable($js)) {
            wp_enqueue_script(
                'hw-story-ads-mock',
                $uri . '/JS/HearthWriteStoryAdsMock.js',
                [],
                (string) filemtime($js),
                true
            );
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_story_ads_mock_enqueue', 60);
