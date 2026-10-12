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
            /* Rankings board retired — alias kept for legacy callers → Collections */
            'rankings' => ['path' => 'collections', 'fallback' => '/collections/'],
            'contests' => ['path' => 'writing-arena', 'fallback' => '/writing-arena/'],
            'guidebook' => ['path' => 'guidebook', 'fallback' => '/guidebook/'],
            'creators' => ['path' => 'creators', 'fallback' => '/creators/'],
            'premium' => ['path' => 'premium', 'fallback' => '/premium/'],
            'wallet' => ['path' => 'wallet', 'fallback' => '/wallet/'],
            'studio' => ['path' => 'studio', 'fallback' => '/studio/'],
            'creator_onboarding' => ['path' => 'creator-onboarding', 'fallback' => '/creator-onboarding/'],
            'login' => ['path' => 'login', 'fallback' => '/login/'],
            'register' => ['path' => 'register', 'fallback' => '/register/'],
            'profile' => ['path' => 'profile', 'fallback' => '/profile/'],
            'library' => ['path' => 'library', 'fallback' => '/library/'],
            'notifications' => ['path' => 'notifications', 'fallback' => '/notifications/'],
            'messages' => ['path' => 'messages', 'fallback' => '/messages/'],
            'communities' => ['path' => 'communities', 'fallback' => '/communities/'],
            'job_board' => ['path' => 'job-board', 'fallback' => '/job-board/'],
            'suggestions' => ['path' => 'suggestions', 'fallback' => '/suggestions/'],
            'appearance' => ['path' => 'settings', 'fallback' => '/settings/#appearance'],
            'settings' => ['path' => 'settings', 'fallback' => '/settings/'],
            'search' => ['path' => 'search', 'fallback' => '/search/'],
        ];

        $urls = ['home' => home_url('/')];
        foreach ($page_map as $slug => $cfg) {
            $urls[$slug] = hw_get_page_url_by_path($cfg['path'], $cfg['fallback']);
        }

        // Prefer Job Board; fall back to legacy Quest Board slug if not migrated yet.
        if (empty($urls['job_board']) || strpos((string) $urls['job_board'], '/job-board') === false) {
            $legacy = hw_get_page_url_by_path('quest-board', '/job-board/');
            if (is_string($legacy) && $legacy !== '') {
                $urls['job_board'] = $legacy;
            }
        }
        if (function_exists('hw_quest_board_url')) {
            $urls['job_board'] = hw_quest_board_url();
        }

        $settings_base = isset($urls['settings']) ? (string) $urls['settings'] : home_url('/settings/');
        $urls['appearance'] = trailingslashit($settings_base) . '#appearance';

        return apply_filters('hw_global_nav_urls', $urls);
    }
}


