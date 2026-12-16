<?php
/**
 * Author Dashboard — Stories page data.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_ad_get_story_display_status')) {
    function hw_ad_get_story_display_status($story_id) {
        $story_id = absint($story_id);
        $post_status = get_post_status($story_id);

        if ($post_status !== 'publish') {
            return 'draft';
        }

        $terms = get_the_terms($story_id, 'story_status');
        if ($terms && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                $slug = sanitize_title($term->slug);
                if (in_array($slug, ['completed', 'complete', 'finished'], true)) {
                    return 'completed';
                }
                if (in_array($slug, ['paused', 'on-hold', 'on_hold', 'hiatus'], true)) {
                    return 'paused';
                }
            }
        }

        $meta_status = (string) get_post_meta($story_id, 'story_status', true);
        if ($meta_status !== '') {
            $normalized = sanitize_title($meta_status);
            if (in_array($normalized, ['completed', 'complete', 'finished'], true)) {
                return 'completed';
            }
            if (in_array($normalized, ['paused', 'on-hold', 'on_hold', 'hiatus'], true)) {
                return 'paused';
            }
        }

        return 'published';
    }
}

/* Cover resolution: HearthWriteAuthorDashboardStoriesCover.php */

if (!function_exists('hw_ad_get_story_display_status_label')) {
    function hw_ad_get_story_display_status_label($status) {
        $map = [
            'published' => __('Published', 'default'),
            'draft' => __('Draft', 'default'),
            'paused' => __('Paused', 'default'),
            'completed' => __('Completed', 'default'),
        ];
        return $map[(string) $status] ?? __('Unknown', 'default');
    }
}

if (!function_exists('hw_ad_get_stories_status_filter_options')) {
    /**
     * @return string[]
     */
    function hw_ad_get_stories_status_filter_options() {
        return ['all', 'published', 'draft', 'paused', 'completed'];
    }
}

if (!function_exists('hw_ad_get_stories_status_filter_from_request')) {
    function hw_ad_get_stories_status_filter_from_request() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only story status filter query param.
        $status = isset($_GET['hw_stories_status'])
            ? sanitize_key(wp_unslash((string) $_GET['hw_stories_status']))
            : 'all';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        return in_array($status, hw_ad_get_stories_status_filter_options(), true) ? $status : 'all';
    }
}

if (!function_exists('hw_author_dashboard_stories_drafts_url')) {
    function hw_author_dashboard_stories_drafts_url() {
        return hw_author_dashboard_panel_url('stories', ['hw_stories_status' => 'draft']);
    }
}

if (!function_exists('hw_ad_get_author_story_counts')) {
    /**
     * @return array{total:int,published:int,draft:int,chapters:int}
     */
    function hw_ad_get_author_story_counts($author_id) {
        $author_id = absint($author_id);
        $rows = hw_author_dashboard_get_story_rows($author_id);
        $published = 0;
        $draft = 0;
        $chapters = 0;

        foreach ($rows as $row) {
            $display = hw_ad_get_story_display_status((int) ($row['id'] ?? 0));
            if (($row['status'] ?? '') === 'publish' && $display === 'published') {
                $published++;
            } elseif ($display === 'draft' || ($row['status'] ?? '') !== 'publish') {
                $draft++;
            } else {
                $published++;
            }
            $chapters += (int) ($row['chapters'] ?? 0);
        }

        return [
            'total' => count($rows),
            'published' => $published,
            'draft' => $draft,
            'chapters' => $chapters,
        ];
    }
}

