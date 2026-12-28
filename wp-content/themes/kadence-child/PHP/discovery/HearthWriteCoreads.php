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

if (!function_exists('hw_fresh_ink_refresh_scores')) {
    /**
     * Recompute `hw_fresh_ink_score` (0-100) for recent debut stories so Explore
     * (`?lane=fresh_ink`), Collections, and Homepage `New this week` can rotate
     * qualifying low-reach stories fairly without expensive per-request SQL.
     *
     * @return int[] Ordered Fresh Ink story IDs.
     */
    function hw_fresh_ink_refresh_scores(int $limit = 24): array {
        $q = new WP_Query([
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
        $candidates = array_map('absint', (array) $q->posts);
        if (empty($candidates)) {
            return [];
        }

        $scored = [];
        foreach ($candidates as $sid) {
            if (function_exists('hw_story_discovery_eligible') && !hw_story_discovery_eligible($sid)) {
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
     * Get cached Fresh Ink story IDs and optionally record one snapshot impression tick.
     *
     * @param int  $limit
     * @param bool $record_impression
     * @return int[]
     */
    function hw_fresh_ink_story_ids(int $limit = 12, bool $record_impression = false): array {
        $pool = get_transient('hw_fresh_ink_pool_v1');
        if (!is_array($pool)) {
            $pool = hw_fresh_ink_refresh_scores(24);
        }
        $ids = array_slice(array_values(array_filter(array_map('absint', $pool))), 0, max(1, $limit));
        if ($record_impression && !empty($ids)) {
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
