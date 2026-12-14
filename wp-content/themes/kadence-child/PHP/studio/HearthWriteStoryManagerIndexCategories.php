<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_manager_index_categories')) {
    /** @return list<array<string, mixed>> */
    function hw_story_manager_index_categories(int $story_id): array {
        $raw = get_post_meta((int) $story_id, 'hw_story_manager_index_categories', true);
        return is_array($raw) ? array_values($raw) : [];
    }
}

if (!function_exists('hw_story_manager_index_category_lock_name')) {
    function hw_story_manager_index_category_lock_name(int $story_id): string {
        global $wpdb;
        return 'hw_sm_index_' . md5($wpdb->prefix . ':' . (int) $story_id);
    }
}

if (!function_exists('hw_story_manager_mutate_index_categories')) {
    /** @return list<array<string, mixed>>|WP_Error */
    function hw_story_manager_mutate_index_categories(int $story_id, callable $mutate, int $timeout = 5): array|WP_Error {
        global $wpdb;
        $lock = hw_story_manager_index_category_lock_name($story_id);
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, $timeout));
        if ((string) $acquired !== '1') {
            return new WP_Error('index_busy', 'The Index is busy. Please try again.', ['status' => 503]);
        }
        try {
            // A request may have cached this story's meta while waiting for the lock.
            wp_cache_delete((string) $story_id, 'post_meta');
            $current = hw_story_manager_index_categories($story_id);
            $categories = $mutate($current);
            if (is_wp_error($categories)) {
                return $categories;
            }
            if ($categories !== $current && !update_post_meta($story_id, 'hw_story_manager_index_categories', wp_slash($categories))) {
                return new WP_Error('index_save_failed', 'The Index could not be saved. Please try again.', ['status' => 500]);
            }
            return $categories;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
}

if (!function_exists('hw_story_manager_ajax_index_category')) {
    function hw_story_manager_ajax_index_category(): void {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $op = isset($_POST['op']) && is_string($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';
        $id = isset($_POST['category_id']) && is_string($_POST['category_id']) ? sanitize_key(wp_unslash($_POST['category_id'])) : '';
        $name = $op === 'add' && isset($_POST['name']) && is_string($_POST['name'])
            ? trim(sanitize_text_field(wp_unslash($_POST['name']))) : '';
        $type = $op === 'add' && isset($_POST['feature_type']) && is_string($_POST['feature_type'])
            ? sanitize_key(wp_unslash($_POST['feature_type'])) : '';
        $item_id = in_array($op, ['include', 'exclude'], true) && isset($_POST['item_id']) && is_string($_POST['item_id'])
            ? absint($_POST['item_id']) : 0;
        $result = hw_story_manager_mutate_index_categories($story_id, static function ($categories) use ($story_id, $op, $id, $name, $type, $item_id) {
            if ($op === 'add') {
                $name = function_exists('mb_substr') ? mb_substr($name, 0, 80) : substr($name, 0, 80);
                if ($name === '' || !in_array($type, ['character', 'location', 'note'], true)) {
                    return new WP_Error('invalid_category', 'Choose a name and feature type.');
                }
                foreach ($categories as $category) {
                    if (strcasecmp((string) ($category['name'] ?? ''), $name) === 0) {
                        return new WP_Error('duplicate_category', 'That Index category already exists.');
                    }
                }
                if (in_array(strtolower($name), ['all', 'chapters', 'characters', 'places', 'notes', 'threads', 'world', 'lore', 'outline', 'outline notes'], true)) {
                    return new WP_Error('duplicate_category', 'That name is already used in the Index.');
                }
                $categories[] = ['id' => wp_generate_uuid4(), 'name' => $name, 'feature_type' => $type, 'items' => []];
            } else {
                $index = null;
                foreach ($categories as $key => $category) {
                    if (($category['id'] ?? '') === $id) {
                        $index = $key;
                        break;
                    }
                }
                if ($index === null || !in_array($op, ['delete', 'include', 'exclude'], true)) {
                    return new WP_Error('invalid_category', 'Invalid Index category.');
                }
                if ($op === 'delete') {
                    array_splice($categories, $index, 1);
                } else {
                    $type = (string) ($categories[$index]['feature_type'] ?? '');
                    $kind = $type === 'note' ? 'note' : 'entity';
                    if (!$item_id || !in_array($type, ['character', 'location', 'note'], true)
                        || !hw_story_manager_endpoint_belongs($story_id, $kind, $item_id)) {
                        return new WP_Error('invalid_record', 'Invalid record.', ['status' => 403]);
                    }
                    if ($kind === 'entity') {
                        global $wpdb;
                        $table = hw_story_manager_table('hw_story_manager_entities');
                        $actual = $wpdb->get_var($wpdb->prepare("SELECT entity_type FROM %i WHERE id = %d AND story_id = %d", $table, $item_id, $story_id));
                        if ($actual !== $type) {
                            return new WP_Error('invalid_type', 'Record type does not match this category.');
                        }
                    }
                    $items = array_values(array_filter(array_map('absint', (array) ($categories[$index]['items'] ?? [])), static function ($item) use ($item_id) {
                        return $item && $item !== $item_id;
                    }));
                    if ($op === 'include') {
                        $items[] = $item_id;
                    }
                    $categories[$index]['items'] = $items;
                }
            }
            return $categories;
        });
        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            wp_send_json_error(['message' => $result->get_error_message()], is_array($data) ? ($data['status'] ?? 200) : 200);
        }
        wp_send_json_success(['categories' => $result]);
    }
}

add_action('wp_ajax_hw_story_manager_index_category', 'hw_story_manager_ajax_index_category');
