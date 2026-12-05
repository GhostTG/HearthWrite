<?php
/**
 * Deterministic 96×144 cover fixtures for the P0-11 palette tests.
 *
 *   php tests/fixtures/covers/make-fixtures.php [output-dir]
 *
 * Seven covers: teal, crimson, violet, greyscale, very bright, very dark, two-tone.
 * A missing file is not generated; the unit test covers that case itself.
 */

/**
 * @return array<string,array{0:int,1:int,2:int}>
 */
function hw_cp_fixture_solids(): array {
    return [
        'teal' => [0x1a, 0x7a, 0x78],
        'crimson' => [0x9a, 0x20, 0x30],
        'violet' => [0x6a, 0x3a, 0x9a],
        'greyscale' => [0x8a, 0x8a, 0x8a],
        'very-bright' => [0xff, 0xe5, 0x6a],
        'very-dark' => [0x04, 0x04, 0x33],
    ];
}

/**
 * @return array<string,string> fixture name => png path
 */
function hw_cp_make_fixtures(string $dir): array {
    if (!function_exists('imagecreatetruecolor')) {
        throw new RuntimeException('GD is required to build cover fixtures.');
    }
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create fixture directory.');
    }
    $paths = [];
    foreach (hw_cp_fixture_solids() as $name => $rgb) {
        $path = $dir . DIRECTORY_SEPARATOR . $name . '.png';
        $im = imagecreatetruecolor(96, 144);
        if ($im === false) {
            throw new RuntimeException('GD could not allocate ' . $name);
        }
        $color = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
        imagefilledrectangle($im, 0, 0, 95, 143, $color);
        imagepng($im, $path);
        imagedestroy($im);
        $paths[$name] = $path;
    }
    $split = $dir . DIRECTORY_SEPARATOR . 'two-tone.png';
    $im = imagecreatetruecolor(96, 144);
    if ($im === false) {
        throw new RuntimeException('GD could not allocate two-tone');
    }
    $left = imagecolorallocate($im, 0x1a, 0x7a, 0x78);
    $right = imagecolorallocate($im, 0xe0, 0xa0, 0x40);
    $cut = 52;
    imagefilledrectangle($im, 0, 0, $cut - 1, 143, $left);
    imagefilledrectangle($im, $cut, 0, 95, 143, $right);
    imagepng($im, $split);
    imagedestroy($im);
    $paths['two-tone'] = $split;
    return $paths;
}

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    $out = $argv[1] ?? __DIR__;
    $made = hw_cp_make_fixtures($out);
    foreach ($made as $name => $path) {
        fwrite(STDOUT, $name . ' ' . $path . PHP_EOL);
    }
}
