<?php
// CLI-only maintenance script: refuse any web request before output or WP bootstrap.
// Run with `php <file>` or `wp eval-file <file>`. See tools/README.md.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
    http_response_code(404);
    exit;
}
/**
 * HearthWrite Import — generate a "markup ghost" offline fixture.
 *
 * Turns a saved real page snapshot into a copyright-safe fixture by replacing
 * long prose text nodes with synthetic marker text, while preserving the exact
 * DOM structure, element attributes, and short metadata (title, author, chapter
 * headings) that the URL adapters parse against.
 *
 * This lets the offline URL-adapter suite exercise real site markup without
 * committing protected fiction, and lets you seed golden fixtures from any
 * public page.
 *
 * Usage (standalone — no WordPress needed):
 *   php tools/hw-generate-import-ghost-fixture.php \
 *       --input=/path/saved.html --platform=royalroad \
 *       --id=url-royalroad-fiction-live --kind=toc
 *
 * Options:
 *   --input       path to the saved real HTML (required)
 *   --platform    adapter id: royalroad, scribblehub, archiveofourown, wattpad,
 *                 inkitt, tapas, fanfiction, webnovel, spacebattles, generic, ...
 *   --id          fixture id; output file becomes tests/import/fixtures/<id>.html
 *   --kind        "toc" (fiction/index page) or "chapter" (single chapter) [toc]
 *   --out         output dir [tests/import/fixtures]
 *   --min-words   prose threshold in words; text nodes >= this get ghosted [10]
 *   --source-url  original page URL recorded in the printed manifest snippet ['']
 *
 * Prints a manifest snippet to paste into tests/import/manifest.json.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

function hw_ghost_parse_args(array $argv) {
    $args = [
        'input'      => '',
        'platform'   => 'generic',
        'id'         => '',
        'kind'       => 'toc',
        'out'        => '',
        'min-words'  => 10,
        'source-url' => '',
    ];
    for ($i = 1, $n = count($argv); $i < $n; $i++) {
        $a = (string) $argv[$i];
        if (strpos($a, '--') !== 0) {
            continue;
        }
        $eq = strpos($a, '=');
        if ($eq !== false) {
            $k = substr($a, 2, $eq - 2);
            $v = substr($a, $eq + 1);
        } else {
            $k = substr($a, 2);
            $v = (string) ($argv[$i + 1] ?? '');
            $i++;
        }
        if (array_key_exists($k, $args)) {
            $args[$k] = $v;
        }
    }
    return $args;
}

function hw_ghost_word_bank() {
    return [
        'ember', 'lantern', 'harbor', 'quill', 'ink', 'ledge', 'cobble', 'salt',
        'tide', 'parchment', 'wick', 'ledger', 'mist', 'ash', 'pine', 'road',
        'rain', 'desk', 'boot', 'clerk', 'courier', 'mason', 'hearth', 'dawn',
        'dusk', 'spark', 'flood', 'bargain', 'silence', 'storm', 'valley', 'light',
        'margin', 'fold', 'seam', 'dust', 'shelf', 'wax', 'oak', 'gate',
    ];
}

function hw_ghost_prose($word_count, $idx) {
    $bank = hw_ghost_word_bank();
    $n = count($bank);
    $word_count = max(1, (int) $word_count);
    $out = [];
    for ($i = 0; $i < $word_count; $i++) {
        $out[] = $bank[$i % $n];
    }
    $pos = min($word_count - 1, max(0, (int) ($word_count / 3)));
    $out[$pos] = 'HWGHOST' . $idx;
    return implode(' ', $out);
}

$ghost_args = hw_ghost_parse_args($argv);
$ghost_input = (string) $ghost_args['input'];
$ghost_platform = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $ghost_args['platform'])) ?: 'generic';
$ghost_id = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $ghost_args['id']));
$ghost_kind = ((string) $ghost_args['kind'] === 'chapter') ? 'chapter' : 'toc';
$ghost_out = (string) $ghost_args['out'];
$ghost_min = max(1, (int) $ghost_args['min-words']);
$ghost_source_url = (string) $ghost_args['source-url'];

if ($ghost_out === '') {
    $ghost_out = dirname(__DIR__) . '/tests/import/fixtures';
}
if ($ghost_input === '' || !is_readable($ghost_input)) {
    fwrite(STDERR, 'Missing/unreadable --input: ' . ($ghost_input === '' ? '(none)' : $ghost_input) . "\n");
    fwrite(STDERR, "Usage: php tools/hw-generate-import-ghost-fixture.php --input=<file> --platform=<id> --id=<fixture-id>\n");
    exit(2);
}
if ($ghost_id === '') {
    fwrite(STDERR, "Missing --id (output fixture id)\n");
    exit(2);
}

$ghost_html = (string) file_get_contents($ghost_input);

libxml_use_internal_errors(true);
$ghost_dom = new DOMDocument();
$ghost_dom->loadHTML('<?xml encoding="UTF-8">' . $ghost_html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

// Remove chrome + active content that adapters strip anyway, plus anything that
// must never end up in a fixture (scripts, iframes, svg, styles, nav, forms).
foreach (['script', 'style', 'nav', 'footer', 'header', 'aside', 'noscript', 'iframe', 'svg', 'form'] as $ghost_tag) {
    $ghost_nodes = $ghost_dom->getElementsByTagName($ghost_tag);
    for ($j = $ghost_nodes->length - 1; $j >= 0; $j--) {
        $ghost_n = $ghost_nodes->item($j);
        if ($ghost_n && $ghost_n->parentNode) {
            $ghost_n->parentNode->removeChild($ghost_n);
        }
    }
}

$ghost_xp = new DOMXPath($ghost_dom);
$ghost_text_nodes = $ghost_xp->query('//text()');
$ghost_idx = 0;
$ghost_replaced = 0;
foreach ($ghost_text_nodes as $ghost_node) {
    $ghost_text = trim($ghost_node->nodeValue);
    if ($ghost_text === '') {
        continue;
    }
    if (str_word_count($ghost_text) >= $ghost_min) {
        $ghost_node->nodeValue = hw_ghost_prose(str_word_count($ghost_text), $ghost_idx);
        $ghost_idx++;
        $ghost_replaced++;
    }
}

$ghost_file = rtrim($ghost_out, '/\\') . '/' . $ghost_id . '.html';
if (@file_put_contents($ghost_file, $ghost_dom->saveHTML()) === false) {
    fwrite(STDERR, "Could not write {$ghost_file}\n");
    exit(1);
}

$ghost_snippet = [
    'id'       => $ghost_id,
    'platform' => $ghost_platform,
    'kind'     => $ghost_kind,
    'file'     => $ghost_id . '.html',
    'tags'     => ['url', $ghost_platform, 'ghost'],
    'expect'   => [],
];
if ($ghost_kind === 'chapter') {
    $ghost_snippet['expect'] = [
        'content_must_contain'    => ['HWGHOST'],
        'content_must_not_contain' => ['<script', '<iframe', '<svg'],
    ];
} else {
    $ghost_snippet['expect'] = [
        'ok'                => true,
        'platform'          => $ghost_platform,
        'chapter_count_min' => 1,
    ];
}
if ($ghost_source_url !== '') {
    $ghost_snippet['source_url'] = $ghost_source_url;
}

echo 'wrote ' . $ghost_file . ' (' . $ghost_replaced . " prose nodes ghosted)\n\n";
echo "Add to tests/import/manifest.json -> url_adapters:\n";
echo json_encode($ghost_snippet, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
