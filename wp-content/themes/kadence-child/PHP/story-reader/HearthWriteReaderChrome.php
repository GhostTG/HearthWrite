<?php
/**
 * Chapter reader chrome: top progress strip, bottom pill, Contents sheet,
 * Display accordion and the next-chapter card.
 *
 * The stream, tracking, discussion and REST contracts stay in
 * HearthWriteChapterReaderRender.php / JS/HearthWriteChapterReader.js; this file
 * only owns the markup around the prose. Paint lives in CSS/HearthWriteReaderClay.css
 * and the reader themes in CSS/tokens/hw-reader-clay.css.
 *
 * @see docs/chapter-reader.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_reader_fonts')) {
    /**
     * Reading font choices. Keys are stored in localStorage and applied as
     * data-hw-rd-font on the reader root. Legacy 'source' (Source Serif, retired
     * for the 3-font lock) maps to 'lora' via hw_reader_normalize_font() and CSS.
     *
     * @return array<string,string>
     */
    function hw_reader_fonts() {
        return [
            'hearth' => __('Hearth', 'default'),
            'lora' => __('Lora', 'default'),
            'georgia' => __('Georgia', 'default'),
            'sans' => __('DM Sans', 'default'),
            'clear' => __('Clear', 'default'),
        ];
    }
}

if (!function_exists('hw_reader_normalize_font')) {
    /**
     * Normalize a stored reader font key, mapping retired 'source' to 'lora'.
     *
     * @param string $font
     * @return string
     */
    function hw_reader_normalize_font($font) {
        $key = sanitize_key((string) $font);
        if ($key === 'source') {
            return 'lora';
        }
        $fonts = hw_reader_fonts();
        return isset($fonts[$key]) ? $key : 'lora';
    }
}

if (!function_exists('hw_reader_themes')) {
    /**
     * Theme tiles in display order. Values are the stored hw:readerTheme strings.
     *
     * @return array<string,string> value => label
     */
    function hw_reader_themes() {
        return [
            'hw-reader-theme-ember' => __('Ember', 'default'),
            'hw-reader-theme-dark' => __('Dark', 'default'),
            'hw-reader-theme-light' => __('Light', 'default'),
            'hw-reader-theme-sepia' => __('Sepia', 'default'),
        ];
    }
}

if (!function_exists('hw_reader_icon')) {
    /**
     * Small stroke icons for the reader chrome (currentColor, 24 grid).
     *
     * @param string $name
     * @return string
     */
    function hw_reader_icon($name) {
        $paths = [
            'check' => '<path d="M5 12.5l4.2 4.2L19 7"/>',
            'chevron' => '<path d="M9 6l6 6-6 6"/>',
            'chevron-down' => '<path d="M6 9l6 6 6-6"/>',
            'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
            'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
            'contents' => '<path d="M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01"/>',
            'map' => '<path d="M3 6.5 9 4l6 2.5 6-2.5v13.5L15 20l-6-2.5-6 2.5V6.5zM9 4v13.5M15 6.5V20"/>',
            'codex' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v18H6.5A2.5 2.5 0 0 1 4 18.5v-13z"/><path d="M4 18.5A2.5 2.5 0 0 1 6.5 16H20"/>',
            'focus' => '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
            'display' => '<path d="M4 18l4.5-12L13 18M5.8 14h5.4M15 18l2.6-6.8L20 18M15.9 15.6h3.4"/>',
            'align-left' => '<path d="M4 6h16M4 10h11M4 14h16M4 18h9"/>',
            'align-justify' => '<path d="M4 6h16M4 10h16M4 14h16M4 18h16"/>',
            'para-book' => '<path d="M8 6h12M4 10h16M8 14h12M4 18h16"/>',
            'para-tight' => '<path d="M4 7h16M4 10h16M4 14h16M4 17h16"/>',
            'para-normal' => '<path d="M4 5h16M4 8.5h16M4 15.5h16M4 19h16"/>',
            'para-airy' => '<path d="M4 4h16M4 7h16M4 17h16M4 20h16"/>',
            'line-compact' => '<path d="M4 7h16M4 11h16M4 15h16"/>',
            'line-comfort' => '<path d="M4 5.5h16M4 10h16M4 14.5h16M4 19h16"/>',
            'line-spacious' => '<path d="M4 4.5h16M4 9h16M4 13.5h16M4 18h16M4 21.5h16"/>',
            'width-narrow' => '<rect x="10" y="4" width="4" height="16" rx="1.5"/><path d="M6.5 12h2.5M15 12h2.5"/><path d="M8 10.3 6.2 12 8 13.7M16 10.3 17.8 12 16 13.7"/>',
            'width-standard' => '<rect x="7" y="4" width="10" height="16" rx="1.5"/><path d="M10 8h4M10 12h4M10 16h4"/>',
            'width-wide' => '<rect x="5" y="4" width="14" height="16" rx="1.5"/><path d="M3 12h2M19 12h2"/><path d="M3.6 10.3 2 12l1.6 1.7M20.4 10.3 22 12l-1.6 1.7"/>',
        ];
        $body = $paths[$name] ?? '';
        if ($body === '') {
            return '';
        }
        return '<svg class="hw-rd-icon hw-rd-icon--' . esc_attr($name) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
    }
}

