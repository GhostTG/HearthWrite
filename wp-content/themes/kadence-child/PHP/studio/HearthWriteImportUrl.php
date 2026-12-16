<?php
/**
 * HearthWrite URL import — fetch core + orchestration.
 *
 * Platform adapters live in PHP/import/adapters/ and register via
 * HearthWriteImportAdapterRegistry.php.
 *
 * @see docs/author-dashboard.md
 */
if (!defined('ABSPATH')) {
    exit;
}

define('HW_IMPORT_URL_ADAPTER_VERSION', '2.0.0');
if (!defined('HW_IMPORT_URL_MAX_BYTES')) {
    define('HW_IMPORT_URL_MAX_BYTES', 2 * 1024 * 1024);
}
if (!defined('HW_IMPORT_URL_MAX_CHAPTERS')) {
    define('HW_IMPORT_URL_MAX_CHAPTERS', 300);
}
if (!defined('HW_IMPORT_URL_CHUNK_SIZE')) {
    define('HW_IMPORT_URL_CHUNK_SIZE', 5);
}

if (!function_exists('hw_import_ensure_url')) {
    function hw_import_ensure_url() {
        if (!function_exists('hw_import_empty_result')) {
            $path = function_exists('kchw_hw_resolve_php_path')
                ? kchw_hw_resolve_php_path('HearthWriteImportParsers.php')
                : __DIR__ . '/HearthWriteImportParsers.php';
            if (is_readable($path)) {
                require_once $path;
            }
        }
        $registry = trailingslashit(get_stylesheet_directory()) . 'PHP/import/HearthWriteImportAdapterRegistry.php';
        if (is_readable($registry)) {
            require_once $registry;
        }
        if (function_exists('hw_import_ensure_adapters')) {
            hw_import_ensure_adapters();
        }
    }
}

if (!function_exists('hw_import_url_max_chapters')) {
    function hw_import_url_max_chapters() {
        return max(1, (int) apply_filters('hw_import_url_max_chapters', HW_IMPORT_URL_MAX_CHAPTERS));
    }
}

if (!function_exists('hw_import_url_chunk_size')) {
    function hw_import_url_chunk_size() {
        return max(1, min(50, (int) apply_filters('hw_import_url_chunk_size', HW_IMPORT_URL_CHUNK_SIZE)));
    }
}

/* ─── Platform detection ─────────────────────────────────────────── */

if (!function_exists('hw_import_detect_platform')) {
    /**
     * @return string Platform id, generic, or unsupported
     */
    function hw_import_detect_platform($url) {
        hw_import_ensure_url();
        $url = esc_url_raw(trim((string) $url));
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return 'unsupported';
        }
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host);
        if (in_array($host, ['localhost', '127.0.0.1'], true) || str_starts_with($host, '127.')) {
            return 'unsupported';
        }
        foreach (hw_import_adapters() as $id => $adapter) {
            if ($id === 'generic' || !is_array($adapter)) {
                continue;
            }
            $hosts = (array) ($adapter['hosts'] ?? []);
            if ($hosts && hw_import_adapter_host_matches($host, $hosts)) {
                return (string) $id;
            }
        }
        return 'generic';
    }
}

if (!function_exists('hw_import_url_platform_hosts')) {
    /** @return list<string> */
    function hw_import_url_platform_hosts($platform) {
        hw_import_ensure_url();
        $adapter = hw_import_get_adapter($platform);
        if (!$adapter) {
            return [];
        }
        return (array) ($adapter['hosts'] ?? []);
    }
}

/* ─── SSRF-safe fetch ────────────────────────────────────────────── */

if (!function_exists('hw_import_url_is_public_ip')) {
    function hw_import_url_is_public_ip($ip) {
        $ip = (string) $ip;
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        return (bool) filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }
}

