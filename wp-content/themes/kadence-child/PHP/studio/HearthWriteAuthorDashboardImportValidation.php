<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_validate_draft_details')) {
    /**
     * Draft details for the import commit handler. The only caller,
     * hw_import_ajax_commit_draft(), has already passed hw_import_check_auth()
     * (nonce and capability), so these $_POST reads are covered.
     *
     * @param array<string, mixed> $parsed Parsed import payload.
     * @return array{title:string,description:string,primary_genre:int,subtitle:string,content_rating:string}
     */
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    function hw_import_validate_draft_details(array $parsed): array {
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        if ($title === '') {
            $title = $parsed['title'] ?: __('Imported Story', 'default');
        }
        $description = isset($_POST['description'])
            ? sanitize_textarea_field(wp_unslash($_POST['description']))
            : ($parsed['description'] ?? '');
        $title_length = function_exists('wp_strlen') ? wp_strlen($title) : strlen($title);
        $description_length = function_exists('wp_strlen') ? wp_strlen($description) : strlen($description);
        if ($title_length > 120 || $description === '' || $description_length > 2000) {
            wp_send_json_error([
                'code' => $title_length > 120 ? 'invalid_title' : 'invalid_description',
                'message' => $title_length > 120
                    ? __('Story title must be 120 characters or fewer.', 'default')
                    : __('A description of 2,000 characters or fewer is required.', 'default'),
            ], 400);
        }

        $primary_genre = isset($_POST['primary_genre']) ? absint($_POST['primary_genre']) : 0;
        $available_genres = taxonomy_exists('genre') && function_exists('hw_cs_get_genre_terms')
            ? hw_cs_get_genre_terms()
            : [];
        $primary_genre_term = $primary_genre > 0 ? get_term($primary_genre, 'genre') : null;
        if ($available_genres && (!$primary_genre_term || is_wp_error($primary_genre_term))) {
            wp_send_json_error([
                'code' => 'invalid_primary_genre',
                'message' => __('Choose a valid primary genre before creating the draft.', 'default'),
            ], 400);
        }

        $context = isset($_POST['context']) ? sanitize_key(wp_unslash($_POST['context'])) : '';
        $onboarding_nonce = isset($_POST['onboarding_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['onboarding_nonce']))
            : '';
        $onboarding_draft = hw_cs_is_onboarding_draft_request([
            'context' => $context,
            'onboarding_nonce' => $onboarding_nonce,
        ]);
        $subtitle = isset($_POST['subtitle']) ? sanitize_text_field(wp_unslash($_POST['subtitle'])) : '';
        $content_rating = isset($_POST['content_rating']) ? sanitize_key(wp_unslash($_POST['content_rating'])) : '';
        $valid_ratings = ['everyone', 'teen', 'mature', 'explicit'];
        if (!$onboarding_draft) {
            if ($subtitle === '' || mb_strlen($subtitle) > 160) {
                wp_send_json_error([
                    'code' => 'invalid_subtitle',
                    'message' => __('A subtitle / hook of 160 characters or fewer is required.', 'default'),
                ], 400);
            }
            if (!in_array($content_rating, $valid_ratings, true)) {
                wp_send_json_error([
                    'code' => 'invalid_content_rating',
                    'message' => __('Choose a content rating before creating the draft.', 'default'),
                ], 400);
            }
        } else {
            if ($subtitle !== '' && mb_strlen($subtitle) > 160) {
                wp_send_json_error([
                    'code' => 'invalid_subtitle',
                    'message' => __('Subtitle / hook must be 160 characters or fewer.', 'default'),
                ], 400);
            }
            if ($content_rating !== '' && !in_array($content_rating, $valid_ratings, true)) {
                wp_send_json_error([
                    'code' => 'invalid_content_rating',
                    'message' => __('Choose a valid content rating.', 'default'),
                ], 400);
            }
        }

        return [
            'title' => $title,
            'description' => $description,
            'primary_genre' => $primary_genre,
            'subtitle' => $subtitle,
            'content_rating' => $content_rating,
        ];
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing
}

if (!function_exists('hw_import_save_story_details')) {
    function hw_import_save_story_details(int $story_id, string $description, string $subtitle, string $content_rating): void {
        if ($description !== '') {
            update_post_meta($story_id, 'hw_story_synopsis', $description);
        }
        if ($subtitle !== '') {
            update_post_meta($story_id, 'hw_story_subtitle', $subtitle);
        }
        if ($content_rating !== '') {
            update_post_meta($story_id, 'hw_story_content_rating', $content_rating);
        }
    }
}

if (!function_exists('hw_import_publish_gate_mode')) {
    function hw_import_publish_gate_mode(): string {
        $mode = (string) apply_filters(
            'hw_import_publish_gate_mode',
            defined('HW_IMPORT_PUBLISH_GATE_MODE') ? (string) HW_IMPORT_PUBLISH_GATE_MODE : 'monitor'
        );
        return in_array($mode, ['monitor', 'enforce'], true) ? $mode : 'monitor';
    }
}
