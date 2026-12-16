<?php
/**
 * Homepage React island: the public JSON payload, island asset preparation,
 * shell markup, and the hearthwrite/v1 home route.
 *
 * The PHP render path stays in HearthWriteHomepage.php and remains the fallback
 * whenever the island is disabled.
 *
 * @see docs/module-split-plan-phase2.md
 * @see docs/frontend-architecture.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_home_default_cta')) {
    /**
     * @return array<string,string>
     */
    function hw_home_default_cta() {
        $nav_urls = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];
        $communities = !empty($nav_urls['communities']) ? (string) $nav_urls['communities'] : home_url('/communities/');
        $register = function_exists('hw_home_register_url') ? hw_home_register_url() : (function_exists('wp_registration_url') ? wp_registration_url() : home_url('/wp-login.php?action=register'));
        $logged_in = is_user_logged_in();
        return [
            'title' => __('Come sit with other readers.', 'default'),
            'body' => __('The hearth is for the ones who stay.', 'default'),
            'action_label' => $logged_in ? __('Join a community', 'default') : __('Come sit', 'default'),
            'action_url' => $logged_in ? $communities : $register,
            'footer_title' => 'Hearthwrite',
            'footer_tagline' => __('Where stories burn brighter.', 'default'),
        ];
    }
}

