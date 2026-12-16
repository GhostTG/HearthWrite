<?php
/**
 * Opt-in REST aliases for AJAX registry actions.
 * Loaded by HearthWriteCoreSystems.php after HearthWriteAjaxRegistry.php.
 *
 * Admin-ajax stays the primary write surface. Actions marked `'rest' => true`
 * in the registry also become:
 *
 *   POST/GET /wp-json/hearthwrite/v1/ajax/{action}
 *
 * The same handler runs. Auth and rate limits share the AJAX guard's buckets
 * so dual-stack traffic cannot raise the ceiling by switching transports.
 * Handlers keep check_ajax_referer: the bridge seeds `nonce` from the body, or
 * mints one when cookie REST auth already proved the session.
 */
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_AJAX_REST_NAMESPACE')) {
    define('HW_AJAX_REST_NAMESPACE', 'hearthwrite/v1');
}

if (!class_exists('HwAjaxRestCaptureException', false)) {
    /** Stops wp_die after JSON has been captured for a REST response. */
    class HwAjaxRestCaptureException extends Exception {}
}

if (!function_exists('hw_ajax_rest_register_routes')) {
    function hw_ajax_rest_register_routes() {
        foreach (hw_ajax_action_registry() as $action => $raw) {
            if (empty($raw['rest'])) {
                continue;
            }

            $descriptor = hw_ajax_descriptor($action);
            if ($descriptor === null) {
                continue;
            }

            $methods = $descriptor['mutating'] ? ['POST'] : ['GET', 'POST'];

            register_rest_route(HW_AJAX_REST_NAMESPACE, '/ajax/' . $action, [
                'methods' => $methods,
                'callback' => 'hw_ajax_rest_dispatch',
                'permission_callback' => static function () use ($descriptor) {
                    return hw_ajax_rest_permission($descriptor);
                },
            ]);
        }
    }
}
add_action('rest_api_init', 'hw_ajax_rest_register_routes');

if (!function_exists('hw_ajax_rest_permission')) {
    /**
     * @param array{mutating:bool,auth:string,nonce:string,limit:int,window:int,rest:bool} $descriptor
     * @return true|WP_Error
     */
    function hw_ajax_rest_permission(array $descriptor) {
        $auth = $descriptor['auth'];
        if ($auth === 'guest') {
            return true;
        }

        if (!is_user_logged_in()) {
            return new WP_Error(
                'login_required',
                __('Please log in to continue.', 'default'),
                ['status' => 401]
            );
        }

        if (strpos($auth, 'cap:') === 0) {
            $capability = substr($auth, 4);
            if ($capability !== '' && !current_user_can($capability)) {
                return new WP_Error(
                    'forbidden',
                    __('You do not have permission to do that.', 'default'),
                    ['status' => 403]
                );
            }
        }

        return true;
    }
}

if (!function_exists('hw_ajax_rest_dispatch')) {
    /**
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    function hw_ajax_rest_dispatch(WP_REST_Request $request) {
        $action = '';
        $route = (string) $request->get_route();
        if (preg_match('#/ajax/(hw_[a-z0-9_]+)$#', $route, $m)) {
            $action = $m[1];
        }

        $descriptor = hw_ajax_descriptor($action);
        $registry = hw_ajax_action_registry();
        if ($descriptor === null || empty($registry[$action]['rest'])) {
            return new WP_Error('rest_no_route', 'Action is not REST-exposed.', ['status' => 404]);
        }

        $limited = hw_ajax_rest_check_limit($action, $descriptor);
        if (is_wp_error($limited)) {
            return $limited;
        }

        $params = $request->get_params();
        if (!is_array($params)) {
            $params = [];
        }
        $params['action'] = $action;
        if (empty($params['nonce'])) {
            $params['nonce'] = wp_create_nonce($descriptor['nonce']);
        }

        return hw_ajax_rest_invoke_handler($action, $params, $descriptor);
    }
}

if (!function_exists('hw_ajax_rest_check_limit')) {
    /**
     * @param string $action
     * @param array{mutating:bool,auth:string,nonce:string,limit:int,window:int,rest:bool} $descriptor
     * @return true|WP_Error
     */
    function hw_ajax_rest_check_limit($action, array $descriptor) {
        if (!function_exists('hw_rate_limit_allow')) {
            return true;
        }

        $bucket = 'reg_' . $action;
        if (hw_rate_limit_allow($bucket, $descriptor['limit'], $descriptor['window'])) {
            return true;
        }

        do_action('hw_ajax_rate_limited', $action, $descriptor);

        return new WP_Error(
            'rate_limited',
            __('Slow down; try again shortly.', 'default'),
            [
                'status' => 429,
                'retry_after' => $descriptor['window'],
            ]
        );
    }
}

