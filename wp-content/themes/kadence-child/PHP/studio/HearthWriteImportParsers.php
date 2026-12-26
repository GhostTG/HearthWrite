<?php
/**
 * HearthWrite Story Import — Parser infrastructure.
 *
 * Provider-pattern parsers that normalize uploaded documents / URL adapters
 * into a common HearthWrite story structure.  Each parser returns an array:
 *
 *   [
 *     'ok'       => bool,
 *     'title'    => string,
 *     'author'   => string,               // source display name (not WP author)
 *     'description' => string,
 *     'cover'    => string|null,          // URL or data-uri
 *     'cover_url'=> string,               // remote cover candidate (URL import)
 *     'tags'     => list<string>,
 *     'genres'   => list<string>,
 *     'status'   => string,               // ongoing|complete|hiatus|''
 *     'chapters' => [
 *         [ 'title' => string, 'content' => string, 'order' => int,
 *           'word_count' => int, 'needs_review' => bool, 'review_reason' => string,
 *           'source_url' => string, 'source_id' => string, 'body_fetched' => bool ],
 *         ...
 *     ],
 *     'word_count'    => int,
 *     'warnings'      => [ string, ... ],
 *     'source_type'   => string,          // txt|docx|epub|md|paste|url|url_generic|royalroad|scribblehub
 *     'parser_version'=> string,
 *     'quality_tier'  => string,          // certified|best_effort|''
 *     'platform'      => string,
 *     'source_url'    => string,
 *     'fetched_at'    => int,
 *     'adapter_version'=> string,
 *     'bodies_pending'=> int,             // chapters still missing body (chunked URL fetch)
 *   ]
 */
if (!defined('ABSPATH')) {
    exit;
}

define('HW_IMPORT_PARSER_VERSION', '1.1.0');
define('HW_IMPORT_MAX_FILE_BYTES', 20 * 1024 * 1024);
if (!defined('HW_IMPORT_CERTIFIED_MIN_WORDS')) {
    define('HW_IMPORT_CERTIFIED_MIN_WORDS', 10);
}
if (!defined('HW_IMPORT_CERTIFIED_MAX_WEAK_RATIO')) {
    define('HW_IMPORT_CERTIFIED_MAX_WEAK_RATIO', 0.25);
}

/* ─── helpers ─────────────────────────────────────────────────────── */

if (!function_exists('hw_import_strip_footnotes')) {
    /**
     * Strip footnotes, endnotes, and inline footnote reference markers from imported HTML/text.
     * @param string $html
     * @return string
     */
    function hw_import_strip_footnotes($html) {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }

        // Remove semantic footnote/endnote containers (EPUB3, Word HTML, Google Docs, Pandoc, etc.).
        $html = preg_replace(
            '#<(aside|section|div|ol|ul|p)\b[^>]*(?:epub:type\s*=\s*["\'][^"\']*(?:footnote|endnote|rearnote)[^"\']*["\']|role\s*=\s*["\'][^"\']*(?:doc-footnote|doc-endnote|doc-endnotes)[^"\']*["\']|(?:class|id)\s*=\s*["\'][^"\']*(?:footnotes?|endnotes?|fn-list|ftn\d+)[^"\']*["\'])[^>]*>.*?</\1>#is',
            '',
            $html
        );

        // Remove inline footnote reference anchors and superscripts.
        $html = preg_replace(
            '#<sup\b[^>]*>\s*<a\b[^>]*>.*?</a>\s*</sup>#is',
            '',
            $html
        );
        $html = preg_replace(
            '~<a\b[^>]*(?:epub:type\s*=\s*["\'][^"\']*noteref[^"\']*["\']|role\s*=\s*["\'][^"\']*doc-noteref[^"\']*["\']|(?:class|id)\s*=\s*["\'][^"\']*(?:footnote|endnote|fnref|ftnref)[^"\']*["\']|href\s*=\s*["\']#(?:fn|ftn|endnote|footnote)[^"\']*["\'])[^>]*>.*?</a>~is',
            '',
            $html
        );
        $html = preg_replace(
            '#<sup\b[^>]*(?:class|id)\s*=\s*["\'][^"\']*(?:footnote|endnote|fnref|ftnref)[^"\']*["\'][^>]*>.*?</sup>#is',
            '',
            $html
        );
        // Remove bare numeric / bracketed / dagger superscript footnote callouts like <sup>1</sup>, <sup>[2]</sup>, <sup>*</sup>.
        $html = preg_replace(
            '#<sup\b[^>]*>\s*(?:\[\s*\d+\s*\]|\d+|[*†‡§]+)\s*</sup>#iu',
            '',
            $html
        );

        // Remove Markdown-style footnote definitions (<p>[^1]: ...</p>) and inline markers ([^1]).
        $html = preg_replace('#<p>\s*\[\^[^\]\s]+\]\s*:.*?</p>#is', '', $html);
        $html = preg_replace('/\[\^[^\]\s]+\]/u', '', $html);

        return (string) $html;
    }
}

if (!function_exists('hw_import_sanitize_html')) {
    /**
     * Sanitize imported HTML to the subset HearthWrite chapter content allows.
     */
    function hw_import_sanitize_html($html) {
        $html = hw_import_strip_footnotes($html);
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
            'ok'              => false,
            'title'           => '',
            'author'          => '',
            'description'     => '',
            'cover'           => null,
            'cover_url'       => '',
            'tags'            => [],
            'genres'          => [],
            'status'          => '',
            'chapters'        => [],
            'word_count'      => 0,
            'warnings'        => [],
            'source_type'     => $source_type,
            'parser_version'  => HW_IMPORT_PARSER_VERSION,
            'quality_tier'    => '',
            'platform'        => '',
            'source_url'      => '',
            'fetched_at'      => 0,
            'adapter_version' => '',
            'bodies_pending'  => 0,
        ];
    }
}

