<?php
/**
 * Archive of Our Own (AO3) URL import adapter (certified).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_ao3_parse_fiction')) {
    function hw_import_url_ao3_parse_fiction($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('archiveofourown');
        $result['platform'] = 'archiveofourown';
        $result['quality_tier'] = 'certified';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse AO3 HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);

        $title = hw_import_url_xpath_text($xp, '//h2[contains(@class,"title") or @class="title heading"]');
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//h1');
        }
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//meta[@property="og:title"]/@content');
        }
        $result['title'] = $title;

        $author = hw_import_url_xpath_text($xp, '//a[contains(@rel,"author")] | //h3[contains(@class,"byline")]//a');
        $result['author'] = $author;

        $desc = hw_import_url_xpath_text($xp, '//*[@class="summary module"]//blockquote | //blockquote[contains(@class,"userstuff")]');
        if ($desc === '') {
            $desc = hw_import_url_xpath_text($xp, '//meta[@property="og:description"]/@content');
        }
        $result['description'] = $desc;
        $result['cover_url'] = esc_url_raw(hw_import_url_xpath_text($xp, '//meta[@property="og:image"]/@content'));

        $tags = [];
        foreach ($xp->query('//dd[@class="freeform tags"]//a | //dd[@class="tags"]//a | //a[contains(@class,"tag")]') as $a) {
            $t = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
            if ($t !== '' && mb_strlen($t) < 60) {
                $tags[] = $t;
            }
        }
        $result['tags'] = array_values(array_unique($tags));

        $seen = [];
        $order = 0;
        $max = hw_import_url_max_chapters();
        $links = $xp->query('//*[@id="chapter_index"]//a[contains(@href,"/chapters/")] | //ol[contains(@class,"chapter")]//a[contains(@href,"/chapters/")] | //a[contains(@href,"/works/") and contains(@href,"/chapters/")]' . hw_import_url_chrome_ancestors());
        if ($links) {
            foreach ($links as $a) {
                if (!($a instanceof DOMElement)) {
                    continue;
                }
                $href = hw_import_url_absolute($source_url, $a->getAttribute('href'));
                if ($href === '' || isset($seen[$href])) {
                    continue;
                }
                if (!preg_match('#/works/\d+/chapters/\d+#i', $href)) {
                    continue;
                }
                $ch_title = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
                if ($ch_title === '' || preg_match('/^(next|previous)\s+chapter$/i', $ch_title)) {
                    continue;
                }
                $seen[$href] = true;
                $order++;
                $sid = '';
                if (preg_match('#/chapters/(\d+)#i', $href, $m)) {
                    $sid = $m[1];
                }
                $result['chapters'][] = hw_import_make_chapter($ch_title, '', $order, false, '', [
                    'source_url' => $href,
                    'source_id' => $sid,
                    'body_fetched' => false,
                ]);
                if ($order >= $max) {
                    $result['warnings'][] = sprintf(__('Chapter list capped at %d chapters.', 'default'), $max);
                    break;
                }
            }
        }

        // Single-chapter work: body already on page.
        if (!$result['chapters']) {
            $node = $xp->query('//*[@id="chapters"]//*[contains(@class,"userstuff")] | //*[@id="workskin"]//*[contains(@class,"userstuff")] | //div[contains(@class,"userstuff")]')->item(0);
            if ($node) {
                $content = hw_import_url_inner_html($node);
                $result['chapters'][] = hw_import_make_chapter(
                    $result['title'] !== '' ? $result['title'] : __('Chapter 1', 'default'),
                    $content,
                    1,
                    false,
                    '',
                    ['source_url' => $source_url, 'body_fetched' => true]
                );
                $result['bodies_pending'] = 0;
                return $result;
            }
        }

        $result['bodies_pending'] = count($result['chapters']);
        return $result;
    }
}

if (!function_exists('hw_import_url_ao3_parse_chapter')) {
    function hw_import_url_ao3_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//*[@class="title heading"] | //h2[contains(@class,"title")] | //h1');
        $node = $xp->query('//*[@id="chapters"]//*[contains(@class,"userstuff")] | //div[contains(@class,"userstuff") and contains(@class,"module")] | //div[contains(@class,"userstuff")]')->item(0);
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('archiveofourown', [
    'hosts' => ['archiveofourown.org', 'ao3.org'],
    'quality_tier' => 'certified',
    'verification' => true,
    'label' => 'Archive of Our Own',
    'parse_fiction' => 'hw_import_url_ao3_parse_fiction',
    'parse_chapter' => 'hw_import_url_ao3_parse_chapter',
]);
