<?php
/**
 * Homepage hero slides, random shuffle pool, featured stories, and platform stats.
 * Loaded by HearthWriteHomepage.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @return mixed
 */
function hw_home_get_weekly_prompt_url() {
    $url = (string) apply_filters('hw_home_weekly_prompt_url', '');
    if ($url !== '') return $url;
    $paths = ['writing-arena', 'weekly-prompt', 'writing-prompt', 'contests'];
    foreach ($paths as $slug) {
        $p = get_page_by_path($slug, OBJECT, 'page');
        if ($p instanceof WP_Post && $p->post_status === 'publish') {
            return (string) get_permalink($p);
        }
    }
    return '';
}

/**
 * @param mixed $story_id
 * @return mixed
 */
function hw_home_get_story_chapter_count($story_id) {
    $story_id = absint($story_id);
    if ($story_id <= 0) {
        return 0;
    }
    $cached = metadata_exists('post', $story_id, 'hw_story_published_chapter_count')
        ? max(0, (int) get_post_meta($story_id, 'hw_story_published_chapter_count', true))
        : null;
    // Positive cache is trusted; zero/missing may be stale after chapters were added.
    if ($cached !== null && $cached > 0) {
        return $cached;
    }
    if (function_exists('hw_story_refresh_chapter_catalog')) {
        $catalog = hw_story_refresh_chapter_catalog($story_id);
        return max(0, (int) ($catalog['count'] ?? 0));
    }
    $q = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
        'meta_query' => [[
            'key' => 'story',
            'value' => $story_id,
            'compare' => '=',
        ]],
    ]);
    $count = count($q->posts ?: []);
    if ($count > 0) return $count;
    $q2 = new WP_Query([
        'post_type' => 'chapter',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'post_parent' => $story_id,
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);
    return count($q2->posts ?: []);
}

/**
 * @param mixed $featured_story
 * @param mixed $hidden_gems
 * @param mixed $limit
 * @param mixed $popular
 * @param mixed $random_story
 * @param mixed $recent
 * @param mixed $snapshot
 * @param mixed $trending
 * @return mixed
 */
function hw_home_build_hero_slides($snapshot, $featured_story, $trending, $popular, $hidden_gems = [], $recent = [], $random_story = null, $limit = 5) {
    $slides = [];
    $seen = [];
    $append = static function ($story, $label) use (&$slides, &$seen, $limit) {
        if (!$story || empty($story['id']) || count($slides) >= $limit) return;
        $sid = (int) $story['id'];
        if ($sid <= 0 || isset($seen[$sid])) return;
        $seen[$sid] = true;
        $status = (string) get_post_meta($sid, 'story_status', true);
        if ($status === '') $status = 'Published';
        $latest = hw_home_get_latest_published_chapter_row($sid);
        $read_now_url = $latest ? (string) ($latest['url'] ?? $story['url']) : (string) $story['url'];
        $slides[] = [
            'story' => $story,
            'label' => $label,
            'status' => $status,
            'chapter_count' => hw_home_get_story_chapter_count($sid),
            'read_now_url' => $read_now_url,
        ];
    };
    $append($featured_story, 'Featured Story');
    foreach ($trending as $story) $append($story, 'Trending');
    foreach ($popular as $story) $append($story, 'Popular');

    $env = function_exists('wp_get_environment_type') ? wp_get_environment_type() : '';
    $preview_fill = !empty($snapshot['trending_low_data'])
        || !empty($snapshot['popular_low_data'])
        || !empty($snapshot['hidden_gem_low_data'])
        || (in_array($env, ['local', 'development'], true) && defined('WP_DEBUG') && WP_DEBUG)
        || (defined('HW_HOME_SNAPSHOT_LOW_DATA_MODE') && HW_HOME_SNAPSHOT_LOW_DATA_MODE);

    if ($preview_fill && count($slides) < $limit) {
        foreach ($hidden_gems as $story) $append($story, 'Hidden Gem');
        foreach ($recent as $story) $append($story, 'Recent');
        $append($random_story, 'Random Story');
    }
    if (empty($slides) && $featured_story) $append($featured_story, 'Featured Story');
    if ($preview_fill) {
        $slides[] = hw_home_build_hero_dummy_slide(1);
        $slides[] = hw_home_build_hero_dummy_slide(2);
    }
    // Always finish at 5 slides so the coverflow orbit stays balanced.
    $slot = 1;
    $seen_ids = [];
    foreach ($slides as $slide) {
        $sid = (int) ($slide['story']['id'] ?? 0);
        if ($sid !== 0) {
            $seen_ids[$sid] = true;
        }
    }
    while (count($slides) < $limit && function_exists('hw_home_build_hero_dummy_slide')) {
        $candidate = hw_home_build_hero_dummy_slide($slot);
        $cid = (int) ($candidate['story']['id'] ?? 0);
        $slot++;
        if ($cid !== 0 && isset($seen_ids[$cid])) {
            continue;
        }
        if ($cid !== 0) {
            $seen_ids[$cid] = true;
        }
        $slides[] = $candidate;
    }
    return array_slice($slides, 0, $limit);
}

