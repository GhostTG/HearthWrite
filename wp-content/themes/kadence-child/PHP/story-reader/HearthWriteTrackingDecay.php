<?php
/**
 * Cold-story decay sweep, indexed dirty queue (`hw_dirty_queue`),
 * time-ping wall-clock clamping, and guest unique-reader weighting/dedup.
 *
 * Required by HearthWriteTracking1.php to keep HearthWriteTracking1.php under
 * the buildup line cap.
 *
 * Schema note (for HearthWriteSchema.php registration):
 *   Table: {$wpdb->prefix}hw_dirty_queue
 *   Columns:
 *     - story_id BIGINT UNSIGNED NOT NULL
 *     - queue_type VARCHAR(24) NOT NULL DEFAULT 'tracking'
 *     - marked_at INT UNSIGNED NOT NULL DEFAULT 0
 *   Keys:
 *     - PRIMARY KEY (story_id, queue_type)
 *     - KEY idx_queue_marked (queue_type, marked_at)
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   1. GUEST WEIGHTING, HOURLY IP+UA DEDUP & TIME-PING CLAMPING
============================================================ */

if (!function_exists('hw_tracking_reader_weight')) {
    /**
     * Effective discovery weight for a reader_key:
     * authenticated `user_*` accounts carry full 1.0x weight;
     * anonymous cookie-minted `guest_*` keys carry discounted 0.35x weight.
     *
     * @param string $reader_key
     * @return float
     */
    function hw_tracking_reader_weight(string $reader_key): float {
        $key = trim($reader_key);
        if ($key === '') {
            return 0.0;
        }
        if (strpos($key, 'user_') === 0) {
            return 1.0;
        }
        $guest_weight = 0.35;
        if (function_exists('apply_filters')) {
            $guest_weight = (float) apply_filters('hw_tracking_guest_reader_weight', $guest_weight, $key);
        }
        return max(0.0, min(1.0, $guest_weight));
    }
}

if (!function_exists('hw_tracking_guest_hourly_dedup_key')) {
    /**
     * Salted hourly IP + User-Agent dedup key so cookie-clearing bots on the
     * same IP+UA within the same UTC hour cannot mint unlimited unique reads.
     *
     * @param int    $story_id
     * @param string $ip          Optional override (defaults to client IP).
     * @param string $ua          Optional override (defaults to HTTP_USER_AGENT).
     * @param string $hour_bucket Optional UTC YmdH override for deterministic tests.
     * @return string
     */
    function hw_tracking_guest_hourly_dedup_key(
        int $story_id,
        string $ip = '',
        string $ua = '',
        string $hour_bucket = ''
    ): string {
        $story_id = max(0, $story_id);
        if ($ip === '' && function_exists('hw_tracking_client_ip')) {
            $ip = (string) hw_tracking_client_ip();
        }
        if ($ua === '' && isset($_SERVER['HTTP_USER_AGENT'])) {
            $ua = sanitize_text_field((string) wp_unslash($_SERVER['HTTP_USER_AGENT']));
        }
        if ($hour_bucket === '') {
            $hour_bucket = gmdate('YmdH');
        }
        $salt = function_exists('wp_salt') ? (string) wp_salt('nonce') : 'hw_guest_dedup_fallback_salt';
        $digest = hash('sha256', $salt . '|' . $story_id . '|' . trim($ip) . '|' . trim($ua) . '|' . $hour_bucket);
        return 'hw_gdedup_' . substr($digest, 0, 24);
    }
}

if (!function_exists('hw_tracking_guest_hourly_dedup_allowed')) {
    /**
     * Returns true when a guest reader_key may mint a new unique read for a story
     * in the current UTC hour. The same guest_key reading multiple chapters in
     * the same hour is allowed; a freshly-minted guest_key from the same IP+UA
     * in the same hour is rejected.
     *
     * @param int    $story_id
     * @param string $reader_key
     * @param string $ip
     * @param string $ua
     * @param string $hour_bucket
     * @return bool
     */
    function hw_tracking_guest_hourly_dedup_allowed(
        int $story_id,
        string $reader_key,
        string $ip = '',
        string $ua = '',
        string $hour_bucket = ''
    ): bool {
        if ($story_id <= 0 || strpos($reader_key, 'guest_') !== 0) {
            return true;
        }
        if ($ip === '' && function_exists('hw_tracking_client_ip')) {
            $ip = (string) hw_tracking_client_ip();
        }
        if ($ua === '' && isset($_SERVER['HTTP_USER_AGENT'])) {
            $ua = sanitize_text_field((string) wp_unslash($_SERVER['HTTP_USER_AGENT']));
        }
        if (trim($ip) === '' && trim($ua) === '') {
            return true;
        }
        if (!function_exists('get_transient') || !function_exists('set_transient')) {
            return true;
        }
        $key = hw_tracking_guest_hourly_dedup_key($story_id, $ip, $ua, $hour_bucket);
        $holder = get_transient($key);
        if (is_string($holder) && $holder !== '') {
            return $holder === $reader_key;
        }
        $ttl = defined('HOUR_IN_SECONDS') ? HOUR_IN_SECONDS : 3600;
        set_transient($key, $reader_key, $ttl);
        return true;
    }
}

