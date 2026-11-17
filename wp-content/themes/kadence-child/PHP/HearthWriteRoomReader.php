<?php
/**
 * Room reader ("Margins"): contents tree, extra reading tools and custom readers.
 *
 * Everything here is gated on hw_room_surface_enabled('reader'). With the Room
 * flag off no function prints markup and no asset is enqueued, so the legacy
 * reader stays exactly as it was.
 *
 * Data model: no new meta. The tree reads the Story Manager structure
 * (story_volume / story_arc posts and the chapter volume/arc meta) through
 * hw_story_structure_for_story(). Custom readers for logged-in users live in
 * the existing reader prefs meta under a "presets" list, saved through the
 * existing nonce-checked hw_save_reader_prefs action. Guests keep them in
 * localStorage.
 *
 * @see PHP/HearthWriteChapterReaderRender.php
 * @see PHP/HearthWriteReaderPrefs.php
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_room_reader_enabled')) {
    /**
     * Room reader on for this request.
     *
     * @return bool
     */
    function hw_room_reader_enabled() {
        return function_exists('hw_room_surface_enabled') && hw_room_surface_enabled('reader');
    }
}

if (!function_exists('hw_room_reader_fonts')) {
    /**
     * Reading font choices. Keys are stored in presets; labels are shown.
     * Every face is self-hosted (HearthWriteFonts.css) or a system stack.
     *
     * @return array<string,string>
     */
    function hw_room_reader_fonts() {
        return [
            'hearth' => __('Hearth', 'default'),
            'lora' => __('Lora', 'default'),
            'source' => __('Source Serif', 'default'),
            'georgia' => __('Georgia', 'default'),
            'sans' => __('DM Sans', 'default'),
            'clear' => __('Clear', 'default'),
        ];
    }
}

if (!function_exists('hw_room_reader_preset_limit')) {
    /**
     * Most custom readers one account can keep.
     *
     * @return int
     */
    function hw_room_reader_preset_limit() {
        return 12;
    }
}

if (!function_exists('hw_room_reader_sanitize_presets')) {
    /**
     * Clean a list of custom readers. Unknown keys are dropped, numbers are
     * clamped, colours must be #rrggbb and the list is capped.
     *
     * @param mixed $raw
     * @return array<int,array<string,mixed>>
     */
    function hw_room_reader_sanitize_presets($raw) {
        if (!is_array($raw)) {
            return [];
        }
        $fonts = array_keys(hw_room_reader_fonts());
        $paras = ['book', 'tight', 'normal', 'airy'];
        $aligns = ['left', 'justify'];
        $out = [];
        $seen = [];
        foreach ($raw as $item) {
            if (!is_array($item) || count($out) >= hw_room_reader_preset_limit()) {
                continue;
            }
            $id = substr(sanitize_key((string) ($item['id'] ?? '')), 0, 24);
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $name = trim(sanitize_text_field((string) ($item['name'] ?? '')));
            $name = function_exists('mb_substr') ? mb_substr($name, 0, 32) : substr($name, 0, 32);
            if ($name === '') {
                $name = __('My reader', 'default');
            }
            $colors = [];
            foreach (['bg', 'text', 'accent'] as $ck) {
                $c = sanitize_hex_color((string) ($item[$ck] ?? ''));
                $colors[$ck] = (is_string($c) && strlen($c) === 7) ? strtolower($c) : '';
            }
            if ($colors['bg'] === '' || $colors['text'] === '') {
                continue;
            }
            $font = (string) ($item['font'] ?? 'hearth');
            $para = (string) ($item['para'] ?? 'normal');
            $align = (string) ($item['align'] ?? 'left');
            $out[] = [
                'id' => $id,
                'name' => $name,
                'bg' => $colors['bg'],
                'text' => $colors['text'],
                'accent' => $colors['accent'] !== '' ? $colors['accent'] : $colors['text'],
                'font' => in_array($font, $fonts, true) ? $font : 'hearth',
                'fontScale' => round(max(0.75, min(1.65, (float) ($item['fontScale'] ?? 1))), 2),
                'lineHeight' => round(max(1.15, min(2.4, (float) ($item['lineHeight'] ?? 1.75))), 2),
                'para' => in_array($para, $paras, true) ? $para : 'normal',
                'width' => (int) max(520, min(1400, (int) ($item['width'] ?? 820))),
                'align' => in_array($align, $aligns, true) ? $align : 'left',
            ];
        }
        return $out;
    }
}

