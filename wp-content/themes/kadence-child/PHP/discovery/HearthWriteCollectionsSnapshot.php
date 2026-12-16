<?php
/**
 * Collections snapshot builder, cron, and admin screens.
 * Loaded by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Collections discovery snapshot (option HW_COLLECTIONS_SNAPSHOT_OPTION).
 * Rebuilt via dedicated cron / admin action; not coupled to homepage snapshot.
 */
function hw_collections_get_snapshot() {
    $snapshot = get_option(HW_COLLECTIONS_SNAPSHOT_OPTION, []);
    return is_array($snapshot) ? $snapshot : [];
}
function hw_collections_default_limits() {
    return [
        'tier1' => 20,
        'tier2' => 8,
        'genre' => 20,
    ];
}
/**
 * @param string $message
 * @param array<string,mixed>|mixed $data
 */
function hw_collections_log($message, $data = []) {
    if (!hw_home_debug_enabled()) {
        return;
    }
    hw_log('debug', 'snapshot_collections', $message, is_array($data) ? $data : ['data' => $data]);
}

/**
 * Map a `genre` taxonomy slug to a collections genre_spotlight bucket key.
 */
function hw_collections_low_data_mode_active($env = null) {
    if ($env === null) {
        $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
    }
    if (defined('HW_COLLECTIONS_LOW_DATA_MODE') && HW_COLLECTIONS_LOW_DATA_MODE) {
        return true;
    }
    return in_array($env, ['local', 'development'], true) && defined('WP_DEBUG') && WP_DEBUG;
}

/**
 * Collections-only: full preview dummy story cards (render layer). WP_DEBUG or HW_COLLECTIONS_LOW_DATA_MODE only.
 */
function hw_collections_visual_dummy_cards_allowed() {
    if (defined('HW_COLLECTIONS_LOW_DATA_MODE') && HW_COLLECTIONS_LOW_DATA_MODE) {
        return true;
    }
    return defined('WP_DEBUG') && WP_DEBUG;
}

/**
 * @return array<string,mixed>
 */
function hw_collections_build_dummy_story_row($slot) {
    $slot = max(1, (int) $slot);
    $slugs = hw_collections_genre_slugs_ordered();
    $g = $slugs[($slot - 1) % max(1, count($slugs))];
    $readers = 820 + (($slot * 173) % 9200);
    $rating = round(3.5 + (($slot * 17) % 45) / 100, 1);
    return [
        '_hw_collections_dummy' => true,
        '_hw_card_class' => 'hw-collections-card--dummy-preview',
        'id' => 0,
        'title' => sprintf(/* translators: %d: preview slot number */ __('Preview Story %d', 'default'), $slot),
        'url' => '#',
        'cover' => 'https://via.placeholder.com/480x720/2a1810/fbbf24?text=' . rawurlencode('Preview ' . $slot),
        'excerpt' => __('Visual layout preview — not a live listing.', 'default'),
        'author' => __('Preview Author', 'default'),
        'genre' => hw_collections_genre_label($g),
        'readers' => $readers,
        'rating' => $rating,
    ];
}

/**
 * Append up to 7 dummy preview cards so rails approach snapshot limit (never writes DB or snapshot).
 *
 * @param array<int,array<string,mixed>> $rows
 * @return array<int,array<string,mixed>>
 */
function hw_collections_pad_rail_dummy_preview_cards(array $rows, $limit) {
    $limit = max(1, (int) $limit);
    if (!hw_collections_visual_dummy_cards_allowed()) {
        return array_values($rows);
    }
    $out = [];
    foreach ($rows as $row) {
        if (!empty($row['_hw_placeholder'])) {
            continue;
        }
        $out[] = $row;
    }
    $n = count($out);
    $need = min(7, max(0, $limit - $n));
    $slot = $n;
    for ($i = 0; $i < $need; $i++) {
        $slot++;
        $out[] = hw_collections_build_dummy_story_row($slot);
    }
    return $out;
}

/**
 * Tier 2 discover mini-covers: pad to $max with sentinel 0 for gradient placeholders.
 *
 * @param int[] $ids
 * @return int[]
 */
function hw_collections_pad_discover_cover_ids(array $ids, $max = 3) {
    $max = max(0, (int) $max);
    if (!hw_collections_visual_dummy_cards_allowed()) {
        return array_slice(array_values(array_filter(array_map('absint', $ids))), 0, $max);
    }
    $out = array_values(array_filter(array_map('absint', $ids)));
    while (count($out) < $max) {
        $out[] = 0;
    }
    return array_slice($out, 0, $max);
}

/**
 * Relaxed list fill for dev/low-data only. Production: only runs when HW_COLLECTIONS_LOW_DATA_MODE or dev+debug.
 *
 * @param array<string,int[]> $lists
 * @param array<string,int> $fallback_applied 1 when fallback filled that list
 */
