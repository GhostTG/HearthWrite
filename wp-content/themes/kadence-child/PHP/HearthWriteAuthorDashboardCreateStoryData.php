<?php
/**
 * Author Dashboard — Create Story (Story Forge) data and AJAX.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_author_dashboard_create_story_url')) {
    function hw_author_dashboard_create_story_url(array $query = []) {
        return hw_author_dashboard_panel_url('create-story', $query);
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
        } elseif (mb_strlen($description) > 300) {
            $errors['description'] = __('Short description must be 300 characters or fewer.', 'default');
        }

        $primary_genre = absint($payload['primary_genre'] ?? 0);
        if ($primary_genre <= 0) {
            $errors['primary_genre'] = __('Primary genre is required.', 'default');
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

if (!function_exists('hw_cs_handle_cover_upload')) {
    /**
     * @return array{ok:bool,attachment_id?:int,url?:string,error?:string}
     */
    function hw_cs_handle_cover_upload() {
        if (empty($_FILES['cover']) || !isset($_FILES['cover']['tmp_name']) || !is_uploaded_file($_FILES['cover']['tmp_name'])) {
            return ['ok' => false, 'error' => __('No cover file received.', 'default')];
        }

        $file = $_FILES['cover'];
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

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $overrides = ['test_form' => false];
        $attachment_id = media_handle_upload('cover', 0);
        if (is_wp_error($attachment_id)) {
            return ['ok' => false, 'error' => $attachment_id->get_error_message()];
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
     * @return array{ok:bool,story_id?:int,redirect?:string,message?:string}
     */
    function hw_cs_create_story_from_payload($author_id, array $payload, $cover_attachment_id = 0) {
        $author_id = absint($author_id);
        if ($author_id <= 0 || !current_user_can('edit_posts')) {
            return ['ok' => false, 'message' => __('You do not have permission to create stories.', 'default')];
        }

        $validation = hw_cs_validate_story_payload($payload);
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
            'redirect' => hw_author_dashboard_panel_url('stories'),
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

        $payload = [
            'mode' => isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'fresh',
            'title' => isset($_POST['title']) ? wp_unslash($_POST['title']) : '',
            'description' => isset($_POST['description']) ? wp_unslash($_POST['description']) : '',
            'primary_genre' => isset($_POST['primary_genre']) ? wp_unslash($_POST['primary_genre']) : 0,
            'secondary_genres' => isset($_POST['secondary_genres']) ? (array) wp_unslash($_POST['secondary_genres']) : [],
            'tag_ids' => isset($_POST['tag_ids']) ? (array) wp_unslash($_POST['tag_ids']) : [],
            'warning_ids' => isset($_POST['warning_ids']) ? (array) wp_unslash($_POST['warning_ids']) : [],
            'mature_content' => !empty($_POST['mature_content']),
            'planned_status' => isset($_POST['planned_status']) ? sanitize_key(wp_unslash($_POST['planned_status'])) : 'ongoing',
            'ownership_confirmed' => !empty($_POST['ownership_confirmed']),
            'import_method' => isset($_POST['import_method']) ? sanitize_key(wp_unslash($_POST['import_method'])) : '',
            'import_source_url' => isset($_POST['import_source_url']) ? wp_unslash($_POST['import_source_url']) : '',
            'import_platform' => isset($_POST['import_platform']) ? wp_unslash($_POST['import_platform']) : '',
            'import_text' => isset($_POST['import_text']) ? wp_unslash($_POST['import_text']) : '',
            'import_file_name' => isset($_POST['import_file_name']) ? wp_unslash($_POST['import_file_name']) : '',
        ];

        $cover_id = 0;
        if (!empty($_FILES['cover']) && !empty($_FILES['cover']['tmp_name'])) {
            $upload = hw_cs_handle_cover_upload();
            if (!$upload['ok']) {
                wp_send_json_error(['message' => $upload['error'] ?? __('Cover upload failed.', 'default')]);
            }
            $cover_id = (int) ($upload['attachment_id'] ?? 0);
        }

        $result = hw_cs_create_story_from_payload(get_current_user_id(), $payload, $cover_id);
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
    function hw_cs_sanitize_identity_payload(array $source, $strict = false) {
        $allowed_status = ['draft', 'ongoing', 'completed'];
        $allowed_rating = ['', 'everyone', 'teen', 'mature', 'explicit'];
        $allowed_lang = ['english', 'spanish', 'french', 'german'];

        $data = [
            'title' => sanitize_text_field((string) ($source['title'] ?? '')),
            'subtitle' => sanitize_text_field((string) ($source['subtitle'] ?? '')),
            'pitch' => sanitize_textarea_field((string) ($source['pitch'] ?? '')),
            'synopsis' => sanitize_textarea_field((string) ($source['synopsis'] ?? '')),
            'language' => sanitize_key((string) ($source['language'] ?? 'english')),
            'story_status' => sanitize_key((string) ($source['story_status'] ?? 'draft')),
            'content_rating' => sanitize_key((string) ($source['content_rating'] ?? '')),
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

        $errors = [];
        if ($strict) {
            if ($data['title'] === '') {
                $errors['title'] = __('Story title is required.', 'default');
            }
            if ($data['pitch'] === '') {
                $errors['pitch'] = __('Elevator pitch is required.', 'default');
            }
            if ($data['synopsis'] === '') {
                $errors['synopsis'] = __('Full synopsis is required.', 'default');
            }
            if ($data['content_rating'] === '') {
                $errors['content_rating'] = __('Content rating is required.', 'default');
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
        $story_id = absint($data['story_id'] ?? ($existing['story_id'] ?? 0));
        if ($story_id > 0 && !hw_cs_user_owns_story($user_id, $story_id)) {
            $story_id = 0;
        }
        $post_title = $data['title'] !== '' ? $data['title'] : __('Untitled Story Draft', 'default');
        $post_excerpt = $data['pitch'] !== '' ? $data['pitch'] : '';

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
        update_post_meta($story_id, 'hw_story_pitch', (string) $data['pitch']);
        update_post_meta($story_id, 'hw_story_synopsis', (string) $data['synopsis']);
        update_post_meta($story_id, 'hw_story_language', (string) $data['language']);
        update_post_meta($story_id, 'hw_story_content_rating', (string) $data['content_rating']);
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
        $payload = [
            'story_id' => isset($_POST['story_id']) ? absint($_POST['story_id']) : 0,
            'title' => isset($_POST['title']) ? wp_unslash($_POST['title']) : '',
            'subtitle' => isset($_POST['subtitle']) ? wp_unslash($_POST['subtitle']) : '',
            'pitch' => isset($_POST['pitch']) ? wp_unslash($_POST['pitch']) : '',
            'synopsis' => isset($_POST['synopsis']) ? wp_unslash($_POST['synopsis']) : '',
            'language' => isset($_POST['language']) ? wp_unslash($_POST['language']) : 'english',
            'story_status' => isset($_POST['story_status']) ? wp_unslash($_POST['story_status']) : 'draft',
            'content_rating' => isset($_POST['content_rating']) ? wp_unslash($_POST['content_rating']) : '',
            'content_warnings' => isset($_POST['content_warnings']) ? (array) wp_unslash($_POST['content_warnings']) : [],
            'original_language' => isset($_POST['original_language']) ? wp_unslash($_POST['original_language']) : '',
            'alternate_title' => isset($_POST['alternate_title']) ? wp_unslash($_POST['alternate_title']) : '',
        ];
        $sanitized = hw_cs_sanitize_identity_payload($payload, false);
        $existing = hw_cs_get_identity_wizard_state(get_current_user_id());
        hw_cs_save_identity_wizard_state(get_current_user_id(), array_merge($existing, $sanitized['data']));
        wp_send_json_success(['message' => __('Auto-saved.', 'default')]);
    }
}

if (!function_exists('hw_cs_ajax_identity_save_draft')) {
    function hw_cs_ajax_identity_save_draft() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        $payload = [
            'story_id' => isset($_POST['story_id']) ? absint($_POST['story_id']) : 0,
            'title' => isset($_POST['title']) ? wp_unslash($_POST['title']) : '',
            'subtitle' => isset($_POST['subtitle']) ? wp_unslash($_POST['subtitle']) : '',
            'pitch' => isset($_POST['pitch']) ? wp_unslash($_POST['pitch']) : '',
            'synopsis' => isset($_POST['synopsis']) ? wp_unslash($_POST['synopsis']) : '',
            'language' => isset($_POST['language']) ? wp_unslash($_POST['language']) : 'english',
            'story_status' => isset($_POST['story_status']) ? wp_unslash($_POST['story_status']) : 'draft',
            'content_rating' => isset($_POST['content_rating']) ? wp_unslash($_POST['content_rating']) : '',
            'content_warnings' => isset($_POST['content_warnings']) ? (array) wp_unslash($_POST['content_warnings']) : [],
            'original_language' => isset($_POST['original_language']) ? wp_unslash($_POST['original_language']) : '',
            'alternate_title' => isset($_POST['alternate_title']) ? wp_unslash($_POST['alternate_title']) : '',
        ];
        $sanitized = hw_cs_sanitize_identity_payload($payload, false);
        $created = hw_cs_identity_post_from_state(get_current_user_id(), $sanitized['data'], false);
        if (!$created['ok']) {
            wp_send_json_error(['message' => $created['message'] ?? __('Could not save draft.', 'default')]);
        }
        wp_send_json_success([
            'message' => __('Story draft saved.', 'default'),
            'story_id' => (int) ($created['story_id'] ?? 0),
        ]);
    }
}

if (!function_exists('hw_cs_ajax_identity_next_step')) {
    function hw_cs_ajax_identity_next_step() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        $payload = [
            'story_id' => isset($_POST['story_id']) ? absint($_POST['story_id']) : 0,
            'title' => isset($_POST['title']) ? wp_unslash($_POST['title']) : '',
            'subtitle' => isset($_POST['subtitle']) ? wp_unslash($_POST['subtitle']) : '',
            'pitch' => isset($_POST['pitch']) ? wp_unslash($_POST['pitch']) : '',
            'synopsis' => isset($_POST['synopsis']) ? wp_unslash($_POST['synopsis']) : '',
            'language' => isset($_POST['language']) ? wp_unslash($_POST['language']) : 'english',
            'story_status' => isset($_POST['story_status']) ? wp_unslash($_POST['story_status']) : 'draft',
            'content_rating' => isset($_POST['content_rating']) ? wp_unslash($_POST['content_rating']) : '',
            'content_warnings' => isset($_POST['content_warnings']) ? (array) wp_unslash($_POST['content_warnings']) : [],
            'original_language' => isset($_POST['original_language']) ? wp_unslash($_POST['original_language']) : '',
            'alternate_title' => isset($_POST['alternate_title']) ? wp_unslash($_POST['alternate_title']) : '',
        ];
        $sanitized = hw_cs_sanitize_identity_payload($payload, true);
        if (!empty($sanitized['errors'])) {
            wp_send_json_error([
                'message' => __('Please complete required fields.', 'default'),
                'errors' => $sanitized['errors'],
            ]);
        }
        $created = hw_cs_identity_post_from_state(get_current_user_id(), $sanitized['data'], true);
        if (!$created['ok']) {
            wp_send_json_error(['message' => $created['message'] ?? __('Could not continue to the next step.', 'default')]);
        }
        $redirect = hw_author_dashboard_create_story_url([
            'hw_cs_flow' => 'fresh',
            'hw_cs_step' => 'genre-discovery',
            'story_id' => (int) ($created['story_id'] ?? 0),
        ]);
        wp_send_json_success([
            'message' => __('Identity saved. Continue to Genre & Discovery.', 'default'),
            'story_id' => (int) ($created['story_id'] ?? 0),
            'redirect' => $redirect,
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
     * @return array{ok:bool,errors?:array<string,string>,message?:string}
     */
    function hw_cs_apply_genre_discovery($story_id, array $payload) {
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
        if (!empty($errors)) {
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
        return ['ok' => true];
    }
}

if (!function_exists('hw_cs_ajax_genre_next_step')) {
    function hw_cs_ajax_genre_next_step() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        $user_id = get_current_user_id();
        $story_id = absint($_POST['story_id'] ?? 0);
        if ($story_id <= 0) {
            $state = hw_cs_get_identity_wizard_state($user_id);
            $story_id = absint($state['story_id'] ?? 0);
        }
        if (!hw_cs_user_owns_story($user_id, $story_id)) {
            wp_send_json_error(['message' => __('You cannot edit this story draft.', 'default')], 403);
        }

        $payload = [
            'primary_genre' => absint($_POST['primary_genre'] ?? 0),
            'secondary_genres' => isset($_POST['secondary_genres']) ? (array) wp_unslash($_POST['secondary_genres']) : [],
            'tag_ids' => isset($_POST['tag_ids']) ? (array) wp_unslash($_POST['tag_ids']) : [],
        ];
        $result = hw_cs_apply_genre_discovery($story_id, $payload);
        if (!$result['ok']) {
            wp_send_json_error([
                'message' => $result['message'] ?? __('Could not save genres.', 'default'),
                'errors' => $result['errors'] ?? [],
            ]);
        }

        $redirect = hw_author_dashboard_create_story_url([
            'hw_cs_flow' => 'fresh',
            'hw_cs_step' => 'branding',
            'story_id' => $story_id,
        ]);
        wp_send_json_success([
            'message' => __('Discovery details saved.', 'default'),
            'story_id' => $story_id,
            'redirect' => $redirect,
        ]);
    }
}

if (!function_exists('hw_cs_ajax_branding_next_step')) {
    function hw_cs_ajax_branding_next_step() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
        $user_id = get_current_user_id();
        $story_id = absint($_POST['story_id'] ?? 0);
        if ($story_id <= 0) {
            $state = hw_cs_get_identity_wizard_state($user_id);
            $story_id = absint($state['story_id'] ?? 0);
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
        $redirect = hw_author_dashboard_create_story_url([
            'hw_cs_flow' => 'fresh',
            'hw_cs_step' => 'chapters',
            'story_id' => $story_id,
        ]);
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
        $redirect = hw_author_dashboard_create_story_url([
            'hw_cs_flow' => 'fresh',
            'hw_cs_step' => 'monetization',
            'story_id' => $story_id,
        ]);
        wp_send_json_success(['redirect' => $redirect, 'story_id' => $story_id]);
    }
}

if (!function_exists('hw_cs_ajax_monetization_save')) {
    function hw_cs_ajax_monetization_save() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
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
        $redirect = hw_author_dashboard_create_story_url([
            'hw_cs_flow' => 'fresh',
            'hw_cs_step' => 'publishing',
            'story_id' => $story_id,
        ]);
        wp_send_json_success(['redirect' => $redirect, 'story_id' => $story_id]);
    }
}

/* ═══════════════════════════════════════════════════════════════════
   Story Import — AJAX Handlers
   ═══════════════════════════════════════════════════════════════════ */

if (!function_exists('hw_import_ensure_parsers')) {
    function hw_import_ensure_parsers() {
        $base = trailingslashit(get_stylesheet_directory()) . 'PHP/';
        $parsers = $base . 'HearthWriteImportParsers.php';
        if (is_readable($parsers)) {
            require_once $parsers;
        }
        $url = $base . 'HearthWriteImportUrl.php';
        if (is_readable($url)) {
            require_once $url;
        }
    }
}

if (!function_exists('hw_import_temp_dir')) {
    function hw_import_temp_dir($user_id) {
        $upload_dir = wp_upload_dir();
        $dir = trailingslashit($upload_dir['basedir']) . 'hw-imports/' . absint($user_id);
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
            @file_put_contents($dir . '/.htaccess', "Deny from all\n");
            @file_put_contents($dir . '/index.php', "<?php // silence\n");
        }
        return $dir;
    }
}

if (!function_exists('hw_import_check_auth')) {
    function hw_import_check_auth() {
        check_ajax_referer('hw_create_story', 'nonce');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            wp_send_json_error(['message' => __('You must be signed in as a creator.', 'default')], 403);
        }
    }
}

/* ─── Upload + Parse ──────────────────────────────────────────────── */

if (!function_exists('hw_import_ajax_upload_file')) {
    function hw_import_ajax_upload_file() {
        hw_import_check_auth();
        hw_import_ensure_parsers();

        if (empty($_FILES['import_file']) || empty($_FILES['import_file']['tmp_name'])) {
            wp_send_json_error(['message' => __('No file was uploaded.', 'default')]);
        }

        $file = $_FILES['import_file'];
        $max = defined('HW_IMPORT_MAX_FILE_BYTES') ? HW_IMPORT_MAX_FILE_BYTES : (20 * 1024 * 1024);

        if ($file['size'] > $max) {
            wp_send_json_error(['message' => sprintf(
                __('File is too large. Maximum size is %sMB.', 'default'),
                round($max / (1024 * 1024))
            )]);
        }

        $original_name = sanitize_file_name($file['name']);
        $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
        $allowed = ['txt', 'md', 'docx', 'epub'];
        if (!in_array($ext, $allowed, true)) {
            wp_send_json_error(['message' => sprintf(
                __('Unsupported file type: .%s. Supported: %s', 'default'),
                esc_html($ext),
                implode(', ', $allowed)
            )]);
        }

        $user_id = get_current_user_id();
        $temp_dir = hw_import_temp_dir($user_id);
        $dest = $temp_dir . '/' . wp_unique_filename($temp_dir, $original_name);

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            wp_send_json_error(['message' => __('Could not save the uploaded file.', 'default')]);
        }

        $file_hash = hash_file('sha256', $dest);

        $duplicate = hw_import_find_duplicate($user_id, $file_hash);

        $parsed = hw_import_parse_file($dest, $original_name);

        if (!$parsed['ok']) {
            @unlink($dest);
            wp_send_json_error([
                'message' => !empty($parsed['warnings']) ? $parsed['warnings'][0] : __('Could not parse the file.', 'default'),
                'warnings' => $parsed['warnings'],
            ]);
        }

        $token = wp_generate_password(32, false);
        set_transient('hw_import_' . $token, [
            'user_id'       => $user_id,
            'file_path'     => $dest,
            'file_hash'     => $file_hash,
            'original_name' => $original_name,
            'source_type'   => $parsed['source_type'],
            'parsed'        => $parsed,
        ], 2 * HOUR_IN_SECONDS);

        wp_send_json_success([
            'token'          => $token,
            'import_status'  => !empty($parsed['warnings']) ? 'needs_review' : 'completed',
            'title'          => $parsed['title'],
            'author'         => $parsed['author'],
            'description'    => $parsed['description'],
            'chapter_count'  => count($parsed['chapters']),
            'word_count'     => $parsed['word_count'],
            'warnings'       => $parsed['warnings'],
            'chapters'       => array_map(function ($ch) {
                return [
                    'title'         => $ch['title'],
                    'order'         => $ch['order'],
                    'word_count'    => $ch['word_count'],
                    'needs_review'  => $ch['needs_review'],
                    'review_reason' => $ch['review_reason'],
                    'preview'       => mb_substr(wp_strip_all_tags($ch['content']), 0, 200),
                ];
            }, $parsed['chapters']),
            'duplicate'      => $duplicate,
            'source_type'    => $parsed['source_type'],
        ]);
    }
}

/* ─── Parse Pasted Text ───────────────────────────────────────────── */

if (!function_exists('hw_import_ajax_parse_paste')) {
    function hw_import_ajax_parse_paste() {
        hw_import_check_auth();
        hw_import_ensure_parsers();

        $text = isset($_POST['text']) ? wp_unslash($_POST['text']) : '';
        if (mb_strlen($text) < 30) {
            wp_send_json_error(['message' => __('Please paste more text so chapters can be detected.', 'default')]);
        }

        $parsed = hw_import_parse_text($text);
        if (!$parsed['ok']) {
            wp_send_json_error([
                'message' => !empty($parsed['warnings']) ? $parsed['warnings'][0] : __('Could not parse the text.', 'default'),
                'warnings' => $parsed['warnings'],
            ]);
        }

        $user_id = get_current_user_id();
        $token = wp_generate_password(32, false);
        set_transient('hw_import_' . $token, [
            'user_id'       => $user_id,
            'file_path'     => '',
            'file_hash'     => hash('sha256', $text),
            'original_name' => '',
            'source_type'   => 'paste',
            'parsed'        => $parsed,
        ], 2 * HOUR_IN_SECONDS);

        wp_send_json_success([
            'token'          => $token,
            'import_status'  => !empty($parsed['warnings']) ? 'needs_review' : 'completed',
            'title'          => $parsed['title'],
            'author'         => $parsed['author'],
            'description'    => $parsed['description'],
            'chapter_count'  => count($parsed['chapters']),
            'word_count'     => $parsed['word_count'],
            'warnings'       => $parsed['warnings'],
            'chapters'       => array_map(function ($ch) {
                return [
                    'title'         => $ch['title'],
                    'order'         => $ch['order'],
                    'word_count'    => $ch['word_count'],
                    'needs_review'  => $ch['needs_review'],
                    'review_reason' => $ch['review_reason'],
                    'preview'       => mb_substr(wp_strip_all_tags($ch['content']), 0, 200),
                ];
            }, $parsed['chapters']),
            'duplicate'      => null,
            'source_type'    => 'paste',
        ]);
    }
}

if (!function_exists('hw_import_ajax_chapter_preview_map')) {
    /**
     * @param list<array<string,mixed>> $chapters
     * @return list<array<string,mixed>>
     */
    function hw_import_ajax_chapter_preview_map(array $chapters) {
        return array_map(static function ($ch) {
            $preview = (string) ($ch['preview'] ?? '');
            if ($preview === '') {
                $preview = mb_substr(wp_strip_all_tags((string) ($ch['content'] ?? '')), 0, 200);
            }
            return [
                'title'         => (string) ($ch['title'] ?? ''),
                'order'         => (int) ($ch['order'] ?? 0),
                'word_count'    => (int) ($ch['word_count'] ?? 0),
                'needs_review'  => !empty($ch['needs_review']),
                'review_reason' => (string) ($ch['review_reason'] ?? ''),
                'preview'       => $preview,
                'body_fetched'  => !empty($ch['body_fetched']) || (int) ($ch['word_count'] ?? 0) > 0,
                'source_url'    => (string) ($ch['source_url'] ?? ''),
            ];
        }, $chapters);
    }
}

if (!function_exists('hw_import_ajax_parse_url')) {
    function hw_import_ajax_parse_url() {
        hw_import_check_auth();
        hw_import_ensure_parsers();
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('hw_import_parse_url', 6, HOUR_IN_SECONDS);
        }
        if (!function_exists('hw_import_parse_url')) {
            wp_send_json_error(['message' => __('URL import is unavailable.', 'default')]);
        }

        $url = isset($_POST['url']) ? esc_url_raw(wp_unslash((string) $_POST['url'])) : '';
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            wp_send_json_error(['message' => __('Enter a valid story URL.', 'default')]);
        }

        $platform = function_exists('hw_import_detect_platform') ? hw_import_detect_platform($url) : 'generic';
        if ($platform === 'unsupported') {
            wp_send_json_error(['message' => __('That URL is not supported for import.', 'default')]);
        }

        $parsed = hw_import_parse_url($url, ['fill_bodies' => false]);
        if (empty($parsed['chapters']) || !is_array($parsed['chapters'])) {
            wp_send_json_error([
                'message' => !empty($parsed['warnings'][0])
                    ? (string) $parsed['warnings'][0]
                    : __('Could not detect chapters from that URL.', 'default'),
                'warnings' => $parsed['warnings'] ?? [],
            ]);
        }

        $user_id = get_current_user_id();
        $file_hash = function_exists('hw_import_url_source_hash')
            ? hw_import_url_source_hash($url, (string) ($parsed['adapter_version'] ?? ''))
            : hash('sha256', $url);
        $duplicate = function_exists('hw_import_find_duplicate')
            ? hw_import_find_duplicate($user_id, $file_hash)
            : null;
        if (!$duplicate && function_exists('hw_import_find_duplicate_cross_user')) {
            $cross = hw_import_find_duplicate_cross_user($file_hash, $user_id);
            if (is_array($cross)) {
                $duplicate = $cross;
            }
        }

        $token = wp_generate_password(32, false);
        set_transient('hw_import_' . $token, [
            'user_id'       => $user_id,
            'file_path'     => '',
            'file_hash'     => $file_hash,
            'original_name' => '',
            'source_type'   => (string) ($parsed['source_type'] ?? 'url'),
            'source_url'    => (string) ($parsed['source_url'] ?? $url),
            'platform'      => (string) ($parsed['platform'] ?? $platform),
            'quality_tier'  => (string) ($parsed['quality_tier'] ?? ''),
            'parsed'        => $parsed,
        ], 2 * HOUR_IN_SECONDS);

        $pending = (int) ($parsed['bodies_pending'] ?? 0);
        wp_send_json_success([
            'token'           => $token,
            'import_status'   => ($pending > 0 || !empty($parsed['warnings'])) ? 'needs_review' : 'completed',
            'title'           => $parsed['title'] ?? '',
            'author'          => $parsed['author'] ?? '',
            'description'     => $parsed['description'] ?? '',
            'chapter_count'   => count($parsed['chapters']),
            'word_count'      => (int) ($parsed['word_count'] ?? 0),
            'warnings'        => $parsed['warnings'] ?? [],
            'chapters'        => hw_import_ajax_chapter_preview_map($parsed['chapters']),
            'duplicate'       => $duplicate,
            'source_type'     => (string) ($parsed['source_type'] ?? 'url'),
            'platform'        => (string) ($parsed['platform'] ?? $platform),
            'quality_tier'    => (string) ($parsed['quality_tier'] ?? ''),
            'source_url'      => (string) ($parsed['source_url'] ?? $url),
            'bodies_pending'  => $pending,
            'bodies_total'    => count($parsed['chapters']),
            'chunk_size'      => function_exists('hw_import_url_chunk_size') ? hw_import_url_chunk_size() : 15,
        ]);
    }
}

