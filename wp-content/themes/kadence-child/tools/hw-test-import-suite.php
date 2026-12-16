<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * HearthWrite Import — semi-automated test suite (CLI).
 *
 * Usage:
 *   php wp-content/themes/kadence-child/tools/hw-test-import-suite.php
 *   php wp-content/themes/kadence-child/tools/hw-test-import-suite.php --json
 *   php wp-content/themes/kadence-child/tools/hw-test-import-suite.php --section=parser
 *   php wp-content/themes/kadence-child/tools/hw-test-import-suite.php --section=url
 *   php wp-content/themes/kadence-child/tools/hw-test-import-suite.php --section=gate
 *   php wp-content/themes/kadence-child/tools/hw-test-import-suite.php --section=endpoint
 *   php wp-content/themes/kadence-child/tools/hw-test-import-suite.php --live-smoke   (optional network)
 *
 * Exit codes: 0 = all pass, 1 = failures, 2 = setup error
 */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}

function hw_import_test_main(array $argv) {
$started = microtime(true);
$theme_dir = dirname(__DIR__);
$wp_root = dirname($theme_dir, 3);
require $wp_root . '/wp-load.php';

$args = array_slice($argv, 1);
$as_json = in_array('--json', $args, true);
$live_smoke = in_array('--live-smoke', $args, true);
$section = 'all';
$fuzz_iterations = 0;
foreach ($args as $arg) {
    if (strpos($arg, '--section=') === 0) {
        $section = substr($arg, 10);
    }
    if (strpos($arg, '--fuzz-iterations=') === 0) {
        $fuzz_iterations = (int) substr($arg, 18);
    }
}

$manifest_path = $theme_dir . '/tests/import/manifest.json';
if (!is_readable($manifest_path)) {
    fwrite(STDERR, "Manifest not found: {$manifest_path}\n");
    return 2;
}
$manifest = json_decode(file_get_contents($manifest_path), true);
if (!is_array($manifest)) {
    fwrite(STDERR, "Invalid manifest JSON\n");
    return 2;
}

hw_import_test_bootstrap();

$report = [
    'automation_name' => 'HearthWrite Import Test Suite',
    'run_id' => 'hw-import-' . gmdate('Ymd-His'),
    'timestamp' => gmdate('c'),
    'trigger_type' => 'manual',
    'git_ref' => hw_import_test_git_ref(),
    'duration_ms' => 0,
    'overall_status' => 'pass',
    'risk_level' => 'low',
    'scorecard' => [],
    'findings' => [],
    'sections' => [],
];

$sections_to_run = [];
if ($section === 'all') {
    $sections_to_run = ['parser', 'url', 'gate', 'trust', 'fuzz', 'fuzz-url', 'flow', 'scale', 'hostile', 'endpoint'];
} else {
    $sections_to_run = [$section];
}

foreach ($sections_to_run as $name) {
    switch ($name) {
        case 'parser':
            $report['sections']['parser'] = hw_import_test_run_parser_fixtures($manifest, $theme_dir);
            break;
        case 'url':
            $report['sections']['url'] = hw_import_test_run_url_adapters($manifest, $theme_dir, $live_smoke);
            break;
        case 'gate':
            $report['sections']['gate'] = hw_import_test_run_publish_gate($manifest);
            break;
        case 'trust':
            $report['sections']['trust'] = hw_import_test_run_trust_gates();
            break;
        case 'fuzz':
            $report['sections']['fuzz'] = hw_import_test_run_fuzzer($fuzz_iterations);
            break;
        case 'fuzz-url':
            $report['sections']['fuzz-url'] = hw_import_test_run_url_fuzzer($manifest, $theme_dir);
            break;
        case 'flow':
            $report['sections']['flow'] = hw_import_test_run_flow_properties();
            break;
        case 'scale':
            $report['sections']['scale'] = hw_import_test_run_scale();
            break;
        case 'hostile':
            $report['sections']['hostile'] = hw_import_test_run_hostile_files();
            break;
        case 'endpoint':
            $report['sections']['endpoint'] = hw_import_test_run_endpoint_smoke();
            break;
        default:
            fwrite(STDERR, "Unknown section: {$name}\n");
            return 2;
    }
}

$total = 0;
$passed = 0;
$failed = 0;
$warned = 0;
foreach ($report['sections'] as $sec) {
    $total += (int) ($sec['total'] ?? 0);
    $passed += (int) ($sec['passed'] ?? 0);
    $failed += (int) ($sec['failed'] ?? 0);
    $warned += (int) ($sec['warned'] ?? 0);
    if (!empty($sec['findings'])) {
        $report['findings'] = array_merge($report['findings'], $sec['findings']);
    }
}

$pass_rate = $total > 0 ? round(($passed / $total) * 100, 1) : 100.0;
$report['scorecard'] = [
    [
        'metric_name' => 'import_test_pass_rate',
        'current_value' => $pass_rate,
        'baseline_value' => 100,
        'delta' => $pass_rate - 100,
        'threshold' => 95,
        'status' => $pass_rate >= 95 ? 'pass' : ($pass_rate >= 80 ? 'warn' : 'fail'),
    ],
    [
        'metric_name' => 'import_tests_total',
        'current_value' => $total,
        'status' => 'pass',
    ],
    [
        'metric_name' => 'import_tests_failed',
        'current_value' => $failed,
        'threshold' => 0,
        'status' => $failed === 0 ? 'pass' : 'fail',
    ],
];

if ($failed > 0) {
    $report['overall_status'] = 'fail';
    $report['risk_level'] = $failed >= 3 ? 'high' : 'medium';
} elseif ($warned > 0) {
    $report['overall_status'] = 'warn';
    $report['risk_level'] = 'medium';
}

$report['duration_ms'] = (int) round((microtime(true) - $started) * 1000);
$report['summary'] = [
    'total' => $total,
    'passed' => $passed,
    'failed' => $failed,
    'warned' => $warned,
    'pass_rate' => $pass_rate,
];

usort($report['findings'], function ($a, $b) {
    $rank = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
    return ($rank[$a['severity']] ?? 9) <=> ($rank[$b['severity']] ?? 9);
});
$report['top_3_findings'] = array_slice(array_map(function ($f) {
    return $f['symptom'];
}, $report['findings']), 0, 3);

if ($as_json) {
    echo wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
} else {
    hw_import_test_print_report($report);
}

    return $failed > 0 ? 1 : 0;
}

/* ─── Bootstrap ───────────────────────────────────────────────────── */