if (!function_exists('hw_ad_story_card_attention')) {
    /**
     * Publishing / cadence attention for Stories shelf + Manage reasons.
     * Shelf shows a single “Need care” flag; detailed reasons live on Manage.
     *
     * @return array{
     *   needs_cover:bool,
     *   no_chapters:bool,
     *   few_chapters:bool,
     *   quiet:bool,
     *   score:int,
     *   label:string,
     *   key:string,
     *   reasons:list<string>
     * }
     */
    function hw_ad_story_card_attention($story_id, array $card = []) {
        $story_id = absint($story_id);
        $has_cover = array_key_exists('has_cover_art', $card)
            ? (bool) $card['has_cover_art']
            : (function_exists('hw_ad_story_has_cover_art') ? hw_ad_story_has_cover_art($story_id) : false);
        $chapter_count = isset($card['chapter_count'])
            ? (int) $card['chapter_count']
            : (function_exists('hw_author_dashboard_story_chapter_count') ? (int) hw_author_dashboard_story_chapter_count($story_id) : 0);
        $status = (string) ($card['status'] ?? hw_ad_get_story_display_status($story_id));
        $updated_ts = isset($card['last_updated_ts'])
            ? (int) $card['last_updated_ts']
            : (int) get_post_modified_time('U', false, $story_id);
        $quiet_after = (int) apply_filters('hw_ad_stories_quiet_after_days', 14, $story_id);
        $now = (int) current_time('timestamp');
        $is_live = in_array($status, ['published', 'completed', 'paused'], true);
        $quiet = $is_live && $updated_ts > 0 && ($now - $updated_ts) >= ($quiet_after * DAY_IN_SECONDS);
        $needs_cover = !$has_cover;
        $no_chapters = $chapter_count <= 0;
        $few_chapters = !$no_chapters && $chapter_count < 5 && $status === 'published';

        $reasons = [];
        $score = 0;
        if ($no_chapters) {
            $score = max($score, 40);
            $reasons[] = __('Add at least one chapter so readers have somewhere to begin.', 'default');
        }
        if ($needs_cover) {
            $score = max($score, 30);
            $reasons[] = __('Upload cover art — it is the first thing readers see on shelves and cards.', 'default');
        }
        if ($few_chapters) {
            $score = max($score, 20);
            $reasons[] = __('Build a fuller early chapter run (aim for 5+) to help retention and discovery.', 'default');
        }
        if ($quiet) {
            $score = max($score, 10);
            $reasons[] = sprintf(
                /* translators: %d: quiet threshold in days */
                __('No updates in %d+ days — a fresh chapter or note rekindles momentum.', 'default'),
                $quiet_after
            );
        }

        return [
            'needs_cover' => $needs_cover,
            'no_chapters' => $no_chapters,
            'few_chapters' => $few_chapters,
            'quiet' => $quiet,
            'score' => $score,
            'key' => $score > 0 ? 'need_care' : '',
            'label' => $score > 0 ? __('Need care', 'default') : '',
            'reasons' => $reasons,
        ];
    }
}

if (!function_exists('hw_ad_stories_care_line')) {
    /**
     * One short reason from the existing attention flags. Empty when the story does not need care.
     *
     * @param array<string,mixed> $story
     * @return string
     */
    function hw_ad_stories_care_line(array $story): string {
        $attention = is_array($story['attention'] ?? null) ? $story['attention'] : [];
        if ((int) ($attention['score'] ?? 0) <= 0) {
            return '';
        }
        $story_id = absint($story['id'] ?? 0);
        $days = (int) apply_filters('hw_ad_stories_quiet_after_days', 14, $story_id);
        if (!empty($attention['no_chapters'])) {
            return __('Add chapter 1', 'default');
        }
        if (!empty($attention['needs_cover'])) {
            return __('Upload cover art', 'default');
        }
        if (!empty($attention['few_chapters'])) {
            return sprintf(
                /* translators: %d: published chapter count */
                __('%d chapters · aim for 5+', 'default'),
                (int) ($story['chapter_count'] ?? 0)
            );
        }
        if (!empty($attention['quiet'])) {
            return sprintf(
                /* translators: %d: days since the last update */
                __('No updates in %d+ days', 'default'),
                max(1, $days)
            );
        }
        return '';
    }
}

