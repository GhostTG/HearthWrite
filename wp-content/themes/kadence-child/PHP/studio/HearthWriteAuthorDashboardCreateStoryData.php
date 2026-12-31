<?php
/**
 * Author Dashboard — Create Story (Story Forge) data and AJAX.
 *
 * The manuscript importer that shares this page lives in
 * HearthWriteAuthorDashboardImportData.php. It is required here rather than
 * from the dashboard loader so the two halves cannot load independently.
 *
 * @see docs/module-split-plan-phase2.md
 */
if (!defined('ABSPATH')) {
    exit;
}

$hw_cs_import_data = __DIR__ . '/HearthWriteAuthorDashboardImportData.php';
if (is_readable($hw_cs_import_data)) {
    require_once $hw_cs_import_data;
}

require_once __DIR__ . '/HearthWriteAuthorDashboardCreateStoryValidation.php';

if (!function_exists('hw_author_dashboard_create_story_url')) {
    function hw_author_dashboard_create_story_url(array $query = []) {
        // hw_author_dashboard_panel_url() lives in the lazy-loaded
        // HearthWriteAuthorDashboard.php. This file is also required by the story
        // manager workspace without that core, so guard the call.
        return function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('create-story', $query)
            : '';
    }
}

if (!function_exists('hw_cs_story_status_options')) {
    /**
     * @return array<string, array{slug:string,label:string,description:string}>
     */
    function hw_cs_story_status_options() {
        return [
            'ongoing' => [
                'slug' => 'ongoing',
                'label' => __('Ongoing', 'default'),
                'description' => __('Actively publishing new chapters.', 'default'),
            ],
            'completed' => [
                'slug' => 'completed',
                'label' => __('Completed', 'default'),
                'description' => __('The story is finished.', 'default'),
            ],
            'hiatus' => [
                'slug' => 'hiatus',
                'label' => __('Hiatus / On Hold', 'default'),
                'description' => __('Publishing is paused for now.', 'default'),
            ],
        ];
    }
}

