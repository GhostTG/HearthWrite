<?php
/**
 * Structured logging channel and slow-request sampling.
 * Loaded first by HearthWriteCoreSystems.php so every later module can log.
 *
 * Before this, diagnosis meant `error_log()` with a hand-written prefix in
 * eleven files and five private wrappers, each with its own debug gate. Those
 * lines land in whatever PHP's error_log points at, in a format nothing can
 * parse, and on a host without shell access they are simply unavailable. A
 * production failure was therefore only diagnosable by someone who could read
 * the raw log file.
 *
 * So: one entry point, one machine-readable record shape, and a sink that can
 * be replaced. The existing wrappers keep their names and their debug gates --
 * they now route here instead of formatting their own strings.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ============================================================
   LEVELS
============================================================ */

if (!function_exists('hw_log_levels')) {
    /**
     * Severity ranks. Numeric so a threshold comparison is a single integer
     * compare on the hot path.
     *
     * @return array<string,int>
     */
    function hw_log_levels() {
        return [
            'debug' => 10,
            'info' => 20,
            'warning' => 30,
            'error' => 40,
            'critical' => 50,
        ];
    }
}

if (!function_exists('hw_log_level_rank')) {
    /**
     * @param string $level
     * @return int 0 for an unknown level, which never passes a threshold.
     */
    function hw_log_level_rank($level) {
        $levels = hw_log_levels();
        $key = strtolower((string) $level);
        return isset($levels[$key]) ? $levels[$key] : 0;
    }
}

if (!function_exists('hw_log_min_level')) {
    /**
     * The lowest level that gets recorded.
     *
     * Debug output is on with WP_DEBUG and off otherwise, so a production host
     * records the things worth waking up for without paying for chatter.
     *
     * @return string
     */
    function hw_log_min_level() {
        $default = (defined('WP_DEBUG') && WP_DEBUG) ? 'debug' : 'warning';

        /**
         * @param string $level One of the keys in hw_log_levels().
         */
        $level = (string) apply_filters('hw_log_min_level', $default);

        return hw_log_level_rank($level) > 0 ? strtolower($level) : $default;
    }
}

/* ============================================================
   THE CHANNEL
============================================================ */

if (!function_exists('hw_log_request_id')) {
    /**
     * A short id shared by every record from one request, so a failure and the
     * lines leading up to it can be read together.
     *
     * @return string
     */
    function hw_log_request_id() {
        static $id = null;
        if ($id === null) {
            $id = substr(md5(uniqid('hw', true)), 0, 10);
        }
        return $id;
    }
}

if (!function_exists('hw_log_request_context')) {
    /**
     * Where the log line came from.
     *
     * Deliberately excludes the IP address and the full query string: a log
     * that accumulates request-identifying data becomes a data-protection
     * liability, and neither is needed to find a bug.
     *
     * @return array<string,mixed>
     */
    function hw_log_request_context() {
        $path = '';
        if (isset($_SERVER['REQUEST_URI'])) {
            // Attacker-controlled and destined for a log file, so it is
            // sanitized before the path is taken rather than trusted.
            $requested = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));
            $path = (string) wp_parse_url($requested, PHP_URL_PATH);
        }

        $surface = 'web';
        if (defined('WP_CLI') && WP_CLI) {
            $surface = 'cli';
        } elseif (PHP_SAPI === 'cli') {
            $surface = 'cli';
        } elseif (wp_doing_cron()) {
            $surface = 'cron';
        } elseif (wp_doing_ajax()) {
            $surface = 'ajax';
        } elseif (defined('REST_REQUEST') && REST_REQUEST) {
            $surface = 'rest';
        }

        return [
            'request_id' => hw_log_request_id(),
            'surface' => $surface,
            'path' => $path,
            'user_id' => function_exists('get_current_user_id') ? (int) get_current_user_id() : 0,
        ];
    }
}

if (!function_exists('hw_log')) {
    /**
     * Record a structured event.
     *
     * @param string               $level   debug|info|warning|error|critical.
     * @param string               $channel Subsystem, e.g. 'snapshot', 'ledger'.
     * @param string               $message Human sentence, no interpolation needed.
     * @param array<string,mixed>  $context Machine-readable detail.
     * @return bool True when the record was passed to the sinks.
     */
    function hw_log($level, $channel, $message, array $context = []) {
        $rank = hw_log_level_rank($level);
        if ($rank === 0 || $rank < hw_log_level_rank(hw_log_min_level())) {
            return false;
        }

        $record = [
            'ts' => gmdate('c'),
            'level' => strtolower((string) $level),
            'channel' => sanitize_key($channel),
            'message' => (string) $message,
            'context' => $context,
        ] + hw_log_request_context();

        /**
         * Sinks subscribe here. The bundled file sink is registered as an
         * action so a host can `remove_action()` it and ship records elsewhere.
         *
         * @param array<string,mixed> $record
         */
        do_action('hw_log_record', $record);

        return true;
    }
}

