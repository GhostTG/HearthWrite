<?php
/**
 * Site-relative ranking benchmarks (offline: homepage / collections snapshot rebuilds only).
 *
 * Percentile meta plan (author analytics; no dashboard UI in this file):
 * When HW_RANKING_PERSIST_PERCENTILES is true or filter hw_ranking_persist_story_percentile_meta returns true,
 * snapshot jobs may write 0–100 percentile ranks per story, e.g.:
 *   hw_percentile_readers, hw_percentile_follows, hw_percentile_recent_unique_7d,
 *   hw_percentile_completion_rate, hw_percentile_retention, hw_percentile_fan_loyalty,
 *   hw_percentile_fan_strength, hw_percentile_community_engagement, hw_percentile_rating_quality,
 *   hw_percentile_update_consistency, hw_percentile_momentum, hw_percentile_hidden_gem,
 *   hw_percentile_bingeability, hw_percentile_fandom, hw_percentile_popularity
 *
 * @package HearthWrite
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_score_to_stored')) {
    $hw_helpers_path = function_exists('kchw_hw_resolve_php_path')
        ? kchw_hw_resolve_php_path('HearthWriteHelpers.php')
        : dirname(__DIR__) . '/core/HearthWriteHelpers.php';
    if (is_readable($hw_helpers_path)) {
        require_once $hw_helpers_path;
    }
}

if (!defined('HW_RANKING_SITE_BENCHMARKS_OPTION')) {
    define('HW_RANKING_SITE_BENCHMARKS_OPTION', 'hw_ranking_site_benchmarks_v1');
}

if (!function_exists('hw_ranking_distribution_profile')) {
    /**
     * Empirical distribution summary (p50 / median, p60, p75, p90, p95, p99, max).
     * Uses hw_tracking_percentile when available for consistency with discovery code.
     *
     * @param array $values
     * @return array{p50:float,p60:float,p75:float,p90:float,p95:float,p99:float,max:float,min:float,count:int}
     */
    function hw_ranking_distribution_profile($values) {
        $vals = array_values(array_filter(array_map('floatval', (array) $values), static function ($v) {
            return is_finite($v);
        }));
        $count = count($vals);
        if ($count === 0) {
            return [
                'p50' => 0.0, 'p60' => 0.0, 'p75' => 0.0, 'p90' => 0.0, 'p95' => 0.0, 'p99' => 0.0,
                'max' => 0.0, 'min' => 0.0, 'count' => 0,
            ];
        }
        sort($vals, SORT_NUMERIC);
        $pct = static function ($p) use ($vals, $count) {
            if (function_exists('hw_tracking_percentile')) {
                return (float) hw_tracking_percentile($vals, $p);
            }
            if ($count === 1) {
                return (float) $vals[0];
            }
            $p = max(0.0, min(1.0, (float) $p));
            $rank = $p * ($count - 1);
            $low = (int) floor($rank);
            $high = (int) ceil($rank);
            if ($low === $high) {
                return (float) $vals[$low];
            }
            $weight = $rank - $low;
            return (float) $vals[$low] + (((float) $vals[$high] - (float) $vals[$low]) * $weight);
        };
        return [
            'p50' => $pct(0.50),
            'p60' => $pct(0.60),
            'p75' => $pct(0.75),
            'p90' => $pct(0.90),
            'p95' => $pct(0.95),
            'p99' => $pct(0.99),
            'max' => (float) $vals[$count - 1],
            'min' => (float) $vals[0],
            'count' => $count,
        ];
    }
}

if (!function_exists('hw_ranking_sorted_copy')) {
    function hw_ranking_sorted_copy(array $values) {
        $vals = array_values(array_filter(array_map('floatval', $values), static function ($v) {
            return is_finite($v);
        }));
        sort($vals, SORT_NUMERIC);
        return $vals;
    }
}

