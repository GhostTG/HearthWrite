<?php
if (!defined('ABSPATH')) exit;

/**
 * HearthWrite PHP: choose ONE loader (WPCode snippets OR child-theme PHP), never both for the same functions.
 *
 * Steady-state (recommended): define in wp-config.php:
 *   define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', true);
 * then deactivate WPCode snippets that paste duplicate HearthWrite PHP.
 *
 * Default `false` = allow WPCode to own overlapping symbols; fallbacks below still load
 * missing modules from kadence-child/PHP/ when WPCode is absent or eval failed.
 *
 * Canonical order when flag is true:
 *   Icons → Core → Ratings → Discussion → Story Hero → Tracking → Metrics
 * Always from child: Global Nav, Auth gate (branded login URL filters must
 * run on every request). Author Dashboard, Settings hub, RPG profile,
 * Arena/Job Board hub UI, progression medals, story/chapter HTML, and
 * first-class social v2 are lazy-loaded (see kchw_hw_load_* /
 * hw_*_load_render in this file).
 *
 * See docs/backend-platform.md
 */
if (!defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP')) {
    define('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP', false);
}

/**
 * Load the declarative PHP module manifest (maps HearthWrite*.php => relative path under PHP/).
 */
if (!function_exists('kchw_hw_resolve_php_path')) {
    $kchw_hw_manifest = trailingslashit(get_stylesheet_directory()) . 'PHP' . DIRECTORY_SEPARATOR . 'manifest.php';
    if (is_readable($kchw_hw_manifest)) {
        require_once $kchw_hw_manifest;
    }
}

/**
 * Require a PHP module from kadence-child/PHP/ once, resolving through manifest.php.
 */
function kchw_hw_require_child_php(string $basename): bool {
    if (function_exists('kchw_hw_resolve_php_path')) {
        $path = kchw_hw_resolve_php_path($basename);
    } else {
        $basename = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $basename), DIRECTORY_SEPARATOR);
        $path = trailingslashit(get_stylesheet_directory()) . 'PHP' . DIRECTORY_SEPARATOR . $basename;
    }
    if (!is_readable($path)) {
        return false;
    }
    require_once $path;
    return true;
}

if (!function_exists('kchw_hw_request_relative_path')) {
    /**
     * Normalized request path relative to WordPress home_url('/'), with leading and trailing slash.
     * Returns '' when REQUEST_URI is unavailable.
     */
    function kchw_hw_request_relative_path(): string {
        static $memo_uri = null;
        static $memo_path = '';
        $raw_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '';
        if ($memo_uri === $raw_uri) {
            return $memo_path;
        }
        $memo_uri = $raw_uri;
        $uri = $raw_uri;
        if ($uri === '') {
            $memo_path = '';
            return '';
        }
        $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
        if ($path === '') {
            $memo_path = '';
            return '';
        }
        $home_path = function_exists('home_url')
            ? (string) (wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/')
            : '/';
        $home_path = '/' . trim($home_path, '/');
        if ($home_path !== '/' && str_starts_with(strtolower($path), strtolower($home_path))) {
            $rest = substr($path, strlen($home_path));
            if ($rest === '' || $rest[0] === '/') {
                $path = $rest === '' ? '/' : $rest;
            }
        }
        $trimmed = trim($path, '/');
        $memo_path = $trimmed === '' ? '/' : '/' . $trimmed . '/';
        return $memo_path;
    }
}

if (!function_exists('kchw_hw_can_lazy_skip_frontend_modules')) {
    /**
     * True only on normal front-end GET/HEAD HTML page requests where schema is current
     * and the request cannot be admin, AJAX, REST, cron, CLI, search, preview, or raw ID query.
     */
    function kchw_hw_can_lazy_skip_frontend_modules(): bool {
        if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
            return false;
        }
        if (defined('WP_CLI') && WP_CLI) {
            return false;
        }
        if (function_exists('is_admin') && is_admin()) {
            return false;
        }
        if ((function_exists('wp_doing_ajax') && wp_doing_ajax()) || (defined('DOING_AJAX') && DOING_AJAX)) {
            return false;
        }
        if ((function_exists('wp_doing_cron') && wp_doing_cron()) || (defined('DOING_CRON') && constant('DOING_CRON'))) {
            return false;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return false;
        }
        if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) {
            return false;
        }
        // During an unmigrated DB or schema version bump, load eagerly so every installer runs.
        if (!function_exists('hw_schema_is_current') || !hw_schema_is_current()) {
            return false;
        }
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : '';
        if ($method !== 'GET' && $method !== 'HEAD') {
            return false;
        }
        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        if ($uri === '') {
            return false;
        }
        $lower_uri = strtolower($uri);
        foreach (['admin-ajax.php', 'admin-post.php', 'wp-admin', 'wp-json', 'wp-cron.php', 'wp-login.php', 'xmlrpc.php', 'rest_route='] as $special) {
            if (str_contains($lower_uri, $special)) {
                return false;
            }
        }
        $query = (string) (wp_parse_url($uri, PHP_URL_QUERY) ?: '');
        if ($query !== '') {
            $params = [];
            parse_str($query, $params);
            foreach (['p', 'page_id', 'post_type', 'preview', 's', 'rest_route', 'hw_ads_mock', 'hw_guide', 'hw_weekly_prompt'] as $eager_param) {
                if (array_key_exists($eager_param, $params)) {
                    return false;
                }
            }
        }
        return true;
    }
}

