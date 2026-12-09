<?php
/**
 * Story workspace payload and reader-facing details save.
 *
 * Computed from chapters, planning entities, and the story fields Create Story
 * already writes. No analytics counts.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_manager_world_categories')) {
    /**
     * Starter shelves. Author-created names live on world entries and are added at read time.
     *
     * @return list<string>
     */
    function hw_story_manager_world_categories() {
        return ['Cultures', 'Organizations', 'History', 'Magic', 'Technology', 'Religion', 'Creatures', 'Terminology'];
    }
}

if (!function_exists('hw_story_manager_world_shelf_state')) {
    /**
     * Custom shelf names and starter shelves the author removed. Stored on the story, not a new table.
     *
     * @return array{custom:list<string>,hidden:list<string>}
     */
    function hw_story_manager_world_shelf_state($story_id) {
        $raw = get_post_meta((int) $story_id, 'hw_story_world_shelves', true);
        $custom = [];
        $hidden = [];
        if (is_array($raw)) {
            foreach ((array) ($raw['custom'] ?? []) as $name) {
                $name = trim(sanitize_text_field((string) $name));
                if ($name !== '') {
                    $custom[] = $name;
                }
            }
            foreach ((array) ($raw['hidden'] ?? []) as $name) {
                $name = trim(sanitize_text_field((string) $name));
                if ($name !== '') {
                    $hidden[] = $name;
                }
            }
        }
        return [
            'custom' => array_values(array_unique($custom)),
            'hidden' => array_values(array_unique($hidden)),
        ];
    }
}

if (!function_exists('hw_story_manager_world_category_list')) {
    /**
     * Shelves for this story: starters the author kept, custom names, and names still on entries.
     *
     * @param array<int,array<string,mixed>> $entities
     * @return list<string>
     */
    function hw_story_manager_world_category_list($story_id, array $entities) {
        $state = hw_story_manager_world_shelf_state($story_id);
        $hidden = array_fill_keys($state['hidden'], true);
        $categories = [];
        $known = [];
        foreach (array_merge(hw_story_manager_world_categories(), $state['custom']) as $name) {
            if ($name === '' || isset($hidden[$name]) || isset($known[$name])) {
                continue;
            }
            $categories[] = $name;
            $known[$name] = true;
        }
        foreach ($entities as $entity) {
            if (!is_array($entity) || ($entity['entity_type'] ?? '') !== 'world_entry') {
                continue;
            }
            $attrs = is_array($entity['attrs'] ?? null) ? $entity['attrs'] : [];
            $name = trim((string) ($attrs['category'] ?? ''));
            if ($name === '' || isset($hidden[$name]) || isset($known[$name])) {
                continue;
            }
            $categories[] = $name;
            $known[$name] = true;
        }
        return $categories;
    }
}

if (!function_exists('hw_story_manager_outline_statuses')) {
    /**
     * @return list<string>
     */
    function hw_story_manager_outline_statuses() {
        return ['planned', 'drafting', 'complete'];
    }
}

if (!function_exists('hw_story_manager_pick_continue_chapter')) {
    /**
     * The chapter the author edited most recently.
     *
     * @param array<int,array<string,mixed>> $chapters
     * @return array<string,mixed>|null
     */
    function hw_story_manager_pick_continue_chapter(array $chapters) {
        $continue = null;
        foreach ($chapters as $chapter) {
            if (!is_array($chapter)) {
                continue;
            }
            if ($continue === null) {
                $continue = $chapter;
                continue;
            }
            $next = (string) ($chapter['modified_gmt'] ?? '');
            $prev = (string) ($continue['modified_gmt'] ?? '');
            if ($next !== '' && strcmp($next, $prev) > 0) {
                $continue = $chapter;
            }
        }
        return $continue;
    }
}

