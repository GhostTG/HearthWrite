<?php
$dir = dirname(__DIR__) . '/assets/backgrounds';
foreach (['left', 'right'] as $side) {
	$webp = "{$dir}/hw-side-pillar-{$side}.webp";
	$png = "{$dir}/hw-side-pillar-{$side}.png";
	$im = imagecreatefromwebp($webp);
	if (!$im) {
		fwrite(STDERR, "fail {$webp}\n");
		exit(1);
	}
	imagepng($im, $png, 6);
	imagedestroy($im);
	echo "wrote {$png}\n";
}