function hw_import_test_bootstrap() {
    if (!defined('HW_IMPORT_TEST_LIBRARY')) {
        define('HW_IMPORT_TEST_LIBRARY', true);
    }
    $resolve = static function (string $name): string {
        if (function_exists('kchw_hw_resolve_php_path')) {
            $p = kchw_hw_resolve_php_path($name);
            if ($p !== '' && is_readable($p)) {
                return $p;
            }
        }
        return dirname(__DIR__) . '/PHP/' . $name;
    };
    $data_file = $resolve('HearthWriteAuthorDashboardCreateStoryData.php');
    $import_data_file = $resolve('HearthWriteAuthorDashboardImportData.php');
    $parser_file = $resolve('HearthWriteImportParsers.php');
    $url_file = $resolve('HearthWriteImportUrl.php');
    $trust_file = $resolve('HearthWriteStoryTrust.php');
    $rate_file = $resolve('HearthWriteRateLimit.php');
    $fuzzer_file = dirname(__DIR__) . '/tools/hw-import-doc-fuzzer.php';
    $url_fuzzer_file = dirname(__DIR__) . '/tools/hw-import-url-fuzzer.php';
    $flow_fuzzer_file = dirname(__DIR__) . '/tools/hw-import-flow-fuzzer.php';
    $scale_fuzzer_file = dirname(__DIR__) . '/tools/hw-import-scale-fuzzer.php';
    if (is_readable($data_file)) {
        require_once $data_file;
    }
    if (is_readable($import_data_file)) {
        require_once $import_data_file;
    }
    if (is_readable($parser_file)) {
        require_once $parser_file;
    }
    if (is_readable($url_file)) {
        require_once $url_file;
    }
    if (is_readable($rate_file)) {
        require_once $rate_file;
    }
    if (is_readable($trust_file)) {
        require_once $trust_file;
    }
    if (is_readable($fuzzer_file)) {
        require_once $fuzzer_file;
    }
    if (is_readable($url_fuzzer_file)) {
        require_once $url_fuzzer_file;
    }
    if (is_readable($flow_fuzzer_file)) {
        require_once $flow_fuzzer_file;
    }
    if (is_readable($scale_fuzzer_file)) {
        require_once $scale_fuzzer_file;
    }
    if (function_exists('hw_import_ensure_parsers')) {
        hw_import_ensure_parsers();
    }
    if (!function_exists('hw_import_parse_text')) {
        fwrite(STDERR, "Import parsers not loaded.\n");
        exit(2);
    }
    if (!function_exists('hw_import_parse_url') || !function_exists('hw_import_url_rr_parse_fiction')) {
        fwrite(STDERR, "URL import adapters not loaded.\n");
        exit(2);
    }
}

function hw_import_test_git_ref() {
    $root = dirname(dirname(__DIR__, 3));
    $head = $root . '/.git/HEAD';
    if (!is_readable($head)) {
        return 'unknown';
    }
    $ref = trim((string) file_get_contents($head));
    if (strpos($ref, 'ref:') === 0) {
        $ref_path = $root . '/.git/' . trim(substr($ref, 4));
        if (is_readable($ref_path)) {
            return trim((string) file_get_contents($ref_path));
        }
    }
    return substr($ref, 0, 12);
}

/* ─── Parser fixture tests ────────────────────────────────────────── */

function hw_import_test_run_parser_fixtures(array $manifest, $theme_dir) {
    $section = ['name' => 'parser', 'total' => 0, 'passed' => 0, 'failed' => 0, 'warned' => 0, 'cases' => [], 'findings' => []];
    $fixtures_dir = $theme_dir . '/tests/import/fixtures';

    foreach ((array) ($manifest['fixtures'] ?? []) as $fixture) {
        $section['total']++;
        $id = (string) ($fixture['id'] ?? 'unknown');
        $file = $fixtures_dir . '/' . ($fixture['file'] ?? '');
        $expect = (array) ($fixture['expect'] ?? []);
        $case = ['id' => $id, 'status' => 'pass', 'checks' => []];

        if (!is_readable($file)) {
            $case['status'] = 'fail';
            $case['error'] = 'Fixture file missing';
            $section['failed']++;
            $section['findings'][] = hw_import_test_finding($id, 'Fixture file missing', 'parser', 'high');
            $section['cases'][] = $case;
            continue;
        }

        $source = (string) ($fixture['source'] ?? 'paste');
        if ($source === 'paste') {
            $parsed = hw_import_parse_text(file_get_contents($file));
        } else {
            $parsed = hw_import_parse_file($file, basename($file));
        }

        $checks = hw_import_test_assert_parsed($parsed, $expect);
        $case['checks'] = $checks;
        $failed_checks = array_filter($checks, function ($c) { return empty($c['pass']); });

        if (!empty($failed_checks)) {
            $case['status'] = 'fail';
            $section['failed']++;
            $section['findings'][] = hw_import_test_finding(
                $id,
                'Parser fixture failed: ' . implode('; ', array_column($failed_checks, 'message')),
                'parser',
                in_array('zero_word_chapters', array_column($failed_checks, 'field'), true) ? 'critical' : 'high',
                $file
            );
        } else {
            $section['passed']++;
        }

        $section['cases'][] = $case;
    }

    return $section;
}

/* ─── URL adapter fixture tests (offline HTML) ────────────────────── */