if (!function_exists('hw_reader_toc_item_html')) {
    /**
     * One contents row. Keeps the toc-item hooks the reader script drives
     * (is-current / is-completed / data-hw-toc-link).
     *
     * @param array<string,mixed> $row
     * @param int                 $chapter_ord
     * @param array<int,int>      $mins Read minutes by chapter id.
     * @return string
     */
    function hw_reader_toc_item_html(array $row, $chapter_ord, array $mins) {
        $index = (int) ($row['index'] ?? 0);
        $cid = (int) ($row['id'] ?? 0);
        $classes = 'hw-chapter-sidebar__toc-item hw-rd-toc__item';
        $status = '';
        if (!empty($row['active'])) {
            $classes .= ' is-active is-current';
            $status = __('Current', 'default');
        } elseif ($index > 0 && $index < (int) $chapter_ord) {
            $classes .= ' is-completed';
            $status = __('Completed', 'default');
        }
        $title = (string) ($row['title'] ?? '');
        $html = '<li class="' . esc_attr($classes) . '" data-chapter-index="' . esc_attr((string) $index) . '">';
        $html .= '<a data-hw-toc-link data-chapter-id="' . esc_attr((string) $cid) . '" data-hw-rd-min="' . esc_attr((string) ((int) ($mins[$cid] ?? 0))) . '" data-hw-rd-title="' . esc_attr($title) . '" href="' . esc_url((string) ($row['url'] ?? '')) . '">';
        $html .= '<span class="hw-rd-toc__n" aria-hidden="true">' . esc_html((string) $index) . '</span>';
        $html .= '<span class="hw-toc-item__label"><span class="screen-reader-text">' . esc_html(sprintf(/* translators: %d: chapter ordinal */ __('Chapter %d:', 'default'), $index)) . ' </span>' . esc_html($title) . '</span>';
        $html .= '<span class="hw-rd-toc__tick" aria-hidden="true">' . hw_reader_icon('check') . '</span>';
        if ($status !== '') {
            $html .= '<span class="hw-toc-item__status">' . esc_html($status) . '</span>';
        }
        return $html . '</a></li>';
    }
}

if (!function_exists('hw_reader_toc_list_html')) {
    /**
     * @param array<int,array<string,mixed>> $rows
     * @param int                            $chapter_ord
     * @param array<int,int>                 $mins
     * @return string
     */
    function hw_reader_toc_list_html(array $rows, $chapter_ord, array $mins) {
        $html = '<ul class="hw-chapter-sidebar__toc-list hw-rd-toc__list">';
        foreach ($rows as $row) {
            $html .= hw_reader_toc_item_html($row, $chapter_ord, $mins);
        }
        return $html . '</ul>';
    }
}

if (!function_exists('hw_reader_toc_group_html')) {
    /**
     * A collapsible Volume or Arc group with its own progress.
     *
     * @param string                         $kind   volume|arc|loose
     * @param string                         $kicker Small label, e.g. "Volume 1".
     * @param string                         $title
     * @param array<int,array<string,mixed>> $rows   Every chapter inside, for counts.
     * @param string                         $inner  Already-rendered children.
     * @param int                            $chapter_ord
     * @return string
     */
    function hw_reader_toc_group_html($kind, $kicker, $title, array $rows, $inner, $chapter_ord) {
        $total = count($rows);
        $done = 0;
        $has_current = false;
        foreach ($rows as $row) {
            if (!empty($row['active'])) {
                $has_current = true;
            } elseif ((int) ($row['index'] ?? 0) < (int) $chapter_ord) {
                $done++;
            }
        }
        $pct = $total > 0 ? hw_progress_pct(($done / $total) * 100) : 0; // shared rule: PHP/HearthWriteProgress.php
        $html = '<details class="hw-rd-group hw-rd-group--' . esc_attr($kind) . ($has_current ? ' is-current' : '') . '" data-hw-rd-group' . ($has_current ? ' open' : '') . '>';
        $html .= '<summary class="hw-rd-group__head">';
        $html .= '<span class="hw-rd-group__chev" aria-hidden="true">' . hw_reader_icon('chevron') . '</span>';
        $html .= '<span class="hw-rd-group__names">';
        if ($kicker !== '') {
            $html .= '<span class="hw-rd-group__kicker">' . esc_html($kicker) . '</span>';
        }
        $html .= '<span class="hw-rd-group__title">' . esc_html($title) . '</span></span>';
        $html .= '<span class="hw-rd-group__count" data-hw-rd-group-count>' . esc_html(sprintf(/* translators: 1: chapters read, 2: chapters in group */ __('%1$d/%2$d', 'default'), $done, $total)) . '</span>';
        $html .= '<span class="hw-rd-group__bar" aria-hidden="true"><i data-hw-rd-group-fill style="width:' . esc_attr((string) $pct) . '%"></i></span>';
        $html .= '</summary>';
        $html .= '<div class="hw-rd-group__body">' . $inner . '</div>';
        return $html . '</details>';
    }
}

