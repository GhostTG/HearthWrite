<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * HearthWrite Import — Layer-2 URL adapter fuzzer.
 *
 * Takes the offline URL-adapter golden fixtures (tests/import/fixtures/url-*.html)
 * and applies deterministic, seeded DOM mutations, then asserts *differential*
 * invariants: benign mutations (wrapping, attribute reordering, whitespace,
 * entity encoding, realistic chrome, host casing) must produce the SAME parse
 * result as the untouched fixture, while hostile mutations (script injection,
 * mid-tag truncation, null bytes) must never fatal and must never leak active
 * markup into the parsed fields.
 *
 * Runs inside the import test suite (library mode) as the 'fuzz-url' section
 * via hw_import_test_run_url_fuzzer(). The standalone CLI dumps a mutated
 * fixture for inspection without WordPress:
 *   php tools/hw-import-url-fuzzer.php --fixture=url-royalroad-fiction.html --mutation=chrome-inject --out=/tmp
 */

if (PHP_SAPI === 'cli' && !defined('HW_IMPORT_TEST_LIBRARY')) {
    hw_import_url_fuzzer_cli($argv);
    exit(0);
}

/* ─── RNG reuse (from the doc fuzzer) ────────────────────────────── */

if (!function_exists('hw_import_url_fuzzer_rng')) {
    function hw_import_url_fuzzer_rng($seed) {
        if (!class_exists('HW_Import_Doc_Rng')) {
            require_once __DIR__ . '/hw-import-doc-fuzzer.php';
        }
        return new HW_Import_Doc_Rng($seed);
    }
}

/* ─── DOM loader (WordPress-free) ────────────────────────────────── */

if (!function_exists('hw_import_url_fuzzer_load_dom')) {
    function hw_import_url_fuzzer_load_dom($html) {
        if (!class_exists('DOMDocument')) {
            return null;
        }
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $ok = $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        return $ok ? $dom : null;
    }
}

/* ─── Mutation catalog ───────────────────────────────────────────── */

if (!function_exists('hw_import_url_fuzzer_mutations')) {
    function hw_import_url_fuzzer_mutations() {
        return [
            'identity'       => 'benign',
            'wrap-toc'       => 'benign',
            'shuffle-attrs'  => 'benign',
            'whitespace'     => 'benign',
            'entity-encode'  => 'benign',
            'chrome-inject'  => 'benign',
            'case-host'      => 'benign',
            'www-prefix'     => 'benign',
            'script-inject'  => 'hostile',
            'truncate'       => 'hostile',
            'null-bytes'     => 'hostile',
        ];
    }
}

/* ─── Mutators ───────────────────────────────────────────────────── */

if (!function_exists('hw_import_url_fuzzer_content_paths')) {
    /**
     * Platform-specific "content path" hrefs — links that a chrome widget might
     * point at (e.g. a "latest updates" sidebar linking straight into a chapter).
     * These are the URLs the document-wide adapter fallbacks must NOT ingest.
     *
     * @return list<string>
     */
    function hw_import_url_fuzzer_content_paths($platform) {
        $map = [
            'royalroad'       => ['/fiction/1/x/chapter/42/newest'],
            'scribblehub'     => ['/read/42/chapter/1'],
            'archiveofourown' => ['/works/123/chapters/42'],
            'inkitt'          => ['/chapters/42'],
            'tapas'           => ['/episode/42'],
            'webnovel'        => ['/catalog/42'],
        ];
        return isset($map[$platform]) ? $map[$platform] : [];
    }
}

