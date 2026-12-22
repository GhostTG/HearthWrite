<?php
/**
 * Story page (clay S5): related-stories rail + shared CapStats helpers.
 *
 * Related = published stories that share a genre with the current story,
 * ranked by the stored popularity score (cheap meta reads, IDs cached in a
 * short transient). Cards show cover, title and CapStats only (rating, views,
 * chapters) — no author, no invented numbers. Zero stats are omitted.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_clay_icon')) {
    /**
     * Small inline icon set for the story page (stroke icons inherit currentColor).
     *
     * @param string $name star|eye|chapters|book|bookmark|search|heart|rise.
     * @return string
     */
    function hw_story_clay_icon($name) {
        $paths = [
            'star' => '<path d="M12 2.7l2.74 5.72 6.31.84-4.61 4.4 1.15 6.26L12 16.86l-5.59 3.06 1.15-6.26-4.61-4.4 6.31-.84L12 2.7z" fill="currentColor" fill-opacity="0.26"/>',
            'eye' => '<path d="M2.25 12c2.2-4.25 5.65-6.4 9.75-6.4s7.55 2.15 9.75 6.4c-2.2 4.25-5.65 6.4-9.75 6.4S4.45 16.25 2.25 12z" fill="currentColor" fill-opacity="0.10"/><circle cx="12" cy="12" r="3.2" fill="currentColor" fill-opacity="0.22"/><circle cx="12" cy="12" r="1.15" fill="currentColor" stroke="none"/>',
            'chapters' => '<path d="M3 5.6C3 4.72 3.72 4 4.6 4h5.1c1.27 0 2.3 1.03 2.3 2.3v13.2c-.6-.56-1.4-.9-2.3-.9H4.6A1.6 1.6 0 0 1 3 17V5.6z"/><path d="M21 5.6c0-.88-.72-1.6-1.6-1.6h-5.1C13.03 4 12 5.03 12 6.3v13.2c.6-.56 1.4-.9 2.3-.9h5.1A1.6 1.6 0 0 0 21 17V5.6z" fill="currentColor" fill-opacity="0.18"/><path d="M15.6 4v5.8l1.45-1.05L18.5 9.8V4" fill="currentColor" fill-opacity="0.30"/>',
            'book' => '<path d="M3 5.6C3 4.72 3.72 4 4.6 4h5.1c1.27 0 2.3 1.03 2.3 2.3v13.2c-.6-.56-1.4-.9-2.3-.9H4.6A1.6 1.6 0 0 1 3 17V5.6z"/><path d="M21 5.6c0-.88-.72-1.6-1.6-1.6h-5.1C13.03 4 12 5.03 12 6.3v13.2c.6-.56 1.4-.9 2.3-.9h5.1A1.6 1.6 0 0 0 21 17V5.6z" fill="currentColor" fill-opacity="0.18"/><path d="M15.6 4v5.8l1.45-1.05L18.5 9.8V4" fill="currentColor" fill-opacity="0.30"/>',
            'bookmark' => '<path d="M6.5 3.75h11a1 1 0 0 1 1 1v15.5L12 16.1l-6.5 4.15V4.75a1 1 0 0 1 1-1z" fill="currentColor" fill-opacity="0.18"/>',
            'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
            'heart' => '<path d="M12 20.5S3.5 15 3.5 9a4.5 4.5 0 0 1 8.5-2 4.5 4.5 0 0 1 8.5 2c0 6-8.5 11.5-8.5 11.5z" fill="currentColor" stroke="none"/>',
            'rise' => '<path d="M12 4.25l6.25 6.5H14.5v8.5h-5v-8.5H5.75L12 4.25z" fill="currentColor" fill-opacity="0.18"/>',
        ];
        if (!isset($paths[$name])) {
            return '';
        }
        return '<svg class="hw-story-ico hw-story-ico--' . esc_attr($name) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">' . $paths[$name] . '</svg>';
    }
}

if (!function_exists('hw_story_clay_compact_count')) {
    /**
     * 14900 -> 14.9k, 1250000 -> 1.3m.
     *
     * @param int|float $n
     * @return string
     */
    function hw_story_clay_compact_count($n) {
        $n = max(0, (int) $n);
        if ($n >= 1000000) {
            return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'm';
        }
        if ($n >= 1000) {
            return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k';
        }
        return (string) $n;
    }
}

