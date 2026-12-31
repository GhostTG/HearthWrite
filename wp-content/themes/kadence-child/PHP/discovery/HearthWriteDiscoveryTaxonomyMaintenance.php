<?php
/**
 * Tag taxonomy deduplication/synonym merge helper and daily `hw_updates_per_week` decay cron.
 * Loaded by HearthWriteDiscoveryTaxonomy.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_story_tag_synonym_merge_map')) {
    /**
     * Duplicate/synonym `story_tag` slugs => canonical `story_tag` slug.
     *
     * @return array<string,string>
     */
    function hw_story_tag_synonym_merge_map(): array {
        return [
            'female-protagonist' => 'female-lead',
            'female-mc' => 'female-lead',
            'male-protagonist' => 'male-lead',
            'male-mc' => 'male-lead',
            'overpowered-mc' => 'overpowered-protagonist',
            'op-mc' => 'overpowered-protagonist',
            'villain-mc' => 'villain-protagonist',
            'lit-rpg' => 'litrpg',
            'anti-hero' => 'antihero',
        ];
    }
}

if (!function_exists('hw_story_tag_genre_duplicate_slugs')) {
    /**
     * Core genre slugs that should live on the `genre` taxonomy, NOT duplicated as `story_tag` terms.
     * Maps duplicate `story_tag` slug => canonical `genre` slug.
     *
     * @return array<string,string>
     */
    function hw_story_tag_genre_duplicate_slugs(): array {
        return [
            'romance' => 'romance',
            'fantasy' => 'fantasy',
            'sci-fi' => 'science-fiction',
            'scifi' => 'science-fiction',
            'science-fiction' => 'science-fiction',
            'mystery' => 'mystery',
            'horror' => 'horror',
            'drama' => 'drama',
            'action' => 'action',
            'adventure' => 'adventure',
            'thriller' => 'thriller',
        ];
    }
}

