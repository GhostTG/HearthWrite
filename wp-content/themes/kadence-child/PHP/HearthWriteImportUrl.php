<?php
/**
 * HearthWrite URL import — fetch core + platform adapters.
 *
 * Certified: royalroad, scribblehub. Best-effort: generic HTML/TOC.
 * Bodies may be filled in chunks via hw_import_url_fill_bodies().
 */
if (!defined('ABSPATH')) {
    exit;
}

define('HW_IMPORT_URL_ADAPTER_VERSION', '1.0.1');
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
            $path = trailingslashit(get_stylesheet_directory()) . 'PHP/HearthWriteImportParsers.php';
            if (is_readable($path)) {
                require_once $path;
            }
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
     * @return string royalroad|scribblehub|generic|unsupported
     */
    function hw_import_detect_platform($url) {
        $url = esc_url_raw(trim((string) $url));
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return 'unsupported';
        }
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host);
        if ($host === 'royalroad.com' || $host === 'www.royalroad.com') {
            return 'royalroad';
        }
        if (str_ends_with($host, 'royalroad.com')) {
            return 'royalroad';
        }
        if ($host === 'scribblehub.com' || str_ends_with($host, 'scribblehub.com')) {
            return 'scribblehub';
        }
        if (in_array($host, ['localhost', '127.0.0.1'], true)) {
            return 'unsupported';
        }
        return 'generic';
    }
}

