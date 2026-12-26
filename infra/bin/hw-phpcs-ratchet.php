#!/usr/bin/env php
<?php
/**
 * PHPCS ratchet.
 *
 * PHPCS has no baseline feature, and this tree carries a large backlog of
 * warning-level findings (unescaped output, unsanitized input, interpolated
 * identifiers). Blocking CI on the absolute count would be a wall, so instead
 * the per-sniff counts are recorded and this tool fails when any of them grows.
 * The backlog can only shrink.
 *
 * Usage:
 *   php infra/bin/hw-phpcs-ratchet.php            check against the baseline
 *   php infra/bin/hw-phpcs-ratchet.php --update   record current counts
 *   php infra/bin/hw-phpcs-ratchet.php --json     machine-readable result
 *
 * Exit: 0 = at or below baseline, 1 = a sniff count grew, 2 = could not run.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(2);
}

$repo_root = dirname(__DIR__, 2);
$baseline_path = $repo_root . '/infra/baselines/phpcs-ratchet.json';

$args = array_slice($argv ?? [], 1);
$update = in_array('--update', $args, true);
$as_json = in_array('--json', $args, true);

$phpcs = $repo_root . '/vendor/bin/phpcs';
if (!is_readable($phpcs)) {
    fwrite(STDERR, "PHPCS not installed. Run: php composer.phar install\n");
    exit(2);
}

$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($phpcs) . ' --report=json --no-colors';
$raw = shell_exec($command);
if (!is_string($raw) || $raw === '') {
    fwrite(STDERR, "PHPCS produced no output.\n");
    exit(2);
}

// PHPCS prints the JSON document between the first '{' and last '}'; strip progress/timing lines around it.
$brace = strpos($raw, '{');
$end_brace = strrpos($raw, '}');
$decoded = ($brace === false || $end_brace === false || $end_brace < $brace)
    ? null
    : json_decode(substr($raw, $brace, $end_brace - $brace + 1), true);
if (!is_array($decoded) || !isset($decoded['files'])) {
    fwrite(STDERR, "Could not parse PHPCS JSON report.\n");
    exit(2);
}

$counts = [];
$errors = 0;
foreach ((array) $decoded['files'] as $messages) {
    foreach ((array) ($messages['messages'] ?? []) as $message) {
        $source = (string) ($message['source'] ?? 'unknown');
        $counts[$source] = ($counts[$source] ?? 0) + 1;
        if (($message['type'] ?? '') === 'ERROR') {
            $errors++;
        }
    }
}
ksort($counts);

if ($update) {
    $payload = [
        'generated' => gmdate('c'),
        'note' => 'Per-sniff PHPCS counts. These may shrink, never grow. Update with --update after a genuine cleanup.',
        'total' => array_sum($counts),
        'counts' => $counts,
    ];
    if (!is_dir(dirname($baseline_path))) {
        mkdir(dirname($baseline_path), 0775, true);
    }
    file_put_contents(
        $baseline_path,
        json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
    );
    printf('Recorded %d findings across %d sniffs to %s%s', array_sum($counts), count($counts), $baseline_path, PHP_EOL);
    exit(0);
}

if (!is_readable($baseline_path)) {
    fwrite(STDERR, "No baseline at {$baseline_path}. Create one with --update.\n");
    exit(2);
}

$baseline = json_decode((string) file_get_contents($baseline_path), true);
$allowed = is_array($baseline) ? (array) ($baseline['counts'] ?? []) : [];

$grew = [];
$shrank = [];
foreach ($counts as $source => $count) {
    $limit = (int) ($allowed[$source] ?? 0);
    if ($count > $limit) {
        $grew[$source] = ['baseline' => $limit, 'current' => $count];
    } elseif ($count < $limit) {
        $shrank[$source] = ['baseline' => $limit, 'current' => $count];
    }
}
foreach ($allowed as $source => $limit) {
    if (!isset($counts[$source]) && (int) $limit > 0) {
        $shrank[$source] = ['baseline' => (int) $limit, 'current' => 0];
    }
}

$status = $grew ? 'fail' : 'pass';

if ($as_json) {
    echo json_encode([
        'status' => $status,
        'phpcs_errors' => $errors,
        'total' => array_sum($counts),
        'baseline_total' => (int) ($baseline['total'] ?? 0),
        'grew' => $grew,
        'shrank' => $shrank,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit($grew ? 1 : 0);
}

printf('PHPCS ratchet: %d findings (baseline %d), %d error-level%s',
    array_sum($counts), (int) ($baseline['total'] ?? 0), $errors, PHP_EOL);

foreach ($shrank as $source => $delta) {
    printf('  improved  %-62s %d -> %d%s', $source, $delta['baseline'], $delta['current'], PHP_EOL);
}
foreach ($grew as $source => $delta) {
    printf('  REGRESSED %-62s %d -> %d%s', $source, $delta['baseline'], $delta['current'], PHP_EOL);
}

if ($grew) {
    fwrite(STDERR, PHP_EOL . 'New PHPCS findings introduced. Fix them, or run with --update if the' . PHP_EOL
        . 'increase is genuinely intended.' . PHP_EOL);
    exit(1);
}

if ($shrank) {
    printf('%sBacklog shrank. Run with --update to lock in the improvement.%s', PHP_EOL, PHP_EOL);
}

exit(0);
