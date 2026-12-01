<?php

/**
 * Locks the paid-chapter gate to the payload that actually ships.
 *
 * The monetization module registered a handler on `hw_chapter_reader_payload`
 * when the gates were scaffolded, but nothing ever called
 * `apply_filters('hw_chapter_reader_payload', ...)`. So `hw_can_read_chapter()`
 * was unreachable from the request path: turning the flag on and marking a
 * chapter gated would have changed nothing, and the public REST route would
 * have kept serving `chapter_html` to anyone who asked.
 *
 * Two things are asserted, and the second is the one that matters. Reporting
 * `can_read => false` is advice. Withholding the content is the gate.
 */
final class ChapterGateTest extends HearthwriteTestCase {

    /** @var int */
    private $story_id;

    /** @var int */
    private $chapter_id;

    /** @var int */
    private $author_id;

    /** @var int */
    private $reader_id;

    public function set_up() {
        parent::set_up();

        $this->author_id = (int) self::factory()->user->create(['role' => 'author']);
        $this->reader_id = (int) self::factory()->user->create(['role' => 'subscriber']);
        $this->story_id = $this->make_story(['post_author' => $this->author_id]);
        $this->chapter_id = $this->make_chapter($this->story_id, [
            'post_author' => $this->author_id,
            'post_content' => 'The paid words nobody should see for free.',
        ]);

        // The chapter-story relation is read under three different meta keys:
        // `story` by the reader's TOC lookup, `story_id` by the entitlement
        // check, and `chapter_story` by the shared factory. Pods populates all
        // of them in production; the factory only sets its own, so the rest are
        // filled here rather than by widening the shared helper.
        update_post_meta($this->chapter_id, 'story', $this->story_id);
        update_post_meta($this->chapter_id, 'story_id', $this->story_id);
        update_post_meta($this->chapter_id, 'chapter_number', 1);

        // A guest key is seeded up front because the reader payload calls
        // hw_current_user_or_guest_key(), which issues a cookie when none is
        // present -- impossible once PHPUnit has written output.
        $this->become_guest('gate');

        remove_all_filters('hw_paid_chapters_enabled');
    }

    public function tear_down() {
        remove_all_filters('hw_paid_chapters_enabled');
        parent::tear_down();
    }

    private function enable_paid_chapters() {
        add_filter('hw_paid_chapters_enabled', '__return_true');
    }

    private function gate_the_chapter() {
        update_post_meta($this->chapter_id, 'hw_chapter_paid_gate', '1');
    }

