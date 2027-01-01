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
     * @param bool|null $logged_in_override Optional explicit auth state (used for shared public catalog).
     * @return array<string,string>
     */
    function hw_home_default_cta(?bool $logged_in_override = null) {
        $nav_urls = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];
        $communities = !empty($nav_urls['communities']) ? (string) $nav_urls['communities'] : home_url('/communities/');
        $register = function_exists('hw_home_register_url') ? hw_home_register_url() : (function_exists('wp_registration_url') ? wp_registration_url() : home_url('/wp-login.php?action=register'));
        $logged_in = $logged_in_override !== null ? $logged_in_override : is_user_logged_in();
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

if (!function_exists('hw_home_build_h3_public_section')) {
    /**
     * Pure public H3 section (zero per-user queries, safe to share across all users).
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function hw_home_build_h3_public_section(array $payload) {
        if (!function_exists('hw_home_h3_lists')) return $payload;
        $lists = hw_home_h3_lists();
        $rows = is_array($lists['rows'] ?? null) ? $lists['rows'] : [];
        if (!empty($rows) && function_exists('hw_stories_with_reader_atlas')) {
            $atlas_map = (array) hw_stories_with_reader_atlas(array_keys($rows));
            foreach ($atlas_map as $asid => $has) {
                if ($has && isset($rows[(int) $asid])) {
                    $rows[(int) $asid]['has_atlas'] = true;
                }
            }
        }
        $hero = [];
        $pool = [];
        foreach (['featured_stories', 'popular', 'trending'] as $key) {
            foreach ((array) ($payload[$key] ?? []) as $card) {
                if (is_array($card) && empty($card['is_dummy']) && !empty($card['id'])) $pool[] = (int) $card['id'];
            }
        }
        $by_reads = array_keys($rows);
        usort($by_reads, static function ($a, $b) use ($rows) {
            return [$rows[$b]['readers'], $rows[$b]['views']] <=> [$rows[$a]['readers'], $rows[$a]['views']];
        });
        foreach (array_merge($pool, $by_reads) as $sid) {
            if (count($hero) >= 10) break;
            if (isset($rows[$sid]) && !in_array($sid, $hero, true)) $hero[] = $sid;
        }
        if ($hero !== [] && function_exists('hw_discovery_prime_story_caches')) hw_discovery_prime_story_caches($hero, 'story');
        $hero_meta = [];
        foreach ($hero as $sid) {
            $chapter_count = isset($rows[$sid]['chapters']) ? max(0, (int) $rows[$sid]['chapters']) : (function_exists('hw_home_get_story_chapter_count') ? max(0, (int) hw_home_get_story_chapter_count($sid)) : 0);
            $read_url = '';
            $first_id = absint(get_post_meta($sid, 'hw_first_chapter_id', true));
            if ($first_id > 0 && get_post_status($first_id) === 'publish') $read_url = (string) get_permalink($first_id);
            elseif (function_exists('hw_home_get_first_published_chapter_row')) { $first = hw_home_get_first_published_chapter_row($sid); $read_url = $first && !empty($first['url']) ? (string) $first['url'] : ''; }
            if ($read_url === '') $read_url = (string) $rows[$sid]['url'];
            $hero_meta[$sid] = ['opened' => false, 'chapter' => '', 'pct' => 0, 'left' => '', 'read_url' => $read_url, 'chapter_count' => $chapter_count, 'status' => 'none'];
        }
        $uids = [];
        foreach ((array) ($payload['rising_writers'] ?? []) as $w) $uids[] = (int) ($w['id'] ?? 0);
        foreach ((array) ($lists['authors'] ?? []) as $set) $uids[] = (int) $set['author_id'];
        foreach (['latest', 'new_this_week', 'trending', 'popular'] as $lk) {
            foreach ((array) ($payload[$lk] ?? []) as $card) {
                if (!is_array($card)) continue;
                $aid = (int) ($card['author_id'] ?? 0);
                if ($aid <= 0 && !empty($card['id'])) { $cid = (int) $card['id']; $aid = isset($rows[$cid]['author_id']) ? (int) $rows[$cid]['author_id'] : (int) get_post_field('post_author', $cid); }
                if ($aid > 0) $uids[] = $aid;
            }
        }
        $clean_uids = array_values(array_unique(array_filter(array_map('absint', $uids))));
        if ($clean_uids !== [] && function_exists('cache_users')) cache_users($clean_uids);
        $public_follow = [];
        foreach ($clean_uids as $uid) {
            $orphan = function_exists('hw_account_is_orphan_author') && hw_account_is_orphan_author($uid);
            $public_follow[$uid] = ['followable' => !$orphan, 'following' => false];
        }
        $nav = function_exists('hw_global_nav_urls') ? hw_global_nav_urls() : [];
        $payload['h3'] = [
            'stories' => $rows, 'order' => array_keys($rows), 'hero' => $hero, 'hero_meta' => $hero_meta,
            'opened' => [], 'continue_reading' => [],
            'library_url' => !empty($nav['library']) ? (string) $nav['library'] : home_url('/library/'),
            'genres' => $lists['genres'] ?? ['window' => 'all', 'items' => []],
            'authors' => $lists['authors'] ?? [],
            'follow' => $public_follow, 'saved_ids' => [], 'logged_in' => false,
            'login_url' => wp_login_url(home_url('/')),
            'genres_url' => !empty($nav['explore']) ? (string) $nav['explore'] : home_url('/explore/'),
            'footer' => function_exists('hw_home_h3_footer_links') ? hw_home_h3_footer_links() : [],
            'boost_help_url' => function_exists('hw_get_page_url_by_path') ? (string) hw_get_page_url_by_path('guidebook', '/guidebook/') : home_url('/guidebook/'),
        ];
        return $payload;
    }
}

if (!function_exists('hw_home_build_fast_continue_card')) {
    /**
     * Build a ContinueCard using primed story/chapter caches (zero N+1 WP_Query).
     *
     * @param int $story_id
     * @param string $last_at
     * @param array<string,mixed>|null $row_hint
     * @return array<string,mixed>|null
     */
    function hw_home_build_fast_continue_card(int $story_id, string $last_at = '', ?array $row_hint = null) {
        if ($story_id <= 0) return null;
        $story = is_array($row_hint) ? $row_hint : (function_exists('hw_home_get_story_card_data') ? hw_home_get_story_card_data($story_id) : null);
        if (!is_array($story) || empty($story['title'])) return null;
        $last_ch = function_exists('hw_get_last_read_chapter_id') ? (int) hw_get_last_read_chapter_id($story_id) : 0;
        $continue_url = function_exists('hw_get_continue_reading_url') ? (string) hw_get_continue_reading_url($story_id) : (string) ($story['url'] ?? '');
        if ($continue_url === '') $continue_url = (string) ($story['url'] ?? get_permalink($story_id));
        $chapter_ids_raw = get_post_meta($story_id, 'hw_story_chapter_ids', true);
        $chapter_ids = is_array($chapter_ids_raw) ? array_values(array_filter(array_map('absint', $chapter_ids_raw))) : (is_string($chapter_ids_raw) && $chapter_ids_raw !== '' && is_array($dec = json_decode($chapter_ids_raw, true)) ? array_values(array_filter(array_map('absint', $dec))) : []);
        $total = count($chapter_ids) ?: max(0, (int) get_post_meta($story_id, 'hw_story_published_chapter_count', true));
        $preview_cid = ($last_ch > 0 && get_post_status($last_ch) === 'publish') ? $last_ch : 0;
        if ($preview_cid <= 0) {
            $latest_id = absint(get_post_meta($story_id, 'hw_latest_chapter_id', true));
            $preview_cid = ($latest_id > 0 && get_post_status($latest_id) === 'publish') ? $latest_id : (!empty($chapter_ids) ? (int) $chapter_ids[0] : 0);
        }
        $last_title = $preview_cid > 0 ? (string) get_the_title($preview_cid) : '';
        $chapter_preview = $preview_cid > 0 ? (string) wp_trim_words(wp_strip_all_tags((string) get_post_field('post_content', $preview_cid)), 14, '…') : '';
        $pct = 0;
        if ($total > 0 && $last_ch > 0 && $chapter_ids !== []) {
            $idx = array_search($last_ch, $chapter_ids, true);
            if ($idx !== false) $pct = (int) max(1, min(100, round((($idx + 1) / $total) * 100)));
        }
        if ($last_title === '' && $total > 0) $last_title = sprintf(_n('%d chapter', '%d chapters', $total, 'default'), $total);
        $last_hours = ($last_at !== '' && ($ts = strtotime($last_at))) ? max(1, (int) floor((current_time('timestamp') - $ts) / HOUR_IN_SECONDS)) : 0;
        return [
            'id' => $story_id, 'title' => (string) $story['title'], 'cover' => (string) ($story['cover'] ?? ''),
            'url' => $continue_url, 'author' => (string) ($story['author'] ?? ''), 'last_chapter' => $last_title,
            'chapter_preview' => $chapter_preview, 'last_hours' => $last_hours, 'progress' => $pct,
        ];
    }
}