if (!function_exists('hw_import_ajax_fetch_url_chunk')) {
    function hw_import_ajax_fetch_url_chunk() {
        hw_import_check_auth();
        hw_import_ensure_parsers();
        if (function_exists('hw_rate_limit_fail_json')) {
            hw_rate_limit_fail_json('hw_import_url_chunk', 60, 60);
        }
        if (!function_exists('hw_import_url_fill_bodies')) {
            wp_send_json_error(['message' => __('URL import is unavailable.', 'default')]);
        }

        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        [$session, $error] = hw_import_get_session($token);
        if ($error || !is_array($session)) {
            wp_send_json_error(['message' => is_string($error) ? $error : __('Import session expired.', 'default')]);
        }

        $parsed = isset($session['parsed']) && is_array($session['parsed']) ? $session['parsed'] : [];
        $chunk = isset($_POST['chunk_size']) ? absint($_POST['chunk_size']) : 0;
        if ($chunk <= 0 && function_exists('hw_import_url_chunk_size')) {
            $chunk = hw_import_url_chunk_size();
        }
        $parsed = hw_import_url_fill_bodies($parsed, $chunk);
        if (function_exists('hw_import_url_persist_bodies')) {
            $parsed = hw_import_url_persist_bodies($parsed, (int) ($session['user_id'] ?? get_current_user_id()), $token);
        }
        $strict = (($parsed['quality_tier'] ?? '') === 'best_effort') ? 'best_effort' : 'certified';
        if (function_exists('hw_import_validate_result')) {
            $v = hw_import_validate_result($parsed, $strict);
            $parsed = $v['parsed'];
            $parsed['ok'] = !empty($v['ok']) || ((int) ($parsed['bodies_pending'] ?? 0) > 0 && !empty($parsed['chapters']));
        }
        $session['parsed'] = $parsed;
        if (function_exists('hw_import_save_session')) {
            hw_import_save_session($token, $session);
        } else {
            set_transient('hw_import_' . $token, $session, 2 * HOUR_IN_SECONDS);
        }

        $pending = (int) ($parsed['bodies_pending'] ?? 0);
        $total = count($parsed['chapters'] ?? []);
        wp_send_json_success([
            'token'          => $token,
            'bodies_pending' => $pending,
            'bodies_total'   => $total,
            'bodies_done'    => max(0, $total - $pending),
            'word_count'     => (int) ($parsed['word_count'] ?? 0),
            'warnings'       => $parsed['warnings'] ?? [],
            'chapters'       => hw_import_ajax_chapter_preview_map($parsed['chapters'] ?? []),
            'complete'       => $pending <= 0,
        ]);
    }
}