if (!function_exists('hw_import_url_fuzzer_mutate')) {
    /**
     * Apply a mutation to ($html, $url), returning ['html' => ..., 'url' => ...].
     *
     * @return array{html:string,url:string}
     */
    function hw_import_url_fuzzer_mutate($html, $url, $mutation, HW_Import_Doc_Rng $rng, $platform = '') {
        switch ($mutation) {
            case 'identity':
                return ['html' => $html, 'url' => $url];

            case 'wrap-toc':
                $dom = hw_import_url_fuzzer_load_dom($html);
                if (!$dom) {
                    return ['html' => $html, 'url' => $url];
                }
                $xp = new DOMXPath($dom);
                $links = [];
                foreach ($xp->query('//a[@href]') as $a) {
                    $links[] = $a;
                }
                foreach ($links as $a) {
                    $span = $dom->createElement('span');
                    $a->parentNode->insertBefore($span, $a);
                    $span->appendChild($a);
                }
                return ['html' => $dom->saveHTML(), 'url' => $url];

            case 'shuffle-attrs':
                $dom = hw_import_url_fuzzer_load_dom($html);
                if (!$dom) {
                    return ['html' => $html, 'url' => $url];
                }
                $xp = new DOMXPath($dom);
                foreach ($xp->query('//*') as $el) {
                    if (!($el instanceof DOMElement)) {
                        continue;
                    }
                    $attrs = [];
                    $names = [];
                    foreach ($el->attributes as $attr) {
                        $attrs[$attr->name] = $attr->value;
                        $names[] = $attr->name;
                    }
                    if (count($names) < 2) {
                        continue;
                    }
                    for ($i = count($names) - 1; $i > 0; $i--) {
                        $j = $rng->int(0, $i);
                        $t = $names[$i];
                        $names[$i] = $names[$j];
                        $names[$j] = $t;
                    }
                    foreach ($names as $n) {
                        $el->removeAttribute($n);
                    }
                    foreach ($names as $n) {
                        $el->setAttribute($n, $attrs[$n]);
                    }
                }
                return ['html' => $dom->saveHTML(), 'url' => $url];

            case 'whitespace':
                return ['html' => "\r\n\r\n" . str_replace("\n", "\r\n", $html) . "\r\n", 'url' => $url];

            case 'entity-encode':
                // Encode spaces in rendered text nodes as &#32; (decoded back on
                // parse). Script/style blocks carry raw JSON/CSS, not rendered
                // text, so their content is masked off first.
                $protect = [];
                $masked = preg_replace_callback(
                    '#(<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>)#is',
                    function ($m) use (&$protect) {
                        $key = "\x01HWSCRIPT" . count($protect) . "\x01";
                        $protect[$key] = $m[1];
                        return $key;
                    },
                    $html
                );
                $masked = preg_replace_callback('/>[^<]*</', function ($m) {
                    return str_replace(' ', '&#32;', $m[0]);
                }, (string) $masked);
                foreach ($protect as $key => $orig) {
                    $masked = str_replace($key, $orig, $masked);
                }
                return ['html' => (string) $masked, 'url' => $url];

            case 'chrome-inject':
                $dom = hw_import_url_fuzzer_load_dom($html);
                if (!$dom) {
                    return ['html' => $html, 'url' => $url];
                }
                $body = $dom->getElementsByTagName('body')->item(0);
                if (!$body) {
                    return ['html' => $html, 'url' => $url];
                }
                $nav = $dom->createElement('nav');
                $nav->appendChild($dom->createElement('h2', 'Recommended fictions'));
                $rec = $dom->createElement('a', 'Recommended');
                // A recommendation link points to another story's landing page,
                // never to this story's chapter/episode content path.
                $rec->setAttribute('href', '/fiction/888001/another-story');
                $nav->appendChild($rec);
                $body->appendChild($nav);
                $body->appendChild($dom->createElement('footer', 'Site chrome'));
                $aside = $dom->createElement('aside');
                $aside->appendChild($dom->createElement('h2', 'Latest updates'));
                // A "latest updates" sidebar links straight into content paths;
                // adapters must not ingest these as chapters of this story.
                foreach (hw_import_url_fuzzer_content_paths($platform) as $idx => $content_href) {
                    $link = $dom->createElement('a', 'Latest chapter ' . ($idx + 1));
                    $link->setAttribute('href', $content_href);
                    $aside->appendChild($link);
                }
                $aside->appendChild($dom->createElement('h2', 'Advertisement'));
                $body->appendChild($aside);
                return ['html' => $dom->saveHTML(), 'url' => $url];

            case 'case-host':
                return ['html' => $html, 'url' => hw_import_url_fuzzer_case_host($url)];

            case 'www-prefix':
                return ['html' => $html, 'url' => hw_import_url_fuzzer_www_prefix($url)];

            case 'script-inject':
                $dom = hw_import_url_fuzzer_load_dom($html);
                if (!$dom) {
                    return ['html' => $html, 'url' => $url];
                }
                $body = $dom->getElementsByTagName('body')->item(0);
                if (!$body) {
                    return ['html' => $html, 'url' => $url];
                }
                $body->appendChild($dom->createElement('script', 'alert(1)'));
                $img = $dom->createElement('img');
                $img->setAttribute('src', 'x');
                $img->setAttribute('onerror', 'alert(1)');
                $body->appendChild($img);
                $a = $dom->createElement('a', 'click');
                $a->setAttribute('href', 'javascript:alert(1)');
                $body->appendChild($a);
                return ['html' => $dom->saveHTML(), 'url' => $url];

            case 'truncate':
                $frac = $rng->int(30, 70) / 100;
                return ['html' => substr($html, 0, (int) (strlen($html) * $frac)), 'url' => $url];

            case 'null-bytes':
                $out = $html;
                $pos = strpos($out, 'content="');
                if ($pos !== false) {
                    $out = substr_replace($out, "\0", $pos + strlen('content="'), 0);
                }
                $pos = strpos($out, 'href="');
                if ($pos !== false) {
                    $out = substr_replace($out, "\0", $pos + strlen('href="'), 0);
                }
                return ['html' => $out, 'url' => $url];

            default:
                return ['html' => $html, 'url' => $url];
        }
    }
}