if (!function_exists('hw_import_url_host_allowed')) {
    function hw_import_url_host_allowed($url, $platform = '') {
        hw_import_ensure_url();
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        if ($host === '' || $host === 'localhost' || str_starts_with($host, '127.')) {
            return false;
        }
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
            $records = @dns_get_record($host, DNS_A + DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $rec) {
                    if (!empty($rec['ip'])) {
                        $ips[] = $rec['ip'];
                    }
                    if (!empty($rec['ipv6'])) {
                        $ips[] = $rec['ipv6'];
                    }
                }
            }
            if (!$ips) {
                $resolved = @gethostbynamel($host);
                if (is_array($resolved)) {
                    $ips = $resolved;
                }
            }
        }
        foreach ($ips as $ip) {
            if (!hw_import_url_is_public_ip($ip)) {
                return false;
            }
        }
        $platform = sanitize_key((string) $platform);
        if ($platform !== '' && $platform !== 'generic') {
            $allowed = hw_import_url_platform_hosts($platform);
            if ($allowed) {
                return hw_import_adapter_host_matches($host, $allowed);
            }
        }
        return true;
    }
}

if (!function_exists('hw_import_url_fetch')) {
    /**
     * @param array{timeout?:int} $args
     * @return array{ok:bool,body:string,final_url:string,error:string,status:int}
     */
    function hw_import_url_fetch($url, $platform = '', array $args = []) {
        $url = esc_url_raw(trim((string) $url));
        $empty = ['ok' => false, 'body' => '', 'final_url' => $url, 'error' => '', 'status' => 0];
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            $empty['error'] = __('A valid http(s) URL is required.', 'default');
            return $empty;
        }
        if (!hw_import_url_host_allowed($url, $platform)) {
            $empty['error'] = __('That URL host is not allowed for import.', 'default');
            return $empty;
        }

        $timeout = isset($args['timeout']) ? max(5, min(30, (int) $args['timeout'])) : 20;
        $response = wp_remote_get($url, [
            'timeout' => $timeout,
            'redirection' => 3,
            'limit_response_size' => (int) HW_IMPORT_URL_MAX_BYTES,
            'user-agent' => 'HearthWriteImport/2.0 (+https://hearthwrite.local; story-import)',
            'headers' => [
                'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
            ],
        ]);
        if (is_wp_error($response)) {
            $empty['error'] = $response->get_error_message();
            return $empty;
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $final = (string) wp_remote_retrieve_header($response, 'x-final-url');
        if ($final === '') {
            $final = $url;
        }
        $challenge = (stripos($body, 'Just a moment') !== false && stripos($body, 'Enable JavaScript') !== false)
            || (stripos($body, 'Attention Required') !== false && stripos($body, 'Cloudflare') !== false);
        if ($challenge) {
            $empty['status'] = $status > 0 ? $status : 403;
            $empty['error'] = __('Source is behind a bot challenge (Cloudflare). Headless bypass is not supported.', 'default');
            return $empty;
        }
        if ($status < 200 || $status >= 300) {
            $empty['status'] = $status;
            $empty['error'] = sprintf(__('Source returned HTTP %d.', 'default'), $status);
            return $empty;
        }
        if ($body === '') {
            $empty['error'] = __('Empty response from source URL.', 'default');
            return $empty;
        }
        if (!hw_import_url_host_allowed($final !== '' ? $final : $url, $platform === 'generic' ? '' : $platform)) {
            $empty['error'] = __('Redirect target host is not allowed.', 'default');
            return $empty;
        }
        return [
            'ok' => true,
            'body' => $body,
            'final_url' => $final !== '' ? $final : $url,
            'error' => '',
            'status' => $status,
        ];
    }
}

if (!function_exists('hw_import_url_dom')) {
    /** @return DOMDocument|null */
    function hw_import_url_dom($html) {
        if (!class_exists('DOMDocument')) {
            return null;
        }
        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $loaded = $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        return $loaded ? $dom : null;
    }
}

if (!function_exists('hw_import_url_xpath_text')) {
    function hw_import_url_xpath_text(DOMXPath $xp, $query, DOMNode $ctx = null) {
        $nodes = $ctx ? $xp->query($query, $ctx) : $xp->query($query);
        if (!$nodes || !$nodes->length) {
            return '';
        }
        return trim(preg_replace('/\s+/u', ' ', $nodes->item(0)->textContent ?? ''));
    }
}

if (!function_exists('hw_import_url_inner_html')) {
    function hw_import_url_inner_html(DOMNode $node) {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $node->ownerDocument->saveHTML($child);
        }
        return $html;
    }
}

