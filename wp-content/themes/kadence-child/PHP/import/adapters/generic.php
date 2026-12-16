<?php
/**
 * Generic best-effort HTML/TOC adapter.
 */
if (!defined('ABSPATH')) {
    exit;
}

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

        // Extract JSON-LD metadata (Book/Article/CreativeWork) when present for higher accuracy.
        $ld_title = '';
        $ld_author = '';
        $ld_desc = '';
        $ld_image = '';
        foreach ($xp->query('//script[@type="application/ld+json"]') as $ld_node) {
            $ld = json_decode((string) $ld_node->textContent, true);
            if (!is_array($ld)) {
                continue;
            }
            $items = isset($ld['@graph']) && is_array($ld['@graph']) ? $ld['@graph'] : [$ld];
            foreach ($items as $obj) {
                if (!is_array($obj)) {
                    continue;
                }
                if ($ld_title === '' && !empty($obj['name']) && is_string($obj['name'])) {
                    $ld_title = trim($obj['name']);
                }
                if ($ld_title === '' && !empty($obj['headline']) && is_string($obj['headline'])) {
                    $ld_title = trim($obj['headline']);
                }
                if ($ld_author === '' && !empty($obj['author'])) {
                    if (is_string($obj['author'])) {
                        $ld_author = trim($obj['author']);
                    } elseif (is_array($obj['author']) && !empty($obj['author']['name'])) {
                        $ld_author = trim((string) $obj['author']['name']);
                    }
                }
                if ($ld_desc === '' && !empty($obj['description']) && is_string($obj['description'])) {
                    $ld_desc = trim($obj['description']);
                }
                if ($ld_image === '' && !empty($obj['image'])) {
                    if (is_string($obj['image'])) {
                        $ld_image = trim($obj['image']);
                    } elseif (is_array($obj['image']) && !empty($obj['image']['url'])) {
                        $ld_image = trim((string) $obj['image']['url']);
                    }
                }
            }
        }

        $title = $ld_title !== '' ? $ld_title : hw_import_url_xpath_text($xp, '//meta[@property="og:title"]/@content');
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//h1');
        }
        if ($title === '') {
            $title = hw_import_url_xpath_text($xp, '//title');
        }
        $result['title'] = $title;
        if ($ld_author !== '') {
            $result['author'] = $ld_author;
        }
        $result['description'] = $ld_desc !== ''
            ? $ld_desc
            : hw_import_url_xpath_text($xp, '//meta[@property="og:description" or @name="description"]/@content');
        $cover = $ld_image !== '' ? $ld_image : hw_import_url_xpath_text($xp, '//meta[@property="og:image"]/@content');
        $result['cover_url'] = esc_url_raw($cover);

        $base_host = strtolower((string) wp_parse_url($source_url, PHP_URL_HOST));
        $base_host = preg_replace('/^www\./', '', $base_host);
        $candidates = [];
        $seen = [];
        foreach ($xp->query('//a[@href]' . hw_import_url_chrome_ancestors()) as $a) {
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

        hw_import_url_strip_chrome($dom);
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

if (!function_exists('hw_import_url_generic_best_node')) {
    /**
     * Score candidate prose containers by paragraph text length minus link density
     * so generic imports extract the real chapter body rather than sidebars/menus.
     *
     * @return DOMNode|null
     */
    function hw_import_url_generic_best_node(DOMXPath $xp) {
        $candidates = $xp->query('//article | //main | //*[@role="main"] | //div[count(.//p) >= 2] | //section[count(.//p) >= 2]');
        $best = null;
        $best_score = 0.0;
        if ($candidates) {
            foreach ($candidates as $node) {
                if (!($node instanceof DOMElement)) {
                    continue;
                }
                $cls = strtolower($node->getAttribute('class') . ' ' . $node->getAttribute('id'));
                if ($cls !== '' && preg_match('/comment|sidebar|footer|header|menu|nav|related|recommend|widget/i', $cls)) {
                    continue;
                }
                $p_len = 0;
                $p_count = 0;
                foreach ($xp->query('.//p', $node) as $p) {
                    $t = trim(preg_replace('/\s+/u', ' ', $p->textContent ?? ''));
                    if (mb_strlen($t) >= 25) {
                        $p_len += mb_strlen($t);
                        $p_count++;
                    }
                }
                if ($p_len < 120) {
                    continue;
                }
                $link_len = 0;
                foreach ($xp->query('.//a', $node) as $a) {
                    $link_len += mb_strlen(trim($a->textContent ?? ''));
                }
                $link_ratio = $p_len > 0 ? min(1.0, $link_len / $p_len) : 1.0;
                $score = ($p_len * (1.0 - ($link_ratio * 0.85))) + ($p_count * 40);
                if (preg_match('/chapter|story|prose|entry-content|post-content/i', $cls)) {
                    $score *= 1.35;
                }
                if ($score > $best_score) {
                    $best_score = $score;
                    $best = $node;
                }
            }
        }
        if ($best) {
            return $best;
        }
        return $xp->query('//article | //*[@role="main"] | //main | //*[contains(@class,"chapter") or contains(@class,"content") or @id="content"]')->item(0);
    }
}

if (!function_exists('hw_import_url_generic_parse_chapter')) {
    function hw_import_url_generic_parse_chapter($html) {
        $dom = hw_import_url_dom($html);
        if (!$dom) {
            return ['title' => '', 'content' => ''];
        }
        $xp = new DOMXPath($dom);
        hw_import_url_strip_chrome($dom, ['script', 'style', 'nav', 'footer', 'header', 'aside', 'form']);
        $title = hw_import_url_xpath_text($xp, '//h1');
        $node = hw_import_url_generic_best_node($xp);
        $content = $node ? hw_import_url_inner_html($node) : '';
        if (function_exists('hw_import_url_clean_chapter_html')) {
            $content = hw_import_url_clean_chapter_html($content, $html);
        }
        return ['title' => $title, 'content' => $content];
    }
}

hw_import_register_adapter('generic', [
    'hosts' => [],
    'quality_tier' => 'best_effort',
    'verification' => false,
    'label' => 'Generic HTML',
    'parse_fiction' => 'hw_import_url_generic_parse',
    'parse_chapter' => 'hw_import_url_generic_parse_chapter',
]);
