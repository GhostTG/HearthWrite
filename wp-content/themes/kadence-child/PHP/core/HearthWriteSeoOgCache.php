<?php
/**
 * OG card TTF font discovery, disk cache (atomic writes + bounded pruning),
 * ETag/If-None-Match helpers, and uncached render rate-limiting.
 *
 * Required from HearthWriteSeoTitlesHelpers.php.
 *
 * @package Kadence_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_seo_ttf_font_candidates')) {
    /**
     * Ordered candidate TTF font paths for a given typographic role:
     * 1. Theme bundled fonts (assets/fonts/, fonts/) — Cormorant Garamond, DM Sans, IBM Plex
     * 2. Linux system fonts (Liberation, DejaVu)
     * 3. Windows system fonts (Georgia, Segoe UI, Arial, Cambria, Times)
     *
     * @param string $family
     * @param string $theme_dir Optional override for unit testing.
     * @return list<string>
     */
    function hw_seo_ttf_font_candidates(string $family = 'serif_bold', string $theme_dir = ''): array {
        if ($theme_dir === '' && function_exists('get_stylesheet_directory')) {
            $theme_dir = (string) get_stylesheet_directory();
        }
        $theme_dir = rtrim($theme_dir, "/\\");

        $theme_names = [
            'serif_bold' => [
                'CormorantGaramond-Bold.ttf',
                'CormorantGaramond-SemiBold.ttf',
                'cormorant-garamond-bold.ttf',
                'IBMPlexSerif-Bold.ttf',
                'IBMPlexSerif-SemiBold.ttf',
            ],
            'serif_italic' => [
                'Lora-Italic.ttf',
                'CormorantGaramond-Italic.ttf',
                'CormorantGaramond-MediumItalic.ttf',
                'cormorant-garamond-italic.ttf',
                'IBMPlexSerif-Italic.ttf',
            ],
            'serif_regular' => [
                'Lora-Regular.ttf',
                'CormorantGaramond-Regular.ttf',
                'CormorantGaramond-Medium.ttf',
                'cormorant-garamond-regular.ttf',
                'IBMPlexSerif-Regular.ttf',
            ],
            'sans_bold' => [
                'DMSans-Bold.ttf',
                'DMSans-Medium.ttf',
                'DMSans-SemiBold.ttf',
                'dm-sans-bold.ttf',
                'IBMPlexSans-Bold.ttf',
                'IBMPlexSans-SemiBold.ttf',
            ],
        ];

        $linux_paths = [
            'serif_bold' => [
                '/usr/share/fonts/liberation/LiberationSerif-Bold.ttf',
                '/usr/share/fonts/TTF/DejaVuSerif-Bold.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSerif-Bold.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSerif-Bold.ttf',
            ],
            'serif_italic' => [
                '/usr/share/fonts/liberation/LiberationSerif-Italic.ttf',
                '/usr/share/fonts/TTF/DejaVuSerif-Italic.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSerif-Italic.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSerif-Italic.ttf',
            ],
            'serif_regular' => [
                '/usr/share/fonts/liberation/LiberationSerif-Regular.ttf',
                '/usr/share/fonts/TTF/DejaVuSerif.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSerif-Regular.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSerif.ttf',
            ],
            'sans_bold' => [
                '/usr/share/fonts/liberation/LiberationSans-Bold.ttf',
                '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            ],
        ];

        $windows_paths = [
            'serif_bold' => [
                'C:/Windows/Fonts/georgiab.ttf',
                'C:/Windows/Fonts/cambriab.ttf',
                'C:/Windows/Fonts/timesbd.ttf',
            ],
            'serif_italic' => [
                'C:/Windows/Fonts/georgiai.ttf',
                'C:/Windows/Fonts/cambriai.ttf',
                'C:/Windows/Fonts/timesi.ttf',
            ],
            'serif_regular' => [
                'C:/Windows/Fonts/georgia.ttf',
                'C:/Windows/Fonts/times.ttf',
            ],
            'sans_bold' => [
                'C:/Windows/Fonts/segoeuib.ttf',
                'C:/Windows/Fonts/arialbd.ttf',
                'C:/Windows/Fonts/calibrib.ttf',
            ],
        ];

        $list = [];
        if ($theme_dir !== '') {
            foreach (['assets/fonts', 'fonts'] as $subdir) {
                foreach ($theme_names[$family] ?? [] as $fname) {
                    $list[] = $theme_dir . '/' . $subdir . '/' . $fname;
                }
            }
        }
        foreach ($linux_paths[$family] ?? [] as $path) {
            $list[] = $path;
        }
        foreach ($windows_paths[$family] ?? [] as $path) {
            $list[] = $path;
        }
        return $list;
    }
}

if (!function_exists('hw_seo_find_ttf_font')) {
    /**
     * Resolve first readable TTF font path for the requested family.
     *
     * @param mixed $family
     * @return string
     */
    function hw_seo_find_ttf_font($family = 'serif_bold') {
        $family_key = (string) $family;
        $found = '';
        foreach (hw_seo_ttf_font_candidates($family_key) as $path) {
            if (is_readable($path)) {
                $found = $path;
                break;
            }
        }
        if (function_exists('apply_filters')) {
            $filtered = (string) apply_filters('hw_seo_ttf_font_path', $found, $family_key);
            if ($filtered !== '' && is_readable($filtered)) {
                return $filtered;
            }
            if ($filtered === '' && $found !== '') {
                return '';
            }
        }
        return $found;
    }
}