if (!function_exists('kchw_hw_frontend_route_key')) {
    /**
     * Conservative allowlist of known HearthWrite front-end HTML routes.
     * Returns '' for any unknown/custom path so callers fall back to eager loading.
     */
    function kchw_hw_frontend_route_key(): string {
        static $memo_sig = null;
        static $memo_key = '';
        $sig = (isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '')
            . '|' . (isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_METHOD'])) : '')
            . '|' . (function_exists('hw_schema_is_current') && hw_schema_is_current() ? '1' : '0');
        if ($memo_sig === $sig) {
            return $memo_key;
        }
        $memo_sig = $sig;
        if (!kchw_hw_can_lazy_skip_frontend_modules()) {
            $memo_key = '';
            return '';
        }
        $path = strtolower(kchw_hw_request_relative_path());
        if ($path === '') {
            $memo_key = '';
            return '';
        }
        if ($path === '/') {
            $memo_key = 'home';
            return 'home';
        }
        $prefix_map = [
            '/explore/' => 'explore',
            '/collections/' => 'collections',
            '/rankings/' => 'rankings',
            '/story/' => 'story',
            '/chapter/' => 'chapter',
            '/library/' => 'library',
            '/communities/' => 'communities',
            '/social/' => 'communities',
            '/messages/' => 'messages',
            '/notifications/' => 'notifications',
            '/profile/' => 'profile',
            '/settings/' => 'settings',
            '/cosmetics/' => 'cosmetics',
            '/wallet/' => 'wallet',
            '/premium/' => 'premium',
            '/founding-authors/' => 'partner-pages',
            '/affiliates/' => 'partner-pages',
            '/studio/' => 'studio',
            '/write/' => 'studio',
            '/guidebook/' => 'guidebook',
            '/changelog/' => 'guidebook',
            '/help/' => 'guidebook',
            '/writing-arena/' => 'arena',
            '/job-board/' => 'quest-board',
            '/quest-board/' => 'quest-board',
            '/suggestions/' => 'suggestions',
            '/creator-onboarding/' => 'creator-onboarding',
            '/about/' => 'launch',
            '/guidelines/' => 'launch',
            '/originality/' => 'launch',
            '/contests/' => 'launch',
            '/for-authors/' => 'launch',
            '/creators/' => 'launch',
            '/how-rankings-work/' => 'launch',
            '/migrate-from-royal-road/' => 'launch',
            '/privacy/' => 'legal',
            '/terms/' => 'legal',
            '/login/' => 'auth',
            '/register/' => 'auth',
        ];
        foreach ($prefix_map as $prefix => $key) {
            if ($path === $prefix || str_starts_with($path, $prefix)) {
                $memo_key = $key;
                return $key;
            }
        }
        $memo_key = '';
        return '';
    }
}

if (!function_exists('kchw_hw_lightweight_api_route_key')) {
    /**
     * Conservative allowlist of public discovery GET REST routes and chapter tracking AJAX pings
     * that do not require heavy unrelated feature modules (Stripe, Guidebook, Cosmetics render/AJAX, etc.).
     * Returns '' for all other REST/AJAX/admin/cron/CLI requests so callers fall back to eager loading.
     */
    function kchw_hw_lightweight_api_route_key(): string {
        static $memo_sig = null;
        static $memo_key = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only route/action classification for lazy module skipping.
        $raw_action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash((string) $_REQUEST['action'])) : '';
        $sig = (isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '')
            . '|' . (isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_METHOD'])) : '')
            . '|' . $raw_action
            . '|' . (function_exists('hw_schema_is_current') && hw_schema_is_current() ? '1' : '0');
        if ($memo_sig === $sig) {
            return $memo_key;
        }
        $memo_sig = $sig;
        $memo_key = '';

        if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
            return '';
        }
        if (defined('WP_CLI') && WP_CLI) {
            return '';
        }
        if ((function_exists('wp_doing_cron') && wp_doing_cron()) || (defined('DOING_CRON') && constant('DOING_CRON'))) {
            return '';
        }
        if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) {
            return '';
        }
        if (!function_exists('hw_schema_is_current') || !hw_schema_is_current()) {
            return '';
        }

        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        if ($uri === '') {
            return '';
        }
        $lower_uri = strtolower($uri);

        // Tracking AJAX pings on admin-ajax.php.
        $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
            || (defined('DOING_AJAX') && DOING_AJAX)
            || str_contains($lower_uri, 'admin-ajax.php');
        if ($is_ajax) {
            $action = sanitize_key(wp_unslash($raw_action));
            if ($action === 'hw_track_chapter_open' || $action === 'hw_track_chapter_time') {
                $memo_key = 'ajax-tracking';
                return $memo_key;
            }
            if ($action === 'hw_track_scroll_milestone' || $action === 'hw_complete_chapter') {
                $memo_key = 'ajax-tracking-complete';
                return $memo_key;
            }
            return '';
        }

        if (function_exists('is_admin') && is_admin()) {
            return '';
        }
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : '';
        if ($method !== 'GET' && $method !== 'HEAD') {
            return '';
        }

        $rest_path = '';
        $rel_path = strtolower(kchw_hw_request_relative_path());
        if (str_starts_with($rel_path, '/wp-json/')) {
            $rest_path = '/' . trim(substr($rel_path, strlen('/wp-json')), '/');
        } elseif (str_contains($lower_uri, 'rest_route=')) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only REST route detection.
            $rr = isset($_GET['rest_route']) ? sanitize_text_field(wp_unslash((string) $_GET['rest_route'])) : '';
            if ($rr !== '') {
                $rest_path = '/' . trim(strtolower($rr), '/');
            }
        }
        if ($rest_path === '') {
            return '';
        }

        if ($rest_path === '/hw/v1/home' || $rest_path === '/hw/v1/home/spine') {
            $memo_key = 'rest-home';
            return $memo_key;
        }
        if ($rest_path === '/hw/v1/explore/stories' || $rest_path === '/hw/v1/explore/filters') {
            $memo_key = 'rest-explore';
            return $memo_key;
        }
        if ($rest_path === '/hw/v1/collections') {
            $memo_key = 'rest-collections';
            return $memo_key;
        }

        return '';
    }
}

if (!function_exists('kchw_hw_should_load_frontend_module')) {
    /**
     * Decide whether a domain-scoped module should load on the current request.
     *
     * Always returns true on admin/cron/CLI/POST/unmigrated-schema/unknown routes,
     * and on any known front-end HTML or lightweight API route present in $allowed_routes.
     *
     * @param list<string> $allowed_routes
     */
    function kchw_hw_should_load_frontend_module(array $allowed_routes): bool {
        $route = kchw_hw_frontend_route_key();
        if ($route !== '') {
            return in_array($route, $allowed_routes, true);
        }
        $api_route = kchw_hw_lightweight_api_route_key();
        if ($api_route !== '') {
            if (in_array($api_route, $allowed_routes, true)) {
                return true;
            }
            $api_aliases = [
                'rest-home' => 'home',
                'rest-explore' => 'explore',
                'rest-collections' => 'collections',
            ];
            return isset($api_aliases[$api_route]) && in_array($api_aliases[$api_route], $allowed_routes, true);
        }
        return true;
    }
}

// Head/footer watermarks (generator, oEmbed chrome, Kadence {theme-credit}).
// Register before other modules so kadence_theme_options_defaults is in place
// before Kadence caches defaults on wp_loaded.
if (!function_exists('hw_public_branding_register')) {
    kchw_hw_require_child_php('HearthWritePublicBranding.php');
}

// Cover palette math and cover-change hooks (P0-12). No page output.
// Nothing reads hw_cover_palette until a later slice stamps data-hw-palette="meta".
if (!function_exists('hw_cover_palette_compute')) {
    kchw_hw_require_child_php('HearthWriteCoverPalette.php');
}

// Fallback registration for the Pods-backed `story` / `chapter` post types.
// Loaded unconditionally so discovery, singular templates, and permalinks keep
// working on hosts where Pods is absent. No-op when Pods already registers them.
kchw_hw_require_child_php('HearthWritePostTypes.php');

/**
 * Canonical child-theme module list (order matters).
 *
 * @return list<array{file:string,guard:string}>
 */
function kchw_hw_canonical_php_modules(): array {
    return [
        // First, and outside the WPCode-guarded chain below: hw_log() is called
        // from CoreFoundation, Tracking1, and the monetization modules, each of
        // which has a load path that does not go through CoreSystems. A missing
        // logger must not be able to fatal a request.
        ['file' => 'HearthWriteObservability.php', 'guard' => 'hw_log'],
        ['file' => 'HearthWriteHelpers.php', 'guard' => 'hw_score_to_stored'],
        ['file' => 'HearthWriteIconsPack.php', 'guard' => 'hw_icon'],
        ['file' => 'HearthWriteCoreSystems.php', 'guard' => 'hw_table_name'],
        ['file' => 'HearthWriteRatings.php', 'guard' => 'hw_recalculate_story_ratings'],
        ['file' => 'HearthWriteChapterDiscussion.php', 'guard' => 'hw_ajax_get_chapter_comments'],
        ['file' => 'HearthWriteStoryStructure.php', 'guard' => 'hw_story_get_volumes'],
        ['file' => 'HearthWriteStoryHeroShortcode.php', 'guard' => 'hw_story_hero_shortcode'],
        ['file' => 'HearthWriteTracking1.php', 'guard' => 'hw_ajax_track_chapter_open'],
        ['file' => 'HearthWriteMetricsEngine.php', 'guard' => 'hw_calculate_story_metrics'],
        ['file' => 'HearthWriteStatsTaxonomy.php', 'guard' => 'hw_stats_public_summary'],
    ];
}

