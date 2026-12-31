<?php
/**
 * Co-Read Collaborative Filtering + Anti-Cold-Start "Fresh Ink" Rotation.
 *
 * 1. Co-Reads (daily cron `hw_coreads_rebuild_event`):
 *    Computes pairwise reader overlap from `hw_tracking_marks` (readers who
 *    reached Chapter 3+ or completed a story) using normalized cosine lift
 *    (co_readers / sqrt(nA * nB)) with a minimum floor of 3 shared readers.
 *    Stores top 12 related story IDs in post meta `hw_coread_related_ids`.
 *
 * 2. Fresh Ink (anti-cold-start micro-exposure budget):
 *    Qualifying debut stories (published <= 30 days, discovery-eligible,
 *    unique readers < 25, fresh_ink_impressions < 100) receive a fair
 *    priority score (`hw_fresh_ink_score`) favoring fewest impressions first,
 *    then Chapter-3 retention, so every debut gets guaranteed discovery on
 *    Homepage (`New this week`), Explore (`fresh_ink` lane), and Collections.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_FRESH_INK_MAX_AGE_DAYS')) {
    define('HW_FRESH_INK_MAX_AGE_DAYS', 30);
}
if (!defined('HW_FRESH_INK_MAX_READERS')) {
    define('HW_FRESH_INK_MAX_READERS', 25);
}
if (!defined('HW_FRESH_INK_IMPRESSION_BUDGET')) {
    define('HW_FRESH_INK_IMPRESSION_BUDGET', 100);
}

/* ============================================================
   1. CO-READ COLLABORATIVE FILTERING
============================================================ */

if (!function_exists('hw_coreads_get_for_story')) {
    /**
     * Stored co-read related story IDs for a story (published only, excluding self).
     *
     * @param int $story_id
     * @param int $limit
     * @return int[]
     */
    function hw_coreads_get_for_story(int $story_id, int $limit = 8): array {
        if ($story_id <= 0) {
            return [];
        }
        $raw = get_post_meta($story_id, 'hw_coread_related_ids', true);
        if (!is_array($raw) || empty($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $cand_id) {
            $cid = absint($cand_id);
            if ($cid <= 0 || $cid === $story_id) {
                continue;
            }
            if (get_post_status($cid) !== 'publish') {
                continue;
            }
            $out[] = $cid;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}

if (!function_exists('hw_coreads_rebuild_all')) {
    /**
     * Offline batch job: rebuilds `hw_coread_related_ids` across published stories
     * from `hw_tracking_marks` (Ch. 3 retention + story completion marks).
     *
     * @return int Number of stories updated.
     */
    function hw_coreads_rebuild_all(): int {
        global $wpdb;
        $marks_table = function_exists('hw_tracking_table') ? hw_tracking_table('hw_tracking_marks') : ($wpdb->prefix . 'hw_tracking_marks');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $marks_table)) !== $marks_table) {
            return 0;
        }

        // Pull engaged (Ch. 3+ or completed) reader -> story pairs (bounded to recent 250k marks).
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT story_id, reader_key FROM %i
             WHERE mark_type IN ('hw_retention_chapter_3_reader_keys', 'hw_story_completed_reader_keys')
               AND story_id > 0
             LIMIT 250000",
            $marks_table
        ), ARRAY_A);

        if (!is_array($rows) || empty($rows)) {
            return 0;
        }

        $reader_stories = [];
        $story_totals = [];
        foreach ($rows as $r) {
            $sid = (int) ($r['story_id'] ?? 0);
            $rk = (string) ($r['reader_key'] ?? '');
            if ($sid <= 0 || $rk === '') {
                continue;
            }
            if (!isset($reader_stories[$rk][$sid])) {
                $reader_stories[$rk][$sid] = true;
                $story_totals[$sid] = ($story_totals[$sid] ?? 0) + 1;
            }
        }

        $co = [];
        foreach ($reader_stories as $stories_map) {
            $sids = array_keys($stories_map);
            $n = count($sids);
            if ($n < 2 || $n > 120) {
                continue;
            }
            for ($i = 0; $i < $n; $i++) {
                $a = $sids[$i];
                for ($j = $i + 1; $j < $n; $j++) {
                    $b = $sids[$j];
                    $co[$a][$b] = ($co[$a][$b] ?? 0) + 1;
                    $co[$b][$a] = ($co[$b][$a] ?? 0) + 1;
                }
            }
        }

        $min_shared = (int) apply_filters('hw_coreads_min_shared_readers', 3);
        $updated = 0;
        foreach ($co as $sid => $neighbors) {
            $na = max(1, (int) ($story_totals[$sid] ?? 1));
            $scored = [];
            foreach ($neighbors as $other_id => $shared) {
                if ($shared < $min_shared) {
                    continue;
                }
                $nb = max(1, (int) ($story_totals[$other_id] ?? 1));
                $scored[$other_id] = $shared / sqrt($na * $nb);
            }
            if (empty($scored)) {
                continue;
            }
            arsort($scored, SORT_NUMERIC);
            $top_ids = array_slice(array_map('absint', array_keys($scored)), 0, 12);
            update_post_meta((int) $sid, 'hw_coread_related_ids', $top_ids);
            $updated++;
        }

        return $updated;
    }
}