if (!function_exists('hw_ajax_rest_invoke_handler')) {
    /**
     * @param string              $action
     * @param array<string,mixed> $params
     * @param array{mutating:bool,auth:string,nonce:string,limit:int,window:int,rest:bool} $descriptor
     * @return WP_REST_Response|WP_Error
     */
    function hw_ajax_rest_invoke_handler($action, array $params, array $descriptor) {
        $hook = is_user_logged_in() ? 'wp_ajax_' . $action : 'wp_ajax_nopriv_' . $action;
        if (empty($GLOBALS['wp_filter'][$hook])) {
            $alt = is_user_logged_in() ? 'wp_ajax_nopriv_' . $action : 'wp_ajax_' . $action;
            $hook = !empty($GLOBALS['wp_filter'][$alt]) ? $alt : $hook;
        }
        if (empty($GLOBALS['wp_filter'][$hook])) {
            return new WP_Error('handler_missing', 'No AJAX handler is registered for this action.', ['status' => 500]);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- saving superglobal before REST-to-AJAX bridge dispatch; target handler verifies nonce.
        $backup_post = $_POST;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- saving superglobal before REST-to-AJAX bridge dispatch; target handler verifies nonce.
        $backup_request = $_REQUEST;

        foreach ($params as $key => $value) {
            if (!is_scalar($value) && $value !== null) {
                $value = wp_json_encode($value);
            }
            $str = $value === null ? '' : (string) $value;
            $_POST[$key] = $str;
            $_REQUEST[$key] = $str;
        }

        $captured = null;
        $die_filter = static function () use (&$captured) {
            return static function ($message, $title, $args) use (&$captured) {
                $status = isset($args['response']) ? (int) $args['response'] : 200;
                $buf = ob_get_contents();
                if (is_string($buf) && $buf !== '') {
                    $decoded = json_decode($buf, true);
                    $captured = [
                        'response' => is_array($decoded) ? $decoded : $buf,
                        'status' => $status,
                    ];
                } else {
                    $captured = ['response' => $message, 'status' => $status];
                }
                throw new HwAjaxRestCaptureException();
            };
        };

        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $die_filter);
        add_filter('wp_die_handler', $die_filter);

        ob_start();
        try {
            do_action($hook);
            $buf = ob_get_clean();
            if ($captured === null && is_string($buf) && $buf !== '') {
                $decoded = json_decode($buf, true);
                $captured = [
                    'response' => is_array($decoded) ? $decoded : $buf,
                    'status' => 200,
                ];
            }
        } catch (HwAjaxRestCaptureException $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
        } catch (Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            $_POST = $backup_post;
            $_REQUEST = $backup_request;
            remove_filter('wp_doing_ajax', '__return_true');
            remove_filter('wp_die_ajax_handler', $die_filter);
            remove_filter('wp_die_handler', $die_filter);
            return new WP_Error('handler_failed', $e->getMessage(), ['status' => 500]);
        }

        $_POST = $backup_post;
        $_REQUEST = $backup_request;
        remove_filter('wp_doing_ajax', '__return_true');
        remove_filter('wp_die_ajax_handler', $die_filter);
        remove_filter('wp_die_handler', $die_filter);

        if ($captured === null) {
            return new WP_Error('empty_handler', 'Handler produced no JSON response.', ['status' => 500]);
        }

        $payload = $captured['response'];
        $status = (int) $captured['status'];

        if (is_array($payload) && array_key_exists('success', $payload) && $payload['success'] === false) {
            $data = $payload['data'] ?? [];
            $code = is_array($data) && isset($data['code']) ? (string) $data['code'] : 'ajax_error';
            $message = is_array($data) && isset($data['message'])
                ? (string) $data['message']
                : __('Request failed.', 'default');
            return new WP_Error($code, $message, [
                'status' => $status >= 400 ? $status : 400,
                'data' => $data,
            ]);
        }

        return new WP_REST_Response($payload, $status > 0 ? $status : 200);
    }
}