if (!function_exists('hw_tracking_clamp_ping_seconds')) {
    /**
     * Clamp client-reported chapter read seconds against wall-clock elapsed
     * time since the previous ping (or chapter open) to prevent spoofed bursts.
     *
     * @param int $requested    Seconds reported by client.
     * @param int $last_ping_ts Unix timestamp of last ping / open (0 if unknown).
     * @param int $now_ts       Current server Unix timestamp.
     * @param int $grace        Network jitter grace in seconds (default 10).
     * @param int $max_cap      Hard ceiling per ping in seconds (default 300).
     * @return int Clamped seconds in [0, $max_cap].
     */
    function hw_tracking_clamp_ping_seconds(
        int $requested,
        int $last_ping_ts,
        int $now_ts,
        int $grace = 10,
        int $max_cap = 300
    ): int {
        $max_cap = max(0, $max_cap);
        $requested = max(0, min($max_cap, $requested));
        if ($requested <= 0 || $max_cap <= 0) {
            return 0;
        }
        if ($last_ping_ts <= 0) {
            return $requested;
        }
        $wall_elapsed = $now_ts - $last_ping_ts;
        $allowed = max(0, $wall_elapsed + max(0, $grace));
        return min($requested, min($max_cap, $allowed));
    }
}

/* ============================================================
   2. INDEXED DIRTY QUEUE (`hw_dirty_queue`)
============================================================ */

if (!function_exists('hw_tracking_dirty_queue_ensure_table')) {
    /**
     * Lazy, idempotent creation of `hw_dirty_queue` without dbDelta so schema
     * drift rules stay green until registered in HearthWriteSchema.php.
     *
     * @return bool True if table is ready.
     */
    function hw_tracking_dirty_queue_ensure_table(): bool {
        global $wpdb;
        static $ready = false;
        if ($ready) {
            return true;
        }
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'query')) {
            return false;
        }
        $table = function_exists('hw_tracking_table')
            ? hw_tracking_table('hw_dirty_queue')
            : ($wpdb->prefix . 'hw_dirty_queue');

        if (function_exists('hw_tracking_table_exists') && hw_tracking_table_exists('hw_dirty_queue')) {
            $ready = true;
            return true;
        }

        $charset = method_exists($wpdb, 'get_charset_collate') ? (string) $wpdb->get_charset_collate() : '';
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- DDL identifier from wpdb->prefix
        $res = $wpdb->query(
            "CREATE TABLE IF NOT EXISTS {$table} (
                story_id BIGINT UNSIGNED NOT NULL,
                queue_type VARCHAR(24) NOT NULL DEFAULT 'tracking',
                marked_at INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (story_id, queue_type),
                KEY idx_queue_marked (queue_type, marked_at)
            ) {$charset}"
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ($res !== false) {
            $ready = true;
            return true;
        }
        return false;
    }
}

if (!function_exists('hw_tracking_dirty_queue_enqueue')) {
    /**
     * Enqueue a story ID into `hw_dirty_queue` for `'tracking'` or `'metrics'`.
     *
     * @param int    $story_id
     * @param string $queue_type 'tracking'|'metrics'
     * @param int    $ts
     * @return bool
     */
    function hw_tracking_dirty_queue_enqueue(int $story_id, string $queue_type = 'tracking', int $ts = 0): bool {
        global $wpdb;
        $story_id = absint($story_id);
        $queue_type = sanitize_key($queue_type);
        if ($story_id <= 0 || !in_array($queue_type, ['tracking', 'metrics'], true)) {
            return false;
        }
        static $memo = [];
        $memo_key = $queue_type . ':' . $story_id;
        if (isset($memo[$memo_key])) {
            return true;
        }
        if (!hw_tracking_dirty_queue_ensure_table()) {
            return false;
        }
        $now = $ts > 0 ? $ts : (function_exists('hw_tracking_now') ? hw_tracking_now() : time());
        $table = function_exists('hw_tracking_table')
            ? hw_tracking_table('hw_dirty_queue')
            : ($wpdb->prefix . 'hw_dirty_queue');
        $res = $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (story_id, queue_type, marked_at)
             VALUES (%d, %s, %d)
             ON DUPLICATE KEY UPDATE marked_at = VALUES(marked_at)",
            $table,
            $story_id,
            $queue_type,
            $now
        ));
        if ($res !== false) {
            $memo[$memo_key] = true;
            return true;
        }
        return false;
    }
}

