<?php

/**
 * Story Manager keeps planning records on the story that owns them,
 * and refuses an autosave that would overwrite a newer chapter.
 */
final class StoryManagerTest extends HearthwriteTestCase {

    public function set_up() {
        parent::set_up();
        if (!function_exists('hw_ad_chapter_list_for_story')) {
            require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/HearthWriteAuthorDashboardChaptersData.php';
        }
        if (!function_exists('hw_story_manager_install')) {
            require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/HearthWriteStoryManager.php';
        }
        delete_option('hw_story_manager_db_v');
        hw_story_manager_install();
    }

    public function test_link_endpoint_rejects_another_storys_chapter() {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story_a = $this->make_story(['post_author' => $author]);
        $story_b = $this->make_story(['post_author' => $author]);
        $chapter_b = $this->make_chapter($story_b, ['post_author' => $author]);
        update_post_meta($chapter_b, 'story', $story_b);

        $this->assertFalse(hw_story_manager_endpoint_belongs($story_a, 'chapter', $chapter_b));
        $this->assertTrue(hw_story_manager_endpoint_belongs($story_b, 'chapter', $chapter_b));
    }

    public function test_entity_row_is_scoped_to_its_story() {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story_a = $this->make_story(['post_author' => $author]);
        $story_b = $this->make_story(['post_author' => $author]);

        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $now = current_time('mysql');
        $wpdb->insert($table, [
            'story_id' => $story_a,
            'entity_type' => 'character',
            'parent_id' => 0,
            'name' => 'Mara',
            'summary' => '',
            'body' => '',
            'media_id' => 0,
            'status' => '',
            'sort_order' => 0,
            'attrs' => '{}',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $wpdb->insert_id;

        $this->assertTrue(hw_story_manager_endpoint_belongs($story_a, 'entity', $id));
        $this->assertFalse(hw_story_manager_endpoint_belongs($story_b, 'entity', $id));
    }

    public function test_index_categories_are_private_to_each_story_and_leave_world_shelves_unchanged() {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $story_a = $this->make_story(['post_author' => $author]);
        $story_b = $this->make_story(['post_author' => $author]);
        $category = ['id' => 'category-a', 'name' => 'Allies', 'feature_type' => 'character', 'items' => [42]];
        update_post_meta($story_a, 'hw_story_manager_index_categories', [$category]);
        update_post_meta($story_a, 'hw_story_world_shelves', ['custom' => ['Lore'], 'hidden' => []]);

        $payload_a = hw_story_manager_bootstrap_payload($story_a);
        $payload_b = hw_story_manager_bootstrap_payload($story_b);
        $this->assertSame([$category], $payload_a['index_categories']);
        $this->assertSame([], $payload_b['index_categories']);
        $this->assertContains('Lore', $payload_a['world_categories']);
        $this->assertNotContains('Allies', $payload_a['world_categories']);
    }

    public function test_index_category_ajax_uses_the_world_category_guard_policy() {
        $descriptor = hw_ajax_descriptor('hw_story_manager_index_category');
        $this->assertIsArray($descriptor);
        $this->assertSame(hw_ajax_descriptor('hw_story_manager_world_category'), $descriptor);
        $this->assertSame('login', $descriptor['auth']);
        $this->assertTrue($descriptor['mutating']);
        $this->assertSame('hw_story_manager', $descriptor['nonce']);
        $this->assertSame(30, $descriptor['limit']);
        $this->assertSame(60, $descriptor['window']);
    }

    public function test_index_category_lock_serializes_connections_and_releases_on_errors() {
        global $wpdb;
        $story = $this->make_story([]);
        $lock = hw_story_manager_index_category_lock_name($story);
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $this->assertSame('1', (string) $other->get_var($other->prepare('SELECT GET_LOCK(%s, 0)', $lock)));
        try {
            $called = false;
            $result = hw_story_manager_mutate_index_categories($story, static function ($categories) use (&$called) {
                $called = true;
                return $categories;
            }, 0);
            $this->assertWPError($result);
            $this->assertSame('index_busy', $result->get_error_code());
            $this->assertFalse($called);
        } finally {
            $other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            $other->close();
        }

        $category = ['id' => 'one', 'name' => 'Allies', 'feature_type' => 'character', 'items' => []];
        $result = hw_story_manager_mutate_index_categories($story, static function ($categories) use ($category) {
            $categories[] = $category;
            return $categories;
        }, 0);
        $this->assertSame([$category], $result);
        $this->assertSame('1', (string) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lock)));

        $result = hw_story_manager_mutate_index_categories($story, static function () {
            return new WP_Error('invalid', 'Invalid category.');
        }, 0);
        $this->assertWPError($result);
        $this->assertSame('1', (string) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lock)));

        try {
            hw_story_manager_mutate_index_categories($story, static function () {
                throw new RuntimeException('Mutation failed');
            }, 0);
            $this->fail('The exception should propagate.');
        } catch (RuntimeException $error) {
            $this->assertSame('Mutation failed', $error->getMessage());
        }
        $this->assertSame('1', (string) $wpdb->get_var($wpdb->prepare('SELECT IS_FREE_LOCK(%s)', $lock)));
    }

    public function test_autosave_conflict_when_base_is_stale() {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $story = $this->make_story(['post_author' => $author]);
        $chapter = $this->make_chapter($story, ['post_author' => $author, 'post_content' => 'First draft.']);
        update_post_meta($chapter, 'story', $story);
        $server = (string) get_post_field('post_modified_gmt', $chapter);

        $ok = hw_ad_chapter_modified_conflict($chapter, $server);
        $this->assertTrue($ok);

        $stale = hw_ad_chapter_modified_conflict($chapter, '2000-01-01 00:00:00');
        $this->assertWPError($stale);
        $data = $stale->get_error_data();
        $this->assertSame($server, is_array($data) ? (string) ($data['modified_gmt'] ?? '') : '');
    }

    public function test_preview_omits_private_brief_and_purpose() {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $story = $this->make_story(['post_author' => $author]);
        $chapter = $this->make_chapter($story, [
            'post_author' => $author,
            'post_content' => '<p>The gate was shut.</p>',
        ]);
        update_post_meta($chapter, 'story', $story);
        update_post_meta($story, 'hw_story_manager_brief', wp_json_encode([
            'premise' => 'SECRET_PREMISE_TOKEN',
            'promise' => '',
            'ending' => '',
        ]));
        update_post_meta($chapter, 'hw_chapter_purpose', 'SECRET_PURPOSE_TOKEN');

        $preview = hw_story_manager_preview_html($chapter, $story);
        $this->assertIsArray($preview);
        $html = (string) $preview['html'];
        $this->assertStringContainsString('The gate was shut', $html);
        $this->assertStringNotContainsString('SECRET_PREMISE_TOKEN', $html);
        $this->assertStringNotContainsString('SECRET_PURPOSE_TOKEN', $html);
    }

    public function test_continue_chapter_is_the_most_recent_edit() {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $story = $this->make_story(['post_author' => $author]);
        $older = $this->make_chapter($story, ['post_author' => $author, 'post_title' => 'Older', 'post_status' => 'draft']);
        $newer = $this->make_chapter($story, ['post_author' => $author, 'post_title' => 'Newer', 'post_status' => 'publish']);
        update_post_meta($older, 'story', $story);
        update_post_meta($newer, 'story', $story);

        global $wpdb;
        $wpdb->update($wpdb->posts, [
            'post_modified' => '2020-01-01 00:00:00',
            'post_modified_gmt' => '2020-01-01 00:00:00',
        ], ['ID' => $older]);
        $wpdb->update($wpdb->posts, [
            'post_modified' => '2024-06-01 12:00:00',
            'post_modified_gmt' => '2024-06-01 12:00:00',
        ], ['ID' => $newer]);
        clean_post_cache($older);
        clean_post_cache($newer);

        $payload = hw_story_manager_bootstrap_payload($story);
        $this->assertSame($newer, (int) ($payload['continue_chapter']['id'] ?? 0));
        $this->assertArrayNotHasKey('readers', $payload['strip']);
        $this->assertContains('outline_item', hw_story_manager_entity_types());
        $this->assertContains('world_entry', hw_story_manager_entity_types());
        $this->assertContains('timeline_event', hw_story_manager_entity_types());
    }

    public function test_attention_uses_real_gaps_and_planned_outline_items() {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $story = $this->make_story(['post_author' => $author, 'post_content' => '', 'post_excerpt' => '']);
        delete_post_meta($story, 'hw_story_synopsis');

        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $now = current_time('mysql');
        $wpdb->insert($table, [
            'story_id' => $story,
            'entity_type' => 'outline_item',
            'parent_id' => 0,
            'name' => 'The crossing',
            'summary' => '',
            'body' => '',
            'media_id' => 0,
            'status' => 'planned',
            'sort_order' => 1,
            'attrs' => '{}',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $payload = hw_story_manager_bootstrap_payload($story);
        $ids = array_column((array) ($payload['attention'] ?? []), 'id');
        $this->assertContains('synopsis', $ids);
        $this->assertSame(1, (int) ($payload['progress']['planned'] ?? 0));
        $this->assertArrayNotHasKey('readers', $payload['strip']);
        $this->assertArrayNotHasKey('follows', $payload['strip']);
    }
}
