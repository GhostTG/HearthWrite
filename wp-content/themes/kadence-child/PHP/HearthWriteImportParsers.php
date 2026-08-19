<?php
/**
 * HearthWrite Story Import — Parser infrastructure.
 *
 * Provider-pattern parsers that normalize uploaded documents into a common
 * HearthWrite story structure.  Each parser returns an array:
 *
 *   [
 *     'ok'       => bool,
 *     'title'    => string,
 *     'author'   => string,
 *     'description' => string,
 *     'cover'    => string|null,          // base64 data-uri or null
 *     'chapters' => [
 *         [ 'title' => string, 'content' => string, 'order' => int,
 *           'word_count' => int, 'needs_review' => bool, 'review_reason' => string ],
 *         ...
 *     ],
 *     'word_count'    => int,
 *     'warnings'      => [ string, ... ],
 *     'source_type'   => string,          // txt|docx|epub|md|paste
 *     'parser_version'=> string,
 *   ]
 */
if (!defined('ABSPATH')) {
    exit;
}

define('HW_IMPORT_PARSER_VERSION', '1.0.0');
define('HW_IMPORT_MAX_FILE_BYTES', 20 * 1024 * 1024);

/* ─── helpers ─────────────────────────────────────────────────────── */

if (!function_exists('hw_import_sanitize_html')) {
    /**
     * Sanitize imported HTML to the subset HearthWrite chapter content allows.
     */
    function hw_import_sanitize_html($html) {
        $allowed = [
            'p'      => [],
            'br'     => [],
            'strong'  => [],
            'b'      => [],
            'em'     => [],
            'i'      => [],
            'u'      => [],
            's'      => [],
            'blockquote' => [],
            'ul'     => [],
            'ol'     => [],
            'li'     => [],
            'h1'     => [],
            'h2'     => [],
            'h3'     => [],
            'h4'     => [],
            'hr'     => [],
            'span'   => [],
            'sup'    => [],
            'sub'    => [],
        ];
        return wp_kses($html, $allowed);
    }
}

if (!function_exists('hw_import_word_count')) {
    function hw_import_word_count($text) {
        $text = wp_strip_all_tags($text);
        $text = preg_replace('/\s+/', ' ', $text);
        return str_word_count(trim($text));
    }
}

if (!function_exists('hw_import_empty_result')) {
    function hw_import_empty_result($source_type = 'unknown') {
        return [
            'ok'             => false,
            'title'          => '',
            'author'         => '',
            'description'    => '',
            'cover'          => null,
            'chapters'       => [],
            'word_count'     => 0,
            'warnings'       => [],
            'source_type'    => $source_type,
            'parser_version' => HW_IMPORT_PARSER_VERSION,
        ];
    }
}

if (!function_exists('hw_import_make_chapter')) {
    function hw_import_make_chapter($title, $content, $order, $needs_review = false, $review_reason = '') {
        $clean = hw_import_sanitize_html($content);
        return [
            'title'         => sanitize_text_field($title),
            'content'       => $clean,
            'order'         => (int) $order,
            'word_count'    => hw_import_word_count($clean),
            'needs_review'  => (bool) $needs_review,
            'review_reason' => sanitize_text_field($review_reason),
        ];
    }
}

/* ─── router ──────────────────────────────────────────────────────── */

if (!function_exists('hw_import_parse_file')) {
    /**
     * Route a file to the correct parser based on extension.
     *
     * @param string $filepath Absolute path to the uploaded temp file.
     * @param string $original_name Original filename from the client.
     * @return array Normalized import result.
     */
    function hw_import_parse_file($filepath, $original_name) {
        if (!is_readable($filepath)) {
            $r = hw_import_empty_result();
            $r['warnings'][] = __('The uploaded file could not be read.', 'default');
            return $r;
        }

        $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

        switch ($ext) {
            case 'txt':
            case 'md':
                return hw_import_parse_txt($filepath, $ext);
            case 'docx':
                return hw_import_parse_docx($filepath);
            case 'epub':
                return hw_import_parse_epub($filepath);
            default:
                $r = hw_import_empty_result($ext);
                $r['warnings'][] = sprintf(
                    __('Unsupported file type: .%s. Supported formats are DOCX, EPUB, TXT, and MD.', 'default'),
                    esc_html($ext)
                );
                return $r;
        }
    }
}

