<?php
/**
 * Reader onboarding data: genre tiles, stories, writers, and the tag catalog.
 *
 * @see docs/social-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_reader_onboarding_icon')) {
    function hw_reader_onboarding_icon(string $name): void {
        if (function_exists('hw_icon')) {
            echo hw_icon($name); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }
}

if (!function_exists('hw_reader_onboarding_genre_icon_key')) {
    /**
     * Resolve a genre slug or icon hint to a canonical HearthWrite pack icon key.
     */
    function hw_reader_onboarding_genre_icon_key(string $icon_hint = '', string $slug = ''): string {
        $hint = sanitize_key($icon_hint);
        if ($hint === 'genre-scifi') {
            $hint = 'genre-sci-fi';
        }
        $valid = [
            'genre-fantasy',
            'genre-sci-fi',
            'genre-romance',
            'genre-mystery',
            'genre-thriller',
            'genre-horror',
            'genre-adventure',
            'genre-action',
            'genre-drama',
            'genre-comedy',
        ];
        if (in_array($hint, $valid, true)) {
            return $hint;
        }
        $key = sanitize_title($slug);
        if ($key !== '' && function_exists('hw_collections_genre_bucket_key') && function_exists('hw_collections_genre_icon_name')) {
            $bucket = (string) hw_collections_genre_bucket_key($key);
            if ($bucket !== '') {
                $resolved = sanitize_key((string) hw_collections_genre_icon_name($bucket));
                if ($resolved === 'genre-scifi') {
                    $resolved = 'genre-sci-fi';
                }
                if (in_array($resolved, $valid, true)) {
                    return $resolved;
                }
            }
        }
        $fallback_map = [
            'fantasy' => 'genre-fantasy',
            'urban-fantasy' => 'genre-fantasy',
            'cozy-fantasy' => 'genre-fantasy',
            'progression-fantasy' => 'genre-fantasy',
            'progression' => 'genre-fantasy',
            'litrpg' => 'genre-fantasy',
            'sci-fi' => 'genre-sci-fi',
            'scifi' => 'genre-sci-fi',
            'science-fiction' => 'genre-sci-fi',
            'steampunk' => 'genre-sci-fi',
            'dystopian' => 'genre-sci-fi',
            'romance' => 'genre-romance',
            'mystery' => 'genre-mystery',
            'thriller' => 'genre-thriller',
            'horror' => 'genre-horror',
            'supernatural' => 'genre-horror',
            'adventure' => 'genre-adventure',
            'action' => 'genre-action',
            'drama' => 'genre-drama',
            'historical' => 'genre-drama',
            'slice-of-life' => 'genre-drama',
            'poetry' => 'genre-drama',
            'comedy' => 'genre-comedy',
        ];
        return $fallback_map[$key] ?? 'genre-adventure';
    }
}

if (!function_exists('hw_reader_onboarding_genre_icon_html')) {
    /**
     * Render the actual utilized HearthWrite gradient SVG genre icon via hw_pack_icon_html().
     */
    function hw_reader_onboarding_genre_icon_html(string $icon_hint = '', string $slug = '', int $size = 26, string $extra_class = ''): string {
        $pack_key = hw_reader_onboarding_genre_icon_key($icon_hint, $slug);
        if (function_exists('hw_pack_icon_html')) {
            $html = (string) hw_pack_icon_html($pack_key, trim('m2o-genre-pack-ico ' . $extra_class), $size);
            if ($html !== '') {
                return $html;
            }
        }
        if (function_exists('hw_icon')) {
            return (string) hw_icon($pack_key, trim('m2o-genre-pack-ico ' . $extra_class));
        }
        return '';
    }
}

if (!function_exists('hw_reader_onboarding_initials')) {
    function hw_reader_onboarding_initials(string $name): string {
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', trim($name));
        $parts = preg_split('/\s+/', trim((string) $clean)) ?: [];
        $letters = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            if ($part === '') {
                continue;
            }
            $letters .= function_exists('mb_substr') ? mb_substr((string) $part, 0, 1) : substr((string) $part, 0, 1);
        }
        $letters = function_exists('mb_strtoupper') ? mb_strtoupper($letters) : strtoupper($letters);
        return $letters !== '' ? $letters : 'HW';
    }
}