function hw_import_test_run_url_adapters(array $manifest, $theme_dir, $live_smoke = false) {
    $section = ['name' => 'url', 'total' => 0, 'passed' => 0, 'failed' => 0, 'warned' => 0, 'cases' => [], 'findings' => []];
    $fixtures_dir = $theme_dir . '/tests/import/fixtures';

    foreach ((array) ($manifest['url_adapters'] ?? []) as $fixture) {
        $section['total']++;
        $id = (string) ($fixture['id'] ?? 'url-unknown');
        $file = $fixtures_dir . '/' . ($fixture['file'] ?? '');
        $expect = (array) ($fixture['expect'] ?? []);
        $platform = (string) ($fixture['platform'] ?? '');
        $kind = (string) ($fixture['kind'] ?? 'toc');
        $case = ['id' => $id, 'status' => 'pass', 'checks' => []];

        if (!is_readable($file)) {
            $case['status'] = 'fail';
            $case['error'] = 'Fixture file missing';
            $section['failed']++;
            $section['findings'][] = hw_import_test_finding($id, 'URL fixture file missing', 'url', 'high');
            $section['cases'][] = $case;
            continue;
        }

        $html = (string) file_get_contents($file);
        $checks = [];

        if ($kind === 'chapter') {
            if (function_exists('hw_import_adapter_parse_chapter')) {
                $body = hw_import_adapter_parse_chapter($platform !== '' ? $platform : 'generic', $html);
            } elseif ($platform === 'royalroad') {
                $body = hw_import_url_rr_parse_chapter($html);
            } elseif ($platform === 'scribblehub') {
                $body = hw_import_url_sh_parse_chapter($html);
            } else {
                $body = hw_import_url_generic_parse_chapter($html);
            }
            $checks = hw_import_test_assert_chapter_body($body, $expect);
        } else {
            $source_url = (string) ($fixture['source_url'] ?? 'https://example.com/');
            $parsed = hw_import_parse_url($source_url, ['html' => $html, 'fill_bodies' => false]);
            $checks = hw_import_test_assert_parsed($parsed, $expect);
            $checks = array_merge($checks, hw_import_test_assert_url_meta($parsed, $expect));
        }

        $case['checks'] = $checks;
        $failed_checks = array_filter($checks, function ($c) { return empty($c['pass']); });
        if (!empty($failed_checks)) {
            $case['status'] = 'fail';
            $section['failed']++;
            $section['findings'][] = hw_import_test_finding(
                $id,
                'URL adapter failed: ' . implode('; ', array_column($failed_checks, 'message')),
                'url',
                'high',
                $file
            );
        } else {
            $section['passed']++;
        }
        $section['cases'][] = $case;
    }

    // Platform detection smoke (no network).
    $detect_cases = [
        ['https://www.royalroad.com/fiction/1/x', 'royalroad'],
        ['https://www.scribblehub.com/series/1/x/', 'scribblehub'],
        ['https://archiveofourown.org/works/1', 'archiveofourown'],
        ['https://www.wattpad.com/story/1', 'wattpad'],
        ['https://www.inkitt.com/stories/1', 'inkitt'],
        ['https://tapas.io/series/x', 'tapas'],
        ['https://www.fanfiction.net/s/1/1/', 'fanfiction'],
        ['https://www.webnovel.com/book/x_1', 'webnovel'],
        ['https://forums.spacebattles.com/threads/x.1/', 'spacebattles'],
        ['https://forums.sufficientvelocity.com/threads/x.1/', 'sufficientvelocity'],
        ['https://www.patreon.com/posts/1', 'patreon'],
        ['https://example.com/story/1', 'generic'],
        ['http://127.0.0.1/x', 'unsupported'],
    ];

    // Truncation detector smoke.
    $section['total']++;
    $trunc_hit = hw_import_url_detect_truncation('<p>Teaser</p><p>Continue reading</p>');
    $trunc_clean = hw_import_url_detect_truncation('<p>Full chapter about valley lights and harbor ink.</p>');
    $trunc_pass = !empty($trunc_hit['truncated']) && empty($trunc_clean['truncated']);
    $section['cases'][] = [
        'id' => 'truncation-detector',
        'status' => $trunc_pass ? 'pass' : 'fail',
        'checks' => [hw_import_test_check('truncation', $trunc_pass, 'Truncation detector misclassified teaser/full text')],
    ];
    if ($trunc_pass) {
        $section['passed']++;
    } else {
        $section['failed']++;
        $section['findings'][] = hw_import_test_finding('truncation-detector', 'Truncation detector failed', 'url', 'high');
    }
    foreach ($detect_cases as $pair) {
        $section['total']++;
        $got = hw_import_detect_platform($pair[0]);
        $pass = $got === $pair[1];
        $case = [
            'id' => 'detect-' . $pair[1] . '-' . substr(md5($pair[0]), 0, 6),
            'status' => $pass ? 'pass' : 'fail',
            'checks' => [hw_import_test_check('platform', $pass, "Expected {$pair[1]}, got {$got}")],
        ];
        $section['cases'][] = $case;
        if ($pass) {
            $section['passed']++;
        } else {
            $section['failed']++;
            $section['findings'][] = hw_import_test_finding($case['id'], $case['checks'][0]['message'], 'url', 'medium');
        }
    }

    if ($live_smoke) {
        foreach (hw_import_test_live_corpus($theme_dir) as $row) {
            $row = (array) $row;
            $section['total']++;
            $id = (string) ($row['id'] ?? 'live');
            $platform = (string) ($row['platform'] ?? '');
            $url = (string) ($row['url'] ?? '');
            $expect = (array) ($row['expect'] ?? []);

            if ($url === '' || $platform === '') {
                $section['warned']++;
                $section['cases'][] = [
                    'id' => $id,
                    'status' => 'warn',
                    'note' => 'Live corpus entry missing url/platform. See tests/import/live-corpus.json.example',
                ];
                $section['findings'][] = hw_import_test_finding($id, 'Live corpus entry missing url/platform', 'url', 'low');
                continue;
            }

            $parsed = hw_import_parse_url($url, ['fill_bodies' => false]);
            $warnings_text = strtolower(implode(' ', (array) ($parsed['warnings'] ?? [])));
            // A blocked/timed-out fetch is an availability problem, not a parser
            // regression. Warn (do not fail) so nightly smoke stays meaningful.
            if (preg_match('/bot challenge|cloudflare|http \d+|could not fetch|empty response|timed? ?out|redirect target/i', $warnings_text) === 1) {
                $section['warned']++;
                $section['cases'][] = [
                    'id' => $id,
                    'status' => 'warn',
                    'note' => 'Fetch unavailable (not a parser regression): ' . $warnings_text,
                ];
                $section['findings'][] = hw_import_test_finding($id, 'Live fetch unavailable (not a parser regression): ' . $warnings_text, 'url', 'low');
                continue;
            }

            $checks = [];
            $chapters = (array) ($parsed['chapters'] ?? []);
            $title = trim((string) ($parsed['title'] ?? ''));
            $got_platform = (string) ($parsed['platform'] ?? '');
            $tier = (string) ($parsed['quality_tier'] ?? '');

            $checks[] = hw_import_test_check('chapters', count($chapters) >= 1, 'Live URL parse returned no chapters');
            $checks[] = hw_import_test_check('title', $title !== '', 'Live parse missing title');
            $checks[] = hw_import_test_check('platform', $got_platform === $platform, 'Expected platform=' . $platform . ', got ' . $got_platform);

            if (!empty($expect['title_contains'])) {
                $checks[] = hw_import_test_check(
                    'title_contains',
                    stripos($title, (string) $expect['title_contains']) !== false,
                    'Expected title containing "' . $expect['title_contains'] . '", got "' . $title . '"'
                );
            }
            if (!empty($expect['chapter_count_min'])) {
                $checks[] = hw_import_test_check(
                    'chapter_count_min',
                    count($chapters) >= (int) $expect['chapter_count_min'],
                    'Expected >= ' . $expect['chapter_count_min'] . ' chapters, got ' . count($chapters)
                );
            }
            if (!empty($expect['quality_tier'])) {
                $checks[] = hw_import_test_check(
                    'quality_tier',
                    $tier === (string) $expect['quality_tier'],
                    'Expected quality_tier=' . $expect['quality_tier'] . ', got ' . $tier
                );
            } else {
                $checks[] = hw_import_test_check('quality_tier', $tier === 'certified', 'Expected certified quality_tier, got ' . $tier);
            }

            $chrome_hits = [];
            foreach (array_slice($chapters, 0, 8) as $ch) {
                $ch_title = (string) ($ch['title'] ?? '');
                foreach (['Site chrome', '<script', 'Start Reading', 'Advertisement'] as $bad) {
                    if (stripos($ch_title, $bad) !== false) {
                        $chrome_hits[] = $bad;
                    }
                }
            }
            $checks[] = hw_import_test_check('toc_chrome', empty($chrome_hits), 'TOC titles look like chrome: ' . implode(', ', $chrome_hits));

            $failed_checks = array_filter($checks, function ($c) { return empty($c['pass']); });
            $warn_note = implode('; ', array_filter(array_map('strval', (array) ($parsed['warnings'] ?? []))));
            if (empty($failed_checks)) {
                $section['passed']++;
                $section['cases'][] = [
                    'id' => $id,
                    'status' => 'pass',
                    'chapter_count' => count($chapters),
                    'title' => $title,
                    'adapter_version' => (string) ($parsed['adapter_version'] ?? ''),
                ];
            } else {
                $section['failed']++;
                $section['cases'][] = [
                    'id' => $id,
                    'status' => 'fail',
                    'checks' => $checks,
                ];
                $section['findings'][] = hw_import_test_finding(
                    $id,
                    'Live smoke failed: ' . implode('; ', array_column($failed_checks, 'message'))
                        . ($warn_note !== '' ? ' | ' . $warn_note : ''),
                    'url',
                    'high'
                );
            }
        }
    }

    // Offline SSRF / scheme guards (no network).
    $host_cases = [
        ['id' => 'ssrf-localhost', 'url' => 'http://127.0.0.1/x', 'platform' => '', 'allowed' => false],
        ['id' => 'ssrf-private-ip', 'url' => 'http://10.0.0.5/x', 'platform' => '', 'allowed' => false],
        ['id' => 'ssrf-file-scheme', 'url' => 'file:///etc/passwd', 'platform' => '', 'allowed' => false],
        ['id' => 'ssrf-javascript-scheme', 'url' => 'javascript:alert(1)', 'platform' => '', 'allowed' => false],
        ['id' => 'host-rr-ok', 'url' => 'https://www.royalroad.com/fiction/1/x', 'platform' => 'royalroad', 'allowed' => true],
        ['id' => 'host-rr-wrong', 'url' => 'https://evil.example/fiction/1/x', 'platform' => 'royalroad', 'allowed' => false],
    ];
    foreach ($host_cases as $hc) {
        $section['total']++;
        $url = $hc['url'];
        $scheme_ok = (bool) preg_match('#^https?://#i', $url);
        $allowed = $scheme_ok && hw_import_url_host_allowed($url, $hc['platform']);
        $pass = $allowed === (bool) $hc['allowed'];
        $case = [
            'id' => $hc['id'],
            'status' => $pass ? 'pass' : 'fail',
            'checks' => [hw_import_test_check(
                'host_allowed',
                $pass,
                'Expected allowed=' . ($hc['allowed'] ? 'true' : 'false') . ' for ' . $url . ', got ' . ($allowed ? 'true' : 'false')
            )],
        ];
        $section['cases'][] = $case;
        if ($pass) {
            $section['passed']++;
        } else {
            $section['failed']++;
            $section['findings'][] = hw_import_test_finding($hc['id'], $case['checks'][0]['message'], 'url', 'high');
        }
    }

    return $section;
}

