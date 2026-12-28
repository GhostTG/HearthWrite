<?php

/**
 * Locks the payment webhook receiver.
 *
 * A webhook endpoint is the one route in this codebase with no nonce, no cookie
 * and no capability check — the caller is a payment provider's servers. The
 * HMAC signature is the entire authentication, so every case where it could be
 * skipped, faked, or replayed is asserted here rather than reasoned about.
 *
 * The tests are written against the REST dispatcher rather than the helper
 * functions where possible, because the dangerous version of every bug is one
 * where the helper is correct and the route forgets to call it.
 */
final class PaymentWebhookTest extends HearthwriteTestCase {

    const SECRET = 'whsec_integration_test_secret';

    /** @var int */
    private $handled_count = 0;

    public function set_up() {
        parent::set_up();

        $this->handled_count = 0;
        remove_all_filters('hw_payment_webhook_secret');
        remove_all_filters('hw_payment_webhook_tolerance');
        remove_all_filters('hw_payment_webhook_event_stripe');

        // The route is registered on rest_api_init, which the REST server
        // fires when it initializes.
        rest_get_server();
    }

    public function tear_down() {
        remove_all_filters('hw_payment_webhook_secret');
        remove_all_filters('hw_payment_webhook_tolerance');
        remove_all_filters('hw_payment_webhook_event_stripe');
        parent::tear_down();
    }

    private function configure_secret($secret = self::SECRET) {
        add_filter('hw_payment_webhook_secret', static function () use ($secret) {
            return $secret;
        });
    }

    private function count_handler_invocations() {
        add_filter('hw_payment_webhook_event_stripe', function () {
            $this->handled_count++;
            return true;
        });
    }

    /**
     * @param array<string,mixed> $payload
     * @return string
     */
    private function body(array $payload = []) {
        return (string) wp_json_encode(array_merge([
            'id' => 'evt_test_1',
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_test_1']],
        ], $payload));
    }

