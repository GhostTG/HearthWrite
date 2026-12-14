<?php
/**
 * Hide empty holding pages from navigation, menus, sitemap, and internal links.
 * The WordPress pages stay published. No database writes.
 *
 * @package HearthWrite
 */

if (!function_exists('hw_holding_page_slugs')) {
    /**
     * Published pages kept in WordPress with no public content yet.
     * Hidden from nav, menus, sitemap, and internal links. Not deleted.
     *
     * @return list<string>
     */
    function hw_holding_page_slugs() {
        return ['contests', 'for-authors'];
    }
}

if (!function_exists('hw_holding_page_ids')) {
    /**
     * @return list<int>
     */
    function hw_holding_page_ids() {
        $ids = [];
        foreach (hw_holding_page_slugs() as $slug) {
            $page = get_page_by_path($slug);
            if ($page instanceof WP_Post) {
                $ids[] = (int) $page->ID;
            }
        }
        return $ids;
    }
}

if (!function_exists('hw_url_is_holding_page')) {
    /**
     * @param mixed $url
     */
    function hw_url_is_holding_page($url): bool {
        if (!is_string($url) || $url === '') {
            return false;
        }
        $path = wp_parse_url($url, PHP_URL_PATH);
        if (!is_string($path)) {
            return false;
        }
        $path = strtolower(trim($path, '/'));
        foreach (hw_holding_page_slugs() as $slug) {
            if ($path === $slug || substr($path, -strlen($slug) - 1) === '/' . $slug) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_strip_holding_page_anchors')) {
    /**
     * Drop anchors that point at holding pages. The pages themselves stay.
     *
     * @param mixed $html
     * @return mixed
     */
    function hw_strip_holding_page_anchors($html) {
        if (!is_string($html) || $html === '') {
            return $html;
        }
        if (stripos($html, 'contests') === false && stripos($html, 'for-authors') === false) {
            return $html;
        }
        $stripped = preg_replace_callback(
            '#<a\b([^>]*)href=(["\'])([^"\']+)\2([^>]*)>.*?</a>#is',
            static function ($match) {
                return hw_url_is_holding_page($match[3]) ? '' : $match[0];
            },
            $html
        );
        return is_string($stripped) ? $stripped : $html;
    }
}

if (!function_exists('hw_holding_pages_sitemap_args')) {
    /**
     * @param array<string,mixed> $args
     * @param string              $post_type
     * @return array<string,mixed>
     */
    function hw_holding_pages_sitemap_args($args, $post_type) {
        if ($post_type !== 'page' || !is_array($args)) {
            return is_array($args) ? $args : [];
        }
        $ids = hw_holding_page_ids();
        if ($ids === []) {
            return $args;
        }
        $existing = isset($args['post__not_in']) && is_array($args['post__not_in']) ? $args['post__not_in'] : [];
        $args['post__not_in'] = array_values(array_merge($existing, $ids));
        return $args;
    }
}
add_filter('wp_sitemaps_posts_query_args', 'hw_holding_pages_sitemap_args', 10, 2);

if (!function_exists('hw_holding_pages_nav_objects')) {
    /**
     * @param mixed $items
     * @return mixed
     */
    function hw_holding_pages_nav_objects($items) {
        if (!is_array($items)) {
            return $items;
        }
        $kept = [];
        foreach ($items as $item) {
            $url = is_object($item) && isset($item->url) ? (string) $item->url : '';
            if (!hw_url_is_holding_page($url)) {
                $kept[] = $item;
            }
        }
        return $kept;
    }
}
add_filter('wp_nav_menu_objects', 'hw_holding_pages_nav_objects');

if (!function_exists('hw_holding_pages_list_excludes')) {
    /**
     * @param mixed $exclude
     * @return list<int>
     */
    function hw_holding_pages_list_excludes($exclude) {
        $existing = is_array($exclude) ? $exclude : [];
        return array_values(array_merge($existing, hw_holding_page_ids()));
    }
}
add_filter('wp_list_pages_excludes', 'hw_holding_pages_list_excludes');

add_filter('the_content', 'hw_strip_holding_page_anchors', 20);
add_filter('widget_text', 'hw_strip_holding_page_anchors');
add_filter('widget_custom_html_content', 'hw_strip_holding_page_anchors');

if (!function_exists('hw_holding_pages_render_block')) {
    /**
     * @param mixed $content
     * @param mixed $block
     * @return mixed
     */
    function hw_holding_pages_render_block($content, $block) {
        if (!is_string($content) || !is_array($block)) {
            return $content;
        }
        $name = isset($block['blockName']) ? (string) $block['blockName'] : '';
        if ($name !== 'core/navigation-link' && $name !== 'core/page-list-item' && $name !== 'core/navigation') {
            return $content;
        }
        return hw_strip_holding_page_anchors($content);
    }
}
add_filter('render_block', 'hw_holding_pages_render_block', 10, 2);
