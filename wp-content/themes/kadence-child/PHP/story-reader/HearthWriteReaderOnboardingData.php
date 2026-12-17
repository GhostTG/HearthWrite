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

if (!function_exists('hw_reader_onboarding_initials')) {
    function hw_reader_onboarding_initials(string $name): string {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $letters .= function_exists('mb_substr') ? mb_substr((string) $part, 0, 1) : substr((string) $part, 0, 1);
        }
        $letters = strtoupper($letters);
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

if (!function_exists('hw_reader_onboarding_genre_tiles')) {
    /**
     * @return list<array{slug:string,name:string,icon:string}>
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
                    'icon' => sanitize_key((string) ($term['icon'] ?? 'book')),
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
            'numberposts' => 12,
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
     * @return list<array{id:int,title:string,cover:string,genres:list<string>,genre:string,tags:list<string>,tag_slugs:list<string>,status:string}>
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
            $genre_terms = taxonomy_exists($genre_tax) ? get_the_terms($story_id, $genre_tax) : [];
            if (is_array($genre_terms)) {
                foreach ($genre_terms as $term) {
                    if (!$term instanceof WP_Term) {
                        continue;
                    }
                    $genre_slugs[] = (string) $term->slug;
                    if ($genre_name === '') {
                        $genre_name = (string) $term->name;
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
            $rows[] = [
                'id' => $story_id,
                'title' => $title,
                'cover' => hw_reader_onboarding_cover($story_id),
                'genres' => $genre_slugs,
                'genre' => $genre_name,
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
     * @return list<array{id:int,name:string,initials:string,avatar:string,followers:int,following:bool,cover:string}>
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
            if (count($picked) >= 8) {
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
            $writers[] = [
                'id' => $writer_id,
                'name' => $name,
                'initials' => hw_reader_onboarding_initials($name),
                'avatar' => function_exists('hw_profile_avatar_url') ? (string) hw_profile_avatar_url($writer_id, 96) : '',
                'followers' => (int) ($follower_counts[$writer_id] ?? 0),
                'following' => function_exists('hw_user_is_following') && hw_user_is_following($user_id, $writer_id),
                'cover' => hw_reader_onboarding_cover((int) $story_id),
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