if (!function_exists('hw_story_manager_progress')) {
    /**
     * @param array<int,array<string,mixed>> $chapters
     * @param array<int,array<string,mixed>> $entities
     * @param array<int,array<string,mixed>> $links
     * @return array<string,int>
     */
    function hw_story_manager_progress(array $chapters, array $entities, array $links) {
        $counts = [
            'published' => 0,
            'draft' => 0,
            'scheduled' => 0,
            'unpublished' => 0,
            'planned' => 0,
            'words' => 0,
            'total_chapters' => 0,
        ];
        foreach ($chapters as $chapter) {
            if (!is_array($chapter)) {
                continue;
            }
            $counts['total_chapters']++;
            $counts['words'] += (int) ($chapter['word_count'] ?? 0);
            $status = (string) ($chapter['status'] ?? '');
            if ($status === 'publish') {
                $counts['published']++;
            } elseif ($status === 'future') {
                $counts['scheduled']++;
            } elseif ($status === 'private') {
                $counts['unpublished']++;
            } else {
                $counts['draft']++;
            }
        }
        $linked = [];
        foreach ($links as $link) {
            if (!is_array($link)) {
                continue;
            }
            $chapter_id = 0;
            $entity_id = 0;
            if (($link['from_kind'] ?? '') === 'chapter' && ($link['to_kind'] ?? '') === 'entity') {
                $chapter_id = (int) $link['from_id'];
                $entity_id = (int) $link['to_id'];
            } elseif (($link['to_kind'] ?? '') === 'chapter' && ($link['from_kind'] ?? '') === 'entity') {
                $chapter_id = (int) $link['to_id'];
                $entity_id = (int) $link['from_id'];
            }
            if ($chapter_id > 0 && $entity_id > 0) {
                $linked[$entity_id] = true;
            }
        }
        foreach ($entities as $entity) {
            if (!is_array($entity) || ($entity['entity_type'] ?? '') !== 'outline_item') {
                continue;
            }
            if (empty($linked[(int) ($entity['id'] ?? 0)])) {
                $counts['planned']++;
            }
        }
        return $counts;
    }
}

if (!function_exists('hw_story_manager_attention')) {
    /**
     * Real gaps only. Each item names the fix.
     *
     * @param array<int,array<string,mixed>> $chapters
     * @return list<array<string,mixed>>
     */
    function hw_story_manager_attention($story_id, array $chapters, $cover_url) {
        $story_id = (int) $story_id;
        $items = [];
        $synopsis = function_exists('hw_story_synopsis_text')
            ? trim((string) hw_story_synopsis_text($story_id))
            : trim((string) get_post_meta($story_id, 'hw_story_synopsis', true));
        if ($synopsis === '') {
            $items[] = [
                'id' => 'synopsis',
                'label' => __('Your story description is empty', 'default'),
                'reason' => __('Readers see this on the public story.', 'default'),
                'action' => __('Add description', 'default'),
                'target' => 'details',
                'target_id' => 0,
            ];
        }
        if (trim((string) $cover_url) === '') {
            $items[] = [
                'id' => 'cover',
                'label' => __('Your cover has not been uploaded', 'default'),
                'reason' => __('The cover is what readers recognize first.', 'default'),
                'action' => __('Add cover', 'default'),
                'target' => 'details',
                'target_id' => 0,
            ];
        }
        $rating = sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true));
        if ($rating === '') {
            $items[] = [
                'id' => 'rating',
                'label' => __('Audience classification is missing', 'default'),
                'reason' => __('Readers need to know who the story is for.', 'default'),
                'action' => __('Set audience', 'default'),
                'target' => 'details',
                'target_id' => 0,
            ];
        }
        foreach ($chapters as $chapter) {
            if (!is_array($chapter) || (string) ($chapter['status'] ?? '') !== 'draft') {
                continue;
            }
            $id = (int) ($chapter['id'] ?? 0);
            $number = (int) ($chapter['chapter_number'] ?? 0);
            $title = trim((string) ($chapter['title'] ?? ''));
            $name = $title !== '' ? $title : ($number > 0 ? sprintf(__('Chapter %d', 'default'), $number) : __('Untitled chapter', 'default'));
            $items[] = [
                'id' => 'draft-' . $id,
                'label' => sprintf(__('%s is still a draft', 'default'), $name),
                'reason' => __('It is not visible to readers yet.', 'default'),
                'action' => __('Open chapter', 'default'),
                'target' => 'chapter',
                'target_id' => $id,
            ];
        }
        return $items;
    }
}

