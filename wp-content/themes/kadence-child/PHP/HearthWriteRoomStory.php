<?php
/**
 * Room story page (r5 Contents-first).
 *
 * Gated on hw_room_surface_enabled('story'). Flag off never calls this file's
 * renderer, so the legacy story hero markup is unchanged.
 *
 * The page reuses the existing hero HTML (same data attributes, modals, TOC,
 * reviews, art, and community) and only rearranges it. Boost still posts to
 * hw_ad_campaign_contribute. Tips post to the existing hw_create_tip_checkout
 * action, which spends hard Embers through hw_monetization_tip_embers.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_room_story_enabled')) {
    /**
     * Room story surface on for this request.
     *
     * @return bool
     */
    function hw_room_story_enabled() {
        return function_exists('hw_room_surface_enabled') && hw_room_surface_enabled('story');
    }
}

if (!function_exists('hw_room_story_render')) {
    /**
     * Legacy hero HTML, rearranged for the Room. Empty string falls through.
     *
     * @param mixed $atts
     * @return string
     */
    function hw_room_story_render($atts = []) {
        if (!empty($GLOBALS['hw_room_story_passthrough'])) {
            return '';
        }
        $GLOBALS['hw_room_story_passthrough'] = true;
        $legacy = function_exists('hw_story_hero_shortcode_html') ? hw_story_hero_shortcode_html($atts) : '';
        $GLOBALS['hw_room_story_passthrough'] = false;
        if (!is_string($legacy) || strpos($legacy, 'hw-story-page') === false) {
            return is_string($legacy) ? $legacy : '';
        }
        try {
            $composed = hw_room_story_compose($legacy);
        } catch (Throwable $e) {
            $composed = '';
        }
        return is_string($composed) && $composed !== '' ? $composed : $legacy;
    }
}

if (!function_exists('hw_room_story_enqueue')) {
    /**
     * Retired (Clay S5 owns the story page): no-op unless hw_room_story_assets_enabled is true.
     *
     * @return void
     */
    function hw_room_story_enqueue() {
        if (!apply_filters('hw_room_story_assets_enabled', false) || !function_exists('is_singular') || !is_singular('story') || !hw_room_story_enabled()) {
            return;
        }
        if (!function_exists('kchw_hw_child_asset_uri') || !function_exists('kchw_hw_child_asset_ver')) {
            return;
        }
        $css_deps = [];
        foreach (['kchw-hw-story-page', 'kchw-hw-room-tokens', 'kchw-hw-room'] as $handle) {
            if (wp_style_is($handle, 'registered') || wp_style_is($handle, 'enqueued')) {
                $css_deps[] = $handle;
            }
        }
        wp_enqueue_style(
            'kchw-hw-room-story',
            kchw_hw_child_asset_uri('CSS/HearthWriteRoomStory.css'),
            $css_deps,
            kchw_hw_child_asset_ver('CSS/HearthWriteRoomStory.css')
        );
        $js_deps = [];
        if (wp_script_is('kchw-hw-story-frontend', 'registered') || wp_script_is('kchw-hw-story-frontend', 'enqueued')) {
            $js_deps[] = 'kchw-hw-story-frontend';
        }
        wp_enqueue_script(
            'kchw-hw-room-story',
            kchw_hw_child_asset_uri('JS/HearthWriteRoomStory.js'),
            $js_deps,
            kchw_hw_child_asset_ver('JS/HearthWriteRoomStory.js'),
            true
        );
        if (function_exists('hw_room_story_band_enqueue')) {
            hw_room_story_band_enqueue();
        }
    }
}
add_action('wp_enqueue_scripts', 'hw_room_story_enqueue', 102);

if (!function_exists('hw_room_story_one')) {
    /**
     * @param DOMXPath        $xp
     * @param string          $query
     * @param DOMNode|null    $ctx
     * @return DOMElement|null
     */
    function hw_room_story_one(DOMXPath $xp, $query, $ctx = null) {
        $nodes = $ctx ? $xp->query($query, $ctx) : $xp->query($query);
        if (!$nodes || $nodes->length < 1) {
            return null;
        }
        $node = $nodes->item(0);
        return $node instanceof DOMElement ? $node : null;
    }
}

if (!function_exists('hw_room_story_text')) {
    /**
     * @param DOMNode|null $node
     * @return string
     */
    function hw_room_story_text($node) {
        if (!$node) {
            return '';
        }
        $text = preg_replace('/\s+/u', ' ', (string) $node->textContent);
        return trim(is_string($text) ? $text : '');
    }
}

if (!function_exists('hw_room_story_drop')) {
    /**
     * Remove matched nodes. Room composer only; flag-off HTML is never parsed here.
     *
     * @param DOMXPath       $xp
     * @param string         $query
     * @param DOMNode|null   $ctx
     * @return void
     */
    function hw_room_story_drop(DOMXPath $xp, $query, $ctx = null) {
        $nodes = $ctx ? $xp->query($query, $ctx) : $xp->query($query);
        if (!$nodes) {
            return;
        }
        foreach (iterator_to_array($nodes) as $node) {
            if ($node instanceof DOMNode && $node->parentNode) {
                $node->parentNode->removeChild($node);
            }
        }
    }
}

