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
        if (!function_exists('hw_user_is_creator')) {
            require_once dirname(__DIR__, 2) . '/wp-content/themes/kadence-child/PHP/HearthWriteGlobalNav.php';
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
}