if (!function_exists('hw_story_manager_recent')) {
    /**
     * @param array<int,array<string,mixed>> $chapters
     * @param array<int,array<string,mixed>> $entities
     * @param array<int,array<string,mixed>> $notes
     * @return list<array<string,mixed>>
     */
    function hw_story_manager_recent(array $chapters, array $entities, array $notes) {
        $rows = [];
        foreach ($chapters as $chapter) {
            if (!is_array($chapter)) {
                continue;
            }
            $rows[] = [
                'kind' => 'chapter',
                'id' => (int) ($chapter['id'] ?? 0),
                'title' => (string) ($chapter['title'] ?? ''),
                'updated_at' => (string) ($chapter['modified_gmt'] ?? ''),
            ];
        }
        foreach ($entities as $entity) {
            if (!is_array($entity)) {
                continue;
            }
            $rows[] = [
                'kind' => (string) ($entity['entity_type'] ?? 'entity'),
                'id' => (int) ($entity['id'] ?? 0),
                'title' => (string) ($entity['name'] ?? ''),
                'updated_at' => (string) ($entity['updated_at'] ?? ''),
            ];
        }
        foreach ($notes as $note) {
            if (!is_array($note)) {
                continue;
            }
            $rows[] = [
                'kind' => 'note',
                'id' => (int) ($note['id'] ?? 0),
                'title' => (string) ($note['title'] ?? ''),
                'updated_at' => (string) ($note['updated_at'] ?? ''),
            ];
        }
        usort($rows, static function ($a, $b) {
            return strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? ''));
        });
        $out = [];
        foreach ($rows as $row) {
            if ($row['id'] <= 0 || $row['title'] === '' || $row['updated_at'] === '') {
                continue;
            }
            $out[] = $row;
            if (count($out) >= 8) {
                break;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_story_manager_term_list')) {
    /**
     * @return list<array{id:int,name:string,slug:string}>
     */
    function hw_story_manager_term_list($story_id, $taxonomy) {
        $taxonomy = (string) $taxonomy;
        if ($taxonomy === '' || !taxonomy_exists($taxonomy)) {
            return [];
        }
        $terms = get_the_terms((int) $story_id, $taxonomy);
        if (is_wp_error($terms) || !$terms) {
            return [];
        }
        $out = [];
        foreach ($terms as $term) {
            if ($term instanceof WP_Term) {
                $out[] = [
                    'id' => (int) $term->term_id,
                    'name' => (string) $term->name,
                    'slug' => (string) $term->slug,
                ];
            }
        }
        return $out;
    }
}

if (!function_exists('hw_story_manager_details_payload')) {
    /**
     * Reader-facing fields already stored on the story.
     *
     * @param array{attachment_id?:int,url?:string} $cover
     * @return array<string,mixed>
     */
    function hw_story_manager_details_payload($story_id, $post, array $cover) {
        $story_id = (int) $story_id;
        $warnings = get_post_meta($story_id, 'hw_story_content_warnings', true);
        if (!is_array($warnings)) {
            $warnings = [];
        }
        $genre_options = function_exists('hw_cs_get_genre_terms') ? hw_cs_get_genre_terms() : hw_story_manager_term_catalog('genre');
        $tag_options = [];
        if (function_exists('hw_cs_get_story_tags_grouped')) {
            foreach (hw_cs_get_story_tags_grouped() as $group) {
                foreach ((array) ($group['terms'] ?? []) as $term) {
                    if (!is_array($term)) {
                        continue;
                    }
                    $tag_options[] = [
                        'id' => (int) ($term['id'] ?? 0),
                        'name' => (string) ($term['name'] ?? ''),
                        'slug' => (string) ($term['slug'] ?? ''),
                    ];
                    if (count($tag_options) >= 250) {
                        break 2;
                    }
                }
            }
        } else {
            $tag_options = hw_story_manager_term_catalog('story_tag');
        }
        $status_options = [];
        $source = function_exists('hw_cs_story_status_options') ? hw_cs_story_status_options() : [];
        foreach ($source as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status_options[] = [
                'slug' => (string) ($row['slug'] ?? ''),
                'label' => (string) ($row['label'] ?? ''),
            ];
        }
        if (!$status_options) {
            $status_options = [
                ['slug' => 'ongoing', 'label' => __('Ongoing', 'default')],
                ['slug' => 'completed', 'label' => __('Completed', 'default')],
                ['slug' => 'hiatus', 'label' => __('Hiatus', 'default')],
            ];
        }
        $synopsis = function_exists('hw_story_synopsis_text')
            ? (string) hw_story_synopsis_text($story_id)
            : (string) get_post_meta($story_id, 'hw_story_synopsis', true);
        return [
            'title' => $post ? get_the_title($post) : '',
            'synopsis' => $synopsis,
            'cover_url' => (string) ($cover['url'] ?? ''),
            'cover_id' => (int) ($cover['attachment_id'] ?? 0),
            'publication' => $post ? (string) $post->post_status : '',
            'story_status' => sanitize_key((string) get_post_meta($story_id, 'story_status', true)),
            'content_rating' => sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true)),
            'content_warnings' => array_values(array_filter(array_map('strval', $warnings))),
            'genres' => hw_story_manager_term_list($story_id, 'genre'),
            'tags' => hw_story_manager_term_list($story_id, 'story_tag'),
            'genre_options' => $genre_options,
            'tag_options' => $tag_options,
            'warning_presets' => ['Violence', 'Blood', 'Strong Language', 'Gore', 'Abuse', 'Trauma', 'Sexual Content', 'Substance Use'],
            'story_status_options' => $status_options,
            'rating_options' => [
                ['slug' => 'everyone', 'label' => __('Everyone', 'default')],
                ['slug' => 'teen', 'label' => __('Teen (13+)', 'default')],
                ['slug' => 'mature', 'label' => __('Mature (17+)', 'default')],
                ['slug' => 'explicit', 'label' => __('Explicit / Adult', 'default')],
            ],
        ];
    }
}

