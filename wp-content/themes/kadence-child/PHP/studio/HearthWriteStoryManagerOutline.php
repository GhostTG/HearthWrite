<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Story Manager Outline & Pacing persistence:
 * - Editorial workflow stage (_hw_chapter_stage: idea|outline|draft|revising|ready)
 * - POV character entity ID (_hw_chapter_pov_id)
 */

if (!function_exists('hw_story_manager_chapter_stages')) {
    /**
     * @return array<mixed>
     */
    function hw_story_manager_chapter_stages(): array {
        return ['idea', 'outline', 'draft', 'revising', 'ready'];
    }
}

if (!function_exists('hw_story_manager_ajax_outline_meta')) {
    function hw_story_manager_ajax_outline_meta(): void {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $chapters = function_exists('hw_ad_chapter_list_for_story') ? hw_ad_chapter_list_for_story($story_id) : [];
        $allowed = hw_story_manager_chapter_stages();
        $out = [];
        foreach ($chapters as $chapter) {
            $cid = isset($chapter['id']) ? absint($chapter['id']) : 0;
            if ($cid <= 0) {
                continue;
            }
            $stage = sanitize_key((string) get_post_meta($cid, '_hw_chapter_stage', true));
            if (!in_array($stage, $allowed, true)) {
                $stage = '';
            }
            $pov_id = absint(get_post_meta($cid, '_hw_chapter_pov_id', true));
            if ($stage !== '' || $pov_id > 0) {
                $out[(string) $cid] = [
                    'stage' => $stage,
                    'pov_id' => $pov_id,
                ];
            }
        }
        wp_send_json_success(['chapters' => (object) $out]);
    }
}

if (!function_exists('hw_story_manager_ajax_chapter_craft_save')) {
    function hw_story_manager_ajax_chapter_craft_save(): void {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
        if ($chapter_id <= 0 || !hw_story_manager_endpoint_belongs($story_id, 'chapter', $chapter_id)) {
            wp_send_json_error(['message' => 'Invalid chapter.'], 403);
        }
        $allowed = hw_story_manager_chapter_stages();
        if (isset($_POST['stage'])) {
            $stage = sanitize_key((string) wp_unslash($_POST['stage']));
            if ($stage === '') {
                delete_post_meta($chapter_id, '_hw_chapter_stage');
            } elseif (in_array($stage, $allowed, true)) {
                update_post_meta($chapter_id, '_hw_chapter_stage', $stage);
            } else {
                wp_send_json_error(['message' => 'Invalid stage.'], 400);
            }
        }
        if (isset($_POST['pov_id'])) {
            $pov_id = absint($_POST['pov_id']);
            if ($pov_id === 0) {
                delete_post_meta($chapter_id, '_hw_chapter_pov_id');
            } elseif (hw_story_manager_endpoint_belongs($story_id, 'entity', $pov_id)) {
                update_post_meta($chapter_id, '_hw_chapter_pov_id', $pov_id);
            } else {
                wp_send_json_error(['message' => 'Invalid POV character.'], 400);
            }
        }
        wp_send_json_success([
            'chapter_id' => $chapter_id,
            'stage' => sanitize_key((string) get_post_meta($chapter_id, '_hw_chapter_stage', true)),
            'pov_id' => absint(get_post_meta($chapter_id, '_hw_chapter_pov_id', true)),
        ]);
    }
}

add_action('wp_ajax_hw_story_manager_outline_meta', 'hw_story_manager_ajax_outline_meta');
add_action('wp_ajax_hw_story_manager_chapter_craft_save', 'hw_story_manager_ajax_chapter_craft_save');
