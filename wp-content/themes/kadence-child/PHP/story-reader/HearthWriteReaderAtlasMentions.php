<?php
/**
 * Reader Atlas Discovery Badges & Inline `[[map:pin-slug]]` Chapter Prose Popovers.
 *
 * Loaded by `HearthWriteReaderAtlas.php`. Exposes:
 * - `hw_reader_atlas_marker_slug()`
 * - `hw_stories_with_reader_atlas()` (batched 1-query lookup, zero N+1)
 * - `hw_reader_atlas_badge_html()` (Clay "Interactive Atlas" badge pill)
 * - `hw_reader_atlas_chapter_order()`
 * - `hw_reader_atlas_linkify_pin_mentions()` (spoiler-checked prose replacement)
 * - `hw_reader_atlas_render_pin_popover_runtime()` (Clay pin-peek popover)
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_reader_atlas_sanitize_marker_attrs_impl')) {
    /**
     * Extract strictly allowlisted public visual attrs for a revealed marker.
     *
     * @param array<string,mixed> $attrs
     * @return array<string,mixed>
     */
    function hw_reader_atlas_sanitize_marker_attrs_impl(array $attrs, string $resolved_label, string $resolved_swatch): array {
        $icon = isset($attrs['icon']) && is_scalar($attrs['icon'])
            ? sanitize_key((string) $attrs['icon'])
            : '';

        $raw_color = '';
        if (isset($attrs['color']) && is_scalar($attrs['color'])) {
            $raw_color = trim((string) $attrs['color']);
        } elseif (isset($attrs['custom_color']) && is_scalar($attrs['custom_color'])) {
            $raw_color = trim((string) $attrs['custom_color']);
        }
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $raw_color) ? strtolower($raw_color) : '';

        $curve = '';
        if (isset($attrs['curve']) && is_scalar($attrs['curve'])) {
            $curve = sanitize_text_field((string) $attrs['curve']);
        }

        $raw_line = isset($attrs['line_style']) && is_scalar($attrs['line_style'])
            ? sanitize_key((string) $attrs['line_style'])
            : (isset($attrs['style']) && is_scalar($attrs['style']) ? sanitize_key((string) $attrs['style']) : '');
        $line_style = in_array($raw_line, ['solid', 'dashed', 'dotted'], true) ? $raw_line : 'solid';

        $font_size = '';
        if (isset($attrs['font_size']) && is_scalar($attrs['font_size'])) {
            $fs = sanitize_key((string) $attrs['font_size']);
            if (in_array($fs, ['xs', 'sm', 'md', 'lg', 'xl'], true)) {
                $font_size = $fs;
            } elseif (is_numeric($attrs['font_size'])) {
                $font_size = (string) max(8, min(48, (int) $attrs['font_size']));
            }
        }

        $raw_font_style = isset($attrs['font_style']) && is_scalar($attrs['font_style'])
            ? sanitize_key((string) $attrs['font_style'])
            : '';
        $font_style = in_array($raw_font_style, ['normal', 'italic', 'bold', 'serif', 'caps'], true)
            ? $raw_font_style
            : '';

        $rotation = 0.0;
        if (isset($attrs['rotation']) && is_numeric($attrs['rotation']) && is_finite((float) $attrs['rotation'])) {
            $rot = (float) $attrs['rotation'];
            if ($rot < -360.0) {
                $rot = -360.0;
            } elseif ($rot > 360.0) {
                $rot = 360.0;
            }
            $rotation = round($rot, 1);
        }

        $label_curve = 0.0;
        if (isset($attrs['label_curve']) && is_numeric($attrs['label_curve']) && is_finite((float) $attrs['label_curve'])) {
            $lc = (float) $attrs['label_curve'];
            if ($lc < -1.0) {
                $lc = -1.0;
            } elseif ($lc > 1.0) {
                $lc = 1.0;
            }
            $label_curve = round($lc, 2);
        }

        $label = sanitize_text_field($resolved_label);
        $label = function_exists('mb_substr') ? mb_substr($label, 0, 120) : substr($label, 0, 120);

        return [
            'icon' => $icon,
            'color' => $color,
            'swatch' => $resolved_swatch,
            'curve' => $curve,
            'line_style' => $line_style,
            'font_size' => $font_size,
            'font_style' => $font_style,
            'rotation' => $rotation,
            'label_curve' => $label_curve,
            'label' => $label,
        ];
    }
}