if (!function_exists('hw_story_manager_term_catalog')) {
    /**
     * @return list<array{id:int,name:string,slug:string}>
     */
    function hw_story_manager_term_catalog($taxonomy) {
        if (!taxonomy_exists((string) $taxonomy)) {
            return [];
        }
        $terms = get_terms([
            'taxonomy' => (string) $taxonomy,
            'hide_empty' => false,
            'number' => 200,
            'orderby' => 'name',
            'order' => 'ASC',
        ]);
        if (is_wp_error($terms) || !$terms) {
            return [];
        }
        $out = [];
        foreach ($terms as $term) {
            if ($term instanceof WP_Term) {
                $out[] = [
                    'id' => (int) $term->term_id,
                    'name' => (string) $term->name,
                    'slug' => (string) $term->slug,
                ];
            }
        }
        return $out;
    }
}

if (!function_exists('hw_story_manager_workspace_fields')) {
    /**
     * @param array<string,mixed> $cover
     * @param array<int,array<string,mixed>> $chapters
     * @param array<int,array<string,mixed>> $entities
     * @param array<int,array<string,mixed>> $notes
     * @param array<int,array<string,mixed>> $links
     * @return array<string,mixed>
     */
    function hw_story_manager_workspace_fields($story_id, $post, array $cover, array $chapters, array $entities, array $notes, array $links) {
        $story_id = (int) $story_id;
        $categories = hw_story_manager_world_category_list($story_id, $entities);
        $author = '';
        if ($post) {
            $author = (string) get_the_author_meta('display_name', (int) $post->post_author);
        }
        return [
            'author' => $author,
            'story_status' => sanitize_key((string) get_post_meta($story_id, 'story_status', true)),
            'chapter_count' => count($chapters),
            'continue_chapter' => hw_story_manager_pick_continue_chapter($chapters),
            'progress' => hw_story_manager_progress($chapters, $entities, $links),
            'attention' => hw_story_manager_attention($story_id, $chapters, (string) ($cover['url'] ?? '')),
            'recent' => hw_story_manager_recent($chapters, $entities, $notes),
            'details' => hw_story_manager_details_payload($story_id, $post, $cover),
            'world_categories' => $categories,
        ];
    }
}