if (!function_exists('hw_reader_onboarding_taxonomy')) {
    function hw_reader_onboarding_taxonomy(string $which): string {
        $fallback = $which === 'genre' ? 'genre' : 'story_tag';
        $fn = $which === 'genre' ? 'hw_explore_get_genre_source' : 'hw_explore_get_tag_source';
        if (!function_exists($fn)) {
            return $fallback;
        }
        $source = $fn();
        if (is_array($source) && !empty($source['taxonomy'])) {
            return (string) $source['taxonomy'];
        }
        return $fallback;
    }
}

if (!function_exists('hw_reader_onboarding_cover')) {
    /**
     * Real cover URL for the Explore preview hatch.
     * Prefer the same thumbnail Home uses — spine helpers zero Project Gutenberg
     * auto-covers so cloth spines paint, which left empty dark boxes here.
     * Stock red-book / placeholder attachments are still treated as missing.
     */
    function hw_reader_onboarding_cover(int $story_id): string {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return '';
        }
        $cover = '';
        if (function_exists('hw_home_get_story_card_data')) {
            $card = hw_home_get_story_card_data($story_id);
            if (is_array($card)) {
                $cover = trim((string) ($card['cover'] ?? ''));
            }
        }
        if ($cover === '') {
            $thumb = get_the_post_thumbnail_url($story_id, 'large');
            $cover = is_string($thumb) ? $thumb : '';
        }
        if ($cover === '') {
            return '';
        }
        if (function_exists('hw_library_cover_is_generic') && hw_library_cover_is_generic($cover)) {
            return '';
        }
        if (stripos($cover, 'generic-book') !== false || stripos($cover, 'book-placeholder') !== false) {
            return '';
        }
        return $cover;
    }
}

if (!function_exists('hw_reader_onboarding_genre_tagline')) {
    /**
     * Short atmospheric tagline for a genre tile.
     */
    function hw_reader_onboarding_genre_tagline(string $slug): string {
        $map = [
            'fantasy' => __('Realms, magic & myth', 'default'),
            'sci-fi' => __('Stars, futures & wonder', 'default'),
            'science-fiction' => __('Stars, futures & wonder', 'default'),
            'romance' => __('Slow burns & heartbeats', 'default'),
            'mystery' => __('Clues, shadows & secrets', 'default'),
            'thriller' => __('Tension at every turn', 'default'),
            'horror' => __('Lanterns in the dark', 'default'),
            'litrpg' => __('Levels, quests & progression', 'default'),
            'progression' => __('Grind, growth & mastery', 'default'),
            'progression-fantasy' => __('Grind, growth & mastery', 'default'),
            'slice-of-life' => __('Quiet moments & warmth', 'default'),
            'historical' => __('Eras past, vividly told', 'default'),
            'adventure' => __('Open roads & daring', 'default'),
            'action' => __('Steel, speed & stakes', 'default'),
            'comedy' => __('Wit, charm & levity', 'default'),
            'drama' => __('Deep stakes & human arcs', 'default'),
            'urban-fantasy' => __('Hidden magic in city lights', 'default'),
            'cozy-fantasy' => __('Warm hearths & gentle quests', 'default'),
            'steampunk' => __('Brass, steam & clockwork', 'default'),
            'dystopian' => __('Fractured worlds & defiance', 'default'),
            'supernatural' => __('Beyond the veil', 'default'),
            'poetry' => __('Verse, rhythm & cadence', 'default'),
        ];
        $key = sanitize_title($slug);
        return $map[$key] ?? __('Original serials & tales', 'default');
    }
}

if (!function_exists('hw_reader_onboarding_dye_index')) {
    /**
     * Deterministic cloth-binding tone bucket (1-6) for coverless stories.
     */
    function hw_reader_onboarding_dye_index(int $story_id): int {
        return (($story_id * 7 + 3) % 6) + 1;
    }
}