if (!function_exists('hw_cs_get_genre_terms')) {
    /**
     * @return array<int, array{id:int,name:string,slug:string}>
     */
    function hw_cs_get_genre_terms() {
        if (!taxonomy_exists('genre')) {
            return [];
        }
        $terms = get_terms([
            'taxonomy' => 'genre',
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC',
        ]);
        if (is_wp_error($terms) || empty($terms)) {
            return [];
        }
        $out = [];
        foreach ($terms as $term) {
            $out[] = [
                'id' => (int) $term->term_id,
                'name' => (string) $term->name,
                'slug' => (string) $term->slug,
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_cs_tag_category_map')) {
    /**
     * Canonical tag categories for Create Story.
     *
     * @return array<string,string>
     */
    function hw_cs_tag_category_map() {
        $map = [
            'trope' => __('Tropes', 'default'),
            'theme' => __('Themes', 'default'),
            'setting' => __('Settings', 'default'),
            'narrative_style' => __('Story Structure', 'default'),
            'protagonist' => __('Character Dynamics', 'default'),
            'tone' => __('Tone', 'default'),
            'mechanic' => __('Content Elements', 'default'),
            'content_flag' => __('Content Warnings', 'default'),
        ];
        if (function_exists('hw_story_tag_category_defs')) {
            $defs = (array) hw_story_tag_category_defs();
            foreach (array_keys($map) as $slug) {
                if (!empty($defs[$slug])) {
                    $map[$slug] = (string) $defs[$slug];
                }
            }
        }
        return $map;
    }
}

if (!function_exists('hw_cs_get_story_tags_grouped')) {
    /**
     * @return array<string,array{name:string,slug:string,required:bool,terms:array<int,array{id:int,name:string,slug:string}>}>
     */
    function hw_cs_get_story_tags_grouped() {
        if (!taxonomy_exists('story_tag')) {
            return [];
        }
        $cats = hw_cs_tag_category_map();
        $required_categories = ['trope', 'theme', 'setting'];
        $grouped = [];
        foreach ($cats as $slug => $name) {
            $grouped[$slug] = [
                'name' => $name,
                'slug' => $slug,
                'required' => in_array($slug, $required_categories, true),
                'terms' => [],
            ];
        }

        $terms = get_terms([
            'taxonomy' => 'story_tag',
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC',
        ]);
        if (is_wp_error($terms) || empty($terms)) {
            return $grouped;
        }

        foreach ($terms as $term) {
            $cat = sanitize_key((string) get_term_meta((int) $term->term_id, 'hw_story_tag_category', true));
            if ($cat === '' || !isset($grouped[$cat])) {
                continue;
            }
            $grouped[$cat]['terms'][] = [
                'id' => (int) $term->term_id,
                'name' => (string) $term->name,
                'slug' => (string) $term->slug,
            ];
        }
        return $grouped;
    }
}

if (!function_exists('hw_cs_handle_cover_upload')) {
    /**
     * @return array{ok:bool,attachment_id?:int,url?:string,error?:string}
     */
    function hw_cs_handle_cover_upload() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- helper called after caller verifies nonce; upload validated via is_uploaded_file(), size, finfo MIME, and media screen below.
        if (empty($_FILES['cover']) || !isset($_FILES['cover']['tmp_name']) || !is_uploaded_file($_FILES['cover']['tmp_name'])) {
            return ['ok' => false, 'error' => __('No cover file received.', 'default')];
        }

        $file = $_FILES['cover'];
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $max_bytes = 5 * 1024 * 1024;
        if ((int) ($file['size'] ?? 0) > $max_bytes) {
            return ['ok' => false, 'error' => __('Cover must be 5MB or smaller.', 'default')];
        }

        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if (!in_array($mime, $allowed, true)) {
            return ['ok' => false, 'error' => __('Cover must be JPG, PNG, or WebP.', 'default')];
        }

        $screen = function_exists('hw_media_screen_file')
            ? hw_media_screen_file((string) $file['tmp_name'], 'cover')
            : ['pass' => true, 'flagged' => false, 'held' => false, 'reason' => '', 'provider' => 'none'];
        $held = function_exists('hw_media_screen_failed') && hw_media_screen_failed($screen);

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment_id = media_handle_upload('cover', 0);
        if (is_wp_error($attachment_id)) {
            return ['ok' => false, 'error' => $attachment_id->get_error_message()];
        }

        if ($held) {
            $uid = get_current_user_id();
            if (function_exists('hw_moderation_hold_attachment')) {
                hw_moderation_hold_attachment((int) $attachment_id, (string) ($screen['reason'] ?? ''));
            }
            if (function_exists('hw_moderation_enqueue_screening')) {
                hw_moderation_enqueue_screening('cover', 'attachment:' . (int) $attachment_id, $uid, $screen, [
                    'title' => __('Story cover', 'default'),
                    'thumb' => (string) wp_get_attachment_image_url((int) $attachment_id, 'medium'),
                ], ['attachment_id' => (int) $attachment_id]);
            }
            return [
                'ok' => false,
                'held' => true,
                'attachment_id' => (int) $attachment_id,
                'error' => __('Cover held for platform review and was not applied.', 'default'),
            ];
        }

        return [
            'ok' => true,
            'attachment_id' => (int) $attachment_id,
            'url' => (string) wp_get_attachment_url($attachment_id),
        ];
    }
}

if (!function_exists('hw_cs_create_story_from_payload')) {
    /**
     * @param int   $author_id
     * @param array $payload
     * @param int   $cover_attachment_id
     * @param bool  $onboarding_draft
     * @return array{ok:bool,story_id?:int,redirect?:string,message?:string}
     */
    function hw_cs_create_story_from_payload($author_id, array $payload, $cover_attachment_id = 0, bool $onboarding_draft = false) {
        $author_id = absint($author_id);
        if ($author_id <= 0 || !current_user_can('edit_posts')) {
            return ['ok' => false, 'message' => __('You do not have permission to create stories.', 'default')];
        }

        $validation = hw_cs_validate_story_payload($payload, $onboarding_draft);
        if (!$validation['ok']) {
            return [
                'ok' => false,
                'message' => implode(' ', array_values($validation['errors'])),
                'errors' => $validation['errors'],
            ];
        }

        $data = $validation['data'];
        $story_id = wp_insert_post([
            'post_type' => 'story',
            'post_status' => 'draft',
            'post_title' => $data['title'],
            'post_content' => '',
            'post_author' => $author_id,
            'post_excerpt' => $data['description'],
        ], true);

        if (is_wp_error($story_id) || !$story_id) {
            return ['ok' => false, 'message' => __('Could not create the story draft.', 'default')];
        }

        $story_id = (int) $story_id;
        if ($data['subtitle'] !== '') {
            update_post_meta($story_id, 'hw_story_subtitle', $data['subtitle']);
        }
        if ($data['content_rating'] !== '') {
            update_post_meta($story_id, 'hw_story_content_rating', $data['content_rating']);
        }
        update_post_meta($story_id, 'hw_story_ai_disclosure', (string) ($data['ai_disclosure'] ?? 'human_written'));

        update_post_meta($story_id, 'story_status', $data['planned_status']);
        if (!empty($data['mature_content'])) {
            update_post_meta($story_id, 'hw_mature_content', '1');
        } else {
            delete_post_meta($story_id, 'hw_mature_content');
        }

        if ($cover_attachment_id > 0) {
            set_post_thumbnail($story_id, $cover_attachment_id);
        }

        if (taxonomy_exists('genre') && $data['primary_genre'] > 0) {
            $genre_ids = [(int) $data['primary_genre']];
            foreach ($data['secondary_genres'] as $gid) {
                $gid = (int) $gid;
                if ($gid > 0 && $gid !== (int) $data['primary_genre']) {
                    $genre_ids[] = $gid;
                }
            }
            wp_set_object_terms($story_id, array_values(array_unique($genre_ids)), 'genre', false);
        }
        if (taxonomy_exists('story_tag')) {
            $all_tag_ids = array_values(array_unique(array_merge(
                array_map('absint', (array) ($data['tag_ids'] ?? [])),
                array_map('absint', (array) ($data['warning_ids'] ?? []))
            )));
            if (!empty($all_tag_ids)) {
                wp_set_object_terms($story_id, $all_tag_ids, 'story_tag', false);
            }
            update_post_meta($story_id, 'hw_content_warning_term_ids', (array) ($data['warning_ids'] ?? []));
        }

        if (taxonomy_exists('story_status')) {
            $status_map = [
                'ongoing' => 'ongoing',
                'completed' => 'completed',
                'hiatus' => 'hiatus',
            ];
            $slug = $status_map[$data['planned_status']] ?? 'ongoing';
            $term = term_exists($slug, 'story_status');
            if (!$term) {
                wp_insert_term(ucfirst($slug), 'story_status', ['slug' => $slug]);
            }
            wp_set_object_terms($story_id, [$slug], 'story_status', false);
        }

        update_post_meta($story_id, 'hw_create_story_mode', $data['mode']);
        update_post_meta($story_id, 'hw_create_story_step', 1);
        update_post_meta($story_id, 'hw_create_story_import_method', (string) ($data['import_method'] ?? ''));
        update_post_meta($story_id, 'hw_create_story_import_platform', (string) ($data['import_platform'] ?? ''));
        update_post_meta($story_id, 'hw_create_story_import_source_url', (string) ($data['import_source_url'] ?? ''));
        update_post_meta($story_id, 'hw_create_story_import_file_name', (string) ($data['import_file_name'] ?? ''));
        if (!empty($data['import_text'])) {
            update_post_meta($story_id, 'hw_create_story_import_text_preview', mb_substr((string) $data['import_text'], 0, 4000));
        }

        return [
            'ok' => true,
            'story_id' => $story_id,
            'redirect' => function_exists('hw_author_dashboard_panel_url')
                ? hw_author_dashboard_panel_url('stories')
                : '',
            'message' => __('Story draft saved.', 'default'),
        ];
    }
}

if (!function_exists('hw_cs_ajax_save_draft')) {
    function hw_cs_ajax_save_draft() {
        check_ajax_referer('hw_create_story', 'nonce');

        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
            wp_send_json_error(['message' => __('Your account is restricted from creating or publishing stories.', 'default')], 403);
        }

        $payload = [
            'mode' => isset($_POST['mode']) ? sanitize_key((string) wp_unslash($_POST['mode'])) : 'fresh',
            'title' => isset($_POST['title']) ? sanitize_text_field((string) wp_unslash($_POST['title'])) : '',
            'subtitle' => isset($_POST['subtitle']) ? sanitize_text_field((string) wp_unslash($_POST['subtitle'])) : '',
            'content_rating' => isset($_POST['content_rating']) ? sanitize_key((string) wp_unslash($_POST['content_rating'])) : '',
            'description' => isset($_POST['description']) ? sanitize_textarea_field((string) wp_unslash($_POST['description'])) : '',
            'context' => isset($_POST['context']) ? sanitize_key((string) wp_unslash($_POST['context'])) : '',
            'onboarding_nonce' => isset($_POST['onboarding_nonce']) ? sanitize_text_field((string) wp_unslash($_POST['onboarding_nonce'])) : '',
            'primary_genre' => isset($_POST['primary_genre']) ? absint($_POST['primary_genre']) : 0,
            'secondary_genres' => isset($_POST['secondary_genres']) ? array_map('absint', (array) wp_unslash($_POST['secondary_genres'])) : [],
            'tag_ids' => isset($_POST['tag_ids']) ? array_map('absint', (array) wp_unslash($_POST['tag_ids'])) : [],
            'warning_ids' => isset($_POST['warning_ids']) ? array_map('absint', (array) wp_unslash($_POST['warning_ids'])) : [],
            'mature_content' => !empty($_POST['mature_content']),
            'planned_status' => isset($_POST['planned_status']) ? sanitize_key((string) wp_unslash($_POST['planned_status'])) : 'ongoing',
            'ai_disclosure' => isset($_POST['ai_disclosure']) ? sanitize_key((string) wp_unslash($_POST['ai_disclosure'])) : 'human_written',
            'ownership_confirmed' => !empty($_POST['ownership_confirmed']),
            'import_method' => isset($_POST['import_method']) ? sanitize_key((string) wp_unslash($_POST['import_method'])) : '',
            'import_source_url' => isset($_POST['import_source_url']) ? esc_url_raw((string) wp_unslash($_POST['import_source_url'])) : '',
            'import_platform' => isset($_POST['import_platform']) ? sanitize_key((string) wp_unslash($_POST['import_platform'])) : '',
            'import_text' => isset($_POST['import_text']) ? sanitize_textarea_field((string) wp_unslash($_POST['import_text'])) : '',
            'import_file_name' => isset($_POST['import_file_name']) ? sanitize_text_field((string) wp_unslash($_POST['import_file_name'])) : '',
        ];

        $cover_id = 0;
        if (!empty($_FILES['cover']) && !empty($_FILES['cover']['tmp_name'])) {
            $upload = hw_cs_handle_cover_upload();
            if (!$upload['ok']) {
                wp_send_json_error(['message' => $upload['error'] ?? __('Cover upload failed.', 'default')]);
            }
            $cover_id = (int) ($upload['attachment_id'] ?? 0);
        }

        $onboarding_draft = hw_cs_is_onboarding_draft_request($payload);
        $result = hw_cs_create_story_from_payload(get_current_user_id(), $payload, $cover_id, $onboarding_draft);
        if (!$result['ok']) {
            wp_send_json_error($result);
        }

        wp_send_json_success($result);
    }
}

if (!function_exists('hw_cs_identity_draft_meta_key')) {
    function hw_cs_identity_draft_meta_key() {
        return 'hw_new_story_identity_draft_v1';
    }
}

if (!function_exists('hw_cs_empty_identity_wizard_state')) {
    /**
     * @return array<string,mixed>
     */
    function hw_cs_empty_identity_wizard_state() {
        return [
            'story_id' => 0,
            'title' => '',
            'subtitle' => '',
            'pitch' => '',
            'synopsis' => '',
            'language' => 'english',
            'story_status' => 'draft',
            'content_rating' => '',
            'ai_disclosure' => 'human_written',
            'content_warnings' => [],
            'original_language' => '',
            'alternate_title' => '',
        ];
    }
}

if (!function_exists('hw_cs_clear_identity_wizard_state')) {
    function hw_cs_clear_identity_wizard_state($user_id) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        delete_user_meta($user_id, hw_cs_identity_draft_meta_key());
    }
}

