<?php
/**
 * Shared base class for Hearthwrite WordPress integration tests.
 *
 * Adds story/chapter factories and reader-identity control on top of
 * WP_UnitTestCase, and clears the transient-backed rate limiter between tests
 * so limits from one test cannot leak into the next.
 */
abstract class HearthwriteTestCase extends WP_UnitTestCase {

    /** @var list<string> Transient keys created by the rate limiter during a test. */
    private $rate_limit_keys = [];

    public function set_up() {
        parent::set_up();
        unset($_COOKIE['hw_guest_key']);
        $this->rate_limit_keys = [];
        $this->flush_rate_limits();
        if (function_exists('hw_discovery_ingest_flush_cache')) {
            hw_discovery_ingest_flush_cache();
        }
    }

    public function tear_down() {
        $this->flush_rate_limits();
        unset($_COOKIE['hw_guest_key']);
        wp_set_current_user(0);
        parent::tear_down();
    }

    /**
     * Delete every `hw_rl_*` transient so rate-limit counters start clean.
     *
     * Transients live in the options table, which the per-test transaction rolls
     * back, but the object cache does not roll back, so clear it explicitly.
     */
    protected function flush_rate_limits() {
        global $wpdb;
        $names = $wpdb->get_col(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_hw\_rl\_%'"
        );
        foreach ((array) $names as $name) {
            delete_transient(substr($name, strlen('_transient_')));
        }
        wp_cache_flush();
    }

    /**
     * Act as a guest with a stable, known reader key.
     *
     * @param string $suffix
     * @return string The guest reader key.
     */
    protected function become_guest($suffix = 'test') {
        wp_set_current_user(0);
        $key = $this->guest_key($suffix);
        $_COOKIE['hw_guest_key'] = $key;
        return $key;
    }

    /**
     * Return a stable UUID-shaped guest key for a test fixture.
     *
     * @param string $suffix
     * @return string
     */
    protected function guest_key($suffix) {
        $hex = md5((string) $suffix);
        return 'guest_' . substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }

    /**
     * Act as a logged-in user.
     *
     * @param int $user_id
     * @return string The user reader key.
     */
    protected function become_user($user_id) {
        $user_id = (int) $user_id;
        wp_set_current_user($user_id);
        unset($_COOKIE['hw_guest_key']);
        return 'user_' . $user_id;
    }

    /**
     * Create a published story.
     *
     * @param array<string,mixed> $args
     * @return int
     */
    protected function make_story(array $args = []) {
        return (int) self::factory()->post->create(array_merge([
            'post_type' => 'story',
            'post_status' => 'publish',
            'post_title' => 'Test Story',
        ], $args));
    }

    /**
     * Create a published chapter attached to a story.
     *
     * @param int $story_id
     * @param array<string,mixed> $args
     * @return int
     */
    protected function make_chapter($story_id, array $args = []) {
        $chapter_id = (int) self::factory()->post->create(array_merge([
            'post_type' => 'chapter',
            'post_status' => 'publish',
            'post_title' => 'Test Chapter',
        ], $args));
        update_post_meta($chapter_id, 'chapter_story', (int) $story_id);
        return $chapter_id;
    }

    /**
     * Read an integer post meta value.
     *
     * @param int $post_id
     * @param string $key
     * @return int
     */
    protected function meta_int($post_id, $key) {
        return (int) get_post_meta((int) $post_id, $key, true);
    }

    /**
     * Read a float post meta value.
     *
     * @param int $post_id
     * @param string $key
     * @return float
     */
    protected function meta_float($post_id, $key) {
        return (float) get_post_meta((int) $post_id, $key, true);
    }

    /**
     * Count rows in a Hearthwrite table for a reader key.
     *
     * @param string $suffix Table suffix, e.g. 'hw_reader_interactions'.
     * @param string $reader_key
     * @param string $key_column
     * @return int
     */
    protected function count_reader_rows($suffix, $reader_key, $key_column = 'reader_key') {
        global $wpdb;
        $table = hw_table_name($suffix);
        $column = preg_replace('/[^a-z0-9_]/i', '', (string) $key_column);
        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = %s", $reader_key)
        );
    }
}