if (!function_exists('hw_room_reader_icon')) {
    /**
     * Small stroke icons for the Room reader (currentColor, 24 grid).
     *
     * @param string $name
     * @return string
     */
    function hw_room_reader_icon($name) {
        $paths = [
            'check' => '<path d="M5 12.5l4.2 4.2L19 7"/>',
            'chevron' => '<path d="M9 6l6 6-6 6"/>',
            'moon' => '<path d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10z"/>',
            'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"/>',
            'ember' => '<path d="M12 3c.8 3.2 4.5 5 4.5 9.4A4.5 4.5 0 0 1 12 17a4.5 4.5 0 0 1-4.5-4.6c0-2 1-3.2 2-4.2.2 1.6 1 2.6 2 2.8C11 9 11.2 5.8 12 3z"/><path d="M7 21h10"/>',
            'sepia' => '<path d="M6 3.5h9l3 3v14H6z"/><path d="M15 3.5v3h3M9 11h6M9 14.5h6M9 18h4"/>',
            'align-left' => '<path d="M4 6h16M4 10h11M4 14h16M4 18h9"/>',
            'align-justify' => '<path d="M4 6h16M4 10h16M4 14h16M4 18h16"/>',
            'para-book' => '<path d="M8 6h12M4 10h16M8 14h12M4 18h16"/>',
            'para-tight' => '<path d="M4 7h16M4 10h16M4 14h16M4 17h16"/>',
            'para-normal' => '<path d="M4 5h16M4 8.5h16M4 15.5h16M4 19h16"/>',
            'para-airy' => '<path d="M4 4h16M4 7h16M4 17h16M4 20h16"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'pencil' => '<path d="M4 20l1-4.5L15.5 5a2.1 2.1 0 0 1 3 3L8 18.5z"/><path d="M13.5 7l3 3"/>',
            'trash' => '<path d="M4.5 7h15M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13"/>',
            'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
            'list' => '<path d="M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01"/>',
            'reader' => '<path d="M4 5.5C6.5 4.5 9.5 4.5 12 6c2.5-1.5 5.5-1.5 8-.5v13c-2.5-1-5.5-1-8 .5-2.5-1.5-5.5-1.5-8-.5z"/><path d="M12 6v13"/>',
        ];
        $body = $paths[$name] ?? '';
        if ($body === '') {
            return '';
        }
        return '<svg class="hw-rr-icon hw-rr-icon--' . esc_attr($name) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
    }
}