if (!function_exists('hw_home_build_public_catalog')) {
    /**
     * Pure public homepage catalog JSON (safe to cache and share across guests AND logged-in users).
     *
     * @return array<string,mixed>
     */
    function hw_home_build_public_catalog() {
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
        $continue_items = [];
        $continue = null;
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
        $latest_source = hw_home_hydrate_snapshot_ids($recent_ids, 24);
        $latest = hw_home_enrich_update_cards($latest_source, 24);
        $followed_updates = [];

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
            is_array($hidden_gems) ? $hidden_gems : []
        )));
        if (function_exists('hw_home_attach_genre_showcase_stories')) {
            $genres = hw_home_attach_genre_showcase_stories(is_array($genres) ? $genres : [], $genre_pools);
        }

        $library_url = function_exists('hw_get_page_url_by_path')
            ? (string) hw_get_page_url_by_path('library', '/library/')
            : home_url('/library/');

        $payload = [
            'hero_slides' => array_values($hero_slides),
            'prompt' => is_array($prompt) ? $prompt : [],
            'genres' => is_array($genres) ? $genres : [],
            'popular_tags' => is_array($popular_tags) ? $popular_tags : [],
            'featured_stories' => $featured_stories,
            'continue' => $continue ?: null,
            'continue_items' => $continue_items,
            'reading_ritual' => [
                'streak_days' => 0,
                'in_progress' => 0,
                'library_url' => $library_url,
                'continue_url' => $library_url,
                'week_marks' => array_fill(0, 7, 0),
            ],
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
            'cta' => hw_home_default_cta(false),
        ];

        if (function_exists('hw_home_r14_most_boosted')) {
            $payload['most_boosted'] = hw_home_r14_most_boosted(7);
        }
        if (function_exists('hw_home_h3_attach_legacy_list_keys')) {
            $payload = hw_home_h3_attach_legacy_list_keys($payload);
        }
        if (function_exists('hw_home_r14_apply_homepage_exclusions')) {
            $payload = hw_home_r14_apply_homepage_exclusions($payload);
        }
        $payload = hw_home_build_h3_public_section($payload);
        // Viewer-scoped promos and sponsored hero slides are overlaid per request outside shared cache.
        $payload['promos'] = [];
        return $payload;
    }
}