if (!function_exists('hw_cs_resolve_fresh_workflow_context')) {
    /**
     * Resolve which story (if any) the fresh wizard should edit.
     *
     * @return array{story_id:int,draft:array<string,mixed>}
     */
    function hw_cs_resolve_fresh_workflow_context($user_id) {
        $user_id = absint($user_id);

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only story selection query param; ownership checked below.
        if (isset($_GET['story_id'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only story selection query param; ownership checked below.
            $story_id = absint($_GET['story_id']);
            $draft = hw_cs_empty_identity_wizard_state();
            if (
                $story_id > 0
                && function_exists('hw_cs_user_owns_story')
                && hw_cs_user_owns_story($user_id, $story_id)
                && function_exists('hw_cs_hydrate_identity_from_story')
            ) {
                $draft = hw_cs_hydrate_identity_from_story($draft, $story_id);
                $story_id = absint($draft['story_id'] ?? $story_id);
            } elseif ($story_id > 0) {
                $story_id = 0;
            }
            return [
                'story_id' => $story_id,
                'draft' => $draft,
            ];
        }

        $draft = function_exists('hw_cs_get_identity_wizard_state')
            ? hw_cs_get_identity_wizard_state($user_id)
            : hw_cs_empty_identity_wizard_state();
        if (absint($draft['story_id'] ?? 0) > 0) {
            $draft = hw_cs_empty_identity_wizard_state();
        }

        return [
            'story_id' => 0,
            'draft' => $draft,
        ];
    }
}

if (!function_exists('hw_cs_get_identity_wizard_state')) {
    /**
     * @return array<string,mixed>
     */
    function hw_cs_get_identity_wizard_state($user_id) {
        $user_id = absint($user_id);
        $state = (array) get_user_meta($user_id, hw_cs_identity_draft_meta_key(), true);
        return [
            'story_id' => absint($state['story_id'] ?? 0),
            'title' => sanitize_text_field((string) ($state['title'] ?? '')),
            'subtitle' => sanitize_text_field((string) ($state['subtitle'] ?? '')),
            'pitch' => sanitize_textarea_field((string) ($state['pitch'] ?? '')),
            'synopsis' => sanitize_textarea_field((string) ($state['synopsis'] ?? '')),
            'language' => sanitize_key((string) ($state['language'] ?? 'english')),
            'story_status' => sanitize_key((string) ($state['story_status'] ?? 'draft')),
            'content_rating' => sanitize_key((string) ($state['content_rating'] ?? '')),
            'ai_disclosure' => sanitize_key((string) ($state['ai_disclosure'] ?? 'human_written')) ?: 'human_written',
            'content_warnings' => array_values(array_filter(array_map('sanitize_text_field', (array) ($state['content_warnings'] ?? [])))),
            'original_language' => sanitize_text_field((string) ($state['original_language'] ?? '')),
            'alternate_title' => sanitize_text_field((string) ($state['alternate_title'] ?? '')),
        ];
    }
}

if (!function_exists('hw_cs_sanitize_identity_payload')) {
    /**
     * @param array<string,mixed> $source
     * @param bool $strict
     * @return array{errors:array<string,string>,data:array<string,mixed>}
     */
    function hw_cs_sanitize_identity_payload(array $source, bool $strict = false, bool $onboarding_draft = false) {
        $allowed_status = ['draft', 'ongoing', 'completed'];
        $allowed_rating = ['', 'everyone', 'teen', 'mature', 'explicit'];
        $allowed_lang = ['english', 'spanish', 'french', 'german'];
        $allowed_ai_disclosure = ['human_written', 'ai_assisted_editing', 'ai_generated'];

        $data = [
            'title' => sanitize_text_field((string) ($source['title'] ?? '')),
            'subtitle' => sanitize_text_field((string) ($source['subtitle'] ?? '')),
            'pitch' => sanitize_textarea_field((string) ($source['pitch'] ?? '')),
            'synopsis' => sanitize_textarea_field((string) ($source['synopsis'] ?? '')),
            'language' => sanitize_key((string) ($source['language'] ?? 'english')),
            'story_status' => sanitize_key((string) ($source['story_status'] ?? 'draft')),
            'content_rating' => sanitize_key((string) ($source['content_rating'] ?? '')),
            'ai_disclosure' => sanitize_key((string) ($source['ai_disclosure'] ?? 'human_written')),
            'content_warnings' => array_values(array_unique(array_filter(array_map(static function ($value) {
                return sanitize_text_field((string) $value);
            }, (array) ($source['content_warnings'] ?? []))))),
            'original_language' => sanitize_text_field((string) ($source['original_language'] ?? '')),
            'alternate_title' => sanitize_text_field((string) ($source['alternate_title'] ?? '')),
            'story_id' => absint($source['story_id'] ?? 0),
        ];

        if (!in_array($data['language'], $allowed_lang, true)) {
            $data['language'] = 'english';
        }
        if (!in_array($data['story_status'], $allowed_status, true)) {
            $data['story_status'] = 'draft';
        }
        if (!in_array($data['content_rating'], $allowed_rating, true)) {
            $data['content_rating'] = '';
        }
        if (!in_array($data['ai_disclosure'], $allowed_ai_disclosure, true)) {
            $data['ai_disclosure'] = 'human_written';
        }

        $errors = [];
        if ($strict) {
            if ($data['title'] === '') {
                $errors['title'] = __('Story title is required.', 'default');
            }
            if ($data['synopsis'] === '') {
                $errors['synopsis'] = __('Description is required.', 'default');
            } elseif (mb_strlen($data['synopsis']) > 2000) {
                $errors['synopsis'] = __('Description must be 2,000 characters or fewer.', 'default');
            }
            if (!$onboarding_draft) {
                if ($data['subtitle'] === '') {
                    $errors['subtitle'] = __('Subtitle / hook is required.', 'default');
                }
                if ($data['content_rating'] === '') {
                    $errors['content_rating'] = __('Content rating is required.', 'default');
                }
            }
        }

        return [
            'errors' => $errors,
            'data' => $data,
        ];
    }
}

if (!function_exists('hw_cs_save_identity_wizard_state')) {
    /**
     * @param array<string,mixed> $state
     */
    function hw_cs_save_identity_wizard_state($user_id, array $state) {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        update_user_meta($user_id, hw_cs_identity_draft_meta_key(), $state);
    }
}

if (!function_exists('hw_cs_identity_post_from_state')) {
    /**
     * @param array<string,mixed> $data
     * @param bool $require_strict
     * @return array{ok:bool,story_id?:int,errors?:array<string,string>,message?:string}
     */
    function hw_cs_identity_post_from_state($user_id, array $data, $require_strict = false) {
        $user_id = absint($user_id);
        if ($user_id <= 0 || !current_user_can('edit_posts')) {
            return ['ok' => false, 'message' => __('You do not have permission to create stories.', 'default')];
        }

        $existing = hw_cs_get_identity_wizard_state($user_id);
        $story_id = array_key_exists('story_id', $data)
            ? absint($data['story_id'])
            : absint($existing['story_id'] ?? 0);
        if ($story_id > 0 && !hw_cs_user_owns_story($user_id, $story_id)) {
            $story_id = 0;
        }
        $post_title = $data['title'] !== '' ? $data['title'] : __('Untitled Story Draft', 'default');
        // post_excerpt mirrors the hook for WP excerpt APIs; cards read hw_story_subtitle.
        $post_excerpt = $data['subtitle'] !== '' ? $data['subtitle'] : '';

        if ($story_id > 0 && get_post_type($story_id) === 'story') {
            wp_update_post([
                'ID' => $story_id,
                'post_title' => $post_title,
                'post_excerpt' => $post_excerpt,
            ]);
        } else {
            $inserted = wp_insert_post([
                'post_type' => 'story',
                'post_status' => 'draft',
                'post_title' => $post_title,
                'post_excerpt' => $post_excerpt,
                'post_author' => $user_id,
                'post_content' => '',
            ], true);
            if (is_wp_error($inserted) || !$inserted) {
                return ['ok' => false, 'message' => __('Could not create the story draft.', 'default')];
            }
            $story_id = (int) $inserted;
        }

        update_post_meta($story_id, 'hw_story_subtitle', (string) $data['subtitle']);
        update_post_meta($story_id, 'hw_story_synopsis', (string) $data['synopsis']);
        update_post_meta($story_id, 'hw_story_language', (string) $data['language']);
        update_post_meta($story_id, 'hw_story_content_rating', (string) $data['content_rating']);
        update_post_meta($story_id, 'hw_story_ai_disclosure', (string) ($data['ai_disclosure'] ?? 'human_written'));
        update_post_meta($story_id, 'hw_story_original_language', (string) $data['original_language']);
        update_post_meta($story_id, 'hw_story_alternate_title', (string) $data['alternate_title']);
        update_post_meta($story_id, 'hw_story_content_warnings', (array) $data['content_warnings']);
        update_post_meta($story_id, 'story_status', (string) $data['story_status']);

        if (taxonomy_exists('story_status')) {
            $status_slug = $data['story_status'] === 'completed'
                ? 'completed'
                : ($data['story_status'] === 'ongoing' ? 'ongoing' : 'draft');
            $term = term_exists($status_slug, 'story_status');
            if (!$term) {
                wp_insert_term(ucfirst($status_slug), 'story_status', ['slug' => $status_slug]);
            }
            wp_set_object_terms($story_id, [$status_slug], 'story_status', false);
        }

        $stored = array_merge($data, ['story_id' => $story_id]);
        hw_cs_save_identity_wizard_state($user_id, $stored);

        if ($require_strict) {
            update_post_meta($story_id, 'hw_create_story_step', 2);
        }

        return ['ok' => true, 'story_id' => $story_id];
    }
}

if (!function_exists('hw_cs_ajax_identity_autosave')) {
    function hw_cs_ajax_identity_autosave() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
            wp_send_json_error(['message' => __('Your account is restricted from creating or publishing stories.', 'default')], 403);
        }
        $payload = [
            'story_id' => isset($_POST['story_id']) ? absint($_POST['story_id']) : 0,
            'title' => isset($_POST['title']) ? sanitize_text_field((string) wp_unslash($_POST['title'])) : '',
            'subtitle' => isset($_POST['subtitle']) ? sanitize_text_field((string) wp_unslash($_POST['subtitle'])) : '',
            'pitch' => isset($_POST['pitch']) ? sanitize_text_field((string) wp_unslash($_POST['pitch'])) : '',
            'synopsis' => isset($_POST['synopsis']) ? sanitize_textarea_field((string) wp_unslash($_POST['synopsis'])) : '',
            'language' => isset($_POST['language']) ? sanitize_key((string) wp_unslash($_POST['language'])) : 'english',
            'story_status' => isset($_POST['story_status']) ? sanitize_key((string) wp_unslash($_POST['story_status'])) : 'draft',
            'content_rating' => isset($_POST['content_rating']) ? sanitize_key((string) wp_unslash($_POST['content_rating'])) : '',
            'ai_disclosure' => isset($_POST['ai_disclosure']) ? sanitize_key((string) wp_unslash($_POST['ai_disclosure'])) : 'human_written',
            'content_warnings' => isset($_POST['content_warnings']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['content_warnings'])) : [],
            'original_language' => isset($_POST['original_language']) ? sanitize_text_field((string) wp_unslash($_POST['original_language'])) : '',
            'alternate_title' => isset($_POST['alternate_title']) ? sanitize_text_field((string) wp_unslash($_POST['alternate_title'])) : '',
            'context' => isset($_POST['context']) ? sanitize_key((string) wp_unslash($_POST['context'])) : '',
        ];
        $sanitized = hw_cs_sanitize_identity_payload($payload, false);
        $existing = hw_cs_get_identity_wizard_state(get_current_user_id());
        $merged = array_merge($existing, $sanitized['data']);
        if (array_key_exists('story_id', $sanitized['data'])) {
            $merged['story_id'] = absint($sanitized['data']['story_id']);
        }
        hw_cs_save_identity_wizard_state(get_current_user_id(), $merged);
        wp_send_json_success(['message' => __('Auto-saved.', 'default')]);
    }
}

