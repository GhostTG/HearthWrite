<?php

/**
 * Live URL import corpus smoke (@group live).
 *
 * Fetches real story pages at test time and asserts metadata (title / platform /
 * chapter count). Fetch-level failures (bot challenges, HTTP errors, timeouts)
 * are recorded as warnings, not failures, so this only alerts on actual
 * parser/adapter regressions, not on site availability.
 *
 * Excluded from the default suite; run via the scheduled import-live-smoke
 * workflow or `vendor/bin/phpunit -c phpunit-integration.xml.dist --group live`.
 *
 * @group live
 */
final class ImportLiveCorpusTest extends HearthwriteTestCase {

    /** @var array<string,mixed> */
    private static $manifest = [];

    /** @var string */
    private static $theme_dir = '';

    public static function set_up_before_class() {
        parent::set_up_before_class();

        if (!defined('HW_IMPORT_TEST_LIBRARY')) {
            define('HW_IMPORT_TEST_LIBRARY', true);
        }

        self::$theme_dir = dirname(__DIR__, 2) . '/wp-content/themes/kadence-child';
        add_filter('stylesheet_directory', function () {
            return self::$theme_dir;
        }, 999);

        require_once self::$theme_dir . '/tools/hw-test-import-suite.php';
        hw_import_test_bootstrap();

        self::$manifest = json_decode(
            (string) file_get_contents(self::$theme_dir . '/tests/import/manifest.json'),
            true
        );
    }

    public function test_live_corpus_smoke(): void {
        $section = hw_import_test_run_url_adapters(self::$manifest, self::$theme_dir, true);
        $this->assertSame(0, (int) ($section['failed'] ?? 0), $this->findingsMessage($section));
    }

    /**
     * @param array<string, mixed> $section
     */
    private function findingsMessage(array $section): string {
        $msgs = [];
        foreach ((array) ($section['findings'] ?? []) as $f) {
            if (($f['severity'] ?? '') !== 'low') {
                $msgs[] = '[' . ($f['severity'] ?? '?') . '] ' . ($f['id'] ?? '?') . ': ' . ($f['symptom'] ?? '');
            }
        }
        return (int) ($section['failed'] ?? 0) . ' failures: ' . implode(' | ', $msgs);
    }
}
