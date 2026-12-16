<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Story Manager writing-studio persistence:
 * - Chapter revision snapshots (_hw_chapter_snapshots postmeta, cap 30/chapter)
 * - Chapter word-count target (_hw_chapter_word_goal postmeta)
 */

if (!function_exists('hw_story_manager_read_snapshots')) {
    /**
     * @return array<mixed>
     */
    function hw_story_manager_read_snapshots(int $chapter_id): array {
        $raw = get_post_meta($chapter_id, '_hw_chapter_snapshots', true);
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (!is_array($item) || empty($item['id'])) {
                continue;
            }
            $out[] = [
                'id' => sanitize_key((string) $item['id']),
                'label' => sanitize_text_field((string) ($item['label'] ?? '')),
                'title' => sanitize_text_field((string) ($item['title'] ?? '')),
                'content' => (string) ($item['content'] ?? ''),
                'word_count' => absint($item['word_count'] ?? 0),
                'created_gmt' => sanitize_text_field((string) ($item['created_gmt'] ?? '')),
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_story_manager_require_chapter_for_story')) {
    function hw_story_manager_require_chapter_for_story(int $story_id): int {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by caller via hw_story_manager_require_author().
        $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
        if ($chapter_id <= 0 || !hw_story_manager_endpoint_belongs($story_id, 'chapter', $chapter_id)) {
            wp_send_json_error(['message' => 'Invalid chapter.'], 403);
        }
        return $chapter_id;
    }
}

if (!function_exists('hw_story_manager_count_html_words')) {
    function hw_story_manager_count_html_words(string $html): int {
        $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($html)));
        if ($text === '') {
            return 0;
        }
        return count(explode(' ', $text));
    }
}

if (!function_exists('hw_story_manager_ajax_snapshot_list')) {
    function hw_story_manager_ajax_snapshot_list(): void {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $chapter_id = hw_story_manager_require_chapter_for_story($story_id);
        $snapshots = hw_story_manager_read_snapshots($chapter_id);
        $want_id = isset($_POST['snapshot_id']) ? sanitize_key((string) wp_unslash($_POST['snapshot_id'])) : '';
        if ($want_id !== '') {
            foreach ($snapshots as $item) {
                if ($item['id'] === $want_id) {
                    wp_send_json_success(['snapshot' => $item]);
                }
            }
            wp_send_json_error(['message' => 'Snapshot not found.'], 404);
        }
        $meta_only = array_map(static function (array $item): array {
            return [
                'id' => $item['id'],
                'label' => $item['label'],
                'title' => $item['title'],
                'word_count' => $item['word_count'],
                'created_gmt' => $item['created_gmt'],
            ];
        }, $snapshots);
        $word_goal = absint(get_post_meta($chapter_id, '_hw_chapter_word_goal', true));
        wp_send_json_success([
            'snapshots' => $meta_only,
            'word_goal' => $word_goal,
        ]);
    }
}

if (!function_exists('hw_story_manager_ajax_snapshot_save')) {
    function hw_story_manager_ajax_snapshot_save(): void {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $chapter_id = hw_story_manager_require_chapter_for_story($story_id);
        $label = isset($_POST['label']) ? mb_substr(sanitize_text_field((string) wp_unslash($_POST['label'])), 0, 120) : '';
        $title = isset($_POST['title']) ? mb_substr(sanitize_text_field((string) wp_unslash($_POST['title'])), 0, 200) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- chapter HTML sanitized immediately below via hw_story_manager_kses_chapter() / wp_kses_post().
        $raw_content = isset($_POST['content']) ? (string) wp_unslash($_POST['content']) : '';
        if (strlen($raw_content) > 250000) {
            wp_send_json_error(['message' => 'Chapter snapshot exceeds the size limit.'], 413);
        }
        $content = function_exists('hw_story_manager_kses_chapter')
            ? hw_story_manager_kses_chapter($raw_content)
            : wp_kses_post($raw_content);
        $entry = [
            'id' => 'snap_' . gmdate('YmdHis') . '_' . substr(wp_generate_password(6, false, false), 0, 6),
            'label' => $label,
            'title' => $title,
            'content' => $content,
            'word_count' => hw_story_manager_count_html_words($content),
            'created_gmt' => gmdate('Y-m-d H:i:s'),
        ];
        $snapshots = hw_story_manager_read_snapshots($chapter_id);
        array_unshift($snapshots, $entry);
        if (count($snapshots) > 30) {
            $snapshots = array_slice($snapshots, 0, 30);
        }
        update_post_meta($chapter_id, '_hw_chapter_snapshots', $snapshots);
        wp_send_json_success([
            'snapshot' => [
                'id' => $entry['id'],
                'label' => $entry['label'],
                'title' => $entry['title'],
                'word_count' => $entry['word_count'],
                'created_gmt' => $entry['created_gmt'],
            ],
        ]);
    }
}

if (!function_exists('hw_story_manager_ajax_snapshot_delete')) {
    function hw_story_manager_ajax_snapshot_delete(): void {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $chapter_id = hw_story_manager_require_chapter_for_story($story_id);
        $target_id = isset($_POST['snapshot_id']) ? sanitize_key((string) wp_unslash($_POST['snapshot_id'])) : '';
        if ($target_id === '') {
            wp_send_json_error(['message' => 'Missing snapshot id.'], 400);
        }
        $snapshots = array_values(array_filter(
            hw_story_manager_read_snapshots($chapter_id),
            static fn (array $item): bool => $item['id'] !== $target_id
        ));
        update_post_meta($chapter_id, '_hw_chapter_snapshots', $snapshots);
        wp_send_json_success(['deleted' => $target_id]);
    }
}

if (!function_exists('hw_story_manager_ajax_chapter_goal_save')) {
    function hw_story_manager_ajax_chapter_goal_save(): void {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $chapter_id = hw_story_manager_require_chapter_for_story($story_id);
        $goal = isset($_POST['word_goal']) ? min(200000, absint($_POST['word_goal'])) : 0;
        if ($goal > 0) {
            update_post_meta($chapter_id, '_hw_chapter_word_goal', $goal);
        } else {
            delete_post_meta($chapter_id, '_hw_chapter_word_goal');
        }
        wp_send_json_success(['word_goal' => $goal]);
    }
}

add_action('wp_ajax_hw_story_manager_snapshot_list', 'hw_story_manager_ajax_snapshot_list');
add_action('wp_ajax_hw_story_manager_snapshot_save', 'hw_story_manager_ajax_snapshot_save');
add_action('wp_ajax_hw_story_manager_snapshot_delete', 'hw_story_manager_ajax_snapshot_delete');
add_action('wp_ajax_hw_story_manager_chapter_goal_save', 'hw_story_manager_ajax_chapter_goal_save');
