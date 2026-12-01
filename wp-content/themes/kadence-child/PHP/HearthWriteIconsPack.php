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

if (!function_exists('hw_icon')) {
    function hw_icon($name, $class = '') {
    $name = sanitize_key((string) $name);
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
        'star' => '<path d="m12 2.8 2.8 5.7 6.3.9-4.6 4.5 1.1 6.3-5.6-3-5.6 3 1.1-6.3-4.6-4.5 6.3-.9z"/>',
        'eye' => '<path d="M2.5 12s3.8-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.8 6.5-9.5 6.5S2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3.1"/>',
        'users' => '<path d="M16.5 20.5v-1.4a4.5 4.5 0 0 0-4.5-4.5H6.5A4.5 4.5 0 0 0 2 19.1v1.4"/><circle cx="9.2" cy="7.4" r="4"/><path d="M22 20.5v-1.2a4.2 4.2 0 0 0-3.2-4"/><path d="M16.4 3.7a4 4 0 0 1 0 7.4"/>',
        'heart' => '<path d="M20.8 5.2a5 5 0 0 0-7.1 0L12 6.9l-1.7-1.7a5 5 0 0 0-7.1 7.1L12 21l8.8-8.7a5 5 0 0 0 0-7.1z"/>',
        'bookmark' => '<path d="M6.2 3.5h11.6v17L12 16.7l-5.8 3.8z"/>',
        'plus' => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v9M7.5 12h9"/>',
        'minus' => '<circle cx="12" cy="12" r="9"/><path d="M7.5 12h9"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m7.7 12.2 2.7 2.7 6-6"/>',
        'close' => '<circle cx="12" cy="12" r="9"/><path d="m8.5 8.5 7 7M15.5 8.5l-7 7"/>',
        'more' => '<path d="M12 5h.01M12 12h.01M12 19h.01"/>', /* iterate I: bolder vertical dots */
        'sparkles' => '<path d="M12 2.5 14.2 8l5.3 2-5.3 2L12 17.5 9.8 12l-5.3-2 5.3-2z"/><path d="M4.5 14.5 5.6 17l2.4.9-2.4.9-1.1 2.7-1.1-2.7-2.4-.9 2.4-.9z"/><path d="M19 3.5l.8 2.1 2.2.8-2.2.8L19 9.5l-.8-2.3-2.2-.8 2.2-.8z"/>',
        'book' => '<path d="M4 5.5c0-1.1.9-2 2-2h6v16H6c-1.1 0-2 .9-2 2z"/><path d="M20 5.5c0-1.1-.9-2-2-2h-6v16h6c1.1 0 2 .9 2 2z"/><path d="M7 7h3M7 10h3M14 7h3M14 10h3"/>',
        'quill' => '<path d="M15.5 3.5c-4.8 1.1-8 4.5-8 9.2v4.1h4.2c4.7 0 8-3.2 8.8-9.8-1.4 1.4-3.2 2.2-5.2 2.4 1.4-1.8 1.7-3.6.2-5.9z"/><path d="M8 16c2.5-3.5 5-5.8 9-7"/><path d="M6 20h8"/>',
        'feather' => '<path d="M20 3.5C13 4.8 7.5 9.5 5.5 18.8"/><path d="M20 3.5c-.5 7-4.5 11.2-10.7 11.8"/><path d="M8 13.5h6M6.5 16.2h5"/><path d="M5 21l4-7"/>',
        'sword' => '<path d="M14 6.5 19.5 1.5l3 3L17 10"/><path d="m3 21 9.5-9.5"/><path d="m9.5 9.5 5 5"/><path d="M7.2 14.8 4.5 12l2-2 2.8 2.8"/><path d="m12 17 2 2-2 2-2-2"/>',
        'key' => '<circle cx="8" cy="15" r="3.8"/><path d="M11 12 21 2"/><path d="m17 6 2 2"/><path d="m14.8 8.2 2 2"/><path d="M6.5 15h.01"/>',
        'sign-in' => '<path d="M14 4h5v16h-5"/><path d="M3 12h12"/><path d="m11 8 4 4-4 4"/>',
        'sign-out' => '<path d="M10 4H5v16h5"/><path d="M9 12h12"/><path d="m17 8 4 4-4 4"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/>',
        'shield' => '<path d="M12 2.8 20 6v5.5c0 5-3.4 8.3-8 9.7-4.6-1.4-8-4.7-8-9.7V6z"/><path d="m8.5 12 2.3 2.3 5-5"/>',
        'follow' => '<circle cx="12" cy="12" r="8.5"/><path d="M8.2 12.3 11 15l5-6"/><path d="M12 3.5c5.2 0 8.5 3.6 8.5 8.5 0 5.8-5.3 8.7-8.5 8.7S3.5 17.8 3.5 12C3.5 7.1 6.8 3.5 12 3.5z"/>',
        'follow-add' => '<circle cx="10" cy="8" r="3.5"/><path d="M3.5 21a6.5 6.5 0 0 1 13 0"/><circle cx="18" cy="10" r="3.5"/><path d="M18 8v4M16 10h4"/>',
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
        /* Genre icons v2 — bold stroke paths (mirrors frontend GenreIcon.tsx) */
        'genre-fantasy' => '<path d="M5.5 18.5 17.5 6.5"/><circle cx="5.5" cy="18.5" r="1.75"/><path d="M17.5 6.5 19.5 3.5 21 6.5 18.5 7.5 17.5 10 16.5 7.5z"/><path d="M14.5 4.5v2M13.5 5.5h2"/><path d="M20 9.5v1.8M19.1 10.4h1.8"/>',
        'genre-scifi' => '<path d="M12 3.5 14.8 11.5h-5.6L12 3.5z"/><path d="M9.2 11.5h5.6v4.8c0 1.2-1.8 2.8-2.8 2.8s-2.8-1.6-2.8-2.8v-4.8z"/><circle cx="12" cy="13.8" r="1.35"/><path d="M9.2 15.2 7 18M14.8 15.2 17 18"/><path d="M10.5 19.5h3M11.2 21h1.6"/>',
        'genre-romance' => '<path d="M12 20.5s-7-4.2-7-9.3C5 6.8 7.2 5 9.8 5c1.6 0 2.2.9 2.2 2.1 0 0 .6-2.1 2.2-2.1 2.6 0 4.8 1.8 4.8 6.2 0 5.1-7 9.3-7 9.3z"/>',
        'genre-mystery' => '<circle cx="10" cy="10" r="6.75"/><path d="M15 15 20 20"/><path d="M10 7.2a2 2 0 0 1 0 3.8"/><path d="M10 13.5v1.6"/><circle cx="10" cy="16" r="0.75"/>',
        'genre-thriller' => '<circle cx="12" cy="12" r="8"/><path d="M12 4.5v2"/><path d="M12 12V7.5"/><path d="M12 12h4.8"/><circle cx="12" cy="12" r="1"/>',
        'genre-horror' => '<path d="M12 5.5c-3.8 0-6.5 2.8-6.5 6.3 0 3.8 2.8 6.7 6.5 10.2 3.7-3.5 6.5-6.4 6.5-10.2 0-3.5-2.7-6.3-6.5-6.3z"/><path d="M8.5 9.5 6 7M15.5 9.5 18 7"/><path d="M9.5 12.5h5"/><path d="M9.5 15v2M11.5 15v2M13.5 15v2"/>',
        'genre-adventure' => '<circle cx="12" cy="12" r="8"/><path d="M12 4.5v2.2M12 17.3v2.2M4.5 12h2.2M17.3 12h2.2"/><path d="M12 7 14.8 16.5 12 13.5 9.2 16.5z"/>',
        'genre-action' => '<path d="M14.5 2.5 5.5 14h6.2l-1.2 7.5 9.5-12.2H13.8z"/>',
        'genre-drama' => '<path d="M6.5 8.5c0 3.8 1.4 7.2 3.8 9.2 1.2-2.2 1.8-4.6 1.8-7.2 0-2.6-1.1-4.2-2.7-4.2S6.5 6 6.5 8.5z"/><path d="M17.5 8.5c0 3.8-1.4 7.2-3.8 9.2-1.2-2.2-1.8-4.6-1.8-7.2 0-2.6 1.1-4.2 2.7-4.2s2.7 1.6 2.7 4.2z"/><path d="M8.2 10.2h2M7.8 12.8h2.8"/><path d="M14.5 10.5c.8.6 1.2 1.4 1.2 2.2"/><path d="M13.8 12.8c.6.8 1.4 1.2 2.4 1.2"/>',
        'genre-comedy' => '<circle cx="12" cy="12" r="8"/><circle cx="9" cy="10.2" r="1"/><circle cx="15" cy="10.2" r="1"/><path d="M8 14.5c1.6 2.2 3.4 3.2 4 3.2s2.4-1 4-3.2"/>',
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

    .hw-icon svg {
        display: block;
        width: 100%;
        height: 100%;
        fill: none !important;
        stroke: currentColor !important;
        stroke-width: 1.9;
        stroke-linecap: round;
        stroke-linejoin: round;
        overflow: visible;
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
        stroke-width: 2.1;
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