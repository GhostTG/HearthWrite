<?php
/**
 * Convert WEBP (misnamed .png) rankings assets to real PNG.
 */
$dir = dirname(__DIR__) . '/wp-content/themes/kadence-child/assets/rankings';
$files = [
    'rk-crest-ember.png',
    'rk-flourish-ember.png',
    'rk-flourish-coral.png',
    'rk-seal-silver.png',
    'rk-seal-bronze.png',
];

foreach ($files as $name) {
    $path = $dir . '/' . $name;
    if (!is_readable($path)) {
        echo "skip missing $name\n";
        continue;
    }
    $bytes = file_get_contents($path, false, null, 0, 12);
    $is_webp = (strpos($bytes, 'WEBP') !== false) || (substr($bytes, 0, 4) === 'RIFF');
    if (!$is_webp) {
        // Already PNG?
        if (substr($bytes, 0, 8) === "\x89PNG\r\n\x1a\n") {
            echo "ok png $name\n";
            continue;
        }
        echo "unknown $name\n";
        continue;
    }
    $im = @imagecreatefromwebp($path);
    if (!$im) {
        echo "fail decode $name\n";
        continue;
    }
    imagesavealpha($im, true);
    $tmp = $path . '.tmp.png';
    if (!imagepng($im, $tmp, 6)) {
        imagedestroy($im);
        echo "fail write $name\n";
        continue;
    }
    imagedestroy($im);
    unlink($path);
    rename($tmp, $path);
    echo "converted $name (" . filesize($path) . ")\n";
}