if (!function_exists('hw_room_reader_toc_item_html')) {
    /**
     * One contents row. Keeps the legacy toc-item hooks so the reader script
     * marks Current / Completed and scrolls the list.
     *
     * @param array<string,mixed> $row
     * @param int                 $chapter_ord
     * @param array<int,int>      $mins
     * @return string
     */
    function hw_room_reader_toc_item_html(array $row, $chapter_ord, array $mins) {
        $index = (int) ($row['index'] ?? 0);
        $cid = (int) ($row['id'] ?? 0);
        $classes = 'hw-chapter-sidebar__toc-item hw-rr-toc__item';
        $status = '';
        if (!empty($row['active'])) {
            $classes .= ' is-active is-current';
            $status = __('Current', 'default');
        } elseif ($index > 0 && $index < (int) $chapter_ord) {
            $classes .= ' is-completed';
            $status = __('Completed', 'default');
        }
        $html = '<li class="' . esc_attr($classes) . '" data-chapter-index="' . esc_attr((string) $index) . '">';
        $html .= '<a data-hw-toc-link data-chapter-id="' . esc_attr((string) $cid) . '" data-hw-rr-min="' . esc_attr((string) ((int) ($mins[$cid] ?? 0))) . '" data-hw-rr-title="' . esc_attr((string) ($row['title'] ?? '')) . '" href="' . esc_url((string) ($row['url'] ?? '')) . '"' . (!empty($row['active']) ? ' aria-current="page"' : '') . '>';
        $html .= '<span class="hw-rr-toc__n" aria-hidden="true">' . esc_html((string) $index) . '</span>';
        $html .= '<span class="hw-toc-item__label"><span class="screen-reader-text">' . esc_html(sprintf(/* translators: %d: chapter ordinal */ __('Chapter %d:', 'default'), $index)) . ' </span>' . esc_html((string) ($row['title'] ?? '')) . '</span>';
        $html .= '<span class="hw-rr-toc__tick" aria-hidden="true">' . hw_room_reader_icon('check') . '</span>';
        if ($status !== '') {
            $html .= '<span class="hw-toc-item__status">' . esc_html($status) . '</span>';
        }
        $html .= '</a></li>';
        return $html;
    }
}

if (!function_exists('hw_room_reader_toc_list_html')) {
    /**
     * @param array<int,array<string,mixed>> $rows
     * @param int                            $chapter_ord
     * @param array<int,int>                 $mins
     * @return string
     */
    function hw_room_reader_toc_list_html(array $rows, $chapter_ord, array $mins) {
        $html = '<ul class="hw-chapter-sidebar__toc-list hw-rr-toc__list">';
        foreach ($rows as $row) {
            $html .= hw_room_reader_toc_item_html($row, $chapter_ord, $mins);
        }
        return $html . '</ul>';
    }
}

if (!function_exists('hw_room_reader_toc_group_html')) {
    /**
     * A collapsible Volume or Arc group with its own progress.
     *
     * @param string                         $kind   volume|arc
     * @param string                         $kicker Small label, e.g. "Volume 1".
     * @param string                         $title
     * @param array<int,array<string,mixed>> $rows   Every chapter inside, for counts.
     * @param string                         $inner  Already-rendered children.
     * @param int                            $chapter_ord
     * @return string
     */
    function hw_room_reader_toc_group_html($kind, $kicker, $title, array $rows, $inner, $chapter_ord) {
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
        $html = '<details class="hw-rr-group hw-rr-group--' . esc_attr($kind) . ($has_current ? ' is-current' : '') . '" data-hw-rr-group' . ($has_current ? ' open' : '') . '>';
        $html .= '<summary class="hw-rr-group__head">';
        $html .= '<span class="hw-rr-group__chev" aria-hidden="true">' . hw_room_reader_icon('chevron') . '</span>';
        $html .= '<span class="hw-rr-group__names">';
        if ($kicker !== '') {
            $html .= '<span class="hw-rr-group__kicker">' . esc_html($kicker) . '</span>';
        }
        $html .= '<span class="hw-rr-group__title">' . esc_html($title) . '</span></span>';
        $html .= '<span class="hw-rr-group__count" data-hw-rr-group-count>' . esc_html(sprintf(/* translators: 1: chapters read, 2: chapters in group */ __('%1$d/%2$d', 'default'), $done, $total)) . '</span>';
        $html .= '<span class="hw-rr-group__bar" aria-hidden="true"><i data-hw-rr-group-fill style="width:' . esc_attr((string) $pct) . '%"></i></span>';
        $html .= '</summary>';
        $html .= '<div class="hw-rr-group__body">' . $inner . '</div>';
        return $html . '</details>';
    }
}

