<?php
/**
 * Discovery ingest boundary — the single place that decides whether a reader
 * event may feed organic discovery scores.
 *
 * Before this module the Job Board quarantine was consulted in exactly one
 * writer (hw_ajax_toggle_interaction), and it leaked: a quarantined follow
 * skipped follow_count but still reached hw_interaction_event, and from there
 * hw_tracking_record_recent_story_event() and hw_tracking_recalc_discovery().
 *
 * Semantics, deliberately chosen:
 *
 *   Quarantined events are STORED, not scored. The reader keeps their follow,
 *   their reading progress, their completion state and their XP. What they lose
 *   is the contribution to public ranking meta. Silently dropping the write
 *   instead would be unauditable and would read to the reader as data loss.
 *
 * Every discovery-facing writer is listed in hw_discovery_ingest_writers().
 * That list is enforced: infra DriftCheck and an integration test both fail if
 * a listed writer stops consulting the gate.
 *
 * @see docs/quest-board-system.md
 * @see docs/discovery-ranking.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_discovery_ingest_allowed')) {
    /**
     * May a (user, story) event contribute to organic discovery scores?
     *
     * Memoized per request: hw_calling_score_quarantine() runs a query, and the
     * tracking path can ask about the same pair a dozen times in one request.
     *
     * @param int    $user_id  0 for guests.
     * @param int    $story_id
     * @param string $context  Writer context, e.g. 'chapter_open'. Observability only.
     * @return bool
     */
    function hw_discovery_ingest_allowed($user_id, $story_id, $context = '') {
        $user_id = absint($user_id);
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return false;
        }

        $memo = &hw_discovery_ingest_memo();
        $cache_key = $user_id . ':' . $story_id;
        if (!isset($memo[$cache_key])) {
            $memo[$cache_key] = hw_discovery_ingest_evaluate($user_id, $story_id);
        }

        $allowed = $memo[$cache_key];
        if (!$allowed) {
            /**
             * A reader event was excluded from organic discovery.
             *
             * @param int    $user_id
             * @param int    $story_id
             * @param string $context
             */
            do_action('hw_discovery_ingest_blocked', $user_id, $story_id, (string) $context);
        }

        return $allowed;
    }
}

if (!function_exists('hw_discovery_ingest_memo')) {
    /**
     * Per-request decision cache, by reference so it can be flushed.
     *
     * @return array<string,bool>
     */
    function &hw_discovery_ingest_memo() {
        static $memo = [];
        return $memo;
    }
}

if (!function_exists('hw_discovery_ingest_flush_cache')) {
    /**
     * Drop the cached decisions.
     *
     * Quarantine state is normally constant for the life of a request, but a
     * claim can be settled or cancelled mid-request, and tests set up
     * quarantine after the first gate call. Both need the cache invalidated.
     */
    function hw_discovery_ingest_flush_cache() {
        $memo = &hw_discovery_ingest_memo();
        $memo = [];
    }
}
add_action('hw_calling_platform_settled', 'hw_discovery_ingest_flush_cache', 1);
add_action('hw_calling_claim_changed', 'hw_discovery_ingest_flush_cache', 1);

if (!function_exists('hw_discovery_ingest_evaluate')) {
    /**
     * Uncached quarantine evaluation. Kept separate so the memo in
     * hw_discovery_ingest_allowed() stays trivial and testable.
     *
     * @param int $user_id
     * @param int $story_id
     * @return bool
     */
    function hw_discovery_ingest_evaluate($user_id, $story_id) {
        // Job Board claim quarantine is user-scoped, so guests cannot trip it.
        if ($user_id > 0
            && function_exists('hw_calling_score_quarantine')
            && hw_calling_score_quarantine($user_id, $story_id)) {
            return false;
        }

        // Board referrer quarantine applies to guests and members alike: traffic
        // arriving from the Job Board is incentivised, not organic.
        if (function_exists('hw_calling_board_referrer_is_quarantined')) {
            $referrer = function_exists('wp_get_referer') ? (string) wp_get_referer() : '';
            if (hw_calling_board_referrer_is_quarantined($referrer)) {
                return false;
            }
        }

        /**
         * Final say on discovery admission.
         *
         * @param bool $allowed
         * @param int  $user_id
         * @param int  $story_id
         */
        return (bool) apply_filters('hw_discovery_ingest_allowed', true, $user_id, $story_id);
    }
}

if (!function_exists('hw_discovery_ingest_current_allowed')) {
    /**
     * Gate for the acting reader of the current request.
     *
     * Cron, WP-CLI and admin rebuilds have no current user, so they are never
     * quarantined by a claim and recomputation still runs.
     *
     * @param int    $story_id
     * @param string $context
     * @return bool
     */
    function hw_discovery_ingest_current_allowed($story_id, $context = '') {
        $user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        return hw_discovery_ingest_allowed($user_id, $story_id, $context);
    }
}

if (!function_exists('hw_discovery_ingest_writers')) {
    /**
     * Discovery-facing writers that must consult the ingest gate.
     *
     * Replaces the prose audit list that used to live in HearthWriteQuestBoard.php
     * and was never enforced. Keys are function names; values are the context
     * string that writer passes to the gate.
     *
     * Adding a new writer that changes ranking meta means adding it here. The
     * DriftCheck `discovery_ingest_coverage` rule and the DiscoveryIngestTest
     * integration test both fail if a listed writer drops the gate.
     *
     * @return array<string,string>
     */
    function hw_discovery_ingest_writers() {
        $writers = [
            // Follow / favorite / review / reader-status lifecycle.
            'hw_tracking_handle_interaction_event' => 'interaction_event',
            'hw_ajax_toggle_interaction' => 'follow_toggle',
            'hw_ajax_set_reader_status' => 'reader_status',
            'hw_ajax_track_story_view' => 'story_view',

            // Chapter reading signals.
            'hw_tracking_record_chapter_open' => 'chapter_open',
            'hw_tracking_unique' => 'chapter_unique',
            'hw_tracking_complete' => 'chapter_complete',
            'hw_tracking_milestone' => 'chapter_milestone',
            'hw_tracking_retention' => 'retention',
            'hw_tracking_return' => 'return',
            'hw_ajax_track_chapter_time' => 'chapter_time',

            // Discovery event log and derived score writers.
            'hw_tracking_recent' => 'recent_event',
            'hw_tracking_record_recent_story_event' => 'recent_story_event',
            'hw_tracking_recalc_discovery' => 'recalc',
            'hw_metrics_after_interaction_change' => 'metrics',
        ];

        /**
         * @param array<string,string> $writers
         */
        return (array) apply_filters('hw_discovery_ingest_writers', $writers);
    }
}
