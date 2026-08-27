<?php
/**
 * Hearthwrite global navigation + profile dropdown (sitewide).
 * Premium fantasy-literary chrome — replaces Kadence masthead visually, not structurally.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   CREATOR / ROLE HELPERS
============================================================ */

if (!function_exists('hw_user_is_creator')) {
    /**
     * Temporary creator gate — replace with Pods/role logic in V2.
     */
    function hw_user_is_creator($user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return false;
        }
        return user_can($user_id, 'edit_posts') || user_can($user_id, 'publish_posts');
    }
}

if (!function_exists('hw_get_page_url_by_path')) {
    /**
     * Resolve a WordPress page permalink by path (supports nested paths).
     *
     * @param string $path     Page path, e.g. "collections" or "settings/appearance".
     * @param string $fallback Fallback path passed to home_url() when no page is found.
     */
    function hw_get_page_url_by_path($path, $fallback = '/') {
        $path = trim((string) $path, '/');
        if ($path === '') {
            return home_url('/');
        }

        $legacy_paths = [];
        if ($path === 'collections') {
            $legacy_paths = apply_filters('hw_get_page_url_legacy_paths', ['forums'], $path);
        }

        $candidates = array_merge([$path], array_map('strval', (array) $legacy_paths));
        foreach ($candidates as $candidate) {
            $candidate = trim($candidate, '/');
            if ($candidate === '') {
                continue;
            }
            $page = get_page_by_path($candidate, OBJECT, 'page');
            if ($page instanceof WP_Post && $page->post_status === 'publish') {
                return get_permalink($page);
            }
        }

        $fallback_path = '/' . trim((string) $fallback, '/') . '/';
        return home_url($fallback_path);
    }
}

if (!function_exists('hw_global_nav_urls')) {
    /**
     * @return array<string, string> slug => absolute URL
     */
    function hw_global_nav_urls() {
        $page_map = [
            'explore' => ['path' => 'explore', 'fallback' => '/explore/'],
            'collections' => ['path' => 'collections', 'fallback' => '/collections/'],
            'rankings' => ['path' => 'rankings', 'fallback' => '/rankings/'],
            'contests' => ['path' => 'writing-arena', 'fallback' => '/writing-arena/'],
            'guidebook' => ['path' => 'guidebook', 'fallback' => '/guidebook/'],
            'creators' => ['path' => 'creators', 'fallback' => '/creators/'],
            'premium' => ['path' => 'premium', 'fallback' => '/premium/'],
            'studio' => ['path' => 'studio', 'fallback' => '/studio/'],
            'creator_onboarding' => ['path' => 'creator-onboarding', 'fallback' => '/creator-onboarding/'],
            'login' => ['path' => 'login', 'fallback' => '/login/'],
            'register' => ['path' => 'register', 'fallback' => '/register/'],
            'profile' => ['path' => 'profile', 'fallback' => '/profile/'],
            'library' => ['path' => 'library', 'fallback' => '/library/'],
            'notifications' => ['path' => 'notifications', 'fallback' => '/notifications/'],
            'communities' => ['path' => 'communities', 'fallback' => '/communities/'],
            'suggestions' => ['path' => 'suggestions', 'fallback' => '/suggestions/'],
            'settings' => ['path' => 'settings', 'fallback' => '/settings/'],
            'appearance' => ['path' => 'settings/appearance', 'fallback' => '/settings/appearance/'],
            'search' => ['path' => 'search', 'fallback' => '/search/'],
        ];

        $urls = ['home' => home_url('/')];
        foreach ($page_map as $slug => $cfg) {
            $urls[$slug] = hw_get_page_url_by_path($cfg['path'], $cfg['fallback']);
        }

        return apply_filters('hw_global_nav_urls', $urls);
    }
}

if (!function_exists('hw_global_nav_write_url')) {
    function hw_global_nav_write_url() {
        $urls = hw_global_nav_urls();
        $create_story_url = function_exists('hw_author_dashboard_create_story_url')
            ? hw_author_dashboard_create_story_url()
            : add_query_arg(['hw_dashboard' => 'create-story'], $urls['studio']);
        if (!is_user_logged_in()) {
            return wp_login_url($create_story_url);
        }
        if (hw_user_is_creator()) {
            return $create_story_url;
        }
        return $urls['creator_onboarding'];
    }
}

if (!function_exists('hw_global_nav_notification_count')) {
    /**
     * Unread notifications — filterable placeholder for V2 inbox.
     */
    function hw_global_nav_notification_count($user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return 0;
        }
        return max(0, (int) apply_filters('hw_global_nav_notification_count', 0, $user_id));
    }
}

if (!function_exists('hw_global_nav_user_role_label')) {
    function hw_global_nav_user_role_label($user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return __('Guest', 'default');
        }
        if (!hw_user_is_creator($user_id)) {
            return __('Reader', 'default');
        }
        $published = count_user_posts($user_id, 'story', true);
        if ($published > 0 && $published < 3) {
            return __('Rising Storyteller', 'default');
        }
        return __('Creator', 'default');
    }
}

