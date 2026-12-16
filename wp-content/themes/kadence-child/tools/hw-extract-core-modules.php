<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * Split HearthWriteCoreSystems.php into discovery modules (phases 2–4).
 * CLI: php wp-content/themes/kadence-child/tools/hw-extract-core-modules.php
 *
 * Idempotent: re-run only on unsplit CoreSystems (checks for existing modules).
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$dir = dirname(__DIR__) . '/PHP';
$core = $dir . '/HearthWriteCoreSystems.php';

if (!is_readable($core)) {
    fwrite(STDERR, "Missing {$core}\n");
    exit(1);
}

$foundation = $dir . '/HearthWriteCoreFoundation.php';
if (!is_readable($foundation)) {
    fwrite(STDERR, "Run hw-extract-core-foundation.php first.\n");
    exit(1);
}

if (is_readable($dir . '/HearthWriteExplore.php')) {
    echo "Modules already extracted — skipping.\n";
    exit(0);
}

$lines = file($core, FILE_IGNORE_NEW_LINES);
if ($lines === false) {
    fwrite(STDERR, "Cannot read CoreSystems\n");
    exit(1);
}

/** @param list<string> $lines */
$slice = static function (array $lines, int $start1, int $end1): string {
    $start = max(0, $start1 - 1);
    $end = min(count($lines), $end1);
    if ($start >= $end) {
        return '';
    }
    return implode("\n", array_slice($lines, $start, $end - $start)) . "\n";
};

$header = static function (string $desc): string {
    return "<?php\n/**\n * {$desc}\n * Loaded by HearthWriteCoreSystems.php.\n */\nif (!defined('ABSPATH')) {\n    exit;\n}\n\n";
};

$modules = [
    'HearthWriteDiscoveryConstants.php' => [
        'desc' => 'Shared snapshot option keys and version constants.',
        'body' => $slice($lines, 40, 73),
    ],
    'HearthWriteDiscoveryHelpers.php' => [
        'desc' => 'Shared chapter row helpers for story sync, explore, and homepage.',
        'body' => $slice($lines, 5322, 5446),
    ],
    'HearthWriteDiscoveryTaxonomy.php' => [
        'desc' => 'Genre seed, story_category, story_tag taxonomies, update-frequency sync.',
        'body' => $slice($lines, 75, 703),
    ],
    'HearthWriteExplore.php' => [
        'desc' => 'Explore REST (hw/v1), admin tools, shortcode, and assets.',
        'body' => $slice($lines, 705, 1761) . $slice($lines, 4052, 4478),
    ],
    'HearthWriteHomeSnapshot.php' => [
        'desc' => 'Homepage snapshot builder, cron, and admin rebuild.',
        'body' => $slice($lines, 1763, 2250) . $slice($lines, 4480, 4520),
    ],
    'HearthWriteCollectionsSnapshot.php' => [
        'desc' => 'Collections snapshot builder, cron, and admin screens.',
        'body' => $slice($lines, 2252, 3113),
    ],
    'HearthWriteCollections.php' => [
        'desc' => 'Collections hub shortcode, archive routes, and UI.',
        'body' => $slice($lines, 3115, 4050),
    ],
    'HearthWriteHomepage.php' => [
        'desc' => 'Homepage shortcode, bleed chrome, and card renderers.',
        'body' => $slice($lines, 4522, 5321) . $slice($lines, 5447, count($lines)),
    ],
];

foreach ($modules as $file => $spec) {
    $path = $dir . '/' . $file;
    if (!file_put_contents($path, $header($spec['desc']) . $spec['body'])) {
        fwrite(STDERR, "Failed writing {$path}\n");
        exit(1);
    }
    echo "wrote {$file}\n";
}

$loader = <<<'PHP'
<?php
/**
 * Hearthwrite Core Systems — thin loader for discovery modules.
 * Interaction foundation: HearthWriteCoreFoundation.php
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_CORE_VERSION')) {
    define('HW_CORE_VERSION', '1.0.0');
}

if (!defined('HW_SCALABLE_STORAGE_VERSION')) {
    define('HW_SCALABLE_STORAGE_VERSION', '1.0.0');
}

foreach ([
    'HearthWriteHelpers.php',
    'HearthWriteRankingBenchmarks.php',
    'HearthWriteRateLimit.php',
    'HearthWriteStoryTrust.php',
    'HearthWriteRatings.php',
    'HearthWriteCoreFoundation.php',
    'HearthWriteDiscoveryConstants.php',
    'HearthWriteDiscoveryHelpers.php',
    'HearthWriteDiscoveryTaxonomy.php',
    'HearthWriteExplore.php',
    'HearthWriteHomeSnapshot.php',
    'HearthWriteCollectionsSnapshot.php',
    'HearthWriteCollections.php',
    'HearthWriteHomepage.php',
] as $basename) {
    $path = __DIR__ . '/' . $basename;
    if (is_readable($path)) {
        require_once $path;
    }
}

PHP;

if (!file_put_contents($core, $loader)) {
    fwrite(STDERR, "Failed rewriting CoreSystems loader\n");
    exit(1);
}

echo "rewrote HearthWriteCoreSystems.php (" . count(explode("\n", $loader)) . " lines)\n";
