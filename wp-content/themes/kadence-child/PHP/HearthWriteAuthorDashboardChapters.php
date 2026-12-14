<?php
/**
 * Author Dashboard — Chapter studio (list / save / reorder / schedule).
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/HearthWriteAuthorDashboardChaptersData.php';
require_once __DIR__ . '/HearthWriteAuthorDashboardChaptersRender.php';

if (!function_exists('hw_ad_chapters_enqueue')) {
    function hw_ad_chapters_enqueue() {
        if (!function_exists('hw_author_dashboard_is_studio_page') || !hw_author_dashboard_is_studio_page()) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only panel routing query param.
        $panel = isset($_GET['hw_dashboard']) ? sanitize_key((string) wp_unslash($_GET['hw_dashboard'])) : '';
        if ($panel !== 'chapters') {
            return;
        }
        $js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteAuthorDashboardChapters.js';
        if (!is_readable($js)) {
            return;
        }
        wp_enqueue_script(
            'hw-ad-chapters',
            trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteAuthorDashboardChapters.js',
            [],
            (string) filemtime($js),
            true
        );
        wp_localize_script('hw-ad-chapters', 'hwAdChapters', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_ad_chapters'),
            'actions' => [
                'list' => 'hw_ad_chapter_list',
                'get' => 'hw_ad_chapter_get',
                'save' => 'hw_ad_chapter_save',
                'reorder' => 'hw_ad_chapter_reorder',
                'delete' => 'hw_ad_chapter_delete',
                'importParse' => 'hw_ad_chapter_import_parse',
                'importFetchChunk' => 'hw_ad_chapter_import_fetch_chunk',
                'importCommit' => 'hw_ad_chapter_import_commit',
                'reverifyStart' => 'hw_story_reverify_start',
                'reverifyCheck' => 'hw_story_reverify_check',
                'structureList' => 'hw_ad_structure_list',
                'volumeSave' => 'hw_ad_volume_save',
                'volumeDelete' => 'hw_ad_volume_delete',
                'arcSave' => 'hw_ad_arc_save',
                'arcDelete' => 'hw_ad_arc_delete',
                'assignStructure' => 'hw_ad_chapter_assign_structure',
            ],
            'i18n' => [
                'saved' => __('Chapter saved.', 'default'),
                'error' => __('Could not save chapter.', 'default'),
                'currentNew' => __('Current: New chapter', 'default'),
                'currentPrefix' => __('Current:', 'default'),
                'words' => __('words', 'default'),
                'live' => __('Live', 'default'),
                'scheduled' => __('Scheduled', 'default'),
                'draft' => __('Draft', 'default'),
                'created' => __('Created %s', 'default'),
                'importOk' => __('Chapters imported as drafts.', 'default'),
                'importNone' => __('No chapters detected.', 'default'),
                'uncollected' => __('Uncollected', 'default'),
                'noArc' => __('No arc', 'default'),
            ],
        ]);

        $trust_js = trailingslashit(get_stylesheet_directory()) . 'JS/HearthWriteStoryTrust.js';
        $trust_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteStoryTrust.css';
        if (is_readable($trust_css)) {
            wp_enqueue_style(
                'hw-story-trust',
                trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteStoryTrust.css',
                [],
                (string) filemtime($trust_css)
            );
        }
        if (is_readable($trust_js)) {
            wp_enqueue_script(
                'hw-story-trust',
                trailingslashit(get_stylesheet_directory_uri()) . 'JS/HearthWriteStoryTrust.js',
                ['hw-ad-chapters'],
                (string) filemtime($trust_js),
                true
            );
            wp_localize_script('hw-story-trust', 'hwStoryTrust', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('hw_ad_chapters'),
            ]);
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_ad_chapters_enqueue', 30);

add_filter('hw_author_dashboard_new_chapter_url', static function ($url) {
    return function_exists('hw_author_dashboard_panel_url')
        ? hw_author_dashboard_panel_url('chapters')
        : home_url('/studio/?hw_dashboard=chapters');
}, 10, 1);

add_action('wp_ajax_hw_ad_chapter_list', 'hw_ad_ajax_chapter_list');
add_action('wp_ajax_hw_ad_chapter_get', 'hw_ad_ajax_chapter_get');
add_action('wp_ajax_hw_ad_chapter_save', 'hw_ad_ajax_chapter_save');
add_action('wp_ajax_hw_ad_chapter_reorder', 'hw_ad_ajax_chapter_reorder');
add_action('wp_ajax_hw_ad_chapter_delete', 'hw_ad_ajax_chapter_delete');
add_action('wp_ajax_hw_ad_chapter_duplicate', 'hw_ad_ajax_chapter_duplicate');
add_action('wp_ajax_hw_ad_chapter_import_parse', 'hw_ad_ajax_chapter_import_parse');
add_action('wp_ajax_hw_ad_chapter_import_fetch_chunk', 'hw_ad_ajax_chapter_import_fetch_chunk');
add_action('wp_ajax_hw_ad_chapter_import_commit', 'hw_ad_ajax_chapter_import_commit');
add_action('wp_ajax_hw_ad_structure_list', 'hw_ad_ajax_structure_list');
add_action('wp_ajax_hw_ad_volume_save', 'hw_ad_ajax_volume_save');
add_action('wp_ajax_hw_ad_volume_delete', 'hw_ad_ajax_volume_delete');
add_action('wp_ajax_hw_ad_arc_save', 'hw_ad_ajax_arc_save');
add_action('wp_ajax_hw_ad_arc_delete', 'hw_ad_ajax_arc_delete');
add_action('wp_ajax_hw_ad_chapter_assign_structure', 'hw_ad_ajax_chapter_assign_structure');
add_action('wp_ajax_hw_ad_chapter_release', 'hw_ad_ajax_chapter_release');
