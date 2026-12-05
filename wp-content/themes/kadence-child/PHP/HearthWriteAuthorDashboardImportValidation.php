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
     * @return array{title:string,description:string,primary_genre:int}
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

        return [
            'title' => $title,
            'description' => $description,
            'primary_genre' => $primary_genre,
        ];
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing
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
