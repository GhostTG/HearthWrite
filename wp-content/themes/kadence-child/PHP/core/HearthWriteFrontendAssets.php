<?php
/**
 * Vite island asset bridge — enqueue hashed JS/CSS from kadence-child/app.
 *
 * Island CSS depends on kchw-hw-design-tokens. Clay Batch 1 tokens also ship in
 * frontend/src/tokens/clay.css (bundled with islands) and in theme
 * CSS/tokens/hw-clay.css via ReaderPalettes / GlobalNav — same dark|light keys.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_frontend_app_dir')) {
    function hw_frontend_app_dir() {
        return trailingslashit(get_stylesheet_directory()) . 'app';
    }
}

if (!function_exists('hw_frontend_app_uri')) {
    function hw_frontend_app_uri() {
        return trailingslashit(get_stylesheet_directory_uri()) . 'app';
    }
}

if (!function_exists('hw_frontend_read_manifest')) {
    /**
     * @return array<string,mixed>
     */
    function hw_frontend_read_manifest() {
        $dir = hw_frontend_app_dir();
        $candidates = [
            $dir . '/.vite/manifest.json',
            $dir . '/manifest.json',
        ];
        foreach ($candidates as $path) {
            if (!is_readable($path)) {
                continue;
            }
            $raw = file_get_contents($path);
            $data = json_decode((string) $raw, true);
            if (is_array($data)) {
                return $data;
            }
        }
        return [];
    }
}

if (!function_exists('hw_frontend_manifest_entry')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_frontend_manifest_entry($island) {
        $island = sanitize_key((string) $island);
        $manifest = hw_frontend_read_manifest();
        if (!$manifest) {
            return null;
        }
        $keys = [
            'src/islands/' . $island . '/main.tsx',
            'src/islands/' . $island . '/main.ts',
            $island,
        ];
        foreach ($keys as $key) {
            if (isset($manifest[$key]) && is_array($manifest[$key])) {
                return $manifest[$key];
            }
        }
        foreach ($manifest as $entry) {
            if (is_array($entry) && !empty($entry['isEntry']) && isset($entry['src']) && strpos((string) $entry['src'], 'islands/' . $island . '/') !== false) {
                return $entry;
            }
        }
        return null;
    }
}

if (!function_exists('hw_frontend_manifest_css_for_entry')) {
    /**
     * Collect CSS for an island entry, including shared chunk CSS from imports.
     *
     * @param array<string,mixed> $entry
     * @return list<string>
     */
    function hw_frontend_manifest_css_for_entry(array $entry) {
        $manifest = hw_frontend_read_manifest();
        $css = [];
        $seen_js = [];
        $queue = [$entry];

        while ($queue) {
            $current = array_shift($queue);
            if (!is_array($current)) {
                continue;
            }
            if (!empty($current['css']) && is_array($current['css'])) {
                foreach ($current['css'] as $rel) {
                    $rel = ltrim((string) $rel, '/');
                    if ($rel !== '') {
                        $css[$rel] = true;
                    }
                }
            }
            if (empty($current['imports']) || !is_array($current['imports'])) {
                continue;
            }
            foreach ($current['imports'] as $import_key) {
                $import_key = (string) $import_key;
                if ($import_key === '' || isset($seen_js[$import_key])) {
                    continue;
                }
                $seen_js[$import_key] = true;
                if (isset($manifest[$import_key]) && is_array($manifest[$import_key])) {
                    $queue[] = $manifest[$import_key];
                }
            }
        }

        return array_keys($css);
    }
}