if (!function_exists('hw_global_nav_studio_url')) {
    /**
     * Studio entry for nav: creators → /studio/, logged-in non-creators → onboarding.
     */
    function hw_global_nav_studio_url() {
        $urls = hw_global_nav_urls();
        if (!is_user_logged_in()) {
            return $urls['studio'];
        }
        if (hw_user_is_creator()) {
            return $urls['studio'];
        }
        return $urls['creator_onboarding'];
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

        // Job Board also matches legacy quest-board slug.
        if ($page_slug === 'job-board' && function_exists('is_page') && is_page('quest-board')) {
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
        if (strpos($current, $needle) === 0) {
            return true;
        }
        // Legacy Quest Board URL still highlights Job Board nav.
        if ($needle === '/job-board/' && (strpos($current, '/quest-board/') === 0 || $current === '/quest-board/')) {
            return true;
        }
        return false;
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

    $fe_tokens_uri = function_exists('kchw_hw_child_asset_uri')
        ? kchw_hw_child_asset_uri('CSS/HearthWriteFrontendTokens.css')
        : get_stylesheet_directory_uri() . '/CSS/HearthWriteFrontendTokens.css';
    $fe_tokens_ver = function_exists('kchw_hw_child_asset_ver')
        ? kchw_hw_child_asset_ver('CSS/HearthWriteFrontendTokens.css')
        : '1.0.0';
    wp_enqueue_style('kchw-hw-frontend-tokens', $fe_tokens_uri, ['kchw-hw-design-tokens'], $fe_tokens_ver);

    $fonts_rel = 'CSS/HearthWriteFonts.css';
    $fonts_uri = function_exists('kchw_hw_child_asset_uri')
        ? kchw_hw_child_asset_uri($fonts_rel)
        : get_stylesheet_directory_uri() . '/' . $fonts_rel;
    $fonts_ver = function_exists('kchw_hw_child_asset_ver')
        ? kchw_hw_child_asset_ver($fonts_rel)
        : '1.0.0';
    wp_enqueue_style('kchw-hw-fonts', $fonts_uri, [], $fonts_ver);
    wp_enqueue_style(
        'kchw-hw-global-nav',
        $css_uri,
        ['kchw-hw-design-tokens', 'kchw-hw-frontend-tokens', 'kchw-hw-fonts'],
        $css_ver
    );
    wp_enqueue_script('kchw-hw-global-nav', $js_uri, [], $js_ver, true);

    $phone_rel = 'CSS/HearthWritePhone.css';
    $phone_uri = function_exists('kchw_hw_child_asset_uri')
        ? kchw_hw_child_asset_uri($phone_rel)
        : get_stylesheet_directory_uri() . '/' . $phone_rel;
    $phone_ver = function_exists('kchw_hw_child_asset_ver')
        ? kchw_hw_child_asset_ver($phone_rel)
        : '1.0.0';
    wp_enqueue_style('kchw-hw-phone', $phone_uri, ['kchw-hw-global-nav'], $phone_ver);

    $autogrow_rel = 'JS/HearthWriteTextareaAutogrow.js';
    $autogrow_uri = function_exists('kchw_hw_child_asset_uri')
        ? kchw_hw_child_asset_uri($autogrow_rel)
        : get_stylesheet_directory_uri() . '/' . $autogrow_rel;
    $autogrow_ver = function_exists('kchw_hw_child_asset_ver')
        ? kchw_hw_child_asset_ver($autogrow_rel)
        : '1.0.0';
    wp_enqueue_script('kchw-hw-textarea-autogrow', $autogrow_uri, [], $autogrow_ver, true);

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

/**
 * Kadence still prints a second Google Fonts stylesheet. Keep it off the
 * critical path so a slow fonts.googleapis.com lookup cannot block first paint.
 */
function hw_fonts_async_google_css($html, $handle, $href) {
    unset($handle);
    if (!is_string($href) || strpos($href, 'fonts.googleapis.com') === false) {
        return $html;
    }
    $html = preg_replace("/\s+media=(['\"])[^'\"]*\\1/", '', (string) $html);
    $html = str_replace("rel='stylesheet'", "rel='stylesheet' media='print' onload=\"this.media='all'\"", $html);
    $html = str_replace('rel="stylesheet"', 'rel="stylesheet" media="print" onload="this.media=\'all\'"', $html);
    return $html;
}
add_filter('style_loader_tag', 'hw_fonts_async_google_css', 20, 3);

function hw_fonts_drop_google_hints($urls, $relation_type) {
    if ($relation_type !== 'preconnect' && $relation_type !== 'dns-prefetch') {
        return $urls;
    }
    if (!is_array($urls)) {
        return $urls;
    }
    return array_values(array_filter($urls, static function ($url) {
        $href = is_array($url) ? (string) ($url['href'] ?? '') : (string) $url;
        return strpos($href, 'fonts.googleapis.com') === false
            && strpos($href, 'fonts.gstatic.com') === false;
    }));
}
add_filter('wp_resource_hints', 'hw_fonts_drop_google_hints', 20, 2);

add_action('wp_enqueue_scripts', static function () {
    foreach (['kadence-fonts-gfonts', 'kadence-fonts-footer_gfonts', 'kadence-fonts'] as $handle) {
        wp_dequeue_style($handle);
        wp_deregister_style($handle);
    }
}, 100);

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
        'excerpt' => function_exists('hw_story_card_excerpt')
            ? hw_story_card_excerpt($story_id, 18)
            : (string) wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $story_id)), 18),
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
    $dm_count = function_exists('hw_global_nav_dm_unread_count') ? hw_global_nav_dm_unread_count($user_id) : 0;
    $write_url = hw_global_nav_write_url();
    $studio_nav_url = function_exists('hw_global_nav_studio_url') ? hw_global_nav_studio_url() : $urls['studio'];
    $nav_display_mode = (function_exists('hw_profile_display_mode_get') && $user_id > 0)
        ? hw_profile_display_mode_get($user_id)
        : 'reader';

    $discovery_items = [
        ['label' => __('Explore', 'default'), 'path' => '/explore/', 'slug' => 'explore', 'url' => $urls['explore']],
        ['label' => __('Collections', 'default'), 'path' => '/collections/', 'slug' => 'collections', 'url' => $urls['collections']],
    ];
    $challenges_items = [
        ['label' => __('Weekly Prompts', 'default'), 'path' => '/writing-arena/', 'slug' => 'contests', 'url' => $urls['contests']],
    ];
    $support_items = [
        ['label' => __('Guidebook', 'default'), 'path' => '/guidebook/', 'slug' => 'guidebook', 'url' => $urls['guidebook']],
        ['label' => __('Suggestions', 'default'), 'path' => '/suggestions/', 'slug' => 'suggestions', 'url' => $urls['suggestions']],
    ];
    $social_items = [
        [
            'label' => __('Communities', 'default'),
            'path' => '/communities/',
            'slug' => 'communities',
            'url' => $urls['communities'],
        ],
        [
            'label' => __('Job Board', 'default'),
            'path' => '/job-board/',
            'slug' => 'job-board',
            'url' => $urls['job_board'] ?? (function_exists('hw_quest_board_url') ? hw_quest_board_url() : home_url('/job-board/')),
        ],
    ];

    $discovery_active = hw_global_nav_any_active($discovery_items);
    $challenges_active = hw_global_nav_any_active($challenges_items);
    $support_active = hw_global_nav_any_active($support_items);
    $social_active = hw_global_nav_any_active($social_items);

    $display_name = $logged_in ? wp_get_current_user()->display_name : __('Guest', 'default');
    $role_label = hw_global_nav_user_role_label($user_id);
    $avatar_html = $logged_in
        ? get_avatar($user_id, 80, '', $display_name, ['class' => 'hw-global-nav__avatar-img'])
        : '<span class="hw-global-nav__avatar-guest" aria-hidden="true">' . hw_global_nav_icon('user', 'hw-global-nav__icon') . '</span>';

    $profile_url = $logged_in ? $urls['profile'] : $urls['login'];
    $embers_balance = 0;
    $wisps_balance = 0;
    $embers_enabled = $logged_in && function_exists('hw_embers_enabled') && hw_embers_enabled();
    $wisps_enabled = $logged_in && function_exists('hw_wisps_enabled') && hw_wisps_enabled();
    if ($embers_enabled && function_exists('hw_embers_balance')) {
        $embers_balance = (int) hw_embers_balance($user_id);
    }
    if ($wisps_enabled && function_exists('hw_wisps_balance')) {
        $wisps_balance = (int) hw_wisps_balance($user_id);
    }
    $wallet_enabled = $embers_enabled || $wisps_enabled;
    $embers_wallet_url = $logged_in
        ? (isset($urls['wallet']) ? (string) $urls['wallet'] : home_url('/wallet/'))
        : $profile_url;
    $embers_label = function_exists('hw_embers_label') ? hw_embers_label(true) : __('Embers', 'default');
    $wisps_label = function_exists('hw_wisps_label') ? hw_wisps_label(true) : __('Wisps', 'default');
    $theme_now = function_exists('hw_ui_theme_current') ? hw_ui_theme_current() : 'ember';
    $theme_scheme = function_exists('hw_ui_scheme_current') ? hw_ui_scheme_current() : 'light';
    $theme_dark = $theme_scheme === 'dark';
    $theme_cookie_path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';
    $room_lamp = null;
    if (function_exists('hw_room_ui_enabled') && hw_room_ui_enabled()) {
        $lamp_pref = function_exists('hw_room_time_pref') ? hw_room_time_pref() : 'auto';
        if (!in_array($lamp_pref, ['auto', 'day', 'dusk', 'night'], true)) {
            $lamp_pref = 'auto';
        }
        $lamp_bounds = function_exists('hw_room_time_bounds')
            ? hw_room_time_bounds()
            : ['day' => 6, 'dusk' => 17, 'night' => 21];
        $lamp_pack = function_exists('hw_room_pack_current') ? hw_room_pack_current() : $theme_now;
        $lamp_time = function_exists('hw_room_time_resolved') ? hw_room_time_resolved() : 'dusk';
        $lamp_scheme = function_exists('hw_room_scheme_for')
            ? hw_room_scheme_for($lamp_pack, $lamp_time)
            : ($theme_dark ? 'dark' : 'light');
        $lamp_names = [
            'auto' => __('Auto', 'default'),
            'day' => __('Day', 'default'),
            'dusk' => __('Dusk', 'default'),
            'night' => __('Night', 'default'),
        ];
        $lamp_next = [
            'auto' => 'day',
            'day' => 'dusk',
            'dusk' => 'night',
            'night' => 'auto',
        ];
        $room_lamp = [
            'pref' => $lamp_pref,
            'scene' => function_exists('hw_room_is_scene_request') && hw_room_is_scene_request(),
            'day' => (int) $lamp_bounds['day'],
            'dusk' => (int) $lamp_bounds['dusk'],
            'night' => (int) $lamp_bounds['night'],
            'dark' => $lamp_scheme === 'dark',
            'name' => $lamp_names[$lamp_pref],
            'label' => sprintf(
                /* translators: 1: current lamp name, 2: next lamp name */
                __('Lamp: %1$s. Next is %2$s.', 'default'),
                $lamp_names[$lamp_pref],
                $lamp_names[$lamp_next[$lamp_pref]]
            ),
        ];
    }
    /*
     * The focus probe owns this header, the nav root. Flag off prints nothing,
     * so the markup matches. Keyboard order is unchanged.
     */
    $room_nav_owned = (function_exists('hw_room_ui_enabled') && hw_room_ui_enabled())
        ? ' data-hw-room-owned="nav"'
        : '';
    ?>
    <header class="hw-site-header hw-global-nav" data-hw-global-nav<?php echo $room_nav_owned; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> role="banner">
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

                    <li class="hw-global-nav__item hw-global-nav__item--menu" data-hw-nav-menu data-hw-nav-menu-mode="toggle">
                        <button
                            type="button"
                            class="hw-global-nav__link hw-global-nav__link--menu<?php echo $social_active ? ' is-active' : ''; ?>"
                            data-hw-nav-menu-trigger
                            aria-expanded="false"
                            aria-haspopup="true"
                            aria-controls="hw-global-nav-social-menu"
                        >
                            <?php esc_html_e('Social', 'default'); ?>
                            <span class="hw-global-nav__caret" aria-hidden="true"><?php echo hw_global_nav_icon('arrow-down', 'hw-global-nav__icon hw-global-nav__icon--caret'); ?></span>
                        </button>
                        <div
                            id="hw-global-nav-social-menu"
                            class="hw-global-nav__flyout"
                            data-hw-nav-menu-panel
                            role="menu"
                            aria-label="<?php esc_attr_e('Social', 'default'); ?>"
                            hidden
                        >
                            <?php foreach ($social_items as $item) :
                                hw_global_nav_render_flyout_link($item);
                            endforeach; ?>
                        </div>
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
                        <?php if (function_exists('hw_premium_nav_enabled') && hw_premium_nav_enabled()) : ?>
                        <a
                            class="hw-global-nav__link<?php echo hw_global_nav_is_active('/premium/', 'premium') ? ' is-active' : ''; ?>"
                            href="<?php echo esc_url($urls['premium']); ?>"
                            <?php echo hw_global_nav_is_active('/premium/', 'premium') ? 'aria-current="page"' : ''; ?>
                        ><?php esc_html_e('Premium', 'default'); ?></a>
                        <?php else : ?>
                        <a
                            class="hw-global-nav__link hw-global-nav__link--muted"
                            href="<?php echo esc_url($urls['premium']); ?>"
                            title="<?php esc_attr_e('Premium checkout coming soon', 'default'); ?>"
                        ><?php esc_html_e('Premium', 'default'); ?> <span class="hw-global-nav__beta"><?php esc_html_e('Soon', 'default'); ?></span></a>
                        <?php endif; ?>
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
                <?php if (is_array($room_lamp)) : ?>
                <button
                    type="button"
                    class="hw-theme-mode"
                    data-hw-theme-mode
                    data-hw-room-time="<?php echo esc_attr($room_lamp['pref']); ?>"
                    data-hw-scene="<?php echo $room_lamp['scene'] ? '1' : '0'; ?>"
                    data-hw-day="<?php echo (int) $room_lamp['day']; ?>"
                    data-hw-dusk="<?php echo (int) $room_lamp['dusk']; ?>"
                    data-hw-night="<?php echo (int) $room_lamp['night']; ?>"
                    data-hw-lamp-dark="<?php echo $room_lamp['dark'] ? '1' : '0'; ?>"
                    data-auth="<?php echo $logged_in ? 'user' : 'guest'; ?>"
                    data-cookie-path="<?php echo esc_attr($theme_cookie_path); ?>"
                    aria-label="<?php echo esc_attr($room_lamp['label']); ?>"
                >
                    <span class="hw-theme-mode__glyph" aria-hidden="true"></span>
                    <span class="hw-theme-mode__badge" data-hw-lamp-badge<?php echo $room_lamp['pref'] === 'auto' ? '' : ' hidden'; ?> aria-hidden="true">A</span>
                    <span class="screen-reader-text" data-hw-lamp-name><?php echo esc_html($room_lamp['name']); ?></span>
                </button>
                <span class="screen-reader-text" data-hw-lamp-live aria-live="polite"></span>
                <?php else : ?>
                <button
                    type="button"
                    class="hw-theme-mode"
                    data-hw-theme-mode
                    role="switch"
                    aria-checked="<?php echo $theme_dark ? 'true' : 'false'; ?>"
                    data-auth="<?php echo $logged_in ? 'user' : 'guest'; ?>"
                    data-cookie-path="<?php echo esc_attr($theme_cookie_path); ?>"
                    aria-label="<?php echo esc_attr($theme_dark
                        ? __('Dark mode on. Switch to light.', 'default')
                        : __('Light mode on. Switch to dark.', 'default')); ?>"
                >
                    <span class="hw-theme-mode__glyph" aria-hidden="true"></span>
                    <span class="screen-reader-text"><?php echo esc_html($theme_dark ? __('Dark', 'default') : __('Light', 'default')); ?></span>
                </button>
                <?php endif; ?>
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

                <?php if ($wallet_enabled) : ?>
                    <a
                        class="hw-global-nav__wallet hw-global-nav__embers"
                        href="<?php echo esc_url($embers_wallet_url); ?>"
                        aria-label="<?php echo esc_attr(sprintf(
                            /* translators: 1: ember balance, 2: embers label, 3: wisp balance, 4: wisps label */
                            __('%1$s %2$s, %3$s %4$s', 'default'),
                            number_format_i18n($embers_balance),
                            $embers_label,
                            number_format_i18n($wisps_balance),
                            $wisps_label
                        )); ?>"
                    >
                        <?php if ($embers_enabled) : ?>
                            <span class="hw-global-nav__currency hw-global-nav__currency--embers">
                                <span class="hw-global-nav__currency-icon" aria-hidden="true"><?php echo hw_global_nav_icon('fire', 'hw-global-nav__icon'); ?></span>
                                <span class="hw-global-nav__currency-balance" data-hw-nav-embers-balance><?php echo esc_html(number_format_i18n($embers_balance)); ?></span>
                            </span>
                        <?php endif; ?>
                        <?php if ($embers_enabled && $wisps_enabled) : ?>
                            <span class="hw-global-nav__currency-sep" aria-hidden="true"></span>
                        <?php endif; ?>
                        <?php if ($wisps_enabled) : ?>
                            <span class="hw-global-nav__currency hw-global-nav__currency--wisps">
                                <span class="hw-global-nav__currency-icon" aria-hidden="true"><?php echo hw_global_nav_icon('wisp', 'hw-global-nav__icon'); ?></span>
                                <span class="hw-global-nav__currency-balance" data-hw-nav-wisps-balance><?php echo esc_html(number_format_i18n($wisps_balance)); ?></span>
                            </span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>

                <div class="hw-global-nav__notif-wrap">
                    <button
                        type="button"
                        class="hw-global-nav__icon-btn hw-global-nav__notif"
                        data-hw-nav-notif-toggle
                        aria-expanded="false"
                        aria-controls="hw-global-nav-notif-menu"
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
                    </button>

                    <div
                        id="hw-global-nav-notif-menu"
                        class="hw-global-nav__dropdown hw-global-nav__dropdown--notif"
                        data-hw-nav-notif-menu
                        role="dialog"
                        aria-label="<?php esc_attr_e('Recent notifications', 'default'); ?>"
                        hidden
                    >
                        <div class="hw-global-nav__notif-head">
                            <strong class="hw-global-nav__notif-title"><?php esc_html_e('Notifications', 'default'); ?></strong>
                            <?php if ($notif_count > 0) : ?>
                                <span class="hw-global-nav__notif-unread" data-hw-nav-notif-unread><?php echo esc_html(sprintf(
                                    /* translators: %d: unread count */
                                    _n('%d unread', '%d unread', $notif_count, 'default'),
                                    $notif_count
                                )); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php
                        $recent_notifs = function_exists('hw_notifications_list_recent')
                            ? hw_notifications_list_recent($user_id, 8)
                            : [];
                        ?>
                        <?php if (!$recent_notifs) : ?>
                            <p class="hw-global-nav__notif-empty"><?php esc_html_e('No notifications yet. New chapters and replies will land here.', 'default'); ?></p>
                        <?php else : ?>
                            <ul class="hw-global-nav__notif-list" role="list">
                                <?php foreach ($recent_notifs as $notif_row) :
                                    $summary = function_exists('hw_notifications_nav_item_summary')
                                        ? hw_notifications_nav_item_summary($notif_row)
                                        : null;
                                    if (!$summary) {
                                        continue;
                                    }
                                    $item_url = (string) ($summary['url'] ?? '');
                                    $item_tag = $item_url !== '' ? 'a' : 'div';
                                    $item_href = $item_url !== '' ? ' href="' . esc_url($item_url) . '"' : '';
                                    $item_classes = 'hw-global-nav__notif-item';
                                    if (!empty($summary['unread'])) {
                                        $item_classes .= ' is-unread';
                                    }
                                    ?>
                                    <li class="<?php echo esc_attr($item_classes); ?>">
                                        <<?php echo $item_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            class="hw-global-nav__notif-link"
                                            <?php echo $item_href; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        >
                                            <span class="hw-global-nav__notif-icon" aria-hidden="true">
                                                <?php echo hw_global_nav_icon((string) ($summary['icon'] ?? 'bell'), 'hw-global-nav__icon'); ?>
                                            </span>
                                            <span class="hw-global-nav__notif-copy">
                                                <span class="hw-global-nav__notif-meta">
                                                    <span class="hw-global-nav__notif-kind"><?php echo esc_html((string) ($summary['kind'] ?? '')); ?></span>
                                                    <?php if (!empty($summary['time_label'])) : ?>
                                                        <span class="hw-global-nav__notif-time"><?php echo esc_html((string) $summary['time_label']); ?></span>
                                                    <?php endif; ?>
                                                </span>
                                                <strong class="hw-global-nav__notif-item-title"><?php echo esc_html((string) ($summary['title'] ?? '')); ?></strong>
                                                <?php if (!empty($summary['detail'])) : ?>
                                                    <span class="hw-global-nav__notif-detail"><?php echo esc_html((string) $summary['detail']); ?></span>
                                                <?php endif; ?>
                                            </span>
                                        </<?php echo $item_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <div class="hw-global-nav__notif-foot">
                            <button
                                type="button"
                                class="hw-global-nav__notif-mark-all"
                                data-hw-nav-notif-mark-all
                                <?php echo $notif_count > 0 ? '' : ' disabled'; ?>
                            >
                                <?php esc_html_e('Mark all read', 'default'); ?>
                            </button>
                            <a class="hw-global-nav__notif-view-all" href="<?php echo esc_url($urls['notifications']); ?>">
                                <?php esc_html_e('View all notifications', 'default'); ?>
                                <span aria-hidden="true">→</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="hw-global-nav__account">
                    <button
                        type="button"
                        class="hw-global-nav__avatar-btn"
                        data-hw-nav-account-toggle
                        <?php echo $logged_in ? '' : ' data-hw-phone-login="' . esc_url($urls['login']) . '"'; ?>
                        aria-expanded="false"
                        aria-controls="hw-global-nav-account-menu"
                        aria-label="<?php echo esc_attr($logged_in ? __('Open account menu', 'default') : __('Sign in', 'default')); ?>"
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
                            <div class="hw-global-nav__dropdown-avatar" aria-hidden="true">
                                <?php echo $logged_in ? get_avatar($user_id, 96, '', $display_name) : hw_global_nav_icon('user', 'hw-global-nav__icon'); // phpcs:ignore ?>
                            </div>
                            <div class="hw-global-nav__dropdown-identity">
                                <strong class="hw-global-nav__dropdown-name">
                                    <span class="hw-global-nav__dropdown-name-text"><?php echo esc_html($display_name); ?></span>
                                    <?php echo function_exists('hw_profile_render_progression_title') ? hw_profile_render_progression_title($user_id, ['class' => 'hw-prog-title--nav']) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                </strong>
                                <span class="hw-global-nav__dropdown-role"><?php echo esc_html($role_label); ?></span>
                                <?php if ($logged_in) : ?>
                                    <a class="hw-global-nav__profile-link" href="<?php echo esc_url($profile_url); ?>" role="menuitem"><?php esc_html_e('view full profile', 'default'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($logged_in) : ?>
                            <div
                                class="hw-global-nav__mode-switch"
                                data-hw-nav-mode-switch
                                data-mode="<?php echo esc_attr($nav_display_mode); ?>"
                                role="group"
                                aria-label="<?php esc_attr_e('Profile display', 'default'); ?>"
                            >
                                <span class="hw-global-nav__mode-track" aria-hidden="true">
                                    <span class="hw-global-nav__mode-thumb"></span>
                                </span>
                                <button type="button" class="hw-global-nav__mode-btn<?php echo $nav_display_mode === 'reader' ? ' is-active' : ''; ?>" data-hw-nav-mode="reader" role="menuitem" aria-pressed="<?php echo $nav_display_mode === 'reader' ? 'true' : 'false'; ?>"><?php esc_html_e('Reader', 'default'); ?></button>
                                <button type="button" class="hw-global-nav__mode-btn<?php echo $nav_display_mode === 'author' ? ' is-active' : ''; ?>" data-hw-nav-mode="author" role="menuitem" aria-pressed="<?php echo $nav_display_mode === 'author' ? 'true' : 'false'; ?>"><?php esc_html_e('Author', 'default'); ?></button>
                            </div>
                        <?php endif; ?>

                        <ul class="hw-global-nav__dropdown-list" role="none">
                            <li role="none">
                                <a class="hw-global-nav__dropdown-link" href="<?php echo esc_url(isset($urls['wallet']) ? $urls['wallet'] : home_url('/wallet/')); ?>" role="menuitem">
                                    <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('fire', 'hw-global-nav__icon'); ?></span>
                                    <span class="hw-global-nav__dropdown-copy">
                                        <strong><?php esc_html_e('Wallet', 'default'); ?></strong>
                                        <small><?php esc_html_e('Embers, Wisps & payouts', 'default'); ?></small>
                                    </span>
                                </a>
                            </li>
                            <li role="none">
                                <a class="hw-global-nav__dropdown-link" href="<?php echo esc_url($urls['settings']); ?>" role="menuitem">
                                    <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('gear', 'hw-global-nav__icon'); ?></span>
                                    <span class="hw-global-nav__dropdown-copy">
                                        <strong><?php esc_html_e('Settings', 'default'); ?></strong>
                                        <small><?php esc_html_e('Account, privacy & preferences', 'default'); ?></small>
                                    </span>
                                </a>
                            </li>
                            <li role="none">
                                <a class="hw-global-nav__dropdown-link" href="<?php echo esc_url($urls['library']); ?>" role="menuitem">
                                    <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('book', 'hw-global-nav__icon'); ?></span>
                                    <span class="hw-global-nav__dropdown-copy">
                                        <strong><?php esc_html_e('Library', 'default'); ?></strong>
                                        <small><?php esc_html_e('Your stories, collections & history', 'default'); ?></small>
                                    </span>
                                </a>
                            </li>
                        </ul>

                        <?php if ($logged_in) : ?>
                            <ul class="hw-global-nav__dropdown-list hw-global-nav__dropdown-list--secondary" role="none">
                                <li role="none">
                                    <a class="hw-global-nav__dropdown-link" href="<?php echo esc_url(trailingslashit($urls['settings']) . '#appearance'); ?>" role="menuitem">
                                        <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('moon', 'hw-global-nav__icon'); ?></span>
                                        <span class="hw-global-nav__dropdown-copy">
                                            <strong><?php esc_html_e('Appearance', 'default'); ?></strong>
                                            <small><?php esc_html_e('Theme while you are logged in', 'default'); ?></small>
                                        </span>
                                    </a>
                                </li>
                                <li role="none" class="hw-global-nav__dropdown-item--desktop-studio">
                                    <a class="hw-global-nav__dropdown-link hw-global-nav__dropdown-link--studio" href="<?php echo esc_url($studio_nav_url); ?>" role="menuitem">
                                        <span class="hw-global-nav__dropdown-icon"><?php echo hw_global_nav_icon('quill', 'hw-global-nav__icon'); ?></span>
                                        <span class="hw-global-nav__dropdown-copy">
                                            <strong><?php esc_html_e('Writing Studio', 'default'); ?></strong>
                                            <small><?php esc_html_e('Create, manage & grow your stories', 'default'); ?></small>
                                        </span>
                                    </a>
                                </li>
                            </ul>
                        <?php endif; ?>

                        <div class="hw-global-nav__dropdown-footer">
                            <?php if ($logged_in) : ?>
                                <a class="hw-global-nav__logout" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" role="menuitem">
                                    <?php echo hw_global_nav_icon('sign-out', 'hw-global-nav__icon'); ?>
                                    <?php esc_html_e('Log out', 'default'); ?>
                                </a>
                            <?php else : ?>
                                <a class="hw-global-nav__logout hw-global-nav__logout--signin" href="<?php echo esc_url($urls['login']); ?>" role="menuitem">
                                    <?php echo hw_global_nav_icon('sign-in', 'hw-global-nav__icon'); ?>
                                    <?php esc_html_e('Sign in', 'default'); ?>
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
                    <?php if ($logged_in) : ?>
                    <div class="hw-global-nav__mobile-group">
                        <p class="hw-global-nav__mobile-group-label"><?php esc_html_e('Writing', 'default'); ?></p>
                        <ul>
                            <li>
                                <a class="hw-global-nav__mobile-link<?php echo hw_global_nav_is_active('/studio/', 'studio') || hw_global_nav_is_active('/creator-onboarding/', 'creator-onboarding') ? ' is-active' : ''; ?>" href="<?php echo esc_url($studio_nav_url); ?>">
                                    <?php echo hw_global_nav_icon('quill', 'hw-global-nav__icon'); ?>
                                    <?php esc_html_e('Studio', 'default'); ?>
                                </a>
                            </li>
                            <li>
                                <a class="hw-global-nav__mobile-link hw-global-nav__mobile-link--write" href="<?php echo esc_url($write_url); ?>">
                                    <?php echo hw_global_nav_icon('quill', 'hw-global-nav__icon'); ?>
                                    <?php esc_html_e('Write', 'default'); ?>
                                </a>
                            </li>
                        </ul>
                    </div>
                    <?php endif; ?>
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

                    <div class="hw-global-nav__mobile-group">
                        <p class="hw-global-nav__mobile-group-label"><?php esc_html_e('Social', 'default'); ?></p>
                        <ul>
                            <?php foreach ($social_items as $item) :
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
                        <?php if (function_exists('hw_premium_nav_enabled') && hw_premium_nav_enabled()) : ?>
                        <li>
                            <a class="hw-global-nav__mobile-link<?php echo hw_global_nav_is_active('/premium/', 'premium') ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['premium']); ?>">
                                <?php esc_html_e('Premium', 'default'); ?>
                            </a>
                        </li>
                        <?php endif; ?>
                        <?php if ($logged_in) : ?>
                        <li>
                            <a class="hw-global-nav__mobile-link<?php echo hw_global_nav_is_active('/wallet/', 'wallet') ? ' is-active' : ''; ?>" href="<?php echo esc_url(isset($urls['wallet']) ? $urls['wallet'] : home_url('/wallet/')); ?>">
                                <?php esc_html_e('Wallet', 'default'); ?>
                            </a>
                        </li>
                        <?php endif; ?>
                        <?php if (!$logged_in) : ?>
                        <li>
                            <a class="hw-global-nav__mobile-link hw-global-nav__mobile-link--write" href="<?php echo esc_url($write_url); ?>">
                                <?php echo hw_global_nav_icon('quill', 'hw-global-nav__icon'); ?>
                                <?php esc_html_e('Write', 'default'); ?>
                            </a>
                        </li>
                        <?php endif; ?>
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

        <?php
        $phone_social_url = function_exists('hw_feed_page_url') ? hw_feed_page_url() : home_url('/social/');
        $phone_home_on = hw_global_nav_is_active('/', '');
        $phone_explore_on = hw_global_nav_is_active('/explore/', 'explore');
        $phone_social_on = hw_global_nav_is_active('/social/', 'social')
            || hw_global_nav_is_active('/communities/', 'communities')
            || hw_global_nav_is_active('/messages/', 'messages')
            || hw_global_nav_is_active('/notifications/', 'notifications');
        $phone_studio_url = $logged_in ? $studio_nav_url : $write_url;
        $phone_studio_on = hw_global_nav_is_active('/studio/', 'studio') || hw_global_nav_is_active('/creator-onboarding/', 'creator-onboarding');
        $phone_more_items = [
            ['label' => __('Collections', 'default'), 'url' => $urls['collections'], 'path' => '/collections/', 'slug' => 'collections', 'icon' => 'layers'],
            ['label' => __('Job Board', 'default'), 'url' => $urls['job_board'], 'path' => '/job-board/', 'slug' => 'job-board', 'icon' => 'pin'],
            ['label' => __('Weekly Prompts', 'default'), 'url' => $urls['contests'], 'path' => '/writing-arena/', 'slug' => 'contests', 'icon' => 'quill'],
            ['label' => __('Guidebook', 'default'), 'url' => $urls['guidebook'], 'path' => '/guidebook/', 'slug' => 'guidebook', 'icon' => 'book'],
            ['label' => __('Suggestions', 'default'), 'url' => $urls['suggestions'], 'path' => '/suggestions/', 'slug' => 'suggestions', 'icon' => 'comment'],
        ];
        $phone_more_on = false;
        foreach ($phone_more_items as $phone_more_item) {
            if (hw_global_nav_is_active($phone_more_item['path'], $phone_more_item['slug'])) {
                $phone_more_on = true;
                break;
            }
        }
        ?>
        <nav class="hw-phone-tabbar" data-hw-phone-tabbar aria-label="<?php esc_attr_e('Primary', 'default'); ?>">
            <?php
            /*
             * Slight ease from flat plate into circular well around Studio.
             * Circle does the curvature; slopes stay short (no shoulder humps).
             */
            ?>
            <svg class="hw-phone-tabbar__hump" viewBox="0 0 72 38" aria-hidden="true" focusable="false">
                <path fill="currentColor" d="M0 38V34H3C9.4 34 10.8 27 11.3 22A26 26 0 0 1 60.7 22C61.2 27 62.6 34 69 34H72V38H0Z"/>
            </svg>
            <a class="hw-phone-tab<?php echo $phone_home_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['home']); ?>" <?php echo $phone_home_on ? 'aria-current="page"' : ''; ?>>
                <?php echo hw_global_nav_icon('home', 'hw-phone-tab__icon'); ?>
                <span><?php esc_html_e('Home', 'default'); ?></span>
            </a>
            <a class="hw-phone-tab<?php echo $phone_explore_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['explore']); ?>" <?php echo $phone_explore_on ? 'aria-current="page"' : ''; ?>>
                <?php echo hw_global_nav_icon('compass', 'hw-phone-tab__icon'); ?>
                <span><?php esc_html_e('Explore', 'default'); ?></span>
            </a>
            <a class="hw-phone-tab hw-phone-tab--studio<?php echo $phone_studio_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($phone_studio_url); ?>" <?php echo $phone_studio_on ? 'aria-current="page"' : ''; ?> aria-label="<?php esc_attr_e('Studio', 'default'); ?>">
                <span class="hw-phone-tab__studio-well" aria-hidden="true"></span>
                <span class="hw-phone-tab__studio-orb" aria-hidden="true">
                    <?php echo hw_global_nav_icon('quill', 'hw-phone-tab__icon hw-phone-tab__icon--studio'); ?>
                </span>
                <span><?php esc_html_e('Studio', 'default'); ?></span>
            </a>
            <a class="hw-phone-tab<?php echo $phone_social_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($phone_social_url); ?>" <?php echo $phone_social_on ? 'aria-current="page"' : ''; ?>>
                <?php echo hw_global_nav_icon('users', 'hw-phone-tab__icon'); ?>
                <span><?php esc_html_e('Social', 'default'); ?></span>
                <?php if ($dm_count > 0) : ?>
                    <span class="hw-phone-tab__badge" aria-label="<?php echo esc_attr(sprintf(_n('%d unread message', '%d unread messages', $dm_count, 'default'), $dm_count)); ?>"><?php echo esc_html($dm_count > 9 ? '9+' : (string) $dm_count); ?></span>
                <?php endif; ?>
            </a>
            <button type="button" class="hw-phone-tab<?php echo $phone_more_on ? ' is-active' : ''; ?>" data-hw-phone-more-toggle aria-expanded="false" aria-controls="hw-phone-more">
                <?php echo hw_global_nav_icon('more', 'hw-phone-tab__icon'); ?>
                <span><?php esc_html_e('More', 'default'); ?></span>
            </button>
        </nav>

        <div id="hw-phone-more" class="hw-phone-more" data-hw-phone-more hidden>
            <div class="hw-phone-more__backdrop" data-hw-phone-more-close tabindex="-1" aria-hidden="true"></div>
            <div class="hw-phone-more__sheet" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('More', 'default'); ?>">
                <div class="hw-phone-more__head">
                    <strong><?php esc_html_e('More', 'default'); ?></strong>
                    <button type="button" class="hw-phone-more__close" data-hw-phone-more-close aria-label="<?php esc_attr_e('Close', 'default'); ?>">
                        <?php echo hw_global_nav_icon('close', 'hw-global-nav__icon'); ?>
                    </button>
                </div>
                <ul class="hw-phone-more__list">
                    <?php foreach ($phone_more_items as $phone_more_item) :
                        $phone_item_on = hw_global_nav_is_active($phone_more_item['path'], $phone_more_item['slug']);
                        ?>
                        <li>
                            <a class="hw-phone-more__link<?php echo $phone_item_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($phone_more_item['url']); ?>" <?php echo $phone_item_on ? 'aria-current="page"' : ''; ?>>
                                <?php echo hw_global_nav_icon($phone_more_item['icon'], 'hw-phone-more__icon'); ?>
                                <span><?php echo esc_html($phone_more_item['label']); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>

            </div>
        </div>
    </header>
    <?php
}
add_action('kadence_before_header', 'hw_render_global_nav', 5);