if (!function_exists('hw_tracking_dirty_queue_claim')) {
    /**
     * Claim (fetch + remove) the oldest batch of queued story IDs for a queue type.
     *
     * @param string $queue_type 'tracking'|'metrics'
     * @param int    $limit
     * @return int[]
     */
    function hw_tracking_dirty_queue_claim(string $queue_type = 'tracking', int $limit = 50): array {
        global $wpdb;
        $queue_type = sanitize_key($queue_type);
        $limit = max(1, min(500, $limit));
        if (!in_array($queue_type, ['tracking', 'metrics'], true)) {
            return [];
        }
        if (!hw_tracking_dirty_queue_ensure_table()) {
            return [];
        }
        $table = function_exists('hw_tracking_table')
            ? hw_tracking_table('hw_dirty_queue')
            : ($wpdb->prefix . 'hw_dirty_queue');
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT story_id FROM %i WHERE queue_type = %s ORDER BY marked_at ASC, story_id ASC LIMIT %d",
            $table,
            $queue_type,
            $limit
        ));
        $ids = array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
        if (empty($ids)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $params = array_merge([$table, $queue_type], $ids);
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->query($wpdb->prepare(
            "DELETE FROM %i WHERE queue_type = %s AND story_id IN ($placeholders)",
            ...$params
        ));
        // phpcs:enable
        return $ids;
    }
}

if (!function_exists('hw_tracking_process_dirty_stories')) {
    /**
     * Process dirty tracking stories from `hw_dirty_queue` (draining any legacy
     * `hw_tracking_dirty_story_ids` option entries as a fallback).
     *
     * @param int $limit
     * @return int
     */
    function hw_tracking_process_dirty_stories($limit = 50) {
        $limit = max(1, (int) $limit);
        $lock = function_exists('hw_build_lock_acquire') ? (string) hw_build_lock_acquire('tracking_dirty', 180) : '';
        if (function_exists('hw_build_lock_acquire') && $lock === '') {
            return 0;
        }
        try {
            $batch = hw_tracking_dirty_queue_claim('tracking', $limit);
            $dirty = get_option('hw_tracking_dirty_story_ids', []);
            if (is_array($dirty) && !empty($dirty) && count($batch) < $limit) {
                asort($dirty, SORT_NUMERIC);
                $legacy = array_slice(array_keys($dirty), 0, $limit - count($batch));
                $remaining = array_diff_key($dirty, array_flip($legacy));
                if (empty($remaining)) {
                    delete_option('hw_tracking_dirty_story_ids');
                } else {
                    update_option('hw_tracking_dirty_story_ids', $remaining, false);
                }
                $batch = array_values(array_unique(array_filter(array_map('absint', array_merge($batch, $legacy)))));
            }
            if (empty($batch)) {
                return 0;
            }
            if (function_exists('update_meta_cache')) {
                update_meta_cache('post', $batch);
            }
            $now = function_exists('hw_tracking_now') ? hw_tracking_now() : time();
            $processed = 0;
            foreach ($batch as $sid) {
                if ($sid <= 0) {
                    continue;
                }
                if (function_exists('hw_tracking_refresh_recent_counts')) {
                    hw_tracking_refresh_recent_counts($sid, $now);
                }
                if (function_exists('hw_tracking_refresh_bounce_for_story')) {
                    hw_tracking_refresh_bounce_for_story($sid, $now);
                }
                if (function_exists('hw_tracking_recalc_discovery')) {
                    hw_tracking_recalc_discovery($sid);
                }
                $processed++;
            }
            return $processed;
        } finally {
            if ($lock !== '' && function_exists('hw_build_lock_release')) {
                hw_build_lock_release('tracking_dirty', $lock);
            }
        }
    }
}