/**
 * @param mixed $story
 * @return mixed
 */
function hw_home_hidden_gem_detail($story) {
    $story_id = (int) ($story['id'] ?? 0);
    $chapter = hw_home_get_latest_published_chapter_row($story_id);
    return [
        'story' => $story,
        'read_now_url' => $chapter ? (string) ($chapter['url'] ?? $story['url']) : (string) $story['url'],
        'chapter_title' => $chapter ? (string) ($chapter['display'] ?? $chapter['title'] ?? '') : '',
    ];
}

/**
 * Build a deduped client-side pool for Random Story shuffle (snapshot-hydrated rows only; no new ranking queries).
 * Order: current random, hidden gems, then featured / trending / popular / recent until $max_entries.
 *
 * @param array<mixed>|null $random_detail hw_home_hidden_gem_detail shape or null.
 * @param array<mixed>      $hidden_gem_details list of detail arrays.
 * @param array<mixed>|null $featured
 * @param array<mixed>      $trending
 * @param array<mixed>      $popular
 * @param array<mixed>      $recent raw recent rows (not padded display rows).
 * @param int        $max_entries
 * @return array<int, array<string, mixed>>
 */
function hw_home_build_random_shuffle_pool($random_detail, array $hidden_gem_details, $featured, array $trending, array $popular, array $recent, $max_entries = 18) {
    $max_entries = max(1, (int) $max_entries);
    $by_id = [];
    $push_row = static function (array $detail) use (&$by_id, $max_entries) {
        if (count($by_id) >= $max_entries) {
            return;
        }
        $s = $detail['story'] ?? [];
        $id = (int) ($s['id'] ?? 0);
        if ($id <= 0 || isset($by_id[$id])) {
            return;
        }
        $read = (string) ($detail['read_now_url'] ?? $s['url'] ?? '');
        $by_id[$id] = [
            'id' => $id,
            'cover' => (string) ($s['cover'] ?? ''),
            'title' => (string) ($s['title'] ?? ''),
            'excerpt' => (string) ($s['excerpt'] ?? ''),
            'url' => (string) ($s['url'] ?? ''),
            'read_now_url' => $read,
            'views_fmt' => function_exists('number_format_i18n') ? number_format_i18n(max(0, (int) ($s['views'] ?? 0))) : (string) max(0, (int) ($s['views'] ?? 0)),
            'rating_fmt' => function_exists('number_format_i18n') ? number_format_i18n((float) ($s['rating'] ?? 0), 1) : (string) round((float) ($s['rating'] ?? 0), 1),
        ];
    };
    if (is_array($random_detail) && !empty($random_detail['story'])) {
        $push_row($random_detail);
    }
    foreach ($hidden_gem_details as $gd) {
        if (count($by_id) >= $max_entries) {
            break;
        }
        if (is_array($gd)) {
            $push_row($gd);
        }
    }
    $extra = [];
    if (is_array($featured) && !empty($featured['id'])) {
        $extra[] = $featured;
    }
    foreach ($trending as $row) {
        $extra[] = $row;
    }
    foreach ($popular as $row) {
        $extra[] = $row;
    }
    foreach ($recent as $row) {
        $extra[] = $row;
    }
    foreach ($extra as $story) {
        if (count($by_id) >= $max_entries) {
            break;
        }
        if (!is_array($story) || empty($story['id'])) {
            continue;
        }
        if (!empty($story['_hw_placeholder']) || !empty($story['_hw_update_placeholder'])) {
            continue;
        }
        $id = (int) $story['id'];
        if (isset($by_id[$id])) {
            continue;
        }
        $push_row(hw_home_hidden_gem_detail($story));
    }
    return array_values($by_id);
}

/**
 * @param mixed $n
 * @return mixed
 */
function hw_home_format_stat_number($n) {
    $n = (int) $n;
    if ($n >= 1000000) {
        return rtrim(rtrim(number_format($n / 1000000, 1), '0'), '.') . 'M';
    }
    if ($n >= 10000) {
        return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'k';
    }
    return (string) number_format_i18n($n);
}

/**
 * @param mixed $max
 * @param mixed $story_id
 * @return mixed
 */
function hw_home_get_story_genre_chips($story_id, $max = 4) {
    $story_id = absint($story_id);
    $max = max(1, (int) $max);
    $terms = get_the_terms($story_id, 'genre');
    if (empty($terms) || is_wp_error($terms)) {
        return ['Fantasy'];
    }
    $names = [];
    foreach ($terms as $term) {
        if (!empty($term->name)) {
            $names[] = (string) $term->name;
        }
    }
    if (empty($names)) {
        return ['Fantasy'];
    }
    return array_slice($names, 0, $max);
}

/**
 * Story card row enriched for the React featured-stories stack.
 *
 * @return array<string,mixed>|null
 * @param mixed $story_id
 */