if (!function_exists('hw_reader_onboarding_genre_tiles')) {
    /**
     * @return list<array{slug:string,name:string,icon:string,tagline:string}>
     */
    function hw_reader_onboarding_genre_tiles(): array {
        $terms = function_exists('hw_homepage_genre_entry_tiles') ? hw_homepage_genre_entry_tiles(8) : [];
        $tiles = [];
        if (is_array($terms)) {
            foreach ($terms as $term) {
                if (!is_array($term)) {
                    continue;
                }
                $slug = sanitize_key((string) ($term['slug'] ?? ''));
                $name = trim((string) ($term['name'] ?? ''));
                if ($slug === '' || $name === '') {
                    continue;
                }
                $tiles[] = [
                    'slug' => $slug,
                    'name' => $name,
                    'icon' => hw_reader_onboarding_genre_icon_key((string) ($term['icon'] ?? ''), $slug),
                    'tagline' => hw_reader_onboarding_genre_tagline($slug),
                ];
            }
        }
        return $tiles;
    }
}

if (!function_exists('hw_reader_onboarding_story_ids')) {
    /**
     * One published-story id list for the preview, the library cards, and the writers.
     *
     * @param list<string> $prefer_genres
     * @return list<int>
     */
    function hw_reader_onboarding_story_ids(int $viewer_id, array $prefer_genres): array {
        $genre_tax = hw_reader_onboarding_taxonomy('genre');
        $query = [
            'post_type' => 'story',
            'post_status' => 'publish',
            'numberposts' => 16,
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'ids',
            'no_found_rows' => true,
            'author__not_in' => [$viewer_id],
        ];
        $prefer = [];
        foreach ($prefer_genres as $slug) {
            $key = sanitize_title((string) $slug);
            if ($key !== '') {
                $prefer[] = $key;
            }
        }
        $ids = [];
        if ($prefer && taxonomy_exists($genre_tax)) {
            $matched = get_posts($query + [
                'tax_query' => [[
                    'taxonomy' => $genre_tax,
                    'field' => 'slug',
                    'terms' => $prefer,
                ]],
            ]);
            if (is_array($matched)) {
                foreach ($matched as $id) {
                    $ids[] = (int) $id;
                }
            }
        }
        $recent = get_posts($query);
        if (is_array($recent)) {
            foreach ($recent as $id) {
                $id = (int) $id;
                if (!in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }
        $unique = [];
        foreach ($ids as $id) {
            if ($id > 0 && !in_array($id, $unique, true)) {
                $unique[] = $id;
            }
        }
        return array_slice($unique, 0, 24);
    }
}

if (!function_exists('hw_reader_onboarding_story_rows')) {
    /**
     * @param list<int> $story_ids
     * @return list<array{id:int,title:string,author:string,excerpt:string,cover:string,dye:int,genres:list<string>,genre:string,genre_slug:string,genre_icon:string,tags:list<string>,tag_slugs:list<string>,status:string}>
     */
    function hw_reader_onboarding_story_rows(int $viewer_id, array $story_ids): array {
        $ids = [];
        foreach ($story_ids as $id) {
            $id = (int) $id;
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        if (!$ids) {
            return [];
        }
        if (function_exists('_prime_post_caches')) {
            _prime_post_caches($ids, true, false);
        }
        $statuses = [];
        if (function_exists('hw_db_get_reader_statuses_for_stories')) {
            $map = hw_db_get_reader_statuses_for_stories($ids, 'user_' . $viewer_id);
            if (is_array($map)) {
                $statuses = $map;
            }
        }
        $genre_tax = hw_reader_onboarding_taxonomy('genre');
        $tag_tax = hw_reader_onboarding_taxonomy('tag');
        $rows = [];
        foreach ($ids as $story_id) {
            $title = get_the_title($story_id);
            if (!is_string($title) || $title === '') {
                continue;
            }
            $genre_slugs = [];
            $genre_name = '';
            $primary_genre_slug = '';
            $genre_terms = taxonomy_exists($genre_tax) ? get_the_terms($story_id, $genre_tax) : [];
            if (is_array($genre_terms)) {
                foreach ($genre_terms as $term) {
                    if (!$term instanceof WP_Term) {
                        continue;
                    }
                    $genre_slugs[] = (string) $term->slug;
                    if ($genre_name === '') {
                        $genre_name = (string) $term->name;
                        $primary_genre_slug = (string) $term->slug;
                    }
                }
            }
            $tag_names = [];
            $tag_slugs = [];
            $tag_terms = taxonomy_exists($tag_tax) ? get_the_terms($story_id, $tag_tax) : [];
            if (is_array($tag_terms)) {
                foreach ($tag_terms as $term) {
                    if (!$term instanceof WP_Term) {
                        continue;
                    }
                    $tag_names[] = (string) $term->name;
                    $tag_slugs[] = (string) $term->slug;
                    if (count($tag_names) >= 4) {
                        break;
                    }
                }
            }
            $status = sanitize_key((string) ($statuses[$story_id] ?? ''));
            if ($status === 'none') {
                $status = '';
            }
            $author_id = (int) get_post_field('post_author', $story_id);
            $author_name = $author_id > 0 ? trim((string) get_the_author_meta('display_name', $author_id)) : '';
            $raw_excerpt = trim((string) get_post_field('post_excerpt', $story_id));
            if ($raw_excerpt === '') {
                $raw_excerpt = wp_strip_all_tags((string) get_post_field('post_content', $story_id));
            }
            $excerpt = $raw_excerpt !== '' ? wp_trim_words($raw_excerpt, 18, '…') : '';
            $rows[] = [
                'id' => $story_id,
                'title' => $title,
                'author' => $author_name,
                'excerpt' => $excerpt,
                'cover' => hw_reader_onboarding_cover($story_id),
                'dye' => hw_reader_onboarding_dye_index($story_id),
                'genres' => $genre_slugs,
                'genre' => $genre_name,
                'genre_slug' => $primary_genre_slug,
                'genre_icon' => hw_reader_onboarding_genre_icon_key('', $primary_genre_slug),
                'tags' => $tag_names,
                'tag_slugs' => $tag_slugs,
                'status' => $status,
            ];
        }
        return $rows;
    }
}

if (!function_exists('hw_reader_onboarding_follower_counts')) {
    /**
     * @param list<int> $writer_ids
     * @return array<int,int>
     */
    function hw_reader_onboarding_follower_counts(array $writer_ids): array {
        $ids = [];
        foreach ($writer_ids as $id) {
            $id = (int) $id;
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        if (!$ids || !function_exists('hw_social_table')) {
            return [];
        }
        global $wpdb;
        $tbl = hw_social_table('hw_user_follows');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- dynamic IN (...) placeholders bound via array_merge.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT followee_id, COUNT(*) AS n FROM %i WHERE followee_id IN ($placeholders) GROUP BY followee_id",
            array_merge([$tbl], $ids)
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $counts = [];
        foreach ((array) $rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['followee_id'] ?? 0);
            if ($id > 0) {
                $counts[$id] = (int) ($row['n'] ?? 0);
            }
        }
        return $counts;
    }
}

if (!function_exists('hw_reader_onboarding_writers')) {
    /**
     * Writers of the shared story list. Follow state is hw_user_is_following only.
     *
     * @param list<int> $story_ids
     * @return list<array{id:int,name:string,initials:string,avatar:string,followers:int,following:bool,cover:string,dye:int,featured_title:string,featured_genre:string,featured_genre_slug:string,featured_genre_icon:string,bio:string}>
     */
    function hw_reader_onboarding_writers(int $user_id, array $story_ids): array {
        if (!function_exists('hw_social_messaging_enabled') || !hw_social_messaging_enabled()) {
            return [];
        }
        $picked = [];
        foreach ($story_ids as $story_id) {
            $story_id = (int) $story_id;
            if ($story_id <= 0) {
                continue;
            }
            $writer_id = (int) get_post_field('post_author', $story_id);
            if ($writer_id <= 0 || $writer_id === $user_id || isset($picked[$writer_id])) {
                continue;
            }
            $picked[$writer_id] = $story_id;
            if (count($picked) >= 6) {
                break;
            }
        }
        if (!$picked) {
            return [];
        }
        $writer_ids = array_map('intval', array_keys($picked));
        if (function_exists('cache_users')) {
            cache_users($writer_ids);
        }
        $follower_counts = hw_reader_onboarding_follower_counts($writer_ids);
        $genre_tax = hw_reader_onboarding_taxonomy('genre');
        $writers = [];
        foreach ($picked as $writer_id => $story_id) {
            $writer_id = (int) $writer_id;
            $writer = get_userdata($writer_id);
            if (!$writer instanceof WP_User) {
                continue;
            }
            $name = (string) $writer->display_name;
            if ($name === '') {
                continue;
            }
            $bio = function_exists('hw_profile_get_bio')
                ? trim((string) hw_profile_get_bio($writer_id))
                : trim((string) get_user_meta($writer_id, 'hw_profile_bio', true));
            $bio = $bio !== '' ? wp_trim_words(wp_strip_all_tags($bio), 14, '…') : '';
            $featured_title = trim((string) get_the_title((int) $story_id));
            $featured_genre = '';
            $featured_genre_slug = '';
            if (taxonomy_exists($genre_tax)) {
                $gterms = get_the_terms((int) $story_id, $genre_tax);
                if (is_array($gterms) && !empty($gterms[0]) && $gterms[0] instanceof WP_Term) {
                    $featured_genre = (string) $gterms[0]->name;
                    $featured_genre_slug = (string) $gterms[0]->slug;
                }
            }
            $writers[] = [
                'id' => $writer_id,
                'name' => $name,
                'initials' => hw_reader_onboarding_initials($name),
                'avatar' => function_exists('hw_profile_avatar_url') ? (string) hw_profile_avatar_url($writer_id, 96) : '',
                'followers' => (int) ($follower_counts[$writer_id] ?? 0),
                'following' => function_exists('hw_user_is_following') && hw_user_is_following($user_id, $writer_id),
                'cover' => hw_reader_onboarding_cover((int) $story_id),
                'dye' => hw_reader_onboarding_dye_index((int) $story_id),
                'featured_title' => $featured_title,
                'featured_genre' => $featured_genre,
                'featured_genre_slug' => $featured_genre_slug,
                'featured_genre_icon' => hw_reader_onboarding_genre_icon_key('', $featured_genre_slug),
                'bio' => $bio,
            ];
        }
        return $writers;
    }
}

if (!function_exists('hw_reader_onboarding_tag_catalog')) {
    /**
     * Tag groups from Explore's filter-schema transient when it is warm.
     *
     * @return array<string,mixed>
     */
    function hw_reader_onboarding_tag_catalog(): array {
        $cached = get_transient('hw_explore_filter_schema_v2');
        if (is_array($cached) && isset($cached['tag_categories']) && is_array($cached['tag_categories'])) {
            return $cached['tag_categories'];
        }
        if (!function_exists('hw_explore_get_tags')) {
            return [];
        }
        $fresh = hw_explore_get_tags();
        return is_array($fresh) ? $fresh : [];
    }
}

if (!function_exists('hw_reader_onboarding_tags')) {
    /**
     * @return array{groups:list<array{slug:string,label:string,pill:string,tags:list<array{slug:string,name:string}>}>,hidden:list<array{slug:string,name:string}>,total:int}
     */
    function hw_reader_onboarding_tags(): array {
        $catalog = hw_reader_onboarding_tag_catalog();
        $defs = function_exists('hw_story_tag_category_defs') ? hw_story_tag_category_defs() : [];
        $pills = [
            'trope' => __('Tropes', 'default'),
            'setting' => __('Setting', 'default'),
            'tone' => __('Tone', 'default'),
            'narrative_style' => __('Style', 'default'),
            'theme' => __('Themes', 'default'),
        ];
        $groups = [];
        $total = 0;
        foreach ($pills as $slug => $pill) {
            $rows = $catalog[$slug] ?? [];
            if (!is_array($rows) || !$rows) {
                continue;
            }
            $tags = [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['name'] ?? ''));
                $tag_slug = sanitize_title((string) ($row['slug'] ?? ''));
                if ($name === '' || $tag_slug === '') {
                    continue;
                }
                $tags[] = ['slug' => $tag_slug, 'name' => $name];
            }
            if (!$tags) {
                continue;
            }
            $label = is_array($defs) && isset($defs[$slug]) ? (string) $defs[$slug] : $pill;
            $groups[] = [
                'slug' => $slug,
                'label' => $label,
                'pill' => $pill,
                'tags' => $tags,
            ];
            $total += count($tags);
        }
        $hidden = [];
        $flags = $catalog['content_flag'] ?? [];
        if (is_array($flags)) {
            foreach ($flags as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['name'] ?? ''));
                $tag_slug = sanitize_title((string) ($row['slug'] ?? ''));
                if ($name === '' || $tag_slug === '') {
                    continue;
                }
                $hidden[] = ['slug' => $tag_slug, 'name' => $name];
            }
        }
        return ['groups' => $groups, 'hidden' => $hidden, 'total' => $total];
    }
}

