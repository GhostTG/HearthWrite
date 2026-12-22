<?php
/**
 * Payment webhook receiver: signature verification and replay protection.
 *
 * ## Why this exists before there is a payment processor
 *
 * A webhook endpoint is a public URL that moves money. It has no nonce, no
 * cookie and no capability check, because the caller is Stripe's servers rather
 * than a browser — the HMAC signature *is* the authentication. Every other
 * safeguard in this codebase is irrelevant at that endpoint.
 *
 * So the receiver is built first, and built to fail closed. When the Stripe
 * integration is finally wired, the person wiring it adds an event handler and
 * inherits verification, replay protection and an audit trail. The alternative
 * — writing the endpoint at the same time as the integration, under deadline —
 * is how unverified webhooks ship.
 *
 * ## The two attacks
 *
 * **Forgery.** Anyone can POST to the URL. Without a signature check, a
 * handcrafted `checkout.session.completed` grants a paid chapter for free. So
 * the body is verified byte-for-byte against an HMAC before it is parsed, and a
 * missing secret is a hard refusal rather than a skipped check.
 *
 * **Replay.** A signature stays valid forever, so a legitimately captured
 * payload can be re-sent to grant the same entitlement or credit the same
 * balance repeatedly. Two independent defenses:
 *
 *   1. A timestamp tolerance, so an old capture is rejected outright.
 *   2. `hw_payment_events.event_id` under a UNIQUE key, claimed *before*
 *      dispatch. The insert is the lock: whoever wins it processes the event,
 *      and everyone else gets a 200 and does nothing. Providers retry on
 *      non-2xx, so a duplicate must answer 200 — a 409 would put the provider
 *      into a retry loop against an event that was already handled.
 *
 * @see docs/monetization-system.md
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('HW_PAYMENT_EVENTS_DB_VERSION')) {
    define('HW_PAYMENT_EVENTS_DB_VERSION', '1.0.0');
}

if (!defined('HW_PAYMENT_WEBHOOK_TOLERANCE')) {
    /**
     * Seconds a signed timestamp may differ from now. Stripe's own
     * recommendation is 300; wider defeats the point, narrower breaks on
     * ordinary clock skew.
     */
    define('HW_PAYMENT_WEBHOOK_TOLERANCE', 300);
}

if (!defined('HW_PAYMENT_WEBHOOK_MAX_BYTES')) {
    /** Refuse oversized bodies before spending CPU on HMAC and JSON. */
    define('HW_PAYMENT_WEBHOOK_MAX_BYTES', 1048576);
}

if (!function_exists('hw_payment_events_table')) {
    function hw_payment_events_table() {
        return hw_monetization_table('hw_payment_events');
    }
}

if (!function_exists('hw_payment_events_install')) {
    function hw_payment_events_install() {
        if (get_option('hw_payment_events_db_v') === HW_PAYMENT_EVENTS_DB_VERSION) {
            return;
        }

        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = hw_payment_events_table();
        $charset = $wpdb->get_charset_collate();

        // uniq_provider_event is the replay lock, not a tidiness constraint.
        // payload_hash is kept instead of the payload: enough to prove two
        // deliveries of one event id carried the same bytes, without storing
        // customer data we have no reason to retain.
        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            provider VARCHAR(32) NOT NULL,
            event_id VARCHAR(191) NOT NULL,
            event_type VARCHAR(64) NOT NULL DEFAULT '',
            payload_hash CHAR(64) NOT NULL DEFAULT '',
            status VARCHAR(24) NOT NULL DEFAULT 'received',
            attempts INT UNSIGNED NOT NULL DEFAULT 1,
            error TEXT NULL,
            received_at DATETIME NOT NULL,
            processed_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_provider_event (provider, event_id),
            KEY idx_status (status, received_at),
            KEY idx_type (provider, event_type)
        ) {$charset};");

        update_option('hw_payment_events_db_v', HW_PAYMENT_EVENTS_DB_VERSION, false);
    }
}
// Installed via hw_schema_installers(); see HearthWriteSchema.php.

if (!function_exists('hw_payment_webhook_providers')) {
    /**
     * Providers this endpoint will accept, and where each keeps its secret.
     *
     * A provider absent from here is a 404. New providers are added
     * deliberately rather than by guessing a URL.
     *
     * @return array<string,array{secret_constant:string,signature_header:string,scheme:string}>
     */
    function hw_payment_webhook_providers() {
        $providers = [
            'stripe' => [
                'secret_constant' => 'HW_STRIPE_WEBHOOK_SECRET',
                'signature_header' => 'stripe_signature',
                'scheme' => 'stripe_v1',
            ],
        ];

        /**
         * @param array<string,array{secret_constant:string,signature_header:string,scheme:string}> $providers
         */
        return (array) apply_filters('hw_payment_webhook_providers', $providers);
    }
}

