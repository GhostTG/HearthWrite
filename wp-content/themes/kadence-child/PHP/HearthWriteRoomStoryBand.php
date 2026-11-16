<?php
/**
 * Room story page, Band A with scroll-to-read (r8, approved 2026-11-16).
 *
 * Loaded by HearthWriteRoomStory.php and called from hw_room_story_compose()
 * after the legacy hero nodes are collected. It only rearranges those nodes,
 * the same way the r5 layout does, so every data attribute, modal, AJAX hook
 * and tab body keeps working.
 *
 * Layout (desktop):
 *   1. A full-width band in the story tint: title, author, chips, Continue,
 *      Follow, reader status, Add to list / Share / Report, progress.
 *      The cover hangs from the band into a 300px left column.
 *   2. Three columns:
 *        left   Figures, Author, Top fans
 *        centre About, then one tab row: Contents | Reviews | Art | Stats | Community
 *               (data-hw-rs-seg / data-hw-rs-pane, scoped to data-hw-rs-group="story")
 *        right  Rating, Achievements, Support (Boost / Tip), last and low
 *      On phone a Details tab shows both side columns.
 *   3. The continue chapter (hw_get_continue_reading_url target, Ch. 1 for a
 *      new reader) is rendered as the first section of the reader stream under
 *      the story. The wrapper carries data-hw-chapter-layout-v1 and
 *      data-hw-reader-embed="story", so HearthWriteChapterReader.js runs the
 *      usual 42% prefetch / 58% append on it. The side columns also carry the
 *      reader Contents list and Your progress card, revealed as reading starts.
 *
 * The scroll morph (band to 58px reader bar, cover dock, progress track) is in
 * JS/HearthWriteRoomStoryBand.js and CSS/HearthWriteRoomStoryBand.css.
 *
 * Turn the band off with: add_filter('hw_room_story_band', '__return_false');
 * The r5 layout then renders unchanged.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_room_story_band_enabled')) {
    /**
     * Band A is the Room story layout unless a filter turns it off.
     *
     * @return bool
     */
    function hw_room_story_band_enabled() {
        return (bool) apply_filters('hw_room_story_band', true);
    }
}

if (!function_exists('hw_room_story_band_tint')) {
    /**
     * Solid band colour from the cover palette tint.
     *
     * The tint keeps its hue, saturation is capped at 45% and lightness is set
     * to 15%, so cream text always reads on it. No palette falls back to a deep
     * espresso token. Returns a #rrggbb string or a CSS var().
     *
     * @param int $story_id
     * @return string
     */
    function hw_room_story_band_tint($story_id) {
        // No palette: the band uses the espresso fallback token from HearthWriteDesignTokens.css.
        $fallback = 'var(--hw-sb-tint)';
        $tint = function_exists('hw_room_card_tint_value') ? (string) hw_room_card_tint_value((int) $story_id) : '';
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})/i', $tint, $m) !== 1) {
            return $fallback;
        }
        $hex = $m[1];
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = hexdec(substr($hex, 0, 2)) / 255;
        $g = hexdec(substr($hex, 2, 2)) / 255;
        $b = hexdec(substr($hex, 4, 2)) / 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        $h = 0.0;
        $s = 0.0;
        if ($max !== $min) {
            $d = $max - $min;
            $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
            if ($max === $r) {
                $h = ($g - $b) / $d + ($g < $b ? 6 : 0);
            } elseif ($max === $g) {
                $h = ($b - $r) / $d + 2;
            } else {
                $h = ($r - $g) / $d + 4;
            }
            $h /= 6;
        }
        $s = min($s, 0.45);
        $l = 0.15;
        $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
        $p = 2 * $l - $q;
        $conv = static function ($t) use ($p, $q) {
            if ($t < 0) {
                $t += 1;
            }
            if ($t > 1) {
                $t -= 1;
            }
            if ($t < 1 / 6) {
                return $p + ($q - $p) * 6 * $t;
            }
            if ($t < 1 / 2) {
                return $q;
            }
            if ($t < 2 / 3) {
                return $p + ($q - $p) * (2 / 3 - $t) * 6;
            }
            return $p;
        };
        $out = [$conv($h + 1 / 3), $conv($h), $conv($h - 1 / 3)];
        return sprintf('#%02x%02x%02x', (int) round($out[0] * 255), (int) round($out[1] * 255), (int) round($out[2] * 255));
    }
}

if (!function_exists('hw_room_story_band_set_text')) {
    /**
     * Replace an element's children with one text node.
     *
     * @param DOMDocument $dom
     * @param DOMElement  $el
     * @param string      $text
     * @return void
     */
    function hw_room_story_band_set_text(DOMDocument $dom, DOMElement $el, $text) {
        while ($el->firstChild) {
            $el->removeChild($el->firstChild);
        }
        $el->appendChild($dom->createTextNode((string) $text));
    }
}