/* ─── Commit to Draft ─────────────────────────────────────────────── */

if (!function_exists('hw_import_ajax_commit_draft')) {
    function hw_import_ajax_commit_draft() {
        hw_import_check_auth();
        hw_import_ensure_parsers();

        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : '';
        if ($token === '') {
            wp_send_json_error(['message' => __('Import session expired. Please try again.', 'default')]);
        }

        $import_data = get_transient('hw_import_' . $token);
        if (!$import_data || !is_array($import_data)) {
            wp_send_json_error(['message' => __('Import session expired or not found. Please upload your file again.', 'default')]);
        }

        $user_id = get_current_user_id();
        if ((int) ($import_data['user_id'] ?? 0) !== $user_id) {
            wp_send_json_error(['message' => __('Unauthorized.', 'default')], 403);
        }

        $parsed = $import_data['parsed'];
        if (function_exists('hw_import_url_hydrate_bodies') && is_array($parsed)) {
            $parsed = hw_import_url_hydrate_bodies($parsed);
            $import_data['parsed'] = $parsed;
        }
        $attestation = (array) ($import_data['attestation'] ?? []);
        if (empty($attestation['accepted'])) {
            wp_send_json_error([
                'code' => 'ownership_required',
                'message' => __('You must complete the rights attestation before creating a draft.', 'default'),
            ], 400);
        }

        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
        if ($title === '') {
            $title = $parsed['title'] ?: __('Imported Story', 'default');
        }
        $description = isset($_POST['description']) ? sanitize_textarea_field(wp_unslash($_POST['description'])) : ($parsed['description'] ?? '');

        $ownership = !empty($_POST['ownership_confirmed']);
        if (!$ownership) {
            wp_send_json_error(['message' => __('You must confirm ownership before creating a draft.', 'default')]);
        }

        $chapter_edits = [];
        if (!empty($_POST['chapters']) && is_array($_POST['chapters'])) {
            foreach ($_POST['chapters'] as $idx => $ch_edit) {
                $chapter_edits[(int) $idx] = [
                    'title'   => isset($ch_edit['title']) ? sanitize_text_field(wp_unslash($ch_edit['title'])) : null,
                    'include' => !isset($ch_edit['include']) || !empty($ch_edit['include']),
                ];
            }
        }

        if (function_exists('hw_story_trust_rate_limit_action')) {
            $rl = hw_story_trust_rate_limit_action($user_id, 'import_commit');
            if (is_wp_error($rl)) {
                wp_send_json_error(['message' => $rl->get_error_message(), 'code' => $rl->get_error_code()]);
            }
        }

        $story_id = wp_insert_post([
            'post_type'    => 'story',
            'post_status'  => 'draft',
            'post_title'   => $title,
            'post_content' => '',
            'post_excerpt' => $description,
            'post_author'  => $user_id,
        ], true);

        if (is_wp_error($story_id) || !$story_id) {
            wp_send_json_error(['message' => __('Could not create the story draft.', 'default')]);
        }

        $story_id = (int) $story_id;

        update_post_meta($story_id, 'hw_import_status', 'completed');
        update_post_meta($story_id, 'hw_import_source_type', sanitize_key($import_data['source_type'] ?? ''));
        update_post_meta($story_id, 'hw_import_source_hash', sanitize_text_field($import_data['file_hash'] ?? ''));
        update_post_meta($story_id, 'hw_import_timestamp', time());
        update_post_meta($story_id, 'hw_import_chapter_count', count($parsed['chapters']));
        update_post_meta($story_id, 'hw_import_word_count', (int) ($parsed['word_count'] ?? 0));
        update_post_meta($story_id, 'hw_import_warnings', (array) ($parsed['warnings'] ?? []));
        $ownership_status = sanitize_key((string) ($import_data['ownership_status'] ?? 'unverified'));
        if ($ownership_status === '') {
            $ownership_status = 'unverified';
        }
        // Imports always store enforce-oriented gate for publishing.
        $gate = function_exists('hw_publish_gate_import_ownership')
            ? null
            : hw_import_compute_publish_gate($ownership_status);
        update_post_meta($story_id, 'hw_import_ownership_confirmed', $ownership ? '1' : '0');
        update_post_meta($story_id, 'hw_import_ownership_status', $ownership_status);
        update_post_meta($story_id, 'hw_import_attestation_accepted', !empty($attestation['accepted']) ? '1' : '0');
        update_post_meta($story_id, 'hw_import_attestation_version', sanitize_text_field((string) ($attestation['version'] ?? 'v1.0')));
        update_post_meta($story_id, 'hw_import_attestation_at', absint($attestation['timestamp'] ?? time()));
        update_post_meta($story_id, 'hw_import_parser_version', defined('HW_IMPORT_PARSER_VERSION') ? HW_IMPORT_PARSER_VERSION : '1.0.0');
        update_post_meta($story_id, 'hw_create_story_mode', 'import');
        update_post_meta($story_id, 'hw_create_story_step', 1);
        update_post_meta($story_id, 'story_status', 'ongoing');
        if (!empty($description)) {
            update_post_meta($story_id, 'hw_story_synopsis', $description);
        }
        if (!empty($import_data['verification']) && is_array($import_data['verification']) && function_exists('hw_story_persist_verification_meta')) {
            hw_story_persist_verification_meta($story_id, (array) $import_data['verification'], $ownership_status);
        } elseif (function_exists('hw_publish_gate_import_ownership')) {
            // Ensure mode=import is set before recomputing.
            $own = hw_publish_gate_import_ownership($story_id);
            update_post_meta($story_id, 'hw_import_publish_gate', (string) ($own['gate'] ?? 'review_required'));
        } elseif (is_array($gate)) {
            update_post_meta($story_id, 'hw_import_publish_gate', (string) $gate['gate']);
        }

        $cross = function_exists('hw_import_find_duplicate_cross_user')
            ? hw_import_find_duplicate_cross_user((string) ($import_data['file_hash'] ?? ''), $user_id)
            : null;
        if (is_array($cross)) {
            update_post_meta($story_id, 'hw_import_cross_user_dup', '1');
            update_post_meta($story_id, 'hw_import_cross_user_dup_story', (int) ($cross['story_id'] ?? 0));
            $warnings = (array) ($parsed['warnings'] ?? []);
            $warnings[] = (string) ($cross['message'] ?? __('Possible cross-account duplicate source.', 'default'));
            $parsed['warnings'] = $warnings;
            update_post_meta($story_id, 'hw_import_warnings', $warnings);
        }
        if (!empty($import_data['source_url']) || !empty($parsed['source_url'])) {
            update_post_meta(
                $story_id,
                'hw_import_source_url',
                esc_url_raw((string) ($import_data['source_url'] ?? $parsed['source_url'] ?? ''))
            );
        }
        if (!empty($import_data['platform']) || !empty($parsed['platform'])) {
            update_post_meta(
                $story_id,
                'hw_import_platform',
                sanitize_key((string) ($import_data['platform'] ?? $parsed['platform'] ?? ''))
            );
        }
        if (!empty($parsed['quality_tier'])) {
            update_post_meta($story_id, 'hw_import_quality_tier', sanitize_key((string) $parsed['quality_tier']));
        }
        if (!empty($parsed['adapter_version'])) {
            update_post_meta($story_id, 'hw_import_adapter_version', sanitize_text_field((string) $parsed['adapter_version']));
        }

        if (taxonomy_exists('story_status')) {
            $term = term_exists('ongoing', 'story_status');
            if (!$term) {
                wp_insert_term('Ongoing', 'story_status', ['slug' => 'ongoing']);
            }
            wp_set_object_terms($story_id, ['ongoing'], 'story_status', false);
        }

        $chapter_order = 0;
        $chapters_created = 0;
        foreach ($parsed['chapters'] as $idx => $ch) {
            if (isset($chapter_edits[$idx]) && empty($chapter_edits[$idx]['include'])) {
                continue;
            }
            $has_body = trim(wp_strip_all_tags((string) ($ch['content'] ?? ''))) !== '';
            if (!$has_body) {
                continue;
            }

            $chapter_order++;
            $ch_title = $ch['title'];
            if (isset($chapter_edits[$idx]['title']) && $chapter_edits[$idx]['title'] !== null && $chapter_edits[$idx]['title'] !== '') {
                $ch_title = $chapter_edits[$idx]['title'];
            }

            $ch_id = wp_insert_post([
                'post_type'    => 'chapter',
                'post_status'  => 'draft',
                'post_title'   => $ch_title,
                'post_content' => $ch['content'],
                'post_author'  => $user_id,
            ], true);

            if (is_wp_error($ch_id) || !$ch_id) {
                continue;
            }

            $ch_id = (int) $ch_id;
            update_post_meta($ch_id, 'story', $story_id);
            update_post_meta($ch_id, 'chapter_number', $chapter_order);
            update_post_meta($ch_id, 'hw_chapter_word_count', (int) $ch['word_count']);
            update_post_meta($ch_id, 'hw_import_original_order', (int) $ch['order']);
            update_post_meta($ch_id, 'hw_import_source_title', sanitize_text_field($ch['title']));
            if (!empty($ch['source_url'])) {
                update_post_meta($ch_id, 'hw_import_source_url', esc_url_raw((string) $ch['source_url']));
            }
            if (!empty($ch['needs_review'])) {
                update_post_meta($ch_id, 'hw_import_needs_review', '1');
            }
            if (function_exists('hw_story_trust_update_chapter_fingerprint')) {
                hw_story_trust_update_chapter_fingerprint($ch_id);
            }
            $chapters_created++;
        }

        update_post_meta($story_id, 'hw_story_published_chapter_count', 0);
        update_post_meta($story_id, 'hw_import_chapter_count', $chapters_created);

        if (!empty($import_data['file_path']) && is_file($import_data['file_path'])) {
            @unlink($import_data['file_path']);
        }
        delete_transient('hw_import_' . $token);

        $gate_slug = 'allow';
        if (function_exists('hw_publish_gate_import_ownership')) {
            $own_final = hw_publish_gate_import_ownership($story_id);
            $gate_slug = (string) ($own_final['gate'] ?? 'review_required');
            update_post_meta($story_id, 'hw_import_publish_gate', $gate_slug);
        } elseif (is_array($gate) && isset($gate['gate'])) {
            $gate_slug = (string) $gate['gate'];
        }

        hw_import_record_metric('draft_committed');
        if ($gate_slug === 'review_required') {
            hw_import_record_metric('publish_gate_review_required');
        } elseif ($gate_slug === 'blocked') {
            hw_import_record_metric('publish_gate_blocked');
        } else {
            hw_import_record_metric('publish_gate_allow');
        }

        wp_send_json_success([
            'ok'              => true,
            'story_id'        => $story_id,
            'chapters_created' => $chapters_created,
            'ownership_status' => $ownership_status,
            'publish_gate'    => $gate_slug,
            'publish_gate_mode' => 'enforce',
            'publish_gate_reasons' => function_exists('hw_publish_gate_import_ownership')
                ? (array) (hw_publish_gate_import_ownership($story_id)['reasons'] ?? [])
                : [],
            'message'         => sprintf(
                __('Story draft created with %d chapters. You can now edit it from your dashboard.', 'default'),
                $chapters_created
            ),
            'redirect'        => hw_author_dashboard_panel_url('stories'),
        ]);
    }
}