if (!function_exists('hw_ad_stories_publish_checks')) {
    /**
     * Six publish checks read from the story's own fields.
     *
     * @param array<string,mixed> $story
     * @return list<array{label:string,done:bool}>
     */
    function hw_ad_stories_publish_checks(array $story): array {
        $story_id = absint($story['id'] ?? 0);
        $title = trim((string) ($story['title'] ?? ''));
        $synopsis = $story_id > 0 && function_exists('hw_story_synopsis_text')
            ? hw_story_synopsis_text($story_id)
            : '';
        $hook = $story_id > 0 ? trim((string) get_post_meta($story_id, 'hw_story_subtitle', true)) : '';
        $rating = $story_id > 0 ? sanitize_key((string) get_post_meta($story_id, 'hw_story_content_rating', true)) : '';
        $valid_ratings = ['everyone', 'teen', 'mature', 'explicit'];
        return [
            [
                'label' => __('Title & synopsis', 'default'),
                'done' => $title !== '' && $title !== __('Auto Draft', 'default') && $synopsis !== '',
            ],
            [
                'label' => __('Primary genre', 'default'),
                'done' => !empty($story['genres']),
            ],
            [
                'label' => __('Hook', 'default'),
                'done' => $hook !== '',
            ],
            [
                'label' => __('Content rating', 'default'),
                'done' => in_array($rating, $valid_ratings, true),
            ],
            [
                'label' => __('Cover art', 'default'),
                'done' => !empty($story['has_cover_art']),
            ],
            [
                'label' => __('First chapter', 'default'),
                'done' => (int) ($story['chapter_count'] ?? 0) > 0,
            ],
        ];
    }
}

if (!function_exists('hw_ad_stories_event_count')) {
    /**
     * Open events for these stories.
     * Null when the tracking table is absent or the query fails.
     * Omit $start and $end to count the whole table.
     * A real COUNT of 0 is 0, not null.
     *
     * @param list<int> $story_ids
     * @param string|null $start
     * @param string|null $end
     * @param bool $distinct
     * @return int|null
     */
    function hw_ad_stories_event_count(array $story_ids, ?string $start = null, ?string $end = null, bool $distinct = false): ?int {
        global $wpdb;
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if ($story_ids === [] || !function_exists('hw_tracking_table') || !function_exists('hw_tracking_table_exists')) {
            return null;
        }
        if (!hw_tracking_table_exists('hw_tracking_events')) {
            return null;
        }
        $table = hw_tracking_table('hw_tracking_events');
        $args = array_merge([$table], $story_ids);
        $ranged = $start !== null && $end !== null;
        if ($ranged) {
            $args[] = (string) $start;
            $args[] = (string) $end;
        }
        if ($distinct) {
            $count = $ranged
                ? $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT reader_key) FROM %i WHERE event_type = 'open' AND story_id IN (" . implode(',', array_fill(0, count($story_ids), '%d')) . ") AND reader_key <> '' AND created_at BETWEEN %s AND %s",
                    ...$args
                ))
                : $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(DISTINCT reader_key) FROM %i WHERE event_type = 'open' AND story_id IN (" . implode(',', array_fill(0, count($story_ids), '%d')) . ") AND reader_key <> ''",
                    ...$args
                ));
        } else {
            $count = $ranged
                ? $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM %i WHERE event_type = 'open' AND story_id IN (" . implode(',', array_fill(0, count($story_ids), '%d')) . ") AND created_at BETWEEN %s AND %s",
                    ...$args
                ))
                : $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM %i WHERE event_type = 'open' AND story_id IN (" . implode(',', array_fill(0, count($story_ids), '%d')) . ")",
                    ...$args
                ));
        }
        if ($count === null) {
            return null;
        }
        return max(0, (int) $count);
    }
}

if (!function_exists('hw_ad_stories_chapters_between')) {
    /**
     * @param list<int> $story_ids
     * @param string $after
     * @param string $before
     * @return int
     */
    function hw_ad_stories_chapters_between(array $story_ids, string $after, string $before): int {
        $story_ids = array_values(array_filter(array_map('absint', $story_ids)));
        if ($story_ids === []) {
            return 0;
        }
        $query = new WP_Query([
            'post_type' => 'chapter',
            'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => 1,
            'fields' => 'ids',
            'no_found_rows' => false,
            'date_query' => [[
                'after' => (string) $after,
                'before' => (string) $before,
                'inclusive' => true,
            ]],
            'meta_query' => [[
                'key' => 'story',
                'value' => $story_ids,
                'compare' => 'IN',
            ]],
        ]);
        $count = (int) $query->found_posts;
        wp_reset_postdata();
        return $count;
    }
}

