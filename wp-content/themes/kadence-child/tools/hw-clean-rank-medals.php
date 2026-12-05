<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * One-off: strip medal SVG backgrounds and bronze wordmark paths.
 */
$base = __DIR__ . '/../assets/icons/recraft-genres-ranks';

function hw_strip_medal_bg(string $svg): string {
    $patterns = [
        '#<path transform="translate\(0,0\)" fill="rgb\(11,11,11\)" d="M 0 0 L 2048 0 L 2048 2048 L 0 2048 L 0 0 z"/>#',
        '#<path transform="translate\(0,0\)" fill="rgb\(250,250,250\)" d="M 0 0 L 2048 0 L 2048 2048 L 0 2048 L 0 0 z"/>#',
        '#<path transform="translate\(0,0\)" fill="rgb\(231,230,230\)" d="M 0 0 L 2048 0 L 2048 2048 L 0 2048 L 0 0 z"/>#',
    ];
    foreach ($patterns as $pattern) {
        $svg = preg_replace($pattern, '', $svg);
    }
    return $svg;
}

function hw_strip_bronze_wordmark(string $svg): string {
    $patterns = [
        '#<path transform="translate\(0,0\)" fill="rgb\(238,181,158\)" d="M 879 1841\.6[^"]*"/>#',
        '#<path transform="translate\(0,0\)" fill="rgb\(238,181,158\)" d="M 681\.585 1780\.97[^"]*"/>#',
        '#<path transform="translate\(0,0\)" fill="rgb\(238,181,158\)" d="M 1033\.51 1856\.73[^"]*"/>#',
        '#<path transform="translate\(0,0\)" fill="rgb\(235,169,142\)" d="M 879\.154 1757\.03[^"]*"/>#',
        '#<path transform="translate\(0,0\)" fill="rgb\(235,169,142\)" d="M 815\.072 1742\.12[^"]*"/>#',
        '#<path transform="translate\(0,0\)" fill="rgb\(238,181,158\)" d="M 1297\.07 1714\.07[^"]*"/>#',
        '#<path transform="translate\(0,0\)" fill="rgb\(43,20,5\)" d="M (?:876|745|1292|811|1111|1016|1182|932|1208|1202|1241|980)[^"]*"/>#',
    ];
    foreach ($patterns as $pattern) {
        $svg = preg_replace($pattern, '', $svg);
    }
    return $svg;
}

foreach (['rank-gold.svg', 'rank-silver.svg', 'rank-bronze.svg'] as $file) {
    $path = $base . '/' . $file;
    $svg = file_get_contents($path);
    $svg = hw_strip_medal_bg($svg);
    if ($file === 'rank-bronze.svg') {
        $svg = hw_strip_bronze_wordmark($svg);
    }
    file_put_contents($path, $svg);
    echo $file . ': paths=' . substr_count($svg, '<path') . ' wordmark=' . (strpos($svg, '879 1841') !== false ? 'yes' : 'no') . PHP_EOL;
}