/* ─── Duplicate Detection ─────────────────────────────────────────── */

if (!function_exists('hw_import_find_duplicate')) {
    function hw_import_find_duplicate($user_id, $file_hash) {
        if (empty($file_hash)) {
            return null;
        }

        $existing = get_posts([
            'post_type'   => 'story',
            'post_status' => ['draft', 'publish', 'private', 'pending'],
            'author'      => absint($user_id),
            'meta_key'    => 'hw_import_source_hash',
            'meta_value'  => $file_hash,
            'numberposts' => 1,
            'fields'      => 'ids',
        ]);

        if (!empty($existing)) {
            $dup_id = (int) $existing[0];
            return [
                'story_id' => $dup_id,
                'title'    => get_the_title($dup_id),
                'message'  => __('You have already imported a file matching this document.', 'default'),
            ];
        }

        return null;
    }
}

if (!function_exists('hw_import_ajax_check_duplicate')) {
    function hw_import_ajax_check_duplicate() {
        hw_import_check_auth();
        $hash = isset($_POST['file_hash']) ? sanitize_text_field(wp_unslash($_POST['file_hash'])) : '';
        $dup = hw_import_find_duplicate(get_current_user_id(), $hash);
        wp_send_json_success(['duplicate' => $dup]);
    }
}

