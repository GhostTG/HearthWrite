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
     * Inline script: set data-hw-palette before first paint (Home / Explore / renovated pages).
     *
     * @param string $html_class Extra class on documentElement (e.g. hw-h3-home, hw-e7-explore).
     * @param string $script_id  Unique script element id.
     * @param bool   $allow_query_theme Explore-style ?theme= override.
     */
    function hw_reader_palette_boot(string $html_class, string $script_id, bool $allow_query_theme = false): void {
        $logged_in = is_user_logged_in() ? 'true' : 'false';
        $class_js = $html_class !== '' ? 'h.classList.add("' . esc_js($html_class) . '");' : '';
        $query_js = '';
        if ($allow_query_theme) {
            /* Sitewide query override: dark|light only. Legacy ember/sepia map to light. */
            $query_js = 'var q="";try{q=new URLSearchParams(location.search).get("theme")||"";}catch(e){}'
                . 'if(q==="dark"){t="dark";}else if(q==="light"||q==="ember"||q==="sepia"){t="light";}else{';
        }
        /*
         * Sitewide chrome is dark|light only. Prefer stamped scheme / hw:sitePalette.
         * One-time migrate legacy hw:readerTheme sitewide use → light (ember/sepia/light)
         * or dark; never clear hw:readerTheme (chapter reader keeps Ember/Sepia).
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
            . 'h.setAttribute("data-theme",t);})();';
        echo '<script id="' . esc_attr($script_id) . '">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}