if (!function_exists('hw_frontend_manifest_js_for_entry')) {
    /**
     * Collect entry JS file plus all transitive static JS chunk imports from the Vite manifest.
     *
     * @param array<string,mixed> $entry
     * @return list<string>
     */
    function hw_frontend_manifest_js_for_entry(array $entry) {
        $manifest = hw_frontend_read_manifest();
        $js = [];
        $seen_keys = [];
        $queue = [$entry];

        while ($queue) {
            $current = array_shift($queue);
            if (!is_array($current)) {
                continue;
            }
            if (!empty($current['file'])) {
                $rel = ltrim((string) $current['file'], '/');
                if ($rel !== '') {
                    $js[$rel] = true;
                }
            }
            if (empty($current['imports']) || !is_array($current['imports'])) {
                continue;
            }
            foreach ($current['imports'] as $import_key) {
                $import_key = (string) $import_key;
                if ($import_key === '' || isset($seen_keys[$import_key])) {
                    continue;
                }
                $seen_keys[$import_key] = true;
                if (isset($manifest[$import_key]) && is_array($manifest[$import_key])) {
                    $queue[] = $manifest[$import_key];
                }
            }
        }

        return array_keys($js);
    }
}

if (!function_exists('hw_frontend_queue_modulepreload')) {
    /**
     * Queue <link rel="modulepreload"> tags for Vite entry + transitive JS chunks.
     * Prints in wp_head (or early in wp_footer before footer scripts if wp_head already ran).
     *
     * @param list<string> $js_rel_files Relative paths under app/.
     * @return void
     */
    function hw_frontend_queue_modulepreload(array $js_rel_files) {
        static $pending = [];
        static $printed = [];
        static $hooked_head = false;
        static $hooked_footer = false;

        $base = trailingslashit(hw_frontend_app_uri());
        foreach ($js_rel_files as $rel) {
            $rel = ltrim((string) $rel, '/');
            if ($rel === '') {
                continue;
            }
            $uri = $base . $rel;
            if (!isset($printed[$uri])) {
                $pending[$uri] = true;
            }
        }

        if (!$pending) {
            return;
        }

        $flush = static function () use (&$pending, &$printed) {
            if (!$pending) {
                return;
            }
            foreach (array_keys($pending) as $uri) {
                if (isset($printed[$uri])) {
                    continue;
                }
                $printed[$uri] = true;
                echo '<link rel="modulepreload" href="' . esc_url($uri) . '" crossorigin>' . "\n";
            }
            $pending = [];
        };

        if (!$hooked_head && (!did_action('wp_head') || doing_action('wp_head'))) {
            $hooked_head = true;
            add_action('wp_head', $flush, 5);
        }
        if (!$hooked_footer) {
            $hooked_footer = true;
            add_action('wp_footer', $flush, 1);
        }
    }
}