function hw_home_enrich_story_card_for_featured($story_id) {
    $row = hw_home_get_story_card_data($story_id);
    if (!$row) {
        return null;
    }
    $row['genres'] = hw_home_get_story_genre_chips($story_id, 6);
    $tag_names = [];
    if (taxonomy_exists('story_tag')) {
        $tag_terms = get_the_terms($story_id, 'story_tag');
        if (!empty($tag_terms) && !is_wp_error($tag_terms)) {
            foreach ($tag_terms as $term) {
                if (!empty($term->name)) {
                    $tag_names[] = (string) $term->name;
                }
            }
        }
    }
    $row['tags'] = array_slice($tag_names, 0, 3);
    $row['recommend_percent'] = max(0, min(100, (float) get_post_meta($story_id, 'recommend_percent', true)));
    return $row;
}

/**
 * Curated featured-story cards for the React homepage stack.
 *
 * @return list<int>
 * @param mixed $limit
 */
function hw_home_collect_featured_story_ids($limit = 5) {
    $limit = max(1, min(8, (int) $limit));
    $ids = [];
    $seen = [];
    $add_ids = static function (array $pool) use (&$ids, &$seen, $limit) {
        foreach ($pool as $id) {
            if (count($ids) >= $limit) {
                return;
            }
            $id = absint($id);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            if (get_post_type($id) !== 'story' || get_post_status($id) !== 'publish') {
                continue;
            }
            $seen[$id] = true;
            $ids[] = $id;
        }
    };

    $featured_id = absint(hw_home_get_featured_story_id());
    if ($featured_id > 0) {
        $add_ids([$featured_id]);
    }
    $add_ids(hw_home_get_snapshot_section_ids('trending_ids'));
    $add_ids(hw_home_get_snapshot_section_ids('popular_ids'));
    $add_ids(hw_home_get_snapshot_section_ids('hidden_gem_ids'));
    $add_ids(hw_home_get_snapshot_section_ids('recent_ids'));

    if (count($ids) < $limit) {
        $fallback = get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => max($limit - count($ids), 1) + 8,
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'ids',
            'no_found_rows' => true,
            'post__not_in' => $ids,
            'ignore_sticky_posts' => true,
        ]);
        $add_ids(is_array($fallback) ? $fallback : []);
    }

    return array_slice($ids, 0, $limit);
}

/**
 * Curated featured-story cards for the React homepage stack.
 *
 * @return array<int,array<string,mixed>>
 * @param mixed $limit
 */
function hw_home_build_featured_stories_cards($limit = 5) {
    $out = [];
    foreach (hw_home_collect_featured_story_ids($limit) as $id) {
        $enriched = hw_home_enrich_story_card_for_featured($id);
        if ($enriched) {
            $out[] = $enriched;
        }
    }
    return $out;
}

/**
 * @return mixed
 */
function hw_home_get_platform_stats_row() {
    $cache_key = 'hw_home_platform_stats_v3';
    $cached = get_transient($cache_key);
    if (is_array($cached) && !empty($cached)) {
        return $cached;
    }

    global $wpdb;
    $stories_published = (int) (wp_count_posts('story')->publish ?? 0);
    $chapters_published = (int) (wp_count_posts('chapter')->publish ?? 0);
    $week_ago = gmdate('Y-m-d H:i:s', strtotime('-7 days', current_time('timestamp')));
    $chapters_week = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'chapter' AND post_status = 'publish' AND post_date_gmt >= %s",
        $week_ago
    ));

    $active_readers = 0;
    $new_today = 0;
    $events_table = function_exists('hw_tracking_table')
        ? hw_tracking_table('hw_tracking_events')
        : hw_table_name('hw_tracking_events');
    $table_exists = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $events_table)) === $events_table);
    if ($table_exists) {
        $month_ago = gmdate('Y-m-d H:i:s', strtotime('-30 days', current_time('timestamp')));
        $today = gmdate('Y-m-d', current_time('timestamp'));
        $active_readers = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT reader_key) FROM %i
             WHERE reader_key != '' AND created_at >= %s",
            $events_table,
            $month_ago
        ));
        $new_today = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT reader_key) FROM %i
             WHERE reader_key != '' AND DATE(created_at) = %s",
            $events_table,
            $today
        ));
    }

    $row = [];
    if ($stories_published > 0) {
        $row[] = ['label' => __('Stories Published', 'default'), 'value' => hw_home_format_stat_number($stories_published)];
    }
    if ($chapters_published > 0) {
        $row[] = ['label' => __('Chapters Live', 'default'), 'value' => hw_home_format_stat_number($chapters_published)];
    }
    if ($chapters_week > 0) {
        $row[] = ['label' => __('Chapters This Week', 'default'), 'value' => hw_home_format_stat_number($chapters_week)];
    }
    if ($active_readers > 0) {
        $row[] = ['label' => __('Active Readers', 'default'), 'value' => hw_home_format_stat_number($active_readers)];
    }
    if ($new_today > 0) {
        $row[] = ['label' => __('New Readers Today', 'default'), 'value' => hw_home_format_stat_number($new_today)];
    }

    if (empty($row) && $stories_published > 0) {
        $row[] = ['label' => __('Stories Published', 'default'), 'value' => hw_home_format_stat_number($stories_published)];
    }

    set_transient($cache_key, $row, 15 * MINUTE_IN_SECONDS);
    return $row;
}