if (!function_exists('hw_story_manager_ajax_details_save')) {
    /**
     * Writes the same reader-facing story fields as Create Story, inside the workspace.
     */
    function hw_story_manager_ajax_details_save() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $post = get_post($story_id);
        if (!$post || $post->post_type !== 'story') {
            wp_send_json_error(['message' => 'Invalid story.'], 403);
        }

        $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
        if ($title === '') {
            wp_send_json_error(['message' => 'Title is required.']);
        }
        $synopsis = isset($_POST['synopsis']) ? sanitize_textarea_field(wp_unslash((string) $_POST['synopsis'])) : '';
        $story_status = isset($_POST['story_status']) ? sanitize_key((string) wp_unslash($_POST['story_status'])) : '';
        $allowed_status = ['ongoing', 'completed', 'hiatus'];
        if ($story_status !== '' && !in_array($story_status, $allowed_status, true)) {
            $story_status = '';
        }
        $rating = isset($_POST['content_rating']) ? sanitize_key((string) wp_unslash($_POST['content_rating'])) : '';
        $allowed_rating = ['', 'everyone', 'teen', 'mature', 'explicit'];
        if (!in_array($rating, $allowed_rating, true)) {
            $rating = '';
        }
        $warnings = [];
        if (isset($_POST['content_warnings'])) {
            $raw_warnings = wp_unslash($_POST['content_warnings']); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per value below.
            foreach ((array) $raw_warnings as $warning) {
                $warning = sanitize_text_field((string) $warning);
                if ($warning !== '') {
                    $warnings[] = $warning;
                }
            }
            $warnings = array_values(array_unique($warnings));
        }

        wp_update_post([
            'ID' => $story_id,
            'post_title' => $title,
        ]);
        update_post_meta($story_id, 'hw_story_synopsis', $synopsis);
        update_post_meta($story_id, 'hw_story_content_rating', $rating);
        update_post_meta($story_id, 'hw_story_content_warnings', $warnings);
        if ($story_status !== '') {
            update_post_meta($story_id, 'story_status', $story_status);
            if (taxonomy_exists('story_status')) {
                if (!term_exists($story_status, 'story_status')) {
                    wp_insert_term(ucfirst($story_status), 'story_status', ['slug' => $story_status]);
                }
                wp_set_object_terms($story_id, [$story_status], 'story_status', false);
            }
        }

        $genre_ids = isset($_POST['genre_ids']) ? array_values(array_filter(array_map('absint', (array) wp_unslash($_POST['genre_ids'])))) : [];
        if (taxonomy_exists('genre')) {
            wp_set_object_terms($story_id, $genre_ids, 'genre', false);
        }
        $tag_ids = isset($_POST['tag_ids']) ? array_values(array_filter(array_map('absint', (array) wp_unslash($_POST['tag_ids'])))) : [];
        if (taxonomy_exists('story_tag')) {
            wp_set_object_terms($story_id, $tag_ids, 'story_tag', false);
        }

        $publication = isset($_POST['publication']) ? sanitize_key((string) wp_unslash($_POST['publication'])) : '';
        if ($publication !== '' && $publication !== (string) $post->post_status) {
            if (!in_array($publication, ['draft', 'publish', 'private'], true)) {
                wp_send_json_error(['message' => 'Invalid publication status.']);
            }
            $confirm = isset($_POST['confirm_publication'])
                ? sanitize_text_field(wp_unslash((string) $_POST['confirm_publication']))
                : '';
            if ($confirm !== '1') {
                wp_send_json_error(['message' => 'Confirm the publication change.']);
            }
            wp_update_post(['ID' => $story_id, 'post_status' => $publication]);
        }

        if (!empty($_POST['remove_cover'])) {
            delete_post_thumbnail($story_id);
        }
        if (!empty($_FILES['cover']) && !empty($_FILES['cover']['tmp_name'])) {
            if (!function_exists('hw_cs_handle_cover_upload')) {
                $creator = __DIR__ . '/HearthWriteAuthorDashboardCreateStoryData.php';
                if (is_readable($creator)) {
                    require_once $creator;
                }
            }
            if (!function_exists('hw_cs_handle_cover_upload')) {
                wp_send_json_error(['message' => 'Cover upload is unavailable.']);
            }
            $upload = hw_cs_handle_cover_upload();
            if (empty($upload['ok'])) {
                wp_send_json_error(['message' => (string) ($upload['error'] ?? 'Cover upload failed.')]);
            }
            $attachment_id = (int) ($upload['attachment_id'] ?? 0);
            if ($attachment_id > 0) {
                set_post_thumbnail($story_id, $attachment_id);
            }
        }

        wp_send_json_success(hw_story_manager_bootstrap_payload($story_id));
    }
}