if (!function_exists('hw_ranking_percentile_rank_0_100')) {
    /**
     * Mid-rank percentile (0–100) of $value within a finite ascending sample.
     */
    function hw_ranking_percentile_rank_0_100($value, array $sorted_asc) {
        $v = (float) $value;
        if (!is_finite($v)) {
            $v = 0.0;
        }
        $n = count($sorted_asc);
        if ($n === 0) {
            return 0.0;
        }
        if ($n === 1) {
            return $v >= (float) $sorted_asc[0] ? 100.0 : 0.0;
        }
        $less = 0;
        $le = 0;
        foreach ($sorted_asc as $x) {
            $xf = (float) $x;
            if ($xf < $v) {
                $less++;
            }
            if ($xf <= $v) {
                $le++;
            }
        }
        return 100.0 * (($less + $le) / 2.0) / (float) $n;
    }
}

if (!function_exists('hw_ranking_compress_percentile_blend')) {
    /**
     * Map a 0–100 percentile blend into a stored-scale 0–100 score with mild top compression (reduces saturation).
     */
    function hw_ranking_compress_percentile_blend($blend_0_100) {
        $b = max(0.0, min(100.0, (float) $blend_0_100));
        $sqrt = sqrt($b / 100.0);
        $out = 99.0 * $sqrt;
        $out = (float) apply_filters('hw_ranking_compress_percentile_blend', $out, $b);
        return hw_score_to_stored($out);
    }
}

if (!function_exists('hw_ranking_list_composite_score')) {
    /**
     * Ranking separation: blend stored 0–100 meta score with site-relative percentile rank of that score.
     */
    function hw_ranking_list_composite_score($stored_0_100, array $sorted_metric_asc) {
        $s = max(0.0, min(100.0, (float) $stored_0_100));
        $p = hw_ranking_percentile_rank_0_100($s, $sorted_metric_asc);
        $w = (float) apply_filters('hw_ranking_list_composite_stored_weight', 0.52, $sorted_metric_asc);
        $w = max(0.0, min(1.0, $w));
        // Linear percentile avoids double sqrt() compression in the top quartile.
        return $w * $s + (1.0 - $w) * max(0.0, min(100.0, $p));
    }
}

if (!function_exists('hw_ranking_benchmark_metric_slugs')) {
    function hw_ranking_benchmark_metric_slugs() {
        return [
            'readers',
            'follows',
            'recent_unique_7d',
            'recent_open_7d',
            'rating_count',
            'rating_weighted',
            'rating_quality',
            'momentum',
            'popularity_stored',
            'hidden_gem',
            'bingeability',
            'fandom',
            'consistency',
            'critical',
            'rising',
            'new_noteworthy',
            'completion_rate',
            'retention_3',
            'fan_loyalty',
            'fan_strength',
            'community',
            'follow_conversion',
            'recommend_percent',
            'return_7d',
            'bounce_rate',
        ];
    }
}