if (!function_exists('hw_reader_onboarding_shelf_counts')) {
    /**
     * Shelf sizes for this reader. One grouped count, no story rows.
     *
     * @return array{want_to_read:int,currently_reading:int,completed:int,on_hold:int}
     */
    function hw_reader_onboarding_shelf_counts(string $reader_key): array {
        $counts = [
            'want_to_read' => 0,
            'currently_reading' => 0,
            'completed' => 0,
            'on_hold' => 0,
        ];
        if ($reader_key === '' || !function_exists('hw_table_name')) {
            return $counts;
        }
        global $wpdb;
        $tbl = hw_table_name('hw_reader_interactions');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
            return $counts;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT interaction_value, COUNT(*) AS n FROM %i WHERE reader_key = %s AND interaction_type = %s AND interaction_value IN (%s, %s, %s, %s) GROUP BY interaction_value",
            $tbl,
            $reader_key,
            'reader_status',
            'want_to_read',
            'currently_reading',
            'completed',
            'on_hold'
        ), ARRAY_A);
        foreach ((array) $rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = sanitize_key((string) ($row['interaction_value'] ?? ''));
            if (!array_key_exists($key, $counts)) {
                continue;
            }
            $counts[$key] = (int) ($row['n'] ?? 0);
        }
        return $counts;
    }
}

