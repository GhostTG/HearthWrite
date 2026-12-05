<?php
/**
 * Create Story payload validation.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_cs_validate_story_payload')) {
    /**
     * @param array<string, mixed> $payload
     * @return array{ok:bool,errors:array<string,string>,data:array<string,mixed>}
     */
    function hw_cs_validate_story_payload(array $payload) {
        $errors = [];
        $mode = sanitize_key((string) ($payload['mode'] ?? 'fresh'));
        if (!in_array($mode, ['fresh', 'import'], true)) {
            $errors['mode'] = __('Choose how to start your story.', 'default');
        }

        $title = sanitize_text_field((string) ($payload['title'] ?? ''));
        if ($title === '') {
            $errors['title'] = __('Story title is required.', 'default');
        } elseif (mb_strlen($title) > 120) {
            $errors['title'] = __('Story title must be 120 characters or fewer.', 'default');
        }

        $description = sanitize_textarea_field((string) ($payload['description'] ?? ''));
        if ($description === '') {
            $errors['description'] = __('Short description is required.', 'default');
        } elseif (mb_strlen($description) > 2000) {
            $errors['description'] = __('Description must be 2,000 characters or fewer.', 'default');
        }

        $primary_genre = absint($payload['primary_genre'] ?? 0);
        if ($primary_genre <= 0) {
            $errors['primary_genre'] = __('Primary genre is required.', 'default');
        }
        $context = sanitize_key((string) ($payload['context'] ?? ''));
        $subtitle = sanitize_text_field((string) ($payload['subtitle'] ?? ''));
        $content_rating = sanitize_key((string) ($payload['content_rating'] ?? ''));
        $valid_ratings = ['everyone', 'teen', 'mature', 'explicit'];
        if ($subtitle !== '' && mb_strlen($subtitle) > 160) {
            $errors['subtitle'] = __('Subtitle / hook must be 160 characters or fewer.', 'default');
        }
        if ($context !== 'onboarding') {
            if ($subtitle === '') {
                $errors['subtitle'] = __('Subtitle / hook is required and must be 160 characters or fewer.', 'default');
            }
            if (!in_array($content_rating, $valid_ratings, true)) {
                $errors['content_rating'] = __('Content rating is required.', 'default');
            }
        } elseif ($content_rating !== '' && !in_array($content_rating, $valid_ratings, true)) {
            $errors['content_rating'] = __('Choose a valid content rating.', 'default');
        }

        $secondary = array_map('absint', (array) ($payload['secondary_genres'] ?? []));
        $secondary = array_values(array_filter($secondary, static function ($id) {
            return $id > 0;
        }));
        $secondary = array_values(array_unique($secondary));
        $secondary = array_values(array_filter($secondary, static function ($id) use ($primary_genre) {
            return $id !== $primary_genre;
        }));
        if (count($secondary) > 3) {
            $errors['secondary_genres'] = __('You can select up to 3 secondary genres.', 'default');
        }

        $tag_ids = array_values(array_unique(array_filter(array_map('absint', (array) ($payload['tag_ids'] ?? [])))));
        $warning_ids = array_values(array_unique(array_filter(array_map('absint', (array) ($payload['warning_ids'] ?? [])))));

        $category_terms = [];
        $all_ids = array_values(array_unique(array_merge($tag_ids, $warning_ids)));
        if (!empty($all_ids)) {
            foreach ($all_ids as $id) {
                $term = get_term($id, 'story_tag');
                if (!$term || is_wp_error($term)) {
                    continue;
                }
                $cat = sanitize_key((string) get_term_meta((int) $term->term_id, 'hw_story_tag_category', true));
                if ($cat === '') {
                    continue;
                }
                if (!isset($category_terms[$cat])) {
                    $category_terms[$cat] = [];
                }
                $category_terms[$cat][] = (int) $term->term_id;
            }
        }

        // Discovery tag guidance is handled gently in the UI (non-blocking for draft creation).

        $planned = sanitize_key((string) ($payload['planned_status'] ?? 'ongoing'));
        $valid_planned = array_keys(hw_cs_story_status_options());
        if (!in_array($planned, $valid_planned, true)) {
            $planned = 'ongoing';
        }

        if ($mode === 'import' && empty($payload['ownership_confirmed'])) {
            $errors['ownership'] = __('You must confirm ownership rights before importing.', 'default');
        }

        $import_method = sanitize_key((string) ($payload['import_method'] ?? ''));
        $import_source_url = esc_url_raw((string) ($payload['import_source_url'] ?? ''));
        $import_platform = sanitize_text_field((string) ($payload['import_platform'] ?? ''));
        $import_text = sanitize_textarea_field((string) ($payload['import_text'] ?? ''));
        $import_file_name = sanitize_file_name((string) ($payload['import_file_name'] ?? ''));

        if ($mode === 'import') {
            if (!in_array($import_method, ['url', 'file', 'paste'], true)) {
                $errors['import_method'] = __('Choose an import method.', 'default');
            } elseif ($import_method === 'url' && $import_source_url === '') {
                $errors['import_url'] = __('Enter a source URL for import.', 'default');
            } elseif ($import_method === 'paste' && mb_strlen($import_text) < 30) {
                $errors['import_text'] = __('Paste more content so Hearthwrite can detect chapters.', 'default');
            } elseif ($import_method === 'file' && $import_file_name === '') {
                $errors['import_file'] = __('Upload a file for import.', 'default');
            }
        }

        return [
            'ok' => empty($errors),
            'errors' => $errors,
            'data' => [
                'mode' => $mode,
                'title' => $title,
                'description' => $description,
                'subtitle' => $subtitle,
                'content_rating' => $content_rating,
                'context' => $context,
                'primary_genre' => $primary_genre,
                'secondary_genres' => $secondary,
                'tag_ids' => $tag_ids,
                'warning_ids' => $warning_ids,
                'mature_content' => !empty($payload['mature_content']),
                'planned_status' => $planned,
                'import_method' => $import_method,
                'import_source_url' => $import_source_url,
                'import_platform' => $import_platform,
                'import_text' => $import_text,
                'import_file_name' => $import_file_name,
            ],
        ];
    }
}
