<?php
/**
 * Split module from HearthWriteImportParsers.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ─── ODT (LibreOffice / OpenDocument) parser ─────────────────────── */

if (!function_exists('hw_import_parse_odt')) {
    /**
     * Parse OpenDocument Text (.odt) manuscripts (LibreOffice Writer, Google Docs ODT).
     * @param mixed $filepath
     * @return mixed
     */
    function hw_import_parse_odt($filepath) {
        $result = hw_import_empty_result('odt');
        if (!class_exists('ZipArchive')) {
            $result['warnings'][] = __('ZIP support is unavailable for ODT import.', 'default');
            return $result;
        }
        $zip = new ZipArchive();
        if ($zip->open($filepath) !== true) {
            $result['warnings'][] = __('Could not open the ODT file.', 'default');
            return $result;
        }
        $content_xml = $zip->getFromName('content.xml');
        $meta_xml = $zip->getFromName('meta.xml');
        $zip->close();

        if ($content_xml === false || trim($content_xml) === '') {
            $result['warnings'][] = __('The ODT file does not contain readable content.xml.', 'default');
            return $result;
        }

        libxml_use_internal_errors(true);
        if (is_string($meta_xml) && $meta_xml !== '') {
            $mdom = new DOMDocument();
            if (@$mdom->loadXML($meta_xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                $t = $mdom->getElementsByTagNameNS('http://purl.org/dc/elements/1.1/', 'title')->item(0);
                if ($t) {
                    $result['title'] = sanitize_text_field(trim($t->textContent));
                }
                $c = $mdom->getElementsByTagNameNS('http://purl.org/dc/elements/1.1/', 'creator')->item(0);
                if ($c) {
                    $result['author'] = sanitize_text_field(trim($c->textContent));
                }
                $d = $mdom->getElementsByTagNameNS('http://purl.org/dc/elements/1.1/', 'description')->item(0);
                if ($d) {
                    $result['description'] = sanitize_textarea_field(mb_substr(trim($d->textContent), 0, 2000));
                }
            }
        }

        $dom = new DOMDocument();
        $loaded = @$dom->loadXML($content_xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        if (!$loaded) {
            $result['warnings'][] = __('Could not parse ODT XML content.', 'default');
            return $result;
        }

        $xp = new DOMXPath($dom);
        $xp->registerNamespace('office', 'urn:oasis:names:tc:opendocument:xmlns:office:1.0');
        $xp->registerNamespace('text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0');
        $xp->registerNamespace('style', 'urn:oasis:names:tc:opendocument:xmlns:style:1.0');
        $xp->registerNamespace('fo', 'urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0');

        $bold_styles = [];
        $italic_styles = [];
        foreach ($xp->query('//style:style') as $st) {
            if (!($st instanceof DOMElement)) {
                continue;
            }
            $name = $st->getAttributeNS('urn:oasis:names:tc:opendocument:xmlns:style:1.0', 'name');
            $tp = $xp->query('./style:text-properties', $st)->item(0);
            if ($tp instanceof DOMElement) {
                $fw = strtolower($tp->getAttributeNS('urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0', 'font-weight'));
                $fs = strtolower($tp->getAttributeNS('urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0', 'font-style'));
                if ($fw === 'bold' || (is_numeric($fw) && (int) $fw >= 600)) {
                    $bold_styles[$name] = true;
                }
                if ($fs === 'italic' || $fs === 'oblique') {
                    $italic_styles[$name] = true;
                }
            }
        }

        $render_inline = static function (DOMNode $node) use (&$render_inline, $bold_styles, $italic_styles): string {
            $out = '';
            foreach ($node->childNodes as $ch) {
                if ($ch->nodeType === XML_TEXT_NODE) {
                    $out .= esc_html($ch->nodeValue);
                } elseif ($ch instanceof DOMElement) {
                    $local = $ch->localName;
                    if ($local === 'line-break') {
                        $out .= '<br>';
                    } elseif ($local === 'tab') {
                        $out .= ' ';
                    } elseif ($local === 's') {
                        $cnt = max(1, (int) $ch->getAttributeNS('urn:oasis:names:tc:opendocument:xmlns:text:1.0', 'c'));
                        $out .= str_repeat(' ', min(8, $cnt));
                    } elseif ($local === 'span') {
                        $sn = $ch->getAttributeNS('urn:oasis:names:tc:opendocument:xmlns:text:1.0', 'style-name');
                        $inner = $render_inline($ch);
                        if ($inner === '') {
                            continue;
                        }
                        $b = isset($bold_styles[$sn]);
                        $i = isset($italic_styles[$sn]);
                        if ($b && $i) {
                            $out .= '<strong><em>' . $inner . '</em></strong>';
                        } elseif ($b) {
                            $out .= '<strong>' . $inner . '</strong>';
                        } elseif ($i) {
                            $out .= '<em>' . $inner . '</em>';
                        } else {
                            $out .= $inner;
                        }
                    } else {
                        $out .= $render_inline($ch);
                    }
                }
            }
            return $out;
        };

        $text_root = $xp->query('//office:body/office:text')->item(0);
        if (!$text_root) {
            $result['warnings'][] = __('No readable text body found in ODT file.', 'default');
            return $result;
        }

        $sections = [];
        $cur_title = '';
        $cur_body = [];
        foreach ($text_root->childNodes as $el) {
            if (!($el instanceof DOMElement)) {
                continue;
            }
            $local = $el->localName;
            if ($local !== 'h' && $local !== 'p') {
                continue;
            }
            $html = $render_inline($el);
            $plain = trim(wp_strip_all_tags($html));
            if ($plain === '') {
                continue;
            }
            $is_heading = ($local === 'h')
                || (bool) preg_match('/^(?:chapter\s+(?:\d+|[IVXLCDM]+|one|two|three|four|five|six|seven|eight|nine|ten)|ch\.?\s*\d+|part\s+\d+|prologue|epilogue|interlude)\b/i', $plain);
            if ($is_heading) {
                if (!empty($cur_body) || $cur_title !== '') {
                    $sections[] = ['title' => $cur_title, 'body' => implode("\n", $cur_body)];
                }
                $cur_title = $plain;
                $cur_body = [];
                continue;
            }
            if (preg_match('/^(?:\*{3,}|\*\s+\*\s+\*|-{3,}|_{3,})$/', $plain)) {
                $cur_body[] = '<hr>';
            } else {
                $cur_body[] = '<p>' . $html . '</p>';
            }
        }
        if (!empty($cur_body) || $cur_title !== '') {
            $sections[] = ['title' => $cur_title, 'body' => implode("\n", $cur_body)];
        }

        $order = 1;
        $total_wc = 0;
        foreach ($sections as $sec) {
            $wc = hw_import_word_count($sec['body']);
            if ($wc === 0) {
                if ($result['title'] === '' && $sec['title'] !== '') {
                    $result['title'] = sanitize_text_field($sec['title']);
                }
                continue;
            }
            $t = $sec['title'] !== '' ? $sec['title'] : sprintf(__('Chapter %d', 'default'), $order);
            $result['chapters'][] = hw_import_make_chapter($t, $sec['body'], $order, $wc < 10, $wc < 10 ? __('Very short chapter', 'default') : '');
            $total_wc += $wc;
            $order++;
        }

        if (empty($result['chapters'])) {
            $result['warnings'][] = __('No chapters could be extracted from this ODT file.', 'default');
            return $result;
        }
        $result['ok'] = true;
        $result['word_count'] = $total_wc;
        return $result;
    }
}

/* ─── RTF (Scrivener / Rich Text Format) parser ───────────────────── */

if (!function_exists('hw_import_rtf_to_plain')) {
    /**
     * Convert RTF bytes into clean UTF-8 plain text (preserving paragraphs,
     * Unicode \uN characters, and Windows-1252 \'hh punctuation).
     * @param mixed $rtf
     * @return mixed
     */
    function hw_import_rtf_to_plain($rtf) {
        $rtf = str_replace(["\r\n", "\r"], "\n", (string) $rtf);
        // Strip non-body header/destination groups recursively (fonttbl, colortbl, stylesheet, info, \*).
        $skip_groups = ['fonttbl', 'colortbl', 'stylesheet', 'info', 'pict', 'object', 'header', 'footer', 'headerl', 'headerr', 'footerl', 'footerr', 'footnote'];
        $len = strlen($rtf);
        $out = '';
        $stack = [];
        $skip_depth = 0;

        for ($i = 0; $i < $len; $i++) {
            $ch = $rtf[$i];
            if ($ch === '{') {
                $stack[] = $skip_depth;
                if ($skip_depth > 0) {
                    $skip_depth++;
                    continue;
                }
                // Check if this group starts with \* or a known metadata destination.
                $ahead = substr($rtf, $i + 1, 24);
                if (str_starts_with($ahead, '\\*')) {
                    $skip_depth = 1;
                } elseif (preg_match('/^\\\\([a-z]+)/i', $ahead, $gm) && in_array(strtolower($gm[1]), $skip_groups, true)) {
                    $skip_depth = 1;
                }
                continue;
            }
            if ($ch === '}') {
                $prev = array_pop($stack);
                $skip_depth = is_int($prev) ? $prev : 0;
                continue;
            }
            if ($skip_depth > 0) {
                continue;
            }
            if ($ch === '\\') {
                if ($i + 1 >= $len) {
                    break;
                }
                $next = $rtf[$i + 1];
                if ($next === '\\' || $next === '{' || $next === '}') {
                    $out .= $next;
                    $i++;
                    continue;
                }
                if ($next === '~') {
                    $out .= ' ';
                    $i++;
                    continue;
                }
                if ($next === "'" && $i + 3 < $len) {
                    $hex = substr($rtf, $i + 2, 2);
                    if (ctype_xdigit($hex)) {
                        $out .= mb_convert_encoding(chr(hexdec($hex)), 'UTF-8', 'Windows-1252');
                        $i += 3;
                        continue;
                    }
                }
                if (preg_match('/\\\\u(-?\d+)\??/A', $rtf, $um, 0, $i)) {
                    $code = (int) $um[1];
                    if ($code < 0) {
                        $code += 65536;
                    }
                    $out .= mb_chr($code, 'UTF-8');
                    $i += strlen($um[0]) - 1;
                    continue;
                }
                if (preg_match('/\\\\([a-z]+)(-?\d*) ?/Ai', $rtf, $cm, 0, $i)) {
                    $word = strtolower($cm[1]);
                    if ($word === 'par' || $word === 'page') {
                        $out .= "\n\n";
                    } elseif ($word === 'line') {
                        $out .= "\n";
                    } elseif ($word === 'tab') {
                        $out .= ' ';
                    } elseif ($word === 'emdash') {
                        $out .= '—';
                    } elseif ($word === 'endash') {
                        $out .= '–';
                    } elseif ($word === 'lquote') {
                        $out .= '‘';
                    } elseif ($word === 'rquote') {
                        $out .= '’';
                    } elseif ($word === 'ldblquote') {
                        $out .= '“';
                    } elseif ($word === 'rdblquote') {
                        $out .= '”';
                    }
                    $i += strlen($cm[0]) - 1;
                    continue;
                }
                continue;
            }
            if ($ch === "\n") {
                continue;
            }
            $out .= $ch;
        }
        return trim(preg_replace("/\n{3,}/", "\n\n", $out));
    }
}

if (!function_exists('hw_import_parse_rtf')) {
    /**
     * Parse Rich Text Format (.rtf) manuscripts (Scrivener default export, WordPad, Pages).
     * @param mixed $filepath
     * @return mixed
     */
    function hw_import_parse_rtf($filepath) {
        $raw = @file_get_contents($filepath);
        if ($raw === false || trim($raw) === '' || stripos(ltrim($raw), '{\\rtf') !== 0) {
            $r = hw_import_empty_result('rtf');
            $r['warnings'][] = __('The file is not a valid RTF document.', 'default');
            return $r;
        }
        $plain = hw_import_rtf_to_plain($raw);
        $parsed = hw_import_parse_text($plain);
        $parsed['source_type'] = 'rtf';
        return $parsed;
    }
}