function hw_collections_apply_low_data_list_fallbacks(array &$lists, array $rows, $tier1, $tier2, array &$fallback_applied) {
    $tier1 = max(1, (int) $tier1);
    $tier2 = max(1, (int) $tier2);
    $pickn = static function (array $cands, $n) {
        usort($cands, static function ($a, $b) {
            return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']);
        });
        return array_values(array_map('absint', array_slice(array_column($cands, 'id'), 0, max(0, (int) $n))));
    };

    if (empty($lists['critically_acclaimed_ids'])) {
        $c = [];
        foreach ($rows as $sid => $m) {
            $rc = (int) ($m['rating_count'] ?? 0);
            $rw = (float) ($m['rating_weighted'] ?? 0);
            if ($rc < 1 || $rw <= 0) {
                continue;
            }
            $c[] = ['id' => (int) $sid, 'score' => $rw * log(2.0 + $rc)];
        }
        $lists['critically_acclaimed_ids'] = $pickn($c, $tier1);
        if (!empty($lists['critically_acclaimed_ids'])) {
            $fallback_applied['critically_acclaimed_ids'] = 1;
        }
    }

    if (empty($lists['rising_ids'])) {
        $r = [];
        foreach ($rows as $sid => $m) {
            $rs = (float) ($m['hw_rising_score'] ?? 0);
            $mom = (float) ($m['hw_momentum_score'] ?? 0);
            $sc = $rs > 0 ? $rs : (0.65 * $mom);
            if ($sc <= 0) {
                continue;
            }
            $r[] = ['id' => (int) $sid, 'score' => $sc];
        }
        $lists['rising_ids'] = $pickn($r, $tier1);
        if (!empty($lists['rising_ids'])) {
            $fallback_applied['rising_ids'] = 1;
        }
    }

    if (empty($lists['hidden_gem_ids'])) {
        $h = [];
        foreach ($rows as $sid => $m) {
            $hg = (float) ($m['hw_hidden_gem_score'] ?? 0);
            $pv = (float) ($m['hw_popularity_score'] ?? 0);
            $h[] = ['id' => (int) $sid, 'score' => $hg > 0 ? $hg : (0.5 * $pv)];
        }
        $lists['hidden_gem_ids'] = $pickn($h, $tier1);
        if (!empty($lists['hidden_gem_ids'])) {
            $fallback_applied['hidden_gem_ids'] = 1;
        }
    }

    if (empty($lists['popular_ids'])) {
        $p = [];
        foreach ($rows as $sid => $m) {
            $u = (int) ($m['hw_story_unique_reader_count'] ?? 0);
            $pv = (float) ($m['hw_popularity_score'] ?? 0);
            $p[] = ['id' => (int) $sid, 'score' => $pv + 0.001 * $u];
        }
        $lists['popular_ids'] = $pickn($p, $tier1);
        if (!empty($lists['popular_ids'])) {
            $fallback_applied['popular_ids'] = 1;
        }
    }

    if (empty($lists['bingeable_ids'])) {
        $b = [];
        foreach ($rows as $sid => $m) {
            $bv = (float) ($m['hw_bingeability_score'] ?? 0);
            $bb = (float) get_post_meta((int) $sid, 'hw_bingeability_base_score', true);
            $b[] = ['id' => (int) $sid, 'score' => max($bv, 0.5 * $bb)];
        }
        $lists['bingeable_ids'] = $pickn($b, $tier1);
        if (!empty($lists['bingeable_ids'])) {
            $fallback_applied['bingeable_ids'] = 1;
        }
    }

    if (empty($lists['strongest_fandom_ids'])) {
        $f = [];
        foreach ($rows as $sid => $m) {
            $fv = (float) ($m['hw_fandom_score'] ?? 0);
            $fs = (float) ($m['hw_fan_strength_score'] ?? 0);
            $f[] = ['id' => (int) $sid, 'score' => max($fv, 0.4 * $fs)];
        }
        $lists['strongest_fandom_ids'] = $pickn($f, $tier1);
        if (!empty($lists['strongest_fandom_ids'])) {
            $fallback_applied['strongest_fandom_ids'] = 1;
        }
    }

    if (empty($lists['consistently_updated_ids'])) {
        $c = [];
        foreach ($rows as $sid => $m) {
            $cv = (float) ($m['hw_consistency_score'] ?? 0);
            $mom = (float) ($m['hw_momentum_score'] ?? 0);
            $c[] = ['id' => (int) $sid, 'score' => max($cv, 0.45 * $mom)];
        }
        $lists['consistently_updated_ids'] = $pickn($c, $tier1);
        if (!empty($lists['consistently_updated_ids'])) {
            $fallback_applied['consistently_updated_ids'] = 1;
        }
    }

    if (empty($lists['new_noteworthy_ids'])) {
        $max_age = max(1, function_exists('hw_new_noteworthy_shelf_max_age_days') ? (int) hw_new_noteworthy_shelf_max_age_days() : 90);
        $n = [];
        foreach ($rows as $sid => $m) {
            $age = (float) ($m['_age_days'] ?? 9999);
            if ($age > $max_age) {
                continue;
            }
            $nw = (float) ($m['hw_new_noteworthy_score'] ?? 0);
            $mom = (float) ($m['hw_momentum_score'] ?? 0);
            $n[] = ['id' => (int) $sid, 'score' => max($nw, 0.5 * $mom) + max(0, ($max_age - $age) / $max_age) * 0.01];
        }
        $lists['new_noteworthy_ids'] = $pickn($n, $tier1);
        if (!empty($lists['new_noteworthy_ids'])) {
            $fallback_applied['new_noteworthy_ids'] = 1;
        }
    }

    if (empty($lists['trending_ids'])) {
        $t = [];
        foreach ($rows as $sid => $m) {
            $ru = (int) ($m['hw_recent_unique_reader_count_7d'] ?? 0);
            $ro = (int) ($m['hw_recent_open_count_7d'] ?? 0);
            $mom = (float) ($m['hw_momentum_score'] ?? 0);
            $t[] = ['id' => (int) $sid, 'score' => 0.35 * $ru + 0.30 * $ro + 0.35 * $mom];
        }
        $lists['trending_ids'] = $pickn($t, $tier2);
        if (!empty($lists['trending_ids'])) {
            $fallback_applied['trending_ids'] = 1;
        }
    }
}