if (!function_exists('hw_payment_webhook_secret')) {
    /**
     * @param string $provider
     * @return string '' when unconfigured.
     */
    function hw_payment_webhook_secret($provider) {
        $providers = hw_payment_webhook_providers();
        $provider = sanitize_key((string) $provider);
        if (!isset($providers[$provider])) {
            return '';
        }

        $constant = (string) $providers[$provider]['secret_constant'];
        $secret = defined($constant) ? (string) constant($constant) : '';

        /**
         * Filterable so tests can supply a secret without defining a constant.
         * Never read from an option: a database-stored webhook secret is
         * readable by anything with SQL access and editable from wp-admin.
         *
         * @param string $secret
         * @param string $provider
         */
        return (string) apply_filters('hw_payment_webhook_secret', $secret, $provider);
    }
}

if (!function_exists('hw_payment_webhook_verify_stripe_v1')) {
    /**
     * Verify a `Stripe-Signature` header against the raw body.
     *
     * Header shape: `t=<unix>,v1=<hex>[,v1=<hex>...]`. The signed payload is
     * `<t>.<raw body>`, HMAC-SHA256 under the endpoint secret.
     *
     * Three details that are easy to get wrong and each fatal:
     *
     *   - The HMAC covers the **raw bytes**. Re-encoding parsed JSON changes
     *     key order and whitespace and never matches.
     *   - Multiple `v1` values appear during secret rotation, so all must be
     *     tried, not just the first.
     *   - `hash_equals()`, not `===`. String comparison short-circuits on the
     *     first differing byte, which leaks the signature one byte at a time.
     *
     * @param string $header
     * @param string $body
     * @param string $secret
     * @param int    $tolerance
     * @param int    $now
     * @return array{ok:bool,reason:string}
     */
    function hw_payment_webhook_verify_stripe_v1($header, $body, $secret, $tolerance, $now = 0) {
        $header = (string) $header;
        $secret = (string) $secret;
        $tolerance = max(1, (int) $tolerance);
        $now = $now > 0 ? (int) $now : time();

        if ($header === '') {
            return ['ok' => false, 'reason' => 'missing_signature'];
        }
        if ($secret === '') {
            return ['ok' => false, 'reason' => 'secret_not_configured'];
        }

        $timestamp = 0;
        $timestamp_seen = false;
        $signatures = [];

        foreach (explode(',', $header) as $piece) {
            $pair = explode('=', trim($piece), 2);
            if (count($pair) !== 2) {
                continue;
            }
            [$name, $value] = $pair;
            $name = trim($name);
            $value = trim($value);

            if ($name === 't' && ctype_digit($value)) {
                if ($timestamp_seen) {
                    return ['ok' => false, 'reason' => 'duplicate_timestamp'];
                }
                $timestamp_seen = true;
                $timestamp = (int) $value;
            } elseif ($name === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        if ($timestamp <= 0) {
            return ['ok' => false, 'reason' => 'missing_timestamp'];
        }
        if (empty($signatures)) {
            return ['ok' => false, 'reason' => 'missing_v1_signature'];
        }
        if (abs($now - $timestamp) > $tolerance) {
            // Rejected in both directions: a stale capture and a future-dated
            // timestamp are equally untrustworthy.
            return ['ok' => false, 'reason' => 'timestamp_outside_tolerance'];
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);

        foreach ($signatures as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return ['ok' => true, 'reason' => ''];
            }
        }

        return ['ok' => false, 'reason' => 'signature_mismatch'];
    }
}

if (!function_exists('hw_payment_webhook_verify')) {
    /**
     * @param string $provider
     * @param string $header
     * @param string $body
     * @return array{ok:bool,reason:string}
     */
    function hw_payment_webhook_verify($provider, $header, $body) {
        $providers = hw_payment_webhook_providers();
        $provider = sanitize_key((string) $provider);
        if (!isset($providers[$provider])) {
            return ['ok' => false, 'reason' => 'unknown_provider'];
        }

        $scheme = (string) $providers[$provider]['scheme'];
        $secret = hw_payment_webhook_secret($provider);
        $tolerance = (int) apply_filters('hw_payment_webhook_tolerance', HW_PAYMENT_WEBHOOK_TOLERANCE, $provider);

        if ($scheme === 'stripe_v1') {
            return hw_payment_webhook_verify_stripe_v1($header, $body, $secret, $tolerance);
        }

        // An unimplemented scheme must never be treated as verified. A provider
        // added to the registry without a verifier here is refused, not waved
        // through, because "no verifier" would otherwise read as "no failure".
        return ['ok' => false, 'reason' => 'unsupported_scheme'];
    }
}

if (!function_exists('hw_payment_event_claim')) {
    /**
     * Claim an event id for processing, exactly once.
     *
     * The INSERT is the lock. A duplicate key means another delivery already
     * owns this event, so the caller must not dispatch. `attempts` is bumped on
     * the existing row so a provider retrying against a stuck event is visible
     * in the audit trail rather than silent.
     *
     * @param string $provider
     * @param string $event_id
     * @param string $event_type
     * @param string $payload_hash
     * @return array{claimed:bool,row_id:int,status:string}
     */
    function hw_payment_event_claim($provider, $event_id, $event_type, $payload_hash) {
        global $wpdb;

        $provider = sanitize_key((string) $provider);
        $event_id = sanitize_text_field((string) $event_id);
        $event_type = sanitize_text_field((string) $event_type);
        $payload_hash = preg_replace('/[^a-f0-9]/', '', strtolower((string) $payload_hash));

        $table = hw_payment_events_table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return ['claimed' => false, 'row_id' => 0, 'status' => 'missing_table'];
        }
        if ($provider === '' || $event_id === '') {
            return ['claimed' => false, 'row_id' => 0, 'status' => 'invalid'];
        }

        $suppressed = $wpdb->suppress_errors(true);
        $inserted = $wpdb->insert(
            $table,
            [
                'provider' => $provider,
                'event_id' => $event_id,
                'event_type' => substr($event_type, 0, 64),
                'payload_hash' => (string) $payload_hash,
                'status' => 'received',
                'attempts' => 1,
                'received_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%s', '%s', '%d', '%s']
        );
        $wpdb->suppress_errors($suppressed);

        if ($inserted) {
            return ['claimed' => true, 'row_id' => (int) $wpdb->insert_id, 'status' => 'received'];
        }

        $existing = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, status FROM %i WHERE provider = %s AND event_id = %s LIMIT 1",
                $table,
                $provider,
                $event_id
            ),
            ARRAY_A
        );

        if (empty($existing)) {
            return ['claimed' => false, 'row_id' => 0, 'status' => 'insert_failed'];
        }

        // Allow Stripe retries to re-claim events that previously failed due to a transient error.
        if (($existing['status'] ?? '') === 'failed') {
            $reclaimed = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET status = 'received', attempts = attempts + 1, error_note = NULL WHERE id = %d AND status = 'failed'",
                $table,
                (int) $existing['id']
            ));
            if ($reclaimed === 1) {
                return [
                    'claimed' => true,
                    'row_id' => (int) $existing['id'],
                    'status' => 'received',
                ];
            }
        }

        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET attempts = attempts + 1 WHERE id = %d",
            $table,
            (int) $existing['id']
        ));

        return [
            'claimed' => false,
            'row_id' => (int) $existing['id'],
            'status' => (string) $existing['status'],
        ];
    }
}