if (!function_exists('hw_ad_stories_delta')) {
    /**
     * @param float|int|null $current
     * @param float|int|null $previous
     * @param int $days
     * @param bool $absolute
     * @return array{text:string,direction:string}|null
     */
    function hw_ad_stories_delta(float|int|null $current, float|int|null $previous, int $days, bool $absolute = false): ?array {
        if ($current === null || $previous === null) {
            return null;
        }
        $cur = (float) $current;
        $prev = (float) $previous;
        if ($cur === 0.0 && $prev === 0.0) {
            return null;
        }
        $days = max(1, (int) $days);
        $suffix = ' ' . sprintf(
            /* translators: %d: day count of the previous window */
            __('vs prev %dd', 'default'),
            $days
        );
        if ($absolute) {
            $diff = $cur - $prev;
            $sign = $diff > 0 ? '+' : '';
            return [
                'text' => $sign . number_format_i18n($diff) . $suffix,
                'direction' => $diff > 0.5 ? 'up' : ($diff < -0.5 ? 'down' : 'flat'),
            ];
        }
        if (!function_exists('hw_ad_analytics_trend_delta')) {
            return null;
        }
        $trend = hw_ad_analytics_trend_delta($cur, $prev, '%');
        $label = (string) ($trend['label'] ?? '');
        if ($label === '') {
            return null;
        }
        return [
            'text' => $label . $suffix,
            'direction' => (string) ($trend['direction'] ?? 'flat'),
        ];
    }
}

if (!function_exists('hw_ad_stories_kpi_tiles')) {
    /**
     * Catalog tiles. A tile is omitted when its source is missing.
     * A delta is attached only when the same metric can be counted in the current window and the one before it.
     *
     * @param list<array<string,mixed>> $stories
     * @return list<array{icon:string,value:string,label:string,delta:?string,direction:string}>
     */
    function hw_ad_stories_kpi_tiles(array $stories): array {
        if ($stories === []) {
            return [];
        }
        $story_ids = [];
        foreach ($stories as $story) {
            $story_ids[] = absint($story['id'] ?? 0);
        }
        $story_ids = array_values(array_filter($story_ids));
        $range = function_exists('hw_ad_parse_timeframe') ? hw_ad_parse_timeframe() : [];
        $days = max(1, (int) ($range['days'] ?? 30));
        $prev = function_exists('hw_ad_analytics_previous_period_range') && $range
            ? hw_ad_analytics_previous_period_range($range)
            : [];
        $tiles = [];

        $readers = function_exists('hw_ad_count_distinct_catalog_readers')
            ? hw_ad_count_distinct_catalog_readers($story_ids)
            : null;
        if ($readers !== null) {
            $delta = null;
            if ($prev && isset($range['start_mysql'], $range['end_mysql'], $prev['start_mysql'], $prev['end_mysql'])) {
                $delta = hw_ad_stories_delta(
                    hw_ad_stories_event_count($story_ids, (string) $range['start_mysql'], (string) $range['end_mysql'], true),
                    hw_ad_stories_event_count($story_ids, (string) $prev['start_mysql'], (string) $prev['end_mysql'], true),
                    $days
                );
            }
            $tiles[] = [
                'icon' => 'users',
                'value' => number_format_i18n((int) $readers),
                'label' => __('Readers', 'default'),
                'delta' => $delta['text'] ?? null,
                'direction' => $delta['direction'] ?? 'flat',
            ];
        }

        $views = null;
        $has_views = false;
        foreach ($story_ids as $story_id) {
            if (metadata_exists('post', $story_id, 'total_views')) {
                $has_views = true;
                $views = (int) $views + max(0, (int) get_post_meta($story_id, 'total_views', true));
            }
        }
        if (!$has_views) {
            $views = hw_ad_stories_event_count($story_ids);
        }
        if ($views !== null) {
            $delta = null;
            if ($prev && isset($range['start_mysql'], $range['end_mysql'], $prev['start_mysql'], $prev['end_mysql'])) {
                $delta = hw_ad_stories_delta(
                    hw_ad_stories_event_count($story_ids, (string) $range['start_mysql'], (string) $range['end_mysql'], false),
                    hw_ad_stories_event_count($story_ids, (string) $prev['start_mysql'], (string) $prev['end_mysql'], false),
                    $days
                );
            }
            $tiles[] = [
                'icon' => 'eye',
                'value' => function_exists('hw_author_dashboard_format_compact')
                    ? hw_author_dashboard_format_compact($views)
                    : number_format_i18n((int) $views),
                'label' => __('Views', 'default'),
                'delta' => $delta['text'] ?? null,
                'direction' => $delta['direction'] ?? 'flat',
            ];
        }

        $rating_sum = 0.0;
        $rating_n = 0;
        $chapters = 0;
        foreach ($stories as $story) {
            $chapters += (int) ($story['chapter_count'] ?? 0);
            if (isset($story['rating']) && is_numeric($story['rating']) && (float) $story['rating'] > 0) {
                $rating_sum += (float) $story['rating'];
                $rating_n++;
            }
        }
        if ($rating_n > 0) {
            $tiles[] = [
                'icon' => 'star',
                'value' => number_format_i18n($rating_sum / $rating_n, 1),
                'label' => __('Avg rating', 'default'),
                'delta' => null,
                'direction' => 'flat',
            ];
        }

        $chapter_delta = null;
        if ($prev && isset($range['start_mysql'], $range['end_mysql'], $prev['start_mysql'], $prev['end_mysql'])) {
            $chapter_delta = hw_ad_stories_delta(
                hw_ad_stories_chapters_between($story_ids, (string) $range['start_mysql'], (string) $range['end_mysql']),
                hw_ad_stories_chapters_between($story_ids, (string) $prev['start_mysql'], (string) $prev['end_mysql']),
                $days,
                true
            );
        }
        $tiles[] = [
            'icon' => 'book',
            'value' => number_format_i18n($chapters),
            'label' => __('Chapters', 'default'),
            'delta' => $chapter_delta['text'] ?? null,
            'direction' => $chapter_delta['direction'] ?? 'flat',
        ];

        return $tiles;
    }
}

