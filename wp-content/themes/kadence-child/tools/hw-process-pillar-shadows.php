<?php
/**
 * Build transparent side-pillar PNGs flush to outer edge, full canvas height.
 */
$palette = [
	[0x12, 0x0b, 0x08],
	[0x1a, 0x10, 0x0b],
	[0x23, 0x15, 0x0f],
	[0x2a, 0x18, 0x10],
	[0x34, 0x20, 0x16],
	[0x3d, 0x26, 0x1a],
	[0x4a, 0x30, 0x22],
	[0x5a, 0x3c, 0x2a],
	[0x6b, 0x48, 0x32],
	[0x7a, 0x54, 0x3a],
	[0x8c, 0x62, 0x44],
	[0x9a, 0x70, 0x50],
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

function hw_load(string $path) {
	$head = @file_get_contents($path, false, null, 0, 16);
	if ($head === false) {
		return false;
	}
	if (str_starts_with($head, 'RIFF') && str_contains($head, 'WEBP')) {
		return @imagecreatefromwebp($path);
	}
	return @imagecreatefrompng($path) ?: @imagecreatefromstring((string) file_get_contents($path));
}

function hw_content_bounds($im, int $cut = 20): array {
	$w = imagesx($im);
	$h = imagesy($im);
	$minx = $w; $maxx = 0; $miny = $h; $maxy = 0;
	for ($y = 0; $y < $h; $y += 2) {
		for ($x = 0; $x < $w; $x += 2) {
			$rgb = imagecolorat($im, $x, $y);
			$r = ($rgb >> 16) & 0xFF;
			$g = ($rgb >> 8) & 0xFF;
			$b = $rgb & 0xFF;
			$lum = (int) (0.299 * $r + 0.587 * $g + 0.114 * $b);
			if ($lum < $cut) {
				continue;
			}
			$minx = min($minx, $x);
			$maxx = max($maxx, $x);
			$miny = min($miny, $y);
			$maxy = max($maxy, $y);
		}
	}
	if ($maxx <= $minx) {
		return [0, 0, $w, $h];
	}
	// Small pad so we don't clip antialias.
	$minx = max(0, $minx - 4);
	$miny = max(0, $miny - 4);
	$maxx = min($w - 1, $maxx + 4);
	$maxy = min($h - 1, $maxy + 4);
	return [$minx, $miny, $maxx - $minx + 1, $maxy - $miny + 1];
}

function hw_edge_fade(int $x, int $w, string $side): float {
	$t = $side === 'left' ? $x / max(1, $w - 1) : ($w - 1 - $x) / max(1, $w - 1);
	if ($t <= 0.62) {
		return 1.0;
	}
	if ($t >= 0.985) {
		return 0.0;
	}
	$u = ($t - 0.62) / 0.365;
	$u = $u * $u * (3.0 - 2.0 * $u);
	return max(0.0, 1.0 - $u);
}

function hw_build(string $src, string $dst, string $side, array $palette): void {
	$im = hw_load($src);
	if (!$im) {
		fwrite(STDERR, "Failed {$src}\n");
		exit(1);
	}

	[$bx, $by, $bw, $bh] = hw_content_bounds($im);
	$crop = imagecreatetruecolor($bw, $bh);
	imagealphablending($crop, false);
	imagesavealpha($crop, true);
	imagefill($crop, 0, 0, imagecolorallocatealpha($crop, 0, 0, 0, 127));
	imagecopy($crop, $im, 0, 0, $bx, $by, $bw, $bh);
	imagedestroy($im);

	// Target: tall canvas, art flush to outer edge, fills height.
	$tw = 720;
	$th = 2048;
	$scale = $th / max(1, $bh);
	$nw = max(1, (int) round($bw * $scale));
	$nh = $th;
	if ($nw > $tw) {
		$scale = $tw / max(1, $bw);
		$nw = $tw;
		$nh = max(1, (int) round($bh * $scale));
	}

	$scaled = imagecreatetruecolor($nw, $nh);
	imagealphablending($scaled, false);
	imagesavealpha($scaled, true);
	imagefill($scaled, 0, 0, imagecolorallocatealpha($scaled, 0, 0, 0, 127));
	imagecopyresampled($scaled, $crop, 0, 0, 0, 0, $nw, $nh, $bw, $bh);
	imagedestroy($crop);

	$out = imagecreatetruecolor($tw, $th);
	imagealphablending($out, false);
	imagesavealpha($out, true);
	imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));

	$dx = $side === 'left' ? 0 : ($tw - $nw);
	$dy = (int) max(0, ($th - $nh) / 2);

	for ($y = 0; $y < $nh; $y++) {
		for ($x = 0; $x < $nw; $x++) {
			$rgb = imagecolorat($scaled, $x, $y);
			$r = ($rgb >> 16) & 0xFF;
			$g = ($rgb >> 8) & 0xFF;
			$b = $rgb & 0xFF;
			$lum = (int) (0.299 * $r + 0.587 * $g + 0.114 * $b);
			if ($lum < 16) {
				continue;
			}

			$ox = $dx + $x;
			$fade = hw_edge_fade($ox, $tw, $side);
			if ($fade < 0.03) {
				continue;
			}

			$p = hw_nearest(
				(int) min(120, $lum * 0.58 + 14),
				(int) min(84, $lum * 0.40 + 9),
				(int) min(56, $lum * 0.28 + 6),
				$palette
			);
			$opacity = (int) min(122, max(40, 32 + $lum * 0.36));
			$opacity = (int) round($opacity * $fade);
			if ($opacity < 8) {
				continue;
			}
			imagesetpixel($out, $ox, $dy + $y, imagecolorallocatealpha($out, $p[0], $p[1], $p[2], 127 - $opacity));
		}
	}

	imagedestroy($scaled);
	imagepng($out, $dst, 2);
	imagedestroy($out);
	echo "wrote {$dst} ({$tw}x{$th})\n";
}

$dir = dirname(__DIR__) . '/assets/backgrounds';
hw_build("{$dir}/hw-recraft-left-raw.webp", "{$dir}/hw-side-pillar-left.png", 'left', $palette);
hw_build("{$dir}/hw-recraft-right-raw.webp", "{$dir}/hw-side-pillar-right.png", 'right', $palette);