if (!function_exists('hw_payment_event_finish')) {
    /**
     * @param int    $row_id
     * @param string $status 'processed', 'ignored' or 'failed'.
     * @param string $error
     */
    function hw_payment_event_finish($row_id, $status, $error = '') {
        global $wpdb;

        $row_id = (int) $row_id;
        if ($row_id <= 0) {
            return;
        }

        $wpdb->update(
            hw_payment_events_table(),
            [
                'status' => sanitize_key((string) $status),
                'error' => $error !== '' ? substr((string) $error, 0, 1000) : null,
                'processed_at' => current_time('mysql'),
            ],
            ['id' => $row_id],
            ['%s', '%s', '%s'],
            ['%d']
        );
    }
}

if (!function_exists('hw_payment_webhook_route')) {
    function hw_payment_webhook_route() {
        register_rest_route(
            'hearthwrite/v1',
            '/payments/webhook/(?P<provider>[a-z][a-z0-9_]{0,31})',
            [
                'methods' => 'POST',
                'callback' => 'hw_payment_webhook_handle',
                // Necessarily public: the caller is a payment provider's
                // servers, with no cookie or nonce to present. The HMAC
                // signature check inside the callback is the authentication,
                // and it refuses everything when no secret is configured.
                'permission_callback' => '__return_true',
                'args' => [
                    'provider' => [
                        'required' => true,
                        'sanitize_callback' => 'sanitize_key',
                    ],
                ],
            ]
        );
    }
}
add_action('rest_api_init', 'hw_payment_webhook_route');

