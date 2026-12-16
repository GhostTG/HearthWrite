<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * HearthWrite Import — Layer-1 document generator / fuzzer.
 *
 * Programmatically emits TXT/MD/DOCX/EPUB documents with varied heading
 * conventions, encodings, and hostile payloads, then asserts *roundtrip*
 * invariants: the parser must recover the structure the generator encoded
 * (title, chapter count, chapter titles, per-chapter body markers), must not
 * bleed text between chapters, must never emit active markup, and must
 * round-trip non-ASCII content through the declared encoding.
 *
 * This is a *library + CLI* like tools/hw-test-import-suite.php:
 *   - Required in "library" mode by hw_import_test_bootstrap() and used via
 *     hw_import_test_run_fuzzer() (a new 'fuzz' section in the suite).
 *   - Run standalone to emit a reproducible fixture for inspection:
 *       php tools/hw-import-doc-fuzzer.php --seed=3 --out=/tmp
 *
 * Determinism: every case is derived from an integer seed via a self-contained
 * 31-bit LCG, so a failing case reports "seed=N" and can be regenerated exactly.
 *
 * Pure PHP (no WordPress) is used in the generator so the standalone CLI works
 * without wp-load; the assertion engine runs only under WordPress (it uses
 * wp_strip_all_tags()).
 */

/* ─── Deterministic RNG ──────────────────────────────────────────── */

if (!class_exists('HW_Import_Doc_Rng')) {
    final class HW_Import_Doc_Rng {
        /** @var int */
        private $state;

        public function __construct($seed = 1) {
            // 31-bit LCG (MINSTD); product stays well under PHP_INT_MAX.
            $this->state = ((int) $seed & 0x7FFFFFFF) ?: 1;
        }

        /** @return float [0,1) */
        public function nextFloat() {
            $this->state = ($this->state * 48271) % 2147483647;
            return $this->state / 2147483647;
        }

        /** @return int in [min,max] */
        public function int($min, $max) {
            if ($max <= $min) {
                return $min;
            }
            return $min + (int) floor($this->nextFloat() * ($max - $min + 1));
        }

        /** @return mixed */
        public function pick(array $arr) {
            return $arr[$this->int(0, count($arr) - 1)];
        }

        /** @return bool */
        public function bool($p = 0.5) {
            return $this->nextFloat() < $p;
        }
    }
}

/* ─── Word bank + prose ──────────────────────────────────────────── */

if (!function_exists('hw_import_docgen_word_bank')) {
    function hw_import_docgen_word_bank() {
        return [
            'ember', 'lantern', 'harbor', 'quill', 'ink', 'ledge', 'cobble', 'salt',
            'tide', 'parchment', 'wick', 'ledger', 'mist', 'ash', 'pine', 'road',
            'rain', 'desk', 'boot', 'clerk', 'courier', 'mason', 'hearth', 'dawn',
            'dusk', 'spark', 'flood', 'bargain', 'silence', 'storm', 'valley', 'light',
            'margin', 'fold', 'seam', 'dust', 'shelf', 'wax', 'oak', 'gate',
            'candle', 'river', 'stone', 'market', 'crowd', 'night', 'winter', 'shadow',
        ];
    }
}

if (!function_exists('hw_import_docgen_prose')) {
    /**
     * Generate a prose paragraph of exactly $words words, embedding $marker at a
     * fixed interior position and (optionally) $sentinel shortly after it.
     * First letter is capitalized and the paragraph ends with a full stop, so it
     * is never mistaken for a subtitle/heading line.
     */
    function hw_import_docgen_prose(HW_Import_Doc_Rng $rng, $words, $marker, $sentinel = '') {
        $bank = hw_import_docgen_word_bank();
        $n = count($bank);
        $out = [];
        for ($i = 0; $i < $words; $i++) {
            $w = $bank[$rng->int(0, $n - 1)];
            if ($i > 0 && $w === $out[$i - 1]) {
                $w = $bank[$rng->int(0, $n - 1)];
            }
            $out[] = $w;
        }
        $pos = min($words - 1, 4);
        $out[$pos] = $marker;
        if ($sentinel !== '') {
            $out[min($words - 1, $pos + 3)] = $sentinel;
        }
        $text = implode(' ', $out);
        $text = strtoupper(substr($text, 0, 1)) . substr($text, 1) . '.';
        return $text;
    }
}