if (!function_exists('hw_room_story_band_chapter_id')) {
    /**
     * Chapter id behind the Continue link (hw_get_continue_reading_url).
     *
     * @param int    $story_id
     * @param string $read_href
     * @return int 0 when the story has no published chapter.
     */
    function hw_room_story_band_chapter_id($story_id, $read_href) {
        $story_id = (int) $story_id;
        $cid = 0;
        if ($story_id > 0 && function_exists('hw_get_last_read_chapter_id')) {
            $cid = (int) hw_get_last_read_chapter_id($story_id);
            if ($cid > 0 && get_post_status($cid) !== 'publish') {
                $cid = 0;
            }
        }
        if ($cid <= 0 && is_string($read_href) && $read_href !== '' && function_exists('url_to_postid')) {
            $cid = (int) url_to_postid($read_href);
        }
        if ($cid > 0 && get_post_type($cid) !== 'chapter') {
            $cid = 0;
        }
        if ($cid > 0 && function_exists('hw_chapter_layout_v1_get_story_id') && (int) hw_chapter_layout_v1_get_story_id($cid) !== $story_id) {
            $cid = 0;
        }
        if ($cid <= 0 && $story_id > 0 && function_exists('hw_chapter_layout_v1_get_toc_rows')) {
            $rows = hw_chapter_layout_v1_get_toc_rows($story_id, 0);
            if (!empty($rows[0]['id'])) {
                $cid = (int) $rows[0]['id'];
            }
        }
        return $cid;
    }
}

if (!function_exists('hw_room_story_band_stream')) {
    /**
     * Reader pieces for the continue chapter: the stream section, the reader
     * Contents list and the Your progress card.
     *
     * The section is cut from hw_chapter_layout_v1_render(), the same markup
     * the chapter page serves, so likes, discussion and the stream script all
     * see what they expect.
     *
     * @param int $story_id
     * @param int $chapter_id
     * @return array{section:string,toc:string,ord:int,total:int,next_id:int,prev_url:string,next_url:string,book:int,title:string}|null
     */
    function hw_room_story_band_stream($story_id, $chapter_id) {
        $story_id = (int) $story_id;
        $chapter_id = (int) $chapter_id;
        if ($story_id <= 0 || $chapter_id <= 0) {
            return null;
        }
        if (function_exists('hw_story_hero_load_php_render')) {
            hw_story_hero_load_php_render();
        }
        if (!function_exists('hw_chapter_layout_v1_render') || !function_exists('hw_chapter_layout_v1_get_toc_rows')) {
            return null;
        }
        // Same body the REST stream payload uses.
        $raw = (string) get_post_field('post_content', $chapter_id);
        $content = wp_kses_post((string) apply_filters('the_content', $raw));
        $html = hw_chapter_layout_v1_render($chapter_id, $content);
        if (!is_string($html) || strpos($html, 'data-hw-stream-chapter') === false) {
            return null;
        }
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="hw-rs-band-reader">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new DOMXPath($doc);
        $section = hw_room_story_one($xp, '//section[@data-hw-stream-chapter]');
        if (!$section) {
            return null;
        }
        // Chapter kicker ("CHAPTER 7") is an eyebrow; the meta line carries the number.
        hw_room_story_drop($xp, './/*[contains(@class,"hw-chapter-main__kicker")]', $section);
        $title_h = hw_room_story_one($xp, './/h1[contains(@class,"hw-chapter-main__title")]', $section);
        if ($title_h) {
            // The story title is the page h1; the chapter title is an h2 here.
            $h2 = $doc->createElement('h2');
            $h2->setAttribute('class', $title_h->getAttribute('class'));
            while ($title_h->firstChild) {
                $h2->appendChild($title_h->firstChild);
            }
            $title_h->parentNode->replaceChild($h2, $title_h);
        }
        $rows = hw_chapter_layout_v1_get_toc_rows($story_id, $chapter_id);
        $total = max(1, count($rows));
        $ord = max(1, (int) $section->getAttribute('data-chapter-index'));
        $meta = hw_room_story_one($xp, './/*[contains(@class,"hw-chapter-main__meta")]', $section);
        if ($meta) {
            $num = $doc->createElement('span');
            $num->setAttribute('class', 'hw-rs-ch__num');
            $num->appendChild($doc->createTextNode(sprintf(/* translators: %d: chapter ordinal */ __('Chapter %d', 'default'), $ord)));
            $meta->insertBefore($num, $meta->firstChild);
        }
        $mins = [];
        foreach ($rows as $row) {
            $rid = (int) ($row['id'] ?? 0);
            if ($rid <= 0) {
                continue;
            }
            $wc = function_exists('hw_chapter_word_count')
                ? hw_chapter_word_count($rid)
                : str_word_count(wp_strip_all_tags((string) get_post_field('post_content', $rid)));
            $mins[$rid] = max(1, (int) ceil($wc / 225));
        }
        $toc = function_exists('hw_room_reader_toc_html')
            ? hw_room_reader_toc_html($story_id, $rows, $ord, $mins)
            : '';
        return [
            'section' => (string) $doc->saveHTML($section),
            'toc' => (string) $toc,
            'ord' => $ord,
            'total' => $total,
            'next_id' => (int) $section->getAttribute('data-next-chapter-id'),
            'prev_url' => (string) $section->getAttribute('data-prev-permalink'),
            'next_url' => (string) $section->getAttribute('data-next-permalink'),
            'book' => (int) round((($ord - 1) / $total) * 100),
            'title' => (string) get_the_title($chapter_id),
        ];
    }
}

