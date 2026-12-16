<?php
/**
 * Royal Road URL import adapter (certified).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_rr_parse_fiction')) {
    /** @return array<string,mixed> */
    function hw_import_url_rr_parse_fiction($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('royalroad');
        $result['platform'] = 'royalroad';
        $result['quality_tier'] = 'certified';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse Royal Road HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);

        $title = hw_import_url_xpath_text($xp, '//h1[contains(@class,"font-white")]');
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//h1');
        }
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//meta[@property="og:title"]/@content');
        }
        $result['title'] = $title;

        $author = hw_import_url_xpath_text($xp, '//h4[contains(@class,"font-white")]//a');
        if ($author === '') {
            $author = hw_import_url_xpath_text($xp, '//*[contains(@class,"portlet-title")]//span[contains(@class,"uppercase")]/following-sibling::a[1]');
        }
        $result['author'] = $author;

        $desc_node = $xp->query('//div[contains(@class,"description")]')->item(0);
        if ($desc_node) {
            $result['description'] = wp_strip_all_tags(hw_import_url_inner_html($desc_node));
            $result['description'] = trim(preg_replace('/\s+/u', ' ', $result['description']));
        }
        if ($result['description'] === '') {
            $result['description'] = hw_import_url_xpath_text($xp, '//meta[@property="og:description"]/@content');
        }

        $cover = hw_import_url_xpath_text($xp, '//meta[@property="og:image"]/@content');
        if ($cover === '') {
            $img = $xp->query('//img[contains(@class,"thumbnail") or contains(@class,"cover")]')->item(0);
            if ($img instanceof DOMElement) {
                $cover = $img->getAttribute('src');
            }
        }
        $result['cover_url'] = esc_url_raw((string) $cover);

        $tags = [];
        foreach ($xp->query('//span[contains(@class,"tags")]//a | //a[contains(@class,"fiction-tag") or contains(@class,"label")]') as $a) {
            $t = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
            if ($t !== '' && mb_strlen($t) < 40) {
                $tags[] = $t;
            }
        }
        $result['tags'] = array_values(array_unique($tags));

        $status_text = strtolower(hw_import_url_xpath_text($xp, '//*[contains(@class,"label-")][contains(.,"COMPLETED") or contains(.,"ONGOING") or contains(.,"HIATUS")]'));
        if (str_contains($status_text, 'completed')) {
            $result['status'] = 'complete';
        } elseif (str_contains($status_text, 'hiatus')) {
            $result['status'] = 'hiatus';
        } elseif ($status_text !== '') {
            $result['status'] = 'ongoing';
        }

        $seen = [];
        $order = 0;
        $max = hw_import_url_max_chapters();

        // Modern Royal Road paginates the HTML TOC table (40/page) but embeds the
        // full ordered chapter index in `window.chapters = [...]`. Parse it first
        // for complete multi-page accuracy.
        if (preg_match('/window\.chapters\s*=\s*(\[\s*\{.*?\}\s*\])\s*;/s', $html, $jm)) {
            $decoded = json_decode($jm[1], true);
            if (is_array($decoded) && !empty($decoded)) {
                foreach ($decoded as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $href = hw_import_url_absolute($source_url, (string) ($item['url'] ?? ''));
                    $ch_title = trim(preg_replace('/\s+/u', ' ', (string) ($item['title'] ?? '')));
                    if ($href === '' || $ch_title === '' || isset($seen[$href])) {
                        continue;
                    }
                    if (!preg_match('#/fiction/\d+(?:/[^/]+)?/chapter/\d+#i', $href)) {
                        continue;
                    }
                    $seen[$href] = true;
                    $order++;
                    $sid = isset($item['id']) ? (string) absint($item['id']) : '';
                    if ($sid === '' && preg_match('#/chapter/(\d+)#i', $href, $cm)) {
                        $sid = $cm[1];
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
        }

        if ($order === 0) {
        $toc_queries = [
            '//*[@id="chapters"]//a[contains(@href,"/chapter/")]',
            '//table[contains(@class,"chapter-table")]//a[contains(@href,"/chapter/")]',
            '//*[contains(@class,"chapters")]//a[contains(@href,"/chapter/")]',
        ];
        $link_nodes = [];
        foreach ($toc_queries as $q) {
            $found = $xp->query($q);
            if ($found && $found->length) {
                foreach ($found as $node) {
                    $link_nodes[] = $node;
                }
                break;
            }
        }
        if (!$link_nodes) {
            $found = $xp->query('//a[contains(@href,"/fiction/") and contains(@href,"/chapter/")]' . hw_import_url_chrome_ancestors());
            if ($found) {
                foreach ($found as $node) {
                    $link_nodes[] = $node;
                }
            }
        }

        foreach ($link_nodes as $a) {
            if (!($a instanceof DOMElement)) {
                continue;
            }
            $href = hw_import_url_absolute($source_url, $a->getAttribute('href'));
            if ($href === '' || isset($seen[$href])) {
                continue;
            }
            if (!preg_match('#/fiction/\d+(?:/[^/]+)?/chapter/\d+#i', $href)) {
                continue;
            }

            $ch_title = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
            foreach ($a->getElementsByTagName('span') as $span) {
                if (!($span instanceof DOMElement)) {
                    continue;
                }
                $cls = $span->getAttribute('class');
                if ($cls !== '' && (str_contains($cls, 'chapter-title') || preg_match('/\btitle\b/i', $cls))) {
                    $candidate = trim(preg_replace('/\s+/u', ' ', $span->textContent ?? ''));
                    if ($candidate !== '') {
                        $ch_title = $candidate;
                        break;
                    }
                }
            }

            if ($ch_title === ''
                || preg_match('/^(start|continue|keep)\s+reading$/i', $ch_title)
                || preg_match('/^(next|previous|last|first)\s+chapter$/i', $ch_title)
                || preg_match('/^\d+\s+(year|month|week|day|hour|minute)s?\s+ago$/i', $ch_title)
            ) {
                continue;
            }

            $seen[$href] = true;
            $order++;
            $sid = '';
            if (preg_match('#/chapter/(\d+)#i', $href, $m)) {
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

if (!function_exists('hw_import_url_rr_parse_chapter')) {
    function hw_import_url_rr_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//h1');
        $node = $xp->query('//*[@class="chapter-content" or contains(@class,"chapter-content")]')->item(0);
        if (!$node) {
            $node = $xp->query('//*[@id="chapter-content" or @id="chapterContent"]')->item(0);
        }
        $content = $node ? hw_import_url_inner_html($node) : '';
        if (function_exists('hw_import_url_clean_chapter_html')) {
            $content = hw_import_url_clean_chapter_html($content, $html);
        }
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('royalroad', [
    'hosts' => ['royalroad.com'],
    'quality_tier' => 'certified',
    'verification' => true,
    'label' => 'Royal Road',
    'parse_fiction' => 'hw_import_url_rr_parse_fiction',
    'parse_chapter' => 'hw_import_url_rr_parse_chapter',
]);
