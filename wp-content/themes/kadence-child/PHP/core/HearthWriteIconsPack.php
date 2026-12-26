<?php
/**
 * Hearthwrite Icon Pack v1
 * Replace your existing hw_icon() function with this full outline icon pack.
 * All icons are stroke-based and designed to render like the orange outline sheet.
 *
 * WPCode / ownership: this file must define ONLY hw_icon() (+ optional CSS helper).
 * Do NOT paste hw_table_name() or other Core Systems helpers here — that causes
 * "Cannot redeclare hw_table_name()" when Core Systems also loads.
 */

if (!defined('ABSPATH')) exit;

if (!function_exists('hw_pack_icon_html')) {
    /**
     * Inline Option A Editorial Nib & Wash SVG from assets/hw-icons/{$name}.svg
     * so currentColor inherits Clay tokens across Dark, Light, and active pills.
     *
     * @param string $name  Pack key (e.g. 'genre-horror', 'stat-rating').
     * @param string $class Extra wrapper classes.
     * @param int    $size  Pixel square dimension.
     * @return string
     */
    function hw_pack_icon_html($name, $class = '', $size = 16) {
        static $cache = [];
        $key = sanitize_key((string) $name);
        if ($key === 'genre-scifi') {
            $key = 'genre-sci-fi';
        }
        if ($key === '') {
            return '';
        }
        if (!array_key_exists($key, $cache)) {
            $svg = '';
            if (function_exists('get_stylesheet_directory')) {
                $path = trailingslashit((string) get_stylesheet_directory()) . 'assets/hw-icons/' . $key . '.svg';
                if (is_readable($path)) {
                    $raw = (string) file_get_contents($path);
                    if ($raw !== '') {
                        $svg = preg_replace('/\sstyle="[^"]*"/', '', $raw, 1);
                        $svg = preg_replace('/\swidth="[^"]*"/', '', (string) $svg, 1);
                        $svg = preg_replace('/\sheight="[^"]*"/', '', (string) $svg, 1);
                        $svg = preg_replace(
                            '/<svg\s+/',
                            '<svg width="100%" height="100%" focusable="false" aria-hidden="true" style="display:block" ',
                            (string) $svg,
                            1
                        );
                    }
                }
            }
            $cache[$key] = trim((string) $svg);
        }
        if ($cache[$key] === '') {
            return '';
        }
        static $seq = 0;
        $seq++;
        $svg_out = $cache[$key];
        if (strpos($svg_out, 'hw-p-') !== false) {
            $svg_out = str_replace('hw-p-', 'hw-p-s' . $seq . '-', $svg_out);
        }
        $px = max(10, (int) $size);
        $classes = trim('hw-pack-icon hw-pack-icon--svg hw-pack-icon--' . $key . ' ' . (string) $class);
        return '<span class="' . esc_attr($classes) . '" style="width:' . $px . 'px;height:' . $px . 'px;display:inline-flex;align-items:center;justify-content:center;flex:none" aria-hidden="true">' . $svg_out . '</span>';
    }
}

/**
 * File-based icons (Recraft genre + rank SVGs) — not stroke paths.
 */
if (!function_exists('hw_icon_assets')) {
    function hw_icon_assets() {
        $base = 'assets/icons/recraft-genres-ranks/';
        return [
            'rank-gold'       => $base . 'rank-gold.svg',
            'rank-silver'     => $base . 'rank-silver.svg',
            'rank-bronze'     => $base . 'rank-bronze.svg',
        ];
    }
}

if (!function_exists('hw_rank_icon_name')) {
    function hw_rank_icon_name($rank) {
        $rank = (int) $rank;
        if ($rank === 1) {
            return 'rank-gold';
        }
        if ($rank === 2) {
            return 'rank-silver';
        }
        if ($rank === 3) {
            return 'rank-bronze';
        }
        return '';
    }
}

if (!function_exists('hw_icon_asset_url')) {
    function hw_icon_asset_url($name) {
        $assets = hw_icon_assets();
        $name = sanitize_key((string) $name);
        if (!isset($assets[$name])) {
            return '';
        }
        $rel = (string) $assets[$name];
        // Rank medals were removed from assets/; never emit a 404 <img> (naturalWidth 0).
        if (function_exists('get_stylesheet_directory')) {
            $path = trailingslashit((string) get_stylesheet_directory()) . ltrim(str_replace('\\', '/', $rel), '/');
            if ($path === '' || !is_readable($path)) {
                return '';
            }
        }
        if (function_exists('kchw_hw_child_asset_uri') && function_exists('kchw_hw_child_asset_ver')) {
            return kchw_hw_child_asset_uri($rel) . '?ver=' . rawurlencode(kchw_hw_child_asset_ver($rel));
        }
        if (function_exists('get_stylesheet_directory_uri')) {
            return trailingslashit(get_stylesheet_directory_uri()) . $rel;
        }
        return '';
    }
}