/* ─── Ownership / Verification / Publish Gate ─────────────────────── */

if (!function_exists('hw_import_publish_gate_mode')) {
    function hw_import_publish_gate_mode() {
        $mode = (string) apply_filters(
            'hw_import_publish_gate_mode',
            defined('HW_IMPORT_PUBLISH_GATE_MODE') ? (string) HW_IMPORT_PUBLISH_GATE_MODE : 'monitor'
        );
        return in_array($mode, ['monitor', 'enforce'], true) ? $mode : 'monitor';
    }
}

if (!function_exists('hw_import_verification_enabled')) {
    function hw_import_verification_enabled() {
        return (bool) apply_filters(
            'hw_import_verification_enabled',
            defined('HW_IMPORT_VERIFICATION_ENABLED') ? (bool) HW_IMPORT_VERIFICATION_ENABLED : true
        );
    }
}

if (!function_exists('hw_import_allowed_verification_platforms')) {
    function hw_import_allowed_verification_platforms() {
        $platforms = (array) apply_filters(
            'hw_import_allowed_verification_platforms',
            ['wordpress', 'royalroad', 'scribblehub']
        );
        return array_values(array_unique(array_filter(array_map('sanitize_key', $platforms))));
    }
}

if (!function_exists('hw_import_get_session')) {
    function hw_import_get_session($token) {
        $token = sanitize_text_field((string) $token);
        if ($token === '') {
            return [null, __('Import session expired. Please try again.', 'default')];
        }
        $session = get_transient('hw_import_' . $token);
        if (!$session || !is_array($session)) {
            return [null, __('Import session expired or not found. Please upload your file again.', 'default')];
        }
        if ((int) ($session['user_id'] ?? 0) !== get_current_user_id()) {
            return [null, __('Unauthorized.', 'default')];
        }
        return [$session, null];
    }
}