if (!function_exists('hw_room_reader_toc_html')) {
    /**
     * Contents for the left margin: Volume > Arc > Chapter when the story has
     * structure, otherwise a flat list.
     *
     * @param int                            $story_id
     * @param array<int,array<string,mixed>> $rows        From hw_chapter_layout_v1_get_toc_rows().
     * @param int                            $chapter_ord Current chapter ordinal.
     * @param array<int,int>                 $mins        Read minutes by chapter id.
     * @return string
     */
    function hw_room_reader_toc_html($story_id, array $rows, $chapter_ord, array $mins = []) {
        if (empty($rows)) {
            return '<p class="hw-rr-toc__empty">' . esc_html__('No published chapters yet.', 'default') . '</p>';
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
            return '<div class="hw-rr-toc hw-rr-toc--flat">' . hw_room_reader_toc_list_html($rows, $chapter_ord, $mins) . '</div>';
        }

        $html = '<div class="hw-rr-toc hw-rr-toc--tree">';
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
                $inner .= hw_room_reader_toc_group_html('arc', $arc_kicker, $arc_title !== '' ? $arc_title : $arc_kicker, $arc_rows, hw_room_reader_toc_list_html($arc_rows, $chapter_ord, $mins), $chapter_ord);
            }
            $loose = array_values($vol['volume_only'] ?? []);
            if (!empty($loose)) {
                $vol_rows = array_merge($vol_rows, $loose);
                $inner .= hw_room_reader_toc_list_html($loose, $chapter_ord, $mins);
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
            $html .= hw_room_reader_toc_group_html('volume', $vol_kicker !== $vol_title ? $vol_kicker : '', $vol_title, $vol_rows, $inner, $chapter_ord);
        }
        $ungrouped = array_values($structure['ungrouped'] ?? []);
        if (!empty($ungrouped)) {
            $html .= hw_room_reader_toc_group_html('loose', '', __('More chapters', 'default'), $ungrouped, hw_room_reader_toc_list_html($ungrouped, $chapter_ord, $mins), $chapter_ord);
        }
        return $html . '</div>';
    }
}

if (!function_exists('hw_room_reader_seg_button')) {
    /**
     * One segmented-control button.
     *
     * @param string $attr  data attribute name.
     * @param string $value
     * @param string $label Visible label.
     * @param string $icon  Icon name or ''.
     * @param bool   $show_label
     * @return string
     */
    function hw_room_reader_seg_button($attr, $value, $label, $icon = '', $show_label = true) {
        $html = '<button type="button" class="hw-rr-seg__btn" ' . esc_attr($attr) . '="' . esc_attr($value) . '" aria-pressed="false"';
        if (!$show_label) {
            $html .= ' aria-label="' . esc_attr($label) . '" title="' . esc_attr($label) . '"';
        }
        $html .= '>' . ($icon !== '' ? hw_room_reader_icon($icon) : '');
        if ($show_label) {
            $html .= '<span>' . esc_html($label) . '</span>';
        }
        return $html . '</button>';
    }
}

if (!function_exists('hw_room_reader_tool_font_html')) {
    /**
     * Font family block (sits after Text size).
     *
     * @return string
     */
    function hw_room_reader_tool_font_html() {
        $html = '<div class="hw-rr-tool hw-rr-tool--font"><div class="hw-reader-tools__legend" id="hw-rr-font-legend">' . esc_html__('Font', 'default') . '</div>';
        $html .= '<div class="hw-rr-fonts" role="group" aria-labelledby="hw-rr-font-legend">';
        foreach (hw_room_reader_fonts() as $key => $label) {
            $html .= '<button type="button" class="hw-rr-font" data-hw-rr-font="' . esc_attr($key) . '" aria-pressed="false"><span class="hw-rr-font__aa" aria-hidden="true">Aa</span><span class="hw-rr-font__name">' . esc_html($label) . '</span></button>';
        }
        return $html . '</div></div>';
    }
}

