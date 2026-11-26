<?php
/**
 * Design token enqueue + reader palette boot (H3 uniformity P0 / P0b).
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_enqueue_design_tokens')) {
    /**
     * Enqueue reader palette token sheets separately (filemtime per file — palette experiments bust cache).
     */
    function hw_enqueue_design_tokens(): void {
        $rel_dir = 'CSS/tokens/';
        $dir     = trailingslashit(get_stylesheet_directory()) . $rel_dir;
        $uri     = trailingslashit(get_stylesheet_directory_uri()) . $rel_dir;
        $files   = [
            'hw-rp-theme-base'  => 'hw-theme-base.css',
            'hw-rp-theme-dark'  => 'hw-theme-dark.css',
            'hw-rp-theme-ember' => 'hw-theme-ember.css',
            'hw-rp-theme-light' => 'hw-theme-light.css',
            'hw-rp-theme-sepia' => 'hw-theme-sepia.css',
            'hw-rp-buttons'     => 'hw-buttons.css',
            'hw-rp-scale'       => 'hw-scale.css',
        ];
        $deps = [];
        foreach ($files as $handle => $file) {
            $path = $dir . $file;
            if (!is_readable($path)) {
                continue;
            }
            wp_enqueue_style(
                $handle,
                $uri . $file,
                $deps,
                (string) filemtime($path)
            );
            $deps[] = $handle;
        }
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
        $class_js  = $html_class !== '' ? 'h.classList.add("' . esc_js($html_class) . '");' : '';
        $query_js  = '';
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