if (!function_exists('hw_import_url_absolute')) {
    function hw_import_url_absolute($base, $href) {
        $href = trim((string) $href);
        if ($href === '' || str_starts_with($href, '#') || str_starts_with(strtolower($href), 'javascript:')) {
            return '';
        }
        if (preg_match('#^https?://#i', $href)) {
            return esc_url_raw($href);
        }
        $parts = wp_parse_url($base);
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }
        $origin = $parts['scheme'] . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
        if (str_starts_with($href, '//')) {
            return esc_url_raw($parts['scheme'] . ':' . $href);
        }
        if (str_starts_with($href, '/')) {
            return esc_url_raw($origin . $href);
        }
        $path = (string) ($parts['path'] ?? '/');
        $dir = preg_replace('#/[^/]*$#', '/', $path);
        return esc_url_raw($origin . $dir . $href);
    }
}

if (!function_exists('hw_import_url_strip_chrome')) {
    function hw_import_url_strip_chrome(DOMDocument $dom, array $tags = null) {
        $tags = $tags ?: ['script', 'style', 'nav', 'footer', 'header', 'aside'];
        foreach ($tags as $tag) {
            $nodes = $dom->getElementsByTagName($tag);
            for ($i = $nodes->length - 1; $i >= 0; $i--) {
                $n = $nodes->item($i);
                if ($n && $n->parentNode) {
                    $n->parentNode->removeChild($n);
                }
            }
        }
    }
}

if (!function_exists('hw_import_url_chrome_ancestors')) {
    /**
     * XPath predicate excluding links nested inside site chrome.
     *
     * Mirrors the tag set in hw_import_url_strip_chrome() (minus script/style,
     * which never contain content links). Adapters append this to their
     * document-wide link fallbacks so a "related series" / recommendations
     * widget linking into the content path is not ingested as a chapter.
     *
     * @return string XPath predicate (leading brackets included).
     */
    function hw_import_url_chrome_ancestors() {
        return '[not(ancestor::nav or ancestor::footer or ancestor::aside or ancestor::header)]';
    }
}

if (!function_exists('hw_import_url_hidden_classes')) {
    /**
     * Extract CSS class names hidden via display:none / visibility:hidden /
     * opacity:0 / font-size:0 in page <style> blocks (used to strip anti-scraper
     * trap notices when legitimate authors import their own stories).
     *
     * @return list<string>
     * @param mixed $full_page_html
     */
    function hw_import_url_hidden_classes($full_page_html) {
        $html = (string) $full_page_html;
        if ($html === '' || stripos($html, '<style') === false) {
            return [];
        }
        $hidden = [];
        if (preg_match_all('#<style[^>]*>(.*?)</style>#is', $html, $blocks)) {
            foreach ($blocks[1] as $css) {
                if (preg_match_all('/([^{}]+)\{([^{}]+)\}/s', $css, $rules, PREG_SET_ORDER)) {
                    foreach ($rules as $rule) {
                        $decl = strtolower($rule[2]);
                        $is_hidden = (bool) preg_match('/display\s*:\s*none|visibility\s*:\s*hidden|opacity\s*:\s*0(?:\.0+)?\s*(?:;|!|$)|font-size\s*:\s*0(?:px|em|rem|%)?\s*(?:;|!|$)/i', $decl);
                        if (!$is_hidden) {
                            continue;
                        }
                        if (preg_match_all('/\.([a-zA-Z_-][a-zA-Z0-9_-]*)/', $rule[1], $cls_matches)) {
                            foreach ($cls_matches[1] as $cls) {
                                $hidden[$cls] = true;
                            }
                        }
                    }
                }
            }
        }
        return array_keys($hidden);
    }
}

