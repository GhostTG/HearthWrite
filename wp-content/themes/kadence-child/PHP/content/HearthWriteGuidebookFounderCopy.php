<?php
/**
 * Founder copy for "What Is HearthWrite?" (December 2026).
 *
 * Publishes the new seed body for that one article on sites that already
 * stored an earlier shipped copy. Hash-guarded like hw_guidebook_migrate_v14():
 * the stored body is replaced only when it still matches a previously shipped
 * version. Edited articles, other slugs, titles, and metadata are untouched.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_guidebook_migrate_founder_copy')) {
    /**
     * @return string One of: updated, already-current, skipped-changed, missing, error.
     */
    function hw_guidebook_migrate_founder_copy(): string {
        // SHA-256 of previously shipped bodies, CRLF normalized to LF, with the
        // site root (http or https) replaced by https://hw-seed.invalid/.
        $baselines = [
            // Current seed copy, as stored locally (topic permalinks).
            '6aa76822de0253e0748fe9316e4edb967a37b987ea6649655b67d8f08cb6ad64',
            // Live copy seeded 2026-09-26, when topic links fell back to the Guidebook hub.
            'b9c7dd7609f317133816e5cd0798cbfc806b025d465c48a9fbba812257f1c6fe',
        ];
        if (!post_type_exists(HW_GUIDE_CPT) || !function_exists('hw_guidebook_seed_defs')) {
            return 'error';
        }
        $root = home_url('/');
        $marker = 'https://hw-seed.invalid/';
        if (!$root || $root === $marker) {
            return 'error';
        }
        $defs = array_column(hw_guidebook_seed_defs(), null, 'slug');
        if (!isset($defs['what-is-hearthwrite']['body'])) {
            return 'error';
        }
        $new_body = (string) $defs['what-is-hearthwrite']['body'];
        $post = get_page_by_path('what-is-hearthwrite', OBJECT, HW_GUIDE_CPT);
        if (!$post instanceof WP_Post || $post->post_status !== 'publish') {
            return 'missing';
        }
        $stored = str_replace("\r\n", "\n", (string) $post->post_content);
        if ($stored === str_replace("\r\n", "\n", $new_body)) {
            return 'already-current';
        }
        $roots = array_unique([$root, set_url_scheme($root, 'http'), set_url_scheme($root, 'https')]);
        $fingerprint = hash('sha256', str_replace($roots, $marker, $stored));
        if (!in_array($fingerprint, $baselines, true)) {
            return 'skipped-changed';
        }
        $result = wp_update_post(wp_slash([
            'ID' => $post->ID,
            'post_content' => $new_body,
        ]), true);
        if (is_wp_error($result) || !$result) {
            return 'error';
        }
        clean_post_cache($post->ID);
        $after = get_post($post->ID);
        return $after instanceof WP_Post && (string) $after->post_content === $new_body ? 'updated' : 'error';
    }
}

// Once per site, on an admin visit. A write error leaves it pending for the next visit.
add_action('admin_init', static function () {
    if (!current_user_can('manage_options') || get_option('hw_guidebook_founder_copy_migrated') === '1') {
        return;
    }
    if (function_exists('hw_guidebook_load_seed')) {
        hw_guidebook_load_seed();
    }
    $status = hw_guidebook_migrate_founder_copy();
    if ($status !== 'error') {
        update_option('hw_guidebook_founder_copy_migrated', '1', false);
    }
}, 31);