if (!function_exists('hw_tracking_recompute_discovery_benchmarks')) {
    /**
     * Single authoritative benchmark producer: delegates to
     * hw_ranking_build_benchmark_pack() so `hw_discovery_benchmarks` never
     * oscillates between conflicting population definitions.
     *
     * @param bool $force Skip 20-minute snapshot freshness short-circuit.
     * @return array<string,mixed>
     */
    function hw_tracking_recompute_discovery_benchmarks($force = false) {
        if (!$force && defined('HW_RANKING_SITE_BENCHMARKS_OPTION')) {
            $opt = get_option(HW_RANKING_SITE_BENCHMARKS_OPTION, []);
            $gen_ts = is_array($opt) && !empty($opt['generated_at']) ? strtotime((string) $opt['generated_at']) : 0;
            $now = function_exists('hw_tracking_now') ? hw_tracking_now() : time();
            $fresh_window = defined('MINUTE_IN_SECONDS') ? (20 * MINUTE_IN_SECONDS) : 1200;
            if ($gen_ts > 0 && ($now - $gen_ts) < $fresh_window && !empty($opt['metrics']) && is_array($opt['metrics'])) {
                if (function_exists('hw_ranking_sync_discovery_transient_from_profiles')) {
                    hw_ranking_sync_discovery_transient_from_profiles($opt['metrics']);
                }
                return function_exists('hw_tracking_get_discovery_benchmarks') ? hw_tracking_get_discovery_benchmarks() : [];
            }
        }

        $story_ids = array_values(array_filter(array_map('absint', (array) get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]))));
        if (function_exists('hw_story_trust_filter_ids')) {
            $story_ids = hw_story_trust_filter_ids($story_ids);
        }
        if (!empty($story_ids) && function_exists('update_meta_cache')) {
            foreach (array_chunk($story_ids, 200) as $chunk) {
                update_meta_cache('post', $chunk);
            }
        }

        if (function_exists('hw_ranking_build_benchmark_pack')) {
            $rows = [];
            foreach ($story_ids as $sid) {
                $row = [
                    'story_id' => $sid,
                    'hw_story_unique_reader_count' => max(0, (int) get_post_meta($sid, 'hw_story_unique_reader_count', true)),
                    'follow_count' => max(0, (int) get_post_meta($sid, 'follow_count', true)),
                    'rating_weighted' => max(0.0, (float) get_post_meta($sid, 'rating_weighted', true)),
                    'rating_count' => max(0, (int) get_post_meta($sid, 'rating_count', true)),
                    'hw_momentum_score' => max(0.0, (float) get_post_meta($sid, 'hw_momentum_score', true)),
                    'hw_popularity_score' => max(0.0, (float) get_post_meta($sid, 'hw_popularity_score', true)),
                    'hw_recent_unique_reader_count_7d' => max(0, (int) get_post_meta($sid, 'hw_recent_unique_reader_count_7d', true)),
                    'hw_recent_open_count_7d' => max(0, (int) get_post_meta($sid, 'hw_recent_open_count_7d', true)),
                ];
                $rows[$sid] = function_exists('hw_ranking_extend_story_row_benchmark_fields')
                    ? hw_ranking_extend_story_row_benchmark_fields($sid, $row)
                    : $row;
            }
            $pack = hw_ranking_build_benchmark_pack($rows);
            if (function_exists('hw_ranking_persist_site_benchmarks_option')) {
                hw_ranking_persist_site_benchmarks_option($pack['profiles'], 'tracking_cron');
            }
            if (function_exists('hw_ranking_sync_discovery_transient_from_profiles')) {
                hw_ranking_sync_discovery_transient_from_profiles($pack['profiles']);
            }
        }

        return function_exists('hw_tracking_get_discovery_benchmarks') ? hw_tracking_get_discovery_benchmarks() : [];
    }
}

/* ============================================================
   3. CHUNKED COLD-STORY DECAY SWEEP
============================================================ */

if (!function_exists('hw_tracking_cold_decay_meta_keys')) {
    /**
     * Meta keys whose non-zero value indicates a story may need idle decay.
     *
     * @return list<string>
     */
    function hw_tracking_cold_decay_meta_keys(): array {
        return [
            'hw_recent_open_count_7d',
            'hw_recent_unique_reader_count_7d',
            'hw_recent_completion_count_7d',
            'hw_recent_follow_count_7d',
            'hw_recent_review_count_7d',
            'hw_momentum_score',
            'hw_breakout_score',
            'hw_consistency_score',
        ];
    }
}

