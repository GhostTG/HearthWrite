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
if (!function_exists('hw_prime_page_urls_by_slugs')) {
    /**
     * Batch-prime published top-level page lookup cache for hw_get_page_url_by_path().
     *
     * @param string[] $slugs
     * @param bool     $reset Internal test helper to clear static cache.
     * @return array<string,WP_Post|false>
     */
    function hw_prime_page_urls_by_slugs(array $slugs = [], $reset = false) {
        static $by_slug = [];
        if ($reset) {
            $by_slug = [];
            return $by_slug;
        }
        $missing = [];
        foreach ($slugs as $slug) {
            $s = trim((string) $slug, '/');
            if ($s === '' || strpos($s, '/') !== false || array_key_exists($s, $by_slug)) {
                continue;
            }
            $missing[$s] = true;
        }
        if (!empty($missing)) {
            $want = array_keys($missing);
            foreach ($want as $s) {
                $by_slug[$s] = false;
            }
            $pages = get_posts([
                'post_type' => 'page',
                'post_status' => 'publish',
                'post_parent' => 0,
                'post_name__in' => $want,
                'posts_per_page' => count($want),
                'no_found_rows' => true,
                'update_post_term_cache' => false,
                'update_post_meta_cache' => false,
            ]);
            foreach ((array) $pages as $p) {
                if ($p instanceof WP_Post && !empty($p->post_name)) {
                    $by_slug[(string) $p->post_name] = $p;
                }
            }
        }
        return $by_slug;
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
        static $url_cache = [];
        $path = trim((string) $path, '/');
        if ($path === '') {
            return home_url('/');
        }
        $cache_key = $path . '|' . (string) $fallback;
        if (isset($url_cache[$cache_key])) {
            return $url_cache[$cache_key];
        }
        $legacy_paths = [];
        if ($path === 'collections') {
            $legacy_paths = apply_filters('hw_get_page_url_legacy_paths', ['forums'], $path);
        }
        $candidates = array_merge([$path], array_map('strval', (array) $legacy_paths));
        $primed = hw_prime_page_urls_by_slugs([]);
        foreach ($candidates as $candidate) {
            $candidate = trim($candidate, '/');
            if ($candidate === '') {
                continue;
            }
            if (strpos($candidate, '/') === false && array_key_exists($candidate, $primed)) {
                $page = $primed[$candidate];
            } else {
                $page = get_page_by_path($candidate, OBJECT, 'page');
            }
            if ($page instanceof WP_Post && $page->post_status === 'publish') {
                $url = (string) get_permalink($page);
                $url_cache[$cache_key] = $url;
                return $url;
            }
        }
        $fallback_path = '/' . trim((string) $fallback, '/') . '/';
        $url = (string) home_url($fallback_path);
        $url_cache[$cache_key] = $url;
        return $url;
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
            'founding_authors' => ['path' => 'founding-authors', 'fallback' => '/founding-authors/'],
            'affiliates' => ['path' => 'affiliates', 'fallback' => '/affiliates/'],
            'cosmetics' => ['path' => 'cosmetics', 'fallback' => '/cosmetics/'],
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

        $prime_slugs = ['forums', 'quest-board'];
        foreach ($page_map as $cfg) {
            $prime_slugs[] = $cfg['path'];
        }
        hw_prime_page_urls_by_slugs($prime_slugs);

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
            return $urls['founding_authors'];
        }
        if (hw_user_is_creator()) {
            $stories = get_posts([
                'post_type' => 'story',
                'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
                'author' => get_current_user_id(),
                'posts_per_page' => 1,
                'fields' => 'ids',
                'no_found_rows' => true,
            ]);
            return !empty($stories) ? $urls['studio'] : $create_story_url;
        }
        return $urls['creator_onboarding'];
    }
}
if (!defined('HW_GLOBAL_NAV_BADGE_CACHE_TTL')) {
    define('HW_GLOBAL_NAV_BADGE_CACHE_TTL', 30);
}
if (!function_exists('hw_global_nav_badge_cache_key')) {
    /**
     * Per-user cache key for global nav unread badge counts.
     *
     * @param int    $user_id
     * @param string $scope   'notifications'|'dm'
     * @return string
     */
    function hw_global_nav_badge_cache_key($user_id, $scope) {
        $scope = sanitize_key((string) $scope);
        return 'hw_nav_' . $scope . '_u_' . absint($user_id);
    }
}
if (!function_exists('hw_global_nav_invalidate_badge_cache')) {
    /**
     * Immediately clear cached unread badge count(s) for a user.
     *
     * @param int    $user_id
     * @param string $scope   'all'|'notifications'|'dm'
     */
    function hw_global_nav_invalidate_badge_cache($user_id, $scope = 'all') {
        $user_id = absint($user_id);
        if ($user_id <= 0) {
            return;
        }
        $scopes = ($scope === 'notifications' || $scope === 'dm') ? [$scope] : ['notifications', 'dm'];
        foreach ($scopes as $s) {
            $key = hw_global_nav_badge_cache_key($user_id, $s);
            wp_cache_delete($key, 'hw_global_nav');
            delete_transient($key);
        }
    }
}
if (!function_exists('hw_global_nav_invalidate_dm_cache')) {
    /**
     * Lightweight helper callable from DM writes/reads to invalidate a user's DM badge cache.
     *
     * @param int $user_id
     */
    function hw_global_nav_invalidate_dm_cache($user_id) {
        hw_global_nav_invalidate_badge_cache($user_id, 'dm');
    }
}
if (!function_exists('hw_global_nav_notification_count')) {
    /**
     * Unread notifications — short-TTL (30s) per-user cached count for global nav.
     *
     * @param int $user_id
     * @return int
     */
    function hw_global_nav_notification_count($user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0) {
            return 0;
        }
        $cache_key = hw_global_nav_badge_cache_key($user_id, 'notifications');
        $found = false;
        $cached = wp_cache_get($cache_key, 'hw_global_nav', false, $found);
        if ($found) {
            return max(0, (int) $cached);
        }
        $transient = get_transient($cache_key);
        if ($transient !== false) {
            $count = max(0, (int) $transient);
            wp_cache_set($cache_key, $count, 'hw_global_nav', HW_GLOBAL_NAV_BADGE_CACHE_TTL);
            return $count;
        }
        $count = max(0, (int) apply_filters('hw_global_nav_notification_count', 0, $user_id));
        set_transient($cache_key, $count, HW_GLOBAL_NAV_BADGE_CACHE_TTL);
        wp_cache_set($cache_key, $count, 'hw_global_nav', HW_GLOBAL_NAV_BADGE_CACHE_TTL);
        return $count;
    }
}
if (!function_exists('hw_global_nav_dm_unread_count_cached')) {
    /**
     * Unread DM badge count — short-TTL (30s) per-user cached count for global nav.
     *
     * @param int $user_id
     * @return int
     */
    function hw_global_nav_dm_unread_count_cached($user_id = 0) {
        $user_id = $user_id > 0 ? (int) $user_id : get_current_user_id();
        if ($user_id <= 0 || !function_exists('hw_global_nav_dm_unread_count')) {
            return 0;
        }
        $cache_key = hw_global_nav_badge_cache_key($user_id, 'dm');
        $found = false;
        $cached = wp_cache_get($cache_key, 'hw_global_nav', false, $found);
        if ($found) {
            return max(0, (int) $cached);
        }
        $transient = get_transient($cache_key);
        if ($transient !== false) {
            $count = max(0, (int) $transient);
            wp_cache_set($cache_key, $count, 'hw_global_nav', HW_GLOBAL_NAV_BADGE_CACHE_TTL);
            return $count;
        }
        $count = max(0, (int) hw_global_nav_dm_unread_count($user_id));
        set_transient($cache_key, $count, HW_GLOBAL_NAV_BADGE_CACHE_TTL);
        wp_cache_set($cache_key, $count, 'hw_global_nav', HW_GLOBAL_NAV_BADGE_CACHE_TTL);
        return $count;
    }
}
add_action('wp_ajax_hw_dm_mark_read', static function () {
    $uid = get_current_user_id();
    if ($uid > 0) {
        hw_global_nav_invalidate_dm_cache($uid);
    }
}, 5);
add_action('wp_ajax_hw_dm_messages', static function () {
    $uid = get_current_user_id();
    if ($uid > 0) {
        hw_global_nav_invalidate_dm_cache($uid);
    }
}, 5);
add_filter('rest_post_dispatch', static function ($result, $server, $request) {
    unset($server);
    if ($request instanceof WP_REST_Request && $request->get_route() === '/hw-social/v1/messages') {
        $uid = get_current_user_id();
        if ($uid > 0) {
            hw_global_nav_invalidate_dm_cache($uid);
        }
    }
    return $result;
}, 10, 3);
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
        $request = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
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
        $urls = hw_global_nav_urls();
        $search_url = isset($args['search_url']) ? (string) $args['search_url'] : ($urls['explore'] ?? home_url('/explore/'));
        $input_id   = isset($args['input_id']) ? (string) $args['input_id'] : 'hw-global-nav-search-input';
        $preview_id = isset($args['preview_id']) ? (string) $args['preview_id'] : 'hw-global-nav-search-preview';
        ob_start();
        ?>
        <form
            class="wnav-search-form"
            role="search"
            action="<?php echo esc_url($search_url); ?>"
            method="get"
            data-hw-nav-search-inline
            data-hw-nav-search-wrap
        >
            <label class="wnav-q">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16.5 20.5 21"/></svg>
                <span class="screen-reader-text" for="<?php echo esc_attr($input_id); ?>"><?php esc_html_e('Search stories and authors', 'default'); ?></span>
                <input
                    id="<?php echo esc_attr($input_id); ?>"
                    type="text"
                    role="searchbox"
                    name="search"
                    data-hw-nav-search-input
                    placeholder="<?php esc_attr_e('Search', 'default'); ?>"
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                    enterkeyhint="search"
                    aria-autocomplete="list"
                    aria-controls="<?php echo esc_attr($preview_id); ?>"
                    aria-expanded="false"
                />
                <div
                    class="wnav-flyout"
                    role="listbox"
                    aria-label="<?php esc_attr_e('Search suggestions', 'default'); ?>"
                    hidden
                >
                    <div class="wnav-flyout-lip" aria-hidden="true"></div>
                    <div
                        id="<?php echo esc_attr($preview_id); ?>"
                        class="wnav-flyout-body"
                        data-hw-nav-search-preview
                    ></div>
                </div>
            </label>
        </form>
        <?php
        return ob_get_clean();
    }
}
if (!function_exists('hw_global_nav_monogram')) {
    /**
     * Two-letter monogram from a display name.
     *
     * @param string $name Display name.
     */
    function hw_global_nav_monogram(string $name): string {
        $name = trim($name);
        if ($name === '') {
            return '??';
        }
        $parts = preg_split('/\s+/', $name);
        if (count($parts) >= 2) {
            $first = function_exists('mb_substr') ? mb_substr($parts[0], 0, 1) : substr($parts[0], 0, 1);
            $last = function_exists('mb_substr') ? mb_substr($parts[count($parts) - 1], 0, 1) : substr($parts[count($parts) - 1], 0, 1);
            return strtoupper($first . $last);
        }
        return strtoupper(function_exists('mb_substr') ? mb_substr($name, 0, 2) : substr($name, 0, 2));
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
        $icons = function_exists('kchw_hw_resolve_php_path')
            ? kchw_hw_resolve_php_path('HearthWriteIconsPack.php')
            : __DIR__ . '/HearthWriteIconsPack.php';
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

    if (function_exists('hw_enqueue_design_tokens')) {
        hw_enqueue_design_tokens();
    }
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
        ['kchw-hw-design-tokens', 'kchw-hw-frontend-tokens', 'kchw-hw-fonts', 'hw-reader-palettes'],
        $css_ver
    );
    $glue_rel = 'CSS/HearthWriteGlobalNav-glue.css';
    $glue_uri = function_exists('kchw_hw_child_asset_uri')
        ? kchw_hw_child_asset_uri($glue_rel)
        : get_stylesheet_directory_uri() . '/' . $glue_rel;
    $glue_ver = function_exists('kchw_hw_child_asset_ver')
        ? kchw_hw_child_asset_ver($glue_rel)
        : '1.0.0';
    wp_enqueue_style('kchw-hw-global-nav-glue', $glue_uri, ['kchw-hw-global-nav'], $glue_ver);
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
        'searchUrl' => $urls['explore'],
        'exploreUrl' => $urls['explore'],
        'searchParam' => 'search',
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
    $query = sanitize_text_field((string) $query);
    $base = hw_global_nav_urls()['explore'] ?? home_url('/explore/');
    return add_query_arg('search', $query, $base);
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

if (!function_exists('hw_communities_visible')) {
    /**
     * Hide Communities nav & public hub until the community is large enough.
     * Re-enable by defining HW_COMMUNITIES_VISIBLE as true or filtering 'hw_communities_visible'.
     */
    function hw_communities_visible() {
        $default = defined('HW_COMMUNITIES_VISIBLE') ? (bool) HW_COMMUNITIES_VISIBLE : false;
        return (bool) apply_filters('hw_communities_visible', $default);
    }
}

add_action('template_redirect', static function () {
    if (is_admin() || hw_communities_visible() || current_user_can('manage_options')) {
        return;
    }
    $is_comm = (function_exists('hw_communities_is_page') && hw_communities_is_page())
        || hw_global_nav_is_active('/communities/', 'communities');
    if ($is_comm) {
        wp_safe_redirect(home_url('/explore/'), 302);
        exit;
    }
}, 5);

function hw_render_global_nav() {
    if (!hw_global_nav_should_render()) {
        return;
    }
    $urls = hw_global_nav_urls();
    $user_id = get_current_user_id();
    $logged_in = $user_id > 0;
    $notif_count = hw_global_nav_notification_count($user_id);
    $dm_count = hw_global_nav_dm_unread_count_cached($user_id);
    $write_url = hw_global_nav_write_url();
    $studio_nav_url = hw_global_nav_studio_url();
    $nav_display_mode = (function_exists('hw_profile_display_mode_get') && $user_id > 0)
        ? hw_profile_display_mode_get($user_id)
        : 'reader';

    $social_items = [];
    if (hw_communities_visible()) {
        $social_items[] = ['label' => __('Communities', 'default'), 'path' => '/communities/', 'slug' => 'communities', 'url' => $urls['communities']];
    }
    $social_items[] = ['label' => __('Jobs Board', 'default'), 'path' => '/job-board/', 'slug' => 'job-board', 'url' => $urls['job_board']];
    $social_active = hw_global_nav_any_active($social_items) || hw_global_nav_is_active('/social/', 'social');

    $more_items = [
        ['label' => __('Weekly Prompts', 'default'), 'path' => '/writing-arena/', 'slug' => 'contests', 'url' => $urls['contests']],
        ['label' => __('Guidebook', 'default'), 'path' => '/guidebook/', 'slug' => 'guidebook', 'url' => $urls['guidebook']],
        ['label' => __('Founding Authors', 'default'), 'path' => '/founding-authors/', 'slug' => 'founding-authors', 'url' => $urls['founding_authors']],
        ['label' => __('Affiliates', 'default'), 'path' => '/affiliates/', 'slug' => 'affiliates', 'url' => $urls['affiliates']],
        ['label' => __('Suggestions', 'default'), 'path' => '/suggestions/', 'slug' => 'suggestions', 'url' => $urls['suggestions']],
    ];
    $more_active = hw_global_nav_any_active($more_items) || hw_global_nav_is_active('/premium/', 'premium');

    $display_name = $logged_in ? wp_get_current_user()->display_name : __('Guest', 'default');
    $role_label = hw_global_nav_user_role_label($user_id);
    $monogram = hw_global_nav_monogram($display_name);
    $profile_url = $logged_in ? $urls['profile'] : $urls['login'];

    $theme_scheme = function_exists('hw_ui_scheme_current') ? hw_ui_scheme_current() : 'dark';
    $theme_dark = $theme_scheme !== 'light';
    $theme_cookie_path = defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/';

    $home_on = hw_global_nav_is_active('/', '');
    $explore_on = hw_global_nav_is_active('/explore/', 'explore');
    $collections_on = hw_global_nav_is_active('/collections/', 'collections');
    $library_on = hw_global_nav_is_active('/library/', 'library');
    $shop_on = hw_global_nav_is_active('/cosmetics/', 'cosmetics');

    $switch_class = $theme_dark ? 'wnav-switch is-night' : 'wnav-switch is-day';
    ?>
    <header class="wnav wnav--c hw-site-header" data-hw-global-nav role="banner">
        <div class="wnav-bar">
            <div class="wnav-top" aria-hidden="true"></div>
            <div class="wnav-face" aria-hidden="true"></div>
            <div class="wnav-inner">
                <button
                    type="button"
                    class="wnav-menu-btn"
                    data-hw-nav-menu-toggle
                    aria-expanded="false"
                    aria-label="<?php esc_attr_e('Open menu', 'default'); ?>"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 7h14M5 12h14M5 17h14"/></svg>
                </button>
                <a class="wnav-logo" href="<?php echo esc_url($urls['home']); ?>" aria-label="<?php esc_attr_e('HearthWrite home', 'default'); ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><defs><linearGradient id="hw-nav-lg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--hw-rp-b1)"/><stop offset="1" stop-color="var(--hw-rp-b2)"/></linearGradient></defs><path fill="url(#hw-nav-lg)" d="M12 2c.8 4 6 6.2 6 11.6A6 6 0 0 1 12 19.6a6 6 0 0 1-6-6c0-2.8 1.6-4.2 2.8-5.8.4 2 1.2 3 2.2 3.5C10.6 8 11 5 12 2z"/><path fill="none" stroke="url(#hw-nav-lg)" stroke-width="1.6" d="M4 21.5h16"/></svg>
                    HearthWrite
                </a>
                <nav class="wnav-nav" aria-label="<?php esc_attr_e('Primary', 'default'); ?>">
                    <a href="<?php echo esc_url($urls['explore']); ?>" class="<?php echo $explore_on ? 'on' : ''; ?>" <?php echo $explore_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Explore', 'default'); ?></a>
                    <a href="<?php echo esc_url($urls['collections']); ?>" class="<?php echo $collections_on ? 'on' : ''; ?>" <?php echo $collections_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Collections', 'default'); ?></a>
                    <a href="<?php echo esc_url($urls['library']); ?>" class="<?php echo $library_on ? 'on' : ''; ?>" <?php echo $library_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Library', 'default'); ?></a>
                    <a href="<?php echo esc_url($urls['cosmetics']); ?>" class="<?php echo $shop_on ? 'on' : ''; ?>" <?php echo $shop_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Shop', 'default'); ?></a>
                    <?php if (hw_communities_visible()) : ?>
                    <div class="wnav-item" data-hw-nav-menu data-hw-nav-menu-mode="toggle">
                        <a
                            href="#social"
                            class="has-menu<?php echo $social_active ? ' on' : ''; ?>"
                            data-hw-nav-menu-trigger
                            aria-expanded="false"
                            aria-haspopup="true"
                        ><?php esc_html_e('Social', 'default'); ?><svg class="caret" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="8" cy="8" r="6.6"/><path d="M5.6 7l2.4 2.4L10.4 7"/></svg></a>
                        <div class="wnav-flyout" data-hw-nav-menu-panel role="menu" aria-label="<?php esc_attr_e('Social', 'default'); ?>" hidden>
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <?php foreach ($social_items as $item) :
                                    $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                    $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                    ?>
                                    <a href="<?php echo esc_url($item_url); ?>" role="menuitem" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php else :
                        $job_board_on = hw_global_nav_is_active('/job-board/', 'job-board');
                        ?>
                        <a href="<?php echo esc_url($urls['job_board']); ?>" class="<?php echo $job_board_on ? 'on' : ''; ?>" <?php echo $job_board_on ? 'aria-current="page"' : ''; ?>><?php esc_html_e('Jobs Board', 'default'); ?></a>
                    <?php endif; ?>
                    <div class="wnav-item" data-hw-nav-menu data-hw-nav-menu-mode="toggle">
                        <a
                            href="#more"
                            class="has-menu<?php echo $more_active ? ' on' : ''; ?>"
                            data-hw-nav-menu-trigger
                            aria-expanded="false"
                            aria-haspopup="true"
                        ><?php esc_html_e('More', 'default'); ?><svg class="caret" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="8" cy="8" r="6.6"/><path d="M5.6 7l2.4 2.4L10.4 7"/></svg></a>
                        <div class="wnav-flyout" data-hw-nav-menu-panel role="menu" aria-label="<?php esc_attr_e('More', 'default'); ?>" hidden>
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <?php foreach ($more_items as $item) :
                                    $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                    $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                    ?>
                                    <a href="<?php echo esc_url($item_url); ?>" role="menuitem" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                                <?php endforeach; ?>
                                <div class="wnav-flyout-rule" role="separator"></div>
                                <?php if (function_exists('hw_premium_nav_enabled') && hw_premium_nav_enabled()) : ?>
                                    <a href="<?php echo esc_url($urls['premium']); ?>" role="menuitem"><?php esc_html_e('Premium', 'default'); ?></a>
                                <?php else : ?>
                                    <a href="<?php echo esc_url($urls['premium']); ?>" role="menuitem" class="soon"><?php esc_html_e('Premium (Soon)', 'default'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </nav>
                <div class="wnav-tools">
                    <?php
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hw_global_nav_render_search_shell() escapes all dynamic values internally.
                    echo hw_global_nav_render_search_shell([
                        'search_url' => $urls['explore'],
                        'input_id'   => 'hw-global-nav-search-input',
                        'preview_id' => 'hw-global-nav-search-preview',
                    ]);
                    ?>
                    <a class="btn write" href="<?php echo esc_url($write_url); ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 20l1-4L16 5l3 3L8 19z"/><path d="M14 7l3 3"/></svg>
                        <?php esc_html_e('Write', 'default'); ?>
                    </a>
                    <button
                        type="button"
                        class="<?php echo esc_attr($switch_class); ?>"
                        data-hw-wnav-switch
                        role="switch"
                        aria-checked="<?php echo $theme_dark ? 'true' : 'false'; ?>"
                        aria-label="<?php echo esc_attr($theme_dark ? __('Dark mode', 'default') : __('Light mode', 'default')); ?>"
                        title="<?php echo esc_attr($theme_dark ? __('Dark mode', 'default') : __('Light mode', 'default')); ?>"
                        data-auth="<?php echo $logged_in ? 'user' : 'guest'; ?>"
                        data-cookie-path="<?php echo esc_attr($theme_cookie_path); ?>"
                    >
                        <span class="wnav-switch-ico sun" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3.25"/><path d="M12 3.2v1.8M12 19v1.8M3.2 12h1.8M19 12h1.8M5.6 5.6l1.3 1.3M17.1 17.1l1.3 1.3M5.6 18.4l1.3-1.3M17.1 6.9l1.3-1.3"/></svg></span>
                        <span class="wnav-switch-ico moon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15.3 4.4a7.7 7.7 0 1 0 4.3 10.7 6 6 0 0 1-4.3-10.7z"/></svg></span>
                        <i class="wnav-switch-knob" aria-hidden="true"></i>
                    </button>
                    <?php if ($logged_in) : ?>
                    <div class="wnav-notif">
                        <button
                            type="button"
                            class="wnav-ib bell<?php echo $notif_count > 0 ? ' has-unread' : ''; ?>"
                            data-hw-nav-notif-toggle
                            aria-expanded="false"
                            aria-controls="hw-global-nav-notif-menu"
                            aria-label="<?php esc_attr_e('Notifications', 'default'); ?>"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="M6 9.5a6 6 0 1 1 12 0c0 4 1.2 5.2 1.8 6H4.2C4.8 14.7 6 13.5 6 9.5Z"/><path d="M10 18.5a2 2 0 0 0 4 0"/></svg>
                            <i aria-hidden="true"></i>
                        </button>
                        <div
                            id="hw-global-nav-notif-menu"
                            class="wnav-flyout wnav-flyout--notif"
                            data-hw-nav-notif-menu
                            role="dialog"
                            aria-label="<?php esc_attr_e('Recent notifications', 'default'); ?>"
                            hidden
                        >
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <div class="hw-global-nav__notif-head">
                                    <div class="hw-global-nav__notif-heading">
                                        <span class="hw-global-nav__notif-title"><?php esc_html_e('Notifications', 'default'); ?></span>
                                        <?php if ($notif_count > 0) : ?>
                                            <span class="hw-global-nav__notif-unread" data-hw-nav-notif-unread>
                                                <span aria-hidden="true"><?php echo esc_html(number_format_i18n($notif_count)); ?></span>
                                                <span class="screen-reader-text"><?php echo esc_html(sprintf(_n('%d unread', '%d unread', $notif_count, 'default'), $notif_count)); ?></span>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <button type="button" class="hw-global-nav__notif-mark-all" data-hw-nav-notif-mark-all<?php echo $notif_count <= 0 ? ' hidden' : ''; ?>><?php esc_html_e('Mark all read', 'default'); ?></button>
                                </div>
                                <?php
                                $recent_notifs = function_exists('hw_notifications_list_recent')
                                    ? hw_notifications_list_recent($user_id, 8)
                                    : [];
                                ?>
                                <div class="hw-global-nav__notif-well">
                                    <?php if (!$recent_notifs) : ?>
                                        <div class="hw-global-nav__notif-empty">
                                            <span class="hw-global-nav__notif-empty-ico" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M6 9.5a6 6 0 1 1 12 0c0 4 1.2 5.2 1.8 6H4.2C4.8 14.7 6 13.5 6 9.5Z"/><path d="M10 18.5a2 2 0 0 0 4 0"/></svg>
                                            </span>
                                            <span class="hw-global-nav__notif-empty-title"><?php esc_html_e('No notifications yet', 'default'); ?></span>
                                        </div>
                                    <?php else : ?>
                                        <ul class="hw-global-nav__notif-list" role="list">
                                            <?php foreach ($recent_notifs as $notif_row) :
                                                $summary = function_exists('hw_notifications_nav_item_summary')
                                                    ? hw_notifications_nav_item_summary($notif_row)
                                                    : null;
                                                if (!$summary) {
                                                    continue;
                                                }
                                                $item_url = esc_url($summary['url']);
                                                $cover_url = esc_url($summary['cover_url']);
                                                ?>
                                                <li class="hw-global-nav__notif-item<?php echo !empty($summary['unread']) ? ' is-unread' : ''; ?>">
                                                    <?php if ($item_url !== '') : ?>
                                                        <a class="hw-global-nav__notif-row" href="<?php echo $item_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>">
                                                    <?php else : ?>
                                                        <div class="hw-global-nav__notif-row">
                                                    <?php endif; ?>
                                                        <span class="hw-global-nav__notif-dot" aria-hidden="true"></span>
                                                        <span class="hw-global-nav__notif-media" aria-hidden="true">
                                                            <?php if ($cover_url !== '') : ?>
                                                                <span class="hw-global-nav__notif-cover"><img src="<?php echo $cover_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>" alt="" width="30" height="45" loading="lazy" decoding="async"></span>
                                                            <?php else : ?>
                                                                <span class="hw-global-nav__notif-ico"><?php echo function_exists('hw_icon') ? hw_icon($summary['icon']) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted icon renderer. ?></span>
                                                            <?php endif; ?>
                                                        </span>
                                                        <span class="hw-global-nav__notif-copy">
                                                            <span class="hw-global-nav__notif-meta">
                                                                <span class="hw-global-nav__notif-kind"><?php echo esc_html($summary['kind']); ?></span>
                                                                <?php if ($summary['time_label'] !== '') : ?>
                                                                    <time class="hw-global-nav__notif-time" datetime="<?php echo esc_attr(mysql2date('c', $notif_row['created_at'], false)); ?>"><?php echo esc_html($summary['time_label']); ?></time>
                                                                <?php endif; ?>
                                                            </span>
                                                            <strong class="hw-global-nav__notif-item-title"><?php echo esc_html($summary['title']); ?></strong>
                                                            <?php if ($summary['detail'] !== '' && $summary['detail'] !== $summary['title']) : ?>
                                                                <span class="hw-global-nav__notif-detail"><?php echo esc_html($summary['detail']); ?></span>
                                                            <?php endif; ?>
                                                        </span>
                                                    <?php if ($item_url !== '') : ?>
                                                        </a>
                                                    <?php else : ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                                <div class="hw-global-nav__notif-foot">
                                    <a class="hw-global-nav__notif-view-all" href="<?php echo esc_url($urls['notifications']); ?>">
                                        <span><?php esc_html_e('View all notifications', 'default'); ?></span>
                                        <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 8h9M8.5 4l4 4-4 4"/></svg>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if (!$logged_in) : ?>
                    <div class="wnav-auth-guest">
                        <a class="wnav-auth-link" href="<?php echo esc_url($urls['login']); ?>"><?php esc_html_e('Log in', 'default'); ?></a>
                        <a class="wnav-auth-cta" href="<?php echo esc_url($urls['register']); ?>"><?php esc_html_e('Sign up', 'default'); ?></a>
                    </div>
                    <?php else : ?>
                    <?php
                    $nav_uid = get_current_user_id();
                    $nav_avatar_url = ($nav_uid > 0) ? (string) get_avatar_url($nav_uid, ['size' => 72]) : '';
                    $nav_frame_html = ($nav_uid > 0 && function_exists('hw_cosmetics_render_frame')) ? hw_cosmetics_render_frame($nav_uid) : '';
                    $nav_av_classes = 'wnav-av'
                        . ($nav_avatar_url !== '' ? ' has-avatar' : '')
                        . ($nav_frame_html !== '' ? ' has-cosmetic-frame' : '');
                    $nav_acc_ava_classes = 'wnav-acc-ava'
                        . ($nav_avatar_url !== '' ? ' has-avatar' : '')
                        . ($nav_frame_html !== '' ? ' has-cosmetic-frame' : '');
                    ?>
                    <div class="wnav-account">
                        <button
                            type="button"
                            class="<?php echo esc_attr($nav_av_classes); ?>"
                            data-hw-nav-account-toggle
                            data-hw-nav-account-menu="hw-global-nav-account-menu"
                            <?php echo $logged_in ? '' : ' data-hw-phone-login="' . esc_url($urls['login']) . '"'; ?>
                            aria-expanded="false"
                            aria-controls="hw-global-nav-account-menu"
                            aria-label="<?php echo esc_attr($logged_in ? __('Open account menu', 'default') : __('Sign in', 'default')); ?>"
                        >
                            <?php if ($nav_avatar_url !== '') : ?>
                                <span class="wnav-av__in"><img src="<?php echo esc_url($nav_avatar_url); ?>" alt="" width="36" height="36" loading="eager" decoding="async" /></span>
                                <?php echo $nav_frame_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            <?php else : ?>
                                <?php echo esc_html($monogram); ?>
                            <?php endif; ?>
                        </button>
                        <div id="hw-global-nav-account-menu" class="wnav-flyout" data-hw-nav-account-menu role="menu" aria-label="<?php esc_attr_e('Account', 'default'); ?>" hidden>
                            <div class="wnav-flyout-lip" aria-hidden="true"></div>
                            <div class="wnav-flyout-body">
                                <div class="wnav-acc-head">
                                    <span class="<?php echo esc_attr($nav_acc_ava_classes); ?>" aria-hidden="true">
                                        <?php if ($nav_avatar_url !== '') : ?>
                                            <span class="wnav-av__in"><img src="<?php echo esc_url($nav_avatar_url); ?>" alt="" width="44" height="44" loading="lazy" decoding="async" /></span>
                                            <?php echo $nav_frame_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                        <?php else : ?>
                                            <?php echo esc_html($monogram); ?>
                                        <?php endif; ?>
                                    </span>
                                    <div>
                                        <span class="wnav-acc-name"><?php echo esc_html($display_name); ?></span>
                                        <span class="wnav-acc-role"><?php echo esc_html($role_label); ?></span>
                                        <?php if ($logged_in) : ?>
                                            <a class="wnav-acc-profile" href="<?php echo esc_url($profile_url); ?>"><?php esc_html_e('view full profile', 'default'); ?></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($logged_in) : ?>
                                    <div class="wnav-mode" data-hw-nav-mode-switch data-mode="<?php echo esc_attr($nav_display_mode); ?>" role="group" aria-label="<?php esc_attr_e('Profile display', 'default'); ?>">
                                        <button type="button" class="<?php echo $nav_display_mode === 'reader' ? 'is-on' : ''; ?>" data-hw-nav-mode="reader" aria-pressed="<?php echo $nav_display_mode === 'reader' ? 'true' : 'false'; ?>"><?php esc_html_e('Reader', 'default'); ?></button>
                                        <button type="button" class="<?php echo $nav_display_mode === 'author' ? 'is-on' : ''; ?>" data-hw-nav-mode="author" aria-pressed="<?php echo $nav_display_mode === 'author' ? 'true' : 'false'; ?>"><?php esc_html_e('Author', 'default'); ?></button>
                                    </div>
                                <?php endif; ?>
                                <a class="wnav-acc-link" href="<?php echo esc_url(isset($urls['wallet']) ? $urls['wallet'] : home_url('/wallet/')); ?>" role="menuitem"><span><strong><?php esc_html_e('Wallet', 'default'); ?></strong><small><?php esc_html_e('Embers, Wisps & payouts', 'default'); ?></small></span></a>
                                <a class="wnav-acc-link" href="<?php echo esc_url($urls['settings']); ?>" role="menuitem"><span><strong><?php esc_html_e('Settings', 'default'); ?></strong><small><?php esc_html_e('Account, privacy & preferences', 'default'); ?></small></span></a>
                                <a class="wnav-acc-link" href="<?php echo esc_url($urls['library']); ?>" role="menuitem"><span><strong><?php esc_html_e('Library', 'default'); ?></strong><small><?php esc_html_e('Your stories, collections & history', 'default'); ?></small></span></a>
                                <div class="wnav-flyout-rule" role="separator"></div>
                                <a class="wnav-acc-link" href="<?php echo esc_url($urls['appearance']); ?>" role="menuitem"><span><strong><?php esc_html_e('Appearance', 'default'); ?></strong><small><?php esc_html_e('Theme while you are logged in', 'default'); ?></small></span></a>
                                <?php if ($logged_in) : ?>
                                    <a class="wnav-acc-link" href="<?php echo esc_url($studio_nav_url); ?>" role="menuitem"><span><strong><?php esc_html_e('Writing Studio', 'default'); ?></strong><small><?php esc_html_e('Create, manage & grow your stories', 'default'); ?></small></span></a>
                                <?php endif; ?>
                                <div class="wnav-flyout-rule" role="separator"></div>
                                <?php if ($logged_in) : ?>
                                    <a class="wnav-acc-foot" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>" role="menuitem"><?php esc_html_e('Log out', 'default'); ?></a>
                                <?php else : ?>
                                    <a class="wnav-acc-foot" href="<?php echo esc_url($urls['login']); ?>" role="menuitem"><?php esc_html_e('Sign in', 'default'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="wnav-sheet" data-hw-nav-mobile hidden>
                <div class="wnav-sheet-backdrop" data-hw-nav-mobile-close tabindex="-1" aria-hidden="true"></div>
                <div class="wnav-sheet-panel" role="dialog" aria-modal="true" tabindex="-1" aria-label="<?php esc_attr_e('Site menu', 'default'); ?>">
                    <div class="wnav-flyout-lip" aria-hidden="true"></div>
                    <div class="wnav-sheet-body">
                        <div class="wnav-sheet-head">
                            HearthWrite
                            <button type="button" class="wnav-sheet-close" data-hw-nav-mobile-close aria-label="<?php esc_attr_e('Close menu', 'default'); ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                        </div>
                        <nav class="wnav-sheet-nav" aria-label="<?php esc_attr_e('Site menu', 'default'); ?>">
                            <a href="<?php echo esc_url($urls['explore']); ?>" class="<?php echo $explore_on ? 'on' : ''; ?>"><?php esc_html_e('Explore', 'default'); ?></a>
                            <a href="<?php echo esc_url($urls['collections']); ?>" class="<?php echo $collections_on ? 'on' : ''; ?>"><?php esc_html_e('Collections', 'default'); ?></a>
                            <a href="<?php echo esc_url($urls['library']); ?>" class="<?php echo $library_on ? 'on' : ''; ?>"><?php esc_html_e('Library', 'default'); ?></a>
                            <a href="<?php echo esc_url($urls['cosmetics']); ?>" class="<?php echo $shop_on ? 'on' : ''; ?>"><?php esc_html_e('Shop', 'default'); ?></a>
                            <a href="<?php echo esc_url($write_url); ?>"><?php esc_html_e('Write', 'default'); ?></a>
                            <div class="wnav-flyout-rule"></div>
                            <?php foreach ($social_items as $item) :
                                $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                ?>
                                <a href="<?php echo esc_url($item_url); ?>" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                            <?php endforeach; ?>
                            <div class="wnav-flyout-rule"></div>
                            <?php foreach ($more_items as $item) :
                                $active = hw_global_nav_is_active($item['path'], $item['slug']);
                                $item_url = !empty($item['url']) ? $item['url'] : home_url($item['path']);
                                ?>
                                <a href="<?php echo esc_url($item_url); ?>" class="<?php echo $active ? 'on' : ''; ?>"><?php echo esc_html($item['label']); ?></a>
                            <?php endforeach; ?>
                            <?php if (function_exists('hw_premium_nav_enabled') && hw_premium_nav_enabled()) : ?>
                                <a href="<?php echo esc_url($urls['premium']); ?>"><?php esc_html_e('Premium', 'default'); ?></a>
                            <?php else : ?>
                                <a href="<?php echo esc_url($urls['premium']); ?>" class="soon"><?php esc_html_e('Premium (Soon)', 'default'); ?></a>
                            <?php endif; ?>
                        </nav>
                        <?php if ($logged_in) : ?>
                            <a class="wnav-sheet-account" href="<?php echo esc_url($profile_url); ?>">
                                <span class="wnav-acc-ava" aria-hidden="true"><?php echo esc_html($monogram); ?></span>
                                <span><?php echo esc_html($display_name); ?><small><?php echo esc_html($role_label); ?></small></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        $phone_social_url = function_exists('hw_feed_page_url') ? hw_feed_page_url() : home_url('/social/');
        $phone_home_on = $home_on;
        $phone_explore_on = $explore_on;
        $phone_library_on = $library_on;
        $phone_social_on = hw_global_nav_is_active('/social/', 'social')
            || hw_global_nav_is_active('/communities/', 'communities')
            || hw_global_nav_is_active('/messages/', 'messages')
            || hw_global_nav_is_active('/notifications/', 'notifications');
        $phone_studio_url = $logged_in ? $studio_nav_url : $write_url;
        $phone_more_items = [
            ['label' => __('Writing Studio', 'default'), 'url' => $phone_studio_url, 'path' => '/studio/', 'slug' => 'studio', 'icon' => 'quill'],
            ['label' => __('Collections', 'default'), 'url' => $urls['collections'], 'path' => '/collections/', 'slug' => 'collections', 'icon' => 'layers'],
            ['label' => __('Shop', 'default'), 'url' => $urls['cosmetics'], 'path' => '/cosmetics/', 'slug' => 'cosmetics', 'icon' => 'sparkles'],
            ['label' => __('Weekly Prompts', 'default'), 'url' => $urls['contests'], 'path' => '/writing-arena/', 'slug' => 'contests', 'icon' => 'quill'],
            ['label' => __('Jobs Board', 'default'), 'url' => $urls['job_board'], 'path' => '/job-board/', 'slug' => 'job-board', 'icon' => 'pin'],
            ['label' => __('Guidebook', 'default'), 'url' => $urls['guidebook'], 'path' => '/guidebook/', 'slug' => 'guidebook', 'icon' => 'book'],
            ['label' => __('Suggestions', 'default'), 'url' => $urls['suggestions'], 'path' => '/suggestions/', 'slug' => 'suggestions', 'icon' => 'comment'],
        ];
        $phone_more_on = hw_global_nav_any_active($phone_more_items)
            || hw_global_nav_is_active('/creator-onboarding/', 'creator-onboarding');
        ?>
    </header>
    <?php
        /*
         * Phone tabbar must sit outside `.wnav` so header transforms never trap
         * position:fixed descendants. Flush 5-tab bar: Home, Explore, Library, Social, More.
         */
    ?>
    <nav class="hw-phone-tabbar" data-hw-phone-tabbar aria-label="<?php esc_attr_e('Primary', 'default'); ?>">
        <a class="hw-phone-tab<?php echo $phone_home_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['home']); ?>" <?php echo $phone_home_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('home', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Home', 'default'); ?></span>
        </a>
        <a class="hw-phone-tab<?php echo $phone_explore_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['explore']); ?>" <?php echo $phone_explore_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('compass', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Explore', 'default'); ?></span>
        </a>
        <a class="hw-phone-tab<?php echo $phone_library_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($urls['library']); ?>" <?php echo $phone_library_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('book', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Library', 'default'); ?></span>
        </a>
        <a class="hw-phone-tab<?php echo $phone_social_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($phone_social_url); ?>" <?php echo $phone_social_on ? 'aria-current="page"' : ''; ?>>
            <?php echo hw_global_nav_icon('users', 'hw-phone-tab__icon'); ?>
            <span><?php esc_html_e('Social', 'default'); ?></span>
            <?php if ($dm_count > 0) : ?>
                <span class="hw-phone-tab__badge"><?php echo esc_html($dm_count > 9 ? '9+' : (string) $dm_count); ?></span>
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
                <button type="button" class="hw-phone-more__close" data-hw-phone-more-close aria-label="<?php esc_attr_e('Close', 'default'); ?>"><?php echo hw_global_nav_icon('close', 'hw-global-nav__icon'); ?></button>
            </div>
            <div class="hw-phone-more__theme-bar">
                <button
                    type="button"
                    class="hw-phone-more__theme-btn"
                    data-hw-phone-theme-toggle
                    aria-pressed="<?php echo $theme_dark ? 'true' : 'false'; ?>"
                >
                    <span class="hw-phone-more__theme-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15.3 4.4a7.7 7.7 0 1 0 4.3 10.7 6 6 0 0 1-4.3-10.7z"/></svg>
                    </span>
                    <span data-hw-phone-theme-label><?php echo esc_html($theme_dark ? __('Switch to Light theme', 'default') : __('Switch to Dark theme', 'default')); ?></span>
                </button>
            </div>
            <ul class="hw-phone-more__list">
                <?php foreach ($phone_more_items as $phone_more_item) :
                    $phone_item_on = hw_global_nav_is_active($phone_more_item['path'], $phone_more_item['slug']);
                    ?>
                    <li>
                        <a class="hw-phone-more__link<?php echo $phone_item_on ? ' is-active' : ''; ?>" href="<?php echo esc_url($phone_more_item['url']); ?>">
                            <?php echo hw_global_nav_icon($phone_more_item['icon'], 'hw-phone-more__icon'); ?>
                            <span><?php echo esc_html($phone_more_item['label']); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php
}
add_action('kadence_before_header', 'hw_render_global_nav', 5);
