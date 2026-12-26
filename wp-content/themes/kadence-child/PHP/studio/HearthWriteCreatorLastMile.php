<?php
/**
 * Wave 3C — Last-Mile Creator UIs:
 * - KU Stubbed Volumes (author toggle + Story TOC badge)
 * - Hearth Recs / Author Swaps Studio UI
 * - Mailing List CSV Export, Reader Digest Cadence & Announcement Composer
 *   (real email dispatch strictly gated by site option 'hw_creator_email_dispatch_enabled', default '0')
 * - Interactive Chapter Atlas Map Embeds (spoiler-safe pre/post chapter note card)
 *
 * Communities intentionally remains hidden per owner decision.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_creator_email_dispatch_enabled')) {
    function hw_creator_email_dispatch_enabled(): bool {
        return function_exists('get_option') && (string) get_option('hw_creator_email_dispatch_enabled', '0') === '1';
    }
}

if (!function_exists('hw_story_volume_stub_map')) {
    /**
     * @return array<int,array{stubbed:bool,retail_url:string,updated_at:string}>
     */
    function hw_story_volume_stub_map(int $story_id): array {
        if ($story_id <= 0 || !function_exists('get_post_meta')) {
            return [];
        }
        $raw = get_post_meta($story_id, 'hw_story_stubbed_volumes', true);
        return is_array($raw) ? $raw : [];
    }
}

if (!function_exists('hw_story_is_volume_stubbed')) {
    function hw_story_is_volume_stubbed(int $story_id, int $volume_id): bool {
        $map = hw_story_volume_stub_map($story_id);
        return !empty($map[$volume_id]['stubbed']);
    }
}

if (!function_exists('hw_story_toc_stub_badge_html')) {
    function hw_story_toc_stub_badge_html(int $story_id, int $volume_id): string {
        $map = hw_story_volume_stub_map($story_id);
        if ($volume_id === 0) {
            $entry = null;
            foreach ($map as $row) {
                if (is_array($row) && !empty($row['stubbed'])) {
                    $entry = $row;
                    break;
                }
            }
            if ($entry === null) {
                return '';
            }
            $url = (string) ($entry['retail_url'] ?? '');
        } else {
            if (empty($map[$volume_id]['stubbed'])) {
                return '';
            }
            $url = (string) ($map[$volume_id]['retail_url'] ?? '');
        }
        $label = function_exists('__') ? __('In stores', 'default') : 'In stores';
        if ($url !== '' && function_exists('esc_url') && function_exists('esc_html')) {
            return '<a class="hw-membership-widget__badge" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($label) . '</a>';
        }
        $safe = function_exists('esc_html') ? esc_html($label) : htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        return '<span class="hw-membership-widget__badge">' . $safe . '</span>';
    }
}

if (!function_exists('hw_reader_sanitize_digest_cadence')) {
    function hw_reader_sanitize_digest_cadence(string $raw): string {
        $v = strtolower(trim($raw));
        return in_array($v, ['off', 'weekly', 'instant'], true) ? $v : 'weekly';
    }
}

if (!function_exists('hw_chapter_render_atlas_map_card')) {
    /**
     * Render a spoiler-safe Reader Atlas map embed card for chapter pre/post notes.
     */
    function hw_chapter_render_atlas_map_card(int $chapter_id, string $position = 'pre'): string {
        if ($chapter_id <= 0 || !function_exists('get_post_meta')) {
            return '';
        }
        $map_id = absint(get_post_meta($chapter_id, 'hw_chapter_atlas_map_id', true));
        $pos = (string) get_post_meta($chapter_id, 'hw_chapter_atlas_map_pos', true);
        if ($map_id <= 0 || $pos !== $position) {
            return '';
        }
        $caption = (string) get_post_meta($chapter_id, 'hw_chapter_atlas_map_caption', true);
        $story_id = absint(get_post_meta($chapter_id, 'story_id', true));
        $atlas_url = $story_id > 0 ? add_query_arg(['atlas_map' => $map_id], (string) get_permalink($story_id)) : '#';
        return '<aside class="hw-membership-widget lib-slab" data-hw-chapter-atlas-embed="' . esc_attr((string) $map_id) . '">'
            . '<div class="hw-membership-widget__head">'
            . '<strong class="hw-membership-widget__title">' . esc_html__('Interactive Reader Atlas Map', 'default') . '</strong>'
            . '<span class="hw-membership-widget__badge">' . esc_html__('Spoiler-safe', 'default') . '</span>'
            . '</div>'
            . ($caption !== '' ? '<p class="hw-membership-widget__perk">' . esc_html($caption) . '</p>' : '')
            . '<div class="hw-membership-widget__actions">'
            . '<a class="cbtn sm" href="' . esc_url($atlas_url) . '">' . esc_html__('Open Atlas Map', 'default') . '</a>'
            . '</div></aside>';
    }
}

if (!function_exists('hw_creator_build_crosspost_html')) {
    /**
     * Pure helper: build clean RR/SH cross-post HTML with an Interactive Reader Atlas Callout.
     */
    function hw_creator_build_crosspost_html(string $story_title, string $story_url, string $chapter_title, string $chapter_html): string {
        $safe_title = htmlspecialchars($story_title, ENT_QUOTES, 'UTF-8');
        $safe_ch = htmlspecialchars($chapter_title, ENT_QUOTES, 'UTF-8');
        $safe_url = htmlspecialchars($story_url, ENT_QUOTES, 'UTF-8');
        $callout = '<hr><p><strong>Explore the Interactive Reader Atlas for ' . $safe_title . ':</strong> '
            . '<a href="' . $safe_url . '">Read with spoiler-safe maps &amp; story bible on HearthWrite</a>.</p>';
        return '<h3>' . $safe_ch . '</h3>' . "
" . trim($chapter_html) . "
" . $callout;
    }
}