if (KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP && !defined('KCHW_HEARTHWRITE_PHP_BOOTSTRAPPED')) {
    define('KCHW_HEARTHWRITE_PHP_BOOTSTRAPPED', true);
    foreach (kchw_hw_canonical_php_modules() as $mod) {
        if (!function_exists($mod['guard'])) {
            kchw_hw_require_child_php($mod['file']);
        }
    }
}

// Chapter discussion tables + AJAX (comments, votes, emoji). No hero/icons — safe when WPCode owns Core.
if (!function_exists('hw_ajax_set_chapter_emoji_reaction')) {
    kchw_hw_require_child_php('HearthWriteChapterDiscussion.php');
}

/**
 * Chapter reader + story hero PHP from child theme when WPCode #433 is off or failed.
 * WPCode "everywhere" merges all PHP snippets into one eval(); the 148KB hero snippet often
 * fails silently — draft #433 and load here (tools/hw-wpcode-disable-433-enable-child.php).
 */
if (!function_exists('kchw_hw_bootstrap_hearthwrite_hero_php')) {
    function kchw_hw_bootstrap_hearthwrite_hero_php() {
        if (defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP) {
            return;
        }
        if (function_exists('hw_story_hero_shortcode') && function_exists('hw_chapter_word_count')) {
            return;
        }
        if (!function_exists('hw_story_get_volumes')) {
            kchw_hw_require_child_php('HearthWriteStoryStructure.php');
        }
        kchw_hw_require_child_php('HearthWriteStoryHeroShortcode.php');
    }
}
add_action('plugins_loaded', 'kchw_hw_bootstrap_hearthwrite_hero_php', 6);
add_action('after_setup_theme', 'kchw_hw_bootstrap_hearthwrite_hero_php', 1);

/**
 * Core Systems (homepage shortcode, tables, AJAX) from child when WPCode #432 is draft or eval fails.
 */
if (!function_exists('kchw_hw_bootstrap_hearthwrite_core_php')) {
    function kchw_hw_bootstrap_hearthwrite_core_php() {
        // Ahead of both early returns. WPCode may define hw_table_name, which
        // skips CoreSystems entirely, but the child's Tracking1 and
        // monetization modules still load and still call hw_log().
        if (!function_exists('hw_log')) {
            kchw_hw_require_child_php('HearthWriteObservability.php');
        }
        // GlobalNav (and search preview) need plain-title helpers even when WPCode
        // already defined hw_table_name and we skip the rest of CoreSystems.
        if (!function_exists('hw_plain_display_text')) {
            kchw_hw_require_child_php('HearthWriteHelpers.php');
        }

        if (defined('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP') && KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP) {
            return;
        }
        if (function_exists('hw_table_name')) {
            return;
        }
        if (!function_exists('hw_icon')) {
            kchw_hw_require_child_php('HearthWriteIconsPack.php');
        }
        if (!function_exists('hw_table_name')) {
            kchw_hw_require_child_php('HearthWriteCoreSystems.php');
        }
        if (!function_exists('hw_recalculate_story_ratings')) {
            kchw_hw_require_child_php('HearthWriteRatings.php');
        }
    }
}
add_action('plugins_loaded', 'kchw_hw_bootstrap_hearthwrite_core_php', 5);
add_action('after_setup_theme', 'kchw_hw_bootstrap_hearthwrite_core_php', 0);

/**
 * Chapter tracking (opens, milestones, state) from child when WPCode tracking snippet is absent.
 */
if (!function_exists('kchw_hw_bootstrap_hearthwrite_tracking_php')) {
    function kchw_hw_bootstrap_hearthwrite_tracking_php() {
        if (function_exists('hw_ajax_track_chapter_open')) {
            return;
        }
        kchw_hw_require_child_php('HearthWriteTracking1.php');
    }
}
add_action('plugins_loaded', 'kchw_hw_bootstrap_hearthwrite_tracking_php', 7);
add_action('after_setup_theme', 'kchw_hw_bootstrap_hearthwrite_tracking_php', 2);

// Stats presentation helpers (safe always — read-only meta).
if (!function_exists('hw_stats_public_summary')) {
    kchw_hw_require_child_php('HearthWriteStatsTaxonomy.php');
}

// Reader library shortcode + continue REST.
if (!function_exists('hw_library_shortcode')) {
    kchw_hw_require_child_php('HearthWriteLibrary.php');
}
if (!function_exists('hw_library_react_enabled')) {
    kchw_hw_require_child_php('HearthWriteLibraryReact.php');
}

// In-app notifications (+ optional chapter email).
if (!function_exists('hw_notifications_install')) {
    kchw_hw_require_child_php('HearthWriteNotifications.php');
}

// Member social graph + direct messages.
if (!function_exists('hw_social_graph_install')) {
    kchw_hw_require_child_php('HearthWriteSocialGraph.php');
}
if (!function_exists('hw_messages_install')) {
    kchw_hw_require_child_php('HearthWriteMessages.php');
}