if (!function_exists('hw_room_story_compose_band')) {
    /**
     * Build Band A from the collected legacy nodes.
     *
     * @param DOMDocument $dom
     * @param DOMXPath    $xp
     * @param DOMElement  $section The legacy .hw-story-page section (root contract stays).
     * @param array       $c       Nodes and values collected by hw_room_story_compose().
     * @return string
     */
    function hw_room_story_compose_band(DOMDocument $dom, DOMXPath $xp, DOMElement $section, array $c) {
        $el = 'hw_room_story_el';
        $story_id = (int) $c['story_id'];
        $pct = (int) $c['pct'];
        $chapter_no = (string) $c['chapter_no'];
        $is_new = $pct <= 0 && $chapter_no === '';

        hw_room_story_append_class($section, 'hw-story-page--band');

        /* ---------- band ---------- */
        $band = $el($dom, 'div', 'hw-rs-band');
        // Not a <header>: the legacy story sheet pins every header on single-story pages.
        $band->setAttribute('role', 'region');
        $band->setAttribute('aria-label', __('Story', 'default'));
        $band->setAttribute('data-hw-rs-band', '');
        $tint = hw_room_story_band_tint($story_id);
        $band->setAttribute('style', '--hw-rs-tint:' . $tint);
        // Tabs, avatar and the fixed band layer read the same tint.
        $section_style = trim((string) $section->getAttribute('style'));
        $section->setAttribute('style', ($section_style !== '' ? rtrim($section_style, ';') . ';' : '') . '--hw-rs-tint:' . $tint);
        $band_in = $el($dom, 'div', 'hw-rs-band__in');
        $cover_cell = $el($dom, 'div', 'hw-rs-band__cover');
        if ($c['cover']) {
            $cover_cell->appendChild($c['cover']);
        }
        $band_in->appendChild($cover_cell);
        $copy = $el($dom, 'div', 'hw-rs-band__copy');
        if ($c['title']) {
            hw_room_story_append_class($c['title'], 'hw-rs-title');
            $copy->appendChild($c['title']);
        }
        if ($c['author']) {
            hw_room_story_append_class($c['author'], 'hw-rs-by');
            // Year / status facts sit inline with the author: "by Name · 2026".
            if ($c['meta']) {
                foreach (iterator_to_array($c['meta']->childNodes) as $fact) {
                    if (!($fact instanceof DOMElement) || trim((string) $fact->textContent) === '') {
                        continue;
                    }
                    $c['author']->appendChild($el($dom, 'span', 'hw-rs-by__dot', '·'));
                    hw_room_story_append_class($fact, 'hw-rs-by__fact');
                    $c['author']->appendChild($fact);
                }
            }
            $copy->appendChild($c['author']);
        }
        // Genre chips only; an empty taxonomy row no longer leaves an indented gap.
        $has_tax = false;
        if ($c['tax']) {
            foreach (iterator_to_array($c['tax']->childNodes) as $tax_child) {
                if ($tax_child instanceof DOMElement) {
                    $has_tax = true;
                    break;
                }
            }
        }
        if ($has_tax) {
            $chips = $el($dom, 'div', 'hw-rs-band__chips');
            $chips->appendChild($c['tax']);
            $copy->appendChild($chips);
        }

        $acts = $el($dom, 'div', 'hw-rs-band__acts');
        $read = $c['read'];
        if ($read) {
            $label = $is_new ? __('Start reading', 'default') : ($chapter_no !== ''
                ? sprintf(/* translators: %s: chapter number */ __('Continue · Chapter %s', 'default'), $chapter_no)
                : __('Continue', 'default'));
            hw_room_story_band_set_text($dom, $read, $label);
            $read->setAttribute('data-hw-rs-go', '');
            $acts->appendChild($read);
        }
        if ($c['follow']) {
            $acts->appendChild($c['follow']);
        }
        if ($c['status']) {
            $acts->appendChild($c['status']);
        }
        $util = $el($dom, 'div', 'hw-rs-util');
        if ($c['lists']) {
            $util->appendChild($c['lists']);
        }
        $share = $el($dom, 'button', 'hw-rs-util__btn', __('Share', 'default'));
        $share->setAttribute('type', 'button');
        $share->setAttribute('data-hw-rs-share', '1');
        $util->appendChild($share);
        if ($c['report']) {
            $util->appendChild($c['report']);
        }
        $acts->appendChild($util);
        $copy->appendChild($acts);

        // Progress: "Chapter 7 of 27 · 26%", solid bar, "6 h total · 4 h 25 min left".
        $prog = $el($dom, 'div', 'hw-rs-band__prog');
        $total_label = (string) $c['chapter_total'];
        if ($is_new) {
            $bits = [];
            if ($total_label !== '') {
                $bits[] = sprintf(/* translators: %s: chapter count */ __('%s chapters', 'default'), $total_label);
            }
            if ($c['read_time'] !== '') {
                $bits[] = sprintf(/* translators: %s: read time */ __('%s total', 'default'), $c['read_time']);
            }
            $prog->appendChild($el($dom, 'p', 'hw-rs-band__new', implode(' · ', $bits)));
        } else {
            $row1 = $el($dom, 'div', 'hw-rs-band__prow');
            $row1->appendChild($el($dom, 'span', '', $chapter_no !== '' && $total_label !== ''
                ? sprintf(/* translators: 1: chapter, 2: total */ __('Chapter %1$s of %2$s', 'default'), $chapter_no, $total_label)
                : __('In progress', 'default')));
            $row1->appendChild($el($dom, 'b', '', $pct . '%'));
            $prog->appendChild($row1);
            $track = $el($dom, 'div', 'hw-rs-band__track');
            $track->setAttribute('data-hw-rs-band-track', '');
            $fill = $el($dom, 'i');
            $fill->setAttribute('style', 'width:' . max(0, min(100, $pct)) . '%');
            $track->appendChild($fill);
            $prog->appendChild($track);
            $row2 = $el($dom, 'div', 'hw-rs-band__prow hw-rs-band__prow--meta');
            $row2->appendChild($el($dom, 'span', '', $c['read_time'] !== '' ? sprintf(__('%s total', 'default'), $c['read_time']) : ''));
            $row2->appendChild($el($dom, 'span', '', $c['time_left'] !== '' ? sprintf(__('%s left', 'default'), $c['time_left']) : ''));
            $prog->appendChild($row2);
        }
        // The legacy progress block stays in the DOM (hidden) for any script that reads it.
        if ($c['progress']) {
            $c['progress']->setAttribute('hidden', 'hidden');
            $prog->appendChild($c['progress']);
        }
        $copy->appendChild($prog);
        $band_in->appendChild($copy);

        // Stat chips on the band's right: rating (only once rated), views, followers.
        // Values come from the same ledger and rating card the side columns show.
        $stats = $el($dom, 'div', 'hw-rs-band__stats');
        $stats->setAttribute('aria-label', __('Story stats', 'default'));
        if (!$c['no_ratings'] && $c['rating']) {
            $score_node = hw_room_story_one($xp, './/*[contains(@class,"hw-side-rating-score")]', $c['rating']);
            $score = trim(hw_room_story_text($score_node));
            if ($score !== '' && $score !== '0') {
                $chip = $el($dom, 'span', 'hw-rs-stat');
                $chip->appendChild($el($dom, 'b', '', '★ ' . $score));
                $stats->appendChild($chip);
            }
        }
        if ($c['ledger']) {
            foreach (['views' => __('views', 'default'), 'followers' => __('followers', 'default')] as $stat_key => $stat_label) {
                foreach (iterator_to_array($c['ledger']->childNodes) as $cell) {
                    if (!($cell instanceof DOMElement)) {
                        continue;
                    }
                    $cell_label = strtolower(trim(hw_room_story_text(hw_room_story_one($xp, './/span', $cell))));
                    if ($cell_label !== $stat_key) {
                        continue;
                    }
                    $value = trim(hw_room_story_text(hw_room_story_one($xp, './/strong|.//b', $cell)));
                    if ($value !== '') {
                        $chip = $el($dom, 'span', 'hw-rs-stat');
                        $chip->appendChild($el($dom, 'b', '', $value));
                        $chip->appendChild($el($dom, 'span', '', ' ' . $stat_label));
                        $stats->appendChild($chip);
                    }
                    break;
                }
            }
        }
        if ($stats->hasChildNodes()) {
            $band_in->appendChild($stats);
        }
        $band->appendChild($band_in);

        /* ---------- three columns ---------- */
        $shell = $el($dom, 'div', 'hw-rs hw-rs--band');
        $shell->setAttribute('data-hw-rs-tab', 'contents');
        $left = $el($dom, 'aside', 'hw-rs-left');
        $left->setAttribute('aria-label', __('Story details', 'default'));
        $main = $el($dom, 'div', 'hw-rs-main');
        $right = $el($dom, 'aside', 'hw-rs-right');
        $right->setAttribute('aria-label', __('Rating and support', 'default'));
        $left_story = $el($dom, 'div', 'hw-rs-side hw-rs-side--story');
        $right_story = $el($dom, 'div', 'hw-rs-side hw-rs-side--story');

        // Figures (ledger)
        $figs = $el($dom, 'div', 'hw-rs-card hw-rs-figs');
        $figs->appendChild($el($dom, 'h3', '', __('Figures', 'default')));
        $facts = $el($dom, 'div', 'hw-rs-facts');
        $fact_map = [];
        if ($c['ledger']) {
            foreach (iterator_to_array($c['ledger']->childNodes) as $cell) {
                if ($cell instanceof DOMElement) {
                    $label_node = hw_room_story_one($xp, './/span', $cell);
                    $fact_map[strtolower(hw_room_story_text($label_node))] = $cell;
                }
            }
        }
        foreach (['views', 'followers', 'reviews', 'chapters', 'words', 'avg / ch'] as $key) {
            if (isset($fact_map[$key])) {
                if ($key === 'avg / ch') {
                    $lab = hw_room_story_one($xp, './/span', $fact_map[$key]);
                    if ($lab) {
                        hw_room_story_band_set_text($dom, $lab, __('Avg / ch', 'default'));
                    }
                }
                $facts->appendChild($fact_map[$key]);
            }
        }
        if ($c['read_time'] !== '') {
            $facts->appendChild(hw_room_story_fact($dom, $c['read_time'], __('Read time', 'default')));
        }
        if ($c['freq_label'] !== '') {
            $facts->appendChild(hw_room_story_fact($dom, $c['freq_label'], __('Update frequency', 'default')));
        }
        if (isset($fact_map['updated'])) {
            $facts->appendChild($fact_map['updated']);
        }
        $figs->appendChild($facts);
        $left_story->appendChild($figs);
        $left_story->appendChild(hw_room_story_author_card($dom, $c));
        $fans_card = $el($dom, 'div', 'hw-rs-card hw-rs-fans');
        if ($c['fans']) {
            $fan_heading = hw_room_story_one($xp, './/h3', $c['fans']);
            if ($fan_heading) {
                hw_room_story_band_set_text($dom, $fan_heading, __('Top fans', 'default'));
            }
            $fans_card->appendChild($c['fans']);
        } else {
            $fans_card->appendChild($el($dom, 'h3', '', __('Top fans', 'default')));
            $fans_card->appendChild($el($dom, 'p', 'hw-empty', __('No fans yet.', 'default')));
        }
        $left_story->appendChild($fans_card);
        $left->appendChild($left_story);

        // About: synopsis, author notes, tags. Synopsis column is ~62-65ch (CSS).
        $about = $el($dom, 'section', 'hw-rs-about');
        $about->setAttribute('id', 'hw-rs-about');
        if ($c['summary']) {
            $about->appendChild($c['summary']);
        }
        if ($c['notes'] && hw_room_story_notes_have_body($xp, $c['notes'])) {
            $notes_wrap = $el($dom, 'div', 'hw-rs-notes');
            $notes_wrap->appendChild($c['notes']);
            $about->appendChild($notes_wrap);
        }
        $tag_row = $el($dom, 'div', 'hw-rs-chips');
        if ($c['tags']) {
            $tag_row->appendChild($c['tags']);
        } elseif ($c['tag_empty']) {
            $tag_row->appendChild($c['tag_empty']);
        }
        $about->appendChild($tag_row);
        $main->appendChild($about);

        // One tab row. Contents | Reviews | Art | Stats | Community, plus Details on phone.
        $tabs_sec = $el($dom, 'section', 'hw-rs-tabs-sec');
        $tabs_sec->setAttribute('id', 'hw-rs-tabs');
        $tabs_sec->setAttribute('data-hw-rs-group', 'story');
        $tabs = $el($dom, 'div', 'hw-rs-tabs');
        $tabs->setAttribute('role', 'tablist');
        $tabs->setAttribute('aria-label', __('Story sections', 'default'));
        $panels = $c['panels'];
        $order = [
            'contents' => [__('Contents', 'default'), (string) $c['chapter_total']],
            'reviews' => [__('Reviews', 'default'), $c['written'] > 0 ? (string) $c['written'] : ''],
            'art' => [__('Art', 'default'), ''],
            'stats' => [__('Stats', 'default'), ''],
            'community' => [__('Community', 'default'), ''],
        ];
        $first = true;
        $pane_nodes = [];
        foreach ($order as $key => $meta) {
            $panel = $panels[$key] ?? null;
            if (!$panel) {
                continue;
            }
            $btn = $el($dom, 'button', 'hw-rs-tab' . ($first ? ' is-on' : ''), $meta[0]);
            $btn->setAttribute('type', 'button');
            $btn->setAttribute('role', 'tab');
            $btn->setAttribute('data-hw-rs-seg', $key);
            $btn->setAttribute('aria-selected', $first ? 'true' : 'false');
            $btn->setAttribute('aria-controls', 'hw-rs-' . $key);
            if ($meta[1] !== '') {
                $btn->appendChild($el($dom, 'span', 'hw-rs-tab__n', $meta[1]));
            }
            $tabs->appendChild($btn);
            $panel->setAttribute('data-hw-rs-pane', $key);
            $panel->setAttribute('role', 'tabpanel');
            if (!$first) {
                $panel->setAttribute('hidden', 'hidden');
            }
            // Tab label is the title; drop the duplicate section heading the r5 compose added.
            hw_room_story_drop($xp, './h2[contains(@class,"hw-rs-sec-title")]', $panel);
            $pane_nodes[] = $panel;
            $first = false;
        }
        $dbtn = $el($dom, 'button', 'hw-rs-tab hw-rs-tab--phone', __('Details', 'default'));
        $dbtn->setAttribute('type', 'button');
        $dbtn->setAttribute('role', 'tab');
        $dbtn->setAttribute('data-hw-rs-seg', 'details');
        $dbtn->setAttribute('aria-selected', 'false');
        $tabs->appendChild($dbtn);
        $tabs_sec->appendChild($tabs);
        foreach ($pane_nodes as $panel) {
            $tabs_sec->appendChild($panel);
        }
        $dpane = $el($dom, 'div', 'hw-rs-pane-details');
        $dpane->setAttribute('data-hw-rs-pane', 'details');
        $dpane->setAttribute('hidden', 'hidden');
        $tabs_sec->appendChild($dpane);
        $main->appendChild($tabs_sec);

        // Contents preview: one row of search + sort, a window of rows, All chapters.
        if (!empty($panels['contents'])) {
            hw_room_story_append_class($panels['contents'], 'is-preview');
            $all = $el($dom, 'button', 'hw-rs-all', $c['chapter_total'] !== ''
                ? sprintf(/* translators: %s: chapter count */ __('All %s chapters', 'default'), $c['chapter_total'])
                : __('All chapters', 'default'));
            $all->setAttribute('type', 'button');
            $all->setAttribute('data-hw-rs-all', '');
            $all->setAttribute('aria-expanded', 'false');
            $panels['contents']->appendChild($all);
        }

        // Right rail: Rating, Achievements, Support (last).
        if ($c['rating']) {
            $rating = $c['rating'];
            hw_room_story_append_class($rating, 'hw-rs-card');
            hw_room_story_append_class($rating, 'hw-rs-rate');
            if ($c['bars']) {
                $rating->appendChild($c['bars']->cloneNode(true));
            }
            if ($c['meter']) {
                $rating->appendChild($c['meter']->cloneNode(true));
            }
            $ft = $el($dom, 'div', 'hw-rs-rate__ft');
            $breakdown = hw_room_story_one($xp, './/*[@data-hw-action="open-rating-modal"]', $rating);
            if ($breakdown) {
                hw_room_story_band_set_text($dom, $breakdown, __('Breakdown', 'default'));
                $ft->appendChild($breakdown);
            }
            $rate_btn = $el($dom, 'button', 'hw-rs-rate__go', $c['no_ratings'] ? __('Be the first to review', 'default') : __('Rate', 'default'));
            $rate_btn->setAttribute('type', 'button');
            $rate_btn->setAttribute('data-hw-action', 'open-review-modal');
            $ft->appendChild($rate_btn);
            $rating->appendChild($ft);
            $right_story->appendChild($rating);
        }
        $ach_card = $el($dom, 'div', 'hw-rs-ach');
        if ($c['ach']) {
            $ach_heading = hw_room_story_one($xp, './/h2', $c['ach']);
            if ($ach_heading) {
                $ach_h3 = $el($dom, 'h3', '', hw_room_story_text($ach_heading));
                $c['ach']->replaceChild($ach_h3, $ach_heading);
            }
            $ach_card->appendChild($c['ach']);
        } else {
            $ach_card->appendChild($el($dom, 'h3', '', __('Achievements', 'default')));
        }
        $right_story->appendChild($ach_card);
        $switch = hw_room_story_support_switch($dom, $xp, $c);
        if ($switch) {
            $right_story->appendChild($switch);
        }
        $right->appendChild($right_story);

        /* ---------- scroll-to-read ---------- */
        $cid = hw_room_story_band_chapter_id($story_id, (string) $c['read_href']);
        $stream = $cid > 0 ? hw_room_story_band_stream($story_id, $cid) : null;
        $read_wrap = null;
        $bar = null;
        if ($stream) {
            $shell->setAttribute('data-hw-chapter-layout-v1', '');
            $shell->setAttribute('data-hw-reader-embed', 'story');
            $shell->setAttribute('data-hw-reading', '0');
            $shell->setAttribute('data-hw-story-id', (string) $story_id);
            $shell->setAttribute('data-hw-chapter-id', (string) $cid);
            $shell->setAttribute('data-hw-total-chapters', (string) $stream['total']);
            $shell->setAttribute('data-hw-next-chapter-id', (string) $stream['next_id']);
            $shell->setAttribute('data-hw-story-url', (string) get_permalink($story_id));
            $shell->setAttribute('data-hw-story-title', (string) get_the_title($story_id));

            // Left: reader Contents. Right: Your progress. Shown once reading starts.
            $left_reader = hw_room_story_fragment($dom, '<div class="hw-rs-side hw-rs-side--reader" data-hw-rs-reader-side>'
                . '<a class="hw-rs-side__back" href="#hw-rs-top" data-hw-rs-top>' . esc_html__('View story page', 'default') . '</a>'
                . '<h3 class="hw-rs-side__title">' . esc_html__('Contents', 'default') . '</h3>'
                . '<div class="hw-rs-rtoc">' . $stream['toc'] . '</div>'
                . '</div>');
            $left->appendChild($left_reader);
            // Book % shown before reading starts: the band's own value (reading progress
            // from tracking) so the carried track does not jump. A new reader starts at 0.
            // Once reading, the stream script takes over with ((ord - 1) + chapter fraction) / total.
            $book = $is_new ? 0 : max(0, min(100, $pct));
            $right_reader = hw_room_story_fragment($dom, '<div class="hw-rs-side hw-rs-side--reader" data-hw-rs-reader-side>'
                . '<div class="hw-rs-card hw-rs-yp" data-hw-book-progress data-hw-total-chapters="' . esc_attr((string) $stream['total']) . '" data-hw-current-chapter-index="' . esc_attr((string) $stream['ord']) . '">'
                . '<h3>' . esc_html__('Your progress', 'default') . '</h3>'
                . '<p class="hw-rs-yp__line"><span data-hw-rs-yp-ch>' . esc_html(sprintf(__('Chapter %1$d of %2$d', 'default'), $stream['ord'], $stream['total'])) . '</span><b data-hw-book-progress-pct>' . esc_html((string) $book) . '%</b></p>'
                . '<div class="hw-rs-yp__track"><i data-hw-book-progress-fill style="width:' . esc_attr((string) $book) . '%"></i></div>'
                . '<p class="hw-rs-yp__line hw-rs-yp__line--meta"><span data-hw-time-spent aria-live="polite"></span>' . ($c['time_left'] !== '' ? '<span>' . esc_html(sprintf(__('%s left', 'default'), $c['time_left'])) . '</span>' : '') . '</p>'
                . '</div></div>');
            $right->appendChild($right_reader);

            $read_wrap = hw_room_story_fragment($dom, '<div class="hw-rs-ch" id="hw-rs-read" data-hw-rs-read>'
                . '<div class="hw-reader-stream" data-hw-reader-stream>' . $stream['section'] . '</div>'
                . '<nav class="hw-rs-ch__nav" aria-label="' . esc_attr__('Chapter navigation', 'default') . '">'
                . '<a data-hw-footer-prev href="' . esc_url($stream['prev_url'] !== '' ? $stream['prev_url'] : '#') . '"' . ($stream['prev_url'] === '' ? ' aria-disabled="true"' : '') . '>' . esc_html__('Prev', 'default') . '</a>'
                . '<a href="#hw-rs-top" data-hw-rs-top>' . esc_html__('Story', 'default') . '</a>'
                . '<a class="hw-rs-ch__next" data-hw-footer-next href="' . esc_url($stream['next_url'] !== '' ? $stream['next_url'] : '#') . '"' . ($stream['next_url'] === '' ? ' aria-disabled="true"' : '') . '>' . esc_html__('Continue', 'default') . '</a>'
                . '</nav></div>');

            // Fixed reader bar: the band collapses into it. Book % mirrors the reader's live value.
            $cover_src = '';
            if ($c['cover']) {
                $img = hw_room_story_one($xp, './/img', $c['cover']);
                $cover_src = $img ? (string) $img->getAttribute('src') : '';
            }
            $bar = hw_room_story_fragment($dom, '<div class="hw-rs-rbar" data-hw-rs-rbar role="region" aria-label="' . esc_attr__('Reading progress', 'default') . '">'
                . '<div class="hw-rs-rbar__in">'
                . '<a class="hw-rs-rbar__chip hw-rs-rbar__home" href="' . esc_url(home_url('/')) . '"><span aria-hidden="true">&lsaquo;</span> ' . esc_html__('Home', 'default') . '</a>'
                . '<a class="hw-rs-rbar__chip" href="#hw-rs-top" data-hw-rs-top>' . esc_html__('Story', 'default') . '</a>'
                . '<span class="hw-rs-rbar__slot" data-hw-rs-slot aria-hidden="true"></span>'
                . '<span class="hw-rs-rbar__title"><span class="hw-rs-rbar__story">' . esc_html((string) get_the_title($story_id)) . '</span><span class="hw-rs-rbar__dot" aria-hidden="true">&middot;</span><em data-hw-rs-rbar-ch>' . esc_html(sprintf(__('Chapter %d', 'default'), $stream['ord'])) . '</em></span>'
                . '<span class="hw-rs-rbar__pct" data-hw-book-progress-pct>' . esc_html((string) $book) . '%</span>'
                . '</div>'
                . '<div class="hw-rs-rbar__track" aria-hidden="true"><i data-hw-book-progress-fill style="width:' . esc_attr((string) $book) . '%"></i></div>'
                . '</div>'
                . '<div class="hw-rs-dock" data-hw-rs-dock aria-hidden="true">' . ($cover_src !== '' ? '<img src="' . esc_url($cover_src) . '" alt="" decoding="async">' : '') . '</div>'
                . '<div class="hw-rs-bandbg" data-hw-rs-bandbg aria-hidden="true" style="--hw-rs-tint:' . esc_attr($tint) . '"></div>');
        }

        $shell->appendChild($left);
        $shell->appendChild($main);
        $shell->appendChild($right);
        if ($read_wrap) {
            $shell->appendChild($read_wrap);
        }
        if ($bar) {
            // Inside the reader root so the stream script updates its book % and fill.
            $shell->insertBefore($bar, $shell->firstChild);
        }

        $short = $is_new ? __('Start', 'default') : __('Continue', 'default');
        $pbar = hw_room_story_fragment($dom, '<div class="hw-rs-pbar">'
            . '<a class="hw-rs-pbar__go" href="' . esc_url((string) $c['read_href']) . '" data-hw-rs-go>' . esc_html($short) . '</a>'
            . '<button type="button" data-hw-rs-open="boost">' . esc_html__('Boost', 'default') . '</button>'
            . '<button type="button" data-hw-rs-open="tip">' . esc_html__('Tip', 'default') . '</button>'
            . '</div><div class="hw-rs-sheet-back" data-hw-rs-sheet-back></div>');

        $modals = $el($dom, 'div', 'hw-rs-modals');
        $modal_nodes = $xp->query('.//*[@data-hw-cover-modal or @data-hw-description-modal or @data-hw-rating-modal]', $section);
        if ($modal_nodes) {
            foreach (iterator_to_array($modal_nodes) as $modal) {
                if ($modal instanceof DOMElement) {
                    $modals->appendChild($modal);
                }
            }
        }

        $anchor = $el($dom, 'span', 'hw-rs-top');
        $anchor->setAttribute('id', 'hw-rs-top');
        $anchor->setAttribute('aria-hidden', 'true');

        // Everything else in the legacy section (old hero rows) goes.
        foreach (iterator_to_array($section->childNodes) as $child) {
            $section->removeChild($child);
        }
        $section->appendChild($anchor);
        $section->appendChild($band);
        $section->appendChild($shell);
        $section->appendChild($pbar);
        $section->appendChild($modals);

        $out = $dom->saveHTML($section);
        return is_string($out) ? $out : '';
    }
}

