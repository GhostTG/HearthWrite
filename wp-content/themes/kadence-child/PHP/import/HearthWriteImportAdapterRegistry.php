<?php
/**
 * URL import adapter registry — host detect, fiction/chapter dispatch, tiers.
 *
 * @see docs/author-dashboard.md
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_import_adapters')) {
    /**
     * @return array<string,array<string,mixed>>
     */
    function &hw_import_adapters() {
        static $adapters = [];
        return $adapters;
    }
}

if (!function_exists('hw_import_register_adapter')) {
    /**
     * @param array{
     *   hosts:list<string>,
     *   quality_tier?:string,
     *   verification?:bool,
     *   label?:string,
     *   assisted?:bool,
     *   assisted_message?:string,
     *   parse_fiction:callable|string,
     *   parse_chapter:callable|string
     * } $config
     */
    function hw_import_register_adapter($id, array $config) {
        $id = sanitize_key((string) $id);
        if ($id === '') {
            return;
        }
        $hosts = [];
        foreach ((array) ($config['hosts'] ?? []) as $host) {
            $host = strtolower(preg_replace('/^www\./', '', (string) $host));
            if ($host !== '') {
                $hosts[] = $host;
            }
        }
        $tier = sanitize_key((string) ($config['quality_tier'] ?? 'best_effort'));
        if (!in_array($tier, ['certified', 'supported', 'assisted', 'best_effort'], true)) {
            $tier = 'best_effort';
        }
        $adapters = &hw_import_adapters();
        $adapters[$id] = [
            'id' => $id,
            'hosts' => array_values(array_unique($hosts)),
            'quality_tier' => $tier,
            'verification' => !empty($config['verification']),
            'label' => sanitize_text_field((string) ($config['label'] ?? $id)),
            'assisted' => !empty($config['assisted']),
            'assisted_message' => (string) ($config['assisted_message'] ?? ''),
            'parse_fiction' => $config['parse_fiction'] ?? null,
            'parse_chapter' => $config['parse_chapter'] ?? null,
        ];
    }
}

if (!function_exists('hw_import_get_adapter')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_import_get_adapter($id) {
        $id = sanitize_key((string) $id);
        $adapters = hw_import_adapters();
        return isset($adapters[$id]) && is_array($adapters[$id]) ? $adapters[$id] : null;
    }
}

if (!function_exists('hw_import_list_adapters')) {
    /**
     * @param string|null $tier Filter by quality_tier, or null for all (excludes generic unless included).
     * @return list<array<string,mixed>>
     */
    function hw_import_list_adapters($tier = null) {
        hw_import_ensure_adapters();
        $out = [];
        foreach (hw_import_adapters() as $adapter) {
            if (!is_array($adapter)) {
                continue;
            }
            if ($tier !== null && ($adapter['quality_tier'] ?? '') !== sanitize_key((string) $tier)) {
                continue;
            }
            $out[] = $adapter;
        }
        return $out;
    }
}