if (!function_exists('hw_global_nav_is_active')) {
    /**
     * @param string $path      URL path prefix for matching, e.g. "/collections/".
     * @param string $page_slug Optional page slug for is_page() checks.
     */
    function hw_global_nav_is_active($path, $page_slug = '') {
        $page_slug = sanitize_title((string) $page_slug);

        if ($page_slug !== '' && function_exists('is_page') && is_page($page_slug)) {
            return true;
        }

        if ($page_slug === 'collections') {
            if (function_exists('hw_collections_is_bleed_page') && hw_collections_is_bleed_page()) {
                return true;
            }
            if (function_exists('hw_collection_archive_is_request') && hw_collection_archive_is_request()) {
                return true;
            }
        }

        $path = '/' . trim((string) $path, '/') . '/';
        if ($path === '//' || $path === '/') {
            return is_front_page() || is_home();
        }

        $request = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
        $current = wp_parse_url($request, PHP_URL_PATH);
        if (!is_string($current) || $current === '') {
            return false;
        }

        $home_path = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
        $home_path = trim($home_path, '/');
        $current_trim = trim($current, '/');
        if ($home_path !== '' && strpos($current_trim, $home_path . '/') === 0) {
            $current_trim = substr($current_trim, strlen($home_path) + 1);
        } elseif ($home_path !== '' && $current_trim === $home_path) {
            $current_trim = '';
        }
        $current = strtolower(untrailingslashit($current_trim)) . '/';

        $needle = strtolower(untrailingslashit($path)) . '/';
        if ($current === $needle) {
            return true;
        }
        return strpos($current, $needle) === 0;
    }
}

if (!function_exists('hw_global_nav_should_render')) {
    function hw_global_nav_should_render() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return false;
        }
        $pagenow = $GLOBALS['pagenow'] ?? '';
        if ($pagenow === 'wp-login.php') {
            return false;
        }
        return (bool) apply_filters('hw_global_nav_should_render', true);
    }
}

if (!function_exists('hw_global_nav_icon')) {
    function hw_global_nav_icon($name, $class = '') {
        if (function_exists('hw_icon')) {
            return hw_icon($name, $class);
        }
        return '';
    }
}