if (!function_exists('hw_import_url_platform_hosts')) {
    /** @return list<string> */
    function hw_import_url_platform_hosts($platform) {
        $map = [
            'royalroad' => ['royalroad.com', 'www.royalroad.com'],
            'scribblehub' => ['scribblehub.com', 'www.scribblehub.com'],
        ];
        return $map[$platform] ?? [];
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
        if ($platform === 'royalroad' || $platform === 'scribblehub') {
            $allowed = hw_import_url_platform_hosts($platform);
            $bare = preg_replace('/^www\./', '', $host);
            foreach ($allowed as $ok) {
                $ok_bare = preg_replace('/^www\./', '', strtolower($ok));
                if ($bare === $ok_bare || str_ends_with($bare, '.' . $ok_bare)) {
                    return true;
                }
            }
            return false;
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
            'user-agent' => 'HearthWriteImport/1.0 (+https://hearthwrite.local; story-import)',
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
        if ($status < 200 || $status >= 300) {
            $empty['status'] = $status;
            $empty['error'] = sprintf(__('Source returned HTTP %d.', 'default'), $status);
            return $empty;
        }
        if ($body === '') {
            $empty['error'] = __('Empty response from source URL.', 'default');
            return $empty;
        }
        // Re-check final host if redirected (best-effort).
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
    /**
     * @return DOMDocument|null
     */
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

/* ─── Royal Road adapter ─────────────────────────────────────────── */

if (!function_exists('hw_import_url_rr_parse_fiction')) {
    /**
     * @return array<string,mixed>
     */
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
        // Live RR uses /fiction/{id}/{slug}/chapter/{chapterId}/… (slug present).
        // Prefer TOC containers first so hero CTAs like “Start Reading” do not win.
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
            $found = $xp->query('//a[contains(@href,"/fiction/") and contains(@href,"/chapter/")]');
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

            $title_l = strtolower($ch_title);
            if ($title_l === ''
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
        return ['title' => $title, 'content' => $content];
    }
}

/* ─── Scribble Hub adapter ───────────────────────────────────────── */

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
        $links = $xp->query('//div[contains(@class,"toc_") or contains(@id,"toc")]//a[contains(@href,"/read/")] | //a[contains(@href,"/read/") and contains(@href,"/chapter/")]');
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

/* ─── Generic best-effort ────────────────────────────────────────── */

if (!function_exists('hw_import_url_generic_parse')) {
    function hw_import_url_generic_parse($html, $source_url) {
        hw_import_ensure_url();
        $result = hw_import_empty_result('url_generic');
        $result['platform'] = 'generic';
        $result['quality_tier'] = 'best_effort';
        $result['source_url'] = esc_url_raw($source_url);
        $result['fetched_at'] = time();
        $result['adapter_version'] = HW_IMPORT_URL_ADAPTER_VERSION;

        $dom = hw_import_url_dom($html);
        if (!$dom) {
            $result['warnings'][] = __('Could not parse HTML.', 'default');
            return $result;
        }
        $xp = new DOMXPath($dom);
        $title = hw_import_url_xpath_text($xp, '//meta[@property="og:title"]/@content');
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//title');
        }
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//h1');
        }
        $result['title'] = $title;
        $result['description'] = hw_import_url_xpath_text($xp, '//meta[@property="og:description" or @name="description"]/@content');
        $result['cover_url'] = esc_url_raw(hw_import_url_xpath_text($xp, '//meta[@property="og:image"]/@content'));

        $base_host = strtolower((string) wp_parse_url($source_url, PHP_URL_HOST));
        $base_host = preg_replace('/^www\./', '', $base_host);
        $candidates = [];
        $seen = [];
        foreach ($xp->query('//a[@href]') as $a) {
            if (!($a instanceof DOMElement)) {
                continue;
            }
            $href = hw_import_url_absolute($source_url, $a->getAttribute('href'));
            if ($href === '' || isset($seen[$href])) {
                continue;
            }
            $h = strtolower((string) wp_parse_url($href, PHP_URL_HOST));
            $h = preg_replace('/^www\./', '', $h);
            if ($h !== $base_host) {
                continue;
            }
            $path = (string) wp_parse_url($href, PHP_URL_PATH);
            $label = trim(preg_replace('/\s+/u', ' ', $a->textContent ?? ''));
            $looks_chapter = (bool) preg_match('/chapter|ch\.?\s*\d+|episode|part\s+\d+/i', $label . ' ' . $path);
            if (!$looks_chapter) {
                continue;
            }
            $seen[$href] = true;
            $candidates[] = ['url' => $href, 'title' => $label !== '' ? $label : basename($path)];
            if (count($candidates) >= hw_import_url_max_chapters()) {
                break;
            }
        }

        if (count($candidates) >= 2) {
            $order = 0;
            foreach ($candidates as $cand) {
                $order++;
                $result['chapters'][] = hw_import_make_chapter($cand['title'], '', $order, true, __('Best-effort import', 'default'), [
                    'source_url' => $cand['url'],
                    'source_id' => '',
                    'body_fetched' => false,
                ]);
            }
            $result['bodies_pending'] = count($result['chapters']);
            return $result;
        }

        // Single-page: strip chrome-ish nodes and parse as text.
        foreach (['script', 'style', 'nav', 'footer', 'header', 'aside'] as $tag) {
            $nodes = $dom->getElementsByTagName($tag);
            for ($i = $nodes->length - 1; $i >= 0; $i--) {
                $n = $nodes->item($i);
                if ($n && $n->parentNode) {
                    $n->parentNode->removeChild($n);
                }
            }
        }
        $article = $xp->query('//article | //*[@role="main"] | //main | //*[@id="content" or contains(@class,"content") or contains(@class,"chapter")]')->item(0);
        $text_html = $article ? hw_import_url_inner_html($article) : $dom->saveHTML();
        $text = wp_strip_all_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</h1>', '</h2>', '</h3>'], "\n", $text_html));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", trim($text));

        if (function_exists('hw_import_parse_text') && mb_strlen($text) >= 30) {
            $parsed = hw_import_parse_text($text);
            if (!empty($parsed['ok']) && !empty($parsed['chapters'])) {
                $result['chapters'] = [];
                foreach ($parsed['chapters'] as $i => $ch) {
                    $result['chapters'][] = hw_import_make_chapter(
                        (string) ($ch['title'] ?? ''),
                        (string) ($ch['content'] ?? ''),
                        $i + 1,
                        true,
                        __('Best-effort import', 'default'),
                        ['source_url' => $source_url, 'body_fetched' => true]
                    );
                }
                if ($result['title'] === '' && !empty($parsed['title'])) {
                    $result['title'] = (string) $parsed['title'];
                }
                $result['bodies_pending'] = 0;
                return $result;
            }
        }

        if (mb_strlen($text) >= 30) {
            $result['chapters'][] = hw_import_make_chapter(
                $result['title'] !== '' ? $result['title'] : __('Imported page', 'default'),
                '<p>' . esc_html($text) . '</p>',
                1,
                true,
                __('Best-effort import', 'default'),
                ['source_url' => $source_url, 'body_fetched' => true]
            );
            $result['bodies_pending'] = 0;
        }

        return $result;
    }
}

if (!function_exists('hw_import_url_generic_parse_chapter')) {
    function hw_import_url_generic_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        foreach (['script', 'style', 'nav', 'footer', 'header'] as $tag) {
            $nodes = $dom->getElementsByTagName($tag);
            for ($i = $nodes->length - 1; $i >= 0; $i--) {
                $n = $nodes->item($i);
                if ($n && $n->parentNode) {
                    $n->parentNode->removeChild($n);
                }
            }
        }
        $title = hw_import_url_xpath_text($xp, '//h1');
        $node = $xp->query('//article | //*[@role="main"] | //main | //*[contains(@class,"chapter") or contains(@class,"content") or @id="content"]')->item(0);
        $content = $node ? hw_import_url_inner_html($node) : '';
        return ['title' => $title, 'content' => $content];
    }
}

