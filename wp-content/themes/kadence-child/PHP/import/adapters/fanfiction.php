<?php
/**
 * FanFiction.net URL import adapter (supported → certified on fixtures).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_ffn_parse_fiction')) {
    function hw_import_url_ffn_parse_fiction($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('fanfiction');
        $result['platform'] = 'fanfiction';
        $result['quality_tier'] = 'certified';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        if (stripos($html, 'Attention: We need to confirm') !== false
            || stripos($html, 'cf-browser-verification') !== false
            || stripos($html, 'Just a moment') !== false
        ) {
            $result['quality_tier'] = 'supported';
            $result['warnings'][] = __('FanFiction.net returned a soft block or challenge page. Try again later or paste/export your chapters.', 'default');
            $result['ok'] = false;
            return $result;
        }

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse FanFiction.net HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//*[@id="profile_top"]//b | //b | //h1 | //meta[@property="og:title"]/@content');
        $result['title'] = $title;
        $result['author'] = hw_import_url_xpath_text($xp, '//*[@id="profile_top"]//a[contains(@href,"/u/")]');
        $result['description'] = hw_import_url_xpath_text($xp, '//*[@id="profile_top"]//div | //meta[@name="description"]/@content');

        $story_id = '';
        if (preg_match('#/s/(\d+)#', $source_url, $m)) {
            $story_id = $m[1];
        }

        $seen = [];
        $order = 0;
        $max = hw_import_url_max_chapters();

        // Chapter select dropdown is the reliable TOC on FFN.
        $options = $xp->query('//select[@id="chap_select" or contains(@title,"Chapter")]//option | //select[contains(@onchange,"chapter")]//option');
        if ($options && $options->length) {
            foreach ($options as $opt) {
                if (!($opt instanceof DOMElement)) {
                    continue;
                }
                $val = trim($opt->getAttribute('value'));
                if ($val === '' || !ctype_digit($val)) {
                    continue;
                }
                $ch_title = trim(preg_replace('/\s+/u', ' ', $opt->textContent ?? ''));
                $href = $story_id !== ''
                    ? 'https://www.fanfiction.net/s/' . $story_id . '/' . $val . '/'
                    : hw_import_url_absolute($source_url, '/s/' . $story_id . '/' . $val);
                if (isset($seen[$href])) {
                    continue;
                }
                $seen[$href] = true;
                $order++;
                $result['chapters'][] = hw_import_make_chapter(
                    $ch_title !== '' ? $ch_title : sprintf(__('Chapter %d', 'default'), (int) $val),
                    '',
                    $order,
                    false,
                    '',
                    ['source_url' => $href, 'source_id' => $val, 'body_fetched' => false]
                );
                if ($order >= $max) {
                    break;
                }
            }
        }

        if (!$result['chapters'] && $story_id !== '') {
            // Single-chapter story: body may already be present.
            $node = $xp->query('//*[@id="storytext" or @id="storycontent"]')->item(0);
            if ($node) {
                $result['chapters'][] = hw_import_make_chapter(
                    $result['title'] !== '' ? $result['title'] : __('Chapter 1', 'default'),
                    hw_import_url_inner_html($node),
                    1,
                    false,
                    '',
                    ['source_url' => $source_url, 'source_id' => '1', 'body_fetched' => true]
                );
                $result['bodies_pending'] = 0;
                return $result;
            }
        }

        $result['bodies_pending'] = count($result['chapters']);
        return $result;
    }
}

if (!function_exists('hw_import_url_ffn_parse_chapter')) {
    function hw_import_url_ffn_parse_chapter($html) {
        if (stripos($html, 'cf-browser-verification') !== false || stripos($html, 'Just a moment') !== false) {
            return ['title' => '', 'content' => ''];
        }
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//*[@id="chap_select"]/option[@selected] | //select[@id="chap_select"]/option[@selected]');
        $node = $xp->query('//*[@id="storytext" or @id="storycontent"]')->item(0);
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('fanfiction', [
    'hosts' => ['fanfiction.net', 'fictionpress.com'],
    'quality_tier' => 'certified',
    'verification' => true,
    'label' => 'FanFiction.net',
    'parse_fiction' => 'hw_import_url_ffn_parse_fiction',
    'parse_chapter' => 'hw_import_url_ffn_parse_chapter',
]);