add_action('hw_coreads_rebuild_event', static function (): void { hw_coreads_rebuild_all(); });
add_action('init', static function () {
    if (!wp_next_scheduled('hw_coreads_rebuild_event')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'hw_coreads_rebuild_event');
    }
}, 40);

/* ============================================================
   2. ANTI-COLD-START "FRESH INK" ROTATION
============================================================ */

if (!function_exists('hw_fresh_ink_story_is_eligible')) {
    /**
     * Boolean eligibility check for Fresh Ink (avoids array truthiness trap on
     * hw_story_discovery_eligible() which returns ['ok' => bool, 'reasons' => ...]).
     *
     * @param int $sid
     * @return bool
     */
    function hw_fresh_ink_story_is_eligible(int $sid): bool {
        if ($sid <= 0) {
            return false;
        }
        if (function_exists('hw_story_discovery_eligible_bool')) {
            return (bool) hw_story_discovery_eligible_bool($sid);
        }
        if (function_exists('hw_story_discovery_eligible')) {
            $res = hw_story_discovery_eligible($sid);
            return is_array($res) ? !empty($res['ok']) : (bool) $res;
        }
        return true;
    }
}

if (!function_exists('hw_fresh_ink_clear_expired_scores')) {
    /**
     * Remove stale `hw_fresh_ink_score` post meta from stories older than
     * HW_FRESH_INK_MAX_AGE_DAYS so expired debuts drop out of Fresh Ink lanes.
     *
     * @return int Number of expired stories cleared.
     */
    function hw_fresh_ink_clear_expired_scores(): int {
        $expired_ids = get_posts([
            'post_type' => 'story',
            'post_status' => 'any',
            'posts_per_page' => 200,
            'fields' => 'ids',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'meta_query' => [[
                'key' => 'hw_fresh_ink_score',
                'compare' => 'EXISTS',
            ]],
            'date_query' => [[
                'before' => HW_FRESH_INK_MAX_AGE_DAYS . ' days ago',
                'inclusive' => false,
            ]],
        ]);
        $expired_ids = array_values(array_filter(array_map('absint', (array) $expired_ids)));
        $cleared = 0;
        foreach ($expired_ids as $esid) {
            delete_post_meta($esid, 'hw_fresh_ink_score');
            $cleared++;
        }
        return $cleared;
    }
}

if (!function_exists('hw_fresh_ink_refresh_scores')) {
    /**
     * Recompute `hw_fresh_ink_score` (0-100) for recent debut stories so Explore
     * (`?lane=fresh_ink`), Collections, and Homepage `New this week` can rotate
     * qualifying low-reach stories fairly without expensive per-request SQL.
     *
     * @return int[] Ordered Fresh Ink story IDs.
     */
    function hw_fresh_ink_refresh_scores(int $limit = 24): array {
        hw_fresh_ink_clear_expired_scores();

        $candidates = get_posts([
            'post_type' => 'story',
            'post_status' => 'publish',
            'posts_per_page' => 120,
            'fields' => 'ids',
            'no_found_rows' => true,
            'orderby' => 'date',
            'order' => 'DESC',
            'date_query' => [[
                'after' => HW_FRESH_INK_MAX_AGE_DAYS . ' days ago',
                'inclusive' => true,
            ]],
        ]);
        $candidates = array_values(array_filter(array_map('absint', (array) $candidates)));
        if (empty($candidates)) {
            set_transient('hw_fresh_ink_pool_v1', [], 15 * MINUTE_IN_SECONDS);
            return [];
        }

        $scored = [];
        foreach ($candidates as $sid) {
            if (!hw_fresh_ink_story_is_eligible($sid)) {
                delete_post_meta($sid, 'hw_fresh_ink_score');
                continue;
            }
            $uniques = max(0, (int) get_post_meta($sid, 'hw_story_unique_reader_count', true));
            $imps = max(0, (int) get_post_meta($sid, 'hw_fresh_ink_impressions', true));
            if ($uniques >= HW_FRESH_INK_MAX_READERS || $imps >= HW_FRESH_INK_IMPRESSION_BUDGET) {
                delete_post_meta($sid, 'hw_fresh_ink_score');
                continue;
            }
            $ret3 = max(0.0, min(1.0, (float) get_post_meta($sid, 'hw_retention_chapter_3_rate', true)));
            // Favor stories with the most remaining micro-exposure budget + early Ch. 3 hold.
            $budget_remaining = max(0.0, 1.0 - ($imps / max(1, HW_FRESH_INK_IMPRESSION_BUDGET)));
            $score = round(100.0 * ((0.70 * $budget_remaining) + (0.30 * $ret3)), 2);
            update_post_meta($sid, 'hw_fresh_ink_score', $score);
            $scored[$sid] = $score;
        }

        arsort($scored, SORT_NUMERIC);
        $ordered = array_slice(array_map('absint', array_keys($scored)), 0, max(1, $limit));
        set_transient('hw_fresh_ink_pool_v1', $ordered, 15 * MINUTE_IN_SECONDS);
        return $ordered;
    }
}

