<?php

/**
 * Runs the HearthWrite import suite's offline sections in-process.
 *
 * Reuses tools/hw-test-import-suite.php in "library" mode so parser / URL-adapter
 * / publish-gate / trust regressions block CI without a live WordPress install
 * or network access.
 *
 * Live corpus smoke (--live-smoke) is exercised separately by
 * ImportLiveCorpusTest (@group live) and the scheduled import-live-smoke workflow.
 */
final class ImportSuiteTest extends HearthwriteTestCase {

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

        // The integration suite does not activate kadence-child (parent theme is
        // absent), but the import adapters resolve their directory via
        // get_stylesheet_directory(). Point it at the child theme on disk.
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

    public function test_parser_fixtures_all_pass(): void {
        $this->assertSectionPasses(hw_import_test_run_parser_fixtures(self::$manifest, self::$theme_dir));
    }

    public function test_url_adapter_fixtures_all_pass(): void {
        $this->assertSectionPasses(hw_import_test_run_url_adapters(self::$manifest, self::$theme_dir, false));
    }

    public function test_publish_gate_cases_all_pass(): void {
        $this->assertSectionPasses(hw_import_test_run_publish_gate(self::$manifest));
    }

    public function test_trust_gates_all_pass(): void {
        $this->assertSectionPasses(hw_import_test_run_trust_gates());
    }

    public function test_fuzzer_roundtrip_invariants_pass(): void {
        $this->assertSectionPasses(hw_import_test_run_fuzzer());
    }

    public function test_url_fuzzer_invariants_pass(): void {
        $this->assertSectionPasses(hw_import_test_run_url_fuzzer(self::$manifest, self::$theme_dir));
    }

    public function test_scale_cases_pass(): void {
        $this->assertSectionPasses(hw_import_test_run_scale());
    }

    public function test_hostile_file_cases_pass(): void {
        $this->assertSectionPasses(hw_import_test_run_hostile_files());
    }

    /**
     * @param array<string, mixed> $section
     */
    private function assertSectionPasses(array $section): void {
        $this->assertSame(
            0,
            (int) ($section['failed'] ?? 0),
            $this->findingsMessage($section)
        );
    }

    /**
     * @param array<string, mixed> $section
     */
    private function findingsMessage(array $section): string {
        $msgs = [];
        foreach ((array) ($section['findings'] ?? []) as $f) {
            $msgs[] = '[' . ($f['severity'] ?? '?') . '] ' . ($f['id'] ?? '?') . ': ' . ($f['symptom'] ?? '');
        }
        foreach ((array) ($section['cases'] ?? []) as $case) {
            if (($case['status'] ?? '') === 'fail' && !empty($case['checks'])) {
                foreach ($case['checks'] as $check) {
                    if (empty($check['pass'])) {
                        $msgs[] = ($case['id'] ?? '?') . ' -> ' . ($check['message'] ?? '');
                    }
                }
            }
        }
        return (int) ($section['failed'] ?? 0) . ' failures: ' . implode(' | ', $msgs);
    }
}