if (!function_exists('hw_reader_onboarding_communities_v2_enabled')) {
    function hw_reader_onboarding_communities_v2_enabled(): bool {
        if (!function_exists('hw_communities_v2_expansion_enabled')) {
            $react = dirname(__DIR__) . '/social/HearthWriteSocialReact.php';
            if (is_readable($react)) require_once $react;
        }
        return function_exists('hw_communities_v2_expansion_enabled') && hw_communities_v2_expansion_enabled();
    }
}

if (!function_exists('hw_reader_onboarding_matched_communities')) {
    /**
     * Dark-launched matchmaker: returns active communities matching hw_reader_genre_prefs,
     * preferring recent activity and open prompts. Always returns [] when flag is OFF.
     *
     * @return list<array{id:int,slug:string,name:string,description:string,category_key:string,member_count:int,open_prompts:int,last_active_at:string,genre_matched:bool,joined:bool,url:string}>
     */
    function hw_reader_onboarding_matched_communities(int $user_id, int $limit = 3): array {
        if (!hw_reader_onboarding_communities_v2_enabled()) return [];
        $limit = max(1, min(10, absint($limit)));
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb)) return [];

        $prefix = isset($wpdb->prefix) ? (string) $wpdb->prefix : 'wp_';
        $tbl = function_exists('hw_social_v2_table') ? (string) hw_social_v2_table('hw_communities') : ($prefix . 'hw_communities');
        $exists = function_exists('hw_table_exists') ? (bool) hw_table_exists($tbl) : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) === $tbl);
        if (!$exists) return [];

        $raw_prefs = function_exists('hw_profile_reader_genre_prefs')
            ? hw_profile_reader_genre_prefs($user_id)
            : (function_exists('get_user_meta') ? get_user_meta($user_id, 'hw_reader_genre_prefs', true) : []);
        $prefs = [];
        foreach ((is_array($raw_prefs) ? $raw_prefs : []) as $slug) {
            $k = sanitize_key((string) $slug);
            if ($k !== '') {
                $prefs[$k] = true;
                if ($k === 'sci-fi') $prefs['science-fiction'] = true;
                if ($k === 'science-fiction') $prefs['sci-fi'] = true;
            }
        }
        $pref_keys = array_keys($prefs);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT id, slug, name, description, category_key, member_count, settings, updated_at FROM %i WHERE status = 'active' ORDER BY member_count DESC, updated_at DESC LIMIT 50",
            $tbl
        ), ARRAY_A);
        if ($rows === []) return [];

        $ids = array_values(array_filter(array_map(static fn($r) => absint($r['id'] ?? 0), $rows)));
        $open_prompts = [];
        $last_active = [];
        $joined = [];
        if ($ids !== []) {
            $ph = implode(',', array_fill(0, count($ids), '%d'));
            $has_tbl = static fn(string $t): bool => (function_exists('hw_table_exists') && hw_table_exists($t)) || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            if ($has_tbl($prefix . 'hw_community_prompts')) {
                foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT community_id, COUNT(*) AS n FROM %i WHERE community_id IN ({$ph}) AND status = 'open' GROUP BY community_id", array_merge([$prefix . 'hw_community_prompts'], $ids)), ARRAY_A) as $pr) {
                    $open_prompts[absint($pr['community_id'] ?? 0)] = absint($pr['n'] ?? 0);
                }
            }
            if ($has_tbl($prefix . 'hw_social_posts')) {
                foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT community_id, MAX(created_at) AS last_at FROM %i WHERE community_id IN ({$ph}) AND status = 'visible' GROUP BY community_id", array_merge([$prefix . 'hw_social_posts'], $ids)), ARRAY_A) as $ar) {
                    $last_active[absint($ar['community_id'] ?? 0)] = (string) ($ar['last_at'] ?? '');
                }
            }
            if ($user_id > 0 && $has_tbl($prefix . 'hw_community_memberships')) {
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN() placeholder list built with array_fill('%d') and bound via array_merge().
                foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT community_id FROM %i WHERE user_id = %d AND status = 'active' AND community_id IN ({$ph})", array_merge([$prefix . 'hw_community_memberships', $user_id], $ids))) as $jid) {
                    $joined[absint($jid)] = true;
                }
            }
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        }

        $now_ts = function_exists('current_time') ? (int) current_time('timestamp') : time();
        $scored = [];
        foreach ($rows as $row) {
            $cid = absint($row['id'] ?? 0);
            if ($cid <= 0) continue;
            $slug = sanitize_title((string) ($row['slug'] ?? ''));
            $settings = json_decode((string) ($row['settings'] ?? ''), true);
            if (!is_array($settings)) $settings = [];
            $haystack = strtolower($slug . ' ' . (string) ($row['name'] ?? '') . ' ' . (string) ($row['category_key'] ?? '') . ' ' . (string) ($settings['genre_slug'] ?? ''));
            $genre_matched = false;
            foreach ($pref_keys as $pk) {
                if (str_contains($haystack, $pk) || str_contains($haystack, str_replace('-', ' ', $pk))) {
                    $genre_matched = true;
                    break;
                }
            }
            $prompts_n = (int) ($open_prompts[$cid] ?? 0);
            $last_at = (string) ($last_active[$cid] ?? '');
            $last_ts = $last_at !== '' ? (int) strtotime($last_at) : 0;
            $score = ($genre_matched ? 100 : 0) + min(30, $prompts_n * 10)
                + ($last_ts > 0 ? (($now_ts - $last_ts) <= 2592000 ? 25 : 10) : 0) + min(20, absint($row['member_count'] ?? 0));
            $scored[] = ['score' => $score, 'item' => [
                'id' => $cid, 'slug' => $slug, 'name' => (string) ($row['name'] ?? ''),
                'description' => wp_trim_words(wp_strip_all_tags((string) ($row['description'] ?? '')), 18, '…'),
                'category_key' => sanitize_key((string) ($row['category_key'] ?? '')),
                'member_count' => absint($row['member_count'] ?? 0), 'open_prompts' => $prompts_n,
                'last_active_at' => $last_at, 'genre_matched' => $genre_matched, 'joined' => !empty($joined[$cid]),
                'url' => home_url('/communities/?hw_community=' . rawurlencode($slug)),
            ]];
        }
        usort($scored, static fn(array $a, array $b): int => ($b['score'] <=> $a['score']) ?: ($b['item']['member_count'] <=> $a['item']['member_count']));
        return array_map(static fn(array $e): array => $e['item'], array_slice($scored, 0, $limit));
    }
}

