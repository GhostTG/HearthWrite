<?php
/**
 * Shared automated media screening (NSFW / policy / CSAM-capable provider).
 *
 * Extracted from the Story Art pipeline so every UGC upload path can call one
 * service. Art-tab wrappers remain for backward-compatible filters.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_media_screen_file')) {
    /**
     * Screen a local image file before it may become public or reach a human queue.
     *
     * @param string $file_path Absolute path.
     * @param string $context   story_art|avatar|banner|cover|marketplace|other
     * @return array{pass:bool,flagged:bool,held:bool,reason:string,provider:string,context:string}
     */
    function hw_media_screen_file($file_path, $context = 'other') {
        $file_path = (string) $file_path;
        $context = sanitize_key((string) $context);
        if ($context === '') {
            $context = 'other';
        }

        $fail = [
            'pass' => false,
            'flagged' => true,
            'held' => true,
            'reason' => 'invalid_image',
            'provider' => 'local_basic',
            'context' => $context,
        ];
        if ($file_path === '' || !is_readable($file_path)) {
            return $fail;
        }
        $info = @getimagesize($file_path);
        if (!is_array($info) || empty($info[0]) || empty($info[1])) {
            return $fail;
        }
        $mime = (string) ($info['mime'] ?? '');
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            return $fail;
        }
        if ((int) $info[0] < 32 || (int) $info[1] < 32) {
            $fail['reason'] = 'too_small';
            return $fail;
        }

        $result = [
            'pass' => true,
            'flagged' => false,
            'held' => false,
            'reason' => '',
            'provider' => 'local_basic',
            'context' => $context,
        ];

        $cfg = (array) apply_filters('hw_media_moderation_config', [
            'url' => function_exists('hw_secret') ? hw_secret('HW_ART_MODERATION_URL') : (defined('HW_ART_MODERATION_URL') ? (string) HW_ART_MODERATION_URL : ''),
            'api_user' => function_exists('hw_secret') ? hw_secret('HW_ART_MODERATION_API_USER') : (defined('HW_ART_MODERATION_API_USER') ? (string) HW_ART_MODERATION_API_USER : ''),
            'api_secret' => function_exists('hw_secret') ? hw_secret('HW_ART_MODERATION_API_SECRET') : (defined('HW_ART_MODERATION_API_SECRET') ? (string) HW_ART_MODERATION_API_SECRET : ''),
            'models' => 'nudity-2.0,offensive,gore,wad',
        ], $context);
        // Backward-compatible art-specific filter.
        if ($context === 'story_art') {
            $cfg = (array) apply_filters('hw_story_art_moderation_config', $cfg);
        }

        $url = trim((string) ($cfg['url'] ?? ''));
        $user = trim((string) ($cfg['api_user'] ?? ''));
        $secret = trim((string) ($cfg['api_secret'] ?? ''));

        if ($url !== '' && $user !== '' && $secret !== '') {
            $remote = hw_media_screen_remote(
                $file_path,
                $url,
                $user,
                $secret,
                (string) ($cfg['models'] ?? ''),
                $context
            );
            $remote = (array) apply_filters('hw_media_screen_result', $remote, $file_path, $context);
            if ($context === 'story_art') {
                $remote = (array) apply_filters('hw_story_art_screen_result', $remote, $file_path);
            }
            return $remote;
        }

        $allow_unscreened = (bool) apply_filters(
            'hw_media_allow_unscreened',
            defined('WP_DEBUG') && WP_DEBUG,
            $context
        );
        if ($context === 'story_art') {
            $allow_unscreened = (bool) apply_filters('hw_story_art_allow_unscreened', $allow_unscreened);
        }
        if (!$allow_unscreened) {
            $held = [
                'pass' => false,
                'flagged' => false,
                'held' => true,
                'reason' => 'unscreened_hold',
                'provider' => 'none',
                'context' => $context,
            ];
            $held = (array) apply_filters('hw_media_screen_result', $held, $file_path, $context);
            if ($context === 'story_art') {
                $held = (array) apply_filters('hw_story_art_screen_result', $held, $file_path);
            }
            return $held;
        }

        $result = (array) apply_filters('hw_media_screen_result', $result, $file_path, $context);
        if ($context === 'story_art') {
            $result = (array) apply_filters('hw_story_art_screen_result', $result, $file_path);
        }
        return $result;
    }
}

if (!function_exists('hw_media_screen_remote')) {
    /**
     * Sightengine-compatible multipart check.
     * Configure a CSAM-capable provider URL for production; local PHP cannot detect CSAM.
     *
     * @return array{pass:bool,flagged:bool,held:bool,reason:string,provider:string,context:string}
     */
    function hw_media_screen_remote($file_path, $url, $api_user, $api_secret, $models, $context = 'other') {
        $context = sanitize_key((string) $context);
        if (!function_exists('curl_init') || !class_exists('CURLFile')) {
            return [
                'pass' => false,
                'flagged' => false,
                'held' => true,
                'reason' => 'provider_unavailable',
                'provider' => 'remote',
                'context' => $context,
            ];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POSTFIELDS => [
                'api_user' => $api_user,
                'api_secret' => $api_secret,
                'models' => $models !== '' ? $models : 'nudity-2.0,offensive,gore',
                'media' => new CURLFile($file_path),
            ],
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if ($code >= 400 || !is_array($data)) {
            return [
                'pass' => false,
                'flagged' => false,
                'held' => true,
                'reason' => 'provider_http',
                'provider' => 'remote',
                'context' => $context,
            ];
        }

        $scores = [];
        $walk = static function ($node) use (&$walk, &$scores) {
            if (!is_array($node)) {
                return;
            }
            foreach ($node as $k => $v) {
                if (is_array($v)) {
                    $walk($v);
                    continue;
                }
                if (is_numeric($v) && is_string($k)) {
                    $lk = strtolower($k);
                    if (preg_match('/^(sexual_activity|sexual_display|erotica|porn|gore|weapon|minor|child|csam|underage|offensive)$/', $lk)) {
                        $scores[$lk] = max($scores[$lk] ?? 0, (float) $v);
                    }
                }
            }
        };
        $walk($data);

        $threshold = (float) apply_filters('hw_media_flag_threshold', 0.5, $context);
        if ($context === 'story_art') {
            $threshold = (float) apply_filters('hw_story_art_flag_threshold', $threshold);
        }
        $flagged = false;
        $reason = '';
        foreach ($scores as $k => $v) {
            if ($v < $threshold) {
                continue;
            }
            $flagged = true;
            $reason = $k;
            break;
        }

        if ($flagged) {
            return [
                'pass' => false,
                'flagged' => true,
                'held' => true,
                'reason' => $reason !== '' ? $reason : 'policy',
                'provider' => 'remote',
                'context' => $context,
            ];
        }
        return [
            'pass' => true,
            'flagged' => false,
            'held' => false,
            'reason' => '',
            'provider' => 'remote',
            'context' => $context,
        ];
    }
}

if (!function_exists('hw_media_screen_failed')) {
    /**
     * @param array $screen Result from hw_media_screen_file().
     */
    function hw_media_screen_failed(array $screen) {
        return !empty($screen['flagged']) || !empty($screen['held']) || empty($screen['pass']);
    }
}
