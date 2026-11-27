<?php
/**
 * Design token enqueue + reader palette boot (H3 uniformity P0).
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
            $query_js = 'var q="";try{q=new URLSearchParams(location.search).get("theme")||"";}catch(e){}'
                . 'if(q==="dark"||q==="ember"||q==="light"||q==="sepia"){t=q;}else{';
        }
        $js = '(function(){var h=document.documentElement,t="",k=null,p="";'
            . $query_js
            . 'try{k=localStorage.getItem("hw:readerTheme");var r=JSON.parse(localStorage.getItem("hw:roomReader:v1")||"null");p=r&&r.paper==="sepia"?"sepia":"";}catch(e){}'
            . 'if(k!==null){t=k==="hw-reader-theme-ember"?"ember":(k==="hw-reader-theme-light"?(p||"light"):"dark");}'
            . 'else{t=' . $logged_in . '&&h.getAttribute("data-hw-scheme")==="light"?"light":"dark";}'
            . ($allow_query_theme ? '}' : '')
            . $class_js
            . 'h.setAttribute("data-hw-palette",t);h.setAttribute("data-hw-scheme",(t==="light"||t==="sepia")?"light":"dark");})();';
        echo '<script id="' . esc_attr($script_id) . '">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}