if (!function_exists('hw_currency_icon_svg')) {
    /**
     * Canonical Direction E (Refined & Sharpened) multi-plane sculpted SVG
     * for HearthWrite's dual digital currencies: Embers (premium) and Wisps (earned).
     *
     * @param string $currency 'ember'|'embers'|'real_money' or 'wisp'|'wisps'|'site_currency'
     * @param string $class    Optional extra classes on the wrapper span.
     * @return string
     */
    function hw_currency_icon_svg($currency, $class = '') {
        static $seq = 0;
        $seq++;
        $uid = 'c' . $seq;
        $key = sanitize_key((string) $currency);
        $is_wisp = in_array($key, ['wisp', 'wisps', 'site_currency'], true);
        $kind = $is_wisp ? 'wisp' : 'ember';

        if ($is_wisp) {
            $svg = '<svg class="hw-currency-svg hw-currency-svg--wisp" viewBox="10 4 46 54" fill="none" stroke="none" focusable="false" aria-hidden="true" style="display:block;width:100%;height:100%;stroke:none;stroke-width:0" xmlns="http://www.w3.org/2000/svg">'
                . '<defs>'
                . '<linearGradient id="wr-rib-' . $uid . '" x1="0.15" y1="0" x2="0.85" y2="1"><stop offset="0%" stop-color="#ffffff"/><stop offset="30%" stop-color="#bde5ff"/><stop offset="68%" stop-color="#589ce8"/><stop offset="100%" stop-color="#214c94"/></linearGradient>'
                . '<linearGradient id="wr-in-' . $uid . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#f2fbff"/><stop offset="50%" stop-color="#8ecaff"/><stop offset="100%" stop-color="#2d63b8"/></linearGradient>'
                . '<radialGradient id="wr-prl-' . $uid . '" cx="36%" cy="32%" r="68%"><stop offset="0%" stop-color="#ffffff"/><stop offset="48%" stop-color="#e0f4ff"/><stop offset="85%" stop-color="#87c5ff"/><stop offset="100%" stop-color="#4584d6"/></radialGradient>'
                . '</defs>'
                . '<path d="M41.5 6.5 C28.5 10.2 15.8 20.4 14.8 35 C14.1 45.2 21.4 54.4 31.8 55.2 C44 56.2 52.6 46.6 50.8 34.2 C49.6 25.8 42.6 20.8 35.8 22.2 C41.6 24.8 44.6 30.8 43.2 37.2 C41.7 43.8 35.6 47.4 29.4 45.4 C22.6 43.2 20.8 35.6 23.8 28.2 C26.8 20.8 35.4 14.2 41.5 6.5 Z" fill="url(#wr-rib-' . $uid . ')" stroke="none"/>'
                . '<path d="M41.5 6.5 C31.5 11.4 20.8 20.5 18.8 33.8 C17.6 42.2 22.6 50.2 31.2 51.8 C22.4 51.5 16.4 43.6 17 34.4 C17.8 21.8 28.8 12.2 41.5 6.5 Z" fill="url(#wr-in-' . $uid . ')" opacity="0.92" stroke="none"/>'
                . '<path d="M49.6 33.5 C51.2 43.6 44.2 53.6 32.2 54.6 C39.8 52.5 45.8 46.2 46.6 37.8 C47 34 46.6 30.8 45.4 28.2 C47.6 29.6 49 31.4 49.6 33.5 Z" fill="#183873" opacity="0.65" stroke="none"/>'
                . '<path d="M39.5 8.2 C28.6 12.4 18.6 21.4 16.8 34.2 C16.3 38.2 17.2 42.2 19 45.4" fill="none" stroke="#ffffff" stroke-opacity="0.82" stroke-width="1.25" stroke-linecap="round"/>'
                . '<path d="M38.2 23.6 C42.2 26.2 44.2 31 43.2 36.8" fill="none" stroke="#e6f6ff" stroke-opacity="0.65" stroke-width="1" stroke-linecap="round"/>'
                . '<circle cx="33" cy="35.2" r="10.2" fill="#bce6ff" opacity="0.38" stroke="none"/>'
                . '<circle cx="33" cy="35.2" r="7.8" fill="url(#wr-prl-' . $uid . ')" stroke="#ffffff" stroke-opacity="0.82" stroke-width="0.9"/>'
                . '<path d="M33 28.4 L34.6 33.6 L39.8 35.2 L34.6 36.8 L33 42 L31.4 36.8 L26.2 35.2 L31.4 33.6 Z" fill="#ffffff" stroke="none"/>'
                . '<ellipse cx="30.6" cy="32.2" rx="2.2" ry="1.3" transform="rotate(-35 30.6 32.2)" fill="#ffffff" opacity="0.95" stroke="none"/>'
                . '<path d="M48.5 12.5 L49.8 16.4 L53.7 17.7 L49.8 19 L48.5 22.9 L47.2 19 L43.3 17.7 L47.2 16.4 Z" fill="#e8f7ff" stroke="none"/>'
                . '<circle cx="48.5" cy="17.7" r="1.2" fill="#ffffff" stroke="none"/>'
                . '<circle cx="16.8" cy="17.2" r="1.8" fill="#b3deff" opacity="0.92" stroke="none"/>'
                . '</svg>';
        } else {
            $svg = '<svg class="hw-currency-svg hw-currency-svg--ember" viewBox="10 4 46 54" fill="none" stroke="none" focusable="false" aria-hidden="true" style="display:block;width:100%;height:100%;stroke:none;stroke-width:0" xmlns="http://www.w3.org/2000/svg">'
                . '<defs>'
                . '<linearGradient id="er-base-' . $uid . '" x1="0.2" y1="0" x2="0.85" y2="1"><stop offset="0%" stop-color="#ffe89e"/><stop offset="32%" stop-color="#f58636"/><stop offset="72%" stop-color="#c44218"/><stop offset="100%" stop-color="#691706"/></linearGradient>'
                . '<linearGradient id="er-left-' . $uid . '" x1="0.1" y1="0" x2="0.8" y2="1"><stop offset="0%" stop-color="#fff8d6"/><stop offset="44%" stop-color="#ffba5c"/><stop offset="88%" stop-color="#db5821"/><stop offset="100%" stop-color="#9e2d0d"/></linearGradient>'
                . '<linearGradient id="er-heat-' . $uid . '" x1="0.5" y1="0" x2="0.5" y2="1"><stop offset="0%" stop-color="#fff5cc" stop-opacity="0.92"/><stop offset="55%" stop-color="#ffa947" stop-opacity="0.78"/><stop offset="100%" stop-color="#d64d1c" stop-opacity="0.9"/></linearGradient>'
                . '</defs>'
                . '<path d="M32 5 L34.8 9.2 C42.8 20.5 50.2 28.4 50.2 39 C50.2 49.4 42.2 56.6 32 56.6 C21.8 56.6 13.8 49.4 13.8 39 C13.8 30.8 17.6 24.4 22.4 18 L22.9 22.4 C23.2 24.8 25 26 26.4 25.8 C25.2 18.6 27.6 11.4 32 5 Z" fill="url(#er-base-' . $uid . ')" stroke="none"/>'
                . '<path d="M32 5 C27.6 11.4 25.2 18.6 26.4 25.8 C25 26 23.2 24.8 22.9 22.4 L22.4 18 C17.6 24.4 13.8 30.8 13.8 39 C13.8 49.4 21.8 56.6 32 56.6 L32 51.4 C24.6 50.5 19.6 44.8 20 37 C20.4 28.5 26.8 19.2 32 5 Z" fill="url(#er-left-' . $uid . ')" stroke="none"/>'
                . '<path d="M47.4 32.5 C49.2 36.8 49.4 43.2 45.8 48.8 C42.6 53.5 37.5 55.8 32 56.2 C38.5 54.4 43.4 49.5 44.8 42.8 C45.8 38.2 46.2 35.2 47.4 32.5 Z" fill="#5e1305" opacity="0.62" stroke="none"/>'
                . '<path d="M32 18.5 C37.2 25.8 42.2 32.2 42.2 40 C42.2 46.8 37.6 51.8 32 51.8 C26.4 51.8 21.8 46.8 21.8 40 C21.8 33.4 26.8 25.8 32 18.5 Z" fill="url(#er-heat-' . $uid . ')" stroke="none"/>'
                . '<polygon points="32,26 39.2,39.2 32,49.4 24.8,39.2" fill="#ffe8a6" stroke="none"/>'
                . '<polygon points="32,26 32,39.2 24.8,39.2" fill="#ffffff" stroke="none"/>'
                . '<polygon points="32,26 39.2,39.2 32,39.2" fill="#fff4cc" stroke="none"/>'
                . '<polygon points="32,39.2 32,49.4 24.8,39.2" fill="#ffdf94" stroke="none"/>'
                . '<polygon points="32,39.2 39.2,39.2 32,49.4" fill="#f59a47" stroke="none"/>'
                . '<path d="M32 26 L32 49.4 M24.8 39.2 L39.2 39.2" fill="none" stroke="#ffffff" stroke-opacity="0.58" stroke-width="0.7"/>'
                . '<polygon points="32,26 39.2,39.2 32,49.4 24.8,39.2" fill="none" stroke="#fff9e2" stroke-opacity="0.75" stroke-width="0.8" stroke-linejoin="miter"/>'
                . '<path d="M31.6 7 C28.2 12.6 26.4 18.4 27 24.2" fill="none" stroke="#fffcf0" stroke-opacity="0.78" stroke-width="1.15" stroke-linecap="round"/>'
                . '<path d="M21.8 20.5 C18.2 25.8 15.6 31.2 15.5 38.2" fill="none" stroke="#ffe5a3" stroke-opacity="0.62" stroke-width="1.05" stroke-linecap="round"/>'
                . '<path d="M47.5 9.5 L49.1 14.4 L54 16 L49.1 17.6 L47.5 22.5 L45.9 17.6 L41 16 L45.9 14.4 Z" fill="#fff3c4" stroke="none"/>'
                . '<circle cx="47.5" cy="16" r="1.4" fill="#ffffff" stroke="none"/>'
                . '<circle cx="17.2" cy="14.8" r="1.6" fill="#ffd280" opacity="0.88" stroke="none"/>'
                . '</svg>';
        }

        $cls = trim('hw-icon hw-currency-icon hw-currency-icon--' . $kind . ' hw-icon-' . $kind . ' ' . (string) $class);
        return '<span class="' . esc_attr($cls) . '" aria-hidden="true">' . $svg . '</span>';
    }
}