if (!function_exists('hw_cs_ajax_identity_save_draft')) {
    function hw_cs_ajax_identity_save_draft() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
            wp_send_json_error(['message' => __('Your account is restricted from creating or publishing stories.', 'default')], 403);
        }
        $payload = [
            'story_id' => isset($_POST['story_id']) ? absint($_POST['story_id']) : 0,
            'title' => isset($_POST['title']) ? sanitize_text_field((string) wp_unslash($_POST['title'])) : '',
            'subtitle' => isset($_POST['subtitle']) ? sanitize_text_field((string) wp_unslash($_POST['subtitle'])) : '',
            'pitch' => isset($_POST['pitch']) ? sanitize_text_field((string) wp_unslash($_POST['pitch'])) : '',
            'synopsis' => isset($_POST['synopsis']) ? sanitize_textarea_field((string) wp_unslash($_POST['synopsis'])) : '',
            'language' => isset($_POST['language']) ? sanitize_key((string) wp_unslash($_POST['language'])) : 'english',
            'story_status' => isset($_POST['story_status']) ? sanitize_key((string) wp_unslash($_POST['story_status'])) : 'draft',
            'content_rating' => isset($_POST['content_rating']) ? sanitize_key((string) wp_unslash($_POST['content_rating'])) : '',
            'ai_disclosure' => isset($_POST['ai_disclosure']) ? sanitize_key((string) wp_unslash($_POST['ai_disclosure'])) : 'human_written',
            'content_warnings' => isset($_POST['content_warnings']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['content_warnings'])) : [],
            'original_language' => isset($_POST['original_language']) ? sanitize_text_field((string) wp_unslash($_POST['original_language'])) : '',
            'alternate_title' => isset($_POST['alternate_title']) ? sanitize_text_field((string) wp_unslash($_POST['alternate_title'])) : '',
            'context' => isset($_POST['context']) ? sanitize_key((string) wp_unslash($_POST['context'])) : '',
            'onboarding_nonce' => isset($_POST['onboarding_nonce']) ? sanitize_text_field((string) wp_unslash($_POST['onboarding_nonce'])) : '',
        ];
        $sanitized = hw_cs_sanitize_identity_payload($payload, false);
        $onboarding_draft = hw_cs_is_onboarding_draft_request($payload);
        $required = hw_cs_sanitize_identity_payload($payload, true, $onboarding_draft);
        if (!empty($required['errors'])) {
            wp_send_json_error([
                'message' => __('Add a title and description before saving the draft.', 'default'),
                'errors' => $required['errors'],
            ], 400);
        }
        $created = hw_cs_identity_post_from_state(get_current_user_id(), $sanitized['data'], false);
        if (!$created['ok']) {
            wp_send_json_error(['message' => $created['message'] ?? __('Could not save draft.', 'default')]);
        }
        $story_id = (int) ($created['story_id'] ?? 0);
        $primary_genre = isset($_POST['primary_genre']) ? absint(wp_unslash($_POST['primary_genre'])) : 0;
        if ($story_id > 0 && $primary_genre > 0 && function_exists('hw_cs_apply_genre_discovery')) {
            if (isset($_POST['secondary_genres'])) {
                $secondary_genres = array_map('absint', (array) wp_unslash($_POST['secondary_genres']));
            } else {
                $secondary_genres = [];
                if (taxonomy_exists('genre')) {
                    $current_genres = wp_get_object_terms($story_id, 'genre', ['fields' => 'ids']);
                    if (!is_wp_error($current_genres) && is_array($current_genres)) {
                        foreach ($current_genres as $genre_id) {
                            $genre_id = absint($genre_id);
                            if ($genre_id > 0 && $genre_id !== $primary_genre) {
                                $secondary_genres[] = $genre_id;
                            }
                        }
                    }
                }
            }
            $tag_ids = isset($_POST['tag_ids'])
                ? array_map('absint', (array) wp_unslash($_POST['tag_ids']))
                : [];
            $genre_result = hw_cs_apply_genre_discovery($story_id, [
                'primary_genre' => $primary_genre,
                'secondary_genres' => $secondary_genres,
                'tag_ids' => $tag_ids,
            ], true);
            if (empty($genre_result['ok'])) {
                wp_send_json_error([
                    'message' => $genre_result['message'] ?? __('Could not save the primary genre.', 'default'),
                    'errors' => $genre_result['errors'] ?? [],
                    'story_id' => $story_id,
                ]);
            }
        }
        $redirect_args = array_merge(
            [
                'hw_cs_flow' => 'fresh',
                'hw_cs_step' => 'review-launch',
                'story_id' => $story_id,
            ],
            hw_cs_onboarding_draft_context_args($payload)
        );
        wp_send_json_success([
            'message' => __('Story draft saved.', 'default'),
            'story_id' => $story_id,
            'redirect' => hw_author_dashboard_create_story_url($redirect_args),
        ]);
    }
}

