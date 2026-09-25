<?php
$dir = __DIR__ . '/../wp-content/themes/kadence-child/assets/progression/mockups/';
// Design-kit mockup bulk is not part of the theme tree. Do not mirror these drafts back into assets/design-kit-v2/mockups/.
$files = [
    'sheet-metals.svg',
    'sheet-wanderer-motifs.svg',
    'sheet-emberwright-motifs.svg',
    'sheet-badge-wall.svg',
    'preview.html',
    'BADGE_MOCKUPS.md',
];

foreach ($files as $f) {
    $path = $dir . $f;
    if (!is_readable($path)) {
        fwrite(STDERR, "Missing: {$path}\n");
        continue;
    }
    $raw = file_get_contents($path);
    if (str_ends_with($f, '.svg')) {
        $clean = preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '', $raw);
        $clean = str_replace('href="#', 'xlink:href="#', $clean);
        if (strpos($clean, 'xmlns:xlink') === false) {
            $clean = str_replace(
                '<svg xmlns="http://www.w3.org/2000/svg"',
                '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"',
                $clean
            );
        }
        file_put_contents($path, $clean);
    }
    echo "Fixed: {$f}\n";
}