if (!function_exists('hw_import_make_chapter')) {
    function hw_import_make_chapter($title, $content, $order, $needs_review = false, $review_reason = '', array $extra = []) {
        $clean = hw_import_sanitize_html($content);
        $body_fetched = array_key_exists('body_fetched', $extra)
            ? (bool) $extra['body_fetched']
            : (trim(wp_strip_all_tags($clean)) !== '');
        return [
            'title'         => sanitize_text_field($title),
            'content'       => $clean,
            'order'         => (int) $order,
            'word_count'    => hw_import_word_count($clean),
            'needs_review'  => (bool) $needs_review,
            'review_reason' => sanitize_text_field($review_reason),
            'source_url'    => esc_url_raw((string) ($extra['source_url'] ?? '')),
            'source_id'     => sanitize_text_field((string) ($extra['source_id'] ?? '')),
            'body_fetched'  => $body_fetched,
        ];
    }
}

if (!function_exists('hw_import_validate_result')) {
    /**
     * Validate a normalized import result.
     *
     * @param array<string,mixed> $parsed
     * @param string              $strictness certified|best_effort
     * @return array{ok:bool,parsed:array<string,mixed>,errors:list<string>}
     */
    function hw_import_validate_result(array $parsed, $strictness = 'certified') {
        $strictness = $strictness === 'best_effort' ? 'best_effort' : 'certified';
        $errors = [];
        $warnings = isset($parsed['warnings']) && is_array($parsed['warnings']) ? $parsed['warnings'] : [];
        $chapters = isset($parsed['chapters']) && is_array($parsed['chapters']) ? $parsed['chapters'] : [];
        $title = trim((string) ($parsed['title'] ?? ''));
        $min_words = (int) HW_IMPORT_CERTIFIED_MIN_WORDS;

        if ($title === '') {
            if ($strictness === 'certified') {
                $errors[] = __('Story title is required.', 'default');
            } else {
                $warnings[] = __('No story title detected — please add one during review.', 'default');
                $parsed['title'] = __('Untitled import', 'default');
            }
        }

        if (!$chapters) {
            $errors[] = __('No chapters were detected.', 'default');
        }

        $weak = 0;
        $with_content = 0;
        $pending = 0;
        foreach ($chapters as $i => $ch) {
            if (!is_array($ch)) {
                continue;
            }
            $ch_title = trim((string) ($ch['title'] ?? ''));
            $wc = (int) ($ch['word_count'] ?? 0);
            $fetched = !empty($ch['body_fetched']) || $wc > 0;
            if (!$fetched) {
                $pending++;
            }
            if ($ch_title === '') {
                $chapters[$i]['title'] = sprintf(__('Chapter %d', 'default'), $i + 1);
                $chapters[$i]['needs_review'] = true;
                $chapters[$i]['review_reason'] = __('Missing chapter title', 'default');
                if ($strictness === 'certified') {
                    $weak++;
                }
            }
            if ($fetched && $wc < $min_words) {
                $chapters[$i]['needs_review'] = true;
                if (empty($chapters[$i]['review_reason'])) {
                    $chapters[$i]['review_reason'] = __('Chapter body is very short', 'default');
                }
                $weak++;
            }
            if ($fetched && $wc >= $min_words) {
                $with_content++;
            }
        }

        $parsed['chapters'] = array_values($chapters);
        $parsed['bodies_pending'] = $pending;
        $total = count($parsed['chapters']);
        $word_total = 0;
        foreach ($parsed['chapters'] as $ch) {
            $word_total += (int) ($ch['word_count'] ?? 0);
        }
        $parsed['word_count'] = $word_total;

        if ($strictness === 'certified') {
            if ($pending > 0 && $with_content === 0 && $total > 0) {
                // TOC-only sessions are allowed; bodies filled via chunk fetch.
            } elseif ($total > 0 && $with_content > 0) {
                $ratio = $weak / max(1, $with_content);
                if ($ratio > (float) HW_IMPORT_CERTIFIED_MAX_WEAK_RATIO) {
                    $errors[] = __('Too many chapters failed content quality checks.', 'default');
                }
            }
            if (trim((string) ($parsed['description'] ?? '')) === '') {
                $warnings[] = __('No synopsis detected — consider adding one during review.', 'default');
            }
        } else {
            if ($with_content < 1 && $pending < 1) {
                $errors[] = __('Could not extract any chapter content.', 'default');
            } else {
                $existing_tier = sanitize_key((string) ($parsed['quality_tier'] ?? ''));
                if ($existing_tier === 'supported') {
                    $warnings[] = __('Supported URL import — please verify every chapter before publishing.', 'default');
                } elseif ($existing_tier === 'assisted') {
                    $warnings[] = __('Assisted import — export or paste may be required for full text.', 'default');
                } else {
                    $warnings[] = __('Best-effort URL import — please verify every chapter before publishing.', 'default');
                    $parsed['quality_tier'] = 'best_effort';
                }
            }
            if (!in_array(sanitize_key((string) ($parsed['quality_tier'] ?? '')), ['supported', 'assisted'], true)) {
                $parsed['quality_tier'] = 'best_effort';
            }
            foreach ($parsed['chapters'] as $i => $ch) {
                $parsed['chapters'][$i]['needs_review'] = true;
                if (empty($parsed['chapters'][$i]['review_reason'])) {
                    $tier_reason = sanitize_key((string) ($parsed['quality_tier'] ?? 'best_effort'));
                    if ($tier_reason === 'supported') {
                        $parsed['chapters'][$i]['review_reason'] = __('Supported import', 'default');
                    } elseif ($tier_reason === 'assisted') {
                        $parsed['chapters'][$i]['review_reason'] = __('Assisted import', 'default');
                    } else {
                        $parsed['chapters'][$i]['review_reason'] = __('Best-effort import', 'default');
                    }
                }
            }
        }

        $parsed['warnings'] = array_values(array_unique(array_filter(array_map('strval', $warnings))));
        $ok = empty($errors) && $total > 0;
        $parsed['ok'] = $ok;

        return [
            'ok' => $ok,
            'parsed' => $parsed,
            'errors' => $errors,
        ];
    }
}

if (!function_exists('hw_import_clean_heading_title')) {
    /**
     * Normalize a detected heading into a readable chapter title.
     */
    function hw_import_clean_heading_title($raw) {
        $title = trim((string) $raw);
        $title = preg_replace('/^#{1,6}\s+/', '', $title);
        $title = trim($title, " \t\n\r\0\x0B\"'“”");
        $title = preg_replace('/\s+/', ' ', $title);
        return sanitize_text_field($title);
    }
}