if (!function_exists('hw_cs_wizard_completion_gaps')) {
    /**
     * Required items still missing before Review & Launch can finish.
     *
     * @param int $story_id
     * @param int $user_id
     * @return array<int, array{key:string,label:string,step:string,message:string}>
     */
    function hw_cs_wizard_completion_gaps($story_id = 0, $user_id = 0) {
        $story_id = absint($story_id);
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            $user_id = get_current_user_id();
        }

        $title = '';
        $subtitle = '';
        $synopsis = '';
        $rating = '';
        $primary_genre = 0;

        if ($story_id > 0 && get_post_type($story_id) === 'story') {
            $title = trim((string) get_the_title($story_id));
            if ($title === __('Untitled Story Draft', 'default')) {
                $title = '';
            }
            $subtitle = trim((string) get_post_meta($story_id, 'hw_story_subtitle', true));
            $synopsis = trim((string) get_post_meta($story_id, 'hw_story_synopsis', true));
            $rating = sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true));
            if (taxonomy_exists('genre')) {
                $terms = wp_get_object_terms($story_id, 'genre', ['fields' => 'ids']);
                if (!is_wp_error($terms) && !empty($terms)) {
                    $primary_genre = absint($terms[0]);
                }
            }
        } elseif (function_exists('hw_cs_get_identity_wizard_state')) {
            $state = hw_cs_get_identity_wizard_state($user_id);
            $title = trim((string) ($state['title'] ?? ''));
            $subtitle = trim((string) ($state['subtitle'] ?? ''));
            $synopsis = trim((string) ($state['synopsis'] ?? ''));
            $rating = sanitize_key((string) ($state['content_rating'] ?? ''));
        }

        $gaps = [];
        if ($title === '') {
            $gaps[] = [
                'key' => 'title',
                'label' => __('Story title', 'default'),
                'step' => 'identity',
                'message' => __('Story title is required.', 'default'),
            ];
        }
        if ($subtitle === '') {
            $gaps[] = [
                'key' => 'subtitle',
                'label' => __('Subtitle / hook', 'default'),
                'step' => 'identity',
                'message' => __('Subtitle / hook is required.', 'default'),
            ];
        }
        if ($synopsis === '') {
            $gaps[] = [
                'key' => 'synopsis',
                'label' => __('Full synopsis', 'default'),
                'step' => 'identity',
                'message' => __('Full synopsis is required.', 'default'),
            ];
        }
        if ($rating === '') {
            $gaps[] = [
                'key' => 'content_rating',
                'label' => __('Content rating', 'default'),
                'step' => 'identity',
                'message' => __('Content rating is required.', 'default'),
            ];
        }

        $has_genres = taxonomy_exists('genre') && function_exists('hw_cs_get_genre_terms') && !empty(hw_cs_get_genre_terms());
        if ($has_genres && $primary_genre <= 0) {
            $gaps[] = [
                'key' => 'primary_genre',
                'label' => __('Primary genre', 'default'),
                'step' => 'genre-discovery',
                'message' => __('Primary genre is required.', 'default'),
            ];
        }

        return $gaps;
    }
}