// Support-link scaffold (no payment processor).
if (!function_exists('hw_story_support_url')) {
    kchw_hw_require_child_php('HearthWriteMonetizationScaffold.php');
}
if (!function_exists('hw_monetization_install_tables')) {
    kchw_hw_require_child_php('HearthWriteMonetizationLedger.php');
}
if (!function_exists('hw_monetization_fee_bps_ads')) {
    kchw_hw_require_child_php('HearthWriteMonetizationFees.php');
}
// After the ledger: the receiver uses hw_monetization_table(). REST webhook / schema only.
if (!function_exists('hw_payment_webhook_verify') && kchw_hw_should_load_frontend_module([])) {
    kchw_hw_require_child_php('HearthWritePaymentWebhooks.php');
}
// Stripe Checkout / Connect / webhook fulfillment (route-scoped on front-end GET; always on AJAX/REST/admin).
if (!function_exists('hw_stripe_api_request') && kchw_hw_should_load_frontend_module(['wallet', 'premium', 'studio', 'partner-pages'])) {
    kchw_hw_require_child_php('HearthWriteStripeCheckout.php');
}
// On-site Payment Element checkout (needs the Stripe helpers above).
if (function_exists('hw_stripe_api_request') && !function_exists('hw_checkout_ember_quote')) {
    kchw_hw_require_child_php('HearthWriteStripeElements.php');
kchw_hw_require_child_php('HearthWriteStripeElementsCreator.php');
}
// Self-serve Affiliates (?ref= attribution, signup attribution, Stripe commissions, AJAX & WP Admin).
// Always loaded so ?ref= works on any landing route and user_register / webhooks / admin always fire.
if (!function_exists('hw_affiliates_install')) {
    kchw_hw_require_child_php('HearthWriteAffiliates.php');
}
if (!function_exists('hw_external_ad_units')) {
    kchw_hw_require_child_php('HearthWriteExternalAds.php');
kchw_hw_require_child_php('HearthWriteChapterAdRevshare.php');
kchw_hw_require_child_php('HearthWritePremiumPerks.php');
kchw_hw_require_child_php('HearthWriteFoundingCohort.php');
kchw_hw_require_child_php('HearthWriteCreatorLastMile.php');
kchw_hw_require_child_php('HearthWriteCreatorLastMileUi.php');
}
if (defined('WP_DEBUG') && WP_DEBUG && !function_exists('hw_story_ads_mock_allowed') && kchw_hw_should_load_frontend_module(['story'])) {
    kchw_hw_require_child_php('HearthWriteStoryAdsMock.php');
}
if (!function_exists('hw_story_has_reader_atlas') && kchw_hw_should_load_frontend_module(['story'])) {
    kchw_hw_require_child_php('HearthWriteReaderAtlas.php');
}
if (defined('WP_DEBUG') && WP_DEBUG && !function_exists('hw_reader_ads_mock_allowed') && kchw_hw_should_load_frontend_module(['chapter'])) {
    kchw_hw_require_child_php('HearthWriteReaderAdsMock.php');
}
if (!function_exists('hw_progress_pct')) {
    kchw_hw_require_child_php('HearthWriteProgress.php');
}
if (!function_exists('hw_reader_prefs_get')) {
    kchw_hw_require_child_php('HearthWriteReaderPrefs.php');
}
if (!function_exists('hw_reader_dock_html')) {
    kchw_hw_require_child_php('HearthWriteReaderChrome.php');
}
if (!function_exists('hw_structured_data_print')) {
    kchw_hw_require_child_php('HearthWriteStructuredData.php');
}
if (!function_exists('hw_story_recs_install')) {
    kchw_hw_require_child_php('HearthWriteStoryRecs.php');
}
if (!function_exists('hw_coreads_get_for_story')) {
    kchw_hw_require_child_php('HearthWriteCoreads.php');
}
if (!function_exists('hw_chapter_digest_send_batch')) {
    kchw_hw_require_child_php('HearthWriteChapterDigest.php');
}
if (!function_exists('hw_author_memberships_install')) {
    kchw_hw_require_child_php('HearthWriteAdvanceChapters.php');
kchw_hw_require_child_php('HearthWriteArcDownloads.php');
kchw_hw_require_child_php('HearthWriteMembershipWidget.php');
}
if (!function_exists('hw_volume_stub_info')) {
    kchw_hw_require_child_php('HearthWriteStubbedVolumes.php');
}
if (!function_exists('hw_series_install')) {
    kchw_hw_require_child_php('HearthWriteSeries.php');
}
if (!function_exists('hw_collaborators_install')) {
    kchw_hw_require_child_php('HearthWriteCollaborators.php');
}
if (!function_exists('hw_beta_preview_install_tables')) {
    kchw_hw_require_child_php('HearthWriteBetaPreview.php');
}
if (!function_exists('hw_author_webhooks_install_tables')) {
    kchw_hw_require_child_php('HearthWriteAuthorWebhooks.php');
}
if (!function_exists('hw_cover_builder_palettes')) {
    kchw_hw_require_child_php('HearthWriteCoverBuilder.php');
}
kchw_hw_require_child_php('HearthWriteOfflinePwa.php');
if (!function_exists('hw_launch_pages_ensure') && kchw_hw_should_load_frontend_module(['launch'])) {
    kchw_hw_require_child_php('HearthWriteLaunchPages.php');
}
if (!function_exists('hw_legal_ensure_pages')) {
    kchw_hw_require_child_php('HearthWriteLegal.php');
}

// Story + genre communities (legacy boards). First-class social v2 is lazy below.
if (!function_exists('hw_community_install')) {
    kchw_hw_require_child_php('HearthWriteCommunity.php');
    kchw_hw_require_child_php('HearthWriteCommunityReputation.php');
    if (kchw_hw_should_load_frontend_module([])) {
        kchw_hw_require_child_php('HearthWriteCommunityAjax.php');
    }
}

if (!function_exists('hw_story_art_install')) {
    kchw_hw_require_child_php('HearthWriteStoryArt.php');
}

if (!function_exists('hw_moderation_install')) {
    kchw_hw_require_child_php('HearthWriteModeration.php');
}

// React island flags + shells — needed to skip PHP CSS on social hubs.
if (!function_exists('hw_communities_react_enabled')) {
    kchw_hw_require_child_php('HearthWriteSocialReact.php');
}

// Platform suggestions board (/suggestions/) — route-scoped on front-end GET.
if (!function_exists('hw_suggestions_shortcode') && kchw_hw_should_load_frontend_module(['suggestions', 'communities'])) {
    kchw_hw_require_child_php('HearthWriteSuggestions.php');
}

// Creator onboarding (/creator-onboarding/) — route-scoped on front-end GET.
if (!function_exists('hw_creator_onboarding_shortcode') && kchw_hw_should_load_frontend_module(['creator-onboarding'])) {
    kchw_hw_require_child_php('HearthWriteCreatorOnboarding.php');
}

// Dual-track RPG progression + profile (after Community so shortcode can take over).
if (!function_exists('hw_progression_install')) {
    kchw_hw_require_child_php('HearthWriteProgression.php');
}
if (!function_exists('hw_streak_touch')) {
    kchw_hw_require_child_php('HearthWriteStreaks.php');
}
if (!function_exists('hw_lds_install')) {
    kchw_hw_require_child_php('HearthWriteLdsStudies.php');
}
if (!function_exists('hw_studio_activities_install')) {
    kchw_hw_require_child_php('HearthWriteStudioActivities.php');
}
if (!function_exists('hw_reader_tier_from_xp')) {
    kchw_hw_require_child_php('HearthWriteReaderMilestones.php');
}
if (!function_exists('hw_author_tier_from_xp')) {
    kchw_hw_require_child_php('HearthWriteAuthorMilestones.php');
}
if (!function_exists('hw_progression_render_icon')) {
    kchw_hw_require_child_php('HearthWriteProgressionIcons.php');
}
if (!function_exists('hw_ui_theme_catalog')) {
    kchw_hw_require_child_php('HearthWriteUiTheme.php');
}
if (!function_exists('hw_cosmetic_packs_catalog')) {
    kchw_hw_require_child_php('HearthWriteCosmeticPacks.php');
}
if (!function_exists('hw_account_email_is_verified')) {
    kchw_hw_require_child_php('HearthWriteAccountSafety.php');
}
if (!function_exists('hw_profile_url_for_user')) {
    kchw_hw_require_child_php('HearthWriteProfileHelpers.php');
}
// Settings hub + RPG profile page modules: lazy-loaded below (studio pattern).

