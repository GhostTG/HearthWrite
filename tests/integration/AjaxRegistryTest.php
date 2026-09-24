<?php

/**
 * Locks the AJAX guard registry.
 *
 * The DriftCheck ajax_registry_coverage rule proves every action is described.
 * This proves the description is actually enforced: that the guard runs before
 * the handler, rejects unauthenticated and over-limit requests, and does not
 * interfere with actions that are not ours.
 */
final class AjaxRegistryTest extends HearthwriteTestCase {

    public function set_up() {
        parent::set_up();
        unset($_REQUEST['action'], $_POST['action'], $_GET['action']);
        remove_all_filters('hw_ajax_action_registry');
        hw_ajax_registry_flush_cache();
    }

    public function tear_down() {
        unset($_REQUEST['action'], $_POST['action'], $_GET['action']);
        remove_all_filters('hw_ajax_action_registry');
        hw_ajax_registry_flush_cache();
        parent::tear_down();
    }

    /**
     * Retune one action for the duration of a test.
     *
     * @param string $action
     * @param array<string,mixed> $descriptor
     */
    private function retune($action, array $descriptor) {
        add_filter('hw_ajax_action_registry', static function ($registry) use ($action, $descriptor) {
            $registry[$action] = $descriptor;
            return $registry;
        });
        hw_ajax_registry_flush_cache();
    }

    /**
     * Run the guard for an action and return the JSON error it sent, or null
     * when it let the request through.
     *
     * @param string $action
     * @return array<string,mixed>|null
     */
    private function run_guard($action) {
        $_REQUEST['action'] = $action;
        $_POST['action'] = $action;

        // The guard only arms itself during a real AJAX request, and rejects by
        // way of wp_send_json_error() -> wp_die(). Under wp_doing_ajax() that
        // picks _ajax_wp_die_handler, which exits the process outright, so swap
        // in a throwing handler the way WP_Ajax_UnitTestCase does.
        $throw = static function () {
            return static function ($message) {
                throw new WPDieException((string) $message);
            };
        };
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $throw);