if (!function_exists('hw_cs_ajax_identity_next_step')) {
    function hw_cs_ajax_identity_next_step() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
            wp_send_json_error(['message' => __('Your account is restricted from creating or publishing stories.', 'default')], 403);
        }
        $target_step = isset($_POST['target_step']) ? sanitize_key((string) wp_unslash($_POST['target_step'])) : 'genre-discovery';
        if (!function_exists('hw_cs_normalize_wizard_step')) {
            $target_step = 'genre-discovery';
        } else {
            $target_step = hw_cs_normalize_wizard_step($target_step);
        }
        $payload = [
            'story_id' => isset($_POST['story_id']) ? absint($_POST['story_id']) : 0,
            'title' => isset($_POST['title']) ? sanitize_text_field((string) wp_unslash($_POST['title'])) : '',
            'subtitle' => isset($_POST['subtitle']) ? sanitize_text_field((string) wp_unslash($_POST['subtitle'])) : '',
            'pitch' => isset($_POST['pitch']) ? sanitize_text_field((string) wp_unslash($_POST['pitch'])) : '',
            'synopsis' => isset($_POST['synopsis']) ? sanitize_textarea_field((string) wp_unslash($_POST['synopsis'])) : '',
            'language' => isset($_POST['language']) ? sanitize_key((string) wp_unslash($_POST['language'])) : 'english',
            'story_status' => isset($_POST['story_status']) ? sanitize_key((string) wp_unslash($_POST['story_status'])) : 'draft',
            'content_rating' => isset($_POST['content_rating']) ? sanitize_key((string) wp_unslash($_POST['content_rating'])) : '',
            'ai_disclosure' => isset($_POST['ai_disclosure']) ? sanitize_key((string) wp_unslash($_POST['ai_disclosure'])) : 'human_written',
            'content_warnings' => isset($_POST['content_warnings']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['content_warnings'])) : [],
            'original_language' => isset($_POST['original_language']) ? sanitize_text_field((string) wp_unslash($_POST['original_language'])) : '',
            'alternate_title' => isset($_POST['alternate_title']) ? sanitize_text_field((string) wp_unslash($_POST['alternate_title'])) : '',
            'context' => isset($_POST['context']) ? sanitize_key((string) wp_unslash($_POST['context'])) : '',
            'onboarding_nonce' => isset($_POST['onboarding_nonce']) ? sanitize_text_field((string) wp_unslash($_POST['onboarding_nonce'])) : '',
        ];
        $onboarding_draft = hw_cs_is_onboarding_draft_request($payload);
        // Soft save — navigation is free; Review & Launch gates finish.
        $sanitized = hw_cs_sanitize_identity_payload($payload, false);
        $missing = hw_cs_sanitize_identity_payload($payload, true, $onboarding_draft);
        $created = hw_cs_identity_post_from_state(get_current_user_id(), $sanitized['data'], false);
        if (!$created['ok']) {
            wp_send_json_error(['message' => $created['message'] ?? __('Could not continue to the next step.', 'default')]);
        }
        $story_id = (int) ($created['story_id'] ?? 0);
        $redirect_args = [
            'hw_cs_flow' => 'fresh',
            'hw_cs_step' => $target_step,
            'story_id' => $story_id,
        ];
        $redirect_args = array_merge($redirect_args, hw_cs_onboarding_draft_context_args($payload));
        $redirect = hw_author_dashboard_create_story_url($redirect_args);
        wp_send_json_success([
            'message' => !empty($missing['errors'])
                ? __('Progress saved. Required fields are still missing — you can finish them before Review & Launch.', 'default')
                : __('Identity saved. Continue to the next step.', 'default'),
            'story_id' => $story_id,
            'redirect' => $redirect,
            'complete' => empty($missing['errors']),
            'errors' => $missing['errors'],
            'gaps' => hw_cs_wizard_completion_gaps($story_id, get_current_user_id()),
        ]);
    }
}

