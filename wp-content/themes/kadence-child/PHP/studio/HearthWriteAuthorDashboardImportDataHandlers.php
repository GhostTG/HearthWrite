<?php
/**
 * Split module from HearthWriteAuthorDashboardImportData.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ─── One-Click "Sync New Chapters" for Verified URL Imports ──────── */

if (!function_exists('hw_import_ajax_sync_new_chapters')) {
    /**
     * Incrementally pull newly published chapters from a verified URL import source
     * without overwriting chapters already edited on HearthWrite.
     * @return void
     */
    function hw_import_ajax_sync_new_chapters() {
        hw_import_check_auth();
        hw_import_ensure_parsers();

        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            wp_send_json_error(['message' => __('Invalid story.', 'default')], 400);
        }
        $story = get_post($story_id);
        $user_id = get_current_user_id();
        if (!$story || ((int) $story->post_author !== $user_id && !current_user_can('edit_post', $story_id))) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }
        if (function_exists('hw_publish_gate_import_ownership')) {
            $own = hw_publish_gate_import_ownership($story_id);
            if (empty($own['ok'])) {
                wp_send_json_error(['message' => __('Verify ownership of this imported story before syncing new chapters.', 'default')], 403);
            }
        }
        $source_url = esc_url_raw((string) get_post_meta($story_id, 'hw_import_source_url', true));
        if ($source_url === '' || !function_exists('hw_import_parse_url')) {
            wp_send_json_error(['message' => __('This story does not have an external URL source configured.', 'default')], 400);
        }

        $parsed = hw_import_parse_url($source_url, ['fill_bodies' => false]);
        if (empty($parsed['ok']) || empty($parsed['chapters'])) {
            wp_send_json_error(['message' => !empty($parsed['warnings'][0]) ? (string) $parsed['warnings'][0] : __('Could not read remote table of contents.', 'default')], 400);
        }

        // Collect already-imported source_ids and source_urls + max chapter_number.
        $existing_chapters = get_posts([
            'post_type'      => 'chapter',
            'post_status'    => ['publish', 'draft', 'future', 'pending', 'private'],
            'posts_per_page' => -1,
            'meta_query'     => [['key' => 'story', 'value' => $story_id]],
            'no_found_rows'  => true,
        ]);
        $seen_ids = [];
        $seen_urls = [];
        $max_num = 0;
        foreach ($existing_chapters as $ec) {
            $sid = (string) get_post_meta($ec->ID, 'hw_import_source_id', true);
            $surl = (string) get_post_meta($ec->ID, 'hw_import_source_url', true);
            if ($sid !== '') {
                $seen_ids[$sid] = true;
            }
            if ($surl !== '') {
                $seen_urls[strtolower($surl)] = true;
            }
            $n = (int) get_post_meta($ec->ID, 'chapter_number', true);
            if ($n > $max_num) {
                $max_num = $n;
            }
        }

        $new_list = [];
        foreach ((array) $parsed['chapters'] as $rc) {
            $rsid = (string) ($rc['source_id'] ?? '');
            $rurl = strtolower((string) ($rc['source_url'] ?? ''));
            if (($rsid !== '' && isset($seen_ids[$rsid])) || ($rurl !== '' && isset($seen_urls[$rurl]))) {
                continue;
            }
            $new_list[] = $rc;
        }
        if (empty($new_list)) {
            wp_send_json_success(['added' => 0, 'message' => __('Already up to date — no new chapters found.', 'default')]);
        }

        // Fetch up to 10 new chapters per sync to keep response time snappy.
        $batch = array_slice($new_list, 0, 10);
        $parsed['chapters'] = $batch;
        $filled = hw_import_url_fill_bodies($parsed, count($batch));

        $added = 0;
        foreach ((array) ($filled['chapters'] ?? []) as $ch) {
            $max_num++;
            $cid = wp_insert_post([
                'post_type'    => 'chapter',
                'post_status'  => 'draft',
                'post_title'   => sanitize_text_field((string) ($ch['title'] ?? sprintf('Chapter %d', $max_num))),
                'post_content' => wp_kses_post((string) ($ch['content'] ?? '')),
                'post_author'  => $user_id,
                'menu_order'   => $max_num,
            ], true);
            if (is_wp_error($cid) || !$cid) {
                continue;
            }
            update_post_meta($cid, 'story', $story_id);
            update_post_meta($cid, 'chapter_number', $max_num);
            if (!empty($ch['source_id'])) {
                update_post_meta($cid, 'hw_import_source_id', sanitize_text_field((string) $ch['source_id']));
            }
            if (!empty($ch['source_url'])) {
                update_post_meta($cid, 'hw_import_source_url', esc_url_raw((string) $ch['source_url']));
            }
            $added++;
        }

        update_post_meta($story_id, 'hw_import_last_sync_at', time());
        wp_send_json_success([
            'added'     => $added,
            'remaining' => max(0, count($new_list) - count($batch)),
            'message'   => sprintf(_n('Synced %d new chapter as draft.', 'Synced %d new chapters as drafts.', $added, 'default'), $added),
        ]);
    }
}

