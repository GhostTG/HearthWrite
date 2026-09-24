<?php
/**
 * Patreon — assisted export path (no session scraping).
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_url_patreon_parse_fiction')) {
    function hw_import_url_patreon_parse_fiction($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('patreon');
        $result['platform'] = 'patreon';
        $result['quality_tier'] = 'assisted';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;
        $result['warnings'][] = __('Patreon posts are usually patron-only. Export your manuscript (or paste chapters) instead of importing a Patreon URL.', 'default');
        $result['ok'] = false;

        // Optional: truly public post pages with readable article body → single chapter (still needs review).
        if ($html === '') {
            return $result;
        }
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return $result;
        }
        $xp = new DOMXPath($dom);
        $locked = (bool) $xp->query('//*[contains(@class,"paywall") or contains(.,"Become a patron") or contains(.,"Join to unlock")]')->length;
        if ($locked) {
            return $result;
        }
        $node = $xp->query('//article//*[contains(@class,"post-content") or contains(@class,"rich-text")] | //*[contains(@class,"post--public")]')->item(0);
        if (!$node) {
            return $result;
        }
        $content = hw_import_url_inner_html($node);
        $trunc = hw_import_url_detect_truncation($content);
        if ($trunc['truncated'] || mb_strlen(wp_strip_all_tags($content)) < 80) {
            return $result;
        }
        $title = hw_import_url_xpath_text($xp, '//h1 | //meta[@property="og:title"]/@content');
        $result['title'] = $title !== '' ? $title : __('Patreon post', 'default');
        $result['quality_tier'] = 'supported';
        $result['warnings'] = [__('Public Patreon post imported as a single chapter — verify the full text.', 'default')];
        $result['chapters'][] = hw_import_make_chapter(
            $result['title'],
            $content,
            1,
            true,
            __('Supported public Patreon import — please verify.', 'default'),
            ['source_url' => $source_url, 'body_fetched' => true]
        );
        $result['bodies_pending'] = 0;
        $result['ok'] = true;
        return $result;
    }
}

if (!function_exists('hw_import_url_patreon_parse_chapter')) {
    function hw_import_url_patreon_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//h1');
        $node = $xp->query('//article//*[contains(@class,"post-content") or contains(@class,"rich-text")]')->item(0);
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('patreon', [
    'hosts' => ['patreon.com'],
    'quality_tier' => 'assisted',
    'verification' => false,
    // Not hard-assisted: allow a single public post when HTML is available; otherwise warn to export/paste.
    'assisted' => false,
    'label' => 'Patreon',
    'parse_fiction' => 'hw_import_url_patreon_parse_fiction',
    'parse_chapter' => 'hw_import_url_patreon_parse_chapter',
]);