if (!function_exists('hw_cs_user_owns_story')) {
    function hw_cs_user_owns_story($user_id, $story_id) {
        $user_id = absint($user_id);
        $story_id = absint($story_id);
        if ($user_id <= 0 || $story_id <= 0) {
            return false;
        }
        $post = get_post($story_id);
        if (!$post || $post->post_type !== 'story') {
            return false;
        }
        if ((int) $post->post_author === $user_id) {
            return true;
        }
        return current_user_can('edit_post', $story_id);
    }
}

if (!function_exists('hw_cs_apply_genre_discovery')) {
    /**
     * @param int   $story_id
     * @param array $payload
     * @param bool  $strict When false, missing primary genre still saves progress.
     * @return array{ok:bool,errors?:array<string,string>,message?:string}
     */
    function hw_cs_apply_genre_discovery($story_id, array $payload, $strict = true) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return ['ok' => false, 'message' => __('Missing story draft.', 'default')];
        }

        $errors = [];
        $primary = absint($payload['primary_genre'] ?? 0);
        $secondary = array_values(array_unique(array_filter(array_map('absint', (array) ($payload['secondary_genres'] ?? [])))));
        $secondary = array_values(array_filter($secondary, static function ($id) use ($primary) {
            return $id > 0 && $id !== $primary;
        }));
        if (count($secondary) > 3) {
            $errors['secondary_genres'] = __('You can select up to 3 secondary genres.', 'default');
            $secondary = array_slice($secondary, 0, 3);
        }

        $has_genres = taxonomy_exists('genre') && !empty(hw_cs_get_genre_terms());
        if ($has_genres && $primary <= 0) {
            $errors['primary_genre'] = __('Primary genre is required.', 'default');
        }
        if ($strict && !empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'message' => __('Please complete required fields.', 'default')];
        }

        if (taxonomy_exists('genre')) {
            $genre_ids = [];
            if ($primary > 0) {
                $genre_ids[] = $primary;
            }
            foreach ($secondary as $gid) {
                $genre_ids[] = $gid;
            }
            wp_set_object_terms($story_id, array_values(array_unique($genre_ids)), 'genre', false);
        }

        $tag_ids = array_values(array_unique(array_filter(array_map('absint', (array) ($payload['tag_ids'] ?? [])))));
        if (taxonomy_exists('story_tag')) {
            wp_set_object_terms($story_id, $tag_ids, 'story_tag', false);
        }

        update_post_meta($story_id, 'hw_create_story_step', 3);
        return [
            'ok' => true,
            'errors' => $errors,
            'complete' => empty($errors),
        ];
    }
}

if (!function_exists('hw_cs_ajax_genre_next_step')) {
    function hw_cs_ajax_genre_next_step() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
            wp_send_json_error(['message' => __('Your account is restricted from creating or publishing stories.', 'default')], 403);
        }
        $user_id = get_current_user_id();
        $story_id = absint($_POST['story_id'] ?? 0);
        $target_step = isset($_POST['target_step']) ? sanitize_key((string) wp_unslash($_POST['target_step'])) : 'branding';
        if (function_exists('hw_cs_normalize_wizard_step')) {
            $target_step = hw_cs_normalize_wizard_step($target_step);
        }

        // Soft-create an untitled draft so users can preview later steps freely.
        if ($story_id <= 0) {
            $created = hw_cs_identity_post_from_state($user_id, hw_cs_sanitize_identity_payload([
                'story_id' => 0,
                'title' => '',
                'subtitle' => '',
                'synopsis' => '',
                'language' => 'english',
                'story_status' => 'draft',
                'content_rating' => '',
                'content_warnings' => [],
            ], false)['data'], false);
            if (!$created['ok']) {
                wp_send_json_error(['message' => $created['message'] ?? __('Could not create a story draft.', 'default')]);
            }
            $story_id = (int) ($created['story_id'] ?? 0);
        }
        if (!hw_cs_user_owns_story($user_id, $story_id)) {
            wp_send_json_error(['message' => __('You cannot edit this story draft.', 'default')], 403);
        }

        $payload = [
            'primary_genre' => absint($_POST['primary_genre'] ?? 0),
            'secondary_genres' => isset($_POST['secondary_genres']) ? array_map('absint', (array) wp_unslash($_POST['secondary_genres'])) : [],
            'tag_ids' => isset($_POST['tag_ids']) ? array_map('absint', (array) wp_unslash($_POST['tag_ids'])) : [],
        ];
        $result = hw_cs_apply_genre_discovery($story_id, $payload, true);
        if (!$result['ok']) {
            wp_send_json_error([
                'message' => $result['message'] ?? __('Could not save genres.', 'default'),
                'errors' => $result['errors'] ?? [],
            ]);
        }

        $redirect_args = [
            'hw_cs_flow' => 'fresh',
            'hw_cs_step' => $target_step,
            'story_id' => $story_id,
        ];
        $redirect_args = array_merge($redirect_args, hw_cs_onboarding_draft_context_args([
            'context' => isset($_POST['context']) ? sanitize_key(wp_unslash($_POST['context'])) : '',
            'onboarding_nonce' => isset($_POST['onboarding_nonce']) ? sanitize_text_field(wp_unslash($_POST['onboarding_nonce'])) : '',
        ]));
        $redirect = hw_author_dashboard_create_story_url($redirect_args);
        wp_send_json_success([
            'message' => !empty($result['errors'])
                ? __('Progress saved. A primary genre is still needed before you can finish.', 'default')
                : __('Discovery details saved.', 'default'),
            'story_id' => $story_id,
            'redirect' => $redirect,
            'complete' => !empty($result['complete']),
            'errors' => $result['errors'] ?? [],
            'gaps' => hw_cs_wizard_completion_gaps($story_id, $user_id),
        ]);
    }
}