if (!function_exists('hw_import_is_subtitle_line')) {
    /**
     * Short standalone line after a chapter heading — treat as title continuation.
     * Must stay strict so opening body sentences are not absorbed into the title.
     */
    function hw_import_is_subtitle_line($line) {
        $line = trim((string) $line);
        if ($line === '' || mb_strlen($line) > 70 || mb_strlen($line) < 2) {
            return false;
        }
        if (preg_match('/^(chapter|ch\.?|part|act|book|volume|vol\.?|scene|episode|prologue|epilogue)\b/i', $line)) {
            return false;
        }
        if (preg_match('/^(?:\*{3,}|\* \* \*|-{3,}|_{3,}|={3,}|end of chapter\b|fin\b)/i', $line)) {
            return false;
        }
        // Body prose heuristics.
        if (preg_match('/[.!?]["\')\]]*$/u', $line)) {
            return false;
        }
        if (preg_match('/\.\s+[A-Za-z]/', $line)) {
            return false;
        }
        if (substr_count($line, ' ') > 8) {
            return false;
        }
        // Prefer title-case / short labels over sentence openings.
        $words = preg_split('/\s+/', $line) ?: [];
        if (count($words) >= 2) {
            $lower_starts = 0;
            foreach ($words as $w) {
                if ($w !== '' && preg_match('/^[a-z]/', $w)) {
                    $lower_starts++;
                }
            }
            // "The Quiet Road" ok; "Three days later the road" not.
            if ($lower_starts >= 2) {
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('hw_import_text_to_html')) {
    /**
     * Convert plain text / Markdown chapter body into clean semantic HTML:
     * - Wraps blank-line-separated paragraphs in <p>...</p>
     * - Turns standalone scene breaks (***, * * *, ---, ___) into <hr>
     * - Converts inline Markdown (**bold**, *italic*, ~~strike~~) safely after escaping
     * @param mixed $body
     * @param mixed $is_markdown
     * @return mixed
     */
    function hw_import_text_to_html($body, $is_markdown = true) {
        $body = str_replace(["\r\n", "\r"], "\n", trim((string) $body));
        if ($body === '') {
            return '';
        }
        $blocks = preg_split("/\n{2,}/", $body) ?: [$body];
        $out = [];
        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }
            if (preg_match('/^(?:\*{3,}|\*\s+\*\s+\*|-{3,}|_{3,}|={3,}|—{2,}|–{2,})$/u', $block)) {
                $out[] = '<hr>';
                continue;
            }
            $escaped = esc_html($block);
            if ($is_markdown) {
                $escaped = preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/s', '<strong>$1</strong>', $escaped);
                $escaped = preg_replace('/(?<!\w)__(?=\S)(.+?)(?<=\S)__(?!\w)/s', '<strong>$1</strong>', $escaped);
                $escaped = preg_replace('/(?<!\*)\*(?=\S)(.+?)(?<=\S)\*(?!\*)/s', '<em>$1</em>', $escaped);
                $escaped = preg_replace('/(?<!\w)_(?=\S)([^_\n]+?)(?<=\S)_(?!\w)/', '<em>$1</em>', $escaped);
                $escaped = preg_replace('/~~(?=\S)(.+?)(?<=\S)~~/s', '<s>$1</s>', $escaped);
            }
            $escaped = nl2br($escaped, false);
            $out[] = '<p>' . $escaped . '</p>';
        }
        return implode("\n", $out);
    }
}

if (!function_exists('hw_import_split_body_on_end_markers')) {
    /**
     * Split body text on explicit end-of-chapter markers when headings are sparse.
     * When $explicit_only is true (already inside a headed chapter), only split on
     * literal "END OF CHAPTER" markers so fiction scene breaks (*** / ---) stay intact.
     *
     * @return list<string>
     * @param mixed $explicit_only
     */
    function hw_import_split_body_on_end_markers($body, $explicit_only = false) {
        $body = (string) $body;
        if ($body === '') {
            return [''];
        }
        $pattern = $explicit_only
            ? '/\n(?:\s*\n)?end of chapter\.?\s*(?:\n\s*)+/iu'
            : '/\n(?:\s*\n)?(?:\*{3,}|\* \* \*|-{3,}|_{3,}|={3,}|end of chapter\.?|—{2,}|–{2,})\s*(?:\n\s*)+/iu';
        $parts = preg_split($pattern, $body);
        if (!is_array($parts) || count($parts) <= 1) {
            return [trim($body)];
        }
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '') {
                $out[] = $p;
            }
        }
        return $out ?: [trim($body)];
    }
}

if (!function_exists('hw_import_extract_title_and_body')) {
    /**
     * From heading + following text, derive title (optional subtitle line) and body.
     *
     * @return array{title:string,body:string}
     */
    function hw_import_extract_title_and_body($heading, $after) {
        $title = hw_import_clean_heading_title($heading);
        $after = ltrim((string) $after, "\n");
        $lines = preg_split("/\n/", $after);
        if (!is_array($lines)) {
            return ['title' => $title, 'body' => trim($after)];
        }
        // Skip blank lines right after heading.
        $i = 0;
        while ($i < count($lines) && trim($lines[$i]) === '') {
            $i++;
        }
        if ($i < count($lines) && hw_import_is_subtitle_line($lines[$i])) {
            $sub = trim($lines[$i]);
            // Prefer "Chapter 1: Subtitle" when heading is bare "Chapter 1".
            if (preg_match('/^(chapter|part|act|book|scene|episode)\s+[\w]+\s*$/i', $title)
                || preg_match('/^(prologue|epilogue|interlude)\s*$/i', $title)
            ) {
                $title = $title . ': ' . $sub;
            } elseif (!preg_match('/[:\-—–]\s*.+$/u', $title)) {
                $title = $title . ' — ' . $sub;
            }
            $i++;
            while ($i < count($lines) && trim($lines[$i]) === '') {
                $i++;
            }
        }
        $body = trim(implode("\n", array_slice($lines, $i)));
        // Strip trailing end markers from body.
        $body = preg_replace(
            '/\n?(?:\*{3,}|\* \* \*|-{3,}|_{3,}|={3,}|end of chapter\.?|—{2,}|–{2,})\s*$/iu',
            '',
            $body
        );
        $body = trim((string) $body);
        return ['title' => $title, 'body' => $body];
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
            case 'html':
            case 'htm':
                return hw_import_parse_html($filepath);
            case 'odt':
                return hw_import_parse_odt($filepath);
            case 'rtf':
                return hw_import_parse_rtf($filepath);
            default:
                $r = hw_import_empty_result($ext);
                $r['warnings'][] = sprintf(
                    __('Unsupported file type: .%s. Supported formats are DOCX, EPUB, ODT, RTF, HTML, TXT, and MD.', 'default'),
                    esc_html($ext)
                );
                return $r;
        }
    }
}

