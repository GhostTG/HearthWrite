<?php
/**
 * React Explore island — filters + live results with catalog StoryCard.
 *
 * On by default. Disable with define('HW_EXPLORE_REACT', false).
 * QA: ?hw_ui=php|react (manage_options, or any logged-in user when WP_DEBUG).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_explore_react_enabled')) {
    function hw_explore_react_enabled() {
        if (function_exists('hw_react_flag_enabled')) {
            return hw_react_flag_enabled('HW_EXPLORE_REACT', 'hw_explore_react_enabled');
        }
        if (defined('HW_EXPLORE_REACT')) {
            return (bool) HW_EXPLORE_REACT;
        }
        return (bool) apply_filters('hw_explore_react_enabled', true);
    }
}

if (!function_exists('hw_explore_react_shell_active')) {
    /**
     * True when React Explore should own the page canvas.
     */
    function hw_explore_react_shell_active() {
        if (!function_exists('hw_explore_react_enabled') || !hw_explore_react_enabled()) {
            return false;
        }
        if (!function_exists('hw_explore_is_page') || !hw_explore_is_page()) {
            return false;
        }
        return true;
    }
}

if (!function_exists('hw_explore_card_dto_from_data')) {
    /**
     * Normalize hw_home_get_story_card_data() into a public CardDTO array.
     *
     * @param array<string,mixed>|null $card_data
     * @return array<string,mixed>|null
     */
    function hw_explore_card_dto_from_data($card_data, $story_id = 0) {
        if (!is_array($card_data) || empty($card_data['id'])) {
            return null;
        }
        $sid = absint($card_data['id'] ?? $story_id);
        $tags = [];
        if ($sid > 0 && taxonomy_exists('story_tag')) {
            $terms = get_the_terms($sid, 'story_tag');
            if (is_array($terms) && !is_wp_error($terms)) {
                foreach ($terms as $term) {
                    if ($term instanceof WP_Term && $term->name !== '') {
                        $tags[] = (string) $term->name;
                    }
                    if (count($tags) >= 4) {
                        break;
                    }
                }
            }
        }
        $genres = [];
        if ($sid > 0 && taxonomy_exists('genre')) {
            $genre_terms = get_the_terms($sid, 'genre');
            if (is_array($genre_terms) && !is_wp_error($genre_terms)) {
                foreach ($genre_terms as $term) {
                    if ($term instanceof WP_Term && $term->name !== '') {
                        $genres[] = (string) $term->name;
                    }
                    if (count($genres) >= 4) {
                        break;
                    }
                }
            }
        }
        if (!$genres && !empty($card_data['genre'])) {
            $genres[] = (string) $card_data['genre'];
        }
        $recommend = $sid > 0
            ? max(0, min(100, (float) get_post_meta($sid, 'recommend_percent', true)))
            : 0.0;
        // Match Home H3: no real upload → empty cover so client paints typeset cloth (not grey placeholder).
        $has_cover = $sid > 0 && (
            function_exists('hw_spine_cover_attachment')
                ? hw_spine_cover_attachment($sid) > 0
                : has_post_thumbnail($sid)
        );
        $cover = $has_cover ? (string) ($card_data['cover'] ?? '') : '';
        $cloth = null;
        if (!$has_cover && $sid > 0 && function_exists('hw_home_h3_cloth')) {
            $slug = (string) get_post_field('post_name', $sid);
            if ($slug !== '') {
                $pair = hw_home_h3_cloth($slug);
                if (is_array($pair) && count($pair) >= 2) {
                    $cloth = [(string) $pair[0], (string) $pair[1]];
                }
            }
        }
        $chapters = isset($card_data['chapters'])
            ? max(0, (int) $card_data['chapters'])
            : (isset($card_data['chapter_count'])
                ? max(0, (int) $card_data['chapter_count'])
                : ($sid > 0 && function_exists('hw_explore_count_published_chapters')
                    ? max(0, (int) hw_explore_count_published_chapters($sid))
                    : 0));
        $dto = [
            'id' => $sid,
            'title' => (string) ($card_data['title'] ?? ''),
            'url' => (string) ($card_data['url'] ?? ''),
            'cover' => $cover,
            'author' => (string) ($card_data['author'] ?? ''),
            'genre' => (string) ($card_data['genre'] ?? ''),
            'rating' => (float) ($card_data['rating'] ?? 0),
            'readers' => (int) ($card_data['readers'] ?? 0),
            'views' => (int) ($card_data['views'] ?? 0),
            'chapters' => $chapters,
            'excerpt' => (string) ($card_data['excerpt'] ?? ''),
            'genres' => $genres,
            'tags' => $tags,
            'recommend_percent' => $recommend,
            'status' => (string) ($card_data['status'] ?? (function_exists('hw_home_pack_story_status') ? hw_home_pack_story_status($sid) : '')),
            'updated_7d' => array_key_exists('updated_7d', $card_data)
                ? (bool) $card_data['updated_7d']
                : (function_exists('hw_home_pack_updated_7d') ? hw_home_pack_updated_7d($sid) : false),
            'has_atlas' => !empty($card_data['has_atlas']),
        ];
        if (is_array($cloth)) {
            $dto['cloth'] = $cloth;
        }
        return $dto;
    }
}

