<?php
/**
 * Sitewide security hardening: secret handling, REST rate limits,
 * input sanitization helpers, and public-surface lockdown.
 *
 * Secrets live in wp-config.php / process env only. Never options, never
 * localized script data, never REST payloads.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('hw_secret_catalog')) {
    /**
     * Named secrets Hearthwrite may read. `client` true means the browser
     * is allowed to see the value (Stripe publishable / Turnstile site key).
     *
     * @return array<string,array{client:bool}>
     */
    function hw_secret_catalog() {
        return [
            'HW_STRIPE_SECRET_KEY' => ['client' => false],
            'HW_STRIPE_WEBHOOK_SECRET' => ['client' => false],
            'HW_STRIPE_PUBLISHABLE_KEY' => ['client' => true],
            'HW_TURNSTILE_SECRET_KEY' => ['client' => false],
            'HW_TURNSTILE_SITE_KEY' => ['client' => true],
            'HW_GOOGLE_CLIENT_ID' => ['client' => false],
            'HW_GOOGLE_CLIENT_SECRET' => ['client' => false],
            'HW_ART_MODERATION_API_SECRET' => ['client' => false],
            'HW_ART_MODERATION_API_USER' => ['client' => false],
            'HW_ART_MODERATION_URL' => ['client' => false],
            /* Supabase is not a Hearthwrite runtime. Keys must never ship. */
            'HW_SUPABASE_URL' => ['client' => false],
            'HW_SUPABASE_ANON_KEY' => ['client' => false],
            'HW_SUPABASE_SERVICE_ROLE_KEY' => ['client' => false],
            'SUPABASE_URL' => ['client' => false],
            'SUPABASE_ANON_KEY' => ['client' => false],
            'SUPABASE_SERVICE_ROLE_KEY' => ['client' => false],
        ];
    }
}

if (!function_exists('hw_secret')) {
    /**
     * Read a named secret from a constant or environment variable.
     * Never falls back to get_option() / user meta / query string.
     */
    function hw_secret($name) {
        $name = (string) $name;
        if ($name === '' || !preg_match('/^[A-Z0-9_]+$/', $name)) {
            return '';
        }
        if (defined($name)) {
            $value = constant($name);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }
        $env = getenv($name);
        return is_string($env) ? $env : '';
    }
}

if (!function_exists('hw_secret_is_client_safe')) {
    function hw_secret_is_client_safe($name) {
        $catalog = hw_secret_catalog();
        return !empty($catalog[(string) $name]['client']);
    }
}

if (!function_exists('hw_secret_client_value')) {
    /**
     * Value safe to send to the browser, or empty.
     */
    function hw_secret_client_value($name) {
        if (!hw_secret_is_client_safe($name)) {
            return '';
        }
        return hw_secret($name);
    }
}

if (!function_exists('hw_security_secret_value_patterns')) {
    /**
     * @return list<string>
     */
    function hw_security_secret_value_patterns() {
        return [
            '/sk_live_[0-9a-zA-Z]{10,}/',
            '/sk_test_[0-9a-zA-Z]{10,}/',
            '/whsec_[0-9a-zA-Z]{8,}/',
            '/GOCSPX-[0-9a-zA-Z_\-]{10,}/',
            '/eyJ[A-Za-z0-9_\-]{20,}\.[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}/',
        ];
    }
}