if (!function_exists('hw_import_temp_file')) {
    /**
     * Create a temporary file for parse staging (WP 7+ has no wp_tempnam()).
     */
    function hw_import_temp_file($prefix = 'hw_import_') {
        $dir = function_exists('get_temp_dir') ? get_temp_dir() : sys_get_temp_dir();
        $file = @tempnam($dir, $prefix);
        return $file ?: false;
    }
}

if (!function_exists('hw_import_parse_text')) {
    /**
     * Parse raw pasted text using the TXT parser logic.
     */
    function hw_import_parse_text($text) {
        $tmp = hw_import_temp_file('hw_paste_');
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

if (!function_exists('hw_import_normalize_encoding')) {
    /**
     * Normalize raw document bytes to UTF-8, handling BOMs and common encodings.
     *
     * - Strips a UTF-8 BOM.
     * - Decodes UTF-16 (LE/BE) via their BOMs.
     * - Otherwise detects among UTF-8, Windows-1252, ISO-8859-1 — preferring
     *   Windows-1252 over ISO-8859-1 so the 0x80–0x9F range is decoded as
     *   punctuation rather than C1 control characters.
     *
     * @param string $raw Raw bytes.
     * @return string UTF-8 text.
     */
    function hw_import_normalize_encoding($raw) {
        $raw = (string) $raw;
        if ($raw === '') {
            return $raw;
        }
        if (substr($raw, 0, 3) === "\xEF\xBB\xBF") {
            return substr($raw, 3);
        }
        if (substr($raw, 0, 2) === "\xFF\xFE") {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        }
        if (substr($raw, 0, 2) === "\xFE\xFF") {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        }
        $enc = mb_detect_encoding($raw, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true);
        return mb_convert_encoding($raw, 'UTF-8', $enc ?: 'Windows-1252');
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

        $raw = hw_import_normalize_encoding($raw);
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);

        // Multi-pass chapter detection: try strict patterns first, then relaxed ones.
        // Use [ \t] (not \s) after the chapter token so a newline cannot pull the next line into the heading.
        $strict_patterns = [
            // Markdown headings: # Title, ## Title, ### Title
            '/^#{1,3}[ \t]+.+$/m',
            // "Chapter" with number or title: Chapter 1, Chapter 1: Title, Chapter One, CHAPTER IV
            '/^chapter[ \t]+(?:\d+|[IVXLCDM]+|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen|fifteen|sixteen|seventeen|eighteen|nineteen|twenty|thirty|forty|fifty|sixty|seventy|eighty|ninety|hundred)\b(?:[ \t]*[.:)\-—–][ \t]*|[ \t]+)?.*$/mi',
            // Abbreviated chapter: Ch. 1, Ch 2 Title, CH.3 — The Road
            '/^ch\.?[ \t]*\d{1,4}\b(?:[ \t]*[.:)\-—–][ \t]*|[ \t]+)?.*$/mi',
            // "Part" with number: Part 1, Part One, PART III
            '/^part[ \t]+(?:\d+|[IVXLCDM]+|one|two|three|four|five|six|seven|eight|nine|ten)\b(?:[ \t]*[.:)\-—–][ \t]*|[ \t]+)?.*$/mi',
            // Named sections
            '/^(?:prologue|epilogue|interlude|afterword|foreword|preface|introduction|author\'?s?[ \t]+note|appendix|acknowledgements?|dedication)(?:[ \t]*[.:)\-—–][ \t]*|[ \t]+)?.*$/mi',
            // "Act" with number
            '/^act[ \t]+(?:\d+|[IVXLCDM]+|one|two|three|four|five)\b(?:[ \t]*[.:)\-—–][ \t]*|[ \t]+)?.*$/mi',
            // Numbered titles: "1. Title", "1 - Title", "01.", "1)", "1:"
            '/^\d{1,4}[ \t]*[.:)\-—–][ \t]*.+$/m',
            // Roman numeral standalone or with title: "IV", "IV. Title", "IV — Title"
            '/^[IVXLCDM]{1,8}[ \t]*[.:)\-—–][ \t]*.+$/m',
            // "Book" / "Volume" with number or roman
            '/^(?:book|volume|vol\.?)[ \t]+(?:\d+|[IVXLCDM]+|one|two|three|four|five|six|seven|eight|nine|ten)\b(?:[ \t]*[.:)\-—–][ \t]*|[ \t]+)?.*$/mi',
            // "Scene" with number
            '/^scene[ \t]+\d+(?:[ \t]*[.:)\-—–][ \t]*|[ \t]+)?.*$/mi',
            // "Episode" with number
            '/^episode[ \t]+\d+(?:[ \t]*[.:)\-—–][ \t]*|[ \t]+)?.*$/mi',
            // CJK chapter markers: 第1章, 第N話, 第N節, 第N回, 第N卷; also 章N / N章.
            '/^第\s*[0-9〇一二三四五六七八九十百千零]+[章話節回卷][ \t]*.*$/mu',
            '/^[0-9〇一二三四五六七八九十百千零]+[章話節回卷][ \t]*.*$/mu',
            '/^[章話節回卷][ \t]*[0-9〇一二三四五六七八九十百千零]+[ \t]*.*$/mu',
        ];

        // Relaxed: short standalone lines surrounded by blank lines (likely titles)
        // Only used if strict patterns find nothing.
        $relaxed_pattern = '/(?:^|\n)\n([^\n]{3,80})\n\n/';

        $matches = [0 => []];
        foreach ($strict_patterns as $pattern) {
            preg_match_all($pattern, $raw, $m, PREG_OFFSET_CAPTURE);
            if (!empty($m[0])) {
                foreach ($m[0] as $hit) {
                    $matches[0][] = $hit;
                }
            }
        }

        // Deduplicate by offset and sort
        $seen_offsets = [];
        $unique = [];
        foreach ($matches[0] as $hit) {
            $off = $hit[1];
            if (!isset($seen_offsets[$off])) {
                $seen_offsets[$off] = true;
                $unique[] = $hit;
            }
        }
        usort($unique, function ($a, $b) { return $a[1] - $b[1]; });
        $matches[0] = $unique;

        // If strict patterns found nothing, try relaxed detection
        if (empty($matches[0])) {
            preg_match_all($relaxed_pattern, $raw, $relaxed_m, PREG_OFFSET_CAPTURE);
            if (!empty($relaxed_m[1])) {
                $candidates = [];
                foreach ($relaxed_m[1] as $rm) {
                    $line = trim($rm[0]);
                    // Skip lines that look like body text (too long, starts lowercase, contains periods mid-sentence)
                    if (mb_strlen($line) > 80) continue;
                    if (preg_match('/\.\s+[a-z]/', $line)) continue;
                    if (preg_match('/^[a-z]/', $line)) continue;
                    $candidates[] = [$rm[0], $rm[1]];
                }
                if (count($candidates) >= 2) {
                    $matches[0] = $candidates;
                }
            }
        }

        if (empty($matches[0])) {
            // No headings — try end-marker splits, else single-chapter fallback (handled below via empty $splits).
            $matches[0] = [];
        }

        $splits = [];
        foreach ($matches[0] as $m) {
            $raw_title = trim($m[0], "# \t");
            // Ignore pure separator lines accidentally captured by loose patterns.
            if (preg_match('/^(?:\*{3,}|\* \* \*|-{3,}|_{3,}|={3,}|end of chapter\.?)$/i', $raw_title)) {
                continue;
            }
            $splits[] = [
                'title' => $raw_title,
                'offset' => $m[1],
                'raw_len' => strlen($m[0]),
            ];
        }

        if (empty($splits)) {
            $wc = hw_import_word_count($raw);
            if ($wc < 50) {
                $result['warnings'][] = __('The file contains very little text and no detectable chapters.', 'default');
                return $result;
            }
            // Fallback: split only on end markers when headings are missing.
            $segments = hw_import_split_body_on_end_markers($raw);
            if (count($segments) === 1) {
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
                    hw_import_text_to_html($raw),
                    1,
                    true,
                    __('No chapter headings detected — entire file imported as one chapter.', 'default')
                );
                $result['word_count'] = $wc;
                $result['warnings'][] = __('No chapter headings were detected. The entire file was imported as a single chapter. You can split it manually.', 'default');
                return $result;
            }
            $order = 0;
            $total_wc = 0;
            foreach ($segments as $seg) {
                $body = $seg;
                $title = '';
                $first = trim(strtok($seg, "\n") ?: '');
                if ($first !== '' && mb_strlen($first) <= 90 && hw_import_is_subtitle_line($first)) {
                    $title = hw_import_clean_heading_title($first);
                    $body = trim(substr($seg, strlen($first)));
                } elseif ($first !== '' && preg_match('/^(chapter|part|act|book)\b/i', $first)) {
                    $extracted = hw_import_extract_title_and_body($first, substr($seg, strlen($first)));
                    $title = $extracted['title'];
                    $body = $extracted['body'];
                }
                $order++;
                $ch = hw_import_make_chapter(
                    $title !== '' ? $title : sprintf(__('Chapter %d', 'default'), $order),
                    hw_import_text_to_html($body),
                    $order,
                    true,
                    __('Split on end-of-chapter markers; review titles.', 'default')
                );
                $result['chapters'][] = $ch;
                $total_wc += $ch['word_count'];
            }
            $result['ok'] = true;
            $result['word_count'] = $total_wc;
            $result['warnings'][] = __('No chapter headings were detected. Content was split using end markers (*** / --- / END OF CHAPTER).', 'default');
            return $result;
        }

        $preamble = trim(substr($raw, 0, $splits[0]['offset']));
        if ($preamble !== '') {
            $preamble_lines = preg_split("/\n/", $preamble) ?: [];
            $title_candidate = '';
            foreach ($preamble_lines as $pl) {
                $pl = trim((string) $pl);
                if ($pl !== '') {
                    $title_candidate = $pl;
                    break;
                }
            }
            // Short standalone titles (e.g. "Ember", "The Salt Road") must not be dropped.
            if ($title_candidate !== '' && mb_strlen($title_candidate) <= 120) {
                $result['title'] = sanitize_text_field($title_candidate);
            }
            $desc_lines = [];
            $seen_title = false;
            foreach ($preamble_lines as $pl) {
                $pl = trim((string) $pl);
                if ($pl === '') {
                    continue;
                }
                if (!$seen_title) {
                    $seen_title = true;
                    continue;
                }
                $desc_lines[] = $pl;
            }
            if (!empty($desc_lines)) {
                $desc = trim(implode(' ', $desc_lines));
                if (mb_strlen($desc) > 10) {
                    $result['description'] = sanitize_textarea_field(mb_substr($desc, 0, 2000));
                }
            }
        }

        $total_wc = 0;
        $chapter_order = 0;
        for ($i = 0, $len = count($splits); $i < $len; $i++) {
            $start = $splits[$i]['offset'];
            $heading_end = $start + $splits[$i]['raw_len'];
            $end = ($i + 1 < $len) ? $splits[$i + 1]['offset'] : strlen($raw);
            $after = substr($raw, $heading_end, $end - $heading_end);
            $extracted = hw_import_extract_title_and_body($splits[$i]['title'], $after);
            $segments = hw_import_split_body_on_end_markers($extracted['body'], true);

            foreach ($segments as $seg_idx => $body) {
                $wc = hw_import_word_count($body);
                if ($wc === 0) {
                    if ($seg_idx === 0 && empty($result['title'])) {
                        $result['title'] = sanitize_text_field($extracted['title']);
                    }
                    continue;
                }

                $chapter_order++;
                $needs_review = false;
                $review_reason = '';
                if ($wc < 10) {
                    $needs_review = true;
                    $review_reason = __('Very short chapter — may be a section break or formatting artifact.', 'default');
                }

                $ch_title = $extracted['title'];
                if ($seg_idx > 0) {
                    $ch_title = sprintf(
                        /* translators: 1: base title, 2: segment index */
                        __('%1$s (part %2$d)', 'default'),
                        $extracted['title'],
                        $seg_idx + 1
                    );
                    $needs_review = true;
                    if ($review_reason === '') {
                        $review_reason = __('Split on an end-of-chapter marker inside this section.', 'default');
                    }
                }

                $html_body = hw_import_text_to_html($body);
                $ch = hw_import_make_chapter($ch_title, $html_body, $chapter_order, $needs_review, $review_reason);
                $result['chapters'][] = $ch;
                $total_wc += $ch['word_count'];
            }
        }

        $result['ok'] = true;
        $result['word_count'] = $total_wc;

        if (empty($result['title']) && !empty($result['chapters'])) {
            $result['warnings'][] = __('No story title was detected. Please enter one during review.', 'default');
        }

        if (empty($result['chapters'])) {
            $result['ok'] = false;
            $result['warnings'][] = __('Headings were found but no chapter content could be extracted. The document may only contain titles without body text.', 'default');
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

        $paragraphs = $xpath->query('//w:body/w:p | //w:body/w:sdt/w:sdtContent/w:p');
        if ($paragraphs->length === 0) {
            $result['warnings'][] = __('No readable paragraphs found in the document.', 'default');
            return $result;
        }

        $is_toggle_on = static function (DOMNodeList $nodes): ?bool {
            if ($nodes->length === 0) {
                return null;
            }
            $el = $nodes->item(0);
            if (!($el instanceof DOMElement)) {
                return true;
            }
            $val = strtolower(trim($el->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'val')));
            if ($val === '') {
                $val = strtolower(trim($el->getAttribute('w:val')));
            }
            if ($val === '0' || $val === 'false' || $val === 'none') {
                return false;
            }
            return true;
        };

        $blocks = [];
        foreach ($paragraphs as $p) {
            $style_nodes = $xpath->query('./w:pPr/w:pStyle/@w:val', $p);
            $style = $style_nodes->length > 0 ? $style_nodes->item(0)->nodeValue : '';

            $p_bold = $is_toggle_on($xpath->query('./w:pPr/w:rPr/w:b', $p));
            $bold_all = ($p_bold === true);
            $p_italic = $is_toggle_on($xpath->query('./w:pPr/w:rPr/w:i', $p));
            $italic_all = ($p_italic === true);

            // Exclude Word Track Changes deletions (<w:del>), field codes (<w:instrText>), and footnote/endnote refs.
            $runs = $xpath->query('.//w:r[not(ancestor::w:del) and not(w:instrText) and not(w:footnoteReference) and not(w:endnoteReference)]', $p);
            $text_parts = [];
            foreach ($runs as $r) {
                $run_pieces = [];
                foreach ($r->childNodes as $child) {
                    if (!($child instanceof DOMElement)) {
                        continue;
                    }
                    $local = $child->localName;
                    if ($local === 't') {
                        $run_pieces[] = esc_html($child->textContent);
                    } elseif ($local === 'br') {
                        $br_type = strtolower($child->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'type') ?: $child->getAttribute('w:type'));
                        if ($br_type !== 'page') {
                            $run_pieces[] = '<br>';
                        }
                    } elseif ($local === 'tab') {
                        $run_pieces[] = ' ';
                    }
                }
                $escaped = implode('', $run_pieces);
                if ($escaped === '') {
                    continue;
                }

                $is_bold = $bold_all;
                $is_italic = $italic_all;
                $rPr = $xpath->query('./w:rPr', $r);
                if ($rPr->length > 0) {
                    $rb = $is_toggle_on($xpath->query('./w:b', $rPr->item(0)));
                    if ($rb !== null) {
                        $is_bold = $rb;
                    }
                    $ri = $is_toggle_on($xpath->query('./w:i', $rPr->item(0)));
                    if ($ri !== null) {
                        $is_italic = $ri;
                    }
                }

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

            $plain = trim(wp_strip_all_tags($full_text));
            $is_doc_title = (bool) preg_match('/^Title$/i', $style);
            $is_doc_subtitle = (bool) preg_match('/^Subtitle$/i', $style);
            $is_heading = (bool) preg_match('/^(?:Heading\s*[1-3]|Chapter(?:Title|Heading)?)$/i', $style);

            if ($is_doc_title) {
                if ($title_from_props === '' && $plain !== '') {
                    $title_from_props = $plain;
                }
                continue;
            }
            if ($is_doc_subtitle) {
                if ($desc_from_props === '' && $plain !== '') {
                    $desc_from_props = $plain;
                }
                continue;
            }

            if (!$is_heading) {
                if (preg_match('/^(?:chapter\s+(?:\d+|[IVXLCDM]+|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen|fifteen|sixteen|seventeen|eighteen|nineteen|twenty|thirty|forty|fifty)|ch\.?\s*\d+|part\s+(?:\d+|[IVXLCDM]+|one|two|three|four|five|six|seven|eight|nine|ten)|act\s+(?:\d+|[IVXLCDM]+|one|two|three|four|five)|book\s+(?:\d+|[IVXLCDM]+|one|two|three|four|five)|volume\s+\d+|vol\.?\s*\d+|scene\s+\d+|episode\s+\d+|prologue|epilogue|interlude|afterword|foreword|preface|author\'?s?\s+note)\b/i', $plain)) {
                    $is_heading = true;
                }
            }

            $is_hr = !$is_heading && (bool) preg_match('/^(?:\*{3,}|\*\s+\*\s+\*|-{3,}|_{3,}|={3,}|—{2,}|–{2,})$/u', $plain);

            $blocks[] = [
                'html'       => $is_hr ? '<hr>' : $full_text,
                'is_heading' => $is_heading,
                'is_hr'      => $is_hr,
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
                $current_body[] = !empty($block['is_hr']) ? '<hr>' : '<p>' . $block['html'] . '</p>';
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

/* ─── HTML / Google Docs Web Export parser ────────────────────────── */

if (!function_exists('hw_import_parse_html')) {
    /**
     * Parse standalone .html / .htm manuscripts (Google Docs "Download as Web Page",
     * Scrivener HTML export, etc.), preserving CSS-class bold/italic spans and
     * splitting chapters cleanly on h1–h3 headings or chapter text markers.
     * @param mixed $filepath
     * @return mixed
     */
    function hw_import_parse_html($filepath) {
        $result = hw_import_empty_result('html');
        $raw = @file_get_contents($filepath);
        if ($raw === false || trim($raw) === '') {
            $result['warnings'][] = __('The HTML file is empty or could not be read.', 'default');
            return $result;
        }
        $raw = hw_import_normalize_encoding($raw);

        // Extract Google Docs CSS class maps for bold/italic spans before stripping <style>.
        $bold_classes = [];
        $italic_classes = [];
        if (preg_match_all('#<style[^>]*>(.*?)</style>#is', $raw, $style_blocks)) {
            foreach ($style_blocks[1] as $css) {
                if (preg_match_all('/\.([a-zA-Z_-][a-zA-Z0-9_-]*)\s*\{([^{}]+)\}/s', $css, $rules, PREG_SET_ORDER)) {
                    foreach ($rules as $rule) {
                        $cls = $rule[1];
                        $decl = strtolower($rule[2]);
                        if (preg_match('/font-weight\s*:\s*(?:bold|[6-9]00)/i', $decl)) {
                            $bold_classes[$cls] = true;
                        }
                        if (preg_match('/font-style\s*:\s*italic/i', $decl)) {
                            $italic_classes[$cls] = true;
                        }
                    }
                }
            }
        }

        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $raw, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();

        $xp = new DOMXPath($dom);
        $title_node = $xp->query('//title')->item(0);
        if ($title_node) {
            $result['title'] = sanitize_text_field(trim(preg_replace('/\s+/u', ' ', $title_node->textContent)));
        }

        foreach (['style', 'script', 'nav', 'footer', 'header', 'aside', 'noscript', 'iframe'] as $tag) {
            $nodes = $dom->getElementsByTagName($tag);
            for ($i = $nodes->length - 1; $i >= 0; $i--) {
                $n = $nodes->item($i);
                if ($n && $n->parentNode) {
                    $n->parentNode->removeChild($n);
                }
            }
        }

        // Convert Google Docs styled <span class="cX"> into semantic <strong>/<em>.
        if ($bold_classes || $italic_classes) {
            $spans = $xp->query('//span[@class]');
            if ($spans) {
                for ($i = $spans->length - 1; $i >= 0; $i--) {
                    $span = $spans->item($i);
                    if (!($span instanceof DOMElement) || !$span->parentNode) {
                        continue;
                    }
                    $cls_parts = preg_split('/\s+/', trim($span->getAttribute('class'))) ?: [];
                    $is_b = false;
                    $is_i = false;
                    foreach ($cls_parts as $cp) {
                        if (isset($bold_classes[$cp])) {
                            $is_b = true;
                        }
                        if (isset($italic_classes[$cp])) {
                            $is_i = true;
                        }
                    }
                    if (!$is_b && !$is_i) {
                        continue;
                    }
                    $outer = $is_b ? $dom->createElement('strong') : $dom->createElement('em');
                    $inner = ($is_b && $is_i) ? $dom->createElement('em') : $outer;
                    if ($inner !== $outer) {
                        $outer->appendChild($inner);
                    }
                    while ($span->firstChild) {
                        $inner->appendChild($span->firstChild);
                    }
                    $span->parentNode->replaceChild($outer, $span);
                }
            }
        }

        $body = $dom->getElementsByTagName('body')->item(0);
        if (!$body) {
            $result['warnings'][] = __('Could not locate body content in HTML file.', 'default');
            return $result;
        }

        $sections = [];
        $current_title = '';
        $current_html = '';
        foreach ($body->childNodes as $child) {
            if (!($child instanceof DOMElement)) {
                continue;
            }
            $tag = strtolower($child->tagName);
            $plain = trim(preg_replace('/\s+/u', ' ', $child->textContent));
            if ($plain === '' && $tag !== 'hr') {
                continue;
            }
            $is_heading = in_array($tag, ['h1', 'h2', 'h3'], true)
                || ($tag === 'p' && preg_match('/^(?:chapter\s+(?:\d+|[IVXLCDM]+|one|two|three|four|five|six|seven|eight|nine|ten)|prologue|epilogue|interlude)\b/i', $plain));
            if ($is_heading) {
                if ($current_html !== '' || $current_title !== '') {
                    $sections[] = ['title' => $current_title, 'html' => $current_html];
                }
                $current_title = $plain;
                $current_html = '';
                continue;
            }
            if ($tag === 'p' && preg_match('/^(?:\*{3,}|\*\s+\*\s+\*|-{3,}|_{3,})$/', $plain)) {
                $current_html .= "<hr>\n";
                continue;
            }
            $current_html .= $dom->saveHTML($child) . "\n";
        }
        if ($current_html !== '' || $current_title !== '') {
            $sections[] = ['title' => $current_title, 'html' => $current_html];
        }

        $order = 1;
        $total_wc = 0;
        foreach ($sections as $sec) {
            $clean = hw_import_sanitize_html($sec['html']);
            $wc = hw_import_word_count($clean);
            if ($wc === 0) {
                if ($result['title'] === '' && $sec['title'] !== '') {
                    $result['title'] = sanitize_text_field($sec['title']);
                }
                continue;
            }
            $ch_title = $sec['title'] !== '' ? $sec['title'] : sprintf(__('Chapter %d', 'default'), $order);
            $result['chapters'][] = hw_import_make_chapter($ch_title, $clean, $order, $wc < 10, $wc < 10 ? __('Very short chapter', 'default') : '');
            $total_wc += $wc;
            $order++;
        }

        if (empty($result['chapters'])) {
            $result['warnings'][] = __('No chapters could be extracted from this HTML file.', 'default');
            return $result;
        }
        $result['ok'] = true;
        $result['word_count'] = $total_wc;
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
        $cover_href = '';
        $cover_mime = '';
        $meta_cover_id = '';
        $meta_cover_node = $opf_xpath->query('//opf:metadata/opf:meta[@name="cover"]/@content')->item(0);
        if ($meta_cover_node) {
            $meta_cover_id = trim((string) $meta_cover_node->nodeValue);
        }
        foreach ($manifest_nodes as $item) {
            $item_id = $item->getAttribute('id');
            $item_href = $item->getAttribute('href');
            $item_mime = $item->getAttribute('media-type');
            $item_props = $item instanceof DOMElement ? $item->getAttribute('properties') : '';
            $manifest_items[$item_id] = [
                'href'       => $item_href,
                'media-type' => $item_mime,
                'properties' => $item_props,
            ];
            if ($cover_href === '' && preg_match('/\bcover-image\b/i', $item_props)) {
                $cover_href = $item_href;
                $cover_mime = $item_mime;
            }
        }
        if ($cover_href === '' && $meta_cover_id !== '' && isset($manifest_items[$meta_cover_id])) {
            $cover_href = (string) $manifest_items[$meta_cover_id]['href'];
            $cover_mime = (string) $manifest_items[$meta_cover_id]['media-type'];
        }
        if ($cover_href !== '' && strpos($cover_href, '..') === false && in_array(strtolower($cover_mime), ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'], true)) {
            $cover_entry = $opf_dir ? ($opf_dir . '/' . $cover_href) : $cover_href;
            $cover_bytes = $zip->getFromName($cover_entry);
            if ($cover_bytes === false) {
                $cover_bytes = $zip->getFromName(urldecode($cover_entry));
            }
            if (is_string($cover_bytes) && $cover_bytes !== '' && strlen($cover_bytes) <= (4 * 1024 * 1024)) {
                $norm_mime = strtolower($cover_mime) === 'image/jpg' ? 'image/jpeg' : strtolower($cover_mime);
                $result['cover'] = 'data:' . $norm_mime . ';base64,' . base64_encode($cover_bytes);
            }
        }

        $content_docs = [];
        foreach ($spine_items as $idref_attr) {
            $id = $idref_attr->nodeValue;
            if (!isset($manifest_items[$id]) || strpos($manifest_items[$id]['media-type'], 'html') === false) {
                continue;
            }
            // Skip EPUB3 navigation (table of contents) documents in spine.
            $props = strtolower((string) ($manifest_items[$id]['properties'] ?? ''));
            if (preg_match('/\bnav\b/', $props)) {
                continue;
            }
            $content_docs[] = $manifest_items[$id]['href'];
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
            // Strip embedded <style>, <script>, <nav>, and <aside> (EPUB footnotes) before extracting prose.
            foreach (['style', 'script', 'nav', 'aside'] as $strip_tag) {
                $strip_nodes = $ch_dom->getElementsByTagName($strip_tag);
                for ($si = $strip_nodes->length - 1; $si >= 0; $si--) {
                    $sn = $strip_nodes->item($si);
                    if ($sn && $sn->parentNode) {
                        $sn->parentNode->removeChild($sn);
                    }
                }
            }
            $body_nodes = $ch_dom->getElementsByTagName('body');
            if ($body_nodes->length === 0) {
                continue;
            }

            $body_html = '';
            $body_el = $body_nodes->item(0);

            // Split the body into sections at heading elements (h1–h6), unwrapping
            // common Calibre/Vellum/Scrivener single-wrapper <section>/<div> containers.
            $container = $body_el;
            $el_children = [];
            foreach ($body_el->childNodes as $c) {
                if ($c instanceof DOMElement) {
                    $el_children[] = $c;
                }
            }
            if (count($el_children) === 1 && in_array(strtolower($el_children[0]->tagName), ['div', 'section', 'article', 'main'], true)) {
                $container = $el_children[0];
            }

            $sections = [];
            $current_title = '';
            $current_html = '';
            foreach ($container->childNodes as $child) {
                $is_heading = $child instanceof DOMElement
                    && in_array(strtolower($child->tagName), ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true);
                if ($is_heading) {
                    if ($current_html !== '' || $current_title !== '') {
                        $sections[] = ['title' => $current_title, 'html' => $current_html];
                    }
                    $current_title = trim(preg_replace('/\s+/u', ' ', $child->textContent));
                    $current_html = '';
                    continue;
                }
                $current_html .= $ch_dom->saveHTML($child);
            }
            if ($current_html !== '' || $current_title !== '') {
                $sections[] = ['title' => $current_title, 'html' => $current_html];
            }
            // Fallback: if no direct heading was found inside a single-chapter spine file,
            // extract the first nested <h1>-<h3> as title and strip it from the section HTML.
            if (count($sections) === 1 && $sections[0]['title'] === '') {
                $ch_xp = new DOMXPath($ch_dom);
                $nested_h = $ch_xp->query('.//h1 | .//h2 | .//h3', $container)->item(0);
                if ($nested_h instanceof DOMElement) {
                    $nt = trim(preg_replace('/\s+/u', ' ', $nested_h->textContent));
                    if ($nt !== '') {
                        $sections[0]['title'] = $nt;
                        if ($nested_h->parentNode) {
                            $nested_h->parentNode->removeChild($nested_h);
                        }
                        $sections[0]['html'] = '';
                        foreach ($container->childNodes as $child) {
                            $sections[0]['html'] .= $ch_dom->saveHTML($child);
                        }
                    }
                }
            }

            foreach ($sections as $section) {
                $body_html = hw_import_sanitize_html($section['html']);
                $plain = trim(wp_strip_all_tags($body_html));
                if (mb_strlen($plain) < 5) {
                    continue;
                }

                $ch_title = trim($section['title']);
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

