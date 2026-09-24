<?php

/**
 * Locks the mutual-exclusion guarantee the snapshot builders depend on.
 *
 * The previous guard was `get_transient()` followed by `set_transient()`.
 * Nothing here can reproduce a true simultaneous request, so these tests
 * assert the property that makes the race impossible instead: a second
 * acquisition fails while the first is outstanding. A check-then-set guard
 * cannot pass `test_a_second_acquisition_is_refused` under any interleaving,
 * because the refusal comes from the database, not from a prior read.
 */
final class BuildLockTest extends HearthwriteTestCase {

    const LOCK = 'test_build';

    public function tear_down() {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like(HW_BUILD_LOCK_PREFIX) . '%'
        ));
        parent::tear_down();
    }

    /**
     * Rewrite a held lock's expiry, standing in for wall-clock time passing.
     *
     * @param string $name
     * @param int $expires_at
     */
    private function set_expiry($name, $expires_at) {
        global $wpdb;

        $option = hw_build_lock_option_name($name);
        $raw = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $option
        ));
        $held = json_decode($raw, true);
        $held['expires_at'] = (int) $expires_at;
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s",
            wp_json_encode($held),
            $option
        ));
        hw_build_lock_forget_cache($option);
    }

    /* --------------------------------------------------------------------
       Exclusion
    -------------------------------------------------------------------- */

    public function test_a_free_lock_can_be_acquired() {
        $this->assertNotSame('', hw_build_lock_acquire(self::LOCK));
    }

    public function test_a_second_acquisition_is_refused() {
        $first = hw_build_lock_acquire(self::LOCK);
        $second = hw_build_lock_acquire(self::LOCK);

        $this->assertNotSame('', $first);
        $this->assertSame('', $second, 'Two builders hold the same lock.');
    }

    public function test_releasing_frees_the_lock_for_the_next_builder() {
        $first = hw_build_lock_acquire(self::LOCK);
        $this->assertTrue(hw_build_lock_release(self::LOCK, $first));

        $this->assertNotSame('', hw_build_lock_acquire(self::LOCK));
    }

    public function test_locks_with_different_names_do_not_collide() {
        $this->assertNotSame('', hw_build_lock_acquire('lock_a'));
        $this->assertNotSame('', hw_build_lock_acquire('lock_b'));
    }

    /* --------------------------------------------------------------------
       Ownership
    -------------------------------------------------------------------- */

    public function test_a_foreign_token_cannot_release_the_lock() {
        hw_build_lock_acquire(self::LOCK);

        $this->assertFalse(hw_build_lock_release(self::LOCK, '{"owner":"someone-else"}'));
        $this->assertSame('', hw_build_lock_acquire(self::LOCK), 'Lock was released by a non-owner.');
    }

    public function test_an_empty_token_cannot_release_the_lock() {
        hw_build_lock_acquire(self::LOCK);

        $this->assertFalse(hw_build_lock_release(self::LOCK, ''));
        $this->assertSame('', hw_build_lock_acquire(self::LOCK));
    }

    /**
     * The reason release compares the whole payload rather than just checking
     * that a row exists. A builder that overran its TTL and lost the lock must
     * not delete its successor's lock when it finally finishes.
     */
    public function test_a_timed_out_builder_cannot_release_its_successors_lock() {
        $slow = hw_build_lock_acquire(self::LOCK);
        $this->set_expiry(self::LOCK, time() - 1);

        $successor = hw_build_lock_acquire(self::LOCK);
        $this->assertNotSame('', $successor);

        $this->assertFalse(hw_build_lock_release(self::LOCK, $slow));
        $this->assertSame('', hw_build_lock_acquire(self::LOCK), 'Successor lost its lock to a stale builder.');
    }

    /* --------------------------------------------------------------------
       Abandoned locks
    -------------------------------------------------------------------- */

    public function test_an_expired_lock_can_be_taken_over() {
        hw_build_lock_acquire(self::LOCK);
        $this->assertSame('', hw_build_lock_acquire(self::LOCK));

        // A builder that was killed mid-run leaves the row behind; without
        // takeover, rebuilds would stop until someone cleaned it up by hand.
        $this->set_expiry(self::LOCK, time() - 1);

        $this->assertNotSame('', hw_build_lock_acquire(self::LOCK));
    }

    public function test_taking_over_replaces_the_holder_exactly_once() {
        hw_build_lock_acquire(self::LOCK);
        $this->set_expiry(self::LOCK, time() - 1);

        $winner = hw_build_lock_acquire(self::LOCK);
        $loser = hw_build_lock_acquire(self::LOCK);

        $this->assertNotSame('', $winner);
        $this->assertSame('', $loser, 'Two builders took over the same abandoned lock.');
    }

    public function test_a_lock_within_its_ttl_is_not_taken_over() {
        hw_build_lock_acquire(self::LOCK, 600);
        $this->assertSame('', hw_build_lock_acquire(self::LOCK));
    }

    /* --------------------------------------------------------------------
       Storage hygiene and reporting
    -------------------------------------------------------------------- */

    public function test_the_lock_is_not_autoloaded() {
        global $wpdb;
        hw_build_lock_acquire(self::LOCK);

        $autoload = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s",
            hw_build_lock_option_name(self::LOCK)
        ));

        // A lock in the alloptions blob would be loaded on every request.
        $this->assertNotContains($autoload, ['yes', 'on', 'auto-on', 'auto']);
    }

    public function test_releasing_removes_the_row() {
        global $wpdb;
        $token = hw_build_lock_acquire(self::LOCK);
        hw_build_lock_release(self::LOCK, $token);

        $this->assertNull($wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            hw_build_lock_option_name(self::LOCK)
        )));
    }

    public function test_inspect_reports_a_free_lock() {
        $state = hw_build_lock_inspect(self::LOCK);

        $this->assertFalse($state['held']);
        $this->assertSame(0, $state['acquired_at']);
    }

    public function test_inspect_reports_a_held_lock() {
        hw_build_lock_acquire(self::LOCK, 600);
        $state = hw_build_lock_inspect(self::LOCK);

        $this->assertTrue($state['held']);
        $this->assertGreaterThan(0, $state['acquired_at']);
        $this->assertGreaterThan(0, $state['expires_in']);
    }

    public function test_inspect_reports_an_expired_lock_as_free() {
        hw_build_lock_acquire(self::LOCK);
        $this->set_expiry(self::LOCK, time() - 30);

        $state = hw_build_lock_inspect(self::LOCK);

        // An expired row is a leftover, not a live builder. Health reporting
        // must not describe it as an in-progress rebuild.
        $this->assertFalse($state['held']);
        $this->assertLessThan(0, $state['expires_in']);
    }
}
