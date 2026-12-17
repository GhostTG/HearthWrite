<?php
/**
 * Design token enqueue + reader palette boot (H3 uniformity P0).
 *
 * Clay Batch 1: ReaderPalettes also pulls CSS/tokens/hw-clay.css (+ components,
 * Studio shell). Sitewide chrome is dark|light via data-theme / data-hw-palette /
 * data-hw-scheme — same selection path a future true-dark set would use.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_enqueue_design_tokens')) {
    /**
     * Enqueue reader palette + button + scale tokens before page CSS.
     */
    function hw_enqueue_design_tokens(): void {
        $rel = 'CSS/HearthWriteReaderPalettes.css';
        $path = trailingslashit(get_stylesheet_directory()) . $rel;
        if (!is_readable($path)) {
            return;
        }
        wp_enqueue_style(
            'hw-reader-palettes',
            trailingslashit(get_stylesheet_directory_uri()) . $rel,
            [],
            (string) filemtime($path)
        );
    }
}

if (!function_exists('hw_reader_palette_boot')) {
    /**
     * Inline script: set data-hw-palette before first paint.
     * The canvas follows color-scheme, then background-color: var(--room)
     * from the clay token. No second hex.
     *
     * A saved hw:sitePalette of light|dark is applied and not written again.
     * localStorage is written only when migrating hw:readerTheme or when no
     * saved palette exists. Chapter reader theme (hw:readerTheme) is never cleared.
     *
     * @param string $html_class Space-separated classes on documentElement (hw-h3-home, hw-e7-explore).
     * @param string $script_id  Unique script element id.
     * @param bool   $allow_query_theme Explore-only ?theme= override. Does not persist.
     */
    function hw_reader_palette_boot(string $html_class, string $script_id, bool $allow_query_theme = false): void {
        $logged_in = is_user_logged_in() ? 'true' : 'false';
        $class_js = '';
        $names = preg_split('/\s+/', trim($html_class)) ?: [];
        $safe = [];
        foreach ($names as $name) {
            if ($name !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $name)) {
                $safe[] = '"' . esc_js($name) . '"';
            }
        }
        if ($safe) {
            $class_js = 'h.classList.add(' . implode(',', $safe) . ');';
        }
        $query_js = '';
        if ($allow_query_theme) {
            /* Explore query override: dark|light only. Legacy ember/sepia map to light. */
            $query_js = 'var q="";try{q=new URLSearchParams(location.search).get("theme")||"";}catch(e){}'
                . 'if(q==="dark"){t="dark";}else if(q==="light"||q==="ember"||q==="sepia"){t="light";}else{';
        }
        /*
         * Sitewide chrome is dark|light only. Prefer ?theme= (Explore), then
         * hw:sitePalette. One-time migrate legacy hw:readerTheme sitewide use
         * → light (ember/sepia/light) or dark; never clear hw:readerTheme.
         * The saved-palette branch does not call setItem.
         */
        $js = '(function(){var h=document.documentElement,t="dark",site=null,k=null,s="";'
            . $query_js
            . 'try{site=localStorage.getItem("hw:sitePalette");k=localStorage.getItem("hw:readerTheme");}catch(e){}'
            . 'if(site==="light"||site==="dark"){t=site;}'
            . 'else if(k!==null){t=(k==="hw-reader-theme-dark")?"dark":"light";try{localStorage.setItem("hw:sitePalette",t);}catch(e2){}}'
            . 'else{try{s=h.getAttribute("data-hw-scheme")||"";}catch(e3){}'
            . 'if(s==="light"||s==="dark"){t=s;}else{t=' . $logged_in . '?"light":"dark";}'
            . 'try{localStorage.setItem("hw:sitePalette",t);}catch(e4){}}'
            . ($allow_query_theme ? '}' : '')
            . $class_js
            . 'h.setAttribute("data-hw-palette",t);h.setAttribute("data-hw-scheme",t);'
            . 'h.setAttribute("data-theme",t);'
            . 'h.style.colorScheme=t==="light"?"light":"dark";'
            . 'h.style.setProperty("background-color","var(--room)");'
            . 'function syncTC(scheme){'
            . 'var m=document.querySelector("meta[name=theme-color]");'
            . 'if(!m){m=document.createElement("meta");m.name="theme-color";m.id="hw-theme-color";(document.head||h).appendChild(m);}'
            . 'var fb=(scheme||h.getAttribute("data-theme")||t)==="light"?"#efdbc5":"#2b1a14";'
            . 'var c=fb;'
            . 'try{var bg=getComputedStyle(h).backgroundColor||"";var p=bg.match(/\d+/g);'
            . 'if(p&&p.length>=3&&!(+p[0]===0&&+p[1]===0&&+p[2]===0&&p[3]==="0")){'
            . 'c="#"+[+p[0],+p[1],+p[2]].map(function(v){return("0"+v.toString(16)).slice(-2);}).join("");}}catch(e5){}'
            . 'm.setAttribute("content",c);}'
            . 'window.__hwSyncThemeColor=syncTC;syncTC(t);'
            . 'document.addEventListener("DOMContentLoaded",function(){syncTC();});'
            . 'window.addEventListener("load",function(){syncTC();});'
            . 'if(/\\/studio\\/write\\/?/.test(location.pathname)){var s=document.createElement("style");'
            . 's.textContent="#wpadminbar{display:none!important}html{margin-top:0!important}";'
            . '(document.head||h).appendChild(s);}'
            . '})();';
        echo '<script id="' . esc_attr($script_id) . '">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}

if (!function_exists('hw_reader_palette_boot_front')) {
    /**
     * One early boot for every front document (before stylesheets).
     * Chapter pages keep hw_reader_boot_script and data-hw-reader-scheme.
     */
    function hw_reader_palette_boot_front(): void {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }
        if (is_singular('chapter')) {
            return;
        }
        if (!function_exists('hw_reader_palette_boot')) {
            return;
        }
        $classes = [];
        $query = false;
        if (function_exists('hw_explore_react_shell_active') && hw_explore_react_shell_active()) {
            $classes[] = 'hw-e7-explore';
            $query = true;
        }
        $home_class = (function_exists('hw_homepage_react_shell_active') && hw_homepage_react_shell_active())
            || (function_exists('hw_collections_react_shell_active') && hw_collections_react_shell_active())
            || (function_exists('hw_collection_archive_is_request') && hw_collection_archive_is_request())
            || (function_exists('hw_arena_is_page') && hw_arena_is_page());
        if ($home_class) {
            $classes[] = 'hw-h3-home';
        }
        hw_reader_palette_boot(implode(' ', $classes), 'hw-palette-boot', $query);
    }
}
/*
 * Priority 0, but registered on `wp` so this runs after the Room boot
 * (also wp_head 0, registered while the theme loads). The Room script
 * stamps data-hw-scheme from the clock; this boot then applies the saved
 * palette to palette, scheme, and theme before stylesheets (priority 8).
 */
add_action('wp', static function () {
    add_action('wp_head', 'hw_reader_palette_boot_front', 0);
}, 9999);