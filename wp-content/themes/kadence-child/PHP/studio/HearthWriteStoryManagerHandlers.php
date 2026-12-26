<?php
/**
 * Split module from HearthWriteStoryManager.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_manager_shortcode_focus')) {
    /**
     * @return mixed
     * @param mixed $atts
     */
    function hw_story_manager_shortcode_focus($atts = []) {
        $atts = shortcode_atts(['shell' => 'focus'], (array) $atts, 'hearthwrite_story_focus');
        if (!is_user_logged_in() || !function_exists('hw_user_is_creator') || !hw_user_is_creator()) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
        $story_id = isset($_GET['story_id']) ? absint($_GET['story_id']) : 0;
        if ($story_id <= 0 || !function_exists('hw_ad_chapter_user_can_edit_story') || !hw_ad_chapter_user_can_edit_story($story_id)) {
            $stories = function_exists('hw_author_dashboard_panel_url')
                ? hw_author_dashboard_panel_url('stories')
                : home_url('/studio/?hw_dashboard=stories');
            ob_start();
            ?>
            <section class="hw-sm-focus-empty">
                <p class="hw-sm-kicker"><?php esc_html_e('Focus write', 'default'); ?></p>
                <h1><?php esc_html_e('Pick a story to write', 'default'); ?></h1>
                <p><?php esc_html_e('Open Focus from Manage Story, or choose a title in Studio.', 'default'); ?></p>
                <a class="hw-sm-btn" href="<?php echo esc_url($stories); ?>"><?php esc_html_e('My stories', 'default'); ?></a>
            </section>
            <?php
            return (string) ob_get_clean();
        }
        $shell = function_exists('hw_story_manager_normalize_shell')
            ? hw_story_manager_normalize_shell($atts['shell'])
            : 'focus';
        if ($shell === 'embedded') {
            $shell = 'focus';
        }
        return function_exists('hw_story_manager_render_root')
            ? hw_story_manager_render_root(get_current_user_id(), $story_id, $shell)
            : '';
    }
}
add_shortcode('hearthwrite_story_focus', 'hw_story_manager_shortcode_focus');


add_action('init', static function () {
    if (function_exists('hw_story_manager_install')) {
        hw_story_manager_install();
    }
}, 6);

if (!function_exists('hw_story_manager_ajax_world_category')) {
    /**
     * @return void
     */
    function hw_story_manager_ajax_world_category() {
        hw_story_manager_require_author();
        $story_id = hw_story_manager_story_id();
        $op = isset($_POST['op']) ? sanitize_key((string) wp_unslash($_POST['op'])) : '';
        $name = isset($_POST['name']) ? trim(sanitize_text_field(wp_unslash((string) $_POST['name']))) : '';
        $name = function_exists('mb_substr') ? mb_substr($name, 0, 80) : substr($name, 0, 80);
        if ($name === '' || !in_array($op, ['add', 'delete'], true)) {
            wp_send_json_error(['message' => 'Name that category first.']);
        }
        $state = hw_story_manager_world_shelf_state($story_id);
        $starters = array_fill_keys(hw_story_manager_world_categories(), true);
        if ($op === 'delete') {
            $state['hidden'][] = $name;
            $state['custom'] = array_values(array_filter($state['custom'], static function ($item) use ($name) {
                return $item !== $name;
            }));
            global $wpdb;
            $table = hw_story_manager_table('hw_story_manager_entities');
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, attrs FROM %i WHERE story_id = %d AND entity_type = %s",
                $table,
                $story_id,
                'world_entry'
            ), ARRAY_A);
            foreach ((array) $rows as $row) {
                $attrs = json_decode((string) ($row['attrs'] ?? ''), true);
                if (!is_array($attrs) || trim((string) ($attrs['category'] ?? '')) !== $name) {
                    continue;
                }
                $attrs['category'] = '';
                $wpdb->update($table, ['attrs' => wp_json_encode($attrs)], ['id' => (int) $row['id']]);
            }
        } else {
            $state['hidden'] = array_values(array_filter($state['hidden'], static function ($item) use ($name) {
                return $item !== $name;
            }));
            if (!isset($starters[$name]) && !in_array($name, $state['custom'], true)) {
                $state['custom'][] = $name;
            }
        }
        update_post_meta($story_id, 'hw_story_world_shelves', [
            'custom' => array_values(array_unique($state['custom'])),
            'hidden' => array_values(array_unique($state['hidden'])),
        ]);
        wp_send_json_success(['ok' => true]);
    }
}

if (!function_exists('hw_story_manager_ajax_guide_seen')) {
    /**
     * @return void
     */
    function hw_story_manager_ajax_guide_seen() {
        hw_story_manager_require_author();
        $user_id = get_current_user_id();
        if ($user_id > 0) {
            update_user_meta($user_id, 'hw_sm_guide_seen', 1);
        }
        wp_send_json_success(['guide_seen' => true]);
    }
}

add_action('wp_ajax_hw_story_manager_bootstrap', 'hw_story_manager_ajax_bootstrap');
add_action('wp_ajax_hw_story_manager_brief_save', 'hw_story_manager_ajax_brief_save');
add_action('wp_ajax_hw_story_manager_entity_list', 'hw_story_manager_ajax_entity_list');
add_action('wp_ajax_hw_story_manager_entity_get', 'hw_story_manager_ajax_entity_get');
add_action('wp_ajax_hw_story_manager_entity_save', 'hw_story_manager_ajax_entity_save');
add_action('wp_ajax_hw_story_manager_entity_delete', 'hw_story_manager_ajax_entity_delete');
add_action('wp_ajax_hw_story_manager_note_list', 'hw_story_manager_ajax_note_list');
add_action('wp_ajax_hw_story_manager_note_get', 'hw_story_manager_ajax_note_get');
add_action('wp_ajax_hw_story_manager_note_save', 'hw_story_manager_ajax_note_save');
add_action('wp_ajax_hw_story_manager_note_delete', 'hw_story_manager_ajax_note_delete');
add_action('wp_ajax_hw_story_manager_link_set', 'hw_story_manager_ajax_link_set');
add_action('wp_ajax_hw_story_manager_link_unset', 'hw_story_manager_ajax_link_unset');
add_action('wp_ajax_hw_story_manager_search', 'hw_story_manager_ajax_search');
add_action('wp_ajax_hw_story_manager_preview', 'hw_story_manager_ajax_preview');
add_action('wp_ajax_hw_story_manager_details_save', 'hw_story_manager_ajax_details_save');
add_action('wp_ajax_hw_story_manager_media_upload', 'hw_story_manager_ajax_media_upload');
add_action('wp_ajax_hw_story_manager_world_category', 'hw_story_manager_ajax_world_category');
add_action('wp_ajax_hw_story_manager_guide_seen', 'hw_story_manager_ajax_guide_seen');