if (!function_exists('hw_icon')) {
    function hw_icon($name, $class = '') {
    $name = sanitize_key((string) $name);
    if (in_array($name, ['wisp', 'wisps', 'ember', 'embers'], true) && function_exists('hw_currency_icon_svg')) {
        return hw_currency_icon_svg($name, $class);
    }
    $asset_icons = hw_icon_assets();
    if (isset($asset_icons[$name])) {
        $url = hw_icon_asset_url($name);
        if ($url === '') {
            return '';
        }
        return '<span class="hw-icon hw-icon-asset hw-icon-' . esc_attr($name) . ' ' . esc_attr($class) . '" aria-hidden="true"><img src="' . esc_url($url) . '" alt="" decoding="async" /></span>';
    }

    $icons = [
        'fire' => '<path d="M12 22c-4.7 0-8-3.4-8-8.2 0-3.3 1.8-6 4.8-9.4.2 2.6 1.3 4.6 3.3 6C12.2 6.7 14.2 3.8 17.2 2c.4 5.2 3.8 7.7 3.8 12 0 4.7-3.5 8-9 8z"/><path d="M12 19c-2 0-3.5-1.4-3.5-3.4 0-1.4.8-2.8 2.4-4.5.1 1.5.8 2.6 2 3.2.2-1.9 1.2-3.4 2.7-4.5.3 2.7 1.9 4 1.9 6.1 0 1.8-1.4 3.1-5.5 3.1z"/>',
        /* Soft ascending motes — clean at 16px; distinct from solid flame. */
        'wisp' => '<circle cx="9.5" cy="16.5" r="3.2"/><circle cx="13.2" cy="11.2" r="2.15"/><circle cx="16.4" cy="6.6" r="1.45"/><path d="M8.2 14.2c1.8-2.8 4.6-5 8.4-6.6"/>',
        'star' => '<path d="M12 2.7l2.74 5.72 6.31.84-4.61 4.4 1.15 6.26L12 16.86l-5.59 3.06 1.15-6.26-4.61-4.4 6.31-.84L12 2.7z" fill="currentColor" fill-opacity="0.26"/>',
        'eye' => '<path d="M2.25 12c2.2-4.25 5.65-6.4 9.75-6.4s7.55 2.15 9.75 6.4c-2.2 4.25-5.65 6.4-9.75 6.4S4.45 16.25 2.25 12z" fill="currentColor" fill-opacity="0.10"/><circle cx="12" cy="12" r="3.2" fill="currentColor" fill-opacity="0.22"/><circle cx="12" cy="12" r="1.15" fill="currentColor" stroke="none"/>',
        'users' => '<path d="M16.5 20.5v-1.4a4.5 4.5 0 0 0-4.5-4.5H6.5A4.5 4.5 0 0 0 2 19.1v1.4"/><circle cx="9.2" cy="7.4" r="4"/><path d="M22 20.5v-1.2a4.2 4.2 0 0 0-3.2-4"/><path d="M16.4 3.7a4 4 0 0 1 0 7.4"/>',
        'heart' => '<path d="M20.8 5.2a5 5 0 0 0-7.1 0L12 6.9l-1.7-1.7a5 5 0 0 0-7.1 7.1L12 21l8.8-8.7a5 5 0 0 0 0-7.1z"/>',
        'bookmark' => '<path d="M6.5 3.75h11a1 1 0 0 1 1 1v15.5L12 16.1l-6.5 4.15V4.75a1 1 0 0 1 1-1z" fill="currentColor" fill-opacity="0.18"/>',
        'plus' => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v9M7.5 12h9"/>',
        'minus' => '<circle cx="12" cy="12" r="9"/><path d="M7.5 12h9"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m7.7 12.2 2.7 2.7 6-6"/>',
        'close' => '<circle cx="12" cy="12" r="9"/><path d="m8.5 8.5 7 7M15.5 8.5l-7 7"/>',
        'more' => '<path d="M12 5h.01M12 12h.01M12 19h.01"/>', /* iterate I: bolder vertical dots */
        'sparkles' => '<path d="M12 2.5 14.2 8l5.3 2-5.3 2L12 17.5 9.8 12l-5.3-2 5.3-2z"/><path d="M4.5 14.5 5.6 17l2.4.9-2.4.9-1.1 2.7-1.1-2.7-2.4-.9 2.4-.9z"/><path d="M19 3.5l.8 2.1 2.2.8-2.2.8L19 9.5l-.8-2.3-2.2-.8 2.2-.8z"/>',
        'book' => '<path d="M3 5.6C3 4.72 3.72 4 4.6 4h5.1c1.27 0 2.3 1.03 2.3 2.3v13.2c-.6-.56-1.4-.9-2.3-.9H4.6A1.6 1.6 0 0 1 3 17V5.6z"/><path d="M21 5.6c0-.88-.72-1.6-1.6-1.6h-5.1C13.03 4 12 5.03 12 6.3v13.2c.6-.56 1.4-.9 2.3-.9h5.1A1.6 1.6 0 0 0 21 17V5.6z" fill="currentColor" fill-opacity="0.18"/><path d="M15.6 4v5.8l1.45-1.05L18.5 9.8V4" fill="currentColor" fill-opacity="0.30"/>',
        'quill' => '<path d="M15.5 3.5c-4.8 1.1-8 4.5-8 9.2v4.1h4.2c4.7 0 8-3.2 8.8-9.8-1.4 1.4-3.2 2.2-5.2 2.4 1.4-1.8 1.7-3.6.2-5.9z"/><path d="M8 16c2.5-3.5 5-5.8 9-7"/><path d="M6 20h8"/>',
        'feather' => '<path d="M20 3.5C13 4.8 7.5 9.5 5.5 18.8"/><path d="M20 3.5c-.5 7-4.5 11.2-10.7 11.8"/><path d="M8 13.5h6M6.5 16.2h5"/><path d="M5 21l4-7"/>',
        'sword' => '<path d="M14 6.5 19.5 1.5l3 3L17 10"/><path d="m3 21 9.5-9.5"/><path d="m9.5 9.5 5 5"/><path d="M7.2 14.8 4.5 12l2-2 2.8 2.8"/><path d="m12 17 2 2-2 2-2-2"/>',
        'key' => '<circle cx="8" cy="15" r="3.8"/><path d="M11 12 21 2"/><path d="m17 6 2 2"/><path d="m14.8 8.2 2 2"/><path d="M6.5 15h.01"/>',
        'sign-in' => '<path d="M14 4h5v16h-5"/><path d="M3 12h12"/><path d="m11 8 4 4-4 4"/>',
        'sign-out' => '<path d="M10 4H5v16h5"/><path d="M9 12h12"/><path d="m17 8 4 4-4 4"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/>',
        'shield' => '<path d="M12 2.8 20 6v5.5c0 5-3.4 8.3-8 9.7-4.6-1.4-8-4.7-8-9.7V6z"/><path d="m8.5 12 2.3 2.3 5-5"/>',
        /* Follow = bookmark (never heart / Like). */
        'follow' => '<path d="M6.5 3.75h11a1 1 0 0 1 1 1v15.5L12 16.1l-6.5 4.15V4.75a1 1 0 0 1 1-1z" fill="currentColor" fill-opacity="0.18"/>',
        'follow-add' => '<path d="M6.2 3.5h11.6v17L12 16.7l-5.8 3.8z"/><path d="M12 7.5v5M9.5 10h5"/>',
        'checklist' => '<rect x="4" y="4" width="16" height="17" rx="2"/><path d="M9 3h6v3H9z"/><path d="m7.2 10.2 1.4 1.4 2.7-3"/><path d="m7.2 15.2 1.4 1.4 2.7-3"/><path d="M14 10h3M14 15h3"/>',
        'money-bag' => '<path d="M9 4h6l-2 3h-2z"/><path d="M7 9c-2 2-3 4.5-3 7 0 4 3.3 6 8 6s8-2 8-6c0-2.5-1-5-3-7z"/><path d="M9 9h6"/><path d="M12 12v6M9.8 14c0-1.2 1-2 2.2-2s2.2.8 2.2 2c0 2-4.4 1.2-4.4 3 0 1.2 1 2 2.2 2s2.2-.8 2.2-2"/>',
        'lock' => '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><path d="M12 15v3"/><circle cx="12" cy="14.5" r=".8"/>',
        'gear' => '<circle cx="12" cy="12" r="3.6"/><path d="M12 2.8v3M12 18.2v3M4.1 7.4l2.6 1.5M17.3 15.1l2.6 1.5M4.1 16.6l2.6-1.5M17.3 8.9l2.6-1.5"/><path d="M8.5 3.8 7.3 6.4l-2.8.4-.4 2.8-2.4 1.6 1.7 2.4-.7 2.8 2.8 1.1 1.1 2.8 2.8-.7 2.4 1.7 2.4-1.7 2.8.7 1.1-2.8 2.8-1.1-.7-2.8 1.7-2.4-2.4-1.6-.4-2.8-2.8-.4-1.2-2.6-2.7.9z"/>',
        'chat' => '<path d="M4 15.5a6 6 0 0 1 6-6h4a6 6 0 0 1 0 12H9l-5 2.5z"/><path d="M8 15h.01M12 15h.01M16 15h.01"/>',
        'document' => '<path d="M7 3h11v18H7a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3z"/><path d="M7 7h7M7 11h8M7 15h6"/><path d="M18 6h2v16H9"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 5 5"/>',
        'filter' => '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
        'sort' => '<path d="M8 4v16M5 7l3-3 3 3"/><path d="M16 20V4M13 17l3 3 3-3"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'add-to-list' => '<path d="M5 6h11M5 12h8M5 18h8"/><circle cx="18" cy="17" r="3.5"/><path d="M18 15v4M16 17h4"/>',
        'list' => '<path d="M7 6h12M7 12h12M7 18h12"/><path d="M4 6h.01M4 12h.01M4 18h.01"/>',
        'campfire' => '<path d="M12 16c-2.7 0-4.5-1.8-4.5-4.5 0-2 1.1-3.8 3.2-6 .2 1.6.9 2.8 2.2 3.6.2-2.4 1.6-4.2 3.6-5.6.3 3 2 5 2 8 0 2.7-2.1 4.5-6.5 4.5z"/><path d="M4 20l16-5M20 20 4 15"/><path d="M6 22h12"/>',
        'trophy' => '<path d="M8 4h8v5a4 4 0 0 1-8 0z"/><path d="M8 6H5a3 3 0 0 0 3 5"/><path d="M16 6h3a3 3 0 0 1-3 5"/><path d="M12 13v5M9 21h6M8 18h8"/><path d="m12 6 .8 1.7 1.8.2-1.3 1.2.3 1.8-1.6-.9-1.6.9.3-1.8-1.3-1.2 1.8-.2z"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'gift' => '<rect x="4" y="8" width="16" height="13" rx="1.5"/><path d="M12 8v13M4 12h16"/><path d="M12 8c-3.5 0-5-1-5-2.5S9.5 3 12 8z"/><path d="M12 8c3.5 0 5-1 5-2.5S14.5 3 12 8z"/>',
        'target' => '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="2"/><path d="M15.5 8.5 21 3M18 3h3v3"/>',
        'megaphone' => '<path d="M4 14h3l10 4V6L7 10H4z"/><path d="M7 14l2 6h3l-2-6"/><path d="M19 9l2-2M20 12h3M19 15l2 2"/>',
        'chart' => '<path d="M4 19V5M4 19h16"/><path d="m7 15 4-4 3 3 5-7"/>',
        'pie-chart' => '<path d="M12 3v9h9A9 9 0 1 1 12 3z"/><path d="M14 3.3A9 9 0 0 1 20.7 10H14z"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6l4 2"/>',
        'calendar' => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01M16 18h.01"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 5v5h5"/><path d="M12 7v5l3 2"/>',
        'leaderboard' => '<path d="M4 13h5v8H4zM10 8h5v13h-5zM16 11h5v10h-5z"/><path d="M12.5 5V3M7 10v-1M18.5 8V6"/>',
        'thumbs-up' => '<path d="M7 10v11H3V10z"/><path d="M7 10l5-7 1.2 1.1c.8.8.9 2 .4 3L12.2 10H19a2 2 0 0 1 2 2.3l-1 5.8A3 3 0 0 1 17.1 21H7"/>',
        'thumbs-down' => '<path d="M7 14V3H3v11z"/><path d="M7 14l5 7 1.2-1.1c.8-.8.9-2 .4-3L12.2 14H19a2 2 0 0 0 2-2.3l-1-5.8A3 3 0 0 0 17.1 3H7"/>',
        'arrow-up' => '<circle cx="12" cy="12" r="9"/><path d="M12 17V7M8 11l4-4 4 4"/>',
        'arrow-down' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v10M8 13l4 4 4-4"/>',
        /* Compact chevrons — votes, back/send chrome (no circle) */
        'chevron-up' => '<path d="m6 14 6-6 6 6"/>',
        'chevron-down' => '<path d="m6 10 6 6 6-6"/>',
        'chevron-left' => '<path d="m14 6-6 6 6 6"/>',
        'chevron-right' => '<path d="m10 6 6 6-6 6"/>',
        'arrow-left' => '<path d="M19 12H5"/><path d="m11 6-6 6 6 6"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
        'reply' => '<path d="M9 17H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v3"/><path d="m15 15 4 4-4 4"/><path d="M19 19H11"/>',
        'share' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.8 10.8 15.2 6.2M8.8 13.2l6.4 4.6"/>',
        'flag' => '<path d="M6 21V4"/><path d="M6 4c4-2 7 2 12 0v10c-5 2-8-2-12 0"/>',
        'warning' => '<path d="M12 3 22 20H2z"/><path d="M12 9v5M12 17h.01"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 10v6M12 7h.01"/>',
        'question' => '<circle cx="12" cy="12" r="9"/><path d="M9.7 9a2.6 2.6 0 1 1 4.1 2.1c-1 .7-1.8 1.3-1.8 2.9"/><path d="M12 17h.01"/>',
        'lightbulb' => '<path d="M9 18h6"/><path d="M10 22h4"/><path d="M8 14a6 6 0 1 1 8 0c-.8.7-1 1.6-1 2H9c0-.4-.2-1.3-1-2z"/><path d="M12 2V1M4.9 4.9 4.2 4.2M19.1 4.9l.7-.7"/>',
        'highlight' => '<path d="M12 3l2 5 5 2-5 2-2 5-2-5-5-2 5-2z"/><path d="M19 15l1 2.5 2.5 1-2.5 1-1 2.5-1-2.5-2.5-1 2.5-1z"/>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 18v3h16v-3"/>',
        'upload' => '<path d="M12 21V9M7 14l5-5 5 5"/><path d="M4 6V3h16v3"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 7 9-7"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7 0l2-2a5 5 0 0 0-7-7l-1.2 1.2"/><path d="M14 11a5 5 0 0 0-7 0l-2 2a5 5 0 0 0 7 7l1.2-1.2"/>',
        'send' => '<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/>',
        'tag' => '<path d="M20 13 13 20 3 10V3h7z"/><circle cx="7.5" cy="7.5" r="1"/>',
        'pin' => '<path d="M12 21s7-5.4 7-12a7 7 0 0 0-14 0c0 6.6 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon' => '<path d="M21 13.5A8.5 8.5 0 1 1 10.5 3 7 7 0 0 0 21 13.5z"/><path d="M16 4l.6 1.4L18 6l-1.4.6L16 8l-.6-1.4L14 6l1.4-.6z"/>',
        'moow' => '<path d="M19 15.5A7 7 0 1 1 10.5 7 5.8 5.8 0 0 0 19 15.5z"/><path d="M18 4l.6 1.4L20 6l-1.4.6L18 8l-.6-1.4L16 6l1.4-.6z"/>',
        'hide' => '<path d="M3 3l18 18"/><path d="M10.6 10.6A3 3 0 0 0 13.4 13.4"/><path d="M9.9 4.4A9.7 9.7 0 0 1 12 4c5.7 0 9.5 8 9.5 8a16.8 16.8 0 0 1-3.1 4.2"/><path d="M6.1 6.7C3.7 8.4 2.5 12 2.5 12s3.8 8 9.5 8c1.3 0 2.5-.4 3.6-1"/>',
        'show' => '<path d="M2.5 12s3.8-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.8 6.5-9.5 6.5S2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3.1"/>',
        'home' => '<path d="M3 11.5 12 3l9 8.5"/><path d="M5 10v11h14V10"/><path d="M9 21v-6h6v6"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'layers' => '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 12 9 5 9-5"/><path d="m3 16 9 5 9-5"/>',
        'image' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8" cy="10" r="1.5"/><path d="m21 16-5-5-6 6-3-3-4 4"/>',
        'camera' => '<path d="M4 7h4l2-3h4l2 3h4v13H4z"/><circle cx="12" cy="13" r="4"/>',
        'video' => '<rect x="3" y="7" width="13" height="10" rx="2"/><path d="m16 10 5-3v10l-5-3z"/>',
        'music' => '<path d="M9 18V5l10-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="16" cy="16" r="3"/>',
        'gamepad' => '<path d="M7 9h10a5 5 0 0 1 4.5 7l-.7 2a2.2 2.2 0 0 1-3.7.7L15 16H9l-2.1 2.7a2.2 2.2 0 0 1-3.7-.7l-.7-2A5 5 0 0 1 7 9z"/><path d="M8 12v4M6 14h4M16 13h.01M19 15h.01"/>',
        'crown' => '<path d="m3 8 5 4 4-7 4 7 5-4-2 12H5z"/><path d="M5 20h14"/>',
        'diamond' => '<path d="M6 3h12l4 6-10 12L2 9z"/><path d="M2 9h20"/><path d="M6 3l6 18 6-18"/>',
        'add-user' => '<circle cx="10" cy="8" r="3.5"/><path d="M3.5 21a6.5 6.5 0 0 1 13 0"/><circle cx="18" cy="11" r="3"/><path d="M18 9v4M16 11h4"/>',
        'top-fans' => '<circle cx="8.5" cy="8" r="3.2"/><path d="M2 20a6.5 6.5 0 0 1 13 0"/><circle cx="16.5" cy="8.5" r="2.8"/><path d="M15 20a5.5 5.5 0 0 1 6.5-4.7"/><path d="M18 14l.8 1.7 1.9.3-1.4 1.3.3 1.9-1.6-.9-1.6.9.3-1.9-1.4-1.3 1.9-.3z"/>',
        'fan-strength' => '<path d="M4 18a8 8 0 0 1 16 0"/><path d="M12 18l4-7"/><path d="M6.5 16 5 15M8.5 11 7.5 9.5M12 10V7M15.5 11l1-1.5M17.5 16l1.5-1"/><path d="M9 21h6"/>',
        'library' => '<path d="M4 5.5c0-1.1.9-2 2-2h5v16H6c-1.1 0-2 .9-2 2z"/><path d="M20 5.5c0-1.1-.9-2-2-2h-5v16h5c1.1 0 2 .9 2 2z"/><path d="M12 3.5v16"/>',
        'compass' => '<circle cx="12" cy="12" r="9"/><path d="m16 8-2.2 5.8L8 16l2.2-5.8z"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2"/>',
        'map' => '<path d="M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3z"/><path d="M9 3v15M15 6v15"/>',
        'comment' => '<path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/><path d="M8 10h8M8 14h5"/>',
        'edit' => '<path d="M4 20h4l11-11-4-4L4 16z"/><path d="m14 6 4 4"/><path d="M13 20h7"/>',
        'delete' => '<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 14h10l1-14"/><path d="M10 11v6M14 11v6"/>',
        'save' => '<path d="M5 3h12l2 2v16H5z"/><path d="M8 3v6h8V3"/><path d="M8 21v-7h8v7"/>',
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="1"/><path d="M4 16V4h12"/>',
        'paste' => '<path d="M9 4h6v3H9z"/><path d="M7 6H5v15h14V6h-2"/><path d="M9 12h6M9 16h6"/>',
        'cut' => '<circle cx="6" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M8.5 8.5 20 20M8.5 15.5 20 4"/>',
        'unlink' => '<path d="M10 13a5 5 0 0 0 7 0l2-2a5 5 0 0 0-1-7"/><path d="M14 11a5 5 0 0 0-7 0l-2 2a5 5 0 0 0 1 7"/><path d="M3 3l18 18"/>',
        'refresh' => '<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 5v6h-6"/>',
        'cart' => '<path d="M3 4h2l2 12h10l3-8H7"/><circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/>',
        'wallet' => '<path d="M4 7h16v12H4z"/><path d="M4 7c0-2 1.5-3 3-3h11v3"/><path d="M16 13h5v4h-5a2 2 0 0 1 0-4z"/>',
        /* Genre icons — Unified Editorial Nib & Wash (Option A, crescent moon Horror) */
        'genre-fantasy' => '<path d="M12 2.5l2.15 3v9.2h-4.3V5.5L12 2.5z" fill="currentColor" fill-opacity="0.22"/><path d="M7 14.7c3 .5 7 .5 10 0M12 14.7v4.6M10.4 20.4L12 19l1.6 1.4L12 21.8l-1.6-1.4z"/>',
        'genre-sci-fi' => '<circle cx="12" cy="12" r="5.3" fill="currentColor" fill-opacity="0.20"/><path d="M3.1 14.9c1.9 1.6 6.4 1.1 11.3-.9 4.9-2 8-4.8 6.5-6.4-.9-.9-3.4-.8-6.5.2"/><circle cx="18.6" cy="5.2" r="1.1" fill="currentColor" stroke="none"/>',
        'genre-romance' => '<path d="M12 13.7c-3.1 0-5.3-2.25-5.3-5.25 0-2.1 1.15-3.85 2.75-4.55.85 1.25 1.75 1.95 2.55 1.95s1.7-.7 2.55-1.95c1.6.7 2.75 2.45 2.75 4.55 0 3-2.2 5.25-5.3 5.25z" fill="currentColor" fill-opacity="0.22"/><path d="M9.1 7.4c1.5 1.55 4.3 1.55 5.8 0M12 13.7v7.3M12 17.8c2-.2 3.5-1.25 4.2-2.8"/>',
        'genre-mystery' => '<path d="M6.5 4.25h11a1.75 1.75 0 0 1 1.75 1.75v8.1c0 3.45-3.2 5.8-7.25 7.15-4.05-1.35-7.25-3.7-7.25-7.15V6A1.75 1.75 0 0 1 6.5 4.25z" fill="currentColor" fill-opacity="0.15"/><path d="M13.9 10.1a1.9 1.9 0 1 0-2.85 1.64L10 16h4l-1.05-4.26c.58-.33.95-.94.95-1.64z" fill="currentColor" fill-opacity="0.26"/>',
        'genre-thriller' => '<path d="M6.75 3.75h10.5M6.75 20.25h10.5"/><path d="M8.1 3.75c0 3.7 1.85 6.2 3.9 8.25-2.05 2.05-3.9 4.55-3.9 8.25h7.8c0-3.7-1.85-6.2-3.9-8.25 2.05-2.05 3.9-4.55 3.9-8.25H8.1z" fill="currentColor" fill-opacity="0.14"/><path d="M9 19.2c.8-1.9 1.9-3 3-3s2.2 1.1 3 3H9z" fill="currentColor" fill-opacity="0.28" stroke="none"/>',
        'genre-horror' => '<path d="M16.3 4a8.4 8.4 0 1 0 3.33 12.42A7.2 7.2 0 0 1 16.3 4z" fill="currentColor" fill-opacity="0.22"/>',
        'genre-adventure' => '<circle cx="12" cy="12" r="8.5" fill="currentColor" fill-opacity="0.10"/><path d="M16.2 7.8l-2.3 6.1-6.1 2.3 2.3-6.1 6.1-2.3z" fill="currentColor" fill-opacity="0.24"/><circle cx="12" cy="12" r="1.1" fill="currentColor" stroke="none"/>',
        'genre-action' => '<path d="M4.5 19.5L18.8 5.2M5.2 15l3.8 3.8M19.5 19.5L5.2 5.2M18.8 15L15 18.8"/><path d="M12 8.2l1.2 2.6 2.6 1.2-2.6 1.2-1.2 2.6-1.2-2.6-2.6-1.2 2.6-1.2L12 8.2z" fill="currentColor" fill-opacity="0.28"/>',
        'genre-drama' => '<path d="M12 2.75L6.6 12.1l2.25 5.4h6.3l2.25-5.4L12 2.75z" fill="currentColor" fill-opacity="0.18"/><path d="M8.2 17.5h7.6v2.8H8.2zM12 2.75v7.6"/><circle cx="12" cy="11.8" r="1.45" fill="currentColor" fill-opacity="0.25"/>',
        'genre-comedy' => '<path d="M6.2 5.2c3.8-.95 7.8-.95 11.6 0v6.6c0 4.35-2.6 7.65-5.8 8.7-3.2-1.05-5.8-4.35-5.8-8.7V5.2z" fill="currentColor" fill-opacity="0.16"/><path d="M8.6 9.6c.65-.85 1.65-.85 2.3 0M13.1 9.6c.65-.85 1.65-.85 2.3 0M9.1 13.5c1.55 1.85 4.25 1.85 5.8 0"/>',
        /* Genre spotlight — inline stroke paths (see genre-* keys above) */
        /* Collections Tier 2 discover cards */
        'collection-popular' => '<path d="m3 8 5 4 4-7 4 7 5-4-2 12H5z"/><path d="M12 5.5l.6 1.4 1.5.2-1.1 1 .2 1.5-1.2-.7-1.2.7.2-1.5-1.1-1 1.5-.2z"/><path d="M5 20h14"/>',
        'collection-binge' => '<path d="M5 6.5c0-1 .8-1.8 1.8-1.8h4.4v14H6.8c-1 0-1.8.8-1.8 1.8z"/><path d="M19 8.5c0-1-.8-1.8-1.8-1.8h-4.4v14h4.4c1 0 1.8.8 1.8 1.8z"/><path d="M7.5 9h2M7.5 12h2.5M14.5 10H17M14.5 13H17"/>',
        'collection-fandom' => '<path d="M16.5 20.5v-1.4a4.5 4.5 0 0 0-4.5-4.5H6.5A4.5 4.5 0 0 0 2 19.1v1.4"/><circle cx="9.2" cy="7.4" r="4"/><path d="M22 20.5v-1.2a4.2 4.2 0 0 0-3.2-4"/><path d="M16.4 3.7a4 4 0 0 1 0 7.4"/><path d="M12 17.5l1.2-2.2c.8-1.4 2.6-1.4 3.4 0L18 17.5"/>',
        'collection-updated' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3.5 2"/><path d="M18.5 7.5a8.5 8.5 0 0 1 1 4"/><path d="M20 6l-1.5 2.5L21 10"/>',
        'collection-new' => '<path d="M12 2.5 14.2 8l5.3 2-5.3 2L12 17.5 9.8 12l-5.3-2 5.3-2z"/><path d="M18 3.5l1 2 2.3.4-1.7 1.5.4 2.3-2-1.1-2 1.1.4-2.3-1.7-1.5 2.3-.4z"/>',
        'collection-trending' => '<path d="M4 19V5M4 19h16"/><path d="m7 16 3-4 3 2 5-8"/><path d="M17 6l2 2-2 2"/><path d="M15 4h4v4"/>',
        'collection-gems' => '<path d="M6 3h12l4 6-10 12L2 9z"/><path d="M2 9h20"/><path d="M12 21V9"/><path d="M9.5 12.5l2.5 6 2.5-6"/>',
    ];

    $aliases = [
        'add-list' => 'add-to-list',
        'favorite' => 'heart',
        'views' => 'eye',
        'community' => 'users',
        'engagement' => 'fire',
        'wisps' => 'wisp',
        'reception' => 'star',
        'hidden-gem' => 'diamond',
        'fan-counter' => 'top-fans',
        'comments' => 'comment',
        'stats' => 'chart',
        'analytics' => 'pie-chart',
        'trash' => 'delete',
        'chevron' => 'chevron-right',
        'people' => 'users',
        'envelope' => 'mail',
        'upvote' => 'chevron-up',
        'downvote' => 'chevron-down',
        'back' => 'arrow-left',
        'genre-scifi' => 'genre-sci-fi',
    ];

    if (!isset($icons[$name]) && isset($aliases[$name])) {
        $name = $aliases[$name];
    }

    if (!isset($icons[$name])) {
        return '';
    }

    return '<span class="hw-icon hw-icon-' . esc_attr($name) . ' ' . esc_attr($class) . '" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false" role="img">' . $icons[$name] . '</svg></span>';
}
}