if (!function_exists('hw_import_url_clean_chapter_html')) {
    /**
     * Sanitize and normalize imported chapter HTML:
     * - Strips CSS-hidden trap paragraphs, inline display:none, scripts/styles/ads
     * - Preserves clean semantic prose markup (p, br, em, strong, blockquote, hr)
     * - Collapses empty filler paragraphs and normalizes whitespace
     * @param mixed $chapter_html
     * @param mixed $full_page_html
     * @return mixed
     */
    function hw_import_url_clean_chapter_html($chapter_html, $full_page_html = '') {
        $chapter_html = trim((string) $chapter_html);
        if ($chapter_html === '') {
            return '';
        }
        $dom = hw_import_url_dom('<div id="hw-import-clean-root">' . $chapter_html . '</div>');
        if ($dom) {
            $xp = new DOMXPath($dom);
            hw_import_url_strip_chrome($dom, ['script', 'style', 'noscript', 'iframe', 'form', 'button', 'nav', 'aside', 'footer', 'svg']);

            // Strip inline hidden nodes & common non-prose widgets.
            $hidden_classes = hw_import_url_hidden_classes($full_page_html !== '' ? $full_page_html : $chapter_html);
            $remove = [];
            foreach ($xp->query('//*[@style or @hidden or @aria-hidden="true" or @class]') as $el) {
                if (!($el instanceof DOMElement) || $el->getAttribute('id') === 'hw-import-clean-root') {
                    continue;
                }
                if ($el->hasAttribute('hidden') || strtolower($el->getAttribute('aria-hidden')) === 'true') {
                    $remove[] = $el;
                    continue;
                }
                $style = strtolower($el->getAttribute('style'));
                if ($style !== '' && preg_match('/display\s*:\s*none|visibility\s*:\s*hidden|opacity\s*:\s*0(?:\.0+)?\s*(?:;|!|$)|font-size\s*:\s*0(?:px|em|rem|%)?\s*(?:;|!|$)/i', $style)) {
                    $remove[] = $el;
                    continue;
                }
                $cls = trim($el->getAttribute('class'));
                if ($cls !== '') {
                    if (preg_match('/\b(ad-container|advertisement|share-buttons|social-share|donate|patreon-banner|author-note-portlet)\b/i', $cls)) {
                        $remove[] = $el;
                        continue;
                    }
                    if ($hidden_classes) {
                        $parts = preg_split('/\s+/', $cls);
                        foreach ($parts as $p) {
                            if (in_array($p, $hidden_classes, true)) {
                                $remove[] = $el;
                                break;
                            }
                        }
                    }
                }
            }
            foreach ($remove as $node) {
                if ($node->parentNode) {
                    $node->parentNode->removeChild($node);
                }
            }

            $root = $xp->query('//*[@id="hw-import-clean-root"]')->item(0);
            if ($root) {
                $chapter_html = hw_import_url_inner_html($root);
            }
        }

        $allowed = [
            'p' => [],
            'br' => [],
            'em' => [],
            'i' => [],
            'strong' => [],
            'b' => [],
            'u' => [],
            's' => [],
            'del' => [],
            'blockquote' => [],
            'hr' => [],
            'h2' => [],
            'h3' => [],
            'h4' => [],
            'ul' => [],
            'ol' => [],
            'li' => [],
            'pre' => [],
            'code' => [],
            'sub' => [],
            'sup' => [],
            'span' => [],
        ];
        $clean = wp_kses($chapter_html, $allowed);
        // Strip zero-width characters & collapse empty filler paragraphs.
        $clean = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $clean);
        $clean = preg_replace('#<p>\s*(?:&nbsp;|\x{00A0}|<br\s*/?>)*\s*</p>#iu', '', $clean);
        $clean = preg_replace('/\n{3,}/', "\n\n", trim($clean));
        return $clean;
    }
}

