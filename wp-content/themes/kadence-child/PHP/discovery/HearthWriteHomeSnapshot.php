<?php
/**
 * Homepage snapshot builder, cron, and admin rebuild.
 * Loaded by HearthWriteCoreSystems.php.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * When true (e.g. via wp-config.php), collections snapshot uses relaxed list fallbacks if strict lists are empty.
 * Also active when environment is local/development and WP_DEBUG is on (see hw_collections_low_data_mode_active()).
 */
if (!defined('HW_COLLECTIONS_LOW_DATA_MODE')) {
    define('HW_COLLECTIONS_LOW_DATA_MODE', false);
}

function hw_home_debug_enabled() {
    $enabled = defined('HW_TRACKING_DEBUG_REQUEST_LOGS') && HW_TRACKING_DEBUG_REQUEST_LOGS;
    return (bool) apply_filters('hw_home_debug_logs', $enabled);
}

/**
 * Snapshot build trace. Routes through hw_log() so the records are structured
 * and reachable without shell access; the debug gate below is unchanged.
 *
 * @param string $message
 * @param array<string,mixed>|mixed $data
 */
function hw_home_log($message, $data = []) {
    if (!hw_home_debug_enabled()) return;
    hw_log('debug', 'snapshot_home', $message, is_array($data) ? $data : ['data' => $data]);
}

function hw_home_get_snapshot() {
    $snapshot = get_option(HW_HOME_SNAPSHOT_OPTION, []);
    return is_array($snapshot) ? $snapshot : [];
}

function hw_home_get_snapshot_section_ids($section_key) {
    $snapshot = hw_home_get_snapshot();
    $ids = isset($snapshot[$section_key]) && is_array($snapshot[$section_key]) ? $snapshot[$section_key] : [];
    return array_values(array_filter(array_map('absint', $ids)));
}

function hw_home_get_featured_story_id() {
    $snapshot = hw_home_get_snapshot();
    return isset($snapshot['featured_id']) ? absint($snapshot['featured_id']) : 0;
}

function hw_home_get_featured_config() {
    $raw = get_option(HW_HOME_FEATURED_CONFIG_OPTION, []);
    $cfg = is_array($raw) ? $raw : [];
    $mode = sanitize_key((string) ($cfg['mode'] ?? 'manual_single'));
    if (!in_array($mode, ['manual_single', 'manual_rotation'], true)) $mode = 'manual_single';
    $story_ids = isset($cfg['story_ids']) && is_array($cfg['story_ids']) ? array_values(array_filter(array_map('absint', $cfg['story_ids']))) : [];
    $current_index = max(0, (int) ($cfg['current_index'] ?? 0));
    return [
        'mode' => $mode,
        'story_ids' => $story_ids,
        'current_index' => $current_index,
    ];
}

function hw_home_save_featured_config($config) {
    $cfg = [
        'mode' => sanitize_key((string) ($config['mode'] ?? 'manual_single')),
        'story_ids' => array_values(array_filter(array_map('absint', (array) ($config['story_ids'] ?? [])))),
        'current_index' => max(0, (int) ($config['current_index'] ?? 0)),
        'updated_at' => current_time('mysql'),
    ];
    update_option(HW_HOME_FEATURED_CONFIG_OPTION, $cfg, false);
}