if (!function_exists('hw_reader_atlas_marker_slug')) {
    /**
     * Deterministic URL-safe slug for a map marker (used by [[map:pin-slug]] prose mentions).
     */
    function hw_reader_atlas_marker_slug(string $name, int $marker_id = 0): string {
        $slug = function_exists('sanitize_title')
            ? (string) sanitize_title($name)
            : strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        if ($slug === '' && $marker_id > 0) {
            return 'pin-' . $marker_id;
        }
        return $slug;
    }
}

if (!function_exists('hw_stories_with_reader_atlas')) {
    /**
     * Batched 1-query lookup returning story_id => true for stories that have at least
     * one reader-visible Atlas map. Eliminates N+1 queries on Explore / Home / Collections cards.
     *
     * @param int[] $story_ids
     * @return array<int,bool>
     */
    function hw_stories_with_reader_atlas(array $story_ids): array {
        $ids = [];
        foreach ($story_ids as $sid) {
            $n = absint($sid);
            if ($n > 0) {
                $ids[$n] = true;
            }
        }
        $unique_ids = array_keys($ids);
        if ($unique_ids === []) {
            return [];
        }
        $result = array_fill_keys($unique_ids, false);
        $table = hw_reader_atlas_table_name('hw_story_manager_entities');
        if (!hw_reader_atlas_table_exists($table)) {
            return $result;
        }
        global $wpdb;
        $placeholders = implode(', ', array_fill(0, count($unique_ids), '%d'));
        $args = array_merge([$table, 'map'], $unique_ids);
        $sql = "SELECT story_id, attrs FROM %i WHERE entity_type = %s AND story_id IN ($placeholders)"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$args), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        foreach ($rows ?: [] as $row) {
            $sid = (int) ($row['story_id'] ?? 0);
            if ($sid <= 0 || !empty($result[$sid])) {
                continue;
            }
            $attrs = hw_reader_atlas_decode_attrs($row['attrs'] ?? '');
            if (($attrs['reader_visible'] ?? '') === '1') {
                $result[$sid] = true;
            }
        }
        return $result;
    }
}

if (!function_exists('hw_reader_atlas_badge_html')) {
    /**
     * Compact Clay "Interactive Atlas" badge pill for Story Hero / Story Cards.
     */
    function hw_reader_atlas_badge_html(int $story_id, bool $link_to_lore = true): string {
        if ($story_id <= 0 || !hw_story_has_reader_atlas($story_id)) {
            return '';
        }
        $icon = '<svg width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<path d="M1.5 3.5 5.5 2l5 2 4-1.5v10l-4 1.5-5-2-4 1.5z"/>'
            . '<path d="M5.5 2v10M10.5 4v10"/></svg>';
        $label = esc_html__('Interactive Atlas', 'default');
        if ($link_to_lore) {
            $url = get_permalink($story_id);
            $href = $url ? ($url . '#lore') : '#lore';
            return '<a class="hw-atlas-badge-pill" href="' . esc_url($href) . '" data-tab="lore">'
                . $icon . '<span>' . $label . '</span></a>';
        }
        return '<span class="hw-atlas-badge-pill">' . $icon . '<span>' . $label . '</span></span>';
    }
}

if (!function_exists('hw_reader_atlas_chapter_order')) {
    /**
     * Resolve a published chapter's 1-based ordinal within its story (0 if unpublished/unknown).
     */
    function hw_reader_atlas_chapter_order(int $story_id, int $chapter_id): int {
        if ($story_id <= 0 || $chapter_id <= 0) {
            return 0;
        }
        static $cache = [];
        $key = $story_id . ':' . $chapter_id;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $published = hw_reader_atlas_published_chapters($story_id);
        foreach ($published as $ch) {
            $cache[$story_id . ':' . (int) $ch['id']] = (int) $ch['order'];
        }
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = 0;
        }
        return $cache[$key];
    }
}

