<?php
$png = dirname(__DIR__) . '/assets/backgrounds/hw-side-pillar-left.png';
$im = imagecreatefrompng($png);
echo 'size: ' . imagesx($im) . 'x' . imagesy($im) . PHP_EOL;
$c = imagecolorat($im, 100, 500);
echo 'sample: ' . (($c >> 16) & 255) . ',' . (($c >> 8) & 255) . ',' . ($c & 255) . PHP_EOL;
$src = dirname(__DIR__) . '/assets/backgrounds/hw-side-pillar-left.recraft-src.webp';
$im2 = imagecreatefromwebp($src);
echo 'src size: ' . imagesx($im2) . 'x' . imagesy($im2) . PHP_EOL;
