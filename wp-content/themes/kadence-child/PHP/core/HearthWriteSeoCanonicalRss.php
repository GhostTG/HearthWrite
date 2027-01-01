<?php
/**
 * Canonical URL builder, profile privacy gate, unified story rating reader,
 * and per-story chapter RSS 2.0 feed (/story/{slug}/feed/).
 *
 * Required from HearthWriteSeoTitles.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_seo_profile_is_public')) {
    /**
     * Whether a member profile is publicly visible to logged-out viewers/crawlers.
     * Private and registered-only profiles must never leak in OG cards, JSON-LD,
     * meta descriptions, or sitemaps.
     *
     * @param int|string $user_id
     */
    function hw_seo_profile_is_public($user_id): bool {
        $uid = absint($user_id);
        if ($uid <= 0) {
            return false;
        }
        if (function_exists('hw_account_profile_visible_to_viewer')) {
            return (bool) hw_account_profile_visible_to_viewer($uid, 0);
        }
        if (function_exists('hw_account_privacy_get')) {
            $priv = hw_account_privacy_get($uid);
            return is_array($priv) && (($priv['visibility'] ?? 'public') === 'public');
        }
        if (function_exists('get_user_meta')) {
            $vis = sanitize_key((string) get_user_meta($uid, 'hw_privacy_profile_visibility', true));
            if (in_array($vis, ['private', 'registered'], true)) {
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('hw_seo_story_rating_value')) {
    /**
     * Unified story rating reader matching HearthWriteStructuredData.php.
     * Prefers trust-weighted rating (`rating_weighted`), with safe fallbacks.
     *
     * @param int|string $story_id
     */
    function hw_seo_story_rating_value($story_id): float {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return 0.0;
        }
        foreach (['rating_weighted', 'hw_rating_avg', 'average_rating'] as $meta_key) {
            $val = (float) get_post_meta($story_id, $meta_key, true);
            if ($val > 0.0) {
                return $val;
            }
        }
        return 0.0;
    }
}

if (!function_exists('hw_seo_strip_home_prefix_path')) {
    /**
     * Resolve a request path relative to a WordPress home URL without duplicating
     * subdirectory install prefixes (e.g. /WordPressWebsite/WordPressWebsite/...).
     */
    function hw_seo_strip_home_prefix_path(string $request_path, string $home_url): string {
        $parsed_home = function_exists('wp_parse_url') ? wp_parse_url($home_url) : parse_url($home_url);
        $home_path = is_array($parsed_home) && isset($parsed_home['path'])
            ? trim((string) $parsed_home['path'], '/')
            : '';

        $raw_path = (string) preg_replace('#/+#', '/', $request_path);
        $has_trailing = $raw_path !== '' && substr($raw_path, -1) === '/';
        $trimmed = trim($raw_path, '/');

        if ($home_path !== '') {
            if ($trimmed === $home_path) {
                $trimmed = '';
            } elseif (strpos($trimmed, $home_path . '/') === 0) {
                $trimmed = substr($trimmed, strlen($home_path) + 1);
            }
        }

        if ($trimmed === '') {
            return '/';
        }

        return '/' . $trimmed . ($has_trailing ? '/' : '');
    }
}

if (!function_exists('hw_seo_build_canonical_url')) {
    /**
     * Pure canonical URL builder:
     * - Cleanly resolves relative or absolute base URLs without subdirectory double-pathing.
     * - Preserves ONLY explicitly allowed indexable query parameters.
     * - Strips tracking/noise params (utm_*, fbclid, gclid, ref, sort_by, page, etc.).
     *
     * @param string              $base_url
     * @param array<string,mixed> $query_params
     * @param list<string>        $allowed_keys
     */
    function hw_seo_build_canonical_url(string $base_url, array $query_params = [], array $allowed_keys = []): string {
        $base_url = trim($base_url);
        if ($base_url === '') {
            return '';
        }

        $parse = static function (string $url) {
            $res = function_exists('wp_parse_url') ? wp_parse_url($url) : parse_url($url);
            return is_array($res) ? $res : [];
        };

        $parts = $parse($base_url);
        $embedded_query = [];
        if (!empty($parts['query'])) {
            parse_str((string) $parts['query'], $embedded_query);
        }

        if (empty($parts['scheme']) || empty($parts['host'])) {
            $home = function_exists('home_url') ? (string) home_url('/') : '/';
            $home_parts = $parse($home);
            $rel_path = hw_seo_strip_home_prefix_path((string) ($parts['path'] ?? '/'), $home);
            if (!empty($home_parts['scheme']) && !empty($home_parts['host'])) {
                $home_path = isset($home_parts['path']) ? rtrim((string) $home_parts['path'], '/') : '';
                $origin = $home_parts['scheme'] . '://' . $home_parts['host']
                    . (!empty($home_parts['port']) ? ':' . (int) $home_parts['port'] : '');
                $clean_base = $origin . $home_path . $rel_path;
            } else {
                $clean_base = $rel_path;
            }
        } else {
            $origin = $parts['scheme'] . '://' . $parts['host']
                . (!empty($parts['port']) ? ':' . (int) $parts['port'] : '');
            $path = isset($parts['path']) ? (string) $parts['path'] : '/';
            $path = '/' . ltrim((string) preg_replace('#/+#', '/', $path), '/');
            $clean_base = $origin . $path;
        }

        $merged = array_merge($embedded_query, $query_params);
        $kept = [];
        foreach ($allowed_keys as $key) {
            $key = (string) $key;
            if ($key === '' || stripos($key, 'utm_') === 0 || !array_key_exists($key, $merged)) {
                continue;
            }
            $val = $merged[$key];
            if (!is_scalar($val)) {
                continue;
            }
            $str = trim((string) $val);
            if ($str === '') {
                continue;
            }
            $kept[$key] = $str;
        }

        if (empty($kept)) {
            return $clean_base;
        }

        return $clean_base . '?' . http_build_query($kept, '', '&', PHP_QUERY_RFC3986);
    }
}

if (!function_exists('hw_seo_resolve_request_base_url')) {
    /**
     * Resolve the current request's base URL (without query string) safely for
     * both root and subdirectory WordPress installations.
     */
    function hw_seo_resolve_request_base_url(): string {
        $home = function_exists('home_url') ? (string) home_url('/') : '/';
        $uri = isset($_SERVER['REQUEST_URI'])
            ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI']))
            : '';
        if ($uri === '') {
            return hw_seo_build_canonical_url($home);
        }
        $parsed = function_exists('wp_parse_url') ? wp_parse_url($uri) : parse_url($uri);
        $req_path = is_array($parsed) && isset($parsed['path']) ? (string) $parsed['path'] : '/';
        $rel = hw_seo_strip_home_prefix_path($req_path, $home);
        return hw_seo_build_canonical_url($rel);
    }
}

if (!function_exists('hw_seo_canonical_url')) {
    /**
     * Resolve the clean canonical URL for the current public request.
     * Preserves meaningful indexable parameters while stripping tracking,
     * pagination, and sort noise.
     */
    function hw_seo_canonical_url(): string {
        if (function_exists('is_front_page') && is_front_page()) {
            return hw_seo_build_canonical_url((string) home_url('/'));
        }

        if (function_exists('is_singular') && (is_singular('story') || is_singular('chapter'))) {
            $id = (int) get_the_ID();
            $perm = $id > 0 ? (string) get_permalink($id) : '';
            if ($perm !== '') {
                return hw_seo_build_canonical_url($perm);
            }
        }

        if (function_exists('hw_profile_is_page') && hw_profile_is_page()) {
            $uid = hw_seo_profile_user_id();
            $base = function_exists('hw_profile_home_url')
                ? (string) hw_profile_home_url()
                : (string) home_url('/profile/');
            if ($uid > 0 && hw_seo_profile_is_public($uid)) {
                return hw_seo_build_canonical_url($base, ['user' => (string) $uid], ['user']);
            }
            return hw_seo_build_canonical_url($base);
        }

        if (function_exists('hw_collection_archive_is_request') && hw_collection_archive_is_request()) {
            $slug = sanitize_title((string) get_query_var('hw_collection_slug'));
            if ($slug !== '') {
                $base = function_exists('hw_collection_archive_route_base_url')
                    ? (string) hw_collection_archive_route_base_url($slug)
                    : (string) home_url('/collections/' . rawurlencode($slug) . '/');
                return hw_seo_build_canonical_url($base);
            }
        }

        if (hw_seo_collections_hub_is_page()) {
            $base = (string) (get_permalink() ?: home_url('/collections/'));
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
            $rec_id = isset($_GET['rec_list']) ? absint(wp_unslash($_GET['rec_list'])) : 0;
            if ($rec_id > 0) {
                $share_url = function_exists('hw_custom_list_share_url')
                    ? (string) hw_custom_list_share_url($rec_id)
                    : $base;
                return hw_seo_build_canonical_url($share_url, ['rec_list' => (string) $rec_id], ['rec_list']);
            }
            return hw_seo_build_canonical_url($base);
        }

        if (function_exists('hw_explore_is_page') && hw_explore_is_page()) {
            $base = (string) (get_permalink() ?: home_url('/explore/'));
            $genre = hw_seo_explore_request_genre_slug();
            return $genre !== ''
                ? hw_seo_build_canonical_url($base, ['genre' => $genre], ['genre'])
                : hw_seo_build_canonical_url($base);
        }

        if (function_exists('hw_rankings_is_board_page') && hw_rankings_is_board_page()) {
            $base = (string) (get_permalink() ?: home_url('/rankings/'));
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query param
            $raw_rank = isset($_GET['hw_rank']) ? sanitize_key((string) wp_unslash($_GET['hw_rank'])) : '';
            $map = hw_seo_rankings_title_map();
            if ($raw_rank !== '' && isset($map[$raw_rank])) {
                return hw_seo_build_canonical_url($base, ['hw_rank' => $raw_rank], ['hw_rank']);
            }
            return hw_seo_build_canonical_url($base);
        }

        if (hw_seo_communities_is_page()) {
            $base = (string) (get_permalink() ?: home_url('/communities/'));
            $story_space_id = hw_seo_communities_story_space_id();
            if ($story_space_id > 0) {
                return hw_seo_build_canonical_url(
                    $base,
                    ['hw_space' => 'story', 'hw_space_id' => (string) $story_space_id],
                    ['hw_space', 'hw_space_id']
                );
            }
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only query params
            $comm = isset($_GET['hw_community']) ? sanitize_title((string) wp_unslash($_GET['hw_community'])) : '';
            if ($comm !== '') {
                return hw_seo_build_canonical_url($base, ['hw_community' => $comm], ['hw_community']);
            }
            $genre = isset($_GET['hw_genre']) ? sanitize_title((string) wp_unslash($_GET['hw_genre'])) : '';
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            if ($genre !== '') {
                return hw_seo_build_canonical_url($base, ['hw_genre' => $genre], ['hw_genre']);
            }
            return hw_seo_build_canonical_url($base);
        }

        if (function_exists('is_singular') && is_singular()) {
            $id = (int) get_the_ID();
            $perm = $id > 0 ? (string) get_permalink($id) : '';
            if ($perm !== '') {
                return hw_seo_build_canonical_url($perm);
            }
        }

        return hw_seo_resolve_request_base_url();
    }
}

if (!function_exists('hw_seo_filter_canonical_url')) {
    /**
     * @param string       $canonical_url
     * @param WP_Post|null $post
     * @return string
     */
    function hw_seo_filter_canonical_url($canonical_url, $post = null) {
        if (is_admin()) {
            return (string) $canonical_url;
        }
        if (hw_seo_is_private_surface()) {
            return '';
        }
        $resolved = hw_seo_canonical_url();
        return $resolved !== '' ? $resolved : (string) $canonical_url;
    }
}

if (!function_exists('hw_seo_canonical_output')) {
    /**
     * Emit a single <link rel="canonical"> on public surfaces (WP's rel_canonical
     * is removed to prevent duplicates while keeping get_canonical_url filtered).
     */
    function hw_seo_canonical_output(): void {
        if (is_admin() || hw_seo_is_private_surface()) {
            return;
        }
        $url = hw_seo_canonical_url();
        if ($url === '') {
            return;
        }
        echo '<link rel="canonical" href="' . esc_url($url) . '" />' . "\n";
    }
}

/* ============================================================
   PER-STORY CHAPTER RSS FEED (/story/{slug}/feed/)
============================================================ */

if (!function_exists('hw_seo_story_feed_url')) {
    /**
     * @param int|string $story_id
     */
    function hw_seo_story_feed_url($story_id): string {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $slug = (string) get_post_field('post_name', $story_id);
        if ($slug === '') {
            return '';
        }
        return (string) home_url('/story/' . rawurlencode($slug) . '/feed/');
    }
}

if (!function_exists('hw_seo_story_feed_link_output')) {
    function hw_seo_story_feed_link_output(): void {
        if (is_admin() || hw_seo_is_private_surface() || !is_singular('story')) {
            return;
        }
        $id = (int) get_the_ID();
        $feed_url = hw_seo_story_feed_url($id);
        if ($feed_url === '') {
            return;
        }
        $title = sprintf(
            /* translators: %s: story title */
            __('%s — Chapters RSS Feed', 'default'),
            (string) get_the_title($id)
        );
        echo '<link rel="alternate" type="application/rss+xml" title="' . esc_attr($title) . '" href="' . esc_url($feed_url) . '" />' . "\n";
    }
}

if (!function_exists('hw_seo_rss_chapter_teaser')) {
    /**
     * Enforce the anti-piracy 35-word chapter teaser lock for per-story RSS feeds.
     * Mirrors hw_anti_piracy_lock_rss_chapter() without requiring global $post.
     */
    function hw_seo_rss_chapter_teaser(string $content, string $chapter_url, int $max_words = 35): string {
        $max_words = max(1, $max_words);
        $plain = function_exists('wp_strip_all_tags')
            ? (string) wp_strip_all_tags($content)
            : strip_tags($content);
        $plain = trim((string) preg_replace('/\s+/u', ' ', $plain));

        if (function_exists('wp_trim_words')) {
            $teaser = (string) wp_trim_words($plain, $max_words, '…');
        } else {
            $words = $plain === '' ? [] : (preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: []);
            $teaser = count($words) > $max_words
                ? implode(' ', array_slice($words, 0, $max_words)) . '…'
                : implode(' ', $words);
        }

        $cta = function_exists('__')
            ? (string) __('Read the full chapter on HearthWrite →', 'default')
            : 'Read the full chapter on HearthWrite →';
        $esc_html = static function (string $s): string {
            return function_exists('esc_html')
                ? (string) esc_html($s)
                : htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $esc_url = static function (string $s): string {
            return function_exists('esc_url')
                ? (string) esc_url($s)
                : htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };

        return '<p>' . $esc_html($teaser) . '</p><p><a href="' . $esc_url($chapter_url) . '">' . $esc_html($cta) . '</a></p>';
    }
}

if (!function_exists('hw_seo_build_story_rss_xml')) {
    /**
     * Pure RSS 2.0 XML builder for a story's chapter feed.
     *
     * @param array{title:string,link:string,feed_url:string,description?:string,language?:string,last_build_ts?:int} $channel
     * @param list<array{title:string,link:string,guid?:string,pub_ts:int,content:string}> $items
     */
    function hw_seo_build_story_rss_xml(array $channel, array $items): string {
        $xml_esc = static function (string $value): string {
            return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };
        $cdata_safe = static function (string $html): string {
            return str_replace(']]>', ']]]]><![CDATA[>', $html);
        };

        $title = (string) ($channel['title'] ?? 'HearthWrite');
        $link = (string) ($channel['link'] ?? '');
        $feed_url = (string) ($channel['feed_url'] ?? '');
        $description = (string) ($channel['description'] ?? '');
        $language = (string) ($channel['language'] ?? 'en-US');
        $last_ts = (int) ($channel['last_build_ts'] ?? time());
        if ($last_ts <= 0) {
            $last_ts = time();
        }

        $out = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $out .= "<rss version=\"2.0\" xmlns:atom=\"http://www.w3.org/2005/Atom\">\n";
        $out .= "  <channel>\n";
        $out .= '    <title>' . $xml_esc($title) . "</title>\n";
        $out .= '    <link>' . $xml_esc($link) . "</link>\n";
        $out .= '    <description>' . $xml_esc($description) . "</description>\n";
        $out .= '    <language>' . $xml_esc($language) . "</language>\n";
        $out .= '    <lastBuildDate>' . $xml_esc(gmdate(DATE_RSS, $last_ts)) . "</lastBuildDate>\n";
        if ($feed_url !== '') {
            $out .= '    <atom:link href="' . $xml_esc($feed_url) . "\" rel=\"self\" type=\"application/rss+xml\" />\n";
        }

        foreach ($items as $item) {
            $item_title = (string) ($item['title'] ?? '');
            $item_link = (string) ($item['link'] ?? '');
            $item_guid = (string) ($item['guid'] ?? $item_link);
            $pub_ts = (int) ($item['pub_ts'] ?? $last_ts);
            if ($pub_ts <= 0) {
                $pub_ts = $last_ts;
            }
            $teaser_html = hw_seo_rss_chapter_teaser((string) ($item['content'] ?? ''), $item_link, 35);

            $out .= "    <item>\n";
            $out .= '      <title>' . $xml_esc($item_title) . "</title>\n";
            $out .= '      <link>' . $xml_esc($item_link) . "</link>\n";
            $out .= '      <guid isPermaLink="true">' . $xml_esc($item_guid) . "</guid>\n";
            $out .= '      <pubDate>' . $xml_esc(gmdate(DATE_RSS, $pub_ts)) . "</pubDate>\n";
            $out .= '      <description><![CDATA[' . $cdata_safe($teaser_html) . "]]></description>\n";
            $out .= "    </item>\n";
        }

        $out .= "  </channel>\n";
        $out .= "</rss>\n";
        return $out;
    }
}

if (!function_exists('hw_seo_story_feed_register_routes')) {
    function hw_seo_story_feed_register_routes(): void {
        add_rewrite_rule('^story/([^/]+)/feed/?$', 'index.php?hw_story_feed=$matches[1]', 'top');
    }
}

if (!function_exists('hw_seo_story_feed_query_vars')) {
    /**
     * @param array<int,string> $vars
     * @return array<int,string>
     */
    function hw_seo_story_feed_query_vars($vars) {
        if (!is_array($vars)) {
            $vars = [];
        }
        $vars[] = 'hw_story_feed';
        return $vars;
    }
}

if (!function_exists('hw_seo_story_feed_slug_from_request_path')) {
    function hw_seo_story_feed_slug_from_request_path(): string {
        $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '';
        if ($uri === '') {
            return '';
        }
        $parsed = function_exists('wp_parse_url') ? wp_parse_url($uri) : parse_url($uri);
        $path = is_array($parsed) && isset($parsed['path']) ? (string) $parsed['path'] : '';
        if ($path === '') {
            return '';
        }
        $rel = hw_seo_strip_home_prefix_path($path, (string) home_url('/'));
        if (!preg_match('#^/story/([^/]+)/feed/?$#i', $rel, $m)) {
            return '';
        }
        return sanitize_title((string) ($m[1] ?? ''));
    }
}

if (!function_exists('hw_seo_story_feed_parse_request')) {
    /**
     * Fallback parser so /story/{slug}/feed/ resolves even before a rewrite flush.
     *
     * @param mixed $wp
     */
    function hw_seo_story_feed_parse_request($wp): void {
        if (!($wp instanceof WP)) {
            return;
        }
        $slug = isset($wp->query_vars['hw_story_feed'])
            ? sanitize_title((string) $wp->query_vars['hw_story_feed'])
            : '';
        if ($slug === '') {
            $slug = hw_seo_story_feed_slug_from_request_path();
            if ($slug !== '') {
                $wp->query_vars['hw_story_feed'] = $slug;
                unset($wp->query_vars['story'], $wp->query_vars['name'], $wp->query_vars['pagename'], $wp->query_vars['feed']);
            }
        }
    }
}

if (!function_exists('hw_seo_render_story_feed')) {
    /**
     * Serve per-story chapter RSS 2.0 feed for /story/{slug}/feed/ or ?hw_story_feed={slug}.
     */
    function hw_seo_render_story_feed(): void {
        if (is_admin()) {
            return;
        }
        $slug = sanitize_title((string) get_query_var('hw_story_feed'));
        if ($slug === '') {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only public feed param
            $slug = isset($_GET['hw_story_feed']) ? sanitize_title((string) wp_unslash($_GET['hw_story_feed'])) : '';
        }
        if ($slug === '') {
            return;
        }

        $stories = get_posts([
            'post_type' => 'story',
            'name' => $slug,
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'no_found_rows' => true,
        ]);
        $story = (is_array($stories) && !empty($stories) && $stories[0] instanceof WP_Post) ? $stories[0] : null;
        if (!$story) {
            global $wp_query;
            if ($wp_query instanceof WP_Query) {
                $wp_query->set_404();
            }
            status_header(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Story feed not found.';
            exit;
        }

        $story_id = (int) $story->ID;
        $chapter_posts = get_posts([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'posts_per_page' => 50,
            'orderby' => ['date' => 'DESC', 'ID' => 'DESC'],
            'no_found_rows' => true,
            'meta_query' => [
                'relation' => 'OR',
                ['key' => 'story', 'value' => $story_id],
                ['key' => 'story_id', 'value' => $story_id],
            ],
        ]);

        $items = [];
        $latest_ts = (int) get_post_modified_time('U', true, $story_id);
        foreach ((array) $chapter_posts as $ch) {
            if (!($ch instanceof WP_Post)) {
                continue;
            }
            $cid = (int) $ch->ID;
            if (function_exists('hw_chapter_is_gated') && hw_chapter_is_gated($cid)) {
                continue;
            }
            $pub_ts = (int) get_post_time('U', true, $cid);
            if ($pub_ts > $latest_ts) {
                $latest_ts = $pub_ts;
            }
            $items[] = [
                'title' => (string) get_the_title($cid),
                'link' => (string) get_permalink($cid),
                'guid' => (string) get_permalink($cid),
                'pub_ts' => $pub_ts,
                'content' => (string) $ch->post_content,
            ];
            if (count($items) >= 30) {
                break;
            }
        }

        $lang = (string) get_bloginfo('language');
        if ($lang === '') {
            $lang = 'en-US';
        }
        $story_title = (string) get_the_title($story_id);
        $site_name = hw_seo_site_name() ?: 'HearthWrite';
        $xml = hw_seo_build_story_rss_xml([
            'title' => $story_title . ' — ' . $site_name,
            'link' => (string) get_permalink($story_id),
            'feed_url' => hw_seo_story_feed_url($story_id),
            'description' => hw_seo_story_description($story_id),
            'language' => $lang,
            'last_build_ts' => $latest_ts > 0 ? $latest_ts : time(),
        ], $items);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        status_header(200);
        header('Content-Type: application/rss+xml; charset=UTF-8');
        header('Cache-Control: public, max-age=900');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Properly XML-escaped inside hw_seo_build_story_rss_xml().
        echo $xml;
        exit;
    }
}

/* ============================================================
   AI-CRAWLER ROBOTS.TXT DEFENSE
============================================================ */

if (!function_exists('hw_seo_ai_crawler_bots')) {
    /**
     * Major AI training and scraping bots disallowed on /story/ and /chapter/.
     * Standard search indexers (Googlebot, Bingbot) remain unrestricted.
     *
     * @return list<string>
     */
    function hw_seo_ai_crawler_bots(): array {
        return [
            'GPTBot',
            'ChatGPT-User',
            'OAI-SearchBot',
            'CCBot',
            'ClaudeBot',
            'Claude-Web',
            'anthropic-ai',
            'Google-Extended',
            'Bytespider',
            'Applebot-Extended',
            'PerplexityBot',
            'Amazonbot',
            'Meta-ExternalAgent',
            'Diffbot',
            'Cohere-ai',
        ];
    }
}

if (!function_exists('hw_seo_filter_robots_txt')) {
    /**
     * Append AI training/scraping bot Disallow rules for /story/ and /chapter/
     * while preserving Googlebot/Bingbot search indexing.
     *
     * @param string      $output
     * @param bool|string $public
     */
    function hw_seo_filter_robots_txt($output, $public = true): string {
        unset($public);
        $output = (string) $output;
        if (strpos($output, '# HearthWrite AI Crawler Defense') !== false) {
            return $output;
        }
        $lines = [
            '',
            '# HearthWrite AI Crawler Defense',
        ];
        foreach (hw_seo_ai_crawler_bots() as $bot) {
            $lines[] = 'User-agent: ' . $bot;
            $lines[] = 'Disallow: /story/';
            $lines[] = 'Disallow: /chapter/';
            $lines[] = '';
        }
        return rtrim($output) . "\n" . implode("\n", $lines);
    }
}

if (function_exists('add_filter')) {
    add_filter('robots_txt', 'hw_seo_filter_robots_txt', 50, 2);
}
