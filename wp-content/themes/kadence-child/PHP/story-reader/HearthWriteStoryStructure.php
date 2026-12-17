<?php
/**
 * Story structure: volumes, arcs, and chapter assignments.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_register_story_structure_cpts')) {
    function hw_register_story_structure_cpts() {
        register_post_type('story_volume', [
            'labels' => [
                'name' => __('Volumes', 'default'),
                'singular_name' => __('Volume', 'default'),
                'add_new_item' => __('Add New Volume', 'default'),
                'edit_item' => __('Edit Volume', 'default'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'supports' => ['title', 'editor', 'excerpt', 'page-attributes'],
            'menu_icon' => 'dashicons-book-alt',
        ]);

        register_post_type('story_arc', [
            'labels' => [
                'name' => __('Arcs', 'default'),
                'singular_name' => __('Arc', 'default'),
                'add_new_item' => __('Add New Arc', 'default'),
                'edit_item' => __('Edit Arc', 'default'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => 'edit.php?post_type=story_volume',
            'supports' => ['title', 'editor', 'excerpt', 'page-attributes'],
        ]);
    }
}
add_action('init', 'hw_register_story_structure_cpts');

if (!function_exists('hw_story_structure_user_can_edit')) {
    function hw_story_structure_user_can_edit($story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0 || get_post_type($story_id) !== 'story') {
            return false;
        }
        if (function_exists('hw_ad_chapter_user_can_edit_story')) {
            return hw_ad_chapter_user_can_edit_story($story_id);
        }
        $post = get_post($story_id);
        if (!$post) {
            return false;
        }
        $uid = get_current_user_id();
        return ((int) $post->post_author === $uid) || current_user_can('edit_post', $story_id);
    }
}

if (!function_exists('hw_story_structure_bust_cache')) {
    function hw_story_structure_bust_cache($story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            return;
        }
        if (function_exists('hw_story_refresh_chapter_catalog')) {
            hw_story_refresh_chapter_catalog($story_id);
        }
    }
}

if (!function_exists('hw_story_chapter_volume_id')) {
    function hw_story_chapter_volume_id($chapter_id) {
        $chapter_id = (int) $chapter_id;
        if ($chapter_id <= 0) {
            return 0;
        }
        $keys = ['chapter_volume_id', 'chapter_volume', 'volume_id', 'volume'];
        foreach ($keys as $key) {
            $value = (int) get_post_meta($chapter_id, $key, true);
            if ($value > 0) {
                return $value;
            }
        }
        return 0;
    }
}

if (!function_exists('hw_story_chapter_arc_id')) {
    function hw_story_chapter_arc_id($chapter_id) {
        $chapter_id = (int) $chapter_id;
        if ($chapter_id <= 0) {
            return 0;
        }
        return (int) get_post_meta($chapter_id, 'chapter_arc_id', true);
    }
}

if (!function_exists('hw_story_get_volumes')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_story_get_volumes($story_id, $post_status = 'publish') {
        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            return [];
        }
        $statuses = is_array($post_status) ? $post_status : [$post_status];
        $query = new WP_Query([
            'post_type' => 'story_volume',
            'post_status' => $statuses,
            'posts_per_page' => 200,
            'orderby' => [
                'meta_value_num' => 'ASC',
                'menu_order' => 'ASC',
                'date' => 'ASC',
            ],
            'meta_key' => 'volume_number',
            'meta_query' => [
                [
                    'key' => 'volume_story',
                    'value' => $story_id,
                    'compare' => '=',
                ],
            ],
            'no_found_rows' => true,
        ]);
        $out = [];
        foreach ($query->posts ?: [] as $post) {
            $vid = (int) $post->ID;
            $out[] = [
                'id' => $vid,
                'title' => hw_plain_display_text(get_the_title($post)),
                'number' => (int) get_post_meta($vid, 'volume_number', true),
                'description' => (string) get_post_meta($vid, 'volume_description', true),
                'menu_order' => (int) $post->menu_order,
            ];
        }
        wp_reset_postdata();
        return $out;
    }
}

if (!function_exists('hw_story_get_arcs')) {
    /**
     * @return list<array<string,mixed>>
     */
    function hw_story_get_arcs($volume_id, $post_status = 'publish') {
        $volume_id = (int) $volume_id;
        if ($volume_id <= 0) {
            return [];
        }
        $statuses = is_array($post_status) ? $post_status : [$post_status];
        $query = new WP_Query([
            'post_type' => 'story_arc',
            'post_status' => $statuses,
            'posts_per_page' => 200,
            'orderby' => [
                'meta_value_num' => 'ASC',
                'menu_order' => 'ASC',
                'date' => 'ASC',
            ],
            'meta_key' => 'arc_number',
            'meta_query' => [
                [
                    'key' => 'arc_volume_id',
                    'value' => $volume_id,
                    'compare' => '=',
                ],
            ],
            'no_found_rows' => true,
        ]);
        $out = [];
        foreach ($query->posts ?: [] as $post) {
            $aid = (int) $post->ID;
            $out[] = [
                'id' => $aid,
                'volume_id' => $volume_id,
                'story_id' => (int) get_post_meta($aid, 'arc_story', true),
                'title' => hw_plain_display_text(get_the_title($post)),
                'number' => (int) get_post_meta($aid, 'arc_number', true),
                'description' => (string) get_post_meta($aid, 'arc_description', true),
                'menu_order' => (int) $post->menu_order,
            ];
        }
        wp_reset_postdata();
        return $out;
    }
}

