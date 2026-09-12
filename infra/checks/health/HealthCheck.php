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
                $code = $res->get_status();
                $diag_ok = $code >= 200 && $code < 400;
                $report->addCheck('rest_explore_diagnostic', $diag_ok ? HwInfra_Status::PASS : HwInfra_Status::WARNING, 'internal HTTP ' . $code);
            } else {
                $diag = hw_infra_http_get($diag_url);
                $diag_ok = $diag['code'] >= 200 && $diag['code'] < 400;
                $report->addCheck('rest_explore_diagnostic', $diag_ok ? HwInfra_Status::PASS : HwInfra_Status::WARNING, 'HTTP ' . $diag['code']);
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