if (!function_exists('hw_ranking_collect_metric_arrays_from_rows')) {
    /**
     * @param array<int,array<string,mixed>> $rows story_id => row
     * @return array<string,float[]>
     */
    function hw_ranking_collect_metric_arrays_from_rows(array $rows) {
        $out = [];
        foreach (hw_ranking_benchmark_metric_slugs() as $slug) {
            $out[$slug] = [];
        }
        foreach ($rows as $sid => $row) {
            if (!is_array($row)) {
                continue;
            }
            $sid = (int) $sid;
            if ($sid <= 0) {
                continue;
            }
            $u = max(0, (int) ($row['hw_story_unique_reader_count'] ?? 0));
            $f = max(0, (int) ($row['follow_count'] ?? 0));
            $rc = max(0, (int) ($row['rating_count'] ?? 0));
            $rw = max(0.0, (float) ($row['rating_weighted'] ?? 0));
            $rq = $rw * min(1.0, $rc / 12.0);

            $push = static function (&$arr, $v) {
                if (!is_finite((float) $v)) {
                    return;
                }
                $arr[] = (float) $v;
            };

            // Consistent non-zero population for reach/activity benchmarks so
            // unread or idle catalog tails do not collapse p50/p75/p90 to 0.
            if ($u > 0) {
                $push($out['readers'], (float) $u);
            }
            $push($out['follows'], (float) $f);
            $ru7 = max(0, (int) ($row['hw_recent_unique_reader_count_7d'] ?? 0));
            if ($ru7 > 0) {
                $push($out['recent_unique_7d'], (float) $ru7);
            }
            $ro7 = max(0, (int) ($row['hw_recent_open_count_7d'] ?? 0));
            if ($ro7 > 0) {
                $push($out['recent_open_7d'], (float) $ro7);
            }
            $push($out['rating_count'], (float) $rc);
            $push($out['rating_weighted'], $rw);
            $push($out['rating_quality'], $rq);
            $push($out['momentum'], (float) ($row['hw_momentum_score'] ?? 0));
            $push($out['popularity_stored'], (float) ($row['hw_popularity_score'] ?? 0));
            $push($out['hidden_gem'], (float) ($row['hw_hidden_gem_score'] ?? 0));
            $push($out['bingeability'], (float) ($row['hw_bingeability_score'] ?? 0));
            $push($out['fandom'], (float) ($row['hw_fandom_score'] ?? 0));
            $push($out['consistency'], (float) ($row['hw_consistency_score'] ?? 0));
            $push($out['critical'], (float) ($row['hw_critical_score'] ?? 0));
            $push($out['rising'], (float) ($row['hw_rising_score'] ?? 0));
            $push($out['new_noteworthy'], (float) ($row['hw_new_noteworthy_score'] ?? 0));
            $push($out['completion_rate'], (float) ($row['hw_story_completion_rate'] ?? 0));
            $push($out['retention_3'], (float) ($row['hw_retention_chapter_3_rate'] ?? 0));
            $push($out['fan_loyalty'], (float) ($row['hw_fan_loyalty_score'] ?? 0));
            $push($out['fan_strength'], (float) ($row['hw_fan_strength_score'] ?? 0));
            $push($out['community'], (float) ($row['hw_community_activity_score'] ?? 0));
            $fc = $u > 0 ? min(1.0, $f / (float) $u) : 0.0;
            $push($out['follow_conversion'], $fc);
            $push($out['recommend_percent'], (float) ($row['recommend_percent'] ?? 0));
            $push($out['return_7d'], (float) ($row['hw_return_7d_rate'] ?? 0));
            $push($out['bounce_rate'], (float) ($row['hw_story_bounce_rate'] ?? 0));
        }
        return $out;
    }
}

if (!function_exists('hw_ranking_build_benchmark_pack')) {
    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array{profiles:array<string,array>,sorted:array<string,float[]>,story_count:int}
     */
    function hw_ranking_build_benchmark_pack(array $rows) {
        $arrays = hw_ranking_collect_metric_arrays_from_rows($rows);
        $profiles = [];
        $sorted = [];
        foreach (hw_ranking_benchmark_metric_slugs() as $slug) {
            $arr = isset($arrays[$slug]) ? $arrays[$slug] : [];
            $profiles[$slug] = hw_ranking_distribution_profile($arr);
            $sorted[$slug] = hw_ranking_sorted_copy($arr);
        }
        return [
            'profiles' => $profiles,
            'sorted' => $sorted,
            'story_count' => count($rows),
        ];
    }
}

if (!function_exists('hw_ranking_refresh_benchmark_pack_metric')) {
    /**
     * Refresh a single metric slug inside an existing benchmark pack (e.g.
     * `popularity_stored` after computing `hw_popularity_score`) without
     * recomputing all 25 metric distributions a second time.
     *
     * @param array{profiles:array<string,array>,sorted:array<string,float[]>,story_count:int} $pack
     * @param string  $slug
     * @param float[] $values
     * @return array{profiles:array<string,array>,sorted:array<string,float[]>,story_count:int}
     */
    function hw_ranking_refresh_benchmark_pack_metric(array $pack, string $slug, array $values): array {
        $slug = sanitize_key($slug);
        if ($slug === '') {
            return $pack;
        }
        $pack['profiles'][$slug] = hw_ranking_distribution_profile($values);
        $pack['sorted'][$slug] = hw_ranking_sorted_copy($values);
        return $pack;
    }
}