if (!function_exists('hw_ad_get_story_dashboard_card_data')) {
    /**
     * @param int $story_id
     * @param array<string, mixed> $range
     * @param bool $is_low_data Accepted for call-site compatibility. Low-data mode no longer rewrites the card.
     * @return array<string, mixed>
     */
    function hw_ad_get_story_dashboard_card_data(int $story_id, array $range = [], bool $is_low_data = false): array {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [];
        }

        if (empty($range)) {
            $range = hw_ad_parse_timeframe();
        }

        $story = get_post($story_id);
        if (!$story instanceof WP_Post) {
            return [];
        }

        $display_status = hw_ad_get_story_display_status($story_id);
        $reads = hw_author_dashboard_story_reads($story_id);
        $readers = metadata_exists('post', $story_id, 'hw_story_unique_reader_count')
            ? (int) get_post_meta($story_id, 'hw_story_unique_reader_count', true)
            : null;
        $retention = hw_ad_calculate_story_reader_retention($story_id);
        $momentum_score = hw_ad_calculate_story_momentum_velocity($story_id, $range);
        $momentum_label = hw_ad_momentum_label_from_score($momentum_score);
        $rating_raw = hw_author_dashboard_story_rating($story_id);
        $rating_value = $rating_raw > 0 ? round($rating_raw, 1) : null;
        $rating_label = $rating_value !== null
            ? number_format_i18n($rating_value, 1)
            : __('N/A', 'default');

        $genres = get_the_terms($story_id, 'genre');
        $genre_names = [];
        if ($genres && !is_wp_error($genres)) {
            foreach ($genres as $term) {
                $genre_names[] = $term->name;
            }
        }

        $tags = get_the_terms($story_id, 'story_tag');
        $tag_names = [];
        if ($tags && !is_wp_error($tags)) {
            foreach (array_slice($tags, 0, 3) as $term) {
                $tag_names[] = $term->name;
            }
        }

        $excerpt = has_excerpt($story_id)
            ? get_the_excerpt($story_id)
            : wp_trim_words(wp_strip_all_tags($story->post_content), 28, '…');

        $edit_link = get_edit_post_link($story_id, 'raw');
        $chapters_panel = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('chapters', ['story_id' => $story_id])
            : add_query_arg(['hw_dashboard' => 'chapters', 'story_id' => $story_id], home_url('/studio/'));
        $new_chapter_base = apply_filters(
            'hw_author_dashboard_new_chapter_url',
            $chapters_panel,
            (int) $story->post_author
        );
        $manage_url = function_exists('hw_author_dashboard_panel_url')
            ? hw_author_dashboard_panel_url('manage', ['story_id' => $story_id])
            : add_query_arg(['hw_dashboard' => 'manage', 'story_id' => $story_id], home_url('/studio/'));
        $analytics_url = function_exists('hw_ad_analytics_panel_url')
            ? hw_ad_analytics_panel_url(['hw_story' => $story_id, 'hw_analytics_tab' => 'chapters'])
            : (function_exists('hw_author_dashboard_panel_url')
                ? hw_author_dashboard_panel_url('analytics', ['hw_story' => $story_id, 'hw_analytics_tab' => 'chapters'])
                : add_query_arg(
                    ['hw_dashboard' => 'analytics', 'hw_story' => $story_id, 'hw_analytics_tab' => 'chapters'],
                    home_url('/studio/')
                ));

        $cover_resolved = hw_ad_resolve_story_cover($story_id);
        $chapter_count = function_exists('hw_author_dashboard_story_chapter_count')
            ? (int) hw_author_dashboard_story_chapter_count($story_id)
            : 0;
        $updated_ts = (int) get_post_modified_time('U', false, $story_id);

        $card = [
            'id' => $story_id,
            'title' => get_the_title($story_id),
            'permalink' => get_permalink($story_id),
            'edit_link' => $edit_link ? (string) $edit_link : '',
            'cover_url' => (string) ($cover_resolved['url'] ?? ''),
            'cover_attachment_id' => (int) ($cover_resolved['attachment_id'] ?? 0),
            'has_cover_art' => ($cover_resolved['url'] ?? '') !== '',
            'status' => $display_status,
            'status_label' => hw_ad_get_story_display_status_label($display_status),
            'post_status' => get_post_status($story_id),
            'genres' => $genre_names,
            'tags' => $tag_names,
            'excerpt' => (string) $excerpt,
            'last_updated' => human_time_diff($updated_ts, current_time('timestamp')) . ' ' . __('ago', 'default'),
            'last_updated_ts' => $updated_ts,
            'chapter_count' => $chapter_count,
            'views' => $reads > 0 ? $reads : null,
            'views_label' => $reads > 0 ? hw_author_dashboard_format_compact($reads) : __('N/A', 'default'),
            'readers' => $readers,
            'readers_label' => $readers !== null ? hw_ad_format_number_or_na($readers, true) : __('N/A', 'default'),
            'retention' => $retention['value'] ?? null,
            'retention_label' => hw_ad_format_retention_display($retention),
            'momentum' => $momentum_label,
            'momentum_score' => $momentum_score !== null ? (int) round($momentum_score) : null,
            'rating' => $rating_value,
            'rating_label' => $rating_label,
            'manage_url' => $manage_url,
            'chapters_url' => $chapters_panel,
            'add_chapter_url' => $new_chapter_base,
            'analytics_url' => $analytics_url,
            'is_dummy' => false,
        ];

        $card['attention'] = hw_ad_story_card_attention($story_id, $card);

        $filtered = apply_filters('hw_ad_story_dashboard_card_data', $card, $story_id, $range);
        return is_array($filtered) ? $filtered : $card;
    }
}