if (!function_exists('hw_home_get_public_catalog_cached')) {
    /**
     * Fetch or populate the shared public homepage catalog (120s TTL, used by guests + logged-in).
     *
     * @param bool|null $cache_hit
     * @return array<string,mixed>
     */
    function hw_home_get_public_catalog_cached(&$cache_hit = null) {
        $cache_hit = false;
        $allow_cache = !(function_exists('is_preview') && is_preview())
            && !(defined('HW_HOME_LOW_DATA_MODE') && HW_HOME_LOW_DATA_MODE);
        $cache_key = '';
        if ($allow_cache) {
            $ver = function_exists('hw_discovery_guest_cache_version')
                ? hw_discovery_guest_cache_version()
                : max(1, (int) get_option('hw_discovery_guest_cache_ver', 1));
            $react_flag = (function_exists('hw_homepage_react_enabled') && hw_homepage_react_enabled()) ? '1' : '0';
            $cache_key = 'hw_home_public_catalog_v2_' . $ver . '_r' . $react_flag;
            $cached = get_transient($cache_key);
            if (is_array($cached) && empty($cached['flags']['preview_fill']) && isset($cached['h3'])) {
                $cache_hit = true;
                return $cached;
            }
        }
        $catalog = hw_home_build_public_catalog();
        if ($allow_cache && $cache_key !== '' && is_array($catalog) && empty($catalog['flags']['preview_fill'])) {
            set_transient($cache_key, $catalog, 120);
        }
        return $catalog;
    }
}