/**
 * Resolve the live URL import corpus for --live-smoke.
 *
 * Prefers tests/import/live-corpus.json (metadata-only entries across all
 * adapters). Falls back to the legacy RR/SH env/local.json behavior when no
 * corpus file exists, so existing local configs keep working.
 *
 * @return list<array{id:string,platform:string,url:string,expect?:array<string,mixed>}>
 */
function hw_import_test_live_corpus($theme_dir) {
    $corpus_path = $theme_dir . '/tests/import/live-corpus.json';
    if (is_readable($corpus_path)) {
        $json = json_decode((string) file_get_contents($corpus_path), true);
        if (is_array($json) && !empty($json['entries']) && is_array($json['entries'])) {
            $out = [];
            foreach ($json['entries'] as $entry) {
                if (is_array($entry) && !empty($entry['url']) && !empty($entry['platform'])) {
                    $out[] = $entry;
                }
            }
            if (!empty($out)) {
                return $out;
            }
        }
    }

    $legacy = hw_import_test_live_urls($theme_dir);
    $out = [];
    if ($legacy['royalroad'] !== '') {
        $out[] = ['id' => 'live-royalroad', 'platform' => 'royalroad', 'url' => $legacy['royalroad']];
    }
    if ($legacy['scribblehub'] !== '') {
        $out[] = ['id' => 'live-scribblehub', 'platform' => 'scribblehub', 'url' => $legacy['scribblehub']];
    }
    return $out;
}

/**
 * Resolve live RR/SH URLs from env, local JSON, then filters.
 *
 * @return array{royalroad:string,scribblehub:string}
 */
function hw_import_test_live_urls($theme_dir) {
    $out = [
        'royalroad' => (string) (getenv('HW_IMPORT_LIVE_RR_URL') ?: ''),
        'scribblehub' => (string) (getenv('HW_IMPORT_LIVE_SH_URL') ?: ''),
    ];
    $local = $theme_dir . '/tests/import/live-urls.local.json';
    if (is_readable($local)) {
        $json = json_decode((string) file_get_contents($local), true);
        if (is_array($json)) {
            if ($out['royalroad'] === '' && !empty($json['royalroad'])) {
                $out['royalroad'] = (string) $json['royalroad'];
            }
            if ($out['scribblehub'] === '' && !empty($json['scribblehub'])) {
                $out['scribblehub'] = (string) $json['scribblehub'];
            }
        }
    }
    if ($out['royalroad'] === '') {
        $out['royalroad'] = (string) apply_filters('hw_import_test_live_rr_url', '');
    }
    if ($out['scribblehub'] === '') {
        $out['scribblehub'] = (string) apply_filters('hw_import_test_live_sh_url', '');
    }
    return $out;
}

function hw_import_test_assert_url_meta(array $parsed, array $expect) {
    $checks = [];
    if (isset($expect['quality_tier'])) {
        $checks[] = hw_import_test_check(
            'quality_tier',
            (string) ($parsed['quality_tier'] ?? '') === (string) $expect['quality_tier'],
            'Expected quality_tier=' . $expect['quality_tier'] . ', got ' . ($parsed['quality_tier'] ?? '')
        );
    }
    if (isset($expect['platform'])) {
        $checks[] = hw_import_test_check(
            'platform',
            (string) ($parsed['platform'] ?? '') === (string) $expect['platform'],
            'Expected platform=' . $expect['platform'] . ', got ' . ($parsed['platform'] ?? '')
        );
    }
    if (isset($expect['author'])) {
        $checks[] = hw_import_test_check(
            'author',
            (string) ($parsed['author'] ?? '') === (string) $expect['author'],
            'Expected author="' . $expect['author'] . '", got "' . ($parsed['author'] ?? '') . '"'
        );
    }
    if (isset($expect['bodies_pending'])) {
        $checks[] = hw_import_test_check(
            'bodies_pending',
            (int) ($parsed['bodies_pending'] ?? 0) === (int) $expect['bodies_pending'],
            'Expected bodies_pending=' . $expect['bodies_pending'] . ', got ' . (int) ($parsed['bodies_pending'] ?? 0)
        );
    }
    if (!empty($expect['description_contains'])) {
        $desc = strtolower((string) ($parsed['description'] ?? ''));
        $needle = strtolower((string) $expect['description_contains']);
        $checks[] = hw_import_test_check(
            'description_contains',
            strpos($desc, $needle) !== false,
            'Expected description containing "' . $expect['description_contains'] . '"'
        );
    }
    if (!empty($expect['all_needs_review'])) {
        $all = true;
        foreach ((array) ($parsed['chapters'] ?? []) as $ch) {
            if (empty($ch['needs_review'])) {
                $all = false;
                break;
            }
        }
        $checks[] = hw_import_test_check('all_needs_review', $all, 'Expected every chapter needs_review=true');
    }
    return $checks;
}