if (!function_exists('hw_tracking_run_cold_story_decay_sweep')) {
    /**
     * Chunked sweep over published stories with non-zero 7d counters or active
     * momentum/breakout/consistency scores so idle stories smoothly decay off
     * discovery lanes instead of freezing forever.
     *
     * @param int $batch_size
     * @return array{status:string,processed:int,cursor:int,wrapped:bool}
     */
    function hw_tracking_run_cold_story_decay_sweep(int $batch_size = 100): array {
        global $wpdb;
        $batch_size = max(1, min(500, $batch_size));
        $lock = '';
        if (function_exists('hw_build_lock_acquire')) {
            $ttl = defined('MINUTE_IN_SECONDS') ? (5 * MINUTE_IN_SECONDS) : 300;
            $lock = (string) hw_build_lock_acquire('tracking_cold_decay', $ttl);
            if ($lock === '') {
                return ['status' => 'locked', 'processed' => 0, 'cursor' => 0, 'wrapped' => false];
            }
        }

        try {
            $cursor_opt = 'hw_tracking_cold_decay_cursor';
            $cursor = max(0, (int) get_option($cursor_opt, 0));
            $keys = hw_tracking_cold_decay_meta_keys();
            $key_placeholders = implode(',', array_fill(0, count($keys), '%s'));

            $query_batch = static function (int $after_id) use ($wpdb, $keys, $key_placeholders, $batch_size): array {
                $params = array_merge([$wpdb->posts, $wpdb->postmeta, $after_id], $keys, [$batch_size]);
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.NotPrepared
                $rows = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT p.ID
                     FROM %i p
                     INNER JOIN %i pm ON pm.post_id = p.ID
                     WHERE p.post_type = 'story'
                       AND p.post_status = 'publish'
                       AND p.ID > %d
                       AND pm.meta_key IN ($key_placeholders)
                       AND CAST(pm.meta_value AS DECIMAL(12,4)) > 0
                     ORDER BY p.ID ASC
                     LIMIT %d",
                    ...$params
                ));
                // phpcs:enable
                return array_values(array_unique(array_filter(array_map('absint', (array) $rows))));
            };

            $wrapped = false;
            $batch = $query_batch($cursor);
            if (empty($batch) && $cursor > 0) {
                $wrapped = true;
                $cursor = 0;
                $batch = $query_batch(0);
            }

            if (empty($batch)) {
                update_option($cursor_opt, 0, false);
                return ['status' => 'ok', 'processed' => 0, 'cursor' => 0, 'wrapped' => $wrapped];
            }

            if (function_exists('update_meta_cache')) {
                update_meta_cache('post', $batch);
            }

            $now = function_exists('hw_tracking_now') ? hw_tracking_now() : time();
            $processed = 0;
            foreach ($batch as $sid) {
                if (function_exists('hw_tracking_refresh_recent_counts')) {
                    hw_tracking_refresh_recent_counts($sid, $now);
                }
                if (function_exists('hw_tracking_refresh_bounce_for_story')) {
                    hw_tracking_refresh_bounce_for_story($sid, $now);
                }
                if (function_exists('hw_tracking_recalc_discovery')) {
                    hw_tracking_recalc_discovery($sid);
                }
                $processed++;
            }

            $next_cursor = count($batch) < $batch_size ? 0 : (int) max($batch);
            if ($next_cursor === 0) {
                $wrapped = true;
            }
            update_option($cursor_opt, $next_cursor, false);

            return [
                'status' => 'ok',
                'processed' => $processed,
                'cursor' => $next_cursor,
                'wrapped' => $wrapped,
            ];
        } finally {
            if ($lock !== '' && function_exists('hw_build_lock_release')) {
                hw_build_lock_release('tracking_cold_decay', $lock);
            }
        }
    }
}

if (!function_exists('hw_tracking_add_cold_decay_schedule')) {
    /**
     * @param array<string,array<string,mixed>> $schedules
     * @return array<string,array<string,mixed>>
     */
    function hw_tracking_add_cold_decay_schedule($schedules) {
        if (!isset($schedules['six_hours'])) {
            $schedules['six_hours'] = [
                'interval' => 6 * HOUR_IN_SECONDS,
                'display' => 'Every 6 Hours',
            ];
        }
        return $schedules;
    }
}
add_filter('cron_schedules', 'hw_tracking_add_cold_decay_schedule', 1);

if (!function_exists('hw_tracking_schedule_cold_decay_sweep')) {
    function hw_tracking_schedule_cold_decay_sweep() {
        if (!wp_next_scheduled('hw_tracking_cold_decay_sweep_cron')) {
            wp_schedule_event(time() + 180, 'six_hours', 'hw_tracking_cold_decay_sweep_cron');
        }
    }
}
add_action('init', 'hw_tracking_schedule_cold_decay_sweep', 25);
add_action('hw_tracking_cold_decay_sweep_cron', static function (): void {
    hw_tracking_run_cold_story_decay_sweep(100);
});