if (!function_exists('hw_import_save_session')) {
    function hw_import_save_session($token, array $session) {
        set_transient('hw_import_' . sanitize_text_field((string) $token), $session, 2 * HOUR_IN_SECONDS);
    }
}

if (!function_exists('hw_import_record_metric')) {
    function hw_import_record_metric($key) {
        $key = sanitize_key((string) $key);
        if ($key === '') {
            return;
        }
        $metrics = (array) get_option('hw_import_metrics_v1', []);
        if (!isset($metrics[$key])) {
            $metrics[$key] = 0;
        }
        $metrics[$key] = (int) $metrics[$key] + 1;
        $metrics['last_updated'] = time();
        update_option('hw_import_metrics_v1', $metrics, false);
    }
}

if (!function_exists('hw_import_rate_limit_key')) {
    function hw_import_rate_limit_key($suffix) {
        return 'hw_imp_rl_' . sanitize_key((string) $suffix) . '_' . get_current_user_id();
    }
}

if (!function_exists('hw_import_rate_limit_check')) {
    function hw_import_rate_limit_check($suffix, $max_attempts = 5, $window_seconds = DAY_IN_SECONDS) {
        $key = hw_import_rate_limit_key($suffix);
        $attempts = (int) get_transient($key);
        if ($attempts >= $max_attempts) {
            return false;
        }
        set_transient($key, $attempts + 1, $window_seconds);
        return true;
    }
}