if (function_exists('add_action')) {
    add_action('wp_ajax_hw_story_set_volume_stub', static function () {
        check_ajax_referer('hw_author_dash_nonce', 'nonce');
        $uid = get_current_user_id();
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        $vol = isset($_POST['volume_id']) ? max(1, min(99, absint($_POST['volume_id']))) : 1;
        $stubbed = !empty($_POST['stubbed']);
        $retail_url = isset($_POST['retail_url']) ? esc_url_raw(wp_unslash((string) $_POST['retail_url'])) : '';
        if ($uid <= 0 || $story_id <= 0 || (int) get_post_field('post_author', $story_id) !== $uid) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }
        $map = hw_story_volume_stub_map($story_id);
        $map[$vol] = [
            'stubbed' => $stubbed,
            'retail_url' => $retail_url,
            'updated_at' => current_time('mysql'),
        ];
        update_post_meta($story_id, 'hw_story_stubbed_volumes', $map);
        wp_send_json_success(['volume_id' => $vol, 'stubbed' => $stubbed, 'retail_url' => $retail_url]);
    });

    add_action('wp_ajax_hw_reader_set_digest_cadence', static function () {
        check_ajax_referer('hw_settings_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        $raw = isset($_POST['cadence']) ? sanitize_key(wp_unslash((string) $_POST['cadence'])) : 'weekly';
        $cadence = hw_reader_sanitize_digest_cadence($raw);
        update_user_meta($uid, 'hw_digest_cadence', $cadence);
        wp_send_json_success(['cadence' => $cadence]);
    });

    add_action('wp_ajax_hw_author_export_subscribers_csv', static function () {
        check_ajax_referer('hw_author_dash_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        global $wpdb;
        $rows = [['user_id', 'display_name', 'digest_cadence']];
        if (is_object($wpdb) && function_exists('hw_table_name')) {
            $follows = hw_table_name('hw_author_follows');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $follows)) === $follows) {
                $ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT follower_id FROM %i WHERE author_id = %d LIMIT 5000",
                    $follows,
                    $uid
                ));
                if (is_array($ids)) {
                    foreach ($ids as $fid) {
                        $u = get_userdata((int) $fid);
                        if (!$u) {
                            continue;
                        }
                        $cad = hw_reader_sanitize_digest_cadence((string) get_user_meta((int) $fid, 'hw_digest_cadence', true));
                        if ($cad === 'off') {
                            continue;
                        }
                        $rows[] = [(string) $u->ID, (string) $u->display_name, $cad];
                    }
                }
            }
        }
        $lines = [];
        foreach ($rows as $r) {
            $lines[] = implode(',', array_map(static function (string $cell): string {
                return '"' . str_replace('"', '""', $cell) . '"';
            }, $r));
        }
        wp_send_json_success(['csv' => implode("
", $lines), 'count' => count($rows) - 1]);
    });

    add_action('wp_ajax_hw_author_send_announcement', static function () {
        check_ajax_referer('hw_author_dash_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        $subject = isset($_POST['subject']) ? sanitize_text_field(wp_unslash((string) $_POST['subject'])) : '';
        $body = isset($_POST['body']) ? sanitize_textarea_field(wp_unslash((string) $_POST['body'])) : '';
        if ($subject === '' || $body === '') {
            wp_send_json_error(['message' => __('Subject and message are required.', 'default')], 400);
        }
        $queue = get_user_meta($uid, 'hw_author_announcements_log', true);
        $queue = is_array($queue) ? $queue : [];
        $dispatched = hw_creator_email_dispatch_enabled();
        $queue[] = [
            'subject' => $subject,
            'body' => $body,
            'dispatched' => $dispatched,
            'created_at' => current_time('mysql'),
        ];
        update_user_meta($uid, 'hw_author_announcements_log', array_slice($queue, -20));
        wp_send_json_success([
            'dispatched' => $dispatched,
            'message' => $dispatched
                ? __('Announcement queued for subscriber email delivery.', 'default')
                : __('Announcement saved as draft (site email dispatch is currently off).', 'default'),
        ]);
    });

    add_action('wp_ajax_hw_chapter_set_atlas_map', static function () {
        check_ajax_referer('hw_author_dash_nonce', 'nonce');
        $uid = get_current_user_id();
        $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
        $map_id = isset($_POST['map_id']) ? absint($_POST['map_id']) : 0;
        $pos = isset($_POST['position']) ? sanitize_key(wp_unslash((string) $_POST['position'])) : 'pre';
        $pos = in_array($pos, ['pre', 'post'], true) ? $pos : 'pre';
        $caption = isset($_POST['caption']) ? sanitize_text_field(wp_unslash((string) $_POST['caption'])) : '';
        if ($uid <= 0 || $chapter_id <= 0 || (int) get_post_field('post_author', $chapter_id) !== $uid) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }
        update_post_meta($chapter_id, 'hw_chapter_atlas_map_id', $map_id);
        update_post_meta($chapter_id, 'hw_chapter_atlas_map_pos', $pos);
        update_post_meta($chapter_id, 'hw_chapter_atlas_map_caption', $caption);
        $spoiler_safe = !empty($_POST['spoiler_safe']);
        update_post_meta($chapter_id, 'hw_chapter_atlas_map', [
            'map_id' => $map_id,
            'spoiler_safe' => $spoiler_safe,
            'updated_at' => current_time('mysql'),
        ]);
        wp_send_json_success(['chapter_id' => $chapter_id, 'map_id' => $map_id, 'position' => $pos]);
    });
}
