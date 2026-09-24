<?php
/**
 * Generic best-effort HTML/TOC adapter.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_generic_parse')) {
    function hw_import_url_generic_parse($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('url_generic');
        $result['platform'] = 'generic';
        $result['quality_tier'] = 'best_effort';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//meta[@property="og:title"]/@content');
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//title');
        }
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//h1');
        }
        $result['title'] = $title;
        $result['description'] = hw_import_url_xpath_text($xp, '//meta[@property="og:description" or @name="description"]/@content');
        $result['cover_url'] = esc_url_raw(hw_import_url_xpath_text($xp, '//meta[@property="og:image"]/@content'));

        $base_host = strtolower((string) wp_parse_url($source_url, PHP_URL_HOST));
        $base_host = preg_replace('/^www\./', '', $base_host);
        $candidates = [];
        $seen = [];
        foreach ($xp->query('//a[@href]') as $a) {
            if (!($a instanceof DOMElement)) {
                continue;
            }
            $href = hw_import_url_absolute($source_url, $a->getAttribute('href'));
            if ($href === '' || isset($seen[$href])) {
                continue;
            }
            $h = strtolower((string) wp_parse_url($href, PHP_URL_HOST));
            $h = preg_replace('/^www\./', '', $h);
            if ($h !== $base_host) {
                continue;
            }
            $path = (string) wp_parse_url($href, PHP_URL_PATH);
            $label = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
            $looks_chapter = (bool) preg_match('/chapter|ch\.?\s*\d+|episode|part\s+\d+/i', $label . ' ' . $path);
            if (!$looks_chapter) {
                continue;
            }
            $seen[$href] = true;
            $candidates[] = ['url' => $href, 'title' => $label !== '' ? $label : basename($path)];
            if (count($candidates) >= hw_import_url_max_chapters()) {
                break;
            }
        }

        if (count($candidates) >= 2) {
            $order = 0;
            foreach ($candidates as $cand) {
                $order++;
                $result['chapters'][] = hw_import_make_chapter($cand['title'], '', $order, true, __('Best-effort import', 'default'), [
                    'source_url' => $cand['url'],
                    'source_id' => '',
                    'body_fetched' => false,
                ]);
            }
            $result['bodies_pending'] = count($result['chapters']);
            return $result;
        }

        hw_import_url_strip_chrome($dom);
        $article = $xp->query('//article | //*[@role="main"] | //main | //*[@id="content" or contains(@class,"content") or contains(@class,"chapter")]')->item(0);
        $text_html = $article ? hw_import_url_inner_html($article) : $dom->saveHTML();
        $text = wp_strip_all_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</h1>', '</h2>', '</h3>'], "\n", $text_html));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", trim($text));

        if (function_exists('hw_import_parse_text') && mb_strlen($text) >= 30) {
            $parsed = hw_import_parse_text($text);
            if (!empty($parsed['ok']) && !empty($parsed['chapters'])) {
                $result['chapters'] = [];
                foreach ($parsed['chapters'] as $i => $ch) {
                    $result['chapters'][] = hw_import_make_chapter(
                        (string) ($ch['title'] ?? ''),
                        (string) ($ch['content'] ?? ''),
                        $i + 1,
                        true,
                        __('Best-effort import', 'default'),
                        ['source_url' => $source_url, 'body_fetched' => true]
                    );
                }
                if ($result['title'] === '' && !empty($parsed['title'])) {
                    $result['title'] = (string) $parsed['title'];
                }
                $result['bodies_pending'] = 0;
                return $result;
            }
        }

        if (mb_strlen($text) >= 30) {
            $result['chapters'][] = hw_import_make_chapter(
                $result['title'] !== '' ? $result['title'] : __('Imported page', 'default'),
                '<p>' . esc_html($text) . '</p>',
                1,
                true,
                __('Best-effort import', 'default'),
                ['source_url' => $source_url, 'body_fetched' => true]
            );
            $result['bodies_pending'] = 0;
        }

        return $result;
    }
}

if (!function_exists('hw_import_url_generic_parse_chapter')) {
    function hw_import_url_generic_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        hw_import_url_strip_chrome($dom, ['script', 'style', 'nav', 'footer', 'header']);
        $title = hw_import_url_xpath_text($xp, '//h1');
        $node = $xp->query('//article | //*[@role="main"] | //main | //*[contains(@class,"chapter") or contains(@class,"content") or @id="content"]')->item(0);
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('generic', [
    'hosts' => [],
    'quality_tier' => 'best_effort',
    'verification' => false,
    'label' => 'Generic HTML',
    'parse_fiction' => 'hw_import_url_generic_parse',
    'parse_chapter' => 'hw_import_url_generic_parse_chapter',
]);