if (!function_exists('hw_import_compute_publish_gate')) {
    function hw_import_compute_publish_gate($ownership_status) {
        $ownership_status = sanitize_key((string) $ownership_status);
        $verification_enabled = hw_import_verification_enabled();
        $mode = hw_import_publish_gate_mode();

        if ($ownership_status === 'rejected') {
            return ['gate' => 'blocked', 'reasons' => ['verification_rejected']];
        }
        if (!$verification_enabled) {
            return ['gate' => 'allow', 'reasons' => ['verification_disabled']];
        }
        if (in_array($ownership_status, ['proof_verified', 'oauth_verified'], true)) {
            return ['gate' => 'allow', 'reasons' => ['ownership_verified']];
        }
        if ($mode === 'enforce') {
            return ['gate' => 'review_required', 'reasons' => ['ownership_unverified']];
        }
        return ['gate' => 'allow', 'reasons' => ['monitor_mode_unverified']];
    }
}

if (!function_exists('hw_import_ajax_save_review')) {
    function hw_import_ajax_save_review() {
        hw_import_check_auth();
        $token = isset($_POST['token']) ? wp_unslash($_POST['token']) : '';
        [$session, $error] = hw_import_get_session($token);
        if (!$session) {
            wp_send_json_error(['code' => 'session_expired', 'message' => $error], 400);
        }

        $parsed = (array) ($session['parsed'] ?? []);
        $chapters = (array) ($parsed['chapters'] ?? []);
        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : (string) ($parsed['title'] ?? '');
        $description = isset($_POST['description']) ? sanitize_textarea_field(wp_unslash($_POST['description'])) : (string) ($parsed['description'] ?? '');

        if (!empty($_POST['chapters']) && is_array($_POST['chapters'])) {
            foreach ((array) $_POST['chapters'] as $idx => $edit) {
                $idx = (int) $idx;
                if (!isset($chapters[$idx])) {
                    continue;
                }
                if (isset($edit['title'])) {
                    $new_title = sanitize_text_field(wp_unslash((string) $edit['title']));
                    if ($new_title !== '') {
                        $chapters[$idx]['title'] = $new_title;
                    }
                }
                if (isset($edit['include']) && empty($edit['include'])) {
                    $chapters[$idx]['excluded'] = true;
                }
            }
        }

        $parsed['title'] = $title;
        $parsed['description'] = $description;
        $parsed['chapters'] = $chapters;
        $session['parsed'] = $parsed;
        hw_import_save_session($token, $session);

        wp_send_json_success([
            'token' => sanitize_text_field((string) $token),
            'import_status' => !empty($parsed['warnings']) ? 'needs_review' : 'completed',
            'chapter_count' => count($chapters),
            'warnings' => (array) ($parsed['warnings'] ?? []),
        ]);
    }
}

if (!function_exists('hw_import_ajax_attest_rights')) {
    function hw_import_ajax_attest_rights() {
        hw_import_check_auth();
        $token = isset($_POST['token']) ? wp_unslash($_POST['token']) : '';
        [$session, $error] = hw_import_get_session($token);
        if (!$session) {
            wp_send_json_error(['code' => 'session_expired', 'message' => $error], 400);
        }
        $accepted = !empty($_POST['attestation_accepted']);
        if (!$accepted) {
            wp_send_json_error([
                'code' => 'ownership_required',
                'message' => __('You must accept the rights attestation to continue.', 'default'),
            ], 400);
        }
        $version = sanitize_text_field((string) (wp_unslash($_POST['attestation_version'] ?? 'v1.0')));
        $session['attestation'] = [
            'accepted' => true,
            'version' => $version,
            'timestamp' => time(),
        ];
        if (empty($session['ownership_status'])) {
            $session['ownership_status'] = 'unverified';
        }
        hw_import_save_session($token, $session);
        hw_import_record_metric('attestation_recorded');

        wp_send_json_success([
            'ownership_status' => (string) $session['ownership_status'],
            'attestation_recorded_at' => (int) $session['attestation']['timestamp'],
            'next_allowed_steps' => ['start_verification', 'commit_draft'],
        ]);
    }
}