if (!function_exists('hw_import_verify_token_in_author_zones')) {
    /**
     * Verify an ownership token appears ONLY in author-controlled page zones
     * (profile bio, story description, author header) and NEVER in public
     * reader comments, reviews, or reply sections.
     * @param mixed $html
     * @param mixed $needle
     * @param mixed $platform
     * @return mixed
     */
    function hw_import_verify_token_in_author_zones($html, $needle, $platform = '') {
        $html = (string) $html;
        $needle = trim((string) $needle);
        if ($html === '' || $needle === '') {
            return false;
        }
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return false;
        }
        $xp = new DOMXPath($dom);

        // Strip all reader-generated / non-author zones first so a comment or review
        // containing the token on another author's story can never pass verification.
        hw_import_url_strip_chrome($dom, ['script', 'style', 'noscript', 'form', 'nav', 'footer', 'aside']);
        $strip_queries = [
            '//*[contains(translate(@id,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"comment")]',
            '//*[contains(translate(@class,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"comment")]',
            '//*[contains(translate(@id,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"review")]',
            '//*[contains(translate(@class,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"review")]',
            '//*[contains(translate(@class,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"reply")]',
            '//*[contains(translate(@class,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"replies")]',
            '//*[contains(translate(@class,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"discussion")]',
        ];
        foreach ($strip_queries as $q) {
            $nodes = $xp->query($q);
            if ($nodes) {
                for ($i = $nodes->length - 1; $i >= 0; $i--) {
                    $n = $nodes->item($i);
                    if ($n && $n->parentNode) {
                        $n->parentNode->removeChild($n);
                    }
                }
            }
        }

        // Check meta descriptions first (author-controlled synopsis/bio).
        foreach ($xp->query('//meta[@property="og:description" or @name="description"]/@content') as $attr) {
            if (stripos((string) $attr->nodeValue, $needle) !== false) {
                return true;
            }
        }

        // Check remaining sanitized visible body text (profile bio / fiction description / author info).
        $body = $xp->query('//body')->item(0);
        $visible_text = $body ? (string) $body->textContent : (string) $dom->textContent;
        return stripos($visible_text, $needle) !== false;
    }
}

/* ─── Orchestration ──────────────────────────────────────────────── */

if (!function_exists('hw_import_parse_url')) {
    /**
     * @param array{html?:string,fill_bodies?:bool,chunk_size?:int} $args
     * @return array<string,mixed>
     */
    function hw_import_parse_url($url, array $args = []) {
        hw_import_ensure_url();
        $url = esc_url_raw(trim((string) $url));
        $platform = hw_import_detect_platform($url);
        if ($platform === 'unsupported') {
            $r = hw_import_empty_result('url');
            $r['warnings'][] = __('Unsupported or invalid URL.', 'default');
            return $r;
        }

        $adapter = hw_import_get_adapter($platform);
        if ($adapter && !empty($adapter['assisted'])) {
            $parsed = hw_import_adapter_parse_fiction($platform, '', $url);
            return is_array($parsed) ? $parsed : hw_import_empty_result($platform);
        }

        $html = (string) ($args['html'] ?? '');
        if ($html === '') {
            $fetch = hw_import_url_fetch($url, $platform === 'generic' ? '' : $platform);
            if (!$fetch['ok']) {
                $r = hw_import_empty_result($platform === 'generic' ? 'url_generic' : $platform);
                $r['platform'] = $platform;
                $r['source_url'] = $url;
                $r['warnings'][] = $fetch['error'] !== '' ? $fetch['error'] : __('Could not fetch URL.', 'default');
                return $r;
            }
            $html = $fetch['body'];
            $url = $fetch['final_url'] !== '' ? $fetch['final_url'] : $url;
        }

        $parsed = hw_import_adapter_parse_fiction($platform, $html, $url);
        if (!is_array($parsed)) {
            $parsed = function_exists('hw_import_url_generic_parse')
                ? hw_import_url_generic_parse($html, $url)
                : hw_import_empty_result('url');
        }

        $tier = sanitize_key((string) ($parsed['quality_tier'] ?? ''));
        $strict = in_array($tier, ['best_effort', 'supported', 'assisted'], true) ? 'best_effort' : 'certified';
        $validated = hw_import_validate_result($parsed, $strict);
        $parsed = $validated['parsed'];
        if ($tier === 'supported' || $tier === 'assisted') {
            $parsed['quality_tier'] = $tier;
        }
        if (!$validated['ok']) {
            $parsed['ok'] = false;
            foreach ($validated['errors'] as $err) {
                $parsed['warnings'][] = $err;
            }
            return $parsed;
        }

        $fill = !empty($args['fill_bodies']);
        if ($fill && (int) ($parsed['bodies_pending'] ?? 0) > 0) {
            $chunk = isset($args['chunk_size']) ? (int) $args['chunk_size'] : hw_import_url_chunk_size();
            $parsed = hw_import_url_fill_bodies($parsed, $chunk);
            $validated = hw_import_validate_result($parsed, $strict);
            $parsed = $validated['parsed'];
            if ($tier === 'supported' || $tier === 'assisted') {
                $parsed['quality_tier'] = $tier;
            }
            $parsed['ok'] = $validated['ok'] || ((int) ($parsed['bodies_pending'] ?? 0) > 0 && count($parsed['chapters']) > 0);
        }

        return $parsed;
    }
}

