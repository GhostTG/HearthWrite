<?php

/**
 * Locks the publish gates that stop incomplete stories and chapters going live.
 */
final class PublishGateTest extends HearthwriteTestCase {

    public function test_a_story_without_a_title_is_blocked() {
        $story_id = $this->make_story(['post_title' => '']);
        // WP may coerce empty titles; force blank after create.
        wp_update_post(['ID' => $story_id, 'post_title' => '']);
        clean_post_cache($story_id);

        $gate = hw_publish_gate_story($story_id);

        $this->assertFalse($gate['ok']);
        $this->assertNotEmpty($gate['blockers']);
    }

    public function test_a_story_without_a_synopsis_hook_or_rating_is_blocked(): void {
        $story_id = $this->make_story([
            'post_title' => 'Untitled Gate Story',
            'post_excerpt' => '',
            'post_content' => '',
        ]);
        delete_post_meta($story_id, 'hw_story_synopsis');
        delete_post_meta($story_id, 'synopsis');
        wp_update_post([
            'ID' => $story_id,
            'post_excerpt' => '',
        ]);
        clean_post_cache($story_id);

        $gate = hw_publish_gate_story($story_id);

        $this->assertFalse($gate['ok'], wp_json_encode($gate));
        $this->assertTrue((bool) preg_match('/synopsis/i', wp_json_encode($gate['blockers'])));
        $this->assertTrue((bool) preg_match('/hook/i', wp_json_encode($gate['blockers'])));
        $this->assertTrue((bool) preg_match('/rating/i', wp_json_encode($gate['blockers'])));
    }

    public function test_an_unverified_import_is_blocked_from_publish() {
        $story_id = $this->make_story(['post_title' => 'Imported']);
        update_post_meta($story_id, 'hw_story_synopsis', 'Synopsis text');
        update_post_meta($story_id, 'hw_create_story_mode', 'import');
        update_post_meta($story_id, 'hw_import_ownership_status', 'unverified');

        $gate = hw_publish_gate_story($story_id);

        $this->assertFalse($gate['ok']);
        $this->assertTrue(
            (bool) preg_match('/ownership|import/i', wp_json_encode($gate['blockers']))
        );
    }

    public function test_a_chapter_without_a_body_is_blocked() {
        $story_id = $this->make_story();
        $chapter_id = $this->make_chapter($story_id, [
            'post_title' => 'Empty Body',
            'post_content' => '',
        ]);
        update_post_meta($chapter_id, 'story', $story_id);

        $gate = hw_publish_gate_chapter($chapter_id);

        $this->assertFalse($gate['ok']);
        $this->assertNotEmpty($gate['blockers']);
    }

    public function test_a_short_chapter_body_warns_but_does_not_block() {
        $story_id = $this->make_story();
        $chapter_id = $this->make_chapter($story_id, [
            'post_title' => 'Short Body',
            'post_content' => 'Too short.',
        ]);
        update_post_meta($chapter_id, 'story', $story_id);

        $gate = hw_publish_gate_chapter($chapter_id);

        $this->assertTrue($gate['ok'], wp_json_encode($gate));
        $this->assertNotEmpty($gate['warnings']);
    }
}
