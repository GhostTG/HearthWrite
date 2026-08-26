<?php
$src = $argv[1] ?? '';
$dst = $argv[2] ?? '';
if ($src === '' || $dst === '') {
    fwrite(STDERR, "usage: php _hw_convert_webp.php src.webp dst.png\n");
    exit(1);
}
$i = @imagecreatefromwebp($src);
if (!$i) {
    $d = file_get_contents($src);
    $i = $d ? @imagecreatefromstring($d) : false;
}
if (!$i) {
    fwrite(STDERR, "decode failed\n");
    exit(1);
}
imagesavealpha($i, true);
imagepng($i, $dst);
echo "ok: $dst\n";
