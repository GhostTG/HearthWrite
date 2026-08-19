<?php
/**
 * Author Dashboard — Create Story (Story Forge) bootstrap.
 */
if (!defined('ABSPATH')) {
    exit;
}

$hw_dash_create_story_data = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardCreateStoryData.php';
if (is_readable($hw_dash_create_story_data)) {
    require_once $hw_dash_create_story_data;
}

$hw_dash_create_story_render = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteAuthorDashboardCreateStoryRender.php';
if (is_readable($hw_dash_create_story_render)) {
    require_once $hw_dash_create_story_render;
}

if (!function_exists('hw_author_dashboard_new_story_url')) {
    /**
     * Canonical URL for “New Story” / “Create Story” CTAs.
     */
    function hw_author_dashboard_new_story_url($user_id = 0) {
        $default = function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url()
            : add_query_arg(['hw_dashboard' => 'create-story'], home_url('/studio/'));

        return apply_filters('hw_author_dashboard_new_story_url', $default, absint($user_id) ?: get_current_user_id());
    }
}

add_filter('hw_author_dashboard_new_story_url', static function ($url) {
    if (function_exists('hw_author_dashboard_create_story_url')) {
        return hw_author_dashboard_create_story_url();
    }
    return $url;
}, 5, 2);

if (!function_exists('hw_author_dashboard_is_create_story_panel')) {
    function hw_author_dashboard_is_create_story_panel() {
        if (!hw_author_dashboard_is_studio_page()) {
            return false;
        }
        return hw_author_dashboard_get_active_panel() === 'create-story';
    }
}

if (!function_exists('hw_author_dashboard_create_story_enqueue_assets')) {
    function hw_author_dashboard_create_story_enqueue_assets() {
        if (!hw_author_dashboard_is_create_story_panel()) {
            return;
        }

        $css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteAuthorDashboardCreateStory.css';
        $js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteAuthorDashboardCreateStory.js';

        if (is_readable($css)) {
            wp_enqueue_style(
                'kchw-hw-author-dashboard-create-story',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteAuthorDashboardCreateStory.css',
                ['kchw-hw-author-dashboard'],
                (string) filemtime($css)
            );
        }

        if (is_readable($js)) {
            wp_enqueue_script(
                'kchw-hw-author-dashboard-create-story',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteAuthorDashboardCreateStory.js',
                [],
                (string) filemtime($js),
                true
            );

            wp_localize_script('kchw-hw-author-dashboard-create-story', 'hwCreateStory', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_create_story'),
                'actions' => [
                    'saveDraft' => 'hw_ad_create_story_save_draft',
                    'identityAutosave' => 'hw_cs_identity_autosave',
                    'identitySaveDraft' => 'hw_cs_identity_save_draft',
                    'identityNextStep' => 'hw_cs_identity_next_step',
                    'importUpload' => 'hw_import_upload_file',
                    'importParsePaste' => 'hw_import_parse_paste',
                    'importCommitDraft' => 'hw_import_commit_draft',
                    'importCheckDuplicate' => 'hw_import_check_duplicate',
                ],
                'urls' => [
                    'entry' => hw_author_dashboard_create_story_url(),
                    'fresh' => hw_author_dashboard_create_story_url(['hw_cs_flow' => 'fresh', 'hw_cs_step' => 'setup']),
                    'import' => hw_author_dashboard_create_story_url(['hw_cs_flow' => 'import', 'hw_cs_step' => 'setup']),
                    'stories' => hw_author_dashboard_panel_url('stories'),
                    'studio' => hw_author_dashboard_panel_url('overview'),
                ],
                'limits' => [
                    'titleMax' => 120,
                    'descriptionMax' => 300,
                    'coverMaxBytes' => 5 * 1024 * 1024,
                ],
                'i18n' => [
                    'saving' => __('Saving draft…', 'default'),
                    'saved' => __('Story draft saved.', 'default'),
                    'saveError' => __('Could not save your draft. Check the highlighted fields.', 'default'),
                    'coverTooLarge' => __('Cover must be 5MB or smaller.', 'default'),
                    'coverType' => __('Cover must be JPG, PNG, or WebP.', 'default'),
                    'ownershipRequired' => __('Confirm ownership before importing.', 'default'),
                    'importPlaceholder' => __('Hearthwrite will detect chapters and create an import draft for review.', 'default'),
                    'stepComingSoon' => __('This step is coming soon. You can still save a draft from Core Identity.', 'default'),
                ],
            ]);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_author_dashboard_create_story_enqueue_assets', 26);

add_action('wp_ajax_hw_ad_create_story_save_draft', 'hw_cs_ajax_save_draft');
add_action('wp_ajax_hw_cs_identity_autosave', 'hw_cs_ajax_identity_autosave');
add_action('wp_ajax_hw_cs_identity_save_draft', 'hw_cs_ajax_identity_save_draft');
add_action('wp_ajax_hw_cs_identity_next_step', 'hw_cs_ajax_identity_next_step');

add_action('wp_ajax_hw_import_upload_file', 'hw_import_ajax_upload_file');
add_action('wp_ajax_hw_import_parse_paste', 'hw_import_ajax_parse_paste');
add_action('wp_ajax_hw_import_commit_draft', 'hw_import_ajax_commit_draft');
add_action('wp_ajax_hw_import_check_duplicate', 'hw_import_ajax_check_duplicate');

if (!function_exists('hw_author_dashboard_render_create_story')) {
    function hw_author_dashboard_render_create_story($user_id) {
        $user_id = absint($user_id);
        if (!function_exists('hw_author_dashboard_render_create_story_panel')) {
            return hw_author_dashboard_render_coming_soon('create-story');
        }
        return hw_author_dashboard_render_create_story_panel($user_id);
    }
}