if (!function_exists('hw_story_volume_belongs_to_story')) {
    function hw_story_volume_belongs_to_story($volume_id, $story_id) {
        $volume_id = (int) $volume_id;
        $story_id = (int) $story_id;
        if ($volume_id <= 0 || $story_id <= 0) {
            return false;
        }
        if (get_post_type($volume_id) !== 'story_volume') {
            return false;
        }
        return (int) get_post_meta($volume_id, 'volume_story', true) === $story_id;
    }
}

if (!function_exists('hw_story_arc_belongs_to_story')) {
    function hw_story_arc_belongs_to_story($arc_id, $story_id) {
        $arc_id = (int) $arc_id;
        $story_id = (int) $story_id;
        if ($arc_id <= 0 || $story_id <= 0) {
            return false;
        }
        if (get_post_type($arc_id) !== 'story_arc') {
            return false;
        }
        return (int) get_post_meta($arc_id, 'arc_story', true) === $story_id;
    }
}

if (!function_exists('hw_story_normalize_chapter_structure')) {
    /**
     * @return array{volume_id:int,arc_id:int}|WP_Error
     */
    function hw_story_normalize_chapter_structure($story_id, $volume_id, $arc_id) {
        $story_id = (int) $story_id;
        $volume_id = max(0, (int) $volume_id);
        $arc_id = max(0, (int) $arc_id);

        if ($arc_id > 0) {
            if (!hw_story_arc_belongs_to_story($arc_id, $story_id)) {
                return new WP_Error('invalid_arc', __('Arc does not belong to this story.', 'default'));
            }
            $arc_volume = (int) get_post_meta($arc_id, 'arc_volume_id', true);
            if ($arc_volume <= 0) {
                return new WP_Error('invalid_arc', __('Arc has no parent volume.', 'default'));
            }
            if ($volume_id > 0 && $volume_id !== $arc_volume) {
                return new WP_Error('structure_mismatch', __('Arc must belong to the selected volume.', 'default'));
            }
            $volume_id = $arc_volume;
        }

        if ($volume_id > 0 && !hw_story_volume_belongs_to_story($volume_id, $story_id)) {
            return new WP_Error('invalid_volume', __('Volume does not belong to this story.', 'default'));
        }

        if ($volume_id <= 0) {
            $arc_id = 0;
        }

        return [
            'volume_id' => $volume_id,
            'arc_id' => $arc_id,
        ];
    }
}