if (!function_exists('hw_cs_ajax_branding_next_step')) {
    function hw_cs_ajax_branding_next_step() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
            wp_send_json_error(['message' => __('Your account is restricted from creating or publishing stories.', 'default')], 403);
        }
        $user_id = get_current_user_id();
        $story_id = absint($_POST['story_id'] ?? 0);
        if ($story_id <= 0) {
            wp_send_json_error(['message' => __('Missing story draft. Complete Story Setup first.', 'default')], 400);
        }
        if (!hw_cs_user_owns_story($user_id, $story_id)) {
            wp_send_json_error(['message' => __('You cannot edit this story draft.', 'default')], 403);
        }

        if (!empty($_FILES['cover']['tmp_name'])) {
            $upload = hw_cs_handle_cover_upload();
            if (empty($upload['ok'])) {
                wp_send_json_error(['message' => $upload['error'] ?? __('Cover upload failed.', 'default')]);
            }
            $aid = (int) ($upload['attachment_id'] ?? 0);
            if ($aid > 0) {
                set_post_thumbnail($story_id, $aid);
            }
        }

        update_post_meta($story_id, 'hw_create_story_step', 4);
        $redirect_args = [
            'hw_cs_flow' => 'fresh',
            'hw_cs_step' => 'chapters',
            'story_id' => $story_id,
        ];
        $redirect_args = array_merge($redirect_args, hw_cs_onboarding_draft_context_args([
            'context' => isset($_POST['context']) ? sanitize_key(wp_unslash($_POST['context'])) : '',
            'onboarding_nonce' => isset($_POST['onboarding_nonce']) ? sanitize_text_field(wp_unslash($_POST['onboarding_nonce'])) : '',
        ]));
        $redirect = hw_author_dashboard_create_story_url($redirect_args);
        $thumb = get_the_post_thumbnail_url($story_id, 'medium');
        wp_send_json_success([
            'message' => __('Cover saved.', 'default'),
            'story_id' => $story_id,
            'cover_url' => $thumb ? (string) $thumb : '',
            'redirect' => $redirect,
        ]);
    }
}

if (!function_exists('hw_cs_ajax_reader_experience_save')) {
    function hw_cs_ajax_reader_experience_save() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
            wp_send_json_error(['message' => __('Your account is restricted from creating or publishing stories.', 'default')], 403);
        }
        $user_id = get_current_user_id();
        $story_id = absint($_POST['story_id'] ?? 0);
        if (!hw_cs_user_owns_story($user_id, $story_id)) {
            wp_send_json_error(['message' => __('You cannot edit this story draft.', 'default')], 403);
        }
        $comments = !empty($_POST['comments_enabled']) ? '1' : '0';
        $ratings = !empty($_POST['ratings_enabled']) ? '1' : '0';
        update_post_meta($story_id, 'hw_story_comments_enabled', $comments);
        update_post_meta($story_id, 'hw_story_ratings_enabled', $ratings);
        update_post_meta($story_id, 'hw_create_story_step', 5);
        $redirect_args = [
            'hw_cs_flow' => 'fresh',
            'hw_cs_step' => 'monetization',
            'story_id' => $story_id,
        ];
        $redirect_args = array_merge($redirect_args, hw_cs_onboarding_draft_context_args([
            'context' => isset($_POST['context']) ? sanitize_key(wp_unslash($_POST['context'])) : '',
            'onboarding_nonce' => isset($_POST['onboarding_nonce']) ? sanitize_text_field(wp_unslash($_POST['onboarding_nonce'])) : '',
        ]));
        $redirect = hw_author_dashboard_create_story_url($redirect_args);
        wp_send_json_success(['redirect' => $redirect, 'story_id' => $story_id]);
    }
}

if (!function_exists('hw_cs_ajax_monetization_save')) {
    function hw_cs_ajax_monetization_save() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        if (function_exists('hw_moderation_user_is_ugc_banned') && hw_moderation_user_is_ugc_banned(get_current_user_id())) {
            wp_send_json_error(['message' => __('Your account is restricted from creating or publishing stories.', 'default')], 403);
        }
        $user_id = get_current_user_id();
        $story_id = absint($_POST['story_id'] ?? 0);
        if (!hw_cs_user_owns_story($user_id, $story_id)) {
            wp_send_json_error(['message' => __('You cannot edit this story draft.', 'default')], 403);
        }
        $url = isset($_POST['support_url']) ? esc_url_raw(wp_unslash((string) $_POST['support_url'])) : '';
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            delete_post_meta($story_id, 'hw_support_url');
        } else {
            update_post_meta($story_id, 'hw_support_url', $url);
        }
        update_post_meta($story_id, 'hw_create_story_step', 6);
        $redirect_args = [
            'hw_cs_flow' => 'fresh',
            'hw_cs_step' => 'publishing',
            'story_id' => $story_id,
        ];
        $redirect_args = array_merge($redirect_args, hw_cs_onboarding_draft_context_args([
            'context' => isset($_POST['context']) ? sanitize_key(wp_unslash($_POST['context'])) : '',
            'onboarding_nonce' => isset($_POST['onboarding_nonce']) ? sanitize_text_field(wp_unslash($_POST['onboarding_nonce'])) : '',
        ]));
        $redirect = hw_author_dashboard_create_story_url($redirect_args);
        wp_send_json_success(['redirect' => $redirect, 'story_id' => $story_id]);
    }
}
