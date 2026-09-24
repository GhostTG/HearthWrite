#!/usr/bin/env php
<?php
/**
 * Print staging/production parity checklist (read-only).
 *
 * Usage: php infra/bin/hw-staging-checklist.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$repo = dirname(__DIR__, 2);
$ok = true;
$lines = [];

$check = static function (string $label, bool $pass, string $hint = '') use (&$lines, &$ok): void {
    if (!$pass) {
        $ok = false;
    }
    $mark = $pass ? 'OK' : 'TODO';
    $lines[] = sprintf('[%s] %s%s', $mark, $label, $hint !== '' ? " — {$hint}" : '');
};

$wp_config = $repo . DIRECTORY_SEPARATOR . 'wp-config.php';
$sample = $repo . DIRECTORY_SEPARATOR . 'wp-config-sample.php';
$flag = false;
if (is_readable($wp_config)) {
    $src = (string) file_get_contents($wp_config);
    $flag = (bool) preg_match("/define\s*\(\s*['\"]KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP['\"]\s*,\s*true\s*\)/i", $src);
}
$check('KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP=true in wp-config.php', $flag, 'see docs/backend-platform.md');

$check(
    'wp-config-sample documents loader + optional DISABLE_WP_CRON',
    is_readable($sample) && str_contains((string) file_get_contents($sample), 'KCHW_HW_LOAD_CHILD_HEARTHWRITE_PHP')
);

$check('Cron ping script present', is_readable(dirname(__DIR__) . '/bin/hw-cron-ping.ps1'));
$check('Cron ping shell present', is_readable(dirname(__DIR__) . '/bin/hw-cron-ping.sh'));
$check('Off-site backup example present', is_readable(dirname(__DIR__) . '/bin/hw-backup-offsite.ps1.example'));
$check('Restore drill present', is_readable(dirname(__DIR__) . '/bin/hw-backup-restore-drill.php'));
$check('Merge smoke present', is_readable(dirname(__DIR__) . '/bin/hw-merge-smoke.php'));
$check('Uptime probe present', is_readable(dirname(__DIR__) . '/bin/hw-uptime-check.php'));
$check('Static CI workflow present', is_readable($repo . '/.github/workflows/infra-static.yml'));
$check('Browser smoke workflow present', is_readable($repo . '/.github/workflows/infra-browser-smoke.yml'));
$check('urls.local.json.example present', is_readable(dirname(__DIR__) . '/config/urls.local.json.example'));

// The repo root is the web root, so every developer file is a candidate URL.
// These denials are what stop infra/backups/ from serving a browsable list of
// database dumps. Presence is checkable here; whether the server honours them
// is not, which is why item 7 below exists.
$check('infra/ HTTP denial present', is_readable(dirname(__DIR__) . '/.htaccess'));
$check('tests/ HTTP denial present', is_readable($repo . '/tests/.htaccess'));
$check('vendor/ HTTP denial present', is_readable($repo . '/vendor/.htaccess'));
$check('ACTIVE_SNIPPETS.md present', is_readable($repo . '/ACTIVE_SNIPPETS.md'));
$check('ops-runbook.md present', is_readable($repo . '/docs/ops-runbook.md'));

$php_ver = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
$check('PHP runtime is 8.2+ (CI uses 8.2)', version_compare(PHP_VERSION, '8.2.0', '>='), "this host: {$php_ver}");

echo "HearthWrite staging / production parity checklist\n";
echo str_repeat('-', 48) . "\n";
foreach ($lines as $line) {
    echo $line . "\n";
}
echo str_repeat('-', 48) . "\n";
echo $ok ? "OVERALL: PASS (artifacts present)\n" : "OVERALL: TODO (fill gaps above)\n";
echo "\nHuman steps still required:\n";
echo "  1. Ensure Windows task HearthWrite-WP-Cron (or Linux crontab) keeps pinging wp-cron.php\n";
echo "  2. Schedule nightly hw-backup-offsite.ps1 (OffsiteDir outside the repo)\n";
echo "  3. Re-run restore drill after major schema changes: php infra/bin/hw-backup-restore-drill.php\n";
echo "  4. Set GitHub secret HW_BASE_URL for nightly Playwright smoke\n";
echo "  5. Staging: same loader flag + PHP 8.2 as CI before prod flip\n";
echo "  6. Before deploy: php infra/bin/hw-merge-smoke.php (must PASS)\n";
echo "  7. Confirm private paths are refused on the real host: `hw-infra.php health` -> private_paths.\n";
echo "     The denials are .htaccess files, so they do nothing under nginx or with\n";
echo "     AllowOverride None. On those hosts, deny /infra/, /tests/, and /vendor/ in the\n";
echo "     server config instead, or move the repo root below the web root.\n";

exit($ok ? 0 : 1);