if (!function_exists('hw_story_clay_capstats_html')) {
    /**
     * CapStats row: star rating, views, chapter count. Zero values are skipped
     * so a brand-new story never shows fake numbers. The hero variant always
     * shows views, chapters, then a one-decimal rating (0.0 when unrated).
     *
     * @param float  $rating
     * @param int    $views
     * @param int    $chapters
     * @param string $class
     * @param string $variant '' or 'hero'.
     * @return string
     */
    function hw_story_clay_capstats_html($rating, $views, $chapters, $class = 'hw-story-capstats', $variant = '') {
        $rating_html = '<li class="hw-story-capstats__item hw-story-capstats__item--rating">' . hw_story_clay_icon('star') . '<span>' . esc_html(number_format_i18n((float) $rating, 1)) . '</span></li>';
        $views_html = '<li class="hw-story-capstats__item hw-story-capstats__item--views">' . hw_story_clay_icon('eye') . '<span>' . esc_html(hw_story_clay_compact_count($views)) . '</span></li>';
        $chapters_html = '<li class="hw-story-capstats__item hw-story-capstats__item--chapters">' . hw_story_clay_icon('chapters') . '<span>' . esc_html(number_format_i18n((int) $chapters)) . '</span></li>';
        if ($variant === 'hero') {
            $items = [$rating_html, $views_html, $chapters_html];
        } else {
            $items = [];
            if ((float) $rating > 0) {
                $items[] = $rating_html;
            }
            if ((int) $views > 0) {
                $items[] = $views_html;
            }
            if ((int) $chapters > 0) {
                $items[] = $chapters_html;
            }
        }
        if (empty($items)) {
            return '';
        }
        return '<ul class="' . esc_attr($class) . '">' . implode('', $items) . '</ul>';
    }
}

if (!function_exists('hw_story_related_ids')) {
    /**
     * Genre-based related story IDs (no author, no private/unpublished).
     *
     * @param int $story_id
     * @param int $limit
     * @return int[]
     */
    function hw_story_related_ids($story_id, $limit = 8) {
        $story_id = (int) $story_id;
        $limit = max(1, min(12, (int) $limit));
        if ($story_id <= 0) {
            return [];
        }
        $cache_key = 'hw_story_related_' . $story_id . '_' . $limit;
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return array_values(array_map('absint', $cached));
        }

        $ids = function_exists('hw_coreads_get_for_story')
            ? hw_coreads_get_for_story($story_id, $limit)
            : [];
        $genre_ids = wp_get_object_terms($story_id, 'genre', ['fields' => 'ids']);
        if (count($ids) < $limit && !empty($genre_ids) && !is_wp_error($genre_ids)) {
            $base = [
                'post_type' => 'story',
                'post_status' => 'publish',
                'posts_per_page' => $limit - count($ids),
                'post__not_in' => array_merge([$story_id], $ids),
                'fields' => 'ids',
                'no_found_rows' => true,
                'ignore_sticky_posts' => true,
                'update_post_term_cache' => false,
                'tax_query' => [[
                    'taxonomy' => 'genre',
                    'field' => 'term_id',
                    'terms' => array_map('intval', $genre_ids),
                ]],
            ];
            $genre_pop = array_map('absint', (array) get_posts($base + [
                'meta_key' => 'hw_popularity_score',
                'orderby' => 'meta_value_num',
                'order' => 'DESC',
            ]));
            $ids = array_merge($ids, $genre_pop);
            if (count($ids) < $limit) {
                $fill = get_posts(array_merge($base, [
                    'posts_per_page' => $limit - count($ids),
                    'post__not_in' => array_merge([$story_id], $ids),
                    'orderby' => 'date',
                    'order' => 'DESC',
                ]));
                $ids = array_merge($ids, array_map('absint', (array) $fill));
            }
        }
        if (count($ids) < $limit) {
            $site_fill = get_posts([
                'post_type' => 'story',
                'post_status' => 'publish',
                'posts_per_page' => $limit - count($ids),
                'post__not_in' => array_merge([$story_id], $ids),
                'fields' => 'ids',
                'no_found_rows' => true,
                'ignore_sticky_posts' => true,
                'update_post_term_cache' => false,
                'meta_key' => 'hw_popularity_score',
                'orderby' => 'meta_value_num',
                'order' => 'DESC',
            ]);
            $ids = array_merge($ids, array_map('absint', (array) $site_fill));
        }
        $ids = array_values(array_unique(array_filter($ids)));
        set_transient($cache_key, $ids, 15 * MINUTE_IN_SECONDS);
        return $ids;
    }
}

