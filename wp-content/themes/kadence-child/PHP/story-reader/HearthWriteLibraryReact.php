<?php
/**
 * React Library island — continue + status shelves + history + custom lists.
 *
 * On by default. Disable with define('HW_LIBRARY_REACT', false).
 * QA: ?hw_ui=php|react (manage_options, or any logged-in user when WP_DEBUG).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_library_react_enabled')) {
    function hw_library_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_LIBRARY_REACT', 'hw_library_react_enabled');
        }
        if (defined('HW_LIBRARY_REACT')) {
            return (bool) HW_LIBRARY_REACT;
        }
        return (bool) apply_filters('hw_library_react_enabled', true);
    }
}

if (!function_exists('hw_library_react_shell_active')) {
    function hw_library_react_shell_active() {
        if (!hw_library_react_enabled()) {
            return false;
        }
        if (function_exists('hw_library_is_page') && hw_library_is_page()) {
            return true;
        }
        return is_page('library');
    }
}

if (!function_exists('hw_library_react_card_dto')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_library_react_card_dto($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0 || !function_exists('hw_home_get_story_card_data')) {
            return null;
        }
        $data = hw_home_get_story_card_data($story_id);
        if (function_exists('hw_explore_card_dto_from_data')) {
            return hw_explore_card_dto_from_data(is_array($data) ? $data : null, $story_id);
        }
        return is_array($data) ? $data : null;
    }
}

if (!function_exists('hw_library_react_cards_from_ids')) {
    /**
     * @param list<int> $ids
     * @return list<array<string,mixed>>
     */
    function hw_library_react_cards_from_ids(array $ids, $limit = 80) {
        $limit = max(1, min(120, (int) $limit));
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        $ids = array_slice($ids, 0, $limit);
        if ($ids && function_exists('update_postmeta_cache')) {
            update_postmeta_cache($ids);
            update_object_term_cache($ids, 'story');
        }
        $out = [];
        foreach ($ids as $sid) {
            $dto = hw_library_react_card_dto($sid);
            if (is_array($dto) && !empty($dto['id'])) {
                $out[] = $dto;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_library_build_public_payload')) {
    /**
     * Cookie-aware library payload. No card_html.
     *
     * @return array<string,mixed>
     */
    function hw_library_build_public_payload() {
        $reader = function_exists('hw_current_user_or_guest_key')
            ? sanitize_text_field((string) hw_current_user_or_guest_key())
            : '';

        $continue = [];
        if ($reader !== '' && function_exists('hw_library_continue_items') && function_exists('hw_home_build_continue_card')) {
            foreach (hw_library_continue_items($reader, 12) as $raw) {
                $sid = (int) ($raw['story_id'] ?? 0);
                if ($sid <= 0) {
                    continue;
                }
                $card = hw_home_build_continue_card($sid, (string) ($raw['last_at'] ?? ''));
                if (is_array($card) && !empty($card['id'])) {
                    $continue[] = $card;
                }
            }
        }

        $shelf_defs = [
            'currently_reading' => __('Reading', 'default'),
            'want_to_read' => __('Want to read', 'default'),
            'completed' => __('Finished', 'default'),
            'on_hold' => __('On hold', 'default'),
            'dropped' => __('Dropped', 'default'),
        ];
        $shelf_ids = [];
        if ($reader !== '' && function_exists('hw_library_shelf_groups')) {
            foreach (hw_library_shelf_groups($reader) as $key => $books) {
                $key = sanitize_key((string) $key);
                if (!isset($shelf_defs[$key]) || !is_array($books)) {
                    continue;
                }
                $shelf_ids[$key] = [];
                foreach ($books as $book) {
                    $sid = (int) ($book['story_id'] ?? 0);
                    if ($sid > 0) {
                        $shelf_ids[$key][] = $sid;
                    }
                }
            }
        }

        $shelves = [];
        foreach ($shelf_defs as $key => $title) {
            $shelves[] = [
                'id' => $key,
                'title' => $title,
                'stories' => hw_library_react_cards_from_ids($shelf_ids[$key] ?? [], 80),
            ];
        }

        $history_ids = [];
        if ($reader !== '' && function_exists('hw_library_history_items')) {
            foreach (hw_library_history_items($reader, 80) as $row) {
                $sid = (int) ($row['story_id'] ?? 0);
                if ($sid > 0) {
                    $history_ids[] = $sid;
                }
            }
        }

        $lists = [];
        if (function_exists('hw_get_user_custom_lists')) {
            foreach (hw_get_user_custom_lists() as $list) {
                if (!is_array($list)) {
                    continue;
                }
                $story_ids = array_map('absint', (array) ($list['stories'] ?? []));
                $raw_id = (int) ($list['raw_id'] ?? (function_exists('hw_parse_custom_list_id') ? hw_parse_custom_list_id($list['id'] ?? '') : 0));
                $lists[] = [
                    'id' => (string) ($list['id'] ?? ''),
                    'raw_id' => $raw_id,
                    'title' => (string) ($list['label'] ?? ''),
                    'description' => (string) ($list['description'] ?? ''),
                    'is_public' => !empty($list['is_public']),
                    'share_url' => (string) ($list['share_url'] ?? (function_exists('hw_custom_list_share_url') ? hw_custom_list_share_url($raw_id) : '')),
                    'notes' => (object) (is_array($list['notes'] ?? null) ? $list['notes'] : []),
                    'stories' => hw_library_react_cards_from_ids($story_ids, 40),
                ];
            }
        }

        $nav_urls = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];
        $explore_url = !empty($nav_urls['explore']) ? (string) $nav_urls['explore'] : home_url('/explore/');

        return [
            'continue_items' => $continue,
            'shelves' => $shelves,
            'history' => hw_library_react_cards_from_ids($history_ids, 80),
            'lists' => $lists,
            'explore_url' => $explore_url,
            'flags' => [
                'react_enabled' => hw_library_react_enabled(),
                'generated_at' => gmdate('c'),
                'logged_in' => is_user_logged_in(),
            ],
        ];
    }
}

if (!function_exists('hw_library_prepare_react_island_assets')) {
    function hw_library_prepare_react_island_assets() {
        wp_dequeue_style('hw-library');
        wp_dequeue_script('hw-library');

        if (function_exists('hw_library_react_shell_active') && hw_library_react_shell_active()) {
            $shell_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteLibraryReactShell.css';
            if (is_readable($shell_css)) {
                wp_enqueue_style(
                    'kchw-hw-library-react-shell',
                    trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteLibraryReactShell.css',
                    [],
                    (string) filemtime($shell_css)
                );
            }
        }

        wp_register_script('hw-library-boot', false, [], null, true);
        wp_enqueue_script('hw-library-boot');

        $nav_urls = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];
        $boot = [
            'restLibrary' => rest_url('hw/v1/library'),
            'restUrl' => rest_url(),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'restNonce' => wp_create_nonce('wp_rest'),
            'assetBase' => function_exists('hw_frontend_app_uri') ? hw_frontend_app_uri() : '',
            'exploreUrl' => !empty($nav_urls['explore']) ? (string) $nav_urls['explore'] : home_url('/explore/'),
            'homeUrl' => home_url('/'),
        ];
        wp_add_inline_script('hw-library-boot', 'window.HearthwriteLibrary=' . wp_json_encode($boot) . ';', 'before');

        return function_exists('hw_frontend_enqueue_island') && hw_frontend_enqueue_island('library');
    }
}