if (!function_exists('hw_reader_atlas_pin_mention_store')) {
    /**
     * Per-request store of revealed pin-peek metadata collected while rendering chapter prose.
     *
     * @param array<string,mixed>|null $add
     * @return array<string,array<string,mixed>>
     */
    function hw_reader_atlas_pin_mention_store(?array $add = null, bool $reset = false): array {
        static $items = [];
        if ($reset) {
            $items = [];
        }
        if (is_array($add) && !empty($add['key'])) {
            $items[(string) $add['key']] = $add;
        }
        return $items;
    }
}

if (!function_exists('hw_reader_atlas_linkify_pin_mentions')) {
    /**
     * Replace inline `[[map:pin-slug]]` or `[[map:pin-slug|Custom Label]]` tokens in chapter
     * prose with spoiler-checked interactive pin-popover anchors.
     *
     * Never leaks pins gated to future chapters: unrevealed or unknown tokens degrade cleanly
     * to plain text so no spoiler information ever reaches the client.
     */
    function hw_reader_atlas_linkify_pin_mentions(string $html, int $story_id, int $chapter_id = 0): string {
        if ($html === '' || strpos($html, '[[map:') === false || $story_id <= 0) {
            return $html;
        }
        if (!hw_story_has_reader_atlas($story_id)) {
            return (string) preg_replace_callback(
                '/\[\[map:([a-zA-Z0-9_-]{1,80})(?:\|([^\]]{1,120}))?\]\]/',
                static function (array $m): string {
                    $custom = isset($m[2]) ? trim($m[2]) : '';
                    if ($custom !== '') {
                        return esc_html($custom);
                    }
                    return esc_html(ucwords(str_replace(['-', '_'], ' ', $m[1])));
                },
                $html
            );
        }

        $chapter_ord = $chapter_id > 0 ? hw_reader_atlas_chapter_order($story_id, $chapter_id) : 0;
        $requested_max = $chapter_ord > 0 ? $chapter_ord : null;

        static $payload_cache = [];
        $cache_key = $story_id . ':' . ($requested_max === null ? 'auto' : (string) $requested_max);
        if (!isset($payload_cache[$cache_key])) {
            $payload_cache[$cache_key] = hw_reader_atlas_build_payload($story_id, $requested_max);
        }
        $payload = $payload_cache[$cache_key];
        $effective_ch = (int) ($payload['effective_max_chapter'] ?? 0);

        $index = [];
        foreach ($payload['maps'] ?? [] as $map) {
            $map_id = (int) ($map['id'] ?? 0);
            $map_name = (string) ($map['name'] ?? '');
            foreach ($map['markers'] ?? [] as $marker) {
                $loc_summary = trim((string) ($marker['location']['summary'] ?? ''));
                $marker_summary = trim((string) ($marker['summary'] ?? ''));
                $entry = [
                    'map_id' => $map_id,
                    'map_name' => $map_name,
                    'marker_id' => (int) ($marker['id'] ?? 0),
                    'slug' => (string) ($marker['slug'] ?? hw_reader_atlas_marker_slug((string) ($marker['name'] ?? ''), (int) ($marker['id'] ?? 0))),
                    'name' => (string) ($marker['name'] ?? ''),
                    'kind' => (string) ($marker['kind'] ?? 'pin'),
                    'swatch' => (string) ($marker['attrs']['swatch'] ?? 'accent'),
                    'summary' => $loc_summary !== '' ? $loc_summary : $marker_summary,
                    'location_name' => (string) ($marker['location']['name'] ?? ''),
                    'chapters' => is_array($marker['chapters'] ?? null) ? array_slice($marker['chapters'], 0, 4) : [],
                    'chapter_ord' => $effective_ch,
                ];
                $keys = array_filter([
                    strtolower($entry['slug']),
                    $entry['location_name'] !== '' ? strtolower(hw_reader_atlas_marker_slug($entry['location_name'])) : '',
                    $entry['marker_id'] > 0 ? (string) $entry['marker_id'] : '',
                ]);
                foreach ($keys as $k) {
                    if (!isset($index[$k])) {
                        $index[$k] = $entry;
                    }
                }
            }
        }

        // Split on HTML tags so we only replace tokens inside prose text nodes, never inside attributes.
        $parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return $html;
        }
        $in_anchor = 0;
        foreach ($parts as $i => $segment) {
            if ($segment === '') {
                continue;
            }
            if ($segment[0] === '<') {
                if (preg_match('/^<a\b/i', $segment)) {
                    $in_anchor++;
                } elseif (preg_match('/^<\/a\s*>/i', $segment) && $in_anchor > 0) {
                    $in_anchor--;
                }
                continue;
            }
            if ($in_anchor > 0 || strpos($segment, '[[map:') === false) {
                continue;
            }
            $parts[$i] = (string) preg_replace_callback(
                '/\[\[map:([a-zA-Z0-9_-]{1,80})(?:\|([^\]]{1,120}))?\]\]/',
                static function (array $m) use ($index, $story_id, $effective_ch): string {
                    $raw_slug = strtolower(sanitize_key($m[1]));
                    $custom = isset($m[2]) ? trim($m[2]) : '';
                    $hit = $index[$raw_slug] ?? null;
                    if (!is_array($hit)) {
                        // Future/spoiler-gated or unknown pin: degrade safely to plain text.
                        return esc_html($custom !== '' ? $custom : ucwords(str_replace(['-', '_'], ' ', $m[1])));
                    }
                    $display = $custom !== '' ? $custom : ($hit['location_name'] !== '' ? $hit['location_name'] : $hit['name']);
                    $store_key = $story_id . ':' . $hit['slug'];
                    hw_reader_atlas_pin_mention_store([
                        'key' => $store_key,
                        'story_id' => $story_id,
                        'map_id' => $hit['map_id'],
                        'map_name' => $hit['map_name'],
                        'marker_id' => $hit['marker_id'],
                        'slug' => $hit['slug'],
                        'name' => $hit['location_name'] !== '' ? $hit['location_name'] : $hit['name'],
                        'kind' => $hit['kind'],
                        'swatch' => $hit['swatch'],
                        'summary' => $hit['summary'],
                        'chapter_ord' => $effective_ch,
                    ]);
                    return '<a class="hw-atlas-pin-mention" href="#hw-atlas-pin-' . esc_attr($hit['slug']) . '"'
                        . ' data-hw-atlas-pin="' . esc_attr($hit['slug']) . '"'
                        . ' data-hw-atlas-story="' . esc_attr((string) $story_id) . '"'
                        . ' data-hw-atlas-map-id="' . esc_attr((string) $hit['map_id']) . '"'
                        . ' data-hw-atlas-marker-id="' . esc_attr((string) $hit['marker_id']) . '"'
                        . ' data-hw-atlas-chapter="' . esc_attr((string) $effective_ch) . '"'
                        . ' role="button" aria-haspopup="dialog" aria-expanded="false">'
                        . esc_html($display)
                        . '</a>';
                },
                $segment
            );
        }

        return implode('', $parts);
    }
}