if (!function_exists('hw_import_parse_text')) {
    /**
     * Parse raw pasted text using the TXT parser logic.
     */
    function hw_import_parse_text($text) {
        $tmp = wp_tempnam('hw_paste_');
        if (!$tmp) {
            $r = hw_import_empty_result('paste');
            $r['warnings'][] = __('Could not create a temporary file for parsing.', 'default');
            return $r;
        }
        file_put_contents($tmp, $text);
        $result = hw_import_parse_txt($tmp, 'paste');
        @unlink($tmp);
        return $result;
    }
}

/* ─── TXT / MD parser ─────────────────────────────────────────────── */

if (!function_exists('hw_import_parse_txt')) {
    function hw_import_parse_txt($filepath, $source_type = 'txt') {
        $result = hw_import_empty_result($source_type);
        $raw = file_get_contents($filepath);
        if ($raw === false || trim($raw) === '') {
            $result['warnings'][] = __('The file is empty or could not be read.', 'default');
            return $result;
        }

        $raw = mb_convert_encoding($raw, 'UTF-8', mb_detect_encoding($raw, 'UTF-8,ISO-8859-1,Windows-1252', true) ?: 'UTF-8');
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);

        $chapter_pattern = '/^(?:#{1,3}\s+.+|chapter\s+\d+[.:)!\s].*|part\s+\d+[.:)!\s].*|prologue|epilogue|interlude|afterword|foreword|preface)$/mi';

        preg_match_all($chapter_pattern, $raw, $matches, PREG_OFFSET_CAPTURE);

        if (empty($matches[0])) {
            $wc = hw_import_word_count($raw);
            if ($wc < 50) {
                $result['warnings'][] = __('The file contains very little text and no detectable chapters.', 'default');
                return $result;
            }
            $lines = explode("\n", $raw);
            $first_line = '';
            foreach ($lines as $l) {
                $l = trim($l);
                if ($l !== '') {
                    $first_line = $l;
                    break;
                }
            }
            $title = mb_strlen($first_line) <= 120 ? $first_line : '';
            $result['ok'] = true;
            $result['title'] = sanitize_text_field($title);
            $result['chapters'][] = hw_import_make_chapter(
                $title ?: __('Chapter 1', 'default'),
                nl2br(esc_html($raw)),
                1,
                true,
                __('No chapter headings detected — entire file imported as one chapter.', 'default')
            );
            $result['word_count'] = $wc;
            $result['warnings'][] = __('No chapter headings were detected. The entire file was imported as a single chapter. You can split it manually.', 'default');
            return $result;
        }

        $splits = [];
        foreach ($matches[0] as $m) {
            $splits[] = ['title' => trim($m[0], "# \t"), 'offset' => $m[1]];
        }

        $preamble = trim(substr($raw, 0, $splits[0]['offset']));
        if (mb_strlen($preamble) > 20) {
            $preamble_lines = explode("\n", $preamble);
            $title_candidate = trim($preamble_lines[0]);
            if (mb_strlen($title_candidate) <= 120 && mb_strlen($title_candidate) > 0) {
                $result['title'] = sanitize_text_field($title_candidate);
            }
            if (count($preamble_lines) > 2) {
                $desc_lines = array_slice($preamble_lines, 1);
                $desc = trim(implode(' ', $desc_lines));
                if (mb_strlen($desc) > 10) {
                    $result['description'] = sanitize_textarea_field(mb_substr($desc, 0, 2000));
                }
            }
        }

        $total_wc = 0;
        for ($i = 0, $len = count($splits); $i < $len; $i++) {
            $start = $splits[$i]['offset'];
            $heading_end = $start + strlen($matches[0][$i][0]);
            $end = ($i + 1 < $len) ? $splits[$i + 1]['offset'] : strlen($raw);
            $body = trim(substr($raw, $heading_end, $end - $heading_end));

            $needs_review = false;
            $review_reason = '';
            $wc = hw_import_word_count($body);
            if ($wc < 10) {
                $needs_review = true;
                $review_reason = __('Very short chapter — may be a section break or formatting artifact.', 'default');
            }

            $html_body = nl2br(esc_html($body));
            $ch = hw_import_make_chapter($splits[$i]['title'], $html_body, $i + 1, $needs_review, $review_reason);
            $result['chapters'][] = $ch;
            $total_wc += $ch['word_count'];
        }

        $result['ok'] = true;
        $result['word_count'] = $total_wc;

        if (empty($result['title']) && !empty($result['chapters'])) {
            $result['warnings'][] = __('No story title was detected. Please enter one during review.', 'default');
        }

        return $result;
    }
}

/* ─── DOCX parser ─────────────────────────────────────────────────── */

