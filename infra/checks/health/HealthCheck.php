<?php
/**
 * Health checks: PHP lint, WP/DB, REST, HTTP routes, expected assets.
 */
function hw_infra_run_health(HwInfra_Report $report, array $opts = []): HwInfra_Report {
    $theme = HwInfra_Bootstrap::themeDir();
    $php_dir = $theme . DIRECTORY_SEPARATOR . 'PHP';

    // PHP syntax
    $php_bin = PHP_BINARY ?: 'php';
    $lint_fail = 0;
    $lint_ok = 0;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($php_dir));
    foreach ($iterator as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        if (str_contains($file->getFilename(), '.wpcode-snippet.')) {
            continue;
        }
        $path = $file->getPathname();
        $out = [];
        $code = 0;
        exec(escapeshellarg($php_bin) . ' -l ' . escapeshellarg($path) . ' 2>&1', $out, $code);
        if ($code !== 0) {
            $lint_fail++;
            $report->addFinding(HwInfra_Status::FAIL, 'PHP syntax', $path . ' — ' . implode(' ', $out));
        } else {
            $lint_ok++;
        }
    }
    $report->addCheck('php_lint', $lint_fail > 0 ? HwInfra_Status::FAIL : HwInfra_Status::PASS, "{$lint_ok} ok, {$lint_fail} failed");

    $wp = HwInfra_Bootstrap::loadWordPress();
    if (!$wp) {
        $report->addCheck('wordpress', HwInfra_Status::WARNING, 'wp-load.php not available (static-only environment)');
        $report->addCheck('database', HwInfra_Status::SKIP, 'requires WordPress');
        $report->addCheck('rest', HwInfra_Status::SKIP, 'requires WordPress');
    } else {
        global $wpdb;
        $ok = false;
        if (isset($wpdb) && is_object($wpdb)) {
            $ok = (bool) $wpdb->check_connection(false);
        }
        $report->addCheck('wordpress', HwInfra_Status::PASS, 'wp-load OK');
        $report->addCheck('database', $ok ? HwInfra_Status::PASS : HwInfra_Status::FAIL, $ok ? 'connection OK' : 'connection failed');

        $rest_base = function_exists('rest_url') ? rest_url() : '';
        if ($rest_base === '') {
            $report->addCheck('rest', HwInfra_Status::WARNING, 'rest_url empty');
        } else {
            $diag_url = trailingslashit($rest_base) . 'hw/v1/explore/diagnostic';
            if (function_exists('rest_do_request') && class_exists('WP_REST_Request')) {
                $req = new WP_REST_Request('GET', '/hw/v1/explore/diagnostic');
                $res = rest_do_request($req);
                $code = (int) $res->get_status();
                // Endpoint is intentionally gated (login + WP_DEBUG + ?hw_explore_diag=1).
                // 401/403 = gate healthy; 2xx = allowed; 5xx = real problem.
                $diag_ok = ($code >= 200 && $code < 400) || $code === 401 || $code === 403;
                $detail = 'internal HTTP ' . $code;
                if ($code === 401 || $code === 403) {
                    $detail .= ' (gated OK)';
                }
                $report->addCheck('rest_explore_diagnostic', $diag_ok ? HwInfra_Status::PASS : HwInfra_Status::WARNING, $detail);
            } else {
                $diag = hw_infra_http_get($diag_url);
                $code = (int) $diag['code'];
                $diag_ok = ($code >= 200 && $code < 400) || $code === 401 || $code === 403;
                $detail = 'HTTP ' . $code;
                if ($code === 401 || $code === 403) {
                    $detail .= ' (gated OK)';
                }
                $report->addCheck('rest_explore_diagnostic', $diag_ok ? HwInfra_Status::PASS : HwInfra_Status::WARNING, $detail);
            }

            $cfg = HwInfra_Bootstrap::config();
            $chapter_id = (int) ($cfg['sample_chapter_id'] ?? 0);
            if ($chapter_id > 0) {
                $ch = hw_infra_http_get(trailingslashit($rest_base) . 'hearthwrite/v1/chapter-reader/' . $chapter_id);
                $ch_ok = $ch['code'] >= 200 && $ch['code'] < 400;
                $report->addCheck('rest_chapter_reader', $ch_ok ? HwInfra_Status::PASS : HwInfra_Status::WARNING, 'HTTP ' . $ch['code']);
            } else {
                $report->addCheck('rest_chapter_reader', HwInfra_Status::SKIP, 'set sample_chapter_id in urls.local.json');
            }
        }

        hw_infra_health_snapshots($report);
    }

    // HTTP routes (skip quickly if base is unreachable)
    $cfg = HwInfra_Bootstrap::config();
    $base = rtrim((string) ($cfg['base_url'] ?? ''), '/');
    $paths = is_array($cfg['paths'] ?? null) ? $cfg['paths'] : [];
    if ($base === '') {
        $report->addCheck('http_routes', HwInfra_Status::SKIP, 'base_url not configured');
    } else {
        $probe = hw_infra_http_get($base . '/');
        if ($probe['code'] === 0) {
            $report->addCheck('http_routes', HwInfra_Status::WARNING, 'base_url unreachable (is Apache running?)');
        } else {
            $route_fail = 0;
            foreach ($paths as $name => $path) {
                $url = $base . '/' . ltrim((string) $path, '/');
                $res = hw_infra_http_get($url);
                $ok = $res['code'] >= 200 && $res['code'] < 400 && empty($res['redirect_loop']);
                if (!$ok) {
                    $route_fail++;
                    $report->addFinding(HwInfra_Status::FAIL, "Route {$name}", "HTTP {$res['code']} {$url}");
                }
            }
            $report->addCheck('http_routes', $route_fail > 0 ? HwInfra_Status::FAIL : HwInfra_Status::PASS, count($paths) . ' paths checked');
            hw_infra_health_private_paths($report, $base);
        }
    }

    // Expected assets on disk
    $root = HwInfra_Bootstrap::root();
    $assets = is_array($cfg['expected_assets'] ?? null) ? $cfg['expected_assets'] : [];
    $missing = 0;
    foreach ($assets as $rel) {
        $full = $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $rel);
        if (!is_readable($full)) {
            $missing++;
            $report->addFinding(HwInfra_Status::FAIL, 'Missing asset', (string) $rel);
        }
    }
    $report->addCheck('assets', $missing > 0 ? HwInfra_Status::FAIL : HwInfra_Status::PASS, (count($assets) - $missing) . '/' . count($assets) . ' present');

    return $report;
}

