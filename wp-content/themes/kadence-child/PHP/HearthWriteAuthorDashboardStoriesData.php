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
        $status = isset($_GET['hw_stories_status'])
            ? sanitize_key(wp_unslash((string) $_GET['hw_stories_status']))
            : 'all';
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

if (!function_exists('hw_ad_story_card_health')) {
    /**
     * Lightweight shelf health for backlight glow (aligned with analytics keys).
     *
     * @param array<string,mixed> $card
     * @return array{status_key:string,label:string}
     */
    function hw_ad_story_card_health(array $card) {
        $attention = is_array($card['attention'] ?? null) ? $card['attention'] : [];
        $attention_score = (int) ($attention['score'] ?? 0);

        // Publishing blockers trump performance signals.
        if ($attention_score >= 30) {
            return [
                'status_key' => 'at_risk',
                'label' => (string) ($attention['label'] ?? __('Needs care', 'default')),
            ];
        }

        $momentum = isset($card['momentum_score']) && $card['momentum_score'] !== null
            ? (float) $card['momentum_score']
            : null;
        $retention = isset($card['retention']) && $card['retention'] !== null
            ? (float) $card['retention']
            : null;

        $signals = [];
        if ($momentum !== null) {
            $signals[] = min(100.0, $momentum);
        }
        if ($retention !== null) {
            $signals[] = min(100.0, $retention);
        }

        if ($signals === []) {
            return [
                'status_key' => 'building',
                'label' => __('Building', 'default'),
            ];
        }

        $avg = array_sum($signals) / count($signals);
        if ($avg >= 70) {
            return [
                'status_key' => 'strong',
                'label' => __('Strong', 'default'),
            ];
        }
        if ($avg >= 45) {
            return [
                'status_key' => 'stable',
                'label' => __('Stable', 'default'),
            ];
        }

        return [
            'status_key' => 'at_risk',
            'label' => __('At risk', 'default'),
        ];
    }
}

if (!function_exists('hw_ad_stories_library_pulse')) {
    /**
     * @param list<array<string,mixed>> $stories
     * @return array{published:int,draft:int,attention:int}
     */
    function hw_ad_stories_library_pulse(array $stories) {
        $pulse = [
            'published' => 0,
            'draft' => 0,
            'attention' => 0,
        ];
        foreach ($stories as $story) {
            $status = (string) ($story['status'] ?? '');
            if ($status === 'draft') {
                $pulse['draft']++;
            } elseif (in_array($status, ['published', 'completed', 'paused'], true)) {
                $pulse['published']++;
            }
            if ((int) ($story['attention']['score'] ?? 0) > 0) {
                $pulse['attention']++;
            }
        }
        return $pulse;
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
        $card['health'] = hw_ad_story_card_health($card);

        // Low-data mode only surfaces N/A banners — never invent story-card metrics.
        // Explicit demo mode (hw_author_dashboard_is_demo_mode) owns seeded previews elsewhere.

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
            'pulse' => hw_ad_stories_library_pulse($cards),
            'stories' => $cards,
        ];
    }
}
