<?php
/**
 * Reader onboarding gate: saved genre preferences, the preview hatch,
 * and the full-page Welcome flow (markup lives in the render file).
 *
 * @see docs/social-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

$hw_reader_onboarding_render = function_exists('kchw_hw_resolve_php_path')
    ? kchw_hw_resolve_php_path('HearthWriteReaderOnboardingRender.php')
    : dirname(__DIR__) . '/story-reader/HearthWriteReaderOnboardingRender.php';
if (is_readable($hw_reader_onboarding_render)) {
    require_once $hw_reader_onboarding_render;
}

if (!function_exists('hw_profile_reader_genre_prefs')) {
    /**
     * Saved genre slugs for this reader.
     *
     * @param int $user_id
     * @return list<string>
     */
    function hw_profile_reader_genre_prefs(int $user_id): array {
        $raw = get_user_meta((int) $user_id, 'hw_reader_genre_prefs', true);
        if (!is_array($raw)) {
            return [];
        }
        $slugs = [];
        foreach ($raw as $slug) {
            $key = sanitize_key((string) $slug);
            if ($key !== '') {
                $slugs[] = $key;
            }
        }
        return $slugs;
    }
}

if (!function_exists('hw_profile_genre_onboarding_force_preview')) {
    /**
     * Allow the self-profile onboarding page after prefs are saved.
     *
     * @param int $user_id
     */
    function hw_profile_genre_onboarding_force_preview(int $user_id = 0): bool {
        if ((int) get_current_user_id() !== (int) $user_id || (int) $user_id <= 0) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable self-preview query argument.
        if (!isset($_GET['hw_genre_onboard'])) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable self-preview query argument.
        $flag = sanitize_key(wp_unslash((string) $_GET['hw_genre_onboard']));
        return $flag === '1' || $flag === 'preview';
    }
}

if (!function_exists('hw_profile_genre_onboarding_dismissed')) {
    /**
     * Skip for now reveals the profile for this request only.
     */
    function hw_profile_genre_onboarding_dismissed(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable dismissal query argument.
        if (!isset($_GET['hw_genre_onboard'])) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable dismissal query argument.
        $flag = sanitize_key(wp_unslash((string) $_GET['hw_genre_onboard']));
        return $flag === 'skip' || $flag === '0';
    }
}

if (!function_exists('hw_profile_genre_onboarding_step')) {
    /**
     * Step rendered for this request. `hw_reader_step` is 1–4.
     */
    function hw_profile_genre_onboarding_step(): int {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shareable step query argument.
        $raw = isset($_GET['hw_reader_step']) ? absint(wp_unslash($_GET['hw_reader_step'])) : 1;
        if ($raw < 1 || $raw > 4) {
            return 1;
        }
        return $raw;
    }
}

if (!function_exists('hw_profile_genre_onboarding_should_show')) {
    /**
     * Self viewer who has not saved genres, or who opened the preview URL.
     *
     * @param int $user_id
     */
    function hw_profile_genre_onboarding_should_show(int $user_id): bool {
        if ((int) get_current_user_id() !== $user_id || $user_id <= 0) {
            return false;
        }
        if (hw_profile_genre_onboarding_dismissed()) {
            return false;
        }
        if (hw_profile_genre_onboarding_force_preview($user_id)) {
            return true;
        }
        return count(hw_profile_reader_genre_prefs($user_id)) === 0;
    }
}

if (!function_exists('hw_profile_render_genre_onboarding')) {
    /**
     * Full-page reader onboarding. Empty when there is nothing to pick.
     *
     * @param int $user_id
     */
    function hw_profile_render_genre_onboarding(int $user_id): string {
        if ((int) get_current_user_id() !== $user_id || $user_id <= 0) {
            return '';
        }
        if (!function_exists('hw_reader_onboarding_render')) {
            return '';
        }
        return hw_reader_onboarding_render($user_id, hw_profile_genre_onboarding_step());
    }
}

add_action('wp_enqueue_scripts', static function (): void {
    if (!function_exists('hw_profile_is_page') || !hw_profile_is_page()) {
        return;
    }
    $viewed = function_exists('hw_profile_resolve_user_id') ? hw_profile_resolve_user_id() : (int) get_current_user_id();
    if ($viewed <= 0 || !hw_profile_genre_onboarding_should_show($viewed)) {
        return;
    }
    if (!function_exists('hw_reader_onboarding_genre_tiles') || !hw_reader_onboarding_genre_tiles()) {
        return;
    }
    $dir = get_stylesheet_directory();
    $uri = get_stylesheet_directory_uri();
    $deps = [];
    $write_css = trailingslashit($dir) . 'CSS/HearthWriteAuthorDashboardCreateStory.css';
    if (is_readable($write_css)) {
        wp_enqueue_style(
            'kchw-hw-author-dashboard-create-story',
            trailingslashit($uri) . 'CSS/HearthWriteAuthorDashboardCreateStory.css',
            [],
            (string) filemtime($write_css)
        );
        $deps[] = 'kchw-hw-author-dashboard-create-story';
    }
    $css = trailingslashit($dir) . 'CSS/HearthWriteReaderOnboarding.css';
    if (is_readable($css)) {
        wp_enqueue_style(
            'hw-reader-onboarding',
            trailingslashit($uri) . 'CSS/HearthWriteReaderOnboarding.css',
            $deps,
            (string) filemtime($css)
        );
    }
    $js = trailingslashit($dir) . 'JS/HearthWriteReaderOnboarding.js';
    if (is_readable($js)) {
        wp_enqueue_script(
            'hw-reader-onboarding',
            trailingslashit($uri) . 'JS/HearthWriteReaderOnboarding.js',
            [],
            (string) filemtime($js),
            true
        );
    }
}, 46);