if (!function_exists('hw_explore_prepare_react_island_assets')) {
    function hw_explore_prepare_react_island_assets() {
        wp_dequeue_style('kchw-hw-homepage');
        wp_dequeue_style('hw-homepage-style');
        wp_dequeue_style('kchw-hw-side-panels');
        wp_dequeue_style('kchw-hw-explore');
        wp_dequeue_script('kchw-hw-explore');
        wp_dequeue_style('hw-explore-style');
        wp_dequeue_script('hw-explore');

        if (function_exists('hw_explore_react_shell_active') && hw_explore_react_shell_active()) {
            $shell_css = trailingslashit(get_stylesheet_directory()) . 'CSS/HearthWriteExploreReactShell.css';
            if (is_readable($shell_css)) {
                wp_enqueue_style(
                    'kchw-hw-explore-react-shell',
                    trailingslashit(get_stylesheet_directory_uri()) . 'CSS/HearthWriteExploreReactShell.css',
                    ['kchw-hw-global-nav'],
                    (string) filemtime($shell_css)
                );
            }
        }

        wp_register_script('hw-explore-boot', false, [], null, true);
        wp_enqueue_script('hw-explore-boot');

        $polish = function_exists('hw_explore_polish_enabled') ? hw_explore_polish_enabled() : true;
        $uid = get_current_user_id();
        $is_premium = $uid > 0 && (
            (function_exists('hw_user_has_premium') && hw_user_has_premium($uid))
            || (function_exists('hw_user_has_reader_premium') && hw_user_has_reader_premium($uid))
            || (function_exists('hw_user_has_author_premium') && hw_user_has_author_premium($uid))
        );
        $boot = [
            'restStories' => rest_url('hw/v1/explore/stories'),
            'restFilters' => rest_url('hw/v1/explore/filters'),
            'restSuggest' => rest_url('hw/v1/explore/suggest'),
            'restRecipes' => rest_url('hw/v1/explore/recipes'),
            'restUrl' => rest_url(),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'restNonce' => wp_create_nonce('wp_rest'),
            'assetBase' => function_exists('hw_frontend_app_uri') ? hw_frontend_app_uri() : '',
            'loggedIn' => is_user_logged_in() ? 1 : 0,
            'isPremium' => $is_premium ? 1 : 0,
            'premiumUrl' => home_url('/premium/'),
            'defaultSort' => $polish ? 'momentum' : 'most_readers',
            'homeUrl' => home_url('/'),
        ];
        wp_add_inline_script('hw-explore-boot', 'window.HearthwriteExplore=' . wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');

        return function_exists('hw_frontend_enqueue_island') && hw_frontend_enqueue_island('explore');
    }
}

if (!function_exists('hw_explore_render_react_island_markup')) {
    function hw_explore_render_react_island_markup() {
        $enqueued = wp_script_is('hw-island-explore', 'enqueued');
        $html = '<div id="hw-explore-root" class="hw-explore-react-root" data-hw-explore="react"></div>';
        if (!$enqueued && current_user_can('manage_options')) {
            $html .= '<p class="hw-explore-app__status">Hearthwrite Explore React island assets missing. Run <code>npm run build</code> in <code>frontend/</code>.</p>';
        }
        return $html;
    }
}

if (!function_exists('hw_explore_render_react_island')) {
    function hw_explore_render_react_island() {
        hw_explore_prepare_react_island_assets();
        return hw_explore_render_react_island_markup();
    }
}

add_filter('body_class', static function ($classes) {
    if (!function_exists('hw_explore_react_shell_active') || !hw_explore_react_shell_active()) {
        return $classes;
    }
    $classes[] = 'hw-explore-react';
    $classes[] = 'hw-explore-react-shell';
    $classes[] = 'hw-hide-entry-title';
    $classes[] = 'content-style-unboxed';
    $classes = array_values(array_diff($classes, ['content-style-boxed']));
    return $classes;
}, 100);

add_filter('template_include', static function ($template) {
    if (!function_exists('hw_explore_react_shell_active') || !hw_explore_react_shell_active()) {
        return $template;
    }
    $custom = trailingslashit(get_stylesheet_directory()) . 'PHP/templates/explore-react-shell.php';
    return is_readable($custom) ? $custom : $template;
}, 99);

add_action('wp_enqueue_scripts', static function () {
    if (!function_exists('hw_explore_react_shell_active') || !hw_explore_react_shell_active()) {
        return;
    }
    hw_explore_prepare_react_island_assets();
}, 40);

/**
 * Kick Explore REST filters + default stories requests during <head> so they
 * overlap CSS/JS instead of waiting for the island bundle to boot.
 */
add_action('wp_head', static function () {
    if (!function_exists('hw_explore_react_shell_active') || !hw_explore_react_shell_active()) {
        return;
    }
    $nonce = wp_create_nonce('wp_rest');
    $polish = function_exists('hw_explore_polish_enabled') ? hw_explore_polish_enabled() : true;
    $default_sort = $polish ? 'momentum' : 'most_readers';
    $filters_base = rest_url('hw/v1/explore/filters');
    $filters_authed = add_query_arg('_wpnonce', $nonce, $filters_base);

    $stories_endpoint = rest_url('hw/v1/explore/stories');
    $tail_params = ['sort_by' => $default_sort];
    if ($default_sort === 'most_readers') {
        $tail_params['sort_dir'] = 'desc';
        $tail_params['lane'] = 'most_readers';
    }
    $tail_qs = http_build_query($tail_params, '', '&', PHP_QUERY_RFC3986);

    echo '<link rel="preload" href="' . esc_url($filters_authed) . '" as="fetch" crossorigin="use-credentials">' . "\n";
    // Compute the exact same fitted per_page as ExploreApp.tsx (fittedExplorePerPage) so <head> prefetch always hits.
    $js = '(function(){var h={Accept:"application/json","X-WP-Nonce":' . wp_json_encode($nonce) . '};'
        . 'function go(u){return fetch(u,{credentials:"include",headers:h}).then(function(r){if(!r.ok)throw new Error("explore "+r.status);return r.json();}).then(function(d){return{ok:true,data:d};},function(e){return{ok:false,err:e};});}'
        . 'function fitPP(){var w=Math.min(Math.max(0,(window.innerWidth||1440)-96),2464);var c=9;if(w<1120){var cw=w>=700?126:160,mg=w>=700?14:18;c=Math.max(1,Math.floor((w+mg)/(cw+mg)));}return c<=9?27:Math.ceil(27/c)*c;}'
        . 'window.__hwExploreFiltersPrefetch={url:' . wp_json_encode($filters_base) . ',promise:go(' . wp_json_encode($filters_authed) . ')};'
        . 'var s=window.location.search||"";'
        . 'if(!s||/^\\?(theme=[^&]*)?$/i.test(s)){'
        . 'var pp=fitPP();var base=' . wp_json_encode($stories_endpoint) . '+"?page=1&per_page="+pp+"&"+' . wp_json_encode($tail_qs) . ';'
        . 'var authed=base+"&_wpnonce="+encodeURIComponent(' . wp_json_encode($nonce) . ');'
        . 'window.__hwExploreStoriesPrefetch={url:base,promise:go(authed)};'
        . '}})();';
    echo '<script id="hw-explore-payload-prefetch">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}, 2);

/* Reader palette tokens on Explore. Boot + ?theme= live in hw_reader_palette_boot_front(). */
add_action('wp_enqueue_scripts', static function () {
    if (!function_exists('hw_explore_react_shell_active') || !hw_explore_react_shell_active() || !function_exists('hw_enqueue_design_tokens')) {
        return;
    }
    hw_enqueue_design_tokens();
}, 60);