function hw_import_test_assert_chapter_body(array $body, array $expect) {
    $checks = [];
    $title = (string) ($body['title'] ?? '');
    $content = (string) ($body['content'] ?? '');
    if (!empty($expect['title_contains'])) {
        $checks[] = hw_import_test_check(
            'title_contains',
            stripos($title, (string) $expect['title_contains']) !== false,
            'Expected title containing "' . $expect['title_contains'] . '", got "' . $title . '"'
        );
    }
    if (!empty($expect['content_must_contain'])) {
        foreach ((array) $expect['content_must_contain'] as $needle) {
            $checks[] = hw_import_test_check(
                'content_must_contain',
                stripos($content, (string) $needle) !== false,
                'Content must contain "' . $needle . '"'
            );
        }
    }
    if (!empty($expect['content_must_not_contain'])) {
        foreach ((array) $expect['content_must_not_contain'] as $bad) {
            $checks[] = hw_import_test_check(
                'content_must_not_contain',
                stripos($content, (string) $bad) === false,
                'Content must not contain "' . $bad . '"'
            );
        }
    }
    if (array_key_exists('truncation_expected', $expect) && function_exists('hw_import_url_detect_truncation')) {
        $trunc = hw_import_url_detect_truncation($content);
        $want = !empty($expect['truncation_expected']);
        $checks[] = hw_import_test_check(
            'truncation_expected',
            !empty($trunc['truncated']) === $want,
            'Expected truncation=' . ($want ? 'true' : 'false') . ', got ' . (!empty($trunc['truncated']) ? 'true' : 'false')
        );
    }
    return $checks;
}

function hw_import_test_assert_parsed(array $parsed, array $expect) {
    $checks = [];

    if (isset($expect['ok'])) {
        $checks[] = hw_import_test_check('ok', (bool) $expect['ok'] === !empty($parsed['ok']),
            'Expected ok=' . ($expect['ok'] ? 'true' : 'false') . ', got ' . (!empty($parsed['ok']) ? 'true' : 'false'));
    }

    if (isset($expect['title'])) {
        $checks[] = hw_import_test_check('title', (string) ($parsed['title'] ?? '') === (string) $expect['title'],
            'Expected title "' . $expect['title'] . '", got "' . ($parsed['title'] ?? '') . '"');
    }

    if (isset($expect['chapter_count'])) {
        $count = count((array) ($parsed['chapters'] ?? []));
        $checks[] = hw_import_test_check('chapter_count', $count === (int) $expect['chapter_count'],
            'Expected chapter_count=' . $expect['chapter_count'] . ", got {$count}");
    }

    if (isset($expect['chapter_count_min'])) {
        $count = count((array) ($parsed['chapters'] ?? []));
        $checks[] = hw_import_test_check('chapter_count_min', $count >= (int) $expect['chapter_count_min'],
            'Expected chapter_count>=' . $expect['chapter_count_min'] . ", got {$count}");
    }

    if (!empty($expect['chapter_titles'])) {
        $titles = array_map(function ($ch) { return (string) ($ch['title'] ?? ''); }, (array) ($parsed['chapters'] ?? []));
        $checks[] = hw_import_test_check('chapter_titles', $titles === (array) $expect['chapter_titles'],
            'Chapter titles mismatch. Expected ' . wp_json_encode($expect['chapter_titles']) . ', got ' . wp_json_encode($titles));
    }

    if (!empty($expect['chapter_titles_contains'])) {
        $titles = array_map(function ($ch) { return (string) ($ch['title'] ?? ''); }, (array) ($parsed['chapters'] ?? []));
        $haystack = strtolower(implode("\n", $titles));
        foreach ((array) $expect['chapter_titles_contains'] as $needle) {
            $checks[] = hw_import_test_check('chapter_titles_contains', strpos($haystack, strtolower((string) $needle)) !== false,
                'Expected chapter title containing "' . $needle . '" in ' . wp_json_encode($titles));
        }
    }

    if (isset($expect['zero_word_chapters'])) {
        $zero = 0;
        foreach ((array) ($parsed['chapters'] ?? []) as $ch) {
            if ((int) ($ch['word_count'] ?? 0) === 0) {
                $zero++;
            }
        }
        $checks[] = hw_import_test_check('zero_word_chapters', $zero <= (int) $expect['zero_word_chapters'],
            "Expected zero_word_chapters<={$expect['zero_word_chapters']}, got {$zero}");
    }

    if (isset($expect['min_word_count'])) {
        $wc = (int) ($parsed['word_count'] ?? 0);
        $checks[] = hw_import_test_check('min_word_count', $wc >= (int) $expect['min_word_count'],
            "Expected word_count>={$expect['min_word_count']}, got {$wc}");
    }

    if (!empty($expect['warnings_contains'])) {
        $warnings = strtolower(implode(' ', (array) ($parsed['warnings'] ?? [])));
        $needle = strtolower((string) $expect['warnings_contains']);
        $checks[] = hw_import_test_check('warnings_contains', strpos($warnings, $needle) !== false,
            'Expected warning containing "' . $expect['warnings_contains'] . '"');
    }

    if (!empty($expect['content_must_not_contain'])) {
        $all_content = '';
        foreach ((array) ($parsed['chapters'] ?? []) as $ch) {
            $all_content .= (string) ($ch['content'] ?? '');
        }
        foreach ((array) $expect['content_must_not_contain'] as $bad) {
            $checks[] = hw_import_test_check('content_must_not_contain', stripos($all_content, (string) $bad) === false,
                'Content must not contain "' . $bad . '"');
        }
    }

    if (!empty($expect['content_must_contain'])) {
        $all_content = '';
        foreach ((array) ($parsed['chapters'] ?? []) as $ch) {
            $all_content .= (string) ($ch['content'] ?? '');
        }
        foreach ((array) $expect['content_must_contain'] as $needle) {
            $checks[] = hw_import_test_check('content_must_contain', strpos($all_content, (string) $needle) !== false,
                'Content must contain "' . $needle . '"');
        }
    }

    return $checks;
}

function hw_import_test_check($field, $pass, $message) {
    return ['field' => $field, 'pass' => (bool) $pass, 'message' => $message];
}

/* ─── Trust / ownership enforce tests ─────────────────────────────── */