if (!function_exists('hw_fresh_ink_story_ids')) {
    /**
     * Get cached Fresh Ink story IDs.
     *
     * Server renders and cron ticks do NOT burn `hw_fresh_ink_impressions`;
     * real viewport impressions are recorded via POST /wp-json/hw/v1/discovery/fresh-ink-impression.
     *
     * @param int  $limit
     * @param bool $record_impression Deprecated; ignored on server render unless explicitly enabled via filter.
     * @return int[]
     */
    function hw_fresh_ink_story_ids(int $limit = 12, bool $record_impression = false): array {
        $pool = get_transient('hw_fresh_ink_pool_v1');
        if (!is_array($pool)) {
            $pool = hw_fresh_ink_refresh_scores(24);
        }
        $ids = array_slice(array_values(array_filter(array_map('absint', $pool))), 0, max(1, $limit));
        if ($record_impression && !empty($ids) && apply_filters('hw_fresh_ink_allow_server_tick_impressions', false)) {
            $tick_key = 'hw_fresh_ink_imp_tick';
            if (!get_transient($tick_key)) {
                set_transient($tick_key, 1, 15 * MINUTE_IN_SECONDS);
                foreach ($ids as $sid) {
                    $cur = max(0, (int) get_post_meta($sid, 'hw_fresh_ink_impressions', true));
                    update_post_meta($sid, 'hw_fresh_ink_impressions', $cur + 1);
                }
            }
        }
        return $ids;
    }
}

if (!function_exists('hw_fresh_ink_viewer_fingerprint')) {
    /**
     * Viewer identity for daily Fresh Ink impression deduplication.
     *
     * @return string
     */
    function hw_fresh_ink_viewer_fingerprint(): string {
        $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($uid > 0) {
            return 'user_' . $uid;
        }
        $ip = function_exists('hw_tracking_client_ip')
            ? (string) hw_tracking_client_ip()
            : (isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) wp_unslash($_SERVER['REMOTE_ADDR'])) : '');
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field((string) wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        $salt = function_exists('wp_salt') ? (string) wp_salt('nonce') : 'hw_fresh_ink_v1';
        return 'anon_' . substr(hash('sha256', $salt . '|' . trim($ip) . '|' . trim($ua)), 0, 20);
    }
}

if (!function_exists('hw_fresh_ink_record_viewport_impression')) {
    /**
     * Record a real client viewport impression for a Fresh Ink story,
     * deduplicated per viewer + story + UTC day via transient.
     *
     * @param int    $story_id
     * @param string $viewer_key Optional override (for tests).
     * @param string $day_bucket Optional UTC Ymd override (for tests).
     * @return array{recorded:bool,deduped:bool,impressions:int,reason?:string}
     */
    function hw_fresh_ink_record_viewport_impression(
        int $story_id,
        string $viewer_key = '',
        string $day_bucket = ''
    ): array {
        $story_id = absint($story_id);
        if ($story_id <= 0 || get_post_type($story_id) !== 'story' || get_post_status($story_id) !== 'publish') {
            return ['recorded' => false, 'deduped' => false, 'impressions' => 0, 'reason' => 'invalid_story'];
        }
        if ($viewer_key === '') {
            $viewer_key = hw_fresh_ink_viewer_fingerprint();
        }
        if (function_exists('hw_tracking_reader_is_story_owner') && hw_tracking_reader_is_story_owner($story_id, $viewer_key)) {
            $cur = max(0, (int) get_post_meta($story_id, 'hw_fresh_ink_impressions', true));
            return ['recorded' => false, 'deduped' => false, 'impressions' => $cur, 'reason' => 'owner_excluded'];
        }
        $score = get_post_meta($story_id, 'hw_fresh_ink_score', true);
        $cur = max(0, (int) get_post_meta($story_id, 'hw_fresh_ink_impressions', true));
        if ($score === '' || $score === false || (float) $score <= 0 || $cur >= HW_FRESH_INK_IMPRESSION_BUDGET) {
            return ['recorded' => false, 'deduped' => false, 'impressions' => $cur, 'reason' => 'not_active'];
        }
        if ($day_bucket === '') {
            $day_bucket = gmdate('Ymd');
        }
        $dedup_key = 'hw_fi_imp_' . substr(hash('sha256', $viewer_key . '|' . $story_id . '|' . $day_bucket), 0, 24);
        if (get_transient($dedup_key)) {
            return ['recorded' => false, 'deduped' => true, 'impressions' => $cur];
        }
        set_transient($dedup_key, 1, DAY_IN_SECONDS);
        $next = $cur + 1;
        update_post_meta($story_id, 'hw_fresh_ink_impressions', $next);
        if ($next >= HW_FRESH_INK_IMPRESSION_BUDGET) {
            delete_post_meta($story_id, 'hw_fresh_ink_score');
        }
        return ['recorded' => true, 'deduped' => false, 'impressions' => $next];
    }
}

