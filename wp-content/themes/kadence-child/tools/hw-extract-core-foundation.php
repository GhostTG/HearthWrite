<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * One-time extractor: HearthWriteCoreFoundation.php from HearthWriteCoreSystems.php
 * CLI: php wp-content/themes/kadence-child/tools/hw-extract-core-foundation.php
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$dir = dirname(__DIR__) . '/PHP';
$core = $dir . '/HearthWriteCoreSystems.php';
$foundation = $dir . '/HearthWriteCoreFoundation.php';

$lines = file($core, FILE_IGNORE_NEW_LINES);
if ($lines === false) {
    fwrite(STDERR, "Cannot read {$core}\n");
    exit(1);
}

$start = 33; // line 34 (0-indexed)
$end = 1901; // line 1902 inclusive (0-indexed)

$header = <<<'PHP'
<?php
/**
 * HearthWrite Core Foundation — interactions, reader identity, AJAX, custom lists.
 * Loaded by HearthWriteCoreSystems.php (do not require directly unless bootstrapping).
 */
if (!defined('ABSPATH')) {
    exit;
}


PHP;

$body = implode("\n", array_slice($lines, $start, $end - $start + 1)) . "\n";

if (!file_put_contents($foundation, $header . $body)) {
    fwrite(STDERR, "Cannot write {$foundation}\n");
    exit(1);
}

$loader = array_slice($lines, 0, 33);
$loader[] = '';
$loader[] = 'if (is_readable(__DIR__ . \'/HearthWriteCoreFoundation.php\')) {';
$loader[] = '    require_once __DIR__ . \'/HearthWriteCoreFoundation.php\';';
$loader[] = '}';
$loader[] = '';
$rest = array_slice($lines, $end + 1);

$new_core = implode("\n", array_merge($loader, $rest)) . "\n";
if (!file_put_contents($core, $new_core)) {
    fwrite(STDERR, "Cannot rewrite {$core}\n");
    exit(1);
}

echo "wrote " . basename($foundation) . " (" . ($end - $start + 1) . " lines)\n";
echo "trimmed " . basename($core) . " to " . count($loader) + count($rest) . " lines\n";
