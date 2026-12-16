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

if (!function_exists('hw_frontend_enqueue_island')) {
    function hw_frontend_enqueue_island($island) {
        $island = sanitize_key((string) $island);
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