if (!function_exists('hw_reader_onboarding_step5_html')) {
    /** Optional dark-launched Step 5 ("Join a hall") markup; empty string when flag is OFF. */
    function hw_reader_onboarding_step5_html(int $user_id, int $step, string $library_url, string $explore_url, string $skip_url, string $ajax, string $nonce): string {
        if (!hw_reader_onboarding_communities_v2_enabled()) return '';
        $halls = hw_reader_onboarding_matched_communities($user_id, 3);
        $html = '<div class="m2o-stage" data-hw-reader-onboard-step="5"' . ($step === 5 ? '' : ' hidden') . '><div class="m2o-cols"><section class="lib-slab m2o-main">'
            . '<header class="csh"><h2 class="cst" tabindex="-1">' . esc_html__('Join a hall', 'default') . '</h2>'
            . '<div class="cshr"><a class="cbtn sm" href="' . esc_url($skip_url) . '">' . esc_html__('Skip for now', 'default') . '</a></div></header>';
        if ($halls !== []) {
            $html .= '<div class="m2o-writer-grid" data-hw-onboard-halls>';
            foreach ($halls as $hall) {
                $is_joined = !empty($hall['joined']);
                $cid = (int) $hall['id'];
                $html .= '<article class="md-well m2o-writer-card' . ($is_joined ? ' is-followed' : '') . '" data-hw-onboard-hall="' . esc_attr((string) $cid) . '">'
                    . '<div class="m2o-writer-info"><div class="m2o-writer-head"><div class="m2o-writer-id"><b>' . esc_html($hall['name']) . '</b>'
                    . '<span class="m2o-writer-meta">' . esc_html(sprintf(__('%s members', 'default'), number_format_i18n($hall['member_count']))) . '</span></div>'
                    . '<button type="button" class="cbtn sm' . ($is_joined ? ' is-active' : '') . '" data-hw-onboard-community-join data-ajax-action="hw_social_community_join" data-community-id="' . esc_attr((string) $cid) . '" data-ajax-url="' . esc_url($ajax) . '" data-nonce="' . esc_attr($nonce) . '" aria-pressed="' . ($is_joined ? 'true' : 'false') . '"' . ($is_joined ? ' disabled' : '') . '>' . esc_html($is_joined ? __('Joined', 'default') : __('Join', 'default')) . '</button></div>'
                    . ($hall['description'] !== '' ? '<p class="m2o-writer-bio">' . esc_html($hall['description']) . '</p>' : '') . '</div></article>';
            }
            $html .= '</div>';
        } else {
            $html .= '<p class="m2o-empty">' . esc_html__('Explore community halls once you enter your Library.', 'default') . '</p>';
        }
        return $html . '<div class="m2o-bar m2o-bar--finale"><button type="button" class="cbtn" data-hw-reader-step-back>' . esc_html__('Back', 'default') . '</button>'
            . '<div class="m2o-finale-cta-group"><a class="cbtn" href="' . esc_url($explore_url) . '">' . esc_html__('Browse Explore', 'default') . '</a>'
            . '<a class="cbtn pri" href="' . esc_url($library_url) . '">' . esc_html__('Enter Your Library', 'default') . '</a></div></div></section></div></div>';
    }
}
