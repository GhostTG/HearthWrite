<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 4) . '/wp-load.php';
require get_stylesheet_directory() . '/PHP/HearthWriteImportParsers.php';

$file = get_stylesheet_directory() . '/tests/import/fixtures/prologue-epilogue.txt';
$r = hw_import_parse_text(file_get_contents($file));
echo 'ok=' . (!empty($r['ok']) ? '1' : '0') . PHP_EOL;
echo 'title=' . ($r['title'] ?? '') . PHP_EOL;
echo 'chapters=' . count($r['chapters'] ?? []) . PHP_EOL;
foreach ($r['chapters'] as $c) {
    echo $c['order'] . '|' . $c['title'] . '|wc=' . $c['word_count'] . '|preview=' . substr(wp_strip_all_tags($c['content']), 0, 60) . PHP_EOL;
}
echo 'warnings=' . implode(' | ', $r['warnings'] ?? []) . PHP_EOL;