/* ─── Orchestration ──────────────────────────────────────────────── */

if (!function_exists('hw_import_parse_url')) {
    /**
     * Resolve TOC / page metadata. Chapter bodies may still be pending.
     *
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

        if ($platform === 'royalroad') {
            $parsed = hw_import_url_rr_parse_fiction($html, $url);
        } elseif ($platform === 'scribblehub') {
            $parsed = hw_import_url_sh_parse_series($html, $url);
        } else {
            $parsed = hw_import_url_generic_parse($html, $url);
        }

        $strict = ($parsed['quality_tier'] ?? '') === 'best_effort' ? 'best_effort' : 'certified';
        $validated = hw_import_validate_result($parsed, $strict);
        $parsed = $validated['parsed'];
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
            $parsed['ok'] = $validated['ok'] || ((int) ($parsed['bodies_pending'] ?? 0) > 0 && count($parsed['chapters']) > 0);
        }

        return $parsed;
    }
}

if (!function_exists('hw_import_url_fill_bodies')) {
    /**
     * Fetch up to $limit pending chapter bodies.
     *
     * Failed fetches are marked body_fetched so progress cannot stall forever.
     *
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
        $filled = 0;
        $chapters = isset($parsed['chapters']) && is_array($parsed['chapters']) ? $parsed['chapters'] : [];
        $started = microtime(true);
        $budget_s = 55; // leave headroom under typical 60s PHP limits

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
            // Already attempted or successfully filled.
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
                $chapters[$i]['body_fetched'] = true; // count as attempted so UI can advance
                $chapters[$i]['word_count'] = (int) ($ch['word_count'] ?? 0);
                $filled++;
                continue;
            }
            if ($platform === 'royalroad') {
                $body = hw_import_url_rr_parse_chapter($fetch['body']);
            } elseif ($platform === 'scribblehub') {
                $body = hw_import_url_sh_parse_chapter($fetch['body']);
            } else {
                $body = hw_import_url_generic_parse_chapter($fetch['body']);
            }
            $content = (string) ($body['content'] ?? '');
            $new_title = trim((string) ($body['title'] ?? ''));
            if ($new_title !== '' && (trim((string) ($ch['title'] ?? '')) === '' || preg_match('/^Chapter \d+$/i', (string) $ch['title']))) {
                $chapters[$i]['title'] = sanitize_text_field($new_title);
            }
            $made = hw_import_make_chapter(
                (string) $chapters[$i]['title'],
                $content,
                (int) ($ch['order'] ?? ($i + 1)),
                !empty($ch['needs_review']),
                (string) ($ch['review_reason'] ?? ''),
                [
                    'source_url' => $ch_url,
                    'source_id' => (string) ($ch['source_id'] ?? ''),
                    'body_fetched' => true,
                ]
            );
            if ($platform === 'generic') {
                $made['needs_review'] = true;
                if ($made['review_reason'] === '') {
                    $made['review_reason'] = __('Best-effort import', 'default');
                }
            }
            if ($made['word_count'] < (int) HW_IMPORT_CERTIFIED_MIN_WORDS) {
                $made['needs_review'] = true;
                if ($made['review_reason'] === '') {
                    $made['review_reason'] = __('Chapter body is very short', 'default');
                }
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
     * Offload large chapter HTML from the session transient onto disk.
     *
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
