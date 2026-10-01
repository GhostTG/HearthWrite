<?php
/**
 * WebNovel URL import adapter.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_webnovel_parse_fiction')) {
    function hw_import_url_webnovel_parse_fiction($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('webnovel');
        $result['platform'] = 'webnovel';
        $result['quality_tier'] = 'certified';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        if (stripos($html, 'captcha') !== false && stripos($html, 'chapter') === false
            || stripos($html, 'Access Denied') !== false
            || preg_match('/\b(anti-bot|robot check)\b/i', $html)
        ) {
            $result['quality_tier'] = 'supported';
            $result['warnings'][] = __('WebNovel blocked or challenged this request. Use export/paste if URL import fails.', 'default');
            $result['ok'] = false;
            return $result;
        }

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse WebNovel HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//h1 | //meta[@property="og:title"]/@content');
        $result['title'] = $title;
        $result['author'] = hw_import_url_xpath_text($xp, '//a[contains(@href,"/profile") or contains(@class,"author")]');
        $result['description'] = hw_import_url_xpath_text($xp, '//*[contains(@class,"j_synopsis") or contains(@class,"synopsis") or contains(@class,"g_intro")] | //meta[@property="og:description"]/@content');
        $result['cover_url'] = esc_url_raw(hw_import_url_xpath_text($xp, '//meta[@property="og:image"]/@content'));

        $seen = [];
        $order = 0;
        $max = hw_import_url_max_chapters();
        $links = $xp->query('//*[contains(@class,"chapter-item") or contains(@class,"catalog") or @id="chapterList"]//a[@href] | //a[contains(@href,"/catalog/") or contains(@href,"/r/")]' . hw_import_url_chrome_ancestors());
        if ($links) {
            foreach ($links as $a) {
                if (!($a instanceof DOMElement)) {
                    continue;
                }
                $href = hw_import_url_absolute($source_url, $a->getAttribute('href'));
                if ($href === '' || isset($seen[$href])) {
                    continue;
                }
                if (!preg_match('#/(r|catalog|chapter)/#i', $href) && !preg_match('#chapter#i', $a->getAttribute('href'))) {
                    continue;
                }
                $ch_title = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
                if ($ch_title === '' || preg_match('/^(unlock|subscribe|locked)/i', $ch_title)) {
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

        if (!$result['chapters']) {
            $result['quality_tier'] = 'supported';
            $result['warnings'][] = __('No WebNovel chapter list found. Locked or JS-only catalogs need export/paste.', 'default');
        }

        $result['bodies_pending'] = count($result['chapters']);
        return $result;
    }
}

if (!function_exists('hw_import_url_webnovel_parse_chapter')) {
    function hw_import_url_webnovel_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//h1 | //*[contains(@class,"cha-tit")]');
        $node = $xp->query('//*[contains(@class,"cha-content") or contains(@class,"chapter-content") or @id="chapter-content"]')->item(0);
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('webnovel', [
    'hosts' => ['webnovel.com'],
    'quality_tier' => 'certified',
    'verification' => true,
    'label' => 'WebNovel',
    'parse_fiction' => 'hw_import_url_webnovel_parse_fiction',
    'parse_chapter' => 'hw_import_url_webnovel_parse_chapter',
]);
