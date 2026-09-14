<?php
/**
 * XenForo threadmarks adapter — SpaceBattles / Sufficient Velocity.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_xenforo_parse_fiction')) {
    function hw_import_url_xenforo_parse_fiction($html, $source_url) {
        hw_import_ensure_url();
        $host = strtolower((string) wp_parse_url($source_url, PHP_URL_HOST));
        $platform = str_contains($host, 'sufficientvelocity') ? 'sufficientvelocity' : 'spacebattles';

        $result = hw_import_empty_result($platform);
        $result['platform'] = $platform;
        $result['quality_tier'] = 'certified';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse forum HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);

        $title = hw_import_url_xpath_text($xp, '//h1[contains(@class,"p-title-value")] | //h1');
        $result['title'] = $title;
        $result['author'] = hw_import_url_xpath_text($xp, '//*[contains(@class,"username")] | //a[contains(@class,"username")]');
        $result['description'] = hw_import_url_xpath_text($xp, '//meta[@property="og:description"]/@content');

        $seen = [];
        $order = 0;
        $max = hw_import_url_max_chapters();

        // Prefer threadmarks list / menu.
        $links = $xp->query('//*[contains(@class,"threadmarks") or contains(@class,"threadmark")]//a[contains(@href,"/post-") or contains(@href,"threads/")] | //div[contains(@class,"structItem--threadmark")]//a[@href] | //ol[contains(@class,"threadmarkList")]//a[@href]');
        if ($links) {
            foreach ($links as $a) {
                if (!($a instanceof DOMElement)) {
                    continue;
                }
                $href = hw_import_url_absolute($source_url, $a->getAttribute('href'));
                if ($href === '' || isset($seen[$href])) {
                    continue;
                }
                $ch_title = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
                if ($ch_title === '' || preg_match('/^(threadmarks|index|next|previous)$/i', $ch_title)) {
                    continue;
                }
                // Skip non-post chrome.
                if (!preg_match('#/(threads|posts)/#i', $href) && !preg_match('#post-\d+#i', $href)) {
                    continue;
                }
                $seen[$href] = true;
                $order++;
                $sid = '';
                if (preg_match('#(?:posts/|post-)(\d+)#i', $href, $m)) {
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

        if (!$result['chapters']) {
            $result['quality_tier'] = 'supported';
            $result['warnings'][] = __('No threadmarks found. Open the Threadmarks index URL, or paste chapters.', 'default');
        }

        $result['bodies_pending'] = count($result['chapters']);
        return $result;
    }
}

if (!function_exists('hw_import_url_xenforo_parse_chapter')) {
    function hw_import_url_xenforo_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//*[contains(@class,"threadmarkLabel") or contains(@class,"message-userContent")]/preceding::*[contains(@class,"threadmark")][1] | //h1');
        $node = $xp->query('//article[contains(@class,"message")]//*[contains(@class,"bbWrapper") or contains(@class,"message-body")] | //*[contains(@class,"bbWrapper")]')->item(0);
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('spacebattles', [
    'hosts' => ['forums.spacebattles.com', 'spacebattles.com'],
    'quality_tier' => 'certified',
    'verification' => true,
    'label' => 'SpaceBattles',
    'parse_fiction' => 'hw_import_url_xenforo_parse_fiction',
    'parse_chapter' => 'hw_import_url_xenforo_parse_chapter',
]);

hw_import_register_adapter('sufficientvelocity', [
    'hosts' => ['forums.sufficientvelocity.com', 'sufficientvelocity.com'],
    'quality_tier' => 'certified',
    'verification' => true,
    'label' => 'Sufficient Velocity',
    'parse_fiction' => 'hw_import_url_xenforo_parse_fiction',
    'parse_chapter' => 'hw_import_url_xenforo_parse_chapter',
]);