function hw_home_compute_popularity_score($story_meta, $norm, $bench_pack = null) {
    if (function_exists('hw_ranking_popularity_from_benchmarks')
        && is_array($bench_pack)
        && !empty($bench_pack['sorted'])
        && !empty($bench_pack['profiles'])) {
        return hw_ranking_popularity_from_benchmarks($story_meta, $bench_pack);
    }
    if (function_exists('hw_ranking_popularity_fallback_norm')) {
        return hw_ranking_popularity_fallback_norm($story_meta, is_array($norm) ? $norm : []);
    }
    $u = max(0, (int) ($story_meta['hw_story_unique_reader_count'] ?? 0));
    $f = max(0, (int) ($story_meta['follow_count'] ?? 0));
    $rw = max(0, min(5, (float) ($story_meta['rating_weighted'] ?? 0)));
    $rc = max(0, (int) ($story_meta['rating_count'] ?? 0));
    $u_p90 = max(1.0, (float) ($norm['unique_p90'] ?? 1.0));
    $f_p90 = max(1.0, (float) ($norm['follow_p90'] ?? 1.0));
    $c_target = max(1.0, (float) ($norm['rating_conf_target'] ?? 20.0));
    $u_norm = min(1, log(1 + $u) / log(1 + $u_p90));
    $f_norm = min(1, log(1 + $f) / log(1 + $f_p90));
    $r_norm = $rw / 5.0;
    $c_conf = min(1, $rc / $c_target);
    $rating_component = $r_norm * $c_conf;
    return hw_score_to_stored(100 * ((0.45 * $u_norm) + (0.30 * $f_norm) + (0.25 * $rating_component)));
}

function hw_home_select_featured_id($eligible_story_ids) {
    $eligible = array_fill_keys(array_values(array_filter(array_map('absint', (array) $eligible_story_ids))), true);
    $cfg = hw_home_get_featured_config();
    $valid_ids = [];
    foreach ($cfg['story_ids'] as $sid) {
        if (!isset($eligible[$sid])) continue;
        if (get_post_status($sid) !== 'publish' || get_post_type($sid) !== 'story') continue;
        $valid_ids[] = (int) $sid;
    }
    if (empty($valid_ids)) return 0;

    if ($cfg['mode'] === 'manual_rotation') {
        $index = $cfg['current_index'] % count($valid_ids);
        $featured = (int) $valid_ids[$index];
        $cfg['current_index'] = ($index + 1) % count($valid_ids);
        $cfg['story_ids'] = $valid_ids;
        hw_home_save_featured_config($cfg);
        return $featured;
    }
    return (int) $valid_ids[0];
}

/**
 * @param bool $force Unused for exclusion; a forced rebuild still waits its
 *                    turn. Kept for signature compatibility.
 */