if (!function_exists('hw_home_build_public_payload')) {
    /**
     * Snapshot-hydrated homepage JSON. No ranking SQL.
     *
     * @return array<string,mixed>
     */
    function hw_home_build_public_payload() {
        $snapshot = function_exists('hw_home_get_snapshot') ? hw_home_get_snapshot() : [];
        if (!is_array($snapshot)) {
            $snapshot = [];
        }
        $featured_id = hw_home_get_featured_story_id();
        $trending_ids = hw_home_get_snapshot_section_ids('trending_ids');
        $popular_ids = hw_home_get_snapshot_section_ids('popular_ids');
        $recent_ids = hw_home_get_snapshot_section_ids('recent_ids');
        $hidden_gem_ids = hw_home_get_snapshot_section_ids('hidden_gem_ids');
        $random_story_id = (int) ($snapshot['random_story_id'] ?? 0);
        if (function_exists('hw_discovery_prime_story_caches')) {
            $prime_ids = array_merge(
                $featured_id > 0 ? [$featured_id] : [],
                array_slice($trending_ids, 0, 24),
                array_slice($popular_ids, 0, 8),
                array_slice($recent_ids, 0, 24),
                array_slice($hidden_gem_ids, 0, 8),
                $random_story_id > 0 ? [$random_story_id] : []
            );
            hw_discovery_prime_story_caches($prime_ids, 'story');
        }
        $featured = hw_home_get_story_card_data($featured_id);
        $trending = hw_home_hydrate_snapshot_ids($trending_ids, 24);
        $popular = hw_home_hydrate_snapshot_ids($popular_ids, 8);
        $recent = hw_home_hydrate_snapshot_ids($recent_ids, 6);
        $hidden_gems = hw_home_hydrate_snapshot_ids($hidden_gem_ids, 8);
        $followed = function_exists('hw_home_get_followed_update_stories')
            ? hw_home_get_followed_update_stories(5)
            : [];
        $continue_items = hw_home_get_continue_reading_cards(4);
        $continue = !empty($continue_items[0]) ? $continue_items[0] : null;
        $prompt = function_exists('hw_arena_get_homepage_card') ? hw_arena_get_homepage_card() : [
            'has_active' => false,
            'title' => __('This week’s invitation', 'default'),
            'excerpt' => __('A new Weekly Prompt will appear here soon.', 'default'),
            'participants' => 0,
            'url' => home_url('/'),
            'past_url' => home_url('/writing-arena/'),
            'time_remaining' => '',
        ];
        $genres = function_exists('hw_homepage_genre_entry_tiles') ? hw_homepage_genre_entry_tiles(10) : [];
        $popular_tags = function_exists('hw_home_get_popular_tags') ? hw_home_get_popular_tags(24) : [];
        $random_story = hw_home_get_story_card_data($random_story_id);
        $hero_slides = hw_home_build_hero_slides($snapshot, $featured, $trending, $popular, $hidden_gems, $recent, $random_story, 5);
        // Coverflow needs an odd, fixed set of 5 cards for balanced orbit geometry.
        if (function_exists('hw_home_build_hero_dummy_slide')) {
            $slot = 1;
            while (count($hero_slides) < 5) {
                $hero_slides[] = hw_home_build_hero_dummy_slide($slot);
                $slot++;
            }
            $hero_slides = array_slice(array_values($hero_slides), 0, 5);
        }
        $catalog_count = function_exists('hw_homepage_catalog_story_count') ? hw_homepage_catalog_story_count() : 0;
        $hidden_gem_low_data = !empty($snapshot['hidden_gem_low_data']);
        $preview_fill = hw_home_preview_fill_allowed($snapshot);
        $featured_stories = hw_home_build_featured_stories_cards(8);
        // Room Home: the Latest column runs beside Gems + Popular tags, so it can use more
        // recent rows (same card shape; only the count changes). Flag off keeps 6/9.
        $latest_source = hw_home_hydrate_snapshot_ids($recent_ids, 24);
        $latest_limit = 24;
        $latest = hw_home_enrich_update_cards($latest_source, $latest_limit);
        $followed_updates = hw_home_enrich_update_cards(is_array($followed) ? $followed : [], 24);

        // Always pad featured to 5 for even carousel density (presentation-only dummies).
        $dummies = function_exists('hw_home_dummy_story_catalog') ? hw_home_dummy_story_catalog() : [];
        $dummy_cards = array_map('hw_home_dummy_as_card', $dummies);
        $featured_stories = hw_home_pad_with_dummies($featured_stories, $dummy_cards, 5);

        if ($preview_fill) {
            $dummy_continue = array_map('hw_home_dummy_as_continue', array_slice($dummies, 0, 4));
            $dummy_updates = array_map('hw_home_dummy_as_update', $dummies);
            $dummy_followed = array_map('hw_home_dummy_as_update', array_values(array_slice($dummies, 2, 6)));
            $continue_items = hw_home_pad_with_dummies($continue_items, $dummy_continue, 4);
            $latest = hw_home_pad_with_dummies($latest, $dummy_updates, 9);
            $followed_updates = hw_home_pad_with_dummies($followed_updates, $dummy_followed, 6);
            if (empty($continue) && !empty($continue_items[0])) {
                $continue = $continue_items[0];
            }
            // Layout preview: if gem lane is empty/gated, borrow real cards from other rails.
            if (empty($hidden_gems)) {
                $gem_pool = [];
                foreach (array_merge(
                    is_array($trending) ? $trending : [],
                    is_array($popular) ? $popular : [],
                    is_array($recent) ? $recent : [],
                    is_array($featured_stories) ? $featured_stories : []
                ) as $card) {
                    if (!is_array($card) || !empty($card['is_dummy'])) {
                        continue;
                    }
                    $gid = (int) ($card['id'] ?? 0);
                    if ($gid > 0) {
                        $gem_pool[$gid] = $card;
                    }
                }
                $hidden_gems = array_values($gem_pool);
            }
        }

        $show_gems = !empty($hidden_gems) && ($preview_fill || ($catalog_count >= 8 && !$hidden_gem_low_data));

        $genre_pools = array_values(array_filter(array_merge(
            is_array($featured_stories) ? $featured_stories : [],
            is_array($trending) ? $trending : [],
            is_array($popular) ? $popular : [],
            is_array($latest) ? $latest : [],
            is_array($hidden_gems) ? $hidden_gems : [],
            is_array($followed_updates) ? $followed_updates : []
        )));
        if (function_exists('hw_home_attach_genre_showcase_stories')) {
            $genres = hw_home_attach_genre_showcase_stories(is_array($genres) ? $genres : [], $genre_pools);
        }

        $live_continue_count = count(array_filter($continue_items, static function ($row) {
            return empty($row['is_dummy']);
        }));
        $ritual_continue_url = !empty($continue['url']) ? (string) $continue['url'] : '';
        if ($ritual_continue_url === '' && !empty($continue_items[0]['url'])) {
            $ritual_continue_url = (string) $continue_items[0]['url'];
        }

        $payload = [
            'hero_slides' => array_values($hero_slides),
            'prompt' => is_array($prompt) ? $prompt : [],
            'genres' => is_array($genres) ? $genres : [],
            'popular_tags' => is_array($popular_tags) ? $popular_tags : [],
            'featured_stories' => $featured_stories,
            'continue' => $continue ?: null,
            'continue_items' => $continue_items,
            'reading_ritual' => hw_home_get_reading_ritual($live_continue_count, $ritual_continue_url),
            'latest' => $latest,
            'followed_updates' => $followed_updates,
            'trending' => $trending,
            'popular' => $popular,
            'hidden_gems' => $show_gems ? array_slice($hidden_gems, 0, 12) : [],
            'flags' => [
                'trending_low_data' => !empty($snapshot['trending_low_data']),
                'generated_at' => (string) ($snapshot['generated_at'] ?? ''),
                'react_enabled' => hw_homepage_react_enabled(),
                'preview_fill' => $preview_fill,
            ],
            'cta' => hw_home_default_cta(),
        ];
        
        // O3 home (t583u): Spotlight, Classics and Hidden gems are off Home, so no spotlight query.
        if (function_exists('hw_home_r14_most_boosted')) {
            $payload['most_boosted'] = hw_home_r14_most_boosted(7);
        }
        if (function_exists('hw_home_h3_attach_legacy_list_keys')) {
            $payload = hw_home_h3_attach_legacy_list_keys($payload);
        }
        if (function_exists('hw_ad_campaigns_mix_home_hero')) {
            $payload = hw_ad_campaigns_mix_home_hero($payload);
        }
        if (function_exists('hw_home_r14_apply_homepage_exclusions')) {
            $payload = hw_home_r14_apply_homepage_exclusions($payload);
        }
        // H3 home (2026-11-18): hero set, genre stacks, Author Collections, spines.
        if (function_exists('hw_home_h3_extend_payload')) {
            $payload = hw_home_h3_extend_payload($payload);
        }
        // Cinematic Home: Sponsored tile in New this week (external PromoCard only).
        if (function_exists('hw_discovery_grid_promos')) {
            $payload['promos'] = hw_discovery_grid_promos('home');
        }
        return $payload;
    }
}