if (!function_exists('hw_import_adapter_host_matches')) {
    function hw_import_adapter_host_matches($host, array $allowed_hosts) {
        $host = strtolower(preg_replace('/^www\./', '', (string) $host));
        if ($host === '') {
            return false;
        }
        foreach ($allowed_hosts as $ok) {
            $ok = strtolower(preg_replace('/^www\./', '', (string) $ok));
            if ($ok === '') {
                continue;
            }
            if ($host === $ok || str_ends_with($host, '.' . $ok)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_import_url_detect_truncation')) {
    /**
     * Detect teaser / paywall / “read more” stubs in chapter HTML or text.
     *
     * @return array{truncated:bool,reason:string}
     */
    function hw_import_url_detect_truncation($html_or_text) {
        $raw = (string) $html_or_text;
        if ($raw === '') {
            return ['truncated' => false, 'reason' => ''];
        }
        $text = wp_strip_all_tags($raw);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', trim($text));
        $lower = strtolower($text);
        $html_l = strtolower($raw);

        $markers = [
            'continue reading' => __('Chapter appears truncated (Continue reading). Export or paste the full text.', 'default'),
            'read more' => __('Chapter appears truncated (Read more). Export or paste the full text.', 'default'),
            'log in to continue' => __('Chapter requires login to continue — use export/paste instead.', 'default'),
            'login to continue' => __('Chapter requires login to continue — use export/paste instead.', 'default'),
            'sign in to continue' => __('Chapter requires login to continue — use export/paste instead.', 'default'),
            'unlock this chapter' => __('Chapter is locked behind a paywall — use export/paste of your own copy.', 'default'),
            'subscribe to continue' => __('Chapter requires a subscription — use export/paste of your own copy.', 'default'),
            'become a patron' => __('Patreon-gated content — use export/paste of your own manuscript.', 'default'),
            'this chapter is locked' => __('Chapter is locked — use export/paste of your own copy.', 'default'),
            'purchase to unlock' => __('Chapter requires purchase — use export/paste of your own copy.', 'default'),
        ];
        foreach ($markers as $needle => $reason) {
            if (str_contains($lower, $needle) || str_contains($html_l, $needle)) {
                return ['truncated' => true, 'reason' => $reason];
            }
        }

        // Common teaser button classes / ids in HTML without readable label text.
        if (preg_match('/\b(btn-read-more|read-more-btn|continue-reading|truncated-preview)\b/i', $raw)) {
            return [
                'truncated' => true,
                'reason' => __('Chapter HTML looks like a teaser preview — full text was not available.', 'default'),
            ];
        }

        return ['truncated' => false, 'reason' => ''];
    }
}

if (!function_exists('hw_import_adapter_call')) {
    /**
     * @param mixed $callable
     * @param array<int,mixed> $args
     * @return mixed
     */
    function hw_import_adapter_call($callable, array $args = []) {
        if (is_string($callable) && function_exists($callable)) {
            return call_user_func_array($callable, $args);
        }
        if (is_callable($callable)) {
            return call_user_func_array($callable, $args);
        }
        return null;
    }
}

if (!function_exists('hw_import_adapter_parse_fiction')) {
    /**
     * @return array<string,mixed>|null
     */
    function hw_import_adapter_parse_fiction($platform, $html, $source_url) {
        hw_import_ensure_adapters();
        $adapter = hw_import_get_adapter($platform);
        if (!$adapter) {
            return null;
        }
        if (!empty($adapter['assisted'])) {
            hw_import_ensure_url();
            $result = hw_import_empty_result($platform);
            $result['platform'] = $platform;
            $result['quality_tier'] = 'assisted';
            $result['source_url'] = esc_url_raw($source_url);
            $result['fetched_at'] = time();
            $result['adapter_version'] = defined('HW_IMPORT_URL_ADAPTER_VERSION') ? HW_IMPORT_URL_ADAPTER_VERSION : '';
            $msg = (string) ($adapter['assisted_message'] ?? '');
            if ($msg === '') {
                $msg = __('This platform requires export or paste — URL import cannot fetch full chapter text.', 'default');
            }
            $result['warnings'][] = $msg;
            $result['ok'] = false;
            return $result;
        }
        $out = hw_import_adapter_call($adapter['parse_fiction'], [$html, $source_url]);
        return is_array($out) ? $out : null;
    }
}

if (!function_exists('hw_import_adapter_parse_chapter')) {
    /**
     * @return array{title:string,content:string}
     */
    function hw_import_adapter_parse_chapter($platform, $html) {
        hw_import_ensure_adapters();
        $adapter = hw_import_get_adapter($platform);
        $fallback = ['title' => '', 'content' => ''];
        if (!$adapter || empty($adapter['parse_chapter'])) {
            if (function_exists('hw_import_url_generic_parse_chapter')) {
                return hw_import_url_generic_parse_chapter($html);
            }
            return $fallback;
        }
        $out = hw_import_adapter_call($adapter['parse_chapter'], [$html]);
        if (!is_array($out)) {
            return $fallback;
        }
        return [
            'title' => (string) ($out['title'] ?? ''),
            'content' => (string) ($out['content'] ?? ''),
        ];
    }
}

if (!function_exists('hw_import_ensure_adapters')) {
    function hw_import_ensure_adapters() {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
        $dir = trailingslashit(get_stylesheet_directory()) . 'PHP/import/adapters/';
        $files = [
            'royalroad.php',
            'scribblehub.php',
            'generic.php',
            'archiveofourown.php',
            'wattpad.php',
            'inkitt.php',
            'tapas.php',
            'fanfiction.php',
            'webnovel.php',
            'xenforo_threadmarks.php',
            'patreon.php',
        ];
        foreach ($files as $file) {
            $path = $dir . $file;
            if (is_readable($path)) {
                require_once $path;
            }
        }
    }
}