if (!function_exists('hw_reader_atlas_filter_chapter_content')) {
    /**
     * Filter `the_content` on chapter posts to linkify `[[map:pin-slug]]` prose mentions.
     *
     * @param mixed $content
     * @return mixed
     */
    function hw_reader_atlas_filter_chapter_content($content) {
        if (!is_string($content) || strpos($content, '[[map:') === false || is_admin()) {
            return $content;
        }
        $post = get_post();
        if (!$post instanceof WP_Post || $post->post_type !== 'chapter') {
            return $content;
        }
        $story_id = (int) get_post_meta($post->ID, 'story', true);
        if ($story_id <= 0) {
            $story_id = (int) get_post_meta($post->ID, 'story_id', true);
        }
        if ($story_id <= 0) {
            $story_id = (int) get_post_meta($post->ID, '_hw_story_id', true);
        }
        if ($story_id <= 0) {
            return $content;
        }
        return hw_reader_atlas_linkify_pin_mentions($content, $story_id, (int) $post->ID);
    }
}
add_filter('the_content', 'hw_reader_atlas_filter_chapter_content', 12);

if (!function_exists('hw_reader_atlas_render_pin_popover_runtime')) {
    /**
     * Output lightweight Clay pin-popover styles & click handler when a chapter page
     * has an interactive Atlas or rendered `[[map:pin-slug]]` mentions.
     */
    function hw_reader_atlas_render_pin_popover_runtime(): void {
        if (is_admin()) {
            return;
        }
        $pins = hw_reader_atlas_pin_mention_store();
        $is_chapter = function_exists('is_singular') && is_singular('chapter');
        if ($pins === [] && !$is_chapter) {
            return;
        }
        if ($is_chapter && $pins === []) {
            $post = get_post();
            $sid = $post instanceof WP_Post ? (int) get_post_meta($post->ID, 'story', true) : 0;
            if ($sid <= 0 && $post instanceof WP_Post) {
                $sid = (int) get_post_meta($post->ID, 'story_id', true);
            }
            if ($sid <= 0 || !hw_story_has_reader_atlas($sid)) {
                return;
            }
        }
        $json = wp_json_encode($pins, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        if (!is_string($json)) {
            $json = '{}';
        }
        echo '<style id="hw-atlas-pin-mention-css">'
            . '.hw-atlas-pin-mention{display:inline-flex;align-items:baseline;gap:3px;color:var(--clink);text-decoration:underline dotted;text-underline-offset:3px;font-weight:600;cursor:pointer;}'
            . '.hw-atlas-pin-mention::before{content:"";display:inline-block;width:7px;height:7px;border-radius:var(--hw-radius-pill,999px);background:var(--cbtn);align-self:center;flex:none;}'
            . '.hw-atlas-pin-mention:hover,.hw-atlas-pin-mention:focus-visible{color:var(--text);text-decoration-style:solid;}'
            . '.hw-atlas-pin-pop{position:fixed;z-index:11000;width:min(310px,calc(100vw - 24px));padding:14px 16px;border:1px solid var(--cline);border-radius:var(--r-well,12px);background:var(--surface);color:var(--text);box-shadow:var(--raised);font-family:var(--ui);display:grid;gap:8px;}'
            . '.hw-atlas-pin-pop[hidden]{display:none;}'
            . '.hw-atlas-pin-pop__head{display:flex;align-items:center;justify-content:space-between;gap:8px;}'
            . '.hw-atlas-pin-pop__title{margin:0;color:var(--text);font:700 17px/1.2 var(--disp);}'
            . '.hw-atlas-pin-pop__close{width:28px;height:28px;padding:0;border:1px solid var(--cline);border-radius:var(--hw-radius-pill,999px);background:var(--control);color:var(--muted);cursor:pointer;font:700 15px/1 var(--ui);}'
            . '.hw-atlas-pin-pop__summary{margin:0;color:var(--muted);font:400 13.5px/1.5 var(--acc);}'
            . '.hw-atlas-pin-pop__foot{display:flex;align-items:center;justify-content:flex-end;gap:8px;padding-top:4px;}'
            . '.hw-atlas-pin-pop__open{padding:7px 13px;border:1px solid var(--cbtn);border-radius:var(--hw-radius-pill,999px);background:var(--pri-shine);color:var(--pri-ink);font:600 12.5px/1.2 var(--ui);cursor:pointer;box-shadow:var(--clay-press);}'
            . '.hw-atlas-badge-pill{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border:1px solid var(--cline);border-radius:var(--hw-radius-pill,999px);background:var(--well);color:var(--clink);font:600 11.5px/1.2 var(--ui);text-decoration:none;box-shadow:var(--clay-recess);}'
            . '.hw-atlas-badge-pill:hover{border-color:var(--clink);color:var(--text);}'
            . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        $script = '<script id="hw-atlas-pin-mention-js">(function(){'
            . 'var data=' . $json . ';'
            . 'var pop=null,activeLink=null,payloadCache={};'
            . 'function ensurePop(){'
            . 'if(pop)return pop;'
            . 'pop=document.createElement("aside");'
            . 'pop.className="hw-atlas-pin-pop";pop.setAttribute("role","dialog");pop.setAttribute("aria-label","Map location");pop.hidden=true;'
            . 'pop.innerHTML=\'<div class="hw-atlas-pin-pop__head"><h3 class="hw-atlas-pin-pop__title"></h3><button type="button" class="hw-atlas-pin-pop__close" aria-label="Close">×</button></div><p class="hw-atlas-pin-pop__summary"></p><div class="hw-atlas-pin-pop__foot"><button type="button" class="hw-atlas-pin-pop__open">Open on Atlas</button></div>\';'
            . 'document.body.appendChild(pop);'
            . 'pop.querySelector(".hw-atlas-pin-pop__close").addEventListener("click",closePop);'
            . 'return pop;}'
            . 'function closePop(){if(pop)pop.hidden=true;if(activeLink){activeLink.setAttribute("aria-expanded","false");activeLink=null;}}'
            . 'function positionPop(anchor){'
            . 'var r=anchor.getBoundingClientRect(),p=ensurePop();'
            . 'p.hidden=false;var pr=p.getBoundingClientRect();'
            . 'var top=r.bottom+8;if(top+pr.height>window.innerHeight-12)top=Math.max(12,r.top-pr.height-8);'
            . 'var left=Math.max(12,Math.min(window.innerWidth-pr.width-12,r.left));'
            . 'p.style.top=top+"px";p.style.left=left+"px";}'
            . 'function openInAtlas(info){'
            . 'closePop();'
            . 'var detail={mapId:Number(info.map_id||0),markerId:Number(info.marker_id||0),pinSlug:String(info.slug||""),spoilerSafe:true,chapterOrder:Number(info.chapter_ord||0)};'
            . 'window.__hwReaderAtlasIntent=detail;'
            . 'var sheet=document.getElementById("hw-rd-sheet-atlas");'
            . 'if(sheet&&sheet.hidden){var btn=document.querySelector("[data-hw-rd-open=\\"atlas\\"]");if(btn)btn.click();}'
            . 'if(typeof window.__hwLoadReaderAtlas==="function"){window.__hwLoadReaderAtlas();}'
            . 'window.dispatchEvent(new CustomEvent("hw:reader-atlas:open",{detail:detail}));'
            . '}'
            . 'function showInfo(anchor,info){'
            . 'var p=ensurePop();'
            . 'p.querySelector(".hw-atlas-pin-pop__title").textContent=info.name||anchor.textContent||"Location";'
            . 'var sumEl=p.querySelector(".hw-atlas-pin-pop__summary");'
            . 'var summaryText=(info.location&&info.location.summary)||info.summary||"";'
            . 'sumEl.textContent=summaryText||"Explore this location on the interactive story map.";'
            . 'var openBtn=p.querySelector(".hw-atlas-pin-pop__open");'
            . 'openBtn.onclick=function(){openInAtlas(info);};'
            . 'if(activeLink)activeLink.setAttribute("aria-expanded","false");'
            . 'activeLink=anchor;anchor.setAttribute("aria-expanded","true");'
            . 'positionPop(anchor);}'
            . 'function fetchFallback(anchor,slug){'
            . 'var island=document.querySelector("[data-hw-island=\\"reader-atlas\\"]");'
            . 'var storyId=Number(anchor.getAttribute("data-hw-atlas-story")||(island&&island.getAttribute("data-story-id"))||0);'
            . 'var chSec=anchor.closest("[data-chapter-index]");'
            . 'var chOrd=Number(anchor.getAttribute("data-hw-atlas-chapter")||(chSec&&chSec.getAttribute("data-chapter-index"))||0);'
            . 'if(!island||!storyId)return;'
            . 'var key=storyId+":"+chOrd;'
            . 'function matchFrom(payload){'
            . 'var maps=(payload&&payload.maps)||[];'
            . 'for(var i=0;i<maps.length;i++){var ms=maps[i].markers||[];for(var j=0;j<ms.length;j++){'
            . 'if((ms[j].slug||"").toLowerCase()===slug||String(ms[j].id)===slug){'
            . 'return {map_id:maps[i].id,map_name:maps[i].name,marker_id:ms[j].id,slug:ms[j].slug||slug,name:(ms[j].location&&ms[j].location.name)||ms[j].name,summary:(ms[j].location&&ms[j].location.summary)||ms[j].summary||"",chapter_ord:chOrd};'
            . '}}}return null;}'
            . 'if(payloadCache[key]){var hit=matchFrom(payloadCache[key]);if(hit)showInfo(anchor,hit);return;}'
            . 'var ajax=island.getAttribute("data-ajax-url")||"";var nonce=island.getAttribute("data-nonce")||"";'
            . 'if(!ajax||!nonce)return;'
            . 'var sep=ajax.indexOf("?")>=0?"&":"?";'
            . 'fetch(ajax+sep+"action=hw_reader_atlas_payload&nonce="+encodeURIComponent(nonce)+"&story_id="+storyId+(chOrd>0?"&max_chapter="+chOrd:""),{credentials:"same-origin"})'
            . '.then(function(r){return r.json();}).then(function(j){if(j&&j.success&&j.data){payloadCache[key]=j.data;var hit=matchFrom(j.data);if(hit)showInfo(anchor,hit);}}).catch(function(){});'
            . '}'
            . 'document.addEventListener("click",function(e){'
            . 'var t=e.target&&e.target.closest?e.target.closest("a.hw-atlas-pin-mention"):null;'
            . 'if(t){e.preventDefault();'
            . 'var slug=String(t.getAttribute("data-hw-atlas-pin")||"").toLowerCase();'
            . 'if(!slug){var h=String(t.getAttribute("href")||"");if(h.indexOf("#hw-atlas-pin-")===0)slug=h.slice(14).toLowerCase();}'
            . 'var sid=String(t.getAttribute("data-hw-atlas-story")||"");'
            . 'var hit=(sid&&data[sid+":"+slug])||null;'
            . 'if(!hit){Object.keys(data).forEach(function(k){if(!hit&&data[k]&&data[k].slug===slug)hit=data[k];});}'
            . 'if(hit)showInfo(t,hit);else if(slug)fetchFallback(t,slug);'
            . 'return;}'
            . 'if(pop&&!pop.hidden&&!pop.contains(e.target))closePop();'
            . '});'
            . 'document.addEventListener("keydown",function(e){if(e.key==="Escape")closePop();});'
            . '})();</script>' . "\n";
        echo $script; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted inline script with wp_json_encode payload
    }
}
add_action('wp_footer', 'hw_reader_atlas_render_pin_popover_runtime', 35);

if (!function_exists('hw_reader_atlas_rate_limit_allow')) {
    /**
     * Lightweight rate limit for Reader Atlas AJAX requests (per-user or per-IP bucket).
     */
    function hw_reader_atlas_rate_limit_allow(): bool {
        $logged_in = function_exists('is_user_logged_in') && is_user_logged_in();
        $action = $logged_in ? 'reader_atlas_user' : 'reader_atlas_guest';
        $max = $logged_in ? 120 : 60;
        $window = 60;

        if (function_exists('hw_rate_limit_allow')) {
            return (bool) hw_rate_limit_allow($action, $max, $window);
        }
        if (!function_exists('get_transient') || !function_exists('set_transient')) {
            return true;
        }
        if ($logged_in && function_exists('get_current_user_id')) {
            $subject = 'u_' . (int) get_current_user_id();
        } else {
            $ip = isset($_SERVER['REMOTE_ADDR'])
                ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR']))
                : 'x';
            $subject = 'ip_' . substr(md5($ip), 0, 16);
        }
        $key = 'hw_rl_' . $action . '_' . $subject;
        $count = (int) get_transient($key);
        if ($count >= $max) {
            return false;
        }
        set_transient($key, $count + 1, $window);
        return true;
    }
}

if (!function_exists('hw_reader_atlas_invalidate_cache')) {
    /**
     * Bust short-lived Reader Atlas payload caches whenever a story's maps or markers change.
     */
    function hw_reader_atlas_invalidate_cache(int $story_id): void {
        if ($story_id <= 0) {
            return;
        }
        $ver = sprintf('%.6f_%d', microtime(true), function_exists('wp_rand') ? wp_rand(1000, 9999) : mt_rand(1000, 9999));
        $ttl = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
        $ver_key = 'hw_ratlas_ver_' . $story_id;
        if (function_exists('wp_cache_set')) {
            wp_cache_set($ver_key, $ver, 'hw_reader_atlas', $ttl);
        }
        if (function_exists('set_transient')) {
            set_transient($ver_key, $ver, $ttl);
        }
    }
}

if (!function_exists('hw_reader_atlas_map_updated_hash')) {
    /**
     * Compute a compact version hash reflecting story map writes and published chapter count.
     */
    function hw_reader_atlas_map_updated_hash(int $story_id, int $max_published = 0): string {
        $ver_key = 'hw_ratlas_ver_' . $story_id;
        $stamp = '';
        if (function_exists('wp_cache_get')) {
            $cached = wp_cache_get($ver_key, 'hw_reader_atlas');
            if (is_string($cached) && $cached !== '') {
                $stamp = $cached;
            }
        }
        if ($stamp === '' && function_exists('get_transient')) {
            $trans = get_transient($ver_key);
            if (is_string($trans) && $trans !== '') {
                $stamp = $trans;
            }
        }

        $db_sig = '';
        $table = hw_reader_atlas_table_name('hw_story_manager_entities');
        if (hw_reader_atlas_table_exists($table)) {
            global $wpdb;
            if (is_object($wpdb) && method_exists($wpdb, 'get_row')) {
                $meta = $wpdb->get_row($wpdb->prepare(
                    'SELECT MAX(updated_at) AS max_u, COUNT(*) AS cnt FROM %i WHERE story_id = %d AND entity_type IN (%s, %s, %s, %s)',
                    $table,
                    $story_id,
                    'map',
                    'map_marker',
                    'location',
                    'timeline_event'
                ), ARRAY_A);
                if (is_array($meta)) {
                    $db_sig = (string) ($meta['max_u'] ?? '') . ':' . (int) ($meta['cnt'] ?? 0);
                }
            }
        }

        return substr(md5($stamp . '|' . $db_sig . '|' . $max_published), 0, 12);
    }
}

if (!function_exists('hw_reader_atlas_cache_key')) {
    /**
     * Build a deterministic cache key scoped by (story_id, chapter_num, map_updated_hash).
     */
    function hw_reader_atlas_cache_key(int $story_id, int $chapter_num, string $updated_hash): string {
        return 'hw_ratlas_' . $story_id . '_' . max(0, $chapter_num) . '_' . sanitize_key($updated_hash);
    }
}

if (!function_exists('hw_reader_atlas_get_cached_payload')) {
    /**
     * Return a spoiler-safe Reader Atlas payload with short transient/object caching.
     *
     * @param int|null $requested_max_chapter
     * @return array<string,mixed>
     */
    function hw_reader_atlas_get_cached_payload(int $story_id, ?int $requested_max_chapter = null): array {
        $post = function_exists('get_post') ? get_post($story_id) : null;
        $cacheable = ($post instanceof WP_Post)
            && ($post->post_status === 'publish')
            && (!function_exists('post_password_required') || !post_password_required($post));

        if (!$cacheable) {
            return hw_reader_atlas_build_payload($story_id, $requested_max_chapter);
        }

        $progress = hw_reader_atlas_story_progress($story_id);
        $max_published = (int) ($progress['max_published'] ?? 0);
        $reader_progress = (int) ($progress['reader_progress'] ?? 0);
        $effective_chapter = $requested_max_chapter !== null
            ? min($max_published, max(0, $requested_max_chapter))
            : $reader_progress;

        $hash = hw_reader_atlas_map_updated_hash($story_id, $max_published);
        $cache_key = hw_reader_atlas_cache_key($story_id, $effective_chapter, $hash);

        $hit = false;
        if (function_exists('wp_cache_get')) {
            $cached = wp_cache_get($cache_key, 'hw_reader_atlas');
            if (is_array($cached) && isset($cached['story_id'])) {
                $hit = $cached;
            }
        }
        if ($hit === false && function_exists('get_transient')) {
            $trans = get_transient($cache_key);
            if (is_array($trans) && isset($trans['story_id'])) {
                $hit = $trans;
            }
        }
        if (is_array($hit)) {
            $hit['reader_max_chapter'] = $reader_progress;
            $hit['effective_max_chapter'] = $effective_chapter;
            return $hit;
        }

        $payload = hw_reader_atlas_build_payload($story_id, $effective_chapter);
        $to_store = $payload;
        $to_store['reader_max_chapter'] = 0;
        $ttl = 300;
        if (function_exists('wp_cache_set')) {
            wp_cache_set($cache_key, $to_store, 'hw_reader_atlas', $ttl);
        }
        if (function_exists('set_transient')) {
            set_transient($cache_key, $to_store, $ttl);
        }
        $payload['reader_max_chapter'] = $reader_progress;
        return $payload;
    }
}