    /**
     * @return string A valid Stripe-Signature header for the body.
     */
    private function sign($body, $secret = self::SECRET, $timestamp = 0) {
        $timestamp = $timestamp > 0 ? (int) $timestamp : time();
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    /**
     * @return array{0:int,1:mixed}
     */
    private function post($body, $signature, $provider = 'stripe') {
        $request = new WP_REST_Request('POST', '/hearthwrite/v1/payments/webhook/' . $provider);
        $request->set_param('provider', $provider);
        $request->set_body($body);
        $request->set_header('stripe_signature', $signature);

        $response = rest_get_server()->dispatch($request);
        return [$response->get_status(), $response->get_data()];
    }

    /* --------------------------------------------------------------------
       Fail closed
    -------------------------------------------------------------------- */

    public function test_the_route_is_registered() {
        $routes = rest_get_server()->get_routes();
        $matched = false;
        foreach (array_keys($routes) as $route) {
            if (strpos($route, 'payments/webhook') !== false) {
                $matched = true;
            }
        }
        $this->assertTrue($matched);
    }

    public function test_an_unconfigured_endpoint_refuses_rather_than_accepting() {
        $body = $this->body();

        [$status] = $this->post($body, $this->sign($body));

        // 503 and not 200: the provider must retry, because nothing handled the
        // event. Answering 200 while unconfigured silently discards payments.
        $this->assertSame(503, $status);
    }

    public function test_an_unknown_provider_is_a_404() {
        $this->configure_secret();
        $body = $this->body();

        [$status] = $this->post($body, $this->sign($body), 'paypal');

        $this->assertSame(404, $status);
    }

    public function test_a_provider_with_no_verifier_is_refused_not_trusted() {
        add_filter('hw_payment_webhook_providers', static function ($providers) {
            $providers['madeup'] = [
                'secret_constant' => 'HW_MADEUP_SECRET',
                'signature_header' => 'madeup_signature',
                'scheme' => 'not_implemented',
            ];
            return $providers;
        });

        $result = hw_payment_webhook_verify('madeup', 'anything', '{}');

        // "No verifier for this scheme" must never read as "nothing failed".
        $this->assertFalse($result['ok']);
        $this->assertSame('unsupported_scheme', $result['reason']);

        remove_all_filters('hw_payment_webhook_providers');
    }

    /* --------------------------------------------------------------------
       Signature verification
    -------------------------------------------------------------------- */

    public function test_a_valid_signature_verifies() {
        $body = $this->body();
        $result = hw_payment_webhook_verify_stripe_v1($this->sign($body), $body, self::SECRET, 300);

        $this->assertTrue($result['ok']);
    }

    public function test_a_signature_from_the_wrong_secret_is_rejected() {
        $body = $this->body();
        $result = hw_payment_webhook_verify_stripe_v1(
            $this->sign($body, 'whsec_attacker'),
            $body,
            self::SECRET,
            300
        );

        $this->assertFalse($result['ok']);
        $this->assertSame('signature_mismatch', $result['reason']);
    }

    public function test_a_body_altered_after_signing_is_rejected() {
        $body = $this->body();
        $signature = $this->sign($body);

        // One appended space. The HMAC covers the raw bytes, which is why the
        // route must verify get_body() and not a re-encoded parse.
        $result = hw_payment_webhook_verify_stripe_v1($signature, $body . ' ', self::SECRET, 300);

        $this->assertFalse($result['ok']);
        $this->assertSame('signature_mismatch', $result['reason']);
    }

    public function test_a_missing_signature_header_is_rejected() {
        $result = hw_payment_webhook_verify_stripe_v1('', $this->body(), self::SECRET, 300);

        $this->assertFalse($result['ok']);
        $this->assertSame('missing_signature', $result['reason']);
    }

    public function test_a_header_without_a_v1_component_is_rejected() {
        $result = hw_payment_webhook_verify_stripe_v1('t=' . time(), $this->body(), self::SECRET, 300);

        $this->assertFalse($result['ok']);
        $this->assertSame('missing_v1_signature', $result['reason']);
    }

    public function test_a_header_without_a_timestamp_is_rejected() {
        $result = hw_payment_webhook_verify_stripe_v1('v1=' . str_repeat('a', 64), $this->body(), self::SECRET, 300);

        $this->assertFalse($result['ok']);
        $this->assertSame('missing_timestamp', $result['reason']);
    }

    public function test_verification_fails_closed_with_no_secret() {
        $body = $this->body();

        // Even a signature that is correct for the empty string must not pass.
        $result = hw_payment_webhook_verify_stripe_v1($this->sign($body, ''), $body, '', 300);

        $this->assertFalse($result['ok']);
        $this->assertSame('secret_not_configured', $result['reason']);
    }

    public function test_a_second_v1_signature_is_accepted_for_secret_rotation() {
        $body = $this->body();
        $timestamp = time();
        $valid = hash_hmac('sha256', $timestamp . '.' . $body, self::SECRET);
        $header = 't=' . $timestamp . ',v1=' . str_repeat('0', 64) . ',v1=' . $valid;

        // Stripe sends one v1 per active secret during rotation. Checking only
        // the first would break every delivery for the length of a rotation.
        $result = hw_payment_webhook_verify_stripe_v1($header, $body, self::SECRET, 300);

        $this->assertTrue($result['ok']);
    }

    /* --------------------------------------------------------------------
       Timestamp tolerance
    -------------------------------------------------------------------- */

    public function test_a_stale_signature_is_rejected() {
        $body = $this->body();
        $old = time() - 4000;

        // The signature itself is perfectly valid. Without the tolerance, a
        // captured payload stays replayable forever.
        $result = hw_payment_webhook_verify_stripe_v1($this->sign($body, self::SECRET, $old), $body, self::SECRET, 300);

        $this->assertFalse($result['ok']);
        $this->assertSame('timestamp_outside_tolerance', $result['reason']);
    }

    public function test_a_future_dated_signature_is_rejected() {
        $body = $this->body();
        $ahead = time() + 4000;

        $result = hw_payment_webhook_verify_stripe_v1($this->sign($body, self::SECRET, $ahead), $body, self::SECRET, 300);

        $this->assertFalse($result['ok']);
        $this->assertSame('timestamp_outside_tolerance', $result['reason']);
    }

    public function test_a_signature_inside_the_tolerance_is_accepted() {
        $body = $this->body();
        $recent = time() - 120;

        $result = hw_payment_webhook_verify_stripe_v1($this->sign($body, self::SECRET, $recent), $body, self::SECRET, 300);

        $this->assertTrue($result['ok']);
    }

    /* --------------------------------------------------------------------
       Replay protection
    -------------------------------------------------------------------- */

    public function test_a_verified_event_dispatches_once_and_returns_200() {
        $this->configure_secret();
        $this->count_handler_invocations();
        $body = $this->body();

        [$status, $data] = $this->post($body, $this->sign($body));

        $this->assertSame(200, $status);
        $this->assertTrue($data['received']);
        $this->assertFalse($data['duplicate']);
        $this->assertSame(1, $this->handled_count);
    }

    public function test_redelivering_the_same_event_does_not_dispatch_again() {
        $this->configure_secret();
        $this->count_handler_invocations();
        $body = $this->body();

        $this->post($body, $this->sign($body));
        [$status, $data] = $this->post($body, $this->sign($body));

        // 200, not 409: providers retry non-2xx, so a duplicate answered with
        // an error puts the provider into a loop against a handled event.
        $this->assertSame(200, $status);
        $this->assertTrue($data['duplicate']);
        $this->assertSame(1, $this->handled_count, 'The handler must not run twice.');
    }

    public function test_a_freshly_signed_replay_of_an_old_event_still_does_not_dispatch() {
        $this->configure_secret();
        $this->count_handler_invocations();
        $body = $this->body();

        $this->post($body, $this->sign($body));

        // Re-signed with a current timestamp, so the tolerance check passes.
        // The event id is the defense that has to hold here.
        [$status, $data] = $this->post($body, $this->sign($body, self::SECRET, time()));

        $this->assertSame(200, $status);
        $this->assertTrue($data['duplicate']);
        $this->assertSame(1, $this->handled_count);
    }

    public function test_redeliveries_are_counted_on_the_stored_event() {
        global $wpdb;

        $this->configure_secret();
        $this->count_handler_invocations();
        $body = $this->body();

        $this->post($body, $this->sign($body));
        $this->post($body, $this->sign($body));
        $this->post($body, $this->sign($body));

        $attempts = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT attempts FROM ' . hw_payment_events_table() . ' WHERE event_id = %s',
            'evt_test_1'
        ));