if (!function_exists('hw_import_url_fill_bodies')) {
    /**
     * @param array<string,mixed> $parsed
     * @return array<string,mixed>
     */
    function hw_import_url_fill_bodies(array $parsed, $limit = 0) {
        hw_import_ensure_url();
        if (function_exists('set_time_limit')) {
            @set_time_limit(90);
        }
        $limit = $limit > 0 ? (int) $limit : hw_import_url_chunk_size();
        $platform = sanitize_key((string) ($parsed['platform'] ?? 'generic'));
        $adapter = hw_import_get_adapter($platform);
        $tier = sanitize_key((string) ($parsed['quality_tier'] ?? ($adapter['quality_tier'] ?? 'best_effort')));
        $filled = 0;
        $chapters = isset($parsed['chapters']) && is_array($parsed['chapters']) ? $parsed['chapters'] : [];
        $started = microtime(true);
        $budget_s = 55;

        foreach ($chapters as $i => $ch) {
            if ($filled >= $limit) {
                break;
            }
            if ((microtime(true) - $started) >= $budget_s) {
                break;
            }
            if (!is_array($ch)) {
                continue;
            }
            if (!empty($ch['body_fetched'])) {
                continue;
            }
            $ch_url = esc_url_raw((string) ($ch['source_url'] ?? ''));
            if ($ch_url === '') {
                $chapters[$i]['body_fetched'] = true;
                $chapters[$i]['needs_review'] = true;
                $chapters[$i]['review_reason'] = __('Missing chapter source URL', 'default');
                $filled++;
                continue;
            }
            $fetch = hw_import_url_fetch($ch_url, $platform === 'generic' ? '' : $platform, ['timeout' => 12]);
            if (!$fetch['ok']) {
                $chapters[$i]['needs_review'] = true;
                $chapters[$i]['review_reason'] = __('Could not fetch chapter body', 'default');
                $chapters[$i]['body_fetched'] = true;
                $chapters[$i]['word_count'] = (int) ($ch['word_count'] ?? 0);
                $filled++;
                continue;
            }
            $body = hw_import_adapter_parse_chapter($platform, $fetch['body']);
            $content = hw_import_url_clean_chapter_html((string) ($body['content'] ?? ''), $fetch['body']);
            $trunc = hw_import_url_detect_truncation($content !== '' ? $content : $fetch['body']);
            $new_title = trim((string) ($body['title'] ?? ''));
            if ($new_title !== '' && (trim((string) ($ch['title'] ?? '')) === '' || preg_match('/^Chapter \d+$/i', (string) $ch['title']))) {
                $chapters[$i]['title'] = sanitize_text_field($new_title);
            }
            $needs_review = !empty($ch['needs_review']) || $trunc['truncated'] || in_array($tier, ['best_effort', 'supported'], true);
            $reason = (string) ($ch['review_reason'] ?? '');
            if ($trunc['truncated']) {
                $reason = $trunc['reason'];
                $needs_review = true;
            }
            $made = hw_import_make_chapter(
                (string) $chapters[$i]['title'],
                $content,
                (int) ($ch['order'] ?? ($i + 1)),
                $needs_review,
                $reason,
                [
                    'source_url' => $ch_url,
                    'source_id' => (string) ($ch['source_id'] ?? ''),
                    'body_fetched' => true,
                ]
            );
            if ($tier === 'best_effort') {
                $made['needs_review'] = true;
                if ($made['review_reason'] === '') {
                    $made['review_reason'] = __('Best-effort import', 'default');
                }
            } elseif ($tier === 'supported' && $made['review_reason'] === '') {
                $made['needs_review'] = true;
                $made['review_reason'] = __('Supported import — please verify chapter text.', 'default');
            }
            if (!$trunc['truncated'] && $made['word_count'] < (int) HW_IMPORT_CERTIFIED_MIN_WORDS) {
                $made['needs_review'] = true;
                if ($made['review_reason'] === '') {
                    $made['review_reason'] = __('Chapter body is very short', 'default');
                }
            }
            if ($trunc['truncated'] && function_exists('hw_import_record_metric')) {
                hw_import_record_metric('import_truncation_' . $platform);
            }
            $chapters[$i] = $made;
            $filled++;
        }

        $pending = 0;
        $words = 0;
        foreach ($chapters as $ch) {
            $words += (int) ($ch['word_count'] ?? 0);
            if (empty($ch['body_fetched'])) {
                $pending++;
            }
        }
        $parsed['chapters'] = $chapters;
        $parsed['bodies_pending'] = $pending;
        $parsed['word_count'] = $words;
        $parsed['ok'] = count($chapters) > 0;
        return $parsed;
    }
}

