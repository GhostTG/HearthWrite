<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 4) . '/wp-load.php';
require get_stylesheet_directory() . '/PHP/HearthWriteImportParsers.php';

$fixture = get_stylesheet_directory() . '/tests/import/fixtures/numbered-chapters.txt';
$r = hw_import_parse_text(file_get_contents($fixture));
echo 'numbered ok=' . (!empty($r['ok']) ? '1' : '0') . ' chapters=' . count($r['chapters']) . PHP_EOL;
foreach ($r['chapters'] as $c) {
    echo $c['order'] . '|' . $c['title'] . '|wc=' . $c['word_count'] . PHP_EOL;
}

$sample = "Chapter 1\nThe Storm\n\nRain hammered the roof until dawn broke.\n\n***\n\nChapter 2: Aftermath\n\nMud clung to every boot in the lane.";
$r2 = hw_import_parse_text($sample);
echo 'sample ok=' . (!empty($r2['ok']) ? '1' : '0') . ' chapters=' . count($r2['chapters']) . PHP_EOL;
echo 'warnings=' . implode(' | ', $r2['warnings'] ?? []) . PHP_EOL;
foreach ($r2['chapters'] as $c) {
    echo $c['order'] . '|' . $c['title'] . '|wc=' . $c['word_count'] . PHP_EOL;
    echo 'body_preview=' . substr(wp_strip_all_tags($c['content']), 0, 80) . PHP_EOL;
}

$sample3 = "Chapter One\n\nOnce upon a time in a quiet village far from the city lights the baker woke early.\n\nChapter Two\n\nThree days later the road was still mud and the cart wheels still screamed loudly.";
$r3 = hw_import_parse_text($sample3);
echo 'sample3 ok=' . (!empty($r3['ok']) ? '1' : '0') . ' chapters=' . count($r3['chapters']) . PHP_EOL;
foreach ($r3['chapters'] as $c) {
    echo $c['order'] . '|' . $c['title'] . '|wc=' . $c['word_count'] . PHP_EOL;
}
