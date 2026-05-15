<?php
if (!function_exists('newscom_theme_enqueue_styles')) {
    add_action('wp_enqueue_scripts', 'newscom_theme_enqueue_styles', 10);

    function newscom_theme_enqueue_styles()
    {
        $newscom_version = wp_get_theme()->get('Version');
        $min = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG ? '' : '.min';
        $parent_style = 'reviewnews-style';
        wp_enqueue_style($parent_style, get_template_directory_uri() . '/style' . $min . '.css', array(), $newscom_version);

        wp_enqueue_style(
            'newscom',
            get_stylesheet_directory_uri() . '/style.css',
            array($parent_style),
            $newscom_version
        );

        // Enqueue RTL Styles if the site is in RTL mode
        if (is_rtl()) {
            wp_enqueue_style(
                'reviewnews-rtl',
                get_template_directory_uri() . '/rtl.css',
                array($parent_style),
                $newscom_version
            );
        }
    }
}


function newscom_filter_default_theme_options($defaults)
{
    $defaults['global_site_mode_setting']    = 'aft-dark-mode';
    $defaults['dark_background_color']     = '#000000';
    $defaults['show_popular_tags_section']  = 1;
    $defaults['select_popular_tags_mode']  = 'category';
    $defaults['disable_wp_emoji'] = 0;
    $defaults['site_title_font_size'] = 38;
    $defaults['site_title_uppercase']  = 0;
    $defaults['show_primary_menu_desc']  = 0;
    $defaults['select_header_image_mode']  = 'above';
    $defaults['disable_header_image_tint_overlay']  = 1;
    $defaults['flash_news_title'] = __('Exclusive News', 'newscom');
    $defaults['aft_custom_title']           = __('Subscribe', 'newscom');
    $defaults['select_main_banner_layout_section'] = 'layout-9';
    $defaults['select_main_banner_order'] = 'order-1';
    $defaults['select_update_post_filterby'] = 'cat';
    $defaults['secondary_color'] = '#00FFBB';
    $defaults['global_show_min_read'] = 'yes';
    $defaults['frontpage_content_type']  = 'frontpage-widgets-and-content';
    $defaults['featured_news_section_title'] = __('Featured News', 'newscom');
    $defaults['show_featured_post_list_section']  = 1;
    $defaults['featured_post_list_section_title_1']           = __('General News', 'newscom');
    $defaults['featured_post_list_section_title_2']           = __('Global News', 'newscom');
    $defaults['featured_post_list_section_title_3']           = __('More News', 'newscom');
    $defaults['link_color']     = '#E11D48 ';
    $defaults['link_color_dark']     = '#00FFBB ';
    $defaults['link_hover_color']     = '#E11D48 ';
    $defaults['link_hover_color_dark']     = '#00FFBB ';
    return $defaults;
}
add_filter('reviewnews_filter_default_theme_options', 'newscom_filter_default_theme_options', 1);
