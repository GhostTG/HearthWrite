<?php
/**
 * Scribble Hub URL import adapter (certified).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_sh_parse_series')) {
    function hw_import_url_sh_parse_series($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('scribblehub');
        $result['platform'] = 'scribblehub';
        $result['quality_tier'] = 'certified';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse Scribble Hub HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);

        $title = hw_import_url_xpath_text($xp, '//*[@class="fic_title" or @id="fic_title"]');
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//h1');
        }
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//meta[@property="og:title"]/@content');
        }
        $result['title'] = $title;

        $author = hw_import_url_xpath_text($xp, '//span[@class="auth_name_fic"]//a | //*[@class="auth_name_fic"]');
        $result['author'] = $author;

        $desc_node = $xp->query('//*[@class="wi_fic_desc" or contains(@class,"fic_description") or @id="editdescription"]')->item(0);
        if ($desc_node) {
            $result['description'] = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(hw_import_url_inner_html($desc_node))));
        }
        if ($result['description'] === '') {
            $result['description'] = hw_import_url_xpath_text($xp, '//meta[@property="og:description"]/@content');
        }

        $cover = hw_import_url_xpath_text($xp, '//meta[@property="og:image"]/@content');
        $result['cover_url'] = esc_url_raw((string) $cover);

        $tags = [];
        foreach ($xp->query('//a[contains(@id,"etag") or contains(@class,"genre_") or contains(@href,"/genre/")]') as $a) {
            $t = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
            if ($t !== '' && mb_strlen($t) < 40) {
                $tags[] = $t;
            }
        }
        $result['tags'] = array_values(array_unique($tags));
        $result['genres'] = $result['tags'];

        $seen = [];
        $order = 0;
        $max = hw_import_url_max_chapters();
        $links = $xp->query('//div[contains(@class,"toc_") or contains(@id,"toc")]//a[contains(@href,"/read/")] | //a[contains(@href,"/read/") and contains(@href,"/chapter/")]' . hw_import_url_chrome_ancestors());
        if ($links) {
            foreach ($links as $a) {
                if (!($a instanceof DOMElement)) {
                    continue;
                }
                $href = hw_import_url_absolute($source_url, $a->getAttribute('href'));
                if ($href === '' || isset($seen[$href])) {
                    continue;
                }
                if (!preg_match('#/read/\d+#', $href) && !preg_match('#/chapter/#', $href)) {
                    continue;
                }
                $seen[$href] = true;
                $ch_title = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
                if ($ch_title === '') {
                    $ch_title = sprintf(__('Chapter %d', 'default'), $order + 1);
                }
                $order++;
                $sid = '';
                if (preg_match('#/read/(\d+)#', $href, $m)) {
                    $sid = $m[1];
                }
                $result['chapters'][] = hw_import_make_chapter($ch_title, '', $order, false, '', [
                    'source_url' => $href,
                    'source_id' => $sid,
                    'body_fetched' => false,
                ]);
                if ($order >= $max) {
                    $result['warnings'][] = sprintf(
                        __('Chapter list capped at %d chapters.', 'default'),
                        $max
                    );
                    break;
                }
            }
        }

        $result['bodies_pending'] = count($result['chapters']);
        return $result;
    }
}

if (!function_exists('hw_import_url_sh_parse_chapter')) {
    function hw_import_url_sh_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//*[@class="chapter-title" or @id="chapter-title"] | //h1');
        $node = $xp->query('//*[@id="chp_raw" or @id="chp_contents" or contains(@class,"chp_raw")]')->item(0);
        if (!$node) {
            $node = $xp->query('//*[@class="chapter-content" or contains(@class,"chapter_content")]')->item(0);
        }
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('scribblehub', [
    'hosts' => ['scribblehub.com'],
    'quality_tier' => 'certified',
    'verification' => true,
    'label' => 'Scribble Hub',
    'parse_fiction' => 'hw_import_url_sh_parse_series',
    'parse_chapter' => 'hw_import_url_sh_parse_chapter',
]);
