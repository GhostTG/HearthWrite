<?php
/**
 * Wattpad URL import adapter.
 *
 * Dedicated parts TOC + chapter body. Truncated “Read more” teasers are flagged
 * via shared truncation detection; full parts use .panel-reading / story JSON.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_wattpad_parts_from_json')) {
    /**
     * @return list<array{url:string,title:string,id:string}>
     */
    function hw_import_url_wattpad_parts_from_json($html, $source_url) {
        $parts = [];
        if (!preg_match('/window\.prefetched\s*=\s*(\{.+?\});\s*</s', $html, $m)
            && !preg_match('/"parts"\s*:\s*(\[[^\]]+\])/s', $html, $m2)
        ) {
            // Try __NEXT_DATA__ style.
            if (preg_match('/<script[^>]+id="__NEXT_DATA__"[^>]*>(\{.+?\})<\/script>/s', $html, $nx)) {
                $json = json_decode($nx[1], true);
                if (is_array($json)) {
                    $encoded = wp_json_encode($json);
                    if (is_string($encoded) && preg_match_all('/"id"\s*:\s*(\d+).{0,120}"title"\s*:\s*"([^"\\\\]*(?:\\\\.[^"\\\\]*)*)"/s', $encoded, $mm, PREG_SET_ORDER)) {
                        foreach ($mm as $row) {
                            $id = $row[1];
                            $title = stripcslashes($row[2]);
                            $parts[] = [
                                'id' => $id,
                                'title' => $title,
                                'url' => hw_import_url_absolute($source_url, '/' . $id),
                            ];
                        }
                    }
                }
            }
            if ($parts) {
                return $parts;
            }
        }
        if (!empty($m[1])) {
            $blob = $m[1];
        } elseif (!empty($m2[1])) {
            $blob = '{"parts":' . $m2[1] . '}';
        } else {
            return $parts;
        }
        if (preg_match_all('/"id"\s*:\s*(\d+)[^\}]{0,400}?"title"\s*:\s*"([^"\\\\]*(?:\\\\.[^"\\\\]*)*)"/s', $blob, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $row) {
                $id = $row[1];
                $title = stripcslashes($row[2]);
                $parts[] = [
                    'id' => $id,
                    'title' => $title,
                    'url' => 'https://www.wattpad.com/' . $id,
                ];
            }
        }
        return $parts;
    }
}

if (!function_exists('hw_import_url_wattpad_parse_fiction')) {
    function hw_import_url_wattpad_parse_fiction($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('wattpad');
        $result['platform'] = 'wattpad';
        $result['quality_tier'] = 'certified';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse Wattpad HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);

        $title = hw_import_url_xpath_text($xp, '//*[@class="sr-only"] | //h1 | //meta[@property="og:title"]/@content');
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//title');
        }
        $title = preg_replace('/\s*[-|].*wattpad.*$/i', '', $title);
        $result['title'] = trim($title);

        $author = hw_import_url_xpath_text($xp, '//a[contains(@class,"username") or contains(@href,"/user/")]');
        $result['author'] = $author;
        $result['description'] = hw_import_url_xpath_text($xp, '//*[@class="description"] | //meta[@property="og:description"]/@content');
        $result['cover_url'] = esc_url_raw(hw_import_url_xpath_text($xp, '//meta[@property="og:image"]/@content'));

        $seen = [];
        $order = 0;
        $max = hw_import_url_max_chapters();

        $json_parts = hw_import_url_wattpad_parts_from_json($html, $source_url);
        foreach ($json_parts as $part) {
            $href = esc_url_raw((string) ($part['url'] ?? ''));
            if ($href === '' || isset($seen[$href])) {
                continue;
            }
            $seen[$href] = true;
            $order++;
            $result['chapters'][] = hw_import_make_chapter(
                (string) ($part['title'] ?? sprintf(__('Part %d', 'default'), $order)),
                '',
                $order,
                false,
                '',
                [
                    'source_url' => $href,
                    'source_id' => (string) ($part['id'] ?? ''),
                    'body_fetched' => false,
                ]
            );
            if ($order >= $max) {
                break;
            }
        }

        if (!$result['chapters']) {
            $links = $xp->query('//*[@id="story-parts"]//a[@href] | //*[contains(@class,"table-of-contents") or contains(@class,"story-parts")]//a[@href] | //ul[contains(@class,"table-of-contents")]//a[@href]');
            if ($links) {
                foreach ($links as $a) {
                    if (!($a instanceof DOMElement)) {
                        continue;
                    }
                    $href = hw_import_url_absolute($source_url, $a->getAttribute('href'));
                    if ($href === '' || isset($seen[$href])) {
                        continue;
                    }
                    // Wattpad part URLs: /123456789-slug or /story/ID/part/...
                    if (!preg_match('#wattpad\.com/(\d+)#i', $href) && !preg_match('#/part/#i', $href)) {
                        continue;
                    }
                    $ch_title = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
                    if ($ch_title === '' || preg_match('/^(read|start|continue)\b/i', $ch_title)) {
                        continue;
                    }
                    $seen[$href] = true;
                    $order++;
                    $sid = '';
                    if (preg_match('#wattpad\.com/(\d+)#i', $href, $m)) {
                        $sid = $m[1];
                    }
                    $result['chapters'][] = hw_import_make_chapter($ch_title, '', $order, false, '', [
                        'source_url' => $href,
                        'source_id' => $sid,
                        'body_fetched' => false,
                    ]);
                    if ($order >= $max) {
                        break;
                    }
                }
            }
        }

        if (!$result['chapters']) {
            $result['quality_tier'] = 'supported';
            $result['warnings'][] = __('Could not find Wattpad parts list. Try exporting your story or paste chapters.', 'default');
        }

        $result['bodies_pending'] = count($result['chapters']);
        return $result;
    }
}

if (!function_exists('hw_import_url_wattpad_parse_chapter')) {
    function hw_import_url_wattpad_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//h1 | //*[@class="panel__title"] | //*[contains(@class,"part-title")]');
        $node = $xp->query('//*[contains(@class,"panel-reading") or @class="panel__body" or contains(@class,"story-part") or @id="story-part"]')->item(0);
        if (!$node) {
            $node = $xp->query('//pre[contains(@class,"text")] | //article')->item(0);
        }
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('wattpad', [
    'hosts' => ['wattpad.com'],
    'quality_tier' => 'certified',
    'verification' => true,
    'label' => 'Wattpad',
    'parse_fiction' => 'hw_import_url_wattpad_parse_fiction',
    'parse_chapter' => 'hw_import_url_wattpad_parse_chapter',
]);
