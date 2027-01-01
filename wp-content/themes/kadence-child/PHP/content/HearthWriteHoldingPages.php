<?php
/**
 * Hide empty holding pages from navigation, menus, sitemap, and internal links.
 * Also excludes private app pages & paywalled advance chapters from wp-sitemap.xml
 * and registers custom sitemaps for Collections archives, public Rec Lists, and public Profiles.
 * The WordPress pages stay published. No database writes.
 *
 * @package HearthWrite
 */

if (!function_exists('hw_holding_page_slugs')) {
    /**
     * Published pages kept in WordPress with no public content yet.
     * Hidden from nav, menus, sitemap, and internal links. Not removed.
     *
     * @return list<string>
     */
    function hw_holding_page_slugs() {
        return ['contests', 'for-authors'];
    }
}

if (!function_exists('hw_sitemap_excluded_page_slugs')) {
    /**
     * Holding pages plus private app/account pages excluded from wp-sitemap.xml.
     *
     * @return list<string>
     */
    function hw_sitemap_excluded_page_slugs() {
        return array_values(array_unique(array_merge(
            hw_holding_page_slugs(),
            [
                'wallet',
                'settings',
                'studio',
                'messages',
                'notifications',
                'cosmetics',
                'library',
                'login',
                'register',
                'creator-onboarding',
            ]
        )));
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

if (!function_exists('hw_sitemap_excluded_page_ids')) {
    /**
     * Resolve page IDs excluded from the pages XML sitemap.
     *
     * @return list<int>
     */
    function hw_sitemap_excluded_page_ids() {
        $ids = [];
        foreach (hw_sitemap_excluded_page_slugs() as $slug) {
            $page = get_page_by_path($slug);
            if ($page instanceof WP_Post) {
                $ids[] = (int) $page->ID;
            }
        }
        return array_values(array_unique($ids));
    }
}

if (!function_exists('hw_sitemap_chapter_ungated_meta_query')) {
    /**
     * Meta query clause matching chapters that are NOT currently behind a paywall gate.
     *
     * @param string|null $now_mysql UTC datetime string (YYYY-MM-DD HH:MM:SS).
     * @return array<string,mixed>
     */
    function hw_sitemap_chapter_ungated_meta_query(?string $now_mysql = null): array {
        $now = ($now_mysql !== null && $now_mysql !== '') ? $now_mysql : gmdate('Y-m-d H:i:s');
        return [
            'relation' => 'OR',
            [
                'key' => 'hw_chapter_paid_gate',
                'compare' => 'NOT EXISTS',
            ],
            [
                'key' => 'hw_chapter_paid_gate',
                'value' => '1',
                'compare' => '!=',
            ],
            [
                'relation' => 'AND',
                [
                    'key' => 'hw_chapter_public_release_at',
                    'value' => '',
                    'compare' => '!=',
                ],
                [
                    'key' => 'hw_chapter_public_release_at',
                    'value' => $now,
                    'compare' => '<=',
                    'type' => 'DATETIME',
                ],
            ],
        ];
    }
}

if (!function_exists('hw_sitemap_gated_chapter_ids')) {
    /**
     * Fetch currently gated chapter IDs via an indexed meta_key lookup on hw_chapter_paid_gate.
     * Returns null when DB is unavailable or gated count exceeds threshold (caller falls back to meta_query).
     *
     * @return list<int>|null
     */
    function hw_sitemap_gated_chapter_ids(): ?array {
        static $cached = false;
        if ($cached !== false) {
            return $cached;
        }
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || empty($wpdb->postmeta)) {
            return null;
        }
        $rows = $wpdb->get_results(
            "SELECT pm.post_id, rel.meta_value AS release_at
             FROM {$wpdb->postmeta} pm
             LEFT JOIN {$wpdb->postmeta} rel
               ON rel.post_id = pm.post_id AND rel.meta_key = 'hw_chapter_public_release_at'
             WHERE pm.meta_key = 'hw_chapter_paid_gate'
               AND pm.meta_value = '1'
             LIMIT 501",
            ARRAY_A
        );
        if (!is_array($rows)) {
            $cached = null;
            return null;
        }
        if (count($rows) > 500) {
            $cached = null;
            return null;
        }
        $now = time();
        $gated = [];
        foreach ($rows as $row) {
            $cid = (int) ($row['post_id'] ?? 0);
            if ($cid <= 0) {
                continue;
            }
            $release = trim((string) ($row['release_at'] ?? ''));
            if ($release !== '') {
                $ts = strtotime($release);
                if ($ts !== false && $ts <= $now) {
                    continue;
                }
            }
            $gated[] = $cid;
        }
        $cached = array_values(array_unique($gated));
        return $cached;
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
     * Filter core post sitemaps:
     * - page: exclude holding pages + private app pages
     * - chapter: exclude paywalled advance chapters
     *
     * @param array<string,mixed> $args
     * @param string              $post_type
     * @return array<string,mixed>
     */
    function hw_holding_pages_sitemap_args($args, $post_type) {
        if (!is_array($args)) {
            return [];
        }

        if ($post_type === 'page') {
            $ids = hw_sitemap_excluded_page_ids();
            if ($ids === []) {
                return $args;
            }
            $existing = isset($args['post__not_in']) && is_array($args['post__not_in']) ? $args['post__not_in'] : [];
            $args['post__not_in'] = array_values(array_unique(array_merge($existing, $ids)));
            return $args;
        }

        if ($post_type === 'chapter') {
            if (function_exists('hw_paid_chapters_enabled') && !hw_paid_chapters_enabled()) {
                return $args;
            }
            $gated_ids = hw_sitemap_gated_chapter_ids();
            if (is_array($gated_ids)) {
                if (!empty($gated_ids)) {
                    $existing = isset($args['post__not_in']) && is_array($args['post__not_in']) ? $args['post__not_in'] : [];
                    $args['post__not_in'] = array_values(array_unique(array_merge($existing, $gated_ids)));
                }
                return $args;
            }
            $clause = hw_sitemap_chapter_ungated_meta_query();
            if (isset($args['meta_query']) && is_array($args['meta_query']) && !empty($args['meta_query'])) {
                $args['meta_query'] = [
                    'relation' => 'AND',
                    $args['meta_query'],
                    $clause,
                ];
            } else {
                $args['meta_query'] = [$clause];
            }
            return $args;
        }

        return $args;
    }
}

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

/* ============================================================
   CUSTOM XML SITEMAP PROVIDERS (Collections, Rec Lists, Profiles)
============================================================ */

if (!function_exists('hw_sitemap_collection_urls')) {
    /**
     * Collect canonical /collections/{slug}/ URLs from hw_collection_archive_config_map().
     *
     * @return list<array{loc:string}>
     */
    function hw_sitemap_collection_urls(): array {
        if (!function_exists('hw_collection_archive_config_map')) {
            return [];
        }
        $cfg_map = hw_collection_archive_config_map();
        if (!is_array($cfg_map)) {
            return [];
        }
        $urls = [];
        foreach (array_keys($cfg_map) as $slug) {
            $slug = sanitize_title((string) $slug);
            if ($slug === '') {
                continue;
            }
            $loc = function_exists('hw_collection_archive_route_base_url')
                ? (string) hw_collection_archive_route_base_url($slug)
                : (string) home_url('/collections/' . rawurlencode($slug) . '/');
            $urls[] = ['loc' => $loc];
        }
        return $urls;
    }
}

if (!function_exists('hw_sitemap_filter_core_providers')) {
    /**
     * Disable core /author/ users sitemap so private/registered accounts do not leak
     * and crawlers use our public /profile/?user=N sitemap provider instead.
     *
     * @param mixed  $provider
     * @param string $name
     * @return mixed
     */
    function hw_sitemap_filter_core_providers($provider, $name) {
        if ($name === 'users') {
            return false;
        }
        return $provider;
    }
}

if (class_exists('WP_Sitemaps_Provider')) {
    if (!class_exists('HW_Collections_Sitemap_Provider')) {
        class HW_Collections_Sitemap_Provider extends WP_Sitemaps_Provider {
            public function __construct() {
                // WP core sitemap rewrite rule requires lowercase ASCII letters only ([a-z]+).
                $this->name = 'hwcollections';
                $this->object_type = 'hwcollections';
            }

            public function get_url_list($page_num, $object_subtype = '') {
                $urls = hw_sitemap_collection_urls();
                if (empty($urls)) {
                    return [];
                }
                $max = max(1, (int) wp_sitemaps_get_max_urls($this->object_type));
                $offset = max(0, ((int) $page_num - 1) * $max);
                return array_slice($urls, $offset, $max);
            }

            public function get_max_num_pages($object_subtype = '') {
                $count = count(hw_sitemap_collection_urls());
                if ($count <= 0) {
                    return 0;
                }
                $max = max(1, (int) wp_sitemaps_get_max_urls($this->object_type));
                return (int) ceil($count / $max);
            }
        }
    }

    if (!class_exists('HW_RecLists_Sitemap_Provider')) {
        class HW_RecLists_Sitemap_Provider extends WP_Sitemaps_Provider {
            public function __construct() {
                $this->name = 'hwreclists';
                $this->object_type = 'hwreclists';
            }

            /**
             * @return array{lists:string,items:string}|null
             */
            private function tables(): ?array {
                global $wpdb;
                if (!isset($wpdb) || !is_object($wpdb) || !function_exists('hw_table_name')) {
                    return null;
                }
                $lists = hw_table_name('hw_reader_lists');
                $items = hw_table_name('hw_reader_list_items');
                $exists = function_exists('hw_table_exists')
                    ? (hw_table_exists($lists) && hw_table_exists($items))
                    : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lists)) === $lists
                        && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $items)) === $items);
                return $exists ? ['lists' => $lists, 'items' => $items] : null;
            }

            public function get_url_list($page_num, $object_subtype = '') {
                global $wpdb;
                $t = $this->tables();
                if ($t === null) {
                    return [];
                }
                $max = max(1, (int) wp_sitemaps_get_max_urls($this->object_type));
                $offset = max(0, ((int) $page_num - 1) * $max);
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT l.id, l.updated_at, l.created_at
                         FROM %i l
                         INNER JOIN %i li ON li.list_id = l.id
                         INNER JOIN {$wpdb->posts} p ON p.ID = li.story_id AND p.post_type = 'story' AND p.post_status = 'publish'
                         WHERE l.is_public = 1
                         GROUP BY l.id, l.updated_at, l.created_at
                         HAVING COUNT(DISTINCT p.ID) >= 1
                         ORDER BY l.updated_at DESC, l.id DESC
                         LIMIT %d OFFSET %d",
                        $t['lists'],
                        $t['items'],
                        $max,
                        $offset
                    ),
                    ARRAY_A
                );
                if (!is_array($rows) || empty($rows)) {
                    return [];
                }
                $urls = [];
                foreach ($rows as $row) {
                    $id = absint($row['id'] ?? 0);
                    if ($id <= 0) {
                        continue;
                    }
                    $loc = function_exists('hw_custom_list_share_url')
                        ? (string) hw_custom_list_share_url($id)
                        : add_query_arg('rec_list', $id, home_url('/collections/'));
                    $entry = ['loc' => $loc];
                    $stamp = (string) ($row['updated_at'] ?: $row['created_at'] ?: '');
                    if ($stamp !== '') {
                        $ts = strtotime($stamp);
                        if ($ts) {
                            $entry['lastmod'] = gmdate('c', $ts);
                        }
                    }
                    $urls[] = $entry;
                }
                return $urls;
            }

            public function get_max_num_pages($object_subtype = '') {
                global $wpdb;
                $t = $this->tables();
                if ($t === null) {
                    return 0;
                }
                $count = (int) $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(*) FROM (
                            SELECT l.id
                            FROM %i l
                            INNER JOIN %i li ON li.list_id = l.id
                            INNER JOIN {$wpdb->posts} p ON p.ID = li.story_id AND p.post_type = 'story' AND p.post_status = 'publish'
                            WHERE l.is_public = 1
                            GROUP BY l.id
                            HAVING COUNT(DISTINCT p.ID) >= 1
                        ) sub",
                        $t['lists'],
                        $t['items']
                    )
                );
                if ($count <= 0) {
                    return 0;
                }
                $max = max(1, (int) wp_sitemaps_get_max_urls($this->object_type));
                return (int) ceil($count / $max);
            }
        }
    }

    if (!class_exists('HW_Profiles_Sitemap_Provider')) {
        class HW_Profiles_Sitemap_Provider extends WP_Sitemaps_Provider {
            public function __construct() {
                $this->name = 'hwprofiles';
                $this->object_type = 'hwprofiles';
            }

            public function get_url_list($page_num, $object_subtype = '') {
                global $wpdb;
                if (!isset($wpdb) || !is_object($wpdb)) {
                    return [];
                }
                $max = max(1, (int) wp_sitemaps_get_max_urls($this->object_type));
                $offset = max(0, ((int) $page_num - 1) * $max);

                $user_ids = $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT DISTINCT u.ID
                         FROM {$wpdb->users} u
                         LEFT JOIN {$wpdb->usermeta} priv
                           ON priv.user_id = u.ID AND priv.meta_key = 'hw_privacy_profile_visibility'
                         LEFT JOIN {$wpdb->usermeta} orphan
                           ON orphan.user_id = u.ID AND orphan.meta_key = 'hw_is_orphan_author'
                         WHERE (priv.meta_value IS NULL OR priv.meta_value = '' OR priv.meta_value = 'public')
                           AND (orphan.meta_value IS NULL OR orphan.meta_value != '1')
                           AND (
                               EXISTS (
                                   SELECT 1 FROM {$wpdb->posts} p
                                   WHERE p.post_author = u.ID
                                     AND p.post_type = 'story'
                                     AND p.post_status = 'publish'
                               )
                               OR priv.meta_value = 'public'
                           )
                         ORDER BY u.ID ASC
                         LIMIT %d OFFSET %d",
                        $max,
                        $offset
                    )
                );
                if (!is_array($user_ids) || empty($user_ids)) {
                    return [];
                }
                $urls = [];
                foreach ($user_ids as $raw_uid) {
                    $uid = absint($raw_uid);
                    if ($uid <= 0) {
                        continue;
                    }
                    if (function_exists('hw_account_is_orphan_author') && hw_account_is_orphan_author($uid)) {
                        continue;
                    }
                    if (function_exists('hw_seo_profile_is_public') && !hw_seo_profile_is_public($uid)) {
                        continue;
                    }
                    $loc = function_exists('hw_profile_url_for_user')
                        ? (string) hw_profile_url_for_user($uid)
                        : add_query_arg('user', $uid, home_url('/profile/'));
                    $urls[] = ['loc' => $loc];
                }
                return $urls;
            }

            public function get_max_num_pages($object_subtype = '') {
                global $wpdb;
                if (!isset($wpdb) || !is_object($wpdb)) {
                    return 0;
                }
                $count = (int) $wpdb->get_var(
                    "SELECT COUNT(DISTINCT u.ID)
                     FROM {$wpdb->users} u
                     LEFT JOIN {$wpdb->usermeta} priv
                       ON priv.user_id = u.ID AND priv.meta_key = 'hw_privacy_profile_visibility'
                     LEFT JOIN {$wpdb->usermeta} orphan
                       ON orphan.user_id = u.ID AND orphan.meta_key = 'hw_is_orphan_author'
                     WHERE (priv.meta_value IS NULL OR priv.meta_value = '' OR priv.meta_value = 'public')
                       AND (orphan.meta_value IS NULL OR orphan.meta_value != '1')
                       AND (
                           EXISTS (
                               SELECT 1 FROM {$wpdb->posts} p
                               WHERE p.post_author = u.ID
                                 AND p.post_type = 'story'
                                 AND p.post_status = 'publish'
                           )
                           OR priv.meta_value = 'public'
                       )"
                );
                if ($count <= 0) {
                    return 0;
                }
                $max = max(1, (int) wp_sitemaps_get_max_urls($this->object_type));
                return (int) ceil($count / $max);
            }
        }
    }
}

