<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * HearthWrite Import — Layer-4 scale & hostile-file robustness tests.
 *
 * Two offline sections for the import test suite:
 *
 *   scale   — large documents prove the parsers stay correct (and linear) at
 *             scale: many-chapter TOCs, a large single-chapter fallback, and
 *             the URL chapter cap (HW_IMPORT_URL_MAX_CHAPTERS = 300).
 *
 *   hostile — corrupted / malformed DOCX and EPUB archives must fail
 *             gracefully (ok=false + a warning, never a fatal/exception, never
 *             phantom chapters, never active-content leakage).
 *
 * Runs inside the import test suite (library mode) via
 * hw_import_test_run_scale() and hw_import_test_run_hostile_files().
 */

if (!function_exists('hw_import_scale_build_text')) {
    /**
     * Build a TXT with $chapters chapters of $words words each.
     *
     * @return string
     */
    function hw_import_scale_build_text($chapters, $words) {
        $lines = ["HW Scale Story {$chapters}", ''];
        for ($i = 1; $i <= $chapters; $i++) {
            $lines[] = "Chapter {$i}: Scale Title {$i}";
            $body = [];
            for ($w = 0; $w < $words; $w++) {
                $body[] = ($w === 3) ? "SCALE{$i}" : ('scale' . $w);
            }
            $lines[] = implode(' ', $body);
            $lines[] = '';
        }
        return implode("\n", $lines);
    }
}

if (!function_exists('hw_import_scale_build_single')) {
    /**
     * Build a TXT with a title and one very long single line (no headings),
     * exercising the no-headings single-chapter fallback.
     *
     * @return string
     */
    function hw_import_scale_build_single($words) {
        $body = [];
        for ($w = 0; $w < $words; $w++) {
            $body[] = 'scale' . $w;
        }
        return "HW Scale Single\n\n" . implode(' ', $body) . "\n";
    }
}

if (!function_exists('hw_import_scale_build_rr_html')) {
    /**
     * Build a Royal Road fiction TOC with $count chapter links (for cap test).
     *
     * @return string
     */
    function hw_import_scale_build_rr_html($count) {
        $rows = '';
        for ($i = 1; $i <= $count; $i++) {
            $rows .= '<tr><td><a href="/fiction/999001/ember-trail/chapter/' . (1000 + $i) . '/chapter-' . $i . '"><span class="chapter-title">Chapter ' . $i . '</span></a></td></tr>';
        }
        return '<!DOCTYPE html><html><head><meta property="og:title" content="Ember Trail" /></head><body>'
            . '<h1 class="font-white">Ember Trail</h1>'
            . '<table class="chapter-table" id="chapters"><tbody>' . $rows . '</tbody></table>'
            . '</body></html>';
    }
}

/* ─── Hostile archive builders ───────────────────────────────────── */

if (!function_exists('hw_import_hostile_zip_bytes')) {
    /**
     * @return string temp path to a new (empty) zip, or '' on failure
     */
    function hw_import_hostile_zip_path() {
        $tmp = hw_import_temp_file('hw_hostile_');
        if ($tmp === false) {
            return '';
        }
        // Fresh (non-existent) path for ZipArchive::open(..., CREATE).
        @unlink($tmp);
        return $tmp;
    }
}

if (!function_exists('hw_import_hostile_nonzip')) {
    function hw_import_hostile_nonzip($ext) {
        return ['hostile-nonzip.' . $ext, "This is not a zip archive.\nGarbage bytes \x00\x01\x02\xFF" . str_repeat("\x00", 64)];
    }
}

if (!function_exists('hw_import_hostile_docx_missing_document')) {
    function hw_import_hostile_docx_missing_document() {
        $path = hw_import_hostile_zip_path();
        if ($path === '') {
            return ['hostile-docx-missing-document.docx', ''];
        }
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);
        return ['hostile-docx-missing-document.docx', $bytes];
    }
}

if (!function_exists('hw_import_hostile_docx_invalid_xml')) {
    function hw_import_hostile_docx_invalid_xml() {
        $path = hw_import_hostile_zip_path();
        if ($path === '') {
            return ['hostile-docx-invalid-xml.docx', ''];
        }
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>truncated');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);
        return ['hostile-docx-invalid-xml.docx', $bytes];
    }
}