function hw_import_test_run_trust_gates() {
    $section = ['name' => 'trust', 'total' => 0, 'passed' => 0, 'failed' => 0, 'warned' => 0, 'cases' => [], 'findings' => []];

    $need = [
        'hw_story_is_import',
        'hw_publish_gate_import_ownership',
        'hw_story_discovery_eligible',
        'hw_story_trust_simhash64',
        'hw_story_trust_normalize_text',
        'hw_story_synopsis_text',
    ];
    foreach ($need as $fn) {
        $section['total']++;
        $pass = function_exists($fn);
        $section['cases'][] = ['id' => 'fn-' . $fn, 'status' => $pass ? 'pass' : 'fail'];
        if ($pass) {
            $section['passed']++;
        } else {
            $section['failed']++;
            $section['findings'][] = hw_import_test_finding('fn-' . $fn, "Missing function {$fn}", 'trust', 'critical');
        }
    }

    // Create throwaway imported story + chapter; assert ownership blocks publish gate.
    $section['total']++;
    $author = hw_import_test_find_creator_user_id();
    if ($author <= 0) {
        $section['warned']++;
        $section['cases'][] = ['id' => 'import-ownership-enforce', 'status' => 'warn', 'note' => 'No creator user'];
        $section['findings'][] = hw_import_test_finding('import-ownership-enforce', 'No creator user for trust smoke', 'trust', 'medium');
        return $section;
    }

    $story_id = wp_insert_post([
        'post_type' => 'story',
        'post_status' => 'draft',
        'post_title' => 'HW Trust Import Fixture ' . gmdate('His'),
        'post_author' => $author,
        'post_excerpt' => 'Synopsis for trust fixture.',
    ], true);
    if (is_wp_error($story_id) || !$story_id) {
        $section['failed']++;
        $section['cases'][] = ['id' => 'import-ownership-enforce', 'status' => 'fail'];
        $section['findings'][] = hw_import_test_finding('import-ownership-enforce', 'Could not create fixture story', 'trust', 'high');
        return $section;
    }
    $story_id = (int) $story_id;
    update_post_meta($story_id, 'hw_create_story_mode', 'import');
    update_post_meta($story_id, 'hw_import_source_type', 'url');
    update_post_meta($story_id, 'hw_import_ownership_status', 'unverified');
    update_post_meta($story_id, 'hw_story_synopsis', 'Synopsis for trust fixture.');
    update_post_meta($story_id, 'hw_story_content_rating', 'teen');

    $own = hw_publish_gate_import_ownership($story_id);
    $pass = empty($own['ok']) && (($own['gate'] ?? '') === 'review_required');
    $section['cases'][] = [
        'id' => 'import-ownership-enforce',
        'status' => $pass ? 'pass' : 'fail',
        'gate' => $own['gate'] ?? null,
    ];
    if ($pass) {
        $section['passed']++;
    } else {
        $section['failed']++;
        $section['findings'][] = hw_import_test_finding(
            'import-ownership-enforce',
            'Expected review_required for unverified import, got ' . wp_json_encode($own),
            'trust',
            'critical'
        );
    }

    // Fingerprint helpers
    $section['total']++;
    $sim = hw_story_trust_simhash64('The ember trail wound through the highland mist and ash.');
    $pass_fp = is_string($sim) && strlen($sim) === 16;
    $section['cases'][] = ['id' => 'simhash-shape', 'status' => $pass_fp ? 'pass' : 'fail', 'sim' => $sim];
    if ($pass_fp) {
        $section['passed']++;
    } else {
        $section['failed']++;
        $section['findings'][] = hw_import_test_finding('simhash-shape', 'SimHash should be 16 hex chars', 'trust', 'high');
    }

    // Cleanup fixture story
    wp_delete_post($story_id, true);

    return $section;
}

/* ─── Publish gate tests ──────────────────────────────────────────── */

function hw_import_test_run_publish_gate(array $manifest) {
    $section = ['name' => 'gate', 'total' => 0, 'passed' => 0, 'failed' => 0, 'warned' => 0, 'cases' => [], 'findings' => []];
    if (!function_exists('hw_import_compute_publish_gate')) {
        $section['findings'][] = hw_import_test_finding('gate-bootstrap', 'hw_import_compute_publish_gate not loaded', 'gate', 'critical');
        return $section;
    }

    foreach ((array) ($manifest['publish_gate_cases'] ?? []) as $case_def) {
        $section['total']++;
        $id = (string) ($case_def['id'] ?? 'gate-case');
        $status = (string) ($case_def['ownership_status'] ?? 'unverified');
        $expect = (string) ($case_def['expect_gate'] ?? 'allow');
        $mode = (string) ($case_def['gate_mode'] ?? '');

        $restore = null;
        if ($mode !== '') {
            $restore = hw_import_test_gate_mode($mode);
        }

        $gate = hw_import_compute_publish_gate($status);
        $pass = (string) ($gate['gate'] ?? '') === $expect;

        if ($restore !== null) {
            $restore();
        }

        $case = [
            'id' => $id,
            'status' => $pass ? 'pass' : 'fail',
            'ownership_status' => $status,
            'expected' => $expect,
            'actual' => (string) ($gate['gate'] ?? ''),
            'reasons' => (array) ($gate['reasons'] ?? []),
        ];
        $section['cases'][] = $case;

        if ($pass) {
            $section['passed']++;
        } else {
            $section['failed']++;
            $section['findings'][] = hw_import_test_finding(
                $id,
                "Publish gate expected {$expect} for {$status}, got " . ($gate['gate'] ?? 'null'),
                'gate',
                'high'
            );
        }
    }

    return $section;
}

function hw_import_test_gate_mode($mode) {
    $filter = function () use ($mode) {
        return $mode;
    };
    add_filter('hw_import_publish_gate_mode', $filter, 9999);
    return function () use ($filter) {
        remove_filter('hw_import_publish_gate_mode', $filter, 9999);
    };
}

/* ─── Endpoint smoke tests ────────────────────────────────────────── */