if (!function_exists('hw_room_story_strip_labels')) {
    /**
     * Section titles stay. Nested eyebrows, kickers, taglines, and captions go.
     *
     * @param DOMXPath $xp
     * @param array    $panels
     * @return void
     */
    function hw_room_story_strip_labels(DOMXPath $xp, array $panels) {
        $head = 'contains(concat(" ", normalize-space(@class), " "), " hw-section-head ")';
        if (!empty($panels['contents'])) {
            hw_room_story_drop($xp, './/*[' . $head . ']//p', $panels['contents']);
        }
        if (!empty($panels['reviews'])) {
            $reviews = $panels['reviews'];
            hw_room_story_drop($xp, './/*[' . $head . ']//h2', $reviews);
            hw_room_story_drop($xp, './/*[' . $head . ']//p', $reviews);
            hw_room_story_drop($xp, './/*[contains(concat(" ", normalize-space(@class), " "), " hw-featured-head ")]', $reviews);
            hw_room_story_drop($xp, './/*[contains(concat(" ", normalize-space(@class), " "), " hw-featured-kicker ")]', $reviews);
            $wraps = $xp->query('.//*[' . $head . ']/div', $reviews);
            if ($wraps) {
                foreach (iterator_to_array($wraps) as $wrap) {
                    if (!$wrap instanceof DOMElement) {
                        continue;
                    }
                    $inner = $xp->query('.//*', $wrap);
                    if (hw_room_story_text($wrap) === '' && (!$inner || $inner->length === 0) && $wrap->parentNode) {
                        $wrap->parentNode->removeChild($wrap);
                    }
                }
            }
        }
        if (!empty($panels['art'])) {
            $art = $panels['art'];
            hw_room_story_drop($xp, './/*[contains(concat(" ", normalize-space(@class), " "), " hw-story-art__gallery ")]/h2', $art);
            hw_room_story_drop($xp, './/*[contains(concat(" ", normalize-space(@class), " "), " hw-story-art__lede ")]', $art);
            hw_room_story_drop($xp, './/*[contains(concat(" ", normalize-space(@class), " "), " hw-story-art__cta-copy ")]/p', $art);
        }
        if (!empty($panels['community'])) {
            $community = $panels['community'];
            hw_room_story_drop($xp, './/*[contains(concat(" ", normalize-space(@class), " "), " hw-community__empty-kicker ")]', $community);
            $kickers = $xp->query('.//*[contains(concat(" ", normalize-space(@class), " "), " hw-community__kicker ")]', $community);
            if ($kickers) {
                foreach (iterator_to_array($kickers) as $kicker) {
                    $copy = $kicker->parentNode;
                    if ($copy instanceof DOMElement) {
                        hw_room_story_drop($xp, './h2[contains(concat(" ", normalize-space(@class), " "), " hw-community__title ")]', $copy);
                        hw_room_story_drop($xp, './p[contains(concat(" ", normalize-space(@class), " "), " hw-community__lede ") and not(contains(concat(" ", normalize-space(@class), " "), " hw-community__lede--meta "))]', $copy);
                    }
                    if ($kicker->parentNode) {
                        $kicker->parentNode->removeChild($kicker);
                    }
                    $hero = $copy instanceof DOMElement ? $copy->parentNode : null;
                    if (!$hero instanceof DOMElement) {
                        continue;
                    }
                    $links = hw_room_story_one($xp, './/*[contains(concat(" ", normalize-space(@class), " "), " hw-community__links ")]', $hero);
                    if ($links && $hero->parentNode) {
                        $hero->parentNode->insertBefore($links, $hero);
                    }
                    if (hw_room_story_text($hero) === '' && $hero->parentNode) {
                        $hero->parentNode->removeChild($hero);
                    }
                }
            }
        }
    }
}

if (!function_exists('hw_room_story_notes_have_body')) {
    /**
     * True when author notes have text or media. An empty heading is not a section.
     *
     * @param DOMXPath   $xp
     * @param DOMElement $notes
     * @return bool
     */
    function hw_room_story_notes_have_body(DOMXPath $xp, DOMElement $notes) {
        $body = hw_room_story_one($xp, './/*[contains(concat(" ", normalize-space(@class), " "), " hw-content ")]', $notes);
        if (!$body) {
            return false;
        }
        if (hw_room_story_text($body) !== '') {
            return true;
        }
        $media = $xp->query('.//img|.//iframe|.//video|.//audio|.//figure', $body);
        return $media && $media->length > 0;
    }
}

if (!function_exists('hw_room_story_el')) {
    /**
     * @param DOMDocument $dom
     * @param string      $tag
     * @param string      $class
     * @param string|null $text
     * @return DOMElement
     */
    function hw_room_story_el(DOMDocument $dom, $tag, $class = '', $text = null) {
        $el = $dom->createElement($tag);
        if ($class !== '') {
            $el->setAttribute('class', $class);
        }
        if ($text !== null) {
            $el->appendChild($dom->createTextNode($text));
        }
        return $el;
    }
}

if (!function_exists('hw_room_story_append_class')) {
    /**
     * @param DOMElement $el
     * @param string     $class
     * @return void
     */
    function hw_room_story_append_class(DOMElement $el, $class) {
        $have = preg_split('/\s+/', trim($el->getAttribute('class'))) ?: [];
        if (!in_array($class, $have, true)) {
            $have[] = $class;
        }
        $el->setAttribute('class', trim(implode(' ', array_filter($have))));
    }
}