    private function grant_entitlement($user_id) {
        global $wpdb;
        $wpdb->insert(hw_monetization_table('hw_chapter_entitlements'), [
            'user_id' => (int) $user_id,
            'chapter_id' => $this->chapter_id,
            'source' => 'purchase',
            'granted_at' => current_time('mysql'),
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function payload() {
        $payload = hw_chapter_reader_payload_for_id($this->chapter_id);
        $this->assertNotWPError($payload);
        return (array) $payload;
    }

    /* --------------------------------------------------------------------
       The filter is reachable at all
    -------------------------------------------------------------------- */

    public function test_the_payload_runs_through_the_reader_filter() {
        $marker = false;
        add_filter('hw_chapter_reader_payload', static function ($payload) use (&$marker) {
            $marker = true;
            return $payload;
        });

        $this->payload();
        remove_all_filters('hw_chapter_reader_payload');

        $this->assertTrue($marker, 'hw_chapter_reader_payload was never applied.');
    }

    public function test_the_payload_reports_access_decisions() {
        $payload = $this->payload();

        $this->assertArrayHasKey('gated', $payload);
        $this->assertArrayHasKey('can_read', $payload);
    }

    /* --------------------------------------------------------------------
       Gate off
    -------------------------------------------------------------------- */

    public function test_an_ungated_chapter_is_readable_and_carries_its_content() {
        $payload = $this->payload();

        $this->assertFalse($payload['gated']);
        $this->assertTrue($payload['can_read']);
        $this->assertStringContainsString('paid words', $payload['chapter_html']);
    }

    public function test_the_paid_gate_meta_does_nothing_while_the_flag_is_off() {
        $this->gate_the_chapter();
        $payload = $this->payload();

        // The platform flag is the master switch, so an author cannot gate a
        // chapter before the platform supports paying for one.
        $this->assertFalse($payload['gated']);
        $this->assertTrue($payload['can_read']);
    }

    /* --------------------------------------------------------------------
       Gate on
    -------------------------------------------------------------------- */

    public function test_a_gated_chapter_withholds_its_content_from_a_guest() {
        $this->enable_paid_chapters();
        $this->gate_the_chapter();
        $this->become_guest('gate');

        $payload = $this->payload();

        $this->assertTrue($payload['gated']);
        $this->assertFalse($payload['can_read']);

        // The assertion that matters. `can_read => false` alongside the full
        // body is the paywall bypassed by reading the JSON.
        $this->assertSame('', $payload['chapter_html']);
    }

    public function test_a_gated_chapter_withholds_its_content_from_an_unentitled_reader() {
        $this->enable_paid_chapters();
        $this->gate_the_chapter();
        $this->become_user($this->reader_id);

        $payload = $this->payload();

        $this->assertFalse($payload['can_read']);
        $this->assertSame('', $payload['chapter_html']);
        $this->assertStringNotContainsString('paid words', wp_json_encode($payload));
    }

    public function test_an_entitled_reader_gets_the_content() {
        $this->enable_paid_chapters();
        $this->gate_the_chapter();
        $this->grant_entitlement($this->reader_id);
        $this->become_user($this->reader_id);

        $payload = $this->payload();

        $this->assertTrue($payload['can_read']);
        $this->assertStringContainsString('paid words', $payload['chapter_html']);
    }

    public function test_the_author_can_always_read_their_own_gated_chapter() {
        $this->enable_paid_chapters();
        $this->gate_the_chapter();
        $this->become_user($this->author_id);

        $payload = $this->payload();

        $this->assertTrue($payload['can_read']);
        $this->assertStringContainsString('paid words', $payload['chapter_html']);
    }

    public function test_an_entitlement_for_a_different_reader_grants_nothing() {
        $this->enable_paid_chapters();
        $this->gate_the_chapter();
        $this->grant_entitlement($this->author_id);
        $this->become_user($this->reader_id);

        $this->assertFalse($this->payload()['can_read']);
    }

    /* --------------------------------------------------------------------
       The public REST route
    -------------------------------------------------------------------- */

    public function test_the_public_rest_route_does_not_leak_a_gated_body() {
        $this->enable_paid_chapters();
        $this->gate_the_chapter();
        $this->become_guest('gate');

        rest_get_server();
        $request = new WP_REST_Request('GET', '/hearthwrite/v1/chapter-reader/' . $this->chapter_id);
        $request->set_param('chapter_id', $this->chapter_id);
        $response = rest_get_server()->dispatch($request);

        // The route's permission_callback is __return_true, so this response is
        // what an anonymous curl gets.
        $this->assertSame(200, $response->get_status());
        $this->assertStringNotContainsString('paid words', (string) wp_json_encode($response->get_data()));
    }

    public function test_the_public_rest_route_still_serves_ungated_chapters() {
        rest_get_server();
        $request = new WP_REST_Request('GET', '/hearthwrite/v1/chapter-reader/' . $this->chapter_id);
        $request->set_param('chapter_id', $this->chapter_id);
        $response = rest_get_server()->dispatch($request);

        $this->assertSame(200, $response->get_status());
        $this->assertStringContainsString('paid words', (string) wp_json_encode($response->get_data()));
    }

    public function test_explore_preview_omits_a_password_protected_chapter() {
        wp_update_post([
            'ID' => $this->chapter_id,
            'post_password' => 'preview-secret',
        ]);

        $preview = hw_explore_room_story_preview($this->story_id);

        $this->assertIsArray($preview);
        $this->assertNull($preview['chapter']);
    }

    public function test_explore_preview_rejects_a_password_protected_story() {
        wp_update_post([
            'ID' => $this->story_id,
            'post_password' => 'preview-secret',
        ]);

        $preview = hw_explore_room_story_preview($this->story_id);

        $this->assertWPError($preview);
    }

    public function test_explore_preview_omits_a_paid_chapter_without_entitlement() {
        $this->enable_paid_chapters();
        $this->gate_the_chapter();
        $this->become_guest('gate');

        $preview = hw_explore_room_story_preview($this->story_id);

        $this->assertIsArray($preview);
        $this->assertNull($preview['chapter']);
    }

    public function test_explore_stories_are_never_shared_cacheable() {
        wp_set_current_user(0);
        $request = new WP_REST_Request('GET', '/hw/v1/explore/stories');
        $response = new WP_REST_Response([]);

        $response = apply_filters('rest_post_dispatch', $response, rest_get_server(), $request);

        $this->assertSame('private, no-store', $response->get_headers()['Cache-Control'] ?? null);
    }
}