        ob_start();
        try {
            hw_ajax_registry_guard();
            ob_end_clean();
            return null;
        } catch (WPDieException $e) {
            $body = (string) ob_get_clean();
            return json_decode($body, true);
        } finally {
            remove_filter('wp_die_ajax_handler', $throw);
            remove_filter('wp_doing_ajax', '__return_true');
        }
    }

    public function test_registry_is_not_empty_and_normalizes_defaults() {
        $registry = hw_ajax_action_registry();
        $this->assertGreaterThan(100, count($registry), 'registry lost entries');

        $descriptor = hw_ajax_descriptor('hw_toggle_interaction');
        $this->assertSame('guest', $descriptor['auth']);
        $this->assertTrue($descriptor['mutating']);
        $this->assertSame('hw_story_nonce', $descriptor['nonce']);
        $this->assertSame(60, $descriptor['window']);
    }

    public function test_unknown_action_has_no_descriptor() {
        $this->assertNull(hw_ajax_descriptor('woocommerce_do_something'));
        $this->assertNull(hw_ajax_descriptor(''));
    }

    public function test_every_descriptor_has_a_usable_limit() {
        foreach (array_keys(hw_ajax_action_registry()) as $action) {
            $descriptor = hw_ajax_descriptor($action);
            $this->assertGreaterThan(0, $descriptor['limit'], "{$action} has no limit");
            $this->assertGreaterThan(0, $descriptor['window'], "{$action} has no window");
            $this->assertMatchesRegularExpression(
                '/^(guest|login|cap:[a-z_]+)$/',
                $descriptor['auth'],
                "{$action} has an unparseable auth mode"
            );
        }
    }

    public function test_guard_ignores_actions_it_does_not_own() {
        $this->assertNull($this->run_guard('heartbeat'));
    }

    public function test_guard_allows_guest_actions_for_guests() {
        $this->become_guest('ajax_guest');
        $this->assertNull($this->run_guard('hw_toggle_interaction'));
    }

    public function test_guard_rejects_guests_on_login_only_actions() {
        $this->become_guest('ajax_guest');
        $response = $this->run_guard('hw_dm_send');

        $this->assertIsArray($response);
        $this->assertFalse($response['success']);
        $this->assertSame('login_required', $response['data']['code']);
    }

    public function test_guard_rejects_users_without_the_required_capability() {
        $subscriber = self::factory()->user->create(['role' => 'subscriber']);
        $this->become_user($subscriber);

        $response = $this->run_guard('hw_embers_dev_grant');

        $this->assertIsArray($response);
        $this->assertSame('forbidden', $response['data']['code']);
    }

    public function test_guard_allows_users_with_the_required_capability() {
        $admin = self::factory()->user->create(['role' => 'administrator']);
        $this->become_user($admin);

        $this->assertNull($this->run_guard('hw_embers_dev_grant'));
    }

    public function test_guard_enforces_the_rate_limit() {
        $this->become_guest('ajax_limited');

        $this->retune('hw_toggle_interaction', ['auth' => 'guest', 'limit' => 3, 'window' => 60]);

        $inside = [];
        for ($i = 0; $i < 3; $i++) {
            $inside[] = $this->run_guard('hw_toggle_interaction');
        }
        $response = $this->run_guard('hw_toggle_interaction');

        $this->assertSame([null, null, null], $inside, 'first three requests are inside the limit');
        $this->assertIsArray($response, 'fourth request must be rejected');
        $this->assertSame('rate_limited', $response['data']['code']);
        $this->assertSame(60, $response['data']['retry_after']);
    }

    public function test_rate_limit_buckets_are_per_reader() {
        $this->retune('hw_toggle_interaction', ['auth' => 'guest', 'limit' => 1, 'window' => 60]);

        $this->become_guest('reader_one');
        $allowed = $this->run_guard('hw_toggle_interaction');
        $blocked = $this->run_guard('hw_toggle_interaction');

        // A different reader starts with a fresh bucket.
        $this->become_guest('reader_two');
        $other_reader = $this->run_guard('hw_toggle_interaction');

        $this->assertNull($allowed, 'first request is inside the limit');
        $this->assertIsArray($blocked, 'second request exhausts reader_one');
        $this->assertSame('rate_limited', $blocked['data']['code']);
        $this->assertNull($other_reader, 'reader_two must not inherit reader_one bucket');
    }

    public function test_rate_limited_action_fires_an_observability_hook() {
        $this->become_guest('ajax_observed');
        $this->retune('hw_toggle_interaction', ['auth' => 'guest', 'limit' => 1, 'window' => 60]);

        $seen = [];
        add_action('hw_ajax_rate_limited', static function ($action) use (&$seen) {
            $seen[] = $action;
        });

        $this->run_guard('hw_toggle_interaction');
        $this->run_guard('hw_toggle_interaction');

        $this->assertSame(['hw_toggle_interaction'], $seen);
    }

    /**
     * The guard only works if admin-ajax fires admin_init before dispatching.
     * If a WordPress upgrade changes that, this catches it.
     */
    public function test_guard_is_hooked_to_admin_init_before_dispatch() {
        $this->assertSame(0, has_action('admin_init', 'hw_ajax_registry_guard'));

        $admin_ajax = ABSPATH . 'wp-admin/admin-ajax.php';
        $this->assertFileExists($admin_ajax);
        $src = (string) file_get_contents($admin_ajax);

        $admin_init_at = strpos($src, "do_action( 'admin_init' )");
        $dispatch_at = strpos($src, 'do_action( "wp_ajax_{$action}" )');

        $this->assertNotFalse($admin_init_at, 'admin-ajax.php no longer fires admin_init');
        $this->assertNotFalse($dispatch_at, 'admin-ajax.php dispatch call changed shape');
        $this->assertLessThan(
            $dispatch_at,
            $admin_init_at,
            'admin_init must fire before wp_ajax dispatch or the guard runs too late'
        );
    }

    /**
     * The nopriv hole: this action wrote story metrics for any visitor.
     */
    public function test_metrics_recalculation_is_no_longer_public() {
        $this->assertFalse(
            (bool) has_action('wp_ajax_nopriv_hw_recalculate_story_metrics'),
            'metrics recalculation must not be exposed to logged-out visitors'
        );
        $this->assertNotFalse(has_action('wp_ajax_hw_recalculate_story_metrics'));
        $this->assertSame('login', hw_ajax_descriptor('hw_recalculate_story_metrics')['auth']);
    }
}