if (!function_exists('hw_story_assign_chapter_structure')) {
    function hw_story_assign_chapter_structure($chapter_id, $story_id, $volume_id, $arc_id) {
        $chapter_id = (int) $chapter_id;
        $story_id = (int) $story_id;
        if ($chapter_id <= 0 || get_post_type($chapter_id) !== 'chapter') {
            return new WP_Error('invalid_chapter', __('Invalid chapter.', 'default'));
        }
        if ((int) get_post_meta($chapter_id, 'story', true) !== $story_id) {
            return new WP_Error('invalid_chapter', __('Chapter does not belong to this story.', 'default'));
        }

        $normalized = hw_story_normalize_chapter_structure($story_id, $volume_id, $arc_id);
        if (is_wp_error($normalized)) {
            return $normalized;
        }

        if ($normalized['volume_id'] > 0) {
            update_post_meta($chapter_id, 'chapter_volume_id', $normalized['volume_id']);
        } else {
            delete_post_meta($chapter_id, 'chapter_volume_id');
        }

        if ($normalized['arc_id'] > 0) {
            update_post_meta($chapter_id, 'chapter_arc_id', $normalized['arc_id']);
        } else {
            delete_post_meta($chapter_id, 'chapter_arc_id');
        }

        hw_story_structure_bust_cache($story_id);
        return $normalized;
    }
}

if (!function_exists('hw_story_clear_chapters_volume')) {
    function hw_story_clear_chapters_volume($volume_id) {
        $volume_id = (int) $volume_id;
        if ($volume_id <= 0) {
            return;
        }
        $story_id = (int) get_post_meta($volume_id, 'volume_story', true);
        $query = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => ['publish', 'draft', 'future', 'private'],
            'posts_per_page' => 500,
            'fields' => 'ids',
            'meta_query' => [
                [
                    'key' => 'chapter_volume_id',
                    'value' => $volume_id,
                    'compare' => '=',
                ],
            ],
            'no_found_rows' => true,
        ]);
        foreach ($query->posts ?: [] as $chapter_id) {
            delete_post_meta((int) $chapter_id, 'chapter_volume_id');
            delete_post_meta((int) $chapter_id, 'chapter_arc_id');
        }
        wp_reset_postdata();
        if ($story_id > 0) {
            hw_story_structure_bust_cache($story_id);
        }
    }
}

if (!function_exists('hw_story_clear_chapters_arc')) {
    function hw_story_clear_chapters_arc($arc_id, $keep_volume = true) {
        $arc_id = (int) $arc_id;
        if ($arc_id <= 0) {
            return;
        }
        $story_id = (int) get_post_meta($arc_id, 'arc_story', true);
        $query = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => ['publish', 'draft', 'future', 'private'],
            'posts_per_page' => 500,
            'fields' => 'ids',
            'meta_query' => [
                [
                    'key' => 'chapter_arc_id',
                    'value' => $arc_id,
                    'compare' => '=',
                ],
            ],
            'no_found_rows' => true,
        ]);
        foreach ($query->posts ?: [] as $chapter_id) {
            delete_post_meta((int) $chapter_id, 'chapter_arc_id');
            if (!$keep_volume) {
                delete_post_meta((int) $chapter_id, 'chapter_volume_id');
            }
        }
        wp_reset_postdata();
        if ($story_id > 0) {
            hw_story_structure_bust_cache($story_id);
        }
    }
}

if (!function_exists('hw_story_save_volume')) {
    /**
     * @return array<string,mixed>|WP_Error
     */
    function hw_story_save_volume($story_id, array $args) {
        $story_id = (int) $story_id;
        if (!hw_story_structure_user_can_edit($story_id)) {
            return new WP_Error('forbidden', __('You cannot edit this story.', 'default'));
        }

        $volume_id = isset($args['id']) ? absint($args['id']) : 0;
        $title = isset($args['title']) ? sanitize_text_field((string) $args['title']) : '';
        if ($title === '') {
            return new WP_Error('missing_title', __('Volume title is required.', 'default'));
        }
        $number = isset($args['number']) ? max(1, (int) $args['number']) : 1;
        $description = isset($args['description']) ? sanitize_textarea_field((string) $args['description']) : '';

        if ($volume_id > 0) {
            if (!hw_story_volume_belongs_to_story($volume_id, $story_id)) {
                return new WP_Error('invalid_volume', __('Volume not found.', 'default'));
            }
            wp_update_post([
                'ID' => $volume_id,
                'post_title' => $title,
                'menu_order' => $number,
            ]);
        } else {
            $volume_id = (int) wp_insert_post([
                'post_type' => 'story_volume',
                'post_status' => 'publish',
                'post_title' => $title,
                'menu_order' => $number,
            ], true);
            if (is_wp_error($volume_id)) {
                return $volume_id;
            }
            update_post_meta($volume_id, 'volume_story', $story_id);
        }

        update_post_meta($volume_id, 'volume_number', $number);
        update_post_meta($volume_id, 'volume_description', $description);
        hw_story_structure_bust_cache($story_id);

        return [
            'id' => $volume_id,
            'title' => $title,
            'number' => $number,
            'description' => $description,
        ];
    }
}