if (!function_exists('hw_import_url_fuzzer_case_host')) {
    function hw_import_url_fuzzer_case_host($url) {
        $parts = wp_parse_url($url);
        if (empty($parts['host'])) {
            return $url;
        }
        return str_replace($parts['host'], strtoupper($parts['host']), $url);
    }
}

if (!function_exists('hw_import_url_fuzzer_www_prefix')) {
    function hw_import_url_fuzzer_www_prefix($url) {
        $parts = wp_parse_url($url);
        if (empty($parts['host']) || str_starts_with(strtolower($parts['host']), 'www.')) {
            return $url;
        }
        return str_replace($parts['host'], 'www.' . $parts['host'], $url);
    }
}

/* ─── Base cases (certified TOC fixtures) ────────────────────────── */

if (!function_exists('hw_import_url_fuzzer_base_cases')) {
    /**
     * @return list<array{id:string,platform:string,file:string,source_url:string}>
     */
    function hw_import_url_fuzzer_base_cases(array $manifest, $theme_dir) {
        $out = [];
        $fixtures_dir = rtrim((string) $theme_dir, '/\\') . '/tests/import/fixtures';
        foreach ((array) ($manifest['url_adapters'] ?? []) as $f) {
            $f = (array) $f;
            if (($f['kind'] ?? 'toc') === 'chapter') {
                continue;
            }
            $tier = (string) ($f['tier'] ?? ($f['expect']['quality_tier'] ?? ''));
            if ($tier !== 'certified') {
                continue;
            }
            $file = $fixtures_dir . '/' . ($f['file'] ?? '');
            if (!is_readable($file)) {
                continue;
            }
            $out[] = [
                'id'         => (string) ($f['id'] ?? basename((string) ($f['file'] ?? ''))),
                'platform'   => (string) ($f['platform'] ?? ''),
                'file'       => $file,
                'source_url' => (string) ($f['source_url'] ?? ''),
            ];
        }
        return $out;
    }
}

/* ─── Active-content needles ─────────────────────────────────────── */

if (!function_exists('hw_import_url_fuzzer_active_needles')) {
    function hw_import_url_fuzzer_active_needles() {
        return ['<script', '<iframe', '<svg', '<img', '<a href', 'onerror=', 'onclick=', 'javascript:'];
    }
}

