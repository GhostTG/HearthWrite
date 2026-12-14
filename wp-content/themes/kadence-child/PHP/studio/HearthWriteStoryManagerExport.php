<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Story Manager Manuscript Export endpoint.
 * Returns ordered chapters with internal @-mentions stripped to plain reader text.
 */

if (!function_exists('hw_story_manager_ajax_export_data')) {
    function hw_story_manager_ajax_export_data(): void {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $post = get_post($story_id);
        if (!$post) {
            wp_send_json_error(['message' => 'Story not found.'], 404);
        }
        $scope = isset($_POST['scope']) ? sanitize_key((string) wp_unslash($_POST['scope'])) : 'all';
        if (!in_array($scope, ['all', 'published', 'drafts'], true)) {
            $scope = 'all';
        }
        $chapters = function_exists('hw_ad_chapter_list_for_story') ? hw_ad_chapter_list_for_story($story_id) : [];
        $out_chapters = [];
        foreach ($chapters as $row) {
            $cid = isset($row['id']) ? absint($row['id']) : 0;
            if ($cid <= 0) {
                continue;
            }
            $status = (string) ($row['status'] ?? 'draft');
            if ($scope === 'published' && $status !== 'publish') {
                continue;
            }
            if ($scope === 'drafts' && $status === 'publish') {
                continue;
            }
            $ch_post = get_post($cid);
            if (!$ch_post) {
                continue;
            }
            $html = (string) $ch_post->post_content;
            if (function_exists('hw_story_manager_mentions_to_text')) {
                $html = hw_story_manager_mentions_to_text($html, $story_id);
            }
            $out_chapters[] = [
                'id' => $cid,
                'title' => (string) ($row['title'] ?? $ch_post->post_title),
                'status' => $status,
                'html' => $html,
                'word_count' => absint($row['word_count'] ?? 0),
            ];
        }
        $author = get_the_author_meta('display_name', (int) $post->post_author);
        wp_send_json_success([
            'title' => (string) $post->post_title,
            'author' => (string) $author,
            'synopsis' => wp_strip_all_tags((string) $post->post_excerpt),
            'chapters' => $out_chapters,
        ]);
    }
}

add_action('wp_ajax_hw_story_manager_export_data', 'hw_story_manager_ajax_export_data');
