<?php
/**
 * Remap Recraft side-pillar art into Hearthwrite background shades only.
 */
$palette = [
	[0x0a, 0x0a, 0x0a],
	[0x0f, 0x09, 0x06],
	[0x12, 0x0b, 0x08],
	[0x14, 0x0a, 0x05],
	[0x1a, 0x10, 0x0b],
	[0x1b, 0x12, 0x0d],
	[0x23, 0x15, 0x0f],
	[0x2a, 0x18, 0x10],
	[0x34, 0x20, 0x16],
];

function hw_nearest(int $r, int $g, int $b, array $palette): array {
	$best = $palette[0];
	$best_d = PHP_INT_MAX;
	foreach ($palette as $p) {
		$d = ($r - $p[0]) ** 2 + ($g - $p[1]) ** 2 + ($b - $p[2]) ** 2;
		if ($d < $best_d) {
			$best_d = $d;
			$best = $p;
		}
	}
	return $best;
}

function hw_remap_pillar(string $src_path, string $dst_path, array $palette): void {
	$im = imagecreatefromwebp($src_path);
	if (!$im) {
		fwrite(STDERR, "fail open {$src_path}\n");
		exit(1);
	}
	$w = imagesx($im);
	$h = imagesy($im);
	$out = imagecreatetruecolor($w, $h);
	$bg = [0x0a, 0x0a, 0x0a];

	for ($y = 0; $y < $h; $y++) {
		for ($x = 0; $x < $w; $x++) {
			$rgb = imagecolorat($im, $x, $y);
			$r = ($rgb >> 16) & 0xFF;
			$g = ($rgb >> 8) & 0xFF;
			$b = $rgb & 0xFF;

			// Kill saturated orange/gold; keep structure via luminance.
			$lum = (int) (0.299 * $r + 0.587 * $g + 0.114 * $b);
			$lum = (int) ($lum * 0.40); // crush into dark range
			$p = hw_nearest($lum + 10, (int) ($lum * 0.58), (int) ($lum * 0.38), $palette);

			// Soft blend toward page bg so pillars sit in the canvas.
			$nr = (int) ($p[0] * 0.58 + $bg[0] * 0.42);
			$ng = (int) ($p[1] * 0.58 + $bg[1] * 0.42);
			$nb = (int) ($p[2] * 0.58 + $bg[2] * 0.42);
			imagesetpixel($out, $x, $y, imagecolorallocate($out, $nr, $ng, $nb));
		}
	}

	imagewebp($out, $dst_path, 88);

	// Soften detail so pillars read as atmosphere, not illustration.
	$soft = imagecreatefromwebp($dst_path);
	if ($soft) {
		imagefilter($soft, IMG_FILTER_SMOOTH, 8);
		imagefilter($soft, IMG_FILTER_CONTRAST, -28);
		imagefilter($soft, IMG_FILTER_BRIGHTNESS, -14);
		imagewebp($soft, $dst_path, 88);
		imagedestroy($soft);
	}

	imagedestroy($im);
	imagedestroy($out);
	echo "wrote {$dst_path}\n";
}

$dir = dirname(__DIR__) . '/assets/backgrounds';

// Work from backups if present; otherwise remap in place after copying once.
foreach (['left', 'right'] as $side) {
	$src = "{$dir}/hw-side-pillar-{$side}.webp";
	$bak = "{$dir}/hw-side-pillar-{$side}.recraft-src.webp";
	if (!file_exists($bak) && file_exists($src)) {
		copy($src, $bak);
	}
	$from = file_exists($bak) ? $bak : $src;
	hw_remap_pillar($from, $src, $palette);
}