if (!function_exists('hw_import_url_fuzzer_flatten')) {
    function hw_import_url_fuzzer_flatten(array $parsed) {
        $text = (string) ($parsed['title'] ?? '') . "\n"
            . (string) ($parsed['description'] ?? '') . "\n"
            . (string) ($parsed['author'] ?? '') . "\n";
        foreach ((array) ($parsed['chapters'] ?? []) as $ch) {
            $text .= (string) ($ch['title'] ?? '') . "\n" . (string) ($ch['content'] ?? '') . "\n";
        }
        return $text;
    }
}

/* ─── Assertion engine ───────────────────────────────────────────── */

if (!function_exists('hw_import_url_fuzzer_assert')) {
    /**
     * @return list<array{field:string,pass:bool,message:string}>
     */
    function hw_import_url_fuzzer_assert(array $parsed, array $baseline, $mutation, $kind) {
        $checks = [];

        // Universal: parse completed (well-formed result array).
        $shape_ok = is_array($parsed)
            && array_key_exists('chapters', $parsed)
            && array_key_exists('title', $parsed)
            && array_key_exists('platform', $parsed);
        $checks[] = ['field' => 'shape', 'pass' => $shape_ok, 'message' => 'parse did not return a well-formed result'];

        // Universal: platform stays detected / stable.
        $got_platform = (string) ($parsed['platform'] ?? '');
        $checks[] = [
            'field' => 'platform',
            'pass' => $got_platform === (string) ($baseline['platform'] ?? ''),
            'message' => "expected platform '{$baseline['platform']}', got '{$got_platform}'",
        ];

        // Universal: no active content leaks into any output field.
        $flat = hw_import_url_fuzzer_flatten($parsed);
        foreach (hw_import_url_fuzzer_active_needles() as $bad) {
            $checks[] = [
                'field' => 'no_active_' . md5($bad),
                'pass' => stripos($flat, $bad) === false,
                'message' => "active content '{$bad}' leaked into parsed output",
            ];
        }

        // Benign mutations must be byte-for-byte equivalent to the untouched
        // fixture on every observable field.
        if ($kind === 'benign') {
            $checks[] = [
                'field' => 'title',
                'pass' => (string) ($parsed['title'] ?? '') === (string) ($baseline['title'] ?? ''),
                'message' => "title changed under {$mutation}: '" . ($baseline['title'] ?? '') . "' -> '" . ($parsed['title'] ?? '') . "'",
            ];
            $checks[] = [
                'field' => 'quality_tier',
                'pass' => (string) ($parsed['quality_tier'] ?? '') === (string) ($baseline['quality_tier'] ?? ''),
                'message' => "quality_tier changed under {$mutation}",
            ];
            $checks[] = [
                'field' => 'chapter_count',
                'pass' => count((array) ($parsed['chapters'] ?? [])) === count((array) ($baseline['chapters'] ?? [])),
                'message' => "chapter count changed under {$mutation}",
            ];
            $base_titles = array_map(function ($c) { return (string) ($c['title'] ?? ''); }, (array) ($baseline['chapters'] ?? []));
            $got_titles = array_map(function ($c) { return (string) ($c['title'] ?? ''); }, (array) ($parsed['chapters'] ?? []));
            $checks[] = [
                'field' => 'chapter_titles',
                'pass' => $got_titles === $base_titles,
                'message' => "chapter titles changed under {$mutation}",
            ];
        }

        return $checks;
    }
}

/* ─── Section runner ─────────────────────────────────────────────── */

