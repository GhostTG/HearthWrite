#!/usr/bin/env php
<?php
/**
 * Cut line ranges out of a theme module into a new module.
 *
 * Splitting a 3,000-line file by hand is how you lose a function. This does the
 * extraction mechanically from the cut lines in docs/module-split-plan-phase2.md,
 * writes the new file with a header, and removes the moved lines from the
 * source in one pass so ranges cannot shift underneath each other.
 *
 * Ranges are 1-based and inclusive, matching the plan document.
 *
 * Usage:
 *   php infra/bin/hw-split-module.php <source> <target> <header-file> <range>[,<range>...]
 *   php infra/bin/hw-split-module.php ... --keep    extract without removing from source
 *
 * Example:
 *   php infra/bin/hw-split-module.php HearthWriteProfile.php HearthWriteProfileAjax.php \
 *       /tmp/header.txt 3202-3350
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$argv_list = $argv ?? [];
$args = array_values(array_filter(array_slice($argv_list, 1), static fn($a) => $a !== '--keep'));
$keep = in_array('--keep', $argv_list, true);

if (count($args) < 4) {
    fwrite(STDERR, "usage: hw-split-module.php <source> <target> <header-file> <ranges>\n");
    exit(2);
}

[$source_name, $target_name, $header_file, $range_spec] = $args;

$php_dir = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
$source = $php_dir . '/' . $source_name;
if (!is_readable($source) && is_readable($php_dir . '/manifest.php')) {
    if (!defined('ABSPATH')) {
        define('ABSPATH', dirname(__DIR__, 2) . '/');
    }
    $manifest = require $php_dir . '/manifest.php';
    if (is_array($manifest) && isset($manifest[$source_name])) {
        $source = $php_dir . '/' . $manifest[$source_name];
    }
}
$target = str_contains($target_name, '/')
    ? $php_dir . '/' . $target_name
    : dirname($source) . '/' . $target_name;

if (!is_readable($source)) {
    fwrite(STDERR, "source not readable: {$source}\n");
    exit(1);
}
if (file_exists($target)) {
    fwrite(STDERR, "target already exists: {$target}\n");
    exit(1);
}
if (!is_readable($header_file)) {
    fwrite(STDERR, "header not readable: {$header_file}\n");
    exit(1);
}

$raw = file_get_contents($source);
$eol = strpos($raw, "\r\n") !== false ? "\r\n" : "\n";
$lines = preg_split('/\r\n|\n/', $raw);

$ranges = [];
foreach (explode(',', $range_spec) as $chunk) {
    if (!preg_match('/^(\d+)-(\d+)$/', trim($chunk), $m)) {
        fwrite(STDERR, "bad range: {$chunk}\n");
        exit(2);
    }
    $ranges[] = [(int) $m[1], (int) $m[2]];
}

$extracted = [];
$remove = [];
foreach ($ranges as [$from, $to]) {
    if ($from < 1 || $to > count($lines) || $from > $to) {
        fwrite(STDERR, "range {$from}-{$to} out of bounds (file has " . count($lines) . " lines)\n");
        exit(2);
    }
    for ($i = $from; $i <= $to; $i++) {
        $extracted[] = $lines[$i - 1];
        $remove[$i] = true;
    }
    $extracted[] = '';
}

// The header file comes from a different editor than the module, so normalise it
// to the module's line endings. Otherwise the new file is born with mixed EOLs
// and PHPCS's Internal.LineEndings.Mixed fires on it.
$header = rtrim((string) file_get_contents($header_file));
$header = implode($eol, preg_split('/\r\n|\n|\r/', $header) ?: []);
$body = rtrim(implode($eol, $extracted));

file_put_contents($target, $header . $eol . $eol . $body . $eol);

if (!$keep) {
    $kept = [];
    foreach ($lines as $index => $line) {
        if (!isset($remove[$index + 1])) {
            $kept[] = $line;
        }
    }
    // Collapse the runs of blank lines a cut leaves behind.
    $collapsed = [];
    $blanks = 0;
    foreach ($kept as $line) {
        if (trim($line) === '') {
            if (++$blanks > 2) {
                continue;
            }
        } else {
            $blanks = 0;
        }
        $collapsed[] = $line;
    }
    file_put_contents($source, rtrim(implode($eol, $collapsed)) . $eol);
}

printf(
    "%s -> %s (%d lines moved, source now %d lines)%s",
    $source_name,
    $target_name,
    count($extracted),
    count(preg_split('/\r\n|\n/', (string) file_get_contents($source))),
    PHP_EOL
);