if (!function_exists('hw_import_parse_docx')) {
    function hw_import_parse_docx($filepath) {
        $result = hw_import_empty_result('docx');

        if (!class_exists('ZipArchive')) {
            $result['warnings'][] = __('The server does not support ZIP processing. DOCX import is unavailable.', 'default');
            return $result;
        }

        $zip = new ZipArchive();
        $open = $zip->open($filepath);
        if ($open !== true) {
            $result['warnings'][] = __('Could not open the DOCX file. It may be corrupted or not a valid document.', 'default');
            return $result;
        }

        $doc_xml = $zip->getFromName('word/document.xml');
        if ($doc_xml === false) {
            $zip->close();
            $result['warnings'][] = __('The DOCX file does not contain expected document content.', 'default');
            return $result;
        }

        $title_from_props = '';
        $desc_from_props = '';
        $core_xml = $zip->getFromName('docProps/core.xml');
        if ($core_xml !== false) {
            libxml_use_internal_errors(true);
            $core_dom = new DOMDocument();
            $core_dom->loadXML($core_xml);
            $titles = $core_dom->getElementsByTagNameNS('http://purl.org/dc/elements/1.1/', 'title');
            if ($titles->length > 0) {
                $title_from_props = trim($titles->item(0)->textContent);
            }
            $descs = $core_dom->getElementsByTagNameNS('http://purl.org/dc/elements/1.1/', 'description');
            if ($descs->length > 0) {
                $desc_from_props = trim($descs->item(0)->textContent);
            }
            $creators = $core_dom->getElementsByTagNameNS('http://purl.org/dc/elements/1.1/', 'creator');
            if ($creators->length > 0) {
                $result['author'] = sanitize_text_field(trim($creators->item(0)->textContent));
            }
            libxml_clear_errors();
        }

        $zip->close();

        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadXML($doc_xml);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $paragraphs = $xpath->query('//w:body/w:p');
        if ($paragraphs->length === 0) {
            $result['warnings'][] = __('No readable paragraphs found in the document.', 'default');
            return $result;
        }

        $blocks = [];
        foreach ($paragraphs as $p) {
            $style_nodes = $xpath->query('.//w:pPr/w:pStyle/@w:val', $p);
            $style = $style_nodes->length > 0 ? $style_nodes->item(0)->nodeValue : '';

            $bold_all = false;
            $rpr_nodes = $xpath->query('.//w:pPr/w:rPr/w:b', $p);
            if ($rpr_nodes->length > 0) {
                $bold_all = true;
            }

            $runs = $xpath->query('.//w:r', $p);
            $text_parts = [];
            foreach ($runs as $r) {
                $t_nodes = $xpath->query('.//w:t', $r);
                $run_text = '';
                foreach ($t_nodes as $t) {
                    $run_text .= $t->textContent;
                }
                if ($run_text === '') {
                    continue;
                }

                $is_bold = $bold_all;
                $is_italic = false;
                $rPr = $xpath->query('.//w:rPr', $r);
                if ($rPr->length > 0) {
                    if ($xpath->query('.//w:b', $rPr->item(0))->length > 0) {
                        $is_bold = true;
                    }
                    if ($xpath->query('.//w:i', $rPr->item(0))->length > 0) {
                        $is_italic = true;
                    }
                }

                $escaped = esc_html($run_text);
                if ($is_bold && $is_italic) {
                    $escaped = '<strong><em>' . $escaped . '</em></strong>';
                } elseif ($is_bold) {
                    $escaped = '<strong>' . $escaped . '</strong>';
                } elseif ($is_italic) {
                    $escaped = '<em>' . $escaped . '</em>';
                }
                $text_parts[] = $escaped;
            }

            $full_text = implode('', $text_parts);
            if (trim(wp_strip_all_tags($full_text)) === '') {
                continue;
            }

            $is_heading = preg_match('/^Heading[1-3]$/i', $style)
                || preg_match('/^Title$/i', $style)
                || preg_match('/^Subtitle$/i', $style);

            if (!$is_heading) {
                $plain = trim(wp_strip_all_tags($full_text));
                if (preg_match('/^(chapter\s+\d+|part\s+\d+|prologue|epilogue|interlude|afterword|foreword|preface)/i', $plain)) {
                    $is_heading = true;
                }
            }

            $blocks[] = [
                'html'       => $full_text,
                'is_heading' => $is_heading,
                'style'      => $style,
            ];
        }

        if (empty($blocks)) {
            $result['warnings'][] = __('The document appears to contain no readable text.', 'default');
            return $result;
        }

        $chapters = [];
        $current_title = '';
        $current_body = [];
        $heading_count = 0;

        foreach ($blocks as $block) {
            if ($block['is_heading']) {
                $heading_count++;
                if (!empty($current_body) || $current_title !== '') {
                    $chapters[] = ['title' => $current_title, 'body' => implode("\n", $current_body)];
                }
                $current_title = trim(wp_strip_all_tags($block['html']));
                $current_body = [];
            } else {
                $current_body[] = '<p>' . $block['html'] . '</p>';
            }
        }
        if (!empty($current_body) || $current_title !== '') {
            $chapters[] = ['title' => $current_title, 'body' => implode("\n", $current_body)];
        }

        if ($heading_count === 0 && count($chapters) === 1) {
            $result['ok'] = true;
            $result['title'] = $title_from_props ? sanitize_text_field($title_from_props) : '';
            $result['description'] = $desc_from_props ? sanitize_textarea_field(mb_substr($desc_from_props, 0, 2000)) : '';
            $ch = hw_import_make_chapter(
                $result['title'] ?: __('Chapter 1', 'default'),
                $chapters[0]['body'],
                1,
                true,
                __('No chapter headings detected — entire document imported as one chapter.', 'default')
            );
            $result['chapters'][] = $ch;
            $result['word_count'] = $ch['word_count'];
            $result['warnings'][] = __('No chapter headings were detected. The entire document was imported as a single chapter.', 'default');
            return $result;
        }

        $result['ok'] = true;
        $result['title'] = $title_from_props ? sanitize_text_field($title_from_props) : '';
        $result['description'] = $desc_from_props ? sanitize_textarea_field(mb_substr($desc_from_props, 0, 2000)) : '';

        $total_wc = 0;
        $order = 1;
        foreach ($chapters as $ch_raw) {
            if (trim($ch_raw['title']) === '' && trim(wp_strip_all_tags($ch_raw['body'])) === '') {
                continue;
            }
            $needs_review = false;
            $review_reason = '';
            $wc = hw_import_word_count($ch_raw['body']);
            if ($wc < 10) {
                $needs_review = true;
                $review_reason = __('Very short chapter — may be a section break or formatting artifact.', 'default');
            }
            if (trim($ch_raw['title']) === '') {
                $needs_review = true;
                $review_reason = __('No chapter title detected.', 'default');
            }
            $result['chapters'][] = hw_import_make_chapter(
                $ch_raw['title'] ?: sprintf(__('Chapter %d', 'default'), $order),
                $ch_raw['body'],
                $order,
                $needs_review,
                $review_reason
            );
            $total_wc += $wc;
            $order++;
        }

        $result['word_count'] = $total_wc;
        if (empty($result['title'])) {
            $result['warnings'][] = __('No story title was detected. Please enter one during review.', 'default');
        }

        return $result;
    }
}