if (!function_exists('hw_global_nav_any_active')) {
    /**
     * @param list<array{path?:string,slug?:string}> $items
     */
    function hw_global_nav_any_active(array $items) {
        foreach ($items as $item) {
            $path = isset($item['path']) ? (string) $item['path'] : '';
            $slug = isset($item['slug']) ? (string) $item['slug'] : '';
            if (hw_global_nav_is_active($path, $slug)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_global_nav_render_flyout_link')) {
    /**
     * @param array{label:string,path:string,slug:string,url?:string} $item
     */
    function hw_global_nav_render_flyout_link(array $item, $link_class = 'hw-global-nav__flyout-link') {
        $active = hw_global_nav_is_active($item['path'], $item['slug']);
        $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
        ?>
        <a
            class="<?php echo esc_attr($link_class . ($active ? ' is-active' : '')); ?>"
            href="<?php echo esc_url($item_url); ?>"
            <?php echo $active ? 'aria-current="page"' : ''; ?>
            role="menuitem"
        ><?php echo esc_html($item['label']); ?></a>
        <?php
    }
}

if (!function_exists('hw_global_nav_render_search_shell')) {
    /**
     * Unified navbar search pill (icon + input + clear).
     *
     * @param array<string, mixed> $args {
     *     @type string $variant     desktop|mobile
     *     @type string $search_url  Form action URL.
     *     @type string $input_id    Input element id.
     *     @type string $preview_id  Preview panel id.
     * }
     */
    function hw_global_nav_render_search_shell(array $args) {
        $variant    = isset($args['variant']) ? (string) $args['variant'] : 'desktop';
        $search_url = isset($args['search_url']) ? (string) $args['search_url'] : home_url('/search/');
        $input_id   = isset($args['input_id']) ? (string) $args['input_id'] : 'hw-global-nav-search-input';
        $preview_id = isset($args['preview_id']) ? (string) $args['preview_id'] : 'hw-global-nav-search-preview';
        $is_mobile  = ($variant === 'mobile');

        $form_class = 'hw-nav-search hw-nav-search--' . sanitize_html_class($variant);
        if ($is_mobile) {
            $form_class .= ' is-open';
        }

        $form_attrs = $is_mobile
            ? 'data-hw-nav-search-form-mobile'
            : 'data-hw-nav-search-form data-hw-nav-search-inline data-hw-nav-search-wrap';

        ob_start();
        ?>
        <form
            class="<?php echo esc_attr($form_class); ?>"
            <?php echo $form_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            role="search"
            action="<?php echo esc_url($search_url); ?>"
            method="get"
        >
            <div class="hw-nav-search__shell">
                <button
                    type="button"
                    class="hw-nav-search__button"
                    data-hw-nav-search-toggle
                    aria-expanded="<?php echo $is_mobile ? 'true' : 'false'; ?>"
                    aria-label="<?php esc_attr_e('Search stories and authors', 'default'); ?>"
                >
                    <?php echo hw_global_nav_icon('search', 'hw-global-nav__icon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </button>
                <label class="screen-reader-text" for="<?php echo esc_attr($input_id); ?>">
                    <?php esc_html_e('Search stories and authors', 'default'); ?>
                </label>
                <input
                    id="<?php echo esc_attr($input_id); ?>"
                    type="search"
                    name="q"
                    class="hw-nav-search__input"
                    data-hw-nav-search-input
                    placeholder="<?php esc_attr_e('Search stories, authors…', 'default'); ?>"
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                    aria-autocomplete="list"
                    aria-controls="<?php echo esc_attr($preview_id); ?>"
                    aria-expanded="false"
                />
                <button
                    type="button"
                    class="hw-nav-search__clear"
                    data-hw-nav-search-close
                    aria-label="<?php esc_attr_e('Close search', 'default'); ?>"
                >
                    <?php echo hw_global_nav_icon('close', 'hw-global-nav__icon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </button>
            </div>
            <div
                id="<?php echo esc_attr($preview_id); ?>"
                class="hw-nav-search__preview hw-global-nav__search-preview"
                data-hw-nav-search-preview
                role="listbox"
                aria-label="<?php esc_attr_e('Search suggestions', 'default'); ?>"
                hidden
            ></div>
        </form>
        <?php
        return ob_get_clean();
    }
}

/* ============================================================
   ASSETS
============================================================ */

function hw_global_nav_enqueue_assets() {
    if (!hw_global_nav_should_render()) {
        return;
    }

    if (!function_exists('hw_icon')) {
        $icons = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteIconsPack.php';
        if (is_readable($icons)) {
            require_once $icons;
        }
    }

    $tokens_uri = function_exists('kchw_hw_child_asset_uri')
        ? kchw_hw_child_asset_uri('CSS/HearthWriteDesignTokens.css')
        : get_stylesheet_directory_uri() . '/CSS/HearthWriteDesignTokens.css';
    $tokens_ver = function_exists('kchw_hw_child_asset_ver')
        ? kchw_hw_child_asset_ver('CSS/HearthWriteDesignTokens.css')
        : '1.0.0';
    $css_uri = function_exists('kchw_hw_child_asset_uri')
        ? kchw_hw_child_asset_uri('CSS/HearthWriteGlobalNav.css')
        : get_stylesheet_directory_uri() . '/CSS/HearthWriteGlobalNav.css';
    $css_ver = function_exists('kchw_hw_child_asset_ver')
        ? kchw_hw_child_asset_ver('CSS/HearthWriteGlobalNav.css')
        : '1.0.0';
    $js_uri = function_exists('kchw_hw_child_asset_uri')
        ? kchw_hw_child_asset_uri('JS/HearthWriteGlobalNav.js')
        : get_stylesheet_directory_uri() . '/JS/HearthWriteGlobalNav.js';
    $js_ver = function_exists('kchw_hw_child_asset_ver')
        ? kchw_hw_child_asset_ver('JS/HearthWriteGlobalNav.js')
        : '1.0.0';

    wp_enqueue_style('kchw-hw-design-tokens', $tokens_uri, [], $tokens_ver);
    wp_enqueue_style(
        'kchw-hw-fonts',
        'https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500&family=Source+Serif+4:ital,opsz,wght@0,8..60,400;0,8..60,600;1,8..60,400&display=swap',
        [],
        null
    );
    wp_enqueue_style('kchw-hw-global-nav', $css_uri, ['kchw-hw-design-tokens', 'kchw-hw-fonts'], $css_ver);
    wp_enqueue_script('kchw-hw-global-nav', $js_uri, [], $js_ver, true);

    $urls = hw_global_nav_urls();
    wp_localize_script('kchw-hw-global-nav', 'HearthwriteGlobalNav', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('hw_story_nonce'),
        'searchUrl' => $urls['search'],
        'exploreUrl' => $urls['explore'],
        'minQueryLength' => 2,
        'debounceMs' => 260,
        'maxPreview' => 7,
        'i18n' => [
            'searchPlaceholder' => __('Search stories, authors…', 'default'),
            'searching' => __('Searching…', 'default'),
            'noResults' => __('No stories found.', 'default'),
            'viewAll' => __('View all results for “%s”', 'default'),
            'menuOpen' => __('Open menu', 'default'),
            'menuClose' => __('Close menu', 'default'),
            'searchOpen' => __('Open search', 'default'),
            'searchClose' => __('Close search', 'default'),
            'accountOpen' => __('Open account menu', 'default'),
        ],
    ]);
}
add_action('wp_enqueue_scripts', 'hw_global_nav_enqueue_assets', 99);

/* ============================================================
   NAV SEARCH PREVIEW (AJAX)
============================================================ */

function hw_nav_search_full_url($query) {
    $query = rawurlencode(sanitize_text_field((string) $query));
    $base = hw_global_nav_urls()['search'] ?? home_url('/search/');
    return add_query_arg('q', $query, $base);
}

/**
 * @return int[] story IDs
 */
function hw_nav_search_story_ids($query, $limit = 7) {
    $query = sanitize_text_field((string) $query);
    $limit = max(1, min(10, (int) $limit));
    if (strlen($query) < 2) {
        return [];
    }

    $ids = [];
    $text_q = new WP_Query([
        'post_type' => 'story',
        'post_status' => 'publish',
        's' => $query,
        'posts_per_page' => $limit,
        'ignore_sticky_posts' => true,
        'no_found_rows' => true,
        'fields' => 'ids',
    ]);
    foreach ((array) ($text_q->posts ?? []) as $id) {
        $ids[] = (int) $id;
    }

    $authors = get_users([
        'search' => '*' . $query . '*',
        'search_columns' => ['display_name', 'user_nicename'],
        'number' => 5,
        'fields' => 'ID',
    ]);
    if (!empty($authors) && !is_wp_error($authors)) {
        $author_q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'author__in' => array_map('intval', $authors),
            'posts_per_page' => $limit,
            'post__not_in' => $ids,
            'ignore_sticky_posts' => true,
            'no_found_rows' => true,
            'fields' => 'ids',
        ]);
        foreach ((array) ($author_q->posts ?? []) as $id) {
            $ids[] = (int) $id;
        }
    }

    return array_slice(array_values(array_unique(array_filter($ids))), 0, $limit);
}

/**
 * @return array<string, mixed>|null
 */
function hw_nav_search_format_story($story_id) {
    $story_id = (int) $story_id;
    if ($story_id <= 0 || get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') {
        return null;
    }

    if (function_exists('hw_home_get_story_card_data')) {
        $card = hw_home_get_story_card_data($story_id);
        if (is_array($card)) {
            $chapters = function_exists('hw_explore_count_published_chapters')
                ? (int) hw_explore_count_published_chapters($story_id)
                : 0;
            $tags = [];
            if (taxonomy_exists('genre')) {
                $genre_terms = get_the_terms($story_id, 'genre');
                if (!empty($genre_terms) && !is_wp_error($genre_terms)) {
                    foreach (array_slice($genre_terms, 0, 2) as $term) {
                        $tags[] = (string) $term->name;
                    }
                }
            }
            return [
                'id' => $story_id,
                'title' => (string) ($card['title'] ?? ''),
                'url' => (string) ($card['url'] ?? get_permalink($story_id)),
                'cover' => (string) ($card['cover'] ?? ''),
                'author' => (string) ($card['author'] ?? ''),
                'rating' => (float) ($card['rating'] ?? 0),
                'excerpt' => (string) ($card['excerpt'] ?? ''),
                'tags' => $tags,
                'chapters' => $chapters,
            ];
        }
    }

    $author_id = (int) get_post_field('post_author', $story_id);
    return [
        'id' => $story_id,
        'title' => (string) get_the_title($story_id),
        'url' => (string) get_permalink($story_id),
        'cover' => (string) (get_the_post_thumbnail_url($story_id, 'medium') ?: ''),
        'author' => $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : '',
        'rating' => (float) get_post_meta($story_id, 'rating_weighted', true),
        'excerpt' => (string) wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $story_id)), 18),
        'tags' => [],
        'chapters' => 0,
    ];
}