if (!function_exists('hw_frontend_enqueue_lazy_reader_atlas')) {
    /**
     * Register a lightweight lazy loader for the reader-atlas island so its
     * ~819 KB JS + CSS bundle only downloads when the user opens Story Lore or
     * the Chapter Atlas sheet (or lands directly on #lore).
     *
     * @return bool
     */
    function hw_frontend_enqueue_lazy_reader_atlas() {
        static $queued = false;
        $entry = hw_frontend_manifest_entry('reader-atlas');
        if (!$entry || empty($entry['file'])) {
            return false;
        }
        if ($queued) {
            return true;
        }
        $queued = true;

        $base = trailingslashit(hw_frontend_app_uri());
        $entry_url = $base . ltrim((string) $entry['file'], '/');
        $css_urls = [];
        foreach (hw_frontend_manifest_css_for_entry($entry) as $css_rel) {
            $rel = ltrim((string) $css_rel, '/');
            $url = $base . $rel;
            if (function_exists('kchw_hw_child_asset_ver')) {
                $ver = kchw_hw_child_asset_ver('app/' . $rel);
                if ($ver !== '') {
                    $url = add_query_arg('ver', $ver, $url);
                }
            }
            $css_urls[] = $url;
        }

        add_action('wp_footer', static function () use ($entry_url, $css_urls) {
            $cfg = wp_json_encode([
                'entry' => $entry_url,
                'css' => $css_urls,
            ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
            if (!is_string($cfg)) {
                return;
            }
            echo '<script id="hw-reader-atlas-lazy">(function(){'
                . 'var cfg=' . $cfg . ',p=null;' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded asset manifest config.
                . 'function load(){'
                . 'if(p)return p;'
                . '(cfg.css||[]).forEach(function(u){'
                . 'if(document.querySelector(\'link[rel="stylesheet"][href="\'+u+\'"]\'))return;'
                . 'var l=document.createElement("link");l.rel="stylesheet";l.href=u;document.head.appendChild(l);'
                . '});'
                . 'p=import(cfg.entry);'
                . 'return p;'
                . '}'
                . 'window.__hwLoadReaderAtlas=load;'
                . 'function checkVisible(){'
                . 'if((window.location.hash||"").toLowerCase()==="#lore")return load();'
                . 'if(document.querySelector(\'.hw-tab-panel[data-panel="lore"].is-active,#hw-rd-sheet-atlas:not([hidden])\'))return load();'
                . '}'
                . 'document.addEventListener("click",function(e){'
                . 'var t=e.target;'
                . 'if(!t||!t.closest)return;'
                . 'if(t.closest(\'[data-tab="lore"],[data-hw-rd-open="atlas"]\'))load();'
                . '},true);'
                . 'window.addEventListener("hashchange",checkVisible);'
                . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",checkVisible,{once:true});'
                . 'else checkVisible();'
                . '})();</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }, 30);

        return true;
    }
}

if (!function_exists('hw_frontend_enqueue_island')) {
    function hw_frontend_enqueue_island($island) {
        $island = sanitize_key((string) $island);
        if ($island === 'reader-atlas' && (is_singular('story') || is_singular('chapter'))) {
            return hw_frontend_enqueue_lazy_reader_atlas();
        }
        $entry = hw_frontend_manifest_entry($island);
        if (!$entry || empty($entry['file'])) {
            return false;
        }
        $handle = 'hw-island-' . $island;
        $boot_handle = 'hw-' . $island . '-boot';
        $deps = (wp_script_is($boot_handle, 'registered') || wp_script_is($boot_handle, 'enqueued'))
            ? [$boot_handle]
            : [];
        // Filename is already content-hashed. A ?ver= query makes the browser
        // treat the entry and the lazy chunks' import of that entry as two
        // modules, so the desk store (and any other entry context) is missing.
        $js_uri = trailingslashit(hw_frontend_app_uri()) . ltrim((string) $entry['file'], '/');
        wp_register_script($handle, $js_uri, $deps, null, true);
        wp_enqueue_script($handle);

        $js_files = function_exists('hw_frontend_manifest_js_for_entry')
            ? hw_frontend_manifest_js_for_entry($entry)
            : [ltrim((string) $entry['file'], '/')];
        if (function_exists('hw_frontend_queue_modulepreload')) {
            hw_frontend_queue_modulepreload($js_files);
        }

        $css_files = function_exists('hw_frontend_manifest_css_for_entry')
            ? hw_frontend_manifest_css_for_entry($entry)
            : ((!empty($entry['css']) && is_array($entry['css'])) ? $entry['css'] : []);
        foreach ($css_files as $i => $css_rel) {
            $css_handle = $handle . '-css-' . $i;
            wp_enqueue_style(
                $css_handle,
                trailingslashit(hw_frontend_app_uri()) . ltrim((string) $css_rel, '/'),
                ['kchw-hw-design-tokens'],
                kchw_hw_child_asset_ver('app/' . ltrim((string) $css_rel, '/'))
            );
        }

        add_filter('script_loader_tag', static function ($tag, $h) use ($handle) {
            if ($h !== $handle) {
                return $tag;
            }
            if (strpos($tag, 'type="module"') !== false) {
                return $tag;
            }
            return str_replace(' src', ' type="module" src', $tag);
        }, 10, 2);

        return true;
    }
}