if (!function_exists('hw_reader_toc_html')) {
    /**
     * Contents: Volume > Arc > Chapter when the story has structure, otherwise a flat list.
     *
     * @param int                            $story_id
     * @param array<int,array<string,mixed>> $rows        From hw_chapter_layout_v1_get_toc_rows().
     * @param int                            $chapter_ord Current chapter ordinal.
     * @param array<int,int>                 $mins        Read minutes by chapter id.
     * @return string
     */
    function hw_reader_toc_html($story_id, array $rows, $chapter_ord, array $mins = []) {
        if (empty($rows)) {
            return '<p class="hw-rd-toc__empty">' . esc_html__('No published chapters yet.', 'default') . '</p>';
        }
        $structure = null;
        if (function_exists('hw_story_structure_for_story') && function_exists('hw_story_chapter_volume_id') && function_exists('hw_story_chapter_arc_id')) {
            $with_ids = [];
            foreach ($rows as $row) {
                $cid = (int) ($row['id'] ?? 0);
                $with_ids[] = array_merge($row, [
                    'volume_id' => hw_story_chapter_volume_id($cid),
                    'arc_id' => hw_story_chapter_arc_id($cid),
                ]);
            }
            $structure = hw_story_structure_for_story((int) $story_id, $with_ids, 'publish');
        }
        $grouped = 0;
        if (is_array($structure) && !empty($structure['has_volumes'])) {
            foreach ($structure['volumes'] as $vol) {
                $grouped += count($vol['volume_only'] ?? []);
                foreach (($vol['arcs'] ?? []) as $arc) {
                    $grouped += count($arc['chapters'] ?? []);
                }
            }
        }
        if ($grouped === 0) {
            return '<div class="hw-rd-toc hw-rd-toc--flat">' . hw_reader_toc_list_html($rows, $chapter_ord, $mins) . '</div>';
        }

        $html = '<div class="hw-rd-toc hw-rd-toc--tree">';
        foreach ($structure['volumes'] as $vol) {
            $vol_rows = [];
            $inner = '';
            foreach (($vol['arcs'] ?? []) as $arc) {
                $arc_rows = array_values($arc['chapters'] ?? []);
                if (empty($arc_rows)) {
                    continue;
                }
                $vol_rows = array_merge($vol_rows, $arc_rows);
                $arc_num = (int) ($arc['number'] ?? 0);
                $arc_title = trim((string) ($arc['title'] ?? ''));
                $arc_kicker = $arc_num > 0 ? sprintf(/* translators: %d: arc number */ __('Arc %d', 'default'), $arc_num) : __('Arc', 'default');
                $inner .= hw_reader_toc_group_html('arc', $arc_kicker, $arc_title !== '' ? $arc_title : $arc_kicker, $arc_rows, hw_reader_toc_list_html($arc_rows, $chapter_ord, $mins), $chapter_ord);
            }
            $loose = array_values($vol['volume_only'] ?? []);
            if (!empty($loose)) {
                $vol_rows = array_merge($vol_rows, $loose);
                $inner .= hw_reader_toc_list_html($loose, $chapter_ord, $mins);
            }
            if (empty($vol_rows)) {
                continue;
            }
            usort($vol_rows, static function ($a, $b) {
                return (int) ($a['index'] ?? 0) <=> (int) ($b['index'] ?? 0);
            });
            $vol_num = (int) ($vol['number'] ?? 0);
            $vol_kicker = $vol_num > 0 ? sprintf(/* translators: %d: volume number */ __('Volume %d', 'default'), $vol_num) : __('Volume', 'default');
            $vol_title = function_exists('hw_story_volume_public_name')
                ? hw_story_volume_public_name((string) ($vol['title'] ?? ''), max(1, $vol_num))
                : (string) ($vol['title'] ?? $vol_kicker);
            $html .= hw_reader_toc_group_html('volume', $vol_kicker !== $vol_title ? $vol_kicker : '', $vol_title, $vol_rows, $inner, $chapter_ord);
        }
        $ungrouped = array_values($structure['ungrouped'] ?? []);
        if (!empty($ungrouped)) {
            $html .= hw_reader_toc_group_html('loose', '', __('More chapters', 'default'), $ungrouped, hw_reader_toc_list_html($ungrouped, $chapter_ord, $mins), $chapter_ord);
        }
        return $html . '</div>';
    }
}

if (!function_exists('hw_reader_seg_button')) {
    /**
     * One segmented-control button (icon-only buttons need a label for a11y).
     *
     * @param string $attr  data attribute name.
     * @param string $value
     * @param string $label
     * @param string $icon  Icon name or ''.
     * @param bool   $show_label
     * @return string
     */
    function hw_reader_seg_button($attr, $value, $label, $icon = '', $show_label = false) {
        $html = '<button type="button" class="hw-rd-seg__btn" ' . esc_attr($attr) . '="' . esc_attr($value) . '" aria-pressed="false"';
        if (!$show_label) {
            $html .= ' aria-label="' . esc_attr($label) . '" title="' . esc_attr($label) . '"';
        }
        $html .= '>' . ($icon !== '' ? hw_reader_icon($icon) : '');
        if ($show_label) {
            $html .= '<span>' . esc_html($label) . '</span>';
        }
        return $html . '</button>';
    }
}

if (!function_exists('hw_reader_display_group_html')) {
    /**
     * One Display accordion item. Only one is open at a time (JS enforces it).
     *
     * @param string $key   Stable id suffix.
     * @param string $title
     * @param string $body  Already-escaped markup.
     * @param bool   $open
     * @return string
     */
    function hw_reader_display_group_html($key, $title, $body, $open = false) {
        $head_id = 'hw-rd-acc-h-' . $key;
        $body_id = 'hw-rd-acc-b-' . $key;
        $html = '<section class="hw-rd-acc__item' . ($open ? ' is-open' : '') . '" data-hw-rd-acc-item>';
        $html .= '<h3 class="hw-rd-acc__title"><button type="button" class="hw-rd-acc__head" id="' . esc_attr($head_id) . '" data-hw-rd-acc aria-expanded="' . ($open ? 'true' : 'false') . '" aria-controls="' . esc_attr($body_id) . '"><span>' . esc_html($title) . '</span>' . hw_reader_icon('chevron-down') . '</button></h3>';
        $html .= '<div class="hw-rd-acc__body" id="' . esc_attr($body_id) . '" role="region" aria-labelledby="' . esc_attr($head_id) . '"' . ($open ? '' : ' hidden') . '>' . $body . '</div>';
        return $html . '</section>';
    }
}

