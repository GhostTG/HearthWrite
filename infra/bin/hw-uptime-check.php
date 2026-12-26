#!/usr/bin/env php
<?php
/**
 * Minimal uptime / HTTP status probe for critical paths.
 *
 * Usage:
 *   php infra/bin/hw-uptime-check.php
 *   php infra/bin/hw-uptime-check.php --json
 *
 * Reads infra/config/urls.local.json (or .example). Exit 1 if any path >= 500 or connection fails.
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$infra = dirname(__DIR__);
$repo = dirname($infra);
$as_json = in_array('--json', array_slice($argv ?? [], 1), true);

$local = $infra . '/config/urls.local.json';
$example = $infra . '/config/urls.local.json.example';
$file = is_file($local) ? $local : $example;
$cfg = json_decode((string) file_get_contents($file), true);
if (!is_array($cfg)) {
    fwrite(STDERR, "Invalid config: {$file}\n");
    exit(2);
}

$base = rtrim((string) ($cfg['base_url'] ?? 'http://localhost/WordPressWebsite'), '/');
$paths = $cfg['paths'] ?? ['home' => '/'];
if (!is_array($paths) || !$paths) {
    $paths = ['home' => '/'];
}

$results = [];
$fail = false;
foreach ($paths as $name => $path) {
    $path = (string) $path;
    if ($path === '' || $path[0] !== '/') {
        $path = '/' . ltrim($path, '/');
    }
    $url = $base . $path;
    $code = 0;
    $err = '';
    $t0 = microtime(true);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'HearthWrite-Uptime/1.0',
            CURLOPT_NOBODY => false,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = (string) curl_error($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 30, 'ignore_errors' => true]]);
        $body = @file_get_contents($url, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        } elseif ($body === false) {
            $err = 'request failed';
            $code = 0;
        } else {
            $code = 200;
        }
    }
    $ms = (int) round((microtime(true) - $t0) * 1000);
    $ok = ($code > 0 && $code < 500 && $err === '');
    if (!$ok) {
        $fail = true;
    }
    $results[] = [
        'name' => (string) $name,
        'url' => $url,
        'http' => $code,
        'ms' => $ms,
        'ok' => $ok,
        'error' => $err,
    ];
}

$report = [
    'timestamp' => gmdate('c'),
    'status' => $fail ? 'fail' : 'pass',
    'checks' => $results,
];

$reports_dir = $infra . '/reports';
if (!is_dir($reports_dir)) {
    mkdir($reports_dir, 0775, true);
}
file_put_contents(
    $reports_dir . '/uptime.json',
    json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
);

if ($as_json) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
} else {
    foreach ($results as $r) {
        $mark = $r['ok'] ? 'OK' : 'FAIL';
        echo sprintf("[%s] %s %s HTTP %d (%dms)%s\n", $mark, $r['name'], $r['url'], $r['http'], $r['ms'], $r['error'] !== '' ? ' ' . $r['error'] : '');
    }
    echo $fail ? "OVERALL: FAIL\n" : "OVERALL: PASS\n";
}

exit($fail ? 1 : 0);