function hw_import_test_run_endpoint_smoke() {
    $section = ['name' => 'endpoint', 'total' => 0, 'passed' => 0, 'failed' => 0, 'warned' => 0, 'cases' => [], 'findings' => []];

    if (!defined('DOING_AJAX')) {
        define('DOING_AJAX', true);
    }

    $creator_id = hw_import_test_find_creator_user_id();
    if ($creator_id <= 0) {
        $section['warned']++;
        $section['findings'][] = hw_import_test_finding(
            'endpoint-setup',
            'No creator user found — endpoint smoke tests skipped',
            'endpoint',
            'medium'
        );
        return $section;
    }

    $cases = [
        [
            'id' => 'url-handlers-registered',
            'fn' => null,
            'setup' => null,
            'custom' => function () {
                $chapters_data = dirname(__DIR__) . '/PHP/HearthWriteAuthorDashboardChaptersData.php';
                if (is_readable($chapters_data)) {
                    require_once $chapters_data;
                }
                $need = [
                    'hw_import_ajax_parse_url',
                    'hw_import_ajax_fetch_url_chunk',
                    'hw_ad_ajax_chapter_import_parse',
                    'hw_ad_ajax_chapter_import_fetch_chunk',
                    'hw_import_parse_url',
                    'hw_import_url_fill_bodies',
                    'hw_import_validate_result',
                ];
                $missing = [];
                foreach ($need as $fn) {
                    if (!function_exists($fn)) {
                        $missing[] = $fn;
                    }
                }
                return [
                    'success' => empty($missing),
                    'data' => ['missing' => $missing],
                ];
            },
            'expect_success' => true,
        ],
        [
            'id' => 'parse-url-invalid',
            'fn' => 'hw_import_ajax_parse_url',
            'setup' => function () {
                hw_import_test_set_request(['url' => 'not-a-url', 'nonce' => wp_create_nonce('hw_create_story')]);
            },
            'expect_success' => false,
        ],
        [
            'id' => 'parse-paste-min-length',
            'fn' => 'hw_import_ajax_parse_paste',
            'setup' => function () {
                hw_import_test_set_request(['text' => 'too short', 'nonce' => wp_create_nonce('hw_create_story')]);
            },
            'expect_success' => false,
        ],
        [
            'id' => 'parse-paste-happy',
            'fn' => 'hw_import_ajax_parse_paste',
            'setup' => function () {
                $text = file_get_contents(dirname(__DIR__) . '/tests/import/fixtures/title-before-ch1.txt');
                hw_import_test_set_request(['text' => $text, 'nonce' => wp_create_nonce('hw_create_story')]);
            },
            'expect_success' => true,
            'expect_data_keys' => ['token', 'chapter_count', 'chapters'],
        ],
        [
            'id' => 'attest-without-session',
            'fn' => 'hw_import_ajax_attest_rights',
            'setup' => function () {
                hw_import_test_set_request([
                    'token' => 'invalid-token-xyz',
                    'attestation_accepted' => '1',
                    'nonce' => wp_create_nonce('hw_create_story'),
                ]);
            },
            'expect_success' => false,
        ],
        [
            'id' => 'commit-without-attestation',
            'fn' => 'hw_import_ajax_commit_draft',
            'setup' => function () use ($creator_id) {
                $token = wp_generate_password(32, false);
                set_transient('hw_import_' . $token, [
                    'user_id' => $creator_id,
                    'parsed' => ['title' => 'Test', 'chapters' => [], 'warnings' => []],
                ], HOUR_IN_SECONDS);
                hw_import_test_set_request([
                    'token' => $token,
                    'title' => 'Endpoint Smoke Story',
                    'ownership_confirmed' => '1',
                    'nonce' => wp_create_nonce('hw_create_story'),
                ]);
            },
            'expect_success' => false,
            'expect_code' => 'ownership_required',
            'cleanup' => function () {
                // transient cleaned on failed commit or manually
            },
        ],
    ];

    foreach ($cases as $case_def) {
        $section['total']++;
        wp_set_current_user($creator_id);

        if (isset($case_def['setup']) && is_callable($case_def['setup'])) {
            $case_def['setup']();
        }

        if (!empty($case_def['custom']) && is_callable($case_def['custom'])) {
            $response = $case_def['custom']();
        } else {
            $response = hw_import_test_capture_ajax($case_def['fn']);
        }
        $pass = hw_import_test_assert_ajax($response, $case_def);

        $case = [
            'id' => $case_def['id'],
            'status' => $pass ? 'pass' : 'fail',
            'response' => $response,
        ];
        $section['cases'][] = $case;

        if ($pass) {
            $section['passed']++;
        } else {
            $section['failed']++;
            $section['findings'][] = hw_import_test_finding(
                $case_def['id'],
                'Endpoint smoke test failed for ' . ($case_def['fn'] ?? $case_def['id']),
                'endpoint',
                'high'
            );
        }

        if (!empty($case_def['cleanup']) && is_callable($case_def['cleanup'])) {
            $case_def['cleanup']();
        }
    }

    // Full attestation → commit flow (creates a draft story; tagged for manual cleanup)
    $section['total']++;
    wp_set_current_user($creator_id);
    $flow = hw_import_test_run_commit_flow($creator_id);
    $section['cases'][] = $flow;
    if ($flow['status'] === 'pass') {
        $section['passed']++;
    } else {
        $section['failed']++;
        $section['findings'][] = hw_import_test_finding(
            'commit-flow',
            $flow['error'] ?? 'Commit flow failed',
            'endpoint',
            'high'
        );
    }

    // Empty-body commit must be rejected (no draft story created).
    $section['total']++;
    wp_set_current_user($creator_id);
    $empty = hw_import_test_run_commit_empty_rejected($creator_id);
    $section['cases'][] = $empty;
    if ($empty['status'] === 'pass') {
        $section['passed']++;
    } else {
        $section['failed']++;
        $section['findings'][] = hw_import_test_finding(
            'commit-empty-rejected',
            $empty['error'] ?? 'Empty commit rejection failed',
            'endpoint',
            'high'
        );
    }

    wp_set_current_user(0);
    return $section;
}

function hw_import_test_run_commit_flow($creator_id) {
    $text = file_get_contents(dirname(__DIR__) . '/tests/import/fixtures/title-before-ch1.txt');
    hw_import_test_set_request(['text' => $text, 'nonce' => wp_create_nonce('hw_create_story')]);
    $parsed = hw_import_test_capture_ajax('hw_import_ajax_parse_paste');
    if (empty($parsed['success']) || empty($parsed['data']['token'])) {
        return ['id' => 'commit-flow', 'status' => 'fail', 'error' => 'parse_paste did not return token'];
    }
    $token = $parsed['data']['token'];

    hw_import_test_set_request([
        'token' => $token,
        'attestation_accepted' => '1',
        'attestation_version' => 'v1.0',
        'nonce' => wp_create_nonce('hw_create_story'),
    ]);
    $attest = hw_import_test_capture_ajax('hw_import_ajax_attest_rights');
    if (empty($attest['success'])) {
        return ['id' => 'commit-flow', 'status' => 'fail', 'error' => 'attest_rights failed', 'attest' => $attest];
    }

    hw_import_test_set_request([
        'token' => $token,
        'title' => 'Import Test Draft ' . gmdate('Y-m-d H:i:s'),
        'description' => 'Created by hw-test-import-suite.php — safe to delete.',
        'ownership_confirmed' => '1',
        'nonce' => wp_create_nonce('hw_create_story'),
    ]);
    $commit = hw_import_test_capture_ajax('hw_import_ajax_commit_draft');
    if (empty($commit['success']) || empty($commit['data']['story_id'])) {
        return ['id' => 'commit-flow', 'status' => 'fail', 'error' => 'commit_draft failed', 'commit' => $commit];
    }

    $story_id = (int) $commit['data']['story_id'];
    $gate = get_post_meta($story_id, 'hw_import_publish_gate', true);
    $ownership = get_post_meta($story_id, 'hw_import_ownership_status', true);
    $chapters_created = (int) ($commit['data']['chapters_created'] ?? 0);
    if ($chapters_created < 1) {
        return ['id' => 'commit-flow', 'status' => 'fail', 'error' => 'commit created zero chapters', 'commit' => $commit];
    }
    if (empty($commit['data']['chapters_url']) && empty($commit['data']['redirect'])) {
        return ['id' => 'commit-flow', 'status' => 'fail', 'error' => 'commit missing chapters redirect', 'commit' => $commit];
    }

    return [
        'id' => 'commit-flow',
        'status' => 'pass',
        'story_id' => $story_id,
        'chapters_created' => $chapters_created,
        'first_chapter_id' => (int) ($commit['data']['first_chapter_id'] ?? 0),
        'publish_gate' => (string) $gate,
        'ownership_status' => (string) $ownership,
        'note' => 'Draft story created for smoke test — delete from dashboard if desired.',
    ];
}