if (!function_exists('hw_import_test_run_url_fuzzer')) {
    /**
     * Run the Layer-2 URL adapter fuzzer as a suite section.
     *
     * @return array Section report (same shape as hw_import_test_run_*).
     */
    function hw_import_test_run_url_fuzzer(array $manifest, $theme_dir) {
        $section = ['name' => 'fuzz-url', 'total' => 0, 'passed' => 0, 'failed' => 0, 'warned' => 0, 'cases' => [], 'findings' => []];

        $bases = hw_import_url_fuzzer_base_cases($manifest, $theme_dir);
        if (empty($bases)) {
            $section['warned']++;
            $section['findings'][] = hw_import_test_finding('fuzz-url-setup', 'No certified URL fixtures found', 'fuzz-url', 'medium');
            return $section;
        }

        $mutations = hw_import_url_fuzzer_mutations();
        $seed = 0;

        foreach ($bases as $base) {
            $html = (string) file_get_contents($base['file']);
            $source_url = $base['source_url'];
            $base_id = $base['id'];

            // Baseline = identity parse (untouched fixture).
            $baseline = hw_import_parse_url($source_url, ['html' => $html, 'fill_bodies' => false]);

            foreach ($mutations as $mutation => $kind) {
                $seed++;
                $section['total']++;
                $case_id = 'fuzz-url-' . $base_id . '-' . $mutation;

                $rng = hw_import_url_fuzzer_rng($seed);
                $mut = hw_import_url_fuzzer_mutate($html, $source_url, $mutation, $rng, $base['platform']);
                $parsed = hw_import_parse_url($mut['url'], ['html' => $mut['html'], 'fill_bodies' => false]);

                $checks = hw_import_url_fuzzer_assert($parsed, $baseline, $mutation, $kind);
                $failed_checks = array_filter($checks, function ($c) { return empty($c['pass']); });

                $case_report = [
                    'id'     => $case_id,
                    'status' => empty($failed_checks) ? 'pass' : 'fail',
                    'base'   => $base_id,
                    'mutation' => $mutation,
                    'kind'   => $kind,
                    'seed'   => $seed,
                    'checks' => $checks,
                ];

                if (!empty($failed_checks)) {
                    $section['failed']++;
                    $section['findings'][] = hw_import_test_finding(
                        $case_id,
                        'URL adapter mutation failed (' . $base_id . '/' . $mutation . '): '
                            . implode('; ', array_column($failed_checks, 'message')),
                        'fuzz-url',
                        'high'
                    );
                } else {
                    $section['passed']++;
                }
                $section['cases'][] = $case_report;
            }
        }

        return $section;
    }
}

/* ─── Standalone CLI (dump a mutated fixture for inspection) ─────── */

if (!function_exists('hw_import_url_fuzzer_cli')) {
    function hw_import_url_fuzzer_cli(array $argv) {
        $fixture = '';
        $mutation = 'chrome-inject';
        $out = '';
        for ($i = 1, $n = count($argv); $i < $n; $i++) {
            $a = (string) $argv[$i];
            if (strpos($a, '--fixture=') === 0) {
                $fixture = (string) substr($a, 10);
            } elseif (strpos($a, '--mutation=') === 0) {
                $mutation = (string) substr($a, 11);
            } elseif (strpos($a, '--out=') === 0) {
                $out = (string) substr($a, 6);
            }
        }
        if ($fixture === '') {
            fwrite(STDERR, "Usage: php tools/hw-import-url-fuzzer.php --fixture=<file> [--mutation=chrome-inject] [--out=/tmp]\n");
            exit(2);
        }
        $path = $fixture;
        if (!is_readable($path)) {
            $path = dirname(__DIR__) . '/tests/import/fixtures/' . $fixture;
        }
        if (!is_readable($path)) {
            fwrite(STDERR, "Fixture not found: {$fixture}\n");
            exit(2);
        }
        $html = (string) file_get_contents($path);
        $rng = hw_import_url_fuzzer_rng(1);
        $mut = hw_import_url_fuzzer_mutate($html, 'https://example.com/', $mutation, $rng);
        $dir = $out !== '' ? rtrim($out, '/\\') : sys_get_temp_dir();
        $file = $dir . DIRECTORY_SEPARATOR . 'fuzz-url-' . $mutation . '-' . basename($path);
        if (@file_put_contents($file, $mut['html']) === false) {
            fwrite(STDERR, "Could not write {$file}\n");
            exit(1);
        }
        echo 'wrote ' . $file . "\n";
    }
}
