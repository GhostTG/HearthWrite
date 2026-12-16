#!/usr/bin/env php
<?php
/**
 * Print a module's top-level structure with line numbers, for planning splits.
 *
 * Uses the same line-splitting PHP itself uses, which is the point: PowerShell's
 * Select-String and PHP disagree about line numbers on some of these files, and
 * cutting on the wrong number produces an unbalanced brace and a fatal.
 *
 * Usage: php infra/bin/hw-module-map.php HearthWriteProfile.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$name = $argv[1] ?? '';
if ($name === '') {
    fwrite(STDERR, "usage: hw-module-map.php <module.php>\n");
    exit(2);
}

$php_dir = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP';
$path = $php_dir . '/' . $name;
if (!is_readable($path) && is_readable($php_dir . '/manifest.php')) {
    if (!defined('ABSPATH')) {
        define('ABSPATH', dirname(__DIR__, 2) . '/');
    }
    $manifest = require $php_dir . '/manifest.php';
    if (is_array($manifest) && isset($manifest[$name])) {
        $path = $php_dir . '/' . $manifest[$name];
    }
}
if (!is_readable($path)) {
    fwrite(STDERR, "not readable: {$path}\n");
    exit(1);
}

$lines = preg_split('/\r\n|\n/', (string) file_get_contents($path));

$patterns = [
    'guard' => "/^if \(!function_exists\('([a-zA-Z0-9_]+)'\)\) \{/",
    'fn' => '/^\s*function\s+([a-zA-Z0-9_]+)\s*\(/',
    'hook' => '/^(add_action|add_filter|add_shortcode)\s*\(\s*[\'"]([^\'"]+)/',
    'banner' => '/^\s*(\/\*|\/\/)\s*[=\x{2550}\-]{4,}/u',
];

foreach ($lines as $index => $line) {
    foreach ($patterns as $kind => $pattern) {
        if (preg_match($pattern, $line, $m)) {
            printf("%6d  %-7s %s\n", $index + 1, $kind, trim($line));
            break;
        }
    }
}

printf("%6d  %-7s <eof>\n", count($lines), 'end');