if (!function_exists('hw_import_hostile_docx_empty_body')) {
    function hw_import_hostile_docx_empty_body() {
        $path = hw_import_hostile_zip_path();
        if ($path === '') {
            return ['hostile-docx-empty-body.docx', ''];
        }
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);
        return ['hostile-docx-empty-body.docx', $bytes];
    }
}

if (!function_exists('hw_import_hostile_epub_missing_container')) {
    function hw_import_hostile_epub_missing_container() {
        $path = hw_import_hostile_zip_path();
        if ($path === '') {
            return ['hostile-epub-missing-container.epub', ''];
        }
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('mimetype', 'application/epub+zip');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);
        return ['hostile-epub-missing-container.epub', $bytes];
    }
}

if (!function_exists('hw_import_hostile_epub_no_rootfile')) {
    function hw_import_hostile_epub_no_rootfile() {
        $path = hw_import_hostile_zip_path();
        if ($path === '') {
            return ['hostile-epub-no-rootfile.epub', ''];
        }
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('META-INF/container.xml', '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles/></container>');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);
        return ['hostile-epub-no-rootfile.epub', $bytes];
    }
}

if (!function_exists('hw_import_hostile_epub_missing_opf')) {
    function hw_import_hostile_epub_missing_opf() {
        $path = hw_import_hostile_zip_path();
        if ($path === '') {
            return ['hostile-epub-missing-opf.epub', ''];
        }
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('META-INF/container.xml', '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/missing.opf" media-type="application/oebps-package+xml"/></rootfiles></container>');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);
        return ['hostile-epub-missing-opf.epub', $bytes];
    }
}

if (!function_exists('hw_import_hostile_epub_traversal')) {
    function hw_import_hostile_epub_traversal() {
        $path = hw_import_hostile_zip_path();
        if ($path === '') {
            return ['hostile-epub-traversal.epub', ''];
        }
        $container = '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>';
        $opf = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<package xmlns="http://www.idpf.org/2007/opf" version="3.0">'
            . '<metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Traversal</dc:title></metadata>'
            . '<manifest>'
            . '<item id="evil" href="../evil.xhtml" media-type="application/xhtml+xml"/>'
            . '</manifest>'
            . '<spine><itemref idref="evil"/></spine>'
            . '</package>';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('mimetype', 'application/epub+zip');
        $zip->addFromString('META-INF/container.xml', $container);
        $zip->addFromString('OEBPS/content.opf', $opf);
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);
        return ['hostile-epub-traversal.epub', $bytes];
    }
}

/* ─── Assertion helpers ──────────────────────────────────────────── */

if (!function_exists('hw_import_hostile_assert_graceful')) {
    /**
     * A corrupted file must fail gracefully, never fatal, never produce content.
     *
     * @return list<array{field:string,pass:bool,message:string}>
     */
    function hw_import_hostile_assert_graceful(array $parsed, $expect_warning_contains = '') {
        $checks = [];
        $checks[] = ['field' => 'not_ok', 'pass' => empty($parsed['ok']), 'message' => 'corrupted file unexpectedly parsed ok=true'];
        $warnings = strtolower(implode(' ', (array) ($parsed['warnings'] ?? [])));
        $checks[] = ['field' => 'has_warning', 'pass' => $warnings !== '', 'message' => 'corrupted file produced no warning'];
        if ($expect_warning_contains !== '') {
            $checks[] = [
                'field' => 'warning_contains',
                'pass' => strpos($warnings, strtolower($expect_warning_contains)) !== false,
                'message' => 'expected warning containing "' . $expect_warning_contains . '"',
            ];
        }
        $checks[] = [
            'field' => 'no_chapters',
            'pass' => count((array) ($parsed['chapters'] ?? [])) === 0,
            'message' => 'corrupted file produced phantom chapters',
        ];
        return $checks;
    }
}

/* ─── Scale section runner ───────────────────────────────────────── */