// Dual wallet: Wisps (soft) then Embers (hard) + Jobs escrow aliases.
if (!function_exists('hw_wisps_balance')) {
    kchw_hw_require_child_php('HearthWriteWisps.php');
}
if (!function_exists('hw_hearthcoin_balance')) {
    kchw_hw_require_child_php('HearthWriteHearthCoin.php');
}
if (!function_exists('hw_embers_balance')) {
    kchw_hw_require_child_php('HearthWriteEmbers.php');
}
if (!function_exists('hw_marketplace_install_tables')) {
    kchw_hw_require_child_php('HearthWriteMarketplace.php');
}
if (!function_exists('hw_cosmetics_install')) {
    kchw_hw_require_child_php('HearthWriteCosmetics.php');
kchw_hw_require_child_php('HearthWriteAuthorCosmetics.php');
}
if (!function_exists('hw_cosmetics_earn_evaluate')) {
    kchw_hw_require_child_php('HearthWriteCosmeticsEarn.php');
}
if (!function_exists('hw_cosmetics_loadout_snapshot') && kchw_hw_should_load_frontend_module(['cosmetics'])) {
    kchw_hw_require_child_php('HearthWriteCosmeticsLoadout.php');
}
if (!function_exists('hw_cosmetics_shortcode') && kchw_hw_should_load_frontend_module(['cosmetics'])) {
    kchw_hw_require_child_php('HearthWriteCosmeticsRender.php');
}
if (!function_exists('hw_cosmetics_ajax_require') && kchw_hw_should_load_frontend_module([])) {
    if (!function_exists('hw_cosmetics_loadout_snapshot')) {
        kchw_hw_require_child_php('HearthWriteCosmeticsLoadout.php');
    }
    kchw_hw_require_child_php('HearthWriteCosmeticsAjax.php');
}
if (!function_exists('hw_ad_campaign_placements')) {
    kchw_hw_require_child_php('HearthWriteAdCampaigns.php');
}
if (kchw_hw_should_load_frontend_module(['quest-board', 'ajax-tracking-complete'])) {
    if (!function_exists('hw_calling_standing_get')) {
        kchw_hw_require_child_php('HearthWriteCallingStanding.php');
    }
    if (!function_exists('hw_calling_store_install_tables')) {
        kchw_hw_require_child_php('HearthWriteCallingStore.php');
    }

    // Quest Board / Callings (Phase 1 platform callings — after Progression for XP).
    // Hub UI is lazy inside HearthWriteQuestBoard.php; quarantine + settle hooks stay loaded on AJAX/admin/REST/cron/CLI.
    if (!function_exists('hw_quest_board_url')) {
        kchw_hw_require_child_php('HearthWriteQuestBoard.php');
    }
}

// Weekly Prompts (after Progression for XP/badge grants).
// Hub UI / AJAX / admin are lazy inside HearthWriteArena.php; skipped on known non-prompt reading/discovery routes.
if (
    !function_exists('hw_arena_install_tables')
    && kchw_hw_should_load_frontend_module(['arena', 'home', 'rest-home', 'communities', 'profile', 'quest-board', 'guidebook', 'wallet', 'premium', 'cosmetics', 'launch', 'legal', 'rankings'])
) {
    kchw_hw_require_child_php('HearthWriteArena.php');
}

// Rankings helpers + /rankings/ → Collections redirect (board HTML not auto-loaded).
if (!function_exists('hw_rankings_shortcode')) {
    kchw_hw_require_child_php('HearthWriteRankings.php');
}

// Discovery SEO document titles (Rankings / Explore / Communities / Collections).
if (!function_exists('hw_seo_title_parts_filter')) {
    kchw_hw_require_child_php('HearthWriteSeoTitles.php');
}

// Sitewide feature discovery strip + contextual empty-state promos.
if (!function_exists('hw_feature_promo_render_strip')) {
    kchw_hw_require_child_php('HearthWriteFeaturePromo.php');
}

/**
 * Sitewide global navigation (always from child theme — independent of WPCode Core toggle).
 */
if (!function_exists('hw_render_global_nav')) {
    kchw_hw_require_child_php('HearthWriteGlobalNav.php');
}

if (!function_exists('hw_frontend_enqueue_island')) {
    kchw_hw_require_child_php('HearthWriteFrontendAssets.php');
}

if (!function_exists('hw_story_get_volumes')) {
    kchw_hw_require_child_php('HearthWriteStoryStructure.php');
}

/**
 * Author Dashboard shell (/studio/) — lazy-loaded (not parsed on every front request).
 *
 * Low-data visual mode: seeded dummy metrics for admin authors only (never written to DB).
 * Override in wp-config.php: define('HW_AUTHOR_DASHBOARD_LOW_DATA_MODE', true|false);
 */
if (!defined('HW_AUTHOR_DASHBOARD_LOW_DATA_MODE')) {
    define('HW_AUTHOR_DASHBOARD_LOW_DATA_MODE', defined('WP_DEBUG') && WP_DEBUG);
}