if (!function_exists('hw_story_delete_volume')) {
    function hw_story_delete_volume($story_id, $volume_id) {
        $story_id = (int) $story_id;
        $volume_id = (int) $volume_id;
        if (!hw_story_structure_user_can_edit($story_id)) {
            return new WP_Error('forbidden', __('You cannot edit this story.', 'default'));
        }
        if (!hw_story_volume_belongs_to_story($volume_id, $story_id)) {
            return new WP_Error('invalid_volume', __('Volume not found.', 'default'));
        }

        $arcs = hw_story_get_arcs($volume_id, ['publish', 'draft', 'private']);
        foreach ($arcs as $arc) {
            hw_story_clear_chapters_arc((int) $arc['id'], false);
            wp_delete_post((int) $arc['id'], true);
        }
        hw_story_clear_chapters_volume($volume_id);
        wp_delete_post($volume_id, true);
        hw_story_structure_bust_cache($story_id);
        return true;
    }
}

if (!function_exists('hw_story_save_arc')) {
    /**
     * @return array<string,mixed>|WP_Error
     */
    function hw_story_save_arc($story_id, array $args) {
        $story_id = (int) $story_id;
        if (!hw_story_structure_user_can_edit($story_id)) {
            return new WP_Error('forbidden', __('You cannot edit this story.', 'default'));
        }

        $volume_id = isset($args['volume_id']) ? absint($args['volume_id']) : 0;
        if ($volume_id <= 0 || !hw_story_volume_belongs_to_story($volume_id, $story_id)) {
            return new WP_Error('invalid_volume', __('Select a valid volume.', 'default'));
        }

        $arc_id = isset($args['id']) ? absint($args['id']) : 0;
        $title = isset($args['title']) ? sanitize_text_field((string) $args['title']) : '';
        if ($title === '') {
            return new WP_Error('missing_title', __('Arc title is required.', 'default'));
        }
        $number = isset($args['number']) ? max(1, (int) $args['number']) : 1;
        $description = isset($args['description']) ? sanitize_textarea_field((string) $args['description']) : '';

        if ($arc_id > 0) {
            if (!hw_story_arc_belongs_to_story($arc_id, $story_id)) {
                return new WP_Error('invalid_arc', __('Arc not found.', 'default'));
            }
            $old_volume = (int) get_post_meta($arc_id, 'arc_volume_id', true);
            wp_update_post([
                'ID' => $arc_id,
                'post_title' => $title,
                'menu_order' => $number,
            ]);
            update_post_meta($arc_id, 'arc_volume_id', $volume_id);
            update_post_meta($arc_id, 'arc_story', $story_id);
            if ($old_volume > 0 && $old_volume !== $volume_id) {
                $query = new WP_Query([
                    'post_type' => 'chapter',
                    'post_status' => ['publish', 'draft', 'future', 'private'],
                    'posts_per_page' => 500,
                    'fields' => 'ids',
                    'meta_query' => [
                        ['key' => 'chapter_arc_id', 'value' => $arc_id, 'compare' => '='],
                    ],
                    'no_found_rows' => true,
                ]);
                foreach ($query->posts ?: [] as $chapter_id) {
                    update_post_meta((int) $chapter_id, 'chapter_volume_id', $volume_id);
                }
                wp_reset_postdata();
            }
        } else {
            $arc_id = (int) wp_insert_post([
                'post_type' => 'story_arc',
                'post_status' => 'publish',
                'post_title' => $title,
                'menu_order' => $number,
            ], true);
            if (is_wp_error($arc_id)) {
                return $arc_id;
            }
            update_post_meta($arc_id, 'arc_volume_id', $volume_id);
            update_post_meta($arc_id, 'arc_story', $story_id);
        }

        update_post_meta($arc_id, 'arc_number', $number);
        update_post_meta($arc_id, 'arc_description', $description);
        hw_story_structure_bust_cache($story_id);

        return [
            'id' => $arc_id,
            'volume_id' => $volume_id,
            'title' => $title,
            'number' => $number,
            'description' => $description,
        ];
    }
}