if (!function_exists('hw_room_story_fragment')) {
    /**
     * @param DOMDocument $dom
     * @param string      $html
     * @return DOMDocumentFragment
     */
    function hw_room_story_fragment(DOMDocument $dom, $html) {
        $frag = $dom->createDocumentFragment();
        $tmp = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $tmp->loadHTML('<?xml encoding="utf-8"?><div id="hw-rs-frag">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new DOMXPath($tmp);
        $wrap = hw_room_story_one($xp, '//*[@id="hw-rs-frag"]');
        if (!$wrap) {
            return $frag;
        }
        foreach (iterator_to_array($wrap->childNodes) as $child) {
            $frag->appendChild($dom->importNode($child, true));
        }
        return $frag;
    }
}

if (!function_exists('hw_room_story_same_url')) {
    /**
     * Compare two URLs by path and query, ignoring host and a trailing slash.
     *
     * @param string $a
     * @param string $b
     * @return bool
     */
    function hw_room_story_same_url($a, $b) {
        $norm = static function ($url) {
            $url = trim((string) $url);
            if ($url === '' || $url === '#') {
                return '';
            }
            $path = wp_parse_url($url, PHP_URL_PATH);
            $query = wp_parse_url($url, PHP_URL_QUERY);
            $path = is_string($path) ? untrailingslashit($path) : '';
            if ($path === '') {
                $path = untrailingslashit($url);
            }
            return $path . (is_string($query) && $query !== '' ? '?' . $query : '');
        };
        $left = $norm($a);
        $right = $norm($b);
        return $left !== '' && $left === $right;
    }
}

if (!function_exists('hw_room_story_is_chapter_href')) {
    /**
     * A real chapter permalink: not empty, not an in-page hash, not the story itself.
     *
     * @param string $href
     * @param string $story_href
     * @return bool
     */
    function hw_room_story_is_chapter_href($href, $story_href) {
        $href = trim((string) $href);
        if ($href === '' || $href === '#' || strpos($href, '#') === 0) {
            return false;
        }
        if ($story_href !== '' && hw_room_story_same_url($href, $story_href)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('hw_room_story_fact')) {
    /**
     * @param DOMDocument $dom
     * @param string      $value
     * @param string      $label
     * @return DOMElement
     */
    function hw_room_story_fact(DOMDocument $dom, $value, $label) {
        $cell = hw_room_story_el($dom, 'div');
        $cell->appendChild(hw_room_story_el($dom, 'span', '', $label));
        $cell->appendChild(hw_room_story_el($dom, 'strong', '', $value !== '' ? $value : '—'));
        return $cell;
    }
}

if (!function_exists('hw_room_story_compose')) {
    /**
     * Rearrange one legacy story page into the r5 three-column layout.
     *
     * @param string $html
     * @return string
     */
    function hw_room_story_compose($html) {
        $script = '';
        if (preg_match('#<script id="hw-inline-polish-v2-script">.*?</script>#s', $html, $match)) {
            $script = $match[0];
            $html = str_replace($match[0], '', $html);
        }

        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xp = new DOMXPath($dom);
        $section = hw_room_story_one($xp, '//section[contains(concat(" ", normalize-space(@class), " "), " hw-story-page ")]');
        if (!$section) {
            return '';
        }

        $story_id = (int) $section->getAttribute('data-story-id');
        $cover = hw_room_story_one($xp, './/button[contains(@class,"hw-cover-zoom-trigger")]', $section);
        $title = hw_room_story_one($xp, './/h1[contains(@class,"hw-story-title")]', $section);
        $meta = hw_room_story_one($xp, './/*[contains(@class,"hw-title-meta")]', $section);
        $author = hw_room_story_one($xp, './/*[contains(@class,"hw-story-author")]', $section);
        $tax = hw_room_story_one($xp, './/*[contains(@class,"hw-tax-row")]', $section);
        $summary = hw_room_story_one($xp, './/*[contains(@class,"hw-story-summary-wrap")]', $section);
        $read = hw_room_story_one($xp, './/a[contains(@class,"hw-primary-btn")]', $section);
        $follow = hw_room_story_one($xp, './/*[@data-hw-action="toggle-interaction"][@data-type="follow"]', $section);
        $status = hw_room_story_one($xp, './/*[@data-hw-reader-status]', $section);
        $progress = hw_room_story_one($xp, './/*[contains(@class,"hw-hero-progress")]', $section);
        $lists = hw_room_story_one($xp, './/*[@data-hw-custom-lists]', $section);
        $report = hw_room_story_one($xp, './/*[@data-hw-trust-report]', $section);
        $support = hw_room_story_one($xp, './/a[contains(@class,"hw-support-link")]', $section);
        $boost = hw_room_story_one($xp, './/*[@data-hw-story-boost]', $section);
        $rating = hw_room_story_one($xp, './/*[contains(@class,"hw-side-card--hero-rating")]', $section);
        $bars = hw_room_story_one($xp, './/*[contains(@class,"hw-rating-bars")]', $section);
        $meter = hw_room_story_one($xp, './/*[contains(@class,"hw-recommend-meter")]', $section);
        $ledger = hw_room_story_one($xp, './/*[contains(@class,"hw-story-ledger")]', $section);
        $tags = hw_room_story_one($xp, './/*[contains(@class,"hw-tag-row")]', $section);
        $tag_empty = hw_room_story_one($xp, './/*[contains(@class,"hw-tropes-card")]//p[contains(@class,"hw-empty")]', $section);
        $fans = hw_room_story_one($xp, './/*[contains(@class,"hw-top-fans-row")]', $section);
        $ach = hw_room_story_one($xp, './/*[contains(@class,"hw-about-achievements")]', $section);
        $notes = hw_room_story_one($xp, './/*[contains(@class,"hw-synopsis-card")]', $section);
        $chapters = hw_room_story_one($xp, './/section[@data-panel="chapters"]', $section);
        $reviews = hw_room_story_one($xp, './/section[@data-panel="reviews"]', $section);
        $stats = hw_room_story_one($xp, './/section[@data-panel="stats"]', $section);
        $art = hw_room_story_one($xp, './/section[@data-panel="art"]', $section);
        $community = hw_room_story_one($xp, './/section[@data-panel="community"]', $section);

        $pct = 0;
        $read_time = '';
        $time_left = '';
        if ($progress) {
            $pct_node = hw_room_story_one($xp, './/*[contains(@class,"hw-hero-progress-head")]//strong', $progress);
            $pct = (int) preg_replace('/\D+/', '', hw_room_story_text($pct_node));
            $meta_spans = $xp->query('.//*[contains(@class,"hw-hero-progress-meta")]//span', $progress);
            if ($meta_spans) {
                foreach ($meta_spans as $span) {
                    $bit = hw_room_story_text($span);
                    if (stripos($bit, 'Estimated total:') === 0) {
                        $read_time = trim(substr($bit, strlen('Estimated total:')));
                    } elseif (stripos($bit, 'Time left:') === 0) {
                        $time_left = trim(substr($bit, strlen('Time left:')));
                    }
                }
            }
            $head = hw_room_story_one($xp, './/*[contains(@class,"hw-hero-progress-head")]', $progress);
            if ($head) {
                while ($head->firstChild) {
                    $head->removeChild($head->firstChild);
                }
                $line = $pct > 0
                    ? ($pct . '% · ' . ($time_left !== '' ? $time_left . ' left' : 'in progress'))
                    : ('Not started' . ($read_time !== '' ? ' · ' . $read_time . ' to read' : ''));
                $head->appendChild(hw_room_story_el($dom, 'span', '', $line));
            }
        }

        $chapter_no = '';
        $last = hw_room_story_one($xp, './/*[@data-last-read="1"]', $section);
        if ($last) {
            $chapter_no = trim($last->getAttribute('data-number'));
        }
        $read_states = $xp->query('.//*[contains(@class,"hw-chapter-read-state-last_read")]', $section);
        if ($read_states) {
            foreach ($read_states as $state) {
                if ($state instanceof DOMElement) {
                    while ($state->firstChild) {
                        $state->removeChild($state->firstChild);
                    }
                    $state->appendChild($dom->createTextNode('Resume'));
                }
            }
        }

        $cta = 'Start reading';
        if ($chapter_no !== '') {
            $cta = 'Continue · Ch. ' . $chapter_no;
        } elseif ($pct > 0) {
            $cta = 'Continue';
        }
        // Same resolver as the legacy hero (hw_get_continue_reading_url):
        // the reader's last published chapter, else the earliest published
        // chapter. Never the Contents anchor. The hero link already carries
        // that URL; call the resolver only when it does not.
        $story_link = $story_id > 0 ? (string) get_permalink($story_id) : '';
        if (!is_string($story_link)) {
            $story_link = '';
        }
        $read_href = $read ? trim((string) $read->getAttribute('href')) : '';
        if (!hw_room_story_is_chapter_href($read_href, $story_link) && $story_id > 0 && function_exists('hw_get_continue_reading_url')) {
            $read_href = (string) hw_get_continue_reading_url($story_id);
        }
        if (!hw_room_story_is_chapter_href($read_href, $story_link)) {
            $toc_href = '';
            $last_link = hw_room_story_one($xp, './/*[@data-last-read="1"]//a[contains(@class,"hw-chapter-main")]', $section);
            if ($last_link) {
                $toc_href = trim($last_link->getAttribute('href'));
            }
            if (!hw_room_story_is_chapter_href($toc_href, $story_link)) {
                $first_link = hw_room_story_one($xp, './/a[contains(@class,"hw-chapter-main")]', $section);
                $toc_href = $first_link ? trim($first_link->getAttribute('href')) : '';
            }
            if (hw_room_story_is_chapter_href($toc_href, $story_link)) {
                $read_href = $toc_href;
            } elseif ($story_link !== '') {
                $read_href = $story_link;
            }
        }
        if ($read) {
            $read->setAttribute('href', $read_href);
            while ($read->firstChild) {
                $read->removeChild($read->firstChild);
            }
            $read->appendChild($dom->createTextNode($cta));
            hw_room_story_append_class($read, 'hw-rs-read');
        }

        $status_label = $status ? hw_room_story_one($xp, './/*[@data-hw-status-label]', $status) : null;
        if ($status_label && ($status_label->getAttribute('data-status') === '' || $status_label->getAttribute('data-status') === 'none')) {
            while ($status_label->firstChild) {
                $status_label->removeChild($status_label->firstChild);
            }
            $status_label->appendChild($dom->createTextNode(__('Want to Read', 'default')));
        }

        if ($lists) {
            $list_label = hw_room_story_one($xp, './/*[contains(@class,"hw-action-label")]', $lists);
            if ($list_label) {
                while ($list_label->firstChild) {
                    $list_label->removeChild($list_label->firstChild);
                }
                $list_label->appendChild($dom->createTextNode(__('Add to list', 'default')));
            }
        }

        $chapter_total = '';
        $total_node = hw_room_story_one($xp, './/*[@data-hw-toc-chapter-total]', $section);
        if ($total_node) {
            $chapter_total = hw_room_story_text($total_node);
        }
        $written = 0;
        $review_cards = $xp->query('.//section[@data-panel="reviews"]//*[@data-review-written="1"]', $section);
        if ($review_cards) {
            $written = (int) $review_cards->length;
        }

        $freq_label = '';
        if ($stats) {
            $freq_small = hw_room_story_one($xp, './/strong[normalize-space()="Update Frequency"]/following-sibling::small[1]', $stats);
            $freq_label = hw_room_story_text($freq_small);
            if ($freq_label === '') {
                $freq_span = hw_room_story_one($xp, './/strong[normalize-space()="Update Frequency"]/following-sibling::span[1]', $stats);
                $freq_label = hw_room_story_text($freq_span);
            }
        }

        $author_name = '';
        $author_href = '';
        if ($author) {
            $author_link = hw_room_story_one($xp, './/a', $author);
            if ($author_link) {
                $author_name = hw_room_story_text($author_link);
                $author_href = $author_link->getAttribute('href');
            }
        }

        $rating_count_node = $rating ? hw_room_story_one($xp, './/*[contains(@class,"hw-rating-review-count")]', $rating) : null;
        $rating_count_text = hw_room_story_text($rating_count_node);
        $no_ratings = $rating_count_text === '' || preg_match('/^0\s+rating/i', $rating_count_text) === 1;
        if ($rating && $rating_count_node) {
            while ($rating_count_node->firstChild) {
                $rating_count_node->removeChild($rating_count_node->firstChild);
            }
            if ($no_ratings) {
                $rating_count_node->appendChild($dom->createTextNode(__('No ratings yet', 'default')));
                hw_room_story_append_class($rating, 'is-empty');
                $score = hw_room_story_one($xp, './/*[contains(@class,"hw-side-rating-score")]', $rating);
                if ($score) {
                    hw_room_story_append_class($score, 'is-empty');
                }
            } else {
                $line = $rating_count_text;
                if ($written > 0) {
                    $line .= ' · ' . sprintf(_n('%s review', '%s reviews', $written, 'default'), number_format_i18n($written));
                }
                $rating_count_node->appendChild($dom->createTextNode($line));
            }
        }

        if ($chapters) {
            $toc_title = hw_room_story_one($xp, './/h2', $chapters);
            if ($toc_title && stripos(hw_room_story_text($toc_title), 'table of contents') !== false) {
                while ($toc_title->firstChild) {
                    $toc_title->removeChild($toc_title->firstChild);
                }
                $toc_title->appendChild($dom->createTextNode(__('Contents', 'default')));
            }
        }

        $panels = [
            'contents' => $chapters,
            'reviews' => $reviews,
            'stats' => $stats,
            'art' => $art,
            'community' => $community,
        ];
        foreach ($panels as $key => $panel) {
            if (!$panel) {
                continue;
            }
            hw_room_story_append_class($panel, 'is-active');
            hw_room_story_append_class($panel, 'hw-rs-sec');
            hw_room_story_append_class($panel, 'hw-rs-sec--' . $key);
            $panel->setAttribute('id', 'hw-rs-' . $key);
            $heading = $key === 'contents' ? '' : ucfirst($key);
            if ($heading !== '') {
                $exists = false;
                $heads = $xp->query('./h2', $panel);
                if ($heads) {
                    foreach ($heads as $head_node) {
                        if (strcasecmp(hw_room_story_text($head_node), $heading) === 0) {
                            $exists = true;
                        }
                    }
                }
                if (!$exists) {
                    $panel->insertBefore(hw_room_story_el($dom, 'h2', 'hw-rs-sec-title', $heading), $panel->firstChild);
                }
            }
        }
        hw_room_story_strip_labels($xp, $panels);

        $bps = function_exists('hw_monetization_fee_bps_tips') ? (int) hw_monetization_fee_bps_tips() : 2000;
        $author_pct = (int) round((10000 - max(0, min(10000, $bps))) / 100);
        $logged_in = is_user_logged_in();
        $permalink = $story_id > 0 ? get_permalink($story_id) : home_url('/');
        $login_url = wp_login_url(is_string($permalink) ? $permalink : home_url('/'));
        $wallet = home_url('/wallet/');
        $nonce = wp_create_nonce('hw_story_nonce');

        hw_room_story_append_class($section, 'hw-story-page--room');
        $section->setAttribute('data-hw-room-owned', 'story');
        $section->setAttribute('data-hw-rs-ajax', admin_url('admin-ajax.php'));
        $section->setAttribute('data-hw-rs-nonce', $nonce);
        $section->setAttribute('data-hw-rs-logged', $logged_in ? '1' : '0');
        $section->setAttribute('data-hw-rs-login', $login_url);
        $section->setAttribute('data-hw-rs-wallet', $wallet);

        // Everything the layouts need, collected once.
        $ctx = compact(
            'story_id', 'cover', 'title', 'meta', 'author', 'tax', 'summary', 'read', 'follow', 'status',
            'progress', 'lists', 'report', 'support', 'boost', 'rating', 'bars', 'meter', 'ledger', 'tags',
            'tag_empty', 'fans', 'ach', 'notes', 'panels', 'pct', 'read_time', 'time_left', 'chapter_no',
            'cta', 'read_href', 'chapter_total', 'written', 'freq_label', 'author_name', 'author_href',
            'no_ratings', 'author_pct', 'logged_in', 'login_url', 'wallet'
        );
        if (function_exists('hw_room_story_band_enabled') && hw_room_story_band_enabled() && function_exists('hw_room_story_compose_band')) {
            $band_html = hw_room_story_compose_band($dom, $xp, $section, $ctx);
            return $band_html !== '' ? $band_html . $script : '';
        }

        $shell = hw_room_story_el($dom, 'div', 'hw-rs');
        $left = hw_room_story_el($dom, 'aside', 'hw-rs-left');
        $left->setAttribute('aria-label', __('Story', 'default'));
        $main = hw_room_story_el($dom, 'div', 'hw-rs-main');
        $right = hw_room_story_el($dom, 'aside', 'hw-rs-right');
        $right->setAttribute('aria-label', __('Rating and support', 'default'));

        $cover_wrap = hw_room_story_el($dom, 'div', 'hw-rs-cover');
        if ($cover) {
            $cover_wrap->appendChild($cover);
        }
        $left->appendChild($cover_wrap);
        if ($title) {
            hw_room_story_append_class($title, 'hw-rs-title');
            $left->appendChild($title);
        }
        if ($meta) {
            hw_room_story_append_class($meta, 'hw-rs-meta');
            $left->appendChild($meta);
        }
        if ($author) {
            hw_room_story_append_class($author, 'hw-rs-by');
            $left->appendChild($author);
        }
        if ($rating) {
            $mrate = hw_room_story_el($dom, 'div', 'hw-rs-mrate');
            $score = hw_room_story_one($xp, './/*[contains(@class,"hw-side-rating-score")]', $rating);
            $stars = hw_room_story_one($xp, './/*[contains(@class,"hw-side-rating-stars")]', $rating);
            if ($score) {
                $mrate->appendChild($score->cloneNode(true));
            }
            if ($stars) {
                $mrate->appendChild($stars->cloneNode(true));
            }
            if ($rating_count_node) {
                $mrate->appendChild($rating_count_node->cloneNode(true));
            }
            $left->appendChild($mrate);
        }
        if ($read) {
            $left->appendChild($read);
        }
        $pair = hw_room_story_el($dom, 'div', 'hw-rs-pair');
        if ($follow) {
            $pair->appendChild($follow);
        }
        if ($status) {
            $pair->appendChild($status);
        }
        if ($progress) {
            hw_room_story_append_class($progress, 'hw-rs-progress');
            $left->appendChild($progress);
            $track = hw_room_story_one($xp, './/*[contains(@class,"hw-hero-progress-track")]', $progress);
            $progress_head = hw_room_story_one($xp, './/*[contains(@class,"hw-hero-progress-head")]', $progress);
            if ($progress_head && $progress_head->parentNode === $progress) {
                $progress->insertBefore($pair, $progress_head);
            } elseif ($track) {
                $progress->insertBefore($pair, $track);
            } else {
                $progress->appendChild($pair);
            }
        } else {
            $left->appendChild($pair);
        }
        $util = hw_room_story_el($dom, 'div', 'hw-rs-util');
        $share = hw_room_story_el($dom, 'button', 'hw-rs-util__btn', __('Share', 'default'));
        $share->setAttribute('type', 'button');
        $share->setAttribute('data-hw-rs-share', '1');
        $util->appendChild($share);
        if ($lists) {
            $util->appendChild($lists);
        }
        if ($report) {
            $util->appendChild($report);
        }
        $left->appendChild($util);

        $jump = hw_room_story_el($dom, 'nav', 'hw-rs-jump');
        $jump->setAttribute('aria-label', __('On this page', 'default'));
        $jump_items = [
            ['about', __('About', 'default'), ''],
            ['contents', __('Contents', 'default'), $chapter_total],
            ['reviews', __('Reviews', 'default'), $written > 0 ? (string) $written : ''],
            ['stats', __('Stats', 'default'), ''],
        ];
        if ($art) {
            $jump_items[] = ['art', __('Art', 'default'), ''];
        }
        $jump_items[] = ['community', __('Community', 'default'), ''];
        foreach ($jump_items as $index => $item) {
            $link = hw_room_story_el($dom, 'a', $index === 0 ? 'is-on' : '', $item[1]);
            $link->setAttribute('href', '#hw-rs-' . $item[0]);
            $link->setAttribute('data-hw-rs-jump', $item[0]);
            if ($item[2] !== '') {
                $link->appendChild(hw_room_story_el($dom, 'i', '', $item[2]));
            }
            $jump->appendChild($link);
        }
        $main->appendChild($jump);

        $about = hw_room_story_el($dom, 'section', 'hw-rs-about');
        $about->setAttribute('id', 'hw-rs-about');
        $lead = hw_room_story_el($dom, 'div', 'hw-rs-lead');
        if ($summary) {
            $lead->appendChild($summary);
        }
        $chips = hw_room_story_el($dom, 'div', 'hw-rs-chips');
        if ($tax) {
            $chips->appendChild($tax);
        }
        if ($tags) {
            $chips->appendChild($tags);
        } elseif ($tag_empty) {
            $chips->appendChild($tag_empty);
        }
        $lead->appendChild($chips);
        $about->appendChild($lead);

        $details = hw_room_story_el($dom, 'div', 'hw-rs-details');
        $details->appendChild(hw_room_story_el($dom, 'h2', 'hw-rs-details-title', __('Details', 'default')));
        $facts = hw_room_story_el($dom, 'div', 'hw-rs-facts');
        $fact_map = [];
        if ($ledger) {
            foreach (iterator_to_array($ledger->childNodes) as $cell) {
                if (!$cell instanceof DOMElement) {
                    continue;
                }
                $label_node = hw_room_story_one($xp, './/span', $cell);
                $fact_map[strtolower(hw_room_story_text($label_node))] = $cell;
            }
        }
        $fact_order = ['chapters', 'words', 'avg / ch', 'updated', 'views', 'followers'];
        if (isset($fact_map['chapters'])) {
            $facts->appendChild($fact_map['chapters']);
        }
        if (isset($fact_map['words'])) {
            $facts->appendChild($fact_map['words']);
        }
        if (isset($fact_map['avg / ch'])) {
            $avg_label = hw_room_story_one($xp, './/span', $fact_map['avg / ch']);
            if ($avg_label) {
                while ($avg_label->firstChild) {
                    $avg_label->removeChild($avg_label->firstChild);
                }
                $avg_label->appendChild($dom->createTextNode(__('Avg/ch', 'default')));
            }
            $facts->appendChild($fact_map['avg / ch']);
        }
        $facts->appendChild(hw_room_story_fact($dom, $read_time !== '' ? $read_time : '—', __('Read time', 'default')));
        $facts->appendChild(hw_room_story_fact($dom, $freq_label !== '' ? $freq_label : '—', __('Update frequency', 'default')));
        foreach (['updated', 'views', 'followers'] as $key) {
            if (isset($fact_map[$key])) {
                $facts->appendChild($fact_map[$key]);
            }
        }
        if (isset($fact_map['reviews'])) {
            $fact_map['reviews']->setAttribute('hidden', 'hidden');
            $facts->appendChild($fact_map['reviews']);
        }
        // Stats live in a compact card in the left rail, under Share / Add to list / Report.
        hw_room_story_append_class($facts, 'hw-rs-facts--rail');
        $left->appendChild($facts);
        $split = hw_room_story_el($dom, 'div', 'hw-rs-split');
        $fan_col = hw_room_story_el($dom, 'div', 'hw-rs-split__col');
        if ($fans) {
            $fan_heading = hw_room_story_one($xp, './/h3', $fans);
            if ($fan_heading) {
                while ($fan_heading->firstChild) {
                    $fan_heading->removeChild($fan_heading->firstChild);
                }
                $fan_heading->appendChild($dom->createTextNode(__('Top fans', 'default')));
            }
            $fan_col->appendChild($fans);
        } else {
            $fan_col->appendChild(hw_room_story_el($dom, 'h3', '', __('Top fans', 'default')));
            $fan_col->appendChild(hw_room_story_el($dom, 'p', 'hw-empty', __('No fans yet.', 'default')));
        }
        $ach_col = hw_room_story_el($dom, 'div', 'hw-rs-split__col');
        if ($ach) {
            $ach_heading = hw_room_story_one($xp, './/h2', $ach);
            if ($ach_heading) {
                $ach_h3 = hw_room_story_el($dom, 'h3', '', hw_room_story_text($ach_heading));
                $ach->replaceChild($ach_h3, $ach_heading);
            }
            $ach_col->appendChild($ach);
        }
        $split->appendChild($fan_col);
        $split->appendChild($ach_col);
        $details->appendChild($split);
        $about->appendChild($details);

        $cue = hw_room_story_el($dom, 'div', 'hw-rs-cue');
        $cue_link = hw_room_story_el($dom, 'a', 'hw-rs-cue__go', $cta);
        $cue_link->setAttribute('href', '#hw-rs-contents');
        $cue->appendChild($cue_link);
        $cue->appendChild(hw_room_story_el($dom, 'span', 'hw-rs-cue__ch', ''));
        $about->appendChild($cue);
        $main->appendChild($about);
        $note_wrap = null;
        if ($notes && hw_room_story_notes_have_body($xp, $notes)) {
            $note_wrap = hw_room_story_el($dom, 'div', 'hw-rs-notes');
            $note_wrap->appendChild($notes);
        }
        foreach ($panels as $panel) {
            if ($panel) {
                $main->appendChild($panel);
                if ($note_wrap && $panel->getAttribute('id') === 'hw-rs-contents') {
                    $main->appendChild($note_wrap);
                    $note_wrap = null;
                }
            }
        }
        if ($note_wrap) {
            $main->appendChild($note_wrap);
        }

        if ($rating) {
            hw_room_story_append_class($rating, 'hw-rs-card');
            hw_room_story_append_class($rating, 'hw-rs-rate');
            if ($bars) {
                $rating->appendChild($bars->cloneNode(true));
            }
            if ($meter) {
                $rating->appendChild($meter->cloneNode(true));
            }
            $ft = hw_room_story_el($dom, 'div', 'hw-rs-rate__ft');
            $breakdown = hw_room_story_one($xp, './/*[@data-hw-action="open-rating-modal"]', $rating);
            if ($breakdown) {
                while ($breakdown->firstChild) {
                    $breakdown->removeChild($breakdown->firstChild);
                }
                $breakdown->appendChild($dom->createTextNode(__('Full breakdown', 'default')));
                $ft->appendChild($breakdown);
            }
            $rate_btn = hw_room_story_el($dom, 'button', 'hw-rs-rate__go', $no_ratings ? __('Be the first to review', 'default') : __('Rate', 'default'));
            $rate_btn->setAttribute('type', 'button');
            $rate_btn->setAttribute('data-hw-action', 'open-review-modal');
            $ft->appendChild($rate_btn);
            $rating->appendChild($ft);
            $right->appendChild($rating);
        }

        $switch_el = hw_room_story_support_switch($dom, $xp, $ctx);
        if ($switch_el) {
            $right->appendChild($switch_el);
        }
        $right->appendChild(hw_room_story_author_card($dom, $ctx));

        $shell->appendChild($left);
        $shell->appendChild($main);
        $shell->appendChild($right);

        $short = $pct > 0 || $chapter_no !== '' ? __('Continue', 'default') : __('Start', 'default');
        $bar = hw_room_story_fragment($dom, '<div class="hw-rs-pbar">'
            . '<a class="hw-rs-pbar__go" href="' . esc_url($read_href) . '">' . esc_html($short) . '</a>'
            . '<button type="button" data-hw-rs-open="boost">' . esc_html__('Boost', 'default') . '</button>'
            . '<button type="button" data-hw-rs-open="tip">' . esc_html__('Tip', 'default') . '</button>'
            . '</div><div class="hw-rs-sheet-back" data-hw-rs-sheet-back></div>');

        $modals = hw_room_story_el($dom, 'div', 'hw-rs-modals');
        $modal_nodes = $xp->query('.//*[@data-hw-cover-modal or @data-hw-description-modal or @data-hw-rating-modal]', $section);
        if ($modal_nodes) {
            foreach (iterator_to_array($modal_nodes) as $modal) {
                if ($modal instanceof DOMElement) {
                    $modals->appendChild($modal);
                }
            }
        }

        $section->appendChild($shell);
        $section->appendChild($bar);
        $section->appendChild($modals);
        $keep = [];
        foreach ($section->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $cls = ' ' . $child->getAttribute('class') . ' ';
                if (strpos($cls, ' hw-rs ') !== false || strpos($cls, ' hw-rs-pbar ') !== false || strpos($cls, ' hw-rs-sheet-back ') !== false || strpos($cls, ' hw-rs-modals ') !== false) {
                    $keep[] = $child;
                }
            }
        }
        foreach (iterator_to_array($section->childNodes) as $child) {
            $is_keep = false;
            foreach ($keep as $kept) {
                if ($child === $kept) {
                    $is_keep = true;
                }
            }
            if (!$is_keep) {
                $section->removeChild($child);
            }
        }

        $out = $dom->saveHTML($section);
        if (!is_string($out) || $out === '') {
            return '';
        }
        return $out . $script;
    }
}

if (!function_exists('hw_room_story_support_switch')) {
    /**
     * Boost / Tip support card (segmented). Shared by the r5 and Band A layouts.
     *
     * @param DOMDocument $dom
     * @param DOMXPath    $xp
     * @param array       $c   Context from hw_room_story_compose().
     * @return DOMElement|null
     */
    function hw_room_story_support_switch(DOMDocument $dom, DOMXPath $xp, array $c) {
        $boost = $c['boost'];
        $support = $c['support'];
        $author_name = (string) $c['author_name'];
        $author_pct = (int) $c['author_pct'];
        $logged_in = (bool) $c['logged_in'];
        $login_url = (string) $c['login_url'];
        $wallet = (string) $c['wallet'];
        $holder = hw_room_story_el($dom, 'div');
        $switch = hw_room_story_fragment($dom, '<div class="hw-rs-card hw-rs-switch" data-hw-rs-switch>'
            . '<div class="hw-rs-seg" role="tablist">'
            . '<button type="button" class="is-on" data-hw-rs-seg="boost" role="tab" aria-selected="true">' . esc_html__('Boost', 'default') . '</button>'
            . '<button type="button" data-hw-rs-seg="tip" role="tab" aria-selected="false">' . esc_html__('Tip', 'default') . '</button>'
            . '</div>'
            . '<div class="hw-rs-pane is-on" data-hw-rs-pane="boost"></div>'
            . '<div class="hw-rs-pane" data-hw-rs-pane="tip" hidden></div>'
            . '</div>');
        $holder->appendChild($switch);
        $switch_el = hw_room_story_one($xp, './/*[@data-hw-rs-switch]', $holder);
        $boost_pane = $switch_el ? hw_room_story_one($xp, './/*[@data-hw-rs-pane="boost"]', $switch_el) : null;
        $tip_pane = $switch_el ? hw_room_story_one($xp, './/*[@data-hw-rs-pane="tip"]', $switch_el) : null;
        if ($boost_pane) {
            if ($boost) {
                $boost->setAttribute('open', 'open');
                $panel = hw_room_story_one($xp, './/*[contains(@class,"hw-story-boost__panel")]', $boost);
                if ($panel) {
                    $amts = hw_room_story_fragment($dom, '<div class="hw-rs-amts" data-hw-rs-amts="boost">'
                        . '<button type="button" class="is-on" data-hw-rs-amt="25">25</button>'
                        . '<button type="button" data-hw-rs-amt="50">50</button>'
                        . '<button type="button" data-hw-rs-amt="100">100</button>'
                        . '<button type="button" data-hw-rs-amt="250">250</button>'
                        . '<button type="button" data-hw-rs-amt="other">' . esc_html__('Other', 'default') . '</button>'
                        . '</div>');
                    $panel->insertBefore($amts, $panel->firstChild);
                }
                $boost_pane->appendChild($boost);
            } else {
                $boost_pane->appendChild(hw_room_story_el($dom, 'p', 'hw-rs-empty', __('This story is not open for Boosts.', 'default')));
            }
        }
        if ($tip_pane) {
            $tip_html = '<p class="hw-rs-swl"><span>' . esc_html(sprintf(__('Tip %s', 'default'), $author_name !== '' ? $author_name : __('the author', 'default'))) . '</span>'
                . '<span>' . esc_html(sprintf(__('%d%% to the author', 'default'), $author_pct)) . '</span></p>';
            if ($logged_in) {
                $tip_html .= '<div class="hw-rs-amts" data-hw-rs-amts="tip">'
                    . '<button type="button" data-hw-rs-amt="10">10</button>'
                    . '<button type="button" class="is-on" data-hw-rs-amt="25">25</button>'
                    . '<button type="button" data-hw-rs-amt="50">50</button>'
                    . '<button type="button" data-hw-rs-amt="100">100</button>'
                    . '<button type="button" data-hw-rs-amt="other">' . esc_html__('Other', 'default') . '</button>'
                    . '</div>'
                    . '<form class="hw-rs-tip" data-hw-rs-tip-form>'
                    . '<input type="number" name="amount" min="1" step="1" value="25" required />'
                    . '<label class="hw-rs-note"><span>' . esc_html__('Add a note', 'default') . '</span>'
                    . '<textarea name="note" rows="2" maxlength="280" hidden></textarea></label>'
                    . '<button type="submit" class="hw-rs-send">' . esc_html__('Send 25 Embers', 'default') . '</button>'
                    . '<p class="hw-rs-tip__msg" data-hw-rs-tip-msg hidden></p>'
                    . '</form>';
            } else {
                $tip_html .= '<p class="hw-rs-empty"><a href="' . esc_url($login_url) . '">' . esc_html__('Log in to send Embers.', 'default') . '</a></p>';
            }
            $tip_html .= '<p class="hw-rs-foot"><a href="' . esc_url($wallet) . '">' . esc_html__('Buy Embers', 'default') . '</a></p>';
            $tip_pane->appendChild(hw_room_story_fragment($dom, $tip_html));
            if ($support) {
                $href = $support->getAttribute('href');
                $host = wp_parse_url($href, PHP_URL_HOST);
                $clone = $support->cloneNode(true);
                if ($clone instanceof DOMElement && is_string($host) && stripos($host, 'ko-fi.com') !== false) {
                    while ($clone->firstChild) {
                        $clone->removeChild($clone->firstChild);
                    }
                    $clone->appendChild($dom->createTextNode('Ko-fi'));
                }
                $foot = hw_room_story_one($xp, './/*[contains(@class,"hw-rs-foot")]', $tip_pane);
                if ($foot && $clone instanceof DOMElement) {
                    $foot->appendChild($clone);
                }
            }
        }

        if ($switch_el) {
            // Group the Boost / Tip panes so the story tabs never toggle them.
            $switch_el->setAttribute('data-hw-rs-group', 'support');
            $holder->removeChild($switch_el);
        }
        return $switch_el;
    }
}

if (!function_exists('hw_room_story_author_card')) {
    /**
     * Author card: avatar initial, name, View profile, support link.
     *
     * @param DOMDocument $dom
     * @param array       $c
     * @return DOMElement
     */
    function hw_room_story_author_card(DOMDocument $dom, array $c) {
        $author_name = (string) $c['author_name'];
        $author_href = (string) $c['author_href'];
        $support = $c['support'];
        $author_card = hw_room_story_el($dom, 'div', 'hw-rs-card hw-rs-author');
        $author_card->appendChild(hw_room_story_el($dom, 'h3', '', __('Author', 'default')));
        $au = hw_room_story_el($dom, 'div', 'hw-rs-au');
        $initial = $author_name !== '' ? mb_substr($author_name, 0, 1) : '·';
        $au->appendChild(hw_room_story_el($dom, 'span', 'hw-rs-av', $initial));
        $au_copy = hw_room_story_el($dom, 'div');
        if ($author_href !== '') {
            $card_link = hw_room_story_el($dom, 'a', '', $author_name);
            $card_link->setAttribute('href', $author_href);
            $au_copy->appendChild($card_link);
        } else {
            $au_copy->appendChild(hw_room_story_el($dom, 'b', '', $author_name));
        }
        $au_copy->appendChild(hw_room_story_el($dom, 'span', '', __('View profile', 'default')));
        $au->appendChild($au_copy);
        $author_card->appendChild($au);
        if ($support) {
            $author_card->appendChild($support);
        }
        return $author_card;

    }
}

require_once __DIR__ . '/HearthWriteRoomStoryBand.php';