if (!function_exists('hw_story_manager_ajax_media_upload')) {
    /**
     * Portrait or reference image for a planning entity. Returns an attachment id.
     */
    function hw_story_manager_ajax_media_upload() {
        hw_story_manager_require_author();
        hw_story_manager_story_id();
        $tmp = isset($_FILES['file']['tmp_name']) ? sanitize_text_field((string) $_FILES['file']['tmp_name']) : '';
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            wp_send_json_error(['message' => 'No image received.']);
        }
        $file = [
            'tmp_name' => $tmp,
            'size' => isset($_FILES['file']['size']) ? absint($_FILES['file']['size']) : 0,
            'name' => isset($_FILES['file']['name']) ? sanitize_file_name(wp_unslash((string) $_FILES['file']['name'])) : '',
        ];
        if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            wp_send_json_error(['message' => 'Image must be 5MB or smaller.']);
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            wp_send_json_error(['message' => 'Image must be JPG, PNG, or WebP.']);
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $attachment_id = media_handle_upload('file', 0);
        if (is_wp_error($attachment_id)) {
            wp_send_json_error(['message' => $attachment_id->get_error_message()]);
        }
        $size = (isset($_POST['size']) && sanitize_key(wp_unslash((string) $_POST['size'])) === 'large') ? 'large' : 'medium';
        $src = wp_get_attachment_image_src((int) $attachment_id, $size);
        $payload = [
            'media_id' => (int) $attachment_id,
            'media_url' => is_array($src) ? (string) $src[0] : (string) wp_get_attachment_image_url((int) $attachment_id, $size),
        ];
        if ($size === 'large' && is_array($src)) {
            $payload['width'] = (int) $src[1];
            $payload['height'] = (int) $src[2];
        }
        wp_send_json_success($payload);
    }
}

if (!function_exists('hw_story_manager_publish_strip')) {
    /**
     * @return array<string,mixed>
     */
    function hw_story_manager_publish_strip(int $story_id): array {
        $story_id = (int) $story_id;
        $post = get_post($story_id);
        $checklist = function_exists('hw_ad_manage_launch_checklist') ? hw_ad_manage_launch_checklist($story_id) : [];
        $done = 0;
        foreach ($checklist as $item) {
            if (!empty($item['done'])) {
                $done++;
            }
        }
        $health = function_exists('hw_publish_gate_story') ? hw_publish_gate_story($story_id) : null;
        $attention = function_exists('hw_ad_story_card_attention') ? hw_ad_story_card_attention($story_id) : null;
        $reasons = (is_array($attention) && !empty($attention['reasons']) && is_array($attention['reasons']))
            ? array_values(array_filter(array_map('strval', $attention['reasons'])))
            : [];
        $import = function_exists('hw_story_is_import') && hw_story_is_import($story_id);
        $items = [];
        foreach ($checklist as $item) {
            if (!is_array($item)) {
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $items[] = [
                'label' => $label,
                'done' => !empty($item['done']),
            ];
        }
        return [
            'status' => $post ? (string) $post->post_status : '',
            'checklist_done' => $done,
            'checklist_total' => count($checklist),
            'items' => $items,
            'blockers' => (is_array($health) && !empty($health['blockers'])) ? array_values(array_map('strval', $health['blockers'])) : [],
            'warnings' => (is_array($health) && !empty($health['warnings'])) ? array_values(array_map('strval', $health['warnings'])) : [],
            'care' => $reasons,
            'is_import' => $import,
            'support_url' => function_exists('hw_story_support_url') ? (string) hw_story_support_url($story_id) : '',
        ];
    }
}

