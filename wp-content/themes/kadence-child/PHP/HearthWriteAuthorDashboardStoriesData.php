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

if (!function_exists('hw_ad_seed_story_card_metrics')) {
    function hw_ad_seed_story_card_metrics($story_id, array $range) {
        $story_id = absint($story_id);
        $seed = 'hw_ad_story_card_' . $story_id . '_' . ($range['days'] ?? 30);
        $momentum_score = hw_ad_seeded_float($seed . '_mom', 35, 92, 1);
        $dummy_rating = hw_ad_seeded_float($seed . '_rating', 35, 49, 1) / 10;
        return [
            'views' => hw_ad_seeded_float($seed . '_views', 1200, 98000),
            'readers' => hw_ad_seeded_float($seed . '_readers', 120, 8200),
            'retention' => hw_ad_seeded_float($seed . '_ret', 52, 82, 1),
            'momentum_score' => $momentum_score,
            'momentum' => hw_ad_momentum_label_from_score($momentum_score),
            'rating' => round($dummy_rating, 1),
            'is_dummy' => true,
        ];
    }
}

if (!function_exists('hw_ad_get_story_dashboard_card_data')) {
    /**
     * @return array<string, mixed>
     */
    function hw_ad_get_story_dashboard_card_data($story_id, array $range = [], $is_low_data = false) {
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
        $new_chapter_base = apply_filters(
            'hw_author_dashboard_new_chapter_url',
            home_url('/studio/new-chapter/'),
            (int) $story->post_author
        );

        $cover_resolved = hw_ad_resolve_story_cover($story_id);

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
            'last_updated' => human_time_diff(
                (int) get_post_modified_time('U', false, $story_id),
                current_time('timestamp')
            ) . ' ' . __('ago', 'default'),
            'last_updated_ts' => (int) get_post_modified_time('U', false, $story_id),
            'chapter_count' => hw_author_dashboard_story_chapter_count($story_id),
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
            'chapters_url' => add_query_arg('story_id', $story_id, $new_chapter_base),
            'add_chapter_url' => add_query_arg('story_id', $story_id, $new_chapter_base),
            'is_dummy' => false,
        ];

        if ($is_low_data && hw_ad_is_low_data_mode((int) $story->post_author)) {
            $needs_dummy = ($card['views'] === null && $readers === null && ($retention['value'] ?? null) === null && $momentum_score === null && $rating_value === null);
            if ($needs_dummy) {
                $dummy = hw_ad_seed_story_card_metrics($story_id, $range);
                $card['views'] = (int) $dummy['views'];
                $card['views_label'] = hw_author_dashboard_format_compact($dummy['views']);
                $card['readers'] = (int) $dummy['readers'];
                $card['readers_label'] = hw_ad_format_number_or_na($dummy['readers'], true);
                $card['retention'] = (float) $dummy['retention'];
                $card['retention_label'] = hw_ad_format_percent_or_na($dummy['retention'], 0);
                $card['momentum'] = (string) $dummy['momentum'];
                $card['momentum_score'] = (int) round($dummy['momentum_score']);
                $card['rating'] = (float) $dummy['rating'];
                $card['rating_label'] = number_format_i18n((float) $dummy['rating'], 1);
                $card['is_dummy'] = true;
            }
        }

        return apply_filters('hw_ad_story_dashboard_card_data', $card, $story_id, $range);
    }
}

if (!function_exists('hw_ad_get_author_stories_dashboard_data')) {
    /**
     * @return array<string, mixed>
     */
    function hw_ad_get_author_stories_dashboard_data($author_id, array $args = []) {
        $author_id = absint($author_id);
        $range = hw_ad_parse_timeframe($args);
        $is_low_data = hw_ad_is_low_data_mode($author_id);
        $story_ids = hw_ad_get_author_story_ids($author_id);
        $cards = [];

        foreach ($story_ids as $story_id) {
            $card = hw_ad_get_story_dashboard_card_data($story_id, $range, $is_low_data);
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