if (!function_exists('hw_homepage_react_shell_active')) {
    /**
     * True when React homepage should own the page canvas (not mount inside Kadence content).
     */
    function hw_homepage_react_shell_active() {
        if (!function_exists('hw_homepage_react_enabled') || !hw_homepage_react_enabled()) {
            return false;
        }
        if (!function_exists('hw_homepage_is_bleed_page') || !hw_homepage_is_bleed_page()) {
            return false;
        }
        return true;
    }
}

if (!function_exists('hw_homepage_prepare_react_island_assets')) {
    function hw_homepage_prepare_react_island_assets() {
        wp_dequeue_style('kchw-hw-homepage');
        wp_dequeue_style('hw-homepage-style');

        if (function_exists('hw_homepage_react_shell_active') && hw_homepage_react_shell_active()) {
            $shell_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteHomepageReactShell.css';
            if (is_readable($shell_css)) {
                wp_enqueue_style(
                    'hw-homepage-react-shell',
                    trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteHomepageReactShell.css',
                    ['kchw-hw-global-nav'],
                    (string) filemtime($shell_css)
                );
            }
        }

        wp_register_script('hw-home-boot', false, [], null, true);
        wp_enqueue_script('hw-home-boot');
        $nav_urls = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];
        $boot = [
            'restHome' => rest_url('hw/v1/home'),
            'restSpine' => rest_url('hw/v1/home/spine'),
            'restUrl' => rest_url(),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'assetBase' => function_exists('hw_frontend_app_uri') ? hw_frontend_app_uri() : '',
            'homeUrl' => home_url('/'),
            'exploreUrl' => !empty($nav_urls['explore']) ? (string) $nav_urls['explore'] : home_url('/explore/'),
            'studioUrl' => function_exists('hw_global_nav_write_url')
                ? hw_global_nav_write_url()
                : (!empty($nav_urls['studio']) ? (string) $nav_urls['studio'] : home_url('/studio/')),
            'arenaUrl' => !empty($nav_urls['contests']) ? (string) $nav_urls['contests'] : home_url('/writing-arena/'),
            'communitiesUrl' => !empty($nav_urls['communities']) ? (string) $nav_urls['communities'] : home_url('/communities/'),
            'libraryUrl' => function_exists('hw_get_page_url_by_path')
                ? hw_get_page_url_by_path('library', '/library/')
                : home_url('/library/'),
            'restNonce' => wp_create_nonce('wp_rest'),
        ];
        wp_add_inline_script('hw-home-boot', 'window.HearthwriteHome=' . wp_json_encode($boot) . ';', 'before');

        return function_exists('hw_frontend_enqueue_island') && hw_frontend_enqueue_island('home');
    }
}

if (!function_exists('hw_homepage_render_react_island_markup')) {
    function hw_homepage_render_react_island_markup() {
        $enqueued = wp_script_is('hw-island-home', 'enqueued');
        $html = '<div id="hw-home-root" class="hw-homepage-shell" data-hw-homepage="react"></div>';
        if (!$enqueued && current_user_can('manage_options')) {
            $html .= '<p class="hw-home-app__status">Hearthwrite React island assets missing. Run <code>npm run build</code> in <code>frontend/</code>.</p>';
        }
        // r14d ContentHome owns the surface — do not paint legacy snapshot rebuild chrome under it.
        return $html;
    }
}

if (!function_exists('hw_homepage_render_react_island')) {
    function hw_homepage_render_react_island() {
        hw_homepage_prepare_react_island_assets();
        return hw_homepage_render_react_island_markup();
    }
}

add_action('wp_enqueue_scripts', static function () {
    if (!function_exists('hw_homepage_react_shell_active') || !hw_homepage_react_shell_active()) {
        return;
    }
    if (function_exists('hw_homepage_prepare_react_island_assets')) {
        hw_homepage_prepare_react_island_assets();
    }
}, 50);

