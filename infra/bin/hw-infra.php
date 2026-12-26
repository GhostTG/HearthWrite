#!/usr/bin/env php
<?php
/**
 * HearthWrite infrastructure CLI.
 *
 * Usage:
 *   php infra/bin/hw-infra.php health|drift|integrity|perf|test|migrate|report|all [--json] [--ci]
 *   php infra/bin/hw-infra.php migrate [--dry-run|--apply] [--json]
 *
 * `test` runs the code quality gate (PHPUnit, PHPStan, PHPCS). It is excluded
 * from `all`/`report` so the daily ops probe stays fast.
 *
 * `migrate` defaults to dry-run. Pass `--apply` to run pending schema migrations.
 *
 * Exit: 0 = pass/warning, 1 = fail.
 * --ci: also fail on path_case warnings and active WPCode paste overlaps (deploy gate).
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(2);
}

$GLOBALS['hw_infra_completed'] = false;
register_shutdown_function(static function (): void {
    if (empty($GLOBALS['hw_infra_completed'])) {
        fwrite(STDERR, "hw-infra aborted before completion (e.g. wp_die or fatal DB error)\n");
        exit(1);
    }
});

$infra_root = dirname(__DIR__);
require $infra_root . '/lib/Status.php';
require $infra_root . '/lib/Report.php';
require $infra_root . '/lib/Bootstrap.php';
require $infra_root . '/lib/PhpFunctions.php';
require $infra_root . '/lib/AjaxInventory.php';
require $infra_root . '/lib/SnapshotState.php';
require $infra_root . '/checks/health/HealthCheck.php';
require $infra_root . '/checks/architecture/DriftCheck.php';
require $infra_root . '/checks/database/IntegrityCheck.php';
require $infra_root . '/checks/database/MigrateCheck.php';
require $infra_root . '/checks/perf/PerfCheck.php';
require $infra_root . '/checks/quality/QualityCheck.php';

$args = array_slice($argv ?? [], 1);
$as_json = in_array('--json', $args, true);
$as_ci = in_array('--ci', $args, true);
$apply_migrate = in_array('--apply', $args, true);
// --dry-run is the default for migrate; keep the flag so scripts can be explicit.
$args = array_values(array_filter(
    $args,
    static fn($a) => !in_array($a, ['--json', '--ci', '--apply', '--dry-run'], true)
));
$cmd = $args[0] ?? 'report';

$reports_dir = HwInfra_Bootstrap::reportsDir();
$aggregate = [];

$run = static function (string $name, callable $fn) use ($reports_dir, &$aggregate, $as_json): HwInfra_Report {
    $report = new HwInfra_Report('HearthWrite ' . $name);
    $fn($report);
    $path = $report->write($reports_dir, strtolower(str_replace(' ', '-', $name)));
    $aggregate[strtolower($name)] = $report->toArray();
    if (!$as_json) {
        $report->printHuman();
        echo "Wrote {$path}\n\n";
    }
    return $report;
};

$overall = HwInfra_Status::PASS;
$reports = [];

switch ($cmd) {
    case 'health':
        $reports[] = $run('Health', 'hw_infra_run_health');
        break;
    case 'drift':
        $reports[] = $run('Architecture Drift', 'hw_infra_run_drift');
        break;
    case 'integrity':
        $reports[] = $run('Database Integrity', 'hw_infra_run_integrity');
        break;
    case 'perf':
        $reports[] = $run('Performance', 'hw_infra_run_perf');
        break;
    case 'test':
    case 'quality':
        $reports[] = $run('Code Quality', 'hw_infra_run_quality');
        break;
    case 'migrate':
        $reports[] = $run('Schema Migrate', static function (HwInfra_Report $report) use ($apply_migrate): void {
            hw_infra_run_migrate($report, ['apply' => $apply_migrate]);
        });
        break;
    case 'all':
    case 'report':
        $reports[] = $run('Health', 'hw_infra_run_health');
        $reports[] = $run('Architecture Drift', 'hw_infra_run_drift');
        $reports[] = $run('Database Integrity', 'hw_infra_run_integrity');
        $reports[] = $run('Performance', 'hw_infra_run_perf');
        break;
    default:
        fwrite(STDERR, "Unknown command: {$cmd}\n");
        exit(2);
}

foreach ($reports as $r) {
    $overall = HwInfra_Status::worst([$overall, $r->overall()]);
}

if ($as_ci) {
    $overall = hw_infra_apply_ci_gates($aggregate, $overall);
}

$banner = hw_infra_central_banner($aggregate, $overall);
$banner_path = $reports_dir . DIRECTORY_SEPARATOR . 'central-health.txt';
if (!is_dir($reports_dir)) {
    mkdir($reports_dir, 0775, true);
}
file_put_contents($banner_path, $banner);
file_put_contents(
    $reports_dir . DIRECTORY_SEPARATOR . 'central-health.json',
    json_encode([
        'overall_status' => $overall,
        'ci_mode' => $as_ci,
        'timestamp' => gmdate('c'),
        'sections' => $aggregate,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
);

if ($as_json) {
    echo json_encode(['overall_status' => $overall, 'ci_mode' => $as_ci, 'sections' => $aggregate], JSON_PRETTY_PRINT) . "\n";
} elseif ($cmd === 'report' || $cmd === 'all') {
    echo $banner;
}

$GLOBALS['hw_infra_completed'] = true;
exit(HwInfra_Status::exitCode($overall === HwInfra_Status::FAIL ? HwInfra_Status::FAIL : HwInfra_Status::PASS));

/**
 * CI gates: treat Linux-breaking path_case and active WPCode pastes as FAIL.
 *
 * @param array<string,mixed> $aggregate
 */
