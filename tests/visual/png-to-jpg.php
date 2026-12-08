<?php
/**
 * Lossless PNG to JPEG for clay route artifacts.
 * The runner samples the PNG first; this only writes the uploaded JPEG.
 *
 *   php tests/visual/png-to-jpg.php in.png out.jpg 60
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$in = $argv[1] ?? '';
$out = $argv[2] ?? '';
$quality = isset($argv[3]) ? (int) $argv[3] : 60;
if ($in === '' || $out === '' || !is_file($in)) {
    fwrite(STDERR, "Usage: png-to-jpg.php in.png out.jpg [quality]\n");
    exit(1);
}
if (!function_exists('imagecreatefrompng') || !function_exists('imagejpeg')) {
    fwrite(STDERR, "PHP GD is required.\n");
    exit(1);
}

$image = imagecreatefrompng($in);
if (!$image) {
    fwrite(STDERR, "Could not read {$in}\n");
    exit(1);
}
$width = imagesx($image);
$height = imagesy($image);
$flat = imagecreatetruecolor($width, $height);
if (!$flat) {
    fwrite(STDERR, "Could not allocate JPEG canvas.\n");
    exit(1);
}
$white = imagecolorallocate($flat, 255, 255, 255);
imagefilledrectangle($flat, 0, 0, $width, $height, $white);
imagecopy($flat, $image, 0, 0, 0, 0, $width, $height);
if (!imagejpeg($flat, $out, max(1, min(100, $quality)))) {
    fwrite(STDERR, "Could not write {$out}\n");
    exit(1);
}