if (!function_exists('hw_home_overlay_user_state')) {
    /**
     * Overlay ONLY lightweight per-user state onto the shared public catalog (2-5 batched SQL queries).
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    function hw_home_overlay_user_state(array $payload) {
        $logged_in = is_user_logged_in();
        $reader_key = function_exists('hw_peek_user_or_guest_key')
            ? sanitize_text_field((string) hw_peek_user_or_guest_key())
            : (($logged_in || !empty($_COOKIE['hw_guest_key'])) && function_exists('hw_current_user_or_guest_key')
                ? sanitize_text_field((string) hw_current_user_or_guest_key())
                : '');

        $payload['cta'] = hw_home_default_cta($logged_in);

        $h3 = is_array($payload['h3'] ?? null) ? $payload['h3'] : [];
        $rows = is_array($h3['stories'] ?? null) ? $h3['stories'] : (is_object($h3['stories'] ?? null) ? (array) $h3['stories'] : []);

        // 1. Batched opened story IDs (1-2 indexed SQL queries, zero N+1 continue URL lookups).
        $opened_raw = [];
        $opened_ts = [];
        if ($reader_key !== '') {
            global $wpdb;
            if (function_exists('hw_table_name')) {
                $itbl = hw_table_name('hw_reader_interactions');
                if (function_exists('hw_table_exists') ? hw_table_exists($itbl) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $itbl)) === $itbl)) {
                    $irows = $wpdb->get_results($wpdb->prepare(
                        "SELECT story_id, updated_at FROM %i WHERE reader_key=%s AND interaction_type='chapter_progress' AND story_id>0 ORDER BY updated_at DESC LIMIT 40",
                        $itbl, $reader_key
                    ), ARRAY_A);
                    foreach ($irows ?: [] as $ir) {
                        $sid = (int) ($ir['story_id'] ?? 0);
                        if ($sid > 0 && !isset($opened_ts[$sid])) {
                            $opened_raw[] = $sid;
                            $opened_ts[$sid] = (string) ($ir['updated_at'] ?? '');
                        }
                    }
                }
            }
            if (count($opened_raw) < 12 && function_exists('hw_tracking_table')) {
                $stbl = hw_tracking_table('hw_tracking_state');
                if (function_exists('hw_table_exists') ? hw_table_exists($stbl) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $stbl)) === $stbl)) {
                    $srows = $wpdb->get_results($wpdb->prepare(
                        "SELECT story_id, MAX(last_opened_at) AS last_at FROM %i WHERE reader_key=%s AND story_id>0 GROUP BY story_id ORDER BY last_at DESC LIMIT 40",
                        $stbl, $reader_key
                    ), ARRAY_A);
                    foreach ($srows ?: [] as $sr) {
                        $sid = (int) ($sr['story_id'] ?? 0);
                        if ($sid > 0 && !isset($opened_ts[$sid])) {
                            $opened_raw[] = $sid;
                            $opened_ts[$sid] = (string) ($sr['last_at'] ?? '');
                        }
                    }
                }
            }
        }

        $opened_h3 = [];
        foreach ($opened_raw as $sid) {
            if (isset($rows[$sid])) {
                $opened_h3[] = $sid;
            }
        }

        // 2. Hero order: prepend last opened story if present in H3 catalog.
        $hero = is_array($h3['hero'] ?? null) ? array_map('intval', $h3['hero']) : [];
        if (!empty($opened_h3)) {
            $first_open = (int) $opened_h3[0];
            $hero = array_values(array_unique(array_merge([$first_open], $hero)));
            $hero = array_slice($hero, 0, 10);
        }

        // 3. Prime stories + continue-reading chapter IDs in 1 batch for continue cards + opened hero items.
        $need_continue_ids = array_values(array_unique(array_merge(
            array_slice($opened_raw, 0, 4),
            array_slice($opened_h3, 0, 12),
            array_values(array_intersect($hero, $opened_h3))
        )));
        if ($need_continue_ids !== []) {
            if (function_exists('hw_discovery_prime_story_caches')) {
                hw_discovery_prime_story_caches($need_continue_ids, 'story');
            }
            if ($reader_key !== '' && function_exists('hw_prime_continue_reading_cache')) {
                hw_prime_continue_reading_cache($need_continue_ids, $reader_key);
            }
        }
        $continue_cards_cache = [];
        $continue_items = [];
        foreach (array_slice($opened_raw, 0, 4) as $sid) {
            $card = hw_home_build_fast_continue_card($sid, (string) ($opened_ts[$sid] ?? ''), $rows[$sid] ?? null);
            if (is_array($card)) {
                $continue_cards_cache[$sid] = $card;
                $continue_items[] = $card;
            }
        }
        $continue = !empty($continue_items[0]) ? $continue_items[0] : null;
        $payload['continue'] = $continue;
        $payload['continue_items'] = $continue_items;

        $live_continue_count = count($continue_items);
        $ritual_url = !empty($continue['url']) ? (string) $continue['url'] : '';
        if (function_exists('hw_home_get_reading_ritual')) {
            $payload['reading_ritual'] = hw_home_get_reading_ritual($live_continue_count, $ritual_url);
        }

        // 4. Followed updates (fast empty short-circuit when user follows no stories).
        $followed = function_exists('hw_home_get_followed_update_stories')
            ? hw_home_get_followed_update_stories(5)
            : [];
        $followed_updates = (!empty($followed) && function_exists('hw_home_enrich_update_cards'))
            ? hw_home_enrich_update_cards($followed, 24)
            : [];
        if ($followed_updates !== [] && function_exists('hw_home_r14_filter_cards')) {
            $followed_updates = hw_home_r14_filter_cards($followed_updates);
        }
        $payload['followed_updates'] = $followed_updates;

        // 5. Batched reader statuses (1 SQL query) + hero_meta + h3.continue_reading + h3.follow (1 SQL query).
        if ($h3 !== []) {
            $status_ids = $hero;
            foreach (['latest', 'followed_updates'] as $lk) {
                foreach ((array) ($payload[$lk] ?? []) as $card) {
                    if (is_array($card) && empty($card['is_dummy']) && !empty($card['id'])) {
                        $status_ids[] = (int) $card['id'];
                    }
                }
            }
            $status_ids = array_values(array_unique(array_filter($status_ids)));
            $status_map = ($reader_key !== '' && $status_ids !== [] && function_exists('hw_db_get_reader_statuses_for_stories'))
                ? hw_db_get_reader_statuses_for_stories($status_ids, $reader_key, 'reader_status')
                : [];

            $hero_meta = is_array($h3['hero_meta'] ?? null) ? $h3['hero_meta'] : (is_object($h3['hero_meta'] ?? null) ? (array) $h3['hero_meta'] : []);
            $opened_set = array_fill_keys($opened_h3, true);
            $new_hero_meta = [];
            foreach ($hero as $sid) {
                $base_m = isset($hero_meta[$sid]) && is_array($hero_meta[$sid]) ? $hero_meta[$sid] : [
                    'opened' => false,
                    'chapter' => '',
                    'pct' => 0,
                    'left' => '',
                    'read_url' => (string) ($rows[$sid]['url'] ?? ''),
                    'chapter_count' => (int) ($rows[$sid]['chapters'] ?? 0),
                    'status' => 'none',
                ];
                $st = isset($status_map[$sid]) && (string) $status_map[$sid] !== '' ? (string) $status_map[$sid] : 'none';
                $base_m['status'] = $st;
                if (!empty($opened_set[$sid])) {
                    $base_m['opened'] = true;
                    $c = $continue_cards_cache[$sid] ?? hw_home_build_fast_continue_card($sid, (string) ($opened_ts[$sid] ?? ''), $rows[$sid] ?? null);
                    if (is_array($c)) {
                        $continue_cards_cache[$sid] = $c;
                        $pct = function_exists('hw_progress_pct') ? hw_progress_pct($c['progress'] ?? 0) : (int) floor((float) ($c['progress'] ?? 0));
                        $base_m['chapter'] = html_entity_decode((string) ($c['last_chapter'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $base_m['pct'] = $pct;
                        $base_m['left'] = function_exists('hw_home_h3_minutes_left')
                            ? hw_home_h3_minutes_left((int) ($rows[$sid]['words'] ?? 0), $pct)
                            : '';
                        if (!empty($c['url'])) {
                            $base_m['read_url'] = (string) $c['url'];
                        }
                    }
                }
                $new_hero_meta[$sid] = $base_m;
            }

            $continue_reading = [];
            if (count($opened_h3) >= 2) {
                foreach (array_slice($opened_h3, 0, 12) as $sid) {
                    if (!isset($rows[$sid])) {
                        continue;
                    }
                    $c = $continue_cards_cache[$sid] ?? hw_home_build_fast_continue_card($sid, (string) ($opened_ts[$sid] ?? ''), $rows[$sid]);
                    if (!is_array($c)) {
                        continue;
                    }
                    $pct = function_exists('hw_progress_pct') ? hw_progress_pct($c['progress'] ?? 0) : max(0, min(100, (int) floor((float) ($c['progress'] ?? 0))));
                    $has_new = false;
                    if ($pct < 100 && function_exists('hw_get_last_read_chapter_id')) {
                        $last_ch = (int) hw_get_last_read_chapter_id($sid);
                        $latest_ch = absint(get_post_meta($sid, 'hw_latest_chapter_id', true));
                        if ($last_ch > 0 && $latest_ch > 0 && $latest_ch !== $last_ch) {
                            $has_new = ((int) get_post_time('U', true, $latest_ch)) > ((int) get_post_time('U', true, $last_ch));
                        }
                    }
                    $continue_reading[] = [
                        'id' => $sid,
                        'title' => (string) $rows[$sid]['title'],
                        'author' => (string) $rows[$sid]['author'],
                        'cover' => (string) $rows[$sid]['cover'],
                        'cloth' => $rows[$sid]['cloth'],
                        'url' => (string) $rows[$sid]['url'],
                        'read_url' => !empty($c['url']) ? (string) $c['url'] : (string) $rows[$sid]['url'],
                        'chapter' => html_entity_decode((string) ($c['last_chapter'] ?? ''), ENT_QUOTES, 'UTF-8'),
                        'pct' => $pct,
                        'left' => function_exists('hw_home_h3_minutes_left') ? hw_home_h3_minutes_left((int) ($rows[$sid]['words'] ?? 0), $pct) : '',
                        'has_new' => $has_new,
                    ];
                }
            }

            $saved_ids = [];
            foreach ($status_map as $sid => $st) {
                if ((string) $st === 'want_to_read') {
                    $saved_ids[] = (int) $sid;
                }
            }

            $follow_uids = array_map('intval', array_keys(is_array($h3['follow'] ?? null) ? $h3['follow'] : (is_object($h3['follow'] ?? null) ? (array) $h3['follow'] : [])));
            foreach ($followed_updates as $fcard) {
                $aid = (int) ($fcard['author_id'] ?? 0);
                if ($aid > 0) {
                    $follow_uids[] = $aid;
                }
            }
            $h3['stories'] = (object) $rows;
            $h3['hero'] = $hero;
            $h3['hero_meta'] = (object) $new_hero_meta;
            $h3['opened'] = $opened_h3;
            $h3['continue_reading'] = $continue_reading;
            $h3['saved_ids'] = $saved_ids;
            $h3['logged_in'] = $logged_in;
            if (function_exists('hw_home_h3_follow_state')) {
                $h3['follow'] = (object) hw_home_h3_follow_state($follow_uids);
            }
            $payload['h3'] = $h3;
        }
        return function_exists('hw_home_overlay_personalization_rails')
            ? hw_home_overlay_personalization_rails($payload, $reader_key)
            : $payload;
    }
}

if (!function_exists('hw_home_build_public_payload')) {
    /**
     * Snapshot-hydrated homepage JSON using shared public catalog + lightweight per-user overlay.
     *
     * @param bool|null $cache_hit
     * @return array<string,mixed>
     */
    function hw_home_build_public_payload(&$cache_hit = null) {
        $payload = hw_home_get_public_catalog_cached($cache_hit);
        $is_anonymous = (get_current_user_id() === 0 && !is_user_logged_in() && empty($_COOKIE['hw_guest_key']));
        if ($is_anonymous) {
            if (isset($payload['h3']) && is_array($payload['h3'])) {
                $payload['h3']['stories'] = (object) ($payload['h3']['stories'] ?? []);
                $payload['h3']['hero_meta'] = (object) ($payload['h3']['hero_meta'] ?? []);
                $payload['h3']['follow'] = (object) ($payload['h3']['follow'] ?? []);
            }
            return function_exists('hw_home_attach_viewer_promos') ? hw_home_attach_viewer_promos($payload) : $payload;
        }
        $overlaid = hw_home_overlay_user_state($payload);
        return function_exists('hw_home_attach_viewer_promos') ? hw_home_attach_viewer_promos($overlaid) : $overlaid;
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
            $is_anonymous = hw_home_is_cacheable_guest_rest_request($request);
            $cache_hit = false;
            $payload = hw_home_build_public_payload($cache_hit);
            $response = rest_ensure_response($payload);
            $response->header('X-HW-Cache', $cache_hit ? ($is_anonymous ? 'HIT' : 'HIT-SHARED') : 'MISS');
            $pub_ok = ($is_anonymous && is_array($payload) && empty($payload['flags']['preview_fill']));
            $cc = (is_array($payload) && function_exists('hw_discovery_rest_cache_control'))
                ? hw_discovery_rest_cache_control($pub_ok, $payload)
                : (($pub_ok && empty($payload['promos']) && empty($payload['hero_slides'])) ? 'public, max-age=60, stale-while-revalidate=300' : 'private, no-store');
            $response->header('Cache-Control', $cc);
            return $response;
        },
        'permission_callback' => '__return_true',
    ]);
});