/**
 * Kick the home REST payload during <head> so it overlaps CSS/JS instead of
 * waiting for the island bundle to call fetch().
 */
add_action('wp_head', static function () {
    if (!function_exists('hw_homepage_react_shell_active') || !hw_homepage_react_shell_active()) {
        return;
    }
    $url = rest_url('hw/v1/home');
    $nonce = wp_create_nonce('wp_rest');
    // Preload must carry the REST nonce. A credentials preload without it is answered as a
    // guest; Chromium then reuses that body for the scripted fetch (headers are ignored on
    // preload cache hit), so h3.logged_in / followed_updates stay wrong for signed-in readers.
    $url_authed = add_query_arg('_wpnonce', $nonce, $url);
    echo '<link rel="preload" href="' . esc_url($url_authed) . '" as="fetch" crossorigin="use-credentials">' . "\n";
    $js = 'window.__hwHomePayloadPromise=fetch(' . wp_json_encode($url_authed)
        . ',{credentials:"include",headers:{Accept:"application/json","X-WP-Nonce":'
        . wp_json_encode($nonce) . '}}).then(function(r){if(!r.ok)throw new Error("home payload "+r.status);return r.json();});';
    echo '<script id="hw-home-payload-prefetch">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}, 2);

add_filter('body_class', static function ($classes) {
    if (!function_exists('hw_homepage_react_shell_active') || !hw_homepage_react_shell_active()) {
        return $classes;
    }
    $classes[] = 'hw-homepage-react-shell';
    return $classes;
}, 100);

add_filter('template_include', static function ($template) {
    if (!function_exists('hw_homepage_react_shell_active') || !hw_homepage_react_shell_active()) {
        return $template;
    }
    $custom = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/home-react-shell.php';
    if (is_readable($custom)) {
        return $custom;
    }
    return $template;
}, 40);

if (!function_exists('hw_home_is_cacheable_guest_rest_request')) {
    /**
     * Strict guard for short-TTL unauthenticated guest caching of hw/v1/home.
     *
     * @param WP_REST_Request $request
     * @return bool
     */
    function hw_home_is_cacheable_guest_rest_request(WP_REST_Request $request) {
        if (get_current_user_id() !== 0 || is_user_logged_in()) {
            return false;
        }
        if (!empty($_COOKIE['hw_guest_key'])) {
            return false;
        }
        if (function_exists('is_preview') && is_preview()) {
            return false;
        }
        if (defined('HW_HOME_LOW_DATA_MODE') && HW_HOME_LOW_DATA_MODE) {
            return false;
        }
        $params = $request->get_query_params();
        if (!is_array($params)) {
            $params = [];
        }
        unset($params['_wpnonce'], $params['rest_route']);
        foreach ($params as $val) {
            if ($val !== '' && $val !== null) {
                return false;
            }
        }
        return true;
    }
}

add_action('rest_api_init', static function () {
    register_rest_route('hw/v1', '/home', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => static function (WP_REST_Request $request) {
            if (!function_exists('hw_home_build_public_payload')) {
                return new WP_Error('hw_home_missing', __('Homepage payload unavailable', 'default'), ['status' => 500]);
            }
            $cacheable = hw_home_is_cacheable_guest_rest_request($request);
            $cache_key = '';
            if ($cacheable) {
                $ver = function_exists('hw_discovery_guest_cache_version')
                    ? hw_discovery_guest_cache_version()
                    : max(1, (int) get_option('hw_discovery_guest_cache_ver', 1));
                $react_flag = (function_exists('hw_homepage_react_enabled') && hw_homepage_react_enabled()) ? '1' : '0';
                $cache_key = 'hw_guest_home_v' . $ver . '_r' . $react_flag;
                $cached = get_transient($cache_key);
                if (is_array($cached) && empty($cached['flags']['preview_fill'])) {
                    $response = rest_ensure_response($cached);
                    $response->header('X-HW-Cache', 'HIT');
                    return $response;
                }
            }
            $payload = hw_home_build_public_payload();
            $response = rest_ensure_response($payload);
            if ($cacheable && $cache_key !== '' && is_array($payload)) {
                $h3_logged_in = is_array($payload['h3'] ?? null) && !empty($payload['h3']['logged_in']);
                $has_personal = !empty($payload['continue'])
                    || !empty($payload['continue_items'])
                    || !empty($payload['followed_updates'])
                    || $h3_logged_in;
                if (empty($payload['flags']['preview_fill']) && !$has_personal) {
                    set_transient($cache_key, $payload, MINUTE_IN_SECONDS);
                }
                $response->header('X-HW-Cache', 'MISS');
            }
            return $response;
        },
        'permission_callback' => '__return_true',
    ]);
});