if (!function_exists('hw_payment_webhook_handle')) {
    /**
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    function hw_payment_webhook_handle($request) {
        $provider = sanitize_key((string) $request->get_param('provider'));
        $providers = hw_payment_webhook_providers();

        if (!isset($providers[$provider])) {
            return new WP_REST_Response(['error' => 'unknown_provider'], 404);
        }

        // 503 rather than 200: an unconfigured endpoint has not handled the
        // event, and saying otherwise would let the provider drop it. The
        // provider retries a 503, so events survive until the secret is set.
        if (hw_payment_webhook_secret($provider) === '') {
            return new WP_REST_Response(['error' => 'webhook_not_configured'], 503);
        }

        // Raw bytes. get_body() is deliberate — get_json_params() would
        // re-encode and never match the HMAC.
        $body = (string) $request->get_body();
        if ($body === '') {
            return new WP_REST_Response(['error' => 'empty_body'], 400);
        }
        if (strlen($body) > HW_PAYMENT_WEBHOOK_MAX_BYTES) {
            return new WP_REST_Response(['error' => 'body_too_large'], 413);
        }

        $header = (string) $request->get_header($providers[$provider]['signature_header']);
        $verified = hw_payment_webhook_verify($provider, $header, $body);

        if (empty($verified['ok'])) {
            do_action('hw_payment_webhook_rejected', $provider, (string) $verified['reason']);

            // The reason is logged, not returned. Telling an unauthenticated
            // caller whether it failed on the timestamp or the digest hands it
            // a tuning signal.
            //
            // 'warning', not 'error': a rejected webhook is usually a probe or
            // a clock skew, but a burst of them is worth seeing.
            hw_log('warning', 'webhook', 'Webhook rejected', [
                'provider' => (string) $provider,
                'reason' => (string) $verified['reason'],
            ]);

            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf('[HW webhook] %s rejected: %s', $provider, (string) $verified['reason']));
            }

            return new WP_REST_Response(['error' => 'invalid_signature'], 400);
        }

        $payload = json_decode($body, true);
        if (!is_array($payload)) {
            return new WP_REST_Response(['error' => 'invalid_payload'], 400);
        }

        $event_id = sanitize_text_field((string) ($payload['id'] ?? ''));
        $event_type = sanitize_text_field((string) ($payload['type'] ?? ''));

        // No event id means no replay protection is possible, so the event
        // cannot be processed safely at all.
        if ($event_id === '') {
            return new WP_REST_Response(['error' => 'missing_event_id'], 400);
        }

        $claim = hw_payment_event_claim($provider, $event_id, $event_type, hash('sha256', $body));

        if (empty($claim['claimed'])) {
            if ($claim['status'] === 'missing_table' || $claim['status'] === 'insert_failed') {
                // Cannot guarantee once-only delivery, so refuse rather than
                // risk processing twice. The provider will retry.
                return new WP_REST_Response(['error' => 'event_store_unavailable'], 503);
            }

            // Already claimed. 200 so the provider stops retrying an event that
            // has been dealt with.
            return new WP_REST_Response([
                'received' => true,
                'duplicate' => true,
                'status' => (string) $claim['status'],
            ], 200);
        }

        /**
         * Dispatch point for provider events. Handlers run exactly once per
         * event id, and return true when they act on the event.
         *
         * A filter rather than an action so "did anything handle this" is a
         * return value instead of by-reference bookkeeping at every handler.
         *
         * @param bool                $handled
         * @param array<string,mixed> $payload
         * @param string              $event_type
         */
        $dispatch = apply_filters(
            'hw_payment_webhook_event_' . $provider,
            false,
            $payload,
            $event_type
        );

        if (is_wp_error($dispatch)) {
            hw_payment_event_finish((int) $claim['row_id'], 'failed', $dispatch->get_error_message());
            return new WP_REST_Response([
                'received' => false,
                'error' => 'handler_failed',
            ], 500);
        }

        $handled = (bool) $dispatch;

        // 'ignored' is an honest terminal state: verified, recorded, and no
        // handler claimed it. Recording it as 'processed' would make an
        // unimplemented event type indistinguishable from a handled one.
        hw_payment_event_finish((int) $claim['row_id'], $handled ? 'processed' : 'ignored');

        return new WP_REST_Response([
            'received' => true,
            'duplicate' => false,
            'handled' => $handled,
        ], 200);
    }
}