function hw_home_build_snapshot_v1($force = false) {
    // `$force` deliberately no longer bypasses the lock. It used to, and the
    // forced build's `finally` then deleted the lock the concurrent build was
    // still holding -- so an admin clicking Rebuild during cron did not just
    // race that build, it opened the door for a third. Exclusion is now
    // unconditional; an admin who arrives mid-rebuild is told so.
    $lock = hw_build_lock_acquire('home_snapshot');
    if ($lock === '') {
        hw_home_log('build skipped: lock held', ['forced' => (bool) $force ? 1 : 0]);
        return ['status' => 'locked'];
    }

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
        if (function_exists('hw_story_trust_filter_ids')) {
            $story_ids = hw_story_trust_filter_ids($story_ids);
        }
        $rows = [];
        $all_unique = [];
        $all_follow = [];
        foreach ($story_ids as $sid) {
            $unique = max(0, (int) get_post_meta($sid, 'hw_story_unique_reader_count', true));
            $follow = max(0, (int) get_post_meta($sid, 'follow_count', true));
            $rating_weighted = max(0, (float) get_post_meta($sid, 'rating_weighted', true));
            $rating_count = max(0, (int) get_post_meta($sid, 'rating_count', true));
            $momentum = max(0, (float) get_post_meta($sid, 'hw_momentum_score', true));
            $recent_unique = max(0, (int) get_post_meta($sid, 'hw_recent_unique_reader_count_7d', true));
            $recent_open = max(0, (int) get_post_meta($sid, 'hw_recent_open_count_7d', true));
            $last_updated = (string) get_post_meta($sid, 'last_updated', true);
            $last_updated_ts = $last_updated ? strtotime($last_updated) : 0;
            $modified_ts = (int) get_post_modified_time('U', true, $sid);
            $recent_ts = max($last_updated_ts ?: 0, $modified_ts);

            if ($unique > 0) $all_unique[] = $unique;
            if ($follow > 0) $all_follow[] = $follow;

            $rows[$sid] = [
                'story_id' => $sid,
                'hw_story_unique_reader_count' => $unique,
                'follow_count' => $follow,
                'rating_weighted' => $rating_weighted,
                'rating_count' => $rating_count,
                'hw_momentum_score' => $momentum,
                'hw_recent_unique_reader_count_7d' => $recent_unique,
                'hw_recent_open_count_7d' => $recent_open,
                'recent_ts' => $recent_ts,
                '_is_classic' => hw_story_is_classic($sid),
            ];
        }

        $bench = null;
        foreach ($story_ids as $sid) {
            if (!isset($rows[$sid])) {
                continue;
            }
            if (function_exists('hw_ranking_extend_story_row_benchmark_fields')) {
                $rows[$sid] = hw_ranking_extend_story_row_benchmark_fields($sid, $rows[$sid]);
            }
        }

        if (function_exists('hw_ranking_build_benchmark_pack')) {
            $bench = hw_ranking_build_benchmark_pack($rows);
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

        $pop_vals = [];
        foreach ($rows as $sid => $meta) {
            $popularity = hw_home_compute_popularity_score($meta, $norm, $bench);
            if ($popularity <= 0 && !empty($meta['_is_classic'])) {
                $popularity = (float) HW_CLASSIC_BASELINE_POPULARITY;
            }
            $stored_pop = hw_score_to_stored($popularity);
            update_post_meta($sid, 'hw_popularity_score', $stored_pop);
            $rows[$sid]['hw_popularity_score'] = $stored_pop;
            $pop_vals[] = (float) $stored_pop;
        }

        if (is_array($bench) && function_exists('hw_ranking_refresh_benchmark_pack_metric')) {
            $bench = hw_ranking_refresh_benchmark_pack_metric($bench, 'popularity_stored', $pop_vals);
        }
        if (is_array($bench)) {
            if (function_exists('hw_ranking_persist_site_benchmarks_option')) {
                hw_ranking_persist_site_benchmarks_option($bench['profiles'], 'home_snapshot');
            }
            if (function_exists('hw_ranking_sync_discovery_transient_from_profiles')) {
                hw_ranking_sync_discovery_transient_from_profiles($bench['profiles']);
            }
            if (function_exists('hw_ranking_persist_story_percentile_meta')) {
                hw_ranking_persist_story_percentile_meta($rows, $bench['sorted']);
            }
        }

        $sorted_for_rank = (is_array($bench) && !empty($bench['sorted'])) ? $bench['sorted'] : [];

        $trending_candidates = [];
        $popular_candidates = [];
        $hidden_gem_candidates = [];
        $recent_candidates = [];
        $story_diagnostics = [];
        foreach ($rows as $sid => $meta) {
            $popularity = (float) ($rows[$sid]['hw_popularity_score'] ?? 0);
            $hidden_gem = max(0, (float) get_post_meta($sid, 'hw_hidden_gem_score', true));
            $rows[$sid]['hw_hidden_gem_score'] = $hidden_gem;

            $trending_ok = ((int) $meta['hw_recent_unique_reader_count_7d'] >= 5) || ((int) $meta['hw_recent_open_count_7d'] >= 10);
            $trending_reasons = [];
            if ((int) $meta['hw_recent_unique_reader_count_7d'] < 5 && (int) $meta['hw_recent_open_count_7d'] < 10) {
                $trending_reasons[] = 'recent activity gate not met (requires recent_unique>=5 or recent_open>=10)';
            }
            if ((float) $meta['hw_momentum_score'] <= 0) {
                $trending_reasons[] = 'momentum score <= 0';
            }
            if (($trending_ok || !empty($meta['_is_classic'])) && (float) $meta['hw_momentum_score'] > 0) {
                $trend_score = !empty($sorted_for_rank)
                    && function_exists('hw_ranking_composite_for_metric_slug')
                    ? hw_ranking_composite_for_metric_slug('momentum', $rows[$sid], $sorted_for_rank)
                    : (float) $meta['hw_momentum_score'];
                $trending_candidates[] = ['id' => $sid, 'score' => $trend_score];
            }

            $popular_ok = ((int) $meta['hw_story_unique_reader_count'] >= 25) && ((int) $meta['rating_count'] >= 5);
            $popular_reasons = [];
            if ((int) $meta['hw_story_unique_reader_count'] < 25) {
                $popular_reasons[] = 'unique readers gate not met (requires >=25)';
            }
            if ((int) $meta['rating_count'] < 5) {
                $popular_reasons[] = 'rating count gate not met (requires >=5)';
            }
            if ((float) $popularity <= 0) {
                $popular_reasons[] = 'popularity score <= 0';
            }
            if (($popular_ok || !empty($meta['_is_classic'])) && $popularity > 0) {
                $pop_sort = !empty($sorted_for_rank)
                    && function_exists('hw_ranking_composite_for_metric_slug')
                    ? hw_ranking_composite_for_metric_slug('popularity_stored', $rows[$sid], $sorted_for_rank)
                    : (float) $popularity;
                $popular_candidates[] = ['id' => $sid, 'score' => $pop_sort];
            }
            if ($hidden_gem > 0) {
                $hg_sort = !empty($sorted_for_rank)
                    && function_exists('hw_ranking_composite_for_metric_slug')
                    ? hw_ranking_composite_for_metric_slug('hidden_gem', $rows[$sid], $sorted_for_rank)
                    : $hidden_gem;
                $hidden_gem_candidates[] = ['id' => $sid, 'score' => $hg_sort];
            }

            $recent_candidates[] = ['id' => $sid, 'ts' => (int) $meta['recent_ts']];
            $pct_ranks = (!empty($sorted_for_rank) && function_exists('hw_ranking_row_percentile_ranks'))
                ? hw_ranking_row_percentile_ranks($rows[$sid], $sorted_for_rank)
                : [];
            $story_diagnostics[] = [
                'story_id' => (int) $sid,
                'title' => (string) get_the_title($sid),
                'hw_momentum_score' => (float) ($meta['hw_momentum_score'] ?? 0),
                'hw_popularity_score' => (float) $popularity,
                'hw_recent_unique_reader_count_7d' => (int) ($meta['hw_recent_unique_reader_count_7d'] ?? 0),
                'hw_recent_open_count_7d' => (int) ($meta['hw_recent_open_count_7d'] ?? 0),
                'hw_story_unique_reader_count' => (int) ($meta['hw_story_unique_reader_count'] ?? 0),
                'follow_count' => (int) ($meta['follow_count'] ?? 0),
                'rating_count' => (int) ($meta['rating_count'] ?? 0),
                'rating_weighted' => (float) ($meta['rating_weighted'] ?? 0),
                'trending_gate_pass' => (bool) ($trending_ok && (float) $meta['hw_momentum_score'] > 0),
                'popular_gate_pass' => (bool) ($popular_ok && (float) $popularity > 0),
                'trending_reject_reason' => $trending_reasons,
                'popular_reject_reason' => $popular_reasons,
                'recent_ts' => (int) ($meta['recent_ts'] ?? 0),
                'percentile_ranks' => $pct_ranks,
            ];
        }

        usort($trending_candidates, function($a, $b) { return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']); });
        usort($popular_candidates, function($a, $b) { return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']); });
        usort($hidden_gem_candidates, function($a, $b) { return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']); });
        usort($recent_candidates, function($a, $b) { return ($b['ts'] <=> $a['ts']) ?: ($b['id'] <=> $a['id']); });

        $trending_ids = array_values(array_map('absint', wp_list_pluck($trending_candidates, 'id')));
        $popular_ids = array_values(array_map('absint', wp_list_pluck($popular_candidates, 'id')));
        $hidden_gem_ids = array_values(array_map('absint', wp_list_pluck($hidden_gem_candidates, 'id')));
        $recent_ids = array_values(array_map('absint', wp_list_pluck($recent_candidates, 'id')));

        $env = function_exists('wp_get_environment_type') ? (string) wp_get_environment_type() : 'production';
        $sparse_catalog = hw_home_catalog_is_sparse(8);
        $low_data_mode = (defined('HW_HOME_LOW_DATA_MODE') && HW_HOME_LOW_DATA_MODE)
            || (defined('HW_HOME_SNAPSHOT_LOW_DATA_MODE') && HW_HOME_SNAPSHOT_LOW_DATA_MODE)
            || (defined('HW_HOME_POPULAR_LOW_DATA_MODE') && HW_HOME_POPULAR_LOW_DATA_MODE)
            || $sparse_catalog
            || (in_array($env, ['local', 'development'], true) && defined('WP_DEBUG') && WP_DEBUG);
        $trending_fallback_applied = false;
        $popular_fallback_applied = false;
        $trending_low_data = 0;
        if (empty($trending_ids) && $low_data_mode) {
            $tf = [];
            foreach ($rows as $sid => $meta) {
                $tf[] = [
                    'id' => (int) $sid,
                    'recent_unique' => (int) ($meta['hw_recent_unique_reader_count_7d'] ?? 0),
                    'recent_open' => (int) ($meta['hw_recent_open_count_7d'] ?? 0),
                    'momentum' => (float) ($meta['hw_momentum_score'] ?? 0),
                    'ts' => (int) ($meta['recent_ts'] ?? 0),
                ];
            }
            usort($tf, function ($a, $b) {
                return ($b['recent_unique'] <=> $a['recent_unique'])
                    ?: ($b['recent_open'] <=> $a['recent_open'])
                    ?: ($b['momentum'] <=> $a['momentum'])
                    ?: ($b['ts'] <=> $a['ts'])
                    ?: ($b['id'] <=> $a['id']);
            });
            $trending_ids = array_values(array_map('absint', wp_list_pluck(array_slice($tf, 0, 6), 'id')));
            if (!empty($trending_ids)) {
                $trending_low_data = 1;
                $trending_fallback_applied = true;
                hw_home_log('trending low-data fallback applied', ['count' => count($trending_ids)]);
            }
        }
        if (empty($trending_ids) && $low_data_mode && !empty($recent_ids)) {
            $trending_ids = array_values(array_slice(array_map('absint', $recent_ids), 0, 6));
            if (!empty($trending_ids)) {
                $trending_low_data = 1;
                hw_home_log('trending low-data recent_ts fallback applied', ['count' => count($trending_ids)]);
            }
        }
        if (empty($trending_ids) && $low_data_mode && !empty($story_ids)) {
            $trending_ids = array_values(array_slice(array_map('absint', $story_ids), 0, 6));
            if (!empty($trending_ids)) {
                $trending_low_data = 1;
                $trending_fallback_applied = true;
                hw_home_log('trending low-data final story fallback applied', ['count' => count($trending_ids)]);
            }
        }
        $popular_low_data = 0;
        if (empty($popular_ids) && $low_data_mode) {
            $fallback = [];
            foreach ($rows as $sid => $meta) {
                $fallback[] = [
                    'id' => (int) $sid,
                    'score' => (float) ($meta['hw_popularity_score'] ?? 0),
                    'u' => (int) ($meta['hw_story_unique_reader_count'] ?? 0),
                    'f' => (int) ($meta['follow_count'] ?? 0),
                    'rc' => (int) ($meta['rating_count'] ?? 0),
                ];
            }
            usort($fallback, function ($a, $b) {
                return ($b['score'] <=> $a['score'])
                    ?: ($b['u'] <=> $a['u'])
                    ?: ($b['f'] <=> $a['f'])
                    ?: ($b['rc'] <=> $a['rc'])
                    ?: ($b['id'] <=> $a['id']);
            });
            $popular_ids = array_values(array_map('absint', wp_list_pluck(array_slice($fallback, 0, 6), 'id')));
            if (!empty($popular_ids)) {
                $popular_low_data = 1;
                $popular_fallback_applied = true;
                hw_home_log('popular low-data fallback applied', ['count' => count($popular_ids)]);
            }
        }
        if (empty($popular_ids) && $low_data_mode) {
            $fallback2 = [];
            foreach ($rows as $sid => $meta) {
                $fallback2[] = [
                    'id' => (int) $sid,
                    'u' => (int) ($meta['hw_story_unique_reader_count'] ?? 0),
                    'f' => (int) ($meta['follow_count'] ?? 0),
                    'rc' => (int) ($meta['rating_count'] ?? 0),
                    'ts' => (int) ($meta['recent_ts'] ?? 0),
                ];
            }
            usort($fallback2, function ($a, $b) {
                return ($b['u'] <=> $a['u'])
                    ?: ($b['f'] <=> $a['f'])
                    ?: ($b['rc'] <=> $a['rc'])
                    ?: ($b['ts'] <=> $a['ts'])
                    ?: ($b['id'] <=> $a['id']);
            });
            $popular_ids = array_values(array_map('absint', wp_list_pluck(array_slice($fallback2, 0, 6), 'id')));
            if (!empty($popular_ids)) {
                $popular_low_data = 1;
                hw_home_log('popular low-data zero-score fallback applied', ['count' => count($popular_ids)]);
            }
        }
        if (empty($popular_ids) && $low_data_mode && !empty($story_ids)) {
            $popular_ids = array_values(array_slice(array_map('absint', $story_ids), 0, 6));
            if (!empty($popular_ids)) {
                $popular_low_data = 1;
                $popular_fallback_applied = true;
                hw_home_log('popular low-data final story fallback applied', ['count' => count($popular_ids)]);
            }
        }

        $hidden_gem_low_data = 0;
        if (empty($hidden_gem_ids) && $low_data_mode) {
            $hg = [];
            foreach ($rows as $sid => $meta) {
                $score = (float) ($meta['hw_hidden_gem_score'] ?? 0);
                if ($score <= 0) continue;
                $hg[] = ['id' => (int) $sid, 'score' => $score];
            }
            usort($hg, function ($a, $b) {
                return ($b['score'] <=> $a['score']) ?: ($b['id'] <=> $a['id']);
            });
            $hidden_gem_ids = array_values(array_map('absint', wp_list_pluck(array_slice($hg, 0, 8), 'id')));
            if (!empty($hidden_gem_ids)) $hidden_gem_low_data = 1;
        }
        if (empty($hidden_gem_ids) && $low_data_mode) {
            $hidden_gem_ids = array_values(array_slice(array_map('absint', $recent_ids), 0, 8));
            if (!empty($hidden_gem_ids)) $hidden_gem_low_data = 1;
        }

        $featured_id = hw_home_select_featured_id($story_ids);
        if ($featured_id <= 0 && !empty($trending_ids)) $featured_id = (int) $trending_ids[0];
        if ($featured_id <= 0 && !empty($popular_ids)) $featured_id = (int) $popular_ids[0];
        if ($featured_id <= 0 && !empty($recent_ids)) $featured_id = (int) $recent_ids[0];
        $random_pool = array_values(array_unique(array_filter(array_map('absint', array_merge(
            $hidden_gem_ids,
            $trending_ids,
            $popular_ids,
            $recent_ids,
            $story_ids
        )))));
        $random_story_id = !empty($random_pool) ? (int) $random_pool[wp_rand(0, count($random_pool) - 1)] : 0;

        $snapshot = [
            'version' => HW_HOME_SNAPSHOT_VERSION,
            'limits' => [
                'tier1' => 12,
                'tier2' => 6,
                'genre' => 10,
            ],
            'norms' => (is_array($bench) && !empty($bench['profiles'])) ? $bench['profiles'] : [],
            'featured_id' => (int) $featured_id,
            'random_story_id' => (int) $random_story_id,
            'trending_ids' => $trending_ids,
            'popular_ids' => $popular_ids,
            'hidden_gem_ids' => $hidden_gem_ids,
            'recent_ids' => $recent_ids,
            'trending_low_data' => (int) $trending_low_data,
            'popular_low_data' => (int) $popular_low_data,
            'hidden_gem_low_data' => (int) $hidden_gem_low_data,
            'generated_at' => current_time('mysql'),
        ];

        set_transient('hw_home_last_snapshot_diagnostics', [
            'generated_at' => current_time('mysql'),
            'environment' => $env,
            'wp_debug' => (defined('WP_DEBUG') && WP_DEBUG) ? 1 : 0,
            'low_data_mode' => $low_data_mode ? 1 : 0,
            'hw_home_low_data_mode' => (defined('HW_HOME_LOW_DATA_MODE') && HW_HOME_LOW_DATA_MODE) ? 1 : 0,
            'hw_home_snapshot_low_data_mode' => (defined('HW_HOME_SNAPSHOT_LOW_DATA_MODE') && HW_HOME_SNAPSHOT_LOW_DATA_MODE) ? 1 : 0,
            'hw_home_popular_low_data_mode' => (defined('HW_HOME_POPULAR_LOW_DATA_MODE') && HW_HOME_POPULAR_LOW_DATA_MODE) ? 1 : 0,
            'trending_fallback_applied' => $trending_fallback_applied ? 1 : 0,
            'popular_fallback_applied' => $popular_fallback_applied ? 1 : 0,
            'trending_ids' => $trending_ids,
            'popular_ids' => $popular_ids,
            'hidden_gem_ids' => $hidden_gem_ids,
            'recent_ids' => $recent_ids,
            'norms' => (is_array($bench) && !empty($bench['profiles'])) ? $bench['profiles'] : [],
            'benchmark_story_count' => (is_array($bench) && isset($bench['story_count'])) ? (int) $bench['story_count'] : 0,
            'stories' => $story_diagnostics,
        ], 10 * MINUTE_IN_SECONDS);

        update_option(HW_HOME_SNAPSHOT_OPTION, $snapshot, false);
        hw_home_log('build complete', [
            'stories' => count($story_ids),
            'featured_id' => (int) $featured_id,
            'random_story_id' => (int) $random_story_id,
            'trending' => count($trending_ids),
            'popular' => count($popular_ids),
            'hidden_gems' => count($hidden_gem_ids),
            'recent' => count($recent_ids),
        ]);
        /**
         * Fires after a successful homepage snapshot write.
         *
         * @param array<string,mixed> $snapshot
         */
        do_action('hw_home_snapshot_built', $snapshot);
        return $snapshot;
    } finally {
        hw_build_lock_release('home_snapshot', $lock);
    }
}
function hw_home_add_cron_intervals($schedules) {
    if (!isset($schedules['fifteen_minutes'])) {
        $schedules['fifteen_minutes'] = [
            'interval' => 15 * MINUTE_IN_SECONDS,
            'display' => 'Every 15 Minutes',
        ];
    }
    return $schedules;
}
add_filter('cron_schedules', 'hw_home_add_cron_intervals', 1);

function hw_home_schedule_snapshot_rebuild() {
    if (!wp_next_scheduled(HW_HOME_SNAPSHOT_CRON_HOOK)) {
        wp_schedule_event(time() + 60, 'fifteen_minutes', HW_HOME_SNAPSHOT_CRON_HOOK);
    }
}
add_action('init', 'hw_home_schedule_snapshot_rebuild', 20);

function hw_collections_schedule_snapshot_rebuild() {
    if (!wp_next_scheduled(HW_COLLECTIONS_SNAPSHOT_CRON_HOOK)) {
        wp_schedule_event(time() + 120, 'fifteen_minutes', HW_COLLECTIONS_SNAPSHOT_CRON_HOOK);
    }
}
add_action('init', 'hw_collections_schedule_snapshot_rebuild', 20);

function hw_home_cron_rebuild_snapshot() {
    hw_home_build_snapshot_v1(false);
}
add_action(HW_HOME_SNAPSHOT_CRON_HOOK, 'hw_home_cron_rebuild_snapshot');

function hw_home_admin_rebuild_snapshot() {
    if (!current_user_can('manage_options')) wp_die('Forbidden');
    check_admin_referer('hw_home_rebuild_snapshot');
    $snapshot = hw_home_build_snapshot_v1(true);
    set_transient('hw_home_last_rebuild_result', $snapshot, 10 * MINUTE_IN_SECONDS);
    $redirect = wp_get_referer();
    if (!$redirect) $redirect = admin_url();
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_hw_home_rebuild_snapshot', 'hw_home_admin_rebuild_snapshot');