if (!function_exists('hw_import_url_source_hash')) {
    function hw_import_url_source_hash($url, $adapter_version = '') {
        $url = esc_url_raw((string) $url);
        $ver = $adapter_version !== '' ? $adapter_version : HW_IMPORT_URL_ADAPTER_VERSION;
        return hash('sha256', strtolower($url) . '|' . $ver);
    }
}

if (!function_exists('hw_import_url_body_dir')) {
    function hw_import_url_body_dir($user_id, $token) {
        $uploads = wp_upload_dir();
        if (!empty($uploads['error'])) {
            return '';
        }
        $dir = trailingslashit($uploads['basedir']) . 'hw-imports/' . absint($user_id) . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $token);
        if (!wp_mkdir_p($dir)) {
            return '';
        }
        return $dir;
    }
}

if (!function_exists('hw_import_url_persist_bodies')) {
    /**
     * @param array<string,mixed> $parsed
     * @return array<string,mixed>
     */
    function hw_import_url_persist_bodies(array $parsed, $user_id, $token) {
        $dir = hw_import_url_body_dir($user_id, $token);
        if ($dir === '' || empty($parsed['chapters']) || !is_array($parsed['chapters'])) {
            return $parsed;
        }
        foreach ($parsed['chapters'] as $i => $ch) {
            if (!is_array($ch)) {
                continue;
            }
            $content = (string) ($ch['content'] ?? '');
            if ($content === '' || strlen($content) < 1500) {
                continue;
            }
            if (!empty($ch['content_file']) && is_readable((string) $ch['content_file'])) {
                $parsed['chapters'][$i]['content'] = '';
                continue;
            }
            $path = trailingslashit($dir) . 'ch-' . absint($i) . '.html';
            if (@file_put_contents($path, $content) === false) {
                continue;
            }
            $parsed['chapters'][$i]['content_file'] = $path;
            $parsed['chapters'][$i]['preview'] = mb_substr(wp_strip_all_tags($content), 0, 200);
            $parsed['chapters'][$i]['content'] = '';
        }
        return $parsed;
    }
}

if (!function_exists('hw_import_url_hydrate_bodies')) {
    /**
     * @param array<string,mixed> $parsed
     * @return array<string,mixed>
     */
    function hw_import_url_hydrate_bodies(array $parsed) {
        if (empty($parsed['chapters']) || !is_array($parsed['chapters'])) {
            return $parsed;
        }
        foreach ($parsed['chapters'] as $i => $ch) {
            if (!is_array($ch)) {
                continue;
            }
            if ((string) ($ch['content'] ?? '') !== '') {
                continue;
            }
            $path = (string) ($ch['content_file'] ?? '');
            if ($path === '' || !is_readable($path)) {
                continue;
            }
            $html = (string) file_get_contents($path);
            $parsed['chapters'][$i]['content'] = $html;
            if (empty($ch['preview'])) {
                $parsed['chapters'][$i]['preview'] = mb_substr(wp_strip_all_tags($html), 0, 200);
            }
        }
        return $parsed;
    }
}

// Load registry + adapters when this file is required.
hw_import_ensure_url();