/**
 * Assert that developer and operator files are not served over HTTP.
 *
 * The repo root is the web root, so every path in the repo is a candidate URL,
 * and WordPress only rewrites requests for paths that do *not* exist on disk.
 * That combination meant `infra/backups/` served a browsable directory listing
 * of database dumps, `infra/config/urls.local.json` and every report under
 * `infra/reports/` were readable, and `tests/wp-tests-config.php` and
 * `vendor/autoload.php` were executed on request.
 *
 * Denials now live in infra/.htaccess, tests/.htaccess, vendor/.htaccess, and
 * a FilesMatch block in the root .htaccess. They are one lost file or one
 * `AllowOverride None` away from silently reopening, which is exactly the kind
 * of regression a probe should catch rather than a person.
 */
function hw_infra_health_private_paths(HwInfra_Report $report, string $base): void {
    $must_deny = [
        'infra/reports/health.json',
        'infra/config/urls.local.json',
        'infra/backups/',
        'infra/bin/hw-infra.php',
        'tests/wp-tests-config.php',
        'vendor/autoload.php',
        'composer.json',
    ];

    $exposed = [];
    foreach ($must_deny as $rel) {
        $res = hw_infra_http_get($base . '/' . $rel);
        $code = (int) $res['code'];

        // 404 is an acceptable denial: the file may legitimately be absent on
        // this host. Anything in the 2xx range means it was served.
        if ($code >= 200 && $code < 300) {
            $exposed[] = $rel;
            $report->addFinding(
                HwInfra_Status::FAIL,
                'Private path is web-readable',
                sprintf('%s returned HTTP %d. Check that .htaccess is present and AllowOverride permits it.', $rel, $code)
            );
        }
    }

    $report->addCheck(
        'private_paths',
        $exposed === [] ? HwInfra_Status::PASS : HwInfra_Status::FAIL,
        $exposed === []
            ? count($must_deny) . ' developer paths correctly refused'
            : 'served over HTTP: ' . implode(', ', $exposed)
    );
}

