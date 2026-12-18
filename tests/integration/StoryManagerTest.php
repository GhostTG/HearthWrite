<?php

/**
 * Story Manager keeps planning records on the story that owns them,
 * and refuses an autosave that would overwrite a newer chapter.
 */
final class StoryManagerTest extends HearthwriteTestCase {
    public function test_world_shelves_include_only_explicit_custom_and_existing_entries(): void {
        $story = $this->make_story();
        update_post_meta($story, 'hw_story_world_shelves', ['custom' => ['My setting'], 'hidden' => ['Removed']]);
        $this->assertSame(['My setting'], hw_story_manager_world_category_list($story, []));
        $this->assertSame(['My setting', 'History'], hw_story_manager_world_category_list($story, [
            ['entity_type' => 'world_entry', 'attrs' => ['category' => 'History']],
            ['entity_type' => 'world_entry', 'attrs' => ['category' => 'Removed']],
        ]));
    }


    public function set_up() {
        parent::set_up();
        if (!function_exists('hw_ad_chapter_list_for_story')) {
            require_once hw_tests_resolve_module('HearthWriteAuthorDashboardChaptersData.php');
        }
        if (!function_exists('hw_story_manager_install')) {
            require_once hw_tests_resolve_module('HearthWriteStoryManager.php');
        }
        if (!function_exists('hw_user_is_creator')) {
            require_once hw_tests_resolve_module('HearthWriteGlobalNav.php');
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

    public function test_chapter_meta_write_leaves_the_manuscript(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story(['post_author' => $author]);
        $chapter = $this->make_chapter($story, [
            'post_author' => $author,
            'post_content' => 'Keep this sentence.',
        ]);
        update_post_meta($chapter, 'story', $story);
        $before = (string) get_post_field('post_modified_gmt', $chapter);

        $_POST['nonce'] = wp_create_nonce('hw_ad_chapters');
        $_REQUEST['nonce'] = $_POST['nonce'];
        $_POST['story_id'] = $story;
        $_POST['chapter_id'] = $chapter;
        $_POST['meta_only'] = '1';
        $_POST['summary'] = 'A lamp.';
        $_POST['purpose'] = 'Open the harbour.';
        $throw = static function () {
            return static function ($message) {
                throw new WPDieException((string) $message);
            };
        };
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $throw);
        ob_start();
        try {
            hw_ad_ajax_chapter_save();
        } catch (WPDieException $e) {
            // JSON response is discarded; the assertions read the stored chapter.
        } finally {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            remove_filter('wp_die_ajax_handler', $throw);
            remove_filter('wp_doing_ajax', '__return_true');
            unset($_POST['nonce'], $_POST['story_id'], $_POST['chapter_id'], $_POST['meta_only'], $_POST['summary'], $_POST['purpose'], $_REQUEST['nonce']);
        }

        $this->assertSame('Keep this sentence.', (string) get_post_field('post_content', $chapter));
        $this->assertSame($before, (string) get_post_field('post_modified_gmt', $chapter));
        $saved = null;
        foreach (hw_ad_chapter_list_for_story($story) as $row) {
            if ((int) ($row['id'] ?? 0) === $chapter) {
                $saved = $row;
            }
        }
        $this->assertSame('A lamp.', (string) ($saved['summary'] ?? ''));
        $this->assertSame('Open the harbour.', (string) ($saved['purpose'] ?? ''));
    }

    public function test_index_categories_are_private_to_each_story_and_leave_world_shelves_unchanged(): void {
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

    public function test_index_category_ajax_uses_the_world_category_guard_policy(): void {
        $descriptor = hw_ajax_descriptor('hw_story_manager_index_category');
        $this->assertIsArray($descriptor);
        $this->assertSame(hw_ajax_descriptor('hw_story_manager_world_category'), $descriptor);
        $this->assertSame('login', $descriptor['auth']);
        $this->assertTrue($descriptor['mutating']);
        $this->assertSame('hw_story_manager', $descriptor['nonce']);
        $this->assertSame(30, $descriptor['limit']);
        $this->assertSame(60, $descriptor['window']);
    }

    public function test_index_category_lock_serializes_connections_and_releases_on_errors(): void {
        global $wpdb;
        $story = $this->make_story([]);
        $lock = hw_story_manager_index_category_lock_name($story);
        $other = new wpdb((string) constant('DB_USER'), (string) constant('DB_PASSWORD'), (string) constant('DB_NAME'), (string) constant('DB_HOST'));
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

    public function test_chapter_kses_keeps_mention_spans_and_drops_scripts(): void {
        $html = '<p><span class="mention" data-hw-mention="12" data-hw-kind="location">Harbor</span> still shone.</p><script>alert(1)</script>';
        $clean = hw_story_manager_kses_chapter($html);
        $this->assertStringContainsString('data-hw-mention="12"', $clean);
        $this->assertStringContainsString('Harbor', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('alert', $clean);
    }

    public function test_mention_plain_text_uses_the_current_entry_name(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $story = $this->make_story(['post_author' => $author]);
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $now = current_time('mysql');
        $wpdb->insert($table, [
            'story_id' => $story,
            'entity_type' => 'location',
            'parent_id' => 0,
            'name' => 'Quay',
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
        $html = '<p><span class="mention" data-hw-mention="' . $id . '" data-hw-kind="location">Harbor</span> still shone.</p>';
        $plain = hw_story_manager_mentions_to_text($html, $story);
        $this->assertStringNotContainsString('data-hw-mention', $plain);
        $this->assertStringNotContainsString('Harbor', $plain);
        $this->assertStringContainsString('Quay', $plain);
        $this->assertStringContainsString('still shone', $plain);
    }

    public function test_mention_sync_links_the_chapter_and_drops_a_removed_mention(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story(['post_author' => $author]);
        $chapter = $this->make_chapter($story, ['post_author' => $author, 'post_content' => 'Keep this.']);
        update_post_meta($chapter, 'story', $story);
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $now = current_time('mysql');
        $wpdb->insert($table, [
            'story_id' => $story,
            'entity_type' => 'location',
            'parent_id' => 0,
            'name' => 'Harbor',
            'summary' => '',
            'body' => '',
            'media_id' => 0,
            'status' => '',
            'sort_order' => 0,
            'attrs' => '{}',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $kept = (int) $wpdb->insert_id;
        $wpdb->insert($table, [
            'story_id' => $story,
            'entity_type' => 'character',
            'parent_id' => 0,
            'name' => 'Edith',
            'summary' => '',
            'body' => '',
            'media_id' => 0,
            'status' => '',
            'sort_order' => 0,
            'attrs' => '{}',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $dropped = (int) $wpdb->insert_id;
        $links = hw_story_manager_table('hw_story_manager_links');
        $wpdb->insert($links, [
            'story_id' => $story,
            'from_kind' => 'chapter',
            'from_id' => $chapter,
            'to_kind' => 'entity',
            'to_id' => $dropped,
            'link_role' => 'appears',
        ]);
        $html = '<p><span data-hw-mention="' . $kept . '">Harbor</span></p>';
        hw_story_manager_sync_chapter_mentions($story, $chapter, $html);
        $rows = hw_story_manager_links_for_story($story);
        $appears = array_values(array_filter($rows, static function ($row) {
            return ($row['link_role'] ?? '') === 'appears';
        }));
        $this->assertCount(1, $appears);
        $this->assertSame($kept, (int) $appears[0]['to_id']);
        $this->assertSame($chapter, (int) $appears[0]['from_id']);
    }

    public function test_link_role_allowlist_accepts_map_roles_and_relationship_labels(): void {
        $this->assertTrue(hw_story_manager_link_role_allowed('pin_of'));
        $this->assertTrue(hw_story_manager_link_role_allowed('placed'));
        $this->assertTrue(hw_story_manager_link_role_allowed('chapter_note'));
        $this->assertTrue(hw_story_manager_link_role_allowed('Brother'));
        $this->assertFalse(hw_story_manager_link_role_allowed('a/b'));
        $this->assertFalse(hw_story_manager_link_role_allowed('place<script>'));
    }

    public function test_map_marker_stays_on_its_story_and_requires_a_map_parent(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story_a = $this->make_story(['post_author' => $author]);
        $story_b = $this->make_story(['post_author' => $author]);
        $map = hw_story_manager_commit_entity(hw_story_manager_prepare_entity($story_a, [
            'entity_type' => 'map',
            'name' => 'Coast',
            'attrs' => ['base' => 'sketch'],
        ]));
        $this->assertIsArray($map);
        $map_id = (int) $map['id'];

        $foreign = hw_story_manager_prepare_entity($story_b, [
            'entity_type' => 'map_marker',
            'name' => 'Pin',
            'parent_id' => $map_id,
            'attrs' => ['kind' => 'pin', 'x' => 10, 'y' => 20],
        ]);
        $this->assertInstanceOf(WP_Error::class, $foreign);

        $character = hw_story_manager_commit_entity(hw_story_manager_prepare_entity($story_a, [
            'entity_type' => 'character',
            'name' => 'Mara',
        ]));
        $this->assertIsArray($character);
        $wrong_parent = hw_story_manager_prepare_entity($story_a, [
            'entity_type' => 'map_marker',
            'name' => 'Pin',
            'parent_id' => (int) $character['id'],
            'attrs' => ['kind' => 'pin'],
        ]);
        $this->assertInstanceOf(WP_Error::class, $wrong_parent);

        $points = [];
        for ($i = 0; $i < 201; $i++) {
            $points[] = [$i, 140];
        }
        $marker = hw_story_manager_commit_entity(hw_story_manager_prepare_entity($story_a, [
            'entity_type' => 'map_marker',
            'name' => 'Pin',
            'parent_id' => $map_id,
            'attrs' => ['kind' => 'region', 'x' => 140, 'y' => -4, 'points' => $points, 'swatch' => 'not-a-colour'],
        ]));
        $this->assertIsArray($marker);
        $this->assertSame($story_a, (int) $marker['story_id']);
        $this->assertSame($map_id, (int) $marker['parent_id']);
        $this->assertTrue(hw_story_manager_endpoint_belongs($story_a, 'entity', (int) $marker['id']));
        $this->assertFalse(hw_story_manager_endpoint_belongs($story_b, 'entity', (int) $marker['id']));
        $this->assertSame('100', (string) $marker['attrs']['x']);
        $this->assertSame('0', (string) $marker['attrs']['y']);
        $this->assertSame('accent', (string) $marker['attrs']['swatch']);
        $stored = json_decode((string) $marker['attrs']['points'], true);
        $this->assertIsArray($stored);
        $this->assertCount(200, $stored);
    }

    public function test_deleting_a_map_deletes_its_markers_and_their_links(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story(['post_author' => $author]);
        $map = hw_story_manager_commit_entity(hw_story_manager_prepare_entity($story, [
            'entity_type' => 'map',
            'name' => 'Coast',
        ]));
        $other = hw_story_manager_commit_entity(hw_story_manager_prepare_entity($story, [
            'entity_type' => 'map',
            'name' => 'Inland',
        ]));
        $place = hw_story_manager_commit_entity(hw_story_manager_prepare_entity($story, [
            'entity_type' => 'location',
            'name' => 'Quay',
        ]));
        $this->assertIsArray($map);
        $this->assertIsArray($other);
        $this->assertIsArray($place);
        $marker = hw_story_manager_commit_entity(hw_story_manager_prepare_entity($story, [
            'entity_type' => 'map_marker',
            'name' => 'Pin',
            'parent_id' => (int) $map['id'],
            'attrs' => ['kind' => 'pin', 'x' => 12, 'y' => 40],
        ]));
        $kept = hw_story_manager_commit_entity(hw_story_manager_prepare_entity($story, [
            'entity_type' => 'map_marker',
            'name' => 'Other pin',
            'parent_id' => (int) $other['id'],
            'attrs' => ['kind' => 'pin', 'x' => 8, 'y' => 8],
        ]));
        $this->assertIsArray($marker);
        $this->assertIsArray($kept);
        global $wpdb;
        $links = hw_story_manager_table('hw_story_manager_links');
        $wpdb->insert($links, [
            'story_id' => $story,
            'from_kind' => 'entity',
            'from_id' => (int) $marker['id'],
            'to_kind' => 'entity',
            'to_id' => (int) $place['id'],
            'link_role' => 'pin_of',
        ]);
        $result = hw_story_manager_delete_entity($story, (int) $map['id']);
        $this->assertIsArray($result);
        $this->assertContains((int) $marker['id'], $result['deleted_ids']);
        $table = hw_story_manager_table('hw_story_manager_entities');
        $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE id = %d', $table, (int) $marker['id'])));
        $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE from_id = %d AND link_role = %s",
            $links,
            (int) $marker['id'],
            'pin_of'
        )));
        $this->assertSame(1, (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE id = %d', $table, (int) $kept['id'])));
        $this->assertSame(1, (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE id = %d', $table, (int) $place['id'])));
    }

    public function test_entity_conflict_is_409_and_a_batch_does_not_partially_write(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story(['post_author' => $author]);
        $saved = hw_story_manager_commit_entity(hw_story_manager_prepare_entity($story, [
            'entity_type' => 'character',
            'name' => 'Mara',
        ]));
        $this->assertIsArray($saved);
        global $wpdb;
        $table = hw_story_manager_table('hw_story_manager_entities');
        $wpdb->update($table, ['updated_at' => '2020-01-01 00:00:00'], ['id' => (int) $saved['id']]);
        $stale = hw_story_manager_prepare_entity($story, [
            'id' => (int) $saved['id'],
            'entity_type' => 'character',
            'name' => 'Changed',
            'base_updated_at' => '2019-01-01 00:00:00',
        ]);
        $this->assertInstanceOf(WP_Error::class, $stale);
        $this->assertSame('conflict', $stale->get_error_code());
        $data = $stale->get_error_data();
        $this->assertIsArray($data);
        $this->assertSame(409, (int) ($data['status'] ?? 0));
        $this->assertSame('Mara', (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM %i WHERE id = %d', $table, (int) $saved['id'])));

        $fresh = hw_story_manager_prepare_entity($story, [
            'id' => (int) $saved['id'],
            'entity_type' => 'character',
            'name' => 'Mara',
            'base_updated_at' => '2020-01-01 00:00:00',
        ]);
        $second = hw_story_manager_prepare_entity($story, [
            'entity_type' => 'location',
            'name' => 'Quay',
        ]);
        $this->assertIsArray($fresh);
        $this->assertIsArray($second);
        $committed = hw_story_manager_commit_entity($second);
        $this->assertIsArray($committed);
        $wpdb->update($table, ['updated_at' => '2020-01-01 00:00:00'], ['id' => (int) $committed['id']]);
        $batch = hw_story_manager_commit_batch($story, [
            [
                'id' => (int) $saved['id'],
                'entity_type' => 'character',
                'name' => 'Mara renamed',
                'base_updated_at' => '2020-01-01 00:00:00',
            ],
            [
                'id' => (int) $committed['id'],
                'entity_type' => 'location',
                'name' => 'Should not stick',
                'base_updated_at' => '1999-01-01 00:00:00',
            ],
        ]);
        $this->assertInstanceOf(WP_Error::class, $batch);
        $this->assertSame('conflict', $batch->get_error_code());
        $this->assertSame('Mara', (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM %i WHERE id = %d', $table, (int) $saved['id'])));
        $this->assertSame('Quay', (string) $wpdb->get_var($wpdb->prepare('SELECT name FROM %i WHERE id = %d', $table, (int) $committed['id'])));

        $too_many = [];
        for ($i = 0; $i < 51; $i++) {
            $too_many[] = ['entity_type' => 'note', 'name' => 'Row'];
        }
        $too_many[0]['entity_type'] = 'character';
        $overflow = hw_story_manager_commit_batch($story, $too_many);
        $this->assertInstanceOf(WP_Error::class, $overflow);
        $this->assertSame('batch', $overflow->get_error_code());
    }

    public function test_render_root_outputs_boot_state_and_safe_initial_payload(): void {
        $author = (int) self::factory()->user->create(['role' => 'author']);
        $this->become_user($author);
        $story = $this->make_story([
            'post_author' => $author,
            'post_title' => 'Safe Boot Title',
        ]);
        update_post_meta($story, 'hw_story_manager_brief', wp_json_encode([
            'premise' => 'Safe </script><script>alert(1)</script> Premise',
            'promise' => '',
            'ending' => '',
        ]));

        $html = hw_story_manager_render_root($author, $story, 'focus');

        $this->assertStringContainsString('id="hw-story-manager-root"', $html);
        $this->assertStringContainsString('class="hw-sm-boot-state"', $html);
        $this->assertStringContainsString('Opening Story Editor', $html);
        $this->assertStringContainsString('Back to Studio', $html);
        $this->assertStringContainsString('"initialPayload"', $html);
        $this->assertStringNotContainsString('</script><script>alert(1)</script>', $html);
        $this->assertStringContainsString('\u003C\/script\u003E', $html);
    }
}