if (!function_exists('hw_reader_display_html')) {
    /**
     * Display panel: accordion of Text, Layout, Theme, Reading behavior and the
     * Reset to defaults footer.
     *
     * @return string
     */
    function hw_reader_display_html() {
        $fonts = '<div class="hw-rd-field"><div class="hw-rd-field__l" id="hw-rd-l-size">' . esc_html__('Text size', 'default') . '</div>';
        $fonts .= '<div class="hw-rd-seg hw-rd-seg--text" role="group" aria-labelledby="hw-rd-l-size">';
        $fonts .= '<button type="button" class="hw-rd-seg__btn" data-reader-font="decrease" aria-pressed="false" aria-label="' . esc_attr__('Smaller text', 'default') . '"><span aria-hidden="true">A&minus;</span></button>';
        $fonts .= '<button type="button" class="hw-rd-seg__btn" data-reader-font="default" aria-pressed="true" aria-label="' . esc_attr__('Default text size', 'default') . '"><span aria-hidden="true">A</span></button>';
        $fonts .= '<button type="button" class="hw-rd-seg__btn" data-reader-font="increase" aria-pressed="false" aria-label="' . esc_attr__('Larger text', 'default') . '"><span aria-hidden="true">A+</span></button>';
        $fonts .= '</div></div>';
        $fonts .= '<div class="hw-rd-field"><div class="hw-rd-field__l" id="hw-rd-l-font">' . esc_html__('Font', 'default') . '</div>';
        $fonts .= '<div class="hw-rd-fonts" role="group" aria-labelledby="hw-rd-l-font">';
        foreach (hw_reader_fonts() as $key => $label) {
            $fonts .= '<button type="button" class="hw-rd-font" data-hw-rd-font="' . esc_attr($key) . '" aria-pressed="false"><span class="hw-rd-font__aa" aria-hidden="true">Aa</span><span class="hw-rd-font__name">' . esc_html($label) . '</span></button>';
        }
        $fonts .= '</div></div>';

        $layout = '<div class="hw-rd-field"><div class="hw-rd-field__l" id="hw-rd-l-line">' . esc_html__('Line spacing', 'default') . '</div>';
        $layout .= '<div class="hw-rd-seg" role="group" aria-labelledby="hw-rd-l-line">';
        $layout .= hw_reader_seg_button('data-reader-line-height', 'decrease', __('Compact', 'default'), 'line-compact');
        $layout .= hw_reader_seg_button('data-reader-line-height', 'default', __('Comfortable', 'default'), 'line-comfort');
        $layout .= hw_reader_seg_button('data-reader-line-height', 'increase', __('Spacious', 'default'), 'line-spacious');
        $layout .= '</div></div>';
        $layout .= '<div class="hw-rd-field"><div class="hw-rd-field__l" id="hw-rd-l-para">' . esc_html__('Paragraph spacing', 'default') . '</div>';
        $layout .= '<div class="hw-rd-seg" role="group" aria-labelledby="hw-rd-l-para">';
        $layout .= hw_reader_seg_button('data-hw-rd-para', 'book', __('Book indent', 'default'), 'para-book');
        $layout .= hw_reader_seg_button('data-hw-rd-para', 'tight', __('Tight', 'default'), 'para-tight');
        $layout .= hw_reader_seg_button('data-hw-rd-para', 'normal', __('Normal', 'default'), 'para-normal');
        $layout .= hw_reader_seg_button('data-hw-rd-para', 'airy', __('Airy', 'default'), 'para-airy');
        $layout .= '</div></div>';
        $layout .= '<div class="hw-rd-field"><div class="hw-rd-field__l" id="hw-rd-l-width">' . esc_html__('Reading width', 'default') . '</div>';
        $layout .= '<div class="hw-rd-seg" role="group" aria-labelledby="hw-rd-l-width">';
        $layout .= hw_reader_seg_button('data-hw-reader-width-preset', 'narrow', __('Narrow', 'default'), 'width-narrow');
        $layout .= hw_reader_seg_button('data-hw-reader-width-preset', 'comfortable', __('Standard', 'default'), 'width-standard');
        $layout .= hw_reader_seg_button('data-hw-reader-width-preset', 'wide', __('Wide', 'default'), 'width-wide');
        $layout .= '</div></div>';
        $layout .= '<div class="hw-rd-field"><div class="hw-rd-field__l" id="hw-rd-l-align">' . esc_html__('Alignment', 'default') . '</div>';
        $layout .= '<div class="hw-rd-seg" role="group" aria-labelledby="hw-rd-l-align">';
        $layout .= hw_reader_seg_button('data-hw-rd-align', 'left', __('Left', 'default'), 'align-left', true);
        $layout .= hw_reader_seg_button('data-hw-rd-align', 'justify', __('Justified', 'default'), 'align-justify', true);
        $layout .= '</div></div>';

        $theme = '<div class="hw-rd-tiles" role="group" aria-label="' . esc_attr__('Theme', 'default') . '">';
        foreach (hw_reader_themes() as $value => $label) {
            $slug = str_replace('hw-reader-theme-', '', $value);
            $theme .= '<button type="button" class="hw-rd-tile hw-rd-tile--' . esc_attr($slug) . '" data-hw-reader-theme="' . esc_attr($value) . '" aria-pressed="false"><span class="hw-rd-tile__aa" aria-hidden="true">Aa</span><span class="hw-rd-tile__name">' . esc_html($label) . '</span></button>';
        }
        $theme .= '</div>';
        $theme .= '<div class="hw-rd-field hw-rd-field--range"><label class="hw-rd-field__l" for="hw-rd-brightness">' . esc_html__('Brightness', 'default') . '</label>';
        $theme .= '<output class="hw-rd-field__v" for="hw-rd-brightness" data-hw-rd-brightness-out>100%</output>';
        $theme .= '<input type="range" id="hw-rd-brightness" class="hw-rd-range" min="60" max="100" step="5" value="100" data-hw-rd-brightness>';
        $theme .= '<span class="hw-rd-field__hint">' . esc_html__('Dim', 'default') . '</span><span class="hw-rd-field__hint hw-rd-field__hint--end">' . esc_html__('Bright', 'default') . '</span></div>';

        $behavior = '<div class="hw-rd-row"><span class="hw-rd-row__l" id="hw-rd-l-auto">' . esc_html__('Auto-advance', 'default') . '</span>';
        $behavior .= '<button type="button" class="hw-rd-switch" role="switch" aria-checked="false" aria-pressed="false" aria-labelledby="hw-rd-l-auto" data-hw-auto-advance-toggle><span class="hw-rd-switch__rail" aria-hidden="true"><span class="hw-rd-switch__thumb"></span></span></button></div>';
        $next_urls = function_exists('hw_offline_pwa_next_chapter_urls') ? hw_offline_pwa_next_chapter_urls() : [];
        $next_urls_json = wp_json_encode($next_urls, JSON_UNESCAPED_SLASHES);
        if (!is_string($next_urls_json)) {
            $next_urls_json = '[]';
        }
        $sw_url = rest_url('hearthwrite/v1/sw.js');
        $behavior .= '<div class="hw-rd-row hw-rd-row--stack hw-rd-row--listen"><span class="hw-rd-row__l" id="hw-rd-l-listen">' . esc_html__('Listen', 'default') . '</span>';
        $behavior .= '<div class="hw-rd-row__acts hw-rd-listen__acts" role="group" aria-labelledby="hw-rd-l-listen">';
        $behavior .= '<button type="button" class="hw-rd-tts-btn hw-rd-tts-btn--pri" data-hw-tts-toggle data-state="idle" aria-pressed="false"><span class="hw-rd-tts-btn__ico" aria-hidden="true"></span><span data-hw-tts-label>' . esc_html__('Play', 'default') . '</span></button>';
        $behavior .= '<button type="button" class="hw-rd-tts-btn" data-hw-tts-stop hidden><span class="hw-rd-tts-btn__ico hw-rd-tts-btn__ico--stop" aria-hidden="true"></span><span>' . esc_html__('Stop', 'default') . '</span></button>';
        $behavior .= '<span class="hw-rd-select hw-rd-select--rate"><select data-hw-tts-rate aria-label="' . esc_attr__('Playback speed', 'default') . '">';
        foreach (['0.85' => '0.85×', '1' => '1×', '1.25' => '1.25×', '1.5' => '1.5×', '1.75' => '1.75×'] as $rv => $rl) {
            $behavior .= '<option value="' . esc_attr((string) $rv) . '"' . ((string) $rv === '1' ? ' selected' : '') . '>' . esc_html($rl) . '</option>';
        }
        $behavior .= '</select></span>';
        $behavior .= '</div>';
        $behavior .= '<span class="hw-rd-select hw-rd-select--voice"><select class="hw-rd-tts-voice" data-hw-tts-voice aria-label="' . esc_attr__('Narrator voice', 'default') . '"><option value="">' . esc_html__('Default voice', 'default') . '</option></select></span>';
        $behavior .= '</div>';
        $behavior .= '<div class="hw-rd-row hw-rd-row--stack hw-rd-row--offline"><span class="hw-rd-row__l hw-rd-row__l--split"><span id="hw-rd-l-offline">' . esc_html__('Offline reading', 'default') . '</span> <span class="hw-rd-offline-badge" data-hw-offline-count role="status"></span></span>';
        $behavior .= '<div class="hw-rd-row__acts" role="group" aria-labelledby="hw-rd-l-offline">';
        $behavior .= '<button type="button" class="hw-rd-tts-btn" data-hw-offline-save data-sw-url="' . esc_url($sw_url) . '">' . esc_html__('Save chapter', 'default') . '</button>';
        $behavior .= '<button type="button" class="hw-rd-tts-btn" data-hw-offline-save-batch data-sw-url="' . esc_url($sw_url) . '" data-hw-offline-urls="' . esc_attr($next_urls_json) . '">' . esc_html__('Save next 10', 'default') . '</button>';
        $behavior .= '<button type="button" class="hw-rd-tts-btn" data-hw-pwa-install hidden>' . esc_html__('Install app', 'default') . '</button>';
        $behavior .= '</div></div>';

        $html = '<div class="hw-rd-acc">';
        $html .= hw_reader_display_group_html('text', __('Text', 'default'), $fonts, true);
        $html .= hw_reader_display_group_html('layout', __('Layout', 'default'), $layout);
        $html .= hw_reader_display_group_html('theme', __('Theme', 'default'), $theme);
        $html .= hw_reader_display_group_html('behavior', __('Reading behavior', 'default'), $behavior);
        $html .= '</div>';
        $html .= '<div class="hw-rd-reset" data-hw-rd-reset-foot>';
        $html .= '<button type="button" class="hw-rd-reset__btn" data-hw-rd-reset>' . esc_html__('Reset to defaults', 'default') . '</button>';
        $html .= '<div class="hw-rd-reset__confirm" data-hw-rd-reset-confirm hidden><span>' . esc_html__('Reset all display settings?', 'default') . '</span>';
        $html .= '<button type="button" class="hw-rd-reset__go" data-hw-rd-reset-go>' . esc_html__('Reset', 'default') . '</button>';
        $html .= '<button type="button" class="hw-rd-reset__cancel" data-hw-rd-reset-cancel>' . esc_html__('Cancel', 'default') . '</button></div>';
        $html .= '<p class="hw-rd-reset__done" data-hw-rd-reset-done role="status" hidden>' . esc_html__('Defaults restored.', 'default') . '</p>';
        $html .= '</div>';
        return $html;
    }
}