if (!function_exists('hw_ad_get_author_stories_dashboard_data')) {
    /**
     * @param int $author_id
     * @param array<string, mixed> $args
     * @return array{
     *   is_low_data_mode:bool,
     *   timeframe:array<string,mixed>,
     *   counts:array{total:int,published:int,draft:int,chapters:int},
     *   stories:list<array<string,mixed>>
     * }
     */
    function hw_ad_get_author_stories_dashboard_data(int $author_id, array $args = []): array {
        $author_id = absint($author_id);
        $range = hw_ad_parse_timeframe($args);
        $is_low_data = (bool) hw_ad_is_low_data_mode($author_id);
        $story_ids = hw_ad_get_author_story_ids($author_id);
        $cards = [];

        foreach ($story_ids as $story_id) {
            $card = hw_ad_get_story_dashboard_card_data((int) $story_id, $range, (bool) $is_low_data);
            if (!empty($card)) {
                $cards[] = $card;
            }
        }

        usort($cards, static function ($a, $b) {
            return (int) ($b['last_updated_ts'] ?? 0) <=> (int) ($a['last_updated_ts'] ?? 0);
        });

        return [
            'is_low_data_mode' => $is_low_data,
            'timeframe' => $range,
            'counts' => hw_ad_get_author_story_counts($author_id),
            'stories' => $cards,
        ];
    }
}
