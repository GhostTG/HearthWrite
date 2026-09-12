<?php
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
require dirname(__DIR__, 4) . '/wp-load.php';
require dirname(__DIR__) . '/PHP/HearthWriteImportParsers.php';

$file = $argv[1] ?? dirname(__DIR__) . '/tests/import/fixtures/title-before-ch1.txt';
$text = file_get_contents($file);
$result = hw_import_parse_text($text);
echo wp_json_encode([
    'file' => basename($file),
    'title' => $result['title'],
    'chapter_count' => count($result['chapters']),
    'chapters' => array_map(function ($c) {
        return ['title' => $c['title'], 'wc' => $c['word_count']];
    }, $result['chapters']),
    'warnings' => $result['warnings'],
], JSON_PRETTY_PRINT) . "\n";
