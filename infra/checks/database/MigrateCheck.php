<?php
/**
 * Schema migrate subcommand for hw-infra.php.
 *
 * Default is dry-run. Applying requires --apply so a fat-finger cannot alter
 * production. The theme's auto-migrate on init still catches up a host that
 * never runs this; the CLI exists so a deploy can see and apply the pending
 * steps before traffic does.
 */
function hw_infra_run_migrate(HwInfra_Report $report, array $opts = []): HwInfra_Report {
    $apply = !empty($opts['apply']);
    $dry_run = !$apply;

    if (!HwInfra_Bootstrap::loadWordPress()) {
        $report->addCheck('migrate', HwInfra_Status::FAIL, 'wp-load.php unavailable');
        return $report;
    }

    if (!function_exists('hw_schema_migrate')) {
        $report->addCheck('migrate', HwInfra_Status::FAIL, 'hw_schema_migrate() missing — is the child theme loaded?');
        return $report;
    }

    $before = function_exists('hw_schema_applied_version') ? hw_schema_applied_version() : 0;
    $expected = defined('HW_SCHEMA_VERSION') ? (int) HW_SCHEMA_VERSION : 0;

    $report->addCheck(
        'schema_version',
        $before >= $expected ? HwInfra_Status::PASS : HwInfra_Status::WARNING,
        sprintf('applied %d, expected %d', $before, $expected)
    );

    $result = hw_schema_migrate(['dry_run' => $dry_run]);
    $status = (string) ($result['status'] ?? 'error');

    foreach ((array) ($result['steps'] ?? []) as $step) {
        $id = (int) ($step['id'] ?? 0);
        $label = (string) ($step['label'] ?? '');
        $step_status = (string) ($step['status'] ?? '');
        $detail = isset($step['error'])
            ? (string) $step['error']
            : (isset($step['notes']) ? wp_json_encode($step['notes']) : '');
        $sev = $step_status === 'failed' ? HwInfra_Status::FAIL : HwInfra_Status::PASS;
        $report->addFinding(
            $sev,
            sprintf('Migration %04d — %s', $id, $label),
            trim($step_status . ($detail !== '' ? ': ' . $detail : ''))
        );
    }

    if ($status === 'ok' || $status === 'locked') {
        $check_status = $status === 'locked' ? HwInfra_Status::WARNING : HwInfra_Status::PASS;
    } else {
        $check_status = HwInfra_Status::FAIL;
    }

    $report->addCheck(
        'migrate',
        $check_status,
        ($dry_run ? '[dry-run] ' : '[applied] ') . (string) ($result['message'] ?? $status),
        [
            'applied_before' => (int) ($result['applied_before'] ?? $before),
            'applied_after' => (int) ($result['applied_after'] ?? $before),
            'dry_run' => $dry_run,
        ]
    );

    // Persist a machine-readable trail next to the other infra reports.
    $path = HwInfra_Bootstrap::reportsDir() . DIRECTORY_SEPARATOR . 'schema-migrate.json';
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0775, true);
    }
    file_put_contents(
        $path,
        wp_json_encode([
            'timestamp' => gmdate('c'),
            'dry_run' => $dry_run,
            'result' => $result,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
    );

    return $report;
}