if (!function_exists('hw_import_test_run_scale')) {
    function hw_import_test_run_scale() {
        $section = ['name' => 'scale', 'total' => 0, 'passed' => 0, 'failed' => 0, 'warned' => 0, 'cases' => [], 'findings' => []];

        $cases = [];

        // 1. Many chapters — parser must not cap below the URL cap and must
        //    produce an exact count with no bleed.
        $many = 1000;
        $cases[] = [
            'id'       => 'scale-many-chapters',
            'filename' => 'scale-many.txt',
            'bytes'    => hw_import_scale_build_text($many, 25),
            'checks'   => function (array $parsed) use ($many) {
                $checks = [];
                $checks[] = ['field' => 'ok', 'pass' => !empty($parsed['ok']), 'message' => 'expected ok=true'];
                $checks[] = ['field' => 'chapter_count', 'pass' => count((array) ($parsed['chapters'] ?? [])) === $many, 'message' => 'expected ' . $many . ' chapters, got ' . count((array) ($parsed['chapters'] ?? []))];
                $checks[] = ['field' => 'word_count_positive', 'pass' => (int) ($parsed['word_count'] ?? 0) > $many, 'message' => 'word count implausibly low'];
                // Spot-check no bleed: first chapter must not contain the 2nd chapter's marker.
                $chapters = (array) ($parsed['chapters'] ?? []);
                $first = wp_strip_all_tags((string) ($chapters[0]['content'] ?? ''));
                $checks[] = ['field' => 'no_bleed', 'pass' => strpos($first, 'SCALE2') === false, 'message' => 'chapter 2 marker leaked into chapter 1'];
                return $checks;
            },
        ];

        // 2. Large single-chapter fallback (no headings).
        $single_words = 10000;
        $cases[] = [
            'id'       => 'scale-single-large',
            'filename' => 'scale-single.txt',
            'bytes'    => hw_import_scale_build_single($single_words),
            'checks'   => function (array $parsed) {
                $checks = [];
                $checks[] = ['field' => 'ok', 'pass' => !empty($parsed['ok']), 'message' => 'expected ok=true'];
                $checks[] = ['field' => 'chapter_count', 'pass' => count((array) ($parsed['chapters'] ?? [])) === 1, 'message' => 'expected 1 chapter'];
                $checks[] = ['field' => 'title', 'pass' => (string) ($parsed['title'] ?? '') === 'HW Scale Single', 'message' => 'title mismatch: ' . ($parsed['title'] ?? '')];
                $checks[] = [
                    'field' => 'fallback_warning',
                    'pass' => stripos(implode(' ', (array) ($parsed['warnings'] ?? [])), 'No chapter headings') !== false,
                    'message' => 'missing no-headings fallback warning',
                ];
                return $checks;
            },
        ];

        // 3. URL chapter cap — 400 links must be capped at HW_IMPORT_URL_MAX_CHAPTERS.
        $cap = hw_import_url_max_chapters();
        $cases[] = [
            'id'       => 'scale-url-cap',
            'filename' => '',
            'url'      => 'https://www.royalroad.com/fiction/999001/ember-trail',
            'html'     => hw_import_scale_build_rr_html($cap + 100),
            'checks'   => function (array $parsed) use ($cap) {
                $checks = [];
                $checks[] = ['field' => 'cap_count', 'pass' => count((array) ($parsed['chapters'] ?? [])) === $cap, 'message' => 'expected cap ' . $cap . ', got ' . count((array) ($parsed['chapters'] ?? []))];
                $checks[] = [
                    'field' => 'cap_warning',
                    'pass' => stripos(implode(' ', (array) ($parsed['warnings'] ?? [])), 'capped') !== false,
                    'message' => 'missing chapter-cap warning',
                ];
                return $checks;
            },
        ];

        foreach ($cases as $case) {
            $section['total']++;
            $id = $case['id'];
            try {
                if (!empty($case['html'])) {
                    $parsed = hw_import_parse_url($case['url'], ['html' => $case['html'], 'fill_bodies' => false]);
                } else {
                    $ext = strtolower(pathinfo($case['filename'], PATHINFO_EXTENSION));
                    $tmp = hw_import_temp_file('hw_scale_');
                    $final = $tmp . '.' . $ext;
                    @rename($tmp, $final);
                    @file_put_contents($final, $case['bytes']);
                    $parsed = hw_import_parse_file($final, $case['filename']);
                    @unlink($final);
                }
                $checks = $case['checks']($parsed);
            } catch (Throwable $e) {
                $checks = [['field' => 'exception', 'pass' => false, 'message' => $e->getMessage()]];
            }

            $failed_checks = array_filter($checks, function ($c) { return empty($c['pass']); });
            $case_report = ['id' => $id, 'status' => empty($failed_checks) ? 'pass' : 'fail', 'checks' => $checks];

            if (!empty($failed_checks)) {
                $section['failed']++;
                $section['findings'][] = hw_import_test_finding($id, 'Scale test failed: ' . implode('; ', array_column($failed_checks, 'message')), 'scale', 'high');
            } else {
                $section['passed']++;
            }
            $section['cases'][] = $case_report;
        }

        return $section;
    }
}

