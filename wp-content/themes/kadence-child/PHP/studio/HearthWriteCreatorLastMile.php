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
     * Read-only legacy fallback map for stories that stored stubbed volumes in story meta.
     *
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

if (!function_exists('hw_story_resolve_volume_stub_info')) {
    /**
     * Resolve stub info for a story/volume from HearthWriteStubbedVolumes (`hw_volume_stub_info`)
     * as the single source of truth, with read-only fallback to legacy `hw_story_stubbed_volumes` meta.
     *
     * Accepts `$volume_id === 0` (any stubbed volume in the story), a real `story_volume` post ID,
     * or a 1-based `volume_number` matching a `story_volume` post of `$story_id`.
     *
     * @return array{stubbed:bool,store_url:string,store_label:string}
     */
    function hw_story_resolve_volume_stub_info(int $story_id, int $volume_id): array {
        $none = ['stubbed' => false, 'store_url' => '', 'store_label' => ''];

        if (function_exists('hw_volume_stub_info')) {
            if ($volume_id > 0 && function_exists('get_post_type') && get_post_type($volume_id) === 'story_volume') {
                $info = hw_volume_stub_info($volume_id);
                if (!empty($info['stubbed'])) {
                    return [
                        'stubbed' => true,
                        'store_url' => (string) ($info['store_url'] ?? ''),
                        'store_label' => (string) ($info['store_label'] ?? ''),
                    ];
                }
            }

            if ($story_id > 0 && function_exists('hw_story_get_volumes')) {
                $volumes = hw_story_get_volumes($story_id, ['publish', 'draft', 'pending', 'private']);
                foreach ($volumes as $vol) {
                    $vid = (int) ($vol['id'] ?? 0);
                    $vnum = (int) ($vol['number'] ?? 0);
                    if ($vid <= 0) {
                        continue;
                    }
                    if ($volume_id !== 0 && $vid !== $volume_id && $vnum !== $volume_id) {
                        continue;
                    }
                    $info = hw_volume_stub_info($vid);
                    if (!empty($info['stubbed'])) {
                        return [
                            'stubbed' => true,
                            'store_url' => (string) ($info['store_url'] ?? ''),
                            'store_label' => (string) ($info['store_label'] ?? ''),
                        ];
                    }
                }
            }
        }

        // Read-only fallback for legacy story-level meta written prior to unification.
        $map = hw_story_volume_stub_map($story_id);
        if ($volume_id === 0) {
            foreach ($map as $row) {
                if (is_array($row) && !empty($row['stubbed'])) {
                    return [
                        'stubbed' => true,
                        'store_url' => (string) ($row['retail_url'] ?? ''),
                        'store_label' => '',
                    ];
                }
            }
            return $none;
        }
        if (!empty($map[$volume_id]['stubbed'])) {
            return [
                'stubbed' => true,
                'store_url' => (string) ($map[$volume_id]['retail_url'] ?? ''),
                'store_label' => '',
            ];
        }
        return $none;
    }
}

if (!function_exists('hw_story_is_volume_stubbed')) {
    function hw_story_is_volume_stubbed(int $story_id, int $volume_id): bool {
        $info = hw_story_resolve_volume_stub_info($story_id, $volume_id);
        return !empty($info['stubbed']);
    }
}

if (!function_exists('hw_story_toc_stub_badge_html')) {
    function hw_story_toc_stub_badge_html(int $story_id, int $volume_id): string {
        $info = hw_story_resolve_volume_stub_info($story_id, $volume_id);
        if (empty($info['stubbed'])) {
            return '';
        }
        $url = (string) ($info['store_url'] ?? '');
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

if (!function_exists('hw_author_build_subscribers_csv')) {
    /**
     * Build the opt-in subscriber CSV for an author from deduplicated `hw_reader_interactions`
     * (`interaction_type = 'follow'`) across all of the author's stories.
     *
     * Email is included ONLY for followers who explicitly opted in via `hw_allow_author_email_export === '1'`.
     *
     * @return array{csv:string,count:int,rows:list<array{0:string,1:string,2:string,3:string}>}
     */
    function hw_author_build_subscribers_csv(int $author_id): array {
        $rows = [['user_id', 'display_name', 'email', 'digest_cadence']];
        if ($author_id <= 0) {
            return ['csv' => '"user_id","display_name","email","digest_cadence"', 'count' => 0, 'rows' => $rows];
        }

        global $wpdb;
        $story_ids = function_exists('get_posts') ? get_posts([
            'post_type' => 'story',
            'author' => $author_id,
            'post_status' => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => 500,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]) : [];
        $story_ids = array_values(array_unique(array_filter(array_map('absint', (array) $story_ids))));

        if ($story_ids !== [] && is_object($wpdb)) {
            $inter_table = function_exists('hw_table_name')
                ? hw_table_name('hw_reader_interactions')
                : ($wpdb->prefix . 'hw_reader_interactions');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $inter_table)) === $inter_table) {
                $in = implode(',', array_fill(0, count($story_ids), '%d'));
                $params = array_merge([$inter_table], $story_ids, [$wpdb->esc_like('user_') . '%']);
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                $reader_keys = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT reader_key FROM %i
                     WHERE interaction_type = 'follow' AND story_id IN ({$in}) AND reader_key LIKE %s
                     LIMIT 5000",
                    $params
                ));
                // phpcs:enable
                $seen_uids = [];
                if (is_array($reader_keys)) {
                    foreach ($reader_keys as $rk) {
                        $fid = absint(substr((string) $rk, 5));
                        if ($fid <= 0 || $fid === $author_id || isset($seen_uids[$fid])) {
                            continue;
                        }
                        $seen_uids[$fid] = true;
                        $u = get_userdata($fid);
                        if (!$u) {
                            continue;
                        }
                        $cad = function_exists('hw_digest_user_cadence')
                            ? hw_digest_user_cadence($fid)
                            : sanitize_key((string) get_user_meta($fid, 'hw_email_chapter_digest', true));
                        if (!in_array($cad, ['off', 'daily', 'weekly'], true)) {
                            $cad = 'off';
                        }
                        $opt_in = (string) get_user_meta($fid, 'hw_allow_author_email_export', true) === '1';
                        $email = $opt_in ? sanitize_email((string) $u->user_email) : '';
                        $rows[] = [(string) $u->ID, (string) $u->display_name, $email, $cad];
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
        return [
            'csv' => implode("\n", $lines),
            'count' => count($rows) - 1,
            'rows' => $rows,
        ];
    }
}

if (function_exists('add_action')) {
    add_action('wp_ajax_hw_author_export_subscribers_csv', static function () {
        check_ajax_referer('hw_author_dash_nonce', 'nonce');
        $uid = get_current_user_id();
        if ($uid <= 0) {
            wp_send_json_error(['message' => __('Sign in required.', 'default')], 401);
        }
        $result = hw_author_build_subscribers_csv($uid);
        wp_send_json_success([
            'csv' => $result['csv'],
            'count' => $result['count'],
            'filename' => 'hearthwrite-subscribers-' . gmdate('Ymd') . '.csv',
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