if (!function_exists('hw_library_render_react_island_markup')) {
    function hw_library_render_react_island_markup() {
        $enqueued = wp_script_is('hw-island-library', 'enqueued');
        $html = '<div id="hw-library-root" class="hw-library-react-root" data-hw-library="react"></div>';
        if (!$enqueued && current_user_can('manage_options')) {
            $html .= '<p class="hw-library-app__status">Hearthwrite Library React island assets missing. Run <code>npm run build</code> in <code>frontend/</code>.</p>';
        }
        return $html;
    }
}

if (!function_exists('hw_library_render_react_island')) {
    function hw_library_render_react_island() {
        hw_library_prepare_react_island_assets();
        return hw_library_render_react_island_markup();
    }
}

add_filter('body_class', static function ($classes) {
    if (!function_exists('hw_library_react_shell_active') || !hw_library_react_shell_active()) {
        return $classes;
    }
    $classes[] = 'hw-library-react';
    $classes[] = 'hw-library-react-shell';
    $classes[] = 'hw-hide-entry-title';
    $classes[] = 'content-style-unboxed';
    $classes = array_values(array_diff($classes, ['content-style-boxed']));
    return $classes;
}, 100);

add_filter('template_include', static function ($template) {
    if (!function_exists('hw_library_react_shell_active') || !hw_library_react_shell_active()) {
        return $template;
    }
    $custom = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/library-react-shell.php';
    return is_readable($custom) ? $custom : $template;
}, 99);

add_action('wp_enqueue_scripts', static function () {
    if (!function_exists('hw_library_react_shell_active') || !hw_library_react_shell_active()) {
        return;
    }
    hw_library_prepare_react_island_assets();
}, 40);

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/library', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function () {
            if (!function_exists('hw_library_build_public_payload')) {
                return new WP_Error('hw_library_missing', __('Library payload unavailable', 'default'), ['status' => 500]);
            }
            return rest_ensure_response(hw_library_build_public_payload());
        },
        'permission_callback' => '__return_true',
    ]);
});
