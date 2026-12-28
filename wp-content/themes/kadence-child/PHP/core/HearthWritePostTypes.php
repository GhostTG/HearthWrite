<?php
/**
 * Fallback registration for Pods-backed content types.
 *
 * `story` and `chapter` are normally registered by the Pods plugin. On hosts
 * where Pods is absent (or its pods are not configured), this registers the two
 * post types so discovery (Explore post-type resolution), singular templates,
 * and permalinks keep working. Guarded by post_type_exists() and registered at a
 * late priority so an active Pods always wins and this never conflicts.
 *
 * Without this, hw_explore_get_story_post_type() falls back to the first public
 * post type with published posts (e.g. `hw_guide`), which surfaces guidebook
 * articles in Explore and hides every story.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_register_fallback_story_post_types')) {
    /**
     * @return void
     */
    function hw_register_fallback_story_post_types() {
        $registered = false;

        if (!post_type_exists('story')) {
            register_post_type('story', [
                'labels' => [
                    'name'          => __('Stories', 'default'),
                    'singular_name' => __('Story', 'default'),
                    'menu_name'     => __('Stories', 'default'),
                    'all_items'     => __('All Stories', 'default'),
                    'add_new_item'  => __('Add New Story', 'default'),
                    'edit_item'     => __('Edit Story', 'default'),
                ],
                'public'              => true,
                'publicly_queryable'  => true,
                'show_ui'             => true,
                'show_in_menu'        => true,
                'show_in_rest'        => true,
                'show_in_nav_menus'   => false,
                'has_archive'         => false,
                'hierarchical'        => false,
                'menu_icon'           => 'dashicons-book-alt',
                'query_var'           => true,
                'rewrite'             => ['slug' => 'story', 'with_front' => false],
                'supports'            => ['title', 'editor', 'excerpt', 'thumbnail', 'author', 'custom-fields', 'comments'],
            ]);
            $registered = true;
        }

        if (!post_type_exists('chapter')) {
            register_post_type('chapter', [
                'labels' => [
                    'name'          => __('Chapters', 'default'),
                    'singular_name' => __('Chapter', 'default'),
                    'menu_name'     => __('Chapters', 'default'),
                    'all_items'     => __('All Chapters', 'default'),
                    'add_new_item'  => __('Add New Chapter', 'default'),
                    'edit_item'     => __('Edit Chapter', 'default'),
                ],
                'public'              => true,
                'publicly_queryable'  => true,
                'show_ui'             => true,
                'show_in_menu'        => true,
                'show_in_rest'        => true,
                'show_in_nav_menus'   => false,
                'has_archive'         => false,
                'hierarchical'        => false,
                'menu_icon'           => 'dashicons-media-text',
                'query_var'           => true,
                'rewrite'             => ['slug' => 'chapter', 'with_front' => false],
                'supports'            => ['title', 'editor', 'author', 'custom-fields'],
            ]);
            $registered = true;
        }

        // Flush once when the fallback first registers, so story/chapter
        // permalinks resolve without a manual rewrite flush.
        if ($registered) {
            $version = function_exists('hw_boot_flag_get')
                ? (int) hw_boot_flag_get('fallback_cpt_rewrite_version', 'hw_fallback_cpt_rewrite_version', 0)
                : (int) get_option('hw_fallback_cpt_rewrite_version', 0);
            if ($version < 1) {
                flush_rewrite_rules();
                update_option('hw_fallback_cpt_rewrite_version', 1, true);
                if (function_exists('hw_boot_flag_set')) {
                    hw_boot_flag_set('fallback_cpt_rewrite_version', 1);
                }
            }
        }
    }
}

add_action('init', 'hw_register_fallback_story_post_types', 30);
