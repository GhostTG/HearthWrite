<?php
/**
 * Tapas novel URL import adapter (comics out of scope).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_tapas_parse_fiction')) {
    function hw_import_url_tapas_parse_fiction($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('tapas');
        $result['platform'] = 'tapas';
        $result['quality_tier'] = 'certified';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        // Comics / episode image series are not supported.
        $path = (string) wp_parse_url($source_url, PHP_URL_PATH);
        if (preg_match('#/(comic|episode)/#i', $path) || preg_match('/\bcomic\b/i', $html) && !preg_match('/\bnovel\b/i', $path . ' ' . $html)) {
            if (preg_match('#/comics?/#i', $path)) {
                $result['quality_tier'] = 'assisted';
                $result['warnings'][] = __('Tapas comics are not supported for import. Use a Tapas novel series URL, or export/paste text.', 'default');
                $result['ok'] = false;
                return $result;
            }
        }

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse Tapas HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//h1 | //meta[@property="og:title"]/@content');
        $result['title'] = $title;
        $result['author'] = hw_import_url_xpath_text($xp, '//a[contains(@href,"/creators/") or contains(@class,"creator") or contains(@class,"author")]');
        $result['description'] = hw_import_url_xpath_text($xp, '//*[contains(@class,"description") or contains(@class,"synopsis")] | //meta[@property="og:description"]/@content');
        $result['cover_url'] = esc_url_raw(hw_import_url_xpath_text($xp, '//meta[@property="og:image"]/@content'));

        $seen = [];
        $order = 0;
        $max = hw_import_url_max_chapters();
        $links = $xp->query('//*[contains(@class,"episode-list") or contains(@class,"chapter-list") or @id="episode-list"]//a[@href] | //a[contains(@href,"/episode/") or contains(@href,"/chapter/")]' . hw_import_url_chrome_ancestors());
        if ($links) {
            foreach ($links as $a) {
                if (!($a instanceof DOMElement)) {
                    continue;
                }
                $href = hw_import_url_absolute($source_url, $a->getAttribute('href'));
                if ($href === '' || isset($seen[$href])) {
                    continue;
                }
                if (!preg_match('#/(episode|chapter)/#i', $href)) {
                    continue;
                }
                $ch_title = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
                if ($ch_title === '' || preg_match('/^(subscribe|unlock)/i', $ch_title)) {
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

if (!function_exists('hw_import_url_tapas_parse_chapter')) {
    function hw_import_url_tapas_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//h1 | //*[contains(@class,"episode-title")]');
        $node = $xp->query('//*[contains(@class,"viewer") or contains(@class,"episode__body") or contains(@class,"chapter-content") or @id="content"] | //article')->item(0);
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('tapas', [
    'hosts' => ['tapas.io'],
    'quality_tier' => 'certified',
    'verification' => true,
    'label' => 'Tapas',
    'parse_fiction' => 'hw_import_url_tapas_parse_fiction',
    'parse_chapter' => 'hw_import_url_tapas_parse_chapter',
]);