function hw_infra_apply_ci_gates(array $aggregate, string $overall): string {
    $statuses = [$overall];
    $arch = $aggregate['architecture drift']['checks'] ?? [];
    foreach (['path_case', 'wpcode_overlap'] as $key) {
        $st = (string) ($arch[$key]['status'] ?? '');
        if ($st === HwInfra_Status::FAIL) {
            $statuses[] = HwInfra_Status::FAIL;
        }
        if ($key === 'path_case' && $st === HwInfra_Status::WARNING) {
            $statuses[] = HwInfra_Status::FAIL;
            fwrite(STDERR, "[ci] path_case warning elevated to FAIL (case-sensitive hosts)\n");
        }
        if ($key === 'wpcode_overlap' && $st === HwInfra_Status::FAIL) {
            fwrite(STDERR, "[ci] active WPCode paste overlap is FAIL\n");
        }
    }
    return HwInfra_Status::worst($statuses);
}

/**
 * @param array<string,mixed> $aggregate
 */
function hw_infra_central_banner(array $aggregate, string $overall): string {
    $lines = [];
    $lines[] = str_repeat('=', 48);
    $lines[] = '              HEARTHWRITE HEALTH';
    $lines[] = str_repeat('=', 48);
    $lines[] = '';

    $pick = static function (array $agg, string $section, string $check) {
        return $agg[$section]['checks'][$check]['status'] ?? 'skip';
    };

    $mark = static function (string $status): string {
        return match ($status) {
            'pass' => '✓',
            'warning' => '⚠',
            'fail' => '✗',
            default => '·',
        };
    };

    if (isset($aggregate['health'])) {
        $lines[] = 'APPLICATION';
        foreach (['wordpress', 'php_lint', 'database', 'http_routes'] as $k) {
            $s = $pick($aggregate, 'health', $k);
            $lines[] = sprintf('%s %s', $mark($s), $k);
        }
        $lines[] = '';
    }
    if (isset($aggregate['architecture drift'])) {
        $lines[] = 'ARCHITECTURE';
        foreach (['duplicate_functions', 'wpcode_overlap', 'path_case', 'child_loader_flag'] as $k) {
            $s = $pick($aggregate, 'architecture drift', $k);
            $lines[] = sprintf('%s %s', $mark($s), $k);
        }
        $lines[] = '';
    }
    if (isset($aggregate['database integrity'])) {
        $lines[] = 'DATABASE';
        foreach (['orphaned_chapters', 'stories_without_authors', 'orphan_hw_rows'] as $k) {
            $s = $pick($aggregate, 'database integrity', $k);
            $lines[] = sprintf('%s %s', $mark($s), $k);
        }
        $lines[] = '';
    }
    if (isset($aggregate['performance'])) {
        $lines[] = 'PERFORMANCE';
        foreach (array_keys($aggregate['performance']['checks'] ?? []) as $k) {
            if (str_starts_with($k, 'query_budget') || str_starts_with($k, 'snapshot') || str_starts_with($k, 'cron')) {
                $s = $pick($aggregate, 'performance', $k);
                $lines[] = sprintf('%s %s', $mark($s), $k);
            }
        }
        $lines[] = '';
    }

    $lines[] = str_repeat('=', 48);
    $lines[] = 'OVERALL STATUS: ' . strtoupper($overall);
    $lines[] = str_repeat('=', 48);
    $lines[] = '';
    return implode("\n", $lines);
}
