<?php
/**
 * Performance contracts: snapshot/cron health, query budgets (SAVEQUERIES), index sanity, hot-path heuristics.
 */
function hw_infra_run_perf(HwInfra_Report $report, array $opts = []): HwInfra_Report {
    $theme = HwInfra_Bootstrap::themeDir();

    // Hot-path heuristic: posts_per_page => -1 on theme PHP (candidates)
    $hot = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($theme . DIRECTORY_SEPARATOR . 'PHP'));
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        if (str_contains($file->getFilename(), '.wpcode-snippet.')) {
            continue;
        }
        $src = (string) file_get_contents($file->getPathname());
        if (preg_match('/posts_per_page\s*=>\s*-1/', $src) && preg_match('/post_type\s*=>\s*[\'"]story[\'"]/', $src)) {
            $rel = str_replace($theme . DIRECTORY_SEPARATOR, '', $file->getPathname());
            // Snapshot builders / repair / admin tools are expected; flag others as candidates.
            if (!preg_match('/snapshot|repair|admin|recalc|integrity|metrics|ranking|tools/i', $rel . $src)) {
                $hot[] = $rel;
            }
        }
    }
    $report->addCheck(
        'hot_path_full_story_queries',
        count($hot) > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS,
        count($hot) > 0 ? 'candidates: ' . implode(', ', array_slice($hot, 0, 8)) : 'no unexpected full-catalog story queries flagged'
    );

    if (!HwInfra_Bootstrap::loadWordPress()) {
        $report->addCheck('snapshots', HwInfra_Status::SKIP, 'requires WordPress');
        $report->addCheck('cron', HwInfra_Status::SKIP, 'requires WordPress');
        $report->addCheck('indexes', HwInfra_Status::SKIP, 'requires WordPress');
        $report->addCheck('query_budget', HwInfra_Status::SKIP, 'requires WordPress');
        return $report;
    }

    // Snapshot freshness. Thresholds and wording live in HwInfra_SnapshotState
    // so this probe and the health probe cannot disagree about whether a
    // snapshot is stale; the health probe additionally raises findings.
    foreach (HwInfra_SnapshotState::targets() as $label => $target) {
        $state = HwInfra_SnapshotState::inspect($target);
        $report->addCheck("snapshot_{$label}", $state['status'], $state['message'], [
            'age_seconds' => $state['age'],
            'rebuild_interval' => $state['interval'],
        ]);
    }

    // Cron
    $schedules = wp_get_schedules();
    $has_fifteen = isset($schedules['fifteen_minutes']);
    $report->addCheck('cron_fifteen_minutes', $has_fifteen ? HwInfra_Status::PASS : HwInfra_Status::FAIL, $has_fifteen ? 'registered' : 'missing schedule');

    $home_hook = defined('HW_HOME_SNAPSHOT_CRON_HOOK') ? HW_HOME_SNAPSHOT_CRON_HOOK : 'hw_home_rebuild_snapshot_event';
    $col_hook = defined('HW_COLLECTIONS_SNAPSHOT_CRON_HOOK') ? HW_COLLECTIONS_SNAPSHOT_CRON_HOOK : 'hw_collections_rebuild_snapshot_event';
    foreach (['home' => $home_hook, 'collections' => $col_hook] as $label => $hook) {
        $next = wp_next_scheduled($hook);
        $report->addCheck(
            "cron_{$label}",
            $next ? HwInfra_Status::PASS : HwInfra_Status::WARNING,
            $next ? 'next ' . gmdate('c', $next) : 'not scheduled'
        );
    }

    // Host cron posture: DISABLE_WP_CRON true is good only if an external ping exists (cannot verify here).
    $disable_wp_cron = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
    $report->addCheck(
        'cron_host_mode',
        HwInfra_Status::PASS,
        $disable_wp_cron
            ? 'DISABLE_WP_CRON=true — ensure system cron hits wp-cron.php (see docs/ops-runbook.md)'
            : 'WP-Cron on request — fine for busy sites; use system cron on quiet/XAMPP (docs/ops-runbook.md)'
    );

    // Index sanity (expected indexes from schema docs — propose only)
    global $wpdb;
    $expected = [
        'hw_reader_interactions' => ['uniq', 'story', 'reader'],
        'hw_tracking_marks' => ['uniq_mark', 'idx_story_mark'],
        'hw_tracking_events' => ['story_id', 'event_type'],
    ];
    $missing_idx = 0;
    if (function_exists('hw_table_name')) {
        foreach ($expected as $suffix => $_hints) {
            $tbl = function_exists('hw_tracking_table') && str_starts_with($suffix, 'hw_tracking_')
                ? hw_tracking_table($suffix)
                : hw_table_name($suffix);
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tbl)) !== $tbl) {
                continue;
            }
            $indexes = $wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i', $tbl), ARRAY_A) ?: [];
            if (count($indexes) < 2) {
                $missing_idx++;
                $report->addFinding(HwInfra_Status::WARNING, "Sparse indexes on {$suffix}", 'review docs/database-schema.md — no auto-ALTER');
            }
        }
    }
    $report->addCheck('indexes', $missing_idx > 0 ? HwInfra_Status::WARNING : HwInfra_Status::PASS, $missing_idx > 0 ? "{$missing_idx} tables need review" : 'basic index presence OK');

    // Query budget probe: render shortcodes in isolation
    $baseline_path = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'baselines' . DIRECTORY_SEPARATOR . 'query-budgets.json';
    $baseline = is_readable($baseline_path) ? json_decode((string) file_get_contents($baseline_path), true) : [];
    if (!is_array($baseline)) {
        $baseline = [];
    }

    if (!defined('SAVEQUERIES')) {
        // Too late to define for WP core, but $wpdb->queries may still populate if already on.
    }
    global $wpdb;
    $wpdb->queries = [];
    $wpdb->num_queries = 0;
    $save = !empty($wpdb->save_queries) || (defined('SAVEQUERIES') && SAVEQUERIES);

    $probes = [
        'homepage_shortcode' => static function () {
            return function_exists('hw_homepage_shortcode') ? (string) hw_homepage_shortcode([]) : '';
        },
        'explore_shortcode' => static function () {
            return function_exists('hw_explore_shortcode') ? (string) hw_explore_shortcode([]) : '';
        },
        'collections_shortcode' => static function () {
            return function_exists('hw_collections_shortcode') ? (string) hw_collections_shortcode([]) : '';
        },
        'library_shortcode' => static function () {
            return function_exists('hw_library_shortcode') ? (string) hw_library_shortcode() : '';
        },
        'studio_shortcode' => static function () {
            return function_exists('hw_author_dashboard_shortcode')
                ? (string) hw_author_dashboard_shortcode([])
                : '';
        },
        'story_hero' => static function () {
            if (!function_exists('hw_story_hero_shortcode')) {
                return '';
            }
            $ids = get_posts([
                'post_type' => 'story',
                'post_status' => 'publish',
                'posts_per_page' => 1,
                'fields' => 'ids',
                'no_found_rows' => true,
            ]);
            if (!$ids) {
                return '';
            }
            return (string) hw_story_hero_shortcode(['id' => (int) $ids[0]]);
        },
        'chapter_reader_payload' => static function () {
            if (!function_exists('hw_chapter_reader_payload_for_id')) {
                return '';
            }
            $ids = get_posts([
                'post_type' => 'chapter',
                'post_status' => 'publish',
                'posts_per_page' => 1,
                'fields' => 'ids',
                'no_found_rows' => true,
            ]);
            if (!$ids) {
                return '';
            }
            $payload = hw_chapter_reader_payload_for_id((int) $ids[0]);
            return is_array($payload) ? wp_json_encode($payload) : '';
        },
    ];

    // Warm REST route registration once so rest_api_init setup is not billed to the first REST probe.
    if (function_exists('rest_get_server')) {
        rest_get_server();
    }

    $rest_probe = static function (string $route): array {
        if (!function_exists('rest_do_request') || !class_exists('WP_REST_Request')) {
            return ['skipped' => true];
        }
        $prev_user_id = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $had_guest_cookie = array_key_exists('hw_guest_key', $_COOKIE);
        $prev_guest_cookie = $had_guest_cookie ? sanitize_text_field(wp_unslash((string) $_COOKIE['hw_guest_key'])) : null;
        if ($prev_user_id !== 0 && function_exists('wp_set_current_user')) {
            wp_set_current_user(0);
        }
        unset($_COOKIE['hw_guest_key']);
        try {
            $request = new WP_REST_Request('GET', $route);
            $response = rest_do_request($request);
            $status = ($response instanceof WP_REST_Response) ? (int) $response->get_status() : 0;
            $headers = ($response instanceof WP_REST_Response) ? (array) $response->get_headers() : [];
            $cache_hdr = (string) ($headers['X-HW-Cache'] ?? ($headers['x-hw-cache'] ?? ''));
            return ['status' => $status, 'cache' => $cache_hdr];
        } finally {
            if ($had_guest_cookie) {
                $_COOKIE['hw_guest_key'] = $prev_guest_cookie;
            } else {
                unset($_COOKIE['hw_guest_key']);
            }
            if ($prev_user_id !== 0 && function_exists('wp_set_current_user')) {
                wp_set_current_user($prev_user_id);
            }
        }
    };

    $rest_probes = [
        'rest_home' => ['route' => '/hw/v1/home', 'default_budget' => 120],
        'rest_explore_stories' => ['route' => '/hw/v1/explore/stories', 'default_budget' => 80],
        'rest_explore_filters' => ['route' => '/hw/v1/explore/filters', 'default_budget' => 40],
    ];

    $results = [];
    foreach ($probes as $name => $fn) {
        $wpdb->queries = [];
        $before = (int) $wpdb->num_queries;
        $t0 = microtime(true);
        try {
            $fn();
        } catch (Throwable $e) {
            $report->addFinding(HwInfra_Status::WARNING, "Probe {$name} threw", $e->getMessage());
        }
        $elapsed = (microtime(true) - $t0) * 1000;
        $qcount = $save && is_array($wpdb->queries) ? count($wpdb->queries) : max(0, (int) $wpdb->num_queries - $before);
        $results[$name] = ['queries' => $qcount, 'ms' => (int) round($elapsed)];

        $limit = (int) ($baseline[$name]['max_queries'] ?? 250);
        $status = $qcount > $limit ? HwInfra_Status::WARNING : HwInfra_Status::PASS;
        $report->addCheck("query_budget_{$name}", $status, "{$qcount} queries / {$results[$name]['ms']}ms (budget {$limit})");
    }

    foreach ($rest_probes as $name => $spec) {
        $wpdb->queries = [];
        $before = (int) $wpdb->num_queries;
        $t0 = microtime(true);
        $meta = [];
        try {
            $meta = $rest_probe($spec['route']);
        } catch (Throwable $e) {
            $report->addFinding(HwInfra_Status::WARNING, "Probe {$name} threw", $e->getMessage());
        }
        $elapsed = (microtime(true) - $t0) * 1000;
        if (!empty($meta['skipped'])) {
            $report->addCheck("query_budget_{$name}", HwInfra_Status::SKIP, 'requires WP REST API');
            continue;
        }
        $qcount = $save && is_array($wpdb->queries) ? count($wpdb->queries) : max(0, (int) $wpdb->num_queries - $before);
        $http_status = (int) ($meta['status'] ?? 0);
        $cache_hdr = (string) ($meta['cache'] ?? '');
        $results[$name] = [
            'queries' => $qcount,
            'ms' => (int) round($elapsed),
            'status' => $http_status,
            'cache' => $cache_hdr,
        ];

        $limit = (int) ($baseline[$name]['max_queries'] ?? $spec['default_budget']);
        $check_status = ($qcount > $limit || $http_status >= 400 || $http_status === 0)
            ? HwInfra_Status::WARNING
            : HwInfra_Status::PASS;
        $suffix = "HTTP {$http_status}" . ($cache_hdr !== '' ? ", cache {$cache_hdr}" : '');
        $report->addCheck(
            "query_budget_{$name}",
            $check_status,
            "{$qcount} queries / {$results[$name]['ms']}ms (budget {$limit}; {$suffix})"
        );
    }

    $out_dir = HwInfra_Bootstrap::reportsDir();
    if (!is_dir($out_dir)) {
        mkdir($out_dir, 0775, true);
    }
    file_put_contents(
        $out_dir . DIRECTORY_SEPARATOR . 'perf-latest.json',
        json_encode(['timestamp' => gmdate('c'), 'probes' => $results], JSON_PRETTY_PRINT) . "\n"
    );

    return $report;
}