/**
 * Alarm on stale discovery snapshots and on wedged rebuilds.
 *
 * Snapshot staleness is a silent failure: the homepage and collections pages
 * read whatever is in the option and render it, so a dead cron looks like a
 * quiet site rather than an outage. Nothing in the request path notices, which
 * is why it belongs in the health probe.
 *
 * Severity comes from HwInfra_SnapshotState, which scales it against the real
 * rebuild interval instead of a fixed hour count.
 */
function hw_infra_health_snapshots(HwInfra_Report $report): void {
    if (!function_exists('hw_build_lock_inspect')) {
        $report->addCheck(
            'snapshot_freshness',
            HwInfra_Status::WARNING,
            'build lock helpers unavailable — is the child theme loaded?'
        );
        return;
    }

    foreach (HwInfra_SnapshotState::targets() as $key => $target) {
        $state = HwInfra_SnapshotState::inspect($target);

        $report->addCheck("snapshot_{$key}", $state['status'], $state['message'], [
            'age_seconds' => $state['age'],
            'generated_at' => $state['generated_at'],
            'rebuild_interval' => $state['interval'],
            'reason' => $state['reason'],
        ]);

        if ($state['status'] === HwInfra_Status::FAIL) {
            $report->addFinding(
                HwInfra_Status::FAIL,
                ucfirst($target['label']) . ' snapshot is not being rebuilt',
                $state['message'] . '. Check WP-Cron (docs/ops-runbook.md § WP-Cron), then rebuild with '
                    . 'the admin action or wait one interval.'
            );
        }

        // Distinguish a rebuild that is running from one that died holding the
        // lock. The second self-heals on takeover, but a repeating orphan means
        // builds are crashing.
        if ($state['lock_held']) {
            $stuck = $state['lock_age'] > $state['interval'];
            $report->addCheck(
                "snapshot_lock_{$key}",
                $stuck ? HwInfra_Status::WARNING : HwInfra_Status::PASS,
                $stuck
                    ? sprintf('rebuild running for %s, longer than one interval', HwInfra_SnapshotState::humanAge($state['lock_age']))
                    : sprintf('rebuild in progress (%s)', HwInfra_SnapshotState::humanAge($state['lock_age']))
            );
        } elseif ($state['lock_orphaned']) {
            $report->addCheck(
                "snapshot_lock_{$key}",
                HwInfra_Status::WARNING,
                'a previous rebuild left an expired lock — it died mid-build; the next run takes it over'
            );
        } else {
            $report->addCheck("snapshot_lock_{$key}", HwInfra_Status::PASS, 'no rebuild in progress');
        }
    }
}

/** @return array{code:int,redirect_loop:bool,body:string} */
function hw_infra_http_get(string $url): array {
    if (!function_exists('curl_init')) {
        $ctx = stream_context_create(['http' => ['timeout' => 15, 'follow_location' => 0]]);
        $body = @file_get_contents($url, false, $ctx);
        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }
        return ['code' => $code ?: ($body !== false ? 200 : 0), 'redirect_loop' => false, 'body' => (string) $body];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_USERAGENT => 'HearthWrite-Infra-Health/1.0',
    ]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $redirects = (int) curl_getinfo($ch, CURLINFO_REDIRECT_COUNT);
    curl_close($ch);
    return [
        'code' => $code,
        'redirect_loop' => $redirects >= 8,
        'body' => $body,
    ];
}
