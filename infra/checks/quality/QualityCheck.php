<?php
/**
 * Code quality gate: PHPUnit suites, PHPStan, PHPCS errors, PHPCS ratchet.
 *
 * Kept out of `hw-infra.php all` on purpose. `all` is the daily ops probe and
 * must stay fast; this one takes a couple of minutes and belongs on the
 * pre-merge path (`hw-infra.php test`).
 */

/**
 * Run a command and capture its exit code plus tail of output.
 *
 * @param string $command
 * @return array{code:int,output:string}
 */
function hw_quality_run(string $command): array {
    $output = [];
    $code = 0;
    exec($command . ' 2>&1', $output, $code);
    return [
        'code' => (int) $code,
        'output' => implode("\n", array_slice($output, -25)),
    ];
}

/**
 * Last non-empty line of a command's output, for a one-line report message.
 */
function hw_quality_summary_line(string $output): string {
    $lines = array_filter(array_map('trim', explode("\n", $output)), static fn($l) => $l !== '');
    $last = end($lines);
    return $last === false ? '' : (string) $last;
}

function hw_infra_run_quality(HwInfra_Report $report): void {
    $repo_root = dirname(__DIR__, 3);
    $php = escapeshellarg(PHP_BINARY);

    if (!is_readable($repo_root . '/vendor/autoload.php')) {
        $report->addCheck(
            'composer_install',
            HwInfra_Status::FAIL,
            'vendor/ missing — run: php composer.phar install'
        );
        return;
    }
    $report->addCheck('composer_install', HwInfra_Status::PASS, 'vendor/ present');

    $phpunit = escapeshellarg($repo_root . '/vendor/bin/phpunit');

    // Unit suite: fast, no database.
    $unit = hw_quality_run($php . ' ' . $phpunit . ' -c '
        . escapeshellarg($repo_root . '/phpunit-unit.xml.dist'));
    $report->addCheck(
        'phpunit_unit',
        $unit['code'] === 0 ? HwInfra_Status::PASS : HwInfra_Status::FAIL,
        hw_quality_summary_line($unit['output']),
        $unit['code'] === 0 ? [] : ['detail' => $unit['output']]
    );

    // Integration suite: needs the throwaway test database (see tests/README.md).
    $integration = hw_quality_run($php . ' ' . $phpunit . ' -c '
        . escapeshellarg($repo_root . '/phpunit-integration.xml.dist'));
    if ($integration['code'] === 0) {
        $report->addCheck('phpunit_integration', HwInfra_Status::PASS, hw_quality_summary_line($integration['output']));
    } elseif (stripos($integration['output'], 'Unknown database') !== false
        || stripos($integration['output'], "Can't connect") !== false
        || stripos($integration['output'], 'Access denied') !== false) {
        $report->addCheck(
            'phpunit_integration',
            HwInfra_Status::WARNING,
            'test database unreachable — see tests/README.md',
            ['detail' => $integration['output']]
        );
    } else {
        $report->addCheck(
            'phpunit_integration',
            HwInfra_Status::FAIL,
            hw_quality_summary_line($integration['output']),
            ['detail' => $integration['output']]
        );
    }

    // PHPStan against the committed baseline.
    $phpstan = hw_quality_run($php . ' ' . escapeshellarg($repo_root . '/vendor/bin/phpstan')
        . ' analyse --memory-limit=2G --no-progress --error-format=raw');
    $report->addCheck(
        'phpstan',
        $phpstan['code'] === 0 ? HwInfra_Status::PASS : HwInfra_Status::FAIL,
        $phpstan['code'] === 0 ? 'no errors above baseline' : 'new static analysis errors',
        $phpstan['code'] === 0 ? [] : ['detail' => $phpstan['output']]
    );

    // PHPCS error-severity findings must stay at zero.
    $phpcs = hw_quality_run($php . ' ' . escapeshellarg($repo_root . '/vendor/bin/phpcs')
        . ' --report=summary --warning-severity=0 --no-colors');
    $report->addCheck(
        'phpcs_errors',
        $phpcs['code'] === 0 ? HwInfra_Status::PASS : HwInfra_Status::FAIL,
        $phpcs['code'] === 0 ? 'no error-severity findings' : 'error-severity findings present',
        $phpcs['code'] === 0 ? [] : ['detail' => $phpcs['output']]
    );

    // Warning backlog may shrink, never grow.
    $ratchet = hw_quality_run($php . ' ' . escapeshellarg($repo_root . '/infra/bin/hw-phpcs-ratchet.php'));
    $report->addCheck(
        'phpcs_ratchet',
        $ratchet['code'] === 0 ? HwInfra_Status::PASS : HwInfra_Status::FAIL,
        hw_quality_summary_line($ratchet['output']),
        $ratchet['code'] === 0 ? [] : ['detail' => $ratchet['output']]
    );
}