if (!function_exists('hw_reader_dock_html')) {
    /**
     * Bottom pill plus its two sheets (Contents, Display).
     *
     * @param array<string,mixed> $ctx story_id, story_title, story_url, author, structure_label,
     *                                 rows, chapter_ord, mins, total_chapters, book_progress.
     * @return string
     */
    function hw_reader_dock_html(array $ctx) {
        $story_title = (string) ($ctx['story_title'] ?? '');
        $story_url = (string) ($ctx['story_url'] ?? '');
        $total = max(1, (int) ($ctx['total_chapters'] ?? 1));
        $ord = max(1, (int) ($ctx['chapter_ord'] ?? 1));
        $progress = (int) ($ctx['book_progress'] ?? 0);

        ob_start();
        ?>
        <div class="hw-rd-dock" data-hw-rd-dock>
            <div class="hw-rd-scrim" data-hw-rd-scrim hidden></div>
            <section class="hw-rd-sheet hw-rd-sheet--contents" id="hw-rd-sheet-contents" data-hw-rd-sheet="contents" role="dialog" aria-modal="false" aria-label="<?php echo esc_attr__('Contents', 'default'); ?>" hidden>
                <header class="hw-rd-sheet__head">
                    <div class="hw-rd-sheet__titles">
                        <h2 class="hw-rd-sheet__t"><?php echo esc_html($story_title !== '' ? $story_title : __('Untitled story', 'default')); ?></h2>
                        <p class="hw-chapter-sidebar__vol hw-rd-sheet__sub"><?php echo esc_html((string) ($ctx['structure_label'] ?? '')); ?></p>
                    </div>
                    <button type="button" class="hw-rd-sheet__close" data-hw-rd-close aria-label="<?php echo esc_attr__('Close contents', 'default'); ?>"><?php echo hw_reader_icon('close'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                </header>
                <div class="hw-rd-sheet__body">
                    <?php echo hw_reader_toc_html((int) ($ctx['story_id'] ?? 0), (array) ($ctx['rows'] ?? []), $ord, (array) ($ctx['mins'] ?? [])); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
                <footer class="hw-rd-sheet__foot">
                    <div class="hw-rd-bp" data-hw-book-progress data-hw-total-chapters="<?php echo esc_attr((string) $total); ?>" data-hw-current-chapter-index="<?php echo esc_attr((string) $ord); ?>">
                        <div class="hw-rd-bp__head">
                            <span><?php echo esc_html__('Book progress', 'default'); ?></span>
                            <span data-hw-book-progress-pct><?php echo esc_html((string) $progress); ?>%</span>
                        </div>
                        <div class="hw-rd-bp__track" role="presentation"><span class="hw-rd-bp__fill" data-hw-book-progress-fill style="width:<?php echo esc_attr((string) $progress); ?>%;"></span></div>
                        <p class="hw-rd-bp__session" data-hw-time-spent aria-live="polite"><?php echo esc_html__('Session time tracking…', 'default'); ?></p>
                    </div>
                    <?php if ($story_url !== '') : ?>
                        <a class="hw-rd-sheet__story" href="<?php echo esc_url($story_url); ?>" data-hw-reader-story-leave><?php echo esc_html__('View story page', 'default'); ?><?php echo hw_reader_icon('arrow'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
                    <?php endif; ?>
                </footer>
            </section>
            <section class="hw-rd-sheet hw-rd-sheet--display" id="hw-rd-sheet-display" data-hw-rd-sheet="display" role="dialog" aria-modal="false" aria-label="<?php echo esc_attr__('Display', 'default'); ?>" hidden>
                <header class="hw-rd-sheet__head">
                    <h2 class="hw-rd-sheet__t"><?php echo esc_html__('Display', 'default'); ?></h2>
                    <button type="button" class="hw-rd-sheet__close" data-hw-rd-close aria-label="<?php echo esc_attr__('Close display settings', 'default'); ?>"><?php echo hw_reader_icon('close'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                </header>
                <div class="hw-rd-sheet__body">
                    <?php echo hw_reader_display_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </section>
            <?php
            $hw_has_atlas = ((int) ($ctx['story_id'] ?? 0) > 0)
                && function_exists('hw_story_has_reader_atlas')
                && hw_story_has_reader_atlas((int) ($ctx['story_id'] ?? 0));
            if ($hw_has_atlas) :
                if (function_exists('hw_frontend_enqueue_lazy_reader_atlas')) {
                    hw_frontend_enqueue_lazy_reader_atlas();
                }
                ?>
                <section class="hw-rd-sheet hw-rd-sheet--atlas" id="hw-rd-sheet-atlas" data-hw-rd-sheet="atlas" role="dialog" aria-modal="false" aria-label="<?php echo esc_attr__('Story Atlas', 'default'); ?>" hidden>
                    <header class="hw-rd-sheet__head">
                        <h2 class="hw-rd-sheet__t"><?php echo esc_html__('Story Atlas', 'default'); ?></h2>
                        <button type="button" class="hw-rd-sheet__close" data-hw-rd-close aria-label="<?php echo esc_attr__('Close story atlas', 'default'); ?>"><?php echo hw_reader_icon('close'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
                    </header>
                    <div class="hw-rd-sheet__body">
                        <div
                            class="hw-reader-atlas-section"
                            data-hw-island="reader-atlas"
                            data-story-id="<?php echo esc_attr((string) (int) ($ctx['story_id'] ?? 0)); ?>"
                            data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                            data-nonce="<?php echo esc_attr(wp_create_nonce('hw_story_nonce')); ?>"
                            data-max-published="<?php echo esc_attr((string) max(1, $total)); ?>"
                            data-reader-progress="<?php echo esc_attr((string) max(1, $ord)); ?>"
                        ></div>
                    </div>
                </section>
            <?php endif; ?>
            <?php
            $hw_codex_story_id = (int) ($ctx['story_id'] ?? 0);
            $hw_codex_chapter_id = (int) ($ctx['chapter_id'] ?? 0);
            $hw_has_codex = $hw_codex_story_id > 0
                && function_exists('hw_reader_codex_has_public_entries')
                && hw_reader_codex_has_public_entries($hw_codex_story_id);
            if ($hw_has_codex && function_exists('hw_reader_codex_dock_sheet_html')) {
                echo hw_reader_codex_dock_sheet_html($hw_codex_story_id, $hw_codex_chapter_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
            ?>
            <div class="hw-rd-pill" role="toolbar" aria-label="<?php echo esc_attr__('Reader controls', 'default'); ?>">
                <button type="button" class="hw-rd-pill__btn" data-hw-rd-open="contents" aria-expanded="false" aria-controls="hw-rd-sheet-contents">
                    <?php echo hw_reader_icon('contents'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span class="hw-rd-pill__l"><?php echo esc_html__('Contents', 'default'); ?></span>
                </button>
                <?php if ($hw_has_atlas) : ?>
                    <button type="button" class="hw-rd-pill__btn" data-hw-rd-open="atlas" aria-expanded="false" aria-controls="hw-rd-sheet-atlas">
                        <?php echo hw_reader_icon('map'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <span class="hw-rd-pill__l"><?php echo esc_html__('Atlas', 'default'); ?></span>
                    </button>
                <?php endif; ?>
                <?php if ($hw_has_codex) : ?>
                    <button type="button" class="hw-rd-pill__btn" data-hw-rd-open="codex" aria-expanded="false" aria-controls="hw-rd-sheet-codex">
                        <?php echo hw_reader_icon('codex'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <span class="hw-rd-pill__l"><?php echo esc_html__('Codex', 'default'); ?></span>
                    </button>
                <?php endif; ?>
                <button type="button" class="hw-rd-pill__btn" data-hw-distraction-toggle aria-pressed="false">
                    <?php echo hw_reader_icon('focus'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span class="hw-rd-pill__l hw-rd-pill__l--full"><?php echo esc_html__('Distraction-free', 'default'); ?></span>
                    <span class="hw-rd-pill__l hw-rd-pill__l--short" aria-hidden="true"><?php echo esc_html__('Focus', 'default'); ?></span>
                </button>
                <button type="button" class="hw-rd-pill__btn" data-hw-rd-open="display" aria-expanded="false" aria-controls="hw-rd-sheet-display">
                    <?php echo hw_reader_icon('display'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span class="hw-rd-pill__l"><?php echo esc_html__('Display', 'default'); ?></span>
                </button>
            </div>
            <button type="button" class="hw-rd-df-exit" data-hw-distraction-toggle data-hw-df-exit aria-label="<?php echo esc_attr__('Exit distraction-free mode', 'default'); ?>">
                <?php echo hw_reader_icon('focus'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <span><?php echo esc_html__('Exit distraction-free', 'default'); ?></span>
            </button>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_reader_next_card_html')) {
    /**
     * Next-chapter card. Hidden by CSS while Auto-advance is on
     * ([data-autoadvance="on"] on the reader root).
     *
     * @param int    $next_id
     * @param string $next_url
     * @param string $next_title
     * @return string
     */
    function hw_reader_next_card_html($next_id, $next_url, $next_title) {
        $next_id = absint($next_id);
        if ($next_id <= 0 || $next_url === '') {
            return '';
        }
        return '<a class="hw-rd-next" data-hw-rd-next data-hw-stream-continue data-next-chapter-id="' . esc_attr((string) $next_id) . '" href="' . esc_url($next_url) . '">'
            . '<span class="hw-rd-next__k">' . esc_html__('Next chapter', 'default') . '</span>'
            . '<span class="hw-rd-next__t" data-hw-rd-next-title>' . esc_html($next_title) . '</span>'
            . '<span class="hw-rd-next__go" aria-hidden="true">' . hw_reader_icon('arrow') . '</span>'
            . '</a>';
    }
}

if (!function_exists('hw_reader_caught_up_card_html')) {
    /**
     * Caught-up funnel card rendered at the end of the latest published chapter.
     *
     * @param int $story_id
     * @param int $chapter_id
     * @param int $comment_count
     * @return string
     */
    function hw_reader_caught_up_card_html($story_id, $chapter_id, $comment_count = 0) {
        $story_id = absint($story_id);
        $chapter_id = absint($chapter_id);
        if ($story_id <= 0) {
            return '';
        }
        $story_title = (string) get_the_title($story_id);
        $story_url = (string) get_permalink($story_id);
        $is_following = function_exists('hw_reader_follows_story')
            ? (bool) hw_reader_follows_story($story_id)
            : (function_exists('hw_find_interaction') && hw_find_interaction($story_id, 'follow'));
        $sched = hw_story_next_scheduled_chapter_info($story_id);
        $comment_count = max(0, (int) $comment_count);

        ob_start();
        ?>
        <aside
            class="hw-rd-caught-up"
            data-hw-caught-up
            data-story-id="<?php echo esc_attr((string) $story_id); ?>"
            data-chapter-id="<?php echo esc_attr((string) $chapter_id); ?>"
            aria-label="<?php echo esc_attr__('Caught up with story', 'default'); ?>"
        >
            <div class="hw-rd-caught-up__top">
                <div class="hw-rd-caught-up__copy">
                    <span class="hw-rd-caught-up__k"><?php esc_html_e("You're caught up", 'default'); ?></span>
                    <h3 class="hw-rd-caught-up__t"><?php echo esc_html($story_title !== '' ? $story_title : __('Latest chapter complete', 'default')); ?></h3>
                </div>
                <?php if ($sched) : ?>
                    <span
                        class="hw-rd-caught-up__sched"
                        data-hw-release-ts="<?php echo esc_attr((string) $sched['timestamp_gmt']); ?>"
                    >
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: short date, 2: relative countdown */
                            __('Next chapter · %1$s (in %2$s)', 'default'),
                            $sched['date_label'],
                            $sched['countdown_label']
                        ));
                        ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="hw-rd-caught-up__actions">
                <button
                    type="button"
                    class="hw-rd-caught-up__btn hw-rd-caught-up__btn--pri<?php echo $is_following ? ' is-active' : ''; ?>"
                    data-hw-caughtup-follow
                    data-story-id="<?php echo esc_attr((string) $story_id); ?>"
                    aria-pressed="<?php echo $is_following ? 'true' : 'false'; ?>"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4h12a1 1 0 0 1 1 1v15l-7-4-7 4V5a1 1 0 0 1 1-1z"/></svg>
                    <span data-hw-caughtup-follow-label><?php echo esc_html($is_following ? __('Following for updates', 'default') : __('Follow for next chapter', 'default')); ?></span>
                </button>
                <button
                    type="button"
                    class="hw-rd-caught-up__btn"
                    data-hw-caughtup-discuss
                >
                    <span><?php echo esc_html(sprintf(__('Join discussion (%s)', 'default'), number_format_i18n($comment_count))); ?></span>
                </button>
                <?php if ($story_url !== '') : ?>
                    <a class="hw-rd-caught-up__btn" href="<?php echo esc_url($story_url . '#reviews'); ?>"><?php esc_html_e('Leave a review', 'default'); ?></a>
                    <a class="hw-rd-caught-up__btn" href="<?php echo esc_url($story_url . '#support'); ?>"><?php esc_html_e('Boost story', 'default'); ?></a>
                    <button
                        type="button"
                        class="hw-rd-caught-up__btn"
                        data-hw-caughtup-share
                        data-share-url="<?php echo esc_url(add_query_arg('ref', 'chapter_end', $story_url)); ?>"
                    >
                        <span data-hw-caughtup-share-label><?php esc_html_e('Share story', 'default'); ?></span>
                    </button>
                <?php endif; ?>
            </div>
            <?php
            /**
             * Extension hook for end-of-latest-chapter recommendations (Hearth Recommendations / More by author).
             *
             * @param int $story_id
             * @param int $chapter_id
             */
            do_action('hw_reader_caught_up_after_actions', $story_id, $chapter_id);
            ?>
        </aside>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('hw_reader_boot_script')) {
    /**
     * Stamp the reader theme and auto-advance state on <html> before first paint
     * so there is no flash of the wrong scheme or of the next-chapter card. Mirrors applyReaderTheme() in JS/HearthWriteChapterReader.js:
     * ember is the default; unknown, empty and legacy values mean ember.
     *
     * @return void
     */
    function hw_reader_boot_script() {
        if (!is_singular('chapter')) {
            return;
        }
        $js = '(function(){var h=document.documentElement,k="";'
            . 'try{k=localStorage.getItem("hw:readerTheme")||"";}catch(e){}'
            . 'var s=k==="hw-reader-theme-dark"?"dark":k==="hw-reader-theme-light"?"light":k==="hw-reader-theme-sepia"?"sepia":"ember";'
            . 'var m=(s==="light"||s==="sepia")?"light":"dark";'
            . 'h.setAttribute("data-hw-reader-scheme",s);'
            . 'h.setAttribute("data-hw-scheme",m);h.setAttribute("data-hw-palette",m);h.setAttribute("data-theme",m);'
            . 'try{h.setAttribute("data-hw-autoadvance",localStorage.getItem("hw_reader_auto_advance")==="1"?"on":"off");}catch(e){}})();';
        echo '<script id="hw-reader-boot">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}
add_action('wp_head', 'hw_reader_boot_script', 99);

if (!function_exists('hw_reader_chrome_enqueue')) {
    /**
     * Clay reader sheet + chrome script, after the stream controller (priority 100).
     *
     * @return void
     */
    function hw_reader_chrome_enqueue() {
        if (!is_singular('chapter')) {
            return;
        }
        if (!function_exists('kchw_hw_child_asset_uri') || !function_exists('kchw_hw_child_asset_ver')) {
            return;
        }
        if (function_exists('hw_enqueue_design_tokens')) {
            hw_enqueue_design_tokens();
        }
        $css_deps = [];
        foreach (['kchw-hw-chapter-reader', 'hw-reader-palettes'] as $h) {
            if (wp_style_is($h, 'registered')) {
                $css_deps[] = $h;
            }
        }
        wp_enqueue_style(
            'kchw-hw-reader-clay',
            kchw_hw_child_asset_uri('CSS/HearthWriteReaderClay.css'),
            $css_deps,
            kchw_hw_child_asset_ver('CSS/HearthWriteReaderClay.css')
        );
        wp_enqueue_style(
            'kchw-hw-reader-dock',
            kchw_hw_child_asset_uri('CSS/HearthWriteReaderDock.css'),
            ['kchw-hw-reader-clay'],
            kchw_hw_child_asset_ver('CSS/HearthWriteReaderDock.css')
        );
        wp_enqueue_script(
            'kchw-hw-reader-chrome',
            kchw_hw_child_asset_uri('JS/HearthWriteReaderChrome.js'),
            array_merge(
                function_exists('hw_progress_register_script') ? [hw_progress_register_script()] : [],
                wp_script_is('kchw-hw-chapter-reader', 'registered') ? ['kchw-hw-chapter-reader'] : []
            ),
            kchw_hw_child_asset_ver('JS/HearthWriteReaderChrome.js'),
            true
        );
        $story_id = function_exists('hw_chapter_layout_v1_get_story_id')
            ? (int) hw_chapter_layout_v1_get_story_id((int) get_queried_object_id())
            : 0;
        if ($story_id > 0 && function_exists('hw_story_has_reader_atlas') && hw_story_has_reader_atlas($story_id) && function_exists('hw_frontend_enqueue_lazy_reader_atlas')) {
            hw_frontend_enqueue_lazy_reader_atlas();
        }
        $logged_in = is_user_logged_in();
        wp_add_inline_script(
            'kchw-hw-reader-chrome',
            'window.HWReaderChromeBoot=' . wp_json_encode([
                'storyId' => $story_id,
                'loggedIn' => $logged_in,
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => $logged_in ? wp_create_nonce('hw_story_nonce') : '',
                'fonts' => hw_reader_fonts(),
                'prefs' => ($logged_in && function_exists('hw_reader_prefs_get')) ? (object) hw_reader_prefs_get() : new stdClass(),
            ]) . ';',
            'before'
        );
    }
}
add_action('wp_enqueue_scripts', 'hw_reader_chrome_enqueue', 101);