if (!function_exists('hw_room_story_band_reader_config')) {
    /**
     * window.HearthWriteChapterReader for the embedded stream. Same keys the
     * chapter page localizes in functions.php, so likes, discussion and REST
     * streaming behave the same.
     *
     * @return array<string,mixed>
     */
    function hw_room_story_band_reader_config() {
        return [
            'assetVersion' => kchw_hw_child_asset_ver('JS/HearthWriteChapterReader.js'),
            'scriptHandle' => 'kchw-hw-chapter-reader',
            'scriptSrc' => kchw_hw_child_asset_uri('JS/HearthWriteChapterReader.js'),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'likeNonce' => wp_create_nonce('hw_story_nonce'),
            'discussionNonce' => wp_create_nonce('hw_story_nonce'),
            'afterNumber' => __('through chapter', 'default'),
            'restBase' => esc_url_raw(rest_url('hearthwrite/v1/chapter-reader/')),
            'nextLabel' => __('Continue to Next Chapter', 'default'),
            'discussionLabel' => __('Discussion', 'default'),
            'discussionCta' => __('Join the conversation', 'default'),
            'discussionActions' => [
                'getComments' => 'hw_get_chapter_comments',
                'submitComment' => 'hw_submit_chapter_comment',
                'voteComment' => 'hw_vote_chapter_comment',
                'deleteComment' => 'hw_delete_chapter_comment',
                'reportComment' => 'hw_moderation_report',
                'getEmoji' => 'hw_get_chapter_emoji_reactions',
                'setEmoji' => 'hw_set_chapter_emoji_reaction',
            ],
            'icons' => [
                'clock' => function_exists('hw_icon') ? hw_icon('clock', 'hw-chapter-main__meta-icon') : '◷',
                'calendar' => function_exists('hw_icon') ? hw_icon('calendar', 'hw-chapter-main__meta-icon') : '◉',
                'heart' => function_exists('hw_icon') ? hw_icon('heart', 'hw-chapter-main__meta-icon') : '♡',
                'comment' => function_exists('hw_icon') ? hw_icon('comment', 'hw-chapter-main__meta-icon') : '💬',
                'bookmark' => function_exists('hw_icon') ? hw_icon('bookmark', 'hw-chapter-main__meta-icon') : '⟡',
            ],
            'bookmarkSavedLabel' => __('Bookmark saved', 'default'),
            'bookmarkPlaceLabel' => __('Place bookmark here', 'default'),
            'bookmarkResumePrompt' => __('Resume from bookmarked location?', 'default'),
            'bookmarkResumeYes' => __('Resume', 'default'),
            'bookmarkResumeDismiss' => __('Dismiss', 'default'),
            'libraryInLabel' => __('In Library', 'default'),
            'libraryAddLabel' => __('Add to Library', 'default'),
        ];
    }
}

