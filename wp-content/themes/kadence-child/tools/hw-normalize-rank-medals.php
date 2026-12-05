<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * Restore medal viewBoxes then crop each seal to a tight square so sizes match.
 */
$base = __DIR__ . '/../assets/icons/recraft-genres-ranks';
$files = ['rank-gold.svg', 'rank-silver.svg', 'rank-bronze.svg'];

function hw_svg_bbox(string $svg): array {
    preg_match_all('/\sd="([^"]+)"/', $svg, $matches);
    $minX = $minY = PHP_FLOAT_MAX;
    $maxX = $maxY = -PHP_FLOAT_MAX;
    foreach ($matches[1] as $d) {
        preg_match_all('/[-+]?(?:\d*\.\d+|\d+)(?:[eE][-+]?\d+)?/', $d, $nums);
        $vals = $nums[0];
        $count = count($vals);
        for ($i = 0; $i + 1 < $count; $i += 2) {
            $x = (float) $vals[$i];
            $y = (float) $vals[$i + 1];
            if ($x < $minX) $minX = $x;
            if ($y < $minY) $minY = $y;
            if ($x > $maxX) $maxX = $x;
            if ($y > $maxY) $maxY = $y;
        }
    }
    return [$minX, $minY, $maxX, $maxY];
}

foreach ($files as $file) {
    $path = $base . '/' . $file;
    $svg = file_get_contents($path);
    $svg = preg_replace('/viewBox="[^"]+"/', 'viewBox="0 0 2048 2048"', $svg, 1);
    $box = hw_svg_bbox($svg);
    echo $file . ' bbox=' . implode(',', array_map(static function ($n) {
        return (string) round($n, 1);
    }, $box)) . PHP_EOL;

    [$minX, $minY, $maxX, $maxY] = $box;
    if (!is_finite($minX) || !is_finite($maxX)) {
        echo "skip {$file}: no bbox\n";
        file_put_contents($path, $svg);
        continue;
    }
    $w = $maxX - $minX;
    $h = $maxY - $minY;
    $size = max($w, $h);
    $pad = $size * 0.03;
    $cx = ($minX + $maxX) / 2;
    $cy = ($minY + $maxY) / 2;
    $half = ($size / 2) + $pad;
    $view = implode(' ', [
        round($cx - $half, 2),
        round($cy - $half, 2),
        round($half * 2, 2),
        round($half * 2, 2),
    ]);
    $svg = preg_replace('/viewBox="[^"]+"/', 'viewBox="' . $view . '"', $svg, 1);
    $svg = str_replace('preserveAspectRatio="none"', 'preserveAspectRatio="xMidYMid meet"', $svg);
    file_put_contents($path, $svg);
    echo "  viewBox={$view} size={$size}\n";
}
