<?php

/**
 * Weekly Prompt auto-rotation against the throwaway integration database.
 */
final class ArenaAutoRotateTest extends HearthwriteTestCase {

    public function set_up() {
        parent::set_up();
        if (!defined('HW_ARENA_CPT') || !function_exists('hw_arena_cron_tick') || !function_exists('hw_arena_ensure_active_prompt')) {
            $this->fail('Weekly Prompt modules not loaded');
        }
        delete_transient('hw_arena_rotating');
        delete_transient('hw_arena_home_card_v5');
    }

    /**
     * @param array<string,mixed> $args
     * @return int
     */
    private function make_prompt(array $args = []) {
        $defaults = [
            'post_title'   => 'Test Prompt',
            'post_content' => 'Write something.',
            'post_excerpt' => 'Write something.',
            'post_status'  => 'publish',
            'post_type'    => HW_ARENA_CPT,
            'post_author'  => 1,
        ];
        $post = array_merge($defaults, $args);
        $meta = $post['_meta'] ?? [];
        unset($post['_meta']);

        $id = (int) wp_insert_post($post, true);
        $this->assertGreaterThan(0, $id);

        $now = current_time('timestamp');
        $meta = array_merge([
            'hw_prompt_status' => 'draft',
            'hw_prompt_starts_at' => wp_date('Y-m-d H:i:s', $now - DAY_IN_SECONDS),
            'hw_prompt_ends_at' => wp_date('Y-m-d H:i:s', $now + DAY_IN_SECONDS),
            'hw_prompt_theme' => 'Test',
            'hw_prompt_voting_enabled' => 1,
            'hw_prompt_leaderboard_enabled' => 1,
            'hw_prompt_points_enabled' => 1,
        ], $meta);
        foreach ($meta as $key => $value) {
            update_post_meta($id, $key, $value);
        }
        return $id;
    }

    public function test_ensure_starts_first_catalog_prompt_when_queue_empty(): void {
        $catalog = hw_arena_rotation_catalog();
        $this->assertCount(52, $catalog);
        $this->assertSame('The Last Message', $catalog[0]['title']);
        $this->assertSame(1, hw_arena_rotation_next_index($catalog, 'The Last Message'));
        $this->assertSame(0, hw_arena_rotation_next_index($catalog, 'The Wrong Door'));

        $this->assertNull(hw_arena_get_active_prompt());
        $this->assertFalse(hw_arena_has_scheduled_prompt());

        $id = hw_arena_ensure_active_prompt();
        $this->assertGreaterThan(0, $id);

        $active = hw_arena_get_active_prompt();
        $this->assertInstanceOf(WP_Post::class, $active);
        $this->assertSame('The Last Message', $active->post_title);
        $this->assertSame('active', get_post_meta($active->ID, 'hw_prompt_status', true));
    }

    public function test_ensure_does_not_replace_future_scheduled_prompt(): void {
        $now = current_time('timestamp');
        $scheduled_id = $this->make_prompt([
            'post_title' => 'Admin Scheduled Prompt',
            '_meta' => [
                'hw_prompt_status' => 'scheduled',
                'hw_prompt_starts_at' => wp_date('Y-m-d H:i:s', $now + 2 * DAY_IN_SECONDS),
                'hw_prompt_ends_at' => wp_date('Y-m-d H:i:s', $now + 9 * DAY_IN_SECONDS),
            ],
        ]);

        $this->assertSame(0, hw_arena_ensure_active_prompt());
        $this->assertNull(hw_arena_get_active_prompt());
        $this->assertSame('scheduled', get_post_meta($scheduled_id, 'hw_prompt_status', true));
    }

    public function test_cron_closes_expired_and_starts_next_rotation(): void {
        $now = current_time('timestamp');
        $old_id = $this->make_prompt([
            'post_title' => 'The Wrong Door',
            'post_content' => "You've lived in the same place for years.\n\nToday, you discover a door you've never seen before.\n\nIt is unlocked.",
            '_meta' => [
                'hw_prompt_status' => 'active',
                'hw_prompt_starts_at' => wp_date('Y-m-d H:i:s', $now - 8 * DAY_IN_SECONDS),
                'hw_prompt_ends_at' => wp_date('Y-m-d H:i:s', $now - 60),
            ],
        ]);

        hw_arena_cron_tick();

        $this->assertSame('closed', get_post_meta($old_id, 'hw_prompt_status', true));

        $active = hw_arena_get_active_prompt();
        $this->assertInstanceOf(WP_Post::class, $active);
        $this->assertNotSame($old_id, (int) $active->ID);
        $this->assertSame('The Last Message', $active->post_title);
        $this->assertSame('active', get_post_meta($active->ID, 'hw_prompt_status', true));
    }

    public function test_reuse_title_keeps_prior_prompt_row(): void {
        $now = current_time('timestamp');
        $prior_id = $this->make_prompt([
            'post_title' => 'The Last Message',
            '_meta' => [
                'hw_prompt_status' => 'archived',
                'hw_prompt_starts_at' => wp_date('Y-m-d H:i:s', $now - 30 * DAY_IN_SECONDS),
                'hw_prompt_ends_at' => wp_date('Y-m-d H:i:s', $now - 23 * DAY_IN_SECONDS),
                'hw_prompt_closed_at' => wp_date('Y-m-d H:i:s', $now - 23 * DAY_IN_SECONDS),
                'hw_prompt_archived_at' => wp_date('Y-m-d H:i:s', $now - 20 * DAY_IN_SECONDS),
            ],
        ]);

        $new_id = hw_arena_ensure_active_prompt();
        $this->assertGreaterThan(0, $new_id);
        $this->assertNotSame($prior_id, $new_id);
        $this->assertSame('archived', get_post_meta($prior_id, 'hw_prompt_status', true));
        $this->assertSame('The Last Message', get_the_title($prior_id));
        $this->assertSame('The Thing They Left Behind', get_the_title($new_id));
    }

    public function test_cron_activates_due_scheduled_instead_of_rotation(): void {
        $now = current_time('timestamp');
        $scheduled_id = $this->make_prompt([
            'post_title' => 'Admin Due Prompt',
            '_meta' => [
                'hw_prompt_status' => 'scheduled',
                'hw_prompt_starts_at' => wp_date('Y-m-d H:i:s', $now - 120),
                'hw_prompt_ends_at' => wp_date('Y-m-d H:i:s', $now + 7 * DAY_IN_SECONDS),
            ],
        ]);

        hw_arena_cron_tick();

        $active = hw_arena_get_active_prompt();
        $this->assertInstanceOf(WP_Post::class, $active);
        $this->assertSame($scheduled_id, (int) $active->ID);
        $this->assertSame('Admin Due Prompt', $active->post_title);
    }
}