if (!function_exists('hw_room_story_band_enqueue')) {
    /**
     * Band A assets, called from hw_room_story_enqueue() (story singular, Room on).
     *
     * Adds the band sheet, the chapter stream script (no reader CSS: the band
     * sheet styles the embedded chapter, so reader rules never touch the story
     * page), the discussion client, and the scroll controller.
     *
     * @return void
     */
    function hw_room_story_band_enqueue() {
        if (!hw_room_story_band_enabled()) {
            return;
        }
        wp_enqueue_style(
            'kchw-hw-room-story-band',
            kchw_hw_child_asset_uri('CSS/HearthWriteRoomStoryBand.css'),
            ['kchw-hw-room-story'],
            kchw_hw_child_asset_ver('CSS/HearthWriteRoomStoryBand.css')
        );
        // WPCode may enqueue its own reader; the child theme owns it (same as the chapter page).
        wp_dequeue_script('hw-chapter-reader');
        wp_deregister_script('hw-chapter-reader');
        wp_enqueue_script(
            'kchw-hw-chapter-reader',
            kchw_hw_child_asset_uri('JS/HearthWriteChapterReader.js'),
            [],
            kchw_hw_child_asset_ver('JS/HearthWriteChapterReader.js'),
            true
        );
        wp_enqueue_script(
            'kchw-hw-chapter-discussion',
            kchw_hw_child_asset_uri('JS/HearthWriteChapterDiscussionReader.js'),
            ['kchw-hw-chapter-reader'],
            kchw_hw_child_asset_ver('JS/HearthWriteChapterDiscussionReader.js'),
            true
        );
        wp_localize_script('kchw-hw-chapter-reader', 'HearthWriteChapterReader', hw_room_story_band_reader_config());
        wp_enqueue_script(
            'kchw-hw-room-story-band',
            kchw_hw_child_asset_uri('JS/HearthWriteRoomStoryBand.js'),
            ['kchw-hw-room-story', 'kchw-hw-chapter-reader'],
            kchw_hw_child_asset_ver('JS/HearthWriteRoomStoryBand.js'),
            true
        );
        wp_localize_script('kchw-hw-room-story-band', 'HWRoomStoryBand', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
        ]);
    }
}