/**
 * Optional CSS. Move this to your CSS file later.
 * Guarded so the same file body is not fatal if WPCode also pasted this helper.
 */
if (!function_exists('hw_icon_pack_inline_css')) {
    function hw_icon_pack_inline_css() {
        if (is_admin()) {
            return;
        }
        echo <<<'HW_ICON_PACK_CSS'
<style id="hw-icon-pack-v1-css">
    .hw-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.15em;
        height: 1.15em;
        color: currentColor;
        line-height: 1;
        vertical-align: -0.15em;
    }

    .hw-icon svg:not(.hw-currency-svg) {
        display: block;
        width: 100%;
        height: 100%;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.65;
        stroke-linecap: round;
        stroke-linejoin: round;
        overflow: visible;
    }

    .hw-currency-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.3em;
        height: 1.3em;
        line-height: 1;
        vertical-align: -0.22em;
        flex: none;
    }

    .hw-currency-icon .hw-currency-svg {
        display: block;
        width: 100%;
        height: 100%;
        stroke: none !important;
        stroke-width: 0 !important;
        overflow: visible;
    }

    .hw-wallet .jc-si .hw-currency-icon {
        width: 36px !important;
        height: 36px !important;
    }

    .hw-wallet .jt-med .hw-currency-icon {
        width: 24px !important;
        height: 24px !important;
    }

    .hw-qb .jc-si .hw-currency-icon {
        width: 30px !important;
        height: 30px !important;
    }

    .hw-stat-icon .hw-icon,
    .hw-action-icon .hw-icon {
        width: 1.25em;
        height: 1.25em;
    }

    .hw-icon-asset img {
        display: block;
        width: 100%;
        height: 100%;
        object-fit: contain;
    }

    .hw-icon[class*="hw-icon-genre-"] {
        width: 1.55em;
        height: 1.55em;
    }

    .hw-icon[class*="hw-icon-genre-"] svg {
        stroke-width: 1.65;
    }

    /* Iterate I: vertical more-dots need heavier stroke to match outline icons */
    .hw-icon-more svg {
        stroke-width: 2.65;
    }
</style>
HW_ICON_PACK_CSS;
    }
    add_action('wp_head', 'hw_icon_pack_inline_css', 20);
}