/**
 * Build admin/diagnostic payload: counts, ids, fallback flags, score rows for stories in each list.
 *
 * @param array<string,int[]> $lists
 * @param array<string,int> $fallback_applied
 * @param array<int,array<string,mixed>> $rows
 * @return array<string,array<string,mixed>>
 */
function hw_collections_build_list_diagnostics(array $lists, array $fallback_applied, array $rows) {
    $keys = [
        'critically_acclaimed_ids',
        'rising_ids',
        'hidden_gem_ids',
        'popular_ids',
        'bingeable_ids',
        'strongest_fandom_ids',
        'consistently_updated_ids',
        'new_noteworthy_ids',
        'trending_ids',
    ];
    $out = [];
    foreach ($keys as $key) {
        $ids = isset($lists[$key]) && is_array($lists[$key]) ? array_values(array_map('absint', $lists[$key])) : [];
        $items = [];
        foreach ($ids as $story_id) {
            if ($story_id <= 0 || !isset($rows[$story_id])) {
                continue;
            }
            $r = $rows[$story_id];
            $items[] = [
                'story_id' => $story_id,
                'title' => (string) get_the_title($story_id),
                'hw_critical_score' => (float) ($r['hw_critical_score'] ?? 0),
                'hw_rising_score' => (float) ($r['hw_rising_score'] ?? 0),
                'hw_fandom_score' => (float) ($r['hw_fandom_score'] ?? 0),
                'hw_consistency_score' => (float) ($r['hw_consistency_score'] ?? 0),
                'hw_new_noteworthy_score' => (float) ($r['hw_new_noteworthy_score'] ?? 0),
                'hw_momentum_score' => (float) ($r['hw_momentum_score'] ?? 0),
                'hw_popularity_score' => (float) ($r['hw_popularity_score'] ?? 0),
                'hw_hidden_gem_score' => (float) ($r['hw_hidden_gem_score'] ?? 0),
                'hw_bingeability_score' => (float) ($r['hw_bingeability_score'] ?? 0),
                'hw_story_unique_reader_count' => (int) ($r['hw_story_unique_reader_count'] ?? 0),
                'rating_count' => (int) ($r['rating_count'] ?? 0),
                'rating_weighted' => (float) ($r['rating_weighted'] ?? 0),
                'hw_recent_unique_reader_count_7d' => (int) ($r['hw_recent_unique_reader_count_7d'] ?? 0),
                'hw_recent_open_count_7d' => (int) ($r['hw_recent_open_count_7d'] ?? 0),
                '_age_days' => (float) ($r['_age_days'] ?? 0),
            ];
        }
        $out[$key] = [
            'count' => count($ids),
            'ids' => $ids,
            'fallback_applied' => !empty($fallback_applied[$key]) ? 1 : 0,
            'items' => $items,
        ];
    }
    return $out;
}

function hw_collections_genre_bucket_key($term_slug) {
    $s = sanitize_title((string) $term_slug);
    $aliases = [
        'sci-fi' => 'sci_fi',
        'science-fiction' => 'sci_fi',
        'science_fiction' => 'sci_fi',
        'scifi' => 'sci_fi',
        'sf' => 'sci_fi',
        'detective' => 'mystery',
        'crime-fiction' => 'thriller',
        'crime' => 'thriller',
    ];
    if (isset($aliases[$s])) {
        $s = $aliases[$s];
    }
    $allowed = ['fantasy', 'sci_fi', 'romance', 'mystery', 'thriller', 'horror', 'adventure', 'action', 'drama', 'comedy'];
    return in_array($s, $allowed, true) ? $s : '';
}

/**
 * @param bool $force Reserved (e.g. future heavier paths). Discovery recalc always runs for all stories when filter allows.
 * @return array|array{status:string}
 */