if (!function_exists('hw_ranking_row_percentile_ranks')) {
    /**
     * @param array<string,mixed> $row
     * @param array<string,float[]> $sorted
     * @return array<string,float>
     */
    function hw_ranking_row_percentile_ranks(array $row, array $sorted) {
        $u = max(0, (int) ($row['hw_story_unique_reader_count'] ?? 0));
        $f = max(0, (int) ($row['follow_count'] ?? 0));
        $rc = max(0, (int) ($row['rating_count'] ?? 0));
        $rw = max(0.0, (float) ($row['rating_weighted'] ?? 0));
        $rq = $rw * min(1.0, $rc / 12.0);
        $fc = $u > 0 ? min(1.0, $f / (float) $u) : 0.0;

        $ranks = [];
        $ranks['readers'] = hw_ranking_percentile_rank_0_100((float) $u, $sorted['readers'] ?? []);
        $ranks['follows'] = hw_ranking_percentile_rank_0_100((float) $f, $sorted['follows'] ?? []);
        $ranks['recent_unique_7d'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_recent_unique_reader_count_7d'] ?? 0), $sorted['recent_unique_7d'] ?? []);
        $ranks['recent_open_7d'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_recent_open_count_7d'] ?? 0), $sorted['recent_open_7d'] ?? []);
        $ranks['rating_count'] = hw_ranking_percentile_rank_0_100((float) $rc, $sorted['rating_count'] ?? []);
        $ranks['rating_weighted'] = hw_ranking_percentile_rank_0_100($rw, $sorted['rating_weighted'] ?? []);
        $ranks['rating_quality'] = hw_ranking_percentile_rank_0_100($rq, $sorted['rating_quality'] ?? []);
        $ranks['momentum'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_momentum_score'] ?? 0), $sorted['momentum'] ?? []);
        $ranks['popularity_stored'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_popularity_score'] ?? 0), $sorted['popularity_stored'] ?? []);
        $ranks['hidden_gem'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_hidden_gem_score'] ?? 0), $sorted['hidden_gem'] ?? []);
        $ranks['bingeability'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_bingeability_score'] ?? 0), $sorted['bingeability'] ?? []);
        $ranks['fandom'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_fandom_score'] ?? 0), $sorted['fandom'] ?? []);
        $ranks['consistency'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_consistency_score'] ?? 0), $sorted['consistency'] ?? []);
        $ranks['critical'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_critical_score'] ?? 0), $sorted['critical'] ?? []);
        $ranks['rising'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_rising_score'] ?? 0), $sorted['rising'] ?? []);
        $ranks['new_noteworthy'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_new_noteworthy_score'] ?? 0), $sorted['new_noteworthy'] ?? []);
        $ranks['completion_rate'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_story_completion_rate'] ?? 0), $sorted['completion_rate'] ?? []);
        $ranks['retention'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_retention_chapter_3_rate'] ?? 0), $sorted['retention_3'] ?? []);
        $ranks['fan_loyalty'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_fan_loyalty_score'] ?? 0), $sorted['fan_loyalty'] ?? []);
        $ranks['fan_strength'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_fan_strength_score'] ?? 0), $sorted['fan_strength'] ?? []);
        $ranks['community_engagement'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_community_activity_score'] ?? 0), $sorted['community'] ?? []);
        $ranks['follow_conversion'] = hw_ranking_percentile_rank_0_100($fc, $sorted['follow_conversion'] ?? []);
        $ranks['recommend_percent'] = hw_ranking_percentile_rank_0_100((float) ($row['recommend_percent'] ?? 0), $sorted['recommend_percent'] ?? []);
        $ranks['return_7d'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_return_7d_rate'] ?? 0), $sorted['return_7d'] ?? []);
        $ranks['bounce_rate'] = hw_ranking_percentile_rank_0_100((float) ($row['hw_story_bounce_rate'] ?? 0), $sorted['bounce_rate'] ?? []);

        return $ranks;
    }
}

if (!function_exists('hw_ranking_should_persist_percentile_meta')) {
    function hw_ranking_should_persist_percentile_meta() {
        if (defined('HW_RANKING_PERSIST_PERCENTILES') && HW_RANKING_PERSIST_PERCENTILES) {
            return true;
        }
        return (bool) apply_filters('hw_ranking_persist_story_percentile_meta', false);
    }
}

if (!function_exists('hw_ranking_persist_story_percentile_meta')) {
    /**
     * @param array<int,array<string,mixed>> $rows
     * @param array<string,float[]> $sorted
     */
    function hw_ranking_persist_story_percentile_meta(array $rows, array $sorted) {
        if (!hw_ranking_should_persist_percentile_meta()) {
            return;
        }
        foreach ($rows as $sid => $row) {
            $sid = (int) $sid;
            if ($sid <= 0 || !is_array($row)) {
                continue;
            }
            $r = hw_ranking_row_percentile_ranks($row, $sorted);
            $map = [
                'hw_percentile_readers' => $r['readers'] ?? 0,
                'hw_percentile_follows' => $r['follows'] ?? 0,
                'hw_percentile_recent_unique_7d' => $r['recent_unique_7d'] ?? 0,
                'hw_percentile_completion_rate' => $r['completion_rate'] ?? 0,
                'hw_percentile_retention' => $r['retention'] ?? 0,
                'hw_percentile_fan_loyalty' => $r['fan_loyalty'] ?? 0,
                'hw_percentile_fan_strength' => $r['fan_strength'] ?? 0,
                'hw_percentile_community_engagement' => $r['community_engagement'] ?? 0,
                'hw_percentile_rating_quality' => $r['rating_quality'] ?? 0,
                'hw_percentile_update_consistency' => $r['consistency'] ?? 0,
                'hw_percentile_momentum' => $r['momentum'] ?? 0,
                'hw_percentile_hidden_gem' => $r['hidden_gem'] ?? 0,
                'hw_percentile_bingeability' => $r['bingeability'] ?? 0,
                'hw_percentile_fandom' => $r['fandom'] ?? 0,
                'hw_percentile_popularity' => $r['popularity_stored'] ?? 0,
            ];
            foreach ($map as $key => $val) {
                update_post_meta($sid, $key, hw_score_to_stored((float) $val));
            }
            update_post_meta($sid, 'hw_percentile_meta_generated_at', current_time('mysql'));
        }
    }
}

if (!function_exists('hw_ranking_popularity_from_benchmarks')) {
    /**
     * Site-relative popularity: blend empirical percentile ranks + confidence from rating_count profile, compressed 0–100.
     *
     * @param array<string,mixed> $story_meta
     * @param array{sorted:array<string,float[]>,profiles:array<string,array>} $bench
     */
    function hw_ranking_popularity_from_benchmarks(array $story_meta, array $bench) {
        $sorted = isset($bench['sorted']) && is_array($bench['sorted']) ? $bench['sorted'] : [];
        $profiles = isset($bench['profiles']) && is_array($bench['profiles']) ? $bench['profiles'] : [];
        $u = max(0, (int) ($story_meta['hw_story_unique_reader_count'] ?? 0));
        $f = max(0, (int) ($story_meta['follow_count'] ?? 0));
        $rw = max(0.0, min(5.0, (float) ($story_meta['rating_weighted'] ?? 0)));
        $rc = max(0, (int) ($story_meta['rating_count'] ?? 0));

        $u_pct = hw_ranking_percentile_rank_0_100((float) $u, $sorted['readers'] ?? []);
        $f_pct = hw_ranking_percentile_rank_0_100((float) $f, $sorted['follows'] ?? []);
        $rq = $rw * min(1.0, $rc / 12.0);
        $rq_pct = hw_ranking_percentile_rank_0_100($rq, $sorted['rating_quality'] ?? []);

        $rc_prof = isset($profiles['rating_count']) && is_array($profiles['rating_count']) ? $profiles['rating_count'] : [];
        $rc_p90 = max(1.0, (float) ($rc_prof['p90'] ?? 20.0));
        $conf = min(1.0, $rc / $rc_p90);
        $r_star = ($rw / 5.0) * 100.0;
        $rating_track = $r_star * $conf;

        $blend = 0.40 * $u_pct + 0.28 * $f_pct + 0.22 * $rq_pct + 0.10 * $rating_track;
        $blend = (float) apply_filters('hw_ranking_popularity_percentile_blend', $blend, $story_meta, $bench);

        return hw_ranking_compress_percentile_blend($blend);
    }
}

if (!function_exists('hw_ranking_popularity_fallback_norm')) {
    /**
     * Legacy log/p90 normalization when benchmark pack unavailable.
     *
     * @param array<string,mixed> $story_meta
     * @param array{unique_p90?:float,follow_p90?:float,rating_conf_target?:float} $norm
     */
    function hw_ranking_popularity_fallback_norm(array $story_meta, array $norm) {
        $u = max(0, (int) ($story_meta['hw_story_unique_reader_count'] ?? 0));
        $f = max(0, (int) ($story_meta['follow_count'] ?? 0));
        $rw = max(0.0, min(5.0, (float) ($story_meta['rating_weighted'] ?? 0)));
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
}

if (!function_exists('hw_ranking_persist_site_benchmarks_option')) {
    function hw_ranking_persist_site_benchmarks_option(array $profiles, $source = '') {
        $payload = [
            'version' => 1,
            'generated_at' => current_time('mysql'),
            'source' => sanitize_key((string) $source),
            'metrics' => $profiles,
        ];
        update_option(HW_RANKING_SITE_BENCHMARKS_OPTION, $payload, false);
    }
}

if (!function_exists('hw_ranking_get_site_benchmark_profiles')) {
    function hw_ranking_get_site_benchmark_profiles() {
        $raw = get_option(HW_RANKING_SITE_BENCHMARKS_OPTION, []);
        if (!is_array($raw) || empty($raw['metrics']) || !is_array($raw['metrics'])) {
            return [];
        }
        return $raw['metrics'];
    }
}

if (!function_exists('hw_ranking_site_metric_percentile_value')) {
    /**
     * Snapshot-persisted profile lookup (no computation at read time beyond array access).
     *
     * @param string $slug e.g. readers, recent_unique_7d
     * @param string $pkey p50|p60|p75|p90|p95|p99|max|min
     */
    function hw_ranking_site_metric_percentile_value($slug, $pkey = 'p75') {
        $profiles = hw_ranking_get_site_benchmark_profiles();
        if (empty($profiles[$slug]) || !is_array($profiles[$slug])) {
            return 0.0;
        }
        $prof = $profiles[$slug];
        $k = sanitize_key((string) $pkey);
        if (!isset($prof[$k])) {
            return 0.0;
        }
        return (float) $prof[$k];
    }
}

if (!function_exists('hw_ranking_composite_for_metric_slug')) {
    /**
     * @param string $slug key in hw_ranking_benchmark_metric_slugs / sorted arrays
     */
    function hw_ranking_composite_for_metric_slug($slug, array $row, array $sorted) {
        $slug = sanitize_key((string) $slug);
        $field = [
            'critical' => 'hw_critical_score',
            'rising' => 'hw_rising_score',
            'hidden_gem' => 'hw_hidden_gem_score',
            'popularity_stored' => 'hw_popularity_score',
            'bingeability' => 'hw_bingeability_score',
            'fandom' => 'hw_fandom_score',
            'consistency' => 'hw_consistency_score',
            'new_noteworthy' => 'hw_new_noteworthy_score',
            'momentum' => 'hw_momentum_score',
        ][$slug] ?? '';
        if ($field === '') {
            return 0.0;
        }
        $v = (float) ($row[$field] ?? 0);
        return hw_ranking_list_composite_score($v, isset($sorted[$slug]) ? $sorted[$slug] : []);
    }
}

if (!function_exists('hw_ranking_sync_discovery_transient_from_profiles')) {
    /**
     * Keeps hw_discovery_benchmarks aligned for hero/shortcode thresholds (read-only at render; no percentile math there beyond compares).
     *
     * @param array<string,array> $profiles
     */
    function hw_ranking_sync_discovery_transient_from_profiles(array $profiles) {
        $g = static function ($slug, $k) use ($profiles) {
            return isset($profiles[$slug][$k]) ? (float) $profiles[$slug][$k] : 0.0;
        };
        $bench = [
            'unique_readers_p50' => $g('readers', 'p50'),
            'unique_readers_p60' => $g('readers', 'p60'),
            'unique_readers_p75' => $g('readers', 'p75'),
            'unique_readers_p90' => $g('readers', 'p90'),
            'unique_readers_p95' => $g('readers', 'p95'),
            'unique_readers_p99' => $g('readers', 'p99'),
            'unique_readers_max' => $g('readers', 'max'),
            'recent_readers_p50' => $g('recent_unique_7d', 'p50'),
            'recent_readers_p60' => $g('recent_unique_7d', 'p60'),
            'recent_readers_p75' => $g('recent_unique_7d', 'p75'),
            'recent_readers_p90' => $g('recent_unique_7d', 'p90'),
            'recent_readers_p95' => $g('recent_unique_7d', 'p95'),
            'recent_readers_p99' => $g('recent_unique_7d', 'p99'),
            'recent_readers_max' => $g('recent_unique_7d', 'max'),
            'follow_conversion_p50' => $g('follow_conversion', 'p50'),
            'follow_conversion_p75' => $g('follow_conversion', 'p75'),
            'follow_conversion_p90' => $g('follow_conversion', 'p90'),
            'recommend_percent_p50' => $g('recommend_percent', 'p50'),
            'recommend_percent_p75' => $g('recommend_percent', 'p75'),
            'recommend_percent_p90' => $g('recommend_percent', 'p90'),
            'bounce_rate_p50' => $g('bounce_rate', 'p50'),
            'bounce_rate_p75' => $g('bounce_rate', 'p75'),
            'generated_at' => current_time('mysql'),
        ];
        $bench = (array) apply_filters('hw_ranking_discovery_transient_bench', $bench, $profiles);
        set_transient('hw_discovery_benchmarks', $bench, 7 * DAY_IN_SECONDS);
    }
}

if (!function_exists('hw_ranking_extend_story_row_benchmark_fields')) {
    /**
     * @param array<string,mixed> $base
     * @return array<string,mixed>
     */
    function hw_ranking_extend_story_row_benchmark_fields($story_id, array $base) {
        $sid = (int) $story_id;
        if ($sid <= 0) {
            return $base;
        }
        $base['hw_story_completion_rate'] = (float) get_post_meta($sid, 'hw_story_completion_rate', true);
        $base['hw_retention_chapter_3_rate'] = (float) get_post_meta($sid, 'hw_retention_chapter_3_rate', true);
        $base['hw_fan_loyalty_score'] = (float) get_post_meta($sid, 'hw_fan_loyalty_score', true);
        $base['hw_fan_strength_score'] = (float) get_post_meta($sid, 'hw_fan_strength_score', true);
        $base['hw_community_activity_score'] = (float) get_post_meta($sid, 'hw_community_activity_score', true);
        $base['hw_bingeability_score'] = (float) get_post_meta($sid, 'hw_bingeability_score', true);
        $base['hw_hidden_gem_score'] = (float) get_post_meta($sid, 'hw_hidden_gem_score', true);
        $base['hw_fandom_score'] = (float) get_post_meta($sid, 'hw_fandom_score', true);
        $base['hw_consistency_score'] = (float) get_post_meta($sid, 'hw_consistency_score', true);
        $base['hw_critical_score'] = (float) get_post_meta($sid, 'hw_critical_score', true);
        $base['hw_rising_score'] = (float) get_post_meta($sid, 'hw_rising_score', true);
        $base['hw_new_noteworthy_score'] = (float) get_post_meta($sid, 'hw_new_noteworthy_score', true);
        $base['recommend_percent'] = (float) get_post_meta($sid, 'recommend_percent', true);
        $base['hw_return_7d_rate'] = (float) get_post_meta($sid, 'hw_return_7d_rate', true);
        $base['hw_story_bounce_rate'] = (float) get_post_meta($sid, 'hw_story_bounce_rate', true);
        return $base;
    }
}