        // A provider hammering one event should be visible, not silent.
        $this->assertSame(3, $attempts);
    }

    public function test_a_distinct_event_id_dispatches_separately() {
        $this->configure_secret();
        $this->count_handler_invocations();

        $first = $this->body(['id' => 'evt_test_a']);
        $second = $this->body(['id' => 'evt_test_b']);

        $this->post($first, $this->sign($first));
        $this->post($second, $this->sign($second));

        $this->assertSame(2, $this->handled_count);
    }

    public function test_an_event_with_no_id_is_refused_because_replay_cannot_be_prevented() {
        $this->configure_secret();
        $this->count_handler_invocations();

        $body = (string) wp_json_encode(['type' => 'checkout.session.completed']);
        [$status, $data] = $this->post($body, $this->sign($body));

        $this->assertSame(400, $status);
        $this->assertSame('missing_event_id', $data['error']);
        $this->assertSame(0, $this->handled_count);
    }

    /* --------------------------------------------------------------------
       Malformed input
    -------------------------------------------------------------------- */

    public function test_a_forged_request_is_rejected_without_dispatching() {
        $this->configure_secret();
        $this->count_handler_invocations();
        $body = $this->body();

        [$status, $data] = $this->post($body, $this->sign($body, 'whsec_attacker'));

        $this->assertSame(400, $status);
        $this->assertSame('invalid_signature', $data['error']);
        $this->assertSame(0, $this->handled_count);
    }

    public function test_the_rejection_reason_is_not_disclosed_to_the_caller() {
        $this->configure_secret();
        $body = $this->body();

        [, $stale] = $this->post($body, $this->sign($body, self::SECRET, time() - 5000));
        [, $forged] = $this->post($body, $this->sign($body, 'whsec_attacker'));

        // Telling an unauthenticated caller which check it failed hands it a
        // tuning signal. Both answer identically; the reason is logged.
        $this->assertSame($stale['error'], $forged['error']);
    }

    public function test_a_verified_but_unparseable_body_is_rejected() {
        $this->configure_secret();
        $body = 'this is not json';

        [$status, $data] = $this->post($body, $this->sign($body));

        $this->assertSame(400, $status);
        $this->assertSame('invalid_payload', $data['error']);
    }

    public function test_an_empty_body_is_rejected() {
        $this->configure_secret();

        [$status, $data] = $this->post('', $this->sign(''));

        $this->assertSame(400, $status);
        $this->assertSame('empty_body', $data['error']);
    }

    public function test_an_oversized_body_is_rejected_before_verification() {
        $this->configure_secret();
        $body = (string) wp_json_encode([
            'id' => 'evt_big',
            'type' => 'x',
            'padding' => str_repeat('a', HW_PAYMENT_WEBHOOK_MAX_BYTES + 100),
        ]);

        [$status, $data] = $this->post($body, $this->sign($body));

        $this->assertSame(413, $status);
        $this->assertSame('body_too_large', $data['error']);
    }

    /* --------------------------------------------------------------------
       Audit trail
    -------------------------------------------------------------------- */

    public function test_an_event_no_handler_claims_is_recorded_as_ignored() {
        global $wpdb;

        $this->configure_secret();
        $body = $this->body(['id' => 'evt_unclaimed']);

        [$status, $data] = $this->post($body, $this->sign($body));

        $this->assertSame(200, $status);
        $this->assertFalse($data['handled']);

        // 'ignored' rather than 'processed': an unimplemented event type must
        // not be indistinguishable from a handled one in the audit trail.
        $this->assertSame(
            'ignored',
            $wpdb->get_var($wpdb->prepare(
                'SELECT status FROM ' . hw_payment_events_table() . ' WHERE event_id = %s',
                'evt_unclaimed'
            ))
        );
    }

    public function test_a_handled_event_is_recorded_as_processed_with_its_type() {
        global $wpdb;

        $this->configure_secret();
        $this->count_handler_invocations();
        $body = $this->body(['id' => 'evt_claimed', 'type' => 'invoice.paid']);

        $this->post($body, $this->sign($body));

        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT status, event_type, payload_hash FROM ' . hw_payment_events_table() . ' WHERE event_id = %s',
            'evt_claimed'
        ), ARRAY_A);

        $this->assertSame('processed', $row['status']);
        $this->assertSame('invoice.paid', $row['event_type']);
        $this->assertSame(hash('sha256', $body), $row['payload_hash']);
    }

    public function test_a_rejected_request_leaves_no_event_row() {
        global $wpdb;

        $this->configure_secret();
        $body = $this->body(['id' => 'evt_forged']);

        $this->post($body, $this->sign($body, 'whsec_attacker'));

        // Claiming an event id before verifying would let an attacker who
        // knows an id block the real delivery of it.
        $this->assertSame(
            0,
            (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM ' . hw_payment_events_table() . ' WHERE event_id = %s',
                'evt_forged'
            ))
        );
    }

    /* --------------------------------------------------------------------
       Fulfillment (Stripe checkout → Embers / subscriptions)
    -------------------------------------------------------------------- */

    public function test_checkout_session_completed_credits_ember_pack() {
        if (!function_exists('hw_embers_credit_purchase') || !function_exists('hw_embers_balance')) {
            $this->markTestSkipped('Embers module unavailable');
        }
        if (!function_exists('hw_stripe_payment_webhook_event')) {
            $this->markTestSkipped('Stripe fulfillment unavailable');
        }

        $this->configure_secret();
        add_filter('hw_payment_webhook_event_stripe', 'hw_stripe_payment_webhook_event', 10, 3);
        $user_id = self::factory()->user->create();
        $before = (int) hw_embers_balance($user_id);

        $body = $this->body([
            'id' => 'evt_ember_pack_1',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_ember_1',
                    'mode' => 'payment',
                    'payment_status' => 'paid',
                    'metadata' => [
                        'hw_kind' => 'ember_pack',
                        'user_id' => (string) $user_id,
                        'pack_id' => 'ember_100',
                        'ember_amount' => '100',
                    ],
                ],
            ],
        ]);

        [$status, $data] = $this->post($body, $this->sign($body));

        $this->assertSame(200, $status);
        $this->assertTrue($data['handled']);
        $this->assertSame($before + 100, (int) hw_embers_balance($user_id));

        // Replay must not double-credit.
        [$status2] = $this->post($body, $this->sign($body));
        $this->assertSame(200, $status2);
        $this->assertSame($before + 100, (int) hw_embers_balance($user_id));
    }

    public function test_checkout_session_completed_activates_premium_subscription() {
        if (!function_exists('hw_subscription_upsert') || !function_exists('hw_user_has_reader_premium')) {
            $this->markTestSkipped('Subscription helpers unavailable');
        }
        if (!function_exists('hw_stripe_payment_webhook_event')) {
            $this->markTestSkipped('Stripe fulfillment unavailable');
        }

        $this->configure_secret();
        add_filter('hw_payment_webhook_event_stripe', 'hw_stripe_payment_webhook_event', 10, 3);
        $user_id = self::factory()->user->create();
        $this->assertFalse(hw_user_has_reader_premium($user_id));

        $body = $this->body([
            'id' => 'evt_sub_1',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_sub_1',
                    'mode' => 'subscription',
                    'payment_status' => 'paid',
                    'customer' => 'cus_test_1',
                    'subscription' => 'sub_test_1',
                    'metadata' => [
                        'hw_kind' => 'premium_subscription',
                        'user_id' => (string) $user_id,
                        'plan_slug' => 'reader_premium',
                    ],
                ],
            ],
        ]);

        [$status, $data] = $this->post($body, $this->sign($body));

        $this->assertSame(200, $status);
        $this->assertTrue($data['handled']);
        $this->assertTrue(hw_user_has_reader_premium($user_id));
    }
}