if (!function_exists('hw_sitemap_register_custom_providers')) {
    function hw_sitemap_register_custom_providers(): void {
        if (!function_exists('wp_register_sitemap_provider') || !class_exists('WP_Sitemaps_Provider')) {
            return;
        }
        if (class_exists('HW_Collections_Sitemap_Provider')) {
            wp_register_sitemap_provider('hwcollections', new HW_Collections_Sitemap_Provider());
        }
        if (class_exists('HW_RecLists_Sitemap_Provider')) {
            wp_register_sitemap_provider('hwreclists', new HW_RecLists_Sitemap_Provider());
        }
        if (class_exists('HW_Profiles_Sitemap_Provider')) {
            wp_register_sitemap_provider('hwprofiles', new HW_Profiles_Sitemap_Provider());
        }
    }
}

if (function_exists('add_filter')) {
    add_filter('wp_sitemaps_posts_query_args', 'hw_holding_pages_sitemap_args', 10, 2);
    add_filter('wp_sitemaps_add_provider', 'hw_sitemap_filter_core_providers', 10, 2);
    add_filter('wp_nav_menu_objects', 'hw_holding_pages_nav_objects');
    add_filter('wp_list_pages_excludes', 'hw_holding_pages_list_excludes');
    add_filter('the_content', 'hw_strip_holding_page_anchors', 20);
    add_filter('widget_text', 'hw_strip_holding_page_anchors');
    add_filter('widget_custom_html_content', 'hw_strip_holding_page_anchors');
    add_filter('render_block', 'hw_holding_pages_render_block', 10, 2);
}

if (function_exists('add_action')) {
    add_action('init', 'hw_sitemap_register_custom_providers', 20);
}