/* ============================================================
   FILE SINK
============================================================ */

if (!function_exists('hw_log_file_path')) {
    /**
     * @return string '' when no writable location is available.
     */
    function hw_log_file_path() {
        /**
         * @param string $path Absolute path to the JSON-lines log.
         */
        $path = (string) apply_filters(
            'hw_log_file_path',
            dirname(get_stylesheet_directory(), 3) . '/infra/reports/hw-log.jsonl'
        );

        return $path;
    }
}

if (!function_exists('hw_log_file_max_bytes')) {
    /**
     * @return int Size at which the log rotates. One generation is kept.
     */
    function hw_log_file_max_bytes() {
        return (int) apply_filters('hw_log_file_max_bytes', 8 * MB_IN_BYTES);
    }
}

if (!function_exists('hw_log_file_sink')) {
    /**
     * Append one JSON object per line.
     *
     * JSON lines rather than a formatted string because the point is that a
     * machine can read it: `jq`, an import into a table, or a remote shipper.
     *
     * Every failure path here is swallowed. A logger that can take down a page
     * request is worse than no logger.
     *
     * @param array<string,mixed> $record
     */
    function hw_log_file_sink($record) {
        $path = hw_log_file_path();
        if ($path === '') {
            return;
        }

        try {
            $dir = dirname($path);
            if (!is_dir($dir) && !wp_mkdir_p($dir)) {
                return;
            }

            // One generation of history. Rotation happens before the write so
            // the cap is a real ceiling.
            $max = hw_log_file_max_bytes();
            if ($max > 0 && is_file($path) && filesize($path) >= $max) {
                @rename($path, $path . '.1');
            }

            $line = wp_json_encode($record, JSON_UNESCAPED_SLASHES);
            if (!is_string($line)) {
                return;
            }

            // LOCK_EX so concurrent requests cannot interleave half-lines.
            @file_put_contents($path, $line . "\n", FILE_APPEND | LOCK_EX);
        } catch (Throwable $e) {
            // Intentionally silent.
            return;
        }
    }
}
add_action('hw_log_record', 'hw_log_file_sink', 10, 1);

if (!function_exists('hw_log_error_log_sink')) {
    /**
     * Mirror to PHP's error log while debugging.
     *
     * Kept so the existing habit of tailing the PHP error log still shows
     * everything the old `error_log()` calls used to show.
     *
     * @param array<string,mixed> $record
     */
    function hw_log_error_log_sink($record) {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            return;
        }

        $context = !empty($record['context']) ? ' ' . wp_json_encode($record['context']) : '';
        error_log(sprintf(
            '[HW %s/%s] %s%s',
            $record['channel'],
            $record['level'],
            $record['message'],
            $context
        ));
    }
}
add_action('hw_log_record', 'hw_log_error_log_sink', 20, 1);

/* ============================================================
   SLOW REQUEST SAMPLING
============================================================ */

if (!function_exists('hw_slow_request_sample_rate')) {
    /**
     * Fraction of requests to measure, 0.0 to 1.0.
     *
     * Off by default. Sampling rather than measuring everything because the
     * cost of the check is per request and the interesting requests are not
     * rare enough to need all of them.
     *
     * @return float
     */
    function hw_slow_request_sample_rate() {
        $default = defined('HW_SLOW_REQUEST_SAMPLE_RATE') ? (float) HW_SLOW_REQUEST_SAMPLE_RATE : 0.0;

        /** @param float $rate */
        $rate = (float) apply_filters('hw_slow_request_sample_rate', $default);

        return max(0.0, min(1.0, $rate));
    }
}

if (!function_exists('hw_slow_request_query_budget')) {
    /**
     * @return int Query count above which a sampled request is reported.
     */
    function hw_slow_request_query_budget() {
        return (int) apply_filters('hw_slow_request_query_budget', 200);
    }
}