/* ─── Small formatters ───────────────────────────────────────────── */

if (!function_exists('hw_import_docgen_word_num')) {
    function hw_import_docgen_word_num($n) {
        $map = [1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five', 6 => 'Six',
            7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve'];
        return isset($map[$n]) ? $map[$n] : (string) $n;
    }
}

if (!function_exists('hw_import_docgen_roman')) {
    function hw_import_docgen_roman($n) {
        $map = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
        return isset($map[$n]) ? $map[$n] : (string) $n;
    }
}

/* ─── Encoding helpers ───────────────────────────────────────────── */

if (!function_exists('hw_import_docgen_sentinel_for')) {
    function hw_import_docgen_sentinel_for($encoding) {
        switch ($encoding) {
            case 'cp1252':
                return 'SENTINEL-€—™œž·Ø';
            case 'iso88591':
                return 'SENTINEL-çµéà';
            default:
                return 'SENTINEL-Ω≈ç√∫~µ-café-雪焰';
        }
    }
}

if (!function_exists('hw_import_docgen_encode')) {
    function hw_import_docgen_encode($utf8, $encoding) {
        switch ($encoding) {
            case 'utf8':
                return $utf8;
            case 'utf8bom':
                return "\xEF\xBB\xBF" . $utf8;
            case 'utf16le':
                return "\xFF\xFE" . mb_convert_encoding($utf8, 'UTF-16LE', 'UTF-8');
            case 'utf16be':
                return "\xFE\xFF" . mb_convert_encoding($utf8, 'UTF-16BE', 'UTF-8');
            case 'cp1252':
                return mb_convert_encoding($utf8, 'Windows-1252', 'UTF-8');
            case 'iso88591':
                return mb_convert_encoding($utf8, 'ISO-8859-1', 'UTF-8');
            default:
                return $utf8;
        }
    }
}

/* ─── Heading formatter ──────────────────────────────────────────── */

if (!function_exists('hw_import_docgen_heading')) {
    /**
     * Produce a heading line for chapter $i (1-based) of $n, in $style.
     * Returns null when the style has no heading line (no-headings fallback).
     */
    function hw_import_docgen_heading($style, $i, $n, $cid) {
        $tm = 'TITLE' . $cid . $i;
        switch ($style) {
            case 'ch-num':
                return "Chapter {$i}: {$tm}";
            case 'ch-word':
                return 'Chapter ' . hw_import_docgen_word_num($i) . ": {$tm}";
            case 'ch-roman':
                return 'Chapter ' . hw_import_docgen_roman($i) . ": {$tm}";
            case 'ch-abbrev':
                return "Ch. {$i} {$tm}";
            case 'md-h1':
                return "# Chapter {$i}: {$tm}";
            case 'md-h2':
                return "## {$tm}";
            case 'numbered':
                return "{$i}. {$tm}";
            case 'paren':
                return "{$i}) {$tm}";
            case 'part':
                return 'Part ' . hw_import_docgen_roman($i) . ": {$tm}";
            case 'named':
                if ($i === 1) {
                    return "Prologue: {$tm}";
                }
                if ($i === $n) {
                    return "Epilogue: {$tm}";
                }
                return "Chapter {$i}: {$tm}";
            case 'cjk':
                return "第{$i}章 {$tm}";
            case 'no-headings':
                return null;
            default:
                return "Chapter {$i}: {$tm}";
        }
    }
}

/* ─── Hostile payloads ───────────────────────────────────────────── */

if (!function_exists('hw_import_docgen_hostile_text')) {
    function hw_import_docgen_hostile_text() {
        return '<script>alert(1)</script> <img src=x onerror=alert(1)> '
            . '<a href="javascript:alert(1)">link</a> <p style="color:red">styled</p>';
    }
}

/* ─── TXT / MD builder ───────────────────────────────────────────── */

if (!function_exists('hw_import_docgen_build_text')) {
    function hw_import_docgen_build_text($cid, array $recipe, HW_Import_Doc_Rng $rng) {
        $format = $recipe['format']; // 'txt' or 'md'
        $style = $recipe['style'];
        $chapter_count = (int) $recipe['chapters'];
        $hostile = !empty($recipe['hostile']);
        $encoding = (string) $recipe['encoding'];
        $sentinel = hw_import_docgen_sentinel_for($encoding);

        $title = "HW Fuzz Story {$cid}";
        $lines = [$title, ''];

        $spec_chapters = [];
        for ($i = 1; $i <= $chapter_count; $i++) {
            $heading = hw_import_docgen_heading($style, $i, $chapter_count, $cid);
            if ($heading !== null) {
                $lines[] = $heading;
            }
            $body_marker = 'BODY' . $cid . $i;
            $title_marker = ($heading !== null) ? 'TITLE' . $cid . $i : '';
            $sentinel_here = ($i === 1) ? $sentinel : '';
            $words = ($style === 'no-headings') ? 60 : 40;
            $lines[] = hw_import_docgen_prose($rng, $words, $body_marker, $sentinel_here);
            if ($hostile && $i === $chapter_count) {
                $lines[] = hw_import_docgen_hostile_text();
            }
            $lines[] = '';
            $spec_chapters[] = [
                'title_marker' => $title_marker,
                'body_marker'  => $body_marker,
                'sentinel'     => $sentinel_here,
            ];
        }

        $text = implode("\n", $lines);
        $bytes = hw_import_docgen_encode($text, $encoding);
        $ext = ($format === 'md') ? 'md' : 'txt';

        return [
            'filename' => 'fuzz-' . $cid . '.' . $ext,
            'bytes'    => $bytes,
            'spec'     => [
                'format'        => $format,
                'encoding'      => $encoding,
                'hostile'       => $hostile,
                'style'         => $style,
                'title'         => $title,
                'chapter_count' => $chapter_count,
                'chapters'      => $spec_chapters,
            ],
        ];
    }
}

/* ─── DOCX builder ───────────────────────────────────────────────── */

if (!function_exists('hw_import_docgen_xml_esc')) {
    function hw_import_docgen_xml_esc($s) {
        return htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('hw_import_docgen_build_docx')) {
    function hw_import_docgen_build_docx($cid, array $recipe, HW_Import_Doc_Rng $rng) {
        $chapter_count = (int) $recipe['chapters'];
        $hostile = !empty($recipe['hostile']);
        $style = (string) $recipe['style'];
        $title = "HW Fuzz Story {$cid}";

        $paras = [];
        // Title paragraph (docx parser also prefers docProps/core.xml title).
        $paras[] = ['style' => 'Title', 'text' => $title, 'bold' => false, 'italic' => false];

        $spec_chapters = [];
        for ($i = 1; $i <= $chapter_count; $i++) {
            $tm = 'TITLE' . $cid . $i;
            $body_marker = 'BODY' . $cid . $i;

            if ($style === 'regex-fallback') {
                $paras[] = ['style' => '', 'text' => "Chapter {$i}: {$tm}", 'bold' => true, 'italic' => false];
            } else {
                $hstyle = ($style === 'heading2') ? 'Heading2' : 'Heading1';
                $paras[] = ['style' => $hstyle, 'text' => "Chapter {$i}: {$tm}", 'bold' => false, 'italic' => false];
            }

            $paras[] = ['style' => '', 'text' => hw_import_docgen_prose($rng, 40, $body_marker, ''), 'bold' => ($i % 2 === 1), 'italic' => false];
            if ($hostile && $i === $chapter_count) {
                $paras[] = ['style' => '', 'text' => '<script>alert(1)</script> <img src=x onerror=alert(1)>', 'bold' => false, 'italic' => false];
            }
            $spec_chapters[] = ['title_marker' => $tm, 'body_marker' => $body_marker, 'sentinel' => ''];
        }

        // Build word/document.xml.
        $body_xml = '';
        foreach ($paras as $p) {
            $pPr = '';
            if ($p['style'] !== '') {
                $pPr = '<w:pPr><w:pStyle w:val="' . hw_import_docgen_xml_esc($p['style']) . '"/></w:pPr>';
            }
            $rPr = '';
            if ($p['bold'] || $p['italic']) {
                $rPr = '<w:rPr>';
                if ($p['bold']) {
                    $rPr .= '<w:b/>';
                }
                if ($p['italic']) {
                    $rPr .= '<w:i/>';
                }
                $rPr .= '</w:rPr>';
            }
            $body_xml .= '<w:p>' . $pPr . '<w:r>' . $rPr
                . '<w:t xml:space="preserve">' . hw_import_docgen_xml_esc($p['text']) . '</w:t></w:r></w:p>';
        }

        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body>' . $body_xml . '</w:body></w:document>';

        $core = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/">'
            . '<dc:title>' . hw_import_docgen_xml_esc($title) . '</dc:title>'
            . '<dc:creator>Fuzz Author</dc:creator>'
            . '<dc:description>Fuzz generated description.</dc:description>'
            . '</cp:coreProperties>';

        $content_types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '</Relationships>';

        $zip = new ZipArchive();
        $tmp = hw_import_docgen_temp_zip();
        if ($zip->open($tmp, ZipArchive::CREATE) !== true) {
            return ['filename' => 'fuzz-' . $cid . '.docx', 'bytes' => '', 'spec' => []];
        }
        $zip->addFromString('[Content_Types].xml', $content_types);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('word/document.xml', $document);
        $zip->addFromString('docProps/core.xml', $core);
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return [
            'filename' => 'fuzz-' . $cid . '.docx',
            'bytes'    => $bytes,
            'spec'     => [
                'format'        => 'docx',
                'encoding'      => 'utf8',
                'hostile'       => $hostile,
                'style'         => $style,
                'title'         => $title,
                'author'        => 'Fuzz Author',
                'chapter_count' => $chapter_count,
                'chapters'      => $spec_chapters,
            ],
        ];
    }
}

/* ─── EPUB builder ───────────────────────────────────────────────── */

if (!function_exists('hw_import_docgen_build_epub')) {
    function hw_import_docgen_build_epub($cid, array $recipe, HW_Import_Doc_Rng $rng) {
        $chapter_count = (int) $recipe['chapters'];
        $hostile = !empty($recipe['hostile']);
        $style = (string) $recipe['style'];
        $title = "HW Fuzz Story {$cid}";

        $spec_chapters = [];
        $xhtml_docs = [];
        $manifest_items = '';
        $spine_items = '';

        if ($style === 'single-per-file') {
            for ($i = 1; $i <= $chapter_count; $i++) {
                $tm = 'TITLE' . $cid . $i;
                $body_marker = 'BODY' . $cid . $i;
                $para = hw_import_docgen_prose($rng, 40, $body_marker, '');
                $body = "<h1>Chapter {$i}: {$tm}</h1><p>" . hw_import_docgen_xml_esc($para) . '</p>';
                if ($hostile && $i === $chapter_count) {
                    $body .= '<script>alert(1)</script><img src="x" onerror="alert(1)"/><p style="color:red">styled</p>';
                }
                $xhtml_docs[] = hw_import_docgen_xhtml($body);
                $manifest_items .= '<item id="ch' . $i . '" href="ch' . $i . '.xhtml" media-type="application/xhtml+xml"/>';
                $spine_items .= '<itemref idref="ch' . $i . '"/>';
                $spec_chapters[] = ['title_marker' => $tm, 'body_marker' => $body_marker, 'sentinel' => ''];
            }
        } else {
            // multi-heading-file / h2-multi: many headings inside ONE spine item.
            $tag = ($style === 'h2-multi') ? 'h2' : 'h1';
            $body = '';
            for ($i = 1; $i <= $chapter_count; $i++) {
                $tm = 'TITLE' . $cid . $i;
                $body_marker = 'BODY' . $cid . $i;
                $para = hw_import_docgen_prose($rng, 40, $body_marker, '');
                $body .= "<{$tag}>Chapter {$i}: {$tm}</{$tag}><p>" . hw_import_docgen_xml_esc($para) . '</p>';
                if ($hostile && $i === $chapter_count) {
                    $body .= '<script>alert(1)</script><img src="x" onerror="alert(1)"/><p style="color:red">styled</p>';
                }
                $spec_chapters[] = ['title_marker' => $tm, 'body_marker' => $body_marker, 'sentinel' => ''];
            }
            $xhtml_docs[] = hw_import_docgen_xhtml($body);
            $manifest_items .= '<item id="ch1" href="ch1.xhtml" media-type="application/xhtml+xml"/>';
            $spine_items .= '<itemref idref="ch1"/>';
        }

        $manifest_items .= '<item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/>';

        $opf = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<package xmlns="http://www.idpf.org/2007/opf" unique-identifier="uid" version="3.0">'
            . '<metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'
            . '<dc:identifier id="uid">fuzz-' . $cid . '</dc:identifier>'
            . '<dc:title>' . hw_import_docgen_xml_esc($title) . '</dc:title>'
            . '<dc:creator>Fuzz Author</dc:creator>'
            . '<dc:description>Fuzz generated description.</dc:description>'
            . '</metadata>'
            . '<manifest>' . $manifest_items . '</manifest>'
            . '<spine toc="ncx">' . $spine_items . '</spine>'
            . '</package>';

        $container = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">'
            . '<rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles>'
            . '</container>';

        $zip = new ZipArchive();
        $tmp = hw_import_docgen_temp_zip();
        if ($zip->open($tmp, ZipArchive::CREATE) !== true) {
            return ['filename' => 'fuzz-' . $cid . '.epub', 'bytes' => '', 'spec' => []];
        }
        $zip->addFromString('mimetype', 'application/epub+zip');
        $zip->addFromString('META-INF/container.xml', $container);
        $zip->addFromString('OEBPS/content.opf', $opf);
        foreach ($xhtml_docs as $idx => $doc) {
            $zip->addFromString('OEBPS/ch' . ($idx + 1) . '.xhtml', $doc);
        }
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return [
            'filename' => 'fuzz-' . $cid . '.epub',
            'bytes'    => $bytes,
            'spec'     => [
                'format'        => 'epub',
                'encoding'      => 'utf8',
                'hostile'       => $hostile,
                'style'         => $style,
                'title'         => $title,
                'author'        => 'Fuzz Author',
                'chapter_count' => $chapter_count,
                'chapters'      => $spec_chapters,
            ],
        ];
    }
}

if (!function_exists('hw_import_docgen_xhtml')) {
    function hw_import_docgen_xhtml($body) {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>Chapter</title></head>'
            . '<body>' . $body . '</body></html>';
    }
}

if (!function_exists('hw_import_docgen_temp_zip')) {
    function hw_import_docgen_temp_zip() {
        $dir = function_exists('get_temp_dir') ? get_temp_dir() : sys_get_temp_dir();
        $path = @tempnam($dir, 'hw_fuzz_zip_');
        if ($path !== false) {
            // ZipArchive::open(..., CREATE) on an existing empty file is
            // deprecated — open a fresh (non-existent) path instead.
            @unlink($path);
        } else {
            $path = $dir . DIRECTORY_SEPARATOR . 'hw_fuzz_zip_' . uniqid('', true);
        }
        return $path;
    }
}

/* ─── Recipe schedule (guarantees matrix coverage) ───────────────── */

if (!function_exists('hw_import_docgen_recipes')) {
    function hw_import_docgen_recipes() {
        return [
            ['format' => 'txt',  'encoding' => 'utf8',     'style' => 'ch-num',     'hostile' => false, 'chapters' => 3],
            ['format' => 'txt',  'encoding' => 'utf8bom',  'style' => 'ch-word',    'hostile' => false, 'chapters' => 2],
            ['format' => 'txt',  'encoding' => 'utf16le',  'style' => 'md-h1',      'hostile' => false, 'chapters' => 3],
            ['format' => 'txt',  'encoding' => 'utf16be',  'style' => 'numbered',   'hostile' => false, 'chapters' => 2],
            ['format' => 'txt',  'encoding' => 'cp1252',   'style' => 'ch-abbrev',  'hostile' => false, 'chapters' => 2],
            ['format' => 'txt',  'encoding' => 'iso88591', 'style' => 'ch-roman',   'hostile' => false, 'chapters' => 2],
            ['format' => 'md',   'encoding' => 'utf8',     'style' => 'md-h2',      'hostile' => true,  'chapters' => 3],
            ['format' => 'txt',  'encoding' => 'utf8',     'style' => 'named',      'hostile' => false, 'chapters' => 3],
            ['format' => 'txt',  'encoding' => 'utf8',     'style' => 'part',       'hostile' => false, 'chapters' => 2],
            ['format' => 'txt',  'encoding' => 'utf8',     'style' => 'cjk',        'hostile' => false, 'chapters' => 2],
            ['format' => 'txt',  'encoding' => 'utf8',     'style' => 'no-headings','hostile' => false, 'chapters' => 1],
            ['format' => 'docx', 'encoding' => 'utf8',     'style' => 'heading1',   'hostile' => false, 'chapters' => 3],
            ['format' => 'docx', 'encoding' => 'utf8',     'style' => 'heading2',   'hostile' => true,  'chapters' => 2],
            ['format' => 'docx', 'encoding' => 'utf8',     'style' => 'regex-fallback', 'hostile' => false, 'chapters' => 3],
            ['format' => 'epub', 'encoding' => 'utf8',     'style' => 'single-per-file', 'hostile' => false, 'chapters' => 3],
            ['format' => 'epub', 'encoding' => 'utf8',     'style' => 'multi-heading-file', 'hostile' => false, 'chapters' => 3],
            ['format' => 'epub', 'encoding' => 'utf8',     'style' => 'h2-multi',   'hostile' => true,  'chapters' => 2],
        ];
    }
}

/* ─── Case generator ─────────────────────────────────────────────── */

if (!function_exists('hw_import_docgen_generate')) {
    /**
     * Generate one deterministic fuzz case from a seed.
     *
     * @return array{filename:string,bytes:string,spec:array<string,mixed>}
     */
    function hw_import_docgen_generate($seed) {
        $recipes = hw_import_docgen_recipes();
        $recipe = $recipes[((int) $seed - 1) % count($recipes)];
        $rng = new HW_Import_Doc_Rng($seed);
        $cid = (int) $seed;

        switch ($recipe['format']) {
            case 'txt':
            case 'md':
                return hw_import_docgen_build_text($cid, $recipe, $rng);
            case 'docx':
                return hw_import_docgen_build_docx($cid, $recipe, $rng);
            case 'epub':
                return hw_import_docgen_build_epub($cid, $recipe, $rng);
            default:
                return ['filename' => '', 'bytes' => '', 'spec' => []];
        }
    }
}

/* ─── Roundtrip invariant assertion engine ───────────────────────── */

if (!function_exists('hw_import_docgen_assert')) {
    /**
     * Assert that a parser result satisfies the generator's spec.
     *
     * @return list<array{field:string,pass:bool,message:string}>
     */
    function hw_import_docgen_assert(array $parsed, array $spec) {
        $checks = [];
        $chapters = (array) ($parsed['chapters'] ?? []);
        $format = (string) ($spec['format'] ?? '');

        // Structural: ok + chapter count.
        $checks[] = ['field' => 'ok', 'pass' => !empty($parsed['ok']), 'message' => 'expected ok=true'];
        $expect_count = (int) $spec['chapter_count'];
        $checks[] = [
            'field' => 'chapter_count',
            'pass' => count($chapters) === $expect_count,
            'message' => "expected {$expect_count} chapters, got " . count($chapters),
        ];

        // Per-chapter fidelity.
        $all_plain = '';
        foreach ($chapters as $ch) {
            $all_plain .= wp_strip_all_tags((string) ($ch['content'] ?? '')) . "\n";
        }

        foreach ((array) $spec['chapters'] as $i => $ch_spec) {
            $idx = $i + 1;
            $ch = $chapters[$i] ?? [];
            $title = (string) ($ch['title'] ?? '');
            $content = (string) ($ch['content'] ?? '');
            $plain = wp_strip_all_tags($content);

            if (!empty($ch_spec['title_marker'])) {
                $checks[] = [
                    'field' => "title_{$idx}",
                    'pass' => stripos($title, (string) $ch_spec['title_marker']) !== false,
                    'message' => "chapter {$idx} title missing marker {$ch_spec['title_marker']} (got '{$title}')",
                ];
            }
            $checks[] = [
                'field' => "title_nonempty_{$idx}",
                'pass' => $title !== '',
                'message' => "chapter {$idx} has an empty title",
            ];
            $checks[] = [
                'field' => "wc_{$idx}",
                'pass' => (int) ($ch['word_count'] ?? 0) > 0,
                'message' => "chapter {$idx} has zero word count",
            ];
            if (!empty($ch_spec['body_marker'])) {
                $checks[] = [
                    'field' => "body_{$idx}",
                    'pass' => strpos($plain, (string) $ch_spec['body_marker']) !== false,
                    'message' => "chapter {$idx} missing body marker {$ch_spec['body_marker']}",
                ];
            }
            if (!empty($ch_spec['sentinel'])) {
                $checks[] = [
                    'field' => "sentinel_{$idx}",
                    'pass' => strpos($plain, (string) $ch_spec['sentinel']) !== false,
                    'message' => "chapter {$idx} did not round-trip sentinel ({$ch_spec['sentinel']})",
                ];
            }
        }

        // No cross-chapter bleed.
        $bleed = [];
        foreach ((array) $spec['chapters'] as $i => $ch_spec) {
            $marker = (string) ($ch_spec['body_marker'] ?? '');
            if ($marker === '') {
                continue;
            }
            foreach ($chapters as $j => $ch) {
                if ($j === $i) {
                    continue;
                }
                $other = wp_strip_all_tags((string) ($ch['content'] ?? ''));
                if (strpos($other, $marker) !== false) {
                    $bleed[] = "marker {$marker} leaked into chapter " . ($j + 1);
                }
            }
        }
        $checks[] = [
            'field' => 'no_bleed',
            'pass' => empty($bleed),
            'message' => $bleed ? implode('; ', $bleed) : 'no cross-chapter bleed',
        ];

        // Story title + author.
        if (array_key_exists('title', $spec)) {
            $checks[] = [
                'field' => 'story_title',
                'pass' => (string) ($parsed['title'] ?? '') === (string) $spec['title'],
                'message' => "expected story title '{$spec['title']}', got '" . ($parsed['title'] ?? '') . "'",
            ];
        }
        if (array_key_exists('author', $spec)) {
            $checks[] = [
                'field' => 'author',
                'pass' => (string) ($parsed['author'] ?? '') === (string) $spec['author'],
                'message' => "expected author '{$spec['author']}', got '" . ($parsed['author'] ?? '') . "'",
            ];
        }

        // Hostile payload / security.
        if (!empty($spec['hostile'])) {
            foreach (['<script', '<iframe', '<svg', '<img', '<a href', '<p style'] as $bad) {
                $checks[] = [
                    'field' => 'no_active_' . md5($bad),
                    'pass' => stripos($all_plain, $bad) === false,
                    'message' => "active content '{$bad}' leaked into output",
                ];
            }
            // TXT/MD/DOCX escape content (esc_html), EPUB strips via wp_kses.
            if (in_array($format, ['txt', 'md', 'docx'], true)) {
                $checks[] = [
                    'field' => 'escaped_script',
                    'pass' => stripos($all_plain, '&lt;script') !== false,
                    'message' => 'escaped script marker missing',
                ];
            }
        }

        // Document import must never leave bodies pending.
        $checks[] = [
            'field' => 'bodies_pending',
            'pass' => (int) ($parsed['bodies_pending'] ?? 0) === 0,
            'message' => 'expected bodies_pending=0, got ' . (int) ($parsed['bodies_pending'] ?? 0),
        ];

        return $checks;
    }
}

/* ─── Suite section runner ───────────────────────────────────────── */

if (!function_exists('hw_import_test_run_fuzzer')) {
    /**
     * Run the Layer-1 fuzzer as a suite section. Deterministic and offline.
     *
     * @param int $iterations Number of seeds to run (defaults to the full matrix).
     * @return array Section report (same shape as the other hw_import_test_run_*).
     */
    function hw_import_test_run_fuzzer($iterations = 0) {
        $section = ['name' => 'fuzz', 'total' => 0, 'passed' => 0, 'failed' => 0, 'warned' => 0, 'cases' => [], 'findings' => []];

        $iterations = (int) $iterations;
        if ($iterations <= 0) {
            $iterations = count(hw_import_docgen_recipes());
        }

        for ($seed = 1; $seed <= $iterations; $seed++) {
            $case = hw_import_docgen_generate($seed);
            $spec = (array) ($case['spec'] ?? []);
            $format = (string) ($spec['format'] ?? '');
            $id = 'fuzz-' . $seed . '-' . ($format !== '' ? $format : 'unknown');

            if ($format === '' || $case['bytes'] === '') {
                $section['total']++;
                $section['warned']++;
                $section['cases'][] = ['id' => $id, 'status' => 'warn', 'note' => 'Generator could not produce this case'];
                continue;
            }

            // DOCX/EPUB require ZipArchive both to generate and to parse.
            if (in_array($format, ['docx', 'epub'], true) && !class_exists('ZipArchive')) {
                $section['total']++;
                $section['warned']++;
                $section['cases'][] = ['id' => $id, 'status' => 'warn', 'note' => 'ZipArchive unavailable — skipped'];
                $section['findings'][] = hw_import_test_finding($id, 'ZipArchive unavailable; skipped ' . $format . ' case', 'fuzz', 'low');
                continue;
            }

            $section['total']++;

            // Stage bytes to a temp file with the correct extension so the
            // router (hw_import_parse_file) dispatches to the right parser.
            $ext = ($format === 'md') ? 'md' : $format;
            $tmp = hw_import_temp_file('hw_fuzz_');
            $final = $tmp . '.' . $ext;
            @rename($tmp, $final);
            @file_put_contents($final, $case['bytes']);
            $parsed = hw_import_parse_file($final, 'fuzz-' . $seed . '.' . $ext);
            @unlink($final);

            $checks = hw_import_docgen_assert($parsed, $spec);
            $failed_checks = array_filter($checks, function ($c) { return empty($c['pass']); });

            $case_report = [
                'id'       => $id,
                'status'   => empty($failed_checks) ? 'pass' : 'fail',
                'seed'     => $seed,
                'format'   => $format,
                'encoding' => (string) ($spec['encoding'] ?? ''),
                'style'    => (string) ($spec['style'] ?? ''),
                'checks'   => $checks,
            ];

            if (!empty($failed_checks)) {
                $section['failed']++;
                $section['findings'][] = hw_import_test_finding(
                    $id,
                    'Fuzz roundtrip failed (seed=' . $seed . ', ' . $format . '/' . ($spec['encoding'] ?? '?') . '/' . ($spec['style'] ?? '?') . '): '
                        . implode('; ', array_column($failed_checks, 'message')),
                    'fuzz',
                    'high'
                );
            } else {
                $section['passed']++;
            }
            $section['cases'][] = $case_report;
        }

        return $section;
    }
}

/* ─── Standalone CLI (emit a fixture for inspection) ─────────────── */

if (!function_exists('hw_import_docgen_cli')) {
    function hw_import_docgen_cli(array $argv) {
        $seed = 1;
        $out = '';
        for ($i = 1, $n = count($argv); $i < $n; $i++) {
            $a = (string) $argv[$i];
            if (strpos($a, '--seed=') === 0) {
                $seed = (int) substr($a, 7);
            } elseif (strpos($a, '--out=') === 0) {
                $out = (string) substr($a, 6);
            }
        }
        $case = hw_import_docgen_generate($seed);
        $dir = $out !== '' ? rtrim($out, '/\\') : sys_get_temp_dir();
        $path = $dir . DIRECTORY_SEPARATOR . $case['filename'];
        if (@file_put_contents($path, $case['bytes']) === false) {
            fwrite(STDERR, "Could not write {$path}\n");
            exit(1);
        }
        echo 'wrote ' . $path . "\n\nspec:\n";
        echo json_encode($case['spec'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
}

/* ─── Standalone CLI entrypoint ──────────────────────────────────── */

if (PHP_SAPI === 'cli' && !defined('HW_IMPORT_TEST_LIBRARY') && !defined('HW_IMPORT_DOC_FUZZER_NO_CLI')) {
    hw_import_docgen_cli($argv);
    exit(0);
}