if (!function_exists('hw_fresh_ink_rest_impression')) {
    /**
     * REST handler: POST /wp-json/hw/v1/discovery/fresh-ink-impression
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    function hw_fresh_ink_rest_impression($request) {
        $viewer = hw_fresh_ink_viewer_fingerprint();
        $rl_key = 'hw_fi_rl_' . substr(hash('sha256', $viewer), 0, 20);
        $hits = (int) get_transient($rl_key);
        if ($hits >= 60) {
            return new WP_REST_Response(['ok' => false, 'error' => 'rate_limited'], 429);
        }
        set_transient($rl_key, $hits + 1, MINUTE_IN_SECONDS);

        $ids = [];
        $raw_many = $request->get_param('story_ids');
        if (is_array($raw_many)) {
            foreach (array_slice($raw_many, 0, 12) as $cand) {
                $sid = absint($cand);
                if ($sid > 0) {
                    $ids[$sid] = $sid;
                }
            }
        }
        $single = absint($request->get_param('story_id'));
        if ($single > 0) {
            $ids[$single] = $single;
        }
        if (empty($ids)) {
            return new WP_REST_Response(['ok' => false, 'error' => 'missing_story_id'], 400);
        }

        $results = [];
        $recorded = 0;
        foreach (array_values($ids) as $sid) {
            $res = hw_fresh_ink_record_viewport_impression($sid, $viewer);
            $results[$sid] = $res;
            if (!empty($res['recorded'])) {
                $recorded++;
            }
        }
        return new WP_REST_Response([
            'ok' => true,
            'recorded' => $recorded,
            'results' => $results,
        ], 200);
    }
}

add_action('rest_api_init', static function (): void {
    register_rest_route('hw/v1', '/discovery/fresh-ink-impression', [
        'methods' => 'POST',
        'callback' => 'hw_fresh_ink_rest_impression',
        'permission_callback' => '__return_true',
        'args' => [
            'story_id' => [
                'required' => false,
                'sanitize_callback' => 'absint',
            ],
            'story_ids' => [
                'required' => false,
            ],
        ],
    ]);
});

/* ============================================================
   3. MOST SHELVED (DISTINCT CUSTOM READER LISTS COUNT)
============================================================ */

if (!function_exists('hw_coreads_refresh_shelved_counts')) {
    /**
     * Batch-refresh `hw_reader_list_count` post meta from `hw_reader_list_items`
     * (distinct reader lists containing each story) for the Most Shelved lane.
     *
     * @return int Stories updated.
     */
    function hw_coreads_refresh_shelved_counts(): int {
        global $wpdb;
        $items_table = function_exists('hw_table_name') ? hw_table_name('hw_reader_list_items') : ($wpdb->prefix . 'hw_reader_list_items');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $items_table)) !== $items_table) {
            return 0;
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT story_id, COUNT(DISTINCT list_id) AS cnt
             FROM %i
             WHERE story_id > 0
             GROUP BY story_id
             HAVING cnt > 0
             ORDER BY cnt DESC
             LIMIT 2000",
            $items_table
        ), ARRAY_A);
        if (!is_array($rows) || empty($rows)) {
            return 0;
        }
        $updated = 0;
        foreach ($rows as $row) {
            $sid = absint($row['story_id'] ?? 0);
            $cnt = max(0, (int) ($row['cnt'] ?? 0));
            if ($sid > 0) {
                update_post_meta($sid, 'hw_reader_list_count', $cnt);
                $updated++;
            }
        }
        return $updated;
    }
}

add_action('hw_coreads_rebuild_event', static function (): void { hw_coreads_refresh_shelved_counts(); }, 20);