if (!function_exists('kchw_hw_load_author_dashboard')) {
    function kchw_hw_load_author_dashboard() {
        static $loaded = false;
        if ($loaded || function_exists('hw_author_dashboard_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWriteAuthorDashboard.php');
        if (function_exists('hw_progression_load_render')) {
            hw_progression_load_render();
        }
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_author_dashboard_ajax_should_load')) {
    function kchw_hw_author_dashboard_ajax_should_load($action) {
        $action = (string) $action;
        if ($action === '') {
            return false;
        }
        foreach (['hw_ad_', 'hw_cs_', 'hw_import_', 'hw_story_manager_'] as $prefix) {
            if (str_starts_with($action, $prefix)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('kchw_hw_author_dashboard_request_is_studio')) {
    function kchw_hw_author_dashboard_request_is_studio() {
        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
        if ($path === '') {
            return false;
        }
        $path = '/' . trim($path, '/') . '/';
        return (bool) preg_match('#/studio/#i', $path);
    }
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only AJAX action dispatch for lazy module loading; handler verifies nonce.
$kchw_ad_action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
if ($kchw_ad_action === '') {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- read-only AJAX action dispatch for lazy module loading; handler verifies nonce.
    $kchw_ad_action = isset($_POST['action']) ? sanitize_text_field(wp_unslash($_POST['action'])) : (isset($_GET['action']) ? sanitize_text_field(wp_unslash($_GET['action'])) : '');
}
$kchw_ad_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
    || (defined('DOING_AJAX') && DOING_AJAX)
    || (isset($_SERVER['REQUEST_URI']) && str_contains(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), 'admin-ajax.php'));
if (
    ($kchw_ad_ajax && kchw_hw_author_dashboard_ajax_should_load($kchw_ad_action))
    || kchw_hw_author_dashboard_request_is_studio()
) {
    kchw_hw_load_author_dashboard();
}

add_action('init', static function () {
    if (function_exists('hw_author_dashboard_shortcode')) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only AJAX action dispatch for lazy module loading; handler verifies nonce.
    $action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
    $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (defined('DOING_AJAX') && DOING_AJAX)
        || (isset($_SERVER['REQUEST_URI']) && str_contains(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), 'admin-ajax.php'));
    if ($is_ajax && kchw_hw_author_dashboard_ajax_should_load($action)) {
        kchw_hw_load_author_dashboard();
    }
}, 0);

add_action('rest_api_init', static function () {
    $route = '';
    if (isset($GLOBALS['wp']) && is_object($GLOBALS['wp']) && isset($GLOBALS['wp']->query_vars['rest_route'])) {
        $route = (string) $GLOBALS['wp']->query_vars['rest_route'];
    }
    if ($route === '' && isset($_SERVER['REQUEST_URI'])) {
        $route = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));
    }
    if ($route !== '' && str_contains($route, '/hearthwrite/v1/analytics')) {
        kchw_hw_load_author_dashboard();
    }
}, 1);

add_action('wp', static function () {
    if (function_exists('hw_author_dashboard_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    $content = (string) $post->post_content;
    if (
        $post->post_name === 'studio'
        || $post->post_name === 'write'
        || has_shortcode($content, 'hearthwrite_author_dashboard')
        || has_shortcode($content, 'hearthwrite_author_dashboard_stories')
        || has_shortcode($content, 'hearthwrite_story_focus')
    ) {
        kchw_hw_load_author_dashboard();
    }
}, 1);

if (!function_exists('kchw_hw_request_path_has_segment')) {
    function kchw_hw_request_path_has_segment($segment) {
        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = (string) (wp_parse_url($uri, PHP_URL_PATH) ?: '');
        if ($path === '') {
            return false;
        }
        $path = '/' . trim($path, '/') . '/';
        $segment = trim((string) $segment, '/');
        if ($segment === '') {
            return false;
        }
        return (bool) preg_match('#/' . preg_quote($segment, '#') . '/#i', $path);
    }
}

/**
 * First-class social v2 (communities/posts/feed REST + write AJAX).
 * Not parsed on Home / Explore / story boards. Flags stay in SocialReact.
 */
if (!function_exists('kchw_hw_load_social_v2')) {
    function kchw_hw_load_social_v2() {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        if (!function_exists('hw_social_v2_install')) {
            kchw_hw_require_child_php('HearthWriteSocialCore.php');
        }
        if (!function_exists('hw_social_post_create')) {
            kchw_hw_require_child_php('HearthWriteSocialPosts.php');
        }
        if (!function_exists('hw_social_ajax_require_login')) {
            kchw_hw_require_child_php('HearthWriteSocialApi.php');
        }
        // SocialCore installs itself on require; this is the fallback when the
        // module was already loaded before Schema existed on this request.
        if (did_action('init') && function_exists('hw_schema_run_installer_now')) {
            hw_schema_run_installer_now('hw_social_v2_install');
        }
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_social_v2_ajax_should_load')) {
    function kchw_hw_social_v2_ajax_should_load($action) {
        $action = (string) $action;
        if ($action === '' || str_starts_with($action, 'hw_social_follow')) {
            return false;
        }
        return str_starts_with($action, 'hw_social_');
    }
}

if (!function_exists('kchw_hw_social_v2_request_needs_load')) {
    function kchw_hw_social_v2_request_needs_load() {
        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        if ($uri !== '' && str_contains($uri, '/hw/v1/social')) {
            return true;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param for lazy module routing.
        $space = isset($_GET['hw_space']) ? sanitize_key((string) wp_unslash($_GET['hw_space'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param for lazy module routing.
        $space_id = isset($_GET['hw_space_id']) ? absint($_GET['hw_space_id']) : 0;
        if (in_array($space, ['story', 'genre'], true) && $space_id > 0) {
            return false;
        }
        return kchw_hw_request_path_has_segment('communities')
            || kchw_hw_request_path_has_segment('social');
    }
}

if (
    ($kchw_ad_ajax && kchw_hw_social_v2_ajax_should_load($kchw_ad_action))
    || kchw_hw_social_v2_request_needs_load()
) {
    kchw_hw_load_social_v2();
}

add_action('init', static function () {
    if (function_exists('hw_social_ajax_require_login')) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only AJAX action dispatch for lazy module loading; handler verifies nonce.
    $action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
    $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (defined('DOING_AJAX') && DOING_AJAX)
        || (isset($_SERVER['REQUEST_URI']) && str_contains(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), 'admin-ajax.php'));
    if ($is_ajax && kchw_hw_social_v2_ajax_should_load($action)) {
        kchw_hw_load_social_v2();
    }
}, 0);

add_action('rest_api_init', static function () {
    if (function_exists('hw_social_ajax_require_login')) {
        return;
    }
    $route = '';
    if (isset($GLOBALS['wp']) && is_object($GLOBALS['wp']) && isset($GLOBALS['wp']->query_vars['rest_route'])) {
        $route = (string) $GLOBALS['wp']->query_vars['rest_route'];
    }
    if ($route === '' && isset($_SERVER['REQUEST_URI'])) {
        $route = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));
    }
    if ($route !== '' && str_contains($route, '/hw/v1/social')) {
        kchw_hw_load_social_v2();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_social_ajax_require_login')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param for lazy module routing.
    $space = isset($_GET['hw_space']) ? sanitize_key((string) wp_unslash($_GET['hw_space'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param for lazy module routing.
    $space_id = isset($_GET['hw_space_id']) ? absint($_GET['hw_space_id']) : 0;
    if (in_array($space, ['story', 'genre'], true) && $space_id > 0) {
        return;
    }
    $content = (string) $post->post_content;
    if (
        $post->post_name === 'communities'
        || $post->post_name === 'social'
        || has_shortcode($content, 'hearthwrite_communities')
        || has_shortcode($content, 'hearthwrite_feed')
    ) {
        kchw_hw_load_social_v2();
    }
}, 1);

/**
 * Settings hub (/settings/) — lazy-loaded. Sitewide status/privacy/orphan
 * helpers stay in HearthWriteAccountSafety.php.
 */
if (!function_exists('kchw_hw_load_settings')) {
    function kchw_hw_load_settings() {
        static $loaded = false;
        if ($loaded || function_exists('hw_settings_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWriteSettings.php');
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_settings_ajax_should_load')) {
    function kchw_hw_settings_ajax_should_load($action) {
        $action = (string) $action;
        return $action !== '' && str_starts_with($action, 'hw_settings_');
    }
}

if (
    ($kchw_ad_ajax && kchw_hw_settings_ajax_should_load($kchw_ad_action))
    || kchw_hw_request_path_has_segment('settings')
) {
    kchw_hw_load_settings();
}

add_action('init', static function () {
    if (function_exists('hw_settings_shortcode')) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only AJAX action dispatch for lazy module loading; handler verifies nonce.
    $action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
    $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (defined('DOING_AJAX') && DOING_AJAX)
        || (isset($_SERVER['REQUEST_URI']) && str_contains(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), 'admin-ajax.php'));
    if ($is_ajax && kchw_hw_settings_ajax_should_load($action)) {
        kchw_hw_load_settings();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_settings_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    if ($post->post_name === 'settings' || has_shortcode((string) $post->post_content, 'hearthwrite_settings')) {
        kchw_hw_load_settings();
    }
}, 1);

/**
 * Auth gate — always loaded.
 *
 * login_url / register_url / lostpassword_url, the guest wp-login.php
 * redirect, and the post-register welcome banner have to run on Explore,
 * Messages, Arena, and the rest of the front. Styles and shortcode markup
 * still render only on /login/ and /register/.
 */
if (!function_exists('kchw_hw_load_auth')) {
    function kchw_hw_load_auth(): void {
        static $loaded = false;
        if ($loaded || function_exists('hw_auth_login_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWriteAuth.php');
        kchw_hw_require_child_php('HearthWriteAuthGoogle.php');
        $loaded = true;
    }
}

kchw_hw_load_auth();

/**
 * Wallet hub (/wallet/) — lazy-loaded.
 */
if (!function_exists('kchw_hw_load_wallet')) {
    function kchw_hw_load_wallet() {
        static $loaded = false;
        if ($loaded || function_exists('hw_wallet_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWriteWallet.php');
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_wallet_ajax_should_load')) {
    function kchw_hw_wallet_ajax_should_load($action) {
        $action = (string) $action;
        if ($action === '') {
            return false;
        }
        $wallet_actions = [
            'hw_create_embers_checkout',
            'hw_create_billing_portal',
            'hw_connect_onboard',
            'hw_connect_status',
            'hw_request_payout',
            'hw_wallet_ledger',
            'hw_refund_unspent_pack',
        ];
        return in_array($action, $wallet_actions, true) || str_starts_with($action, 'hw_wallet_');
    }
}

if (
    ($kchw_ad_ajax && kchw_hw_wallet_ajax_should_load($kchw_ad_action))
    || kchw_hw_request_path_has_segment('wallet')
) {
    kchw_hw_load_wallet();
}

add_action('init', static function () {
    if (function_exists('hw_wallet_shortcode')) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only AJAX action dispatch for lazy module loading; handler verifies nonce.
    $action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
    $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (defined('DOING_AJAX') && DOING_AJAX)
        || (isset($_SERVER['REQUEST_URI']) && str_contains(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), 'admin-ajax.php'));
    if ($is_ajax && kchw_hw_wallet_ajax_should_load($action)) {
        kchw_hw_load_wallet();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_wallet_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    if ($post->post_name === 'wallet' || has_shortcode((string) $post->post_content, 'hearthwrite_wallet')) {
        kchw_hw_load_wallet();
    }
}, 1);

/**
 * Premium marketing page (/premium/) — lazy-loaded.
 */
if (!function_exists('kchw_hw_load_premium')) {
    function kchw_hw_load_premium() {
        static $loaded = false;
        if ($loaded || function_exists('hw_premium_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWritePremium.php');
        $loaded = true;
    }
}

if (
    kchw_hw_request_path_has_segment('premium')
) {
    kchw_hw_load_premium();
}

add_action('wp', static function () {
    if (function_exists('hw_premium_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    if ($post->post_name === 'premium' || has_shortcode((string) $post->post_content, 'hearthwrite_premium')) {
        kchw_hw_load_premium();
    }
}, 1);

/**
 * Founding Authors (/founding-authors/) & Affiliates (/affiliates/) — lazy-loaded.
 */
if (!function_exists('kchw_hw_load_partner_pages')) {
    /** @return void */
    function kchw_hw_load_partner_pages() {
        static $loaded = false;
        if ($loaded || function_exists('hw_founding_authors_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWritePartnerPages.php');
        $loaded = true;
    }
}

if (
    is_admin()
    || kchw_hw_request_path_has_segment('founding-authors')
    || kchw_hw_request_path_has_segment('affiliates')
    || get_option('hw_partner_pages_v') !== 'hw-partner-pages-v1'
) {
    kchw_hw_load_partner_pages();
}

add_action('wp', static function () {
    if (function_exists('hw_founding_authors_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    $c = (string) $post->post_content;
    if (
        $post->post_name === 'founding-authors'
        || $post->post_name === 'affiliates'
        || has_shortcode($c, 'hearthwrite_founding_authors')
        || has_shortcode($c, 'hearthwrite_affiliates')
    ) {
        kchw_hw_load_partner_pages();
    }
}, 1);

/**
 * RPG profile page — lazy-loaded. URLs/avatars/nav titles stay in
 * HearthWriteProfileHelpers.php.
 */
if (!function_exists('kchw_hw_load_profile')) {
    function kchw_hw_load_profile() {
        static $loaded = false;
        if ($loaded || function_exists('hw_profile_rpg_shortcode')) {
            $loaded = true;
            return;
        }
        kchw_hw_require_child_php('HearthWriteProfile.php');
        kchw_hw_require_child_php('HearthWriteProfileRender.php');
        kchw_hw_require_child_php('HearthWriteProfileGenreOnboarding.php');
        kchw_hw_require_child_php('HearthWriteProfileAjax.php');
        kchw_hw_require_child_php('HearthWriteProfileBanner.php');
        kchw_hw_require_child_php('HearthWriteProfileHearth.php');
        if (function_exists('hw_progression_load_render')) {
            hw_progression_load_render();
        }
        $loaded = true;
    }
}

if (!function_exists('kchw_hw_profile_ajax_should_load')) {
    function kchw_hw_profile_ajax_should_load($action) {
        $action = (string) $action;
        if ($action === '') {
            return false;
        }
        if ($action === 'hw_save_reader_genres') {
            return true;
        }
        return str_starts_with($action, 'hw_profile_');
    }
}

if (
    ($kchw_ad_ajax && kchw_hw_profile_ajax_should_load($kchw_ad_action))
    || kchw_hw_request_path_has_segment('profile')
) {
    kchw_hw_load_profile();
}

add_action('init', static function () {
    if (function_exists('hw_profile_rpg_shortcode')) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only AJAX action dispatch for lazy module loading; handler verifies nonce.
    $action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';
    $is_ajax = (function_exists('wp_doing_ajax') && wp_doing_ajax())
        || (defined('DOING_AJAX') && constant('DOING_AJAX'))
        || (isset($_SERVER['REQUEST_URI']) && str_contains(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), 'admin-ajax.php'));
    if ($is_ajax && kchw_hw_profile_ajax_should_load($action)) {
        kchw_hw_load_profile();
    }
}, 0);

add_action('wp', static function () {
    if (function_exists('hw_profile_rpg_shortcode')) {
        return;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    if ($post->post_name === 'profile' || has_shortcode((string) $post->post_content, 'hearthwrite_profile')) {
        kchw_hw_load_profile();
    }
}, 1);

/**
 * Guidebook — CPT + URLs on guidebook/almanac/help routes; hub UI lazy via hw_guidebook_load_render().
 */
if (
    !function_exists('hw_guidebook_home_url')
    && kchw_hw_should_load_frontend_module(['guidebook', 'changelog', 'studio', 'settings', 'launch', 'arena', 'communities', 'premium', 'creator-onboarding', 'profile', 'explore'])
) {
    kchw_hw_require_child_php('HearthWriteGuidebook.php');
}

/**
 * Safety-net fallback on `wp` (priority 0) for route-scoped front-end modules.
 * Covers 404s under known route prefixes and any singular page carrying a domain shortcode.
 */
add_action('wp', static function () {
    if (is_admin() && !wp_doing_ajax()) {
        return;
    }
    if (is_404() && !function_exists('hw_launch_pages_ensure')) {
        kchw_hw_require_child_php('HearthWriteLaunchPages.php');
    }
    if (!is_singular()) {
        return;
    }
    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return;
    }
    $slug = (string) $post->post_name;
    $content = (string) $post->post_content;

    if (
        !function_exists('hw_creator_onboarding_shortcode')
        && ($slug === 'creator-onboarding' || has_shortcode($content, 'hearthwrite_creator_onboarding'))
    ) {
        kchw_hw_require_child_php('HearthWriteCreatorOnboarding.php');
    }
    if (
        !function_exists('hw_suggestions_shortcode')
        && ($slug === 'suggestions' || has_shortcode($content, 'hearthwrite_suggestions'))
    ) {
        kchw_hw_require_child_php('HearthWriteSuggestions.php');
    }
    if (
        !function_exists('hw_cosmetics_shortcode')
        && ($slug === 'cosmetics' || has_shortcode($content, 'hearthwrite_cosmetics'))
    ) {
        if (!function_exists('hw_cosmetics_loadout_snapshot')) {
            kchw_hw_require_child_php('HearthWriteCosmeticsLoadout.php');
        }
        kchw_hw_require_child_php('HearthWriteCosmeticsRender.php');
    }
    if (
        !function_exists('hw_launch_pages_ensure')
        && (in_array($slug, ['about', 'guidelines', 'originality'], true) || has_shortcode($content, 'hearthwrite_originality'))
    ) {
        kchw_hw_require_child_php('HearthWriteLaunchPages.php');
    }
    if (
        !function_exists('hw_quest_board_url')
        && (
            in_array($slug, ['job-board', 'quest-board'], true)
            || has_shortcode($content, 'hearthwrite_job_board')
            || has_shortcode($content, 'hearthwrite_quest_board')
            || has_shortcode($content, 'hearthwrite_callings')
        )
    ) {
        if (!function_exists('hw_calling_standing_get')) {
            kchw_hw_require_child_php('HearthWriteCallingStanding.php');
        }
        if (!function_exists('hw_calling_store_install_tables')) {
            kchw_hw_require_child_php('HearthWriteCallingStore.php');
        }
        kchw_hw_require_child_php('HearthWriteQuestBoard.php');
    }
    if (
        !function_exists('hw_arena_install_tables')
        && (
            $slug === 'writing-arena'
            || has_shortcode($content, 'hearthwrite_writing_arena')
            || has_shortcode($content, 'hearthwrite_weekly_prompt')
        )
    ) {
        kchw_hw_require_child_php('HearthWriteArena.php');
    }
    if (
        !function_exists('hw_guidebook_home_url')
        && ($slug === 'guidebook' || $slug === 'changelog' || has_shortcode($content, 'hearthwrite_guidebook') || has_shortcode($content, 'hearthwrite_changelog'))
    ) {
        kchw_hw_require_child_php('HearthWriteGuidebook.php');
    }
}, 0);

// WP-CLI platform commands (no-op when WP_CLI is absent).
if (defined('WP_CLI') && WP_CLI) {
    kchw_hw_require_child_php('HearthWriteInfraWpCli.php');
}

/**
 * Kadence boxed layout forces white .content-bg — unbox Hearthwrite shell pages.
 * Also stamps hw-hide-entry-title so the white page-title banner is suppressed.
 */
add_filter('body_class', static function ($classes) {
    if (is_admin()) {
        return $classes;
    }

    $unbox = false;
    $hide_title = false;

    if (is_404()) {
        $unbox = true;
        $classes[] = 'hw-error-page';
    }

    $hw_page_slugs = [
        'studio', 'explore', 'collections', 'library', 'notifications',
        'communities', 'profile', 'guidebook', 'changelog', 'rankings', 'contests', 'for-authors', 'writing-arena', 'quest-board', 'job-board',
        'creators', 'premium', 'wallet', 'cosmetics', 'creator-onboarding', 'settings', 'suggestions',
        'originality',
        'founding-authors',
        'affiliates',
    ];

    if (is_singular('page')) {
        $post = get_queried_object();
        if ($post instanceof WP_Post) {
            $content = (string) $post->post_content;
            $is_hw_shell = in_array($post->post_name, $hw_page_slugs, true)
                || has_shortcode($content, 'hearthwrite_author_dashboard')
                || has_shortcode($content, 'hearthwrite_collections')
                || has_shortcode($content, 'hearthwrite_homepage')
                || has_shortcode($content, 'hearthwrite_explore')
                || has_shortcode($content, 'hearthwrite_library')
                || has_shortcode($content, 'hearthwrite_notifications')
                || has_shortcode($content, 'hearthwrite_settings')
                || has_shortcode($content, 'hearthwrite_wallet')
                || has_shortcode($content, 'hearthwrite_cosmetics')
                || has_shortcode($content, 'hearthwrite_premium')
                || has_shortcode($content, 'hearthwrite_founding_authors')
                || has_shortcode($content, 'hearthwrite_affiliates')
                || has_shortcode($content, 'hearthwrite_communities')
                || has_shortcode($content, 'hearthwrite_suggestions')
                || has_shortcode($content, 'hearthwrite_rankings')
                || has_shortcode($content, 'hearthwrite_profile')
                || has_shortcode($content, 'hearthwrite_guidebook')
                || has_shortcode($content, 'hearthwrite_changelog')
                || has_shortcode($content, 'hearthwrite_writing_arena')
                || has_shortcode($content, 'hearthwrite_weekly_prompt')
                || has_shortcode($content, 'hearthwrite_quest_board')
                || has_shortcode($content, 'hearthwrite_job_board')
                || has_shortcode($content, 'hearthwrite_callings');

            if ($post->post_name === 'contests' || $post->post_name === 'for-authors') {
                $classes[] = 'hw-bare-page';
            }

            if ($is_hw_shell) {
                $unbox = true;
                $hide_title = true;
                if ($post->post_name === 'guidebook' || has_shortcode($content, 'hearthwrite_guidebook')) {
                    $classes[] = 'hw-guidebook-page';
                    $classes[] = 'page-guidebook';
                }
                if ($post->post_name === 'writing-arena' || has_shortcode($content, 'hearthwrite_writing_arena') || has_shortcode($content, 'hearthwrite_weekly_prompt')) {
                    $classes[] = 'hw-arena-page';
                }
                if ($post->post_name === 'quest-board' || $post->post_name === 'job-board' || has_shortcode($content, 'hearthwrite_quest_board') || has_shortcode($content, 'hearthwrite_job_board') || has_shortcode($content, 'hearthwrite_callings')) {
                    $classes[] = 'hw-quest-board-page';
                    $classes[] = 'hw-job-board-page';
                }
                if ($post->post_name === 'premium') {
                    $classes[] = 'hw-premium-page';
                }
                if ($post->post_name === 'creators') {
                    $classes[] = 'hw-creators-page';
                }
            }
        }
    }

    if (function_exists('hw_guidebook_is_context') && hw_guidebook_is_context()) {
        $unbox = true;
        $hide_title = true;
        if (!in_array('hw-guidebook-page', $classes, true)) {
            $classes[] = 'hw-guidebook-page';
        }
    }

    if (function_exists('kchw_hw_is_hearthwrite_collection_archive_route') && kchw_hw_is_hearthwrite_collection_archive_route()) {
        $unbox = true;
        $hide_title = true;
        if (!in_array('hw-collections-page', $classes, true)) {
            $classes[] = 'hw-collections-page';
        }
    }

    if (function_exists('hw_homepage_is_bleed_page') && hw_homepage_is_bleed_page()) {
        $unbox = true;
        $hide_title = true;
    }

    // Feature body classes already used by Explore / Studio / Collections.
    foreach (['hw-explore-page', 'hw-explore-react', 'hw-explore-react-shell', 'hw-author-dashboard-page', 'hw-collections-page', 'hw-collections-react', 'hw-collections-react-shell', 'hw-homepage-bleed', 'hw-homepage-react', 'hw-homepage-react-shell', 'hw-guidebook-page'] as $marker) {
        if (in_array($marker, $classes, true)) {
            $hide_title = true;
            break;
        }
    }

    if ($hide_title && !in_array('hw-hide-entry-title', $classes, true)) {
        $classes[] = 'hw-hide-entry-title';
    }

    if ($unbox) {
        $classes = array_values(array_diff($classes, ['content-style-boxed']));
        if (!in_array('content-style-unboxed', $classes, true)) {
            $classes[] = 'content-style-unboxed';
        }
    }

    return $classes;
}, 99);

add_action('wp_loaded', static function () {
    if (!function_exists('hw_story_hero_shortcode')) {
        return;
    }
    remove_shortcode('hearthwrite_story_hero');
    add_shortcode('hearthwrite_story_hero', 'hw_story_hero_shortcode');

    if (!function_exists('hw_auto_render_story_hero')) {
        return;
    }
    remove_filter('the_content', 'hw_auto_render_story_hero', 20);
    add_filter('the_content', 'hw_auto_render_story_hero', 20);
}, 1);

// Front-end CSS/JS enqueue registry, child asset helpers, and legacy handle dequeues.
kchw_hw_require_child_php('HearthWriteEnqueue.php');
// Google AdSense site ownership verification meta tag.
add_action('wp_head', static function () {
    echo '<meta name="google-adsense-account" content="ca-pub-7226725756957696">' . "\n";
}, 1);