function hw_collections_build_snapshot_v1($force = false) {
    // Exclusion is unconditional, including for a forced admin rebuild. See the
    // note on hw_home_build_snapshot_v1() for why `$force` no longer skips it.
    $lock = hw_build_lock_acquire('collections_snapshot');
    if ($lock === '') {
        hw_collections_log('build skipped: lock held', ['forced' => (bool) $force ? 1 : 0]);
        return ['status' => 'locked'];
    }
    $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
    $prev = hw_collections_get_snapshot();
    $limits = isset($prev['limits']) && is_array($prev['limits'])
        ? array_merge(hw_collections_default_limits(), array_intersect_key($prev['limits'], array_flip(['tier1', 'tier2', 'genre'])))
        : hw_collections_default_limits();
    $limits['tier1'] = max(1, (int) $limits['tier1']);
    $limits['tier2'] = max(1, (int) $limits['tier2']);
    $limits['genre'] = max(1, (int) $limits['genre']);

    try {
        $q = new WP_Query([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);
        $story_ids = array_values(array_filter(array_map('absint', ($q->posts ?: []))));

        $recalc_ran = false;
        if (function_exists('hw_tracking_recalc_discovery') && apply_filters('hw_collections_recalc_discovery_on_build', false, $story_ids, $force)) {
            @set_time_limit((int) apply_filters('hw_collections_recalc_time_limit', 600));
            foreach ($story_ids as $sid) {
                hw_tracking_recalc_discovery((int) $sid);
            }
            $recalc_ran = true;
        }

        if (!empty($story_ids)) {
            foreach (array_chunk($story_ids, 200) as $chunk) {
                if (function_exists('_prime_post_caches')) {
                    _prime_post_caches($chunk, true, true);
                }
                if (function_exists('update_meta_cache')) {
                    update_meta_cache('post', $chunk);
                }
                if (function_exists('update_object_term_cache')) {
                    update_object_term_cache($chunk, 'story');
                }
            }
        }

        $all_unique = [];
        $all_follow = [];
        foreach ($story_ids as $sid) {
            $u = max(0, (int) get_post_meta($sid, 'hw_story_unique_reader_count', true));
            $f = max(0, (int) get_post_meta($sid, 'follow_count', true));
            if ($u > 0) {
                $all_unique[] = $u;
            }
            if ($f > 0) {
                $all_follow[] = $f;
            }
        }
        $unique_p90 = 1.0;
        $follow_p90 = 1.0;
        if (!empty($all_unique) && function_exists('hw_tracking_percentile')) {
            $unique_p90 = max(1.0, (float) hw_tracking_percentile($all_unique, 0.90));
        }
        if (!empty($all_follow) && function_exists('hw_tracking_percentile')) {
            $follow_p90 = max(1.0, (float) hw_tracking_percentile($all_follow, 0.90));
        }
        $norm = ['unique_p90' => $unique_p90, 'follow_p90' => $follow_p90, 'rating_conf_target' => 20.0];

        $rows = [];
        $now_ts = (int) current_time('timestamp');
        foreach ($story_ids as $sid) {
            $unique = max(0, (int) get_post_meta($sid, 'hw_story_unique_reader_count', true));
            $follow = max(0, (int) get_post_meta($sid, 'follow_count', true));
            $rating_weighted = max(0, (float) get_post_meta($sid, 'rating_weighted', true));
            $rating_count = max(0, (int) get_post_meta($sid, 'rating_count', true));
            $momentum = max(0, (float) get_post_meta($sid, 'hw_momentum_score', true));
            $recent_unique = max(0, (int) get_post_meta($sid, 'hw_recent_unique_reader_count_7d', true));
            $recent_open = max(0, (int) get_post_meta($sid, 'hw_recent_open_count_7d', true));
            $meta_row = [
                'story_id' => $sid,
                'hw_story_unique_reader_count' => $unique,
                'follow_count' => $follow,
                'rating_weighted' => $rating_weighted,
                'rating_count' => $rating_count,
                'hw_momentum_score' => $momentum,
                'hw_recent_unique_reader_count_7d' => $recent_unique,
                'hw_recent_open_count_7d' => $recent_open,
                'hw_hidden_gem_score' => (float) get_post_meta($sid, 'hw_hidden_gem_score', true),
                'hw_bingeability_score' => (float) get_post_meta($sid, 'hw_bingeability_score', true),
                'hw_popularity_score' => (float) get_post_meta($sid, 'hw_popularity_score', true),
                'hw_critical_score' => (float) get_post_meta($sid, 'hw_critical_score', true),
                'hw_rising_score' => (float) get_post_meta($sid, 'hw_rising_score', true),
                'hw_fandom_score' => (float) get_post_meta($sid, 'hw_fandom_score', true),
                'hw_consistency_score' => (float) get_post_meta($sid, 'hw_consistency_score', true),
                'hw_new_noteworthy_score' => (float) get_post_meta($sid, 'hw_new_noteworthy_score', true),
            ];
            if (function_exists('hw_ranking_extend_story_row_benchmark_fields')) {
                $meta_row = hw_ranking_extend_story_row_benchmark_fields($sid, $meta_row);
            }
            $pub = (int) get_post_time('U', true, $sid);
            $meta_row['_pub_ts'] = $pub;
            $meta_row['_age_days'] = $pub > 0 ? max(0, ($now_ts - $pub) / DAY_IN_SECONDS) : 9999;
            $meta_row['_is_classic'] = hw_story_is_classic($sid);
            $rows[$sid] = $meta_row;
        }

        $bench_pre = function_exists('hw_ranking_build_benchmark_pack') ? hw_ranking_build_benchmark_pack($rows) : null;
        foreach ($rows as $sid => $mrow) {
            $pv = (float) hw_home_compute_popularity_score($mrow, $norm, $bench_pre);
            if ($pv <= 0 && !empty($mrow['_is_classic'])) {
                $pv = (float) HW_CLASSIC_BASELINE_POPULARITY;
            }
            $rows[$sid]['hw_popularity_score'] = $pv;
            update_post_meta((int) $sid, 'hw_popularity_score', hw_score_to_stored($pv));
        }
        $bench_post = function_exists('hw_ranking_build_benchmark_pack') ? hw_ranking_build_benchmark_pack($rows) : null;
        if (is_array($bench_post) && function_exists('hw_ranking_persist_site_benchmarks_option')) {
            hw_ranking_persist_site_benchmarks_option($bench_post['profiles'], 'collections_snapshot');
        }
        if (is_array($bench_post) && function_exists('hw_ranking_sync_discovery_transient_from_profiles')) {
            hw_ranking_sync_discovery_transient_from_profiles($bench_post['profiles']);
        }
        if (is_array($bench_post) && function_exists('hw_ranking_persist_story_percentile_meta')) {
            hw_ranking_persist_story_percentile_meta($rows, $bench_post['sorted']);
        }
        $sorted_for_rank = (is_array($bench_post) && !empty($bench_post['sorted'])) ? $bench_post['sorted'] : [];

        $tier1 = (int) $limits['tier1'];
        $tier2 = (int) $limits['tier2'];
        $genre_lim = (int) $limits['genre'];

        $pick = static function (array $cands, $n) {
            usort($cands, static function ($a, $b) {
                return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']);
            });
            return array_values(array_map('absint', array_slice(array_column($cands, 'id'), 0, max(0, (int) $n))));
        };

        $sort_c = static function ($slug, array $m, array $sorted_for_rank) {
            $field_map = [
                'critical' => 'hw_critical_score',
                'rising' => 'hw_rising_score',
                'hidden_gem' => 'hw_hidden_gem_score',
                'popularity_stored' => 'hw_popularity_score',
                'bingeability' => 'hw_bingeability_score',
                'fandom' => 'hw_fandom_score',
                'consistency' => 'hw_consistency_score',
                'new_noteworthy' => 'hw_new_noteworthy_score',
                'momentum' => 'hw_momentum_score',
            ];
            $slug = sanitize_key((string) $slug);
            $field = isset($field_map[$slug]) ? $field_map[$slug] : 'hw_critical_score';
            if (empty($sorted_for_rank) || !function_exists('hw_ranking_composite_for_metric_slug')) {
                return (float) ($m[$field] ?? 0);
            }
            return hw_ranking_composite_for_metric_slug($slug, $m, $sorted_for_rank);
        };

        $crit = [];
        foreach ($rows as $sid => $m) {
            if (empty($m['_is_classic']) && ((int) $m['rating_count'] < 5 || (float) $m['rating_weighted'] < 3.2)) {
                continue;
            }
            $sc = (float) ($m['hw_critical_score'] ?? 0);
            if ($sc <= 0) {
                continue;
            }
            $crit[] = ['id' => (int) $sid, 'score' => $sort_c('critical', $m, $sorted_for_rank)];
        }
        $critically_acclaimed_ids = $pick($crit, $tier1);

        $rising = [];
        foreach ($rows as $sid => $m) {
            if ((float) ($m['hw_rising_score'] ?? 0) <= 0 || (float) ($m['_age_days'] ?? 9999) > 730) {
                continue;
            }
            $rising[] = ['id' => (int) $sid, 'score' => $sort_c('rising', $m, $sorted_for_rank)];
        }
        $rising_ids = $pick($rising, $tier1);

        $gems = [];
        foreach ($rows as $sid => $m) {
            $hg = (float) ($m['hw_hidden_gem_score'] ?? 0);
            if ($hg <= 0) {
                continue;
            }
            $gems[] = ['id' => (int) $sid, 'score' => $sort_c('hidden_gem', $m, $sorted_for_rank)];
        }
        $hidden_gem_ids = $pick($gems, $tier1);

        $pop = [];
        foreach ($rows as $sid => $m) {
            $popular_ok = ((int) $m['hw_story_unique_reader_count'] >= 25) && ((int) $m['rating_count'] >= 5);
            $pv = (float) ($m['hw_popularity_score'] ?? 0);
            if ((!$popular_ok && empty($m['_is_classic'])) || $pv <= 0) {
                continue;
            }
            $pop[] = ['id' => (int) $sid, 'score' => $sort_c('popularity_stored', $m, $sorted_for_rank)];
        }
        $popular_ids = $pick($pop, $tier1);

        $binge = [];
        foreach ($rows as $sid => $m) {
            $bv = (float) ($m['hw_bingeability_score'] ?? 0);
            if ($bv <= 0) {
                continue;
            }
            $binge[] = ['id' => (int) $sid, 'score' => $sort_c('bingeability', $m, $sorted_for_rank)];
        }
        $bingeable_ids = $pick($binge, $tier1);

        $fan = [];
        foreach ($rows as $sid => $m) {
            $fv = (float) ($m['hw_fandom_score'] ?? 0);
            if ($fv <= 0) {
                continue;
            }
            $fan[] = ['id' => (int) $sid, 'score' => $sort_c('fandom', $m, $sorted_for_rank)];
        }
        $strongest_fandom_ids = $pick($fan, $tier1);

        $cons = [];
        foreach ($rows as $sid => $m) {
            $cv = (float) ($m['hw_consistency_score'] ?? 0);
            if ($cv <= 0) {
                continue;
            }
            $cons[] = ['id' => (int) $sid, 'score' => $sort_c('consistency', $m, $sorted_for_rank)];
        }
        $consistently_updated_ids = $pick($cons, $tier1);

        $newnw = [];
        foreach ($rows as $sid => $m) {
            if ((float) ($m['_age_days'] ?? 9999) > (function_exists('hw_new_noteworthy_shelf_max_age_days') ? hw_new_noteworthy_shelf_max_age_days() : 90) || (float) ($m['hw_new_noteworthy_score'] ?? 0) <= 0) {
                continue;
            }
            $newnw[] = ['id' => (int) $sid, 'score' => $sort_c('new_noteworthy', $m, $sorted_for_rank)];
        }
        $new_noteworthy_ids = $pick($newnw, $tier1);

        $trend = [];
        foreach ($rows as $sid => $m) {
            $trending_ok = ((int) $m['hw_recent_unique_reader_count_7d'] >= 5) || ((int) $m['hw_recent_open_count_7d'] >= 10);
            $mv = (float) ($m['hw_momentum_score'] ?? 0);
            if ((!$trending_ok && empty($m['_is_classic'])) || $mv <= 0) {
                continue;
            }
            $trend[] = ['id' => (int) $sid, 'score' => $sort_c('momentum', $m, $sorted_for_rank)];
        }
        $trending_ids = $pick($trend, $tier2);

        $genre_slugs = ['fantasy', 'sci_fi', 'romance', 'mystery', 'thriller', 'horror', 'adventure', 'action', 'drama', 'comedy'];
        $genre_candidates = [];
        foreach ($genre_slugs as $g) {
            $genre_candidates[$g] = [];
        }
        foreach ($rows as $sid => $m) {
            $terms = get_the_terms($sid, 'genre');
            if (empty($terms) || is_wp_error($terms)) {
                continue;
            }
            $pv = (float) ($m['hw_popularity_score'] ?? 0);
            if ($pv <= 0) {
                continue;
            }
            $gscore = $sort_c('popularity_stored', $m, $sorted_for_rank);
            foreach ($terms as $term) {
                $key = hw_collections_genre_bucket_key($term->slug);
                if ($key === '') {
                    continue;
                }
                $genre_candidates[$key][] = ['id' => (int) $sid, 'score' => $gscore];
            }
        }
        $gp_prev = isset($prev['genre_spotlight']['active_genre']) ? sanitize_key((string) $prev['genre_spotlight']['active_genre']) : '';
        $active_genre = in_array($gp_prev, $genre_slugs, true) ? $gp_prev : $genre_slugs[(int) (gmdate('z') % count($genre_slugs))];
        $genres_out = [];
        foreach ($genre_slugs as $g) {
            $genres_out[$g] = $pick($genre_candidates[$g], $genre_lim);
        }

        $list_keys = [
            'critically_acclaimed_ids',
            'rising_ids',
            'hidden_gem_ids',
            'popular_ids',
            'bingeable_ids',
            'strongest_fandom_ids',
            'consistently_updated_ids',
            'new_noteworthy_ids',
            'trending_ids',
        ];
        $lists = [
            'critically_acclaimed_ids' => $critically_acclaimed_ids,
            'rising_ids' => $rising_ids,
            'hidden_gem_ids' => $hidden_gem_ids,
            'popular_ids' => $popular_ids,
            'bingeable_ids' => $bingeable_ids,
            'strongest_fandom_ids' => $strongest_fandom_ids,
            'consistently_updated_ids' => $consistently_updated_ids,
            'new_noteworthy_ids' => $new_noteworthy_ids,
            'trending_ids' => $trending_ids,
        ];
        $fallback_applied = array_fill_keys($list_keys, 0);
        $collections_low_data = hw_collections_low_data_mode_active($env);
        if ($collections_low_data) {
            hw_collections_apply_low_data_list_fallbacks($lists, $rows, $tier1, $tier2, $fallback_applied);
        }
        $critically_acclaimed_ids = $lists['critically_acclaimed_ids'];
        $rising_ids = $lists['rising_ids'];
        $hidden_gem_ids = $lists['hidden_gem_ids'];
        $popular_ids = $lists['popular_ids'];
        $bingeable_ids = $lists['bingeable_ids'];
        $strongest_fandom_ids = $lists['strongest_fandom_ids'];
        $consistently_updated_ids = $lists['consistently_updated_ids'];
        $new_noteworthy_ids = $lists['new_noteworthy_ids'];
        $trending_ids = $lists['trending_ids'];

        $list_diagnostics = hw_collections_build_list_diagnostics($lists, $fallback_applied, $rows);

        $snapshot = [
            'version' => HW_COLLECTIONS_SNAPSHOT_VERSION,
            'generated_at' => current_time('mysql'),
            'limits' => $limits,
            'norms' => (is_array($bench_post) && !empty($bench_post['profiles'])) ? $bench_post['profiles'] : [],
            'collections_low_data_mode' => $collections_low_data ? 1 : 0,
            'list_fallback_applied' => $fallback_applied,
            'critically_acclaimed_ids' => $critically_acclaimed_ids,
            'rising_ids' => $rising_ids,
            'hidden_gem_ids' => $hidden_gem_ids,
            'popular_ids' => $popular_ids,
            'bingeable_ids' => $bingeable_ids,
            'strongest_fandom_ids' => $strongest_fandom_ids,
            'consistently_updated_ids' => $consistently_updated_ids,
            'new_noteworthy_ids' => $new_noteworthy_ids,
            'trending_ids' => $trending_ids,
            'genre_spotlight' => [
                'active_genre' => $active_genre,
                'genres' => $genres_out,
            ],
        ];

        $diag_stories = [];
        $sorted_diag = (is_array($bench_post) && !empty($bench_post['sorted'])) ? $bench_post['sorted'] : [];
        foreach (array_slice($story_ids, 0, 80) as $sid) {
            if (!isset($rows[$sid])) {
                continue;
            }
            $r = $rows[$sid];
            $pct_ranks = (!empty($sorted_diag) && function_exists('hw_ranking_row_percentile_ranks'))
                ? hw_ranking_row_percentile_ranks($r, $sorted_diag)
                : [];
            $diag_stories[] = [
                'story_id' => (int) $sid,
                'title' => (string) get_the_title($sid),
                'hw_critical_score' => (float) ($r['hw_critical_score'] ?? 0),
                'hw_rising_score' => (float) ($r['hw_rising_score'] ?? 0),
                'hw_fandom_score' => (float) ($r['hw_fandom_score'] ?? 0),
                'hw_consistency_score' => (float) ($r['hw_consistency_score'] ?? 0),
                'hw_new_noteworthy_score' => (float) ($r['hw_new_noteworthy_score'] ?? 0),
                'hw_momentum_score' => (float) ($r['hw_momentum_score'] ?? 0),
                'hw_popularity_score' => (float) ($r['hw_popularity_score'] ?? 0),
                'hw_hidden_gem_score' => (float) ($r['hw_hidden_gem_score'] ?? 0),
                'hw_bingeability_score' => (float) ($r['hw_bingeability_score'] ?? 0),
                'percentile_ranks' => $pct_ranks,
            ];
        }

        set_transient(HW_COLLECTIONS_SNAPSHOT_DIAG_TRANSIENT, [
            'generated_at' => current_time('mysql'),
            'environment' => $env,
            'story_count' => count($story_ids),
            'recalc_ran' => $recalc_ran ? 1 : 0,
            'collections_low_data_mode' => $collections_low_data ? 1 : 0,
            'list_fallback_applied' => $fallback_applied,
            'list_diagnostics' => $list_diagnostics,
            'limits' => $limits,
            'norms' => (is_array($bench_post) && !empty($bench_post['profiles'])) ? $bench_post['profiles'] : [],
            'benchmark_story_count' => (is_array($bench_post) && isset($bench_post['story_count'])) ? (int) $bench_post['story_count'] : 0,
            'critically_acclaimed_ids' => $critically_acclaimed_ids,
            'rising_ids' => $rising_ids,
            'hidden_gem_ids' => $hidden_gem_ids,
            'popular_ids' => $popular_ids,
            'bingeable_ids' => $bingeable_ids,
            'strongest_fandom_ids' => $strongest_fandom_ids,
            'consistently_updated_ids' => $consistently_updated_ids,
            'new_noteworthy_ids' => $new_noteworthy_ids,
            'trending_ids' => $trending_ids,
            'genre_spotlight_active' => $active_genre,
            'stories' => $diag_stories,
        ], 10 * MINUTE_IN_SECONDS);

        update_option(HW_COLLECTIONS_SNAPSHOT_OPTION, $snapshot, false);
        if (function_exists('hw_discovery_bump_guest_cache_version')) {
            hw_discovery_bump_guest_cache_version();
        }
        hw_collections_log('build complete', [
            'stories' => count($story_ids),
            'recalc' => $recalc_ran ? 1 : 0,
        ]);
        return $snapshot;
    } finally {
        hw_build_lock_release('collections_snapshot', $lock);
    }
}

function hw_collections_cron_rebuild_snapshot() {
    hw_collections_build_snapshot_v1(false);
}
add_action(HW_COLLECTIONS_SNAPSHOT_CRON_HOOK, 'hw_collections_cron_rebuild_snapshot');

function hw_collections_admin_rebuild_snapshot() {
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden');
    }
    check_admin_referer('hw_collections_rebuild_snapshot');
    $snapshot = hw_collections_build_snapshot_v1(true);
    set_transient('hw_collections_last_rebuild_result', $snapshot, 10 * MINUTE_IN_SECONDS);
    $redirect = add_query_arg(
        'hw_collections_rebuilt',
        isset($snapshot['status']) && $snapshot['status'] === 'locked' ? 'locked' : '1',
        admin_url('tools.php?page=hw-collections-snapshot')
    );
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_hw_collections_rebuild_snapshot', 'hw_collections_admin_rebuild_snapshot');

function hw_collections_admin_menu() {
    add_management_page(
        __('HearthWrite collections snapshot', 'default'),
        __('HW Collections snapshot', 'default'),
        'manage_options',
        'hw-collections-snapshot',
        'hw_collections_admin_screen'
    );
}
add_action('admin_menu', 'hw_collections_admin_menu');

function hw_collections_admin_screen() {
    if (!current_user_can('manage_options')) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin redirect notice flag.
    if (isset($_GET['hw_collections_rebuilt'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin redirect notice flag.
        $st = sanitize_key((string) wp_unslash($_GET['hw_collections_rebuilt']));
        if ($st === '1') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Collections snapshot rebuilt.', 'default') . '</p></div>';
        } elseif ($st === 'locked') {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Rebuild skipped: another build was in progress (lock). Try again in a few minutes.', 'default') . '</p></div>';
        }
    }
    $rebuild_url = wp_nonce_url(admin_url('admin-post.php?action=hw_collections_rebuild_snapshot'), 'hw_collections_rebuild_snapshot');
    $diag = get_transient(HW_COLLECTIONS_SNAPSHOT_DIAG_TRANSIENT);
    $snap = hw_collections_get_snapshot();
    $next = wp_next_scheduled(HW_COLLECTIONS_SNAPSHOT_CRON_HOOK);
    echo '<div class="wrap"><h1>' . esc_html__('HearthWrite collections snapshot', 'default') . '</h1>';
    echo '<p>' . esc_html__('Rebuilds the hw_collections_snapshot_v1 option (separate from the homepage snapshot). Scheduled every fifteen minutes.', 'default') . '</p>';
    echo '<p><a class="button button-primary" href="' . esc_url($rebuild_url) . '">' . esc_html__('Rebuild now (all stories + discovery)', 'default') . '</a></p>';
    echo '<h2>' . esc_html__('Schedule', 'default') . '</h2>';
    echo '<p>' . ($next ? esc_html(sprintf(__('Next cron run: %s', 'default'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), $next))) : esc_html__('Cron event not scheduled yet.', 'default')) . '</p>';
    echo '<h2>' . esc_html__('Stored snapshot summary', 'default') . '</h2>';
    echo '<table class="widefat striped"><tbody>';
    echo '<tr><th>' . esc_html__('generated_at', 'default') . '</th><td>' . esc_html((string) ($snap['generated_at'] ?? '')) . '</td></tr>';
    echo '<tr><th>' . esc_html__('limits', 'default') . '</th><td><pre style="margin:0">' . esc_html(wp_json_encode($snap['limits'] ?? [], JSON_PRETTY_PRINT)) . '</pre></td></tr>';
    echo '<tr><th>' . esc_html__('critically_acclaimed_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['critically_acclaimed_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('rising_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['rising_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('hidden_gem_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['hidden_gem_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('popular_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['popular_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('bingeable_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['bingeable_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('strongest_fandom_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['strongest_fandom_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('consistently_updated_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['consistently_updated_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('new_noteworthy_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['new_noteworthy_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('trending_ids', 'default') . '</th><td>' . esc_html(implode(', ', array_map('strval', (array) ($snap['trending_ids'] ?? [])))) . '</td></tr>';
    echo '<tr><th>' . esc_html__('genre_spotlight.active_genre', 'default') . '</th><td>' . esc_html((string) (($snap['genre_spotlight']['active_genre'] ?? ''))) . '</td></tr>';
    echo '</tbody></table>';
    echo '<h2>' . esc_html__('Last build diagnostics (transient)', 'default') . '</h2>';
    if (!is_array($diag) || empty($diag)) {
        echo '<p>' . esc_html__('No diagnostics yet. Run a rebuild or wait for cron.', 'default') . '</p>';
    } else {
        echo '<p><code>recalc_ran</code>: ' . esc_html((string) ($diag['recalc_ran'] ?? ''))
            . ' &mdash; <code>story_count</code>: ' . esc_html((string) ($diag['story_count'] ?? ''))
            . ' &mdash; <code>collections_low_data_mode</code>: ' . esc_html((string) ($diag['collections_low_data_mode'] ?? '0'))
            . '</p>';
        $ld = isset($diag['list_diagnostics']) && is_array($diag['list_diagnostics']) ? $diag['list_diagnostics'] : [];
        if (!empty($ld)) {
            echo '<h3>' . esc_html__('List diagnostics', 'default') . '</h3>';
            foreach ($ld as $list_key => $block) {
                if (!is_array($block)) {
                    continue;
                }
                $cnt = (int) ($block['count'] ?? 0);
                $fb = !empty($block['fallback_applied']) ? 'yes' : 'no';
                $ids = isset($block['ids']) && is_array($block['ids']) ? $block['ids'] : [];
                echo '<h4>' . esc_html($list_key) . '</h4>';
                echo '<p><strong>' . esc_html__('Count', 'default') . ':</strong> ' . esc_html((string) $cnt)
                    . ' &mdash; <strong>' . esc_html__('Fallback applied', 'default') . ':</strong> ' . esc_html($fb)
                    . ' &mdash; <strong>IDs:</strong> ' . esc_html(implode(', ', array_map('strval', $ids))) . '</p>';
                $items = isset($block['items']) && is_array($block['items']) ? $block['items'] : [];
                if (!empty($items)) {
                    echo '<table class="widefat striped" style="margin-bottom:24px"><thead><tr>';
                    echo '<th>' . esc_html__('ID', 'default') . '</th><th>' . esc_html__('Title', 'default') . '</th>';
                    echo '<th>critical</th><th>rising</th><th>fandom</th><th>consistency</th><th>new</th>';
                    echo '<th>momentum</th><th>popularity</th><th>hidden gem</th><th>binge</th><th>readers</th><th>ratings</th>';
                    echo '</tr></thead><tbody>';
                    foreach ($items as $it) {
                        if (!is_array($it)) {
                            continue;
                        }
                        echo '<tr>';
                        echo '<td>' . esc_html((string) ($it['story_id'] ?? '')) . '</td>';
                        echo '<td>' . esc_html(wp_trim_words((string) ($it['title'] ?? ''), 8, '…')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_critical_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_rising_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_fandom_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_consistency_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_new_noteworthy_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_momentum_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_popularity_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_hidden_gem_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_bingeability_score'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['hw_story_unique_reader_count'] ?? '')) . '</td>';
                        echo '<td>' . esc_html((string) ($it['rating_count'] ?? '')) . '</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table>';
                }
            }
        }
        echo '<h3>' . esc_html__('Raw diagnostic JSON', 'default') . '</h3>';
        echo '<pre style="max-height:320px;overflow:auto;background:#f6f7f7;padding:12px;">' . esc_html(wp_json_encode($diag, JSON_PRETTY_PRINT)) . '</pre>';
    }
    echo '</div>';
}