if (!function_exists('hw_room_reader_tool_para_html')) {
    /**
     * Paragraph spacing block (sits after Line spacing).
     *
     * @return string
     */
    function hw_room_reader_tool_para_html() {
        $html = '<div class="hw-rr-tool hw-rr-tool--para"><div class="hw-reader-tools__legend" id="hw-rr-para-legend">' . esc_html__('Paragraph spacing', 'default') . '</div>';
        $html .= '<div class="hw-rr-seg" role="group" aria-labelledby="hw-rr-para-legend">';
        $html .= hw_room_reader_seg_button('data-hw-rr-para', 'book', __('Book indent', 'default'), 'para-book', false);
        $html .= hw_room_reader_seg_button('data-hw-rr-para', 'tight', __('Tight', 'default'), 'para-tight', false);
        $html .= hw_room_reader_seg_button('data-hw-rr-para', 'normal', __('Normal', 'default'), 'para-normal', false);
        $html .= hw_room_reader_seg_button('data-hw-rr-para', 'airy', __('Airy', 'default'), 'para-airy', false);
        return $html . '</div></div>';
    }
}

if (!function_exists('hw_room_reader_tool_align_html')) {
    /**
     * Alignment block (sits after Reading width).
     *
     * @return string
     */
    function hw_room_reader_tool_align_html() {
        $html = '<div class="hw-rr-tool hw-rr-tool--align"><div class="hw-reader-tools__legend" id="hw-rr-align-legend">' . esc_html__('Alignment', 'default') . '</div>';
        $html .= '<div class="hw-rr-seg" role="group" aria-labelledby="hw-rr-align-legend">';
        $html .= hw_room_reader_seg_button('data-hw-rr-align', 'left', __('Left', 'default'), 'align-left');
        $html .= hw_room_reader_seg_button('data-hw-rr-align', 'justify', __('Justified', 'default'), 'align-justify');
        return $html . '</div></div>';
    }
}

