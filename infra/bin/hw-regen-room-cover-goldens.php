#!/usr/bin/env php
<?php
/**
 * Rewrite tests/fixtures/room-covers/*.svg from the PHP room cover port.
 *
 * Usage: php infra/bin/hw-regen-room-cover-goldens.php
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(2);
}

require_once dirname(__DIR__, 2) . '/tests/bootstrap-unit.php';

$theme = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/HearthWriteRoomCovers.php';
if (!is_readable($theme)) {
    fwrite(STDERR, "Missing {$theme}\n");
    exit(2);
}
require_once $theme;

$json = dirname(__DIR__, 2) . '/tests/fixtures/room-covers/inputs.json';
$decoded = json_decode((string) file_get_contents($json), true);
$rows = is_array($decoded) ? ($decoded['inputs'] ?? []) : [];
if (!$rows) {
    fwrite(STDERR, "No inputs in {$json}\n");
    exit(2);
}

$dir = dirname($json);
foreach ($rows as $row) {
    if (!is_array($row)) {
        continue;
    }
    $file = (string) ($row['file'] ?? '');
    if ($file === '') {
        continue;
    }
    $opts = [
        'title' => $row['title'] ?? '',
        'author' => $row['author'] ?? '',
        'genre' => $row['genre'] ?? '',
        'pack' => $row['pack'] ?? 'ember',
        'palette' => $row['palette'] ?? null,
    ];
    $svg = hw_room_cover_render((int) $row['story_id'], (string) $row['tier'], $opts);
    $path = $dir . '/' . $file;
    file_put_contents($path, $svg);
    fwrite(STDOUT, "Wrote {$file} (" . strlen($svg) . " bytes)\n");
}

exit(0);