if (!function_exists('hw_slow_request_ms_budget')) {
    /**
     * @return int Wall-clock milliseconds above which a sampled request is reported.
     */
    function hw_slow_request_ms_budget() {
        return (int) apply_filters('hw_slow_request_ms_budget', 2000);
    }
}

if (!function_exists('hw_slow_request_should_sample')) {
    /**
     * @return bool
     */
    function hw_slow_request_should_sample() {
        $rate = hw_slow_request_sample_rate();
        if ($rate <= 0.0) {
            return false;
        }
        if ($rate >= 1.0) {
            return true;
        }
        return (wp_rand(1, 1000000) / 1000000) <= $rate;
    }
}

if (!function_exists('hw_slow_request_report')) {
    /**
     * At shutdown, report a sampled request that blew its budget.
     *
     * Per-query detail requires SAVEQUERIES, which has to be defined in
     * wp-config.php -- by the time a theme module loads, wpdb has already
     * discarded the queries it would have kept. Rather than pretend, this
     * always reports the aggregate (count and duration, which are available
     * unconditionally) and adds the worst individual queries only when the
     * constant happens to be on. Knowing that one URL issues 900 queries is
     * most of the value.
     */
    function hw_slow_request_report() {
        global $wpdb;

        if (!isset($wpdb) || !is_object($wpdb)) {
            return;
        }

        $queries = (int) $wpdb->num_queries;
        $elapsed_ms = (int) round((microtime(true) - hw_request_started_at()) * 1000);

        $over_queries = $queries > hw_slow_request_query_budget();
        $over_time = $elapsed_ms > hw_slow_request_ms_budget();
        if (!$over_queries && !$over_time) {
            return;
        }

        $context = [
            'queries' => $queries,
            'elapsed_ms' => $elapsed_ms,
            'query_budget' => hw_slow_request_query_budget(),
            'ms_budget' => hw_slow_request_ms_budget(),
            'over' => $over_queries ? ($over_time ? 'queries+time' : 'queries') : 'time',
        ];

        $saved = (defined('SAVEQUERIES') && SAVEQUERIES) || !empty($wpdb->save_queries);
        if ($saved && is_array($wpdb->queries)) {
            $context['slowest'] = hw_slow_request_worst_queries($wpdb->queries);
        } else {
            $context['detail'] = 'per-query detail needs SAVEQUERIES in wp-config.php';
        }

        hw_log('warning', 'perf', 'Request exceeded its budget', $context);
    }
}

if (!function_exists('hw_slow_request_worst_queries')) {
    /**
     * The slowest few queries, truncated.
     *
     * The parameter is typed loosely on purpose. `$wpdb->queries` is a public
     * property that profiling plugins append to and rewrite -- Query Monitor
     * among them -- so its row shape is not a guarantee. Rows that do not look
     * like core's `[sql, seconds, caller]` are skipped rather than trusted.
     *
     * @param array<int, mixed> $queries As stored by wpdb under SAVEQUERIES.
     * @param int $limit
     * @return array<int, array{ms:float, sql:string, caller:string}>
     */
    function hw_slow_request_worst_queries(array $queries, $limit = 5) {
        $rows = [];
        foreach ($queries as $q) {
            if (!is_array($q) || !isset($q[0], $q[1])) {
                continue;
            }
            $rows[] = [
                'ms' => round(((float) $q[1]) * 1000, 2),
                'sql' => substr(preg_replace('/\s+/', ' ', (string) $q[0]) ?? '', 0, 300),
                'caller' => isset($q[2]) ? substr((string) $q[2], 0, 200) : '',
            ];
        }

        usort($rows, static function ($a, $b) {
            return $b['ms'] <=> $a['ms'];
        });

        return array_slice($rows, 0, max(1, (int) $limit));
    }
}

if (!function_exists('hw_request_started_at')) {
    /**
     * @return float Unix timestamp with microseconds.
     */
    function hw_request_started_at() {
        if (isset($_SERVER['REQUEST_TIME_FLOAT'])) {
            return (float) $_SERVER['REQUEST_TIME_FLOAT'];
        }
        return microtime(true);
    }
}

if (!function_exists('hw_slow_request_arm')) {
    /**
     * Decide once, early, whether this request is sampled.
     *
     * The decision is made here rather than at shutdown so an unsampled
     * request pays for one float comparison and nothing else.
     */
    function hw_slow_request_arm() {
        if (!hw_slow_request_should_sample()) {
            return;
        }
        add_action('shutdown', 'hw_slow_request_report', 999);
    }
}
add_action('init', 'hw_slow_request_arm', 1);