if (!function_exists('hw_story_tag_deduplicate_and_merge_terms')) {
    /**
     * Idempotent cleanup/merge migration for `story_tag`:
     *  1. Merges synonym pairs (`female-protagonist` -> `female-lead`,
     *     `overpowered-mc` -> `overpowered-protagonist`, `villain-mc` -> `villain-protagonist`, etc.)
     *     reassigning all tagged stories to the canonical term before deleting the duplicate.
     *  2. Migrates core genre duplicates (`romance`, `fantasy`, `sci-fi`, `mystery`, `horror`, `drama`, etc.)
     *     off `story_tag` onto the `genre` taxonomy, then deletes the duplicate `story_tag` term.
     *  3. Pins single-category resolution for `body-horror` (`content_flag`) and `comedy` (`tone`).
     *
     * @param bool $force Re-run even if already completed at current version.
     * @return array{merged:list<string>,genre_moved:list<string>,category_fixed:list<string>,skipped:bool}
     */
    function hw_story_tag_deduplicate_and_merge_terms(bool $force = false): array {
        $target_v = 1;
        $done_v = function_exists('hw_boot_flag_get')
            ? (int) hw_boot_flag_get('story_tag_dedup_v', 'hw_story_tag_dedup_v', 0)
            : (int) get_option('hw_story_tag_dedup_v', 0);

        if (!$force && $done_v >= $target_v) {
            return ['merged' => [], 'genre_moved' => [], 'category_fixed' => [], 'skipped' => true];
        }
        if (!taxonomy_exists('story_tag')) {
            return ['merged' => [], 'genre_moved' => [], 'category_fixed' => [], 'skipped' => true];
        }

        $report = [
            'merged' => [],
            'genre_moved' => [],
            'category_fixed' => [],
            'skipped' => false,
        ];

        // 1. Merge synonym pairs inside story_tag.
        foreach (hw_story_tag_synonym_merge_map() as $dup_slug => $canonical_slug) {
            $dup = get_term_by('slug', $dup_slug, 'story_tag');
            if (!$dup instanceof WP_Term) {
                continue;
            }
            $canonical = get_term_by('slug', $canonical_slug, 'story_tag');
            $canonical_id = $canonical instanceof WP_Term ? (int) $canonical->term_id : 0;
            if ($canonical_id <= 0) {
                $pretty = ucwords(str_replace('-', ' ', $canonical_slug));
                $ins = wp_insert_term($pretty, 'story_tag', ['slug' => $canonical_slug]);
                if (!is_wp_error($ins)) {
                    $canonical_id = (int) ($ins['term_id'] ?? 0);
                }
            }
            if ($canonical_id <= 0 || $canonical_id === (int) $dup->term_id) {
                continue;
            }
            $objects = get_objects_in_term((int) $dup->term_id, 'story_tag');
            if (!is_wp_error($objects)) {
                foreach ((array) $objects as $oid) {
                    $oid = absint($oid);
                    if ($oid > 0) {
                        wp_set_object_terms($oid, [$canonical_id], 'story_tag', true);
                    }
                }
            }
            wp_delete_term((int) $dup->term_id, 'story_tag');
            $report['merged'][] = $dup_slug . '->' . $canonical_slug;
        }

        // 2. Move core genre duplicates off story_tag onto genre taxonomy.
        if (taxonomy_exists('genre')) {
            foreach (hw_story_tag_genre_duplicate_slugs() as $tag_slug => $genre_slug) {
                $dup = get_term_by('slug', $tag_slug, 'story_tag');
                if (!$dup instanceof WP_Term) {
                    continue;
                }
                $genre = get_term_by('slug', $genre_slug, 'genre');
                if (!$genre instanceof WP_Term && $genre_slug === 'science-fiction') {
                    $genre = get_term_by('slug', 'sci-fi', 'genre');
                }
                $genre_id = $genre instanceof WP_Term ? (int) $genre->term_id : 0;
                $objects = get_objects_in_term((int) $dup->term_id, 'story_tag');
                if ($genre_id > 0 && !is_wp_error($objects)) {
                    foreach ((array) $objects as $oid) {
                        $oid = absint($oid);
                        if ($oid > 0) {
                            wp_set_object_terms($oid, [$genre_id], 'genre', true);
                        }
                    }
                }
                wp_delete_term((int) $dup->term_id, 'story_tag');
                $report['genre_moved'][] = $tag_slug . '->genre:' . $genre_slug;
            }
        }

        // 3. Pin collision categories: Body Horror => content_flag, Comedy => tone.
        $pinned = [
            'body-horror' => 'content_flag',
            'comedy' => 'tone',
        ];
        foreach ($pinned as $slug => $cat) {
            $term = get_term_by('slug', $slug, 'story_tag');
            if ($term instanceof WP_Term) {
                $prev = sanitize_key((string) get_term_meta((int) $term->term_id, 'hw_story_tag_category', true));
                if ($prev !== $cat) {
                    update_term_meta((int) $term->term_id, 'hw_story_tag_category', $cat);
                    $report['category_fixed'][] = $slug . ':' . $cat;
                }
            }
        }

        delete_transient('hw_explore_filter_schema_v1');
        delete_transient('hw_explore_filter_schema_v2');
        update_option('hw_story_tag_dedup_v', $target_v, false);
        if (function_exists('hw_boot_flag_set')) {
            hw_boot_flag_set('story_tag_dedup_v', $target_v);
        }
        return $report;
    }
}

add_action('init', static function () {
    if (is_admin() || (defined('WP_INSTALLING') && WP_INSTALLING)) {
        return;
    }
    hw_story_tag_deduplicate_and_merge_terms(false);
}, 28);

/* ============================================================
   UPDATE FREQUENCY SYNC + DAILY CHUNKED REFRESH
============================================================ */

if (!function_exists('hw_story_compute_updates_per_week')) {
    function hw_story_compute_updates_per_week($story_id, $window_days = 60) {
        $story_id = absint($story_id);
        $window_days = max(30, (int) $window_days);
        if ($story_id <= 0) {
            return 0.0;
        }
        $after = gmdate('Y-m-d H:i:s', time() - ($window_days * DAY_IN_SECONDS));
        $chapter_ids = get_posts([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'fields' => 'ids',
            'posts_per_page' => 250,
            'orderby' => 'date',
            'order' => 'DESC',
            'date_query' => [[
                'column' => 'post_date_gmt',
                'after' => $after,
                'inclusive' => true,
            ]],
            'meta_query' => [[
                'key' => 'story',
                'value' => $story_id,
                'compare' => '=',
            ]],
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);
        $count = count(array_filter(array_map('absint', (array) $chapter_ids)));
        $per_week = $count > 0 ? ((float) $count / max(1.0, ((float) $window_days / 7.0))) : 0.0;
        return round($per_week, 2);
    }
}

if (!function_exists('hw_story_sync_update_frequency_meta')) {
    function hw_story_sync_update_frequency_meta($story_id) {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return;
        }
        $updates_per_week = hw_story_compute_updates_per_week($story_id, 60);
        update_post_meta($story_id, 'hw_updates_per_week', $updates_per_week);
        $last = function_exists('hw_home_get_latest_published_chapter_row') ? hw_home_get_latest_published_chapter_row($story_id) : null;
        $last_ts = $last ? (int) ($last['ts'] ?? 0) : 0;
        update_post_meta($story_id, 'hw_last_updated_ts', $last_ts > 0 ? $last_ts : (int) get_post_modified_time('U', true, $story_id));
    }
}