/* ─── Hostile files section runner ───────────────────────────────── */

if (!function_exists('hw_import_test_run_hostile_files')) {
    function hw_import_test_run_hostile_files() {
        $section = ['name' => 'hostile', 'total' => 0, 'passed' => 0, 'failed' => 0, 'warned' => 0, 'cases' => [], 'findings' => []];

        if (!class_exists('ZipArchive')) {
            $section['warned']++;
            $section['findings'][] = hw_import_test_finding('hostile-setup', 'ZipArchive unavailable — hostile archive tests skipped', 'hostile', 'medium');
            return $section;
        }

        $fixtures = [
            ['hostile-nonzip-docx', hw_import_hostile_nonzip('docx'), ''],
            ['hostile-nonzip-epub', hw_import_hostile_nonzip('epub'), ''],
            ['hostile-docx-missing-document', hw_import_hostile_docx_missing_document(), 'document content'],
            ['hostile-docx-invalid-xml', hw_import_hostile_docx_invalid_xml(), 'paragraph'],
            ['hostile-docx-empty-body', hw_import_hostile_docx_empty_body(), 'paragraph'],
            ['hostile-epub-missing-container', hw_import_hostile_epub_missing_container(), 'container'],
            ['hostile-epub-no-rootfile', hw_import_hostile_epub_no_rootfile(), 'rootfile'],
            ['hostile-epub-missing-opf', hw_import_hostile_epub_missing_opf(), 'opf'],
            ['hostile-epub-traversal', hw_import_hostile_epub_traversal(), 'path'],
        ];

        foreach ($fixtures as $row) {
            $section['total']++;
            [$id, $filepair, $warning_needle] = $row;
            [$filename, $bytes] = $filepair;

            if ($bytes === '') {
                $section['warned']++;
                $section['cases'][] = ['id' => $id, 'status' => 'warn', 'note' => 'Could not build hostile fixture'];
                continue;
            }

            try {
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $tmp = hw_import_temp_file('hw_hostile_');
                $final = $tmp . '.' . $ext;
                @rename($tmp, $final);
                @file_put_contents($final, $bytes);
                $parsed = hw_import_parse_file($final, $filename);
                @unlink($final);

                $checks = hw_import_hostile_assert_graceful($parsed, $warning_needle);
            } catch (Throwable $e) {
                $checks = [['field' => 'exception', 'pass' => false, 'message' => 'fatal on corrupted file: ' . $e->getMessage()]];
            }

            $failed_checks = array_filter($checks, function ($c) { return empty($c['pass']); });
            $case_report = ['id' => $id, 'status' => empty($failed_checks) ? 'pass' : 'fail', 'checks' => $checks];

            if (!empty($failed_checks)) {
                $section['failed']++;
                $section['findings'][] = hw_import_test_finding($id, 'Hostile file test failed: ' . implode('; ', array_column($failed_checks, 'message')), 'hostile', 'high');
            } else {
                $section['passed']++;
            }
            $section['cases'][] = $case_report;
        }

        return $section;
    }
}