/* ─── EPUB parser ─────────────────────────────────────────────────── */

if (!function_exists('hw_import_parse_epub')) {
    function hw_import_parse_epub($filepath) {
        $result = hw_import_empty_result('epub');

        if (!class_exists('ZipArchive')) {
            $result['warnings'][] = __('The server does not support ZIP processing. EPUB import is unavailable.', 'default');
            return $result;
        }

        $zip = new ZipArchive();
        if ($zip->open($filepath) !== true) {
            $result['warnings'][] = __('Could not open the EPUB file. It may be corrupted.', 'default');
            return $result;
        }

        $container_xml = $zip->getFromName('META-INF/container.xml');
        if ($container_xml === false) {
            $zip->close();
            $result['warnings'][] = __('Invalid EPUB: missing container.xml.', 'default');
            return $result;
        }

        libxml_use_internal_errors(true);
        $container_dom = new DOMDocument();
        $container_dom->loadXML($container_xml);

        $rootfiles = $container_dom->getElementsByTagNameNS('urn:oasis:names:tc:opendocument:xmlns:container', 'rootfile');
        if ($rootfiles->length === 0) {
            $zip->close();
            $result['warnings'][] = __('Invalid EPUB: no rootfile found.', 'default');
            libxml_clear_errors();
            return $result;
        }

        $opf_path = $rootfiles->item(0)->getAttribute('full-path');
        $opf_dir = dirname($opf_path);
        if ($opf_dir === '.') {
            $opf_dir = '';
        }

        $opf_xml = $zip->getFromName($opf_path);
        if ($opf_xml === false) {
            $zip->close();
            $result['warnings'][] = __('Invalid EPUB: could not read OPF file.', 'default');
            libxml_clear_errors();
            return $result;
        }

        $opf_dom = new DOMDocument();
        $opf_dom->loadXML($opf_xml);
        $opf_xpath = new DOMXPath($opf_dom);
        $opf_xpath->registerNamespace('opf', 'http://www.idpf.org/2007/opf');
        $opf_xpath->registerNamespace('dc', 'http://purl.org/dc/elements/1.1/');

        $title_nodes = $opf_xpath->query('//dc:title');
        if ($title_nodes->length > 0) {
            $result['title'] = sanitize_text_field(trim($title_nodes->item(0)->textContent));
        }
        $creator_nodes = $opf_xpath->query('//dc:creator');
        if ($creator_nodes->length > 0) {
            $result['author'] = sanitize_text_field(trim($creator_nodes->item(0)->textContent));
        }
        $desc_nodes = $opf_xpath->query('//dc:description');
        if ($desc_nodes->length > 0) {
            $result['description'] = sanitize_textarea_field(mb_substr(trim($desc_nodes->item(0)->textContent), 0, 2000));
        }

        $spine_items = $opf_xpath->query('//opf:spine/opf:itemref/@idref');
        $manifest_items = [];
        $manifest_nodes = $opf_xpath->query('//opf:manifest/opf:item');
        foreach ($manifest_nodes as $item) {
            $manifest_items[$item->getAttribute('id')] = [
                'href'       => $item->getAttribute('href'),
                'media-type' => $item->getAttribute('media-type'),
            ];
        }

        $content_docs = [];
        foreach ($spine_items as $idref_attr) {
            $id = $idref_attr->nodeValue;
            if (isset($manifest_items[$id]) && strpos($manifest_items[$id]['media-type'], 'html') !== false) {
                $content_docs[] = $manifest_items[$id]['href'];
            }
        }

        if (empty($content_docs)) {
            $zip->close();
            $result['warnings'][] = __('No readable content documents found in this EPUB.', 'default');
            libxml_clear_errors();
            return $result;
        }

        $total_wc = 0;
        $order = 1;
        foreach ($content_docs as $href) {
            $entry_path = $opf_dir ? ($opf_dir . '/' . $href) : $href;

            if (strpos($entry_path, '..') !== false) {
                $result['warnings'][] = sprintf(__('Skipped suspicious path: %s', 'default'), esc_html($entry_path));
                continue;
            }

            $xhtml = $zip->getFromName($entry_path);
            if ($xhtml === false) {
                $xhtml = $zip->getFromName(urldecode($entry_path));
            }
            if ($xhtml === false) {
                $result['warnings'][] = sprintf(__('Could not read content file: %s', 'default'), esc_html(basename($href)));
                continue;
            }

            $ch_dom = new DOMDocument();
            @$ch_dom->loadHTML('<?xml encoding="UTF-8">' . $xhtml, LIBXML_NOERROR | LIBXML_NOWARNING);
            $body_nodes = $ch_dom->getElementsByTagName('body');
            if ($body_nodes->length === 0) {
                continue;
            }

            $body_html = '';
            $body_el = $body_nodes->item(0);
            foreach ($body_el->childNodes as $child) {
                $body_html .= $ch_dom->saveHTML($child);
            }

            $body_html = hw_import_sanitize_html($body_html);
            $plain = trim(wp_strip_all_tags($body_html));
            if (mb_strlen($plain) < 5) {
                continue;
            }

            $ch_title = '';
            foreach (['h1', 'h2', 'h3'] as $htag) {
                $headings = $ch_dom->getElementsByTagName($htag);
                if ($headings->length > 0) {
                    $ch_title = trim($headings->item(0)->textContent);
                    break;
                }
            }

            $needs_review = false;
            $review_reason = '';
            $wc = hw_import_word_count($body_html);
            if ($wc < 10) {
                $needs_review = true;
                $review_reason = __('Very short section — may be a title page, table of contents, or formatting artifact.', 'default');
            }
            if ($ch_title === '') {
                $ch_title = sprintf(__('Chapter %d', 'default'), $order);
                $needs_review = true;
                $review_reason = $review_reason ?: __('No chapter title detected.', 'default');
            }

            $result['chapters'][] = hw_import_make_chapter($ch_title, $body_html, $order, $needs_review, $review_reason);
            $total_wc += $wc;
            $order++;
        }

        $zip->close();
        libxml_clear_errors();

        if (empty($result['chapters'])) {
            $result['warnings'][] = __('No chapters could be extracted from this EPUB.', 'default');
            return $result;
        }

        $result['ok'] = true;
        $result['word_count'] = $total_wc;

        if (empty($result['title'])) {
            $result['warnings'][] = __('No story title was detected. Please enter one during review.', 'default');
        }

        return $result;
    }
}