function hw_import_test_run_commit_empty_rejected($creator_id) {
    $token = wp_generate_password(32, false);
    set_transient('hw_import_' . $token, [
        'user_id' => $creator_id,
        'source_type' => 'paste',
        'file_hash' => 'empty-commit-smoke',
        'attestation' => [
            'accepted' => true,
            'version' => 'v1.0',
            'timestamp' => time(),
        ],
        'ownership_status' => 'unverified',
        'parsed' => [
            'title' => 'Empty Commit Smoke',
            'description' => '',
            'chapters' => [
                [
                    'title' => 'Hollow Chapter',
                    'content' => '',
                    'order' => 1,
                    'word_count' => 0,
                    'needs_review' => true,
                    'review_reason' => 'Empty body',
                ],
            ],
            'word_count' => 0,
            'warnings' => [],
        ],
    ], HOUR_IN_SECONDS);

    hw_import_test_set_request([
        'token' => $token,
        'title' => 'Empty Commit Smoke',
        'ownership_confirmed' => '1',
        'nonce' => wp_create_nonce('hw_create_story'),
    ]);
    $commit = hw_import_test_capture_ajax('hw_import_ajax_commit_draft');
    delete_transient('hw_import_' . $token);

    if (!empty($commit['success'])) {
        $sid = (int) ($commit['data']['story_id'] ?? 0);
        if ($sid > 0) {
            wp_delete_post($sid, true);
        }
        return ['id' => 'commit-empty-rejected', 'status' => 'fail', 'error' => 'empty commit unexpectedly succeeded', 'commit' => $commit];
    }
    $code = (string) ($commit['data']['code'] ?? '');
    if ($code !== 'empty_chapters') {
        return ['id' => 'commit-empty-rejected', 'status' => 'fail', 'error' => 'expected empty_chapters code, got ' . $code, 'commit' => $commit];
    }
    return ['id' => 'commit-empty-rejected', 'status' => 'pass'];
}

function hw_import_test_capture_ajax($fn) {
    if (!function_exists($fn)) {
        return ['success' => false, 'data' => ['message' => "Function {$fn} not found"]];
    }

    $handler = function ($message, $title = '', $args = []) {
        if (is_array($message) && isset($message['body'])) {
            $message = $message['body'];
        }
        $output = is_string($message) ? $message : wp_json_encode($message);
        throw new HW_Import_Test_Ajax_Die($output);
    };

    add_filter('wp_die_ajax_handler', function () use ($handler) {
        return $handler;
    }, 99999);
    add_filter('wp_die_handler', function () use ($handler) {
        return $handler;
    }, 99999);

    ob_start();
    try {
        $fn();
        $raw = ob_get_clean();
        remove_all_filters('wp_die_ajax_handler');
        remove_all_filters('wp_die_handler');
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ['success' => false, 'data' => ['message' => 'No JSON die response', 'raw' => $raw]];
    } catch (HW_Import_Test_Ajax_Die $e) {
        $raw = ob_get_clean();
        remove_all_filters('wp_die_ajax_handler');
        remove_all_filters('wp_die_handler');
        $payload = $e->output !== '' ? $e->output : $raw;
        $decoded = json_decode($payload, true);
        if (!is_array($decoded)) {
            return ['success' => false, 'data' => ['message' => 'Non-JSON response', 'raw' => $payload]];
        }
        return $decoded;
    } catch (Throwable $e) {
        ob_end_clean();
        remove_all_filters('wp_die_ajax_handler');
        remove_all_filters('wp_die_handler');
        return ['success' => false, 'data' => ['message' => $e->getMessage()]];
    }
}

function hw_import_test_set_request(array $fields) {
    $_POST = $fields;
    $_REQUEST = array_merge($_REQUEST, $fields);
}

class HW_Import_Test_Ajax_Die extends Exception {
    public $output;

    public function __construct($output) {
        parent::__construct('AJAX die captured');
        $this->output = $output;
    }
}

function hw_import_test_assert_ajax($response, array $case_def) {
    $expect_success = !empty($case_def['expect_success']);
    $actual_success = !empty($response['success']);
    if ($expect_success !== $actual_success) {
        return false;
    }
    if (!$expect_success && !empty($case_def['expect_code'])) {
        $code = (string) ($response['data']['code'] ?? '');
        if ($code !== (string) $case_def['expect_code']) {
            return false;
        }
    }
    if ($expect_success && !empty($case_def['expect_data_keys'])) {
        foreach ((array) $case_def['expect_data_keys'] as $key) {
            if (!array_key_exists($key, (array) ($response['data'] ?? []))) {
                return false;
            }
        }
    }
    return true;
}

function hw_import_test_find_creator_user_id() {
    if (function_exists('hw_user_is_creator')) {
        $users = get_users(['number' => 50, 'orderby' => 'ID', 'order' => 'ASC']);
        foreach ($users as $user) {
            if (hw_user_is_creator((int) $user->ID)) {
                return (int) $user->ID;
            }
        }
    }
    $admins = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'order' => 'ASC']);
    return !empty($admins) ? (int) $admins[0]->ID : 0;
}

/* ─── Report helpers ──────────────────────────────────────────────── */

function hw_import_test_finding($id, $symptom, $area, $severity = 'medium', $evidence = '') {
    return [
        'id' => $id,
        'severity' => $severity,
        'confidence' => 'high',
        'feature_area' => $area,
        'symptom' => $symptom,
        'likely_root_cause' => '',
        'evidence' => $evidence,
    ];
}

function hw_import_test_print_report(array $report) {
    echo "=== HearthWrite Import Test Suite ===\n";
    echo 'Run ID: ' . $report['run_id'] . "\n";
    echo 'Status: ' . strtoupper($report['overall_status']) . "\n";
    echo 'Duration: ' . $report['duration_ms'] . "ms\n\n";

    $s = $report['summary'];
    echo "Summary: {$s['passed']}/{$s['total']} passed";
    if ($s['failed'] > 0) {
        echo ", {$s['failed']} failed";
    }
    if ($s['warned'] > 0) {
        echo ", {$s['warned']} warned";
    }
    echo " ({$s['pass_rate']}%)\n\n";

    foreach ($report['sections'] as $name => $sec) {
        echo "--- Section: {$name} ---\n";
        echo "  {$sec['passed']}/{$sec['total']} passed\n";
        foreach ((array) ($sec['cases'] ?? []) as $case) {
            $mark = ($case['status'] ?? '') === 'pass' ? '[PASS]' : (($case['status'] ?? '') === 'warn' ? '[WARN]' : '[FAIL]');
            echo "  {$mark} {$case['id']}\n";
            if (($case['status'] ?? '') !== 'pass' && !empty($case['checks'])) {
                foreach ($case['checks'] as $check) {
                    if (empty($check['pass'])) {
                        echo "         - {$check['message']}\n";
                    }
                }
            }
            if (($case['status'] ?? '') !== 'pass' && !empty($case['error'])) {
                echo "         - {$case['error']}\n";
            }
        }
        echo "\n";
    }

    if (!empty($report['findings'])) {
        echo "--- Findings ---\n";
        foreach ($report['findings'] as $f) {
            echo "  [{$f['severity']}] {$f['id']}: {$f['symptom']}\n";
        }
        echo "\n";
    }

    echo "Tip: use --json for machine-readable output suitable for automation reports.\n";
}

/* ─── Entrypoint ─────────────────────────────────────────────────── */

if (php_sapi_name() === 'cli' && !defined('HW_IMPORT_TEST_LIBRARY')) {
    exit((int) hw_import_test_main($argv));
}
