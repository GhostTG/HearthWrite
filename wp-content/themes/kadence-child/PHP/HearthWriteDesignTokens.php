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
                . 'if(q==="dark"||q==="light"){t=q;}else if(q==="ember"||q==="sepia"||q==="light"){t="light";}else if(q==="dark"){t="dark";}else{';
        }
        $js = '(function(){var h=document.documentElement,t="dark",s="dark",k=null;'
            . $query_js
            . 'try{k=localStorage.getItem("hw:readerTheme");}catch(e){}'
            . 'if(k!==null){if(k==="hw-reader-theme-light"||k==="hw-reader-theme-ember"||k==="hw-reader-theme-sepia"){t="light";s="light";}'
            . 'else if(k==="hw-reader-theme-dark"){t="dark";s="dark";}}'
            . 'else{try{s=h.getAttribute("data-hw-scheme")||"";}catch(e2){}'
            . 'if(s==="light"||s==="dark"){t=s;}else{t=' . $logged_in . '?("light"):"dark";}}}'
            . ($allow_query_theme ? '}' : '')
            . $class_js
            . 'h.setAttribute("data-hw-palette",t);h.setAttribute("data-hw-scheme",s);'
            . 'h.setAttribute("data-theme",t==="light"?"light":"dark");})();';
        echo '<script id="' . esc_attr($script_id) . '">' . $js . "</script>
"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}