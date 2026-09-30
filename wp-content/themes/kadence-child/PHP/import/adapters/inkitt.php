<?php
/**
 * Inkitt URL import adapter (certified).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_inkitt_parse_fiction')) {
    function hw_import_url_inkitt_parse_fiction($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('inkitt');
        $result['platform'] = 'inkitt';
        $result['quality_tier'] = 'certified';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse Inkitt HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//h1 | //meta[@property="og:title"]/@content');
        $result['title'] = $title;
        $result['author'] = hw_import_url_xpath_text($xp, '//a[contains(@href,"/authors/") or contains(@class,"author")]');
        $result['description'] = hw_import_url_xpath_text($xp, '//*[contains(@class,"story-summary") or contains(@class,"description")] | //meta[@property="og:description"]/@content');
        $result['cover_url'] = esc_url_raw(hw_import_url_xpath_text($xp, '//meta[@property="og:image"]/@content'));

        $seen = [];
        $order = 0;
        $max = hw_import_url_max_chapters();
        $links = $xp->query('//*[contains(@class,"chapters") or contains(@class,"chapter-list") or @id="chapters"]//a[contains(@href,"/chapters/") or contains(@href,"/stories/")] | //a[contains(@href,"/chapters/")]' . hw_import_url_chrome_ancestors());
        if ($links) {
            foreach ($links as $a) {
                if (!($a instanceof DOMElement)) {
                    continue;
                }
                $href = hw_import_url_absolute($source_url, $a->getAttribute('href'));
                if ($href === '' || isset($seen[$href])) {
                    continue;
                }
                if (!preg_match('#/chapters?/#i', $href) && !preg_match('#chapter#i', $href)) {
                    continue;
                }
                $ch_title = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
                if ($ch_title === '') {
                    continue;
                }
                $seen[$href] = true;
                $order++;
                $result['chapters'][] = hw_import_make_chapter($ch_title, '', $order, false, '', [
                    'source_url' => $href,
                    'source_id' => '',
                    'body_fetched' => false,
                ]);
                if ($order >= $max) {
                    break;
                }
            }
        }
        $result['bodies_pending'] = count($result['chapters']);
        return $result;
    }
}

if (!function_exists('hw_import_url_inkitt_parse_chapter')) {
    function hw_import_url_inkitt_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//h1');
        $node = $xp->query('//*[contains(@class,"chapter-content") or contains(@class,"story-content") or @id="chapter-content"] | //article')->item(0);
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('inkitt', [
    'hosts' => ['inkitt.com'],
    'quality_tier' => 'certified',
    'verification' => true,
    'label' => 'Inkitt',
    'parse_fiction' => 'hw_import_url_inkitt_parse_fiction',
    'parse_chapter' => 'hw_import_url_inkitt_parse_chapter',
]);