if (!function_exists('hw_room_reader_tool_readers_html')) {
    /**
     * Custom readers: list, "new" button and the editor dialog.
     *
     * @return string
     */
    function hw_room_reader_tool_readers_html() {
        $fonts = hw_room_reader_fonts();
        $logged_in = is_user_logged_in();
        $html = '<div class="hw-rr-tool hw-rr-tool--readers" data-hw-rr-readers>';
        $html .= '<div class="hw-rr-readers__head"><div class="hw-reader-tools__legend" id="hw-rr-readers-legend">' . esc_html__('My readers', 'default') . '</div>';
        $html .= '<button type="button" class="hw-rr-readers__new" data-hw-rr-preset-new>' . hw_room_reader_icon('plus') . '<span>' . esc_html__('New', 'default') . '</span></button></div>';
        $html .= '<ul class="hw-rr-readers__list" data-hw-rr-preset-list aria-labelledby="hw-rr-readers-legend"></ul>';
        $html .= '<p class="hw-rr-readers__note">' . esc_html($logged_in
            ? __('Saved to your account.', 'default')
            : __('Saved in this browser. Sign in to keep them everywhere.', 'default')) . '</p>';
        $html .= '</div>';

        $html .= '<dialog class="hw-rr-editor" data-hw-rr-editor aria-labelledby="hw-rr-editor-title">';
        $html .= '<form method="dialog" class="hw-rr-editor__form" data-hw-rr-editor-form>';
        $html .= '<div class="hw-rr-editor__head"><h2 class="hw-rr-editor__title" id="hw-rr-editor-title" data-hw-rr-editor-title>' . esc_html__('New reader', 'default') . '</h2>';
        $html .= '<button type="button" class="hw-rr-editor__x" data-hw-rr-editor-cancel aria-label="' . esc_attr__('Close', 'default') . '">' . hw_room_reader_icon('close') . '</button></div>';
        $html .= '<div class="hw-rr-editor__grid">';
        $html .= '<div class="hw-rr-editor__fields">';
        $html .= '<label class="hw-rr-field hw-rr-field--wide"><span class="hw-rr-field__label">' . esc_html__('Name', 'default') . '</span><input type="text" name="name" maxlength="32" required data-hw-rr-f="name" placeholder="' . esc_attr__('Night train', 'default') . '"></label>';
        foreach (['bg' => __('Background', 'default'), 'text' => __('Text', 'default'), 'accent' => __('Accent', 'default')] as $ck => $cl) {
            $html .= '<label class="hw-rr-field hw-rr-field--color"><span class="hw-rr-field__label">' . esc_html($cl) . '</span><span class="hw-rr-color"><input type="color" name="' . esc_attr($ck) . '" data-hw-rr-f="' . esc_attr($ck) . '"><output data-hw-rr-out="' . esc_attr($ck) . '"></output></span></label>';
        }
        $html .= '<label class="hw-rr-field hw-rr-field--wide"><span class="hw-rr-field__label">' . esc_html__('Font', 'default') . '</span><select name="font" data-hw-rr-f="font">';
        foreach ($fonts as $key => $label) {
            $html .= '<option value="' . esc_attr($key) . '">' . esc_html($label) . '</option>';
        }
        $html .= '</select></label>';
        $html .= '<label class="hw-rr-field"><span class="hw-rr-field__label">' . esc_html__('Text size', 'default') . ' <output data-hw-rr-out="fontScale"></output></span><input type="range" min="0.75" max="1.65" step="0.05" name="fontScale" data-hw-rr-f="fontScale"></label>';
        $html .= '<label class="hw-rr-field"><span class="hw-rr-field__label">' . esc_html__('Line spacing', 'default') . ' <output data-hw-rr-out="lineHeight"></output></span><input type="range" min="1.15" max="2.35" step="0.2" name="lineHeight" data-hw-rr-f="lineHeight"></label>';
        $html .= '<label class="hw-rr-field"><span class="hw-rr-field__label">' . esc_html__('Paragraph spacing', 'default') . '</span><select name="para" data-hw-rr-f="para">';
        foreach (['book' => __('Book indent', 'default'), 'tight' => __('Tight', 'default'), 'normal' => __('Normal', 'default'), 'airy' => __('Airy', 'default')] as $k => $l) {
            $html .= '<option value="' . esc_attr($k) . '">' . esc_html($l) . '</option>';
        }
        $html .= '</select></label>';
        $html .= '<label class="hw-rr-field"><span class="hw-rr-field__label">' . esc_html__('Column width', 'default') . '</span><select name="width" data-hw-rr-f="width">';
        foreach ([640 => __('Narrow', 'default'), 820 => __('Comfortable', 'default'), 1020 => __('Roomy', 'default'), 1200 => __('Wide', 'default')] as $wv => $wl) {
            $html .= '<option value="' . esc_attr((string) $wv) . '">' . esc_html($wl) . '</option>';
        }
        $html .= '</select></label>';
        $html .= '<label class="hw-rr-field"><span class="hw-rr-field__label">' . esc_html__('Alignment', 'default') . '</span><select name="align" data-hw-rr-f="align"><option value="left">' . esc_html__('Left', 'default') . '</option><option value="justify">' . esc_html__('Justified', 'default') . '</option></select></label>';
        $html .= '</div>';
        $html .= '<div class="hw-rr-editor__preview" data-hw-rr-preview aria-hidden="true"><p class="hw-rr-editor__sample-k">' . esc_html__('Preview', 'default') . '</p><p class="hw-rr-editor__sample">' . esc_html__('The lamp burned low and the page held still, waiting for the next line to arrive.', 'default') . '</p><p class="hw-rr-editor__sample">' . esc_html__('She turned it over twice before she read it.', 'default') . '</p><p class="hw-rr-editor__contrast" data-hw-rr-contrast></p></div>';
        $html .= '</div>';
        $html .= '<p class="hw-rr-editor__error" data-hw-rr-editor-error role="alert" hidden></p>';
        $html .= '<div class="hw-rr-editor__foot">';
        $html .= '<button type="button" class="hw-rr-btn hw-rr-btn--ghost hw-rr-editor__delete" data-hw-rr-editor-delete hidden>' . hw_room_reader_icon('trash') . '<span>' . esc_html__('Delete', 'default') . '</span></button>';
        $html .= '<span class="hw-rr-editor__sp"></span>';
        $html .= '<button type="button" class="hw-rr-btn hw-rr-btn--outline" data-hw-rr-editor-cancel>' . esc_html__('Cancel', 'default') . '</button>';
        $html .= '<button type="submit" class="hw-rr-btn hw-rr-btn--primary" data-hw-rr-editor-save>' . esc_html__('Save reader', 'default') . '</button>';
        $html .= '</div></form></dialog>';
        return $html;
    }
}

