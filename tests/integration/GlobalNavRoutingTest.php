<?php

final class GlobalNavRoutingTest extends HearthwriteTestCase {

    public function set_up() {
        parent::set_up();
        if (!function_exists('hw_global_nav_write_url')) {
            require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/HearthWriteGlobalNav.php';
        }
    }

    public function test_write_routes_existing_authors_to_studio(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story([
            'post_author' => $author,
            'post_status' => 'draft',
        ]);

        $this->assertGreaterThan(0, $story);
        $this->assertStringContainsString('/studio/', hw_global_nav_write_url());
    }

    public function test_write_routes_new_authors_to_story_creation(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);

        $this->assertStringContainsString('hw_dashboard=create-story', hw_global_nav_write_url());
    }
}