if (!function_exists('hw_seo_og_cache_dir')) {
    function hw_seo_og_cache_dir(): string {
        $dir = '';
        if (function_exists('wp_upload_dir')) {
            $uploads = wp_upload_dir(null, false);
            if (is_array($uploads) && !empty($uploads['basedir'])) {
                $dir = rtrim((string) $uploads['basedir'], "/\\") . '/hw-og-cache';
            }
        }
        if ($dir === '') {
            $dir = rtrim(sys_get_temp_dir(), "/\\") . '/hw-og-cache';
        }
        if (function_exists('apply_filters')) {
            $dir = (string) apply_filters('hw_seo_og_cache_dir', $dir);
        }
        return rtrim($dir, "/\\");
    }
}

if (!function_exists('hw_seo_og_cache_key')) {
    function hw_seo_og_cache_key(string $kind, int $id = 0, string $slug = '', string $version = ''): string {
        $norm_kind = function_exists('sanitize_key')
            ? (string) sanitize_key($kind)
            : strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', $kind));
        $norm_slug = function_exists('sanitize_title')
            ? (string) sanitize_title($slug)
            : strtolower((string) preg_replace('/[^a-z0-9_-]/i', '-', $slug));
        $norm_ver = trim(preg_replace('/[^a-zA-Z0-9._-]/', '', $version) ?: '');
        $payload = sprintf('ogv3|%s|%d|%s|%s', $norm_kind !== '' ? $norm_kind : 'site', max(0, $id), $norm_slug, $norm_ver);
        return substr(hash('sha256', $payload), 0, 32);
    }
}

if (!function_exists('hw_seo_og_cache_path')) {
    function hw_seo_og_cache_path(string $cache_key, string $cache_dir = ''): string {
        $dir = $cache_dir !== '' ? rtrim($cache_dir, "/\\") : hw_seo_og_cache_dir();
        $safe_key = preg_replace('/[^a-f0-9_-]/i', '', $cache_key) ?: 'default';
        return $dir . '/' . $safe_key . '.png';
    }
}

if (!function_exists('hw_seo_og_etag_from_key')) {
    function hw_seo_og_etag_from_key(string $cache_key): string {
        $safe_key = preg_replace('/[^a-f0-9_-]/i', '', $cache_key) ?: 'default';
        return '"hw-og-' . $safe_key . '"';
    }
}

if (!function_exists('hw_seo_og_if_none_match_matches')) {
    function hw_seo_og_if_none_match_matches(string $if_none_match, string $etag): bool {
        $if_none_match = trim($if_none_match);
        $etag = trim($etag);
        if ($if_none_match === '' || $etag === '') {
            return false;
        }
        if ($if_none_match === '*') {
            return true;
        }
        $normalize = static function (string $tag): string {
            $tag = trim($tag);
            if (stripos($tag, 'W/') === 0) {
                $tag = trim(substr($tag, 2));
            }
            return $tag;
        };
        $target = $normalize($etag);
        foreach (explode(',', $if_none_match) as $candidate) {
            if ($normalize($candidate) === $target) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_seo_og_cache_write_atomic')) {
    function hw_seo_og_cache_write_atomic(string $path, string $png_bytes): bool {
        if ($path === '' || $png_bytes === '') {
            return false;
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            $created = function_exists('wp_mkdir_p') ? wp_mkdir_p($dir) : @mkdir($dir, 0755, true);
            if (!$created && !is_dir($dir)) {
                return false;
            }
        }
        $tmp = $path . '.tmp.' . str_replace('.', '', uniqid((string) getmypid(), true));
        $written = @file_put_contents($tmp, $png_bytes, LOCK_EX);
        if ($written === false || $written !== strlen($png_bytes)) {
            @unlink($tmp);
            return false;
        }
        if (!@rename($tmp, $path)) {
            if (file_exists($path)) {
                @unlink($path);
            }
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('hw_seo_og_cache_maybe_prune')) {
    function hw_seo_og_cache_maybe_prune(string $cache_dir = '', int $max_files = 500, int $max_age_seconds = 604800): int {
        $dir = $cache_dir !== '' ? rtrim($cache_dir, "/\\") : hw_seo_og_cache_dir();
        if (!is_dir($dir)) {
            return 0;
        }
        $files = @glob($dir . '/*.png');
        if (!is_array($files) || empty($files)) {
            return 0;
        }
        $now = time();
        $removed = 0;
        $kept = [];
        foreach ($files as $file) {
            $mtime = (int) @filemtime($file);
            if ($max_age_seconds > 0 && $mtime > 0 && ($now - $mtime) > $max_age_seconds) {
                if (@unlink($file)) {
                    $removed++;
                }
                continue;
            }
            $kept[$file] = $mtime;
        }
        if ($max_files > 0 && count($kept) > $max_files) {
            asort($kept, SORT_NUMERIC);
            $overflow = count($kept) - $max_files;
            foreach (array_keys($kept) as $old_file) {
                if ($overflow <= 0) {
                    break;
                }
                if (@unlink($old_file)) {
                    $removed++;
                }
                $overflow--;
            }
        }
        return $removed;
    }
}

if (!function_exists('hw_seo_og_rate_limit_allow')) {
    function hw_seo_og_rate_limit_allow(int $max = 30, int $window = 60): bool {
        if (function_exists('hw_rate_limit_allow')) {
            return (bool) hw_rate_limit_allow('og_card_render', $max, $window);
        }
        if (!function_exists('get_transient') || !function_exists('set_transient')) {
            return true;
        }
        $remote = isset($_SERVER['REMOTE_ADDR'])
            ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR']))
            : 'anon';
        $key = 'hw_rl_og_card_' . substr(md5($remote), 0, 16);
        $count = (int) get_transient($key);
        if ($count >= max(1, $max)) {
            return false;
        }
        set_transient($key, $count + 1, max(1, $window));
        return true;
    }
}