if (!function_exists('hw_story_sync_update_frequency_on_chapter_save')) {
    function hw_story_sync_update_frequency_on_chapter_save($post_id, $post, $update) {
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }
        if (!$post instanceof WP_Post || $post->post_type !== 'chapter') {
            return;
        }
        $story_id = (int) get_post_meta($post_id, 'story', true);
        if ($story_id <= 0 && $post->post_parent > 0 && get_post_type($post->post_parent) === 'story') {
            $story_id = (int) $post->post_parent;
        }
        if ($story_id > 0) {
            hw_story_sync_update_frequency_meta($story_id);
        }
    }
    add_action('save_post_chapter', 'hw_story_sync_update_frequency_on_chapter_save', 40, 3);
}

if (!function_exists('hw_story_sync_update_frequency_on_story_save')) {
    function hw_story_sync_update_frequency_on_story_save($post_id, $post, $update) {
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }
        if (!$post instanceof WP_Post || $post->post_type !== 'story') {
            return;
        }
        hw_story_sync_update_frequency_meta((int) $post_id);
    }
    add_action('save_post_story', 'hw_story_sync_update_frequency_on_story_save', 40, 3);
}

if (!function_exists('hw_story_refresh_updates_per_week_batch')) {
    /**
     * Chunked daily sweep that refreshes `hw_updates_per_week` across published stories
     * so hiatus/inactive stories decay accurately to 0.0 instead of freezing at their last save.
     *
     * @param int $batch_size
     * @return int Number of stories refreshed.
     */
    function hw_story_refresh_updates_per_week_batch(int $batch_size = 100): int {
        $batch_size = max(10, min(500, $batch_size));
        $lock = function_exists('hw_build_lock_acquire') ? hw_build_lock_acquire('updates_per_week_sweep') : 'nolock';
        if ($lock === '') {
            return 0;
        }
        try {
            $cursor = max(0, (int) get_option('hw_updates_per_week_sweep_cursor', 0));
            global $wpdb;
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}
                 WHERE post_type = 'story' AND post_status = 'publish' AND ID > %d
                 ORDER BY ID ASC
                 LIMIT %d",
                $cursor,
                $batch_size
            ));
            if (!is_array($ids) || empty($ids)) {
                if ($cursor > 0) {
                    update_option('hw_updates_per_week_sweep_cursor', 0, false);
                }
                return 0;
            }
            $ids = array_values(array_filter(array_map('absint', $ids)));
            $processed = 0;
            $last_id = $cursor;
            foreach ($ids as $sid) {
                if (function_exists('hw_story_sync_update_frequency_meta')) {
                    hw_story_sync_update_frequency_meta($sid);
                    $processed++;
                }
                $last_id = max($last_id, $sid);
            }
            $more = count($ids) >= $batch_size;
            update_option('hw_updates_per_week_sweep_cursor', $more ? $last_id : 0, false);
            if ($more && !wp_next_scheduled('hw_story_updates_per_week_sweep_chunk')) {
                wp_schedule_single_event(time() + 120, 'hw_story_updates_per_week_sweep_chunk');
            }
            return $processed;
        } finally {
            if ($lock !== 'nolock' && function_exists('hw_build_lock_release')) {
                hw_build_lock_release('updates_per_week_sweep', $lock);
            }
        }
    }
}

add_action('hw_story_updates_per_week_daily_cron', static function () {
    update_option('hw_updates_per_week_sweep_cursor', 0, false);
    hw_story_refresh_updates_per_week_batch(100);
});
add_action('hw_story_updates_per_week_sweep_chunk', static function () {
    hw_story_refresh_updates_per_week_batch(100);
});
add_action('init', static function () {
    if (!wp_next_scheduled('hw_story_updates_per_week_daily_cron')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'hw_story_updates_per_week_daily_cron');
    }
}, 46);