if (!function_exists('hw_import_ajax_start_verification')) {
    function hw_import_ajax_start_verification() {
        hw_import_check_auth();
        if (!hw_import_verification_enabled()) {
            wp_send_json_error([
                'code' => 'verification_disabled',
                'message' => __('Ownership verification is currently disabled in this environment.', 'default'),
            ], 400);
        }
        if (!hw_import_rate_limit_check('verify_start', 5, DAY_IN_SECONDS)) {
            wp_send_json_error(['code' => 'rate_limited', 'message' => __('Too many verification attempts. Please try again later.', 'default')], 429);
        }

        $token = isset($_POST['token']) ? wp_unslash($_POST['token']) : '';
        [$session, $error] = hw_import_get_session($token);
        if (!$session) {
            wp_send_json_error(['code' => 'session_expired', 'message' => $error], 400);
        }

        $platform = sanitize_key((string) (wp_unslash($_POST['platform'] ?? '')));
        $method = sanitize_key((string) (wp_unslash($_POST['method'] ?? 'profile_token')));
        if (!in_array($platform, hw_import_allowed_verification_platforms(), true)) {
            wp_send_json_error(['code' => 'unsupported_platform', 'message' => __('Verification platform is not supported.', 'default')], 400);
        }
        if (!in_array($method, ['profile_token', 'chapter_token'], true)) {
            wp_send_json_error(['code' => 'unsupported_method', 'message' => __('Verification method is not supported.', 'default')], 400);
        }

        $url_field = $method === 'chapter_token' ? 'chapter_url' : 'profile_url';
        $evidence_url = esc_url_raw((string) wp_unslash($_POST[$url_field] ?? ''));
        if ($evidence_url === '') {
            wp_send_json_error(['code' => 'invalid_url', 'message' => __('A valid verification URL is required.', 'default')], 400);
        }

        $challenge_id = wp_generate_password(24, false);
        $token_text = 'HW-VERIFY-' . strtoupper(substr(wp_hash($challenge_id . get_current_user_id()), 0, 8));
        $expires_at = time() + HOUR_IN_SECONDS;
        $session['verification'] = [
            'challenge_id' => $challenge_id,
            'platform' => $platform,
            'method' => $method,
            'evidence_url' => $evidence_url,
            'token_text' => $token_text,
            'expires_at' => $expires_at,
            'checked_at' => 0,
        ];
        $session['ownership_status'] = 'proof_pending';
        hw_import_save_session($token, $session);

        wp_send_json_success([
            'challenge_id' => $challenge_id,
            'ownership_status' => 'proof_pending',
            'token_text' => $token_text,
            'instructions' => __('Add this token to the source page, then click Check Verification.', 'default'),
            'expires_at' => $expires_at,
        ]);
    }
}

if (!function_exists('hw_import_ajax_check_verification')) {
    function hw_import_ajax_check_verification() {
        hw_import_check_auth();
        if (!hw_import_rate_limit_check('verify_check', 10, DAY_IN_SECONDS)) {
            wp_send_json_error(['code' => 'rate_limited', 'message' => __('Too many verification checks. Please try again later.', 'default')], 429);
        }
        $token = isset($_POST['token']) ? wp_unslash($_POST['token']) : '';
        [$session, $error] = hw_import_get_session($token);
        if (!$session) {
            wp_send_json_error(['code' => 'session_expired', 'message' => $error], 400);
        }
        $challenge_id = sanitize_text_field((string) wp_unslash($_POST['challenge_id'] ?? ''));
        $verification = (array) ($session['verification'] ?? []);
        if (empty($verification) || (string) ($verification['challenge_id'] ?? '') !== $challenge_id) {
            wp_send_json_error(['code' => 'verification_not_found', 'message' => __('Verification challenge not found.', 'default')], 400);
        }
        if ((int) ($verification['expires_at'] ?? 0) < time()) {
            $session['ownership_status'] = 'rejected';
            hw_import_save_session($token, $session);
            wp_send_json_error(['code' => 'verification_expired', 'message' => __('Verification challenge expired. Start a new challenge.', 'default')], 400);
        }

        $url = esc_url_raw((string) ($verification['evidence_url'] ?? ''));
        $response = wp_remote_get($url, [
            'timeout' => 12,
            'redirection' => 3,
            'user-agent' => 'HearthWrite-Import-Verification/1.0',
        ]);
        if (is_wp_error($response)) {
            wp_send_json_error(['code' => 'platform_unreachable', 'message' => __('Could not reach the source URL for verification.', 'default'), 'retry_allowed' => true], 400);
        }
        $body = (string) wp_remote_retrieve_body($response);
        $needle = (string) ($verification['token_text'] ?? '');
        if ($needle === '' || stripos($body, $needle) === false) {
            wp_send_json_error([
                'code' => 'token_not_found',
                'message' => __('Verification token not found at source URL yet.', 'default'),
                'retry_allowed' => true,
            ], 400);
        }

        $verified_at = time();
        $session['ownership_status'] = 'proof_verified';
        $session['verification']['checked_at'] = $verified_at;
        hw_import_save_session($token, $session);
        hw_import_record_metric('verification_success');

        // If session already bound to a story, persist immediately.
        $bound_story = absint($session['story_id'] ?? 0);
        if ($bound_story > 0 && function_exists('hw_story_persist_verification_meta')) {
            hw_story_persist_verification_meta($bound_story, (array) $session['verification'], 'proof_verified');
        }

        wp_send_json_success([
            'ownership_status' => 'proof_verified',
            'verification_method' => (string) ($verification['method'] ?? 'profile_token'),
            'verification_platform' => (string) ($verification['platform'] ?? ''),
            'verified_at' => $verified_at,
            'evidence_url' => $url,
        ]);
    }
}

if (!function_exists('hw_import_ajax_check_publish_gate')) {
    function hw_import_ajax_check_publish_gate() {
        hw_import_check_auth();
        $story_id = absint($_POST['story_id'] ?? 0);
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            wp_send_json_error(['code' => 'invalid_story_id', 'message' => __('Invalid story id.', 'default')], 400);
        }
        $story = get_post($story_id);
        if (!$story || (int) $story->post_author !== get_current_user_id()) {
            wp_send_json_error(['code' => 'unauthorized_story_access', 'message' => __('Unauthorized story access.', 'default')], 403);
        }
        $ownership_status = (string) get_post_meta($story_id, 'hw_import_ownership_status', true);
        if ($ownership_status === '') {
            $ownership_status = 'unverified';
        }
        if (function_exists('hw_story_is_import') && hw_story_is_import($story_id) && function_exists('hw_publish_gate_import_ownership')) {
            $own = hw_publish_gate_import_ownership($story_id);
            $gate = [
                'gate' => (string) ($own['gate'] ?? 'review_required'),
                'reasons' => (array) ($own['reasons'] ?? []),
            ];
        } else {
            $gate = hw_import_compute_publish_gate($ownership_status);
        }
        $required_actions = [];
        if ($gate['gate'] === 'review_required') {
            $required_actions[] = 'complete_ownership_verification';
        }
        if ($gate['gate'] === 'blocked') {
            $required_actions[] = 'contact_support';
        }
        $discovery = function_exists('hw_story_discovery_eligible')
            ? hw_story_discovery_eligible($story_id)
            : ['ok' => true, 'reasons' => []];
        wp_send_json_success([
            'publish_gate' => (string) $gate['gate'],
            'reasons' => (array) $gate['reasons'],
            'required_actions' => $required_actions,
            'discovery_eligible' => !empty($discovery['ok']),
            'discovery_reasons' => (array) ($discovery['reasons'] ?? []),
        ]);
    }
}

if (!function_exists('hw_import_ajax_metrics_summary')) {
    function hw_import_ajax_metrics_summary() {
        hw_import_check_auth();
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['code' => 'forbidden', 'message' => __('Admin access required.', 'default')], 403);
        }
        $metrics = (array) get_option('hw_import_metrics_v1', []);
        $defaults = [
            'attestation_recorded' => 0,
            'verification_success' => 0,
            'draft_committed' => 0,
            'publish_gate_allow' => 0,
            'publish_gate_review_required' => 0,
            'publish_gate_blocked' => 0,
            'last_updated' => 0,
        ];
        wp_send_json_success(['metrics' => array_merge($defaults, $metrics)]);
    }
}