if (!function_exists('hw_story_delete_arc')) {
    function hw_story_delete_arc($story_id, $arc_id) {
        $story_id = (int) $story_id;
        $arc_id = (int) $arc_id;
        if (!hw_story_structure_user_can_edit($story_id)) {
            return new WP_Error('forbidden', __('You cannot edit this story.', 'default'));
        }
        if (!hw_story_arc_belongs_to_story($arc_id, $story_id)) {
            return new WP_Error('invalid_arc', __('Arc not found.', 'default'));
        }
        hw_story_clear_chapters_arc($arc_id, true);
        wp_delete_post($arc_id, true);
        hw_story_structure_bust_cache($story_id);
        return true;
    }
}

if (!function_exists('hw_story_volume_public_name')) {
    /**
     * The volume's title is its public name. "Volume N" is only the fallback when a volume has no title.
     */
    function hw_story_volume_public_name($title, $number = 1) {
        $title = trim((string) $title);
        if ($title !== '') {
            return $title;
        }
        return sprintf(
            /* translators: %d: volume number */
            __('Volume %d', 'default'),
            max(1, (int) $number)
        );
    }
}

if (!function_exists('hw_story_chapter_structure')) {
    /**
     * @return array{volume_id:int,arc_id:int,volume_label:string,arc_label:string}
     */
    function hw_story_chapter_structure($chapter_id) {
        $chapter_id = (int) $chapter_id;
        $volume_id = hw_story_chapter_volume_id($chapter_id);
        $arc_id = hw_story_chapter_arc_id($chapter_id);
        $volume_label = '';
        $arc_label = '';
        if ($volume_id > 0) {
            $num = (int) get_post_meta($volume_id, 'volume_number', true);
            $volume_label = hw_story_volume_public_name(get_the_title($volume_id), $num > 0 ? $num : 1);
        }
        if ($arc_id > 0) {
            $arc_label = get_the_title($arc_id);
        }
        return [
            'volume_id' => $volume_id,
            'arc_id' => $arc_id,
            'volume_label' => $volume_label,
            'arc_label' => $arc_label,
        ];
    }
}

if (!function_exists('hw_story_chapter_structure_label')) {
    /**
     * Human label for volume / arc / chapter number, e.g. "Volume 1 · Arc Name · Ch. 3".
     */
    function hw_story_chapter_structure_label($chapter_id, $chapter_number = '') {
        $chapter_id = (int) $chapter_id;
        if ($chapter_id <= 0 || !function_exists('hw_story_chapter_structure')) {
            return '';
        }
        $struct = hw_story_chapter_structure($chapter_id);
        $parts = [];
        if (!empty($struct['volume_label'])) {
            $parts[] = (string) $struct['volume_label'];
        }
        if (!empty($struct['arc_label'])) {
            $parts[] = (string) $struct['arc_label'];
        }
        if ($chapter_number !== '' && $chapter_number !== null) {
            $parts[] = sprintf(/* translators: %s: chapter number */ __('Ch. %s', 'default'), (string) $chapter_number);
        }
        if (count($parts) <= 1) {
            return '';
        }
        return implode(' · ', $parts);
    }
}

