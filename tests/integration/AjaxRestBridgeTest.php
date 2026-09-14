<?php

/**
 * Locks the opt-in REST bridge for AJAX registry actions.
 *
 * Admin-ajax stays registered. Actions marked rest=>true also answer at
 * /hearthwrite/v1/ajax/{action}, share the registry rate-limit bucket, and
 * run the same handler.
 */
final class AjaxRestBridgeTest extends HearthwriteTestCase {

    public function set_up() {
        parent::set_up();
        hw_ajax_registry_flush_cache();
        rest_get_server();
        $this->become_guest('rest_bridge');
    }

    public function tear_down() {
        hw_ajax_registry_flush_cache();
        parent::tear_down();
    }

    public function test_rest_opt_in_actions_are_routed() {
        $routes = rest_get_server()->get_routes();

        $this->assertArrayHasKey(
            '/' . HW_AJAX_REST_NAMESPACE . '/ajax/hw_set_reader_status',
            $routes
        );
        $this->assertArrayHasKey(
            '/' . HW_AJAX_REST_NAMESPACE . '/ajax/hw_notifications_mark_read',
            $routes
        );
    }

    public function test_actions_without_rest_flag_are_not_routed() {
        $routes = rest_get_server()->get_routes();

        $this->assertArrayNotHasKey(
            '/' . HW_AJAX_REST_NAMESPACE . '/ajax/hw_toggle_interaction',
            $routes
        );
    }

    public function test_set_reader_status_via_rest_updates_the_table() {
        $story_id = $this->make_story();

        $request = new WP_REST_Request(
            'POST',
            '/' . HW_AJAX_REST_NAMESPACE . '/ajax/hw_set_reader_status'
        );
        $request->set_body_params([
            'nonce' => wp_create_nonce('hw_story_nonce'),
            'story_id' => $story_id,
            'status' => 'want_to_read',
        ]);

        $response = rest_get_server()->dispatch($request);

        $this->assertSame(200, $response->get_status(), wp_json_encode($response->get_data()));
        $data = $response->get_data();
        $this->assertTrue(is_array($data) && !empty($data['success']));

        $reader_key = hw_current_user_or_guest_key();
        $this->assertSame(
            'want_to_read',
            hw_reader_status_value($story_id, $reader_key)
        );
    }

    public function test_mark_read_requires_login_on_rest() {
        wp_set_current_user(0);

        $request = new WP_REST_Request(
            'POST',
            '/' . HW_AJAX_REST_NAMESPACE . '/ajax/hw_notifications_mark_read'
        );
        $request->set_body_params([
            'nonce' => wp_create_nonce('hw_story_nonce'),
        ]);

        $response = rest_get_server()->dispatch($request);

        $this->assertSame(401, $response->get_status());
    }

    public function test_admin_ajax_alias_still_works_for_rest_exposed_actions() {
        $story_id = $this->make_story();
        $_POST['action'] = 'hw_set_reader_status';
        $_POST['nonce'] = wp_create_nonce('hw_story_nonce');
        $_POST['story_id'] = (string) $story_id;
        $_POST['status'] = 'currently_reading';
        $_REQUEST = array_merge($_REQUEST, $_POST);

        $throw = static function () {
            return static function ($message) {
                throw new WPDieException((string) $message);
            };
        };
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $throw);

        ob_start();
        try {
            hw_ajax_set_reader_status();
            $raw = (string) ob_get_clean();
        } catch (WPDieException $e) {
            $raw = (string) ob_get_clean();
            if ($raw === '') {
                $raw = $e->getMessage();
            }
        } finally {
            remove_filter('wp_die_ajax_handler', $throw);
            remove_filter('wp_doing_ajax', '__return_true');
        }

        $decoded = json_decode($raw, true);
        $this->assertIsArray($decoded);
        $this->assertTrue(!empty($decoded['success']));
        $this->assertSame(
            'currently_reading',
            hw_reader_status_value($story_id, hw_current_user_or_guest_key())
        );
    }
}