if (!function_exists('hw_room_reader_boot_payload')) {
    /**
     * Boot data for JS/HearthWriteRoomReader.js.
     *
     * @param int $story_id
     * @return array<string,mixed>
     */
    function hw_room_reader_boot_payload($story_id) {
        $story_id = (int) $story_id;
        $logged_in = is_user_logged_in();
        $prefs = ($logged_in && function_exists('hw_reader_prefs_get')) ? hw_reader_prefs_get() : [];
        $following = false;
        /* Guests without a key cannot follow yet; asking would set a cookie mid-page. */
        if ($story_id > 0 && function_exists('hw_reader_follows_story') && ($logged_in || !empty($_COOKIE['hw_guest_key']))) {
            $following = (bool) hw_reader_follows_story($story_id);
        }
        return [
            'storyId' => $story_id,
            'loggedIn' => $logged_in,
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'presets' => hw_room_reader_sanitize_presets($prefs['presets'] ?? []),
            'activePreset' => isset($prefs['activePreset']) ? sanitize_key((string) $prefs['activePreset']) : '',
            'presetLimit' => hw_room_reader_preset_limit(),
            'following' => $following,
            'fonts' => hw_room_reader_fonts(),
        ];
    }
}

if (!function_exists('hw_room_reader_enqueue')) {
    /**
     * Room reader sheet + script, after the legacy reader (priority 100).
     *
     * @return void
     */
    function hw_room_reader_enqueue() {
        if (!is_singular('chapter') || !hw_room_reader_enabled()) {
            return;
        }
        if (!function_exists('kchw_hw_child_asset_uri') || !function_exists('kchw_hw_child_asset_ver')) {
            return;
        }
        $css_deps = [];
        foreach (['kchw-hw-chapter-reader', 'kchw-hw-room-tokens'] as $h) {
            if (wp_style_is($h, 'registered')) {
                $css_deps[] = $h;
            }
        }
        wp_enqueue_style(
            'kchw-hw-room-reader',
            kchw_hw_child_asset_uri('CSS/HearthWriteRoomReader.css'),
            $css_deps,
            kchw_hw_child_asset_ver('CSS/HearthWriteRoomReader.css')
        );
        wp_enqueue_script(
            'kchw-hw-room-reader',
            kchw_hw_child_asset_uri('JS/HearthWriteRoomReader.js'),
            array_merge(
                function_exists('hw_progress_register_script') ? [hw_progress_register_script()] : [],
                wp_script_is('kchw-hw-chapter-reader', 'registered') ? ['kchw-hw-chapter-reader'] : []
            ),
            kchw_hw_child_asset_ver('JS/HearthWriteRoomReader.js'),
            true
        );
        $story_id = function_exists('hw_chapter_layout_v1_get_story_id')
            ? (int) hw_chapter_layout_v1_get_story_id((int) get_queried_object_id())
            : 0;
        wp_add_inline_script(
            'kchw-hw-room-reader',
            'window.HWRoomReaderBoot=' . wp_json_encode(hw_room_reader_boot_payload($story_id)) . ';',
            'before'
        );
    }
}
add_action('wp_enqueue_scripts', 'hw_room_reader_enqueue', 101);
