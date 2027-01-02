<?php
/**
 * Deep Author Analytics — Schema v26 installer, drop-off & attribution ingestion,
 * conversion hooks, and 6 read-only query helpers with honest low-sample gates.
 */
if (!defined('ABSPATH')) {
    exit;
}
if (!defined('HW_ANALYTICS_DEEP_DB_VERSION')) {
    define('HW_ANALYTICS_DEEP_DB_VERSION', '1');
}

/* --- Schema installer & shared helpers --- */

if (!function_exists('hw_analytics_deep_table')) {
    function hw_analytics_deep_table(string $suffix): string {
        global $wpdb;
        if (function_exists('hw_table_name')) {
            return (string) hw_table_name($suffix);
        }
        return ((is_object($wpdb) && isset($wpdb->prefix)) ? (string) $wpdb->prefix : 'wp_') . ltrim($suffix, '_');
    }
}

if (!function_exists('hw_analytics_deep_table_ready')) {
    function hw_analytics_deep_table_ready(string $suffix): bool {
        global $wpdb;
        $table = hw_analytics_deep_table($suffix);
        if ($table === '' || !is_object($wpdb)) {
            return false;
        }
        return function_exists('hw_table_exists')
            ? (bool) hw_table_exists($table)
            : ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
    }
}

if (!function_exists('hw_analytics_deep_now')) {
    function hw_analytics_deep_now(): string {
        return function_exists('hw_now_mysql') ? (string) hw_now_mysql() : gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('hw_analytics_deep_install')) {
    function hw_analytics_deep_install(): void {
        if (get_option('hw_analytics_deep_db_v') === HW_ANALYTICS_DEEP_DB_VERSION) {
            return;
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return;
        }
        if (defined('ABSPATH') && is_readable(ABSPATH . 'wp-admin/includes/upgrade.php')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }
        $charset = method_exists($wpdb, 'get_charset_collate') ? $wpdb->get_charset_collate() : '';
        $dropoff = hw_analytics_deep_table('hw_chapter_dropoff_buckets');
        $attr = hw_analytics_deep_table('hw_tracking_session_attribution');

        dbDelta("CREATE TABLE {$dropoff} (
            chapter_id BIGINT UNSIGNED NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL,
            bucket_idx TINYINT UNSIGNED NOT NULL,
            reach_count INT UNSIGNED NOT NULL DEFAULT 0,
            exit_count INT UNSIGNED NOT NULL DEFAULT 0,
            dwell_ms_sum BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (chapter_id, bucket_idx),
            KEY idx_story (story_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$attr} (
            session_id VARCHAR(64) NOT NULL,
            story_id BIGINT UNSIGNED NOT NULL,
            reader_key VARCHAR(191) NOT NULL,
            utm_source VARCHAR(64) NOT NULL DEFAULT '',
            utm_medium VARCHAR(64) NOT NULL DEFAULT '',
            utm_campaign VARCHAR(80) NOT NULL DEFAULT '',
            promo_campaign_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            reached_ch3 TINYINT(1) NOT NULL DEFAULT 0,
            converted_follow TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (session_id),
            KEY idx_story_src (story_id, utm_source),
            KEY idx_story_reader (story_id, reader_key),
            KEY idx_reader_key (reader_key)
        ) {$charset};");

        update_option('hw_analytics_deep_db_v', HW_ANALYTICS_DEEP_DB_VERSION, false);
    }
}

if (!function_exists('hw_analytics_deep_sanitize_attribution')) {
    /**
     * @param array<string,mixed> $raw
     * @return array{session_id:string,utm_source:string,utm_medium:string,utm_campaign:string,promo_campaign_id:int}
     */
    function hw_analytics_deep_sanitize_attribution(array $raw): array {
        $tok = static fn($v, int $max): string => substr((string) preg_replace('/[^a-z0-9._:\-\/]+/', '', strtolower(trim(sanitize_text_field((string) $v)))), 0, $max);
        return [
            'session_id' => substr((string) preg_replace('/[^A-Za-z0-9_\-:.]+/', '', trim(sanitize_text_field((string) ($raw['session_id'] ?? '')))), 0, 64),
            'utm_source' => $tok($raw['utm_source'] ?? '', 64),
            'utm_medium' => $tok($raw['utm_medium'] ?? '', 64),
            'utm_campaign' => $tok($raw['utm_campaign'] ?? '', 80),
            'promo_campaign_id' => absint($raw['promo_campaign_id'] ?? 0),
        ];
    }
}

if (!function_exists('hw_analytics_deep_is_excluded_reader')) {
    function hw_analytics_deep_is_excluded_reader(int $story_id, string $reader_key, int $user_id = 0): bool {
        if ($story_id <= 0) {
            return false;
        }
        if ($reader_key !== '' && function_exists('hw_tracking_reader_is_story_owner') && hw_tracking_reader_is_story_owner($story_id, $reader_key)) {
            return true;
        }
        $uid = $user_id > 0 ? $user_id : (preg_match('/^user_(\d+)$/', $reader_key, $m) ? (int) $m[1] : 0);
        if ($uid <= 0) {
            return false;
        }
        if (function_exists('get_post_field') && (int) get_post_field('post_author', $story_id) === $uid) {
            return true;
        }
        return function_exists('hw_story_user_role') && in_array(hw_story_user_role($story_id, $uid), ['owner', 'co_author', 'editor'], true);
    }
}

if (!function_exists('hw_analytics_deep_normalize_pct')) {
    function hw_analytics_deep_normalize_pct(float $raw): float {
        return $raw <= 0.0 ? 0.0 : max(0.0, min(100.0, round($raw <= 1.0 ? ($raw * 100.0) : $raw, 1)));
    }
}

if (!function_exists('hw_analytics_deep_median')) {
    /** @param list<int|float> $values */
    function hw_analytics_deep_median(array $values): float {
        if ($values === []) {
            return 0.0;
        }
        $nums = array_map('floatval', $values);
        sort($nums, SORT_NUMERIC);
        $n = count($nums);
        $mid = intdiv($n, 2);
        return ($n % 2) === 1 ? round($nums[$mid], 1) : round(($nums[$mid - 1] + $nums[$mid]) / 2.0, 1);
    }
}

if (!function_exists('hw_analytics_deep_story_chapters')) {
    /** @return list<int> */
    function hw_analytics_deep_story_chapters(int $story_id): array {
        $story_id = absint($story_id);
        if ($story_id <= 0) {
            return [];
        }
        if (function_exists('hw_ad_get_story_chapter_ids_ordered')) {
            return array_values(array_filter(array_map('absint', (array) hw_ad_get_story_chapter_ids_ordered($story_id))));
        }
        if (function_exists('hw_story_get_chapter_meta_rows')) {
            return array_values(array_filter(array_map(static fn($r): int => absint($r['ID'] ?? 0), (array) hw_story_get_chapter_meta_rows($story_id))));
        }
        return [];
    }
}

if (!function_exists('hw_analytics_deep_chapter_metrics')) {
    /** @return array{opens:int,completion_pct:?float,words:int} */
    function hw_analytics_deep_chapter_metrics(int $chapter_id): array {
        $opens = (int) get_post_meta($chapter_id, 'hw_chapter_unique_opens', true);
        if ($opens <= 0) {
            $opens = (int) get_post_meta($chapter_id, 'hw_chapter_unique_reader_count', true);
        }
        if ($opens <= 0) {
            $opens = (int) get_post_meta($chapter_id, 'hw_chapter_open_count', true);
        }
        $opens = max(0, $opens);
        $comp_pct = null;
        $raw_rate = get_post_meta($chapter_id, 'hw_chapter_completion_rate', true);
        if ($raw_rate !== '' && $raw_rate !== false && $raw_rate !== null && (float) $raw_rate > 0) {
            $comp_pct = hw_analytics_deep_normalize_pct((float) $raw_rate);
        } elseif ($opens > 0) {
            $comp_cnt = max(0, (int) get_post_meta($chapter_id, 'hw_chapter_completion_count', true));
            if ($comp_cnt > 0) {
                $comp_pct = min(100.0, round(($comp_cnt / $opens) * 100.0, 1));
            }
        }
        $words = max(0, (int) get_post_meta($chapter_id, 'hw_chapter_word_count', true));
        if ($words <= 0 && function_exists('hw_chapter_word_count')) {
            $words = max(0, (int) hw_chapter_word_count($chapter_id));
        }
        return ['opens' => $opens, 'completion_pct' => $comp_pct, 'words' => $words];
    }
}

if (!function_exists('hw_analytics_deep_chapter_comment_counts')) {
    /** @param list<int> $chapter_ids @return array<int,int> */
    function hw_analytics_deep_chapter_comment_counts(array $chapter_ids): array {
        global $wpdb;
        if ($chapter_ids === [] || !is_object($wpdb) || !hw_analytics_deep_table_ready('hw_chapter_comments')) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($chapter_ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic %d IN-list from absint IDs
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT chapter_id, COUNT(*) AS cnt FROM %i WHERE status = 'approved' AND chapter_id IN ({$ph}) GROUP BY chapter_id",
            array_merge([hw_analytics_deep_table('hw_chapter_comments')], $chapter_ids)
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $out = [];
        foreach ($rows as $row) {
            $out[absint($row['chapter_id'] ?? 0)] = max(0, (int) ($row['cnt'] ?? 0));
        }
        return $out;
    }
}

/* --- Ingestion & conversion hooks --- */

if (!function_exists('hw_analytics_deep_record_dropoff')) {
    /** @param array<string,mixed> $attr_raw */
    function hw_analytics_deep_record_dropoff(int $story_id, int $chapter_id, int $max_bucket, int $exit_bucket, int $dwell_ms, string $reader_key = '', array $attr_raw = []): array {
        global $wpdb;
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);
        $exit_bucket = max(0, min(9, $exit_bucket));
        $max_bucket = max($exit_bucket, min(9, $max_bucket));
        $dwell_ms = max(0, min(300000, $dwell_ms));
        if ($story_id <= 0 || $chapter_id <= 0 || !is_object($wpdb)) {
            return ['recorded' => false, 'max_bucket' => $max_bucket, 'exit_bucket' => $exit_bucket, 'dwell_ms' => $dwell_ms, 'attributed' => false];
        }

        $now = hw_analytics_deep_now();
        $recorded = false;
        if (hw_analytics_deep_table_ready('hw_chapter_dropoff_buckets')) {
            $tuples = [];
            $params = [hw_analytics_deep_table('hw_chapter_dropoff_buckets')];
            for ($b = 0; $b <= $max_bucket; $b++) {
                $tuples[] = '(%d, %d, %d, 1, %d, %d, %s)';
                $is_exit = ($b === $exit_bucket);
                array_push($params, $chapter_id, $story_id, $b, $is_exit ? 1 : 0, $is_exit ? $dwell_ms : 0, $now);
            }
            $vals = implode(', ', $tuples);
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fixed tuple placeholders bound via $params
            $wpdb->query($wpdb->prepare(
                "INSERT INTO %i (chapter_id, story_id, bucket_idx, reach_count, exit_count, dwell_ms_sum, updated_at) VALUES {$vals}
                 ON DUPLICATE KEY UPDATE reach_count = reach_count + VALUES(reach_count), exit_count = exit_count + VALUES(exit_count), dwell_ms_sum = dwell_ms_sum + VALUES(dwell_ms_sum), updated_at = VALUES(updated_at)",
                $params
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $recorded = true;
        }

        $attributed = false;
        $attr = hw_analytics_deep_sanitize_attribution($attr_raw);
        $reader_key = sanitize_text_field($reader_key);
        if ($attr['session_id'] !== '' && $reader_key !== '' && ($attr['utm_source'] !== '' || $attr['promo_campaign_id'] > 0) && hw_analytics_deep_table_ready('hw_tracking_session_attribution')) {
            $wpdb->query($wpdb->prepare(
                'INSERT IGNORE INTO %i (session_id, story_id, reader_key, utm_source, utm_medium, utm_campaign, promo_campaign_id, reached_ch3, converted_follow, created_at) VALUES (%s, %d, %s, %s, %s, %s, %d, 0, 0, %s)',
                hw_analytics_deep_table('hw_tracking_session_attribution'),
                $attr['session_id'], $story_id, $reader_key, $attr['utm_source'], $attr['utm_medium'], $attr['utm_campaign'], $attr['promo_campaign_id'], $now
            ));
            $attributed = true;
        }
        return ['recorded' => $recorded, 'max_bucket' => $max_bucket, 'exit_bucket' => $exit_bucket, 'dwell_ms' => $dwell_ms, 'attributed' => $attributed];
    }
}

if (!function_exists('hw_ajax_track_chapter_dropoff')) {
    function hw_ajax_track_chapter_dropoff(): void {
        check_ajax_referer('hw_story_nonce', 'nonce');
        $chapter_id = isset($_POST['chapter_id']) ? absint($_POST['chapter_id']) : 0;
        $story_id = isset($_POST['story_id']) ? absint($_POST['story_id']) : 0;
        if ($chapter_id <= 0 || (function_exists('get_post_type') && get_post_type($chapter_id) !== 'chapter')) {
            wp_send_json_error(['message' => 'Invalid chapter.'], 400);
        }
        if (function_exists('hw_chapter_get_story_id')) {
            $resolved = absint(hw_chapter_get_story_id($chapter_id));
            if ($resolved > 0) {
                $story_id = $resolved;
            }
        }
        if ($story_id <= 0) {
            wp_send_json_error(['message' => 'Invalid story.'], 400);
        }
        $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $rk = function_exists('hw_tracking_reader_key') ? sanitize_text_field((string) hw_tracking_reader_key()) : ($uid > 0 ? 'user_' . $uid : '');
        if (hw_analytics_deep_is_excluded_reader($story_id, $rk, $uid)) {
            wp_send_json_success(['counted' => false, 'excluded' => 'owner']);
        }
        $max_b = isset($_POST['max_bucket']) ? (int) $_POST['max_bucket'] : 0;
        $exit_b = isset($_POST['exit_bucket']) ? (int) $_POST['exit_bucket'] : $max_b;
        $dwell = isset($_POST['dwell_ms']) ? (int) $_POST['dwell_ms'] : 0;
        $attr_raw = [
            'session_id' => isset($_POST['session_id']) ? sanitize_text_field(wp_unslash((string) $_POST['session_id'])) : '',
            'utm_source' => isset($_POST['utm_source']) ? sanitize_text_field(wp_unslash((string) $_POST['utm_source'])) : '',
            'utm_medium' => isset($_POST['utm_medium']) ? sanitize_text_field(wp_unslash((string) $_POST['utm_medium'])) : '',
            'utm_campaign' => isset($_POST['utm_campaign']) ? sanitize_text_field(wp_unslash((string) $_POST['utm_campaign'])) : '',
            'promo_campaign_id' => isset($_POST['promo_campaign_id']) ? absint($_POST['promo_campaign_id']) : 0,
        ];
        $res = hw_analytics_deep_record_dropoff($story_id, $chapter_id, $max_b, $exit_b, $dwell, $rk, $attr_raw);
        wp_send_json_success(['counted' => $res['recorded'], 'attributed' => $res['attributed'], 'max_bucket' => $res['max_bucket'], 'exit_bucket' => $res['exit_bucket']]);
    }
}
add_action('wp_ajax_hw_track_chapter_dropoff', 'hw_ajax_track_chapter_dropoff');
add_action('wp_ajax_nopriv_hw_track_chapter_dropoff', 'hw_ajax_track_chapter_dropoff');

if (!function_exists('hw_analytics_deep_on_chapter_completed')) {
    function hw_analytics_deep_on_chapter_completed($story_id, $chapter_id, $reader_key, $is_new = true): void {
        global $wpdb;
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);
        $reader_key = sanitize_text_field((string) $reader_key);
        if ($story_id <= 0 || $chapter_id <= 0 || $reader_key === '' || !is_object($wpdb)) {
            return;
        }
        $order = function_exists('hw_tracking_chapter_order') ? (int) hw_tracking_chapter_order($chapter_id, $story_id) : (int) get_post_meta($chapter_id, 'chapter_number', true);
        if ($order < 3 || !hw_analytics_deep_table_ready('hw_tracking_session_attribution')) {
            return;
        }
        $wpdb->query($wpdb->prepare('UPDATE %i SET reached_ch3 = 1 WHERE story_id = %d AND reader_key = %s AND reached_ch3 = 0', hw_analytics_deep_table('hw_tracking_session_attribution'), $story_id, $reader_key));
    }
}
add_action('hw_tracking_chapter_completed', 'hw_analytics_deep_on_chapter_completed', 20, 4);

if (!function_exists('hw_analytics_deep_on_interaction_event')) {
    function hw_analytics_deep_on_interaction_event($story_id, $type, $action = 'added', $interaction_id = 0): void {
        global $wpdb;
        $story_id = absint($story_id);
        if ($story_id <= 0 || sanitize_key((string) $type) !== 'follow' || sanitize_key((string) $action) !== 'added' || !is_object($wpdb) || !hw_analytics_deep_table_ready('hw_tracking_session_attribution')) {
            return;
        }
        $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $rk = function_exists('hw_tracking_reader_key') ? sanitize_text_field((string) hw_tracking_reader_key()) : ($uid > 0 ? 'user_' . $uid : '');
        if ($rk === '') {
            return;
        }
        $wpdb->query($wpdb->prepare('UPDATE %i SET converted_follow = 1 WHERE story_id = %d AND reader_key = %s AND converted_follow = 0', hw_analytics_deep_table('hw_tracking_session_attribution'), $story_id, $rk));
    }
}
add_action('hw_interaction_event', 'hw_analytics_deep_on_interaction_event', 20, 4);

/* --- Six deep analytics read helpers --- */

if (!function_exists('hw_ad_deep_build_dropoff_buckets')) {
    /** @param list<array<string,mixed>> $rows */
    function hw_ad_deep_build_dropoff_buckets(array $rows, int $min_exits = 10): array {
        $min_exits = max(1, $min_exits);
        $by_idx = [];
        foreach ($rows as $r) {
            $idx = (int) ($r['bucket_idx'] ?? -1);
            if ($idx >= 0 && $idx <= 9) {
                $by_idx[$idx] = ['reach' => max(0, (int) ($r['reach_count'] ?? 0)), 'exits' => max(0, (int) ($r['exit_count'] ?? 0)), 'dwell_ms' => max(0, (int) ($r['dwell_ms_sum'] ?? 0))];
            }
        }
        $total_exits = array_sum(array_map(static fn($v): int => (int) $v['exits'], $by_idx));
        $buckets = [];
        $peak_bucket = null;
        $peak_exits = -1;
        for ($i = 0; $i <= 9; $i++) {
            $reach = (int) ($by_idx[$i]['reach'] ?? 0);
            $exits = (int) ($by_idx[$i]['exits'] ?? 0);
            $dwell = (int) ($by_idx[$i]['dwell_ms'] ?? 0);
            if ($exits > $peak_exits) {
                $peak_exits = $exits;
                $peak_bucket = $i;
            }
            $buckets[] = ['bucket_idx' => $i, 'label' => ($i * 10) . '–' . (($i + 1) * 10) . '%', 'reach' => $reach, 'exits' => $exits, 'exit_pct' => $total_exits > 0 ? round(($exits / $total_exits) * 100.0, 1) : 0.0, 'avg_dwell_s' => $exits > 0 ? round(($dwell / $exits) / 1000.0, 1) : 0.0];
        }
        $available = $total_exits >= $min_exits;
        return ['available' => $available, 'reason' => $available ? '' : 'low_sample', 'min_sample' => $min_exits, 'total_exits' => $total_exits, 'peak_bucket' => $available ? $peak_bucket : null, 'buckets' => $buckets];
    }
}

if (!function_exists('hw_ad_deep_chapter_dropoff')) {
    function hw_ad_deep_chapter_dropoff(int $story_id, int $chapter_id = 0): array {
        global $wpdb;
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);
        if ($story_id <= 0 || !is_object($wpdb) || !hw_analytics_deep_table_ready('hw_chapter_dropoff_buckets')) {
            return array_merge(hw_ad_deep_build_dropoff_buckets([], 10), ['story_id' => $story_id, 'chapter_id' => $chapter_id]);
        }
        $table = hw_analytics_deep_table('hw_chapter_dropoff_buckets');
        $rows = $chapter_id > 0
            ? (array) $wpdb->get_results($wpdb->prepare('SELECT bucket_idx, reach_count, exit_count, dwell_ms_sum FROM %i WHERE story_id = %d AND chapter_id = %d ORDER BY bucket_idx ASC', $table, $story_id, $chapter_id), ARRAY_A)
            : (array) $wpdb->get_results($wpdb->prepare('SELECT bucket_idx, SUM(reach_count) AS reach_count, SUM(exit_count) AS exit_count, SUM(dwell_ms_sum) AS dwell_ms_sum FROM %i WHERE story_id = %d GROUP BY bucket_idx ORDER BY bucket_idx ASC', $table, $story_id), ARRAY_A);
        return array_merge(hw_ad_deep_build_dropoff_buckets($rows, 10), ['story_id' => $story_id, 'chapter_id' => $chapter_id]);
    }
}

if (!function_exists('hw_ad_deep_arc_rollup')) {
    function hw_ad_deep_arc_rollup(int $story_id): array {
        $chapter_ids = hw_analytics_deep_story_chapters(absint($story_id));
        if ($chapter_ids === []) {
            return ['available' => false, 'reason' => 'no_chapters', 'arcs' => [], 'length_bands' => [], 'cadence_note' => null];
        }
        $comments_map = hw_analytics_deep_chapter_comment_counts($chapter_ids);
        $chapters = [];
        $total_opens = 0;
        foreach ($chapter_ids as $cid) {
            $m = hw_analytics_deep_chapter_metrics($cid);
            $total_opens += $m['opens'];
            $chapters[] = [
                'id' => $cid,
                'volume_id' => function_exists('hw_story_chapter_volume_id') ? absint(hw_story_chapter_volume_id($cid)) : absint(get_post_meta($cid, 'chapter_volume_id', true)),
                'arc_id' => function_exists('hw_story_chapter_arc_id') ? absint(hw_story_chapter_arc_id($cid)) : absint(get_post_meta($cid, 'chapter_arc_id', true)),
                'opens' => $m['opens'], 'completion_pct' => $m['completion_pct'], 'words' => $m['words'],
                'comments' => (int) ($comments_map[$cid] ?? 0),
                'pub_ts' => function_exists('get_post_time') ? (int) get_post_time('U', true, $cid) : 0,
                'continue_pct' => null,
            ];
        }
        $count = count($chapters);
        for ($i = 0; $i < $count - 1; $i++) {
            if ($chapters[$i]['opens'] > 0 && $chapters[$i + 1]['opens'] > 0) {
                $chapters[$i]['continue_pct'] = min(100.0, round(($chapters[$i + 1]['opens'] / $chapters[$i]['opens']) * 100.0, 1));
            }
        }
        $arc_groups = [];
        $bands = ['under_1500' => ['label' => '<1.5k', 'items' => []], '1500_2500' => ['label' => '1.5–2.5k', 'items' => []], '2500_4000' => ['label' => '2.5–4k', 'items' => []], 'over_4000' => ['label' => '4k+', 'items' => []]];
        foreach ($chapters as $ch) {
            $gkey = $ch['volume_id'] . ':' . $ch['arc_id'];
            if (!isset($arc_groups[$gkey])) {
                $label = $ch['arc_id'] > 0
                    ? (string) (get_the_title($ch['arc_id']) ?: sprintf(__('Arc #%d', 'default'), $ch['arc_id']))
                    : ($ch['volume_id'] > 0 ? (string) (get_the_title($ch['volume_id']) ?: sprintf(__('Volume #%d', 'default'), $ch['volume_id'])) : __('Unassigned', 'default'));
                $arc_groups[$gkey] = ['key' => $gkey, 'volume_id' => $ch['volume_id'], 'arc_id' => $ch['arc_id'], 'label' => $label, 'items' => []];
            }
            $arc_groups[$gkey]['items'][] = $ch;
            if ($ch['words'] > 0) {
                $bkey = $ch['words'] < 1500 ? 'under_1500' : ($ch['words'] < 2500 ? '1500_2500' : ($ch['words'] < 4000 ? '2500_4000' : 'over_4000'));
                $bands[$bkey]['items'][] = $ch;
            }
        }
        $summarize = static function (array $items): array {
            $n = count($items);
            if ($n === 0) {
                return ['chapters' => 0, 'avg_opens' => 0.0, 'avg_completion_pct' => null, 'avg_continue_pct' => null, 'comments_per_chapter' => 0.0];
            }
            $comps = array_values(array_filter(array_column($items, 'completion_pct'), static fn($v): bool => $v !== null));
            $conts = array_values(array_filter(array_column($items, 'continue_pct'), static fn($v): bool => $v !== null));
            return ['chapters' => $n, 'avg_opens' => round(array_sum(array_column($items, 'opens')) / $n, 1), 'avg_completion_pct' => $comps !== [] ? round(array_sum($comps) / count($comps), 1) : null, 'avg_continue_pct' => $conts !== [] ? round(array_sum($conts) / count($conts), 1) : null, 'comments_per_chapter' => round(array_sum(array_column($items, 'comments')) / $n, 2)];
        };
        $arcs = [];
        foreach ($arc_groups as $grp) {
            $arcs[] = array_merge(['key' => $grp['key'], 'volume_id' => $grp['volume_id'], 'arc_id' => $grp['arc_id'], 'label' => $grp['label']], $summarize($grp['items']));
        }
        $length_bands = [];
        foreach ($bands as $bkey => $bdef) {
            $s = $summarize($bdef['items']);
            $length_bands[] = ['key' => $bkey, 'label' => $bdef['label'], 'chapters' => $s['chapters'], 'avg_opens' => $s['avg_opens'], 'avg_completion_pct' => $s['avg_completion_pct'], 'comments_per_chapter' => $s['comments_per_chapter']];
        }
        $cadence_note = null;
        $timed = array_values(array_filter($chapters, static fn(array $c): bool => $c['pub_ts'] > 0));
        if (count($timed) >= 3) {
            usort($timed, static fn(array $a, array $b): int => $a['pub_ts'] <=> $b['pub_ts']);
            $gaps = [];
            for ($i = 1, $tc = count($timed); $i < $tc; $i++) {
                $gaps[] = max(0.0, ($timed[$i]['pub_ts'] - $timed[$i - 1]['pub_ts']) / 86400.0);
            }
            $avg_gap = round(array_sum($gaps) / count($gaps), 1);
            $all_comps = array_values(array_filter(array_column($timed, 'completion_pct'), static fn($v): bool => $v !== null));
            $avg_comp = $all_comps !== [] ? round(array_sum($all_comps) / count($all_comps), 1) : null;
            $cadence_note = ['avg_gap_days' => $avg_gap, 'avg_completion_pct' => $avg_comp, 'summary' => $avg_comp !== null ? sprintf('Avg %.1f days between releases · %.1f%% avg completion', $avg_gap, $avg_comp) : sprintf('Avg %.1f days between releases', $avg_gap)];
        }
        $available = ($count >= 2 && $total_opens >= 10);
        return ['available' => $available, 'reason' => $available ? '' : 'low_sample', 'arcs' => $arcs, 'length_bands' => $length_bands, 'cadence_note' => $cadence_note];
    }
}

if (!function_exists('hw_ad_deep_release_velocity')) {
    function hw_ad_deep_release_velocity(int $story_id): array {
        global $wpdb;
        $story_id = absint($story_id);
        $chapter_ids = hw_analytics_deep_story_chapters($story_id);
        $empty = static fn(int $n): array => ['available' => false, 'reason' => 'low_sample', 'min_chapters' => 5, 'chapters_evaluated' => $n, 'best_weekday' => null, 'best_window_label' => null, 'weekday_series' => []];
        if (count($chapter_ids) < 5 || !is_object($wpdb) || !hw_analytics_deep_table_ready('hw_tracking_events')) {
            return $empty(count($chapter_ids));
        }
        $pub_map = [];
        foreach ($chapter_ids as $cid) {
            $ts = function_exists('get_post_time') ? (int) get_post_time('U', true, $cid) : 0;
            if ($ts > 0) {
                $pub_map[$cid] = $ts;
            }
        }
        if (count($pub_map) < 5) {
            return $empty(count($pub_map));
        }
        $eval_ids = array_keys($pub_map);
        $ph = implode(',', array_fill(0, count($eval_ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic %d IN-list from absint IDs
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT chapter_id, reader_key, MIN(created_at) AS first_open FROM %i WHERE story_id = %d AND event_type = 'open' AND chapter_id IN ({$ph}) GROUP BY chapter_id, reader_key",
            array_merge([hw_analytics_deep_table('hw_tracking_events'), $story_id], $eval_ids)
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        $c24 = array_fill_keys($eval_ids, 0);
        $c72 = array_fill_keys($eval_ids, 0);
        foreach ($rows as $r) {
            $cid = absint($r['chapter_id'] ?? 0);
            $open_ts = isset($pub_map[$cid]) ? strtotime((string) ($r['first_open'] ?? '') . ' UTC') : false;
            if ($open_ts === false) {
                continue;
            }
            $delta = $open_ts - $pub_map[$cid];
            if ($delta >= -300 && $delta <= 259200) {
                $c72[$cid]++;
                if ($delta <= 86400) {
                    $c24[$cid]++;
                }
            }
        }

        $tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $days_order = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $by_day = array_fill_keys($days_order, ['v24' => [], 'v72' => []]);
        $by_block = [];
        $total_72h = 0;
        foreach ($pub_map as $cid => $ts) {
            $dt = (new DateTimeImmutable('@' . $ts))->setTimezone($tz);
            $wday = $dt->format('D');
            $blk = intdiv((int) $dt->format('G'), 3) * 3;
            $label = sprintf('%02d:00–%02d:00', $blk, $blk + 3);
            $total_72h += $c72[$cid];
            if (isset($by_day[$wday])) {
                $by_day[$wday]['v24'][] = $c24[$cid];
                $by_day[$wday]['v72'][] = $c72[$cid];
            }
            $by_block[$label][] = $c24[$cid];
        }
        if ($total_72h <= 0) {
            return $empty(count($pub_map));
        }

        $series = [];
        $best_day = null;
        $best_day_score = -1.0;
        foreach ($days_order as $d) {
            $n = count($by_day[$d]['v24']);
            $m24 = $n > 0 ? hw_analytics_deep_median($by_day[$d]['v24']) : 0.0;
            $m72 = $n > 0 ? hw_analytics_deep_median($by_day[$d]['v72']) : 0.0;
            $series[] = ['weekday' => $d, 'chapters' => $n, 'median_24h' => $m24, 'median_72h' => $m72];
            if ($n > 0 && $m72 > $best_day_score) {
                $best_day_score = $m72;
                $best_day = $d;
            }
        }
        $best_win = null;
        $best_win_score = -1.0;
        foreach ($by_block as $label => $vals) {
            $med = hw_analytics_deep_median($vals);
            if ($med > $best_win_score) {
                $best_win_score = $med;
                $best_win = $label;
            }
        }
        return ['available' => true, 'reason' => '', 'min_chapters' => 5, 'chapters_evaluated' => count($pub_map), 'best_weekday' => $best_day, 'best_window_label' => $best_win, 'weekday_series' => $series];
    }
}

if (!function_exists('hw_ad_deep_binge_and_silent')) {
    function hw_ad_deep_binge_and_silent(int $story_id): array {
        global $wpdb;
        $story_id = absint($story_id);
        $out = ['available' => false, 'reason' => 'low_sample', 'binge_sessions' => 0, 'binge_readers' => 0, 'binge_eligible' => 0, 'binge_returned' => 0, 'binge_to_wait_pct' => null, 'binge_available' => false, 'silent_loyalists' => 0, 'loyal_readers_total' => 0];
        if ($story_id <= 0 || !is_object($wpdb)) {
            return $out;
        }
        $chapter_ids = hw_analytics_deep_story_chapters($story_id);
        $pub_times = array_values(array_filter(array_map(static fn($cid): int => function_exists('get_post_time') ? (int) get_post_time('U', true, $cid) : 0, $chapter_ids)));
        sort($pub_times, SORT_NUMERIC);

        if (hw_analytics_deep_table_ready('hw_tracking_sessions')) {
            $b_rows = (array) $wpdb->get_results($wpdb->prepare('SELECT reader_key, COUNT(*) AS sess_cnt, MIN(last_activity_at) AS first_binge_at FROM %i WHERE story_id = %d AND chapters_opened >= 5 GROUP BY reader_key', hw_analytics_deep_table('hw_tracking_sessions'), $story_id), ARRAY_A);
            $out['binge_readers'] = count($b_rows);
            $next_pub = [];
            foreach ($b_rows as $r) {
                $out['binge_sessions'] += max(1, (int) ($r['sess_cnt'] ?? 1));
                $rk = (string) ($r['reader_key'] ?? '');
                $bts = strtotime((string) ($r['first_binge_at'] ?? '') . ' UTC');
                if ($rk === '' || $bts === false) {
                    continue;
                }
                foreach ($pub_times as $pts) {
                    if ($pts > $bts) {
                        $next_pub[$rk] = $pts;
                        break;
                    }
                }
            }
            $out['binge_eligible'] = count($next_pub);
            if ($out['binge_eligible'] >= 5 && hw_analytics_deep_table_ready('hw_tracking_events')) {
                $rkeys = array_keys($next_pub);
                $ph = implode(',', array_fill(0, count($rkeys), '%s'));
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dynamic %s IN-list
                $ev_rows = (array) $wpdb->get_results($wpdb->prepare(
                    "SELECT reader_key, created_at FROM %i WHERE story_id = %d AND event_type = 'open' AND created_at >= %s AND reader_key IN ({$ph})",
                    array_merge([hw_analytics_deep_table('hw_tracking_events'), $story_id, gmdate('Y-m-d H:i:s', min($next_pub))], $rkeys)
                ), ARRAY_A);
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                $returned = [];
                foreach ($ev_rows as $ev) {
                    $rk = (string) ($ev['reader_key'] ?? '');
                    if (!isset($next_pub[$rk]) || isset($returned[$rk])) {
                        continue;
                    }
                    $ets = strtotime((string) ($ev['created_at'] ?? '') . ' UTC');
                    if ($ets !== false && $ets >= $next_pub[$rk] && $ets <= ($next_pub[$rk] + 14 * 86400)) {
                        $returned[$rk] = true;
                    }
                }
                $out['binge_returned'] = count($returned);
                $out['binge_to_wait_pct'] = round(($out['binge_returned'] / $out['binge_eligible']) * 100.0, 1);
                $out['binge_available'] = true;
            }
        }

        if ($chapter_ids !== [] && hw_analytics_deep_table_ready('hw_tracking_state')) {
            $threshold = max(1, (int) ceil(count($chapter_ids) * 0.8));
            $loyal = array_map('strval', (array) $wpdb->get_col($wpdb->prepare('SELECT reader_key FROM %i WHERE story_id = %d AND completed = 1 GROUP BY reader_key HAVING COUNT(DISTINCT chapter_id) >= %d', hw_analytics_deep_table('hw_tracking_state'), $story_id, $threshold)));
            $out['loyal_readers_total'] = count($loyal);
            if ($loyal !== []) {
                $vocal = [];
                foreach (['hw_chapter_comments', 'hw_story_reviews'] as $vt) {
                    if (hw_analytics_deep_table_ready($vt)) {
                        foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT DISTINCT reader_key FROM %i WHERE story_id = %d', hw_analytics_deep_table($vt), $story_id)) as $vk) {
                            $vocal[(string) $vk] = true;
                        }
                    }
                }
                foreach ($loyal as $lk) {
                    if (!isset($vocal[$lk])) {
                        $out['silent_loyalists']++;
                    }
                }
            }
        }

        $out['available'] = $out['binge_available'] || $out['loyal_readers_total'] > 0;
        $out['reason'] = $out['available'] ? '' : 'low_sample';
        return $out;
    }
}

if (!function_exists('hw_ad_deep_attribution_funnel')) {
    function hw_ad_deep_attribution_funnel(int $story_id, int $days = 30): array {
        global $wpdb;
        $story_id = absint($story_id);
        $days = max(0, $days);
        $empty = ['available' => false, 'reason' => 'low_sample', 'min_sessions' => 5, 'days' => $days, 'total_sessions' => 0, 'sources' => []];
        if ($story_id <= 0 || !is_object($wpdb) || !hw_analytics_deep_table_ready('hw_tracking_session_attribution')) {
            return $empty;
        }
        $params = [hw_analytics_deep_table('hw_tracking_session_attribution'), $story_id];
        $where_time = '';
        if ($days > 0) {
            $where_time = ' AND created_at >= %s';
            $params[] = gmdate('Y-m-d H:i:s', time() - ($days * 86400));
        }
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- optional static time clause bound via $params
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT CASE WHEN utm_source <> '' THEN utm_source WHEN promo_campaign_id > 0 THEN CONCAT('promo:', promo_campaign_id) ELSE 'direct' END AS source_key,
                    COUNT(*) AS sessions, SUM(CASE WHEN reached_ch3 = 1 THEN 1 ELSE 0 END) AS ch3_count, SUM(CASE WHEN converted_follow = 1 THEN 1 ELSE 0 END) AS follow_count
             FROM %i WHERE story_id = %d{$where_time} GROUP BY source_key ORDER BY sessions DESC",
            $params
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        $total = 0;
        $sources = [];
        foreach ($rows as $r) {
            $sess = max(0, (int) ($r['sessions'] ?? 0));
            if ($sess <= 0) {
                continue;
            }
            $ch3 = max(0, (int) ($r['ch3_count'] ?? 0));
            $fol = max(0, (int) ($r['follow_count'] ?? 0));
            $total += $sess;
            $sources[] = ['source' => sanitize_text_field((string) ($r['source_key'] ?? 'direct')), 'sessions' => $sess, 'ch3_count' => $ch3, 'ch3_rate' => round(($ch3 / $sess) * 100.0, 1), 'follow_count' => $fol, 'follow_rate' => round(($fol / $sess) * 100.0, 1)];
        }
        $available = $total >= 5;
        return ['available' => $available, 'reason' => $available ? '' : 'low_sample', 'min_sessions' => 5, 'days' => $days, 'total_sessions' => $total, 'sources' => $sources];
    }
}

if (!function_exists('hw_ad_deep_entity_engagement')) {
    function hw_ad_deep_entity_engagement(int $story_id): array {
        global $wpdb;
        $story_id = absint($story_id);
        $empty = ['available' => false, 'reason' => 'low_sample', 'min_chapters' => 3, 'min_opens' => 10, 'entities' => []];
        if ($story_id <= 0 || !is_object($wpdb) || !hw_analytics_deep_table_ready('hw_story_manager_links') || !hw_analytics_deep_table_ready('hw_story_manager_entities')) {
            return $empty;
        }
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT e.id AS entity_id, e.name, e.entity_type, l.from_id AS chapter_id FROM %i l INNER JOIN %i e ON e.id = l.to_id AND e.story_id = l.story_id WHERE l.story_id = %d AND l.from_kind = 'chapter' AND l.to_kind = 'entity'",
            hw_analytics_deep_table('hw_story_manager_links'),
            hw_analytics_deep_table('hw_story_manager_entities'),
            $story_id
        ), ARRAY_A);
        if ($rows === []) {
            return $empty;
        }
        $all_cids = [];
        $grouped = [];
        foreach ($rows as $r) {
            $eid = absint($r['entity_id'] ?? 0);
            $cid = absint($r['chapter_id'] ?? 0);
            if ($eid <= 0 || $cid <= 0) {
                continue;
            }
            $all_cids[$cid] = $cid;
            $grouped[$eid] ??= ['entity_id' => $eid, 'name' => sanitize_text_field((string) ($r['name'] ?? '')), 'entity_type' => sanitize_key((string) ($r['entity_type'] ?? '')), 'chapters' => []];
            $grouped[$eid]['chapters'][$cid] = $cid;
        }
        $comments_map = hw_analytics_deep_chapter_comment_counts(array_values($all_cids));
        $metrics = [];
        foreach ($all_cids as $cid) {
            $metrics[$cid] = hw_analytics_deep_chapter_metrics($cid);
        }
        $entities = [];
        foreach ($grouped as $g) {
            $qual = [];
            foreach ($g['chapters'] as $cid) {
                $m = $metrics[$cid] ?? ['opens' => 0, 'completion_pct' => null];
                if ($m['opens'] >= 10) {
                    $qual[] = ['opens' => $m['opens'], 'completion_pct' => $m['completion_pct'], 'comments' => (int) ($comments_map[$cid] ?? 0)];
                }
            }
            if (count($qual) < 3) {
                continue;
            }
            $n = count($qual);
            $comps = array_values(array_filter(array_column($qual, 'completion_pct'), static fn($v): bool => $v !== null));
            $entities[] = ['entity_id' => $g['entity_id'], 'name' => $g['name'], 'entity_type' => $g['entity_type'], 'chapters' => $n, 'avg_opens' => round(array_sum(array_column($qual, 'opens')) / $n, 1), 'avg_completion_pct' => $comps !== [] ? round(array_sum($comps) / count($comps), 1) : null, 'avg_comments' => round(array_sum(array_column($qual, 'comments')) / $n, 2)];
        }
        usort($entities, static fn(array $a, array $b): int => ((float) ($b['avg_completion_pct'] ?? -1.0) <=> (float) ($a['avg_completion_pct'] ?? -1.0)) ?: ($b['avg_opens'] <=> $a['avg_opens']));
        $available = $entities !== [];
        return ['available' => $available, 'reason' => $available ? '' : 'low_sample', 'min_chapters' => 3, 'min_opens' => 10, 'entities' => $entities];
    }
}