if (!function_exists('hw_story_clay_related_html')) {
    /**
     * Related rail: equal-height cards, fixed 2:3 covers, title + CapStats.
     *
     * @param int $story_id
     * @return string Empty when there is nothing related.
     */
    function hw_story_clay_related_html($story_id) {
        $ids = hw_story_related_ids((int) $story_id, 8);
        if (empty($ids)) {
            return '';
        }
        if (function_exists('_prime_post_caches')) {
            _prime_post_caches($ids, true, true);
            $thumb_ids = [];
            foreach ($ids as $rid) {
                $tid = (int) get_post_meta($rid, '_thumbnail_id', true);
                if ($tid > 0) {
                    $thumb_ids[] = $tid;
                }
            }
            if (!empty($thumb_ids)) {
                _prime_post_caches(array_values(array_unique($thumb_ids)), false, true);
            }
        }
        $cards = '';
        foreach ($ids as $rid) {
            $cover = get_the_post_thumbnail_url($rid, 'medium');
            $rating = (float) get_post_meta($rid, 'rating_weighted', true);
            $views = (int) get_post_meta($rid, 'total_views', true);
            $chapters = function_exists('hw_story_get_published_chapter_ids') ? count(hw_story_get_published_chapter_ids($rid)) : 0;
            $cards .= '<li class="hw-story-related__card"><a class="hw-story-related__link" href="' . esc_url(get_permalink($rid)) . '">'
                . '<span class="hw-story-related__cover">'
                . ($cover ? '<img src="' . esc_url($cover) . '" alt="" loading="lazy" decoding="async">' : '')
                . '</span>'
                . '<span class="hw-story-related__title">' . esc_html(get_the_title($rid)) . '</span>'
                . hw_story_clay_capstats_html($rating, $views, $chapters)
                . '</a></li>';
        }
        $recs_prefix = function_exists('hw_story_recs_render_strip')
            ? hw_story_recs_render_strip((int) $story_id)
            : '';
        return $recs_prefix
            . '<section class="hw-story-related" aria-labelledby="hw-story-related-title">'
            . '<h2 class="hw-story-related__head" id="hw-story-related-title">' . esc_html__('Related stories', 'default') . '</h2>'
            . '<ul class="hw-story-related__rail">' . $cards . '</ul>'
            . '</section>';
    }
}

if (!function_exists('hw_story_clay_roman')) {
    /**
     * Roman numeral for PART headings (1-39 is plenty for volumes).
     *
     * @param int $n
     * @return string
     */
    function hw_story_clay_roman($n) {
        $n = max(1, min(3999, (int) $n));
        $map = ['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1];
        $out = '';
        foreach ($map as $roman => $value) {
            while ($n >= $value) {
                $out .= $roman;
                $n -= $value;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_story_clay_liked_chapter_ids')) {
    /**
     * Which of these chapters the current reader liked, in one query.
     *
     * @param int[] $chapter_ids
     * @return array<int,true> chapter_id => true
     */
    function hw_story_clay_liked_chapter_ids(array $chapter_ids) {
        global $wpdb;
        $chapter_ids = array_values(array_unique(array_filter(array_map('absint', $chapter_ids))));
        if (empty($chapter_ids) || !function_exists('hw_table_name') || !function_exists('hw_current_user_or_guest_key')) {
            return [];
        }
        $reader_key = (string) hw_current_user_or_guest_key();
        if ($reader_key === '') {
            return [];
        }
        $table = hw_table_name('hw_chapter_likes');
        $placeholders = implode(',', array_fill(0, count($chapter_ids), '%d'));
        $params = array_merge([$table, $reader_key], $chapter_ids);
        // Dynamic IN list of absint chapter ids; PHPCS cannot count splat replacements.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.NotPrepared
        $sql = $wpdb->prepare(
            "SELECT chapter_id FROM %i WHERE reader_key = %s AND chapter_id IN ($placeholders)",
            ...$params
        );
        $cols = $wpdb->get_col($sql);
        // phpcs:enable
        $liked = [];
        foreach ((array) $cols as $id) {
            $liked[(int) $id] = true;
        }
        return $liked;
    }
}