if (!function_exists('hw_story_structure_for_story')) {
    /**
     * Build nested volume → arc → chapter tree for studio or public TOC grouping.
     *
     * @param list<array<string,mixed>> $chapter_rows Rows with at least id, volume_id, arc_id keys
     * @return array{volumes:list<array>,ungrouped:list<array>,has_volumes:bool,has_arcs:bool}
     */
    function hw_story_structure_for_story($story_id, array $chapter_rows, $post_status = 'publish') {
        $story_id = (int) $story_id;
        $volumes_raw = hw_story_get_volumes($story_id, $post_status);
        $volumes = [];
        $has_arcs = false;

        foreach ($volumes_raw as $vol) {
            $vid = (int) $vol['id'];
            $arcs_raw = hw_story_get_arcs($vid, $post_status);
            $arcs = [];
            foreach ($arcs_raw as $arc) {
                $aid = (int) $arc['id'];
                $arcs[$aid] = array_merge($arc, [
                    'chapters' => [],
                    'volume_only' => [],
                ]);
                $has_arcs = true;
            }
            $volumes[$vid] = array_merge($vol, [
                'arcs' => $arcs,
                'volume_only' => [],
            ]);
        }

        $ungrouped = [];
        foreach ($chapter_rows as $row) {
            $vid = (int) ($row['volume_id'] ?? 0);
            $aid = (int) ($row['arc_id'] ?? 0);
            if ($vid > 0 && isset($volumes[$vid])) {
                if ($aid > 0 && isset($volumes[$vid]['arcs'][$aid])) {
                    $volumes[$vid]['arcs'][$aid]['chapters'][] = $row;
                } else {
                    $volumes[$vid]['volume_only'][] = $row;
                }
            } else {
                $ungrouped[] = $row;
            }
        }

        return [
            'volumes' => array_values($volumes),
            'ungrouped' => $ungrouped,
            'has_volumes' => !empty($volumes),
            'has_arcs' => $has_arcs,
        ];
    }
}

if (!function_exists('hw_story_structure_tree_for_studio')) {
    /**
     * @return array<string,mixed>
     */
    function hw_story_structure_tree_for_studio($story_id) {
        $story_id = (int) $story_id;
        if ($story_id <= 0) {
            return ['volumes' => [], 'ungrouped' => []];
        }

        $chapters = function_exists('hw_ad_chapter_list_for_story')
            ? hw_ad_chapter_list_for_story($story_id)
            : [];

        $rows = [];
        foreach ($chapters as $ch) {
            $cid = (int) ($ch['id'] ?? 0);
            $rows[] = array_merge($ch, [
                'volume_id' => hw_story_chapter_volume_id($cid),
                'arc_id' => hw_story_chapter_arc_id($cid),
            ]);
        }

        $structure = hw_story_structure_for_story($story_id, $rows, ['publish', 'draft', 'future', 'private']);
        $volumes_out = [];
        foreach ($structure['volumes'] as $vol) {
            $arcs_out = [];
            foreach ($vol['arcs'] as $arc) {
                $arcs_out[] = [
                    'id' => (int) $arc['id'],
                    'volume_id' => (int) $arc['volume_id'],
                    'title' => (string) $arc['title'],
                    'number' => (int) $arc['number'],
                    'description' => (string) $arc['description'],
                    'chapters' => array_values($arc['chapters']),
                ];
            }
            $volumes_out[] = [
                'id' => (int) $vol['id'],
                'title' => (string) $vol['title'],
                'number' => (int) $vol['number'],
                'description' => (string) $vol['description'],
                'arcs' => $arcs_out,
                'volume_only' => array_values($vol['volume_only']),
            ];
        }

        return [
            'volumes' => $volumes_out,
            'ungrouped' => array_values($structure['ungrouped']),
            'has_volumes' => !empty($structure['has_volumes']),
            'has_arcs' => !empty($structure['has_arcs']),
        ];
    }
}

// Back-compat wrappers used by story hero.
if (!function_exists('hw_hero_get_story_volumes')) {
    function hw_hero_get_story_volumes($story_id) {
        $story_id = (int) $story_id;
        $volumes = hw_story_get_volumes($story_id, 'publish');
        $ids = array_map(static function ($v) {
            return (int) $v['id'];
        }, $volumes);
        if (empty($ids)) {
            return new WP_Query(['post__in' => [0]]);
        }
        return new WP_Query([
            'post_type' => 'story_volume',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'post__in' => $ids,
            'orderby' => 'post__in',
        ]);
    }
}

if (!function_exists('hw_hero_get_chapter_volume_id')) {
    function hw_hero_get_chapter_volume_id($chapter_id) {
        return hw_story_chapter_volume_id($chapter_id);
    }
}