if (!function_exists('hw_security_sensitive_key')) {
    function hw_security_sensitive_key($key) {
        $key = strtolower((string) $key);
        if ($key === '') {
            return false;
        }
        $needles = [
            'secret',
            'service_role',
            'service-role',
            'api_secret',
            'apisecret',
            'private_key',
            'webhook_secret',
            'supabase',
            'sk_live',
            'sk_test',
        ];
        foreach ($needles as $needle) {
            if (strpos($key, $needle) !== false) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('hw_security_redact_payload')) {
    /**
     * Recursively strip secret-bearing keys and known secret value shapes.
     *
     * @param mixed $payload
     * @return mixed
     */
    function hw_security_redact_payload($payload) {
        if (is_string($payload)) {
            foreach (hw_security_secret_value_patterns() as $pattern) {
                $payload = (string) preg_replace($pattern, '[redacted]', $payload);
            }
            return $payload;
        }
        if (!is_array($payload)) {
            return $payload;
        }
        $out = [];
        foreach ($payload as $key => $value) {
            if (is_string($key) && hw_security_sensitive_key($key)) {
                continue;
            }
            $out[$key] = hw_security_redact_payload($value);
        }
        return $out;
    }
}

if (!function_exists('hw_request_absint')) {
    /**
     * @param array<string,mixed>|null $source
     */
    function hw_request_absint($key, $source = null) {
        if ($source === null) {
            $source = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (!is_array($source) || !isset($source[$key])) {
            return 0;
        }
        return absint(wp_unslash($source[$key]));
    }
}

if (!function_exists('hw_request_key')) {
    /**
     * @param array<string,mixed>|null $source
     */
    function hw_request_key($key, $source = null, $fallback = '') {
        if ($source === null) {
            $source = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (!is_array($source) || !isset($source[$key])) {
            return sanitize_key($fallback);
        }
        return sanitize_key((string) wp_unslash($source[$key]));
    }
}

if (!function_exists('hw_request_text')) {
    /**
     * @param array<string,mixed>|null $source
     */
    function hw_request_text($key, $max = 240, $source = null) {
        if ($source === null) {
            $source = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if (!is_array($source) || !isset($source[$key])) {
            return '';
        }
        $text = sanitize_text_field((string) wp_unslash($source[$key]));
        $max = max(1, (int) $max);
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $max);
        }
        return substr($text, 0, $max);
    }
}

if (!function_exists('hw_sanitize_user_html')) {
    function hw_sanitize_user_html($html) {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }
        return wp_kses_post($html);
    }
}

if (!function_exists('hw_supabase_public_config')) {
    /**
     * Always empty. WordPress is the only public API; browsers must not
     * talk to Supabase directly even if env vars exist on the host.
     *
     * @return array<string,string>
     */
    function hw_supabase_public_config() {
        return [];
    }
}

if (!function_exists('hw_security_rest_is_ours')) {
    function hw_security_rest_is_ours($route) {
        $route = (string) $route;
        return (strpos($route, '/hw/v1/') === 0 || strpos($route, '/hearthwrite/v1/') === 0);
    }
}

if (!function_exists('hw_security_rest_pre_dispatch')) {
    /**
     * Rate-limit Hearthwrite REST namespaces using a read-only subject key
     * (never mints Set-Cookie: hw_guest_key). Default 480/min; public browse
     * routes 600/min; social 240/min; explore diagnostic 30/min. Public
     * cacheable GET discovery routes skip wp_options transient writes when no
     * external object cache is active; mutating/sensitive routes always enforce
     * rate limits. Webhooks and the AJAX REST bridge keep their own tighter buckets.
     *
     * @param mixed           $result
     * @param WP_REST_Server  $server
     * @param WP_REST_Request $request
     * @return mixed
     */
    function hw_security_rest_pre_dispatch($result, $server, $request) {
        if (!($request instanceof WP_REST_Request)) {
            return $result;
        }
        $route = (string) $request->get_route();
        if (!hw_security_rest_is_ours($route)) {
            return $result;
        }
        if (strpos($route, '/payments/webhook') !== false || strpos($route, '/ajax/') !== false) {
            return $result;
        }
        if (!function_exists('hw_rate_limit_allow')) {
            return $result;
        }
        $method = strtoupper((string) $request->get_method());
        $is_public_discovery_get = in_array($method, ['GET', 'HEAD'], true)
            && strpos($route, '/explore/diagnostic') === false
            && (
                $route === '/hw/v1/home'
                || strpos($route, '/hw/v1/home/') === 0
                || $route === '/hw/v1/explore'
                || strpos($route, '/hw/v1/explore/') === 0
                || $route === '/hw/v1/collections'
                || strpos($route, '/hw/v1/collections/') === 0
            );
        if ($is_public_discovery_get && !(function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache())) {
            return $result;
        }
        // Browse/smoke was tripping 120/min on live (same guest cookie): homepage
        // fan-out + CF speculation + a retry or second tab burned the bucket, then
        // the next click returned rate_limited. Loosen public reads; keep abuse
        // endpoints tighter. Filter: hw_security_rest_rate_limit.
        $limit = 480;
        $window = 60;
        if (strpos($route, '/explore/diagnostic') !== false) {
            $limit = 30;
        } elseif (strpos($route, '/hearthwrite/v1/chapter-reader') === 0) {
            $limit = 40;
        } elseif (strpos($route, '/social/messages') !== false || strpos($route, '/social/notifications') !== false) {
            $limit = 240;
        } elseif (
            strpos($route, '/hw/v1/home') === 0
            || strpos($route, '/hw/v1/explore') === 0
            || strpos($route, '/hw/v1/library') === 0
            || strpos($route, '/hw/v1/collections') === 0
            || strpos($route, '/hearthwrite/v1/library') === 0
        ) {
            $limit = 600;
        }
        /**
         * @param array{limit:int,window:int} $limits
         * @param string                      $route
         */
        $limits = apply_filters('hw_security_rest_rate_limit', [
            'limit' => $limit,
            'window' => $window,
        ], $route);
        $limit = max(1, (int) ($limits['limit'] ?? $limit));
        $window = max(1, (int) ($limits['window'] ?? $window));
        $bucket = 'rest_' . substr(md5($route), 0, 16);
        if (hw_rate_limit_allow($bucket, $limit, $window)) {
            return $result;
        }
        return new WP_Error(
            'rate_limited',
            __('Slow down; try again shortly.', 'default'),
            ['status' => 429, 'retry_after' => $window]
        );
    }
}
add_filter('rest_pre_dispatch', 'hw_security_rest_pre_dispatch', 8, 3);

if (!function_exists('hw_security_scrub_rest_response')) {
    /**
     * @param WP_REST_Response|WP_Error|mixed $response
     * @param WP_REST_Server                  $server
     * @param WP_REST_Request                 $request
     * @return mixed
     */
    function hw_security_scrub_rest_response($response, $server, $request) {
        unset($server, $request);
        if (!($response instanceof WP_REST_Response)) {
            return $response;
        }
        $data = $response->get_data();
        $clean = hw_security_redact_payload($data);
        if ($clean !== $data) {
            $response->set_data($clean);
        }
        return $response;
    }
}
add_filter('rest_post_dispatch', 'hw_security_scrub_rest_response', 99, 3);

if (!function_exists('hw_security_redact_script_data')) {
    /**
     * Last-line defense if a localize payload ever includes a secret.
     *
     * @param list<string> $handles
     * @return list<string>
     */
    function hw_security_redact_script_data($handles) {
        global $wp_scripts;
        if (!($wp_scripts instanceof WP_Scripts) || !is_array($handles)) {
            return $handles;
        }
        foreach ($handles as $handle) {
            $data = $wp_scripts->get_data($handle, 'data');
            if (!is_string($data) || $data === '') {
                continue;
            }
            $redacted = $data;
            foreach (hw_security_secret_value_patterns() as $pattern) {
                $redacted = (string) preg_replace($pattern, '[redacted]', $redacted);
            }
            $redacted = (string) preg_replace(
                '/("(?:supabase(?:Url|Key|AnonKey|ServiceRoleKey)|service_role|api_secret|secret_key)"\s*:\s*)"[^"]*"/i',
                '$1""',
                $redacted
            );
            if ($redacted !== $data) {
                $wp_scripts->add_data($handle, 'data', $redacted);
            }
        }
        return $handles;
    }
}
add_filter('print_scripts_array', 'hw_security_redact_script_data', 99);

if (!function_exists('hw_security_lock_user_rest')) {
    /**
     * Stop anonymous user-directory scraping via /wp-json/wp/v2/users.
     *
     * @param array<string,mixed> $endpoints
     * @return array<string,mixed>
     */
    function hw_security_lock_user_rest($endpoints) {
        if (!is_array($endpoints) || current_user_can('list_users')) {
            return $endpoints;
        }
        unset($endpoints['/wp/v2/users']);
        foreach (array_keys($endpoints) as $route) {
            if (strpos((string) $route, '/wp/v2/users') === 0) {
                unset($endpoints[$route]);
            }
        }
        return $endpoints;
    }
}
add_filter('rest_endpoints', 'hw_security_lock_user_rest');

if (!function_exists('hw_security_block_author_enum')) {
    function hw_security_block_author_enum() {
        if (is_admin()) {
            return;
        }
        if (!isset($_GET['author'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
}
add_action('template_redirect', 'hw_security_block_author_enum', 0);

add_filter('xmlrpc_enabled', '__return_false');
add_filter('xmlrpc_methods', '__return_empty_array');
add_filter('wp_headers', static function ($headers) {
    if (is_array($headers)) {
        unset($headers['X-Pingback'], $headers['x-pingback']);
    }
    return $headers;
});

if (!function_exists('hw_security_send_headers')) {
    /**
     * @return void
     */
    function hw_security_send_headers() {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(self)');
        if (is_ssl()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}
add_action('send_headers', 'hw_security_send_headers', 10);

if (!function_exists('hw_security_disable_supabase_assets')) {
    function hw_security_disable_supabase_assets() {
        wp_dequeue_script('supabase');
        wp_dequeue_script('supabase-js');
        wp_deregister_script('supabase');
        wp_deregister_script('supabase-js');
    }
}
add_action('wp_enqueue_scripts', 'hw_security_disable_supabase_assets', 999);
add_action('admin_enqueue_scripts', 'hw_security_disable_supabase_assets', 999);