function hw_ajax_nav_search_preview() {
    check_ajax_referer('hw_story_nonce', 'nonce');

    $query = isset($_POST['q']) ? sanitize_text_field(wp_unslash($_POST['q'])) : '';
    if (strlen($query) < 2) {
        wp_send_json_success([
            'items' => [],
            'query' => $query,
            'view_all_url' => hw_nav_search_full_url($query),
        ]);
    }

    $items = [];
    foreach (hw_nav_search_story_ids($query, 7) as $story_id) {
        $row = hw_nav_search_format_story($story_id);
        if ($row) {
            $items[] = $row;
        }
    }

    wp_send_json_success([
        'items' => $items,
        'query' => $query,
        'view_all_url' => hw_nav_search_full_url($query),
    ]);
}
add_action('wp_ajax_hw_nav_search_preview', 'hw_ajax_nav_search_preview');
add_action('wp_ajax_nopriv_hw_nav_search_preview', 'hw_ajax_nav_search_preview');

function hw_global_nav_body_class($classes) {
    if (hw_global_nav_should_render()) {
        $classes[] = 'hw-global-nav-active';
    }
    return $classes;
}
add_filter('body_class', 'hw_global_nav_body_class');

/* ============================================================
   MARKUP
============================================================ */

function hw_render_global_nav() {
    if (!hw_global_nav_should_render()) {
        return;
    }

    $urls = hw_global_nav_urls();
    $user_id = get_current_user_id();
    $logged_in = $user_id > 0;
    $is_creator = $logged_in && hw_user_is_creator($user_id);
    $notif_count = hw_global_nav_notification_count($user_id);
    $write_url = hw_global_nav_write_url();

    $discovery_items = [
        ['label' => __('Explore', 'default'), 'path' => '/explore/', 'slug' => 'explore', 'url' => $urls['explore']],
        ['label' => __('Collections', 'default'), 'path' => '/collections/', 'slug' => 'collections', 'url' => $urls['collections']],
        ['label' => __('Rankings', 'default'), 'path' => '/rankings/', 'slug' => 'rankings', 'url' => $urls['rankings']],
    ];
    $challenges_items = [
        ['label' => __('Weekly Prompts', 'default'), 'path' => '/writing-arena/', 'slug' => 'contests', 'url' => $urls['contests']],
        ['label' => __('Writing Arena', 'default'), 'path' => '/creators/', 'slug' => 'creators', 'url' => $urls['creators']],
    ];
    $support_items = [
        ['label' => __('Guidebook', 'default'), 'path' => '/guidebook/', 'slug' => 'guidebook', 'url' => $urls['guidebook']],
        ['label' => __('Suggestions', 'default'), 'path' => '/suggestions/', 'slug' => 'suggestions', 'url' => $urls['suggestions']],
    ];
    $communities_item = [
        'label' => __('Communities', 'default'),
        'path' => '/communities/',
        'slug' => 'communities',
        'url' => $urls['communities'],
    ];

    $discovery_active = hw_global_nav_any_active($discovery_items);
    $challenges_active = hw_global_nav_any_active($challenges_items);
    $support_active = hw_global_nav_any_active($support_items);
    $communities_active = hw_global_nav_is_active($communities_item['path'], $communities_item['slug']);

    $display_name = $logged_in ? wp_get_current_user()->display_name : __('Guest', 'default');
    $role_label = hw_global_nav_user_role_label($user_id);
    $avatar_html = $logged_in
        ? get_avatar($user_id, 80, '', $display_name, ['class' => 'hw-global-nav__avatar-img'])
        : '<span class="hw-global-nav__avatar-guest" aria-hidden="true">' . hw_global_nav_icon('user', 'hw-global-nav__icon') . '</span>';

    $profile_url = $logged_in ? $urls['profile'] : $urls['login'];
    ?>
    <header class="hw-site-header hw-global-nav" data-hw-global-nav role="banner">
        <div class="hw-site-header__inner hw-global-nav__inner">
            <div class="hw-global-nav__left">
                <button
                    type="button"
                    class="hw-global-nav__menu-toggle"
                    data-hw-nav-menu-toggle
                    aria-expanded="false"
                    aria-controls="hw-global-nav-mobile-panel"
                    aria-label="<?php esc_attr_e('Open menu', 'default'); ?>"
                >
                    <?php echo hw_global_nav_icon('menu', 'hw-global-nav__icon'); ?>
                </button>

                <a class="hw-global-nav__brand" href="<?php echo esc_url($urls['home']); ?>" aria-label="<?php esc_attr_e('Hearthwrite home', 'default'); ?>">
                    <span class="hw-global-nav__brand-mark" aria-hidden="true"><?php echo hw_global_nav_icon('fire', 'hw-global-nav__icon'); ?></span>
                    <span class="hw-global-nav__brand-text">Hearthwrite</span>
                </a>
            </div>

            <nav class="hw-global-nav__center" aria-label="<?php esc_attr_e('Primary', 'default'); ?>">
                <ul class="hw-global-nav__links">
                    <li class="hw-global-nav__item hw-global-nav__item--menu" data-hw-nav-menu>
                        <a
                            class="hw-global-nav__link hw-global-nav__link--menu<?php echo $discovery_active ? ' is-active' : ''; ?>"
                            href="<?php echo esc_url($urls['explore']); ?>"
                            data-hw-nav-menu-trigger
                            aria-expanded="false"
                            aria-haspopup="true"
                            aria-controls="hw-global-nav-discovery-menu"
                            <?php echo $discovery_active ? 'aria-current="true"' : ''; ?>
                        >
                            <?php esc_html_e('Discovery', 'default'); ?>
                            <span class="hw-global-nav__caret" aria-hidden="true"><?php echo hw_global_nav_icon('arrow-down', 'hw-global-nav__icon hw-global-nav__icon--caret'); ?></span>
                        </a>
                        <div
                            id="hw-global-nav-discovery-menu"
                            class="hw-global-nav__flyout"
                            data-hw-nav-menu-panel
                            role="menu"
                            aria-label="<?php esc_attr_e('Discovery', 'default'); ?>"
                            hidden
                        >
                            <?php foreach ($discovery_items as $item) :
                                hw_global_nav_render_flyout_link($item);
                            endforeach; ?>
                        </div>
                    </li>

                    <li>
                        <a
                            class="hw-global-nav__link<?php echo $communities_active ? ' is-active' : ''; ?>"
                            href="<?php echo esc_url($communities_item['url']); ?>"
                            <?php echo $communities_active ? 'aria-current="page"' : ''; ?>
                        ><?php echo esc_html($communities_item['label']); ?></a>
                    </li>

                    <li class="hw-global-nav__item hw-global-nav__item--menu" data-hw-nav-menu data-hw-nav-menu-mode="toggle">
                        <button
                            type="button"
                            class="hw-global-nav__link hw-global-nav__link--menu<?php echo $challenges_active ? ' is-active' : ''; ?>"
                            data-hw-nav-menu-trigger
                            aria-expanded="false"
                            aria-haspopup="true"
                            aria-controls="hw-global-nav-challenges-menu"
                        >
                            <?php esc_html_e('Challenges', 'default'); ?>
                            <span class="hw-global-nav__caret" aria-hidden="true"><?php echo hw_global_nav_icon('arrow-down', 'hw-global-nav__icon hw-global-nav__icon--caret'); ?></span>
                        </button>
                        <div
                            id="hw-global-nav-challenges-menu"
                            class="hw-global-nav__flyout"
                            data-hw-nav-menu-panel
                            role="menu"
                            aria-label="<?php esc_attr_e('Challenges', 'default'); ?>"
                            hidden
                        >
                            <?php foreach ($challenges_items as $item) :
                                hw_global_nav_render_flyout_link($item);
                            endforeach; ?>
                        </div>
                    </li>

                    <li class="hw-global-nav__item hw-global-nav__item--menu" data-hw-nav-menu data-hw-nav-menu-mode="toggle">
                        <button
                            type="button"
                            class="hw-global-nav__link hw-global-nav__link--menu<?php echo $support_active ? ' is-active' : ''; ?>"
                            data-hw-nav-menu-trigger
                            aria-expanded="false"
                            aria-haspopup="true"
                            aria-controls="hw-global-nav-support-menu"
                        >
                            <?php esc_html_e('Support', 'default'); ?>
                            <span class="hw-global-nav__caret" aria-hidden="true"><?php echo hw_global_nav_icon('arrow-down', 'hw-global-nav__icon hw-global-nav__icon--caret'); ?></span>
                        </button>
                        <div
                            id="hw-global-nav-support-menu"
                            class="hw-global-nav__flyout"
                            data-hw-nav-menu-panel
                            role="menu"
                            aria-label="<?php esc_attr_e('Support', 'default'); ?>"
                            hidden
                        >
                            <?php foreach ($support_items as $item) :
                                hw_global_nav_render_flyout_link($item);
                            endforeach; ?>
                        </div>
                    </li>

                    <li>
                        <a
                            class="hw-global-nav__link<?php echo hw_global_nav_is_active('/premium/', 'premium') ? ' is-active' : ''; ?>"
                            href="<?php echo esc_url($urls['premium']); ?>"
                            <?php echo hw_global_nav_is_active('/premium/', 'premium') ? 'aria-current="page"' : ''; ?>
                        ><?php esc_html_e('Premium', 'default'); ?></a>
                    </li>

                    <li class="hw-global-nav__write-item">
                        <a
                            class="hw-global-nav__link hw-global-nav__link--write<?php echo hw_global_nav_is_active('/studio/') || hw_global_nav_is_active('/creator-onboarding/') ? ' is-active' : ''; ?>"
                            href="<?php echo esc_url($write_url); ?>"
                        >
                            <span class="hw-global-nav__write-icon" aria-hidden="true"><?php echo hw_global_nav_icon('quill', 'hw-global-nav__icon'); ?></span>
                            <?php esc_html_e('Write', 'default'); ?>
                        </a>
                    </li>
                </ul>
            </nav>

            <div class="hw-global-nav__actions hw-site-header__right">
                <?php
                echo hw_global_nav_render_search_shell([
                    'variant'    => 'desktop',
                    'search_url' => $urls['search'],
                    'input_id'   => 'hw-global-nav-search-input',
                    'preview_id' => 'hw-global-nav-search-preview',
                ]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
                <button
                    type="button"
                    class="hw-global-nav__icon-btn hw-nav-search__mobile-trigger"
                    data-hw-nav-search-toggle
                    aria-expanded="false"
                    aria-label="<?php esc_attr_e('Search stories and authors', 'default'); ?>"
                >
                    <?php echo hw_global_nav_icon('search', 'hw-global-nav__icon'); ?>
                </button>

                <a
                    class="hw-global-nav__icon-btn hw-global-nav__notif"
                    href="<?php echo esc_url($urls['notifications']); ?>"
                    aria-label="<?php esc_attr_e('Notifications', 'default'); ?>"
                >
                    <?php echo hw_global_nav_icon('bell', 'hw-global-nav__icon'); ?>
                    <?php if ($notif_count > 0) : ?>
                        <span class="hw-global-nav__badge" aria-hidden="true"><?php echo esc_html($notif_count > 9 ? '9+' : (string) $notif_count); ?></span>
                        <span class="screen-reader-text">
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %d: unread count */
                                    _n('%d unread notification', '%d unread notifications', $notif_count, 'default'),
                                    $notif_count
                                )
                            );
                            ?>
                        </span>
                    <?php endif; ?>
                </a>

                <div class="hw-global-nav__account">
                    <button
                        type="button"
                        class="hw-global-nav__avatar-btn"
                        data-hw-nav-account-toggle
                        aria-expanded="false"
                        aria-controls="hw-global-nav-account-menu"
                        aria-label="<?php esc_attr_e('Account menu', 'default'); ?>"
                    >
                        <?php echo $avatar_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </button>

                    <div
                        id="hw-global-nav-account-menu"
                        class="hw-global-nav__dropdown"
                        data-hw-nav-account-menu
                        role="menu"
                        aria-label="<?php esc_attr_e('Account', 'default'); ?>"
                        hidden
                    >
                        <div class="hw-global-nav__dropdown-header">
                            <div class="hw-global-nav__dropdown-avatar">
                                <?php echo $logged_in ? get_avatar($user_id, 96, '', $display_name) : hw_global_nav_icon('user', 'hw-global-nav__icon'); // phpcs:ignore ?>
                            </div>
                            <div class="hw-global-nav__dropdown-identity">
                                <strong><?php echo esc_html($display_name); ?></strong>
                                <span><?php echo esc_html($role_label); ?></span>
                            </div>
                            <a class="hw-global-nav__profile-cta" href="<?php echo esc_url($profile_url); ?>">
                                <?php esc_html_e('View Profile', 'default'); ?> <span aria-hidden="true">&rarr;</span>
                            </a>
                        </div>

                        <ul class="hw-global-nav__dropdown-list" role="none">
                            <li role="none">
                                <a class="hw-global-nav__dropdown-link" href="<?php echo esc_url($urls['library']); ?>" role="menuitem">
                                    <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('book', 'hw-global-nav__icon'); ?></span>
                                    <span class="hw-global-nav__dropdown-copy">
                                        <strong><?php esc_html_e('Library', 'default'); ?></strong>
                                        <small><?php esc_html_e('Your stories, collections & history', 'default'); ?></small>
                                    </span>
                                </a>
                            </li>
                            <li role="none">
                                <a class="hw-global-nav__dropdown-link" href="<?php echo esc_url($urls['notifications']); ?>" role="menuitem">
                                    <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('bell', 'hw-global-nav__icon'); ?></span>
                                    <span class="hw-global-nav__dropdown-copy">
                                        <strong><?php esc_html_e('Notifications', 'default'); ?></strong>
                                        <small><?php esc_html_e('Chapters, Community replies & reports', 'default'); ?></small>
                                    </span>
                                    <?php if ($notif_count > 0) : ?>
                                        <span class="hw-global-nav__dropdown-badge"><?php echo esc_html($notif_count > 9 ? '9+' : (string) $notif_count); ?></span>
                                    <?php endif; ?>
                                </a>
                            </li>
                            <li role="none">
                                <a class="hw-global-nav__dropdown-link" href="<?php echo esc_url(trailingslashit($urls['communities']) . '#joined'); ?>" role="menuitem">
                                    <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('users', 'hw-global-nav__icon'); ?></span>
                                    <span class="hw-global-nav__dropdown-copy">
                                        <strong><?php esc_html_e('Your communities', 'default'); ?></strong>
                                        <small><?php esc_html_e('Joined story & genre hearths', 'default'); ?></small>
                                    </span>
                                </a>
                            </li>
                        </ul>

                        <?php if ($is_creator) : ?>
                            <ul class="hw-global-nav__dropdown-list hw-global-nav__dropdown-list--creator" role="none">
                                <li role="none">
                                    <a class="hw-global-nav__dropdown-link hw-global-nav__dropdown-link--studio" href="<?php echo esc_url($urls['studio']); ?>" role="menuitem">
                                        <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('quill', 'hw-global-nav__icon'); ?></span>
                                        <span class="hw-global-nav__dropdown-copy">
                                            <strong><?php esc_html_e('Writing Studio', 'default'); ?></strong>
                                            <small><?php esc_html_e('Create, manage & grow your stories', 'default'); ?></small>
                                        </span>
                                    </a>
                                </li>
                            </ul>
                        <?php endif; ?>

                        <ul class="hw-global-nav__dropdown-list" role="none">
                            <li role="none">
                                <a class="hw-global-nav__dropdown-link" href="<?php echo esc_url($urls['settings']); ?>" role="menuitem">
                                    <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('gear', 'hw-global-nav__icon'); ?></span>
                                    <span class="hw-global-nav__dropdown-copy">
                                        <strong><?php esc_html_e('Settings', 'default'); ?></strong>
                                        <small><?php esc_html_e('Account, privacy, appearance & preferences', 'default'); ?></small>
                                    </span>
                                </a>
                            </li>
                            <li role="none">
                                <a class="hw-global-nav__dropdown-link" href="<?php echo esc_url($urls['premium']); ?>" role="menuitem">
                                    <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('fire', 'hw-global-nav__icon'); ?></span>
                                    <span class="hw-global-nav__dropdown-copy">
                                        <strong><?php esc_html_e('Premium', 'default'); ?></strong>
                                        <small><?php esc_html_e('Support the hearth & unlock perks', 'default'); ?></small>
                                    </span>
                                </a>
                            </li>
                        </ul>

                        <div class="hw-global-nav__dropdown-footer">
                            <?php if ($logged_in) : ?>
                                <a class="hw-global-nav__logout" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" role="menuitem">
                                    <?php echo hw_global_nav_icon('sign-out', 'hw-global-nav__icon'); ?>
                                    <?php esc_html_e('Log Out', 'default'); ?>
                                </a>
                            <?php else : ?>
                                <a class="hw-global-nav__logout hw-global-nav__logout--signin" href="<?php echo esc_url($urls['login']); ?>" role="menuitem">
                                    <?php echo hw_global_nav_icon('sign-in', 'hw-global-nav__icon'); ?>
                                    <?php esc_html_e('Sign In', 'default'); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="hw-global-nav__search-mobile-row" data-hw-nav-search-mobile hidden>
            <?php
            echo hw_global_nav_render_search_shell([
                'variant'    => 'mobile',
                'search_url' => $urls['search'],
                'input_id'   => 'hw-global-nav-search-input-mobile',
                'preview_id' => 'hw-global-nav-search-preview-mobile',
            ]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            ?>
        </div>

        <div id="hw-global-nav-mobile-panel" class="hw-global-nav__mobile" data-hw-nav-mobile hidden>
            <div class="hw-global-nav__mobile-backdrop" data-hw-nav-mobile-close tabindex="-1" aria-hidden="true"></div>
            <div class="hw-global-nav__mobile-sheet" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Site menu', 'default'); ?>">
                <div class="hw-global-nav__mobile-head">
                    <span class="hw-global-nav__brand-text">Hearthwrite</span>
                    <button type="button" class="hw-global-nav__mobile-close" data-hw-nav-mobile-close aria-label="<?php esc_attr_e('Close menu', 'default'); ?>">
                        <?php echo hw_global_nav_icon('close', 'hw-global-nav__icon'); ?>
                    </button>
                </div>
                <nav class="hw-global-nav__mobile-nav" aria-label="<?php esc_attr_e('Mobile primary', 'default'); ?>">
                    <div class="hw-global-nav__mobile-group">
                        <p class="hw-global-nav__mobile-group-label"><?php esc_html_e('Discovery', 'default'); ?></p>
                        <ul>
                            <?php foreach ($discovery_items as $item) :
                                $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                ?>
                                <li>
                                    <a class="hw-global-nav__mobile-link<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url($item_url); ?>">
                                        <?php echo esc_html($item['label']); ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <ul class="hw-global-nav__mobile-solo">
                        <li>
                            <a class="hw-global-nav__mobile-link<?php echo $communities_active ? ' is-active' : ''; ?>" href="<?php echo esc_url($communities_item['url']); ?>">
                                <?php echo esc_html($communities_item['label']); ?>
                            </a>
                        </li>
                    </ul>

                    <div class="hw-global-nav__mobile-group">
                        <p class="hw-global-nav__mobile-group-label"><?php esc_html_e('Challenges', 'default'); ?></p>
                        <ul>
                            <?php foreach ($challenges_items as $item) :
                                $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                ?>
                                <li>
                                    <a class="hw-global-nav__mobile-link<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url($item_url); ?>">
                                        <?php echo esc_html($item['label']); ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <div class="hw-global-nav__mobile-group">
                        <p class="hw-global-nav__mobile-group-label"><?php esc_html_e('Support', 'default'); ?></p>
                        <ul>
                            <?php foreach ($support_items as $item) :
                                $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                ?>
                                <li>
                                    <a class="hw-global-nav__mobile-link<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url($item_url); ?>">
                                        <?php echo esc_html($item['label']); ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <ul class="hw-global-nav__mobile-solo">
                        <li>
                            <a class="hw-global-nav__mobile-link<?php echo hw_global_nav_is_active('/premium/', 'premium') ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['premium']); ?>">
                                <?php esc_html_e('Premium', 'default'); ?>
                            </a>
                        </li>
                        <li>
                            <a class="hw-global-nav__mobile-link hw-global-nav__mobile-link--write" href="<?php echo esc_url($write_url); ?>">
                                <?php echo hw_global_nav_icon('quill', 'hw-global-nav__icon'); ?>
                                <?php esc_html_e('Write', 'default'); ?>
                            </a>
                        </li>
                    </ul>
                </nav>
                <?php if ($logged_in) : ?>
                    <div class="hw-global-nav__mobile-account">
                        <a class="hw-global-nav__mobile-account-link" href="<?php echo esc_url($profile_url); ?>">
                            <?php echo get_avatar($user_id, 48, '', $display_name); ?>
                            <span>
                                <strong><?php echo esc_html($display_name); ?></strong>
                                <small><?php echo esc_html($role_label); ?></small>
                            </span>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </header>
    <?php
}
add_action('kadence_before_header', 'hw_render_global_nav', 5);
